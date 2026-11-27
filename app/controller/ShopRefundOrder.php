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
// | 商城-退款订单
// +----------------------------------------------------------------------
namespace app\controller;
use app\common\Order;
use think\facade\View;
use think\facade\Db;
class ShopRefundOrder extends Common
{
	//订单列表
    public function index(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = 'ro.'.input('param.field').' '.input('param.order');
			}else{
				$order = 'ro.id desc';
			}
			$where = [];
            $where[] = ['ro.aid','=',aid];
            if(bid==0){
                if(input('param.bid')){
                    $where[] = ['ro.bid','=',input('param.bid')];
                }elseif(input('param.showtype')==2){
                    $where[] = ['ro.bid','<>',0];
                }elseif(input('param.showtype')=='all'){
                    $where[] = ['ro.bid','>=',0];
                }else{
                    $where[] = ['ro.bid','=',0];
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
                        if($limitbids) $where[] = ['ro.bid','in',$limitbids];
                    }
                }
            }else{
                $where[] = ['ro.bid','=',bid];
            }
            if($this->mdid){
                $whereMd = 'ro.mdid='.$this->mdid;
                if(getcustom('wifiprint_print_ps_mendian')){
                    $whereMd .= ' or ro.uid ='.uid.' ';
                }
                $where[] = Db::raw($whereMd);
            }
            if(input('param.mid')) $where[] = ['ro.mid','=',input('param.mid')];
            if(input('param.refund_ordernum')) $where[] = ['ro.refund_ordernum','like','%'.input('param.refund_ordernum').'%'];
            if(input('param.orderid')) $where[] = ['ro.orderid','=',input('param.orderid')];
            if(input('param.ordernum')) $where[] = ['ro.ordernum','like','%'.input('param.ordernum').'%'];
            if(input('param.express_no')) $where[] = ['ro.express_no','like','%'.input('param.express_no').'%'];
            if(input('param.linkman')) $where[] = ['o.linkman','like','%'.input('param.linkman').'%'];
            if(input('param.tel')) $where[] = ['o.tel','like','%'.input('param.tel').'%'];
            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['ro.createtime','>=',strtotime($ctime[0])];
                $where[] = ['ro.createtime','<',strtotime($ctime[1]) + 86400];
            }
            if(input('?param.status') && input('param.status') === '0'){
                $where[] = ['ro.refund_status','=',0];
            }elseif(input('param.status') == 1){
                $where[] = ['ro.refund_status','=',1];
            }elseif(input('param.status') == 2){
                $where[] = ['ro.refund_status','=',2];
            }elseif(input('param.status') == 3){
                $where[] = ['ro.refund_status','=',3];
            }elseif(input('param.status') == 4 || input('param.status') == 41){
                $where[] = ['ro.refund_status','=',4];
                if(input('param.status') == 41){
	                $where[] = ['ro.isexpress','=',1];
	            }else{
	            	$where[] = ['ro.isexpress','=',0];
	            }
            }elseif(input('param.status') == 5){
                $where[] = ['ro.refund_status','=',5];
            }elseif(input('param.status') == 6){
                $where[] = ['ro.refund_status','=',6];
            }elseif(input('param.status') == 7){
                $where[] = ['ro.refund_status','=',7];
            }elseif(input('param.status') == 8){
                $where[] = ['ro.refund_status','=',8];
            }

            if(input('param.refund_type')) $where[] = ['ro.refund_type','=',input('param.refund_type')];

            if(getcustom('supply_zhenxin') || getcustom('supply_qidingdong')){
                if(input('?param.source') && input('param.source')!==''){
                    $source = input('param.source');
                    if($source == 'self'){
                        $where[] = ['ro.issource','=',0];
                    }else if($source == 'supply_qidingdong'){
                        $where[] = ['ro.source_source','=',$source];
                    }else{
                        $where[] = ['ro.issource','=',1];
                        $where[] = ['ro.source','=',$source];
                    }
                }
                if(input('param.zxservice_sn')) $where[] = ['ro.zxservice_sn','like','%'.input('param.zxservice_sn').'%'];
            }
            $count = 0 + Db::name('shop_refund_order')->alias('ro')->leftJoin('shop_order o','ro.orderid=o.id')->where($where)->count('ro.id');
            //echo M()->_sql();
            $list = Db::name('shop_refund_order')->alias('ro')->leftJoin('shop_order o','ro.orderid=o.id')->where($where)->field('ro.*,o.tel,o.freight_id,o.freight_type,o.express_no as order_express_no,o.express_content as order_express_content,o.freight_price')->page($page,$limit)->order($order)->select()->toArray();

            foreach($list as $k=>$vo){
				$oglist = Db::name('shop_refund_order_goods')->where('aid',aid)->where('refund_orderid',$vo['id'])->select()->toArray();
				$goodsdata=array();
                $goodsdata_length = count($oglist);
				foreach($oglist as $key => $og){
                    $goodshtmlshow = '';
					if($key > 2){
						$goodshtmlshow = '<div class="order-goods-item hide">';
					}else{
						$goodshtmlshow = '<div class="order-goods-item">';
					}
                    $ogremark = '';
                    $gtype = Db::name('shop_order_goods')->where('id',$og['ogid'])->value('gtype');
                    if($gtype && $gtype==1){
                        $ogremark = '<span style="color:#f00;">【赠品】</span>';
                    }
					$goodsdata[] = $goodshtmlshow.
						'<div class="table-imgbox"><img lay-src="'.$og['pic'].'" src="'.PRE_URL.'/static/admin/layui/css/modules/layer/default/loading-2.gif"></div>'.
						'<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
							'<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$og['name'].$ogremark.'</div>'.
							'<div style="padding-top:0px;color:#f60"><span style="color:#888">'.$og['ggname'].'</span></div>'.
							'<div style="padding-top:0px;color:#f60;">￥'.$og['sell_price'].' × '.$og['refund_num'].'</div>'.
						'</div>'.
					'</div>';
                    if($key > 2 && $key+1 == $goodsdata_length){
						$goodsdata[].='<div style="clear:both;margin:10px auto 0;width: 50px;cursor: pointer;text-align: center;user-select:none;color:#080" onclick="putAway(this)">展开 &#9660</div>';
					}
				}
				$list[$k]['goodsdata'] = implode('',$goodsdata);
				if($vo['bid'] > 0){
					$list[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$vo['bid'])->value('name');
				}else{
					$list[$k]['bname'] = '平台自营';
				}

                if($vo['refund_type'] == 'refund') {
                    $list[$k]['refund_type_label'] = '退款';
                }elseif($vo['refund_type'] == 'return') {
                    $list[$k]['refund_type_label'] = '退货退款';
                }elseif($vo['refund_type'] == 'exchange') {
                    $list[$k]['refund_type_label'] = '换货';
                }

                $list[$k]['cancheck'] = true;
                if(getcustom('supply_zhenxin') || getcustom('supply_qidingdong')){
                    if($vo['issource'] && ($vo['source'] == 'supply_zhenxin' || $vo['source_source'] == 'supply_qidingdong')){
                        $list[$k]['cancheck'] = false;
                    }
                }

                //门店自提和同城配送类型退货判断 
                if($vo['refund_type'] != 'refund' && $vo['refund_type'] != 'exchange'){
                    if($vo['freight_type'] == 1 || $vo['freight_type'] == 2){
                        //是否通过快递发货 ，不是则退款类型可直接退款
                        if(empty($vo['order_express_no']) && empty($vo['order_express_content'])){
                            $list[$k]['refund_type'] = 'refund';
                        }
                    }
                }

                if(getcustom('wx_express_intracity')){
                    $wxtc_order = Db::name('peisong_order')->where('aid',aid)->where('orderid',$vo['orderid'])->where('type','shop_order')->whereNotNull('wxtc_wx_order_id')->find();
                    if($wxtc_order ){
                        if($wxtc_order['status'] != 10 && $wxtc_order['wxtc_ifquxiao'] == 0){
                            $list[$k]['wxtc_peisongorder_id'] = $wxtc_order['id'];
                        }

                        $wxtc_store = Db::name('wx_express_intracity_store')->where('aid',aid)->where('wx_store_id',$wxtc_order['wxtc_wx_store_id'])->find();

                        $stje = $vo['refund_money'];
                        $yfxs = $wyjxs = '';
                        if($vo['refund_status'] == 2 ){
                            if($wxtc_order['wxtc_ifquxiao'] == 2 && $vo['freight_price']){
                                $stje = bcsub($stje,$vo['freight_price'],2);
                                $yfxs = '<div>运费：'.$vo['freight_price'].'</div>';
                            }
                            if($wxtc_store['liquidated_damages_type'] == 0){
                                $stje = bcsub($stje,$wxtc_order['wxtc_deductfee'],2);
                                $wyjxs = '<div>违约金：'.$wxtc_order['wxtc_deductfee'].'</div>';
                            }
                            //配送违约金会员承担
                            $list[$k]['refund_money'] = '<div>'.$vo['refund_money'].'</div>'.$yfxs.$wyjxs.'<div>实退：'.$stje.'</div>';
                        }
                    }
                }

				//快递公司信息
				// $expressdata = '';
				// if($vo['express_content']){
				// 	$express_content = json_decode($vo['express_content'],true);
				// 	if($express_content){
				// 		foreach($express_content as $ev){
				// 			$expressdata .= '快递公司：'.$ev['express_com'].'<br>';
				// 			$expressdata .= '快递单号：'.$ev['express_no'].'<br>';
				// 		}
				// 	}
				// }
				// $list[$k]['expressdata'] = $expressdata;
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list]);
		}
        $hasprint = 0;
        if(getcustom('shoporder_refund_wifiprint')){
            $hasprint = 1;
        }
        View::assign('hasprint',$hasprint);

        if(bid){
            $returnInfo = Db::name('business')->where('id',bid)->where('aid',aid)->field('return_name,return_tel,return_province,return_city,return_area,return_address')->find();
        }else{
            $returnInfo = getShopSet(aid,'return_name,return_tel,return_province,return_city,return_area,return_address');
        }
        $returnInfo = $returnInfo?$returnInfo:'';
        View::assign('returnInfo',$returnInfo);
        View::assign('express_data',express_data(['aid'=>aid,'bid'=>bid]));
        if(getcustom('business_shop_refund_order')){
            if(input('param.showtype')==2){
                $bwhere = [];
                $bwhere[] = ['aid','=',aid];
                $business_list = Db::name('business')->where($bwhere)->field('id,name')->select()->toArray();
                View::assign('business_list',$business_list);
            }
        }
        if(getcustom('supply_zhenxin')){
            $zhenxinname = '甄新汇选';
            $webinfo = getSysset('webinfo');
            if($webinfo){
                $zhenxinname = $webinfo['zxname']??'甄新汇选';
            }
            View::assign('zhenxinname',$zhenxinname);
        }

        if(!bid){
            $return_skipreturn = getShopSet(aid,'return_skipreturn');
        }else{
            $return_skipreturn = Db::name('business')->where('id',bid)->value('return_skipreturn');
        }
        View::assign('return_skipreturn',$return_skipreturn);

        //页签数量统计（与列表页签一致的 aid/bid 范围）
        $tab_where = [];
        $tab_where[] = ['aid','=',aid];
        if(bid==0){
            $bid = input('param.bid/d', 0);
            if($bid){
                $tab_where[] = ['bid','=',$bid];
            }elseif(input('param.showtype')==2){
                $tab_where[] = ['bid','<>',0];
            }elseif(input('param.showtype')=='all'){
            }else{
                $tab_where[] = ['bid','=',0];
            }
        }else{
            $tab_where[] = ['bid','=',bid];
        }
        //待审核数量
        $daishenhe_count = Db::name('shop_refund_order')->where($tab_where)->where('refund_status',1)->count();
        View::assign('daishenhe_count',$daishenhe_count);
        //待退货数量（审核通过且买家未寄回）
        $daituihuo_count = Db::name('shop_refund_order')->where($tab_where)->where('refund_status',4)->where('isexpress',0)->count();
        View::assign('daituihuo_count',$daituihuo_count);

		return View::fetch();
    }
	//订单详情
	public function getdetail(){
		$orderid = input('param.orderid');
		if(bid != 0){
			$order = Db::name('shop_refund_order')->where('aid',aid)->where('bid',bid)->where('id',$orderid)->find();
		}else{
			$order = Db::name('shop_refund_order')->where('aid',aid)->where('id',$orderid)->find();
		}
        if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
		if($order['refund_type'] == 'refund') {
            $order['refund_type_label'] = '退款';
        }elseif($order['refund_type'] == 'return') {
            $order['refund_type_label'] = '退货退款';
        }elseif($order['refund_type'] == 'exchange') {
            $order['refund_type_label'] = '换货';
        }
		if($order['refund_pics']) {
            $order['refund_pics'] = explode(',', $order['refund_pics']);
            foreach ($order['refund_pics'] as $item) {
                $order['refund_pics_html'] .= '<img src="'.$item.'" width="200"/>';
            }
        }
        $order['refundMoneyTotal'] =  Db::name('shop_refund_order')->where('aid',aid)->where('bid',bid)->where('orderid',$order['orderid'])->where('refund_status',2)->sum('refund_money');
		$oglist = Db::name('shop_refund_order_goods')->where('aid',aid)->where('refund_orderid',$orderid)->select()->toArray();
        foreach($oglist as &$og){
            $og['gtype'] = Db::name('shop_order_goods')->where('id',$og['ogid'])->value('gtype');
        }
        unset($og);
		$member = Db::name('member')->field('id,nickname,headimg,realname,tel,wxopenid,unionid')->where('id',$order['mid'])->find();
		if(!$member) $member = ['id'=>$order['mid'],'nickname'=>'','headimg'=>''];
		if(bid != 0){
			$orderdetail = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',bid)->find();
		}else{
			$orderdetail = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->find();
		}
        //学校信息
        if(getcustom('school_product')){
            $shopOrder = Db::name('shop_order')->where('id',$order['orderid'])->field('id,school_id,grade_id,class_id,member_content')->find();
            $school = '';
            if($shopOrder['school_id']){
                $school_name = Db::name('school')->where('aid',aid)->where('id',$shopOrder['school_id'])->value('name');
                $school_name && $school .=$school_name;
            }
            if($shopOrder['grade_id']){
                $grade_name = Db::name('school_class')->where('aid',aid)->where('id',$shopOrder['grade_id'])->value('name');
                $grade_name && $school .=' '. $grade_name;
            }
            if($shopOrder['class_id']){
                $class_name = Db::name('school_class')->where('aid',aid)->where('id',$shopOrder['class_id'])->value('name');
                $class_name && $school .=' '. $class_name;
            }
            $order['school_info'] = $school;
            $member_content = '';
            if($shopOrder['member_content']){
                $member_content_list = $shopOrder['member_content']?json_decode($shopOrder['member_content'],true):[];
                foreach ($member_content_list as $mk=>$mv){
                    if($mv['key']!='upload'){
                        $member_content .=' '. $mv['value'];
                    }
                }
            }
            $order['member_content'] = $member_content;
        }
        if(getcustom('pay_money_combine')){
            if($orderdetail['combine_money'] && $orderdetail['combine_money'] > 0){
                if(!empty($orderdetail['paytype'])){
                    $orderdetail['paytype'] .= ' + '.t('余额').'支付';
                }else{
                    $orderdetail['paytype'] .= t('余额').'支付';
                }
            }
        }
        $order['cancheck'] = true;
        if(getcustom('supply_zhenxin') || getcustom('supply_qidingdong')){
            if($order['issource'] && ($order['source'] == 'supply_zhenxin' || $order['source_source'] == 'supply_qidingdong')){
                $order['cancheck'] = false;
            }
        }
        //判断是否有回寄信息
        if($order['refund_status'] ==4 && !$order['isexpress']){
            if(!$order['return_address'] && !$order['return_name']){
                $order['return_address'] = '等待商家填写';
            }
        }
        $newoglist = [];
        if(getcustom('shop_order_exchange_product')){
            $newoglist = Db::name('shop_refund_order_goods_exchange')->where('aid',aid)->where('refund_orderid',$orderid)->select()->toArray();
        }

        $miandanst = $this->adminSet['miandanst'];
        //2.6.7新增 物流助手独立设置
        $miandanset = Db::name('miandan_set')->where('aid',aid)->where('bid',bid)->find();
        if($miandanset) {
            $miandanst = $miandanset['status'];
        }
        if($order['bid']==0 && $miandanst==1 && in_array('wx',$this->platform) && ($member['wxopenid'] || $member['unionid'])){ //可以使用小程序物流助手发货
            //$canmiandan = 1;
            $canmiandan = 0;
        }else{
            $canmiandan = 0;
        }
        $rdata = ['order'=>$order,'oglist'=>$oglist,'member'=>$member,'orderdetail'=>$orderdetail,'canmiandan'=>$canmiandan,'newoglist'=>$newoglist];
        if(getcustom('return_component')){
            $isopen = \app\model\ShopOrder::checkReturnComponent(aid);
            if($isopen){
                if(!$order['return_id']){
                    $returnField = 'return_name,return_tel,return_province,return_city,return_area,return_address';
                    if(bid > 0){
                        $return = Db::name('business')->where('aid',aid)->where('id',bid)->field($returnField)->find();
                    }else{
                        $return = getShopSet(aid,$returnField);
                    }
                    $return['show_return_address'] = true;
                    $rdata['return'] = $return;
                }else{
                    //查询退货状态
                    $result = \app\common\WxDelivery::returnQuery(aid,$order['return_id']);
                    if($result['status']==1){
                        $rdata['returndetail'] = $result['data'];
                    }else{
                        $rdata['returndetail'] = '';
                    }
                }
            }
        }

        if(getcustom('wx_express_intracity')){
            $rdata['wxtc_refund_money'] = $order['refund_money'];
            $wxtc_order = Db::name('peisong_order')->where('aid',aid)->where('orderid',$order['orderid'])->where('type','shop_order')->whereNotNull('wxtc_wx_order_id')->find();
            if($wxtc_order ){
                if($wxtc_order['status'] != 10 && $wxtc_order['wxtc_ifquxiao'] == 0){
                    $rdata['wxtc_order_msg'] = '订单存在进行中的配送单，请取消配送单后再进行操作';
                }

                if($wxtc_order['wxtc_ifquxiao'] == 2){
                    //取消失败 扣除运费
                    $rdata['wxtc_refund_money'] = bcsub($rdata['wxtc_refund_money'],$orderdetail['freight_price'],2);
                }

                $rdata['wxtc_deductfee'] = $wxtc_order['wxtc_deductfee'] ?? 0;

                $wxtc_store = Db::name('wx_express_intracity_store')->where('aid',aid)->where('wx_store_id',$wxtc_order['wxtc_wx_store_id'])->find();
                if($rdata['wxtc_deductfee'] > 0 ){
                    if($wxtc_store['liquidated_damages_type'] == 0){
                        //配送违约金会员承担
                        $rdata['wxtc_refund_money'] = bcsub($rdata['wxtc_refund_money'],$rdata['wxtc_deductfee'],2);
                    }
                }

                $rdata['wxtc_ifquxiao'] = $wxtc_order['wxtc_ifquxiao'];
            }
        }

        //快递鸟配送单状态
        if($orderdetail['freight_type'] ==2){
            $kdniao_order_status = Db::name('kdniao_express_order')->where('orderid',$orderdetail['id'])->where('ordertype','shop')->where('aid',aid)->where('bid',$orderdetail['bid'])->where('order_method','create')->value('order_status');
            $rdata['kdniao_order_status'] = $kdniao_order_status;
        }
		return json($rdata);
	}

	//退款审核
	public function refundCheck(){
		$orderid = input('post.orderid/d');
		$st = input('post.st/d');
		$remark = input('post.remark');
		if(bid == 0){
			$order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->find();
			$orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->find();
		}else{
			$order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->where('bid',bid)->find();
			$orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',bid)->find();
		}
        if(getcustom('supply_zhenxin') || getcustom('supply_qidingdong')){
            if($order['issource'] && ($order['source'] == 'supply_zhenxin' || $order['source_source'] == 'supply_qidingdong')){
                return json(['status'=>0,'msg'=>'甄新汇选商品，暂不支持此操作']);
            }
        }
        if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
        $reog = Db::name('shop_refund_order_goods')->where('refund_orderid',$orderid)->select();
        if($st == 2){
            $refundnopass = \app\model\ShopOrder::refundChecknopass(aid,bid,$orderid,$order,$orderOrigin,$reog,$this->adminSet,$remark);
            return json($refundnopass);
        }else{
            //查询快递鸟配送单
            if($orderOrigin['freight_type'] ==2){
                $kdniao_order_status = Db::name('kdniao_express_order')->where('orderid',$orderOrigin['id'])->where('ordertype','shop')->where('aid',aid)->where('bid',$orderOrigin['bid'])->where('order_method','create')->value('order_status');
                if($kdniao_order_status && $kdniao_order_status < 300){
                    $kdn_msg = '请前往扩展-同城配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
                    if ($orderOrigin['bid'] > 0){
                        if(!getcustom('express_maiyatian') && !getcustom('express_tongcheng_business') && !getcustom('wx_express_intracity')){
                            $kdn_msg = '请前往扩展-快递鸟配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
                        }
                    }
                    return json(['status'=>0,'msg'=>$kdn_msg]);
                }
            }

            $refundnopass = \app\model\ShopOrder::refundCheckpass(aid,bid,$orderid,$order,$orderOrigin,$reog,$this->adminSet,$remark);
            return json($refundnopass);
        }
	}

    //退货退款-审核
    public function returnCheck(){
        $orderid = input('post.orderid/d');
        $st = input('post.st/d');
        $remark = input('post.remark');
		if(bid == 0){
			$order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->find();
			$orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->find();
		}else{
			$order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->where('bid',bid)->find();
			$orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',bid)->find();
		}
        if(getcustom('supply_zhenxin') || getcustom('supply_qidingdong')){
            if($order['issource'] && ($order['source'] == 'supply_zhenxin' || $order['source_source'] == 'supply_qidingdong')){
                return json(['status'=>0,'msg'=>'该商品暂不支持此操作']);
            }
        }
        if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
        if($orderOrigin['status']!=1 && $orderOrigin['status']!=2 && !(getcustom('mendian_upgrade') && $orderOrigin['status'] == 8)){
            return json(['status'=>0,'msg'=>'该订单状态不允许退款']);
        }

        $shopset = getShopSet(aid);
        if(getcustom('shoporder_refund_sendcoupon')){
            //退款是否关联优惠券，关联则购买赠送的优惠券使用了，商品不能退款
            if($shopset['return_sendcoupon']){
                $countCouponRecord = Db::name('coupon_record')->where('mid',$orderOrigin['mid'])->where('source','shop')->where('orderid',$orderOrigin['id'])->where('status',1)->count();
                if($countCouponRecord) return json(['status' => 0, 'msg' => '该订单所赠送的'.t('优惠券').'已使用，不能退款']);
            }
        }

        $refundUpdate = [];
        $refundUpdate['refund_status']      = 4;
        $refundUpdate['refund_checkremark'] = $remark;
        $refundUpdate['return_passtime']   = time();

        $returnField = 'return_name,return_tel,return_province,return_city,return_area,return_address';
        if(bid > 0){
            $return = Db::name('business')->where('aid',aid)->where('id',bid)->field($returnField)->find();
        }else{
            if(bid == 0 && $order['bid'] > 0){
                $return = Db::name('business')->where('aid',aid)->where('id',$order['bid'])->field($returnField)->find();
            }else{
                $return = getShopSet(aid,$returnField);
            }
        }
        if(empty($return) || empty($return['return_tel']) || empty($return['return_name']) || empty($return['return_province']) || empty($return['return_address'])){
        	if(!bid){
        		return json(['status'=>0,'msg'=>'请先在菜单商城-系统设置中设置完整的退货地址信息']);
        	}else{
        		return json(['status'=>0,'msg'=>'请先在菜单系统-系统设置中设置完整的退货地址信息']);
        	}
        }

        //查询快递鸟配送单
        if($orderOrigin['freight_type'] ==2){
            $kdniao_order_status = Db::name('kdniao_express_order')->where('orderid',$orderOrigin['id'])->where('ordertype','shop')->where('aid',aid)->where('bid',$orderOrigin['bid'])->where('order_method','create')->value('order_status');
            if($kdniao_order_status && $kdniao_order_status < 300){
                $kdn_msg = '请前往扩展-同城配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
                if ($orderOrigin['bid'] > 0){
                    if(!getcustom('express_maiyatian') && !getcustom('express_tongcheng_business') && !getcustom('wx_express_intracity')){
                        $kdn_msg = '请前往扩展-快递鸟配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
                    }
                }
                return json(['status'=>0,'msg'=>$kdn_msg]);
            }
        }

        $refundUpdate['return_name']     = $return['return_name'];
        $refundUpdate['return_tel']      = $return['return_tel'];
        $refundUpdate['return_province'] = $return['return_province'];
        $refundUpdate['return_city']     = $return['return_city'];
        $refundUpdate['return_area']     = $return['return_area'];
        $refundUpdate['return_address']  = $return['return_address'];

        if(getcustom('return_component')){
            $isopen = \app\model\ShopOrder::checkReturnComponent(aid);
            if($isopen){
                //创建退货订单
                $return_addr = [
                    'name'=>$return['return_name'],
                    'mobile'=>$return['return_tel'],
                    'country'=>'中国',
                    'province'=>$return['return_province'],
                    'city'=>$return['return_city'],
                    'area'=>$return['return_area'],
                    'address'=>$return['return_address']
                ];
                $result = \app\common\WxDelivery::returnAdd(aid,$orderid,$return_addr);
                if($result['status']!=1){
                    return json(['status'=>0,'msg'=>'退货ID失败：'.$result['msg']]);
                }
            }
        }

        Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->where('bid',$order['bid'])->update($refundUpdate);
        //退款减去商户销量
//        $refund_num = Db::name('shop_refund_order_goods')->where('refund_orderid',$orderid)->sum('refund_num');
//        \app\model\Payorder::addSales($orderOrigin['id'],'shop',$orderOrigin['aid'],$orderOrigin['bid'],-$refund_num);
//		if($orderOrigin['fromwxvideo'] == 1){
//			\app\common\Wxvideo::aftersaleupdate($order['orderid'],$order['id']);
//		}
        //erp旺店通退款
        if(getcustom('erp_wangdiantong')){
            if($orderOrigin['wdt_status']==1){
                $reog = Db::name('shop_refund_order_goods')->where('refund_orderid',$orderid)->where('wdt_status',1)->select()->toArray();
                if($reog){
                    $c = new \app\custom\Wdt(aid,$order['bid']);
                    $c->orderRefund($orderOrigin,$order,$reog);
                }
            }
        }
       
        //退款同意通知
        $tmplcontent = [];
        $tmplcontent['first'] = '商家已同意您的退货退款申请，请及时联系商家退货，商家收到退货后将进行退款';
        $tmplcontent['remark'] = $remark.'，请点击查看详情~';
        $tmplcontent['orderProductPrice'] = $order['refund_money'];
        $tmplcontent['orderProductName'] = $orderOrigin['title'];
        $tmplcontent['orderName'] = $order['ordernum'];
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
        $tmplcontentNew['thing2'] = $orderOrigin['title'];//商品名称
        $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
        \app\common\Wechat::sendtmpl(aid,$orderOrigin['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
        //订阅消息
        $tmplcontent = [];
        $tmplcontent['amount6'] = $order['refund_money'];
        $tmplcontent['thing3'] = $orderOrigin['title'];
        $tmplcontent['character_string2'] = $order['ordernum'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['amount3'] = $order['refund_money'];
		$tmplcontentnew['thing6'] = $orderOrigin['title'];
		$tmplcontentnew['character_string4'] = $order['ordernum'];
        \app\common\Wechat::sendwxtmpl(aid,$orderOrigin['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

        //短信通知
//        $member = Db::name('member')->where('id',$order['mid'])->find();
//        if($member['tel']){
//            $tel = $member['tel'];
//        }else{
//            $tel = $orderOrigin['tel'];
//        }
//        $rs = \app\common\Sms::send(aid,$tel,'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$order['refund_money']]);


		//聚水潭售后订单审核通过等待退货
        if(getcustom('jushuitan') && $this->adminSet['jushuitankey'] && $this->adminSet['jushuitansecret']){
			$type='普通退货';
			//创建聚水潭售後订单
			$rs = \app\custom\Jushuitan::refund($order,'WAIT_BUYER_RETURN_GOODS','BUYER_RECEIVED',$type);
		}

        if(getcustom('erp_hupun')){
            $wln = new \app\custom\Hupun(aid);
            $wln->orderReturn($orderid);
        }
        \app\common\System::plog('商城订单退款审核通过等待退货'.$orderid.'，订单号：'.$order['ordernum']);
        return json(['status'=>1,'msg'=>'审核通过']);

    }
	//退货退款-退款操作
	public function refund(){
		$orderid = input('post.orderid/d');
		if(bid == 0){
			$order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->find();
			$orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->find();
		}else{
			$order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->where('bid',bid)->find();
			$orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',bid)->find();
		}
        //查询是否是退货退款直接退款
        $opttype = input('?param.opttype')?input('param.opttype/s'):'';
        if($opttype && $opttype == 'skipreturn'){
            if(!bid){
                $return_skipreturn = getShopSet(aid,'return_skipreturn');
            }else{
                $return_skipreturn = Db::name('business')->where('id',bid)->value('return_skipreturn');
            }
            if(!$return_skipreturn){
                return json(['status'=>0,'msg'=>'系统设置跳过退货功能未开启，不能直接退款']);
            }
        }
        if(getcustom('supply_zhenxin') || getcustom('supply_qidingdong')){
            if($order['issource'] && ($order['source'] == 'supply_zhenxin' || $order['source'] == 'supply_qidingdong')){
                return json(['status'=>0,'msg'=>'该商品暂不支持此操作']);
            }
        }
        if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
        if(getcustom('wx_express_intracity')){
            $wxtc_deductfee = 0;
            $wxtc_order = Db::name('peisong_order')->where('aid',aid)->where('orderid',$order['orderid'])->where('type','shop_order')->whereNotNull('wxtc_wx_order_id')->find();
            if($wxtc_order ){

                if($wxtc_order['status'] != 10 && $wxtc_order['wxtc_ifquxiao'] == 0){
                    return json(['status'=>0,'msg'=>'订单存在进行中的配送单，请取消配送单后再进行操作']);
                }

                if($wxtc_order['wxtc_ifquxiao'] == 2){
                    //取消失败 扣除运费
                    $order['refund_money'] = bcsub($order['refund_money'],$orderOrigin['freight_price'],2);
                }

                $wxtc_store = Db::name('wx_express_intracity_store')->where('aid',aid)->where('wx_store_id',$wxtc_order['wxtc_wx_store_id'])->find();
                $wxtc_deductfee = $wxtc_order['wxtc_deductfee'] ?? 0;
                if($wxtc_deductfee > 0 && $wxtc_store['liquidated_damages_type'] == 0){
                    //配送违约金会员承担
                    $order['refund_money'] = bcsub($order['refund_money'],$wxtc_deductfee,2);
                }
            }
        }

        //本次退金额，使用订单内关联的payorder退款
        $refund_money = $order['refund_money'];
		if($orderOrigin['status']!=1 && $orderOrigin['status']!=2 && !(getcustom('mendian_upgrade') && $orderOrigin['status'] == 8)){
			return json(['status'=>0,'msg'=>'该订单状态不允许退款']);
		}

        $shopset = getShopSet(aid);

        //查询快递鸟配送单
        if($orderOrigin['freight_type'] ==2){
            $kdniao_order_status = Db::name('kdniao_express_order')->where('orderid',$orderOrigin['id'])->where('ordertype','shop')->where('aid',aid)->where('bid',$orderOrigin['bid'])->where('order_method','create')->value('order_status');
            if($kdniao_order_status && $kdniao_order_status < 300){
                $kdn_msg = '请前往扩展-同城配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
                if ($orderOrigin['bid'] > 0){
                    if(!getcustom('express_maiyatian') && !getcustom('express_tongcheng_business') && !getcustom('wx_express_intracity')){
                        $kdn_msg = '请前往扩展-快递鸟配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
                    }
                }
                return json(['status'=>0,'msg'=>$kdn_msg]);
            }
        }

        $is_refund = 1;
        if(getcustom('shop_product_fenqi_pay')){
            if($orderOrigin['is_fenqi'] == 1){
                $rs = \app\common\Order::fenqi_refund($orderOrigin,$refund_money,$order['refund_reason']);
                if($rs['status']==0){
                    return json(['status'=>0,'msg'=>$rs['msg']]);
                }            
                $is_refund = 0;
            }
            
        }
        if($is_refund){
            $params = ['refund_order'  => $order];
            if(getcustom('pay_money_combine')){
                //如果是组合支付，退款需要判断余额、微信、支付宝退款部分
                if($orderOrigin['combine_money']>0 && ($orderOrigin['combine_wxpay']>0 || $orderOrigin['combine_alipay']>0)){
                    //refund_combine 1 走shop_refund_order 退款;2 走shop_order 退款
                    $params = [
                        'refund_combine'=> 1,
                    ];
                }
            }
            if(getcustom('buy_selectmember') || getcustom('product_presell')){
                $refund_money -= $order['already_refund_money'];//去掉已退款的金额
                $balance_refund_money = 0;//尾款退金额，使用订单关联的尾款payorder退款
                if($orderOrigin['balance_pay_status'] == 1 && $orderOrigin['balance_price'] && $orderOrigin['balance_price']>0){
                    //查询尾款支付订单是否存在
                    $resdata = \app\model\ShopOrder::order_balance_refund($orderOrigin,$orderOrigin['totalprice'],$refund_money);
                    if(!$resdata || $resdata['status'] == 0){
                        if(!$resdata){
                            return json(['status'=>0,'msg'=>'退款金额处理出错']);
                        }else{
                            return json($resdata);
                        }
                    }
                    $refund_money = $resdata['refund_money'];
                    $balance_refund_money = $resdata['balance_refund_money'];
                    $balance_payorder = $resdata['balance_payorder'];
                }
            }
            if($refund_money>0){
                $rs = \app\common\Order::refund($orderOrigin,$refund_money,$order['refund_reason'],$params);
                if($rs['status']==0){
                    return json(['status'=>0,'msg'=>$rs['msg']]);
                }
                if(getcustom('buy_selectmember') || getcustom('product_presell')){
                    if($orderOrigin['presellstatus'] == 2){
                        Db::name('shop_refund_order')->where('id',$order['id'])->inc('already_refund_money',$refund_money)->update();
                        Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',$order['bid'])->inc('refund_money',$refund_money)->update();
                    }
                }
            }
            if(getcustom('buy_selectmember') || getcustom('product_presell')){
                //从尾款上退款
                if($balance_refund_money > 0){
                    $orderOrigin2 = $orderOrigin;
                    $orderOrigin2['totalprice'] = $orderOrigin2['balance_price'];
                    $orderOrigin2['ordernum']   = $balance_payorder['ordernum'];
                    $rs = \app\common\Order::refund($orderOrigin2,$balance_refund_money,$order['refund_reason']);
                    if($rs['status']==0){
                        $msg = '尾款部分退款失败￥'.$balance_refund_money.'：';
                        //若$refund_money大于0，则标记部分退款
                        if($refund_money>0){
                            Db::name('shop_refund_order')->where('id',$orderid)->update(['refund_faireason'=>$msg.$rs['msg']]);
                        }
                        if($refund_money>0){
                        	$msg = '定金部分退款成功￥'.$refund_money.'，'.$msg;
                        }
                        return json(['status'=>0,'msg'=>$msg.$rs['msg']]);
                    }
                    Db::name('shop_refund_order')->where('id',$orderid)->inc('already_balance_refund_money',$balance_refund_money)->update();
                }
            }
        }

        $up = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->where('bid',$order['bid'])->update(['refund_status'=>2]);
        if(!$up) return json(['status'=>0,'msg'=>'退款失败']);

        $reOrder = Db::name('shop_refund_order')->where('orderid',$order['orderid'])->where('refund_status', 'in', [2,4])->where('aid',aid)->select();
        $refundTotal = 0;
        foreach ($reOrder as $item) {
            //refund_status 本单=4也算，其他单必须=2才算  0取消 1申请退款审核中 2已同意退款 4同意待退货 3已驳回
            if($item['id'] == $orderid || ($item['id'] != $orderid && $item['refund_status'] == 2)){
                $refundTotal += $item['refund_money'];
            }
        }

        if(getcustom('wx_express_intracity')){
            if($orderOrigin['wxtc_wx_order_id']){
                //取消配送违约金
                $refundTotal = bcadd($refundTotal, $wxtc_deductfee, 2);
            }
        }

        //退款减去商户销量
        $refund_num = Db::name('shop_refund_order_goods')->where('refund_orderid',$orderid)->sum('refund_num');
        \app\model\Payorder::addSales($orderOrigin['id'],'shop',$orderOrigin['aid'],$orderOrigin['bid'],-$refund_num);

        //整单全部退时 返还积分和优惠券
        $canRefundNum = 0;
        $prolist = Db::name('shop_order_goods')->where('orderid',$orderOrigin['id'])->select()->toArray();
        foreach ($prolist as $key => $item) {
            $canRefundNum += $item['num'] - $item['refund_num'];
            if(getcustom('product_chinaums_subsidy') && $item['subsidy_id'] && $item['cred_frozen_no']){
                //国补-撤销提交
                $adminSet = getAdminSet($order['aid']);
                $thisProduct = Db::name('shop_product')->where('id',$item['proid'])->find();
                $record = Db::name('chinaums_subsidy_apply')->where('aid',$item['aid'])->where('id',$item['subsidy_id'])->find();
                $brand = Db::name('shop_brand')->where('id',$thisProduct['brand_id'])->value('name');
                $subsidy = new \app\custom\ChinaumsSubsidy($item['aid']);
                $refundData = [];
                $refundData['credFrozenNo'] = $item['cred_frozen_no'];
                $refundData['transDate'] = date('Ymd',time());
                $refundData['transTime'] = date('His',time());
                $refundData['orderNo'] = $order['refund_ordernum'];
                $refundData['originOrderNo'] = $order['ordernum'];
                $refundData['payChannel'] = "UnionPay";
                $refundData['subsidyAmt'] = $orderOrigin['subsidy_amount']*100;
                $refundData['addCode'] = $subsidy->addCode($orderOrigin['area2']);
                $refundData['address'] = $orderOrigin['address'];
                $refundData['saleModels'] = 0;
                $refundData['uniscid'] = $adminSet['uniscid'];
                $refundData['barcode'] = $thisProduct['barcode'];
                $refundData['authCode'] = $record['auth_code'];
                $refundData['brand'] = $brand;
                $refundData['corpName'] = $adminSet['company_name'];
                $subsidy->authCodeRefund($refundData);
            }
        }

        $reog = Db::name('shop_refund_order_goods')->where('refund_orderid',$orderid)->select()->toArray();
        if(getcustom('product_presell')){
            //预售商品退款金额 = 定金+尾款金额
            if($orderOrigin['presellstatus']>0){
                $orderOrigin['totalprice'] = $orderOrigin['totalprice'] + $orderOrigin['balance_price'];
            }
        }
        if($canRefundNum == 0 && $refundTotal >= $orderOrigin['totalprice']) {
            //整单退款
            Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',$order['bid'])->update(['status'=>4,'closetime'=>time(),'refund_status'=>2, 'refund_money' => $refundTotal]);
            Db::name('shop_order_goods')->where('orderid',$order['orderid'])->where('aid',aid)->where('bid',$order['bid'])->update(['status'=>4,'closetime'=>time()]);
            if(getcustom('extend_supply_center')){
                //标记选品中心订单状态
                if($order['source'] == 'supply_center'){
                    $center_order = Db::name('supply_center_order')->where('orderid',$order['orderid'])->where('ordertype','shop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                    if($center_order){
                        Db::name('supply_center_order')->where('id',$center_order['id'])->update(['status'=>4,'closetime'=>time()]);
                    }
                    $center_product = Db::name('supply_center_product')->where('id',$order['sproid'])->where('aid',$order['aid'])->find();
                }
            }
            //积分抵扣的返还
            if($orderOrigin['scoredkscore'] > 0){
                \app\common\Member::addscore(aid,$orderOrigin['mid'],$orderOrigin['scoredkscore'],'订单退款返还');
            }
            //扣除消费赠送积分
            \app\common\Member::decscorein(aid,'shop',$orderOrigin['id'],$orderOrigin['ordernum'],'订单退款扣除消费赠送');
            //优惠券抵扣的返还
            if($orderOrigin['coupon_rid'] > 0){
                //Db::name('coupon_record')->where('aid',aid)->where(['mid'=>$orderOrigin['mid'],'id'=>$orderOrigin['coupon_rid']])->update(['status'=>0,'usetime'=>'']);
                //优惠券退换 更换公用方法
                \app\common\Coupon::refundCoupon(aid,$orderOrigin['mid'],$orderOrigin['coupon_rid'],$orderOrigin);
            }

            if(getcustom('deposit')){
                //计次券 应该返回次数
                if($orderOrigin['water_coupon_rid']){
                    $couponrecord_list = Db::name('coupon_record')->where('aid',aid)->where('mid',$orderOrigin['mid'])->where('id','in',$orderOrigin['water_coupon_rid'])->select()->toArray();
                    $water_coupon_num_array = explode(',',$orderOrigin['water_coupon_num']);
                    foreach($couponrecord_list as $key=>$couponrecord){
                        $water_coupon_num = $water_coupon_num_array[$key];//对应的数量
                        $used_count = $couponrecord['used_count'] - $water_coupon_num;
                        $update =[
                            'status' => 0,
                            'used_count'=> $used_count <=0?0:$used_count
                        ];
                        Db::name('coupon_record')->where('aid',aid)->where(['mid'=>$orderOrigin['mid'],'id'=>$couponrecord['id']])->update($update);
                        //核销记录删除
                        Db::name('hexiao_order')->where('aid',aid)->where('ordernum',$orderOrigin['ordernum'])->where('orderid',$couponrecord['id'])->limit($water_coupon_num)->delete();
                    }
                }
            }
            //元宝返回
            if(getcustom('pay_yuanbao') && $orderOrigin['is_yuanbao_pay'] ==1 && $orderOrigin['total_yuanbao']>0){
                \app\common\Member::addyuanbao(aid,$orderOrigin['mid'],$orderOrigin['total_yuanbao'],'订单退款返还');
            }

            if(getcustom('money_dec')){
                if($orderOrigin['dec_money']>0){
                    \app\common\Member::addmoney(aid,$orderOrigin['mid'],$orderOrigin['dec_money'],t('余额').'抵扣返回，订单号: '.$orderOrigin['ordernum']);
                }
            }
            if(getcustom('extend_supply_center')){
                if(aid != 1 && $orderOrigin['source'] == 'supply_center' && $orderOrigin['allsecond_price']> 0 && $orderOrigin['admin_money_status'] == 1){
                    \app\common\Admin::addmoney(aid,$orderOrigin['allsecond_price'],'商城商品订单退款返回，订单号：'.$orderOrigin['ordernum'],'',$orderOrigin['id'],'shop');
                }
            }

            //整单退款时退余额抵扣的额度
            if(getcustom('yx_invite_cashback')){
				//取消邀请返现
				\app\custom\OrderCustom::cancel_invitecashbacklog(aid,$orderOrigin,'订单退款');
			}
            //退款退还佣金
            if(getcustom('commission_orderrefund_deduct')){
                \app\common\Fenxiao::refundFenxiao(aid,$orderOrigin['id'],'shop');
            }
			if(getcustom('mendian_upgrade')){
				$admin = Db::name('admin')->where('id',aid)->field('mendian_upgrade_status')->find();
				if($admin['mendian_upgrade_status']==1){
					 \app\custom\Mendian::updateCommission($orderOrigin);
				}
			}
			//恢复额度
			if(getcustom('business_sales_quota')){
				if($orderOrigin['bid']>0){
					$business = Db::name('business')->where(['aid'=>aid,'id'=>$orderOrigin['bid']])->field('kctime,kctype')->find();
					$quotalog = Db::name('business_salesquota_log')->where(['aid'=>aid,'bid'=>$orderOrigin['bid'],'orderid'=>$orderOrigin['id']])->find();
					$remark = '订单：'.$orderOrigin['ordernum'].'退款';
					\app\common\Business::addsalesquota(aid,$orderOrigin['bid'],-$quotalog['money'],$remark,$orderOrigin['id']);	
				}
			}
            if(getcustom('member_goldmoney_silvermoney')){
                //返回银值抵扣
                if($orderOrigin['silvermoneydec']>0){
                    $res = \app\common\Member::addsilvermoney(aid,$orderOrigin['mid'],$orderOrigin['silvermoneydec'],t('银值').'抵扣返回，订单号: '.$orderOrigin['ordernum'],$orderOrigin['ordernum']);
                }
                //返回金值抵扣
                if($orderOrigin['goldmoneydec']>0){
                    $res = \app\common\Member::addgoldmoney(aid,$orderOrigin['mid'],$orderOrigin['goldmoneydec'],t('金值').'抵扣返回，订单号: '.$orderOrigin['ordernum'],$orderOrigin['ordernum']);
                }
            }
            if(getcustom('member_dedamount')){
                //返回抵抗金抵扣
                if($orderOrigin['dedamount_dkmoney']>0){
                    $params=['orderid'=>$orderOrigin['id'],'ordernum'=>$orderOrigin['ordernum'],'paytype'=>'shop','opttype'=>'return'];
                    \app\common\Member::adddedamount(aid,$orderOrigin['bid'],$orderOrigin['mid'],$orderOrigin['dedamount_dkmoney'],'抵扣金抵扣返回，订单号: '.$orderOrigin['ordernum'],$params);
                }
            }
            if(getcustom('member_shopscore')){
                //返回产品积分抵扣
                if($orderOrigin['shopscore']>0 && $orderOrigin['shopscore_status'] == 1){
                    $params=['orderid'=>$orderOrigin['id'],'ordernum'=>$orderOrigin['ordernum'],'paytype'=>'shop'];
                    \app\common\Member::addshopscore(aid,$orderOrigin['mid'],$orderOrigin['shopscore'],t('产品积分').'抵扣返回，订单号: '.$orderOrigin['ordernum'],$params);
                }
            }
            if(getcustom('score_account2')){
                //返回红包抵扣
                $params=['orderid'=>$orderOrigin['id'],'ordernum'=>$orderOrigin['ordernum'],'paytype'=>'shop'];
                if($orderOrigin['usehongbao']>0){
                    \app\common\Member::addhongbao(aid,$orderOrigin['mid'],$orderOrigin['usehongbao'],t('红包').'抵扣返回，订单号: '.$orderOrigin['ordernum'],$orderOrigin['bid'],0,0,$params);
                }
                //扣除消费赠送红包
                $givelog = Db::name('member_hongbao_log')->where('aid',$orderOrigin['aid'])->where('paygive',1)->where('hongbao','>',0)->where($params)->select()->toArray();
                $params[] = ['canminus' => true];
                foreach($givelog as $k => $v){
                    \app\common\Member::addhongbao(aid,$orderOrigin['mid'],-$v['hongbao'],'订单退款扣除，订单号: '.$orderOrigin['ordernum'],$orderOrigin['bid'],0,0,$params);
                }
            }
           // if(getcustom('wx_express_intracity') && $orderOrigin['wxtc_wx_order_id']){
           //     $cancel_reasoneee = \app\custom\WxExpressIntracity::cancel_reason;

           //     $cancel_reason_id = 1;
           //     foreach ($cancel_reasoneee as $key => $item){
           //         if($item == $orderOrigin['wxtc_cancel_reason']){
           //             $cancel_reason_id = $key;
           //             break;
           //         }
           //     }
           //     //取消微信同城配送
           //     $psqxres = \app\custom\WxExpressIntracity::cancelorder(aid,['wxtc_wx_order_id' => $orderOrigin['wxtc_wx_order_id'],'cancel_reason_id' => $cancel_reason_id]);
           //     Db::name('shop_refund_order')->where('aid', aid)->where('id', $orderid)->update(['wxtc_cancel_notify' => jsonEncode($psqxres)]);
           //     if($psqxres['status'] != 1){
           //         return json(['status'=>0,'msg'=>$psqxres['msg']]);
           //     }
           // }
        } else {
            //部分退款
            Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',$order['bid'])->inc('refund_money',$order['refund_money'])->update(['refund_status'=>2]);
            if(getcustom('buy_selectmember') || getcustom('product_presell')){
                //需要减去已加过的金额
                if($order['already_refund_money'] && $order['already_refund_money']>0){
                    Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',$order['bid'])->dec('refund_money',$order['already_refund_money'])->update();
                }
            }
            //重新计算佣金
            \app\common\Order::updateCommission($prolist,$reog);

			//恢复额度
			if(getcustom('business_sales_quota')){
				if($orderOrigin['bid']>0){
					$business = Db::name('business')->where(['aid'=>aid,'id'=>$orderOrigin['bid']])->field('kctime,kctype')->find();
					//$quotalog = Db::name('business_salesquota_log')->where(['aid'=>aid,'mid'=>$orderOrigin['mid'],'orderid'=>$orderOrigin['id']])->find();
					$remark = '订单：'.$orderOrigin['ordernum'].'退款';
					\app\common\Business::addsalesquota(aid,$orderOrigin['bid'],-$order['refund_money'],$remark,$orderOrigin['id']);	
				}
			}
            //判断当前订单是否全部退款 退款关闭
            $total_num = Db::name('shop_order_goods')->where('orderid', $order['orderid'])->where('aid', aid)->field("SUM(`num`) as total_num,SUM(`refund_num`) as total_refund_num")->find();
            if ($total_num['total_num'] == $total_num['total_refund_num']) {
                if($refundTotal >= $orderOrigin['totalprice']){
                    Db::name('shop_order')->where('id', $order['orderid'])->where('aid', aid)->update(['status' => 4,'closetime'=>time(), 'refund_status' => 2]);
                    Db::name('shop_order_goods')->where('orderid', $order['orderid'])->where('aid', aid)->update(['status' => 4,'closetime'=>time()]);
                }else{
                    Db::name('shop_order')->where('id', $order['orderid'])->where('aid', aid)->update(['refund_status' => 2]);
                }
            }
        }
        \app\common\Order::order_close_done(aid,$order['orderid'],'shop');
        //退服务费
        if(getcustom('product_service_fee')){
            if($order['refund_service_fee'] > 0){
                \app\common\Member::addServiceFee(aid,$orderOrigin['mid'],$order['refund_service_fee'],'订单退款返还');
            }
        }
        //恢复库存 删除销量
        $is_mendian_usercenter = 0;
        if(getcustom('mendian_usercenter') && $orderOrigin['mdid']){
            $is_mendian_usercenter = 1;
        }
        foreach ($reog as $item) {
            $addstock = true;
            //若已发货已完成状态订单，仅退款不给增加库存
            if($order['refund_type'] == 'refund' && ($orderOrigin['status'] == 2 || $orderOrigin['status'] == 3) ){
                $addstock = false;
            }
            if($addstock){
                if($is_mendian_usercenter==1){
                    //门店中心增加门店库存
                    \app\custom\MendianUsercenter::addMendianStock(aid,$orderOrigin['lock_mdid'],$item['proid'],$item['ggid'],$item['refund_num']);
                }
                if($is_mendian_usercenter==0){
                    Db::name('shop_guige')->where('aid',aid)->where('id',$item['ggid'])->update(['stock'=>Db::raw("stock+".$item['refund_num'])]);
                    Db::name('shop_product')->where('aid',aid)->where('id',$item['proid'])->update(['stock'=>Db::raw("stock+".$item['refund_num'])]);
                }
            }else{
                //标记订单未退库存
                Db::name('shop_refund_order')->where('id',$order['id'])->update(['isrefundstock'=>0]);
            }
            //份额改为失效

            //退款后商品库存为大于0时，上架商品
            if(getcustom('product_delisted_soldout')) {
                $stock_pro = Db::name('shop_product')->where('aid',aid)->where('id',$item['proid'])->field('stock,status,ischecked')->find();
                if($stock_pro['stock'] > 0 && $stock_pro['status'] == 0 && $stock_pro['ischecked'] == 1){
                    Db::name('shop_product')->where('aid',aid)->where('id',$item['proid'])->update(['status' =>1]);
                }
            }
            if(getcustom('shoporder_refund_sendcoupon')){
                //退款是否关联优惠券，关联则退款时赠送的优惠券也同时失效
                if($shopset['return_sendcoupon']){
                    Db::name('coupon_record')->where('mid',$orderOrigin['mid'])->where('source','shop')->where('orderid',$orderOrigin['id'])->where('proid',$item['proid'])->where('status',0)->where('endtime','>',time())->update(['endtime'=>time()]);
                }
            }

            if(getcustom('gufeng_waimao_custom')){
                //退回贴单费
                $og = Db::name('shop_order_goods')->where('id',$item['ogid'])->field('id,mid,orderid,proid,ggid,name,tiedan_price,fuwu_price')->find();
                $tiedan_price = bcmul($og['tiedan_price'],$item['refund_num'],2);
                if($tiedan_price>0){
                    $remark = '订单ID'.$og['orderid'].'产品【'.$og['name'].'】退单增加'.t('贴单费');
                    \app\custom\MemberCustom::add_tiedan(aid,$og['mid'],$tiedan_price,$og['orderid'],$og['proid'],$og['ggid'],$remark,'order_return');
                }
                //退回运营服务费
                $og_fuwu_price = bcmul($og['fuwu_price'],$item['refund_num'],2);
                if($og_fuwu_price>0 && $orderOrigin['fuwu_price_status']==1){//todo
                    $payorder_fuwu = Db::name('payorder')
                        ->where('aid',aid)
                        ->where('id',$orderOrigin['payorderid_fuwu'])
//                        ->where('type','shop_fuwu')
                        ->where('status',1)
                        ->find();
                    $order_fuwu = $orderOrigin;
                    $order_fuwu['paytypeid'] = $payorder_fuwu['paytypeid'];
                    $order_fuwu['ordernum'] = $payorder_fuwu['ordernum'];
                    $params['payorder'] = $payorder_fuwu;
                    $remark = '订单ID'.$og['orderid'].'产品【'.$og['name'].'】退单退回'.t('运营服务费',aid);
                    $rs = \app\common\Order::refund($order_fuwu,$og_fuwu_price,$remark,$params);
                    Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',$order['bid'])
                        ->inc('refund_fuwu_price',$og_fuwu_price)->update();

                }
            }
        }
		if($orderOrigin['fromwxvideo'] == 1){
			\app\common\Wxvideo::aftersaleupdate($order['orderid'],$order['id']);
		}
		
		//聚水潭售后订单
        if(getcustom('jushuitan') && $this->adminSet['jushuitankey'] && $this->adminSet['jushuitansecret']){
			$type='普通退货';
			//创建聚水潭售後订单
			$rs = \app\custom\Jushuitan::refund($order,'SUCCESS','SELLER_RECEIVED',$type);
		}
        if(getcustom('erp_hupun')){
            $wln = new \app\custom\Hupun(aid);
            $wln->orderReturn($orderid,2);
        }

		if($orderOrigin['platform'] == 'toutiao'){
			\app\common\Ttpay::pushorder(aid,$orderOrigin['ordernum'],6);
		}

        if(getcustom('transfer_order_parent_check')) {
            //订单退款减分销数据统计的单量
            \app\common\Fenxiao::decTransferOrderCommissionTongji(aid, $orderOrigin['mid'], $order['orderid'], 2);
        }
       
		//退款成功通知
		$tmplcontent = [];
		$tmplcontent['first'] = '您的订单已经完成退款，¥'.$order['refund_money'].'已经退回您的付款账户，请留意查收。';
		$tmplcontent['remark'] = $order['refund_reason'].'，请点击查看详情~';
		$tmplcontent['orderProductPrice'] = $order['refund_money'];
		$tmplcontent['orderProductName'] = $order['title'];
		$tmplcontent['orderName'] = $order['ordernum'];
        $tmplcontentNew = [];
        $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
        $tmplcontentNew['thing2'] = $order['title'];//商品名称
        $tmplcontentNew['amount3'] = $order['refund_money'];//退款金额
		\app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['amount6'] = $order['refund_money'];
		$tmplcontent['thing3'] = $order['title'];
		$tmplcontent['character_string2'] = $order['ordernum'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['amount3'] = $order['refund_money'];
		$tmplcontentnew['thing6'] = $orderOrigin['title'];
		$tmplcontentnew['character_string4'] = $order['ordernum'];
		\app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

		//短信通知
		$member = Db::name('member')->where('id',$order['mid'])->find();
		if($member['tel']){
			$tel = $member['tel'];
		}else{
			$tel = $order['tel'];
		}
		$rs = \app\common\Sms::send(aid,$tel,'tmpl_tuisuccess',['ordernum'=>$order['ordernum'],'money'=>$order['refund_money']]);

        $plog = '商城订单退款订单ID:'.$orderid.'，订单号：'.$order['ordernum'];
		if($opttype && $opttype == 'skipreturn'){
            $plog = '商城订单跳过退货直接退款订单ID:'.$orderid.'，订单号：'.$order['ordernum'];
        }
		\app\common\System::plog($plog);
		return json(['status'=>1,'msg'=>'已退款成功']);
	}

    //删除
    public function del(){
        $id = input('post.id/d');

        $order = Db::name('shop_refund_order')->where('id',$id)->where('aid',aid)->find();
        if(!$order) return json(['status'=>0,'msg'=>'订单不存在']);
        if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的订单']);
                }
            }
        }

		if(bid == 0){
			Db::name('shop_refund_order')->where('aid',aid)->where('id',$id)->delete();
			Db::name('shop_refund_order_goods')->where('aid',aid)->where('refund_orderid',$id)->delete();
		}else{
			Db::name('shop_refund_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->delete();
			Db::name('shop_refund_order_goods')->where('aid',aid)->where('bid',bid)->where('refund_orderid',$id)->delete();
		}
        \app\common\System::plog('商城订单退款删除'.$id.'，订单号：'.$order['ordernum']);
        return json(['status'=>1,'msg'=>'删除成功']);
    }
    //打印小票
    public function wifiprint(){
        $id = input('post.id/d');
        $rs = \app\common\Wifiprint::print(aid,'shop_refund',$id,0);
        return json($rs);
    }

    //查退款订单物流
	public function getExpress(){
		$orderid = input('post.orderid/d');
		$st = input('post.st/d');
		$order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->find();
        if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
		$list = [];
		if($order['express_content'] && !$st) {
		    $expressArr = json_decode($order['express_content'],true);
		    foreach ($expressArr as $express) {
                if($express['express_com'] == '顺丰速运' || $express['express_com'] == '中通快递'){
                    $totel = $order['tel'];
                    $express['express_no'] = $express['express_no'].":".substr($totel,-4);
                }
				if($express['express_ogids']){
					$oglist = Db::name('shop_order_goods')->where('aid',aid)->where('id','in',$express['express_ogids'])->select()->toArray();
				}else{
					$oglist = [];
				}
                $list[] = [
                    'express_no' => $express['express_no'],
                    'express_com' => $express['express_com'],
                    'express_data' => \app\common\Common::getwuliu($express['express_no'],$express['express_com'],'', aid),
					'oglist'=>$oglist,
                ];
            }
        }
        if(getcustom('shop_order_exchange_product') && $order['exchange_express_content'] && $st == 1) {
            $expressArr1 = json_decode($order['exchange_express_content'],true);
            foreach ($expressArr1 as $express1) {
                if($express1['exchange_express_com'] == '顺丰速运' || $express1['exchange_express_com'] == '中通快递'){
                    $totel = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->value('tel');
                    $express1['exchange_express_no'] = $express1['exchange_express_no'].":".substr($totel,-4);
                }
                if($express1['express_ogids']){
                    $oglist = Db::name('shop_order_goods')->where('aid',aid)->where('id','in',$express1['express_ogids'])->select()->toArray();
                }else{
                    $oglist = [];
                }
                $list[] = [
                    'express_no' => $express1['exchange_express_no'],
                    'express_com' => $express1['exchange_express_com'],
                    'express_data' => \app\common\Common::getwuliu($express1['exchange_express_no'],$express1['exchange_express_com'],'', aid),
                    'oglist'=>$oglist,
                ];
            }
        }
		return json(['status'=>1,'data'=>$list]);
	}

    //填写寄回地址
    public function writeReturnaddress(){
        $orderid = input('post.orderid/d');
        $order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->find();
        if(!$order){
            return json(['status'=>0,'msg'=>'订单不存在']);
        }
        if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
        if($order['refund_status']!=4 || $order['isexpress']){
            return json(['status'=>0,'msg'=>'订单状态不符']);
        }
        if($order['return_name'] && $order['return_address']){
            return json(['status'=>0,'msg'=>'已有寄回地址']);
        }
        $updata = [];
        $updata['return_name'] = input('post.return_name')?input('post.return_name'):'';
        $updata['return_tel']  = input('post.return_tel')?input('post.return_tel'):'';
        $updata['return_province'] = input('post.return_province')?input('post.return_province'):'';
        $updata['return_city']     = input('post.return_city')?input('post.return_city'):'';
        $updata['return_area']     = input('post.return_area')?input('post.return_area'):'';
        $updata['return_address']  = input('post.return_address')?input('post.return_address'):'';
        $up = Db::name('shop_refund_order')->where('id',$orderid)->update($updata);
        \app\common\System::plog('商城退款订单填写寄回地址'.$orderid.'，订单号：'.$order['ordernum']);
        return json(['status'=>1,'msg'=>'操作成功']);
    }

    /**
     * 换货订单操作
     * 开发文档：https://doc.weixin.qq.com/sheet/e3_AV4AYwbFACwhK9lmw4HTpWYpjlp8K?scode=AHMAHgcfAA0dXW7gYuAeYAOQYKALU&tab=BB08J2
     * @author: liud
     * @time: 2024/12/25 上午10:31
     */
    public function orderExchange(){
        if(getcustom('shop_order_exchange_product')){
            $orderid = input('post.orderid/d');
            $st = input('post.st/d');
            $order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->find();
            if(!$order){
                return json(['status'=>0,'msg'=>'订单不存在']);
            }
            if(getcustom('admin_user_business_range')){
                if(bid == 0 && $order['bid']!= 0){
                    //管理商户范围
                    $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                    if($limitbids){
                        if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                    }
                }
            }
            if($st == 1){
                //确认收到货
                if($order['refund_status']!=4){
                    return json(['status'=>0,'msg'=>'订单状态不符']);
                }

                Db::name('shop_refund_order')->where('id',$orderid)->update(['refund_status' => 8]);
                \app\common\System::plog('商城换货订单确认收到货,换货结束'.$orderid.'，订单号：'.$order['ordernum']);
            }elseif ($st == 2){
                //换货驳回
                $exchange_reject_reason = input('post.exchange_reject_reason');
                if($order['refund_status']!=4){
                    return json(['status'=>0,'msg'=>'订单状态不符']);
                }
                if(!$exchange_reject_reason){
                    return json(['status'=>0,'msg'=>'请填写驳回原因']);
                }
                Db::name('shop_refund_order')->where('id',$orderid)->update(['refund_status' => 6,'exchange_reject_reason'=> trim($exchange_reject_reason)]);
                \app\common\System::plog('商城换货订单驳回'.$orderid.'，订单号：'.$order['ordernum']);
            }elseif ($st == 3){
                //发货
                if($order['refund_status']!=5){
                    return json(['status'=>0,'msg'=>'订单状态不符']);
                }

                $updata = [];
                $updata['exchange_express_com'] = input('post.express_com')?input('post.express_com'):'';
                $updata['exchange_express_no']  = input('post.express_no')?input('post.express_no'):'';
                $updata['exchange_express_content'] = jsonEncode([['exchange_express_com'=>$updata['exchange_express_com'],'exchange_express_no'=>$updata['exchange_express_no']]]);
                $updata['exchange_expresstime'] = time();
                $updata['refund_status'] = 7;
                Db::name('shop_refund_order')->where('id',$orderid)->update($updata);
                \app\common\System::plog('商城换货订单发货'.$orderid.'，订单号：'.$order['ordernum']);
            }

            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    /**
     * 取消微信同城配送单
     * @author: liud
     * @time: 2025/11/12 16:07
     */
    public function quwxtcpeis(){
        if(getcustom('wx_express_intracity')){
            $id = input('post.id');
            $where = [];
            $where[] = ['aid','=',aid];
            if(bid > 0){
                $where[] = ['bid','=',bid];
            }
            $where[] = ['id','=',$id];
            $psorderlist = Db::name('peisong_order')->where($where)->find();
            if(!$psorderlist){
                return json(['status'=>0,'msg'=>'配送单不存在']);
            }

            if($psorderlist['status'] == 4){
                return json(['status'=>0,'msg'=>'配送单已配送完成']);
            }

            if(in_array($psorderlist['status'],[3])){
                Db::name('peisong_order')->where('aid',aid)->where('id',$psorderlist['id'])->update(['wxtc_ifquxiao'=>2]);
                return json(['status'=>0,'msg'=>'商品配送中无法取消配送单，商品将照常送达。仍要退款请继续操作订单退款']);
            }
            $cancel_reason_id = 99;
            //取消微信同城配送
            $psqxres = \app\custom\WxExpressIntracity::cancelorder(aid,['wxtc_wx_order_id' => $psorderlist['wxtc_wx_order_id'],'cancel_reason_id' => $cancel_reason_id]);
            if($psqxres['status'] != 1){
                Db::name('peisong_order')->where('aid',aid)->where('id',$psorderlist['id'])->update(['wxtc_ifquxiao'=>2,'wxtc_cancel_notify' => jsonEncode($psqxres['data'])]);
                return json(['status'=>0,'msg'=>'配送单取消失败，原因：'.$psqxres['msg'].'。仍要退款请继续操作订单退款']);
            }

            Db::name('peisong_order')->where('aid',aid)->where('id',$psorderlist['id'])->update(['status'=>10,'wxtc_ifquxiao'=>1,'wxtc_deductfee'=>$psqxres['data']['data']['deductfee'] ? $psqxres['data']['data']['deductfee'] / 100 : 0,'wxtc_cancel_notify' => jsonEncode($psqxres['data'])]);
            Db::name($psorderlist['type'])->where('aid',aid)->where('id',$psorderlist['orderid'])->update(['express_com'=>'','express_no'=>'','send_time'=>'','status'=>1,'wxtc_wx_order_id' =>null]);
            \app\common\System::plog('订单退款处取消微信同城配送订单'.implode(',',$id).'，订单号：'.$psorderlist['ordernum']);
            return json(['status'=>1,'msg'=>'配送单取消成功。请继续操作订单退款']);
        }
    }

    public function qidingdongRefundCheck(){
        if(getcustom('supply_qidingdong')){
            $orderid = input('post.orderid/d');
            $st = input('post.st/d');
            $remark = input('post.remark');
            if(bid == 0){
                $order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->find();
                $orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->find();
            }else{
                $order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->where('bid',bid)->find();
                $orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',bid)->find();
            }
            $reog = Db::name('shop_refund_order_goods')->where('refund_orderid',$orderid)->select();

            if($order['source_source'] != 'supply_qidingdong' || empty($orderOrigin['sordernum']) || empty($order['source_serviceId'])) return json(['status'=>0,'msg'=>'该订单状态不符']);

            if($st==1){
                //查询预约服务信息
                $res = \app\custom\SupplyQidingdong::refundServiceDetail(aid,0,['serviceId'=>$order['source_serviceId']]);
                if($res && $res['status'] == 1){
                    //预约服务状态：1未受理，2已受理，3已完成，4已取消
                    if($res['data']['serviceStatus'] == 4){
                        $refundnopass = \app\model\ShopOrder::refundChecknopass(aid,bid,$orderid,$order,$orderOrigin,$reog,$this->adminSet);
                        if(!$refundnopass || ($refundnopass && $refundnopass['status'] !=1)){
                            $msg = $refundnopass && $refundnopass['msg']?$refundnopass['msg']:'操作失败';
                            return json(['status'=>0,'msg'=>$msg]);
                        }
                    }else{
                        $refundinfo = $res['data']['refund']??[];
                        //售后申请单状态：1提交，21已驳回，5完成，6完善信息完成，61取消，其余状态是进行中
                        if($refundinfo){
                            if($refundinfo['status'] == 5){
                                $refundpass = \app\model\ShopOrder::refundCheckpass(aid,bid,$orderid,$order,$orderOrigin,$reog,$this->adminSet);
                                if(!$refundpass || ($refundpass && $refundpass['status'] !=1)){
                                    $msg = $refundpass && $refundpass['msg']?$refundpass['msg']:'操作失败';
                                    return json(['status'=>0,'msg'=>$msg]);
                                }
                            }else if($refundinfo['status'] == 21){
                                $refundnopass = \app\model\ShopOrder::refundChecknopass(aid,bid,$orderid,$order,$orderOrigin,$reog,$this->adminSet);
                                if(!$refundnopass || ($refundnopass && $refundnopass['status'] !=1)){
                                    $msg = $refundnopass && $refundnopass['msg']?$refundnopass['msg']:'操作失败';
                                    return json(['status'=>0,'msg'=>$msg]);
                                }
                            }
                        }
                    }
                    Db::name('shop_refund_order')->where('id',$orderid)->update(['source_serviceId_status'=>$res['data']['serviceStatus']]);
                }else{
                    $msg = $res && $res['msg']?$res['msg']:'操作失败';
                    return json(['status'=>0,'msg'=>$msg]);
                }
                \app\common\System::plog('商城选品退款订单同步退款状态'.$orderid.'，订单号：'.$order['ordernum']);
            }else{
                //取消预约服务
                $res = \app\custom\SupplyQidingdong::refundServiceCancel(aid,0,['serviceId'=>$order['source_serviceId']]);
                if($res && $res['status'] == 1){
                    $refundnopass = \app\model\ShopOrder::refundChecknopass(aid,bid,$orderid,$order,$orderOrigin,$reog,$this->adminSet);
                    if(!$refundnopass || ($refundnopass && $refundnopass['status'] !=1)){
                        $msg = $refundnopass && $refundnopass['msg']?$refundnopass['msg']:'操作失败';
                        return json(['status'=>0,'msg'=>$msg]);
                    }
                    Db::name('shop_refund_order')->where('id',$orderid)->update(['source_serviceId_status'=>0]);
                }else{
                    $msg = $res && $res['msg']?$res['msg']:'操作失败';
                    return json(['status'=>0,'msg'=>$msg]);
                }
                \app\common\System::plog('商城选品退款订单取消退款申请'.$orderid.'，订单号：'.$order['ordernum']);
            }
            
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }
    public function qidingdongRefundPass(){
        if(getcustom('supply_qidingdong')){
            $orderid = input('post.orderid/d');
            $st = input('post.st/d');
            $remark = input('post.remark');
            if(bid == 0){
                $order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->find();
                $orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->find();
            }else{
                $order = Db::name('shop_refund_order')->where('id',$orderid)->where('aid',aid)->where('bid',bid)->find();
                $orderOrigin = Db::name('shop_order')->where('id',$order['orderid'])->where('aid',aid)->where('bid',bid)->find();
            }
            $reog = Db::name('shop_refund_order_goods')->where('refund_orderid',$orderid)->select();
            $refundpass = \app\model\ShopOrder::refundCheckpass(aid,bid,$orderid,$order,$orderOrigin,$reog,$this->adminSet);
            if(!$refundpass || ($refundpass && $refundpass['status'] !=1)){
                $msg = $refundpass && $refundpass['msg']?$refundpass['msg']:'操作失败';
                return json(['status'=>0,'msg'=>$msg]);
            }
            \app\custom\SupplyQidingdong::refundServiceCancel(aid,0,['serviceId'=>$order['source_serviceId']]);
            \app\common\System::plog('商城选品退款订单直接退款'.$orderid.'，订单号：'.$order['ordernum']);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    //导出退款订单
    public function excel(){
        if(getcustom('gufeng_waimao_custom')){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'ro.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'ro.id desc';
                }
                $where = [];
                $where[] = ['ro.aid','=',aid];
                if(bid==0){
                    if(input('param.bid')){
                        $where[] = ['ro.bid','=',input('param.bid')];
                    }elseif(input('param.showtype')==2){
                        $where[] = ['ro.bid','<>',0];
                    }elseif(input('param.showtype')=='all'){
                        $where[] = ['ro.bid','>=',0];
                    }else{
                        $where[] = ['ro.bid','=',0];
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
                            if($limitbids) $where[] = ['ro.bid','in',$limitbids];
                        }
                    }
                }else{
                    $where[] = ['ro.bid','=',bid];
                }
                if($this->mdid){
                    $whereMd = 'ro.mdid='.$this->mdid;
                    if(getcustom('wifiprint_print_ps_mendian')){
                        $whereMd .= ' or ro.uid ='.uid.' ';
                    }
                    $where[] = Db::raw($whereMd);
                }
                if(input('param.mid')) $where[] = ['ro.mid','=',input('param.mid')];
                if(input('param.refund_ordernum')) $where[] = ['ro.refund_ordernum','like','%'.input('param.refund_ordernum').'%'];
                if(input('param.orderid')) $where[] = ['ro.orderid','=',input('param.orderid')];
                if(input('param.ordernum')) $where[] = ['ro.ordernum','like','%'.input('param.ordernum').'%'];
                if(input('param.express_no')) $where[] = ['ro.express_no','like','%'.input('param.express_no').'%'];
                if(input('param.linkman')) $where[] = ['o.linkman','like','%'.input('param.linkman').'%'];
                if(input('param.tel')) $where[] = ['o.tel','like','%'.input('param.tel').'%'];
                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['ro.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['ro.createtime','<',strtotime($ctime[1]) + 86400];
                }
                if(input('?param.status') && input('param.status') === '0'){
                    $where[] = ['ro.refund_status','=',0];
                }elseif(input('param.status') == 1){
                    $where[] = ['ro.refund_status','=',1];
                }elseif(input('param.status') == 2){
                    $where[] = ['ro.refund_status','=',2];
                }elseif(input('param.status') == 3){
                    $where[] = ['ro.refund_status','=',3];
                }elseif(input('param.status') == 4 || input('param.status') == 41){
                    $where[] = ['ro.refund_status','=',4];
                    if(input('param.status') == 41){
                        $where[] = ['ro.isexpress','=',1];
                    }else{
                        $where[] = ['ro.isexpress','=',0];
                    }
                }elseif(input('param.status') == 5){
                    $where[] = ['ro.refund_status','=',5];
                }elseif(input('param.status') == 6){
                    $where[] = ['ro.refund_status','=',6];
                }elseif(input('param.status') == 7){
                    $where[] = ['ro.refund_status','=',7];
                }elseif(input('param.status') == 8){
                    $where[] = ['ro.refund_status','=',8];
                }

                if(input('param.refund_type')) $where[] = ['ro.refund_type','=',input('param.refund_type')];

                if(getcustom('supply_zhenxin') || getcustom('supply_qidingdong')){
                    if(input('?param.source') && input('param.source')!==''){
                        $source = input('param.source');
                        if($source == 'self'){
                            $where[] = ['ro.issource','=',0];
                        }else if($source == 'supply_qidingdong'){
                            $where[] = ['ro.source_source','=',$source];
                        }else{
                            $where[] = ['ro.issource','=',1];
                            $where[] = ['ro.source','=',$source];
                        }
                    }
                    if(input('param.zxservice_sn')) $where[] = ['ro.zxservice_sn','like','%'.input('param.zxservice_sn').'%'];
                }
                $count = 0 + Db::name('shop_refund_order')->alias('ro')->leftJoin('shop_order o','ro.orderid=o.id')->where($where)->count('ro.id');
                //echo M()->_sql();
                $list = Db::name('shop_refund_order')->alias('ro')->leftJoin('shop_order o','ro.orderid=o.id')->where($where)->field('ro.*,o.tel,o.freight_id,o.freight_type,o.express_no as order_express_no,o.express_content as order_express_content,o.freight_price')->page($page,$limit)->order($order)->select()->toArray();
                $title = ['ID','商户ID','商户名称','商品信息','退款单号','申请时间','订单号','类型','退款金额','退货快递信息','状态'];
                $data = [];
                foreach($list as $k=>$vo){
                    $oglist = Db::name('shop_refund_order_goods')->where('aid',aid)->where('refund_orderid',$vo['id'])->select()->toArray();
                    $goodsdata=array();
                    foreach($oglist as $key => $og){
                        $ogremark = '';
                        $gtype = Db::name('shop_order_goods')->where('id',$og['ogid'])->value('gtype');
                        if($gtype && $gtype==1){
                            $ogremark = '【赠品】';
                        }
                        $goodsdata[] = $og['name'].$ogremark.$og['ggname'].'￥'.$og['sell_price'].' × '.$og['refund_num'];
                    }
                    if($vo['bid'] > 0){
                        $list[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$vo['bid'])->value('name');
                    }else{
                        $list[$k]['bname'] = '平台自营';
                    }

                    if($vo['refund_type'] == 'refund') {
                        $list[$k]['refund_type_label'] = '退款';
                    }elseif($vo['refund_type'] == 'return') {
                        $list[$k]['refund_type_label'] = '退货退款';
                    }elseif($vo['refund_type'] == 'exchange') {
                        $list[$k]['refund_type_label'] = '换货';
                    }

                    $list[$k]['cancheck'] = true;
                    if(getcustom('supply_zhenxin') || getcustom('supply_qidingdong')){
                        if($vo['issource'] && ($vo['source'] == 'supply_zhenxin' || $vo['source_source'] == 'supply_qidingdong')){
                            $list[$k]['cancheck'] = false;
                        }
                    }

                    //门店自提和同城配送类型退货判断
                    if($vo['refund_type'] != 'refund' && $vo['refund_type'] != 'exchange'){
                        if($vo['freight_type'] == 1 || $vo['freight_type'] == 2){
                            //是否通过快递发货 ，不是则退款类型可直接退款
                            if(empty($vo['order_express_no']) && empty($vo['order_express_content'])){
                                $list[$k]['refund_type'] = 'refund';
                            }
                        }
                    }

                    if(getcustom('wx_express_intracity')){
                        $wxtc_order = Db::name('peisong_order')->where('aid',aid)->where('orderid',$vo['orderid'])->where('type','shop_order')->whereNotNull('wxtc_wx_order_id')->find();
                        if($wxtc_order ){
                            if($wxtc_order['status'] != 10 && $wxtc_order['wxtc_ifquxiao'] == 0){
                                $list[$k]['wxtc_peisongorder_id'] = $wxtc_order['id'];
                            }

                            $wxtc_store = Db::name('wx_express_intracity_store')->where('aid',aid)->where('wx_store_id',$wxtc_order['wxtc_wx_store_id'])->find();

                            $stje = $vo['refund_money'];
                            $yfxs = $wyjxs = '';
                            if($vo['refund_status'] == 2 ){
                                if($wxtc_order['wxtc_ifquxiao'] == 2 && $vo['freight_price']){
                                    $stje = bcsub($stje,$vo['freight_price'],2);
                                    $yfxs = '<div>运费：'.$vo['freight_price'].'</div>';
                                }
                                if($wxtc_store['liquidated_damages_type'] == 0){
                                    $stje = bcsub($stje,$wxtc_order['wxtc_deductfee'],2);
                                    $wyjxs = '<div>违约金：'.$wxtc_order['wxtc_deductfee'].'</div>';
                                }
                                //配送违约金会员承担
                                $list[$k]['refund_money'] = '<div>'.$vo['refund_money'].'</div>'.$yfxs.$wyjxs.'<div>实退：'.$stje.'</div>';
                            }
                        }
                    }

                    //快递公司信息
                     $expressdata = '';
                     if($vo['express_content']){
                     	$express_content = json_decode($vo['express_content'],true);
                     	if($express_content){
                     		foreach($express_content as $ev){
                     			$expressdata .= '快递公司：'.$ev['express_com'].'<br>';
                     			$expressdata .= '快递单号：'.$ev['express_no'].'<br>';
                     		}
                     	}
                     }
                     $list[$k]['expressdata'] = $expressdata;

                     $status_str = '';
                     if($vo['refund_status'] == 0){
                         $status_str = '已取消';
                     }
                     if($vo['refund_status'] == 1){
                         $status_str = '退款待审核';
                     }
                    if($vo['refund_status'] == 2){
                        $status_str = '已退款';
                    }
                    if($vo['refund_status'] == 3){
                        $status_str = '退款驳回';
                    }
                    if($vo['refund_status'] == 4){
                        if(!$vo['isexpress'] && $vo['refund_type'] != 'exchange'){
                            $status_str = '审核通过，待退货';
                        }
                        if($vo['isexpress'] && $vo['refund_type'] != 'exchange'){
                            $status_str = '审核通过，已寄回';
                        }
                        if($vo['refund_type'] == 'exchange'){
                            $status_str = '用户已寄回';
                        }
                    }
                    if($vo['refund_status'] == 5){
                        $status_str = '已收到用户退货';
                    }
                    if($vo['refund_status'] == 6){
                        $status_str = '已驳回用户换货';
                    }
                    if($vo['refund_status'] == 7){
                        $status_str = '换货已寄出';
                    }
                    if($vo['refund_status'] == 8){
                        $status_str = '换货完成';
                    }
                     $arr = [];
                     $arr[] = $vo['id'];
                     $arr[] = $vo['bid'];
                     $arr[] = $list[$k]['bname'];
                     $arr[] = implode('',$goodsdata);
                     $arr[] = $vo['refund_ordernum'];
                     $arr[] = date('Y-m-d H:i:s',$vo['createtime']);
                     $arr[] = $vo['ordernum'];
                     $arr[] = $list[$k]['refund_type_label'];
                     $arr[] = $vo['refund_money'];
                     $arr[] = $list[$k]['expressdata'];
                     $arr[] = $status_str;
                     $data[] = $arr;
                }

                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
            }
            $hasprint = 0;
            if(getcustom('shoporder_refund_wifiprint')){
                $hasprint = 1;
            }
            View::assign('hasprint',$hasprint);

            if(bid){
                $returnInfo = Db::name('business')->where('id',bid)->where('aid',aid)->field('return_name,return_tel,return_province,return_city,return_area,return_address')->find();
            }else{
                $returnInfo = getShopSet(aid,'return_name,return_tel,return_province,return_city,return_area,return_address');
            }
            $returnInfo = $returnInfo?$returnInfo:'';
            View::assign('returnInfo',$returnInfo);
            View::assign('express_data',express_data(['aid'=>aid,'bid'=>bid]));
            if(getcustom('business_shop_refund_order')){
                if(input('param.showtype')==2){
                    $bwhere = [];
                    $bwhere[] = ['aid','=',aid];
                    $business_list = Db::name('business')->where($bwhere)->field('id,name')->select()->toArray();
                    View::assign('business_list',$business_list);
                }
            }
            if(getcustom('supply_zhenxin')){
                $zhenxinname = '甄新汇选';
                $webinfo = getSysset('webinfo');
                if($webinfo){
                    $zhenxinname = $webinfo['zxname']??'甄新汇选';
                }
                View::assign('zhenxinname',$zhenxinname);
            }
            return View::fetch();
        }
    }

}
