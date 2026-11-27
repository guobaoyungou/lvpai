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

class ArticleComponent extends AbstractComponent
{
    protected function formatParams($params)
    {
        // 容器样式
        $params['wrapperStyle'] = $this->stringifyStyle([
            'background' => $params['background'],
            'margin' => $this->fromatMargin($params),
            'padding' => $this->fromatPadding($params),
        ]);

        // 图片样式
        if (!empty($params['pic_width']) && $params['pic_width'] > 0 && !empty($params['pic_height']) && $params['pic_height'] > 0) {
            $params['picStyle'] = $this->stringifyStyle([
                'width' => $params['pic_width'] * 2 . 'rpx',
                'height' => $params['pic_height'] * 2 . 'rpx'
            ]);
        }
        

        return $params;
    }

    protected function formatData($data, $params)
    {
        // 文章信息样式
        $infoItemStyle = $this->stringifyStyle([
            'font-size' => $params['title_size'] > 0 ? ($params['title_size'] * 2 . 'rpx') : 'inherit'
        ]);
        foreach ($data as &$item) {
            // 处理文章信息
            $infoList = [
                // 标题
                [
                    'key' => 'name',
                    'class' => 'p1',
                    'style' => $infoItemStyle,
                    'text' => $item['name']
                ]
            ];
            // 副标题
            if (!empty($params['subtitle_status']) && $params['subtitle_status'] == 1 && !empty($item['subtitle'])) {
                $infoList[] = [
                    'key' => 'subtitle',
                    'class' => 'p3',
                    'style' => $this->stringifyStyle([
                        'color' => '#333',
                        'font-size' => $params['subtitle_size'] > 0 ? ($params['subtitle_size'] * 2 . 'rpx') : 'inherit',
                        'padding' => '10rpx 0'
                    ]),
                    'text' => $item['subtitle']
                ];
            }
            if (!empty($item['po_status']) && $item['po_status'] == 1 && !empty($item['po_name'])) {
                $infoList[] = [
                    'key' => 'po_name',
                    'class' => 'p3',
                    'style' => $infoItemStyle,
                    'text' => "{$item['po_name']} {$item['po_content']}"
                ];
            }
            if (!empty($item['pt_status']) && $item['pt_status'] == 1 && !empty($item['pt_name'])) {
                $infoList[] = [
                    'key' => 'pt_name',
                    'class' => 'p3',
                    'style' => $infoItemStyle,
                    'text' => "{$item['pt_name']} {$item['pt_content']}"
                ];
            }
            if (!empty($item['pth_status']) && $item['pth_status'] == 1 && !empty($item['pth_name'])) {
                $infoList[] = [
                    'key' => 'pth_name',
                    'class' => 'p3',
                    'style' => $infoItemStyle,
                    'text' => "{$item['pth_name']} {$item['pth_content']}"
                ];
            }
            if (!empty($item['pf_status']) && $item['pf_status'] == 1 && !empty($item['pf_name'])) {
                $infoList[] = [
                    'key' => 'pf_name',
                    'class' => 'p3',
                    'style' => $infoItemStyle,
                    'text' => "{$item['pf_name']} {$item['pf_content']}"
                ];
            }
            $item['infoList'] = $infoList;
        }     

        return $data;
    }
}