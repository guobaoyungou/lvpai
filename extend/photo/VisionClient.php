<?php
// +----------------------------------------------------------------------
// | 创作应用 · 视觉大模型客户端（DashScope OpenAPI 兼容模式，零侵入新增）
// +----------------------------------------------------------------------
// | 场景：形象分析改造应用的自拍图像理解（qwen-vl 多模态对话）。
// | 密钥：复用平台 AI 配置 AiHelper::getConfig + applyProviderKey（bailian/alibaba 互通）；
// |       与 ai 驱动目录解耦——Bailian::generateText 仅支持纯文本 content，
// |       本客户端单点实现 image_url 多模态消息，不改既有任何驱动。
// | 约束：fail-closed（任何异常返回 ok=false，由调用方决定降级文案）；PHP 7.4 兼容。
// +----------------------------------------------------------------------
namespace photo;

class VisionClient
{
    /** 按量付费默认端点（与 ai\bailian\Bailian 保持一致） */
    const BASE_URL_DEFAULT = 'https://dashscope.aliyuncs.com';
    /** 兼容模式对话端点路径 */
    const CHAT_PATH = '/compatible-mode/v1/chat/completions';
    /** 默认视觉模型 */
    const DEFAULT_MODEL = 'qwen-vl-max';

    /**
     * 图像理解（单图 + 指令，同步返回文本）
     * @param int    $aid      租户ID
     * @param string $imageUrl 公网可访问图片 URL
     * @param string $prompt   分析指令
     * @param string $modelId  指定模型（空=默认 qwen-vl-max）
     * @return array ['ok'=>bool,'text'=>string,'error'=>string]
     */
    public static function describe($aid, $imageUrl, $prompt, $modelId = '')
    {
        $imageUrl = trim((string)$imageUrl);
        if ($imageUrl === '' || !preg_match('#^https?://#i', $imageUrl)) {
            return ['ok' => false, 'text' => '', 'error' => 'invalid image url'];
        }
        $cfg = \ai\AiHelper::getConfig(intval($aid), 0);
        if (!$cfg || empty($cfg['api_key'])) return ['ok' => false, 'text' => '', 'error' => 'AI 未配置'];
        $cfg = \ai\AiHelper::applyProviderKey(intval($aid), 'bailian', $cfg);
        if (empty($cfg['api_key'])) return ['ok' => false, 'text' => '', 'error' => 'AI 未配置'];

        $base = !empty($cfg['base_url']) ? rtrim((string)$cfg['base_url'], '/') : self::BASE_URL_DEFAULT;
        $model = trim((string)$modelId) !== '' ? trim((string)$modelId) : self::DEFAULT_MODEL;
        $body = json_encode([
            'model' => $model,
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'image_url', 'image_url' => ['url' => $imageUrl]],
                    ['type' => 'text', 'text' => $prompt],
                ],
            ]],
            'max_tokens' => 2000,
            'temperature' => 0.3,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $ch = curl_init($base . self::CHAT_PATH);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $cfg['api_key'],
            ],
        ]);
        $response = curl_exec($ch);
        $errNo = curl_errno($ch);
        $errMsg = curl_error($ch);
        curl_close($ch);
        if ($errNo) {
            if (function_exists('writeLog')) writeLog('vision curl err=' . $errMsg, 'photo');
            return ['ok' => false, 'text' => '', 'error' => '请求视觉模型失败'];
        }
        $result = json_decode((string)$response, true);
        if (!is_array($result)) {
            if (function_exists('writeLog')) writeLog('vision json err resp=' . mb_substr((string)$response, 0, 300), 'photo');
            return ['ok' => false, 'text' => '', 'error' => '视觉模型返回解析失败'];
        }
        $text = isset($result['choices'][0]['message']['content']) ? (string)$result['choices'][0]['message']['content'] : '';
        if (trim($text) === '') {
            $ec = isset($result['error']['code']) ? $result['error']['code'] : '';
            $em = isset($result['error']['message']) ? $result['error']['message'] : '';
            if (function_exists('writeLog')) writeLog('vision empty resp code=' . $ec . ' msg=' . $em, 'photo');
            return ['ok' => false, 'text' => '', 'error' => $ec !== '' ? ('视觉模型错误:' . $ec) : '视觉模型无结果'];
        }
        return ['ok' => true, 'text' => $text, 'error' => ''];
    }
}
