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

// +----------------------------------------------------------------------
// | 自动执行  每分钟执行一次 crontab -e 加入 */1 * * * * curl https://域名/?s=/ApiAuto/index/key/配置文件中的authtoken
// | 禁止无authtoken校验的公共方法，所有方法写清楚功能注释，如有独立的计划任务方法，注释中写明
// | 大的方法写入对应的功能公共方法类中，此处只做调用
// +----------------------------------------------------------------------
namespace app\controller;
use app\BaseController;
use pay\wechatpay\WxPayV3;
use think\facade\Db;
use think\facade\Log;
class ApiAuto extends BaseController
{
    public function initialize(){

	}

	public function index(){
		$config = include(ROOT_PATH.'config.php');
		set_time_limit(0);
		ini_set('memory_limit', -1);
		if(input('param.key')!=$config['authtoken']) die('error');
		//互斥锁：防止重复配置计划任务导致并发重复执行，也防止上一轮未执行完下一轮叠加执行
		$locked = Db::query("SELECT GET_LOCK('apiauto_index', 0) AS l");
		if(!$locked[0]['l']){
			Log::write('[计划任务重复执行拦截] 原因：上一轮任务尚未执行完毕（互斥锁被占用），本次请求已跳过。请求时间：'.date('Y-m-d H:i:s').'，请求IP：'.request()->ip());
			die('running');
		}
		//分钟去重：同一分钟只执行一次
		$minute = date('YmdHi');
		if(cache('apiauto_last_minute') == $minute){
			Db::query("SELECT RELEASE_LOCK('apiauto_index')");
			Log::write('[计划任务重复执行拦截] 原因：本分钟('.$minute.')已执行过一次，疑似客户重复配置了计划任务，本次请求已跳过。请求时间：'.date('Y-m-d H:i:s').'，请求IP：'.request()->ip());
			die('executed');
		}
		cache('apiauto_last_minute', $minute);
		$this->perminute();
		//执行了多少次了
		$lastautotimes = cache('autotimes');
		if(!$lastautotimes) $lastautotimes = 0;
		cache('autotimes',$lastautotimes+1);

		//Log::write('perminute');
		$lastautohour = cache('autotimehour');
		if(!$lastautohour){
			$lastautohour = strtotime(date("Ymd H:00:00")); //整点执行
			cache('autotimehour',$lastautohour);
		}
		if($lastautohour <= time() - 3600){
			cache('autotimehour',time());
			$this->perhour();
			//Log::write('perhour');
		}
		$lastautoday = cache('autotimeday');
		if(!$lastautoday){
			$lastautoday = strtotime(date("Ymd 06:00:00")); //6点执行
			cache('autotimeday',$lastautoday);
		}
//		if($lastautoday <= time() - 86400){
//			cache('autotimeday',time());
//			$this->perday();
//			\think\facade\Log::write('perday');
//		}
        if(date('H:i')=='02:00'){
            cache('autotimeday',time());
			$this->perday();
			\think\facade\Log::write('perday');
        }

        //会员未购买 过期
        if(getcustom('member_vip_edit')){
            //定时0点执行
            $time = (int)date("H",time());
            if($time == 0){
                $this->member_vip_edit();
            }
        }

        if(getcustom('commission_butie')){
            //分销补贴，每天0点10分执行一次
            if(date('H:i')=='00:10'){
                $this->commission_butie();
            }
        }
        if(getcustom('yx_choujiang_manren')){
            //满人开奖活动，每分钟执行一次开奖
            $this->manren_choujiang();
        }
    
        if(getcustom('yx_money_monthsend')){
            //定时每月初0点执行充值每个月返还
            $time = (int)date("H",time());
            if($time == 0){
            	$can = true;
                //确保一个月执行一次
                $yx_money_monthsend_time = cache('yx_money_monthsend_time');
                $n_time = strtotime(date("Y-m",time()));
                if(!$yx_money_monthsend_time){
                    cache('yx_money_monthsend_time',$n_time);
                }else{
                    if($yx_money_monthsend_time == $n_time){
                        $can = false;
                    }else{
                        cache('yx_money_monthsend_time',$n_time);
                    }
                }
                if($can){
	                \app\custom\yingxiao\MoneyMonthsendCustom::deal_monthsend();
	            }
            }
        }
        if(getcustom('yx_commission_to_lingqiantong')){
			//定时1点执行
			$time = (int)date("H",time());
			if($time == 1){
				$yx_commission_to_lingqiantong_time = cache('yx_commission_to_lingqiantong_time');

				$n_time = strtotime(date("Y-m-d",time()));

				$can = true;
				if(!$yx_commission_to_lingqiantong_time){
					cache('yx_commission_to_lingqiantong_time',$n_time);
				}else{
					if($yx_commission_to_lingqiantong_time == $n_time){
						$can = false;
					}else{
						cache('yx_commission_to_lingqiantong_time',$n_time);
					}
				}
				if($can){
					$this->commissionToLingqiantongDay();
				}
			}
		}
        if(getcustom('yx_cashback_time') || getcustom('yx_cashback_stage')){
            //定时0点执行 购物返现
            $time = (int)date("H",time());
            $n_time = strtotime(date("Y-m-d",time()));
            if($time == 0){
                $can = true;
                //确保每天
                $yx_cashback_time_time = cache('yx_cashback_time_time');
                if(!$yx_cashback_time_time){
                    cache('yx_cashback_time_time',$n_time);
                }else{
                    if($yx_cashback_time_time == $n_time){
                        $can = false;
                    }else{
                        cache('yx_cashback_time_time',$n_time);
                    }
                }
                if($can){
                    \app\custom\OrderCustom::deal_autocashback();
                }
            }

            //执行5分钟后再执行
            $yx_cashback_time_time2 = cache('yx_cashback_time_time');
            if($yx_cashback_time_time2 && $yx_cashback_time_time2 == $n_time && $yx_cashback_time_time2 <= time() - 300){
                //执行3分钟后再执行
                $yx_cashback_time_time3 = cache('yx_cashback_time_time3');
                if(!$yx_cashback_time_time3 || ($yx_cashback_time_time3 && $yx_cashback_time_time3 <= time() - 180)){
                    cache('yx_cashback_time_time3',time());
                    \app\custom\OrderCustom::deal_autocashback(0,1);
                }
            }
        }

        if(getcustom('car_management')){
            //到期提醒，每天11点00分执行一次
            if(date('H:i')=='11:00'){
                $this->carManagement();
            }
        }
        if(getcustom('product_lvxin_replace_remind')){
            //滤芯可用天数倒计时，每天执行一次
            if(date('H:i')=='00:13'){
                $daytime = strtotime(date('Y-m-d',time()). ' 23:59:59');
                $time = time();
                Db::name('product_lvxin_replace')->where('day','>',0)->where('daytime','<',$time)->update(['day' => Db::raw("day-1"),'daytime' =>$daytime]);
            }

            //过期提醒
            if(date('H:i')=='08:16'){
                $this->send_lvxin_replace_remind();
            }
        }

        if(getcustom('shop_order_excel_countpay')){
            //定时0点执行 商城订单数据统计
            $time = (int)date("H",time());
            if($time == 0){
                $can = true;
                //确保每天
                $shop_order_excel_countpay_time = cache('shop_order_excel_countpay_time');
                $n_time = strtotime(date("Y-m-d",time()));
                if(!$shop_order_excel_countpay_time){
                    cache('shop_order_excel_countpay_time',$n_time);
                }else{
                    if($shop_order_excel_countpay_time == $n_time){
                        $can = false;
                    }else{
                        cache('shop_order_excel_countpay_time',$n_time);
                    }
                }
                if($can){
                    $this->shopOrderExcelCountpay();
                }
            }
        }

        if(getcustom('member_tag_age')){
            //定时每月初1点执行-会员年龄标签每月发放积分
//            $time = (int)date("H",time());
//            if($time == 1){
//                $can = true;
//                //确保一个月执行一次
//                $member_tag_age_time = cache('member_tag_age');
//                $n_time = strtotime(date("Y-m",time()));
//                if(!$member_tag_age_time){
//                    cache('member_tag_age',$n_time);
//                }else{
//                    if($member_tag_age_time == $n_time){
//                        $can = false;
//                    }else{
//                        cache('member_tag_age',$n_time);
//                    }
//                }
//                if($can){
//                    $admin = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
//                    if($admin){
//                        foreach($admin as $v){
//                            $this->memberTagAgeGiveScore($v['id']);
//                        }
//                        unset($v);
//                    }
//                }
//            }

            //每天2点执行-根据年龄自动升级年龄标签
            $time1 = (int)date("H",time());
            if($time1 == 2){
                $can1 = true;
                //确保每天
                $day_member_tag_age = cache('day_member_tag_age');
                $n_time1 = strtotime(date("Y-m-d",time()));
                if(!$day_member_tag_age){
                    cache('day_member_tag_age',$n_time1);
                }else{
                    if($day_member_tag_age == $n_time1){
                        $can1 = false;
                    }else{
                        cache('day_member_tag_age',$n_time1);
                    }
                }
                if($can1){
                    $admin = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
                    if($admin){
                        foreach($admin as $v){
                            $this->everyDayCheckTagAge($v['id']);
                        }
                        unset($v);
                    }
                }
            }
        }
        if(getcustom('member_pid_reset')){
            //每天02点00分执行一次
            if(date('H:i')=='02:00'){
                $this->memberPidReset();
            }
        }

        //新版微信商家转账查询
        $this->auto_check_transfer();
        $this->auto_check_transfer_auth();
        if(getcustom('yx_invite_cashback_time')){
            //定时1点执行 邀请购物返现
            $time = (int)date("H",time());
            $n_time = strtotime(date("Y-m-d",time()));
            if($time == 1){
                $can = true;
                //确保每天
                $yx_invite_cashback_time = cache('yx_invite_cashback_time');
                if(!$yx_invite_cashback_time){
                    cache('yx_invite_cashback_time',$n_time);
                }else{
                    if($yx_invite_cashback_time == $n_time){
                        $can = false;
                    }else{
                        cache('yx_invite_cashback_time',$n_time);
                    }
                }
                if($can){
                    \app\custom\OrderCustom::deal_autoinvitecashback();
                }
            }

            //执行5分钟后再执行
            $yx_invite_cashback_time2 = cache('yx_invite_cashback_time');
            if($yx_invite_cashback_time2 && $yx_invite_cashback_time2 == $n_time && $yx_invite_cashback_time2 <= time() - 300){
                //执行3分钟后再执行
                $yx_invite_cashback_time3 = cache('yx_invite_cashback_time3');
                if(!$yx_invite_cashback_time3 || ($yx_invite_cashback_time3 && $yx_invite_cashback_time3 <= time() - 180)){
                    cache('yx_invite_cashback_time3',time());
                    \app\custom\OrderCustom::deal_autoinvitecashback(0,1);
                }
            }
        }

        if(getcustom('freeze_money')){
            //每分钟检测一次冻结资金有效期
            $this->check_freeze_money();
        }

        if(getcustom('auto_del_member')){
            $this->memberAutoDel();
        }

        
        if(getcustom('yx_lucky_three')){
            //好运三连：到点自动开奖 + 超时7天未选号自动随机选号
            \app\custom\yingxiao\LuckyThreeCustom::autoOpen();
            \app\custom\yingxiao\LuckyThreeCustom::autoPick();
        }
        //统一发送微信模版消息
        $this->sendWechatTmpl();

		Db::query("SELECT RELEASE_LOCK('apiauto_index')");
		die;
	}

	//每分钟执行一次
	private function perminute(){
		$time = time();

        if(getcustom('h5zb')){
            $config = include(ROOT_PATH.'config.php');
            $urlroom = PRE_URL.'/?s=/ApiAuto/roomProductAutoOnline/key/'.$config['authtoken'];
            syncRequest($urlroom);
            \app\custom\H5zb::autoCloseZb();//10分钟未推流，自动关闭直播
        }
		//60分钟自动关闭订单 释放库存
		$orderlist = Db::name('shop_order')->where('status',0)->select()->toArray();
		//批量取各aid的自动关闭分钟数，避免循环内查库
		$autocloseArr = $orderlist ? Db::name('shop_sysset')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->column('autoclose','aid') : [];
		foreach($orderlist as $order){
			if($order['createtime'] + ($autocloseArr[$order['aid']] ?? 0)*60 > time()) continue;
			$aid = $order['aid'];
			$mid = $order['mid'];
			$orderid = intval($order['id']);
			$order = Db::name('shop_order')->where('id',$orderid)->find();
			if(!$order || $order['status']!=0){
				//return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
			}else{
				//加库存
				$oglist = Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select()->toArray();
                if(getcustom('product_presell')){
                    //预售商品
                    if($order['presellstatus']==2 && $oglist){
                        //查询是否超出尾款支付时间
                        $presell_payday2 = Db::name('shop_product')->where('id',$oglist[0]['proid'])->value('presell_payday2');
                        if($presell_payday2 && $presell_payday2>=time()){
                            continue;
                        } else {
                            $this->dealPresellOrder($order);
                        }
                    }
                }
				foreach($oglist as $og){
					Db::name('shop_guige')->where('aid',$aid)->where('id',$og['ggid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("IF(sales>=".$og['num'].",sales-".$og['num'].",0)")]);
					Db::name('shop_product')->where('aid',$aid)->where('id',$og['proid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("IF(sales>=".$og['num'].",sales-".$og['num'].",0)")]);
                    if(getcustom('extend_exchange_card_product_pickuptime')){
                        if($og['pickuptime']){
                            Db::name('shop_product_pickuptime')->where('proid',$og['proid'])->where('pickuptime',$og['pickuptime'])->where('aid',aid)->inc('stock',$og['num'])->update();
                        }
                    }
					if(getcustom('guige_split')){
						\app\model\ShopProduct::addlinkstock($og['proid'],$og['ggid'],$og['num']);
					}
                    if(getcustom('product_chinaums_subsidy') && $og['subsidy_id'] && $og['cred_frozen_no']){
                        //国补资格解锁
                        $subsidyRecord = Db::name('chinaums_subsidy_apply')->where('id',$og['subsidy_id'])->find();
                        $subsidyRecord['cred_frozen_no'] = $og['cred_frozen_no'];
                        $subsidy = new \app\custom\ChinaumsSubsidy($aid);
                        $cancelRes = $subsidy->authCodeCancel($subsidyRecord);
                        if($cancelRes['respCode'] == '000000'){
                            Db::name('chinaums_subsidy_apply')->where('id',$og['subsidy_id'])->update(['status'=>1]);
                        }
                    }
                    if(getcustom('deposit')) {
                        if ($og['deposit_hexiao_num'] > 0) {
                            \app\common\Member::addDeposit($og['aid'], $og['bid'], $og['mid'], $og['deposit_hexiao_num'], $og['deposit_id'], '取消订单解冻' . t('押金'), ['orderid' => $order['id']]);
                        }
                    }
				}
				//优惠券抵扣的返还
				if($order['coupon_rid']){
                    \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order,2);
				}
				if(getcustom('money_dec')){
		            //返回余额抵扣
		            if($order['dec_money']>0){
		                \app\common\Member::addmoney($aid,$mid,$order['dec_money'],t('余额').'抵扣返回，订单号: '.$order['ordernum']);
		            }
		        }
                if(getcustom('pay_money_combine')){
                    //返回余额组合支付
                    if($order['combine_money']>0){
                    	$up =  Db::name('shop_order')->where('id',$orderid)->where('combine_money',$order['combine_money'])->update(['combine_money'=>0]);
                    	if($up){
                    		$res = \app\common\Member::addmoney($aid,$mid,$order['combine_money'],t('余额').'组合支付返回，订单号: '.$order['ordernum']);
	                        if(!$res || $res['status'] !=1){
	                            Db::name('shop_order')->where('id',$orderid)->update(['combine_money'=>$order['combine_money']]);
	                        }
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
				$rs = Db::name('shop_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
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
                                \app\common\Admin::addmoney($order['aid'],$order['allsecond_price'],'商城商品订单关闭返回，订单号：'.$order['ordernum'],'',$order['id'],'shop');
                            }
                        }
                    }
                }

				if($order['platform'] == 'toutiao'){
					\app\common\Ttpay::pushorder($aid,$order['ordernum'],2);
				}
                if(getcustom('transfer_order_parent_check')){
                     Db::name('transfer_order_parent_check_log')->where('orderid',$orderid)->where('aid',$aid)->where('status',0)->where('hide',0)->update(['status'=>2,'examinetime'=>time()]);

                    //关闭订单减分销数据统计的单量
                    \app\common\Fenxiao::decTransferOrderCommissionTongji($aid, $mid, $orderid, 1);
                }
                if(getcustom('erp_hupun')){
                    //万里牛erp
                    $wln = new \app\custom\Hupun($order['aid']);
                    $wln->orderPush($order['id']);
                }
				//return $this->json(['status'=>1,'msg'=>'操作成功']);
				//$rs = \app\common\Wxpay::closeorder($order['aid'],$order['ordernum'],$order['platform']);
			}
            \app\common\Order::order_close_done($order['aid'],$order['id'],'shop');
		}
        unset($order);
        //自动关闭退货退款超时订单（默认7天 仅处理有新增审核通过时间refund_passtime的订单）
        $refundorderlist = Db::name('shop_refund_order')->where('refund_status',4)->where('isexpress',0)->where('return_passtime','>',0)->where('refund_type','return')->select()->toArray();
        $autocloseArr = $returnOvertimeRemindArr = [];//自动关闭、退货提前提醒
        //批量取各商户退货时限，避免循环内查库（bid=0 走平台设置，仍走缓存）
        $bids = $refundorderlist ? array_values(array_unique(array_filter(array_column($refundorderlist,'bid')))) : [];
        $businessReturnArr = $bids ? Db::name('business')->whereIn('id',$bids)->column('return_autoclose','id') : [];
        foreach($refundorderlist as $order){
            if(!isset($autocloseArr[$order['bid']])){
                if($order['bid']){
                    $autocloseArr[$order['bid']] = $businessReturnArr[$order['bid']] ?? 0;
                }else{
                    $autocloseArr[$order['bid']] = getShopSet($order['aid'],'return_autoclose');
                }
                $endtime = time()-$autocloseArr[$order['bid']] * 86400;
            }else{
                $endtime = time()-$autocloseArr[$order['bid']] * 86400;
            }

            if($order['return_passtime']<=$endtime){
                if(getcustom('supply_zhenxin')){
                    if($order['issource'] && $order['source'] == 'supply_zhenxin'){
                        $cancelrefund = \app\custom\SupplyZhenxinCustom::cancelrefund($order['aid'],$order['bid'],$order['zxservice_sn']);
                        if(!$cancelrefund || $cancelrefund['status'] != 1){
                            continue;
                        }
                    }
                }
                if(getcustom('return_component')){
                    //只有returnquery.status=2 用户自主填写运单时才可解绑
                    $isopen = \app\model\ShopOrder::checkReturnComponent($order['aid'],$order['bid']);
                    if($isopen){
                        $unbindRes = \app\common\WxDelivery::returnUnbind($order['aid'],$order['return_id']);
                    }
                }
                $rupdate = [];
                $rupdate = ['refund_status'=>0];
                $up = Db::name('shop_refund_order')->where('id',$order['id'])->where('refund_status',4)->where('isexpress',0)->update($rupdate);
                if($up){
                    $refundgoodslist = Db::name('shop_refund_order_goods')->where('refund_orderid',$order['id'])->where('aid',$order['aid'])->select()->toArray();
                    foreach ($refundgoodslist as $refundgoods) {
                        //恢复退款数量
                        Db::name('shop_order_goods')->where('id',$refundgoods['ogid'])->where('orderid',$order['orderid'])->where('aid',$order['aid'])->dec('refund_num', $refundgoods['refund_num'])->update();
                    }
                    if($order['fromwxvideo'] == 1){
                        \app\common\Wxvideo::aftersaleupdate($order['orderid'],$order['id']);
                    }
                }
            }else{
                //查询是否开启了退货提前提醒
                if($order['refund_type'] == 'return' && !$order['return_overtime_remind_status']){
                    if(!$returnOvertimeRemindArr[$order['bid']]){
                        if($order['bid']){
                            $returnOvertimeRemindSet = $returnOvertimeRemindArr[$order['bid']] = Db::name('business')->where('id',$order['bid'])->field('return_autoclose,return_overtime_remind,return_overtime_remind_time')->find();
                        }else{
                            $returnOvertimeRemindSet = $returnOvertimeRemindArr[$order['bid']] = getShopSet($order['aid'],',return_autoclose,return_overtime_remind,return_overtime_remind_time');
                        }
                    }else{
                        $returnOvertimeRemindSet = $returnOvertimeRemindArr[$order['bid']];
                    }
                    //满足已开启提醒、且提醒时间在合理范围，发送提醒
                    if($returnOvertimeRemindSet && $returnOvertimeRemindSet['return_overtime_remind'] && $returnOvertimeRemindSet['return_overtime_remind_time']>0 && $returnOvertimeRemindSet['return_overtime_remind_time']<$returnOvertimeRemindSet['return_autoclose']){

                        $endtime = time() - ($returnOvertimeRemindSet['return_autoclose'] - $returnOvertimeRemindSet['return_overtime_remind_time']) * 86400;
                        if($order['return_passtime']<=$endtime){
                            //公众号消息
                            $tmplcontent = [];
                            $tmplcontentNew = [];
                            $tmplcontentNew['thing8'] = $order['title'];
                            $tmplcontentNew['character_string6'] = $order['ordernum'];
                            $tmplcontentNew['thing20'] = '请尽快寄出并填写物流单号，避免售后关闭';
                            \app\common\Wechat::sendtmpl($order['aid'],$order['mid'],'tmpl_return_overtime_remind',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
                            //订阅消息
                            $tmplcontent = [];
                            $tmplcontent['thing6'] = $order['title'];
                            $tmplcontent['character_string1'] = $order['ordernum'];
                            $tmplcontent['thing4'] = '请尽快寄出并填写物流单号，避免售后关闭';
                            $tmplcontentnew = [];
                            \app\common\Wechat::sendwxtmpl($order['aid'],$order['mid'],'tmpl_return_overtime_remind',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

                            Db::name('shop_refund_order')->where('id',$order['id'])->where('return_overtime_remind_status',0)->update(['return_overtime_remind_status'=>1]);
                        }
                    }
                }
            }
        }
        unset($order);
		//秒杀
		$orderlist = Db::name('seckill_order')->where('status',0)->select()->toArray();
		//批量取各aid的自动关闭分钟数，避免循环内查库
		$autocloseArr = $orderlist ? Db::name('seckill_sysset')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->column('autoclose','aid') : [];
		foreach($orderlist as $order){
			if($order['createtime'] + ($autocloseArr[$order['aid']] ?? 0)*60 > time()) continue;
			$aid = $order['aid'];
			$mid = $order['mid'];
			$orderid = intval($order['id']);
			$order = Db::name('seckill_order')->where('id',$orderid)->find();
			if(!$order || $order['status']!=0){
				//return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
			}else{
				//加库存
				Db::name('seckill_product')->where('aid',$aid)->where('id',$order['proid'])->update(['stock'=>Db::raw("stock+".$order['num']),'sales'=>Db::raw("IF(sales>=".$order['num'].",sales-".$order['num'].",0)")]);
                if($order['ggid']) Db::name('seckill_guige')->where('aid',$aid)->where('id',$order['ggid'])->update(['stock'=>Db::raw("stock+".$order['num']),'sales'=>Db::raw("IF(sales>=".$order['num'].",sales-".$order['num'].",0)")]);
				//优惠券抵扣的返还
				if($order['coupon_rid'] > 0){
                    \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
				}
				$rs = Db::name('seckill_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
			}
		}

		//积分兑换
		$orderlist = Db::name('scoreshop_order')->where('status',0)->select()->toArray();
		//批量取各aid的自动关闭分钟数，避免循环内查库
		$autocloseArr = $orderlist ? Db::name('scoreshop_sysset')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->column('autoclose','aid') : [];
		foreach($orderlist as $order){
			if($order['createtime'] + ($autocloseArr[$order['aid']] ?? 0)*60 > time()) continue;
			$aid = $order['aid'];
			$mid = $order['mid'];
			$orderid = intval($order['id']);
			$order = Db::name('scoreshop_order')->where('id',$orderid)->find();
			if(!$order || $order['status']!=0){
				//return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
			}else{

				//加库存
				$oglist = Db::name('scoreshop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select()->toArray();
				foreach($oglist as $og){
					Db::name('scoreshop_product')->where('aid',$aid)->where('id',$og['proid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("IF(sales>=".$og['num'].",sales-".$og['num'].",0)")]);
                    if($og['ggid']) Db::name('scoreshop_guige')->where('aid',$aid)->where('id',$og['ggid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("IF(sales>=".$og['num'].",sales-".$og['num'].",0)")]);
				}
				//优惠券抵扣的返还
				if($order['coupon_rid'] > 0){
                    \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
				}
				$rs = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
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
                               \app\common\Admin::addmoney($order['aid'],$order['allsecond_price'],t('积分',$order['aid']).'商品订单关闭返回，订单号：'.$order['ordernum'],'',$order['id'],'scoreshop');
                            }
                        }
                    }
                }
			}
            \app\common\Order::order_close_done($order['aid'],$order['id'],'scoreshop');
		}

		//预约服务
		$orderlist = Db::name('yuyue_order')->where('status',0)->select()->toArray();
		//批量取各aid+bid的自动关闭分钟数，避免循环内查库
		$autocloseArr = [];
		if($orderlist){
			foreach(Db::name('yuyue_set')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->field('aid,bid,autoclose')->select()->toArray() as $set){
				$autocloseArr[$set['aid'].'_'.$set['bid']] = $set['autoclose'];
			}
		}
		foreach($orderlist as $order){
			if($order['createtime'] + ($autocloseArr[$order['aid'].'_'.$order['bid']] ?? 0)*60 > time()) continue;
			$aid = $order['aid'];
			$mid = $order['mid'];
			$orderid = intval($order['id']);

			//加库存
			Db::name('yuyue_product')->where('aid',$aid)->where('id',$order['proid'])->update(['stock'=>Db::raw("stock+".$order['num']),'sales'=>Db::raw("IF(sales>=".$order['num'].",sales-".$order['num'].",0)")]);
			Db::name('yuyue_guige')->where('aid',$aid)->where('id',$order['ggid'])->update(['stock'=>Db::raw("stock+".$order['num']),'sales'=>Db::raw("IF(sales>=".$order['num'].",sales-".$order['num'].",0)")]);
			//优惠券抵扣的返还
			if($order['coupon_rid'] > 0){
                \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
			}
			$rs = Db::name('yuyue_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
			//积分抵扣的返还
			if($order['scoredkscore'] > 0){
				\app\common\Member::addscore($aid,$order['mid'],$order['scoredkscore'],'订单退款返还');
			}
            if(getcustom('yuyue_money_dec')){
                if($order['dec_money']>0 && $order['dec_money_status'] == 1){
                    Db::name('yuyue_order')->where('id',$order['id'])->update(['dec_money_status'=>0]);
                    \app\common\Member::addmoney($order['aid'],$order['mid'],$order['dec_money'],t('余额').'抵扣返还,订单号: '.$order['ordernum']);
                }
            }
			//退款成功通知
			$tmplcontent = [];
			$tmplcontent['first'] = '您的订单已经完成退款，¥'.$order['refund_money'].'已经退回您的付款账户，请留意查收。';
			$tmplcontent['remark'] = '请点击查看详情~';
			$tmplcontent['orderProductPrice'] = (string) $order['refund_money'];
			$tmplcontent['orderProductName'] = $order['title'];
			$tmplcontent['orderName'] = $order['ordernum'];
            $tmplcontentNew = [];
            $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
            $tmplcontentNew['thing2'] = $order['title'];//商品名称
            $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
			\app\common\Wechat::sendtmpl($aid,$order['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
			//订阅消息
			$tmplcontent = [];
			$tmplcontent['amount6'] = $order['refund_money'];
			$tmplcontent['thing3'] = $order['title'];
			$tmplcontent['character_string2'] = $order['ordernum'];
			
			$tmplcontentnew = [];
			$tmplcontentnew['amount3'] = $order['refund_money'];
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
			$rs = \app\common\Sms::send($aid,$tel,'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$order['refund_money']]);
            \app\common\Order::order_close_done($order['aid'],$order['id'],'yuyue');
		}
        if(getcustom('h5zb')){
            \app\custom\H5zb::roomProductAutoOnline();
        }

        // 闯关购
        if (getcustom('yx_challenge_buy')) {
            $this->restoreChallengeStock();
        }

        //佣金微信分账
        if(getcustom('commission_fenzhang_wxpay')){
            $this->auto_wxfz_jiesuanCommission();
        }

        if(getcustom('water_happy_ti')){
            //扫码打水
            $this->waterHappytiAutoOrder();
        }
        if(getcustom('gold_bean_shop')){
            $this->goldBeanShopAutoOrder();
        }
		//预约服务 几分钟内未接单自动退款
		if(getcustom('hmy_yuyue')){
			$orderlist = Db::name('yuyue_order')->where('status',1)->where('worker_orderid',0)->select()->toArray();
			//批量取各aid+bid的最少预约分钟数，避免循环内查库
			$autocloseArr = [];
			if($orderlist){
				foreach(Db::name('yuyue_set')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->field('aid,bid,minminute')->select()->toArray() as $set){
					$autocloseArr[$set['aid'].'_'.$set['bid']] = $set['minminute'];
				}
			}
			foreach($orderlist as $order){
				if($order['paytime'] + ($autocloseArr[$order['aid'].'_'.$order['bid']] ?? 0)*60 > time()) continue;
				$aid = $order['aid'];
				$mid = $order['mid'];
				$bid = $order['bid'];
				$orderid = intval($order['id']);
				//	$rs = Db::name('yuyue_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4]);
				//退款
				Db::name('yuyue_order')->where('id',$orderid)->where('aid',$aid)->where('bid',$bid)->update(['status'=>4,'closetime'=>time(),'refund_status'=>2,'refund_money'=>$order['totalprice'],'refund_reason'=>'超时未接单退款','refund_time'=>time()]);
				$rs = \app\common\Order::refund($order,$order['totalprice'],'超时未接单退款');

				$config = include(ROOT_PATH.'config.php');
				$appId=$config['hmyyuyue']['appId'];
				$appSecret=$config['hmyyuyue']['appSecret'];
				$headrs = array('content-type: application/json;charset=UTF-8','appid:'.$appId,'appSecret:'.$appSecret);
				$url = 'https://shifu.api.kkgj123.cn/api/1/order/cancel';
				$data = [];
				$data['sysOrderNo'] = $order['sysOrderNo'];
				$data['cancelParty'] = 3;
				$data['cancelReason'] = '超时取消';
				$data = json_encode($data,JSON_UNESCAPED_UNICODE);
				$res = curl_post($url,$data,'',$headrs);
				$res = json_decode($res,true);
			}
		}
        if(getcustom('yuyue_timeout_refund')){
            $orderlist = Db::name('yuyue_order')->where('status',1)->where('worker_orderid',0)->select()->toArray();
            $autocloseArr = [];
            foreach($orderlist as $order){
                $keyab = $order['aid'].'_'.$order['bid'];
                if(!isset($autocloseArr[$keyab])){
                    $yuyue_set = Db::name('yuyue_set')->where('aid',$order['aid'])->where('bid',$order['bid'])->field('timeout_hours,timeout_refund_status')->find();
                    $autocloseArr[$keyab] = $yuyue_set;
                }
                //开关判断
                if($autocloseArr[$keyab]['timeout_refund_status'] == 0) continue;
                if($autocloseArr[$keyab]['timeout_hours'] == 0) continue; //填写0则不退款

                $timeoutSeconds = round($autocloseArr[$keyab]['timeout_hours'] * 3600); //小时转秒
                if($order['paytime'] + $timeoutSeconds > time()) continue;

                $aid = $order['aid'];
                $bid = $order['bid'];
                $orderid = intval($order['id']);
                // 退款
                Db::name('yuyue_order')->where('id',$orderid)->where('aid',$aid)->where('bid',$bid)->update(['status'=>4,'closetime'=>time(),'refund_status'=>2,'refund_money'=>$order['totalprice'],'refund_reason'=>'超时未接单退款','refund_time'=>time()]);
                //减去尾款
                if($order['balance_price']>0 && $order['balance_pay_status']==0){
                    $order['totalprice'] = round($order['totalprice'] - $order['balance_price'],2);
                }
                \app\common\Order::refund($order,$order['totalprice'],'订单超时未接单退款，订单号：'.$order['ordernum']);
            }
        }
		//超时的团
		$time = time();
		$collagewhere = [];
		if(getcustom('yx_collage_jieti')){
            $collagewhere[] = ['collage_type','=',0];
        }
		$tlist = Db::name('collage_order_team')->where($collagewhere)->where("`status`=1 and createtime+teamhour*3600<{$time}")->select()->toArray();
		Db::name('collage_order_team')->where($collagewhere)->where("`status`=1 and createtime+teamhour*3600<{$time}")->update(['status'=>3]);//改成失败状态
		if($tlist){//退款
			foreach($tlist as $t){
				$sysset = Db::name('admin')->where('id',$t['aid'])->find();
				$orderlist = Db::name('collage_order')->where('status',1)->where('teamid',$t['id'])->where('buytype','<>',1)->select()->toArray();
				foreach($orderlist as $orderinfo){

                    Db::name('collage_order')->where('id',$orderinfo['id'])->update(['status'=>4,'closetime'=>time()]);

					if($orderinfo['paytype']=='微信支付'){
						$payorder = Db::name('payorder')->where('aid',$orderinfo['aid'])->where('type','collage')->where('status',1)->where('ordernum',$orderinfo['ordernum'])->find();
						$rs = \app\common\Wxpay::refund($orderinfo['aid'],$orderinfo['platform'],$orderinfo['ordernum'],$orderinfo['totalprice'],$orderinfo['totalprice'],'拼团失败',$orderinfo['bid'],$payorder);
					}else{
						\app\common\Member::addmoney($orderinfo['aid'],$orderinfo['mid'],$orderinfo['totalprice'],'拼团失败退款');
					}
					//积分抵扣的返还
					if($orderinfo['scoredkscore'] > 0){
						\app\common\Member::addscore($orderinfo['aid'],$orderinfo['mid'],$orderinfo['scoredkscore'],'拼团失败退款返还');
					}
					//扣除消费赠送积分
        			\app\common\Member::decscorein($orderinfo['aid'],'collage',$orderinfo['id'],$orderinfo['ordernum'],'拼团失败退款扣除消费赠送');
					//优惠券抵扣的返还
					if($orderinfo['coupon_rid'] > 0){
                        \app\common\Coupon::refundCoupon2($orderinfo['aid'],$orderinfo['mid'],$orderinfo['coupon_rid'],$orderinfo);
					}
                    //非机器人订单，进行通知信息
                    if(!$orderinfo['isjiqiren']){
    					//退款成功通知
    					$tmplcontent = [];
    					$tmplcontent['first'] = '拼团失败退款，¥'.$orderinfo['totalprice'].'已经退回您的付款账户，请留意查收。';
    					$tmplcontent['remark'] = '请点击查看详情~';
    					$tmplcontent['orderProductPrice'] = (string) $orderinfo['totalprice'];
    					$tmplcontent['orderProductName'] = $orderinfo['title'];
    					$tmplcontent['orderName'] = $orderinfo['ordernum'];
                        $tmplcontentNew = [];
                        $tmplcontentNew['character_string1'] = $orderinfo['ordernum'];//订单编号
                        $tmplcontentNew['thing2'] = $orderinfo['title'];//商品名称
                        $tmplcontentNew['amount3'] = $orderinfo['totalprice'];//退款金额
    					\app\common\Wechat::sendtmpl($orderinfo['aid'],$orderinfo['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('activity/collage/orderlist',$orderinfo['aid']),$tmplcontentNew);
    					//订阅消息
    					$tmplcontent = [];
    					$tmplcontent['amount6'] = $orderinfo['totalprice'];
    					$tmplcontent['thing3'] = $orderinfo['title'];
    					$tmplcontent['character_string2'] = $orderinfo['ordernum'];
    					
    					$tmplcontentnew = [];
    					$tmplcontentnew['amount3'] = $orderinfo['totalprice'];
    					$tmplcontentnew['thing6'] = $orderinfo['title'];
    					$tmplcontentnew['character_string4'] = $orderinfo['ordernum'];
    					\app\common\Wechat::sendwxtmpl($orderinfo['aid'],$orderinfo['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

    					//短信通知
    					$member = Db::name('member')->where('id',$orderinfo['mid'])->find();
    					if($member['tel']){
    						$tel = $member['tel'];
    					}else{
    						$tel = $orderinfo['tel'];
    					}
    					$rs = \app\common\Sms::send($orderinfo['aid'],$tel,'tmpl_tuisuccess',['ordernum'=>$orderinfo['ordernum'],'money'=>$orderinfo['totalprice']]);
                    }
				}
			}
		}
		
        if(getcustom('yx_collage_jieti')){
            //拼团，根据设置的结束时间进行结束操作
            $time = time();
            $jt_collage_list_team = Db::name('collage_order_team')->where('collage_type',1)->where("`status`=1 and endtime<{$time}")->select()->toArray();
            foreach($jt_collage_list_team as $jtckey=>$jtcval){
                $jtc_count = Db::name('collage_order')->where('aid',$jtcval['aid'])->where('bid',$jtcval['bid'])->where('teamid',$jtcval['id'])->where('status',1)->count();
                //更改团的状态
                Db::name('collage_order_team')->where('aid',$jtcval['aid'])->where('bid',$jtcval['bid']) ->where('id',$jtcval['id'])->update(['status' => 2,'num' => $jtc_count]);
                //修改团对应订单的数量,根据总数量 对应设置中的商品数量
                $jtdata = Db::name('collage_product')->where('aid',$jtcval['aid'])->where('bid',$jtcval['bid'])->where('id',$jtcval['proid'])->value('jieti_data');
                $jtdata = json_decode($jtdata,true);
                $give_num =1;
                foreach($jtdata as $key=>$val){
                    if($jtc_count >= $val['teamnum'] && $val['goodsnum'] > $give_num ){
                        $give_num = $val['goodsnum'];
                    }
                }
                Db::name('collage_order')->where('aid',$jtcval['aid'])->where('bid',$jtcval['bid'])->where('teamid',$jtcval['id'])->where('status',1)->update(['num'=>$give_num,'status'=>3,'collect_time'=>time()]);
            }
        }

		//超时的幸运拼团
		//超时的团
		$time = time();
		$tlist = Db::name('lucky_collage_order_team')->where("`status`=1 and createtime+teamhour*3600<{$time}")->select()->toArray();
		Db::name('lucky_collage_order_team')->where("`status`=1 and createtime+teamhour*3600<{$time}")->update(['status'=>3]);//改成失败状态
		if($tlist){//退款
			foreach($tlist as $t){
				$sysset = Db::name('admin')->where('id',$t['aid'])->find();
				$orderlist = Db::name('lucky_collage_order')->where('status',1)->where('isjiqiren',0)->where('teamid',$t['id'])->where('buytype','<>',1)->select()->toArray();
				foreach($orderlist as $orderinfo){
					$product = Db::name('lucky_collage_product')->where(['id'=>$orderinfo['proid']])->find();
                    if(getcustom('luckycollage_fail_norefund',$t['aid'])){
                        if($product['failtklx']=='3'){
                            //不退款
                            \app\common\Order::order_close_done($orderinfo['aid'],$orderinfo['id'],'lucky_collage');
                            continue;
                        }
                    }
                    if($product['failtklx']=='1'){
                        if(getcustom('luckycollage_score_pay')){
                            if($orderinfo['is_score_pay'] == 1){
                                \app\common\Member::addscore($orderinfo['aid'],$orderinfo['mid'],$orderinfo['totalscore'],'拼团失败订单返还');
                            }
                        }
                        \app\common\Order::refund($orderinfo,$orderinfo['totalprice'],'拼团失败订单退款');
                    }else{
                        \app\common\Member::addmoney($orderinfo['aid'],$orderinfo['mid'],$orderinfo['totalprice'],'拼团失败退款');
                    }
                    /*if($orderinfo['paytype']=='微信支付'){
                        $rs = \app\common\Wxpay::refund($orderinfo['aid'],$orderinfo['platform'],$orderinfo['ordernum'],$orderinfo['totalprice'],$orderinfo['totalprice'],'拼团失败');
                    }else{
                        \app\common\Member::addmoney($orderinfo['aid'],$orderinfo['mid'],$orderinfo['totalprice'],'拼团失败退款');
                    }*/
                    //积分抵扣的返还
                    if($orderinfo['scoredkscore'] > 0){
                        \app\common\Member::addscore($orderinfo['aid'],$orderinfo['mid'],$orderinfo['scoredkscore'],'拼团失败退款返还');
                    }
                    //扣除消费赠送积分
                    \app\common\Member::decscorein($orderinfo['aid'],'lucky_collage',$orderinfo['id'],$orderinfo['ordernum'],'拼团失败退款扣除消费赠送');
                    //优惠券抵扣的返还
                    if($orderinfo['coupon_rid'] > 0){
                        \app\common\Coupon::refundCoupon2($orderinfo['aid'],$orderinfo['mid'],$orderinfo['coupon_rid'],$orderinfo);
                    }
                    Db::name('lucky_collage_order')->where('id',$orderinfo['id'])->update(['status'=>4,'closetime'=>time()]);
                    //退款成功通知
                    $tmplcontent = [];
                    if($product['failtklx']=='1'){
                        $tmplcontent['first'] = '拼团失败退款，¥'.$orderinfo['totalprice'].'已经退回您的付款账户，请留意查收。';
                    }else{
                        $tmplcontent['first'] = '拼团失败退款，¥'.$orderinfo['totalprice'].'已经退回您的余额账户，请留意查收。';
                    }
                    $tmplcontent['remark'] = '请点击查看详情~';
                    $tmplcontent['orderProductPrice'] = (string) $orderinfo['totalprice'];
                    $tmplcontent['orderProductName'] = $orderinfo['title'];
                    $tmplcontent['orderName'] = $orderinfo['ordernum'];
                    $tmplcontentNew = [];
                    $tmplcontentNew['character_string1'] = $orderinfo['ordernum'];//订单编号
                    $tmplcontentNew['thing2'] = $orderinfo['title'];//商品名称
                    $tmplcontentNew['amount3'] = $orderinfo['totalprice'];//退款金额
                    \app\common\Wechat::sendtmpl($orderinfo['aid'],$orderinfo['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('activity/luckycollage/orderlist',$orderinfo['aid']),$tmplcontentNew);
                    //订阅消息
                    $tmplcontent = [];
                    $tmplcontent['amount6'] = $orderinfo['totalprice'];
                    $tmplcontent['thing3'] = $orderinfo['title'];
                    $tmplcontent['character_string2'] = $orderinfo['ordernum'];
                    
                    $tmplcontentnew = [];
                    $tmplcontentnew['amount3'] = $orderinfo['totalprice'];
                    $tmplcontentnew['thing6'] = $orderinfo['title'];
                    $tmplcontentnew['character_string4'] = $orderinfo['ordernum'];
                    \app\common\Wechat::sendwxtmpl($orderinfo['aid'],$orderinfo['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

                    //短信通知
                    $member = Db::name('member')->where('id',$orderinfo['mid'])->find();
                    if($member['tel']){
                        $tel = $member['tel'];
                    }else{
                        $tel = $order['tel'];
                    }
                    $rs = \app\common\Sms::send($orderinfo['aid'],$tel,'tmpl_tuisuccess',['ordernum'=>$orderinfo['ordernum'],'money'=>$orderinfo['totalprice']]);
                    \app\common\Order::order_close_done($orderinfo['aid'],$orderinfo['id'],'lucky_collage');
				}
			}
		}
		
		if(getcustom('yueke')){
			$orderlist = Db::name('yueke_order')->where('status',0)->select()->toArray();
			//批量取各aid的自动关闭分钟数，避免循环内查库
			$autocloseArr = $orderlist ? Db::name('yueke_set')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->column('autoclose','aid') : [];
			foreach($orderlist as $order){
				if($order['createtime'] + ($autocloseArr[$order['aid']] ?? 0)*60 > time()) continue;
				$aid = $order['aid'];
				$mid = $order['mid'];
				$orderid = intval($order['id']);
				$order = Db::name('yueke_order')->where('id',$orderid)->find();
				if(!$order || $order['status']!=0){
					//return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
				}else{
					//优惠券抵扣的返还
					if($order['coupon_rid'] > 0){
                        \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
					}
					$rs = Db::name('yueke_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
				}
			}
		}
		if(getcustom('huodong_baoming')){
			$orderlist = Db::name('huodong_baoming_order')->where('status',0)->select()->toArray();
			//批量取各aid的自动关闭分钟数，避免循环内查库
			$autocloseArr = $orderlist ? Db::name('huodong_baoming_set')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->column('autoclose','aid') : [];
			foreach($orderlist as $order){
				if($order['createtime'] + ($autocloseArr[$order['aid']] ?? 0)*60 > time()) continue;
				$aid = $order['aid'];
				$mid = $order['mid'];
				$orderid = intval($order['id']);
				$order = Db::name('huodong_baoming_order')->where('id',$orderid)->find();
				if(!$order || $order['status']!=0){
					//return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
				}else{
					//优惠券抵扣的返还
					if($order['coupon_rid'] > 0){
                        \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
					}
					$rs = Db::name('huodong_baoming_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
				}
			}
		}

        if(getcustom('express_wx')){
            //判断是否自动派单
            $peisong_set = \db('peisong_set')->where('express_wx_status',1)->where('express_wx_paidan',1)->select()->toArray();
            if($peisong_set){
                foreach ($peisong_set as $set){
                    $orderlist = Db::name('shop_order')->where('aid',$set['aid'])->where('status',1)->where('freight_type',2)->whereNull('express_type')->limit(50)->select()->toArray();
                    foreach ($orderlist as $item){
                        Db::name('shop_order')->where('id',$item['id'])->update(['express_type'=>'express_wx']);
                        \app\custom\ExpressWx::addOrder('shop_order',$item);
                    }
                }
            }
        }

		if(getcustom('plug_mantouxia')){
			Db::name('form_order')->where('money','>',0)->where('paystatus',0)->where('createtime','<',time() - 3600)->delete();
			Db::name('payorder')->where('type','form')->where('status',0)->where('createtime','<',time() - 3600)->delete();
		}

		$wxpaylog = Db::name('wxpay_log')->whereRaw('fenzhangmoney>0 or fenzhangmoney2>0')->where('isfenzhang',0)->where('createtime','<',time()-60)->select()->toArray();
		if($wxpaylog){
			$dbwxpayset = getSysset('wxpayset');

			foreach($wxpaylog as $v){
				$amount = intval(bcmul($v['fenzhangmoney'],100));
				$amount2 = intval(bcmul($v['fenzhangmoney2'],100));
				$sub_appid = '';
				$sub_mchid = $v['sub_mchid'];
				$appinfo = \app\common\System::appinfo($v['aid'],$v['platform']);
				if(!$sub_mchid) $sub_mchid = $appinfo['wxpay_sub_mchid'];
				if($v['bid'] > 0){
					$bset = getBusinessSysset($v['aid']);
					if($bset['wxfw_status'] == 1){
						$dbwxpayset = [
							'mchname'=>$bset['wxfw_mchname'],
							'appid'=>$bset['wxfw_appid'],
							'mchid'=>$bset['wxfw_mchid'],
							'mchkey'=>$bset['wxfw_mchkey'],
							'apiclient_cert'=>$bset['wxfw_apiclient_cert'],
							'apiclient_key'=>$bset['wxfw_apiclient_key'],
						];
						$receivers = [];
						$addreceivers = [];
						if(getcustom('business_more_account')){
							$wxpays =  json_decode($v['wxpay_submchid_text'],true);	
							foreach($wxpays as $sub){
								if($sub['amount']>0){
									$receivers[] = ['type'=>'MERCHANT_ID','account'=>$sub['submchid'],'amount'=>$sub['amount'],'description'=>$sub_mchid.'分账'];
									$addreceivers[] = ['type'=>'MERCHANT_ID','name'=>$sub['subname'],'account'=>$sub['submchid'],'relation_type'=>'SERVICE_PROVIDER'];
								}
							}
						}
						$receivers[] = ['type'=>'MERCHANT_ID','account'=>$dbwxpayset['mchid'],'amount'=>$amount,'description'=>$sub_mchid.'分账'];
						$addreceivers[] = ['type'=>'MERCHANT_ID','name'=>$dbwxpayset['mchname'],'account'=>$dbwxpayset['mchid'],'relation_type'=>'SERVICE_PROVIDER'];
						
					}elseif($bset['wxfw_status'] == 2){
						$receivers = [];
						$addreceivers = [];
						if($amount > 0){
							$receivers[] = ['type'=>'MERCHANT_ID','account'=>$dbwxpayset['mchid'],'amount'=>$amount,'description'=>$sub_mchid.'分账'];
							$addreceivers[] = ['type'=>'MERCHANT_ID','name'=>$dbwxpayset['mchname'],'account'=>$dbwxpayset['mchid'],'relation_type'=>'SERVICE_PROVIDER'];
						}
						if($amount2 > 0){
							$receivers[] = ['type'=>'MERCHANT_ID','account'=>$bset['wxfw2_mchid'],'amount'=>$amount2,'description'=>$sub_mchid.'分账'];
							$addreceivers[] = ['type'=>'MERCHANT_ID','name'=>$bset['wxfw2_mchname'],'account'=>$bset['wxfw2_mchid'],'relation_type'=>'PARTNER'];
						}
					}
				}
                else
                {
					$admin = Db::name('admin')->where('id',$v['aid'])->find();
					if($admin['choucheng_receivertype'] == 0){
						$receivers = [['type'=>'MERCHANT_ID','account'=>$dbwxpayset['mchid'],'amount'=>$amount,'description'=>$sub_mchid.'分账']];
						$addreceivers = [['type'=>'MERCHANT_ID','name'=>$dbwxpayset['mchname'],'account'=>$dbwxpayset['mchid'],'relation_type'=>'SERVICE_PROVIDER']];
					}elseif($admin['choucheng_receivertype'] == 1){
						$receivers = [['type'=>'MERCHANT_ID','account'=>$admin['choucheng_receivertype1_account'],'amount'=>$amount,'description'=>$sub_mchid.'分账']];
						$addreceivers = [['type'=>'MERCHANT_ID','name'=>$admin['choucheng_receivertype1_name'],'account'=>$admin['choucheng_receivertype1_account'],'relation_type'=>'PARTNER']];
					}elseif($admin['choucheng_receivertype'] == 2){
						if($admin['choucheng_receivertype2_openidtype'] == 0){
							if($admin['choucheng_receivertype2_name']){
								$receivers = [['type'=>'PERSONAL_OPENID','name'=>$admin['choucheng_receivertype2_name'],'account'=>$admin['choucheng_receivertype2_account'],'amount'=>$amount,'description'=>$sub_mchid.'分账']];
								$addreceivers = [['type'=>'PERSONAL_OPENID','name'=>$admin['choucheng_receivertype2_name'],'account'=>$admin['choucheng_receivertype2_account'],'relation_type'=>'PARTNER']];
							}else{
								$receivers = [['type'=>'PERSONAL_OPENID','account'=>$admin['choucheng_receivertype2_account'],'amount'=>$amount,'description'=>$sub_mchid.'分账']];
								$addreceivers = [['type'=>'PERSONAL_OPENID','account'=>$admin['choucheng_receivertype2_account'],'relation_type'=>'PARTNER']];
							}
						}else{
							$sub_appid = $appinfo['appid'];
							if($v['platform'] == 'wx'){
								$account = $admin['choucheng_receivertype2_accountwx'];
							}else{
								$account = $admin['choucheng_receivertype2_account'];
							}
							if($admin['choucheng_receivertype2_name']){
								$receivers = [['type'=>'PERSONAL_SUB_OPENID','name'=>$admin['choucheng_receivertype2_name'],'account'=>$account,'amount'=>$amount,'description'=>$sub_mchid.'分账']];
								$addreceivers = [['type'=>'PERSONAL_SUB_OPENID','name'=>$admin['choucheng_receivertype2_name'],'account'=>$account,'relation_type'=>'PARTNER']];
							}else{
								$receivers = [['type'=>'PERSONAL_SUB_OPENID','account'=>$account,'amount'=>$amount,'description'=>$sub_mchid.'分账']];
								$addreceivers = [['type'=>'PERSONAL_SUB_OPENID','account'=>$account,'relation_type'=>'PARTNER']];
							}
						}
					}
				}
                $multi=false;
                if(getcustom('commission_fenzhang_wxpay')) {
                    //权限
                    $admin_user = db('admin_user')->where('aid',$v['aid'])->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                    $authfzwxpay = true;
                    if($admin_user['auth_type'] != 1){
                        if($admin_user['groupid']){
                            $admin_user['auth_data'] = Db::name('admin_user_group')->where('id',$admin_user['groupid'])->value('auth_data');
                        }
                        $admin_auth = json_decode($admin_user['auth_data'],true);
                        if(!in_array('CommissionFenzhangWxpay,CommissionFenzhangWxpay',$admin_auth)){
                            $authfzwxpay = false;
                        }
                    }

                    $commission_fenzhang_wxpay = getAdminSet($v['aid'], 'commission_fenzhang_wxpay', true);
                    if($authfzwxpay && $commission_fenzhang_wxpay == 1){
                        $multi = true;
                    }
                }
                // 代付订单无独立订单表(type=daifu,真实订单在父单pid对应的原订单表)
                // 分账仍按代付交易流水(wxpay_log)执行,但"是否已确认收货"的判定需查父单原订单,避免查不存在的 daifu_order 表
                $chk_tablename = $v['tablename'];
                $chk_ordernum  = $v['ordernum'];
                if($v['tablename'] == 'daifu'){
                    $trade_no  = explode('D', $v['ordernum']);
                    $daifu_po  = Db::name('payorder')->where('aid',$v['aid'])->where('type','daifu')->where('ordernum',$trade_no[0])->find();
                    $parent_po = ($daifu_po && !empty($daifu_po['pid'])) ? Db::name('payorder')->where('id',$daifu_po['pid'])->find() : [];
                    if(!$parent_po){
                        Db::name('wxpay_log')->where('id',$v['id'])->update(['isfenzhang'=>2,'fz_errmsg'=>'代付父单不存在']);
                        continue;
                    }
                    $chk_tablename = $parent_po['type']; // payorder 表无 tablename 字段,业务类型用 type 表示,订单表名=type.'_order'
                    $chk_ordernum  = $parent_po['ordernum'];
                }
                // 防御:订单表名为空则不查表,避免 1146 ddwx__order(父单 type 异常/脏数据时)
                if(empty($chk_tablename)){
                    Db::name('wxpay_log')->where('id',$v['id'])->update(['isfenzhang'=>2,'fz_errmsg'=>'订单表名缺失,跳过分账']);
                    continue;
                }
                //新增判断,没确认收货 不进行分账
                $order =  Db::name($chk_tablename.'_order')->where('aid',$v['aid'])->where('ordernum',$chk_ordernum)->field('id,status')->find();
                if(!$order){
                    Db::name('wxpay_log')->where('id',$v['id'])->update(['isfenzhang'=>2,'fz_errmsg'=>'订单不存在']);
                    continue;
                }
                //课程/酒店订单状态枚举与通用订单不同，对齐佣金分账(Order::wxfz_jiesuanCommission)的映射，避免抽成分账卡在待分账
                $chkstatus = $order['status'];
                if($chk_tablename == 'kecheng' && $chkstatus == 1) $chkstatus = 3; //课程已支付即为完成
                if($chk_tablename == 'hotel'   && $chkstatus == 1) $chkstatus = 0; //酒店已支付未确认
                if($chk_tablename == 'hotel'   && $chkstatus == 4) $chkstatus = 3; //酒店已离店
                if($chk_tablename=='maidan') {
                    if($chkstatus !=1)continue;
                }else{
                    if($chkstatus < 3)continue; 
                }
                
				$rs = $this->profitsharing($v,$receivers,$addreceivers,$sub_mchid,$dbwxpayset,$v['transaction_id'],$sub_appid,0,$multi);
				if($rs['status'] == 0){
                    \think\facade\Log::write(__FILE__.__LINE__);
                    \think\facade\Log::write('wxpay_log profitsharing');
					\think\facade\Log::write($rs);
					Db::name('wxpay_log')->where('id',$v['id'])->update(['isfenzhang'=>2,'fz_errmsg'=>$rs['msg']]);
				}else{
					Db::name('wxpay_log')->where('id',$v['id'])->update(['isfenzhang'=>1,'fz_errmsg'=>$rs['msg'],'fz_ordernum'=>$rs['ordernum']]);
				}
			}
		}

		if(getcustom('member_levelup_auth')){
			$orderlist = Db::name('member_salelevel_order')->where('status',0)->select()->toArray();
			foreach($orderlist as $order){
				if($order['createtime'] + 30*60 > time()) continue;
				$aid = $order['aid'];
				$mid = $order['mid'];
				$orderid = intval($order['id']);
				$order = Db::name('member_salelevel_order')->where('id',$orderid)->find();
				if(!$order || $order['status']!=0){
					//return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
				}else{
					$rs = Db::name('member_salelevel_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>-1,'closetime'=>time()]);
				}
			}
		}


		if(getcustom('restaurant')){
			\app\custom\Restaurant::auto_perminute();
		}

        if(getcustom('image_search')){
            $this->product_img_baidu_sync();
        }
        if(getcustom('choujiang_time')){
            $this->run_dscj();
        }
        if(getcustom('invite_free')){
        	//结束已完成的免单未发放的订单
        	\app\custom\InviteFree::deal_finishfree();
		}
        //计次优惠券过期结算
        if(getcustom('coupon_times_expire')){
            \app\model\Counpon::couponExpire();
        }

		if(getcustom('extend_tour')){
			//导游相册订单
			$admin = Db::name('admin')
	            ->where('status',1)
	            ->field('id')
	            ->select()
	            ->toArray();
	        if($admin){
	            foreach($admin as $v){
					$tour_custom  = new \app\custom\TourCustom();
		        	$deal_tpl = $tour_custom->get_updated_order($v['id']);
		        }
		        unset($v);
	        }
		}

		if(getcustom('extend_yuyue_car')){
			//预约洗车订单
//	        \app\custom\YuyueCustom::deal_order();
            \app\custom\YuyueCustom::dispatch_order();
		}

        if(getcustom('score_to_money_auto')){
            //积分每日自动转入余额,每天0点1分执行
            if(date('G')=='0'){
                $this->scoreToMoney();
            }
        }

		$this->sxpayquery();

		$this->fifaauto();
		if(getcustom('lot_cerberuse')){
            $this->cerberuseExpire();
        }

        //再次同步小程序发货
        \app\common\Order::retryUploadShipping();

        if(getcustom('product_handwork')){
        	//手工活
            \app\custom\HandWork::sendmoney();
        }

        //统计计算累计积分
        $this->count_totalscore();

        if(getcustom('douyin_groupbuy')){
        	//抖音券关闭
            \app\custom\DouyinGroupbuyCustom::autoclose();
        }

        //ERP旺店物流：每5分钟调用查询物流同步接口获取待物流同步数据，每次取数据100条，获取后将数据同步至商城平台，处理完成后调用物流同步回写接口将处理状态（成功 or 失败）回写旺店通ERP
        if(getcustom('erp_wangdiantong')){
            $checkTime = cache('wdt_logistics_check_time');
            if(!$checkTime || $checkTime<time()-5*60){
                $adminlist = Db::name('admin')->where('wdt_status',1)->field('id,wdt_status')->select()->toArray();
                foreach ($adminlist as $k=>$v){
                    $c = new \app\custom\Wdt($v['id'],0);
                    $c->logisticsQuery();
                }
                cache('wdt_logistics_check_time',time());
            }
        }
        if(getcustom('product_pickup_device')){
            $this->pickupDeviceAddstockRemind();
        }

        //积分转赠 未支付自动取消
        if(getcustom('score_transfer_sxf')){
            $this->closeScoreTransferSxfOrder();
        }

        if(getcustom('yuyue_before_starting')){
            //预约开始前通知
            self::sendnotice_time();
        }
        if(getcustom('yuyue_datetype1_autoendorder')){
            //时间段自动完成
            self::datetype1_autoendorder();
        }
		//酒店未支付自动取消
		if(getcustom('hotel')){
			$this->closeHotelorder();
		}

        //鱼塘 到达时间
        if(getcustom('extend_fish_pond')){
            $this->fishpond();
        }

        //约课订单 核销超过24小时的未完成的订单
        if(getcustom('yueke_extend')){
            $this->hexiaoyuekeorder();
        }

        if(getcustom('supply_zhenxin')){
        	//甄新汇选计划任务
            \app\custom\SupplyZhenxinCustom::autotask();
        }
        if(getcustom('supply_yongsheng')){
            //永盛计划任务
            \app\custom\SupplyYongsheng::autotask();
        }
        if(getcustom('car_hailing')){
            $orderlist = Db::name('car_hailing_order')->where('status',0)->select()->toArray();
            //批量取各aid的自动关闭分钟数，避免循环内查库
            $autocloseArr = $orderlist ? Db::name('car_hailing_set')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->column('autoclose','aid') : [];
            foreach($orderlist as $order){
                if($order['createtime'] + ($autocloseArr[$order['aid']] ?? 0)*60 > time()) continue;
                $aid = $order['aid'];
                $mid = $order['mid'];
                $orderid = intval($order['id']);
                $order = Db::name('car_hailing_order')->where('id',$orderid)->find();
                if(!$order || $order['status']!=0){
                    //return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
                }else{
                    //优惠券抵扣的返还
                    if($order['coupon_rid'] > 0){
                        \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
                    }
                    $rs = Db::name('car_hailing_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
                }
            }
        }
        if(getcustom('extend_invite_redpacket')){
        	//邀请分红包
            \app\custom\InviteRedpacketCustom::endRedpacketLog();
        }
        if(getcustom('alipay_fenzhang')){
            \app\common\Alipay::DoFenzhang();
        }


        if(getcustom('wx_channels_sharer_apply')){
        	//分享员绑定查询定时任务
            \app\common\WxChannels::deal_applybind();
        }
        

        if(getcustom('shop_giveorder')){
        	//处理赠送订单
        	$this->dealgiveorder();
        }
        if(getcustom('member_forzengxcommission')){
            //处理佣金解冻
            $this->dealforzengxcommission();
        }

        if(getcustom('yx_invite_cashback_commission_day')){
            //推三返一佣金每天发放
            $this->inviteCashbackCommissionDay();
        }

        if(getcustom('product_chinaums_subsidy')){
            //国补回退资格
            $this->backQualification();
        }

        if(getcustom('extend_hanglvfeike')){
            //航空旅客机票定时任务
            \app\custom\Hanglvfeike::autotask();
        }
		if(getcustom('meituan_xinyoujie')){
			//美团订单
			$this->meituanOrder();
		}
        if(getcustom('extend_zhiyoubao_theater')){
            //票务剧院定时任务
            \app\custom\Zhiyoubao::autotask();
        }
        if(getcustom('yx_money_send_hongbao')){
            $this->moneySendHongbaoExpire();
        }
        if(getcustom('luntan_pay_top')){
            $this->luntanTopExpire();
        }
        if(getcustom('wx_express_intracity')){
            //$this->autoWxtcOrder();
        }
        if(getcustom('lot_device')){
            \app\custom\LotDevice::lotDeviceOrderExpired();
            $tablename = ['maidan','shop'];
            if(getcustom('lot_device')){
                $tablename[] = 'lot_device';
            }
            //确认交易，延迟户转基本户
            $trade_loglist = Db::name('huifu_log')->whereNotNull('fenzhangdata')->where('isfenzhang',1)
                ->where('pay_status',1)->where('tablename','in',$tablename)->where('is_comfirm_trade',0)->select()->toArray();
            if($trade_loglist){
                foreach($trade_loglist as $log){
                    //同一笔当天最多重试3次（失败不标记完成，资金仍留在延迟结算账户，次日继续重试）
                    if(intval(cache('huifu_confirm_fail_'.$log['aid'].'_'.$log['id'])) >= 3) continue;
                    $aid = $log['aid'];
                    $bid = $log['bid'];
                    $mid = $log['mid'];
                    $appinfo = \app\common\System::appinfo($aid,$log['platform']);
                    if($bid > 0){
                        $business = Db::name('business')->where('aid', $aid)->where('id', $bid)->field('huifu_id,huifu_business_status')->find();
                        if ($business['huifu_business_status'] == 1) {
                            $appinfo['huifu_id'] = $business['huifu_id'];//商户号

                            $huifuset = getSysset('huifuset','',1);
                            $huifuset = ['value' => $huifuset];
                            if (getcustom('pay_huifu_fenzhang_backstage')) {
                                //后台独立设置服务商
                                $huifuset_backstage = getAdminSet($aid, 'huifuset');
                                if ($huifuset_backstage) {
                                    $huifuset = ['value' => $huifuset_backstage];
                                }
                            }
                            if ($huifuset) {
                                $huifu_appinfo = json_decode($huifuset['value'], true);
                                $appinfo['huifu_sys_id'] = $huifu_appinfo['huifu_sys_id'];//渠道商的huifu_id
                                $appinfo['huifu_id'] = $business['huifu_id'];//商户的huifu_id
                                $appinfo['huifu_product_id'] = $huifu_appinfo['huifu_product_id'];
                                $appinfo['huifu_merch_private_key'] = $huifu_appinfo['huifu_merch_private_key'];
                                $appinfo['huifu_public_key'] = $huifu_appinfo['huifu_public_key'];
                            }
                        }
                    }
                    $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,$mid,'交易确认',$log['ordernum']);
                    $log['fenzhangdata'] ='';
                    $log['fz_remark'] ='交易确认';
                    $confirm_res = $huifu -> comfirmTrade($log);
                    if(!isset($confirm_res['status']) || $confirm_res['status'] != 1){
                        //交易确认（延迟户转基本户）失败：记录日志并重试，避免资金一直留在延迟结算账户；失败不标记完成，下一轮继续重试
                        $failkey = 'huifu_confirm_fail_'.$log['aid'].'_'.$log['id'];
                        $failnum = intval(cache($failkey)) + 1;
                        cache($failkey,$failnum,86400);
                        writeLog('交易确认失败:'.$log['ordernum'].' '.($confirm_res['msg'] ?? ''),'huifu');
                        continue;
                    }
                    Db::name('huifu_log')->where('aid',$log['aid'])->where('id',$log['id'])->update(['is_comfirm_trade' => 1]);
                    //延迟交易确认成功，资金已从延迟结算账户解冻，回写资金解冻状态
                    $this->setFundUnfreeze($log);
                }
            }
        }
        if(getcustom('pay_huifu_business_withdraw_money_autotransfer')){
            $this->business_money_autotransfer_huifu();
        }

        if(getcustom('extend_tencent_qian')){
            //定时同步腾讯电子签
            \app\custom\TencentQian::autotask();
        }
        if(getcustom('supply_qidingdong')){
            //定时2点执行 商品数据同步
            $nowhourtime = (int)date("H",time());
            $n_time = strtotime(date("Y-m-d",time()));
            if($nowhourtime == 2){
                $can = true;
                //确保每天
                $supply_qidingdong_time = cache('supply_qidingdong_time');
                if(!$supply_qidingdong_time){
                    cache('supply_qidingdong_time',$n_time);
                }else{
                    if($supply_qidingdong_time == $n_time){
                        $can = false;
                    }else{
                        cache('supply_qidingdong_time',$n_time);
                    }
                }
                if($can){
                    \app\custom\SupplyQidingdong::uptongbu();
                }
            }

            $supply_qidingdong_time2 = cache('supply_qidingdong_time');
            if($supply_qidingdong_time2 && $supply_qidingdong_time2 == $n_time){
                $supply_qidingdong_time3 = cache('supply_qidingdong_time3');
                if(!$supply_qidingdong_time3 || ($supply_qidingdong_time3 && $supply_qidingdong_time3 <= time() - 60)){
                    cache('supply_qidingdong_time3',time());
                    \app\custom\SupplyQidingdong::uptongbu();
                }
            }
        }

        //快照操作 压缩图片及删除快照
        $this->snapshot();

        if(getcustom('yuefeng_water')){
            //检测设备是否离线
            self::checkYuefengWaterDevice();
        }

        //小程序音视频安全检测超过24小事未处理，状态改为不通过
        $this->checkMemberWximage();

        //更新商户过期状态
        $bids = Db::name('business')->where('endtime>0 and endtime<'.time())->where('status',1)->column('id');
        if($bids){
            Db::name('business')->where('id','in',$bids)->update(['status'=>-1]);
            Db::name('shop_product')->where('bid','in',$bids)->update(['status'=>0]);
        }
        if(getcustom('seckill_custom_time')){
            //检测秒杀浏览记录,3分钟未操作的自动标记浏览时间
            self::seckill_view_log();
        }
        if(getcustom('business_level')){
            self::auto_check_business_order_shutdown();
        }

        //快递鸟订单接单超时处理
        $this->kdniaoExpressOrder();

        //AI照相馆：生成订单巡检（补偿触发+超时判失败+失败自动退款）
        if(getcustom('photo_module')){
            $this->photoOrderAutoCheck();
        }

	}

    /**
     * AI照相馆订单巡检（每分钟）：
     * 1) 待支付(status=0)已支付未确认（前端回跳丢失）→ 推进并触发
     * 2) 已支付待生成(status=1)超时未派发 → 补偿触发（限 retry_count<3）
     * 3) 生成中(status=2)超过 600s → 判定失败（execute 长超时/进程崩溃兜底）
     */
    private function photoOrderAutoCheck(){
        $time = time();
        // 1) 待支付确认（payorder 已支付但 photo_order 未推进：前端支付回跳丢失场景）
        $pendings = Db::name('photo_order')->where('status',0)->where('payorderid','>',0)->where('createtime','>',$time-86400)->limit(50)->select()->toArray();
        foreach($pendings as $order){
            $payorder = Db::name('payorder')->where('aid',$order['aid'])->where('id',$order['payorderid'])->find();
            if($payorder && $payorder['status'] == 1){
                \app\controller\ApiPhoto::markPaidAndTrigger($order['id']);
            }
        }
        // 2) 已支付待生成超时补偿触发（异步触发丢失）
        $stales = Db::name('photo_order')->where('status',1)->where('trigger_time','>',0)->where('trigger_time','<',$time-120)->where('retry_count','<',3)->limit(20)->select()->toArray();
        foreach($stales as $order){
            \photo\NodeToolClient::asyncTrigger($order['aid'],$order['id']);
            Db::name('photo_order')->where('id',$order['id'])->inc('retry_count')->update();
        }
        // 4) 券锁定超时释放（2026-12-07）：下单即锁券，30 分钟未支付则退券并恢复原价，防券被永久占用
        $staleCoupons = Db::name('photo_order')->where('status',0)->where('coupon_record_id','>',0)
            ->where('createtime','<',$time-1800)->limit(20)->select()->toArray();
        foreach($staleCoupons as $order){
            if(intval($order['payorderid']) > 0){
                $po = Db::name('payorder')->where('aid',$order['aid'])->where('id',$order['payorderid'])->find();
                if($po && intval($po['status']) === 1) continue; // 已支付，交给步骤1推进
            }
            Db::startTrans();
            try{
                $back = floatval($order['coupon_money']);
                $restore = round(floatval($order['price']) + $back, 2);
                Db::name('photo_order')->where('id',$order['id'])->where('status',0)->update([
                    'price'=>$restore,'coupon_record_id'=>0,'coupon_money'=>0,
                ]);
                Db::name('photo_coupon_record')->where('id',intval($order['coupon_record_id']))
                    ->where('status',1)->where('orderid',intval($order['id']))
                    ->update(['status'=>0,'orderid'=>0,'usetime'=>0]);
                if(intval($order['payorderid']) > 0){
                    Db::name('payorder')->where('id',intval($order['payorderid']))->where('status',0)
                        ->update(['money'=>$restore]);
                }
                Db::commit();
                \think\facade\Log::write('[photo] 券锁超时释放 order='.$order['id'].' coupon_record='.$order['coupon_record_id'],'photo');
            }catch(\Throwable $e){
                Db::rollback();
            }
        }
        // 3) 生成中判超时失败（execute 进程崩溃/引擎长超时兜底），退款走 Webhook 同款逻辑
        //    超时阈值按媒体类型区分：图片 600s / 视频 1800s（视频管线耗时长）
        $photoTimeout = Db::name('photo_order')->where('status',2)->where('media_type','photo')->where('trigger_time','<',$time-600)->limit(10)->select()->toArray();
        $videoTimeout = Db::name('photo_order')->where('status',2)->where('media_type','video')->where('trigger_time','<',$time-1800)->limit(10)->select()->toArray();
        $runnings = array_merge($photoTimeout,$videoTimeout);
        foreach($runnings as $order){
            $timeoutDesc = $order['media_type'] == 'video' ? '生成超时(>1800s)' : '生成超时(>600s)';
            Db::name('photo_order')->where('id',$order['id'])->where('status',2)->update([
                'status'=>4,'error_msg'=>$timeoutDesc,'finish_time'=>$time,
            ]);
            \think\facade\Log::write('[photo] 订单生成超时判失败 id='.$order['id'].' type='.$order['media_type'],'photo');
            // 自动退款（免费单关账/微信支付单渠道退款）
            if($order['refund_status'] == 0){
                $price = floatval($order['price']);
                if($price <= 0){
                    if(!\app\controller\ApiPhoto::completePhotoRefund($order['id'])){
                        Db::name('photo_order')->where('id',$order['id'])->update(['refund_status'=>2]);
                    }
                    continue;
                }
                if($order['payorderid'] > 0){
                    $payorder = Db::name('payorder')->where('aid',$order['aid'])->where('id',$order['payorderid'])->find();
                    if($payorder && $payorder['status'] == 1){
                        $rs = \app\common\Wxpay::refund($order['aid'],$payorder['platform'],$payorder['ordernum'],$payorder['money'],$order['price'],'AI照片生成超时自动退款',$order['bid'],$payorder);
                        if(is_array($rs) && $rs['status'] == 1){
                            if(!\app\controller\ApiPhoto::completePhotoRefund($order['id'])){
                                Db::name('photo_order')->where('id',$order['id'])->update(['refund_status'=>2]);
                            }
                        }else{
                            Db::name('photo_order')->where('id',$order['id'])->update(['refund_status'=>2,'error_msg'=>'退款失败:'.mb_substr(is_array($rs)?(string)$rs['msg']:'unknown',0,300)]);
                            \think\facade\Log::write('[photo] 超时退款失败 id='.$order['id'].' rs='.json_encode($rs,JSON_UNESCAPED_UNICODE),'photo');
                        }
                    }
                }
            }
        }
    }

    //快照操作 压缩图片及删除快照
    private function snapshot(){
        $admins = Db::name('admin')->alias('admin')
            ->join('shop_order_goods_snapshot snapshot','snapshot.aid = admin.id')
            ->where('admin.id','>',0)->group('admin.id')->field('admin.id')->select()->toArray();
        if($admins){
            foreach($admins as $admin){
                $aid = $admin['id'];

                //压缩快照图片
                $snapshots = Db::name('shop_order_goods_snapshot')->where('aid',$aid)->where('compress_image_status',0)->select()->toArray();
                if($snapshots){
                    foreach($snapshots as $sv){
                        $product = !empty($sv['productdata'])?json_decode($sv['productdata'],true):'';
                        if(!$product || !empty($sv['compress_image'])){
                            Db::name('shop_order_goods_snapshot')->where('id',$sv['id'])->update(['compress_image_status'=>1]);
                            return;
                        }

                        $updata = [];
                        //压缩商品图片
                        $compress_image = [];
                        if($product['pic'] && !empty($product['pic'])){
                            $compress_image[] = $product['pic'] = $this->compressImage($aid,$product['pic']);
                        }
                        if($product['pics'] && !empty($product['pics'])){
                            $pics = explode(',',$product['pics']);
                            $newpics = [];
                            foreach($pics as $pv){
                                $compress_image[] = $newpics[] = $this->compressImage($aid,$pv);
                            }
                            unset($pv);
                            $product['pics'] = implode(',',$newpics);
                        }

                        //压缩详情图片
                        if($product['detail'] && !empty($product['detail'])){
                            $snapshotDetail =  $this->dealSnapshotDetail($product['detail'],$aid);
                            if($snapshotDetail['compress_image']){
                                if($compress_image){
                                    $compress_image = array_merge($compress_image,$snapshotDetail['compress_image']);
                                }else{
                                    $compress_image = $snapshotDetail['compress_image'];
                                }
                            }
                            
                            $product['detail'] = $snapshotDetail['content'];
                        }
                        $updata['productdata'] = json_encode($product,true);

                        //$updata['rdata'] = $rdata?json_encode($rdata,JSON_UNESCAPED_UNICODE):'';
                        //所有的压缩图片地址，用以后续删除
                        $updata['compress_image'] = $compress_image && !empty($compress_image)?implode(',',$compress_image):'';
                        $updata['compress_image_status'] = 1;//压缩图片 0：未压缩 1：已压缩
                        Db::name('shop_order_goods_snapshot')->where('id',$sv['id'])->update($updata);
                    }
                    unset($sv);
                }

                //删除快照 平台系统设置
                $snapshot_delday = getShopSet($aid,'snapshot_delday');
                $snapshot_delday = $snapshot_delday??0;
                $endtime = time()-$snapshot_delday * 86400;
                //查询平台快照
                $snapshotlist = Db::name('shop_order_goods_snapshot')->where('aid',$aid)->where('bid',0)->where('createtime','<=',$endtime)->select()->toArray();
                foreach($snapshotlist as $snapshot){
                    Db::name('shop_order_goods_snapshot')->where('id',$snapshot['id'])->delete();
                    //删除快照图片
                    if($snapshot['compress_image'] && !$snapshot['compress_image']){
                        foreach($snapshot['compress_image'] as $compress_image){
                            $pos = strrpos($compress_image,'/upload/');
                            if($pos !== false){
                                $unlinkimg = ROOT_PATH . substr($compress_image,$pos+1);
                                @unlink($unlinkimg);
                            }
                        }
                    }
                }
                unset($snapshot);
                //查询商户快照
                $snapshotlist2 = Db::name('shop_order_goods_snapshot')->where('aid',$aid)->where('bid','>',0)->select()->toArray();
                $bsetArr = [];
                foreach($snapshotlist2 as $snapshot2){
                    if(!$bsetArr[$snapshot2['bid']]){
                        $bsetArr[$snapshot2['bid']] = Db::name('business')->where('id',$snapshot2['bid'])->value('snapshot_delday');
                        $endtime = time()-$bsetArr[$snapshot2['bid']] * 86400;
                    }else{
                        $endtime = time()-$bsetArr[$snapshot2['bid']] * 86400;
                    }
                    if($snapshot2['createtime']<=$endtime){
                        Db::name('shop_order_goods_snapshot')->where('id',$snapshot2['id'])->delete();
                        //删除快照图片
                        if($snapshot2['compress_image'] && !$snapshot2['compress_image']){
                            foreach($snapshot2['compress_image'] as $compress_image){
                                $pos = strrpos($compress_image,'/upload/');
                                if($pos !== false){
                                    $unlinkimg = ROOT_PATH . substr($compress_image,$pos+1);
                                    @unlink($unlinkimg);
                                }
                            }
                        }
                    }
                }
                unset($snapshot2);
            }
        }
    }

    //快递鸟订单接单超时处理
    private function kdniaoExpressOrder(){
        $admins = Db::name('admin')->where('status',1)->where('endtime','>=',time())->field('id')->select()->toArray();
        if($admins){
            foreach($admins as $admin){
                $aid = $admin['id'];

                //查询快递鸟超时设置及订单
                $kdniao_express_sets = Db::name('kdniao_express_set')->where('aid',$aid)->where('nojiedan_notice','>',0)->select()->toArray();
                if($kdniao_express_sets){
                    foreach($kdniao_express_sets as $kdniao_express_set){
                        if(empty($kdniao_express_set['nojiedan_notice_times'])) continue;
                        $this->kdniaoExpressOrderCheck($aid,$kdniao_express_set['bid'],$kdniao_express_set);
                    }
                }
            }
        }
    }
    //快递鸟订单接单超时处理
    private function kdniaoExpressOrderCheck($aid,$bid,$kdniao_express_set){
        //超时通知时间段（分钟）
        $nojiedan_notice_times = explode(',',$kdniao_express_set['nojiedan_notice_times']);
        $nowtime = time();
        $time = $nowtime-300;//获取最短间隔时间，固定300秒，5分钟
        $last = count($nojiedan_notice_times) - 1;
        $time2 = $nowtime-($nojiedan_notice_times[$last]*60+60);//获取最长间隔时间 增加1分钟的误差
        //查询快递鸟订单
        $orderlist = Db::name('kdniao_express_order')->where('aid',$aid)->where('bid',$bid)->where('order_status',100)->where('order_method','create')->where('createtime','>',$time2)->where('nojiedan_notice_time','<=',$time)->select()->toArray();
        foreach($orderlist as $order){
            //现在与开始的时间差
            $timecha = $nowtime - $order['createtime'];
            if(getcustom('test')){
                //暂时写入测试日志数据
                Db::name('test')->insert(['content'=>'快递鸟订单接单超时处理2-id:'.$order['id'].'；nowtime'.$nowtime.'；createtime'.$order['createtime'].'；createtime'.date("Y-m-d H:i:s",$order['createtime']).'；timecha'.$timecha]);
            }
            $sendnotice = false;
            foreach($nojiedan_notice_times as $nk=>$nv){
                //时间差在一分钟内发送消息
                $cha = $timecha-$nv*60;
                if(getcustom('test')){
                    //暂时写入测试日志数据
                    Db::name('test')->insert(['content'=>'快递鸟订单接单超时处理3-id:'.$order['id'].'；timecha'.$timecha.'；nv'.$nv.'；cha'.$cha]);
                }
                if($cha<=60 && $cha >=-10){
                    //查询上传发送的时间
                    if($order['nojiedan_notice_time']<=0 || $nk ==0){
                        $sendnotice = true;
                        break;
                    }else{
                        //查询与上次发放时间的间隔，这次的发放时间必须大于等于此间隔时间
                        $beforetime = $nojiedan_notice_times[$nk - 1]*60;
                        $jiangetime = $nv*60 - $beforetime - 60;//间隔时间，增加计划任务1分钟内误差
                        $cha2 = $nowtime - $order['nojiedan_notice_time'];
                        if(getcustom('test')){
                            //暂时写入测试日志数据
                            Db::name('test')->insert(['content'=>'快递鸟订单接单超时处理4-id:'.$order['id'].'；beforetime'.$beforetime.'；nv'.$nv.'；jiangetime'.$jiangetime.'；cha2'.$cha2]);
                        }
                        if($cha2>$jiangetime){
                            $sendnotice = true;
                            break;
                        }
                    }
                }
            }
            unset($nv);

            //发送消息
            if($sendnotice){
                //更新发送时间
                Db::name('kdniao_express_order')->where('id',$order['id'])->update(['nojiedan_notice_time'=>$nowtime]);
                //派单人
                if($kdniao_express_set['nojiedan_notice'] == 1){
                    //查派人人员
                    $member = [];
                    if($order['uid']){
                        $member = $this->kdniaoNoticeAuthQuery(Db::name('member')->alias('m')
                            ->join('admin_user au','au.mid = m.id')
                            ->where('au.id',$order['uid'])->where('au.aid',$aid))->field('m.*')->find();
                    }
                    //存在
                    if($member){
                        //发送通知
                        $this->kdniaoExpressOrderSendNotice($aid,$order,$member);

                    //不存在
                    }else{
                        //所有管理员
                        if($kdniao_express_set['nojiedan_nodispatch_notice'] == 2){
                            $members = $this->kdniaoNoticeAuthQuery(Db::name('member')->alias('m')
                                ->join('admin_user au','au.mid = m.id')->where('au.aid',$aid)->where('au.bid',$bid))->field('m.*')->select()->toArray();
                            foreach($members as $member){
                                //发送通知
                                $this->kdniaoExpressOrderSendNotice($aid,$order,$member);
                            }
                        //指定管理员
                        }else{
                            if(!empty($kdniao_express_set['nojiedan_nodispatch_notice_uids'])){
                                $members = $this->kdniaoNoticeAuthQuery(Db::name('member')->alias('m')
                                    ->join('admin_user au','au.mid = m.id')
                                    ->where('au.id','in',$kdniao_express_set['nojiedan_nodispatch_notice_uids'])->where('au.aid',$aid)->where('au.bid',$bid))->field('m.*')->select()->toArray();
                                foreach($members as $member){
                                    //发送通知
                                    $this->kdniaoExpressOrderSendNotice($aid,$order,$member);
                                }
                            }
                        }
                    }
                }else{
                    //所有管理员
                    if($kdniao_express_set['nojiedan_notice'] == 2){
                        $members = $this->kdniaoNoticeAuthQuery(Db::name('member')->alias('m')
                            ->join('admin_user au','au.mid = m.id')->where('au.aid',$aid)->where('au.bid',$bid))->field('m.*')->select()->toArray();
                        foreach($members as $member){
                            //发送通知
                            $this->kdniaoExpressOrderSendNotice($aid,$order,$member);
                        }
                    //指定管理员
                    }else{
                        if(!empty($kdniao_express_set['nojiedan_notice_uids'])){
                            $members = $this->kdniaoNoticeAuthQuery(Db::name('member')->alias('m')
                                ->join('admin_user au','au.mid = m.id')
                                ->where('au.id','in',$kdniao_express_set['nojiedan_notice_uids'])->where('au.aid',$aid)->where('au.bid',$bid))->field('m.*')->select()->toArray();
                            foreach($members as $member){
                                //发送通知
                                $this->kdniaoExpressOrderSendNotice($aid,$order,$member);
                            }
                        }
                    }
                }

                //打印小票
                if($kdniao_express_set['nojiedan_wifiprint'] == 1){
                    $params = ['headtitle'=>'无人接单通知'];
                    \app\common\Wifiprint::print($aid,$order['ordertype'],$order['orderid'],1,0,$bid,'',-1,$params);
                }
            }
        }
        unset($snapshot);
    }
    //接单超时通知接收人过滤：PC后台「接收通知权限」勾选了 tmpl_jiedantimeout，或 手机端该通知开关已开启，均可接收；
    //notice_auth_data 存的是 JSON 数组字符串，用 like 匹配元素（find_in_set 按逗号切分后元素带方括号，匹配不到）；
    //元素前后加双引号定界，避免命中 tmpl_jiedantimeoutxxx 等同前缀键
    //门店维度沿用系统既有口径（Wechat::sendtmpl）：mdid=0 或走用户组授权(groupid>0)的账号不受门店限制
    private function kdniaoNoticeAuthQuery($query){
        return $query->whereRaw("(au.tmpl_jiedantimeout = 1 or au.notice_auth_data like '%\"tmpl_jiedantimeout\"%')")
            ->whereRaw("(au.mdid = 0 or au.groupid > 0)");
    }
    //快递鸟订单接单超时处理
    private function kdniaoExpressOrderSendNotice($aid,$order,$member){

        $createtime = $order['createtime']?date("Y-m-d H:i",$order['createtime']):'无';
        //公众号
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单号
        $tmplcontentNew['time6']  = $createtime;//派单时间
        $rs = \app\common\Wechat::sendtmpl($aid,$member['id'],'tmpl_jiedantimeout',[],m_url('admin/index/index', $aid),$tmplcontentNew);

        //小程序
        $tmplcontent = [];
        $tmplcontent['character_string1']   = $order['ordernum'];//订单号
        $tmplcontent['time2']    = $createtime;//派单时间
        //小程序订阅消息的 page 只支持本小程序内的页面，admin 后台页面不属于小程序页面，传空以免跳转地址非法导致发送失败
        \app\common\Wechat::sendwxtmpl($aid,$member['id'],'tmpl_jiedantimeout','','',$tmplcontent,true);
        //短信通知
        if(!empty($member['tel'])){
            \app\common\Sms::send($aid,$member['tel'],'tmpl_jiedantimeout',['ordernum'=>$order['ordernum'],'createtime'=>$createtime]);
        }
    }

    //处理商品详情里的图片
    private function dealSnapshotDetail($content,$aid){
        $compress_image = [];
        $contentArr = json_decode(htmlspecialchars_decode($content), true);
        if($contentArr && !empty($contentArr)){
            foreach ($contentArr as $k => $v) {
                if ($v['temp'] == 'richtext') {
                    $richtext = urldecode($v['content']);
                    $snapshotContent = $this->dealSnapshotContent($aid,$richtext);
                    if($snapshotContent['compress_image']){
                        if($compress_image){
                            $compress_image = array_merge($compress_image,$snapshotContent['compress_image']);
                        }else{
                            $compress_image = $snapshotContent['compress_image'];
                        }
                    }
                    $contentArr[$k]['content'] = $snapshotContent['content'];
                }else{
                    if(isset($v['content']) && !empty($v['content'])){
                        $richtext = urldecode($v['content']);
                        $snapshotContent = $this->dealSnapshotContent($aid,$richtext);
                        if($snapshotContent['compress_image']){
                            if($compress_image){
                                $compress_image = array_merge($compress_image,$snapshotContent['compress_image']);
                            }else{
                                $compress_image = $snapshotContent['compress_image'];
                            }
                        }
                        $contentArr[$k]['content'] = $snapshotContent['content'];
                    }else if(isset($v['data']) && !empty($v['data']) && is_array($v['data'])){
                        $newdata = $v['data'];
                        foreach($newdata as &$nv){
                            if(isset($nv['imgurl']) && !empty($nv['imgurl'])){
                                $compress_image[] = $nv['imgurl'] = $this->compressImage($aid,$nv['imgurl']);
                            }
                        }
                        unset($nv);
                        $contentArr[$k]['data'] = $newdata;
                    }
                }
            }
            $content = jsonEncode($contentArr);
            return ['compress_image'=>$compress_image,'content'=>$content];
        }else{
            $snapshotContent = $this->dealSnapshotContent($aid,$content);
            if($snapshotContent['compress_image']){
                if($compress_image){
                    $compress_image = array_merge($compress_image,$snapshotContent['compress_image']);
                }else{
                    $compress_image = $snapshotContent['compress_image'];
                }
            }
            return ['compress_image'=>$compress_image,'content'=>$snapshotContent['content']];
        }
    }

    //处理商品详情里的图片
    private function dealSnapshotContent($aid,$content){
        //处理详情里图片 存本地且压缩
        $content = preg_replace_callback('/(<img.*?src=[\'|\"])([^\"\']*?)([\'|\"].*?[\/]?>)/is', function($matches)use($aid){
            //压缩图片
            $rurl = trim(str_replace('&quot;','',$matches[2]));
            $rurl = $this->compressImage($aid,$rurl);
            return $matches[1].$rurl.$matches[3];
        }, $content);
        $content = preg_replace_callback('/(background(\-image)?\s*:\s*url\([|\"|\']?)([^\"\']*?)([|\"|\']?\))/is', function($matches)use($aid){
            //压缩图片
            $rurl = trim(str_replace('&quot;','',$matches[3]));
            $rurl = $this->compressImage($aid,$rurl);
            return $matches[1].$rurl.$matches[4];
        }, $content);

        //获取压缩图片
        $compress_image = [];
        // 获取所有<img>标签的src属性
        preg_match_all('/<img[^>]+src="([^"]+)"/', $content, $matches);
        foreach ($matches[1] as $image) {
            if(strpos($image,PRE_URL) === 0 && strpos($image,'snapshot') && strpos($image,'_thumb.jpg')){
                $compress_image[] = $image;
            }
        }
        // 获取背景图片URL（这种方法更复杂，通常不推荐）
        preg_match_all('/background-image:\s*url\([\'"]?([^\)\'"]+)/i', $content, $matches);
        foreach ($matches[1] as $background) {
            if(strpos($background,PRE_URL) === 0 && strpos($background,'snapshot') && strpos($background,'_thumb.jpg')){
                $compress_image[] = $background;
            }
        }
        return ['compress_image'=>$compress_image,'content'=>$content];
    }

    //储存在快照目录
    private function compressImage($aid,$picurl){
        //获取图片名称
        $pos = strrpos($picurl,'/');
        if($pos && $pos>0){
            $filename = substr($picurl,$pos+1);
        }else{
            $picurlArr = explode('.',$picurl);
            $ext = end($picurlArr);
            if(!$ext || strlen($ext) > 6) $ext = 'jpg';
            $filename = date('d_His').rand(1000,9999).'.'.$ext;
        }
        //图片存储目录
        $fixed_dir = "upload/{$aid}/snapshot/".date('Ym');
        if(!file_exists($fixed_dir)) mk_dir($fixed_dir);
        //保证正式在本地保存
        $picurl = \app\common\Pic::tolocal($picurl,$aid,false,$fixed_dir,$filename);
        if($picurl && !empty($picurl)){
            //压缩图片
            $image = imagecreatefromstring(request_get($picurl));
            $imagewidth  = imagesx($image);
            $imageheight = imagesy($image);
            if ($imageheight / $imagewidth > 1.92) $imageheight = floor($imagewidth * 1.92);
            $target = imagecreatetruecolor($imagewidth, $imageheight);
            imagecopy($target, $image, 0, 0, 0, 0, $imagewidth, $imageheight);
            imagedestroy($image);

            $pathinfo = pathinfo($picurl);
            $filepath = ROOT_PATH . $fixed_dir.'/'.date('dHis').'_'.$pathinfo['filename'].'_thumb.jpg';
            imagejpeg($target, $filepath, 30);
            imagedestroy($target);

            $picurl = PRE_URL.'/'. $fixed_dir.'/'.date('dHis').'_'.$pathinfo['filename'].'_thumb.jpg';
            $oldfilepath = ROOT_PATH . $fixed_dir.'/'.$filename;
            @unlink($oldfilepath);
        }
        return $picurl;
    }

    private function restoreChallengeStock()
    {
        // 获取所有超过但没下单
        $gameList = Db::name('challenge_buy_game')->where('status', 'in', [-1,1])->where('expired_time','<',time())->select()->toArray();
        foreach ($gameList as $game) {
            // 增加库存
            Db::name('challenge_buy_goods')
                ->where('aid', $game['aid'])
                ->where('cbid', $game['cbid'])
                ->where('ggid', $game['ggid'])
                ->inc('stock')
                ->update();
            // 更改状态
            Db::name('challenge_buy_game')
                ->where('id', $game['id'])
                ->update([
                    'status' => $game['status'] * 4
                ]);
        }
    }

	private function sxpayquery(){
        //支付完成后因积分抵扣不足等退款的不要处理，所以加了个refund_money的叛徒
		$payorderList = Db::name('payorder')->where('issxpay',1)->where('status',0)->where('refund_money','<=',0)->where('createtime','>',time()-10*60)->where('createtime','<',time()-2*60)->select()->toArray();
		foreach($payorderList as $payorder){
			$aid = $payorder['aid'];
			$mid = $payorder['mid'];
			$ordernum = $payorder['ordernum'];
			$rs = \app\custom\Sxpay::tradeQuery($payorder);
//			\think\facade\Log::write([
//                'file'=>__FILE__.__FUNCTION__,
//                $rs
//            ]);
			if($rs['status'] == 1 && ($rs['data']['tranSts'] == 'CLOSED' || $rs['data']['tranSts'] == 'FAIL' || $rs['data']['tranSts'] == 'CANCELED')){
				Db::name('payorder')->where('id',$payorder['id'])->update(['issxpay'=>0]);
			}
			if($rs['status'] == 1 && $rs['data']['tranSts'] == 'SUCCESS'){
				$attach = explode(':',$rs['data']['extend']);
				$aid = intval($attach[0]);
				$tablename = $attach[1];
				$platform = $attach[2];
				if($platform == 'sxpaymp') $platform = 'mp';
				if($platform == 'sxpaywx') $platform = 'wx';
				if($platform == 'sxpayalipay') $platform = 'alipay';
				$transaction_id = $rs['data']['transactionId'];
				$isbusinesspay = 0;
				if($attach[4]){
					$isbusinesspay = 1;
				}
				Db::name('payorder')->where('id',$payorder['id'])->update(['platform'=>$platform,'isbusinesspay'=>$isbusinesspay]);

//                if($payorder['money'] != $total_fee*0.01){
                    //金额不一致 退款
//                    continue;
//                    return ['status'=>2,'msg'=>'支付金额和订单金额不一致','payorder'=>$payorder];
//                }
//                if($payorder['status'] == 2){
                    //支付单取消
//                    continue;
//                    return ['status'=>2,'msg'=>'订单已修改，请重新发起支付','payorder'=>$payorder];
//                }

				if($payorder['score'] > 0){
					$rs = \app\common\Member::addscore($aid,$mid,-$payorder['score'],'支付订单，订单号：'.$ordernum);
					if($rs['status'] == 0){
						$order = $payorder;
						$order['totalprice'] = $order['money'];
						$order['paytypeid'] = 2;
						\app\common\Order::refund($order,$order['money'],'积分扣除失败退款');
						continue;
					}
				}
				$rs = \app\model\Payorder::payorder($payorder['id'],'微信支付',2,$transaction_id);
				if($rs['status']==0) continue;

				$total_fee = intval($payorder['money']*100);

				$set = getAdminSet($aid);
                if(getcustom('business_score_duli_set')){//如果商户单独设置了赠送积分规则
                    $business_duli = Db::name('business')->where('aid',$aid)->where('id',$payorder['bid'])->field('scorein_money,scorein_score,scorecz_money,scorecz_score')->find();
                    if(!is_null($business_duli['scorein_money']) && !is_null($business_duli['scorein_score'])){
                        $set['scorein_money'] = $business_duli['scorein_money'];
                        $set['scorein_score'] = $business_duli['scorein_score'];
                    }
                    if(!is_null($business_duli['scorecz_money']) && !is_null($business_duli['scorecz_score'])){
                        $set['scorecz_money'] = $business_duli['scorecz_money'];
                        $set['scorecz_score'] = $business_duli['scorecz_score'];
                    }
                }
                $iszs = true;
                if(getcustom('score_stacking_give_set') && $set['score_stacking_give_set'] == 2){
                    $iszs = false;
                }
				//消费送积分
				if($tablename != 'recharge' && $set['scorein_money']>0 && $set['scorein_score']>0 && $iszs){
					$givescore = floor($total_fee*0.01 / $set['scorein_money']) * $set['scorein_score'];
					$res = \app\common\Member::addscore($aid,$mid,$givescore,'消费送'.t('积分'));
					if($res && $res['status'] == 1){
						//记录消费赠送积分记录
						\app\common\Member::scoreinlog($aid,0,$mid,$payorder['type'],$payorder['orderid'],$payorder['ordernum'],$givescore,$total_fee);
					}
				}
				if(getcustom('business_moneypay')){ //多商户设置的消费送积分
					if($payorder['bid'] > 0 && $tablename != 'shop'){
						$bset = getBusinessSysset($aid);
						$givescore = floor($total_fee*0.01 / $bset['scorein_money']) * $bset['scorein_score'];
						$res = \app\common\Member::addscore($aid,$mid,$givescore,'消费送'.t('积分'));
						if($res && $res['status'] == 1){
							//记录消费赠送积分记录
							\app\common\Member::scoreinlog($aid,$payorder['bid'],$mid,$payorder['type'],$payorder['orderid'],$payorder['ordernum'],$givescore,$total_fee);
						}
					}
				}
				//充值送积分
				if($tablename == 'recharge' && $set['scorecz_money']>0 && $set['scorecz_score']>0){
					$givescore = floor($total_fee*0.01 / $set['scorecz_money']) * $set['scorecz_score'];
					\app\common\Member::addscore($aid,$mid,$givescore,'充值送'.t('积分'));
				}

				if($rs['status'] == 1){
					//记录
					$data = array();
					$data['aid'] = $aid;
					$data['mid'] = $payorder['mid'];
					$data['openid'] = $rs['data']['uuid'];
					$data['tablename'] = $tablename;
					$data['givescore'] = $givescore;
					$data['ordernum'] = $rs['data']['ordNo'];
					$data['mch_id'] = $rs['data']['mno'];
					$data['transaction_id'] = $rs['data']['transactionId'];
					$data['total_fee'] = $rs['data']['oriTranAmt'];
					$data['createtime'] = time();
					Db::name('wxpay_log')->insert($data);
					\app\common\Member::uplv($aid,$mid);
				}
			}
		}
	}

	//批量统计订单下"未退款且未发货"的商品数（部分发货保护，未发商品退款后不再阻拦自动收货）
	//一次性 whereIn + group 批量取数，避免在自动收货 foreach 内逐单 COUNT 造成 N+1 查询
	private function getUnshippedCountMap($aid,$orderids){
		$map = [];
		$orderids = array_filter(array_unique($orderids));
		if(!$orderids) return $map;
		$rows = Db::name('shop_order_goods')->where('aid',$aid)->whereIn('orderid',$orderids)->whereRaw('num > refund_num')->where('status','<>',2)->field('orderid,count(*) as goodsnum')->group('orderid')->select()->toArray();
		foreach($rows as $row){
			$map[$row['orderid']] = $row['goodsnum'];
		}
		return $map;
	}

	//每小时执行一次
	private function perhour(){
		$time = time();
		//商城自动收货
		$shopsetlist = Db::name('shop_sysset')->select()->toArray();
		foreach($shopsetlist as $sysset){
			$aid = $sysset['aid'];
			if($aid){

                if(getcustom('member_tag')){
                    \app\model\Member::member_tag($aid);
                }

				if(getcustom('plug_yang',$aid)){
					$list = Db::name('shop_order')->where("aid={$aid} and bid=0 and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
				}else{
                    $owhere = [];
                    $owhere[] = ['aid','=',$aid];
                    if(getcustom('product_weight',$aid)){
                        //信用额度付款的，不自动发货
                        $owhere[] = ['paytypeid','<>',38];
                    }
					$list = Db::name('shop_order')->where($owhere)->where("status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
				}
				//批量预取"未发货商品数"，避免在 foreach 内逐单 COUNT（N+1）
				$unshippedMap = $this->getUnshippedCountMap($aid, array_column($list, 'id'));
				foreach($list as $order){
                    $refundOrder = Db::name('shop_refund_order')->where('refund_status','in',[1,4])->where('aid',$aid)->where('orderid',$order['id'])->count();
                    if($refundOrder){
                        continue;
                    }
                    //部分发货 不进行收货
                    if($order['express_isbufen'] ==1 && !empty($unshippedMap[$order['id']])){
                        continue;
                    }
					$rs = \app\common\Order::collect($order,'shop');
					if($rs['status'] == 0) continue;
					Db::name('shop_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
					Db::name('shop_order_goods')->where('orderid',$order['id'])->update(['status'=>3,'endtime'=>time()]);

                    \app\common\Member::uplv($aid,$order['mid']);

                    if(getcustom('member_shougou_parentreward',$aid)){
                        //首购解锁
                        Db::name('member_commission_record')->where('orderid',$order['id'])->where('type','shop')->where('status',0)->where('islock',1)->where('aid',$order['aid'])->where('remark','like','%首购奖励')->update(['islock'=>0]);
                    }

                    if(getcustom('transfer_order_parent_check')) {
                        //确认收货增加有效金额
                        \app\common\Fenxiao::addTotalOrderNum($aid, $order['mid'], $order['id'],3);
                    }

                    //消费赠送佣金提现额度
                    if(getcustom('commission_withdraw_limit')) {
                        $sysset = getAdminSet($aid);
                        $user_info = Db::name('member')->where('aid',$aid)->where('id',$order['mid'])->field('shop_commission_withdraw_limit,commission_withdraw_limit_infinite')->find();
                        if($sysset['commission_withdraw_limit_set'] == 1){
                            //商城消费赠送佣金提现额度
                            $consume_withdraw_limit_arr = json_decode($sysset['shop_consume_commission_withdraw_limit'],true);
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
                            if($user_info['commission_withdraw_limit_infinite'] == 0 && $sysset['shop_consume_money_give_infinite'] > 0){
                                //统计确认收货的订单金额
                                $collectOrdrMoney = Db::name('shop_order')->where('aid',$aid)->where('mid',$order['mid'])->where('status',3)->sum('totalprice');
                                if($collectOrdrMoney >= $sysset['shop_consume_money_give_infinite']){
                                    //增加佣金提现额度-无限制
                                    Db::name('member')->where('aid', $aid)->where('id', $order['mid'])->update(['commission_withdraw_limit_infinite' =>1]);
                                }
                            }
                        }
                    }
				}

				if(getcustom('plug_yang',$aid)){
					$list = Db::name('shop_order')->where("aid={$aid} and bid>0 and status=2 and ".time().">`send_time` + 3600*(select autocollecthour from ddwx_business where id=ddwx_shop_order.bid)")->select()->toArray();
					//批量预取"未发货商品数"，避免在 foreach 内逐单 COUNT（N+1）
					$unshippedMap = $this->getUnshippedCountMap($aid, array_column($list, 'id'));
					foreach($list as $order){
						$refundOrder = Db::name('shop_refund_order')->where('refund_status','in',[1,4])->where('aid',$aid)->where('orderid',$order['id'])->count();
						if($refundOrder){
							continue;
						}
						//部分发货 不进行收货
						if($order['express_isbufen'] ==1 && !empty($unshippedMap[$order['id']])){
							continue;
						}
						$rs = \app\common\Order::collect($order,'shop');
						if($rs['status'] == 0) continue;
						Db::name('shop_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
						Db::name('shop_order_goods')->where('orderid',$order['id'])->update(['status'=>3,'endtime'=>time()]);
						\app\common\Member::uplv($aid,$order['mid']);
					}
				}
			}
		}
		//秒杀自动收货
        $seckillsetlist = Db::name('seckill_sysset')->select()->toArray();
        foreach($seckillsetlist as $sysset){
            $aid = $sysset['aid'];
            if($aid){
                $list = Db::name('seckill_order')->where("aid={$aid} and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
                foreach($list as $order){
                    $rs = \app\common\Order::collect($order,'seckill');
                    if($rs['status'] == 0) continue;
                    Db::name('seckill_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
                }
            }
        }
		//拼团自动收货
		$collagesetlist = Db::name('collage_sysset')->select()->toArray();
		foreach($collagesetlist as $sysset){
			$aid = $sysset['aid'];
			if($aid){
				$list = Db::name('collage_order')->where("aid={$aid} and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
				foreach($list as $order){
					$rs = \app\common\Order::collect($order,'collage');
					if($rs['status'] == 0) continue;
					Db::name('collage_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
				}
			}
		}
		//团购自动收货
        $tuangousetlist = Db::name('tuangou_sysset')->select()->toArray();
        foreach($tuangousetlist as $sysset){
            $aid = $sysset['aid'];
            if($aid){
                $list = Db::name('tuangou_order')->where("aid={$aid} and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
                foreach($list as $order){
                    $rs = \app\common\Order::collect($order,'tuangou');
                    if($rs['status'] == 0) continue;
                    Db::name('tuangou_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
                }
            }
        }
		//幸运拼团自动收货
		$collagesetlist = Db::name('lucky_collage_sysset')->select()->toArray();
		foreach($collagesetlist as $sysset){
			$aid = $sysset['aid'];
			if($aid){
				$list = Db::name('lucky_collage_order')->where("aid={$aid} and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
				foreach($list as $order){
					$rs = \app\common\Order::collect($order,'lucky_collage');
					if($rs['status'] == 0) continue;
					Db::name('lucky_collage_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
				}
			}
		}

		//砍价自动收货
		$kanjiasetlist = Db::name('kanjia_sysset')->select()->toArray();
		foreach($kanjiasetlist as $sysset){
			$aid = $sysset['aid'];
			if($aid){
				$list = Db::name('kanjia_order')->where("aid={$aid} and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
				foreach($list as $order){
					$orderid = $order['id'];
					$mid = $order['mid'];
					$rs = \app\common\Order::collect($order,'kanjia');
					if($rs['status'] == 0) continue;
					Db::name('kanjia_order')->where('aid',$aid)->where('mid',$mid)->where('id',$orderid)->update(['status'=>3,'collect_time'=>time()]);
				}
			}
		}
		//积分商城自动收货
		$scoreshopsetlist = Db::name('scoreshop_sysset')->select()->toArray();
		foreach($scoreshopsetlist as $sysset){
			$aid = $sysset['aid'];
			if($aid){
				$list = Db::name('scoreshop_order')->where("aid={$aid} and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
				foreach($list as $order){
                    $rs = \app\common\Order::collect($order,'scoreshop');
                    if($rs['status'] == 0) continue;
					Db::name('scoreshop_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
                    Db::name('scoreshop_order_goods')->where('orderid',$order['id'])->update(['status'=>3,'endtime'=>time()]);
				}
			}
		}

		//周期购自动收货（每期配送后按自动收货天数自动确认该期，所有期全部完成后订单自动完成）
		$cyclesetlist = Db::name('cycle_sysset')->select()->toArray();
		foreach($cyclesetlist as $sysset){
			$aid = $sysset['aid'];
			if(!$aid) continue;
			$list = Db::name('cycle_order_stage')->where("aid={$aid} and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
			if(!$list) continue;
			$orderids = array_unique(array_column($list,'orderid'));
			//各父订单当前未完成的期数
			$leftNum = [];
			$numList = Db::name('cycle_order_stage')->whereIn('orderid',$orderids)->where('status','in','0,1,2')->field('orderid,count(*) as num')->group('orderid')->select()->toArray();
			foreach($numList as $num){
				$leftNum[$num['orderid']] = $num['num'];
			}
			$orderMap = array_column(Db::name('cycle_order')->whereIn('id',$orderids)->select()->toArray(),null,'id');
			$stageids = [];
			foreach($list as $stage){
				$orderid = $stage['orderid'];
				$leftNum[$orderid] = $leftNum[$orderid] - 1;
				//所有期都配送完成后，订单才自动确认收货
				if($leftNum[$orderid] == 0){
					$cycle_order = $orderMap[$orderid] ?? null;
					if(!$cycle_order) continue;
					//已完成的、退款中的订单不自动收货
					if($cycle_order['status'] == 3 || $cycle_order['refund_status'] == 1) continue;
					$rs = \app\common\Order::collect($cycle_order,'cycle');
					if($rs['status'] == 0) continue;
					Db::name('cycle_order')->where('id',$orderid)->update(['status'=>3,'collect_time'=>time()]);
					\app\common\Member::uplv($aid,$cycle_order['mid']);
				}
				$stageids[] = $stage['id'];
			}
			if($stageids) Db::name('cycle_order_stage')->whereIn('id',$stageids)->update(['status'=>3,'collect_time'=>time()]);
		}

		//金币商城自动收货
		if(getcustom('gold_bean_shop')){
			$gbssetlist = Db::name('gold_bean_shop_sysset')->select()->toArray();
			foreach($gbssetlist as $sysset){
				$aid = $sysset['aid'];
				if(!$aid) continue;
				$list = Db::name('gold_bean_shop_order')->where("aid={$aid} and status=2 and ".time().">`send_time` + 86400*".intval($sysset['autoshdays']))->select()->toArray();
				foreach($list as $order){
					//退款中的订单不自动收货
					if($order['refund_status'] == 1) continue;
					$rs = \app\common\Order::collect($order,'gold_bean_shop');
					if($rs['status'] == 0) continue;
					Db::name('gold_bean_shop_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
					Db::name('gold_bean_shop_order_goods')->where('orderid',$order['id'])->update(['status'=>3,'endtime'=>time()]);
				}
			}
		}

        foreach($scoreshopsetlist as $sysset){
            $aid = $sysset['aid'];
            if($aid){
                //积分分销补发
                $commission_record_list = Db::name('member_commission_record')->alias('r')
                    ->leftJoin('scoreshop_order o', "r.orderid = o.id and r.type = 'scoreshop'")
                    ->leftJoin('scoreshop_order_goods og', "r.ogid = og.id")
                    ->where('r.aid',$aid)->where('r.status',0)->where('o.status',3)
                    ->where('og.iscommission',0)
                    ->field('r.*,o.ordernum,o.title,og.iscommission')
                    ->select()->toArray();
                if($commission_record_list){
                    //佣金
                    foreach($commission_record_list as $commission_record){
                        Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>1,'endtime'=>time()]);
                        Db::name('scoreshop_order_goods')->where('id',$commission_record['ogid'])->update(['iscommission'=>1]);
                        if($commission_record['commission'] > 0){
                            \app\common\Member::addcommission($aid,$commission_record['mid'],$commission_record['frommid'],$commission_record['commission'],$commission_record['remark']);
                        }
                        if($commission_record['score'] > 0){
                            \app\common\Member::addscore($aid,$commission_record['mid'],$commission_record['score'],$commission_record['remark']);
                        }
                    }
                }
            }
        }
        //预约自动确认
        $this->yuyueAutoConfirm();
        if(getcustom('maidan_collect_time')){
            $maidansetlist = Db::name('admin_set')->where('1=1')->field('aid,maidan_autoshdays')->select()->toArray();
            foreach($maidansetlist as $key=>$maidanset){
                $aid = $maidanset['aid']??0;
                if($aid){
                    $expireTime = time();
                    $maidan_autoshdays = $maidanset['maidan_autoshdays'] && $maidanset['maidan_autoshdays']>0?$maidanset['maidan_autoshdays']:0;
                    if($maidan_autoshdays) $expireTime = time() - intval($maidan_autoshdays) * 86400;
                    $maidanorderlist = Db::name('maidan_order')
                        ->where('aid',$aid)
                        ->where('collect_time','>',0)
                        ->where('collect_status', '=', 0)
                        ->where('collect_time','<=',time())
                        ->where('status',1)
                        ->where('paytime', '<=', $expireTime)->select()->toArray();
                    if($maidanorderlist){
                        foreach($maidanorderlist as $order){
                            $rs = \app\common\Order::collect($order,'maidan');
                            if($rs['status'] == 0) continue;
                            //当前更新真正的确认收货时间
                            Db::name('maidan_order')->where('aid',$aid)->where('id',$order['id'])->update(['collect_time'=>time(),'collect_status' => 1]);
                        }
                    }
                }
            }
        }
		//等级到期自动降级
        $this->autoDownLevel();

		//延时结算分销佣金
		$syssetlist = Db::name('admin_set')->where('fxjiesuantime_delaydays','<>',0)->select()->toArray();
		foreach($syssetlist as $sysset){
			\app\common\Order::jiesuanCommission($sysset['aid'],$sysset);
		}
        //未延时未结算的补充结算
        $syssetlist = Db::name('admin_set')->where('fxjiesuantime_delaydays','=',0)->select()->toArray();
        foreach($syssetlist as $sysset){
            \app\common\Order::jiesuanCommission($sysset['aid'],$sysset);
        }

        if(getcustom('restaurant')){
            \app\custom\Restaurant::auto_perhour();
        }

        //可接收消息时段
        if(date('H') >= 8 && date('H') <= 20){

        }
        //过期商家
        \app\common\Business::update_expire_status();

        //积分过期
        \app\common\Member::scoreExpire();
        if(getcustom('yx_cashback_expiration')) {
            \app\common\Member::moneyExpire(); //余额过期
            \app\common\Member::commissionExpire(); //佣金过期
        }
		//周期优惠券发放
		if(getcustom('member_levelup_givecoupon')){
			$setlist = Db::name('admin_set')->select()->toArray();
			foreach($setlist as $set){
				$aid = $set['aid'];
				//周期优惠券发放
				$list = Db::name('member_give_coupon_log')->where('aid',$aid)->where('status',0)->where('beginzstime','<=',time())->select()->toArray();
				foreach($list as $l){
					$days=0;
					if($l['cycle_type']==2) $days=7;
					if($l['cycle_type']==3) $days=30;
					for($i=1;$i<=$l['coupon_num'];$i++){
						\app\common\Coupon::send($aid,$l['mid'],$l['couponid'],false,$days);
					}
					Db::name('member_give_coupon_log')->where('id',$l['id'])->where('status',0)->update(['status'=>1,'zstime'=>time()]);
				}
			}
		}
		
        if(getcustom('mobile_business_jinjian')){
            $this->saveJinjianStatus();
        }

        //买单 返还那些待支付的抵扣金
        \app\common\Order::deal_decreturnAll();

        if(getcustom('extend_zhiyoubao_theater')){
            //自动同步演出信息
           \app\custom\Zhiyoubao::dealtongbu();
        }
        if(date('H') ==10){
            $this->couponExpiredSendSms();
        }

        //服务商代认证小程序
        \app\custom\WxProxyverify::wxProxyverify();
        //获取新的授权小程序
        //\app\custom\WxProxyverify::getAuthorizerList(1,0,0,10,'new');
        if(getcustom('pay_huifu_fenzhang')){
            $this->huifuFenzheng();
        }

        //微信虚拟支付，商家订单结算
        $this->virtualorder();
    }

	//每天执行
	private function perday(){
		if(getcustom('score_withdraw')){
            $this->scoreToWithdraw();
        }

		$this->depositOrderExpire();
		
		if(getcustom('fxjiesuantime_perweek')){
			//每周结算佣金
			$syssetlist = Db::name('admin_set')->where('fxjiesuantime_delaydays','<>',0)->select()->toArray();
			foreach($syssetlist as $sysset){
				\app\common\Order::jiesuanCommissionWeek($sysset['aid'],$sysset);
			}
		}

		if(getcustom('forcerebuy') && date('d') == '01'){
			$forcerebuyList = Db::name('forcerebuy')->where('type',1)->where('status',1)->select()->toArray();
			foreach($forcerebuyList as $forcerebuy){
				$aid = $forcerebuy['aid'];
				if($forcerebuy['daytype'] == 0){
					$starttime = strtotime(date('Y-m-01',strtotime(date('Y-m-01')) - 86400));
					$endtime = strtotime(date('Y-m-01')) - 1;
				}elseif($forcerebuy['daytype'] == 1){
					if(date('m') != '01' && date('m') != '04' && date('m') != '07' && date('m') != '10') continue;
					if(date('m') == '01'){
						$starttime = strtotime((date('Y')-1).'-09-01');
						$endtime = strtotime(date('Y-01-01')) - 1;
					}
					if(date('m') == '04'){
						$starttime = strtotime(date('Y').'-01-01');
						$endtime = strtotime(date('Y-04-01')) - 1;
					}
					if(date('m') == '07'){
						$starttime = strtotime(date('Y').'-04-01');
						$endtime = strtotime(date('Y-07-01')) - 1;
					}
					if(date('m') == '10'){
						$starttime = strtotime(date('Y').'-07-01');
						$endtime = strtotime(date('Y-10-01')) - 1;
					}
				}elseif($forcerebuy['daytype'] == 2){
					if(date('m') != '01') continue;
					$starttime = strtotime((date('Y')-1).'-01-01');
					$endtime = strtotime(date('Y-01-01')) - 1;
				}
				//本周期复购是否达标
				$mwhere = [];
				$mwhere[] = ['aid','=',$aid];
				if($forcerebuy['wfgtype'] == 0){
					$mwhere[] = ['commission_isfreeze','=',0];
				}
				$gettj = explode(',',$forcerebuy['gettj']);
				if(!in_array('-1',$gettj)){
					$mwhere[] = ['levelid','in',$gettj];
				}
				$memberList = Db::name('member')->where($mwhere)->select()->toArray();
				foreach($memberList as $member){
					$mid = $member['id'];
					$orderwhere = [];
					$orderwhere[] = ['aid','=',$aid];
					$orderwhere[] = ['mid','=',$mid];
					$orderwhere[] = ['createtime','>=',$starttime];
					$orderwhere[] = ['createtime','<=',$endtime];
					$orderwhere[] = ['status','in','1,2,3'];
					if($forcerebuy['fwtype'] == 1){
						$orderwhere[] = ['cid','in',$forcerebuy['categoryids']];
					}elseif($forcerebuy['fwtype'] == 2){
						$orderwhere[] = ['proid','in',$forcerebuy['productids']];
					}
					$totalprice = Db::name('shop_order_goods')->where($orderwhere)->sum('totalprice');
					if($totalprice < $forcerebuy['price']){
						if($forcerebuy['wfgtype'] == 0){
							Db::name('member')->where('id', $mid)->update(['commission_isfreeze' => 1]);
						}else{
							Db::name('member')->where('id', $mid)->update(['levelid' => $forcerebuy['wfglvid'], 'levelendtime' => 0]);
						}
					}
				}
			}
		}

       
            \app\common\Coupon::auto_expire_notice();
      
        if(getcustom('coupon_xianxia_buy')){
            $this->xianixaCouponYeji(); 
        }
        //每日清除临时文件
        $dirTemp = ROOT_PATH . 'upload/temp';
        \app\common\File::clear_dir($dirTemp);

		if(getcustom('hotel')){
			$this->addroomdays();
		}
        if(getcustom('yx_score_freeze')){
            $this->releaseScoreFreeze();
        }
        if(getcustom('yx_cashback_addup_return')){
            $this->cashbackEverydayRelease();
        }

        if(getcustom('supply_yongsheng')){
            //永盛计划任务
            \app\custom\SupplyYongsheng::uptongbu();
        }
        if(getcustom('yx_cashback_decay')){
            $this->dailyDecayCashback();
        }
        $this->memberExpiredSendSms();

        if(getcustom('member_recommend_apply_business')){
            //推荐商家奖励
            $this->recommendApplyBusiness();
        }

        if(getcustom('gufeng_waimao_custom')){
            $this->dec_store_money();
        }
        if(getcustom('yx_xiaofei_cashback')){
            $this->xiaofeicashbackEverydayRelease();
        }

	}

	//普通客户被设置成vip后，当天必须下单，不下单，第二天自动变成普通用户，下单后，后面15天没订单也变成普通用户
    private function member_vip_edit(){
        if(getcustom('member_vip_edit')) {
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach ($syssetlist as $key => $sysset) {
                //查找刚 昨天 从普通会员升级为会员的 
                $defaultlevel = Db::name('member_level')->where('aid', $sysset['aid'])->where('isdefault', 1)->find();
                $zt_start_time = strtotime(date('Y-m-d 00:00:00', strtotime('-1 day')));
                $zt_end_time = strtotime(date('Y-m-d 23:59:59', strtotime('-1 day')));
                if ($sysset['member_no_order_expire_status']) {
                    $uplvlist = Db::name('member_levelup_order')->alias('ml')
                        ->join('member m', 'm.id = ml.mid')
                        ->where('ml.beforelevelid', $defaultlevel['id'])
                        ->where('ml.status', 2)
                        ->where('ml.levelup_time', 'between', [$zt_start_time, $zt_end_time])
                        ->where('m.levelid', '<>', $defaultlevel['id'])
                        ->where('ml.aid', $sysset['aid'])
                        ->select()->toArray();
                    foreach ($uplvlist as $key => $val) {
                        $count = Db::name('shop_order')->where('aid', $sysset['aid'])->where('mid', $val['mid'])->where('status', 'in', [1, 2, 3])
                            ->where('paytime', 'between', [$zt_start_time, $zt_end_time])->count();
                        //数量是0的 回退到普通会员
                        if ($count <= 0) {
                            Db::name('member')->where('aid', $sysset['aid'])->where('id', $val['mid'])->update(['levelid' => $defaultlevel['id'], 'levelendtime' => 0]);
                        }
                    }
                }

                //查找  15天以前升级为会员的普通会员 就是 第16天（今天执行不算 算昨天的第15天）
                $days = $sysset['member_vip_no_order_days'];
                $days_15 = $days + 1;
                $zt_start_time_15 = strtotime(date('Y-m-d 00:00:00', strtotime('-' . $days_15 . ' day')));//（昨天的）15天前的一天  24号执行 23号算16天 就是8号
                $zt_end_time_15 = strtotime(date('Y-m-d 23:59:59', strtotime('-' . $days_15 . ' day')));  //（昨天的）15天前的一天
                $uplvlist_15 = Db::name('member_levelup_order')->alias('ml')
                    ->join('member m', 'm.id = ml.mid')
                    ->where('ml.beforelevelid', $defaultlevel['id'])
                    ->where('ml.status', 2)
                    ->where('ml.levelup_time', 'between', [$zt_start_time_15, $zt_end_time_15])
                    ->where('m.levelid', '<>', $defaultlevel['id'])
                    ->field('ml.id,ml.mid,ml.status,ml.levelup_time,ml.levelid')
                    ->where('ml.aid', $sysset['aid'])
                    ->select()->toArray();

                $_after_15 = strtotime(date('Y-m-d 00:00:00', strtotime('-' . $days . ' day')));//订单是 后面15天 24号执行 23号算15天 就是9号 到昨天结束的订单数量
                foreach ($uplvlist_15 as $key => $val15) {
                    $count = Db::name('shop_order')->where('aid', $sysset['aid'])->where('mid', $val15['mid'])->where('status', 'in', [1, 2, 3])
                        ->where('paytime', 'between', [$_after_15, $zt_end_time])->count();
                    //数量是0的 回退到普通会员
                    if ($count <= 0) {
                        Db::name('member')->where('aid', $sysset['aid'])->where('id', $val15['mid'])->update(['levelid' => $defaultlevel['id'], 'levelendtime' => 0]);
                    }
                }
            }
        }
    }
   
	//分账 https://pay.weixin.qq.com/wiki/doc/api/allocation.php?chapter=27_1&index=1
	private function profitsharing($wxpaylog,$receivers,$addreceivers,$sub_mchid,$dbwxpayset,$transaction_id,$sub_appid,$times=0,$multi=false){

		$mchkey = $dbwxpayset['mchkey'];
		$sslcert = ROOT_PATH.str_replace(PRE_URL.'/','',$dbwxpayset['apiclient_cert']);
		$sslkey = ROOT_PATH.str_replace(PRE_URL.'/','',$dbwxpayset['apiclient_key']);

		$pars = array();
		$pars['mch_id'] = $dbwxpayset['mchid'];
		$pars['sub_mch_id'] = $sub_mchid;
		$pars['appid'] = $dbwxpayset['appid'];
		$pars['nonce_str'] = random(32);
		$pars['transaction_id'] = $transaction_id;
		$pars['out_order_no'] = 'P'.date('YmdHis').rand(1000,9999);
		$pars['receivers'] = jsonEncode($receivers);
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
        \think\facade\Log::write(__FILE__.__LINE__.__FUNCTION__);
		Log::write($pars);
		Log::write($xml);
		//Log::write($sslcert);

        $exist = Db::name('wxpay_fzlog')->where('transaction_id',$wxpaylog['transaction_id'])->where('receiversjson',$pars['receivers'])->find();
        if(!$exist){
            $insert = [
                'aid'=>$wxpaylog['aid'],
                'bid'=>$wxpaylog['bid'],
                'mid'=>$wxpaylog['mid'],
                'logid'=>$wxpaylog['id'],
                'openid'=>$wxpaylog['openid'],
                'tablename'=>$wxpaylog['tablename'],
                'ordernum'=>$wxpaylog['ordernum'],
                'mch_id'=>$wxpaylog['mch_id'],
                'sub_mchid'=>$wxpaylog['sub_mchid'],
                'transaction_id'=>$wxpaylog['transaction_id'],
                'out_order_no'=>$pars['out_order_no'],
                'receiversjson'=>$pars['receivers'],
                'createtime'=>time(),
                'fz_ordernum'=>$pars['out_order_no'],
                'platform'=>$wxpaylog['platform']
            ];
            $fzlogid = Db::name('wxpay_fzlog')->insertGetId($insert);
        }else{
            Db::name('wxpay_fzlog')->where('transaction_id',$wxpaylog['transaction_id'])->where('id',$exist['id'])
                ->update(['out_order_no'=>$pars['out_order_no'],'fz_ordernum'=>$pars['out_order_no'],'createtime'=>time()]);
            $fzlogid = $exist['id'];
        }

        //查询订单待分账金额
        $query = \app\common\Wxpay::fenzhangQuery($dbwxpayset['mchid'],$mchkey,$wxpaylog['transaction_id']);
        if($query['status'] == 1 && $query['resp']['unsplit_amount'] == 0){
            //待分金额为0，返回成功
            Db::name('wxpay_fzlog')->where('transaction_id',$wxpaylog['transaction_id'])->where('id',$fzlogid)
                ->update(['isfenzhang'=>1,'fz_errmsg'=>'']);
            return ['status'=>1,'msg'=>'分账成功','resp'=>$query['resp'],'ordernum'=>$pars['out_order_no']];
        }

		$ch = curl_init ();
        if($multi){
            curl_setopt ( $ch, CURLOPT_URL, "https://api.mch.weixin.qq.com/secapi/pay/multiprofitsharing" );
        }else{
            curl_setopt ( $ch, CURLOPT_URL, "https://api.mch.weixin.qq.com/secapi/pay/profitsharing" );
        }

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
		//Log::write($info);
		$resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
        Log::write(__FILE__.__LINE__);
		Log::write($resp);
		if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
            Db::name('wxpay_fzlog')->where('transaction_id',$wxpaylog['transaction_id'])->where('id',$fzlogid)
                ->update(['isfenzhang'=>1,'fz_errmsg'=>'']);
			return ['status'=>1,'msg'=>'分账成功','resp'=>$resp,'ordernum'=>$pars['out_order_no']];
		}else{
			//Log::write('profitsharing');
			//Log::write($resp);
			if($times == 0 && ($resp['err_code'] == 'PARAM_ERROR' || $resp['err_code'] == 'RECEIVER_INVALID')){
			//if($times == 0 && $resp['err_code'] == 'RECEIVER_INVALID'){
				foreach($addreceivers as $addreceiver){
					$pars = array();
					$pars['mch_id'] = $dbwxpayset['mchid'];
					$pars['sub_mch_id'] = $sub_mchid;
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
				return $this->profitsharing($wxpaylog,$receivers,$addreceivers,$sub_mchid,$dbwxpayset,$transaction_id,$sub_appid,1);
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
			return ['status'=>0,'msg'=>$msg,'resp'=>$resp];
		}
	}

    /**
     * 1、小于1积分时，按1积分允许释放。
     * 2、大于1积分时，对小数位四舍五入取整数。
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    private function scoreToWithdraw()
    {
        if(getcustom('score_withdraw')){
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset){
                if($sysset['score_withdraw'] == 1 && $sysset['score_withdraw_percent_day'] > 0) {
//                $oneStand = (100 / $sysset['score_withdraw_percent_day']);
                    $oneStand = 0;
                    $mlist = Db::name('member')->where('aid', $sysset['aid'])->where('score', '>', $oneStand)->select()->toArray();
                    if($mlist) {
                        foreach ($mlist as $member) {
                            $score_withdraw = 0;
                            $score_withdraw = round($member['score'] * $sysset['score_withdraw_percent_day'] / 100);
                            if($score_withdraw < 1 && $member['score'] > 1) {
                                $score_withdraw = 1;
                            }
                            if($score_withdraw > 0) {
                                \app\common\Member::addscore($sysset['aid'],$member['id'], $score_withdraw * -1, '转为允提'.t('积分',$sysset['aid']));
                                \app\common\Member::addscore_withdraw($sysset['aid'],$member['id'], $score_withdraw, '转入允提'.t('积分',$sysset['aid']));
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * 积分自动转余额
     * 1、小于1积分时，按1积分允许释放。
     * 2、大于1积分时，对小数位四舍五入取整数。
     */
    private function scoreToMoney()
    {
        $score_weishu = 0;
        $score_weishu_set = getcustom('score_weishu')?:0;
        if(getcustom('score_to_money_auto')){
            //判断今日是否已执行
            $exit = Db::name('score_tomoney_log')->where('w_day',date('Ymd'))->find();
            if($exit){
                return true;
            }
            //添加自动转余额记录，防止重复执行
            Db::name('score_tomoney_log')->insert(['w_day'=>date('Ymd')]);
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset){
                if($score_weishu_set){
                    $score_weishu = $sysset['score_weishu']??0;
                }
                if($sysset['score_to_money_auto'] == 1 && $sysset['score_to_money_auto_day'] > 0) {
                    $mlist = Db::name('member')->where('aid', $sysset['aid'])->where('score', '>', 0)
                        ->where('score_to_money_auto',1)
                        ->select()->toArray();
                    if($mlist) {
                        foreach ($mlist as $member) {
                            $score_to_money_auto_day = $sysset['score_to_money_auto_day'];
                            if($member['score_to_money_auto_day']>0){
                                $score_to_money_auto_day = $member['score_to_money_auto_day'];
                            }
                            $score_num = bcmul($member['score'] , $score_to_money_auto_day / 100,$score_weishu);
                            if($score_num <= 0) {
                                continue;
                            }
                            $score_to_money_auto_percent = $sysset['score_to_money_auto_percent']?:1;
                            $money = bcmul($score_num,$score_to_money_auto_percent,2);
                            if($score_num > 0) {
                                \app\common\Member::addscore($sysset['aid'],$member['id'], $score_num * -1, t('积分',$sysset['aid']).'每日'.$score_to_money_auto_day.'%释放到'.t('余额',$sysset['aid']));
                                \app\common\Member::addmoney($sysset['aid'],$member['id'], $money, t('积分',$sysset['aid']).'每日'.$score_to_money_auto_day.'%释放到'.t('余额',$sysset['aid']));
                            }
                        }
                    }
                }
            }

        }
    }

    //寄存订单过期
    private function depositOrderExpire()
    {
        $syssetlist = Db::name('restaurant_deposit_sysset')->where('1=1')->select()->toArray();
        if($syssetlist) {
            $time = time();
            foreach ($syssetlist as $set) {
                if($set['time'] > 0) {
                    Db::name('restaurant_deposit_order')->where('aid',$set['aid'])->where('bid',$set['bid'])
                        ->where('status',1)->where('createtime','<',$time-intval($set['time'])*86400)->update(['status' => 4,'closetime'=>time()]);
                }
            }
        }
    }

    private function product_img_baidu_sync()
    {
        if(getcustom('image_search')){
            $limit = 10;
            $aids = Db::name('admin')->where('image_search',1)->where('status',1)->column('id');
            if(empty($aids)) return;
            $syssetlist = Db::name('baidu_set')->whereIn('aid',$aids)->where('image_search',1)->where('baidu_apikey','<>','')->where('baidu_secretkey','<>','')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $aid = $sysset['aid'];
                $bid = $sysset['bid'];
                $baidu = new \app\custom\Baidu($aid,$bid);
                $baidu->sync($limit);
            }
        }
    }

    private function fifaauto(){
		if(time() > 1671422400) return;

		$fifaauto_randnum = cache('fifaauto_randnum');
		if(!$fifaauto_randnum){
			$fifaauto_randnum = ''.rand(0,4);
			cache('fifaauto_randnum',$fifaauto_randnum);
		}

		if(!in_array(date('i'),['0'.$fifaauto_randnum,'1'.$fifaauto_randnum,'2'.$fifaauto_randnum,'3'.$fifaauto_randnum,'4'.$fifaauto_randnum,'5'.$fifaauto_randnum])) return;

		sleep(rand(0,20));
		
		\think\facade\Log::write('---fifaauto----'.date('Y-m-d H:i:s'));

		\app\custom\Fifa::initdata();

		$fifadata = Db::name('fifa')->where('matchStatus',2)->select()->toArray();
		foreach($fifadata as $fifa){
			$leftTeam_score = intval($fifa['leftTeam_score']);
			$rightTeam_score = intval($fifa['rightTeam_score']);
			$successguess2 = $leftTeam_score.':'.$rightTeam_score;
			if($leftTeam_score > $rightTeam_score){
				$successguess1 = '1';
				if($leftTeam_score > 5) $successguess2 = '胜其他';
			}elseif($leftTeam_score == $rightTeam_score){
				$successguess1 = '2';
				if($leftTeam_score > 3) $successguess2 = '平其他';
			}else{
				$successguess1 = '3';
				if($rightTeam_score > 5) $successguess2 = '其他';
			}
			$syssetlist = Db::name('fifa_set')->where('status',1)->select()->toArray();
            foreach($syssetlist as $sysset) {
				$aid = $sysset['aid'];
				$recordList = Db::name('fifa_record')->where('aid',$aid)->where('hid',$fifa['id'])->where('status',0)->select()->toArray();
				foreach($recordList as $record){
					$update = [];
					$update['status'] = 1;
					if($record['guess1'] && $record['guess1'] == $successguess1){
						$update['guess1st'] = 1;
						$update['givescore1'] = intval($sysset['givescore1']);
						
						$successnum = 1 + Db::name('fifa_record')->where('aid',$aid)->where('mid',$record['mid'])->whereRaw('guess1st=1')->count();
						$guess1set = json_decode($sysset['guess1set'],true);
						if($guess1set){
							foreach($guess1set as $k=>$v){
								if($v['score']!=='' && $v['score']!==null && $successnum == $v['times']){
									$update['givescore1'] += intval($v['score']);
								}
								//赠送优惠券
								if($v['coupon_id']!=='' && $v['coupon_id']!==null && $successnum == $v['times']){
									\app\common\Coupon::send($aid,$record['mid'],$v['coupon_id']);
								}
							}
						}
						\app\common\Member::addscore($aid,$record['mid'],$update['givescore1'],'世界杯竞猜成功奖励');

					}else{
						$update['guess1st'] = 2;
					}
					if($record['guess2'] && $record['guess2'] == $successguess2){
						$update['guess2st'] = 1;
						$update['givescore2'] = intval($sysset['givescore2']);
						
						$successnum = 1 + Db::name('fifa_record')->where('aid',$aid)->where('mid',$record['mid'])->whereRaw('guess2st=1')->count();
						$guess2set = json_decode($sysset['guess2set'],true);
						if($guess2set){
							foreach($guess2set as $k=>$v){
								if($v['score']!=='' && $v['score']!==null && $successnum == $v['times']){
									$update['givescore2'] += intval($v['score']);
								}
								//赠送优惠券
								if($v['coupon_id']!=='' && $v['coupon_id']!==null && $successnum == $v['times']){
									\app\common\Coupon::send($aid,$record['mid'],$v['coupon_id']);
								}
							}
						}
						\app\common\Member::addscore($aid,$record['mid'],$update['givescore2'],'世界杯竞猜成功奖励');
					}else{
						$update['guess2st'] = 2;
					}

					Db::name('fifa_record')->where('id',$record['id'])->update($update);
				}
			}
		}
	}

    //定时抽奖 1分钟执行一次
    private function run_dscj()
    {
        if (getcustom('choujiang_time')) {
            \app\model\Dscj::kaijiang();
        }
    }

    /**
     * 自动降级
     */
    private function autoDownLevel(){
        //会员等级到期
//        $check_time = time()+35*86400;
        $check_time = time();
        $memberlist = Db::name('member')->where("levelendtime>0 and levelendtime<".$check_time)->select()->toArray();
        //dump($memberlist);
        foreach($memberlist as $member){
            $curlevel = Db::name('member_level')->where('aid',$member['aid'])->where('id',$member['levelid'])->find();
            $need_check = 0;//是否需要考核降级
            if(getcustom('level_auto_down')){
                //检测推荐人和团队业绩
                if($curlevel['check_type']>0){
                    $need_check = 1;
                }
            }
            if(getcustom('level_auto_down_xiaofei')){
                //检测个人消费金额
                if($curlevel['down_level_xiaofei_num']>0 && $curlevel['check_type']>0){
                    $need_check = 1;
                }
            }
            if($need_check==1){
                $check_result = \app\common\Member::checkDownLevelCon($member,$curlevel);
                if(!$check_result['is_down']){
                    //考核通过，更新有效期
                    $data_u = [];
                    if($curlevel['check_type']==2){
                        //周期性考核
                        $data_u['levelstarttime'] = $member['levelendtime'];
                        if($curlevel['yxqdate']>0){
                            $data_u['levelendtime'] = $member['levelendtime']+86400 * $curlevel['yxqdate'];
                        }else{
                            $data_u['levelendtime'] = 0;
                        }
                    }else{
                        //长期考核
                        $data_u['levelendtime'] = 0;
                    }
                    Db::name('member')->where('id', $member['id'])->update($data_u);
                    continue;
                }
            }
            $is_default = 1;
            $defaultlevel = Db::name('member_level')->where('aid', $member['aid'])->where('isdefault', 1)->find();
            if(getcustom('next_level_set') || getcustom('level_auto_down') || getcustom('level_auto_down_xiaofei')){
                //是不是有设置的下个等级
                if ($curlevel && $curlevel['next_level_id'] > 0 && $curlevel['next_level_id']!=$defaultlevel['id']) {
                    $nextlevel = Db::name('member_level')->where('id',$curlevel['next_level_id'])->find();
                    if($nextlevel){
                        $is_default = 0;
                        $newlv['levelid'] = $nextlevel['id'];
                        $newlv['levelendtime'] = strtotime(date('Y-m-d')) + 86400 + 86400 * $nextlevel['yxqdate'];
                        Db::name('member')->where('id', $member['id'])->update($newlv);
                    }
                }
            }

            if(getcustom('member_tag',$member['aid']) && getcustom('member_tag_levelup',$member['aid'])){
                //取消获得会员标签条件是此会员等级的标签
                $tags = explode(',',$member['tags']);
                $new_tags = '';
                if($tags){
                    foreach($tags as $k=>$v){
                        if(!$v){
                            continue;
                        }

                        if(!$tag_info = Db::name('member_tag')->where('aid',$member['aid'])->where('id',$v)->find()){
                            continue;
                        }

                        if($tag_info['levelstatus']== 1 && $tag_info['levelid'] > 0 && $member['levelid'] == $tag_info['levelid']){
                            continue;
                        }

                        if($tag_info['up_levelid'] > 0 && $member['levelid'] == $tag_info['up_levelid']){
                            continue;
                        }

                        $new_tags .= $v.',';
                    }
                    $new_tags = rtrim($new_tags,',');
                }

                Db::name('member')->where('aid',$member['aid'])->where('id',$member['id'])->update(['tags' => $new_tags]);
            }

            if($is_default==1) {
                $newlv['levelid'] = $defaultlevel['id'];
                Db::name('member')->where('id', $member['id'])->update(['levelid' => $defaultlevel['id'], 'levelendtime' => 0]);
            }
            //if(getcustom('level_auto_down')) {
                //降级记录
                $order = [
                    'aid' => $member['aid'],
                    'mid' => $member['id'],
                    'from_mid' => $member['id'],
                    'pid'=>$member['pid'],
                    'levelid' => $newlv['levelid'],
                    'title' => '自动降级',
                    'totalprice' => 0,
                    'createtime' => time(),
                    'levelup_time' => time(),
                    'beforelevelid' => $member['levelid'],
                    'form0' => '类型^_^' . $check_result['desc']??'自动降级',
                    'platform' => '',
                    'status' => 2,
                    'type' => 1
                ];
                Db::name('member_levelup_order')->insert($order);
                //Db::name('member_leveldown_record')->insert($order);
            //}
        }

        //其他分组等级到期后失效
        Db::name('member_level_record')->where("levelendtime>0 and levelendtime<".time())->delete();

    }
    
    //智能开门设备过期和 10分钟提醒
    private function cerberuseExpire(){
        if (getcustom('lot_cerberuse')){
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $cerberuse_set = Db::name('cerberuse_set')->where('aid',$sysset['aid'])->find();
                //已支付的过期关闭
                Db::name('cerberuse_order')->where('aid',$sysset['aid'])->where('endtime','<=',time())->where('status','in',[1,2])->update(['status'=>3]);
                
                //未支付的 过期关闭
                $autoclose =  $cerberuse_set['autoclose']?$cerberuse_set['autoclose']:10;
                $expirse_time = time()- $autoclose * 60;
                Db::name('cerberuse_order')->where('aid',$sysset['aid'])->where('createtime','<=',$expirse_time)->where('status',0)->update(['status' => 4,'closetime'=>time()]);
                
                //查询距离结束还有10分钟结束的 进行提醒
                $minute = $cerberuse_set['remind_minute'];
                $remind_minute = $minute?$minute:10;
                $entime = time() + $remind_minute*60;
                $list = Db::name('cerberuse_order')->where('aid',$sysset['aid'])->where('endtime','<=',$entime)->where('status',2)->where('is_notice',0)->select()->toArray();
                if(!$list){
                    continue;
                }
                foreach($list as $key=>$val){
                    $cerberuse = Db::name('cerberuse')->where('aid',$val['aid'])->where('id',$val['proid'])->find();
                    $content =[
                        'method' => 'playTts',
                        'content' => '温馨提醒！您消费的时间还有'.$remind_minute.'分钟！即将到期！',
                        'vol' => 4
                    ];
                    $content_json = json_encode($content,JSON_UNESCAPED_UNICODE);
                    $topic= $val['aid'].'/'.$cerberuse['imei'];
                    $mqtt = new \app\custom\Mqtt();
                    $mqtt -> publish($topic,$content_json);
                    Db::name('cerberuse_order')->where('id',$val['id'])->update(['is_notice' => 1 ]);
                    //短信通知
                    $member = Db::name('member')->where('id',$val['mid'])->find();
                    if($member['tel']){
                        $tel = $member['tel'];
                    }else{
                        $tel = $val['tel'];
                    }
                    $rs = \app\common\Sms::send($val['aid'],$tel,'tmpl_use_expire',[]);
                    //模板小时到期通知
                    $wx_tmplset = Db::name('wx_tmplset')->where('aid',$val['aid'])->field('tmpl_use_expire')->find();
                    if($wx_tmplset && $wx_tmplset['tmpl_use_expire']){
                        $tmplcontent = [];
                        $tmplcontent['thing1']  = $cerberuse['title'];
                        $tmplcontent['time2'] = date('Y-m-d H:i',$val['endtime']);
                        $tmplcontent['thing3'] = '您消费的时间即将到期';
                        \app\common\Wechat::sendwxtmpl($val['aid'],$val['mid'],'tmpl_use_expire',$tmplcontent,m_url('pagesZ/cerberuse/index'),0);
                    }
                    
                }
                
            }
        }
    }

    //统计商户销量 business/sales页面中直接调用
    public function countSales(){
        ini_set('memory_limit','1024M');
        set_time_limit(0);
        $sales_type = [
            'sales' => 'sales',
            'shop' => 'shop_sales',
            'collage' => 'collage_sales',
            'kanjia' => 'kanjia_sales',
            'seckill' => 'seckill_sales',
            'tuangou' => 'tuangou_sales',
            'scoreshop' => 'scoreshop_sales',
            'lucky_collage' => 'lucky_collage_sales',
            'yuyue' => 'yuyue_sales',//预约服务
            'kecheng' => 'kecheng_sales',//课程
            'cycle' => 'cycle_sales',//周期购
            'restaurant_takeaway' => 'restaurant_takeaway_sales',//餐饮外卖
            'restaurant_shop' => 'restaurant_shop_sales',//餐饮点餐
            'maidan' => 'maidan_sales'//买单
        ];
        Db::startTrans();
        Db::execute('truncate table ddwx_business_sales');
        foreach($sales_type as $type=>$sales_field){
            switch ($type){
                case 'shop':
                    $orders = Db::name('shop_order_goods')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $products = Db::name('shop_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'collage':
                    $orders = Db::name('collage_order')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $products = Db::name('collage_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'kanjia':
                    $orders = Db::name('kanjia_order')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $products = Db::name('kanjia_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'seckill':
                    $orders = Db::name('seckill_order')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $products = Db::name('seckill_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'tuangou':
                    $orders = Db::name('tuangou_order')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $field = 'aid,bid,sales';
                    if(getcustom('yx_tuangou_vrnum')){
                        $field = 'aid,bid,(sales+vrnum) sales';
                    }
                    $products = Db::name('tuangou_product')->where('1=1')->field($field)->select()->toArray();
                    break;
                case 'scoreshop':
                    $orders = Db::name('scoreshop_order_goods')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $products = Db::name('scoreshop_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'lucky_collage':
                    $orders = Db::name('lucky_collage_order')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $products = Db::name('lucky_collage_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'yuyue':
                    $orders = Db::name('yuyue_order')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $products = Db::name('yuyue_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'kecheng':
                    $orders = Db::name('kecheng_order')->whereIn('status',[1,2,3])->field('aid,bid')->select()->toArray();
                    $products = Db::name('kecheng_list')->where('1=1')->field('aid,bid')->select()->toArray();
                    break;
                case 'cycle':
                    $orders = Db::name('cycle_order')->whereIn('status',[1,2,3])->field('aid,bid,num,qsnum')->select()->toArray();
                    $products = Db::name('cycle_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'restaurant_takeaway':
                    $orders = Db::name('restaurant_takeaway_order_goods')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    $products = Db::name('restaurant_product')->where('1=1')->field('aid,bid,sales')->select()->toArray();
                    break;
                case 'restaurant_shop':
                    $orders = Db::name('restaurant_shop_order_goods')->whereIn('status',[1,2,3])->field('aid,bid,num')->select()->toArray();
                    break;
                case 'maidan':
                    $orders = Db::name('maidan_order')->whereIn('status',[1])->field('aid,bid,1 as num')->select()->toArray();
                    $products = [];
                    break;
            }


            //更新商户虚拟销量
            foreach($products as $product){
                if($product && empty($product['sales'])){
                    $product['sales'] = 0;
                }
                $aid = $product['aid']?:1;
                $bid = $product['bid'];
                $business = Db::name('business')->where('id',$bid)->find();
                if($bid && !$business){
                    continue;
                }
                $sale_num = $product['sales'];
                $business_sales = Db::name('business_sales')
                    ->where('aid',$aid)
                    ->where('bid',$bid)
                    ->find();

                if(!$business_sales && $sale_num>0){
                    $data_sales = [];
                    $data_sales['aid'] = $aid;
                    $data_sales['bid'] = $bid;
                    $data_sales['sales'] = $sale_num;
                    $data_sales['total_sales'] = $sale_num;
                    Db::name('business_sales')->insert($data_sales);
                }else{
                    $data_sales = [];
                    $data_sales['sales'] = $business_sales['sales']+$sale_num;
                    $data_sales['total_sales'] = $business_sales['total_sales']+$sale_num;
                    Db::name('business_sales')->where('id',$business_sales['id'])->update($data_sales);
                }
            }

            //更新商户订单销量
            foreach($orders as $order){
                if($order && empty($order['num'])){
                    $order['num'] = 1;
                }
                if($type == 'cycle'){
                    $order['num'] = bcmul($order['num'],$order['qsnum'],0);
                }
                $aid = $order['aid']?:1;
                $bid = $order['bid'];
                $business = Db::name('business')->where('id',$bid)->find();
                if($bid && !$business){
                    continue;
                }
                $sale_num = $order['num'];
                $sales_field = $sales_type[$type];
                $business_sales = Db::name('business_sales')
                    ->where('aid',$aid)
                    ->where('bid',$bid)
                    ->find();

                if(!$business_sales && $sale_num>0){
                    $data_sales = [];
                    $data_sales['aid'] = $aid;
                    $data_sales['bid'] = $bid;
                    $data_sales[$sales_field] = $sale_num;
                    $data_sales['total_sales'] = $sale_num;
                    Db::name('business_sales')->insert($data_sales);
                }else{
                    $data_sales = [];
                    $data_sales[$sales_field] = $business_sales[$sales_field]+$sale_num;
                    $data_sales['total_sales'] = $business_sales['total_sales']+$sale_num;
                    Db::name('business_sales')->where('id',$business_sales['id'])->update($data_sales);
                }
            }
        }
        Db::commit();

        die('更新完成');

    }
    
    //线下优惠券
    private function xianixaCouponYeji(){
        if(getcustom('coupon_xianxia_buy')){
            $month_last = date( "Y-m-t");
            $now_date = date('Y-m-d');
            //判断当前天 是不是当月最后一天 
            if($month_last !=$now_date){
                return;
            }
            $month_start = strtotime(date('Y-m-01 00:00:00'));
            $month_end=strtotime(date('Y-m-t 23:59:59')); 
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $levellist = Db::name('member_level')->where('aid',$sysset['aid'])->select()->toArray();
                
                foreach ($levellist as $level){
                    //如果不设置业绩，不进行操作
                    if(!$level['yeji_reward_data']){
                         continue;
                    }
                    $yeji_reward_data = json_decode($level['yeji_reward_data'],true);
                   
                    $memberlist = Db::name('member')->where('aid',$sysset['aid'])->where('levelid',$level['id'])->select()->toArray();
                    foreach($memberlist as $member){
                      $res = \app\common\Member::xianxiaYeji($sysset['aid'],$member,$yeji_reward_data,$month_start,$month_end);
                        if($res['commission'] > 0){
                            \app\common\Member::addcommission($sysset['aid'], $member['id'],  $member['id'], $res['commission'], '业绩奖');
                        }
                    }
                }
            }
        }
    }

    //分销补贴发放
    private function commission_butie(){
        if(getcustom('commission_butie')){
            //->where('1=1')
            Db::startTrans();
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset) {
                \app\common\Member::commission_butie($sysset['aid']);
            }
            Db::commit();
        }
    }

    //滤芯到期提醒
    private function send_lvxin_replace_remind(){
        if(getcustom('product_lvxin_replace_remind')){
            $data = Db::name('product_lvxin_replace')->alias('l')
                ->leftJoin('member m', 'm.id = l.mid')
                ->leftJoin('shop_product p', 'p.id = l.proid')
                ->leftJoin('shop_sysset s', 's.aid = l.aid')
                ->field('l.*,m.tel,p.name,s.product_lvxin_replace_remind,s.product_lvxin_expireday_remind,s.product_lvxin_remind_type')
                ->where('l.day','>',0)
                ->where('s.product_lvxin_replace_remind','=',1)
                ->select()->toArray();
            if($data){
                foreach($data as $key => $v) {
                    if(($v['product_lvxin_replace_remind'] != 1) || ($v['day'] > $v['product_lvxin_expireday_remind'])){
                        continue;
                    }

                    $remind_type = explode(',',$v['product_lvxin_remind_type']);

                    //发送消息模板
                    if(in_array('wx',$remind_type)){
                        $tmplcontent_new = [];
                        $tmplcontent_new['thing5'] = trim($v['name']);
                        $tmplcontent_new['thing3'] = '您的滤芯设备将于'.$v['day'].'天后过期，请及时更换';
                        $tmplcontent_new['time2'] = date("Y年m月d日 H:i",time());

                        \app\common\Wechat::sendtmpl($v['aid'],$v['mid'],'tmpl_product_lvxin_replace_remind',[],m_url('pagesC/my/productlvxinreplace',$v['aid']),$tmplcontent_new);
                    }
                    //发送短信
                    if(in_array('sms',$remind_type)){
                        //短信通知
                        $rs = \app\common\Sms::send($v['aid'],$v['tel'],'tmpl_product_lvxin_replace_remind',['name'=>$v['name'],'day'=>$v['day']]);
                    }
                }
            }
        }
    }

    //统计计算累计积分
    private function count_totalscore(){
        $admins = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
        if($admins){
            foreach($admins as $admin){
                self::deal_countscore($admin['id']);
            }
        }
    }

    private static function deal_countscore($aid){
        //查询未统计的累计积分的会员
        $mids = Db::name('member')->where('aid',$aid)->where('iscountscore',0)->where('totalscore',0)->limit(50)->column('id');
        if($mids && !empty($mids)){
            foreach($mids as $mid){
                //统计计算下他累计积分
                $totalscore = Db::name('member_scorelog')->where('mid',$mid)->where('score','>',0)->where('aid',$aid)->sum('score');
                $totalscore += 0;
                //再次验证是否统计过
                $count = Db::name('member')->where('id',$mid)->where('iscountscore',1)->count('id');
                $count += 0;
                if(!$count){
                    Db::name('member')->where('id',$mid)->update(['totalscore'=>$totalscore,'iscountscore'=>1]);
                }
            }
            self::deal_countscore($aid);
        }
    }

    //满人抽奖活动开奖
    private function manren_choujiang(){
        if(getcustom('yx_choujiang_manren')){
            Db::startTrans();
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset) {
                \app\common\Choujiang::kaijiang($sysset);
            }
            Db::commit();
        }
    }
    
    //商品柜 补货提醒
    private function pickupDeviceAddstockRemind(){
        if(getcustom('product_pickup_device')){
            $syssetlist= Db::name('product_pickup_device_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $key=>$sysset ){
                $aid = $sysset['aid'];
                $remind_type = explode(',',$sysset['remind_type']);
                $remind_pinlv = explode(',',$sysset['remind_pinlv']);
                //状态未开启， 未设置补货方式， 未开启该方式，未设置时间
                if(!$sysset['add_stock_remind'] || !$remind_type || !in_array(3,$remind_pinlv) ||!$sysset['remind_time']){
                    continue;
                }
                if(date('H:i')==$sysset['remind_time']){
                    $send_list = Db::name('product_pickup_device_goods')
                        ->where('aid',$aid)
                        ->whereColumn('stock','>','real_stock')
                        ->group('device_id')
                        ->field('device_id')
                        ->select()->toArray();
                    foreach($send_list as $key=>$val){
                        $device =Db::name('product_pickup_device')->where('id',$val['device_id'])->field('name,address,uid')->find();
                        //发送消息模板
                        if(in_array('tmpl',$remind_type)){
                            $tmplcontent = [];
                            $tempconNew = [];
                            $tempconNew['thing11'] = $device['name'];//设备名称
                            $tempconNew['thing12'] = $device['address'];//地点
                            $send_uid = explode(',',$device['uid']);
                            \app\common\Wechat::sendhttmplByUids($aid,$send_uid,'tmpl_device_addstock_remind',$tempconNew,m_url('/pagesB/admin/pickupdeviceaddstock',$aid),0);
                        }
                        //发送短信
                        if(in_array('sms',$remind_type)){
                            $tel_list = Db::name('admin_user')->alias('au')
                                ->join('member m','m.id = au.mid')
                                ->where('au.aid',$aid)->where('au.bid',$sysset['bid'])
                                ->where('au.id','in',$device['uid'])
                                ->column('tel');
                            foreach($tel_list as $tel){
                                \app\common\Sms::send($aid,$tel,'tmpl_device_addstock_remind',['address'=>$device['address'],'name' => $device['name']]);
                            }
                        }
                    }
                }
            }
        }
    }
    
    //自动关闭积分转赠订单
    private function closeScoreTransferSxfOrder(){
        if(getcustom('score_transfer_sxf')) {
            $data = Db::name('score_transfer_order')->where('status', 0)->select()->toArray();
            foreach ($data as $key => $value) {
                $closeTime = getAdminSet($value['aid'], 'autoclose_score_transfer');
                if ($closeTime) {
                    $endtime = $value['createtime'] + $closeTime * 60;
                    if ($endtime > time()) {
                        continue;
                    }
                    //关闭订单
                    $res = Db::name('score_transfer_order')->where('id', $value['id'])->where('aid', $value['aid'])->where('mid', $value['mid'])->update(['status' => 4,'closetime'=>time()]);
                    if ($res) {
                        //返还积分
                        \app\common\Member::addscore($value['aid'], $value['mid'], $value['score_num'], '积分转赠返还');
                    }
                }
            }
        }
    }

    //鱼塘 到达时间
    private function fishpond(){
        if(getcustom('extend_fish_pond')){
            Db::startTrans();
            //关闭订单 0：未支付 1：已支付(使用中)
            $orderList = Db::name('fishpond_order')->where('status','in',[0,1])->select()->toArray();
            //批量取各aid的自动关闭分钟数，避免循环内查库
            $autocloseArr = $orderList ? Db::name('fishpond_sysset')->whereIn('aid',array_unique(array_column($orderList,'aid')))->column('autoclose','aid') : [];
            foreach($orderList as $order){
                $aid = $order['aid'];
                $mid = $order['mid'];
                $orderid = intval($order['id']);

                //未支付
                if($order['status'] == 0){
                    if($order['createtime'] + ($autocloseArr[$order['aid']] ?? 0)*60 > time()) continue;

                    //关闭订单
                    Db::name('fishpond_order')
                        ->where('id',$orderid)
                        ->where('aid',$aid)
                        ->where('mid',$mid)
                        ->update([
                            'status' => 4,'closetime'=>time()
                        ]);

                    //释放钓点
                    Db::name('fishpond_basan')
                        ->where('aid',$aid)
                        ->where('orderid',$orderid)
                        ->update([
                            'orderid' => '',
                            'ordernum' => '',
                            'starttime'  => '',
                            'endtime' => '',
                            'status' => 0 //未使用
                        ]);
                }elseif($order['status'] == 1){ //已支付(使用中)

                    //判断是否到达使用时间
                    if($order['endtime'] < time()) {

                        Db::name('fishpond_order')
                            ->where('id',$orderid)
                            ->where('aid',$aid)
                            ->update([
                                'status' => 3 //已完成
                            ]);

                        //释放钓点
                        Db::name('fishpond_basan')
                            ->where('aid',$aid)
                            ->where('orderid',$orderid)
                            ->update([
                                'orderid' => '',
                                'ordernum' => '',
                                'starttime'  => '',
                                'endtime' => '',
                                'status' => 0 //未使用
                            ]);

                        //发放佣金
                        $rs = \app\common\Order::collect($order,'fishpond');
                        if($rs['status'] == 0) continue;

                        //发送模板消息
                        $member = Db::name('member')->field('nickname,wxopenid')->where('id',$order['mid'])->find();
                        if($member['wxopenid']){
                            //模板消息
                            $tmplcontent = [];
                            $tmplcontentnew = [];
                            $tmplcontentnew['thing1'] = $order['proname'];
                            $tmplcontentnew['character_string2'] = $order['ordernum'];
                            $tmplcontentnew['thing6'] = $member['nickname']?:$order['linkman'];
                            $tmplcontentnew['time7'] = date('Y-m-d H:i',$order['endtime']);
                            $tourl = 'pagesB/fishpond/orderdetail?id='.$order['id'];
                            \app\common\Wechat::sendwxtmpl($order['aid'],$order['mid'],'tmpl_fishpond_expire',$tmplcontentnew,$tourl,$tmplcontent);
                        }
                    }
                }
            }
            Db::commit();
        }
    }

    //预约开始前通知
    private static function sendnotice_time(){
        if (getcustom('yuyue_before_starting')) {
            $admin = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
            if($admin){
                $time  = time();
                $stime = strtotime(date('Y-m-d H:i',$time));
                foreach($admin as $av){
                    $aid = $av['id'];
                    $orderlist = Db::name('yuyue_order')->where('aid',$av['id'])->where('status',1)->where('begintime','>=',$time)->whereRaw('sendnotice_time = 0 or (sendnotice_time>0 && sendnotice_time < '.$stime.')')->field('id,aid,bid,mid,ordernum,title,begintime,worker_id,sendnotice_time,yy_time,linkman,fwtype,title,linkman,tel,fwbid,area,area2,address')->select()->toArray();
                    if($orderlist){
                        foreach($orderlist as $order){
                            //现在与开始的时间差
                            $timecha = $order['begintime']-time();
                            //查询通知设置
                            $yyset = Db::name('yuyue_set')->where('aid',$order['aid'])->where('bid',$order['bid'])->field('serverbefore_notice,noticedata')->find();
                            if($yyset && $yyset['serverbefore_notice']>0 && !empty($yyset['noticedata'])){
                                $sendmember = $sendworker = false;
                                if($yyset['serverbefore_notice'] == 3){
                                    $sendmember = $sendworker = true;
                                }else if($yyset['serverbefore_notice'] == 1){
                                    if(!$order['mid']) continue;
                                    $sendmember = true;
                                }else if($yyset['serverbefore_notice'] == 2){
                                    if(!$order['worker_id']) continue;
                                    $sendworker = true;
                                }

                                $sendnotice = false;
                                $noticedata = json_decode($yyset['noticedata']);
                                foreach($noticedata as $nv){
                                    //时间差在一分钟内发送消息
                                    $cha = $timecha-$nv*60;
                                    if($cha<=60 && $cha >=-10){
                                        $sendnotice = true;
                                        break;
                                    }
                                }
                                unset($nv);

                                //发送消息
                                if($sendnotice && ($sendmember || $sendworker)){
                                    //预约地址
                                    $yyaddress = '';
                                    //到店
                                    if($order['fwtype'] == 1){
                                        if($order['bid']!=0){
                                            $business = Db::name('business')->where('id',$order['bid'])->field('id,aid,cid,name,logo,tel,address,sales,longitude,latitude,start_hours,end_hours,start_hours2,end_hours2,start_hours3,end_hours3,end_buy_status,invoice,invoice_type,province,city,district')->find();
                                            if($business){
                                                $yyaddress .= $business['province'].$business['city'].$business['district'].$business['address'];
                                            }
                                            
                                        }else{
                                            $set = getAdminSet($order['aid'], 'id,name,logo,desc,tel,province,city,district,address');
                                            if($set){
                                                $yyaddress .= $set['province'].$set['city'].$set['district'].$set['address'];
                                            }
                                        }
                                    //上门
                                    }else if($order['fwtype'] == 2){
                                        $yyaddress .= $order['area'].$order['address'];
                                    //到商家
                                    }else if($order['fwtype'] == 3){
                                        $fwbusines = Db::name('business')->where('id',$order['fwbid'])->where('status',1)->where('aid',$aid)->field('id,aid,name,logo,tel,linkman,linktel,province,city,district,address,latitude,longitude')->find();
                                        if($fwbusines){
                                            $yyaddress .= $fwbusines['province'].$fwbusines['city'].$fwbusines['district'].$fwbusines['address'];
                                        }
                                    }
                                    $begintime = $order['begintime']?date("Y年m月d日 H:i",$order['begintime']):'无';
                                    if($sendmember){
                                        //公众号
                                        $tmplcontentNew = [];
                                        $tmplcontentNew['thing16'] = $order['title']?$order['title']:'无';//预约项目
                                        $tmplcontentNew['time20']  = $begintime;//预约时间
                                        $tmplcontentNew['thing24'] = $yyaddress?$yyaddress:'无';//预约地址
                                        $tmplcontentNew['thing19'] = $order['linkman']?$order['linkman']:'无';//预约人
                                        $tmplcontentNew['time23']  = $order['begintime']?date("Y-m-d H:i",$order['begintime']):'无';//预约时间
                                        $rs = \app\common\Wechat::sendtmpl($aid,$order['mid'],'tmpl_yuyue_before_starting',[],m_url('yuyue/yuyue/orderlist', $aid),$tmplcontentNew);

                                        //小程序
                                        $tmplcontent = [];
                                        $tmplcontent['thing1']   = $order['title']?$order['title']:'无';//预约项目
                                        $tmplcontent['time3']    = $begintime;//预约时间
                                        $tmplcontent['thing4']   = $yyaddress?$yyaddress:'无';//预约地址
                                        $tmplcontent['thing11']  = $order['linkman']?$order['linkman']:'无';//预约人
                                        $tmplcontent['time12']   = $order['begintime']?date("Y-m-d H:i",$order['begintime']):'无';//预约时间
                                        \app\common\Wechat::sendwxtmpl($aid,$order['mid'],'tmpl_yuyue_before_starting','','yuyue/yuyue/orderlist',$tmplcontent);
                                        //短信通知
                                        $member = Db::name('member')->where('id',$order['mid'])->field('id,tel,wxopenid,mpopenid')->find();
                                        $rs = \app\common\Sms::send($aid,$member['tel']?$member['tel']:$order['tel'],'tmpl_yuyue_before_starting',['title'=>$order['title'],'ordernum'=>$order['ordernum'],'begintime'=>$begintime]);
                                    }
                                    if($sendworker){
                                        //查询服务人员绑定的用户
                                        $worker = Db::name('yuyue_worker')->where('id',$order['worker_id'])->where('aid',$order['aid'])->where('bid',$order['bid'])->field('id,aid,mid,tel')->find();
                                        if($worker && $worker['mid']){
                                            $wmember = Db::name('member')->where('id',$worker['mid'])->field('id,tel,wxopenid,mpopenid')->find();
                                            if($wmember){
                                                //公众号
		                                        $tmplcontentNew = [];
		                                        $tmplcontentNew['thing16'] = $order['title']?$order['title']:'无';//预约项目
		                                        $tmplcontentNew['time20']  = $begintime;//预约时间
		                                        $tmplcontentNew['thing24'] = $yyaddress?$yyaddress:'无';//预约地址
		                                        $tmplcontentNew['thing19'] = $order['linkman']?$order['linkman']:'无';//预约人
		                                        $tmplcontentNew['time23']  = $order['begintime']?date("Y-m-d H:i",$order['begintime']):'无';//预约时间
		                                        $rs = \app\common\Wechat::sendtmpl($aid,$worker['mid'],'tmpl_yuyue_before_starting',[],m_url('yuyue/yuyue/jdorderlist', $aid),$tmplcontentNew);

                                                //小程序
                                                $tmplcontent = [];
                                                $tmplcontent['thing1']   = $order['title']?$order['title']:'无';//预约项目
                                                $tmplcontent['time3']    = $begintime;//预约时间
                                                $tmplcontent['thing4']   = $yyaddress?$yyaddress:'无';//预约地址
                                                $tmplcontent['thing11']  = $order['linkman']?$order['linkman']:'无';//预约人
                                                $tmplcontent['time12']   = $order['begintime']?date("Y-m-d H:i",$order['begintime']):'无';//预约时间
                                                \app\common\Wechat::sendwxtmpl($aid,$worker['mid'],'tmpl_yuyue_before_starting','','yuyue/yuyue/jdorderlist',$tmplcontent);
                                                //短信通知
                                                $rs = \app\common\Sms::send($aid,$worker['tel']?$worker['tel']:$wmember['tel'],'tmpl_yuyue_before_starting',['title'=>$order['title'],'ordernum'=>$order['ordernum'],'begintime'=>$begintime]);
                                            }
                                        }
                                    }
                                    //更新发送时间
                                    Db::name('yuyue_order')->where('id',$order['id'])->update(['sendnotice_time'=>$stime]);
                                }

                            }
                        }
                        unset($order);
                    }
                    
                }
                unset($av);
            }
        }
    }

    //时间段自动完成
    private static function datetype1_autoendorder(){
        if (getcustom('yuyue_datetype1_autoendorder')) {
            $admin = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
            if($admin){
                foreach($admin as $av){
                    //筛选是时间段类型，且是自动完成类型，且预约完成时间大于0 且预约完成时间小等于现在时间
                    $orderlist = Db::name('yuyue_order')->where('aid',$av['id'])->where('status',2)->where('datetype',1)->where('datetype1_autoendorder',1)->where('yyendtime','>',0)->where('yyendtime','<=',time())->select()->toArray();
                    if($orderlist){
                        foreach($orderlist as $order){
                            if( $order['paytypeid']==4){
                                continue;
                            }
                            if($order['balance_price'] > 0 && $order['balance_pay_status']!=1){
                                continue;
                            }
                            if(getcustom('yuyue_apply') && $order['addmoney']>0 && $order['addmoneyStatus']!=1){
                                continue;
                            }

                            $psorder = Db::name('yuyue_worker_order')->where('id',$order['worker_orderid'])->where('worker_id',$order['worker_id'])->field('id,bid,worker_id,aid,status,ticheng')->find();
                            if(!$psorder || $psorder['status']!=2){
                                continue;
                            }

                            $rs = \app\common\Order::collect($order,'yuyue');
                            if($rs['status'] == 0) continue;

                            Db::name('yuyue_worker')->where('id',$order['worker_id'])->inc('totalnum')->update();
                            Db::name('yuyue_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time()]);
                            Db::name('yuyue_worker_order')->where('id',$psorder['id'])->update(['status'=>3,'endtime'=>time()]);
                            \app\common\YuyueWorker::addmoney($av['id'],$psorder['bid'],$order['worker_id'],$psorder['ticheng'],'服务提成');
                        }
                        unset($order);
                    }
                    
                }
                unset($av);
            }
        }
    }
	//自动关闭酒店订单
    private function closeHotelorder(){
        if(getcustom('hotel')) {
            $data = Db::name('hotel_order')->where('status',0)->select()->toArray();
            foreach ($data as $key => $value) {
                $closeTime = Db::name('hotel_set')->where('aid', $value['aid'])->value('autoclose');
                $text = \app\model\Hotel::gettext($value['aid']);
                if ($closeTime) {
                    $endtime = $value['createtime'] + $closeTime * 60;
                    if ($endtime > time()) {
                        continue;
                    }
					if($value['paytypeid']!=1 && $value['use_money']>0){
						/*$text = \app\model\Hotel::gettext($value['aid']);
						\app\common\Member::addmoney($value['aid'],$value['mid'],$value['use_money'],$text['酒店'].'订单超时未付款返还');*/
					}
                    //关闭订单 -1关闭
                    $res = Db::name('hotel_order')->where('id', $value['id'])->where('aid', $value['aid'])->where('mid', $value['mid'])->update(['status' => -1,'closetime'=>time()]);
                    if($res){
                        if(getcustom('member_upgradescore')){
                            //返回升级积分抵扣
                            if($value['upgradescore']>0 && $value['upgradescore_status'] == 1){
                                $params=['orderid'=>$value['id'],'ordernum'=>$value['ordernum'],'paytype'=>'hotel'];
                                \app\common\Member::addupgradescore($value['aid'],$value['mid'],$value['upgradescore'],$text['升级积分'].'抵扣返回，订单号: '.$value['ordernum'],$params);
                            }
                        }
                        //返回余额抵扣
                        if($value['use_money']>0 && $value['use_money_paystaus'] == 1){
                            \app\common\Member::addmoney($value['aid'],$value['mid'],$value['use_money'],t('余额').'抵扣返回，订单号: '.$value['ordernum']);
                        }
                    }
                }
            }
        }
    }

    //约课订单 核销超过X分钟未完成的订单
    private function hexiaoyuekeorder(){
        if(getcustom('yueke_extend')){
            Db::startTrans();
            $data = Db::name('yueke_study_record')->where('status',1)->select()->toArray();

            $currentTime = time();
            foreach ($data as $key => $record) {
                $hexiaotime = Db::name('yueke_set')->where('aid', $record['aid'])->value('autohexiao');
                $hexiaotime = $hexiaotime * 60;

                //核销超过X分钟未核销的订单
                $timeDiff = $currentTime - $record['start_study_time'];
                if ($timeDiff >= $hexiaotime) {

                    $order = Db::name('yueke_order')->where('id',$record['orderid'])->find();
                    //ogid: 学习记录id
                    $order['ogid'] = $record['id'];

                    //发放佣金
                    \app\common\Order::giveCommission($order,'yueke');

                    \app\common\YuekeWorker::addmoney($record['aid'],0,$record['workerid'],$record['workercommission'],t('教练',$record['aid']).'上课佣金');
                    if(getcustom('yueke_worker_parent')){
                        $worker = Db::name('yueke_worker')->where('aid',$record['aid'])->where('id',$record['workerid'])->find();
                        if($worker['parentid'] && $order['workerparentcommission']>0){
                            $worker_parent = Db::name('yueke_worker')->where('aid',$record['aid'])->where('id',$worker['parentid'])->find();
                            if($worker_parent){
                                \app\common\YuekeWorker::addmoney($record['aid'],0,$worker_parent['id'],$order['workerparentcommission'],'推荐'.t('教练',$record['aid']).'上课佣金');
                            }
                        }
                    }
                    // 更新状态为已核销
                    Db::name('yueke_study_record')->where('id', $record['id'])->update([
                        'status' => 2,
                        'iscommission' => 1,
                        'hx_time' => $currentTime
                    ]);

                    //修改订单状态
                    $update = [];

                    //判断本次是否是订单中最后一节课程
                    $usedKechengNum = $order['used_kecheng_num'] + 1;
                    $kechengNum = $order['total_kecheng_num'] - $order['refund_kecheng_num'] - $usedKechengNum;

                    if($kechengNum == 0){
                        $update['status'] = 3;
                    }
                    $update['used_kecheng_num'] = $usedKechengNum;
                    Db::name('yueke_order')->where('id',$record['orderid'])->update($update);
                }
            }
            Db::commit();
        }
    }

    //存在外部调用
    public function roomProductAutoOnline(){
        if(getcustom('h5zb')) {
            $config = include(ROOT_PATH . 'config.php');
            set_time_limit(0);
            ini_set('memory_limit', -1);
            if (input('param.key') != $config['authtoken']) die('error');
            for ($i = 0; $i < 6; $i++) {
                \app\custom\H5zb::roomProductAutoOnline();
                sleep(10);
            }
        }
    }

	//酒店自动新增房态房价
	private function addroomdays(){
		$hotellist = Db::name('hotel')->field('id,aid,yddatedays')->where('status',1)->select()->toArray();
		foreach($hotellist as $hotel){
			$maxenddate = time()+($hotel['yddatedays']-1)*86400;
			$roomlist =  Db::name('hotel_room')->where('aid',$hotel['aid'])->where('hotelid',$hotel['id'])->where('status',1)->select()->toArray();
			foreach($roomlist as $room){
				$roomprice = Db::name('hotel_room_prices')->where('aid',$hotel['aid'])->where('hotelid',$hotel['id'])->where('roomid',$room['id'])->where("unix_timestamp(datetime)>=".$maxenddate)->order('id desc')->find();
				if(!$roomprice){  //没有大于的新增
					$roompicenew = Db::name('hotel_room_prices')->where('aid',$hotel['aid'])->where('roomid',$room['id'])->order('id desc')->find();
					$maxenddate = time()+$hotel['yddatedays']*86400;
					if($roompicenew['datetime']){
						$enddate = strtotime($roompicenew['datetime']);
					}
					$days = round(($maxenddate-$enddate)/86400,0);
					\think\facade\Log::write('days:'.$days.'-----------------'.$room['id']);
					//自动创建 房态数据
					\app\model\Hotel::addroomdays($hotel['aid'],$hotel['id'],$room,$room['id'],$days,$enddate);
				}
			}
		}
	}

	//释放冻结
    private function releaseScoreFreeze(){
        $score_weishu_custom = getcustom('score_weishu');
        if(getcustom('yx_score_freeze')){
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach ($syssetlist as $set) {
                $aid = $set['aid'];
                $freeze_set = Db::name('score_freeze_set')->where('aid',$aid)->where('bid',0)->find();
                if(!$freeze_set['status'])continue;
                $releasedata = json_decode($freeze_set['releasedata'],true);
                $score_weishu = 0;
                if($score_weishu_custom){
                    $score_weishu = getAdminSet($aid, 'score_weishu');
                    $score_weishu = $score_weishu?$score_weishu:0;
                }
                Db::name('member')
                    ->where('aid', $aid)
                    ->where('score_freeze','>',0)
                    ->order('id desc')
                    ->chunk(10, function ($member_list) use ($freeze_set,$releasedata,$score_weishu){
                        foreach($member_list as $key => $member){
                            //会员冻结积分 小于 最小释放积分 不进行释放
                            $min_release_score = dd_money_format($freeze_set['min_release_score'],$score_weishu);
                            $member_score_freeze =  dd_money_format($member['score_freeze'],$score_weishu);
                            if($min_release_score > $member_score_freeze && $min_release_score > 0)continue;
                            $ratio = $releasedata[$member['levelid']];
                            $release_score = dd_money_format($member_score_freeze * $ratio *0.01,$score_weishu);
                            if($release_score > 0){                                                     
                                \app\common\Member::addscore($member['aid'],$member['id'],$release_score,'冻结每日释放','',0,'','',['is_release' =>1]);
                                \app\common\Member::addscorefree($member['aid'],$member['id'],$release_score*-1,'冻结每日释放','',0);
                                //增加释放记录
                                Db::name('score_freeze_release_log')->insertGetId([
                                    'aid' => $member['aid'],
                                    'bid' => 0,
                                    'mid' => $member['id'],
                                    'before' =>$member_score_freeze,
                                    'ratio' => $ratio,
                                    'score' => $release_score,
                                    'after' => dd_money_format($member_score_freeze - $release_score,$score_weishu),
                                    'createtime' => time(),
                                    'remark' => '冻结释放'
                                ]);
                            }
                        }
                    });
            }
        }
    }
    
    /**
     * 结算佣金 门店核销分润
     * @deprecated // 2.7.4废弃  2.7.7移除 不存在数据表mendian_coupon_commission_log
     * @return void
     */
    public function commissionFenrun(){

    }

    // 车辆到期提醒
    private function carManagement(){
    	$time = strtotime(date("Y-m-d"));
    	$car_set = Db::name('car_set')->where('1=1')->select()->toArray();
    	foreach ($car_set as $set) {
    		$aid = $set['aid'];
            $tel = getAdminSet($aid, 'tel');
    		// 提前通知
    		$tixingtime = $time + $set['day']*86400;

    		// 客户预约车险通知
    		$cars = Db::name('car')->where("aid=".$aid." and (baoxian_time=".$tixingtime." or baoxian_time=".$time.")")->order('id desc')->select()->toArray();
    		if($cars){
    			foreach ($cars as $key => $value) {
    				// 通知
					$tmplcontent_new = [];
					$tmplcontent_new['car_number6'] = trim($value['car_num']);
					$tmplcontent_new['phrase8'] = $value['truename'];
					$tmplcontent_new['time9'] = date("Y年m月d日",$value['baoxian_time']);
					$tmplcontent_new['phone_number4'] = $tel;
					\app\common\Wechat::sendtmpl($aid,$value['mid'],'tmpl_car_baoxian',[],m_url('pagesC/registervehicle/vehicleList',$aid),$tmplcontent_new);
    			}
			}

			// 车辆保养申请提醒
    		$cars = Db::name('car')->where("aid=".$aid." and (baoyang_time=".$tixingtime." or baoyang_time=".$time.")")->select()->toArray();
    		if($cars){
    			foreach ($cars as $key => $value) {
    				// 通知
					$tmplcontent_new = [];
					$tmplcontent_new['car_number1'] = trim($value['car_num']);
					$tmplcontent_new['time4'] = date("Y-m-d",$value['baoyang_time']);
					
					\app\common\Wechat::sendtmpl($aid,$value['mid'],'tmpl_car_baoyang',[],m_url('pagesC/registervehicle/vehicleList',$aid),$tmplcontent_new);
    			}
			}

			// 车辆年检申请提醒
    		$cars = Db::name('car')->where("aid=".$aid." and (nianjian_time=".$tixingtime." or nianjian_time=".$time.")")->select()->toArray();
    		if($cars){
    			foreach ($cars as $key => $value) {
    				// 通知
					$tmplcontent_new = [];
					$tmplcontent_new['thing4'] = $value['truename'];
					$tmplcontent_new['car_number1'] = trim($value['car_num']);
					$tmplcontent_new['time2'] = date("Y-m-d",$value['nianjian_time']);
					$tmplcontent_new['phone_number7'] = $tel;

					\app\common\Wechat::sendtmpl($aid,$value['mid'],'tmpl_car_nianjian',[],m_url('pagesC/registervehicle/vehicleList',$aid),$tmplcontent_new);
    			}
			}
    	}
    }

    //每分钟检测一次冻结资金有效期
    private function check_freeze_money(){
        if(getcustom('freeze_money')){
            Db::startTrans();
            $aids = Db::name('admin')->where('status',1)->column('id');
            foreach ($aids as $aid) {
                $res = \app\custom\MemberCustom::check_freeze_money($aid);
            }
            Db::commit();
        }

    }

    private function huifuFenzheng(){
        if(getcustom('pay_huifu_fenzhang')){
            //回调时huifu_log的paystatus =1在确认收货后，所以确认收货执行时，，查询不到不能执行分账，在此执行
            $tablename = ['maidan','shop'];
            if(getcustom('lot_device')){
                $tablename[] = 'lot_device';
            }
            $loglist = Db::name('huifu_log')->whereNotNull('fenzhangdata')->where('isfenzhang','in',[0,2])
                ->where('fz_errmsg_times','<=',3)
                ->where('pay_status',1)->where('tablename','in',$tablename)->select()->toArray();
            if($loglist){
                foreach($loglist as $key => $log){
                    $aid = $log['aid'];
                    $bid = $log['bid'];
                    $mid = $log['mid'];
                    $appinfo = \app\common\System::appinfo($aid,$log['platform']);

                    if($bid > 0){
                        $business = Db::name('business')->where('aid', $aid)->where('id', $bid)->field('huifu_id,huifu_business_status')->find();
                        if ($business['huifu_business_status'] == 1) {
                            $appinfo['huifu_id'] = $business['huifu_id'];//商户号

                            $huifuset = getSysset('huifuset','',1);
                            $huifuset = ['value' => $huifuset];
                            if (getcustom('pay_huifu_fenzhang_backstage')) {
                                //后台独立设置服务商
                                $huifuset_backstage = getAdminSet($aid, 'huifuset');
                                if ($huifuset_backstage) {
                                    $huifuset = ['value' => $huifuset_backstage];
                                }
                            }
                            if ($huifuset) {
                                $huifu_appinfo = json_decode($huifuset['value'], true);
                                $appinfo['huifu_sys_id'] = $huifu_appinfo['huifu_sys_id'];//渠道商的huifu_id
                                $appinfo['huifu_id'] = $business['huifu_id'];//商户的huifu_id
                                $appinfo['huifu_product_id'] = $huifu_appinfo['huifu_product_id'];
                                $appinfo['huifu_merch_private_key'] = $huifu_appinfo['huifu_merch_private_key'];
                                $appinfo['huifu_public_key'] = $huifu_appinfo['huifu_public_key'];
                            }
                        }
                    }
                    $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,$mid,'分账',$log['ordernum']);
                    $to_fenzhang = true;     //流程：查询未分账或者分账失败的数据，如果存在冻结=》查询交易详情，如果已解冻，更新表并进行分账，不存在冻结进行分账
                    if($log['fund_freeze_stat'] =='FREEZE'){
                        $to_fenzhang = false;
                        $res = $huifu->queryScanpay($log['hf_seq_id'],$log['huifu_id']);
                        writeLog('分账前查询:'.$log['hf_seq_id'], 'huifu');
                        writeLog(json_encode($res,JSON_UNESCAPED_UNICODE), 'huifu');
                        if($res['status'] ==1 && $res['data']['fund_freeze_stat'] =='UNFREEZE'){
                            $to_fenzhang = true;
                            Db::name('huifu_log')->where('aid',$aid)->where('id',$log['id'])->update(['fund_freeze_stat' => 'UNFREEZE', 'unfreeze_amt' => $res['data']['unfreeze_amt'],'unfreeze_time' => $res['data']['unfreeze_time']]);
                        }
                    }
                    if($to_fenzhang){
                        $huifu -> comfirmTrade($log);
                        //查找commission_record记录并更改
                        if( in_array($log['tablename'],['shop','maidan'])){
                           $orderid =  Db::name($log['tablename'].'_order')->where('aid',$log['aid'])->where('ordernum',$log['ordernum'])->value('id');
                           if($orderid){
                               Db::name('member_commission_record')->where('aid',$log['aid'])->where('orderid',$orderid)->where('type',$log['tablename'])->where('to_fenzhang',1)->where('status',0)->update(['status' => 1,'endtime' => time()]);
                           }
                        }
                    }
                }
            }
            
            //分账失败的 调用确认的接口 把金额延迟户转到基本户中
            $error_loglist = Db::name('huifu_log')->whereNotNull('fenzhangdata')->where('isfenzhang',2)
                ->where('fz_errmsg_times','>',3)
                ->where('pay_status',1)->where('tablename','in',$tablename)->select()->toArray();
            if($error_loglist){
                foreach($error_loglist as $log){
                    $aid = $log['aid'];
                    $bid = $log['bid'];
                    $mid = $log['mid'];
                    $appinfo = \app\common\System::appinfo($aid,$log['platform']);
                    if($bid > 0){
                        $business = Db::name('business')->where('aid', $aid)->where('id', $bid)->field('huifu_id,huifu_business_status')->find();
                        if ($business['huifu_business_status'] == 1) {
                            $appinfo['huifu_id'] = $business['huifu_id'];//商户号

                            $huifuset = getSysset('huifuset','',1);
                            if (getcustom('pay_huifu_fenzhang_backstage')) {
                                //后台独立设置服务商
                                $huifuset_backstage = getAdminSet($aid, 'huifuset');
                                if ($huifuset_backstage) {
                                    $huifuset = ['value' => $huifuset_backstage];
                                }
                            }
                            if ($huifuset) {
                                $huifu_appinfo = json_decode($huifuset['value'], true);
                                $appinfo['huifu_sys_id'] = $huifu_appinfo['huifu_sys_id'];//渠道商的huifu_id
                                $appinfo['huifu_id'] = $business['huifu_id'];//商户的huifu_id
                                $appinfo['huifu_product_id'] = $huifu_appinfo['huifu_product_id'];
                                $appinfo['huifu_merch_private_key'] = $huifu_appinfo['huifu_merch_private_key'];
                                $appinfo['huifu_public_key'] = $huifu_appinfo['huifu_public_key'];
                            }
                        }
                    }
                    $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,$mid,'交易确认',$log['ordernum']);
                    $log['fenzhangdata'] ='';
                    $log['fz_remark'] ='交易确认';
                    $huifu -> comfirmTrade($log);
                    if($log['tablename'] =='lot_device'){
                        $orderid =  Db::name('lot_device_order')->where('aid',$log['aid'])->where('ordernum',$log['ordernum'])->value('id');
                        if($orderid){
                            $commission_record_list =  Db::name('member_commission_record')->where('aid',$log['aid'])->where('orderid',$orderid)->where('type',$log['tablename'])->where('to_fenzhang',1)->where('status',0)->select()->toArray();
                            foreach ($commission_record_list as $commission_record){
                                $commission = $commission_record['commission'];
                                $levelid = 0;
                                \app\common\Member::addcommission($aid,$commission_record['mid'],$commission_record['frommid'],$commission,$commission_record['remark'],1,'fenxiao',$levelid,'',$commission_record['id']);
                                Db::name('member_commission_record')->where('aid',$log['aid'])->where('id',$commission_record['id'])
                                    ->update(['status' => 1,'endtime' => time()]);
                            }
                        }
                    }
                    Db::name('huifu_log')->where('aid',$log['aid'])->where('id',$log['id'])->update(['isfenzhang' => 4]);
                }
            }
            //确认交易，延迟户转基本户
            $trade_loglist = Db::name('huifu_log')->whereNotNull('fenzhangdata')->where('isfenzhang',1)
                ->where('pay_status',1)->where('tablename','in',$tablename)->where('is_comfirm_trade',0)->select()->toArray();
            if($trade_loglist){
                foreach($trade_loglist as $log){
                    //同一笔当天最多重试3次（失败不标记完成，资金仍留在延迟结算账户，次日继续重试）
                    if(intval(cache('huifu_confirm_fail_'.$log['aid'].'_'.$log['id'])) >= 3) continue;
                    $aid = $log['aid'];
                    $bid = $log['bid'];
                    $mid = $log['mid'];
                    $appinfo = \app\common\System::appinfo($aid,$log['platform']);
                    if($bid > 0){
                        $business = Db::name('business')->where('aid', $aid)->where('id', $bid)->field('huifu_id,huifu_business_status')->find();
                        if ($business['huifu_business_status'] == 1) {
                            $appinfo['huifu_id'] = $business['huifu_id'];//商户号

                            $huifuset = getSysset('huifuset','',1);
                            $huifuset = ['value' => $huifuset];
                            if (getcustom('pay_huifu_fenzhang_backstage')) {
                                //后台独立设置服务商
                                $huifuset_backstage = getAdminSet($aid, 'huifuset');
                                if ($huifuset_backstage) {
                                    $huifuset = ['value' => $huifuset_backstage];
                                }
                            }
                            if ($huifuset) {
                                $huifu_appinfo = json_decode($huifuset['value'], true);
                                $appinfo['huifu_sys_id'] = $huifu_appinfo['huifu_sys_id'];//渠道商的huifu_id
                                $appinfo['huifu_id'] = $business['huifu_id'];//商户的huifu_id
                                $appinfo['huifu_product_id'] = $huifu_appinfo['huifu_product_id'];
                                $appinfo['huifu_merch_private_key'] = $huifu_appinfo['huifu_merch_private_key'];
                                $appinfo['huifu_public_key'] = $huifu_appinfo['huifu_public_key'];
                            }
                        }
                    }
                    $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,$mid,'交易确认',$log['ordernum']);
                    $log['fenzhangdata'] ='';
                    $log['fz_remark'] ='交易确认';
                    $confirm_res = $huifu -> comfirmTrade($log);
                    if(!isset($confirm_res['status']) || $confirm_res['status'] != 1){
                        //交易确认（延迟户转基本户）失败：记录日志并重试，避免资金一直留在延迟结算账户；失败不标记完成，下一轮继续重试
                        $failkey = 'huifu_confirm_fail_'.$log['aid'].'_'.$log['id'];
                        $failnum = intval(cache($failkey)) + 1;
                        cache($failkey,$failnum,86400);
                        writeLog('交易确认失败:'.$log['ordernum'].' '.($confirm_res['msg'] ?? ''),'huifu');
                        continue;
                    }
                    Db::name('huifu_log')->where('aid',$log['aid'])->where('id',$log['id'])->update(['is_comfirm_trade' => 1]);
                    //延迟交易确认成功，资金已从延迟结算账户解冻，回写资金解冻状态
                    $this->setFundUnfreeze($log);
                }
            }
            
            //冻结状态兜底：汇付首条通道通知带FREEZE，账务通知才是最终状态，若通知缺失或已处理过的记录未同步到，状态会一直停在FREEZE，这里主动查询交易详情修正
            $freeze_loglist = Db::name('huifu_log')->where('pay_status',1)->where('fund_freeze_stat','FREEZE')
                ->where('createtime','>',time()-86400*180)
                ->field('id,aid,bid,mid,platform,tablename,ordernum,hf_seq_id,req_seq_id,req_date,huifu_id')
                ->order('id asc')->select()->toArray();
            if($freeze_loglist){
                $checknum = 0;
                foreach($freeze_loglist as $log){
                    $cachekey = 'huifu_freeze_ck_'.$log['id'];
                    if(cache($cachekey)) continue;
                    if($checknum >= 10) break;//每轮最多查10条，避免阻塞定时任务
                    $checknum++;
                    $appinfo = $this->getHuifuAppinfo($log);
                    if(empty($appinfo['huifu_sys_id']) || empty($appinfo['huifu_merch_private_key'])){
                        continue;
                    }
                    $huifu = new \app\custom\Huifu($appinfo,$log['aid'],$log['bid'],$log['mid'],'查询',$log['ordernum']);
                    $freeze_res = $huifu->queryScanpay($log['hf_seq_id'],$log['huifu_id']);
                    writeLog('冻结状态查询:'.$log['hf_seq_id'],'huifu');
                    writeLog(json_encode($freeze_res,JSON_UNESCAPED_UNICODE),'huifu');
                    if(isset($freeze_res['status']) && $freeze_res['status'] == 1){
                        cache($cachekey,1,86400*7);//查询成功，7天内不再重复查询同一笔
                        if(isset($freeze_res['data']['fund_freeze_stat']) && $freeze_res['data']['fund_freeze_stat'] == 'UNFREEZE'){
                            $freeze_update = ['fund_freeze_stat' => 'UNFREEZE'];
                            if(isset($freeze_res['data']['unfreeze_amt'])) $freeze_update['unfreeze_amt'] = $freeze_res['data']['unfreeze_amt'];
                            if(!empty($freeze_res['data']['unfreeze_time'])) $freeze_update['unfreeze_time'] = $freeze_res['data']['unfreeze_time'];
                            Db::name('huifu_log')->where('aid',$log['aid'])->where('id',$log['id'])->update($freeze_update);
                        }
                    }else{
                        cache($cachekey,1,3600);//查询失败，1小时后再试，避免失败被长期缓存
                    }
                    sleep(1);
                }
            }
            //延迟交易重确认兜底：延时交易的资金必须调用交易确认接口才会解冻结算，
            //历史上有"只确认了分账部分""确认调用失败却被标记已完成"的单子，这里再确认一次（不传分账串，按交易时的分账串处理），
            //已全部确认的会返回"已无未确认金额"（按成功处理），幂等安全；每轮最多10条，同一笔30天内只处理一次
            $delay_loglist = Db::name('huifu_log')->whereNotNull('fenzhangdata')
                ->where(function($query){
                    $query->where(function($q){
                        $q->where('isfenzhang',1)->where('is_comfirm_trade',1);
                    })->whereOr('isfenzhang',4);
                })
                ->where('pay_status',1)
                ->where('createtime','>',time()-86400*240)
                ->where('notify_data','like','%is_delay_acct":"1"%')
                ->field('id,aid,bid,mid,platform,tablename,ordernum,hf_seq_id,req_seq_id,req_date,huifu_id,remark,fenzhangdata,notify_data,isfenzhang,fund_freeze_stat')
                ->order('id asc')->select()->toArray();
            if($delay_loglist){
                $reconfirmnum = 0;
                foreach($delay_loglist as $log){
                    $cachekey = 'huifu_reconfirm_'.$log['id'];
                    if(cache($cachekey)) continue;
                    if($reconfirmnum >= 10) break;//每轮最多处理10条，避免阻塞定时任务
                    $reconfirmnum++;
                    cache($cachekey,1,86400*30);//30天内不再重复确认同一笔
                    $appinfo = $this->getHuifuAppinfo($log);
                    if(empty($appinfo['huifu_sys_id']) || empty($appinfo['huifu_merch_private_key'])){
                        continue;
                    }
                    $huifu = new \app\custom\Huifu($appinfo,$log['aid'],$log['bid'],$log['mid'],'交易确认',$log['ordernum']);
                    $old_isfenzhang = $log['isfenzhang'];
                    $log['fenzhangdata'] = '';
                    $log['fz_remark'] = '延迟交易重确认';
                    $reconfirm_res = $huifu->comfirmTrade($log);
                    writeLog('延迟交易重确认:'.$log['ordernum'].' '.json_encode($reconfirm_res,JSON_UNESCAPED_UNICODE),'huifu');
                    if(isset($reconfirm_res['status']) && $reconfirm_res['status'] == 1){
                        $this->setFundUnfreeze($log);
                        if($old_isfenzhang != 1){
                            //重确认只用于把剩余资金结算到基本户，取消分账的记录不能被改成已分账
                            Db::name('huifu_log')->where('aid',$log['aid'])->where('id',$log['id'])->update(['isfenzhang' => $old_isfenzhang]);
                        }
                    }
                    sleep(1);
                }
            }
        }
    }

    //延迟分账资金确认解冻后，回写资金解冻状态（汇付交易通知里部分渠道不返回fund_freeze_stat，列表需要该状态展示）
    private function setFundUnfreeze($log){
        $notifydata = !empty($log['notify_data']) ? json_decode($log['notify_data'],true) : [];
        $is_delay = (isset($notifydata['is_delay_acct']) && $notifydata['is_delay_acct'] == '1')
            || (isset($notifydata['delay_acct_flag']) && $notifydata['delay_acct_flag'] == 'Y');
        if(!$is_delay) return;   //实时交易不存在解冻
        if(isset($log['fund_freeze_stat']) && $log['fund_freeze_stat'] == 'UNFREEZE') return;
        Db::name('huifu_log')->where('aid',$log['aid'])->where('id',$log['id'])->update([
            'fund_freeze_stat' => 'UNFREEZE',
            'unfreeze_time' => date('YmdHis'),
        ]);
    }

    //按汇付记录组装商户配置（平台配置；独立收款的商户再取服务商配置）
    private function getHuifuAppinfo($log){
        $appinfo = \app\common\System::appinfo($log['aid'],$log['platform']);
        if($log['bid'] > 0){
            $business = Db::name('business')->where('aid', $log['aid'])->where('id', $log['bid'])->field('huifu_id,huifu_business_status')->find();
            if ($business['huifu_business_status'] == 1) {
                $appinfo['huifu_id'] = $business['huifu_id'];//商户号
                $huifuset = getSysset('huifuset','',1);
                $huifuset = ['value' => $huifuset];
                if (getcustom('pay_huifu_fenzhang_backstage')) {
                    //后台独立设置服务商
                    $huifuset_backstage = getAdminSet($log['aid'], 'huifuset');
                    if ($huifuset_backstage) {
                        $huifuset = ['value' => $huifuset_backstage];
                    }
                }
                if ($huifuset) {
                    $huifu_appinfo = json_decode($huifuset['value'], true);
                    $appinfo['huifu_sys_id'] = $huifu_appinfo['huifu_sys_id'];//渠道商的huifu_id
                    $appinfo['huifu_id'] = $business['huifu_id'];//商户的huifu_id
                    $appinfo['huifu_product_id'] = $huifu_appinfo['huifu_product_id'];
                    $appinfo['huifu_merch_private_key'] = $huifu_appinfo['huifu_merch_private_key'];
                    $appinfo['huifu_public_key'] = $huifu_appinfo['huifu_public_key'];
                }
            }
        }
        return $appinfo;
    }

    private function dealgiveorder(){
        if(getcustom('shop_giveorder')){
            $admin = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
            if($admin){
                foreach($admin as $av){
                    //查询有效时间
                    $validtime = getShopSet($av['id'],'giveorder_validtime');
                    $endtime = time()-$validtime*3600;
                    $orders = Db::name('shop_order')
                        ->where('aid',$av['id'])->where('status',1)->where('usegiveorder',1)->where('giveordermid',0)->where('paytime','<=',$endtime)
                        ->select()->toArray();
                    foreach($orders as $order){
                        \app\common\Order::dealShopOrderRefund($order,'赠送好友失败退还');
                    }
                }
                unset($av);
            }
        }
    }

    //新版商家转账自主查询
    private function auto_check_transfer(){
        try {
            //检测商家转账订单
            $wx_state_arr = [
                'ACCEPTED',//'转账已受理',
                'PROCESSING' ,// ' 转账处理中，转账结果尚未明确，如一直处于此状态，建议检查账户余额是否足够',
                'WAIT_USER_CONFIRM' ,// '待收款用户确认，可拉起微信收款确认页面进行收款确认',
                'TRANSFERING' ,// '转账结果尚未明确，可拉起微信收款确认页面再次重试确认收款',
                'CANCELING',//商户撤销请求受理成功，该笔转账正在撤销中
            ];
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $aid = $sysset['aid'];
                if($sysset['wx_transfer_type']!=1){
                    continue;
                }
                //余额提现查询
                $money_lists = Db::name('member_withdrawlog')->where('aid',$aid)->where('status', 4)->where('wx_state', 'in', $wx_state_arr)->select()->toArray();
                foreach ($money_lists as $log) {
                    try {
                        $paysdk = new WxPayV3($aid, $log['mid'], $log['platform'],1);
                        $rs = $paysdk->transfer_query($log['ordernum'],'member_withdrawlog',$log['id']);
                    } catch (\Exception $e) {
                        writeLog('auto_check_transfer异常: aid='.$aid.' mid='.$log['mid'].' table=member_withdrawlog id='.$log['id'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                    }
                }
                //佣金提现查询
                $money_lists = Db::name('member_commission_withdrawlog')->where('aid',$aid)->where('status', 4)->where('wx_state', 'in', $wx_state_arr)->select()->toArray();
                foreach ($money_lists as $log) {
                    try {
                        $paysdk = new WxPayV3($aid, $log['mid'], $log['platform'],1);
                        $rs = $paysdk->transfer_query($log['ordernum'],'member_commission_withdrawlog',$log['id']);
                    } catch (\Exception $e) {
                        writeLog('auto_check_transfer异常: aid='.$aid.' mid='.$log['mid'].' table=member_commission_withdrawlog id='.$log['id'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                    }
                }
                //商家提现查询
                $money_lists = Db::name('business_withdrawlog')->where('aid', $aid)->where('status', 4)->where('wx_state', 'in', $wx_state_arr)->select()->toArray();
                foreach ($money_lists as $log) {
                    try {
                        $mid = Db::name('admin_user')->where('aid', $aid)->where('bid', $log['bid'])->where('isadmin', 1)->value('mid');
                        $paysdk = new WxPayV3($aid, $mid, $log['platform'],1);
                        $rs = $paysdk->transfer_query($log['ordernum'],'business_withdrawlog',$log['id']);
                    } catch (\Exception $e) {
                        writeLog('auto_check_transfer异常: aid='.$aid.' mid='.($mid ?? 'lookup_failed').' table=business_withdrawlog id='.$log['id'].' bid='.$log['bid'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                    }
                }
                //服务提成提现查询
                $money_lists = Db::name('yuyue_worker_withdrawlog')->where('aid', $aid)->where('status', 4)->where('wx_state', 'in', $wx_state_arr)->select()->toArray();
                foreach ($money_lists as $log) {
                    try {
                        $mid = Db::name('yuyue_worker')->where('aid',$aid)->where('bid',$log['bid'])->where('id',$log['uid'])->value('mid');
                        $paysdk = new WxPayV3($aid, $mid, $log['platform'],1);
                        $rs = $paysdk->transfer_query($log['ordernum'],'yuyue_worker_withdrawlog',$log['id']);
                    } catch (\Exception $e) {
                        writeLog('auto_check_transfer异常: aid='.$aid.' mid='.($mid ?? 'lookup_failed').' table=yuyue_worker_withdrawlog id='.$log['id'].' uid='.$log['uid'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                    }
                }
                //配送员提现查询
                $money_lists = Db::name('peisong_withdrawlog')->where('aid', $aid)->where('status', 4)->where('wx_state', 'in', $wx_state_arr)->select()->toArray();
                foreach ($money_lists as $log) {
                    try {
                        $mid = Db::name('peisong_user')->where('aid',$aid)->where('id',$log['uid'])->value('mid');
                        $paysdk = new WxPayV3($aid, $mid, $log['platform'],1);
                        $rs = $paysdk->transfer_query($log['ordernum'],'peisong_withdrawlog',$log['id']);
                    } catch (\Exception $e) {
                        writeLog('auto_check_transfer异常: aid='.$aid.' mid='.($mid ?? 'lookup_failed').' table=peisong_withdrawlog id='.$log['id'].' uid='.$log['uid'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                    }
                }
                //门店提现查询
                $mendian_lists = Db::name('mendian_withdrawlog')->where('aid', $aid)->where('status', 4)->where('wx_state', 'in', $wx_state_arr)->select()->toArray();
                foreach ($mendian_lists as $log) {
                    try {
                        $paysdk = new WxPayV3($aid, $log['mid'], $log['platform'],1);
                        $rs = $paysdk->transfer_query($log['ordernum'],'mendian_withdrawlog',$log['id']);
                    } catch (\Exception $e) {
                        writeLog('auto_check_transfer异常: aid='.$aid.' mid='.$log['mid'].' table=mendian_withdrawlog id='.$log['id'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                    }
                }
                //约课教练提成提现查询
                if(getcustom('yueke') && getcustom('yueke_extend')){
                    $money_lists = Db::name('yueke_worker_withdrawlog')->where('aid', $aid)->where('status', 4)->where('wx_state', 'in', $wx_state_arr)->select()->toArray();
                    foreach ($money_lists as $log) {
                        try {
                            $mid = Db::name('yueke_worker')->where('aid',$aid)->where('bid',$log['bid'])->where('id',$log['uid'])->value('mid');
                            $paysdk = new WxPayV3($aid, $mid, $log['platform'],1);
                            $rs = $paysdk->transfer_query($log['ordernum'],'yueke_worker_withdrawlog',$log['id']);
                        } catch (\Exception $e) {
                            writeLog('auto_check_transfer异常: aid='.$aid.' mid='.($mid ?? 'lookup_failed').' table=yueke_worker_withdrawlog id='.$log['id'].' uid='.$log['uid'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                        }
                    }
                }

                //提现之外的微信打款，例：拼团失败红包
                $mendian_lists = Db::name('wx_transfer_order')->where('aid', $aid)->where('status', 1)->where('wx_state', 'in', $wx_state_arr)->select()->toArray();
                foreach ($mendian_lists as $log) {
                    try {
                        $paysdk = new WxPayV3($aid, $log['mid'], $log['platform'],1);
                        $rs = $paysdk->transfer_query($log['ordernum'],'wx_transfer_order',$log['id']);
                    } catch (\Exception $e) {
                        writeLog('auto_check_transfer异常: aid='.$aid.' mid='.$log['mid'].' table=wx_transfer_order id='.$log['id'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                    }
                }
            }
        }catch ( \Exception $e){
            writeLog('新版商家转账自主查询异常1：'.$e->getMessage(),'wx_pay_query');
        }catch (\ParseError $e) {
            // 专门处理语法错误
            writeLog('新版商家转账自主查询异常2：'.$e->getMessage(),'wx_pay_query');
        } catch (\Error $e) {
            // 处理其他错误
            writeLog('新版商家转账自主查询异常3：'.$e->getMessage(),'wx_pay_query');
        }
    }

    //新版商家转账自主查询免确认授权
    private function auto_check_transfer_auth(){
        try {
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $aid = $sysset['aid'];
                $money_lists = Db::name('wx_transfer_auth')->where('aid',$aid)
                    ->where('state', 'in',['WAIT_USER_CONFIRM','TAKING_EFFECT'])
                    ->select()->toArray();
                foreach ($money_lists as $log) {
                    try {
                        $paysdk = new WxPayV3($aid, $log['mid'], $log['platform'],1);
                        $res = $paysdk->query_auth($log['out_authorization_no']);
                    } catch (\Exception $e) {
                        writeLog('auto_check_transfer_auth异常: aid='.$aid.' mid='.$log['mid'].' table=member_withdrawlog id='.$log['id'].' ordernum='.$log['ordernum'].' msg='.$e->getMessage(), 'wx_pay_query');
                    }
                }

            }
        }catch ( \Exception $e){
            writeLog('新版商家转账自主查询异常1：'.$e->getMessage(),'wx_pay_query');
        }catch (\ParseError $e) {
            // 专门处理语法错误
            writeLog('新版商家转账自主查询异常2：'.$e->getMessage(),'wx_pay_query');
        } catch (\Error $e) {
            // 处理其他错误
            writeLog('新版商家转账自主查询异常3：'.$e->getMessage(),'wx_pay_query');
        }
    }

    private function dealforzengxcommission(){
        if(getcustom('member_forzengxcommission')){
            $admin = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
            if($admin){
                foreach($admin as $av){
                    $sendmonthtime = strtotime(date("Y-m"));
                    $logs = Db::name('member_forzengxcommissionlog')->where('aid',$av['id'])->where('status',0)->where('sendmonthtime','<',$sendmonthtime)->where('commission2','>',0)->where('sendmonth','>',0)->select()->toArray();
                    foreach($logs as $log){
                        $avgcommission = $log['avgcommission'];//每个月应发佣金

                        $updata = [];
                        if($log['sendmonth2']<$log['sendmonth']){
                            $sendmonth2 = $log['sendmonth2']+1;
                            if($sendmonth2>=$log['sendmonth']){
                                $avgcommission = $log['commission2'];
                                $updata['status'] = 1;
                            }else{
                                //如果平均每月发放佣金大于等于剩余佣金，则发放全部佣金，并结束佣金发放
                                if($avgcommission>=$log['commission2']){
                                    $avgcommission = $log['commission2'];
                                    $updata['status'] = 1;
                                }
                            }
                        }else{
                            if($avgcommission>=$log['commission2']){
                                $avgcommission = $log['commission2'];
                            }
                            $updata['status'] = 1;
                        }
                        $updata['sendmonthtime'] = $sendmonthtime;
                        $updata['updatetime'] = time();
                        $upsql = Db::name('member_forzengxcommissionlog')->where('id',$log['id'])->where('sendmonthtime','<',$sendmonthtime)->dec('commission2',$avgcommission)->inc('sendmonth2',1)->update($updata);
                        if($upsql && $avgcommission>0){
                            \app\common\Member::addcommission($log['aid'],$log['mid'],0,$avgcommission,t('佣金').'解冻增加',1,'member_forzengxcommissionlog',0,0,$log['id']);
                        }
                    }
                }
                unset($av);
            }
        }
    }

    /**
     * 统一发送微信模版消息
     * @author: liud
     * @time: 2025/2/22 下午2:41
     */
    private function sendWechatTmpl(){
        $data = Db::name('wechat_send_tmpl_data')->where('status',0)->select()->toArray();
        if($data){
            foreach($data as $v){
                if(!$v['updatetime']){
                    $tmpl_content = $v['tmpl_content'] ? json_decode($v['tmpl_content'],true) : '';
                    $tmpl_content_new = $v['tmpl_content_new'] ? json_decode($v['tmpl_content_new'],true) : '';
                    $m_url = $v['m_url'] ? m_url($v['m_url'],$v['aid']) : '';

                    if($v['type'] == 'sendhttmpl'){
                        \app\common\Wechat::sendhttmpl($v['aid'],$v['bid'],$v['tmpl_name'],$tmpl_content,$m_url,$v['mdid'],$tmpl_content_new);
                    }
                    else if($v['type'] == 'sendhtwxtmpl'){
                        \app\common\Wechat::sendhtwxtmpl($v['aid'],$v['bid'],$v['tmpl_name'],$tmpl_content,$v['m_url'],$v['mdid']);
                    }
                    else if($v['type'] == 'sendtmpl'){
                        \app\common\Wechat::sendtmpl($v['aid'],$v['mid'],$v['tmpl_name'],$tmpl_content,$m_url,$tmpl_content_new);
                    }
                    else if($v['type'] == 'sendwxtmpl'){
                        \app\common\Wechat::sendwxtmpl($v['aid'],$v['mid'],$v['tmpl_name'],$tmpl_content,$v['m_url'],$tmpl_content_new);
                    }

                    Db::name('wechat_send_tmpl_data')->where('id',$v['id'])->update(['status' => 1,'updatetime' => time()]);
                }
            }
        }
    }

    /**
     * 推三返一循环后产生的佣金每天发放
     * @author: liud
     * @time: 2025/2/25 上午9:23
     */
    private function inviteCashbackCommissionDay()
    {
        if(getcustom('yx_invite_cashback_commission_day')){
            $startOfDay = strtotime(date('Y-m-d'));

            $data = Db::name('member_invite_cashback_log')->where('status',0)->where('back_commission_day','>',0)->where('allcommission','>',0)->where('back_commission_lasttime','<',$startOfDay)->select()->toArray();

            if($data){
                foreach($data as $v){
                    if($v['back_commission'] < $v['allcommission']){
                        //计算每天要发放多少
                        $mtff = round(bcdiv($v['allcommission'],$v['back_commission_day'],3),2);

                        //计算还有多钱没发
                        $mfdeq = bcsub($v['allcommission'],$v['back_commission'],2);

                        if($mfdeq < $mtff){
                            $mtff = $mfdeq;
                        }

                        $zz = bcadd($v['back_commission'],$mtff,2);
                        if($zz <= $v['allcommission']){
                            $gname = Db::name('shop_product')->where('aid',$v['aid'])->where('id',$v['proid'])->value('name') ?? '';
                            //发放
                            $remark =  '商品'.$gname.'邀请返还，每日返还进度：'.$zz.'/'.$v['allcommission'];
                            \app\common\Member::addcommission($v['aid'],$v['mid'],$v['order_mid'],$mtff,$remark);

                            $update = [];
                            $update['back_commission_lasttime'] = time();
                            $update['back_commission'] = $zz;

                            if($zz == $v['allcommission']){
                                //已发放完修改状态
                                $update['status'] = 1;
                            }

                            Db::name('member_invite_cashback_log')->where('aid',$v['aid'])->where('id',$v['id'])->where('status',0)->update($update);
                        }
                    }
                }
            }
        }
    }
    
    //佣金转零钱通
    private function commissionToLingqiantongDay($time=0,$doaid=0)
    {
        if(getcustom('yx_commission_to_lingqiantong',$doaid)){
            Db::startTrans();
            try {
                \app\custom\CommissionLingqiantong::commissionToLingqiantongDay($time);
                Db::commit();    
            } catch (\Exception $e) {
                Db::rollback();
                Log::write("消费补贴活动: ".$e->getMessage());
            }
        }
    }

    private function shopOrderExcelCountpay()
    {
        if(getcustom('shop_order_excel_countpay')){
            //读取配置
            $admins = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
            if($admins){
                foreach($admins as $av){
                    //统计平台订单
                    $countpays = $this->shopOrderExcelCountpay2($av['id'],0);

                    //统计商户订单
                    $blist = Db::name('business')->where('aid',$av['id'])->field('id')->select()->toArray();
                    if($blist){
                        foreach($blist as $bv){
                            $this->shopOrderExcelCountpay2($av['id'],$bv['id']);
                        }
                    }
                }
            }
        }
    }

    private function shopOrderExcelCountpay2($aid,$bid=0){
        if(getcustom('shop_order_excel_countpay')){
            //统计前一天已支付的订单
            $where = [];
            $where[] = ['order.aid','=',$aid];
            $where[] = ['order.bid','=',$bid];
            $where[] = ['order.status','>=',1];
            $where[] = ['order.status','<=',3];

            $endtime = strtotime(date("Y-m-d"));
            $where[] = ['order.paytime','<',$endtime];
            $orders = Db::name('shop_order')->alias('order')
                ->leftJoin('member member','member.id=order.mid')
                ->where($where)->field('order.*')->select()->toArray();

            $countpays = ['countxianjin'=>0,'countscore'=>0,'countmoney'=>0,'countcostPrice'=>0];
            if($orders){
                foreach($orders as $k=>$vo){
                    $totalprice = $vo['totalprice'];
                    //统计实际支付（如微信、支付宝）
                    if($vo['paytypeid'] == 1 || empty($vo['paytypeid'])){
                        $totalprice = 0;
                    }else{
                        if($vo['combine_money'] && $vo['combine_money']>0){
                            $totalprice -= $vo['combine_money'];
                        }
                    }
                    $countpays['countxianjin'] += round($totalprice,2);

                    $countpays['countscore'] += $vo['scoredkscore'];

                    $money = 0;
                    if($vo['combine_money'] && $vo['combine_money']>0){
                        $money += $vo['combine_money'];
                    }else{
                        if($vo['paytypeid'] == 1){
                            $money += $vo['totalprice'];
                        }
                    }
                    if($vo['dec_money'] && $vo['dec_money']>0){
                        $money += $vo['dec_money'];
                    }
                    $countpays['countmoney'] += $money;

                    $cost_price = 0;
                    $oglist = Db::name('shop_order_goods')->where('orderid',$vo['id'])->field('id,cost_price')->select()->toArray();
                    foreach($oglist as $og){
                        if(!empty($og['cost_price'])){
                            $cost_price += $og['cost_price'];
                        }
                    }
                    unset($og);
                    $countpays['countcostPrice'] +=  $cost_price;
                }
            }

            //查询记录
            $countpay = Db::name('shop_order_countpay')->where('aid',$aid)->where('bid',$bid)->find();
            if($countpay){
                $countpays['updatetime'] = time();
                Db::name('shop_order_countpay')->where('id',$countpay['id'])->update($countpays);
            }else{
                $countpays['aid'] = $aid;
                $countpays['bid'] = $bid;
                $countpays['createtime'] = time();
                Db::name('shop_order_countpay')->insert($countpays);
            }
        }
    }

    private function memberTagAgeGiveScore($aid){
        if(getcustom('member_tag_age')){
            return 1;
            //查询所有有标签的会员
            if($m_arr = Db::name('member')->where('aid',$aid)->whereNotNull('tags')->field('id,score,tags,tag_age_score')->select()->toArray()){
                foreach ($m_arr as $v){
                    if($v['tags']){
                        $tags = explode(',',$v['tags']);
                        if($tags){

                            //排序大的先处理
                            $sort_tags = Db::name('member_tag')->where('aid',$aid)->where('id','in',$tags)->order('sort desc')->select()->toArray();

                            foreach ($sort_tags as $tag_info){
                                //获取每个月赠送的积分
                                //$tag_info = Db::name('member_tag')->where('aid',$aid)->where('id',$vv)->where('give_score','>',0)->field('id,name,give_score,give_score_cover')->find();
                                if($tag_info){
                                    if($tag_info['give_score_cover'] == 0){//每月积分不覆盖

                                        //如果赠送的积分大于0
                                        if($tag_info['give_score'] > 0){
                                            \app\common\Member::addscore($aid,$v['id'],$tag_info['give_score'],'会员标签['.$tag_info['name'].']每月赠送','',0,$tag_info['id']);

                                            //增加年龄标签赠送的积分字段
                                            $tag_age_score = $v['tag_age_score'] + $tag_info['give_score'];
                                            Db::name('member')->where('aid',$aid)->where('id',$v['id'])->update(['tag_age_score'=>$tag_age_score]);
                                        }

                                    }else{//每月积分覆盖
                                        //先减剩余积分
                                        if($v['score'] > 0){
                                            \app\common\Member::addscore($aid,$v['id'],-$v['score'],'会员标签['.$tag_info['name'].']每月赠送前清空上月积分余量','',0,$tag_info['id']);
                                        }

                                        if($tag_info['give_score'] > 0){
                                            //增加积分记录
                                            \app\common\Member::addscore($aid,$v['id'],$tag_info['give_score'],'会员标签['.$tag_info['name'].']每月赠送','',0,$tag_info['id']);
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    private function everyDayCheckTagAge($aid){
        if(getcustom('member_tag_age')){
            //查询所有有标签的会员
            if($m_arr = Db::name('member')->where('aid',$aid)->whereNotNull('tags')->field('id,tags,tag_age_score')->select()->toArray()){
                foreach ($m_arr as $v){
                    if($v['tags']){
                        $tags = explode(',',$v['tags']);
                        if($tags){
                            foreach ($tags as $kk => $vv){
                                //获取年龄标签
                                $tag_info = Db::name('member_tag')->where('aid',$aid)->where('id',$vv)->where('tag_age_type',1)->field('id,name,pid')->find();
                                if($tag_info){
                                    $pid = null;
                                    if($tag_info['pid'] > 0){
                                        $pid = $tag_info['pid'];
                                    }elseif ($tag_info['pid'] == 0){
                                        $pid = $tag_info['id'];
                                    }

                                    if($pid){
                                        //获取这个年龄标签组的所有子标签
                                        if($zi_tag = Db::name('member_tag')->where('aid',$aid)->where('pid',$pid)->where('status',1)->order('sort desc')->select()->toArray()){
                                            //获取申请单里最新的一条记录获取出生日期
                                            $birthday = Db::name('member_tag_age_apply_order')->where('aid',$aid)->where('mid',$v['id'])->where('tag_id',$pid)->where('status',1)->order('id desc')->value('birthday');
                                            if($birthday){
                                                // 获取年龄(岁)计算两个时间戳之间的差异（秒）
                                                $ageInSeconds = strtotime(date('Y-m-d')) - strtotime($birthday);

                                                // 将秒转换为年（考虑到不是每一年都是365天，这里使用更精确的方法）
                                                $ageInYears = floor($ageInSeconds / (60 * 60 * 24 * 365.25)); // 使用365.25考虑到闰年

                                                if($ageInYears){
                                                    foreach ($zi_tag as $vt) {
                                                        if ($ageInYears >= $vt['age_type_start'] && $ageInYears <= $vt['age_type_end']) {
                                                            if($vt['id'] != $vv) {
                                                                unset($tags[$kk]);
                                                                $tags[] = $vt['id'];
                                                                break;
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                            //更新标签
                            Db::name('member')->where('aid',$aid)->where('id',$v['id'])->update(['tags' => implode(',',$tags)]);
                        }
                    }
                }
            }
        }
    }

    //国补回退资格
    private function backQualification(){
        if(getcustom('product_chinaums_subsidy')){
            $list = Db::name('chinaums_subsidy_apply')->where('status',1)->select()->toArray();
            $closeSet = [];
            foreach ($list as $key => $val){
                if(!$closeSet[$val['aid']]){
                    $closeSet[$val['aid']] = Db::name('chinaums_subsidy_set')->where('aid',$val['aid'])->value('back_expire_duration');
                }
                if($val['createtime'] + $closeSet[$val['aid']]*60 > time()) continue;

                $subsidy = new \app\custom\ChinaumsSubsidy($val['aid']);
                $res = $subsidy->qualificationAlter($val);
                if($res['respCode'] != '000000'){
                    Log::write('资格回退失败：【id:'.$val['id'].'】');
                    continue;
                }
                Db::name('chinaums_subsidy_apply')->where('id',$val['id'])->update(['status'=>0,'auth_code' => '']);
            }
        }
    }

    //查询商户进件状态
    private function saveJinjianStatus(){
        if(getcustom('mobile_business_jinjian')){
            try {
                $pageSize = 100;
                $page = 1;
                $notStatus = ['99','APPLYMENT_STATE_FINISHED'];
                do {
                    $list = Db::name('business_apply_jinjian')->where('status','not in',$notStatus)->page($page, $pageSize)->select()->toarray();
                    foreach ($list as $record) {
                        Db::name('business_apply_jinjian')->lock(true)->find($record['id']);
                        if(empty($record['applyment_id'])) continue;
                        try {
                            if($record['type'] == 1){
                                // 微信进件
                                $wxApplyment = new \app\custom\WxpayJinjian();
                                $resAppinfo = $wxApplyment->getappinfo($record['aid']);
                                if(!isset($resAppinfo['status'])){
                                    $wxRes = $wxApplyment->queryApplyment($record['applyment_id']);
                                    if(isset($wxRes['applyment_id'])){
                                        $statusMap = [
                                            'APPLYMENT_STATE_EDITTING' => '编辑中',
                                            'APPLYMENT_STATE_AUDITING' => '审核中',
                                            'APPLYMENT_STATE_REJECTED' => '已驳回',
                                            'APPLYMENT_STATE_TO_BE_CONFIRMED' => '待账户验证',
                                            'APPLYMENT_STATE_TO_BE_SIGNED' => '待签约',
                                            'APPLYMENT_STATE_SIGNING' => '开通权限中',
                                            'APPLYMENT_STATE_FINISHED' => '已完成',
                                            'APPLYMENT_STATE_CANCELED' => '已作废',
                                        ];

                                        $update = [
                                            'mchid_id' => $wxRes['sub_mchid'] ?? '',
                                            'status' => $wxRes['applyment_state'] ?? '',
                                            'status_msg' => $statusMap[$wxRes['applyment_state']] ?? '',
                                            'reason' => isset($wxRes['audit_detail']) ? implode(';', array_column($wxRes['audit_detail'], 'reject_reason')) : ''
                                        ];

                                        if(empty($record['sign_url_qrcode']) && !empty($wxRes['sign_url'])){
                                            $update['sign_url_qrcode'] = createqrcode($wxRes['sign_url'], '', $record['aid']);
                                            $update['sign_url'] = $wxRes['sign_url'];
                                        }

                                        //绑定商户号
                                        if($wxRes['applyment_state'] == 'APPLYMENT_STATE_FINISHED' && $record['bid'] > 0){
                                            Db::name('business')->where('id', $record['bid'])->update([
                                                'wxpayst' => 1,
                                                'wxpay_submchid' => $wxRes['sub_mchid']
                                            ]);
                                        }

                                        Db::name('business_apply_jinjian')->where('id',$record['id'])->update($update);
                                    }
                                }
                            }elseif($record['type'] == 2){
                                // 支付宝进件
                                $aliRes = \app\custom\AlipayJinjian::queryApplyment($record['aid'], $record['applyment_id']);
                                if($aliRes['status'] == 0) continue;

                                $obj = $aliRes['data'] ?? [];
                                $statusMap = [
                                    'CREATE' => '已发起二级商户确认',
                                    'SKIP' => '无需确认',
                                    'FAIL' => '签约失败',
                                    'NOT_CONFIRM' => '商户未确认',
                                    'FINISH' => '签约完成'
                                ];

                                $update = [
                                    'mchid_id' => $obj->smid ?? '',
                                    'status' => $obj->status ?? '',
                                    'status_msg' => $statusMap[$obj->sub_confirm] ?? '',
                                    'reason' => implode(';', array_filter([
                                        $obj->kf_audit_memo ?? '',
                                        $obj->kz_audit_memo ?? '',
                                        $obj->reason ?? ''
                                    ]))
                                ];

                                if(empty($record['sign_url_qrcode']) && isset($obj->sub_sign_qr_code_url)){
                                    $update['sign_url_qrcode'] = createqrcode($obj->sub_sign_qr_code_url, '', $record['aid']);
                                    $update['sign_url'] = $obj->sub_sign_qr_code_url;
                                }

                                Db::name('business_apply_jinjian')->where('id',$record['id'])->update($update);
                            }
                        } catch (\Exception $e) {
                            Log::write("进件处理异常[ID:{$record['id']}]: ".$e->getMessage());
                            continue;
                        }
                    }
                    $page++;
                } while(!empty($list));
            } catch (\Exception $e) {
                Log::write("进件状态查询全局异常: ".$e->getMessage());
            }
        }
    }

    //关闭后台短信登录
    public function closeSmsLogin(){
        if(getcustom('admin_login_sms_verify')){
            $config = include(ROOT_PATH.'config.php');
            set_time_limit(0);
            ini_set('memory_limit', -1);
            if(input('param.key')!=$config['authtoken']) die('error');
            try {
                $webinfo = getSysset('webinfo');
                if(!isset($webinfo['sms_login'])){
                    echo'error';
                    die();
                }
                $webinfo['sms_login'] = 0; //关闭
                $jsonWebinfo = json_encode($webinfo);
                $res = setSysCache('webinfo', 'sysset',['value'=>$jsonWebinfo]);
                if($res === false){
                    throw new Exception('数据库更新失败');
                }
                echo 'success';
            } catch (\Exception $e) {
                // 发生异常时输出错误信息
                echo 'Error: '. $e->getMessage();
            }
        }
    }
    //会员关系解绑
    private function memberPidReset(){
        if(getcustom('member_pid_reset')){
            $aids = Db::name('admin_set')->where('member_pid_reset',1)->column('aid');
            foreach ($aids as $aid) {
                Db::name('member')->where('aid',$aid)->update(['pid'=>0,'pid_origin'=>'']);
            }
        }
    }
    //购物返现 每天释放
    private function cashbackEverydayRelease(){
        if(getcustom('yx_cashback_addup_return')){
            $syssetlist = Db::name('admin_set')->where('1=1')->field('id,aid')->select()->toArray();
//           $syssetlist = Db::name('admin_set')->where('aid',32)->field('id,aid')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $aid = $sysset['aid'];
                //每日释放待返金额
                $cashback_sysset = Db::name('cashback_sysset')->where('aid',$aid)->find();
                $cashback_start_money =  $cashback_sysset['start_money'];
                $cashback_everyday_ratio = $cashback_sysset['everyday_ratio'];
				$cashback_everyday_ratio_data = [];
				$recycleType = 1; //1 先发放后回收 2 先回收后发放
				if(getcustom('yx_cashback_category_addup_return')){
					if($cashback_sysset['send_condition']){
						$cashback_everyday_ratio_data = $cashback_sysset['everyday_ratio_data'] ? json_decode($cashback_sysset['everyday_ratio_data'], true) : [];
					}
					$recycleType = $cashback_sysset['back_send_sort'];
				}
				if($recycleType == 2){
					$this->cashbackUnclaimedRecycle($aid);
				}
                if($cashback_everyday_ratio > 0 || $cashback_everyday_ratio_data){
                    $addup_list = Db::name('cashback_addup')->where('aid',$aid)->where('back_price','>',$cashback_start_money)->select()->toArray();
                    if($addup_list){
                        foreach ($addup_list as $key=>$addup){
							if(getcustom('yx_cashback_category_addup_return')){
								if($cashback_everyday_ratio_data){
									$levelid = Db::name('member')->where('id',$addup['mid'])->value('levelid');
									$levelRatio = $cashback_everyday_ratio_data[$levelid] ?? 0;
									if ($levelRatio > 0) {
										$cashback_everyday_ratio = $levelRatio;
									} elseif ($cashback_everyday_ratio <= 0) {
										continue;
									}
								}
							}
                            $weishu = 2;
                            if(getcustom('yx_cashback_everyday_weishu',$aid)){
                                $weishu = 5;
                            }
                            $back_money =  dd_money_format($addup['back_price'] *  $cashback_everyday_ratio * 0.01,$weishu);
                            //到停止线的数值
                            $diff_money = dd_money_format($addup['back_price']-$back_money,$weishu);//100-20 80
                            if($diff_money < $cashback_start_money){
                                $back_money =  dd_money_format( $addup['back_price']-  $cashback_start_money,$weishu);
                            }
                            $money_weishu = 2;
                            if($cashback_sysset['back_type'] ==1){
                                if(getcustom('member_money_weishu',$aid)){
                                    $money_weishu = getAdminSet($aid, 'member_money_weishu');
                                }
                            } else if($cashback_sysset['back_type'] == 2){
                                if(getcustom('fenhong_money_weishu',$aid)){
                                    $money_weishu = getAdminSet($aid, 'fenhong_money_weishu');
                                }
                            } else if($cashback_sysset['back_type'] == 3){
                                $money_weishu = 0;
                                if(getcustom('score_weishu',$aid)){
                                    $money_weishu = getAdminSet($aid, 'score_weishu');
                                }
                            }
                            $back_money = dd_money_format($back_money,$money_weishu);

                            if($back_money > 0){
                                $insert = [
                                    'aid' => $aid,
                                    'mid' => $addup['mid'],
                                    'back_price' => $addup['back_price'],
                                    'ratio' => $cashback_everyday_ratio,
                                    'money' => $back_money,
                                    'status' => 0,
                                    'createtime' => time()
                                ];
                                Db::name('cashback_addup_record')->insert($insert);
                                //待返金额变动记录
                                \app\custom\OrderCustom::cashbackAddup($aid,$addup['mid'],0,$back_money * -1,'每日释放',$weishu);
                            }
                        }
                    }
                }
				if($recycleType == 1){
					$this->cashbackUnclaimedRecycle($aid);
				}
            }
        }
    }
    //叠加记录 过期
	private function cashbackUnclaimedRecycle($aid){
		if(getcustom('yx_cashback_addup_return')){
			//每日过期未领取的，一天一执行，今天之前的不领取的过期
			$todaytime = strtotime(date('Y-m-d 00:00:01',time()));
			$record_list = Db::name('cashback_addup_record')->where('aid',$aid)->where('status',0)->where('createtime','<',$todaytime)->where('type',0)->select()->toArray();
			if($record_list){
				foreach ($record_list as $rkey=>$record){
					//设置过期
					Db::name('cashback_addup_record')->where('id',$record['id'])->update(['expiretime' => time(),'status' => 2]);
					//返还待返金额
					\app\custom\OrderCustom::cashbackAddup($aid,$record['mid'],0,$record['money'],'过期返还');
				}
			}
			//类型是自定义时间返回时
            $record_list2 =  Db::name('cashback_addup_record')->where('aid',$aid)->where('status',0)->where('createtime','<',$todaytime)->where('type',1)->select()->toArray();
            if($record_list2){
                foreach ($record_list2 as $rkey2=>$record2){
                    //设置过期
                    Db::name('cashback_addup_record')->where('id',$record2['id'])->update(['expiretime' => time(),'status' => 2]);
//                    //设置过期，然后再新增一条新的 返现时间-自定义-手动领取时，第二天不过期，设定天数后再过期  
                    $new_record = [
                        'aid' => $record2['aid'],
                        'mid' => $record2['mid'],
                        'back_price' =>$record2['back_price'],
                        'ratio' => $record2['ratio'],
                        'money' => $record2['money'],
                        'type' => $record2['type'],
                        'back_type' => $record2['back_type'],
                        'status' => 0,
                        'createtime' => time()
                    ];
                    Db::name('cashback_addup_record')->insert($new_record);
                }
            }
		}
	}

	//美团定时订单
    private function meituanOrder(){
		if(getcustom('meituan_xinyoujie')) {
			$now    = date('Y-m-d H:i:s');
			$orders = Db::name('meituan_order')->where('pay_end_date', '<', $now)->where('status', 1)->select()->toArray();
			foreach ($orders as $order) {
				$mt  = new \app\custom\Meituan($order['aid']);
				$res = $mt->cancelOrder($order['order_info_id']);
				if ($res['status'] == 1) {
					Db::name('meituan_order')->where('id', $order['id'])->update(['status' => -1,'closetime'=>time()]);
				} else {
					Log::write([
						'title'   => '美团订单取消失败',
						'message' => $res['msg'],
						'order'   => $order['id']
					]);
				}
			}
		}
	}

	//推荐商家奖励 是否达到奖励条件
    //sendtype 发放类型 0:单一类型执行，
    private function recommendApplyBusiness(){
        if(getcustom('member_recommend_apply_business')){
            //定时每天任务，需要读取昨天时间的设置
            $currentTime = strtotime(date("Y-m-d"));
            $yesterday = strtotime('-1 day',$currentTime);
            $activity = Db::name('recommend_apply_business')->where('status',1)->where('start_time', '<=', $yesterday)->where('end_time', '>=', $yesterday)->select()->toArray();
            $independent = [];
            foreach ($activity as $key => $val){
                if (empty($val['start_time']) && empty($val['open_days'])) {
                    writeLog($val['aid'].'：未设置活动时间','recommend_apply_business');
                    continue;
                }
                if(getcustom('business_agent_referrer_independent')){
                    if(!$independent[$val['aid']]){
                        $independent[$val['aid']] = getBusinessSysset($val['aid'], 'referrer_independent');
                    }
                }
                if(empty($val['levelids'])) {
                    writeLog($val['aid'].'：未设置参与等级','recommend_apply_business');
                    continue;
                }
                $levelData = explode(',',$val['levelids']);

                $type = 0;//类型 0:单一类型 1：阶梯类型
                if(getcustom('member_recommend_apply_business_stagereward')){
                    $type = $val['type']??0;
                }

                //查询符合条件的商户
                $end_time = strtotime(date("Y-m-d"),$val['end_time']);
                $end_time2= strtotime('+1 day',$end_time);
                $businessList = Db::name('business')->where('aid',$val['aid'])->where('createtime', '>=', $val['start_time'])->where('createtime','<',$end_time2)->where('status',1)->select()->toArray();
                foreach ($businessList as $business) {

                    //类型 0:单一类型 1：阶梯类型
                    if($type == 0){
                        $logwhere = '1=1';
                        if(getcustom('member_recommend_apply_business_stagereward')){
                            $logwhere = 'rewardtype = 0';
                        }
                        //查看是否发放
                        $log = Db::name('recommend_apply_business_log')->where('aid',$business['aid'])->where('invite_bid',$business['id'])->where('condition',2)->where($logwhere)->find();
                        if($log) {
                            writeLog($val['aid'].'：商家'.$business['id'].'已发放奖励,id：'.$log['id'],'recommend_apply_business');
                            continue;
                        }
                    }

                    //判断上级是否符合条件
                    $record = Db::name('recommend_apply_business_log')->where('aid',$business['aid'])->where('invite_bid',$business['id'])->where('condition','in',[0,1])->order('createtime asc')->find();
                    if(empty($record)){
                        writeLog($val['aid'].'：商家'.$business['id'].'未找记录','recommend_apply_business');
                        continue;
                    }
                    if(!in_array($record['pid_levelid'],$levelData)) {
                        writeLog($val['aid'].'：商家'.$business['id'].'推荐商家等级'.$record['pid_levelid'].'不在参与等级中','recommend_apply_business');
                        continue;
                    }

                    //统计商户收款金
                    $comwhere   = [];
                    $comwhere[] = ['aid', '=', $business['aid']];
                    $comwhere[] = ['bid', '=', $business['id']];
                    $comwhere[] = ['paytime', '>=', $record['createtime']];
                    //类型 0:单一类型 1：阶梯类型
                    if($type == 0){
                        $where = [];
                        $where = $comwhere;
                        if ($val['open_days'] > 0) {
                            $start_time3 = strtotime(date('Y-m-d',$record['createtime']));
                            $end_time3 = $start_time3 + ($val['open_days'] * 86400);
                            //如果设置的天数 超过结束日期 则以结束日期为准
                            if($end_time3 >= $end_time2){
                                $where[] = ['paytime', '<', $end_time2];
                            }else{
                                $where[] = ['paytime', '<=', $end_time3];
                            }
                        }
                        $shop_order_money   = Db::name('shop_order')->where($where)->where('status', 'in', [1, 2, 3])->sum('totalprice');
                        $maidan_order_money = Db::name('maidan_order')->where($where)->where('status', 1)->sum('paymoney');
                        $totalMoney         = $shop_order_money + $maidan_order_money;
                        if ($totalMoney >= $val['receive_pay']) {
                            //达到收款额度发放奖励
                            \app\common\Member::addcommission($business['aid'], $record['mid'],$business['mid'], $val['reward_money'], '推荐商家（' . $business['id'] . '）奖励');
                            Db::name('recommend_apply_business_log')->insert([
                                'aid'         => $business['aid'],
                                'mid'         => $record['mid'],
                                'invite_bid'  => $business['id'],
                                'invite_mid'  => $business['mid'],
                                'money'       => $val['reward_money'],
                                'condition'   => 2,//邀请成为商家
                                'pid_levelid' => $record['pid_levelid'],
                                'createtime'  => time(),
                            ]);
                        }
                    }else{
                        if(getcustom('member_recommend_apply_business_stagereward')){

                            $shopdata = $val['shopdata']?json_decode($val['shopdata'],true):[];
                            if($shopdata){
                                //处理商家开店条件达成奖励类型  1：仅商城商品 阶梯类型
                                $this->dealApplyBusinessStagereward($business,$record,$comwhere,$end_time2,$shopdata,1);
                            }

                            $maidandata = $val['maidandata']?json_decode($val['maidandata'],true):[];
                            if($maidandata){
                                //处理商家开店条件达成奖励类型 2：仅买单 阶梯类型
                                $this->dealApplyBusinessStagereward($business,$record,$comwhere,$end_time2,$maidandata,2);
                            }
                        }
                    }
                }
            }
        }
    }
    private function dealApplyBusinessStagereward($business,$record,$comwhere,$end_time2,$data,$rewardtype){
        if(getcustom('member_recommend_apply_business_stagereward')){
            //处理商家开店条件达成奖励类型  1：仅商城商品 和 2：仅买单 阶梯类型
            if($data){
                foreach($data as $dv){
                    $where = [];
                    $where = $comwhere;
                    $start_time3 = strtotime(date('Y-m-d',$record['createtime']));
                    $end_time3  = $start_time3 + ($dv['open_days'] * 86400);
                    //如果设置的天数 超过结束日期 则以结束日期为准
                    if($end_time3>=$end_time2){
                        //$end_time3 = $end_time2;
                        $where[] = ['paytime', '<', $end_time2];
                    }else{
                        $where[] = ['paytime', '<=', $end_time3];
                    }

                    //查看是否发放
                    $log = Db::name('recommend_apply_business_log')->where('aid',$business['aid'])->where('invite_bid',$business['id'])->where('condition',2)->where('rewardtype',$rewardtype)->where('start_time',$record['createtime'])->where('end_time',$end_time3)->where('open_days',$dv['open_days'])->find();
                    if($log) {
                        writeLog($business['aid'].'：商家'.$business['id'].'已发放奖励,id：'.$log['id'],'recommend_apply_business');
                        continue;
                    }
                    $order_money = 0;
                    if($rewardtype == 1){
                        $order_money = Db::name('shop_order')->where($where)->where('status', 'in', [1, 2, 3])->sum('totalprice');
                    }else if($rewardtype == 2){
                        $order_money = Db::name('maidan_order')->where($where)->where('status', 1)->sum('paymoney');
                    }else{
                        continue;
                    }
                    if($order_money >= $dv['receive_pay']) {
                        //达到收款额度发放奖励
                        $res = \app\common\Member::addcommission($business['aid'], $record['mid'],$business['mid'], $dv['reward_money'], '推荐商家（' . $business['id'] . '）奖励');
                        if($res && $res['status'] == 1){
                            $logdata = [
                                'aid'         => $business['aid'],
                                'mid'         => $record['mid'],
                                'invite_bid'  => $business['id'],
                                'invite_mid'  => $business['mid'],
                                'money'       => $dv['reward_money'],
                                'condition'   => 2,//邀请成为商家
                                'pid_levelid' => $record['pid_levelid'],
                                'createtime'  => time(),
                                'rewardtype'  => $rewardtype,//商家开店条件达成奖励类型 0：商城商品+买单 1：仅商城商品 2：仅买单
                                'start_time'  => $record['createtime'],
                                'end_time'    => $end_time3,
                                'open_days'   => $dv['open_days'],
                            ];
                            Db::name('recommend_apply_business_log')->insert($logdata);
                        }
                    }
                }
            }
        }
    }
	
	private function moneySendHongbaoExpire(){
        if(getcustom('yx_money_send_hongbao')){
            $hongbaolist = Db::name('money_send_hongbao')->where('status',0)->where('expire_time','<',time())->limit(100)->select()->toArray();
      
            foreach ($hongbaolist as $key=>$hongbao){
                $sy_money = Db::name('money_send_hongbao_log')->where('aid',$hongbao['aid'])->where('mid',$hongbao['mid'])->where('hbid',$hongbao['id'])->where('status',0)->sum('money');
                //返还金额
                \app\common\Member::addmoney($hongbao['aid'],$hongbao['mid'],$sy_money ,t('余额').'发红包过期返还');
                //修改红包状态
                Db::name('money_send_hongbao')->where('aid',$hongbao['aid'])->where('mid',$hongbao['mid'])->where('id',$hongbao['id'])->update(['cancel_money' => $sy_money,'cancel_time' => time(),'status' => 2]);
                //修改红包记录状态
                Db::name('money_send_hongbao_log')->where('aid',$hongbao['aid'])->where('mid',$hongbao['mid'])->where('hbid',$hongbao['id'])->update(['status' => 2]);
            }
        }
    }
    private function waterHappytiAutoOrder(){
        if(getcustom('water_happy_ti')){
            $aids = Db::name('admin')->where('status',1)->column('id');

            foreach ($aids as $aid){

                //处理退款订单退消费赠积分
                //获取5分钟之前的时间
                $old3_time = time() - 5 * 60;

//                $order1 = Db::name('water_happyti_order')->where('aid',$aid)->where('status',4)->where('scoreinlog',0)->where('paytime','<',$old3_time)->select()->toArray();
//                //var_dump(Db::name('water_happyti_order')->getLastSql());
//                if($order1) {
//
//                    foreach ($order1 as $v) {
//                        //扣除消费赠送积分
//                        \app\common\Member::decscorein($aid,'water_happyti',$v['id'],$v['ordernum'],'打水订单退款扣除消费赠送');
//                            //订单处理
//                            Db::name('water_happyti_order')->where('aid',$aid)->where('id',$v['id'])->update([
//                                'scoreinlog' => 1,
//                            ]);
//                    }
//                }


                //处理未支付订单退优惠券
                $order2 = Db::name('water_happyti_order')->where('aid',$aid)->where('status',0)->where('coupon_rid','>',0)->where('createtime','<',$old3_time)->select()->toArray();
                //var_dump(Db::name('water_happyti_order')->getLastSql());
                if($order2) {
                    //查询后台是否开启退还已使用的优惠券
                    $return_coupon = getShopSet($aid,'return_coupon');
                    foreach ($order2 as $v) {

                        //优惠券退还
                        if($return_coupon && $v['coupon_rid'] > 0){
                            \app\common\Coupon::refundCoupon($aid,$v['mid'],$v['coupon_rid'],$v);
                            //订单处理
                            Db::name('water_happyti_order')->where('aid',$aid)->where('id',$v['id'])->update([
                                'coupon_rid' => 0,
                            ]);
                        }
                    }
                }

                //获取五分钟之前的时间
                //$old_time = time() - 5 * 60;

                //查询待处理订单
                $order = Db::name('water_happyti_order')->where('aid',$aid)->where('iscd',0)->where('status',1)->where('paytime','>',0)->where('paytime','<',$old3_time)->select()->toArray();
                //var_dump(Db::name('water_happyti_order')->getLastSql());
                if($order){

                    foreach ($order as $v){

                        try {
                            $waterHappyti_new = new \app\custom\WaterHappyti($v['aid'],$v['bid']);
                        }catch (\Exception $e){
                            //var_dump($e->getMessage());
                            continue;
                        }

                        //查询订单
                        $res = $waterHappyti_new->queryorder([
                            'ordernum'=>$v['ordernum'],
                            'deviceId'=>$v['deviceId'],
                        ]);

                        if($res['status'] == 1){
                            $detail = $res['data'];

                            //判断是否要退款
                            if($detail['balance'] && $detail['balance'] > 0){

                                //已使用金额 = 打水金额 - 未消费金额
                                $shiy = bcsub($v['product_price'],$detail['balance'],2);

                                //退款 = 实付金额 - 已使用金额
                                $shengy = bcsub($v['totalprice'],$shiy,2);

                                //退款
                                if($shengy > 0){
                                    //退款
                                    $rs = \app\common\Order::refund($v,$shengy,'打水订单未使用金额退款');
                                    if($rs['status']==1){
                                        Db::name('water_happyti_order')->where('id',$v['id'])->where('aid',$v['aid'])->where('bid',$v['bid'])->update(['refund_money' => $shengy,'refund_time' => time()]);

//                                        //积分抵扣的返还
//                                        if($order['scoredkscore'] > 0){
//                                            \app\common\Member::addscore($aid,$order['mid'],$order['scoredkscore'],'打水订单退款返还');
//                                        }
//                                        //扣除消费赠送积分
//                                        \app\common\Member::decscorein($aid,'water_happyti',$order['id'],$order['ordernum'],'打水订单退款扣除消费赠送');
//
//                                         //查询后台是否开启退还已使用的优惠券
//                                         $return_coupon = getShopSet($aid,'return_coupon');
//
//                                        //优惠券退还
//                                        if($order['coupon_rid'] > 0){
//                                            \app\common\Coupon::refundCoupon($aid,$order['mid'],$order['coupon_rid'],$order);
//                                        }
                                    }
                                }
                            }

                            //发货信息录入 微信小程序+微信支付
                            if($v['platform'] == 'wx' && $v['paytypeid'] == 2){
                                \app\common\Order::wxShipping($v['aid'],$v,'water_happyti');
                            }

                            //确认收货
                            $rs = \app\common\Order::collect($v,'water_happyti');

                            if($shengy > 0 && $shengy < $v['totalprice']){

                                //从新计算分销佣金金额
                                $new_totalprice = bcsub($v['totalprice'],$shengy,2);
                                $this->newWaterCommission($v,$new_totalprice);
                            }

                            //进行分佣
                            \app\common\Order::giveCommission($v,'water_happyti');

                            //订单处理
                            Db::name('water_happyti_order')->where('aid',$aid)->where('id',$v['id'])->update([
                                'iscd' => 1,
                                'status' => 3,
                                'alipay_number' => $detail['alipay_number'] ?? '',
                            ]);
                        }
                    }
                }
            }
        }
    }

    private function newWaterCommission($order,$new_totalprice)
    {
        if(getcustom('water_happy_ti')){

            if($new_totalprice <= 0){
                return;
            }

            $info['commissionset'] = 0;
            $aid = $order['aid'];
            $mid = $order['mid'];
            $orderid = $order['id'];
            $num = 1;
            $totalprice = $new_totalprice;
            $orderdata = [];
            $sysset = getAdminSet($aid);
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();

            $agleveldata = Db::name('member_level')->where('aid',$aid)->where('id',$member['levelid'])->find();
            if($agleveldata['can_agent'] > 0 && $agleveldata['commission1own']==1){
                $member['pid'] = $mid;
            }
            //$ppath = array_reverse(explode(',',$this->member['path']));

            if($info['commissionset']!=-1){
                //return $this->json(['status'=>0,'msg'=>'11','data'=>$this->member]);
                if($member['pid']){
                    $parent1 = Db::name('member')->where('aid',$aid)->where('id',$member['pid'])->find();

                    if($parent1){
                        $agleveldata1 = Db::name('member_level')->where('aid',$aid)->where('id',$parent1['levelid'])->find();
                        if($agleveldata1['can_agent']!=0){
                            $orderdata['parent1'] = $parent1['id'];
                        }
                    }
                    //return $this->json(['status'=>0,'msg'=>'11','data'=>$parent1,'data2'=>$agleveldata1]);
                }
                if($parent1['pid']){
                    $parent2 = Db::name('member')->where('aid',$aid)->where('id',$parent1['pid'])->find();
                    if($parent2){
                        $agleveldata2 = Db::name('member_level')->where('aid',$aid)->where('id',$parent2['levelid'])->find();
                        if($agleveldata2['can_agent']>1){
                            $orderdata['parent2'] = $parent2['id'];
                        }
                    }
                }
                if($sysset['fxjiesuantype']==2){ //按利润提成
                    //$totalprice = $totalprice - $guige['cost_price'] * $num;
                    $totalprice = $totalprice;
                    if($totalprice < 0) $totalprice = 0;
                }
                if($info['commissionset']==1){//按比例
                    $commissiondata = json_decode($info['commissiondata1'],true);
                    if($commissiondata){
                        $orderdata['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $totalprice * 0.01;
                        $orderdata['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $totalprice * 0.01;
                    }
                }elseif($info['commissionset']==2){//按固定金额
                    $commissiondata = json_decode($info['commissiondata2'],true);
                    if($commissiondata){
                        $orderdata['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $num;
                        $orderdata['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $num;
                    }
                }elseif($info['commissionset']==3){//提成是积分
                    $commissiondata = json_decode($info['commissiondata3'],true);
                    if($commissiondata){
                        $orderdata['parent1score'] = $commissiondata[$agleveldata1['id']]['commission1'] * $num;
                        $orderdata['parent2score'] = $commissiondata[$agleveldata2['id']]['commission2'] * $num;
                    }
                }else{
                    if($agleveldata1){
                        if($agleveldata1['commissiontype']==1){ //固定金额按单
                            $orderdata['parent1commission'] = $agleveldata1['commission1'];
                        }else{
                            $orderdata['parent1commission'] = $agleveldata1['commission1'] * $totalprice * 0.01;
                        }
                    }
                    if($agleveldata2){
                        if($agleveldata2['commissiontype']==1){
                            $orderdata['parent2commission'] = $agleveldata2['commission2'];
                        }else{
                            $orderdata['parent2commission'] = $agleveldata2['commission2'] * $totalprice * 0.01;
                        }
                    }
                }

                Db::name('water_happyti_order')->where('aid',$aid)->where('id',$order['id'])->update($orderdata);

                if($orderdata['parent1'] && ($orderdata['parent1commission'] || $orderdata['parent1score'])){
                    Db::name('member_commission_record')->where('aid',$aid)->where('orderid',$orderid)->update(['mid'=>$orderdata['parent1'],'frommid'=>$mid,'ogid'=>0,'type'=>'water_happyti','commission'=>$orderdata['parent1commission'],'score'=>$orderdata['parent1score'],'remark'=>'下级打水奖励']);
                }
                if($orderdata['parent2'] && ($orderdata['parent2commission'] || $orderdata['parent2score'])){
                    Db::name('member_commission_record')->where('aid',$aid)->where('orderid',$orderid)->update(['mid'=>$orderdata['parent2'],'frommid'=>$mid,'ogid'=>0,'type'=>'water_happyti','commission'=>$orderdata['parent2commission'],'score'=>$orderdata['parent2score'],'remark'=>'下二级打水奖励']);
                }
            }
        }
    }

    //自动删除会员
    private function memberAutoDel(){
        if(getcustom('auto_del_member')){
            $syssetlist = Db::name('admin_set')->where('1=1')->field('aid,del_member_hour')->select()->toArray();
            foreach($syssetlist as $set){
                //未设置自动删除时间的表示不删除
                if($set['del_member_hour']<=0){
                    continue;
                }
                $default_levelid = Db::name('member_level')->where('aid',$set['aid'])->where('isdefault',1)->value('id');
                $list = Db::name('member')
                    ->where('aid',$set['aid'])
                    ->where('levelid',$default_levelid)
                    ->where('createtime','<',time()-$set['del_member_hour']*3600)
                    ->where('money',0)
                    ->where('score',0)
                    ->where('commission',0)
                    ->limit(1)
                    ->select()
                    ->toArray();
                foreach($list as $v){
                    if($v['last_buytime']>0){
                        //下过单的会员不删除
                        continue;
                    }
                    if($v['money']>0 || $v['score']>0 || $v['commission']>0){
                        //有余额的不删除
                        continue;
                    }
                    $res = \app\model\Member::del($set['aid'],(string)$v['id'],0);
                    writeLog('自动删除结果：'.json_encode($res),'memberAutoDel');
                    \app\common\System::plog('自动删除会员'.$v['id'],$set['aid']);
                    //写个日志，误删了可以再从日志中查数据恢复
                    writeLog('自动删除会员：'.json_encode($v),'memberAutoDel');
                }
            }
            dump('自动删除会员');
        }
    }

    private function luntanTopExpire(){
        if(getcustom('luntan_pay_top')){
            $now = time();
            //查询过期的限时置顶帖子
            $expiredPosts = Db::name('luntan')
                ->where('top_type', 2)
                ->where('top_expire_time', '<=', $now)
                ->where('top_expire_time', '>', 0)
                ->column('id, top_expire_time');

            if (empty($expiredPosts)) return;
            $ids = array_column($expiredPosts, 'id');

            //取消置顶
            Db::name('luntan')->where('id', 'in', $ids)->update(['is_top'=>0,'top_type' => 0,'top_expire_time' => 0]);
        }
    }

    private  function goldBeanShopAutoOrder(){
        if(getcustom('gold_bean_shop')){
            //金豆兑换
            $orderlist = Db::name('gold_bean_shop_order')->where('status',0)->select()->toArray();
            //批量取各aid的自动关闭分钟数，避免循环内查库
            $autocloseArr = $orderlist ? Db::name('gold_bean_shop_sysset')->whereIn('aid',array_unique(array_column($orderlist,'aid')))->column('autoclose','aid') : [];
            foreach($orderlist as $order){
                if($order['createtime'] + ($autocloseArr[$order['aid']] ?? 0)*60 > time()) continue;
                $aid = $order['aid'];
                $mid = $order['mid'];
                $orderid = intval($order['id']);
                $order = Db::name('gold_bean_shop_order')->where('id',$orderid)->find();
                if(!$order || $order['status']!=0){
                    //return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
                }else{
                    //加库存
                    $oglist = Db::name('gold_bean_shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select()->toArray();
                    foreach($oglist as $og){
                        Db::name('gold_bean_shop_product')->where('aid',$aid)->where('id',$og['proid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("IF(sales>=".$og['num'].",sales-".$og['num'].",0)")]);
                        if($og['ggid']) Db::name('gold_bean_shop_guige')->where('aid',$aid)->where('id',$og['ggid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("IF(sales>=".$og['num'].",sales-".$og['num'].",0)")]);
                    }
                    //优惠券抵扣的返还
                    if($order['coupon_rid'] > 0){
                        \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
                    }
                    $rs = Db::name('gold_bean_shop_order')->where('id',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time(),'closetime'=>time()]);
                    Db::name('gold_bean_shop_order_goods')->where('orderid',$orderid)->where('aid',$aid)->where('mid',$mid)->update(['status'=>4,'closetime'=>time()]);
                }
                \app\common\Order::order_close_done($order['aid'],$order['id'],'gold_bean_shop');
            }
        }
    }

    /**
     * 微信同城根据配送时间自动派单
     * @author: liud
     * @time: 2025/11/7 08:54
     */
    private function autoWxtcOrder(){
        if(getcustom('wx_express_intracity')){
            $syssetlist = Db::name('admin_set')->where('1=1')->field('aid')->select()->toArray();
            foreach ($syssetlist as $set) {
                $peisong = Db::name('peisong_set')->where('aid', $set['aid'])->field('wxtc_status')->find();
                if($peisong['wxtc_status'] != 1){
                    continue;
                }

                //查询待派单的订单
                $orderlist = Db::name('shop_order')->where('aid',$set['aid'])->where('status',1)->where('freight_type',2)->whereNotNull('freight_time')->field('id,aid,bid,freight_time')->select()->toArray();

                if($orderlist){
                    foreach ($orderlist as $order){
                        $freight_time = $order['freight_time'];
                        $sj_arr = explode('~',$freight_time);
                        if(time() >= strtotime($sj_arr[0])){
                            \app\common\Order::autoWxtcPeisong($order['aid'],$order['id'],'shop_order');
                        }
                    }
                }
            }
        }
    }
    
    //预约确认服务自动完成
    private function yuyueAutoConfirm(){
        $sysset = Db::name('yuyue_set')->where('finish_confirm',1)->where('autoconfirm','>',0)->select()->toArray();
        foreach($sysset as $set){
            $autoconfirm = $set['autoconfirm']*24*60*60;
            $orderlist = Db::name('yuyue_order')
                ->alias('o')
                ->field('o.*,w.status as worker_status')
                ->join('yuyue_worker_order w','o.id = w.orderid')
                ->where('o.aid',$set['aid'])
                ->where('w.status',3) //服务订单完成
                ->where('o.status',2) //预约订单服务中
                ->where('o.isticheng',0)
                ->where('w.endtime','<',time()-$autoconfirm) //服务订单完成时间 小于 自动确认时间
                ->select()
                ->toArray();
            foreach ($orderlist as $key => $order){
                //订单完成
                Db::name('yuyue_order')->where('id',$order['id'])->update(['status'=>3,'collect_time'=>time(),'isticheng'=>1]);
                $rs = \app\common\Order::collect($order,'yuyue'); //订单确认
                if($rs['status'] == 0) return $this->json($rs);
                $psorder = Db::name('yuyue_worker_order')->where('aid',$order['aid'])->where('orderid',$order['id'])->where('orderid',$order['id'])->find();
                \app\common\YuyueWorker::addmoney($psorder['aid'],$psorder['bid'],$psorder['worker_id'],$psorder['ticheng'],'服务提成'); //发放提成
            }

        }
    }

    //每日递减返现定时任务
    private static function dailyDecayCashback() {
        if (getcustom('yx_cashback_decay')){
            $cashbacklist = Db::name('cashback')->where('endtime','>',time())->where('return_type',5)->select()->toArray();
            foreach ($cashbacklist as $cashback){
                $cashback_member_list = Db::name('cashback_member')->where('aid',$cashback['aid'])->where('cashback_id',$cashback['id'])->where('decay_back_status','in',[1,3])->select()->toArray();
                foreach ($cashback_member_list as $cashback_member){
                    $check_status = \app\custom\OrderCustom::check_decay_cashback($cashback,$cashback_member);
                    if($check_status){
                        //开启暂停返现
                        Db::name('cashback_member')->where('id',$cashback_member['id'])->where('mid',$cashback_member['mid'])->where('cashback_id',$cashback['id'])->where('decay_back_status',3)->update(['decay_back_status' => 1]);
                    }else{
                        //暂停返现
                        Db::name('cashback_member')->where('id',$cashback_member['id'])->where('decay_back_status',1)->update(['decay_back_status' => 3]);
                    }

                    if($cashback_member['decay_back_status'] == 2) continue;
                    \app\custom\OrderCustom::deal_decay_cashback($cashback,$cashback_member['id']);
                }
            }
        }
    }

    //每日结算农场奖金
    //会员等级即将到期短信通知 7天
    private function memberExpiredSendSms(){
        $syssetlist = Db::name('admin_set')->where('1=1')->field('aid')->select()->toArray();
        $expired_time = strtotime(date('Y-m-d',time())) + 86400 * 7; 
        foreach($syssetlist as $set){
             $aid = $set['aid'];
             $member_list = Db::name('member')->where('aid',$aid)->where('levelendtime','=',$expired_time)->field('id,tel,levelid')->select()->toArray(); 
             foreach($member_list as $member){
                 $tel = $member['tel']?$member['tel']:'';
                 if($tel){
                     //短信通知
                     $levelname = Db::name('member_level')->where('aid',$aid)->where('id',$member['levelid'])->value('name');
                      \app\common\Sms::send($aid,$tel,'tmpl_member_uplevel_expired',['level' => $levelname]);
                 }
             }
        }
    }
    //优惠券快过期短信通知 3天
    private function couponExpiredSendSms(){
        $syssetlist = Db::name('admin_set')->where('1=1')->field('aid')->select()->toArray();
        $start_time = strtotime(date('Y-m-d ',time())) + 86400 * 2;
        $end_time = $start_time+86399;
        foreach($syssetlist as $set){
            $aid = $set['aid'];
            $coupon_record=Db::name('coupon_record')->alias('cr')
                ->join('member m','m.id = cr.mid')
                ->where('cr.aid',$aid)->where('cr.endtime','between',[$start_time,$end_time])
                ->field('cr.id,cr.mid,cr.endtime,cr.couponname,m.tel')->select()->toArray();
           foreach ($coupon_record as $record){
               //马到成功新增短信通道，余额变更通知
               $tel = $record['tel'];
               if($tel){
                   $admin_set = getAdminSet($aid, 'name,tel');
                   $bname = $admin_set['name'];
                    \app\common\Sms::send($aid,$tel,'tmpl_coupon_expired',['bname'=>$bname,'coupon_name'=>$record['couponname'],'days' => '3']);
               }
           } 
        }
    }

    private function dealPresellOrder($order){
        if(getcustom('product_presell')){
            //处理预售商品订单
            if($order['bid'] != 0){
                $is_business_daikuai = 1;
                if(getcustom('pay_huifu_fenzhang')){
                    $huifulog = Db::name('huifu_log')->where('aid',$order['aid'])->where('bid',$order['bid'])->where('ordernum',$order['ordernum'])->where('tablename','shop')->where('pay_status',1)->where('fenzhangdata','NOT NULL',null)->find();
                    if($huifulog){
                        //存在汇付支付且有分账，不再加入驻贷款
                        $is_business_daikuai = 0;
                    }
                }
                $is_mendian_usercenter = 0;
                //查询支付订单，处理是否是商家支付问题，不是的话需要给商家货款
                $isbusinesspay = \app\common\Order::dealIsbusinesspay($order['aid'],$order);
                if($order['paytypeid'] !=4 && $is_business_daikuai && $is_mendian_usercenter==0){//入驻商家的货款
                    $binfo = Db::name('business')->where('aid',$order['aid'])->where('id',$order['bid'])->find();
                    $totalmoney = $platformMoney = $business_lirun = 0;
                    if($order['totalprice'] > 0){
                        $platformMoney = $order['totalprice'] * $binfo['feepercent'] * 0.01;
                        $totalmoney = $order['totalprice'] - $platformMoney;
                    }
                    if($totalmoney>0){
                        if(!$isbusinesspay){
                            //商家货款
                            \app\common\Business::addmoney($order['aid'],$order['bid'],$totalmoney,'预售订单未付尾款关闭发放，订单号：'.$order['ordernum'],true,'shop',$order['ordernum'],['platformMoney'=>$platformMoney,'business_lirun'=>$business_lirun]);
                        }else{
                            //商家推荐分成
                            if(getcustom('business_agent',$order['aid'])){
                                \app\common\Business::addparentcommission2($order['aid'],$order['bid'],$totalmoney,$platformMoney,$business_lirun);
                            }else{
                                if($totalmoney > 0){
                                    \app\common\Business::addparentcommission($order['aid'],$order['bid'],$totalmoney);
                                }
                            }
                        }
                    }
                }
            }

            //发货信息录入 微信小程序+微信支付
            if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
                \app\common\Order::wxShipping($order['aid'],$order,'shop');
            }
            Db::name('shop_order')->where('id',$order['id'])->update(['closereason'=>'未按时支付尾款']);
        }
    }

    //每日零点定时扣除商户产品仓储费
    private function dec_store_money(){
        if(getcustom('gufeng_waimao_custom')){
            Db::startTrans();
            $syssetlist = Db::name('admin_set')->where('aid=1')->field('aid')->select()->toArray();
            foreach($syssetlist as $set){
                $aid = $set['aid'];
                \app\common\Business::dec_store_money($aid);
            }
            Db::commit();
        }
    }

    private function business_money_autotransfer_huifu(){
        if(getcustom('pay_huifu_business_withdraw_money_autotransfer')){
            $admins = Db::name('admin')->where('status',1)->where('endtime','>=',time())->field('id')->select()->toArray();
            if($admins){
                $todaytime = strtotime(date("Y-m-d"));//今日开始时间
                $tomorrowtime = strtotime(' +1 day',$todaytime);//明日开始时间
                foreach($admins as $admin){
                    $aid = $admin['id'];
                    $set = getBusinessSysset($aid);
                    if(!$set['business_money_autotransfer_huifu'] || $set['business_money_autotransfer_huifu_time']<=0) continue;

                    $autotransferday = strtotime(date("Y-m-d",$set['business_money_autotransfer_huifu_time']));
                    $autotransfer_huifu_time = $set['business_money_autotransfer_huifu_time'] - $autotransferday + $todaytime;
 
                    $endtime = $autotransfer_huifu_time + 3600;//现在1个小时内可继续提现
                    if(time()<$autotransfer_huifu_time || time()>$endtime){
                        continue;
                    }

                    $businessArr = Db::name('business')->where('aid',$aid)->where('money','>',0)->select()->toArray();
                    if($businessArr){
                        foreach($businessArr as $business){
                            $bid = $business['id'];
                            $money = $business['money'];

                            if($money<=0 || $money < $set['withdrawmin']){
                                continue;
                            }

                            if(getcustom('pay_huifu_fenzhang')){
                                if($business['huifu_business_status'] == 0 || !$business['huifu_id']) continue;
                            }else{
                                continue;
                            }

                            if($money > $set['huifu_withdraw_max'] && $set['huifu_withdraw_max'] > 0){
                                $money = $set['huifu_withdraw_max'];
                            }

                            $business_withdraw_cash_mobile = getcustom('business_withdraw_cash_mobile');
                            if(getcustom('business_withdraw_otherset')){
                                if($set['withdrawmax']>0 && $money > $set['withdrawmax']){
                                    $money = $set['withdrawmax'];
                                }
                                if($set['day_withdraw_num']<0){
                                    continue;
                                }else if($set['day_withdraw_num']>0){
                                    $start_time = strtotime(date('Y-m-d 00:00:01'));
                                    $end_time = strtotime(date('Y-m-d 23:59:59'));
                                    $log_where = [];
                                    if($business_withdraw_cash_mobile){
                                        $log_where[] = ['status','<>','20'];
                                    }
                                    $day_withdraw_num = 0 + Db::name('business_withdrawlog')->where('aid',$aid)->where('bid',$bid)->where($log_where)->where('createtime','between',[$start_time,$end_time])->count();
                                    $daynum = $day_withdraw_num+1;
                                    if($daynum>$set['day_withdraw_num']){
                                        continue;
                                    }
                                }
                            }

                            //查询此时间段内是否有提现
                            $count = Db::name('business_withdrawlog')->where('bid',$bid)->where('aid',$aid)->where('platform','auto')->where('createtime','>=',$todaytime)->where('createtime','<',$tomorrowtime)->count();
                            if($count) continue;

                            $binfo = Db::name('business')->where('id',$bid)->lock(true)->find();
                            if($money > $binfo['money']){
                                continue;
                            }

                            $recordid = 0;
                            Db::startTrans();
                            try {
                                $ordernum = date('ymdHis').$aid.rand(1000,9999);
                                $record['aid'] = $aid;
                                $record['bid'] = $bid;
                                $record['createtime']= time();
                                $record['txmoney']= $money;
                                $fee = $set['withdrawfee']>0?$money*$set['withdrawfee']*0.01:0;
                                $money2 = $money-$fee;
                                $record['money']  = dd_money_format($money2);

                                $record['ordernum'] = $ordernum;
                                $record['paytype'] = '汇付斗拱';
                                $record['platform'] = 'auto';

                                $res = \app\common\Business::addmoney($aid,$bid,-$money,'余额自动提现',false,'withdraw');
                                if($res && $res['status'] == 1){
                                    $recordid = Db::name('business_withdrawlog')->insertGetId($record);
                                }else{
                                    \think\facade\Log::write('Businesswithdrawfail_auto_'.$bid.'_'.$money);
                                }
                                Db::commit();
                            } catch (\Exception $e) {
                                Db::rollback();
                                \think\facade\Log::write("消费补贴活动: ".$e->getMessage());
                            }
                            if(!$recordid) continue;

                            $is_huifu_withdraw_max = 0;
                            if($money > $set['huifu_withdraw_max'] && $set['huifu_withdraw_max'] > 0){
                                $is_huifu_withdraw_max = 1;
                            }
                            if(!$is_huifu_withdraw_max){

                                $appinfo = \app\common\System::appinfo($aid);
                                if(!$appinfo || empty($appinfo['huifu_sys_id'])) $appinfo = \app\common\System::appinfo($aid,'wx');
                                if(!$appinfo || empty($appinfo['huifu_sys_id'])) $appinfo = \app\common\System::appinfo($aid,'h5');
                                if(!$appinfo || empty($appinfo['huifu_sys_id'])) continue;

                                if(empty($appinfo['huifu_merch_private_key']) ||empty($appinfo['huifu_public_key']) ){
                                    continue;
                                }

                                $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,0,t('余额').'自动提现',$record['ordernum'],$record['money']);
                                $record['id'] = $recordid;
                                $rs = $huifu->moneypayTradeAcctpaymentPay($binfo['huifu_id'],array_merge($record,['tablename'=>'business_withdrawlog']));
                                if($rs['status']==0){
                                    Db::name('business_withdrawlog')->where('aid',$aid)->where('id',$recordid)->update(['reason'=>$rs['msg']]);
                                    continue;
                                }elseif($rs['status']==2){//处理中
                                    Db::name('business_withdrawlog')->where('aid',$aid)->where('id',$recordid)->update(['status'=>4,'paynum'=>$rs['data']['hf_seq_id']]);
                                    continue;
                                }else{
                                    $huifu->tradeSettlementEnchashmentRequest();
                                    Db::name('business_withdrawlog')->where('aid',$aid)->where('id',$recordid)->update(['status'=>3,'paytime'=>time(),'paynum'=>$rs['data']['hf_seq_id'],'reason'=>'']);
                                    continue;
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    //佣金微信分账
    private function auto_wxfz_jiesuanCommission(){
        if(getcustom('commission_fenzhang_wxpay')) {
            $syssetlist = Db::name('admin_set')->where('1=1')->select()->toArray();
            foreach($syssetlist as $sysset){
                //分账
                \app\common\Order::wxfz_jiesuanCommission($sysset['aid'],$sysset);

                //分账后5分钟 完结分账
//                $fzlog = Db::name('wxpay_fzlog')->distinct(true)->field('transaction_id')->where('aid',$sysset['aid'])->where('isfinish',0)->where('isfenzhang','=',1)->where('createtime','<',time()-600)->where('finish_error_times','<',3)->select()->toArray();

                $fzlog = Db::name('member_commission_record_wxfz')->distinct(true)->field('id,type,ordernum')->where('aid',$sysset['aid'])->where('isfinish',0)->where('status','>',0)->where('endtime','<',time()-300)->where('finish_error_times','<',3)->select()->toArray();

                if($fzlog){
                    $i = 1;
                    foreach ($fzlog as $v){
                        $info = Db::name('wxpay_log')->where('aid',$sysset['aid'])->where('ordernum',$v['ordernum'])->where('tablename', $v['type'])->where('tablename', $v['type'])->find();
                        \app\common\Order::profitsharingfinish($info['aid'],$info['transaction_id'],$info,$v);
                        $remainder = $i % 60;
                        if($remainder == 0){
                            sleep(1);
                        }
                        $i++;
                    }
                }
            }
        }
    }

    //消费返现 每天释放
    private function xiaofeicashbackEverydayRelease(){
        if(getcustom('yx_xiaofei_cashback')){
            Db::startTrans();
            $syssetlist = Db::name('admin_set')->where('1=1')->field('id,aid')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $aid = $sysset['aid'];
                \app\custom\yingxiao\XiaofeiCashbackCustom::cashbackEverydayRelease($sysset);
            }
            Db::commit();
        }
    }

    //跃峰设备检测
    private function checkYuefengWaterDevice(){
        if(getcustom('yuefeng_water')){
            //设备会每2分钟上报一次信号，如果三个周期没有收到上报，可以判定机器离线
            $where = [];
            $where[] = ['last_online_time','<',time()-600];
            Db::name('yuefeng_water_device')->where($where)->update(['online_status'=>0]);
        }
    }

    //小程序音视频安全检测超过24小事未处理，状态改为不通过
    private function checkMemberWximage(){
        $where = [];
        $where[] = ['status','=',0];
        $where[] = ['createtime','<',time() - 86400];//超过24小时
        Db::name('member_wximage_log')->where($where)->update(['status'=>2]);
    }

    //微信虚拟支付，商家订单结算
    private function virtualorder(){
        $admins = Db::name('admin')->where('status',1)->field('id')->select()->toArray();
        if($admins){
            foreach($admins as $admin){
                $aid = $admin['id'];
                //一天结算两次
                $endtime = time()-43200;
                $orders = Db::name('virtual_order')->where('aid',$aid)->where('bid','>',0)->where('status',1)->where('sett_state','in','0,1,3')->where('autotime','<',$endtime)->select()->toArray();
                if($orders){
                    foreach($orders as $order){
                        Db::name('virtual_order')->where('id',$order['id'])->update(['autotime'=>time()]);
                        $member = Db::name('member')->where('id',$order['mid'])->find();
                        //查询订单信息
                        $res = \app\common\Wxpay::queryVirtualOrder($aid,$member,$order['ordernum']);
                        if($res && $res['status'] == 1 && $res['order'] && !empty($res['order'])){
                            $query_order = $res['order'];
                            if($query_order['status'] >= 1 && $query_order['status'] <= 4){
                                $updata = [];
                                if($query_order['sett_state']) $updata['sett_state'] = $query_order['sett_state'];
                                if($query_order['sett_time']) $updata['sett_time'] = $query_order['sett_time'];
                                if($query_order['platform_fee_fen']) $updata['platform_fee_fen'] = $query_order['platform_fee_fen'];
                                if($query_order['cps_fee_fen']) $updata['cps_fee_fen'] = $query_order['cps_fee_fen'];
                                //if($query_order['paid_fee']) $updata['paid_fee'] = $query_order['paid_fee'];
                                if($updata){
                                    Db::name('virtual_order')->where('id',$order['id'])->update($updata);
                                    //结算状态0-未开始结算 1-结算中 2-结算成功 3-待结算（与0相同）
                                    if($query_order['sett_state'] && $query_order['sett_state'] == 2){
                                        $orderOrigin = Db::name($order['from_ordertype'].'_order')->where('id',$order['from_orderid'])->find();
                                        if($orderOrigin){
                                            $params = $updata;
                                            if($order['from_ordertype'] == 'kecheng'){
                                                //$orderOrigin['totalprice'] = $query_order['paid_fee']/100;
                                                //结算入驻商家的货款
                                                \app\common\Order::kechengBusinessJiesuan($aid,'kecheng',$orderOrigin,0,$params);
                                            }
                                        }
                                    }
                                }
                            }else{
                                Db::name('virtual_order')->where('id',$order['id'])->update(['sett_state'=>-1]);
                            }
                        }
                    }
                }
            }
        }
    }

    //秒杀浏览记录三分钟没有操作的给自动标记时间
    private function seckill_view_log(){
        if(getcustom('seckill_custom_time')) {
            $syssetlist = Db::name('admin_set')->field('id,aid')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $aid = $sysset['aid'];
                Db::name('seckill_view_history')->where('aid',$aid)->where('duration','<=',0)->where('createtime','<',time()-180)->update(['duration'=>180]);
            }
        }
    }

    //自动检测商户订单是否达到关店条件
    private function auto_check_business_order_shutdown(){
        if(getcustom('business_level')) {
            $syssetlist = Db::name('admin_set')->field('id,aid')->select()->toArray();
            foreach($syssetlist as $sysset) {
                $aid = $sysset['aid'];
                \app\custom\BusinessLevel::recalc($aid,0,0);
            }
        }
    }
}
