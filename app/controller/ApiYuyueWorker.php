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

namespace app\controller;

use app\common\Alipay;
use app\common\Wechat;
use think\facade\Db;
class ApiYuyueWorker extends ApiCommon
{
	public $worker;
	public function initialize(){
		parent::initialize();
		//$this->checklogin();
		if(!$this->member){
			echojson(['status'=>-4,'msg'=>'请先登录服务人员绑定的用户','url'=>'/pagesM/index/login?frompage=/yuyue/yuyue/my']);
		}
		if(!$this->worker && request()->action() != 'login'){
			$worker = Db::name('yuyue_worker')->where('aid',aid)->where('mid',mid)->find();
			if(!$worker){
				echojson(['status'=>-4,'msg'=>'请先登录','url'=>'/yuyue/yuyue/login']);
			}else{
				$this->worker = $worker;
			}
		}
		//查看状态
		if(getcustom('yuyue_apply') && $worker){
			if($worker['shstatus']!=1){
				echojson(['status'=>-4,'msg'=>'账号审核未通过','url'=>'/yuyue/yuyue/apply']);
			}
		}
	}
	//服务人员登录
	public function login(){
		if(request()->isPost()){
			$username = trim(input('post.username'));
			$password = trim(input('post.password'));
			$captcha = trim(input('post.captcha'));
			if($username=='' || $password==''){
				return $this->json(['status'=>0,'msg'=>'用户名和密码不能为空']);
			}elseif($captcha == ''){
				return $this->json(['status'=>0,'msg'=>'验证码不能为空']);
			}elseif(strtolower($captcha) != strtolower(cache($this->sessionid.'_captcha'))){
				 return $this->json(['status'=>0,'msg'=>'验证码错误']);
			}
			$rs = Db::name('yuyue_worker')->where('aid',aid)->where(['un'=>$username,'pwd'=>md5($password)])->find();
			if($rs){
				$aid = $rs['aid'];
				if($rs['status']!=1) return ['status'=>0,'msg'=>'账号未启用'];
				Db::name('yuyue_worker')->where('aid',aid)->where('mid',mid)->update(['mid'=>'']);
				Db::name('yuyue_worker')->where('id',$rs['id'])->update(['mid'=>mid]);
				if(!$rs['headimg']){
					Db::name('yuyue_worker')->where('id',$rs['id'])->update(['headimg'=>$rs['headimg']]);
				}
				return $this->json(['status'=>1,'msg'=>'登录成功']);
			}else{
				return $this->json(['status'=>2,'msg'=>'账号或密码错误']);
			}
		}else{
			return $this->json(['status'=>1]);
		}
	}
	//修改密码
	public function setpwd(){
		if(request()->isPost()){
			$user = Db::name('yuyue_worker')->where('id',$this->worker['id'])->find();
			$oldpwd = input('post.oldpwd');
			$pwd = input('post.pwd');
			if(md5($oldpwd)!=$user['pwd']){
				return $this->json(['status'=>0,'msg'=>'原密码输入错误']);
			}
			Db::name('yuyue_worker')->where('id',$user['id'])->update(['pwd'=>md5($pwd)]);
			return $this->json(['status'=>1,'msg'=>'修改成功']);
		}
		$user = Db::name('yuyue_worker')->field('id,un')->where('id',$this->worker['id'])->find();
		$rdata = [];
		$rdata['status'] = 1;
		$rdata['user'] = $user;
		return $this->json($rdata);
	}
	//更新我的位置
	public function updatemylocation(){
		$longitude = input('param.longitude');
		$latitude = input('param.latitude');
		if($latitude && $longitude){
			Db::name('yuyue_worker')->where('id',$this->worker['id'])->update(['longitude'=>$longitude,'latitude'=>$latitude]);
		}
		return $this->json(['status'=>1,'msg'=>'']);
	}
	//接单大厅
	public function dating(){
        $allBid = false;
        //使用平台
        if(getcustom('yuyue_plateform_peisonguser')){
            $allBid = true;
        }
        $set = Db::name('yuyue_set')->where('aid',aid)->where('bid',$this->worker['bid'])->find();
		$where = [];
		$where[] = ['aid','=',aid];
        if(!$allBid){
            $where[] = ['bid','=',$this->worker['bid']];
        }
		$where[] = ['worker_id','=',0];
		$where[] = ['status','=',0];
		if(input('param.keyword')){
			$where[] = ['binfo','like','%'.input('param.keyword').'%'];
		}
        //派单类型范围
        if(getcustom('yuyue_paidan_classify') || getcustom('yuyue_apply')){
            //按照类型派单
            if($set['paidan_classify'] == 1){
                if($this->worker['fwcids']){
                    $fwcids = explode(',',$this->worker['fwcids']);
                    $str = array_map(function($id) {
                        return "find_in_set({$id}, p.cid)";
                    }, $fwcids);
                    $rawStr[] = Db::raw(implode(' OR ',$str));
                    $oids = Db::name('yuyue_order')
                        ->alias('o')
                        ->join('yuyue_product p', 'o.proid = p.id')
                        ->where('o.aid', aid)
                        ->where($rawStr)
                        ->column('o.id');
                    $where[] = ['orderid','in',$oids];
                }
            }
        }

        $pernum = 20;
		$pagenum = input('post.pagenum');
		if(!$pagenum) $pagenum = 1;
		$worker = Db::name('yuyue_worker')->where('id',$this->worker['id'])->find();
		$category = Db::name('yuyue_worker_category')->where('id',$worker['cid'])->find();
		$datalist = Db::name('yuyue_worker_order')->where($where)->page($pagenum,$pernum)->order('id desc')->select()->toArray();
		if(!$datalist) $datalist = array();
        $datalist = $this->getListsdistance($datalist,$worker);
		foreach($datalist as $key=>$v){
			$datalist[$key]['orderinfo'] = json_decode($v['orderinfo'],true);
			$datalist[$key]['binfo'] = json_decode($v['binfo'],true);
			$datalist[$key]['prolist'] = json_decode($v['prolist'],true);
			//商家到用户的距离
			if($v['juli']> 1000){  
				$datalist[$key]['juli'] = round($v['juli']/1000,1);
				$datalist[$key]['juli_unit'] = 'km';
			}else{
				$datalist[$key]['juli_unit'] = 'm';
			}
			//师傅到用户的距离 骑行距离
//            $mapqq = new \app\common\MapQQ();
//            $bicycl = $mapqq->getDirectionDistance($v['longitude2'],$v['latitude2'],$worker['longitude'],$worker['latitude'],1);
//            if($bicycl && $bicycl['status']==1){
//                $juli2 = $bicycl['distance'];
//            }else{
//                $juli2 = getdistance($v['longitude2'],$v['latitude2'],$worker['longitude'],$worker['latitude'],1);
//            }
//			$datalist[$key]['juli2'] = $juli2;
            $juli2 = $v['juli2'];
			if($juli2> 1000){
				$datalist[$key]['juli2'] = round($juli2/1000,1);
				$datalist[$key]['juli2_unit'] = 'km';
			}else{
				$datalist[$key]['juli2_unit'] = 'm';
			}
			$datalist[$key]['leftminute'] = ceil(($v['yujitime'] - time()) / 60);

			// 等级提成
			if(getcustom('yuyue_level_givemoney')){
				$paidan_money = 0;
                $worker_id = Db::name('yuyue_worker')->where('aid',aid)->where('mid',mid)->value('id');
                if($worker_id){
                	$product = Db::name('yuyue_product')->alias('p')
                		->join('yuyue_order o','o.proid=p.id')
                		->where('o.id',$v['orderid'])
                		->field('p.jiesuantype,p.tichengtype,p.ticheng_bili,p.ticheng_money,o.totalprice,o.product_price')
                		->find();
                	$worker_levelid = Db::name('member')->where('aid',aid)->where('id',mid)->value('levelid');
	        		if($product && $product['jiesuantype']==1){
	        			// 比例
						$ticheng_bili = json_decode($product['ticheng_bili'],true);
						$tc_bfb = 0;
						if(!empty($ticheng_bili[$worker_levelid]['tcbili'])){
							$tc_bfb = $ticheng_bili[$worker_levelid]['tcbili'];
						}
			            if($product['tichengtype']==1){
			            	// 实付款
			                $paidan_money = $product['totalprice']*$tc_bfb/100;
			            }else{
			            	// 商品价
			                $paidan_money = $product['product_price']*$tc_bfb/100;
			            }
			        }else{
			        	// 金额
			        	$ticheng_money = json_decode($product['ticheng_money'],true);

			        	$tcmoney = 0;
						if(!empty($ticheng_money[$worker_levelid]['tcmoney'])){
							$tcmoney = $ticheng_money[$worker_levelid]['tcmoney'];
						}
			            $paidan_money = $tcmoney;
			        }
                }
                $datalist[$key]['ticheng'] = round($paidan_money,2);
            }else{
            	$datalist[$key]['ticheng'] = round($v['ticheng'],2);
            }
			

			//查看可抢单时间
			$datalist[$key]['isqd']=true;
			if(getcustom('yuyue_delayed')){
				if($category['delayedtime']>0){
					$qdtime = $v['createtime']+$category['delayedtime']*60;
					if($qdtime-time()>0){
						$datalist[$key]['isqd']=false;
						$datalist[$key]['delayedtime'] = $category['delayedtime'];
						$datalist[$key]['djs'] = '0分0秒';
					}
				}

			}


		}

		$showform = $set['formurl'] ? 1 : 0;
		
		$isdelayed = false;
		if(getcustom('yuyue_delayed') && $category['delayedtime']>0){
			$isdelayed = true;
		}
	
		$rdata = [];
		$rdata['status'] = 1;
		$rdata['isdelayed'] = $isdelayed;
		$rdata['datalist'] = $datalist;
		$rdata['nowtime'] = time();
		$rdata['showform'] = $showform;
		if(getcustom('yuyue_before_starting')){
			$tmplids = [];
			if(platform == 'wx'){
				$wx_tmplset = Db::name('wx_tmplset')->where('aid',aid)->find();
				if($wx_tmplset['tmpl_yuyue_before_starting']){
					$tmplids[] = $wx_tmplset['tmpl_yuyue_before_starting'];
				}
			}
			$rdata['tmplids'] = $tmplids;
		}
        if(getcustom('yuyue_worker_gonggao')){
            $rdata['gonggao'] = [
                'scroll_gonggao_status'=>$set['scroll_gonggao_status'],
                'scroll_gonggao'=>$set['scroll_gonggao'],
                'gonggao_speed'=>$set['gonggao_speed'],
            ];
        }
        if(getcustom('yuyue_worker_banner')){
            $rdata['banners'] = [
                'banners_status' => $set['banners_status'],
                'banners_data' => json_decode($set['banners'],true),
            ];
        }
		return $this->json($rdata);
	}
	//抢单
	public function qiangdan(){
		$id = input('param.id/d');
		if(!$id) return $this->json(['status'=>0,'msg'=>'参数错误']);
		$psorder = Db::name('yuyue_worker_order')->where('aid',aid)->where('id',$id)->find();
		if(!$psorder) return $this->json(['status'=>0,'msg'=>'订单不存在']);
		if($psorder['status']!=0) return $this->json(['status'=>0,'msg'=>'手慢了']);

		if(getcustom('yuyue_delayed')){
			$worker = Db::name('yuyue_worker')->where('id',$this->worker['id'])->find();
			$category = Db::name('yuyue_worker_category')->where('id',$worker['cid'])->find();
			if($category['delayedtime']>0){
				if($psorder['createtime']+$category['delayedtime']*60>time()){
					return $this->json(['status'=>0,'msg'=>'未到抢单时间请稍后']);
				}
			}
		}

		//查看该服务人员是否在该时间已经接单
		$orders = Db::name('yuyue_order')->where('aid',aid)->where('id',$psorder['orderid'])->find();
		$order = Db::name('yuyue_order')->where('aid',aid)->where('worker_id',$this->worker['id'])->where('status','in','1,2')->where('yy_time',$orders['yy_time'])->find();
		if($order) return $this->json(['status'=>0,'msg'=>'此时间您已经接单，不可再抢单']);
		
		//查看订单状态
		if($orders['status']==4) 	return $this->json(['status'=>0,'msg'=>'订单已取消']);

		if(getcustom('yuyue_level_givemoney')){
			$orders['worker_id'] = $this->worker['id'];
			$ticheng = \app\model\YuyueWorkerOrder::tichenglevel([],$orders);
		}

		$update = [];
		$update['worker_id'] = $this->worker['id'];
		$update['worker_orderid'] = $id;
		$update['send_time'] = time();
		if(isset($ticheng)){
			$update['paidan_money'] = $ticheng;
		}
		Db::name('yuyue_order')->where('aid',aid)->where('id',$psorder['orderid'])->update($update);

		$update = [];
		$update['status'] = 1;
		$update['worker_id'] = $this->worker['id'];
		$update['starttime'] = time();
		if(isset($ticheng)){
			$update['ticheng'] = $ticheng;
		}
		Db::name('yuyue_worker_order')->where('id',$id)->update($update);
		send_socket(['type'=>'yuyue_worker_jiedan','data'=>['aid'=>aid,'mid'=>mid,'psorderid'=>$psorder['id']]]);
        // 通知
        $tmplcontent_new = [];
        $tmplcontent_new['character_string11'] =  $orders['ordernum'];
        $tmplcontent_new['thing9'] = $this->worker['realname'];
        $tmplcontent_new['time5'] = date('Y-m-d H:i',time());
        $tmplcontent_new['phone_number3'] = $this->worker['tel'];
        \app\common\Wechat::createSendTmplData(aid,$orders['bid'],$orders['mid'],'tmpl_yuyue_jiedan',[],'yuyue/yuyue/orderlist',0,$tmplcontent_new,'sendtmpl');
		return $this->json(['status'=>1,'msg'=>'抢单成功']);
	}
	//改状态
	public function setst(){
		$id = input('param.id/d');
		$st = input('param.st/d');
		$psorder = Db::name('yuyue_worker_order')->where('aid',aid)->where('worker_id',$this->worker['id'])->where('id',$id)->find();
		if(!$psorder) return $this->json(['status'=>0,'msg'=>'订单不存在']);
		$sysset = Db::name('yuyue_set')->where('aid',aid)->where('bid',$psorder['bid'])->find();
		$updata = [];
		$updata['status'] = $st;
		if(getcustom('extend_yuyue_car')){
			//取消订单
			if($st == 10){
				if($psorder['status']!=1) return $this->json(['status'=>0,'msg'=>'订单状态不符合']);
				$admin = Db::name('admin')->where('id',aid)->field('yuyuecar_status')->find();
				//查询是否有洗车权限
				if($admin && $admin['yuyuecar_status'] == 1){
					//查询用户订单
					$order = Db::name('yuyue_order')->where(['id'=>$psorder['orderid'],'worker_orderid'=>$id,'worker_id'=>$this->worker['id'],'aid'=>aid])->find();
					if($order){
						//只有洗车产品有此功能
						if($order['protype'] == 1){
							$cancel = Db::name('yuyue_worker_order')->where('id',$psorder['orderid'])->update(['status'=>10]);
							if($cancel){
								//重置订单
								$uporder = Db::name('yuyue_order')->where('id',$psorder['orderid'])->update(['worker_id'=>0,'worker_orderid'=>0]);

				                //下一个小时内的结束时间
                                $next_endtime = strtotime(date("Y-m-d H",$order['paytime']).':00:00')+2*60*60;

                                //转换预约时间
                                $yydate = explode('-',$order['yy_time']);
                                //开始时间
                                $begindate = $yydate[0];
                                if(strpos($begindate,'年') === false){
                                    $begindate = date('Y').'年'.$begindate;
                                }
                                $begindate = preg_replace(['/年|月/','/日/'],['-',''],$begindate);
                                $begintime = strtotime($begindate);

                                //如果等于或超出结束时间
                                if($begintime>=$next_endtime){
			                    //进入抢单大厅
				                    $rs = \app\model\YuyueWorkerOrder::create($order,0,'');
				                }else{
				                    //继续派单
				                    $worker_id = \app\custom\YuyueCustom::get_worker($order);
				                    if($worker_id){
				                        \app\model\YuyueWorkerOrder::create($order,$worker_id,'');
				                    }
				                }
							}
						}else{
							return $this->json(['status'=>0,'msg'=>'暂无此功能']);
						}
					}else{
						return $this->json(['status'=>0,'msg'=>'用户订单不存在']);
					}
				}else{
					return $this->json(['status'=>0,'msg'=>'暂无此功能']);
				}
			}
		}

		if($st == 2){
			if($psorder['status']!=1) return $this->json(['status'=>0,'msg'=>'订单状态不符合']);
			$uporder = [];
			$uporder['status'] = 2;

			if(getcustom('extend_yuyue_car')){
				$admin = Db::name('admin')->where('id',aid)->field('yuyuecar_status')->find();
				if($admin && $admin['yuyuecar_status'] == 1){
					$startpic = input('pics')?input('pics'):'';
					if(!$startpic){
						return $this->json(['status'=>0,'msg'=>'请上传图片']);
					}
					$picnum = count($startpic);
					if($picnum<4){
						return $this->json(['status'=>0,'msg'=>'请上传至少四张图片']);
					}

					//更新师傅订单
					$updata['startpic'] = implode(',',$startpic);
					//更新用户订单
					$uporder['startpic']  = $updata['startpic'];
				}
			}

			db('yuyue_order')->where(['aid'=>aid,'id'=>$psorder['orderid']])->update($uporder);
            $order = db('yuyue_order')->where(['aid'=>aid,'id'=>$psorder['orderid']])->find();
            //发货信息录入 微信小程序+微信支付
            if($order['platform'] == 'wx' && ($order['paytypeid'] == 2 || $order['paytypeid'] == 1)){
                \app\common\Order::wxShipping(aid,$order,'yuyue');
            }
			$updata['daodiantime'] = time();
		}
		if($st == 3){
            if(getcustom('yuyue_worker_upload_service_pics')){
                if($sysset['upload_service_pics_status'] == 1){
                    if(empty($psorder['service_finish_pics']) || empty($psorder['service_pics']) || empty($psorder['service_before_pics'])){
                        return $this->json(['status'=>0,'msg'=>'请上传服务图片']);
                    }
                }
            }
			if($psorder['status']!=2) return $this->json(['status'=>0,'msg'=>'订单状态不符合']);

			$order = db('yuyue_order')->where(['aid'=>aid,'id'=>$psorder['orderid']])->find();
			if($order['balance_price']>0 && $order['balance_pay_status']!=1){
				return $this->json(['status'=>0,'msg'=>'请等顾客支付尾款后，再点击完成']);
			}
			if(getcustom('yuyue_apply') && $order['addmoney']>0 && $order['addmoneyStatus']!=1){
				return $this->json(['status'=>0,'msg'=>'请等顾客支付差价后，再点击完成']);
			}

			$uporder = [];
			$uporder['status'] = 3;
			$uporder['collect_time'] = time();
			$uporder['collect_source'] = 4;
			$uporder['collect_operator'] = $this->worker['id'];
			if(getcustom('extend_yuyue_car')){
				$admin = Db::name('admin')->where('id',aid)->field('yuyuecar_status')->find();
				if($admin && $admin['yuyuecar_status'] == 1){
					$endpic = input('pics')?input('pics'):'';
					if(!$endpic){
						return $this->json(['status'=>0,'msg'=>'请上传图片']);
					}
					$picnum = count($endpic);
					if($picnum<4){
						return $this->json(['status'=>0,'msg'=>'请上传至少四张图片']);
					}

					//更新师傅订单
					$updata['endpic'] = implode(',',$endpic);
					//更新用户订单
					$uporder['endpic']  = $updata['endpic'];
				}
			}
            if($sysset['finish_confirm'] == 1) {
                //开启服务完成确认 不修改订单状态
                unset($uporder['status'],$uporder['collect_time'],$uporder['collect_source'],$uporder['collect_operator']);
                unset($updata['status']);
            }

			$updata['endtime'] = time();
            if($uporder){
                db('yuyue_order')->where(['aid' => aid, 'id' => $psorder['orderid']])->update($uporder);
            }
            if($sysset['finish_confirm'] == 0) {
                Db::name('yuyue_worker')->where('id',$this->worker['id'])->inc('totalnum')->update();
                $rs = \app\common\Order::collect($order, 'yuyue');
                if ($rs['status'] == 0) return $this->json($rs);
                \app\common\YuyueWorker::addmoney(aid, $psorder['bid'], $this->worker['id'], $psorder['ticheng'], '服务提成');
            }

		}
		if(getcustom('yuyue_apply') && $st==5){  //签到开始服务
			//查看是否在签到范围内
			$set = db('yuyue_set')->where(['aid'=>aid])->find();
			$order = db('yuyue_order')->where(['aid'=>aid,'id'=>$psorder['orderid']])->find();
			$juli = getdistance($this->worker['longitude'],$this->worker['latitude'],$order['longitude'],$order['latitude'],1);
			$juli = round($juli/1000,1);
			if($set['sign_juli']>0 && $juli>$set['sign_juli']){
				return $this->json(['status'=>0,'msg'=>'不在签到范围内，请到达客户订单地址后点击开始']);
			}	
			$updata['status'] = 2;
			$updata['sign_status']=1;
			$updata['sign_time'] = time();
		}

		Db::name('yuyue_worker_order')->where('id',$id)->update($updata);
		return $this->json(['status'=>1,'msg'=>'操作成功']);
	}
	//我的配送单
	public function orderlist(){
		$st = input('param.st');
		if(!input('?param.st') || $st === ''){
			$st = 'all';
		}
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['worker_id','=',$this->worker['id']];
		$where[] = ['status','<>',10];
		if($st == '11'){
			$where[] = ['status','<>',4];
		}elseif($st == '0'){
			$where[] = ['status','=',0];
		}elseif($st == '1'){
			$where[] = ['status','=',1];
		}elseif($st == '2'){
			$where[] = ['status','=',2];
		}elseif($st == '3'){
			$where[] = ['status','=',3];
		}elseif($st == '4'){
			$where[] = ['status','=',4];
		}
		if(input('param.keyword')){
			$where[] = ['binfo','like','%'.input('param.keyword').'%'];
		}
		if(input('param.mid')){
			$where[] = ['mid','=',input('param.mid')];
		}
		$pernum = 10;
		$pagenum = input('post.pagenum');
		if(!$pagenum) $pagenum = 1;
		$worker = Db::name('yuyue_worker')->where('id',$this->worker['id'])->find();
		$datalist = Db::name('yuyue_worker_order')->where($where)->page($pagenum,$pernum)->order('id desc')->select()->toArray();
		if(!$datalist) $datalist = array();
		$datalist = $this->getListsdistance($datalist,$worker);
		foreach($datalist as $key=>$v){
			$datalist[$key]['orderinfo'] = json_decode($v['orderinfo'],true);
			$datalist[$key]['binfo'] = json_decode($v['binfo'],true);
			$datalist[$key]['prolist'] = json_decode($v['prolist'],true);
			if(getcustom('yuyue_custom_yanshou')){
				if($datalist[$key]['prolist']){
					foreach ($datalist[$key]['prolist'] as $k=>$vv){
						$datalist[$key]['yanshou_tmpl'] = $this->getYanshouTmpl($vv['proid']);
					}
				}
			}
			//商家到用户的距离
			if($v['juli']> 1000){
				$datalist[$key]['juli'] = round($v['juli']/1000,1);
				$datalist[$key]['juli_unit'] = 'km';
			}else{
				$datalist[$key]['juli_unit'] = 'm';
			}
			//服务人员到用户的距离 骑行距离
//            $mapqq = new \app\common\MapQQ();
//            $bicycl = $mapqq->getDirectionDistance($v['longitude2'],$v['latitude2'],$worker['longitude'],$worker['latitude'],1);
//            $mapqq = new \app\common\MapQQ();
//            $bicycl = $mapqq->getDirectionDistance($v['longitude2'],$v['latitude2'],$worker['longitude'],$worker['latitude'],1);
//            if($bicycl && $bicycl['status']==1){
//                $juli2 = $bicycl['distance'];
//            }else{
//                $juli2 = getdistance($v['longitude2'],$v['latitude2'],$worker['longitude'],$worker['latitude'],1);
//            }
            $juli2 = $v['juli2'];
			$datalist[$key]['juli2'] = $juli2;
			if($juli2> 1000){
				$datalist[$key]['juli2'] = round($juli2/1000,1);
				$datalist[$key]['juli2_unit'] = 'km';
			}else{
				$datalist[$key]['juli2_unit'] = 'm';
			}
			$datalist[$key]['leftminute'] = ceil(($v['yujitime'] - time()) / 60);
			$datalist[$key]['ticheng'] = round($v['ticheng'],2);
			if($v['status']==2){
				$datalist[$key]['useminute'] = ceil(($v['daodiantime'] - $v['createtime']) / 60);
				$datalist[$key]['useminute2'] = ceil(($v['endtime'] - $v['starttime']) / 60); 
			}
			if(getcustom('yuyue_apply')){
				$order =  Db::name('yuyue_order')->where('id',$v['orderid'])->find();
				$datalist[$key]['addprice'] = $order['addmoney']?$order['addmoney']:0;
				$datalist[$key]['paycode'] = $order['addmoneyPayorderid']?$this->addMoneyPayCode('pagesM/pay/pay?id='.$order['addmoneyPayorderid']):'';
				$datalist[$key]['addprice'] = $order['addmoney']?$order['addmoney']:0;
				$datalist[$key]['addmoneystatus'] = $order['addmoneyStatus'];
				$datalist[$key]['addmoneyPayorderid'] = $order['addmoneyPayorderid']?$order['addmoneyPayorderid']:0;
			}
			if(getcustom('extend_yuyue_car')){
				$order =  Db::name('yuyue_order')->where('id',$v['orderid'])->field('id,protype')->find();
				$datalist[$key]['protype'] = 0;
				if($order && $order['protype']){
					$datalist[$key]['protype'] = 1;
				}
			}
            $datalist[$key]['order_status'] = 1;
            $datalist[$key]['showprice'] = false;
            if(getcustom('yuyue_peisonguser_changeprice')){
                $datalist[$key]['showprice'] = true;
                $order =  Db::name('yuyue_order')->where('id',$v['orderid'])->field('status,totalprice')->find();
                if($order){
                    $datalist[$key]['order_status'] = $order['status'];
                    $datalist[$key]['order_totalprice'] = $order['totalprice'];
                }
            }
		}
		$set = Db::name('yuyue_set')->where('aid',aid)->where('bid',$this->worker['bid'])->find();
		$showform = $set['formurl'] ? 1 : 0;
		$addmoney = false;
		if(getcustom('yuyue_apply')){
			 $addmoney = true;	
		}

		$rdata = [];
		$rdata['status'] = 1;
		$rdata['datalist'] = $datalist;
		$rdata['nowtime'] = time();
		$rdata['showform'] = $showform;
		$rdata['addmoney'] = $addmoney;
        if(getcustom('extend_yuyue_car')){
			$admin = Db::name('admin')->where('id',aid)->field('yuyuecar_status')->find();
			if($admin && $admin['yuyuecar_status'] == 1){
				$rdata['yuyuecar'] = true;
				$rdata['cancancel'] = true;
				$rdata['needstartpic']  = true;
				$rdata['needendpic']    = true;
			}
		}
		if(getcustom('yuyue_worker_upload_service_pics')){
			$rdata['showservicepics'] = $set['upload_service_pics_status'] == 1 ? true : false;
		}
        if(getcustom('yuyue_order_recording') ){
            if($set['order_recording'] == 1){
                $rdata['order_recording'] = true;
                $rdata['xunhuanTime'] = 540000;//1分钟 = 60000毫秒
            }
            //权限
            $admin_user = db('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            if($admin_user['auth_type'] != 1){
                $admin_auth = json_decode($admin_user['auth_data'],true);
                if(!in_array('YuyueOrderRecording,YuyueOrderRecording',$admin_auth)){
                    $rdata['order_recording'] = false;
                }
            }
        }

		return $this->json($rdata);
	}
	private function addMoneyPayCode($url)
	{
		$cacheKey = md5(platform .'yuyue_apply_add_money_pay_code' . $url);
		$cachedCode = cache($cacheKey);
		if (!empty($cachedCode)) {
			return $cachedCode;
		}
		switch (platform) {
			// 微信小程序和公众号
			case 'wx':
				$result = Wechat::getQRCode(aid, platform, $url);
				if ($result['status'] == 1) {
					$code = $result['url'];
				} else {
					$code = '';
				}
				break;
			// 支付宝小程序
			case 'alipay':
				$result = Alipay::getQRCode(aid, $url);
				if ($result['status'] == 1) {
					$code = $result['url'];
				} else {
					$code = '';
				}
				break;
			default:
				$code = createqrcode(m_url($url));
				break;
		}

		// 存储缓存
		cache($cacheKey, $code);

		return $code;
	}
	//订单详情
	public function orderdetail(){
		$worker = Db::name('yuyue_worker')->where('id',$this->worker['id'])->find();
		$psorder = Db::name('yuyue_worker_order')->where('id',input('param.id/d'))->find();
		if(!$psorder) 	return $this->json(['status'=>0,'msg'=>'配送单不存在']);
		//查看订单状态
		$order = Db::name('yuyue_order')->where('aid',aid)->where('id',$psorder['orderid'])->find();
        $paymoney = $order['totalprice'];
        if($order['balance_price']>0 && $order['balance_pay_status']==0){
            $paymoney = round($order['totalprice'] - $order['balance_price'],2);
        }
        $order['paymoney'] = $paymoney;
		if($order['status']==4) 	return $this->json(['status'=>0,'msg'=>'订单已取消']);
        $orderW = $psorder['orderinfo']?json_decode($psorder['orderinfo'],true):[];
		$orderinfo = array_merge($orderW,$order);
		$binfo = json_decode($psorder['binfo'],true);
		$prolist = json_decode($psorder['prolist'],true);
		
		if($psorder['juli']> 1000){
			$psorder['juli'] = round($psorder['juli']/1000,1);
			$psorder['juli_unit'] = 'km';
		}else{
			$psorder['juli_unit'] = 'm';
		}
		$juli2 = getdistance($psorder['longitude2'],$psorder['latitude2'],$worker['longitude'],$worker['latitude'],1);
		$psorder['juli2'] = $juli2;
		if($juli2> 1000){
			$psorder['juli2'] = round($juli2/1000,1);
			$psorder['juli2_unit'] = 'km';
		}else{
			$psorder['juli2_unit'] = 'm';
		}
		$psorder['leftminute'] = ceil(($psorder['yujitime'] - time()) / 60);
		$psorder['ticheng'] = round($psorder['ticheng'],2);
		if($psorder['status']==4){
			$psorder['useminute'] = ceil(($psorder['endtime'] - $psorder['createtime']) / 60);
			$psorder['useminute2'] = ceil(($psorder['endtime'] - $psorder['starttime']) / 60); 
		}
		$yuyue_sign = false;
		if(getcustom('yuyue_apply')){
			$yuyue_sign=true;
		}

		if(getcustom('extend_yuyue_car')){
			$psorder['protype'] = 0;
			if($order && $order['protype']){
				$psorder['protype'] = 1;
			}
		}
        $psorder['showprice'] = false;
        if(getcustom('yuyue_peisonguser_changeprice')){
            $psorder['showprice'] = true;
            $psorder['order_status'] = $order['status'];
            $psorder['order_totalprice'] = $order['totalprice'];
        }

		$psorder['isqd']=true;
		$isdelayed =false;
		if(getcustom('yuyue_delayed')){
			$category = Db::name('yuyue_worker_category')->where('id',$worker['cid'])->find();
			//查看可抢单时间
			if($category['delayedtime']>0){
				$qdtime = $psorder['createtime']+$category['delayedtime']*60;
				if($qdtime-time()>0){
					$psorder['isqd']=false;
					$psorder['delayedtime'] = $category['delayedtime'];
					$psorder['djs'] = '0分0秒';
				}
			}
			$isdelayed =true;
		}
		if(getcustom('yuyue_gobusiness')){
			if($orderinfo['fwtype'] == 3){
				$orderinfo['fwbinfo'] = ['name'=>'不存在'];
				$fwbusines = Db::name('business')->where('id',$orderinfo['fwbid'])->where('status',1)->where('aid',aid)->field('id,aid,name,logo,tel,linkman,linktel,province,city,district,address,latitude,longitude')->find();
				if($fwbusines){
					$fwbusines['address'] = $fwbusines['province'].$fwbusines['city'].$fwbusines['district'].$fwbusines['address'];
					$orderinfo['fwbinfo'] = $fwbusines;
				}
			}
		}
        if(getcustom('yuyue_form_upload_pics') && $orderinfo['formdata']){
            foreach ($orderinfo['formdata'] as $k => $v){
                if ($v[2] == 'upload_pics') {
                    $orderinfo['formdata'][$k][1] = $v[1] ? explode(',', $v[1]) : '';
                    break;
                }
            }
        }
        $worker_confirm = -1; //无需服务人员确认
        if(getcustom('yuyue_worker_confirm')){
            $worker_confirm = $psorder['worker_confirm'];
        }
        $psorder['worker_confirm'] = $worker_confirm;
        $psorder['show_service_pics'] = false;
        $psorder['resetname'] = false;
        if(getcustom('yuyue_worker_upload_service_pics')){
            $psorder['resetname'] = true;
            if($psorder['status'] == 3){
                $psorder['show_service_pics'] = true;
                $psorder['service_finish_pics'] = $psorder['service_finish_pics']?explode(',',$psorder['service_finish_pics']):[];
                $psorder['service_pics'] = $psorder['service_pics']?explode(',',$psorder['service_pics']):[];
                $psorder['service_before_pics'] = $psorder['service_before_pics']?explode(',',$psorder['service_before_pics']):[];
            }
        }
        if($orderinfo && $orderinfo['formdata']){

            $formdata = Db::name('yuyue_product')->where('aid',aid)->where('id',$orderinfo['proid'])->value('formdata');
            if($formdata){
                $formdata = json_decode($formdata,true);
                foreach ($formdata as $fk => $fd){
                    if(isset($fd['val6']) && $fd['val6'] != '' && isset($orderinfo['formdata'][$fk])){
                        $orderinfo['formdata'][$fk][] = $fd['val6']; //增加文本类型
                    }
                }
            }
        }
		$rdata = [];
		$rdata['psorder'] = $psorder;
		$rdata['binfo'] = $binfo;
		$rdata['worker'] = $worker;
		$rdata['orderinfo'] = $orderinfo;
		$rdata['prolist'] = $prolist;
		$rdata['yuyue_sign'] =$yuyue_sign;
		$rdata['isdelayed'] =$isdelayed;
		$rdata['nowtime'] = time();
		if(getcustom('extend_yuyue_car')){
			$admin = Db::name('admin')->where('id',aid)->field('yuyuecar_status')->find();
			if($admin && $admin['yuyuecar_status'] == 1){
				$rdata['yuyuecar'] = true;
				$rdata['cancancel']     = true;
				$rdata['needstartpic']  = true;
				$rdata['needendpic']    = true;
			}
		}
		if(getcustom('yuyue_before_starting')){
			$tmplids = [];
			if(platform == 'wx'){
				$wx_tmplset = Db::name('wx_tmplset')->where('aid',aid)->find();
				if($wx_tmplset['tmpl_yuyue_before_starting']){
					$tmplids[] = $wx_tmplset['tmpl_yuyue_before_starting'];
				}
			}
			$rdata['tmplids'] = $tmplids;
		}
		$text = ['上门服务'=>'上门服务','到店服务'=>'到店服务'];
		if(getcustom('yuyue_fuwutype_text')){
			$yyset = Db::name('yuyue_set')->where('aid',aid)->where('bid',$orderinfo['bid'])->find();
			if($yyset['fuwutype_text']) $text = json_decode($yyset['fuwutype_text'], true);
		}
        if(getcustom('yuyue_custom_yanshou')){
            if($prolist){
                foreach ($prolist as $k=>$v){
                    $rdata['yanshou_tmpl'] = $this->getYanshouTmpl($v['proid']);
                }
            }
        }
        if(getcustom('yuyue_order_recording')){
            $set = Db::name('yuyue_set')->where('aid',aid)->where('bid',$this->worker['bid'])->field('order_recording')->find();
            if($set['order_recording'] == 1){
                $rdata['order_recording'] = true;
                $rdata['xunhuanTime'] = 540000;//1分钟 = 60000毫秒
            }
            //权限
            $admin_user = db('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            if($admin_user['auth_type'] != 1){
                $admin_auth = json_decode($admin_user['auth_data'],true);
                if(!in_array('YuyueOrderRecording,YuyueOrderRecording',$admin_auth)){
                    $rdata['order_recording'] = false;
                }
            }
        }
		$rdata['text'] = $text;
		return $this->json($rdata);
	}
	//开启 关闭接单
	public function setpsst(){
		$st = input('param.st/d');
		Db::name('yuyue_worker')->where('id',$this->worker['id'])->update(['status'=>$st]);
		return $this->json(['status'=>1,'msg'=>'操作成功','url'=>true]);
	}

	//我的
	public function my(){
		$set = Db::name('yuyue_set')->where('aid',aid)->where('bid',$this->worker['bid'])->find();
		$worker = Db::name('yuyue_worker')->where('id',$this->worker['id'])->find();
		//查看状态
		if(getcustom('yuyue_apply')){
			if($worker['shstatus']!=1){
				echojson(['status'=>-4,'msg'=>'账号审核未通过','url'=>'/yuyue/yuyue/apply']);
			}
		}
		$member = Db::name('member')->where('id',$worker['mid'])->find();
		$worker['headimg'] = $member['headimg'];
		$worker['nickname'] = $member['nickname'];
		if(!$worker['totalmoney']) $worker['totalmoney'] = 0;
		$showform = $set['formurl'] ? 1 : 0;
		
		$searchmember = false;
		if(getcustom('yuyueworker_searchmember')){
			$searchmember = true;
		}
		$sets = false;
		if(getcustom('yuyue_apply')){
			$sets = true;
		}
		return $this->json(['status'=>1,'worker'=>$worker,'showform'=>$showform,'searchmember'=>$searchmember,'sets'=>$sets]);
	}
	//余额提现
	public function withdraw(){
		$field = 'withdrawmin,withdrawfee,withdraw_weixin,withdraw_aliaccount,withdraw_bankcard';
		if(getcustom('extend_jingling')){
			$field .= ',withdraw_jingling';
		}
		$set = db('yuyue_set')->where('aid',aid)->where('bid',$this->worker['bid'])->field($field)->find();
		if(request()->isPost()){
			$post = input('post.');
			//if($set['withdraw'] == 0){
			//	return ['status'=>0,'msg'=>'余额提现功能未开启'];
			//}
			$binfo = Db::name('yuyue_worker')->where('id',$this->worker['id'])->find();
			if($post['paytype']=='支付宝' && $binfo['aliaccount']==''){
				return $this->json(['status'=>0,'msg'=>'请先设置支付宝账号']);
			}
			if($post['paytype']=='银行卡' && ($binfo['bankname']==''||$binfo['bankcarduser']==''||$binfo['bankcardnum']=='')){
				return $this->json(['status'=>0,'msg'=>'请先设置完整银行卡信息']);
			}
            if(getcustom('extend_jingling')){
                if($post['paytype']=='京东灵工'){
                    if(!isset($set['withdraw_jingling']) || $set['withdraw_jingling'] != 1){
                        return $this->json(['status'=>0,'msg'=>'京东灵工提现功能未开启']);
                    }
                    $member = Db::name('member')->where('id',$this->worker['mid'])->find();
                    if(!empty($member['usercard'])){
                        $getchecksign = \app\custom\JinglingCustom::getchecksign(aid,$member['id']);
                        if($getchecksign && $getchecksign['status'] == 1){
                            Db::name('member_jingling_signlog')->where('mid',$member['id'])->where('usercard',$member['usercard'])->update(['status'=>$getchecksign['data']['status'],'updatetime'=>time()]);
                            if($getchecksign['data']['status'] == 0){
                                return $this->json(['status'=>-4,'msg'=>'需要签约才可提现：'.$getchecksign['data']['desc'],'url'=>'/pagesD/jingling/jinglingurl']);
                            }
                        }else{
                            return $this->json(['status'=>-4,'msg'=>'需要签约才可提现：'.$getchecksign['data']['desc'],'url'=>'/pagesD/jingling/jinglingurl']);
                        }
                    }else{
                        return $this->json(['status'=>-4,'msg'=>'请完善身份证信息','url'=>'/pagesExt/my/setrealname?frompage=/pagesD/jingling/jinglingurl']);
                    }
                }
            }

			$money = $post['money'];
			if($money<=0 || $money < $set['withdrawmin']){
				return $this->json(['status'=>0,'msg'=>'提现金额必须大于'.($set['withdrawmin']?$set['withdrawmin']:0)]);
			}
			if($money > $binfo['money']){
				return $this->json(['status'=>0,'msg'=>'可提现余额不足']);
			}
			
			$ordernum = date('ymdHis').aid.rand(1000,9999);
			$record = [];
			$record['aid'] = aid;
			$record['bid'] = $this->worker['bid'];
			$record['uid'] = $this->worker['id'];
			$record['createtime']= time();
			$record['money'] = $money*(1-$set['withdrawfee']*0.01);
			$record['txmoney'] = $money;
			if($post['paytype']=='微信钱包'){
				$record['weixin'] = $binfo['weixin'];
			}
			if($post['paytype']=='支付宝'){
				$record['aliaccount'] = $binfo['aliaccount'];
			}
			if($post['paytype']=='银行卡'){
				$record['bankname'] = $binfo['bankname'];
				$record['bankcarduser'] = $binfo['bankcarduser'];
				$record['bankcardnum'] = $binfo['bankcardnum'];
			}
			$record['ordernum'] = $ordernum;
			$record['paytype'] = $post['paytype'];
            $record['platform'] = platform;

            $res = \app\common\YuyueWorker::addmoney(aid,$binfo['bid'],$this->worker['id'],-$money,'余额提现');
            if(!$res || ($res && $res['status'] !=1)){
                \think\facade\Log::write('YuyueWorkerwithdrawfail_'.$this->worker['id'].'_'.$money);
                return $this->json(['status'=>0,'msg'=>'提现失败']);
            }
			$recordid = db('yuyue_worker_withdrawlog')->insertGetId($record);

			return $this->json(['status'=>1,'msg'=>'提交成功,请等待打款']);
		}
		$userinfo = db('yuyue_worker')->where(['id'=>$this->worker['id']])->field('id,money,weixin,aliaccount,bankname,bankcarduser,bankcardnum')->find();
		
		$rdata = [];
		$rdata['userinfo'] = $userinfo;
		$rdata['sysset'] = $set;
		return $this->json($rdata);
	}
	
	public function set(){
		$smsset = Db::name('admin_set_sms')->where('aid',aid)->find();
		if($smsset && $smsset['status'] == 1 && $smsset['tmpl_smscode'] && $smsset['tmpl_smscode_st']==1){
			$needsms = 1;
		}else{
			$needsms = 0;
		}
		if(request()->isPost()){
			$formdata = input('post.');
			if($needsms==1){
				if(md5($this->worker['tel'].'-'.$formdata['code']) != cache(input('param.session_id').'_smscode') || cache(input('param.session_id').'_smscodetimes') > 5){
					return $this->json(['status'=>0,'msg'=>'短信验证码错误']);
				}
			}
			cache(input('param.session_id').'_smscode',null);
			cache(input('param.session_id').'_smscodetimes',null);
			$info = [];
			$info['weixin'] = $formdata['weixin'];
			$info['aliaccount'] = $formdata['aliaccount'];
			$info['bankname'] = $formdata['bankname'];
			$info['bankcarduser'] = $formdata['bankcarduser'];
			$info['bankcardnum'] = $formdata['bankcardnum'];
			Db::name('yuyue_worker')->where('id',$this->worker['id'])->update($info);
			return $this->json(['status'=>1,'msg'=>'修改成功']);
		}
		$userinfo = Db::name('yuyue_worker')->where('id',$this->worker['id'])->field('id,realname,tel,weixin,aliaccount,bankname,bankcarduser,bankcardnum')->find();
		$rdata = [];
		$rdata['needsms'] = $needsms;
		$rdata['showcaptcha'] = (int)getSysset('ratelimit','showcaptcha');
		$rdata['userinfo'] = $userinfo;
		return $this->json($rdata);
	}
	//余额明细
	public function moneylog(){
		$st = input('param.st');
		$pagenum = input('post.pagenum');
		if(!$pagenum) $pagenum = 1;
		$pernum = 20;
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['uid','=',$this->worker['id']];
		if($st ==2){//提现记录
			$datalist = Db::name('yuyue_worker_withdrawlog')->field("id,money,txmoney,`status`,createtime,reason,wx_state")->where($where)->page($pagenum,$pernum)->order('id desc')->select()->toArray();
			if(!$datalist) $datalist = [];
		}else{ //余额明细
			$datalist = Db::name('yuyue_worker_moneylog')->field("id,money,`after`,createtime,remark")->where($where)->page($pagenum,$pernum)->order('id desc')->select()->toArray();
			if(!$datalist) $datalist = [];
		}
		return $this->json(['status'=>1,'data'=>$datalist]);
	}
	public function addmoney(){
		$woker_orderid = input('post.id');
		$price = input('post.price');
		if(!$price) return $this->json(['status'=>0,'msg'=>'请填写金额']);
		$wokerorder = Db::name('yuyue_worker_order')->where(['id'=>$woker_orderid])->find();
		if(!$wokerorder ) 	return $this->json(['status'=>0,'msg'=>'服务订单不存在']);
		$order = Db::name('yuyue_order')->where(['id'=>$wokerorder['orderid']])->find();
		if(!$order ) return $this->json(['status'=>0,'msg'=>'预约订单不存在']);
		$addmoneyPayorderid = input('post.addmoneyPayorderid');
		if($addmoneyPayorderid){
			//修改
			$payorder = Db::name('payorder')->where(['id'=>$addmoneyPayorderid])->find();
			if(!$payorder){
				return $this->json(['status'=>0,'msg'=>'支付订单不存在']);
			}
			Db::name('payorder')->where(['id'=>$addmoneyPayorderid])->update(['money'=>$price]);
			$balance_pay_orderid = $addmoneyPayorderid;
			$order = Db::name('yuyue_order')->where(['id'=>$wokerorder['orderid']])->update(['addmoney'=>$price]);
		}else{
			//创建支付订单
			$balancedata = [];
			$balancedata['aid'] = aid;
			$balancedata['bid'] = $order['bid'];
			$balancedata['mid'] = $order['mid'];
			$balancedata['orderid'] = $order['id'];
			$balancedata['ordernum'] = $order['ordernum'].'01';
			$balancedata['title'] = $order['title'].'补余款';
			$balancedata['money'] = $price;
			$balancedata['type'] = 'yuyue_addmoney';
			$balancedata['score'] = 0;
			$balancedata['createtime'] = time();
			$balancedata['status'] = 0;
			$balance_pay_orderid = Db::name('payorder')->insertGetId($balancedata);
			$data = [];
			$data['addmoney'] = $price;
			$data['addmoneyPaycode'] =  createqrcode(m_url('pagesM/pay/pay?id='.$balance_pay_orderid));
			$data['addmoneyPayorderid'] = $balance_pay_orderid;
			$order = Db::name('yuyue_order')->where(['id'=>$wokerorder['orderid']])->update($data);
		}
	    return $this->json(['status'=>0,'msg'=>'创建成功','payorderid'=>$balance_pay_orderid]);

	}
	//修改资料
	public function sets(){
		if(request()->isPost()){
			$formdata = input('post.info/a');
			$info = [];
			$info['aid'] = aid;
			$info['mid'] = mid;
			$info['bid'] = $formdata['bid'];
			$info['cid'] = $formdata['cid'];
			$info['realname'] = $formdata['realname'];
			$info['tel'] = $formdata['tel'];
			$info['age'] = $formdata['age'];
			$info['sex'] = $formdata['sex'];
			$info['tel'] = $formdata['tel'];
			$info['citys'] = $formdata['citys'];
			$info['latitude'] = $formdata['latitude'];
			$info['longitude'] = $formdata['longitude'];
			$info['fuwu_juli'] = $formdata['fuwu_juli'];
			$info['codepic'] = $formdata['codepic'];
			$info['otherpic'] = $formdata['otherpic'];
			$info['headimg'] = $formdata['headimg'];
			$info['un'] = $formdata['un'];
			$info['desc'] = $formdata['desc'];
			$info['status'] = 1;
			$info['shstatus'] = 1;
			$info['fwcids'] = implode(',',$formdata['fwcids']);
            if(getcustom('yuyue_apply')){
                $set = Db::name('yuyue_set')->field('service_select_max_num,city_mode,edit_reset_check')->where('aid',aid)->where('bid',($formdata['bid'] ?? 0))->find();
                //判断是否开启 编辑资料重新审核
                if($set['edit_reset_check'] == 1){
                    $info['shstatus'] = 0; //改成待审核
                    $info['status'] = 0; //接单状态改成关闭
                }
            }
			if($formdata['id']){
				Db::name('yuyue_worker')->where('aid',aid)->where('id',$formdata['id'])->update($info);
				//查看服务类目
                $msg = '修改成功';
                if(getcustom('yuyue_apply')){
                    if($set && $set['edit_reset_check'] == 1){
                        $msg = '提交成功,等待审核';
                    }
                }
				return $this->json(['status'=>1,'msg'=>$msg]);
			}else{
				return $this->json(['status'=>1,'msg'=>'资料不存在']);
			}
		}
		$info = Db::name('yuyue_worker')->where('id',$this->worker['id'])->find();
        if(input('param.bid')){
            $bid = input('param.bid/d');
        }elseif($info['bid']){
            $bid = $info['bid'];  //切换入驻商家
        }else{
            $bid = 0;
        }
		$clist = Db::name('yuyue_worker_category')->where('aid',aid)->where('status',1)->where('bid',$bid)->order('sort desc,id')->select()->toArray();
		//商家
		$blist1 = [['id'=>'0','name'=>'平台自营']];
		$blist = Db::name('business')->where('aid',aid)->where('status',1)->order('sort desc,id')->select()->toArray();
		$blist = array_merge($blist1,$blist);
		$fwcateArr = Db::name('yuyue_category')->Field('id,name')->where('aid',aid)->where('bid',$bid)->column('name','id');
		$busarr = Db::name('business')->Field('id,name')->where('aid',aid)->column('name','id');

		$fwclist =  Db::name('yuyue_category')->where('aid',aid)->where('status',1)->where('bid',$bid)->where('pid',0)->order('sort desc,id')->select()->toArray();
		foreach($fwclist as $k=>$v){
			$rs = Db::name('yuyue_category')->where('aid',aid)->where('pid',$v['id'])->where('status',1)->order('sort desc,id')->select()->toArray();
			if(!$rs) $rs = [];
			$fwclist[$k]['child'] = $rs;
		}
		$rdata = []; 
        $rdata['title'] = '修改资料';
		$rdata['clist'] = $clist;
		$rdata['blist'] = $blist;
		$rdata['fwcateArr'] = $fwcateArr;
		$rdata['info'] = $info ? $info : [];
		$rdata['fwcids'] = $info['fwcids'] ? explode(',',$info['fwcids']) : [];
		$rdata['busarr'] = $busarr ? $busarr : [];
		$rdata['fwclist'] = $fwclist ? $fwclist : [];
        if(getcustom('yuyue_apply')){
            $rdata['set'] = Db::name('yuyue_set')->field('service_select_max_num,city_mode')->where('aid',aid)->where('bid',$bid)->find();
        }
		return $this->json($rdata);
	}

    //服务人员修改预约订单价格
    public function changeprice(){
        if(getcustom('yuyue_peisonguser_changeprice')) {
            $id = input('param.id');
            $totalprice = input('param.totalprice');
            if ($totalprice < 0 || !is_numeric($totalprice)) {
                return $this->json(['status' => 0, 'msg' => '订单价格有误']);
            }
            $workerorder = Db::name('yuyue_worker_order')->where('aid', aid)->where('worker_id', $this->worker['id'])->where('id', $id)->find();
            if (empty($workerorder)) {
                return $this->json(['status' => 0, 'msg' => '数据有误']);
            }
            $totalprice = round($totalprice, 2);
            $newordernum = \app\common\Common::generateOrderNo(aid);
            Db::startTrans();
            $order = Db::name('yuyue_order')->where('aid', aid)->lock(true)->where('id', $workerorder['orderid'])->find();
            if (empty($order) || $order['status'] != 0) {
                Db::rollback();
                return $this->json(['status' => 0, 'msg' => '该订单不支持改价']);
            }
            if ($totalprice == $order['totalprice']) {
                Db::rollback();
                return $this->json(['status' => 0, 'msg' => '价格未修改']);
            }
            $update = [];
            if ($totalprice == 0) {
                $update['status'] = 1;
                $update['paytime'] = time();
                $update['paytype'] = '无须付款';
            }
            $orderUp = $update;
            $orderUp['totalprice'] = $totalprice;
            $update['money'] = $totalprice;
            $update['ordernum'] = $newordernum;
            $order['totalprice'] = $totalprice;
            if(getcustom('yuyue_level_givemoney')){
            	$ticheng = \app\model\YuyueWorkerOrder::tichenglevel([],$order);
            }else{
            	$ticheng = \app\model\YuyueWorkerOrder::ticheng([],$order);
            }
            
            $orderUp['paidan_money'] = $ticheng;
            $orderUp['ordernum'] = $newordernum;
            Db::name('yuyue_worker_order')->where('aid',aid)->where('id',$id)->update(['ticheng'=>$ticheng,'ordernum'=>$newordernum]);
            if(getcustom('yuyue_commission')){
                $product = Db::name('yuyue_product')->where('aid',aid)->where('id',$order['proid'])->find();
                $guige = Db::name('yuyue_guige')->where('aid',aid)->where('proid',$order['proid'])->where('id',$order['ggid'])->find();
                $ordermember = Db::name('member')->where('aid',aid)->where('id',$order['mid'])->find();
                \app\custom\Yuyue::yuyueCommission(aid,$ordermember,$product,$guige,$orderUp);
            }
            $res = Db::name('yuyue_order')->where('aid', aid)->where('id', $workerorder['orderid'])->update($orderUp);
            $res1 = Db::name('payorder')->where('aid', aid)->where('type', 'yuyue')->where('orderid', $workerorder['orderid'])->update($update);

            if ($res && $res1) {
                Db::commit();
                //修改佣金
                if(getcustom('yuyue_commission')){
                    $order = Db::name('yuyue_order')->where('aid', aid)->where('id', $workerorder['orderid'])->find();
                    Db::name('member_commission_record')->where('aid',aid)->where('status',0)->where('type','yuyue')->where('orderid',$order['id'])->delete();
                    $orderid = $order['id'];
                    if($order['parent1'] && ($order['parent1commission'] || $order['parent1score'])){
                        $data_c = ['aid'=>aid,'mid'=>$order['parent1'],'frommid'=>$order['mid'],'orderid'=>$orderid,'ogid'=>$product['id'],'type'=>'yuyue','commission'=>$order['parent1commission'],'score'=>$order['parent1score'],'remark'=>'下级购买服务奖励','createtime'=>time()];
                        $data_c['proid'] = $product['id'];
                        $data_c['level'] = 1;
                        $data_c['real_level'] = 1;
                        Db::name('member_commission_record')->insert($data_c);
                    }
                    if($order['parent2'] && ($order['parent2commission'] || $order['parent2score'])){
                        $data_c = ['aid'=>aid,'mid'=>$order['parent2'],'frommid'=>$order['mid'],'orderid'=>$orderid,'ogid'=>$product['id'],'type'=>'yuyue','commission'=>$order['parent2commission'],'score'=>$order['parent2score'],'remark'=>'下二级购买服务奖励','createtime'=>time()];
                        $data_c['proid'] = $product['id'];
                        $data_c['level'] = 2;
                        $data_c['real_level'] = 2;
                        Db::name('member_commission_record')->insert($data_c);
                    }
                }
                return $this->json(['status' => 1, 'msg' => '改价成功']);
            } else {
                Db::rollback();
                return $this->json(['status' => 0, 'msg' => '操作失败']);
            }
        }
    }

    //获取订单列表距离
    public function getListsdistance($datalist,$worker){
        $to = [];
        foreach($datalist as $key=>$v){
            if($v['longitude2'] && $v['latitude2']){
                $to[] = $v['latitude2'].','.$v['longitude2'];
            }
        }
        $to_str = implode(';',$to);
        if($this->sysset_custom['map_selection']){
            //高德
            $mapamap = new \app\custom\MapAmap(aid);
            $res = $mapamap->getDirectionDistanceMatrix($worker['longitude'],$worker['latitude'],$to_str,1);
        }else{
            //腾讯
            $mapqq = new \app\common\MapQQ(aid);
            $res = $mapqq->getDirectionDistanceMatrix($worker['longitude'],$worker['latitude'],$to_str,1);
        }

        $distance_arr = $res['distance_arr'];
        $distance_arr_new = [];
        foreach($to as $t_k=>$t_v){
            $distance_arr_new[$t_v] = $distance_arr[$t_k];
        }
        foreach($datalist as $key=>$v){
            $lat_lng = $v['latitude2'].','.$v['longitude2'];
            if(!empty($distance_arr_new[$lat_lng])){
                $juli2 = $distance_arr_new[$lat_lng];
            }else{
                $juli2 = getdistance($v['longitude2'],$v['latitude2'],$worker['longitude'],$worker['latitude'],1);
            }
            $datalist[$key]['juli2'] = $juli2;
        }
        return $datalist;
    }
    //服务人员确定订单
    public function confirmOrder(){
        if(getcustom('yuyue_worker_confirm')){
            $id = input('param.id/d');
            $st = input('param.st/d');
            $psorder = Db::name('yuyue_worker_order')->where('aid',aid)->where('worker_id',$this->worker['id'])->where('id',$id)->find();
            if(!$psorder) return $this->json(['status'=>0,'msg'=>'订单不存在']);

            if($st == 1){
                $res = Db::name('yuyue_worker_order')->where('aid',aid)->where('id',$id)->update(['status' => 1,'starttime' => time(),'worker_confirm'=> 1]);
                if($res){
                    return $this->json(['status'=>1,'msg'=>'订单已确认']);
                }
                return $this->json(['status'=>0,'msg'=>'订单接受失败']);
            }elseif($st == 2){
                //重置订单
                $res = Db::name('yuyue_worker_order')->where('aid',aid)->where('id',$id)->update(['worker_id' => 0,'status' => -1]);
                Db::name('yuyue_order')->where('id',$psorder['orderid'])->update(['worker_id'=>0,'worker_orderid'=>0]);
                if($res){
                    return $this->json(['status'=>1,'msg'=>'订单已重置']);
                }
                return $this->json(['status'=>0,'msg'=>'拒绝失败']);
            }else{
                return $this->json(['status'=>0,'msg'=>'参数错误']);
            }

        }
    }
    //服务人员上传图片
    public function workerUploadPics(){
        if(getcustom('yuyue_worker_upload_service_pics')){
            $params = input('post.');
            if(empty($params['id'])){
                return $this->json(['status'=>0,'msg'=>'参数异常']);
            }

            if(empty($params['service_before_pics']) && empty($params['service_pics']) && empty($params['service_finish_pics'])){
                return $this->json(['status'=>0,'msg'=>'请上传图片']);
            }

            $psorder = Db::name('yuyue_worker_order')->where('aid',aid)->where('id',$params['id'])->find();
            if(!$psorder) return $this->json(['status'=>0,'msg'=>'订单不存在']);

            $res = Db::name('yuyue_worker_order')
                ->where('aid',aid)
                ->where('id',$params['id'])
                ->update([
                    'service_before_pics' => implode(',',$params['service_before_pics']),
                    'service_pics' => implode(',',$params['service_pics']),
                    'service_finish_pics' => implode(',',$params['service_finish_pics'])
                ]);
            return $this->json(['status'=>1,'msg'=>'提交成功']);
        }
    }
    //获取服务人员上传图片
    public function getWrkerUploadPics(){
        if(getcustom('yuyue_worker_upload_service_pics')) {
            $id      = input('post.id/d');
            $psorder = Db::name('yuyue_worker_order')->where('aid', aid)->where('id', $id)->field('service_before_pics,service_pics,service_finish_pics,status')->find();
            if (!$psorder) return $this->json(['status' => 0, 'msg' => '订单不存在']);
            $data = [
                'service_before_pics' => $psorder['service_before_pics'] ? explode(',', $psorder['service_before_pics']) : [],
                'service_pics'        => $psorder['service_pics'] ? explode(',', $psorder['service_pics']) : [],
                'service_finish_pics' => $psorder['service_finish_pics'] ? explode(',', $psorder['service_finish_pics']) : [],
                'status'              => $psorder['status']
            ];
            return $this->json(['status' => 1, 'data' => $data]);
        }
    }
    //验收模板
    public function yanshoutmpl(){
        if(getcustom('yuyue_custom_yanshou')){
            $id = input('param.id/d', 0); //模板id
            $orderid = input('param.orderid/d', 0);
            $tmpl = Db::name('yuyue_yanshou_tmpl')->field('id,aid,bid,name,content')->where('aid', aid)->where('id', $id)->find();
            if(empty($tmpl)) return $this->json(['status' => 0, 'msg' => '模板不存在']);
            if($tmpl['content']){
                $tmpl['content'] = json_decode($tmpl['content'], true);
            }
            $order = Db::name('yuyue_order')->where('aid',aid)->where('id',$orderid)->find();
            $info = Db::name('yuyue_yanshou_record')->where('aid', aid)->where('orderid', $orderid)->find();
            //回显
            $editorFormdata = [];
            if($info){
                foreach ($tmpl['content'] as $key => $item) {
                    if($item['key'] == 'checkbox' || $item['key'] == 'upload_pics'){
                        $editorFormdata[$key] = [];
                        if (isset($info['form' . $key]) && $info['form' . $key]) {
                            $editorFormdata[$key] = explode(',', $info['form' . $key]);
                        }
                    }else{
                        $editorFormdata[$key] = $info['form' . $key] ?? '';
                    }
                }
            }
            if(getcustom('yuyue_machine_install')){
                $admin_user = Db::name('admin_user')->where('aid',aid)->where('bid',$tmpl['bid'])->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                if($admin_user['auth_type']!=1){
                	$auth_data = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                }
                $member = Db::name('member')->where('id',$order['mid'])->find();
                $memberTags = $member && !empty($member['tags']) ? explode(',',$member['tags']) : [];
                if($memberTags){
                	$memberTags = Db::name('member_tag')->where('aid',aid)->where('id','in',$memberTags)->column('id');
                	if(!$memberTags || empty($memberTags)) $memberTags = [];
                }
                foreach ($tmpl['content'] as $key => &$item) {
                    $item['show_form'] = 1;//显示表单
                    if(
                    	$admin_user['auth_type']==1 || 
                    	($admin_user['auth_type']!=1 && in_array('formShowTags,formShowTags',$auth_data))
                    ){
                        $show_tags = isset($item['show_tags']) && !empty($item['show_tags']) ? explode(',',$item['show_tags']) : [];
                        //不是所有人标签
                        if(!in_array('-1',$show_tags)){
	                        $intersect = array_intersect($memberTags, $show_tags);
	                        if(empty($intersect)) {
	                            $item['show_form'] = 0;//隐藏表单
	                        }
	                    }
                    }
                }
            }
            $rdata = ['status' => 1, 'data' => $editorFormdata, 'form' => $tmpl, 'info' => $info?:[]];
            return $this->json($rdata);
        }
    }
    //提交验收模板并完成订单
    public function yanshouSubmit(){
        if(getcustom('yuyue_custom_yanshou')) {
            $id       = input('post.id/d');
            $orderid  = input('post.orderid/d');
            $postdata = input('post.data/a');
            if (empty($postdata)) return $this->json(['status' => 0, 'msg' => '请填写内容']);

            $tmpl = Db::name('yuyue_yanshou_tmpl')->field('id,aid,bid,name,content')->where('aid', aid)->where('id', $id)->find();
            if (empty($tmpl)) return $this->json(['status' => 0, 'msg' => '模板不存在']);
            $order   = Db::name('yuyue_order')->where('aid', aid)->where('id',$orderid)->find();
            $psorder = Db::name('yuyue_worker_order')->where('aid', aid)->where('id', $order['worker_orderid'])->find();
            if (empty($order) || empty($psorder)) return $this->json(['status' => 0, 'msg' => '订单不存在']);
            if ($psorder['status'] != 2) return $this->json(['status' => 0, 'msg' => '订单状态不符合']);
            $set = Db::name('yuyue_set')->where('aid', aid)->where('bid',$order['bid'])->find();
            $formdata = json_decode($tmpl['content'], true);
            $data = [
                'aid'            => aid,
                'bid'            => $tmpl['bid'],
                'mid'            => mid,
                'tmplid'         => $tmpl['id'],
                'orderid'        => $orderid,
                'worker_orderid' => $psorder['id'],
                'name'           => $tmpl['name'],
                'content'        => $tmpl['content'],
                'status'         => 0, //待确认
                'createtime'     => time(),
            ];

            if(getcustom('yuyue_machine_install')){
                $admin_user = Db::name('admin_user')->where('aid',aid)->where('bid',$tmpl['bid'])->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                $auth_data = json_decode($admin_user['auth_data'],true);
                $member = Db::name('member')->where('id',$order['mid'])->find();
                $memberTags = !empty($member['tags']) ? explode(',',$member['tags']) : [];
                if($memberTags){
                	$memberTags = Db::name('member_tag')->where('aid',aid)->where('id','in',$memberTags)->column('id');
                	if(!$memberTags || empty($memberTags)) $memberTags = [];
                }
            }
            foreach ($formdata as $key => &$val) {
                $value = $postdata[$key];
                if (is_array($value)) {
                    $value = $value ? implode(',', $value) : '';
                }
                $data['form' . $key] = strval($value);

                $val['show_form'] = 1;//显示表单
                if(getcustom('yuyue_machine_install')){
                	if(
                    	$admin_user['auth_type']==1 || 
                    	($admin_user['auth_type']!=1 && in_array('formShowTags,formShowTags',$auth_data))
                    ){
	                    $show_tags = isset($val['show_tags']) && $val['show_tags'] ? explode(',',$val['show_tags']) : [];
	                    if(!in_array('-1',$show_tags)){
		                    $intersect = array_intersect($memberTags, $show_tags);
		                    if(empty($intersect)) {
		                    	$val['show_form'] = 0; 
		                        continue; //隐藏表单不验证必填项
		                    }
		                }
		            }
                }
                //必填项验证
                if ($val['val3'] == 1 && $data['form' . $key] == '') {
                    return $this->json(['status' => 0, 'msg' => $val['val1'] . ' 必填' . $data['form' . $key]]);
                }
            }
            unset($val);
            $data['content'] = json_encode($formdata,JSON_UNESCAPED_UNICODE);
            $tempId = Db::name('yuyue_yanshou_record')->insertGetId($data);
            if (!$tempId) {
                return $this->json(['status' => 0, 'msg' => '提交失败']);
            }
            //服务完成确认 1开启
            if($set['finish_confirm'] == 1){
                //修改验收状态
                Db::name('yuyue_order')->where('aid',aid)->where('id',$orderid)->update(['yanshou_status'=>1]); //提交待验收
            }else{
                if(getcustom('yuyue_machine_install')){
                    //没有尾款是否显示验收模板
                    if ($order['balance_price'] > 0 && $order['balance_pay_status'] != 1) {
                        //Db::name('yuyue_order')->where('aid',aid)->where('id',$orderid)->update(['yanshou_status'=>0]); //支付完尾款会自动通过
                    }else{
                        $formdataSet = Db::name('yuyue_product')->where('id',$order['proid'])->value('formdata');
                        $formdata = Db::name('freight_formdata')->where('aid',$order['aid'])->where('type','yuyue_order')->where('orderid',$orderid)->find();
                        if($formdataSet && $formdata){
                            $formdataSet = json_decode($formdataSet,true);
                            foreach ($formdataSet as $k => $v){
                                if($v['val5'] == 1){
                                    $machineField = $formdata['form'.$k];
                                    if($machineField){
                                        $machineFieldArr = explode('^_^',$machineField);
                                        $machineNumber = $machineFieldArr[1];
                                        Db::name('yuyue_machine')->where('aid',$order['aid'])->where('mid',$order['mid'])->where('number','in',$machineNumber)->update(['status'=>1,'orderid'=>$order['id'],'ordernum'=>$order['ordernum']]);
                                    }
                                }
                            }
                        }

                        //关闭服务完成确认 直接完成订单并发放佣金
                        Db::name('yuyue_worker')->where('id', $psorder['worker_id'])->inc('totalnum')->update();
                        Db::name('yuyue_order')->where('id', $order['id'])->update(['status' => 3, 'collect_time' => time(), 'isticheng' => 1]);
                        Db::name('yuyue_worker_order')->where('aid', aid)->where('orderid', $order['id'])->update(['status' => 3,'endtime'=>time()]);
                        $rs = \app\common\Order::collect($order, 'yuyue');
                        if ($rs['status'] == 0) return $this->json($rs);
                        \app\common\YuyueWorker::addmoney(aid, $psorder['bid'], $psorder['worker_id'], $psorder['ticheng'], '服务提成');
                    }
                }
            }
            return $this->json(['status' => 1, 'msg' => '提交成功']);
        }
    }
    //根据分类获取验收模板
    private function getYanshouTmpl($proid){
        if(getcustom('yuyue_custom_yanshou')){
            if(empty($proid)) return 0;
            $product = Db::name('yuyue_product')->where('aid', aid)->where('id', $proid)->find();
            $balanceStatus = 0;//没有尾款是否显示验收模板
            if(getcustom('yuyue_machine_install')){
                $balanceStatus = 1;
            }
            if($balanceStatus == 0){
                if($product['balance'] <= 0) return 0; //没有尾款不显示验收模板
            }
            $cidsStr = $product['cid'] ?? '';
            if(empty($cidsStr)) return 0;
            $set = Db::name('yuyue_set')->where('aid',aid)->where('bid',$this->worker['bid'])->find();
            if($set['finish_confirm'] == 1 && $set['confirm_type'] == 2) {
                //判断确认方式是否为商家确认，如果是则不返回模板
                return 0;
            }
            $cids = explode(',', $cidsStr);
            $categoryMap = Db::name('yuyue_category')->where('aid', aid)->where('id', 'in', $cids)->column('*', 'id');
            //保持原始顺序
            $categoryMap = array_replace(array_flip($cids), $categoryMap);
            //遍历分类向上查找模板
            foreach($cids as $currentId){
                while($currentId > 0){
                    $cat = $categoryMap[$currentId] ?? '';
                    if(!$cat){
                        $cat = Db::name('yuyue_category')->where('aid', aid)->where('id', $currentId)->find();
                        if($cat){
                            $categoryMap[$currentId] = $cat;
                        }
                    }
                    if(!$cat) break;
                    if(!empty($cat['yanshou_tmpl']) && $cat['yanshou_tmpl'] != 0){
                        return $cat['yanshou_tmpl'];
                    }
                    if($cat['pid'] == 0 || $cat['pid'] == $currentId){
                        break;
                    }
                    $currentId = $cat['pid'];
                }
            }
            return 0;
        }
    }

    public function addRecording()
    {
        if(getcustom('yuyue_order_recording')){
            $id       = input('post.id',0);
            $recording_url  = input('post.recording_url');
            $recording_status_msg = input('post.recording_status_msg');
            $recording_end_time = input('post.recording_end_time');
            $recording_start_time = input('post.recording_start_time');
            $segment_index = input('post.segment_index');

            $worker_order = Db::name('yuyue_worker_order')->where('aid', aid)->where('id', $id)->find();
            if(!$worker_order){
                return $this->json(['status' => 0, 'msg' => '暂无订单信息']);
            }

            $update = [];
            if($recording_url){
                $update['recording_url'] = $recording_url;
            }

            $update['recording_status_msg'] = $recording_status_msg ?? '';

            Db::name('yuyue_order')->where('aid', aid)->where('id', $worker_order['orderid'])->update($update);

            if($recording_url){
                //存记录表
                $log_update = $log_where = [];
                $log_update['aid'] = $log_where['aid'] = aid;
                $log_update['bid'] = $log_where['bid'] = $worker_order['bid'];
                $log_update['worker_id'] = $log_where['worker_id'] = $worker_order['worker_id'];
                $log_update['orderid'] = $log_where['id'] = $worker_order['orderid'];
                $log_update['platform'] = platform;
                $log_update['createtime'] = time();
                $log_update['recording_url'] = $recording_url;

                if($recording_status_msg){
                    $log_update['recording_status_msg'] = $recording_status_msg;
                }
                if($recording_start_time){
                    $log_update['recording_start_time'] = strtotime($recording_start_time);
                }
                if($recording_end_time){
                    $log_update['recording_end_time'] = $log_where['recording_end_time'] = strtotime($recording_end_time);
                }
                if($segment_index){
                    $log_update['segment_index'] = $segment_index ?? 0;
                }

                if(!Db::name('yuyue_order_recording_log')->where($log_where)->find()){
                    Db::name('yuyue_order_recording_log')->insert($log_update);
                }
            }

            return $this->json(['status' => 1, 'msg' => '保存成功']);
        }
    }

    //判断是否存在合意权限
    private function checkHeyi($orderid,$order=[]){
        if(getcustom('yuyue_machine_install')){
            //根据下单人判断会员标签 判断是否存在合意权限
            if(empty($order)){
                $order = Db::name('yuyue_order')->where('aid',aid)->where('id',$orderid)->find();
            }
            $tags = Db::name('member')->where('aid',aid)->where('id',$order['mid'])->value('tags');
            $tag = Db::name('member_tag')->where('aid',aid)->where('id','in',$tags)->where('hy_auth_status',1)->find();
            if($tag) return true;
            return false;
        }
    }

}