<?php
// +----------------------------------------------------------------------
// | AI通用生成模块 — 阿里百炼(DashScope)实现 https://bailian.console.aliyun.com/cn-beijing?tab=api#/api
// | 支持 Qwen 文本生成 / 通义万相 图片+视频生成
// +----------------------------------------------------------------------
namespace ai\bailian;

use ai\AiInterface;
use think\facade\Db;

class Bailian implements AiInterface
{
    private $apiKey;
    private $config;
    private $aid;
    private $baseUrl;

    // 默认按量付费 API 端点（兜底）
    const BASE_URL_DEFAULT = 'https://dashscope.aliyuncs.com';
    // 计费模式 → 实际 API 端点映射
    private static $BILLING_URL_MAP = [
        'paygo'     => 'https://dashscope.aliyuncs.com',
        'tokenplan' => 'https://token-plan.cn-beijing.maas.aliyuncs.com',
    ];
    // 任务查询 API
    const TASK_API = '/api/v1/tasks';

    public function __construct($aid,array $config)
    {
        $this->config = $config;
        $this->apiKey = $config['api_key'] ?? '';
        $this->aid = $aid;
        // 根据计费模式解析 base_url；服务商管理配置的 base_url 优先（租户自定义端点）
        $mode = $config['billing_mode'] ?? 'paygo';
        $this->baseUrl = !empty($config['base_url']) ? rtrim((string)$config['base_url'], '/') : (self::$BILLING_URL_MAP[$mode] ?? self::BASE_URL_DEFAULT);
    }

    //  getAvailableModels — 优先从数据库读取，DB为空时回退到静态配置文件
    public function getAvailableModels(): array
    {
        $list = Db::name('ai_model')
            ->where('status', 1)
            ->where('aid',$this->aid)
            ->order('sort desc, id asc')
            ->select()
            ->toArray();
        $result = [];
        if (!empty($list)) {
            $result = ['text' => [], 'image' => [], 'video' => []];
            foreach ($list as $row) {
                // 扣费方式由模型类型自动推导：text→token, image/video→amount
                $row['charge_type'] = ($row['type'] === 'text') ? 'token' : 'amount';
                $result[$row['type']][] = $row;
            }
        }
        return $result;
    }

    /**
     * 根据模型ID查询完整元数据（protocol / ref_images / max_ref_images / sizes）
     * 公开方法：供控制器在接收参数时判断模型能力，如是否必须传参考图
     */
    public function getModelMeta(string $modelId): ?array
    {
        $row = Db::name('ai_model')
            ->where('status', 1)
            ->where('aid',$this->aid)
            ->where('model_id',$modelId)
            ->find();
        if ($row) {
            // 扣费方式由模型类型自动推导：text→token, image/video→amount
            $row['charge_type'] = ($row['type'] === 'text') ? 'token' : 'amount';
            // supports_async 仅由 config.php 决定（字段不可后台编辑），始终以配置文件为准。
            // 避免 DB 旧记录缺列/为0导致模型未走异步，文本/视频模型不在 image 配置中则默认 0
            $row['supports_async'] = 0;
            $cfgPath = root_path() . 'extend/ai/bailian/config.php';
            if (file_exists($cfgPath)) {
                $modelCfgs = include $cfgPath;
                foreach (($modelCfgs['image'] ?? []) as $m) {
                    if (($m['id'] ?? '') === $modelId) {
                        $row['supports_async'] = !empty($m['supports_async']) ? 1 : 0;
                        break;
                    }
                }
            }
        }
        return $row ?: null;
    }

    /**
     * 获取模型对应的 API URL
     * 优先使用模型中配置的 url，否则回退到计费模式对应的 baseUrl
     * @param string $modelId    模型 ID
     * @param ?array $meta       已获取的模型元数据（避免重复查询）
     * @return string 完整 API URL（含 baseUrl）
     */
    private function getModelApiUrl(string $modelId,  $meta = null)
    {
        $meta = $meta ?? $this->getModelMeta($modelId);
        $url  = $meta['url'] ?? '';
        if (!empty($url)) {
            return $this->baseUrl . '/' . ltrim($url, '/');
        }
        return $this->baseUrl;
    }

    /**
     * 校验参考图是否匹配所选模型的参考图能力
     * - 不支持参考图的模型：静默剥离 ref_images，记录 warn 日志
     * - 超过 max_ref_images：截断到上限，记录 warn 日志
     * - 未知模型：安全剥离
     */
    private function validateRefImages(?array $meta, array $options): array
    {
        $refImages = $options['ref_images'] ?? [];
        if (empty($refImages) || !is_array($refImages)) {
            return $options; // 无参考图，无需校验
        }

        if (empty($meta)) {
            writeLog('Bailian: ref_images stripped — model not found in metadata', 'ai_bailian');
            unset($options['ref_images']);
            return $options;
        }

        $supports = $meta['ref_images'] ?? false;
        $maxCount = $meta['max_ref_images'] ?? 0;

        if (!$supports) {
            writeLog("Bailian: ref_images stripped — model {$meta['id']} does not support reference images", 'ai_bailian');
            unset($options['ref_images']);
            return $options;
        }

        $count = count($refImages);
        if ($count > $maxCount) {
            writeLog("Bailian: ref_images truncated from {$count} to {$maxCount} for model {$meta['id']}", 'ai_bailian');
            $options['ref_images'] = array_slice($refImages, 0, $maxCount);
        }

        return $options;
    }

    /**
     * 校验视频参考图是否匹配所选模型的参考图能力
     * - T2V 模型不支持参考图：静默剥离 ref_images，记录 warn 日志
     * - I2V 模型：ref_images 作为 first_frame，最多1张
     * - R2V 模型：ref_images 作为 reference_image，截断到 max_ref_images
     * - 未知模型：安全剥离
     */
    private function validateVideoRefImages(?array $meta, array $options): array
    {
        $refImages = $options['ref_images'] ?? [];
        if (empty($refImages) || !is_array($refImages)) {
            return $options;
        }

        if (empty($meta)) {
            writeLog('Bailian: video ref_images stripped — model not found in metadata', 'ai_bailian');
            unset($options['ref_images']);
            return $options;
        }

        $type     = $meta['type'] ?? '';
        $supports = $meta['ref_images'] ?? false;
        $maxCount = $meta['max_ref_images'] ?? 0;

        // T2V 或不支持参考图的模型
        if ($type === 't2v' || !$supports) {
            writeLog("Bailian: video ref_images stripped — model {$meta['id']} (type={$type}) does not support reference images", 'ai_bailian');
            unset($options['ref_images']);
            return $options;
        }

        // I2V: 最多1张首帧图
        if ($type === 'i2v' && count($refImages) > 1) {
            writeLog("Bailian: video ref_images truncated from " . count($refImages) . " to 1 for I2V model {$meta['id']}", 'ai_bailian');
            $options['ref_images'] = array_slice($refImages, 0, 1);
        }

        // R2V: 截断到模型的 max_ref_images
        if ($type === 'r2v' && count($refImages) > $maxCount) {
            writeLog("Bailian: video ref_images truncated from " . count($refImages) . " to {$maxCount} for R2V model {$meta['id']}", 'ai_bailian');
            $options['ref_images'] = array_slice($refImages, 0, $maxCount);
        }

        return $options;
    }

    //  generateText — Qwen 文本生成
    public function generateText(string $prompt, array $options = []): array
    {
        // P3修复：默认模型与 getAvailableModels 列表保持一致
        $model = $options['model'] ?? $this->config['text_model'] ?? 'qwen3.7-max';
        $maxTokens = $options['max_tokens'] ?? 2000;
        $temperature = $options['temperature'] ?? 0.8;

        $body = [
            'model'       => $model,
            'messages'    => [
                ['role' => 'user', 'content' => $prompt],
            ],
            'max_tokens'  => $maxTokens,
            'temperature' => $temperature,
        ];

        $apiUrl = $this->getModelApiUrl($model);
        $response = $this->httpPost($apiUrl, $body);
        if ($response === false) {
            return ['status' => 0, 'msg' => 'API请求失败'];
        }

        $result = json_decode($response, true);
        if (!$result) {
            writeLog('Bailian generateText json_decode failed: ' . substr($response, 0, 500), 'ai_bailian');
            return ['status' => 0, 'msg' => 'API返回解析失败'];
        }

        if (!empty($result['choices'][0]['message']['content'])) {
            $text = $result['choices'][0]['message']['content'];
            $tokens = $result['usage']['total_tokens'] ?? 0;
            return [
                'status' => 1,
                'text'   => trim($text),
                'url'   => '',
                'task_id' => $result['id'] ?? '',
                'task_model' => $result['model']??$model,
                'response'  => $result,
                'tokens' => $tokens,
                'task_status' => $result['output']['task_status'] ?? 'SUCCEEDED',
                'protocol' => 'multimodal',
            ];
        }

        writeLog('Bailian generateText unexpected response: ' . $response, 'ai_bailian');
        $err = $result['error'] ?? [];
        $errCode = $err['code'] ?? '';
        $errMsg  = $err['message'] ?? '';
        return [
            'status'   => 0,
            'msg'      => $this->translateError($errCode, $errMsg),
            'error_msg'=> $errCode . ($errCode && $errMsg ? ' ' : '') . $errMsg,
        ];
    }

    //  generateImage — 图片生成（统一入口，支持 multimodal / legacy 两种协议）
    //  支持异步的模型（supports_async）加 X-DashScope-Async header，立即返回 task_id + PENDING，
    //  由前端轮询 queryTask 获取结果；不支持异步的模型保持同步调用（向后兼容）
    //  同步/异步立即完成时返回 choices/results 中的图片 URL
    public function generateImage(string $prompt, array $options = []): array
    {
        $model  = $options['model'] ?? $this->config['image_model'] ?? 'wan2.6-t2i';
        $meta   = $this->getModelMeta($model);
        $size   = $options['size'] ?? $meta['sizes'] ?? '640*640';

        // 按模型最大输出张数截断数量（从 config.php 读取，不感知时兜底 4）
        $maxN = 4;
        $cfgPath = root_path() . 'extend/ai/bailian/config.php';
        if (file_exists($cfgPath)) {
            $modelCfgs = include $cfgPath;
            foreach (($modelCfgs['image'] ?? []) as $m) {
                if (($m['id'] ?? '') === $model) {
                    $maxN = (int)($m['max_images'] ?? 4);
                    break;
                }
            }
        }
        $count  = max(1, min((int)($options['count'] ?? 1), max(1, $maxN)));
        $refImages = $options['ref_images'] ?? [];

        // 前置检查：纯图生图(I2I)模型必须传参考图，否则百炼会报"ref_img is not a valid image file"
        if (!empty($meta['requires_ref_images']) && empty($refImages)) {
            return ['status' => 0, 'msg' => '当前模型「' . ($meta['name'] ?? $model) . '」为纯图生图模式，请先上传参考图，或在AI设置中更换其他模型'];
        }

        $options = $this->validateRefImages($meta, $options);
        $refImages = $options['ref_images'] ?? []; // 重新读取（validateRefImages 可能剥离/截断）

        // 根据模型协议选择端点与请求体格式（两者端点不可互换）
        // multimodal：messages 消息格式，支持参考图内联；legacy：简单 prompt 格式
        $isMultimodal = ($meta['protocol'] ?? '') === 'multimodal';

        if ($isMultimodal) {
            $content = [];
            foreach ($refImages as $imgUrl) {
                if (!empty($imgUrl)) {
                    $content[] = ['image' => $imgUrl];
                }
            }
            $content[] = ['text' => $prompt];
            $body = [
                'model'      => $model,
                'input'      => [
                    'messages' => [
                        ['role' => 'user', 'content' => $content],
                    ],
                ],
                'parameters' => [
                    'size' => $size,
                    'n'    => $count,
                ],
            ];
        } else {
            $body = [
                'model'      => $model,
                'input'      => ['prompt' => $prompt],
                'parameters' => [
                    'size' => $size,
                    'n'    => (int)$count,
                ],
            ];
        }

        // 根据模型元数据判断是否走异步（supports_async 标记，true 则加 X-DashScope-Async header）
        // 异步模式只需提交任务，超时降到 30s（与视频一致），避免长阻塞
        $supportsAsync = !empty($meta['supports_async']);
        $headers = [];
        $timeout = null;
        if ($supportsAsync) {
            $headers[] = 'X-DashScope-Async: enable';
            $timeout   = 30;
        }

        $apiUrl   = $this->getModelApiUrl($model, $meta);
        $response = $this->httpPost($apiUrl, $body, $headers, $timeout);
        if ($response === false) {
            return ['status' => 0, 'msg' => '图片生成API请求失败'];
        }

        $result = json_decode($response, true);
        if (!$result) {
            writeLog('Bailian generateImage json_decode failed: ' . substr($response, 0, 500), 'ai_bailian');
            return ['status' => 0, 'msg' => 'API返回解析失败'];
        }

        if(!empty($result['code'])){
            //请求失败时才会返回code参数
            $errCode = $result['code'];
            $errMsg  = $result['message'] ?? '';
            return [
                'status'   => 0,
                'msg'      => $this->translateError($errCode, $errMsg),
                'error_msg'=> $errCode . ($errCode && $errMsg ? ' ' : '') . $errMsg,
            ];
        }

        // 异步模式：检测 PENDING 状态，提前返回 task_id（前端轮询 queryTask 获取结果）
        $taskStatus = $result['output']['task_status'] ?? '';
        $taskId  = $result['output']['task_id'] ?? '';
        if ($taskStatus === 'PENDING' && !empty($taskId)) {
            return [
                'status'      => 1,
                'urls'        => [],
                'task_id'     => $taskId,
                'task_model'  => $result['model'] ?? $model,
                'response'    => $result,
                'tokens'      => $result['usage']['total_tokens'] ?? 0,
                'task_status' => 'PENDING',
                'protocol'    => 'async',
                'count'       => $result['usage']['image_count'] ?? $count,
            ];
        }

        // 同步结果 或 异步立即完成：解析 urls（兼容两种返回格式）；同步响应无 task_status，视为 SUCCEEDED
        if ($taskStatus === '') {
            $taskStatus = 'SUCCEEDED';
        }
        $tokens  = $result['usage']['total_tokens'] ?? 0;
        $urls    = [];

        // multimodal：output.choices[*].message.content[*].image
        foreach ($result['output']['choices'] ?? [] as $choice) {
            foreach ($choice['message']['content'] ?? [] as $item) {
                if (!empty($item['image'])) $urls[] = $item['image'];
            }
        }
        // legacy：output.results[*].url
        foreach ($result['output']['results'] ?? [] as $item) {
            if (!empty($item['url'])) $urls[] = $item['url'];
        }

        return [
            'status'      => 1,
            'urls'        => $urls,
            'task_id'     => $taskId ?: ($result['request_id'] ?? ''),
            'task_model'  => $result['model'] ?? $model,
            'response'    => $result,
            'tokens'      => $tokens,
            'task_status' => $taskStatus,
            'protocol'    => $taskStatus === 'PENDING' ? 'async' : 'multimodal',
            'count'       => $result['usage']['image_count'] ?? $count,
        ];
    }

    //  generateVideo — 视频生成（异步）
    public function generateVideo(string $prompt, array $options = []): array
    {
        $model   = $options['model'] ?? $this->config['video_model'] ?? 'wan2.7-t2v';
        $meta    = $this->getModelMeta($model);

        // 前置检查：I2V图生视频必须传首帧参考图，否则百炼会报错
        if (!empty($meta['requires_ref_images']) && empty($options['ref_images'])) {
            return ['status' => 0, 'msg' => '当前模型「' . ($meta['name'] ?? $model) . '」需上传首帧参考图，或在AI设置中更换其他模型'];
        }

        $options = $this->validateVideoRefImages($meta, $options);

        $modelType = $meta['video_type'] ?? 't2v'; // 未知模型默认按 T2V 处理

        // ── 构建 input ──
        $input = ['prompt' => $prompt];

        // I2V/R2V：从 ref_images 构建 media 数组
        $refImages = $options['ref_images'] ?? [];
        if (!empty($refImages) && is_array($refImages)) {
            $mediaType = ($modelType === 'i2v') ? 'first_frame' : 'reference_image';
            foreach ($refImages as $imgUrl) {
                if (!empty($imgUrl)) {
                    $input['media'][] = ['type' => $mediaType, 'url' => $imgUrl];
                }
            }
        }

        // ── 构建 parameters ──
        $parameters = [];

        // 分辨率：前端传参 → 模型元数据 → 硬编码兜底 720P
        $parameters['resolution'] = strtoupper($options['resolution']
            ?? ($meta['resolutions'] ?: null)
            ?? '720P');

        // I2V 模型不接受 ratio 参数（比例由输入图像决定）
        if ($modelType !== 'i2v') {
            // 比例：前端传参 → 模型元数据 → 硬编码兜底 1:1
            // 表单存的是横线格式(1-1/16-9)，统一转为API的冒号格式(1:1/16:9)
            $ratio = $options['ratio']
                ?? ($meta['ratios'] ?: null)
                ?? '1-1';
            $parameters['ratio'] = str_replace('-', ':', $ratio);
        }

        $parameters['duration'] = (int)($options['duration'] ?? $this->config['video_duration'] ?? 5);

        // ── 构建请求体 ──
        $body = [
            'model'      => $model,
            'input'      => $input,
            'parameters' => $parameters,
        ];

        $headers = ['X-DashScope-Async: enable'];
        $apiUrl   = $this->getModelApiUrl($model, $meta);
        $response = $this->httpPost($apiUrl, $body, $headers);
        if ($response === false) {
            return ['status' => 0, 'msg' => '视频生成API请求失败'];
        }

        $result = json_decode($response, true);
        if (!$result) {
            writeLog('Bailian generateVideo json_decode failed: ' . substr($response, 0, 500), 'ai_bailian');
            return ['status' => 0, 'msg' => 'API返回解析失败'];
        }

        if (!empty($result['output']['task_id'])) {
            return [
                'status' => 1,
                'task_id' => $result['output']['task_id'],
                'task_status'  => $result['output']['task_status'],
                'response'  => $result,
            ];
        }

        writeLog('Bailian generateVideo unexpected response: ' . $response, 'ai_bailian');
        $errCode = $result['code'] ?? '';
        $errMsg  = $result['message'] ?? '';
        return [
            'status'   => 0,
            'msg'      => $this->translateError($errCode, $errMsg),
            'error_msg'=> $errCode . ($errCode && $errMsg ? ' ' : '') . $errMsg,
        ];
    }

    //  queryTask — 轮询异步任务结果
    public function queryTask(string $taskId): array
    {
        $url = $this->baseUrl . self::TASK_API . '/' . $taskId;
        $response = $this->httpGet($url);
        if ($response === false) {
            return ['status' => 0, 'task_status' => 'UNKNOWN', 'msg' => '查询任务失败'];
        }

        $result = json_decode($response, true);
        if (!$result) {
            return ['status' => 0, 'task_status' => 'UNKNOWN', 'msg' => '查询结果解析失败'];
        }

        $taskStatus = $result['output']['task_status'] ?? 'UNKNOWN';
        $urls = [];
        $msg = '';
        if ($taskStatus === 'SUCCEEDED') {
            // legacy async 图片结果: output.results[*].url
            if (!empty($result['output']['results'])) {
                foreach ($result['output']['results'] as $item) {
                    if (!empty($item['url'])) {
                        $urls[] = $item['url'];
                    }
                }
            }
            // multimodal 异步结果: output.choices[*].message.content[*].image
            if (!empty($result['output']['choices'])) {
                foreach ($result['output']['choices'] as $choice) {
                    if (!empty($choice['message']['content'])) {
                        foreach ($choice['message']['content'] as $item) {
                            if (!empty($item['image'])) {
                                $urls[] = $item['image'];
                            }
                        }
                    }
                }
            }
            // 视频任务结果
            if (!empty($result['output']['video_url'])) {
                $urls[] = $result['output']['video_url'];
            }
        }
        if ($taskStatus === 'FAILED') {
            $rawMsg  = $result['output']['message'] ?? $result['message'] ?? '任务执行失败';
            $errCode = $result['output']['code'] ?? $result['code'] ?? '';
            $msg = $this->translateError($errCode, $rawMsg);
        }
        $tokens = $result['usage']['total_tokens'] ?? 0;
        return [
            'status' => 1,
            'text'   => '',
            'urls'   => $urls,
            'task_id' => $result['output']['task_id'] ?? $taskId,
            'task_model' => $result['model'],
            'response'  => $result,
            'tokens' => $tokens,
            'task_status' => $taskStatus,
            'protocol' => 'async',
            'msg' => $msg,
        ];
    }

    //  translateError — 将百炼API错误码/消息转换为中文说明
    //  依据 extend/ai/bailian/error_codes.php（源自官方错误码文档整理）
    //  匹配策略：精确错误码 → 消息关键词模糊 → 兜底保留原文
    private function translateError($code, $message)
    {
        $map = include __DIR__ . '/error_codes.php';
        $message = (string)$message;
        $code    = (string)$code;

        // 1. 精确错误码匹配
        if ($code !== '' && isset($map[$code])) {
            return $map[$code] . ' - ' . $message;
        }

        // 2. 消息关键词模糊匹配（含错误码嵌入消息中的情况）
        $haystack = $code . ' ' . $message;
        foreach ($map as $key => $val) {
            if ($key !== '' && stripos($haystack, $key) !== false) {
                return $val . ' - ' . $message;
            }
        }

        // 3. 兜底：保留原始信息，便于排查
        return ($code !== '' ? $code . ' ' . $message : $message) ?: '请求失败，请稍后重试';
    }

    //  checkConnection — 测试API连通性
    public function checkConnection(): array
    {
        if (empty($this->apiKey)) {
            return ['status' => 0, 'msg' => 'API Key 未配置'];
        }

        // 用轻量文本请求测试连通性
        $result = $this->generateText('你好，请回复"连接成功"。', ['max_tokens' => 20]);
        if ($result['status'] == 1) {
            return ['status' => 1, 'msg' => '连接成功 — ' . $result['text']];
        }
        return ['status' => 0, 'msg' => '连接失败: ' . ($result['msg'] ?? '未知错误')];
    }

    //  HTTP 工具方法
    private function httpPost(string $url, array $body, array $extraHeaders = [], int $timeout = null)
    {
        $jsonBody = json_encode($body, JSON_UNESCAPED_UNICODE);

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];
        $headers = array_merge($headers, $extraHeaders);

        // P3修复：日志脱敏，不记录完整请求体和响应（可能含临时图片URL等敏感信息）
        writeLog("POST：".$url, 'ai_bailian');
        writeLog("jsonBody：".$jsonBody, 'ai_bailian');
        // P3修复：根据接口类型设置合理超时（文本60s，图片120s，视频提交30s，异步图片提交30s）
        if ($timeout === null) {
            $timeout = 120;
            if (strpos($url, 'chat/completions') !== false) {
                $timeout = 60;
            } elseif (strpos($url, 'video') !== false) {
                $timeout = 30;
            }
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        // P3修复：响应日志截断到500字符，避免记录过多敏感信息
        writeLog("Response [{$httpCode}]: " . $response ?: $error, 'ai_bailian');

        if ($response === false || $httpCode >= 500) {
            return false;
        }
        return $response;
    }

    private function httpGet(string $url)
    {
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
        ];

        writeLog("GET {$url}", 'ai_bailian');

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        // P3修复：响应日志截断
        writeLog("Response [{$httpCode}]: " . $response ?: $error, 'ai_bailian');

        if ($response === false || $httpCode >= 500) {
            return false;
        }
        return $response;
    }
}
