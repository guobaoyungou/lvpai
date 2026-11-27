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
// | 积分商城-商品管理
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class KanjiaProduct extends Common
{
	//商品列表
    public function index(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'id desc';
			}
			$where = array();
			$where[] = ['aid','=',aid];
			if(bid==0){
				if(input('param.bid')){
					$where[] = ['bid','=',input('param.bid')];
				}elseif(input('param.showtype')==2){
					$where[] = ['bid','<>',0];
                }elseif(input('param.showtype')=='all'){
                    $where[] = ['bid','>=',0];
				}else{
					$where[] = ['bid','=',0];
				}
                if(getcustom('user_area_agent') && $this->user['isadmin']==3){
                    $areaBids = \app\common\Business::getUserAgentBids(aid,$this->user);
                    $where[] = ['bid','in',$areaBids];
                }
                if(getcustom('admin_user_business_range')){
                	if(input('param.bid') || input('param.showtype')==2 || input('param.showtype')=='all'){
                		if(input('param.bid')){
                			$bshowtype = input('param.bid') == 'all'?'all':2;
                		}else{
                			$bshowtype = input('param.showtype');
                		}
                		//管理商户范围
		                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user,$bshowtype);
		                if($limitbids) $where[] = ['bid','in',$limitbids];
                	}
	            }
			}else{
				$where[] = ['bid','=',bid];
			}
			if(input('param.name')) $where[] = ['name','like','%'.$_GET['name'].'%'];
			if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];

			$count = 0 + Db::name('kanjia_product')->where($where)->count();
			$data = Db::name('kanjia_product')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			foreach($data as $k=>$v){
				if($v['bid'] > 0){
					$data[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('name');
				}else{
					$data[$k]['bname'] = '平台自营';
				}
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		return View::fetch();
    }
	//编辑商品
	public function edit(){
		if(input('param.id')){
			$info = Db::name('kanjia_product')->where('aid',aid)->where('id',input('param.id/d'))->find();
			if(!$info) showmsg('商品不存在');
			if(bid != 0 && $info['bid']!=bid) showmsg('无权限操作');
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $info['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($info['bid'],$limitbids)) showmsg('无可操作的商品');
		            }
				}
            }
		}else{
			$info = [];
			$info['starttime'] = time();
			$info['endtime'] = time() + 7*86400;
		}
		$freightdata = array();
		if($info && $info['freightdata']){
			$freightdata = Db::name('freight')->where('aid',aid)->where('id','in',$info['freightdata'])->order('sort desc,id')->select()->toArray();
		}

		$aglevellist = Db::name('member_level')->where('aid',aid)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
        $levellist = Db::name('member_level')->where('aid',aid)->order('sort,id')->select()->toArray();

		View::assign('aglevellist',$aglevellist);
		View::assign('levellist',$levellist);
		View::assign('freightdata',$freightdata);

		if(getcustom('kanjia_crowdfunding')){
			$validtimeSendcouponAuth = false;
            if( $this->auth_data == 'all' || in_array('ValidtimeSendcouponAuth',$this->auth_data)){
                $validtimeSendcouponAuth = true;
            }
            $info['help_send_couponname'] = '';
            if($validtimeSendcouponAuth){
            	//申请赠送{:t('优惠券')}
	            if($info['id'] && $info['help_send_couponid']){
	                $help_send_coupon = Db::name('coupon')->where('id', $info['help_send_couponid'])->where('aid',aid)->field('name')->find();
	                if($help_send_coupon){
	                    $info['help_send_couponname'] = $help_send_coupon['name'];
	                }else{
	                    $info['help_send_couponname'] = '该优惠券已失效';
	                }
	            }
            }
            $mendianArr = Db::name('mendian')->where('aid',aid)->where('bid',bid)->order('id')->column('name','id');
            View::assign('mendianArr',$mendianArr);
            View::assign('validtimeSendcouponAuth',$validtimeSendcouponAuth);
        }
		View::assign('info',$info);
		return View::fetch();
	}
	//保存商品
	public function save(){
		if(input('post.id')){
			$product = Db::name('kanjia_product')->where('aid',aid)->where('id',input('post.id/d'))->find();
			if(!$product) showmsg('商品不存在');
			if(bid != 0 && $product['bid']!=bid) showmsg('无权限操作');
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
		            }
				}
            }
		}
		
		$info = input('post.info/a');
		$info['detail'] = \app\common\Common::geteditorcontent($info['detail']);
		$data = array();
		$data['name'] = $info['name'];
		$data['pic'] = $info['pic'];
		$data['pics'] = $info['pics'];
		//$data['fuwupoint'] = $info['fuwupoint'];
		//$data['sellpoint'] = $info['sellpoint'];
		//$data['procode'] = $info['procode'];
		$data['sell_price'] = $info['sell_price'];
		$data['min_price'] = $info['min_price'];
		$data['weight'] = $info['weight'];
		$data['stock'] = $info['stock'];
		if($info['oldsales'] != $info['sales']){
			$data['sales'] = $info['sales'];
		}
		$data['starttime'] = strtotime($info['starttime']);
		$data['endtime'] = strtotime($info['endtime']);
		$data['directbuy'] = $info['directbuy'] ? $info['directbuy'] : 0;
		$data['sort'] = $info['sort'];
		$data['detail'] = $info['detail'];
		$data['freighttype'] = $info['freighttype'];
        $data['freightdata'] = $info['freightdata'];
        $data['contact_require'] = intval($info['contact_require']);
		$data['helpgive_type'] = $info['helpgive_type'];
		$data['helpgive_percent'] = $info['helpgive_percent'];
		$data['helpgive_ff'] = $info['helpgive_ff'];
		$data['freightcontent'] = $info['freightcontent'];

		if(getcustom('fengkuangkanjia') && ($this->auth_data == 'all' || in_array('fengkuangkanjia',$this->auth_data))){
			$data['perhelpnum'] = $info['perhelpnum'];
			$data['perhelpnum_shareadd'] = $info['perhelpnum_shareadd'];
			$data['perhelpnum_buyadd'] = $info['perhelpnum_buyadd'];
			$data['payaftertourl'] = $info['payaftertourl'];
			$data['payafterbtntext'] = $info['payafterbtntext'];
			
			$data['paygive_choujiangtimes'] = $info['paygive_choujiangtimes'];
			$data['paygive_choujiangid'] = $info['paygive_choujiangid'];
			$data['paygive_money'] = $info['paygive_money'];
			$data['paygive_score'] = $info['paygive_score'];
			$data['paygive_couponid'] = $info['paygive_couponid'];
		}

		if(getcustom('kanjia_commission') && ($this->auth_data == 'all' || in_array('KanjiaCommission',$this->auth_data))){
			$data['commissionset'] = $info['commissionset'];
			$data['commissiondata1'] = jsonEncode(input('post.commissiondata1/a'));
			$data['commissiondata2'] = jsonEncode(input('post.commissiondata2/a'));
		}

		$kjdata = array();
		$postkjdata = input('post.kjdata/a');
		foreach($postkjdata[0] as $k=>$v){
			$tdata = array();
			$tdata['startnum'] = $v;
			$tdata['endnum'] = $postkjdata[1][$k];
			$tdata['startmoney'] = $postkjdata[2][$k];
			$tdata['endmoney'] = $postkjdata[3][$k];
			$kjdata[] = $tdata;
		}
		$data['kjdata'] = json_encode($kjdata);
		if(!$product) $data['createtime'] = time();

        if(getcustom('kanjia_crowdfunding')){
            $data['everydaystock'] = $info['everydaystock'];

            $validtimeSendcouponAuth = false;
            if( $this->auth_data == 'all' || in_array('ValidtimeSendcouponAuth',$this->auth_data)){
                $validtimeSendcouponAuth = true;
            }
            if($validtimeSendcouponAuth){
            	$data['validtime']  = $info['validtime'];
	            if($info['validtime']<1 || strpos($info['validtime'],'.')>0){
	                return json(['status'=>0,'msg'=>'砍价时效必须是大于0的整数']);
	            }
	            $data['endjumpurl'] = $info['endjumpurl'];
	            $data['help_send_couponid'] = $info['help_send_couponid'];

	            $data['storestatus'] = $info['storestatus'];
	            if($data['storestatus'] == 1){
	            	if(!$info['storeids'] || empty($info['storeids'])){
		            	return json(['status'=>0,'msg'=>'请选择适用门店']);
		            }
		            $data['storeids'] = implode(',',$info['storeids']);
		            if($data['freighttype'] != 0 && $data['freighttype'] !=1){
		            	return json(['status'=>0,'msg'=>'开启适用门店需要配送模板里包含到店自提与类型，请重新选择配送模板']);
		            }
		            if($data['freighttype']==0){
						$fids = explode(',',$data['freightdata']);
						$freightList = \app\model\Freight::getList([['status','=',1],['aid','=',aid],['bid','=',bid],['id','in',$fids]]);
					}else if($data['freighttype']==1){
						$freightList = \app\model\Freight::getList([['status','=',1],['aid','=',aid],['bid','=',bid]]);
					}
					//所有门店
					$allstoreids = [];
					$storetype = 1;//模板门店类型 0：所有1：自选
					foreach($freightList as $freight){
						if($storetype == 0) break;
						if($freight['pstype']==1){
							if($freight['storetype'] == 1){
								$freight_storeids = $freight['storeids'] && !empty($freight['storeids'])?explode(',',$freight['storeids']):[];
								if($freight_storeids){
									$allstoreids = array_merge($allstoreids,$freight_storeids);
								}
							}else{
								$storetype = 0;
								break;
							}
						}
					}
					if(!$allstoreids && $storetype ==1) return json(['status'=>0,'msg'=>'开启适用门店需要配送模板里包含到店自提类型，请重新选择配送模板']);
	            }
            }else{
            	$data['validtime']  = 0;
	            $data['endjumpurl'] = '';
	            $data['help_send_couponid'] = '';
	            $data['storestatus'] = 0;
            }
        }

		if(bid !=0 ){
			$bset = getBusinessSysset(aid);
			if($bset['product_check'] == 1){
				$data['ischecked'] = 0;
			}
		} else {
            $data['feepercent'] = $info['feepercent'] == '' || $info['feepercent'] < 0 ? null : $info['feepercent'];//商品独立抽成费率
        }
		if($product){
			Db::name('kanjia_product')->where('aid',aid)->where('id',$product['id'])->update($data);
			$proid = $product['id'];
			\app\common\System::plog('编辑砍价商品'.$proid);
		}else{
			$data['aid'] = aid;
			$data['bid'] = bid;
			$proid = Db::name('kanjia_product')->insertGetId($data);
			\app\common\System::plog('添加砍价商品'.$proid);
		}
        //更新商户虚拟销量
        if($product){
            $bid = $product['bid'];
        }else{
            $bid = $info['bid']?:bid;
        }
        $sales = $info['sales']-$info['oldsales'];
        if($sales!=0){
            \app\model\Payorder::addSales(0,'sales',aid,$bid,$sales);
        }
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	//改状态
	public function setst(){
		$st = input('post.st/d');
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$prolist = Db::name('kanjia_product')->where($where)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'无可操作的砍价商品']);
		if(getcustom('admin_user_business_range')){
			$newids = $limitbids = [];
        }
		foreach($prolist as $product){
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					if(!$limitbids){
						//管理商户范围
			            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
					}
		            if($limitbids && !in_array($product['bid'],$limitbids)) continue;
				}
				$newids = $product['id'];
            }
			Db::name('kanjia_product')->where('id',$product['id'])->update(['status'=>$st]);
        }
        if(getcustom('admin_user_business_range')){
			$ids = $newids;
			if(!$ids) return json(['status'=>0,'msg'=>'无可操作的砍价商品']);
        }

		\app\common\System::plog('砍价商品改状态'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//审核
	public function setcheckst(){
		if(bid != 0) showmsg('无权限操作');
		$st = input('post.st/d');
		$id = input('post.id/d');
		$reason = input('post.reason');
		$product = Db::name('kanjia_product')->where('id',$id)->where('aid',aid)->find();
		if(!$product) return json(['status'=>0,'msg'=>'无可操作的商品']);
		if(getcustom('admin_user_business_range')){
			if(bid == 0 && $product['bid']!= 0){
				//管理商户范围
		        $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	            if($limitbids && !in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
			}
        }
		Db::name('kanjia_product')->where('aid',aid)->where('id',$id)->update(['ischecked'=>$st,'check_reason'=>$reason]);
        \app\common\System::plog('砍价商品审核'.$id);
        return json(['status'=>1,'msg'=>'操作成功']);
	}
	//删除
	public function del(){
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$prolist = Db::name('kanjia_product')->where($where)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'无可操作的砍价商品']);
		if(getcustom('admin_user_business_range')){
			$newids = $limitbids = [];
        }
		foreach($prolist as $product){
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					if(!$limitbids){
						//管理商户范围
			            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
					}
		            if($limitbids && !in_array($product['bid'],$limitbids)) continue;
				}
				$newids = $product['id'];
            }
			Db::name('kanjia_product')->where('id',$product['id'])->delete();
        }
        if(getcustom('admin_user_business_range')){
			$ids = $newids;
			if(!$ids) return json(['status'=>0,'msg'=>'无可操作的砍价商品']);
        }

		\app\common\System::plog('删除砍价商品'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//参与列表
	public function joinlist(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = 'kanjia_join.'.input('param.field').' '.input('param.order');
			}else{
				$order = 'kanjia_join.id desc';
			}
			$where = array();
			$where[] = ['kanjia_join.aid','=',aid];
			if(bid != 0){
				$where[] = ['kanjia_join.bid','=',bid];
			}else{
				if(getcustom('admin_user_business_range')){
	                //管理商户范围
	                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	                if($limitbids){
	                    $where[] = ['kanjia_join.bid','in',$limitbids];
	                }
	            }
			}
			if(input('param.proid')){
				$where[] = ['kanjia_join.proid','=',input('param.proid')];
			}
			if(input('?param.status') && input('param.status')!=='') $where[] = ['kanjia_join.status','=',input('param.status')];
			$count = 0 + Db::name('kanjia_join')->alias('kanjia_join')->join('member member','member.id=kanjia_join.mid')->where($where)->count();
			$data = Db::name('kanjia_join')->alias('kanjia_join')->field('member.nickname,member.headimg,kanjia_join.*')->join('member member','member.id=kanjia_join.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			if($data){
				foreach($data as &$v){
					if(getcustom('kanjia_crowdfunding')){
						if($v['deadtime']>0 && $v['deadtime']<=time()){
							$up = Db::name('kanjia_join')->where('id',$v['id'])->where('status',0)->update(['status'=>2]);
							if($up) $v['status'] = 2;
			            }
					}
				}
				unset($v);
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		return View::fetch();
	}
	public function gethelplist(){
		$data = Db::name('kanjia_help')->alias('kanjia_help')->field('member.nickname,member.headimg,kanjia_help.*')->join('member member','member.id=kanjia_help.mid')->where('kanjia_help.aid',aid)->where('kanjia_help.joinid',input('post.id/d'))->order('id desc')->select()->toArray();
		return json(['code'=>0,'msg'=>'查询成功','helplist'=>$data]);
	}
	//删除
	public function joinlistdel(){
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$joinlist = Db::name('kanjia_join')->where($where)->select()->toArray();
		if(!$joinlist) return json(['status'=>0,'msg'=>'无可操作的砍价参与记录']);
		if(getcustom('admin_user_business_range')){
			$newids = $limitbids = [];
        }
		foreach($joinlist as $join){
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $join['bid']!= 0){
					if(!$limitbids){
						//管理商户范围
			            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
					}
		            if($limitbids && !in_array($join['bid'],$limitbids)) continue;
				}
				$newids = $join['id'];
            }
			Db::name('kanjia_join')->where('id',$join['id'])->delete();
        }
        if(getcustom('admin_user_business_range')){
			$ids = $newids;
			if(!$ids) return json(['status'=>0,'msg'=>'无可操作的砍价参与记录']);
        }

		\app\common\System::plog('砍价参与记录删除'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}

    //选择商品
    public function chooseproduct(){
        //商户
        $blist = Db::name('business')->where('aid',aid)->order('sort desc,id desc')->select()->toArray();
        View::assign('blist',$blist);
        return View::fetch();
    }
    //获取商品信息
    public function getproduct(){
        $proid = input('post.proid/d');
        $product = Db::name('kanjia_product')->where('aid',aid)->where('id',$proid)->find();

        return json($product);
    }
}
