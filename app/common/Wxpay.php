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

use WeChatPay\Builder;
use WeChatPay\Crypto\Rsa;
use WeChatPay\Util\PemUtil;

/**
 * wxpay_type文档https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwKTcT9kNuQa0MtULMT3?scode=AHMAHgcfAA042sx4xUAT4AYwbFACw
 * 微信支付 v2统一下单文档 https://pay.weixin.qq.com/wiki/doc/api/wxa/wxa_api.php?chapter=9_1
 */
class Wxpay
{
	//创建微支付 微信公众号
	public static function build_mp($aid,$bid,$mid,$title,$ordernum,$price,$tablename,$notify_url='',$openid=''){
		if(!$notify_url) $notify_url = PRE_URL.'/notify.php';
		$member = Db::name('member')->where('id',$mid)->find();
		$package = array();
		$appinfo = \app\common\System::appinfo($aid,'mp');
		$appid = $appinfo['appid'];
        if($member){
            $openid = $member[platform.'openid'];
        }
        if(getcustom('pay_huifu_only') && getcustom('pay_huifu')){
            $appinfo['wxpay_type'] = 4; //只显示汇付支付通道，其他支付通道关闭
        }

		$isbusinesspay = false;
		if($bid > 0){
			$business = Db::name('business')->where('id',$bid)->find();
			if($business['sxpay_mno']){
				$rs = \app\custom\Sxpay::build_mp($aid,$bid,$mid,$title,$ordernum,$price,$tablename);
				return $rs;
			}
			$bset = getBusinessSysset($aid);
			if($bset['wxfw_status'] == 1){//商户-系统设置 微信服务商开启
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$package['appid'] = $bset['wxfw_appid'];
					$package['mch_id'] = $bset['wxfw_mchid'];
					$package['sub_appid'] = $appid;
					$package['sub_openid'] = $openid;
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $bset['wxfw_mchkey'];

					$chouchengmoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }

					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					if($bset['commission_kouchu'] == 1){
						$commission = self::getcommission($tablename,$ordernum);
					}else{
						$commission = 0;
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }

					$chouchengmoney = $chouchengmoney + $commission;
					if(getcustom('member_dedamount')){
						//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                    	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($resrl && $resrl['status'] == 1){
                    		$chouchengmoney = $resrl['chouchengmoney'];
                    	}
                    }
					if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}
					$package['attach'] = $aid.':'.$tablename.':mp:'.$bid;
				}
			}
            elseif($bset['wxfw_status'] == 2){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$dbwxpayset = getSysset('wxpayset');
					if(!$dbwxpayset){
						return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
					}
					$package['appid'] = $dbwxpayset['appid'];
					$package['mch_id'] = $dbwxpayset['mchid'];
					$package['sub_appid'] = $appid;
					$package['sub_openid'] = $openid;
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $dbwxpayset['mchkey'];

					$feemoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }

					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$feemoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$feemoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					$chouchengmoney = 0;
					$admindata = Db::name('admin')->where('id',$aid)->find();
					if($admindata['chouchengset']==0){ //默认抽成
						if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
							if($dbwxpayset['chouchengset'] == 1){
								//$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
								$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $feemoney;
								if($dbwxpayset['chouchengmin'] && $chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
									$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
								}
							}else{
								$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
							}
						}
					}elseif($admindata['chouchengset']==1){ //按比例抽成
						//$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
						$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $feemoney;
						if($chouchengmoney < floatval($admindata['chouchengmin'])){
							$chouchengmoney = floatval($admindata['chouchengmin']);
						}
					}elseif($admindata['chouchengset']==2){ //按固定金额抽成
						$chouchengmoney = floatval($admindata['chouchengmoney']);
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }
                    if(getcustom('member_dedamount')){
						//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                    	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($resrl && $resrl['status'] == 1){
                    		$chouchengmoney = $resrl['chouchengmoney'];
                    	}
                    }
					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}else{
						$chouchengmoney = 0;
						//if($business['feepercent'] > 0){
						//	$chouchengmoney = floatval($business['feepercent']) * 0.01 * $price;
						//}
						$chouchengmoney = $chouchengmoney + $feemoney;

						if($bset['commission_kouchu'] == 1){
							$commission = self::getcommission($tablename,$ordernum);
						}else{
							$commission = 0;
						}
						$chouchengmoney = $chouchengmoney + $commission;
						if(getcustom('member_dedamount')){
							//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
	                    	if($resrl && $resrl['status'] == 1){
	                    		$chouchengmoney = $resrl['chouchengmoney'];
	                    	}
	                    }
						if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

						if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
							$package['profit_sharing'] = 'Y';
						}
					}
					$package['attach'] = $aid.':'.$tablename.':mp:'.$bid;
				}
			}
		}
		if(!$isbusinesspay){
			if($appinfo['wxpay_type']==0){//0普通模式
                $package['appid'] = $appid;
				$package['mch_id'] = $appinfo['wxpay_mchid'];
				$package['openid'] = $openid;
				$mchkey = $appinfo['wxpay_mchkey'];
			}
            elseif($appinfo['wxpay_type']==1){//1服务商模式
                $dbwxpayset = getSysset('wxpayset');
				if(!$dbwxpayset){
					return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
				}
				$package['appid'] = $dbwxpayset['appid'];
				$package['sub_appid'] = $appid;
				$package['sub_openid'] = $openid;
				$package['mch_id'] = $dbwxpayset['mchid'];
				$package['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
				$mchkey = $dbwxpayset['mchkey'];

				$chouchengmoney = 0;
				$admindata = Db::name('admin')->where('id',$aid)->find();
				if($admindata['chouchengset']==0){ //默认抽成
					if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
						if($dbwxpayset['chouchengset'] == 1){
							$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
							if($dbwxpayset['chouchengmin'] && $chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
								$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
							}
						}else{
							$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
						}
					}
				}
                elseif($admindata['chouchengset']==1){ //按比例抽成
					$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
					if($chouchengmoney < floatval($admindata['chouchengmin'])){
						$chouchengmoney = floatval($admindata['chouchengmin']);
					}
				}
                elseif($admindata['chouchengset']==2){ //按固定金额抽成
					$chouchengmoney = floatval($admindata['chouchengmoney']);
				}
				if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
					$package['profit_sharing'] = 'Y';
				}
			}
            elseif($appinfo['wxpay_type']==3){//随行付
				$rs = \app\custom\Sxpay::build_mp($aid,$bid,$mid,$title,$ordernum,$price,$tablename);
				//\think\facade\Log::write($rs);
				return $rs;
			}
            elseif($appinfo['wxpay_type']==4){
			    $huifu_fenzhang_custom= getcustom('pay_huifu_fenzhang');
                $lot_device_custom = getcustom('lot_device');
                if(getcustom('pay_huifu')){
                    //4汇付天下斗拱 如果商户开启独立收款
                    $huifuparams = [];
                    if($huifu_fenzhang_custom){
                        $huifu_fenzhang = [];//扩展配置，分账类型和分账对象
                        if(in_array($tablename,['shop','maidan','lot_device'])){
                            $huifuparams['delay_acct_flag'] = 'N';
                            if($bid > 0 ){
                                $business = Db::name('business')->where('aid', $aid)->where('id',$bid)->find();
                                //开启独立收款 使用服务商的信息
                                if($business['huifu_business_status'] ==1){
                                    //平台的费率的分账对象
                                    $bset = getBusinessSysset($aid);
                                    $platfrom_huifu_sys_id =$appinfo['huifu_sys_id'];//平台商户号，用于平台抽成
                                    $appinfo['huifu_id'] = $business['huifu_id'];//商户号
                                    //使用服务商的信息

                                    $huifu_appinfo = getSysset('huifuset');
                                    if(getcustom('pay_huifu_fenzhang_backstage')){
                                        //后台独立设置服务商
                                        $huifuset_backstage = getAdminSet($aid, 'huifuset');
                                        $backstage_arr = $huifuset_backstage ? json_decode($huifuset_backstage,true) : [];
                                        if($huifuset_backstage && $backstage_arr &&  $backstage_arr['huifu_sys_id']){
                                            $huifu_appinfo = $backstage_arr;
                                        }
                                    }
                                    if($huifu_appinfo){
                                        $appinfo['huifu_sys_id'] = $huifu_appinfo['huifu_sys_id'];//渠道商的huifu_id
                                        $appinfo['huifu_id'] = $business['huifu_id'];//商户的huifu_id
                                        $appinfo['huifu_product_id'] = $huifu_appinfo['huifu_product_id'];
                                        $appinfo['huifu_merch_private_key'] = $huifu_appinfo['huifu_merch_private_key'];
                                        $appinfo['huifu_public_key'] =$huifu_appinfo['huifu_public_key'];
                                    }
                                    //获取分账信息
                                    $huifuparams['delay_acct_flag'] = 'N';
                                    //使用延时分账时
                                    $chouchengmoney = 0;
                                    $realmoney = $price;//用于计算最终价格
                                    $totalcommission = 0;
                                    if ($business['delay_acct_flag'] == 1) { //延时分账
                                        if ($tablename == 'maidan' || $tablename == 'lot_device') {
                                            //计算总的抽成金额
                                            if ($business['feepercent'] > 0) {
                                                $chouchengmoney = floatval($business['feepercent']) * 0.01 * $price;
                                            }
                                            //扣除：商家发佣金，扣除商家的钱 ；不扣除：平台发放佣金，扣除平台的钱，也就是抽成
                                            if($tablename == 'maidan'){
                                                $commission_data = \app\common\order::getMaidanCommission($aid, $bid,$mid, $price);
                                                if($commission_data['parent1commission'] && $commission_data['parent1']){
                                                    $totalcommission += $commission_data['parent1commission'] ;
                                                }
                                                if($commission_data['parent2commission'] && $commission_data['parent2']){
                                                    $totalcommission += $commission_data['parent2commission'] ;
                                                }
                                            }
                                        } else {//商城需要计算商品的独立费率
                                            $order = Db::name('shop_order')->where('aid', $aid)->where('bid', $bid)->where('ordernum', $ordernum)->find();
                                            $choucheng_data = \app\common\Order::calculPlatformFeepercent($aid,$order);
                                            $chouchengmoney =  $choucheng_data['platform_choucheng_money'];
                                            $realmoney =  $choucheng_data['totalprice'];
                                            $order = Db::name($tablename.'_order')->where('aid', $aid)->where('bid', $bid)->where('ordernum', $ordernum)->find();
                                            if($order){
                                                $totalcommission = Db::name('member_commission_record')->where('aid',$aid)->where('orderid',$order['id'])->where('type',$tablename)->sum('commission');
                                            }
                                        }
                                        //用于计算佣金
                                        if ($totalcommission > 0) {
                                            //修改为  多商户独立收款的情况下，分销不能直接分账给会员，商户抽成+会员分销，全部分给平台
                                            //直接设置为扣除
                                            $business_price = $realmoney - $chouchengmoney ;
                                            if($bset['commission_kouchu'] == 1){
                                                $business_price -=  $totalcommission;
                                                $chouchengmoney +=  $totalcommission; //商户抽成+会员分销，全部分给平台,会员提现，平台给会员打款
                                            }
                                        } else {
                                            $business_price = $realmoney - $chouchengmoney;
                                        }
                                        if (getcustom('member_dedamount')) {
                                            //查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                                            $resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid, $bid, $tablename, $ordernum, $price);
                                            if ($resrl && $resrl['status'] == 1) {
                                                $chouchengmoney = $resrl['chouchengmoney'];
                                            }
                                        }
                                        //汇付的最高可到80% 不需要判断30%
                                        if ($chouchengmoney < $price * 0.8 && $chouchengmoney > 0) {
                                            $huifu_fenzhang[] = ['huifu_id' => $platfrom_huifu_sys_id, 'div_amt' => dd_money_format($chouchengmoney)];
                                        }
                                        //商户独立收款也作为分账体，减去抽成，减去佣金部分才是商户所得
                                        if ($business_price > 0) {
                                            $huifu_fenzhang[] = ['huifu_id' => $business['huifu_id'], 'div_amt' => dd_money_format($business_price)];
                                        }
                                        $huifuparams['fenzhangdata'] = json_encode($huifu_fenzhang, JSON_UNESCAPED_UNICODE);
                                        $huifuparams['delay_acct_flag'] = 'Y';
                                    }
                                }
                            }else{
                                $huifu = new \app\custom\Huifu([], $aid, $bid);
                                $commission_fenzhang = [];
                                $huifu_send_commission = getAdminSet($aid, 'huifu_send_commission', true);
                                if($huifu_send_commission==1) {
                                    $commission_fenzhang = $huifu->getHuifuFenzhangData($aid, $bid, $ordernum, $tablename);
                                    \think\facade\Log::info([
                                        'file' => __FILE__,
                                        'line' => __LINE__,
                                        '$platform_commission_fenzhang' => $commission_fenzhang
                                    ]);
                                    $totalcommission = 0;
                                    $commission_fenzhang = $huifu->getHuifuFenzhangData($aid, $bid, $ordernum, $tablename);
                                    foreach ($commission_fenzhang as $cf) {
                                        $totalcommission += $cf['div_amt'];
                                    }
                                    //总支付金额1元 < 佣金3元，大于1元，不再走分账
                                    if($price < $totalcommission){
                                        $commission_fenzhang = [];
                                    }
                                    if ($commission_fenzhang) $huifu_fenzhang = $commission_fenzhang;
                                }
                                if($lot_device_custom){
                                    if($tablename == 'lot_device'){
                                        $huifu_fenzhang_jiangli=Db::name('lot_device_set')->where('aid',$aid)->value('huifu_fenzhang_jiangli');
                                        if($huifu_fenzhang_jiangli){
                                            //获取奖励
                                            $lot_device_order= Db::name('lot_device_order')->where('aid',$aid)->where('bid',$bid)->where('ordernum',$ordernum)->field('device_id,jiangli_money')->find();
                                            if($lot_device_order['jiangli_money'] > 0){
                                                $mdmid_huifu_id =  Db::name('lot_device')->alias('lot_device')
                                                    ->join('member member','member.id = lot_device.mdmid')
                                                    ->where('lot_device.aid',$aid)->where('lot_device.bid',$bid)
                                                    ->where('lot_device.id',$lot_device_order['device_id'])
                                                    ->value('huifu_id');
                                                if($mdmid_huifu_id){
                                                    $lot_device_fenzhang[] =  ['huifu_id' => $mdmid_huifu_id, 'div_amt' => $lot_device_order['jiangli_money']];
                                                    $huifu_fenzhang = array_merge($huifu_fenzhang, $lot_device_fenzhang);
                                                }
                                            }
                                        }
                                    }
                                }
                                if($huifu_fenzhang){
                                    $huifuparams['fenzhangdata'] = json_encode($huifu_fenzhang, JSON_UNESCAPED_UNICODE);
                                    $huifuparams['delay_acct_flag'] = 'Y';//Y代表延时分账 
                                }
                            }
                        }
                    }
                    $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,$mid,$title,$ordernum,$price,$tablename,$notify_url,$huifuparams);
                    $huifu->setTradeType(platform);
                    $huifu->setPayType('wxpay');
                    $rs = $huifu->jspay();
                    return $rs;
                }
            }
            elseif($appinfo['wxpay_type']==6){
                if(getcustom('pay_allinpay')){
                    //通联支付 云商通
                    $yunstuser = Db::name('member_allinpay_yunst_user')->where('mid',$mid)->where('aid', $aid)->where('memberType',3)->find();
                    if(!$yunstuser){
                        //通联支付 云商通 无感自动注册会员(暂时仅微信小程序、微信公众号)
                        $autocreateuser = \app\custom\AllinpayYunst::autocreateuser($aid,$mid,'mp');
                        if(!$autocreateuser || $autocreateuser['status'] != 1){
                            $msg = $autocreateuser && $autocreateuser['msg']?$autocreateuser['msg']:'操作失败';
                            return ['status'=>0,'msg'=>$msg];
                        }
                    }
                    $params = [
                        'aid'=>$aid,'bid'=>$bid,'mid'=>$mid,'platform'=>'mp',
                        'title'=>$title,'ordernum'=>$ordernum,'tablename'=>$tablename,
                        'payerId'=>$yunstuser['bizUserId'],
                        'amount'=>$price,
                    ];
                    $rs = \app\custom\AllinpayYunst::consumeApply($params);
                    return $rs;
                }
            }
            elseif($appinfo['wxpay_type'] == 10){
				if(getcustom('pay_qilinshuzi')){
					//麒麟数字
					$params = [
						'aid'       => $aid,
						'mid'       => $mid,
						'bid'       => $bid,
						'platform'  => platform,
						'tablename' => $tablename,
						'title'     => $title,
						'ordernum'  => $ordernum,
						'money'     => $price,
						'openid'    => $openid,
						'appid'     => $appid,
						'paytype'   => 'WECHAT'
					];
					return \app\custom\QilinshuziPay::mppay($appinfo,$params);
				}
			}
			$package['attach'] = $aid.':'.$tablename.':mp';
		}
		
        if(getcustom('commission_fenzhang_wxpay',$aid)) {
            //权限
            $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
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

            $commission_fenzhang_wxpay = getAdminSet($aid, 'commission_fenzhang_wxpay', true);
            if($authfzwxpay && $commission_fenzhang_wxpay == 1){
                $package['profit_sharing'] = 'Y';
            }
        }

		$package['nonce_str'] = random(8);
		$package['body'] = mb_substr($title,0,42);
		$package['out_trade_no'] = $ordernum;
		$package['total_fee'] = bcmul($price, 100, 0);
		//$package['spbill_create_ip'] = CLIENT_IP;
		//$package['time_start'] = date('YmdHis', TIMESTAMP);
		//$package['time_expire'] = date('YmdHis', TIMESTAMP + 600);
		$package['notify_url'] = $notify_url;
		$package['trade_type'] = 'JSAPI';
		ksort($package, SORT_STRING);
		$string1 = '';
		foreach ($package as $key => $v) {
			if (empty($v)) {
				continue;
			} 
			$string1 .= "{$key}={$v}&";
		}
		$string1 .= "key=".$mchkey;
		$package['sign'] = strtoupper(md5($string1));
		$dat = array2xml($package);
		//dump($price);
		//dump($package);
		//dump($dat);
		//dump($mchkey);
        //文档 https://pay.weixin.qq.com/wiki/doc/api/wxa/wxa_api.php?chapter=9_1
		$response = request_post('https://api.mch.weixin.qq.com/pay/unifiedorder', $dat);
		
		$xml = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
		if (strval($xml->return_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->return_msg)];
		} 
		if (strval($xml->result_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->err_code_des)];
		}
		$prepayid = $xml->prepay_id;
		$wOpt = [];
		if(platform=='wx'){
			$wOpt['appId'] = $appid;
		}else{
			$wOpt['appId'] = $package['appid'];
		}
		$wOpt['timeStamp'] = time()."";
		$wOpt['nonceStr'] = random(8);
		$wOpt['package'] = 'prepay_id=' . $prepayid;
		$wOpt['signType'] = 'MD5';
		ksort($wOpt, SORT_STRING);
		foreach ($wOpt as $key => $v) {
			$string .= "{$key}={$v}&";
		}
		$string .= "key=".$mchkey;
		$wOpt['paySign'] = strtoupper(md5($string));
		return ['status'=>1,'data'=>$wOpt];
	}
	//创建微支付 微信小程序 https://pay.weixin.qq.com/wiki/doc/api/jsapi.php?chapter=9_1
	//微信小程序 v3统一下单文档 https://pay.weixin.qq.com/doc/v3/merchant/4012791897
    //wxpay_type 枚举值汇总 https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwKTcT9kNuQa0MtULMT3
	public static function build_wx($aid,$bid,$mid,$title,$ordernum,$price,$tablename,$notify_url='',$openid='',$from_app=0){
        $title = removeEmoj(htmlspecialchars(stripslashes($title)));
        $title = str_replace("\t", " ", $title);
        $title = str_replace('/',' ',$title);
        $title = mb_substr($title,0,42);
		if(!$notify_url) $notify_url = PRE_URL.'/notify.php';
		$time = time();
		$member = Db::name('member')->where('id',$mid)->find();
		$package = array();
		$appinfo = \app\common\System::appinfo($aid,'wx');
        if(getcustom('pay_huifu_only') && getcustom('pay_huifu')){
            $appinfo['wxpay_type'] = 4; //只显示汇付支付通道，其他支付通道关闭
        }
        if(getcustom('pay_huifu_apptowx')){
            if($from_app){
                $appinfo_app = \app\common\System::appinfo($aid,'app');
                $appinfo['wxpay_type'] = $appinfo_app['wxpay_type'];
                $appinfo['huifu_sys_id'] = $appinfo_app['huifu_sys_id_app'];
                $appinfo['huifu_product_id'] = $appinfo_app['huifu_product_id_app'];
                $appinfo['huifu_merch_public_key'] = $appinfo_app['huifu_merch_public_key_app'];
                $appinfo['huifu_merch_private_key'] = $appinfo_app['huifu_merch_private_key_app'];
                $appinfo['huifu_public_key'] = $appinfo_app['huifu_public_key_app'];
            }
        }
		$appid = $appinfo['appid'];
		if($member){
            $openid = $member[platform.'openid'];
        }
		
		if($tablename == 'shop'){
			$order_detail = [];
			$order = Db::name('shop_order')->where('aid', $aid)->where('ordernum',$ordernum)->find();
			if($order['fromwxvideo'] == 1){
				if(!$order['wxvideo_order_id']){
					$rs = \app\common\Wxvideo::createorder($order['id']);
					if($rs['status'] == 0){
						return $rs;
					}
				}
				//生成支付参数
				$url = 'https://api.weixin.qq.com/shop/order/getpaymentparams?access_token='.\app\common\Wechat::access_token($aid,'wx');
				$rs = curl_post($url,jsonEncode(['out_order_id'=>strval($order['id']),'openid'=>$openid]));
				$rs = json_decode($rs,true);
				if($rs['errcode'] == 0 && $rs['payment_params']){
					$wOpt = $rs['payment_params'];
					return ['status'=>1,'data'=>$wOpt,'fromwxvideo'=>1];
				}else{
					return ['status'=>0,'msg'=>\app\common\Wechat::geterror($rs)];
				}
			}
		}

		if($appinfo['wxpay_type'] == 2){//二级商户模式
			$url = 'https://api.weixin.qq.com/shop/pay/createorder?access_token='.\app\common\Wechat::access_token($aid,'wx');
			$postdata = [];
			$postdata['openid'] = $openid;
			$postdata['combine_trade_no'] = 'P'.$ordernum;
			$postdata['sub_orders'] = [['mchid'=>$appinfo['wxpay_sub_mchid2'],'amount'=>intval(bcmul($price, 100,0)),'trade_no'=>$ordernum,'description'=>$title]];
			$rs = curl_post($url,jsonEncode($postdata));
			$rs = json_decode($rs,true);
			//Log::write($rs);
			if($rs['errcode'] == 0 && $rs['payment_params']){
				$wOpt = $rs['payment_params'];
				return ['status'=>1,'data'=>$wOpt,'wxpay_type'=>2];
			}else{
				return ['status'=>0,'msg'=>\app\common\Wechat::geterror($rs)];
			}
		}

		$isbusinesspay = false;
		if($bid > 0){
			$business = Db::name('business')->where('id',$bid)->find();
			if($business['sxpay_mno']){
				$rs = \app\custom\Sxpay::build_wx($aid,$bid,$mid,$title,$ordernum,$price,$tablename);
				return $rs;
			}
			$bset = getBusinessSysset($aid);
			if($bset['wxfw_status'] == 1){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$package['appid'] = $bset['wxfw_appid'];
					$package['mch_id'] = $bset['wxfw_mchid'];
					$package['sub_appid'] = $appid;
					$package['sub_openid'] = $openid;
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $bset['wxfw_mchkey'];

					$chouchengmoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }

					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					if($bset['commission_kouchu'] == 1){
						$commission = self::getcommission($tablename,$ordernum);
					}else{
						$commission = 0;
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }

					$chouchengmoney = $chouchengmoney + $commission;
					if(getcustom('member_dedamount')){
						//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                    	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($resrl && $resrl['status'] == 1){
                    		$chouchengmoney = $resrl['chouchengmoney'];
                    	}
                    }
					if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}
					$package['attach'] = $aid.':'.$tablename.':wx:'.$bid;
				}
			}elseif($bset['wxfw_status'] == 2){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$dbwxpayset = getSysset('wxpayset');
					if(!$dbwxpayset){
						return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
					}
					$package['appid'] = $dbwxpayset['appid'];
					$package['mch_id'] = $dbwxpayset['mchid'];
					$package['sub_appid'] = $appid;
					$package['sub_openid'] = $openid;
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $dbwxpayset['mchkey'];

					$feemoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }

					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$feemoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$feemoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					$chouchengmoney = 0;
					$admindata = Db::name('admin')->where('id',$aid)->find();
					if($admindata['chouchengset']==0){ //默认抽成
						if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
							if($dbwxpayset['chouchengset'] == 1){
								//$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
								$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $feemoney;
								if($dbwxpayset['chouchengmin'] && $chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
									$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
								}
							}else{
								$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
							}
						}
					}elseif($admindata['chouchengset']==1){ //按比例抽成
						//$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
						$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $feemoney;
						if($chouchengmoney < floatval($admindata['chouchengmin'])){
							$chouchengmoney = floatval($admindata['chouchengmin']);
						}
					}elseif($admindata['chouchengset']==2){ //按固定金额抽成
						$chouchengmoney = floatval($admindata['chouchengmoney']);
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }
                    if(getcustom('member_dedamount')){
						//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                    	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($resrl && $resrl['status'] == 1){
                    		$chouchengmoney = $resrl['chouchengmoney'];
                    	}
                    }
					if($chouchengmoney > 0 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}else{
						$chouchengmoney = 0;
						//if($business['feepercent'] > 0){
						//	$chouchengmoney = floatval($business['feepercent']) * 0.01 * $price;
						//}
						$chouchengmoney = $chouchengmoney + $feemoney;

						if($bset['commission_kouchu'] == 1){
							$commission = self::getcommission($tablename,$ordernum);
						}else{
							$commission = 0;
						}

						$chouchengmoney = $chouchengmoney + $commission;
						if(getcustom('member_dedamount')){
							//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
	                    	if($resrl && $resrl['status'] == 1){
	                    		$chouchengmoney = $resrl['chouchengmoney'];
	                    	}
	                    }
						if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

						if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
							$package['profit_sharing'] = 'Y';
						}
					}
					$package['attach'] = $aid.':'.$tablename.':wx:'.$bid;
				}
			}
		}

		if(!$isbusinesspay){
			if($appinfo['wxpay_type']==0){
				$package['appid'] = $appid;
				$package['mch_id'] = $appinfo['wxpay_mchid'];
				$package['openid'] = $openid;
				$mchkey = $appinfo['wxpay_mchkey'];
			}elseif($appinfo['wxpay_type']==3){//随行付
				$rs = \app\custom\Sxpay::build_wx($aid,$bid,$mid,$title,$ordernum,$price,$tablename);
				return $rs;
			}
            elseif($appinfo['wxpay_type']==1){//服务商模式
				$dbwxpayset = getSysset('wxpayset');
				if(!$dbwxpayset){
					return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
				}
				$package['appid'] = $dbwxpayset['appid'];
				$package['sub_appid'] = $appid;
				$package['sub_openid'] = $openid;
				$package['mch_id'] = $dbwxpayset['mchid'];
				$package['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
				$mchkey = $dbwxpayset['mchkey'];

				$chouchengmoney = 0;
				$admindata = Db::name('admin')->where('id',$aid)->find();
				if($admindata['chouchengset']==0){ //默认抽成
					if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
						if($dbwxpayset['chouchengset'] == 1){
							$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
							if($dbwxpayset['chouchengmin'] && $chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
								$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
							}
						}else{
							$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
						}
					}
				}elseif($admindata['chouchengset']==1){ //按比例抽成
					$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
					if($chouchengmoney < floatval($admindata['chouchengmin'])){
						$chouchengmoney = floatval($admindata['chouchengmin']);
					}
				}elseif($admindata['chouchengset']==2){ //按固定金额抽成
					$chouchengmoney = floatval($admindata['chouchengmoney']);
				}
				if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
					$package['profit_sharing'] = 'Y';
				}
			}
            elseif($appinfo['wxpay_type']==4) {//汇付斗拱
                $huifu_fenzhang_custom = getcustom('pay_huifu_fenzhang');
                $lot_device_custom = getcustom('lot_device');
                $pay_huifu_preorder_embedded = getcustom('pay_huifu_preorder_embedded', $aid);
                if (getcustom('pay_huifu')) {
                    //4汇付天下斗拱 如果商户开启独立收款
                    $huifuparams = [];
                    if ($huifu_fenzhang_custom) {
                        $huifu_fenzhang = [];//扩展配置，分账类型和分账对象
                        if (in_array($tablename, ['shop', 'maidan','lot_device'])) {
                            $huifuparams['delay_acct_flag'] = 'N';
                            if ($bid > 0) {
                                $business = Db::name('business')->where('aid', $aid)->where('id', $bid)->find();
                                //开启独立收款 使用服务商的信息
                                if ($business['huifu_business_status'] == 1) {
                                    //平台的费率的分账对象
                                    $bset = getBusinessSysset($aid);
                                    $platfrom_huifu_sys_id =$appinfo['huifu_sys_id'];//平台商户号，用于平台抽成 
                                    $appinfo['huifu_id'] = $business['huifu_id'];//商户号
                                    //使用服务商的信息

                                    $huifu_appinfo = getSysset('huifuset');
                                    if (getcustom('pay_huifu_fenzhang_backstage')) {
                                        //后台独立设置服务商
                                        $huifuset_backstage = getAdminSet($aid, 'huifuset');
                                        $backstage_arr = $huifuset_backstage ? json_decode($huifuset_backstage,true) : [];
                                        if($huifuset_backstage && $backstage_arr &&  $backstage_arr['huifu_sys_id']){
                                            $huifu_appinfo = $backstage_arr;
                                        }
                                    }
                                    if ($huifu_appinfo) {
                                        $appinfo['huifu_sys_id'] = $huifu_appinfo['huifu_sys_id'];//渠道商的huifu_id
                                        $appinfo['huifu_id'] = $business['huifu_id'];//商户的huifu_id
                                        $appinfo['huifu_product_id'] = $huifu_appinfo['huifu_product_id'];
                                        $appinfo['huifu_merch_private_key'] = $huifu_appinfo['huifu_merch_private_key'];
                                        $appinfo['huifu_public_key'] = $huifu_appinfo['huifu_public_key'];
                                    }
                                    //获取分账信息
                                    $huifuparams['delay_acct_flag'] = 'N';
                                    //使用延时分账时
                                    $chouchengmoney = 0;
                                    $realmoney = $price;//用于计算最终价格
                                    $totalcommission = 0;
                                    if ($business['delay_acct_flag'] == 1) { //延时分账
                                        if ($tablename == 'maidan' || $tablename == 'lot_device') {
                                            //计算总的抽成金额
                                            if ($business['feepercent'] > 0) {
                                                $chouchengmoney = floatval($business['feepercent']) * 0.01 * $price;
                                            }
                                            //扣除：商家发佣金，扣除商家的钱 ；不扣除：平台发放佣金，扣除平台的钱，也就是抽成
                                            if($tablename == 'maidan'){
                                                $commission_data = \app\common\order::getMaidanCommission($aid, $bid,$mid, $price);
                                                if($commission_data['parent1commission'] && $commission_data['parent1']){
                                                    $totalcommission += $commission_data['parent1commission'] ;
                                                }
                                                if($commission_data['parent2commission'] && $commission_data['parent2']){
                                                    $totalcommission += $commission_data['parent2commission'] ;
                                                }
                                            }
                                        } else {//商城需要计算商品的独立费率
                                            $order = Db::name('shop_order')->where('aid', $aid)->where('bid', $bid)->where('ordernum', $ordernum)->find();
                                            $choucheng_data = \app\common\Order::calculPlatformFeepercent($aid,$order);
                                            $chouchengmoney =  $choucheng_data['platform_choucheng_money'];
                                            $realmoney =  $choucheng_data['totalprice'];
                                            $order = Db::name($tablename.'_order')->where('aid', $aid)->where('bid', $bid)->where('ordernum', $ordernum)->find();
                                            if($order){
                                                $totalcommission = Db::name('member_commission_record')->where('aid',$aid)->where('orderid',$order['id'])->where('type',$tablename)->sum('commission');
                                            }
                                        }
                                        //用于计算佣金
                                        if ($totalcommission > 0) {
                                            //修改为  多商户独立收款的情况下，分销不能直接分账给会员，商户抽成+会员分销，全部分给平台
                                            $business_price = $realmoney - $chouchengmoney;
                                            if($bset['commission_kouchu'] == 1){
                                                $business_price -=  $totalcommission;
                                                $chouchengmoney +=  $totalcommission; //商户抽成+会员分销，全部分给平台,会员提现，平台给会员打款
                                            }
                                        } else {
                                            $business_price = $realmoney - $chouchengmoney;
                                        }
                                        if (getcustom('member_dedamount')) {
                                            //查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                                            $resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid, $bid, $tablename, $ordernum, $price);
                                            if ($resrl && $resrl['status'] == 1) {
                                                $chouchengmoney = $resrl['chouchengmoney'];
                                            }
                                        }
                                        //汇付的最高可到80% 不需要判断30%
                                        if ($chouchengmoney < $price * 0.8 && $chouchengmoney > 0) {
                                            $huifu_fenzhang[] = ['huifu_id' => $platfrom_huifu_sys_id, 'div_amt' => dd_money_format($chouchengmoney)];
                                        }
                                        //商户独立收款也作为分账体，减去抽成，减去佣金部分才是商户所得
                                        if ($business_price > 0) {
                                            $huifu_fenzhang[] = ['huifu_id' => $business['huifu_id'], 'div_amt' => dd_money_format($business_price)];
                                        }
                                        $huifuparams['fenzhangdata'] = json_encode($huifu_fenzhang, JSON_UNESCAPED_UNICODE);
                                        $huifuparams['delay_acct_flag'] = 'Y';
                                    }
                                }
                            } else {
                                $huifu = new \app\custom\Huifu([], $aid, $bid);
                                $huifu_send_commission = getAdminSet($aid, 'huifu_send_commission', true);
                                if ($huifu_send_commission == 1) {
                                    $commission_fenzhang = $huifu->getHuifuFenzhangData($aid, $bid, $ordernum, $tablename);
                                    \think\facade\Log::info([
                                        'file' => __FILE__,
                                        'line' => __LINE__,
                                        '$platform_commission_fenzhang' => $commission_fenzhang
                                    ]);
                                    $totalcommission = 0;
                                    $commission_fenzhang = $huifu->getHuifuFenzhangData($aid, $bid, $ordernum, $tablename);
                                    foreach ($commission_fenzhang as $cf) {
                                        $totalcommission += $cf['div_amt'];
                                    }
                                    //总支付金额1元 < 佣金3元，大于1元，不再走分账
                                    if($price < $totalcommission){
                                        $commission_fenzhang = [];
                                    }
                                    if ($commission_fenzhang) $huifu_fenzhang = $commission_fenzhang;
                                }
                                if($lot_device_custom){
                                    if($tablename == 'lot_device'){
                                        $huifu_fenzhang_jiangli=Db::name('lot_device_set')->where('aid',$aid)->value('huifu_fenzhang_jiangli');
                                        if($huifu_fenzhang_jiangli){
                                            //获取奖励
                                            $lot_device_order= Db::name('lot_device_order')->where('aid',$aid)->where('bid',$bid)->where('ordernum',$ordernum)->field('device_id,jiangli_money')->find();
                                            if($lot_device_order['jiangli_money'] > 0){
                                                $mdmid_huifu_id =  Db::name('lot_device')->alias('lot_device')
                                                    ->join('member member','member.id = lot_device.mdmid')
                                                    ->where('lot_device.aid',$aid)->where('lot_device.bid',$bid)
                                                    ->where('lot_device.id',$lot_device_order['device_id'])
                                                    ->value('huifu_id');
                                                if($mdmid_huifu_id && $lot_device_order['jiangli_money'] <= $price){
                                                    $lot_device_fenzhang[] =  ['huifu_id' => $mdmid_huifu_id, 'div_amt' => $lot_device_order['jiangli_money']];
                                                    $huifu_fenzhang = array_merge($huifu_fenzhang, $lot_device_fenzhang);
                                                }
                                            }
                                        }
                                      
                                    }
                                }
                                if($huifu_fenzhang){
                                    $huifuparams['fenzhangdata'] = json_encode($huifu_fenzhang, JSON_UNESCAPED_UNICODE);
                                    $huifuparams['delay_acct_flag'] = 'Y';//Y代表延时分账 
                                }

                            }
                        }
                    }
                    $huifu = new \app\custom\Huifu($appinfo, $aid, $bid, $mid, $title, $ordernum, $price, $tablename, $notify_url, $huifuparams);
                    $huifu->setTradeType(platform);
                    $huifu->setPayType('wxpay');
                    if ($pay_huifu_preorder_embedded && $appinfo['huifu_embedded'] == 1) {
                        //预下单半屏小程序
                        $rs = $huifu->preorder();
                    } else {
                        $rs = $huifu->jspay();
                    }

                    return $rs;
                }
            }
            elseif($appinfo['wxpay_type']==6){
                if(getcustom('pay_allinpay')){
                    //通联支付 云商通
                    $yunstuser = Db::name('member_allinpay_yunst_user')->where('mid',$mid)->where('aid', $aid)->where('memberType',3)->find();
                    if(!$yunstuser){
                        //通联支付 云商通 无感自动注册会员(暂时仅微信小程序、微信公众号)
                        $autocreateuser = \app\custom\AllinpayYunst::autocreateuser($aid,$mid,'wx');
                        if(!$autocreateuser || $autocreateuser['status'] != 1){
                            $msg = $autocreateuser && $autocreateuser['msg']?$autocreateuser['msg']:'操作失败';
                            return ['status'=>0,'msg'=>$msg];
                        }
                    }
                    $params = [
                        'aid'=>$aid,'bid'=>$bid,'mid'=>$mid,'platform'=>'wx',
                        'title'=>$title,'ordernum'=>$ordernum,'tablename'=>$tablename,
                        'payerId'=>$yunstuser['bizUserId'],
                        'amount'=>$price,
                    ];
                    $rs = \app\custom\AllinpayYunst::consumeApply($params);
                    return $rs;
                }
            }
            elseif($appinfo['wxpay_type']==8) {
                //b2b模式 https://developers.weixin.qq.com/miniprogram/dev/api/payment/wx.requestCommonPayment.html
                $package['appid'] = $appid;
                $package['mch_id'] = $appinfo['wxpay_b2b_mchid'];
                $package['openid'] = $openid;
                $mchkey = $appinfo['wxpay_b2b_mchkey'];
            }
            elseif($appinfo['wxpay_type']==10){
				if(getcustom('pay_qilinshuzi')){
					//麒麟数字
					$isScreen = Db::name('qilinshuzi_set')->where('aid', $aid)->value('wx_embedded');
					$params = [
						'aid'       => $aid,
						'mid'       => $mid,
						'bid'       => $bid,
						'platform'  => platform,
						'tablename' => $tablename,
						'title'     => $title,
						'ordernum'  => $ordernum,
						'money'     => $price,
						'openid'    => $openid,
						'paytype'   => 'WECHAT'
					];
					return \app\custom\QilinshuziPay::miniProgramPay($appinfo,$params,$isScreen);
				}
			}

            $package['attach'] = $aid.':'.$tablename.':wx';
		}
		

        if(getcustom('commission_fenzhang_wxpay',$aid)) {
            //权限
            $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            //如果开启了实际到账单独设置权限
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

            $commission_fenzhang_wxpay = getAdminSet($aid, 'commission_fenzhang_wxpay', true);
            if($authfzwxpay && $commission_fenzhang_wxpay == 1){
                $package['profit_sharing'] = 'Y';
            }
        }

        // 海外版
        if(getcustom('wxpay_global') && $appinfo['wxpay_type']==9){
        	// 配置参数

            $merchantId = $appinfo['wxpay_mchid_global'];
			$merchantPrivateKeyFilePath = ROOT_PATH.$appinfo['wxpay_apiclient_key_global'];
			$merchantPrivateKeyInstance = PemUtil::loadPrivateKey($merchantPrivateKeyFilePath); // 私钥文件路径
			$merchantCertificateSerial = $appinfo['wxpay_serial_no_global'];
			$platformCertificateFilePath = ROOT_PATH.$appinfo['wxpay_wechatpay_pem_global'];
			$plate_pem = file_get_contents( $platformCertificateFilePath);
			$platformPublicKeyInstance = Rsa::from($plate_pem, Rsa::KEY_TYPE_PUBLIC);
			$platformCertificateSerial = PemUtil::parseCertificateSerialNo($plate_pem);

			// init a API V3 instance
			$instance = Builder::factory([
			    'mchid'      => $merchantId,
			    'serial'     => $merchantCertificateSerial,
			    'privateKey' => $merchantPrivateKeyInstance,
			    'base_uri'   => 'https://apihk.mch.weixin.qq.com', // 强制香港节点
			    'certs'      => [
			        $platformCertificateSerial => $platformPublicKeyInstance,
			    ],
			]); 

            $file_name = ROOT_PATH.'runtime/wxpay.log';
			file_put_contents($file_name,date('Y-m-d H:i:s').json_encode($instance)."\r\n",FILE_APPEND);
        	$notify_url = PRE_URL.'/notify/global/'.$aid;

        	// 统一下单参数
			$params = [
			    'appid' => $appid,
			    'mchid' => $appinfo['wxpay_mchid_global'],
			    'description' => $title,
			    'out_trade_no' => $ordernum,
			    "merchant_category_code" => $appinfo['wxpay_mcc_global'],
			    'notify_url' => $notify_url,
			    "trade_type"=>"JSAPI",
			    'amount' => [
			        'total' =>  intval(bcmul($price, 100, 0)), // 金额（单位：分）
			        'currency' => $appinfo['currency_global'], // 货币类型（如 HKD、SGD）
			    ],
			    'payer' => [
			        'openid' => $openid,
			    ]
			];

			// 调用统一下单接口
			$response = $instance->chain('v3/global/transactions/jsapi')->post(['json' => $params]);

			// 解析返回结果
			if ($response->getStatusCode() === 200) {
			    $result = json_decode($response->getBody(), true);
			    $prepayId = $result['prepay_id'];

			    // 生成支付参数
			    $timeStamp = strval($time);
			    $nonceStr = random(8);
			    $package = 'prepay_id=' . $prepayId;
			    $signature = Rsa::sign(
			        "{$appid}\n{$timeStamp}\n{$nonceStr}\n{$package}\n",
			        $merchantPrivateKeyInstance
			    );

			    // 返回支付参数给前端
			    $payParams = [
			        'timeStamp' => $timeStamp,
			        'nonceStr' => $nonceStr,
			        'package' => $package,
			        'signType' => 'RSA',
			        'paySign' => $signature,
			    ];
			    return ['status'=>1,'data'=>$payParams];
			} else {
			    return ['status'=>0,'msg'=>'支付失败：' . $response->getBody()];
			}
        }

        $package['nonce_str'] = random(8);
		$package['body'] = $title;
		$package['out_trade_no'] = $ordernum;
		$package['total_fee'] = bcmul($price, 100, 0);
		//$package['spbill_create_ip'] = CLIENT_IP;
		//$package['time_start'] = date('YmdHis', TIMESTAMP);
		//$package['time_expire'] = date('YmdHis', TIMESTAMP + 600);
		$package['notify_url'] = $notify_url;
		$package['trade_type'] = 'JSAPI';
		ksort($package, SORT_STRING);
		$string1 = '';
		foreach ($package as $key => $v) {
			if (empty($v)) {
				continue;
			} 
			$string1 .= "{$key}={$v}&";
		}
		$string1 .= "key=".$mchkey;
		$package['sign'] = strtoupper(md5($string1));
		$dat = array2xml($package);

        if($appinfo['wxpay_type']==8) {
            //b2b模式 https://developers.weixin.qq.com/miniprogram/dev/api/payment/wx.requestCommonPayment.html
            //https://developers.weixin.qq.com/miniprogram/dev/platform-capabilities/industry/B2b_store_assistant.html#_3-3-%E6%94%AF%E4%BB%98%E4%B8%8E%E9%80%80%E6%AC%BE

            //生成支付交易流水
            $pay_transaction = \app\common\Common::createPayTransaction($aid,$ordernum,$tablename);
            if(!$pay_transaction){
                return ['status'=>0,'data'=>'生成交易流水失败'];
            }
            $ordernum = $pay_transaction['transaction_num'];

            $signData = [
                'mchid' => $package['mch_id'],
                'out_trade_no' => $ordernum,
                'description' => $package['body'],
                'amount' => [
                    'order_amount'=> intval($package['total_fee']),//必须是整型！！！
                    'currency'=>'CNY'
                ],
                'attach'=>$package['attach'],
                'env'=>0//0	生产环境/现网环境,1沙箱环境/测试环境
            ];
            $b2bData['signData'] = $signData;
            $b2bData['signDatajson'] = jsonEncode($signData);
            //用户态签名 signature = to_hex(hmac_sha256(sessionKey,signData))
            $sessionKey = $member['session_key'];
            $appkey = $appinfo['wxpay_b2b_appkey'];
            $b2bData['signature'] = self::b2b_signature(jsonEncode($b2bData['signData']), $sessionKey);
            //appKey	可通过小程序MP查看：门店助手 -> 支付管理 -> 商户号管理查看详情->基本配置中的沙箱AppKey和现网AppKey。注意：记得根据env值选择不同AppKey，env = 0对应现网AppKey，env = 1对应沙箱AppKey	获得方式相同，服务器API只用现网AppKey，不区分环境
            $b2bData['paySig'] = self::b2b_pay_sig('requestCommonPayment',jsonEncode($b2bData['signData']), $appkey);
            return ['status'=>1,'data'=>$b2bData];
        }
		//dump($price);
		//dump($package);
		//dump($dat);
		//dump($mchkey);
        //文档 https://pay.weixin.qq.com/wiki/doc/api/wxa/wxa_api.php?chapter=9_1
		$response = request_post('https://api.mch.weixin.qq.com/pay/unifiedorder', $dat);

		$xml = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);

		if (strval($xml->return_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->return_msg)];
		} 
		if (strval($xml->result_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->err_code_des)];
		}
		$prepayid = strval($xml->prepay_id);
		$wOpt = [];
		if(platform=='wx'){
			$wOpt['appId'] = $appid;
		}else{
			$wOpt['appId'] = $package['appid'];
		}
		$wOpt['timeStamp'] = $time."";
		$wOpt['nonceStr'] = random(8);
		$wOpt['package'] = 'prepay_id=' . $prepayid;
		$wOpt['signType'] = 'MD5';
		ksort($wOpt, SORT_STRING);
		foreach ($wOpt as $key => $v) {
			$string .= "{$key}={$v}&";
		}
		$string .= "key=".$mchkey;
		$wOpt['paySign'] = strtoupper(md5($string));
		
		return ['status'=>1,'data'=>$wOpt];
	}
	//创建微支付参数H5
	public static function build_h5($aid,$bid,$mid,$title,$ordernum,$price,$tablename,$notify_url=''){
		if(!$notify_url) $notify_url = PRE_URL.'/notify.php';
        $set = getAdminSet($aid);
		$package = array();

		$appinfo = \app\common\System::appinfo($aid,'h5');
		$appid = $appinfo['appid'];
        if(getcustom('pay_huifu_only') && getcustom('pay_huifu')){
            $appinfo['wxpay_type'] = 4; //只显示汇付支付通道，其他支付通道关闭
        }
        //生成支付交易流水
        $pay_transaction = \app\common\Common::createPayTransaction($aid,$ordernum,$tablename);
        if(!$pay_transaction){
            return ['status'=>0,'data'=>'生成交易流水失败'];
        }
        $ordernum = $pay_transaction['transaction_num'];

		$isbusinesspay = false;
		if($bid > 0){
			$bset = getBusinessSysset($aid);
            $business = Db::name('business')->where('id',$bid)->find();
			if($bset['wxfw_status'] == 1){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$package['appid'] = $bset['wxfw_appid'];
					$package['mch_id'] = $bset['wxfw_mchid'];
					if($appid){
						$package['sub_appid'] = $appid;
					}
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $bset['wxfw_mchkey'];

					$chouchengmoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }

					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					if($bset['commission_kouchu'] == 1){
						$commission = self::getcommission($tablename,$ordernum);
					}else{
						$commission = 0;
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }

					$chouchengmoney = $chouchengmoney + $commission;
					if(getcustom('member_dedamount')){
						//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                    	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($resrl && $resrl['status'] == 1){
                    		$chouchengmoney = $resrl['chouchengmoney'];
                    	}
                    }
					if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}
					$package['attach'] = $aid.':'.$tablename.':h5:'.$bid;
				}
			}elseif($bset['wxfw_status'] == 2){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$dbwxpayset = getSysset('wxpayset');
					if(!$dbwxpayset){
						return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
					}
					$package['appid'] = $dbwxpayset['appid'];
					$package['mch_id'] = $dbwxpayset['mchid'];
					$package['sub_appid'] = $appid;
					$package['sub_openid'] = $openid;
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $dbwxpayset['mchkey'];

					$feemoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }
					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$feemoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$feemoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					$chouchengmoney = 0;
					$admindata = Db::name('admin')->where('id',$aid)->find();
					if($admindata['chouchengset']==0){ //默认抽成
						if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
							if($dbwxpayset['chouchengset'] == 1){
								//$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
								$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $feemoney;
								if($dbwxpayset['chouchengmin'] && $chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
									$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
								}
							}else{
								$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
							}
						}
					}elseif($admindata['chouchengset']==1){ //按比例抽成
						//$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
						$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $feemoney;
						if($chouchengmoney < floatval($admindata['chouchengmin'])){
							$chouchengmoney = floatval($admindata['chouchengmin']);
						}
					}elseif($admindata['chouchengset']==2){ //按固定金额抽成
						$chouchengmoney = floatval($admindata['chouchengmoney']);
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }
                    if(getcustom('member_dedamount')){
						//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                    	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($resrl && $resrl['status'] == 1){
                    		$chouchengmoney = $resrl['chouchengmoney'];
                    	}
                    }
					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}else{
						$chouchengmoney = 0;
						//if($business['feepercent'] > 0){
						//	$chouchengmoney = floatval($business['feepercent']) * 0.01 * $price;
						//}
						$chouchengmoney = $chouchengmoney + $feemoney;

						if($bset['commission_kouchu'] == 1){
							$commission = self::getcommission($tablename,$ordernum);
						}else{
							$commission = 0;
						}

						$chouchengmoney = $chouchengmoney + $commission;
						if(getcustom('member_dedamount')){
							//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
	                    	if($resrl && $resrl['status'] == 1){
	                    		$chouchengmoney = $resrl['chouchengmoney'];
	                    	}
	                    }
						if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

						if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
							$package['profit_sharing'] = 'Y';
						}
					}
					$package['attach'] = $aid.':'.$tablename.':h5:'.$bid;
				}
			}
		}

		if(!$isbusinesspay){
			if($appinfo['wxpay_type']==0){//0普通模式
				$package['appid'] = $appid;
				$package['mch_id'] = $appinfo['wxpay_mchid'];
				$mchkey = $appinfo['wxpay_mchkey'];
			}elseif($appinfo['wxpay_type']==1){//1服务商模式
				$dbwxpayset = getSysset('wxpayset');
				if(!$dbwxpayset){
					return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
				}
				$package['appid'] = $dbwxpayset['appid'];
				if($appid){
					$package['sub_appid'] = $appid;
				}
				$package['mch_id'] =$dbwxpayset['mchid'];
				$package['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
				$mchkey = $dbwxpayset['mchkey'];
				
				$chouchengmoney = 0;
				$admindata = Db::name('admin')->where('id',$aid)->find();
				if($admindata['chouchengset']==0){ //默认抽成
					if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
						if($dbwxpayset['chouchengset'] == 1){
							$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
							if($chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
								$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
							}
						}else{
							$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
						}
					}
				}elseif($admindata['chouchengset']==1){ //按比例抽成
					$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
					if($chouchengmoney < floatval($admindata['chouchengmin'])){
						$chouchengmoney = floatval($admindata['chouchengmin']);
					}
				}elseif($admindata['chouchengset']==2){ //按固定金额抽成
					$chouchengmoney = floatval($admindata['chouchengmoney']);
				}
				if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
					$package['profit_sharing'] = 'Y';
				}
			}elseif($appinfo['wxpay_type']==4){
                if(getcustom('pay_huifu')){
                    //4汇付天下斗拱
                    $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,$mid,$title,$ordernum,$price,$tablename,$notify_url);
                    $huifu->setTradeType(platform);
                    $huifu->setPayType('wxpay');
                    $rs = $huifu->jspay();
                    return $rs;
                }
            }elseif($appinfo['wxpay_type']==6){
                if(getcustom('pay_allinpay')){
                    //通联支付 云商通
                    $yunstuser = Db::name('member_allinpay_yunst_user')->where('mid',$mid)->where('aid', $aid)->where('memberType',3)->find();
                    if(!$yunstuser){
                        //通联支付 云商通 无感自动注册会员(暂时仅微信小程序、微信公众号)
                        $autocreateuser = \app\custom\AllinpayYunst::autocreateuser($aid,$mid,'wxh5');
                        if(!$autocreateuser || $autocreateuser['status'] != 1){
                            $msg = $autocreateuser && $autocreateuser['msg']?$autocreateuser['msg']:'操作失败';
                            return ['status'=>0,'msg'=>$msg];
                        }
                        return ['status'=>0,'msg'=>'请先绑定支付手机号','url'=>'/pagesC/allinpay/yunstMemberBindphone'];
                    }else{
                    	if(empty($yunstuser['phone'])){
                    		return ['status'=>0,'msg'=>'请先绑定支付手机号','url'=>'/pagesC/allinpay/yunstMemberBindphone'];
                    	}
                    }
                    $params = [
                        'aid'=>$aid,'bid'=>$bid,'mid'=>$mid,'platform'=>'wxh5',
                        'title'=>$title,'ordernum'=>$ordernum,'tablename'=>$tablename,
                        'payerId'=>$yunstuser['bizUserId'],
                        'amount'=>$price
                    ];
                    $rs = \app\custom\AllinpayYunst::consumeApply($params);
                    return $rs;
                }
            }elseif($appinfo['wxpay_type']==10){
				if(getcustom('pay_qilinshuzi')) {
					//麒麟数字
					$params = [
						'aid'       => $aid,
						'mid'       => $mid,
						'bid'       => $bid,
						'platform'  => platform,
						'tablename' => $tablename,
						'title'     => $title,
						'ordernum'  => $ordernum,
						'money'     => $price,
						'openid'    => $openid,
						'appid'     => $appid,
						'paytype'   => 'WECHAT',
					];
					return \app\custom\QilinshuziPay::h5pay($appinfo,$params);
				}
			}
			$package['attach'] = $aid.':'.$tablename.':h5';
		}
        

        if(getcustom('commission_fenzhang_wxpay',$aid)) {
            //权限
            $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            //如果开启了实际到账单独设置权限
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

            $commission_fenzhang_wxpay = getAdminSet($aid, 'commission_fenzhang_wxpay', true);
            if($authfzwxpay && $commission_fenzhang_wxpay == 1){
                $package['profit_sharing'] = 'Y';
            }
        }

		$package['nonce_str'] = random(8);
		$package['body'] = mb_substr($title,0,42);
		$package['out_trade_no'] = $ordernum;
		$package['total_fee'] = bcmul($price, 100, 0);
		$package['spbill_create_ip'] = request()->ip();
		//$package['time_start'] = date('YmdHis', TIMESTAMP);
		//$package['time_expire'] = date('YmdHis', TIMESTAMP + 600);
		$package['notify_url'] = $notify_url;
		$package['trade_type'] = 'MWEB';
		$package['scene_info'] = '{"h5_info": {"type":"Wap","wap_url": "'.PRE_URL.'","wap_name": "'.$set['name'].'"}}';
		//dump($package);
		ksort($package, SORT_STRING);
		$string1 = '';
		foreach ($package as $key => $v) {
			if (empty($v)) {
				continue;
			} 
			$string1 .= "{$key}={$v}&";
		}
		$string1 .= "key=".$mchkey;
		$package['sign'] = strtoupper(md5($string1));
		$dat = array2xml($package);
		//var_dump($string1);
		//var_dump($package);
		//var_dump($dat);
		$response = request_post('https://api.mch.weixin.qq.com/pay/unifiedorder', $dat);
		
		$xml = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
		if (strval($xml->return_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->return_msg)];
		} 
		if (strval($xml->result_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->err_code_des)];
		}
		//var_dump($xml);
		//var_dump($xml->mweb_url.'');
		//$prepayid = $xml->prepay_id;
		$wOpt = [];
		$wOpt['app_id'] = $set['ttpayid'];
		$wOpt['sign_type'] = 'MD5';
		$wOpt['out_order_no'] = $ordernum;
		$wOpt['merchant_id'] = $set['ttmchid'];
		$wOpt['timestamp'] = time()."";
		$wOpt['product_code'] = 'pay';
		$wOpt['payment_type'] = 'direct';
		$wOpt['total_amount'] = $price * 100;
		$wOpt['trade_type'] = 'H5';
		$wOpt['uid'] = $mid;
		$wOpt['version'] = '2.0';
		$wOpt['currency'] = 'CNY';
		$wOpt['subject'] = mb_substr($title,0,42);
		$wOpt['body'] = mb_substr($title,0,42);
		$wOpt['trade_time'] = time()."";
		$wOpt['valid_time'] = '300';
		$wOpt['notify_url'] = $notify_url;
		$wOpt['wx_url'] = strval($xml->mweb_url);
		$wOpt['wx_type'] = 'MWEB';
		//$wOpt['alipay_url'] = '';
		ksort($wOpt, SORT_STRING);
		foreach ($wOpt as $key => $v) {
			$string .= "{$key}={$v}&";
		} 
		$string = rtrim($string,'&');
		$string .= "".$set['ttpaysecret'];
		$wOpt['sign'] = md5($string);
		return ['status'=>1,'data'=>$wOpt];
	}
    /**
     * 微信收款码-采用微信支付的 Native 支付功能
     * 定制标记：wxpay_native_h5
     * 需求文档：https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwO14tf6QNQ3iTUu4oO7?scode=AHMAHgcfAA0Gz10OFWAeYAOQYKALU
     * @author: liud
     * @time: 2024/12/2 下午6:09
     */
    public static function build_pay_native_h5($aid,$bid,$mid,$title,$ordernum,$price,$tablename,$notify_url=''){
        if(!$notify_url) $notify_url = PRE_URL.'/notify.php';
        $set = getAdminSet($aid);
        $package = array();

        $appinfo = \app\common\System::appinfo($aid,'h5');
        $appid = $appinfo['appid'];

        //生成支付交易流水
        $pay_transaction = \app\common\Common::createPayTransaction($aid,$ordernum,$tablename);
        if(!$pay_transaction){
            return ['status'=>0,'data'=>'生成交易流水失败'];
        }
        $ordernum = $pay_transaction['transaction_num'];

        $package['body'] = mb_substr($title,0,42);
        $package['total_fee'] = bcmul($price, 100, 0);
        $package['spbill_create_ip'] = request()->ip();
        $package['notify_url'] = $notify_url;
        $package['trade_type'] = 'NATIVE';
        $package['product_id'] = $ordernum;

        ksort($package, SORT_STRING);
        $string1 = '';

        $isbusinesspay = false;
        if($bid > 0){
            $bset = getBusinessSysset($aid);
            $business = Db::name('business')->where('id',$bid)->find();
            if($business['wxpayst']==1 && $business['wxpay_submchid']){
                $isbusinesspay = true;
                //微信付款码默认读取0普通支付模式配置
                $package['appid'] = $bset['wxfw_appid'];
                $package['mch_id'] = $bset['wxfw_mchid'];
                if($appid){
                    $package['sub_appid'] = $appid;
                }
                $package['sub_mch_id'] = $business['wxpay_submchid'];
                $mchkey = $bset['wxfw_mchkey'];

                $chouchengmoney = 0;
                $countprice = $price;//重新赋值，用于计算使用
                if(getcustom('business_toaccount_type')){
                    //商城商品实际到账方式，差额
                    $toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    if($toaccountcha>0){
                        $countprice -= $toaccountcha;
                        $countprice = $countprice>=0?$countprice:0;
                    }
                }

                if($business['feepercent'] > 0){
                    if(getcustom('business_deduct_cost')){
                        $paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
                        $chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
                    }else{
                        $chouchengmoney = floatval($business['feepercent']) * 0.01 * $countprice;
                    }
                    if(getcustom('business_fee_type')){
                        $paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
                        $chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
                    }
                }

                if($bset['commission_kouchu'] == 1){
                    $commission = self::getcommission($tablename,$ordernum);
                }else{
                    $commission = 0;
                }

                if(getcustom('business_toaccount_type')){
                    //商城商品实际到账方式，差额
                    if($toaccountcha>0){
                        $chouchengmoney += $toaccountcha;
                    }
                }

                $chouchengmoney = $chouchengmoney + $commission;
                if(getcustom('member_dedamount')){
					//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                	if($resrl && $resrl['status'] == 1){
                		$chouchengmoney = $resrl['chouchengmoney'];
                	}
                }
                if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

                if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
                    $package['profit_sharing'] = 'Y';
                }
                $package['attach'] = $aid.':'.$tablename.':h5:'.$bid;
            }
        }

        if(!$isbusinesspay){
            //微信付款码默认读取0普通支付模式配置
            $package['appid'] = $appid;
            $package['mch_id'] = $appinfo['wxpay_mchid'];
            $mchkey = $appinfo['wxpay_mchkey'];
            $package['attach'] = $aid.':'.$tablename.':h5';
        }

        $package['nonce_str'] = random(8);
        $package['body'] = mb_substr($title,0,42);
        $package['out_trade_no'] = $ordernum;
        $package['total_fee'] = bcmul($price, 100, 0);
        $package['spbill_create_ip'] = request()->ip();
        $package['notify_url'] = $notify_url;
        $package['trade_type'] = 'NATIVE';
        $package['scene_info'] = '{"h5_info": {"type":"Wap","wap_url": "'.PRE_URL.'","wap_name": "'.$set['name'].'"}}';
        ksort($package, SORT_STRING);
        $string1 = '';
        foreach ($package as $key => $v) {
            if (empty($v)) {
                continue;
            }
            $string1 .= "{$key}={$v}&";
        }
        $string1 .= "key=".$mchkey;
        $package['sign'] = strtoupper(md5($string1));
        $dat = array2xml($package);

        $response = request_post('https://api.mch.weixin.qq.com/pay/unifiedorder', $dat);

        $xml = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);

        if (strval($xml->return_code) == 'FAIL') {
            return ['status'=>0,'msg'=>strval($xml->return_msg)];
        }
        if (strval($xml->result_code) == 'FAIL') {
            return ['status'=>0,'msg'=>strval($xml->err_code_des)];
        }
        $wOpt = [];
        $wOpt['pay_wx_qrcode_url'] = createqrcode($xml->code_url);
        return ['status'=>1,'data'=>$wOpt];
    }
	//创建微支付参数H5 QQ小程序
	public static function build_qq($aid,$bid,$mid,$title,$ordernum,$price,$tablename,$notify_url=''){
		if(!$notify_url) $notify_url = PRE_URL.'/notify.php';
        $set = getAdminSet($aid);
		$package = array();

		$appinfo = \app\common\System::appinfo($aid,'qq');
		$appid = $appinfo['wxpay_appid'];

		$isbusinesspay = false;
		if($bid > 0){
			$bset = getBusinessSysset($aid);
            $business = Db::name('business')->where('id',$bid)->find();
			if($bset['wxfw_status'] == 1){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$package['appid'] = $bset['wxfw_appid'];
					$package['mch_id'] = $bset['wxfw_mchid'];
					if($appid){
						$package['sub_appid'] = $appid;
					}
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $bset['wxfw_mchkey'];

					$chouchengmoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }
					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }

					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}
					$package['attach'] = $aid.':'.$tablename.':qq:'.$bid;
				}
			}elseif($bset['wxfw_status'] == 2){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$dbwxpayset = getSysset('wxpayset');
					if(!$dbwxpayset){
						return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
					}
					$package['appid'] = $dbwxpayset['appid'];
					$package['mch_id'] = $dbwxpayset['mchid'];
					$package['sub_appid'] = $appid;
					$package['sub_openid'] = $openid;
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $dbwxpayset['mchkey'];

					$feemoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }
					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$feemoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$feemoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					$chouchengmoney = 0;
					$admindata = Db::name('admin')->where('id',$aid)->find();
					if($admindata['chouchengset']==0){ //默认抽成
						if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
							if($dbwxpayset['chouchengset'] == 1){
								//$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
								$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $feemoney;
								if($dbwxpayset['chouchengmin'] && $chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
									$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
								}
							}else{
								$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
							}
						}
					}elseif($admindata['chouchengset']==1){ //按比例抽成
						//$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
						$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $feemoney;
						if($chouchengmoney < floatval($admindata['chouchengmin'])){
							$chouchengmoney = floatval($admindata['chouchengmin']);
						}
					}elseif($admindata['chouchengset']==2){ //按固定金额抽成
						$chouchengmoney = floatval($admindata['chouchengmoney']);
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }
                    if(getcustom('member_dedamount')){
						//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                    	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($resrl && $resrl['status'] == 1){
                    		$chouchengmoney = $resrl['chouchengmoney'];
                    	}
                    }
					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}else{
						$chouchengmoney = 0;
						//if($business['feepercent'] > 0){
						//	$chouchengmoney = floatval($business['feepercent']) * 0.01 * $price;
						//}
						$chouchengmoney = $chouchengmoney + $feemoney;

						if($bset['commission_kouchu'] == 1){
							$commission = self::getcommission($tablename,$ordernum);
						}else{
							$commission = 0;
						}

						$chouchengmoney = $chouchengmoney + $commission;
						if(getcustom('member_dedamount')){
							//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
	                    	if($resrl && $resrl['status'] == 1){
	                    		$chouchengmoney = $resrl['chouchengmoney'];
	                    	}
	                    }
						if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

						if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
							$package['profit_sharing'] = 'Y';
						}
					}
					$package['attach'] = $aid.':'.$tablename.':qq:'.$bid;
				}
			}
		}

		if(!$isbusinesspay){
			if($appinfo['wxpay_type']==0){
				$package['appid'] = $appid;
				$package['mch_id'] = $appinfo['wxpay_mchid'];
				$mchkey = $appinfo['wxpay_mchkey'];
			}else{
				$dbwxpayset = getSysset('wxpayset');
				if(!$dbwxpayset){
					return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
				}
				$package['appid'] = $dbwxpayset['appid'];
				if($appid){
					$package['sub_appid'] = $appid;
				}
				$package['mch_id'] =$dbwxpayset['mchid'];
				$package['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
				$mchkey = $dbwxpayset['mchkey'];
				
				$chouchengmoney = 0;
				$admindata = Db::name('admin')->where('id',$aid)->find();
				if($admindata['chouchengset']==0){ //默认抽成
					if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
						if($dbwxpayset['chouchengset'] == 1){
							$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
							if($chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
								$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
							}
						}else{
							$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
						}
					}
				}elseif($admindata['chouchengset']==1){ //按比例抽成
					$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
					if($chouchengmoney < floatval($admindata['chouchengmin'])){
						$chouchengmoney = floatval($admindata['chouchengmin']);
					}
				}elseif($admindata['chouchengset']==2){ //按固定金额抽成
					$chouchengmoney = floatval($admindata['chouchengmoney']);
				}
				if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
					$package['profit_sharing'] = 'Y';
				}
			}
			$package['attach'] = $aid.':'.$tablename.':qq';
		}
        
        if(getcustom('commission_fenzhang_wxpay',$aid)) {
            //权限
            $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            //如果开启了实际到账单独设置权限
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

            $commission_fenzhang_wxpay = getAdminSet($aid, 'commission_fenzhang_wxpay', true);
            if($authfzwxpay && $commission_fenzhang_wxpay == 1){
                $package['profit_sharing'] = 'Y';
            }
        }

		$package['nonce_str'] = random(8);
		$package['body'] = mb_substr($title,0,42);
		$package['out_trade_no'] = $ordernum;
		$package['total_fee'] = bcmul($price, 100, 0);
		$package['spbill_create_ip'] = request()->ip();
		//$package['time_start'] = date('YmdHis', TIMESTAMP);
		//$package['time_expire'] = date('YmdHis', TIMESTAMP + 600);
		$package['notify_url'] = 'https://api.q.qq.com/wxpay/notify';
		$package['trade_type'] = 'MWEB';
		$package['scene_info'] = '{"h5_info": {"type":"Wap","wap_url": "'.PRE_URL.'","wap_name": "'.$set['name'].'"}}';
		//dump($package);
		ksort($package, SORT_STRING);
		$string1 = '';
		foreach ($package as $key => $v) {
			if (empty($v)) {
				continue;
			} 
			$string1 .= "{$key}={$v}&";
		}
		$string1 .= "key=".$mchkey;
		$package['sign'] = strtoupper(md5($string1));
		$dat = array2xml($package);
		//var_dump($string1);
		//var_dump($package);
		//var_dump($dat);
		$response = request_post('https://api.q.qq.com/wxpay/unifiedorder?appid='.$appinfo['appid'].'&access_token='.\app\common\Qq::access_token($aid).'&real_notify_url='.urlencode($notify_url), $dat);
		//var_dump($response);
		$xml = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
		if (strval($xml->return_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->return_msg)];
		} 
		if (strval($xml->result_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->err_code_des)];
		}
		//var_dump($xml);
		//var_dump($xml->mweb_url.'');
		//$prepayid = $xml->prepay_id;
		$wOpt = [];
		$wOpt['wx_url'] = strval($xml->mweb_url);
		$wOpt['referer'] = PRE_URL;
		return ['status'=>1,'data'=>$wOpt];
	}
	public static function build_app($aid,$bid,$mid,$title,$ordernum,$price,$tablename,$notify_url=''){
		if(!$notify_url) $notify_url = PRE_URL.'/notify.php';
		$package = array();
		$appinfo = \app\common\System::appinfo($aid,'app');
		$appid = $appinfo['appid'];
		
		$isbusinesspay = false;
		if($bid > 0){
			$bset = getBusinessSysset($aid);
            $business = Db::name('business')->where('id',$bid)->find();
			if($bset['wxfw_status'] == 1){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$package['appid'] = $bset['wxfw_appid'];
					$package['mch_id'] = $bset['wxfw_mchid'];
					if($appid){
						$package['sub_appid'] = $appid;
					}
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $bset['wxfw_mchkey'];

					$chouchengmoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }
					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }

					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}
					$package['attach'] = $aid.':'.$tablename.':app:'.$bid;
				}
			}elseif($bset['wxfw_status'] == 2){
				if($business['wxpayst']==1 && $business['wxpay_submchid']){
					$isbusinesspay = true;
					$dbwxpayset = getSysset('wxpayset');
					if(!$dbwxpayset){
						return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
					}
					$package['appid'] = $dbwxpayset['appid'];
					$package['mch_id'] = $dbwxpayset['mchid'];
					$package['sub_appid'] = $appid;
					$package['sub_openid'] = $openid;
					$package['sub_mch_id'] = $business['wxpay_submchid'];
					$mchkey = $dbwxpayset['mchkey'];

					$feemoney = 0;
					$countprice = $price;//重新赋值，用于计算使用
					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                    	$toaccountcha = \app\custom\NotifyCustom::businessToaccountType($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($toaccountcha>0){
                    		$countprice -= $toaccountcha;
                    		$countprice = $countprice>=0?$countprice:0;
                    	}
                    }
					if($business['feepercent'] > 0){
						if(getcustom('business_deduct_cost')){
							$paymoney = \app\custom\NotifyCustom::deduct_cost2($aid,$bid,$ordernum,$countprice,$tablename);
							$feemoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}else{
							$feemoney = floatval($business['feepercent']) * 0.01 * $countprice;
						}
						if(getcustom('business_fee_type')){
							$paymoney = \app\custom\NotifyCustom::business_fee_type_money2($aid,$bid,$ordernum,$countprice,$tablename);
							$chouchengmoney = floatval($business['feepercent']) * 0.01 * $paymoney;
						}
					}

					$chouchengmoney = 0;
					$admindata = Db::name('admin')->where('id',$aid)->find();
					if($admindata['chouchengset']==0){ //默认抽成
						if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
							if($dbwxpayset['chouchengset'] == 1){
								//$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
								$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $feemoney;
								if($dbwxpayset['chouchengmin'] && $chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
									$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
								}
							}else{
								$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
							}
						}
					}elseif($admindata['chouchengset']==1){ //按比例抽成
						//$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
						$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $feemoney;
						if($chouchengmoney < floatval($admindata['chouchengmin'])){
							$chouchengmoney = floatval($admindata['chouchengmin']);
						}
					}elseif($admindata['chouchengset']==2){ //按固定金额抽成
						$chouchengmoney = floatval($admindata['chouchengmoney']);
					}

					if(getcustom('business_toaccount_type')){
						//商城商品实际到账方式，差额
                        if($toaccountcha>0){
                        	$chouchengmoney += $toaccountcha;
                        }
                    }
                    if(getcustom('member_dedamount')){
						//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
                    	$resrl = \app\custom\NotifyCustom::deal_paymoneyGivemoney($aid,$bid,$tablename,$ordernum,$countprice);
                    	if($resrl && $resrl['status'] == 1){
                    		$chouchengmoney = $resrl['chouchengmoney'];
                    	}
                    }
					if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
						$package['profit_sharing'] = 'Y';
					}else{
						$chouchengmoney = 0;
						//if($business['feepercent'] > 0){
						//	$chouchengmoney = floatval($business['feepercent']) * 0.01 * $price;
						//}
						$chouchengmoney = $chouchengmoney + $feemoney;

						if($bset['commission_kouchu'] == 1){
							$commission = self::getcommission($tablename,$ordernum);
						}else{
							$commission = 0;
						}

						$chouchengmoney = $chouchengmoney + $commission;
						if(getcustom('member_dedamount')){
							//查询商家抵扣让利部分，若开启抽成依赖抵扣金，则需要重置抽成金额
	                    	if($resrl && $resrl['status'] == 1){
	                    		$chouchengmoney = $resrl['chouchengmoney'];
	                    	}
	                    }
						if($chouchengmoney > $price*0.3) return ['status'=>0,'msg'=>'分账金额过大'];

						if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
							$package['profit_sharing'] = 'Y';
						}
					}
					$package['attach'] = $aid.':'.$tablename.':app:'.$bid;
				}
			}
		}
		if(!$isbusinesspay){
           if($appinfo['wxpay_type']==0){
				$package['appid'] = $appid;
				$package['mch_id'] = $appinfo['wxpay_mchid'];
				$mchkey = $appinfo['wxpay_mchkey'];
			}else{
				$dbwxpayset = getSysset('wxpayset');
				if(!$dbwxpayset){
					return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
				}
				$package['appid'] = $dbwxpayset['appid'];
				if($appid){
					$package['sub_appid'] = $appid;
				}
				$package['mch_id'] =$dbwxpayset['mchid'];
				$package['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
				$mchkey = $dbwxpayset['mchkey'];
				
				$chouchengmoney = 0;
				$admindata = Db::name('admin')->where('id',$aid)->find();
				if($admindata['chouchengset']==0){ //默认抽成
					if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
						if($dbwxpayset['chouchengset'] == 1){
							$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $price;
							if($chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
								$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
							}
						}else{
							$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
						}
					}
				}elseif($admindata['chouchengset']==1){ //按比例抽成
					$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $price;
					if($chouchengmoney < floatval($admindata['chouchengmin'])){
						$chouchengmoney = floatval($admindata['chouchengmin']);
					}
				}elseif($admindata['chouchengset']==2){ //按固定金额抽成
					$chouchengmoney = floatval($admindata['chouchengmoney']);
				}
				if($chouchengmoney >= 0.01 && $price*0.3 >= $chouchengmoney){ //需要分账
					$package['profit_sharing'] = 'Y';
				}
			}
			$package['attach'] = $aid.':'.$tablename.':app';
		}
        

        if(getcustom('commission_fenzhang_wxpay',$aid)) {
            //权限
            $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            //如果开启了实际到账单独设置权限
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

            $commission_fenzhang_wxpay = getAdminSet($aid, 'commission_fenzhang_wxpay', true);
            if($authfzwxpay && $commission_fenzhang_wxpay == 1){
                $package['profit_sharing'] = 'Y';
            }
        }

		$package['nonce_str'] = random(8);
		$package['body'] = mb_substr($title,0,42);
		$package['out_trade_no'] = $ordernum;
		$package['total_fee'] = bcmul($price, 100, 0);
		$package['spbill_create_ip'] = request()->ip();
		//$package['time_start'] = date('YmdHis', TIMESTAMP);
		//$package['time_expire'] = date('YmdHis', TIMESTAMP + 600);
		$package['notify_url'] = $notify_url;
		$package['trade_type'] = 'APP';
		//dump($package);
		ksort($package, SORT_STRING);
		$string1 = '';
		foreach ($package as $key => $v) {
			if (empty($v)) {
				continue;
			} 
			$string1 .= "{$key}={$v}&";
		}
		$string1 .= "key=".$mchkey;
		$package['sign'] = strtoupper(md5($string1));
		$dat = array2xml($package);
		//var_dump($string1);
		//var_dump($package);
		//var_dump($dat);
		$response = request_post('https://api.mch.weixin.qq.com/pay/unifiedorder', $dat);
		
		$xml = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
		if (strval($xml->return_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->return_msg)];
		} 
		if (strval($xml->result_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->err_code_des)];
		}
		//var_dump($xml);
		//var_dump($xml->mweb_url.'');
		$prepayid = strval($xml->prepay_id);
		$wOpt = [];
		$wOpt['appid'] = $appid;
		if($appinfo['wxpay_type']==0){
			$wOpt['partnerid'] = $appinfo['wxpay_mchid'];
		}else{
			$wOpt['partnerid'] = $appinfo['wxpay_sub_mchid'];
		}
		$wOpt['prepayid'] = $prepayid;
		$wOpt['package'] = 'Sign=WXPay';
		$wOpt['noncestr'] = random(8);
		$wOpt['timestamp'] = time()."";
		//$wOpt['signType'] = 'MD5';
		ksort($wOpt, SORT_STRING);
		foreach ($wOpt as $key => $v) {
			$string .= "{$key}={$v}&";
		}
		$string .= "key=".$mchkey;
		$wOpt['sign'] = strtoupper(md5($string));
		return ['status'=>1,'data'=>$wOpt];
	}
	//关闭订单
	public static function closeorder($aid,$ordernum,$platform){
		$appinfo = \app\common\System::appinfo($aid,$platform);
		$appid = $appinfo['appid'];

		$package = [];
		$package['appid'] = $appid;
		$package['mch_id'] = $appinfo['wxpay_mchid'];
		$mchkey = $appinfo['wxpay_mchkey'];
		$package['out_trade_no'] = $ordernum;
		$package['nonce_str'] = random(8);
		ksort($package, SORT_STRING);
		$string1 = '';
		foreach ($package as $key => $v){
			if (empty($v)) {
				continue;
			} 
			$string1 .= "{$key}={$v}&";
		}
		$string1 .= "key=".$mchkey;
		$package['sign'] = strtoupper(md5($string1));
		$dat = array2xml($package);
		$response = request_post('https://api.mch.weixin.qq.com/pay/closeorder', $dat);
		
		$xml = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
		if (strval($xml->return_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->return_msg)];
		} 
		if (strval($xml->result_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($xml->err_code_des)];
		}
		return ['status'=>1,'msg'=>'操作成功'];
	}
	//微信退款 注意存在代付退款
	public static function refund($aid,$platform,$ordernum,$totalprice,$refundmoney,$refund_desc='退款',$bid=0,$payorder=[],$refundOrder=[],$otherparams=[]){
		if(!$refund_desc) $refund_desc = '退款';
        //检查支付流水表是否存在当前已支付的订单
        if($pay_transaction = Db::name('pay_transaction')->where(['aid'=>$aid,'ordernum'=>$ordernum,'type'=>$payorder['type'],'status'=>1])->order('id desc')->find()){
            //如果有数据取流水单号发起退款
            $ordernum = $pay_transaction['transaction_num'];
        }
        if($platform =='cashdesk' || $platform =='restaurant_cashdesk'){
            $appinfo = Db::name('admin_setapp_'.$platform)->where('aid', $aid)->where('bid',0)->find();
            if($bid > 0){
                $bappinfo = Db::name('admin_setapp_'.$platform)->where('aid', $aid)->where('bid',$bid)->find();
                if($platform =='cashdesk') {
                    $restaurant_sysset = getBusinessSysset($aid);
                }else{
                    $restaurant_sysset = Db::name('restaurant_admin_set')->where('aid', $aid)->find();
                }
                if(!$restaurant_sysset || $restaurant_sysset['business_cashdesk_wxpay_type'] == 0){
                    return ['status'=>0,'msg'=>'微信收款已禁用'];
                }
                //1:服务商
                if($restaurant_sysset['business_cashdesk_wxpay_type'] == 1){
                    $appinfo['sub_mch_id'] = $bappinfo['wxpay_sub_mchid'];
                    $appinfo['wxpay_type'] = 1;
                    $appinfo['wxpay_sub_mchid'] = $bappinfo['wxpay_sub_mchid'];
                }
                //3：独立收款
                if($restaurant_sysset['business_cashdesk_wxpay_type'] == 3){
                    $appinfo['wxpay_type'] = $bappinfo['wxpay_type'];
                    $appinfo['appid'] = $bappinfo['appid'];
                    $appinfo['wxpay_sub_mchid'] = $bappinfo['wxpay_sub_mchid'];
                    if($bappinfo['wxpay_type']==0){
                        $appinfo['mch_id'] = $bappinfo['wxpay_mchid'];
                        $appinfo['wxpay_mchid'] = $bappinfo['wxpay_mchid'];
                        $appinfo['wxpay_mchkey'] = $bappinfo['wxpay_mchkey'];
                        $appinfo['wxpay_apiclient_cert'] = $bappinfo['wxpay_apiclient_cert'];
                        $appinfo['wxpay_apiclient_key'] = $bappinfo['wxpay_apiclient_key'];
                    }else{
                        $appinfo['sub_mch_id'] = $bappinfo['wxpay_sub_mchid'];
                    }
                }
            }
        }else{
            $appinfo = \app\common\System::appinfo($aid,$platform);
        }
		if($platform == 'qq') $appinfo['appid'] = $appinfo['wxpay_appid'];
        //wxpay_type枚举值汇总 https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwKTcT9kNuQa0MtULMT3
		if($appinfo['wxpay_type'] == 2){
            //二级商户模式 申请退款 https://developers.weixin.qq.com/miniprogram/dev/platform-capabilities/business-capabilities/ministore/wxafunds/API/order/refunds_order.html
			$paylog = Db::name('wxpay_log')->where('aid', $aid)->where('ordernum',$ordernum)->find();
			$url = 'https://api.weixin.qq.com/shop/pay/refundorder?access_token='.\app\common\Wechat::access_token($aid,'wx');
			$postdata = [];
			$postdata['openid'] = $paylog['openid'];
			$postdata['mchid'] = $appinfo['wxpay_sub_mchid2'];
			$postdata['trade_no'] = $ordernum;
			$postdata['transaction_id'] = $paylog['transaction_id'];
			$postdata['refund_no'] = date('YmdHis').rand(1000,9999);
			$postdata['total_amount'] = bcmul($totalprice, 100, 0);
			$postdata['refund_amount'] = bcmul($refundmoney, 100, 0);
			$rs = curl_post($url,jsonEncode($postdata));
			$rs = json_decode($rs,true);
			if($rs['errcode'] == 0){
				//记录
				$data = [];
				$data['aid'] = $aid;
				$data['mch_id'] = $postdata['mchid'];
				$data['ordernum'] = $ordernum;
				$data['out_refund_no'] = $postdata['refund_no'];
				$data['totalprice'] = $totalprice;
				$data['refundmoney'] = $refundmoney;
				$data['createtime'] = date('Y-m-d H:i:s');
				$data['status'] = 1;
				$data['remark'] = $refund_desc;
				Db::name('wxrefund_log')->insert($data);
				if($paylog){
					Db::name('wxpay_log')->where('id',$paylog['id'])->inc('refund_money',$refundmoney)->update();
				}
				return ['status'=>1,'msg'=>'退款成功'];
			}else{
				return ['status'=>0,'msg'=>\app\common\Wechat::geterror($rs)];
			}
		}
        elseif($appinfo['wxpay_type'] == 8){
            //b2b支付模式 退款 https://developers.weixin.qq.com/miniprogram/dev/platform-capabilities/industry/B2b_store_assistant.html#_3-3-%E6%94%AF%E4%BB%98%E4%B8%8E%E9%80%80%E6%AC%BE
            $paylog = Db::name('wxpay_log')->where('aid', $aid)->where('ordernum',$ordernum)->find();
            $url = 'https://api.weixin.qq.com/retail/B2b/refund?access_token='.\app\common\Wechat::access_token($aid,'wx');
            $postdata = [];
            $postdata['mchid'] = $paylog['mch_id'];
            $postdata['out_trade_no'] = $ordernum;
            $postdata['order_id'] = $paylog['transaction_id'];
            $postdata['out_refund_no'] = (string) date('YmdHis').rand(1000,9999);
            $postdata['refund_amount'] = intval(bcmul($refundmoney, 100, 0));
            $postdata['refund_from'] = 1;//退款来源，枚举值 1：人工客服退款 2：用户自己退款 3：其他
//            $postdata['refund_reason'] = 0;//退款原因，枚举值 0：暂无描述 1：产品问题 2：售后问题 3：意愿问题 4：价格问题 5：其他原因
            $appkey = $appinfo['wxpay_b2b_appkey'];//服务端只能用现网appkey!!!，前端哪个都行，对应env即可
            $pay_sig = self::b2b_pay_sig('/retail/B2b/refund',jsonEncode($postdata), $appkey);
            $rs = curl_post($url.'&pay_sig='.$pay_sig, jsonEncode($postdata));
            $rs = json_decode($rs,true);

            if($rs['errcode'] == 0){
                //记录
                $data = [];
                $data['aid'] = $aid;
                $data['mch_id'] = $postdata['mchid'];
                $data['ordernum'] = $ordernum;
                $data['out_refund_no'] = $postdata['out_refund_no'];
                $data['totalprice'] = $totalprice;
                $data['refundmoney'] = $refundmoney;
                $data['createtime'] = date('Y-m-d H:i:s');
                $data['status'] = 1;
                $data['remark'] = $refund_desc;
                Db::name('wxrefund_log')->insert($data);
                if($paylog){
                    Db::name('wxpay_log')->where('id',$paylog['id'])->inc('refund_money',$refundmoney)->update();
                }
                return ['status'=>1,'msg'=>'退款成功'];
            }else{
                return ['status'=>0,'msg'=>\app\common\Wechat::geterror($rs)];
            }
        }
        elseif($appinfo['wxpay_type']==5){
            if(getcustom('pay_ysepay')){
                require_once(ROOT_PATH.'/extend/ysepay/YsfApiService.php');
                $YsfApiService = new \YsfApiService($aid,$bid,0,$platform);
                $rs = $YsfApiService->refundOrder($refundOrder['refund_ordernum'],$refund_desc,$refundmoney,$payorder);
                return $rs;
		    }
        }
		elseif($appinfo['wxpay_type']==10){
			if(getcustom('pay_qilinshuzi')){
				$refundInfo = $refundOrder;
				if(empty($refundInfo)){
					$refundInfo = [
						'refund_ordernum' => $ordernum .'T'.rand(10000,99999),
						'ordernum' => $ordernum,
						'refund_reason' => $refund_desc,
						'refund_money' => $refundmoney
					];
				}
				return \app\custom\QilinshuziPay::refund($appinfo,$refundInfo);
			}
		}
		//是否有分账 分账回退
		$paylog = Db::name('wxpay_log')->where('aid', $aid)->where('ordernum',$ordernum)->find();
		if($paylog && ($paylog['fenzhangmoney'] > 0 || $paylog['fenzhangmoney2'] > 0) && $paylog['isfenzhang'] == 1){
			if($paylog['bid'] == 0){
				$dbwxpayset = getSysset('wxpayset');
			}else{
				$bset = getBusinessSysset($aid);
				if($bset['wxfw_status']==2){
					$dbwxpayset = getSysset('wxpayset');
				}else{
					$dbwxpayset = [
						'mchname'=>$bset['wxfw_mchname'],
						'appid'=>$bset['wxfw_appid'],
						'mchid'=>$bset['wxfw_mchid'],
						'mchkey'=>$bset['wxfw_mchkey'],
						'apiclient_cert'=>$bset['wxfw_apiclient_cert'],
						'apiclient_key'=>$bset['wxfw_apiclient_key'],
					];
				}
			}
			$mchkey = $dbwxpayset['mchkey'];
			$sslcert = ROOT_PATH.$dbwxpayset['apiclient_cert'];
			$sslkey = ROOT_PATH.$dbwxpayset['apiclient_key'];
            if(empty($sslcert) || $sslcert == ROOT_PATH || empty($sslkey) || $sslkey == ROOT_PATH){
                return ['status'=>0,'msg'=>'请配置支付证书和密钥'];
            }
			if($paylog['fenzhangmoney'] > 0){
				$pars = array();
				$pars['mch_id'] = $dbwxpayset['mchid'];
				$pars['sub_mch_id'] = $paylog['sub_mchid'];
				$pars['appid'] = $dbwxpayset['appid'];
				$pars['nonce_str'] = random(32);
				$pars['out_order_no'] = $paylog['fz_ordernum'];
				$pars['out_return_no'] = 'R'.date('YmdHis').rand(1000,9999);

				$admin = Db::name('admin')->where('id',$aid)->find();
				if($admin['choucheng_receivertype'] == 0){
					$pars['return_account_type'] = 'MERCHANT_ID';
					$pars['return_account'] = $dbwxpayset['mchid'];
				}elseif($admin['choucheng_receivertype'] == 1){
					$pars['return_account_type'] = 'MERCHANT_ID';
					$pars['return_account'] = $admin['choucheng_receivertype1_account'];
				}elseif($admin['choucheng_receivertype'] == 2){
					if($admin['choucheng_receivertype2_openidtype'] == 0){
						$pars['return_account_type'] = 'PERSONAL_OPENID';
						$pars['return_account'] = $admin['choucheng_receivertype2_account'];
					}else{
						$pars['return_account_type'] = 'PERSONAL_SUB_OPENID';
						$pars['return_account'] = $admin['choucheng_receivertype2_account'];
						if($paylog['platform'] == 'wx'){
							$pars['return_account'] = $admin['choucheng_receivertype2_accountwx'];
						}else{
							$pars['return_account'] = $admin['choucheng_receivertype2_account'];
						}
					}
				}

				//$pars['return_account_type'] = 'MERCHANT_ID';
				//$pars['return_account'] = $dbwxpayset['mchid'];
				$pars['return_amount'] = intval(bcmul($paylog['fenzhangmoney'],100,0));
				$pars['description'] = $refund_desc;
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

				$client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
				$response = $client->request('POST',"https://api.mch.weixin.qq.com/secapi/pay/profitsharingreturn",['body'=>$xml,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
				$info = $response->getBody()->getContents();

				$resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
				//var_dump($resp);
				//\think\facade\Log::write($pars);
				//\think\facade\Log::write($resp);
				if($resp['return_code'] == 'SUCCESS' && $resp['result']=='SUCCESS'){
					Db::name('wxpay_log')->where('aid', $aid)->where('ordernum',$ordernum)->update(['isfenzhang'=>3]);
				}
			}
			if($paylog['fenzhangmoney2'] > 0){
				$pars = array();
				$pars['mch_id'] = $dbwxpayset['mchid'];
				$pars['sub_mch_id'] = $paylog['sub_mchid'];
				$pars['appid'] = $dbwxpayset['appid'];
				$pars['nonce_str'] = random(32);
				$pars['out_order_no'] = $paylog['fz_ordernum'];
				$pars['out_return_no'] = 'R'.date('YmdHis').rand(1000,9999);
				$pars['return_account_type'] = 'MERCHANT_ID';
				$pars['return_account'] = $bset['wxfw2_mchid'];
				$pars['return_amount'] = bcmul($paylog['fenzhangmoney2'], 100, 0);
				$pars['description'] = $refund_desc;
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

				$client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
				$response = $client->request('POST',"https://api.mch.weixin.qq.com/secapi/pay/profitsharingreturn",['body'=>$xml,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
				$info = $response->getBody()->getContents();

				$resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
				//\think\facade\Log::write($pars);
				//\think\facade\Log::write($resp);
				if($resp['return_code'] == 'SUCCESS' && $resp['result']=='SUCCESS'){
					Db::name('wxpay_log')->where('aid', $aid)->where('ordernum',$ordernum)->update(['isfenzhang'=>3]);
				}
			}
		}

		$pars = array();
		if($paylog['bid'] > 0){
			$bset = getBusinessSysset($aid);
			if($bset['wxfw_status']==2){
				$dbwxpayset = getSysset('wxpayset');
			}else{
				$dbwxpayset = [
					'mchname'=>$bset['wxfw_mchname'],
					'appid'=>$bset['wxfw_appid'],
					'mchid'=>$bset['wxfw_mchid'],
					'mchkey'=>$bset['wxfw_mchkey'],
					'apiclient_cert'=>$bset['wxfw_apiclient_cert'],
					'apiclient_key'=>$bset['wxfw_apiclient_key'],
				];
			}
			$pars['appid'] = $dbwxpayset['appid'];
			$pars['sub_appid'] = $appinfo['appid'];
			$pars['mch_id'] = $dbwxpayset['mchid'];
			$pars['sub_mch_id'] = $paylog['sub_mchid'];
			$mchkey = $dbwxpayset['mchkey'];
			$sslcert = ROOT_PATH.$dbwxpayset['apiclient_cert'];
			$sslkey = ROOT_PATH.$dbwxpayset['apiclient_key'];
		}
        else{
            if(getcustom('wxpay_native_h5') && $platform == 'h5' && $payorder['paytypeid'] == 2 && $payorder['wxpay_typeid'] == 7){
                //如果是微信h5扫码支付的话，退款强制使用默认模式的配置，因为微信h5扫码支付的时候就是强制使用默认模式的配置
                $appinfo['wxpay_type'] = 0;
            }
            //点大商城枚举值汇总 https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwKTcT9kNuQa0MtULMT3?scode=AHMAHgcfAA0VRXnlJ4AT4AYwbFACw
			if($appinfo['wxpay_type']==0){
				$pars['appid'] = $appinfo['appid'];
				$pars['mch_id'] = $appinfo['wxpay_mchid'];
				$mchkey = $appinfo['wxpay_mchkey'];
				$sslcert = ROOT_PATH.$appinfo['wxpay_apiclient_cert'];
				$sslkey = ROOT_PATH.$appinfo['wxpay_apiclient_key'];
				
				/*
				if($appinfo['wxpay_serial_no']){
					if(!$ordernum) $ordernum = date('ymdHis') .$aid. rand(1000, 9999);
					$params = [];
					$params['out_trade_no'] = $ordernum;
					$params['out_refund_no'] = $ordernum. '_' . rand(1000, 9999);
					$params['reason'] = $refund_desc;
					$params['amount'] = [
						'refund'=>$refundmoney * 100,
						'total'=>$totalprice * 100,
						'currency'=>'CNY',
					];
					$rs = self::request_v3('https://api.mch.weixin.qq.com/v3/refund/domestic/refunds','POST',$appinfo['wxpay_mchid'],$appinfo['wxpay_serial_no'],$sslkey,$params);
					return $rs;
				}
				*/
			}elseif($appinfo['wxpay_type']==3){
				if(!$payorder){
                    $payorder = Db::name('payorder')->where('ordernum',$ordernum)->where('status',1)->where('aid', $aid)->find();
                }
                if($payorder){
                    //检查支付流水表是否存在当前已支付的订单
                    $pay_transaction = Db::name('pay_transaction')->where(['aid'=>$aid,'ordernum'=>$ordernum,'type'=>$payorder['type'],'status'=>1])->order('id desc')->find();
                    if($pay_transaction){
                        //如果有数据取流水单号发起退款
                        $ordernum = $pay_transaction['transaction_num'];
                    }
                }
				$rs = \app\custom\Sxpay::refund($aid,$platform,$ordernum,$totalprice,$refundmoney,$refund_desc,$bid);
				return $rs;
            }elseif($appinfo['wxpay_type']==4){
                if(getcustom('pay_huifu')){
                    $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,0,$refund_desc,$ordernum);
                    $huifu->setTradeType($platform);
                    $huifu->setPayType('wxpay');
                    $rs = $huifu->refund($refundmoney,$payorder);
                    return $rs;
                }
			}elseif($appinfo['wxpay_type']==6){
                if(getcustom('pay_allinpay')){
                	$mid = $otherparams && $otherparams['mid']? $otherparams['mid']:0;
                	$tablename = $otherparams && $otherparams['tablename']? $otherparams['tablename']:'';
                	//通联支付 云商通
                    $yunstuser = Db::name('member_allinpay_yunst_user')->where('mid',$mid)->where('aid', $aid)->where('memberType',3)->find();
                    if(!$yunstuser){
                        return ['status'=>0,'msg'=>'通联会员不存在'];
                    }

                	$refund_ordernum = $otherparams && $otherparams['refund_ordernum']?$otherparams['refund_ordernum']:$ordernum.'_'.$aid.'_'.rand(10000,99999);
                    //通联支付
                    $params = [
                        'aid'=>$aid,'bid'=>$bid,'mid'=>$mid,'platform'=>'mp','paytype'=>'wx',
                        'refund_desc'=>$refund_desc,'tablename'=>$tablename,'paylog'=>$paylog,'totalprice'=>$totalprice,'refundmoney'=>$refundmoney,'ordernum'=>$ordernum,
                        'bizOrderNo'=>$refund_ordernum,'oriBizOrderNo'=>$ordernum,'bizUserId'=>$yunstuser['bizUserId'],'amount'=>intval(bcmul($refundmoney, 100, 0)),
                    ];
                    $rs = \app\custom\AllinpayYunst::refund($params);
                    return $rs;
                }
            }else{
                $dbwxpayset = getSysset('wxpayset');
			    if($bid > 0 && ($platform =='cashdesk' || $platform =='restaurant_cashdesk')){
                    $bset = getBusinessSysset($aid);
                    if($bset['wxfw_status']==2){
                        $dbwxpayset = getSysset('wxpayset');
                    }else{
                        $dbwxpayset = [
                            'mchname'=>$bset['wxfw_mchname'],
                            'appid'=>$bset['wxfw_appid'],
                            'mchid'=>$bset['wxfw_mchid'],
                            'mchkey'=>$bset['wxfw_mchkey'],
                            'apiclient_cert'=>$bset['wxfw_apiclient_cert'],
                            'apiclient_key'=>$bset['wxfw_apiclient_key'],
                        ];
                    }
                }
				$pars['appid'] = $dbwxpayset['appid'];
				$pars['sub_appid'] = $appinfo['appid'];
				$pars['mch_id'] = $dbwxpayset['mchid'];
				$pars['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
				$mchkey = $dbwxpayset['mchkey'];
				$sslcert = ROOT_PATH.$dbwxpayset['apiclient_cert'];
				$sslkey = ROOT_PATH.$dbwxpayset['apiclient_key'];
			}
		}
		// 海外版
        if(getcustom('wxpay_global') && $appinfo['wxpay_type']==9){

			$merchantId = $appinfo['wxpay_mchid_global'];
			$merchantPrivateKeyFilePath = ROOT_PATH.$appinfo['wxpay_apiclient_key_global'];
			$merchantPrivateKeyInstance = PemUtil::loadPrivateKey($merchantPrivateKeyFilePath); // 私钥文件路径
			$merchantCertificateSerial = $appinfo['wxpay_serial_no_global'];
			$platformCertificateFilePath = ROOT_PATH.$appinfo['wxpay_wechatpay_pem_global'];
			$plate_pem = file_get_contents( $platformCertificateFilePath);
			$platformPublicKeyInstance = Rsa::from($plate_pem, Rsa::KEY_TYPE_PUBLIC);
			$platformCertificateSerial = PemUtil::parseCertificateSerialNo($plate_pem);

			// init a API V3 instance
			$instance = Builder::factory([
			    'mchid'      => $merchantId,
			    'serial'     => $merchantCertificateSerial,
			    'privateKey' => $merchantPrivateKeyInstance,
			    'base_uri'   => 'https://apihk.mch.weixin.qq.com', // 强制香港节点
			    'certs'      => [
			        $platformCertificateSerial => $platformPublicKeyInstance,
			    ],
			]); 

			// 退款参数
			$params = [
				'appid' => $appinfo['appid'],
			    'mchid' => $merchantId,
			    'out_trade_no' => $ordernum, // 或 'out_trade_no'
			    'out_refund_no'  => $ordernum. '_' . rand(1000, 9999),
			    'amount'         => [
			        'refund'   => intval(bcmul($refundmoney, 100, 0)), // 退款金额（单位：分）
			        'total'    => intval(bcmul($totalprice, 100, 0)), // 原订单金额
			        'currency' => $appinfo['currency_global'], // 货币类型
			    ],
			];

			// 调用退款接口
			$response = $instance->chain('v3/global/refunds')->post(['json' => $params]);
			$result = json_decode($response->getBody(), true);
			// 处理响应
			if ($response->getStatusCode() === 200) {
			    //记录
				$data = [];
				$data['aid'] = $aid;
				$data['mch_id'] = $appinfo['wxpay_mchid_global'];
				$data['ordernum'] = $ordernum;
				$data['out_refund_no'] = $params['out_refund_no'];
				$data['totalprice'] = $totalprice;
				$data['refundmoney'] = $refundmoney;
				$data['createtime'] = date('Y-m-d H:i:s');
				$data['status'] = 1;
				$data['remark'] = $refund_desc;
				Db::name('wxrefund_log')->insert($data);
				if($paylog){
					Db::name('wxpay_log')->where('id',$paylog['id'])->inc('refund_money',$refundmoney)->update();
				}
				return ['status'=>1,'msg'=>'退款成功','resp'=>$result];
			} else {
				//记录
				$data = [];
				$data['aid'] = $aid;
				$data['mch_id'] =  $appinfo['wxpay_mchid_global'];
				$data['ordernum'] = $ordernum;
				$data['out_refund_no'] = $appinfo['out_refund_no'];
				$data['totalprice'] = $totalprice;
				$data['refundmoney'] = $refundmoney;
				$data['createtime'] = date('Y-m-d H:i:s');
				$data['status'] = 2;
				$data['remark'] = $refund_desc;
				$data['errmsg'] = $response->getBody();
				Db::name('wxrefund_log')->insert($data);
				return ['status'=>0,'msg'=>'退款失败','resp'=>$result];
			}
		}

        if(empty($sslcert) || $sslcert == ROOT_PATH || empty($sslkey) || $sslkey == ROOT_PATH){
            return ['status'=>0,'msg'=>'请配置支付证书和密钥'];
        }
		$pars['nonce_str'] = random(32);
		$pars['out_trade_no'] = $ordernum;
		$pars['out_refund_no'] = $ordernum. '_' . rand(1000, 9999);
		$pars['total_fee'] = bcmul($totalprice, 100, 0);
		$pars['refund_fee'] = bcmul($refundmoney, 100, 0);
		$pars['refund_desc'] = $refund_desc;
		ksort($pars, SORT_STRING);
		$string1 = '';
		foreach ($pars as $k => $v) {
			$string1 .= "{$k}={$v}&";
		} 
		$string1 .= "key=" . $mchkey;
		$pars['sign'] = strtoupper(md5($string1));
		$xml = array2xml($pars);
		
        //小程序支付 申请退款 https://pay.weixin.qq.com/wiki/doc/api/wxa/wxa_api.php?chapter=9_4
		$client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
		$response = $client->request('POST',"https://api.mch.weixin.qq.com/secapi/pay/refund",['body'=>$xml,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
		$info = $response->getBody()->getContents();

		$resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
		if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
			//记录
			$data = [];
			$data['aid'] = $aid;
			$data['mch_id'] = $pars['mch_id'];
			$data['ordernum'] = $ordernum;
			$data['out_refund_no'] = $pars['out_refund_no'];
			$data['totalprice'] = $totalprice;
			$data['refundmoney'] = $refundmoney;
			$data['createtime'] = date('Y-m-d H:i:s');
			$data['status'] = 1;
			$data['remark'] = $refund_desc;
			Db::name('wxrefund_log')->insert($data);
			if($paylog){
				Db::name('wxpay_log')->where('id',$paylog['id'])->inc('refund_money',$refundmoney)->update();
			}
			return ['status'=>1,'msg'=>'退款成功','resp'=>$resp];
		}else{
            \think\facade\Log::error([
                'file'=>__FILE__,
                'line'=>__LINE__,
                'pars'=>json_encode($pars),
                'resp'=>$resp
            ]);
			$msg = '未知错误';
			if ($resp['return_code'] == 'FAIL') {
				$msg = $resp['return_msg'];
			} 
			if ($resp['result_code'] == 'FAIL') {
				$msg = $resp['err_code_des'];
			}
			//记录
			$data = [];
			$data['aid'] = $aid;
			$data['mch_id'] = $pars['mch_id'];
			$data['ordernum'] = $ordernum;
			$data['out_refund_no'] = $pars['out_refund_no'];
			$data['totalprice'] = $totalprice;
			$data['refundmoney'] = $refundmoney;
			$data['createtime'] = date('Y-m-d H:i:s');
			$data['status'] = 2;
			$data['remark'] = $refund_desc;
			$data['errmsg'] = $msg;
			Db::name('wxrefund_log')->insert($data);
			return ['status'=>0,'msg'=>$msg,'resp'=>$resp];
		}
	}
	//发红包 https://pay.weixin.qq.com/wiki/doc/api/tools/cash_coupon_xcx.php?chapter=18_4&index=1
	public static function sendredpackage($aid,$mid,$platform,$money,$act_name='微信红包',$send_name='微信红包',$wishing='恭喜发财',$remark='微信红包',$scene_id='',$log=[]){
		if(!$aid || !$mid || !$money) return ['status'=>0,'msg'=>'参数错误'];
		
		if($platform == 'wx'){
			$openid = Db::name('member')->where('id',$mid)->value('wxopenid');
			$url = 'https://api.mch.weixin.qq.com/mmpaymkttransfers/sendminiprogramhb';
			$appinfo = \app\common\System::appinfo($aid,'wx');
		}else{
			$openid = Db::name('member')->where('id',$mid)->value('mpopenid');
			$url = "https://api.mch.weixin.qq.com/mmpaymkttransfers/sendredpack";
			$appinfo = \app\common\System::appinfo($aid,'mp');
		}

		$package = array();
		$package['wxappid'] = $appinfo['appid'];
		$package['mch_id'] = $appinfo['wxpay_mchid'];
		$mchkey = $appinfo['wxpay_mchkey'];
		$sslcert = ROOT_PATH.$appinfo['wxpay_apiclient_cert'];
		$sslkey = ROOT_PATH.$appinfo['wxpay_apiclient_key'];
		//dump($sslkey);
		$ordernum = $log['ordernum'] ?? date('ymdHis').$aid.rand(1000, 9999);//单号相同为再次发放
		$package['mch_billno'] = $ordernum;
		$package['send_name'] = $send_name;	//商户名称 红包发送者名称
		$package['re_openid'] = $openid;	//用户openid
		$package['total_amount'] = bcmul($money, 100, 0);	//付款金额
		$package['total_num'] = 1;	//红包发放总人数
		$package['wishing'] = $wishing;//红包祝福语
		//$package['client_ip'] = '127.0.0.1';
		$package['act_name'] = mb_substr($act_name,0,30);//活动名称
		$package['remark'] = $remark;  //备注信息
		if($scene_id){
			$package['scene_id'] = $scene_id;  //场景id
		}
		if($platform == 'wx'){
			$package['notify_way'] = 'MINI_PROGRAM_JSAPI';
		}
		$nonce_str = '';
		$str = '1234567890abcdefghijklmnopqrstuvwxyz';
		for($i=0;$i<30;$i++){
			$j=rand(0,35);
			$nonce_str .= $str[$j];
		}
		$package['nonce_str'] = $nonce_str;//随机字符串，不长于32位
		ksort($package, SORT_STRING);
		$string1 = '';
		foreach ($package as $key => $v) {
			if (empty($v)) {
				continue;
			} 
			$string1 .= "{$key}={$v}&";
		}
		$string1 .= "key={$mchkey}";
		$package['sign'] = strtoupper(md5($string1));
		$xml = array2xml($package);
		//dump($package);

		$client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
		$response = $client->request('POST',$url,['body'=>$xml,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
		$info = $response->getBody()->getContents();

		$resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
		//dump($resp);die;
		if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
			//记录
			$data = [];
			$data['aid'] = $aid;
			$data['openid'] = $openid;
			$data['money'] = $money;
			$data['appid'] = $appinfo['appid'];
			$data['mchid'] = $appinfo['wxpay_mchid'];
			$data['ordernum'] = $ordernum;
			$data['createtime'] = date('Y-m-d H:i:s');
			$data['status'] = 1;
			$data['remark'] = '发送成功';
            $data['platform'] = $platform;
			Db::name('sendredpack_log')->insert($data);
			return ['status'=>1,'msg'=>'发送成功','resp'=>$resp];
		}else{
			$msg = '未知错误';
			if ($resp['return_code'] == 'FAIL') {
				$msg = $resp['return_msg'];
			} 
			if ($resp['result_code'] == 'FAIL') {
				$msg = $resp['err_code_des'];
			}
			//记录
			$data = [];
			$data['aid'] = $aid;
			$data['openid'] = $openid;
			$data['money'] = $money;
			$data['appid'] = $appinfo['appid'];
			$data['mchid'] = $appinfo['wxpay_mchid'];
			$data['ordernum'] = $ordernum;
			$data['createtime'] = date('Y-m-d H:i:s');
			$data['status'] = 2;
			$data['remark'] = $msg;
            $data['platform'] = $platform;
			Db::name('sendredpack_log')->insert($data);
			return ['status'=>0,'msg'=>$msg,'resp'=>$resp];
		}
	}
    //查询红包信息 https://pay.weixin.qq.com/wiki/doc/api/tools/cash_coupon_xcx.php?chapter=18_6&index=5
    public static function gethbinfo($log){
        $url = 'https://api.mch.weixin.qq.com/mmpaymkttransfers/gethbinfo';
        if($log['platform']){
            $platform = $log['platform'];
        }else{
            $admin_setapp_wx = Db::name('admin_setapp_wx')->where('aid',$log['aid'])->where('wxpay_mchid',$log['mchid'])->find();
            if($admin_setapp_wx){
                $platform = 'wx';
            }else{
                $platform = 'mp';
            }
        }

        $appinfo = \app\common\System::appinfo($log['aid'],$platform);
        $mchkey = $appinfo['wxpay_mchkey'];
        $sslcert = ROOT_PATH.$appinfo['wxpay_apiclient_cert'];
        $sslkey = ROOT_PATH.$appinfo['wxpay_apiclient_key'];

        $package = array();
        $package['appid'] = $log['appid'];
        $package['mch_id'] = $log['mchid'];
        $package['mch_billno'] = $log['ordernum'];
        $package['bill_type'] = 'MCHT';
        $nonce_str = '';
        $str = '1234567890abcdefghijklmnopqrstuvwxyz';
        for($i=0;$i<30;$i++){
            $j=rand(0,35);
            $nonce_str .= $str[$j];
        }
        $package['nonce_str'] = $nonce_str;//随机字符串，不长于32位
        ksort($package, SORT_STRING);
        $string1 = '';
        foreach ($package as $key => $v) {
            if (empty($v)) {
                continue;
            }
            $string1 .= "{$key}={$v}&";
        }
        $string1 .= "key={$mchkey}";
        $package['sign'] = strtoupper(md5($string1));
        $xml = array2xml($package);
        //dump($package);

        $client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
        $response = $client->request('POST',$url,['body'=>$xml,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
        $info = $response->getBody()->getContents();

        $resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
        return $resp;
    }

	//企业付款到零钱，商家转账到零钱需要证书
	public static function transfers($aid,$mid,$money,$ordernum='',$platform='wx',$desc='打款'){
//		$set = Db::name('admin_set')->where('aid', $aid)->find();
		if(!$platform){
			$openid = Db::name('member')->where('id',$mid)->value('mpopenid');
			if(!$openid){
				$platform = 'wx';
			}else{
				$platform = 'mp';
			}
		}
		if($platform == 'wx'){ //小程序
			$openid = Db::name('member')->where('id',$mid)->value('wxopenid');
			$appinfo = \app\common\System::appinfo($aid,'wx');
            if(empty($appinfo)) {
                $openid = Db::name('member')->where('id',$mid)->value('mpopenid');
                $appinfo = \app\common\System::appinfo($aid,'mp');
            }
		}else{ //公众号网页
			$openid = Db::name('member')->where('id',$mid)->value('mpopenid');
			$appinfo = \app\common\System::appinfo($aid,'mp');
            if(empty($appinfo)) {
                $openid = Db::name('member')->where('id',$mid)->value('wxopenid');
                $appinfo = \app\common\System::appinfo($aid,'wx');
            }
		}
		if(!$openid) return ['status'=>0,'msg'=>'未查找到'.t('会员').'openid'];
        if(empty($appinfo)) return ['status'=>0,'msg'=>'请先配置微信公众号或者微信小程序支付'];
        if(!$ordernum) $ordernum = date('ymdHis') .$aid. rand(1000, 9999);
        if(empty($appinfo['wxpay_apiclient_key'])) return ['status'=>0,'msg'=>'请在微信支付设置中设置证书密钥'];
        $sslcert = ROOT_PATH.$appinfo['wxpay_apiclient_cert'];//PEM证书
		$sslkey = ROOT_PATH.$appinfo['wxpay_apiclient_key'];//证书密钥
        if(!file_exists($sslkey)) return ['status'=>0,'msg'=>'证书密钥文件不存在，请在微信支付设置中设置证书密钥'];

        if($appinfo['wxpay_serial_no']){
            //证书序列号 商家转账到零钱 介绍 https://pay.weixin.qq.com/docs/merchant/products/batch-transfer-to-balance/introduction.html,api文档 https://pay.weixin.qq.com/docs/merchant/apis/batch-transfer-to-balance/transfer-batch/initiate-batch-transfer.html
            if(empty($appinfo['wxpay_serial_no'])) return ['status'=>0,'msg'=>'请在微信支付设置中设置证书序列号'];
			$params = [];
			$params['appid'] = $appinfo['appid'];
			$params['out_batch_no'] = (string) $ordernum;
			$params['batch_name'] = $desc;
			$params['batch_remark'] = $desc;
			$params['total_amount'] = intval(bcmul($money,100,0));
			$params['total_num'] = 1;
			$params['transfer_detail_list'] = [[
				'out_detail_no'=>$ordernum,
				'transfer_amount'=>intval(bcmul($money,100,0)),
				'transfer_remark'=>$desc,
				'openid'=>$openid,
			]];
            $params['notify_url'] = PRE_URL.'/notify.php';
            Log::write([
                'file'=>__FILE__.__LINE__,
                'params'=>jsonEncode($params)
            ]);
			$rs = self::request_v3('https://api.mch.weixin.qq.com/v3/transfer/batches','POST',$appinfo['wxpay_mchid'],$appinfo['wxpay_serial_no'],$sslkey,$params);
			//$rs = self::request_v3('https://api.mch.weixin.qq.com/v3/certificates','GET',$appinfo['wxpay_mchid'],$appinfo['wxpay_serial_no'],$sslkey);
            Log::write([
                'rs'=>jsonEncode($rs)
            ]);
            //todo 存在二次审核情况 需要优化并处理回调
            if($rs['status'] == 1){
				$rs['msg'] = '打款成功';
			}
			return $rs;
		}

        if(empty($appinfo['wxpay_apiclient_cert'])) return ['status'=>0,'msg'=>'请在微信支付设置中设置PEM证书'];
        if(!file_exists($sslcert)) return ['status'=>0,'msg'=>'PEM证书文件不存在，请在微信支付设置中设置PEM证书'];

		$pars = array();
		$pars['mch_appid'] = $appinfo['appid'];
		$pars['mchid'] = $appinfo['wxpay_mchid'];
		$pars['nonce_str'] = random(32);
		$pars['partner_trade_no'] = $ordernum;

		$pars['openid'] = $openid;
		$pars['check_name'] = 'NO_CHECK';
		$pars['amount'] = intval(bcmul($money,100,0));
		$pars['desc'] = $desc;
		$pars['spbill_create_ip'] = $_SERVER["REMOTE_ADDR"];
		ksort($pars, SORT_STRING);
		$string1 = '';
		foreach ($pars as $k => $v) {
			$string1 .= "{$k}={$v}&";
		} 
		$string1 .= "key=" . $appinfo['wxpay_mchkey'];
		$pars['sign'] = strtoupper(md5($string1));
		$xml = array2xml($pars);

        //企业付款至用户零钱 https://pay.weixin.qq.com/wiki/doc/api/tools/mch_pay.php?chapter=14_1
		$client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
		$response = $client->request('POST','https://api.mch.weixin.qq.com/mmpaymkttransfers/promotion/transfers',['body'=>$xml,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
		$info = $response->getBody()->getContents();

		$resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));

		if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
			return ['status'=>1,'msg'=>'打款成功','resp'=>$resp];
		}else{
            Log::write([
                'file'=>__FILE__.__LINE__,
                'transfers'=>$pars,
                'resp' => $resp
            ]);
			$msg = '未知错误';
			if ($resp['return_code'] == 'FAIL') {
				$msg = $resp['return_msg'];
			} 
			if ($resp['result_code'] == 'FAIL') {
				$msg = $resp['err_code_des'];
			}
			return ['status'=>0,'msg'=>$msg,'resp'=>$resp];
		}
	}
	//v3接口请求
	public static function request_v3($url,$method,$mchid,$serial_no,$sslkey,$params=[]){
        if(empty($sslkey)) return ['status'=>0,'msg'=>'请在微信支付设置中设置证书密钥'];
        if(empty($serial_no)) return ['status'=>0,'msg'=>'请在微信支付设置中设置证书序列号'];
		if($method == 'POST'){
			$body = jsonEncode($params);
		}else{
			$body = '';
		}
		$timestamp = time();
		$nonce = random(16);
		$url_parts = parse_url($url);
		$canonical_url = ($url_parts['path'] . (!empty($url_parts['query']) ? "?${url_parts['query']}" : ""));
		$message = $method."\n".
			$canonical_url."\n".
			$timestamp."\n".
			$nonce."\n".
			$body."\n";
		$mch_private_key = file_get_contents($sslkey);
		//var_dump($message);
		//var_dump($mch_private_key);
		openssl_sign($message, $raw_sign, $mch_private_key, 'sha256WithRSAEncryption');
		$sign = base64_encode($raw_sign);
		$schema = 'WECHATPAY2-SHA256-RSA2048';
		$token = sprintf('mchid="%s",nonce_str="%s",timestamp="%d",serial_no="%s",signature="%s"',$mchid, $nonce, $timestamp, $serial_no, $sign);
		$headers = [];
		$headers[] = "Content-Type: application/json";
		$headers[] = "Accept: application/json";
		$headers[] = "Authorization: {$schema} {$token}";
        $headers[] = 'User-Agent:Mozilla/5.0 (Windows NT 10.0; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/63.0.3239.132 Safari/537.36';
		//$headers[] = "Wechatpay-Serial: ";

		$ch = curl_init ();
		curl_setopt ( $ch, CURLOPT_URL, $url);
		curl_setopt ( $ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt ( $ch, CURLOPT_SSL_VERIFYPEER, FALSE );
		curl_setopt ( $ch, CURLOPT_AUTOREFERER, 1 );
		if($method == 'POST'){
			curl_setopt ( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
			curl_setopt ( $ch, CURLOPT_POSTFIELDS, $body);
		}
		curl_setopt ( $ch, CURLOPT_USERAGENT,$_SERVER['HTTP_USER_AGENT']);
		curl_setopt ( $ch, CURLOPT_RETURNTRANSFER, true );
		$info = curl_exec ( $ch );
		if (curl_errno ( $ch )) {
			return ['status'=>0,'msg'=>curl_error($ch)];
		}
		curl_close ( $ch );
		$resp = json_decode($info,true);
		//var_dump($url);
		//var_dump($headers);
		if(!$resp){
            Log::write([
                'file'=>__FILE__.__LINE__,
                'params'=>$params,
                'resp' => $info
            ]);
			return ['status'=>0,'msg'=>'未知错误','info'=>$info];
		}elseif($resp['code']){
            Log::write([
                'file'=>__FILE__.__LINE__,
                'params'=>$params,
                'resp' => $info
            ]);
			return ['status'=>0,'msg'=>$resp['message'],'resp'=>$resp,'params'=>$params];
		}else{
			return ['status'=>1,'msg'=>'请求成功','resp'=>$resp];
		}
	}
	//获取订单的佣金
	public static function getcommission($type,$ordernum){
		$payorder = Db::name('payorder')->where('type',$type)->where('ordernum',$ordernum)->find();
		\think\facade\Log::write($payorder);
		$totalcommission = Db::name('member_commission_record')->where('type',$type)->where('orderid',$payorder['orderid'])->sum('commission');

		\think\facade\Log::write($totalcommission);
		if(!$totalcommission || $totalcommission <=0) $totalcommission = 0;
		return $totalcommission;
	}

    /**
     * pay_sig  支付签名算法 B2B
     * @param  string  $uri  当前请求的API的uri部分
     * @param  string  $post_body  http POST的数据包体
     * @param  string  $appkey  对应环境的AppKey 可通过小程序MP查看：门店助手 -> 支付管理 -> 商户号管理查看详情->基本配置中的沙箱AppKey和现网AppKey。注意：记得根据env值选择不同AppKey，env = 0对应现网AppKey，env = 1对应沙箱AppKey    获得方式相同，服务器API只用现网AppKey，不区分环境
     * @return string 支付请求签名pay_sig
     */
    private function b2b_pay_sig($uri, $post_body, $appkey) {
        $need_sign_msg = $uri . '&' . $post_body;
        return hash_hmac('sha256', $need_sign_msg, $appkey);
    }
    /**
     * 用户登录态signature签名算法
     *
     * @param string $post_body http POST的数据包体
     * @param string $session_key 当前用户有效的session_key
     * @return string 用户登录态签名signature
     */
    private function b2b_signature($post_body, $session_key) {
        return hash_hmac('sha256', $post_body, $session_key);
    }

    //查询订单待分账金额 文档 https://pay.weixin.qq.com/wiki/doc/api/allocation_sl.php?chapter=25_10&index=7
    public static function fenzhangQuery($mchid,$mchkey,$transaction_id)
    {
        $pars = [];
        $pars['mch_id'] = $mchid;
        $pars['nonce_str'] = random(32);
        $pars['transaction_id'] = $transaction_id;
        ksort($pars, SORT_STRING);
        $string1 = '';
        foreach ($pars as $k => $v) {
            $string1 .= "{$k}={$v}&";
        }
        $string1 .= "key=" . $mchkey;
        $pars['sign'] = strtoupper(hash_hmac("sha256",$string1 ,$mchkey));
        $dat = array2xml($pars);
        $client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
        $response = $client->request('POST',"https://api.mch.weixin.qq.com/pay/profitsharingorderamountquery",['body'=>$dat]);
        $info = $response->getBody()->getContents();

        $resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
        //Log::write($resp);
        if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
            $msg = '订单剩余待分金额：'.$resp['unsplit_amount'].'分';
            return ['status'=>1,'msg'=>$msg,'resp'=>$resp];
        }else{
            $msg = '未知错误';
            if ($resp['return_code'] == 'FAIL') {
                $msg = $resp['return_msg'];
            }
            if ($resp['result_code'] == 'FAIL') {
                $msg = $resp['err_code_des'];
            }
            return ['status'=>0,'msg'=>$msg,'resp'=>$resp];
        }
    }

    //获取商家转账失败原因
    public static function transfer_fail_reason_msg($reason){
        $reason_arr = [
            "ACCOUNT_FROZEN" => "该用户账户被冻结",
            "ACCOUNT_NOT_EXIST" => "该用户账户不存在",
            "BANK_CARD_ACCOUNT_ABNORMAL" => "银行卡已被销户、冻结、作废、挂失等致无法入账",
            "BANK_CARD_BANK_INFO_WRONG" => "登记的银行名称或分支行信息有误",
            "BANK_CARD_CARD_INFO_WRONG" => "银行卡户名或卡号有误",
            "BANK_CARD_COLLECTIONS_ABOVE_QUOTA" => "银行卡属二/三类卡，达到收款限额无法入账",
            "BANK_CARD_PARAM_ERROR" => "用户收款卡错误，请核实信息",
            "BANK_CARD_STATUS_ABNORMAL" => "银行卡状态异常，无法入账",
            "BLOCK_B2C_USERLIMITAMOUNT_BSRULE_MONTH" => "超出用户月转账收款限额，本月不支持继续向该用户付款",
            "BLOCK_B2C_USERLIMITAMOUNT_MONTH" => "用户账户存在风险收款受限，本月不支持继续向该用户付款",
            "DAY_RECEIVED_COUNT_EXCEED" => "超过用户日收款次数，核实产品设置是否准确",
            "DAY_RECEIVED_QUOTA_EXCEED" => "超过用户日收款额度，核实产品设置是否准确",
            "EXCEEDED_ESTIMATED_AMOUNT" => "转账金额超过预约金额范围，请检查",
            "ID_CARD_NOT_CORRECT" => "收款人身份证校验不通过，请核实信息",
            "MERCHANT_REJECT" => "商户员工（转账验密人）已驳回转账",
            "MERCHANT_NOT_CONFIRM" => "商户员工（转账验密人）超时未验密",
            "NAME_NOT_CORRECT" => "收款人姓名校验不通过，请核实信息",
            "OPENID_INVALID" => "OpenID格式错误或者不属于商家公众账号",
            "OTHER_FAIL_REASON_TYPE" => "其它失败原因",
            "OVERDUE_CLOSE" => "超过系统重试期，系统自动关闭",
            "PAYEE_ACCOUNT_ABNORMAL" => "用户账户收款异常，请联系用户完善其在微信支付的身份信息以继续收款",
            "PAYER_ACCOUNT_ABNORMAL" => "商户账户付款受限，可前往商户平台获取解除功能限制指引",
            "PRODUCT_AUTH_CHECK_FAIL" => "未开通该权限或权限被冻结，请核实产品权限状态",
            "REALNAME_ACCOUNT_RECEIVED_QUOTA_EXCEED" => "用户账户收款受限，请引导用户在微信支付查看详情",
            "REAL_NAME_CHECK_FAIL" => "收款人未实名认证，需要用户完成微信实名认证",
            "RECEIVE_ACCOUNT_NOT_CONFIGURE" => "请前往商户平台-商家转账到零钱-前往功能-转账场景中添加",
            "RESERVATION_INFO_NOT_MATCH" => "转账信息，如用户OpenID等参数，与预约时传入的信息不一致，请检查",
            "RESERVATION_SCENE_NOT_MATCH" => "该预约单的转账场景与发起转账时传入的不同，请检查",
            "RESERVATION_STATE_INVALID" => "预约转账单状态异常，请检查",
            "TRANSFER_QUOTA_EXCEED" => "超过用户单笔收款额度，核实产品设置是否准确",
            "TRANSFER_REMARK_SET_FAIL" => "转账备注设置失败， 请调整后重新再试",
            "TRANSFER_RISK" => "该笔转账可能存在风险，已被微信拦截",
            "TRANSFER_SCENE_INVALID" => "你尚未获取该转账场景，请确认转账场景ID是否正确",
            "TRANSFER_SCENE_UNAVAILABLE" => "该转账场景暂不可用，请确认转账场景ID是否正确"
        ];
        if(isset($reason_arr[$reason])){
            return $reason_arr[$reason].'('.$reason.')';
        }else{
            return $reason;
        }
    }

    //检查是否开启微信小程序虚拟支付
    public static function checkVirtualpay($aid,$platform = '',$payscene='kecheng',$appinfo=[]){
        //是否开启了虚拟支付virtual_pay 0 未开启 1 开启
        $rdata = ['status'=>1,'virtual_pay'=>1,'appinfo'=>[],'virtual_radiomsg'=>''];
        if($platform && $platform != 'wx' ){
        	return ['status'=>0,'virtual_pay'=>0,'appinfo'=>[],'virtual_radiomsg'=>''];
        }
        if(!$appinfo){
        	$rdata['appinfo'] = $appinfo = \app\common\System::appinfo($aid,'wx');
        }else{
        	$rdata['appinfo'] = $appinfo;
        }

        if($appinfo && $appinfo['virtual_pay'] && !empty('virtual_offerid') && !empty('virtual_appkey') && !empty('virtual_name')){
            //判断支付场景里是否有知识付费模块
            $virtual_payscenes = !empty($appinfo['virtual_payscene'])?explode(',',$appinfo['virtual_payscene']):[];
            if(in_array($payscene, $virtual_payscenes) || in_array('all', $virtual_payscenes)){
                $rdata['virtual_pay'] = 1;
                $virtual_price = 0;
                $virtual_radiomsg = '虚拟商品微信小程序需要用虚拟支付，兑换比例';
                if($appinfo['virtual_radio'] == 1){
                    $virtual_radiomsg .= '1人民币=1'.$appinfo['virtual_name'];
                }else if($appinfo['virtual_radio'] == 2){
                	$virtual_radiomsg .= '1人民币=10'.$appinfo['virtual_name'];
                }else{
                    $virtual_radiomsg .= '1人民币=100'.$appinfo['virtual_name'];
                }
                $rdata['virtual_radiomsg'] = $virtual_radiomsg;
            }else{
            	$rdata['status'] = 0;
                $rdata['virtual_pay'] = 0;
                $rdata['msg'] = '暂不支持该支付方式';
            }
        }else{
        	$rdata['status'] = 0;
            $rdata['virtual_pay'] = 0;
            $rdata['msg'] = '未开启该支付方式';
        }
        return $rdata;
    }

    //检查是否开启微信小程序虚拟支付
    public static function checkVirtualpayVersionOS($platform = '',$hostSDKVersion = '', $osname = '',$osVersion = ''){
    	$rdata = [];
    	$rdata['status'] = 1;
      	$rdata['virtual_pay'] = 1;
        //判断版本是否支持虚拟支付 基础库 2.19.2 开始支持，低版本需做兼容处理
        if($platform && $platform == 'wx' && $hostSDKVersion){
            $hostSDKVersionArr = explode('.',$hostSDKVersion);
            if($hostSDKVersionArr[0]<2){
              $rdata['virtual_pay'] = 0;
            }else if($hostSDKVersionArr[0]==2){
              if($hostSDKVersionArr[1]<19){
                $rdata['virtual_pay'] = 0;
              }else if($hostSDKVersionArr[1]==19){
                if($hostSDKVersionArr[2]<2){
                  $rdata['virtual_pay'] = 0;
                }
              }
            }
            if(!$rdata['virtual_pay']){
            	$rdata['status'] = 0;
	            $rdata['msg'] = '当前小程序版本低于2.19.2版本，暂不支持购买';
	            return $rdata;
            }
        }
        if($osname == 'ios' && $osVersion ){
        	$osVersionArr = explode('.',$osVersion);
        	if($osVersionArr[0]<15){
        		$rdata['virtual_pay'] = 0;
	        	$rdata['status'] = 0;
	            $rdata['msg'] = '当前IOS版本低于15版本，暂不支持购买';
	            return $rdata;
        	}
        }
        return $rdata;
    }
    //处理微信小程序虚拟价格
    public static function dealVirtualprice($wxinfo,$price,$osname = ''){
    	//ios最低1元
    	if($osname == 'ios' && $price>0 && $price<1){
        	$price = 1;
        }
        $virtual_price = 0;
        if($wxinfo['virtual_radio'] == 1){
        	$virtual_price = ceil($price);
        }else if($wxinfo['virtual_radio'] == 2){
            $virtual_price = $price * 10;
            $virtual_price = ceil($virtual_price);
        }else{
            $virtual_price = $price * 100;
            $virtual_price = ceil($virtual_price);
        }
        return $virtual_price;
    }
    //微信小程序虚拟支付
    public static function build_virtual($aid,$bid=0,$mid,$appinfo=[],
    	$params = [
    		'price'=>0,'virtual_price'=>0,'title'=>'','payorderid'=>0,
    		'from_orderid'=>'','from_ordernum'=>'','from_ordertype'=>'',
    		'osname'=>''
    	]
    ){
    	
        if(!$appinfo) $appinfo = \app\common\System::appinfo($aid,'wx');
        if(!$appinfo) return ['status'=>0,'msg'=>'未开启该支付方式'];
        $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->find();
        if(!$member) return ['status'=>0,'msg'=>t('会员').'信息有误'];
		if(!$member['session_key'] || empty($member['session_key'])) return ['status'=>0,'msg'=>'获取授权信息失败'];

        //生成充值记录
        $data = [];
        $data['aid'] = $aid;
        $data['bid'] = $bid;
        $data['mid'] = $mid;
        $data['ordernum'] = date('ymdHis').rand(100000,999999);
        $data['title'] = $params['title']??'';
        $data['totalprice'] = $params['totalprice']??0;//实际支付价格，支付完成后再次改为线上实际支付价格
        $data['virtual_totalprice'] = $params['virtual_totalprice']??0;//代币价格
        $data['from_orderid'] = $params['from_orderid']??'';//来源订单ID
        $data['from_ordernum'] = $params['from_ordernum']??'';//来源订单号
        $data['from_ordertype'] = $params['from_ordertype']??'';//来源订单类型
        $data['osname'] = $params['osname']??'';//手机端操作系统
        $data['platform'] = 'wx';
        $data['createtime'] = time();
        $orderid = Db::name('virtual_order')->insertGetId($data);
        if(!$orderid) return ['status'=>0,'msg'=>'操作失败'];

        $signData = [];
        $signData['offerId']      = strval($appinfo['virtual_offerid']); // 虚拟支付id
        $signData['buyQuantity']  = intval($data['virtual_totalprice']);// 数量
        $signData['env']          = 0;// 支付环境 0-正式环境（默认） 1-沙箱环境
        $signData['currencyType'] = 'CNY';
        $signData['outTradeNo']   = strval($data['ordernum']);// 订单号
        $signData['attach']       = $aid.':'.$params['from_ordertype'].':wx:'.$bid;// 透传参数
        $signDataJson = json_encode($signData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // 支付签名， 固定传requestVirtualPayment
        $paySig = self::b2b_pay_sig('requestVirtualPayment', $signDataJson , $appinfo['virtual_appkey']);
        // 用户态签名，需要拿到小程序登录的session_key，通过微信codeSession接口获取
        $userSignature = self::b2b_signature($signDataJson, $member['session_key']);

        return [
            'status'     => 1,
            'mode'       => 'short_series_coin', //short_series_goods 道具购买 short_series_coin 代币充值
            'offerId'    => $appinfo['virtual_offerid'],
            'buyQuantity'=> $data['virtual_totalprice'],
            'env'        => $signData['env'],
            'outTradeNo' => $signData['outTradeNo'],
            'attach'     => $signData['attach'],
            'signData'   => $signDataJson,
            'paySig'     => $paySig,
            'signature'  => $userSignature,

            'orderid'    => $orderid,
	        'ordernum'   => $data['ordernum'],
	        'ordertype'  => 'virtual',
        ];
    }
    //查询用户微信小程序虚拟支付-代币数量
    public static function queryVirtualBalance($aid,$member,$appinfo=[]){
        if(!$appinfo) $appinfo = \app\common\System::appinfo($aid,'wx');
        if(!$appinfo) return ['status'=>0,'msg'=>'未开启该支付方式'];
        if(!$member) return ['status'=>0,'msg'=>t('会员').'信息有误'];
        $access_token = \app\common\Wechat::access_token($aid,'wx');
        if(!$access_token) return ['status'=>0,'msg'=>'access_token获取失败'];

        $signData = [];
        $signData['openid']  = $member['wxopenid'];
        $signData['env']     = 0;// 支付环境 0-正式环境（默认） 1-沙箱环境
        $signData['user_ip'] = request()->ip(); 
        $signDataJson = json_encode($signData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // 支付签名
        $paySig = self::b2b_pay_sig('/xpay/query_user_balance', $signDataJson , $appinfo['virtual_appkey']);
        // 用户态签名，需要拿到小程序登录的session_key，通过微信codeSession接口获取
        $userSignature = self::b2b_signature($signDataJson, $member['session_key']);
        $response = request_post('https://api.weixin.qq.com/xpay/query_user_balance?access_token='.$access_token.'&signature='.$userSignature.'&pay_sig='.$paySig, $signDataJson);
        $response = json_decode($response,true);
        if($response['errcode'] == 0){
            return ['status'=>1,'balance'=>$response['balance']];
        }else{
            $msg = $response['errmsg'] && !empty($response['errmsg'])?$response['errmsg']:\app\common\Wechat::geterror($response);
            return ['status'=>0,'msg'=>$msg];
        }
    }
    //扣除用户微信小程序虚拟币
    public static function currencyVirtualBalance($aid,$member,$appinfo=[],
    	$params=[
    		'amount'=>0,'payitem'=>[],'remark'=>'',
    		'orderid'=>'','ordernum'=>'','ordertype'=>'',
    		'osname'=>'','paynum'=>'','payorderid'=>0
    	]
    ){
        if(!$appinfo) $appinfo = \app\common\System::appinfo($aid,'wx');
        if(!$appinfo) return ['status'=>0,'msg'=>'未开启该支付方式'];
        if(!$member) return ['status'=>0,'msg'=>t('会员').'信息有误'];
        $access_token = \app\common\Wechat::access_token($aid,'wx');
        if(!$access_token) return ['status'=>0,'msg'=>'access_token获取失败'];

        $amount = $params['amount']??0;
        if(!$amount || $amount<0)  return ['status'=>0,'msg'=>$appinfo['virtual_name'].'数量必须大于0'];
        $order_id = $params['order_id']??'';
        $payitem  = $params['payitem']??[];
        $remark   = $params['remark']??'';

        $signData = [];
        $signData['openid']  = $member['wxopenid'];
        $signData['env']     = 0;// 支付环境 0-正式环境（默认） 1-沙箱环境
        $signData['user_ip'] = request()->ip(); 
        $signData['amount']  = $amount;//支付的代币数量
        $signData['order_id'] = date('ymdHis').rand(100000,999999);//订单号
        if($payitem) $signData['payitem'] = $payitem;//物品信息。记录到账户流水中。如:[{"productid":"物品id", "unit_price": 单价, "quantity": 数量}]
        if($remark) $signData['remark'] = $remark;//备注
        $signDataJson = json_encode($signData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // 支付签名
        $paySig = self::b2b_pay_sig('/xpay/currency_pay', $signDataJson , $appinfo['virtual_appkey']);
        // 用户态签名，需要拿到小程序登录的session_key，通过微信codeSession接口获取
        $userSignature = self::b2b_signature($signDataJson, $member['session_key']);
        $response = request_post('https://api.weixin.qq.com/xpay/currency_pay?access_token='.$access_token.'&signature='.$userSignature.'&pay_sig='.$paySig, $signDataJson);
        $response = json_decode($response,true);
        if($response['errcode'] == 0){
        	//关联订单支付
        	$orderid  = $params['orderid']??'';
        	$ordernum = $params['ordernum']??'';
        	$ordertype= $params['ordertype']??'';
        	if($orderid && $ordertype){
        		$updata = [];
        		$updata['virtual_osname'] = $params['osname']??'';
        		if(isset($params['totalprice'])){
        			$updata['totalprice'] = $params['totalprice'];
        		}
        		//走关联订单完成流程
        		$payorderid = $params['payorderid']??0;
        		$paynum = $params['paynum']??'';
        		if($payorderid){
        			\app\model\Payorder::payorder($payorderid,'微信小程序虚拟支付',6,$paynum);
        			if($updata) Db::name($ordertype.'_order')->where('id',$orderid)->update($updata);
        		}else{
        			$updata['status']   = 1;
		        	$updata['paytime']  = time();
		        	$updata['paytype']  = '微信小程序虚拟支付';
		        	$updata['paytypeid']= 6;
		        	if($paynum) $updata['paynum'] = $paynum;
		        	$updata['platform']= 'wx';
        			if($updata) Db::name($ordertype.'_order')->where('id',$orderid)->update($updata);
        		}
        	}
            return ['status'=>1,'msg'=>'支付成功'];
        }else{
        	$msg = $response['errmsg'] && !empty($response['errmsg'])?$response['errmsg']:\app\common\Wechat::geterror($response);
            return ['status'=>0,'msg'=>$msg];
        }
    }
    //查询微信小程序虚拟支付-订单信息
    public static function queryVirtualOrder($aid,$member,$order_id='',$wx_order_id='',$appinfo=[]){
        if(!$appinfo) $appinfo = \app\common\System::appinfo($aid,'wx');
        if(!$appinfo) return ['status'=>0,'msg'=>'未开启该支付方式'];
        if(!$member) return ['status'=>0,'msg'=>t('会员').'信息有误'];
        $access_token = \app\common\Wechat::access_token($aid,'wx');
        if(!$access_token) return ['status'=>0,'msg'=>'access_token获取失败'];

        $signData = [];
        $signData['openid']  = $member['wxopenid'];
        $signData['env']     = 0;// 支付环境 0-正式环境（默认） 1-沙箱环境
        if($order_id) $signData['order_id'] = $order_id;//创建的订单号
        if($wx_order_id) $signData['wx_order_id'] = $wx_order_id;//微信内部单号(与order_id二选一)
        $signDataJson = json_encode($signData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // 支付签名
        $paySig = self::b2b_pay_sig('/xpay/query_order', $signDataJson , $appinfo['virtual_appkey']);
        $response = request_post('https://api.weixin.qq.com/xpay/query_order?access_token='.$access_token.'&pay_sig='.$paySig, $signDataJson);
        $response = json_decode($response,true);
        if($response['errcode'] == 0){
            return ['status'=>1,'order'=>$response['order']];
        }else{
            $msg = $response['errmsg'] && !empty($response['errmsg'])?$response['errmsg']:\app\common\Wechat::geterror($response);
            return ['status'=>0,'msg'=>$msg];
        }
    }
    //微信小程序虚拟支付-代币支付退款
    public static function cancelVirtualPay($aid,$member,$orderid=0,$amount = 0,$pay_order_id='',$refund_reason='',$appinfo=[]){
        if(!$appinfo) $appinfo = \app\common\System::appinfo($aid,'wx');
        if(!$appinfo) return ['status'=>0,'msg'=>'未开启该支付方式'];
        if(!$member) return ['status'=>0,'msg'=>t('会员').'信息有误'];
        $access_token = \app\common\Wechat::access_token($aid,'wx');
        if(!$access_token) return ['status'=>0,'msg'=>'access_token获取失败'];

        if(!$amount || $amount<0)  return ['status'=>0,'msg'=>$appinfo['virtual_name'].'数量必须大于0'];

        $signData = [];
        $signData['openid']  = $member['wxopenid'];
        $signData['env']     = 0;// 支付环境 0-正式环境（默认） 1-沙箱环境
        $signData['pay_order_id'] = $pay_order_id;//代币支付(调用currency_pay接口时)时传的order_id
        $signData['order_id'] = 'R'.date('YmdHis').rand(1000,9999);//本次退款单的单号
        $signData['amount'] = $amount;//退款金额
        $signDataJson = json_encode($signData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // 支付签名
        $paySig = self::b2b_pay_sig('/xpay/cancel_currency_pay', $signDataJson , $appinfo['virtual_appkey']);
        // 用户态签名，需要拿到小程序登录的session_key，通过微信codeSession接口获取
        $userSignature = self::b2b_signature($signDataJson, $member['session_key']);
        $response = request_post('https://api.weixin.qq.com/xpay/query_order?access_token='.$access_token.'&signature='.$userSignature.'&pay_sig='.$paySig, $signDataJson);
        $response = json_decode($response,true);
        if($response['errcode'] == 0){
        	$order = Db::name('virtual_order')->where('id',$orderid)->find();
        	if($order){
        		Db::name('virtual_order')->where('id',$orderid)->update(['status'=>4,'closetime'=>time(),'refund_ordernum'=>$signData['order_id'],'refund_status'=>2,'refund_time'=>time(),'refund_money'=>$amount,'refund_reason'=>$refund_reason]);
        		//标记关联订单已退款 如kecheng_order表
        		$updata = [];
        		$updata['status'] = 4;
        		if($order['from_ordertype'] == 'kecheng'){
        			$updata['closetime'] = time();
        		}
        		Db::name($order['from_ordertype'].'_order')->where('id',$order['from_ordertid'])->update($updata);
        	}
            return ['status'=>1,'msg'=>'退款成功'];
        }else{
            $msg = $response['errmsg'] && !empty($response['errmsg'])?$response['errmsg']:\app\common\Wechat::geterror($response);
            return ['status'=>0,'msg'=>$msg];
        }
    }

    //微信小程序虚拟支付
    public static function virtual_pay($aid,$outTradeNo,$ordertype,$params=[],$order=[],$orderOrigin=[],$member=[],$query_order=[]){
    	//虚拟支付订单
        if(!$order) $order = Db::name('virtual_order')->where('ordernum',$outTradeNo)->where('from_ordertype',$ordertype)->where('aid',$aid)->find();
        if(!$order){
        	return ['status'=>0,'msg'=>'订单不存在'];
        } 

        $wxpay_order_id = $params['wxpay_order_id']??'';
        $osname = $params['osname']??'';
        $updata = [];
        $updata['status']   = 1;
        $updata['paytime']  = time();
        $updata['paytype']  = '微信小程序虚拟支付';
        $updata['paytypeid']= 6;
        if($wxpay_order_id) $updata['paynum'] = $wxpay_order_id;
        if($osname) $updata['osname'] = $osname;
        if($params && isset($params['paid_fee'])){
        	$updata['paid_fee']= $params['paid_fee'];
        	$totalprice = $params['paid_fee']/100;
        	$updata['totalprice']= round($totalprice,2);
        }
        $up = Db::name('virtual_order')->where('id',$order['id'])->where('status',0)->update($updata);
        if(!$up){
        	\think\facade\Log::write('virtual_pay:'.$aid.'_'.$outTradeNo.'_'.$ordertype.'_'.json_encode($params));
        	return ['status'=>1,'msg'=>'支付成功'];
        } 

        //查询关联订单信息
        if(!$orderOrigin) $orderOrigin = Db::name($order['from_ordertype'].'_order')->where('id',$order['from_orderid'])->find();
        if(!$orderOrigin) return ['status'=>0,'msg'=>'订单不存在'];
        if($orderOrigin['status'] == 1) return ['status'=>1,'msg'=>'支付成功'];
        if($orderOrigin['status'] != 0) return ['status'=>1,'msg'=>'支付失败'];
        //查询关联订单payorderid
        $payorderid = $params['payorderid']??0;
        if(!$payorderid){
        	$payorderOrigin = Db::name('payorder')->where('orderid',$orderOrigin['id'])->where('type',$order['from_ordertype'])->find();
        	$payorderid = $payorderOrigin['id'];
        } 
        if(!$payorderid) return ['status'=>0,'msg'=>'订单不存在'];
        $payorderid = $payorderOrigin['id'];

        //会员信息
        if(!$member) $member = Db::name('member')->where('id',$orderOrigin['mid'])->find();
        if(!$osname) $osname = $order['osname'];
        //扣除代币
        $params2 = [
            'orderid'=>$orderOrigin['id'],'ordernum'=>$orderOrigin['ordernum'],'ordertype'=>$order['from_ordertype'],
            'amount'=>$orderOrigin['virtual_totalprice'],'paynum'=>$wxpay_order_id,'osname'=>$osname,'payorderid'=>$payorderid
        ];
        if($params && isset($params['paid_fee'])){
        	$params2['totalprice']= round($totalprice,2);
        }
        $res = self::currencyVirtualBalance($orderOrigin['aid'],$member,[],$params2);
        return $res;
    }
}