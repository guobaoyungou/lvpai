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
// | 整点秒杀-商品管理
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class SeckillProduct extends Common
{
	//商品列表
    public function index(){
        $sysset = Db::name('seckill_sysset')->where('aid',aid)->find();
        $systimeset = explode(',',$sysset['timeset']);

		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'sort desc,id desc';
			}
			$where = array();
			$where[] = ['aid','=',aid];
			if(bid==0){
				if(input('param.bid')){
					$where[] = ['bid','=',input('param.bid')];
				}elseif(input('param.showtype')==2){
					$where[] = ['bid','<>',0];
                }elseif(input('param.showtype')=='all'){
                    $where[] = ['bid','>=',0];
				}else{
					$where[] = ['bid','=',0];
				}
                if(getcustom('user_area_agent') && $this->user['isadmin']==3){
                    $areaBids = \app\common\Business::getUserAgentBids(aid,$this->user);
                    $where[] = ['bid','in',$areaBids];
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
		                if($limitbids) $where[] = ['bid','in',$limitbids];
                	}
	            }
			}else{
				$where[] = ['bid','=',bid];
			}
			if(input('param.name')) $where[] = ['name','like','%'.$_GET['name'].'%'];
			if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];
			if(input('param.seckill_date')) $where[] = ['seckill_date','=',input('param.seckill_date')];
			if(input('param.seckill_time')) $where[] = ['seckill_time','=',input('param.seckill_time')];

			$count = 0 + Db::name('seckill_product')->where($where)->count();
			$data = Db::name('seckill_product')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			//张传军260901 预定人数统计（有效预定：待领取/已领取）
			$reserveNumMap = [];
			if(getcustom('seckill_custom_time') && $data){
				$proids = array_column($data, 'id');
				$rlist = Db::name('seckill_reserve')->where('aid',aid)->where('proid','in',$proids)->where('status','in','0,1')->field('proid')->select()->toArray();
				foreach($rlist as $rv){
					$reserveNumMap[$rv['proid']] = isset($reserveNumMap[$rv['proid']]) ? $reserveNumMap[$rv['proid']] + 1 : 1;
				}
			}
			foreach($data as $k=>$v){
				$data[$k]['starttime'] = strtotime($v['seckill_date']) + $v['seckill_time']*3600;
                if(getcustom('seckill_custom_time')){
                    if($v['time_type']==1){
                        $data[$k]['starttime'] = $v['starttime'];
                    }
                }
				//下一场
				$thisindex = array_search($v['seckill_time'],$systimeset);
				if($thisindex+1 == count($systimeset)){
					$nextstarttime = strtotime($v['seckill_date'])+86400 + $systimeset[0] * 3600;
				}else{
					$nextstarttime = strtotime($v['seckill_date']) + $systimeset[$thisindex+1] * 3600;
				}
				$data[$k]['nextstarttime'] = $nextstarttime;
				if($v['stock']+$v['sales'] == 0){
					$data[$k]['salepercent'] = 0;
				}else{
					$data[$k]['salepercent'] = intval($v['sales']/($v['stock']+$v['sales']) * 10000)/100;
				}
				if($v['bid'] > 0){
					$data[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('name');
				}else{
					$data[$k]['bname'] = '平台自营';
				}
				if(getcustom('price_dollar')){
					$sysset = getShopSet(aid,'aid,usdrate');
					if($sysset['usdrate']>0){
						$data[$k]['usd_price'] = round($v['sell_price']/$sysset['usdrate'],2);
					}
				}
                $seckill_time_length = 0;
                if(getcustom('yx_seckill_time_length')){
                    if($v['seckill_time_length'] > 0 && $v['seckill_time_length'] < 60){
                        $seckill_time_length = $v['seckill_time_length'] * 60 ;
                    }
                }
                $data[$k]['seckill_time_length'] = $seckill_time_length;
				$data[$k]['reserve_num'] = isset($reserveNumMap[$v['id']]) ? $reserveNumMap[$v['id']] : 0;
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}

		View::assign('sysset',$sysset);
		View::assign('systimeset',$systimeset);
		return View::fetch();
    }
	//编辑商品
	public function edit(){
		if(input('param.id')){
			$info = Db::name('seckill_product')->where('aid',aid)->where('id',input('param.id/d'))->find();
			if(!$info) showmsg('商品不存在');
			if(bid != 0 && $info['bid']!=bid) showmsg('无权限操作');
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $info['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($info['bid'],$limitbids)) showmsg('无可操作的商品');
		            }
				}
            }
		}

		if(getcustom('price_dollar')){
			$sysset = getShopSet(aid,'aid,usdrate');
			$usdrate = $sysset['usdrate'];
			View::assign('usdrate',$usdrate);
		}
		//多规格
		$newgglist = array();
		if($info){
			$gglist = Db::name('seckill_guige')->where('aid',aid)->where('proid',$info['id'])->select()->toArray();
			foreach($gglist as $k=>$v){
			    $v['givescore'] = dd_money_format($v['givescore'],$this->score_weishu);
				$v['lvprice_data'] = json_decode($v['lvprice_data']);
				if(getcustom('price_dollar') && $usdrate>0){
					$v['usd_price'] = round($v['sell_price']/$usdrate,2);
				}
				if($v['ks']!==null){
					$newgglist[$v['ks']] = $v;
				}else{
					Db::name('seckill_guige')->where('aid',aid)->where('id',$v['id'])->update(['ks'=>$k]);
					$newgglist[$k] = $v;
				}

			}
            $info['give_score'] = dd_money_format($info['givescore'],$this->score_weishu);
		}

		$info['gettj'] = explode(',',$info['gettj']);
		//张传军260901 自定义起止时间编辑回显
        $yudingCouponList = [];
		if(getcustom('seckill_custom_time') ){
			$info['custom_starttime'] = ($info['id'] && $info['starttime']) ? date('Y-m-d H:i:s',$info['starttime']) : date('Y-m-d H:i:s');
			$info['custom_endtime'] = ($info['id'] && $info['custom_endtime']) ? date('Y-m-d H:i:s',$info['custom_endtime']) : date('Y-m-d H:i:s');
            if($info && !empty($info['yuding_give_coupon'])){
                $yuding_cids = array_values(array_unique(array_filter(array_map('intval', explode(',', $info['yuding_give_coupon'])))));
                if($yuding_cids){
                    $yudingCouponList = Db::name('coupon')->where('aid',aid)->where('id','in',$yuding_cids)->field('id,name,money,discount,minprice,type')->select()->toArray();
                }
            }
		}
        if(!getcustom('seckill_custom_time')){
            $info['time_type'] = 0;
        }
		View::assign('yudingCouponList',$yudingCouponList);
        $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
        $aglevellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
		$levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
		
		$sysset = Db::name('seckill_sysset')->where('aid',aid)->find();
		$systimeset = explode(',',$sysset['timeset']);

        $freightList = Db::name('freight')->where('aid',aid)->where('status',1)->order('sort desc,id')->select()->toArray();
        $freightdata = array();
		if($info && $info['freightdata']){
			$freightdata = Db::name('freight')->where('aid',aid)->where('id','in',$info['freightdata'])->order('sort desc,id')->select()->toArray();
		}
		$bset = getBusinessSysset(aid);
		View::assign('bset',$bset);

		View::assign('freightdata',$freightdata);

		View::assign('sysset',$sysset);
		View::assign('systimeset',$systimeset);

		View::assign('aglevellist',$aglevellist);
		View::assign('levellist',$levellist);
		View::assign('info',$info);
		View::assign('newgglist',$newgglist);
		View::assign('freightList',$freightList);
		View::assign('freightdata',$freightdata);
		return View::fetch();
	}
	//保存商品
	public function save(){
		if(input('post.id')){
			$product = Db::name('seckill_product')->where('aid',aid)->where('id',input('post.id/d'))->find();
			if(!$product) showmsg('商品不存在');
			if(bid != 0 && $product['bid']!=bid) showmsg('无权限操作');
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
		            }
				}
            }
		}
		$info = input('post.info/a');
		$info['detail'] = \app\common\Common::geteditorcontent($info['detail']);
		$data = array();
		//张传军260901 秒杀时间类型：0整点场次 1自定义起止时间
        $time_type = 0;
        if(getcustom('seckill_custom_time') ){
            $time_type = intval($info['time_type']);
            $data['time_type'] = $time_type;
        }
		if($time_type == 1){
			$custom_starttime = isset($info['custom_starttime']) ? $info['custom_starttime'] : '';
			$custom_endtime = isset($info['custom_endtime']) ? $info['custom_endtime'] : '';
			if($custom_starttime === '' || $custom_endtime === ''){
				return json(['status'=>0,'msg'=>'请选择秒杀开始/结束时间']);
			}
			$custom_start = strtotime($custom_starttime);
			$custom_end = strtotime($custom_endtime);
			if($custom_start === false || $custom_end === false || $custom_end <= $custom_start){
				return json(['status'=>0,'msg'=>'秒杀结束时间需晚于开始时间']);
			}
			$data['starttime'] = $custom_start;
			$data['custom_endtime'] = $custom_end;
			$data['seckill_date'] = date('Y-m-d', $custom_start);
            //为了兼容activity/seckill/index页面按整点展示产品
            $data['seckill_time'] = date('H',strtotime($info['custom_starttime']));
		}else{
			if($info['seckill_time'] == ''){
				return json(['status'=>0,'msg'=>'请选择秒杀时间']);
			}
			//新增页没有 info[seckill_date] 字段（只有编辑页有），为空时兜底当天，避免 strtotime('') 导致 starttime 变成 场次小时*3600
			$seckill_date = $info['seckill_date'] ? $info['seckill_date'] : date('Y-m-d');
			$data['seckill_date'] = $seckill_date;
			$data['seckill_time'] = $info['seckill_time'];
			$data['starttime'] = strtotime($seckill_date)+$info['seckill_time']*3600;
		}
		if(isset($info['iscoupon'])){
			$data['iscoupon'] = intval($info['iscoupon']);
		}
		//张传军260901 预定赠送优惠券：逗号ids（空=不参与预定）
		$yuding_coupon = '';
        if(getcustom('seckill_custom_time')){
            $data['show_reserve'] = (isset($info['show_reserve']) && intval($info['show_reserve']) == 1) ? 1 : 0;
            if(!empty($info['yuding_give_coupon'])){
                $yuding_cids = array_values(array_unique(array_filter(array_map('intval', explode(',', $info['yuding_give_coupon'])))));
                $yuding_coupon = $yuding_cids ? implode(',', $yuding_cids) : '';
            }
            $data['yuding_give_coupon'] = $yuding_coupon;
        }
		$data['name'] = $info['name'];
		$data['pic'] = $info['pic'];
		$data['pics'] = $info['pics'];
		//$data['fuwupoint'] = $info['fuwupoint'];
		//$data['sellpoint'] = $info['sellpoint'];
		//$data['procode'] = $info['procode'];
        $data['freightcontent'] = $info['freightcontent'];
		$data['freighttype'] = $info['freighttype'];
		$data['freightdata'] = $info['freightdata'];
        $data['contact_require'] = intval($info['contact_require']);
		$data['commissionset'] = $info['commissionset'];
		$data['commissiondata1'] = jsonEncode(input('post.commissiondata1/a'));
		$data['commissiondata2'] = jsonEncode(input('post.commissiondata2/a'));
		$data['commissiondata3'] = jsonEncode(input('post.commissiondata3/a'));
		$data['video'] = $info['video'];
		$data['video_duration'] = $info['video_duration'];
		$data['perlimit'] = $info['perlimit'];
		$data['scoredkmaxset'] = $info['scoredkmaxset'];
		$data['scoredkmaxval'] = $info['scoredkmaxval'];
		if(isset($info['detail_text'])){
			$data['detail_text'] = $info['detail_text'];
		}
		if(isset($info['detail_pics'])){
			$data['detail_pics'] = $info['detail_pics'];
		}
		
		if($info['oldsales'] != $info['sales']){
			$data['sales'] = $info['sales'];
		}
		$data['sort'] = $info['sort'];
		$data['status'] = $info['status'];
		$data['detail'] = $info['detail'];
		if(!$product) $data['createtime'] = time();
		$data['lvprice'] = $info['lvprice'];
		$data['gettj'] = implode(',',$info['gettj']);
		$data['gettjtip'] = $info['gettjtip'];
		$data['gettjurl'] = $info['gettjurl'];
		if($info['lvprice']==1){
            $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
            $default_cid = $default_cid ? $default_cid : 0;
            $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
			$defaultlvid = $levellist[0]['id'];
			$sellprice_field = 'sell_price_'.$defaultlvid;
		}else{
			$sellprice_field = 'sell_price';
		}
		$sell_price = 0;$market_price = 0;$cost_price = 0;$weight = 0;$givescore=0;$lvprice_data = [];
		foreach(input('post.option/a') as $ks=>$v){
			if($sell_price==0 || $v[$sellprice_field] < $sell_price){
				$sell_price = $v[$sellprice_field];
				$market_price = $v['market_price'];
				$cost_price = $v['cost_price'];
				$givescore = $v['givescore'];
				$weight = $v['weight'];
				if($info['lvprice']==1){
					$lvprice_data = [];
					foreach($levellist as $lv){
						$lvprice_data[$lv['id']] = $v['sell_price_'.$lv['id']];
					}
				}
			}
		}
		if($info['lvprice']==1){
			$data['lvprice_data'] = json_encode($lvprice_data);
		}
		
		$data['market_price'] = $market_price;
		$data['cost_price'] = $cost_price;
		$data['sell_price'] = $sell_price;
		$data['givescore'] = $givescore;
		$data['weight'] = $weight;
		$data['stock'] = 0;
		foreach(input('post.option/a') as $v){
			$data['stock'] += $v['stock'];
		}
		//多规格 规格项
		$data['guigedata'] = input('post.specs');
		if(bid !=0 ){
			$bset = getBusinessSysset(aid);
			if($bset['product_check'] == 1){
				$data['ischecked'] = 0;
			}
        } else {
            $data['feepercent'] = $info['feepercent'] == '' || $info['feepercent'] < 0 ? null : $info['feepercent'];//商品独立抽成费率
        }
		
		if(bid != 0){
			$bset = getBusinessSysset(aid);
			if($bset['commission_canset']==0){
				$data['commissionset'] = '-1';
			}
		}
		if(getcustom('yx_cashback_seckill')){
		    $data['join_cashback_status']     = $info['join_cashback_status'];
        }
        if(getcustom('yx_seckill_time_length')){
            $data['seckill_time_length']     = $info['seckill_time_length'];
        }
		if($product){
			Db::name('seckill_product')->where('aid',aid)->where('id',$product['id'])->update($data);
			$proid = $product['id'];
			\app\common\System::plog('商城商品编辑'.$proid);
			$proids = [];
			$proids[] = $proid;
		}else{
			$data['aid'] = aid;
			$data['bid'] = bid;
            $datelist = [];
			if($info['seckill_sjd']){
			    //计算天数
                $date_arr = explode(' ~ ',$info['seckill_sjd']);
                $dt_start = strtotime($date_arr[0]);
                $dt_end   = strtotime($date_arr[1]);
                while ($dt_start <= $dt_end) {
                    array_push($datelist, date('Y-m-d', $dt_start));
                    $dt_start = strtotime('+1 day', $dt_start);
                }
            }else{
                $datelist[] = date('Y-m-d', $data['starttime']);
            }
			$proids = [];
			foreach($datelist as $k=>$val){
			    $data['seckill_date'] = $val;
                //每条都按自身日期重算，之前只重算 k>0 会让区间第一天的 starttime 保留错误值
                $data['starttime'] = strtotime($val)+$info['seckill_time']*3600;
                $proid = Db::name('seckill_product')->insertGetId($data);
                $proids[] = $proid;
                \app\common\System::plog('商城商品编辑'.$proid);
            }
		}
        //更新商户虚拟销量
        if($product){
            $bid = $product['bid'];
        }else{
            $bid = $info['bid']?:bid;
        }
        $sales = $info['sales']-$info['oldsales'];
        if($sales!=0){
            \app\model\Payorder::addSales(0,'sales',aid,$bid,$sales);
        }
		//多规格
        foreach($proids as $proid){
            $newggids = array();
            foreach(input('post.option/a') as $ks=>$v){
                $ggdata = array();
                $ggdata['proid'] = $proid;
                $ggdata['ks'] = $ks;
                $ggdata['name'] = $v['name'];
                $ggdata['pic'] = $v['pic'] ? $v['pic'] : '';
                $ggdata['market_price'] = $v['market_price']>0 ? $v['market_price']:0;
                $ggdata['cost_price'] = $v['cost_price']>0 ? $v['cost_price']:0;
                $ggdata['sell_price'] = $v['sell_price']>0 ? $v['sell_price']:0;
                $ggdata['weight'] = $v['weight']>0 ? $v['weight']:0;
                $ggdata['procode'] = $v['procode'];
                $ggdata['givescore'] = $v['givescore'];
                $ggdata['stock'] = $v['stock']>0 ? $v['stock']:0;
                $lvprice_data = [];
                if($info['lvprice']==1){
                    $ggdata['sell_price'] = $v['sell_price_'.$levellist[0]['id']]>0 ? $v['sell_price_'.$levellist[0]['id']]:0;
                    foreach($levellist as $lv){
                        $sell_price = $v['sell_price_'.$lv['id']]>0 ? $v['sell_price_'.$lv['id']]:0;
                        $lvprice_data[$lv['id']] = $sell_price;
                    }
                    $ggdata['lvprice_data'] = json_encode($lvprice_data);
                }
    
                $guige = Db::name('seckill_guige')->where('aid',aid)->where('proid',$proid)->where('ks',$ks)->find();
                if($guige){
                    Db::name('seckill_guige')->where('aid',aid)->where('id',$guige['id'])->update($ggdata);
                    $ggid = $guige['id'];
                }else{
                    $ggdata['aid'] = aid;
                    $ggid = Db::name('seckill_guige')->insertGetId($ggdata);
                }
                $newggids[] = $ggid;
            }
            Db::name('seckill_guige')->where('aid',aid)->where('proid',$proid)->where('id','not in',$newggids)->delete();
        }
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	//改状态
	public function setst(){
		$st = input('post.st/d');
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$prolist = Db::name('seckill_product')->where($where)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'无可操作的秒杀商品']);
		if(getcustom('admin_user_business_range')){
			$newids = $limitbids = [];
        }
		foreach($prolist as $product){
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					if(!$limitbids){
						//管理商户范围
			            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
					}
		            if($limitbids && !in_array($product['bid'],$limitbids)) continue;
				}
				$newids = $product['id'];
            }
			Db::name('seckill_product')->where('id',$product['id'])->update(['status'=>$st]);
        }
        if(getcustom('admin_user_business_range')){
			$ids = $newids;
			if(!$ids) return json(['status'=>0,'msg'=>'无可操作的秒杀商品']);
        }

		\app\common\System::plog('秒杀商品改状态'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//审核
	public function setcheckst(){
		$st = input('post.st/d');
		$id = input('post.id/d');
		$reason = input('post.reason');
		$product = Db::name('seckill_product')->where('id',$id)->where('aid',aid)->find();
		if(!$product) return json(['status'=>0,'msg'=>'无可操作的商品']);
		if(getcustom('admin_user_business_range')){
			if(bid == 0 && $product['bid']!= 0){
				//管理商户范围
		        $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	            if($limitbids && !in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
			}
        }
		Db::name('seckill_product')->where('aid',aid)->where('id',$id)->update(['ischecked'=>$st,'check_reason'=>$reason]);
        \app\common\System::plog('秒杀商品审核'. ($st == 1 ? '通过' : '驳回').'，ID：'.$id); 
        return json(['status'=>1,'msg'=>'操作成功']);
	}
	
	//删除
	public function del(){
		$ids = input('post.ids/a');
		if(!$ids) $ids = array(input('post.id/d'));
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$prolist = Db::name('seckill_product')->where($where)->select();
		if(getcustom('admin_user_business_range')){
			$newids = $limitbids = [];
        }
		foreach($prolist as $pro){
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $pro['bid']!= 0){
					if(!$limitbids){
						//管理商户范围
			            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
					}
		            if($limitbids && !in_array($pro['bid'],$limitbids)) continue;
				}
				$newids = $pro['id'];
            }
			Db::name('seckill_product')->where('id',$pro['id'])->delete();
			Db::name('seckill_guige')->where('proid',$pro['id'])->delete();
		}
		if(getcustom('admin_user_business_range')){
			$ids = $newids;
			if(!$ids) return json(['status'=>0,'msg'=>'无可操作的秒杀商品']);
        }
		\app\common\System::plog('秒杀商品删除'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//复制商品
	public function procopy(){
		$where = [];
		$where[] = ['aid','=',aid];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$where[] = ['id','=',input('post.id/d')];
		$product = Db::name('seckill_product')->where($where)->find();
		if(!$product) return json(['status'=>0,'msg'=>'商品不存在,请重新选择']);
		$gglist = Db::name('seckill_guige')->where($where)->select()->toArray();
		$data = $product;
		$data['name'] = '复制-'.$data['name'];
		unset($data['id']);
		$data['status'] = 0;
		$newproid = Db::name('seckill_product')->insertGetId($data);
		foreach($gglist as $gg){
			$ggdata = $gg;
			$ggdata['proid'] = $newproid;
			unset($ggdata['id']);
			Db::name('seckill_guige')->insert($ggdata);
		}
		\app\common\System::plog('商城商品复制'.$newproid);
		return json(['status'=>1,'msg'=>'复制成功','proid'=>$newproid]);
	}
	//选择商品
	public function chooseproduct(){
		$sysset = Db::name('seckill_sysset')->where('aid',aid)->find();
        $systimeset = explode(',',$sysset['timeset']);

		View::assign('sysset',$sysset);
		View::assign('systimeset',$systimeset);
		return View::fetch();
	}
	//获取商品信息
	public function getproduct(){
		$proid = input('post.proid/d');
		$product = Db::name('seckill_product')->where('aid',aid)->where('id',$proid)->find();
		if(getcustom('admin_user_business_range')){
			if(bid == 0 && $product['bid']!= 0){
				//管理商户范围
		        $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	            if($limitbids && !in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
			}
        }
		//多规格
		$newgglist = array();
		$gglist = Db::name('seckill_guige')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
		foreach($gglist as $k=>$v){
			$newgglist[$v['ks']] = $v;
		}
		$guigedata = json_decode($product['guigedata']);
		return json(['product'=>$product,'gglist'=>$newgglist,'guigedata'=>$guigedata]);
	}

	//秒杀商品浏览数据（张传军260901，依赖 seckill_custom_time）
	public function viewlog(){
        if(getcustom('seckill_custom_time')){
            if(request()->isAjax()){
                $page = input('param.page/d', 1);
                $limit = input('param.limit/d', 10);
                $where = [['v.aid','=',aid]];
                if(input('param.proid')){
                    $where[] = ['v.proid','=',input('param.proid/d')];
                }
                if(input('param.mid')){
                    $where[] = ['v.mid','=',input('param.mid/d')];
                }
                if(input('param.ctime')){
                    $ctime = explode(' ~ ', input('param.ctime'));
                    $where[] = ['v.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['v.createtime','<',strtotime($ctime[1]) + 86400];
                }
                //商户范围：商户后台仅自己；平台受管理商户范围限制
                if(bid > 0){
                    $where[] = ['v.bid','=',bid];
                }elseif(getcustom('admin_user_business_range')){
                    $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                    if($limitbids) $where[] = ['v.bid','in',$limitbids];
                }
                $count = Db::name('seckill_view_history')->alias('v')->where($where)->count();
                $data = Db::name('seckill_view_history')->alias('v')
                    ->leftJoin('member m','m.id=v.mid and m.aid=v.aid')
                    ->leftJoin('seckill_product sp','sp.id=v.proid and sp.aid=v.aid')
                    ->where($where)
                    ->field('v.id,v.proid,v.bid,v.mid,v.duration,v.createtime,m.nickname,m.headimg,sp.name as product_name')
                    ->page($page,$limit)->order('v.id desc')->select()->toArray();
                foreach($data as $k=>$v){
                    $data[$k]['showtime'] = $v['createtime'] ? date('Y-m-d H:i:s',$v['createtime']) : '';
                    $data[$k]['viewdate'] = $v['createtime'] ? date('Y-m-d',$v['createtime']) : '';
                    if($v['mid'] == 0){
                        $data[$k]['nickname'] = '游客';
                        $data[$k]['headimg'] = '';
                    }
                    if(!$v['product_name']){
                        $data[$k]['product_name'] = '商品已删除';
                    }
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            View::assign('proid', input('param.proid/d'));
            View::assign('proname', Db::name('seckill_product')->where('aid',aid)->where('id',input('param.proid/d'))->value('name'));
            return View::fetch();
        }
	}

	//预定人员列表（张传军260901，对应 ddwx_seckill_reserve）
	public function reservelog(){
        if(getcustom('seckill_custom_time')){
            if(request()->isAjax()){
                $page = input('param.page/d', 1);
                $limit = input('param.limit/d', 10);
                $where = [['r.aid','=',aid]];
                if(input('param.proid')){
                    $where[] = ['r.proid','=',input('param.proid/d')];
                }
                if(input('?param.rstatus') && input('param.rstatus')!==''){
                    $where[] = ['r.status','=',input('param.rstatus/d')];
                }
                if(input('param.ctime')){
                    $ctime = explode(' ~ ', input('param.ctime'));
                    $where[] = ['r.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['r.createtime','<',strtotime($ctime[1]) + 86400];
                }
                $count = Db::name('seckill_reserve')->alias('r')->where($where)->count();
                $data = Db::name('seckill_reserve')->alias('r')
                    ->leftJoin('member m','m.id=r.mid and m.aid=r.aid')
                    ->leftJoin('seckill_product sp','sp.id=r.proid and sp.aid=r.aid')
                    ->where($where)
                    ->field('r.*,m.nickname,m.headimg,sp.name as product_name')
                    ->page($page,$limit)->order('r.id desc')->select()->toArray();
                $statusMap = [0=>'待领取',1=>'已领取',2=>'已失效',3=>'已取消'];
                foreach($data as $k=>$v){
                    $data[$k]['createtime'] = $v['createtime'] ? date('Y-m-d H:i:s',$v['createtime']) : '';
                    $data[$k]['claim_time'] = $v['claim_time'] ? date('Y-m-d H:i:s',$v['claim_time']) : '';
                    $data[$k]['cancel_time'] = $v['cancel_time'] ? date('Y-m-d H:i:s',$v['cancel_time']) : '';
                    $data[$k]['status_text'] = isset($statusMap[intval($v['status'])]) ? $statusMap[intval($v['status'])] : $v['status'];
                    $data[$k]['claimed_num'] = !empty($v['claimed_record_ids']) ? count(array_filter(array_map('intval', explode(',', $v['claimed_record_ids'])))) : 0;
                    if(!$data[$k]['product_name']) $data[$k]['product_name'] = '商品已删除';
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            View::assign('proid', input('param.proid/d'));
            View::assign('proname', Db::name('seckill_product')->where('aid',aid)->where('id',input('param.proid/d'))->value('name'));
            return View::fetch();
        }
	}
}
