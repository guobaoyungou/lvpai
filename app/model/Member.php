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
use think\Model;
use think\facade\Db;
use app\common\Wechat;
class Member extends Model
{
	//添加会员
	function add($aid,$data){
		if(empty($data['levelid'])){
			$data['levelid'] = Db::name('member_level')->where('aid',$aid)->where('isdefault',1)->value('id');
		}
        if(empty($data['pid'])){
            $sessionid = \think\facade\Session::getId();
            }

		if(isset($data['pid']) && $data['pid']){
			$parent = Db::name('member')->where('aid',$aid)->where('id',$data['pid'])->find();
			if(!$parent){
				$data['pid'] = 0;
			}else{
				if($parent['path']){
					$data['path'] = $parent['path'] . ',' .$parent['id'];
				}else{
					$data['path'] = ''.$parent['id'];
				}
                }
			}else{
			$data['path'] = '';
		}
        $data['random_str'] = random(16);
        $set = getAdminSet($aid, '');
		if($set['reg_invite_code'] != 0 && $set['reg_invite_code_type']==1){
			$data['yqcode'] = self::getyqcode($aid);
		}
		if($set['reg_check'] == 1) $data['checkst'] = 0;
		$data['iscountscore'] = 1;
		$member = self::create($data);
        if(getcustom('mendian_usercenter',$aid)){
            //锁定门店
            if($data['pid']){
                \app\custom\MendianUsercenter::editMemberMdid($aid,$data['pid']);
            }
        }

        // 推荐人有效期
        if(getcustom('levelup_add_parent_time',$aid) && $data['pid']){
            \app\common\Member::addParentTime($aid,$data['pid'],$data['levelid']);
        }

		return $member->id;
	}
    //生成邀请码，目前仅6位数字格式
	function getyqcode($aid){
		$code = rand(100000,999999);
		$member = Db::name('member')->where('aid',$aid)->where('yqcode',$code)->find();
		if($member){
			return self::getyqcode($aid);
		}
		return $code;
	}
	//修改会员
	function edit($aid,$data){
		$member = self::where('aid',$aid)->where('id',$data['id'])->find();
		if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
		$oldpath = $member['path'];
        $oldlevelid = $member['levelid'];
		if(isset($data['pid'])){
            if($data['pid'] > 0){
                if($data['pid'] == $member['id']) return ['status'=>0,'msg'=>'不能设置自己为自己的上级'];
                $parent = Db::name('member')->where('aid',$aid)->where('id',$data['pid'])->find();
                if($parent['pid'] == $member['id']) return ['status'=>0,'msg'=>'不能互为上下级关系'];
                $parent_pids = explode(',',$parent['path']);
                if(in_array($data['id'],$parent_pids)){
                    return ['status'=>0,'msg'=>'不能以自己的网体会员作为上级'];
                }
            }
			if(!$parent){
				$data['pid'] = 0;
                $data['path'] = '';
			}else{
				if($parent['path']){
					$data['path'] = $parent['path'] . ',' .$parent['id'];
				}else{
					$data['path'] = ''.$parent['id'];
				}
			}
			}else{
			$data['path'] = '';
		}
        $data['path'] = ltrim($data['path'],',');
		if(!$data['aid']) $data['aid'] = $aid;
		if(!$data['random_str']) $data['random_str'] = random(16);
		$member->save($data);
		if($data['path'] != $oldpath){
			$allpath = trim($oldpath.','.$data['path'].','.$member->id);
//			self::updatepath_bak($allpath);
            self::updatepath($member->id,$data['path']);
		}
        \app\common\Wechat::updatemembercard($aid,$data['id']);
        if(getcustom('mendian_usercenter',$aid)){
            //锁定门店
            if($data['pid']){
                \app\custom\MendianUsercenter::editMemberMdid($aid,$data['pid']);
            }
        }
		 return ['status'=>1,'msg'=>'修改成功'];
	}
    function editFuwu($aid,$pid){
        }
	//删除会员
	function del($aid,$mids,$bid = 0){
		if(!$mids) return ['status'=>0,'msg'=>'没有要删除的会员'];
        //存在未处理的提现记录不让删除
        $exit = Db::name('member_withdrawlog')->where('aid',$aid)->where('mid','in',$mids)->where('status','in',[0,1,4])->find();
        if($exit) {
            return ['status'=>0,'msg'=>'存在未处理的'.t('余额',$aid).'提现记录，不允许删除'];
        }
        $exit = Db::name('member_commission_withdrawlog')->where('aid',$aid)->where('mid','in',$mids)->where('status','in',[0,1,4])->find();
        if($exit) {
            return ['status'=>0,'msg'=>'存在未处理的'.t('佣金',$aid).'提现记录，不允许删除'];
        }
		$where = [];
		$where[] = ['aid','=',$aid];
        $where[] = ['id','in',$mids];
        $memberlist = self::where($where)->select();
		foreach($memberlist as $member){
			$downlist = self::where('aid',$aid)->where('find_in_set('.$member['id'].',path)')->select();
			foreach($downlist as $down){
				if($down['pid'] == $member['id']){
					$down->pid = $member['pid'];
					$down->path = $member['path'];
				}else{
					$pathArr = explode(',',$down['path']);
					foreach($pathArr as $k=>$v){
						if($v == $member['id']){
							unset($pathArr[$k]);
						}
					}
					$down->path = implode(',',$pathArr);
				}
				$down->save();
			}
			self::where('aid',$aid)->where('id',$member['id'])->delete();
            Db::name('member_level_record')->where('aid',$aid)->where('mid',$member['id'])->delete();
            Db::name('member_favorite')->where('aid',$aid)->where('mid',$member['id'])->delete();
            Db::name('member_address')->where('aid',$aid)->where('mid',$member['id'])->delete();
            Db::name('member_history')->where('aid',$aid)->where('mid',$member['id'])->delete();
            Db::name('member_poster')->where('aid',$aid)->where('mid',$member['id'])->delete();
            Db::name('kefu_message')->where('aid',$aid)->where('mid',$member['id'])->delete();
		}
		return ['status'=>1,'msg'=>'删除成功'];
	}

    //会员path
    function updatepath($pid,$new_path=''){
        if($new_path){
            //处理path异常问题
            $patharr = explode(',',$new_path);
            $patharr = array_filter($patharr);
            $patharr = array_unique($patharr);
            $new_path = implode(',',$patharr);
        }
        $memberlist = Db::name('member')->where("find_in_set({$pid},path)")->field('id,pid,path')->order('id')->select()->toArray();
        //按path长度排序，path越长层级越大
        usort($memberlist,function($a,$b){
            $al = count(explode(',',$a['path']));
            $bl = count(explode(',',$b['path']));
            if ($al == $bl)
                return 0;
            return ($al > $bl) ? 1 : -1;
        });
        $path_arr = [];
        $path_arr[$pid] = $new_path;
        foreach($memberlist as $member){
            $parent_path = $path_arr[$member['pid']];
            if($parent_path){
                $path = $parent_path.','.$member['pid'];
            }else{
                $path = $member['pid'];
            }
            $path = ltrim($path,',');
            Db::name('member')->where('id',$member['id'])->update(['path'=>$path]);
            $path_arr[$member['id']] = $path;
        }
    }
	
	//会员path 废弃
	function updatepath_bak($pathstr){
		if(!$pathstr) return;
		$pathArr = explode(',',$pathstr);
        $pathArr = array_unique($pathArr);
		foreach($pathArr as $pid){
			if(!$pid) continue;
			$memberlist = Db::name('member')->where("find_in_set({$pid},path)")->order('id')->select()->toArray();
			foreach($memberlist as $member){
				$pathArr = self::getpath($member,$path=[]);
				if($pathArr){
					$pathArr = array_reverse($pathArr);
					$pathstr = implode(',',$pathArr);
					Db::name('member')->where('id',$member['id'])->update(['path'=>$pathstr]);
				}else{
					Db::name('member')->where('id',$member['id'])->update(['path'=>'']);
				}
			}
		}
	}
	function getpath($member,$path,$deep=1){
		if($member['pid'] && $deep < 20){
			if(in_array($member['pid'],$path)) return $path;
			$path[] = $member['pid'];
			$parent = Db::name('member')->where('id',$member['pid'])->find();
			$deep = $deep +1;
			return self::getpath($parent,$path,$deep);
		}
		return $path;
	}
	public function send_free_notice($aid,$data){

    	}


	//会员打标签
	function member_tag($aid){
        $member_tag_age = getcustom('member_tag_age');
		//查询标签
		$taglist = Db('member_tag')->where('aid',$aid)->where('status',1)->where('type',1)->select()->toArray();
		foreach($taglist as $t){
			//$where = [];
			$where = '';
			if($t['regdatestatus']==1){
				$starttime = time() - $t['maxdays']*86400;
				$endtime = time() - $t['mindays']*86400;
				
				$where .= '  createtime between '.$starttime.' and '.$endtime;
			}

			if($t['levelstatus']==1){
				$where.= ' '.($t['regdatestatus']==1?$t['condition']:'').' levelid = '.$t['levelid'];
			}
	
			if($t['buystatus']==1){
				$where.= ' '.(($t['regdatestatus']==1 || $t['levelstatus']==1)?$t['condition']:'').' buynum  >='.$t['buynum'];
			}
			if($t['buymoneystatus']==1){
				$where.= ' '.(($t['regdatestatus']==1 || $t['levelstatus']==1 || $t['buystatus']==1)?$t['condition']:'').' buymoney >='.$t['buymoney'];
			}
			$memberlist = Db('member')->where('aid',$aid)->where('checkst',1)->where($where)->column('id');
			//查订单表
			if($t['prostatus']==1){
				$proids = explode(',',$t['productids']);
				$mids = Db::name('member')->alias('m')->leftJoin('shop_order_goods og','m.id=og.mid')->where('og.aid',$aid)->where('proid','in',$proids)->where('og.status','in','1,2,3')->group('og.mid')->column('og.mid');
				if($t['condition']=='or'){
					foreach($mids as $m){
						if(!in_array($m,$memberlist)){
							$memberlist[] = $m;
						}
					}
				}
				if($t['condition']=='and'){
					foreach($memberlist as $m){
						if(!in_array($m,$mids)){
							unset($m);
						}
					}
				}
			}
			foreach($memberlist as $m2){
				$member = Db::name('member')->where('aid', $aid)->where('id', $m2)->find();
				$mtags = $t['id'];
				if($member['tags']){
					$tagarr = explode(',',$member['tags']);
					if(!in_array($t['id'],$tagarr)){
						$mtags = $member['tags'].','.$t['id'];
						Db::name('member')->where('aid', $aid)->where('id', $member['id'])->update(['tags' => $mtags]);

                        if($member_tag_age && $t['give_score'] > 0){
                            //判断赠送积分
                            \app\common\Member::addscore($aid,$member['id'],$t['give_score'],'获得会员标签['.$t['name'].']赠送','',0,$t['id']);
                        }
					}
				}else{
					Db::name('member')->where('aid', $aid)->where('id', $member['id'])->update(['tags' => $mtags]);

                    if($member_tag_age && $t['give_score'] > 0){
                        //判断赠送积分
                        \app\common\Member::addscore($aid,$member['id'],$t['give_score'],'获得会员标签['.$t['name'].']赠送','',0,$t['id']);
                    }
				}
			}
		}
	}

	//添加会员等级
	public static function addMemberLevelSet($aid,$PRE_URL){
        $data = [];
        $data['aid'] = $aid;
        $field_list = [
            "discount"=>["isshow"=>"1","name"=>t('会员')."折扣","desc"=>"","icon"=>$PRE_URL.'/static/img/member_level/discount.png'],
            "levelprice"=>["isshow"=>"1","name"=>"商品".t('会员')."价","desc"=>"部分商品专属价","icon"=>$PRE_URL.'/static/img/member_level/levelprice.png'],
            "cuxiao_manelijian"=>["isshow"=>"1","name"=>"满额立减","desc"=>"满额现金折扣","icon"=>$PRE_URL.'/static/img/member_level/cuxiao_manelijian.png'],
            "cuxiao_manezengsong"=>["isshow"=>"1","name"=>"满额赠送","desc"=>"满额送好礼","icon"=>$PRE_URL.'/static/img/member_level/cuxiao_manezengsong.png'],
            "cuxiao_jiajiahuangou"=>["isshow"=>"1","name"=>"加价换购","desc"=>"满额换购福利","icon"=>$PRE_URL.'/static/img/member_level/cuxiao_jiajiahuangou.png'],
            "cuxiao_manedazhe"=>["isshow"=>"1","name"=>"满额打折","desc"=>"满额享折扣","icon"=>$PRE_URL.'/static/img/member_level/cuxiao_manedazhe.png'],
            "cuxiao_manjianlijian"=>["isshow"=>"1","name"=>"满件立减","desc"=>"按件立减","icon"=>$PRE_URL.'/static/img/member_level/cuxiao_manjianlijian.png'],
            "cuxiao_manjiandazhe"=>["isshow"=>"1","name"=>"满件打折","desc"=>"满件享折扣","icon"=>$PRE_URL.'/static/img/member_level/cuxiao_manjiandazhe.png'],
            "manjian"=>["isshow"=>"1","name"=>"购物满减","desc"=>"满额立减现金","icon"=>$PRE_URL.'/static/img/member_level/manjian.png'],
            "cashback"=>["isshow"=>"1","name"=>"购物返现","desc"=>"多买多返","icon"=>$PRE_URL.'/static/img/member_level/cashback.png'],
            "choujiang"=>["isshow"=>"1","name"=>"抽奖活动","desc"=>"抽奖赢好礼","icon"=>$PRE_URL.'/static/img/member_level/choujiang.png']
        ];
        if(getcustom('yx_product_free_gift_minimum',$aid)){
        	$first = array_slice($field_list, 0, 8, true);
			$rest  = array_slice($field_list, 8, null, true);
        	$new = ["cuxiao_manjianzengsong" => ["isshow"=>"1","name"=>"满件赠送","desc"=>"满件送好礼","icon"=>$PRE_URL.'/static/img/member_level/cuxiao_manezengsong.png']];
        	$field_list = array_merge($first,$new,$rest);
        }
        $data['field_list'] = json_encode($field_list);

        $field_list_up = [
            "up_tuijianyouli"=>["isshow"=>"1","name"=>"推荐有礼","desc"=>"","icon"=>$PRE_URL.'/static/img/member_level/up_tuijianyouli.png'],
            "up_zhuanjiangli"=>["isshow"=>"1","name"=>"赚奖励","desc"=>"推荐拿奖励","icon"=>$PRE_URL.'/static/img/member_level/up_zhuanjiangli.png'],
            "up_shengjijiangli"=>["isshow"=>"1","name"=>"升级奖励","desc"=>"升级奖励","icon"=>$PRE_URL.'/static/img/member_level/up_shengjijiangli.png'],
            "up_shangjiyongjin"=>["isshow"=>"1","name"=>"上级佣金","desc"=>"下级升级，我拿佣金","icon"=>$PRE_URL.'/static/img/member_level/up_shangjiyongjin.png']
        ];
        $data['field_list_up'] = json_encode($field_list_up);
        $data['coupon_showstatus'] = 1;
        Db::name('member_level_set')->insert($data);
    }

    //添加会员申请等级奖励提示
    public static function addrewardmsg($aid,$orderid,$level){
    	if(!$aid || !$orderid || !$level) return;
    	$money_weishu = 2;
        if(getcustom('member_money_weishu',$aid)){
            $money_weishu = getAdminSet($aid,'member_money_weishu');
            $money_weishu = $money_weishu?$money_weishu:2;
        }
    	$score_weishu = 0;
        if(getcustom('score_weishu',$aid)){
            $score_weishu = getAdminSet($aid,'score_weishu');
            $score_weishu = $score_weishu?$score_weishu:0;
        }
        $commission_weishu = 2;
        if(getcustom('fenhong_money_weishu',$aid)){
            $commission_weishu = getAdminSet($aid,'fenhong_money_weishu');
            $commission_weishu = $commission_weishu?$commission_weishu:2;
        }
    	$rewardmsg = '';//升级奖励信息
    	//赠送积分
        if($level['up_give_score'] > 0) {
        	if($score_weishu>0){
    			$level['up_give_score'] = $level['up_give_score'] * $score_weishu * 100;
    			$level['up_give_score'] = round($level['up_give_score'])/($score_weishu * 100);
    		}else{
    			$level['up_give_score'] = dd_money_format($level['up_give_score'],$score_weishu);
    		}
        	
            $rewardmsg = '已成功奖励'.$level['up_give_score'].t('积分');
        }
        //奖励余额
        if($level['up_give_money'] > 0) {
        	if($money_weishu>0){
    			$level['up_give_money'] = $level['up_give_money'] * $money_weishu * 100;
    			$level['up_give_money'] = round($level['up_give_money'])/($money_weishu * 100);
    		}else{
    			$level['up_give_money'] = dd_money_format($level['up_give_money'],$money_weishu);
    		}
        	if($rewardmsg){
        		$rewardmsg .= '、'.$level['up_give_money'].t('余额');
        	}else{
        		$rewardmsg = '已成功奖励'.$level['up_give_money'].t('余额');
        	}
        }
        //奖励佣金
        if($level['up_give_commission'] > 0) {
        	if($commission_weishu>0){
    			$level['up_give_commission'] = $level['up_give_commission'] * $commission_weishu * 100;
    			$level['up_give_commission'] = round($level['up_give_commission'])/($commission_weishu * 100);
    		}else{
    			$level['up_give_commission'] = dd_money_format($level['up_give_commission'],$commission_weishu);
    		}
            if($rewardmsg){
        		$rewardmsg .= '、'.$level['up_give_commission'].t('佣金');
        	}else{
        		$rewardmsg = '已成功奖励'.$level['up_give_commission'].t('佣金');
        	}
        }
        $updata = [];
        $updata['rewardmsg'] = $rewardmsg;
        if($rewardmsg) $updata['rewardmsgstatus'] = 1;
        Db::name('member_levelup_order')->where('id',$orderid)->update($updata);
    }
}