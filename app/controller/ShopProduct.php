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
// | 商城-商品管理
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
use app\common\Wechat;
class ShopProduct extends Common
{
	//商品列表
    public function index(){
        $erpWdtOpen = 0;
        if(getcustom('erp_wangdiantong')){
            $erpWdtOpen = Db::name('wdt_sysset')->where('aid',aid)->value('status');
        }
		if(request()->isAjax()){
			$page = input('param.page')?:1;
			$limit = input('param.limit')?:10;
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'sort desc,id desc';
			}
			$where = array();
			$where[] = ['aid','=',aid];
			if(bid==0){
				$bid = input('param.bid');
				if(input('param.showallbusiness')){
					//显示全部
					if(!isset($bid)) $bid = 'all';
				}
				if($bid){
					if($bid == 'all'){
						$where[] = ['bid','>=',0];
					}else{
						$where[] = ['bid','=',$bid];
					}
				}elseif(input('param.showtype')==2){
					$where[] = ['bid','>',0];
					$where[] = ['linkid','=',0];
                    if(getcustom('user_auth_province')){
                        //管理员省市权限
                        $bids = \app\common\Business::get_auth_bids($this->user);
                        if($bids!='all'){
                            $where[] = ['bid','in',$bids];
                        }
                    }
                }elseif(input('param.showtype')=='all'){
                    $where[] = ['bid','>=',0];
				}elseif(input('param.showtype')==21){
					$where[] = ['bid','=',-1];
				}else{
					$where[] = ['bid','=',0];
				}
                if(getcustom('user_area_agent') && $this->user['isadmin']==3){
                    $areaBids = \app\common\Business::getUserAgentBids(aid,$this->user);
                    $where[] = ['bid','in',$areaBids];
                }

                //显示全部时查询商家
                if($bid == 'all' && input('param.bname')){
                    $where2 = [];
                    $where2[] = ['name','like','%'.input('param.bname').'%'];
                    $where2[] = ['aid','=',aid];
                    $bids = Db::name('business')->where($where2)->column('id');
                    if($bids){
                        $where[] = ['bid','in',$bids];
                    }else{
                        $where[] = ['id','=',0];
                    }
                }

                if(getcustom('admin_user_business_range')){
                	if($bid || input('param.showtype')==2 || input('param.showtype')=='all'){
                		if($bid){
                			$bshowtype = $bid == 'all'?'all':2;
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
			$where[] = ['douyin_product_id','=',''];
            if(getcustom('product_supply_chain')){
                //供应链选品单独显示
                $where[] = ['product_type','<>',7];
            }
            if(getcustom('extend_exchange_card_yuyue_send') || getcustom('extend_exchange_card_product_pickuptime')){
            	$producttype = input('param.producttype/s','');
                if($producttype !=''){
                    $where[] = ['product_type','=',$producttype];
                }
            }
            if(getcustom('extend_supply_center')){
            	$opttype = input('?param.opttype')?input('param.opttype'):'';
	            if($opttype == 'supplycenter' || $opttype == 'shop_add_stock'){
	                $where[] = ['source_type','=',0];
	            }
            }
			if(input('?param.ischecked') && input('param.ischecked')!=='') $where[] = ['ischecked','=',input('param.ischecked')];
			if(input('param.name')){
                $searchField = 'name';
                if(getcustom('product_keyword')){
                    $ProductKeywordAuth = true;
                    $admin_user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                    if($admin_user['auth_type'] !=1 ){
                        $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                        if(!in_array('ProductKeyword,ProductKeyword',$admin_auth)){
                            $ProductKeywordAuth = false;
                        }
                    }
                    if($ProductKeywordAuth){
                        $searchField .= "|keyword";
                    }
                }
                $where[] = ["{$searchField}",'like','%'.input('param.name').'%'];
                //$where[] = ['name','like','%'.$_GET['name'].'%'];
            }
			if(input('?param.status') && input('param.status')!==''){
				$status = input('param.status');
				$nowtime = time();
				$nowhm = date('H:i');
				if($status==1){
					$where[] = Db::raw("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=".$nowtime." and unix_timestamp(end_time)>=".$nowtime.") or (`status`=3 and ((start_hours<end_hours and start_hours<='".$nowhm."' and end_hours>='".$nowhm."') or (start_hours>=end_hours and (start_hours<='".$nowhm."' or end_hours>='".$nowhm."'))) )");
				}else{
					$where[] = Db::raw("`status`=0 or (`status`=2 and (unix_timestamp(start_time)>".$nowtime." or unix_timestamp(end_time)<".$nowtime.")) or (`status`=3 and ((start_hours<end_hours and (start_hours>'".$nowhm."' or end_hours<'".$nowhm."')) or (start_hours>=end_hours and (start_hours>'".$nowhm."' and end_hours<'".$nowhm."'))) )");
				}
			}
            if(input('?param.cid') && input('param.cid')!==''){
				$cid = input('param.cid');
				//子分类
				$clist = Db::name('shop_category')->where('aid',aid)->where('pid',$cid)->column('id');
				if($clist){
					$clist2 = Db::name('shop_category')->where('aid',aid)->where('pid','in',$clist)->column('id');
					$cCate = array_merge($clist, $clist2, [$cid]);
					if($cCate){
						$whereCid = [];
						foreach($cCate as $k => $c2){
							$whereCid[] = "find_in_set(".intval($c2).",cid)";
						}
						$where[] = Db::raw(implode(' or ',$whereCid));
					}
				} else {
					$where[] = Db::raw("find_in_set(".intval($cid).",cid)");
				}
			}
            if(input('?param.cid2') && input('param.cid2')!==''){
				$cid = input('param.cid2');
				//子分类
				$clist = Db::name('shop_category2')->where('aid',aid)->where('pid',$cid)->column('id');
				if($clist){
					$clist2 = Db::name('shop_category2')->where('aid',aid)->where('pid','in',$clist)->column('id');
					$cCate = array_merge($clist, $clist2, [$cid]);
					if($cCate){
						$whereCid = [];
						foreach($cCate as $k => $c2){
							$whereCid[] = "find_in_set(".intval($c2).",cid2)";
						}
						$where[] = Db::raw(implode(' or ',$whereCid));
					}
				} else {
					$where[] = Db::raw("find_in_set(".intval($cid).",cid2)");
				}
			}
			if(input('?param.gid') && input('param.gid')!=='') $where[] = Db::raw("find_in_set(".input('param.gid/d').",gid)");

			if(input('?param.wxvideo_status') && input('param.wxvideo_status')!==''){
				if(input('param.wxvideo_status') < 5){
					if(input('param.wxvideo_status') == 0){
						$where[] = ['wxvideo_product_id','=',''];
					}else{
						$where[] = ['wxvideo_edit_status','=',input('param.wxvideo_status')];
					}
				}else{
					$where[] = ['wxvideo_status','=',input('param.wxvideo_status')];
				}
			}

			if(getcustom('mendian_upgrade')){
				$mendian_upgrade_status = Db::name('admin')->where('id',aid)->value('mendian_upgrade_status');
	            if($mendian_upgrade_status == 1 && input('param.mdid')){
					$where[] = Db::raw("`bind_mendian_ids`='-1' or find_in_set(".input('param.mdid').",bind_mendian_ids)");
	            }
				
			}
            //供应商编号搜索
            if(getcustom('product_supplier')){
                if(input('param.supplier_number')){
                    $where[] = ['supplier_number','like','%'.input('param.supplier_number').'%'];
                }
            }
            if(getcustom('shop_product_code_search')){
                $code = trim(input('param.code'));
                if($code){
                    // 先转义反斜杠、再转义单引号、最后转义 LIKE 通配符，防止注入与通配符注入
                    $codeEsc = str_replace(['\\', "'", '%', '_'], ['\\\\', "\\'", '\\%', '\\_'], $code);
                    $codeWhere = "procode like '%".$codeEsc."%' OR barcode like '%".$codeEsc."%'";
                    $proids = Db::name('shop_guige')->where('aid',aid)->where('barcode|procode','like','%'.$code.'%')->column('proid');
                    if($proids){
                        $proids = implode(',',array_map('intval',array_unique($proids)));
                        $codeWhere .= " OR id in ({$proids})";
                    }
                    $where[] = Db::raw($codeWhere);
                }
            }
            if(getcustom('supply_zhenxin') || getcustom('supply_yongsheng') || getcustom('extend_supply_center')){
            	if(input('?param.sproid') && input('param.sproid')!=='') $where[] = ['sproid','=',input('param.sproid/d')];
                if(input('?param.source') && input('param.source')!==''){
                	$source = input('param.source');
                	if($source == 'self'){
                		$where[] = ['issource','=',0];
                	}else{
                		$where[] = ['issource','=',1];
                		$where[] = ['source','=',$source];
                	}
                }
                if(getcustom('extend_supply_center')){
                	if(input('?param.supplycenter') && input('param.supplycenter')!=='') $where[] = ['supplycenter','=',input('param.supplycenter')];
                }
            }
            if(input('param.proids'))$where[] = ['id','in',input('param.proids')];
            if(getcustom('deposit')){
                if(input('param.isdeposit')){
                    $where[] = ['deposit_status','=',input('param.isdeposit')];
                }
            }
			$count = 0 + Db::name('shop_product')->where($where)->count();
			$data = Db::name('shop_product')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			$cdata = Db::name('shop_category')->where('aid',aid)->column('name','id');
			if(bid > 0){
				$cdata2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->order('sort desc,id')->column('name','id');
			}
            $iscustomoption = 0;
			if(getcustom('business_copy_product')){
                $iscustomoption  = 1;
            }
            if(getcustom('shop_wifiprint_area')){
                 $wifiareaid = input('param.wifiareaid');
                $selectproids_arr = [];
                 if($wifiareaid){
                     $selectproids_arr=Db::name('shop_product')->where('aid',aid)->where('bid',bid)->where('wifiprint_area_id',$wifiareaid)->column('id');
                 }
            }
			foreach($data as $k=>$v){
				$gglist = [];
				if(getcustom('extend_supply_center')){
                    //处理选品中心
                    if($v['source'] && $v['source'] == 'supply_center' ){
                        $dealres = \app\custom\SupplyCenter::dealSupplyCenterProduct2(aid,$v,'shop');
                        $data[$k] = $v = $dealres['product'];
                        $gglist = $dealres['gglist'];
                    }
                    if($v['supplycenter']){
                        $data[$k]['center_product'] = $v['center_product'] = Db::name('supply_center_product')->where('proid',$v['id'])->where('source','system')->where('protype','shop')->where('aid',1)->find();
                    }
                }
                if(!$gglist){
                    $gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$v['id'])->select()->toArray();
                }
                //实付有待审核数据
                $auditdCount = Db::name('shop_product_audit')->where('id',$v['id'])->where('ischecked',0)->count();
                $data[$k]['auditdCount'] = $auditdCount;
				$ggdata = array();
				foreach($gglist as $gg){
					if($gg['stock']<$gg['stock_warning']){
						if(getcustom('product_stock_warning')){
							$ggdata[] = $gg['name'].' × '.$gg['stock'] .'<button class="layui-btn layui-btn-xs layui-btn-disabled" style="color:#333">￥'.$gg['sell_price'].'</button><font color="red"> (库存不足)</font>';
						}
					}else{
						$ggdata[] = $gg['name'].' × '.$gg['stock'] .' <button class="layui-btn layui-btn-xs layui-btn-disabled" style="color:#333">￥'.$gg['sell_price'].'</button>';
					}
				}
                $v['cid'] = !empty($v['cid'])?explode(',',$v['cid']):[];
                $data[$k]['cname'] = null;
                if ($v['cid']) {
                    foreach ($v['cid'] as $cid) {
                        if($data[$k]['cname'])
                            $data[$k]['cname'] .= ' ' . $cdata[$cid];
                        else
                            $data[$k]['cname'] .= $cdata[$cid];
                    }
                }
				if($v['bid'] > 0){
					$v['cid2'] = !empty($v['cid2'])?explode(',',$v['cid2']):[];
					$data[$k]['cname2'] = null;
					if ($v['cid2']) {
						foreach ($v['cid2'] as $cid) {
							if($data[$k]['cname2'])
								$data[$k]['cname2'] .= ' ' . $cdata2[$cid];
							else
								$data[$k]['cname2'] .= $cdata2[$cid];
						}
					}
					$data[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('name');
				}else{
					$data[$k]['cname2'] = '';
					$data[$k]['bname'] = '平台自营';
				}
				$data[$k]['ggdata'] = implode('<br>',$ggdata);
				$sales_num = Db::name('shop_order_goods')->where('aid',aid)->where('proid',$v['id'])->where('status','in','1,2,3')->sum('num');
				$refund_num = Db::name('shop_refund_order_goods')
                    ->alias('rg')
                    ->join('shop_refund_order ro','rg.refund_orderid=ro.id')
                    ->join('shop_order o','ro.orderid=o.id')
                    ->where('o.status','in','1,2,3')->where('ro.isrefundstock',1)
                    ->where('rg.aid',aid)->where('rg.proid',$v['id'])->where('ro.refund_status',2)->sum('rg.refund_num');

                //统计已发货已完成状态订单，仅退款不给增加库存的数量
				$no_refund_stock = Db::name('shop_refund_order_goods')
                    ->alias('rg')
                    ->join('shop_refund_order ro','rg.refund_orderid=ro.id')
                    ->join('shop_order o','ro.orderid=o.id')->where('o.status',4)->where('ro.isrefundstock',0)
                    ->where('rg.aid',aid)->where('rg.proid',$v['id'])->where('ro.refund_status',2)->sum('rg.refund_num');
                $realsalenum = $sales_num - $refund_num + $no_refund_stock;
				$data[$k]['realsalenum'] = $realsalenum>0?$realsalenum:0;
				if($v['status']==2){ //设置上架时间
					if(strtotime($v['start_time']) <= time() && strtotime($v['end_time']) >= time()){
						$data[$k]['status'] = 1;
					}else{
						$data[$k]['status'] = 0;
					}
				}
				if($v['status']==3){ //设置上架周期
					$start_time = strtotime(date('Y-m-d '.$v['start_hours']));
					$end_time = strtotime(date('Y-m-d '.$v['end_hours']));
					if(($start_time < $end_time && $start_time <= time() && $end_time >= time()) || ($start_time >= $end_time && ($start_time <= time() || $end_time >= time()))){
						$data[$k]['status'] = 1;
					}else{
						$data[$k]['status'] = 0;
					}
				}
				if($v['bid'] == -1) $data[$k]['sort'] = $v['sort'] - 1000000;
                $data[$k]['iscustomoption'] = $iscustomoption;
				if(getcustom('price_dollar')){
					$sysset = getShopSet(aid,'aid,usdrate');
					$data[$k]['usdprice'] = $sysset['usdrate']>0 ? round($v['sell_price']/$sysset['usdrate'],2) : '';
				}
				if(getcustom('shop_product_certificate')){
				    //组合buy的参数，给chooseurl选择使用
                    $guigeid = Db::name('shop_guige')->where('aid',aid)->where('proid',$v['id'])->order('id asc')->value('id');
                    $data[$k]['prodata'] = $v['id'].','.$guigeid.',1';
                }
                if(getcustom('product_supplier_admin')){
                    $supplier_name = '';
                    if($v['supplier_id']){
                        $supplier_name = Db::name('product_supplier')->where('id',$v['supplier_id'])->where('aid',aid)->value('name');
                    }
                    $data[$k]['supplier_name'] = $supplier_name;
                }
                if(getcustom('supply_yongsheng')){
                	$sproduct_status = '';
                	if($v['sproid'] && $v['source'] == 'supply_yongsheng'){
                		//查询商品状态
                		$sproduct = Db::name('supply_yongsheng_product')->where('goodsId',$v['sproid'])->where('aid',aid)->field('id,goodsId,state')->find();

                		if(!$sproduct){
                			$sproduct_status = '供应商品列表不存在此商品';
                			$up = Db::name('shop_product')->where('id',$v['id'])->update(['status'=>0]);
        					if($up){
        						$data[$k]['status'] = 0;
        					}
                		}else{
                			if($sproduct['state'] != 1){
                				$sproduct_status = '供应商品已下架';
                				if($v['status'] != 0){
                					$up = Db::name('shop_product')->where('id',$v['goodsId'])->update(['status'=>0]);
                					if($up){
                						$data[$k]['status'] = 0;
                					}
                				}
                			}
                		}
                	}
                	$data[$k]['sproduct_status'] = $sproduct_status;
		        }
                if(getcustom('shop_wifiprint_area')){
                    if (in_array($v['id'], $selectproids_arr)) {
                        $data[$k]['LAY_CHECKED']= true;
                    }
                }
                $data[$k]['join_activity'] = $this->matchProductActivity($v,input('param.showtype')); //匹配商品参与营销活动
			}
			$page_total = ceil($count/$limit);
			$page = [
                    'current' => (int)$page,
                    'limit' => (int)$limit,
                    'pages' => $page_total,
                    'total' => $count,
                ];
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'page'=>$page]);
		}
		//分类
		$clist = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',0)->order('sort desc,id')->select()->toArray();
		foreach($clist as $k=>$v){
            $child = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
            foreach($child as $k2=>$v2){
                $child2 = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
                $child[$k2]['child'] = $child2;
            }
            $clist[$k]['child'] = $child;
		}
		if(bid > 0){
			//商家的商品分类
			$clist2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray();
			foreach($clist2 as $k=>$v){
				$clist2[$k]['child'] = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
			}
			View::assign('clist2',$clist2);
		}
		//分组
		$glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();
		View::assign('clist',$clist);
		View::assign('glist',$glist);

		$fromwxvideo = input('param.fromwxvideo')==1?true:false;
		View::assign('fromwxvideo',$fromwxvideo);
		
		if($fromwxvideo){
			$rs = curl_post('https://api.weixin.qq.com/shop/account/get_brand_list?access_token='.Wechat::access_token(aid,'wx'),'{}');
			$rs = json_decode($rs,true);
			$brand_list = $rs['data'];
		}else{
			$brand_list = [];
		}

		if(session('BST_ID')){
			$userlist = Db::name('admin_user')->field('id,aid,un')->where('id','<>',$this->user['id'])->where('bid',0)->where('isadmin',1)->select()->toArray();
			View::assign('cancopy',true);
		}else{
			$userlist = [];
			View::assign('cancopy',false);
		}

        if (getcustom('admin_user_group')){
            $groupArr = Db::name('admin_group')->order('sort desc,id desc')->column('name','id');
            View::assign('groupArr',$groupArr);
        }
	
		$default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
		$levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
        
		View::assign('levellist',$levellist);
		$brand_list[] = ['brand_id'=>2100000000,'brand_wording'=>'无品牌'];
		View::assign('brand_list',$brand_list);
		View::assign('userlist',$userlist);
		View::assign('admin',$this->admin);
		$add_product = 1;//允许添加商品
        $status_product = 1;//允许上下架商品
        $stock_product = 1;//允许修改商品库存
		if(getcustom('product_sync_business')){
            //商家信息
            $business_lists = Db::name('business')->where('aid',aid)->where('sync_plate_product',1)->select()->toArray();
            View::assign('business_lists',$business_lists);
            if(bid>0){
                $bunsiness = Db::name('business')->where('aid',aid)->where('id',bid)->find();
                $add_product = $bunsiness['add_product'];//允许添加商品
                $status_product = $bunsiness['status_plate_product'];//允许上下架商品
                $stock_product = $bunsiness['stock_plate_product'];//允许修改商品库存
            }
        }
        View::assign('add_product',$add_product);
        View::assign('status_product',$status_product);
        View::assign('stock_product',$stock_product);
        View::assign('erpWdtOpen',$erpWdtOpen);
        View::assign('bid',bid);

        if(input('param.showtype') ==2){
        	$bwhere = [];
			$bwhere[] = ['aid','=',aid];
			if(getcustom('admin_user_business_range')){
            	if(bid == 0){
            		//管理商户范围
	                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user,2);
	                if($limitbids) $bwhere[] = ['id','in',$limitbids];
            	}
            }
            $business_list = Db::name('business')->where($bwhere)->field('id,name')->select()->toArray();
            View::assign('business_list',$business_list);
        }
        if(getcustom('supply_yongsheng')){
			//永盛商品
			$yongshengname = '永盛';
            if($this->sysset_webinfo){
                $yongshengname = $this->sysset_webinfo['ysname']??'永盛';
            }
            View::assign('yongshengname',$yongshengname);
        }
        if(getcustom('supply_zhenxin')){
			//甄新汇选商品
			$zhenxinname = '甄新汇选';
            if($this->sysset_webinfo){
                $zhenxinname = $this->sysset_webinfo['ysname']??'甄新汇选';
            }
            View::assign('zhenxinname',$zhenxinname);
        }

        $score_weishu_status = getcustom('score_weishu');
        if(getcustom('shop_product_batch_set')){
            $plxg_jf = '，若结果为小数会向上取整';
            //积分小数点
            $score_weishu = 0;
            if($score_weishu_status){
                $score_weishu = $this->adminSet['score_weishu']??0;
                if($score_weishu> 0){
                    $plxg_jf = '，计算结果会向上取整保留'.$score_weishu.'位小数';
                }
            }
            View::assign('plxg_jf',$plxg_jf);
        }

        View::assign('showtype',input('param.showtype'));
		return View::fetch();
    }
	//编辑商品
	public function edit(){
		$source_type = 0;//来源类型 -1来自企叮咚 0：默认类型 1：来自同类';

        //显示审核商品数据
        $show_audit = input('show_audit')?:0;
        $product_table = $show_audit ? 'shop_product_audit' : 'shop_product';
        $guige_table = $show_audit ? 'shop_guige_audit' : 'shop_guige';

		if(input('param.id')){
			$info = Db::name($product_table)->where('aid',aid)->where('id',input('param.id/d'))->find();
			if(!$info) showmsg('商品不存在');
			if(bid != 0 && $info['bid']!=bid) showmsg('无权限操作');
			if(bid != 0 && $info['linkid']!=0 && !getcustom('business_copy_product')) showmsg('无权限操作');
            $edit_audit = input('edit_audit/d');
            $bid_product_check = (bid > 0 && ($info['ischecked'] == 0 || $edit_audit == 1));
            if($bid_product_check){
                //多商户商品列表 显示提交审核商品内容(20260908添加：通过商品审核列表编辑是编辑上一次内容，通过商品列表编辑是编辑当前商品信息内容)
                $where_audit = [];
                $where_audit[] = ['aid','=',aid];
                $where_audit[] = ['id','=',$info['id']];
                if(!$edit_audit){
                    $where_audit[] = ['ischecked','in',[0,1,2]];
                }
                $product_audit = Db::name('shop_product_audit')->where($where_audit)->find();
                if($product_audit) $info = $product_audit;
            }
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $info['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($info['bid'],$limitbids)) showmsg('无可操作的商品');
		            }
				}
            }
            $score_weishu = 0;
            if(getcustom('score_weishu')){
                $score_weishu = $this->score_weishu;
            }
            if(getcustom('reward_business_score')){
                $info['reward_business_score'] = dd_money_format($info['reward_business_score'],$score_weishu);
            }
            if(getcustom('extend_supply_center')){
            	$source_type = $info['source_type'];
                if($info['source'] && $info['source'] == 'supply_center' && $source_type != -1){
                     showmsg('该商品不支持编辑');
                }
                //处理选品中心
                if($info['source'] && $info['source'] == 'supply_center' ){
                    $dealres = \app\custom\SupplyCenter::dealSupplyCenterProduct2(aid,$info,'shop');
                    $info = $dealres['product'];
                }
            }
          
		}else{
            $info['member_level_discount_status'] = -1;
        }

		$usdrate = '0';
		if(getcustom('price_dollar')){
			$sysset = getShopSet(aid,'aid,usdrate');
			$usdrate = $sysset['usdrate']>0 ? $sysset['usdrate'] : 0;
			View::assign('usdrate',$usdrate);
		}

        $score_weishu = 0;
        if(getcustom('score_weishu')){
            $score_weishu = $this->score_weishu;
        }
		//多规格
		$newgglist = array();
		if($info){
            $info['givescore'] = dd_money_format($info['givescore'],$score_weishu);
            $gglist = [];
            if(!$source_type){
                if(isset($bid_product_check) && $bid_product_check){
                    $gglist = Db::name('shop_guige_audit')->where('aid',aid)->where('proid',$info['id'])->select()->toArray();
                    if(empty($gglist)){
                        $gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$info['id'])->select()->toArray();
                    }
                }else{
                    $gglist = Db::name($guige_table)->where('aid',aid)->where('proid',$info['id'])->select()->toArray();
                }
				foreach($gglist as $k=>$v){
					if(getcustom('price_dollar') && $usdrate>0){
						$v['usdprice'] = round($v['sell_price']/$usdrate,2);
					}
	                if(getcustom('product_service_fee')){
	                    $v['service_fee_data'] = json_decode($v['service_fee_data']);
	                }
					$v['lvprice_data'] = json_decode($v['lvprice_data']);
	                $v['givescore'] = dd_money_format($v['givescore'],$score_weishu);
	                $caneditstock = 1;
	                if(getcustom('erp_wangdiantong') && $v['wdt_status']==1){
	                    $caneditstock = 0;
	                }
	                if(getcustom('freeze_money')){
	                    $v['freezemoney_price_data'] = json_decode($v['freezemoney_price_data'],true);
	                }
	                $v['caneditstock'] = $caneditstock;
	                if(getcustom('gufeng_waimao_custom')){
	                    if($v['product_reach_days']>0) $v['product_reach_days'] = date("Y-m-d",$v['product_reach_days']);
	                }
					if($v['ks']!==null){
						$newgglist[$v['ks']] = $v;
					}else{
						Db::name('shop_guige')->where('aid',aid)->where('id',$v['id'])->update(['ks'=>$k]);
						$newgglist[$k] = $v;
					}
	                $gglist[$k]['givescore'] = $v['givescore'];
				}
			}
            $commissiondata3 = json_decode($info['commissiondata3'],true);
			foreach($commissiondata3 as $levelid=>$commission){
                $commissiondata3[$levelid]['commission1'] = dd_money_format($commission['commission1'],$score_weishu);
                $commissiondata3[$levelid]['commission2'] = dd_money_format($commission['commission2'],$score_weishu);
            }
            $info['commissiondata3'] = jsonEncode($commissiondata3);
		}
		//分类
		$clist = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$child = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
			foreach($child as $k2=>$v2){
				$child2 = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
				$child[$k2]['child'] = $child2;
			}
			$clist[$k]['child'] = $child;
		}
		if(bid > 0){
			//商家的分类
			$clist2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
			foreach($clist2 as $k=>$v){
				$child = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
				foreach($child as $k2=>$v2){
					$child2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
					$child[$k2]['child'] = $child2;
				}
				$clist2[$k]['child'] = $child;
			}
		}
		//分组
		$glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();
		$freightdata = array();
		if($info && $info['freightdata']){
			$freightdata = Db::name('freight')->where('aid',aid)->where('id','in',$info['freightdata'])->order('sort desc,id')->select()->toArray();
		}

		$weightdata = array();
		if(getcustom('weight_template')){
			if($info && $info['weightdata']){
				$weightdata = Db::name('shop_weight_template')->where('aid',aid)->where('id','in',$info['weightdata'])->order('sort desc,id')->select()->toArray();
			}
		}

		$bset = getBusinessSysset(aid);
		//分成结算类型
        $sysset = $this->adminSet;
        if($sysset['fxjiesuantype'] == 1) {
            $jiesuantypeDesc = '成交价';
        }elseif($sysset['fxjiesuantype'] == 2) {
            $jiesuantypeDesc = '销售利润';
        } else {
            $jiesuantypeDesc = '销售价';
        }

		if($info['showtj'] != '') $info['showtj'] = explode(',',$info['showtj']);//0 关注用户
		if($info['gettj'] != '') $info['gettj'] = explode(',',$info['gettj']);
        if($info['cid']) $info['cid'] = explode(',',$info['cid']);
        if($info['cid2']) $info['cid2'] = explode(',',$info['cid2']);
        if($info['commission_mid'])  $info['commission_mid'] = $info['commission_mid'] ? json_decode($info['commission_mid'],true) : [];
		if($info['bid'] == -1) $info['sort'] = $info['sort'] - 1000000;
        $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
        if(getcustom('plug_businessqr') && bid != 0) {
            $aglevellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('show_business',1)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
            $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('show_business',1)->order('sort,id')->select()->toArray();
        } else {
            $aglevellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
            $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
        }
		$gdlevellist = [];
		$teamlevellist = [];
        if(getcustom('product_yeji_level')){
            if($info['yeji_level'] != '') $info['yeji_level'] = explode(',',$info['yeji_level']);
        }
		if($info['id']){
			$fuwulist = Db::name('shop_fuwu')->where('aid',aid)->where('bid',$info['bid'])->order('sort desc,id')->select()->toArray();
		}else{
			$fuwulist = Db::name('shop_fuwu')->where('aid',aid)->where('bid',bid)->order('sort desc,id')->select()->toArray();
		}
        if(getcustom('product_bind_mendian')){
			$whereb = [];
			$whereb[] = ['aid','=',aid];
			$whereb[] = ['status','=',1];
			$bindBid = bid;
			if($info && $info['bid']!=bid){
				$bindBid = $info['bid'];
			}
			if(getcustom('business_platform_auth')){
				if($bindBid===0){
					$business = Db::name('business')->where('aid',aid)->where('isplatform_auth',1)->where('status',1)->column('id');		
					array_push($business,$bindBid);
					$whereb[] = ['bid','in',$business];
				}else{
					$whereb[] = ['bid','=',$bindBid];
				}
			}else{
				$whereb[] = ['bid','=',$bindBid];
			}
		
            $mendianlist = Db::name('mendian')->where($whereb)->order('bid')->select()->toArray();
            View::assign('mendianlist',$mendianlist);
        }

        if(getcustom('product_pingce')){
            if($info['pingce_report'] != '') $info['pingce_report'] = explode(',',$info['pingce_report']);
        }

		//商品参数
		$parambid = bid;
        if($info && $info['bid']>0){
            $parambid = $info['bid'];
        }
		if((getcustom('business_useplatmendian') || getcustom('business_useplatshopparam')) && $parambid > 0){
			$bset = getBusinessSysset(aid);
			if($bset['business_useplatshopparam'] == 1){
				$parambid = 0;
			}
		}
        $whereParam = [];
        $whereParam[] = ['aid','=',aid];
        $whereParam[] = ['status','=',1];
        if($info['cid']){
            $whereCid = [];
            foreach($info['cid'] as $k => $c2){
                if($c2 == '') continue;
                $whereCid[] = "find_in_set(".intval($c2).",cid)";
            }
            if($whereCid){
				if((getcustom('business_showplatparam') || getcustom('business_useplatmendian') || getcustom('business_useplatshopparam')) && $parambid > 0){
					$whereParam[] = Db::raw("(bid=0 and (".implode(' or ',$whereCid).")) or (bid=".intval($parambid)." and (".implode(' or ',$whereCid). " or cid =''))");
				}else{
					$whereParam[] = ['bid','=',$parambid];
					$whereParam[] = Db::raw(implode(' or ',$whereCid). " or cid =''");
				}
            }else{
				$whereParam[] = ['bid','=',$parambid];
                $whereParam[] = Db::raw("cid =''");
			}
        }else{
			$whereParam[] = ['bid','=',$parambid];
            $whereParam[] = Db::raw(" cid =''");
        }
		$paramList = Db::name('shop_param')->where($whereParam)->order('sort desc,id')->select()->toArray();
//        dd($paramList);
		View::assign('paramList',$paramList);
	

		$paramdata = $info['paramdata'] ? json_decode($info['paramdata'],true) : [];
//        dd($paramdata);
        $auth = [];
        $info['paramdata'] = str_ireplace("'", "\'", $info['paramdata']);
        if(getcustom('member_realname_verify')){
            $info['limittj'] = explode(',',$info['limittj']);
        }
        if(getcustom('member_realname_verify')){
            $member_realname_set = Db::name('member_realname_set')->where('aid',aid)->find();
            View::assign('member_realname_set',$member_realname_set);
        }
        if(getcustom('member_levelup_givechild')){
            $team_levelup_data = json_decode($info['team_levelup_data'],true);
            View::assign('team_levelup_data',$team_levelup_data);
        }
        if(getcustom('product_brand')){
            $brandlist = Db::name('shop_brand')->where('aid',aid)->where('status',1)->order('sort desc,id')->select()->toArray();
            View::assign('brandlist',$brandlist);
        }
        $requiredField = [];
        /*if(getcustom('erp_wangdiantong')){
            $requiredField[] = 'procode';
            $requiredField[] = 'barcode';
        }*/
        
        if(getcustom('product_brand')){
            $info['brand_id'] = $info['brand_id'];
        }
        if(getcustom('shopbuy_give_coupon')){
			$shopbuy_give_coupon = json_decode($info['shopbuy_give_coupon'],true);
			foreach($shopbuy_give_coupon as $k=>$g){
				$level = Db::name('coupon')->field('id,name')->where('aid',aid)->where('id', $g['coupon_id'])->find();
				$shopbuy_give_coupon[$k]['name'] = $level['name'];
				$shopbuy_give_coupon[$k]['coupon_num'] = $g['coupon_num'];
			}
			View::assign('shopbuy_give_coupon',$shopbuy_give_coupon);     
			if($info['coupon_gettj'] != '') $info['coupon_gettj'] = explode(',',$info['coupon_gettj']);
		}
        if(getcustom('shop_product_certificate')){
            $form_name = Db::name('form')->where('aid',aid)->where('id',$info['form_id'])->value('name');
            $info['form_name'] = $form_name??'';
        }
        if(getcustom('supply_yongsheng')){
        	//永盛供应链
        	if(!$info || !$info['id']){
        		$sproid = input('?param.sproid')?input('param.sproid/d'):0;
        		$source = input('?param.source')?input('param.source'):'';
        		if($sproid && $source == 'supply_yongsheng'){
        			$editshop= \app\custom\SupplyYongsheng::editshop(aid,bid,$sproid,$info);
        			$info = $editshop['info'];
        			$newgglist = $editshop['newgglist'];
        		}
        	}
			//永盛商品
			$yongshengname = '永盛';
            if($this->sysset_webinfo){
                $yongshengname = $this->sysset_webinfo['ysname']??'永盛';
            }
            View::assign('yongshengname',$yongshengname);
        }
        if(getcustom('supply_zhenxin')){
			//甄新汇选商品
			$zhenxinname = '甄新汇选';
            if($this->sysset_webinfo){
                $zhenxinname = $this->sysset_webinfo['ysname']??'甄新汇选';
            }
            View::assign('zhenxinname',$zhenxinname);
        }
        if(getcustom('deposit')){
            if($info['deposit_id']){
                $deposit = Db::name('deposit')->where('aid',aid)->where('bid',bid)->where('id',$info['deposit_id'])->field('name,money')->find();

                $info['deposit_name'] = $deposit['name'].'* 1 *'.$deposit['money'].'元'??'';
            }
        }
        if(getcustom('product_presell')){
        	$presellAuth = false;
            if( $this->auth_data == 'all' || in_array('ProductPresellAuth',$this->auth_data)){
                $presellAuth = true;
            }
            if($presellAuth){
            	if(bid){
	        		$presell = Db::name('business')->where('id',bid)->value('presell');
	        		$presellAuth = $presell??false;
	        	}else{
	        		$presell = getShopSet(aid,'presell');
	        		$presellAuth = $presell??false;
	        	}
            }
        	
        	if($info['presell_start_time']) $info['presell_start_time'] = date("Y-m-d H:i:s",$info['presell_start_time']);
        	if($info['presell_end_time']) $info['presell_end_time'] = date("Y-m-d H:i:s",$info['presell_end_time']);
        	if($info['presell_payday']) $info['presell_payday'] = date("Y-m-d H:i:s",$info['presell_payday']);
        	if($info['presell_payday2']) $info['presell_payday2'] = date("Y-m-d H:i:s",$info['presell_payday2']);
        	View::assign('presellAuth',$presellAuth);
        }
        if(getcustom('gufeng_waimao_custom')){
            if($info['product_reach_days']) $info['product_reach_days'] = date("Y-m-d",$info['product_reach_days']);
        }
		View::assign('requiredField',$requiredField);
		View::assign('fuwulist',$fuwulist);
		View::assign('aglevellist',$aglevellist);
		View::assign('levellist',$levellist);
		View::assign('gdlevellist',$gdlevellist);
		View::assign('info',$info);
		View::assign('newgglist',$newgglist);
		View::assign('clist',$clist);
		View::assign('clist2',$clist2);
		View::assign('glist',$glist);
		View::assign('freightdata',$freightdata);
		View::assign('bset',$bset);
        View::assign('jiesuantypeDesc',$jiesuantypeDesc);
		View::assign('paramdata',$paramdata);
		$fromwxvideo = input('param.fromwxvideo')==1?true:false;
		
		if($fromwxvideo){
			$rs = curl_post('https://api.weixin.qq.com/shop/account/get_brand_list?access_token='.Wechat::access_token(aid,'wx'),'{}');
			$rs = json_decode($rs,true);
			$brand_list = $rs['data'];
		}else{
			$brand_list = [];
		}
		$brand_list[] = ['brand_id'=>2100000000,'brand_wording'=>'无品牌'];
		View::assign('brand_list',$brand_list);
		View::assign('fromwxvideo',$fromwxvideo);

        if(getcustom('pay_yuanbao')) {
            $yuanbao_money_ratio = 0;
            $sysset = $this->adminSet;
            if($sysset){
                $yuanbao_money_ratio = $sysset['yuanbao_money_ratio'];
            }
            View::assign('yuanbao_money_ratio',$yuanbao_money_ratio);
        }
        if(getcustom('diy_light')){
            if($this->auth_data == 'all' || in_array('Backstage/diylight',$this->auth_data)){
                $set = Db::name('diylight_set')->where('aid',aid)->find();
                if($set['status'] == 1){
                    $auth['diy_light'] = true;
                }
            }
        }

        View::assign('auth',$auth);
		
		$business_selfscore = 0;
		if((getcustom('business_selfscore') || getcustom('business_score_jiesuan')) && bid > 0){
			$bset = getBusinessSysset(aid);
			$business_selfscore = $bset['business_selfscore'];
		}

        View::assign('business_selfscore',$business_selfscore);

        if(getcustom('buybutton_custom')){
			$buybtn_status = $this->admin['buybtn_status']?$this->admin['buybtn_status']:0;
			if($buybtn_status && bid !=0){
				$buybtn_status = 0;
				$business = Db::name('business')->where('aid',aid)->where('id',bid)->field('id,buybtn_status')->find();
				if($business && $business['buybtn_status'] ==1){
					$buybtn_status = 1;
				}
			}
			View::assign('buybtn_status',$buybtn_status);
		}
        if(getcustom('addcart_button_custom')){
            $addcart_button_custom_status = 0;
            if($this->auth_data == 'all' || in_array('ShopProduct/addcart_button_custom',$this->auth_data)){
                $addcart_button_custom_status = 1;
            }
            View::assign('addcart_button_custom_status',$addcart_button_custom_status);
        }
		if(getcustom('weight_template')){
			View::assign('weightdata',$weightdata);
		}
		if(getcustom('product_memberlevel_limit')){
			$levellimitdata = json_decode($info['levellimitdata'],true);
			foreach($levellimitdata as $k=>$g){
				$level = Db::name('member_level')->field('id,name')->where('aid',aid)->where('id', $g['level_id'])->find();
				$levellimitdata[$k]['name'] = $level['name'];
				$levellimitdata[$k]['days'] = $g['days'];
				$levellimitdata[$k]['limitnum'] = $g['limitnum'];
			}
			View::assign('levellimitdata',$levellimitdata);      
		}

        if(getcustom('commission_butie')){
            $commissionbutie = json_decode($info['commissionbutie'],true);
            $commissionbutie2 = json_decode($info['commissionbutie2'],true);

            View::assign('commissionbutie',$commissionbutie);
            View::assign('commissionbutie2',$commissionbutie2);
        }
		$showmendian_upgrade = false;
		if(getcustom('mendian_upgrade')){
			$admin =  Db::name('admin')->field('mendian_upgrade_status')->where('id',aid)->find();
			if($admin['mendian_upgrade_status']==1){
				$showmendian_upgrade = true;
				$mendianlevellist =  Db::name('mendian_level')->field('id,name')->where('aid',aid)->select()->toArray();
				View::assign('mendianlevellist',$mendianlevellist);
				View::assign('showmendian_upgrade',$showmendian_upgrade);
			}
		}
        if(getcustom('member_level_parent_not_commission')){
            $parent_not_commission_json = $info['parent_not_commission_json']?json_decode($info['parent_not_commission_json'],true):$info['parent_not_commission_json'];
            View::assign('parent_not_commission_json',$parent_not_commission_json);
        }
		//是否开启佣金上限
		$member_commission_max = 0;
		if(getcustom('member_commission_max')){
            if($sysset['member_commission_max']){
                $member_commission_max = 1;
            }
            if(bid>0){
                $member_commission_max = Db::name('business')->where('aid',aid)->where('id',bid)->value('product_commission_max');
            }
        }
		View::assign('member_commission_max',$member_commission_max);
		if(getcustom('shop_label')){
			//分类
			$labels = Db::name('shop_label')->Field('id,name')->where('aid',aid)->order('sort desc,id desc')->select()->toArray();
			View::assign('labels',$labels);
		}

		$canaddgg      = true;//是否能添加规格
		$canrefreshgg  = true;//是否能刷新规格
		$canaddfreight = true;//是否能添加模板
		if(getcustom('supply_zhenxin')){
			$iszhenxin = false;
			//甄新汇选端商品规格不能随意变动
			if($info['sproid']>0 && $info['source'] == 'supply_zhenxin'){
				$iszhenxin = true;
				$canaddgg  = false;
				$canaddfreight = false;
			}
			View::assign('iszhenxin',$iszhenxin);
		}
		if(getcustom('supply_yongsheng')){
        	if(!$info || !$info['id']){
        		if($sproid && $source == 'supply_yongsheng'){
        			$canaddgg = $canrefreshgg  = false;
        		}
        	}else{
        		if($info['sproid']>0 &&$info['source'] == 'supply_yongsheng'){
        			$canaddgg = $canrefreshgg   = false;
        		}
        	}
        }
		View::assign('canaddgg',$canaddgg);
		View::assign('canaddfreight',$canaddfreight);

        if(getcustom('member_goldmoney_silvermoney')){
            $ShopSendGoldmoney   = false;//赠送金值权限
            $ShopSendSilvermoney = false;//赠送银值权限
            if(!bid){
                if($this->auth_data == 'all' || in_array('ShopSendGoldmoney',$this->auth_data)){
                    $ShopSendGoldmoney  = true;
                }
                
                if($this->auth_data == 'all' || in_array('ShopSendSilvermoney',$this->auth_data)){
                    $ShopSendSilvermoney = true;
                }
            }
            View::assign('ShopSendGoldmoney',$ShopSendGoldmoney);
            View::assign('ShopSendSilvermoney',$ShopSendSilvermoney);
        }
        View::assign('product_quanyi_return',getcustom('product_quanyi_return'));

        if (getcustom('shop_product_jialiao')){
            $jialiao = Db::name('shop_product_jialiao')->where('proid',$info['id'])->select()->toArray();
            View::assign('jialiao',$jialiao);
        }
        if (getcustom('product_deposit_mode')){
            $product_deposit_mode = getShopSet(aid,'product_deposit_mode');
            View::assign('product_deposit_mode',$product_deposit_mode);
        }

        if(getcustom('shop_product_commission_memberset')){
            $ShopProductCommissionMemberSet = false;
            //查询权限组
            $admin_user = $admin_user??[];
            if(!$admin_user){
                $admin_user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            }
            if($admin_user['auth_type'] == 1){
                $ShopProductCommissionMemberSet = true;
            }else{
                $admin_auth = json_decode($admin_user['auth_data'],true);
                if(in_array('ShopProductCommissionMemberSet,ShopProductCommissionMemberSet',$admin_auth)){
                    $ShopProductCommissionMemberSet = true;
                }
            }
            View::assign('ShopProductCommissionMemberSet',$ShopProductCommissionMemberSet);
        }
        View::assign('canrefreshgg',$canrefreshgg);

        if(getcustom('payaftertourl')){
        	$showtourl = true;//是否展示支付后跳转
	        if(getcustom('system_admin_payaftertourl_set')){
	            //平台统一设置的支付跳转
	            $payaftertourlSet = getSysset('payaftertourl_set');
	            if($payaftertourlSet && $payaftertourlSet['status'] == 1) $showtourl = false;
	        }
	        View::assign('showtourl',$showtourl);
        }
        View::assign('per_limit_buy',getcustom('product_per_limit_buy'));


        if(getcustom('shopcart_set_recommend_product')){
            $shop_sysset = getShopSet(aid,'aid,gwctj');
            if($shop_sysset['gwctj'] == 2){
                View::assign('shopcart_set_recommend_product',true);
            }
        }
        if(getcustom('extend_supply_center')){
        	$setvalue = '';
            //查询默认设置
            $raisepriceset = Db::name('supply_center_product_raiseprice')->where('aid',aid)->where('bid',bid)->where('isdefault',1)->find();
            if($raisepriceset){
                $setvalue .='商城商品售价加价：';
                if($raisepriceset['raiseradio']>0){
                    $setvalue .= $raisepriceset['raiseradio'].'%';
                }else{
                    $setvalue .= '0%';
                }
                if($raisepriceset['raiseprice'] >0 ){
                    //$setvalue = $setvalue?$setvalue.' + '.$raisepriceset['raiseprice'].'元':$raisepriceset['raiseprice'].'元';
                    $setvalue .= ' + '.$raisepriceset['raiseprice'].'元';
                }else{
                    $setvalue .= ' + 0元';
                }
            }else{
                $setvalue = '未设置';
            }
	        View::assign('setvalue',$setvalue);
        }
        View::assign('source_type',$source_type);
        if(getcustom('shop_wifiprint_area')){
            $area_list = Db::name('shop_wifiprint_area')->where('aid',aid)->where('bid',bid)->where('status',1)->select()->toArray();
            View::assign('area_list', $area_list);
        }
        //是否可编辑抽成费率
        $can_edit_feepercent = 1;
        if(bid>0){
            //商家不可编辑
            $can_edit_feepercent = 0;
        }
        if($source_type>0){
            //外部商品不可编辑
            $can_edit_feepercent = 0;
        }
        if(getcustom('gufeng_waimao_custom')){
            //古风外贸定制的功能不可编辑
            $can_edit_feepercent = 0;
        }
        View::assign('can_edit_feepercent',$can_edit_feepercent);

        View::assign('show_audit',$show_audit);

		if(getcustom('extend_exchange_card_product_pickuptime')){
			//提货时间
			$productPickuptimeData = [];
			if($this->auth_data == 'all' || in_array('ExchangeCardProductPickuptime',$this->auth_data)){
				if($info && $info['id']){
					$productPickuptimeData = Db::name('shop_product_pickuptime')->where('proid',$info['id'])->where('aid',aid)->select()->toArray();
				}
				if($productPickuptimeData){
					foreach($productPickuptimeData as &$ppv){
						$ppv['pickuptime'] = date("Y-m-d",$ppv['pickuptime']);
					}
					unset($ppv);
				}else{
					$productPickuptimeData = [
						['pickuptime'=>'','stock'=>0],
					];
				}
        	}
        	View::assign('productPickuptimeData',$productPickuptimeData);
        	$nowmonthtime = strtotime(date('Y-m'));
        	$endmonthtime =  strtotime(' +5 month',$nowmonthtime)-1;
        	$pickuptime_start = date('Y-m-d');
        	$pickuptime_end = date('Y-m-d',$endmonthtime);
        	View::assign('pickuptime_start',$pickuptime_start);
        	View::assign('pickuptime_end',$pickuptime_end);
		}

        //ai生成配置（平台全局配置）
        $aiset = Db::name('ai_set')->where('aid',aid)->where('bid',0)->where('status',1)->find();
        $aiset['enable_field'] = !empty($aiset['enable_field'])?explode(',',$aiset['enable_field']):[];
        if($this->auth_data!='all' && !in_array('AiRefImage/*',$this->auth_data) ){
            $aiset['enable_field'] = [];
        }
        View::assign('aiset',$aiset);

		return View::fetch();
	}
    public function getParam()
    {
        $cid = input('post.cid');
        //商品参数
		$parambid = bid;
		if((getcustom('business_useplatmendian') || getcustom('business_useplatshopparam')) && $parambid > 0){
			$bset = getBusinessSysset(aid);
			if($bset['business_useplatshopparam'] == 1){
				$parambid = 0;
			}
		}
        $whereParam = [];
        $whereParam[] = ['aid','=',aid];
        $whereParam[] = ['status','=',1];
        if($cid){
            $cid = explode(',',$cid);
            $whereCid = [];
            foreach($cid as $k => $c2){
                $whereCid[] = "find_in_set(".intval($c2).",cid)";
            }
			if((getcustom('business_useplatmendian') || getcustom('business_useplatshopparam')) && $parambid > 0){
				$whereParam[] = Db::raw("(bid=0 and (".implode(' or ',$whereCid).")) or (bid=".intval($parambid)." and (".implode(' or ',$whereCid). " or cid =''))");
			}else{
				$whereParam[] = ['bid','=',$parambid];
				$whereParam[] = Db::raw(implode(' or ',$whereCid). " or cid =''");
			}
        }else{
			$whereParam[] = ['bid','=',$parambid];
            $whereParam[] = Db::raw(" cid =''");
        }

        $paramList = Db::name('shop_param')->where($whereParam)->order('sort desc,id')->select()->toArray();
        $paramList = $paramList ? $paramList : [];
//        dd($paramList);

        return json(['status'=>1,'msg'=>'操作成功','paramlist'=>$paramList]);
    }
	//保存商品
	public function save(){
		$source_type = 0;//来源类型 -1来自亿商管家 0：默认类型 1：来自同类';
		if(input('post.id')){
			$product = Db::name('shop_product')->where('aid',aid)->where('id',input('post.id/d'))->find();
			if(!$product) showmsg('商品不存在');
			if(bid != 0 && $product['bid']!=bid) showmsg('无权限操作');
            if($product['bid']>0 && bid==0 && $product['ischecked'] == 0){
                //平台编辑商户未审核的商品时不让编辑，否则再审核通过时会相互覆盖
                $product_audit = Db::name('shop_product_audit')->where('id',$product['id'])->find();
                if($product_audit) return json(['status'=>0,'msg'=>'该商品待审核中，暂不能修改，请先到【商户】-【商品审核】列表审核商品']);
            }
            $bid_product_check = (bid > 0 && $product['ischecked'] == 0);
            if($bid_product_check){
                //商户编辑待审核的商品时不让编辑，如需修改请先在商品审核列表撤销审核
                return json(['status'=>0,'msg'=>'该商品待审核中，暂不能修改，请先在【商品审核】列表撤销审核后再修改']);
            }
			if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
		            }
				}
            }
            if(getcustom('extend_supply_center')){
				$source_type  = $product['source_type']??0;
                if($product['source'] && $product['source'] == 'supply_center' && $product['source_type'] != -1 ){
                     showmsg('该商品不支持编辑');
                }
            }
		}
		$info = input('post.info/a');
		if(intval($info['sort']) >= 1000000) showmsg('商品序号不能大于1000000');
        $shopset = getShopSet(aid);
        $score_weishu = 0;
        if(getcustom('score_weishu')){
            $score_weishu = $this->score_weishu;
        }
        if(bid > 0){
            $bset = getBusinessSysset(aid);
        }
		$business_selfscore = 0;
		if((getcustom('business_selfscore') || getcustom('business_score_jiesuan')) && bid > 0){
			$business_selfscore = $bset['business_selfscore'];
		}
        if(getcustom('product_show_guige_type')){
            $guige_type = $info['guige_show_type'];
            if($guige_type == 1 && input('post.specs')){
                $specs = json_decode(input('post.specs'),true);
                $specs_count = count($specs);
                if($specs_count > 2){
                    showmsg('[纵横交叉]展示方式下，最多只能添加两个规格分组');
                }
            }
        }
		$info['detail'] = \app\common\Common::geteditorcontent($info['detail']);
		$data = array();
		if(!$source_type){
			$data['name'] = $info['name'];
			$data['print_name'] = $info['print_name'];
			$data['pic'] = $info['pic'];
			$data['pics'] = $info['pics'];
	        $data['diypics'] = $info['diypics'];
			$data['procode'] = $info['procode'];
			$data['sellpoint'] = $info['sellpoint'];
		}
		$data['cid'] = $info['cid'];
		if(bid > 0){
			$data['cid2'] = $info['cid2'];
		}
		if(!$source_type){
	        $data['price_type'] = $info['price_type'];
			$data['freighttype'] = $info['freighttype'];
	        if(getcustom('product_pingce') && $info['product_type'] == 9){
	            $data['freighttype'] = 3;//配送方式强制自动发货
	        }
			$data['freightdata'] = $info['freightdata'];
	        $data['freightcontent'] = $info['freightcontent'];
	        $data['contact_require'] = intval($info['contact_require']);
			$data['lvprice'] = $info['lvprice'];
	    }else{
	    	$data['lvprice'] = $info['lvprice'] = 0;
	    }
        if(bid > 0 && $bset['commission_canset']!=1){
			$data['commissionset'] = -1;
        }else{
			$data['commissionset'] = $info['commissionset'];
		}
        $commissiondata3 = input('post.commissiondata3/a');
        foreach($commissiondata3 as $levelid=>$commission){
            $commissiondata3[$levelid]['commission1'] = dd_money_format($commission['commission1'],$score_weishu);
            $commissiondata3[$levelid]['commission2'] = dd_money_format($commission['commission2'],$score_weishu);
        }

		$data['commissiondata1'] = jsonEncode(input('post.commissiondata1/a'));
		$data['commissiondata2'] = jsonEncode(input('post.commissiondata2/a'));
		$data['commissiondata3'] = jsonEncode($commissiondata3);
        $data['commissiondata4'] = jsonEncode(input('post.commissiondata4/a'));

		$data['showtj'] = implode(',',$info['showtj']);
		$data['gettj'] = implode(',',$info['gettj']);
        if(getcustom('product_yeji_level')){
		    $data['yeji_level'] = implode(',',$info['yeji_level']);
        }

		if(getcustom('commission_butie')){
            $data['commissionbutie'] = jsonEncode(input('post.commissionbutie/a'));
            $data['commissionbutie2'] = jsonEncode(input('post.commissionbutie2/a'));
        }
		//if(getcustom('product_glass') || getcustom('product_weight')){
		    $data['product_type'] = $info['product_type'];
        //}
        if(getcustom('product_commission_mid')){
            $data['commission_mid'] = jsonEncode(input('post.commission_mid/a'));
        }

        if(!$source_type){
	        if(getcustom('shop_yuding')){//预定库存
	            $data['yuding_stock'] = $info['yuding_stock'];
	        }
			
			if(getcustom('freight_selecthxbids') && bid==0){
				$data['isjici'] = $info['isjici'];
			}
			
	        if(getcustom('product_bind_mendian')){
	            $data['bind_mendian_ids'] = $info['bind_mendian_ids']?implode(',',$info['bind_mendian_ids']):'-1';
	        }
	        if(getcustom('product_field_buy')){
	        	$data['guige']= $info['guige']?$info['guige']:'';
	            $data['brand'] = $info['brand']?$info['brand']:'';
	            $data['unit']  = $info['unit']?$info['unit']:'';
	            $data['valid_time']  = $info['valid_time']?$info['valid_time']:'';
	            $data['remark']  = $info['remark']?$info['remark']:'';
	        }
			if(getcustom('weight_template')){
				$data['weighttype'] = $info['weighttype'];
				$data['weightdata'] = $info['weightdata'];
			}
		}
        if(getcustom('product_keyword')){
            $data['keyword'] = $info['keyword']??'';
        }
        if(getcustom('discount_code_zhongchuang')){
            $data['price_discount_code_zc'] = $info['price_discount_code_zc']??null;
        }

        if(!$source_type){
            if(getcustom('product_xieyi')){
                //商品协议
                $data['xieyi_id'] = $info['xieyi_id'];
            }
            //供应商
            if(getcustom('product_supplier')){
                $data['supplier_id'] = $info['supplier_id'];
                //查询供应商编号
                if($info['supplier_id']){
                    $data['supplier_number'] = Db::name('product_supplier')->where('id',$info['supplier_id'])->value('supplier_number');
                }
            }
            if(getcustom('zhongkang_sync')){
                $data['zhongkang_appid'] = $info['zhongkang_appid'];
                $data['zhongkang_levelid'] = $info['zhongkang_levelid'];
            }
        }
        if(getcustom('member_level_parent_not_commission')){
            $data['parent_not_commission_json']    = jsonEncode(input('post.parent_not_commission_json/a'));
        }        
        if(getcustom('commission_product_self_buy')){
            $data['commissionselfbuyset'] = $info['commissionselfbuyset']??0;
            $data['commissionselfbuydata1'] = jsonEncode(input('post.commissionselfbuydata1/a'));
            $data['commissionselfbuydata2'] = jsonEncode(input('post.commissionselfbuydata2/a'));
        }
		
		if(getcustom('mendian_upgrade')){
			$admin =  Db::name('admin')->where('id',aid)->field('mendian_upgrade_status')->find();
			if($admin['mendian_upgrade_status']==1){
				$data['mendian_hexiao_set'] = $info['mendian_hexiao_set'];
				$data['mendianhexiaodata1'] = jsonEncode(input('post.mendianhexiaodata1/a'));
				$data['mendianhexiaodata2'] = jsonEncode(input('post.mendianhexiaodata2/a'));
                $data['mendianhexiaodata2_cal_type'] = $info['mendianhexiaodata2_cal_type'];
			}
		}

		if(getcustom('product_fenzhangmoney')){
			$data['product_fenzhangmoney'] = $info['product_fenzhangmoney'];
		}
        if(!$source_type){
            if(getcustom('product_pingce')){
                $data['pingce_report'] = implode(',',$info['pingce_report']);
            }
            if(getcustom('product_chinaums_subsidy')){
                $data['is_subsidy'] = $info['is_subsidy'];
                $data['category_code'] = $info['category_code'];
                $data['energy_grade'] = $info['energy_grade'];
                $data['discount_code'] = $info['discount_code'];
            }
            if(getcustom('product_glass_custom')){
                $data['glass_type'] = $info['glass_type'];
            }
        }

		if(bid != 0){
			$bset = getBusinessSysset(aid);
            $business  = Db::name('business')->where('aid',aid)->where('id',bid)->find();
			if($bset['commission_canset']==0){
				$data['commissionset'] = '-1';
			}
            if(getcustom('business_product_isexamine')){
                if($business['is_open_commission'] !=1 ){
                    $data['commissionset'] = -1;
                }else{
                    $data['commissionset'] = 0;
                }
            }
			if($bset['product_showset']==0){
				$data['showtj'] = '-1';
				$data['gettj'] = '-1';
				$data['lvprice'] = 0;
			}
		}
        if(getcustom('member_levelup_givechild')){
            $data['team_levelup_data'] = '';
            if($info['give_team_levelup'] == 1){
                $team_levelup_data = input('post.team_levelup_data/a');           
                $data['team_levelup_data'] = json_encode($team_levelup_data,JSON_UNESCAPED_UNICODE);
            }
            $data['give_team_levelup'] = $info['give_team_levelup'];
        }
		if(getcustom('product_per_limit_buy')){
            $data['perlimitday'] = $info['perlimitday'];
        }
        if(!$source_type){
    		$data['video'] = $info['video'];
    		$data['video_duration'] = $info['video_duration'];
    		$data['perlimit'] = $info['perlimit'];
    		$data['perlimitdan'] = $info['perlimitdan'];
    		$data['limit_start'] = $info['limit_start'];
        }
		if(bid == 0 || $business_selfscore == 1){
			$data['scoredkmaxset'] = $info['scoredkmaxset'];
			$data['scoredkmaxval'] = $info['scoredkmaxval'];
            if(!$source_type) $data['feepercent'] = $info['feepercent'] == '' || $info['feepercent'] < 0 ? null : $info['feepercent'];//商品独立抽成费率
		}
		
		if($info['oldsales'] != $info['sales']){
			$data['sales'] = $info['sales'];
		}
		$data['sort'] = $info['sort'];
		$data['status'] = $info['status'];
		$data['start_time'] = $info['start_time'];
		$data['end_time'] = $info['end_time'];
		$data['start_hours'] = $info['start_hours'];
		$data['end_hours'] = $info['end_hours'];

        if(!$source_type){
    		$data['detail'] = $info['detail'];
    		$data['sharetitle'] = $info['sharetitle'];
    		$data['sharepic'] = $info['sharepic'];
    		$data['sharedesc'] = $info['sharedesc'];
    		$data['sharelink'] = $info['sharelink'];
        }

		if(getcustom('product_givescore_time') && (bid == 0 || $business_selfscore == 1)){
			$data['givescore_time'] = $info['givescore_time'];
		}
        if(!$source_type){
    		if($info['gid']){
    			$data['gid'] = implode(',',$info['gid']);
    		}else{
    			$data['gid'] = '';
    		}
    		if($info['fwid']){
    			$data['fwid'] = implode(',',$info['fwid']);
    		}else{
    			$data['fwid'] = '';
    		}
        }
		if(!$product) $data['createtime'] = time();
		$data['gettjtip'] = $info['gettjtip'];
		$data['gettjurl'] = $info['gettjurl'];

		if(getcustom('payaftertourl')){
			$data['payaftertourl'] = $info['payaftertourl'];
			$data['payafterbtntext'] = $info['payafterbtntext'];
		}
		if(getcustom('product_payaftergive')){
			$data['paygive_choujiangtimes'] = $info['paygive_choujiangtimes'];
			$data['paygive_choujiangid'] = $info['paygive_choujiangid'];
			$data['paygive_money'] = $info['paygive_money'];
			$data['paygive_score'] = $info['paygive_score'];
			$data['paygive_couponid'] = $info['paygive_couponid'];
		}
		if(getcustom('to86yk')){
			$data['to86yk_tid'] = $info['to86yk_tid'];
		}
		$data['no_discount'] = $info['no_discount'];
        $data['barcode'] = $info['barcode'];

		if(getcustom('fengdanjiangli')){
		    $data['fengdanjiangli'] = $info['fengdanjiangli'] ? $info['fengdanjiangli'] : '';
		}
		if(getcustom('pay_yuanbao')) {
            $data['yuanbao'] = $info['yuanbao'];
        }
		if(getcustom('product_moneypay')) {
            $data['product_moneypay'] = $info['product_moneypay'];
        }
		if(getcustom('shop_product_recommend')) {
            $data['show_recommend'] = $info['show_recommend'];
            $data['recommend_productids'] = $info['recommend_productids'];
        }
        if(getcustom('product_unit')){
            $data['product_unit'] = $info['product_unit'];
        }
        if(getcustom('reward_business_score')){
            $data['reward_business_score'] = $info['reward_business_score'];
            $data['reward_business_score_bili'] = $info['reward_business_score_bili'];
        }
		$data['canrefund'] = $info['canrefund'];

		//会员等级限购
        $product_memberlevel_limit_month_custom = getcustom('product_memberlevel_limit_month'); 
		if(getcustom('product_memberlevel_limit')){
			$level_ids = input('post.level_id/a');
			$days = input('post.days/a');
			$limit_num = input('post.limit_num/a');
			$levellimitdata = [];
			if($product_memberlevel_limit_month_custom){
			    $days_type = input('post.days_type');
            }
			foreach($level_ids as $k=>$v){
			    $thislimit =  ['level_id'=>$v,'days'=>$days[$k],'limit_num'=>$limit_num[$k]];
			    if($product_memberlevel_limit_month_custom){
                    $thislimit['days_type'] = $days_type[$v];
                }
				$levellimitdata[] =$thislimit;
			}
			$data['levellimitdata'] = json_encode($levellimitdata);
			//dump($info);
		}
		//优惠券
		if(getcustom('shopbuy_give_coupon')){
			$coupon_ids = input('post.coupon_ids/a');
			$coupon_nums = input('post.coupon_nums/a');
			$shopbuy_give_coupon = [];
			foreach($coupon_ids as $k=>$v){
				$shopbuy_give_coupon[] = ['coupon_id'=>$v,'coupon_num'=>$coupon_nums[$k]];
			}
			$data['shopbuy_give_coupon'] = json_encode($shopbuy_give_coupon);
			$data['coupon_gettj'] = implode(',',$info['coupon_gettj']);
			//dump($info);
		}
	
		if($info['wxvideo_third_cat_id']) $data['wxvideo_third_cat_id'] = $info['wxvideo_third_cat_id'];
		if($info['wxvideo_brand_id']) $data['wxvideo_brand_id'] = $info['wxvideo_brand_id'];
		if($info['wxvideo_qualification_pics']) $data['wxvideo_qualification_pics'] = $info['wxvideo_qualification_pics'];
        
		if($info['lvprice']==1){
            $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
            $default_cid = $default_cid ? $default_cid : 0;
            $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
			$defaultlvid = $levellist[0]['id'];
			$sellprice_field = 'sell_price_'.$defaultlvid;
            if(getcustom('product_service_fee') && $info['service_fee_switch'] == 1) {
                $service_fee_field = 'service_fee_' . $defaultlvid;
            }
            if(getcustom('freeze_money')){
                $freezemoney_price_field = 'freezemoney_price_'.$defaultlvid;
            }
		}else{
			$sellprice_field = 'sell_price';
            if(getcustom('product_service_fee')) {
                $service_fee_field = 'service_fee';
            }
		}
        $cost_bili = 0;
		$sell_price = 0;$market_price = 0;$cost_price = 0;$weight = 0;$givescore=0;$lvprice_data = [];$givetongzheng=0;$give_commission_max=0;
		$give_green_score = 0;
		$give_bonus_pool = 0;
		if(getcustom('product_handwork')){
			$hand_fee = 0;
		}
        if(getcustom('product_service_fee')){
            $service_fee = 0;
            $service_fee_data = [];
        }
        if(getcustom('freeze_money')){
            $freezemoney_price_data = [];
            $freezemoney_price = 0;
        }
        $give_farm_seed = 0;
        if(getcustom('gufeng_waimao_custom')){
            $product_reach_days = 0;
            $store_money = 0;
            $tiedan_price = 0;
            $fuwu_price = 0;
        }
		$i=0;
        if(!$source_type){
    		foreach(input('post.option/a') as $ks=>$v){
    			if($i==0 || $v[$sellprice_field] < $sell_price){
                    if(getcustom('product_service_fee')) {
                        $service_fee = $v[$service_fee_field];
                    }
    				$sell_price = $v[$sellprice_field];
    				$market_price = $v['market_price'];
    				$cost_price = $v['cost_price'];
                    if($business['cost_bili_with_edit'] === 0){
                        //设置成本比例后，是否允许商户修改商品成本，0关闭后商家不可修改
                        $cost_price = 0;
                    }
    				if($cost_price<=0 && $cost_bili>0){
                        $cost_price = bcmul($sell_price,$cost_bili/100,2);
                    }
    				$givescore = dd_money_format($v['givescore'],$score_weishu);
    				$weight = $v['weight'];
    				if(getcustom('product_handwork')){
    					if($info['product_type'] ==3 && $v['hand_fee'] && $v['hand_fee']>0){
    						$hand_fee = $v['hand_fee'];
    					}
    				}
                    if(getcustom('member_commission_max')){
                        $give_commission_max = $v['give_commission_max']??0;
                    }
                    if(getcustom('freeze_money')){
                        $freezemoney_price = $v['freezemoney_price']??0;
                    }
                    if(getcustom('gufeng_waimao_custom')){
                        $product_reach_days = $v['product_reach_days']>0?(strtotime($v['product_reach_days'])+86400-1):'';
                        $store_money = $v['store_money']??0;
                        $tiedan_price = $v['tiedan_price']??0;
                        $fuwu_price = $v['fuwu_price']??0;
                    }
                    if($info['lvprice']==1){
                        $lvprice_data = [];
                        foreach($levellist as $lv){
                            $lvprice_data[$lv['id']] = $v['sell_price_'.$lv['id']];
                            if(getcustom('service_fee_model') && $info['service_fee_switch'] == 1){
                                $service_fee_data[$lv['id']] = $v['service_fee_'.$lv['id']];
                            }
                            if(getcustom('freeze_money')){
                                $freezemoney_price = $v[$freezemoney_price_field]??0;
                                $freezemoney_price_data[$lv['id']] = $v['freezemoney_price_'.$lv['id']];
                            }
                        }
                    }
    			}
    			$i++;
    		}
        }
		if($info['lvprice']==1){
			$data['lvprice_data'] = json_encode($lvprice_data);
            if(getcustom('service_fee_model') && $info['service_fee_switch'] == 1){
                $data['service_fee'] = $service_fee;
                $data['service_fee_data'] = json_encode($service_fee_data);
            }
            if(getcustom('freeze_money')){
                $data['freezemoney_price_data'] = json_encode($freezemoney_price_data);
            }
		}

		if(getcustom('shop_other_infor')){
            $data['xunjia_text'] = $info['xunjia_text'];
        }
        if(getcustom('product_xunjia_btn')){
            $data['xunjia_text'] = $info['xunjia_text'];
            $data['show_xunjia_btn'] = $info['show_xunjia_btn'];
            $data['xunjia_btn_bgcolor'] = $info['xunjia_btn_bgcolor'];
            $data['xunjia_btn_color'] = $info['xunjia_btn_color'];
            $data['xunjia_btn_url'] = $info['xunjia_btn_url'];
        }
		$data['market_price'] = $market_price;
		$data['cost_price'] = $cost_price;
		$data['sell_price'] = $sell_price;
		$data['givescore'] = dd_money_format($givescore,$score_weishu);
		$data['weight'] = intval($weight);
		$data['stock'] = 0;
        if(getcustom('product_service_fee')){
            $data['service_fee'] = $service_fee;
            $data['service_fee_switch'] = $info['service_fee_switch'];
            $data['shd_remark'] = $info['shd_remark'];
        }
		if(getcustom('buy_selectmember')){
			if(!$source_type) $data['balance'] = $info['balance'];
		}
		if(getcustom('product_handwork')){
			$data['hand_fee'] = $hand_fee;
		}
		if(getcustom('freeze_money')){
            $data['freezemoney_price'] = $freezemoney_price;
        }
		foreach(input('post.option/a') as $v){
			$data['stock'] += $v['stock'];
		}
		//多规格 规格项
		$data['guigedata'] = input('post.specs');

		$data['paramdata'] = jsonEncode(input('post.paramdata/a'));
		if(bid !=0 ){
            if(getcustom('business_product_isexamine')){
                $business  = Db::name('business')->where('aid',aid)->where('id',bid)->find();
                if($business['is_open_examine'] ==1 ){
                    $data['ischecked'] = 0;
                }else{
                    $data['ischecked'] = 1;
                }
            }
		}
		if(getcustom('buybutton_custom')){
			$buybtn_status = $this->admin['buybtn_status']?$this->admin['buybtn_status']:0;
			if($buybtn_status){
				if(bid!=0){
					$business = Db::name('business')->where('aid',aid)->where('id',bid)->field('id,buybtn_status')->find();
					if($business && $business['buybtn_status'] ==1){
						$data['buybtn_name'] 	 = $info['buybtn_name'];
						$data['buybtn_link_url'] = $info['buybtn_link_url'];
						$data['buybtn_link_name']= $info['buybtn_link_name'];
					}
				}else{
					$data['buybtn_name'] 	 = $info['buybtn_name'];
					$data['buybtn_link_url'] = $info['buybtn_link_url'];
					$data['buybtn_link_name']= $info['buybtn_link_name'];
				}
			}
		}
        if(getcustom('addcart_button_custom')){
            $data['addcart_name'] 	 = $info['addcart_name'];
            $data['addcart_link_url'] = $info['addcart_link_url'];
            $data['addcart_link_name']= $info['addcart_link_name'];
        }
        if(getcustom('commission_xiaofei')) {
            $data['product_xiaofeipay'] = $info['product_xiaofeipay'];
        }
        if(getcustom('mendian_hexiao_givemoney')){
            $data['hexiaogivepercent'] = $info['hexiaogivepercent'] != '' ? $info['hexiaogivepercent'] : null;
            $data['hexiaogivemoney'] = $info['hexiaogivemoney'] != '' ? $info['hexiaogivemoney'] : null;
        }
        if(getcustom('mendian_hexiao_commission_to_money')){
            $data['commission_to_money'] = $info['commission_to_money'];
        }
        if(getcustom('mendian_hexiao_give_score')){
            $data['hexiao_give_score_bili'] = $info['hexiao_give_score_bili'] != '' ? $info['hexiao_give_score_bili'] : null;
        }

        if(getcustom('product_wholesale')){
            $jd_start_num = input('post.jd_start_num/a');
		    $jd_end_num = input('post.jd_end_num/a');
		    $jd_ratio = input('post.jd_ratio/a');
            $jieti_discount_data = [];
            foreach($jd_start_num as $k=>$v){
                if($v>0){
                    $tem = [];
                    $tem['kid']=$k;
                    $tem['start_num']=$v;
                    $tem['end_num'] = $jd_end_num[$k];
                    $tem['ratio'] = empty($jd_ratio[$k])?100:$jd_ratio[$k];
                    $jieti_discount_data[] = $tem;
                }
                 
            }
            if($jieti_discount_data){
                $data['jieti_discount_data'] = json_encode($jieti_discount_data,JSON_UNESCAPED_UNICODE);
            }else{
                $data['jieti_discount_data'] = '';
            }
            $data['jieti_discount_type'] = $info['jieti_discount_type'];
        }
        if(getcustom('more_productunit_guige')){
            $data['prounit'] = json_encode($info['prounit']);
        }
        if(getcustom('shop_product_fenqi_pay')){
            $fenqi_num = input('post.fenqi_num_ratio/a');
		    $fenqi_give_num = input('post.fenqi_give_num/a');
		    $fenqi_fx_start_num = input('post.fenqi_fx_start_num/a');
            $fenqi_data = [];
            foreach($fenqi_num as $k=>$v){
                if($v>0){
                    $tem = [];
                    $tem['kid']=$k;
                    $tem['fenqi_num']=$k+1;
                    $tem['fenqi_num_ratio']=$v;
                    $tem['fenqi_give_num'] = $fenqi_give_num[$k]??0;
                    $tem['fenqi_fx_start_num'] = empty($fenqi_fx_start_num[$k])?0:$fenqi_fx_start_num[$k];
                    $fenqi_data[] = $tem;
                }
                 
            }
            if($fenqi_data){
                $data['fenqi_data'] = json_encode($fenqi_data,JSON_UNESCAPED_UNICODE);
            }else{
                $data['fenqi_data'] = '';
            }
            $data['fenqigive_couponid'] = $info['fenqigive_couponid'];
            $data['fenqigive_fx_couponid'] = $info['fenqigive_fx_couponid'];
            $data['fenqigive_couponnum'] = $info['fenqigive_couponnum'];
            $data['fenqigive_couponnum_fenxiao'] = $info['fenqigive_couponnum_fenxiao'];
        }
        if(getcustom('shopproduct_rewardedvideoad')){
            $data['rewardedvideoad'] = $info['rewardedvideoad'];
        }
        if(getcustom('member_realname_verify')){
            $data['limittj'] = empty($info['limittj']) ? 0 : implode(',',$info['limittj']);
            $data['realname_buy_status'] = $info['realname_buy_status'] ?? 0;
        }
        if(getcustom('member_commission_max')){
            $data['give_commission_max'] = $give_commission_max;
            $data['givecommax_time'] = $info['givecommax_time']??0;
        }

        if(getcustom('shop_label')){
            $data['labelid']      = $info['labelid']??'';
            $data['labelbgcolor'] = $info['labelbgcolor']??'';
            $data['labelcolor']   = $info['labelcolor']??'';
        }
        if(getcustom('member_goldmoney_silvermoney')){
            $ShopSendGoldmoney   = false;//赠送金值权限
            $ShopSendSilvermoney = false;//赠送银值权限
            if(!bid){
                if($this->auth_data == 'all' || in_array('ShopSendGoldmoney',$this->auth_data)){
                    $ShopSendGoldmoney  = true;
                }
                if($this->auth_data == 'all' || in_array('ShopSendSilvermoney',$this->auth_data)){
                    $ShopSendSilvermoney = true;
                }
                if($ShopSendGoldmoney){
                    $data['goldmoneydec_ratio']  = $info['goldmoneydec_ratio'];
                }
                if($ShopSendSilvermoney){
                    $data['silvermoneydec_ratio'] = $info['silvermoneydec_ratio'];
                }
            }
        }
        if(getcustom('product_quanyi')){
            $data['product_type'] = $info['product_type'];
            $data['hexiao_num'] = $info['hexiao_num'];
            $data['quanyi_hexiao_circle'] = $info['quanyi_hexiao_circle'];
            $data['circle_hexiao_num'] = $info['circle_hexiao_num'];
        }
        if(getcustom('product_quanyi_return')){
            $data['quanyi_hexiao_return'] = $info['quanyi_hexiao_return'];
        }
        if(getcustom('commission_two_level')){
            //二级分销（和原有的分销不同）
            $data['two_level_commission'] = $info['two_level_commission'];
            $two_level_commissiondata = input('post.two_level_commissiondata/a');
            $data['two_level_commissiondata'] = json_encode($two_level_commissiondata);
        }
        if(getcustom('shop_product_jialiao')){
            $data['jl_title'] = $info['jl_title'];
            $data['jl_total_max'] = $info['jl_total_max'];
            $data['jl_total_min'] = $info['jl_total_min'];
        }
        if(getcustom('product_brand')){
            $data['brand_id'] = $info['brand_id'];
        }
        if(getcustom('product_show_guige_type')){
            $data['guige_show_type'] = $info['guige_show_type'];
        }
        //商品库存为0时自动下架隐藏
        if(getcustom('product_delisted_soldout')) {
            if($data['stock'] <= 0 && $shopset['product_delisted_soldout'] == 1){
                $data['status'] = 0;
            }
        }
        if(getcustom('money_dec_product')){
            $data['moneydecset'] = $info['moneydecset'];
            if($data['moneydecset'] != -1){
            	$data['moneydecval'] = $info['moneydecval'];
            }
        }
        if(getcustom('product_deposit_mode')){
            $data['deposit_mode'] = $info['deposit_mode'] ?? 0;
        }
		if(getcustom('business_show_platform_product')){
			$data['business_show'] = $info['business_show'];
		}
		if(getcustom('business_hexiaoplatform_ticheng')){
			$data['business_hx_ticheng'] = $info['business_hx_ticheng'];
		}
        if(getcustom('product_month_createorder_limit')){
            $data['month_createorder_limit_num'] = $info['month_createorder_limit_num'];
        }
        if(getcustom('shop_product_certificate')){
            $data['form_id'] = $info['form_id'];
        }
        if(getcustom('commission_xianjin_percent')){
            $data['commissiondata5'] = jsonEncode(input('post.commissiondata5/a'));
        }
        if(getcustom('shop_product_commission_memberset')){
            $data['commission_memberset'] = $info['commission_memberset']??0;
        }
        if(getcustom('supply_yongsheng')){
        	$data['sproid'] = $info['sproid']??0;
        	$data['source'] = $info['source']??'';
        	$data['issource'] = $info['issource']??0;
        	if($data['sproid']>0 && $data['source'] == 'supply_yongsheng'){
        		if($data['freighttype'] !=0 && $data['freighttype'] !=1){
        			return json(['status'=>0,'msg'=>'此商品仅支持普通快递配送模板']);
        		}
        		if($data['freighttype'] ==0 && !empty($data['freightdata'])){
        			//查询是否有其他快递类型
        			$count = Db::name('freight')->where('id','in',$data['freightdata'])->where('pstype','>',0)->count('id');
					if($count){
						return json(['status'=>0,'msg'=>'此商品仅支持普通快递配送模板']);
					}
        		}
        	}
        	if($data['status'] != 0) $data['source_status_msg'] = '';
        }
        if(getcustom('deposit')){
            $data['deposit_status'] = $info['deposit_status']??0;
            $data['deposit_id'] = $info['deposit_id']??0;
            //新增独立设置配送提成
            $data['peisong_ticheng_type'] = $info['peisong_ticheng_type']??0;
            $data['peisong_ticheng_jiesuantype'] = $info['peisong_ticheng_jiesuantype']??0;
            //按商品数量计算提成
            $data['peisong_ticheng_tcmoney'] = $info['peisong_ticheng_tcmoney']??0;
            // 按距离计费提成
            $data['peisong_ticheng_juli1'] = $info['peisong_ticheng_juli1']??0;
            $data['peisong_ticheng_tcmoney1'] = $info['peisong_ticheng_tcmoney1']??0;
            $data['peisong_ticheng_juli2'] = $info['peisong_ticheng_juli2']??0;
            $data['peisong_ticheng_tcmoney2'] = $info['peisong_ticheng_tcmoney2']??0;
            $data['peisong_ticheng_tcmoneymax'] = $info['peisong_ticheng_tcmoneymax']??0;
            $data['use_ck_coupon_status'] = $info['use_ck_coupon_status']??0;
        }
        if(getcustom('up_floor_fee')){
            //上楼设置
            $data['up_floor_fee_type'] = $info['up_floor_fee_type']??0;
            $data['up_floor_base_price'] = $info['up_floor_base_price']??0;
            $data['up_floor_each_add_price'] = $info['up_floor_each_add_price']??0;
        }
        if(getcustom('extend_staff')){
        	if(!bid){
        		$data['staff_commission_type'] = $info['staff_commission_type']??0;
        		if($data['staff_commission_type'] == 1){
        			$data['staff_commission_rate'] = $info['staff_commission_rate']??0;
        		}
        	}
        }
        if(getcustom('score_account2')){
            $data['hongbaodkmaxset'] = $info['hongbaodkmaxset'];
            if($data['hongbaodkmaxset'] != -1){
                $data['hongbaodkmaxval'] = $info['hongbaodkmaxval'];
            }
            $data['givehongbaoset'] = $info['givehongbaoset'];
            $data['givehongbao'] = $info['givehongbao'];
        }
        if(getcustom('product_presell')){
        	$presellAuth = false;
            if( $this->auth_data == 'all' || in_array('ProductPresellAuth',$this->auth_data)){
                $presellAuth = true;
            }
            if($presellAuth){
            	//商品预售
	        	if(bid){
	        		$presell = Db::name('business')->where('id',bid)->value('presell');
	        		$presellAuth = $presell??false;
	        	}else{
	        		$presell = getShopSet(aid,'presell');
	        		$presellAuth = $presell??false;
	        	}
            }
        	if($presellAuth){
        		$data['presell'] = $info['presell']??0;
        		if($data['presell']){
        			$data['presell_swell'] = $info['presell_swell']??0;
	        		
	        		$data['presell_earnest_money'] = $info['presell_earnest_money'];
	        		if($data['presell_earnest_money']>0 && $data['presell_earnest_money']>=$data['sell_price']){
	        			return json(['status'=>0,'msg'=>'定金金额必须小于所有规格价格']);
	        		}
	        		if($data['presell_swell']){
	        			$data['presell_swell_num'] = $info['presell_swell_num'];
	        			$sweell_money = $data['presell_earnest_money'] + $data['presell_earnest_money'] * $info['presell_swell_num'];
	        			if($sweell_money>0 && $sweell_money>=$data['sell_price']){
		        			return json(['status'=>0,'msg'=>'开启膨胀后，定金金额+膨胀抵扣金额必须小于所有规格价格']);
		        		}
	        		} 
	        		$data['presell_start_time'] = strtotime($info['presell_start_time']);
	        		$data['presell_end_time'] = strtotime($info['presell_end_time']);
	        		$data['presell_payday'] = strtotime($info['presell_payday']);
	        		$data['presell_payday2'] = strtotime($info['presell_payday2']);
	        		//判断交付时间是否超出活动结束时间
	        		//$paybalancetime = strtotime(' +'.$data['presell_payday'].' day ',$data['presell_start_time']);
	        		if($data['presell_payday']<$data['presell_start_time'] || $data['presell_payday2']<$data['presell_start_time']){
	        			return json(['status'=>0,'msg'=>'尾款支付开始时间必须大于等于定金开始时间']);
	        		}
	        		if($data['presell_payday2']<=$data['presell_end_time'] || $data['presell_payday2']<=$data['presell_end_time']){
	        			return json(['status'=>0,'msg'=>'尾款支付结束时间必须大于定金结束时间']);
	        		}
        		}
        	}else{
        		$data['presell'] = 0;
        	}
        }
        if(getcustom('gufeng_waimao_custom')){
            $data['product_reach_days'] =$product_reach_days;
            $data['store_money'] = $store_money;
            $data['tiedan_price'] = $tiedan_price;
            $data['fuwu_price'] = $fuwu_price;
        }

        if(getcustom('extend_supply_center')){
        	if($product && $product['source_type'] == -1){
                if(getcustom('supply_qidingdong')){
                	$data['raisetype'] = $info['raisetype'];
                    if($data['raisetype'] == 1){
                        $data['raisepriceids'] = $info['raisepriceids'];
                    }else if($data['raisetype'] == 2){
                        $data['raiseradio'] = $info['raiseradio'];
                        $data['raiseprice'] = $info['raiseprice'];
                    }
                }
        	}
        }

        if(getcustom('shop_wifiprint_area')){
            $data['wifiprint_area_id'] = $info['wifiprint_area_id'];
        }
        if(getcustom('cloud_warehouse')){
            $data['cloud_product'] = $info['cloud_product']??0;
        }
        if(getcustom('product_freighttype_remark')){
        	$data['freighttype_remark'] = $info['freighttype_remark']??'';
        	$data['freighttype_remark_showstatus'] = $info['freighttype_remark_showstatus']??0;
        	$data['freighttype_remark_fillstatus'] = $info['freighttype_remark_fillstatus']??0;
        } 

        if(getcustom('extend_exchange_card_product_pickuptime')){
			//提货时间 目前仅支持兑换预售类型
			if($this->auth_data == 'all' || in_array('ExchangeCardProductPickuptime',$this->auth_data)){
				if(!$info['product_type'] || $info['product_type'] !=12){
					$data['product_pickuptime'] = 0;
				}else{
					$data['product_pickuptime'] = $info['product_pickuptime']??0;
				}
				if($data['product_pickuptime']){
					$productPickuptimeData = input('post.productPickuptimeData/a');
					if(!$productPickuptimeData){
						return json(['status'=>0,'msg'=>'请设置提货日期']);
					}
					//把时间数组组合成数组
					$productPickuptimeDataNews = [];
					$pickuptimeArr = $productPickuptimeData['pickuptimeArr']??[];
					$pickuptimeStockArr = $productPickuptimeData['stockArr']??[];
					if(!$pickuptimeArr || !$pickuptimeStockArr){
						return json(['status'=>0,'msg'=>'请设置提货日期']);
					}
					//查询是否有重复的时间
					$pickuptimes = [];
					foreach($pickuptimeArr as $pk=>$pickuptime){
						if(!$pickuptime) return json(['status'=>0,'msg'=>'请设置提货日期']);
						if(in_array($pickuptime,$pickuptimes))  return json(['status'=>0,'msg'=>'预约提货日期'.$pickuptime.'时间段重复']);
						$pickuptimes[] = $pickuptime;

						$pickuptime = strtotime($pickuptime);
						$pickuptimestock = $pickuptimeStockArr[$pk]??0;
						$productPickuptimeDataNew = [];
						$productPickuptimeDataNew['aid'] = aid;
						$productPickuptimeDataNew['pickuptime'] = $pickuptime;
						$productPickuptimeDataNew['stock'] = $pickuptimestock;
						$productPickuptimeDataNews[] = $productPickuptimeDataNew;
					}
					unset($pk);unset($pickuptime);
				}
        	}
		}
        $data['member_level_discount_status'] = $info['member_level_discount_status'];
      
        $bid_product_check = (bid > 0 && $bset && $bset['product_check'] == 1); //多商户开启商品审核功能 添加商品不需要审核
		if($product){
			if($product['bid'] == -1) $data['sort'] = 1000000 + intval($data['sort']);
            //如果开启了审核，判断本次修改是否需要审核
            if($bid_product_check){
                $oldguige = Db::name('shop_guige_audit')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
                if(empty($oldguige)){
                    $oldguige = Db::name('shop_guige')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
                }
                $bid_product_check = $this->isProductAudit($product,$data,$oldguige,input('post.option/a')); //不需要审核返回false
            }
            //多商户商品审核期间不更新商品表
            if($bid_product_check){
                Db::name('shop_product_audit')->where('id', $product['id'])->delete();
                $auditData = array_merge($product, $data);
                $auditData['ischecked'] = 0; //待审核
                Db::name('shop_product_audit')->insert($auditData);
                Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update(['ischecked'=>0]);
            }else{
                Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($data);
            }
			if(getcustom('image_search')){
                $baidu = new \app\custom\Baidu(aid,bid);
                $data['id'] = $product['id'];
                $baidu->updateProduct($product,$data);
            }
			$proid = $product['id'];
			\app\common\System::plog('商城商品编辑'.$proid);
		}else{
			$data['aid'] = aid;
			$data['bid'] = bid;
			if(bid == 0 && $info['bid']){
				$data['bid'] = $info['bid'];
				if($info['bid'] == -1) $data['sort'] = 1000000 + intval($data['sort']);
			}
            if($bid_product_check){
                $data['ischecked'] = 0;//多商户首次添加需要审核
            }
			$proid = Db::name('shop_product')->insertGetId($data);
            if($bid_product_check) {
                $auditData = Db::name('shop_product')->where('aid', aid)->where('id', $proid)->find();
                $auditData['ischecked'] = 0; //待审核
                Db::name('shop_product_audit')->insert($auditData);
                //插入完待审核数据后再把原产品更改为下架状态，审核通过时再更新原产品的上架类型（主要涉及到上架周期类的设置）
                Db::name('shop_product')->where('aid',aid)->where('id',$proid)->update(['status'=>0]);
            }
			\app\common\System::plog('商城商品编辑'.$proid);
		}

		if(getcustom('product_mendian_hexiao_givemoney')){
			if($data['bind_mendian_ids']){
				$bind_mendians = explode(',',$data['bind_mendian_ids']);
				if(in_array('-1',$bind_mendians)){
					$whereM = [];
					$whereM[] = ['aid','=',aid];
					$whereM[] = ['status','=',1];
					if($info['bid']>0){
						$whereM[] = ['bid','=',$info['bid']];
					}else{
						$business = Db::name('business')->where('aid',aid)->where('isplatform_auth',1)->where('status',1)->column('id');		
						array_push($business,bid);
						$whereM[] = ['bid','in',$business];
						$bind_mendians = Db::name('mendian')->where($whereM)->column('id');		
					}
				}
				foreach($bind_mendians as $mdid){
					$hxmd = Db::name('shop_product_mendian_hexiaoset')->where('proid',$proid)->where('aid',aid)->where('mdid',$mdid)->find();
					if(!$hxmd){
						$hxdata = [];
						$hxdata['aid'] = aid;
						$hxdata['bid'] = bid;
						$hxdata['proid'] = $proid;
						$hxdata['mdid'] = $mdid;
						$hxdata['createtime'] = time();
						Db::name('shop_product_mendian_hexiaoset')->insert($hxdata);
					}
				}
				Db::name('shop_product_mendian_hexiaoset')->where('proid',$proid)->where('aid',aid)->where('mdid','not in',$bind_mendians)->delete();
			}
		}

		if($product){
            $bid = $product['bid'];
        }else{
            $bid = $info['bid']?:bid;
        }        
        //更新商户虚拟销量
        $sales = $info['sales']-$info['oldsales'];
		if($sales!=0){
            \app\model\Payorder::addSales(0,'sales',aid,$bid,$sales);
        }

		//dump(input('post.option/a'));die;
        if(getcustom('shop_product_log')){
            //整理规格信息，方便记录修改日志
            $old_guiges = [];
            $new_guiges = [];
        }
		//多规格
		$newggids = array();
        if(!$source_type){
            if($bid_product_check && input('post.option/a')){
                //删除规格审核记录
                Db::name('shop_guige_audit')->where('proid', $proid)->delete();
            }
    		foreach(input('post.option/a') as $ks=>$v){
    			$ggdata = array();
    			$ggdata['proid'] = $proid;
    			$ggdata['ks'] = $ks;
    			$ggdata['name'] = $v['name'];
    			$ggdata['pic'] = $v['pic'] ? $v['pic'] : '';
    			$ggdata['market_price'] = $v['market_price']>0 ? $v['market_price']:0;
    			$cost_price = $v['cost_price']>0 ? $v['cost_price']:0;
    			if($cost_price<=0 && $cost_bili>0){
                    $cost_price = bcmul($v['sell_price'],$cost_bili/100,2);
                }
                $ggdata['cost_price'] = $cost_price;
                if(getcustom('plug_huangfeihong')) {
                    $ggdata['cost_price'] = $v['cost_price'] ? $v['cost_price']:0;
                }
    			$ggdata['sell_price'] = $v['sell_price']>0 ? $v['sell_price']:0;
    			$ggdata['weight'] = $v['weight']>0 ? intval($v['weight']):0;
    			$ggdata['procode'] = $info['procode'];
    			$ggdata['barcode'] = $v['barcode'];
    			$ggdata['givescore'] = dd_money_format($v['givescore'],$score_weishu);
                if(getcustom('commission_duipeng_score_withdraw')){
                    $ggdata['give_withdraw_score'] = $v['give_withdraw_score'];
                    $ggdata['give_parent1_withdraw_score'] = $v['give_parent1_withdraw_score'];
                }
    			$ggdata['stock'] = $v['stock']>0 ? $v['stock']:0;
                $ggdata['limit_start'] = $v['limit_start']>0 ? $v['limit_start']:0;
    			
    			if(getcustom('product_stock_warning')){
    				$ggdata['stock_warning'] = $v['stock_warning']>0 ? $v['stock_warning']:0;
    			}
    			if(getcustom('product_handwork')){
    				$ggdata['hand_fee'] = $info['product_type'] ==3 && $v['hand_fee'] && $v['hand_fee']>0 ? $v['hand_fee']:0;
    			}
                if(getcustom('member_commission_max')){
                    $ggdata['give_commission_max'] = $v['give_commission_max']??0;
                }
                if(getcustom('product_service_fee')){
                    $service_fee_data = [];
                    if($info['service_fee_switch']==1 && $info['lvprice'] == 0){
                        $ggdata['service_fee'] = $v['service_fee'];
                    }
                }
                if(getcustom('freeze_money')){
                    $ggdata['freezemoney_price'] = $v['freezemoney_price'];
                }
                if(getcustom('supply_yongsheng')){
                	if($info['sproid']>0 && $info['source'] == 'supply_yongsheng'){
                		$ggdata['source_code'] = $v['source_code'];
                	}
                }
    			$lvprice_data = [];
    			if($info['lvprice']==1){
    				$ggdata['sell_price'] = $v['sell_price_'.$levellist[0]['id']]>0 ? $v['sell_price_'.$levellist[0]['id']]:0;
                    if(getcustom('product_service_fee') && $info['service_fee_switch']==1){
                        $ggdata['service_fee'] = $v['service_fee_'.$levellist[0]['id']]>0 ? $v['service_fee_'.$levellist[0]['id']]:0;
    				}
                    if(getcustom('freeze_money')){
                        $freezemoney_price_data = [];
                        $ggdata['freezemoney_price'] = $v['freezemoney_price_'.$levellist[0]['id']]>0 ? $v['freezemoney_price_'.$levellist[0]['id']]:0;
                    }
                    foreach($levellist as $lv){
    					$sell_price = $v['sell_price_'.$lv['id']]>0 ? $v['sell_price_'.$lv['id']]:0;
    					$lvprice_data[$lv['id']] = $sell_price;
                        if(getcustom('product_service_fee')&& $info['service_fee_switch']==1){
                            $serviceFeeData = $v['service_fee_'.$lv['id']]>0 ? $v['service_fee_'.$lv['id']]:0;
                            if (!is_float($serviceFeeData)) {
                                $serviceFeeData = sprintf("%.2f",$serviceFeeData);
                            }
                            $service_fee_data[$lv['id']] = $serviceFeeData;
                        }
                        if(getcustom('freeze_money')){
                            $freezemoney_price = $v['freezemoney_price_'.$lv['id']]>0 ? $v['freezemoney_price_'.$lv['id']]:0;
                            $freezemoney_price_data[$lv['id']] = $freezemoney_price;
                        }
    				}
    				$ggdata['lvprice_data'] = json_encode($lvprice_data);
                    if(getcustom('product_service_fee')&& $info['service_fee_switch']==1){
                        $ggdata['service_fee_data'] = json_encode($service_fee_data);
                    }
                    if(getcustom('freeze_money')){
                        $ggdata['freezemoney_price_data'] = json_encode($freezemoney_price_data);
                    }
    			}
                if(getcustom('more_productunit_guige')){
                    // foreach($info['prounit'] as $prounitkey=>$prounit){
                    //     $prounit_data[$prounitkey] = $v['prounit_'.$prounitkey]>0 ? $v['prounit_'.$prounitkey] : 0;
                    // }
                    //$ggdata['prounit_data'] = json_encode($prounit_data);
                    $ggdata['prounit_0'] = $v['prounit_0']>0 ? $v['prounit_0'] : 0;
                    $ggdata['prounit_1'] = $v['prounit_1']>0 ? $v['prounit_1'] : 0;
                    $ggdata['prounit_2'] = $v['prounit_2']>0 ? $v['prounit_2'] : 0;
                    $ggdata['prounit_3'] = $v['prounit_3']>0 ? $v['prounit_3'] : 0;
                    $ggdata['prounit_4'] = $v['prounit_4']>0 ? $v['prounit_4'] : 0;
                    $ggdata['prounit_5'] = $v['prounit_5']>0 ? $v['prounit_5'] : 0;
                }
                if(getcustom('member_goldmoney_silvermoney')){
                    if($ShopSendGoldmoney){
                        $ggdata['givegoldmoney']   = $v['givegoldmoney'];
                    }
                    if($ShopSendSilvermoney){
                        $ggdata['givesilvermoney'] = $v['givesilvermoney'];
                    }
    	        }
                if(getcustom('gufeng_waimao_custom')){
                    $ggdata['product_reach_days'] = $v['product_reach_days']>0?(strtotime($v['product_reach_days'])+86400-1):'';
                    $ggdata['store_money'] = $v['store_money'];
                    $ggdata['tiedan_price'] = $v['tiedan_price'];
                    $ggdata['fuwu_price'] = $v['fuwu_price'];
                }
              
    			$guige = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('ks',$ks)->find();
                if(getcustom('shop_product_log')){
                    $old_guiges[$ks] = $guige;
                    $new_guiges[$ks] = $ggdata;
                }
                if($bid_product_check && $product){
                    //商家商品审核并且是编辑状态（审核表与规格表主键各自独立，写入审核表不携带规格表id，避免两表自增游标不一致导致主键冲突）
                    $guige = $guige ?: ['aid'=>aid];
                    $auditggdata= array_merge($guige, $ggdata);
                    unset($auditggdata['id']);
                    Db::name('shop_guige_audit')->insert($auditggdata);
                }else{
                    if($guige){
                        Db::name('shop_guige')->where('aid', aid)->where('id', $guige['id'])->update($ggdata);
                        $ggid = $guige['id'];
                    }else{
                        $ggdata['aid'] = aid;
                        $ggid = Db::name('shop_guige')->insertGetId($ggdata);
                    }
                    if($bid_product_check && !$product){
                        $auditggdata = Db::name('shop_guige')->where('aid', aid)->where('id', $ggid)->find();
                        //首次添加商品时也添加待审核数据（不携带规格表id，审核表自行分配主键）
                        unset($auditggdata['id']);
                        Db::name('shop_guige_audit')->insert($auditggdata);
                    }
                }
    			if(getcustom('product_stock_record')){
    				if($ggdata['stock']!=$guige['stock']){
    					$stock = $ggdata['stock']-$guige['stock'];
    					$rs = \app\model\ShopProduct::addStockRecord($proid,$ggid,$stock);
    				}
    			}
    			$newggids[] = $ggid;
    		}
            if(!$bid_product_check){
    		    Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('id','not in',$newggids)->delete();
            }
            if(getcustom('shop_product_jialiao')){
                $jl = input('param.jl');
                $insertdata = [];
                $updateid = [];
                for($i=0;$i < count($jl['title']);$i++){
                    if(!$jl['id'][$i]){
                        $insertdata[] = [
                            'aid' => aid,
                            'bid' => bid,
                            'proid' => $proid,
                            'title' =>$jl['title'][$i],
                            'price' => $jl['price'][$i],
                            'limit_num' =>$jl['limit_num'][$i],
                            'createtime' => time()
                        ];

                    }else{
                        $updateid[]= $jl['id'][$i];
                        $updata = [
                            'title' =>$jl['title'][$i],
                            'price' => $jl['price'][$i],
                            'limit_num' =>$jl['limit_num'][$i],
                        ];
                        Db::name('shop_product_jialiao')->where('id',$jl['id'][$i])->update($updata);
                    }
                }
                //删除
                $oldid = Db::name('shop_product_jialiao')->where('proid',$proid)->column('id');
                $diff_id = array_diff($oldid,$updateid);
                if($diff_id){
                    Db::name('shop_product_jialiao')->where('id','in',$diff_id)->delete();
                }
                Db::name('shop_product_jialiao')->insertAll($insertdata);
            }
        }
        if(getcustom('extend_exchange_card_product_pickuptime')){
			//提货时间
			if($this->auth_data == 'all' || in_array('ExchangeCardProductPickuptime',$this->auth_data)){
				//把提货日期数据存入数据库
				if($data['product_pickuptime'] && $productPickuptimeDataNews){
					$updatetime = time();
					foreach($productPickuptimeDataNews as $ppdv){
						$ppdv['proid'] = $proid;
						$ppdv['updatetime'] = $updatetime;
						$id = 0;
						if($ppdv['proid']){
							//查询该日期是否存在
							$product_pickuptime = Db::name('shop_product_pickuptime')->where('pickuptime',$ppdv['pickuptime'])->where('proid',$proid)->where('aid',aid)->field('id')->find();
							if($product_pickuptime) $id = $product_pickuptime['id'];
						}
						if($id){
							Db::name('shop_product_pickuptime')->where('id',$id)->update($ppdv);
						}else{
							Db::name('shop_product_pickuptime')->insert($ppdv);
						}
					}
					unset($ppdv);
					//删除不存在的提货时间
					Db::name('shop_product_pickuptime')->where('proid',$proid)->where('updatetime','<',$updatetime)->where('aid',aid)->delete();
				}
        	}
		}        
		$this->tongbuproduct($proid);
		if(getcustom('product_sync_business')){
            $this->businessProcopy($proid,1);
        }
        //旺店通同步
        if(getcustom('erp_wangdiantong')){
            $c = new \app\custom\Wdt(aid,bid);
            $c->goodsSpecPush($proid);
        }
        if(getcustom('erp_hupun')){
            //万里牛同步
            $wln = new \app\custom\Hupun(aid);
            $wln->productPush($proid);
        }

		\app\common\Wxvideo::updateproduct($proid);
         
        if(getcustom('shop_product_log')){
            //记录产品修改记录
            \app\model\ShopProduct::recordProductLog(aid,bid,$data,$old_guiges,$new_guiges,$this->uid);
        }
		
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	//改价格
	public function changeprice(){
		$proid = input('post.proid/d');
		$product = Db::name('shop_product')->where('aid',aid)->where('id',$proid)->find();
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
        if(getcustom('extend_supply_center')){
            if($product['source'] && $product['source'] == 'supply_center' ){
                 showmsg('该商品不支持修改价格');
            }
        }
        $shopset = getShopSet(aid);
		if($product['lvprice']==1){
            $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
            $default_cid = $default_cid ? $default_cid : 0;
            $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
			$defaultlvid = $levellist[0]['id'];
			$sellprice_field = 'sell_price_'.$defaultlvid;
		}else{
			$sellprice_field = 'sell_price';
		}
        if(getcustom('shop_product_log')){
            $old_guiges = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->column('*','ks');
        }

		$sell_price = 0;$market_price = 0;$cost_price = 0;$lvprice_data = [];$i=0;
		foreach(input('post.option/a') as $ks=>$v){
			if($i==0 || $v[$sellprice_field] < $sell_price){
				$sell_price = $v[$sellprice_field];
				$market_price = $v['market_price'];
				$cost_price = $v['cost_price'];
				if($product['lvprice']==1){
					$lvprice_data = [];
					foreach($levellist as $lv){
						$lvprice_data[$lv['id']] = $v['sell_price_'.$lv['id']];
					}
				}
			}
			$i++;
		}
		$data = [];
		if($product['lvprice']==1){
			$data['lvprice_data'] = json_encode($lvprice_data);
		}
		$data['market_price'] = $market_price;
		$data['cost_price'] = $cost_price;
		$data['sell_price'] = $sell_price;
		$data['stock'] = 0;
		foreach(input('post.option/a') as $v){
			$data['stock'] += $v['stock'];
		}
        //商品库存为0时自动下架隐藏
        if(getcustom('product_delisted_soldout')) {
            if($data['stock'] <= 0 && $shopset['product_delisted_soldout'] == 1){
                $data['status'] = 0;
            }
        }
        if(getcustom('product_presell')){
        	$presellAuth = false;
            if($this->auth_data == 'all' || in_array('ProductPresellAuth',$this->auth_data)){
                $presellAuth = true;
            }
            if($presellAuth){
            	//商品预售
	        	if(bid){
	        		$presell = Db::name('business')->where('id',bid)->value('presell');
	        		$presellAuth = $presell??false;
	        	}else{
	        		$presell = getShopSet(aid,'presell');
	        		$presellAuth = $presell??false;
	        	}
            }
        	if($presellAuth){
        		if($product['presell']){
	        		if($product['presell_earnest_money']>0 && $product['presell_earnest_money']>=$product['sell_price']){
	        			return json(['status'=>0,'msg'=>'该商品开启预售功能，定金金额为'.$product['presell_earnest_money'].'元，定金金额必须小于所有规格价格']);
	        		}
        		}
        	}else{
        		$data['presell'] = 0;
        	}
        }
        if(getcustom('shop_product_copy_checked')){
            $bset = getBusinessSysset(aid);
            if(bid > 0 && $bset['product_check'] == 1){
                $data['ischecked'] = 0;
            }
        }
        $bset = getBusinessSysset(aid);
        //是否开启商品审核
        $bid_product_check = (bid > 0 && $bset && $bset['product_check'] == 1);
        if($bid_product_check){
            $oldSpecs = Db::name('shop_guige')
                ->where('aid',aid)
                ->where('proid',$proid)
                ->field('id as ggid,ks,market_price,cost_price,sell_price,stock')
                ->select()->toArray();
            $newSpecs = input('post.option/a');
            $bid_product_check = $this->isProductAudit([],[],$oldSpecs,$newSpecs,false); //只修改库存不需要审核
        }
        //多商户商品审核期间不更新商品表
        if($bid_product_check){
            $product_audit = Db::name('shop_product_audit')->where('id', $product['id'])->find();
            if($product_audit){
                $data['ischecked'] = 0; //待审核
                Db::name('shop_product_audit')->where('id', $product['id'])->update($data);
            }else{
                $auditData = array_merge($product, $data);
                $auditData['ischecked'] = 0; //待审核
                Db::name('shop_product_audit')->insert($auditData);
            }
            Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update(['ischecked'=>0]);
        }else{
            Db::name('shop_product')->where('aid',aid)->where('id',$proid)->update($data);
        }
		foreach(input('post.option/a') as $ks=>$v){
			$ggdata = [];
			$ggdata['market_price'] = $v['market_price']>0 ? $v['market_price']:0;
			$ggdata['cost_price'] = $v['cost_price']>0 ? $v['cost_price']:0;
			$ggdata['sell_price'] = $v['sell_price']>0 ? $v['sell_price']:0;
			$ggdata['stock'] = $v['stock']>0 ? $v['stock']:0;
			$lvprice_data = [];
			if($product['lvprice']==1){
				$ggdata['sell_price'] = $v['sell_price_'.$levellist[0]['id']]>0 ? $v['sell_price_'.$levellist[0]['id']]:0;
				foreach($levellist as $lv){
					$sell_price = $v['sell_price_'.$lv['id']]>0 ? $v['sell_price_'.$lv['id']]:0;
					$lvprice_data[$lv['id']] = $sell_price;
				}
				$ggdata['lvprice_data'] = json_encode($lvprice_data);
			}
            //多商户商品审核期间不更新商品表（审核表与规格表主键各自独立，按 proid+ks 定位待审规格行）
            if($bid_product_check){
                $guige_audit = Db::name('shop_guige_audit')->where('aid',aid)->where('proid',$proid)->where('ks',$ks)->find();
                if($guige_audit){
                    Db::name('shop_guige_audit')->where('id', $guige_audit['id'])->update($ggdata);
                }else{
                    $guigedata = Db::name('shop_guige')->where('aid',aid)->where('id',$v['ggid'])->find();
                    $auditData = array_merge($guigedata ?: [], $ggdata);
                    $auditData['proid'] = $proid;
                    $auditData['ks'] = $ks;
                    unset($auditData['id']);
                    Db::name('shop_guige_audit')->insert($auditData);
                }
            }else{
			    Db::name('shop_guige')->where('aid',aid)->where('id',$v['ggid'])->update($ggdata);
            }
		}
        if(getcustom('erp_wangdiantong')) {
            $c = new \app\custom\Wdt(aid,bid);
            $c->goodsSpecPush($proid);
        }
		\app\common\Wxvideo::update_without_audit($proid);

        if(getcustom('shop_product_log')){
            //记录产品修改记录
            $new_product = Db::name('shop_product')->where('aid',aid)->where('id',$proid)->find();
            $new_guiges = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->column('*','ks');
            \app\model\ShopProduct::recordProductLog(aid,bid,$new_product,$old_guiges,$new_guiges,$this->uid);
        }
        \app\common\System::plog('商城商品修改价格，商品ID：'.$proid);
        return json(['status'=>1,'msg'=>'操作成功']);
	}

	
	//批量改价
	public function batchChangeprice(){
		$ids = input('post.ids/a');
		$type = input('post.batchchangeprice_type');
		$type2 = input('post.batchchangeprice_type2');
		$cid = input('post.batchchangeprice_cid');
		$where = [];
		$where[] = ['aid','=',aid];
		if($type == 0){
			if(!$ids) showmsg('请选择商品');
			$where[] = ['id','in',$ids];
		}else{
			if(!$cid) showmsg('请选择分类');
			//子分类
			$clist = Db::name('shop_category')->where('aid',aid)->where('pid',$cid)->column('id');
			if($clist){
				$clist2 = Db::name('shop_category')->where('aid',aid)->where('pid','in',$clist)->column('id');
				$cCate = array_merge($clist, $clist2, [$cid]);
				if($cCate){
					$whereCid = [];
					foreach($cCate as $k => $c2){
						$whereCid[] = "find_in_set(".intval($c2).",cid)";
					}
					$where[] = Db::raw(implode(' or ',$whereCid));
				}
			} else {
				$where[] = Db::raw("find_in_set(".intval($cid).",cid)");
			}
		}
		if(getcustom('extend_supply_center')){
            $where[] = ['source','<>','supply_center'];
        }
		$prolist = Db::name('shop_product')->where($where)->select()->toArray();
		if(!$prolist) showmsg('未查找到可修改的商品');
		
		$default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
		$default_cid = $default_cid ? $default_cid : 0;
		$levellist = Db::name('member_level')->where('aid',aid)->where('cid',$default_cid)->order('sort,id')->select()->toArray();
		$defaultlvid = $levellist[0]['id'];
		if(getcustom('admin_user_business_range')){
			$limitbids = [];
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
            }
            if(getcustom('extend_supply_center')){
                if($product['source'] && $product['source'] == 'supply_center' ){
                    continue;
                }
            }
			$updata = [];
			//先更新规格表
			$gglist = Db::name('shop_guige')->where('proid',$product['id'])->select()->toArray();
			$minlvprice_data = [];$i=0;$sell_price = 0;$minsell_price = 0;
			foreach($gglist as $gg){
				if($product['lvprice']==1){
					$ismin = 0;
					$oldlvpirce_data = json_decode($gg['lvprice_data'],true);
					$lvprice_data = [];$j=0;
					foreach($levellist as $lv){
						if(input('post.batchchangeprice_num_'.$lv['id']) === ''){
							$this_price = $oldlvpirce_data[$lv['id']];
						}elseif($type2==0){
							$this_price = round(input('post.batchchangeprice_num_'.$lv['id'].'/f') + $gg['cost_price'],2);
						}else{
							$this_price = round((input('post.batchchangeprice_num_'.$lv['id'].'/f')/100 + 1 ) * $gg['cost_price'],2);
						}
						$lvprice_data[$lv['id']] = $this_price;
						if($j==0 && ($i==0 || $this_price < $minsell_price)){
							$minsell_price = $this_price;
							//$minlvprice_data[$lv['id']] = $this_price;
							$ismin = 1;
						}
						$j++;
					}
					if($ismin == 1) $minlvprice_data = $lvprice_data;
					if(json_encode($lvprice_data) != $gg['lvprice_data']){
						Db::name('shop_guige')->where('id',$gg['id'])->update(['lvprice_data'=>json_encode($lvprice_data)]);
					}
				}else{
					if(input('post.batchchangeprice_num_'.$defaultlvid) === ''){
						$this_price = $gg['sell_price'];
					}elseif($type2==0){
						$this_price = round(input('post.batchchangeprice_num_'.$defaultlvid.'/f') + $gg['cost_price'],2);
					}else{
						$this_price = round((input('post.batchchangeprice_num_'.$defaultlvid.'/f')/100 + 1 ) * $gg['cost_price'],2);
					}
					if($i==0 || $minsell_price > $this_price) $minsell_price = $this_price;
					if($this_price != $gg['sell_price']){
						Db::name('shop_guige')->where('id',$gg['id'])->update(['sell_price'=>$this_price]);
					}
				}
				$i++;
			}
			$needupdate = 0;
			if($product['lvprice']==1){
				$updata['lvprice_data'] = json_encode($minlvprice_data);
				if($updata['lvprice_data'] != $product['lvprice_data']) $needupdate = 1;
			}
			$updata['sell_price'] = $minsell_price;
			if($updata['sell_price'] != $product['sell_price']) $needupdate = 1;
			if($needupdate){
				Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($updata);
			}
		}
        \app\common\System::plog('商城商品批量修改价格，ID：'.implode(',',$ids));
        return json(['status'=>1,'msg'=>'操作成功']);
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
            if(!getcustom('business_copy_product')) {
                $where[] = ['linkid', '=', 0];
            }
		}
		$prolist = Db::name('shop_product')->where($where)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'无可操作的商品']);
		if(getcustom('admin_user_business_range')){
			$newids = $limitbids = [];
        }
        $err_num = 0;
		foreach($prolist as $product){
            if($st==1 && $product['ischecked']==0){
                $err_num++;
                continue;
            }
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
            $updata = [];
			$updata['status']=$st;
			if(getcustom('supply_yongsheng')){
				if($st != 0) $updata['source_status_msg'] = '';
			}
			if(getcustom('extend_supply_center')){
                 if($st == 1 && $product['source'] && $product['source'] == 'supply_center' ){
                    $idsnum = count($ids);
                    //查询选品中心
                    $center_product = Db::name('supply_center_product')->where('id',$product['sproid'])->where('aid',1)->find();
                    if(!$center_product){
                        if($idsnum == 1){
                             return json(['status'=>0,'msg'=>'上架失败，该商品对应的选品中心商品不存在']);
                        }else{
                            continue;
                        }
                    }
                    if($center_product['checkstatus'] != 1){
                        if($idsnum == 1){
                             return json(['status'=>0,'msg'=>'上架失败，该商品对应的选品中心商品未审核通过']);
                        }else{
                            continue;
                        }
                    }
                }
            }
			Db::name('shop_product')->where('id',$product['id'])->update($updata);
        }
        if(getcustom('admin_user_business_range')){
			$ids = $newids;
			if(!$ids) return json(['status'=>0,'msg'=>'无可操作的商品']);
        }
		
		$this->tongbuproduct($ids);
		if($st == 0){
			\app\common\Wxvideo::delisting($ids);
		}else{
			\app\common\Wxvideo::listing($ids);
		}
        if(getcustom('product_sync_business')){
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['plate_id','in',$ids];
            Db::name('shop_product')->where($where)->update(['status'=>$st]);
        }
        if(getcustom('erp_wangdiantong')) {
            $c = new \app\custom\Wdt(aid,bid);
            $c->goodsSpecPush($ids);
        }
		\app\common\System::plog('商城商品改状态'.implode(',',$ids));
        $msg = '';
		if($err_num>0) $msg = '有'.$err_num.'个商品由于未审核通过，不可操作上架<br>';
		return json(['status'=>1,'msg'=>'操作成功！'.$msg]);
	}
	//审核
	public function setcheckst(){
		$st = input('post.st/d');
		$id = input('post.id/d');
		$reason = input('post.reason');
		$product = Db::name('shop_product')->where('id',$id)->where('aid',aid)->find();
		if(!$product) return json(['status'=>0,'msg'=>'无可操作的商品']);
		if(getcustom('admin_user_business_range')){
			if(bid == 0 && $product['bid']!= 0){
				//管理商户范围
		        $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	            if($limitbids && !in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
			}
        }
        //商户商品审核通过时 用审核数据覆盖商品信息
        if($st == 1 && $product['bid'] > 0){
            $product_audit = Db::name('shop_product_audit')->where('id', $id)->find();
            if($product_audit){
                //覆盖商品
                $product_audit['ischecked'] = 1;
                $product_audit['check_reason'] = $reason;
                if($product['status']==0 && $product_audit['status']==1){
                    $product_audit['status'] = 1;
                }
                Db::name('shop_product')->where('id', $id)->update($product_audit);

                //覆盖规格：审核表与规格表主键各自独立，按 proid+ks 对齐，已存在规格原地更新保持原id，新增规格才插入，审核中已删除的规格才移除
                $gglist = Db::name('shop_guige_audit')->where('proid', $id)->select()->toArray();
                if($gglist){
                    $newks = [];
                    foreach($gglist as $val){
                        unset($val['id']);
                        $live = Db::name('shop_guige')->where('aid',aid)->where('proid',$id)->where('ks',$val['ks'])->find();
                        if($live){
                            Db::name('shop_guige')->where('id',$live['id'])->update($val);
                        }else{
                            Db::name('shop_guige')->insert($val);
                        }
                        $newks[] = $val['ks'];
                    }
                    //移除本次审核中已删除的规格（含历史无 ks 的脏数据，保持与原"全量覆盖"行为一致）
                    Db::name('shop_guige')->where('aid',aid)->where('proid',$id)->where('ks','not in',$newks)->delete();
                    Db::name('shop_guige')->where('aid',aid)->where('proid',$id)->whereNull('ks')->delete();
                }

                //删除审核内容
                Db::name('shop_product_audit')->where('id', $id)->delete();
                Db::name('shop_guige_audit')->where('proid', $id)->delete();

                \app\common\System::plog('商城商品审核通过并覆盖数据'.$id);
                return json(['status'=>1,'msg'=>'操作成功']);
            }
        }
        if($st == 2 && $product['bid'] > 0) {
            $product_audit = Db::name('shop_product_audit')->where('id', $id)->find();
            if ($product_audit) {
                Db::name('shop_product_audit')->where('id',$id)->where('aid',aid)->update(['ischecked'=>$st,'check_reason'=>$reason]);
            }
        }

        Db::name('shop_product')->where('id',$id)->where('aid',aid)->update(['ischecked'=>$st,'check_reason'=>$reason]);
		\app\common\System::plog('商城商品审核状态'.$id);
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
			if(!getcustom('business_copy_product')){
                $where[] = ['linkid','=',0];
            }
		}
		$prolist = Db::name('shop_product')->where($where)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'无可操作的商品']);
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

            if(getcustom('shop_product_log')){
                $old_guiges = Db::name('shop_guige')->where('aid',aid)->where('proid',$pro['id'])->column('*','ks');
            }
			Db::name('shop_product')->where('id',$pro['id'])->delete();
			Db::name('shop_guige')->where('aid',aid)->where('proid',$pro['id'])->delete();
            Db::name('shop_product_audit')->where('id',$pro['id'])->delete();
            Db::name('shop_guige_audit')->where('proid',$pro['id'])->delete();
			if(getcustom('plug_businessqr') && $pro['bid']==-1){
				$prolist2 = Db::name('shop_product')->where('linkid',$pro['id'])->select();
				foreach($prolist2 as $pro2){
					Db::name('shop_product')->where('id',$pro2['id'])->delete();
					Db::name('shop_guige')->where('aid',aid)->where('proid',$pro2['id'])->delete();
				}
			}
            if(getcustom('shop_product_jialiao')){
                Db::name('shop_product_jialiao')->where('aid',aid)->where('proid', $pro['id'])->delete();
            }
            if($pro['wxvideo_product_id']){
                \app\common\Wxvideo::deleteproduct($pro['id']);
            }
            if(getcustom('shop_product_log')){
                //记录产品修改记录
                \app\model\ShopProduct::recordProductLog(aid,bid,$pro,$old_guiges,[],$this->uid);
            }
            if(getcustom('extend_exchange_card_product_pickuptime')){
				//删除提货时间
				Db::name('shop_product_pickuptime')->where('proid',$pro['id'])->where('aid',aid)->delete();
			}
		}
		if(getcustom('admin_user_business_range')){
			$ids = $newids;
			if(!$ids) return json(['status'=>0,'msg'=>'无可操作的商品']);
        }
        if(getcustom('product_sync_business')){
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['plate_id','in',$ids];
            $prolist = Db::name('shop_product')->where($where)->select();
            foreach($prolist as $pro){
                Db::name('shop_product')->where('id',$pro['id'])->delete();
                Db::name('shop_guige')->where('aid',aid)->where('proid',$pro['id'])->delete();
            }
        }
		\app\common\System::plog('商城商品删除'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//复制商品
	public function procopy(){
        $where = [];
        if(bid > 0){
            $where[] = ['bid','=',bid];
        }
		$product = Db::name('shop_product')->where('aid',aid)->where($where)->where('id',input('post.id/d'))->find();
		if(!$product) return json(['status'=>0,'msg'=>'商品不存在,请重新选择']);
        if(getcustom('extend_supply_center')){
            if($product['source'] && $product['source'] == 'supply_center' ){
                 showmsg('该商品不支持复制');
            }
        }
		if(getcustom('admin_user_business_range')){
        	if(bid == 0 && $product['bid']!= 0){
	            //管理商户范围
	            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	            if($limitbids){
	                if(!in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
	            }
	        }
	    }
		$gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
		$data = $product;
		$data['name'] = '复制-'.$data['name'];
        if($data['detail']){
            //处理tab组件
            $detail = json_decode($data['detail'],true);
            if($detail){
                foreach ($detail as $k => $item){
                    if($item['temp'] == 'tab'){
                        $detail[$k]['id'] = $item['id'].rand(0,9999);
                        $tablist = Db::name('designerpage_tab')->where('aid',aid)->where('tabid',$item['id'])->select()->toArray();
                        if($tablist){
                            foreach ($tablist as $k2 => $item2){
                                unset($item2['id']);
                                $item2['tabid'] = $detail[$k]['id'];
                                Db::name('designerpage_tab')->insert($item2);
                            }
                        }
                    }
                }
                $data['detail'] = json_encode($detail);
            }
        }
		unset($data['id']);
		unset($data['wxvideo_product_id']);
		unset($data['wxvideo_edit_status']);
		unset($data['wxvideo_status']);
		unset($data['wxvideo_reject_reason']);
		$data['status'] = 0;
		if(getcustom('image_search')){
			$data['is_copy'] = 1;
		}

        $bid_product_check = false;
        if(getcustom('shop_product_copy_checked')){
            $bset = getBusinessSysset(aid);
            if(bid > 0 && $bset['product_check'] == 1){
                $data['ischecked'] = 0;
            }
            $bid_product_check = (bid > 0 && $bset && $bset['product_check'] == 1); //多商户开启商品审核功能 添加商品不需要审核
        }
		$newproid = Db::name('shop_product')->insertGetId($data);
        if($bid_product_check) {
            $auditData = Db::name('shop_product')->where('aid', aid)->where('id', $newproid)->find();
            $auditData['ischecked'] = 0; //待审核
            Db::name('shop_product_audit')->insert($auditData);
            //插入完待审核数据后再把原产品更改为下架状态，审核通过时再更新原产品的上架类型（主要涉及到上架周期类的设置）
            Db::name('shop_product')->where('aid',aid)->where('id',$newproid)->update(['status'=>0]);
        }
		foreach($gglist as $gg){
			$ggdata = $gg;
			$ggdata['proid'] = $newproid;
			unset($ggdata['id']);
			unset($ggdata['linkid']);
			$newggid = Db::name('shop_guige')->insertGetId($ggdata);
            if($bid_product_check ){
                $auditggdata = Db::name('shop_guige')->where('aid', aid)->where('id', $newggid)->find();
                //首次添加商品时也添加待审核数据（不携带规格表id，审核表自行分配主键）
                unset($auditggdata['id']);
                $ggid = Db::name('shop_guige_audit')->insertGetId($auditggdata);
            }
		}
		if(getcustom('shop_product_jialiao')){
            $jialiaolist = Db::name('shop_product_jialiao')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
            foreach ($jialiaolist as $jk=>$jv){
                $jldata = $jv;
                $jldata['proid'] = $newproid;
                unset($jldata['id']);
                Db::name('shop_product_jialiao')->insert($jldata);
            }
        }
		$this->tongbuproduct($newproid);
		\app\common\System::plog('商城商品复制'.$newproid);
		return json(['status'=>1,'msg'=>'复制成功','proid'=>$newproid]);
	}
	//获取分类信息
	public function getcategory(){
		if(!session('BST_ID')) return json(['status'=>0,'msg'=>'无权限操作']);
		$toaid = input('param.toaid/d');
		//分类
		$clist = Db::name('shop_category')->Field('id,name')->where('aid',$toaid)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$child = Db::name('shop_category')->Field('id,name')->where('aid',$toaid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
			foreach($child as $k2=>$v2){
				$child2 = Db::name('shop_category')->Field('id,name')->where('aid',$toaid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
				$child[$k2]['child'] = $child2;
			}
			$clist[$k]['child'] = $child;
		}
		return json(['status'=>1,'data'=>$clist]);
	}
	//复制到其他账号商品
	public function userProcopy(){
        set_time_limit(0);
        ini_set('memory_limit',-1);
		if(!session('BST_ID')) return json(['status'=>0,'msg'=>'无权限操作']);
		$ids = input('post.ids/a');
        $togroupid = input('param.togroupid');
		$toaid = input('param.toaid');
		$tocid = input('param.tocid');
		if(!$toaid && !$togroupid) return json(['status'=>0,'msg'=>'请选择账号']);
		if(!$tocid && !$togroupid) return json(['status'=>0,'msg'=>'请选择分类']);
		if(!$ids) $ids = array(input('post.id/d'));
		$where = [];
		$where[] = ['aid','=',aid];
		//$where[] = ['bid','=',bid];
		$where[] = ['id','in',$ids];
        if(getcustom('supply_zhenxin') || getcustom('extend_supply_center')){
            $where[] = ['source','=',''];
        }
		$prolist = Db::name('shop_product')->where($where)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'商品不存在,请重新选择']);

        if(!$toaid && $togroupid){
            if(getcustom('admin_user_group')){
                $toaidArr = Db::name('admin')->where('group_id',$togroupid)->column('id');
                if(empty($toaidArr)) return json(['status'=>0,'msg'=>'该分组下没有账号,请重新选择']);
            }
        }else{
            $toaidArr = [$toaid];
        }

		foreach($prolist as $product){
            if(getcustom('extend_supply_center')){
                //处理选品中心
                if($product['source'] && $product['source'] == 'supply_center'){
                    continue;
                }
            }
			$gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
			$data = $product;
            foreach ($toaidArr as $toaid){
                $data['aid'] = $toaid;
                $data['bid'] = 0;
                $data['name'] = $data['name'];
                $data['cid'] = $tocid;
                //$data['status'] = 0;
                unset($data['id']);
                unset($data['wxvideo_product_id']);
                unset($data['wxvideo_edit_status']);
                unset($data['wxvideo_status']);
                unset($data['wxvideo_reject_reason']);
                unset($data['gid']);
                if($data['detail']){
                    //处理tab组件
                    $detail = json_decode($product['detail'],true);
                    if($detail){
                        foreach ($detail as $k => $item){
                            if($item['temp'] == 'tab'){
                                $detail[$k]['id'] = 'M'.time().rand(1000,9999);
                                $tablist = Db::name('designerpage_tab')->where('aid',aid)->where('tabid',$item['id'])->select()->toArray();
                                if($tablist){
                                    foreach ($tablist as $k2 => $item2){
                                        unset($item2['id']);
                                        $item2['aid'] = $toaid;
                                        $item2['tabid'] = $detail[$k]['id'];
                                        Db::name('designerpage_tab')->insert($item2);
                                    }
                                }
                            }
                        }
                        $data['detail'] = json_encode($detail);
                    }
                }
                $newproid = Db::name('shop_product')->insertGetId($data);
                foreach($gglist as $gg){
                    $ggdata = $gg;
                    $ggdata['proid'] = $newproid;
                    $ggdata['aid'] = $toaid;
                    unset($ggdata['id']);
                    unset($ggdata['linkid']);
                    Db::name('shop_guige')->insert($ggdata);
                }
            }
		}
		//$msg = '商城商品复制到账号'.input('post.userid/d').'/'.implode(',',$ids);
		//\app\common\System::plog($msg);
		return json(['status'=>1,'msg'=>'复制成功']);
	}
	//商品导入媒体资源：按归属智能复制（跨商城、跨商户导入时避免与原商城共用文件）
	private function transferMedia($url){
		if(!$url) return '';
		return \app\common\Pic::transfer($url,aid,bid);
	}
	//商品导入媒体资源：替换富文本详情内所有图片地址
	private function transferMediaInHtml($html){
		if(!$html) return $html;
		preg_match_all("/<img .*?src=[\'|\"](.*?)[\'|\"].*?[\/]?>/",$html,$match);
		if(empty($match[1])) return $html;
		foreach($match[1] as $old){
			$new = $this->transferMedia($old);
			if($new && $new != $old) $html = str_replace($old,$new,$html);
		}
		return $html;
	}
	//商品导入模板（demo_product3.xlsx）列名，用于把列序不一致的导出文件对齐到模板列序
	const IMPORT_COL_TITLE = ['商品ID','明细ID','商品编码','规格编码','颜色','规格','其他规格','商品图片','商品详情（图片列表）','规格图片','商品名称','SKU商品简称','商品卖点','商品描述','宝贝链接','库存','重量','销售价','市场价','成本价','1级供货价','2级供货价','3级供货价','4级供货价','5级供货价','商品分类','商品分组','商品服务','商品类型','配送模板类型','模板信息','分红设置','团队分红设置','团队分红比例','股东分红设置','股东分红比例','区域代理分红设置','区域代理分红比例','积分抵扣设置','积分抵扣设置比例','显示条件','购买条件','销量','状态','商品主图','商品视频','商品详情（富文本）'];
	//按导入模板列名重排一行数据，表头中不存在的列填空（导出没有分红占位列，导入不读取这7列）
	private function alignProductRow($data,$headIdx){
		$row = [];
		foreach(self::IMPORT_COL_TITLE as $title){
			$col = isset($headIdx[$title])?$headIdx[$title]:-1;
			$row[] = $col >= 0 && isset($data[$col]) ? $data[$col] : '';
		}
		return $row;
	}
	//导入商品
	public function importexcel(){
		set_time_limit(0);
		ini_set('memory_limit',-1);
		$file = input('post.file');
		if(!$file) return json(['status'=>0,'msg'=>'请上传excel文件']);

		//整表一次处理，便于按「商品编码」合并同一商品的多规格行
		$exceldata = $this->import_excel($file,1,'all',false);
		array_shift($exceldata);//去除表头
		$cateArr = Db::name('shop_category')->where('aid',aid)->column('name','id');
		$cateArr = array_flip($cateArr);
		$groupArr = Db::name('shop_group')->where('aid',aid)->column('name','id');
		$groupArr = array_flip($groupArr);
		$fuwuArr = Db::name('shop_fuwu')->where('aid',aid)->column('name','id');
		$fuwuArr = array_flip($fuwuArr);

		$insertnum = 0;
		$updatenum = 0;
		$procode_map = [];//本批次「商品编码」=> 商品ID，同编码的多行合并为同一商品的多规格
        if(bid > 0){
            $bset = getBusinessSysset(aid);
            //多商户商品审核状态
        }
		Db::startTrans();
		$lastProcode = '';//多规格商品的续行商品级字段留空，这里记录上一个商品编码供继承
		$lastProid = 0;//商品没有商品编码时，记录上一行的商品ID，供续行并入同一商品
		foreach($exceldata as $hang=>$data){
            //整行空白才跳过：多规格商品的续行只在规格级列有值（商品名称/商品编码等留空），不能因商品名称为空就跳过
            if(empty(array_filter($data))){
                continue;
            }
			$indata = [];
			$indata['aid'] = aid;
			$indata['bid'] = bid;
			$indata['name'] = $data[0];
			$indata['print_name'] = $data[1]?$data[1]:'';//商品别名

			$pic = $data[4]?$data[4]:'';
			if($pic){
				if(strpos($pic,'//')===0) $pic = 'https:'.$pic;
				$pic = $this->transferMedia($pic);
			}
			$indata['pic'] = $pic;

			//规格处理：颜色(第15列) 规格(第16列) 其他规格(第17列)
			//旧版文件无此三列，$guige为空，按单规格导入，逻辑与原来一致
			$guige = [];
			$guige_str = '';
			if(!getcustom('product_field_buy')){
				$guige_k = 0;
				if(!empty($data[14])){
					$guige[] = ['k'=>$guige_k,'title'=>'颜色','items'=>[['k'=>0,'title'=>$data[14]]]];
					$guige_str .= $data[14].',';
					$guige_k++;
				}
				if(!empty($data[15])){
					$guige[] = ['k'=>$guige_k,'title'=>'规格','items'=>[['k'=>0,'title'=>$data[15]]]];
					$guige_str .= $data[15].',';
					$guige_k++;
				}
				//其他规格(例：内存:16,硬盘:512)
				if(!empty($data[16])){
					foreach(explode(',',$data[16]) as $guige_group){
						$guige_name_arr = explode(':',$guige_group);
						if(count($guige_name_arr)!=2){
							Db::rollback();
							return json(['status'=>0,'msg'=>'导入失败，第'.($hang+2).'行其他规格格式错误']);
						}
						$guige[] = ['k'=>$guige_k,'title'=>$guige_name_arr[0],'items'=>[['k'=>0,'title'=>$guige_name_arr[1]]]];
						$guige_str .= $guige_name_arr[1].',';
						$guige_k++;
					}
				}
				$guige_str = rtrim($guige_str,',');
			}
			//同一商品编码且带规格的行，合并到同一商品，不重复建商品
			//商品编码留空时沿用上一行的编码（多规格商品的续行），保证能按编码合并到同一商品
			if(!empty($data[2])) $lastProcode = $data[2];
			$procode = $lastProcode;
			//既没有商品名称（非续行）又没有规格信息，视为无效行
			if(empty($data[0]) && !$guige){
				continue;
			}
			//合并到已有商品：优先按商品编码匹配；商品没有编码时，无商品名称的续行并入上一行的商品
			$merge_proid = 0;
			if($guige){
				if($procode && isset($procode_map[$procode])){
					$merge_proid = $procode_map[$procode];
				}elseif(empty($data[0]) && $lastProid){
					$merge_proid = $lastProid;
				}
			}
			if($merge_proid){
				$exist = Db::name('shop_product')->where('aid',aid)->where('id',$merge_proid)->field('guigedata')->find();
				$guigedata = json_decode($exist['guigedata'],true);
				if(!is_array($guigedata)) $guigedata = [];
				//按规格维度合并规格项
				foreach($guige as $g){
					$found = false;
					foreach($guigedata as $gk=>$gv){
						if($gv['title'] === $g['title']){
							$items = array_column($gv['items'],'title');
							if(!in_array($g['items'][0]['title'],$items)){
								$guigedata[$gk]['items'][] = ['k'=>count($gv['items']),'title'=>$g['items'][0]['title']];
							}
							$found = true;
							break;
						}
					}
					if(!$found){
						$g['k'] = count($guigedata);
						$guigedata[] = $g;
					}
				}
				Db::name('shop_product')->where('aid',aid)->where('id',$merge_proid)->update(['guigedata'=>json_encode($guigedata,JSON_UNESCAPED_UNICODE)]);
				$this->insertProductGuige($merge_proid,$guigedata,$guige,$guige_str,$data,$indata['pic']);
				$lastProid = $merge_proid;
				continue;
			}
			$insertnum++;

			$pics = [];
			if($data[5]){
				foreach(explode(',',$data[5]) as $v){
					$pic = $v;
					if(strpos($pic,'//')===0) $pic = 'https:'.$pic;
					if($pic){
						$pic = $this->transferMedia($pic);
					}
					$pics[] = $pic;
				}
			}
			$indata['pics']      = $pics?implode(',',$pics):'';
			if($data[6]){
				$indata['video'] = $this->transferMedia($data[6]);//商品视频
			}
			$indata['sellpoint'] = $data[7]?$data[7]:'';
			if($data[8]){
				$cids = [];
				foreach(explode(',',$data[8]) as $v){
					if(!$cateArr[$v]){
						if(bid == 0){
							$cid = Db::name('shop_category')->insertGetId(['aid'=>aid,'name'=>$v,'sort'=>0]);
							$cids[] = $cid;
							$cateArr[$v] = $cid;
						}
					}else{
						$cids[] = $cateArr[$v];
					}
				}
				$indata['cid'] = implode(',',$cids);
			}
			if($data[9]){
				$gids = [];
				foreach(explode(',',$data[9]) as $v){
					if(!$groupArr[$v]){
						if(bid == 0){
							$gid = Db::name('shop_group')->insertGetId(['aid'=>aid,'name'=>$v,'sort'=>0]);
							$gids[] = $gid;
							$groupArr[$v] = $gid;
						}
					}else{
						$gids[] = $groupArr[$v];
					}
				}
				$indata['gid'] = implode(',',$gids);
			}
			if($data[10]){
				$fwids = [];
				foreach(explode(',',$data[10]) as $v){
					if(!$fuwuArr[$v]){
						$fwid = Db::name('shop_fuwu')->insertGetId(['aid'=>aid,'bid'=>bid,'name'=>$v,'sort'=>0]);
						$fuwuArr[$v] = $fwid;
					}else{
						$fwid = $fuwuArr[$v];
					}
					$fwids[] = $fwid;
				}
				$indata['fwid'] = implode(',',$fwids);
			}
			$indata['procode']   = $data[2]?$data[2]:'';
			$indata['guigedata'] = $guige ? json_encode($guige,JSON_UNESCAPED_UNICODE) : '[{"k":0,"title":"规格","items":[{"k":0,"title":"默认规格"}]}]';
			$indata['market_price'] = round($data[17],2);
			$indata['cost_price']   = round($data[18],2);
			$indata['sell_price']   = round($data[19],2);
			$indata['weight'] = intval($data[20]);
			$indata['stock']  = intval($data[21]);
			$indata['sales']  = intval($data[22]);
			if($data[12] == '已上架' || $data[12] == '上架'){
				$indata['status'] = 1;
			}else{
				$indata['status'] = 0;
			}
            if(bid > 0 && $bset['product_check'] == 1){
                $indata['ischecked'] = 0;
            }
			$indata['detail'] = jsonEncode([[
				'id'=>'M0000000000000',
				'temp'=>'richtext',
				'params'=>['bgcolor'=>'#FFFFFF','margin_x'=>0,'margin_y'=>0,'padding_x'=>0,'padding_y'=>0,'quanxian'=>['all'=>true],'platform'=>['all'=>true]],
				'data'=>'',
				'other'=>'',
				'content'=>$this->transferMediaInHtml($data[11])
			]]);
			if(getcustom('product_field_buy')){
                $indata['brand'] = $data[16] || $data[16] ===0 || $data[16] ==='0'?$data[16]:'';
                $indata['unit']  = $data[17] || $data[17] ===0 || $data[17] ==='0'?$data[17]:'';

                $time = trim($data[18]);
                if($time){
                	$d = 25569;
	                $t = 24 * 60 * 60;
	                $valid_time =  gmdate('Y-m-d ', ($time - $d) * $t);
	                $indata['valid_time'] = $valid_time;
                }else{
                	$indata['valid_time'] = '';
                }
                $indata['remark'] = $data[19] || $data[19] ===0 || $data[19] ==='0'?$data[19]:'';
                $indata['guige']  = $data[20] || $data[20] ===0 || $data[20] ==='0'?$data[20]:'';
                $indata['barcode'] = $data[21]?$data[21]:'';
            }else{
            	$indata['barcode'] = $data[3]?$data[3]:'';
            }

			$indata['createtime'] = time();
			if(bid != 0) $indata['commissionset'] = -1;
			$proid = Db::name('shop_product')->insertGetId($indata);
			$lastProid = $proid;//记录本行商品，供无商品编码的续行并入
			if($procode) $procode_map[$procode] = $proid;//登记本批次商品编码，供后续规格行合并
			$guigedata = json_decode($indata['guigedata'],true);
			$this->insertProductGuige($proid,$guigedata,$guige,$guige_str,$data,$indata['pic']);

            //更新商户虚拟销量
            $sales = $indata['sales'];
            if($sales!=0){
                \app\model\Payorder::addSales(0,'sales',aid,bid,$sales);
            }
		}
		Db::commit();
		\app\common\System::plog('导入商品');
		return json(['status'=>2,'msg'=>'成功导入'.$insertnum.'条数据']);
	}
	//写入一条商品规格(shop_guige)；无规格信息时按单个默认规格处理，保持旧版导入一致
	private function insertProductGuige($proid,$guigedata,$guige,$guige_str,$data,$pic){
		$ks_str = '0';
		if($guige_str){
			//按规格维度取本行规格项在商品规格数据中的位置
			$row_items = [];
			foreach($guige as $g){
				$row_items[$g['title']] = $g['items'][0]['title'];
			}
			$ks_arr = [];
			foreach($guigedata as $gv){
				$items = array_column($gv['items'],'title');
				$ks_arr[] = array_search($row_items[$gv['title']]??'',$items);
			}
			$ks_str = implode(',',$ks_arr);
		}
		$ggdata = [];
		$ggdata['aid'] = aid;
		$ggdata['proid'] = $proid;
		$ggdata['name'] = $guige_str ? $guige_str : $data[0];
		$ggdata['pic'] = $pic;
		$ggdata['cost_price'] = round($data[18],2);
		$ggdata['market_price'] = round($data[17],2);
		$ggdata['sell_price'] = round($data[19],2);
		$ggdata['stock'] = intval($data[21]);
		$ggdata['weight'] = intval($data[20]);
		$ggdata['ks'] = $ks_str;
		if(!getcustom('product_field_buy')){
			$ggdata['barcode'] = $data[13]?$data[13]:'';
		}
		return Db::name('shop_guige')->insertGetId($ggdata);
	}
	//校验规格行的 ks 是否与商品规格结构(guigedata)匹配；用于导出时过滤历史脏数据
	private function isGuigeKsValid($guigedata,$ks){
		if(!is_array($guigedata) || !$guigedata) return false;
		$ks = trim((string)$ks);
		if($ks === '') return false;
		$parts = explode(',',$ks);
		if(count($parts) != count($guigedata)) return false;
		foreach($guigedata as $i=>$gv){
			$idx = intval($parts[$i]);
			if(!isset($gv['items'][$idx])) return false;
		}
		return true;
	}
	//同步商品到商户
	private function tongbuproduct($proids){
		if(getcustom('plug_businessqr')){
            if(!is_array($proids)){
                $proids = explode(',',$proids);
            }
            $blist = [];
            foreach($proids as $proid){
                $product = Db::name('shop_product')->where('aid',aid)->where('id',$proid)->find();
                if($product && $product['bid'] == -1){
                    $gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
                    if(!$blist){
                        $blist = Db::name('business')->where('aid',aid)->order('sort desc,id desc')->select()->toArray();
                    }
                    foreach($blist as $business){
                        $bpro = Db::name('shop_product')->where('aid',aid)->where('bid',$business['id'])->where('linkid',$product['id'])->find();
                        $data = $product;
                        $data['bid'] = $business['id'];
                        $data['linkid'] = $product['id'];
                        unset($data['id']);
                        unset($data['wxvideo_product_id']);
                        unset($data['wxvideo_edit_status']);
                        unset($data['wxvideo_status']);
                        unset($data['wxvideo_reject_reason']);
                        if(isset($data['bind_mendian_ids'])){
                            unset($data['bind_mendian_ids']);
                        }
                        if($bpro){
                            Db::name('shop_product')->where('id',$bpro['id'])->update($data);
                            $newproid = $bpro['id'];
                        }else{
                            $newproid = Db::name('shop_product')->insertGetId($data);
                        }

                        $newggids = [];
                        foreach($gglist as $gg){
                            $ggdata = $gg;
                            $ggdata['proid'] = $newproid;
                            unset($ggdata['id']);

                            $guige = Db::name('shop_guige')->where('aid',aid)->where('proid',$newproid)->where('ks',$ggdata['ks'])->find();
                            if($guige){
                                Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update($ggdata);
                                $ggid = $guige['id'];
                            }else{
                                $ggid = Db::name('shop_guige')->insertGetId($ggdata);
                            }
                            $newggids[] = $ggid;
                        }
                        Db::name('shop_guige')->where('aid',aid)->where('proid',$newproid)->where('id','not in',$newggids)->delete();
                    }
                }
            }
		}
	}

	//选择商品
	public function chooseproduct(){
		//分类
		$clist = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$clist[$k]['child'] = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray(); 
		}
		//分组
		$glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();

		$hidebid = input('?param.hidebid')?input('hidebid/d'):0;
		if(bid) $hidebid = 1;
		//商户
		$blist = [];
		if(!$hidebid){
			$bwhere = [];
			$bwhere[] = ['aid','=',aid];
			if(getcustom('admin_user_business_range')){
            	if(bid == 0){
            		//管理商户范围
	                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user,2);
	                if($limitbids) $bwhere[] = ['id','in',$limitbids];
            	}
            }
			$blist = Db::name('business')->where($bwhere)->order('sort desc,id desc')->select()->toArray();
		}
		if(getcustom('deposit')){
            $isdeposit = input('?param.isdeposit')?input('isdeposit/d'):0;
            View::assign('isdeposit',$isdeposit);
        }
		View::assign('hidebid',$hidebid);
		View::assign('blist',$blist);
		View::assign('clist',$clist);
		View::assign('glist',$glist);
        View::assign('ismulti',input('param.ismulti'));
        if(getcustom('shop_wifiprint_area')){
            $wifiareaid = input('param.wifiareaid');
            $selectproids_arr=Db::name('shop_product')->where('aid',aid)->where('bid',bid)->where('wifiprint_area_id',$wifiareaid)->column('id');
            $selectproids_str = $selectproids_arr?implode(',',$selectproids_arr):[];
            
            View::assign('selectproids_str',$selectproids_str??'');
            View::assign('wifiareaid',$wifiareaid);

        }
		return View::fetch();
	}
	//获取商品信息
	public function getproduct(){
		$proid = input('post.proid/d');
		$product = Db::name('shop_product')->where('aid',aid)->where('id',$proid)->find();
        $bid_product_check = ($product && $product['bid'] > 0 && $product['ischecked'] == 0);
        if($bid_product_check){
            $product_audit = Db::name('shop_product_audit')->where('id',$product['id'])->find();
            if($product_audit){
                $product = $product_audit;
            }
        }
		if(getcustom('admin_user_business_range')){
	        if(bid == 0 && $product['bid']!= 0){
	            //管理商户范围
	            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	            if($limitbids){
	                if(!in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
	            }
	        }
	    }

	    $gglist = [];
		if(getcustom('extend_supply_center')){
            //处理选品中心
            if($product['source'] && $product['source'] == 'supply_center'){
                $dealres = \app\custom\SupplyCenter::dealSupplyCenterProduct2(aid,$product,'shop');
                $product = $dealres['product'];
                $gglist = $dealres['gglist'];
            }
            if($product['supplycenter']){
                $product['center_product'] = Db::name('supply_center_product')->where('proid',$product['id'])->where('source','system')->where('protype','shop')->where('aid',1)->find();
            }
        }
		$product['pics'] = !empty($product['pics'])?$product['pics']:'';
        $desc_pics = [];
        $desc_text = '';
		if(getcustom('wx_channels')){
		    //剥离商品详情富文本中的文字和图片
            $detail = json_decode($product['detail'],true);
            foreach($detail as $v){
                if($v['temp']=='richtext'){
                    //富文本
                    // 提取图片链接
                    $pattern = '/<img[^>]+src="(?<src>[^\s"]+)"[^>]*>/';
                    preg_match_all($pattern, $v['content'], $matches);
                    $images = $matches['src'];
                    if($images){
                        $desc_pics = array_merge($desc_pics,$images);
                    }
                    //提取文字
                    $html_string = htmlspecialchars_decode($v['content']);
                    //去掉空格和换行
                    $delspacewrap = array(" ","　","\t","\n","\r");
                    $content = str_replace($delspacewrap,"", $html_string);
                    $text = strip_tags($content);
                    $desc_text .= $text;

                }elseif($v['temp']=='picture' || $v['temp']=='pictures'){
                    //单图或多图
                    foreach($v['data'] as $data){
                        $desc_pics[] = $data['imgurl'];
                    }
                }
            }
        }
        $product['desc_pics'] = implode(',',$desc_pics);
        $product['desc_text'] = $desc_text;
        if(empty($product['detail']) || empty(json_decode($product['detail'],true))){
            //手机端发布的产品没有detail会导致渲染详情组件报错
            $product['detail'] = jsonEncode([[
                'id'=>'M0000000000000',
                'temp'=>'richtext',
                'params'=>['bgcolor'=>'#FFFFFF','margin_x'=>0,'margin_y'=>0,'padding_x'=>0,'padding_y'=>0,'quanxian'=>['all'=>true],'platform'=>['all'=>true]],
                'data'=>'',
                'other'=>'',
                'content'=>''
            ]]);
        }
		//多规格
		$newgglist = array();
		if(!$gglist) $gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
		if($bid_product_check){
            $auditgglist = Db::name('shop_guige_audit')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
            if($auditgglist){
                $gglist = $auditgglist;
            }
        }
        foreach($gglist as $k=>$v){
            if(getcustom('member_product_price')){
                $mid = input('param.mid');
                $member_product = Db::name('member_product')->where('aid',aid)->where('mid',$mid)->where('proid',$proid)->where('ggid',$v['id'])->find();
                if($member_product){
                    $v['member_sell_price'] = $member_product['sell_price'];
                    $v['market_price'] = $member_product['market_price'];
                    $v['cost_price'] = $member_product['cost_price'];
                }
            }
            $caneditstock = 1;
            if(getcustom('erp_wangdiantong')){
                if($v['wdt_status']==1){
                    $caneditstock = 0;
                }
            }
            $v['caneditstock'] = $caneditstock;
			$newgglist[$v['ks']] = $v;
		}
		$guigedata = json_decode($product['guigedata']);
		return json(['product'=>$product,'gglist'=>$newgglist,'guigedata'=>$guigedata]);
	}
    public function getproductlist(){
        $proids = input('post.proids');
        $productlist = Db::name('shop_product')->where('aid',aid)->where('id','in',$proids)->select();
        return json(['productlist'=>$productlist,]);
    }
    /**
     * 上传商品到视频号
     * 废弃
     * @deprecated
     */
	public function towxvideo(){
		$proids = input('param.ids/a');
		$prolist = Db::name('shop_product')->where('aid',aid)->where('bid',0)->where('id','in',$proids)->where('wxvideo_status',0)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'不存在未上传的商品']);

		$third_cat_id = input('param.third_cat_id');
		$brand_id = input('param.brand_id');
		$qualification_pics = input('param.qualification_pics');
		$update = [];
		$update['wxvideo_third_cat_id'] = $third_cat_id;
		$update['wxvideo_brand_id'] = $brand_id;
//		$update['wxvideo_product_id'] = $product_id;
		if($qualification_pics){
			$update['wxvideo_qualification_pics'] = $qualification_pics;
		}
		Db::name('shop_product')->where('bid',0)->where('id','in',$proids)->where('wxvideo_status',0)->update($update);

		$errmsg = '';
		$successnum = 0;
		$errnum = 0;
		foreach($prolist as $product){
			$rs = \app\common\Wxvideo::updateproduct($product['id']);
			if($rs['status'] == 1){
				$successnum++;
			}else{
				$errnum++;
				$errmsg = $rs['msg'];
			}
		}
		if($errnum == 0){
			return json(['status'=>1,'msg'=>'成功同步商品'.$successnum.'个']);
		}else{
			return json(['status'=>0,'msg'=>'成功'.$successnum.'个,失败'.$errnum.'个,原因:'.$errmsg]);
		}
		
	}
	//更新视频号商品状态
	public function wxvideoupdatest(){
		$url = 'https://api.weixin.qq.com/shop/spu/get_list?access_token='.Wechat::access_token(aid,'wx');
		$prolist = [];
		$postdata = [];
		$postdata['page'] = 1;
		$postdata['page_size'] = 100;
		$rs = curl_post($url,jsonEncode($postdata));
		$rs = json_decode($rs,true);
		if($rs['errcode']!=0){
			return json(['status'=>0,'msg'=>Wechat::geterror($rs),'$postdata'=>$postdata]);
		}
		$totalnum = $rs['total_num'];
		$prolist = array_merge($prolist,$rs['spus']);
		if($totalnum > 100){
			$pagecount = ceil($totalnum / 100);
			for($i=1;$i<$pagecount;$i++){
				$postdata = [];
				$postdata['page'] = $i+1;
				$postdata['page_size'] = 100;
				$rs = curl_post($url,jsonEncode($postdata));
				$rs = json_decode($rs,true);
				if($rs['spus']){
					$prolist = array_merge($prolist,$rs['spus']);
				}
			}
		}
		foreach($prolist as $pro){
			$product = Db::name('shop_product')->where('wxvideo_product_id',$pro['product_id'])->find();
			if(!$product){
				curl_post('https://api.weixin.qq.com/shop/spu/del?access_token='.Wechat::access_token(aid,'wx'),jsonEncode(['product_id'=>$pro['product_id']]));
				continue;
			}
			$wxvideo_reject_reason = $pro['audit_info']['reject_reason'];
			if($pro['edit_status'] != $pro['wxvideo_edit_status'] || $pro['status'] != $pro['wxvideo_status']){
				Db::name('shop_product')->where('id',$product['id'])->update(['wxvideo_edit_status'=>$pro['edit_status'],'wxvideo_status'=>$pro['status'],'wxvideo_reject_reason'=>$wxvideo_reject_reason]);
			}
		}
        \app\common\System::plog('更新视频号商品状态');
        return json(['status'=>1,'msg'=>'同步更新完成']);
	}

	//撤回审核
	public function wxvideo_del_audit(){
		$proid = input('param.proid/d');
		$product = Db::name('shop_product')->where('aid',aid)->where('id',$proid)->find();
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $product['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($product['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品']);
                }
            }
        }
		$rs = curl_post('https://api.weixin.qq.com/shop/spu/del_audit?access_token='.Wechat::access_token(aid,'wx'),jsonEncode(['product_id'=>$product['wxvideo_product_id']]));
		$rs = json_decode($rs,true);
		if($rs['errcode']!=0){
			return json(['status'=>0,'msg'=>Wechat::geterror($rs)]);
		}else{
			Db::name('shop_product')->where('aid',aid)->where('id',$proid)->update(['wxvideo_edit_status'=>1]);
            \app\common\System::plog('视频号商品撤回审核，ID：'.$proid);
			return json(['status'=>1,'msg'=>'操作成功']);
		}
	}
	//视频号上架
	public function wxvideo_listing(){
		$proid = input('param.proid/d');
		$rs = \app\common\Wxvideo::listing($proid);
		return json($rs);
	}
	//视频号下架
	public function wxvideo_delisting(){
		$proid = input('param.proid/d');
		$rs = \app\common\Wxvideo::delisting($proid);
		return json($rs);
	}
	
	//规格拆分
	public function getsplitdata(){
		$proid = input('post.proid');
		$splitlist = Db::name('shop_ggsplit')->where('aid',aid)->where('proid',$proid)->select()->toArray();
		$gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->select()->toArray();
		if(!$splitlist) $splitlist = [['ggid1'=>'','ggid2'=>'','multiple'=>'']];
		return json(['splitlist'=>$splitlist,'gglist'=>$gglist]);
	}
	public function ggsplit(){
		//var_dump(input('post.'));
		$proid = input('post.proid/d');
		if(!$proid) return json(['status'=>0,'msg'=>'获取商品信息失败']);
		$ggid1Arr = input('post.ggid1/a');
		$ggid2Arr = input('post.ggid2/a');
		$multipleArr = input('post.multiple/a');
		$datalist = [];
		foreach($ggid1Arr as $k=>$v){
			if($ggid1Arr[$k] == '' || $ggid2Arr[$k] == '') continue;
			$data = [];
			$data['aid'] = aid;
			$data['proid'] = $proid;
			$data['ggid1'] = $ggid1Arr[$k];
			$data['ggid2'] = $ggid2Arr[$k];
			$data['multiple'] = $multipleArr[$k];
			$data['createtime'] = time();
			$datalist[$data['ggid1'].'-'.$data['ggid2']] = $data;
			if(!$multipleArr[$k] || $multipleArr[$k] <=0) return json(['status'=>0,'msg'=>'倍数必须是大于0的整数']);
			if($data['ggid1'] == $data['ggid2']) return json(['status'=>0,'msg'=>'不能设置两个相同的规格进行拆分']);
		}
		Db::name('shop_ggsplit')->where('aid',aid)->where('proid',$proid)->delete();
		foreach($datalist as $k=>$data){
			Db::name('shop_ggsplit')->insert($data);
		}
		\app\model\ShopProduct::calculateStock($proid);
        \app\common\System::plog('商城商品规格拆分');
        return json(['status'=>1,'msg'=>'设置成功','url'=>true]);
	}
	
	//锁定
	public function dolock(){
		if(session('IS_ADMIN') == 0) return json(['status'=>1,'msg'=>'无权限操作']);
		$id = input('post.id/d');
		$st = input('post.st/d');
		Db::name('shop_product')->where('aid',aid)->where('id',$id)->update(['islock'=>$st]);
        \app\common\System::plog('商城商品'. ($st == 1 ? '锁定' : '解锁').',ID：'.$id);
		return json(['status'=>1,'msg'=>'操作成功']);
	}

	public function jsttongbu(){  //聚水潭商品同步
		if(getcustom('jushuitan') && $this->adminSet['jushuitankey'] && $this->adminSet['jushuitansecret']){
			$jst_weight_unit = getAdminSet(aid, 'jushuitan_weight_unit', 1);
			if(empty($jst_weight_unit)) $jst_weight_unit = 'kg';
			$weight_rate = ($jst_weight_unit == 'g') ? 1 : 1000; //聚水潭重量换算成本库克：kg×1000 / g×1
			$date = input('post.ctime');
			$date = explode(' ~ ',$date);
			$startdate = $date[0];
			$enddate = $date[1];
			if(strtotime($enddate)>time()){
				$enddate = date('Y-m-d H:i:s',time());
			}
			$pagenum = input('post.pagenum');
			$pagenum = $pagenum?$pagenum:1;
			$pernum = 20;
			$res = \app\custom\Jushuitan::getprolist(aid,$startdate,$enddate,$pernum,$pagenum);
			if($res['code']){
				return json(['status'=>0,'msg'=>$res['msg']]);
			}
			if(!$res['data']){
				return json(['status'=>0,'msg'=>'未查询到数据']);
			}
			$datas = $res['data']['datas'];
			$proskuid = [];
			if(getcustom('admin_user_business_range')){
				$limitbids = [];
	        }
			foreach($datas as $d){
				//查看有没有此编号的商品，如果有则修改
				$product = Db::name('shop_product')->where('aid',aid)->where('procode',$d['i_id'])->find();
				if(getcustom('admin_user_business_range')){
		            if(bid == 0 && $product['bid']!= 0){
		                //管理商户范围
		                if(!$limitbids) $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		                if($limitbids && !in_array($product['bid'],$limitbids)) continue;
		            }
		        }
				$pro = [];
				$pro['name'] = $d['name'];
				$pro['procode'] = $d['i_id'];
				$pro['pic'] = \app\common\Pic::tolocal($d['pic']);
				$pro['sell_price'] = $d['s_price'];
				$pro['market_price'] = $d['market_price'];
				$pro['createtime'] = strtotime($d['created']);
				$pro['cost_price'] = $d['c_price'];
				$pro['weight'] = $d['weight'] > 0 ? round($d['weight'] * $weight_rate) : 0; //聚水潭重量按设置单位换算为克（kg×1000 / g×1）
				$pro['aid'] = aid;
				$pro['bid'] = bid;
				if($product){
					Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($pro);
					$proid = $product['id'];
				}else{
					$proid = Db::name('shop_product')->insertGetId($pro);
				}
				$ggitems=[];
				$skuids = [];
				foreach($d['skus'] as $key=>$g){
					$ggitems[] = ['k'=>$key,'title'=>$g['properties_value']];
					$guige = Db::name('shop_guige')->where('aid',aid)->where('barcode',$g['sku_id'])->find();
					$sku = [];
					$skuids[] = $g['sku_id'];
					$sku['aid'] = aid;
					$sku['name'] = $g['properties_value'];
					$sku['pic'] = \app\common\Pic::tolocal($g['pic']);
					$sku['market_price'] = $g['sale_price'];
					$sku['sell_price'] = $g['market_price'];
					$sku['cost_price'] = $g['cost_price'];
					$sku['weight'] = $g['weight'] > 0 ? round($g['weight'] * $weight_rate) : 0; //聚水潭重量按设置单位换算为克（kg×1000 / g×1）
					$sku['proid'] = $proid;
					$sku['procode'] = $g['i_id'];
					$sku['barcode'] = $g['sku_id'];
					$sku['ks'] = $key;
					if($guige){
						Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update($sku);
					}else{
						Db::name('shop_guige')->insert($sku);
					}
				}
				$skuids = implode(',',$skuids);
				$proskuid[] = $skuids;
				$guiges = [['k'=>0,'title'=>'规格','items'=>$ggitems]];
				$guigedata = jsonEncode($guiges);
				Db::name('shop_product')->where('aid',aid)->where('id',$proid)->update(['guigedata'=>$guigedata]);
			}
			if($proskuid){
                //分批处理 100个一批
				$groupArray = array_chunk($proskuid, 100);
				foreach ($groupArray as $uidArr){
					$gorupuid = implode(',',$uidArr);

					//分批处理规格 100个一批
					$skuArray = explode(',', $gorupuid);
					$skuChunks = array_chunk($skuArray, 100);

					foreach ($skuChunks as $skuChunk) {
						$skuIds = implode(',', $skuChunk);
						$rs = \app\custom\Jushuitan::getstock(aid, $skuIds);

						//修改库存
						if(!$rs['code']){
							$datas = $rs['data']['inventorys'];
							$proids = [];
							foreach($datas as $d){
								$guige = Db::name('shop_guige')->where('aid',aid)->where('barcode',$d['sku_id'])->find();
								$proids[] = $guige['proid'];
								if($guige){
									$sku = [];
									$sku['stock'] = $d['qty']-$d['order_lock'];
									Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update($sku);
								}
							}
							$proids = array_unique($proids);
							foreach($proids as $proid){
								$sumguge = Db::name('shop_guige')->where('proid', $proid)->where('aid', aid)->sum('stock');
								Db::name('shop_product')->where('id', $proid)->update(['stock'=>$sumguge]);
							}
						}else{
							return json(['status'=>0,'msg'=>$rs['msg']]);
						}
					}
				}
			}
			\app\common\System::plog('同步聚水潭商品');
			return json(['status'=>1,'data_count'=>$res['data']['data_count'],'has_next'=>$res['data']['has_next'],'msg'=>'同步成功','data'=>$datas]);
		}
	}


    //导入商品
    public function importexcelnew(){

        set_time_limit(0);
        ini_set('memory_limit',-1);
        $file = input('post.file');
        if(!$file) return json(['status'=>0,'msg'=>'请上传excel文件']);
        //第1行为表头，数据行自第2行起
        $exceldata = $this->import_excel($file,1);
        $heads = array_shift($exceldata);
        //导出文件与导入模板的列序可能不一致（导出没有分红占位列、商户商品导出多一列商户ID），按列名对齐
        $headIdx = [];
        if($heads){
            foreach($heads as $hk=>$hv){
                $hv = trim((string)$hv);
                if($hv !== '') $headIdx[$hv] = $hk;
            }
        }
        $isColAlign = isset($headIdx['商品名称']) && isset($headIdx['商品图片']);
        foreach($exceldata as $k=>$v){
            if(empty(array_filter($v))){
                unset($exceldata[$k]);
            }
        }
        $exceldata = array_values($exceldata);
        //商品分类：导入写入的是 cid（平台分类 shop_category 的 id），因此按平台分类匹配；
        //不能用 shop_category2（商家商品分类，对应 cid2），否则商户导入时分类匹配不到
        $cateArr = Db::name('shop_category')->where('aid',aid)->column('name','id');
        $cateArr = array_flip($cateArr);

        $groupArr = Db::name('shop_group')->where('aid',aid)->column('name','id');
        $groupArr = array_flip($groupArr);
        $fuwuArr = Db::name('shop_fuwu')->where('aid',aid)->column('name','id');
        $fuwuArr = array_flip($fuwuArr);

        //会员级别信息
        $level_lists = Db::name('member_level')->where('aid',aid)->order('id asc')->column('name','id');

        $pagenum = input('pagenum')?:1;
        $pagelimit = input('pagelimit')?:5;
        $start_hange = ($pagenum-1)*$pagelimit+1;
        $end_hang = $pagenum*$pagelimit;
        $insertnum = 0;
        $updatenum = 0;
        Db::startTrans();
        $data_count = count($exceldata);
        //dump($start_hange.'=>'.$end_hang);exit;
        foreach($exceldata as $hang=>$data){
            if($hang+1<$start_hange){
                continue;
            }
            if($hang+1>$end_hang){
                continue;
            }
            //按导入模板列名重排，规避导出与导入的列序差异
            if($isColAlign){
                $data = $this->alignProductRow($data,$headIdx);
            }
            if(empty($data[2])){
                continue;
            }
            $indata = [];
            $indata['aid'] = aid;
            $indata['bid'] = bid;
            //商品ID
            $proid = $data[0];
            //不是纯数字的商品ID作为0处理
            if(!is_numeric($proid)){
                $proid = 0;
            }

            $indata['procode'] = $data[2]?$data[2]:'';//商品编码
            $indata['barcode'] = $data[3]?$data[3]:'';//规格编码
            //商品规格处理
            $guige = [];
            $guige_str = '';
            //颜色
            $guige_k = 0;
            if($data[4]){
                $guige[] = [
                    'k' => $guige_k,
                    'title' => '颜色',
                    'items' => [
                        [
                            'k' => 0,
                            'title' => $data[4],
                        ]
                    ],
                ];
                $guige_str .= $data[4].',';
                $guige_k = $guige_k+1;
            }
            //规格
            if($data[5]){
                $guige[] = [
                    'k' => $guige_k,
                    'title' => '规格',
                    'items' => [
                       [
                           'k' => 0,
                            'title' => $data[5],
                       ]
                    ],
                ];
                $guige_str .= $data[5].',';
                $guige_k = $guige_k+1;
            }
            //其他规格(例：内存|硬盘,16|512)(例：内存:16,硬盘:512)
            if($data[6]){
                $arr = explode(',',$data[6]);
                foreach($arr as $guige_group){
                    $guige_name_arr = explode(':',$guige_group);
                    if(count($guige_name_arr)!=2){
                        Db::rollback();
                        return json(['status'=>0,'msg'=>'导入失败，第'.$hang.'行其他规格格式错误']);
                    }
                    $guige[] = [
                        'k' => $guige_k,
                        'title' => $guige_name_arr[0],
                        'items' => [
                            [
                                'k' => 0,
                                'title' => $guige_name_arr[1],
                            ]
                        ],
                    ];
                    $guige_str .= $guige_name_arr[1].',';
                    $guige_k = $guige_k+1;
                }
                unset($k);
            }
            $guige_str = rtrim($guige_str,',');
            //dump($guige_str);
            //dump($guige);
            if($guige){
                $indata['guigedata'] = json_encode($guige,JSON_UNESCAPED_UNICODE);
            }else{
                $indata['guigedata'] = '[{"k":0,"title":"规格","items":[{"k":0,"title":"默认规格"}]}]';
            }
            //商品图片
            $pics = [];
            $pic_main = '';//产品主图，先取第一个
            if($data[7]){
                //有可能是json格式
                $pics_arr = json_decode($data[7],true);
                if(!$pics_arr){
                    $pics_arr = explode(',',$data[7]);
                }
                foreach($pics_arr as $k=>$v){
                    $pic = $v;
                    if(strpos($pic,'//')===0) $pic = 'https:'.$pic;
                    if($pic){
                        $pic = $this->transferMedia($pic);
                    }
                    if($k==0){
                        $pic_main = $pic;
                    }
                    $pics[] = $pic;
                }
                $indata['pics'] = implode(',',$pics);
                unset($k,$v,$pics);
            }
            //商品详情（图片列表格式）
            $detail = [];
            if($data[8]){
                //有可能是json格式
                $pics_arr = json_decode($data[8],true);
                if(!$pics_arr){
                    $pics_arr = explode(',',$data[8]);
                }
                //转换成富文本格式
                foreach($pics_arr as $k=>$v){
                    $pic = $v;
                    if(strpos($pic,'//')===0) $pic = 'https:'.$pic;
                    if($pic){
                        $pic = $this->transferMedia($pic);
                    }
                    $detail[] = [
                        'id' => 'M000000000000'.$k,
                        'temp' => 'picture',
                        'params' => [
                            'bgcolor'=>'#FFFFFF','margin_x'=>0,'margin_y'=>0,'padding_x'=>0,'padding_y'=>0,'borderradius'=>0,
                            'quanxian' => ['all'=>true],
                            'platform' => ['all'=>true],
                            'mendian' => ['all'=>true],
                            'mendian_sort' => 'sort',
                        ],
                        'data' => [
                            [
                                'id' => 'P0000000000001',
                                'imgurl' => $pic,
                                'hrefurl' => '',
                                'option' => 0
                            ]
                        ],
                        'other' => '',
                        'content' => ''
                    ];
                }
            }
            //商品详情 富文本格式
            if($data[46]){
                $detail[] = [
                    'id'=>'M0000000000000',
                    'temp'=>'richtext',
                    'params'=>['bgcolor'=>'#FFFFFF','margin_x'=>0,'margin_y'=>0,'padding_x'=>0,'padding_y'=>0,'quanxian'=>['all'=>true],'platform'=>['all'=>true],'mendian' => ['all'=>true],
                        'mendian_sort' => 'sort',],
                    'data'=>'',
                    'other'=>'',
                    'content'=>$this->transferMediaInHtml($data[46])
                ];
            }
            if($detail){
                $indata['detail'] = json_encode($detail);
            }
            //规格图片
            $guige_pic = $this->transferMedia($data[9]);

            $indata['name']         = $data[10];//商品名称
            $indata['sellpoint']    = $data[12];//商品卖点
            $indata['product_link'] = $data[14]?:'';//宝贝链接
            $indata['stock']  = intval($data[15]);//库存
            $indata['weight'] = intval($data[16]);//重量
            $indata['sell_price']   = round($data[17],2);//销售价
            $indata['market_price'] = round($data[18],2);//市场价
            $indata['cost_price']   = round($data[19],2);//成本价
            //会员价处理(excel固定了20，21，22，23，24是从低到高的会员价)
            $lvprice_data = [];
            $k = 20;
            foreach($level_lists as $level_id=>$level_name){
                if($k<=24){
                    $level_price = $data[$k];
                }else{
                    $level_price = $data[24];
                }
                if($level_price>0){
                    $lvprice_data[$level_id] = $level_price;
                }
                $k++;
            }
            if($lvprice_data){
                $indata['lvprice'] = 1;
                $indata['lvprice_data'] = $lvprice_data;
            }
            //商品分类
            if($data[25]){
                $cids = [];
                foreach(explode(',',$data[25]) as $v){
                    if(!$cateArr[$v]){
                        if(bid == 0){
                            $cid = Db::name('shop_category')->insertGetId(['aid'=>aid,'name'=>$v,'sort'=>0]);
                            $cids[] = $cid;
                            $cateArr[$v] = $cid;
                        }
                    }else{
                        $cids[] = $cateArr[$v];
                    }
                }
                $indata['cid'] = implode(',',$cids);
            }
            //商品分组
            if($data[26]){
                $gids = [];
                foreach(explode(',',$data[26]) as $v){
                    if(!$groupArr[$v]){
                        if(bid == 0){
                            $gid = Db::name('shop_group')->insertGetId(['aid'=>aid,'name'=>$v,'sort'=>0]);
                            $gids[] = $gid;
                            $groupArr[$v] = $gid;
                        }
                    }else{
                        $gids[] = $groupArr[$v];
                    }
                }
                $indata['gid'] = implode(',',$gids);
            }
            //商品服务
            if($data[27]){
                $fwids = [];
                foreach(explode(',',$data[27]) as $v){
                    if(!$fuwuArr[$v]){
                        $fwid = Db::name('shop_fuwu')->insertGetId(['aid'=>aid,'bid'=>bid,'name'=>$v,'sort'=>0]);
                        $fuwuArr[$v] = $fwid;
                    }else{
                        $fwid = $fuwuArr[$v];
                    }
                    $fwids[] = $fwid;
                }
                $indata['fwid'] = implode(',',$fwids);
            }
            //商品类型
            $product_type = strpos($data[28],'眼镜')===false?0:1;
            $indata['product_type'] = $product_type;
            //配送模板
            $indata['freighttype'] = $data[29] || $data[29] ===0 || $data[29] ==='0'?$data[29]:1;
            if($data[29]==0){
                $indata['freightdata'] = $data[30];
            }
            if($data[29]==3){
                $indata['freightcontent'] = $data[30];
            }

            //积分抵扣
            $indata['scoredkmaxset'] = $data[38]?$data[38]:0;
            $indata['scoredkmaxval'] = $data[39]?$data[39]:0;
            //显示条件
            if($data[40]){
                $showtj = implode(',',explode('|',$data[40]));
                $indata['showtj'] = $showtj;
            }
            //购买条件
            if($data[41]){
                $gettj = implode(',',explode('|',$data[41]));
                $indata['gettj'] = $gettj;
            }
            //销量处理

            //匹配规则：按商品编码匹配（商品ID命中且编码一致时按该商品更新，否则按编码匹配），商品编码为空时一律新增
            $exit_product = null;
            if($proid && $indata['procode']){
                $exit_product = Db::name('shop_product')
                    ->where('aid',aid)
                    ->where('bid',bid)
                    ->where('id',$proid)
                    ->field('id,sales,guigedata,source,procode')
                    ->find();
                if($exit_product && $exit_product['procode'] !== $indata['procode']) $exit_product = null;
            }
            if(!$exit_product && $indata['procode']){
                $exit_product = Db::name('shop_product')
                    ->where('aid',aid)
                    ->where('bid',bid)
                    ->where('procode',$indata['procode'])
                    ->field('id,sales,guigedata,source,procode')
                    ->find();
            }
            if(getcustom('extend_supply_center')){
                if($exit_product){
                    $source = $exit_product['source']??'';
                    //选品中心的不能导入
                    if($source && $source == 'supply_center') continue;
                }
            }
            //echo Db::getLastSql();
            $sales = intval($data[42]);
            if($exit_product){
                $sales = bcadd($exit_product['sales'],$sales);
            }
            $indata['sales'] = $sales;//销量
            //状态
            if($data[43] == '已上架' || $data[43] == '上架'){
                $indata['status'] = 1;
            }else {
                $indata['status'] = 0;
            }
            $pic_main = $data['44']?:$pic_main;
            if($pic_main){
                $indata['pic'] = $data['44'] ? $this->transferMedia($data['44']) : $pic_main;//商品主图
            }
            if($data[45]){
                $indata['video'] = $this->transferMedia($data[45]);//商品视频
            }

            $indata['createtime'] = time();
            if(bid != 0) $indata['commissionset'] = -1;
            //dump($data);
            //dump($indata);exit;
            //商品已存在，修改
            if($exit_product){
                //相同产品，不同规格，重新组织规格数据
                $exit_guige = json_decode($exit_product['guigedata'],true);
                $guige = array_column($guige,null,'title');
                $exit_guige = array_column($exit_guige,null,'title');
                $new_guige = [];
                //dump($guige);
                //dump($exit_guige);
                if($guige && $exit_guige){
                    foreach($guige as $k=>$v){
                        //dump($k.'开始');
                        if(!empty($exit_guige[$k])){
                            $items = array_column($v['items'],'title');
                            $exit_items = array_column($exit_guige[$k]['items'],'title');
                            //dump($items);
                            //dump($exit_items);
                            foreach($items as $item_v){
                                if(!in_array($item_v,$exit_items)){
                                    //dump('加入'.$item_v);
                                    array_push($exit_items,$item_v);
                                }
                            }
                            //dump($exit_items);
                            //$new_items = array_unique(array_merge($exit_items,$items));
                            //dump($exit_items);
                            $new_guige_item = [];
                            foreach($exit_items as $item_k=>$item_title){
                                $new_guige_item[] = ['k'=>$item_k,'title'=>$item_title];
                            }
                            $new_guige[] =  [
                                'k' => $v['k'],
                                'title' => $k,
                                'items' => $new_guige_item,
                            ];


                        }else{
                            Db::rollback();
                            return json(['status'=>0,'msg'=>'导入失败，第'.$hang.'行规格格式与相同产品的规格不匹配']);
                        }

                    }
                    $indata['guigedata'] = json_encode($new_guige,JSON_UNESCAPED_UNICODE);
                    //dump($new_guige);
                }


                $proid = $exit_product['id'];
                //dump($indata);
                Db::name('shop_product')->where('id',$proid)->update($indata);
            }else{
                $proid = Db::name('shop_product')->insertGetId($indata);
            }
            //删除相同产品id,相同规格的规格数据
            $same = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('name',$guige_str)->find();
            $guige_id = 0;
            if($same){
                $guige_id = $same['id'];
            }
            //根据产品表规格数据的顺序排列规格表的ks顺序
            $ks_str = '';
            $guige_arr = explode(',',$guige_str);
            $guige_data = json_decode($indata['guigedata'],true);
            foreach($guige_data as $guige_k=>$guige_v){
                $title = $guige_arr[$guige_k];
                $item_titles = array_column($guige_v['items'],'title');
                $ks = array_search($title,$item_titles);
                $ks_str .= $ks.',';
            }
            $ks_str = rtrim($ks_str,',');

            //dump($ks_str);
            //var_dump($ks_str);exit;
            $ggdata = [];
            $ggdata['aid'] = aid;
            $ggdata['proid'] = $proid;
            $ggdata['procode'] = $data[2];
            $ggdata['barcode'] = $data[3];
            $ggdata['name'] = $guige_str;
            $ggdata['ks'] = $ks_str;
            $ggdata['pic'] = $guige_pic;
            $ggdata['cost_price'] = $indata['cost_price'];
            $ggdata['market_price'] = $indata['market_price'];
            $ggdata['sell_price'] = $indata['sell_price'];
            $ggdata['stock'] = $indata['stock'];
            $ggdata['weight'] = $indata['weight'];
            //会员价
            $ggdata['lvprice_data'] = json_encode($lvprice_data);

            //dump($ggdata);exit;
            if($guige_id){
                Db::name('shop_guige')->where('id',$guige_id)->update($ggdata);
            }else{
                Db::name('shop_guige')->insert($ggdata);
            }


            $insertnum++;
        }
        //die('stop');
        Db::commit();
        \app\common\System::plog('导入商品');
        $suc_total = $pagelimit*($pagenum-1)+$insertnum;
        $status = 1;
        if($suc_total>=$data_count){
            $status = 2;
        }
        $remain = $data_count-$suc_total;
        return json(['status'=>$status,'msg'=>'成功导入'.$suc_total.'条数据,剩余'.$remain]);
    }

    //导出
    public function excel(){

        if(input('param.field') && input('param.order')){
            $order = input('param.field').' '.input('param.order');
        }else{
            $order = 'sort desc,id desc';
        }
        $where = array();
        $where[] = ['s.aid','=',aid];
        if(bid==0){
            if(input('param.bid')){
                $where[] = ['s.bid','=',input('param.bid')];
                if(getcustom('extend_supply_center')){
                    $where[] = ['s.source_type','=',0];
                }
            }elseif(input('param.showtype')==2){
                $where[] = ['s.bid','>',0];
                $where[] = ['s.linkid','=',0];
                if(getcustom('extend_supply_center')){
                    $where[] = ['s.source_type','=',0];
                }
            }elseif(input('param.showtype')=='all'){
                if(getcustom('extend_supply_center')){
                    $where[] = Db::raw("(s.bid=0 and s.source_type <=0) || (s.bid>0 and s.source_type =0)");
                }else{
                    $where[] = ['s.bid','>=',0];
                }
            }elseif(input('param.showtype')==21){
                $where[] = ['s.bid','=',-1];
                if(getcustom('extend_supply_center')){
                    $where[] = ['s.source_type','<=',0];
                }
            }else{
                $where[] = ['s.bid','=',0];
                if(getcustom('extend_supply_center')){
                    $where[] = ['s.source_type','<=',0];
                }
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
	                if($limitbids) $where[] = ['s.bid','in',$limitbids];
            	}
            }
        }else{
            $where[] = ['s.bid','=',bid];
            if(getcustom('extend_supply_center')){
                $where[] = ['s.source_type','=',0];
            }
        }
        if(input('ids')){
            $where[] = ['s.id','in',input('ids')];
        }
        $where[] = ['douyin_product_id','=',''];
        if(getcustom('product_supply_chain')){
            //供应链选品单独显示
            $where[] = ['product_type','<>',7];
        }
        if(input('?param.ischecked') && input('param.ischecked')!=='') $where[] = ['s.ischecked','=',input('param.ischecked')];
        if(input('param.name')) $where[] = ['s.name','like','%'.input('name').'%'];
        if(input('?param.status') && input('param.status')!==''){
            $status = input('param.status');
            $nowtime = time();
            $nowhm = date('H:i');
            if($status==1){
                $where[] = Db::raw("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=".$nowtime." and unix_timestamp(end_time)>=".$nowtime.") or (`status`=3 and ((start_hours<end_hours and start_hours<='".$nowhm."' and end_hours>='".$nowhm."') or (start_hours>=end_hours and (start_hours<='".$nowhm."' or end_hours>='".$nowhm."'))) )");
            }else{
                $where[] = Db::raw("`status`=0 or (`status`=2 and (unix_timestamp(start_time)>".$nowtime." or unix_timestamp(end_time)<".$nowtime.")) or (`status`=3 and ((start_hours<end_hours and (start_hours>'".$nowhm."' or end_hours<'".$nowhm."')) or (start_hours>=end_hours and (start_hours>'".$nowhm."' and end_hours<'".$nowhm."'))) )");
            }
        }
        if(input('?param.cid') && input('param.cid')!==''){
            $cid = input('param.cid');
            //子分类
            $clist = Db::name('shop_category')->where('aid',aid)->where('pid',$cid)->column('id');
            if($clist){
                $clist2 = Db::name('shop_category')->where('aid',aid)->where('pid','in',$clist)->column('id');
                $cCate = array_merge($clist, $clist2, [$cid]);
                if($cCate){
                    $whereCid = [];
                    foreach($cCate as $k => $c2){
                        $whereCid[] = "find_in_set(".intval($c2).",cid)";
                    }
                    $where[] = Db::raw(implode(' or ',$whereCid));
                }
            } else {
                $where[] = Db::raw("find_in_set(".intval($cid).",cid)");
            }
        }
        if(input('?param.cid2') && input('param.cid2')!==''){
            $cid = input('param.cid2');
            //子分类
            $clist = Db::name('shop_category2')->where('aid',aid)->where('pid',$cid)->column('id');
            if($clist){
                $clist2 = Db::name('shop_category2')->where('aid',aid)->where('pid','in',$clist)->column('id');
                $cCate = array_merge($clist, $clist2, [$cid]);
                if($cCate){
                    $whereCid = [];
                    foreach($cCate as $k => $c2){
                        $whereCid[] = "find_in_set(".intval($c2).",cid2)";
                    }
                    $where[] = Db::raw(implode(' or ',$whereCid));
                }
            } else {
                $where[] = Db::raw("find_in_set(".intval($cid).",cid2)");
            }
        }
        if(input('?param.gid') && input('param.gid')!=='') $where[] = Db::raw("find_in_set(".input('param.gid/d').",gid)");

        if(input('?param.wxvideo_status') && input('param.wxvideo_status')!==''){
            if(input('param.wxvideo_status') < 5){
                if(input('param.wxvideo_status') == 0){
                    $where[] = ['wxvideo_product_id','=',''];
                }else{
                    $where[] = ['wxvideo_edit_status','=',input('param.wxvideo_status')];
                }
            }else{
                $where[] = ['wxvideo_status','=',input('param.wxvideo_status')];
            }
        }
        if(getcustom('supply_zhenxin')){
            if(input('?param.source') && input('param.source')!==''){
            	$source = input('param.source');
            	if($source == 'self'){
            		$where[] = ['s.issource','=',0];
            	}else{
            		$where[] = ['s.issource','=',1];
            		$where[] = ['s.source','=',$source];
            	}
            }
        }
        $field = 's.id,s.bid,s.procode,g.barcode,g.name guige_name,s.pics,s.detail,g.pic guige_pic,s.name,s.sellpoint,g.stock,g.weight,g.sell_price,g.market_price
            ,g.cost_price,g.lvprice_data,s.cid,s.gid,s.fwid,s.product_type,s.freighttype,s.freightdata,s.freightcontent,s.scoredkmaxset,s.scoredkmaxval
            ,s.showtj,s.gettj,g.sales,s.status,s.start_time,s.end_time,s.start_hours,s.end_hours,s.pic,s.video,s.guigedata,s.barcode barcode_product,s.print_name,g.ks';
        if(getcustom('extend_supply_center')) {
            $field .= ',s.source,s.issource,s.sproid,s.supplycenter,s.raisetype,s.raisepriceids,s.raiseradio,s.raiseprice';
        }
        if(getcustom('product_update_excel')){
            $field .= ',s.product_link';
        }
        $page = input('param.page')?:1;
        $limit = input('param.limit')?:10;
        $list = Db::name('shop_product')
            ->alias('s')
            ->join('shop_guige g','s.id=g.proid','left')
            ->where($where)->order($order)->field($field)->page($page,$limit)->select()->toArray();
        //echo Db::getlastSql();
        //dump($list);exit;
        $count = 0 + Db::name('shop_product')->alias('s')
                ->join('shop_guige g','s.id=g.proid','left')->where($where)->count();
        foreach($list as $k=>$v){
            $gglist = [];
            if(getcustom('extend_supply_center')){
                //处理选品中心
                if($v['source'] && $v['source'] == 'supply_center' ){
                    if($v['source_type'] == 1) continue;
                    $dealres = \app\custom\SupplyCenter::dealSupplyCenterProduct2(aid,$v,'shop');
                    $list[$k] = $v = $dealres['product'];
                    $gglist = $dealres['gglist'];
                }
            }
            if(!$gglist){
                $gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$v['id'])->select()->toArray();
            }
            $ggdata = array();
            foreach($gglist as $gg){
                $ggdata[] = $gg['name'].' × '.$gg['stock'] .' <button class="layui-btn layui-btn-xs layui-btn-disabled" style="color:#333">￥'.$gg['sell_price'].'</button>';
            }
            $list[$k]['ggdata'] = implode('<br>',$ggdata);
            $list[$k]['realsalenum'] = Db::name('shop_order_goods')->where('aid',aid)->where('proid',$v['id'])->where('status','in','1,2,3')->sum('num');
            if($v['status']==2){ //设置上架时间
                if(strtotime($v['start_time']) <= time() && strtotime($v['end_time']) >= time()){
                    $list[$k]['status'] = 1;
                }else{
                    $list[$k]['status'] = 0;
                }
            }
            if($v['status']==3){ //设置上架周期
                $start_time = strtotime(date('Y-m-d '.$v['start_hours']));
                $end_time = strtotime(date('Y-m-d '.$v['end_hours']));
                if(($start_time < $end_time && $start_time <= time() && $end_time >= time()) || ($start_time >= $end_time && ($start_time <= time() || $end_time >= time()))){
                    $list[$k]['status'] = 1;
                }else{
                    $list[$k]['status'] = 0;
                }
            }
            if($v['bid'] == -1) $data[$k]['sort'] = $v['sort'] - 1000000;
        }
        //dump($list);
        //导出列与导入模板（demo_product.xlsx）保持一致，导出文件可直接导入
        $title = ["商品名称","商品别名","商品编码","商品条码","商品主图","商品图片","商品视频","商品卖点","商品分类","商品分组","商品服务","商品详情","状态","规格编码","颜色","规格","其他规格","市场价","成本价","销售价","重量","库存","销量"];
        $data = array();
        $seen = [];//多规格商品：同一商品（id）只在首行填共有字段，其它行留空，仅填该规格独立字段
        //过滤历史脏数据：同一商品若存在 ks 有效的规格行，则跳过 ks 与商品规格结构不匹配的孤立行，
        //避免导出结果出现商品实际不存在的"幽灵规格"。单条规格行不处理，防止商品被整个过滤丢失。
        $skipIdx = [];
        if($list){
            $proGuigeIdx = [];
            foreach($list as $k=>$v){
                $proGuigeIdx[$v['id']][] = $k;
            }
            foreach($proGuigeIdx as $pid=>$idxList){
                if(count($idxList) < 2) continue;
                $hasValid = false;
                $validFlag = [];
                foreach($idxList as $k){
                    $it = $list[$k];
                    $gd = json_decode($it['guigedata'],true);
                    if(!is_array($gd)) $gd = [];
                    $ok = isset($it['ks']) ? $this->isGuigeKsValid($gd,$it['ks']) : true;
                    $validFlag[$k] = $ok;
                    if($ok) $hasValid = true;
                }
                if(!$hasValid) continue;
                foreach($idxList as $k){
                    if(!$validFlag[$k]) $skipIdx[$k] = true;
                }
            }
        }
        foreach($list as $k=>$vo){
            if(isset($skipIdx[$k])) continue;
            if(getcustom('extend_supply_center')){
                //处理选品中心
                if($vo['source'] && $vo['source'] == 'supply_center' && $vo['source_type'] == '1'){
                    continue;
                }
            }
            $cateArr = [];
            if($vo['cid'] && !empty($vo['cid'])){
                //商品分类：cid 存的是平台分类 shop_category 的 id（商户商品的 cid 同样是平台分类），
                //故不可用 shop_category2（商家商品分类，对应 cid2）去查，否则商户导出为空
                $cateArr = Db::name('shop_category')->where('aid',aid)->whereIn('id',$vo['cid'])->column('name');
            }
            $cnames = $cateArr?implode(',',$cateArr):'';
            //商品分组
            if($vo['gid']){
                $groupArr = Db::name('shop_group')->where('aid',aid)->whereIn('id',$vo['gid'])->column('name');
                $group_names = implode(',',$groupArr);
            }
            //商品服务
            if($vo['fwid']){
                $fuwuArr = Db::name('shop_fuwu')->where('aid',aid)->whereIn('id',$vo['fwid'])->column('name');
                $fw_names = implode(',',$fuwuArr);
            }
            //状态
            $status_str = $vo['status']==1?'已上架':'已下架';
            //商品详情（富文本），与导入读取保持一致
            $detail = json_decode($vo['detail'],true);
            $detail_content = '';
            foreach($detail as $d_v){
                if($d_v['temp']=='richtext'){
                    $detail_content = $d_v['content'];
                }
            }
            //规格处理
            $guige_yanse = '';
            $guige_guige = '';
            $guige_qita = '';
            $guigedata = json_decode($vo['guigedata'],true);
            $guige_name_arr = explode(',',$vo['guige_name']);
            foreach($guigedata as $g_k=>$g_v){
                if($g_v['title']=='颜色'){
                    $guige_yanse = $guige_name_arr[$g_v['k']];
                }elseif($g_v['title']=='规格'){
                    $guige_guige = $guige_name_arr[$g_v['k']];
                }else{
                    $guige_qita .= $g_v['title'].':'.$guige_name_arr[$g_v['k']].',';
                }
            }
            $guige_qita = rtrim($guige_qita,',');
            //多规格商品：商品级字段（名称/图片/卖点/分类/分组/服务/编码/销量/状态/详情/商品条码）仅首行填；
            //规格级字段（主图=规格图片、市场价、成本价、销售价、重量、库存、规格编码、颜色、规格、其他规格）每行都填
            $is_first = !isset($seen[$vo['id']]);
            if($is_first) $seen[$vo['id']] = true;
            $arr = [
                $is_first ? $vo['name'] : '',//商品名称【商品级】
                $is_first ? ($vo['print_name']??'') : '',//商品别名【商品级】
                $is_first ? $vo['procode'] : '',//商品编码【商品级】
                $is_first ? ($vo['barcode_product']??'') : '',//商品条码【商品级】
                $vo['guige_pic']?:$vo['pic'],//商品主图【规格级：规格行填该规格图片，无则用商品主图】
                $is_first ? $vo['pics'] : '',//商品图片（逗号分隔）【商品级】
                $is_first ? ($vo['video']??'') : '',//商品视频【商品级】
                $is_first ? $vo['sellpoint'] : '',//商品卖点【商品级】
                $is_first ? $cnames : '',//商品分类【商品级】
                $is_first ? $group_names : '',//商品分组【商品级】
                $is_first ? $fw_names : '',//商品服务【商品级】
                $is_first ? $detail_content : '',//商品详情【商品级】
                $is_first ? $status_str : '',//状态【商品级】
                $vo['barcode']??'',//规格编码【规格级】
                $guige_yanse,//颜色【规格级】
                $guige_guige,//规格【规格级】
                $guige_qita,//其他规格【规格级】
                $vo['market_price'],//市场价【规格级】
                $vo['cost_price'],//成本价【规格级】
                $vo['sell_price'],//销售价【规格级】
                $vo['weight'],//重量【规格级】
                $vo['stock'],//库存【规格级】
                $is_first ? $vo['sales'] : '',//销量【商品级】
            ];
            $data[] = $arr;
        }
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
        //dump($data);exit;
        $this->export_excel($title,$data);
    }

    public function editManyCategory(){
        if (getcustom('product_category_batch_update')){
            $cid = input('param.cid/s');
            $ids = input('param.ids');
            if(empty($ids)){
                return json(['status'=>0,'msg'=>'请选择需要编辑的商品']);
            }
            if(empty($cid)){
                return json(['status'=>0,'msg'=>'请选择分类']);
            }
            Db::name('shop_product')->where('id','in',$ids)->update(['cid' => $cid]);
            \app\common\System::plog('批量编辑商品的商家分类，ID：'. implode(',',$ids));
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }
    public function editManyCategory2(){
        if (getcustom('product_category_batch_update')){
            $cid = input('param.cid/s');
            $ids = input('param.ids');
            if(empty($ids)){
                return json(['status'=>0,'msg'=>'请选择需要编辑的商品']);
            }
            if(empty($cid)){
                return json(['status'=>0,'msg'=>'请选择分类']);
            }
            Db::name('shop_product')->where('id','in',$ids)->update(['cid2' => $cid]);
            \app\common\System::plog('批量编辑商品的商家分类，ID：'. implode(',',$ids));
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    //编辑商品
    public function edit2(){
        if(input('param.id')){
            $info = Db::name('shop_product')->where('aid',aid)->where('id',input('param.id/d'))->find();
            if(!$info) showmsg('商品不存在');
            if(bid != 0 && $info['bid']!=bid) showmsg('无权限操作');
            if(bid != 0 && $info['linkid']!=0 && !getcustom('business_copy_product')) showmsg('无权限操作');
            if(getcustom('admin_user_business_range')){
				if(bid == 0 && $info['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($info['bid'],$limitbids)) showmsg('无可操作的商品');
		            }
				}
            }
            if(getcustom('extend_supply_center')){
                if($info['source'] && $info['source'] == 'supply_center' ){
                     showmsg('该商品不支持编辑');
                }
            }
        }

        $usdrate = '0';
        if(getcustom('price_dollar')){
            $sysset = getShopSet(aid,'aid,usdrate');
            $usdrate = $sysset['usdrate']>0 ? $sysset['usdrate'] : 0;
            View::assign('usdrate',$usdrate);
        }

        //多规格
        $newgglist = array();
        if($info){
            $gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$info['id'])->select()->toArray();
            foreach($gglist as $k=>$v){
                if(getcustom('price_dollar') && $usdrate>0){
                    $v['usdprice'] = round($v['sell_price']/$usdrate,2);
                }
                $v['lvprice_data'] = json_decode($v['lvprice_data']);
                if($v['ks']!==null){
                    $newgglist[$v['ks']] = $v;
                }else{
                    Db::name('shop_guige')->where('aid',aid)->where('id',$v['id'])->update(['ks'=>$k]);
                    $newgglist[$k] = $v;
                }
            }
        }
        //分类
        $clist = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',0)->order('sort desc,id')->select()->toArray();
        foreach($clist as $k=>$v){
            $child = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
            foreach($child as $k2=>$v2){
                $child2 = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
                $child[$k2]['child'] = $child2;
            }
            $clist[$k]['child'] = $child;
        }
        if(bid > 0){
            //商家的分类
            $clist2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray();
            foreach($clist2 as $k=>$v){
                $child = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
                foreach($child as $k2=>$v2){
                    $child2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
                    $child[$k2]['child'] = $child2;
                }
                $clist2[$k]['child'] = $child;
            }
        }
        //分组
        $glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();
        $freightdata = array();
        if($info && $info['freightdata']){
            $freightdata = Db::name('freight')->where('aid',aid)->where('id','in',$info['freightdata'])->order('sort desc,id')->select()->toArray();
        }

        $weightdata = array();
        if(getcustom('weight_template')){
            if($info && $info['weightdata']){
                $weightdata = Db::name('shop_weight_template')->where('aid',aid)->where('id','in',$info['weightdata'])->order('sort desc,id')->select()->toArray();
            }
        }

        $bset = getBusinessSysset(aid);
        //分成结算类型
        $sysset = $this->adminSet;
        if($sysset['fxjiesuantype'] == 1) {
            $jiesuantypeDesc = '成交价';
        }elseif($sysset['fxjiesuantype'] == 2) {
            $jiesuantypeDesc = '销售利润';
        } else {
            $jiesuantypeDesc = '销售价';
        }

        $info['showtj'] = explode(',',$info['showtj']);
        $info['gettj'] = explode(',',$info['gettj']);
        $info['cid'] = explode(',',$info['cid']);
        $info['cid2'] = explode(',',$info['cid2']);
        $info['commission_mid'] = $info['commission_mid'] ? json_decode($info['commission_mid'],true) : [];
        if($info['bid'] == -1) $info['sort'] = $info['sort'] - 1000000;
        $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
        if(getcustom('plug_businessqr') && bid != 0) {
            $aglevellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('show_business',1)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
            $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('show_business',1)->order('sort,id')->select()->toArray();
        } else {
            $aglevellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
            $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
        }
        $gdlevellist = [];
        $teamlevellist = [];
        if($info['id']){
            $fuwulist = Db::name('shop_fuwu')->where('aid',aid)->where('bid',$info['bid'])->order('sort desc,id')->select()->toArray();
        }else{
            $fuwulist = Db::name('shop_fuwu')->where('aid',aid)->where('bid',bid)->order('sort desc,id')->select()->toArray();
        }
        if(getcustom('product_bind_mendian')){
            $bindBid = bid;
            if($info && $info['bid']!=bid){
                $bindBid = $info['bid'];
            }
            $mendianlist = Db::name('mendian')->where('aid',aid)->where('bid',$bindBid)->where('status',1)->select()->toArray();
            View::assign('mendianlist',$mendianlist);
        }

        //商品参数
        $parambid = bid;
        if((getcustom('business_useplatmendian') || getcustom('business_useplatshopparam')) && $parambid > 0){
            $bset = getBusinessSysset(aid);
            if($bset['business_useplatshopparam'] == 1){
                $parambid = 0;
            }
        }
        $whereParam = [];
        $whereParam[] = ['aid','=',aid];
        $whereParam[] = ['status','=',1];
        if($info['cid']){
            $whereCid = [];
            foreach($info['cid'] as $k => $c2){
                if($c2 == '') continue;
                $whereCid[] = "find_in_set(".intval($c2).",cid)";
            }
            if($whereCid){
                if(getcustom('business_showplatparam') && $parambid > 0){
                    $whereParam[] = Db::raw("(bid=0 and (".implode(' or ',$whereCid).")) or (bid=".intval($parambid)." and (".implode(' or ',$whereCid). " or cid =''))");
                }else{
                    $whereParam[] = ['bid','=',$parambid];
                    $whereParam[] = Db::raw(implode(' or ',$whereCid). " or cid =''");
                }
            }else{
                $whereParam[] = ['bid','=',$parambid];
                $whereParam[] = Db::raw("cid =''");
            }
        }else{
            $whereParam[] = ['bid','=',$parambid];
            $whereParam[] = Db::raw(" cid =''");
        }
        $paramList = Db::name('shop_param')->where($whereParam)->order('sort desc,id')->select()->toArray();
//        dd($paramList);
        View::assign('paramList',$paramList);



        $paramdata = $info['paramdata'] ? json_decode($info['paramdata'],true) : [];
//        dd($paramdata);
        $auth = [];
        $info['paramdata'] = str_ireplace("'", "\'", $info['paramdata']);
        View::assign('fuwulist',$fuwulist);
        View::assign('aglevellist',$aglevellist);
        View::assign('levellist',$levellist);
        View::assign('gdlevellist',$gdlevellist);
        View::assign('info',$info);
        View::assign('newgglist',$newgglist);
        View::assign('clist',$clist);
        View::assign('clist2',$clist2);
        View::assign('glist',$glist);
        View::assign('freightdata',$freightdata);
        View::assign('bset',$bset);
        View::assign('jiesuantypeDesc',$jiesuantypeDesc);
        View::assign('paramdata',$paramdata);
        $fromwxvideo = input('param.fromwxvideo')==1?true:false;

        if($fromwxvideo){
            $rs = curl_post('https://api.weixin.qq.com/shop/account/get_brand_list?access_token='.Wechat::access_token(aid,'wx'),'{}');
            $rs = json_decode($rs,true);
            $brand_list = $rs['data'];
        }else{
            $brand_list = [];
        }
        $brand_list[] = ['brand_id'=>2100000000,'brand_wording'=>'无品牌'];
        View::assign('brand_list',$brand_list);
        View::assign('fromwxvideo',$fromwxvideo);

        if(getcustom('pay_yuanbao')) {
            $yuanbao_money_ratio = 0;
            $sysset = $this->adminSet;
            if($sysset){
                $yuanbao_money_ratio = $sysset['yuanbao_money_ratio'];
            }
            View::assign('yuanbao_money_ratio',$yuanbao_money_ratio);
        }
        if(getcustom('diy_light')){
            if($this->auth_data == 'all' || in_array('Backstage/diylight',$this->auth_data)){
                $set = Db::name('diylight_set')->where('aid',aid)->find();
                if($set['status'] == 1){
                    $auth['diy_light'] = true;
                }
            }
        }

        View::assign('auth',$auth);

        $business_selfscore = 0;
        if((getcustom('business_selfscore') || getcustom('business_score_jiesuan')) && bid > 0){
            $bset = getBusinessSysset(aid);
            $business_selfscore = $bset['business_selfscore'];
        }
        View::assign('business_selfscore',$business_selfscore);

        if(getcustom('buybutton_custom')){
            $buybtn_status = $this->admin['buybtn_status']?$this->admin['buybtn_status']:0;
            if($buybtn_status && bid !=0){
                $buybtn_status = 0;
                $business = Db::name('business')->where('aid',aid)->where('id',bid)->field('id,buybtn_status')->find();
                if($business && $business['buybtn_status'] ==1){
                    $buybtn_status = 1;
                }
            }
            View::assign('buybtn_status',$buybtn_status);
        }
        if(getcustom('addcart_button_custom')){
            $addcart_button_custom_status = 0;
            if($this->auth_data == 'all' || in_array('ShopProduct/addcart_button_custom',$this->auth_data)){
                $addcart_button_custom_status = 1;
            }
            View::assign('addcart_button_custom_status',$addcart_button_custom_status);
        }

        if(getcustom('weight_template')){
            View::assign('weightdata',$weightdata);
        }
        return View::fetch();
    }

	public function mendian_hexiao_set(){
		$proid = input('param.proid');
		if(request()->isAjax()){
			if(getcustom('product_mendian_hexiao_givemoney')){
				$proid = input('post.proid/d');
				$mdids = input('post.mdid/a');
				$hexiaogivepercent = input('post.hexiaogivepercent/a');
				$hexiaogivemoney = input('post.hexiaogivemoney/a');
				$setids = array();
			
				$newmdids = implode(',',$mdids);
				Db::name('shop_product')->where('id',$proid)->update(['bind_mendian_ids'=>$newmdids]);	


				foreach($mdids as $k=>$v){
					$hexiao_set = Db::name('shop_product_mendian_hexiaoset')->where('aid',aid)->where('mdid',$v)->where('bid',bid)->where('proid',$proid)->find();
					$data = [];
					$data['aid'] = aid;
					$data['bid'] = bid;
					$data['proid'] = $proid;
					$data['mdid'] = $v;
					$data['hexiaogivepercent'] = $hexiaogivepercent[$k];
					$data['hexiaogivemoney'] = $hexiaogivemoney[$k];
					$data['createtime'] = time();
					if($hexiao_set){
						Db::name('shop_product_mendian_hexiaoset')->where('id',$hexiao_set['id'])->update($data);
						$setid = $hexiao_set['id'];
					}else{
						$setid = Db::name('shop_product_mendian_hexiaoset')->insertGetId($data);
					}
					$setids[] = $setid;
				}
				Db::name('shop_product_mendian_hexiaoset')->where('aid',aid)->where('proid',$proid)->where('id','not in',$setids)->delete();

			
				\app\common\System::plog('设置门店提成'.$proid);
				return json(['status'=>1,'msg'=>'操作成功']);

			}
		}
		$datalist = Db::name('shop_product_mendian_hexiaoset')->where('aid',aid)->where('bid',bid)->where('proid',$proid)->select()->toArray();
		if($datalist){
			foreach($datalist as &$d){
				$mendian = Db::name('mendian')->field('name')->where('id',$d['mdid'])->find();
				$d['name'] = $mendian['name'];
			}
		}else{
			$product = Db::name('shop_product')->field('bind_mendian_ids')->where('id',$proid)->find();
			$where = [];
			$where[] = ['aid','=',aid];
			if($product['bind_mendian_ids']!='-1'){
				$bind_mendian_ids = explode(',',$product['bind_mendian_ids']);
				$where[] = ['id','in',$bind_mendian_ids];
			}else{
				if($product['bid']==0){
					$bids = Db::name('business')->where('aid',aid)->where('isplatform_auth',1)->where('status',1)->column('id');	
					array_push($bids,$product['bid']);
					$where[] = ['bid','in',$bids];
				}else{
					$where[] = ['bid','=',$product['bid']];
				}
			}	
			$datalist = Db::name('mendian')->field('id,name')->where($where)->select()->toArray();
			foreach($datalist as &$mendian){
				$mendian['mdid'] = $mendian['id'];
				$mendian['hexiaogivepercent'] = 0;
				$mendian['hexiaogivemoney'] = 0;
			}
		}

		View::assign('datalist',$datalist);
		View::assign('proid',$proid);
		return View::fetch();
	}

    //同步商品到商户
    public function businessProcopy($proids='',$is_update = 0){
        if(getcustom('product_sync_business')){
            set_time_limit(0);
            ini_set('memory_limit','1000m');
            if(empty($proids)){
                $proids = input('ids');
            }
            if($proids && !is_array($proids)){
                $proids = explode(',',$proids);
            }
            $bid = input('tobid')?:0;
            if($is_update){
                $bid = Db::name('shop_product')->where('aid',aid)->where('plate_id','in',$proids)->column('bid');
                if(empty($bid)){
                    return true;
                }
            }
            $map = [];
            $map[] = ['aid','=',aid];
            if($bid){
                $map[] = ['id','in',$bid];
            }
            $map[] = ['sync_plate_product','=',1];
            $blist = Db::name('business')->where($map)->order('sort desc,id desc')->select()->toArray();
            if(empty($blist)){
                return true;
            }
            $where = [];
            $where[] = ['aid','=',aid];
            if(!empty($proids)){
                $where[] = ['id','in',$proids];
            }
            if(input('showtype') && input('showtype')==2){
                $where[] = ['bid','>',0];
            }
            if(getcustom('supply_zhenxin') || getcustom('extend_supply_center')){
                $where[] = ['source','=',''];
            }
            $product_lists =  Db::name('shop_product')->where($where)->select()->toArray();
            foreach($product_lists as $product){
                //$proid = $product['id'];
                if($product ){
                    $gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
                    foreach($blist as $business){
                        $bpro = Db::name('shop_product')->where('aid',aid)->where('bid',$business['id'])->where('plate_id',$product['id'])->find();
                        $data = $product;
                        $data['bid'] = $business['id'];
                        $data['plate_id'] = $product['id'];
                        unset($data['id']);
                        unset($data['wxvideo_product_id']);
                        unset($data['wxvideo_edit_status']);
                        unset($data['wxvideo_status']);
                        unset($data['wxvideo_reject_reason']);
                        if(isset($data['bind_mendian_ids'])){
                            $data['bind_mendian_ids'] = '-1';
                        }
                        if($bpro){
                            unset($data['stock']);
                            Db::name('shop_product')->where('id',$bpro['id'])->update($data);
                            $newproid = $bpro['id'];
                        }else{
                            $newproid = Db::name('shop_product')->insertGetId($data);
                        }

                        $newggids = [];
                        foreach($gglist as $gg){
                            $ggdata = $gg;
                            $ggdata['proid'] = $newproid;
                            $ggdata['plate_id'] = $gg['id'];
                            unset($ggdata['id']);

                            $guige = Db::name('shop_guige')->where('aid',aid)->where('proid',$newproid)->where('ks',$ggdata['ks'])->find();
                            if($guige){
                                unset($ggdata['stock']);
                                Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update($ggdata);
                                $ggid = $guige['id'];
                            }else{
                                $ggid = Db::name('shop_guige')->insertGetId($ggdata);
                            }
                            $newggids[] = $ggid;
                        }
                        Db::name('shop_guige')->where('aid',aid)->where('proid',$newproid)->where('id','not in',$newggids)->delete();
                    }
                }
            }
            \app\common\System::plog('商城商品同步到商家'.$newproid);
            return json(['status'=>1,'msg'=>'同步成功','proid'=>$newproid]);
        }
    }
    //改价格
    public function changestock(){
        if(getcustom('product_sync_business')) {
            $proid = input('post.proid/d');
            $product = Db::name('shop_product')->where('aid', aid)->where('id', $proid)->find();
            if (!$product) showmsg('商品不存在');
            if (bid != 0 && $product['bid'] != bid) showmsg('无权限操作');
            if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($product['bid'],$limitbids)) showmsg('无可操作的商品');
		            }
				}
            }
            $data = [];
            $data['stock'] = 0;
            foreach (input('post.option/a') as $v) {
                $data['stock'] += $v['stock'];
            }
            Db::name('shop_product')->where('aid', aid)->where('id', $proid)->update($data);
            foreach (input('post.option/a') as $ks => $v) {
                $ggdata = [];
                $ggdata['stock'] = $v['stock'] > 0 ? $v['stock'] : 0;
                $lvprice_data = [];
                Db::name('shop_guige')->where('aid', aid)->where('id', $v['ggid'])->update($ggdata);
            }
            return json(['status' => 1, 'msg' => '操作成功']);
        }
    }
    public function erpUnBind(){
        if(getcustom('erp_wangdiantong')){
            $proid = input('post.proid/d');
            $ggids = input('post.ggid/a');
            $type  = input('post.type/d');
            if(empty($ggids)){
                return json(['status' => 0, 'msg' => '请选择要解绑的单品']);
            }
            $product = Db::name('shop_product')->where('aid', aid)->where('id', $proid)->find();
            if(!$product)  return json(['status' => 0, 'msg' => '商品不存在']);
            if(bid != 0 && $product['bid']!=bid) return json(['status' => 0, 'msg' => '无权操作']);
            if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($product['bid'],$limitbids)) return json(['status' => 0, 'msg' => '无可操作的商品']);
		            }
				}
            }
            $msg = '解绑成功';
            $wdt_status = 2;
            if($type == 1){
                $msg = '绑定成功';
                $wdt_status = 1;
            }
            Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('id','in',$ggids)->update(['wdt_status'=>$wdt_status]);
            \app\common\System::plog('商城商品ERP'.$msg.',ID：'.$proid);
            return json(['status' => 1, 'msg' => $msg]);
        }
    }

    //刷新旺店通库存
    public function refreshWdt(){
        if(getcustom('erp_wangdiantong')) {
            $ids = input('param.ids/a');
            if ($ids) {
                $where = [];
                $where[] = ['g.aid', '=', aid];
                $where[] = ['p.bid', '=', bid];
                $where[] = ['g.proid', 'in', $ids];
                $where[] = ['g.wdt_status', '=', 1];
                $gglist = Db::name('shop_guige')->alias('g')->join('shop_product p', 'g.proid=p.id')->where($where)->field('g.id,g.proid,g.barcode')->select()->toArray();
                $c = new \app\custom\Wdt(aid, bid);
                foreach ($gglist as $k => $v) {
                    $c->stockQueryBySpec($v['barcode'], $v['proid']);
                }
            }
            return json(['status' => 1, 'msg' => '刷新成功']);
        }
    }


    public function refreshzxfreight(){
        if(getcustom('supply_zhenxin')) {
            $id = input('?param.id')?input('param.id/d'):0;
            $product = Db::name('shop_product')->where('id',$id)->field('id,sproid')->find();
            if(!$product){
                return json(['status' =>0, 'msg' => '商品不存在']);
            }
            if(getcustom('admin_user_business_range')){
				if(bid == 0 && $product['bid']!= 0){
					//管理商户范围
		            $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
		            if($limitbids){
		                if(!in_array($product['bid'],$limitbids)) return json(['status' => 0, 'msg' => '无可操作的商品']);
		            }
				}
            }
            $zxhtml = '';
            if($product['sproid']){
                $getFreight2 = \app\custom\SupplyZhenxinCustom::getFreight2(aid,bid,$product['sproid']);
                if($getFreight2 && $getFreight2['status'] == 1){
                    $data = [];
                    $zxhtml = $data['zxhtml'] = $getFreight2['zxhtml'];
                    $data['zxdata'] = $getFreight2['zxdata']?json_encode($getFreight2['zxdata']):'';
                    Db::name('shop_product')->where('id',$id)->update($data);
                }
            }
            return json(['status'=>1,'msg' => '刷新成功','zxhtml'=>$zxhtml]);
        }
    }

    // 产品库
    public function library(){
    	if (!getcustom('product_library_admin_user')){
			showmsg('无权限操作');
		}
        $product_library_aid = Db::name('admin')->where('id',aid)->value('product_library_aid');
        
		if(request()->isAjax()){
			$page = input('param.page')?:1;
			$limit = input('param.limit')?:10;
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'sort desc,id desc';
			}
			$where = array();

			
	    	// $product_library_aids = explode(',', $product_library_aids);
	    	$where[] = ['aid','=',$product_library_aid];
	    	$where[] = ['status','=',1];

			// $where[] = ['bid','=',0];
			$where[] = ['douyin_product_id','=',''];

			if(input('?param.ischecked') && input('param.ischecked')!=='') $where[] = ['ischecked','=',input('param.ischecked')];
			if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];
			
            if(input('?param.cid') && input('param.cid')!==''){
				$cid = input('param.cid');
				//子分类
				$clist = Db::name('shop_category')->where('aid',$product_library_aid)->where('pid',$cid)->column('id');
				if($clist){
					$clist2 = Db::name('shop_category')->where('aid',$product_library_aid)->where('pid','in',$clist)->column('id');
					$cCate = array_merge($clist, $clist2, [$cid]);
					if($cCate){
						$whereCid = [];
						foreach($cCate as $k => $c2){
							$whereCid[] = "find_in_set(".intval($c2).",cid)";
						}
						$where[] = Db::raw(implode(' or ',$whereCid));
					}
				} else {
					$where[] = Db::raw("find_in_set(".intval($cid).",cid)");
				}
			}

			if(input('?param.gid') && input('param.gid')!=='') $where[] = Db::raw("find_in_set(".input('param.gid/d').",gid)");

			if(input('?param.wxvideo_status') && input('param.wxvideo_status')!==''){
				if(input('param.wxvideo_status') < 5){
					if(input('param.wxvideo_status') == 0){
						$where[] = ['wxvideo_product_id','=',''];
					}else{
						$where[] = ['wxvideo_edit_status','=',input('param.wxvideo_status')];
					}
				}else{
					$where[] = ['wxvideo_status','=',input('param.wxvideo_status')];
				}
			}


            if(input('param.proids'))$where[] = ['id','in',input('param.proids')];
			$count = 0 + Db::name('shop_product')->where($where)->count();

			$data = Db::name('shop_product')->where($where)->page($page,$limit)->order($order)->select()->toArray();

			
			if(bid > 0){
				$cdata2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->order('sort desc,id')->column('name','id');
			}
            $iscustomoption = 0;

			foreach($data as $k=>$v){

				$cdata = Db::name('shop_category')->where('aid',$v['aid'])->column('name','id');

				$gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$v['id'])->select()->toArray();
				$ggdata = array();
				foreach($gglist as $gg){
					if($gg['stock']<$gg['stock_warning']){
					}else{
						$ggdata[] = $gg['name'].' × '.$gg['stock'] .' <button class="layui-btn layui-btn-xs layui-btn-disabled" style="color:#333">￥'.$gg['sell_price'].'</button>';
					}
				}
                $v['cid'] = explode(',',$v['cid']);
                $data[$k]['cname'] = null;
                if ($v['cid']) {
                    foreach ($v['cid'] as $cid) {
                        if($data[$k]['cname'])
                            $data[$k]['cname'] .= ' ' . $cdata[$cid];
                        else
                            $data[$k]['cname'] .= $cdata[$cid];
                    }
                }
				if($v['bid'] > 0){
					$v['cid2'] = explode(',',$v['cid2']);
					$data[$k]['cname2'] = null;
					if ($v['cid2']) {
						foreach ($v['cid2'] as $cid) {
							if($data[$k]['cname2'])
								$data[$k]['cname2'] .= ' ' . $cdata2[$cid];
							else
								$data[$k]['cname2'] .= $cdata2[$cid];
						}
					}
					$data[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('name');
				}else{
					$data[$k]['cname2'] = '';
					$data[$k]['bname'] = '平台自营';
				}

				$data[$k]['ggdata'] = implode('<br>',$ggdata);
				$sales_num = Db::name('shop_order_goods')->where('aid',aid)->where('proid',$v['id'])->where('status','in','1,2,3')->sum('num');
				$refund_num = Db::name('shop_refund_order_goods')
                    ->alias('rg')
                    ->join('shop_refund_order ro','rg.refund_orderid=ro.id')
                    ->join('shop_order o','ro.orderid=o.id')
                    ->where('o.status','in','1,2,3')
                    ->where('rg.aid',aid)->where('rg.proid',$v['id'])->where('ro.refund_status',2)->sum('rg.refund_num');
                $realsalenum = $sales_num-$refund_num;
				$data[$k]['realsalenum'] = $realsalenum>0?$realsalenum:0;
				if($v['status']==2){ //设置上架时间
					if(strtotime($v['start_time']) <= time() && strtotime($v['end_time']) >= time()){
						$data[$k]['status'] = 1;
					}else{
						$data[$k]['status'] = 0;
					}
				}
				if($v['status']==3){ //设置上架周期
					$start_time = strtotime(date('Y-m-d '.$v['start_hours']));
					$end_time = strtotime(date('Y-m-d '.$v['end_hours']));
					if(($start_time < $end_time && $start_time <= time() && $end_time >= time()) || ($start_time >= $end_time && ($start_time <= time() || $end_time >= time()))){
						$data[$k]['status'] = 1;
					}else{
						$data[$k]['status'] = 0;
					}
				}
				if($v['bid'] == -1) $data[$k]['sort'] = $v['sort'] - 1000000;
                $data[$k]['iscustomoption'] = $iscustomoption;
			}
			$page_total = ceil($count/$limit);
			$page = [
                    'current' => (int)$page,
                    'limit' => (int)$limit,
                    'pages' => $page_total,
                    'total' => $count,
                ];
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'page'=>$page]);
		}
		//分类
		$clistl = Db::name('shop_category')->Field('id,name')->where('aid',$product_library_aid)->where('pid',0)->order('sort desc,id')->select()->toArray();
		foreach($clistl as $k=>$v){
            $childl = Db::name('shop_category')->Field('id,name')->where('aid',$product_library_aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
            foreach($childl as $k2=>$v2){
                $childl2 = Db::name('shop_category')->Field('id,name')->where('aid',$product_library_aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
                $childl[$k2]['child'] = $childl2;
            }
            $clistl[$k]['child'] = $childl;
		}

		$clist = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',0)->order('sort desc,id')->select()->toArray();
		foreach($clist as $k=>$v){
            $child = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
            foreach($child as $k2=>$v2){
                $child2 = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
                $child[$k2]['child'] = $child2;
            }
            $clist[$k]['child'] = $child;
		}
		if(bid > 0){
			//商家的商品分类
			$clist2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray();
			foreach($clist2 as $k=>$v){
				$clist2[$k]['child'] = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
			}
			View::assign('clist2',$clist2);
		}

		//分组
		$glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();
		View::assign('clistl',$clistl);
		View::assign('clist',$clist);
		View::assign('glist',$glist);

		$fromwxvideo = input('param.fromwxvideo')==1?true:false;
		View::assign('fromwxvideo',$fromwxvideo);
		
		if($fromwxvideo){
			$rs = curl_post('https://api.weixin.qq.com/shop/account/get_brand_list?access_token='.Wechat::access_token(aid,'wx'),'{}');
			$rs = json_decode($rs,true);
			$brand_list = $rs['data'];
		}else{
			$brand_list = [];
		}

		if(session('BST_ID')){
			$userlist = Db::name('admin_user')->field('id,aid,un')->where('id','<>',$this->user['id'])->where('bid',0)->where('isadmin',1)->select()->toArray();
			View::assign('cancopy',true);
		}else{
			$userlist = [];
			View::assign('cancopy',false);
		}

	
		$default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
		$levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
        
		View::assign('levellist',$levellist);
		$brand_list[] = ['brand_id'=>2100000000,'brand_wording'=>'无品牌'];
		View::assign('brand_list',$brand_list);
		View::assign('userlist',$userlist);
		View::assign('admin',$this->admin);

		return View::fetch();

    }
    // 转存
     public function copyProduct($ids='',$cid='', $cid1='', $cid2=''){
     	if (!getcustom('product_library_admin_user')){
			showmsg('无权限操作');
		}
        $product_library_aids = Db::name('admin')->where('id',aid)->value('product_library_aid');
	    $product_library_aids = explode(',', $product_library_aids);
	    // dump($ids); dump($cid); dump($cid1); dump($cid2);dump($product_library_aids);
	    if(!is_array($ids)){
	    	$ids = explode(',', $ids);
	    }
	    
        // 复制 粘贴
        foreach ($ids as $key => $id) {
        	$where = [];
	    	$where[] = ['aid','in',$product_library_aids];
			$product = Db::name('shop_product')->where($where)->where('id',$id)->find();
	
			if(!$product) continue;

			$gglist = Db::name('shop_guige')->where('aid',$product['aid'])->where('proid',$product['id'])->select()->toArray();
			$data = $product;
			$data['aid'] = aid;
			$data['bid'] = bid;
			if(bid == 0){
				$data['cid'] = $cid;
			}else{
				$data['cid'] = $cid1;
				$data['cid2'] = $cid2;
			}
			
			// $data['name'] = '复制-'.$data['name'];
	        if($data['detail']){
	            //处理tab组件
	            $detail = json_decode($data['detail'],true);
	            if($detail){
	                foreach ($detail as $k => $item){
	                    if($item['temp'] == 'tab'){
	                        $detail[$k]['id'] = $item['id'].rand(0,9999);
	                        $tablist = Db::name('designerpage_tab')->where('aid',aid)->where('tabid',$item['id'])->select()->toArray();
	                        if($tablist){
	                            foreach ($tablist as $k2 => $item2){
	                                unset($item2['id']);
	                                $item2['tabid'] = $detail[$k]['id'];
	                                Db::name('designerpage_tab')->insert($item2);
	                            }
	                        }
	                    }
	                }
	                $data['detail'] = json_encode($detail);
	            }
	        }
			unset($data['id']);
			unset($data['wxvideo_product_id']);
			unset($data['wxvideo_edit_status']);
			unset($data['wxvideo_status']);
			unset($data['wxvideo_reject_reason']);
			unset($data['sales']);
			unset($data['realsalenum']);
			unset($data['viewnum']);
			unset($data['sort']);
			$data['status'] = 0;
			$data['createtime'] = time();
			if (getcustom('image_search')){
				$data['baidu_img_sync'] = 0;
				$data['baidu_img_sync_l'] = 0;
			}
			$newproid = Db::name('shop_product')->insertGetId($data);
			foreach($gglist as $gg){
				$ggdata = $gg;
				$ggdata['aid'] = aid;
				$ggdata['proid'] = $newproid;
				unset($ggdata['id']);
				unset($ggdata['linkid']);
				Db::name('shop_guige')->insert($ggdata);
			}
			// 同步到多商家
			// $this->tongbuproduct($newproid);
        }
    }
    // 转存
     public function zhuanCun(){
        if (getcustom('product_library_admin_user')){
        	// 平台
            $cid = input('param.cid/s');
            // 多商家
            $cid1 = input('param.cid1/s');
            $cid2 = input('param.cid2/s');
            $ids = input('param.ids');
            if(empty($ids)){
                return json(['status'=>0,'msg'=>'请选择需要编辑的商品']);
            }
            // if(bid == 0 && empty($cid) ){
            //     return json(['status'=>0,'msg'=>'请选择分类']);
            // }
            // if(bid > 0){
            // 	if(!$cid1 || !$cid2){
            // 		return json(['status'=>0,'msg'=>'请选择分类']);
            // 	}
                
            // }
            $this->copyProduct($ids,$cid,$cid1,$cid2);

            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    // 查看
    //编辑商品
	public function libraryview(){
		if (!getcustom('product_library_admin_user')){
			showmsg('无权限操作');
		}
		if(input('param.id')){
			$info = Db::name('shop_product')->where('id',input('param.id/d'))->find();
			if(!$info) showmsg('商品不存在');
            $score_weishu = 0;
		}

		$usdrate = '0';

        $score_weishu = 0;

		//多规格
		$newgglist = array();
		if($info){
            $info['givescore'] = dd_money_format($info['givescore'],$score_weishu);
			$gglist = Db::name('shop_guige')->where('aid',$info['aid'])->where('proid',$info['id'])->select()->toArray();
			foreach($gglist as $k=>$v){
				$v['lvprice_data'] = json_decode($v['lvprice_data']);
                $v['givescore'] = dd_money_format($v['givescore'],$score_weishu);
                $caneditstock = 1;
                $v['caneditstock'] = $caneditstock;
				if($v['ks']!==null){
					$newgglist[$v['ks']] = $v;
				}
                $gglist[$k]['givescore'] = $v['givescore'];
			}
            $commissiondata3 = json_decode($info['commissiondata3'],true);
			foreach($commissiondata3 as $levelid=>$commission){
                $commissiondata3[$levelid]['commission1'] = dd_money_format($commission['commission1'],$score_weishu);
                $commissiondata3[$levelid]['commission2'] = dd_money_format($commission['commission2'],$score_weishu);
            }
            $info['commissiondata3'] = jsonEncode($commissiondata3);
		}
		//分类
		$clist = Db::name('shop_category')->Field('id,name')->where('aid',$info['aid'])->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$child = Db::name('shop_category')->Field('id,name')->where('aid',$info['aid'])->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
			foreach($child as $k2=>$v2){
				$child2 = Db::name('shop_category')->Field('id,name')->where('aid',$info['aid'])->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
				$child[$k2]['child'] = $child2;
			}
			$clist[$k]['child'] = $child;
		}
		if($info['bid'] > 0){
			//商家的分类
			$clist2 = Db::name('shop_category2')->Field('id,name')->where('aid',$info['aid'])->where('bid',$info['bid'])->where('pid',0)->order('sort desc,id')->select()->toArray(); 

			foreach($clist2 as $k=>$v){
				$child = Db::name('shop_category2')->Field('id,name')->where('aid',$info['aid'])->where('bid',$info['bid'])->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
				foreach($child as $k2=>$v2){
					$child2 = Db::name('shop_category2')->Field('id,name')->where('aid',$info['aid'])->where('bid',$info['bid'])->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
					$child[$k2]['child'] = $child2;
				}
				$clist2[$k]['child'] = $child;
			}
		}
		//分组
		$glist = Db::name('shop_group')->where('aid',$info['aid'])->order('sort desc,id')->select()->toArray();
		$freightdata = array();
		if($info && $info['freightdata']){
			$freightdata = Db::name('freight')->where('aid',$info['aid'])->where('id','in',$info['freightdata'])->order('sort desc,id')->select()->toArray();
		}

		$weightdata = array();

		$bset = getBusinessSysset($info['aid']);
		//分成结算类型
        $sysset = getAdminSet($info['aid']);
        if($sysset['fxjiesuantype'] == 1) {
            $jiesuantypeDesc = '成交价';
        }elseif($sysset['fxjiesuantype'] == 2) {
            $jiesuantypeDesc = '销售利润';
        } else {
            $jiesuantypeDesc = '销售价';
        }

		if($info['showtj'] != '') $info['showtj'] = explode(',',$info['showtj']);//0 关注用户
		if($info['gettj'] != '') $info['gettj'] = explode(',',$info['gettj']);
        if($info['cid']) $info['cid'] = explode(',',$info['cid']);
        if($info['cid2']) $info['cid2'] = explode(',',$info['cid2']);
        if($info['commission_mid'])  $info['commission_mid'] = $info['commission_mid'] ? json_decode($info['commission_mid'],true) : [];
		if($info['bid'] == -1) $info['sort'] = $info['sort'] - 1000000;
        $default_cid = Db::name('member_level_category')->where('aid',$info['aid'])->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;

        $aglevellist = Db::name('member_level')->where('aid',$info['aid'])->where('cid', $default_cid)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
        $levellist = Db::name('member_level')->where('aid',$info['aid'])->where('cid', $default_cid)->order('sort,id')->select()->toArray();

		$gdlevellist = [];


		if($info['id']){
			$fuwulist = Db::name('shop_fuwu')->where('aid',$info['aid'])->where('bid',$info['bid'])->order('sort desc,id')->select()->toArray();
		}else{
			$fuwulist = Db::name('shop_fuwu')->where('aid',$info['aid'])->where('bid',$info['bid'])->order('sort desc,id')->select()->toArray();
		}


		//商品参数
		$parambid = $info['bid'];

		// dump($parambid);die;
        $whereParam = [];
        $whereParam[] = ['aid','=',$info['aid']];
        $whereParam[] = ['status','=',1];
        if($info['cid']){
            $whereCid = [];
            foreach($info['cid'] as $k => $c2){
                if($c2 == '') continue;
                $whereCid[] = "find_in_set(".intval($c2).",cid)";
            }
            if($whereCid){
				$whereParam[] = ['bid','=',$parambid];
				$whereParam[] = Db::raw(implode(' or ',$whereCid). " or cid =''");

            }else{
				$whereParam[] = ['bid','=',$parambid];
                $whereParam[] = Db::raw("cid =''");
			}
        }else{
			$whereParam[] = ['bid','=',$parambid];
            $whereParam[] = Db::raw(" cid =''");
        }
        // dump($whereParam);die;
		$paramList = Db::name('shop_param')->where($whereParam)->order('sort desc,id')->select()->toArray();
       // dump($paramList);die;
		View::assign('paramList',$paramList);
	


		$paramdata = $info['paramdata'] ? json_decode($info['paramdata'],true) : [];
//        dd($paramdata);
        $auth = [];
        $info['paramdata'] = str_ireplace("'", "\'", $info['paramdata']);

        $requiredField = [];

		View::assign('requiredField',$requiredField);
		View::assign('fuwulist',$fuwulist);
		View::assign('aglevellist',$aglevellist);
		View::assign('levellist',$levellist);
		View::assign('gdlevellist',$gdlevellist);
		View::assign('info',$info);
		View::assign('newgglist',$newgglist);
		View::assign('clist',$clist);
		View::assign('clist2',$clist2);
		View::assign('glist',$glist);
		View::assign('freightdata',$freightdata);
		View::assign('bset',$bset);
        View::assign('jiesuantypeDesc',$jiesuantypeDesc);
		View::assign('paramdata',$paramdata);
		$fromwxvideo = input('param.fromwxvideo')==1?true:false;
		
		if($fromwxvideo){
			$rs = curl_post('https://api.weixin.qq.com/shop/account/get_brand_list?access_token='.Wechat::access_token($info['aid'],'wx'),'{}');
			$rs = json_decode($rs,true);
			$brand_list = $rs['data'];
		}else{
			$brand_list = [];
		}
		$brand_list[] = ['brand_id'=>2100000000,'brand_wording'=>'无品牌'];
		View::assign('brand_list',$brand_list);
		View::assign('fromwxvideo',$fromwxvideo);

		return View::fetch();
	}

    //推送商品到万里牛
    public function batchSync(){
        if(getcustom('erp_hupun')){
            $ids = input('post.ids/a');
            try {
                $wln = new \app\custom\Hupun(aid);
				if($wln->status == 0) return json(['status'=>0,'msg' => '未配置万里牛信息']);
                $results = ['total' => count($ids), 'success' => 0, 'fail' => 0, 'fail_ids' => [] ];

                //添加频率控制（每分钟最多10次）
                $requestCount = 0;
                $startTime = time();

                foreach ($ids as $proid) {
                    // 频率控制
                    if ($requestCount >= 10) {
                        $elapsed = time() - $startTime;
                        if ($elapsed < 60) {
                            sleep(60 - $elapsed); // 等待剩余时间
                        }
                        $requestCount = 0;
                        $startTime = time();
                    }

                    $result = $wln->productPush($proid);
                    $requestCount++;

                    if (isset($result['status']) && $result['status'] == 1) {
                        $results['success']++;
                    } else {
                        $results['fail']++;
                        $results['fail_ids'][] = $proid;
                        \think\facade\Log::error("商品同步失败: {$proid} ".($result['msg'] ?? ''));
                    }
                }

                return json([ 'status' => 1, 'msg' => "同步完成，成功 {$results['success']} 个，失败 {$results['fail']} 个", 'data' => $results ]);

            } catch (\Exception $e) {
                \think\facade\Log::error("批量同步异常: " . $e->getMessage());
                return json(['code' => 500, 'msg' => '系统错误：' . $e->getMessage()]);
            }
        }
    }

    //同步万里牛库存
    public function refreshWlnStock(){
        if(getcustom('erp_hupun')){
            $wln = new \app\custom\Hupun(aid);
			if($wln->status == 0) return json(['status'=>0,'msg' => '未配置万里牛信息']);
            $page = 1;
            $limit = 100;
            $totalPages = 0;
            $count = 0;
            do {
                $resData = $wln->getStockAll($page, $limit);
                // 获取总条数计算总页数（仅第一次需要）
                if($page === 1 && isset($resData['total'])){
                    $totalPages = ceil($resData['total'] / $limit);
                }

                $data = $resData['inventories'];
                foreach ($data as $key => $val){
                    if(!$val['oln_item_id'] || !$val['oln_sku_id']){
                        continue;
                    }
                    $proid = $val['oln_item_id'];
                    $ggid  = $val['oln_sku_id'];
                    $guige = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('id',$ggid)->find();
                    if($guige){
                        $thisStock = max($val['quantity'], 0);
                        Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('id',$ggid)->update(['stock'=>$thisStock]);
                        $stock = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('id',$ggid)->sum('stock');
                        Db::name('shop_product')->where('aid',aid)->where('id',$proid)->update(['stock'=>$stock]);
                        $count++;
                    }
                }
                $page++;

            } while ($page <= $totalPages);

            return json(['status'=>1,'msg' => '刷新成功','count'=>$count]);
        }
    }

    //商品修改记录
    public function product_log(){
        if(getcustom('shop_product_log')){
            if(request()->isAjax()){
                $page = input('param.page')?:1;
                $limit = input('param.limit')?:10;
                if(input('param.field') && input('param.order')){
                    $order = input('param.field').' '.input('param.order');
                }else{
                    $order = 'id desc';
                }
                $where = array();
                $where[] = ['aid','=',aid];
                if(bid==0){
                    $bid = input('param.bid');
                    if($bid){
                        if($bid == 'all'){
                            $where[] = ['bid','>=',0];
                        }else{
                            $where[] = ['bid','=',$bid];
                        }
                    }elseif(input('param.showtype')==2){
                        $where[] = ['bid','>',0];
                    }elseif(input('param.showtype')=='all'){
                        $where[] = ['bid','>=',0];
                    }else{
                        $where[] = ['bid','=',0];
                    }
                }else{
                    $where[] = ['bid','=',bid];
                }
                if(input('param.product_name')) $where[] = ['product_name','like','%'.input('param.product_name').'%'];
                if(input('param.proid'))$where[] = ['proid','=',input('param.proid')];
                if(input('param.bid'))$where[] = ['bid','=',input('param.bid')];
                $count = 0 + Db::name('shop_product_log')->where($where)->count();
                $data = Db::name('shop_product_log')->where($where)->page($page,$limit)->order($order)->select()->toArray();

                foreach($data as $k=>$v){
                    $v['un'] = '';
                    if($v['uid']){
                        $un = Db::name('admin_user')->where('id',$v['uid'])->where('aid',aid)->value('un');
                        $v['un'] = $un??'已失效';
                    }
                    $data[$k] = $v;
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            View::assign('showtype',input('showtype'));
            View::assign('isadmin',$this->user['isadmin']);
            return View::fetch();
        }
    }

    //商品修改记录删除
    public function product_log_del(){
        if(getcustom('shop_product_log')) {
            $ids = input('post.ids/a');
            Db::name('shop_product_log')->where('aid', aid)->where('id', 'in', $ids)->delete();
            \app\common\System::plog('删除商品修改记录' . implode(',', $ids));
            return json(['status' => 1, 'msg' => '删除成功']);
        }
    }

    /**
     * 商品批量设置
     * @author: liud
     * @time: 2026/3/27 09:08
     */
    public function product_batch_set(){
        $score_weishu_status = getcustom('score_weishu');
        $business_selfscore_custorn = getcustom('business_selfscore');
        $business_score_jiesuan = getcustom('business_score_jiesuan');
        $extend_supply_center = getcustom('extend_supply_center');
        $product_pingce = getcustom('product_pingce');
        if(getcustom('shop_product_batch_set')) {
            $post = input('post.');
            if(!$post){
                return json(['status' => 0, 'msg' => '参数错误']);
            }

            if(!$post['type']){
                return json(['status' => 0, 'msg' => '修改类型错误']);
            }

            $product_ids_arr = json_decode($post['product_ids'], true);
            if(empty($product_ids_arr)){
                return json(['status' => 0, 'msg' => '请选择要设置的商品']);
            }

            foreach ($product_ids_arr as $k => $proid){

                $product = Db::name('shop_product')->where('aid',aid)->where('id',$proid)->find();
                if(!$product){
                    continue;
                }

                if($post['type'] == 'price'){//修改价格

                    $guige = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->field('id,sell_price,lvprice_data')->select();

                    if($product['price_type'] == 1){//不包含询价商品
                        continue;
                    }

                    //调整的数值
                    $price_value = $post['price_value'];
                    if($price_value <= 0){
                        return json(['status' => 0, 'msg' => '调整的数值必须大于0']);
                    }

                    $product_update = [];

                    //*******************处理商品****************
                    $jsh_money = 0;
                    if($post['adjust_type'] == 'fixed'){
                        //固定金额
                        $jsh_money = $price_value;
                    }elseif ($post['adjust_type'] == 'percent'){
                        //百分比
                        $jsh_money = bcmul($product['sell_price'],($price_value / 100),2);
                    }

                    if($post['price_action'] == 'increase'){
                        //提高
                        $product_update['sell_price'] = bcadd($product['sell_price'],$jsh_money,2);
                    }elseif ($post['price_action'] == 'decrease'){
                        //降低
                        $product_sell_price = bcsub ($product['sell_price'],$jsh_money,2);
                        $product_update['sell_price'] = ($product_sell_price <= 0) ? 0 : $product_sell_price;
                    }

                    //会员价格
                    if($product['lvprice_data']){
                        $p_lvprice_data = json_decode($product['lvprice_data'], true);
                        foreach ($p_lvprice_data as &$pv){
                            $jsh_money = 0;
                            if($post['adjust_type'] == 'fixed'){
                                //固定金额
                                $jsh_money = $price_value;
                            }elseif ($post['adjust_type'] == 'percent'){
                                //百分比
                                $jsh_money = bcmul($pv,($price_value / 100),2);
                            }
                            if($post['price_action'] == 'increase'){
                                //提高
                                $pv = bcadd($pv,$jsh_money,2);
                            }elseif ($post['price_action'] == 'decrease'){
                                //降低
                                $p_lvprice = bcsub($pv,$jsh_money,2);
                                $pv = ($p_lvprice <= 0) ? 0 : $p_lvprice;
                            }
                        }
                        unset($pv);
                        $product_update['lvprice_data'] = jsonEncode($p_lvprice_data);
                    }

                    Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($product_update);

                    //*******************处理规格****************
                    if($guige){
                        foreach ($guige as $kg => $vg){
                            $jsh_money = 0;
                            if($post['adjust_type'] == 'fixed'){
                                //固定金额
                                $jsh_money = $price_value;
                            }elseif ($post['adjust_type'] == 'percent'){
                                //百分比
                                $jsh_money = bcmul($vg['sell_price'],($price_value / 100),2);
                            }

                            $guige_update = [];

                            if($post['price_action'] == 'increase'){
                                //提高
                                $guige_update['sell_price'] = bcadd($vg['sell_price'],$jsh_money,2);
                            }elseif ($post['price_action'] == 'decrease'){
                                //降低
                                $guige_sell_price = bcsub($vg['sell_price'],$jsh_money,2);
                                $guige_update['sell_price'] = ($guige_sell_price <= 0) ? 0 : $guige_sell_price;
                            }

                            //会员价格
                            if($vg['lvprice_data']){
                                $g_lvprice_data = json_decode($vg['lvprice_data'], true);
                                foreach ($g_lvprice_data as &$gv){
                                    $jsh_money = 0;
                                    if($post['adjust_type'] == 'fixed'){
                                        //固定金额
                                        $jsh_money = $price_value;
                                    }elseif ($post['adjust_type'] == 'percent'){
                                        //百分比
                                        $jsh_money = bcmul($gv,($price_value / 100),2);
                                    }

                                    if($post['price_action'] == 'increase'){
                                        //提高
                                        $gv = bcadd($gv,$jsh_money,2);
                                    }elseif ($post['price_action'] == 'decrease'){
                                        //降低
                                        $guige_lvprice = bcsub($gv,$jsh_money,2);
                                        $gv = ($guige_lvprice <= 0) ? 0 : $guige_lvprice;
                                    }
                                }
                                unset($gv);
                                $guige_update['lvprice_data'] = jsonEncode($g_lvprice_data);
                            }

                            Db::name('shop_guige')->where('aid',aid)->where('id',$vg['id'])->update($guige_update);
                        }
                    }

                    \app\common\System::plog('批量设置商品销售价格' . implode(',', $product_ids_arr));

                }elseif ($post['type'] == 'points-gift'){//修改赠送积分

                    $guige = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->field('id,givescore')->select();

                    //调整的数值
                    $price_value = $post['points_value'];
                    if($price_value <= 0){
                        return json(['status' => 0, 'msg' => '调整的数值必须大于0']);
                    }

                    if($guige){
                        $givescore = 0;
                        foreach ($guige as $kg => $vg){
                            $jsh_money = 0;
                            if($post['adjust_type'] == 'fixed'){
                                //固定金额
                                $jsh_money = $price_value;
                            }elseif ($post['adjust_type'] == 'percent'){
                                //百分比
                                $jsh_money = bcmul($vg['givescore'],($price_value / 100),6);
                            }

                            $guige_update = [];

                            //积分小数点
                            $score_weishu = 0;
                            if($score_weishu_status){
                                $score_weishu = $this->adminSet['score_weishu']??0;
                            }

                            if($post['price_action'] == 'increase'){
                                //提高
                                $guige_sell_price = bcadd($vg['givescore'],$jsh_money,6);
                                $guige_update['givescore'] = ($guige_sell_price <= 0) ? 0 : dd_score_format($guige_sell_price,$score_weishu);
                            }elseif ($post['price_action'] == 'decrease'){
                                //降低
                                $guige_sell_price = bcsub($vg['givescore'],$jsh_money,6);
                                $guige_update['givescore'] = ($guige_sell_price <= 0) ? 0 : dd_score_format($guige_sell_price,$score_weishu);
                            }

                            $givescore = $guige_update['givescore'];

                            Db::name('shop_guige')->where('aid',aid)->where('id',$vg['id'])->update($guige_update);
                        }

                        Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update(['givescore' => $givescore]);
                    }

                    \app\common\System::plog('批量设置商品'.t('积分').'赠送数量' . implode(',', $product_ids_arr));

                }elseif ($post['type'] == 'points-dk'){//修改赠送抵扣

                    //调整的数值
                    $scoredkmaxval = $post['scoredkmaxval'];
                    if($post['points_dk_type'] == 1 || $post['points_dk_type'] == 2){
                        if($scoredkmaxval == ''){
                            return json(['status' => 0, 'msg' => '调整的数值不能为空']);
                        }
                        if($scoredkmaxval < 0){
                            return json(['status' => 0, 'msg' => '调整的数值不能小于0']);
                        }
                    }

                    $product_update = [];

                    $business_selfscore = 0;
                    if(($business_selfscore_custorn || $business_score_jiesuan) && bid > 0){
                        $bset = getBusinessSysset(aid);
                        $business_selfscore = $bset['business_selfscore'];
                    }

                    //积分小数点
                    $score_weishu = 0;
                    if($score_weishu_status){
                        $score_weishu = $this->adminSet['score_weishu']??0;
                    }

                    if(bid == 0 || $business_selfscore == 1){
                        $product_update['scoredkmaxset'] = $post['points_dk_type'];
                        $product_update['scoredkmaxval'] = dd_score_format($scoredkmaxval,$score_weishu);
                    }

                    Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($product_update);

                    \app\common\System::plog('批量设置商品'.t('积分').'抵扣数量' . implode(',', $product_ids_arr));

                }elseif ($post['type'] == 'freight'){//配送模版

                    //调整的数值
                    if($post['freight_type'] == 0 && !$post['freightdata']){
                        return json(['status' => 0, 'msg' => '请选择配送模版']);
                    }

                    $product_update = [];

                    $source_type = 0;
                    if($extend_supply_center){
                        $source_type  = $product['source_type']??0;
                        if($product['source'] && $product['source'] == 'supply_center' && $product['source_type'] != -1 ){
                            return json(['status' => 0, 'msg' => '商品['.$product['name'].']不支持编辑']);
                        }
                    }

                    if(!$source_type){
                        $product_update['freighttype'] = $post['freight_type']??0;
                        if($product_pingce && $product['product_type'] == 9){
                            $product_update['freighttype'] = 3;//配送方式强制自动发货
                        }
                        $product_update['freightdata'] = $post['freightdata']??'';
                    }

                    Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($product_update);

                    \app\common\System::plog('批量设置商品配送模版' . implode(',', $product_ids_arr));

                }elseif ($post['type'] == 'category'){//商品分类

                    $product_update = [];
                    $product_update['cid'] = $post['cid'] ?? '';
                    Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($product_update);

                    \app\common\System::plog('批量设置商品的分类' . implode(',', $product_ids_arr));
                }elseif ($post['type'] == 'category2'){//商家分类

                    $product_update = [];
                    if(bid > 0){
                        $product_update['cid2'] = $post['cid2'] ?? '';
                    }
                    Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($product_update);

                    \app\common\System::plog('批量设置商品的商家商品分类' . implode(',', $product_ids_arr));
                }
            }

            return json(['status' => 1, 'msg' => '操作成功']);
        }
    }

    //判断商品修改是否需要审核
    public function isProductAudit($oldProduct, $newProductData, $oldSpecs, $newSpecs,$checkProduct = true){
        //不需要审核的商品字段
        $noAuditFields = ['sort','stock'];

        //判断商品字段是否需要审核
        if($checkProduct && $oldProduct && $newProductData) {
            //判断商品字段
            foreach ($newProductData as $field => $newValue) {
                if (in_array($field, $noAuditFields)) {
                    continue;
                }
                $oldValue = $oldProduct[$field] ?? null;
                if ($oldValue != $newValue) {
                    // 记录日志
                    \think\facade\Log::info("商品字段变化: {$field} | 原值: {$oldValue} | 新值: {$newValue}");
                    return true;
                }
            }
        }

        //判断规格格式是否变化 如果提交的规格数量与原规格数量不同，说明有新增或删除
        if(count($newSpecs) != count($oldSpecs)){
            \think\facade\Log::info("规格数量变化: 原 ".count($oldSpecs)." 新 ".count($newSpecs));
            return true;
        }

        //逐个对比提交的规格数据
        $oldSpecMap = [];
        foreach($oldSpecs as $spec){
            $oldSpecMap[$spec['ks']] = $spec;
        }

        foreach($newSpecs as $ks => $newSpec){
            // 如果提交的规格在原规格中不存在，说明是新增
            if(!isset($oldSpecMap[$ks])){
                \think\facade\Log::info("新增规格: ks={$ks}");
                return true;
            }
            $oldSpec = $oldSpecMap[$ks];

            // 只对比提交的字段，排除 stock
            foreach($newSpec as $field => $newValue){
                if($field == 'stock'){
                    continue;
                }
                $oldValue = $oldSpec[$field] ?? null;
                if($oldValue != $newValue){
                    \think\facade\Log::info("规格字段变化: ks={$ks}, field={$field}, 原值: {$oldValue}, 新值: {$newValue}");
                    return true;
                }
            }
        }
        $exit = Db::name('shop_product_audit')->where('aid',aid)->where('id',$oldProduct['id'])->where('ischecked','in',[2,3])->find();
        if($exit){
            \think\facade\Log::info("商品审核中: id={$oldProduct['id']}");
            return true;
        }

        return false;
    }
    public function getmutilproduct(){
        if(getcustom('shop_wifiprint_area')){
            $proids = input('param.proids');
            $list = Db::name('shop_product')->where('aid',aid)->where('id','in',$proids)->select()->toArray();
            return json(['productlist'=>$list]);
        }
    }

    //匹配商品参与的营销活动
    private function matchProductActivity($product,$showtype=0){
        $activity = [];
        $time = time();
        $now = date('Y-m-d H:i:s', $time);

        //购物满减
        $mjset = Db::name('manjian_set')->where('aid', aid)->find();
        if($mjset && $mjset['status'] == 1 && $mjset['mjdata']){
            $mjdata = json_decode($mjset['mjdata'], true);
            if(is_array($mjdata) && $this->isProductInScope($product, $mjset)){
                foreach ($mjdata as $itme) {
                    $activity[] = [
                        'icon' => '减',
                        'url'  => bid > 0 ? '' : url('Manjian/set') . '/isopen/1', //多商户没有满减设置
                        'name' => '满' . $itme['money'] . '减' . $itme['jian'],
                    ];
                }
            }
        }

        //商品促销
        $cuxiao = Db::name('cuxiao')->where('aid', aid)->where('bid', $product['bid'])->where('starttime', '<=', $time)->where('endtime', '>=', $time)->select()->toArray();
        $cuxiaoType = [1 => '满额立减', 2 => '满额赠送', 3 => '加价换购', 4 => '满额打折',5 => '满件打折', 6 => '满件立减'];
        if (getcustom('yx_product_free_gift_minimum')) {
            $cuxiaoType[7] = '满件赠送';
        }
        foreach ($cuxiao as $cx) {
            if ($this->isProductInScope($product, $cx,true)) {
                $activity[] = [
                    'icon' => '促',
                    'url'  => url('Cuxiao/edit') . '/id/' . $cx['id'] . '/',
                    'name' => $cx['type'] == 0 ? $cx['name'] : ($cuxiaoType[$cx['type']] ?? ''),
                ];
            }
        }

        //购物返现
        $cashback = Db::name('cashback')->where('aid', aid)->where('bid', $product['bid'])->where('starttime', '<=', $time)->where('endtime', '>=', $time)->select()->toArray();
        $backType = [1 => t('余额'), 2 => t('佣金'), 3 => t('积分')];
        foreach($cashback as $back){
            if($back['back_ratio'] <= 0) continue;
            if($this->isProductInScope($product, $back,true)){
                $activity[] = [
                    'icon' => '返',
                    'url'  => url('Cashback/edit') . '/id/' . $back['id'] . '/',
                    'name' => $back['back_ratio'] . '%' . ($backType[$back['back_type']] ?? ''),
                ];
            }
        }

        //优惠券
        $coupon = Db::name('coupon')->where('aid', aid)->where('bid', $product['bid'])->where('starttime', '<=', $now)->where('endtime', '>=', $now)->select()->toArray();
        $couponType = [1 => '代金券', 2 => '礼品券', 3 => '计次券', 4 => '运费抵扣券', 10 => '折扣券'];
        foreach ($coupon as $cp) {
            $isAdd = false;

            // 购买商品赠送
            if($cp['buyprogive'] == 1 && $cp['buyproids']){
                $buyproIds = explode(',', $cp['buyproids']);
                $giveNums  = explode(',', $cp['buypro_give_num']);
                $giveKey   = array_search($product['id'], $buyproIds);

                if($giveKey !== false && isset($giveNums[$giveKey]) && $giveNums[$giveKey] > 0){
                    $isAdd = true;
                }
            }

            // 适用范围（仅代金券和折扣券）
            if(!$isAdd && in_array($cp['type'], [1, 10])){
                if($this->isProductInScope($product, $cp,true)){
                    $isAdd = true;
                }
            }

            if($isAdd){
                $name = $couponType[$cp['type']] ?? '';
                if($cp['type'] == 1){
                    $name .= ' ￥' . $cp['money'];
                } elseif($cp['type'] == 3){
                    $name .= ' ' . $cp['limit_count'] . '次';
                } elseif($cp['type'] == 10){
                    $name .= ' ' . $cp['discount'] . '%';
                }
                $activity[] = [
                    'icon' => '券',
                    'url'  => url('Coupon/edit') . '/id/' . $cp['id'] . '/',
                    'name' => $name,
                ];
            }
        }

        //生成 HTML
        $join_activity = '';
        $isHidden = false;
        foreach($activity as $index => $value){
            $hiddenClass = '';
            $hiddenStyle = '';
            if($index >= 5){
                $hiddenStyle = 'display:none;';
                $hiddenClass = ' hidden-activity';
                $isHidden = true;
            }
            $onclickAttr = '';
            if($value['url']){
                $hiddenStyle .= ($showtype == 2) ? '' : 'cursor: pointer;';
                $onclickAttr = ($showtype == 2) ? '' : ' onclick="openmax(\'' . $value['url'] . '\')"';
            }
            $join_activity .= '<div class="activity-item' . $hiddenClass . '" style="' . $hiddenStyle . 'margin:5px 0;"' . $onclickAttr . '>
                <span style="width:22px;height:22px;line-height:22px;text-align:center;border-radius:50%;background:#f56c6c;color:#fff;font-size:12px;margin-right:8px;flex-shrink:0;display:inline-block;vertical-align:middle;">' . $value['icon'] . '</span>
                <span style="font-size:13px;color:#333;">' . $value['name'] . '</span>
            </div>';
        }
        if($isHidden){
            $join_activity .= '<div style="clear:both;margin:10px auto 0;width: 50px;cursor: pointer;text-align: center;user-select:none;color:#080" onclick="putActivityAway(this)">展开 ▼</div>';
        }
        return $join_activity;
    }

    //判断商品是否在活动适用范围内
    private function isProductInScope($product, $activity,$includeSubCategories = false){
        $fwtype = $activity['fwtype'] ?? '';

        //所有商品
        if($fwtype == 0)  return true;

        //指定类目
        if($fwtype == 1 && !empty($activity['categoryids'])) {
            $catArr = explode(',', $activity['categoryids']);
            $productCids = is_array($product['cid']) ? $product['cid'] : (!empty($product['cid'])? explode(',', $product['cid']):[] );
            if($productCids){
            	//判断分类是否包含子级分类
	            if($includeSubCategories){
	                $clist = Db::name('shop_category')->where('pid','in',$catArr)->select()->toArray();
	                foreach($clist as $vc){
	                    $catArr[] = $vc['id'];
	                    $cate2 = Db::name('shop_category')->where('pid',$vc['id'])->find();
	                    $catArr[] = $cate2['id'];
	                }
	            }
	            return count(array_intersect($catArr, $productCids)) > 0;
            }else{
            	return false;
            }
        }

        //指定商家类目
        if($fwtype == 6 && !empty($activity['categoryids2'])){
            $catArr2 = explode(',', $activity['categoryids2']);
            $productCids2 = is_array($product['cid2']) ? $product['cid2'] : ( !empty($product['cid2'])?explode(',', $product['cid2']):'' );
            if($productCids2){
	            if($includeSubCategories){
	                $clist2 = Db::name('shop_category2')->where('pid','in',$catArr2)->select()->toArray();
	                foreach ($clist2 as $vc){
	                    $catArr2[] = $vc['id'];
	                    $cate2 = Db::name('shop_category2')->where('pid',$vc['id'])->find();
	                    $catArr2[] = $cate2['id'];
	                }
	            }
	            return count(array_intersect($catArr2, $productCids2)) > 0;
	        }else{
	        	return false;
	        }
        }

        //指定商品
        if($fwtype == 2 && !empty($activity['productids'])) {
            $productIdArr = explode(',', $activity['productids']);
            return in_array($product['id'], $productIdArr);
        }
        return false;
    }

    //商品审核列表
    public function audit_list(){

        if(request()->isAjax()){
            $page = input('param.page')?:1;
            $limit = input('param.limit')?:10;
            $field_name = input('param.field');
            $order_type = input('param.order');
            if($order_type && !in_array($order_type, ['asc', 'desc'])){
                return json(['code' => -1, 'msg' => '排序参数错误']);
            }
            if($field_name && !in_array($field_name, ['id', 'stock', 'sales','sort', 'createtime'])){
                return json(['code' => -1, 'msg' => '排序字段错误']);
            }
            if($field_name && $order_type){
                $order = $field_name.' '.$order_type;
            }else{
                //默认按提交先后正序，最早提交的排最前（审核表主键与商品id一致）
                $order = 'id asc';
            }
            $where = array();
            $where[] = ['aid','=',aid];
            if(bid==0){
                $bid = input('param.bid');
                if(input('param.showallbusiness')){
                    //显示全部
                    if(!isset($bid)) $bid = 'all';
                }
                if($bid){
                    if($bid == 'all'){
                        $where[] = ['bid','>=',0];
                    }else{
                        $where[] = ['bid','=',$bid];
                    }
                }else{
                    $where[] = ['bid','>',0];
                    $where[] = ['linkid','=',0];
                    if(getcustom('user_auth_province')){
                        //管理员省市权限
                        $bids = \app\common\Business::get_auth_bids($this->user);
                        if($bids!='all'){
                            $where[] = ['bid','in',$bids];
                        }
                    }
                }
                if(getcustom('user_area_agent') && $this->user['isadmin']==3){
                    $areaBids = \app\common\Business::getUserAgentBids(aid,$this->user);
                    $where[] = ['bid','in',$areaBids];
                }

                //显示全部时查询商家
                if($bid == 'all' && input('param.bname')){
                    $where2 = [];
                    $where2[] = ['name','like','%'.input('param.bname').'%'];
                    $where2[] = ['aid','=',aid];
                    $bids = Db::name('business')->where($where2)->column('id');
                    if($bids){
                        $where[] = ['bid','in',$bids];
                    }else{
                        $where[] = ['id','=',0];
                    }
                }

                if(getcustom('admin_user_business_range')){
                    if($bid || input('param.showtype')==2 || input('param.showtype')=='all'){
                        if($bid){
                            $bshowtype = $bid == 'all'?'all':2;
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
            $where[] = ['douyin_product_id','=',''];
            if(getcustom('product_supply_chain')){
                //供应链选品单独显示
                $where[] = ['product_type','<>',7];
            }
            if(getcustom('extend_exchange_card_yuyue_send') || getcustom('extend_exchange_card_product_pickuptime')){
            	$producttype = input('param.producttype/s','');
                if($producttype !=''){
                    $where[] = ['product_type','=',$producttype];
                }
            }
            if(getcustom('extend_supply_center')){
                $opttype = input('?param.opttype')?input('param.opttype'):'';
                if($opttype == 'supplycenter' || $opttype == 'shop_add_stock'){
                    $where[] = ['source_type','=',0];
                }
            }
            if(input('?param.ischecked') && input('param.ischecked')!=='') $where[] = ['ischecked','=',input('param.ischecked')];
            if(input('param.name')){
                $searchField = 'name';
                if(getcustom('product_keyword')){
                    $ProductKeywordAuth = true;
                    $admin_user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                    if($admin_user['auth_type'] !=1 ){
                        $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                        if(!in_array('ProductKeyword,ProductKeyword',$admin_auth)){
                            $ProductKeywordAuth = false;
                        }
                    }
                    if($ProductKeywordAuth){
                        $searchField .= "|keyword";
                    }
                }
                $where[] = ["{$searchField}",'like','%'.input('param.name').'%'];
                //$where[] = ['name','like','%'.$_GET['name'].'%'];
            }
            if(input('?param.status') && input('param.status')!==''){
                $status = input('param.status');
                $nowtime = time();
                $nowhm = date('H:i');
                if($status==1){
                    $where[] = Db::raw("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=".$nowtime." and unix_timestamp(end_time)>=".$nowtime.") or (`status`=3 and ((start_hours<end_hours and start_hours<='".$nowhm."' and end_hours>='".$nowhm."') or (start_hours>=end_hours and (start_hours<='".$nowhm."' or end_hours>='".$nowhm."'))) )");
                }else{
                    $where[] = Db::raw("`status`=0 or (`status`=2 and (unix_timestamp(start_time)>".$nowtime." or unix_timestamp(end_time)<".$nowtime.")) or (`status`=3 and ((start_hours<end_hours and (start_hours>'".$nowhm."' or end_hours<'".$nowhm."')) or (start_hours>=end_hours and (start_hours>'".$nowhm."' and end_hours<'".$nowhm."'))) )");
                }
            }
            if(input('?param.cid') && input('param.cid')!==''){
                $cid = input('param.cid');
                //子分类
                $clist = Db::name('shop_category')->where('aid',aid)->where('pid',$cid)->column('id');
                if($clist){
                    $clist2 = Db::name('shop_category')->where('aid',aid)->where('pid','in',$clist)->column('id');
                    $cCate = array_merge($clist, $clist2, [$cid]);
                    if($cCate){
                        $whereCid = [];
                        foreach($cCate as $k => $c2){
                            $whereCid[] = "find_in_set(".intval($c2).",cid)";
                        }
                        $where[] = Db::raw(implode(' or ',$whereCid));
                    }
                } else {
                    $where[] = Db::raw("find_in_set(".intval($cid).",cid)");
                }
            }
            if(input('?param.cid2') && input('param.cid2')!==''){
                $cid = input('param.cid2');
                //子分类
                $clist = Db::name('shop_category2')->where('aid',aid)->where('pid',$cid)->column('id');
                if($clist){
                    $clist2 = Db::name('shop_category2')->where('aid',aid)->where('pid','in',$clist)->column('id');
                    $cCate = array_merge($clist, $clist2, [$cid]);
                    if($cCate){
                        $whereCid = [];
                        foreach($cCate as $k => $c2){
                            $whereCid[] = "find_in_set(".intval($c2).",cid2)";
                        }
                        $where[] = Db::raw(implode(' or ',$whereCid));
                    }
                } else {
                    $where[] = Db::raw("find_in_set(".intval($cid).",cid2)");
                }
            }
            if(input('?param.gid') && input('param.gid')!=='') $where[] = Db::raw("find_in_set(".input('param.gid/d').",gid)");
            if(getcustom('mendian_upgrade')){
                $mendian_upgrade_status = Db::name('admin')->where('id',aid)->value('mendian_upgrade_status');
                if($mendian_upgrade_status == 1 && input('param.mdid/d')){
                    $where[] = Db::raw("`bind_mendian_ids`='-1' or find_in_set(".input('param.mdid/d').",bind_mendian_ids)");
                }
            }
            //供应商编号搜索
            if(getcustom('product_supplier')){
                if(input('param.supplier_number')){
                    $where[] = ['supplier_number','like','%'.input('param.supplier_number').'%'];
                }
            }
            if(getcustom('shop_product_code_search')){
                $code = trim(input('param.code'));
                if($code){
                    // 先转义反斜杠、再转义单引号、最后转义 LIKE 通配符，防止注入与通配符注入
                    $codeEsc = str_replace(['\\', "'", '%', '_'], ['\\\\', "\\'", '\\%', '\\_'], $code);
                    $codeWhere = "procode like '%".$codeEsc."%' OR barcode like '%".$codeEsc."%'";
                    $proids = Db::name('shop_guige')->where('aid',aid)->where('barcode|procode','like','%'.$code.'%')->column('proid');
                    if($proids){
                        $proids = implode(',',array_map('intval',array_unique($proids)));
                        $codeWhere .= " OR id in ({$proids})";
                    }
                    $where[] = Db::raw($codeWhere);
                }
            }

            if(input('param.proids'))$where[] = ['id','in',input('param.proids')];
            if(input('id')){
                $where[] = ['id','=',input('id/d')];
            }

            $count = 0 + Db::name('shop_product_audit')->where($where)->count();
            $data = Db::name('shop_product_audit')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            $cdata = Db::name('shop_category')->where('aid',aid)->column('name','id');
            if(bid > 0){
                $cdata2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->order('sort desc,id')->column('name','id');
            }

            foreach($data as $k=>$v){
                $gglist = Db::name('shop_guige_audit')->where('aid',aid)->where('proid',$v['id'])->select()->toArray();
                $ggdata = array();
                foreach($gglist as $gg){
                    if($gg['stock']<$gg['stock_warning']){
                        if(getcustom('product_stock_warning')){
                            $ggdata[] = $gg['name'].' × '.$gg['stock'] .'<button class="layui-btn layui-btn-xs layui-btn-disabled" style="color:#333">￥'.$gg['sell_price'].'</button><font color="red"> (库存不足)</font>';
                        }
                    }else{
                        $ggdata[] = $gg['name'].' × '.$gg['stock'] .' <button class="layui-btn layui-btn-xs layui-btn-disabled" style="color:#333">￥'.$gg['sell_price'].'</button>';
                    }
                }
                $v['cid'] = !empty($v['cid'])?explode(',',$v['cid']):[];
                $data[$k]['cname'] = null;
                if ($v['cid']) {
                    foreach ($v['cid'] as $cid) {
                        if($data[$k]['cname'])
                            $data[$k]['cname'] .= ' ' . $cdata[$cid];
                        else
                            $data[$k]['cname'] .= $cdata[$cid];
                    }
                }
                if($v['bid'] > 0){
                    $v['cid2'] = !empty($v['cid2'])?explode(',',$v['cid2']):[];
                    $data[$k]['cname2'] = null;
                    if ($v['cid2']) {
                        foreach ($v['cid2'] as $cid) {
                            if($data[$k]['cname2'])
                                $data[$k]['cname2'] .= ' ' . $cdata2[$cid];
                            else
                                $data[$k]['cname2'] .= $cdata2[$cid];
                        }
                    }
                    $data[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('name');
                }else{
                    $data[$k]['cname2'] = '';
                    $data[$k]['bname'] = '平台自营';
                }
                $data[$k]['ggdata'] = implode('<br>',$ggdata);
                $sales_num = Db::name('shop_order_goods')->where('aid',aid)->where('proid',$v['id'])->where('status','in','1,2,3')->sum('num');
                $refund_num = Db::name('shop_refund_order_goods')
                    ->alias('rg')
                    ->join('shop_refund_order ro','rg.refund_orderid=ro.id')
                    ->join('shop_order o','ro.orderid=o.id')
                    ->where('o.status','in','1,2,3')
                    ->where('rg.aid',aid)->where('rg.proid',$v['id'])->where('ro.refund_status',2)->sum('rg.refund_num');
                $realsalenum = $sales_num-$refund_num;
                $data[$k]['realsalenum'] = $realsalenum>0?$realsalenum:0;
                if($v['status']==2){ //设置上架时间
                    if(strtotime($v['start_time']) <= time() && strtotime($v['end_time']) >= time()){
                        $data[$k]['status'] = 1;
                    }else{
                        $data[$k]['status'] = 0;
                    }
                }
                if($v['status']==3){ //设置上架周期
                    $start_time = strtotime(date('Y-m-d '.$v['start_hours']));
                    $end_time = strtotime(date('Y-m-d '.$v['end_hours']));
                    if(($start_time < $end_time && $start_time <= time() && $end_time >= time()) || ($start_time >= $end_time && ($start_time <= time() || $end_time >= time()))){
                        $data[$k]['status'] = 1;
                    }else{
                        $data[$k]['status'] = 0;
                    }
                }
                if($v['bid'] == -1) $data[$k]['sort'] = $v['sort'] - 1000000;
                if(getcustom('price_dollar')){
                    $sysset = getShopSet(aid,'aid,usdrate');
                    $data[$k]['usdprice'] = $sysset['usdrate']>0 ? round($v['sell_price']/$sysset['usdrate'],2) : '';
                }
                if(getcustom('shop_product_certificate')){
                    //组合buy的参数，给chooseurl选择使用
                    $guigeid = Db::name('shop_guige')->where('aid',aid)->where('proid',$v['id'])->order('id asc')->value('id');
                    $data[$k]['prodata'] = $v['id'].','.$guigeid.',1';
                }
                if(getcustom('product_supplier_admin')){
                    $supplier_name = '';
                    if($v['supplier_id']){
                        $supplier_name = Db::name('product_supplier')->where('id',$v['supplier_id'])->where('aid',aid)->value('name');
                    }
                    $data[$k]['supplier_name'] = $supplier_name;
                }

                $data[$k]['join_activity'] = $this->matchProductActivity($v,input('param.showtype')); //匹配商品参与营销活动

                //老数据存在产品被删除了，但是审核数据还存在的问题。这种情况前台只给展示一个删除按钮
                $show_del = 0;
                $product = Db::name('shop_product')->where('aid',aid)->where('id',$v['id'])->value('id');
                if(!$product){
                    $show_del = 1;
                }
                $data[$k]['show_del'] = $show_del;
            }
            $page_total = ceil($count/$limit);
            $page = [
                'current' => (int)$page,
                'limit' => (int)$limit,
                'pages' => $page_total,
                'total' => $count,
            ];
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'page'=>$page]);
        }
        //分类
        $clist = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',0)->order('sort desc,id')->select()->toArray();
        foreach($clist as $k=>$v){
            $child = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
            foreach($child as $k2=>$v2){
                $child2 = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
                $child[$k2]['child'] = $child2;
            }
            $clist[$k]['child'] = $child;
        }
        if(bid > 0){
            //商家的商品分类
            $clist2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray();
            foreach($clist2 as $k=>$v){
                $clist2[$k]['child'] = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
            }
            View::assign('clist2',$clist2);
        }
        //分组
        $glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();
        View::assign('clist',$clist);
        View::assign('glist',$glist);

        $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
        $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();

        View::assign('levellist',$levellist);
        $brand_list[] = ['brand_id'=>2100000000,'brand_wording'=>'无品牌'];
        View::assign('brand_list',$brand_list);
        View::assign('admin',$this->admin);
        View::assign('bid',bid);

        $bwhere = [];
        $bwhere[] = ['aid','=',aid];
        if(getcustom('admin_user_business_range')){
            if(bid == 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user,2);
                if($limitbids) $bwhere[] = ['id','in',$limitbids];
            }
        }
        $business_list = Db::name('business')->where($bwhere)->field('id,name')->select()->toArray();
        View::assign('business_list',$business_list);

        $score_weishu_status = getcustom('score_weishu');
        if(getcustom('shop_product_batch_set')){
            $plxg_jf = '，若结果为小数会向上取整';
            //积分小数点
            $score_weishu = 0;
            if($score_weishu_status){
                $score_weishu = $this->adminSet['score_weishu']??0;
                if($score_weishu> 0){
                    $plxg_jf = '，计算结果会向上取整保留'.$score_weishu.'位小数';
                }
            }
            View::assign('plxg_jf',$plxg_jf);
        }

        View::assign('bid',bid);
        return View::fetch();
    }

    //商户撤销审核
    public function cancelAudit(){
        $id = input('id/d');
        Db::startTrans();
        $res = \app\model\ShopProduct::cancelAudit(aid,bid,$id);
        if($res['status']){
            Db::commit();
        }else{
            Db::rollback();
        }
        return json($res);
    }
    //删除待审核数据，仅用于老数据存在产品被删除了，但是审核数据还存在的问题。
    public function delAudit(){
        $id = input('id/d');
        Db::startTrans();
        $where = [];
        $where[] = ['aid','=',aid];
        if(bid>0){
            $where[] = ['bid','=',bid];
        }
        $product = Db::name('shop_product')->where($where)->where('id',$id)->value('id');
        if($product){
            Db::rollback();
            return json(['status'=>0,'msg'=>'该审核数据原产品存在，请使用审核操作']);
        }
        Db::name('shop_product_audit')->where($where)->where('id',$id)->delete();
        Db::name('shop_guige_audit')->where($where)->where('proid',$id)->delete();

        Db::commit();
        return json(['status'=>1,'msg'=>'删除成功']);
    }
}
