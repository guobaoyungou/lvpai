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
// | 知识付费-课程管理 author:lmy 
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class KechengList extends Common
{
	//课程列表
    public function index(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'sort desc,id desc';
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
			}else{
				$where[] = ['bid','=',bid];
			}
			if(input('param.name')) $where[] = ['name','like','%'.$_GET['name'].'%'];
			if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];
            $cid = input('param.cid/d');
			if($cid) {
                //查询是否包含子类
                $clist = Db::name('kecheng_category')->where('aid',aid)->where('pid',$cid)->column('id');
                if($clist){
                    $clist[] = $cid;
                    $where[] = ['cid','in',$clist];
                } else {
                    $where[] = ['cid','=',$cid];
                }
            }
			$count = 0 + Db::name('kecheng_list')->where($where)->count();
			$data = Db::name('kecheng_list')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			$clist = Db::name('kecheng_category')->where('aid',aid)->select()->toArray();
			$cdata = array();

			foreach($clist as $c){
				$cdata[$c['id']] = $c['name'];
			}

			$checkVirtualpay = \app\common\Wxpay::checkVirtualpay(aid);
			$virtual_pay = $checkVirtualpay['virtual_pay'];//查询是否开启了虚拟支付 0 未开启 1 开启
			$appinfo = $checkVirtualpay['appinfo'];
			foreach($data as $k=>$v){
			    $v['cid'] = explode(',',$v['cid']);
				$data[$k]['cname'] = null;
                if ($v['cid']) {
                    foreach ($v['cid'] as $cid) {
                        if($data[$k]['cname'])
                            $data[$k]['cname'] .= ' ' . $cdata[$cid];
                        else
                            $data[$k]['cname'] .= $cdata[$cid];
                    }
                }
				if($v['bid'] > 0){
					$data[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('name');
				}else{
					$data[$k]['bname'] = '平台自营';
				}
				$data[$k]['chapternum'] = Db::name('kecheng_chapter')->where('kcid',$v['id'])->where('status',1)->count();

				//虚拟支付
				$data[$k]['virtual_pay'] = $virtual_pay;
				if($virtual_pay){
					$data[$k]['virtual_name'] = $appinfo['virtual_name'];
					$virtual_price = $virtual_market_price =  0;
					if($v['price']>0){
						//销售价
						$virtual_price = \app\common\Wxpay::dealVirtualprice($appinfo,$v['price']);
						//市场价
						$virtual_market_price = \app\common\Wxpay::dealVirtualprice($appinfo,$v['market_price']);
					}
					$data[$k]['virtual_price'] = $virtual_price;
					$data[$k]['virtual_market_price'] = $virtual_market_price;
				}
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		//分类
		$clist = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$clist[$k]['child'] = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray(); 
		}
		View::assign('clist',$clist);
        $this->defaultSet();
		return View::fetch();
    }
	//编辑商品
	public function edit(){
		if(input('param.id')){
			$info = Db::name('kecheng_list')->where('aid',aid)->where('bid',bid)->where('id',input('param.id/d'))->find();
			if(!$info) showmsg('课程不存在');
			if(bid != 0 && $info['bid']!=bid) showmsg('无权限操作');
			$bid = $info['bid'];
		}else{
			$bid = bid;
		}
		/*
		if(false){}else{
			$pclist = [];
		}
		*/
		//分类
		$clist = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('bid',$bid)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$child = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
			foreach($child as $k2=>$v2){
				$child2 = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
				$child[$k2]['child'] = $child2;
			}
			$clist[$k]['child'] = $child;
		}
        $info['cid'] = explode(',',$info['cid']);
        $info['pcid'] = explode(',',$info['pcid']);
        if($info['showtj'] != '') $info['showtj'] = explode(',',$info['showtj']);//0 关注用户
        if($info['gettj'] != '') $info['gettj'] = explode(',',$info['gettj']);
		$default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
        $aglevellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
        $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
        $info['lvprice_data'] = json_decode($info['lvprice_data'], true);
        View::assign('levellist',$levellist);
		View::assign('aglevellist',$aglevellist);
		//View::assign('pclist',$pclist);
		View::assign('clist',$clist);

		//虚拟支付
		$checkVirtualpay = \app\common\Wxpay::checkVirtualpay(aid);
		$virtual_pay = $checkVirtualpay['virtual_pay'];//查询是否开启了虚拟支付 0 未开启 1 开启
		if($virtual_pay){
			$appinfo = $checkVirtualpay['appinfo'];
			//处理销售价和市场价
			$virtual_price = $virtual_market_price =  0;
			if($info && $info['id']){
				//销售价
				$virtual_price = \app\common\Wxpay::dealVirtualprice($appinfo,$info['price']);
				//市场价
				$virtual_market_price = \app\common\Wxpay::dealVirtualprice($appinfo,$info['market_price']);
			}
			$info['virtual_price'] = $virtual_price;
			$info['virtual_market_price'] = $virtual_market_price;
			//处理会员价
			foreach ($levellist as $lv) {
				if($info['lvprice_data'] && $info['lvprice_data'][$lv['id']]){
					$money_price = $info['lvprice_data'][$lv['id']]['money_price']??0;
					$info['lvprice_data'][$lv['id']]['virtual_money_price'] = \app\common\Wxpay::dealVirtualprice($appinfo,$money_price);
				}else{
					$info['lvprice_data'][$lv['id']] = ['money_price'=>0,'virtual_money_price'=>0];
				}
			}
			unset($lv);
			View::assign('virtual_name',$appinfo['virtual_name']);
			View::assign('virtual_radio',$appinfo['virtual_radio']);
			$virtual_radiomsg = $checkVirtualpay['virtual_radiomsg']??'';
			$virtual_radiomsg .= '；<br>IOS有版本和价格限制，IOS版本需要15以上，微信版本微信客户端升级至8.0.68及以上，价格最低支付金额为1元，若低于1元，则以1元价格购买';
			View::assign('virtual_radiomsg',$virtual_radiomsg);
		}
		View::assign('virtual_pay',$virtual_pay);
		View::assign('info',$info);
        $bset = getBusinessSysset(aid);
        View::assign('bset',$bset);

		return View::fetch();
	}

	//保存课程
	public function save(){
		if(input('post.id')){
			$product = Db::name('kecheng_list')->where('aid',aid)->where('bid',bid)->where('id',input('post.id/d'))->find();
			if(!$product) showmsg('课程不存在');
			if(bid != 0 && $product['bid']!=bid) showmsg('无权限操作');
		}
		$info = input('post.info/a');
		$info['detail'] = \app\common\Common::geteditorcontent($info['detail']);
		$data = array();
		$data['name'] = $info['name'];
		$data['pic'] = $info['pic'];
		$data['pics'] = $info['pics'];
		$data['cid'] = $info['cid'];
		$data['pcid'] = $info['pcid'];
		$data['kctype'] = $info['kctype'];//课程类型
		if(!$data['pcid']) $data['pcid'] = '0';
		if(isset($info['detail_text'])){
			$data['detail_text'] = $info['detail_text'];
		}
		if(isset($info['detail_pics'])){
			$data['detail_pics'] = $info['detail_pics'];
		}
		$data['sort'] = $info['sort'];
		$data['status'] = $info['status'];
		$data['detail'] = $info['detail'];
		if(!$product) $data['createtime'] = time();
		$data['price'] = $info['price'];
		$data['market_price'] = $info['market_price'];
		$data['isdt'] = $info['isdt'];
		$data['sxdate'] = $info['sxdate'];
		$data['dtnum'] = $info['dtnum'];
		$data['hgscore'] = $info['hgscore'];
		$data['join_num'] = $info['join_num']>0 ? $info['join_num'] : 0;

        $data['lvprice'] = $info['lvprice'];
        if($info['lvprice']==1){
            $data['lvprice_data'] = jsonEncode($info['lvprice_data']);
			$data['price'] = array_values($info['lvprice_data'])[0]['money_price'];
        }

		$data['commissionset'] = $info['commissionset'];
		$data['commissiondata1'] = jsonEncode(input('post.commissiondata1/a'));
		$data['commissiondata2'] = jsonEncode(input('post.commissiondata2/a'));
		$data['commissiondata3'] = jsonEncode(input('post.commissiondata3/a'));

        if($product){
			Db::name('kecheng_list')->where('aid',aid)->where('id',$product['id'])->update($data);
			$proid = $product['id'];
			\app\common\System::plog('课程内容编辑'.$proid);
		}else{
			$data['aid'] = aid;
			$data['bid'] = bid;
			$proid = Db::name('kecheng_list')->insertGetId($data);
			\app\common\System::plog('课程内容编辑'.$proid);
		}
		$old_sales = 0;
        if($product){
            $bid = $product['bid'];
            $old_sales = $product['join_num'];
        }else{
            $bid = $info['bid']?:bid;
        }
        //更新商户虚拟销量
        $sales = $info['join_num']-$old_sales;
        if($sales!=0){
            \app\model\Payorder::addSales(0,'sales',aid,$bid,$sales);
        }
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	//修改状态
	public function setst(){
		$st = input('post.st/d');
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		Db::name('kecheng_list')->where($where)->update(['status'=>$st]);
		\app\common\System::plog('课程内容编辑'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//审核
	public function setcheckst(){
		$st = input('post.st/d');
		$id = input('post.id/d');
		$reason = input('post.reason');
		Db::name('kecheng_list')->where('aid',aid)->where('id',$id)->update(['ischecked'=>$st,'check_reason'=>$reason]);
        \app\common\System::plog('课程审核为'. ($st == 1 ? '通过' : '驳回').$id);

        return json(['status'=>1,'msg'=>'操作成功']);
	}
	
	//删除
	public function del(){
		$ids = input('post.ids/a');
		if(!$ids) $ids = array(input('post.id/d'));
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$prolist = Db::name('kecheng_list')->where($where)->select();
		foreach($prolist as $pro){
			$chapter = Db::name('kecheng_list')->where($where)->select();

			Db::name('kecheng_list')->where('id',$pro['id'])->delete();
		
		}
		\app\common\System::plog('课程删除'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	
	//选择商品
	public function chooseproduct(){
		//分类
		$clist = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$clist[$k]['child'] = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray(); 
		}
		//商户
		$blist = Db::name('business')->where('aid',aid)->order('sort desc,id desc')->select()->toArray();
		View::assign('blist',$blist);
		View::assign('clist',$clist);
		return View::fetch();
	}
	//获取商品信息
	public function getproduct(){
		$proid = input('post.proid/d');
		$product = Db::name('kecheng_list')->where('aid',aid)->where('id',$proid)->find();
		$product['count'] = Db::name('kecheng_chapter')->where('kcid',$product['id'])->where('status',1)->count();
		return json(['product'=>$product]);
	}
    function defaultSet(){
        $set = Db::name('kecheng_sysset')->where('aid',aid)->find();
        if(!$set){
            Db::name('kecheng_sysset')->insert(['aid'=>aid]);
        }
    }
}
