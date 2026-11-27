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

use ArrayAccess;

abstract class AbstractComponent implements ArrayAccess
{
    private $component;
    private $aid;
    private $options;

    public function __construct($aid, $component, $options = [])
    {
        $this->aid = $aid;
        $this->component = $component;
        $this->options = $options;
    }

    public function render()
    {
        // 格式化参数
        $params = $this->formatParams($this->component['params'] ?? []);
        // 格式化数据
        $data = $this->formatData($this->component['data'] ?? [], $params);

        return array_merge($this->component, compact('params', 'data'));
    }

    /**
     * 格式化组件margin
     */
    protected function fromatMargin($params)
    {
        if ($params['margin_y'] || $params['margin_x']) {
            return ($params['margin_y'] * 2.2) . 'rpx ' . ($params['margin_x'] * 2.2) . 'rpx 0';
        } else {
            return 'inherit';
        }
    }

    /**
     * 格式化组件padding
     */
    protected function fromatPadding($params)
    {
        if ($params['padding_y'] || $params['padding_x']) {
            return ($params['padding_y'] * 2.2) . 'rpx ' . ($params['padding_x'] * 2.2) . 'rpx';
        } else {
            return 'inherit';
        }
    }


    /**
     * 格式化组件圆角
     */
    protected function fromatBgradius($params)
    {
        if ($params['bgradius']) {
            return ($params['bgradius'] * 2.2) . 'rpx';
        } else {
            return 'inherit';
        }
    }

    /**
     * 字符串化样式
     */
    protected function stringifyStyle($styleList)
    {
        $style = [];
        foreach ($styleList as $key => $value) {
            $style[] = "{$key}: {$value}";
        }
        return implode(';', $style);
    }

    /**
     * 格式化参数
     */
    abstract protected function formatParams($params);

    /**
     * 格式化数据
     */
    abstract protected function formatData($data, $params);

    /**
     * 判断key是否存在
     */
    public function offsetExists($offset)
    {
        if ($offset == 'aid') {
            return true;
        } else {
            return isset($this->options[$offset]);
        }
    }

    /**
     * 获取属性值
     */
    public function offsetGet($offset)
    {
        if ($offset == 'aid') {
            return $this->aid;
        } else {
            return $this->options[$offset] ?? null;
        }
    }

    /**
     * 不可设置
     */
    public function offsetSet($offset, $value)
    {
    }

    /**
     * 不可删除
     */
    public function offsetUnset($offset)
    {
    }
    /**
     * 渲染背景
     */
    public static function renderBackground($params) {
        $picKey = !empty($params['bgpic']) ? 'bgpic' : 'bgimg';
        // 背景图(兼容以前的数据)
        if (($params['bgmode'] == '1' || !isset($params['bgmode'])) && $params[$picKey]) {
            if(($params['pictype'] ?? '') == '1'){
                return "url('{$params[$picKey]}') top center / 100% no-repeat";
            }else if(($params['pictype'] ?? '') == '2'){
                return "url('{$params[$picKey]}') top center / 100%";
            }else{
                return "url('{$params[$picKey]}') top center / 100% no-repeat";
            }
        }
        // 纯色(兼容以前的数据)
        if (($params['bgmode'] == '2' || !isset($params['bgmode'])) && $params['bgcolor']) {
            return $params['bgcolor'];
        }
        // 渐变色
        if ($params['bgmode'] == '3' && $params['bgtopcolor'] && $params['bgbottomcolor']) {
            return "linear-gradient(to bottom,{$params['bgtopcolor']},{$params['bgbottomcolor']})";
        }
        return 'none';
    }
}