<?php
// +----------------------------------------------------------------------
// | AI通用生成模块 — 工厂方法
// +----------------------------------------------------------------------
namespace ai;

class AiFactory
{
    /**
     * 已注册的提供商映射
     */
    private static $providers = [
        'bailian' => \ai\bailian\Bailian::class,
        // 'openai'  => \ai\providers\OpenAI::class,    // 未来扩展
        // 'wenxin'  => \ai\providers\Wenxin::class,    // 未来扩展
    ];

    /**
     * 创建AI提供商实例
     * @param string $provider 提供商标识
     * @param array  $config   配置数组（从 ddwx_ai_set 读取的记录）
     * @return AiInterface|null
     */
    public static function create($aid,string $provider, array $config): ?AiInterface
    {
        if (!isset(self::$providers[$provider])) {
            return null;
        }
        $class = self::$providers[$provider];
        return new $class($aid,$config);
    }

    /**
     * 获取可用提供商列表
     * @return array ['bailian', 'openai', ...]
     */
    public static function getAvailableProviders(): array
    {
        return array_keys(self::$providers);
    }

    /**
     * 获取指定提供商的可用模型列表（以空配置实例化Provider）
     * @param string $provider 提供商标识
     * @return array {text:[], image:[], video:[]}
     */
    public static function getAvailableModels($aid,string $provider): array
    {
        if (!isset(self::$providers[$provider])) {
            return [];
        }
        $class = self::$providers[$provider];
        return (new $class($aid,[]))->getAvailableModels();
    }
}
