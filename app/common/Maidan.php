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

namespace app\common;

use think\facade\Db;

class Maidan
{
    //按 aid+bid+ordernum 查询买单订单（后台收款幂等查重用；$type 区分买单与新买单，对应 maidan_order / maidan_new_order）
    public static function getOrderByOrdernum($aid,$bid,$ordernum,$type='maidan'){
        return Db::name($type.'_order')->where('aid',$aid)->where('bid',$bid)->where('ordernum',$ordernum)->find();
    }

    //并发重复收款兜底：唯一索引拦截插入后，退回本次已扣金额并返回首次收款订单（返回空表示非重复提交，需按失败处理）
    public static function refundDuplicatePay($aid,$bid,$mid,$ordernum,$money,$type='maidan'){
        $rs = \app\common\Member::addmoney($aid,$mid,$money,'重复收款退回 '.$ordernum);
        if(!$rs || $rs['status'] != 1){
            \think\facade\Log::write('重复收款退回落账失败，需人工核对 '.$type.' '.$ordernum);
        }
        \think\facade\Log::write('买单收款并发重复拦截，已退回本次扣款 '.$type.' '.$ordernum);

        return self::getOrderByOrdernum($aid,$bid,$ordernum,$type);
    }
}
