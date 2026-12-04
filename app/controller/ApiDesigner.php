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

namespace app\controller;

use app\common\render\AitplComponent;
use app\common\render\ProductComponent;

class ApiDesigner extends ApiCommon
{
    public function getProductList()
    {
        if (input('param.version_code', 2640) >= 2710) {
            $params = input('post.params', []);
            $options = [];
            $data = (new ProductComponent(aid, [], $options))->paginate($params);
        } else {
            $data = [];
        }
        
        return json([
            'status' => 1,
            'msg' => 'success',
            'data' => $data
        ]);
    }

    /**
     * AI模板组件分页加载（aitpl 自动跟随 + pagination=1 时，前端上拉加载下一页）
     * 分页机制与 getProductList 同口径，由 AitplComponent::paginate 实现
     */
    public function getAitplList()
    {
        if (input('param.version_code', 2640) >= 2710) {
            $params = input('post.params', []);
            $options = [];
            $data = (new AitplComponent(aid, [], $options))->paginate($params);
        } else {
            $data = [];
        }

        return json([
            'status' => 1,
            'msg' => 'success',
            'data' => $data
        ]);
    }
}