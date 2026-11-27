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

//管理员中心 - 订单管理
namespace app\controller;
use think\facade\Db;
class ApiAdminRestaurantOrderCommon extends ApiAdmin
{
	//备注(目前仅餐饮-预定类型使用)
	public function setremark(){
		$post = input('post.');
		$type = 'restaurant_booking';
		$orderid = $post['orderid'];
		$content = $post['content'];
		Db::name($type.'_order')->where(['aid'=>aid,'bid'=>bid,'id'=>$orderid])->update(['remark'=>$content]);
		return $this->json(['status'=>1,'msg'=>'设置完成']);
	}
	//删除订单(目前仅餐饮-预定类型使用)
	function delOrder(){
		$post = input('post.');
		$type = 'restaurant_booking';
		$orderid = input('post.orderid/d');
		$order = Db::name($type.'_order')->where(['id'=>$orderid,'aid'=>aid,'bid'=>bid])->find();
		if(!$order){
			return $this->json(['status'=>0,'msg'=>'删除失败，订单不存在']);
		}else{
			$rs = Db::name($type.'_order')->where(['id'=>$orderid,'aid'=>aid,'bid'=>bid])->delete();
            if(\app\common\Order::hasOrderGoodsTable($type)){
                $rs = Db::name($type.'_order_goods')->where(['orderid'=>$orderid,'aid'=>aid,'bid'=>bid])->delete();
            }

            // 预约点餐订单
	        if($type == 'restaurant_booking' && getcustom('restaurant_book_order')){
	            $restaurant_shop_order = Db::name('restaurant_shop_order')->where('aid',aid)->where('bid',bid)->where('isbook',1)->where('bookid',$orderid)->find();
	            if($restaurant_shop_order ){
	                Db::name('restaurant_shop_order')->where('aid',aid)->where('bid',bid)->where('id',$restaurant_shop_order['id'])->delete();
	               	Db::name('restaurant_shop_order_goods')->where('aid',aid)->where('bid',bid)->where('orderid',$restaurant_shop_order['id'])->delete();
	            }
	        }

            $typeName = \app\common\Order::getOrderTypeName($type);
            \app\common\System::plog('手机端后台'.$typeName.'删除'.$orderid.'，订单号：'.$order['ordernum']);
			return $this->json(['status'=>1,'msg'=>'删除成功']);
		}
	}
	//改为已支付(目前仅餐饮-预定类型使用)
	function ispay(){
		if(bid != 0) return json(['status'=>-4,'msg'=>'无操作权限']);
		$type = 'restaurant_booking';
		$orderid = input('post.orderid/d');
		Db::name($type.'_order')->where(['aid'=>aid,'id'=>$orderid,'bid'=>bid])->update(['status'=>1,'paytime'=>time(),'paytype'=>'后台支付']);
		if(\app\common\Order::hasOrderGoodsTable($type)){
            Db::name($type.'_order_goods')->where(['orderid'=>$orderid,'aid'=>aid,'bid'=>bid])->update(['status'=>1]);
        }

        // 预约点餐订单
        if($type == 'restaurant_booking' && getcustom('restaurant_book_order')){
            $restaurant_shop_order = Db::name('restaurant_shop_order')->where('aid',aid)->where('bid',bid)->where('status',0)->where('isbook',1)->where('bookid',$orderid)->find();
            if($restaurant_shop_order ){
                Db::name('restaurant_shop_order')->where('aid',aid)->where('bid',bid)->where('id',$restaurant_shop_order['id'])->update(['status'=>1,'paytime'=>time(),'paytype'=>'后台支付']);
               	Db::name('restaurant_shop_order_goods')->where('aid',aid)->where('bid',bid)->where('orderid',$restaurant_shop_order['id'])->update(['status'=>1]);
            }
        }
		//奖励积分
		$order = Db::name($type.'_order')->where(['aid'=>aid,'id'=>$orderid,'bid'=>bid])->find();
		if($order['givescore'] > 0){
			\app\common\Member::addscore(aid,$order['mid'],$order['givescore'],'购买奖励'.t('积分'));
		}
		return $this->json(['status'=>1,'msg'=>'操作成功']);
	}
	//退款驳回(目前仅餐饮-预定类型使用)
	function refundnopass(){
		$type = 'restaurant_booking';
		$orderid = input('post.orderid/d');
		$remark = input('post.remark');
		Db::name($type.'_order')->where(['id'=>$orderid,'aid'=>aid,'bid'=>bid])->update(['refund_status'=>3,'refund_checkremark'=>$remark]);
		$order = Db::name($type.'_order')->where(['id'=>$orderid,'aid'=>aid,'bid'=>bid])->find();

		if($type == 'restaurant_booking') $tourl = 'restaurant/booking/orderlist';
		// if($type == 'restaurant_shop') $tourl = 'restaurant/shop/orderlist';
		// if($type == 'restaurant_takeaway') $tourl = 'restaurant/takeaway/orderlist';
		//退款申请驳回通知
		$tmplcontent = [];
		$tmplcontent['first'] = '您的退款申请被商家驳回，可与商家协商沟通。';
		$tmplcontent['remark'] = $remark.'，请点击查看详情~';
		$tmplcontent['orderProductPrice'] = (string) $order['refund_money'];
		$tmplcontent['orderProductName'] = $order['title'];
		$tmplcontent['orderName'] = $order['ordernum'];
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
        $tmplcontentNew['thing2'] = $order['title'];//商品名称
        $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
		\app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_tuierror',$tmplcontent,m_url($tourl),$tmplcontentNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['amount3'] = $order['refund_money'];
		$tmplcontent['thing2'] = $order['title'];
		$tmplcontent['character_string1'] = $order['ordernum'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['amount3'] = $order['refund_money'];
		$tmplcontentnew['thing8'] = $order['title'];
		$tmplcontentnew['character_string4'] = $order['ordernum'];
		\app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_tuierror',$tmplcontentnew,$tourl,$tmplcontent);
		//短信通知
		$member = Db::name('member')->where(['id'=>$order['mid']])->find();
		$rs = \app\common\Sms::send(aid,$member['tel']?$member['tel']:$order['tel'],'tmpl_tuierror',['ordernum'=>$order['ordernum'],'reason'=>$remark]);
		return $this->json(['status'=>1,'msg'=>'退款已驳回']);
	}
	//退款通过(目前仅餐饮-预定类型使用)
	function refundpass(){
		$type = 'restaurant_booking';
		$orderid = input('post.orderid/d');
		$refund_desc = input('post.reason');
		$order = Db::name($type.'_order')->where(['id'=>$orderid,'aid'=>aid,'bid'=>bid])->find();
		if($order['status']!=1 && $order['status']!=2){
			return json(['status'=>0,'msg'=>'该订单状态不允许退款']);
		}
		Db::startTrans();
		$rs = \app\common\Order::refund($order,$order['refund_money'],$refund_desc);
		if($rs['status']==0){
			return json(['status'=>0,'msg'=>$rs['msg']]);
		}

		Db::name($type.'_order')->where(['id'=>$orderid,'aid'=>aid,'bid'=>bid])->update(['status'=>4,'refund_status'=>2,'refund_reason'=>$refund_desc]);
		if(\app\common\Order::hasOrderGoodsTable($type)){
            Db::name($type.'_order_goods')->where(['orderid'=>$orderid,'aid'=>aid,'bid'=>bid])->update(['status'=>4]);
        }

        // 预约点餐订单
        if($type == 'restaurant_booking' && getcustom('restaurant_book_order')){
            $restaurant_shop_order = Db::name('restaurant_shop_order')->where('aid',aid)->where('bid',bid)->where('status',1)->where('isbook',1)->where('bookid',$orderid)->find();
            if($restaurant_shop_order ){

            	$update = [];
            	$update['status'] = 4;
            	if($restaurant_shop_order['totalprice'] > 0 && $restaurant_shop_order['refund_status'] != 2){
            		$update['refund_reason'] = $order['refund_reason'];
	            	$update['refund_money'] =  $restaurant_shop_order['totalprice'];
	                $rs = \app\common\Order::refund($restaurant_shop_order,$update['refund_money'],$update['refund_reason']);
	                if($rs['status']==0){
	                	Db::rollback();
	                    return json(['status'=>0,'msg'=>$rs['msg']]);
	                }
	                $update['refund_status'] = 2;
	                $update['refund_time'] = time();
            	}
            	$update['closetime'] = time();

                Db::name('restaurant_shop_order')->where('aid',aid)->where('bid',bid)->where('id',$restaurant_shop_order['id'])->update($update);
                Db::name('restaurant_shop_order_goods')->where('aid',aid)->where('bid',bid)->where('orderid',$restaurant_shop_order['id'])->update(['status'=>4,'closetime'=>time()]);
            }
        }

		//积分抵扣的返还
		if($order['scoredkscore'] > 0){
			\app\common\Member::addscore(aid,$order['mid'],$order['scoredkscore'],'订单退款返还');
		}
		//扣除消费赠送积分
        \app\common\Member::decscorein(aid,$type,$order['id'],$order['ordernum'],'订单退款扣除消费赠送');
        Db::commit();
		//优惠券抵扣的返还
		if($order['coupon_rid'] > 0){
			\app\common\Coupon::refundCoupon2(aid,$order['mid'],$order['coupon_rid'],$order);
		}
		if($type == 'restaurant_booking') $tourl = 'restaurant/booking/orderlist';
		// if($type == 'restaurant_shop') $tourl = 'restaurant/shop/orderlist';
		// if($type == 'restaurant_takeaway') $tourl = 'restaurant/takeaway/orderlist';
		//退款成功通知
		$tmplcontent = [];
		if($type=='scoreshop'){
			$tmplcontent['first'] = '您的订单已经完成退款，'.$order['score_price'].t('积分').' + ¥'.$order['refund_money'].'已经退回您的付款账户，请留意查收。';
			$tmplcontent['orderProductPrice'] = $order['score_price'].t('积分').' + ¥'.$order['refund_money'];
		}else{
			$tmplcontent['first'] = '您的订单已经完成退款，¥'.$order['refund_money'].'已经退回您的付款账户，请留意查收。';
			$tmplcontent['orderProductPrice'] = $order['refund_money'];
		}
		$tmplcontent['remark'] = $remark.'，请点击查看详情~';
		$tmplcontent['orderProductName'] = $order['title'];
		$tmplcontent['orderName'] = $order['ordernum'];
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
        $tmplcontentNew['thing2'] = $order['title'];//商品名称
        $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
		\app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_tuisuccess',$tmplcontent,m_url($tourl),$tmplcontentNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['amount6'] = $order['refund_money'];
		$tmplcontent['thing3'] = $order['title'];
		$tmplcontent['character_string2'] = $order['ordernum'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['amount3'] = $order['refund_money'];
		$tmplcontentnew['thing6'] = $order['title'];
		$tmplcontentnew['character_string4'] = $order['ordernum'];
		\app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_tuisuccess',$tmplcontentnew,$tourl,$tmplcontent);

		//短信通知
		$member = Db::name('member')->where(['id'=>$order['mid']])->find();
		$rs = \app\common\Sms::send(aid,$member['tel']?$member['tel']:$order['tel'],'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$order['refund_money']]);

		return $this->json(['status'=>1,'msg'=>'已退款成功']);
	}
	//关闭订单(目前仅餐饮-预定类型使用)
	function closeOrder(){
		$type = 'restaurant_booking';
		$orderid = input('post.orderid/d');
		$order = Db::name($type.'_order')->where(['id'=>$orderid,'aid'=>aid,'bid'=>bid])->find();
		if(!$order || $order['status']!=0){
			return $this->json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
		}
		if(\app\common\Order::hasOrderGoodsTable($type)){
            //加库存
            $oglist = Db::name($type.'_order_goods')->where(['aid'=>aid,'orderid'=>$orderid])->select();
            if($oglist) {
                foreach($oglist as $og){
                    Db::name('restaurant_product_guige')->where(['aid'=>aid,'id'=>$og['ggid']])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("sales-".$og['num'])]);
                    Db::name('restaurant_product')->where(['aid'=>aid,'id'=>$og['proid']])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("sales-".$og['num'])]);
                }
            }
		}

		// 预约点餐订单
        if($type == 'restaurant_booking' && getcustom('restaurant_book_order')){
            $restaurant_shop_order = Db::name('restaurant_shop_order')->where('aid',aid)->where('bid',bid)->where('status',0)->where('isbook',1)->where('bookid',$orderid)->find();
            if($restaurant_shop_order ){
                Db::name('restaurant_shop_order')->where('aid',aid)->where('bid',bid)->where('id',$restaurant_shop_order['id'])->update(['status'=>4,'closetime'=>time()]);
               	Db::name('restaurant_shop_order_goods')->where('aid',aid)->where('bid',bid)->where('orderid',$restaurant_shop_order['id'])->update(['status'=>4,'closetime'=>time()]);
            }
        }

		//积分抵扣的返还
		if($order['scoredkscore'] > 0){
			\app\common\Member::addscore(aid,$order['mid'],$order['scoredkscore'],'订单退款返还');
		}
		//优惠券抵扣的返还
		if($order['coupon_rid'] > 0){
			\app\common\Coupon::refundCoupon2(aid,$order['mid'],$order['coupon_rid'],$order);
		}
		$rs = Db::name($type.'_order')->where(['id'=>$orderid,'aid'=>aid])->update(['status'=>4]);
        if(\app\common\Order::hasOrderGoodsTable($type)){
            Db::name($type.'_order_goods')->where(['orderid'=>$orderid,'aid'=>aid])->update(['status'=>4]);
        }
		return $this->json(['status'=>1,'msg'=>'操作成功']);
	}
}