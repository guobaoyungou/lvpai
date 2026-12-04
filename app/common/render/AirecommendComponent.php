<?php
/**
 * AI照片模板 - 页面设计装修组件渲染器
 * temp = 'airecommend'（AI推荐组件），参照 AitplComponent（AI模板组件）实现：
 *   纯自动模式：从已上架的照片/视频模板（photo_template media_type photo/video）中，
 *   按当前用户画像个性化推荐排序 —— photo_order 历史创作记录聚合分类兴趣权重，
 *   叠加热度（status=3 完成订单数）、后台 sort 权重与随机抖动；游客/无画像新用户
 *   回落为热门+默认排序（冷启动兜底）。
 * 输出统一字段：proid/name/pic/price/pricetxt/pricetype/media_type/category/use_count/hrefurl/videosrc/avatar/profileurl
 * 渲染端组件：uniapp components/dp-airecommend（需编译部署 H5 产物生效）
 * 编辑器画布预览：DesignerPage api() op=selectairecommend 共用 recommendRows()（mid=0 热门排序）
 * 类名须为 AirecommendComponent：System::initpagecontent 按 temp=airecommend 经 ucfirst
 * 生成 app\\common\\render\\AirecommendComponent 自动分派（Linux 大小写敏感，不可驼峰混用）
 */

namespace app\common\render;

use think\facade\Db;

class AirecommendComponent extends AbstractComponent
{
    // 推荐候选池上限（内存评分排序，避免全表计算）
    const CANDIDATE_LIMIT = 200;

    protected function formatParams($params)
    {
        $params['shownum'] = intval($params['shownum'] ?? 6);
        if ($params['shownum'] <= 0) $params['shownum'] = 6;
        $params['mediatype'] = $params['mediatype'] ?? 'all';
        if (!in_array($params['mediatype'], ['all', 'photo', 'video'], true)) $params['mediatype'] = 'all';
        $params['showname'] = $params['showname'] ?? '1';
        $params['showprice'] = $params['showprice'] ?? '1';
        $params['showhot'] = $params['showhot'] ?? '1';
        $params['showvideo'] = $params['showvideo'] ?? '1';
        $params['showbtn'] = $params['showbtn'] ?? '1';
        $params['btntxt'] = $params['btntxt'] ?? '制作同款';
        $params['autoplay'] = $params['autoplay'] ?? '1';
        $params['probgradius'] = $params['probgradius'] ?? 12;
        return $params;
    }

    protected function formatData($data, $params)
    {
        // mid 由 System::initpagecontent 的 options 传入（游客为 0）
        return self::recommendRows($this['aid'], $params['shownum'], $params['mediatype'], intval($this['mid']));
    }

    /**
     * 推荐核心（前台渲染与编辑器画布预览共用单一实现）
     * $mid>0 且有历史创作时按画像加权，否则回落热门排序
     */
    public static function recommendRows($aid, $shownum, $mediatype = 'all', $mid = 0)
    {
        $shownum = max(1, intval($shownum));
        $where = [
            ['aid', '=', $aid],
            ['status', '=', 1],
            ['cover', '<>', ''],
        ];
        if (in_array($mediatype, ['photo', 'video'], true)) $where[] = ['media_type', '=', $mediatype];
        $rows = Db::name('photo_template')
            ->field('id,name,category,cate_id,media_type,price,point_price,charge_mode,cover,sort')
            ->where($where)->order('sort desc,id asc')->limit(self::CANDIDATE_LIMIT)
            ->select()->toArray();
        if (!$rows) return [];

        // 内容出品方头像：模板当前无归属用户（photo_template.bid 全 0），
        // 降级取租户品牌头像 admin_set.logo（后台画布预览同源占位）；创作者体系落地后
        // 此处按模板归属用户改查 member.headimg 输出真实头像，前端零改动
        $brandAvatar = '';
        $logo = Db::name('admin_set')->where('aid', $aid)->value('logo');
        if ($logo) {
            $brandAvatar = preg_match('/^https?:\\/\\//i', $logo) ? $logo : PRE_URL . '/' . ltrim($logo, '/');
        }

        // 热度：该模板真实完成订单数（官网口径 status=3）
        $tids = array_column($rows, 'id');
        $useCounts = Db::name('photo_order')
            ->where('aid', $aid)->where('template_id', 'in', $tids)
            ->where('status', 3)->where('isdel', 0)
            ->group('template_id')->column('COUNT(*)', 'template_id');

        // 画像：用户历史创作（photo_order）聚合模板分类偏好权重
        $cateWeight = [];
        if ($mid > 0) {
            $hisTids = Db::name('photo_order')
                ->where('aid', $aid)->where('mid', $mid)->where('isdel', 0)
                ->column('template_id');
            if ($hisTids) {
                $hisTids = array_values(array_unique(array_map('intval', $hisTids)));
                $cateRows = Db::name('photo_template')
                    ->where('aid', $aid)->where('id', 'in', $hisTids)
                    ->column('cate_id');
                foreach ($cateRows as $cid) {
                    $cid = intval($cid);
                    if ($cid > 0) $cateWeight[$cid] = ($cateWeight[$cid] ?? 0) + 1;
                }
            }
        }

        // 评分排序：兴趣优先 + 热度次之 + sort 兜底 + 随机抖动
        $domain = PRE_URL;
        foreach ($rows as &$row) {
            $useCount = isset($useCounts[$row['id']]) ? intval($useCounts[$row['id']]) : 0;
            $score = 3 * log(1 + $useCount) + intval($row['sort']) * 0.01 + mt_rand() / mt_getrandmax() * 0.5;
            if ($cateWeight) {
                $score += 2 * ($cateWeight[intval($row['cate_id'])] ?? 0);
            }
            $row['_score'] = $score;
            $row['use_count'] = $useCount;
        }
        unset($row);
        usort($rows, function ($a, $b) {
            return $b['_score'] <=> $a['_score'];
        });
        $rows = array_slice($rows, 0, $shownum);

        // 统一格式化（与 AitplComponent 普通模板分支同口径）
        foreach ($rows as &$item) {
            $item['proid'] = $item['id'];
            $item['pic'] = $item['cover'] ? $domain . '/' . ltrim($item['cover'], '/') : '';
            $item['price'] = floatval($item['price']);
            $item['point_price'] = intval($item['point_price']);
            if ($item['charge_mode'] == 'point') {
                $item['pricetype'] = 'point';
                $item['pricetxt'] = $item['point_price'] . '积分';
            } elseif ($item['price'] == 0) {
                $item['pricetype'] = 'free';
                $item['pricetxt'] = '免费';
            } else {
                $item['pricetype'] = 'money';
                $item['pricetxt'] = '¥' . $item['price'];
            }
            $item['hrefurl'] = 'url::' . $domain . '/h5/photo/template.html?id=' . $item['id'];
            // 互动栏：出品方头像 + 用户详情页跳转（创作者体系未落地，profileurl 预留空；
            // 前端有值则跳转，空则占位提示），点赞/评论/收藏计数由前端本地态驱动，无后端依赖
            $item['avatar'] = $brandAvatar;
            $item['profileurl'] = '';
            // 模板示例视频源预留位：photo_template 当前无模板级视频资源（视频为用户创作产物），
            // 后台配置示例视频后此处填入完整 URL，渲染端即可按 autoplay 开关静音循环播放
            $item['videosrc'] = '';
            unset($item['cover'], $item['charge_mode'], $item['point_price'], $item['_score']);
        }
        unset($item);
        return $rows;
    }
}
