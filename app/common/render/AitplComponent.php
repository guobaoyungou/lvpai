<?php
/**
 * 猫头音AI照片模板 - 页面设计装修组件渲染器
 * temp = 'aitpl'，参照 ProductComponent（商品组件）实现：
 *   aitplfrom=0 手动选择：按 data 里 proid 实时重查模板（保持所选顺序）
 *   aitplfrom=1 自动跟随：按 sortby/proshownum 拉取全部上架模板
 * 输出统一字段：proid/name/pic/price/pricetxt/pricetype/media_type/category/hrefurl
 * 渲染端组件：uniapp components/dp-aitpl（需 HBuilderX 编译生效）
 */

namespace app\common\render;

use think\facade\Db;

class AitplComponent extends AbstractComponent
{
    protected function formatParams($params)
    {
        $params['aitplfrom'] = $params['aitplfrom'] ?? '1';
        $params['style'] = $params['style'] ?? '2';
        $params['sortby'] = $params['sortby'] ?? 'sort';
        $params['proshownum'] = intval($params['proshownum'] ?? 6);
        if ($params['proshownum'] <= 0) $params['proshownum'] = 6;
        $params['showname'] = $params['showname'] ?? '1';
        $params['showprice'] = $params['showprice'] ?? '1';
        $params['probgradius'] = $params['probgradius'] ?? 12;
        $params['picbgradius'] = $params['picbgradius'] ?? 0;
        return $params;
    }

    protected function formatData($data, $params)
    {
        $aid = $this['aid'];
        $where = [];
        $where[] = ['aid', '=', $aid];
        $where[] = ['status', '=', 1];
        $newdata = [];

        if ($params['aitplfrom'] == '0') { //手动选择
            $proids = [];
            foreach ($data as $d) {
                if (!empty($d['proid'])) $proids[] = intval($d['proid']);
            }
            if ($proids) {
                $list = Db::name('photo_template')
                    ->field('id,name,category,media_type,price,point_price,charge_mode,cover')
                    ->where($where)->where('id', 'in', $proids)->select()->toArray();
                $tplmap = [];
                foreach ($list as $item) { $tplmap[$item['id']] = $item; }
                foreach ($proids as $pid) { if (isset($tplmap[$pid])) $newdata[] = $tplmap[$pid]; }
            }
        } else { //全部上架模板
            $order = 'sort desc,id asc';
            if ($params['sortby'] == 'createtimedesc') $order = 'id desc';
            elseif ($params['sortby'] == 'createtime') $order = 'id asc';
            elseif ($params['sortby'] == 'rand') $order = Db::raw('rand()');
            $newdata = Db::name('photo_template')
                ->field('id,name,category,media_type,price,point_price,charge_mode,cover')
                ->where($where)->order($order)->limit($params['proshownum'])->select()->toArray();
        }

        $domain = PRE_URL;
        foreach ($newdata as &$item) {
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
            unset($item['cover'], $item['charge_mode'], $item['point_price']);
        }
        unset($item);

        return $newdata;
    }
}
