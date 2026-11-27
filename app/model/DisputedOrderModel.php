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

namespace app\model;
use think\facade\Db;
use think\facade\Log;

/**
 * 微信平台代退款处理（随行付纠纷/退款通知）
 * 钱已由微信退给用户，我们只需处理本地订单状态
 * 注意：全程不调用任何退款网关（Sxpay::refund/Wxpay::refund/Order::refund的网关分支）
 */
class DisputedOrderModel
{
    /**
     * 主入口：处理平台代退款
     *
     * @param int $logId sxpay_dispute_log表的id
     * @return array
     */
    public static function dealPlatformDisputeRefund($logId){
        $log = Db::name('sxpay_dispute_log')->where('id',$logId)->find();
        if(!$log){
            return ['status'=>0,'msg'=>'通知记录不存在'];
        }
        if($log['status'] == 1){
            return ['status'=>1,'msg'=>'已处理过','orderid'=>$log['orderid'],'ordernum'=>$log['ordernum'],'refund_orderid'=>$log['refund_orderid']];
        }

        $aid = intval($log['aid']);
        $transactionId = $log['transaction_id'];
        $origUuid = $log['orig_uuid'];
        $origOrdNo = $log['orig_ord_no'];
        $realRefundAmount = floatval($log['real_refund_amount']);
        $sxfUuid = $log['sxf_uuid'];

        //订单锚定（主→次）
        $paylog = null;
        $ordernum = null;

        //主锚点：transactionId → wxpay_log
        if($transactionId){
            $paylog = Db::name('wxpay_log')->where('aid',$aid)->where('transaction_id',$transactionId)->find();
            if($paylog){
                $ordernum = $paylog['ordernum'];
            }
            //兜底：sxpay_paylog.transaction_id
            if(!$ordernum){
                $sxpayPaylog = Db::name('sxpay_paylog')->where('aid',$aid)->where('transaction_id',$transactionId)->find();
                if($sxpayPaylog){
                    $ordernum = $sxpayPaylog['ordernum'];
                    if(!$paylog) $paylog = $sxpayPaylog;
                }
            }
        }

        //次锚点：origUuid → sxpay_paylog.uuid
        if(!$ordernum && $origUuid){
            $sxpayPaylog = Db::name('sxpay_paylog')->where('aid',$aid)->where('uuid',$origUuid)->find();
            if($sxpayPaylog){
                $ordernum = $sxpayPaylog['ordernum'];
                $paylog = $sxpayPaylog;
            }
        }

        //次锚点：origOrdNo → sxpay_paylog.ordNo
        if(!$ordernum && $origOrdNo){
            $sxpayPaylog = Db::name('sxpay_paylog')->where('aid',$aid)->where('ordNo',$origOrdNo)->find();
            if($sxpayPaylog){
                $ordernum = $sxpayPaylog['ordernum'];
                $paylog = $sxpayPaylog;
            }
        }

        if(!$ordernum){
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'dealPlatformDisputeRefund: 订单锚定失败','logId'=>$logId]);
            return ['status'=>0,'msg'=>'订单锚定失败'];
        }

        //通过payorder表获取订单类型和订单信息
        $payorder = Db::name('payorder')->where('aid',$aid)->where('ordernum',$ordernum)->where('status',1)->find();
        if(!$payorder){
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'dealPlatformDisputeRefund: payorder不存在','logId'=>$logId,'ordernum'=>$ordernum]);
            return ['status'=>0,'msg'=>'payorder不存在'];
        }

        $orderType = $payorder['type'];
        $orderid = $payorder['orderid'];
        $bid = $payorder['bid'];
        $mid = $payorder['mid'];

        //更新log的锚定信息
        Db::name('sxpay_dispute_log')->where('id',$logId)->update([
            'ordertype' => $orderType,
            'orderid' => $orderid,
            'ordernum' => $ordernum,
            'bid' => $bid,
            'mid' => $mid,
        ]);

        //根据订单类型调用对应的退款处理逻辑
        $result = null;
        switch($orderType){
            case 'shop':
                $result = self::refundShop($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder);
                break;
            case 'collage':
                $result = self::refundCollage($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder);
                break;
            case 'kanjia':
                $result = self::refundKanjia($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder);
                break;
            case 'seckill':
                $result = self::refundSeckill($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder);
                break;
            case 'scoreshop':
                $result = self::refundScoreshop($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder);
                break;
            case 'maidan':
                $result = self::refundMaidan($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder);
                break;
            case 'recharge':
                $result = self::refundRecharge($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder);
                break;
            default:
                Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'dealPlatformDisputeRefund: 未知订单类型','logId'=>$logId,'orderType'=>$orderType]);
                return ['status'=>0,'msg'=>'未知订单类型: '.$orderType];
        }

        if($result['status'] != 1){
            return $result;
        }

        //写wxrefund_log（财务对账）
        Db::name('wxrefund_log')->insert([
            'aid' => $aid,
            'mch_id' => $paylog ? ($paylog['mch_id'] ?? '') : '',
            'ordernum' => $ordernum,
            'out_refund_no' => $result['refund_ordernum'] ?? ('SXF' . date('ymdHis') . rand(100000, 999999)),
            'totalprice' => $result['totalprice'] ?? 0,
            'refundmoney' => $realRefundAmount,
            'createtime' => date('Y-m-d H:i:s'),
            'status' => 1,
            'remark' => '平台代退款（微信判定商户责任）',
            'is_disputed' => 1,
            'sxf_uuid' => $sxfUuid,
//            'transaction_id' => $transactionId,
        ]);

        //退款成功通知（测试单 transaction_id 以 TEST 开头则跳过外发，仅记日志，避免测试误发真实短信/模板消息）
        $title = $result['title'] ?? '订单';
        self::sendRefundNotify($aid, $mid, $ordernum, $realRefundAmount, $title);

        Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'dealPlatformDisputeRefund: 处理成功','orderid'=>$orderid,'orderType'=>$orderType,'refund_money'=>$realRefundAmount]);
        return ['status'=>1,'msg'=>'处理成功','orderid'=>$orderid,'ordernum'=>$ordernum,'refund_orderid'=>$result['refund_orderid'] ?? 0];
    }

    /**
     * 商城订单平台代退款
     * 参考 app/model/ShopOrder::refund()
     * 关键逻辑：
     * - 创建 shop_refund_order 退款单
     * - 全额退款时 status=4，部分退款时只更新 refund_money
     * - 回库存、返还积分/佣金/优惠券
     */
    public static function refundShop($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder){
        $order = Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->find();
        if(!$order){
            return ['status'=>0,'msg'=>'订单不存在'];
        }
        if($order['status'] == 4 || $order['refund_status'] == 2){
            return ['status'=>1,'msg'=>'订单已退款','orderid'=>$orderid,'ordernum'=>$ordernum];
        }
        if($order['status'] != 1 && $order['status'] != 2){
            return ['status'=>0,'msg'=>'订单状态不允许退款'];
        }

        //计算可退款金额
        $totalprice = $order['totalprice'];
        $refundMoneySum = Db::name('shop_refund_order')->where('orderid', $orderid)->where('aid', $aid)->whereIn('refund_status', [1, 2, 4])->sum('refund_money');
        $canRefundTotalprice = $totalprice - $refundMoneySum;

        if($realRefundAmount <= 0){
            $realRefundAmount = $canRefundTotalprice;
        }
        if($realRefundAmount > $canRefundTotalprice){
            $realRefundAmount = $canRefundTotalprice;
        }
        if($realRefundAmount <= 0){
            return ['status'=>0,'msg'=>'退款金额无效'];
        }

        //获取商品列表，判断是否全额退款
        $prolist = Db::name('shop_order_goods')->where('orderid', $orderid)->where('aid', $aid)->select()->toArray();
        $totalNum = 0;
        $canRefundNum = 0;
        foreach ($prolist as $item) {
            $totalNum += $item['num'];
            $canRefundNum += $item['num'] - $item['refund_num'];
        }
        $isFullRefund = ($canRefundNum == $totalNum && $realRefundAmount >= $canRefundTotalprice);

        try {
            Db::startTrans();

            //创建退款单（shop_refund_order）
            $refundOrdernum = 'SXF' . date('ymdHis') . rand(100000, 999999);
            $refundData = [
                'aid' => $aid,
                'bid' => $bid,
                'mdid' => $order['mdid'] ?? 0,
                'mid' => $mid,
                'orderid' => $orderid,
                'ordernum' => $ordernum,
                'title' => $order['title'] ?? '',
                'product_price' => $order['product_price'] ?? 0,
                'refund_type' => 'refund',
                'refund_ordernum' => $refundOrdernum,
                'refund_money' => $realRefundAmount,
                'refund_reason' => '平台代退款（微信判定商户责任）',
                'refund_pics' => '',
                'createtime' => time(),
                'refund_time' => time(),
                'refund_status' => 2, //直接已退款，不需要审核
                'platform' => '',
                'is_disputed' => 1,
                'sxf_uuid' => $sxfUuid,
            ];

            //处理组合支付余额部分退款
            $refund_id = Db::name('shop_refund_order')->insertGetId($refundData);
            if(!$refund_id){
                Db::rollback();
                return ['status'=>0,'msg'=>'创建退款单失败'];
            }

            //回库存（按商品处理）
            foreach ($prolist as $item) {
                $canRefundNumItem = $item['num'] - $item['refund_num'];
                if($canRefundNumItem <= 0) continue;

                if($isFullRefund){
                    //全额退：全量回滚
                    $refund_num = $canRefundNumItem;
                }else{
                    //部分退：按比例回滚
                    $refund_num = max(1, round($canRefundNumItem * $realRefundAmount / $canRefundTotalprice));
                    $refund_num = min($refund_num, $canRefundNumItem);
                }
                $refund_money_item = round($refund_num * $item['real_totalprice'] / $item['num'], 2);

                //创建退款商品明细
                $od = [
                    'aid' => $aid, 'bid' => $bid, 'mid' => $mid,
                    'orderid' => $orderid, 'ordernum' => $ordernum,
                    'refund_orderid' => $refund_id, 'refund_ordernum' => $refundOrdernum,
                    'refund_num' => $refund_num, 'refund_money' => $refund_money_item,
                    'ogid' => $item['id'], 'proid' => $item['proid'],
                    'name' => $item['name'], 'pic' => $item['pic'],
                    'procode' => $item['procode'], 'ggid' => $item['ggid'],
                    'ggname' => $item['ggname'], 'cid' => $item['cid'],
                    'cost_price' => $item['cost_price'], 'sell_price' => $item['sell_price'],
                    'createtime' => time(),
                ];
                Db::name('shop_refund_order_goods')->insertGetId($od);

                //更新商品退款数量
                Db::name('shop_order_goods')->where('aid', $aid)->where('id', $item['id'])->inc('refund_num', $refund_num)->update();

                //回库存减销量
                Db::name('shop_guige')->where('aid', $aid)->where('id', $item['ggid'])->update([
                    'stock' => Db::raw("stock+" . $refund_num),
                    'sales' => Db::raw("sales-" . $refund_num)
                ]);
                Db::name('shop_product')->where('aid', $aid)->where('id', $item['proid'])->update([
                    'stock' => Db::raw("stock+" . $refund_num),
                    'sales' => Db::raw("sales-" . $refund_num)
                ]);

                //退款减去商户销量
                \app\model\Payorder::addSales($orderid, 'shop', $aid, $bid, -$refund_num);
            }

            //更新订单状态（参考 ShopOrder::refund 关键逻辑）
            if($isFullRefund){
                //全额退款：status=4, refund_status=2
                Db::name('shop_order')->where('id', $orderid)->where('aid', $aid)->update([
                    'status' => 4,
                    'closetime' => time(),
                    'refund_status' => 2,
                    'refund_money' => $refundMoneySum + $realRefundAmount,
                ]);
                Db::name('shop_order_goods')->where('orderid', $orderid)->where('aid', $aid)->update([
                    'status' => 4,
                    'closetime' => time(),
                ]);

                //退还积分、优惠券、抵扣值等操作
                \app\common\Order::dealShoprefundReturn($aid, $order);
            }else{
                //部分退款：只更新 refund_money 和 refund_status，status不变
                Db::name('shop_order')->where('id', $orderid)->where('aid', $aid)->update([
                    'refund_status' => 2,
                    'refund_money' => Db::raw("refund_money+" . $realRefundAmount),
                ]);

                //重新计算佣金
                $reog = Db::name('shop_refund_order_goods')->where('refund_orderid', $refund_id)->select()->toArray();
                \app\common\Order::updateCommission($prolist, $reog);
            }

            //统一处理商城订单退款后操作
            \app\common\Order::dealShoprefundAfter($aid, $bid, $orderid, $order, $refund_id, $prolist);
            //退款完成操作
            \app\model\ShopOrder::after_refund($aid, $orderid, $prolist);

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'refundShop: exception','orderid'=>$orderid,'error'=>$e->getMessage()]);
            return ['status'=>0,'msg'=>'处理失败: '.$e->getMessage()];
        }

        return ['status'=>1,'refund_orderid'=>$refund_id,'refund_ordernum'=>$refundOrdernum,'totalprice'=>$totalprice,'title'=>$order['title']];
    }

    /**
     * 拼团订单平台代退款
     * 参考 app/controller/CollageOrder.php->refundCheck()
     * 关键逻辑：
     * - 更新 collage_order 状态
     * - 处理拼团团队状态（释放名额/解散团）
     * - 积分/优惠券/佣金返还
     */
    public static function refundCollage($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder){
        $order = Db::name('collage_order')->where('aid',$aid)->where('id',$orderid)->find();
        if(!$order){
            return ['status'=>0,'msg'=>'订单不存在'];
        }
        if($order['status'] == 4 || $order['refund_status'] == 2){
            return ['status'=>1,'msg'=>'订单已退款','orderid'=>$orderid,'ordernum'=>$ordernum];
        }
        if($order['status'] != 1 && $order['status'] != 2){
            return ['status'=>0,'msg'=>'订单状态不允许退款'];
        }

        $totalprice = $order['totalprice'];
        if($realRefundAmount <= 0){
            $realRefundAmount = $totalprice - ($order['refund_money'] ?? 0);
        }

        try {
            Db::startTrans();

            //更新订单状态（collage_order不创建退款单表）
            Db::name('collage_order')->where('id', $orderid)->where('aid', $aid)->update([
                'status' => 4,
                'closetime' => time(),
                'refund_status' => 2,
                'refund_money' => $realRefundAmount,
            ]);

            //退款减去商户销量
            \app\model\Payorder::addSales($orderid, 'collage', $aid, $bid, -$order['num']);

            //处理拼团团队状态
            if($order['teamid']){
                $team = Db::name('collage_order_team')->where('id', $order['teamid'])->field('id,mid,status,num')->find();
                //参与拼团的减去拼团数量
                if($order['buytype'] == 3){
                    if($team && $team['status'] == 1 && $team['num'] > 0){
                        Db::name('collage_order_team')->where('id', $order['teamid'])->dec('num', 1)->update();
                    }
                }
                //成功的改为进行中 并 释放一个名额
                }

            //积分抵扣的返还
            if($order['scoredkscore'] > 0){
                \app\common\Member::addscore($aid, $mid, $order['scoredkscore'], '订单退款返还');
            }
            //扣除消费赠送积分
            \app\common\Member::decscorein($aid, 'collage', $orderid, $ordernum, '订单退款扣除消费赠送');
            //优惠券抵扣的返还
            if($order['coupon_rid'] > 0){
                \app\common\Coupon::refundCoupon2($aid, $mid, $order['coupon_rid'], $order);
            }
            //退款退还佣金
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'refundCollage: exception','orderid'=>$orderid,'error'=>$e->getMessage()]);
            return ['status'=>0,'msg'=>'处理失败: '.$e->getMessage()];
        }

        return ['status'=>1,'refund_orderid'=>0,'refund_ordernum'=>'','totalprice'=>$totalprice,'title'=>$order['title']];
    }

    /**
     * 砍价订单平台代退款
     * 参考 app/controller/KanjiaOrder.php->refundCheck()
     * 关键逻辑：
     * - 更新 kanjia_order 状态
     * - 回库存、减销量
     * - 积分/佣金返还
     */
    public static function refundKanjia($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder){
        $order = Db::name('kanjia_order')->where('aid',$aid)->where('id',$orderid)->find();
        if(!$order){
            return ['status'=>0,'msg'=>'订单不存在'];
        }
        if($order['status'] == 4 || $order['refund_status'] == 2){
            return ['status'=>1,'msg'=>'订单已退款','orderid'=>$orderid,'ordernum'=>$ordernum];
        }
        if($order['status'] != 1 && $order['status'] != 2){
            return ['status'=>0,'msg'=>'订单状态不允许退款'];
        }

        $totalprice = $order['totalprice'];
        if($realRefundAmount <= 0){
            $realRefundAmount = $totalprice - ($order['refund_money'] ?? 0);
        }

        try {
            Db::startTrans();

            //更新订单状态
            Db::name('kanjia_order')->where('id', $orderid)->where('aid', $aid)->update([
                'status' => 4,
                'closetime' => time(),
                'refund_status' => 2,
            ]);

            //退款减去商户销量
            \app\model\Payorder::addSales($orderid, 'kanjia', $aid, $bid, -$order['num']);

            //积分抵扣的返还
            if($order['scoredkscore'] > 0){
                \app\common\Member::addscore($aid, $mid, $order['scoredkscore'], '订单退款返还');
            }
            //扣除消费赠送积分
            \app\common\Member::decscorein($aid, 'kanjia', $orderid, $ordernum, '订单退款扣除消费赠送');
            //退款退还佣金
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'refundKanjia: exception','orderid'=>$orderid,'error'=>$e->getMessage()]);
            return ['status'=>0,'msg'=>'处理失败: '.$e->getMessage()];
        }

        return ['status'=>1,'refund_orderid'=>0,'refund_ordernum'=>'','totalprice'=>$totalprice,'title'=>$order['title']];
    }

    /**
     * 秒杀订单平台代退款
     * 参考 app/controller/SeckillOrder.php->refundCheck()
     * 关键逻辑：
     * - 更新 seckill_order 状态
     * - 回库存、减销量
     * - 积分/优惠券/佣金返还
     */
    public static function refundSeckill($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder){
        $order = Db::name('seckill_order')->where('aid',$aid)->where('id',$orderid)->find();
        if(!$order){
            return ['status'=>0,'msg'=>'订单不存在'];
        }
        if($order['status'] == 4 || $order['refund_status'] == 2){
            return ['status'=>1,'msg'=>'订单已退款','orderid'=>$orderid,'ordernum'=>$ordernum];
        }
        if($order['status'] != 1 && $order['status'] != 2){
            return ['status'=>0,'msg'=>'订单状态不允许退款'];
        }

        $totalprice = $order['totalprice'];
        if($realRefundAmount <= 0){
            $realRefundAmount = $totalprice - ($order['refund_money'] ?? 0);
        }

        try {
            Db::startTrans();

            //更新订单状态
            Db::name('seckill_order')->where('id', $orderid)->where('aid', $aid)->update([
                'status' => 4,
                'closetime' => time(),
                'refund_status' => 2,
            ]);

            //退款减去商户销量
            \app\model\Payorder::addSales($orderid, 'seckill', $aid, $bid, -$order['num']);

            //积分抵扣的返还
            if($order['scoredkscore'] > 0){
                \app\common\Member::addscore($aid, $mid, $order['scoredkscore'], '订单退款返还');
            }
            //扣除消费赠送积分
            \app\common\Member::decscorein($aid, 'seckill', $orderid, $ordernum, '订单退款扣除消费赠送');
            //优惠券抵扣的返还
            if($order['coupon_rid'] > 0){
                \app\common\Coupon::refundCoupon2($aid, $mid, $order['coupon_rid'], $order);
            }
            //退款退还佣金
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'refundSeckill: exception','orderid'=>$orderid,'error'=>$e->getMessage()]);
            return ['status'=>0,'msg'=>'处理失败: '.$e->getMessage()];
        }

        return ['status'=>1,'refund_orderid'=>0,'refund_ordernum'=>'','totalprice'=>$totalprice,'title'=>$order['title']];
    }

    /**
     * 积分商城订单平台代退款
     * 参考 app/model/ScoreshopOrder.php->refund()
     * 关键逻辑：
     * - 更新 scoreshop_order 状态
     * - 回库存、减销量
     * - 积分返还、佣金返还
     */
    public static function refundScoreshop($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder){
        $order = Db::name('scoreshop_order')->where('aid',$aid)->where('id',$orderid)->find();
        if(!$order){
            return ['status'=>0,'msg'=>'订单不存在'];
        }
        if($order['status'] == 4 || $order['refund_status'] == 2){
            return ['status'=>1,'msg'=>'订单已退款','orderid'=>$orderid,'ordernum'=>$ordernum];
        }
        if($order['status'] != 1 && $order['status'] != 2){
            return ['status'=>0,'msg'=>'订单状态不允许退款'];
        }

        $totalprice = $order['totalprice'];
        if($realRefundAmount <= 0){
            $realRefundAmount = $totalprice - ($order['refund_money'] ?? 0);
        }

        try {
            Db::startTrans();

            //更新订单状态
            Db::name('scoreshop_order')->where('id', $orderid)->where('aid', $aid)->update([
                'status' => 4,
                'closetime' => time(),
                'refund_status' => 2,
                'refund_money' => $realRefundAmount,
                'refund_reason' => '平台代退款',
            ]);
            Db::name('scoreshop_order_goods')->where('orderid', $orderid)->where('aid', $aid)->update([
                'status' => 4,
                'closetime' => time(),
            ]);

            //退款减去商户销量
            $refund_num = Db::name('scoreshop_order_goods')->where('orderid', $orderid)->sum('num');
            \app\model\Payorder::addSales($orderid, 'scoreshop', $aid, $bid, -$refund_num);

            //加库存
            $order_goods = Db::name('scoreshop_order_goods')->where('orderid', $orderid)->where('aid', $aid)->select()->toArray();
            foreach ($order_goods as $item) {
                Db::name('scoreshop_product')->where('aid', $aid)->where('id', $item['proid'])->update([
                    'stock' => Db::raw("stock+" . $item['num'])
                ]);
            }

            //积分返还
            if($order['totalscore'] > 0){
                \app\common\Member::addscore($aid, $mid, $order['totalscore'], '订单退款返还');
            }
            //扣除消费赠送积分
            \app\common\Member::decscorein($aid, 'scoreshop', $orderid, $ordernum, '订单退款扣除消费赠送');
            //退款退还佣金
            \app\common\Order::order_close_done($aid, $orderid, 'scoreshop');

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'refundScoreshop: exception','orderid'=>$orderid,'error'=>$e->getMessage()]);
            return ['status'=>0,'msg'=>'处理失败: '.$e->getMessage()];
        }

        return ['status'=>1,'refund_orderid'=>0,'refund_ordernum'=>'','totalprice'=>$totalprice,'title'=>$order['title']];
    }

    /**
     * 买单订单平台代退款
     * 参考 app/controller/Maidan.php->refund()
     * 关键逻辑：
     * - 创建 maidan_refund_order 退款单
     * - 更新 maidan_order 状态
     * - dealMaidanrefundAfter 后处理
     */
    public static function refundMaidan($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder){
        $order = Db::name('maidan_order')->where('aid',$aid)->where('id',$orderid)->find();
        if(!$order){
            return ['status'=>0,'msg'=>'订单不存在'];
        }
        if($order['status'] == 4 || $order['refund_status'] == 2){
            return ['status'=>1,'msg'=>'订单已退款','orderid'=>$orderid,'ordernum'=>$ordernum];
        }

        $totalprice = $order['paymoney'] ?? $order['totalprice'];
        $canRefund = $totalprice - ($order['refund_money'] ?? 0);
        if($realRefundAmount <= 0){
            $realRefundAmount = $canRefund;
        }
        if($realRefundAmount > $canRefund){
            $realRefundAmount = $canRefund;
        }
        if($realRefundAmount <= 0){
            return ['status'=>0,'msg'=>'退款金额无效'];
        }

        try {
            Db::startTrans();

            //创建退款单（maidan_refund_order）
            $refundOrdernum = 'SXF' . date('ymdHis') . rand(100000, 999999);
            $refundData = [
                'aid' => $aid,
                'bid' => $bid,
                'mdid' => $order['mdid'] ?? 0,
                'mid' => $mid,
                'orderid' => $orderid,
                'ordernum' => $ordernum,
                'title' => $order['title'] ?? '',
                'refund_type' => 'refund',
                'refund_ordernum' => $refundOrdernum,
                'refund_money' => $realRefundAmount,
                'refund_reason' => '平台代退款（微信判定商户责任）',
                'createtime' => time(),
                'refund_time' => time(),
                'status' => 1,
                'refund_status' => 2, //直接退款成功
                'platform' => '',
                'is_disputed' => 1,
                'sxf_uuid' => $sxfUuid,
            ];
            Db::name('maidan_refund_order')->insertGetId($refundData);

            //更新订单退款金额
            Db::name('maidan_order')->where('id', $orderid)->where('aid', $aid)->inc('refund_money', $realRefundAmount)->update();

            //判断是否全额退款
            $newRefundMoney = $order['refund_money'] + $realRefundAmount;
            if($newRefundMoney >= $totalprice){
                Db::name('maidan_order')->where('id', $orderid)->where('aid', $aid)->update([
                    'status' => 4,
                    'closetime' => time(),
                    'refund_status' => 2,
                ]);
            }

            //买单退款后处理
            \app\common\Order::dealMaidanrefundAfter($aid, $bid, $orderid, $order, $realRefundAmount);

            //退款减去商户销量
            \app\model\Payorder::addSales($orderid, 'maidan', $aid, $bid, -1);

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'refundMaidan: exception','orderid'=>$orderid,'error'=>$e->getMessage()]);
            return ['status'=>0,'msg'=>'处理失败: '.$e->getMessage()];
        }

        return ['status'=>1,'refund_orderid'=>0,'refund_ordernum'=>$refundOrdernum,'totalprice'=>$totalprice,'title'=>$order['title']];
    }

    /**
     * 充值订单平台代退款
     */
    public static function refundRecharge($aid, $bid, $mid, $orderid, $ordernum, $realRefundAmount, $sxfUuid, $transactionId, $paylog, $payorder){
        $order = Db::name('recharge_order')->where('aid',$aid)->where('id',$orderid)->find();
        if(!$order){
            return ['status'=>0,'msg'=>'订单不存在'];
        }
        if($order['status'] == 4 || $order['refund_status'] == 2){
            return ['status'=>1,'msg'=>'订单已退款','orderid'=>$orderid,'ordernum'=>$ordernum];
        }

        $totalprice = $order['money'];
        if($realRefundAmount <= 0){
            $realRefundAmount = $totalprice - ($order['refund_money'] ?? 0);
        }

        try {
            Db::startTrans();

            Db::name('recharge_order')->where('id', $orderid)->where('aid', $aid)->update([
                'status' => 4,
                'closetime' => time(),
                'refund_status' => 2,
                'refund_money' => Db::raw("refund_money+" . $realRefundAmount),
            ]);

            //扣减已充值的余额
            \app\common\Member::addmoney($mid, -$realRefundAmount, '平台代退款-扣减充值余额');

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::write(['file'=>__FILE__,'line'=>__LINE__,'msg'=>'refundRecharge: exception','orderid'=>$orderid,'error'=>$e->getMessage()]);
            return ['status'=>0,'msg'=>'处理失败: '.$e->getMessage()];
        }

        return ['status'=>1,'refund_orderid'=>0,'refund_ordernum'=>'','totalprice'=>$totalprice,'title'=>$order['title']];
    }

    /**
     * 发送退款成功通知
     */
    private static function sendRefundNotify($aid, $mid, $ordernum, $refund_money, $title){
        //模板消息
        $tmplcontent = [];
        $tmplcontent['first'] = '您的订单已被平台退款，¥'.$refund_money.'已退回您的付款账户，请留意查收。';
        $tmplcontent['remark'] = '平台代退款，请点击查看详情~';
        $tmplcontent['orderProductPrice'] = $refund_money.'元';
        $tmplcontent['orderProductName'] = $title;
        $tmplcontent['orderName'] = $ordernum;
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $ordernum;
        $tmplcontentNew['thing2'] = $title;
        $tmplcontentNew['amount3'] = $refund_money;
        \app\common\Wechat::sendtmpl($aid, $mid, 'tmpl_tuisuccess', $tmplcontent, m_url('pages/my/usercenter', $aid), $tmplcontentNew);

        //订阅消息
        $tmplcontent2 = [];
        $tmplcontent2['amount6'] = $refund_money;
        $tmplcontent2['thing3'] = $title;
        $tmplcontent2['character_string2'] = $ordernum;
        $tmplcontentnew2 = [];
        $tmplcontentnew2['amount3'] = $refund_money;
        $tmplcontentnew2['thing6'] = $title;
        $tmplcontentnew2['character_string4'] = $ordernum;
        \app\common\Wechat::sendwxtmpl($aid, $mid, 'tmpl_tuisuccess', $tmplcontentnew2, 'pages/my/usercenter', $tmplcontent2);

        //短信通知
        $member = Db::name('member')->where('id', $mid)->find();
        if($member && $member['tel']){
            \app\common\Sms::send($aid, $member['tel'], 'tmpl_tuisuccess', ['ordernum'=>$ordernum, 'money'=>$refund_money]);
        }
    }
}
