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
// | 促销
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class Cuxiao extends Common
{
	//列表
	public function index(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				//排序字段与排序方向做白名单校验
				$sortField = preg_match('/^[a-zA-Z0-9_]+$/', input('param.field')) ? input('param.field') : 'sort';
				$sortOrder = strtolower(input('param.order')) == 'asc' ? 'asc' : 'desc';
				$order = $sortField.' '.$sortOrder;
			}else{
				$order = 'sort desc,id desc';
			}
			$where = array();
			$where[] = ['aid','=',aid];
			$where[] = ['bid','=',bid];
			if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];
			$count = 0 + Db::name('cuxiao')->where($where)->count();
			$data = Db::name('cuxiao')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			foreach($data as $k=>$v){
                $data[$k]['status'] = \app\common\Common::getStatus($v['starttime'],$v['endtime']);
				$data[$k]['starttime'] = date('Y-m-d H:i',$v['starttime']);
				$data[$k]['endtime'] = date('Y-m-d H:i',$v['endtime']);
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		return View::fetch();
	}
	//编辑
	public function edit(){
		if(input('param.id')){
			$info = Db::name('cuxiao')->where('aid',aid)->where('bid',bid)->where('id',input('param.id/d'))->find();
			$info['starttime'] = date('Y-m-d H:i:s',$info['starttime']);
			$info['endtime'] = date('Y-m-d H:i:s',$info['endtime']);
		}else{
			$info = array('id'=>'','starttime'=>date('Y-m-d 00:00:00'),'endtime'=>date('Y-m-d 00:00:00',time()+7*86400),'gettj'=>'-1','sort'=>0,'fwtype'=>0,'type'=>1,'tip'=>'满减');
		}
		$info['gettj'] = explode(',',$info['gettj']);
		$info['prozk'] = explode(',',$info['prozk']);
		$info['pronum'] = explode(',',$info['pronum']);
        if($info['proid']){
			$proinfo = Db::name('shop_product')->where('aid',aid)->where('bid',bid)->where('id',$info['proid'])->find();
			$gginfo = Db::name('shop_guige')->where('aid',aid)->where('id',$info['ggid'])->find();
			View::assign('proinfo',$proinfo);
			View::assign('gginfo',$gginfo);
		}
		View::assign('info',$info);
        $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
        $memberlevel = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
		View::assign('memberlevel',$memberlevel);

		$categorydata = array();
		if($info && $info['categoryids']){
			$categorydata = Db::name('shop_category')->where('aid',aid)->where('id','in',$info['categoryids'])->order('sort desc,id')->select()->toArray();
		}
		View::assign('categorydata',$categorydata);
		$productdata = array();
		if($info && $info['productids']){
			$productdata = Db::name('shop_product')->where('aid',aid)->where('id','in',$info['productids'])->order(Db::raw('field(id,'.$info['productids'].')'))->select()->toArray();
		}
		View::assign('productdata',$productdata);
        return View::fetch();
	}
	//保存
	public function save(){
		$info = input('post.info/a');
		$info['id'] = input('post.info.id/d', 0);
		$info['gettj'] = implode(',',$info['gettj']);
		$info['starttime'] = strtotime($info['starttime']);
		$info['endtime'] = strtotime($info['endtime']);
		$info['prozk'] = implode(',',$info['prozk']);
		$info['pronum'] = implode(',',$info['pronum']);
        $isonly = $this->isOnly($info);
        if($isonly['status'] == 0) {
            return json($isonly);
        }
        if($info['type'] == 2){
            $cspres = $this->checksendproduct(aid,$info['proid'],$info['ggid'],$info);
            if($cspres['status'] != 1)  return json($cspres);
        }
        //id/aid/bid/createtime 由系统决定，不接受前端传值，防止跨租户写入或篡改创建时间
		$id = $info['id'];
		unset($info['id'],$info['aid'],$info['bid'],$info['createtime']);
		if($id){
			Db::name('cuxiao')->where('aid',aid)->where('bid',bid)->where('id',$id)->update($info);
			\app\common\System::plog('修改促销活动'.$id);
		}else{
			$info['aid'] = aid;
			$info['bid'] = bid;
			$info['createtime'] = time();
			$id = Db::name('cuxiao')->insertGetId($info);
			\app\common\System::plog('添加促销活动'.$id);
		}
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	public function isOnly($info)
    {
        return ['status'=>1,'msg'=>''];
    }
    public function dealfullbuyinfo($aid,$bid,$info){
        }
    //检查赠品是否符合赠送标准
    public function checksendproduct($aid,$proid,$ggid,$info,$buyproduct=[],$k=-1){
        $premsg = '';
        if($k>=0) $premsg = '第'.($k+1).'个';
        $sendproduct = Db::name('shop_product')->where('id',$proid)->where('aid',$aid)->find();
        if(!$sendproduct) return ['status'=>0,'msg'=>$premsg.'赠品不存在'];
        if($sendproduct['freighttype'] == 3 || $sendproduct['freighttype'] == 4){
             return ['status'=>0,'msg'=>$premsg.'赠品是虚拟商品，不支持赠送'];
        }
        $sendguige = Db::name('shop_guige')->where('id',$ggid)->where('proid',$proid)->where('aid',$aid)->find();
        if(!$sendproduct) return ['status'=>0,'msg'=>$premsg.'赠品商品规格不存在'];
        return ['status'=>1,'msg'=>''];
    }
	//删除
	public function del(){
		$ids = input('post.ids/a');
		Db::name('cuxiao')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->delete();
		\app\common\System::plog('删除促销活动'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
}