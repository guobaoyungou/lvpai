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


namespace app\common\render;

class BusinessComponent extends AbstractComponent
{
    protected function formatParams($params)
    {
        // 容器样式
        $params['wrapperStyle'] = $this->stringifyStyle([
            'color' => $params['color'],
            'border-radius' => $this->fromatBgradius($params),
            'background' => $this->renderBackground($params),
            'margin' => $this->fromatMargin($params),
            'padding' => $this->fromatPadding($params)
        ]);

        // 按钮样式
        $params['buttonStyle'] = $this->stringifyStyle([
            'color' => t('color1'),
            'background' => 'rgba('.t('color1rgb').',0.1)',
        ]);

        // 促销样式
        $params['cuxiaoBoxStyle'] = $this->stringifyStyle([
            'background' => 'linear-gradient(180deg,rgba('.t('color1rgb').',0.2),rgba('.t('color1rgb').',0) 60%)'
        ]);

        // 促销类型样式
        $params['cuxiaoTypeStyle'] = $this->stringifyStyle([
            'background' => 'rgba(' . t('color1rgb') . ',0.12)',
            'color' => t('color1')
        ]);

        // 展示样式
        if (!empty($params['showstyle']) && $params['showstyle'] =='2') {
            $params['showstyle'] = '2';
        } else {
            $params['showstyle'] = '1';
        }

        return $params;
    }



    protected function formatData($data, $params)
    {
        foreach ($data as &$item) {
            $this->formatDataItem($item, $params);
        }
        return $data;
    }

    /**
     * 格式化数据项
     */
    private function formatDataItem(&$item, $params)
    {
        $list = [];

        if (!empty($item['rate_back']) && $item['rate_back'] > 0) {
            $list[] = [
                'name' => 'rate_back',
                'itemStyle' => $this->stringifyStyle([
                    'color' => t('color1'),
                    'border-color' => t('color1')
                ]),
                'labelStyle' => $this->stringifyStyle([
                    'background-color' => t('color1')
                ]),
                'label' => '返',
                'value' => $item['rate_back'] . '%'
            ];
        }
        
        if (!empty($item['scoredkmaxpercent']) && $item['scoredkmaxpercent'] > 0) {
            $list[] = [
                'name' => 'scoredkmaxpercent',
                'itemStyle' => $this->stringifyStyle([
                    'color' => t('color1'),
                    'border-color' => t('color1')
                ]),
                'labelStyle' => $this->stringifyStyle([
                    'background-color' => t('color1')
                ]),
                'label' => '积',
                'value' => $item['scoredkmaxpercent'] . '%'
            ];
        }

        $item['ratioList'] = $list;

        // 处理跳转链接
        $this->formatBusinessUrl($item, $params);

        // 商品列表
        if (!empty($item['prolist'])) {
            foreach ($item['prolist'] as &$pItem) {
                $pItem['toUrl'] = ($pItem['module'] == 'yuyue' ? '/activity/yuyue/product?id=' : '/pagesM/shop/product?id=') . $pItem['id'];
            }
        }

        // 免单数据
        if ($params['showbusinessmiandan'] != 1 || $params['miandanset_status'] != 1) {
            $item['miandanprolist'] = [];
        }

        // 促销数据
        if ($params['showseckill'] != 1 && $params['showtuangou'] != 1 && $params['showkanjia'] != 1 && $params['showcollage'] != 1 && $params['showluckycollage'] != 1) {
            $item['cuxiaoprolist'] = [];
        }

        // 遍历促销数据处理
        if (!empty($item['cuxiaoprolist'])) {
            foreach ($item['cuxiaoprolist'] as &$cxItem) {
                // 跳转链接
                $cxItem['toUrl'] = '\/activity\/' . $cxItem['product_type'] . '\/product?id=' . $cxItem['id'];
                // 是否显示价格
                $cxItem['showMarketPrice'] = $cxItem['product_type']=='seckill' && !empty($cxItem['market_price']) && $cxItem['market_price'] > $cxItem['sell_price'];
                // 产品类型
                $cxItem['productTypeText'] = $this->productTypeText($cxItem['product_type']);
                // 统计数据
                if ($cxItem['product_type'] == 'seckill') {
                    $cxItem['statistics'] = "已抢购{$cxItem['sales']}件";
                } elseif ($cxItem['product_type'] == 'kanjia') {
                    $cxItem['statistics'] = "已砍走{$cxItem['sales']}件";
                } elseif ($cxItem['product_type'] == 'collage' || $cxItem['product_type'] == 'luckycollage') {
                    $cxItem['statistics'] = "{$cxItem['teamnum']}人拼";
                } else {
                    $cxItem['statistics'] = '';
                }
            }
        }
    }

    /**
     * 格式化商户跳转链接
     */
    private function formatBusinessUrl(&$bussiness, $params)
    {
        // 有指定的URL则不做处理
        if (!empty($bussiness['tourl'])) {
            return;
        }
        
        if ($params['intotype'] == 1) {
            $bussiness['tourl'] = '/restaurant/takeaway/index?bid=' . $bussiness['bid'];
        } elseif ($params['intotype'] == 2) {
            $bussiness['tourl'] = '/restaurant/shop/index?bid=' . $bussiness['bid'];
            if ($params['fzcode']) {
                $bussiness['tourl'] .= '&fzcode=' . $params['fzcode'];
            }
            if ($params['tablebid']) {
                $bussiness['tourl'] .= '&tablebid=' . $params['tablebid'];
            } elseif ($bussiness['mdid']) {
                $bussiness['tourl'] .= '&tableId=0&mdid=' . $bussiness['mdid'];
            }
        } else {
            $bussiness['tourl'] = '/pagesExt/business/index?id=' . $bussiness['bid'];
        }
    }

    /**
     * 产品类型文本
     */
    private function productTypeText($type)
    {
        if ($type == 'seckill') {
            return '秒杀';
        }
        if ($type == 'kanjia') {
            return '砍价';
        }
        if ($type == 'tuangou') {
            return '团购';
        }
        if ($type == 'collage') {
            return '拼团';
        }
        if ($type == 'luckycollage') {
            return t('幸运拼团');
        }

        return '';
    }
}