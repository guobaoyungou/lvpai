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

class FormComponent extends AbstractComponent
{
    protected function formatParams($params)
    {
        // 容器样式
        $params['wrapperStyle'] = $this->stringifyStyle([
            'color' => $params['color'],
            'background' => $params['background'],
            'margin' => $this->fromatMargin($params),
            'margin-top' => ($params['margin_top'] + $params['margin_y']) * 2.2 . 'rpx',
            'padding' => $this->fromatPadding($params),
            'font-size' => $params['fontsize'] * 2 . 'rpx'
        ]);

        // 按钮样式
        $params['buttonStyle'] = $this->stringifyStyle([
            'background-color' => $params['btnbgcolor'],
            'color' => $params['btncolor']
        ]);

        // 输入框样式
        $params['inputStyle'] = $this->stringifyStyle([
            'background-color' => $params['inputbgcolor'],
            'border-color' => $params['inputbordercolor']
        ]);

        return $params;
    }

    protected function formatData($data, $params)
    {
        return $data;
    }
}