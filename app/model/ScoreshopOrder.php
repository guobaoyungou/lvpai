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
use think\facade\Db;
use think\facade\Log;
class ScoreshopOrder
{
    //退款
	public static function refund($aid,$bid,$order,$orderid,$reason){
		if(!$order) return ['status'=>0,'msg'=>'订单不存在'];
		$refund_money = $order['totalprice'];
		if($order['status']!=1 && $order['status']!=2){
			return ['status'=>0,'msg'=>'该订单状态不允许退款'];
		}

        if($refund_money > 0) {
            $rs = \app\common\Order::refund($order,$refund_money,$reason);
            if($rs['status']==0){
                return ['status'=>0,'msg'=>$rs['msg']];
            }
        }

		Db::name('scoreshop_order')->where('id',$orderid)->where('aid',$aid)->update(['status'=>4,'closetime'=>time(),'refund_status'=>2,'refund_money'=>$refund_money,'refund_reason'=>$reason]);
		Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',$aid)->update(['status'=>4,'closetime'=>time()]);

		//退款减去商户销量
        $refund_num = Db::name('scoreshop_order_goods')->where('orderid',$orderid)->sum('num');
        \app\model\Payorder::addSales($orderid,'scoreshop',$order['aid'],$order['bid'],-$refund_num);
        //加库存减销量
        $order_goods = Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',$aid)->select()->toArray();
        foreach ($order_goods as $item) {
            Db::name('scoreshop_product')->where('aid',$aid)->where('id',$item['proid'])->update(['stock'=>Db::raw("stock+".$item['num'])]);
        }

        //积分返还
        if($order['totalscore'] > 0){
        	$aid2 = $aid;$mid2 = $order['mid'];
        	$remark = '订单退款返还';
        	$addscore_params = [];//其他参数
            \app\common\Member::addscore($aid2,$mid2,$order['totalscore'],$remark,'',0,0,1,$addscore_params);
        }
        //扣除消费赠送积分
        \app\common\Member::decscorein($aid,'scoreshop',$order['id'],$order['ordernum'],'订单退款扣除消费赠送');
		//退款退还佣金
		\app\common\Order::order_close_done($aid,$orderid,'scoreshop');
		//退款成功通知
		$tmplcontent = [];
		$tmplcontent['first'] = '您的订单已经完成退款，¥'.$refund_money.'已经退回您的付款账户，请留意查收。';
		$tmplcontent['remark'] = $reason.'，请点击查看详情~';
		$tmplcontent['orderProductPrice'] = $refund_money;
		$tmplcontent['orderProductName'] = $order['title'];
		$tmplcontent['orderName'] = $order['ordernum'];
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
        $tmplcontentNew['thing2'] = $order['title'];//商品名称
        $tmplcontentNew['amount3'] = $refund_money;//退款金额
		\app\common\Wechat::sendtmpl($aid,$order['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('pages/my/usercenter',$aid),$tmplcontentNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['amount6'] = $refund_money;
		$tmplcontent['thing3'] = $order['title'];
		$tmplcontent['character_string2'] = $order['ordernum'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['amount3'] = $refund_money;
		$tmplcontentnew['thing6'] = $order['title'];
		$tmplcontentnew['character_string4'] = $order['ordernum'];
		\app\common\Wechat::sendwxtmpl($aid,$order['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

		//短信通知
		$member = Db::name('member')->where('id',$order['mid'])->find();
		if($member['tel']){
			$tel = $member['tel'];
		}else{
			$tel = $order['tel'];
		}
		$rs = \app\common\Sms::send($aid,$tel,'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$refund_money]);
		
		\app\common\System::plog('积分商城订单退款'.$orderid.'，订单号：'.$order['ordernum']);
		return ['status'=>1,'msg'=>'已退款成功'];
	}

	//退款审核 驳回
	public static function refundnopass($aid,$orderid,$order=[],$remark=''){
		if(!$order){
			$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',$aid)->find();
		}
		if(!$order){
			return ['status'=>0,'msg'=>'订单不存在'];
		}
		Db::name('scoreshop_order')->where('id',$orderid)->where('aid',$aid)->update(['refund_status'=>3,'refund_checkremark'=>$remark]);
		//退款申请驳回通知
		$tmplcontent = [];
		$tmplcontent['first'] = '您的退款申请被商家驳回，可与商家协商沟通。';
		$tmplcontent['remark'] = $remark.'，请点击查看详情~';
		$tmplcontent['orderProductPrice'] = $order['refund_money'];
		$tmplcontent['orderProductName'] = $order['title'];
		$tmplcontent['orderName'] = $order['ordernum'];
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
        $tmplcontentNew['thing2'] = $order['title'];//商品名称
        $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
		\app\common\Wechat::sendtmpl($aid,$order['mid'],'tmpl_tuierror',$tmplcontent,m_url('pages/my/usercenter',$aid),$tmplcontentNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['amount3'] = $order['refund_money'];
		$tmplcontent['thing2'] = $order['title'];
		$tmplcontent['character_string1'] = $order['ordernum'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['amount3'] = $order['refund_money'];
		$tmplcontentnew['thing8'] = $order['title'];
		$tmplcontentnew['character_string4'] = $order['ordernum'];
		\app\common\Wechat::sendwxtmpl($aid,$order['mid'],'tmpl_tuierror',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);
		//短信通知
		$member = Db::name('member')->where('id',$order['mid'])->find();
		if($member['tel']){
			$tel = $member['tel'];
		}else{
			$tel = $order['tel'];
		}
		$rs = \app\common\Sms::send($aid,$tel,'tmpl_tuierror',['ordernum'=>$order['ordernum'],'reason'=>$remark]);
		\app\common\System::plog('积分商城订单退款驳回'.$orderid.'，订单号：'.$order['ordernum']);
		return ['status'=>1,'msg'=>'退款已驳回'];
	}
	//退款审核 通过
	public static function refundpass($aid,$orderid,$order=[],$remark=''){
		if(!$order){
			$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',$aid)->find();
		}
		if(!$order){
			return ['status'=>0,'msg'=>'订单不存在'];
		}
		if($order['status']!=1 && $order['status']!=2){
			return ['status'=>0,'msg'=>'该订单状态不允许退款'];
		}

        if($order['refund_money'] > 0) {
            $rs = \app\common\Order::refund($order,$order['refund_money'],$order['refund_reason']);
            if($rs['status']==0){
                return ['status'=>0,'msg'=>$rs['msg'] ? $rs['msg'] : 'error'];
            }
        }
		
		Db::name('scoreshop_order')->where('id',$orderid)->where('aid',$aid)->update(['status'=>4,'closetime'=>time(),'refund_status'=>2,'refund_checkremark'=>$remark]);
		Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',$aid)->update(['status'=>4,'closetime'=>time()]);
        //退款减去商户销量
        $refund_num = Db::name('scoreshop_order_goods')->where('orderid',$orderid)->sum('num');
        \app\model\Payorder::addSales($orderid,'scoreshop',$order['aid'],$order['bid'],-$refund_num);
        //加库存减销量
        $order_goods = Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',$aid)->select()->toArray();
        foreach ($order_goods as $item) {
            Db::name('scoreshop_product')->where('aid',$aid)->where('id',$item['proid'])->update(['stock'=>Db::raw("stock+".$item['num'])]);
        }
        //积分返还
        if($order['totalscore'] > 0){
            $aid2 = $aid;$mid2 = $order['mid'];
            $remark = '订单退款返还';
            $addscore_params = [];//其他参数
            \app\common\Member::addscore($aid2,$mid2,$order['totalscore'],$remark,'',0,0,1,$addscore_params);
        }
        //扣除消费赠送积分
        \app\common\Member::decscorein($aid,'scoreshop',$order['id'],$order['ordernum'],'订单退款扣除消费赠送');
		//退款退还佣金
		//退款成功通知
		$tmplcontent = [];
        $tmplcontent['first'] = '您的订单已经完成退款，';
        if ($order['refund_money']) {
            $tmplcontent['first'] .= '¥'.$order['refund_money'].' ';
        }
        if ($order['totalscore']) {
            $tmplcontent['first'] .= $order['totalscore']. t('积分',$aid) . '，已经退回您的付款账户，请留意查收。';
        }
		$tmplcontent['remark'] = $remark.'，请点击查看详情~';
		$tmplcontent['orderProductPrice'] = $order['refund_money'];
		$tmplcontent['orderProductName'] = $order['title'];
		$tmplcontent['orderName'] = $order['ordernum'];
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
        $tmplcontentNew['thing2'] = $order['title'];//商品名称
        $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
		\app\common\Wechat::sendtmpl($aid,$order['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('pages/my/usercenter',$aid),$tmplcontentNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['amount6'] = $order['refund_money'];
		$tmplcontent['thing3'] = $order['title'];
		$tmplcontent['character_string2'] = $order['ordernum'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['amount3'] = $order['refund_money'];
		$tmplcontentnew['thing6'] = $order['title'];
		$tmplcontentnew['character_string4'] = $order['ordernum'];
		\app\common\Wechat::sendwxtmpl($aid,$order['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

		//短信通知
		$member = Db::name('member')->where('id',$order['mid'])->find();
		if($member['tel']){
			$tel = $member['tel'];
		}else{
			$tel = $order['tel'];
		}
		$rs = \app\common\Sms::send($aid,$tel,'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$order['refund_money']]);
		
		\app\common\System::plog('积分商城订单退款审核通过并退款'.$orderid.'，订单号：'.$order['ordernum']);
		return ['status'=>1,'msg'=>'已退款成功'];

	}
}