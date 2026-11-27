<?php
/**
 * 自拍功能 · 订单管理后台（「创作 → 自拍订单」）
 * ============================================================
 * 数据表：ddwx_selfie_order（状态机与 ddwx_photo_order 同构：
 *        0待支付/1已支付待生成/2生成中/3完成/4失败/5已退款）
 * 职责：订单透视（成品走 1800s 签名 URL 即时预览）+ 手动退款
 *       （渠道退款与 ApiPhotoWebhook::_autoRefund 同源；点数单失败
 *        由生成端自动退点，此处与 PhotoOrder 同口径仅处理渠道单）
 * 菜单：app/common/Menu.php「创作」分组 →「自拍订单」
 * ============================================================
 */
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class SelfieOrder extends Common
{
	//状态机文案（与 ApiSelfie 侧保持一致）
	public static $statusMap = [
		0 => '待支付', 1 => '排队中', 2 => '生成中', 3 => '生成完成', 4 => '生成失败', 5 => '已退款',
	];

	/**
	 * 订单列表（layui table 数据源）
	 */
	public function index(){
		if(request()->isAjax()){
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['bid','=',bid];
			$where[] = ['isdel','=',0];
			if(input('?param.status') && input('param.status') !== '') $where[] = ['status','=',input('param.status/d')];
			if(input('?param.refund_status') && input('param.refund_status') !== '') $where[] = ['refund_status','=',input('param.refund_status/d')];
			if(input('param.keyword')) $where[] = ['ordernum|template_name','like','%'.input('param.keyword').'%'];
			$count = Db::name('selfie_order')->where($where)->count();
			$datalist = Db::name('selfie_order')->where($where)
				->order('id desc')
				->page(input('param.page/d',1),input('param.limit/d',20))
				->select()->toArray();
			//拼装展示字段：会员昵称、门店名、成品签名URL、状态文案
			$mids = array_values(array_unique(array_filter(array_column($datalist,'mid'))));
			$members = $mids ? Db::name('member')->where('id','in',$mids)->column('nickname','id') : [];
			$mds = array_values(array_unique(array_filter(array_column($datalist,'md'))));
			$stores = $mds ? Db::name('mendian')->where('id','in',$mds)->column('name','id') : [];
			$secret = (string)Db::name('selfie_set')->where('aid',aid)->value('webhook_secret');
			foreach($datalist as &$v){
				$v['status_text'] = isset(self::$statusMap[$v['status']]) ? self::$statusMap[$v['status']] : ('未知'.$v['status']);
				$v['nickname'] = isset($members[$v['mid']]) ? $members[$v['mid']] : ('mid:'.$v['mid']);
				$v['store_name'] = isset($stores[$v['md']]) ? $stores[$v['md']] : ('门店:'.$v['md']);
				$v['pay_text'] = $v['point_cost'] > 0 ? $v['point_cost'].'点' : ($v['price'] > 0 ? '¥'.$v['price'] : '免费');
				$v['output_url'] = $this->_signedUrl($v,$secret);
				$v['can_refund'] = ($v['refund_status'] == 0 && in_array($v['status'],[1,2,3,4]) && floatval($v['price']) > 0 && $v['payorderid'] > 0) ? 1 : 0;
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
		}
		View::assign('statusMap',self::$statusMap);
		return View::fetch();
	}

	/**
	 * 手动退款（管理员发起；与 ApiSelfieWebhook 侧自动退款同源）
	 * 前置：未退过款 + 已支付 + 金额>0 + 有 payorder
	 * 口径：仅渠道（微信）单可手动退款；点数单失败自动退点、免费单无资金流（同 PhotoOrder）
	 */
	public function refund(){
		$id = input('post.id/d');
		$reason = trim(input('post.reason')) ?: '管理员手动退款';
		$order = Db::name('selfie_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$order) return json(['status'=>0,'msg'=>'订单不存在']);
		if($order['refund_status'] != 0) return json(['status'=>0,'msg'=>'该订单已有退款记录（幂等保护）']);
		if(!in_array($order['status'],[1,2,3,4])) return json(['status'=>0,'msg'=>'订单当前状态不允许退款']);
		$price = floatval($order['price']);
		if($price <= 0 || $order['payorderid'] <= 0){
			return json(['status'=>0,'msg'=>'点数单失败时由系统自动退点，免费单无资金流水，均无需手动退款']);
		}

		$payorder = Db::name('payorder')->where('aid',$order['aid'])->where('id',$order['payorderid'])->find();
		if(!$payorder || $payorder['status'] != 1) return json(['status'=>0,'msg'=>'支付流水不存在或未支付成功']);

		$rs = \app\common\Wxpay::refund(
			$order['aid'], $payorder['platform'], $payorder['ordernum'],
			$payorder['money'], $order['price'],
			'自拍生成'.$reason, $order['bid'], $payorder
		);
		if(is_array($rs) && $rs['status'] == 1){
			Db::name('selfie_order')->where('id',$order['id'])->update([
				'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
			]);
			\app\common\System::plog('自拍订单手动退款 id='.$order['id'].' 单号'.$order['ordernum'].' 金额'.$order['price']);
			return json(['status'=>1,'msg'=>'退款成功，退款金额 ¥'.$order['price']]);
		}
		//退款失败：留痕不关账（与自动退款一致的人工处理路径）
		Db::name('selfie_order')->where('id',$order['id'])->update([
			'refund_status' => 2,
			'error_msg'     => '手动退款失败:'.mb_substr(is_array($rs) ? (string)$rs['msg'] : 'unknown',0,300),
		]);
		\app\common\System::plog('自拍订单手动退款失败 id='.$order['id']);
		return json(['status'=>0,'msg'=>'退款失败：'.(is_array($rs) ? $rs['msg'] : '渠道异常')]);
	}

	/**
	 * 退款失败重置（处理完线下退款后归位，可再次发起或标记）
	 */
	public function resetrefund(){
		$id = input('post.id/d');
		Db::name('selfie_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->where('refund_status',2)->update(['refund_status'=>0]);
		\app\common\System::plog('自拍订单退款状态重置 id='.$id);
		return json(['status'=>1,'msg'=>'已重置，可重新发起退款']);
	}

	/**
	 * 成品签名 URL（私有目录防盗链；1800s 有效，与 H5 交付同端点）
	 * md5(p|mid|exp|secret)，端点 ApiSelfieWebhook/photoUrl
	 */
	private function _signedUrl($order,$secret){
		if(empty($order['output_path']) || intval($order['status']) != 3) return '';
		if($secret === '') return '';
		$exp = time() + 1800;
		$sign = md5($order['id'].'|'.$order['mid'].'|'.$exp.'|'.$secret);
		return PRE_URL.'/index.php?s=/ApiSelfieWebhook/photoUrl&p='.$order['id'].'&mid='.$order['mid'].'&exp='.$exp.'&sign='.$sign;
	}
}
