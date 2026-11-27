<?php
/**
 * 点大商城（www.diandashop.com） - 微信公众号小程序商城系统!
 * Copyright © 2020 山东点大网络科技有限公司 保留所有权利
 * =========================================================
 * 版本：V2
 * 授权主体：shop.guobaoyungou.cn
 * 授权域名：guobaoyungou.cn
 * 授权码：TZJcxBSGGdtDBIxFerKVJo
 * ----------------------------------------------
 * 您只能在商业授权范围内使用，不可二次转售、分发、分享、传播
 * 任何企业和个人不得对代码以任何目的任何形式的再发布
 * =========================================================
 */

// +----------------------------------------------------------------------
// | AI API 控制器
// +----------------------------------------------------------------------
namespace app\controller\extend\ai;

use app\controller\Common;
use think\facade\Db;

class ApiAi extends Common
{
    public $provider = null;

    /**
     * 生成类型配置：只保留各类型真正不同的字段，其余推导
     * api: API类别(text/image/video) → 派生 generate*, *_model, writeLog type
     * prompt: buildPrompt()用的提示词类型键名
     */
    private static $typeConfig = [
        'name'      => [
            'api' => 'generateText', //api方法，对应extend/ai/bailian/Bailian.php
            'prompt' => 'name', //提示词类型，对应getDefaultPrompts方法
            'modelkey'=>'text_model', //模型键名，对应AI配置中的模型选择
            'has_product' => true, //是否需要产品名
            'has_ref' => false, //是否需要参考图
            'has_count' => false //是否需要数量
        ],
        'sellpoint' => ['api' => 'generateText',  'prompt' => 'sellpoint','modelkey'=>'text_model',  'has_product' => true,  'has_ref' => false, 'has_count' => false],
        'pic'       => ['api' => 'generateImage', 'prompt' => 'image','modelkey'=>'image_model',     'has_product' => true,  'has_ref' => true,  'has_count' => true],
        'pics'      => ['api' => 'generateImage', 'prompt' => 'image','modelkey'=>'image_model',     'has_product' => true,  'has_ref' => true,  'has_count' => true],
        'video'     => ['api' => 'generateVideo', 'prompt' => 'video','modelkey'=>'video_model',  'has_product' => true,  'has_ref' => true,  'has_count' => false],
    ];

    public function initialize()
    {
        parent::initialize();
        // 获取 AI 实例
        $provider = \ai\AiHelper::getProvider($this->aid,$this->bid);
        if (!$provider) {
            throw new \think\HttpResponseException(json(['status' => 0, 'msg' => 'AI 功能未配置或已停用']));
        }
        $this->provider = $provider;
    }

    //ai生成入口
    public function generate(){
        $type = input('post.generate_type', 'name');
        $cfg  = self::$typeConfig[$type] ?? null;
        if (!$cfg) {
            return json(['status' => 0, 'msg' => '未知生成类型']);
        }

        $aid   = $this->aid;
        $proid = intval(input('post.proid', 0));
        $promptIn = trim(input('post.prompt', ''));
        $apiMethod       = $cfg['api'];
        $modelKey  = $cfg['modelkey'];
        $set = Db::name('ai_set')
            ->where('aid', $aid)
            ->where('bid', 0)
            ->where('status', 1)
            ->find();
        $enable_field = $set['enable_field'] ?explode(',',$set['enable_field']):[];
        if (!in_array($type, $enable_field) && !in_array('all',$enable_field)) {
            return json(['status' => 0, 'msg' => $type . '生成功能未开启']);
        }

        // 条件参数
        $productName = $cfg['has_product'] ? trim(input('post.product_name', '')) : '';
        $count       = $cfg['has_count']   ? max(1, intval(input('post.count', 1))) : 1;
        $refImages   = $cfg['has_ref']     ? $this->_normalizeRefImages(input('post.ref_images/a', [])) : [];

        if(empty($promptIn) && empty($proid) && empty($refImages)){
            return json(['status' => 0, 'msg' => '请输入补充描述']);
        }

        // 当前使用的模型
        $config  = \ai\AiHelper::getConfig($aid,$this->bid);
        $modelId = $config[$modelKey] ?? '';
        $model = $this->provider->getModelMeta($modelId);

        if(!$model){
            return json(['status'=>0,'msg'=>'未匹配到可使用的模型']);
        }

        // 按模型最大输出张数截断数量（仅图片类型，从 config.php 读取）
        if ($cfg['has_count']) {
            $maxCount = 4;
            $cfgPath = root_path() . 'extend/ai/bailian/config.php';
            if (file_exists($cfgPath)) {
                $modelCfgs = include $cfgPath;
                foreach (($modelCfgs['image'] ?? []) as $m) {
                    if (($m['id'] ?? '') === $modelId) {
                        $maxCount = (int)($m['max_images'] ?? 4);
                        break;
                    }
                }
            }
            $count = min($count, max(1, $maxCount));
        }

        // 参考图数量限制：按模型 max_ref_images 截断（config.php 导入 ai_model 表，与 Bailian validate 同源）
        if ($cfg['has_ref'] && !empty($refImages)) {
            $maxRefImages = (int)($model['max_ref_images'] ?? 0);
            if ($maxRefImages > 0 && count($refImages) > $maxRefImages) {
                $refImages = array_slice($refImages, 0, $maxRefImages);
            }
        }

        // 视频时长（用于余额预检和扣费）
        $videoDuration = 0;
        if ($type === 'video') {
            $videoDuration = intval(input('post.duration', 0));
        }

        // 按模型计费 检查余额（统一按Token检查）
        $check = $this->_checkToken($model, $count, $videoDuration);
        if (!$check['status']) return json($check);

        // 纯图生图(I2I)模型必须传参考图
        if (!empty($model['requires_ref_images']) && empty($refImages)) {
            return json(['status' => 0, 'msg' => '当前模型「' . ($model['name'] ?? $modelId) . '」为纯图生图模式，请先上传参考图，或在AI设置中更换其他模型']);
        }

        // 组装上下文（用于自定义模板占位符回填；默认路径下商品信息已由前台正文承载）
        $context = $this->buildContext($proid);
        if ($productName !== '') $context['product_name'] = $productName;

        // 构建提示词：系统提示词（getDefaultPrompts）由服务端前置拼接，不暴露给前台
        $prompt = $this->assemblePrompt($type, $promptIn, $context);

        // 构建 API 选项
        $apiOptions = [];
        if ($cfg['has_count']) $apiOptions['count'] = $count;
        if ($cfg['has_ref'] && !empty($refImages)) $apiOptions['ref_images'] = $refImages;
        if ($type === 'video') {
            if ($videoDuration > 0) $apiOptions['duration'] = $videoDuration;
        }

        // 调用 API
        $startTime = microtime(true);
        $result    = $this->provider->{$apiMethod}($prompt, $apiOptions);
        $costMs    = intval((microtime(true) - $startTime) * 1000);
        if(empty($result['task_model'])){
            $result['task_model'] = $modelId;
        }
        if($type == 'video'){
            $result['duration']    = $apiOptions['duration']??0;//视频时长
        }
        // 写日志
        $response = $result['response'] ?? [];
        // 实际消耗金额（元）：文本用API token×官方定价，图片/视频用单价×数量
        $bp = [
            'token_rate'       => (int)($config['token_rate'] ?? 1000),
            'token_multiplier' => (float)($config['token_multiplier'] ?? 1.0),
        ];
        $resl_cacl = \ai\AiHelper::calcTokenCost($model, $result, $count, $videoDuration, $bp['token_rate'], $bp['token_multiplier']);
        $moneyUsed = $resl_cacl['money'];
        $log = [
            'aid'         => $aid,
            'bid'         => $this->bid,
            'admin_id'    => $this->uid,
            'api_key'     => $config['api_key'],
            'module'      => 'shop_product',
            'ref_id'      => $proid,
            'field_name'  => $type,
            'model_type'  => $cfg['modelkey'],
            'input'       => $promptIn,
            'result_text' => $result['text'] ?? '',
            'result_urls' => is_array($result['urls']) ? implode(', ', $result['urls']) : ($result['urls'] ?? ''),
            'tokens_used' => $result['tokens'] ?? 0,
            'money_used'  => $moneyUsed,
            'cost_ms'     => $costMs,
            'status'      => $result['status'] ?? 1,
            'error_msg'   => $result['error_msg'] ?? '',
            'task_id'     => $result['task_id'] ?? '',
            'task_model'  => $result['task_model'] ?? '',
            'task_status'  => $result['task_status'] ?? '',
            'task_result'    => is_array($response) ? json_encode($response, JSON_UNESCAPED_UNICODE) : '',
            'createtime'  => time(),
        ];
        if($cfg['modelkey']=='text_model'){
            $log['is_download'] = 1;
        }
        $logId = Db::name('ai_log')->insertGetId($log);

        if ($result['status'] != 1) {
            return json(['status' => 0, 'msg' => $result['msg'] ?? '生成失败，请重试']);
        }

        $ret  = [
            'task_id'  => $result['task_id'] ?? '',
            'status'   => $result['task_status'],
            'protocol' => $result['protocol'] ?? 'multimodal',
            'urls'     => $result['urls'],
            'log_id'   => $logId,
            'count'    => $result['count'] ?? $count,//图片张数
            'text' => $result['text'],
        ];

        // 扣除商户token
        Db::startTrans();
        try {
            $res_wallet = $this->_deductToken($type, $model, $result, $count, $videoDuration, $proid, $result['task_id'] ?? '', $logId);
            Db::name('ai_log')->where('id',$logId)->update(['charge_type'=>'token','charge_value'=>$res_wallet['tokens']]);
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            writeLog('AI deduct failed: ' . $e->getMessage(), 'ai_api');
        }

        return json(['status' => 1, 'data' => $ret]);
    }

    /**
     * 预取商品信息正文供弹窗预填/编辑（不含系统提示词，不调用AI、不扣费）
     */
    public function getPrompt()
    {
        $type = input('post.generate_type', 'name');
        $cfg = self::$typeConfig[$type] ?? null;
        if (!$cfg) {
            return json(['status' => 0, 'msg' => '未知生成类型']);
        }
        $proid = intval(input('post.proid', 0));
        $productName = $cfg['has_product'] ? trim(input('post.product_name', '')) : '';
        $context = $this->buildContext($proid);
        if ($productName !== '') $context['product_name'] = $productName;
        return json(['status' => 1, 'data' => ['prompt' => $this->buildContextText($context)]]);
    }

    //  轮询任务结果 + 下载到本地
    public function queryTask()
    {
        $aid    = $this->aid;
        $taskId = trim(input('post.task_id', ''));
        $type   = trim(input('post.type', 'pic')); // pic / pics / video
        $logId  = intval(input('post.log_id', 0));

        if (empty($taskId)) {
            return json(['status' => 0, 'msg' => '缺少任务ID']);
        }

        $provider = $this->provider;
        $result   = $provider->queryTask($taskId);

        // 任务还在进行中
        if ($result['task_status'] === 'PENDING' || $result['task_status'] === 'RUNNING') {
            return json([
                'status'      => 1,
                'task_status' => 'PENDING',
            ]);
        }

        $return_data = ['status' => 0, 'task_status' => 'FAILED', 'msg' => '未知任务状态'];
        // 任务失败
        if ($result['task_status'] === 'FAILED') {
            $errorMsg = $result['msg'] ?? '任务执行失败';
            if ($logId) {
                $data_log = [
                    'status'    => 0,
                    'error_msg' => $errorMsg,
                    'task_status' => $result['task_status'],
                ];
                Db::name('ai_log')->where('id',$logId)->update($data_log);
                // 退还预扣费用（统一退还Token）
                $logInfo = Db::name('ai_log')->where('id', $logId)->where('aid', $this->aid)->field('bid,field_name,task_model,charge_type,charge_value')->find();
                if ($logInfo && $logInfo['bid'] > 0 && $logInfo['charge_value'] > 0 ) {
                    $refundBid = $logInfo['bid'];
                    \app\common\Business::addAiToken($this->aid, $refundBid, $logInfo['charge_value'], $logInfo['field_name'], '', 0, 'AI请求失败退款', $taskId);
                }
            }
            $return_data = [
                'status'      => 0,
                'task_status' => 'FAILED',
                'msg'         => $errorMsg,
            ];
        }

        // 任务成功 — 下载到本地
        if ($result['task_status'] === 'SUCCEEDED' && !empty($result['urls'])) {
            $mediaType = ($type === 'video') ? 'video' : 'image';
            $localUrls = [];
            foreach ($result['urls'] as $url) {
                $localPath = \ai\AiHelper::downloadMedia($url, $aid, $mediaType, $this->bid, $this->uid);
                if ($localPath) {
                    $localUrls[] = $localPath;
                }
            }
            if (empty($localUrls)) {
                $return_data = [
                    'status'      => 0,
                    'task_status' => 'SUCCEEDED',
                    'msg'         => '生成成功但图片下载失败，请重试',
                ];
            }else{
                $return_data = [
                    'status'      => 1,
                    'task_status' => 'SUCCEEDED',
                    'data'        => ['localUrls' => $localUrls],
                ];
            }
            $data_log = [
                'result_urls' => !empty($localUrls) ? implode(',', $localUrls) : implode(',', $result['urls']),
                'status' => 1,
                'task_status' => $result['task_status'],
                'is_download' => 1,
            ];
        }
        if ($logId && $data_log) {
            Db::name('ai_log')->where('id', $logId)->update($data_log);
        }
        return json($return_data);
    }

    //  根据 log_id 统一下载AI生成结果到本地（图片/视频通用，不分单张/多张）
    public function downloadImage()
    {
        $aid   = $this->aid;
        $logId = intval(input('post.log_id', 0));
        if ($logId <= 0) {
            return json(['status' => 0, 'msg' => 'log_id不能为空']);
        }

        $log = Db::name('ai_log')
            ->where('id', $logId)
            ->where('aid', $aid)
            ->find();
        if (empty($log)) {
            return json(['status' => 0, 'msg' => '日志记录不存在']);
        }

        // 异步轮询路径：queryTask 已下载并写入 result（逗号分隔的本地路径），直接复用避免重复下载
        $existingResult = trim($log['result'] ?? '');
        if (!empty($existingResult) && substr($existingResult, 0, 1) !== '{' && substr($existingResult, 0, 1) !== '[') {
            $localPaths = array_values(array_filter(array_map('trim', explode(',', $existingResult))));
            if (!empty($localPaths)) {
                return json(['status' => 1, 'data' => ['localPaths' => $localPaths]]);
            }
        }

        // 已由 queryTask 异步轮询路径下载过（result_urls 已存本地路径），直接返回避免重复下载
        if ($log['is_download'] == 1) {
            $localPaths = array_values(array_filter(array_map('trim', explode(',', $log['result_urls']))));
            if (!empty($localPaths)) {
                return json(['status' => 1, 'data' => ['localPaths' => $localPaths]]);
            }
        }

        $resultUrls = trim($log['result_urls'] ?? '');
        if (empty($resultUrls)) {
            return json(['status' => 0, 'msg' => '没有可下载的结果']);
        }

        // 解析 result_urls（逗号分隔，兼容 ", " 与 ","）
        $urls = preg_split('/,\s*/', $resultUrls);
        $urls = array_values(array_filter(array_map('trim', $urls)));
        if (empty($urls)) {
            return json(['status' => 0, 'msg' => '没有可下载的URL']);
        }

        // 根据字段类型判断媒体类型（video 类型 → 视频，其余 → 图片）
        $fieldName = $log['field_name'] ?? '';
        $logType   = $log['type'] ?? '';
        $isVideo   = (stripos($fieldName, 'video') !== false) || (stripos($logType, 'video') !== false);
        $mediaType = $isVideo ? 'video' : 'image';

        $localPaths = [];
        foreach ($urls as $remoteUrl) {
            $localPath = \ai\AiHelper::downloadMedia($remoteUrl, $aid, $mediaType, $this->bid, $this->uid);
            if ($localPath) {
                $localPaths[] = $localPath;
            }
        }
        if (empty($localPaths)) {
            return json(['status' => 0, 'msg' => '下载失败，请检查网络或文件URL']);
        }

        // 本地路径写回 ai_log.result，避免后续重复下载
        Db::name('ai_log')->where('id', $logId)->update([
            'result_urls' => implode(',', $localPaths),
            'is_download'      => 1,
        ]);

        return json(['status' => 1,'task_status' => 'DOWNLOADED', 'data' => ['localPaths' => $localPaths]]);
    }

    /**
     * 生成前检查余额（仅bid>0时，统一按Token检查）
     * @param array $model    模型元数据
     * @param int   $count    图片张数
     * @param int   $duration 视频秒数
     * @return array
     */
    private function _checkToken(array $model, int $count = 1, int $duration = 0)
    {
        if ($this->bid <= 0) return ['status'=>1,'msg'=>''];

        // 预检用估算token
        $config = \ai\AiHelper::getConfig($this->aid, $this->bid) ?: [];
        $bp = [
            'token_rate'       => (int)($config['token_rate'] ?? 1000),
            'token_multiplier' => (float)($config['token_multiplier'] ?? 1.0),
        ];
        $result = [
            'response' => ['usage' => ['prompt_tokens' => 50,'completion_tokens'=>1000]],
        ];
        $cost = \ai\AiHelper::calcTokenCost($model, $result, $count, $duration, $bp['token_rate'], $bp['token_multiplier']);
        if ($cost['tokens'] <= 0) {
            return ['status'=>1,'msg'=>''];
        }
        $business = Db::name('business')->where('aid',$this->aid)->where('id',$this->bid)->field('ai_tokens')->find();
        if (($business['ai_tokens'] ?? 0) < $cost['tokens'] || $business['ai_tokens'] <= 0) {
            return ['status' => 0, 'msg' => 'Token余额不足，请先购买AI流量包'];
        }
        return ['status'=>1,'msg'=>''];
    }

    /**
     * 生成成功后扣费（仅bid>0时，统一扣除 ai_tokens）
     * @param string $type     生成类型 name/sellpoint/pic/pics/video（写token日志用）
     * @param array  $model    模型元数据
     * @param array  $result   API返回结果（含 response.usage / count / duration）
     * @param int    $count    图片张数
     * @param int    $duration 视频秒数
     * @param int    $proid    商品ID（日志参考）
     * @param string $taskId   异步任务ID
     * @param int    $aiLogId  关联 ddwx_ai_log.id
     * @return array ['tokens'=>int,'yuan'=>float]
     */
    private function _deductToken(string $type, array $model, array $result, int $count = 1, int $duration = 0, int $proid = 0, string $taskId = '', int $aiLogId = 0): array
    {
        if ($this->bid <= 0) return ['tokens'=>0,'yuan'=>0];
        $config = \ai\AiHelper::getConfig($this->aid, $this->bid) ?: [];
        $bp = [
            'token_rate'       => (int)($config['token_rate'] ?? 1000),
            'token_multiplier' => (float)($config['token_multiplier'] ?? 1.0),
        ];
        $cost = \ai\AiHelper::calcTokenCost($model, $result, $count, $duration, $bp['token_rate'], $bp['token_multiplier']);

        if ($cost['tokens'] > 0) {
            $taskStatus = $taskId ? 'PENDING' : '';
            $remark     = 'AI生成消耗, 模型ID:' . ($model['model_id'] ?? '') . ', 产品ID:' . $proid . ', type:' . $type;
            \app\common\Business::addAiToken($this->aid, $this->bid, -$cost['tokens'], $type, 'shop', $proid, $remark, $taskId, $taskStatus, '', $aiLogId);
        }
        return $cost;
    }


    /**
     * 处理参考图：本站图片读取文件转 Base64 直传百炼（避免百炼通过URL下载失败）
     * 外部公网图片保留 URL 让百炼自行下载
     * @param array $urls 参考图URL列表
     * @return array 处理后的图片列表（base64 data URI 或 外部URL）
     */
    private function _normalizeRefImages(array $urls): array
    {
        $result = [];
        $preUrl = rtrim(PRE_URL, '/');
        $mimeMap = [
            'jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png',
            'gif'=>'image/gif','webp'=>'image/webp','bmp'=>'image/bmp',
            'tiff'=>'image/tiff','tif'=>'image/tiff',
        ];
        $maxSize = 10 * 1024 * 1024; // 百炼单图限制 10MB

        foreach ($urls as $url) {
            $url = trim($url);
            if (empty($url)) continue;

            // 已是 base64 data URI，直接使用
            if (stripos($url, 'data:image/') === 0) {
                $result[] = $url;
                continue;
            }

            // 解析为本站文件路径（相对路径 或 本站域名开头的完整URL）
            $localPath = '';
            if (!preg_match('/^https?:\/\//i', $url)) {
                $localPath = ROOT_PATH . ltrim($url, '/');
            } elseif (strpos($url, $preUrl) === 0) {
                $localPath = ROOT_PATH . ltrim(substr($url, strlen($preUrl)), '/');
            }

            // 本站图片：读取文件转 Base64（百炼多模态API支持 data:image 格式）
            if ($localPath && is_file($localPath)) {
                if (filesize($localPath) > $maxSize) {
                    writeLog('AI ref_image >10MB skipped: ' . $localPath, 'ai_api');
                    continue; // 超限跳过，避免整个请求失败
                }
                $imgData = @file_get_contents($localPath);
                if ($imgData !== false) {
                    $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
                    $mime = $mimeMap[$ext] ?? 'image/jpeg';
                    $result[] = 'data:' . $mime . ';base64,' . base64_encode($imgData);
                    continue;
                }
            }

            // 外部URL 或 本地读取失败：下载后转 Base64
            // 避免百炼通过URL下载失败（DNS解析/网络/鉴权等），统一改为 data URI 直传
            $downloaded = \ai\AiHelper::downloadToMemory($url, $maxSize);
            if ($downloaded !== null) {
                $mime = $downloaded['mime'];
                if (!$mime) {
                    $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
                    $mime = $mimeMap[$ext] ?? 'image/jpeg';
                }
                $result[] = 'data:' . $mime . ';base64,' . base64_encode($downloaded['data']);
            } else {
                // 下载失败：保留原URL让百炼自行下载
                writeLog('AI ref_image download failed, keep original url: ' . $url, 'ai_api');
                $result[] = $url;
            }
        }
        return $result;
    }

    /**
     * 收集商品上下文信息
     */
    private function buildContext(int $proid): array
    {
        $context = [
            'category_path' => '',
            'spec_summary'  => '',
            'product_name'  => '',
        ];

        if ($proid <= 0) {
            return $context;
        }

        // 获取商品信息
        $product = Db::name('shop_product')->where('id', $proid)->find();
        if ($product) {
            // 分类路径
            if (!empty($product['cid'])) {
                $context['category_path'] = \ai\AiHelper::getCategoryPath($product['cid']);
            }
            // 商品名称（如果已有）
            if (!empty($product['name'])) {
                $context['product_name'] = $product['name'];
            }
            // 规格摘要
            $context['spec_summary'] = \ai\AiHelper::getSpecSummary($proid);
        }

        return $context;
    }

    /**
     * 商品信息正文：分类/名称/规格拼接为可编辑文本（不含系统提示词）
     */
    private function buildContextText(array $context): string
    {
        $lines = [];
        if (!empty($context['category_path'])) $lines[] = '商品分类: ' . $context['category_path'];
        if (!empty($context['product_name'])) $lines[] = '已有商品名称: ' . $context['product_name'];
        if (!empty($context['spec_summary'])) $lines[] = $context['spec_summary'];
        return implode("\n", $lines);
    }

    /**
     * 组装最终提示词：自定义模板/默认模板 + 用户正文（仅组装，不调用AI、不扣费）
     */
    private function assemblePrompt(string $type, string $promptIn, array $context): string
    {
        $cfg = self::$typeConfig[$type] ?? null;
        if (!$cfg) return '';
        $config = \ai\AiHelper::getConfig($this->aid, $this->bid);
        $prompt_template = $config['prompt_template_' . $type] ?? '';
        return $this->buildPrompt($cfg['prompt'], $prompt_template, $promptIn, $context);
    }

    /**
     * 构建提示词：自定义模板（占位符替换）或 默认模板（系统提示词 + 用户正文）
     */
    private function buildPrompt(string $type, string $template, string $userInput, array $context): string
    {
        // 1. 使用自定义模板（如果配置了）
        if (!empty($template)) {
            // 模板变量替换
            $tpl = $template;
            $tpl = str_replace('{{category_path}}', $context['category_path'] ?? '', $tpl);
            $tpl = str_replace('{{spec_summary}}', $context['spec_summary'] ?? '', $tpl);
            $tpl = str_replace('{{product_name}}', $context['product_name'] ?? '', $tpl);
            $tpl = str_replace('{{user_input}}', $userInput, $tpl);
            return $tpl;
        }

        // 2. 默认模板：系统提示词前置拼接；商品信息正文（含用户补充）由前台文本框承载
        $defaults = $this->getDefaultPrompts();
        $basePrompt = $defaults[$type] ?? '';
        if (trim($userInput) === '') {
            return $basePrompt;
        }
        return $basePrompt . "\n\n" . $userInput;
    }

    /**
     * 各类型的默认提示词
     */
    private function getDefaultPrompts(): array
    {
        return [
            'name' => '你是一位专业的电商文案专家。请根据以下商品信息，生成一个吸引人的商品名称。要求：简洁明了，突出卖点，适合电商平台展示，建议5-20字。只返回商品名称，不要包含其他说明。',
            'sellpoint' => '你是一位专业的电商文案专家。请根据以下商品信息，生成商品卖点描述。要求：提炼核心卖点，语言精炼有吸引力，建议10-60字。只返回卖点文字，不要包含其他说明。',
            'image' => '你是一位专业的商品摄影创意专家。请根据以下商品信息，为AI图片生成工具编写一段详细的图片描述提示词。要求：描述商品的场景图、细节清晰、光线自然、适合电商主图使用。用中文描述，200字以内。',
            'video' => '你是一位专业的商品视频创意专家。请根据以下商品信息，为AI视频生成工具编写一段视频描述提示词。要求：描述商品的动态展示场景、突出产品特点、适合电商短视频使用。用中文描述，200字以内。',
        ];
    }

}
