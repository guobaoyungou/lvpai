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
use think\facade\Log;

class Order
{
    //订单退款  1余额支付 2微信支付 3支付宝支付 4货到付款 11百度小程序 12头条小程序 122云闪付小程序
    //$params 其他数据 如['refund_combine'=>true,'refund_order'=>$refund_order,'mid'=>0]
    public static function refund($order,$refund_money,$reason='退款',$params=[]){
        $params['mid'] = $order['mid']??0;//下单用户id
        if(!$reason) $reason = '退款';
        $paytype = $order['paytypeid'];
        if(is_null($paytype)) return ['status'=>1,'msg'=>''];
        if($refund_money == 0) return ['status'=>1,'msg'=>''];
        //代付订单退款，退给实际支付人
        //如果是代付则退回代付账号,不可以用orderid[]
        $payorder = Db::name('payorder')->where('aid',$order['aid'])->where('ordernum',$order['ordernum'])->find();
        if(getcustom('gufeng_waimao_custom')){
            if($params['payorder']){
                $payorder = $params['payorder'];
            }
        }
        if($payorder) $order['totalprice'] = $payorder['money'];
        else {
            \think\facade\Log::error($order['ordernum'].' not find payorder');
        }
        if(strpos($order['ordernum'],'_')){ //合并支付
            $ordernum = explode('_',$order['ordernum'])[0];
            $payorderTemp = Db::name('payorder')->where('aid',$order['aid'])->where('ordernum',$ordernum)->find();
            if($payorderTemp && $payorderTemp['status']==1){ //是合并支付的
                $order['totalprice'] = $payorderTemp['money'];
                $order['ordernum'] = $ordernum;
                $payorder = $payorderTemp;
            }
        }
        if(getcustom('restaurant_cashdesk_table_merge_pay')){
            if($payorder['merge_ordernum']){  //替换为 支付的订单号，用于退款
                $order['ordernum'] = $payorder['merge_ordernum'];
                $order['totalprice'] = $payorder['merge_totalprice'];
            }
        }
        if($payorder['paymid']>0){
            //代付订单退款，退给实际支付人
            $payorderP = Db::name('payorder')->where('status',1)->where('pid',$payorder['id'])->find();
            $mid = $payorderP['mid'];
//            $order['platform'] = $payorderP['platform'];
            $order['ordernum'] = $payorderP['ordernum'];
            $order['totalprice'] = $payorderP['money'];
            $payorder = $payorderP;
            $remark = '代付订单退款';
        }else{
            $mid = $order['mid'];
            $remark = '订单退款';
        }
        if($params && $params['remark']){
            $remark .= $params['remark'];
        }
        if(getcustom('form_order_refund',$order['aid'])){
            //表单退款
            if($params && $params['isform']){
                $remark = '';
            }
        }
        if(getcustom('member_create_child_order')){
           if($payorder['pmid']) $mid = $payorder['pmid'];
        }
        //点大商城枚举值汇总 https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwKTcT9kNuQa0MtULMT3?scode=AHMAHgcfAA0VRXnlJ4AT4AYwbFACw
        if($paytype == 0){
            $rs = ['status' =>1,'msg'=>'现金退款成功'];
        }
        elseif($paytype == 1){
            //aid和mid重新定义
            $aid2 = $order['aid'];$mid2 = $mid;
            $addmoney_params = [];//其他参数
            if(getcustom('scoreshop_otheradmin_buy')){
                //如果扣除的是其他平台用户积分
                if($order['othermid']){
                    $aid2 = $order['otheraid'];$mid2 = $order['othermid'];
                    $appinfo = Db::name('admin_setapp_wx')->where('aid',$order['aid'])->field('id,nickname')->find();
                    if($appinfo && !empty($appinfo['nickname'])){
                        $remark = $appinfo['nickname'].'订单'.$order['ordernum'].'退款返还';
                    }else{
                        $set_name = getAdminSet($order['aid'], 'name');
                        if($set_name){
                            $remark = $set_name.'订单'.$order['ordernum'].'退款返还';
                        }
                    }
                    $addmoney_params['optaid'] = $order['aid'];
                }
            }

            //退还余额支付手续费
            if(getcustom('money_pay_fee_rate',$order['aid']) ) {
                if($payorder['money_pay_fee'] > 0){
                    $return_money_pay_fee = Db::name('member_moneylog')->where('aid',$payorder['aid'])->where('ordernum',$payorder['ordernum'])->where('type','money_pay_fee')->where('money','>',0)->sum('money');

                    if($return_money_pay_fee < $payorder['money_pay_fee']){
                        //计算退款及金额比例
                        $return_money_pay_fee_rate = $refund_money/$payorder['money'];
                        //根据比例计算应退款手续费
                        $dc_money_pay_fee = round($payorder['money_pay_fee'] * $return_money_pay_fee_rate,2);

                        $tksxf = $return_money_pay_fee + $dc_money_pay_fee;
                        if($tksxf > $payorder['money_pay_fee']){
                            $dc_money_pay_fee = $payorder['money_pay_fee'] - $return_money_pay_fee;
                        }

                        \app\common\Member::addmoney($payorder['aid'],$payorder['mid'],$dc_money_pay_fee,'订单退款退还余额支付手续费，订单号: ' . $payorder['ordernum'],0,'','',['type' => 'money_pay_fee','ordernum'=>$payorder['ordernum']]);
                    }
                }
            }

            $rs = \app\common\Member::addmoney($aid2,$mid2,$refund_money,$remark.' '.$reason,0,'','',$addmoney_params);
            if($rs['status'] ==1){
                //马到成功新增短信通道，余额变更通知
                $tel = Db::name('member')->where('aid',$aid2)->where('id',$mid2)->value('tel');
                if($tel){
                    $admin_set = getAdminSet($aid2, 'name,tel');
                    $bname = $admin_set['name'];
                    \app\common\Sms::send($aid2,$tel,'tmpl_admin_operate_money',['bname'=>$bname,'remark'=>'退款','operate' => '增加','money' => $refund_money]);
                }
            }
        }
        elseif($paytype == 2){
            if(getcustom('pay_money_combine',$order['aid'])){
                //处理余额组合支付退款
                $refund_money = \app\custom\OrderCustom::deal_refund_combine2($refund_money,$order,$payorder,$params,'wxpay');
            }
            if($refund_money>0){
                if(getcustom('wxpay_native_h5') && $payorder['wxpay_typeid'] == 7){
                    //如果是扫码付款，则退款调用h5配置，因为拉起付款码的时候用的是h5配置
                    $order['platform'] = 'h5';
                }
                if(getcustom('pay_allinpay')){
                    $params['mid'] = $payorder['mid'];
                    $params['tablename'] = $payorder['type'];
                }
                $rs = \app\common\Wxpay::refund($order['aid'],$order['platform'],$order['ordernum'],$order['totalprice'],$refund_money,$reason,$order['bid'],$payorder,$params['refund_order'],$params);
            }else{
                $rs = ['status'=>1,'msg'=>''];
            }
            if(getcustom('pay_money_combine',$order['aid'])){
                //处理余额组合支付退款
                $res3 = \app\custom\OrderCustom::deal_refund_combine3($refund_money,$order,$payorder,$params,'wxpay',$mid,$rs,$paytype,$remark,$reason);
                if($res3['status'] != 1){
                    if(!$res3 || $res3['status'] !=1){
                        $msg = $res3 && $res3['msg']?$res3['msg']:'退款错误';
                        return ['status'=>0,'msg'=>$msg];
                    }
                }
            }
        }
        elseif($paytype == 3 || ($paytype>=302 && $paytype<=330)){
            if(getcustom('pay_money_combine',$order['aid'])){
                //处理余额组合支付退款
                $refund_money = \app\custom\OrderCustom::deal_refund_combine2($refund_money,$order,$payorder,$params,'alipay');
            }
            if($refund_money>0){
                $rs = \app\common\Alipay::refund($order['aid'],$order['platform'],$order['ordernum'],$order['totalprice'],$refund_money,$reason,$order['bid'],$payorder,$params['refund_order'],$params);
            }else{
                $rs = ['status'=>1,'msg'=>''];
            }
            if(getcustom('pay_money_combine',$order['aid'])){
                //处理余额组合支付退款
                $res3 = \app\custom\OrderCustom::deal_refund_combine3($refund_money,$order,$payorder,$params,'alipay',$mid,$rs,$paytype,$remark,$reason);
                if($res3['status'] != 1){
                    if(!$res3 || $res3['status'] !=1){
                        $msg = $res3 && $res3['msg']?$res3['msg']:'退款错误';
                        return ['status'=>0,'msg'=>$msg];
                    }
                }
            }
        }
        elseif($paytype == 4){
            $rs = ['status'=>1,'msg'=>''];
        }
        //转账汇款
        elseif($paytype == 5){
            $rs = ['status'=>1,'msg'=>''];
        }
        elseif($paytype == 11){ //百度小程序
            $rs = \app\common\Baidupay::refund($order['aid'],$order['mid'],$order['ordernum'],$order['paynum'],$order['totalprice'],$refund_money,$reason);
        }
        elseif($paytype == 12){ //头条小程序
            $rs = \app\common\Ttpay::refund($order['aid'],$order['ordernum'],$order['totalprice'],$refund_money,$reason);
        }
        elseif($paytype == 22){ //云收银
            $rs = \app\common\Yunpay::refund($order['aid'],$order['platform'],$order['ordernum'],$order['totalprice'],$refund_money,$reason);
        }
        elseif($paytype == 23){
            $rs = \app\common\Qmpay::refund($order['aid'],$order['platform'],$order['ordernum'],$order['totalprice'],$refund_money,$reason);
        }
        elseif($paytype == 24){
            $rs = \app\common\Qmpay::refund2($order['aid'],$order['platform'],$order['ordernum'],$order['totalprice'],$refund_money,$reason);
        }
        elseif($paytype == 51){  //paypal
            $rs = \app\custom\PayPal::refund($order['aid'],$order['platform'],$order['ordernum'],$order['totalprice'],$refund_money,$reason);
        }
        elseif($paytype == 62){  //汇付     ($order['aid'],$order['platform'],$order['ordernum'],$order['totalprice'],$refund_money,$reason
            $appinfo = [];
            if(in_array($payorder['platform'],['cashier','cashdesk'])){
                $admin_setapp_type = '';
                if($payorder['platform'] =='cashier'){
                    $admin_setapp_type = 'cashdesk';
                }elseif($payorder['platform'] =='cashdesk'){
                    $admin_setapp_type = 'restaurant_cashdesk';
                }
                $appinfo = Db::name('admin_setapp_'.$admin_setapp_type)->where('aid',$order['aid'])->where('bid',0)->find();
                if($order['bid']>0){
                    if($payorder['platform'] =='cashier'){
                        $business_sysset = getBusinessSysset($order['aid'], 'aid,business_cashdesk_huifupay');
                    } else{
                        $business_sysset = Db::name('restaurant_admin_set')->where('aid',$order['aid'])->field('business_cashdesk_huifupay')->find();
                    }
                    if($business_sysset['business_cashdesk_huifupay'] ==3){//商户独立收款
                        $bappinfo  =  Db::name('admin_setapp_'.$admin_setapp_type)->where('aid',$order['aid'])->where('bid',$order['bid'])->find();
                        $appinfo =  $bappinfo;
                    }
                }
            }
            
            $huifu = new \app\custom\Huifu($appinfo,$order['aid'],$order['bid'],$mid,$reason,$order['ordernum'],$order['totalprice']);
            $rs = $huifu->refund($refund_money,$payorder);
        }
        elseif($paytype == 63){
            if (getcustom('pay_huifu_quickpay')){
                $appinfo = \app\common\System::appinfo($order['aid'],$order['platform']);
                $huifu = new \app\custom\Huifu($appinfo,$order['aid'],$order['bid']);
                $rs = $huifu->onlinepaymentRefund($refund_money,$order);
            }
        }
        //信用额度支付
        elseif($paytype == 38){
            $rs = \app\common\Member::addOverdraftMoney($order['aid'],$mid,$refund_money,$remark.' '.$reason);
        }
        elseif($paytype == 60){ //视频号
            $rs = ['status'=>1,'msg'=>''];
        }
        elseif($paytype == 60){ //视频号
            $rs = ['status'=>1,'msg'=>''];
        }
        elseif($paytype == 92){
            $recharge_card_codelist = Db::name('recharge_card_codelist')->where('aid',$order['aid'])->where('mid',$order['mid'])->where('id',$payorder['recharge_card_codeid'])->find();
            if($recharge_card_codelist) {
                $rs = \app\common\Member::addRechargeCardMoney($order['aid'],$recharge_card_codelist['id'],$refund_money,$remark.'订单号: '.$payorder['ordernum'].'  后台退款：'.$reason);
            }else{
                $rs = ['status'=>0,'msg'=>'未查询到储值卡'];
            } 
        }
        elseif($paytype == 122){ //云闪付小程序
			if(getcustom('pay_chinaums')){
				$yunshanfu = new \app\custom\YunshanfuWxPay($order['aid']);
				$yunshanfu->refund($order,$refund_money,$params['refund_order']);
				$rs = ['status'=>1,'msg'=>'退款成功'];
			}
        }
		elseif($paytype == 123){
			if(getcustom('pay_qilinshuzi')){
				$appinfo = \app\common\System::appinfo($order['aid'],$order['platform']);
				//查询原订单号
				$payOrderNum = Db::name('qilinshuzi_log')->where('ordernum',$order['ordernum'])->where('pay_status',1)->value('ordernum');
				$refundInfo = [
					'refund_ordernum' => $ordernum .'T'.mt_rand(10000, 99999),
					'ordernum' => $payOrderNum, //原订单号
					'refund_reason' => $reason,
					'refund_money' => $refund_money
				];
				$rs = \app\custom\QilinshuziPay::refund($appinfo,$refundInfo);
			}
		}elseif($paytype == 124){
            if (getcustom('sxpay_native')){
                $ordernum = $order['ordernum'];
                //检查支付流水表是否存在当前已支付的订单
                $pay_transaction = Db::name('pay_transaction')->where(['aid'=>$order['aid'],'ordernum'=>$order['ordernum'],'type'=>$payorder['type'],'status'=>1])->order('id desc')->find();
                if($pay_transaction){
                    //如果有数据取流水单号发起退款
                    $ordernum = $pay_transaction['transaction_num'];
                }
                $rs = \app\custom\Sxpay::refund($order['aid'],$order['platform'],$ordernum,$order['totalprice'],$refund_money,$reason,$order['bid'],$paytype);
            }
        }elseif ($paytype == 131){
            if(getcustom('business_member') && getcustom('business_member_level')){
                //aid和mid重新定义
                $aid2 = $order['aid'];$mid2 = $mid;
                $addmoney_params = [];//其他参数
                $business_member = Db::name('business_member')->where('aid',$aid2)->where('bid',$payorder['bid'])->where('mid',$mid2)->find();
                $rs = \app\common\BusinessMember::addmoney($aid2,$payorder['bid'],$mid2,$business_member['id'],$refund_money,$remark.' '.$reason,0,'','',$addmoney_params);
                if($rs['status'] ==1){
                    //马到成功新增短信通道，余额变更通知
                    $tel = Db::name('member')->where('aid',$aid2)->where('id',$mid2)->value('tel');
                    if($tel){
                        $admin_set = getAdminSet($aid2,'name,tel');
                        $bname = $admin_set['name'];
                        \app\common\Sms::send($aid2,$tel,'tmpl_admin_operate_money',['bname'=>$bname,'remark'=>'退款','operate' => '增加','money' => $refund_money]);
                    }
                }
            }
        }
        //新增退款金额和时间，用于统计
        if($rs['status'] ==1){
            $after_refund_money =    $payorder['refund_money'] + $refund_money;
            if($after_refund_money > $payorder['money']){
                $after_refund_money =  $payorder['money'];
            }
            $refund_update  =[
                'refund_money' => $after_refund_money,
                'refund_time' => time()
            ];
            Db::name('payorder')->where('aid',$order['aid'])->where('id',$payorder['id'])->update($refund_update);
        }
        // 订单合并
        if(getcustom('shoporder_merge',$order['aid'])){
           $shop_order_merge = Db::name('shop_order_merge')->where('aid',$order['aid'])->where("find_in_set('".$order['id']."',orderids)")->find();
           if($shop_order_merge){
                $update_merge = [];
                $update_merge['refund_money'] = $shop_order_merge['refund_money']+$refund_money;
                if($update_merge['refund_money'] >= $shop_order_merge['totalprice']){
                    $update_merge['status'] = 3;
                }
                Db::name('shop_order_merge')->where('aid',$order['aid'])->where('id',$shop_order_merge['id'])->update($update_merge);
           }
           
        }

        if(getcustom('freeze_money')){
            $order = $params['refund_order'];
            //退回冻结资金
            if($order['refund_freezemoney']>0){
                \app\common\Member::addfreezemoney($order['aid'],$order['mid'],$order['refund_freezemoney'],'订单退款'.$order['refund_reason'],$order['ordernum']);
            }
        }

        //修改未发放的状态
        if($payorder['type']=='maidan'){
            self::order_close_done($payorder['aid'],$payorder['orderid'],$payorder['type']);
        }

        return $rs;
    }
    //订单收货
    public static function collect($order,$type='shop',$commission_mid = 0){
        $aid = $order['aid'];
        $mid = $order['mid'];
        $platformMoney = 0;
        $business_lirun = 0;
        if(getcustom('yx_jidian',$aid) && $order['bid']) {
            $jidian_set = Db::name('jidian_set')->where('aid', $aid)->where('bid', $order['bid'])->find();
            $paygive_scene = explode(',',$jidian_set['paygive_scene']);
        }
        $businessDkScore = $businessDkMoney = 0;

        //查询支付订单，处理是否是商家支付问题
        $isbusinesspay = self::dealIsbusinesspay($aid,$order);

        if($type == 'shop'){
            if(getcustom('supply_zhenxin',$aid)){
                //如果是甄新汇选商品，需要先请求接口完成订单
                if($order['issource'] && $order['source'] == 'supply_zhenxin'){
                    if($order['status'] != 2){
                        return ['status'=>0,'msg'=>'订单状态不符'];
                    }
                    $orderconfirm = \app\custom\SupplyZhenxinCustom::orderconfirm($aid,$order['bid'],$order['sordernum']);
                    if(!$orderconfirm ||  $orderconfirm['status'] != 1){
                        $msg = $orderconfirm && $orderconfirm['msg']?$orderconfirm['msg']:'确认收货失败';
                        if($msg != '当前订单[已完结]，该订单不能确认收货') return ['status'=>0,'msg'=>$msg];
                    }
                }
            }
            if(getcustom('extend_supply_center')){
                if($order['source'] && $order['source'] == 'supply_center'){
                    if($order['source_source'] == 'supply_qidingdong' && !empty($order['sordernum'])){
                        //确认收货
                        $orderReceipt = \app\custom\SupplyQidingdong::orderReceipt($aid,0,['orderSn'=>$order['sordernum']]);
                        // if(!$orderReceipt ||  $orderReceipt['status'] != 1){
                        //     $msg = $orderReceipt && $orderReceipt['msg']?$orderReceipt['msg']:'确认收货失败';
                        //     if($msg != '当前订单[已完结]，该订单不能确认收货') return ['status'=>0,'msg'=>$msg];
                        // }
                    }
                }
            }
            if($order['fromwxvideo'] == 1){
                \app\common\Wxvideo::deliveryrecieve($order['id']);
            }

            if(getcustom('cefang',$aid) && $aid==2){ //定制1 订单对接 同步到策方
                $order2 = $order;
                $order2['status'] = 3;
                \app\custom\Cefang::api($order2);
            }

            if(getcustom('member_commission_max',$aid) && getcustom('add_commission_max',$aid)){
                //先发放佣金上限
                //20250327新增 绿色积分上限要跟着佣金上限走，必须先发佣金上限
                $res_commission_max = \app\common\Order::giveCommissionMax($aid,$order);
            }


            $oglist = Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$order['id'])->select()->toArray();
            
                     
             $is_mendian_usercenter = 0;
             if(getcustom('mendian_usercenter',$aid)){
                 if($order['mdid']>0){
                     //门店中心给门店结算返款
                     $is_mendian_usercenter = 1;
                     \app\custom\MendianUsercenter::orderCollect($aid,$order,$oglist);
                 }
             }
            if(getcustom('extend_supply_center')){
                if($order['source'] && $order['source'] == 'supply_center'){
                    //查询关联订单
                    $supplycenterOrder = Db::name('supply_center_order')->where('orderid',$order['id'])->where('ordertype','shop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                    if($supplycenterOrder){
                        Db::name('supply_center_order')->where('id',$supplycenterOrder['id'])->update(['status'=>3,'collect_time'=>time()]);
                    }
                }
            }
             $is_business_daikuai = 1;
            if(getcustom('pay_huifu_fenzhang')){
                $huifulog = Db::name('huifu_log')->where('aid',$order['aid'])->where('bid',$order['bid'])->where('ordernum',$order['ordernum'])->where('tablename','shop')->where('pay_status',1)->where('fenzhangdata','NOT NULL',null)->find();
                if($huifulog){
                    //存在汇付支付且有分账，不再加入驻贷款
                    $is_business_daikuai = 0;
                }
            }
            if(getcustom('alipay_fenzhang')){
                $alipaylog = Db::name('alipay_log')->where('aid',$order['aid'])->where('ordernum',$order['ordernum'])->where('tablename','maidan')->where('fenzhangmoney','>',0)->find();
                if($alipaylog){
                    //存在支付宝支付且有分账,是独立收款，不再加入驻贷款
                    $is_business_daikuai = 0;
                }
            }
            if($order['bid']!=0 && $order['paytypeid'] !=4 && $is_business_daikuai && $is_mendian_usercenter==0){//入驻商家的货款
                $totalnum = 0;
                foreach($oglist as $og){
                    $totalnum += $og['num'];
                }

                $totalcommission = 0;
                $og_business_money = false;
                $totalmoney = 0;
                $all_cost_price = 0;
                $lirun_cost_price = 0;
                $total_cost_price = 0;
                $total_activecoin = 0;
                $total_tiedan_price = 0;//贴单费
                //扣除返现比例
                $queue_feepercent_type = 0;
                $queue_feepercent_allmoney = 0;
                $platformMoney = 0;
     
                if(getcustom('money_dec',$aid)){
                    $add_dec_money = 0;//按商家抽成费率计算，商户独立支付模式，需要补发多少余额抵扣的部分，
                }

                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $bset = getBusinessSysset($aid);
                foreach($oglist as $og){
                    $og_commission = 0;
                    //if($og['iscommission']) continue;
                    if($og['parent1'] && $og['parent1commission'] > 0){
                        $totalcommission += $og['parent1commission'];
                        $og_commission += $og['parent1commission'];
                    }
                    if($og['parent2'] && $og['parent2commission'] > 0){
                        $totalcommission += $og['parent2commission'];
                        $og_commission += $og['parent2commission'];
                    }

                    if(!is_null($og['business_total_money'])) {
                        $og_business_money = true;
                        if($bset['platform_fee_type'] == 1){
                            $totalmoney += $og['business_total_money'];
                        }
                    }
                    if(getcustom('business_deduct_cost',$aid)){
                        if(!empty($og['cost_price']) && $og['cost_price']>0){
                            if($og['cost_price']<=$og['sell_price']){
                                $all_cost_price += $og['cost_price'];
                            }else{
                                $all_cost_price += $og['sell_price'];
                            }
                        }
                    }
                    if(getcustom('business_agent',$aid)){
                        if(!empty($og['cost_price']) && $og['cost_price']>0){
                            $lirun_cost_price += ($og['cost_price']*$og['num']);
                        }
                    }
                    if(getcustom('business_fee_type',$aid)){
                        if(!empty($og['cost_price']) && $og['cost_price']>0){
                            $total_cost_price += ($og['cost_price']*$og['num']);
                        }
                    }
                    if(getcustom('money_dec',$aid)){
                        if($og['add_dec_money']>0) $add_dec_money += $og['add_dec_money'];//按商家抽成费率计算，商户独立支付模式，需要补发多少余额抵扣的部分，
                    }
                    if($bset['platform_fee_type'] == 0 && $og_business_money){
                        // 费率重新计算 平台费率 =（订单实付金额-退款金额）* 费率 
                        $where = [];
                        $where[] = ['rog.aid','=',$og['aid']];
                        $where[] = ['rog.mid','=',$og['mid']];
                        $where[] = ['rog.orderid','=',$og['orderid']];
                        $where[] = ['rog.ogid','=',$og['id']];
                        $where[] = ['ro.refund_status','=',2];
                        $refund_money = Db::name('shop_refund_order_goods')->alias('rog')
                            ->join('shop_refund_order ro','ro.id=rog.refund_orderid')
                            ->where($where)
                            ->sum('rog.refund_money');
                        if($bset['commission_kouchu'] == 0){ //不扣除佣金
                            $og_commission = 0;
                        }
                        $og_scoredkmoney = 0;
                        if($bset['scoredk_kouchu'] == 0){
                            $og_scoredkmoney = $og['scoredk_money'] ?? 0;
                        }
                        $og_leveldkmoney = 0;
                        if($bset['leveldk_kouchu'] == 0){ //扣除会员折扣
                            $og_leveldkmoney = $og['leveldk_money'] ?? 0;
                        }

                        // 计算商家货款
                        $remainMoney = $og['real_totalmoney'] - $refund_money - $og_commission + $og_scoredkmoney + $og_leveldkmoney;

                        $ogPlatformMoney = 0;
                        if($remainMoney > 0){
                            $product = Db::name('shop_product')->where('id', $og['proid'])->find();
                            //商品独立费率
                            if($product['feepercent'] != '' && $product['feepercent'] != null && $product['feepercent'] >= 0) {
                                $ogPlatformMoney = $remainMoney * $product['feepercent'] * 0.01;
                            } else {
                                //商户费率
                                if($binfo['feepercent']) $ogPlatformMoney = $remainMoney * $binfo['feepercent'] * 0.01;
                            }
                            $remainMoney -= $ogPlatformMoney;
                        }
                        $totalmoney += $remainMoney;
                        $platformMoney += $ogPlatformMoney;
                    }
                    if(getcustom('gufeng_waimao_custom',$aid)){
                        //贴单费
                        $total_tiedan_price = bcadd($total_tiedan_price,$og['tiedan_price']*$og['num'],2);
                    }
                }
                
                if($bset['commission_kouchu'] == 0){ //不扣除佣金
                    $totalcommission = 0;
                }
                if(getcustom('business_agent',$aid)){
                    $business_lirun = $order['totalprice']-$order['refund_money']-$lirun_cost_price;
                }
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }
                if(getcustom('business_toaccount_type',$aid)){
                    $hastoaccount = true;//实际到账单独设置权限
                    $addDecmoney = 0;//抵扣货款
                    //查询权限组
                    $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                    //如果开启了实际到账单独设置权限
                    if($admin_user['auth_type'] != 1){
                        if($admin_user['groupid']){
                            $admin_user['auth_data'] = Db::name('admin_user_group')->where('id',$admin_user['groupid'])->value('auth_data');
                        }
                        $admin_auth = json_decode($admin_user['auth_data'],true);
                        if(!in_array('BusinessToaccountType,BusinessToaccountType',$admin_auth)){
                            $hastoaccount = false;
                        }
                    }
                    //计算实际到账 0：默认 1、按销售价 2、按市场价 3、按成本价
                    if($binfo['toaccount_type']<1 || $binfo['toaccount_type']>3) $hastoaccount = false;
                    $toaccountmoney = 0;//实际到账
                    if($hastoaccount){
                        foreach($oglist as $og){
                            $ognum = $og['num'] - $og['refund_num'];
                            if($ognum>0){
                                if($binfo['toaccount_type'] == 1){
                                    $toaccountmoney += $og['sell_price']*$ognum;
                                }else if($binfo['toaccount_type'] == 2){
                                    $toaccountmoney += $og['market_price']*$ognum;
                                }else if($binfo['toaccount_type'] == 3){
                                    $toaccountmoney += $og['cost_price']*$ognum;
                                }
                            }
                        }
                        //商品独立费率
                        if($og_business_money) {
                            $toaccountmoney  = $toaccountmoney*(100- $binfo['feepercent']) * 0.01;
                            $toaccountmoney2 = $totalmoney;//原到账金额
                        }else{
                            $toaccountmoney2 = $order['product_price'];//原到账金额
                        }
                        //如果实际到账金额小于等于原到账金额，则重置原到账金额等于实际到账金额
                        if($toaccountmoney<=$toaccountmoney2){
                            $toaccountmoney2 = $toaccountmoney>=0?$toaccountmoney:0;
                        }else{
                            if(getcustom('member_goldmoney_silvermoney',$aid)){
                                $tocha = $toaccountmoney-$toaccountmoney2;//计算实际差额
                                $goldsilvermoneydec = $order['goldmoneydec']+$order['silvermoneydec'];//计算金银值抵扣部分
                                if($tocha>$goldsilvermoneydec){
                                    $addDecmoney = $goldsilvermoneydec;//抵扣货款
                                }else{
                                    $addDecmoney = $tocha;//抵扣货款
                                }
                                //原到账金额加上抵扣货款
                                $toaccountmoney2 += $addDecmoney;
                                $toaccountmoney2 = $toaccountmoney2>=0?$toaccountmoney2:0;
                            }
                        }
                        //商品独立费率
                        if($og_business_money) {
                            $totalmoney = $toaccountmoney2;
                        }else{
                            $order['product_price'] = $toaccountmoney2;
                        }
                    }
                }
                if($bset['platform_fee_type'] == 0 && $og_business_money){
                    $totalmoney +=  $order['freight_price'];
                }
                if(getcustom('deposit') && getcustom('deposit_business')){
                    if($order['up_floor_fee'] > 0){
                        $totalmoney +=  $order['up_floor_fee'];
                    }
                }
                /*********先计算平台费率**********/
                if($bset['platform_fee_type'] == 1){
                    //商品独立费率
                    if($og_business_money) {
                        //$totalmoney = $totalmoney + $order['freight_price'] - $totalcommission - $order['refund_money'] - $scoredkmoney;
                        //20251222发现 -$scoredkmoney已经在创建订单时减过了
                        $totalmoney = $totalmoney + $order['freight_price'] - $totalcommission - $order['refund_money'];
                        $platformMoney = $order['totalprice']-$totalmoney - $order['refund_money'];
                    } else {
                        /*********全部走的商品独立费率，这里的代码执行不到**********/
                        $leveldkmoney = $order['leveldk_money'] ?? 0;
                        if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                            $leveldkmoney = 0;
                        }

                        $totalmoney = $order['product_price'] + $order['freight_price'] - $order['coupon_money'] - $order['manjian_money'] - $order['discount_money_admin'] - $order['refund_money'] - $totalcommission - $scoredkmoney - $leveldkmoney;
                        if($totalmoney > 0){
                            if(getcustom('business_deduct_cost',$aid)){
                                if($binfo && $binfo['deduct_cost'] == 1){
                                    //扣除成本
                                    $platformMoney = ($totalmoney-$all_cost_price)*$binfo['feepercent']/100;
                                }else{
                                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                                }
                            }else{
                                $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                            }
                            if(getcustom('business_fee_type',$aid)){
                                if($bset['business_fee_type'] == 1){
                                    //多商户结算按销售价
                                    $platformMoney = ($order['totalprice']-$order['freight_price']) * $binfo['feepercent'] * 0.01;
                                }elseif($bset['business_fee_type'] == 2){
                                    //多商户结算按销售价
                                    $platformMoney = $total_cost_price * $binfo['feepercent'] * 0.01;
                                }
                            }
                            $totalmoney = $totalmoney - $platformMoney;
                        }
                    }
                }
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                if(getcustom('business_freight_choucheng',$aid)){
                    //商家订单的运费参与平台抽成
                    if($bset['business_freight_choucheng'] == 1 && ($binfo['feepercent'] > 0 || $bset['default_rate'] > 0)){
                        $feepercent = $binfo['feepercent'] > 0 ? $binfo['feepercent'] : $bset['default_rate'];
                        $order_freight_price = $order['freight_price'] * $feepercent * 0.01;
                        $totalmoney -= $order_freight_price; //扣除平台抽成部分
                        if($totalmoney < 0) $totalmoney = 0;
                    }
                }
                if(!$isbusinesspay){
                    if(getcustom('member_dedamount',$aid)){
                        //是否开启了抽佣依赖抵扣金，开启了需要有抵扣金金额才抽成，需要重新计算商家到账货款
                        $dedamountset = getAdminSet($order['aid'],'dedamount_dkpercent,dedamount_choucheng');
                        if($dedamountset && $dedamountset['dedamount_choucheng'] && $dedamountset['dedamount_choucheng']  == 1){
                            //下单让利比例大于且抵扣金额大于，则需要计算，否则直接为实付金额，不进行抽成
                            if($dedamountset['dedamount_dkpercent']>0 && $order['dedamount_dkmoney']>0){
                                //计算商品价格+快递费的总未折扣、未抵扣的金额
                                $allmoney   = $order['product_price']+$order['freight_price'];
                                //总让利
                                $allrlmoney = $order['dedamount_dkmoney']/($dedamountset['dedamount_dkpercent'] * 0.01);
                                //商家到账
                                $totalmoney = $allmoney - $allrlmoney;
                                if($totalmoney<0) $totalmoney = 0;
                            }else{
                                $totalmoney = $order['totalprice'];//不抽成，直接是实付金额
                            }
                        }
                    }
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    //商家货款
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun,'total_tiedan_price'=>$total_tiedan_price]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun,$total_tiedan_price,$order['ordernum']);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }

                    if(getcustom('business_toaccount_type',$aid)){
                        $payorder = Db::name('payorder')->where('aid',$aid)->where('ordernum',$order['ordernum'])->find();
                        //不是随行付付款，且有实际到账权限，且单独设置，且抵扣货款大于0
                        if($payorder && !$payorder['issxpay'] && $hastoaccount && $addDecmoney>0){
                            //抵扣货款乘以抽成
                            $addDecmoney = $addDecmoney*$binfo['feepercent'] * 0.01;
                            $addDecmoney = round($addDecmoney,2);
                            if($addDecmoney>0){
                                //补发抵扣货款
                                \app\common\Business::addmoney($aid,$order['bid'],$addDecmoney,'补发货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                            }
                        }
                    }
                    if(getcustom('money_dec',$aid)){
                        //按商家抽成费率计算，商户独立支付模式，需要补发多少余额抵扣的部分，
                        $add_dec_money = round($add_dec_money,2);
                        if($add_dec_money>0){
                            //补发抵扣货款
                            \app\common\Business::addmoney($aid,$order['bid'],$add_dec_money,'补发'.t('余额').'抵扣部分货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$totalnum)->update();
                //Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$order['id'])->update(['iscommission' => 1]);
                if(getcustom('yx_jidian',$aid)){
                    //集点
                    if($jidian_set && in_array('shop',$paygive_scene) && $jidian_set['status'] == 1 && time() >= $jidian_set['starttime'] && time() <= $jidian_set['endtime']){
                        //执行时此笔订单还没收货
                        \app\common\System::getOrderNumFromJidian($aid,$order['bid'],$jidian_set,$order['mid'],1,true);
                    }
                }

                if(getcustom('pay_yuanbao',$aid)){
                    //元宝支付
                    //查询商家
                    $business = Db::name('business')->where('id',$order['bid'])->field('mid')->find();
                    if($business && $business['mid']>0){
                        //查询用户是否存在
                        $count_member = Db::name('member')
                            ->where('id',$business['mid'])
                            ->count();
                        if($count_member){
                            //给商家用户发元宝
                            \app\common\Member::addyuanbao($order['aid'],$business['mid'],$order['total_yuanbao'],'订单:'.$order['ordernum'].'完成发放');
                        }
                    }
                }
                if(getcustom('business_moneypay',$aid) && in_array($order['paytypeid'],[2,3,12,13])){ //多商户设置的消费送积分
                    $bset = getBusinessSysset($aid);
                    $givescore = floor($order['totalprice'] / $bset['scorein_money']) * $bset['scorein_score'];
                    if($givescore > 0){
                        $res = \app\common\Member::addscore($aid,$order['mid'],$givescore,'消费送'.t('积分'));
                        if($res && $res['status'] == 1){
                            //记录消费赠送积分记录
                            \app\common\Member::scoreinlog($aid,$order['bid'],$order['mid'],'shop',$order['id'],$order['ordernum'],$givescore,$order['totalprice']);
                        }
                    }
                }

                if(getcustom('business_canuseplatcoupon',$aid) && $order['coupon_money'] > 0 && $order['coupon_rid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['coupon_rid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['coupon_money'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['coupon_money'])->update();
                    }
                }
            }
            if(getcustom('gufeng_waimao_custom',$aid)){
                //更新抽成比例和金额到payorder表
                $order_feepercent = $binfo['feepercent'];
                $order_platformMoney = $platformMoney;
                if($order['bid']==0){
                    $order_feepercent = getShopSet($aid, 'default_rate');
                    $order_platformMoney = bcmul(bcsub($order['product_price'],$order['refund_money'],2), $order_feepercent * 0.01, 2);
                    $totalmoney = bcsub(bcsub($order['product_price'],$order['refund_money'],2),$order_platformMoney,2);
                }
                Db::name('payorder')->where('aid',$aid)
                    ->where('orderid',$order['id'])
                    ->where('status',1)
                    ->where('type','shop')
                    ->update(['platformMoney' => $order_platformMoney,'feepercent' => $order_feepercent,'business_money'=>$totalmoney]);
                Db::name('shop_order')->where('aid',$aid)
                    ->where('id',$order['id'])
                    ->update(['platformMoney' => $order_platformMoney,'feepercent' => $order_feepercent,'business_money'=>$totalmoney]);
                foreach($oglist as $og_gf){
                    $og_product_price = bcmul($og_gf['sell_price'],($og_gf['num']-$og_gf['refund_num']),2);
                    $og_platformMoney = bcmul($og_product_price, $order_feepercent * 0.01, 2);
                    $og_totalmoney = $og_gf['business_total_money'];
                    if($order['bid']==0){
                        $og_totalmoney = bcsub($og_product_price,$og_platformMoney,2);
                    }
                    Db::name('shop_order_goods')->where('aid',$aid)
                        ->where('id',$og_gf['id'])
                        ->update(['platformMoney' => $og_platformMoney,'feepercent' => $order_feepercent,'business_money'=>$og_totalmoney]);
                }
            }
            //赠积分
            if($order['givescore'] > 0){
                if(getcustom('shop_alone_give_score')){
                    $alone_give_score = getAdminSet($order['aid'],'alone_give_score');
                    if($alone_give_score == 2){
                        $payShop = Db::name('shop_order_goods')
                            ->alias('og')
                            ->where('og.orderid',$order['id'])
                            ->join('shop_guige gg','og.ggid = gg.id')
                            ->field('og.totalprice,og.scoredk_money,gg.givescore,gg.sell_price')
                            ->select()
                            ->toArray();

                        $shopGiveScore = 0;
                        foreach ($payShop as $k => $v){
                            if($v['totalprice'] == $v['scoredk_money']){
                                continue;
                            }
                            $payMoney = $v['totalprice']  - $v['scoredk_money'];
                            $shopGiveScore += $v['givescore'] * ( $payMoney / $v['sell_price'] );
                        }
                        
                        $order['givescore'] = $shopGiveScore;
                        Db::name('shop_order')->where('id',$order['id'])->update(['givescore' => $order['givescore']]);
                    }
                }
                $is_give_myself_score = 1;//默认发放，定制前都是发放的
                $is_give_parent_score=0;//给上级，之前是没有的默认关闭
                
                if(getcustom('shop_guige_give_socre_fanwei')){
                  $givescore_fanwei=  getShopSet($order['aid'],'givescore_fanwei'); //1下单人 2所有上有
                   $givescore_fanwei_arr=$givescore_fanwei?explode(',',$givescore_fanwei):[];
                   if(!in_array(1,$givescore_fanwei_arr)){
                       $is_give_myself_score =0;
                   }
                   if(in_array(2,$givescore_fanwei_arr)){
                       $is_give_parent_score =1;
                   }
                } 
                if($is_give_myself_score){
                    if($order['bid'] > 0){
                        $decbscore = 0; //由平台发放积分
                        if(getcustom('business_score')){
                            //是否开启商户使用独立积分
                            $decbscore = getBusinessSysset($aid, 'business_selfscore');
                        }
                        \app\common\Business::addmemberscore($aid,$order['bid'],$order['mid'],$order['givescore'],'购买产品赠送'.t('积分'),$decbscore);
                    }else{
                        \app\common\Member::addscore($aid,$order['mid'],$order['givescore'],'购买产品赠送'.t('积分'));
                    }
                }
               if(getcustom('shop_guige_give_socre_fanwei')){
                   if($is_give_parent_score){
                       $member_parent_path = Db::name('member')->where('aid',$order['aid'])->where('id',$order['mid'])->value('path');
                       if($member_parent_path){
                           $member_path_arr =$member_parent_path?explode(',',$member_parent_path):[];
                           if($member_path_arr){
                               foreach ($member_path_arr as $pid){
                                   if($order['bid'] > 0){
                                       $decbscore = 0; //由平台发放积分
                                       \app\common\Business::addmemberscore($aid,$order['bid'],$pid,$order['givescore'],'购买产品赠送上级'.t('积分'),$decbscore);
                                   }else{
                                       \app\common\Member::addscore($aid,$pid,$order['givescore'],'购买产品赠送上级'.t('积分'));
                                   }
                               }
                           }
                       }
                   }
               }
            }
            if(getcustom('member_commission_max',$aid)){
                //送佣金上限
                if($order['give_commission_max'] > 0){
                    \app\common\Member::addcommissionmax($aid,$order['mid'],$order['give_commission_max'],'购买商品赠送'.t('佣金上限'),'shop',$order['id']);
                }
            }
            //赠提现积分
            if(getcustom('commission_duipeng_score_withdraw',$aid)){
                if($order['give_withdraw_score'] > 0){
                    \app\common\Member::add_commission_withdraw_score($aid,$order['mid'],$order['give_withdraw_score'],'购买产品赠送提现积分');
                }
                if($order['give_parent1_withdraw_score'] > 0 && $order['give_parent1'] >0){
                    \app\common\Member::add_commission_withdraw_score($aid,$order['give_parent1'],$order['give_parent1_withdraw_score'],'推荐下级购买产品赠送提现积分',$order['mid']);
                }
            }

            if(getcustom('discount_code_zhongchuang',$aid)){
                if($order['discount_code_zc']){
                    //中创推送订单数据
                    $postzcog = [];
                    foreach($oglist as $og){
                        $postzcog[] = [
                            'proid'=>$og['proid'],
                            'name'=>$og['name'],
                            'pic'=>$og['pic'],
                            'procode'=>$og['procode'],
                            'ggid'=>$og['ggid'],
                            'ggname'=>$og['ggname'],
                            'num'=>$og['num'],
                            'sell_price'=>$og['sell_price'],
                            'totalprice'=>$og['totalprice'],
                        ];
                    }
                    $postzc =[
                        'invitecode' => $order['discount_code_zc'],
                        'order'=> [
                            'ordernum' => $order['ordernum'],
                            'totalprice' => $order['totalprice'],
                            'product_price' => $order['product_price'],
                            'freight_price' => $order['freight_price'],
                            'scoredk_money' => $order['scoredk_money'],
                            'leveldk_money' => $order['leveldk_money'],
                            'manjian_money' => $order['manjian_money'],
                            'coupon_money' => $order['coupon_money'],
                            'discount_money_admin' => $order['discount_money_admin'],
                            'cuxiao_money' => $order['cuxiao_money'],
                            'createtime' => $order['createtime'],
                            'linkman' => $order['linkman'],
                            'tel' => $order['tel'],
                            'area' => $order['area'],
                            'address' => $order['address'],
                            'paytime' => $order['paytime'],
                            'collect_time' => $order['collect_time'],
                        ],
                        'orderGoods'=> $postzcog
                    ];
                    $url ='https://zckl.zhoming.top/imcore/api/mall/getUserInfo';
                    $res = curl_post($url,jsonEncode($postzc),0,array('Content-Type: application/json'));
                    $res = json_decode($res,true);
//                    \think\facade\Log::write('中创rs:'.jsonEncode($res));
                }
            }

            if(getcustom('member_levelup_givechild',$aid)){
                foreach($oglist as $og){
                $product = Db::name('shop_product')->where('id',$og['proid'])->field('id,give_team_levelup,team_levelup_data')->find();
                    if($product['give_team_levelup'] == 1){
                        \app\common\Member::addMemberLevelupNum($aid,$mid,$product['team_levelup_data']);
                    }
                }
            }


            //查询购买用户
            $member = Db::name('member')->where('id',$order['mid'])->find();
            if($oglist && $member){
                //购物返现
                self::dealcashback($aid,$order,$oglist,$member,'collect');
            }
            if(getcustom('invite_free',$aid)){
                if($order['is_free'] ||$member['pid']>0){
                    //处理上级邀请免单及退回自己免单余额
                    \app\custom\InviteFree::deal_free($member,$order);
                }
            }

            if(getcustom('yx_invite_cashback',$aid)){
                //邀请返现
                if($order && $oglist && $member){
                    \app\custom\OrderCustom::deal_invitecashback2($aid,$order,$oglist,$member);
                }
            }

            //恢复会员等级
            if(getcustom('member_level_down_commission',$aid) && $member['isauto_down']==1){
                if($member['up_levelid']>0){
                    $level =   Db::name('member_level')->field('id,recovery_level_proid')->where('aid',$aid)->where('id',$member['up_levelid'])->find();
                    $proids = [];
                    $isrecovery=false;
                    $recovery_level_proid = explode(',',$level['recovery_level_proid']);
                    foreach ($oglist as $og){
                        if(in_array($og['proid'],$recovery_level_proid)){
                            $isrecovery = true;
                            break;
                        }
                    }
                    if($isrecovery){
                        \app\Common\member::recovery_level($aid,$member);
                    }
                }
            }

            //增加购买次数 购买金额if(getcustom('member_tag'))
            Db::name('member')->where('aid',$aid)->where('id',$mid)->inc('buynum',1)->update();
            Db::name('member')->where('aid',$aid)->where('id',$mid)->inc('buymoney',$order['totalprice'])->update();
            //支付宝小程序交易组件订单状态同步
            if($order['platform']=='alipay' && $order['paytypeid'] == 3){
                $ordernum = $order['ordernum'];
                if(strpos($ordernum, '_')!==false){
                    $ordernum = explode('-',$ordernum)[0];
                }
                if(getcustom('alipay_plugin_trade',$aid) && $order['alipay_component_orderid']){
                    $pluginResult = \app\common\Alipay::pluginOrderConfirm($aid,$mid,$ordernum);
                }
            }
            if($order['platform'] == 'toutiao'){
                \app\common\Ttpay::pushorder($aid,$order['ordernum'],4);
            }
            $score_weishu = 0;
            if(getcustom('score_weishu',$aid)){
                $score_weishu = getAdminSet($aid,'score_weishu');
                $score_weishu = $score_weishu?$score_weishu:0;
            }
            if(getcustom('reward_business_score',$aid)){
                $reward_score = dd_money_format($order['reward_business_score'],$score_weishu);
                foreach($oglist as $og){
                    $reward_business_score_bili = Db::name('shop_product')->where('id',$og['proid'])->value('reward_business_score_bili');
                    $reward_score2 = bcmul($og['real_totalprice'],$reward_business_score_bili/100,2);
                    $reward_score = bcadd($reward_score,$reward_score2,2);
                }
                $uinfo = Db::name('admin_user')->where('aid',$aid)->where('bid',$og['bid'])->where('isadmin',1)->find();
                if($reward_score>0 && $uinfo['mid']){
                    \app\common\Member::addscore($aid,$uinfo['mid'],$reward_score,'店长奖励');
                }
            }

            if(getcustom('commission_withdraw_freeze',$aid)){
                $set = getAdminSet($aid,'jiedong_condtion,buy_proid,buypro_num');
                if(in_array('1',explode(',',$set['jiedong_condtion']))){
                    $isjiedong = false;
                    $buy_proids = explode(',',str_replace('，',',',$set['buy_proid']));
                    $buypro_nums = explode(',',str_replace('，',',',$set['buypro_num']));
                    foreach ($oglist as $og){
                        if(count($buypro_nums) > 1) {
                            foreach($buy_proids as $k=>$proid){
                                $pronum = $buypro_nums[$k];
                                if(!$pronum) $pronum = 1;
                                $buynum = Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where('proid',$proid)->where('status','in','1,2,3')->sum('num');
                                if($buynum >= $pronum){
                                    $isjiedong = true;
                                }
                            }
                        }else {
                            $pronum = $buypro_nums[0];
                            if(!$pronum) $pronum = 1;
                            $buynum = 0;
                            foreach($buy_proids as $k=>$proid){
                                $buynum += Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where('proid',$proid)->where('status','in','1,2,3')->sum('num');
                                if($buynum >= $pronum){
                                    $isjiedong = true;
                                }
                            }
                        }
                    }
                    if($isjiedong){
                        Db::name('member')->where('id',$order['mid'])->update(['iscomwithdraw_freeze'=>0]);
                    }
                }
            }
            if(getcustom('mendian_upgrade',$aid)){
                $mendian_upgrade_status = Db::name('admin')->where('id',$order['aid'])->value('mendian_upgrade_status');
                //核销提成
                //$rs = \app\custom\Mendian::mendian_hexiao_ticheng($order, $this->mendian);
                if($mendian_upgrade_status){
                    \app\custom\Mendian::givecommission($order);
                    $mendian = Db::name('mendian')->where('id',$order['mdid'])->find();
                    //门店升级
                    \app\custom\Mendian::uplv($order['aid'],$mendian);

                }
            }
            if(getcustom('erp_wangdiantong',$aid)){
                //订单存在erp同步商品
                if($order['wdt_status']==1){
                    $c = new \app\custom\Wdt($order['aid'],$order['bid']);
                    $c->orderCollect($order['id']);
                }
            }

            if(getcustom('member_goldmoney_silvermoney',$aid)){
                if($order['givesilvermoney']>0 || $order['givegoldmoney']>0){
                    $ShopSendSilvermoney = $ShopSendGoldmoney = true;//赠送金值银值权限
                    //平台权限
                    $admin_user = Db::name('admin_user')->where('aid',$order['aid'])->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                    if($admin_user['auth_type'] !=1 ){
                        $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                        if(!in_array('ShopSendSilvermoney,ShopSendSilvermoney',$admin_auth)){
                            $ShopSendSilvermoney = false;
                        }
                        if(!in_array('ShopSendGoldmoney,ShopSendGoldmoney',$admin_auth)){
                            $ShopSendGoldmoney   = false;
                        }
                    }
                    if($ShopSendSilvermoney && $order['givesilvermoney'] > 0) {
                        \app\common\Member::addsilvermoney($order['aid'],$order['mid'],$order['givesilvermoney'],'购买商品赠送'.$order['ordernum'],$order['ordernum']);
                    }
                    if($ShopSendGoldmoney && $order['givegoldmoney'] > 0) {
                        \app\common\Member::addgoldmoney($order['aid'],$order['mid'],$order['givegoldmoney'],'购买商品赠送'.$order['ordernum'],$order['ordernum']);
                    }
                }
            }
            if(getcustom('extend_invite_redpacket',$aid)){
                //发放邀新红包
                \app\custom\InviteRedpacketCustom::sendredpacket($member,$order,$oglist);
            }


            if(getcustom('member_dedamount',$aid)){
                if($order['product_price']>0){
                    //消费送抵扣金
                    $dedamountset = getAdminSet($order['aid'],'dedamount_fullmoney,dedamount_givemoney,dedamount_type,dedamount_type2');
                    if($dedamountset['dedamount_fullmoney']>0 && $dedamountset['dedamount_givemoney']>0){
                        $canadd = true;
                         //判断消费赠送类型二 0 全部 1：仅商城 2：仅买单
                        if($dedamountset['dedamount_type2'] == 2){
                            $canadd = false;
                        }else{
                            //判断消费赠送类型 0 全部 1：仅平台 2：仅商户
                            if($order['bid']>0 && $dedamountset['dedamount_type'] == 1){
                                $canadd = false;
                            }else if($order['bid']<=0 && $dedamountset['dedamount_type'] == 2){
                                $canadd = false;
                            }
                        }
                        if($canadd){
                            $givededamount = $order['product_price'] / $dedamountset['dedamount_fullmoney'] * $dedamountset['dedamount_givemoney'];
                            $givededamount = round($givededamount,2);
                            if($givededamount>0){
                                $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'shop'];
                                \app\common\Member::adddedamount($order['aid'],$order['bid'],$order['mid'],$givededamount,'消费赠送抵扣金',$params);
                            }
                        }
                    }
                }
            }
            if(getcustom('yx_buy_product_manren_choujiang')){
                \app\custom\ManrenChoujiang::choujiang($oglist,2);
            }
            if(getcustom('business_shopbuycashback',$aid)){
                if($order['bid']>0){
                    //查询商家返现比例设置
                    $shopbuycashback_ratio = Db::name('business')->where('id',$order['bid'])->value('shopbuycashback_ratio');
                    if($shopbuycashback_ratio && $shopbuycashback_ratio>0){
                        $backmoeny = $order['totalprice'] * $shopbuycashback_ratio/100;
                        $backmoeny = round($backmoeny,2);
                        if($backmoeny>0){
                            $res = \app\common\Member::addmoney($order['aid'],$order['mid'],$backmoeny,'商家商城商品购物返现');
                        }
                    }
                }
            }
            if(getcustom('member_forzengxcommission',$aid)){
                //佣金商品发放到冻结佣金记录中
                if($order['product_type'] && $order['product_type'] == 10){
                    if($oglist){
                        $commission = 0;
                        foreach($oglist as $og){
                            $commission += $og['sell_price'] * $og['num'];
                        }
                        unset($og);
                        if($commission>0){
                            $sendmonth = getAdminSet($aid,'gxcommission_sendmonth');
                            if($sendmonth>0){
                                \app\common\Member::addforzengxcommission($aid,$order['mid'],$commission,'shop_order',$order['id'],$sendmonth);
                            }
                        }
                    }
                }
            }

			if(getcustom('product_luckyfree')){
				//幸运免单
				\app\custom\yingxiao\ProductLuckyfree::addLuckyfree($order,$oglist);
			}

            if(getcustom('score_account2')){
                if($order['givehongbao'] > 0){
                    $hongbaoparams = ['orderid' => $order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'shop'];
                    \app\common\Member::addhongbao($aid,$order['mid'],$order['givehongbao'],'购买产品赠送'.t('红包'),$order['bid'],'0',1,$hongbaoparams);
                }
            }
            if(getcustom('gongyi_score')){
                //增加公益积分
                self::collect_gongyi_score($order);
            }
            if(getcustom('cloud_warehouse',$aid)){
                //增加云仓库存
                self::cloud_warehouse_add_stock($order,$oglist,$member);
            }
            if(getcustom('gufeng_waimao_custom',$aid)){
                //分配服务费
                \app\custom\MemberCustom::fuwu_price($aid,$order['id']);
            }
        }
        elseif($type=='collage'){
            if($order['bid']!=0){//入驻商家的货款

                $totalmoney      = 0;
                $totalcommission = 0;
                //if($order['iscommission']){
                if($order['parent1'] && $order['parent1commission'] > 0){
                    $totalcommission += $order['parent1commission'];
                }
                if($order['parent2'] && $order['parent2commission'] > 0){
                    $totalcommission += $order['parent2commission'];
                }
                //}

                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $bset = getBusinessSysset($aid);
                if($bset['commission_kouchu'] == 0){ //不扣除佣金
                    $totalcommission = 0;
                }

                if(getcustom('business_agent',$aid)){
                    $lirun_cost_price = 0;
                    if($order['cost_price']>0){
                        $lirun_cost_price = $order['cost_price']*$order['num'];
                    }
                    $business_lirun = $order['totalprice']-$lirun_cost_price;
                }
                $queue_feepercent_type = 0;
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }
                if(!is_null($order['business_total_money'])) {
                    $leveldkmoney = $order['leveldk_money'] ?? 0;
                    if($bset['leveldk_kouchu'] == 0){ //扣除会员抵扣
                        $leveldkmoney = 0;
                    }
                    $totalmoney = $order['business_total_money'] + $order['freight_price'] - $leveldkmoney - $scoredkmoney;
                    $platformMoney = $order['totalprice']-$totalmoney - $order['refund_money'];

                } else {
                    /*********全部走的商品独立费率，这里的代码执行不到**********/
                    $leveldkmoney = $order['leveldk_money'] ?? 0;
                    if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                        $leveldkmoney = 0;
                    }

                    $oldtotalmoney = $totalmoney = $order['product_price'] + $order['freight_price'] - $order['coupon_money'] - $order['leader_money'] - $scoredkmoney - $leveldkmoney;

                    if($totalmoney > 0){
                        if(getcustom('business_deduct_cost',$aid)){
                            if($binfo && $binfo['deduct_cost'] == 1 && $order['cost_price']>0){
                                if($order['cost_price']<=$order['sell_price']){
                                    $all_cost_price = $order['cost_price'];
                                }else{
                                    $all_cost_price = $order['sell_price'];
                                }
                                //扣除成本
                                $platformMoney = ($totalmoney-$all_cost_price)*$binfo['feepercent']/100;
                            }else{
                                $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                            }
                        }else{
                            $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                        }

                        if(getcustom('business_fee_type',$aid)){
                            if($bset['business_fee_type'] == 1){
                                $platformMoney = ($order['totalprice']-$order['freight_price']) * $binfo['feepercent'] * 0.01;
                            }elseif($bset['business_fee_type'] == 2){
                                $platformMoney = $order['cost_price'] * $binfo['feepercent'] * 0.01;
                            }
                        }
                        $totalmoney = $totalmoney - $platformMoney;
                    }
                }
                if(getcustom('business_freight_choucheng',$aid)){
                    //商家订单的运费参与平台抽成
                    if($bset['business_freight_choucheng'] == 1 && ($binfo['feepercent'] > 0 || $bset['default_rate'] > 0)){
                        $feepercent = $binfo['feepercent'] > 0 ? $binfo['feepercent'] : $bset['default_rate'];
                        $order_freight_price =  $order['freight_price'] * $feepercent * 0.01;
                        $totalmoney -= $order_freight_price; //扣除平台抽成部分
                        if($totalmoney < 0) $totalmoney = 0;
                    }
                }
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                $totalmoney -= $totalcommission;//扣除佣金
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，拼团订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();

                if(getcustom('business_canuseplatcoupon',$aid) && $order['coupon_money'] > 0 && $order['coupon_rid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['coupon_rid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['coupon_money'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['coupon_money'])->update();
                    }
                }
            }

            if(getcustom('yx_cashback_collage',$aid)){
                //处理返现
                \app\custom\OrderCustom::deal_collagecashback($aid,$order);
            }

            if(getcustom('collage_givescore_time',$aid)){
                //赠积分
                if($order['givescore1'] > 0){
                    \app\common\Member::addscore($aid,$order['mid'],$order['givescore1'],'购买拼团商品赠送'.t('积分'));
                }
            }

        }
        elseif($type=='cycle'){
            if($order['bid']!=0){//入驻商家的货款

                $totalmoney = 0;
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $bset = getBusinessSysset($aid);

                if(getcustom('business_agent',$aid)){
                    $lirun_cost_price = 0;
                    if($order['cost_price']>0){
                        $lirun_cost_price = $order['cost_price']*$order['num'];
                    }
                    $business_lirun = $order['totalprice']-$lirun_cost_price;
                }
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }
                if(!is_null($order['business_total_money'])) {
                    $leveldkmoney = $order['leveldk_money'] ?? 0;
                    if($bset['leveldk_kouchu'] == 0){ //扣除会员抵扣
                        $leveldkmoney = 0;
                    }
                    $totalmoney = $order['business_total_money'] + $order['freight_price'] - $leveldkmoney - $scoredkmoney;
                    $platformMoney = $order['totalprice']-$totalmoney - $order['refund_money'];
                } else {
                    /*********全部走的商品独立费率，这里的代码执行不到**********/
                    $leveldkmoney = $order['leveldk_money'] ?? 0;
                    if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                        $leveldkmoney = 0;
                    }
                    $totalmoney = $order['product_price'] + $order['freight_price'] - $order['coupon_money'] - $order['leader_money'] - $order['discount_money_admin'] - $scoredkmoney - $leveldkmoney;
                    if($totalmoney > 0){
                        if(getcustom('business_deduct_cost',$aid)){
                            if($binfo && $binfo['deduct_cost'] == 1 && $order['cost_price']>0){
                                if($order['cost_price']<=$order['sell_price']){
                                    $all_cost_price = $order['cost_price'];
                                }else{
                                    $all_cost_price = $order['sell_price'];
                                }
                                //扣除成本
                                $platformMoney = ($totalmoney-$all_cost_price)*$binfo['feepercent']/100;
                            }else{
                                $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                            }
                        }else {
                            $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                        }
                        if(getcustom('business_fee_type',$aid)){
                            if($bset['business_fee_type'] == 1){
                                $platformMoney = ($order['totalprice']-$order['freight_price']) * $binfo['feepercent'] * 0.01;
                            }elseif($bset['business_fee_type'] == 2){
                                $platformMoney = $order['cost_price'] * $binfo['feepercent'] * 0.01;
                            }
                        }
                        $totalmoney = $totalmoney - $platformMoney;
                    }
                }

                if(getcustom('business_freight_choucheng',$aid)){
                    //商家订单的运费参与平台抽成
                    if($bset['business_freight_choucheng'] == 1 && ($binfo['feepercent'] > 0 || $bset['default_rate'] > 0)){
                        $feepercent = $binfo['feepercent'] > 0 ? $binfo['feepercent'] : $bset['default_rate'];
                        $order_freight_price =  $order['freight_price'] * $feepercent * 0.01;
                        $totalmoney -= $order_freight_price; //扣除平台抽成部分
                        if($totalmoney < 0) $totalmoney = 0;
                    }
                }
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，周期购订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();

                if(getcustom('business_canuseplatcoupon',$aid) && $order['coupon_money'] > 0 && $order['coupon_rid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['coupon_rid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['coupon_money'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['coupon_money'])->update();
                    }
                }
            }
        }
        elseif($type=='yuyue'){
            if($order['bid']!=0){//入驻商家的货款
                $bset = getBusinessSysset($aid);
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                if(getcustom('hmy_yuyue',$aid)){
                    $totalmoney = $order['totalprice']+$order['balance_price']-$order['paidan_money'];
                }else{
                    //$totalmoney = $order['product_price'];
                    //按实付金额计算
                    $totalmoney = $order['totalprice'];
                }
                if(getcustom('yuyue_money_dec') && $order['dec_money'] > 0){
                    $totalmoney = $totalmoney + $order['dec_money'];
                }
                $paidanMoney = $platformMoney = 0;
                if($binfo['feepercent'] > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                }
                $totalmoney = max(round($totalmoney-$paidanMoney-$platformMoney,2),0);

                $totalcommission = 0;
                if($bset['commission_kouchu']==1){
                    $totalcommission = round($order['parent1commission'] + $order['parent2commission'],2);
                }

                if($totalcommission>0) $totalmoney = $totalmoney - $totalcommission;

                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    $worker_order = Db::name('yuyue_worker_order')->where('id',$order['worker_orderid'])->find();
                    if(getcustom('hmy_yuyue',$aid)){
                        //获取师傅信息
                        $rs = \app\custom\Yuyue::getMaster($worker_order['worker_id']);
                        $worker = [];
                        $worker['realname'] =$rs['data']['name'];
                        $worker['tel'] = $rs['data']['phone']?$rs['data']['phone']:'';
                    }else{
                        $worker = Db::name('yuyue_worker')->where('id',$worker_order['worker_id'])->find();
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'服务订单/('.$worker['realname'].')'.$worker['tel'].' /:'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();

                if(getcustom('business_canuseplatcoupon',$aid) && $order['coupon_money'] > 0 && $order['coupon_rid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['coupon_rid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['coupon_money'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['coupon_money'])->update();
                    }
                }
            }
            //赠积分
            if($order['givescore'] > 0){
                if($order['bid'] > 0){
                    \app\common\Business::addmemberscore($aid,$order['bid'],$order['mid'],$order['givescore'],'购买产品赠送'.t('积分'));
                }else{
                    \app\common\Member::addscore($aid,$order['mid'],$order['givescore'],'购买产品赠送'.t('积分'));
                }
            }

            //发货信息录入 微信小程序+微信支付,预约订单尾款支付同步小程序发货 尾款可通过余额支付
            if($order['platform'] == 'wx' && ($order['paytypeid'] == 2 || $order['paytypeid'] == 1)){
                \app\common\Order::wxShipping($aid,$order,'yuyue');
            }
            if(getcustom('yuyue_shangmen_fee')){
                if($order['shangmen_fee'] > 0){
                    //增加上门费
                    \app\common\YuyueWorker::addmoney($order['aid'],$order['bid'],$order['worker_id'],$order['shangmen_fee'],'上门费');
                }
            }
        }
        elseif($type=='lucky_collage'){
            if($order['bid']!=0){//入驻商家的货款

                $totalcommission = 0;
                //if($order['iscommission']){
                if($order['parent1'] && $order['parent1commission'] > 0){
                    $totalcommission += $order['parent1commission'];
                }
                if($order['parent2'] && $order['parent2commission'] > 0){
                    $totalcommission += $order['parent2commission'];
                }
                //}
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $bset = getBusinessSysset($aid);
                if($bset['commission_kouchu'] == 0){ //不扣除佣金
                    $totalcommission = 0;
                }

                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }

                $leveldkmoney = $order['leveldk_money'] ?? 0;
                if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                    $leveldkmoney = 0;
                }

                $totalmoney = $order['product_price'] - $order['coupon_money'] - $order['leader_money'] - $totalcommission - $scoredkmoney - $leveldkmoney;
                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01 ;
                    $totalmoney = $totalmoney - $platformMoney + $order['freight_price'];
                }
                if(getcustom('business_freight_choucheng',$aid)){
                    //商家订单的运费参与平台抽成
                    if($bset['business_freight_choucheng'] == 1 && ($binfo['feepercent'] > 0 || $bset['default_rate'] > 0)){
                        $feepercent = $binfo['feepercent'] > 0 ? $binfo['feepercent'] : $bset['default_rate'];
                        $order_freight_price =  $order['freight_price'] * $feepercent * 0.01;
                        $totalmoney -= $order_freight_price; //扣除平台抽成部分
                        if($totalmoney < 0) $totalmoney = 0;
                    }
                }
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，'.t('幸运拼团').'订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();

                if(getcustom('business_canuseplatcoupon',$aid) && $order['coupon_money'] > 0 && $order['coupon_rid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['coupon_rid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['coupon_money'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['coupon_money'])->update();
                    }
                }
            }
        }
        elseif($type=='kanjia'){
            if($order['bid']!=0){//入驻商家的货款
                $bset = getBusinessSysset($aid);
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }
                if(!is_null($order['business_total_money'])) {
//                    $totalmoney = $order['business_total_money'] - $scoredkmoney + $order['freight_price'];
                    //202522发现 -$scoredkmoney已经在创建订单时减过了
                    $totalmoney = $order['business_total_money'] + $order['freight_price'];
                    $platformMoney = $order['totalprice']-$totalmoney - $order['refund_money'];
                } else {
                    /*********全部走的商品独立费率，这里的代码执行不到**********/
                    $totalmoney = $order['product_price'] + $order['freight_price'] - $scoredkmoney;
                    if($totalmoney > 0){
                        $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                        $totalmoney = $totalmoney - $platformMoney;
                    }
                }

                if(getcustom('business_freight_choucheng',$aid)){
                    //商家订单的运费参与平台抽成
                    if($bset['business_freight_choucheng'] == 1 && ($binfo['feepercent'] > 0 || $bset['default_rate'] > 0)){
                        $feepercent = $binfo['feepercent'] > 0 ? $binfo['feepercent'] : $bset['default_rate'];
                        $order_freight_price =  $order['freight_price'] * $feepercent * 0.01;
                        $totalmoney -= $order_freight_price; //扣除平台抽成部分
                        if($totalmoney < 0) $totalmoney = 0;
                    }
                }
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，砍价订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();

                if(getcustom('business_canuseplatcoupon',$aid) && $order['coupon_money'] > 0 && $order['coupon_rid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['coupon_rid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['coupon_money'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['coupon_money'])->update();
                    }
                }
            }
        }
        elseif($type=='seckill'){
            if($order['bid']!=0){//入驻商家的货款

                $totalcommission = 0;
                if($order['parent1'] && $order['parent1commission'] > 0){
                    $totalcommission += $order['parent1commission'];
                }
                if($order['parent2'] && $order['parent2commission'] > 0){
                    $totalcommission += $order['parent2commission'];
                }
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $bset = getBusinessSysset($aid);
                if($bset['commission_kouchu'] == 0){ //不扣除佣金
                    $totalcommission = 0;
                }

                if(getcustom('business_agent',$aid)){
                    $lirun_cost_price = 0;
                    if($order['cost_price']>0){
                        $lirun_cost_price = $order['cost_price']*$order['num'];
                    }
                    $business_lirun = $order['totalprice'] - $order['refund_money'] - $lirun_cost_price;
                }
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }
                if(!is_null($order['business_total_money'])) {
                    $leveldkmoney = $order['leveldk_money'] ?? 0;
                    if($bset['leveldk_kouchu'] == 0){ //扣除会员抵扣
                        $leveldkmoney = 0;
                    }
                    //20251222发现 -$scoredkmoney已经在创建订单时减过了
//                    $totalmoney = $order['business_total_money'] - $totalcommission - $leveldkmoney - $scoredkmoney + $order['freight_price'];
                    $totalmoney = $order['business_total_money'] - $totalcommission - $leveldkmoney  + $order['freight_price'];
                    $platformMoney = $order['totalprice']-$totalmoney - $order['refund_money'];
                } else {
                    /*********全部走的商品独立费率，这里的代码执行不到**********/
                    $leveldkmoney = $order['leveldk_money'] ?? 0;
                    if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                        $leveldkmoney = 0;
                    }
                    $totalmoney = $order['product_price'] + $order['freight_price'] - $order['coupon_money'] - $order['manjia_money'] - $totalcommission - $scoredkmoney - $leveldkmoney;
                    if($totalmoney > 0){
                        if(getcustom('business_deduct_cost',$aid)){
                            if($binfo && $binfo['deduct_cost'] == 1 && $order['cost_price']>0){
                                if($order['cost_price']<=$order['sell_price']){
                                    $all_cost_price = $order['cost_price'];
                                }else{
                                    $all_cost_price = $order['sell_price'];
                                }
                                //扣除成本
                                $platformMoney = ($totalmoney-$all_cost_price)*$binfo['feepercent']/100;
                            }else{
                                $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                            }

                        }else{
                            $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;

                        }
                        if(getcustom('business_fee_type',$aid)){
                            if($bset['business_fee_type'] == 1){
                                $platformMoney = ($order['totalprice']-$order['freight_price']) * $binfo['feepercent'] * 0.01;
                            }elseif($bset['business_fee_type'] == 2){
                                $platformMoney = $order['cost_price'] * $binfo['feepercent'] * 0.01;
                            }
                        }
                        $totalmoney = $totalmoney - $platformMoney;
                    }
                }

                if(getcustom('business_freight_choucheng',$aid)){
                    //商家订单的运费参与平台抽成
                    if($bset['business_freight_choucheng'] == 1 && ($binfo['feepercent'] > 0 || $bset['default_rate'] > 0)){
                        $feepercent = $binfo['feepercent'] > 0 ? $binfo['feepercent'] : $bset['default_rate'];
                        $order_freight_price =  $order['freight_price'] * $feepercent * 0.01;
                        $totalmoney -= $order_freight_price; //扣除平台抽成部分
                        if($totalmoney < 0) $totalmoney = 0;
                    }
                }
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，秒杀订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();

                if(getcustom('business_canuseplatcoupon',$aid) && $order['coupon_money'] > 0 && $order['coupon_rid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['coupon_rid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['coupon_money'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['coupon_money'])->update();
                    }
                }
            }
            //赠积分
            if($order['givescore'] > 0){
                \app\common\Member::addscore($aid,$order['mid'],$order['givescore'],'购买产品赠送'.t('积分'));
            }
            if(getcustom('yx_cashback_seckill')){
                $join_cashback_status = Db::name('seckill_product')->where('aid',$aid)->where('bid',$order['bid'])->where('id',$order['proid'])->value('join_cashback_status');
                if($join_cashback_status){
                    \app\custom\OrderCustom::deal_seckillcashback($aid,$order);
                }
            }
        }
        elseif($type=='coupon'){
            if($order['bid']!=0){//入驻商家的货款
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $totalmoney = $order['price'];
                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                    $totalmoney = $totalmoney - $platformMoney;
                }
                if(!$isbusinesspay){
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'销售'.t('优惠券').' 订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
            }
        }
        elseif($type=='maidan'){
			$totalcommission = 0;
            $maidanfenxiao = getAdminSet($aid,'maidanfenxiao');
            if(getcustom('maidan_qrcode',$aid)) {
                if($order['ymid'] && $order['ymid']>0){
                    $maidanfenxiao = 0;
                }
            }

            if(getcustom('business_shopbuycashback',$aid)){
                if($order['bid']>0){
                    //查询商家返现比例设置
                    $shopbuycashback_ratio = Db::name('business')->where('id',$order['bid'])->value('shopbuycashback_ratio');
                    if($shopbuycashback_ratio && $shopbuycashback_ratio>0){
                        $backmoeny = $order['paymoney'] * $shopbuycashback_ratio/100;
                        $backmoeny = round($backmoeny,2);
                        if($backmoeny>0){
                            $res = \app\common\Member::addmoney($order['aid'],$order['mid'],$backmoeny,'商家商城购物返现');
                        }
                    }
                }
            }
            if(getcustom('maidan_item')){
                $maidanItem = Db::name('maidan_item')->where('id',$order['item_id'])->find();
                //判断买单项目是否开启分销
                if($maidanItem['commissionset'] == -1){
                    $maidanfenxiao = 0; //关闭系统设置分销
                }
            }
            if($maidanfenxiao == 1){ //参与分销 买单分销
                $fenxiao_paymoney = $order['paymoney'];
                $money_dec_status = 1;
                if(getcustom('maidan_money_dec',$aid)){
                    // 加上余额抵扣部分 2025.5.28
                    if($money_dec_status){
                        if($order['dec_money'] && $order['dec_money']>0){
                            $fenxiao_paymoney += $order['dec_money'];
                        }
                    }
                }
                $member = Db::name('member')->where('aid',$aid)->where('id',$order['mid'])->find();
                $agleveldata = Db::name('member_level')->where('aid',$aid)->where('id',$member['levelid'])->find();
                if($agleveldata['can_agent'] > 0 && $agleveldata['commission1own']==1){
                    $member['pid'] = $member['id'];
                }
                $isCommissionScore = 0;
                if(getcustom('maidan_commission_score',$aid)){
                    $isCommissionScore = 1;
                }
                if(getcustom('member_dedamount',$aid)){
                    //若开启了分销依赖抵扣金，或者商家买单使用了抵扣金抵扣，则重置分销佣金金额为让利部分的会员的抵扣金额
                    $dedamount_fenxiao = getAdminSet($aid,'dedamount_fenxiao');
                    if(($dedamount_fenxiao && $dedamount_fenxiao == 1) || ($order['bid']>0 && $order['dedamount_dkmoney']>0 )){
                        if($order['bid']>0 && $order['dedamount_dkmoney']>0 ){
                            $fenxiao_paymoney = $order['dedamount_dkmoney'];
                        }else{
                            $fenxiao_paymoney = 0;
                        }
                    }
                }
                //买单分销 -1不参与 0:按会员等级（默认） 1:单独设置比例 2:单独设置金额 3:分销送积分 5:比例+积分 6:金额+积分
                $fullFlag = getcustom('business_maidan_commission_full',$aid) ? 1 : 0;
                $commissionset = 0;
                $commissiondata1 = [];//1:单独设置时，金额提成比例
                $commissiondata2 = [];//2:单独设置时，固定金额
                $commissiondata3 = [];//3:单独设置时，赠送积分
                if(getcustom('business_maidan_commission',$aid)){
                    if($order['bid'] > 0){
                        //查询商户信息
                        $field = 'id,maidan_commissionset,maidan_commissiondata1';
                        if($fullFlag){
                            $field .= ',maidan_commissiondata2,maidan_commissiondata3';
                        }
                        $business = Db::name('business')
                            ->field($field)
                            ->where('aid',$aid)
                            ->where('id',$order['bid'])
                            ->where('status',1)
                            ->find();
                        $commissionset  = $business['maidan_commissionset'];
                        $commissiondata1 = !empty($business['maidan_commissiondata1'])?json_decode($business['maidan_commissiondata1'],true):'';
                        if($fullFlag){
                            $commissiondata2 = !empty($business['maidan_commissiondata2'])?json_decode($business['maidan_commissiondata2'],true):'';
                            $commissiondata3 = !empty($business['maidan_commissiondata3'])?json_decode($business['maidan_commissiondata3'],true):'';
                        }
                    }
                }
                if(getcustom('maidan_item') && isset($maidanItem)){
                    $commissionset = $maidanItem['commissionset'];
                    if($commissionset == 1 && $maidanItem['commissiondata1']){
                        $commissiondata1 = json_decode($maidanItem['commissiondata1'],true);
                    }
                    if($commissionset == 2 && $maidanItem['commissiondata2']){
                        $commissiondata2 = json_decode($maidanItem['commissiondata2'],true);
                    }
                }
                $ogdata = [];
                //是否积分提成
                $ogdata['isparent1score'] = 0;
                $ogdata['isparent2score'] = 0;
                if($member['pid']){
                    $parent1 = Db::name('member')->where('aid',$aid)->where('id',$member['pid'])->find();
                    if($parent1){
                        $agleveldata1 = Db::name('member_level')->where('aid',$aid)->where('id',$parent1['levelid'])->find();
                        if($agleveldata1['can_agent']!=0){
                            $ogdata['parent1'] = $parent1['id'];
                            if($isCommissionScore && $agleveldata1['maidan_commission_score1']>0){
                                $ogdata['isparent1score'] = 1;
                                $ogdata['parent1score'] = round($agleveldata1['maidan_commission_score1'] * $fenxiao_paymoney * 0.01);
                            }
                        }
                    }
                }
                if($parent1['pid']){
                    $parent2 = Db::name('member')->where('aid',$aid)->where('id',$parent1['pid'])->find();
                    if($parent2){
                        $agleveldata2 = Db::name('member_level')->where('aid',$aid)->where('id',$parent2['levelid'])->find();
                        if($agleveldata2['can_agent']>1){
                            $ogdata['parent2'] = $parent2['id'];
                            if($isCommissionScore && $agleveldata2['maidan_commission_score2']>0){
                                $ogdata['isparent2score'] = 1;
                                $ogdata['parent2score'] = round($agleveldata2['maidan_commission_score2'] * $fenxiao_paymoney * 0.01);
                            }
                        }
                    }
                }
                //买单分销
                if($commissionset != -1){
                    if($fullFlag){
                        //提成佣金：模式1/5按提成比例，模式2/6按固定金额
                        if(in_array($commissionset,[1,5]) && $commissiondata1){
                            if($agleveldata1) $ogdata['parent1commission'] = $commissiondata1[$agleveldata1['id']]['commission1'] * $fenxiao_paymoney * 0.01;
                            if($agleveldata2) $ogdata['parent2commission'] = $commissiondata1[$agleveldata2['id']]['commission2'] * $fenxiao_paymoney * 0.01;
                        }
                        if(in_array($commissionset,[2,6]) && $commissiondata2){
                            if($agleveldata1) $ogdata['parent1commission'] = $commissiondata2[$agleveldata1['id']]['commission1'];
                            if($agleveldata2) $ogdata['parent2commission'] = $commissiondata2[$agleveldata2['id']]['commission2'];
                        }
                        //分销积分（固定积分/单）：模式3只给积分，模式5/6在佣金基础上叠加积分
                        if(in_array($commissionset,[3,5,6]) && $commissiondata3){
                            if($agleveldata1 && $commissiondata3[$agleveldata1['id']]['commission1'] > 0){
                                $ogdata['parent1score'] = $commissiondata3[$agleveldata1['id']]['commission1'];
                                if($commissionset == 3) $ogdata['isparent1score'] = 1;
                            }
                            if($agleveldata2 && $commissiondata3[$agleveldata2['id']]['commission2'] > 0){
                                $ogdata['parent2score'] = $commissiondata3[$agleveldata2['id']]['commission2'];
                                if($commissionset == 3) $ogdata['isparent2score'] = 1;
                            }
                        }
                       if($commissionset == 0){
                            //会员等级 分销设置
                            if($agleveldata1){
                                if($agleveldata1['commissiontype']==1){ //固定金额按单
                                    $ogdata['parent1commission'] = $agleveldata1['commission1'];
                                }else{
                                    $ogdata['parent1commission'] = $agleveldata1['commission1'] * $fenxiao_paymoney * 0.01;
                                }
                            }
                            if($agleveldata2){
                                if($agleveldata2['commissiontype']==1){ //固定金额按单
                                    $ogdata['parent2commission'] = $agleveldata2['commission2'];
                                }else{
                                    $ogdata['parent2commission'] = $agleveldata2['commission2'] * $fenxiao_paymoney * 0.01;
                                }
                            }
                        }
                    }else{
                        //单独设置
                        if($commissionset == 1){
                            //提成比例
                            if($commissiondata1){
                                if($agleveldata1) $ogdata['parent1commission'] = $commissiondata1[$agleveldata1['id']]['commission1'] * $fenxiao_paymoney * 0.01;
                                if($agleveldata2) $ogdata['parent2commission'] = $commissiondata1[$agleveldata2['id']]['commission2'] * $fenxiao_paymoney * 0.01;
                            }
                        }else if($commissionset == 2){
                            //固定金额
                            if($commissiondata2){
                                if($agleveldata1) $ogdata['parent1commission'] = $commissiondata2[$agleveldata1['id']]['commission1'];
                                if($agleveldata2) $ogdata['parent2commission'] = $commissiondata2[$agleveldata2['id']]['commission2'];
                            }
                        }else if($commissionset == 0){
                            //会员等级 分销设置
                            if($agleveldata1){
                                if($agleveldata1['commissiontype']==1){ //固定金额按单
                                    $ogdata['parent1commission'] = $agleveldata1['commission1'];
                                }else{
                                    $ogdata['parent1commission'] = $agleveldata1['commission1'] * $fenxiao_paymoney * 0.01;
                                }
                            }
                            if($agleveldata2){
                                if($agleveldata2['commissiontype']==1){ //固定金额按单
                                    $ogdata['parent2commission'] = $agleveldata2['commission2'];
                                }else{
                                    $ogdata['parent2commission'] = $agleveldata2['commission2'] * $fenxiao_paymoney * 0.01;
                                }
                            }
                        }
                    }
                }
                //分销分红发放钱包控制
                $fxfh_send_wallet = 0;
                $fxfh_send_wallet_levelids = [];
                if(getcustom('commission_send_wallet',$aid)){
                    //定制分销分红发放钱包 0到佣金 1到余额
                    $admin_set = getAdminSet($aid,'commission_send_wallet,commission_send_wallet_levelids');

                    $fxfh_send_wallet = $admin_set['commission_send_wallet'];
                    $fxfh_send_wallet_levelids = explode(',',$admin_set['commission_send_wallet_levelids']);
                    $fxfh_send_wallet_levelids = array_filter($fxfh_send_wallet_levelids);
                    if(empty($fxfh_send_wallet_levelids)){
                        $fxfh_send_wallet_levelids = ['-1'];
                    }
                }

                if(getcustom('commission_log_remark_custom',$aid)){
                    if($order['bid'] > 0){
                        $bname = Db::name('business')->where('id',$order['bid'])->value('name');
                    }else{
                        $bname = getAdminSet($order['aid'],'name');
                    }
                    $nickname = Db::name('member')->where('aid',$order['aid'])->where('id',$mid)->value('nickname');
                }
                if(getcustom('pay_huifu_fenzhang')){
                    $huifu_business_status = 0;
                    if($order['bid'] ==0){
                        $huifu_send_commission = getAdminSet($order['aid'], 'huifu_send_commission', true);
                        $huifu_business_status = 1; //默认开启，为了下面判断
                        $delay_acct_flag  =1;//默认延时分账，为了下面判断
                    }
                    //上部分上级满足条件发放，其他这里触发佣金的 分账
                    $huifu_log = Db::name('huifu_log')->where('aid',$order['aid'])->where('bid',$order['bid'])->whereNotNull('fenzhangdata')->where('pay_status',1)->where('fenzhangdata','NOT NULL',null)->where('tablename','maidan')->where('ordernum',$order['ordernum'])->find();
                    $fenzhangdata = $huifu_log['fenzhangdata']?json_decode($huifu_log['fenzhangdata'],true):[];
                }
                if($ogdata['parent1'] && $ogdata['isparent1score']==1){
                    $ogdata['parent1score']>0 && \app\common\Member::addscore($aid,$ogdata['parent1'],$ogdata['parent1score'],'下级买单'.t('积分').'奖励');
                }elseif($ogdata['parent1'] && $ogdata['isparent1score']==0 && $ogdata['parent1commission'] > 0){
                    $remark1 =  '下级买单收款奖励';
                    if(getcustom('commission_log_remark_custom',$aid)){
                        $remark1 = '下级'.$nickname.'在'.$bname.'消费'.$order['money'].'元';
                    }
                    $totalcommission+=$ogdata['parent1commission'];
                    $is_send_commission1 = 1; //是否增加佣金，为了汇付的分账
                    if(getcustom('maidan_collect_time')){
                        $is_send_commission1 = 0;
                    }
                    $to_fenzhang1 = 0;//佣金是否走分账
                    if(getcustom('pay_huifu_fenzhang')){
                        if($huifu_business_status && $huifu_log && $huifu_send_commission && $delay_acct_flag ==1){
                            $parent1_huifu_id = Db::name('member')->where('aid',$order['aid'])->where('id',$ogdata['parent1'])->value('huifu_id');
                            if($parent1_huifu_id && in_array($parent1_huifu_id, array_column($fenzhangdata, 'huifu_id')) ){
                                $is_send_commission1 = 0;
                                $to_fenzhang1 =1; //增加是否分账的状态
                            } 
                        }
                    }
                    if($is_send_commission1){
                        //\app\common\Member::addcommission($aid,$ogdata['parent1'],$mid,$ogdata['parent1commission'],$remark1);
                        $commission_weishu = 2;//佣金位数
                        if(getcustom('fenhong_money_weishu',$aid)){
                            $commission_weishu = $sysset['fenhong_money_weishu']??2;
                        }
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$ogdata['parent1'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$ogdata['parent1'],$ogdata['parent1commission'],$remark1);
                        }else{
                            \app\common\Member::addcommission($aid,$ogdata['parent1'],$mid,dd_money_format($ogdata['parent1commission'],$commission_weishu),$remark1,1,'fenxiao');
                        }
                       
                    }
                    $commission_record1= ['aid'=>$aid,'mid'=>$ogdata['parent1'],'frommid'=>$order['mid'],'orderid'=>$order['id'],'type'=>'maidan','commission'=>$ogdata['parent1commission'],'remark'=>$remark1,'createtime'=>time(),'status'=>1,'endtime'=>time()];
                    if($to_fenzhang1){
                        $commission_record1['to_fenzhang'] =$to_fenzhang1;
                    }
                    if(getcustom('maidan_collect_time')){
                        $commission_record1['status'] = 0;
                        $commission_record1['endtime'] = 0;
                    }
                    //记录分销层级
                    $commission_record1['proid'] = 0;
                    $commission_record1['level'] = 1;
                    $commission_record1['real_level'] = $ogdata['parent1']==$order['mid']?0:1;
                    Db::name('member_commission_record')->insert($commission_record1);
                }
                //买单分销模式5/6 固定积分与佣金同时发放
                if(in_array($commissionset,[5,6]) && $ogdata['parent1'] && $ogdata['isparent1score']==0 && $ogdata['parent1score']>0){
                    \app\common\Member::addscore($aid,$ogdata['parent1'],$ogdata['parent1score'],'下级买单'.t('积分').'奖励');
                }
                if($ogdata['parent2'] && $ogdata['isparent2score']==1){
                    $ogdata['parent2score']>0 && \app\common\Member::addscore($aid,$ogdata['parent2'],$ogdata['parent2score'],'下二级买单'.t('积分').'奖励');
                }elseif($ogdata['parent2'] && $ogdata['isparent2score']==0 && $ogdata['parent2commission'] > 0){
                    $remark2 = '下二级买单收款奖励';
                    if(getcustom('commission_log_remark_custom',$aid)){
                        $remark2 = '下二级'.$nickname.'在'.$bname.'消费'.$order['money'].'元';
                    }
                    $totalcommission+=$ogdata['parent2commission'];
                    $is_send_commission2 = 1; //是否增加佣金，为了汇付的分账
                    $to_fenzhang2 = 0;//佣金是否走分账
                    if(getcustom('pay_huifu_fenzhang')){
                        if($huifu_business_status && $huifu_log && $huifu_send_commission && $delay_acct_flag ==1){
                            $parent2_huifu_id = Db::name('member')->where('aid',$order['aid'])->where('id',$ogdata['parent2'])->value('huifu_id');
                            //存在汇付ID，并且汇付id在分账体中
                            if($parent2_huifu_id && in_array($parent2_huifu_id, array_column($fenzhangdata, 'huifu_id'))){
                                $is_send_commission2 = 0;
                                $to_fenzhang2 = 1;
                            } 
                        }
                    }
                    if(getcustom('maidan_collect_time')){
                        $is_send_commission2 = 0;
                    }
                    if($is_send_commission2){
                        //\app\common\Member::addcommission($aid,$ogdata['parent2'],$mid,$ogdata['parent2commission'],$remark2);
                        $commission_weishu = 2;//佣金位数
                        if(getcustom('fenhong_money_weishu',$aid)){
                            $commission_weishu = $sysset['fenhong_money_weishu']??2;
                        }
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$ogdata['parent2'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$ogdata['parent2'],$ogdata['parent2commission'],$remark2);
                        }else{
                            \app\common\Member::addcommission($aid,$ogdata['parent2'],$mid,dd_money_format($ogdata['parent2commission'],$commission_weishu),$remark2,1,'fenxiao');
                        }
                    }
                    $commission_record2 = ['aid'=>$aid,'mid'=>$ogdata['parent2'],'frommid'=>$order['mid'],'orderid'=>$order['id'],'type'=>$type,'commission'=>$ogdata['parent2commission'],'remark'=>$remark2,'createtime'=>time(),'status'=>1,'endtime'=>time()];
                    if($to_fenzhang2){
                        $commission_record2['to_fenzhang'] =$to_fenzhang2;
                    }
                    if(getcustom('maidan_collect_time')){
                        $commission_record2['status'] = 0;
                        $commission_record2['endtime'] = 0;
                    }
                    //记录分销层级
                    $commission_record2['proid'] = 0;
                    $commission_record2['level'] = 2;
                    $commission_record2['real_level'] = $ogdata['parent1']==$order['mid']?1:2;
                     Db::name('member_commission_record')->insert($commission_record2);
                }
                //买单分销模式5/6 固定积分与佣金同时发放
                if(in_array($commissionset,[5,6]) && $ogdata['parent2'] && $ogdata['isparent2score']==0 && $ogdata['parent2score']>0){
                    \app\common\Member::addscore($aid,$ogdata['parent2'],$ogdata['parent2score'],'下二级买单'.t('积分').'奖励');
                }
                if($ogdata['parent1']){
                    \app\common\Member::uplv($aid,$ogdata['parent1']);
                }
                $bset = getBusinessSysset($aid);
                if($bset['commission_kouchu'] == 0){ //不扣除佣金
                    $totalcommission = 0;
                }
            }
            if(getcustom('member_commission_max',$aid) && getcustom('add_commission_max',$aid)){
                //先发放佣金上限
                \app\common\Order::giveCommissionMax($aid,$order,'maidan');
            }
            $is_business_daikuai = 1;
            if(getcustom('pay_huifu_fenzhang')){
                $huifulog = Db::name('huifu_log')->where('aid',$order['aid'])->where('bid',$order['bid'])->where('ordernum',$order['ordernum'])->where('tablename','maidan')->where('pay_status',1)->where('fenzhangdata','NOT NULL',null)->find();
                if($huifulog){
                    //存在汇付支付且有分账,是独立收款，不再加入驻贷款
                    $is_business_daikuai = 0;
                }
            }
            if(getcustom('alipay_fenzhang')){
                $alipaylog = Db::name('alipay_log')->where('aid',$order['aid'])->where('ordernum',$order['ordernum'])->where('tablename','maidan')->where('fenzhangmoney','>',0)->find();
                if($alipaylog){
                    //存在支付宝支付且有分账,是独立收款，不再加入驻贷款
                    $is_business_daikuai = 0;
                }
            }
            if($order['bid']!=0 && $is_business_daikuai){//入驻商家的货款
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $oldtotalmoney = $totalmoney = $order['money'] - $order['couponmoney'];
                if(getcustom('member_dedamount',$aid)){
                    $totalmoney -= $order['dedamount_dkmoney'];
                }
                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                    $totalmoney = $totalmoney - $platformMoney - $totalcommission;//先算抽成，然后扣除佣金
                }
                if(!isset($bset)) $bset = getBusinessSysset($aid);
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk'] ?? 0;
                    $businessDkScore = $order['decscore'];
                }
                $disprice = $order['disprice']??0;//会员折扣金额
                if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                    $disprice = 0;
                }
                $totalmoney = $totalmoney - $scoredkmoney- $disprice;
                if(getcustom('member_shopscore')){
                    if($bset['shopscore_kouchu'] == 1){ //扣除产品积分
                        $totalmoney -= $order['shopscoredk_money'];
                    }
                }
                if(getcustom('score_account2')){
                    if($bset['hongbao_kouchu'] == 1){ //扣除红包
                        $totalmoney -= $order['hongbaodk_money'];
                    }
                }
                //扣除返现比例
                $queue_feepercent_type = 0;
                $queue_feepercent_allmoney = 0;
                
                if(!$isbusinesspay){
                    if(getcustom('member_dedamount',$aid)){
                        //是否开启了抽佣依赖抵扣金，开启了需要有抵扣金金额才抽成，需要重新计算商家到账货款
                        $dedamountset = getAdminSet($order['aid'],'dedamount_dkpercent,dedamount_choucheng');
                        if($dedamountset && $dedamountset['dedamount_choucheng'] && $dedamountset['dedamount_choucheng']  == 1){
                            //下单让利比例大于且抵扣金额大于，则需要计算，否则直接为实付金额，不进行抽成
                            if($dedamountset['dedamount_dkpercent']>0 && $order['dedamount_dkmoney']>0){
                                //计算总未折扣、未抵扣的金额
                                $allmoney   = $order['money'];
                                //总让利
                                $allrlmoney = $order['dedamount_dkmoney']/($dedamountset['dedamount_dkpercent'] * 0.01);
                                //商家到账
                                $totalmoney = $allmoney - $allrlmoney;
                                if($totalmoney<0) $totalmoney = 0;
                            }else{
                                $totalmoney = $order['paymoney'];
                            }
                        }
                    }
                    $business_lirun = $totalmoney;

                    $isfamoney = 1;
                    if(getcustom('maidan_orderadd_mobile_paytransfer',$aid) && $order['payment_voucher_pic']){
                        $isfamoney = 0;
                    }

                    if($isfamoney == 1){
                        \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'买单 订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                    }
                }else{
                    //商家推荐分成
                    $business_lirun = $totalmoney;
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }

                    if($totalmoney > 0){

                        //重新赋值用于计算补发货款
                        $totalmoney2 = $totalmoney - $order['paymoney'] * (100-$binfo['feepercent']) * 0.01;
                        //不扣除积分抵扣，则需要给补发此积分抵扣
                        if($totalmoney2 >0 && $bset['scoredk_kouchu'] == 0){
                            $scoredkmoney = $order['scoredk'] ?? 0;
                            if($scoredkmoney>0){
                                if($scoredkmoney >= $totalmoney2){
                                    $scoredkmoney = round($totalmoney2,2);
                                    $totalmoney2 = 0;
                                }else{
                                    $scoredkmoney = round($scoredkmoney,2);
                                    $totalmoney2 -= $scoredkmoney;
                                }
                                if($scoredkmoney>0){
                                    \app\common\Business::addmoney($aid,$order['bid'],$scoredkmoney,'补发'.t('积分').'抵扣部分货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                                }
                            }
                        }
                        //不扣除会员折扣金额，则需要给补发此会员折扣金额
                        if($totalmoney2 >0 && $bset['leveldk_kouchu'] == 0){
                            $disprice = $order['disprice']??0;
                            if($disprice>0){
                                if($disprice >= $totalmoney2){
                                    $disprice = round($totalmoney2,2);
                                    $totalmoney2 = 0;
                                }else{
                                    $disprice = round($disprice,2);
                                    $totalmoney2 -= $disprice;
                                }
                                if($disprice>0){
                                    \app\common\Business::addmoney($aid,$order['bid'],$disprice,'补发'.t('会员').'折扣金额部分货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                                }
                            }
                        }
                    }
                    
                    if(getcustom('maidan_money_dec')){
                        if($order['dec_money']> 0) {
                            //按商家抽成费率计算，商户独立支付模式，需要补发多少余额抵扣的部分
                            $add_dec_money = $order['dec_money'] * (100 - $binfo['feepercent']) * 0.01;
                            $add_dec_money = round($add_dec_money,2);
                            if($add_dec_money>0){
                                //补发抵扣货款
                                \app\common\Business::addmoney($aid,$order['bid'],$add_dec_money,'补发'.t('余额').'抵扣部分货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                            }
                        }
                    }
                }
                if(getcustom('business_canuseplatcoupon',$aid) && $order['couponmoney'] > 0 && $order['couponrid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['couponrid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['couponrid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['couponmoney'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['couponmoney'])->update();
                    }
                }
            }
            

            if(getcustom('mendian_maidan_ticheng',$aid)){
                if($order['mdid']>0){
                    $mendian =  Db::name('mendian')->field('id,maidangivepercent,maidangivemoney')->where('id',$order['mdid'])->find();
                    $givemoney = 0;
                    if($mendian['maidangivepercent']>0 || $mendian['maidangivemoney']>0){
                        $givemoney += $order['paymoney'] * 0.01 * $mendian['maidangivepercent'] + $mendian['maidangivemoney'];
                        if($givemoney > 0){
                            \app\common\Mendian::addmoney($order['aid'],$mendian['id'],$givemoney,'买单提成'.$order['ordernum']);
                        }
                    }
                }

            }
            if(getcustom('member_dedamount',$aid)){
                //抵扣金直推奖
                self::dealDedamountZtreward($aid,$order['id'],$order,'maidan');
            }

            if(getcustom('gold_bean',$aid) && getcustom('maidan_money_dec',$aid)){
                //余额支付送积分
                if($order['bid'] > 0){
                    $business_moneypay_goldbean = Db::name('business')->where('aid',$order['aid'])->where('id',$order['bid'])->field('maidan_give_gold_bean_money,maidan_give_gold_bean_givenum,maidan_give_gold_bean_status,moneypay_give_gold_bean_status')->find();
                    if($business_moneypay_goldbean['moneypay_give_gold_bean_status'] && $business_moneypay_goldbean['maidan_give_gold_bean_givenum']>0 && $business_moneypay_goldbean['maidan_give_gold_bean_money']>0 && $order['dec_money'] >0){
                        $give_gold_bean = floor($order['dec_money']/$business_moneypay_goldbean['maidan_give_gold_bean_money'] )*  $business_moneypay_goldbean['maidan_give_gold_bean_givenum'];
                        if($give_gold_bean > 0){
                            //$aid,$mid,$gold_bean,$remark,$channel='',$bid=0,$frommid=0,$addtotal=1,$params = []
                            $res = \app\common\Member::addgoldbean($order['aid'],$order['mid'],$give_gold_bean,t('余额').'支付送'.t('金豆').'，订单号：'.$order['ordernum']);
                            if($res && $res['status'] == 1){
                                //记录消费赠送金豆记录
                                \app\common\Member::goldbeaninlog($order['aid'],0,$order['mid'],'maidan',$order['id'],$order['ordernum'],$give_gold_bean);
                            }
                        }
                    }
                }
            }
           if(getcustom('maidan_give_score',$aid) && getcustom('maidan_money_dec',$aid)){
               if($order['bid'] > 0){
                   $give_score_set =  Db::name('business')->where('aid',$order['aid'])->where('id',$order['bid'])->field('moneypay_give_score_status,maidan_give_score_money,maidan_give_score_givenum')->find();
                   $moneypay_give_score_status = $give_score_set['moneypay_give_score_status'];
                   
                    if($moneypay_give_score_status ==-1){
                        $give_score_set = getAdminSet($order['aid'],'scorein_money,scorein_score,score_from_moneypay,score_from_moneypay');
                        $moneypay_give_score_status = $give_score_set['score_from_moneypay'];
                        
                    }elseif($moneypay_give_score_status ==1){
                        $give_score_set['scorein_money'] = $give_score_set['maidan_give_score_money'];
                        $give_score_set['scorein_score'] = $give_score_set['maidan_give_score_givenum'];
                    }
                    if($moneypay_give_score_status){
                        if($give_score_set['scorein_money']>0 && $give_score_set['scorein_score']>0 ){
                            $givescore = floor($order['dec_money'] / $give_score_set['scorein_money']) * $give_score_set['scorein_score'];
                            $res = \app\common\Member::addscore($aid,$order['mid'],$givescore,'消费送'.t('积分'));
                            if($res && $res['status'] == 1){
                                //记录消费赠送积分记录
                                \app\common\Member::scoreinlog($aid,0,$order['mid'],'maidan',$order['id'],$order['ordernum'],$givescore,$order['money']);
                            }
                        }
                    }
               } 
           }
           if(getcustom('yx_cashback_decay')){
               //查询购买用户
               $member = Db::name('member')->where('id',$order['mid'])->find();
               \app\custom\OrderCustom::maidandealcashback($aid,$order,$member,'collect');
            }
        }
        elseif($type=='maidan_new'){
            $totalcommission = 0;
            $maidanfenxiao = getAdminSet($aid,'maidanfenxiao');
            if(getcustom('maidan_qrcode',$aid)) {
                if($order['ymid'] && $order['ymid']>0){
                    $maidanfenxiao = 0;
                }
            }

            if(getcustom('business_shopbuycashback',$aid)){
                if($order['bid']>0){
                    //查询商家返现比例设置
                    $shopbuycashback_ratio = Db::name('business')->where('id',$order['bid'])->value('shopbuycashback_ratio');
                    if($shopbuycashback_ratio && $shopbuycashback_ratio>0){
                        $backmoeny = $order['paymoney'] * $shopbuycashback_ratio/100;
                        $backmoeny = round($backmoeny,2);
                        if($backmoeny>0){
                            $res = \app\common\Member::addmoney($order['aid'],$order['mid'],$backmoeny,'商家商城购物返现');
                        }
                    }
                }
            }

            if($maidanfenxiao == 1){ //参与分销 买单分销
                $fenxiao_paymoney = $order['paymoney'];
                if(getcustom('maidan_money_dec',$aid)){
                    // 加上余额抵扣部分 2025.5.28
                    if($order['dec_money'] && $order['dec_money']>0){
                        $fenxiao_paymoney += $order['dec_money'];
                    }
                }
                $member = Db::name('member')->where('aid',$aid)->where('id',$order['mid'])->find();
                $agleveldata = Db::name('member_level')->where('aid',$aid)->where('id',$member['levelid'])->find();
                if($agleveldata['can_agent'] > 0 && $agleveldata['commission1own']==1){
                    $member['pid'] = $member['id'];
                }
                $isCommissionScore = 0;
                if(getcustom('maidan_commission_score',$aid)){
                    $isCommissionScore = 1;
                }

                if(getcustom('member_dedamount',$aid)){
                    //若开启了分销依赖抵扣金，或者商家买单使用了抵扣金抵扣，则重置分销佣金金额为让利部分的会员的抵扣金额
                    $dedamount_fenxiao = getAdminSet($aid,'dedamount_fenxiao');
                    if(($dedamount_fenxiao && $dedamount_fenxiao == 1) || ($order['bid']>0 && $order['dedamount_dkmoney']>0 )){
                        if($order['bid']>0 && $order['dedamount_dkmoney']>0 ){
                            $fenxiao_paymoney = $order['dedamount_dkmoney'];
                        }else{
                            $fenxiao_paymoney = 0;
                        }
                    }
                }

                //买单分销 -1不参与 0:按会员等级（默认） 1:单独设置比例 2:单独设置金额 3:分销送积分 5:比例+积分 6:金额+积分
                $fullFlag = getcustom('business_maidan_commission_full',$aid) ? 1 : 0;
                $commissionset = 0;
                $commissiondata1 = [];//1:单独设置时，金额提成比例
                $commissiondata2 = [];//2:单独设置时，固定金额
                $commissiondata3 = [];//3:单独设置时，赠送积分
                if(getcustom('business_maidan_commission',$aid)){
                    if($order['bid'] > 0){
                        //查询商户信息
                        $field = 'id,maidan_commissionset,maidan_commissiondata1';
                        if($fullFlag){
                            $field .= ',maidan_commissiondata2,maidan_commissiondata3';
                        }
                        $business = Db::name('business')
                            ->field($field)
                            ->where('aid',$aid)
                            ->where('id',$order['bid'])
                            ->where('status',1)
                            ->find();
                        $commissionset  = $business['maidan_commissionset'];
                        $commissiondata1 = !empty($business['maidan_commissiondata1'])?json_decode($business['maidan_commissiondata1'],true):'';
                        if($fullFlag){
                            $commissiondata2 = !empty($business['maidan_commissiondata2'])?json_decode($business['maidan_commissiondata2'],true):'';
                            $commissiondata3 = !empty($business['maidan_commissiondata3'])?json_decode($business['maidan_commissiondata3'],true):'';
                        }
                    }
                }
                
                $ogdata = [];
                //是否积分提成
                $ogdata['isparent1score'] = 0;
                $ogdata['isparent2score'] = 0;
                if($member['pid']){
                    $parent1 = Db::name('member')->where('aid',$aid)->where('id',$member['pid'])->find();
                    if($parent1){
                        $agleveldata1 = Db::name('member_level')->where('aid',$aid)->where('id',$parent1['levelid'])->find();
                        if($agleveldata1['can_agent']!=0){
                            $ogdata['parent1'] = $parent1['id'];
                            if($isCommissionScore && $agleveldata1['maidan_commission_score1']>0){
                                $ogdata['isparent1score'] = 1;
                                $ogdata['parent1score'] = round($agleveldata1['maidan_commission_score1'] * $fenxiao_paymoney * 0.01);
                            }
                        }
                    }
                }
                if($parent1['pid']){
                    $parent2 = Db::name('member')->where('aid',$aid)->where('id',$parent1['pid'])->find();
                    if($parent2){
                        $agleveldata2 = Db::name('member_level')->where('aid',$aid)->where('id',$parent2['levelid'])->find();
                        if($agleveldata2['can_agent']>1){
                            $ogdata['parent2'] = $parent2['id'];
                            if($isCommissionScore && $agleveldata2['maidan_commission_score2']>0){
                                $ogdata['isparent2score'] = 1;
                                $ogdata['parent2score'] = round($agleveldata2['maidan_commission_score2'] * $fenxiao_paymoney * 0.01);
                            }
                        }
                    }
                }

                //买单分销
                if($commissionset != -1){
                    //商家级显式设置：1比例 2金额 3送积分 5比例+积分 6金额+积分（覆盖商品级与会员等级级）
                    if($fullFlag){
                        //提成佣金：模式1/5按提成比例，模式2/6按固定金额
                        if(in_array($commissionset,[1,5]) && $commissiondata1){
                            if($agleveldata1) $ogdata['parent1commission'] = $commissiondata1[$agleveldata1['id']]['commission1'] * $fenxiao_paymoney * 0.01;
                            if($agleveldata2) $ogdata['parent2commission'] = $commissiondata1[$agleveldata2['id']]['commission2'] * $fenxiao_paymoney * 0.01;
                        }
                        if(in_array($commissionset,[2,6]) && $commissiondata2){
                            if($agleveldata1) $ogdata['parent1commission'] = $commissiondata2[$agleveldata1['id']]['commission1'];
                            if($agleveldata2) $ogdata['parent2commission'] = $commissiondata2[$agleveldata2['id']]['commission2'];
                        }
                        //分销积分（固定积分/单）：模式3只给积分，模式5/6在佣金基础上叠加积分
                        if(in_array($commissionset,[3,5,6]) && $commissiondata3){
                            if($agleveldata1 && $commissiondata3[$agleveldata1['id']]['commission1'] > 0){
                                $ogdata['parent1score'] = $commissiondata3[$agleveldata1['id']]['commission1'];
                                if($commissionset == 3) $ogdata['isparent1score'] = 1;
                            }
                            if($agleveldata2 && $commissiondata3[$agleveldata2['id']]['commission2'] > 0){
                                $ogdata['parent2score'] = $commissiondata3[$agleveldata2['id']]['commission2'];
                                if($commissionset == 3) $ogdata['isparent2score'] = 1;
                            }
                        }
                    }else{
                        //单独设置
                        if($commissionset == 1){
                            //提成比例
                            if($commissiondata1){
                                if($agleveldata1) $ogdata['parent1commission'] = $commissiondata1[$agleveldata1['id']]['commission1'] * $fenxiao_paymoney * 0.01;
                                if($agleveldata2) $ogdata['parent2commission'] = $commissiondata1[$agleveldata2['id']]['commission2'] * $fenxiao_paymoney * 0.01;
                            }
                        }else if($commissionset == 0){
                            //会员等级 分销设置
                            if($agleveldata1['commissiontype']==1){ //固定金额按单
                                $ogdata['parent1commission'] = $agleveldata1['commission1'];
                            }else{
                                $ogdata['parent1commission'] = $agleveldata1['commission1'] * $fenxiao_paymoney * 0.01;
                            }
                            if($agleveldata2['commissiontype']==1){ //固定金额按单
                                $ogdata['parent2commission'] = $agleveldata2['commission2'];
                            }else{
                                $ogdata['parent2commission'] = $agleveldata2['commission2'] * $fenxiao_paymoney * 0.01;
                            }
                        }
                    }
                }

                if(getcustom('commission_log_remark_custom',$aid)){
                    if($order['bid'] > 0){
                        $bname = Db::name('business')->where('id',$order['bid'])->value('name');
                    }else{
                        $bname = getAdminSet($order['aid'],'name');
                    }
                    $nickname = Db::name('member')->where('aid',$order['aid'])->where('id',$mid)->value('nickname');
                }
                if(getcustom('pay_huifu_fenzhang')){
                    $huifu_business_status = 0;
                    if($order['bid'] > 0){
                        $businessdata = Db::name('business')->where('aid',$order['aid'])->where('id',$order['bid'])->field('huifu_business_status,huifu_send_commission,delay_acct_flag')->find();
                        $huifu_business_status = $businessdata['huifu_business_status'];//汇付独立收款
                        $huifu_send_commission = $businessdata['huifu_send_commission'];//汇付分账发放佣金
                        $delay_acct_flag = $businessdata['delay_acct_flag']; //分账类型 0实时
                    }else{
                        $huifu_send_commission = getAdminSet($order['aid'], 'huifu_send_commission', true);
                        $huifu_business_status = 1; //默认开启，为了下面判断
                        $delay_acct_flag  =1;//默认延时分账，为了下面判断
                    }
                    //上部分上级满足条件发放，其他这里触发佣金的 分账
                    $huifu_log = Db::name('huifu_log')->where('aid',$order['aid'])->where('bid',$order['bid'])->whereNotNull('fenzhangdata')->where('pay_status',1)->where('fenzhangdata','NOT NULL',null)->where('tablename','maidan')->where('ordernum',$order['ordernum'])->find();
                }
                if($ogdata['parent1'] && $ogdata['isparent1score']==1){
                    $ogdata['parent1score']>0 && \app\common\Member::addscore($aid,$ogdata['parent1'],$ogdata['parent1score'],'下级买单'.t('积分').'奖励');
                }elseif($ogdata['parent1'] && $ogdata['isparent1score']==0 && $ogdata['parent1commission'] > 0){
                    $remark1 =  '下级买单收款奖励';
                    if(getcustom('commission_log_remark_custom',$aid)){
                        $remark1 = '下级'.$nickname.'在'.$bname.'消费'.$order['money'].'元';
                    }
                    $totalcommission+=$ogdata['parent1commission'];
                    $is_send_commission1 = 1; //是否增加佣金，为了汇付的分账
                    if(getcustom('pay_huifu_fenzhang')){
                        if($huifu_business_status && $huifu_log && $huifu_send_commission==1 && $delay_acct_flag==1){
                            $parent1_huifu_id = Db::name('member')->where('aid',$order['aid'])->where('id',$ogdata['parent1'])->value('huifu_id');
                            if($parent1_huifu_id ) $is_send_commission1 = 0;
                        }
                    }
                    if($is_send_commission1){
                        \app\common\Member::addcommission($aid,$ogdata['parent1'],$mid,$ogdata['parent1commission'],$remark1);
                        $commission_record1 = ['aid'=>$aid,'mid'=>$ogdata['parent1'],'frommid'=>$order['mid'],'orderid'=>$order['id'],'type'=>'maidan_new','commission'=>$ogdata['parent1commission'],'remark'=>$remark1,'createtime'=>time(),'status'=>1,'endtime'=>time()];
                        //记录分销层级
                        $commission_record1['proid'] = 0;
                        $commission_record1['level'] = 1;
                        $commission_record1['real_level'] = $ogdata['parent1']==$order['mid']?0:1;
                        Db::name('member_commission_record')->insert($commission_record1);
                    }
                }
                //买单分销模式5/6 固定积分与佣金同时发放
                if(in_array($commissionset,[5,6]) && $ogdata['parent1'] && $ogdata['isparent1score']==0 && $ogdata['parent1score']>0){
                    \app\common\Member::addscore($aid,$ogdata['parent1'],$ogdata['parent1score'],'下级买单'.t('积分').'奖励');
                }
                if($ogdata['parent2'] && $ogdata['isparent2score']==1){
                    $ogdata['parent2score']>0 && \app\common\Member::addscore($aid,$ogdata['parent2'],$ogdata['parent2score'],'下二级买单'.t('积分').'奖励');
                }elseif($ogdata['parent2'] && $ogdata['isparent2score']==0 && $ogdata['parent2commission'] > 0){
                    $remark2 = '下二级买单收款奖励';
                    if(getcustom('commission_log_remark_custom',$aid)){
                        $remark2 = '下二级'.$nickname.'在'.$bname.'消费'.$order['money'].'元';
                    }
                    $totalcommission+=$ogdata['parent2commission'];
                    $is_send_commission2 = 1; //是否增加佣金，为了汇付的分账
                    if(getcustom('pay_huifu_fenzhang')){
                        if($huifu_business_status && $huifu_log && $huifu_send_commission==1 && $delay_acct_flag==1){
                            $parent2_huifu_id = Db::name('member')->where('aid',$order['aid'])->where('id',$ogdata['parent2'])->value('huifu_id');
                            if($parent2_huifu_id ) $is_send_commission2 = 0;
                        }
                    }
                    if($is_send_commission2){
                        \app\common\Member::addcommission($aid,$ogdata['parent2'],$mid,$ogdata['parent2commission'],$remark2);
                        $commission_record2 = ['aid'=>$aid,'mid'=>$ogdata['parent2'],'frommid'=>$order['mid'],'orderid'=>$order['id'],'type'=>'maidan_new','commission'=>$ogdata['parent2commission'],'remark'=>$remark2,'createtime'=>time(),'status'=>1,'endtime'=>time()];
                        //记录分销层级
                        $commission_record2['proid'] = 0;
                        $commission_record2['level'] = 2;
                        $commission_record2['real_level'] = $ogdata['parent1']==$order['mid']?1:2;
                        Db::name('member_commission_record')->insert($commission_record2);
                    }
                }
                //买单分销模式5/6 固定积分与佣金同时发放
                if(in_array($commissionset,[5,6]) && $ogdata['parent2'] && $ogdata['isparent2score']==0 && $ogdata['parent2score']>0){
                    \app\common\Member::addscore($aid,$ogdata['parent2'],$ogdata['parent2score'],'下二级买单'.t('积分').'奖励');
                }
                if($ogdata['parent1']){
                    \app\common\Member::uplv($aid,$ogdata['parent1']);
                }
                $bset = getBusinessSysset($aid);
                if($bset['commission_kouchu'] == 0){ //不扣除佣金
                    $totalcommission = 0;
                }
            }
            if(getcustom('member_commission_max',$aid) && getcustom('add_commission_max',$aid)){
                //先发放佣金上限
                \app\common\Order::giveCommissionMax($aid,$order,'maidan_new');
            }

            if($order['bid']!=0){//入驻商家的货款
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $oldtotalmoney = $totalmoney = $order['money'] - $order['couponmoney'];
                if(getcustom('member_dedamount',$aid)){
                    $totalmoney -= $order['dedamount_dkmoney'];
                }
                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['maidan_new_feepercent'] * 0.01;
                    $totalmoney = $totalmoney - $platformMoney - $totalcommission;//先算抽成，然后扣除佣金
                }
                if(!isset($bset)) $bset = getBusinessSysset($aid);
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk'] ?? 0;
                    $businessDkScore = $order['decscore'];
                }
                $disprice = $order['disprice']??0;//会员折扣金额
                if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                    $disprice = 0;
                }
                $totalmoney = $totalmoney - $scoredkmoney- $disprice;
                //扣除返现比例
                $queue_feepercent_type = 0;
                $queue_feepercent_allmoney = 0;
               
                if(!$isbusinesspay){
                    $business_lirun = $totalmoney;

                    $isfamoney = 1;
                    if(getcustom('maidan_orderadd_mobile_paytransfer',$aid) && $order['payment_voucher_pic']){
                        $isfamoney = 0;
                    }
                    if($isfamoney == 1){
                        \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'买单 订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                    }
                }else{

                    //商家推荐分成
                    $business_lirun = $totalmoney;
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }

                    if($totalmoney > 0){

                        //重新赋值用于计算补发货款
                        $totalmoney2 = $totalmoney - $order['paymoney'] * (100-$binfo['feepercent']) * 0.01;
                        //不扣除积分抵扣，则需要给补发此积分抵扣
                        if($totalmoney2 >0 && $bset['scoredk_kouchu'] == 0){
                            $scoredkmoney = $order['scoredk'] ?? 0;
                            if($scoredkmoney>0){
                                if($scoredkmoney >= $totalmoney2){
                                    $scoredkmoney = round($totalmoney2,2);
                                    $totalmoney2 = 0;
                                }else{
                                    $scoredkmoney = round($scoredkmoney,2);
                                    $totalmoney2 -= $scoredkmoney;
                                }
                                if($scoredkmoney>0){
                                    \app\common\Business::addmoney($aid,$order['bid'],$scoredkmoney,'补发'.t('积分').'抵扣部分货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                                }
                            }
                        }
                        //不扣除会员折扣金额，则需要给补发此会员折扣金额
                        if($totalmoney2 >0 && $bset['leveldk_kouchu'] == 0){
                            $disprice = $order['disprice']??0;
                            if($disprice>0){
                                if($disprice >= $totalmoney2){
                                    $disprice = round($totalmoney2,2);
                                    $totalmoney2 = 0;
                                }else{
                                    $disprice = round($disprice,2);
                                    $totalmoney2 -= $disprice;
                                }
                                if($disprice>0){
                                    \app\common\Business::addmoney($aid,$order['bid'],$disprice,'补发'.t('会员').'折扣金额部分货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                                }
                            }
                        }
                    }

                    if(getcustom('maidan_money_dec',$aid)){
                        if($order['dec_money']> 0) {
                            //按商家抽成费率计算，商户独立支付模式，需要补发多少余额抵扣的部分
                            $add_dec_money = $order['dec_money'] * (100 - $binfo['feepercent']) * 0.01;
                            $add_dec_money = round($add_dec_money,2);
                            if($add_dec_money>0){
                                //补发抵扣货款
                                \app\common\Business::addmoney($aid,$order['bid'],$add_dec_money,'补发'.t('余额').'抵扣部分货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                            }
                        }
                    }
                }
                if(getcustom('business_canuseplatcoupon',$aid) && $order['couponmoney'] > 0 && $order['couponrid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['couponrid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['couponrid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['couponmoney'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['couponmoney'])->update();
                    }
                }
            }
            

            if(getcustom('mendian_maidan_ticheng',$aid)){
                if($order['mdid']>0){
                    $mendian =  Db::name('mendian')->field('id,maidangivepercent,maidangivemoney')->where('id',$order['mdid'])->find();
                    $givemoney = 0;
                    if($mendian['maidangivepercent']>0 || $mendian['maidangivemoney']>0){
                        $givemoney += $order['paymoney'] * 0.01 * $mendian['maidangivepercent'] + $mendian['maidangivemoney'];
                        if($givemoney > 0){
                            \app\common\Mendian::addmoney($order['aid'],$mendian['id'],$givemoney,'买单提成'.$order['ordernum']);
                        }
                    }
                }

            }
        }
        elseif($type=='designerpage'){
            if($order['bid']!=0){//入驻商家的货款
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $totalmoney = $order['price'];
                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                    $totalmoney = $totalmoney - $platformMoney;
                }
                if(!$isbusinesspay){
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'付费查看页面 订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
            }
        }
        elseif($type == 'scoreshop') {
            if(getcustom('extend_supply_center')){
                if($order['source'] && $order['source'] == 'supply_center'){
                    if($order['source_source'] == 'supply_qidingdong' && !empty($order['sordernum'])){
                        //确认收货
                        $orderReceipt = \app\custom\SupplyQidingdong::orderReceipt($aid,0,['orderSn'=>$order['sordernum']]);
                        // if(!$orderReceipt ||  $orderReceipt['status'] != 1){
                        //     $msg = $orderReceipt && $orderReceipt['msg']?$orderReceipt['msg']:'确认收货失败';
                        //     if($msg != '当前订单[已完结]，该订单不能确认收货') return ['status'=>0,'msg'=>$msg];
                        // }
                    }
                }
            }
            //门店分成
            if($order['mdid'] && $commission_mid) {
                $orderGoods = Db::name($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                foreach ($orderGoods as $og) {
                    if($og['mendian_iscommission'] == 0 && $og['mendian_commission'] > 0 && $og['mendian_score'] > 0){
                        if($og['mendian_commission'] > 0) {
                            \app\common\Member::addcommission($aid, $commission_mid, $order['mid'], $og['mendian_commission'], '门店核销：'.$order['ordernum']);
                        }
                        if($og['mendian_score'] > 0) {
                            \app\common\Member::addscore($aid, $commission_mid, $og['mendian_score'],'门店核销：'.$order['ordernum']);
                        }
                        Db::name($type.'_order_goods')->where('id',$og['id'])->update(['mendian_iscommission' => 1]);
                    }
                }
            }
            if(getcustom('score_product_membergive')){
                self::scoreProductMembergive($aid,$order,1);
            }
            if(getcustom('extend_supply_center')){
                if($order['source'] && $order['source'] == 'supply_center'){
                    //查询关联订单
                    $supplycenterOrder = Db::name('supply_center_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                    if($supplycenterOrder){
                        Db::name('supply_center_order')->where('id',$supplycenterOrder['id'])->update(['status'=>3,'collect_time'=>time()]);
                    }
                }
            }
            if($order['bid']!=0){//入驻商家的货款

                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $bset = getBusinessSysset($aid);
                if(getcustom('business_agent',$aid)){
                    $lirun_cost_price = 0;
                    if($order['cost_price']>0){
                        $lirun_cost_price = $order['cost_price']*$order['num'];
                    }
                    $business_lirun = $order['totalprice'] - $order['refund_money'] - $lirun_cost_price;
                }

                if(!is_null($order['business_total_money'])) {
                    $totalmoney = $order['business_total_money'];
                    $platformMoney = $order['totalprice']-$totalmoney - $order['refund_money'];
                } else {
                    $totalmoney = $order['totalmoney'] - $order['freight_price'];
                    if($totalmoney > 0){
                        if(getcustom('business_deduct_cost',$aid)){
                            //获取商品成
                            $orderGoods = Db::name($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                            $all_cost_price = 0;
                            if($orderGoods){
                                foreach ($orderGoods as $og) {
                                    if(!empty($og['cost_price']) && $og['cost_price']>0){
                                        if($og['cost_price']<=$og['sell_price']){
                                            $all_cost_price += $og['cost_price'];
                                        }else{
                                            $all_cost_price += $og['sell_price'];
                                        }
                                    }
                                }
                            }

                            if($binfo && $binfo['deduct_cost'] == 1){
                                //扣除成本
                                $platformMoney = ($totalmoney-$all_cost_price)*$binfo['feepercent']/100;
                            }else{
                                $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                            }

                        }else{
                            $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;

                        }
                        if(getcustom('business_fee_type',$aid)){
                            if($bset['business_fee_type'] == 0){
                                $platformMoney = $order['totalprice'] * $binfo['feepercent'] * 0.01;
                            }if($bset['business_fee_type'] == 1){
                                $platformMoney = ($order['totalprice']-$order['freight_price']) * $binfo['feepercent'] * 0.01;
                            }elseif($bset['business_fee_type'] == 2){
                                //获取商品成
                                $orderGoods = Db::name($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                $total_cost_price = 0;
                                if($orderGoods){
                                    foreach ($orderGoods as $og) {
                                        if(!empty($og['cost_price']) && $og['cost_price']>0){
                                                $total_cost_price += $og['cost_price']*$og['num'];
                                        }
                                    }
                                }
                                $platformMoney = $total_cost_price * $binfo['feepercent'] * 0.01;
                            }
                        }
                        $totalmoney = $totalmoney - $platformMoney + $order['freight_price'];

                    }
                }

                if(getcustom('business_freight_choucheng',$aid)){
                    //商家订单的运费参与平台抽成
                    if($bset['business_freight_choucheng'] == 1 && ($binfo['feepercent'] > 0 || $bset['default_rate'] > 0)){
                        $feepercent = $binfo['feepercent'] > 0 ? $binfo['feepercent'] : $bset['default_rate'];
                        $order_freight_price =  $order['freight_price'] * $feepercent * 0.01;
                        $totalmoney -= $order_freight_price; //扣除平台抽成部分
                        if($totalmoney < 0) $totalmoney = 0;
                    }
                }
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，'.t('积分').'兑换订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                $bset = getBusinessSysset($aid);
                if($bset['business_selfscore'] == 1){
                    $totalscore = Db::name('scoreshop_order_goods')->where('orderid',$order['id'])->sum('totalscore');
                    if($totalscore > 0 && $order['totalscore'] == 0){
                        \app\common\Business::addscore($aid,$order['bid'],$totalscore,'用户兑换商品，订单号：'.$order['ordernum'],1);
                    }
                }
                //店铺加销量
                $totalnum = Db::name('scoreshop_order_goods')->where('orderid',$order['id'])->sum('num');
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$totalnum)->update();
            }

            if(getcustom('scoreshop_givescore',$aid)){
                //赠积分
                if($order['givescore'] && $order['givescore'] > 0){
                    if($order['bid'] > 0){
                        $decbscore = 0; //由平台发放积分
                        \app\common\Business::addmemberscore($aid,$order['bid'],$order['mid'],$order['givescore'],'购买'.t('积分').'产品赠送'.t('积分'),$decbscore);
                    }else{
                        \app\common\Member::addscore($aid,$order['mid'],$order['givescore'],'购买'.t('积分').'产品赠送'.t('积分'));
                    }
                }
            }
        }
        elseif($type=='tuangou'){
            if($order['bid']!=0){//入驻商家的货款

                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();

                if(getcustom('business_agent',$aid)){
                    $lirun_cost_price = 0;
                    if($order['cost_price']>0){
                        $lirun_cost_price = $order['cost_price']*$order['num'];
                    }
                    $business_lirun = $order['totalprice'] - $order['refund_money'] - $lirun_cost_price;
                }

                $totalmoney = $order['product_price']   - $order['coupon_money'] - $order['manjia_money'];
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                $bset = getBusinessSysset($aid);
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }

                $leveldkmoney = $order['leveldk_money'] ?? 0;
                if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                    $leveldkmoney = 0;
                }

                $totalmoney = $totalmoney - $scoredkmoney - $leveldkmoney;
                if(getcustom('business_freight_choucheng',$aid)){
                    //商家订单的运费参与平台抽成
                    if($bset['business_freight_choucheng'] == 1 && ($binfo['feepercent'] > 0 || $bset['default_rate'] > 0)){
                        $feepercent = $binfo['feepercent'] > 0 ? $binfo['feepercent'] : $bset['default_rate'];
                        $order_freight_price =  $order['freight_price'] * $feepercent * 0.01;
                        $totalmoney -= $order_freight_price; //扣除平台抽成部分
                        if($totalmoney < 0) $totalmoney = 0;
                    }
                }
                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                    $totalmoney = $totalmoney - $platformMoney + $order['freight_price']* (100-$binfo['feepercent_freight']) * 0.01;
                }
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，团购订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();

                if(getcustom('business_canuseplatcoupon',$aid) && $order['coupon_money'] > 0 && $order['coupon_rid'] > 0){
                    $couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
                    if($couponrecord && $couponrecord['bid'] == 0){
                        $businessuserecord = [];
                        $businessuserecord['aid'] = $order['aid'];
                        $businessuserecord['bid'] = $order['bid'];
                        $businessuserecord['mid'] = $order['mid'];
                        $businessuserecord['ordertype'] = $type;
                        $businessuserecord['orderid'] = $order['id'];
                        $businessuserecord['couponrid'] = $order['coupon_rid'];
                        $businessuserecord['couponid'] = $couponrecord['couponid'];
                        $businessuserecord['couponname'] = $couponrecord['couponname'];
                        $businessuserecord['couponmoney'] = $couponrecord['money'];
                        $businessuserecord['decmoney'] = $order['coupon_money'];
                        $businessuserecord['status'] = 1;
                        $businessuserecord['createtime'] = time();
                        Db::name('coupon_businessuserecord')->insert($businessuserecord);
                        Db::name('business')->where('id',$order['bid'])->inc('couponmoney',$order['coupon_money'])->update();
                    }
                }
            }
        }
        elseif($type=='kecheng'){
            if($order['bid']!=0){
                //结算入驻商家的货款
                if($order['paytypeid']!=6){
                    $res = self::kechengBusinessJiesuan($aid,$type,$order,$isbusinesspay);
                    if($res && $res['status'] != 1) return $res;
                }
                //店铺加销量
                if(empty($order['num'])){
                    $order['num'] = 1;
                }
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();
            }
        }
        elseif($type=='yueke'){
            if($order['bid']!=0){//入驻商家的货款

                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $totalmoney = $order['product_price'];
                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                    $totalmoney = $totalmoney - $platformMoney;
                }
                $totalcommission = 0;
                if(getcustom('yueke_extend',$aid)){
                    if($bset['commission_kouchu']==1) {
                        $totalcommission = round($order['parent1commission'] + $order['parent2commission'], 2);
                    }
                }
                if($totalcommission>0) $totalmoney = $totalmoney - $totalcommission;

                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    $worker = Db::name('yuyue_worker')->where('id',$order['workerid'])->find();
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'约课订单/('.$worker['realname'].')'.$worker['tel'].' /:'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney]);
                }else{
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['num'])->update();
            }
        }
        elseif($type=='gift_bag'){
            if(getcustom('extend_gift_bag',$aid)){
                if($order['bid']!=0){//入驻商家的货款
                    $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                    $totalmoney = $order['totalprice'];
                    if($totalmoney > 0){
                        $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                        $totalmoney = $totalmoney - $platformMoney;
                    }

                    if(!$isbusinesspay){
                        \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'礼包订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney]);
                    }else{
                        //商家推荐分成
                        if(getcustom('business_agent',$aid)){
                            \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
                        }else{
                            if($totalmoney > 0){
                                \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                            }
                        }
                    }
                }
            }
        }
        elseif($type=='hotel'){
            if($order['bid']!=0){//入驻商家的货款
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                //需要结算的金额为 实付金额减去押金  减去已退的服务费 加余额抵扣
                $totalmoney = $order['totalprice'] - $order['yajin_money'] - $order['fuwu_refund_money'] + $order['use_money'];
                $totalmoney = $totalmoney* (100-$binfo['feepercent_freight']) * 0.01;
                $bset = getBusinessSysset($aid);
                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }
                $leveldkmoney = $order['leveldk_money'] ?? 0;
                if($bset['leveldk_kouchu'] == 0){ //扣除积分抵扣
                    $leveldkmoney = 0;
                }

                $totalmoney = $totalmoney - $scoredkmoney - $leveldkmoney;

                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                    $totalmoney = $totalmoney - $platformMoney;
                }
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    $text =  \app\model\Hotel::gettext($aid);
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，'.$text['酒店'].'订单号：'.$order['ordernum'],true,$type,$order['ordernum']);
                }else{
                    if($order['use_money']> 0) {
                        //按商家抽成费率计算，商户独立支付模式，需要补发多少余额抵扣的部分
                        $add_dec_money = $order['use_money'] * (100 - $binfo['feepercent']) * 0.01;
                        $add_dec_money = round($add_dec_money,2);
                        if($add_dec_money>0){
                            //补发抵扣货款
                            \app\common\Business::addmoney($aid,$order['bid'],$add_dec_money,'补发'.t('余额').'抵扣部分货款，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
                        }
                    }
                }
                //店铺加销量
                Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$order['totalnum'])->update();
            }
        }
        elseif($type=='car_hailing'){
        }
        elseif($type=='water_happyti'){
            if(getcustom('water_happy_ti',$order['aid']) && $order['bid']!=0){//入驻商家的货款

                $order = Db::name('water_happyti_order')->where('aid',$order['aid'])->where('id',$order['id'])->find();

                $totalcommission = 0;
                if($order['parent1'] && $order['parent1commission'] > 0){
                    $totalcommission += $order['parent1commission'];
                }
                if($order['parent2'] && $order['parent2commission'] > 0){
                    $totalcommission += $order['parent2commission'];
                }
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $bset = getBusinessSysset($aid);
                //$water_set = Db::name('water_happyti_set')->where('aid',$aid)->where('bid',$order['bid'])->find();
                if($bset['commission_kouchu'] == 0){ //不扣除佣金
                    $totalcommission = 0;
                }

                //打水订单平台抽成比例
                $water_happyti_platform_rate = 0;
                if($binfo['water_happyti_platform_rate_type'] == 1){
                    //如果是商户自己设置
                    $water_happyti_platform_rate = $binfo['water_happyti_platform_rate'];
                }else{
                    //跟随系统
                    $water_happyti_platform_rate = $bset['water_happyti_platform_rate'];
                }

                $scoredkmoney = 0;
                if($bset['scoredk_kouchu'] == 0){
                    $scoredkmoney = 0;
                }elseif($bset['scoredk_kouchu'] == 1){ //扣除积分抵扣
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                }elseif($bset['scoredk_kouchu'] == 2){ //到商户余额
                    $businessDkMoney = $order['scoredk_money'];
                }elseif($bset['scoredk_kouchu'] == 3){ //到商户积分
                    $scoredkmoney = $order['scoredk_money'] ?? 0;
                    $businessDkScore = $order['scoredkscore'];
                }
                if(!is_null($order['business_total_money'])) {
                    $leveldkmoney = $order['leveldk_money'] ?? 0;
                    if($bset['leveldk_kouchu'] == 0){ //扣除会员抵扣
                        $leveldkmoney = 0;
                    }
                    $totalmoney = $order['business_total_money'] - $totalcommission - $leveldkmoney - $scoredkmoney;
                    $platformMoney = $order['totalprice']-$totalmoney - $order['refund_money'];
                } else {
                    /*********全部走的商品独立费率，这里的代码执行不到**********/
                    $leveldkmoney = $order['leveldk_money'] ?? 0;
                    if($bset['leveldk_kouchu'] == 0){ //商家返款扣除会员折扣
                        $leveldkmoney = 0;
                    }
                    $totalmoney = $order['product_price'] - $order['coupon_money'] - $order['scoredk_money'] - $totalcommission - $leveldkmoney - $order['refund_money'];
                    if($totalmoney > 0){
                        $platformMoney = $totalmoney * $water_happyti_platform_rate * 0.01;
                        $totalmoney = $totalmoney - $platformMoney;
                    }
                }

                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                if(!$isbusinesspay){
                    if($totalmoney < 0){
                        $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                        if($bmoney + $totalmoney < 0){
                            return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                        }
                    }
                    \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，打水订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                }else{
                    //商家推荐分成
                    if($totalmoney > 0){
                        \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                    }
                }
            }
        }  
        elseif($type == 'gold_bean_shop') {
            if(getcustom('gold_bean_shop')){
                //门店分成
                if($order['mdid'] && $commission_mid) {
                    $orderGoods = Db::name($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                    foreach ($orderGoods as $og) {
                        if($og['mendian_iscommission'] == 0 && $og['mendian_commission'] > 0 && $og['mendian_score'] > 0){
                            if($og['mendian_commission'] > 0) {
                                \app\common\Member::addcommission($aid, $commission_mid, $order['mid'], $og['mendian_commission'], '门店核销：'.$order['ordernum']);
                            }
                            if($og['mendian_score'] > 0) {
                                \app\common\Member::addscore($aid, $commission_mid, $og['mendian_score'],'门店核销：'.$order['ordernum']);
                            }
                            Db::name($type.'_order_goods')->where('id',$og['id'])->update(['mendian_iscommission' => 1]);
                        }
                    }
                }
                if($order['bid']!=0){//入驻商家的货款

                    $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                    $bset = getBusinessSysset($aid);
                    if(getcustom('business_agent',$aid)){
                        $lirun_cost_price = 0;
                        if($order['cost_price']>0){
                            $lirun_cost_price = $order['cost_price']*$order['num'];
                        }
                        $business_lirun = $order['totalprice'] - $order['refund_money'] - $lirun_cost_price;
                    }

                    if(!is_null($order['business_total_money'])) {
                        $totalmoney = $order['business_total_money'];
                        $platformMoney = $order['totalprice']-$totalmoney - $order['refund_money'];
                    } else {
                        $totalmoney = $order['totalmoney'] - $order['freight_price'];
                        if($totalmoney > 0){
                            if(getcustom('business_deduct_cost',$aid)){
                                //获取商品成
                                $orderGoods = Db::name($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                $all_cost_price = 0;
                                if($orderGoods){
                                    foreach ($orderGoods as $og) {
                                        if(!empty($og['cost_price']) && $og['cost_price']>0){
                                            if($og['cost_price']<=$og['sell_price']){
                                                $all_cost_price += $og['cost_price'];
                                            }else{
                                                $all_cost_price += $og['sell_price'];
                                            }
                                        }
                                    }
                                }

                                if($binfo && $binfo['deduct_cost'] == 1){
                                    //扣除成本
                                    $platformMoney = ($totalmoney-$all_cost_price)*$binfo['feepercent']/100;
                                }else{
                                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
                                }

                            }else{
                                $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;

                            }
                            if(getcustom('business_fee_type',$aid)){
                                if($bset['business_fee_type'] == 0){
                                    $platformMoney = $order['totalprice'] * $binfo['feepercent'] * 0.01;
                                }if($bset['business_fee_type'] == 1){
                                    $platformMoney = ($order['totalprice']-$order['freight_price']) * $binfo['feepercent'] * 0.01;
                                }elseif($bset['business_fee_type'] == 2){
                                    //获取商品成
                                    $orderGoods = Db::name($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                    $total_cost_price = 0;
                                    if($orderGoods){
                                        foreach ($orderGoods as $og) {
                                            if(!empty($og['cost_price']) && $og['cost_price']>0){
                                                $total_cost_price += $og['cost_price']*$og['num'];
                                            }
                                        }
                                    }
                                    $platformMoney = $total_cost_price * $binfo['feepercent'] * 0.01;
                                }
                            }
                            $totalmoney = $totalmoney - $platformMoney + $order['freight_price'];

                        }
                    }

                    if($order['paytypeid']==4){
                        $totalmoney = $totalmoney - $order['totalprice'];
                    }
                    if(!$isbusinesspay){
                        if($totalmoney < 0){
                            $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                            if($bmoney + $totalmoney < 0){
                                return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                            }
                        }
                        \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'货款，'.t('金豆').'兑换订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                    }else{
                        //商家推荐分成
                        if(getcustom('business_agent',$aid)){
                            \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                        }else{
                            if($totalmoney > 0){
                                \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                            }
                        }
                    }
                    $bset = getBusinessSysset($aid);
                    if($bset['business_selfscore'] == 1){
                        $totalscore = Db::name('gold_bean_shop_order_goods')->where('orderid',$order['id'])->sum('totalscore');
                        if($totalscore > 0 && $order['totalscore'] == 0){
                            \app\common\Business::addscore($aid,$order['bid'],$totalscore,'用户兑换商品，订单号：'.$order['ordernum'],1);
                        }
                    }
                    //店铺加销量
                    $totalnum = Db::name('gold_bean_shop_order_goods')->where('orderid',$order['id'])->sum('num');
                    Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->inc('sales',$totalnum)->update();
                }
            }
        }elseif($type=='huodong_baoming'){
            if($order['bid'] && $order['bid'] > 0) {//入驻商家的货款

                $totalcommission = 0;
                if($order['parent1'] && $order['parent1commission'] > 0){
                    $totalcommission += $order['parent1commission'];
                }
                if($order['parent2'] && $order['parent2commission'] > 0){
                    $totalcommission += $order['parent2commission'];
                }
                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
                $bset = getBusinessSysset($aid);
                if($bset['commission_kouchu'] == 0){ //不扣除佣金
                    $totalcommission = 0;
                }

                $leveldkmoney = $order['leveldk_money'] ?? 0;
                if($bset['leveldk_kouchu'] == 0){ //扣除会员折扣
                    $leveldkmoney = 0;
                }

                $totalmoney = $order['product_price'] - $order['coupon_money'] - $totalcommission - $leveldkmoney;
                if($totalmoney > 0){
                    $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01 ;
                    $totalmoney = $totalmoney - $platformMoney + $order['freight_price'];
                }
                if($order['paytypeid']==4){
                    $totalmoney = $totalmoney - $order['totalprice'];
                }
                if (!$isbusinesspay) {
                    if ($totalmoney < 0) {
                        $bmoney = Db::name('business')->where('id', $order['bid'])->where('aid', $aid)->value('money');
                        if ($bmoney + $totalmoney < 0) {
                            return ['status' => 0, 'msg' => '操作失败,商家余额不足'];
                        }
                    }
                    //商家货款
                    \app\common\Business::addmoney($aid, $order['bid'], $totalmoney, '活动报名，订单号：' . $order['ordernum'], true, 'huodong_baoming', $order['ordernum'], ['platformMoney' => $platformMoney]);
                } else {
                    //商家推荐分成
                    if(getcustom('business_agent',$aid)){
                        \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
                    }else{
                        if($totalmoney > 0){
                            \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                        }
                    }
                }
            }
        }

        $set = getAdminSet($aid);
        //确认收货奖励 collect_way=1 表示前端点击确认收货 用于区分定时任务和后台确认收货
        if(isset($order['collect_way']) && $order['collect_way'] == 1){
            self::orderCollectReward($order,$type);
        }
        if($set['fxjiesuantime_delaydays'] == '0'){ //确认收货后发佣金 0天结算
            self::giveCommission($order,$type);
        }
        \app\model\Payorder::afterusecoupon($order['id'],$type,2,$order['ordernum']);

        //会员抵扣积分兑换到余额
        if(getcustom('business_score_jiesuan',$aid) && $order['bid']>0){
            if($businessDkMoney>0){
                \app\common\Business::addmoney($aid,$order['bid'],$businessDkMoney,t('积分').'抵扣转'.t('余额').'，订单号：'.$order['ordernum'],false,$type,$order['ordernum']);
            }
            if($businessDkScore>0){
                \app\common\Business::addscore($aid,$order['bid'],$businessDkScore,t('积分').'抵扣到商户'.t('积分').'，订单号：'.$order['ordernum']);
            }
        }
        if(getcustom('pay_qilinshuzi',$aid)){
            if($type == 'shop') {
                //确认收货后分账
                $payorder = Db::name('payorder')->where('orderid', $order['id'])->where('mid', $order['mid'])->where('status', 1)->where('type', $type)->find();
                //查询流水号
                $payorder['ordernum'] = Db::name('pay_transaction')->where('payorderid',$payorder['id'])->value('transaction_num');
                \app\custom\QilinshuziPay::orderFenzhang($payorder);
            }
        }
        if(getcustom('yx_xiaofei_cashback',$aid)){
            //消费返现，复制购物返现魔改的
            \app\custom\yingxiao\XiaofeiCashbackCustom::cacl_order($aid,$order['id'],$type);
        }
        //多商户等级 张传军260901：确认收货后按配置执行升级统计/每单奖励/满单关店（仅商城订单）
        if(getcustom('business_level')){
            if($type == 'shop'){
                \app\custom\BusinessLevel::deal($order, \app\custom\BusinessLevel::EVENT_COLLECT);
            }
        }
        //好运三连 确认收货增加选号机会
        if(in_array($type,['shop','maidan']) && getcustom('yx_lucky_three',$aid)){
            self::luckyThreeChance($order,$type);
        }
        return ['status'=>1,'msg'=>'操作成功'];
    }

    //结算入驻商家的货款
    public static function kechengBusinessJiesuan($aid,$type,$order,$isbusinesspay,$params=[]){
        $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
        $totalcommission = 0;
        //if($order['iscommission']){
        if($order['parent1'] && $order['parent1commission'] > 0){
            $totalcommission += $order['parent1commission'];
        }
        if($order['parent2'] && $order['parent2commission'] > 0){
            $totalcommission += $order['parent2commission'];
        }
        //}
        $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();
        $bset = getBusinessSysset($aid);
        if($bset['commission_kouchu'] == 0){ //不扣除佣金
            $totalcommission = 0;
        }

        //微信小程序虚拟支付，需要扣除服务费
        if($order['paytypeid']==6){
            $appinfo = \app\common\System::appinfo($aid,'wx');
            if($appinfo && $appinfo['virtual_businessfee'] == 1){
                //虚拟支付技术服务费
                $platform_fee_fen = $params['platform_fee_fen']??0;
                $platform_fee = $platform_fee_fen/100;
                //公众号、视频号平台的cps服务费
                $cps_fee_fen = $params['cps_fee_fen']??0;
                $cps_fee = $cps_fee_fen/100;
                //虚拟支付 货款结算服务费
                $virtual_jisanfee = $platform_fee + $cps_fee;
                $virtual_jisanfee = round($virtual_jisanfee,2);
                Db::name('kecheng_order')->where('id',$order['id'])->update(['virtual_jisanfee'=>$virtual_jisanfee]);
                $totalmoney = $order['totalprice'] - $virtual_jisanfee - $totalcommission;
            }else{
                $totalmoney = $order['totalprice'] - $totalcommission;
            }
        }else{
            $totalmoney = $order['totalprice'] - $totalcommission;
        }
        if($totalmoney > 0){
            $platformMoney = $totalmoney * $binfo['feepercent'] * 0.01;
            $totalmoney = $totalmoney - $platformMoney;
        }
        if(!$isbusinesspay){
            if($totalmoney < 0){
                $bmoney = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->value('money');
                if($bmoney + $totalmoney < 0){
                    return ['status'=>0,'msg'=>'操作失败，商家余额不足 L:'.__LINE__];
                }
            }
            \app\common\Business::addmoney($aid,$order['bid'],$totalmoney,'课程订单号：'.$order['ordernum'],true,$type,$order['ordernum'],['platformMoney'=>$platformMoney]);
        }else{
            //商家推荐分成
            if(getcustom('business_agent',$aid)){
                \app\common\Business::addparentcommission2($aid,$order['bid'],$totalmoney,$platformMoney);
            }else{
                if($totalmoney > 0){
                    \app\common\Business::addparentcommission($aid,$order['bid'],$totalmoney);
                }
            }
        }
        return ['status'=>1];
    }

    //结算佣金 设置了延时结算时每小时执行
    public static function jiesuanCommission($aid,$admin_set=[]){
        //分销结算时间 fxjiesuantime,0确认收货后,1付款后；延迟几天fxjiesuantime_delaydays
        if(getcustom('fxjiesuantime_perweek',$aid)) return;
        if(empty($admin_set))
            $admin_set = getAdminSet($aid);
        if(empty($admin_set))
            return;
        $where = [];
        $where[] = ['aid', '=', $aid];
        $where[] = ['status', '=', 0];
        $module = ['shop','seckill','scoreshop','collage','lucky_collage','kecheng','tuangou','fishpond','hotel','zhiyoubao','huodong_baoming','photo'];
        if(getcustom('maidan_collect_time')){
            $module[] = 'maidan';
        }
        $where[] = ['type', 'in', $module];
        $dtime = time();
        if($admin_set['fxjiesuantime_delaydays'] > 0){
            $delaytime = floatval($admin_set['fxjiesuantime_delaydays']) * 86400;
            $dtime -= $delaytime;
            $where[] = ['createtime', '<', $dtime];
//            $where[] = ['createtime', '>', $dtime-300*86400];//部分客户很长时间未收货，改为300天
        }else{
            $where[] = ['createtime', '<', time()];
        }
        $recordList = Db::name('member_commission_record')->where($where)->select()->toArray();
        foreach($recordList as $k=>$record){
            $order = Db::name($record['type'].'_order')->where('id',$record['orderid'])->find();
            if(!$order || $order['status'] == 4 || ($record['type'] === 'photo' && $order['status'] == 5)){
                Db::name('member_commission_record')->where('id',$record['id'])->update(['status'=>2]);
                continue;
            }
            $status = $order['status'];
            $payTime = $record['type'] === 'photo' ? intval($order['trigger_time']) : intval($order['paytime']);
            if($record['type'] == 'kecheng' && $status == 1) $status = 3;
            if($record['type'] == 'hotel' && $status == 1) $status = 0; //已支付未确认
            if($record['type'] == 'hotel' && $status == 4) $status = 3; //已离店  0未支付;1已支付;2已确认 ,3已到店 4已离店 -1已关闭
            if(getcustom('maidan_collect_time')){
                if($record['type'] == 'maidan' && $status == 1 && $order['collect_status'] ==1) $status = 3; //买单
            }
            if(($admin_set['fxjiesuantime'] == 0 && $status==3 && $payTime < $dtime) || ($admin_set['fxjiesuantime'] == 1 && in_array($status,[1,2,3]) && $payTime < $dtime)){
                self::giveCommission($order,$record['type']);
            }
        }
    }

    //佣金微信分账
    public static function wxfz_jiesuanCommission($aid,$admin_set=[]){
        //分销结算时间 fxjiesuantime,0确认收货后,1付款后；延迟几天fxjiesuantime_delaydays
        if(getcustom('commission_fenzhang_wxpay',$aid)) {
            if(empty($admin_set))
                $admin_set = getAdminSet($aid);
            if(empty($admin_set))
                return;
            $where = [];
            $where[] = ['aid', '=', $aid];
            $where[] = ['status', '=', 0];
            $where[] = ['type', 'in', ['shop','seckill','scoreshop','collage','lucky_collage','kecheng','tuangou','fishpond','hotel','zhiyoubao','huodong_baoming']];
            $dtime = time();
            if($admin_set['fxjiesuantime_delaydays'] > 0){
                $delaytime = floatval($admin_set['fxjiesuantime_delaydays']) * 86400;
                $dtime -= $delaytime;
                $where[] = ['createtime', '<', $dtime];
//            $where[] = ['createtime', '>', $dtime-300*86400];//部分客户很长时间未收货，改为300天
            }else{
                $where[] = ['createtime', '<', time()];
            }
            $recordList = Db::name('member_commission_record_wxfz')->where($where)->select()->toArray();
            foreach($recordList as $k=>$record){
                $order = Db::name($record['type'].'_order')->where('id',$record['orderid'])->find();
                if(!$order || $order['status'] == 4){
                    Db::name('member_commission_record_wxfz')->where('id',$record['id'])->update(['status'=>2]);
                    continue;
                }
                $status = $order['status'];
                if($record['type'] == 'kecheng' && $status == 1) $status = 3;
                if($record['type'] == 'hotel' && $status == 1) $status = 0; //已支付未确认
                if($record['type'] == 'hotel' && $status == 4) $status = 3; //已离店  0未支付;1已支付;2已确认 ,3已到店 4已离店 -1已关闭
                if(($admin_set['fxjiesuantime'] == 0 && $status==3 && $order['paytime'] < $dtime) || ($admin_set['fxjiesuantime'] == 1 && in_array($status,[1,2,3]) && $order['paytime'] < $dtime)){
                    self::giveCommission_wxfz($order,$record['type']);
                }
            }
        }

    }

    //佣金分账
    public static function giveCommission_wxfz($order,$type='shop')
    {
        $fenhong_money_weishu = getcustom('fenhong_money_weishu',$order['aid']);
        if(getcustom('commission_fenzhang_wxpay',$order['aid'])) {
            $aid = $order['aid'];
            $mid = $order['mid'];

            $wxpaylog = Db::name('wxpay_log')->where('aid',$aid)->where('mid',$mid)->where('tablename',$type)->where('ordernum','=',$order['ordernum'])->find();

            if ($type == 'shop') {
                $commission_record_list = Db::name('member_commission_record_wxfz')->where('aid', $aid)->where('type', 'shop')->where('orderid', $order['id'])->where('status', 0)->select()->toArray();
                if($commission_record_list){
                    foreach ($commission_record_list as $commission_record) {

                        if(!$wxpaylog){
                            \think\facade\Log::write(__FILE__.__LINE__);
                            \think\facade\Log::write(Db::name('wxpay_log')->getLastSql());
                            \think\facade\Log::write($wxpaylog);
                            $msg = '未找到微信支付记录，无法分账';
                            Db::name('member_commission_record_wxfz')->where('aid', $aid)->where('id',$commission_record['id'])->update(['status'=>2,'fz_errmsg'=>$msg]);
                            continue;
                        }

                        if($order['paytypeid'] != 2){
                            //微信支付
                            $msg = '订单未使用微信支付，无法分账';
                            Db::name('member_commission_record_wxfz')->where('aid', $aid)->where('id',$commission_record['id'])->update(['status'=>2,'fz_errmsg'=>$msg]);
                            continue;
                        }

                        $commission_weishu = 2;
                        if($fenhong_money_weishu){
                            $commission_weishu = getAdminSet($aid,'fenhong_money_weishu');
                        }

                        //$commission = dd_money_format($commission_record['commission'],$commission_weishu);
                        $commission = bcmul($commission_record['commission'],1,2);

                        if ($commission > 0) {

                            $receivers = [];
                            $addreceivers = [];
                            $member = Db::name('member')->where('aid',$aid)->where('id',$commission_record['mid'])->find();
                            $openid = $wxpaylog['platform']=='mp'?$member['mpopenid']:$member['wxopenid'];
                            if(empty($openid)){
                                $msg = '接收用户未授权登录，无openid';
                                Db::name('member_commission_record_wxfz')->where('aid', $aid)->where('id',$commission_record['id'])->update(['status'=>2,'fz_errmsg'=>$msg]);
                                continue;
                            }
                            $sub_appid = '';
                            $sub_mchid = $wxpaylog['sub_mchid'];
                            $appinfo = \app\common\System::appinfo($wxpaylog['aid'],$wxpaylog['platform']);
                            if($appinfo['wxpay_type']==1){//服务商模式
                                $sub_mchid = $appinfo['wxpay_sub_mchid'];
                                $dbwxpayset = getSysset('wxpayset');
                            }else{
                                $dbwxpayset = [
                                    'appid'          => $appinfo['appid'],
                                    'mchid'          => $appinfo['wxpay_mchid'],
                                    'mchkey'         => $appinfo['wxpay_mchkey'],
                                    'apiclient_cert' => $appinfo['wxpay_apiclient_cert'],
                                    'apiclient_key'  => $appinfo['wxpay_apiclient_key'],
                                ];
                            }

                            //分账金额
                            $amount = intval(bcmul($commission,100));

                            if($wxpaylog['bid'] > 0) {
                                $bset = getBusinessSysset($wxpaylog['aid']);
                                if ($bset['wxfw_status'] == 1) {
                                    $dbwxpayset = [
                                        'mchname'        => $bset['wxfw_mchname'],
                                        'appid'          => $bset['wxfw_appid'],
                                        'mchid'          => $bset['wxfw_mchid'],
                                        'mchkey'         => $bset['wxfw_mchkey'],
                                        'apiclient_cert' => $bset['wxfw_apiclient_cert'],
                                        'apiclient_key'  => $bset['wxfw_apiclient_key'],
                                    ];
                                    $sub_appid = $appinfo['appid'];
                                    $receivers[] = ['type'=>'PERSONAL_SUB_OPENID','account'=>$openid,'amount'=>$amount,'description'=>$sub_mchid.t('佣金',$aid).'分账'];
                                    $addreceivers[] = ['type'=>'PERSONAL_SUB_OPENID','account'=>$openid,'relation_type'=>'USER'];
                                }elseif($bset['wxfw_status'] == 2){
                                    $dbwxpayset = getSysset('wxpayset');
                                    $sub_appid = $appinfo['appid'];
                                    $receivers[] = ['type'=>'PERSONAL_SUB_OPENID','account'=>$openid,'amount'=>$amount,'description'=>$sub_mchid.t('佣金',$aid).'分账'];
                                    $addreceivers[] = ['type'=>'PERSONAL_SUB_OPENID','account'=>$openid,'relation_type'=>'USER'];
                                }
                                else{
                                    $receivers[] = ['type'=>'PERSONAL_OPENID','account'=>$openid,'amount'=>$amount,'description'=>$sub_mchid.t('佣金',$aid).'分账'];
                                    $addreceivers[] = ['type'=>'PERSONAL_OPENID','account'=>$openid,'relation_type'=>'USER'];
                                }
                            }else{
                                if($appinfo['wxpay_type']==1){//服务商模式
                                    $sub_appid = $appinfo['appid'];
                                    $receivers[] = ['type'=>'PERSONAL_SUB_OPENID','account'=>$openid,'amount'=>$amount,'description'=>$sub_mchid.t('佣金',$aid).'分账'];
                                    $addreceivers[] = ['type'=>'PERSONAL_SUB_OPENID','account'=>$openid,'relation_type'=>'USER'];
                                }else{
                                    $receivers[] = ['type'=>'PERSONAL_OPENID','account'=>$openid,'amount'=>$amount,'description'=>$sub_mchid.t('佣金',$aid).'分账'];
                                    $addreceivers[] = ['type'=>'PERSONAL_OPENID','account'=>$openid,'relation_type'=>'USER'];
                                }
                            }

                            $rs = self::profitsharing($wxpaylog,$receivers,$addreceivers,$sub_mchid,$dbwxpayset,$wxpaylog['transaction_id'],$sub_appid,0,$commission_record,$openid);

                            if($rs['status'] == 0){
                                \think\facade\Log::write(__FILE__.__LINE__.__FUNCTION__);
                                \think\facade\Log::write('分账结果');
                                \think\facade\Log::write($rs);
                                Db::name('member_commission_record_wxfz')->where('aid', $aid)->where('id',$commission_record['id'])->update(['status'=>2,'fz_errmsg'=>$rs['msg'], 'endtime' => time()]);
                                return ['status'=>0,'msg'=>$rs['msg']];
                            }else{

                                Db::name('member_commission_record_wxfz')->where('aid', $aid)->where('id',$commission_record['id'])->update(['status'=>1,'fz_errmsg'=>$rs['msg'],'fz_ordernum'=>$rs['ordernum'], 'endtime' => time()]);

                                Db::name('shop_order_goods')->where('aid', $aid)->where('id', $commission_record['ogid'])->update(['iscommission' => 1]);
                                return ['status'=>1,'msg'=>$rs['msg']];
                            }
                        }else{
                            Db::name('member_commission_record_wxfz')->where('aid', $aid)->where('id',$commission_record['id'])->update(['status'=>3, 'endtime' => time()]);

                            Db::name('shop_order_goods')->where('aid', $aid)->where('id', $commission_record['ogid'])->update(['iscommission' => 1]);
                        }
                    }
                }
            }
        }
    }

    //分账 https://pay.weixin.qq.com/doc/v2/merchant/4011983158
    public static function profitsharing($wxpaylog,$receivers,$addreceivers,$sub_mchid,$dbwxpayset,$transaction_id,$sub_appid,$times=0,$commission_record,$openid=''){

        if(getcustom('commission_fenzhang_wxpay',$wxpaylog['aid'])) {
            $mchkey = $dbwxpayset['mchkey'];
            $sslcert = ROOT_PATH.str_replace(PRE_URL.'/','',$dbwxpayset['apiclient_cert']);
            $sslkey = ROOT_PATH.str_replace(PRE_URL.'/','',$dbwxpayset['apiclient_key']);

            $pars = array();
            $pars['mch_id'] = $dbwxpayset['mchid'];
            if($sub_mchid)$pars['sub_mch_id'] = $sub_mchid;
            $pars['appid'] = $dbwxpayset['appid'];
            $pars['nonce_str'] = random(32);
            $pars['transaction_id'] = $transaction_id;
            $pars['out_order_no'] = 'P'.date('YmdHis').rand(1000,9999);
            $pars['receivers'] = jsonEncode($receivers);
            if($sub_appid){
                $pars['sub_appid'] = $sub_appid;
            }

            ksort($pars, SORT_STRING);
            $string1 = '';
            foreach ($pars as $k => $v) {
                $string1 .= "{$k}={$v}&";
            }
            $string1 .= "key=" . $mchkey;
            //$pars['sign'] = strtoupper(md5($string1));
            $pars['sign'] = strtoupper(hash_hmac("sha256",$string1 ,$mchkey));
            $xml = array2xml($pars);
            Log::write(__FILE__.__LINE__.__FUNCTION__);
            Log::write($pars);
            Log::write($xml);
            //Log::write($sslcert);
            $ogid = $commission_record['ogid'] ?? 0;
            $exist = Db::name('wxpay_fzlog')->where('transaction_id',$wxpaylog['transaction_id'])->where('mid',$commission_record['mid'])->where('receiversjson',$pars['receivers'])->where('ogid',$ogid)->find();
            if(!$exist){
                $insert = [
                    'aid'=>$wxpaylog['aid'],
                    'bid'=>$wxpaylog['bid'],
                    'mid'=>$commission_record['mid'],
                    'logid'=>$wxpaylog['id'],
                    'openid'=>$openid,
                    'tablename'=>$wxpaylog['tablename'],
                    'ordernum'=>$wxpaylog['ordernum'],
                    'mch_id'=>$wxpaylog['mch_id'],
                    'sub_mchid'=>$wxpaylog['sub_mchid'],
                    'transaction_id'=>$wxpaylog['transaction_id'],
                    'out_order_no'=>$pars['out_order_no'],
                    'receiversjson'=>$pars['receivers'],
                    'createtime'=>time(),
                    'fz_ordernum'=>$pars['out_order_no'],
                    'platform'=>$wxpaylog['platform'],
                    'record_wxfz_id'=>$commission_record['id'],
                    'ogid'=>$ogid,
                ];
                $fzlogid = Db::name('wxpay_fzlog')->insertGetId($insert);
            }else{
                Db::name('wxpay_fzlog')->where('transaction_id',$wxpaylog['transaction_id'])->where('id',$exist['id'])
                    ->update(['out_order_no'=>$pars['out_order_no'],'fz_ordernum'=>$pars['out_order_no'],'createtime'=>time()]);
                $fzlogid = $exist['id'];
            }

            $ch = curl_init ();
            curl_setopt ( $ch, CURLOPT_URL, "https://api.mch.weixin.qq.com/secapi/pay/multiprofitsharing" );
            curl_setopt ( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
            curl_setopt ( $ch, CURLOPT_SSL_VERIFYPEER, FALSE );
            curl_setopt ( $ch, CURLOPT_SSL_VERIFYHOST, FALSE );
            curl_setopt ( $ch, CURLOPT_SSLCERT,$sslcert);
            curl_setopt ( $ch, CURLOPT_SSLKEY,$sslkey);
            curl_setopt ( $ch, CURLOPT_FOLLOWLOCATION, 1 );
            curl_setopt ( $ch, CURLOPT_AUTOREFERER, 1 );
            curl_setopt ( $ch, CURLOPT_POSTFIELDS, $xml );
            curl_setopt ( $ch, CURLOPT_RETURNTRANSFER, true );

            $info = curl_exec ( $ch );
            if ($info === false) {
                $error = curl_error($ch);
                Log::write("cURL Error: " . $error);
            }
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            Log::write("HTTP Status: $httpCode");
            curl_close ( $ch );

            $resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
            Log::write(__FILE__.__LINE__.__FUNCTION__);
            Log::write('分账请求返回');
            Log::write($wxpaylog['ordernum']);
            Log::write($resp);

            if ($resp === false) {
                Log::write("XML解析失败，原始响应: " . $info);
            }

            if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
                Db::name('wxpay_fzlog')->where('transaction_id',$wxpaylog['transaction_id'])->where('id',$fzlogid)
                    ->update(['isfenzhang'=>1,'fz_errmsg'=>'']);
                return ['status'=>1,'msg'=>'分账成功','resp'=>$resp,'ordernum'=>$pars['out_order_no'],'fzlogid'=>$fzlogid];
            }else{
                //Log::write('profitsharing');
                //Log::write($resp);
                if($times == 0 && ($resp['err_code'] == 'PARAM_ERROR' || $resp['err_code'] == 'RECEIVER_INVALID' || $resp['err_code_des'] == '服务商和分账方无受理关系')){
                    //if($times == 0 && $resp['err_code'] == 'RECEIVER_INVALID'){
                    foreach($addreceivers as $addreceiver){
                        $pars = array();
                        $pars['mch_id'] = $dbwxpayset['mchid'];
                        if($sub_mchid) $pars['sub_mch_id'] = $sub_mchid;
                        $pars['appid'] = $dbwxpayset['appid'];
                        $pars['nonce_str'] = random(32);
                        $pars['receiver'] = jsonEncode($addreceiver);
                        if($sub_appid){
                            $pars['sub_appid'] = $sub_appid;
                        }
                        //$pars['sign_type'] = 'MD5';
                        ksort($pars, SORT_STRING);
                        $string1 = '';
                        foreach ($pars as $k => $v) {
                            $string1 .= "{$k}={$v}&";
                        }
                        $string1 .= "key=" . $mchkey;
                        //$pars['sign'] = strtoupper(md5($string1));
                        $pars['sign'] = strtoupper(hash_hmac("sha256",$string1 ,$mchkey));
                        $xml = array2xml($pars);
                        $ch = curl_init ();
                        curl_setopt ( $ch, CURLOPT_URL, "https://api.mch.weixin.qq.com/secapi/pay/profitsharingaddreceiver" );
                        curl_setopt ( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
                        curl_setopt ( $ch, CURLOPT_SSL_VERIFYPEER, FALSE );
                        curl_setopt ( $ch, CURLOPT_SSL_VERIFYHOST, FALSE );
                        curl_setopt ( $ch, CURLOPT_SSLCERT,$sslcert);
                        curl_setopt ( $ch, CURLOPT_SSLKEY,$sslkey);
                        curl_setopt ( $ch, CURLOPT_FOLLOWLOCATION, 1 );
                        curl_setopt ( $ch, CURLOPT_AUTOREFERER, 1 );
                        curl_setopt ( $ch, CURLOPT_POSTFIELDS, $xml );
                        curl_setopt ( $ch, CURLOPT_RETURNTRANSFER, true );
                        $info = curl_exec ( $ch );
                        curl_close ( $ch );
                        Log::write('profitsharingaddreceiver');
                        Log::write($info);
                        sleep(2);
                    }
                    return self::profitsharing($wxpaylog,$receivers,$addreceivers,$sub_mchid,$dbwxpayset,$transaction_id,$sub_appid,1,$commission_record,$openid);
                }
                $msg = '未知错误';
                if ($resp['return_code'] == 'FAIL') {
                    $msg = $resp['return_msg'];
                }
                if ($resp['result_code'] == 'FAIL') {
                    $msg = $resp['err_code_des'];
                }

                Db::name('wxpay_fzlog')->where('transaction_id',$wxpaylog['transaction_id'])->where('id',$fzlogid)
                    ->update(['isfenzhang'=>2,'fz_errmsg'=>$msg]);
                return ['status'=>0,'msg'=>$msg,'resp'=>$resp,'fzlogid'=>$fzlogid];
            }
        }
    }

    //完成分账
    public function profitsharingfinish($aid,$transaction_id,$log,$record_wxfz=[]){
        if(getcustom('commission_fenzhang_wxpay',$aid)) {
            $appinfo = \app\common\System::appinfo($aid,$log['platform']);
            $sub_mchid = $log['sub_mchid'];
            if(!$log['sub_mchid'] && $appinfo['wxpay_type']==1) $sub_mchid = $appinfo['wxpay_sub_mchid'];
            if($log['paysetjson']){
                $dbwxpayset = json_decode($log['paysetjson'],true);
            }else{
                if($appinfo['wxpay_type']==1){//服务商模式
                    $dbwxpayset = getSysset('wxpayset');
                }else{
                    $dbwxpayset = [
                        'appid'          => $appinfo['appid'],
                        'mchid'          => $appinfo['wxpay_mchid'],
                        'mchkey'         => $appinfo['wxpay_mchkey'],
                        'apiclient_cert' => $appinfo['wxpay_apiclient_cert'],
                        'apiclient_key'  => $appinfo['wxpay_apiclient_key'],
                    ];
                }
                if($log['bid'] > 0) {
                    $bset = getBusinessSysset($log['aid']);
                    if ($bset['wxfw_status'] == 1) {
                        $dbwxpayset = [
                            'mchname'        => $bset['wxfw_mchname'],
                            'appid'          => $bset['wxfw_appid'],
                            'mchid'          => $bset['wxfw_mchid'],
                            'mchkey'         => $bset['wxfw_mchkey'],
                            'apiclient_cert' => $bset['wxfw_apiclient_cert'],
                            'apiclient_key'  => $bset['wxfw_apiclient_key'],
                        ];
                        $sub_appid = $appinfo['appid'];
                    }elseif($bset['wxfw_status'] == 2){
                        $dbwxpayset = getSysset('wxpayset');
                        $sub_appid = $appinfo['appid'];
                    }
                }
            }

            $mchkey = $dbwxpayset['mchkey'];
            $sslcert = ROOT_PATH.str_replace(PRE_URL.'/','',$dbwxpayset['apiclient_cert']);
            $sslkey = ROOT_PATH.str_replace(PRE_URL.'/','',$dbwxpayset['apiclient_key']);

            $pars = [];
            $pars['mch_id'] = $dbwxpayset['mchid'];
            if($sub_mchid) $pars['sub_mch_id'] = $sub_mchid;
            $pars['appid'] = $dbwxpayset['appid'];
            $pars['nonce_str'] = random(32);
            $pars['transaction_id'] = $transaction_id;
            $pars['out_order_no'] = 'P'.date('YmdHis').rand(1000,9999);
            $pars['description'] = '分账已完成';
            //$pars['sign_type'] = 'MD5';
            ksort($pars, SORT_STRING);
            $string1 = '';
            foreach ($pars as $k => $v) {
                $string1 .= "{$k}={$v}&";
            }
            $string1 .= "key=" . $mchkey;
            $pars['sign'] = strtoupper(hash_hmac("sha256",$string1 ,$mchkey));
            Log::write(__FILE__.__LINE__.__FUNCTION__);
            Log::write('完成分账');
            Log::write($pars);
            $dat = array2xml($pars);
            $client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
            $response = $client->request('POST',"https://api.mch.weixin.qq.com/secapi/pay/profitsharingfinish",
                ['body'=>$dat,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
            $info = $response->getBody()->getContents();

            $resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
            Log::write($resp);
            if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
                Db::name('wxpay_fzlog')->where('transaction_id',$transaction_id)->update(['isfinish'=>1]);
                Db::name('member_commission_record_wxfz')->where('id',$record_wxfz['id'])->update(['isfinish'=>1]);
                return ['status'=>1,'msg'=>'ok'];
            }else{
                $msg = '未知错误';
                if ($resp['return_code'] == 'FAIL') {
                    $msg = $resp['return_msg'];
                }
                if ($resp['result_code'] == 'FAIL') {
                    $msg = $resp['err_code_des'];
                }
                Db::name('wxpay_fzlog')->where('transaction_id',$transaction_id)->inc('finish_error_times',1)->update(['finish_error_time'=>time()]);
                Db::name('member_commission_record_wxfz')->where('id',$record_wxfz['id'])->inc('finish_error_times',1)->update(['finish_error_time'=>time()]);
                Log::write($resp,'error');
                return ['status'=>0,'msg'=>$msg,'resp'=>$resp];
            }
        }
    }

    //结算佣金 每周几结算
    public static function jiesuanCommissionWeek($aid,$admin_set=[]){
        if(!getcustom('fxjiesuantime_perweek',$aid)) return;
        if(empty($admin_set))
            $admin_set = getAdminSet($aid);
        $week = $admin_set['fxjiesuantime_delaydays'];
        if($week == 0) return;
        if($week == 7) $week = 0;
        if($week != date('w')) return;
        $dtime = strtotime(date('Y-m-d',time()-86400));
        $recordList = Db::name('member_commission_record')->where('aid',$aid)->where('status',0)
            ->where('type','in',['shop','seckill','scoreshop','collage','lucky_collage','kecheng','tuangou','fishpond','zhiyoubao','huodong_baoming','photo'])->where('createtime','<',$dtime)
            /*->where('createtime','>',$dtime-30*86400)*/->select()->toArray();
        foreach($recordList as $k=>$record){
            $order = Db::name($record['type'].'_order')->where('id',$record['orderid'])->find();
            if(!$order || $order['status'] == 4 || ($record['type'] === 'photo' && $order['status'] == 5)){
                Db::name('member_commission_record')->where('id',$record['id'])->update(['status'=>2]);
                continue;
            }
            $status = $order['status'];
            $payTime = $record['type'] === 'photo' ? intval($order['trigger_time']) : intval($order['paytime']);
            if($record['type'] == 'kecheng' && $status == 1) $status = 3;
            if(getcustom('commission_times_coupon',$aid)){
                if($record['type'] == 'coupon' && $status == 1) $status = 3;
            }
            if(($admin_set['fxjiesuantime'] == 0 && $status==3 && $payTime < $dtime) || ($admin_set['fxjiesuantime'] == 1 && in_array($status,[1,2,3]) && $payTime < $dtime)){
                self::giveCommission($order,$record['type']);
            }
        }
    }

    //发放佣金
    public static function giveCommission($order,$type='shop'){
        $aid = $order['aid'];
        $fxfh_send_wallet = 0;
        $fxfh_send_wallet_levelids = [];
        if(getcustom('commission_send_wallet',$aid)){
            //定制分销分红发放钱包 0到佣金 1到余额
            $admin_set = getAdminSet($aid,'commission_send_wallet,commission_send_wallet_levelids');
            $fxfh_send_wallet = $admin_set['commission_send_wallet'];
            $fxfh_send_wallet_levelids = explode(',',$admin_set['commission_send_wallet_levelids']);
            $fxfh_send_wallet_levelids = array_filter($fxfh_send_wallet_levelids);
            if(empty($fxfh_send_wallet_levelids)){
                $fxfh_send_wallet_levelids = ['-1'];
            }
        }
        if($type == 'shop'){
            if(getcustom('pay_huifu_fenzhang')){
                $huifu_log = Db::name('huifu_log')->where('aid',$order['aid'])->where('bid',$order['bid'])->whereNotNull('fenzhangdata')->where('isfenzhang',0)->where('pay_status',1)->where('tablename','shop')->where('ordernum',$order['ordernum'])->find();
                $fenzhangdata = $huifu_log['fenzhangdata']?json_decode($huifu_log['fenzhangdata'],true):[];
            }
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type','shop')->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                if(getcustom('member_shougou_parentreward')){
                    //商城订单是否锁住
                    if($commission_record['islock'] == 1){
                        continue;
                    }
                }
                if(getcustom('pay_huifu_fenzhang')){
                    $huifu_id = Db::name('member')->where('aid',$order['aid'])->where('id',$commission_record['mid'])->value('huifu_id');
                    if($huifu_id && in_array($huifu_id, array_column($fenzhangdata, 'huifu_id')) ){
                        continue;
                    }else{
                        Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['to_fenzhang'=>0]);
                    }
                }
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name('shop_order_goods')->where('id',$commission_record['ogid'])->find();
                Db::name('shop_order_goods')->where('id',$commission_record['ogid'])->update(['iscommission'=>1]);
                if($commission_record['commission'] > 0){
                    $commission = $commission_record['commission'];
                    if(getcustom('commission2moneypercent')){
                        $sysset = getAdminSet($aid);
                        if($sysset['commission2moneypercent1'] > 0){
                            //是否是首单
                            $beforeorder = Db::name('shop_order')->where('aid',$aid)->where('mid',$order['mid'])->where('status','in','1,2,3')->where('paytime','<',$order['paytime'])->find();
                            if(!$beforeorder){
                                $commission = (100 - $sysset['commission2moneypercent1']) * $commission_record['commission'] * 0.01;
                                $money = $sysset['commission2moneypercent1'] * $commission_record['commission'] * 0.01;
                            }else{
                                $commission = (100 - $sysset['commission2moneypercent2']) * $commission_record['commission'] * 0.01;
                                $money = $sysset['commission2moneypercent2'] * $commission_record['commission'] * 0.01;
                            }
                            $commission = round($commission,2);
                            $money = round($money,2);
                            if($money > 0){
                                \app\common\Member::addmoney($aid,$commission_record['mid'],$money,$commission_record['remark']);
                            }
                        }
                    }
                    $levelid = 0;

                    $addcommission = true;
                    if(getcustom('member_forzengxcommission')){
                        //佣金商品发放到冻结佣金记录中
                        if($commission_record['product_type'] && $commission_record['product_type'] == 10){
                            if($commission>0){
                                $sendmonth = getAdminSet($aid,'gxcommission_sendmonth');
                                if($sendmonth>0){
                                    $addcommission = false;
                                    \app\common\Member::addforzengxcommission($aid,$commission_record['mid'],$commission,'member_commission_record',$commission_record['id'],$sendmonth);
                                }
                            }
                        }
                    }

                    if($addcommission){
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$commission_record['mid'],$commission,$commission_record['remark']);
                        }else{
                            \app\common\Member::addcommission($aid,$commission_record['mid'],$commission_record['frommid'],$commission,$commission_record['remark'],1,'fenxiao',$levelid,'',$commission_record['id']);
                        }

                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $og['name']; //商品信息
                        $tmplcontent['keyword2'] = (string) $og['sell_price'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                }
                if(getcustom('commission_money_percent')){
                    if($commission_record['money'] > 0){
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['money'],$commission_record['remark']);
                    }
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['name']; //商品信息
                    $tmplcontent['keyword2'] = (string) $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
                if(getcustom('commission_xianjin_percent',$aid)){
                    if($commission_record['xianjin'] > 0){
                        $res = \app\custom\MemberCustom::addXianjin($aid,$commission_record['mid'],$commission_record['xianjin'],$commission_record['remark']);
                    }
                }
                if(getcustom('gufeng_waimao_custom',$aid)){
                    \app\custom\MemberCustom::add_tiedan_commission($aid,$commission_record);
                }
            }
        }elseif($type=='seckill'){
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type','seckill')->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $order['proname']; //商品信息
                    $tmplcontent['keyword2'] = (string) $order['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $order['proname']; //商品信息
                    $tmplcontent['keyword2'] = (string) $order['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type == 'scoreshop'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order_goods')->where('id',$commission_record['ogid'])->find();
                Db::name($type.'_order_goods')->where('id',$commission_record['ogid'])->update(['iscommission'=>1]);
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['name']; //商品信息
                    $tmplcontent['keyword2'] = (string) $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['name']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type == 'collage'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type == 'kanjia'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['product_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['product_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type == 'lucky_collage'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }

            }
        }elseif($type == 'photo'){
            $records = Db::name('member_commission_record')->where('aid',$aid)->where('type','photo')
                ->where('orderid',$order['id'])->where('status',0)->select()->toArray();
            foreach($records as $record){
                Db::startTrans();
                try{
                    $record = Db::name('member_commission_record')->where('id',$record['id'])->where('status',0)->lock(true)->find();
                    if(!$record){ Db::commit(); continue; }
                    if(floatval($record['commission']) > 0){
                        $member = Db::name('member')->where('aid',$aid)->where('id',$record['mid'])->find();
                        $toMoney = $fxfh_send_wallet == 1 && $member && (empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member['levelid'],$fxfh_send_wallet_levelids));
                        if($toMoney){
                            $rs = \app\common\Member::addmoney($aid,$record['mid'],$record['commission'],$record['remark'],$record['frommid']);
                        }else{
                            $rs = \app\common\Member::addcommission($aid,$record['mid'],$record['frommid'],$record['commission'],$record['remark'],1,'fenxiao',0,0,$record['id']);
                        }
                        if(!is_array($rs) || $rs['status'] != 1) throw new \Exception('theme commission failed');
                    }
                    if(intval($record['score']) > 0){
                        $rs = \app\common\Member::addscore($aid,$record['mid'],$record['score'],$record['remark']);
                        if(!is_array($rs) || $rs['status'] != 1) throw new \Exception('theme commission score failed');
                    }
                    Db::name('member_commission_record')->where('id',$record['id'])->update(['status'=>1,'endtime'=>time()]);
                    Db::commit();
                }catch(\Throwable $e){
                    Db::rollback();
                    Log::write('theme commission failed id='.$record['id'].' err='.$e->getMessage());
                }
            }
        }elseif($type == 'kecheng'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type=='tuangou'){
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $order['proname']; //商品信息
                    $tmplcontent['keyword2'] = (string) $order['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $order['proname']; //商品信息
                    $tmplcontent['keyword2'] = (string) $order['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type == 'yuyue'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销服务获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销服务获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }

            }
        }elseif($type=='cashier'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销服务获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销服务获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }

            }
        }elseif($type=='restaurant_shop'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销服务获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销服务获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type=='coupon'){
            if(getcustom('commission_times_coupon')){
                //佣金
                $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
                foreach($commission_record_list as $commission_record){
                    Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                    if($commission_record['commission'] > 0){
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                        }else {
                            \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                        }
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销服务获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $og['proname']; //商品信息
                        $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                    if($commission_record['score'] > 0){
                        \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销服务获得：'.$commission_record['score'].t('积分');
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $og['proname']; //商品信息
                        $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                    }

                }
            }

        }elseif($type=='livepay'){
            if(getcustom('extend_chongzhi')){
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type','livepay')->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功生活缴费分销获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $order['type_name']; //商品信息
                    $tmplcontent['keyword2'] = (string) $order['pay_money'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
            }
            }
        }elseif($type=='gift_pack'){
            if(getcustom('yx_gift_pack')){
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type','gift_pack')->where('orderid',$order['id'])->where('status',0)->select();
                foreach($commission_record_list as $commission_record){
                    Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    if($commission_record['commission'] > 0){
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                        }else {
                            \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                        }
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，分销获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $order['title'];
                        $tmplcontent['keyword2'] = (string) $order['sell_price'];
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                }
            }
        }else if($type == 'channels'){
            if(getcustom('wx_channels')){
                //多商户订单
                if($order['bid'] && !empty($order['bid'])){
                    $commission_record_list = Db::name('channels_sharer_commission_record')->where('orderid',$order['id'])->where('status',0)->where('bid',$order['bid'])->where('aid',$order['aid'])->where('type','channels')->select();
                }else{
                    $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type','channels')->where('orderid',$order['id'])->where('status',0)->select();
                }
                foreach($commission_record_list as $commission_record){
                    if(getcustom('member_shougou_parentreward')){
                        //商城订单是否锁住
                        if($commission_record['islock'] == 1){
                            continue;
                        }
                    }
                    if($order['bid'] && !empty($order['bid'])){
                        Db::name('channels_sharer_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    }else{
                        Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    }
                    $og = Db::name('channels_order_goods')->where('id',$commission_record['ogid'])->find();
                    Db::name('channels_order_goods')->where('id',$commission_record['ogid'])->update(['iscommission'=>1]);
                    if($commission_record['commission'] > 0){
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        $commission = $commission_record['commission'];
                        $levelid = 0;
                        if($order['bid'] && !empty($order['bid'])){
                            //加分享员佣金
                            $params = ['aid'=>$aid,'bid'=>$order['bid'],'mid'=>$commission_record['mid'],'frommid'=>$commission_record['frommid'],'commission'=>$commission,'remark'=>$commission_record['remark'],'addtotal'=>1,'fhtype'=>'fenxiao','fhid'=>$commission_record['id'],'commissionid'=>0,'sharerid'=>$commission_record['sharerid']];
                            \app\common\WxChannels::addsharercommission($params);
                        }else{
                            if($fxfh_send_money==1){
                                //发放到余额
                                \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                            }else {
                                \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission, $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                            }
                        }
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $og['name']; //商品信息
                        $tmplcontent['keyword2'] = (string) $og['sell_price'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                    if($commission_record['score'] > 0){
                        \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $og['name']; //商品信息
                        $tmplcontent['keyword2'] = (string) $og['sell_price'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                    }
                }
            }
        }else if($type == 'car_hailing'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type == 'hotel'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销服务获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销服务获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type=='fishpond'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['proname']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type=='money_withdraw' || $type=='commission_withdraw'){
            //佣金       
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $table = $type=='money_withdraw'?'member_withdrawlog':'member_commission_withdrawlog';
                $og = Db::name($table)->where('id',$commission_record['orderid'])->find();
                $type_text = $type=='money_withdraw'?'余额提现':'佣金提现';
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销'.t('会员').'提现获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = t('会员').$type_text; //商品信息
                    $tmplcontent['keyword2'] = $og['txmoney'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销'.t('会员').'提现获得'.t('积分').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = t('会员').$type_text; //商品信息
                    $tmplcontent['keyword2'] = $og['txmoney'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                }
            }
        }elseif($type=='yueke'){
            if(getcustom('yueke_extend')){
                //佣金
                $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('ogid',$order['ogid'])->where('status',0)->select();
                foreach($commission_record_list as $commission_record){
                    //ogid: 学习记录id
                    Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                    if($commission_record['commission'] > 0){
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                        }else {
                            \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                        }
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $og['proname']; //商品信息
                        $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                }
            }
        }
        elseif($type=='hanglvfeike'){
            if(getcustom('extend_hanglvfeike')){
                //再次验证出发时间
                $nowdaytime = strtotime(date("Y-m-d"));
                if($order['fromDatetime']>=$nowdaytime){
                    return;
                }
                $aid = $order['aid'];
                $mid = $order['mid'];

                //查询佣金记录
                $commission_record_list = Db::name('member_commission_record')->where('orderid',$order['id'])->where('type',$type)->where('status',0)->where('aid',$aid)->select()->toArray();
                if(!$commission_record_list){
                    Db::name('hanglvfeike_order')->where('id',$order['id'])->where('iscommission',1)->update(['iscommission'=>2]);
                    return;
                } 
                foreach($commission_record_list as $commission_record){
                    //查询相关的订单用户表
                    $goods = Db::name('hanglvfeike_order_goods')->where('id',$commission_record['ogid'])->where('orderid',$commission_record['orderid'])->where('iscommission','>=',1)->where('iscommission','<=',2)->find();
                    if(!$goods){
                        Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>2]);
                        continue;
                    }

                    //有退款申请及退款成功的不发放
                    if($goods['refund_status'] > 0 && $goods['refund_status'] < 4){
                        //已退款则取消佣金发放
                        if($goods['refund_status'] == 3){
                            Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>2]);
                        }
                        continue;
                    } 

                    //有改签申请的不发放
                    if($goods['change_status'] == 1 ) continue;
                    //改签已审核或改签成功 查询最新的改签订单信息
                    if($goods['change_status'] >= 2){
                        //查询最新的改签订单用户表
                        $changeordergoods = Db::name('hanglvfeike_order_goods')->where('change_original_ogid',$goods['id'])->where('change_status','>=',0)->where('ischange',1)->order('id desc')->find();
                        if($changeordergoods){

                            //有退款申请及退款成功的不发放
                            if($changeordergoods['refund_status'] > 0 && $changeordergoods['refund_status'] < 4){
                                //已退款则取消佣金发放
                                if($changeordergoods['refund_status'] == 3){
                                    Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>2]);
                                }
                                continue;
                            }

                            //有改签申请和改签成功的的不发放
                            if($changeordergoods['change_status'] >=1 ) continue;

                            //查询改签订单是否存在，不存在的跳过
                            $changeorder = Db::name('hanglvfeike_order')->where('id',$changeordergoods['orderid'])->field('id,aid,fromDatetime')->find();
                            if(!$changeorder) continue;
                        }
                    }

                    //标记
                    //Db::name('hanglvfeike_order')->where('id',$order['id'])->where('status',2)->where('iscommission',0)->update(['iscommission'=>2]);
                    Db::name('hanglvfeike_order_goods')->where('id',$goods['id'])->where('iscommission','>=',1)->where('iscommission','<=',2)->update(['iscommission'=>2]);

                    Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    if($commission_record['commission'] > 0){
                        $commission = $commission_record['commission'];
                        $levelid = 0;
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$commission_record['mid'],$commission,$commission_record['remark'],$commission_record['frommid']);
                        }else{
                            \app\common\Member::addcommission($aid,$commission_record['mid'],$commission_record['frommid'],$commission,$commission_record['remark'],1,'fenxiao',$levelid,'',$commission_record['id']);
                        }
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = '机票商品'; //商品信息
                        $tmplcontent['keyword2'] = (string) $goods['totalprice'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                    if($commission_record['score'] > 0){
                        \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $goods['name']; //商品信息
                        $tmplcontent['keyword2'] = (string) $goods['totalprice'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                    }

                }
            }
        }elseif($type=='zhiyoubao'){
            if(getcustom('extend_zhiyoubao_theater')){
                $aid = $order['aid'];
                $mid = $order['mid'];

                //查询佣金记录
                $commission_record_list = Db::name('member_commission_record')->where('orderid',$order['id'])->where('type',$type)->where('status',0)->where('aid',$aid)->select()->toArray();
                if(!$commission_record_list){
                    Db::name('zhiyoubao_order')->where('id',$order['id'])->where('iscommission',1)->update(['iscommission'=>2]);
                    return;
                } 
                foreach($commission_record_list as $commission_record){
                    //查询相关的订单用户表
                    $cert = Db::name('zhiyoubao_order_goods_certs')->where('id',$commission_record['ogid'])->where('orderid',$commission_record['orderid'])->where('iscommission','>=',1)->where('iscommission','<=',2)->find();
                    if(!$cert){
                        Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>2]);
                        continue;
                    }

                    //有退款申请及退款成功的不发放
                    if($cert['refund_status'] > 0 && $cert['refund_status'] < 4){
                        //已退款则取消佣金发放
                        if($cert['refund_status'] == 3){
                            Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>2]);
                        }
                        continue;
                    } 

                    //标记
                    Db::name('zhiyoubao_order_goods_certs')->where('id',$cert['id'])->where('iscommission','>=',1)->where('iscommission','<=',2)->update(['iscommission'=>2]);
                    Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    if($commission_record['commission'] > 0){
                        $commission = $commission_record['commission'];
                        $levelid = 0;
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$commission_record['mid'],$commission,$commission_record['remark'],$commission_record['frommid']);
                        }else{
                            \app\common\Member::addcommission($aid,$commission_record['mid'],$commission_record['frommid'],$commission,$commission_record['remark'],1,'fenxiao',$levelid,'',$commission_record['id']);
                        }
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = '票务商品'; //商品信息
                        $tmplcontent['keyword2'] = (string) $cert['totalprice'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                    if($commission_record['score'] > 0){
                        \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $cert['name']; //商品信息
                        $tmplcontent['keyword2'] = (string) $cert['totalprice'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                    }

                }
            }
        }elseif($type=='water_happyti'){
            if(getcustom('water_happy_ti',$aid)){
                $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type','water_happyti')->where('orderid',$order['id'])->where('status',0)->select();
                foreach($commission_record_list as $commission_record){
                    Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    if($commission_record['commission'] > 0){
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                        }else {
                            \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                        }
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $order['title']; //商品信息
                        $tmplcontent['keyword2'] = (string) $order['product_price'];//商品单价
                        $tmplcontent['keyword3'] = sprintf('%g',$commission_record['commission']).'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                    if($commission_record['score'] > 0){
                        \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $order['title']; //商品信息
                        $tmplcontent['keyword2'] = (string) $order['product_price'];//商品单价
                        $tmplcontent['keyword3'] = sprintf('%g',$commission_record['score']).t('积分');//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                    }
                }
            }
        } elseif($type == 'gold_bean_shop'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order_goods')->where('id',$commission_record['ogid'])->find();
                Db::name($type.'_order_goods')->where('id',$commission_record['ogid'])->update(['iscommission'=>1]);
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['name']; //商品信息
                    $tmplcontent['keyword2'] = (string) $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $og['name']; //商品信息
                    $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type =='lot_device'){
            //佣金
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $order = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                $category = Db::name('lot_device_category')->where('id',$order['cid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                    $is_send_tmpl = 1; //1发送 0不发送
                    if($commission_record['remark'] =='物联网设备下单奖励'){
                        $is_send_tmpl = 0;
                    }
                    if($is_send_tmpl){
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $category['name']; //商品信息
                        $tmplcontent['keyword2'] = $order['totalprice'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                    $tmplcontent = [];
                    $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                    $tmplcontent['remark'] = '点击进入查看~';
                    $tmplcontent['keyword1'] = $category['name']; //商品信息
                    $tmplcontent['keyword2'] = $order['totalprice'];//商品单价
                    $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                    $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                    //短信通知
                    //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                    //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                }
            }
        }elseif($type =='maidan'){
            $rwhere = [];
            if(getcustom('pay_huifu_fenzhang')){
                $rwhere []  =['to_fenzhang' ,'=',0];
            }
            $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->where($rwhere)->select();
            foreach($commission_record_list as $commission_record){
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                if($commission_record['commission'] > 0){
                    $fxfh_send_money = 0;
                    if($fxfh_send_wallet==1){
                        //分销分红发放钱包等级限制
                        $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                        if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                            $fxfh_send_money = 1;
                        }
                    }
                    if($fxfh_send_money==1){
                        //发放到余额
                        \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                    }else {
                        \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                    }
                }
                if($commission_record['score'] > 0){
                    \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                }
            }
        }elseif($type == 'huodong_baoming'){
            if(getcustom('huodong_baoming')){
                //佣金
                $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('type',$type)->where('orderid',$order['id'])->where('status',0)->select();
                foreach($commission_record_list as $commission_record){
                    Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                    $og = Db::name($type.'_order')->where('id',$commission_record['orderid'])->find();
                    if($commission_record['commission'] > 0){
                        $fxfh_send_money = 0;
                        if($fxfh_send_wallet==1){
                            //分销分红发放钱包等级限制
                            $member_levelid = Db::name('member')->where('id',$commission_record['mid'])->value('levelid');
                            if(empty($fxfh_send_wallet_levelids) || in_array('-1',$fxfh_send_wallet_levelids) || in_array($member_levelid,$fxfh_send_wallet_levelids)){
                                $fxfh_send_money = 1;
                            }
                        }
                        if($fxfh_send_money==1){
                            //发放到余额
                            \app\common\Member::addmoney($aid,$commission_record['mid'],$commission_record['commission'],$commission_record['remark'],$commission_record['frommid']);
                        }else {
                            \app\common\Member::addcommission($aid, $commission_record['mid'], $commission_record['frommid'], $commission_record['commission'], $commission_record['remark'], 1, 'fenxiao', '', '', $commission_record['id']);
                        }
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得'.t('佣金').'：￥'.$commission_record['commission'];
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $og['proname']; //商品信息
                        $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        $tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        $rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess',['money'=>$commission_record['commission']]);
                    }
                    if($commission_record['score'] > 0){
                        \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                        $tmplcontent = [];
                        $tmplcontent['first'] = '恭喜您，成功分销商品获得：'.$commission_record['score'].t('积分');
                        $tmplcontent['remark'] = '点击进入查看~';
                        $tmplcontent['keyword1'] = $og['proname']; //商品信息
                        $tmplcontent['keyword2'] = $og['sell_price'];//商品单价
                        $tmplcontent['keyword3'] = $commission_record['score'].t('积分');//商品佣金
                        $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                        $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
                        //短信通知
                        //$tel = Db::name('member')->where('id',$commission_record['mid'])->value('tel');
                        //$rs = \app\common\Sms::send($aid,$tel,'tmpl_fenxiaosuccess');
                    }

                }
            }
        }

        if(getcustom('commission_butie')){
            $sysset = getAdminSet($aid);
            $fx_butie_type = $sysset['fx_butie_type'];
            $fx_butie_circle = $sysset['fx_butie_circle'];
            //记录分销补贴
            $butie_ids = [];
            foreach($commission_record_list as $record){
                if($record['butie']<=0){
                    continue;
                }
                //记录补贴数据
                $data_butie = [];
                $data_butie['aid'] = $record['aid'];
                $data_butie['mid'] = $record['mid'];
                $data_butie['frommid'] = $record['frommid'];
                $data_butie['orderid'] = $record['orderid'];
                $data_butie['ogid'] = $record['ogid'];
                $data_butie['type'] = $record['type'];
                $data_butie['commission'] = $record['butie'];
                $data_butie['fx_butie_type'] = $fx_butie_type;
                $data_butie['fx_butie_circle'] = $fx_butie_circle;
                $data_butie['fx_butie_send_week'] = $sysset['fx_butie_send_week'];
                $data_butie['fx_butie_send_day'] = $sysset['fx_butie_send_day'];
                $data_butie['createtime'] = time();
                $data_butie['record_id'] = $record['id'];
                $data_butie['remark'] = $record['remark'];
                $butie_id = Db::name('member_commission_butie')->insertGetId($data_butie);
                $butie_ids[] = $butie_id;
            }
            if($butie_ids){
                \app\common\Member::commission_butie($record['aid'],$butie_ids);
            }
        }

        return ['status'=>1,'msg'=>'操作成功'];
    }

    //重新计算分成
    public static function updateCommission($orderGoods, $refundOrderGoods)
    {
        $newkey = 'ogid';
        $refundOrderGoods = collect($refundOrderGoods)->dictionary(null,$newkey);
        $ogids = array_keys($refundOrderGoods);
        foreach ($orderGoods as $og) {
            if(in_array($og['id'], $ogids)) {
                $new = [];
                if($og['parent1'] && ($og['parent1commission'] || $og['parent1score'])) {
                    $record = [];
                    if($og['parent1commission']) {
                        $new['parent1commission'] = $og['parent1commission'] / $og['num'] * ($og['num'] - $og['refund_num']);
                        $record['commission'] = $new['parent1commission'];
                    }
                    if($og['parent1score']) {
                        $new['parent1score'] = $og['parent1score'] / $og['num'] * ($og['num'] - $og['refund_num']);
                        $record['score'] = $new['parent1score'];
                    }
                    if($record) {
                        Db::name('member_commission_record')->where('mid',$og['parent1'])->where('aid',$og['aid'])->where('orderid',$og['orderid'])
                            ->where('ogid', $og['id'])->where('type', 'shop')->update($record);
                    }

                    if(getcustom('commission_fenzhang_wxpay',$og['aid'])){
                        if($record) {
                            Db::name('member_commission_record_wxfz')->where('mid',$og['parent1'])->where('aid',$og['aid'])->where('orderid',$og['orderid'])
                                ->where('ogid', $og['id'])->where('type', 'shop')->update(['commission' => $record['commission'] ?? 0]);
                        }
                    }
                }
                if($og['parent2'] && ($og['parent2commission'] || $og['parent2score'])) {
                    $record = [];
                    if($og['parent2commission']) {
                        $new['parent2commission'] = $og['parent2commission'] / $og['num'] * ($og['num'] - $og['refund_num']);
                        $record['commission'] = $new['parent2commission'];
                    }
                    if($og['parent2score']) {
                        $new['parent2score'] = $og['parent2score'] / $og['num'] * ($og['num'] - $og['refund_num']);
                        $record['score'] = $new['parent2score'];
                    }
                    if($record) {
                        Db::name('member_commission_record')->where('mid',$og['parent2'])->where('aid',$og['aid'])->where('orderid',$og['orderid'])
                            ->where('ogid', $og['id'])->where('type', 'shop')->update($record);
                    }

                    if(getcustom('commission_fenzhang_wxpay',$og['aid'])){
                        if($record) {
                            Db::name('member_commission_record_wxfz')->where('mid',$og['parent2'])->where('aid',$og['aid'])->where('orderid',$og['orderid'])
                                ->where('ogid', $og['id'])->where('type', 'shop')->update(['commission' => $record['commission'] ?? 0]);
                        }
                    }
                }
                if($new)
                    Db::name('shop_order_goods')->where('id', $og['id'])->update($new);
            }
        }
    }

    public static function shougouReward($aid,$mid=0,$totalprice=0,$orderid='',$ogid='',$type='shop'){
        if(getcustom('member_shougou_parentreward')) {
            if (empty($mid)) return;
            //所有的父级
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->field('id,levelid,pid')->find();
            $memberPreLevel = Db::name('member_level')->where('aid',$aid)->where('id',$member['levelid'])->field('commissionsg1,commissionsg2,commissionsg3,can_agent')->find();
            if(!$memberPreLevel['can_agent']){
                return;
            }
            $canAgent = $memberPreLevel['can_agent'];
            //查询上级
            $hasParent1 = $hasParent2 = false;
            $onebuy_commission1 = $onebuy_commission2 = 0;
            $onebuy_commissionjs = 1;//按当前购买者等级配置发放
            //是否按会员当前购买等级算奖励
            $parent = Db::name('member')->where('id', $member['pid'])->field('id,pid,levelid')->find();
            //$onebuy_commissionjs = $memberPreLevel['onebuy_commissionjs']??0;
            if($memberPreLevel && $onebuy_commissionjs==1){
                $onebuy_commission1 = $memberPreLevel['commissionsg1'];
                $onebuy_commission2 = $memberPreLevel['commissionsg2'];
            }
            //首购奖励和一次性升级不重复发
            $member_commission_table = 'member_commission_record';
            if(getcustom('member_shougou_parentreward_wait')){
                $member_commission_table = 'member_commission_record_wait';
            }
            if ($parent) {
                $hasParent1 = true;
                if ($onebuy_commissionjs==0 && $parent['levelid']) {
                    $level = Db::name('member_level')->where('id', $parent['levelid'])->field('commissionsg1')->find();
                    if ($level && $level['commissionsg1'] > 0) {
                        $onebuy_commission1 = $level['commissionsg1'];
                    }
                }
                if ($canAgent>1 && $parent['pid']) {
                    //查询上级
                    $parent2 = Db::name('member')->where('id', $parent['pid'])->field('id,pid,levelid')->find();
                    if ($parent2) {
                        $hasParent2 = true;
                        if ($onebuy_commissionjs==0 && $parent2['levelid']) {
                            $level = Db::name('member_level')->where('id', $parent2['levelid'])->field('commissionsg2')->find();
                            if ($level && $level['commissionsg2'] > 0) {
                                $onebuy_commission2 = $level['commissionsg2'];
                            }
                        }
                        if ($canAgent>2 && $parent2['pid']) {
                            //查询上级
                        }
                    }
                }
            }

            $updata = ['aid' => $aid, 'mid' => 0, 'frommid' => $mid, 'orderid' => $orderid, 'ogid' => $ogid, 'type' => 'shop', 'commission' => 0, 'score' => 0, 'remark' => '', 'createtime' => time(),'islock'=>0];
            if($onebuy_commission1>0 && $hasParent1){
                $money = $totalprice * $onebuy_commission1 / 100;
                $money = round($money, 2);
                if ($money > 0) {
                    $updata['mid']        = $parent['id'];
                    $updata['commission'] = $money;
                    $updata['remark']     = '下级首购奖励';
                    Db::name($member_commission_table)->insert($updata);
                }
            }
            if($onebuy_commission2>0 && $hasParent2){
                $money2 = $totalprice * $onebuy_commission2 / 100;
                $money2 = round($money2, 2);
                if ($money2 > 0) {
                    $updata['mid']        = $parent2['id'];
                    $updata['commission'] = $money2;
                    $updata['remark']     = '下下级首购奖励';
                    //首购奖励和一次性升级不重复发
                    Db::name($member_commission_table)->insert($updata);
                }
            }
        }
    }


    //小程序 发货信息录入接口 app/controller/ApiWechat.php异步通知收货
    public static function wxShipping($aid,$order,$orderType = 'shop',$shippingInfo=[]){
        \think\facade\Log::write('wxShipping发货信息录入接口orderType:'.$orderType);
        \think\facade\Log::write('wxShipping发货信息录入接口:'.jsonEncode(['ordernum'=>$order['ordernum'],'paynum'=>$order['paynum'],'aid'=>$order['aid'],'bid'=>$order['bid'],'mid'=>$order['mid'],'freight_type'=>$order['freight_type']]));
        $isTradeManaged = \app\common\Wechat::isTradeManaged($aid);
        if($isTradeManaged['status'] == 1 && $isTradeManaged['is_trade_managed']){
            \think\facade\Log::write('is_trade_managed true');
//            \think\facade\Log::write('wxShipping发货信息录入接口shippingInfo:'.jsonEncode($shippingInfo));
            //发货信息录入接口 https://developers.weixin.qq.com/miniprogram/dev/platform-capabilities/business-capabilities/order-shipping/order-shipping.html#%E4%B8%80%E3%80%81%E5%8F%91%E8%B4%A7%E4%BF%A1%E6%81%AF%E5%BD%95%E5%85%A5%E6%8E%A5%E5%8F%A3

            //查询是否是合并支付，若是合并则查询合并支付信息
            if($order['ordernum'] && strpos($order['ordernum'],'_')){ 
                $ordernum = explode('_',$order['ordernum'])[0];
                $payorderTemp = Db::name('payorder')->where('aid',$order['aid'])->where('ordernum',$ordernum)->find();
                if($payorderTemp && $payorderTemp['status']==1){ //是合并支付的
                    \think\facade\Log::write('wxShipping发货信息录入接口合并支付:'.$order['ordernum'].' | '.$ordernum.' | '.$orderType);
                    $order['ordernum'] = $ordernum;
                    $orderType = $orderType.'_hb';
                }
            }

            $orderType = str_replace('_order','',$orderType);
            if($orderType == 'yuyue' && $order['balance_pay_orderid']){
                //预约订单尾款支付
                $orderBal = $order;
                $orderBal['ordernum'] = \db('payorder')->where('aid',$aid)->where('id',$order['balance_pay_orderid'])->value('ordernum');
                self::wxShipping($aid,$orderBal,'yuyue_balance',$shippingInfo);
            }

            $wxpaylog = [];
            //先查询流水号
            $pay_transaction = Db::name('pay_transaction')->where(['aid'=>$aid,'ordernum'=>$order['ordernum'],'type'=>$orderType,'status'=>1])->order('id desc')->find();
            if(!$pay_transaction){
                //
            }
            
            if($pay_transaction){
                $wxpaylog = Db::name('wxpay_log')->where('aid',$aid)->where('ordernum',$pay_transaction['transaction_num'])->where('tablename',$orderType)->find();
            }
            if(!$wxpaylog){
                $wxpaylog = Db::name('wxpay_log')->where('aid',$aid)->where('ordernum',$order['ordernum'])->where('tablename',$orderType)->find();
            }
            $wxpaylog_type = 'wx';//默认是 微信支付的记录，如果查询不到可能是汇付支付的记录
            if(empty($wxpaylog)){
                $wxpaylog = Db::name('wxpay_log')->where('aid',$aid)->where('transaction_id',$order['paynum'])->where('tablename','daifu')->find();
                if(getcustom('pay_huifu')){
                    if(empty($wxpaylog)){
                        //可能是汇付，汇付支付走 huifu_log，需要查询
                        $wxpaylog = Db::name('huifu_log')->where('aid',$aid)->where('ordernum',$order['ordernum'])->where('tablename',$orderType)->find();
                        if($wxpaylog){
                            //取出汇付返回值中的 原微信的交易单号
                            $notifydata = json_decode($wxpaylog['notify_data'],true);
                            if($notifydata){
                                $wxpaylog['transaction_id'] = $notifydata['out_trans_id'];
                                $wxpaylog['openid'] = $notifydata['wx_response']['openid'];
                                $wxpaylog['mch_id'] = '';
                            }
                            $wxpaylog_type = 'huifu';
                        }
                    }
                }
                if(!$wxpaylog){
                    \think\facade\Log::write('wxShipping发货信息录入接口:未找到微信支付记录');
                    return ['status'=>0,'msg'=>'未找到微信支付记录'];
                }
            }
            if(getcustom('product_quanyi',$aid)){
                //权益商品会多次核销，防止重复发送
                if($wxpaylog['is_upload_shipping_info']){
                    return ['status'=>1,'msg'=>'已发送'];
                }
            }
            if($wxpaylog['platform'] != 'wx'){
                \think\facade\Log::write('wxShipping发货信息录入接口:非微信小程序支付订单');
                return ['status'=>0,'msg'=>'非微信小程序支付订单'];
            }
            //支付不足20秒不请求微信接口
            if($wxpaylog['createtime'] && time() - $wxpaylog['createtime'] < 20){
                $data = [
                    'aid'=>$aid,
                    'mid'=>$order['mid'],
                    'wxpaylogid'=>$wxpaylog['id'],
                    'openid'=>$wxpaylog['openid'],
                    'tablename'=>$wxpaylog['tablename'],
                    'ordernum'=>$wxpaylog['ordernum'],
                    'mch_id'=>$wxpaylog['mch_id'],
                    'createtime'=>time(),
                    'nexttime'=>time()+20,
                    'times_failed'=>0,
                    'status'=>0
                ];
                Db::name('wx_upload_shipping')->insert($data);
                \think\facade\Log::write('wxShipping发货信息录入接口:支付不足20秒不请求微信接口 稍后再次发起');
                return ['status'=>0,'msg'=>'稍后再试'];
            }
            $shipping_list = ['item_desc'=> $order['title']?$order['title']:self::getOrderTypeName($orderType)];
            //解析本次发货的快递公司与单号：优先取调用方传入，其次取订单（多包裹发货时取第一条）
            if(empty($shippingInfo)){
                if($order['express_content'] && !empty($order['express_content'])){
                    $express_content = json_decode($order['express_content'],true);
                    if($express_content){
                        $shippingInfo['express_no'] = $express_content[0]['express_no'];
                        $shippingInfo['express_com'] = $express_content[0]['express_com'];
                    }
                }else{
                    $shippingInfo['express_no'] = $order['express_no'] ?? '';
                    $shippingInfo['express_com'] = $order['express_com'] ?? '';
                }
            }
            //商家配送（商家或骑手自配送）微信发货信息录入无对应物流类型，按同城配送上报
            $isMerchantDelivery = $order['freight_type'] === 0 && ($shippingInfo['express_com'] ?? '') == '商家配送';
            //0普通快递 1到店自提 2同城配送 3自动发货 4在线卡密
            if(in_array($orderType,['restaurant_shop','huodong_baoming','lipin'])){
                //无需配送 订单
                $postdata['logistics_type'] = self::getWxLogisticsType();
            }elseif($isMerchantDelivery){
                //同城配送无需快递公司与快递单号，只传收货人联系方式
                $shipping_list['contact']['receiver_contact'] = substr($order['tel'], 0,3).'****'.substr($order['tel'],-4);
                $postdata['logistics_type'] = self::getWxLogisticsType(2,$orderType);
                \think\facade\Log::write('wxShipping商家配送按同城配送录入:'.$order['ordernum']);
            }else{
                if($order['freight_type'] === 0){
                    $shipping_list['tracking_no'] = $shippingInfo['express_no'];   //tracking_no 物流单号，物流快递发货时必填
                    $shipping_list['express_company'] = \app\common\Wxvideo::get_delivery_id($shippingInfo['express_com']);
                    $shipping_list['contact']['receiver_contact'] = substr($order['tel'], 0,3).'****'.substr($order['tel'],-4);
                    //contact 联系方式，当发货的物流公司为顺丰时，联系方式为必填，收件人或寄件人联系方式二选一
                }
                $postdata['logistics_type'] = self::getWxLogisticsType($order['freight_type'],$orderType);//物流模式，发货方式枚举值：1、实体物流配送采用快递公司进行实体物流配送形式 2、同城配送 3、虚拟商品，虚拟商品，例如话费充值，点卡等，无实体配送形式 4、用户自提
            }
            $postdata['shipping_list'] = [$shipping_list];
            $postdata['order_key'] = [
                'order_number_type' => 2,
                'transaction_id'=>$wxpaylog['transaction_id']
//                'mchid' => $appinfo['wxpay_type'] == 0 ? $appinfo['wxpay_mchid'] : $appinfo['wxpay_sub_mchid'],
//                'out_trade_no'=>$order['ordernum']
            ];
            $postdata['delivery_mode'] = 1;
            $postdata['upload_time'] = date(DATE_RFC3339,time());
            $member = Db::name('member')->where('id',$wxpaylog['mid'])->find();//可能存在代付
            $postdata['payer'] = [
                'openid' => $member['wxopenid']
            ];
            $rs = \app\common\Wechat::uploadShippingInfo($aid,'wx',$postdata);
            if($rs['status'] == 1){
                if($wxpaylog_type =='wx'){
                    Db::name('wxpay_log')->where('aid',$aid)->where('id',$wxpaylog['id'])->update(['is_upload_shipping_info'=>1]);
                }else{
                    Db::name('huifu_log')->where('aid',$aid)->where('id',$wxpaylog['id'])->update(['is_upload_shipping_info'=>1]);
                }
            }
            return $rs;
        }
    }

    //再次录入发货信息
    public static function retryUploadShipping()
    {
        $time = time();
        $list = Db::name('wx_upload_shipping')->where('status',0)->where('nexttime','<=',$time)->where('times_failed','<',3)
            ->select()->toArray();
        if($list){
            foreach ($list as $item){

                $trade_no = explode('D', $item['ordernum']);
                $ordernum = $trade_no[0];

                if($item['tablename'] == 'yuyue_balance'){
                    $payorderid = \db('payorder')->where('aid',$item['aid'])->where('type',$item['tablename'])->where('ordernum',$ordernum)->value('id');
                    $order = Db::name('yuyue_order')->where('aid',$item['aid'])->where('balance_pay_orderid',$payorderid)->find();
                    $order['ordernum'] = $ordernum;
                }else if($item['tablename'] == 'daifu'){
                    $pid = Db::name('payorder')->where('aid',$item['aid'])->where('type',$item['tablename'])->where('ordernum',$ordernum)->value('pid');
                    if(!$pid) continue;
                    $payorder = Db::name('payorder')->where('id',$pid)->where('aid',$item['aid'])->find();
                    if(!$payorder || empty($payorder)) continue;
                    if($payorder['type'] == 'shop_hb'){
                        $order = Db::name('shop_order')->where('aid',$item['aid'])->where('ordernum','like',$payorder['ordernum'].'%')->where('status','>=',1)->where('status','<=',3)->find();
                    }else if($payorder['type'] == 'scoreshop_hb'){
                        $order = Db::name('scoreshop_order')->where('aid',$item['aid'])->where('ordernum','like',$payorder['ordernum'].'%')->where('status','>=',1)->where('status','<=',3)->find();
                    }else{
                        $order = Db::name($payorder['type'].'_order')->where('aid',$item['aid'])->where('ordernum',$payorder['ordernum'])->find();
                    }
                    if(!$order || empty($order)) continue;
                    $order['ordernum'] = $ordernum;
                }else{
                    $order = Db::name($item['tablename'].'_order')->where('aid',$item['aid'])->where('ordernum',$ordernum)->find();
                }

                if($order['paytypeid'] == 2 || $order['paytypeid'] == 1){
                    $rs = \app\common\Order::wxShipping($order['aid'],$order,$item['tablename']);
                    if($rs['status'] == 1){
                        Db::name('wx_upload_shipping')->where('id',$item['id'])->update(['status'=>1]);
                    }else{
                        Db::name('wx_upload_shipping')->where('id',$item['id'])->update(['nexttime'=>$time+60,'times_failed'=>$item['times_failed']+1]);
                    }
                }else{
                    Db::name('wx_upload_shipping')->where('id',$item['id'])->update(['status'=>-1]);
                }
            }
        }
    }

    /**
     * 微信物流模式
     * @param $freight_type  0普通快递 1到店自提 2同城配送 3自动发货 4在线卡密 5门店配送
     * @return void
     */
    public static function getWxLogisticsType($freight_type='',$orderType = ''){
        //物流模式，发货方式枚举值：1、实体物流配送采用快递公司进行实体物流配送形式 2、同城配送 3、虚拟商品，虚拟商品，例如话费充值，点卡等，无实体配送形式 4、用户自提
        if($orderType == 'maidan'){
            return 4;
        }
        if($freight_type === 0){
            return 1;
        }else if($freight_type == 1){
            return 4;
        }else if($freight_type == 2){
            return 2;
        }else if($freight_type == 3){
            return 3;
        }else if($freight_type == 4){
            return 3;
        }
        return 3;
    }


    /**
     * 通过订单类型获得订单类型名称
     * @param $orderType
     * @param $module 如果等于1则不显示订单两个字
     * @return string
     */
    public static function getOrderTypeName($orderType,$module=0)
    {
        $typeName = '订单';
        $orderType = str_replace('_order','',$orderType);
        if($orderType == 'shop'){
            $typeName = '商城订单';
        }elseif($orderType == 'recharge'){
            $typeName = '充值订单';
        }elseif($orderType == 'maidan'){
            $typeName = '买单订单';
        }elseif($orderType == 'scoreshop'){
            $typeName = t('积分').'兑换订单';
        }elseif($orderType == 'seckill'){
            $typeName = '秒杀订单';
        }elseif($orderType == 'collage'){
            $typeName = '拼团订单';
        }elseif($orderType == 'lucky_collage'){
            $typeName = t('幸运拼团').'订单';
        }elseif($orderType == 'coupon'){
            $typeName = t('优惠券').'订单';
        }elseif($orderType == 'tuangou'){
            $typeName = '团购订单';
        }elseif($orderType == 'cycle'){
            $typeName = '周期购订单';
        }elseif($orderType == 'hbtk'){
            $typeName = '拓客订单';
        }elseif($orderType == 'kanjia'){
            $typeName = '砍价订单';
        }elseif($orderType == 'kecheng'){
            $typeName = '知识付费订单';
        }elseif($orderType == 'paotui'){
            $typeName = '跑腿订单';
        }elseif($orderType == 'restaurant_booking'){
            $typeName = '预定订单';
        }elseif($orderType == 'restaurant_shop'){
            $typeName = '点餐订单';
        }elseif($orderType == 'restaurant_takeaway'){
            $typeName = '外卖订单';
        }elseif($orderType == 'yuyue'){
            $typeName = '预约服务订单';
        }elseif($orderType == 'form'){
            $typeName = '表单订单';
        }elseif($orderType == 'member_levelup'){
            $typeName = t('会员').'升级';
        }elseif($orderType == 'cashier'){
            $typeName = '收银台订单';
        }elseif($orderType == 'designerpage'){
            $typeName = '页面';
        }elseif($orderType == 'hanglvfeike'){
            $typeName = '机票';
        }elseif($orderType == 'xianjin_recharge'){
            $typeName = t('现金').'充值订单';
        }elseif($orderType == 'zhiyoubao'){
            $typeName = '票务订单';
        }elseif($orderType == 'tuangou'){
            $typeName = '团购订单';
        }

        //只显示模块名称，去掉订单两字
        if($module == 1){
            $typeName = str_replace('订单','',$typeName);
        }

        return $typeName;
    }


    /**
     * 判断订单类型是否有orderGoods表
     * @param $orderType 订单类型
     * @return void
     */
    public static function hasOrderGoodsTable($orderType)
    {
        if(empty($orderType)){
            return false;
        }
        $hasOrderGoodsArr = [
            'shop',
            'scoreshop',
            'restaurant_shop',
            'restaurant_booking',
            'restaurant_takeaway',
            'cashier',
            'gift_bag',
            'hanglvfeike',
            'zhiyoubao'
        ];
        if(in_array($orderType,$hasOrderGoodsArr)){
            return true;
        }
        return table_exists($orderType.'_order_goods');
    }

    /**
     * 通过快递名字查询微信物流公司编码
     * @param $aid
     * @param $express_com
     * @return void ‘STO’
     */
    public static function getWxExpressCompany($aid,$express_com){
        $rs = \app\common\Wechat::get_delivery_list($aid);
        if($rs['status'] == 1) {
            $srs = collect($rs['delivery_list'])->where('delivery_name','=',$express_com)->first();
            return $srs['delivery_id'];
        }
    }

    /**
     * @param $aid
     * @param $orderid
     * @param $order
     * @param $mid
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function collectCheck($aid,$orderid=0,$order=[],$mid=0)
    {
        if(empty($order))
            $order = Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('id',$orderid)->find();
        else
            $orderid = $order['id'];

        if(!$order || ($order['status']!=2) || $order['paytypeid']==4){
            if(getcustom('mendian_upgrade') ){
                $mendian_upgrade_status = Db::name('admin')->where('id',$order['aid'])->value('mendian_upgrade_status');
                if($mendian_upgrade_status && $order['status'] == 8){
                    //社区团购
                }else{
                    return ['status'=>0,'msg'=>'订单状态不符合收货要求'];
                }
            }else{
                return ['status'=>0,'msg'=>'订单状态不符合收货要求'];
            }
        }

        if(getcustom('product_collect_time')){
            //查询可确认收货时间
            $shopset = getShopSet($aid,'aid,ordercollect_time');
            $start_time = time()-$shopset['ordercollect_time']*86400;
            if($order['send_time']>$start_time){
                return ['status'=>0,'msg'=>'订单发货后'.$shopset['ordercollect_time'].'天之后才可点击确认收货'];
            }
        }

        $refundOrder = Db::name('shop_refund_order')->where('refund_status','in',[1,4])->where('aid',$aid)->where('mid',$mid)->where('orderid',$orderid)->count();
        if($refundOrder){
            return ['status'=>0,'msg'=>'有正在进行的退款，无法确认收货'];
        }
        if($order['balance_price'] > 0 && $order['balance_pay_status']==0)
            return ['status'=>0,'msg'=>'请先支付尾款'];

        return ['status'=>1,'msg'=>'ok'];
    }
    /**
     * 所有参与活动的用户平均发放返现
     * aid 商家id
     * mid 会员id
     * cashback 购物返现活动
     * og 商品id
     * back_price_total 返现金额
     */

    public static function cashbackMemerDo($aid,$mid,$cashback,$og,$back_price_total,$cash_type = 0){
        $pro_id = $og['proid'];
        $cashback_member = Db::name('cashback_member')->where('aid',$aid)->where(['cashback_id'=>$cashback['id'],'pro_id'=>$pro_id])->whereRaw('cashback_money_max > cashback_money or cashback_money_max <= 0')->select()->toArray();
        //平均返现
        //$member_num = count($cashback_member);
        $member_num = array_sum(array_column($cashback_member,'pro_num'));
        $av_back_price_one = round($back_price_total/$member_num,2);
        $over_back_price = 0;
        foreach($cashback_member as $k=>$v){
            $av_back_price = $v['pro_num'] * $av_back_price_one;
            //自定义发放
            if($cash_type >= 1){
                \app\custom\OrderCustom::deal_first_cashback($aid,$v['mid'],$av_back_price,$og,$cashback,$cash_type);
            }else{
                if($v['back_type'] == 1 ){
                    $cashback_num = $v['cashback_money'];
                }else if($v['back_type'] == 2 ){
                    $cashback_num = $v['commission'];
                }else if($v['back_type'] == 3 ){
                    $cashback_num = $v['score'];
                }
                if($v['cashback_money_max'] > 0 ){
                    if( $v['cashback_money_max'] > $cashback_num){
                        //最大可追加金额
                        $cashback_money_max = $v['cashback_money_max'] - $cashback_num;
                        if($cashback_money_max < $av_back_price){
                            $over_price = $av_back_price - $cashback_money_max;
                            $av_back_price_tem = $av_back_price;
                            $av_back_price = $cashback_money_max;
                            $over_back_price += $over_price;
                        }
                    }else{
                        continue;
                    }
                    
                }
                if($v['back_type'] == 1 ){
                    \app\common\Member::addmoney($aid,$v['mid'],$av_back_price,$cashback['name']);
                    Db::name('cashback_member')->where('id',$v['id'])->inc('cashback_money',$av_back_price)->update();
                }
                if($v['back_type'] == 2){
                    \app\common\Member::addcommission($aid,$v['mid'],$mid,$av_back_price,$cashback['name']);
                    Db::name('cashback_member')->where('id',$v['id'])->inc('commission',$av_back_price)->update();
                }
                if($v['back_type'] == 3){
                    $av_back_price = round($av_back_price);
                    \app\common\Member::addscore($aid,$v['mid'],$av_back_price,$cashback['name']);
                    Db::name('cashback_member')->where('id',$v['id'])->inc('score',$av_back_price)->update();
                }

                //写入发放日志
                \app\custom\OrderCustom::cashbackMemerDoLog($aid,$v['mid'],$cashback,$og,$av_back_price);
                if($av_back_price_tem){
                    $av_back_price = $av_back_price_tem;
                }
            }
        }
        if($over_back_price >0 ){
            $res = self::cashbackMemerDo($aid,$mid,$cashback,$og,$over_back_price,$cash_type);
        }
        return true;
    }
    /**
     * 所有参与活动的用户平均发放返现
     * aid 商家id
     * mid 会员id
     * cashback 购物返现活动
     * og 商品
     * back_price_total 返现数量
     */

    public static function cashbackMemerDoLog($aid,$mid,$cashback,$og,$back_price_total){
        $cashback_member = [];
        $cashback_member['aid'] = $aid;
        $cashback_member['mid'] = $mid;
        $cashback_member['cashback_id'] = $cashback['id'];
        $cashback_member['pro_id'] = $og['proid'];
        if($cashback['back_type'] == 1 ){
            $cashback_member['cashback_money'] = $back_price_total;
        }else if($cashback['back_type'] == 2 ){
            $cashback_member['commission'] = $back_price_total;
        }else if($cashback['back_type'] == 3 ){
            $cashback_member['score'] = $back_price_total;
        }
        $cashback_member['back_type']   = $cashback['back_type'];
        $cashback_member['type']        = $og['ordertype']??'shop';
        $cashback_member['create_time'] = time();
        $insert = Db::name('cashback_member_log')->insert($cashback_member);
        return $insert;
    }

    /**
     * 分期退款处理
     */

    public static function fenqi_refund($order,$refund_money,$reason=''){
        //$refund_money = $data['refund_money'];
        if(getcustom('shop_product_fenqi_pay')){
            $fenqi_data = json_decode($order['fenqi_data'],true);
            $fenqi_order = $order;
            $member = Db::name('member')->where('id',$order['mid'])->find();
            foreach($fenqi_data as $fqkey=>$fq){
                if($fq['status'] == 1){
                    if($refund_money<$fq['fenqi_money']){
                        $fq['fenqi_money'] = $refund_money;
                    }
                    if($fq['fenqi_money'] <=0 ||$refund_money <= 0){
                        break;
                    }
                    $where_counpon[] = ['status','=',0];
                    $where_counpon[] = ['endtime','>',time()];
                    if($order['fenqigive_couponid']){
                        Db::name('coupon_record')->where('aid',$order['aid'])->where('mid',$order['mid'])->where('couponid','=',$order['fenqigive_couponid'])->where($where_counpon)->limit($fq['fenqi_give_num'])->order('id asc')->update(['endtime'=>time()]);
                    }
                    //分销奖励上级
                    if($member['pid'] > 0 && $order['fenqigive_fx_couponid']>0){
                        Db::name('coupon_record')->where('aid',$order['aid'])->where('mid',$member['pid'])->where('couponid','=',$order['fenqigive_fx_couponid'])->where($where_counpon)->limit($fq['fenqi_fx_num'])->order('id asc')->update(['endtime'=>time()]);

                    }
                    $payorder = Db::name('payorder')->where('aid',$order['aid'])->where('ordernum',$fq['ordernum'])->find();
                    $fenqi_order['ordernum']=$fq['ordernum'];
                    $fenqi_order['totalprice']=$payorder['money'];
                    $rs = \app\common\Order::refund($fenqi_order, $fq['fenqi_money'], $reason);
                    if($rs['status']==0){
                        return $rs;
                    }
                    $refund_money = round($refund_money - $fq['fenqi_money'],2);
                }
            }
            return $rs;
        }
    }

    //商品柜 付款后处理
    public static function pickupDeviceGoodsPayafter($order){
        if(getcustom('product_pickup_device')) {
            if ($order['dgid']) {//商品柜更改库存和开门
                $aid = $order['aid'];
                $bid = $order['bid'];
                $device_goods = Db::name('product_pickup_device_goods')->where('aid', $aid)->where('id', $order['dgid'])->find();
                $device =Db::name('product_pickup_device')->where('id',$device_goods['device_id'])->field('name,address,uid,guangeiot')->find();
                if ($device_goods) {
                    $num = Db::name('shop_order_goods')->where('aid', $aid)->where('orderid', $order['id'])->sum('num');
                    //更新库存
                    $real_stock = $device_goods['real_stock'] - $num;
                    //增加销量
                    $real_stock = $real_stock <= 0 ? 0 : $real_stock;
                    $dgsales = $device_goods['sales'] + $num;
                    //更改库存
                    Db::name('product_pickup_device_goods')->where('aid', $order['aid'])->where('id', $order['dgid'])->update(['real_stock' => $real_stock, 'sales' => $dgsales]);

                    //开门 只有自提的开门
                    if($order['freight_type'] ==1){
                        if(getcustom('product_pickup_device_guangeiot')) {
                            if ($device['guangeiot'] == 'xinjierui') {
                                $senddata = [
                                    'device_id' => $device_goods['device_no'],
                                    'operation' => "openBox",
                                    'userId' => 0,
                                    'msgId' => rand(1, 100),
                                    'boxCh' => $device_goods['goods_lane'],
                                    'halfway' => 0,
                                    'certType' => 6,
                                    'dateTime' => time()
                                ];
                                $senddata = json_encode($senddata, JSON_UNESCAPED_UNICODE);
                                $rs = \app\custom\ProductPickupDevice::publishData($aid, $bid, $device_goods['device_no'], $senddata);
                            }
                            self::collect($order,'shop');
                            Db::name('shop_order')->where('aid',$aid)->where('id',$order['id'])->update(['status' => 3]);
                        }
                    }
                    //发送通知
                    $set = Db::name('product_pickup_device_set')->where('aid',$aid)->where('bid',$bid)->find();
                    if($set['add_stock_remind']){
                        $remind_type = explode(',',$set['remind_type']);
                        $remind_pinlv = explode(',',$set['remind_pinlv']);
                        //查找管理员信息
                        //模板通知
                        if(in_array('tmpl',$remind_type)){
                            if(in_array(1,$remind_pinlv) || (in_array(2,$remind_pinlv) && $real_stock <=$set['remind_limit_stock'])){ //每件通知开启  ,库存达x件
                                $tmplcontent = [];
                                $tempconNew = [];
                                $tempconNew['thing11'] = $device['name'];//设备名称
                                $tempconNew['thing12'] = $device['address'];//地点
                                $send_uid = explode(',',$device['uid']);
                                \app\common\Wechat::sendhttmplByUids($order['aid'],$send_uid,'tmpl_device_addstock_remind',$tempconNew,m_url('/pagesB/admin/pickupdeviceaddstock'),0);
                            }
                        }
                        if(in_array('sms',$remind_type)){
                            if(in_array(1,$remind_pinlv) || (in_array(2,$remind_pinlv) && $real_stock <=$set['remind_limit_stock'])){ //每件通知开启   库存达
                                $tel_list = Db::name('admin_user')->alias('au')
                                    ->join('member m','m.id = au.mid')
                                    ->where('au.aid',$aid)->where('au.bid',$bid)
                                    ->where('au.id',$device['uid'])
                                    ->column('tel');
                                foreach($tel_list as $tel) {
                                    \app\common\Sms::send($aid, $tel, 'tmpl_device_addstock_remind', ['address' => $device['address'], 'name' => $device['name']]);
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    

    //配送
    public static function peisong($aid,$bid,$orderid,$type,$psid,$order,$params=[]){
        if(!$order) return ['status'=>0,'msg'=>'订单不存在'];
        if($order['status']!=1 && $order['status']!=12) return ['status'=>0,'msg'=>'订单状态不符合'];

        $set = Db::name('peisong_set')->where('aid',$aid)->find();
        if(getcustom('express_maiyatian')) {
            if($set['myt_status'] == 1){
                $psid = -2;//  -1、码科  -2、麦芽田配送
            }
        }

        $other = [];
        if(getcustom('express_maiyatian')){
            $other['myt_shop_id'] = $params['myt_shop_id']?$params['myt_shop_id']:0;
            $other['myt_weight']  = $params['myt_weight']?$params['myt_weight']:1;
            if(!is_numeric($other['myt_weight'])){
                return ['status'=>0,'msg'=>'重量必须为纯数字'];
            }
            $other['myt_remark']  = $params['myt_remark']?$params['myt_remark']:'';
        }

        $rs = \app\model\PeisongOrder::create($type,$order,$psid,$other);
        if($rs['status']==0) return $rs;
        //发货信息录入 微信小程序+微信支付
        if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
            \app\common\Order::wxShipping($aid,$order,$type);
        }
        \app\common\System::plog('订单配送'.$orderid.'，订单号：'.$order['ordernum']);
        return ['status'=>1,'msg'=>'操作成功'];
    }
    
    //赠送佣金上限
    public static function giveCommissionMax($aid,$order,$type='shop'){
        if(getcustom('member_commission_max',$aid) && getcustom('add_commission_max',$aid)) {
            //送佣金上限
            $set = getAdminSet($aid);
            if($set['member_commission_max']==0){
                //未开启佣金上限功能
                return true;
            }
            $can_handle = 1;
            if($type=='shop'){
                if ($order['status'] == 1 && $set['commission_max_time'] == 0) {
                    //设置的收货后赠送
                    $can_handle = 0;
                }
                if ($order['status'] == 3 && $set['commission_max_time'] == 1) {
                    //设置的支付后赠送
                    $can_handle = 0;
                }
            }
            if ($order['is_commission_max'] == 1) {
                //已经赠送完了
                $can_handle = 0;
            }
            if (!$can_handle) {
                return true;
            }
            if($order['give_commission_max2']>0 || $order['give_commission_max']>0){
                //产品单独设置了赠送佣金上限
                return true;
            }
            $commission_max_ratio = 0;
            $member_commission_max_ratio = 0;
            $business_commission_max_ratio = 0;
            //查找会员id和商家id
            $mid = $order['mid'];
            $business_mid = 0;
            if ($order['bid'] > 0) {
                $binfo = Db::name('business')->where('aid', $aid)->where('id', $order['bid'])->find();
                $business_mid = $binfo['mid'];
                $commission_max_ratio = $binfo['commission_max_ratio'];
                $member_commission_max_ratio = $binfo['member_commission_max_ratio'];
                $business_commission_max_ratio = $binfo['business_commission_max_ratio'];
            }
            /********************1、按商户独立设置的让利比例赠送**************************/
            if($commission_max_ratio>0){
                //商户独立设置让利比例
                if($type=='shop'){
                    $oglist = Db::name('shop_order_goods')->where('aid', $aid)->where('orderid', $order['id'])->select()->toArray();
                    foreach ($oglist as $k => $og) {
                        $pro_givecommax_time = Db::name('shop_product')->where('id',$og['proid'])->value('givecommax_time');
                        if($pro_givecommax_time==-1){
                            //产品单独设置了不参与赠送
                            continue;
                        }
                        $order_money = $og['real_totalprice'];
                        if ($set['commission_max_type'] == 0) {
                            //按订单利润
                            $order_money = $og['real_totalprice'] - $og['cost_price'] * $og['num'];
                        }
                        $commission_max_total = bcmul($order_money, $commission_max_ratio / 100, 2);
                        $member_commission_max = bcmul($commission_max_total, $member_commission_max_ratio / 100, 2);
                        if ($member_commission_max > 0 && $mid > 0) {
                            \app\common\Member::addcommissionmax($aid, $mid, $member_commission_max, '购买商品' . $og['name'] . '赠送', $type, $order['id']);
                        }
                        $business_commission_max = bcmul($commission_max_total, $business_commission_max_ratio / 100, 2);
                        if ($business_commission_max > 0 && $business_mid > 0) {
                            \app\common\Member::addcommissionmax($aid, $business_mid, $business_commission_max, '购买商品' . $og['name'] . '赠送', $type, $order['id']);
                        }
                        Db::name('shop_order_goods')->where('id', $og['id'])->update(['commission_max_total' => $commission_max_total]);
                    }
                    Db::name('shop_order')->where('id', $order['id'])->update(['is_commission_max' => 1]);
                }else if($type=='maidan'){
                    $order_money = $order['money'];

                    $commission_max_total = bcmul($order_money, $commission_max_ratio / 100, 2);
                    $member_commission_max = bcmul($commission_max_total, $member_commission_max_ratio / 100, 2);
                    if ($member_commission_max > 0 && $mid > 0) {
                        \app\common\Member::addcommissionmax($aid, $mid, $member_commission_max, '买单赠送', $type, $order['id']);
                    }
                    $business_commission_max = bcmul($commission_max_total, $business_commission_max_ratio / 100, 2);
                    if ($business_commission_max > 0 && $business_mid > 0) {
                        \app\common\Member::addcommissionmax($aid, $business_mid, $business_commission_max, '买单赠送', $type, $order['id']);
                    }
                    Db::name('maidan_order')->where('id', $order['id'])->update(['is_commission_max' => 1,'commission_max_total' => $commission_max_total]);
                }
            }
            /********************2、按平台设置的消费额赠送**************************/
            if($commission_max_ratio<=0){
                //产品未设置，商户未设置，按消费额赠送
                $commission_max_xf = json_decode($set['commission_max_xf'],true);
                if($type=='shop'){
                    $order_money = $order['totalprice'];
                    //按订单利润
                    $cacl_order_money = 0;
                    $oglist = Db::name('shop_order_goods')->where('aid', $aid)->where('orderid', $order['id'])->select()->toArray();
                    foreach ($oglist as $k => $og) {
                        $pro_givecommax_time = Db::name('shop_product')->where('id',$og['proid'])->value('givecommax_time');
                        if($pro_givecommax_time==-1){
                            //产品单独设置了不参与赠送
                            continue;
                        }
                        if($set['commission_max_type'] == 0){
                            //按利润
                            $lirun = $og['real_totalprice'] - $og['cost_price'] * $og['num'];
                        }else{
                            //按订单金额
                            $lirun = $og['real_totalprice'];
                        }
                        $cacl_order_money = bcadd($cacl_order_money, $lirun, 2);
                    }
                }
                if($type=='maidan'){
                    $order_money = $order['money'];
                    $cacl_order_money = $order_money;
                }
                $count = count($commission_max_xf);
                $bili = 0;//赠送比例
                for($i=$count-1;$i>=0;$i--){
                    $xf_num = $commission_max_xf[$i]['xf_num']??0;
                    if($order_money>=$xf_num){
                        $bili = $commission_max_xf[$i]['bili']??0;
                        break;
                    }
                }
                $member_commission_max = bcmul($cacl_order_money, $bili / 100, 2);
                if($member_commission_max>0){
                    \app\common\Member::addcommissionmax($aid, $mid, $member_commission_max, '购买订单ID'.$order['id'].'满' . $xf_num . '赠送', $type, $order['id']);
                }
                Db::name('shop_order')->where('id', $order['id'])->update(['is_commission_max' => 1]);
            }
            return ['status'=>1,'member_commission_max'=>$member_commission_max];
        }

    }

    public static function quanyihexiao($ogid,$is_check=0,$hexiao_num=0,$mdid=0){
        if(getcustom('product_quanyi')){
            if($hexiao_num<=0){
                return ['status' => 0, 'msg' => '请填写正确的核销次数'];
            }
            //核销周期检测
            $og = Db::name('shop_order_goods')->where('id',$ogid)->find();
            $aid = $og['aid'];
            $orderid = $og['orderid'];
            $order = Db::name('shop_order')->where('id',$orderid)->find();
            $proid = $og['proid'];
            $product = Db::name('shop_product')->where('id',$proid)->find();
            if($product['quanyi_hexiao_circle']==1){
                //每周
                $start_date = date('Y-m-d H:i:s',mktime(0,0,0,date('m'),date('d')-date('w')+1,date('Y')));
                $end_date = date('Y-m-d H:i:s',mktime(23,59,59,date('m'),date('d')-date('w')+7,date('Y')));
                $s_time = strtotime($start_date);
                $e_time = strtotime($end_date);
                $err_msg = '每月';
            }elseif($product['quanyi_hexiao_circle']==2){
                //每天
                $s_time = strtotime(date('Y-m-d', time()));
                $e_time = $s_time + 86400;
                $err_msg = '每周';
            }else{
                //每月
                $s_time = strtotime(date('Y-m-1', time()));
                $e_time = strtotime(date('Y-m-t', time())) + 86400;
                $err_msg = '每日';
            }

            $where = [];
            $where[] = ['aid', '=', $aid];
            $where[] = ['orderid', '=', $ogid];
            $where[] = ['createtime', 'between', [$s_time, $e_time]];
            $have_hexiao_count = Db::name('hexiao_shopproduct')->where($where)->order('id desc')->sum('num');
            if (($have_hexiao_count+$hexiao_num) > $product['circle_hexiao_num']) {
                return ['status' => 0, 'msg' => $err_msg.'可核销'.$product['circle_hexiao_num'].'次,当前已核销'.$have_hexiao_count.'次'];
            }
            $where = [];
            $where[] = ['aid', '=', $aid];
            $where[] = ['orderid', '=', $ogid];
            $hexiao_used =  Db::name('hexiao_shopproduct')->where($where)->order('id desc')->sum('num');
            if (($hexiao_used+$hexiao_num) > $og['hexiao_num_total']) {
                return ['status' => 0, 'msg' => '总核销次数为'.$og['hexiao_num_total'].'次,当前已核销'.$have_hexiao_count.'次'];
            }
            if($is_check){
                //仅仅是检测是否可以核销
                return ['status' => 1, 'msg' => $err_msg.'可核销'.$product['circle_hexiao_num'].'次,当前已核销'.$have_hexiao_count.'次'];
            }

            $is_collect = 0;
            Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->inc('hexiao_num_used',$hexiao_num)->update();
            Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->inc('hexiao_num_used',$hexiao_num)->update();
            $order_info = Db::name('shop_order')->where('id',$orderid)->find();
            if($order_info['hexiao_num_used']>=$order_info['hexiao_num_total']){
                if($product['quanyi_hexiao_return'] == 1){
                    //核销完成，退还费用
                    $remark = '订单'.$order_info['id'].'核销完成退款';
                    \app\common\Member::addmoney($order_info['aid'],$order_info['mid'],$order_info['totalprice'],$remark);
                }
                $is_collect = 1;
            }

            if(getcustom('mendian_hexiao_givemoney') && $mdid){
                $mendian = Db::name('mendian')->where('aid',$aid)->where('id',$mdid)->find();
                if($mendian){
                    $givemoney = 0;
                    if(getcustom('product_mendian_hexiao_givemoney')){
                        $pro = Db::name('shop_product')->where('aid',$aid)->where('id',$og['proid'])->find();
                        $hexiao_set = Db::name('shop_product_mendian_hexiaoset')->where('aid',$aid)->where('mdid',$order['mdid'])->where('proid',$og['proid'])->find();
                        if($hexiao_set['hexiaogivepercent']>0 || $hexiao_set['hexiaogivemoney']>0){
                            $givemoney += $hexiao_set['hexiaogivepercent'] * 0.01 * $og['real_totalprice'] + $hexiao_set['hexiaogivemoney'];
                        }
                        elseif(!is_null($pro['hexiaogivepercent']) || !is_null($pro['hexiaogivemoney'])){

                            $givemoney += $pro['hexiaogivepercent'] * 0.01 * $og['real_totalprice'] + $pro['hexiaogivemoney']*$og['num'];
                        }else{
                            $givemoney += $mendian['hexiaogivepercent'] * 0.01 * $og['real_totalprice'] + $mendian['hexiaogivemoney'];
                        }
                    }else{
                        $pro = Db::name('shop_product')->where('aid',$aid)->where('id',$og['proid'])->find();
                        if(!is_null($pro['hexiaogivepercent']) || !is_null($pro['hexiaogivemoney'])){
                            $givemoney += $pro['hexiaogivepercent'] * 0.01 * $og['real_totalprice'] + $pro['hexiaogivemoney']*$og['num'];
                        }else{
                            $givemoney += $mendian['hexiaogivepercent'] * 0.01 * $og['real_totalprice'] + $mendian['hexiaogivemoney'];
                        }
                    }
                    $avg_money = bcdiv($givemoney , $og['hexiao_num_total'],2);
                    $givemoney_real = bcmul($avg_money,$hexiao_num,2);
                    if($givemoney_real > 0){
                        \app\common\Mendian::addmoney($aid,$mendian['id'],$givemoney_real,'核销订单'.$order['ordernum']);
                    }
                }
            }
            return ['status'=>1,'is_collect'=>$is_collect];
        }
    }
    //购买积分商城商品向指定会员赠送佣金余额积分
    public static function scoreProductMembergive($aid,$order,$type){
        if(getcustom('score_product_membergive')){
            $info = Db::name('scoreshop_sysset')->where('aid',$aid)->find();            
            if($info['membergive_fafangtime'] == $type && $info['membergive_isfafang'] == 1){
                $scoreorderlist = Db::name('scoreshop_order_goods')->where('orderid',$order['id'])->where('membergive_member_status',0)->select();         
                foreach($scoreorderlist as $k=>$v){
                    if($v['membergive_member_id'] > 0){
                        if($v['membergive_commission'] > 0){
                            \app\common\Member::addcommission($aid,$v['membergive_member_id'],$order['id'],$v['membergive_commission']*$v['num'],'购买['.$v['name'].']赠送');
                        }
                        if($v['membergive_score'] > 0){
                            \app\common\Member::addscore($aid,$v['membergive_member_id'],$v['membergive_score']*$v['num'],'购买['.$v['name'].']赠送');
                        }
                        if($v['membergive_money'] > 0){
                            \app\common\Member::addmoney($aid,$v['membergive_member_id'],$v['membergive_money']*$v['num'],'购买['.$v['name'].']赠送');
                        }
                    }
                }
                Db::name('scoreshop_order_goods')->where('orderid',$order['id'])->update(['membergive_member_status'=>1]);
            }
        }
    }

    /**
     * 订单创建完成操作
     * 相关订单API中的createorder中触发
     * 买单、收银台、优惠券、点餐是支付完成触发\app\model\Payorder::payorder
     * 幸运拼团订单开奖后触发\app\model\LuckyCollage:kaijiang
     * @param $aid
     * @param $orderid
     * @param string $type
     */
    public static function order_create_done($aid,$orderid,$type='shop'){
        //结算分红-废弃
        $type_arr = [
            'yuyue',//预约订单,创建完成触发
            'scoreshop',//积分商城订单,创建完成触发
            'lucky_collage',//幸运拼团订单,创建完成触发
            'maidan',//扫码买单 ，支付完成触发
            'cashier',//收银台 ，支付完成触发
            'restaurant_shop',//餐饮外卖,创建完成触发
            'restaurant_takeaway',//餐饮外卖,创建完成触发
            'coupon',//优惠券，支付完成触发
            'kecheng',//课程,创建完成触发
            'business_reward',// 商家打赏，支付完成触发
            'hotel',//酒店,创建完成触发
            'shop',//商城,创建完成触发
        ];
//        $info = Db::name('sysset')->where('name','webinfo')->find();
//        $webinfo = json_decode($info['value'],true);

    }
    //关闭订单操作
    public static function order_close_done($aid,$orderid,$type){
        $map = [];
        $map[] = ['aid','=',$aid];
        $map[] = ['status','=',0];
        switch ($type){
            case 'yuyue'://预约订单
                break;
            case 'scoreshop'://积分商城订单
                $ogids = Db::name('scoreshop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->column('id');
                if($ogids) {
                }
                break;
            case 'lucky_collage':

                break;
            case 'maidan'://买单
                break;
            case 'cashier'://收银台订单
                $ogids = Db::name('cashier_order')->where('aid',$aid)->where('id',$orderid)->column('id');
                if($ogids){
                }

                break;
            case 'restaurant_shop'://点餐订单
                $ogids = Db::name('restaurant_shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->column('id');
                if($ogids) {
                }
                break;
            case 'restaurant_takeaway'://点餐订单
                $ogids = Db::name('restaurant_takeaway_order_goods')->where('aid',$aid)->where('orderid',$orderid)->column('id');
                if($ogids) {
                }
                break;
            case 'coupon'://优惠券订单
                break;
            case 'kecheng'://课程订单
                break;
            case 'hotel'://点餐订单
                if(getcustom('hotel',$aid)){
                }
                break;
            case 'gold_bean_shop'://金豆商城订单
                if(getcustom('gold_bean_shop')){
                    $ogids = Db::name('gold_bean_shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->column('id');
                    if($ogids) {
                    }
                }
                break;
            default:
                //商城订单
                $ogids = Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->column('id');
                if($ogids){
                }
                if(getcustom('gufeng_waimao_custom',$aid)){
                    //关闭未支付订单时，已支付运营服务费的需要退款
                    $order = Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->find();
                    if($order['status']==0 || $order['status']==4){
                        $oglist = Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select();
                        foreach($oglist as $og){
                            $num = $og['num'] - $og['refund_num'];
                            $og_fuwu_price = bcmul($og['fuwu_price'],$num,2);
                            if($og_fuwu_price>0){
                                $payorder_fuwu = Db::name('payorder')
                                    ->where('aid',$aid)
                                    ->where('id',$order['payorderid_fuwu'])
                                    ->where('status',1)
                                    ->find();
                                $order_fuwu = $order;
                                $order_fuwu['paytypeid'] = $payorder_fuwu['paytypeid'];
                                $order_fuwu['ordernum'] = $payorder_fuwu['ordernum'];
                                $params['payorder'] = $payorder_fuwu;
                                $remark = '订单ID'.$og['orderid'].'产品【'.$og['name'].'】退单退回'.t('运营服务费',$aid);
                                $rs = \app\common\Order::refund($order_fuwu,$og_fuwu_price,$remark,$params);
                                Db::name('shop_order')->where('id',$order['id'])->where('aid',$aid)
                                    ->inc('refund_fuwu_price',$og_fuwu_price)->update();

                            }
                        }
                    }
                }
                break;
        }
    }

    // 分销商开启门店核销后，对应核销的商品金额自动换算成对应积分赠送到核销管理员
    public static function mendian_hexiao_money_to_score($aid,$umid,$totalprice=0){
        if(getcustom('mendian_hexiao_money_to_score')){
            $admin_set = getAdminSet($aid,'money_to_score,money_to_score_bili,score2money');
            if($admin_set['score2money'] <= 0){
                $admin_set['score2money'] = 1;
            }
            if($admin_set['money_to_score'] && $admin_set['money_to_score_bili'] > 0 && $totalprice > 0 && $umid){

                $tscore = $totalprice/$admin_set['score2money'];
                $send_score = floor($admin_set['money_to_score_bili'] * $tscore / 100);
                if($send_score > 0){
                    \app\common\Member::addscore($aid,$umid,$send_score,'核销奖励');
                }
            }
        }
    }

    /**
     * 商品押金
     * 功能1：https://doc.weixin.qq.com/sheet/e3_AV4AYwbFACwhK9lmw4HTpWYpjlp8K?scode=AHMAHgcfAA0s91tNOVAeYAOQYKALU&tab=lom7cg
     * @author: liud
     * @time: 2025/1/4 上午10:42
     */
    public static function order_product_deposit($aid,$orderid,$paymoney){
        if(getcustom('product_deposit_mode')){
            $shopset = getShopSet($aid);

            if($shopset['product_deposit_mode'] == 0){
                return;
            }

            //商城订单
            if(!$order = Db::name('shop_order')->where('aid',$aid)->where('status','in',[1,2,3])->where('id',$orderid)->find()){
                return;
            }

            $ogsarr = Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select()->toArray();

            $money = 0;
            foreach ($ogsarr as $kk => $vv){
                if($vv['deposit_mode'] == 1){
                    $money += $vv['real_totalmoney'];
                }
            }

            if($money <= 0 ) {
                return;
            }

            Db::startTrans();
            try {
                $member = Db::name('member')->where('id',$order['mid'])->where('aid',$aid)->lock(true)->find();
                if(!$member) {
                    Db::rollback();
                    return;
                }

                $updata = [];
                $after = $member['product_deposit'] + $money;
                $updata['product_deposit'] = $after;
                $up = Db::name('member')->where('id',$order['mid'])->where('aid',$aid)->update($updata);

                $logdata = [
                    'aid' => $aid,
                    'mid' => $order['mid'],
                    'money' => $money,
                    'createtime' => time(),
                    'orderid' => $order['id'],
                    'withdrawaltime' => time() + 86400 * $shopset['product_deposit_mode_withdrawalday'],
                ];

                Db::name('product_deposit_log')->insertGetId($logdata);

                Db::commit();
            }catch (\Exception $e) {
                Db::rollback();
                Log::write('order_product_deposit error line:'.__LINE__.' msg:'.$e->getMessage(),'error');
            }
        }
    }

    //处理商城订单退款退还积分、优惠券、抵扣值等操作
    public static function dealShoprefundReturn($aid,$order){
        //积分抵扣的返还
        if ($order['scoredkscore'] > 0) {
            \app\common\Member::addscore($aid, $order['mid'], $order['scoredkscore'], '订单退款返还');
        }
        if ($order['givescore2'] > 0) {
            \app\common\Member::addscore($aid, $order['mid'], -$order['givescore2'], '订单退款扣除');
        }
        //扣除消费赠送积分
        \app\common\Member::decscorein($aid,'shop',$order['id'],$order['ordernum'],'订单退款扣除消费赠送');
        //查询后台是否开启退还已使用的优惠券
        $return_coupon = getShopSet($aid,'return_coupon');
        //优惠券抵扣的返还
        if ($return_coupon && $order['coupon_rid']) {
            \app\common\Coupon::refundCoupon($aid,$order['mid'], $order['coupon_rid'],$order);
            //Db::name('coupon_record')->where('aid', $aid)->where('mid', $order['mid'])->where('id', 'in', $order['coupon_rid'])->update(['status' => 0, 'usetime' => '']);
        }
        //元宝返回
        if (getcustom('pay_yuanbao',$aid) && $order['is_yuanbao_pay'] == 1 && $order['total_yuanbao'] > 0) {
            \app\common\Member::addyuanbao($aid, $order['mid'], $order['total_yuanbao'], '订单退款返还');
        }
        if ($order['givescore2'] > 0) {
            \app\common\Member::addscore($aid, $order['mid'], -$order['givescore2'], '订单退款扣除');
        }
        if(getcustom('money_dec',$aid)){
            if($order['dec_money']>0){
                \app\common\Member::addmoney($aid,$order['mid'],$order['dec_money'],t('余额').'抵扣返回，订单号: '.$order['ordernum']);
            }
        }
        if(getcustom('extend_supply_center')){
            //返回平台余额
            if($order['aid'] != 1 && $order['source'] == 'supply_center' && $order['allsecond_price']> 0 && $order['admin_money_status'] == 1){
                \app\common\Admin::addmoney($order['aid'],$order['allsecond_price'],'商城商品订单退款返回，订单号：'.$order['ordernum']);
            }
        }
        if(getcustom('yx_invite_cashback',$aid)){
            //取消邀请返现
            \app\custom\OrderCustom::cancel_invitecashbacklog($aid,$order,'订单退款');
        }
        //退款退还佣金
        if(getcustom('commission_orderrefund_deduct')){
            \app\common\Fenxiao::refundFenxiao($aid,$order['id'],'shop');
        }
        if(getcustom('member_goldmoney_silvermoney',$aid)){
            //返回银值抵扣
            if($order['silvermoneydec']>0){
                $res = \app\common\Member::addsilvermoney($aid,$order['mid'],$order['silvermoneydec'],t('银值').'抵扣返回，订单号: '.$order['ordernum'],$order['ordernum']);
            }
            //返回金值抵扣
            if($order['goldmoneydec']>0){
                $res = \app\common\Member::addgoldmoney($aid,$order['mid'],$order['goldmoneydec'],t('金值').'抵扣返回，订单号: '.$order['ordernum'],$order['ordernum']);
            }
        }
        if(getcustom('member_dedamount',$aid)){
            //返回抵抗金抵扣
            if($order['dedamount_dkmoney']>0){
                $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'shop','opttype'=>'return'];
                \app\common\Member::adddedamount($aid,$order['bid'],$order['mid'],$order['dedamount_dkmoney'],'抵扣金抵扣返回，订单号: '.$order['ordernum'],$params);
            }
        }
        if(getcustom('member_shopscore')){
            //返回产品积分抵扣
            if($order['shopscore']>0 && $order['shopscore_status'] == 1){
                $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'shop'];
                \app\common\Member::addshopscore($aid,$order['mid'],$order['shopscore'],t('产品积分').'扣返回，订单号: '.$order['ordernum'],$params);
            }
        }
        if(getcustom('deposit')){
            //计次券 应该返回次数
            if($order['water_coupon_rid']){
                $couponrecord_list = Db::name('coupon_record')->where('aid',$aid)->where('mid',$order['mid'])->where('id','in',$order['water_coupon_rid'])->select()->toArray();
                $water_coupon_num_array = explode(',',$order['water_coupon_num']);
                foreach($couponrecord_list as $key=>$couponrecord){
                    $water_coupon_num = $water_coupon_num_array[$key];//对应的数量
                    $used_count = $couponrecord['used_count'] - $water_coupon_num;
                    $update =[
                        'status' => 0,
                        'used_count'=> $used_count <=0?0:$used_count
                    ];
                    Db::name('coupon_record')->where('aid',$aid)->where(['mid'=>$order['mid'],'id'=>$couponrecord['id']])->update($update);
                    //核销记录删除
                    Db::name('hexiao_order')->where('aid',$aid)->where('ordernum',$order['ordernum'])->where('orderid',$couponrecord['id'])->limit($water_coupon_num)->delete();
                }
            }
        }
        if(getcustom('score_account2')){
            //返回红包抵扣
            $hongbaoparams=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'shop'];
            if($order['usehongbao']>0){
                \app\common\Member::addhongbao($aid,$order['mid'],$order['usehongbao'],t('红包').'抵扣返回，订单号: '.$order['ordernum'],$order['bid'],0,0,$hongbaoparams);
            }

            //扣除消费赠送红包
            $givelog = Db::name('member_hongbao_log')->where('aid',$aid)->where('paygive',1)->where('hongbao','>',0)->where($hongbaoparams)->select()->toArray();
            $hongbaoparams[] = ['canminus' => true];
            foreach($givelog as $k => $v){
                \app\common\Member::addhongbao($aid,$order['mid'],-$v['hongbao'],'订单退款扣除，订单号: '.$order['ordernum'],$order['bid'],0,0,$hongbaoparams);
            }
        }
    }

    //统一处理商城订单退款后操作
    public static function dealShoprefundAfter($aid,$bid,$orderid,$order,$refund_id,$prolist){

        //      //积分抵扣的返还
        //      if($order['scoredkscore'] > 0){
        //          \app\common\Member::addscore($aid,$order['mid'],$order['scoredkscore'],'订单退款返还');
        //      }
        //      //优惠券抵扣的返还
        //      if($order['coupon_rid'] > 0){
        //          Db::name('coupon_record')->where('aid',$aid)->where(['mid'=>$order['mid'],'id'=>$order['coupon_rid']])->update(['status'=>0,'usetime'=>'']);
        //      }

        if (getcustom('cefang') && $aid == 2) { //定制1 订单对接 同步到策方
            $order['status'] = 4;
            \app\custom\Cefang::api($order);
        }
        if(getcustom('erp_wangdiantong')){
            $reog = Db::name('shop_refund_order_goods')->where('refund_orderid', $refund_id)->where('wdt_status',1)->select()->toArray();
            if($reog) {
                $c = new \app\custom\Wdt($aid, $bid);
                $data['id'] = $refund_id;
                $c->orderRefund($order, $data, $reog);
            }
        }
        if(getcustom('transfer_order_parent_check')) {
            //订单退款减分销数据统计的单量
            \app\common\Fenxiao::decTransferOrderCommissionTongji($aid, $order['mid'], $order['id'], 2);
        }
        \app\common\Order::order_close_done($aid,$orderid,'shop');
    }

    //处理商城订单已支付状态下直接退款
    public static function dealShopOrderRefund($order,$reason = ''){
        if(getcustom('douyin_groupbuy') || getcustom('supply_zhenxin') || getcustom('shop_giveorder') || getcustom('supply_yongsheng')){
            if(!$order || $order['status']!=1) return ['status'=>0,'msg'=>'状态不符'];
            $countrefund = 0+Db::name('shop_refund_order')->where('orderid',$order['id'])->where('aid',$order['aid'])->whereIn('refund_status',[1,4])->count('id');
            if($countrefund) return ['status'=>0,'msg'=>'有退款申请'];

            $aid = $order['aid'];
            $bid = $order['bid'];
            $orderid = $order['id'];
            $refund_money = $order['totalprice'] - $order['refund_money'];

            try {
                Db::startTrans();
                $data = [
                    'aid' => $order['aid'],
                    'bid' => $order['bid'],
                    'mdid'=> $order['mdid']??0,
                    'mid' => $order['mid'],
                    'orderid'  => $order['id'],
                    'ordernum' => $order['ordernum'],
                    'refund_type' => 'refund',
                    'refund_ordernum' => '' . date('ymdHis') . rand(100000, 999999),
                    'refund_money' => $refund_money,
                    'refund_reason'=> $reason ,
                    'refund_pics' => '',
                    'createtime'  => time(),
                    'refund_time' => time(),
                    'refund_status' => 2,
                    'platform' => '',
                ];
                if(getcustom('pay_money_combine')){
                    //处理余额组合支付退款
                    $res = \app\custom\OrderCustom::deal_refund_combine($order,$refund_money);
                    if($res['status'] == 1){
                        $data['refund_combine_money']  = $res['refund_combine_money'];//退余额部分
                        $data['refund_combine_wxpay']  = $res['refund_combine_wxpay'];//退微信部分
                        $data['refund_combine_alipay'] = $res['refund_combine_alipay'];//退支付宝部分
                    }else{
                        return $res;
                    }
                }
                if(getcustom('erp_wangdiantong')) {
                    $data['wdt_status'] = $order['wdt_status'];
                }
                $refund_id = Db::name('shop_refund_order')->insertGetId($data);
                if ($order['fromwxvideo'] == 1) {
                    \app\common\Wxvideo::aftersaleadd($order['id'], $refund_id);
                }
                if($data['refund_money'] > 0) {
                    $is_refund = 1;
                    if(getcustom('shop_product_fenqi_pay')){
                        if($order['is_fenqi'] == 1){
                            $rs = \app\common\Order::fenqi_refund($order,$data['refund_money'], $reason);
                            if($rs['status']==0){
                                return ['status'=>0,'msg'=>$rs['msg']];
                            }
                            $is_refund = 0;
                        }
                    }
                    if($is_refund){
                        $params = [];
                        $params['refund_order'] = $data;
                        if(getcustom('pay_money_combine')){
                            //如果是组合支付，退款需要判断余额、微信、支付宝退款部分
                            if($order['combine_money']>0 && ($order['combine_wxpay']>0 || $order['combine_alipay']>0)){
                                //refund_combine 1 走shop_refund_order 退款;2 走shop_order 退款
                                $params['refund_combine'] = 1;
                            }
                        }
                        $rs = \app\common\Order::refund($order, $data['refund_money'], $reason,$params);
                        if ($rs['status'] == 0) {
                            if($order['balance_price'] > 0){
                                $order2 = $order;
                                $order2['totalprice']= $order2['totalprice'] - $order2['balance_price'];
                                $order2['ordernum']  = $order2['ordernum'].'_0';
                                $rs = \app\common\Order::refund($order2,$data['refund_money'],$reason);
                                if($rs['status']==0){
                                    Db::name('shop_refund_order')->where('id', $refund_id)->delete();
                                    return ['status'=>0,'msg'=>$rs['msg']];
                                }
                            }else{
                                Db::name('shop_refund_order')->where('id', $refund_id)->delete();
                                return ['status'=>0,'msg'=>$rs['msg']];
                            }
                        }
                    }
                    
                }
                $prolist = Db::name('shop_order_goods')->where('orderid', $orderid)->select()->toArray();
                foreach ($prolist as $item) {
                    $refund_num2   = $item['num']- $item['refund_num'];
                    $refund_money2 = $refund_num2 * $item['real_totalprice'] / $item['num'];
                    $od = [
                        'aid' => $order['aid'],
                        'bid' => $order['bid'],
                        'mid' => $order['mid'],
                        'orderid'  => $order['id'],
                        'ordernum' => $order['ordernum'],
                        'refund_orderid'  => $refund_id,
                        'refund_ordernum' => $data['refund_ordernum'],
                        'refund_num'   => $refund_num2,
                        'refund_money' => $refund_money2 ,
                        'ogid'  => $item['id'],
                        'proid' => $item['proid'],
                        'name'  => $item['name'],
                        'pic'   => $item['pic'],
                        'procode'=> $item['procode'],
                        'ggid'   => $item['ggid'],
                        'ggname' => $item['ggname'],
                        'cid'    => $item['cid'],
                        'cost_price' => $item['cost_price'],
                        'sell_price' => $item['sell_price'],
                        'createtime' => time()
                    ];
                    if(getcustom('erp_wangdiantong')) {
                        $od['wdt_status'] = $item['wdt_status'];
                    }
                    Db::name('shop_refund_order_goods')->insertGetId($od);
                    Db::name('shop_order_goods')->where('aid', $aid)->where('id', $item['id'])->inc('refund_num', $refund_num2)->update();


                    Db::name('shop_guige')->where('aid', $aid)->where('id', $item['ggid'])->update(['stock' => Db::raw("stock+" . $refund_num2), 'sales' => Db::raw("sales-" . $refund_num2)]);
                    Db::name('shop_product')->where('aid', $aid)->where('id', $item['proid'])->update(['stock' => Db::raw("stock+" . $refund_num2), 'sales' => Db::raw("sales-" . $refund_num2)]);
                    if(getcustom('extend_exchange_card_product_pickuptime')){
                        if($item['pickuptime']){
                            Db::name('shop_product_pickuptime')->where('proid',$item['proid'])->where('pickuptime',$item['pickuptime'])->where('aid',$aid)->inc('stock',$refund_num2)->update();
                        }
                    }

                    Db::name('shop_order')->where('id', $order['id'])->where('aid', $aid)->update(['status' => 4,'closetime'=>time(), 'refund_status' => 2, 'refund_money' =>$order['totalprice']]);
                    Db::name('shop_order_goods')->where('orderid', $order['id'])->where('aid', $aid)->update(['status' => 4,'closetime'=>time()]);

                    if (getcustom('guige_split')) {
                        \app\model\ShopProduct::addlinkstock($item['proid'], $item['ggid'], $refund_num2);
                    }

                    //统一处理退还佣金、积分、优惠券、抵扣值等返还操作
                    self::dealShoprefundReturn($aid,$order);
                }

                //统一处理处理商城订单退款后操作
                self::dealShoprefundAfter($aid,$bid,$orderid,$order,$refund_id,$prolist);

                Db::commit();
            } catch (\Exception $e) {
                Log::write([
                    'file' => __FILE__ . ' L' . __LINE__,
                    'function' => __FUNCTION__,
                    'error' => $e->getMessage(),
                ]);
                Db::rollback();
                return ['status'=>0,'msg'=>'提交失败,请重试'];
            }

            $refund_money = $data['refund_money'];
            //退款成功通知
            $tmplcontent = [];
            $tmplcontent['first'] = '您的订单已经完成退款，¥'.$refund_money.'已经退回您的付款账户，请留意查收。';
            $tmplcontent['remark'] = $reason.'，请点击查看详情~';
            $tmplcontent['orderProductPrice'] = $refund_money.'元';
            $tmplcontent['orderProductName'] = $order['title'];
            $tmplcontent['orderName'] = $order['ordernum'];
            $tmplcontentNew = [];
            $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
            $tmplcontentNew['thing2'] = $order['title'];//商品名称
            $tmplcontentNew['amount3'] = $refund_money;//退款金额
            \app\common\Wechat::sendtmpl($aid,$order['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('pages/my/usercenter',$aid),$tmplcontentNew);
            //订阅消息
            $tmplcontent = [];
            $tmplcontent['amount6'] = $refund_money;
            $tmplcontent['thing3'] = $order['title'];
            $tmplcontent['character_string2'] = $order['ordernum'];

            $tmplcontentnew = [];
            $tmplcontentnew['amount3'] = $refund_money;
            $tmplcontentnew['thing6'] = $order['title'];
            $tmplcontentnew['character_string4'] = $order['ordernum'];
            \app\common\Wechat::sendwxtmpl($aid,$order['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

            //短信通知
            $member = Db::name('member')->where('id',$order['mid'])->find();
            if($member['tel']){
                $tel = $member['tel'];
            }else{
                $tel = $order['tel'];
            }
            \app\common\Sms::send($aid,$tel,'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$refund_money]);
            return ['status'=>1,'msg'=>'已退款成功'];
        }
    }

    // 门店店长核销返佣
    public static function dianzhangCommission($aid=0,$order=[]){
        $mendian = Db::name('mendian')->where('aid',$aid)->where('id',$order['mdid'])->find();
        if($mendian && $mendian['dianzhang'] && $mendian['dianzhang_bili'] > 0){
            $oglist = Db::name('shop_order_goods')->where(['aid'=>$aid,'orderid'=>$order['id']])->select()->toArray();
            $ogids = [];
            if($oglist){
                foreach ($oglist as $og){
                    $ogids[] = $og['id'];
                }
            }
            $givecommission = dd_money_format($mendian['dianzhang_bili'] * 0.01 * $order['totalprice']);
            if($givecommission > 0){
                \app\common\Member::addcommission($aid,$mendian['dianzhang'],0,$givecommission,'店长分佣奖励');
            }
        }
    }

    // 同一会员订单合并
    public static function orderMerge($aid,$order,$status){
        // 普通订单
        $where = [];
        $where['aid'] = $aid;
        $where['bid'] = $order['bid'];
        $where['mid'] = $order['mid'];
        $where['status'] = 0;
        $where['freight_type'] = $order['freight_type'];//配送方式
        $where['freight_id'] = $order['freight_id'];
        $where['mdid'] = $order['mdid'];
        $where['linkman'] = $order['linkman'];
        // 同一收货地址
        $where['area'] = $order['area'];
        $where['address'] = $order['address'];
        $info = Db::name('shop_order_merge')->where($where)->find();

        $is_new = 0;
        if($info){
            // 判断订单状态，是否有发货收货的
            $shop_order = Db::name('shop_order')->where('aid',$aid)->where('id','in',$info['orderids'])->where('status','in',[2,3])->find();
            if($shop_order){
                Db::name('shop_order_merge')->where('aid',$aid)->where('id',$info['id'])->update(['status'=>1]);  
                $is_new = 1;
            }else{
                $update = [];
                $update['orderids'] = $info['orderids'].','.$order['id'];
                $update['ordernums'] = $info['ordernums'].','.$order['ordernum'];
                $update['totalprice'] = dd_money_format($info['totalprice']+$order['totalprice']);
                $update['product_price'] = dd_money_format($info['product_price']+$order['product_price']);
                Db::name('shop_order_merge')->where('aid',$aid)->where('id',$info['id'])->update($update); 
            }
        }else{
            $is_new = 1;
        }

        if($is_new == 1){
            $data = [];
            $data['aid'] = $aid;
            $data['bid'] = $order['bid'];
            $data['mid'] = $order['mid'];
            $data['orderids'] = $order['id'];
            $data['ordernums'] = $order['ordernum'];
            $data['status'] = 0;
            $data['freight_type'] = $order['freight_type'];//配送方式
            $data['freight_id'] = $order['freight_id'];
            $data['linkman'] = $order['linkman'];
            $data['area'] = $order['area'];
            $data['address'] = $order['address'];
            $data['totalprice'] = $order['totalprice'];
            $data['product_price'] = $order['product_price'];
            $data['mdid'] = $order['mdid'];
            $data['tel'] = $order['tel'];
            $data['freight_text'] = $order['freight_text'];
            $data['createtime'] = time();
            Db::name('shop_order_merge')->insert($data);
        }
    }
    
    //订单支付完成或退款，更新团队业绩
    

    //购物返现
    public static function dealcashback($aid,$order,$oglist,$member,$type="collect"){
        if($oglist && $member){
            //购物返现
            $bid = $order['bid'];
            if(getcustom('yx_cashback_yongjin',$aid) || getcustom('yx_cashback_business_product',$aid)){
                //定制总后台添加多商户商品
                $bid = 0;
            }
            $where = [];
            $where[] = ['aid','=',$aid];
            $where[] = ['bid','=',$bid];
            $where[] = ['starttime','<',$order['paytime']];
            $where[] = ['endtime','>',$order['paytime']];
            if(getcustom('yx_cashback_stop')){
                $where[] = ['status','=',1];
            }
            if(getcustom('yx_cashback_sendtype')){
                //付款后还是确认收货时发放
                if($type=="collect"){
                    $where[] = ['sendtype','=',2];
                }else if($type=="pay"){
                    $where[] = ['sendtype','=',1];
                }
            }
            $cashbacklist = Db::name('cashback')->where($where)->order('sort desc')->select()->toArray();
            $allreal_totalprice = 0;//实际消费

            //返现类型 1、余额 2、佣金 3、积分 小数位数
            $money_weishu = 2;$commission_weishu = 2;$score_weishu = 0;
            if(getcustom('member_money_weishu',$aid)){
                $money_weishu = getAdminSet($aid, 'member_money_weishu');
            }
            if(getcustom('fenhong_money_weishu',$aid)){
                $commission_weishu = getAdminSet($aid, 'fenhong_money_weishu');
            }
            if(getcustom('score_weishu',$aid)){
                $score_weishu = getAdminSet($aid, 'score_weishu');
            }
            if(getcustom('product_chinaums_subsidy')){
                $adminSet = getAdminSet($order['aid']);
            }
            foreach($oglist as $og){
                $real_totalprice = $og['real_totalmoney'];
                $allreal_totalprice += $real_totalprice;
                $proField = 'id,cid';
                if(getcustom('product_chinaums_subsidy')){
                    $proField .= ',name,brand_id,category_code,barcode';
                }
                $product = Db::name('shop_product')->where('id',$og['proid'])->field($proField)->find();
                if($product && $cashbacklist){
                    foreach($cashbacklist as $v){

                        $gettj = explode(',',$v['gettj']);
                        if(!in_array('-1',$gettj) && !in_array($member['levelid'],$gettj)){ //不是所有人
                            continue;
                        }

                        if($v['fwtype']>=3){
                            //其他类型不适应
                            continue;
                        }

                        if($v['fwtype']==2){//指定商品可用
                            $productids = explode(',',$v['productids']);
                            if(!in_array($product['id'],$productids)){
                                continue;
                            }
                        }

                        if($v['fwtype']==1){//指定类目可用
                            $categoryids = explode(',',$v['categoryids']);
                            $cids = explode(',',$product['cid']);
                            $clist = Db::name('shop_category')->where('pid','in',$categoryids)->select()->toArray();
                            foreach($clist as $vc){
                                $categoryids[] = $vc['id'];
                                $cate2 = Db::name('shop_category')->where('pid',$vc['id'])->find();
                                $categoryids[] = $cate2['id'];
                            }
                            if(!array_intersect($cids,$categoryids)){
                                continue;
                            }
                        }

                        $back_money = 0;//固定返现金额
                        if(getcustom('yx_cashback_type')){
                            //返现方式 1：按照比例 2：固定金额
                            if($v['back_type_method'] == 2){
                                $back_money = $v['back_money'];
                            }
                        }
                        //如果返现利率大于0
                        if($v['back_ratio']>0 || $back_money > 0){
                            //计算返现
                            $back_price = $v['back_ratio']*$real_totalprice/100;
                            if(getcustom('yx_cashback_type')){
                                if($v['back_type_method'] == 2){
                                    $back_price = $back_money * $og['num'];
                                }
                            }

                            //返现类型 1、余额 2、佣金 3、积分
                            if($v['back_type'] == 1 ){
                                $back_price = dd_money_format($back_price,$money_weishu);
                            }else if($v['back_type']== 2){
                                $back_price = dd_money_format($back_price,$commission_weishu);
                            }else if($v['back_type'] == 3){
                                $back_price = dd_money_format($back_price,$score_weishu);
                            }

                            $return_type = 0;//发放类型 0：立即发放 1、自定义 2、阶梯 5、递减
                            if(getcustom('yx_cashback_time',$aid) || getcustom('yx_cashback_stage',$aid)){
                                $return_type = $v['return_type'];
                            }

                            $og['ordertype'] = 'shop';
                            $cashback_mid = $order['mid'];
                            if(getcustom('yx_cashback_pid',$aid)){
                                if($v['cashback_pid']==1){
                                    //返现给下单人的直推上级
                                    $cashback_mid = $member['pid']?:0;
                                    if(!$cashback_mid){
                                        //没有上级不发放了
                                        continue;
                                    }
                                }
                            }
							if(getcustom('yx_cashback_pid_jiantui',$aid)){
								if($v['cashback_pid'] == 2){
									//上级
									$cashback_mid = $member['pid']?:0;
									if(!$cashback_mid){
										continue;
									}
									//上上级
									$cashback_mid = Db::name('member')->where('id',$cashback_mid)->value('pid');
									if(!$cashback_mid){
										continue;
									}
								}
							}
                            //记录参与的会员
                            $map = ['aid'=>$order['aid'],'mid'=>$cashback_mid,'cashback_id'=>$v['id'],'pro_id'=>$og['proid'],'type'=>'shop'];
                            if(getcustom('yx_cashback_decay') && $v['return_type'] == 5){
                                $map['decay_back_status'] = [1, 3];
                            }
                            $cashback_member_check = Db::name('cashback_member')->where($map)->find();
                            //返现额度倍数
                            $goods_multiple_max = 0;
                            if(getcustom('cashback_max',$aid)){
                                $goods_multiple_max = $v['goods_multiple_max'];
                            }
                            //计算最高返现数量，有额度倍数按额度倍数处理，没有倍数按返现比例处理
                            if($goods_multiple_max>0){
                                $cashback_money_max = $og['sell_price'] * $goods_multiple_max * $og['num'];
                            }else{
                                $cashback_money_max = $og['sell_price'] * $v['back_ratio']/100 * $og['num'];
                            }
                            if(getcustom('yx_cashback_type')){
                                if($v['back_type_method'] == 2){
                                    $cashback_money_max = $back_money * $og['num'];
                                }
                            }
                            if(getcustom('yx_cashback_decay')  && $v['return_type'] == 5){
                                $cashback_money_max = $real_totalprice;
                            }
                            if(!$cashback_member_check){
                                $cashback_member = [];
                                $cashback_member['aid'] = $order['aid'];
                                $cashback_member['mid'] = $cashback_mid;
                                $cashback_member['cashback_id'] = $v['id'];
                                $cashback_member['pro_id'] = $og['proid'];
                                $cashback_member['pro_num'] = $og['num'];

                                $cashback_member['cashback_money_max'] = $cashback_money_max;
                                //$cashback_member['cashback_money']   = $back_price;
                                $cashback_member['back_type']          = $v['back_type'];
                                $cashback_member['type']               = 'shop';
                                $cashback_member['create_time']        = time();
                                if(getcustom('yx_cashback_pid',$aid)) {
                                    $cashback_member['order_mid'] = $order['mid'];
                                }
                                $cashback_member['ogid'] = $og['id'];
                                if(getcustom('yx_cashback_decay') && $return_type == 5) {
                                    $cashback_member['orderid'] = $order['id'];
                                    $cashback_member['back_after'] = $cashback_money_max;
                                    $cashback_member['decay_back_status'] = 1;
                                }
                                $insert = Db::name('cashback_member')->insert($cashback_member);
                                $cashback_member_check = Db::name('cashback_member')->where('aid',$order['aid'])->where('mid',$order['mid'])->where(['cashback_id'=>$v['id'],'pro_id'=>$og['proid'],'type'=>'shop'])->find();
                            }else{
                                $cashback_member = [];
                                if(getcustom('yx_cashback_decay') && $return_type == 5) {
                                    $cashback_member['back_after'] = $cashback_member_check['back_after'] + $cashback_money_max;
                                }
                                Db::name('cashback_member')->where('id',$cashback_member_check['id'])->inc('pro_num',$og['num'])->update();
                                $cashback_member['cashback_money_max']  = $cashback_member_check['cashback_money_max'] + $cashback_money_max;

                                Db::name('cashback_member')->where('id',$cashback_member_check['id'])->update($cashback_member);
                            }

                            //开启限额
                            $cashback_max = 0;
                            if(getcustom('cashback_max',$aid)){
                                $cashback_max = 1;
                            }
                            //开启选择受益人
                            $cashback_receiver = 0;
                            if(getcustom('cashback_receiver',$aid)){
                                $cashback_receiver = 1;
                            }

                            if(!$return_type){
                                //受益人限额仅限单个商品可用
                                if($cashback_receiver || $cashback_max){
                                    if($back_price){
                                        //判定受益人的方式1
                                        if($v['receiver_type'] == 1){
                                            //判定是否限额
                                            if($v['back_type'] == 1 ){
                                                $cashback_num = $cashback_member_check['cashback_money'];
                                            }else if($v['back_type'] == 2){
                                                $cashback_num = $cashback_member_check['commission'];
                                            }else if($v['back_type'] == 3){
                                                $cashback_num = $cashback_member_check['score'];
                                            }

                                            if(getcustom('cashback_max',$aid)){
                                                if($v['goods_multiple_max'] > 0){
                                                    if($cashback_member_check['cashback_money_max'] > $cashback_num){
                                                        //最大可追加金额
                                                        $cashback_money_max = $cashback_member_check['cashback_money_max'] - $cashback_num;
                                                        if($cashback_money_max < $back_price){
                                                            $back_price = $cashback_money_max;
                                                        }
                                                    }else{
                                                        $back_price = 0;
                                                    }
                                                }
                                            }
                                        }elseif($v['receiver_type'] ==2){//参与活动的人
                                            //查询参与活动的所有人发放佣金
                                            $res_code = self::cashbackMemerDo($order['aid'],$order['mid'],$v,$og,$back_price);
                                            $back_price = 0;
                                        }
                                    }
                                }

                                if($back_price>0){
                                    $params = [];
                                    if(getcustom('yx_cashback_expiration')){
                                        if($v['expire_days'] > 0){
                                            //计算奖励到期时间
                                            $params['expire_time'] = strtotime("+{$v['expire_days']} day", time());
                                        }
                                    }
                                    if(getcustom('yx_cashback_parent_jiangli')){
                                        //send_money需要按比例拆分给推荐人
                                        $send_parent_money = 0;//推荐人奖励金额
                                        $send_pid = 0; //推荐人ID
                                        $parent_back_ratio =$v['parent_back_ratio'];
                                        if($parent_back_ratio> 0 ){
                                            $parent_back_ratio = $parent_back_ratio>100?100:$parent_back_ratio;
                                            $send_pid = Db::name('member')->where('aid',$aid)->where('id',$order['mid'])->value('pid');
                                            if($send_pid){
                                                $send_parent_money =dd_money_format( $back_price * $parent_back_ratio*0.01);
                                                $back_price =  $back_price - $send_parent_money;
                                            }
                                        }
                                    }
                                    if($v['back_type'] == 1 ){
                                        \app\common\Member::addmoney($aid,$cashback_mid,$back_price,$v['name'],0,'','',$params);
                                        if(getcustom('yx_cashback_parent_jiangli')){
                                            if($send_pid && $send_parent_money > 0){
                                                $p_remark = $v['name'].'，推荐人奖励';
                                                \app\common\Member::addmoney($aid,$send_pid,$send_parent_money,$p_remark,0,'','',$params);
                                            }
                                        }
                                        //累计到参与人统计表
                                        Db::name('cashback_member')->where('id',$cashback_member_check['id'])->inc('cashback_money',$back_price)->update();
                                        if(getcustom('yx_cashback_parent_jiangli')){
                                            if($send_pid && $send_parent_money > 0) {
                                                $parent_cashback_member_check = Db::name('cashback_member')->where('aid', $aid)->where('mid', $send_pid)->where(['cashback_id' => $v['id'], 'pro_id' => $cashback_member_check['pro_id'], 'type' => $cashback_member_check['type']])->where('from_cashback_member_id',$cashback_member_check['id'])->find();
                                                //存当前返现的推荐人的返现记录
                                                if(!$parent_cashback_member_check){
                                                    $cashback_member = [];
                                                    $cashback_member['aid']          = $aid;
                                                    $cashback_member['mid']          = $send_pid;
                                                    $cashback_member['cashback_id']  = $v['id'];
                                                    $cashback_member['back_type']    = $v['back_type'];
                                                    $cashback_member['pro_id']       = $cashback_member_check['pro_id'];
                                                    $cashback_member['pro_num']      = $cashback_member_check['pro_num'];;
                                                    $cashback_member['type']         = $cashback_member_check['type'];
                                                    $cashback_member['cashback_money']         = $send_parent_money;
                                                    $cashback_member['cashback_money_max'] = 0;
                                                    $cashback_member['create_time']        = time();
                                                    $cashback_member['from_cashback_member_id']        = $cashback_member_check['id'];
                                                    $insert = Db::name('cashback_member')->insert($cashback_member);
                                                }else{
                                                    Db::name('cashback_member')->where('id',$parent_cashback_member_check['id'])->inc('cashback_money',$send_parent_money)->update();
                                                }
                                            }
                                        }
                                    }else if($v['back_type'] == 2){
                                        \app\common\Member::addcommission($aid,$cashback_mid,$order['mid'],$back_price,$v['name'],1,'',0,0,0,$params);
                                        if(getcustom('yx_cashback_parent_jiangli')){
                                            if($send_pid && $send_parent_money > 0){
                                                $p_remark = $v['name'].'，推荐人奖励';
                                                \app\common\Member::addcommission($aid,$send_pid,$order['mid'],$send_parent_money,$p_remark,1,'',0,0,0,$params);
                                            }
                                        }
                                        //累计到参与人统计表
                                        Db::name('cashback_member')->where('id',$cashback_member_check['id'])->inc('commission',$back_price)->update();
                                        if(getcustom('yx_cashback_parent_jiangli')){
                                            if($send_pid && $send_parent_money > 0) {
                                                $parent_cashback_member_check = Db::name('cashback_member')->where('aid', $aid)->where('mid', $send_pid)->where(['cashback_id' => $v['id'], 'pro_id' => $cashback_member_check['pro_id'], 'type' => $cashback_member_check['type']])->where('from_cashback_member_id',$cashback_member_check['id'])->find();
                                                //存当前返现的推荐人的返现记录
                                                if(!$parent_cashback_member_check){
                                                    $cashback_member = [];
                                                    $cashback_member['aid']          = $aid;
                                                    $cashback_member['mid']          = $send_pid;
                                                    $cashback_member['cashback_id']  = $v['id'];
                                                    $cashback_member['back_type']    = $v['back_type'];
                                                    $cashback_member['pro_id']       = $cashback_member_check['pro_id'];
                                                    $cashback_member['pro_num']      = $cashback_member_check['pro_num'];;
                                                    $cashback_member['type']         = $cashback_member_check['type'];
                                                    $cashback_member['commission']         = $send_parent_money;
                                                    $cashback_member['cashback_money_max'] = 0;
                                                    $cashback_member['create_time']        = time();
                                                    $cashback_member['from_cashback_member_id']        = $cashback_member_check['id'];
                                                    $insert = Db::name('cashback_member')->insert($cashback_member);
                                                }else{
                                                    Db::name('cashback_member')->where('id',$parent_cashback_member_check['id'])->inc('commission',$send_parent_money)->update();
                                                }
                                            }
                                        }
                                    }else if($v['back_type'] == 3){
                                        \app\common\Member::addscore($aid,$cashback_mid,$back_price,$v['name'],'',0,0,1,$params);
                                        if(getcustom('yx_cashback_parent_jiangli')){
                                            if($send_pid && $send_parent_money > 0){
                                                $p_remark = $v['name'].'，推荐人奖励';
                                                \app\common\Member::addscore($aid,$send_pid,$send_parent_money,$p_remark,'',0,0,1,$params);
                                            }
                                        }
                                        //累计到参与人统计表
                                        Db::name('cashback_member')->where('id',$cashback_member_check['id'])->inc('score',$back_price)->update();
                                        if(getcustom('yx_cashback_parent_jiangli')){
                                            if($send_pid && $send_parent_money > 0) {
                                                $parent_cashback_member_check = Db::name('cashback_member')->where('aid', $aid)->where('mid', $send_pid)->where(['cashback_id' => $v['id'], 'pro_id' => $cashback_member_check['pro_id'], 'type' => $cashback_member_check['type']])->where('from_cashback_member_id',$cashback_member_check['id'])->find();
                                                //存当前返现的推荐人的返现记录
                                                if(!$parent_cashback_member_check){
                                                    $cashback_member = [];
                                                    $cashback_member['aid']          = $aid;
                                                    $cashback_member['mid']          = $send_pid;
                                                    $cashback_member['cashback_id']  = $v['id'];
                                                    $cashback_member['back_type']    = $v['back_type'];
                                                    $cashback_member['pro_id']       = $cashback_member_check['pro_id'];
                                                    $cashback_member['pro_num']      = $cashback_member_check['pro_num'];;
                                                    $cashback_member['type']         = $cashback_member_check['type'];
                                                    $cashback_member['score']         = $send_parent_money;
                                                    $cashback_member['cashback_money_max'] = 0;
                                                    $cashback_member['create_time']        = time();
                                                    $cashback_member['from_cashback_member_id']        = $cashback_member_check['id'];
                                                    $insert = Db::name('cashback_member')->insert($cashback_member);
                                                }else{
                                                    Db::name('cashback_member')->where('id',$parent_cashback_member_check['id'])->inc('score',$send_parent_money)->update();
                                                }
                                            }
                                        }
                                    }
                                    if(getcustom('yx_cashback_time',$aid) || getcustom('yx_cashback_stage',$aid)){
                                        //直接发放
                                        \app\custom\OrderCustom::deal_first_cashback($aid,$cashback_mid,$back_price,$og,$v,0,'shop',$order['mid']);
                                    }
                                    //写入发放日志
                                    \app\custom\OrderCustom::cashbackMemerDoLog($order['aid'],$cashback_mid,$v,$og,$back_price,$order['mid']);
                                    if(getcustom('yx_cashback_parent_jiangli')){
                                        if($send_pid && $send_parent_money){
                                            \app\custom\OrderCustom::cashbackMemerDoLog($order['aid'],$send_pid,$v,$og,$send_parent_money,'推荐人奖励');
                                        }
                                    }
                                }
                            }elseif($return_type==4){//叠加递减
                                if(getcustom('yx_cashback_addup_return')){
                                    if($back_price > 0){
                                        \app\custom\OrderCustom::cashbackAddup($aid,$cashback_mid,$v['id'],$back_price,'购物返现'); 
                                    }
                                }
                            }elseif($return_type==5){//递减返现
                                if(getcustom('yx_cashback_decay',$aid)){
                                    \app\custom\OrderCustom::deal_decay_cashback($v,$cashback_member_check['id']);
                                }
                            }else{
                                if($back_price>0){
                                    if(getcustom('yx_cashback_time',$aid) || getcustom('yx_cashback_stage',$aid)){
                                        //处理自定义第一次发放
                                        //处理受益人是参与人
                                        if($cashback_receiver == 1 && $v['receiver_type'] ==2){
                                            //查询参与活动的所有人发放佣金
                                            $res_code = self::cashbackMemerDo($order['aid'],$order['mid'],$v,$og,$back_price,$return_type);
                                        }else{
                                            \app\custom\OrderCustom::deal_first_cashback($aid,$cashback_mid,$back_price,$og,$v,$return_type,'shop',$order['mid']);
                                        }
                                    }
                                }
                            }
                        }

                        if(getcustom('yx_cashback_time_tjspeed',$aid)){
                            //给上级、上上级加速
                            if($member['pid']>0 && $real_totalprice>0){
                                \app\custom\OrderCustom::deal_cashbackspeed($member,$real_totalprice,$v);
                            }
                        }
                    }
                }

                if(getcustom('product_chinaums_subsidy') && $og['subsidy_id'] && $og['cred_frozen_no']){
                    //国补订单核销
                    $product['brand_name'] = Db::name('shop_brand')->where('id',$product['brand_id'])->value('name');
                    $subsidy = new \app\custom\ChinaumsSubsidy($og['aid']);
                    $subsidyRecord = Db::name('chinaums_subsidy_apply')->where('aid',$og['aid'])->where('id',$og['subsidy_id'])->find();
                    $confirmRes = $subsidy->qualificationConfirm($order,$product,$og,$subsidyRecord,$adminSet);
                    if($confirmRes['respCode'] == '000000'){
                        Db::name('chinaums_subsidy_apply')->where('id',$og['subsidy_id'])->update(['status'=>5]); //已核销
                    }
                }
            }
            if(getcustom('yx_cashback_time_teamspeed',$aid)){
                //团队业绩达标加速
                if($member['pid']>0 && $allreal_totalprice>0){
                    \app\custom\OrderCustom::deal_cashbackteamspeed($member,$allreal_totalprice);
                }
            }
        }
    }

    //定时返回所有
    public static function deal_decreturnAll(){
        if(getcustom('maidan_money_dec') || getcustom('member_dedamount') || getcustom('pay_money_combine_maidan') || getcustom('member_shopscore') || getcustom('score_account2')){
            $admin = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
            if($admin){
                foreach($admin as $v){
                    $aid = $v['id'];
                    self::deal_decreturn($aid,0,0,1);
                    if(getcustom('maidan_new')){
                        self::deal_decreturn($aid,0,0,1,'maidan_new');
                    }
                }
            }
        }
    }

    //进入买单页面时，返还那些待支付的抵扣金
    public static function deal_decreturn($aid,$bid=0,$mid=0,$opttype=0,$ordertype='maidan'){
        if(getcustom('maidan_money_dec') || getcustom('pay_money_combine_maidan') || getcustom('member_shopscore') || getcustom('score_account2')){
            self::deal_maidanstaydec($aid,'',$mid,['opttype'=>$opttype,'ordertype'=>$ordertype]);
        }
        if(getcustom('member_dedamount')){
            $params=['paytype'=>$ordertype,'opttype'=>$opttype,'ordertype'=>$ordertype,'opttype'=>'return'];
            \app\common\Member::deal_staydecdedamount($aid,'',$mid,'买单未支付抵扣金抵扣返回',$params);
        }
    }

    //处理买单待返回抵扣
    private static function deal_maidanstaydec($aid,$bid=0,$mid=0,$params=['ordernum'=>'','opttype'=>0,'ordertype'=>'maidan']){
        $ordertype = $params['ordertype']??'maidan';

        //处理返回的抵扣记录
        $where = [];
        $where[] = ['aid','=',$aid];
        if($bid ===0 || $bid>0){
            $where[] = ['bid','=',$bid];
        }
        if($mid){
            $where[] = ['mid','=',$mid];
        }
        $ordernum = $params['ordernum']??0;
        if($ordernum){
            $where[] = ['ordernum','=',$ordernum];
        }
        $where[] = ['status','=',0];

        $opttype = $params['opttype']??0;
        if($opttype == 1){
            //一个小时前
            $endtime = time()-3600;
            $where[] = ['createtime','<=',$endtime];
        }

        $where2 = '';
        if(getcustom('maidan_money_dec')){
            $where2 = ' dec_money>0 ';//余额抵扣
        }

        if(getcustom('pay_money_combine_maidan')){
            if($where2){
                $where2 .= ' or combine_money>0 ';
            }else{
                $where2 = ' combine_money>0 ';
            }
        }

        if(getcustom('member_shopscore')){
            if($ordertype == 'maidan'){
                if($where2){
                    $where2 .= ' or (shopscore>0 and shopscore_status = 1) ';
                }else{
                    $where2 = ' (shopscore>0 and shopscore_status = 1) ';
                }
            }
        }
        if(getcustom('score_account2')){
            if($where2){
                $where2 .= ' or usehongbao>0 ';
            }else{
                $where2 = ' usehongbao > 0';
            }
        }
        if(!$where2) return;//若无查询条件，则停止

        $orders = Db::name($ordertype.'_order')->where($where)->where($where2)->order('id asc')->select()->toArray();

        if($orders){
            foreach($orders as $lv){
                $up = Db::name($ordertype.'_order')->where('id',$lv['id'])->where('status',0)->update(['status'=>-1]);
                if($up){
                    if(getcustom('maidan_money_dec')){
                        if($lv['dec_money'] && $lv['dec_money']>0){
                            //余额抵扣
                            $remark = '买单未支付'.t('余额').'抵扣返回';
                            $res = \app\common\Member::addmoney($aid,$lv['mid'],$lv['dec_money'],$remark.',订单号：'.$lv['ordernum']);
                            if($res && $res['status'] == 1){
                                Db::name($ordertype.'_order')->where('id',$lv['id'])->update(['dec_money'=>0]);
                            }
                        }
                    }

                    if(getcustom('pay_money_combine_maidan')){
                        //余额组合支付
                        if($lv['combine_money'] && $lv['combine_money']>0){
                            $remark = '买单未支付'.t('余额').'付款返回';
                            $res2 = \app\common\Member::addmoney($aid,$lv['mid'],$lv['combine_money'],$remark.',订单号：'.$lv['ordernum']);
                            if($res2 && $res2['status'] == 1){
                                Db::name($ordertype.'_order')->where('id',$lv['id'])->update(['combine_money'=>0]);
                            }
                        }
                    }

                    if(getcustom('member_shopscore')){
                        //产品积分抵扣
                        if($lv['shopscore'] && $lv['shopscore']>0  && $lv['shopscore_status'] == 1){
                            $params=['orderid'=>$lv['id'],'ordernum'=>$lv['ordernum'],'paytype'=>$ordertype];
                            $remark = '买单未支付抵扣返回';
                            $res3 = \app\common\Member::addshopscore($aid,$lv['mid'],$lv['shopscore'],$remark.',订单号：'.$lv['ordernum'],$params);
                            if($res3 && $res3['status'] == 1){
                                Db::name($ordertype.'_order')->where('id',$lv['id'])->update(['shopscore'=>0]);
                            }
                        }
                    }
                    if(getcustom('score_account2')){
                        //返回红包抵扣
                        if($lv['usehongbao'] && $lv['usehongbao']>0){
                            $params=['orderid'=>$lv['id'],'ordernum'=>$lv['ordernum'],'paytype'=>$ordertype];
                            \app\common\Member::addhongbao($aid,$lv['mid'],$lv['usehongbao'],t('红包').'抵扣返回，订单号: '.$lv['ordernum'],$lv['bid'],0,0,$params);
                        }
                    }

                }
            }
            unset($lv);
        }
    }

    //处理预约时间
    public static function dealyytime($yy_time,$begintime){
        $yybegintime = '';//开始时间
        $yyendtime = '';//结束时间
        //判断是否有年月字段
        if(mb_strpos($yy_time,'年') || mb_strpos($yy_time,'月')){
            //是否是时间段范围
            if(strpos($yy_time,'-') || strpos($yy_time,'~')){
                if(strpos($yy_time,'-')){
                    $yytimeArr = explode('-',$yy_time);
                }else{
                    $yytimeArr = explode('~',$yy_time);
                }

                //判断是否有年字段
                $yeartime = '';
                if(!mb_strpos($yy_time,'年')){
                    $yeartime = date('Y年',$begintime);
                }
                $yybegintime = $yeartime.$yytimeArr[0];
                $yyendtime   = $yeartime.$yytimeArr[1];

                //判断结束时间是否有年字段
                if(!mb_strpos($yyendtime,'年')){
                    //获取开始时间年字段
                    $yearpos = mb_strpos($yybegintime,'年');
                    $yyendtime1 = mb_substr($yybegintime,0,$yearpos+1);

                    //判断开始时间是否有月字段
                    if(!mb_strpos($yyendtime,'月')){
                        //获取开始时间年月字段
                        $yybegintimeArr = explode(' ',$yybegintime);
                        $yyendtime2 = $yybegintimeArr[0];
                        $yyendtime = $yyendtime2.' '.$yyendtime;
                    }else{
                        $yyendtime = $yyendtime1.$yyendtime;
                    }
                }
            }else{
                //判断是否有年字段
                if(!mb_strpos($yy_time,'年')){
                    //判断是否有月份字段
                    if(!mb_strpos($yy_time,'月')){
                        $yybegintime = $yyendtime = date('Y年m月',$begintime).$yy_time;
                    }else{
                        $yybegintime = $yyendtime = date('Y年',$begintime).$yy_time;
                    }
                }else{
                    $yybegintime = $yyendtime = $yy_time;
                }
            }
        }else{
            $yybegintime = $yyendtime = $yy_time;
        }
        
        if(mb_strpos($yybegintime,'年') || mb_strpos($yybegintime,'月')){
            $yybegintime = preg_replace(['/年|月/','/日/'],['-',''],$yybegintime);
        }
        $yybegintime = strtotime($yybegintime);
        if(mb_strpos($yyendtime,'年') || mb_strpos($yyendtime,'月')){
            $yyendtime = preg_replace(['/年|月/','/日/'],['-',''],$yyendtime);
        }
        $yyendtime = strtotime($yyendtime);

        return ['yybegintime'=>$yybegintime,'yyendtime'=>$yyendtime];
    }

    public static function dealDedamountZtreward($aid,$orderid,$order,$type,$sysset=[]){
        if(getcustom('member_dedamount',$aid)){
            if(!$sysset){
                $field = 'dedamount_fenxiao_ztreward,dedamount_fenxiao_ztreward_ratio';
                if(getcustom('fenhong_money_weishu',$aid)){
                    $field .= ',fenhong_money_weishu';
                }
                $sysset = getAdminSet($aid, $field);
            }
            //抵扣金直推奖
            if($sysset && $sysset['dedamount_fenxiao_ztreward'] && $sysset['dedamount_fenxiao_ztreward_ratio']>0){
                //根据抵扣金直推奖比例计算奖励，查询所有此订单减少的抵扣金
                $dedamountlogs = Db::name('member_dedamountlog')->where('ordernum',$order['ordernum'])->where('mid',$order['mid'])->where('paytype',$type)->where('dedamount','<',0)->where('orderid',0)->where('type',2)->where('aid',$aid)->select()->toArray();
                if($dedamountlogs){
                    foreach($dedamountlogs as $dedamountlog){
                        if($dedamountlog['pid']<=0) continue;//无上级跳过

                        //查询减少来源的记录
                        $plog = Db::name('member_dedamountlog')->where('id',$dedamountlog['pid'])->find();
                        if(!$plog) continue;//无上级记录跳过

                        //查询是商家，还是分享者
                        $pmid = 0;
                        if($plog['bid']){
                            $pmid = Db::name('admin_user')->where('bid',$plog['bid'])->where('isadmin','>',0)->where('aid',$aid)->value('mid');
                            $remark1 = '用户购买商品使用抵扣金奖励';
                            if($type == 'maidan'){
                                $remark1 = '用户买单付款使用抵扣金奖励';
                            }
                        }else if($plog['from_mid']){
                            $pmid = $plog['from_mid'];
                            $remark1 = t('下级').'购买商品使用抵扣金奖励';
                            if($type == 'maidan'){
                                $remark1 = t('下级').'买单付款使用抵扣金奖励';
                            }
                        }
                        if($pmid){
                            $countmember = Db::name('member')->where('id',$pmid)->where('aid',$aid)->count('id');
                            if($countmember){
                                //计算让利佣金
                                $commission = -$dedamountlog['dedamount'] * $sysset['dedamount_fenxiao_ztreward_ratio']/100;
                                $commission_weishu = 2;
                                if(getcustom('fenhong_money_weishu',$aid)){
                                    $commission_weishu = $sysset['fenhong_money_weishu'];
                                }
                                $commission = dd_money_format($commission,$commission_weishu);
                                if($commission>0){
                                    $data_c = ['aid'=>$aid,'mid'=>$pmid,'frommid'=>$order['mid'],'orderid'=>$orderid,'ogid'=>0,'type'=>$type,'commission'=>$commission,'score'=>0,'remark'=>$remark1,'createtime'=>time()];
                                    if($type == 'maidan'){
                                        $data_c['status'] = 1;
                                        $data_c['endtime']= time();
                                    }
                                    $id = Db::name('member_commission_record')->insertGetId($data_c);
                                    if($type == 'maidan' && $id){
                                        \app\common\Member::addcommission($aid,$pmid,$order['mid'],$commission,$remark1);
                                    }
                                }
                            }
                        }
                    }
                    unset($dedamountlog);
                }
            }
        }
    }
    
    //查询支付订单，处理是否是商家支付问题
    public static function dealIsbusinesspay($aid,$order,$type=''){
        $isbusinesspay = false;//是否是商家支付
        if(!$order) return $isbusinesspay;
        $bid = $order['bid']??0;
        if($bid && $bid>0){
            $where = [];
            $where[] = ['ordernum','=',$order['ordernum']];
            if($type){
                $where[] = ['type','=',$type];
            }
            $where[] = ['aid','=',$aid];
            $field = 'id,bid,ordernum,isbusinesspay';
            if(getcustom('pay_daifu')) $field .= ',paymid,pid';
            $payorder = Db::name('payorder')->where($where)->field($field)->find();
            if($payorder){
                if($payorder['isbusinesspay']) $isbusinesspay = true;
                if(getcustom('pay_daifu')){
                    if(!$isbusinesspay){
                        //查询是否是代付
                        $paymid = $payorder['paymid']??0;
                        if($paymid && $paymid>0){
                            $daifuPayorder = Db::name('payorder')->where('pid',$payorder['id'])->where('mid',$paymid)->where('status',1)->where('aid',$aid)->order('id desc')->field('id,bid,ordernum,isbusinesspay')->find();
                            if($daifuPayorder && $daifuPayorder['isbusinesspay']) $isbusinesspay = true;
                        }
                    }
                }
            }
        }
        return $isbusinesspay;
    }

    //改价后重新计算分销
    public static function editShopOrderCommission($aid,$orderid){
        /****************************1、重新计算分销***********************************/
        $sysset = getAdminSet($aid);
        $order = Db::name('shop_order')->where('id',$orderid)->find();
        $ordermid = $order['mid'];
        $member = Db::name('member')->where('id',$order['mid'])->find();
        //是否是复购
        $hasordergoods = Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$order['mid'])->where('status','in','1,2,3')->find();
        if($hasordergoods){
            $isfg = 1;
        }else{
            $isfg = 0;
        }
        $istc1 = 0; //设置了按单固定提成时 只将佣金计算到第一个商品里
        $istc2 = 0;
        //先退回之前计算的提成
        Db::name('member_commission_record')
            ->where('aid',$aid)
            ->where('type','shop')
            ->where('orderid',$order['id'])
            ->where('status',0)
            ->update(['status'=>2]);
        $levelList = Db::name('member_level')->where('aid', $aid)->column('*','id');
        $agleveldata = $levelList[$member['levelid']];
        $og_list = Db::name('shop_order_goods')->where('orderid',$order['id'])->select()->toArray();
        foreach($og_list as $ogdata){
            $ogid = $ogdata['id'];
            $product = Db::name('shop_product')->where('id',$ogdata['pid'])->find();
            $guige = Db::name('shop_guige')->where('id',$ogdata['ggid'])->find();
            $num = $ogdata['num'];
            //计算佣金的商品金额
            $commission_totalprice = $ogdata['totalprice'];
            if($sysset['fxjiesuantype']==1){ //按成交价格
                $commission_totalprice = $ogdata['real_totalprice'];
            }
            $commission_totalpriceCache = $commission_totalprice;
            if($sysset['fxjiesuantype']==2){ //按销售利润
                $commission_totalprice = $ogdata['real_totalprice'] - $ogdata['cost_price'] * $num;
            }

            if($commission_totalprice < 0) $commission_totalprice = 0;

            $ogupdate = [];
            if($product['commissionset']!=-1){
                $params = [];
                if(getcustom('shop_product_commission_memberset')){
                    //商品分销员ID，若有分销员ID，给分销员及分销员上级发奖
                    $params['procommissionmid']  = $product['procommissionmid']??0;
                }

                $commission_data = \app\common\Fenxiao::fenxiao($sysset,$member,$product,$num,$commission_totalprice,$isfg,$istc1,$istc2,$params);


                if(getcustom('member_level_parent_not_commission')){
                    //定制，购买人上级无任何分销奖励
                    if($product['parent_not_commission_json']){
                        $parent_not_commission = json_decode($product['parent_not_commission_json'],true);
                        if(isset($parent_not_commission[$agleveldata['id']])){
                            if($parent_not_commission[$agleveldata['id']] == -1){//跟随会员等级
                                if($agleveldata['parent_not_commission'] == 1) {
                                    $commission_data = [];
                                }
                            }elseif($parent_not_commission[$agleveldata['id']] == 1){//开启
                                $commission_data = [];
                            }
                        }else{
                            //商品未设置，使用会员等级设置
                            if($agleveldata['parent_not_commission'] == 1) {
                                $commission_data = [];
                            }
                        }
                    }else{
                        //商品未设置，使用会员等级设置
                        if($agleveldata['parent_not_commission'] == 1) {
                            $commission_data = [];
                        }
                    }
                }

                $ogupdate['parent1'] = $commission_data['parent1']??0;
                $ogupdate['parent2'] = $commission_data['parent2']??0;
                $ogupdate['parent1commission'] = $commission_data['parent1commission']??0;
                $ogupdate['parent2commission'] = $commission_data['parent2commission']??0;
                $ogupdate['parent1score'] = $commission_data['parent1score']??0;
                $ogupdate['parent2score'] = $commission_data['parent2score']??0;
                if(getcustom('commission_money_percent')){
                    $ogupdate['parent1money'] = $commission_data['parent1money']??0;
                    $ogupdate['parent2money'] = $commission_data['parent2money']??0;
                }
                if(getcustom('commission_xianjin_percent')){
                    $ogupdate['parent1xianjin'] = $commission_data['parent1xianjin']??0;
                    $ogupdate['parent2xianjin'] = $commission_data['parent2xianjin']??0;
                }

                $istc1 = $commission_data['istc1']??0;
                $istc2 = $commission_data['istc2']??0;
                if(getcustom('commission_butie')){
                    $butie_data = [];
                    $butie_data['parent1commission_butie'] = $commission_data['parent1commission_butie']??0;
                    $butie_data['parent2commission_butie'] = $commission_data['parent2commission_butie']??0;
                }
                if(getcustom('mendian_usercenter')){
                    $ogupdate['totalcommission_pj'] = $commission_data['total_pj'];
                }
                if(getcustom('commission_product_self_buy')){
                    //自购佣金加入order_goods表
                    $ogupdate['selfbuy_commission'] = $commission_data['selfbuy_commission']??0;
                }
            }
            if($ogupdate){
                Db::name('shop_order_goods')->where('id',$ogid)->update($ogupdate);
            }
            $totalcommission = 0;
            if($product['commissionset']!=4){

                if(getcustom('commission_log_remark_custom')){
                    $nickname = Db::name('member')->where('aid',$aid)->where('id',$ordermid)->value('nickname');
                    $nickname = removeEmoj($nickname);
                    if($product['bid'] > 0){
                        $bname = Db::name('business')->where('aid',$aid)->where('id',$product['bid'])->value('name');
                    }else{
                        $bname = getAdminSet($aid, 'name');
                    }
                }
                if($ogupdate['parent1'] && ($ogupdate['parent1commission']>0 || $ogupdate['parent1score']>0 || $ogupdate['parent1money']>0 || $ogupdate['parent1xianjin']>0)){
                    $remrak1 = t('下级').'购买商品奖励';
                    if(getcustom('commission_log_remark_custom')){
                        $remrak1 = t('下级').$nickname.'在'.$bname.'购买'.$product['name'].'消费'.$ogdata['real_totalmoney'].'元';
                    }
                    $parent1_levelid = $commission_data['parent1_levelid']??0;
                    $data_c = ['aid'=>$aid,'mid'=>$ogupdate['parent1'],'frommid'=>$ordermid,'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$ogupdate['parent1commission'],'score'=>$ogupdate['parent1score'],'remark'=>$remrak1,'createtime'=>time(),'levelid'=>$parent1_levelid];
                    $data_c['proid'] = $product['id'];
                    $data_c['level'] = 1;
                    $data_c['real_level'] = $ogupdate['parent1']==$order['mid']?0:1;
                    if(getcustom('commission_butie')){
                        $data_c['butie'] = $butie_data['parent1commission_butie'];
                        $data_c['commission'] = bcsub($ogupdate['parent1commission'],$butie_data['parent1commission_butie'],2);
                    }
                    if(getcustom('pay_huifu_fenzhang')){
                        //如果该分销商已进件 且是商户独立收款，进行分佣使用分账
                        if($product['bid'] > 0){
                            $businessdata = Db::name('business')->where('aid',$aid)->where('id',$product['bid'])->field('huifu_business_status,huifu_send_commission,delay_acct_flag')->find();
                            $huifu_business_status = $businessdata['huifu_business_status'];//汇付独立收款
                            $huifu_send_commission = $businessdata['huifu_send_commission'];//汇付分账发放佣金
                            $delay_acct_flag = $businessdata['delay_acct_flag']; //分账类型 0实时
                            $parent1_huifu_id = Db::name('member')->where('aid',$data_c['aid'])->where('id',$ogupdate['parent1'])->value('huifu_id');
                            if($parent1_huifu_id && $huifu_business_status && $huifu_send_commission==1 && $delay_acct_flag==1)$data_c['to_fenzhang'] = 1;
                        }else{
                            //平台
                            $huifu_send_commission = getAdminSet($aid, 'huifu_send_commission', true);
                            if($huifu_send_commission){
                                $parent1_huifu_id = Db::name('member')->where('aid',$data_c['aid'])->where('id',$ogupdate['parent1'])->value('huifu_id');
                                if($parent1_huifu_id){
                                    $data_c['to_fenzhang'] = 1;
                                }
                            }
                        }
                    }
                    if(getcustom('member_forzengxcommission')){
                        $protypes = [$product['product_type']];
                        if($protypes && $protypes[0] == 10){
                            $data_c['product_type'] = 10;//佣金类商品
                        }
                    }

                    if(getcustom('commission_money_percent')){
                        $data_c['money'] = $ogupdate['parent1money']??0;
                    }
                    if(getcustom('commission_xianjin_percent')){
                        //记录佣金类型，方便后续数据统计
                        $data_c['xianjin'] = $ogupdate['parent1xianjin']??0;
                    }

                    Db::name('member_commission_record')->insert($data_c);
                    $totalcommission += $ogupdate['parent1commission'];
                }
                if($ogupdate['parent2'] && ($ogupdate['parent2commission']>0 || $ogupdate['parent2score']>0 || $ogupdate['parent2money']>0 || $ogupdate['parent2xianjin']>0)){
                    $remrak2 = t('下二级').'购买商品奖励';
                    if(getcustom('commission_log_remark_custom')){
                        $remrak2 = t('下二级').$nickname.'在'.$bname.'购买'.$product['name'].'消费'.$ogdata['real_totalmoney'].'元';
                    }
                    $parent2_levelid = $commission_data['parent2_levelid']??0;
                    $data_c = ['aid'=>$aid,'mid'=>$ogupdate['parent2'],'frommid'=>$ordermid,'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$ogupdate['parent2commission'],'score'=>$ogupdate['parent2score'],'remark'=>$remrak2,'createtime'=>time(),'levelid'=>$parent2_levelid];
                    $data_c['proid'] = $product['id'];
                    $data_c['level'] = 2;
                    $data_c['real_level'] = $ogupdate['parent1']==$order['mid']?1:2;
                    if(getcustom('commission_butie')){
                        $data_c['butie'] = $butie_data['parent2commission_butie'];
                        $data_c['commission'] =  bcsub($ogupdate['parent2commission'],$butie_data['parent2commission_butie'],2);
                    }
                    if(getcustom('pay_huifu_fenzhang')){
                        //如果该分销商已进件 且是商户独立收款，进行分佣使用分账
                        if($product['bid'] > 0){
                            $businessdata = Db::name('business')->where('aid',$aid)->where('id',$product['bid'])->field('huifu_business_status,huifu_send_commission,delay_acct_flag')->find();
                            $huifu_business_status = $businessdata['huifu_business_status'];//汇付独立收款
                            $huifu_send_commission = $businessdata['huifu_send_commission'];//汇付分账发放佣金
                            $delay_acct_flag = $businessdata['delay_acct_flag']; //分账类型 0实时
                            $parent2_huifu_id = Db::name('member')->where('aid',$data_c['aid'])->where('id',$ogupdate['parent2'])->value('huifu_id');
                            if($parent2_huifu_id && $huifu_business_status && $huifu_send_commission==1 && $delay_acct_flag==1)$data_c['to_fenzhang'] = 1;
                        }else{
                            //平台
                            $huifu_send_commission = getAdminSet($aid, 'huifu_send_commission', true);
                            if($huifu_send_commission){
                                $parent1_huifu_id = Db::name('member')->where('aid',$data_c['aid'])->where('id',$ogupdate['parent1'])->value('huifu_id');
                                if($parent1_huifu_id){
                                    $data_c['to_fenzhang'] = 1;
                                }
                            }
                        }
                    }
                    if(getcustom('member_forzengxcommission')){
                        if($protypes && $protypes[0] == 10){
                            $data_c['product_type'] = 10;//佣金类商品
                        }
                    }
                    if(getcustom('commission_money_percent')){
                        $data_c['money'] = $ogupdate['parent2money']??0;
                    }
                    if(getcustom('commission_xianjin_percent')){
                        //记录佣金类型，方便后续数据统计
                        $data_c['xianjin'] = $ogupdate['parent2xianjin']??0;
                    }
                    Db::name('member_commission_record')->insert($data_c);
                    $totalcommission += $ogupdate['parent2commission'];
                }

                if(getcustom('commission_product_self_buy')){
                    //自购佣金加入佣金记录
                    if($commission_data['selfbuy_commission']>0 && $ordermid){
                        $data_selfbuy = ['aid'=>$aid,'mid'=>$ordermid,'frommid'=>$ordermid,'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$commission_data['selfbuy_commission'],'remark'=>'自购佣金','createtime'=>time()];
                        $data_selfbuy['proid'] = $product['id'];
                        $data_selfbuy['level'] = 1;
                        $data_selfbuy['real_level'] = 1;
                        Db::name('member_commission_record')->insert($data_selfbuy);
                    }
                }

                if(getcustom('buy_selectmember')){
                    $checkmemid = $order['checkmemid'];
                }
                if($checkmemid && $commission_totalprice > 0){
                    $checkmember = Db::name('member')->where('aid',$aid)->where('id',$checkmemid)->find();
                    if($checkmember){
                        $buyselect_commission = $levelList[$checkmember['levelid']]['buyselect_commission'];
                        $checkmemcommission = $buyselect_commission * $commission_totalprice * 0.01;
                        $data_c = ['aid'=>$aid,'mid'=>$checkmember['id'],'frommid'=>$ordermid,'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$checkmemcommission,'score'=>0,'remark'=>'购买商品时指定奖励','createtime'=>time()];
                        $data_c['proid'] = $product['id'];
                        $data_c['level'] = 1;
                        $data_c['real_level'] = 1;
                        Db::name('member_commission_record')->insert($data_c);
                    }
                }
            }

            if(getcustom('product_commission_mid')){
                if($product['commission_mid']){ //商品指定会员佣金奖励
                    $commission_mid = json_decode($product['commission_mid'],true);
                    $commission_mid = array_filter($commission_mid);
                    foreach($commission_mid as $kcm=>$vcm){
                        $money=0;
                        if($vcm['mid'] && ($vcm['percent']>0 || $vcm['money']>0)){
                            if($vcm['percent']>0) $money += $commission_totalprice*$vcm['percent']/100;
                            $money += $vcm['money'] * $num;
                            $money = round($money,2);
                            if($money > 0){
                                $data_c = ['aid'=>$aid,'mid'=>$vcm['mid'],'frommid'=>$ordermid,'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$money,'score'=>0,'remark'=>$vcm['name'],'createtime'=>time()];
                                $data_c['proid'] = $product['id'];
                                $data_c['level'] = 1;
                                $data_c['real_level'] = 1;
                                Db::name('member_commission_record')->insert($data_c);
                            }
                        }
                    }
                }
            }
        }

    }
    public static function formatOrderMoney($amount, $mode = 1){
        if(!is_array($amount)){
            return formatMoney($amount,$mode);
        }
        else{
            foreach ($amount as $k => $item){
                if(!is_array($item)){
                    //一维数组
                    $moneyArr = ['totalprice','product_price','freight_price','invoice_money','scoredk_money','leveldk_money','manjian_money','coupon_money','discount_money_admin',
                        'cuxiao_money','discount_rand_money','up_floor_fee','deposit_totalprice','water_coupon_money'];
                    if(getcustom('product_presell')){
                        $moneyArr[] = 'presell_earnest_money';//预售定金金额
                        $moneyArr[] = 'presell_swell_money';//膨胀抵扣金额
                    }
                    if(in_array($k,$moneyArr)){
                        $amount[$k] = formatMoney($item,$mode);
                    }
                }
                else{
                    //二维数组
                    if(isset($item['totalprice'])) $amount[$k]['totalprice'] = formatMoney($item['totalprice'],$mode);
                    if(isset($item['product_price'])) $amount[$k]['product_price'] = formatMoney($item['product_price'],$mode);
                    if(isset($item['freight_price'])) $amount[$k]['freight_price'] = formatMoney($item['freight_price'],$mode);
                    if(isset($item['invoice_money'])) $amount[$k]['invoice_money'] = formatMoney($item['invoice_money'],$mode);
                    if(isset($item['scoredk_money'])) $amount[$k]['scoredk_money'] = formatMoney($item['scoredk_money'],$mode);
                    if(isset($item['leveldk_money'])) $amount[$k]['leveldk_money'] = formatMoney($item['leveldk_money'],$mode);
                    if(isset($item['manjian_money'])) $amount[$k]['manjian_money'] = formatMoney($item['manjian_money'],$mode);
                    if(isset($item['coupon_money'])) $amount[$k]['coupon_money'] = formatMoney($item['coupon_money'],$mode);
                    if(isset($item['discount_money_admin'])) $amount[$k]['discount_money_admin'] = formatMoney($item['discount_money_admin'],$mode);
                    if(isset($item['cuxiao_money'])) $amount[$k]['cuxiao_money'] = formatMoney($item['cuxiao_money'],$mode);
                    if(isset($item['discount_rand_money'])) $amount[$k]['discount_rand_money'] = formatMoney($item['discount_rand_money'],$mode);
                    if(isset($item['up_floor_fee'])) $amount[$k]['up_floor_fee'] = formatMoney($item['up_floor_fee'],$mode);
                    if(isset($item['deposit_totalprice'])) $amount[$k]['deposit_totalprice'] = formatMoney($item['deposit_totalprice'],$mode);
                    if(isset($item['water_coupon_money'])) $amount[$k]['water_coupon_money'] = formatMoney($item['water_coupon_money'],$mode);
                    if(getcustom('product_presell')){
                        if(isset($item['presell_earnest_money'])) $amount[$k]['presell_earnest_money'] = formatMoney($item['presell_earnest_money'],$mode);
                        if(isset($item['presell_swell_money'])) $amount[$k]['presell_swell_money'] = formatMoney($item['presell_swell_money'],$mode);
                    }
                }
            }
            return $amount;
        }
    }

    //送货单每页行数
    public static function shdLinenum($order_goods,$pagenum = 0,$extraRows = []){
        $order_goods2 = $order_goods;
        $beinum = 1;
        $count = count($order_goods);
        $num = $count + 1;
        if ($pagenum > 0) {
            $beinum = ceil($num / $pagenum);
            $cha = $pagenum - $num;
            if ($beinum > 1) {
                $yunum = $num % $pagenum;
                $cha = $pagenum - ($yunum + 3);
                if ($cha <= 0) {
                    $len = $cha + $pagenum;
                    if ($len > 0) {
                        for ($i = 0; $i < $len; $i++) {
                            $order_goods2[] = [];
                        }
                    }
                } else {
                    for ($i = 0; $i < $cha; $i++) {
                        $order_goods2[] = [];
                    }
                }
            } else {
                if ($cha > 0) {
                    for ($i = 0; $i < $cha; $i++) {
                        $order_goods2[] = [];
                    }
                }
            }
        }

        //固定行
        foreach ($extraRows as $row) {
            $order_goods2[] = $row;
        }

        //分页
        if ($pagenum > 0) {
            if ($beinum > 1) {
                $order_goods3 = array_chunk($order_goods2, $pagenum);
            } else {
                $chunk = $pagenum + 4;
                $order_goods3 = array_chunk($order_goods2, $chunk);
            }
        } else {
            $order_goods3 = [$order_goods2];
        }

        return $order_goods3;
    }

    /**
     * 微信同城自动派单
     * @author: liud
     * @time: 2025/11/5 14:41
     */
    public function autoWxtcPeisong($aid,$orderid,$type='shop_order'){
        if(getcustom('wx_express_intracity')){
            $cargo_type = 99;//物品类型 99 其他

            $psset_where = [];
            $psset_where[] = ['aid','=',$aid];

            $peisong = Db::name('peisong_set')->where($psset_where)->find();

            $order = Db::name($type)->where('id',$orderid)->where('aid',$aid)->find();

            if(!$order) return ['status'=>0,'msg'=>'订单不存在'];
            if($order['status']!=1 && $order['status']!=12) return ['status'=>0,'msg'=>'订单状态不符合'];

            if($peisong['wxtc_status'] != 1){
                return ['status'=>0,'msg'=>'微信同城配送功能未开启'];
            }

            if($order['bid'] == 0){
                if($peisong['wxtc_store_id'] <= 0){
                    return ['status'=>0,'msg'=>'平台未绑定微信配送门店'];
                }

                $wxstore = Db::name('wx_express_intracity_store')->where('aid',$aid)->where('id',$peisong['wxtc_store_id'])->find();
            }else{
                if($peisong['wxtc_status_business'] != 1){
                    return ['status'=>0,'msg'=>'平台未开启商户微信同城配送功能'];
                }

                $binfo = Db::name('business')->where('aid',$aid)->where('id',$order['bid'])->find();

                if($binfo['wxtc_status'] != 1){
                    return ['status'=>0,'msg'=>'商户未开启微信同城配送功能'];
                }
                if($binfo['wxtc_store_id'] <= 0){
                    return ['status'=>0,'msg'=>'商户未绑定微信配送门店'];
                }

                $wxstore = Db::name('wx_express_intracity_store')->where('aid',$aid)->where('id',$binfo['wxtc_store_id'])->find();
            }

            if($wxstore['status'] != 1){
                return ['status'=>0,'msg'=>'微信配送门店(ID:'.$wxstore['id'].')已关闭'];
            }

            if($order['freight_type'] != 2){
                return ['status'=>0,'msg'=>'不是同城配送订单'];
            }

            //是否自动派单
            if($wxstore['auto_dispatch'] != 1){
                return ['status'=>0,'msg'=>'店铺未开启自动派单功能'];
            }

            //查询商品
            $order['item_list'] = Db::name($type.'_goods')->where('orderid',$order['id'])->select()->toArray();

            //查询重量
            $weight_arr = \app\custom\WxExpressIntracity::getweight($aid,$order,$type);//默认一千克

            $order['cargo_weight'] = $weight_arr ? $weight_arr['weight'] : 1000;
            $order['cargo_type'] = $cargo_type ? intval($cargo_type) : 99;
            $order['wx_store_id'] = $wxstore['wx_store_id'] ?? '';

            $order['user_openid'] = Db::name('member')->where('aid',$aid)->where('id',$order['mid'])->value('wxopenid') ?? '';

            $res = \app\custom\WxExpressIntracity::addorder($aid,$order);
            if($res['status'] != 1){
                return ['status'=>0,'msg'=>'操作失败：'.$res['msg']];
            }

            if($order['bid']>0){
                $business = Db::name('business')->field('name,address,tel,logo,longitude,latitude,money')->where('id',$order['bid'])->find();
            }elseif($order['mdid']>0){
                $business = Db::name('mendian')->field('name,address,tel,pic,longitude,latitude,money')->where('id',$order['mdid'])->find();
            }else{
                $business = getAdminSet($order['aid'], 'name,address,tel,logo,longitude,latitude');
            }

            $wxtc_data = $res['data']['data'];

            $service_trans = \app\custom\WxExpressIntracity::service_trans;

            $express_com = '微信同城配送-'.$service_trans[$wxtc_data['service_trans_id']];

            $order['procount'] = Db::name($type.'_goods')->where('orderid',$order['id'])->sum('num');

            $psorderdata = [];
            $psorderdata['aid'] = $order['aid'];
            $psorderdata['bid'] = $order['bid'];
            $psorderdata['mid'] = $order['mid'];
            $psorderdata['orderid'] = $order['id'];
            $psorderdata['ordernum'] = $order['ordernum'];
            $psorderdata['mdid'] = $order['mdid'];
            $psorderdata['createtime'] = time();
            $psorderdata['status'] = 0;
            $psorderdata['type'] = $type;
            $psorderdata['wxtc_wx_store_id'] = $wxtc_data['wx_store_id'];
            $psorderdata['wxtc_wx_order_id'] = $wxtc_data['wx_order_id'];
            $psorderdata['wxtc_service_trans_id'] = $wxtc_data['service_trans_id'];
            $psorderdata['wxtc_fee'] = $wxtc_data['fee'] / 100;
            $psorderdata['wxtc_trans_order_id'] = $wxtc_data['trans_order_id'];
            $psorderdata['wxtc_addorder_notify'] =jsonEncode($wxtc_data);
            $psorderdata['orderinfo'] =  jsonEncode($order);
            $psorderdata['prolist'] = jsonEncode($order['item_list']);
            $psorderdata['binfo'] = jsonEncode($business);

            $psorderid = Db::name('peisong_order')->insertGetId($psorderdata);

            $wxtc_insertdata = [];
            $wxtc_insertdata['aid'] = $order['aid'];
            $wxtc_insertdata['bid'] = $order['bid'];
            $wxtc_insertdata['mid'] = $order['mid'];
            $wxtc_insertdata['poid'] = $psorderid;
            $wxtc_insertdata['createtime'] = time();
            $wxtc_insertdata['orderid'] = $order['id'];
            $wxtc_insertdata['ordernum'] = $order['ordernum'];
            $wxtc_insertdata['cargo_weight'] = $order['cargo_weight'];
            $wxtc_insertdata['cargo_type'] = $order['cargo_type'];
            $wxtc_insertdata['addorder_notify'] = jsonEncode($wxtc_data);
            $wxtc_insertdata['wx_store_id'] = $wxtc_data['wx_store_id'];
            $wxtc_insertdata['wx_order_id'] = $wxtc_data['wx_order_id'];
            $wxtc_insertdata['service_trans_id'] = $wxtc_data['service_trans_id'];
            $wxtc_insertdata['logistic_no'] = $wxtc_insertdata['trans_order_id'] = $wxtc_data['trans_order_id'];
            $wxtc_insertdata['order_status'] = 10000;

            Db::name('peisong_order_wx_express_intracity')->insertGetId($wxtc_insertdata);

            Db::name($type)->where('aid',$aid)->where('id',$orderid)->update(['express_com'=>$express_com,'express_no'=>$wxtc_data['trans_order_id'],'send_time'=>time(),'status'=>2,'wxtc_wx_order_id' => $wxtc_data['wx_order_id']]);
            Db::name($type.'_goods')->where('orderid',$orderid)->where('aid',$aid)->update(['status'=>2]);

            //发货信息录入 微信小程序+微信支付
            if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
                \app\common\Order::wxShipping($aid,$order,$type);
            }
            //\app\common\System::plog('微信同城配送自动派单'.$orderid);
            return ['status'=>1,'msg'=>'操作成功'];
        }
    }

    //确认收货奖励
    public static function orderCollectReward($order,$type='shop'){
        if(empty($order) || empty($type)){
            return false;
        }

        $aid = $order['aid'];
        $mid = $order['mid'];
        $now = time();
        $set = Db::name('order_collect_reward')->where('aid', $aid)->where('start_time', '<=', $now)->where('end_time', '>=', $now)->where('status', 1)->find();
        if(!$set){
            return false;
        }

        $member = Db::name('member')->where('id', $mid)->find();
        if(!$member){
            return false;
        }

        //订单时间
        if($order['createtime'] < $set['start_time'] || $order['createtime'] > $set['end_time']) {
            return false;
        }

        //多商户只支持商城订单;
        if($order['bid'] > 0){
            if($type != 'shop'){
                return false;
            }
            $type = 'businessshop';
        }

        //订单类型
        $orderTypes = explode(',', $set['order_type']);
        if(!in_array($type, $orderTypes)){
            return false;
        }

        //使用平台
        $platform = explode(',', $set['platform']);
        if(!in_array($order['collect_reward_platform'] ?? '', $platform)){
            return false;
        }

        //参与条件
        $gettj = explode(',', $set['gettj']);
        if(!in_array('-1', $gettj) && !in_array($member['levelid'], $gettj)){
            return false;
        }

        //单笔订单金额限制
        $totalprice = bcsub($order['totalprice'], $order['freight_price'], 2); //减去运费
        if($set['min_order_amount'] > 0 && $totalprice < $set['min_order_amount']){
            return false;
        }

        //每日奖励次数限制
        if($set['max_daily_return'] > 0){
            $dailyCount = Db::name('order_collect_reward_record')
                ->where('aid', $aid)
                ->where('mid', $mid)
                ->whereTime('createtime', 'today')
                ->count();
            if($dailyCount >= $set['max_daily_return']){
                return false;
            }
        }

        //每月奖励次数限制
        if($set['max_month_return'] > 0){
            $monthlyCount = Db::name('order_collect_reward_record')
                ->where('aid', $aid)
                ->where('mid', $mid)
                ->whereTime('createtime', 'month')
                ->count();
            if($monthlyCount >= $set['max_month_return']){
                return false;
            }
        }

        //否已存在记录
        $recordExists = Db::name('order_collect_reward_record')->where('orderid', $order['id'])->where('aid', $aid)->find();
        if ($recordExists) return false;

        $reward = 0;
        $reward_type = $set['reward_type'];
        switch ($reward_type) {
            case 1: if ($set['score'] > 0) $reward = $set['score']; break;
            case 2: if (!empty($set['coupon_id'])) $reward = $set['coupon_id']; break;
            case 3: if ($set['money'] > 0) $reward = $set['money']; break;
            case 4: if ($set['commission'] > 0) $reward = $set['commission']; break;
            default: return false;
        }
        if ($reward <= 0) return false;

        try {
            Db::name('order_collect_reward_record')->insert([
                'aid'         => $aid,
                'bid'         => $order['bid'],
                'mid'         => $mid,
                'orderid'     => $order['id'],
                'ordernum'    => $order['ordernum'] ?? '',
                'ordertype'   => $type,
                'reward_type' => $reward_type,
                'reward'      => $reward,
                'ordertime'   => $order['createtime'] ?? 0,
                'createtime'  => $now,
            ]);

            switch ($reward_type) {
                case 1: \app\common\Member::addscore($aid, $mid, $set['score'], '确认收货奖励'); break;
                case 2: \app\common\Coupon::send($aid, $mid, $set['coupon_id']); break;
                case 3: \app\common\Member::addmoney($aid, $mid, $set['money'], '确认收货奖励'); break;
                case 4: \app\common\Member::addcommission($aid, $mid, 0, $set['commission'], '确认收货奖励'); break;
            }
            return true;
        } catch (\Exception $e) {
            \think\facade\Log::error("确认收货奖励异常 | order_id:{$order['id']} | aid:{$aid} | error: " . $e->getMessage());
            return false;
        }
    }

    //好运三连：发放选号机会（商城订单确认收货、买单支付成功），满足条件插入记录，返回记录id；不满足返回false
    public static function luckyThreeChance($order,$type='shop'){
        if(empty($order) || !in_array($type,['shop','maidan']) || empty($order['aid'])){
            return false;
        }
        //Log::info('好运三连 确认收货增加选号机会：'.$type);
        $aid = $order['aid'];
        $mid = $order['mid'];
        $now = time();
        //活动设置：存在且开启，且当前在活动期内
        $set = Db::name('lucky_three_set')->where('aid',$aid)->find();
        if(empty($set) || $set['status'] != 1){
            return false;
        }
        if($now < $set['starttime'] || $now > $set['endtime']){
            return false;
        }
        //参与门槛：订单实付金额(含运费) >= usemoney，0 不限制
        //订单金额减掉已退款的金额 ，是否大于等于usemoney
        $totalprice = $order['totalprice'];
        if($type=='maidan') $totalprice = $order['paymoney'];
        if($set['usemoney'] > 0 && bcsub($totalprice, $order['refund_money'], 2) < $set['usemoney']){
            return false;
        }

        //每单仅一次（按业务类型区分，商城订单与买单的orderid各自自增，会撞号）
        $exists = Db::name('lucky_three_record')->where('aid',$aid)->where('module',$type)->where('orderid',$order['id'])->find();
        if($exists){
            return false;
        }
        try {
            $recordid = Db::name('lucky_three_record')->insertGetId([
                'aid'         => $aid,
                'mid'         => $mid,
                'orderid'     => $order['id'],
                'ordernum'    => $order['ordernum'],
                'order_money' => $totalprice,
                'status'      => 0,
                'createtime'  => $now,
                'module'      => $type,
            ]);
            return $recordid;
        } catch (\Exception $e) {
            \think\facade\Log::error("好运三连发放选号机会异常 | order_id:{$order['id']} | aid:{$aid} | error: " . $e->getMessage());
            return false;
        }
    }

    //统一处理买单订单退款后操作
    public static function dealMaidanrefundAfter($aid,$bid,$orderid,$order,$refund_money=0){
        //是否全部退款
        $allrefund = false;
        //若本次退款金额大于等于总支付金额，则全部退款
        if($refund_money>=$order['paymoney']-$order['refund_money']) {
            $allrefund = true;
        }

        if($order['bid'] > 0 && $refund_money>0){
            //查询增加金额记录
            $log = Db::name('business_moneylog')->where('aid',$order['aid'])->where('bid',$order['bid'])->where('type','maidan')->where('ordernum',$order['ordernum'])->where('money','>',0)->find();
            if($log){
                //查询已退金额记录
                $log_refund_money = Db::name('business_moneylog')->where('aid',$order['aid'])->where('bid',$order['bid'])->where('type','maidan')->where('ordernum',$order['ordernum'])->where('money','<',0)->sum('money');
                $log_can_refund_money = $log['money'] + $log_refund_money;//计算剩余可退金额
                if($log_can_refund_money>0){
                    //若退款金额大于等于剩余可退金额，则全部退款
                    if($refund_money>= $log_can_refund_money){
                        $business_refund_money = $log_can_refund_money;
                    }else{
                        if($allrefund){
                            $business_refund_money = $log_can_refund_money;
                        }else{
                            $business_refund_money = $refund_money;
                        }
                    }
                    if($business_refund_money>0){
                        \app\common\Business::addmoney($order['aid'],$order['bid'],-$business_refund_money,'买单退款，订单号：'.$order['ordernum'],true,'maidan',$order['ordernum']);
                    }
                }
            }
        }

        //扣除消费赠送积分
        \app\common\Member::decscorein($order['aid'],'maidan',$order['id'],$order['ordernum'],'买单订单退款扣除消费赠送');
        
        if(getcustom('gold_bean')){
            \app\common\Member::decgoldbeanin($order['aid'],'maidan',$order['id'],$order['ordernum'],'订单退款扣除消费赠送');
        }
        if(getcustom('business_maidan_give_manager_score')){
            if($order['manager_score'] > 0){
                //退款返还 赠送的积分，可减为负数
                \app\common\Member::addscore($order['aid'],$order['manager_score_mid'],$order['manager_score']*-1,'买单退款，返还商家收款赠送','',$order['bid'],0,1,['canminus'=>true]);
            }
        }

        //退款退还佣金
        if(getcustom('commission_orderrefund_deduct')){
            \app\common\Fenxiao::refundFenxiao($order['aid'],$order['id'],'maidan');
        }

        \app\common\Order::order_close_done($aid,$orderid,'maidan');
        if($allrefund){
            //积分抵扣的返还
            if ($order['decscore'] > 0) {
                \app\common\Member::addscore($order['aid'], $order['mid'], $order['decscore'], '买单订单退款返还');
            }
            //优惠券抵扣的返还
            if ($order['couponrid']) {
                \app\common\Coupon::refundCoupon($order['aid'],$order['mid'], $order['couponrid'],$order);
            }

            if(getcustom('maidan_money_dec')){
                if($order['dec_money']>0){
                    \app\common\Member::addmoney($order['aid'],$order['mid'],$order['dec_money'],'买单订单退款'.t('余额').'抵扣返回，订单号: '.$order['ordernum']);
                }
            }

            if(getcustom('member_dedamount')){
                //返回抵抗金抵扣
                if($order['dedamount_dkmoney']>0){
                    $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'maidan','opttype'=>'return'];
                    \app\common\Member::adddedamount($order['aid'],$order['bid'],$order['mid'],$order['dedamount_dkmoney'],'抵扣金抵扣返回，订单号: '.$order['ordernum'],$params);
                }
            }
            if(getcustom('member_shopscore')){
                //返回产品积分抵扣
                if($order['shopscore']>0 && $order['shopscore_status'] == 1){
                    $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'maidan'];
                    \app\common\Member::addshopscore($order['aid'],$order['mid'],$order['shopscore'],t('产品积分').'扣返回，订单号: '.$order['ordernum'],$params);
                }
            }
            if(getcustom('score_account2')){
                //返回红包抵扣
                $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'maidan'];
                if($order['usehongbao']>0){
                    \app\common\Member::addhongbao($order['aid'],$order['mid'],$order['usehongbao'],t('红包').'抵扣返回，订单号: '.$order['ordernum'],$order['bid'],0,0,$params);
                }

                //扣除消费赠送红包
                $givelog = Db::name('member_hongbao_log')->where('aid',$order['aid'])->where('hongbao','>',0)->where('paygive',1)->where($params)->select()->toArray();
                $params[] = ['canminus' => true];
                foreach($givelog as $k => $v){
                    \app\common\Member::addhongbao($order['aid'],$order['mid'],-$v['hongbao'],'买单订单退款扣除，订单号: '.$order['ordernum'],$order['bid'],0,0,$params);
                }
            }
        }
    }
    //计算平台抽成，包含商品独立设置抽成费率
    public static function calculPlatformFeepercent($aid,$order){
        if(getcustom('pay_huifu_fenzhang')) {
            $oglist = Db::name('shop_order_goods')->where('aid', $aid)->where('orderid', $order['id'])->select()->toArray();
            $binfo = Db::name('business')->where('aid', $aid)->where('id', $order['bid'])->find();
            $duli_choucheng_money = 0; //独立抽成金额
            $duli_money = 0;
            foreach ($oglist as $og) {
                $product = Db::name('shop_product')->where('aid', $aid)->where('id', $og['proid'])->field('feepercent')->find();
                if ($product['feepercent'] != '' && $product['feepercent'] != null && $product['feepercent'] >= 0) {
                    $duli_choucheng_money += $og['real_totalmoney'] * $product['feepercent'] * 0.01;
                    $duli_money += $og['real_totalmoney'];
                }
            }
            //订单总额 - 独立费率的金额 = 剩余使用商户费率的金额
            $platform_choucheng_money = ($order['totalprice'] - $duli_money) * $binfo['feepercent'] * 0.01;
            $business_money = $order['totalprice'] - $duli_choucheng_money - $platform_choucheng_money;
            $total_choucheng_money = $platform_choucheng_money + $duli_choucheng_money;
            return ['platform_choucheng_money' => dd_money_format($total_choucheng_money), 'totalprice' => dd_money_format($order['totalprice']), 'business_price' => $business_money];
        }
    }

    //商城订单操作权限整理
    public static function getOrderHandleAuth($aid,$bid,$auth_data,$shopset=[]){
        if(!$shopset){
            $shopset = getShopSet($aid);
        }
        //1、查看订单详情，默认都有权限
        $show_detail = 1;
        if(getcustom('handle_auth',$aid) || getcustom('gufeng_waimao_custom',$aid)) {
            if ($auth_data != 'all' && !in_array('ShopOrderDetail', $auth_data)) {
                $show_detail = 0;
            }
        }

        //2、查看送货单，默认都有权限
        $show_shd = 1;
        if(getcustom('handle_auth',$aid) || getcustom('gufeng_waimao_custom',$aid)) {
            if ($auth_data != 'all' && !in_array('ShopOrderShd', $auth_data)) {
                $show_shd = 0;
            }
        }

        //3、修改订单，默认只有平台有权限，商户没有权限
        $can_edit = 0;
        if($bid==0){
            $can_edit = 1;
        }
        if(getcustom('handle_auth',$aid) || getcustom('gufeng_waimao_custom',$aid)) {
            if ($auth_data == 'all' || in_array('ShopOrderEdit', $auth_data)) {
                $can_edit = 1;
            }else{
                $can_edit = 0;
            }
        }
        if(getcustom('shoporder_update',$aid)){
            $can_edit = 1;
        }

        //4、改价，默认都有权限
        $changeprice = 1;
        if (getcustom('shoporder_changeprice',$aid)){
            $changeprice = $shopset['changeprice_status'];
        }
        if(getcustom('gufeng_waimao_custom',$aid)){
            //古风外贸定制商家不让修改价格
            if($bid>0){
                $changeprice = 0;
            }
        }

        //5、发货，默认都有权限
        $can_fahuo = 1;
        if(getcustom('handle_auth',$aid) || getcustom('gufeng_waimao_custom',$aid)) {
            if ($auth_data != 'all' && !in_array('ShopOrderSend', $auth_data)) {
                $can_fahuo = 0;
            }
        }
        if($bid > 0){
            $business_sysset = getBusinessSysset($aid);
            if(getcustom('business_shop_order_send_show',$aid)){
                $can_fahuo = $business_sysset['shop_order_send_show'];
            }
        }

        //6、核销，默认都有权限
        $can_hexiao = 1;
        if(getcustom('handle_auth',$aid) || getcustom('gufeng_waimao_custom',$aid)) {
            if ($auth_data != 'all' && !in_array('ShopOrderHexiao', $auth_data)) {
                $can_hexiao = 0;
            }
        }
        if($bid > 0){
            if(getcustom('business_shop_order_hexiao_show',$aid)){
                $can_hexiao = $business_sysset['shop_order_hexiao_show'];
            }
        }
        //7、退款，默认都有权限
        $can_refund = 1;
        if(getcustom('handle_auth',$aid) || getcustom('gufeng_waimao_custom',$aid)) {
            if ($auth_data != 'all' && !in_array('ShopOrderRefund', $auth_data)) {
                $can_refund = 0;
            }
        }
        if(getcustom('saas_business_refund_order',$aid)){
            //控制台设置的商家退款
            if($bid>0){
                $business_refund_order = Db::name('admin')->where('id', $aid)->value('business_refund_order');
                if(!$business_refund_order){
                    $can_refund = 0;
                }
            }
        }
        if (getcustom('shoporder_admin_refund_switch',$aid) && $shopset['order_admin_refund_switch']==0){
            //商城-系统设置-订单后台退款开关
            $can_refund = 0;
        }

        //8、确认收货，默认有权限
        $can_collect = 1;
        if(getcustom('handle_auth',$aid) || getcustom('gufeng_waimao_custom',$aid)){
            if($auth_data!='all' && !in_array('ShopOrderConfirm',$auth_data)){
                $can_collect = 0;
            }
        }

        //9、删除订单，默认都有权限
        $can_del =1;
        if(getcustom('business_del_auth',$aid)){
            if($auth_data == 'all' || in_array('Payorder/logdel',$auth_data)){
                $can_del = 1;
            }else{
                $can_del = 0;
            }
        }
        if(getcustom('handle_auth',$aid) || getcustom('gufeng_waimao_custom',$aid)) {
            if ($auth_data != 'all' && !in_array('ShopOrderDel', $auth_data)) {
                $can_del = 0;
            }
        }
        if(getcustom('shoporder_del_auth',$aid) ) {
            if ($auth_data != 'all' && !in_array('OrderDelAuth', $auth_data)) {
                $can_del = 0;
            }
        }
        //10、把未支付订单改为已支付，只有平台有权限，商户没有权限
        $can_pay = 0;
        if($bid==0){
            $can_pay = 1;
        }
        if (getcustom('shoporder_admin_payorder_switch',$aid) && $shopset['order_admin_payorder_switch']==0){
            $can_pay = 0;
        }


        $auth_set = [
            'show_detail' => $show_detail,//查看订单详情
            'show_shd' => $show_shd,//查看送货单
            'can_edit' => $can_edit,//修改订单
            'changeprice' => $changeprice,//改价
            'can_fahuo' => $can_fahuo,//发货
            'can_hexiao' => $can_hexiao,//核销
            'can_refund' => $can_refund,//退款
            'can_collect' => $can_collect,//确认收货
            'can_del' => $can_del,//删除订单
            'can_pay' => $can_pay,//把未支付订单改为已支付
        ];
        return $auth_set;
    }

    //关闭商城订单
    public static function closeShopOrder($aid,$mid,$post){
        $orderid = intval($post['orderid']);
        $order = Db::name('shop_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->find();
        if(!$order || $order['status']!=0){
            return ['status'=>0,'msg'=>'关闭失败,订单状态错误'];
        }
        if(getcustom('product_presell')){
            //预售商品未支付尾款不能关闭
            if($order['status'] == 0 && $order['presellstatus']==2){
                return ['status'=>0,'msg'=>'关闭失败,订单状态错误'];
            }
        }
        $rs = Db::name('shop_order')->where('id',$orderid)->where('status',0)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
        if(!$rs)  return ['status'=>0,'msg'=>'操作失败'];
        Db::name('shop_order_goods')->where('orderid',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);

        if(getcustom('extend_supply_center')){
            //标记选品中心订单状态
            if($order['source'] == 'supply_center'){
                $center_order = Db::name('supply_center_order')->where('orderid',$order['id'])->where('ordertype','shop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                if($center_order){
                    Db::name('supply_center_order')->where('id',$center_order['id'])->update(['status'=>4,'closetime'=>time()]);
                }
                //$center_product = Db::name('supply_center_product')->where('id',$order['sproid'])->where('aid',$order['aid'])->find();
                if($order['source_source'] == 'supply_qidingdong'){
                    $qidingdong_order = Db::name('supply_qidingdong_order')->where('orderid',$order['id'])->where('ordertype','shop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                    if($qidingdong_order){
                        Db::name('supply_qidingdong_order')->where('id',$qidingdong_order['id'])->update(['status'=>4,'closetime'=>time()]);
                        Db::name('supply_qidingdong_order_goods')->where('orderid',$qidingdong_order['id'])->update(['status'=>4,'closetime'=>time()]);
                    }
                    if(!empty($order['sordernum'])){
                        //取消订单
                        \app\custom\SupplyQidingdong::orderCancel($order['aid'],0,['orderSn'=>$order['sordernum']]);
                    }
                    //返回平台余额
                    if($order['aid'] != 1 && $order['allsecond_price']> 0 && $order['admin_money_status'] == 1){
                        \app\common\Admin::addmoney($aid,$order['allsecond_price'],'商城商品订单关闭返回，订单号：'.$order['ordernum'],'',$order['id'],'shop');
                    }
                }
            }
        }
        //加库存
        $oglist = Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select()->toArray();
        $is_mendian_usercenter = 0;
        if(getcustom('mendian_usercenter') && $order['mdid']){
            $is_mendian_usercenter = 1;
        }
        foreach($oglist as $og){
            if($is_mendian_usercenter==1){
                //门店中心增加门店库存
                \app\custom\MendianUsercenter::addMendianStock($aid,$order['lock_mdid'],$og['proid'],$og['ggid'],$og['num']);
            }
            if($is_mendian_usercenter==0){
                Db::name('shop_guige')->where('aid',$aid)->where('id',$og['ggid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("sales-".$og['num'])]);
                Db::name('shop_product')->where('aid',$aid)->where('id',$og['proid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("sales-".$og['num'])]);
            }
            if(getcustom('extend_exchange_card_product_pickuptime')){
                if($og['pickuptime']){
                    Db::name('shop_product_pickuptime')->where('proid',$og['proid'])->where('pickuptime',$og['pickuptime'])->where('aid',$aid)->inc('stock',$og['num'])->update();
                }
            }
            if(getcustom('guige_split')){
                \app\model\ShopProduct::addlinkstock($og['proid'],$og['ggid'],$og['num']);
            }
            //商品库存为大于0时，上架商品
            if(getcustom('product_delisted_soldout')) {
                $stock_pro = Db::name('shop_product')->where('aid',$aid)->where('id',$og['proid'])->field('stock,status,ischecked')->find();
                if($stock_pro['stock'] > 0 && $stock_pro['status'] == 0 && $stock_pro['ischecked'] == 1){
                    Db::name('shop_product')->where('aid',$aid)->where('id',$og['proid'])->update(['status' =>1]);
                }
            }
            if(getcustom('product_chinaums_subsidy') && $og['subsidy_id'] && $og['cred_frozen_no']){
                $subsidy = new \app\custom\ChinaumsSubsidy($aid);
                $og['auth_code'] = Db::name('chinaums_subsidy_apply')->where('id',$og['subsidy_id'])->value('auth_code');
                $cancelRes = $subsidy->authCodeCancel($og);
                if($cancelRes['respCode'] == '000000'){
                    Db::name('chinaums_subsidy_apply')->where('id',$og['subsidy_id'])->update(['status'=>1]);
                }
            }
            if(getcustom('deposit')) {
                if ($og['deposit_hexiao_num'] > 0) {
                    \app\common\Member::addDeposit($aid, $og['bid'], $og['mid'], $og['deposit_hexiao_num'], $og['deposit_id'], '取消订单解冻' . t('押金'), ['orderid' => $order['id']]);
                }
            }
        }
        //优惠券抵扣的返还
        if($order['coupon_rid']){
            //Db::name('coupon_record')->where('aid',$aid)->where('mid',$mid)->where('id','in',$order['coupon_rid'])->update(['status'=>0,'usetime'=>'']);
            \app\common\Coupon::refundCoupon($aid,$mid,$order['coupon_rid'],$order);
        }
        if(getcustom('money_dec')){
            //返回余额抵扣
            if($order['dec_money']>0){
                \app\common\Member::addmoney($aid,$order['mid'],$order['dec_money'],t('余额').'抵扣返回，订单号: '.$order['ordernum']);
            }
        }
        if(getcustom('pay_money_combine')){
            //返回余额组合支付
            if($order['combine_money']>0){
                $res = \app\common\Member::addmoney($aid,$order['mid'],$order['combine_money'],t('余额').'组合支付返回，订单号: '.$order['ordernum']);
                if($res['status'] ==1){
                    Db::name('shop_order')->where('id',$orderid)->update(['combine_money'=>0]);
                }
            }
        }
        if(getcustom('member_goldmoney_silvermoney')){
            //返回银值抵扣
            if($order['silvermoneydec']>0){
                $res = \app\common\Member::addsilvermoney($aid,$order['mid'],$order['silvermoneydec'],t('银值').'抵扣返回，订单号: '.$order['ordernum'],$order['ordernum']);
            }
            //返回金值抵扣
            if($order['goldmoneydec']>0){
                $res = \app\common\Member::addgoldmoney($aid,$order['mid'],$order['goldmoneydec'],t('金值').'抵扣返回，订单号: '.$order['ordernum'],$order['ordernum']);
            }
        }
        if(getcustom('member_dedamount')){
            //返回抵抗金抵扣
            if($order['dedamount_dkmoney']>0){
                $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'shop','opttype'=>'return'];
                \app\common\Member::adddedamount($aid,$order['bid'],$order['mid'],$order['dedamount_dkmoney'],'抵扣金抵扣返回，订单号: '.$order['ordernum'],$params);
            }
        }
        if(getcustom('member_shopscore')){
            //返回产品积分抵扣
            if($order['shopscore']>0 && $order['shopscore_status'] == 1){
                $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'shop'];
                \app\common\Member::addshopscore($aid,$order['mid'],$order['shopscore'],t('产品积分').'抵扣返回，订单号: '.$order['ordernum'],$params);
            }
        }
        if(getcustom('score_account2')){
            //返回红包抵扣
            if($order['usehongbao']>0){
                $params=['orderid'=>$order['id'],'ordernum'=>$order['ordernum'],'paytype'=>'shop'];
                \app\common\Member::addhongbao($aid,$order['mid'],$order['usehongbao'],t('红包').'抵扣返回，订单号: '.$order['ordernum'],$order['bid'],0,0,$params);
            }
        }
        if(getcustom('deposit')){
            //计次券 应该返回次数
            if($order['water_coupon_rid']){
                $couponrecord_list = Db::name('coupon_record')->where('aid',$aid)->where('mid',$order['mid'])->where('id','in',$order['water_coupon_rid'])->select()->toArray();
                $water_coupon_num_array = explode(',',$order['water_coupon_num']);
                foreach($couponrecord_list as $key=>$couponrecord){
                    $water_coupon_num = $water_coupon_num_array[$key];//对应的数量
                    $used_count = $couponrecord['used_count'] - $water_coupon_num;
                    $update =[
                        'status' => 0,
                        'used_count'=> $used_count <=0?0:$used_count
                    ];
                    Db::name('coupon_record')->where('aid',$aid)->where(['mid'=>$order['mid'],'id'=>$couponrecord['id']])->update($update);
                    //核销记录删除
                    Db::name('hexiao_order')->where('aid',$aid)->where('ordernum',$order['ordernum'])->where('orderid',$couponrecord['id'])->limit($water_coupon_num)->delete();
                }
            }
        }

        if($order['platform'] == 'toutiao'){
            \app\common\Ttpay::pushorder($aid,$order['ordernum'],2);
        }
        if(getcustom('product_supply_chain')){
            if($order['product_type']==7){
                \app\custom\Chain::orderCancel($aid,$order['id']);
            }
        }
        if(getcustom('transfer_order_parent_check')){
            Db::name('transfer_order_parent_check_log')->where('orderid',$orderid)->where('aid',$aid)->where('status',0)->where('hide',0)->update(['status'=>2,'examinetime'=>time()]);

            //关闭订单减分销数据统计的单量
            \app\common\Fenxiao::decTransferOrderCommissionTongji($aid,$mid, $order['id'], 1);
        }
        \app\common\Order::order_close_done($aid,$orderid,'shop');
        return ['status'=>1,'msg'=>'操作成功'];
    }
    //关闭积分订单
    public static function closeScoreshopOrder($aid,$mid,$post){
        $orderid = intval($post['orderid']);
        $order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->find();
        if(!$order || $order['status']!=0){
            return ['status'=>0,'msg'=>'关闭失败,订单状态错误'];
        }
        $rs = Db::name('scoreshop_order')->where('id',$orderid)->where('status',0)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
        if(!$rs)  return ['status'=>0,'msg'=>'操作失败'];
        Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
        if(getcustom('extend_supply_center')){
            //标记选品中心订单状态
            if($order['source'] == 'supply_center'){
                $center_order = Db::name('supply_center_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                if($center_order){
                    Db::name('supply_center_order')->where('id',$center_order['id'])->update(['status'=>4,'closetime'=>time()]);
                }
                //$center_product = Db::name('supply_center_product')->where('id',$order['sproid'])->where('aid',$order['aid'])->find();
                if($order['source_source'] == 'supply_qidingdong'){
                    $qidingdong_order = Db::name('supply_qidingdong_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                    if($qidingdong_order){
                        Db::name('supply_qidingdong_order')->where('id',$qidingdong_order['id'])->update(['status'=>4,'closetime'=>time()]);
                        Db::name('supply_qidingdong_order_goods')->where('orderid',$qidingdong_order['id'])->update(['status'=>4,'closetime'=>time()]);
                    }
                    if(!empty($order['sordernum'])){
                        //取消订单
                        \app\custom\SupplyQidingdong::orderCancel($order['aid'],0,['orderSn'=>$order['sordernum']]);
                    }
                    //返回平台余额
                    if($order['aid'] != 1 && $order['allsecond_price']> 0 && $order['admin_money_status'] == 1){
                        \app\common\Admin::addmoney($order['aid'],$order['allsecond_price'],t('积分').'商品订单关闭返回，订单号：'.$order['ordernum'],'',$order['id'],'scoreshop');
                    }
                }
            }
        }

        //加库存
        $oglist = Db::name('scoreshop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select()->toArray();
        foreach($oglist as $og){
            Db::name('scoreshop_product')->where('aid',$aid)->where('id',$og['proid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("sales-".$og['num'])]);
        }
        \app\common\Order::order_close_done($aid,$orderid,'scoreshop');
        return ['status'=>1,'msg'=>'操作成功'];
    }

    //增加公益积分
    public static function collect_gongyi_score($order){
        if(getcustom('gongyi_score')){
            $aid = $order['aid'];
            $mid = $order['mid'];
            $gongyi_score_ratio= getAdminSet($aid, 'gongyi_score_ratio');
            if($gongyi_score_ratio > 0){
                //按照实付价格 计算公益积分数量 存在小数四舍五入 保留小数点后两位
                $gongyi_score = round($order['totalprice'] * $gongyi_score_ratio / 100,2);
                if($gongyi_score > 0){
                    //增加公益积分
                    $ordernum = substr_replace($order['ordernum'],'****',4,-4);
                    $data                 = [];
                    $data['aid']          = $aid;
                    $data['bid']          = $order['bid'];
                    $data['mid']          = $mid;
                    $data['gongyi_score'] = $gongyi_score;
                    $data['after']        = 0;
                    $data['remark']       = '购买商品增加，订单号: ' . $ordernum;
                    $data['from_mid']     = 0;
                    $data['type']         = 1;//1增加，2扣除
                    $data['status']       = 0;
                    $data['is_cancel']    = 0;
                    $data['uid']          = 0;
                    $data['orderid']      = $order['id'];
                    $data['ordernum']     = $order['ordernum'];
                    $data['createtime']   = time();
                    Db::name('member_gongyiscore_log')->insert($data);
                }
            }
        }
    }

    //云仓增加库存
    public static function cloud_warehouse_add_stock($order,$oglist,$member){
        if(getcustom('cloud_warehouse')) {
            $aid   = $order['aid'];
            $bid   = $order['bid'];
            $mid   = $member['id'];
            $level = Db::name('member_level')->where('aid', $aid)->where('id', $member['levelid'])->find();
            if (empty($level) || $level['cloud_warehouse_status'] == 0) return false;

            foreach ($oglist as $og) {
                $product = Db::name('shop_product')->where('id', $og['proid'])->find();
                if(!$product) continue;
                if($product['cloud_product'] == 0) continue; //是否是云仓商品


                $proid  = $og['proid'];
                $ggid   = $og['ggid'];
                $ggname = $og['ggname'];
                $num    = $og['num'];
                if($num <= 0) continue;

                $name = $product['name'];
                $pic  = $product['pic'];
                $cid  = isset($product['cid']) ? $product['cid'] : '';

                $where   = [];
                $where[] = ['aid', '=', $aid];
                $where[] = ['mid', '=', $mid];
                $where[] = ['proid', '=', $proid];
                $where[] = ['ggid', '=', $ggid];
                $exist = Db::name('cloud_warehouse_stock')->where($where)->find();

                if($exist){
                    Db::name('cloud_warehouse_stock')->where('id', $exist['id'])->update([
                        'name'   => $name,
                        'pic'    => $pic,
                        'cid'    => $cid,
                        'ggname' => $ggname,
                        'stock'  => Db::raw('stock + ' . $num)
                    ]);
                } else {
                    Db::name('cloud_warehouse_stock')->insert([
                        'aid'    => $aid,
                        'bid'    => $bid,
                        'mid'    => $mid,
                        'proid'  => $proid,
                        'name'   => $name,
                        'pic'    => $pic,
                        'cid'    => $cid,
                        'ggid'   => $ggid,
                        'ggname' => $ggname,
                        'stock'  => $num,
                    ]);
                }
            }
            return true;
        }
    }
    
    //获取买单的分销佣金
    public static function getMaidanCommission($aid,$bid,$mid,$fenxiao_paymoney){
        $maidanfenxiao = getAdminSet($aid,'maidanfenxiao');
        $ogdata = [];
        if($maidanfenxiao == 1){
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
            $isCommissionScore = 0;
            if(getcustom('maidan_commission_score',$aid)){
                $isCommissionScore = 1;
            }
            //买单分销 -1不参与 0:按会员等级（默认） 1:单独设置比例 2:单独设置金额 3:分销送积分 5:比例+积分 6:金额+积分
            $fullFlag = getcustom('business_maidan_commission_full',$aid) ? 1 : 0;
            $commissionset = 0;
            $commissiondata1 = [];//1:单独设置时，金额提成比例
            $commissiondata2 = [];//2:单独设置时，固定金额
            $commissiondata3 = [];//3:单独设置时，赠送积分
            if(getcustom('business_maidan_commission',$aid)){
                if($bid > 0){
                    //查询商户信息
                    $field = 'id,maidan_commissionset,maidan_commissiondata1';
                    if($fullFlag){
                        $field .= ',maidan_commissiondata2,maidan_commissiondata3';
                    }
                    $business = Db::name('business')
                        ->field($field)
                        ->where('aid',$aid)
                        ->where('id',$bid)
                        ->where('status',1)
                        ->find();
                    $commissionset  = $business['maidan_commissionset'];
                    $commissiondata1 = !empty($business['maidan_commissiondata1'])?json_decode($business['maidan_commissiondata1'],true):'';
                    if($fullFlag){
                        $commissiondata2 = !empty($business['maidan_commissiondata2'])?json_decode($business['maidan_commissiondata2'],true):'';
                        $commissiondata3 = !empty($business['maidan_commissiondata3'])?json_decode($business['maidan_commissiondata3'],true):'';
                    }
                }
            }
            if(getcustom('maidan_item') && isset($maidanItem)){
                $commissionset = $maidanItem['commissionset'];
                if($commissionset == 1 && $maidanItem['commissiondata1']){
                    $commissiondata1 = json_decode($maidanItem['commissiondata1'],true);
                }
                if($commissionset == 2 && $maidanItem['commissiondata2']){
                    $commissiondata2 = json_decode($maidanItem['commissiondata2'],true);
                }
            }
            //是否积分提成
            $ogdata['isparent1score'] = 0;
            $ogdata['isparent2score'] = 0;
            if($member['pid']){
                $parent1 = Db::name('member')->where('aid',$aid)->where('id',$member['pid'])->find();
                if($parent1){
                    $agleveldata1 = Db::name('member_level')->where('aid',$aid)->where('id',$parent1['levelid'])->find();
                    if($agleveldata1['can_agent']!=0){
                        $ogdata['parent1'] = $parent1['id'];
                        if($isCommissionScore && $agleveldata1['maidan_commission_score1']>0){
                            $ogdata['isparent1score'] = 1;
                            $ogdata['parent1score'] = round($agleveldata1['maidan_commission_score1'] * $fenxiao_paymoney * 0.01);
                        }
                    }
                }
            }
            if($parent1['pid']){
                $parent2 = Db::name('member')->where('aid',$aid)->where('id',$parent1['pid'])->find();
                if($parent2){
                    $agleveldata2 = Db::name('member_level')->where('aid',$aid)->where('id',$parent2['levelid'])->find();
                    if($agleveldata2['can_agent']>1){
                        $ogdata['parent2'] = $parent2['id'];
                        if($isCommissionScore && $agleveldata2['maidan_commission_score2']>0){
                            $ogdata['isparent2score'] = 1;
                            $ogdata['parent2score'] = round($agleveldata2['maidan_commission_score2'] * $fenxiao_paymoney * 0.01);
                        }
                    }
                }
            }
            if($commissionset != -1){
                //商家级显式设置：1比例 2金额 3送积分 5比例+积分 6金额+积分（覆盖商品级与会员等级级）
                if($fullFlag){
                    //提成佣金：模式1/5按提成比例，模式2/6按固定金额
                    if(in_array($commissionset,[1,5]) && $commissiondata1){
                        if($agleveldata1) $ogdata['parent1commission'] = $commissiondata1[$agleveldata1['id']]['commission1'] * $fenxiao_paymoney * 0.01;
                        if($agleveldata2) $ogdata['parent2commission'] = $commissiondata1[$agleveldata2['id']]['commission2'] * $fenxiao_paymoney * 0.01;
                    }
                    if(in_array($commissionset,[2,6]) && $commissiondata2){
                        if($agleveldata1) $ogdata['parent1commission'] = $commissiondata2[$agleveldata1['id']]['commission1'];
                        if($agleveldata2) $ogdata['parent2commission'] = $commissiondata2[$agleveldata2['id']]['commission2'];
                    }
                    //分销积分（固定积分/单）：模式3只给积分，模式5/6在佣金基础上叠加积分
                    if(in_array($commissionset,[3,5,6]) && $commissiondata3){
                        if($agleveldata1 && $commissiondata3[$agleveldata1['id']]['commission1'] > 0){
                            $ogdata['parent1score'] = $commissiondata3[$agleveldata1['id']]['commission1'];
                            if($commissionset == 3) $ogdata['isparent1score'] = 1;
                        }
                        if($agleveldata2 && $commissiondata3[$agleveldata2['id']]['commission2'] > 0){
                            $ogdata['parent2score'] = $commissiondata3[$agleveldata2['id']]['commission2'];
                            if($commissionset == 3) $ogdata['isparent2score'] = 1;
                        }
                    }
                    if($commissionset == 0){
                        //会员等级 分销设置
                        if($agleveldata1){
                            if($agleveldata1['commissiontype']==1){ //固定金额按单
                                $ogdata['parent1commission'] = $agleveldata1['commission1'];
                            }else{
                                $ogdata['parent1commission'] = $agleveldata1['commission1'] * $fenxiao_paymoney * 0.01;
                            }
                        }
                        if($agleveldata2){
                            if($agleveldata2['commissiontype']==1){ //固定金额按单
                                $ogdata['parent2commission'] = $agleveldata2['commission2'];
                            }else{
                                $ogdata['parent2commission'] = $agleveldata2['commission2'] * $fenxiao_paymoney * 0.01;
                            }
                        }
                    }
                }else{
                    //单独设置
                    if($commissionset == 1){
                        //提成比例
                        if($commissiondata1){
                            if($agleveldata1) $ogdata['parent1commission'] = $commissiondata1[$agleveldata1['id']]['commission1'] * $fenxiao_paymoney * 0.01;
                            if($agleveldata2) $ogdata['parent2commission'] = $commissiondata1[$agleveldata2['id']]['commission2'] * $fenxiao_paymoney * 0.01;
                        }
                    }else if($commissionset == 2){
                        //固定金额
                        if($commissiondata2){
                            if($agleveldata1) $ogdata['parent1commission'] = $commissiondata2[$agleveldata1['id']]['commission1'];
                            if($agleveldata2) $ogdata['parent2commission'] = $commissiondata2[$agleveldata2['id']]['commission2'];
                        }
                    }else if($commissionset == 0){
                        if($agleveldata1){
                            //会员等级 分销设置
                            if($agleveldata1['commissiontype']==1){ //固定金额按单
                                $ogdata['parent1commission'] = $agleveldata1['commission1'];
                            }else{
                                $ogdata['parent1commission'] = $agleveldata1['commission1'] * $fenxiao_paymoney * 0.01;
                            }
                        }
                        if($agleveldata2){
                            //会员等级 分销设置
                            if($agleveldata2['commissiontype']==1){ //固定金额按单
                                $ogdata['parent2commission'] = $agleveldata2['commission2'];
                            }else{
                                $ogdata['parent2commission'] = $agleveldata2['commission2'] * $fenxiao_paymoney * 0.01;
                            }
                        }
                    }
                }
            }
        }
        return $ogdata;
    }
}
