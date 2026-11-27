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
// | 课程-订单记录
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class KechengOrder extends Common
{

    public function initialize(){
        parent::initialize();
        $this->defaultSet();
    }
	//订单列表
    public function index(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'id desc';
			}
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['bid','=',bid];
			if($this->mdid){
				$where[] = ['mdid','=',$this->mdid];
			}
			if(input('param.orderid')) $where[] = ['id','=',input('param.orderid')];
			if(input('param.proname')) $where[] = ['proname','like','%'.input('param.proname').'%'];
			if(input('param.ordernum')) $where[] = ['ordernum','like','%'.input('param.ordernum').'%'];
			if(input('param.linkman')) $where[] = ['linkman','like','%'.input('param.linkman').'%'];
			if(input('param.tel')) $where[] = ['tel','like','%'.input('param.tel').'%'];
			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['createtime','>=',strtotime($ctime[0])];
				$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
			}
			if(input('?param.status') && input('param.status')!==''){
				if(input('param.status') == 5){
					$where[] = ['refund_status','=',1];
				}elseif(input('param.status') == 6){
					$where[] = ['refund_status','=',2];
				}elseif(input('param.status') == 7){
					$where[] = ['refund_status','=',3];
				}else{
					$where[] = ['status','=',input('param.status')];
				}
			}
			$count = 0 + Db::name('kecheng_order')->where($where)->count();
			$list = Db::name('kecheng_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			if (!empty($list)) {
				// 批量查询member会员信息
				$midArr = array_column($list, 'mid');
				$memberData = Db::name('member')->where('aid',aid)
					->whereIn('id', $midArr)
					->column('id,nickname,headimg', 'id');
				// 提取需要查询virtual_order的订单编号（过滤条件：paytypeid=6，并且 (status=1 && bid>0 || status=4)）
				$needVirtualOrderNum = [];
				foreach ($list as $vo) {
					if($vo['paytypeid'] == 6 && (($vo['status'] == 1 && $vo['bid'] >0) || $vo['status'] == 4)){
						$needVirtualOrderNum[] = $vo['ordernum'];
					}
				}
				$virtualOrderData = [];
				if (!empty($needVirtualOrderNum)) {
					// 批量查询virtual_order，whereIn订单号，from_ordertype固定kecheng，aid固定aid
					$virtualOrderRows = Db::name('virtual_order')
						->whereIn('from_ordernum', $needVirtualOrderNum)
						->where('from_ordertype','kecheng')
						->where('aid',aid)
						->select()->toArray();
					// 按 from_ordernum + status 构建索引数组，因为同一个ordernum可能存在多条不同status记录
					foreach ($virtualOrderRows as $row) {
						$key = $row['from_ordernum'] . '_' . $row['status'];
						$virtualOrderData[$key] = $row;
					}
				}

				foreach($list as $k=>$vo){
					$member = $memberData[$vo['mid']] ?? [];
					$list[$k]['goodsdata'] = '<div class="order-goods-item">'.
						'<div class="table-imgbox"><img src="'.$vo['propic'].'" style="max-width:60px;float:left"></div>'.
						'<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
							'<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$vo['title'].'</div>'.
							'<div style="padding-top:0px;color:#f60;font-size:12px">购买价￥'.$vo['totalprice'].'</div>'.
						'</div>'.
					'</div>';
					$list[$k]['nickname'] = $member['nickname'] ?? '';
					$list[$k]['headimg'] = $member['headimg'] ?? '';
					$list[$k]['platform'] = getplatformname($vo['platform']);

					//商家微信小程序虚拟支付结算情况
					if($vo['paytypeid'] == 6 && (($vo['status'] == 1 && $vo['bid'] >0) || $vo['status'] == 4) ){
						$vir_sett_statemsg = $vir_refundmsg = '';
						//判断vir_status
						if($vo['status'] == 1 && $vo['bid'] >0){
							$vir_status = 1;
						}else{
							$vir_status = 4;
						}
						// 从预加载数组读取，不再循环内查库
						$virtualKey = $vo['ordernum'] . '_' . $vir_status;
						$virtual_order = $virtualOrderData[$virtualKey] ?? null;

						if($virtual_order){
							//结算状态0-未开始结算 1-结算中 2-结算成功 3-待结算（与0相同）
							if($vo['status'] == 1 && $vo['bid'] >0){
								if($virtual_order['sett_state'] == 0){
									$vir_sett_statemsg = '结算状态：未开始结算';
								}else if($virtual_order['sett_state'] == 3){
									$vir_sett_statemsg = '结算状态：待结算';
								}else if($virtual_order['sett_state'] == 1){
									$vir_sett_statemsg = '结算状态：结算中';
								}else if($virtual_order['sett_state'] == 2){
									$vir_sett_statemsg = '结算状态：结算成功，服务费';
									$fee = 0;
									$platform_fee_fen = $virtual_order['platform_fee_fen']??0;//虚拟支付技术服务费
									$fee += $platform_fee_fen/100;
									$cps_fee_fen = $virtual_order['cps_fee_fen']??0;//公众号、视频号平台的cps服务费
									$fee += $cps_fee_fen/100;
									$fee = round($fee,2).'元';
									$vir_sett_statemsg .= $fee;
								}
							}else{
								if($virtual_order['refund_status'] == 2){
									$vir_refundmsg = '已退款：'.$virtual_order['refund_money'].'元';
								}
							}
						}
						$list[$k]['vir_sett_statemsg'] = $vir_sett_statemsg;
						$list[$k]['vir_refundmsg'] = $vir_refundmsg;
					}
				}
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list]);
		}
		$where = [];
		if(input('param.')) $where = input('param.');
		$where = json_encode($where);
		View::assign('where',$where);
		return View::fetch();
    }
	//导出
	public function excel(){
		set_time_limit(0);
		ini_set('memory_limit', '2000M');
		if(input('param.field') && input('param.order')){
			$order = input('param.field').' '.input('param.order');
		}else{
			$order = 'id desc';
		}
        $page = input('param.page');
        $limit = input('param.limit');
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['bid','=',bid];
		if($this->mdid){
			$where[] = ['mdid','=',$this->mdid];
		}
		if(input('param.proname')) $where[] = ['proname','like','%'.input('param.proname').'%'];
		if(input('param.ordernum')) $where[] = ['ordernum','like','%'.input('param.ordernum').'%'];
		if(input('param.linkman')) $where[] = ['linkman','like','%'.input('param.linkman').'%'];
		if(input('param.tel')) $where[] = ['tel','like','%'.input('param.tel').'%'];
		if(input('param.ctime') ){
			$ctime = explode(' ~ ',input('param.ctime'));
			$where[] = ['createtime','>=',strtotime($ctime[0])];
			$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
		}
		if(input('?param.status') && input('param.status')!==''){
			if(input('param.status') == 5){
				$where[] = ['refund_status','=',1];
			}elseif(input('param.status') == 6){
				$where[] = ['refund_status','=',2];
			}elseif(input('param.status') == 7){
				$where[] = ['refund_status','=',3];
			}else{
				$where[] = ['status','=',input('param.status')];
			}
		}
		$list = Db::name('kecheng_order')->where($where)->order($order)->page($page,$limit)->select()->toArray();
        $count = Db::name('kecheng_order')->where($where)->order($order)->count();
		$title = array('订单号','下单人','课程名称','课程价格','实付款','支付方式','下单时间','状态','备注');
		$data = [];
		foreach($list as $k=>$vo){
			$member = Db::name('member')->where('id',$vo['mid'])->find();
			$status ='';
			if($vo['status']==0){
				$status = '未支付';
			}elseif($vo['status']==1){
				$status = '已支付';
			}elseif($vo['status']==4){
				$status = '已关闭';
			}
			$totalprice = $remark = '';
			if($vo['paytypeid'] == 6){
				$totalprice  .= $vo['virtual_totalprice'].$vo['virtual_name'];
				$totalprice  .= '（'.$vo['totalprice'].'元）';

				//商家微信小程序虚拟支付结算情况
				if($vo['paytypeid'] == 6 && (($vo['status'] == 1 && $vo['bid'] >0) || $vo['status'] == 4) ){
					//查询订单结算情况
					if($vo['status'] == 1 && $vo['bid'] >0){
						$vir_status = 1;
					}else{
						$vir_status = 4;
					}
					//查询订单结算情况
					$virtual_order = Db::name('virtual_order')->where('from_ordernum',$vo['ordernum'])->where('from_ordertype','kecheng')->where('status',$vir_status)->where('aid',aid)->find();
					if($virtual_order){
						//结算状态0-未开始结算 1-结算中 2-结算成功 3-待结算（与0相同）
						if($vo['status'] == 1 && $vo['bid'] >0){
							if($virtual_order['sett_state'] == 0){
								$remark = "结算状态：未开始结算 \n\r";
							}else if($virtual_order['sett_state'] == 3){
								$remark = "结算状态：待结算  \n\r";
							}else if($virtual_order['sett_state'] == 1){
								$remark = "结算状态：结算中  \n\r";
							}else if($virtual_order['sett_state'] == 2){
								$remark = "结算状态：结算成功，服务费";
								$fee = 0;
				                $platform_fee_fen = $virtual_order['platform_fee_fen']??0;//虚拟支付技术服务费
				                $fee += $platform_fee_fen/100;
				                $cps_fee_fen = $virtual_order['cps_fee_fen']??0;//公众号、视频号平台的cps服务费
				                $fee += $cps_fee_fen/100;
				                $fee = round($fee,2).'元';
				                $remark .= $fee."   \n\r";
							}
						}else{
							if($virtual_order['refund_status'] == 2){
								$status .= "\n\r 已退款：".$virtual_order['refund_money']."元";
							}
						}
					}
				}
				if($vo['virtual_remark']){
					$remark .= $vo['virtual_remark'];
				}
			}else{
				$totalprice .= '￥'.$vo['totalprice'];
			}
			$data[] = [
				' '.$vo['ordernum'],
				$member['nickname'],
				$vo['title'],
				$vo['price'].'元',
				$totalprice,
				$vo['paytype'],
				date('Y-m-d H:i:s',$vo['createtime']),
				$status,
				$remark
			]; 
		}
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	//订单详情
	public function getdetail(){
		$orderid = input('post.orderid');
		$order = Db::name('kecheng_order')->where('aid',aid)->where('bid',bid)->where('id',$orderid)->find();
		$order['formdata'] = $data;
		$member = Db::name('member')->field('id,nickname,headimg,realname,tel')->where('id',$order['mid'])->find();
		if(!$member) $member = ['id'=>$order['mid'],'nickname'=>'','headimg'=>''];
		return json(['order'=>$order,'member'=>$member]);
	}
	//设置备注
	public function setremark(){
		$orderid = input('post.orderid/d');
		$content = input('post.content');
        $order = Db::name('kecheng_order')->where('id',$orderid)->where('aid',aid)->find();
		Db::name('kecheng_order')->where('aid',aid)->where('bid',bid)->where('id',$orderid)->update(['remark'=>$content]);
		\app\common\System::plog('课程订单设置备注'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'设置完成']);
	}
	//改价格
	public function changeprice(){
		$orderid = input('post.orderid/d');
		$newprice = input('post.newprice/f');
        $ordernum = date('ymdHis').aid.rand(1000,9999);
		Db::name('kecheng_order')->where('aid',aid)->where('bid',bid)->where('id',$orderid)->update(['totalprice'=>$newprice,'ordernum'=>$ordernum]);
		\app\common\System::plog('课程订单修改价格'.$orderid.'，订单号：'.$ordernum);
		return json(['status'=>1,'msg'=>'修改完成']);
	}


	//删除
	public function del(){
		$id = input('post.id/d');
        $order = Db::name('kecheng_order')->where('id',$id)->where('aid',aid)->find();
		Db::name('kecheng_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->delete();
        \app\common\Order::order_close_done(aid,$id,'kecheng');
		\app\common\System::plog('课程订单删除订单'.$id.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//关闭订单
	public function closeOrder(){
		$orderid = input('post.orderid/d');
		$order = Db::name('kecheng_order')->where('id',$orderid)->where('aid',aid)->find();
		if(!$order || $order['status']!=0){
			return json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
		}
		Db::name('kecheng_order')->where('id',$orderid)->where('aid',aid)->update(['status'=>4,'closetime'=>time()]);
        //关闭订单触发
        \app\common\Order::order_close_done(aid,$orderid,'kecheng');
		\app\common\System::plog('课程订单关闭订单'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
    function defaultSet(){
        $set = Db::name('kecheng_sysset')->where('aid',aid)->find();
        if(!$set){
            Db::name('kecheng_sysset')->insert(['aid'=>aid]);
        }
    }
}
