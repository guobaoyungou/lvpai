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
// | 纠纷订单管理
// +----------------------------------------------------------------------
namespace app\controller;
use app\common\File;
use think\facade\View;
use think\facade\Db;

class DisputeOrder extends Common
{
	//平台代退款记录（随行付纠纷/退款通知流水）
	public function index(){
		if(request()->isAjax()){
			$page = input('get.page/d',1);
			$limit = input('get.limit/d',10);
			$where = [];
			$where[] = ['aid','=',aid];
			if(bid > 0) $where[] = ['bid','=',bid];
			$type = input('get.type/s','');
			if($type !== '') $where[] = ['type','=',$type];
			$status = input('get.status/s','');
			if($status !== '') $where[] = ['status','=',$status];
			$keyword = input('get.keyword/s','');
			if($keyword) $where[] = ['ordernum|transaction_id|sxf_uuid|business_code','like','%'.$keyword.'%'];
			$time = input('get.time/s','');
			if($time){
				$timeArr = explode('~',$time);
				if($timeArr[0]) $where[] = ['createtime','>=',strtotime(trim($timeArr[0]).' 00:00:00')];
				if(isset($timeArr[1]) && $timeArr[1]) $where[] = ['createtime','<=',strtotime(trim($timeArr[1]).' 23:59:59')];
			}
			$count = 0 + Db::name('sxpay_dispute_log')->where($where)->count();
			$data = Db::name('sxpay_dispute_log')->where($where)->order('id desc')->page($page,$limit)->select()->toArray();
			return ['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data];
		}
		return View::fetch();
	}

	//平台代退款记录-明细
	public function detail(){
		$id = input('param.id/d',0);
		$info = Db::name('sxpay_dispute_log')->where('id',$id)->where('aid',aid)->find();
		if(!$info) return json(['status'=>0,'msg'=>'记录不存在']);
		$typeArr = [0=>'纠纷通知',1=>'退款通知'];
		$statusArr = [0=>'待处理',1=>'处理成功',2=>'处理失败'];
		$info['type_text'] = $typeArr[$info['type']] ?? $info['type'];
		$info['status_text'] = $statusArr[$info['status']] ?? $info['status'];
		$info['notify_data_json'] = json_encode(json_decode($info['notify_data'],true),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
		View::assign('info',$info);
		return View::fetch();
	}

	//平台代退款记录-重试（仅退款通知，status=0/2）
	public function retry(){
		$id = input('post.id/d',0);
		$log = Db::name('sxpay_dispute_log')->where('id',$id)->where('aid',aid)->find();
		if(!$log) return json(['status'=>0,'msg'=>'记录不存在']);
		if($log['type'] != 1) return json(['status'=>0,'msg'=>'仅退款通知可重试']);
		if($log['status'] == 1) return json(['status'=>1,'msg'=>'该记录已处理成功']);
		$result = \app\model\DisputedOrderModel::dealPlatformDisputeRefund($id);
		if($result['status'] == 1){
			Db::name('sxpay_dispute_log')->where('id',$id)->update([
				'status'=>1,'handle_time'=>time(),
				'orderid'=>$result['orderid']??0,'ordernum'=>$result['ordernum']??'','refund_orderid'=>$result['refund_orderid']??0,
			]);
			\app\common\System::plog('平台代退款记录重试成功，id:'.$id);
			return json(['status'=>1,'msg'=>'重试成功']);
		}
		Db::name('sxpay_dispute_log')->where('id',$id)->update(['status'=>2,'retry_count'=>Db::raw('retry_count+1')]);
		\app\common\System::plog('平台代退款记录重试失败，id:'.$id);
		return json(['status'=>0,'msg'=>'重试失败：'.($result['msg'] ?? '')]);
	}

	//平台代退款记录-导出
	public function excel(){
		$page = input('get.page/d',1);
		$limit = input('get.limit/d',100);
		$where = [];
		$where[] = ['aid','=',aid];
		if(bid > 0) $where[] = ['bid','=',bid];
		$type = input('get.type/s','');
		if($type !== '') $where[] = ['type','=',$type];
		$status = input('get.status/s','');
		if($status !== '') $where[] = ['status','=',$status];
		$keyword = input('get.keyword/s','');
		if($keyword) $where[] = ['ordernum|transaction_id|sxf_uuid|business_code','like','%'.$keyword.'%'];
		$time = input('get.time/s','');
		if($time){
			$timeArr = explode('~',$time);
			if($timeArr[0]) $where[] = ['createtime','>=',strtotime(trim($timeArr[0]).' 00:00:00')];
			if(isset($timeArr[1]) && $timeArr[1]) $where[] = ['createtime','<=',strtotime(trim($timeArr[1]).' 23:59:59')];
		}
		$count = 0 + Db::name('sxpay_dispute_log')->where($where)->count();
		$datalist = Db::name('sxpay_dispute_log')->where($where)->order('id desc')->page($page,$limit)->select()->toArray();
		$title = ['ID','通知类型','状态','订单号','微信交易号','sxf_uuid','天阙商编','微信子商户号','退款金额','纠纷单号','纠纷状态','重试次数','处理时间','创建时间'];
		$typeArr = [0=>'纠纷通知',1=>'退款通知'];
		$statusArr = [0=>'待处理',1=>'处理成功',2=>'处理失败'];
		$data = [];
		foreach($datalist as $v){
			$data[] = [
				$v['id'],
				$typeArr[$v['type']] ?? $v['type'],
				$statusArr[$v['status']] ?? $v['status'],
				$v['ordernum'],
				$v['transaction_id'],
				$v['sxf_uuid'],
				$v['mno'],
				$v['sub_mchid'],
				$v['real_refund_amount'],
				$v['business_code'],
				$v['business_state'],
				$v['retry_count'],
				$v['handle_time'] ? date('Y-m-d H:i:s',$v['handle_time']) : '',
				$v['createtime'] ? date('Y-m-d H:i:s',$v['createtime']) : '',
			];
		}
		return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
	}

  
}
