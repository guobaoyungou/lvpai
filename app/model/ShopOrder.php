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
class ShopOrder
{
    //从自定义字段中 同步订单的备注
	static function checkOrderMessage($orderid,$orderinfo=[]){
	    if($orderinfo){
	        $orderid = $orderinfo['id'];
        }else if($orderid){
	        $orderinfo = Db::name('shop_order')->where('aid',aid)->where('id',$orderid)->find();
        }else{
	        return '';
        }
	    $message = $orderinfo['message'];
        if(empty($orderinfo['message'])){
            $formdata = Db::name('freight_formdata')->where('aid',aid)->where('orderid',$orderinfo['id'])->order('id desc')->where('type','shop_order')->find();
            if($formdata){
                for ($i=0;$i<=30;$i++){
                    $field = $formdata['form'.$i];
                    if(!$field){
                        continue;
                    }
                    $fieldArr = explode('^_^',$field);
                    if(!$fieldArr || $fieldArr[2]=='upload'){
                        continue;
                    }
                    if(strpos($fieldArr[0],'备注')!==false){
                        $message = $orderinfo['message'] = $fieldArr[1]??'';
                        break;
                    }
                }
                //更新到订单，下次不再查询
                if($message){
                    Db::name('shop_order')->where('aid',aid)->where('id',$orderid)->update(['message'=>$message]);
                }
            }
        }
        return empty($message)?'':$message;
    }

    //视力档案
    static function getGlassRecordRow($ordergoods = []){
	    return '';
    }

    static function checkReturnComponent($aid,$bid=0){
        $status = false;
        return $status;
    }

    //订单创建完成进入回调逻辑处理
    static function after_create($aid,$orderid){
	    $orderids = [$orderid];
        if(getcustom('product_supplier_admin',$aid)){
            $res = self::split_order($aid,$orderid);
            if($res['status']==1 && $res['orderids']){
                $orderids = $res['orderids'];
            }
        }
        //订单创建完成，触发订单完成事件
        \app\common\Order::order_create_done($aid,$orderid,'shop');
        return $orderids;
    }


    //订单退款完成回调逻辑处理
    static function after_refund($aid,$orderid,$oglist,$type='shop'){
        }


    //拆分订单
    public static function split_order($aid,$orderid){
        if(getcustom('product_supplier_admin',$aid)){
            $orderids = [];
            $split_order = getShopSet($aid,'split_order');
            if($split_order==1){
                /*****************订单拆分 start************************/
                $order = Db::name('shop_order')->where('id',$orderid)->find();
                $og_list = Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select()->toArray();
                $supplier_ids = array_unique(array_column($og_list,'supplier_id'));
                if(count($supplier_ids)>1){
                    $supplier_og = [];
                    foreach($og_list as $og){
                        if (!isset($supplier_og[$og['supplier_id']])) {
                            $supplier_og[$og['supplier_id']] = [];
                        }
                        $supplier_og[$og['supplier_id']][] = $og;
                    }
                    $total_scoredkscore = 0;
                    $total_balance_price = 0;
                    $total_freight_price = 0;
                    $total_invoice_money = 0;
                    $total_givescore = 0;
                    $total_givescore2 = 0;
                    $total_give_commission_max = 0;
                    $total_give_commission_max2 = 0;
                    $total_givetongzheng = 0;
                    $total_give_withdraw_score = 0;
                    $total_give_parent1_withdraw_score = 0;
                    $i = 0;
                    foreach($supplier_og as $supplier_id=>$og_list){
                        $i++;
                        $ordernum = $order['ordernum'].'_'.$i;
                        $new_order = $order;
                        unset($new_order['id']);
                        $new_order['supplier_id'] = $supplier_id;
                        $new_order['ordernum'] = $ordernum;
                        $title = $og_list[0]['name'];
                        $new_order['title'] = $title.(count($og_list)>1?'等':'');
                        $product_price = array_sum(array_column($og_list,'totalprice'));
                        $totalprice = array_sum(array_column($og_list,'totalprice'));
                        $price_bili = bcdiv($product_price,$order['product_price'],2);
                        $leveldk_money =array_sum(array_column($og_list,'leveldk_money'));
                        $manjian_money = array_sum(array_column($og_list,'manjian_money'));
                        $scoredk_money = array_sum(array_column($og_list,'scoredk_money'));
                        $coupon_money = array_sum(array_column($og_list,'coupon_money'));

                        $scoredkscore = bcmul($price_bili,$order['scoredkscore'], 2);
                        $tongzhengdk_money = array_sum(array_column($og_list,'tongzhengdk_money'));
                        $tongzhengdktongzheng = array_sum(array_column($og_list,'tongzhengdktongzheng'));
                        $balance_price = bcmul($price_bili,$order['balance_price'], 2);
                        $freight_price = bcmul($price_bili,$order['freight_price'], 2);
                        $invoice_money = bcmul($price_bili,$order['invoice_money'], 2);
                        $givescore = bcmul($price_bili,$order['givescore'], 2);
                        $givescore2 = bcmul($price_bili,$order['givescore2'], 2);
                        $give_commission_max = bcmul($price_bili,$order['give_commission_max'], 2);
                        $give_commission_max2 = bcmul($price_bili,$order['give_commission_max2'], 2);
                        if($i==count($supplier_og)){
                            $scoredkscore = bcsub($order['scoredkscore'],$total_scoredkscore,2);
                            $balance_price = bcsub($order['scoredkscore'],$total_balance_price,2);
                            $freight_price = bcsub($order['freight_price'],$total_freight_price,2);
                            $invoice_money = bcsub($order['invoice_money'],$total_invoice_money,2);
                            $givescore = bcsub($order['givescore'],$total_givescore,2);
                            $givescore2 = bcsub($order['givescore2'],$total_givescore2,2);
                            $give_commission_max = bcsub($order['give_commission_max'],$total_give_commission_max,2);
                            $give_commission_max2 = bcsub($order['give_commission_max2'],$total_give_commission_max2,2);
                        }
                        $new_order['totalprice'] = $totalprice;
                        $new_order['product_price'] = $product_price;
                        $new_order['leveldk_money'] = $leveldk_money;	//会员折扣
                        $new_order['manjian_money'] = $manjian_money;	//满减活动
                        $new_order['scoredk_money'] = $scoredk_money;	//积分抵扣
                        $new_order['coupon_money'] = $coupon_money;	//优惠券抵扣
                        $new_order['scoredkscore'] = $scoredkscore;		//抵扣掉的积分
                        $new_order['balance_price'] = $balance_price;	//尾款金额 定制的
                        $new_order['freight_price'] = $freight_price; //运费
                        $new_order['invoice_money'] = $invoice_money; //发票
                        $new_order['givescore'] = $givescore;
                        $new_order['givescore2'] = $givescore2;
                        $new_order['hexiao_code'] = random(16);
                        if(false){}else{
                            $new_order['hexiao_qr'] = createqrcode(m_url('admin/hexiao/hexiao?type=shop&co='.$new_order['hexiao_code']));
                        }
                        $total_scoredkscore = bcadd($total_scoredkscore,$new_order['scoredkscore'],2);
                        $total_balance_price = bcadd($total_balance_price,$new_order['balance_price'],2);
                        $total_freight_price = bcadd($total_freight_price,$new_order['freight_price'],2);
                        $total_invoice_money = bcadd($total_invoice_money,$new_order['invoice_money'],2);
                        $total_givescore = bcadd($total_givescore,$new_order['givescore'],2);
                        $total_givescore2 = bcadd($total_givescore2,$new_order['givescore2'],2);
                        $total_give_commission_max = bcadd($total_give_commission_max,$new_order['give_commission_max'],2);
                        $total_give_commission_max2 = bcadd($total_give_commission_max2,$new_order['give_commission_max2'],2);
                        $total_givetongzheng = bcadd($total_givetongzheng,$new_order['givetongzheng'],2);
                        $total_give_withdraw_score = bcadd($total_give_withdraw_score,$new_order['give_withdraw_score'],2);
                        $total_give_parent1_withdraw_score = bcadd($total_give_parent1_withdraw_score,$new_order['give_parent1_withdraw_score'],2);
                        $new_orderid = Db::name('shop_order')->insertGetId($new_order);
                        $orderids[] = $new_orderid;
                        $og_ids = array_column($og_list,'id');
                        Db::name('shop_order_goods')->where('id','in',$og_ids)->update(['orderid'=>$new_orderid]);
                        Db::name('shop_order')->where('id',$orderid)->update(['delete'=>1]);

                    }
                }
            }
            return ['status'=>1,'msg'=>'订单拆分成功','orderids'=>$orderids];
        }
    }

    public static function deal_order_presell($order,$prolist){
        }
    public static function order_balance_refund($orderOrigin,$totalprice,$refund_money){
        if(getcustom('buy_selectmember') || getcustom('product_presell')){
            //处理订单尾款退款部分
            $data = [];
            $data['status'] = 1;
            $data['refund_money'] = $refund_money;
            $data['balance_refund_money'] = 0;//尾款退金额，使用订单关联的尾款payorder退款
            $data['balance_payorder'] = [];//尾款关联的payorder

            if($orderOrigin['balance_pay_status'] == 1 && $orderOrigin['balance_price'] && $orderOrigin['balance_price']>0){
                //查询尾款支付订单是否存在
                $data['balance_payorder'] = Db::name('payorder')->where('id',$orderOrigin['balance_pay_orderid'])->where('aid',$orderOrigin['aid'])->find();
                if($data['balance_payorder']){
                    //实付金额剩余未退款部分 = 实付金额 - 已退款总金额
                    $residue_money = $totalprice - $orderOrigin['refund_money'];
                    //若本次退款金额大于实付金额 或 实付金额剩余未退款部分无金额，则全为尾款金额
                    if(($orderOrigin['refund_money']>= $totalprice) || $residue_money<=0){
                        $data['refund_money'] = 0;
                        $data['balance_refund_money'] = $refund_money;
                        if($data['balance_refund_money']>$orderOrigin['balance_price']) return ['status'=>0,'msg'=>'退款金额有误，超出剩余可退款金额￥'.$orderOrigin['balance_price']];
                    }else{
                        //实付金额剩余未退款部分还有金额，则需要单独处理
                        if($residue_money>0){
                            $cha_refund_money = $residue_money - $refund_money;
                            if($cha_refund_money<0){
                                $data['refund_money'] = $residue_money;
                                $data['balance_refund_money'] = abs($cha_refund_money);
                                if($data['balance_refund_money']>$orderOrigin['balance_price']) return ['status'=>0,'msg'=>'退款金额有误，超出剩余可退款金额￥'.($orderOrigin['balance_price'] + $residue_money)];
                            }else{
                                if($data['refund_money']>=$totalprice){
                                    $data['balance_refund_money'] = $data['refund_money'] - $totalprice;
                                    $data['refund_money'] = $totalprice;
                                }
                            }
                        }
                    }
                }
            }
            return $data;
        }
    }

    //商城订单核销统一处理方法
    public static function deal_order_hexiao($aid,$bid,$orderid,$user=[]){
        if($bid == 0){
            $order = Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->find();
        }else{
            $where = [];
            $where[] = ['aid','=', $aid];
            $where[] = ['bid','=', $bid];
            $where[] = ['id', '=', $orderid];
            if(getcustom('business_show_platform_product',$aid)){
                unset($where[1]); //删除bid条件
                $where[] = Db::raw("bid=".$bid." or sell_business=".$bid);
            }
            $order = Db::name('shop_order')->where($where)->find();
        }
        $is_quanyi = 0;
        if(getcustom('product_quanyi',$aid) && $order['product_type']==8){
            //是否是权益商品
            $is_quanyi = 1;
        }
        if(!$order || !in_array($order['status'], [1,2])  && $is_quanyi==0){
            return ['status'=>0,'msg'=>'订单状态不符合核销收货要求'];
        }
        if(!getcustom('shoporder_plhexiao') && $order['freight_type'] != 1){
            //批量核销时支持把快递订单也核销掉
            return ['status'=>0,'msg'=>'订单状态不符合核销收货要求'];
        }

        $refundOrder = Db::name('shop_refund_order')->where('refund_status','in',[1,4])->where('aid',$aid)->where('orderid',$orderid)->count();
        if($refundOrder){
            return ['status'=>0,'msg'=>'有正在进行的退款，无法核销'];
        }
        if(getcustom('admin_user_business_range',$aid)){
            if($bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids($aid,$user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return ['status'=>0,'msg'=>'无可操作的商品订单'];
                }
            }
        }
        try {
            $is_collect = 1;
            if($is_quanyi){
                //权益核销处理
                $quanyi_res = \app\common\Order::quanyihexiao($orderid);
                if(!$quanyi_res['status']){
                    return $quanyi_res;
                }else{
                    //权益商品全部核销完成才收货
                    $is_collect = $quanyi_res['is_collect'];
                }
            }
            $data = array();
            $data['aid'] = $aid;
            $data['bid'] = $order['bid'];
            $data['uid'] = $user['id']??0;
            $data['mid'] = $order['mid'];
            $data['orderid'] = $order['id'];
            $data['ordernum'] = $order['ordernum'];
            $data['title'] = $order['title'];
            $data['type'] = 'shop';
            $data['createtime'] = time();
            $data['remark'] = '核销员['.$user['un'].']核销';
            $data['mdid']   = empty($user['mdid'])?0:$user['mdid'];
            Db::name('hexiao_order')->insert($data);

            if($is_collect==1){
                $rs = \app\common\Order::collect($order, 'shop', $user['mid']);
                if($rs['status']==0) return $rs;
                Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->update(['status'=>3,'collect_time'=>time(),'collect_source'=>4,'collect_operator'=>defined('uid') ? uid : 0]);
                Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->update(['status'=>3,'endtime'=>time()]);
            }else{
                Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->update(['status'=>2]);
                Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->update(['status'=>2]);
            }

            \app\common\Member::uplv($aid,$order['mid']);

            if(getcustom('member_shougou_parentreward',$aid)){
                //首购解锁
                Db::name('member_commission_record')
                    ->where('orderid',$order['id'])
                    ->where('type','shop')
                    ->where('status',0)
                    ->where('islock',1)
                    ->where('aid',$order['aid'])
                    ->where('remark','like','%首购奖励')
                    ->update(['islock'=>0]);
            }

            //发货信息录入 微信小程序+微信支付
            if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
                \app\common\Order::wxShipping($aid,$order);
            }
            if(getcustom('shop_zthx_backmoney',$aid)){
                if($order['freight_type'] == 1){
                    $prolist = Db::name('shop_order_goods')->where(['orderid'=>$order['id']])->field('id,market_price,num')->select()->toArray();
                    $levelid = Db::name('member')->where('id',$order['mid'])->value('levelid');
                    if(!empty($prolist) && !empty($levelid) && $levelid>0){
                        //自提核销返现
                        $zthx_backmoney = Db::name('member_level')->where('id',$levelid)->where('aid',$aid)->value('zthx_backmoney');
                        if($zthx_backmoney && $zthx_backmoney>0){
                            $back_money = 0;
                            foreach($prolist as $pv){
                                $back_money += $pv['market_price']*$pv['num'];
                            }
                            unset($pv);
                            $back_money = $back_money*$zthx_backmoney/100;
                            $back_money = round($back_money,2);
                            if($back_money>0){
                                \app\common\Member::addmoney($aid,$order['mid'],$back_money,'自提核销返回，订单号: '.$order['ordernum']);
                            }
                        }
                    }
                }
            }
            // 分销商开启门店核销后，对应核销的商品金额自动换算成对应积分赠送到核销管理员
            if(getcustom('mendian_hexiao_money_to_score',$aid)){
                \app\common\Order::mendian_hexiao_money_to_score($aid,$user['mid'],$order['totalprice']);
            }
            // 核销送积分
            if(getcustom('mendian_hexiao_givemoney',$aid) && $order['mdid'] && !getcustom('mendian_usercenter',$aid)){
                $mendian = Db::name('mendian')->where('aid',$aid)->where('id',$order['mdid'])->find();
                if($mendian){
                    $givemoney = 0;
                    $commission_to_money = 0;
                    $oglist = Db::name('shop_order_goods')->where(['aid'=>$aid,'orderid'=>$order['id']])->select()->toArray();
                    if($oglist){
                        if(getcustom('product_mendian_hexiao_givemoney',$aid)){
                            foreach ($oglist as $og){
                                $pro = Db::name('shop_product')->where('aid',$aid)->where('id',$og['proid'])->find();
                                $hexiao_set = Db::name('shop_product_mendian_hexiaoset')->where('aid',$aid)->where('mdid',$order['mdid'])->where('proid',$og['proid'])->find();
                                if($hexiao_set['hexiaogivepercent']>0 || $hexiao_set['hexiaogivemoney']>0){
                                    $givemoney += $hexiao_set['hexiaogivepercent'] * 0.01 * $og['real_totalmoney'] + $hexiao_set['hexiaogivemoney'];
                                }
                                elseif(!is_null($pro['hexiaogivepercent']) || !is_null($pro['hexiaogivemoney'])){
                                    $givemoney += $pro['hexiaogivepercent'] * 0.01 * $og['real_totalmoney'] + $pro['hexiaogivemoney'];
                                }else{
                                    $givemoney += $mendian['hexiaogivepercent'] * 0.01 * $og['real_totalmoney'] + $mendian['hexiaogivemoney'];
                                }
                            }
                        }else{
                            foreach ($oglist as $og){
                                $totalprice = $og['real_totalmoney'];
                                if(getcustom('mendian_hexiao_givemoney_price',$aid)){
                                    $hexiao_price = getAdminSet($aid, 'hexiao_price');
                                    if($hexiao_price){
                                        $totalprice = $og['totalprice'];
                                    }
                                }
                                $pro = Db::name('shop_product')->where('aid',$aid)->where('id',$og['proid'])->find();
                                if(!is_null($pro['hexiaogivepercent']) || !is_null($pro['hexiaogivemoney'])){
                                    $givemoney += $pro['hexiaogivepercent'] * 0.01 * $totalprice + $pro['hexiaogivemoney']*$og['num'];
                                    }else{
                                    $givemoney += $mendian['hexiaogivepercent'] * 0.01 * $totalprice + $mendian['hexiaogivemoney'];
                                    }
                            }
                        }
                    }
                    if($givemoney > 0){
                        if(getcustom('mendian_hexiao_commission_to_money',$aid) && $commission_to_money > 0){
                            \app\common\Member::addmoney($aid,$user['mid'],$commission_to_money,'核销订单'.$order['ordernum']);
                            $givemoney -= $commission_to_money;
                        }
                        if($givemoney > 0){
                            \app\common\Mendian::addmoney($aid,$mendian['id'],$givemoney,'核销订单'.$order['ordernum']);
                        }
                    }
                    if(getcustom('business_platform_auth',$aid)){
                        if($mendian['bid']>0 && $order['bid']!=$mendian['bid']){
                            $business = Db::name('business')->where('aid',$aid)->where('id',$mendian['bid'])->find();
                            if($business['isplatform_auth']==1){
                                \app\common\Business::addmoney($aid,$mendian['bid'],$givemoney,$mendian['name'].'核销平台商品 订单号：'.$order['ordernum']);
                            }
                        }
                    }
                }
            }

            // 门店添加店长核销返佣
            if( getcustom('mendian_dianzhan_commission',$aid) && $order['mdid']){
                \app\common\Order::dianzhangCommission($aid,$order);
            }

            $admin_set = getAdminSet($aid);
            //消费赠送佣金提现额度
            if(getcustom('commission_withdraw_limit',$aid) && $admin_set['commission_withdraw_limit_set'] == 1) {
                $user_info = Db::name('member')->where('aid',$aid)->where('id',$order['mid'])->field('shop_commission_withdraw_limit,commission_withdraw_limit_infinite')->find();
                //商城消费赠送佣金提现额度
                $consume_withdraw_limit_arr = json_decode($admin_set['shop_consume_commission_withdraw_limit'],true);
                if($consume_withdraw_limit_arr){
                    //把数组按照奖励最大的排序
                    usort($consume_withdraw_limit_arr, function($a, $b) {
                        if ($a['money'] == $b['money']) return 0;
                        return ($a['money'] > $b['money']) ? -1 : 1;
                    });
                    foreach ($consume_withdraw_limit_arr as $vg){
                        if($vg['money'] && $vg['give'] && $order['totalprice'] >= $vg['money']){
                            //增加佣金提现额度
                            Db::name('member')->where('aid', $aid)->where('id', $order['mid'])->update(['commission_withdraw_limit' => Db::raw("commission_withdraw_limit+" . $vg['give'])]);
                            break;
                        }
                    }
                }

                //商城消费赠送佣金提现额度-无限制
                if($user_info['commission_withdraw_limit_infinite'] == 0 && $admin_set['shop_consume_money_give_infinite'] > 0){
                    //统计确认收货的订单金额
                    $collectOrdrMoney = Db::name('shop_order')->where('aid',$aid)->where('mid',$order['mid'])->where('status',3)->sum('totalprice');
                    if($collectOrdrMoney >= $admin_set['shop_consume_money_give_infinite']){
                        //增加佣金提现额度-无限制
                        Db::name('member')->where('aid', $aid)->where('id', $order['mid'])->update(['commission_withdraw_limit_infinite' =>1]);
                    }
                }
            }
            if(getcustom('business_hexiaoplatform_ticheng',$aid)){
                if($order['business_hx_money'] > 0){
                    \app\common\Business::addmoney($aid,$bid,$order['business_hx_money'],'商户核销提成，订单号：'.$order['ordernum'],false,'shop',$order['ordernum']);
                }
            }
            \app\common\System::plog('商城订单核销确认收货'.$orderid.'，订单号：'.$order['ordernum']);
            if(getcustom('hexiao_auto_wifiprint',$aid)){
                \app\common\Wifiprint::print($order['aid'],'shop',$order['id'],0,-1,$order['bid'],'shop',-1,['opttype' => 'hexiao']);
            }
            return ['status'=>1,'msg'=>'核销成功'];
        } catch (\Exception $e) {
            Log::write([
                'file' => __FILE__ . ' L' . __LINE__,
                'function' => __FUNCTION__,
                'error' => $e->getMessage(),
            ]);
            return ['status'=>0,'msg'=>'系统繁忙','error'=>$e->getMessage()];
        }
    }

    //商城后台退款初始化
    public static function refundinit($aid,$bid,$detail){
        //查询订单信息
        if(!$detail) return ['status'=>0,'msg'=>'订单不存在'];

        $detail['createtime'] = $detail['createtime'] ? date('Y-m-d H:i:s',$detail['createtime']) : '';
        $detail['collect_time'] = $detail['collect_time'] ? date('Y-m-d H:i:s',$detail['collect_time']) : '';
        $detail['paytime'] = $detail['paytime'] ? date('Y-m-d H:i:s',$detail['paytime']) : '';
        $detail['refund_time'] = $detail['refund_time'] ? date('Y-m-d H:i:s',$detail['refund_time']) : '';
        $detail['send_time'] = $detail['send_time'] ? date('Y-m-d H:i:s',$detail['send_time']) : '';

        $refundMoneySum = Db::name('shop_refund_order')->where('orderid',$detail['id'])->where('aid',$aid)->whereIn('refund_status',[1,2,4])->sum('refund_money');

        $canRefundNum = 0;
        $totalNum = 0;
        $returnTotalprice = 0;
        $prolist = Db::name('shop_order_goods')->where('orderid',$detail['id'])->select()->toArray();
        foreach ($prolist as $key => $item) {
            $prolist[$key]['canRefundNum'] = $item['num'] - $item['refund_num'];
            $totalNum += $item['num'];
            $canRefundNum += $item['num'] - $item['refund_num'];
            //$returnTotalprice += $item['real_totalprice'] / $item['num'] * ($item['num'] - $item['refund_num']);
        }
        $totalprice = $detail['totalprice'];
        // if($detail['balance_price'] > 0 && $detail['balance_pay_status'] == 0){
        //  $totalprice = bcsub($totalprice,$detail['balance_price'],2);
        // }
        if($canRefundNum == $totalNum) {
            $returnTotalprice = $totalprice;
        } else {
            $returnTotalprice = bcsub($totalprice,$refundMoneySum,2);
        }
        //可退款金额=总金额-审核中-已退款
        $detail['canRefundNum'] = $canRefundNum;
        $detail['totalNum'] = $totalNum;
        $detail['returnTotalprice'] = $returnTotalprice;
        // if($canRefundNum == 0) {
        //    return ['status'=>0,'msg'=>'当前订单没有可退款的商品'];
        // }
        //todo 确认收货后的退款

        $rdata = [];
        $rdata['status'] = 1;
        $rdata['detail'] = $detail;
        $rdata['prolist'] = $prolist;
        return $rdata;
    }

    //商城后台退款
    public static function refund($aid,$bid,$order,$orderid,$reason='',$post=[]){
        if(!$order) return ['status'=>0,'msg'=>'订单不存在'];
        if($order['status']!=1 && $order['status']!=2){
            return ['status'=>0,'msg'=>'该订单状态不允许退款'];
        }
        $refundingMoney = Db::name('shop_refund_order')->where('orderid',$order['id'])->where('aid',$aid)->whereIn('refund_status',[1,4])->sum('refund_money');
        if($refundingMoney) {
            return ['status'=>0,'msg'=>'请先处理完进行中的退款单'];
        }

        //$refundedMoney = Db::name('shop_refund_order')->where('orderid',$order['id'])->where('aid',aid)->where('bid',bid)->where('refund_status',2)->sum('refund_money');
        //$refund_money -= $refundedMoney;
        $shopset = getShopSet($aid);

        $orderid = intval($post['orderid']);
        $money = floatval($post['money']);
        $refundNum = $post['refundNum'];
        $order = Db::name('shop_order')->where('aid', $aid)->where('id', $orderid)->find();
        if (!$order || ($order['status'] != 1 && $order['status'] != 2)) {
            return ['status' => 0, 'msg' => '订单状态不符合退款要求'];
        }
        if ($money < 0 || $money > $order['totalprice']) {
            return ['status' => 0, 'msg' => '退款金额有误'];
        }
        if (empty($refundNum)) {
            return ['status' => 0, 'msg' => '请选择退款的商品'];
        }

        $totalRefundNum = 0;
        $returnTotalprice = 0;
        $prolist = Db::name('shop_order_goods')->where('orderid', $orderid)->select();
        $newKey = 'id';
        $prolist = $prolist->dictionary(null, $newKey);
        $ogids = array_keys($prolist);

        $refundMoneySum = Db::name('shop_refund_order')->where('orderid', $orderid)->where('aid', $aid)->whereIn('refund_status', [1, 2, 4])->sum('refund_money');

        $canRefundNum = 0;
        $totalNum = 0;
        $canRefundProductPrice = 0;
        $canRefundTotalprice = 0;
        foreach ($prolist as $key => $item) {
            $prolist[$key]['canRefundNum'] = $item['num'] - $item['refund_num'];
            $totalNum += $item['num'];
            $canRefundNum += $item['num'] - $item['refund_num'];
            $canRefundProductPrice += $item['real_totalprice'] / $item['num'] * ($item['num'] - $item['refund_num']);
        }

        foreach ($refundNum as $item) {
            if (!in_array($item['ogid'], $ogids)) {
                return ['status' => 0, 'msg' => '退款商品不存在'];
            }
            if ($item['num'] > $prolist[$item['ogid']]['num'] - $prolist[$item['ogid']]['refund_num']) {
                return ['status' => 0, 'msg' => $prolist[$item['ogid']]['name'] . '退款数量超出范围'];
            }
            $totalRefundNum += $item['num'];
            $returnTotalprice += $prolist[$item['ogid']]['real_totalprice'] / $prolist[$item['ogid']]['num'] * $item['num'];

            }
        if ($totalRefundNum == 0) {
            return ['status' => 0, 'msg' => '请选择退款的商品'];
        }
        $totalprice = $order['totalprice'];
        // if($order['balance_price'] > 0 && $order['balance_pay_status'] == 0){
        //  $totalprice = bcsub($totalprice,$order['balance_price'],2);
        // }
        if ($canRefundNum == $totalNum && $totalNum == $totalRefundNum) {
            $canRefundTotalprice = $totalprice;
        } else {
            $canRefundTotalprice = bcsub( $totalprice,$refundMoneySum,2);
        }

        if ($money > $canRefundTotalprice) {
            return ['status' => 0, 'msg' => '退款金额超出范围','canRefundTotalprice'=>$canRefundTotalprice];
        }

        $data = [
            'aid' => $order['aid'],
            'bid' => $order['bid'],
            'mdid' => $order['mdid'],
            'mid' => $order['mid'],
            'orderid' => $order['id'],
            'ordernum' => $order['ordernum'],
            'title' => $order['title'],
            'refund_type' => 'refund',
            'refund_ordernum' => '' . date('ymdHis') . rand(100000, 999999),
            'refund_money' => $money,
            'refund_reason' => '后台退款：' . $post['reason'],
            'refund_pics' => '',
            'createtime' => time(),
            'refund_time' => time(),
            'refund_status' => 1,
            'platform' => platform,
        ];

        $refund_id = Db::name('shop_refund_order')->insertGetId($data);
        if(!$refund_id) return ['status'=>0,'msg'=>'退款失败'];

        $ztuikuan = count($refundNum);
        $refund_money_z = 0;
        foreach ($refundNum as $rk => $item) {
            if ($item['num'] < 1) continue;
            //退款金额 *（单价*退款数量）/退款总价=当前商品占退款金额比例
            $refund_money = $returnTotalprice==0?0:($money * (($prolist[$item['ogid']]['real_totalprice'] / $prolist[$item['ogid']]['num']) * $item['num'] / $returnTotalprice));
            $refund_money = round($refund_money,2);
            if($ztuikuan > 1 && ($ztuikuan == ($rk+1))){
                $refund_money = round(($money - $refund_money_z),2);
            }
            $refund_money_z += $refund_money;
            $od = [
                'aid' => $order['aid'],
                'bid' => $order['bid'],
                'mid' => $order['mid'],
                'orderid' => $order['id'],
                'ordernum' => $order['ordernum'],
                'refund_orderid' => $refund_id,
                'refund_ordernum' => $data['refund_ordernum'],
                'refund_num' => $item['num'],
                //'refund_money' => $item['num'] * $prolist[$item['ogid']]['real_totalprice'] / $prolist[$item['ogid']]['num'],
                'refund_money' => $refund_money,//退款金额 *（单价*退款数量）/退款总价=当前商品占退款金额比例
                'ogid' => $item['ogid'],
                'proid' => $prolist[$item['ogid']]['proid'],
                'name' => $prolist[$item['ogid']]['name'],
                'pic' => $prolist[$item['ogid']]['pic'],
                'procode' => $prolist[$item['ogid']]['procode'],
                'ggid' => $prolist[$item['ogid']]['ggid'],
                'ggname' => $prolist[$item['ogid']]['ggname'],
                'cid' => $prolist[$item['ogid']]['cid'],
                'cost_price' => $prolist[$item['ogid']]['cost_price'],
                'sell_price' => $prolist[$item['ogid']]['sell_price'],
                'createtime' => time()
            ];
            Db::name('shop_refund_order_goods')->insertGetId($od);
            Db::name('shop_order_goods')->where('aid', $aid)->where('id', $item['ogid'])->inc('refund_num', $item['num'])->update();
        }

        if ($order['fromwxvideo'] == 1) {
            \app\common\Wxvideo::aftersaleadd($order['id'], $refund_id);
        }
        if ($data['refund_money'] > 0) {
            $is_refund = 1;
            if($is_refund){
                $params = [];
                $params['refund_order'] = $data;
                //本次退金额，使用订单内关联的payorder退款
                $refund_money = $data['refund_money'];
                if(getcustom('buy_selectmember') || getcustom('product_presell')){
                    $refund_money -= $order['already_refund_money'];//去掉已退款的金额
                    $balance_refund_money = 0;//尾款退金额，使用订单关联的尾款payorder退款
                    if($order['balance_pay_status'] == 1 && $order['balance_price'] && $order['balance_price']>0){

                        //预售商品退款金额 = 定金+尾款金额
                        if($order['presellstatus']>0){
                            $balance_totalprice = $order['totalprice'] - $order['balance_price'];
                        }else{
                            $balance_totalprice = $order['totalprice'];
                        }
                        //查询尾款支付订单是否存在
                        $resdata = \app\model\ShopOrder::order_balance_refund($order,$balance_totalprice,$refund_money);
                        if(!$resdata || $resdata['status'] == 0){
                            if(!$resdata){
                                return ['status'=>0,'msg'=>'退款金额处理出错'];
                            }else{
                                return $resdata;
                            }
                        }
                        $refund_money = $resdata['refund_money'];
                        $balance_refund_money = $resdata['balance_refund_money'];
                        $balance_payorder = $resdata['balance_payorder'];
                    }
                }

                if($refund_money>0){
                    $rs = \app\common\Order::refund($order, $refund_money, $reason,$params);
                    if($rs['status']==0){
                        return ['status'=>0,'msg'=>$rs['msg']];
                    }
                    if(getcustom('buy_selectmember') || getcustom('product_presell')){
                        if($order['presellstatus'] == 2){
                            Db::name('shop_refund_order')->where('id',$refund_id)->inc('already_refund_money',$refund_money)->update();
                            Db::name('shop_order')->where('id',$order['id'])->where('aid',$aid)->where('bid',$order['bid'])->inc('refund_money',$refund_money)->update();
                        }
                    }
                }
                if(getcustom('buy_selectmember') || getcustom('product_presell')){
                    //从尾款上退款
                    if($balance_refund_money > 0){
                        $orderOrigin2 = $order;
                        $orderOrigin2['totalprice'] = $orderOrigin2['balance_price'];
                        $orderOrigin2['ordernum']   = $balance_payorder['ordernum'];
                        $rs2 = \app\common\Order::refund($orderOrigin2,$balance_refund_money,$order['refund_reason']);
                        if($rs2['status']==0){
                            $msg = '尾款部分退款失败￥'.$balance_refund_money.'：';
                            //若$refund_money大于0，则标记部分退款
                            if($refund_money>0){
                                $up = Db::name('shop_refund_order')->where('id',$refund_id)->update(['refund_faireason'=>$msg.$rs2['msg']]);
                            }
                            if($refund_money>0){
                                $msg = '定金部分退款成功￥'.$refund_money.'，'.$msg;
                            }
                            return ['status'=>0,'msg'=>$msg.$rs2['msg']];
                        }
                        Db::name('shop_refund_order')->where('id',$refund_id)->inc('already_balance_refund_money',$balance_refund_money)->update();
                    }
                }
            }
        }
        $up = Db::name('shop_refund_order')->where('id',$refund_id)->update(['refund_status'=>2]);
        if(!$up) return ['status'=>0,'msg'=>'退款失败'];
        try {
            Db::startTrans();

            //        $order_goods = Db::name('shop_order_goods')->where('orderid',$orderid)->where('aid',aid)->where('bid',bid)->fieldRaw('ggid,proid,num,refund_num, num-refund_num as true_num')->select()->toArray();
            //      Db::name('shop_order')->where('id',$orderid)->where('aid',aid)->where('bid',bid)->update(['status'=>4,'refund_status'=>2,'refund_money'=>$refund_money,'refund_reason'=>$reason]);
            //      Db::name('shop_order_goods')->where('orderid',$orderid)->where('aid',aid)->where('bid',bid)->update(['status'=>4,'refund_num' => Db::raw('num')]);
            $is_mendian_usercenter = 0;
            //恢复库存 删除销量
            foreach ($refundNum as $item) {
                if ($item['num'] < 1) continue;
                $addstock = true;
                //若已发货已完成状态订单，仅退款不给增加库存
                if($order['status'] == 2 || $order['status'] == 3){
                    $addstock = false;
                }
                if($addstock){
                    if($is_mendian_usercenter==1){
                        //门店中心增加门店库存
                        \app\custom\MendianUsercenter::addMendianStock($aid,$order['lock_mdid'],$prolist[$item['ogid']]['proid'],$prolist[$item['ogid']]['ggid'],$item['num']);
                    }
                    if($is_mendian_usercenter==0){
                        Db::name('shop_guige')->where('aid', $aid)->where('id', $prolist[$item['ogid']]['ggid'])->update(['stock' => Db::raw("stock+".$item['num'])]);
                        Db::name('shop_product')->where('aid', $aid)->where('id', $prolist[$item['ogid']]['proid'])->update(['stock' => Db::raw("stock+".$item['num'])]);
                    }
                    }else{
                    //标记订单未退库存
                    Db::name('shop_refund_order')->where('id',$refund_id)->update(['isrefundstock'=>0]);
                }

                //退款减去商户销量
                \app\model\Payorder::addSales($order['id'],'shop',$order['aid'],$order['bid'],-$item['num']);

                }

            //整单全部退时 返还积分和优惠券
            if ($totalRefundNum == $canRefundNum && $money == $canRefundTotalprice) {
                Db::name('shop_order')->where('id', $order['id'])->where('aid', $aid)->update(['status' => 4,'closetime'=>time(), 'refund_status' => 2, 'refund_money' => $refundMoneySum + $data['refund_money']]);
                Db::name('shop_order_goods')->where('orderid', $order['id'])->where('aid', $aid)->update(['status' => 4,'closetime'=>time()]);
                //退还积分、优惠券、抵扣值等操作
                \app\common\Order::dealShoprefundReturn($aid,$order);
            } else {
                //部分退款
                Db::name('shop_order')->where('id', $order['id'])->where('aid', $aid)->inc('refund_money', $data['refund_money'])->update(['refund_status' => 2]);
                if(getcustom('buy_selectmember') || getcustom('product_presell')){
                    //需要减去已加过的金额
                    if($order['already_refund_money'] && $order['already_refund_money']>0){
                        Db::name('shop_order')->where('id', $order['id'])->where('aid', $aid)->dec('refund_money',$order['already_refund_money'])->update();
                    }
                }
                //重新计算佣金
                $prolist = Db::name('shop_order_goods')->where('orderid', $order['id'])->where('aid', $aid)->select();
                $reog = Db::name('shop_refund_order_goods')->where('refund_orderid', $refund_id)->select();
                \app\common\Order::updateCommission($prolist, $reog);

                //判断当前订单是否全部退款 退款关闭
                $total_num = Db::name('shop_order_goods')->where('orderid', $order['id'])->where('aid', $aid)->field("SUM(`num`) as total_num,SUM(`refund_num`) as total_refund_num")->find();
                if ($total_num['total_num'] == $total_num['total_refund_num']) {
                    if($money >= $canRefundTotalprice){
                        Db::name('shop_order')->where('id', $order['id'])->where('aid', $aid)->update(['status' => 4,'closetime'=>time(), 'refund_status' => 2]);
                        Db::name('shop_order_goods')->where('orderid', $order['id'])->where('aid', $aid)->update(['status' => 4,'closetime'=>time()]);
                        }else{
                        Db::name('shop_order')->where('id', $order['id'])->where('aid', $aid)->update(['refund_status' => 2]);
                    }
                }
            }
            //统一处理处理商城订单退款后操作
            \app\common\Order::dealShoprefundAfter($aid,$bid,$orderid,$order,$refund_id,$prolist);
            //退款完成操作
            \app\model\ShopOrder::after_refund($aid,$orderid,$prolist);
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
        $rs = \app\common\Sms::send($aid,$tel,'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$refund_money]);
        
        \app\common\System::plog('商城订单退款'.$orderid.'，订单号：'.$order['ordernum']);
        return ['status'=>1,'msg'=>'已退款成功'];
    }

    //退款订单审核 驳回
    public static function refundChecknopass($aid,$bid,$orderid,$order,$orderOrigin,$reog,$adminSet=[],$remark=''){
        //聚水潭售后订单驳回
        Db::name('shop_refund_order')->where('id',$orderid)->where('aid',$aid)->where('bid',$order['bid'])->update(['refund_status'=>3,'refund_checkremark'=>$remark]);
        foreach ($reog as $item) {
            Db::name('shop_order_goods')->where('id',$item['ogid'])->where('orderid',$orderOrigin['id'])
                ->dec('refund_num', $item['refund_num'])->update();
        }
        
        if($orderOrigin['fromwxvideo'] == 1){
            \app\common\Wxvideo::aftersaleupdate($order['orderid'],$order['id']);
        }
        //退款申请驳回通知
        $tmplcontent = [];
        $tmplcontent['first'] = '您的退款申请被商家驳回，可与商家协商沟通。';
        $tmplcontent['remark'] = $remark.'，请点击查看详情~';
        $tmplcontent['orderProductPrice'] = $order['refund_money'];
        $tmplcontent['orderProductName'] = $orderOrigin['title'];
        $tmplcontent['orderName'] = $order['ordernum'];
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
        $tmplcontentNew['thing2'] = $orderOrigin['title'];//商品名称
        $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
        \app\common\Wechat::sendtmpl($aid,$order['mid'],'tmpl_tuierror',$tmplcontent,m_url('pages/my/usercenter',$aid),$tmplcontentNew);
        //订阅消息
        $tmplcontent = [];
        $tmplcontent['amount3'] = $order['refund_money'];
        $tmplcontent['thing2'] = $orderOrigin['title'];
        $tmplcontent['character_string1'] = $order['ordernum'];
        
        $tmplcontentnew = [];
        $tmplcontentnew['amount3'] = $order['refund_money'];
        $tmplcontentnew['thing8'] = $orderOrigin['title'];
        $tmplcontentnew['character_string4'] = $order['ordernum'];
        \app\common\Wechat::sendwxtmpl($aid,$order['mid'],'tmpl_tuierror',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);
        //短信通知
        $member = Db::name('member')->where('id',$order['mid'])->find();
        if($member['tel']){
            $tel = $member['tel'];
        }else{
            $tel = $order['tel'];
        }
        $rs = \app\common\Sms::send($aid,$tel,'tmpl_tuierror',['ordernum'=>$order['ordernum'],'reason'=>$remark]);
        \app\common\System::plog('商城订单退款驳回'.$orderid.'，订单号：'.$order['ordernum']);
        return ['status'=>1,'msg'=>'退款已驳回'];

    }
    //款订单审核 通过
    public static function refundCheckpass($aid,$bid,$orderid,$order,$orderOrigin,$reog,$adminSet=[],$remark=''){
        //同意退款
        if($orderOrigin['status']!=1 && $orderOrigin['status']!=2 && !(getcustom('mendian_upgrade') && $orderOrigin['status'] == 8)){
            return ['status'=>0,'msg'=>'该订单状态不允许退款'];
        }

        $shopset = getShopSet($aid);
        //本次退金额，使用订单内关联的payorder退款
        $refund_money = $order['refund_money'];
        if($refund_money > 0){
            $is_refund = 1;
            if($is_refund){
                $params = [];
                $params['refund_order'] = $order;
                if(getcustom('buy_selectmember') || getcustom('product_presell')){
                    $refund_money -= $order['already_refund_money'];//去掉已退款的金额
                    $balance_refund_money = 0;//尾款退金额，使用订单关联的尾款payorder退款
                    if($orderOrigin['balance_pay_status'] == 1 && $orderOrigin['balance_price'] && $orderOrigin['balance_price']>0){
                        //查询尾款支付订单是否存在
                        $resdata = \app\model\ShopOrder::order_balance_refund($orderOrigin,$orderOrigin['totalprice'],$refund_money);
                        if(!$resdata || $resdata['status'] == 0){
                            if(!$resdata){
                                return ['status'=>0,'msg'=>'退款金额处理出错'];
                            }else{
                                return $resdata;
                            }
                        }
                        $refund_money = $resdata['refund_money'];
                        $balance_refund_money = $resdata['balance_refund_money'];
                        $balance_payorder = $resdata['balance_payorder'];
                    }
                }
                if($refund_money>0){
                    $rs = \app\common\Order::refund($orderOrigin,$refund_money,$order['refund_reason'],$params);
                    if($rs['status']==0){
                        return ['status'=>0,'msg'=>$rs['msg']];
                    }
                    if(getcustom('buy_selectmember') || getcustom('product_presell')){
                        if($orderOrigin['presellstatus'] == 2){
                            Db::name('shop_refund_order')->where('id',$order['id'])->inc('already_refund_money',$refund_money)->update();
                            Db::name('shop_order')->where('id',$order['orderid'])->where('aid',$aid)->where('bid',$order['bid'])->inc('refund_money',$refund_money)->update();
                        }
                    }
                }
                if(getcustom('buy_selectmember') || getcustom('product_presell')){
                    //从尾款上退款
                    if($balance_refund_money > 0){
                        $orderOrigin2 = $orderOrigin;
                        $orderOrigin2['totalprice'] = $orderOrigin2['balance_price'];
                        $orderOrigin2['ordernum']   = $balance_payorder['ordernum'];
                        $rs = \app\common\Order::refund($orderOrigin2,$balance_refund_money,$order['refund_reason']);
                        if($rs['status']==0){
                            $msg = '尾款部分退款失败￥'.$balance_refund_money.'：';
                            //若$refund_money大于0，则标记部分退款
                            if($refund_money>0){
                                Db::name('shop_refund_order')->where('id',$orderid)->update(['refund_faireason'=>$msg.$rs['msg']]);
                            }
                            if($refund_money>0){
                                $msg = '定金部分退款成功￥'.$refund_money.'，'.$msg;
                            }
                            return ['status'=>0,'msg'=>$msg.$rs['msg']];
                        }
                        $up = Db::name('shop_refund_order')->where('id',$orderid)->inc('already_balance_refund_money',$balance_refund_money)->update();
                    }
                }
            }
        }
        $up = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',$aid)->where('bid',$order['bid'])->update(['status'=>4,'closetime'=>time(),'refund_status'=>2,'refund_checkremark'=>$remark]);
        if(!$up) return ['status'=>0,'msg'=>'退款失败'];

        Db::startTrans();
        try {
            $reOrder = Db::name('shop_refund_order')->where('orderid',$order['orderid'])->where('refund_status', 'in', [2,4])->where('aid',$aid)->select();
            $refundTotal = 0;
            foreach ($reOrder as $item) {
                $refundTotal += $item['refund_money'];
            }
            $refundTotal = round($refundTotal,2);
            $orderOrigin['totalprice'] = round($orderOrigin['totalprice'],2);

            //整单全部退时 返还积分和优惠券
            $canRefundNum = 0;
            $prolist = Db::name('shop_order_goods')->where('orderid',$orderOrigin['id'])->select()->toArray();
            foreach ($prolist as $key => $item) {
                $canRefundNum += $item['num'] - $item['refund_num'];
                //退款减去商户销量
                \app\model\Payorder::addSales($orderOrigin['id'],'shop',$orderOrigin['aid'],$orderOrigin['bid'],-$item['refund_num']);
            }

            if($canRefundNum == 0 && $refundTotal >= $orderOrigin['totalprice']) {
                Db::name('shop_order')->where('id',$order['orderid'])->where('aid',$aid)->where('bid',$order['bid'])->update(['status'=>4,'closetime'=>time(),'refund_status'=>2,'refund_money' => $refundTotal]);
                Db::name('shop_order_goods')->where('orderid',$order['orderid'])->where('aid',$aid)->where('bid',$order['bid'])->update(['status'=>4,'closetime'=>time()]);
                //积分抵扣的返还
                if($orderOrigin['scoredkscore'] > 0){
                    \app\common\Member::addscore($aid,$orderOrigin['mid'],$orderOrigin['scoredkscore'],'订单退款返还');
                }
                //扣除消费赠送积分
                \app\common\Member::decscorein($aid,'shop',$orderOrigin['id'],$orderOrigin['ordernum'],'订单退款扣除消费赠送');
                //查询后台是否开启退还已使用的优惠券
                $return_coupon = getShopSet($aid,'return_coupon');
                //优惠券抵扣的返还
                if($return_coupon && $orderOrigin['coupon_rid'] > 0){
                    //Db::name('coupon_record')->where('aid',aid)->where(['mid'=>$orderOrigin['mid'],'id'=>$orderOrigin['coupon_rid']])->update(['status'=>0,'usetime'=>'']);
                    //优惠券退换 更换公用方法
                    \app\common\Coupon::refundCoupon($aid,$orderOrigin['mid'],$orderOrigin['coupon_rid'],$orderOrigin);
                }
                //元宝返回
                //整单退款时退余额抵扣的额度

                //退款退还佣金
                //恢复额度
                 } else {
                //部分退款
                Db::name('shop_order')->where('id',$order['orderid'])->where('aid',$aid)->where('bid',$order['bid'])->inc('refund_money',$order['refund_money'])->update(['refund_status'=>2]);
                if(getcustom('buy_selectmember') || getcustom('product_presell')){
                    //需要减去已加过的金额
                    if($order['already_refund_money'] && $order['already_refund_money']>0){
                        Db::name('shop_order')->where('id',$order['orderid'])->where('aid',$aid)->where('bid',$order['bid'])->dec('refund_money',$order['already_refund_money'])->update();
                    }
                }
                //重新计算佣金
                \app\common\Order::updateCommission($prolist,$reog);

                //恢复额度
                //判断当前订单是否全部退款 退款关闭
                $total_num = Db::name('shop_order_goods')->where('orderid', $order['orderid'])->where('aid', $aid)->field("SUM(`num`) as total_num,SUM(`refund_num`) as total_refund_num")->find();
                if ($total_num['total_num'] == $total_num['total_refund_num']) {
                    if($refundTotal >= $orderOrigin['totalprice']){
                        Db::name('shop_order')->where('id', $order['orderid'])->where('aid', $aid)->update(['status' => 4,'closetime'=>time(), 'refund_status' => 2]);
                        Db::name('shop_order_goods')->where('orderid', $order['orderid'])->where('aid', $aid)->update(['status' => 4,'closetime'=>time()]);
                    }else{
                        Db::name('shop_order')->where('id', $order['orderid'])->where('aid', $aid)->update(['refund_status' => 2]);
                    }
                }
            }
            \app\common\Order::order_close_done($aid,$order['orderid'],'shop');
            //退款完成操作
            \app\model\ShopOrder::after_refund($aid,$order['orderid'],$prolist);
            //恢复库存 删除销量
            $is_mendian_usercenter = 0;
            foreach ($reog as $item) {
                $addstock = true;
                //若已发货已完成状态订单，仅退款不给增加库存
                if($order['refund_type'] == 'refund' && ($orderOrigin['status'] == 2 || $orderOrigin['status'] == 3) ){
                    $addstock = false;
                }
                if($addstock){
                    if($is_mendian_usercenter==1){
                        //门店中心增加门店库存
                        \app\custom\MendianUsercenter::addMendianStock($aid,$orderOrigin['lock_mdid'],$item['proid'],$item['ggid'],$item['refund_num']);
                    }
                    if($is_mendian_usercenter==0){
                        Db::name('shop_guige')->where('aid',$aid)->where('id',$item['ggid'])->update(['stock'=>Db::raw("stock+".$item['refund_num'])]);
                        Db::name('shop_product')->where('aid',$aid)->where('id',$item['proid'])->update(['stock'=>Db::raw("stock+".$item['refund_num'])]);
                    }
                    }else{
                    //标记订单未退库存
                    Db::name('shop_refund_order')->where('id',$order['id'])->update(['isrefundstock'=>0]);
                }
                //份额改为失效

                //退款后商品库存为大于0时，上架商品
                }


            //申请仅退款
            if($orderOrigin['fromwxvideo'] == 1){
                \app\common\Wxvideo::aftersaleupdate($order['orderid'],$order['id']);
            }
         
            if($orderOrigin['platform'] == 'toutiao'){
                \app\common\Ttpay::pushorder($aid,$orderOrigin['ordernum'],6);
            }
            //erp旺店通退款
            //退款成功通知
            $tmplcontent = [];
            $tmplcontent['first'] = '您的订单已经完成退款，¥'.$order['refund_money'].'已经退回您的付款账户，请留意查收。';
            $tmplcontent['remark'] = $remark.'，请点击查看详情~';
            $tmplcontent['orderProductPrice'] = $order['refund_money'];
            $tmplcontent['orderProductName'] = $orderOrigin['title'];
            $tmplcontent['orderName'] = $order['ordernum'];
            $tmplcontentNew = [];
            $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
            $tmplcontentNew['thing2'] = $order['title'];//商品名称
            $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
            \app\common\Wechat::sendtmpl($aid,$orderOrigin['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('pages/my/usercenter',$aid),$tmplcontentNew);
            //订阅消息
            $tmplcontent = [];
            $tmplcontent['amount6'] = $order['refund_money'];
            $tmplcontent['thing3'] = $orderOrigin['title'];
            $tmplcontent['character_string2'] = $order['ordernum'];

            $tmplcontentnew = [];
            $tmplcontentnew['amount3'] = $order['refund_money'];
            $tmplcontentnew['thing6'] = $orderOrigin['title'];
            $tmplcontentnew['character_string4'] = $order['ordernum'];
            \app\common\Wechat::sendwxtmpl($aid,$orderOrigin['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

            //短信通知
            $member = Db::name('member')->where('id',$order['mid'])->find();
            if($member['tel']){
                $tel = $member['tel'];
            }else{
                $tel = $orderOrigin['tel'];
            }
            $rs = \app\common\Sms::send($aid,$tel,'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$order['refund_money']]);

            \app\common\System::plog('商城订单退款审核通过并退款'.$orderid.'，订单号：'.$order['ordernum']);
            Db::commit();
            return ['status'=>1,'msg'=>'已退款成功'];
        }catch (\Exception $e){
            Db::rollback();
            \think\facade\Log::error(__FILE__.__LINE__);
            \think\facade\Log::error($e->getMessage());
            return ['status'=>0,'msg'=>$e->getMessage()];
        }

    }

    //社区团购退款增加记录
    public static function mendianOrderRefund($orderOrigin,$refundGoods){
        }
    public static function snapshot_product($aid,$snapshot,$ogdata){
        $snapshot_rdata = $snapshot['rdata'] && !empty($snapshot['rdata'])?json_decode($snapshot['rdata'],true):[];
        if($snapshot_rdata){
            $rdata = $snapshot_rdata;
            $rdata['product']['snapshot_ggname'] = $snapshot['ggname'];
            $rdata['product']['snapshot_ggnum'] = $snapshot['num'];
        }else{
            $member = Db::name('member')->where('id',$snapshot['id'])->find();
            $product = !empty($snapshot['productdata'])?json_decode($snapshot['productdata'],true):[];
            $product['snapshot_ggname'] = $snapshot['ggname'];
            $product['snapshot_ggnum'] = $snapshot['num'];
            $product['paramdata'] = json_decode($product['paramdata'],true);
            if(!$product['paramdata']) $product['paramdata'] = [];
            foreach($product['paramdata'] as $k=>$v){
                if(is_array($v)){
                    $product['paramdata'][$k] = implode(' ',$v);
                }
                if(!$v) unset($product['paramdata'][$k]);
            }

            if($product['status']==2 || $product['status']==3) $product['status']=1;

            if(!$product['pics']) $product['pics'] = $product['pic'];
            $product['pics'] = explode(',',$product['pics']);
            $oldproduct = $product;
            $member['levelid'] = $snapshot['levelid'];
            $product = self::formatproduct($product,$member);
            $videoType = 0;
            $feedtype = -1;
            if($product['video']){
                //如果是选择的视频管理的视频
                $isChooseVideo = preg_match('/\[视频ID:(\d+)\]/',$product['video']);
                if($isChooseVideo){
                    $videoId = trim(explode(':',$product['video'])[1],']');
                    $videoinfo = Db::name('video_list')->where('id',$videoId)->find();
                    if($videoinfo && $videoinfo['type']==1 && $videoinfo['ext_param']){
                        //微信视频号
                        $videoType = 1;
                        $videoExt = json_decode($videoinfo['ext_param'],true);
                        $feedtype = $videoExt['feedtype'];
                        if($videoExt['feedtype']==1){
                            //视频号视频
                            $product['video_finderuser'] = $videoExt['finderuser'];
                            $product['video_feedid'] = $videoExt['feedid'];
                            $product['video_feedtoken'] = $videoExt['feedtoken'];
                        }else{
                            //视频号主页
                            $product['video'] = 'channelsUserProfile::'.$videoExt['finderuser'];
                        }
                    }elseif($videoinfo && $videoinfo['video_url']){
                        $product['video_duration'] = $videoinfo['video_duration'];
                        $product['video'] = $videoinfo['video_url'];
                    }else{
                        $product['video'] = '';
                    }
                }
                if($videoType==0){
                    $minute = floor($product['video_duration']/60);
                    if($minute < 10) $minute = '0'.$minute;
                    $second = $product['video_duration']%60;
                    if($second < 10) $second = '0'.$second;
                    $product['video_duration'] = $minute . "'" . $second . '"';
                }
            }else{
                $product['video'] = '';
            }
            $product['video_type'] = $videoType;
            $product['video_feedtype'] = $feedtype;

            $custom = ['isshowall'=>true];
            $custom_show_price = false;
            $custom['show_price'] = $custom_show_price;

            $syssetField = 'name,logo,desc,fxjiesuantype,tel,kfurl,gzts,ddbb,mode';
            $sysset = getAdminSet($aid, $syssetField);

            //处理当时系统设置
            $shopsetdata = !empty($snapshot['shopsetdata'])?json_decode($snapshot['shopsetdata'],true):[];
            $shopset = [];
            $shopset['show_header_pic'] = $shopsetdata['show_header_pic']??'';
            $shopset['show_product_name'] = $shopsetdata['show_product_name']??'';
            $shopset['hide_cost'] = $shopsetdata['hide_cost']??0;
            $shopset['hide_sellprice'] = $shopsetdata['hide_sellprice']??0;
            $shopset['cost_color'] = $shopsetdata['cost_color']??'';
            $shopset['cost_name'] = $shopsetdata['cost_name']??'';
            $shopset['hide_sellprice'] = $shopsetdata['hide_sellprice']??0;
            $shopset['sellprice_color'] = $shopsetdata['sellprice_color']??'';
            $shopset['sellprice_name'] = $shopsetdata['sellprice_name']??'';
            $shopset['show_guigetype'] = $shopsetdata['show_guigetype']??0;
            $shopset['show_promotion_tag'] = $shopsetdata['show_promotion_tag']??0;
            $shopset['show_guige'] = $shopsetdata['show_guige']??0;
            $shopset['prodetailtitle_type'] = $shopsetdata['prodetailtitle_type']??0;
            $shopset['prodetailtitle_value'] = $shopsetdata['prodetailtitle_value']??'';

            $userlevel = Db::name('member_level')->where('aid',$aid)->where('id',$snapshot['levelid'])->find();

            $product['commission'] = 0;
            $product['commission2'] = 0;
            $product['commissionScore'] = 0;

            if(isset($shopset['hide_cost']) && $shopset['hide_cost']==0){
                //显示成本
            }else{
                unset($product['cost_price']);
            }
            //节省金额
            $product['jiesheng_money'] = 0;
            $product['upsavemoney'] = 0;
             $product['detail'] = \app\common\System::initpagecontent($product['detail'],$aid,$member['id'],platform);
            $product['comment_starnum'] = floor($product['comment_score']);
            $product['discount_tips'] = '';

            $sysset['showgzts'] = false;

            //订单播报
            $bboglist = [];

            //促销活动
            $cuxiaolist = [];
            $newcxlist = [];

            //优惠券isgive=2 仅转赠的卡券，不可自己使用
            $couponlist = [];
            $newcplist = [];

            //商品服务
            $fuwulist = !empty($product['fuwulist'])?json_decode($product['fuwulist'],true):[];

            $minprice = $ogdata['sell_price'];
            $maxprice = $ogdata['sell_price'];
            $gglist = [];
            $price_dollar = false;
            $product['min_price'] = round($minprice,2);
            $product['max_price'] = round($maxprice,2);
            //价格显示方式
            $xcx_scheme = false;
            $shop_yuding = false;
            //是否可自提
            $bindmendianlist = [];
            $probid = $product['bid'];

            $commentposition = 0;//系统默认显示位置
            $showHeaderPic = true;
            $shopset['show_header_pic'] = $showHeaderPic;
            $custom['product_xunjia_btn'] = false;
            $product['shop_yuding'] = $shop_yuding;

            $custom['active_coin'] = 0;
            //分销份数
            $custom['commission_max_times_status'] = 0;
            //新积分
            $custom['yx_new_score'] = 0;
            $product['new_score'] = 0;
            $custom['yx_new_score_speed_pack'] = 0;
            $product['newscore_pack_ratio'] = 0;
            //农场
            $custom['yx_farm'] = 0;
            $farm_textset = [];
            $product['xunjia_gettj'] = false;//询价受购买条件限制
            $product['product_reach_days'] = 0;
            $rdata = [];
            $rdata['status'] = 1;
            $rdata['show_money_price'] = 0;
            $rdata['title'] = $product['name'];
            $rdata['shopset'] = $shopset;
            $rdata['sysset'] = $sysset;
            $rdata['isfavorite'] = 0;
            
            $rdata['business'] = [];
            $rdata['commentlist'] =[];
            $rdata['commentcount'] = 0;

            $rdata['bboglist'] = $bboglist;
            $rdata['cuxiaolist'] = $newcxlist;
            $rdata['couponlist'] = $newcplist;
            $rdata['fuwulist'] = $fuwulist;
            $rdata['tjdatalist'] = [];
            $rdata['showjiesheng'] = 0;
            $rdata['is_member_auto_addlogin'] = 0;
            $rdata['need_login'] = 0;
            //会员等级限制显示图片
            $rdata['show_image'] = 0;
            $rdata['showtoptabbar'] = 0;
            $rdata['showprice_dollar'] = $price_dollar;
            $rdata['xcx_scheme'] = $xcx_scheme;
            $rdata['mendian'] = $mendian??'';
            $rdata['bindmendianids'] = [];
            $rdata['needlocation'] = false;
            $rdata['commentposition'] = $commentposition;
            $rdata['custom'] = $custom;
            $rdata['shopdetail_menudata'] = ['list'=>false];
            $designer_info = Db::name('designer_shopdetail')->where('aid',$aid)->where('bid',$product['bid'])->find();
            if($designer_info){
                $shopdetail_menudata = json_decode($designer_info['menudata'],true);
                $rdata['shopdetail_menudata'] = $shopdetail_menudata;
            }
            $rdata['product'] = $product;
            $rdata['farm_textset'] = $farm_textset;
            }
        return $rdata;
    }

    public function formatproduct($product,$member){
        $product['sell_price_origin'] = $product['sell_price'];
        if($member){
            if($product['lvprice']==1){
                $lvprice_data = json_decode($product['lvprice_data'],true);
                if($lvprice_data && isset($lvprice_data[$member['levelid']])){
                    $product['sell_price'] = $lvprice_data[$member['levelid']];
                    }
            }else{
                }
        }
        return $product;
    }
}