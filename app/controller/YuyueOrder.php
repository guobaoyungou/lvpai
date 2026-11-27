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
// | 预约-订单记录
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class YuyueOrder extends Common
{
	//订单列表
    public function index(){
    	if(getcustom('extend_yuyue_car')){
			$protype = input('?param.protype') && input('param.protype')!==''? input('param.protype'):'';
		}
        //多商户使用平台服务人员，平台可见多商户订单
        $allBidOrder = false;
        $canPaidan = true;
        $businessArr = [];
        if(getcustom('yuyue_plateform_peisonguser')){
            if(bid==0){
                $allBidOrder = true;
                $businessArr = Db::name('business')->where('aid',aid)->column('name,id','id');
            }else{
                $canPaidan = false;
            }
        }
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
			if(input('param.bid') == 'all'){
			
			}else{
                if(!$allBidOrder){
                    if(bid==0){
                        $bid = input('param.bid');
                        if($bid){
                            if($bid == 'all'){
                                $where[] = ['bid','>=',0];
                            }else{
                                $where[] = ['bid','=',$bid];
                            }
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
                }else{
                    if(is_numeric(input('param.bid'))){
                        $where[] = ['bid','=',input('param.bid')];
                    }
                }
			}
			if(input('param.orderids')) $where[] = ['id','in',input('param.orderids')];
			if(input('param.orderid')) $where[] = ['id','=',input('param.orderid')];
			if(input('param.mid/d')) $where[] = ['mid','=',input('param.mid/d')];
			if(input('param.proname')) $where[] = ['proname','like','%'.input('param.proname').'%'];
			if(input('param.ordernum')) $where[] = ['ordernum','like','%'.input('param.ordernum').'%'];
			if(input('param.linkman')) $where[] = ['linkman','like','%'.input('param.linkman').'%'];
			if(input('param.tel')) $where[] = ['tel','like','%'.input('param.tel').'%'];
			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['createtime','>=',strtotime($ctime[0])];
				$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
			}
			if(getcustom('extend_yuyue_car')){
				if($protype === '0'|| $protype >0) $where[] = ['protype','=',$protype];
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
	    	if(input('param.worker_id')){
				 	$where[] = ['worker_id','=',input('param.worker_id')];
			}
			if(input('param.keyword')){
				$keyword = input('param.keyword');
				$keyword_type = input('param.keyword_type');
				if($keyword_type == 1){ //商品名称
					$orderids = Db::name('yuyue_order')->where('aid',aid)->where('proname','like','%'.$keyword.'%')->column('id');
					$where[] = ['id','in',$orderids];
				}elseif($keyword_type == 2){//商品ID
					$orderids = Db::name('yuyue_order')->where('aid',aid)->where('proid',$keyword)->column('id');
					$where[] = ['id','in',$orderids];
				}elseif($keyword_type == 3){ //接单服务人员
					$workerids = Db::name('yuyue_worker')->where('aid',aid)->where('realname|tel','like','%'.$keyword.'%')->column('id');
					$where[] = ['worker_id','in',$workerids];
				}elseif($keyword_type == 4){ //接单服务人员ID
					$orderids = Db::name('yuyue_order')->where('aid',aid)->where('worker_id',$keyword)->column('id');
					$where[] = ['id','in',$orderids];
				}elseif($keyword_type == 5){ //订单ID
					$where[] = ['id','in',$keyword];
				}elseif($keyword_type == 6){ //订单号
					$where[] = ['ordernum','like','%'.$keyword.'%'];
				}
			}
            if (getcustom('yuyue_yytime_search')){
                $yuyue_time = input('param.yytime');
                if($yuyue_time){
                    $yytime = explode(' ~ ', $yuyue_time);
                    $startTime = date('Y年m月d H:i', strtotime($yytime[0]));
                    $endTime = date('Y年m月d H:i', strtotime($yytime[1]));
                    $where[] = ['yy_time', '>=', $startTime];
                    $where[] = ['yy_time', '<=', $endTime];
                }

                $collecttime = input('param.collecttime');
                if($collecttime){
                    $cotime = explode(' ~ ', $collecttime);
                    $where[] = ['collect_time', '>=', strtotime($cotime[0])];
                    $where[] = ['collect_time', '<=', strtotime($cotime[1])];
                }
            }
			$count = 0 + Db::name('yuyue_order')->where($where)->count();
			$list = Db::name('yuyue_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			foreach($list as $k=>$vo){
				$member = Db::name('member')->where('id',$vo['mid'])->find();
				$list[$k]['goodsdata'] = '<div class="order-goods-item">'.
					'<div class="table-imgbox" style="float:left;"><img src="'.$vo['propic'].'" style="max-width:60px;"></div>'.
					'<div style="float: left;margin-left: 10px;white-space:normal;line-height:16px;">'.
						'<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$vo['proname'].'</div>'.
						'<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$vo['ggname'].'X'.$vo['num'].'</div>'.
						'<div style="padding-top:0px;color:#f60;font-size:12px">购买价￥'.$vo['product_price'].'</div>'.
					'</div>'.
				'</div>';
				$list[$k]['nickname'] = $member['nickname'];
				$list[$k]['headimg'] = $member['headimg'];
				$list[$k]['platform'] = getplatformname($vo['platform']);
                $paymoney = $vo['totalprice'];
                //包含尾款的订单金额显示判断
                if($vo['balance_price']>0 && $vo['balance_pay_status']==0){
                    $paymoney = round($vo['totalprice'] - $vo['balance_price'],2);
                }
                $list[$k]['paymoney'] = $paymoney;
				$master_order = db('yuyue_worker_order')->field('worker_id,status,endtime')->where(['orderid'=>$vo['id'],'ordernum'=>$vo['ordernum']])->find();
				if(getcustom('hmy_yuyue')){
		        	//获取师傅信息
		        	if($master_order['worker_id']){
		        	   	$rs = \app\custom\Yuyue::getMaster($master_order['worker_id']);
				    	//var_dump($rs);
    					$list[$k]['fwname'] =$rs['data']['name']; 
    					$list[$k]['fwtel'] = $rs['data']['phone']?$rs['data']['phone']:''; 
		        	}
				}else{
                    $worker_id = $master_order['worker_id']?$master_order['worker_id']:$vo['worker_id'];
					if($worker_id){
					    $master = db('yuyue_worker')->where('id',$worker_id)->find();
						$list[$k]['fwname'] = $master['realname'];
						$list[$k]['fwtel'] = $master['tel'];
					}
				}
                if($allBidOrder){
                    $list[$k]['bname'] = $vo['bid']==0?'平台':'';
                    if($vo['bid']>0 && isset($businessArr[$vo['bid']])){
                        $list[$k]['bname'] = $businessArr[$vo['bid']]['name'];
                    }
                }
                $list[$k]['can_paidan'] = $canPaidan;

                if(getcustom('yuyue_worker_confirm')){
                    if($master_order['status'] == -1){
                        $master_order['status'] = null;
                    }
                }
				$list[$k]['fwstatus'] = $master_order['status'];
				$list[$k]['fwendtime'] = $master_order['endtime'];
				if(getcustom('yuyue_gobusiness')){
					if($vo['fwtype'] == 3){
						$list[$k]['fwbinfo'] = ['name'=>'不存在'];
						$fwbusines = Db::name('business')->where('id',$vo['fwbid'])->where('status',1)->where('aid',aid)->field('id,aid,name,logo,tel,linkman,linktel,province,city,district,address,latitude,longitude')->find();
						if($fwbusines){
							$fwbusines['address'] = $fwbusines['province'].$fwbusines['city'].$fwbusines['district'].$fwbusines['address'];
							$list[$k]['fwbinfo'] = $fwbusines;
						}
					}
				}
				if(getcustom('yuyue_datetype1_model_selnum')){
	                if(!empty($vo['yydates'])){
	                    $yydates = json_decode($vo['yydates'],true);
	                    $yydates_num = count($yydates);
	                    $list[$k]['yy_time'] .= ' '.$yydates_num.'个时间段';
	                }
	            }
                if($vo['bid'] > 0){
                    $list[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$vo['bid'])->value('name');
                }else{
                    $list[$k]['bname'] = '平台自营';
                }

                if(getcustom('yuyue_order_recording') && $vo['recording_status_msg']){
                    // 移除所有字母和括号
                    $list[$k]['recording_status_msg'] = preg_replace('/[a-zA-Z()$\]]/u', '', $vo['recording_status_msg']);
                }
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list]);
		}
		$where = [];
		if(input('param.')) $where = input('param.');
		$where = json_encode($where);
		View::assign('where',$where);
		$peisong_set = Db::name('peisong_set')->where('aid',aid)->find();
		if($peisong_set['status']==1 && bid>0 && $peisong_set['businessst']==0 && $peisong_set['make_status']==0) $peisong_set['status'] = 0;
		View::assign('peisong_set',$peisong_set);
		View::assign('express_data',express_data(['aid'=>aid,'bid'=>bid]));
		View::assign('businesslist',$businessArr);
		if(getcustom('extend_yuyue_car')){
			View::assign('protype',$protype);
			View::assign('havetype_auth',false);
			$yuyuecar_status = $this->admin['yuyuecar_status']?$this->admin['yuyuecar_status']:0;
			if($yuyuecar_status){
				View::assign('havetype_auth',true);
			}else{
				//查询是否有洗车订单
				$count = Db::name('yuyue_order')->where('aid',aid)->where('bid',bid)->count();
				if($count){
					View::assign('havetype_auth',true);
				}
			}
		}
        View::assign('allBidOrder',$allBidOrder);
        $this->defaultSet();
        $sysset = Db::name('yuyue_set')->where('aid',aid)->where('bid',bid)->find();
        View::assign('sysset',$sysset);
		$text = ['上门服务'=>'上门服务','到店服务'=>'到店服务','商品信息'=>'商品信息'];
		if(getcustom('yuyue_fuwutype_text')){
			$sysset = Db::name('yuyue_set')->where('aid',aid)->where('bid',bid)->find();
			if($sysset['fuwutype_text']) $text = json_decode($sysset['fuwutype_text'], true);
		}
        if(getcustom('yuyue_worker_upload_service_pics')){
            $text['商品信息'] = '服务项目';
        }
		View::assign('text',$text);

		if(getcustom('yuyue_batchpaidan')){
			$showbatchpaidan = true;
			if(input('param.bid') == 'all' || $allBidOrder){
				$showbatchpaidan = false;
			}
			View::assign('showbatchpaidan',$showbatchpaidan);
		}
        if(input('param.showtype') ==2){
            $bwhere = [];
            $bwhere[] = ['aid','=',aid];
            $business_list = Db::name('business')->where($bwhere)->field('id,name')->select()->toArray();
            View::assign('business_list',$business_list);
        }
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
        $allBidOrder = false;
        if(getcustom('yuyue_plateform_peisonguser') && bid==0){
            $allBidOrder = true;
        }
		$where = [];
		$where[] = ['aid','=',aid];
        if(input('param.bid') == 'all'){

        }else{
            if(!$allBidOrder){
                if(bid==0){
                    $bid = input('param.bid');
                    if($bid){
                        if($bid == 'all'){
                            $where[] = ['bid','>=',0];
                        }else{
                            $where[] = ['bid','=',$bid];
                        }
                    }elseif(input('param.showtype')==2){
                        $where[] = ['bid','<>',0];
                    }else{
                        $where[] = ['bid','=',0];
                    }
                }else{
                    $where[] = ['bid','=',bid];
                }
            }else{
                if(is_numeric(input('param.bid'))){
                    $where[] = ['bid','=',input('param.bid')];
                }
            }
        }
		if($this->mdid){
			$where[] = ['mdid','=',$this->mdid];
		}
		if(input('param.proname')) $where[] = ['proname','like','%'.input('param.proname').'%'];
		if(input('param.ordernum')) $where[] = ['ordernum','like','%'.input('param.ordernum').'%'];
		if(input('param.linkman')) $where[] = ['linkman','like','%'.input('param.linkman').'%'];
		if(input('param.tel')) $where[] = ['tel','like','%'.input('param.tel').'%'];
		if(input('param.worker_id')){
				$where[] = ['worker_id','=',input('param.worker_id')];
		}
		if(input('param.ctime') ){
			$ctime = explode(' ~ ',input('param.ctime'));
			$where[] = ['createtime','>=',strtotime($ctime[0])];
			$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
		}
		if(getcustom('extend_yuyue_car')){
			if(input('?param.protype') && input('param.protype')!=='') $where[] = ['protype','=',input('param.protype')];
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
		if(input('param.keyword')){
			$keyword = input('param.keyword');
			$keyword_type = input('param.keyword_type');
			if($keyword_type == 1){ //商品名称
				$orderids = Db::name('yuyue_order')->where('aid',aid)->where('proname','like','%'.$keyword.'%')->column('id');
				$where[] = ['id','in',$orderids];
			}elseif($keyword_type == 2){//商品ID
				$orderids = Db::name('yuyue_order')->where('aid',aid)->where('proid',$keyword)->column('id');
				$where[] = ['id','in',$orderids];
			}elseif($keyword_type == 3){ //接单服务人员
				$workerids = Db::name('yuyue_worker')->where('aid',aid)->where('realname|tel','like','%'.$keyword.'%')->column('id');
				$where[] = ['worker_id','in',$workerids];
			}elseif($keyword_type == 4){ //接单服务人员ID
				$orderids = Db::name('yuyue_order')->where('aid',aid)->where('worker_id',$keyword)->column('id');
				$where[] = ['id','in',$orderids];
			}elseif($keyword_type == 5){ //订单ID
				$where[] = ['id','in',$keyword];
			}elseif($keyword_type == 6){ //订单号
				$where[] = ['ordernum','like','%'.$keyword.'%'];
			}
		}
		if (getcustom('yuyue_yytime_search')){
			$yuyue_time = input('param.yytime');
			if($yuyue_time){
				$yytime = explode(' ~ ', $yuyue_time);
				$startTime = date('Y年m月d H:i', strtotime($yytime[0]));
				$endTime = date('Y年m月d H:i', strtotime($yytime[1]));
				$where[] = ['yy_time', '>=', $startTime];
				$where[] = ['yy_time', '<=', $endTime];
			}
		}
		$list = Db::name('yuyue_order')->where($where)->order($order)->select()->toArray();
		$title = array('订单号','下单人','所属商户','商品名称','总价','实付款','尾款金额','支付方式','预约时间','客户信息','服务人员','服务方式','服务状态','客户留言','备注','下单时间','订单状态','表单信息');
		if(getcustom('extend_yuyue_car')){
			$havetype_auth = false;
			$yuyuecar_status = $this->admin['yuyuecar_status']?$this->admin['yuyuecar_status']:0;
			if($yuyuecar_status){
				array_push($title,'商品类型');
				$havetype_auth = true;
			}else{
				//查询是否有洗车订单
				$count = Db::name('yuyue_order')->where('aid',aid)->where('bid',bid)->count();
				if($count){
					array_push($title,'商品类型');
					$havetype_auth = true;
				}
			}
		}
		$data = [];
        $bArr = Db::name('business')->where('aid',aid)->column('name','id');
        if(!$bArr) $bArr = [];
        $bArr['0'] = '自营';
		foreach($list as $k=>$vo){
			$member = Db::name('member')->where('id',$vo['mid'])->find();
			$worker = Db::name('yuyue_worker')->where('id',$vo['worker_id'])->find();
			$worker_order = db('yuyue_worker_order')->field('worker_id,status,endtime')->where(['orderid'=>$vo['id']])->find();
			$status='';
			if($vo['status']==0){
				$status = '未支付';
			}elseif($vo['status']==2){
				$status = '已派单';
			}elseif($vo['status']==1){
				$status = '已支付';
			}elseif($vo['status']==3){
				$status = '已完成';
			}elseif($vo['status']==4){
				$status = '已关闭';
			}
			if($vo['balance_price']>0){
				if($vo['balance_pay_status']==0) $status .=' 尾款未支付';
			}
			if($vo['fwtype']==1){
				$fwtype = '到店服务';
			}else if($vo['fwtype']==3){
				$fwtype = '到商家服务';
			}else{
				$fwtype = '上门服务';
			}
			if($worker_order['status']==0) $fwstatus ='待接单';
			if($worker_order['status']==1) $fwstatus ='已接单';
			if($worker_order['status']==2) $fwstatus ='已到达';
			if($worker_order['status']==3) $fwstatus ='已完成';
            if($worker_order['status']==2 && $worker_order['endtime']) $fwstatus ='待确认';
            $vo['formdata'] = \app\model\Freight::getformdata($vo['id'],'yuyue_order');
            $formdataArr = [];
            $message = '';
            if($vo['formdata']) {
                foreach ($vo['formdata'] as $formdata) {
                    if($formdata[2] != 'upload') {
                        $formdataArr[] = $formdata[0].':'.$formdata[1];
                    }
                }
            }
            $formdatastr = implode("\r\n",$formdataArr);
            $pre_name = '';
			if( $vo['fwtype'] == 2 && $vo['carid']){
				$pre_name = '车辆位置信息：';
			}
			if(getcustom('yuyue_datetype1_model_selnum')){
                if(!empty($vo['yydates'])){
                    $yydates = json_decode($vo['yydates'],true);
                    $yydates_num = count($yydates);
                    $vo['yy_time'] .= ' '.$yydates_num.'个时间段';
                }
            }
            $data1 = [
				' '.$vo['ordernum'],
				$member['nickname'],
                $bArr[$vo['bid']],
				$vo['title'],
				$vo['product_price'],
				$vo['totalprice'],
				$vo['balance_price'],
				$vo['paytype'],
				$vo['yy_time'],
				$vo['linkman'].'('.$vo['tel'].') '." \r\n ".$pre_name.$vo['area'].' '.$vo['address'],
				$worker['realname'].$worker['tel'],
				$fwtype,
				$fwstatus,
				$vo['message'],
				$vo['beizhu'],
				date('Y-m-d H:i:s',$vo['createtime']),
				$status,
                $formdatastr
			];
			if(getcustom('extend_yuyue_car')){
				if($havetype_auth){
					if($vo['protype'] == 1){
						$protype_name = '洗车商品';
					}else{
						$protype_name = '普通商品';
					}

					if($vo['car_type'] == 1){
						$car_type = 'SUV';
					}else if($vo['car_type'] == 2){
						$car_type = 'MPV';
					}else{
						$car_type = '轿车';
					}
					if($vo['protype'] == 1){
                        $protype_infor = $protype_name." \r\n " ." 车辆信息： ".$vo['car_number'].'.'.$vo['car_color'].'.'.$car_type;
                    }else{
                        $protype_infor = $protype_name;
                    }

					array_push($data1,$protype_infor);
				}
			}

			$data[] = $data1;
		}
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	//订单详情
	public function getdetail(){
		$orderid = input('post.orderid');
        $allBids = false;
        $showtype = input('param.showtype',0);
        //平台可见商户订单
        if(getcustom('yuyue_plateform_peisonguser') && bid==0){
            $allBids = true;
        }
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['id','=',$orderid];
        if(!$allBids && $showtype == 0){
            $where[] = ['bid','=',bid];
        }
		$order = Db::name('yuyue_order')->where($where)->find();
		if(empty($order)) showmsg('订单数据有误');
        $paymoney = $order['totalprice'];
        //包含尾款的订单金额显示判断
        if($order['balance_price']>0 && $order['balance_pay_status']==0){
            $paymoney = round($order['totalprice'] - $order['balance_price'],2);
        }
        $order['paymoney'] = $paymoney;
		if($order['coupon_rid']){
			$couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
		}else{
			$couponrecord = false;
		}
		$formdata = Db::name('freight_formdata')->where('aid',aid)->where('orderid',$orderid)->where('type','yuyue_order')->find();
		$data = [];
		for($i=0;$i<=30;$i++){
			if($formdata['form'.$i]){
				$thisdata = explode('^_^',$formdata['form'.$i]);
				if($thisdata[1]!==''){
					$data[] = $thisdata;
				}
			}
		}
        if(getcustom('yuyue_form_upload_pics') && $data){
            foreach ($data as $k => $v) {
                if ($v[2] == 'upload_pics') {
                    $data[$k][1] = $v[1] ? explode(',', $v[1]) : '';
                    break;
                }
            }
        }
		$order['formdata'] = $data;
		$member = Db::name('member')->field('id,nickname,headimg,realname,tel')->where('id',$order['mid'])->find();
		if(!$member) $member = ['id'=>$order['mid'],'nickname'=>'','headimg'=>''];

		if(getcustom('extend_yuyue_car')){
			//处理洗车图片
			if($order['startpic']){
				$order['startpic'] = explode(',',$order['startpic']);
			}
			if($order['endpic']){
				$order['endpic']   =  explode(',',$order['endpic']);
			}
		}
		if(getcustom('yuyue_gobusiness')){
			if($order['fwtype'] == 3){
				$order['fwbinfo'] = ['name'=>'不存在'];
				$fwbusines = Db::name('business')->where('id',$order['fwbid'])->where('status',1)->where('aid',aid)->field('id,aid,name,logo,tel,linkman,linktel,province,city,district,address,latitude,longitude')->find();
				if($fwbusines){
					$fwbusines['address'] = $fwbusines['province'].$fwbusines['city'].$fwbusines['district'].$fwbusines['address'];
					$order['fwbinfo'] = $fwbusines;
				}
			}
		}
		if(getcustom('yuyue_datetype1_model_selnum')){
            if(!empty($order['yydates'])){
                $yydates = json_decode($order['yydates'],true);
                $yydates_num = count($yydates);
                $order['yy_time'] .= ' '.$yydates_num.'个时间段';
            }
        }
        if(getcustom('yuyue_worker_upload_service_pics')){
            $worker_order = Db::name('yuyue_worker_order')
                ->field('service_before_pics,service_pics,service_finish_pics')
                ->where('orderid',$order['id'])
                ->find();
            if($worker_order){
                $order['service_before_pics'] = $worker_order['service_before_pics']?explode(',',$worker_order['service_before_pics']):[];
                $order['service_pics'] = $worker_order['service_pics']?explode(',',$worker_order['service_pics']):[];
                $order['service_finish_pics'] = $worker_order['service_finish_pics']?explode(',',$worker_order['service_finish_pics']):[];
            }
        }
        if(getcustom('yuyue_order_recording')){
            if($order['recording_url'] || $order['recording_status_msg']){
                $order['yuyue_order_recording'] = 1;
            }
        }
        if(getcustom('yuyue_custom_yanshou')){
            $yanshou_record = Db::name('yuyue_yanshou_record')->where('aid',aid)->where('orderid',$order['id'])->find();
            if($yanshou_record){
                $yanshou_content = json_decode($yanshou_record['content'],true);
                foreach ($yanshou_content as $k=>$v){
                    if($v['key'] == 'upload_pics'){
                        $yanshou_record['form'.$k] = explode(',',$yanshou_record['form'.$k]);
                    }
                }
                $yanshou_record['content'] = $yanshou_content;
                $order['yanshou_record'] = $yanshou_record;
            }
        }
        if(getcustom('yuyue_order_recording') && $order['recording_status_msg']){
            // 移除所有字母和括号
            $order['recording_status_msg'] = preg_replace('/[a-zA-Z()$\]]/u', '', $order['recording_status_msg']);
        }
		return json(['order'=>$order,'member'=>$member,'couponrecord'=>$couponrecord]);
	}
	//设置备注
	public function setremark(){
		$orderid = input('post.orderid/d');
		$content = input('post.content');
		$showtype = input('post.showtype',0);
        $allBids = false;
        //平台可见商户订单
        if(getcustom('yuyue_plateform_peisonguser') && bid==0){
            $allBids = true;
        }
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['id','=',$orderid];
        if(!$allBids && $showtype == 0){
            $where[] = ['bid','=',bid];
        }
        $order = Db::name('yuyue_order')->where($where)->find();
        Db::name('yuyue_order')->where($where)->update(['remark'=>$content]);

        \app\common\System::plog('预约订单设置备注'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'设置完成']);
	}
	//改价格
	public function changeprice(){
		$orderid = input('post.orderid/d');
		$newprice = input('post.newprice/f');
        $allBids = false;
        //平台可见商户订单
        if(getcustom('yuyue_plateform_peisonguser') && bid==0){
            $allBids = true;
        }
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['id','=',$orderid];
        if(!$allBids){
            $where[] = ['bid','=',bid];
        }
        $ordernum = date('ymdHis').aid.rand(1000,9999);
        $order =  Db::name('yuyue_order')->where($where)->find();
        if($order['status']!=0){
            return json(['status'=>0,'msg'=>'该订单状态不支持改价']);
        }
        Db::name('yuyue_order')->where('id',$order['id'])->update(['totalprice'=>$newprice,'ordernum'=>$ordernum]);
        Db::name('payorder')->where('orderid',$orderid)->where('type','yuyue')->update(['money'=>$newprice,'ordernum'=>$ordernum]);

        \app\common\System::plog('预约订单修改价格'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'修改完成']);
	}
	//关闭订单
	public function closeOrder(){
		$orderid = input('post.orderid/d');
        $showtype = input('post.showtype',0);
        $allBids = false;
        //平台可见商户订单
        if(getcustom('yuyue_plateform_peisonguser') && bid==0){
            $allBids = true;
        }
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['id','=',$orderid];
        if(!$allBids && $showtype == 0){
            $where[] = ['bid','=',bid];
        }
		$order = Db::name('yuyue_order')->where($where)->find();
//		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if(!$order || $order['status']>1){
			return json(['status'=>0,'msg'=>'关闭失败,订单信息错误']);
		}
		//优惠券抵扣的返还
		if($order['coupon_rid'] > 0){
			//查看是不是计次卡
			$record = Db::name('coupon_record')->where('aid',aid)->where('mid',$order['mid'])->where('id',$order['coupon_rid'])->find();
			if(getcustom('yuyue_coupon') && $record['type']==3){  //将次数加回去
				if($record['used_count']>1){
					Db::name('coupon_record')->where('aid',aid)->where('bid',$order['bid'])->where('id',$record['id'])->dec('used_count')->update();
					$hxorder = [];
					$hxorder['aid'] = aid;
					$hxorder['bid'] = $order['bid'];
					$hxorder['uid'] = 0; //师傅的id
					$hxorder['mid'] = $order['mid'];
					$hxorder['orderid'] = $record['id'];
					$hxorder['ordernum'] = date('YmdHis');
					$hxorder['title'] = $record['couponname'];
					$hxorder['type'] = 'coupon';
					$hxorder['createtime'] = time();
					$hxorder['remark'] = '订单取消:'.$order['title'];
					Db::name('hexiao_order')->insert($hxorder);
				}
				if($record['status']==1)
					Db::name('coupon_record')->where('id',$record['id'])->update(['status'=>0,'usetime'=>'']);
			}else{
	            \app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
			} 
		}	
		if($order['status']==1){
			//如果订单金额大于0 走退款
			if($order['totalprice']>0){
				$rs = \app\common\Order::refund($order,$order['totalprice'],'后台退款');
				if($rs['status']==0){
					return json(['status'=>0,'msg'=>$rs['msg']]);
				}
			}
			Db::name('yuyue_order')->where('id',$orderid)->where('aid',aid)->where('bid',$order['bid'])->update(['status'=>4,'closetime'=>time(),'refund_money'=>$order['totalprice'],'refund_status'=>2]);
			//积分抵扣的返还
			if($order['scoredkscore'] > 0){
				\app\common\Member::addscore(aid,$order['mid'],$order['scoredkscore'],'订单退款返还');
			}
			//余额抵扣的返还
			if(getcustom('yuyue_money_dec') && $order['dec_money'] > 0){
				\app\common\Member::addmoney(aid,$order['mid'],$order['dec_money'],'订单退款返还,订单号: '.$order['ordernum']);
			}
			//扣除消费赠送积分
            \app\common\Member::decscorein(aid,'yuyue',$order['id'],$order['ordernum'],'订单退款扣除消费赠送');
			//取消配送订单
			Db::name('yuyue_worker_order')->where('orderid',$orderid)->where('aid',aid)->where('bid',$order['bid'])->update(['status'=>-1,'closetime'=>time()]);

			//退款成功通知
			$tmplcontent = [];
			$tmplcontent['first'] = '您的订单已经完成退款，¥'.$order['totalprice'].'已经退回您的付款账户，请留意查收。';
			$tmplcontent['remark'] = '请点击查看详情~';
			$tmplcontent['orderProductPrice'] = (string) $order['totalprice'];
			$tmplcontent['orderProductName'] = $order['title'];
			$tmplcontent['orderName'] = $order['ordernum'];
            $tmplcontentNew = [];
            $tmplcontentNew['character_string1'] = $order['ordernum'];//订单编号
            $tmplcontentNew['thing2'] = $order['title'];//商品名称
            $tmplcontentNew['amount3'] = $order['totalprice'];//退款金额
			\app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_tuisuccess',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
			//订阅消息
			$tmplcontent = [];
			$tmplcontent['amount6'] = $order['refund_money'];
			$tmplcontent['thing3'] = $order['title'];
			$tmplcontent['character_string2'] = $order['ordernum'];
			
			$tmplcontentnew = [];
			$tmplcontentnew['amount3'] = $order['refund_money'];
			$tmplcontentnew['thing6'] = $order['title'];
			$tmplcontentnew['character_string4'] = $order['ordernum'];
			\app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_tuisuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);
		}else{
			$rs = Db::name('yuyue_order')->where('id',$orderid)->where('aid',aid)->where('bid',$order['bid'])->update(['status'=>4,'closetime'=>time()]);
		}

        //更新销量
        Db::name('yuyue_product')->where('id',$order['proid'])->where('aid',aid)->update(['stock'=>Db::raw("stock+".$order['num']),'sales'=>Db::raw("sales-".$order['num'])]);

        //退款减去商户销量
        \app\model\Payorder::addSales($order['id'],'yuyue',$order['aid'],$order['bid'],-$order['num']);

        \app\common\Order::order_close_done(aid,$orderid,'yuyue');

        \app\common\System::plog('预约订单关闭'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//改为已支付
	public function ispay(){
		if(bid > 0) showmsg('无权限操作');
		$orderid = input('post.orderid/d');
        $allBids = false;
        //平台可见商户订单
        if(getcustom('yuyue_plateform_peisonguser') && bid==0){
            $allBids = true;
        }
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['id','=',$orderid];
        if(!$allBids){
            $where[] = ['bid','=',bid];
        }
		$order = Db::name('yuyue_order')->where($where)->find();
        if($order['status']!=0){
            return json(['status'=>0,'msg'=>'订单状态不支持该操作']);
        }
		Db::name('yuyue_order')->where('id',$order['id'])->update(['status'=>1,'paytime'=>time(),'paytype'=>'后台支付']);
		Db::name('payorder')->where('orderid',$order['id'])->where('type','yuyue')->update(['status'=>1,'paytime'=>time(),'paytype'=>'后台支付']);

		\app\model\Payorder::yuyue_pay($orderid);

        \app\common\System::plog('预约订单修改为已支付'.$orderid.'，订单号：'.$order['ordernum']);

		return json(['status'=>1,'msg'=>'操作成功']);
	}

	//查服务进度
	public function getExpress(){
		$orderid = input('post.orderid/d');
		$order = Db::name('yuyue_order')->where('id',$orderid)->where('aid',aid)->find();
		$list = $this->getJindu($order['worker_orderid']);
		return json(['status'=>1,'data'=>$list]);
	}
	//退款审核
	public function refundCheck(){
		$orderid = input('post.orderid/d');
		$st = input('post.st/d');
		$remark = input('post.remark');
		$order = Db::name('yuyue_order')->where('id',$orderid)->where('aid',aid)->find();
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if($st==2){
			Db::name('yuyue_order')->where('id',$orderid)->where('aid',aid)->update(['refund_status'=>3,'refund_checkremark'=>$remark]);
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
			\app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_tuierror',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
			//订阅消息
			$tmplcontent = [];
			$tmplcontent['amount3'] = $order['refund_money'];
			$tmplcontent['thing2'] = $order['title'];
			$tmplcontent['character_string1'] = $order['ordernum'];
			
			$tmplcontentnew = [];
			$tmplcontentnew['amount3'] = $order['refund_money'];
			$tmplcontentnew['thing8'] = $order['title'];
			$tmplcontentnew['character_string4'] = $order['ordernum'];
			\app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_tuierror',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);
			//短信通知
			$member = Db::name('member')->where('id',$order['mid'])->find();
			if($member['tel']){
				$tel = $member['tel'];
			}else{
				$tel = $order['tel'];
			}
			$rs = \app\common\Sms::send(aid,$tel,'tmpl_tuierror',['ordernum'=>$order['ordernum'],'reason'=>$remark]);

			return json(['status'=>1,'msg'=>'退款已驳回']);
		}elseif($st == 1){
			if($order['status']!=1 && $order['status']!=2){
				return json(['status'=>0,'msg'=>'该订单状态不允许退款']);
			}
			$rs = \app\common\Order::refund($order,$order['refund_money'],$order['refund_reason']);
			if($rs['status']==0){
				return json(['status'=>0,'msg'=>$rs['msg']]);
			}

			Db::name('yuyue_order')->where('id',$orderid)->where('aid',aid)->update(['status'=>4,'closetime'=>time(),'refund_status'=>2]);
				
			//取消配送订单
			Db::name('yuyue_worker_order')->where('id',$order['worker_orderid'])->update(['status'=>-1,'closetime'=>time()]);

            //退款减去商户销量
            $refund_num = Db::name('yuyue_order')->where('id',$orderid)->sum('num');
            \app\model\Payorder::addSales($orderid,'yuyue',aid,$order['bid'],-$refund_num);

            //减去商品销量，增加库存
            Db::name('yuyue_product')->where('aid',aid)->where('id',$order['proid'])->update(['stock'=>Db::raw("stock+".$refund_num),'sales'=>Db::raw("sales-".$refund_num)]);

			//积分抵扣的返还
			if($order['scoredkscore'] > 0){
				\app\common\Member::addscore(aid,$order['mid'],$order['scoredkscore'],'订单退款返还');
			}

			if( getcustom('yuyue_money_dec') && $order['dec_money'] > 0){
				\app\common\Member::addmoney(aid,$order['mid'],$order['dec_money'],'订单退款返还,订单号: '.$order['ordernum']);
			}
			//扣除消费赠送积分
            \app\common\Member::decscorein(aid,'yuyue',$order['id'],$order['ordernum'],'订单退款扣除消费赠送');
			//退款退还佣金
			if(getcustom('commission_orderrefund_deduct')){
				\app\common\Fenxiao::refundFenxiao(aid,$order['id'],'yuyue');
			}
            \app\common\Order::order_close_done(aid,$orderid,'yuyue');
			//退款成功通知
			$tmplcontent = [];
			$tmplcontent['first'] = '您的订单已经完成退款，¥'.$order['refund_money'].'已经退回您的付款账户，请留意查收。';
			$tmplcontent['remark'] = '请点击查看详情~';
			$tmplcontent['orderProductPrice'] = (string) $order['refund_money'];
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
			$tmplcontentnew['thing6'] = $order['title'];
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
			if(getcustom('hmy_yuyue')){
				$rs = \app\custom\Yuyue::refund($order);
			}

            \app\common\System::plog('预约订单退款'.$orderid.'，订单号：'.$order['ordernum']);
			return json(['status'=>1,'msg'=>'已退款成功']);
		}
	}
	//删除
	public function del(){
		$id = input('post.id/d');
        $order = Db::name('yuyue_order')->where('aid',aid)->where('id',$id)->find();
		if(bid == 0){
            $where = $where1 = [];
            $where[] = ['aid','=',aid];
            $where[] = ['id','=',$id];
            $where1[] = ['aid','=',aid];
            $where1[] = ['orderid','=',$id];
            $allBids = false;
            //平台可见商户订单
            if(getcustom('yuyue_plateform_peisonguser')){
                $allBids = true;
            }
//            if(!$allBids){
//                $where[] = ['bid','=',bid];
//                $where1[] = ['bid','=',bid];
//            }

			Db::name('yuyue_order')->where($where)->delete();
			//删除派单的订单
			Db::name('yuyue_worker_order')->where($where1)->delete();
		}else{
			Db::name('yuyue_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->delete();
			//删除派单的订单
			Db::name('yuyue_worker_order')->where('aid',aid)->where('bid',bid)->where('orderid',$id)->delete();
		}
        \app\common\Order::order_close_done(aid,$id,'yuyue');
        \app\common\System::plog('预约订单删除'.$id.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'删除成功']);
	}

	//查进度
    public function getJindu($express_no){
        $psorderinfo =Db::name('yuyue_worker_order')->where('id',$express_no)->find();
        $psuser = Db::name('yuyue_worker')->where('id',$psorderinfo['worker_id'])->find();
        //查看是服务方式
        $order = Db::name('yuyue_order')->where('id',$psorderinfo['orderid'])->find();
        if($order['fwtype']==1){
            $list = [];
            if($psorderinfo['createtime']){
                $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['createtime']),'context'=>'已发布服务单'];
            }
            if($psorderinfo['starttime']){
                $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['starttime']),'context'=>'等待顾客'.$order['linkman'].'('.$order['tel'].')'.'到店'];
            }
            if($psorderinfo['daodiantime']){
                $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['daodiantime']),'context'=>'顾客已到店'];
            }
            if($psorderinfo['endtime']){
                $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['endtime']),'context'=>'服务完成'];
            }
        }else{
            $list = [];
            if($psorderinfo['createtime']){
                $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['createtime']),'context'=>'已发布服务单'];
            }
            if(getcustom('yuyue_apply')){
                if($psorderinfo['starttime']){
                    $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['starttime']),'context'=>'服务人员'.$psuser['realname'].'('.$psuser['tel'].')'.'已接单'];
                }
                if($psorderinfo['daodiantime']){
                    $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['daodiantime']),'context'=>'服务人员已出发'];
                }
                if($psorderinfo['sign_time']){
                    $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['sign_time']),'context'=>'服务人员已开始服务'];
                }
            }else{
                if($psorderinfo['starttime']){
                    $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['starttime']),'context'=>'服务人员'.$psuser['realname'].'('.$psuser['tel'].')'.'正在途中'];
                }
                if($psorderinfo['daodiantime']){
                    $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['daodiantime']),'context'=>'服务人员已到达现场'];
                }
            }
            if($psorderinfo['endtime']){
                $list[] = ['time'=>date('Y-m-d H:i',$psorderinfo['endtime']),'context'=>'服务完成'];
            }
        }

        $list = array_reverse($list);
        return $list;
	}
	
	public function collect(){ //确认完成
		$post = input('post.');
		$orderid = intval($post['orderid']);
        $showtype = input('post.showtype',0);
        $isSearchBid = true;
        $where = [];
        $where[] = ['aid','=',aid];
        if($isSearchBid && $showtype == 0){
            $where[] = ['bid','=',bid];
        }
		$order = Db::name('yuyue_order')->where($where)->where('id',$orderid)->find();
		$psorder = Db::name('yuyue_worker_order')->where('aid',aid)->where('id',$order['worker_orderid'])->find();
        $sysset = Db::name('yuyue_set')->where('aid',aid)->where('bid',bid)->find();
        if($sysset['finish_confirm'] == 0){
		    if($psorder['status']!=2 && $psorder['status']!=1) return json(['status'=>0,'msg'=>'订单状态不符合']);
        }
        if($order['balance_price']>0 && $order['balance_pay_status']!=1){
			return json(['status'=>0,'msg'=>'请等顾客支付尾款后，再点击完成']);
		}
		if(getcustom('yuyue_apply') && $order['addmoney']>0 && $order['addmoneyStatus']!=1){
			return json(['status'=>0,'msg'=>'请等顾客支付差价后，再点击完成']);
		}
		$updata = [];
		$updata['status'] = 3;
		$updata['endtime'] = time();
		Db::name('yuyue_worker')->where('id',$psorder['worker_id'])->inc('totalnum')->update();
		$remark = '核销员['.$this->user['un'].']核销';

        $orderUp = ['status'=>3,'collect_time'=>time(),'collect_source'=>4,'collect_operator'=>defined('uid') ? uid : 0,'remark'=>$remark];
        if ($sysset['finish_confirm'] == 1 &&  $sysset['confirm_type'] == 2){
            $orderUp['isticheng'] = 1;
        }
		db('yuyue_order')->where(['aid'=>aid,'id'=>$orderid])->update($orderUp);
		$rs = \app\common\Order::collect($order,'yuyue');
		if($rs['status'] == 0) return json($rs);
		\app\common\YuyueWorker::addmoney(aid,$psorder['bid'],$psorder['worker_id'],$psorder['ticheng'],'服务提成');
		Db::name('yuyue_worker_order')->where('id',$order['worker_orderid'])->update($updata);

		$data = array();
		$data['aid'] = aid;
		$data['bid'] = $order['bid'];
		$data['uid'] = $this->uid;
		$data['mid'] = $order['mid'];
		$data['orderid']  = $order['id'];
		$data['ordernum'] = $order['ordernum'];
		$data['title']    = $order['title'];
		$data['type']     = 'yuyue';
		$data['createtime'] = time();
		$data['remark'] = $remark;
		$remark = $order['remark'] ? $order['remark'].' '.$data['remark'] : $data['remark'];
        Db::name('hexiao_order')->insert($data);

        \app\common\System::plog('预约订单确认完成'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
    public function defaultSet(){
        $set = Db::name('yuyue_set')->where('aid',aid)->where('bid',bid)->find();
        if(!$set){
            Db::name('yuyue_set')->insert(['aid'=>aid,'bid' => bid]);
        }
    }
    //打印小票
    public function wifiprint(){
        if(getcustom('yuyue_order_wifiprint')){
            $id = input('post.id/d');
            $rs = \app\common\Wifiprint::print(aid,'yuyue',$id,0);
            return json($rs);
        }
    }

    //修改尾款价格
    public function changeBalancePrice(){
        if(getcustom('yuyue_save_balance_price')){
            $orderid = input('post.orderid/d');
            $newprice = input('post.newprice/f');
            $showtype = input('param.showtype',0);
            if(!is_numeric($newprice) || $newprice < 0){
                return json(['status'=>0,'msg'=>'请输入正确的金额']);
            }

            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['id','=',$orderid];
            if(bid == 0){
                if($showtype == 2){
                    $where[] = ['bid','<>',bid];
                }
            }else{
                $where[] = ['bid','=',bid];
            }
            $order =  Db::name('yuyue_order')->where($where)->find();
            if($order['balance_pay_status'] != 0 || $order['status'] >= 3){
                return json(['status'=>0,'msg'=>'该订单状态不支持改价']);
            }
            try{
                Db::startTrans();
                $totalprice = $order['totalprice'] - $order['balance_price'] + $newprice;
                Db::name('yuyue_order')->where($where)->update(['balance_price' => $newprice,'totalprice' => $totalprice]);
                if($order['balance_pay_orderid']){
                    Db::name('payorder')->where('id',$order['balance_pay_orderid'])->update(['money'=>$newprice]);
                }
                Db::commit();
                \app\common\System::plog('预约订单修改尾款价格'.$orderid.'，订单号：'.$order['ordernum']);
                return json(['status'=>1,'msg'=>'修改成功']);
            }catch (\Exception $e){
                Db::rollback();
                return json(['status'=>0,'msg'=>$e->getMessage()]);
            }
        }
    }

    //增加图片上传、保质日期展示
    public function addGuaranteeDate(){
        if(getcustom('yuyue_order_addpic_show_date')){
            $orderid = input('param.id/d');
            $order = Db::name('yuyue_order')->where('aid',aid)->where('id',$orderid)->find();

            if(request()->isAjax()){
                $info = input('post.info/a');
                Db::name('yuyue_order')->where('aid',aid)->where('id',$info['id'])->update([
                    'guarantee_start_date' => $info['guarantee_start_date'] ? strtotime($info['guarantee_start_date']) : '',
                    'guarantee_end_date' => $info['guarantee_end_date'] ? strtotime($info['guarantee_end_date']) : '',
                    'remark_pics' => $info['remark_pics']
                ]);
                \app\common\System::plog('预约服务订单编辑保质期'.$orderid.'，订单号：'.$order['ordernum']);
                return json(['status'=>1,'msg'=>'提交成功']);
            }
            $order['guarantee_start_date'] = $order['guarantee_start_date']? date('Y-m-d',$order['guarantee_start_date']) : '';
            $order['guarantee_end_date'] = $order['guarantee_end_date']? date('Y-m-d',$order['guarantee_end_date']) : '';
            View::assign('info',$order);
            return View::fetch();
        }
    }

    public function recordinglog(){
        if(getcustom('yuyue_order_recording')){
            $id = input('param.id');
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');

                if(input('param.field') && input('param.order')){
                    $order = input('param.field').' '.input('param.order');
                }else{
                    $order = 'id asc';
                }
                $where = array();
                $where[] = ['aid','=',aid];
                $where[] = ['bid','=',bid];
                $where[] = ['orderid','=',$id];
                //if(input('param.realname')) $where[] = ['realname','like','%'.input('param.realname').'%'];

                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['createtime','>=',strtotime($ctime[0])];
                    $where[] = ['createtime','<',strtotime($ctime[1])];
                }

                $count = 0 + Db::name('yuyue_order_recording_log')->where($where)->count();
                $data = Db::name('yuyue_order_recording_log')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                foreach($data as $k=>$v){
                    $data[$k]['createtime'] = date('Y-m-d H:i:s',$v['createtime']);
                    $data[$k]['platform'] = $v['platform'] == 'wx' ? 'PC端' : '移动端';
                    if($v['platform'] == 'wx'){
                        $data[$k]['platform'] = '小程序';
                    }elseif ($v['app'] == 'alipay'){
                        $data[$k]['platform'] = 'app';
                    }else{
                        $data[$k]['platform'] = 'h5';
                    }
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }

            $order = Db::name('yuyue_order')->where('aid',aid)->where('id',$id)->find();
            if($order && $order['recording_status_msg']){
                // 移除所有字母和括号
                $order['recording_status_msg'] = preg_replace('/[a-zA-Z()$\]]/u', '', $order['recording_status_msg']);
            }
            View::assign('order',$order);
            $this->defaultSet();
            return View::fetch();
        }
    }

    //删除
    public function recordingdel(){
        if(getcustom('yuyue_order_recording')){
            $ids = input('post.ids/a');
            $ordernums = Db::name('yuyue_order')->where('aid',aid)->where('id','in',$ids)->column('ordernum');
            Db::name('yuyue_order_recording_log')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->delete();
            \app\common\System::plog('删除服务订单录音'.implode(',',$ids).'，订单号：'.implode(',',$ordernums));
            return json(['status'=>1,'msg'=>'删除成功']);
        }
    }
}
