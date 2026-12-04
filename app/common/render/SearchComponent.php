<?php
/**
 * 搜索框组件渲染器：把后台勾选的「搜索范围」换算成 C 端跳转链接
 * ============================================================
 * 背景：搜索框组件（temp=search）无数据依赖，前端 dp-search 只把关键词拼到 params.hrefurl 后跳转，
 *       历史装修数据一律指向 /pagesM/shop/search（仅商品）。勾选创作类目后需要改指向创作搜索页，
 *       但不希望运营手填 URL、也不便改 uniapp（需重新编译 H5），故在此按参数换算。
 * 兼容：未勾选任何创作类目（含全部存量装修数据无 scope 字段）时原样返回，行为零变化；
 *       多选链接模式（openmore=1）由运营自配多条链接，同样不换算。
 */
namespace app\common\render;

class SearchComponent extends AbstractComponent
{
    /** 搜索范围维度（顺序同后台面板勾选项：商品 → 主题模板 → 照相馆模板 → 应用 → 工作流；结果页板块顺序由 h5/photo/search.html 自身决定） */
    private static $scopeKeys = ['pro', 'theme', 'tpl', 'app', 'wf'];

    /** 其中属于「创作」的类目，勾选任一即走创作搜索页 */
    private static $creationKeys = ['theme', 'tpl', 'app', 'wf'];

    protected function formatParams($params)
    {
        $scope = isset($params['scope']) && is_array($params['scope']) ? $params['scope'] : [];
        $keys = [];
        foreach (self::$scopeKeys as $k) {
            if (!empty($scope[$k])) $keys[] = $k;
        }
        $creation = array_values(array_intersect($keys, self::$creationKeys));
        if ($creation && empty($params['openmore'])) {
            $url = PRE_URL . '/h5/photo/search.html?scope=' . implode(',', $keys);
            $bid = isset($params['bid']) ? intval($params['bid']) : 0;
            if ($bid > 0) $url .= '&bid=' . $bid;
            $params['hrefurl'] = $url;
            // 供画布预览与排查显示实际生效范围（前端不消费）
            $params['search_scope'] = $keys;
        }
        return $params;
    }

    protected function formatData($data, $params)
    {
        return $data;
    }
}
