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
use think\facade\Db;
class ApiCoupon extends ApiCommon
{
	//我的优惠券
	function mycoupon(){
		$this->checklogin();
		$pagenum = input('post.pagenum');
		if(!$pagenum) $pagenum = 1;
		$pernum = 10;
		$st = input('param.st') ? input('param.st') : 0;
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['mid','=',mid];

        if($st == 0){//未使用
            $where[] = ['status','=',0];
            $where[] = ['endtime','>=',time()];
        }elseif($st == 1){
            $where[] = ['status','=',1];
        }elseif($st == 2){
            $where[] = ['status','=',0];
            $where[] = ['endtime','<',time()];
        }

		if(input('?param.bid') && input('param.bid')!==''){
			$where[] = ['bid','=',input('param.bid')];
		}
        if(getcustom('coupon_pack')){
            $where[] = ['mylistshow','=',1];
        }

        if(getcustom('coupon_mycouponfold')){
            //折叠优惠券id
            $foldid = input('?param.foldid')?input('param.foldid/d'):0;
            if($foldid){
                //重置查询条件
                $where = [];
                $where[] = ['aid','=',aid];
                $where[] = ['mid','=',mid];
                $record = Db::name('coupon_record')->where('id',$foldid)->where('aid',aid)->find();
                if($record){
                    $where[] = ['couponid','=',$record['couponid']];
                    $where[] = ['money','=',$record['money']];
                    $where[] = ['minprice','=',$record['minprice']];
                    $where[] = ['from_mid','=',$record['from_mid']];
                    $where[] = ['discount','=',$record['discount']];
                    $where[] = ['limit_count','=',$record['limit_count']];
                    $where[] = ['status','=',$record['status']];
                }else{
                    $where[] = ['id','=',0];
                }
            }
        }
        $field = 'id,bid,type,limit_count,used_count,couponid,couponname,money,discount,minprice,maxprice,status,from_mid,starttime,endtime,usetime,createtime';
        if(getcustom('coupon_pack')){
            $field .= ',packrid,num,usenum';
        }
        if(getcustom('coupon_useplatform')){
            $field .= ',platform';
        }
		$datalist = Db::name('coupon_record')->field($field)->where($where);
        $order = 'id desc';
        if(getcustom('coupon_mycouponfold')){
            //折叠优惠券
            $fold = input('?param.fold')?input('param.fold/d'):0;
            if(!$foldid && $fold){
                $datalist = $datalist->group('couponid,money,minprice,from_mid,discount,limit_count');
                $order = 'endtime asc,id asc';
            }else{
                $order = 'endtime asc,id asc';
            }
        }else{
            if(getcustom('coupon_mycouponfold_new')){
                $datalist = $datalist->group('couponid');
                $order = 'endtime asc,id asc';
            }
        }
        $datalist = $datalist->order($order)->page($pagenum,$pernum)->select()->toArray();
		if(!$datalist) $datalist = [];

        if(getcustom('coupon_transfer')){
            $set = Db::name('coupon_set')->where('aid',aid)->where('bid',0)->find();
            $coupon_transfer = $set && $set['coupon_transfer']?$set['coupon_transfer']:0;//是开启直接转增
            $coupon_transfer_infinite = $set && $set['coupon_transfer_infinite']?$set['coupon_transfer_infinite']:0;//是否开启无限转赠
        }

        if(getcustom('coupon_mycouponfold_new')){
            foreach($datalist as &$v){
                $v['foldpid'] = 0;//折叠上级id
                $v['showstatus']= 0;//显示状态 0：隐藏 1：显示
                $where2 = [];
                $where2[] = ['couponid','=',$v['couponid']];
                //查询有效最早结束的优惠券
                $samecoupons = Db::name('coupon_record')->field($field)->where($where)->where($where2)->order('endtime asc,id asc')->select()->toArray();
                $v['samenum'] = count($samecoupons);
                $v['samecoupons'] = [];
                foreach($samecoupons as $scv){
                    if($scv['id'] != $v['id']){
                        $scv['foldpid']   = $v['id'];//折叠上级id
                        $scv['showstatus']= 0;//显示状态 0：隐藏 1：显示
                        $v['samecoupons'][] = $scv;
                    }
                }
                unset($scv);
            }
            unset($v);

            //折叠处理
            $newdatalist = [];
            foreach($datalist as $k=>$v){
                $samecoupons = $v['samecoupons']??[];
                $v['samecoupons'] = [];
                $newdatalist[] = $v;
                //添加到父元素后
                if($samecoupons){
                    foreach($samecoupons as $sv){
                        $newdatalist[] = $sv;
                    }
                    unset($sv);
                }
            }
            $datalist = $newdatalist;

        }

		foreach($datalist as &$v){
            if(getcustom('coupon_mycouponfold')){
                //统计折叠优惠券数量
                if(!$foldid && $fold){
                    $where2 = [];
                    $where2[] = ['couponid','=',$v['couponid']];
                    $where2[] = ['money','=',$v['money']];
                    $where2[] = ['minprice','=',$v['minprice']];
                    //$where2[] = ['endtime','=',$v['endtime']];
                    $where2[] = ['from_mid','=',$v['from_mid']];
                    $where2[] = ['discount','=',$v['discount']];
                    $where2[] = ['limit_count','=',$v['limit_count']];
                    //查询有效最早结束的优惠券
                    $coupon = Db::name('coupon_record')->field($field)->where($where)->where($where2)->order('endtime asc,id asc')->find();
                    if($coupon['id'] != $v['id']){
                        $v = $coupon;
                    }

                    //$v['allnum'] = 0+Db::name('coupon_record')->where('aid',aid)->where('mid',mid)->where($where2)->count('id');
                    $v['num'] = 0+Db::name('coupon_record')->where($where)->where($where2)->count('id');
                }
            }

            $v['type_txt'] = \app\common\Coupon::getCouponTypeTxt($v['type']);
			if($v['bid'] > 0){
				$binfo = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->find();
				$v['bname'] = $binfo['name'];
			}
            $coupon = Db::name('coupon')->where('id',$v['couponid'])->field('*')->find();
			//转赠优惠券不可二次转赠
            if($v['from_mid']){
                $v['isgive'] = 0;//不可二次转赠
                if(getcustom('coupon_transfer')){
                    //若开启开启直接转增，且开启无限转赠，则可二次转增
                    if($coupon_transfer && $coupon_transfer_infinite){
                        $v['isgive'] = $coupon['isgive'];
                        $v['from_mid'] = 0;
                    }
                }
            }else{
                $v['isgive'] = $coupon['isgive'];
            }
            $v['fwtype'] = $coupon['fwtype'];
            $v['fwscene'] = $coupon['fwscene'];
            if($v['endtime']<time()) $v['status'] = 2;

            $v['starttime'] = !empty($v['starttime'])?date("Y-m-d",$v['starttime']):'';
            $v['endtime']   = !empty($v['endtime'])?date("Y-m-d",$v['endtime']):'';
            $v['usetime']   = !empty($v['usetime'])?date("Y-m-d",$v['usetime']):'';
            $v['createtime']= !empty($v['createtime'])?date("Y-m-d",$v['createtime']):'';

            if(getcustom('coupon_give_qrcode')){
                if($coupon['give_qrcode'] == 1 && ($coupon['isgive'] == 1 || $coupon['isgive'] == 2)){
                    $v['give_qrcode_set'] = true;
                }
            }
            if(getcustom('coupon_useplatform')){
                $v['platformname'] = '';
                if($v['platform'] && !empty($v['platform']) && !in_array('all',$v['platform'])){
                    $platforms = explode(',',$v['platform']);
                    foreach($platforms as $platform){
                        if(!$v['platformname']){
                            $v['platformname'] = getplatformname($platform);
                        }else{
                            $v['platformname'] .= ' '.getplatformname($platform);
                        }
                    }
                }
            }
		}
        unset($v);

		$givecheckbox = false;
		if(getcustom('coupon_givecheckbox')){
			$givecheckbox = true;
		}

        //订阅消息
        $tmplids = [];
        $wx_tmplset = Db::name('wx_tmplset')->where('aid',aid)->find();
        if(!empty($wx_tmplset['tmpl_coupon_expire'])){
            $tmplids[] = $wx_tmplset['tmpl_coupon_expire'];
        }
        if(getcustom('coupon_cika_wxtmpl')){
            if(!empty($wx_tmplset['tmpl_couponhexiao'])){
                $tmplids[] = $wx_tmplset['tmpl_couponhexiao'];
            }
        }

        $rdata = [];
        $rdata['status'] = 1;
        $rdata['data']   = $datalist;
        $rdata['givecheckbox'] = $givecheckbox;
        $rdata['tmplids'] = $tmplids;
        if(getcustom('coupon_transfer')){
            if($coupon_transfer == 1){
                //判断是否有转增权限
                if(!$this->member){
                    $coupon_transfer = 0;
                }else{
                    //查询转赠使用权限
                    $coupon_transfer_gettj = $set['coupon_transfer_gettj']??'';
                    if(!$coupon_transfer_gettj){
                        $coupon_transfer = 0;
                    }else{
                        $coupon_transfer_gettjArr = explode(',',$coupon_transfer_gettj);
                        if(!in_array('-1',$coupon_transfer_gettjArr) && !in_array($this->member['levelid'],$coupon_transfer_gettjArr)) $coupon_transfer = 0;
                    }
                }
            }
            $rdata['coupon_transfer'] = $coupon_transfer;
        }

        $rdata2 = [];
        $is_direct_give = 0;
        if(getcustom('coupon_direct_give')){
            $is_direct_give = 1;
        }
        $rdata['is_direct_give'] =$is_direct_give;
        $rdata['rdata'] = $rdata2;
        return $this->json($rdata);
	}

	//优惠券列表
	function couponlist(){
		$pagenum = input('post.pagenum');
		if(!$pagenum) $pagenum = 1;
		$pernum = 20;
        $where2 = "find_in_set('-1',showtj)";
        if($this->member){
            $where2 .= " or find_in_set('".$this->member['levelid']."',showtj)";
            if($this->member['subscribe']==1){
                $where2 .= " or find_in_set('0',showtj)";
            }
        }
        //查看等级优惠券
        $levelid = input('?param.levelid')?input('param.levelid/d'):0;
        if($levelid && $levelid>0){
            $where2 .= " and find_in_set('".$levelid."',gettj)";
        }

		if(input('?param.bid') && input('param.bid')!==''){
			$bid = input('param.bid');
			$datalist= Db::name('coupon')->where("aid=".aid." and tolist=1 and ($where2) and starttime<='".date('Y-m-d H:i:s')."' and endtime>='".date('Y-m-d H:i:s')."'")->where('bid',$bid)->order('sort desc,id desc')->page($pagenum,$pernum)->select()->toArray();
		}else{
            $datalist= Db::name('coupon')->where("aid=".aid." and tolist=1 and ($where2) and starttime<='".date('Y-m-d H:i:s')."' and endtime>='".date('Y-m-d H:i:s')."'")->order('sort desc,id desc')->page($pagenum,$pernum)->select()->toArray();
        }
		if(!$datalist) $datalist = [];
		foreach($datalist as $k=>$v){
            $haveget = 0;
            if($this->member){
                $where_r = [];
                $where_r[] = ['aid','=',aid];
                $where_r[] = ['mid','=',mid];
                $where_r[] = ['couponid','=',$v['id']];
                if(getcustom('coupon_buy_give_nolimit')){
                    //排除购买赠送的数量
                    $where_r[] = ['get_way','=',1];
                }
                $haveget = Db::name('coupon_record')->where($where_r)->count();
            }
			$datalist[$k]['haveget'] = $haveget;
			$datalist[$k]['starttime'] = date('m-d H:i',strtotime($v['starttime']));
			$datalist[$k]['endtime'] = date('m-d H:i',strtotime($v['endtime']));
			$datalist[$k]['type_txt'] = \app\common\Coupon::getCouponTypeTxt($v['type']);
			if($v['yxqtype'] == 1){
				$yxqtime = explode(' ~ ',$v['yxqtime']);
				$datalist[$k]['yxqdate'] = date('Y-m-d',strtotime($yxqtime[1]));
			}elseif($v['yxqtype'] == 2){
                //领取后x天有效
				$datalist[$k]['yxqdate'] = date('Y-m-d',time() + 86400 * $v['yxqdate']);
			}elseif($v['yxqtype'] == 3){
                //次日起计算有效期
                $datalist[$k]['yxqdate'] = date('Y-m-d',strtotime(date('Y-m-d')) + 86400 * ($v['yxqdate'] + 1) - 1);
            }elseif($v['yxqtype'] == 4){
			    if(getcustom('coupon_get_assert_time')){
                    //领取后N天
                    $starttime =time()+ $v['yxqdate4_assert']*86400;
                    $endtime =$starttime+ $v['yxqdate4_expire']*86400;
                    $datalist[$k]['yxqdate'] =date('Y-m-d',$endtime);
                }
            }
			if($v['bid'] > 0){
				$binfo = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->find();
				$datalist[$k]['bname'] = $binfo['name'];
			}
            $use_tongzheng = 0;
            $datalist[$k]['use_tongzheng'] = $use_tongzheng;
            if(getcustom('yx_birthday_coupon')){
                //开启生日券，不到生日显示 不可领取，未设置生日，去设置生日 ,今年已领取，不可领取
                if($v['is_birthday_coupon']){
                    //每次刷新生日
                    $birthday = Db::name('member')->where('aid',aid)->where('id',mid)->value('birthday');
                    if(!$birthday ){
                        $datalist[$k]['birthday_coupon_status'] = 3 ;// 未设置生日，去设置生日
                    }else{
                        if($birthday != date('Y-m-d')){
                            $datalist[$k]['birthday_coupon_status'] = 1 ;// 不到生日显示 不可领取
                        }
                        if($v['perlimit'] > 0 && $v['haveget'] >= $v['perlimit']){//已领取
                            $datalist[$k]['birthday_coupon_status'] = 0;
                        }
                    } 
                }
            }
            if(getcustom('coupon_useplatform')){
                $v['platformname'] = '';
                if($v['platform'] && !empty($v['platform']) && !in_array('all',$v['platform'])){
                    $platforms = explode(',',$v['platform']);
                    foreach($platforms as $platform){
                        if(!$v['platformname']){
                            $v['platformname'] = getplatformname($platform);
                        }else{
                            $v['platformname'] .= ' '.getplatformname($platform);
                        }
                    }
                }
                $datalist[$k]['platformname'] = $v['platformname'];
            }
            if(getcustom('coupon_help')){
                //查询优惠券助力平台权限
                $helpAuth = true;
                $admin_user = Db::name('admin_user')->where('aid',$v['aid'])->where('bid',0)->where('isadmin','>=',1)->where('isadmin','<=',2)->field('auth_type,auth_data')->find();
                if(!$admin_user) $helpAuth = false;
                if($admin_user['auth_type'] !=1){
                    $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                    if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth)) $helpAuth = false;
                }
                //查询优惠券助力商家权限
                if($helpAuth && $v['bid'] != 0){
                    $admin_user2 = Db::name('admin_user')->where('aid',$v['aid'])->where('bid',$v['bid'])->where('isadmin',1)->field('auth_type,auth_data')->find();
                    if(!$admin_user2) $helpAuth = false;
                    if($admin_user2['auth_type'] !=1){
                        $admin_auth2 = !empty($admin_user2['auth_data'])?json_decode($admin_user2['auth_data'],true):[];
                        if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth2)) $helpAuth = false;
                    }
                }
                if(!$helpAuth) $datalist[$k]['help_status'] = 0;
            }
		}
        $tmplids = [];
        $wx_tmplset = Db::name('wx_tmplset')->where('aid',aid)->find();
        if(!empty($wx_tmplset['tmpl_coupon_expire'])){
            $tmplids[] = $wx_tmplset['tmpl_coupon_expire'];
        }
        $rdata['tmplids'] = $tmplids;
		return $this->json(['status'=>1,'data'=>$datalist,'rdata' =>$rdata ]);
	}
	//领取优惠券
	function getcoupon(){
		$this->checklogin();
		$post = input('post.');
		$coupon = Db::name('coupon')->where('aid',aid)->where('id',$post['id'])->find();
		if(!$coupon) return $this->json(['status'=>0,'msg'=>t('优惠券').'已下架']);
		if(strtotime($coupon['starttime']) > time()) return $this->json(['status'=>0,'msg'=>'领取活动还没开始']);
		if(strtotime($coupon['endtime']) < time()) return $this->json(['status'=>0,'msg'=>'领取活动已结束']);
		if($coupon['stock']<=0) return $this->json(['status'=>0,'msg'=>'已抢光了']);
        if($coupon['perlimit'] > 0){
            $where_r = [];
            $where_r[] = ['aid','=',aid];
            $where_r[] = ['mid','=',mid];
            $where_r[] = ['couponid','=',$post['id']];
            if(getcustom('coupon_buy_give_nolimit')){
                //排除购买赠送的数量
                $where_r[] = ['get_way','=',1];
            }
            $haveget = Db::name('coupon_record')->where($where_r)->count();
            if($haveget >= $coupon['perlimit']) return $this->json(['status'=>0,'msg'=>'您已领取过了']);
        }

		$gettj = explode(',',$coupon['gettj']);
		if(!in_array('-1',$gettj) && !in_array($this->member['levelid'],$gettj)){ //不是所有人
			if(in_array('0',$gettj)){ //关注用户才能领
				if($this->member['subscribe']!=1){
					$appinfo = \app\common\System::appinfo(aid,'mp');
					return $this->json(['status'=>0,'msg'=>'请先关注'.$appinfo['nickname'].'公众号']);
				}
			}else{
				if(count($gettj)==1){
					$levelname = Db::name('member_level')->where('id',$gettj[0])->value('name');
					return $this->json(['status'=>0,'msg'=>'您没有领取权限，仅限'.$levelname.'才能领取']);
				}
				return $this->json(['status'=>0,'msg'=>'您没有领取权限']);
			}
		}
        if(getcustom('coupon_help')){
            //查询优惠券助力平台权限
            $helpAuth = true;
            $admin_user = Db::name('admin_user')->where('aid',$coupon['aid'])->where('bid',0)->where('isadmin','>=',1)->where('isadmin','<=',2)->field('auth_type,auth_data')->find();
            if(!$admin_user) $helpAuth = false;
            if($admin_user['auth_type'] !=1){
                $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth)) $helpAuth = false;
            }
            //查询优惠券助力商家权限
            if($helpAuth && $coupon['bid'] != 0){
                $admin_user2 = Db::name('admin_user')->where('aid',$coupon['aid'])->where('bid',$coupon['bid'])->where('isadmin',1)->field('auth_type,auth_data')->find();
                if(!$admin_user2) $helpAuth = false;
                if($admin_user2['auth_type'] !=1){
                    $admin_auth2 = !empty($admin_user2['auth_data'])?json_decode($admin_user2['auth_data'],true):[];
                    if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth2)) $helpAuth = false;
                }
            }
            if(!$helpAuth) $coupon['help_status'] = 0;
            if($coupon['help_status'] == 1) return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'需要助力领取']);
        }
        $use_tongzheng = 0;
        if($coupon['price'] > 0){
            return $this->json(['status'=>0,'msg'=>'需要购买']);
        }
        if($coupon['score'] > 0){
            if($this->member['score'] < $coupon['score']){
                return $this->json(['status'=>0,'msg'=>t('积分').'不足']);
            }
            \app\common\Member::addscore(aid,mid,-$coupon['score'],'兑换'.t('优惠券'));
        }


        $rs =  \app\common\Coupon::send(aid,mid,$coupon['id'],true);
        if(!$rs['status']){
         return $this->json(['status'=>0,'msg'=>$rs['msg']]);
        }

        if(getcustom('coupon_buy_give_nolimit')){
            //赠送限制区分获得优惠券是活动赠送还是购买获得(get_way=1是购买获得)
            if($rs['status']==1 && !empty($rs['coupon_record_ids'])){
                Db::name('coupon_record')->where('id','in',$rs['coupon_record_ids'])->update(['get_way'=>1]);
            }
        }

        if(getcustom('system_visitor_log')){
            $description = '领取优惠券：'.$coupon['name'];
            \app\custom\VisitorLog::addLog(aid,mid,$coupon['bid'],$description,1,'coupon',$coupon['id']);
        }

		return $this->json(['status'=>1,'msg'=>'领取成功','haveget'=>$haveget+1,'url'=>true]);
	}
    public function getcouponpack(){
        if(getcustom('coupon_pack')){
            //使用券包
            $post = input('post.');
            $coupon = Db::name('coupon')->where('aid',aid)->where('id',$post['id'])->find();
            if(!$coupon) return $this->json(['status'=>0,'msg'=>t('优惠券').'已下架']);
            if(strtotime($coupon['starttime']) > time()) return $this->json(['status'=>0,'msg'=>'活动还没开始']);
            if(strtotime($coupon['endtime']) < time()) return $this->json(['status'=>0,'msg'=>'活动已结束']);
            if($coupon['pack_coupon_ids']){
                $cids = explode(',',$coupon['pack_coupon_ids']);
                foreach ($cids as $id){
                    \app\common\Coupon::send(aid,mid,$id);
                }
            }

            return $this->json(['status'=>1,'msg'=>'使用成功','url'=>true]);
        }
    }
    //领取赠送优惠券
    function receiveCoupon(){
        $this->checklogin();
        $couponid = input('?param.id')?input('param.id/d'):0;
        $rid = input('?param.rid')?input('param.rid/d'):0;
        $frommid = input('?param.pid')?input('param.pid/d'):0;
        if(getcustom('coupon_transfer')){
            $set = Db::name('coupon_set')->where('aid',aid)->where('bid',0)->find();
            if($set){
                $params = [
                    'transfer_type' => 1,//转增类型 0：默认分享转增 1：直接转增
                    'coupon_transfer' => $set['coupon_transfer']??0,//是开启直接转增
                    'coupon_transfer_infinite' => $set['coupon_transfer_infinite']??0,//是否开启无限转赠
                ];
            }
        }
        $res = $this->receiveCouponCommon(aid,mid,$couponid,$rid,$frommid,$params);
        return $this->json($res);
    }

    //领取赠送优惠券公共方法
    //$params其他参数，可自由定义
    public function receiveCouponCommon($aid,$mid,$couponid=0,$rid=0,$frommid=0,$params=['record'=>[]]){
        if(!$couponid) return ['status'=>0,'msg'=>'参数错误'];

        $transfer_type = $params && $params['transfer_type']?$params['transfer_type']:0; //转增类型 0：默认分享转增 1：直接转增
        $optmsg = '领取';
        if($transfer_type == 1) $optmsg = '转增';

        $record = $params && $params['record']?$params['record']:[];
        if(!$record){
            $record = Db::name('coupon_record')->where('id',$rid)->where('aid',$aid)->find();
        }
        if(!$record) {
            return ['status'=>0,'msg'=>'该'.t('优惠券').'不存在'];
        }
        if($record['mid'] == $mid) {
            return ['status'=>0,'msg'=>'['.$record['couponname'].']本人不可'.$optmsg];
        }

        $coupon = Db::name('coupon')->where('id',$couponid)->where('aid',$aid)->find();
        if(!$coupon) return ['status'=>0,'msg'=>t('优惠券').'已下架'];
        if($coupon['isgive'] == 0) return ['status'=>0,'msg'=>'该['.$record['couponname'].']'.t('优惠券').'未开启转赠'];

        if($coupon['perlimit'] > 0){
            $haveget = Db::name('coupon_record')->where('aid',$aid)->where('mid',$mid)->where('couponid',$couponid)->count();
            if($haveget >= $coupon['perlimit']){
                if($transfer_type == 1){
                    return ['status'=>0,'msg'=>'该['.$record['couponname'].']'.t('优惠券').'对方已领取过了，不可重复获取'];
                }else{
                    return ['status'=>0,'msg'=>'该['.$record['couponname'].']'.t('优惠券').'您已领取过了，不可重复领取'];
                }
            }
        }

        $gettj = explode(',',$coupon['gettj']);
        if(!in_array('-1',$gettj) && !in_array($this->member['levelid'],$gettj)){ //不是所有人
            if(count($gettj)==1){
                $levelname = Db::name('member_level')->where('id',$gettj[0])->value('name');
                if($transfer_type == 1){
                    return ['status'=>0,'msg'=>'该['.$record['couponname'].']对方没有领取权限，仅限'.$levelname.'才能领取'];
                }else{
                    return ['status'=>0,'msg'=>'该['.$record['couponname'].']您没有领取权限，仅限'.$levelname.'才能领取'];
                }
            }
            if($transfer_type == 1){
                return ['status'=>0,'msg'=>'该['.$record['couponname'].']对方没有领取权限'];
            }else{
                return ['status'=>0,'msg'=>'该['.$record['couponname'].']您没有领取权限'];
            }
        }

        if(getcustom('coupon_transfer')){
            $transfer_type = $params && $params['transfer_type']?$params['transfer_type']:0;//转增类型 0：默认分享转增 1：直接转增
            $coupon_transfer = $params && $params['coupon_transfer']?$params['coupon_transfer']:0;//是开启直接转增
            $coupon_transfer_infinite = $params && $params['coupon_transfer_infinite']?$params['coupon_transfer_infinite']:0;//是否开启无限转赠
            //若是直接转增，且开启直接转增，且开启无限转赠，则可二次转增
            if($transfer_type==1 && $coupon_transfer==1 && $coupon_transfer_infinite==1){
                $record['from_mid'] = 0;
            }
        }
        if($record['from_mid'] > 0) {
            return ['status'=>0,'msg'=>'该['.$record['couponname'].']'.t('优惠券').'已被他人领取了'];
        }
        if($record['packrid']){
            if(getcustom('coupon_pack')){
                if($record['num']<=0 || $record['num']<=$record['usenum']){
                    return ['status'=>0,'msg'=>'该['.$record['couponname'].']'.t('优惠券').'可'.$optmsg.'数量不足'];
                }
                $usenum = $record['usenum']+1;
                if($usenum>=$record['num']){
                    $opt = Db::name('coupon_record')->where('id',$rid)->where('mid',$frommid)->update(['status'=>1,'usenum'=>$record['num'],'usetime'=>time(),'remark'=>'他人领取']);
                }else{
                    $opt = Db::name('coupon_record')->where('id',$rid)->where('mid',$frommid)->update(['usenum'=>$usenum,'usetime'=>time(),'remark'=>'他人领取']);
                }
                if(!$opt) return ['status'=>0,'msg'=>'操作失败'];
                $data = $record;
                unset($data['id']);
                $data['packrid']  = 0;
                $data['mid']      = $mid;
                $data['from_mid'] = $record['mid'];
                $data['receive_time'] = time();

                $data['status'] = 0;
                $data['num']    = 1;
                $data['usenum'] = 0;
                $data['remark'] = '';
                $data['usetime']= 0;
                $data['createtime'] = time();
                Db::name('coupon_record')->insert($data);
            }
        }else{
            $opt = Db::name('coupon_record')->where('aid',$aid)->where('id',$rid)->where('mid',$frommid)->update(['mid' =>$mid,'from_mid' => $record['mid'],'receive_time' => time()]);
            if(!$opt) return ['status'=>0,'msg'=>'操作失败'];
        }
        return ['status'=>1,'msg'=>$optmsg.'成功','haveget'=>$haveget+1,'url'=>true];
    }
	//优惠券详情
	public function coupondetail(){
        if(getcustom('coupon_creategiveqr') && strpos(input('param.rid'),'all') === 0){
            $rid = substr(input('param.rid'),3);
            $record = Db::name('coupon_record')->where('aid',aid)->where('id',$rid)->find();
            if($record['from_mid']){
                $rid = Db::name('coupon_record')->where('aid',aid)->where('couponid',$record['couponid'])->whereRaw('from_mid is null')->where('mid',$record['from_mid'])->value('id');
            }
        }else{
            $rid = input('param.rid/d');
        }
        if(getcustom('coupon_transfer')){
            $set = Db::name('coupon_set')->where('aid',aid)->where('bid',0)->find();
            $coupon_transfer = $set && $set['coupon_transfer']?$set['coupon_transfer']:0;//是开启直接转增
            $coupon_transfer_infinite = $set && $set['coupon_transfer_infinite']?$set['coupon_transfer_infinite']:0;//是否开启无限转赠
        }
        if($rid){
            //如开启赠送，未登录也可查看
            $record = Db::name('coupon_record')->where('aid',aid)->where('id',$rid)->find();
            $coupon = Db::name('coupon')->where('id',$record['couponid'])->find();
            if(!$coupon['isgive']) {
                $this->checklogin();
            } else {
                if($record['from_mid']) {
                    $isgive = 0;
                    if(getcustom('coupon_transfer')){
                        //若开启开启直接转增，且开启无限转赠，则可二次转增
                        if($coupon_transfer && $coupon_transfer_infinite){
                            $isgive = $coupon['isgive'];
                            $record['from_mid'] = 0;
                        }
                    }
                    //已经被领取，不可再次赠送，仅自用
                    $coupon['isgive'] = $isgive;
                }
            }
            $record['createtime'] = date('Y-m-d H:i:s',$record['createtime']);
            $record['usetime'] = date('Y-m-d H:i:s',$record['usetime']);
            $record['starttime'] = date('Y-m-d H:i:s',$record['starttime']);
            $record['endtime'] = date('Y-m-d H:i:s',$record['endtime']);
            if(empty($record['hexiaoqr'])){
                $record['hexiaoqr'] = $up_data['hexiaoqr'] = createqrcode(m_url('admin/hexiao/hexiao?type=coupon&co='.$record['code'], $record['aid']));
                $up = Db::name('coupon_record')->where('aid',aid)->where('id',$rid)->update($up_data);
            }
            //isgive 使用范围:0自用，1自用+转赠，2仅转赠
            if(mid != $record['mid'] || $coupon['isgive'] == 2 || $coupon['type'] == 20) {
                unset($record['hexiaoqr']);unset($record['code']);
            }
            if(getcustom('restaurant_cashdesk_scan_coupon_qrcode')){
                //实现收银台扫描二维码 使用该优惠券
                if($coupon['type'] ==5 || $coupon['type'] ==51 ){
                    $record['cashdesk_hexiaoqr'] = createqrcode('co='.$record['code']);
                }
            }
            if(getcustom('restaurant_cashdesk_discount_coupon')){
                //实现收银台扫描二维码 使用该优惠券,折扣券
                if( $coupon['type'] ==10 ){
                    $record['cashdesk_hexiaoqr'] = createqrcode('co='.$record['code']);
                }
            }
        }else{
            $id = input('param.id/d');
            if(!$id){
                return $this->json(['status'=>0,'msg'=>'参数错误']);
            }
            $coupon = Db::name('coupon')->where('aid',aid)->where('id',$id)->find();
            if(empty($coupon)){
                return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'不存在']);
            }
            $record = [];
            $canget = true;
            if(strtotime($coupon['starttime']) > time()){
                $canget = false;
            }
            if(strtotime($coupon['endtime']) < time()){
                $canget = false;
            }
            if($coupon['stock']<=0){
                $canget = false;
            }
            if($coupon['perlimit'] > 0){
                $haveget = Db::name('coupon_record')->where('aid',aid)->where('mid',mid)->where('couponid',$coupon['id'])->count();
                if($haveget >= $coupon['perlimit']){
                    $canget = false;
                }
            }

            $coupon['canget'] = $canget;
            //isgive 使用范围:0自用，1自用+转赠，2仅转赠
            if($coupon['isgive'] == 2) {
                unset($record['hexiaoqr']);unset($record['code']);
            }

            if(getcustom('system_visitor_log')){
                $description = '浏览优惠券：'.$coupon['name'];
                \app\custom\VisitorLog::addLog(aid,mid,$coupon['bid'],$description,0,'coupon',$coupon['id']);
            }
        }
        if(getcustom('yuyue_coupon')){
            $product = Db::name('yuyue_product')->where('aid',aid)->whereFindInSet('couponids',$coupon['id'])->find();
            if($product) $record['yuyue_proid'] = $product['id'];
        }

        $packCouponList=[];
        if(getcustom('coupon_pack')){
            //券包
            if($coupon['type'] == 20){
                if($rid){
                    $record['packCouponList'] = $record['packCouponList'] && !empty($record['packCouponList'])? json_decode($record['packCouponList'],true):[];
                    $packCouponList = $record['pack_coupon_list'] =  Db::name('coupon_record')->where('packrid',$rid)->where('aid',aid)->select()->toArray();
                    if($packCouponList){
                        foreach($packCouponList as &$packCoupon){
                            $packCoupon['type_txt'] = \app\common\Coupon::getCouponTypeTxt($packCoupon['type']);
                            $packCoupon['bname'] = Db::name('business')->where('id',$packCoupon['bid'])->value('name');
                            $packCoupon['endtime'] = $packCoupon['endtime'] && $packCoupon['endtime']>0?date('Y-m-d',$packCoupon['endtime']):0;
                        }
                        unset($packCoupon);
                    }
                    $record['pack_coupon_list'] = $packCouponList;
                }else if($coupon['pack_coupon_ids']){
                    $pack_coupon_ids = explode(',',$coupon['pack_coupon_ids']);
                    $packnumdatas = !empty($coupon['pack_coupon_ids_numdata'])?json_decode($coupon['pack_coupon_ids_numdata'],true):[];
                    foreach($pack_coupon_ids as $packcouponid){
                        $packCoupon = Db::name('coupon')->where('id',$packcouponid)->where('aid',aid)->find();
                        if(!$packCoupon || $packCoupon['type'] == 20) continue;

                        $packCoupon['type_txt'] = \app\common\Coupon::getCouponTypeTxt($packCoupon['type']);
                        $packCoupon['bname'] = Db::name('business')->where('id',$packCoupon['bid'])->value('name');
                        if($packCoupon['yxqtype'] == 1){
                            $yxqtime = explode(' ~ ',$packCoupon['yxqtime']);
                            $packCoupon['yxqdate'] = date('Y-m-d',strtotime($yxqtime[1]));
                        }elseif($packCoupon['yxqtype'] == 2){
                            //领取后x天有效
                            $packCoupon['yxqdate'] = date('Y-m-d',time() + 86400 * $packCoupon['yxqdate']);
                        }elseif($packCoupon['yxqtype'] == 3){
                            //次日起计算有效期
                            $packCoupon['yxqdate'] = date('Y-m-d',strtotime(date('Y-m-d')) + 86400 * ($packCoupon['yxqdate'] + 1) - 1);
                        }elseif($packCoupon['yxqtype'] == 4){
                            if(getcustom('coupon_get_assert_time')){
                                //领取后N天
                                $starttime =time()+ $packCoupon['yxqdate4_assert']*86400;
                                $endtime =$starttime+ $packCoupon['yxqdate4_expire']*86400;
                                $packCoupon['yxqdate'] =date('Y-m-d',$endtime);
                            }
                        }

                        if($packnumdatas){
                            $packCoupon['packnum'] = 0;
                            foreach($packnumdatas as $numcouponid=>$packnum){
                                if($packcouponid == $numcouponid){
                                    $packCoupon['packnum'] = $packnum;
                                }
                            }
                        }else{
                            $packCoupon['packnum'] = 1;
                        }
                        $packCouponList[] = $packCoupon;
                    }
                }
            }
        }
        $coupon['pack_coupon_list'] = $packCouponList;

        if($coupon['bid']!=0) $coupon['bname'] = Db::name('business')->where('id',$coupon['bid'])->value('name');
        $rdata = [];
        $record['surplus_count'] = 0; //剩余次数
        if($coupon['limit_count'] !== '' && $record['used_count'] !== ''){
            $record['surplus_count'] = $coupon['limit_count']-$record['used_count'];
        }
        $coupon['use_tongzheng'] = 0;
        if(getcustom('yx_birthday_coupon')){
            //开启生日券，不到生日显示 不可领取，未设置生日，去设置生日 ,今年已领取，不可领取
            if($coupon['is_birthday_coupon']){
                //每次刷新生日
                $birthday = Db::name('member')->where('aid',aid)->where('id',mid)->value('birthday');
                if(!$birthday ){
                    $coupon['birthday_coupon_status'] = 3 ;// 未设置生日，去设置生日
                }else{
                    if($birthday != date('Y-m-d')){
                        $coupon['birthday_coupon_status'] = 1 ;// 不到生日显示 不可领取
                    }
                    if($coupon['perlimit'] > 0 && $coupon['haveget'] >= $coupon['perlimit']){//已领取
                        $coupon['birthday_coupon_status'] = 0;
                    }
                }
            }
        }

        $coupon['coupon_use_interval_time'] = '';//使用间隔时间
        if(getcustom('coupon_use_interval_time')){
            if($coupon['interval_time'] > 0){
                $interval_time = $coupon['interval_time'] * 60;
                $jgsjgs = sprintf('%g', $coupon['interval_time']).'小时';
                if($coupon['interval_time'] < 1){
                    $jgsjgs = $interval_time.'分钟';
                }
                $coupon['coupon_use_interval_time'] = $jgsjgs.'内最多可用'.$coupon['usable_num'].'张';
            }
        }

        $coupon['coupon_limit_calendar_month_num'] = '';//每自然月最多可以多少次
        if(getcustom('coupon_limit_calendar_month')){
            if($coupon['limit_calendar_month'] > 0){
                $coupon['coupon_limit_calendar_month_num'] = '每月最多可用'.$coupon['limit_calendar_month'].'次';
            }
        }

        if(getcustom('coupon_mobile_hexiaolog')){
            //展示核销记录
            if($record['type'] == 3){
                //查询核销记录
                $hexiaolog = Db::name('hexiao_order')->where('orderid',$record['id'])->where('type','coupon')->where('aid',aid)->field('id,uid,createtime')->order('id desc')->find();
                if($hexiaolog){
                    $record['hexiaotime'] = date('Y-m-d H:i',$hexiaolog['createtime']);
                }
                $record['showHexiaolog'] = $hexiaolog?true:'';
            }
        }
        if(getcustom('coupon_useplatform')){
            if($record && $record['id']>0){
                $platformstr = $record['platform'];
            }else{
                $platformstr = $coupon['platform'];
            }
            $coupon['platformname'] = '';
            if($platformstr && !empty($platformstr) && !in_array('all',$platformstr)){
                $platforms = explode(',',$coupon['platform']);
                foreach($platforms as $platform){
                    if(!$coupon['platformname']){
                        $coupon['platformname'] = getplatformname($platform);
                    }else{
                        $coupon['platformname'] .= ' '.getplatformname($platform);
                    }
                }
            }
        }
        if(getcustom('coupon_help')){
            //查询优惠券助力平台权限
            $helpAuth = true;
            $admin_user = Db::name('admin_user')->where('aid',$coupon['aid'])->where('bid',0)->where('isadmin','>=',1)->where('isadmin','<=',2)->field('auth_type,auth_data')->find();
            if(!$admin_user) $helpAuth = false;
            if($admin_user['auth_type'] !=1){
                $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth)) $helpAuth = false;
            }
            //查询优惠券助力商家权限
            if($helpAuth && $coupon['bid'] != 0){
                $admin_user2 = Db::name('admin_user')->where('aid',$coupon['aid'])->where('bid',$coupon['bid'])->where('isadmin',1)->field('auth_type,auth_data')->find();
                if(!$admin_user2) $helpAuth = false;
                if($admin_user2['auth_type'] !=1){
                    $admin_auth2 = !empty($admin_user2['auth_data'])?json_decode($admin_user2['auth_data'],true):[];
                    if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth2)) $helpAuth = false;
                }
            }
            if(!$helpAuth) $coupon['help_status'] = 0;
        }
        $rdata['record'] = $record;
        $rdata['coupon'] = $coupon;

        if(getcustom('coupon_transfer')){
            $transfercannum = 0;
            if($coupon_transfer == 1 && $record && $record['couponid'] && $record['status'] == 0){
                //判断是否有转增权限
                if(!$this->member){
                    $coupon_transfer = 0;
                }else{
                    //查询转赠使用权限
                    $coupon_transfer_gettj = $set['coupon_transfer_gettj']??'';
                    if(!$coupon_transfer_gettj){
                        $coupon_transfer = 0;
                    }else{
                        $coupon_transfer_gettjArr = explode(',',$coupon_transfer_gettj);
                        if(!in_array('-1',$coupon_transfer_gettjArr) && !in_array($this->member['levelid'],$coupon_transfer_gettjArr)) $coupon_transfer = 0;
                    }
                }
                //查询同种可转增的优惠券数量
                if($coupon_transfer == 1){
                    $transfercannum = Db::name('coupon_record')->where('mid',mid)->where('couponid',$record['couponid'])->where('status',0)->count();
                }
            }
            $rdata['coupon_transfer'] = $coupon_transfer??0;
            $rdata['transfercannum'] = $transfercannum??0;
        }

        if(getcustom('coupon_give_qrcode')){
            //转赠二维码
            if($coupon['give_qrcode'] == 1){
                $platform = platform;
                $path = '/pagesExt/coupon/coupondetail?scene=id_'.$coupon['id'].'-pid_'.mid.'-rid_'.$record['id'];
                if($platform == 'wx'){
                    $rs = \app\common\Wechat::getQRCode(aid,'wx',$path,[],bid);
                    //var_dump($rs);
                    if($rs['status'] == 1){
                        $rdata['give_qrcode_url'] = $rs['url'];
                    }else{
                        $rdata['give_qrcode_url'] = createqrcode(m_url($path));
                    }
                }else{
                    $rdata['give_qrcode_url'] = createqrcode(m_url($path));
                }
            }
        }
        $tmplids = [];
        $wx_tmplset = Db::name('wx_tmplset')->where('aid',aid)->find();
        if(!empty($wx_tmplset['tmpl_coupon_expire'])){
            $tmplids[] = $wx_tmplset['tmpl_coupon_expire'];
        }
        $rdata['tmplids'] = $tmplids;
        return $this->json($rdata);
    }
	//赠送列表
	function coupongive(){
		$this->checklogin();
		$frommid = input('param.frommid/d');
		$rids = input('param.rids');
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['mid','=',$frommid];
		$where[] = ['id','in',$rids];
		$datalist = Db::name('coupon_record')->field('id,bid,type,limit_count,used_count,couponid,couponname,money,discount,minprice,from_unixtime(starttime,"%Y-%m-%d %H:%i") starttime,from_unixtime(endtime,"%Y-%m-%d %H:%i") endtime,from_unixtime(usetime) usetime,from_unixtime(createtime) createtime,status')->where($where)->order('id desc')->select()->toArray();
		if(!$datalist) return $this->json(['status'=>-4,'msg'=>'没有可领取的'.t('优惠券'),'url'=>'/pages/my/usercenter']);
		foreach($datalist as $k=>$v){
			if($v['bid'] > 0){
				$binfo = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->find();
				$datalist[$k]['bname'] = $binfo['name'];
			}
            $coupon = Db::name('coupon')->where('id',$v['couponid'])->find();
            $datalist[$k]['isgive'] = $coupon['isgive'];
            $datalist[$k]['fwtype'] = $coupon['fwtype'];
            $datalist[$k]['fwscene'] = $coupon['fwscene'];
			$datalist[$k]['rewardedvideoad'] = $coupon['rewardedvideoad'];
		}
		return $this->json(['status'=>1,'data'=>$datalist]);
	}
    //领取赠送优惠券多张
    function receiveCoupon2(){
        $this->checklogin();
		$frommid = input('param.frommid/d');
		$rids = input('param.rids');
        $params = [];
        if(getcustom('coupon_transfer')){
            $set = Db::name('coupon_set')->where('aid',aid)->where('bid',0)->find();
            if($set){
                $params = [
                    'transfer_type' => 1,//转增类型 0：默认分享转增 1：直接转增
                    'coupon_transfer' => $set['coupon_transfer']??0,//是开启直接转增
                    'coupon_transfer_infinite' => $set['coupon_transfer_infinite']??0,//是否开启无限转赠
                ];
            }
        }
        $res = $this->receiveCoupon2Common(aid,mid,$this->member,$frommid,$rids,$params);
        return $this->json($res);
    }

    public function receiveCoupon2Common($aid,$mid,$member,$frommid,$rids,$params=[]){
        if($frommid == $mid) return ['status'=>0,'msg'=>'不可领取自己赠送的'.t('优惠券')];

        $transfer_type = $params && $params['transfer_type']?$params['transfer_type']:0; //转增类型 0：默认分享转增 1：直接转增
        $optmsg = '领取';
        if($transfer_type == 1) $optmsg = '转增';

        $where = [];
        $where[] = ['aid','=',$aid];
        $where[] = ['mid','=',$frommid];
        $where[] = ['id','in',$rids];
        $datalist = Db::name('coupon_record')->where($where)->order('id desc')->select()->toArray();
        if(!$datalist) return ['status'=>0,'msg'=>t('优惠券').'不存在'];
        $successnum = 0;
        $errmsg = '';
        foreach($datalist as $k=>$record){
            $res = $this->receiveCouponCommon($aid,$mid,$record['couponid'],$record['id'],$frommid,$params);
            if($res && $res['status'] == 1){
                $successnum++;
            }else{
                $errmsg = $res && $res['msg']?$res['msg']:$optmsg.'失败';
                \think\facade\Log::write($errmsg);
                \think\facade\Log::write($record['id']);
            }
        }
        if($successnum == 0){
            return ['status'=>0,'msg'=>$errmsg];
        }else{
            if($errmsg == '') return ['status'=>1,'msg'=>$optmsg.'成功'.$successnum.'张'];
            if($errmsg != '') return ['status'=>1,'msg'=>$errmsg];
        }
    }
    //核销记录
    public function record(){
        $crid = input('param.crid/d');
        $page = input('param.pagenum');
        $limit = input('param.limit',10);
        if(input('param.field') && input('param.order')){
            $order = input('param.field').' '.input('param.order');
        }else{
            $order = 'id desc';
        }
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['orderid','=',$crid];
        $where[] = ['type','=','coupon'];
        $data = Db::name('hexiao_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
        if(!$data) $data = [];
        else {
            foreach ($data as $k => $v){
                $data[$k]['createtime'] = date('Y-m-d H:i:s',$v['createtime']);
            }
        }
        return $this->json(['status'=>1,'datalist'=>$data]);
    }
	//购买优惠券
	public function buycoupon(){
		$this->checklogin();
		$id = input('param.id/d');
		$coupon = db('coupon')->where(['id'=>$id,'aid'=>aid])->find();
		if(!$coupon) return $this->json(['status'=>0,'msg'=>t('优惠券').'已下架']);
		if(strtotime($coupon['starttime']) > time()) return $this->json(['status'=>0,'msg'=>'领取活动还没开始']);
		if(strtotime($coupon['endtime']) < time()) return $this->json(['status'=>0,'msg'=>'领取活动已结束']);
		if($coupon['stock']<=0) return $this->json(['status'=>0,'msg'=>'已抢光了']);
        if(getcustom('coupon_help')){
            //查询优惠券助力平台权限
            $helpAuth = true;
            $admin_user = Db::name('admin_user')->where('aid',$coupon['aid'])->where('bid',0)->where('isadmin','>=',1)->where('isadmin','<=',2)->field('auth_type,auth_data')->find();
            if(!$admin_user) $helpAuth = false;
            if($admin_user['auth_type'] !=1){
                $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth)) $helpAuth = false;
            }
            //查询优惠券助力商家权限
            if($helpAuth && $coupon['bid'] != 0){
                $admin_user2 = Db::name('admin_user')->where('aid',$coupon['aid'])->where('bid',$coupon['bid'])->where('isadmin',1)->field('auth_type,auth_data')->find();
                if(!$admin_user2) $helpAuth = false;
                if($admin_user2['auth_type'] !=1){
                    $admin_auth2 = !empty($admin_user2['auth_data'])?json_decode($admin_user2['auth_data'],true):[];
                    if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth2)) $helpAuth = false;
                }
            }
            if(!$helpAuth) $coupon['help_status'] = 0;
            if($coupon['help_status'] == 1) return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'需要助力领取']);
        }
        if($coupon['perlimit'] > 0){
            $where_r = [];
            $where_r[] = ['aid','=',aid];
            $where_r[] = ['mid','=',mid];
            $where_r[] = ['couponid','=',$id];
            if(getcustom('coupon_buy_give_nolimit')){
                //排除购买赠送的数量
                $where_r[] = ['get_way','=',1];
            }
            $haveget = Db::name('coupon_record')->where($where_r)->count();
            if($haveget >= $coupon['perlimit']) return $this->json(['status'=>0,'msg'=>'您已购买过了']);
        }
        if(getcustom('coupon_pack')){
            //提前验证券包信息
            if($coupon['type'] == 20){
                $res = \app\common\Coupon::dealpackcoupon(aid,mid,$coupon,true);
                if(!$res || $res['status'] != 1){
                    $msg = $res && $res['msg']?$res['msg']:t('优惠券').'出错';
                    return $this->json(['status'=>0,'msg'=>$msg]);
                }
            }
        }

		//创建订单
		$order = [];
		$order['aid'] = aid;
		$order['bid'] = $coupon['bid'];
		$order['mid'] = mid;
		$order['cpid'] = $coupon['id'];
		$order['title'] = $coupon['name'];
		$order['price'] = $coupon['price'];
		$order['ordernum'] = date('ymdHis').aid.rand(1000,9999);
		$order['createtime'] = time();
		$order['status'] = 0;
		$orderid = db('coupon_order')->insertGetId($order);
        if(getcustom('commission_times_coupon')){
            $commission = $this-> getcommission($coupon,$orderid,$coupon['price'],1);
            if($commission['parent1'] && $commission['parent1commission']){
                Db::name('coupon_order')->where('id',$orderid)-> update(['parent1' => $commission['parent1'],'parent1commission' => $commission['parent1commission'],'parent2' => $commission['parent2'],'parent2commission' =>$commission['parent2commission']]);
            }
        }
		$payorderid = \app\model\Payorder::createorder(aid,$order['bid'],$order['mid'],'coupon',$orderid,$order['ordernum'],$order['title'],$order['price']);
		return $this->json(['status'=>1,'payorderid'=>$payorderid]);
	}

    public function getcommission($product,$orderid=0,$commission_totalprice = 0,$num=0){
        if(getcustom('commission_times_coupon')){
            $member = $this->member;
            $ogupdate =  ['parent1' =>0,'parent2' => 0,'parent1commission' => 0,'parent2commission' => 0];

            if(!$product || !$member || $commission_totalprice==0 || $product['commissionset'] ==-1){
                return  $ogupdate;
            }
            if($product['commissionset']!=-1){
                $isfg = 0;
                $istc1 = 0;
                $istc2 = 0;
                if($member['pid']){
                    $parent1 = Db::name('member')->where('aid',aid)->where('id',$member['pid'])->find();
                    if($parent1){
                        $agleveldata1 = Db::name('member_level')->where('aid',aid)->where('id',$parent1['levelid'])->find();
                        if($agleveldata1['can_agent']!=0 && (!$agleveldata1['commission_appointlevelid'] || in_array($member['levelid'],explode(',',$agleveldata1['commission_appointlevelid'])))){
                            $ogupdate['parent1'] = $parent1['id'];
                        }
                    }
                }

                if($parent1['pid']){
                    $parent2 = Db::name('member')->where('aid',aid)->where('id',$parent1['pid'])->find();
                    if($parent2){
                        $agleveldata2 = Db::name('member_level')->where('aid',aid)->where('id',$parent2['levelid'])->find();
                        if($agleveldata2['can_agent']>1 && (!$agleveldata2['commission_appointlevelid'] || in_array($member['levelid'],explode(',',$agleveldata2['commission_appointlevelid'])))){
                            $ogupdate['parent2'] = $parent2['id'];
                        }
                    }
                }

                if($product['commissionset']==1){//按商品设置的分销比例
                    $commissiondata = json_decode($product['commissiondata1'],true);
                    if($commissiondata){
                        if($agleveldata1) $ogupdate['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $commission_totalprice * 0.01;
                        if($agleveldata2) $ogupdate['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $commission_totalprice * 0.01;
                    }
                }elseif($product['commissionset']==2){//按固定金额
                    $commissiondata = json_decode($product['commissiondata2'],true);
                    if($commissiondata){
                        if(getcustom('fengdanjiangli') && $product['fengdanjiangli']){

                        }else{
                            if($agleveldata1) $ogupdate['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $num;
                            if($agleveldata2) $ogupdate['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $num;
                        }
                    }
                }else{ //按会员等级设置的分销比例
                    if($agleveldata1){
                        if($agleveldata1['commissiontype']==1){ //固定金额按单
                            if($istc1==0){
                                $ogupdate['parent1commission'] = $agleveldata1['commission1'];
                                $istc1 = 1;
                            }
                        }else{
                            $ogupdate['parent1commission'] = $agleveldata1['commission1'] * $commission_totalprice * 0.01;
                        }
                    }
                    if($agleveldata2){
                        if($agleveldata2['commissiontype']==1){
                            if($istc2==0){
                                $ogupdate['parent2commission'] = $agleveldata2['commission2'];
                            }
                        }else{
                            $ogupdate['parent2commission'] = $agleveldata2['commission2'] * $commission_totalprice * 0.01;
                        }

                    }
                }
            }
            $totalcommission = 0;
            if($ogupdate['parent1'] && ($ogupdate['parent1commission'] || $ogupdate['parent1score'])){
                $data_c = ['aid'=>aid,'mid'=>$ogupdate['parent1'],'frommid'=>$member['id'],'orderid'=>$orderid,'ogid'=>0,'type'=>'coupon','commission'=>$ogupdate['parent1commission'],'remark'=>'下级购买优惠券奖励','createtime'=>time()];
                $data_c['proid'] = 0;
                $data_c['level'] = 1;
                $data_c['real_level'] = 1;
                Db::name('member_commission_record')->insert($data_c);
                $totalcommission += $ogupdate['parent1commission'];
            }
            if($ogupdate['parent2'] && ($ogupdate['parent2commission'] || $ogupdate['parent2score'])){
                $data_c = ['aid'=>aid,'mid'=>$ogupdate['parent2'],'frommid'=>$member['id'],'orderid'=>$orderid,'ogid'=>0,'type'=>'coupon','commission'=>$ogupdate['parent2commission'],'remark'=>'下二级购买优惠券奖励','createtime'=>time()];
                $data_c['proid'] = 0;
                $data_c['level'] = 2;
                $data_c['real_level'] = 2;
                Db::name('member_commission_record')->insert($data_c);
                $totalcommission += $ogupdate['parent2commission'];
            }
            return  $ogupdate;
        }
    }
	
	//卡券cardExt
	public function getcardext(){
		$card_id = input('param.card_id');
		$api_ticket = card_ticket(aid);
		$timestamp = time();
		$arrays = array($api_ticket,$timestamp,$card_id);
		sort($arrays , SORT_STRING);
		$cardSign = sha1(implode($arrays));
		$cardExt = json_encode(['timestamp'=>strval($timestamp),'signature'=>$cardSign]);
		return $this->json(['status'=>1,'cardExt'=>$cardExt]);
	}
	//领取会员卡参数
	public function getmembercardparam(){
		$card_id = input('param.card_id');
		if(!$card_id || $card_id == 'undefined'){
			$membercard = Db::name('membercard')->where('aid',aid)->where('status',1)->order('id desc')->find();
			$card_id = $membercard['card_id'];
		}else{
			$membercard = Db::name('membercard')->where('aid',aid)->where('status',1)->where('card_id',$card_id)->order('id desc')->find();
		}
        $access_token = \app\common\Wechat::access_token(aid,'mp');
        if(!$access_token) return $this->json(['status'=>0,'msg'=>'获取access_token失败']);
		$url = 'https://api.weixin.qq.com/card/membercard/activate/geturl?access_token='.$access_token;
		$rs = request_post($url,jsonEncode(['card_id'=>$card_id,'outer_str'=>'1']));
		$rs = json_decode($rs,true);

		$url = str_replace('#wechat_redirect','',urldecode($rs['url']));
		$params =  explode('&',explode('?',$url)[1]);
		$paramArr = [];
		foreach($params as $v){
			if($v!=''){
				$vArr = explode('=',$v);
				if(in_array($vArr[0],['biz','encrypt_card_id','outer_str'])){
					$paramArr[$vArr[0]] = $vArr[1];
				}
			}
		}
		return $this->json(['status'=>1,'extraData'=>$paramArr,'ret_url'=>$membercard['ret_url']]);
	}
	public function koulingSet()
    {
        if(getcustom('yx_kouling')){
            $bid = input('post.bid');
            $select_bid = input('post.select_bid',0);

            $bid = $bid != '' ? $bid : $select_bid;
            $bid = $bid > 0 ? $bid : 0;
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['bid','=',$bid];

            $set = \db('kouling_set')->where($where)->find();

            return $this->json(['status'=>1,'info'=>$set ? $set: []]);
        }
    }
    //
    public function kouling(){
        if(getcustom('yx_kouling')){
            //口令
            $this->checklogin();
            $kouling = input('post.kouling');
            $bid = input('post.bid');
            $select_bid = input('post.select_bid',0);
            $bid = $bid != '' ? $bid : $select_bid;
            $bid = $bid > 0 ? $bid : 0;
            if(empty($kouling)) {
                return $this->json(['status'=>0,'msg'=>'请输入口令']);
            }

            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['bid','=',$bid];
            $where[] = ['name','=',$kouling];
            $where[] = ['starttime','<=',time()];
            $where[] = ['endtime','>=',time()];
            $where[] = ['status','=',1];

            $info = Db::name('kouling')->where($where)->find();
            if(empty($info)){
                return $this->json(['status'=>0,'msg'=>'口令不存在或已过期，请重新输入']);
            }
            if($bid > 0 && $info['bid'] > 0 && $info['bid'] != $bid){
                return $this->json(['status'=>0,'msg'=>'口令不存在或已过期，请重新输入']);
            }
            $gettj = explode(',',$info['gettj']);
            if(!in_array('-1',$gettj) && !in_array($this->member['levelid'],$gettj)){ //不是所有人
                if(in_array('0',$gettj)){ //关注用户才能领
                    if($this->member['subscribe']!=1){
                        $appinfo = \app\common\System::appinfo(aid,'mp');
                        return $this->json(['status'=>0,'msg'=>'请先关注'.$appinfo['nickname'].'公众号']);
                    }
                }else{
                    return $this->json(['status'=>0,'msg'=>'您没有参与权限']);
                }
            }
            if($info['zjnum'] >= $info['num'] && $info['num'] > 0) {
                return $this->json(['status'=>0,'msg'=>'奖品已领完']);
            }
            if($info['perday'] >0){
                $memberTodayCount = \db('kouling_record')->where('aid',aid)->where('objid',$info['id'])->where('mid',mid)->where('createdate',date('Y-m-d'))->count();
                if($memberTodayCount && $memberTodayCount >= $info['perday']) {
                    return $this->json(['status'=>0,'msg'=>'今日参加次数已达上限，请明日再来']);
                }
            }
            if($info['pertotal'] > 0) {
                $memberCount = \db('kouling_record')->where('aid',aid)->where('objid',$info['id'])->where('mid',mid)->count();
                if($memberCount && $memberCount >= $info['pertotal']) {
                    return $this->json(['status'=>0,'msg'=>'此口令活动参与已达上限，换个口令吧']);
                }
            }

            //赠送优惠券
            if($info['give_coupon'] == 1 && $info['coupon_ids']) {
                $coupon_ids = explode(',',$info['coupon_ids']);
                foreach ($coupon_ids as $coupon_id){
                    \app\common\Coupon::send(aid,mid,$coupon_id);
                }
            }

            \db('kouling_record')->insert([
                'aid'=>aid,
                'bid'=>$info['bid'],
                'objid'=>$info['id'],
                'name'=>$info['name'],
                'mid'=>mid,
                'headimg'=>$this->member['headimg'],
                'nickname'=>$this->member['nickname'],
                'coupon_ids'=>$info['coupon_ids'],
                'money'=>$info['money'],
                'score'=>$info['score'],
                'createtime'=>time(),
                'createdate'=>date('Y-m-d'),
                'status'=>1
            ]);
            Db::name('kouling')->where('id',$info['id'])->inc('zjnum')->update();

            return $this->json(['status'=>1,'msg'=>'恭喜获得奖励']);
        }
    }

    public function riddle()
    {
        if(getcustom('yx_riddle')){
            //谜语
            $this->checklogin();
            $id = input('post.id');
            $name = input('post.kouling');
            $select_bid = input('post.select_bid');
            if (empty($id)) {
                return $this->json(['status' => 0, 'msg' => '参数错误']);
            }

            $where = [];
            $where[] = ['aid','=',aid];
            if($select_bid > 0){
//            $where[] = ['bid','=',$select_bid];
            }
            $where[] = ['id','=',$id];
//        $where[] = ['starttime','<=',time()];
//        $where[] = ['endtime','>=',time()];
            $where[] = ['status','=',1];

            $info = Db::name('riddle')->where($where)->find();
            if(empty($info)){
                return $this->json(['status'=>0,'msg'=>'谜语不存在或已过期']);
            }
            if($select_bid > 0 && $info['bid'] > 0 && $info['bid'] != $select_bid){
                return $this->json(['status'=>0,'msg'=>'活动不属于此商家，请切换到对应商家']);
            }
            if(empty($info['title'])) $info['title'] = '猜谜语';
            if(empty($info['alias'])) $info['alias'] = '谜底';
            if(input('post.action') == 'submit') {
                if(time() < $info['starttime']){
                    return $this->json(['status'=>0,'msg'=>'活动还未开始']);
                }
                if(time() > $info['endtime']){
                    return $this->json(['status'=>0,'msg'=>'活动已结束']);
                }
                if(empty($name)){
                    return $this->json(['status'=>0,'msg'=>'请输入'.$info['alias']]);
                }
                $gettj = explode(',',$info['gettj']);
                if(!in_array('-1',$gettj) && !in_array($this->member['levelid'],$gettj)){ //不是所有人
                    if(in_array('0',$gettj)){ //关注用户才能领
                        if($this->member['subscribe']!=1){
                            $appinfo = \app\common\System::appinfo(aid,'mp');
                            return $this->json(['status'=>0,'msg'=>'请先关注'.$appinfo['nickname'].'公众号']);
                        }
                    }else{
                        return $this->json(['status'=>0,'msg'=>'您没有参与权限']);
                    }
                }
                if($info['zjnum'] >= $info['num'] && $info['num'] > 0) {
                    return $this->json(['status'=>0,'msg'=>'奖品已领完']);
                }
                if($info['perday'] >0){
                    $memberTodayCount = \db('riddle_record')->where('aid',aid)->where('objid',$info['id'])->where('mid',mid)->where('createdate',date('Y-m-d'))->count();
                    if($memberTodayCount && $memberTodayCount >= $info['perday']) {
                        return $this->json(['status'=>0,'msg'=>'今日参加次数已达上限，请明日再来']);
                    }
                }
                if($info['pertotal'] > 0) {
                    $memberCount = \db('riddle_record')->where('aid',aid)->where('objid',$info['id'])->where('mid',mid)->count();
                    if($memberCount && $memberCount >= $info['pertotal']) {
                        return $this->json(['status'=>0,'msg'=>'此活动参与已达上限']);
                    }
                }

                if($name != $info['name']){
                    return $this->json(['status'=>0,'msg'=>$info['alias'].'不正确']);
                }

                //赠送优惠券
                if($info['give_coupon'] == 1 && $info['coupon_ids']) {
                    $coupon_ids = explode(',',$info['coupon_ids']);
                    foreach ($coupon_ids as $coupon_id){
                        \app\common\Coupon::send(aid,mid,$coupon_id);
                    }
                }

                \db('riddle_record')->insert([
                    'aid'=>aid,
                    'bid'=>$info['bid'],
                    'objid'=>$info['id'],
                    'name'=>$info['name'],
                    'mid'=>mid,
                    'headimg'=>$this->member['headimg'],
                    'nickname'=>$this->member['nickname'],
                    'coupon_ids'=>$info['coupon_ids'],
                    'money'=>$info['money'],
                    'score'=>$info['score'],
                    'createtime'=>time(),
                    'createdate'=>date('Y-m-d'),
                    'status'=>1
                ]);
                Db::name('riddle')->where('id',$info['id'])->inc('zjnum')->update();

                return $this->json(['status'=>1,'msg'=>'恭喜获得奖励']);
            }

            return $this->json(['status'=>1,'msg'=>'', 'detail' => $info]);
        }
    }

    public function jidian()
    {
        if(getcustom('yx_jidian')){
            //集点
            $bid = input('post.bid');
            $guize = '';
            $set = Db::name('jidian_set')->where('aid', aid)->where('bid', $bid)->find();
            if ($set && $set['status'] == 1) {
                $guize = $set['guize'];
            }
            return $this->json(['status'=>1,'msg'=>'', 'guize' => $guize]);
        }
    }
    //我的线下优惠券

    public function myXianxiaCoupon(){
        if(getcustom('coupon_xianxia_buy')){
            $this->checklogin();
            $pagenum = input('post.pagenum');
            if(!$pagenum) $pagenum = 1;
            $pernum = 10;
            $st = input('param.st') ? input('param.st') : 0;
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['is_xianxia_buy','=',1];
            $rid = Db::name('coupon_send')->where('aid',aid)->where('from_mid',mid)->column('rid');
            if($st == 0){//未售卖
                $where[] = ['status','=',0];
                $where[] = ['mid','=',mid];
                if(input('?param.bid') && input('param.bid')!==''){
                    $where[] = ['bid','=',input('param.bid')];
                }
            }elseif($st == 1){
                if($rid){
                    $where[] = ['id','in',$rid];
                } else{
                    $where[] = ['id','in','-1'];
                }
            }
            $sycount =   Db::name('coupon_record')->where('aid',aid)->where('is_xianxia_buy',1)->where('status',0)->where('mid',mid)->count();
            $sendcount  = count($rid);
           
            $subQuery = Db::name('coupon_record')
                ->field('MAX(id) as id')
                ->where($where)
                ->group('couponid')
                ->buildSql();
            $datalist = Db::name('coupon_record')
                ->alias('m')
                ->join([$subQuery=>'s'],'m.id = s.id')
                ->field('m.id,bid,type,limit_count,used_count,couponid,couponname,money,discount,minprice,from_unixtime(starttime,"%Y-%m-%d %H:%i") starttime,from_unixtime(endtime,"%Y-%m-%d %H:%i") endtime,from_unixtime(usetime) usetime,from_unixtime(createtime) createtime,status,from_mid')
                ->order('id desc')
                ->page($pagenum,$pernum)
                ->select()
                ->toArray();
            if(!$datalist) $datalist = [];
            foreach($datalist as $k=>$v){
                $datalist[$k]['type_txt'] = \app\common\Coupon::getCouponTypeTxt($v['type']);
                if($v['bid'] > 0){
                    $binfo = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->find();
                    $datalist[$k]['bname'] = $binfo['name'];
                }
                $coupon = Db::name('coupon')->where('id',$v['couponid'])->field('isgive,fwtype,fwscene')->find();
                //转赠优惠券不可二次转赠
                if($v['from_mid']){
                    $datalist[$k]['isgive'] = 0;//不可二次转赠
                }else{
                    $datalist[$k]['isgive'] = $coupon['isgive'];
                }
                $datalist[$k]['fwtype'] = $coupon['fwtype'];
                $datalist[$k]['fwscene'] = $coupon['fwscene'];
                $cwhere = [];
                $cwhere[] = ['aid','=',aid];
                $cwhere[] = ['is_xianxia_buy','=',1];
                $cwhere[] = ['couponid','=',$v['couponid']];
                if($st ==0 ){
                    $cwhere[] = ['mid','=',mid];
                    $cwhere[] = ['status','=',0];
                }else{
                    $cwhere[] = ['id','in',$rid];
                }
                $count = Db::name('coupon_record')->where($cwhere)->count();
                $datalist[$k]['count'] = $count;
            }
            
            return $this->json(['status'=>1,'data'=>$datalist,'sycount'=>$sycount,'sendcount' => $sendcount]);
        }
    }
    public function getXianxiaCount(){
        if(getcustom('coupon_xianxia_buy')){
            $couponid = input('param.couponid');
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['mid','=',mid];
            $where[] = ['couponid','=',$couponid];
            $where[] = ['is_xianxia_buy','=',1];
            $where[] = ['status','=',0];
            $count = Db::name('coupon_record')->where($where)->count();
            return $this->json(['status'=>1,'data'=>$count?$count:0]);
        }
    }
    public function sendXianxiaCoupon(){
        if(getcustom('coupon_xianxia_buy')){
            $tomid = input('param.tomid');
            $couponid = input('param.couponid');
            $sendcount = input('param.sendcount',0);
            if(!$tomid){
                return $this->json(['status'=>0,'msg'=>'请选择发放对象']);
            }
            if(!$sendcount){
                return $this->json(['status'=>0,'msg'=>'请输入发放数量']);
            }
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['mid','=',mid];
            $where[] = ['couponid','=',$couponid];
            $where[] = ['status','=',0];
            $where[] = ['is_xianxia_buy','=',1];
            $count = Db::name('coupon_record')->where($where)->count();
            if($count < $sendcount){
                return $this->json(['status'=>0,'msg'=>'发放数量超出优惠券数量']);
            }
           
            $datalist = Db::name('coupon_record')->where($where)->order('id asc')->limit(0,$sendcount)->select()->toArray();
            $successnum = 0;
            $errmsg = '';
            $tomember = Db::name('member')->where('id',$tomid)->where('aid',aid)->find();
            if(getcustom('coupon_xianxia_buy')){
                \app\common\Member::xianxiaUpLevel($tomember,$sendcount,mid);
                $tomember = Db::name('member')->where('id',$tomid)->where('aid',aid)->find();
            }
            foreach($datalist as $k=>$record){
                $coupon = Db::name('coupon')->where('aid',aid)->where('id',$record['couponid'])->find();
                if(!$coupon){
                    $errmsg .= '['.$record['couponname'].']已下架 ';
                    continue;
                }
//                if($coupon['isgive'] == 0){
//                    $errmsg .= '['.$record['couponname'].']未开启转赠 ';
//                    continue;
//                }
                $gettj = explode(',',$coupon['gettj']);
                if(!in_array('-1',$gettj) && !in_array($this->member['levelid'],$gettj)){ //不是所有人
                    if(count($gettj)==1){
                        $levelname = Db::name('member_level')->where('id',$gettj[0])->value('name');
                        $errmsg .= '['.$record['couponname'].']对方没有领取权限，仅限'.$levelname.'才能领取 ';
                        continue;
                    }
                    $errmsg .= '['.$record['couponname'].']对方没有领取权限 ';
                    continue;
                }
//                if($record['from_mid'] > 0) {
//                    $errmsg .= '['.$record['couponname'].']已被他人领取了 ';
//                    continue;
//                }
                Db::name('coupon_record')->where('aid',aid)->where('id',$record['id'])->update(['mid' => $tomid, 'from_mid' => $record['mid'], 'receive_time' => time()]);
                //计算业绩
                $product_id =   explode(',',$coupon['productids']);
                $product = Db::name('shop_product')->where('aid',aid)->where('id',$product_id[0])->find();
               
                if($product['lvprice']==1){
                    $lvprice_data = json_decode($product['lvprice_data'],true);
                    $coupon_yeji = $lvprice_data[$tomember['levelid']];
                    $from_coupon_yeji = $lvprice_data[$this->member['levelid']];
                }else{
                    $coupon_yeji =$product['sell_price'];
                    $from_coupon_yeji =$product['sell_price'];
                }
                //收益额  = 转发出去的业绩 - 按照自己价格计算的业绩 
                $shouyi = $coupon_yeji - $from_coupon_yeji  ;
                //增加记录
                $send_insert = [
                    'aid' => aid,
                    'rid' => $record['id'],
                    'tomid' => $tomid,
                    'from_mid' =>$record['mid'],
                    'send_time' => time(),
                    'coupon_yeji' => dd_money_format($coupon_yeji),
                    'from_coupon_yeji' => dd_money_format($from_coupon_yeji),
                    'shouyi' => dd_money_format($shouyi)
                ];
                Db::name('coupon_send')->insert($send_insert);
                $successnum++;
            }
            
            if($successnum == 0) return $this->json(['status'=>0,'msg'=>$errmsg]);
            if($errmsg == '') return $this->json(['status'=>1,'msg'=>'发放成功']);
            if($errmsg != '') return $this->json(['status'=>1,'msg'=>$errmsg]);
        }
    }
    //我的团队
    public function xianxiaCouponTeam(){
        if(getcustom('coupon_xianxia_buy')) {
            $mid = input('mid');
            if (!$mid) {
                $mid = mid;
            }
            $date_start = 0;
            $date_end = 0;
            if (input('date_start') && input('date_end')) {
                $date_start = strtotime(input('date_start'));
                $date_end = strtotime(input('date_end'));
            }
            $checkLevelid = input('checkLevelid') ?: 0;

            $userinfo = Db::name('member')->field('id,nickname,headimg,levelid,pid')->where('aid', aid)->where('id', $mid)->find();
            $userlevel = Db::name('member_level')->where('aid', aid)->where('id', $userinfo['levelid'])->find();

            $downdeep = input('param.st/d');
            $pernum = 20;
            $pagenum = input('post.pagenum');
            $keyword = input('post.keyword');
            $where2 = "1=1";
            if ($keyword) $where2 = "(nickname like '%{$keyword}%' or realname like '%{$keyword}%' or tel like '%{$keyword}%')";
            if ($date_start && $date_end) {
                $where_date = "createtime>=" . $date_start . " and createtime<=" . $date_end;
                if ($where2 == '1=1') {
                    $where2 = $where_date;
                } else {
                    $where2 = $where2 . ' and ' . $where_date;
                }
            }
            if ($checkLevelid) {
                $where_level = 'levelid=' . $checkLevelid;
                if ($where2 == '1=1') {
                    $where2 = $where_level;
                } else {
                    $where2 = $where2 . ' and ' . $where_level;
                }
            }
            if (!$pagenum) $pagenum = 1;
            $deep = 999;
            $downmids = \app\common\Member::getteammids(aid,$mid,$deep);
            $datalist = Db::name('member')->field("id,nickname,headimg,tel,pid,score,from_unixtime(createtime)createtime,levelid")->where('aid', aid)->where('id','in', $downmids)->where($where2)->page($pagenum, $pernum)->order('id desc')->select()->toArray();
            if (!$datalist) $datalist = [];

            foreach ($datalist as $k => $v) {
            
                $level = Db::name('member_level')->where('aid', aid)->where('id', $v['levelid'])->find();
                $datalist[$k]['levelname'] = $level['name'];
                $datalist[$k]['levelsort'] = $level['sort'];
                if ($userlevel['team_showtel'] == 0) {
                    $datalist[$k]['tel'] = '';
                }
            }

            //团队业绩
            $downmids = \app\common\Member::getteammids(aid, $userinfo['id']);
            $userinfo['team_down_total'] = count($downmids);
            $rdata = [];
            $rdata['datalist'] = $datalist;
            $rdata['userinfo'] = $userinfo;
            $rdata['userlevel'] = $userlevel;
            $rdata['st'] = $downdeep;
            return $this->json($rdata);
        }
    }
    //佣金记录 
    public function xianxianCommissionLog(){
        if(getcustom('coupon_xianxia_buy')){
            $this->checklogin();
            $pagenum = input('post.pagenum');
            if(!$pagenum) $pagenum = 1;
            $pernum = 10;
            $where = [];
            $where[] = ['aid','=',aid];
            if(input('param.type') =='from'){
                $where[] = ['tomid','=',$this->member['id']];
            } else{
                $where[] = ['mid','=',$this->member['id']];
            }
            $st = input('param.st',0);
            $where[] = ['status','=',$st];
            
            $count =  Db::name('xianxia_commission_log')->where($where)->count();
            $list = Db::name('xianxia_commission_log')->where($where)->page($pagenum,$pernum)->order('id desc')->select()->toArray();
            foreach($list as $key=>$val){
                $tomember = Db::name('member')->where('id',$val['tomid'])->field('id,nickname,headimg,tel,levelid')->find();
                $tolevelname = Db::name('member_level')->where('id',$tomember['levelid'])->value('name');
                $list[$key]['nickname'] = $tomember['nickname'];
                $list[$key]['headimg'] = $tomember['headimg'];
                $list[$key]['tel'] = $tomember['tel'];
                $list[$key]['levelname'] = $tolevelname;
                $sendmember = Db::name('member')->where('id',$val['mid'])->where('aid',aid)->find();
                $slevelname = Db::name('member_level')->where('id',$sendmember['levelid'])->value('name');
                $list[$key]['s_nickname'] = $sendmember['nickname'];
                $list[$key]['s_headimg'] = $sendmember['headimg'];
                $list[$key]['s_tel'] = $sendmember['tel'];     
                $list[$key]['s_levelname'] = $slevelname;     
                $list[$key]['createtime'] = date('Y-m-d',$val['createtime']);
            }
            
           return $this->json(['status'=>1,'data'=>$list,'count'=>$count,'mid' => $this->member['id']]);
        } 
    }
    //获取线下优惠券和个人信息
    public function getCommissionInfo(){
        if(getcustom('coupon_xianxia_buy')){
            $this->checklogin();
            $id = input('param.id');
            $detail = Db::name('xianxia_commission_log')->where('aid',aid)->where('id',$id)->find();
            $pics = $detail['pics']?explode(',',$detail['pics']):[];
            $objection_pics = $detail['objection_pics']?explode(',',$detail['objection_pics']):[];
            $member = Db::name('member')->where('aid',aid)->where('id',$detail['tomid'])->find();
            $detail = [
                'pics' =>$pics,
                'objection_pics' =>$objection_pics,
                'objection_content' =>$detail['objection_content'],
                'aliaccountname' => $member['aliaccountname']?$member['aliaccountname']:'',
                'aliaccount' => $member['aliaccount']?$member['aliaccount']:'',
                'bankname' => $member['bankname']?$member['bankname']:'',
                'bankaddress' => $member['bankaddress']?$member['bankaddress']:'',
                'bankcarduser' => $member['bankcarduser']?$member['bankcarduser']:'',
                'bankcardnum' => $member['bankcardnum']?$member['bankcardnum']:'',
                'nowmid' =>  $this->member['id'],
                'tomid' => $detail['tomid'],
                'mid' => $detail['mid'],
                'status' => $detail['status'],
                'id' => $detail['id']
            ];
            return $this->json(['status'=>1,'data'=>$detail]);
        }
    }
    //佣金线下打款
    public function giveXianxiaCommission(){
        if(getcustom('coupon_xianxia_buy')){
            $this->checklogin();
            $id = input('param.id');
            $detail = Db::name('xianxia_commission_log')->where('aid',aid)->where('id',$id)->find();
            if(!$detail){
                return $this->json(['status'=>0,'msg' => '记录不存在']);
            }
            $pics_str = input('param.pics');
            $pics = implode(',',$pics_str);
            $update =[
                'pics' => $pics,
                'status' =>1
            ];
            Db::name('xianxia_commission_log')->where('aid',aid)->where('id',$id)->update($update);
            return $this->json(['status'=>1,'msg'=>'提交成功']);
        }
    }
    //确定打款
    public function enterPayment(){
        if(getcustom('coupon_xianxia_buy')){
            $this->checklogin();
            $id = input('param.id');
            $detail = Db::name('xianxia_commission_log')->where('aid',aid)->where('id',$id)->find();
            if(!$detail){
                return $this->json(['status'=>0,'msg' => '记录不存在']);
            }
            Db::name('xianxia_commission_log')->where('aid',aid)->where('id',$id)->update(['status' => 2]);
            return $this->json(['status'=>1,'msg'=>'操作成功']);
        }
    }
    //提交异议
    public function submitObjection(){
        if(getcustom('coupon_xianxia_buy')){
            $this->checklogin();
            $id = input('param.id');
            $detail = Db::name('xianxia_commission_log')->where('aid',aid)->where('id',$id)->find();
            if(!$detail){
                return $this->json(['status'=>0,'msg' => '记录不存在']);
            }
            $pics_str = input('param.pics');
            $pics = implode(',',$pics_str);
            $content = input('param.content');
            $update = [
                'objection_pics' => $pics,
                'objection_content' => $content,
                'status' =>3
            ];
            Db::name('xianxia_commission_log')->where('aid',aid)->where('id',$id)->update($update);
            return $this->json(['status'=>1,'msg'=>'操作成功']);
        }
    }
    public function couponDirectGive(){
	    if(getcustom('coupon_direct_give')){
	        $ids = input('param.ids');
	        $mid = input('param.mid');
	        if(!$ids)return $this->json(['status'=>0,'msg' => '请选择需要赠送的'.t('优惠券')]);
            $give_member = Db::name('member')->where('aid',aid)->where('id',$mid)->find();
            if(!$give_member)return $this->json(['status'=>0,'msg' => '不存在该'.t('会员')]);
            if($mid ==mid)  return $this->json(['status'=>0,'msg' => '不能转赠给自己']);
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['id','in',$ids];
            $where[] = ['mid','=',mid];
            $datalist = Db::name('coupon_record')->where($where)->order('id desc')->select()->toArray();
            if(!$datalist) return $this->json(['status'=>0,'msg'=>'未查询到'.t('优惠券')]);
            $successnum = 0;
            $errmsg = '';
            foreach($datalist as $k=>$record){
                $coupon = Db::name('coupon')->where('aid',aid)->where('id',$record['couponid'])->find();
                if(!$coupon){
                    $errmsg .= '['.$record['couponname'].']已下架 ';
                    continue;
                }
                if($coupon['isgive'] == 0){
                    $errmsg .= '['.$record['couponname'].']未开启转赠 ';
                    continue;
                }
                if($coupon['perlimit'] > 0){
                    $haveget = Db::name('coupon_record')->where('aid',aid)->where('mid',$mid)->where('couponid',$coupon['id'])->count();
                    if($haveget >= $coupon['perlimit']){
                        $errmsg .= '['.$record['couponname'].']每人最多只能获得'.$coupon['perlimit'].'张 ';
                        continue;
                    }
                }

                $gettj = explode(',',$coupon['gettj']);
                if(!in_array('-1',$gettj) && !in_array($give_member['levelid'],$gettj)){ //不是所有人
                    if(count($gettj)==1){
                        $levelname = Db::name('member_level')->where('id',$gettj[0])->value('name');
                        $errmsg .= '['.$record['couponname'].']没有获取权限，仅限'.$levelname.'才能获取';
                        continue;
                    }
                    $errmsg .= '['.$record['couponname'].']该会员没有获取权限 ';
                    continue;
                }
                if($record['from_mid'] > 0) {
                    $errmsg .= '['.$record['couponname'].']已被他人获取了';
                    continue;
                }
                Db::name('coupon_record')->where('aid',aid)->where('id',$record['id'])->update(['mid' => $mid, 'from_mid' => $record['mid'], 'receive_time' => time()]);
                $successnum++;
            }
            if($successnum == 0) return $this->json(['status'=>0,'msg'=>$errmsg]);
            if($errmsg == '') return $this->json(['status'=>1,'msg'=>'赠送成功']);
            if($errmsg != '') return $this->json(['status'=>1,'msg'=>$errmsg]);
        }
    }
    //水票
    public function getDepositCouponList(){
	    if(getcustom('deposit')) {
            $pagenum = input('post.pagenum');
            if (!$pagenum) $pagenum = 1;
            $pernum = 20;

            $where2 = "find_in_set('-1',showtj)";
            if ($this->member) {
                $where2 .= " or find_in_set('" . $this->member['levelid'] . "',showtj)";
                if ($this->member['subscribe'] == 1) {
                    $where2 .= " or find_in_set('0',showtj)";
                }
            }
     
            $where = [];
            $where [] = ['type', '=', 3];
            $where [] = ['dk_type', '=', 1];
            if (input('?param.bid') && input('param.bid') !== '') {
                $bid = input('param.bid');
                $datalist = Db::name('coupon')->where("aid=" . aid . " and tolist=1 and ($where2) and starttime<='" . date('Y-m-d H:i:s') . "' and endtime>='" . date('Y-m-d H:i:s') . "'")->where('bid', $bid)->where($where)->order('sort desc,id desc')->page($pagenum, $pernum)->select()->toArray();
            } else {
                $datalist = Db::name('coupon')->where("aid=" . aid . " and tolist=1 and ($where2) and starttime<='" . date('Y-m-d H:i:s') . "' and endtime>='" . date('Y-m-d H:i:s') . "'")->where($where)->order('sort desc,id desc')->page($pagenum, $pernum)->select()->toArray();
            }

            if (!$datalist) $datalist = [];
            foreach ($datalist as $k => $v) {
                $haveget = 0;
                if ($this->member) {
                    $where_r = [];
                    $where_r[] = ['aid', '=', aid];
                    $where_r[] = ['mid', '=', mid];
                    $where_r[] = ['couponid', '=', $v['id']];

                    $haveget = Db::name('coupon_record')->where($where_r)->count();
                }
                $datalist[$k]['haveget'] = $haveget;
                $datalist[$k]['starttime'] = date('m-d H:i', strtotime($v['starttime']));
                $datalist[$k]['endtime'] = date('m-d H:i', strtotime($v['endtime']));
                $datalist[$k]['type_txt'] = \app\common\Coupon::getCouponTypeTxt($v['type']);
                if ($v['yxqtype'] == 1) {
                    $yxqtime = explode(' ~ ', $v['yxqtime']);
                    $datalist[$k]['yxqdate'] = date('Y-m-d', strtotime($yxqtime[1]));
                } elseif ($v['yxqtype'] == 2) {
                    //领取后x天有效
                    $datalist[$k]['yxqdate'] = date('Y-m-d', time() + 86400 * $v['yxqdate']);
                } elseif ($v['yxqtype'] == 3) {
                    //次日起计算有效期
                    $datalist[$k]['yxqdate'] = date('Y-m-d', strtotime(date('Y-m-d')) + 86400 * ($v['yxqdate'] + 1) - 1);
                } elseif ($v['yxqtype'] == 4) {
                    if (getcustom('coupon_get_assert_time')) {
                        //领取后N天
                        $starttime = time() + $v['yxqdate4_assert'] * 86400;
                        $endtime = $starttime + $v['yxqdate4_expire'] * 86400;
                        $datalist[$k]['yxqdate'] = date('Y-m-d', $endtime);
                    }
                }
                if ($v['bid'] > 0) {
                    $binfo = Db::name('business')->where('aid', aid)->where('id', $v['bid'])->find();
                    $datalist[$k]['bname'] = $binfo['name'];
                }
                if(!$v['pic']){    
                    $productids = explode(',',$v['productids']);
                    $product_pic = Db::name('shop_product')->where('aid',aid)->where('id','in',$productids[0])->value('pic');
                    $datalist[$k]['pic'] = $product_pic;
                }
            }

            return $this->json(['status' => 1, 'data' => $datalist]);
        }
    }

    public function couponTransfer()
    {
        if(getcustom('coupon_transfer')){
            $this->checklogin();
            if(request()->isPost()){
                $type=input('?param.type')?input('param.type'):'more';//类型 more，多id转增 one：同id转增
                $mid = input('?param.mid')?input('param.mid/d'):0;
                if(!$mid ) return $this->json(['status'=>0,'msg'=>'参数错误']);
                //类型 more，多id转增，即直接把对应的id转给对应人员
                if($type == 'more'){
                    $ids = input('?param.ids')?input('param.ids/a'):[];
                    if(!$ids ) return $this->json(['status'=>0,'msg'=>'参数错误']);

                //one：同id转增，可转增多张同类型优惠券
                }else{
                    $id = input('?param.id')?input('param.id/d'):0;
                    if(!$id ) return $this->json(['status'=>0,'msg'=>'参数错误']);
                    $transfernum = input('?param.transfernum')?input('param.transfernum/d'):0;
                    if($transfernum<=0)  return $this->json(['status'=>0,'msg'=>'转增数量错误']);
                }

                $set = Db::name('coupon_set')->where('aid',aid)->where('bid',0)->find();
                if ($set['coupon_transfer'] != 1) {
                    return $this->json(['status'=>0,'msg'=>t('优惠券').'直接转赠未开启']);
                }
                //转赠使用权限
                $gettj = explode(',',$set['coupon_transfer_gettj']);
                if(!in_array('-1',$gettj) && !in_array($this->member['levelid'],$gettj)){ //不是所有人
                    return $this->json(['status'=>0,'msg'=>'您没有权限']);
                }

                $info = Db::name('member')->where('id', $mid)->where('aid', aid)->find();
                if(!$info) return $this->json(['status'=>0,'msg'=>'对方不存在']);
                $rectj = explode(',',$set['coupon_transfer_receivetj']);
                if(!in_array('-1',$rectj) && !in_array($info['levelid'],$rectj)){ //不是所有人
                    return $this->json(['status'=>0,'msg'=>'对方没有接收权限']);
                }
                $user_id = $info['id'];

                if ($user_id == mid) {
                    return $this->json(['status'=>0,'msg'=>'不能转赠给自己']);
                }
                if($set['coupon_transfer_range'] == 1) {
                    //所有上下级
                    $isparent = false;
                    if(in_array($user_id,explode(',',$this->member['path']))){
                        $isparent = true;
                    }
                    if(!$isparent){
                        if(!in_array(mid,explode(',',$info['path']))){
                            return $this->json(['status'=>0,'msg'=>'仅限转赠给上下级'.t('会员')]);
                        }
                    }
                }
                $params = [
                    'transfer_type' => 1,//转增类型 0：默认分享转增 1：直接转增
                    'coupon_transfer' => $set['coupon_transfer']??0,//是开启直接转增
                    'coupon_transfer_infinite' => $set['coupon_transfer_infinite']??0,//是否开启无限转赠
                ];

                //同id转增
                if($type == 'one'){
                    if($transfernum == 1){
                        $ids = [$id];
                    }else{
                        $record = Db::name('coupon_record')->where('id',$id)->where('mid',mid)->where('aid',aid)->find();
                        if(!$record || !$record['couponid']) return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'不存在']);
                        //从最早的优惠券中查找相应数量
                        $ids = Db::name('coupon_record')->where('couponid',$record['couponid'])->where('mid',mid)->where('status',0)->limit($transfernum)->order('id asc')->column('id');
                        if(!$ids)  return $this->json(['status'=>0,'msg'=>'无'.t('优惠券').'可转增']);
                        if(!in_array($id,$ids)){
                            //删除最后一位，添加此优惠券
                            array_pop($ids); array_push($ids, $id);
                        }
                    }
                }
                $res = $this->receiveCoupon2Common(aid,$mid,$this->member,mid,$ids,$params);
                return $this->json($res);
            }
        }
    }

    public function couponhelp(){
        if(getcustom('coupon_help')){
            $this->checklogin();
            $cpid = input('?param.cpid')?input('param.cpid/d'):0;//优惠券ID
            if(!$cpid) return $this->json(['status'=>0,'msg'=>'参数错误']);
            $coupon = Db::name('coupon')->where('id',$cpid)->where('aid',aid)->find();
            if(!$coupon) return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'不存在']);
            if($coupon['help_status'] != 1) return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'未开启助力活动']);

            //查询优惠券助力平台权限
            $helpAuth = true;
            $admin_user = Db::name('admin_user')->where('aid',$coupon['aid'])->where('bid',0)->where('isadmin','>=',1)->where('isadmin','<=',2)->field('auth_type,auth_data')->find();
            if(!$admin_user) $helpAuth = false;
            if($admin_user['auth_type'] !=1){
                $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth)) $helpAuth = false;
            }
            //查询优惠券助力商家权限
            if($helpAuth && $coupon['bid'] != 0){
                $admin_user2 = Db::name('admin_user')->where('aid',$coupon['aid'])->where('bid',$coupon['bid'])->where('isadmin',1)->field('auth_type,auth_data')->find();
                if(!$admin_user2) $helpAuth = false;
                if($admin_user2['auth_type'] !=1){
                    $admin_auth2 = !empty($admin_user2['auth_data'])?json_decode($admin_user2['auth_data'],true):[];
                    if(!in_array('CouponHelpAuth,CouponHelpAuth',$admin_auth2)) $helpAuth = false;
                }
            }
            if(!$helpAuth) return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'未开启助力活动']);

            $coupon['starttimestr'] = strtotime($coupon['starttime']);
            $coupon['endtimestr']  = strtotime($coupon['endtime']);

            if(request()->isPost()){
                $coupon['starttime'] = date('m-d H:i',strtotime($coupon['starttime']));
                $coupon['endtime'] = date('m-d H:i',strtotime($coupon['endtime']));
                $coupon['type_txt'] = \app\common\Coupon::getCouponTypeTxt($coupon['type']);
                if($coupon['yxqtype'] == 1){
                    $yxqtime = explode(' ~ ',$coupon['yxqtime']);
                    $coupon['yxqdate'] = date('Y-m-d',strtotime($yxqtime[1]));
                }elseif($coupon['yxqtype'] == 2){
                    //领取后x天有效
                    $coupon['yxqdate'] = date('Y-m-d',time() + 86400 * $coupon['yxqdate']);
                }elseif($coupon['yxqtype'] == 3){
                    //次日起计算有效期
                    $coupon['yxqdate'] = date('Y-m-d',strtotime(date('Y-m-d')) + 86400 * ($coupon['yxqdate'] + 1) - 1);
                }elseif($coupon['yxqtype'] == 4){
                    if(getcustom('coupon_get_assert_time')){
                        //领取后N天
                        $starttime =time()+ $coupon['yxqdate4_assert']*86400;
                        $endtime =$starttime+ $coupon['yxqdate4_expire']*86400;
                        $coupon['yxqdate'] =date('Y-m-d',$endtime);
                    }
                }
                if($coupon['bid'] > 0){
                    $binfo = Db::name('business')->where('aid',aid)->where('id',$coupon['bid'])->find();
                    $coupon['bname'] = $binfo['name'];
                }

                $chid = input('?param.chid')?input('param.chid/d'):0;//分享活动ID
                if(!$chid) return $this->json(['status'=>0,'msg'=>'参数错误']);
                $help = Db::name('coupon_help')->where('id',$chid)->where('cpid',$cpid)->where('pid',0)->where('aid',aid)->order('id desc')->find();
                if(!$help) return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'助力信息不存在']);
                $help_neednum = $help['help_neednum'];//读取需要好友助力人数，助力过程中会跟随优惠券的设置而变化
                $showcouponpic = false;//是展示获得的优惠券

                //查询助力表
                $helplist = Db::name('coupon_help')->alias('ch')
                    ->join('member m','m.id = ch.mid')
                    ->where('ch.pid',$chid)->where('ch.aid',aid)->group('ch.mid')->field('ch.mid,m.nickname,m.headimg')->select()->toArray();
                $helpnum = count($helplist);//已助力人数
                $neednum = 0;//还需要多少人数
                $helpmsg = $sendcouponmsg = $msg = '';//助力信息、优惠券信息、提示信息

                //是否已助力
                if($help['mid'] != mid ){
                    $friendhelp = Db::name('coupon_help')->where('pid',$chid)->where('mid',mid)->find();
                }
                if($help['status'] == 1){
                    //是否能助力
                    if($help['endtime']>=time()){
                        //其他人助力处理
                        if($help['mid'] != mid && !$friendhelp ){
                            $canhelp = true;//是否能助力
                            //若有好友助力次数限制，则查询好友助力过此优惠券的次数
                            if($coupon['help_friendnum']>0){
                                $num = Db::name('coupon_help')->where('mid',mid)->where('cpid',$cpid)->where('pid','>',0)->count();
                                if($num>=$coupon['help_friendnum']){
                                    $canhelp = false;
                                    $helpmsg = '抱歉，您助力次数已用完';
                                } 
                            }
                            if($canhelp){
                                $friendhelp = [];
                                $friendhelp['aid'] = aid;
                                $friendhelp['bid'] = $help['bid'];
                                $friendhelp['pid'] = $help['id'];
                                $friendhelp['mid'] = mid;
                                $friendhelp['cpid']= $help['cpid'];
                                $friendhelp['createtime'] = time();
                                $friendchid = $friendhelp['id'] = Db::name('coupon_help')->insertGetId($friendhelp);
                                if(!$friendchid)  return $this->json(['status'=>0,'msg'=>'助力失败，请重试']);
                                //增加助力人数
                                //$helplist[] = ['id'=>$friendchid,'mid'=>mid,'nickname'=>$this->member['nickname'],'headimg'=>$this->member['headimg']];
                                $helpnum += 1;
                                $helpmsg = $msg = '助力成功';

                                //给助力者发放优惠券
                                if($coupon['help_friend_couponid']){
                                    $ressend2 = \app\common\Coupon::send(aid,mid,$coupon['help_friend_couponid'],false,0,0,['checkstock'=>false]);
                                    if($ressend2 && $ressend2['status'] == 1){
                                        $hasdata = ['sendcpid'=>$coupon['help_friend_couponid'],'sendcpname'=>$ressend2['coupon']['name'],'sendstatus'=>1,'sendtime'=>time()];
                                        Db::name('coupon_help')->where('id',$friendchid)->update($hasdata);
                                        $friendhelp = array_merge($hasdata);

                                        $sendcouponmsg = '您已获得一张'.$ressend2['coupon']['name'].t('优惠券');
                                        $showcouponpic = true;
                                    }else{
                                        $sendfailreason2 = $ressend2 && $ressend2['msg']?$ressend2['msg']:'发放失败';
                                        Db::name('coupon_help')->where('id',$friendchid)->update(['sendcpid'=>$coupon['help_friend_couponid'],'sendcpname'=>$ressend2['coupon']['name'],'sendstatus'=>-1,'sendtime'=>time(),'sendfailreason'=>$sendfailreason2]);
                                    }
                                }

                                $help_neednum = $coupon['help_neednum'];
                                //标记已助力完成，发放优惠券
                                if($helpnum >= $help_neednum){
                                    $up = Db::name('coupon_help')->where('id',$chid)->where('status',1)->update(['status'=>2,'help_neednum'=>$help_neednum]);
                                    if(!$up) return $this->json(['status'=>0,'msg'=>'操作失败，请重试']);
                                    $help['status'] = 2;

                                    //发放优惠券
                                    $this->dealCouponHelpSend(aid,$help,$helplist);
                                }
                            }
                        }

                        if($help['status'] == 1){
                            $help_neednum = $coupon['help_neednum'];
                            //标记已助力完成，并发放优惠券
                            if($helpnum >= $help_neednum){
                                $up = Db::name('coupon_help')->where('id',$chid)->where('status',1)->update(['status'=>2,'help_neednum'=>$help_neednum]);
                                if(!$up) return $this->json(['status'=>0,'msg'=>'操作失败，请重试']);
                                $help['status'] = 2;

                                //发放优惠券
                                $this->dealCouponHelpSend(aid,$help,$helplist);
                            }
                        }

                    }else{
                        //标记助力失败
                        $up = Db::name('coupon_help')->where('id',$chid)->where('status',1)->where('aid',aid)->update(['status'=>-1]);
                        $help['status'] = -1;
                        $helpmsg = '抱歉，活动已结束';
                    }
                }else if($help['status'] == 2){
                    $helpmsg = '抱歉，活动已结束';
                    if($help['mid'] != mid ){
                        //查询是否助力成功
                        $friendhelp = Db::name('coupon_help')->where('pid',$chid)->where('mid',mid)->find();
                        if($help['endtime'] >= time() && !$friendhelp ){
                            $helpmsg = '助力失败，TA的助力已经满员啦';
                        }
                    }
                }else{
                    $helpmsg = '抱歉，活动已结束';
                }

                if($help['mid'] != mid && $friendhelp){
                    $helpmsg = '助力成功';
                    if($friendhelp['sendstatus'] == 1 && !empty($friendhelp['sendcpname'])){
                        $sendcouponmsg = '您已获得一张'.$friendhelp['sendcpname'].t('优惠券');
                    }
                }

                $help['self'] = false;//是否是发起者
                $help['launchhelp'] = false;//是否可以再次发起助力
                if($help['mid'] == mid){
                    $help['self'] = $help['launchhelp'] = true;
                    if($help['status'] == 1) $help['launchhelp'] = false;
                    //查询会员
                    if($coupon['perlimit'] > 0){
                        $where_r = [];
                        $where_r[] = ['aid','=',aid];
                        $where_r[] = ['mid','=',mid];
                        $where_r[] = ['couponid','=',$coupon['id']];
                        if(getcustom('coupon_buy_give_nolimit')){
                            //排除购买赠送的数量
                            $where_r[] = ['get_way','=',1];
                        }
                        $haveget = Db::name('coupon_record')->where($where_r)->count();
                        if($haveget >= $coupon['perlimit']) $help['launchhelp'] = false;
                    }

                    //查询需要助力的人数
                    if($help['status'] <2){
                        $neednum = $help_neednum - $helpnum;
                        if($neednum>0){
                            $helplist2 = [];
                            $helplist2 = array_pad($helplist2, $neednum, ['id'=>0,'mid'=>0,'nickname'=>'','headimg'=>'']);
                            $helplist = array_merge($helplist,$helplist2);
                        }
                    }
                }

                $rdata = [];
                $rdata['status'] = 1;
                $rdata['coupon'] = $coupon;
                $rdata['help']   = $help;
                $rdata['helplist'] = $helplist?$helplist:[];
                $rdata['helpnum']= $helpnum;
                $rdata['neednum']= $neednum;

                $rdata['helpmsg']= $helpmsg;
                $rdata['sendcouponmsg']= $sendcouponmsg;//优惠券页面信息
                $rdata['showcouponpic']= $showcouponpic;//是否展示获得优惠券
                //$rdata['showcouponpic']= true;//是否展示获得优惠券

                $rdata['friendhelp'] = $friendhelp??[];//好友助力记录

                $rdata['djstime'] = 0;
                if($help['status'] == 1){
                    $rdata['djstime'] = $help['endtime'] - time();
                    if($rdata['djstime']<0) $rdata['djstime'] = 0;
                }
                $rdata['chid']= $chid;
                $rdata['msg'] = $msg;
                return $this->json($rdata);
            }else{
                $newstatus = input('?param.newstatus')?input('param.newstatus'):0;//发起新的助力 0 否 1 是
                //查询最新的助力活动
                $help = Db::name('coupon_help')->where('mid',mid)->where('cpid',$cpid)->where('pid',0)->order('id desc')->find();
                if($help){
                    if($help['status'] == 1){
                        if($newstatus) return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'存在未完成的助力，不能重新发放']);
                        $newstatus = 0;
                    }
                    $chid = $help['id'];
                    if($newstatus == 1) $chid = 0;
                }else{
                    $newstatus = 1;
                }
                if($newstatus){
                    if($coupon['starttimestr']>time()){
                        return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'助力活动未开启']);
                    }
                    if(time()>$coupon['endtimestr'] || $coupon['help_validtime']<=0){
                        return $this->json(['status'=>0,'msg'=>'该'.t('优惠券').'助力活动已结束']);
                    }

                    if($coupon['perlimit'] > 0){
                        $where_r = [];
                        $where_r[] = ['aid','=',aid];
                        $where_r[] = ['mid','=',mid];
                        $where_r[] = ['couponid','=',$coupon['id']];
                        if(getcustom('coupon_buy_give_nolimit')){
                            //排除购买赠送的数量
                            $where_r[] = ['get_way','=',1];
                        }
                        $haveget = Db::name('coupon_record')->where($where_r)->count();
                        if($haveget >= $coupon['perlimit']) return $this->json(['status'=>0,'msg'=>'抱歉，该'.t('优惠券').'该您已获得过了']);
                    }

                    $data = [];
                    $data['aid'] = aid;
                    $data['bid'] = $coupon['bid'];
                    $data['mid'] = mid;
                    $data['cpid']= $cpid;
                    $data['status'] = 1;
                    $data['help_neednum'] = $coupon['help_neednum'];
                    $data['endtime'] = time()+$coupon['help_validtime']*3600;
                    $data['createtime'] = time();
                    $chid = Db::name('coupon_help')->insertGetId($data);
                    if(!$chid)  return $this->json(['status'=>0,'msg'=>'操作失败']);
                }
                return $this->json(['status'=>1,'msg'=>'','chid'=>$chid]);
            }
        }
    }

    private function dealCouponHelpSend($aid,$help,$helplist){
        if(getcustom('coupon_help')){
            //给发起者发放优惠券
            $ressend = \app\common\Coupon::send($aid,$help['mid'],$help['cpid'],false,0,0,['checkstock'=>false]);
            if($ressend && $ressend['status'] == 1){
                Db::name('coupon_help')->where('id',$help['id'])->where('status',1)->update(['sendcpid'=>$help['cpid'],'sendcpname'=>$ressend['coupon']['name'],'sendstatus'=>1,'sendtime'=>time()]);
            }else{
                $sendfailreason = $ressend && $ressend['msg']?$ressend['msg']:'发放失败';
                Db::name('coupon_help')->where('id',$help['id'])->where('status',1)->update(['sendcpid'=>$help['cpid'],'sendcpname'=>$ressend['coupon']['name'],'sendstatus'=>-1,'sendtime'=>time(),'sendfailreason'=>$sendfailreason]);
            }
        }
    }
}