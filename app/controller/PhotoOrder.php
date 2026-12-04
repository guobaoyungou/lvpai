<?php
/**
 * AI照相馆 · 订单管理后台（P1 灰度收口配套：订单透视 + 手动退款）
 * ============================================================
 * 数据表：ddwx_photo_order（状态机 0待支付/1已支付/2生成中/3完成/4失败/5已退款）
 * 退款实现与 ApiPhotoWebhook::_autoRefund 同源（幂等 + Wxpay::refund 渠道退款
 * + 失败留 refund_status=2），此处为管理员手动触发入口（灰度期人工兜底）。
 * 菜单：app/common/Menu.php「AI配置」分组 →「AI照相馆订单」
 * ============================================================
 */
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class PhotoOrder extends Common
{
	//状态机文案（与 ApiPhoto 侧保持一致）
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
			if(input('param.status') !== '' && input('?param.status')) $where[] = ['status','=',input('param.status/d')];
			if(input('param.refund_status') !== '' && input('?param.refund_status')) $where[] = ['refund_status','=',input('param.refund_status/d')];
			if(input('param.keyword')) $where[] = ['ordernum|template_name|theme_name','like','%'.input('param.keyword').'%'];
			if(input('param.theme_batch_id')) $where[] = ['theme_batch_id','=',trim(input('param.theme_batch_id'))];
			if(input('param.theme_name')) $where[] = ['theme_name','like','%'.trim(input('param.theme_name')).'%'];
			$count = Db::name('photo_order')->where($where)->count();
			$datalist = Db::name('photo_order')->where($where)
				->order('id desc')
				->page(input('param.page/d',1),input('param.limit/d',20))
				->select()->toArray();
			//拼装展示字段：会员昵称、成品图 URL、状态文案
			$mids = array_values(array_unique(array_filter(array_column($datalist,'mid'))));
			$members = $mids ? Db::name('member')->where('id','in',$mids)->column('nickname','id') : [];
			foreach($datalist as &$v){
				$v['status_text'] = isset(self::$statusMap[$v['status']]) ? self::$statusMap[$v['status']] : ('未知'.$v['status']);
				$v['nickname'] = isset($members[$v['mid']]) ? $members[$v['mid']] : ('mid:'.$v['mid']);
				$v['output_url'] = $v['output_image'] ? PRE_URL.'/'.$v['output_image'] : '';
				$v['can_refund'] = ($v['refund_status'] == 0 && in_array($v['status'],[1,2,3,4]) && floatval($v['price']) > 0 && $v['payorderid'] > 0) ? 1 : 0;
				$v['can_showcase'] = ($v['status'] == 3 && $v['isdel'] == 0 && ($v['output_image'] || $v['output_video'])) ? 1 : 0;
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
		}
		View::assign('statusMap',self::$statusMap);
		return View::fetch();
	}

	/**
	 * 手动退款（管理员发起；与 ApiPhotoWebhook::_autoRefund 同源逻辑）
	 * 前置：未退过款（refund_status=0）+ 已支付 + 金额>0 + 有 payorder
	 */
	public function refund(){
		$id = input('post.id/d');
		$reason = trim(input('post.reason')) ?: '管理员手动退款';
		$order = Db::name('photo_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$order) return json(['status'=>0,'msg'=>'订单不存在']);
		if($order['refund_status'] != 0) return json(['status'=>0,'msg'=>'该订单已有退款记录（幂等保护）']);
		if(!in_array($order['status'],[1,2,3,4])) return json(['status'=>0,'msg'=>'订单当前状态不允许退款']);
		$price = floatval($order['price']);
		if($price <= 0 || $order['payorderid'] <= 0) return json(['status'=>0,'msg'=>'免费单或无支付流水，无需渠道退款']);

		$payorder = Db::name('payorder')->where('aid',$order['aid'])->where('id',$order['payorderid'])->find();
		if(!$payorder || $payorder['status'] != 1) return json(['status'=>0,'msg'=>'支付流水不存在或未支付成功']);

		$rs = \app\common\Wxpay::refund(
			$order['aid'], $payorder['platform'], $payorder['ordernum'],
			$payorder['money'], $order['price'],
			'AI照相馆'.$reason, $order['bid'], $payorder
		);
		if(is_array($rs) && $rs['status'] == 1){
			Db::name('photo_order')->where('id',$order['id'])->update([
				'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
			]);
			\app\common\System::plog('AI照相馆订单手动退款 id='.$order['id'].' 单号'.$order['ordernum'].' 金额'.$order['price']);
			return json(['status'=>1,'msg'=>'退款成功，退款金额 ¥'.$order['price']]);
		}
		//退款失败：留痕不关账（与自动退款一致的人工处理路径）
		Db::name('photo_order')->where('id',$order['id'])->update([
			'refund_status' => 2,
			'error_msg'     => '手动退款失败:'.mb_substr(is_array($rs) ? (string)$rs['msg'] : 'unknown',0,300),
		]);
		\app\common\System::plog('AI照相馆订单手动退款失败 id='.$order['id']);
		return json(['status'=>0,'msg'=>'退款失败：'.(is_array($rs) ? $rs['msg'] : '渠道异常')]);
	}

	/**
	 * 设为/取消官网样片（模板三样片墙；仅已完成且有成品的订单）
	 * 样片仅公开展示成品本身，不含会员信息；取消后官网立即不再展示
	 */
	public function setshowcase(){
		$id = input('post.id/d');
		$order = Db::name('photo_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$order) return json(['status'=>0,'msg'=>'订单不存在']);
		if($order['status'] != 3 || $order['isdel'] != 0 || (!$order['output_image'] && !$order['output_video'])) return json(['status'=>0,'msg'=>'仅已完成且有成品的订单可设为样片']);
		$flag = $order['is_showcase'] ? 0 : 1;
		Db::name('photo_order')->where('id',$order['id'])->update(['is_showcase'=>$flag]);
		\app\common\System::plog('AI照相馆订单'.($flag?'设为':'取消').'官网样片 id='.$order['id']);
		return json(['status'=>1,'msg'=>$flag?'已设为官网样片':'已取消官网样片','data'=>['is_showcase'=>$flag]]);
	}

	/**
	 * 退款失败重置（处理完线下退款后归位，可再次发起或标记）
	 */
	public function resetrefund(){
		$id = input('post.id/d');
		Db::name('photo_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->where('refund_status',2)->update(['refund_status'=>0]);
		\app\common\System::plog('AI照相馆订单退款状态重置 id='.$id);
		return json(['status'=>1,'msg'=>'已重置，可重新发起退款']);
	}
}
