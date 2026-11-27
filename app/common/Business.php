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
class Business
{
	//加余额
	public static function addmoney($aid,$bid,$money,$remark,$addparentcommission=false,$type='',$ordernum='',$params=[]){
		//分佣
		if($addparentcommission){
			if(getcustom('business_agent')){
                if(isset($params['business_lirun'])){
                    $business_lirun = $params['business_lirun'];
                }else{
                    $business_lirun = 0;
                }
				self::addparentcommission2($aid,$bid,$money,$params['platformMoney'],$business_lirun,$params['total_tiedan_price']??0,$ordernum??'');
			}else{
				if($money > 0){
					self::addparentcommission($aid,$bid,$money);
				}
			}
		}

		if($money==0) return ;
		$business = Db::name('business')->where('aid',$aid)->where('id',$bid)->lock(true)->find();
		if(!$business) return ['status'=>0,'msg'=>'商家不存在'];

		$after = $business['money'] + $money;
		if($type == 'withdraw' && $after<0){
            return ['status'=>0,'msg'=>'余额不足'];
        }
		Db::name('business')->where('aid',$aid)->where('id',$bid)->inc('money',$money)->update();

		$data = [];
		$data['aid'] = $aid;
		$data['bid'] = $bid;
		$data['money'] = $money;
		$data['after'] = $after;
		$data['createtime'] = time();
		$data['remark'] = $remark;
		$data['type'] = $type;
        $data['ordernum'] = $ordernum;
		Db::name('business_moneylog')->insert($data);
		return ['status'=>1,'msg'=>''];
	}
	//加积分
	public static function addscore($aid,$bid,$score,$remark,$addplat=0){
		if($score==0) return ['status'=>0,'msg'=>''];
		$business = Db::name('business')->where('aid',$aid)->where('id',$bid)->find();
		if(!$business) return ['status'=>0,'msg'=>'商家不存在'];
		if($score < 0 && $business['score'] < -$score){
			$business_selfscore_minus = $business['business_selfscore_minus'];
			if($business_selfscore_minus == -1){
				$bset = getBusinessSysset($aid);
				$business_selfscore_minus = $bset['business_selfscore_minus'];
			}
			if($business_selfscore_minus == 0 ) return ['status'=>0,'msg'=>'商家'.t('积分').'不足'];
		}
		Db::name('business')->where('aid',$aid)->where('id',$bid)->inc('score',$score)->update();
		
		$data = [];
		$data['aid'] = $aid;
		$data['bid'] = $bid;
		$data['score'] = $score;
		$data['after'] = $business['score'] + $score;
		$data['createtime'] = time();
		$data['remark'] = $remark;
		Db::name('business_scorelog')->insert($data);

		if($addplat){
			Db::name('admin')->where('id',$aid)->inc('score',-$score)->update();
			$data = [];
			$data['aid'] = $aid;
			$data['score'] = -$score;
			$data['after'] = Db::name('admin')->where('id',$aid)->value('score');
			$data['createtime'] = time();
			if($score > 0){
				$data['remark'] = '给商家'.$business['name'].'加'.t('积分');
			}else{
				$data['remark'] = '商家'.$business['name'].'花费'.t('积分');
			}
			Db::name('admin_scorelog')->insert($data);
		}

		return ['status'=>1,'msg'=>''];
	}

	//加会员积分
	public static function addmemberscore($aid,$bid,$mid,$score,$remark,$decbscore=1){
		if($score==0) return ;
		$business = Db::name('business')->where('aid',$aid)->where('id',$bid)->find();
		if(!$business) return ['status'=>0,'msg'=>'商家不存在'];
		$member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
		if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
		$bset = getBusinessSysset($aid);
		if(getcustom('business_score') && $bset['business_selfscore'] == 1 && $bset['business_selfscore2'] == 1){
			$memberscore = 0;
			$memberscoreinfo = Db::name('business_memberscore')->where('aid',$aid)->where('bid',$bid)->where('mid',$mid)->find();
			if($memberscoreinfo) $memberscore = $memberscoreinfo['score'];
			if($score < 0 && $memberscore < -$score){
				return ['status'=>0,'msg'=>t('积分').'不足'];
			}
			if($decbscore == 1){
				if($score > 0){
					$rs = self::addscore($aid,$bid,-$score,'给'.t('用户').$member['nickname'].'加'.t('积分'));
				}else{
					$rs = self::addscore($aid,$bid,-$score,t('用户').$member['nickname'].'花费'.t('积分'));
				}
				if($rs['status'] == 0) return $rs;
			}
			Db::name('member')->where('aid',$aid)->where('id',$mid)->inc('bscore',$score)->update();

			if(!$memberscoreinfo){
				Db::name('business_memberscore')->insert(['aid'=>$aid,'bid'=>$bid,'mid'=>$mid,'score'=>$score]);
			}else{
				Db::name('business_memberscore')->where('id',$memberscoreinfo['id'])->inc('score',$score)->update();
			}
		}else{
			if($decbscore == 1){
				if($score > 0){
					$rs = self::addscore($aid,$bid,-$score,'给'.t('用户').$member['nickname'].'加'.t('积分'));
				}else{
					$rs = self::addscore($aid,$bid,-$score,t('用户').$member['nickname'].'花费'.t('积分'));
				}
				if($rs['status'] == 0) return $rs;
			}
			$rs = \app\common\Member::addscore($aid,$mid,$score,$remark,'',$bid);
			if($rs['status'] == 0) return $rs;
		}

		$data = [];
		$data['aid'] = $aid;
		$data['bid'] = $bid;
		$data['mid'] = $mid;
		$data['score'] = $score;
		$data['after'] = ($memberscoreinfo ? $memberscoreinfo['score'] : 0) + $score;
		$data['createtime'] = time();
		$data['remark'] = $remark;
		Db::name('business_member_scorelog')->insert($data);
		return ['status'=>1,'msg'=>''];
	}

	public static function addparentcommission($aid,$bid,$money){
		$bset = getBusinessSysset($aid);
		if($bset['parentcommission'] > 0){
			$business = Db::name('business')->where('id',$bid)->find();
			$buser = Db::name('admin_user')->where('aid',$aid)->where('bid',$bid)->where('isadmin',1)->find();
			if($buser && $buser['mid']){
				$member = Db::name('member')->where('id',$buser['mid'])->find();
                if(getcustom('business_agent_referrer_independent')){
                    //商户推荐人关系独立
                    if($bset['referrer_independent'] == 1 && $business['recommend_type'] == 2){
                        $buiness_pid = Db::name('business_referrer_independent')->where('aid',$aid)->where('bid',$bid)->value('mid');
                        if($buiness_pid){
                            $member['pid'] = $buiness_pid;
                        }
                    }
                }
				if($member && $member['pid']){
					$commission = round($money * $bset['parentcommission'] * 0.01,2);
					if($commission > 0){
						if(getcustom('shoptongji3')){ //商家推荐商家提成
							$isadminuser = Db::name('admin_user')->where('aid',$aid)->where('bid','>',0)->where('mid',$member['pid'])->where('isadmin',1)->find();
							if($isadminuser && $isadminuser['bid'] != $bid){
								\app\common\Business::addmoney($aid,$isadminuser['bid'],$commission,'商户['.$business['name'].']营业提成');
							}
						}else{
							\app\common\Member::addcommission($aid,$member['pid'],$member['id'],$commission,'商户['.$business['name'].']营业提成');
						}
					}
				}
			}
		}
	}
    //todo 收银台退款 扣除佣金
	public static function addparentcommission2($aid,$bid,$businessMoney,$platformMoney=0,$business_lirun=0,$total_tiedan_price=0,$ordernum=''){
        $independent = 0; //商户独立推荐关系
        if (getcustom('business_agent_referrer_independent')) {
            $independent = getBusinessSysset($aid, 'referrer_independent') ?: 0;
        }
        $business_agent_send_type = 0;//佣金发放方式 0直接进入佣金钱包 1进入消费返现
        if (getcustom('yx_xiaofei_cashback',$aid)) {
            $business_agent_send_type = Db::name('xiaofei_cashback_sysset')->where('aid', $aid)->value('business_agent_send_type') ?: 0;
        }
	    if(getcustom('business_agent')){
           $businessField = 'id,name';
           if($independent == 1){
               $businessField .= ',recommend_type';
           }
           $business = Db::name('business')->where('id',$bid)->field($businessField)->find();
			if($business){
				$buser = Db::name('admin_user')->where('aid',$aid)->where('bid',$bid)->where('isadmin',1)->find();
				if($buser && $buser['mid']){
					$member = Db::name('member')->where('id',$buser['mid'])->field('id,pid,levelid')->find();
                    if($independent == 1 && isset($business['recommend_type']) && $business['recommend_type'] == 2){
                        $business_pid = Db::name('business_referrer_independent')->where('aid',$aid)->where('bid',$bid)->value('mid');
                        if($business_pid){
                            $member['pid'] = $business_pid;
                        }
                    }
					if($member && $member['pid']){
	                    $money = $businessMoney;
                        $admin_set = getAdminSet($aid);
                        if(getcustom('gufeng_waimao_custom',$aid)){
                            if(empty($admin_set['tiedan_fenxiao_status'])){
                                //未开启贴单费分销
                                $total_tiedan_price = 0;
                            }
                        }
	                    //推荐商家结算方式：0按结算金额,1按平台抽成金额，2按利润进行结算
	                    if($admin_set['tjbusiness_jiesuan_type'] == 1){
	                        $money = $platformMoney;
	                    }
	                    if($admin_set['tjbusiness_jiesuan_type'] == 2){
	                        $money = $business_lirun >= 0 ? $business_lirun : 0;
	                    }
	                    if($money<=0) return;

						//查询上级信息
						$parent = Db::name('member')->where('id',$member['pid'])->where('aid',$aid)->field('id,pid,levelid')->find();
						if($parent){
							//查询上级等级信息
							$plevel = Db::name('member_level')->where('id',$parent['levelid'])->where('can_agent','>',0)->where('aid',$aid)->field('business_zt_ratio')->find();
							if($plevel && $plevel['business_zt_ratio']>0){
								//发直推商家分成
								$parentcommission = round($money * $plevel['business_zt_ratio'] * 0.01,2);
								if($parentcommission > 0){
                                    if($business_agent_send_type==0){
                                        //直接发放佣金
                                        \app\common\Member::addcommission($aid,$member['pid'],$member['id'],$parentcommission,'商户['.$business['name'].']营业提成',0,'business_agent');
                                    }
									if($business_agent_send_type==1){
                                        //进入消费返现
										\app\custom\yingxiao\XiaofeiCashbackCustom::cashbackAddup($aid,$member['pid'],0,$parentcommission,'商户['.$business['name'].']营业提成');
									}
								}
                                if(getcustom('gufeng_waimao_custom',$aid) && $admin_set['tiedan_fenxiao_status']==1){
                                    $parentcommission_tiedan = round($total_tiedan_price * $plevel['business_zt_ratio'] * 0.01,2);
                                    if($parentcommission_tiedan > 0){
                                        \app\common\Member::addcommission($aid,$member['pid'],$member['id'],$parentcommission_tiedan,'商户['.$business['name'].'],订单号'.$ordernum.'营业'.t('贴单费',$aid).'提成',0,'business_agent_tiedan');
                                    }
                                }
							}
							if($parent['pid']>0 ){
								//查询上上级信息
								$parent2 = Db::name('member')->where('id',$parent['pid'])->where('aid',$aid)->field('id,levelid')->find();
								if($parent2){
									//查询上上级等级信息
									$plevel2 = Db::name('member_level')->where('id',$parent2['levelid'])->where('can_agent','>',0)->where('aid',$aid)->field('business_jt_ratio')->find();
									if($plevel2 && $plevel2['business_jt_ratio']>0){
										//发间推商家分成
										$parent2commission = round($money * $plevel2['business_jt_ratio'] * 0.01,2);
										if($parent2commission > 0){
                                            if($business_agent_send_type==0) {
                                                //直接发放佣金
                                                \app\common\Member::addcommission($aid, $parent['pid'], $member['id'], $parent2commission, '商户[' . $business['name'] . ']营业间推提成', 0, 'business_agent');
                                            }
                                            if($business_agent_send_type==1) {
                                                //进入消费返现
                                                \app\custom\yingxiao\XiaofeiCashbackCustom::cashbackAddup($aid,$parent['pid'],0,$parent2commission,'商户['.$business['name'].']营业间推提成');
                                            }
										}

                                        if(getcustom('gufeng_waimao_custom',$aid) && $admin_set['tiedan_fenxiao_status']==1){
                                            $parent2commission_tiedan = round($total_tiedan_price * $plevel2['business_jt_ratio'] * 0.01,2);
                                            if($parent2commission_tiedan > 0){
                                                \app\common\Member::addcommission($aid,$parent['pid'],$member['id'],$parent2commission_tiedan,'商户['.$business['name'].'],订单号'.$ordernum.'营业'.t('贴单费',$aid).'间推提成',0,'business_agent_tiedan');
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
	}

    public static function update_expire_status(){
        Db::name('business')->where('status',1)->where('endtime','>',0)->where('endtime','<', time())->update(['status'=>-1]);
    }

    public static function updateDeposit($aid,$bid,$money,$remark,$type='',$ordernum='')
    {
        if(getcustom('business_deposit')){
            if($money==0) return ;
            $business = Db::name('business')->where('aid',$aid)->where('id',$bid)->find();
            if(!$business) return ['status'=>0,'msg'=>'商家不存在'];
            Db::name('business')->where('aid',$aid)->where('id',$bid)->inc('deposit',$money)->update();

            $data = [];
            $data['aid'] = $aid;
            $data['bid'] = $bid;
            $data['money'] = $money;
            $data['after'] = $business['deposit'] + $money;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['type'] = $type;
            $data['ordernum'] = $ordernum;
            Db::name('business_depositlog')->insert($data);

            return ['status'=>1,'msg'=>''];
        }
    }

    public static function getUserAgentBids($aid,$user=[]){
        if(getcustom('user_area_agent') && $user['isadmin']==3) {
            $agentLevel = [
                '1' => [
                    'user_field' => 'agent_province',
                    'business_field' => 'province',
                ],
                '2' => [
                    'user_field' => 'agent_province',
                    'business_field' => 'province',
                ],
                '3' => [
                    'user_field' => 'agent_province',
                    'business_field' => 'province',
                ],
            ];
            $where = [];
            $where[] = ['aid','=',$aid];
            if($user['agent_level']>0){
                if ($user['agent_level'] > 0 ) {
                    $where[] = ['province','=',$user['agent_province']];
                }
                if ($user['agent_level'] > 1 ) {
                    $where[] = ['city','=',$user['agent_city']];
                }
                if ($user['agent_level'] > 2 ) {
                    $where[] = ['area','=',$user['agent_area']];
                }
                $areaBids = Db::name('business')->where($where)->column('id');
                $areaBids[] = 0;//平台
            }else{
                $areaBids = [0];
            }
            return $areaBids;
        }
    }


	//加销售额度
	public static function addsalesquota($aid,$bid,$money,$remark,$orderid){
		if($money==0) return ;
		$business = Db::name('business')->where('aid',$aid)->where('id',$bid)->find();
		if(!$business) return ['status'=>0,'msg'=>'商家不存在'];
		Db::name('business')->where('aid',$aid)->where('id',$bid)->inc('total_sales_quota',$money)->update();
		
		$data = [];
		$data['aid'] = $aid;
		$data['bid'] = $bid;
		$data['money'] = $money;
		$data['after'] = $business['total_sales_quota'] + $money;
		$data['createtime'] = time();
		$data['remark'] = $remark;
        $data['orderid'] = $orderid;
		Db::name('business_salesquota_log')->insert($data);
		return ['status'=>1,'msg'=>''];
	}


    public static function totalTurnover($aid, $bid)
    {
        //店铺总销售额   包含订单、买单
        $total = 0;
        $total += Db::name("maidan_order")->where('aid', $aid)->where('bid', $bid)->where('status', 1)->sum('money');
        $total += Db::name("lucky_collage_order")->where('aid', $aid)->where('bid', $bid)->where('status', 'in', [1, 2, 3])->sum('totalprice');
        $total += Db::name("collage_order")->where('aid', $aid)->where('bid', $bid)->where('status', 'in', [1, 2, 3])->sum('totalprice');
        $total += Db::name("kanjia_order")->where('aid', $aid)->where('bid', $bid)->where('status', 'in', [1, 2, 3])->sum('totalprice');
        $total += Db::name("shop_order")->where('aid', $aid)->where('bid', $bid)->where('status', 'in', [1, 2, 3])->sum('totalprice');
        $total += Db::name("tuangou_order")->where('aid', $aid)->where('bid', $bid)->where('status', 'in', [1, 2, 3])->sum('totalprice');
        $total += Db::name("seckill_order")->where('aid', $aid)->where('bid', $bid)->where('status', 'in', [1, 2, 3])->sum('totalprice');
        return round($total, 2);
    }


    //获取管理员所管理的商户id集合
    public static function get_auth_bids($user){
        if(getcustom('user_auth_province',$user['aid'])){
            $where = 'all';
            $bids = 'all';
            //管理员省市权限
            if($user['isadmin']!=1 && $user['provinces']){
                $bids = [];
                $where = [];
                $city_arr = [];
                $province_arr = [];
                $county_arr = [];
                $regionlist = explode('];',$user['provinces']);
                foreach($regionlist as $j=>$regiondata){
                    if(!$regiondata) continue;
                    $regiondata = explode('[',$regiondata);
                    $province = $regiondata[0];
                    $citys = explode(',',$regiondata[1]);
                    foreach($citys as $city_str){
                        $city_str_arr = explode('|',$city_str);
                        $city = $city_str_arr[0];
                        $county_str = $city_str_arr[1];
                        $county_arr = [];
                        if($county_str!='全部县区' && !empty($county_str)){
                            $county_arr = explode('-',$county_str);
                        }
                        $map = [];
                        $map[] = ['aid','=',$user['aid']];
                        $map[] = ['province','=',$province];
                        $map[] = ['city','=',$city];
                        if($county_arr){
                            $map[] = ['district','in',$county_arr];
                        }
                        $area_bids = Db::name('business')->where($map)->column('id');
                        $bids = array_merge($bids,$area_bids);
                    }
                    $city_arr = array_merge($city_arr,$citys);
                    array_push($province_arr,$regiondata[0]);
                }
                //$bids = Db::name('business')->where('aid',$user['aid'])->where('province','in',$province_arr)->where('city','in',$city_arr)->column('id');
                if(!$bids){
                    $bids = ['-1'];
                }
            }
            return $bids;
        }
    }

    //商户押金操作
    public static function addDeposit($aid,$bid,$money=0,$deposit_id=0,$remark='',$type='shop'){
	    if(getcustom('deposit') && getcustom('deposit_business')){
            if($money==0) return ;
            $business = Db::name('business')->where('aid',$aid)->where('id',$bid)->lock(true)->find();
            if(!$business) return ['status'=>0,'msg'=>'商家不存在'];
            $after = $business['deposit_money'] + $money;
            Db::name('business')->where('aid',$aid)->where('id',$bid)->inc('deposit_money',$money)->update();
            $deposit_name = Db::name('deposit')->where('aid',$aid)->where('id',$deposit_id)->value('name');

            $data = [];
            $data['aid'] = $aid;
            $data['bid'] = $bid;
            $data['name'] = $deposit_name??'';
            $data['deposit_id'] = $deposit_id;
            $data['money'] = $money;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['type'] = $money<0?1:0;
          
            Db::name('business_deposit_log')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }


    //添加商户默认数据
    public static function addDefaultData($aid,$bid){
        //暂时只有分类，后续有需求可以继续加,前台的ApiBusiness/apply、后台的Business/edit 会调用这里
        Db::name('shop_category2')->insertGetId(['aid'=>$aid,'bid'=>$bid,'name'=>'分类一','pic'=>PRE_URL.'/static/imgsrc/picture-1.jpg']);
        Db::name('shop_category2')->insertGetId(['aid'=>$aid,'bid'=>$bid,'name'=>'分类二','pic'=>PRE_URL.'/static/imgsrc/picture-2.jpg']);
        Db::name('shop_category2')->insertGetId(['aid'=>$aid,'bid'=>$bid,'name'=>'分类三','pic'=>PRE_URL.'/static/imgsrc/picture-3.jpg']);
    }

    //获取管理员推荐店铺
    //bshowtype 类型 2： 仅读取bid>0的数据 'all'：默认读取bid>=0的数据
    public static function getUserTjBids($aid,$user=[],$bshowtype='all',$bids=[]){
        if(getcustom('admin_user_business_range') ){
            //管理员是平台管理员，且不是主账号，读取商户查看范围
            if($user && $user['bid'] == 0 && $user['isadmin'] == 0){
            	$hasBusinessRangeAuth = true;//平台权限
	            $admin_user = Db::name('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
	            if($admin_user){
	                if($admin_user['auth_type'] !=1 ){
	                    $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
	                    if(!in_array('AdminUserBusinessRange,AdminUserBusinessRange',$admin_auth)){
	                        $hasBusinessRangeAuth = false;
	                    }
	                }
	            }
	            if(!$hasBusinessRangeAuth) return [];

                $business_range_type = $user['business_range_type']??0;
                if($user['groupid'] && $user['groupid']>0){
                    $group = Db::name('admin_user_group')->where('id',$user['groupid'])->find();
                    $business_range_type = $group?$group['business_range_type']:0;
                }
                //若限制仅推荐店铺，则读取管理员相关店铺
                if($business_range_type == 1){
                	if($bshowtype == 'all'){
		        		if(!in_array(0, $bids)) $bids[] = 0;
		        	}
                    if($user['mid']>0){
                    	//查询自己的店铺
                    	$selfbusiness = Db::name('business')->where('mid',$user['mid'])->field('id')->find();
                    	if($selfbusiness && !in_array($selfbusiness['id'],$bids)) $bids[] = $selfbusiness['id'];

                    	//查询商户设置
                    	$set = getBusinessSysset($aid);
                    	//兼容business_agent_referrer_independent定制2026.03.19
                        $referrer_independent = 0;
                        if(getcustom('business_agent_referrer_independent')){
                            $referrer_independent = $set['referrer_independent']??0;
                        }

                        //需要查询会员推荐关系和独立推荐关系
                        if($referrer_independent == 1){
                            //独立推荐关系
                            $bids2 = Db::name('business')->alias('b')
                                ->join('business_referrer_independent bri','bri.bid = b.id')
                                ->where('b.recommend_type',2)->where('bri.mid',$user['mid'])->group('b.id')->column('b.id');
                            if($bids2){
                                if($bids){
                                    $bids = array_merge($bids,$bids2);
                                }else{
                                    $bids = $bids2;
                                }
                            }
                        }
                        //会员推荐关系
                        $bids3 = Db::name('business')->alias('b')
                            ->join('member m','m.id = b.mid')
                            ->where('m.pid',$user['mid']);
                        if($referrer_independent == 1){
                           $bids3 = $bids3->where('b.recommend_type',1);
                        }
                        $bids3 = $bids3->group('b.id')->column('b.id');
                        if($bids3){
                            if($bids){
                                $bids = array_merge($bids,$bids3);
                            }else{
                                $bids = $bids3;
                            }
                        }
                        if(!$bids) $bids = [-2];
                    }else{
                        $bids = [-2];
                    }
                }
            }
            return $bids;
        }
    }

    //加仓储费
    public static function add_store_money($aid,$bid,$money,$proid,$ggid,$price,$stock,$remark=''){
        if(getcustom('gufeng_waimao_custom',$aid)){
            $member = Db::name('business')->where('aid',$aid)->where('id',$bid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>'商户不存在'];

            $money_weishu = 4;

            $money = dd_money_format($money,$money_weishu);
            $after = bcadd($member['store_money'], $money, $money_weishu);
            //减后 余额为负数的情况
            if($after < 0 && $money < 0){
                //return ['status'=>0,'msg'=>'商户余额不足'];
            }
            Db::name('business')->where('aid',$aid)->where('id',$bid)->update(['store_money'=>$after]);

            $data = [];
            $data['aid'] = $aid;
            $data['bid'] = $bid;
            $data['proid'] = $proid;
            $data['ggid'] = $ggid;
            $data['money'] = $money;
            $data['price'] = $price;
            $data['stock'] = $stock;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['uid'] = defined('uid') && !empty(uid)?uid:0;
            $log_id = Db::name('business_storemoney_log')->insertGetId($data);

            return ['status'=>1,'msg'=>''];
        }
    }
    //仓储费不足提醒
    public function tmpl_storemoney_warning($aid,$business,$store_money,$remain_money){
        if(getcustom('gufeng_waimao_custom',$aid)){
            $remark = t('仓储费').'不足提醒';
            $tmplcontent = [];
            $tmplcontent['first'] = '您的'.t('仓储费').'发生变动，变动金额：'.$store_money;
            $tmplcontent['remark'] = '请及时充值~';
            $tmplcontent['keyword1'] = date('Y-m-d H:i'); //变动时间
            $tmplcontent['keyword2'] = '请及时充值';  //变动类型
            $tmplcontent['keyword3'] = (string) round($store_money,2);  //变动金额
            $tmplcontent['keyword4'] = (string) round($remain_money,2);  //当前余额
            $tmplcontentNew = [];
            $tmplcontentNew['thing2'] = str_replace(',','',mb_substr($remark,0,5));//消费项目
            $tmplcontentNew['amount3'] = round($store_money,2);//消费金额
            $tmplcontentNew['amount4'] = round($remain_money,2);//卡内余额
            $tmplcontentNew['time6'] = date('Y-m-d H:i'); //变动时间
            \app\common\Wechat::sendhttmpl($aid,$business['id'],'tmpl_moneychange',$tmplcontent,m_url('adminExt/storemoney/rechargestoremoney', $business['aid']),0,$tmplcontentNew);

            $info = [];
            $info['title'] = t('仓储费').'不足提醒';
            $info['content'] = t('仓储费').'当前剩余'.$store_money.'，请及时充值';
            $info['createtime'] = time();
            $info['type'] = 1;

            $userlist = Db::name('admin_user')->field('id,aid,bid')->where('aid',$aid)->where('bid','=', $business['id'])->where('status',1)->select()->toArray();

            foreach($userlist as $user){
                $info['aid'] = $user['aid'];
                $info['bid'] = $user['bid'];
                $info['uid'] = $user['id'];
                Db::name('admin_notice')->insert($info);
            }
        }
        return true;
    }
    //每日凌晨定时扣除商户产品仓储费用
    public static function dec_store_money($aid){
        if(getcustom('gufeng_waimao_custom',$aid)){
            $money_weishu = 4;
            $independent = 0; //商户独立推荐关系
            if (getcustom('business_agent_referrer_independent')) {
                $independent = getBusinessSysset($aid, 'referrer_independent') ?: 0;
            }
            $gglist = Db::name('shop_guige')
                ->alias('gg')
                ->join('shop_product p','p.id = gg.proid')
                ->where('gg.aid',$aid)
                ->where('p.bid','>',0)
                ->where('gg.stock','>',0)
                ->where('gg.store_money','>',0)
                ->field('gg.*,p.bid')
                ->select()->toArray();
            $field = 'id,mid,name,store_money,storemoney_commisison_status';
            if($independent == 1){
                $field .= ',recommend_type';
            }
            $blist = Db::name('business')->where('aid',$aid)->column($field,'id');
            $buser_arr = Db::name('admin_user')->where('aid',$aid)->where('isadmin',1)->column('mid','bid');
            $level_list = Db::name('member_level')->where('aid',$aid)->column('id,name,business_zt_ratio,business_jt_ratio','id');
            $storemoney_fenxiao_status = getAdminSet($aid, 'storemoney_fenxiao_status');
            foreach($gglist as $gg){
                $store_money = bcmul($gg['store_money'],$gg['stock'],$money_weishu);
                if($store_money<=0){
                    continue;
                }
                //扣除商户产品仓储费用
                //dump('产品ID'.$gg['proid'].'-仓储费'.$gg['store_money'].'*库存'.$gg['stock'].'='.$store_money);
                $res = self::add_store_money($aid,$gg['bid'],-$store_money,$gg['proid'],$gg['id'],$gg['store_money'],$gg['stock']);
                //计算仓储费佣金
                $bid = $gg['bid'];
                $business = $blist[$bid]??0;
                $mid = $buser_arr[$bid]??0;
                //dump($bid.'=>'.$mid);
                if(empty($mid)){
                    continue;
                }
                $member = Db::name('member')->where('id',$mid)->field('id,pid,levelid')->find();
                if($business['recommend_type'] == 2){
                    $business_pid = Db::name('business_referrer_independent')->where('aid',$aid)->where('bid',$bid)->value('mid');
                    if($business_pid){
                        $member['pid'] = $business_pid;
                    }
                }
                //dump($member['pid']);
                if($member && $member['pid'] && $storemoney_fenxiao_status==1 && $business['storemoney_commisison_status']==1){
                    //查询上级信息
                    $parent = Db::name('member')->where('id',$member['pid'])->where('aid',$aid)->field('id,pid,levelid')->find();
                    if(!$parent){
                        continue;
                    }
                    //查询上级等级信息
                    $plevel = $level_list[$parent['levelid']]??0;
                    if($plevel && $plevel['business_zt_ratio']>0){
                        //发直推商家分成
                        $parentcommission = round($store_money * $plevel['business_zt_ratio'] * 0.01,2);
                        if($parentcommission > 0){
                            $remark = '商户['.$business['name'].']'.t('仓储费',$aid).'提成';
                            self::add_store_money_commission($aid,$member['pid'],$parentcommission,$member['id'],$bid,$gg['proid'],$gg['id'],$gg['store_money'],$gg['stock'],$remark);
                        }
                    }
                    if($parent['pid']>0 ){
                        //查询上上级信息
                        $parent2 = Db::name('member')->where('id',$parent['pid'])->where('aid',$aid)->field('id,levelid')->find();
                        if($parent2){
                            //查询上上级等级信息
                            $plevel2 = $level_list[$parent2['levelid']]??0;
                            if($plevel2 && $plevel2['business_jt_ratio']>0){
                                //发间推商家分成
                                $parent2commission = round($store_money * $plevel2['business_jt_ratio'] * 0.01,2);
                                if($parent2commission > 0){
                                    $remark = '商户['.$business['name'].']'.t('仓储费',$aid).'提成';
                                    self::add_store_money_commission($aid,$parent['pid'],$parent2commission,$member['id'],$bid,$gg['proid'],$gg['id'],$gg['store_money'],$gg['stock'],$remark);
                                }
                            }
                        }
                    }
                }
            }

            //扣除仓储费后余额不足提醒
            $storemoney_warning_num = getShopSet($aid,'storemoney_warning_num');
            if($storemoney_warning_num > 0){
                foreach($blist as $bid=>$business){
                    $old_money = $business['store_money'];
                    $new_money = Db::name('business')->where('aid',$aid)->where('id',$bid)->value('store_money');
                    $dec_money = bcsub($old_money, $new_money, $money_weishu);
                    if($new_money <= $storemoney_warning_num && abs($dec_money) > 0){
                        self::tmpl_storemoney_warning($aid,$business,-abs($dec_money),$new_money);
                    }
                }
            }

        }

    }
    //增加仓储费佣金明细
    public static function add_store_money_commission($aid,$mid,$commission,$bmid,$bid,$proid,$ggid,$price,$stock,$remark=''){
        if(getcustom('gufeng_waimao_custom',$aid)) {
            //发放佣金
            $res = \app\common\Member::addcommission($aid, $mid, $bmid, $commission, $remark, 0, 'business_agent_store');
            //插入佣金记录
            $log = [];
            $log['aid'] = $aid;
            $log['mid'] = $mid;
            $log['bmid'] = $bmid;
            $log['bid'] = $bid;
            $log['proid'] = $proid;
            $log['ggid'] = $ggid;
            $log['stock'] = $stock;
            $log['store_price'] = $price;
            $log['commission'] = $commission;
            $log['createtime'] = time();
            $log['remark'] = $remark;
            //dump($log);
            Db::name('member_storecommission_log')->insert($log);
            return ['status' => 1, 'msg' => ''];
        }
    }

    /**
     * 扣除Token（AI生成成功后调用）
     * @param int    $aid
     * @param int    $bid       商户ID
     * @param int    $tokens    数量
     * @param string $type      类型: consume_name/consume_sellpoint/consume_pic/consume_pics/consume_video
     * @param string $module    关联模块
     * @param int    $refId     关联AI日志ID
     * @param string $remark    备注
     * @param string $taskId    异步任务ID（用于失败退款）
     * @return array
     */
    public static function addAiToken($aid, $bid, $tokens, $type, $module = '', $refId = 0, $remark = '', $taskId = '', $taskStatus = '', $taskResult = '', $aiLogId = 0)
    {
        if ($tokens == 0) return ['status' => 0, 'msg' => 'Token数量无效'];

        $business = Db::name('business')
            ->where('aid', $aid)
            ->where('id', $bid)
            ->lock(true)
            ->find();
        if (!$business) return ['status' => 0, 'msg' => '商户不存在'];

        $current = (int)($business['ai_tokens'] ?? 0);
        if ($current<0 && $tokens<0) {
            return ['status' => 0, 'msg' => 'Token余额不足'];
        }

        $after = bcadd($current, $tokens, 0);
        Db::name('business')
            ->where('aid', $aid)
            ->where('id', $bid)
            ->inc('ai_tokens', $tokens)
            ->update();

        $insert = [
            'aid'         => $aid,
            'bid'         => $bid,
            'tokens'      => $tokens,
            'after'       => $after,
            'type'        => $type,
            'module'      => $module,
            'ref_id'      => $refId,
            'remark'      => $remark,
            'task_id'     => $taskId,
            'task_status' => $taskStatus,
            'ai_log_id'   => $aiLogId,
            'createtime'  => time(),
        ];
        if ($taskResult !== '') {
            $insert['task_result'] = is_array($taskResult) ? json_encode($taskResult, JSON_UNESCAPED_UNICODE) : $taskResult;
        }
        Db::name('ai_token_log')->insert($insert);

        return ['status' => 1, 'msg' => ''];
    }

    /**
     * 商户余额兑换Token流量包（公共方法）
     * @param int   $aid
     * @param int   $bid        商户ID
     * @param int   $uid        操作人UID（可选）
     * @param int   $packageId  套餐ID
     * @return array ['status'=>1|0, 'msg'=>'...']
     */
    public static function buyTokenPackage($aid, $bid, $uid, $packageId)
    {
        if ($bid <= 0) {
            return ['status' => 0, 'msg' => '仅商户可购买'];
        }
        $packageId = intval($packageId);
        if ($packageId <= 0) {
            return ['status' => 0, 'msg' => '请选择套餐'];
        }

        $package = Db::name('ai_token_package')
            ->where('aid', $aid)
            ->where('id', $packageId)
            ->where('status', 1)
            ->find();
        if (empty($package)) {
            return ['status' => 0, 'msg' => '套餐不存在或已下架'];
        }

        $price = (float)$package['price'];


        $business = Db::name('business')
            ->where('aid', $aid)
            ->where('id', $bid)
            ->find();
        if (empty($business)) {
            return ['status' => 0, 'msg' => '商户不存在'];
        }
        $money = (float)($business['money'] ?? 0);
        if ($money < $price) {
            return ['status' => 0, 'msg' => '账户余额不足，当前余额 ¥' . number_format($money, 2)];
        }

        self::addmoney($aid, $bid, -$price, '商户余额购买流量包: ' . $package['name']);
        Db::name('ai_token_order')->insert([
            'aid'          => $aid,
            'bid'          => $bid,
            'uid'          => $uid ?? 0,
            'package_id'   => $package['id'],
            'package_name' => $package['name'],
            'tokens'       => $package['tokens'],
            'price'        => $price,
            'ordernum'     => \app\common\Common::generateOrderNo($aid),
            'status'       => 1,
            'createtime'   => time(),
        ]);
        self::addAiToken($aid, $bid, $package['tokens'], 'recharge', '', '', '购买流量包: ' . $package['name']);

        return [
            'status' => 1,
            'msg'    => '购买成功！' . number_format($package['tokens']) . ' Tokens 已到账',
        ];
    }
}