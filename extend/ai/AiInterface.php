<?php
// +----------------------------------------------------------------------
// | AI通用生成模块 — 抽象接口（多模型支持）
// +----------------------------------------------------------------------
namespace ai;

interface AiInterface
{
    /**
     * 文本生成（同步返回结果）
     * @param string $prompt  提示词
     * @param array  $options 可选参数 {model, max_tokens, temperature}
     * @return array {status:1|0, data:{text:'...'}, msg:'...'}
     */
    public function generateText(string $prompt, array $options = []): array;

    /**
     * 图片生成（同步或异步取决于模型协议）
     * 同步模型直接返回 {status:1, data:{urls:[...]}}
     * 异步模型返回 {status:1, data:{task_id:'...', status:'PENDING'}}
     * @param string $prompt  提示词
     * @param array  $options 可选参数 {model, size, count}
     * @return array
     */
    public function generateImage(string $prompt, array $options = []): array;

    /**
     * 视频生成（异步，返回任务ID）
     * @param string $prompt  提示词
     * @param array  $options 可选参数 {model}
     * @return array {status:1, data:{task_id:'...', status:'PENDING'}}
     */
    public function generateVideo(string $prompt, array $options = []): array;

    /**
     * 轮询异步任务结果
     * @param string $taskId 任务ID
     * @return array {status:1|0, task_status:'SUCCEEDED'|'PENDING'|'FAILED'|'UNKNOWN', data:{urls:[...]}, msg:'...'}
     */
    public function queryTask(string $taskId): array;

    /**
     * 测试API连通性
     * @return array {status:1|0, msg:'...'}
     */
    public function checkConnection(): array;

    /**
     * 获取此提供商的可用模型列表（静态列表，不依赖API Key）
     * @return array {text:[{id, name, desc}], image:[{id, name, desc, protocol, sizes}], video:[{id, name, desc}]}
     */
    public function getAvailableModels(): array;
}
