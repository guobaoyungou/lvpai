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
class Coupon
{
    /**
     * 发送优惠券
     * @param $aid
     * @param $mid
     * @param $cpid
     * @param $checktj 是否检测领取条件
     * @param $setyxq
     * @param $is_scan 餐饮优惠券 二维码优惠券
     * @param $params 数组，可自定义参数
     * @return array
     * @throws \Endroid\QrCode\Exception\InvalidPathException
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
	public static function send($aid,$mid,$cpid,$checktj=false,$setyxq=0,$is_scan=0,$params=[]){
		
		//先开事务再取行锁，锁持有到 commit/rollback，保证库存校验与扣减之间不被并发穿透（防超发）
		Db::startTrans();
		$coupon = db('coupon')->where('aid',$aid)->where('id',$cpid)->lock(true)->find();
		if(!$coupon){
			Db::rollback();
			return ['status'=>0,'msg'=>t('优惠券').'不存在'];
		}

        $checkstock = $params['checkstock']??true;//是否需要检查库存
        $decstock = 1;//减少数量
        //统一处理优惠券规则验证
        $rescheck = self::checkcouponrule($aid,$mid,$coupon,$checktj,$decstock,$checkstock);
        if(!$rescheck || $rescheck['status'] != 1){
            $msg = $rescheck && $rescheck['msg']?$rescheck['msg']:t('优惠券').'出错';
            Db::rollback();
            return ['status'=>0,'msg'=>$msg ];
        }

        //优惠券发放数据处理
        $datas = [];
        if($coupon['type'] == 20){
            if(getcustom('coupon_pack',$aid)){
                $res = self::dealpackcoupon($aid,$mid,$coupon,$checktj,$setyxq,$is_scan,$checkstock);
                if(!$res || $res['status'] != 1){
                    $msg = $res && $res['msg']?$res['msg']:t('优惠券').'出错';
                    Db::rollback();
                    return ['status'=>0,'msg'=>$msg];
                }
                $datas = $res['datas'];
                $packCouponList = $res['packCouponList']??[];//2025-5-20新增加，之前未传此参数

                //增加券包记录
                $res2 = self::dealcoupondata($aid,$mid,$coupon);
                if(!$res2 || $res2['status'] != 1){
                    $msg = $res2 && $res2['msg']?$res2['msg']:t('优惠券').'出错';
                    Db::rollback();
                    return ['status'=>0,'msg'=>$msg];
                }
                $data2 = $res2['data'];
                $data2['packCouponList'] = json_encode($packCouponList);
                $packrid = Db::name('coupon_record')->insertGetId($data2);
                if(!$packrid){
                    Db::rollback();
                    return ['status'=>0,'msg'=>'发放券包失败'];
                }
                Db::name('coupon')->where('id',$coupon['id'])->where('aid',$aid)->update(['stock'=>Db::raw('stock-1'),'getnum'=>Db::raw('getnum+1')]);
            }
        }else{
            //统一处理优惠券规数据组合
            $res = self::dealcoupondata($aid,$mid,$coupon,$coupon['type'],false,$setyxq,$is_scan);
            if(!$res || $res['status'] != 1){
                $msg = $res && $res['msg']?$res['msg']:t('优惠券').'出错';
                $notice = [];
                $notice['aid']  = $aid;
                $notice['bid']  = $coupon['bid'];
                $notice['uid']  = 1;
                $notice['title']= t('优惠券').'ID'.$coupon['id'].'发放失败';
                $notice['content'] = $msg;
                $notice['createtime'] = time();
                Db::rollback();//先回滚事务，失败通知独立落库
                Db::name('admin_notice')->insert($notice);
                return ['status'=>0,'msg'=>$msg ];
            }
            $datas[] = $res['data'];
        }
        $crids = [];
        $sms_send = [];//发放优惠券通知
        if($coupon['bid']>0){
            $bname = Db::name('business')->where('aid', $aid)->where('id', $coupon['bid'])->value('name');
        }else{
            $bname = getAdminSet($aid, 'name');
        }
       
        foreach($datas as $data){
            if(getcustom('coupon_pack',$aid)){
                if($coupon['type'] == 20) $data['packrid'] = $packrid;
            }
            $crid = db('coupon_record')->insertGetId($data);
            $crids[] = $crid;
            $updata = [];
            if(getcustom('coupon_pack',$aid)){
                if($data['num'] && $data['num']>0) $decstock = $data['num'];
            }
            $updata['stock'] = Db::raw('stock-'.$decstock);
            $updata['getnum']= Db::raw('getnum+'.$decstock);
            Db::name('coupon')->where('id',$data['couponid'])->where('aid',$aid)->update($updata);
            $sms_send[] = ['coupon_name' => $coupon['name'],'expiration_time' => date('Y-m-d H:i:s',$data['endtime']),'bname' => $bname];
        }
        if($sms_send){
            $tel = Db::name('member')->where('aid',$aid)->where('id',$mid)->value('tel');
            foreach($sms_send as $smsdata){
               \app\common\Sms::send($aid,$tel,'tmpl_send_coupon',$smsdata);
            }
        }
		Db::commit();
		Wechat::updatemembercard($aid,$mid);
		return ['status'=>1,'msg'=>'发送成功','coupon_record_id'=>$crid,'coupon_record_ids'=>$crids,'coupon'=>$coupon];
	}

    //统一处理优惠券规则验证
    public static function checkcouponrule($aid,$mid,$coupon,$checktj,$decstock=1,$checkstock=true){
        if($checkstock){
            if($coupon['stock']<=0 || $coupon['stock']<$decstock){
                return ['status'=>0,'msg'=>$coupon['name'].'库存不足'];
            }
        }
        if($checktj){
            $gettj = explode(',',$coupon['gettj']);
            $member = Db::name('member')->where('id',$mid)->find();
            if(!in_array('-1',$gettj) && !in_array($member['levelid'],$gettj)){ //不是所有人
                if(in_array('0',$gettj)){ //关注用户才能领
                    if($member['subscribe']!=1){
                        $appinfo = \app\common\System::appinfo($aid,'mp');
                        return ['status'=>0,'msg'=>'请先关注'.$appinfo['nickname'].'公众号'];
                    }
                }else{
                    if(count($gettj)==1){
                        $levelname = Db::name('member_level')->where('id',$gettj[0])->value('name');
                        return ['status'=>0,'msg'=>'只有'.$levelname.'才能领取'];
                    }
                    return ['status'=>0,'msg'=>'您没有领取权限'];
                }
            }
        }
        return ['status'=>1,'msg'=>''];
    }

    //统一处理优惠券数据组合
    //$type 处理类型:如优惠券类型 券包:20, 默认为-1 无特殊处理
    public static function dealcoupondata($aid,$mid,$coupon,$type=-1,$checktj=false,$setyxq=0,$is_scan=0){
        $data = [];

        if(getcustom('coupon_pack',$aid)){
            if($coupon['type'] == 20){
                $data['mylistshow'] = $coupon['mylistshow'];
                $data['status'] = 1;
                $data['usetime']= time();
            }
        }

        $data['aid'] = $aid;
        $data['bid'] = $coupon['bid'];
        $data['mid'] = $mid;
        $data['couponid'] = $coupon['id'];
        $data['couponname'] = $coupon['name'];
        $data['money'] = $coupon['money'];
        $data['discount'] = $coupon['discount'];
        $data['minprice'] = $coupon['minprice'];
        if($coupon['type'] == 10){
            //折扣券，最大抵扣金额 增加时间2026.5.30
            $coupon['maxprice'] = $coupon['maxprice']??0;
            if($coupon['maxprice']) $data['maxprice'] = $coupon['maxprice'];
        }
        if($setyxq){
            //领取后x天有效
            $data['starttime'] = time();
            $data['endtime'] = $data['starttime'] + 86400 * $setyxq;
        }else{
            if($coupon['type'] == 20){
                $data['starttime']= time();
                $data['endtime']  = time();
            }else{
                if($coupon['yxqtype'] == 1){
                    //固定有效期
                    $yxqtime = explode(' ~ ',$coupon['yxqtime']);
                    $data['starttime'] = strtotime($yxqtime[0]);
                    $data['endtime'] = strtotime($yxqtime[1]);
                }elseif($coupon['yxqtype'] == 2){
                    //领取后x天有效
                    $data['starttime'] = time();
                    $data['endtime'] = $data['starttime'] + 86400 * $coupon['yxqdate'];
                }elseif($coupon['yxqtype'] == 3){
                    //次日起计算有效期
                    $data['starttime'] = strtotime(date('Y-m-d')) + 86400;
                    $data['endtime'] = $data['starttime'] + 86400 * $coupon['yxqdate'] - 1;
                }elseif($coupon['yxqtype'] == 4){
                    //领取后N天
                    if(getcustom('coupon_get_assert_time',$aid)){
                        $starttime =time()+ $coupon['yxqdate4_assert']*86400; 
                        $endtime =$starttime+ $coupon['yxqdate4_expire']*86400;
                        $data['starttime'] =   $starttime;
                        $data['endtime']  =   $endtime;
                    }
                }
            }
        }
        if($coupon['type'] != 20 && $data['endtime'] <= time()){
            //失败分支只返回失败，不在此提交/回滚事务，事务走向由调用方决定（避免重复回滚把事务计数打成负数）
            return ['status'=>0,'msg'=>'优惠券已过期'];
        }

        $data['type'] = $coupon['type'];
        $data['limit_count'] = $coupon['limit_count'];
        $data['limit_perday'] = $coupon['limit_perday'];
        $data['createtime'] = time();
        $data['code'] = random(16);
        $is_hexiaoqr = 1;
        if(getcustom('shop_product_fenqi_pay',$aid)){
            $is_hexiaoqr = 0;
        }
        if($is_hexiaoqr == 1){
            $data['hexiaoqr'] = createqrcode(m_url('admin/hexiao/hexiao?type=coupon&co='.$data['code'], $aid),'',$aid);
        }
        if(getcustom('mendian_upgrade',$aid)){
            $admin = Db::name('admin')->where('id',$aid)->field('mendian_upgrade_status')->find();
            if($admin['mendian_upgrade_status']==1){
                $data['hexiaoqr'] = createqrcode(m_url('pagesA/mendiancenter/hexiao?type=coupon&co='.$data['code']),'',$aid);
            }
        }
    
        if(getcustom('restaurant_scan_qrcode_coupon',$aid)){
            if($is_scan ==1){
                $data['is_scan'] = $is_scan;
                $data['hexiaoqr'] = createqrcode('co='.$data['code'].'&isscan=1','',$aid);
            }
        }
        if(getcustom('business_canuseplatcoupon',$aid)){
            $data['canused_bids'] = $coupon['canused_bids'];
            $data['canused_bcids'] = $coupon['canused_bcids'];
        }
        if(getcustom('business_level',$aid)){
            //多商户等级：快照指定等级范围，使用/核销时按当前商户等级复核
            $data['canused_levelids'] = isset($coupon['canused_levelids']) ? $coupon['canused_levelids'] : '';
        }
        if(getcustom('coupon_xianxia_buy',$aid)){
            $data['is_xianxia_buy'] = $coupon['is_xianxia_buy'];
        }
        if(getcustom('coupon_useplatform',$aid)){
            $data['platform'] = $coupon['platform'];
        }
        return ['status'=>1,'data'=>$data];
    }

    public static function dealpackcoupon($aid,$mid,$coupon,$checktj=false,$setyxq=0,$is_scan=0,$checkstock=true){
        if(getcustom('coupon_pack',$aid)){
            //处理券包里添加的优惠券id
            $pack_coupon_ids = !empty($coupon['pack_coupon_ids'])?explode(',',$coupon['pack_coupon_ids']):[];
            if(!$pack_coupon_ids) return ['status'=>0,'msg'=>'券包没有绑定优惠券'];
            //处理优惠券数量发放
            $packnumdatas = !empty($coupon['pack_coupon_ids_numdata'])?json_decode($coupon['pack_coupon_ids_numdata'],true):[];
            $packCouponList = [];//发放优惠券列表
            foreach($pack_coupon_ids as $packcouponid){
                $packCoupon = Db::name('coupon')->where('id',$packcouponid)->where('aid',$aid)->find();
                //券包不支持发放券包类型优惠券
                if(!$packCoupon || $packCoupon['type'] == 20) continue;

                //若有优惠券数量数据，则按数量数据发放，没有则默认为发放数量为1
                if($packnumdatas){
                    $packCoupon['packnum'] = 0;
                    foreach($packnumdatas as $numcouponid=>$packnum){
                        if($packcouponid == $numcouponid){
                            $packCoupon['packnum'] = $packnum;
                            break;
                        }
                    }
                }else{
                    $packCoupon['packnum'] = 1;
                }
                if($packCoupon['packnum']>=1){
                    $packCouponList[] = $packCoupon;
                }
            }
            if(!$packCouponList) return ['status'=>0,'msg'=>'券包没有可以用的'.t('优惠券')];

            $datas = [];
            foreach($packCouponList as $packCoupon){
                //来自券包添加
                if($coupon['type'] == 20){
                    if($packCoupon['type'] ==20){
                        return ['status'=>0,'msg'=>'券包不支持添加券包类型'];
                    }
                    //统一处理优惠券规则验证
                    $res = self::checkcouponrule($aid,$mid,$packCoupon,$checktj,$packCoupon['packnum'],$checkstock);
                    if(!$res || $res['status'] != 1){
                        $msg = $res && $res['msg']?$res['msg']:t('优惠券').'出错';
                        return ['status'=>0,'msg'=>$msg ];
                    }
                }
                for($i= 0;$i<$packCoupon['packnum'];$i++){
                    //统一处理优惠券数据组合
                    $res = self::dealcoupondata($aid,$mid,$packCoupon,$coupon['type'],$checktj,$setyxq,$is_scan);
                    if($res && $res['status'] == 1){
                        $datas[] = $res['data'];
                    }else{
                        $msg = $res && $res['msg']?$res['msg']:t('优惠券').'出错';

                        $notice = [];
                        $notice['aid']  = $aid;
                        $notice['bid']  = $coupon['bid'];
                        $notice['uid']  = 1;
                        $notice['title']= '券包ID'.$coupon['id'].'出错';
                        $notice['content'] = t('优惠券').':ID '.$packCoupon['id'].' '.$packCoupon['name'].$msg;
                        $notice['createtime'] = time();
                        Db::name('admin_notice')->insert($notice);
                        return ['status'=>0,'msg'=>$packCoupon['name'].$msg];
                    }
                }
            }
            if(!$datas) return ['status'=>0,'msg'=>'发放券包失败，券包内无符合条件发放的'.t('优惠券')];

            return ['status'=>1,'datas'=>$datas,'packCouponList'=>$packCouponList];
        }
    }

	//支付后送券
	public static function getpaygive($aid,$mid,$type,$money,$orderids=null){
		if(!$money) $money = 0;
		$time = time();
		$whereOr = [];
		$where = [];
		$where[] = ['aid','=',$aid];
		if($type == 'shop' && $orderids){
			if(!is_array($orderids)){
				$orderids = [$orderids];
			}
			$proids = db('shop_order_goods')->where('orderid','in',$orderids)->column('proid');
			foreach($proids as $proid){
				$whereOr[] = "find_in_set('{$proid}',buyproids)";
			}
		}
		$whereOr = implode(' or ',$whereOr);
		if($whereOr){
			$whereOr = "(buyprogive=1 and ({$whereOr}))";
		}else{
			$whereOr = '(1=0)';
		}
        if($type == 'yuyue' && $orderids){
			if(!is_array($orderids)){
				$orderids = [$orderids];
			}
			$yuyueproids = db('yuyue_order')->where('id','in',$orderids)->column('proid');
			$whereOr2 = [];
			if($yuyueproids){
				foreach($yuyueproids as $yuyueproid){
					$whereOr2[] = "find_in_set('{$yuyueproid}',buyyuyueproids)";
				}
			}
			if($whereOr2){
				$whereOr .= ' or (buyyuyueprogive=1 and ('.implode(' or ',$whereOr2).'))';
			}
		}
    	$couponlist = db('coupon')->where($where)->where("unix_timestamp(starttime)<={$time} and unix_timestamp(endtime)>={$time} and stock>0")->where("(paygive=1 and paygive_minprice<={$money} and paygive_maxprice>={$money} and find_in_set('{$type}',paygive_scene)) or $whereOr")->order('sort desc,id desc')->select()->toArray();
		//var_dump(Db::getlastsql());
        //coupon_buy_give_nolimit 优惠券购买和赠送不受每人可领取数限制 夏总需求，不适用其他客户 黄玉园
        if(getcustom('coupon_buy_give_nolimit',$aid)){
            //单独设置购买赠送数量限制
            foreach($couponlist as $k=>$coupon){
                if($coupon['paygive_perlimit'] > 0){
                    $havegetnum = db('coupon_record')
                        ->where('aid',$aid)
                        ->where('mid',$mid)
                        ->where('couponid',$coupon['id'])
                        ->where('get_way',0)
                        ->count();
                    if($havegetnum >= $coupon['paygive_perlimit']) unset($couponlist[$k]);
                }
            }
        }else{
            foreach($couponlist as $k=>$coupon){
                if($coupon['perlimit'] > 0){
                    $havegetnum = db('coupon_record')->where('aid',$aid)->where('mid',$mid)->where('couponid',$coupon['id'])->count();
                    if($havegetnum >= $coupon['perlimit']) unset($couponlist[$k]);
                }
            }
        }

		if(!$couponlist) return false;
		
		foreach($couponlist as $k=>$coupon){
			$thisnum = 0;
			if($coupon['paygive']==1 && $coupon['paygive_minprice'] <= $money && $coupon['paygive_maxprice'] >= $money && in_array($type,explode(',',$coupon['paygive_scene']))){
				$thisnum++;
			}
			if($type == 'shop' && $orderids && $coupon['buyprogive'] == 1){
				$coupon['buyproids'] = explode(',',$coupon['buyproids']);
				$coupon['buypro_give_num'] = explode(',',$coupon['buypro_give_num']);
				foreach($coupon['buyproids'] as $k2 => $proid) {
					if(in_array($proid, $proids) && $coupon['buypro_give_num'][$k2] > 0) {
                        //give_num_type 赠送数量类型,0按设置数量,1按设置数量*购买数量
                        $couponGiveNum = $coupon['buypro_give_num'][$k2];
                        if($coupon['give_num_type'] == 1){
                            $buynum = db('shop_order_goods')->where('orderid','in',$orderids)->sum('num');
                            $couponGiveNum = $couponGiveNum * $buynum;
                        }
						$thisnum += $couponGiveNum;
					}
				}
			}

            if($type == 'yuyue' && $orderids && $coupon['buyyuyueprogive'] == 1){
                $coupon['buyyuyueproids'] = explode(',',$coupon['buyyuyueproids']);
                $coupon['buyyuyuepro_give_num'] = explode(',',$coupon['buyyuyuepro_give_num']);
                foreach($coupon['buyyuyueproids'] as $k2 => $yuyueproid) {
                    if(in_array($yuyueproid, $yuyueproids) && $coupon['buyyuyuepro_give_num'][$k2] > 0) {
                        //give_num_type 赠送数量类型,0按设置数量,1按设置数量*购买数量
                        $couponGiveNum = $coupon['buyyuyuepro_give_num'][$k2];
                        if($coupon['give_num_type'] == 1){
                            $buynum = db('yuyue_order')->where('id','in',$orderids)->sum('num');
                            $couponGiveNum = $couponGiveNum * $buynum;
                        }
                        $thisnum += $couponGiveNum;
                    }
                }
            }
            $couponlist[$k]['givenum'] = $thisnum;
            if($coupon['bid']>0){
                $bname = Db::name('business')->where('aid',$aid)->where('id',$coupon['bid'])->value('name');
                $couponlist[$k]['bname'] = $bname??'';
            }else{
                $couponlist[$k]['bname'] = '平台';
            }
            $couponlist[$k]['type_txt'] = self::getCouponTypeTxt($coupon['type']);
		}

		return $couponlist;
	}

    public static function getCouponTypeTxt($type=''){
        $couponTypes = [
            '1'=>'代金券',
            '2'=>'礼品券',
            '3'=>'计次券',
            '4'=>'运费抵扣券',
            '5'=>'餐饮券',
            '10'=>'折扣券',
            '20'=>'券包',
            '11'=>'兑换券',
		    '6'=>'酒店券',
        ];
        if($type && isset($couponTypes[$type])){
            return $couponTypes[$type];
        }
        return $type;
    }

    //使用优惠券

    /**
     * @param $aid
     * @param $coupon_record_id
     * @param $usecoupon_type 1付款后，2确认收货,hexiao
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function useCoupon($aid,$coupon_record_id,$usecoupon_type=1){
        if(getcustom('usecoupon_give_score') || getcustom('usecoupon_give_coupon') || getcustom('usecoupon_give_money')){

            //该优惠券是不是赠送的
            $crecord = Db::name('coupon_record')->where('id',$coupon_record_id)->find();
            if($crecord['from_mid']){
                //是不是满足条件
                $coupon = Db::name('coupon')->where('id',$crecord['couponid'])->find();
                if($coupon && ($coupon['usecoupon_give_type']==$usecoupon_type || $usecoupon_type=='hexiao')){
                    }
            }
        }
    }

    /**
     * 核销优惠券记录（券包时累加已用次数，用完为止）
     * @param $aid
     * @param $mid 持券会员id
     * @param $couponrid 优惠券领取记录id
     */
    public static function useCouponRecord($aid,$mid,$couponrid){
        if(!$couponrid) return;
        $couponrecord = Db::name('coupon_record')->where('id',$couponrid)->where('mid',$mid)->where('aid',$aid)->find();
        $update = ['status'=>1,'usetime'=>time()];
        Db::name('coupon_record')->where('id',$couponrid)->update($update);
    }

    public static function auto_expire_notice(){
        
        //优惠券过期提醒，触发条件：开启通知+设置提醒天数+设置提醒模版+优惠券未使用+优惠券未过期+有效期小于8天（小于可设置提醒的最大天数）+（有效期<阈值）https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwJ0AS0ojaT76ThAqOcT?scode=AHMAHgcfAA0c85SvNlAT4AYwbFACw
        $time = time();
        $list = Db::name('coupon_set')->where('bid',0)->where('expire_status',1)->where('expire_rules','<>','')->select()->toArray();
        foreach ($list as $item){
                $record = Db::name('coupon_record')->where('aid',$item['aid'])->where('status',0)
                    ->where('endtime','>=',$time)->where('endtime < 86400*8 +'.$time)->select()->toArray();
                if($record){
                    foreach ($record as $v){
                        $rules = explode(',',$item['expire_rules']);
                        sort($rules);
                        if($v['endtime']){
                            foreach ($rules as $rule){
                                if(($rule+1)*86400 > $v['endtime']-$time){
                                    //发送模板消息
                                    $tmpl = Db::name('mp_tmplset')->where('aid',$item['aid'])->find();
                                    $tmpl_new = Db::name('mp_tmplset_new')->where('aid',$item['aid'])->find();
                                    if($tmpl['tmpl_coupon_expire'] ||$tmpl_new['tmpl_coupon_expire']) {
                                        self::send_expire_tmpl($v['aid'], $v['mid'], $v['couponname'], $v['endtime'], $v['id']);
                                    }
                                    $wxtmpl_coupon_expire = Db::name('wx_tmplset')->where('aid',$item['aid'])->value('tmpl_coupon_expire');
                                    if($wxtmpl_coupon_expire){
                                        $coupon_type = Db::name('coupon')->where('aid',$v['aid'])->where('id',$v['couponid'])->value('type');
                                        $type_txt = \app\common\Coupon::getCouponTypeTxt($coupon_type);

                                        self::send_expire_wxtmpl($v['aid'], $v['mid'], $v['couponname'], $v['endtime'], $v['id'],$type_txt);
                                    }
                                    break;
                                }
                            }
                        }
                    }
                }

            
        }
    }

    public static  function send_expire_tmpl($aid,$mid,$couponname,$endtime,$recordId)
    {
        /*编号:OPENTM411793443
        标题:业务到期通知
        行业:IT科技 - 互联网|电子商务
        {{first.DATA}}
        业务类型：{{keyword1.DATA}}
        业务标识：{{keyword2.DATA}}
        到期时间：{{keyword3.DATA}}
        会员账号：{{keyword4.DATA}}
        {{remark.DATA}}*/
        //审核结果通知
        $tmplcontent = [];
        $tmplcontent['first'] = t('优惠券').'过期提醒';
        $tmplcontent['remark'] = '请点击查看详情~';
        $tmplcontent['keyword1'] = t('优惠券');
        $tmplcontent['keyword2'] = $couponname;
        $tmplcontent['keyword3'] = (string) date('Y-m-d H:i',$endtime);
        $tmplcontent['keyword4'] = "[nickname]";
        //新增类目模板
        $tmplcontentNew = [];
        $tmplcontentNew['thing3'] = t('优惠券').'过期提醒';
        $tmplcontentNew['thing15'] =$couponname;
        $tmplcontentNew['time8'] = (string) date('Y-m-d H:i',$endtime);
        \app\common\Wechat::sendtmpl($aid,$mid,'tmpl_coupon_expire',$tmplcontent,m_url('pagesExt/coupon/coupondetail?rid='.$recordId,$aid),$tmplcontentNew);
    }
    //发送订阅消息
    public static function send_expire_wxtmpl($aid,$mid,$couponname,$endtime,$recordId,$type_txt){
        $tmplcontent = [];
        $tmplcontent['thing1'] =$couponname;   //券名称
        $tmplcontent['time2'] =(string) date('Y-m-d H:i',$endtime); //到期时间
        $tmplcontent['thing9'] = $type_txt;     //券类型
        $tmplcontent['thing5'] =t('优惠券').'即将过期，请点击查看详情~' ;     //温馨提示

        $tmplcontentnew = [];
        $tmplcontentnew['thing1'] =$couponname;   //券名称
        $tmplcontentnew['time2'] =(string) date('Y-m-d H:i',$endtime); //到期时间
        $tmplcontentnew['thing9'] = $type_txt;     //券类型
        $tmplcontentnew['thing5'] =t('优惠券').'即将过期，请点击查看详情~' ;     //温馨提示
        $tourl = m_url('pagesExt/coupon/coupondetail?rid='.$recordId,$aid);
        \app\common\Wechat::sendwxtmpl($aid,$mid,'tmpl_coupon_expire',$tmplcontentnew,$tourl,$tmplcontent);

    }
    //获取优惠券 计次券的核销次数
    public static function getTimesCouponHxnum($aid,$couponrecord){
        $dayhxnum =  Db::name('hexiao_order')->where('aid',$aid)->where('orderid',$couponrecord['id'])->where('type','coupon')->where('createtime','between',[strtotime(date('Y-m-d 00:00:00')),strtotime(date('Y-m-d 23:59:59'))])->count();
        return  $dayhxnum??0;
    }
    //获取优惠券-计次券当月的核销次数
    public static function getCalendarMonthCouponHxnum($aid,$couponrecord){
        }
    //退还优惠券
    public static function refundCoupon($aid,$mid,$couponrid=0,$order=[]){
        $couponrecord = Db::name('coupon_record')->where('aid',$aid)->where('mid',$mid)->where('id',$couponrid)->find();
        if(!$couponrecord)return false;
        if($couponrecord['type'] ==3) {
            }else{
            $recordupdata = ['status'=>0,'usetime'=>''];
            if(getcustom('coupon_pack',$aid)){
                //张数
                if($couponrecord && $couponrecord['packrid'] && $couponrecord['num'] && $couponrecord['num']>0){
                    $usenum = $couponrecord['usenum']-1;
                    if($usenum<$couponrecord['num']){
                        $recordupdata = ['status'=>0,'usenum'=>$usenum,'usetime'=>''];
                    }else{
                        $recordupdata = ['status'=>1];
                    }
                }
            }
            if($recordupdata['status'] == 0){
                Db::name('coupon_record')->where('id',$couponrid)->where('aid',$aid)->update($recordupdata);
            }
        }
    }

    //统一处理普通退还优惠券流程
    //$type 1 一个优惠券 2 多个优惠券
    public static function refundCoupon2($aid,$mid=0,$couponrid='',$order=[],$type=1,$bid=-1){
        $where = [];
        if($type == 1 ){
            if(empty($couponrid)) return;
            $where[] = ['id','=',$couponrid];
        }
        if($mid){
            $where[] = ['mid','=',$mid];
        }
        if($bid>=0){
            $where[] = ['bid','=',$bid];
        }
        if($type == 2){
            if(empty($couponrid)) return;
            $where[] = ['id','in',$couponrid];
        }
        $where[] = ['aid','=',$aid];
        $records = Db::name('coupon_record')->where($where)->select()->toArray();
        if($records){
            foreach($records as $record){
                $updata = ['status'=>0,'usetime'=>''];
                if(getcustom('coupon_pack',$aid)){
                    //张数
                    if($record && $record['packrid'] && $record['num'] && $record['num']>0){
                        $usenum = $record['usenum']-1;
                        if($usenum<$record['num']){
                            $updata = ['status'=>0,'usenum'=>$usenum,'usetime'=>''];
                        }else{
                            $updata = ['status'=>1];
                        }
                    }
                }
                if($updata['status'] == 0){
                    Db::name('coupon_record')->where('id',$record['id'])->update($updata);
                }
            }
        }
    }

    public static function couponDayuseLimit($aid,$couponRecord){
        }

    public static function getCouponSummary($aid, $couponIds) {
        if (empty($couponIds)) {
            return ['status' => 0, 'msg' => '优惠券ID不能为空'];
        }
        
        $idArr = array_unique(array_filter(array_map('trim', explode(',', $couponIds))));
        $idArr = array_filter($idArr, function($id) {
            return is_numeric($id) && intval($id) > 0;
        });
        
        if (empty($idArr)) {
            return ['status' => 0, 'msg' => '无效的优惠券ID'];
        }
        
        $coupons = Db::name('coupon')
            ->where('aid', $aid)
            ->where('id', 'in', $idArr)
            ->field('id, aid,type, money, discount, limit_count')
            ->select()
            ->toArray();
        
        if (empty($coupons)) {
            return ['status' => 0, 'msg' => '未找到有效的优惠券'];
        }
        
        $couponCount = count($coupons);
        
        if ($couponCount > 1) {
            return ['status' => 1, 'display' => $couponCount . '张', 'value' => $couponCount];
        }
        
        $coupon = $coupons[0];
        
        if ($coupon['type'] == 1) {
            return ['status' => 1, 'display' => $coupon['money'] . '元', 'value' => floatval($coupon['money'])];
        } elseif ($coupon['type'] == 2) {
            return ['status' => 1, 'display' => '礼品', 'value' => 0];
        } elseif ($coupon['type'] == 3) {
            return ['status' => 1, 'display' => $coupon['limit_count'] . '次', 'value' => intval($coupon['limit_count'])];
        } elseif ($coupon['type'] == 4) {
            return ['status' => 1, 'display' => $coupon['money'] . '元运费抵扣', 'value' => floatval($coupon['money'])];
        } elseif ($coupon['type'] == 10) {
            return ['status' => 1, 'display' => ($coupon['discount'] / 10) . '折', 'value' => floatval($coupon['discount'] / 10)];
        } else {
            return ['status' => 1, 'display' => '1张', 'value' => 1];
        }
    }

    /**
     * 多商户等级范围校验：券限定"指定等级多商户"时判断目标商户是否可用
     * @param int   $aid
     * @param array $coupon 券数据(含 canused_levelids)
     * @param int   $bid    商品所属商户id，0=平台自营商品，等级限定券不可用
     * @return bool
     */
    public static function canUseBusinessLevel($aid, $coupon, $bid){
        if(getcustom('business_level', $aid)){
            $levelids = isset($coupon['canused_levelids']) ? trim($coupon['canused_levelids']) : '';
            if(empty($levelids)){
                return true;
            }
            if(intval($bid) <= 0){
                //平台自营商品不属于任何商户等级：等级限定券仅限指定等级的多商户商品使用
                return false;
            }
            $levelid = Db::name('business')->where('aid', $aid)->where('id', intval($bid))->value('levelid');
            $levelidsArr = explode(',', $levelids);
            return in_array($levelid, $levelidsArr);
        }
        return true;
    }
}