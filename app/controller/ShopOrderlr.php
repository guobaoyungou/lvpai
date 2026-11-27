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
// | 录入订单
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class ShopOrderlr extends Common
{
    public function initialize(){
		parent::initialize();
		if(bid > 0) showmsg('无访问权限');
	}
    public function index(){
		$freightList = \app\model\Freight::getList([['status','=',1],['aid','=',aid],['bid','=',bid]]);
		View::assign('freightList',$freightList);
		$mendianArr = Db::name('mendian')->field('name,id')->where('aid',aid)->where('bid',bid)->order('id')->select();
		View::assign('mendianArr',$mendianArr);

        $order_add_optimize = getcustom('order_add_optimize');
        if($order_add_optimize){
            return View::fetch('optimize');
        }else{
            return View::fetch();
        }
    }
	public function save(){
		$data = input('post.');
		$data = remove4ByteArr($data);
		$prodata = explode('-',$data['prodata']);
		$member = Db::name('member')->where('aid',aid)->where('id',$data['mid'])->find();
		if(!$member){
			$member = [];
			$data['mid'] = 0;
			//return json(['status'=>0,'msg'=>'未找到该'.t('会员')]);
		}

        if(getcustom('order_add_pc_paytype_money')){
            if($data['paytype'] == '余额支付' && $member['money'] < $data['totalprice']){
                return json(['status'=>0,'msg'=>t('会员').'余额不足']);
            }
        }

        $shopset = getShopSet(aid);

		$prolist = [];
		$mdid = 0;
		if($data['freight_id']){
			$freight_id = $data['freight_id'];
			$freight = Db::name('freight')->where('aid',aid)->where('id',$data['freight_id'])->find();
			$freight_price = $data['freightprice'];
			$pstype = $freight['pstype'];
			$freight_text = '';
			if($freight && ($freight['pstype']==0 || $freight['pstype']==10)){ //快递
				$freight_text = $freight['name'].'('.$freight_price.'元)';
				$pstype = $freight['pstype'];
			}elseif($freight && $freight['pstype']==1){ //到店自提
				$mdid = $data['storeid'];
				$mendian = Db::name('mendian')->where('aid',aid)->where('id',$mdid)->find();
				$freight_text = $freight['name'].'['.$mendian['name'].']';
				$pstype = 1;
            }elseif($freight && $freight['pstype']==5){ //门店配送
				$mdid = $data['storeid_ps'];
                $mendian = Db::name('mendian')->where('aid',aid)->where('id',$mdid)->find();
				$freight_text = $freight['name'].'['.$mendian['name'].']';
                $pstype = 5;
			}elseif($freight && $freight['pstype']==2){ //同城配送
                $freight_text = $freight['name'].'('.$freight_price.'元)';
				$pstype = 2;
			}elseif($freight && $freight['pstype']==12){ //app配送
				$freight_text = $freight['name'].'('.$freight_price.'元)';
				$pstype = 2;
			}elseif($freight && ($freight['pstype']==3 || $freight['pstype']==4)){ //自动发货 在线卡密
				$freight_text = $freight['name'];
				$pstype = $freight['pstype'];
			}elseif($freight && $freight['pstype']==11){ //选择物流配送
				$freight_text = $freight['name'].'('.$freight_price.'元)';
				$pstype = $freight['pstype'];
			}else{
				$freight_text = '包邮';
			}
		}else{
			$pstype = 0;
			$freight_text = '商家配送';
			$freight_id = 0;
		}
		//$pstype = 0;
		$givescore = 0; //奖励积分 确认收货后赠送
		$givescore2 = 0; //奖励积分2 付款后赠送
        $total_tiedan_price = 0;//贴单费
        $total_fuwu_price = 0;//运营服务费
		foreach($prodata as $key=>$pro){
			$sdata = explode(',',$pro);
			$product = Db::name('shop_product')->where('aid',aid)->where('id',$sdata[0])->find();
			if(!$product) return json(['status'=>0,'msg'=>'产品不存在或已下架']);
			$guige = Db::name('shop_guige')->where('aid',aid)->where('id',$sdata[1])->find();
			if(!$guige) return json(['status'=>0,'msg'=>'产品规格不存在或已下架']);
			if($guige['stock'] < $sdata[2]){
				return json(['status'=>0,'msg'=>$product['name'] . $guige['name'].'库存不足']);
			}
            if($product['lvprice']==1 && $member) {
                $lvprice_data = json_decode($guige['lvprice_data'],true);
                if($lvprice_data)
                    $guige['sell_price'] = $lvprice_data[$member['levelid']];
            }

            if(getcustom('product_month_createorder_limit') && $product['month_createorder_limit_num'] > 0 && $shopset['product_month_createorder_switch'] == 1){
                //常规商品购买下单频次，增加每月限购次数（自然月）
                $firstDay = strtotime(date('Y-m-01').' 00:00:00');  // 当月第一天
                $lastDay = strtotime(date('Y-m-t').' 23:59:59');   // 当月最后一天
                //获取当月下单次数
                $pro_ordre_num = Db::name('shop_order_goods')->where('aid',aid)->where('status','in',[1,2,3])->where('mid',mid)->where('createtime','between',[$firstDay,$lastDay])->where('proid',$product['id'])->group('orderid')->count();

                if($pro_ordre_num >= $product['month_createorder_limit_num']){
                    return json(['status'=>0,'msg'=>'商品['.$product['name'].']已达到每月限购次数']);
                }
            }

            if(getcustom('member_product_price')){
                //一客一价,存在用户时，存在设置的专享商品时
                $guige['is_member_product'] = 0;
                if($member){
                    $member_product = Db::name('member_product')->where('aid',aid)->where('mid',$member['id'])->where('proid',$sdata[0])->where('ggid',$sdata[1])->find();
                    if($member_product){
                        $guige['sell_price'] = $member_product['sell_price'];
                        $guige['givescore'] = $member_product['givescore'];
                        $guige['is_member_product'] = 1;
                    }
                }
            }
			if($key==0) $title = $product['name'];
            if(getcustom('product_glass') && $data['glassrecord']){
                foreach($data['glassrecord'] as $k=>$v){
                    $record_data = explode(',',$v);
                    if($sdata[1] == $record_data[0]){
                        $guige['glass_record_id'] = $record_data[1];
                    }
                }
            }
			$prolist[] = ['product'=>$product,'guige'=>$guige,'num'=>$sdata[2]];
			if($product['freighttype']==3){
				$pstype = 3;
			}elseif($product['freighttype']==4){
				$pstype = 4;
			}
			if($product['givescore_time'] == 0){
				$givescore += $guige['givescore'] * $sdata[2];
			}else{
				$givescore2 += $guige['givescore'] * $sdata[2];
			}
		}
		if(($pstype == 3 || $pstype == 4) && count($prolist) > 1){
			return json(['status'=>0,'msg'=>($pstype==3 ? '自动发货' : '在线卡密').'商品需要单独录入']);
		}
		$sysset = $this->adminSet;

		$ordernum = \app\common\Common::generateOrderNo(aid);
		$this->saveaddress($data);

		$orderdata = [];
		$orderdata['aid'] = aid;
		$orderdata['mid'] = $data['mid'];
		$orderdata['bid'] = bid;
		$orderdata['ordernum'] = $ordernum;
		$orderdata['title'] = $title.(count($prodata)>1?'等':'');
		
		$orderdata['linkman'] = $data['linkman'];
		$orderdata['tel'] = $data['tel'];
		$orderdata['area'] = $data['province'].$data['city'].$data['district'];
		$orderdata['area2'] = $data['province']?$data['province'].','.$data['city'].','.$data['district']:'';
		$orderdata['address'] = $data['address'];
		$orderdata['totalprice'] = $data['totalprice'];
		$orderdata['product_price'] = $data['goodsprice'];
		$orderdata['leveldk_money'] = 0;  //会员折扣
		$orderdata['scoredk_money'] = 0;	//积分抵扣
		$orderdata['scoredkscore'] = 0;	//抵扣掉的积分
		$orderdata['freight_price'] = $data['freightprice']; //运费
		$orderdata['message'] = '';
		$orderdata['freight_text'] = $freight_text;
		$orderdata['freight_id'] = $freight_id;
		$orderdata['freight_type'] = $pstype;
		$orderdata['mdid'] = $mdid;
		$orderdata['platform'] = 'admin';
		$orderdata['hexiao_code'] = random(16);
		$orderdata['hexiao_qr'] = createqrcode(m_url('admin/hexiao/hexiao?type=shop&co='.$orderdata['hexiao_code']));
		$orderdata['status'] = 1;
		$orderdata['paytype'] = $data['paytype'];
		if($data['paytime']){
			$orderdata['createtime'] = strtotime($data['paytime']);
			$orderdata['paytime'] = $orderdata['createtime'];
		}else{
			$orderdata['createtime'] = time();
			$orderdata['paytime'] = time();
		}
        //同城配送地址距离验证 收货地址转经纬度
        if($pstype == 2 && $freight){
            if(empty($data['province']) || empty($data['city']) || empty($data['district'])  || empty($data['address'])) return json(['status'=>0,'msg'=>'请输入地区和收货地址']);
            //根据地址转经纬度
            if($this->sysset_webinfo['map_selection']){
                //高德
                $mapamap = new \app\custom\MapAmap(aid);
                $res = $mapamap->addressToLocation($orderdata['area'].$orderdata['address']);
            }else{
                //腾讯
                $mapqq = new \app\common\MapQQ(aid);
                $res = $mapqq->addressToLocation($orderdata['area'].$orderdata['address']);
            }

            if($res && $res['status']==1){
                $orderdata['longitude'] = $res['longitude'];
                $orderdata['latitude'] = $res['latitude'];

                //距离验证
                if($freight['peisong_rangetype'] == 1){
                    //peisong_rangetype=1，多边形范围
                    $pspointsArr = explode(';',$freight['peisong_rangepath']);
                    $pspoints = [];
                    foreach($pspointsArr as $pspoint){
                        $pspointArr = explode(',',$pspoint);
                        $pspoints[] = ['lat'=>$pspointArr[1],'lng'=>$pspointArr[0]];
                    }
                    if($pspoints){
                        $rs = \app\model\Freight::is_point_in_polygon(['lat'=>$orderdata['latitude'],'lng'=>$orderdata['longitude']],$pspoints);
                        if(!$rs){
                            return json(['status'=>0,'msg'=>'您的收货地址超出配送范围']);
                        }
                    }
                }else{
                    //peisong_rangetype=0，圆形范围
                    $juli = getdistance($orderdata['longitude'],$orderdata['latitude'],$freight['peisong_lng'],$freight['peisong_lat'],2);
                    if($juli > $freight['peisong_range']/1000){
                        return json(['status'=>0,'msg'=>'您的收货地址超出配送范围']);
                    }
                }
            }
        }
		if(getcustom('order_add_pc')){
			//会员支付1==paycheck
			if($data['paycheck'] == 1){
				$orderdata['status'] = 0;
				$orderdata['paytime'] = '';
			}
		}
		
		if(session('IS_ADMIN')==0){
			$user = Db::name('admin_user')->where('id',$this->uid)->find();
			$remark = '后台录入，操作员：'.$user['un'];
		}else{
			$remark = '后台录入';			
		}
		if(getcustom('order_add_pc')){
			$remark .= $data['remark'];
		}
		$orderdata['remark'] = $remark;
		$orderdata['givescore'] = $givescore;
		$orderdata['givescore2'] = $givescore2;
		if(getcustom('wifiprint_print_ps_mendian')){
			$orderdata['uid'] = uid;
		}
		$orderid = Db::name('shop_order')->insertGetId($orderdata);
		if(getcustom('order_add_pc')){
			if($orderdata['status'] == 0){
				$payorderid = \app\model\Payorder::createorder(aid,0,$orderdata['mid'],'shop',$orderid,$ordernum,$orderdata['title'],$orderdata['totalprice']);
			}
		}

        if(getcustom('order_add_pc_paytype_money')){
            //余额支付
            if($data['paytype'] == '余额支付'){
                $payorderid = \app\model\Payorder::createorder(aid,bid,$orderdata['mid'],'shop',$orderid,$ordernum,$orderdata['title'],$orderdata['totalprice']);
                Db::name('payorder')->where('id',$payorderid)->update(['paytype'=> $orderdata['paytype'],'paytypeid'=>1,'status' =>1,'paytime' => time()]);
                Db::name('shop_order')->where('id',$orderid)->update(['paytypeid'=>1,'status' =>1,'paytime' => time()]);
                \app\common\Member::addmoney(aid,$data['mid'],-$orderdata['totalprice'],'后台录入支付订单,订单号: '.$orderdata['ordernum'],0);
            }
        }

		$istc = 0; //设置了按单固定提成时 只将佣金计算到第一个商品里
        $istc1 = 0;
        $istc2 = 0;
		foreach($prolist as $key=>$v){
			$product = $v['product'];
			$guige = $v['guige'];
			$num = $v['num'];
			if(getcustom('product_wholesale') && $product['product_type'] == 4){
				$guigedata = json_decode($product['guigedata'],true);
				$gg_name_arr = explode(',',$guige['name']);
				foreach($guigedata as $pk=>$pg){
					foreach($pg['items'] as $pgt){
						if(isset($pgt['ggpic_wholesale']) && !empty($pgt['ggpic_wholesale'])){							
							if(in_array($pgt['title'],$gg_name_arr)){
								$guige['pic'] = $pgt['ggpic_wholesale'];
							}
						}							
					}
				}
			}
			$ogdata = [];
			$ogdata['aid'] = aid;
			$ogdata['bid'] = $product['bid'];
			$ogdata['mid'] = $data['mid'];
			$ogdata['orderid'] = $orderid;
			$ogdata['ordernum'] = $orderdata['ordernum'];
			$ogdata['proid'] = $product['id'];
			$ogdata['name'] = $product['name'];
			$ogdata['pic'] = $guige['pic']?$guige['pic']:$product['pic'];
			$ogdata['procode'] = $product['procode'];
            $ogdata['barcode'] = $product['barcode'];
			$ogdata['ggid'] = $guige['id'];
			$ogdata['ggname'] = $guige['name'];
			$ogdata['cid'] = $product['cid'];
			$ogdata['num'] = $num;
			$ogdata['cost_price'] = $guige['cost_price'];
			$ogdata['sell_price'] = $guige['sell_price'];
			$ogdata['totalprice'] = $num * $guige['sell_price'];
			$ogdata['status'] = 1;
            if($data['paytime']){
			    $ogdata['createtime'] = strtotime($data['paytime']);
            }else{
			    $ogdata['createtime'] = time();
            }

            if(getcustom('shoporder_add_fenxiao_fenhong_switch')){
                $sysset['order_add_fenxiao_status'] = $this->adminSet['order_add_fenxiao_status'];
                if($sysset['order_add_fenxiao_status'] != 1){
                    $product['commissionset'] = -1;
                }
            }
            
			$agleveldata = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
			if($istc!=1){
				$og_totalprice = $ogdata['totalprice'];
				$leveldk_money = 0;
				$coupon_money = 0;
				$scoredk_money = 0;
				$manjian_money = $orderdata['product_price'] + $orderdata['freight_price'] - $orderdata['totalprice'];

				//计算商品实际金额  商品金额 - 会员折扣 - 积分抵扣 - 满减抵扣 - 优惠券抵扣
				if($sysset['fxjiesuantype'] == 1 || $sysset['fxjiesuantype'] == 2){
					$allproduct_price = $orderdata['product_price'];
					$og_leveldk_money = 0;
					$og_coupon_money = 0;
					$og_scoredk_money = 0;
					$og_manjian_money = 0;
					if($allproduct_price > 0 && $og_totalprice > 0){
						if($leveldk_money){
							$og_leveldk_money = $og_totalprice / $allproduct_price * $leveldk_money;
						}
						if($coupon_money){
							$og_coupon_money = $og_totalprice / $allproduct_price * $coupon_money;
						}
						if($scoredk_money){
							$og_scoredk_money = $og_totalprice / $allproduct_price * $scoredk_money;
						}
						if($manjian_money){
							$og_manjian_money = $og_totalprice / $allproduct_price * $manjian_money;
						}
					}
					$og_totalprice = round($og_totalprice - $og_coupon_money - $og_scoredk_money - $og_manjian_money,2);
					if($og_totalprice < 0) $og_totalprice = 0;
				}
				$ogdata['real_totalprice'] = $og_totalprice; //实际商品销售金额
				$ogdata['real_totalmoney'] = $og_totalprice; //实际支付金额

				//计算佣金的商品金额
				$commission_totalprice = $ogdata['totalprice']; 
				if($sysset['fxjiesuantype'] == 1){
					$commission_totalprice = $ogdata['real_totalprice'];
				}
				if($sysset['fxjiesuantype']==2){ //按利润提成
					$commission_totalprice = $ogdata['real_totalprice'] - $guige['cost_price'] * $num;
				}
                if($commission_totalprice < 0) $commission_totalprice = 0;
                $commission_totalpriceCache = $commission_totalprice;


				$agleveldata = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
				if($agleveldata['can_agent'] > 0 && $agleveldata['commission1own']==1){
					$member['pid'] = $member['id'];
				}
				if($product['commissionset']!=-1){

                    $commission_data = \app\common\Fenxiao::fenxiao($sysset,$member,$product,$num,$commission_totalprice,0,$istc1,$istc2);

                    $ogdata['parent1'] = $commission_data['parent1']??0;
                    $ogdata['parent2'] = $commission_data['parent2']??0;
                    $ogdata['parent1commission'] = $commission_data['parent1commission']??0;
                    $ogdata['parent2commission'] = $commission_data['parent2commission']??0;
                    $ogdata['parent1score'] = $commission_data['parent1score']??0;
                    $ogdata['parent2score'] = $commission_data['parent2score']??0;

                    $istc1 = $commission_data['istc1']??0;
                    $istc2 = $commission_data['istc2']??0;
				}
			}
			$ogid = Db::name('shop_order_goods')->insertGetId($ogdata);
            if(getcustom('member_product_price')){
                if($guige['is_member_product'] ==1){
                    $buylog = [
                        'aid' => aid,
                        'mid' => $member['id'],
                        'ordernum' => $orderdata['ordernum'],
                        'type' =>'admin',
                        'proid' => $ogdata['proid'],
                        'ggid' => $ogdata['ggid'],
                        'orderid' => $orderid,
                        'sell_price' => $ogdata['sell_price'],
                        'num' => $ogdata['num'],
                        'createtime' => time()
                    ];
                    Db::name('member_product_buylog')->insert($buylog);
                }
            }
            $totalcommission = 0;
			if($ogdata['parent1'] && ($ogdata['parent1commission'] > 0 || $ogdata['parent1score'] > 0)){
                $data_c = ['aid'=>aid,'mid'=>$ogdata['parent1'],'frommid'=>$member['id'],'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$ogdata['parent1commission'],'score'=>$ogdata['parent1score'],'remark'=>'下级购买商品奖励','createtime'=>time()];
                //记录分销层级
                $data_c['proid'] = $product['id'];
                $data_c['level'] = 1;
                $data_c['real_level'] = $ogdata['parent1']==$member['id']?0:1;
                Db::name('member_commission_record')->insert($data_c);
                $totalcommission += $ogdata['parent1commission'];
			}
			if($ogdata['parent2'] && ($ogdata['parent2commission'] || $ogdata['parent2score'])){
                $data_c = ['aid'=>aid,'mid'=>$ogdata['parent2'],'frommid'=>$member['id'],'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$ogdata['parent2commission'],'score'=>$ogdata['parent2score'],'remark'=>'下二级购买商品奖励','createtime'=>time()];
                //记录分销层级
                $data_c['proid'] = $product['id'];
                $data_c['level'] = 2;
                $data_c['real_level'] = $ogdata['parent1']==$member['id']?1:2;
				Db::name('member_commission_record')->insert($data_c);
                $totalcommission += $ogdata['parent2commission'];
			}
            if(getcustom('product_glass')){
                $glass_record_id = $guige['glass_record_id'];
                if($glass_record_id) {
                    $glassrecord = Db::name('glass_record')->where('aid', aid)->where('id', $glass_record_id)->find();
                    if ($glassrecord) {
                        $orderglassrecord = [
                            'glass_record_id' => $glassrecord['id'],
                            'name' => $glassrecord['name'],
                            'desc' => $glassrecord['desc'],
                            'degress_left' => $glassrecord['degress_left'],
                            'degress_right' => $glassrecord['degress_right'],
                            'ipd' => $glassrecord['ipd'],
                            'ipd_left' => $glassrecord['ipd_left'],
                            'ipd_right' => $glassrecord['ipd_right'],
                            'double_ipd' => $glassrecord['double_ipd'],
                            'correction_left' => $glassrecord['correction_left'],
                            'correction_right' => $glassrecord['correction_right'],
                            'is_ats' => $glassrecord['is_ats'],
                            'ats_left' => $glassrecord['ats_left'],
                            'ats_right' => $glassrecord['ats_right'],
                            'ats_zright' => $glassrecord['ats_zright'],
                            'ats_zleft' => $glassrecord['ats_zleft'],
                            'add_right' => $glassrecord['add_right'],
                            'add_left' => $glassrecord['add_left'],
                            'check_time' => $glassrecord['check_time'],
                            'nickname' => $glassrecord['nickname'],
                            'sex' => $glassrecord['sex'],
                            'age' => $glassrecord['age'],
                            'tel' => $glassrecord['tel'],
                            'remark' => $glassrecord['remark'],
                            'type' => $glassrecord['type'],
                            'mid' => $glassrecord['mid'],
                            'createtime' => time(),
                            'aid' => aid,
                            'bid' => $ogdata['bid'] ?? 0,
                            'order_goods_id' => $ogid
                        ];
                        $order_glass_record_id = Db::name('order_glass_record')->insertGetId($orderglassrecord);
                        Db::name('shop_order_goods')->where('id',$ogid)->update(['glass_record_id' => $order_glass_record_id]);
                    }
                }
            }

			Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update(['stock'=>Db::raw("stock-".intval($num)), 'sales'=>Db::raw("sales+".intval($num))]);
			Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update(['stock'=>Db::raw("stock-".intval($num)), 'sales'=>Db::raw("sales+".intval($num))]);
				
		}
        //订单创建完成后操作
        \app\model\ShopOrder::after_create(aid,$orderid);
		if($orderdata['status'] == 1){
			\app\model\Payorder::shop_pay($orderid);
		}

		\app\common\System::plog('商城订单录入'.$orderid.'，订单号：'.$orderdata['ordernum']);

		return json(['status'=>1,'msg'=>'录单成功','url'=>true]);
	}

	//未存在的地址新增保存
	public function saveaddress($post){
		$check = Db::name('member_address')->where('aid',aid)->where('mid',$post['mid'])->where(['name'=>$post['linkman'],'tel'=>$post['tel'],'province'=>$post['province'],'city'=>$post['city'],'district'=>$post['district']])->find();
		if(!$check && $post['mid']){
			$data = array();
			$data['aid'] = aid;
			$data['mid'] = $post['mid'];
			$data['name'] = $post['linkman'];
			$data['tel'] = $post['tel'];
			$data['address'] = $post['address'];
			$data['createtime'] = time();
			$data['province'] = $post['province'];
			$data['city'] = $post['city'];
			$data['district'] = $post['district'];
			$data['area'] = $data['province'].$data['city'].$data['district'];
			$addressid = Db::name('member_address')->insertGetId($data);
		}
		return true;
		
	}

	public function getUser()
    {
        $mid = input('param.mid');
        $info = Db::name('member')->where('aid', aid)->where('id', $mid)->field('nickname,headimg,levelid')->find();
        return json($info);
    }

	//选择地址
	public function choosearea(){
		if(request()->isAjax()){
			$page = input('param.page');
			$mid = input('param.mid');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'id desc';
			}
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['mid','=',$mid];
			if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];
			$count = 0 + Db::name('member_address')->where($where)->count();
			$data = Db::name('member_address')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			//dump($data);die;
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		return View::fetch();
	}
	public function getUserArea()
    {
        $addresid = input('param.addressid');
        $info = Db::name('member_address')->where('aid', aid)->where('id', $addresid)->field('name,tel,area,address,province,city,district')->find();
        return json($info);
    }
	public function shibie(){
		$addressxx = input('param.addressxx');
		$rs = \app\common\DiandaApi::parseAddress($addressxx);
		return json($rs);
	}

    public function saveOptimize(){
        $order_add_optimize = getcustom('order_add_optimize');
        if($order_add_optimize){
            $data = input('post.');
            $data = remove4ByteArr($data);
            $prodata = explode('-',$data['prodata']);
            $member = Db::name('member')->where('aid',aid)->where('id',$data['mid'])->find();
            if(!$member){
                $member = [];
                $data['mid'] = 0;
            }


            $goods_ggname = input('post.goods_ggname/a');
            $goods_num = input('post.goods_num/a');
            $goods_name = input('post.goods_name/a',[]);
            $remark_arr = input('post.remark/a',[]);
            $goods_sell_price = input('post.goods_sell_price/a');

            $shopset = getShopSet(aid);

            $prolist = [];
            $mdid = 0;
            if($data['freight_id']){
                $freight_id = $data['freight_id'];
                $freight = Db::name('freight')->where('aid',aid)->where('id',$data['freight_id'])->find();
                $freight_price = $data['freightprice'];
                $pstype = $freight['pstype'];
                $freight_text = '';
                if($freight && ($freight['pstype']==0 || $freight['pstype']==10)){ //快递
                    $freight_text = $freight['name'].'('.$freight_price.'元)';
                    $pstype = $freight['pstype'];
                }elseif($freight && $freight['pstype']==1){ //到店自提
                    $mdid = $data['storeid'];
                    $mendian = Db::name('mendian')->where('aid',aid)->where('id',$mdid)->find();
                    $freight_text = $freight['name'].'['.$mendian['name'].']';
                    $pstype = 1;
                }elseif($freight && $freight['pstype']==5){ //门店配送
                    $mdid = $data['storeid_ps'];
                    $mendian = Db::name('mendian')->where('aid',aid)->where('id',$mdid)->find();
                    $freight_text = $freight['name'].'['.$mendian['name'].']';
                    $pstype = 5;
                }elseif($freight && $freight['pstype']==2){ //同城配送
                    $freight_text = $freight['name'].'('.$freight_price.'元)';
                    $pstype = 2;
                }elseif($freight && $freight['pstype']==12){ //app配送
                    $freight_text = $freight['name'].'('.$freight_price.'元)';
                    $pstype = 2;
                }elseif($freight && ($freight['pstype']==3 || $freight['pstype']==4)){ //自动发货 在线卡密
                    $freight_text = $freight['name'];
                    $pstype = $freight['pstype'];
                }elseif($freight && $freight['pstype']==11){ //选择物流配送
                    $freight_text = $freight['name'].'('.$freight_price.'元)';
                    $pstype = $freight['pstype'];
                }else{
                    $freight_text = '包邮';
                }
            }else{
                $pstype = 0;
                $freight_text = '商家配送';
                $freight_id = 0;
            }
            //$pstype = 0;
            $givescore = 0; //奖励积分 确认收货后赠送
            $givescore2 = 0; //奖励积分2 付款后赠送
            foreach($prodata as $key=>$pro){
                $sdata = explode(',',$pro);
                $product = Db::name('shop_product')->where('aid',aid)->where('id',$sdata[0])->find();
                if(!$product) return json(['status'=>0,'msg'=>'产品不存在或已下架']);
                $guige = Db::name('shop_guige')->where('aid',aid)->where('id',$sdata[1])->find();
                if(!$guige) return json(['status'=>0,'msg'=>'产品规格不存在或已下架']);
                if($guige['stock'] < $sdata[2]){
                    return json(['status'=>0,'msg'=>$product['name'] . $guige['name'].'库存不足']);
                }
                if($product['lvprice']==1 && $member) {
                    $lvprice_data = json_decode($guige['lvprice_data'],true);
                    if($lvprice_data)
                        $guige['sell_price'] = $lvprice_data[$member['levelid']];
                }

                if(getcustom('product_month_createorder_limit') && $product['month_createorder_limit_num'] > 0 && $shopset['product_month_createorder_switch'] == 1){
                    //常规商品购买下单频次，增加每月限购次数（自然月）
                    $firstDay = strtotime(date('Y-m-01').' 00:00:00');  // 当月第一天
                    $lastDay = strtotime(date('Y-m-t').' 23:59:59');   // 当月最后一天
                    //获取当月下单次数
                    $pro_ordre_num = Db::name('shop_order_goods')->where('aid',aid)->where('status','in',[1,2,3])->where('mid',mid)->where('createtime','between',[$firstDay,$lastDay])->where('proid',$product['id'])->group('orderid')->count();

                    if($pro_ordre_num >= $product['month_createorder_limit_num']){
                        return json(['status'=>0,'msg'=>'商品['.$product['name'].']已达到每月限购次数']);
                    }
                }

                if(getcustom('member_product_price')){
                    //一客一价,存在用户时，存在设置的专享商品时
                    $guige['is_member_product'] = 0;
                    if($member){
                        $member_product = Db::name('member_product')->where('aid',aid)->where('mid',$member['id'])->where('proid',$sdata[0])->where('ggid',$sdata[1])->find();
                        if($member_product){
                            $guige['sell_price'] = $member_product['sell_price'];
                            $guige['givescore'] = $member_product['givescore'];
                            $guige['is_member_product'] = 1;
                        }
                    }
                }
                if($key==0) $title = $product['name'];
                if(getcustom('product_glass') && $data['glassrecord']){
                    foreach($data['glassrecord'] as $k=>$v){
                        $record_data = explode(',',$v);
                        if($sdata[1] == $record_data[0]){
                            $guige['glass_record_id'] = $record_data[1];
                        }
                    }
                }
                $prolist[] = ['product'=>$product,'guige'=>$guige,'num'=>$sdata[2]];
                if($product['freighttype']==3){
                    $pstype = 3;
                }elseif($product['freighttype']==4){
                    $pstype = 4;
                }
                if($product['givescore_time'] == 0){
                    $givescore += $guige['givescore'] * $sdata[2];
                }else{
                    $givescore2 += $guige['givescore'] * $sdata[2];
                }
            }
            if(($pstype == 3 || $pstype == 4) && count($prolist) > 1){
                return json(['status'=>0,'msg'=>($pstype==3 ? '自动发货' : '在线卡密').'商品需要单独录入']);
            }
            $sysset = $this->adminSet;

            $ordernum = \app\common\Common::generateOrderNo(aid);
            $this->saveaddress($data);

            $orderdata = [];
            $orderdata['aid'] = aid;
            $orderdata['mid'] = $data['mid'];
            $orderdata['bid'] = bid;
            $orderdata['ordernum'] = $ordernum;
            $orderdata['title'] = $title.(count($prodata)>1?'等':'');
            $orderdata['createtime'] = time();
            $orderdata['linkman'] = $data['linkman'];
            $orderdata['tel'] = $data['tel'];
            $orderdata['area'] = $data['province'].$data['city'].$data['district'];
            $orderdata['area2'] = $data['province']?$data['province'].','.$data['city'].','.$data['district']:'';
            $orderdata['address'] = $data['address'];
            $orderdata['totalprice'] = $data['totalprice'];
            $orderdata['product_price'] = $data['goodsprice'] ?? 0;
            $orderdata['coupon_money'] = $data['coupon_money'] ?? 0;
            $orderdata['leveldk_money'] = $data['leveldk_money'] ?? 0;  //会员折扣
            $orderdata['scoredk_money'] = $data['scoredk_money'] ?? 0;	//积分抵扣
            $orderdata['scoredkscore'] = $data['scoredkscore'] ?? 0;	//抵扣掉的积分
            $orderdata['freight_price'] = $data['freightprice'] ?? 0; //运费
            $orderdata['message'] = '';
            $orderdata['freight_text'] = $freight_text;
            $orderdata['freight_id'] = $freight_id;
            $orderdata['freight_type'] = $pstype;
            $orderdata['mdid'] = $mdid;
            $orderdata['platform'] = 'admin';
            $orderdata['hexiao_code'] = random(16);
            $orderdata['hexiao_qr'] = createqrcode(m_url('admin/hexiao/hexiao?type=shop&co='.$orderdata['hexiao_code']));
            $orderdata['status'] = 0;
            $orderdata['checkmemid'] = $data['checkmemid'] ?? '';
            $orderdata['discount_money_admin'] = $data['discount_money_admin'] ?? 0;
            //$orderdata['paytype'] = $data['paytype'];

            if(session('IS_ADMIN')==0){
                $user = Db::name('admin_user')->where('id',$this->uid)->find();
                $remark = '后台录入，操作员：'.$user['un'];
            }else{
                $remark = '后台录入';
            }
            if(getcustom('order_add_pc')){
                $remark .= $data['remark'];
            }
            $orderdata['remark'] = $remark;
            $orderdata['givescore'] = $givescore;
            $orderdata['givescore2'] = $givescore2;
            $orderid = Db::name('shop_order')->insertGetId($orderdata);
            if($orderdata['status'] == 0){
                $payorderid = \app\model\Payorder::createorder(aid,0,$orderdata['mid'],'shop',$orderid,$ordernum,$orderdata['title'],$orderdata['totalprice']);
            }

            $istc = 0; //设置了按单固定提成时 只将佣金计算到第一个商品里
            $istc1 = 0;
            $istc2 = 0;
            foreach($prolist as $key=>$v){
                $product = $v['product'];
                $guige = $v['guige'];
                //$num = $v['num'];
                $num = $goods_num[$key];
                $guige['sell_price'] = $goods_sell_price[$key];
                if(getcustom('product_wholesale') && $product['product_type'] == 4){
                    $guigedata = json_decode($product['guigedata'],true);
                    $gg_name_arr = explode(',',$guige['name']);
                    foreach($guigedata as $pk=>$pg){
                        foreach($pg['items'] as $pgt){
                            if(isset($pgt['ggpic_wholesale']) && !empty($pgt['ggpic_wholesale'])){
                                if(in_array($pgt['title'],$gg_name_arr)){
                                    $guige['pic'] = $pgt['ggpic_wholesale'];
                                }
                            }
                        }
                    }
                }
                $ogdata = [];
                $ogdata['aid'] = aid;
                $ogdata['bid'] = $product['bid'];
                $ogdata['mid'] = $data['mid'];
                $ogdata['orderid'] = $orderid;
                $ogdata['ordernum'] = $orderdata['ordernum'];
                $ogdata['proid'] = $product['id'];
                //$ogdata['name'] = $product['name'];
                $ogdata['name'] = $goods_name[$key];
                $ogdata['pic'] = $guige['pic']?$guige['pic']:$product['pic'];
                $ogdata['procode'] = $product['procode'];
                $ogdata['barcode'] = $product['barcode'];
                $ogdata['ggid'] = $guige['id'];
                $ogdata['ggname'] = $guige['name'];
                $ogdata['ggname'] = $goods_ggname[$key];
                $ogdata['cid'] = $product['cid'];
                $ogdata['num'] = $num;
                $ogdata['cost_price'] = $guige['cost_price'];
                $ogdata['sell_price'] = $guige['sell_price'];
                $ogdata['totalprice'] = $num * $guige['sell_price'];
                $ogdata['status'] = 0;
                $ogdata['createtime'] = time();
                $ogdata['remark'] = $remark_arr[$key] ?? '';

                $agleveldata = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
                if($istc!=1){
                    $og_totalprice = $ogdata['totalprice'];
                    $leveldk_money = 0;
                    $coupon_money = 0;
                    $scoredk_money = 0;
                    $manjian_money = $orderdata['product_price'] + $orderdata['freight_price'] - $orderdata['totalprice'];

                    //计算商品实际金额  商品金额 - 会员折扣 - 积分抵扣 - 满减抵扣 - 优惠券抵扣
                    if($sysset['fxjiesuantype'] == 1 || $sysset['fxjiesuantype'] == 2){
                        $allproduct_price = $orderdata['product_price'];
                        $og_leveldk_money = 0;
                        $og_coupon_money = 0;
                        $og_scoredk_money = 0;
                        $og_manjian_money = 0;
                        if($allproduct_price > 0 && $og_totalprice > 0){
                            if($leveldk_money){
                                $og_leveldk_money = $og_totalprice / $allproduct_price * $leveldk_money;
                            }
                            if($coupon_money){
                                $og_coupon_money = $og_totalprice / $allproduct_price * $coupon_money;
                            }
                            if($scoredk_money){
                                $og_scoredk_money = $og_totalprice / $allproduct_price * $scoredk_money;
                            }
                            if($manjian_money){
                                $og_manjian_money = $og_totalprice / $allproduct_price * $manjian_money;
                            }
                        }
                        $og_totalprice = round($og_totalprice - $og_coupon_money - $og_scoredk_money - $og_manjian_money,2);
                        if($og_totalprice < 0) $og_totalprice = 0;
                    }
                    $ogdata['real_totalprice'] = $og_totalprice; //实际商品销售金额

                    //计算佣金的商品金额
                    $commission_totalprice = $ogdata['totalprice'];
                    if($sysset['fxjiesuantype'] == 1){
                        $commission_totalprice = $ogdata['real_totalprice'];
                    }
                    if($sysset['fxjiesuantype']==2){ //按利润提成
                        $commission_totalprice = $ogdata['real_totalprice'] - $guige['cost_price'] * $num;
                    }
                    if($commission_totalprice < 0) $commission_totalprice = 0;
                    $commission_totalpriceCache = $commission_totalprice;


                    $agleveldata = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
                    if($agleveldata['can_agent'] > 0 && $agleveldata['commission1own']==1){
                        $member['pid'] = $member['id'];
                    }
                    if($product['commissionset']!=-1){

                        $commission_data = \app\common\Fenxiao::fenxiao($sysset,$member,$product,$num,$commission_totalprice,0,$istc1,$istc2);

                        $ogdata['parent1'] = $commission_data['parent1']??0;
                        $ogdata['parent2'] = $commission_data['parent2']??0;
                        $ogdata['parent1commission'] = $commission_data['parent1commission']??0;
                        $ogdata['parent2commission'] = $commission_data['parent2commission']??0;
                        $ogdata['parent1score'] = $commission_data['parent1score']??0;
                        $ogdata['parent2score'] = $commission_data['parent2score']??0;

                        $istc1 = $commission_data['istc1']??0;
                        $istc2 = $commission_data['istc2']??0;
                    }
                }
                $ogid = Db::name('shop_order_goods')->insertGetId($ogdata);
                if(getcustom('member_product_price')){
                    if($guige['is_member_product'] ==1){
                        $buylog = [
                            'aid' => aid,
                            'mid' => $member['id'],
                            'ordernum' => $orderdata['ordernum'],
                            'type' =>'admin',
                            'proid' => $ogdata['proid'],
                            'ggid' => $ogdata['ggid'],
                            'orderid' => $orderid,
                            'sell_price' => $ogdata['sell_price'],
                            'num' => $ogdata['num'],
                            'createtime' => time()
                        ];
                        Db::name('member_product_buylog')->insert($buylog);
                    }
                }
                $totalcommission = 0;
                if($ogdata['parent1'] && ($ogdata['parent1commission'] > 0 || $ogdata['parent1score'] > 0)){
                    Db::name('member_commission_record')->insert(['aid'=>aid,'mid'=>$ogdata['parent1'],'frommid'=>$member['id'],'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$ogdata['parent1commission'],'score'=>$ogdata['parent1score'],'remark'=>'下级购买商品奖励','createtime'=>time()]);
                    $totalcommission += $ogdata['parent1commission'];
                }
                if($ogdata['parent2'] && ($ogdata['parent2commission'] || $ogdata['parent2score'])){
                    Db::name('member_commission_record')->insert(['aid'=>aid,'mid'=>$ogdata['parent2'],'frommid'=>$member['id'],'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$ogdata['parent2commission'],'score'=>$ogdata['parent2score'],'remark'=>'下二级购买商品奖励','createtime'=>time()]);
                    $totalcommission += $ogdata['parent2commission'];
                }

                Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update(['stock'=>Db::raw("stock-".intval($num)), 'sales'=>Db::raw("sales+".intval($num))]);
                Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update(['stock'=>Db::raw("stock-".intval($num)), 'sales'=>Db::raw("sales+".intval($num))]);

            }
            //订单创建完成后操作
            \app\model\ShopOrder::after_create(aid,$orderid);
//            if($orderdata['status'] == 1){
//                \app\model\Payorder::shop_pay($orderid);
//            }

            \app\common\System::plog('商城订单录入'.$orderid.'，订单号：'.$orderdata['ordernum']);

            return json(['status'=>1,'msg'=>'录单成功','url'=>true]);
        }
    }


    //古风外贸定制的录单太乱了，单独写个方法
    public function save_gufeng(){
        if(getcustom('gufeng_waimao_custom')){
            $data = input('post.');
            $data = remove4ByteArr($data);
            $prodata = explode('-',$data['prodata']);
            $member = Db::name('member')->where('aid',aid)->where('id',$data['mid'])->find();
            if(!$member){
                $member = [];
                $data['mid'] = 0;
                //return json(['status'=>0,'msg'=>'未找到该'.t('会员')]);
            }

            if(getcustom('order_add_pc_paytype_money')){
                if($data['paytype'] == '余额支付' && $member['money'] < $data['totalprice']){
                    return json(['status'=>0,'msg'=>t('会员').'余额不足']);
                }
            }

            $shopset = getShopSet(aid);

            Db::startTrans();
            $prolist = [];
            $mdid = 0;
            if($data['freight_id']){
                $freight_id = $data['freight_id'];
                $freight = Db::name('freight')->where('aid',aid)->where('id',$data['freight_id'])->find();
                $freight_price = $data['freightprice'];
                $pstype = $freight['pstype'];
                $freight_text = '';
                if($freight && ($freight['pstype']==0 || $freight['pstype']==10)){ //快递
                    $freight_text = $freight['name'].'('.$freight_price.'元)';
                    $pstype = $freight['pstype'];
                }elseif($freight && $freight['pstype']==1){ //到店自提
                    $mdid = $data['storeid'];
                    $mendian = Db::name('mendian')->where('aid',aid)->where('id',$mdid)->find();
                    $freight_text = $freight['name'].'['.$mendian['name'].']';
                    $pstype = 1;
                }elseif($freight && $freight['pstype']==5){ //门店配送
                    $mdid = $data['storeid_ps'];
                    $mendian = Db::name('mendian')->where('aid',aid)->where('id',$mdid)->find();
                    $freight_text = $freight['name'].'['.$mendian['name'].']';
                    $pstype = 5;
                }elseif($freight && $freight['pstype']==2){ //同城配送
                    $freight_text = $freight['name'].'('.$freight_price.'元)';
                    $pstype = 2;
                }elseif($freight && $freight['pstype']==12){ //app配送
                    $freight_text = $freight['name'].'('.$freight_price.'元)';
                    $pstype = 2;
                }elseif($freight && ($freight['pstype']==3 || $freight['pstype']==4)){ //自动发货 在线卡密
                    $freight_text = $freight['name'];
                    $pstype = $freight['pstype'];
                }elseif($freight && $freight['pstype']==11){ //选择物流配送
                    $freight_text = $freight['name'].'('.$freight_price.'元)';
                    $pstype = $freight['pstype'];
                }else{
                    $freight_text = '包邮';
                }
            }else{
                $pstype = 0;
                $freight_text = '商家配送';
                $freight_id = 0;
            }
            //$pstype = 0;
            $givescore = 0; //奖励积分 确认收货后赠送
            $givescore2 = 0; //奖励积分2 付款后赠送
            $total_tiedan_price = 0;//贴单费
            $total_fuwu_price = 0;//运营服务费
            foreach($prodata as $key=>$pro){
                $sdata = explode(',',$pro);
                $product = Db::name('shop_product')->where('aid',aid)->where('id',$sdata[0])->find();
                if(!$product) return json(['status'=>0,'msg'=>'产品不存在或已下架']);
                $guige = Db::name('shop_guige')->where('aid',aid)->where('id',$sdata[1])->find();
                if(!$guige) return json(['status'=>0,'msg'=>'产品规格不存在或已下架']);
                if($guige['stock'] < $sdata[2]){
                    return json(['status'=>0,'msg'=>$product['name'] . $guige['name'].'库存不足']);
                }
                if($product['lvprice']==1 && $member) {
                    $lvprice_data = json_decode($guige['lvprice_data'],true);
                    if($lvprice_data)
                        $guige['sell_price'] = $lvprice_data[$member['levelid']];
                }

                if(getcustom('product_month_createorder_limit') && $product['month_createorder_limit_num'] > 0 && $shopset['product_month_createorder_switch'] == 1){
                    //常规商品购买下单频次，增加每月限购次数（自然月）
                    $firstDay = strtotime(date('Y-m-01').' 00:00:00');  // 当月第一天
                    $lastDay = strtotime(date('Y-m-t').' 23:59:59');   // 当月最后一天
                    //获取当月下单次数
                    $pro_ordre_num = Db::name('shop_order_goods')->where('aid',aid)->where('status','in',[1,2,3])->where('mid',mid)->where('createtime','between',[$firstDay,$lastDay])->where('proid',$product['id'])->group('orderid')->count();

                    if($pro_ordre_num >= $product['month_createorder_limit_num']){
                        return json(['status'=>0,'msg'=>'商品['.$product['name'].']已达到每月限购次数']);
                    }
                }

                if(getcustom('member_product_price')){
                    //一客一价,存在用户时，存在设置的专享商品时
                    $guige['is_member_product'] = 0;
                    if($member){
                        $member_product = Db::name('member_product')->where('aid',aid)->where('mid',$member['id'])->where('proid',$sdata[0])->where('ggid',$sdata[1])->find();
                        if($member_product){
                            $guige['sell_price'] = $member_product['sell_price'];
                            $guige['givescore'] = $member_product['givescore'];
                            $guige['is_member_product'] = 1;
                        }
                    }
                }
                if($key==0) $title = $product['name'];
                if(getcustom('product_glass') && $data['glassrecord']){
                    foreach($data['glassrecord'] as $k=>$v){
                        $record_data = explode(',',$v);
                        if($sdata[1] == $record_data[0]){
                            $guige['glass_record_id'] = $record_data[1];
                        }
                    }
                }
                $prolist[] = ['product'=>$product,'guige'=>$guige,'num'=>$sdata[2]];
                if($product['freighttype']==3){
                    $pstype = 3;
                }elseif($product['freighttype']==4){
                    $pstype = 4;
                }
                if($product['givescore_time'] == 0){
                    $givescore += $guige['givescore'] * $sdata[2];
                }else{
                    $givescore2 += $guige['givescore'] * $sdata[2];
                }
                $total_tiedan_price += $guige['tiedan_price'] * $sdata[2];
                if($member['pay_fuwu_price']==1){
                    //运营服务费
                    $total_fuwu_price = bcadd($total_fuwu_price,bcmul($guige['fuwu_price'],$sdata[2],4),2);
                }

            }
            $total_tiedan_price = number_format($total_tiedan_price, 2);
            if($total_tiedan_price>$member['tiedan_money']){
                    return json(['status'=>0,'msg'=>t('贴单费').'不足']);
                }

            if(($pstype == 3 || $pstype == 4) && count($prolist) > 1){
                return json(['status'=>0,'msg'=>($pstype==3 ? '自动发货' : '在线卡密').'商品需要单独录入']);
            }
            $sysset = $this->adminSet;

            $ordernum = \app\common\Common::generateOrderNo(aid);
            $this->saveaddress($data);

            $orderdata = [];
            $orderdata['aid'] = aid;
            $orderdata['mid'] = $data['mid'];
            $orderdata['bid'] = bid;
            $orderdata['ordernum'] = $ordernum;
            $orderdata['title'] = $title.(count($prodata)>1?'等':'');

            $orderdata['linkman'] = $data['linkman'];
            $orderdata['tel'] = $data['tel'];
            $orderdata['area'] = $data['province'].$data['city'].$data['district'];
            $orderdata['area2'] = $data['province']?$data['province'].','.$data['city'].','.$data['district']:'';
            $orderdata['address'] = $data['address'];
            $orderdata['totalprice'] = $data['totalprice'];
            $orderdata['product_price'] = $data['goodsprice'];
            $orderdata['leveldk_money'] = 0;  //会员折扣
            $orderdata['scoredk_money'] = 0;	//积分抵扣
            $orderdata['scoredkscore'] = 0;	//抵扣掉的积分
            $orderdata['freight_price'] = $data['freightprice']; //运费
            $orderdata['message'] = '';
            $orderdata['freight_text'] = $freight_text;
            $orderdata['freight_id'] = $freight_id;
            $orderdata['freight_type'] = $pstype;
            $orderdata['mdid'] = $mdid;
            $orderdata['platform'] = 'admin';
            $orderdata['hexiao_code'] = random(16);
            $orderdata['hexiao_qr'] = createqrcode(m_url('admin/hexiao/hexiao?type=shop&co='.$orderdata['hexiao_code']));
            $orderdata['status'] = 0;
            if($data['paytime']){
                $orderdata['createtime'] = strtotime($data['paytime']);
                $orderdata['paytime'] = $orderdata['createtime'];
            }else{
                $orderdata['createtime'] = time();
                $orderdata['paytime'] = time();
            }
            //同城配送地址距离验证 收货地址转经纬度
            if($pstype == 2 && $freight){
                if(empty($data['province']) || empty($data['city']) || empty($data['district'])  || empty($data['address'])) return json(['status'=>0,'msg'=>'请输入地区和收货地址']);
                //根据地址转经纬度
                if($this->sysset_webinfo['map_selection']){
                    //高德
                    $mapamap = new \app\custom\MapAmap(aid);
                    $res = $mapamap->addressToLocation($orderdata['area'].$orderdata['address']);
                }else{
                    //腾讯
                    $mapqq = new \app\common\MapQQ(aid);
                    $res = $mapqq->addressToLocation($orderdata['area'].$orderdata['address']);
                }

                if($res && $res['status']==1){
                    $orderdata['longitude'] = $res['longitude'];
                    $orderdata['latitude'] = $res['latitude'];

                    //距离验证
                    if($freight['peisong_rangetype'] == 1){
                        //peisong_rangetype=1，多边形范围
                        $pspointsArr = explode(';',$freight['peisong_rangepath']);
                        $pspoints = [];
                        foreach($pspointsArr as $pspoint){
                            $pspointArr = explode(',',$pspoint);
                            $pspoints[] = ['lat'=>$pspointArr[1],'lng'=>$pspointArr[0]];
                        }
                        if($pspoints){
                            $rs = \app\model\Freight::is_point_in_polygon(['lat'=>$orderdata['latitude'],'lng'=>$orderdata['longitude']],$pspoints);
                            if(!$rs){
                                return json(['status'=>0,'msg'=>'您的收货地址超出配送范围']);
                            }
                        }
                    }else{
                        //peisong_rangetype=0，圆形范围
                        $juli = getdistance($orderdata['longitude'],$orderdata['latitude'],$freight['peisong_lng'],$freight['peisong_lat'],2);
                        if($juli > $freight['peisong_range']/1000){
                            return json(['status'=>0,'msg'=>'您的收货地址超出配送范围']);
                        }
                    }
                }
            }

            if(session('IS_ADMIN')==0){
                $user = Db::name('admin_user')->where('id',$this->uid)->find();
                $remark = '后台录入，操作员：'.$user['un'];
            }else{
                $remark = '后台录入';
            }
            $orderdata['remark'] = $remark;
            $orderdata['givescore'] = $givescore;
            $orderdata['givescore2'] = $givescore2;
            if(getcustom('wifiprint_print_ps_mendian')){
                $orderdata['uid'] = uid;
            }
            $orderdata['total_tiedan_price'] = $total_tiedan_price;
            $orderdata['total_fuwu_price'] = $total_fuwu_price;

            $orderid = Db::name('shop_order')->insertGetId($orderdata);

            $istc = 0; //设置了按单固定提成时 只将佣金计算到第一个商品里
            $istc1 = 0;
            $istc2 = 0;
            foreach($prolist as $key=>$v){
                $product = $v['product'];
                $guige = $v['guige'];
                $num = $v['num'];
                if(getcustom('product_wholesale') && $product['product_type'] == 4){
                    $guigedata = json_decode($product['guigedata'],true);
                    $gg_name_arr = explode(',',$guige['name']);
                    foreach($guigedata as $pk=>$pg){
                        foreach($pg['items'] as $pgt){
                            if(isset($pgt['ggpic_wholesale']) && !empty($pgt['ggpic_wholesale'])){
                                if(in_array($pgt['title'],$gg_name_arr)){
                                    $guige['pic'] = $pgt['ggpic_wholesale'];
                                }
                            }
                        }
                    }
                }
                $ogdata = [];
                $ogdata['aid'] = aid;
                $ogdata['bid'] = $product['bid'];
                $ogdata['mid'] = $data['mid'];
                $ogdata['orderid'] = $orderid;
                $ogdata['ordernum'] = $orderdata['ordernum'];
                $ogdata['proid'] = $product['id'];
                $ogdata['name'] = $product['name'];
                $ogdata['pic'] = $guige['pic']?$guige['pic']:$product['pic'];
                $ogdata['procode'] = $product['procode'];
                $ogdata['barcode'] = $product['barcode'];
                $ogdata['ggid'] = $guige['id'];
                $ogdata['ggname'] = $guige['name'];
                $ogdata['cid'] = $product['cid'];
                $ogdata['num'] = $num;
                $ogdata['cost_price'] = $guige['cost_price'];
                $ogdata['sell_price'] = $guige['sell_price'];
                $ogdata['totalprice'] = $num * $guige['sell_price'];
                if($data['paytime']){
                    $ogdata['createtime'] = strtotime($data['paytime']);
                }else{
                    $ogdata['createtime'] = time();
                }


                $agleveldata = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
                if($istc!=1){
                    $og_totalprice = $ogdata['totalprice'];
                    $leveldk_money = 0;
                    $coupon_money = 0;
                    $scoredk_money = 0;
                    $manjian_money = $orderdata['product_price'] + $orderdata['freight_price'] - $orderdata['totalprice'];

                    //计算商品实际金额  商品金额 - 会员折扣 - 积分抵扣 - 满减抵扣 - 优惠券抵扣
                    if($sysset['fxjiesuantype'] == 1 || $sysset['fxjiesuantype'] == 2){
                        $allproduct_price = $orderdata['product_price'];
                        $og_leveldk_money = 0;
                        $og_coupon_money = 0;
                        $og_scoredk_money = 0;
                        $og_manjian_money = 0;
                        if($allproduct_price > 0 && $og_totalprice > 0){
                            if($leveldk_money){
                                $og_leveldk_money = $og_totalprice / $allproduct_price * $leveldk_money;
                            }
                            if($coupon_money){
                                $og_coupon_money = $og_totalprice / $allproduct_price * $coupon_money;
                            }
                            if($scoredk_money){
                                $og_scoredk_money = $og_totalprice / $allproduct_price * $scoredk_money;
                            }
                            if($manjian_money){
                                $og_manjian_money = $og_totalprice / $allproduct_price * $manjian_money;
                            }
                        }
                        $og_totalprice = round($og_totalprice - $og_coupon_money - $og_scoredk_money - $og_manjian_money,2);
                        if($og_totalprice < 0) $og_totalprice = 0;
                    }
                    $ogdata['real_totalprice'] = $og_totalprice; //实际商品销售金额
                    $ogdata['real_totalmoney'] = $og_totalprice; //实际支付金额
                    if($product['bid']>0){
                        $business = Db::name('business')->where('aid',aid)->where('id',$product['bid'])->find();
                        $ogdata['business_total_money'] = $ogdata['real_totalmoney'] * (100-$business['feepercent']) * 0.01;
                    }
                    //计算佣金的商品金额
                    $commission_totalprice = $ogdata['totalprice'];
                    if($sysset['fxjiesuantype'] == 1){
                        $commission_totalprice = $ogdata['real_totalprice'];
                    }
                    if($sysset['fxjiesuantype']==2){ //按利润提成
                        $commission_totalprice = $ogdata['real_totalprice'] - $guige['cost_price'] * $num;
                    }
                    if($commission_totalprice < 0) $commission_totalprice = 0;
                    $commission_totalpriceCache = $commission_totalprice;


                    $agleveldata = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
                    if($agleveldata['can_agent'] > 0 && $agleveldata['commission1own']==1){
                        $member['pid'] = $member['id'];
                    }
                    if($product['commissionset']!=-1){

                        $commission_data = \app\common\Fenxiao::fenxiao($sysset,$member,$product,$num,$commission_totalprice,0,$istc1,$istc2);

                        $ogdata['parent1'] = $commission_data['parent1']??0;
                        $ogdata['parent2'] = $commission_data['parent2']??0;
                        $ogdata['parent1commission'] = $commission_data['parent1commission']??0;
                        $ogdata['parent2commission'] = $commission_data['parent2commission']??0;
                        $ogdata['parent1score'] = $commission_data['parent1score']??0;
                        $ogdata['parent2score'] = $commission_data['parent2score']??0;

                        $istc1 = $commission_data['istc1']??0;
                        $istc2 = $commission_data['istc2']??0;
                    }
                }
                $ogdata['tiedan_price'] = $guige['tiedan_price'];

                if($member['pay_fuwu_price']==1){
                    $ogdata['fuwu_price'] = $guige['fuwu_price'];
                }

                $ogid = Db::name('shop_order_goods')->insertGetId($ogdata);
                $totalcommission = 0;
                if($ogdata['parent1'] && ($ogdata['parent1commission'] > 0 || $ogdata['parent1score'] > 0)){
                    $data_c = ['aid'=>aid,'mid'=>$ogdata['parent1'],'frommid'=>$member['id'],'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$ogdata['parent1commission'],'score'=>$ogdata['parent1score'],'remark'=>'下级购买商品奖励','createtime'=>time()];
                    //记录分销层级
                    $data_c['proid'] = $product['id'];
                    $data_c['level'] = 1;
                    $data_c['real_level'] = $ogdata['parent1']==$member['id']?0:1;
                    Db::name('member_commission_record')->insert($data_c);
                    $totalcommission += $ogdata['parent1commission'];
                }
                if($ogdata['parent2'] && ($ogdata['parent2commission'] || $ogdata['parent2score'])){
                    $data_c = ['aid'=>aid,'mid'=>$ogdata['parent2'],'frommid'=>$member['id'],'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop','commission'=>$ogdata['parent2commission'],'score'=>$ogdata['parent2score'],'remark'=>'下二级购买商品奖励','createtime'=>time()];
                    //记录分销层级
                    $data_c['proid'] = $product['id'];
                    $data_c['level'] = 2;
                    $data_c['real_level'] = $ogdata['parent1']==$member['id']?1:2;
                    Db::name('member_commission_record')->insert($data_c);
                    $totalcommission += $ogdata['parent2commission'];
                }

                Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update(['stock'=>Db::raw("stock-".intval($num)), 'sales'=>Db::raw("sales+".intval($num))]);
                Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update(['stock'=>Db::raw("stock-".intval($num)), 'sales'=>Db::raw("sales+".intval($num))]);

            }
            //古风外贸定制后台支付的也要显示到消费明细中
            $payparams = [];
            $payparams['tiedan_money'] = $total_tiedan_price;
            $payorderid = \app\model\Payorder::createorder(aid,$orderdata['bid'],$orderdata['mid'],'shop',$orderid,$orderdata['ordernum'],$orderdata['title'],$orderdata['totalprice'],$orderdata['scoredkscore'],0,$payparams);
            // 创建运营服务费独立payorder
            if($total_fuwu_price > 0){
                $payorderid_fuwu = \app\model\Payorder::createorder(aid,$orderdata['bid'],$orderdata['mid'],'shop_fuwu',$orderid,'fw'.$orderdata['ordernum'],$orderdata['title'].t('运营服务费'),$total_fuwu_price,0,0,[],0);
            }

            //订单创建完成后操作
            \app\model\ShopOrder::after_create(aid,$orderid);
            //是否自动扣除会员余额支付
            $member_pay = $member['shoporderlr_auoto_pay']??0;
            $shop_pay = 0;
            $shop_fuwu_pay = 0;
            if( $member_pay){
                if($total_tiedan_price<=$member['tiedan_money']){
                    $rs = \app\common\Member::addmoney(aid,$orderdata['mid'],-$orderdata['totalprice'],'后台录入支付订单,订单号: '.$orderdata['ordernum'],0);
                    if($rs['status']==1){
                        $payorder = Db::name('payorder')->where('id',$payorderid)->find();
                        \app\custom\MemberCustom::dec_order_tiedan(aid,$payorder);
                        $shop_pay = 1;
                    }
                    if ($orderdata['total_fuwu_price'] > 0) {
                        $rs2 = \app\common\Member::addmoney(aid,$orderdata['mid'],-$orderdata['total_fuwu_price'],'后台录入支付订单'.t('运营服务费').',订单号: '.$orderdata['ordernum'],0);
                        if($rs2['status']==1){
                            $shop_fuwu_pay = 1;
                        }
                    }
                }

            }

            if($shop_pay==1){
                Db::name('payorder')->where('id',$payorderid)->update(['paytype'=> '余额支付','paytypeid'=>1,'status' =>1,'paytime' => time()]);
                Db::name('shop_order')->where('id',$orderid)->update(['paytype'=> '余额支付','paytypeid'=>1,'status' =>1,'paytime' => time()]);
                Db::name('shop_order_goods')->where('orderid',$orderid)->update(['status' =>1,'paytime' => time()]);
                \app\model\Payorder::shop_pay($payorderid);
            }
            if($payorderid_fuwu && $shop_fuwu_pay==1){
                Db::name('payorder')->where('id',$payorderid_fuwu)->update(['paytype'=> '余额支付','paytypeid'=>1,'status' =>1,'paytime' => time()]);
                Db::name('shop_order')->where('id',$orderid)->update(['fuwu_price_status' =>1]);
                \app\model\Payorder::shop_fuwu_pay($payorderid_fuwu);
            }



            \app\common\System::plog('商城订单录入'.$orderid.'，订单号：'.$orderdata['ordernum']);

            Db::commit();

            return json(['status'=>1,'msg'=>'录单成功','url'=>true]);
        }
    }
    //excel批量导入待支付订单
    public function importexcel(){
        if(getcustom('gufeng_waimao_custom')){
            set_time_limit(0);
            ini_set('memory_limit',-1);
            $file = input('post.file');
            $exceldata = $this->import_excel($file);

            if(empty($exceldata)){
                return json(['status'=>0,'msg'=>'Excel数据为空']);
            }

            $total = 0;
            $success = 0;
            $fail = 0;
            $errors = [];

            $sysset = $this->adminSet;

            Db::startTrans();
            // 去除全部为空的行
            $exceldata = array_filter($exceldata, function($row) {
                return array_sum($row) !== 0;
            });
            foreach($exceldata as $index => $row){
                $total++;
                $rowNum = $index + 2; // Excel行号(第1行是表头)

                // 读取Excel各列 (0-indexed)
                $tel = trim($row[0] ?? '');
                $mid = intval($row[1] ?? 0);
                $proid = intval($row[3] ?? 0);
                $bid_excel = intval($row[5] ?? 0);
                $num = intval($row[7] ?? 1);
                $goodsPrice = floatval($row[8] ?? 0);
                $tiedanPrice = floatval($row[9] ?? 0);
                $linkman = remove4Byte(trim($row[10] ?? ''));
                $addressStr = remove4Byte(trim($row[11] ?? ''));
                $deliveryType = trim($row[12] ?? '');
                $remarkExcel = remove4Byte(trim($row[13] ?? ''));

                // 验证必填字段
                if(!$mid || !$proid || !$num ){
                    $fail++;
                    $errors[] = "第{$rowNum}行: 必填字段缺失(会员ID/商品ID/数量/收货人/地址)";
                    continue;
                }
                if($num <= 0 || $goodsPrice <= 0){
                    $fail++;
                    $errors[] = "第{$rowNum}行: 数量或商品总价必须大于0";
                    continue;
                }

                // 查找会员
                $member = Db::name('member')->where('aid',aid)->where('id',$mid)->find();
                if(!$member){
                    $fail++;
                    $errors[] = "第{$rowNum}行: 会员ID {$mid} 不存在";
                    continue;
                }
                //查找商家
                if($bid_excel>0){
                    $business = Db::name('business')->where('aid',aid)->where('id',$bid_excel)->find();
                    if(!$business){
                        $fail++;
                        $errors[] = "第{$rowNum}行: 商家ID {$bid_excel} 不存在";
                        continue;
                    }
                }

                // 查找商品
                $product = Db::name('shop_product')->where('aid',aid)->where('id',$proid)->where('bid',$bid_excel)->find();
                if(!$product){
                    $fail++;
                    $errors[] = "第{$rowNum}行: 商品ID {$proid} 不存在";
                    continue;
                }

                // 匹配规格
                $guige = Db::name('shop_guige')->where('aid', aid)->where('proid', $proid)->order('id', 'asc')->find();
                if(!$guige){
                    $fail++;
                    $errors[] = "第{$rowNum}行: 商品 [{$product['name']}] 没有可用规格";
                    continue;
                }

                // 库存检查
                if($guige['stock'] < $num){
                    $fail++;
                    $errors[] = "第{$rowNum}行: [{$product['name']}]{$guige['name']} 库存不足(剩余{$guige['stock']})";
                    continue;
                }

                // 解析地址
                $addr = $this->parseAddress($addressStr);

                // 配送方式映射
                $freightInfo = $this->mapFreight($deliveryType);
                $freight_id = $freightInfo['freight_id'];
                $freight_price = $freightInfo['freight_price']??0;
                $pstype = $freightInfo['pstype'];
                $freight_text = $freightInfo['freight_text'];
                $mdid = $freightInfo['mdid'];

                // 价格计算 (以Excel数据为准)
//                $sell_price = $guige['sell_price'];
                $sell_price = bcdiv($goodsPrice, $num, 2);
                $product_price = bcmul($sell_price, $num, 2);
                $totalprice = $goodsPrice;

                $total_fuwu_price = 0;
                if($member['pay_fuwu_price']==1){
                    $total_fuwu_price = bcmul($guige['fuwu_price'], $num, 2);
                }

                // 保存地址
                $addrSaveData = [
                    'mid' => $mid,
                    'linkman' => $linkman,
                    'tel' => $tel,
                    'province' => $addr['province'],
                    'city' => $addr['city'],
                    'district' => $addr['district'],
                    'address' => $addr['address'],
                ];
                $this->saveaddress($addrSaveData);

                // 生成订单号
                $ordernum = \app\common\Common::generateOrderNo(aid);

                // 构建订单数据
                $orderdata = [];
                $orderdata['aid'] = aid;
                $orderdata['mid'] = $mid;
                $orderdata['bid'] = $bid_excel;
                $orderdata['ordernum'] = $ordernum;
                $orderdata['title'] = $product['name'];
                $orderdata['linkman'] = $linkman;
                $orderdata['tel'] = $tel;
                $orderdata['area'] = $addr['province'].$addr['city'].$addr['district'];
                $orderdata['area2'] = $addr['province'] ? $addr['province'].','.$addr['city'].','.$addr['district'] : '';
                $orderdata['address'] = $addr['address'];
                $orderdata['totalprice'] = $totalprice;
                $orderdata['product_price'] = $product_price;
                $orderdata['leveldk_money'] = 0;
                $orderdata['scoredk_money'] = 0;
                $orderdata['scoredkscore'] = 0;
                $orderdata['freight_price'] = $freight_price;
                $orderdata['message'] = '';
                $orderdata['freight_text'] = $freight_text;
                $orderdata['freight_id'] = $freight_id;
                $orderdata['freight_type'] = $pstype;
                $orderdata['mdid'] = $mdid;
                $orderdata['platform'] = 'admin';
                $orderdata['hexiao_code'] = random(16);
                $orderdata['hexiao_qr'] = createqrcode(m_url('admin/hexiao/hexiao?type=shop&co='.$orderdata['hexiao_code']));
                $orderdata['status'] = 0; // 待支付
                $orderdata['paytype'] = '';
                $orderdata['createtime'] = time();
                $orderdata['paytime'] = '';

                // 备注：Excel原始备注 + 后台导入标识
                if($remarkExcel){
                    $adminRemark = $remarkExcel;
                }else{
                    $adminRemark = 'Excel批量导入';
                    if(session('IS_ADMIN')==0){
                        $user = Db::name('admin_user')->where('id',$this->uid)->find();
                        $adminRemark .= '，操作员：'.$user['un'];
                    }
                }
//            if($remarkExcel){
//                $adminRemark .= '；'.$remarkExcel;
//            }
                $orderdata['remark'] = $adminRemark;
                $orderdata['givescore'] = ($product['givescore_time']==0) ? ($guige['givescore'] * $num) : 0;
                $orderdata['givescore2'] = ($product['givescore_time']==1) ? ($guige['givescore'] * $num) : 0;
                $orderdata['uid'] = $this->uid ?? 0;

                $orderdata['total_tiedan_price'] = $tiedanPrice;
                $orderdata['total_fuwu_price'] = $total_fuwu_price;


                // 插入订单
                $orderid = Db::name('shop_order')->insertGetId($orderdata);


                // 构建订单商品数据
                $ogdata = [];
                $ogdata['aid'] = aid;
                $ogdata['bid'] = $product['bid'];
                $ogdata['mid'] = $mid;
                $ogdata['orderid'] = $orderid;
                $ogdata['ordernum'] = $ordernum;
                $ogdata['proid'] = $product['id'];
                $ogdata['name'] = $product['name'];
                $ogdata['pic'] = $guige['pic'] ? $guige['pic'] : $product['pic'];
                $ogdata['procode'] = $product['procode'];
                $ogdata['barcode'] = $product['barcode'];
                $ogdata['ggid'] = $guige['id'];
                $ogdata['ggname'] = $guige['name'];
                $ogdata['cid'] = $product['cid'];
                $ogdata['num'] = $num;
                $ogdata['cost_price'] = $guige['cost_price'];
                $ogdata['sell_price'] = $sell_price;
                $real_totalmoney = bcmul($sell_price, $num, 2);
                $ogdata['totalprice'] = $real_totalmoney;
                $ogdata['real_totalprice'] = $real_totalmoney;
                $ogdata['real_totalmoney'] = $real_totalmoney;
                $ogdata['status'] = 0;
                $ogdata['createtime'] = time();
                if($bid_excel){
                    $ogdata['business_total_money'] = $real_totalmoney * (100-$business['feepercent']) * 0.01;
                }
                $ogdata['tiedan_price'] = bcdiv($tiedanPrice, $num, 2);
                if($member['pay_fuwu_price']==1){
                    $ogdata['fuwu_price'] = $guige['fuwu_price'];
                }

                // 分销佣金计算（与save()一致）
                $og_totalprice = $ogdata['totalprice'];
                $commission_totalprice = $ogdata['totalprice'];

                if($sysset['fxjiesuantype'] == 1){
                    $commission_totalprice = $og_totalprice;
                }
                if($sysset['fxjiesuantype'] == 2){
                    $commission_totalprice = $og_totalprice - $guige['cost_price'] * $num;
                }
                if($commission_totalprice < 0) $commission_totalprice = 0;

                $agleveldata = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
                if($agleveldata && $agleveldata['can_agent'] > 0 && $agleveldata['commission1own']==1){
                    $member['pid'] = $member['id'];
                }

                $istc1 = 0;
                $istc2 = 0;
                if($product['commissionset']!=-1){
                    $commission_data = \app\common\Fenxiao::fenxiao($sysset,$member,$product,$num,$commission_totalprice,0,$istc1,$istc2);
                    $ogdata['parent1'] = $commission_data['parent1']??0;
                    $ogdata['parent2'] = $commission_data['parent2']??0;
                    $ogdata['parent1commission'] = $commission_data['parent1commission']??0;
                    $ogdata['parent2commission'] = $commission_data['parent2commission']??0;
                    $ogdata['parent1score'] = $commission_data['parent1score']??0;
                    $ogdata['parent2score'] = $commission_data['parent2score']??0;
                    $istc1 = $commission_data['istc1']??0;
                    $istc2 = $commission_data['istc2']??0;
                }

                $ogid = Db::name('shop_order_goods')->insertGetId($ogdata);

                // 分销佣金记录
                if($ogdata['parent1'] && ($ogdata['parent1commission'] > 0 || $ogdata['parent1score'] > 0)){
                    Db::name('member_commission_record')->insert([
                        'aid'=>aid,'mid'=>$ogdata['parent1'],'frommid'=>$member['id'],
                        'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop',
                        'commission'=>$ogdata['parent1commission'],'score'=>$ogdata['parent1score'],
                        'remark'=>'下级购买商品奖励','createtime'=>time(),
                        'proid'=>$product['id'],'level'=>1,
                        'real_level'=>$ogdata['parent1']==$member['id']?0:1
                    ]);
                }
                if($ogdata['parent2'] && ($ogdata['parent2commission'] > 0 || $ogdata['parent2score'] > 0)){
                    Db::name('member_commission_record')->insert([
                        'aid'=>aid,'mid'=>$ogdata['parent2'],'frommid'=>$member['id'],
                        'orderid'=>$orderid,'ogid'=>$ogid,'type'=>'shop',
                        'commission'=>$ogdata['parent2commission'],'score'=>$ogdata['parent2score'],
                        'remark'=>'下二级购买商品奖励','createtime'=>time(),
                        'proid'=>$product['id'],'level'=>2,
                        'real_level'=>$ogdata['parent1']==$member['id']?1:2
                    ]);
                }

                // 扣库存、增销量
                Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update(['stock'=>Db::raw("stock-".intval($num)), 'sales'=>Db::raw("sales+".intval($num))]);
                Db::name('shop_product')->where('aid',aid)->where('id',$proid)->update(['stock'=>Db::raw("stock-".intval($num)), 'sales'=>Db::raw("sales+".intval($num))]);

                // 创建待支付payorder
                $payparams = [];
                $payparams['tiedan_money'] = $tiedanPrice;
                $payorderid = \app\model\Payorder::createorder(aid,$bid_excel,$mid,'shop',$orderid,$ordernum,$orderdata['title'],$orderdata['totalprice'],0,0,$payparams);
                if ($orderdata['total_fuwu_price'] > 0) {
                    $payorderid_fuwu = \app\model\Payorder::createorder(aid,$bid_excel,$mid,'shop_fuwu',$orderid,'fw'.$ordernum,$orderdata['title'].t('运营服务费'),$orderdata['total_fuwu_price']);
                }

                // 后置处理
                \app\model\ShopOrder::after_create(aid,$orderid);


                //是否自动扣除会员余额支付
                $member_pay = $member['shoporderlr_auoto_pay']??0;
                $shop_pay = 0;
                $shop_fuwu_pay = 0;
                if( $member_pay){
                    if($tiedanPrice<=$member['tiedan_money']){
                        $rs = \app\common\Member::addmoney(aid,$mid,-$orderdata['totalprice'],'后台录入支付订单,订单号: '.$orderdata['ordernum'],0);
                        if($rs['status']==1){
                            $payorder = Db::name('payorder')->where('id',$payorderid)->find();
                            \app\custom\MemberCustom::dec_order_tiedan(aid,$payorder);
                            $shop_pay = 1;
                        }
                        if ($orderdata['total_fuwu_price'] > 0) {
                            $rs2 = \app\common\Member::addmoney(aid,$mid,-$orderdata['total_fuwu_price'],'后台录入支付订单'.t('运营服务费').',订单号: '.$orderdata['ordernum'],0);
                            if($rs2['status']==1){
                                $shop_fuwu_pay = 1;
                            }
                        }
                    }

                }

                if($shop_pay==1){
                    Db::name('payorder')->where('id',$payorderid)->update(['paytype'=> '余额支付','paytypeid'=>1,'status' =>1,'paytime' => time()]);
                    Db::name('shop_order')->where('id',$orderid)->update(['paytype'=> '余额支付','paytypeid'=>1,'status' =>1,'paytime' => time()]);
                    Db::name('shop_order_goods')->where('orderid',$orderid)->update(['status' =>1,'paytime' => time()]);
                    \app\model\Payorder::shop_pay($payorderid);
                }
                if($payorderid_fuwu && $shop_fuwu_pay==1){
                    Db::name('payorder')->where('id',$payorderid_fuwu)->update(['paytype'=> '余额支付','paytypeid'=>1,'status' =>1,'paytime' => time()]);
                    Db::name('shop_order')->where('id',$orderid)->update(['fuwu_price_status' =>1]);
                    \app\model\Payorder::shop_fuwu_pay($payorderid_fuwu);
                }

                \app\common\System::plog('Excel批量导入订单'.$orderid.'，订单号：'.$ordernum);

                $success++;
            }

            Db::commit();
            $msg = "导入完成：共{$total}条，成功{$success}条";
            if($fail > 0){
                $msg .= "，失败{$fail}条";
            }
            return json(['status'=>1,'msg'=>$msg,'data'=>['total'=>$total,'success'=>$success,'fail'=>$fail,'errors'=>$errors]]);
        }

    }

    //解析中国地址字符串为省/市/区/详细地址
    private function parseAddress($addressStr){
        if(getcustom('gufeng_waimao_custom')) {
            $result = ['province' => '', 'city' => '', 'district' => '', 'address' => $addressStr];
            if (empty($addressStr)) return $result;

            $remaining = $addressStr;

            // 匹配省级
            $provincePattern = '/^(.+?省|.+?自治区|上海市|北京市|天津市|重庆市)(?=.+)/u';
            if (preg_match($provincePattern, $remaining, $m)) {
                $result['province'] = $m[1];
                $remaining = substr($remaining, strlen($m[1]));
            }

            // 匹配市级
            $cityPattern = '/^(.+?市|.+?自治州|.+?地区|.+?盟)(?=.+)/u';
            if (preg_match($cityPattern, $remaining, $m)) {
                $result['city'] = $m[1];
                $remaining = substr($remaining, strlen($m[1]));
            }

            // 匹配区级
            $districtPattern = '/^(.+?区|.+?县|.+?镇|.+?旗)(?=.+)/u';
            if (preg_match($districtPattern, $remaining, $m)) {
                $result['district'] = $m[1];
                $remaining = substr($remaining, strlen($m[1]));
            }

            $result['address'] = trim($remaining);
            if (empty($result['address'])) {
                $result['address'] = $addressStr;
            }
            return $result;
        }
    }

    //配送方式文字映射到freight模板
    private function mapFreight($deliveryType){
        if(getcustom('gufeng_waimao_custom')) {
            $result = [
                'freight_id' => 0,
                'freight_price' => 0,
                'pstype' => 0,
                'freight_text' => '商家配送',
                'mdid' => 0,
            ];
            if (empty($deliveryType)) return $result;
            if(strpos($deliveryType, '快递')) $deliveryType = '快递';
            if(strpos($deliveryType, '自提')) $deliveryType = '自提';
            if(strpos($deliveryType, '同城配送')) $deliveryType = '同城配送';
            if(strpos($deliveryType, '门店配送')) $deliveryType = '门店配送';
            if(strpos($deliveryType, '自提')) $deliveryType = '自提';
            $pstypeMap = [
                '快递' => [0, 10],
                '自提' => [1],
                '同城配送' => [2],
                '门店配送' => [5],
            ];

            $pstypes = $pstypeMap[$deliveryType] ?? [0];

            // 查找匹配的freight模板
            foreach ($pstypes as $pt) {
                $freight = Db::name('freight')->where('aid', aid)->where('pstype', $pt)->find();
                if ($freight) {
                    $result['freight_id'] = $freight['id'];
                    $result['pstype'] = $freight['pstype'];
                    $result['freight_text'] = $freight['name'];
                    return $result;
                }
            }

            return $result;
        }
    }
}