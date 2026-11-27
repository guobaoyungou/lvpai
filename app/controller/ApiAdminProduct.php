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

//管理员中心 - 产品管理
namespace app\controller;
use think\facade\Db;
class ApiAdminProduct extends ApiAdmin
{	
	public function index(){
        $where[] = ['aid', '=', aid];
        $where[] = ['bid', '=', bid];
		$st = input('param.st');
		if(!input('?param.st') || input('param.st') === ''){
			$st = 'all';
		}
        if(input('param.keyword')) $where[] = ['name', 'like', '%'.input('param.keyword').'%'];
        if(input('param.cids')){
            $cids = input('post.cids');
            //子分类
            if(bid >0){
                $cate_table = 'shop_category2';
            }else{
                $cate_table = 'shop_category';
            }
            $clist = Db::name($cate_table)->where('aid',aid)->where('pid','in',$cids)->column('id');
            if($clist){
                $clist2 = Db::name($cate_table)->where('aid', aid)->where('pid', 'in', $clist)->column('id');
                $cCate = array_merge($clist, $clist2, $cids);
            }else{
                $cCate = $cids;
            }
            if($cCate){
                $whereCid = [];
                foreach($cCate as $k => $c2){
                    if(bid >0){
                        $whereCid[] = "find_in_set({$c2},cid2)";
                    } else{
                        $whereCid[] = "find_in_set({$c2},cid)";
                    }
                }
                $where[] = Db::raw(implode(' or ',$whereCid));
            }
        } 
   
        $countall = Db::name('shop_product')->where($where)->count();
        $count0 = Db::name('shop_product')->where(array_merge($where,[['status', '=', 0]]))->count();
        $count1 = Db::name('shop_product')->where(array_merge($where,[['status', '=', 1]]))->count();
        $product_table = 'shop_product';
        if($st == 'all'){

        }elseif($st == '0'){
            $where[] = ['status', '=', 0];
        }elseif($st == '1'){
            $where[] = ['status', '=', 1];
        }elseif($st == '-1'){
            //商品审核数据
            $product_table = 'shop_product_audit';
        }
		$pernum = 20;
		$pagenum = input('post.pagenum');
		if(!$pagenum) $pagenum = 1;
		$datalist = Db::name($product_table)->where($where)->page($pagenum,$pernum)->order('sort desc,id desc')->select()->toArray();
		if(!$datalist) $datalist = array();
		foreach($datalist as $k=>$d){
			$isstock_warning=0;
			if(getcustom('product_stock_warning')){
				$gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$d['id'])->select()->toArray();
				foreach($gglist as $gg){
					if($gg['stock']<$gg['stock_warning']){
						$isstock_warning=1;
						break;
					}
				}
			}
            $datalist[$k]['plate_id'] = $d['plate_id']??0;
			$datalist[$k]['isstock_warning']=$isstock_warning;
		}
		if($this->user['mendian_usercenter']){
		    //门店中心独立产品上下架状态以及库存
            $datalist = \app\custom\MendianUsercenter::getProductList(aid,$this->user['mdid'],$datalist);
            $count_arr = \app\custom\MendianUsercenter::getProductCount(aid,$this->user['mdid'],$where);
            $countall = $count_arr['countall'];
            $count0 = $count_arr['count0'];
            $count1 = $count_arr['count1'];
        }
		// if(request()->isAjax()){
		// 	return $this->json(['status'=>1,'datalist'=>$datalist]);
		// }
		$rdata = [];
		$rdata['countall'] = $countall;
		$rdata['count0'] = $count0;
		$rdata['count1'] = $count1;
		$rdata['datalist'] = $datalist;
		$rdata['st'] = $st;
        $add_product = 1;//允许添加商品
        $status_product = 1;//允许上下架商品
        $stock_product = 1;//允许修改商品库存
        if(getcustom('product_sync_business')){
            //商家信息
            if(bid>0){
                $bunsiness = Db::name('business')->where('aid',aid)->where('id',bid)->find();
                $add_product = $bunsiness['add_product'];//允许添加商品
                $status_product = $bunsiness['status_plate_product'];//允许上下架商品
                $stock_product = $bunsiness['stock_plate_product'];//允许修改商品库存
            }
        }
        $manage_set = [
            'add_product' => $add_product,
            'status_product' => $status_product,
            'stock_product' => $stock_product
        ];
        $rdata['manage_set'] = $manage_set;
        //是否是门店中心
        $rdata['mendian_usercenter'] = $this->user['mendian_usercenter']??0;
        $rdata['bid'] = bid;
		return $this->json($rdata);
	}
	//商品编辑
	public function edit(){
		if(input('param.id')){
			$info = Db::name('shop_product')->where('aid',aid)->where('bid',bid)->where('id',input('param.id/d'))->find();
			if($info['lvprice'] == 1) return json(['status'=>-4,'msg'=>'该商品已开启会员价,暂不支持手机端修改','url'=>'index']);
			if(getcustom('supply_zhenxin') || getcustom('supply_yongsheng')){
				if($info['sproid']>0 && ($info['source'] == 'supply_zhenxin' || $info['source'] == 'supply_yongsheng')){
					return json(['status'=>0,'msg'=>'供应链商品暂不支持手机端修改，请在电脑端操作']);
				}
			}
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
                if($product_audit) $info = $product_audit; //覆盖数据
            }
		}else{
			$info = ['id'=>'','gettj'=>'-1','showtj'=>'-1','status'=>1];
		}
		//多规格
		$newgglist = array();
		if($info){
            if(isset($bid_product_check) && $bid_product_check){
                $gglist = Db::name('shop_guige_audit')->where('aid',aid)->where('proid',$info['id'])->select()->toArray();
            }else{
			    $gglist = Db::name('shop_guige')->where('aid',aid)->where('proid',$info['id'])->select()->toArray();
            }
            if($this->user['mendian_usercenter']){
			    //门店中心独立产品库存
                $gglist = \app\custom\MendianUsercenter::getProductSpec(aid,$this->user['mdid'],$info['id'],$gglist);
            }
			foreach($gglist as $k=>$v){
				$v['lvprice_data'] = json_decode($v['lvprice_data']);
				$isstock_warning=0;
				if(getcustom('product_stock_warning')){
					if($v['stock']<$v['stock_warning']){
						$isstock_warning=1;
					}
				}
				$v['isstock_warning'] = $isstock_warning;
				if($v['ks']!==null){
					$newgglist[$v['ks']] = $v;
				}else{
					Db::name('shop_guige')->where('aid',aid)->where('id',$v['id'])->update(['ks'=>$k]);
					$newgglist[$k] = $v;
				}
			}
			if(!$info['guigedata']) $info['guigedata'] = '[{"k":0,"title":"规格","items":[{"k":0,"title":"默认规格"}]}]';
		}else{
			$info = ['id'=>'','freighttype'=>1,'sales'=>0,'sort'=>0,'perlimit'=>0,'status'=>1,'guigedata'=>'[{"k":0,"title":"规格","items":[{"k":0,"title":"默认规格"}]}]'];
		}
		$guigedata = json_decode($info['guigedata'],true);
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
		$cateArr = Db::name('shop_category')->Field('id,name')->where('aid',aid)->column('name','id');
		
		if(bid > 0){
			//商家的分类
            $clist2_count =  Db::name('shop_category2')->where('aid',aid)->where('bid',bid)->count();
            if($clist2_count <= 0){
                //没有数据的添加默认数据
                \app\common\Business::addDefaultData(aid, bid);
            }
			$clist2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
			foreach($clist2 as $k=>$v){
				$child = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
				foreach($child as $k2=>$v2){
					$child2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
					$child[$k2]['child'] = $child2;
				}
				$clist2[$k]['child'] = $child;
			}
			$cateArr2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->column('name','id');
		}else{
			$clist2 = [];
			$cateArr2 = [];
		}

		//分组
		$glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();
		$groupArr = Db::name('shop_group')->Field('id,name')->where('aid',aid)->column('name','id');
		$freightList = Db::name('freight')->where('aid',aid)->where('bid',bid)->where('status',1)->order('sort desc,id')->select()->toArray();
		$freightdata = array();
		if($info && $info['freightdata']){
			$freightdata = Db::name('freight')->where('aid',aid)->where('bid',bid)->where('id','in',$info['freightdata'])->order('sort desc,id')->select()->toArray();
		}
		$info['gettj'] = explode(',',$info['gettj']);
        $info['showtj'] = explode(',',$info['showtj']);
        $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
        $aglevellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
		$levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();

		$pagecontent = json_decode(\app\common\System::initpagecontent($info['detail'],aid),true);
		if(!$pagecontent) $pagecontent = [];

		$product_showset = 1;
		$commission_canset = 1;
		$parambid = bid;
		if(bid != 0){
			$bset = getBusinessSysset(aid);
			$product_showset = $bset['product_showset'];
			$commission_canset = $bset['commission_canset'];
			if(getcustom('business_useplatmendian') && $bset['business_useplatshopparam'] == 1){
				$parambid = 0;
			}
		}
		//商品参数
        $whereParam = [];
        $whereParam[] = ['aid','=',aid];
        $whereParam[] = ['status','=',1];
        if($info['cid']){
            $whereCid = [];
            foreach(explode(',',$info['cid']) as $k => $c2){
                if($c2 == '') continue;
                $whereCid[] = "find_in_set({$c2},cid)";
            }
            if($whereCid){
				if(getcustom('business_showplatparam') && $parambid > 0){
					$whereParam[] = Db::raw("(bid=0 and (".implode(' or ',$whereCid).")) or (bid=".$parambid." and (".implode(' or ',$whereCid). " or cid =''))");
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

		//$paramList = Db::name('shop_param')->where('aid',aid)->where('bid',$parambid)->where('status',1)->order('id,sort desc')->select()->toArray();
		foreach($paramList as $k=>$v){
			$paramList[$k]['params'] = json_decode($v['params'],true);
		}
		$paramdata = $info['paramdata'] && $info['paramdata']!='null' ? json_decode($info['paramdata'],true) : [];

		$business_selfscore = 0;
		if(getcustom('business_selfscore') && bid > 0){
			$bset = getBusinessSysset(aid);
			$business_selfscore = $bset['business_selfscore'];
		}
		if(getcustom('product_presell')){
			$presellAuth = false;
			if($this->user['auth_type']==0){
				$auth_data = json_decode($this->user['auth_data'],true);
				$auth_path = [];
				foreach($auth_data as $v){
					$auth_path = array_merge($auth_path,explode(',',$v));
				}
				$auth_data = $auth_path;
			}else{
				$auth_data = 'all';
			}
            if($auth_data == 'all' || in_array('ProductPresellAuth',$auth_data)){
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
        	$info['presellAuth'] = $presellAuth;
        	if($presellAuth && !$info['id']){
        		$info['presell'] = $info['presell_swell']  = $info['presell_swell_num'] = 0;
        	}
        }
		$rdata = [];
		$rdata['aglevellist'] = $aglevellist;
		$rdata['levellist'] = $levellist;
		$rdata['info'] = $info;
		$rdata['pagecontent'] = $pagecontent;
		$rdata['newgglist'] = $newgglist;
		$rdata['freightList'] = $freightList;
		$rdata['freightdata'] = $freightdata;
		$rdata['clist'] = $clist;
		$rdata['clist2'] = $clist2;
		$rdata['glist'] = $glist;
		$rdata['guigedata'] = $guigedata;
		$rdata['pic'] = $info['pic'] ? [$info['pic']] : [];
		$rdata['pics'] = $info['pics'] ? explode(',',$info['pics']) : [];
		$rdata['cids'] = $info['cid'] ? explode(',',$info['cid']) : [];
		$rdata['cids2'] = $info['cid2'] ? explode(',',$info['cid2']) : [];
		$rdata['gids'] = $info['gid'] ? explode(',',$info['gid']) : [];
		$rdata['cateArr'] = $cateArr;
		$rdata['cateArr2'] = $cateArr2;
		$rdata['groupArr'] = $groupArr;
		$rdata['product_showset'] = $product_showset;
		$rdata['commission_canset'] = $commission_canset;
		$rdata['bid'] = bid;
		$rdata['paramList'] = $paramList;
		$rdata['paramdata'] = $paramdata;
		$rdata['business_selfscore'] = $business_selfscore;
        //是否是门店中心
        $rdata['mendian_usercenter'] = $this->user['mendian_usercenter']??0;
		return $this->json($rdata);
	}
    public function getParam(){
        $cid = input('post.cid');
        //商品参数
		$parambid = bid;
		if(getcustom('business_useplatmendian') && $parambid > 0){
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
                $whereCid[] = "find_in_set({$c2},cid)";
            }
			if(getcustom('business_showplatparam') && $parambid > 0){
				$whereParam[] = Db::raw("(bid=0 and (".implode(' or ',$whereCid).")) or (bid=".$parambid." and (".implode(' or ',$whereCid). " or cid =''))");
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
		foreach($paramList as $k=>$v){
			$paramList[$k]['params'] = json_decode($v['params'],true);
		}

        return json(['status'=>1,'msg'=>'操作成功','paramList'=>$paramList]);
    }
	//保存商品
	public function save(){
		if(input('post.id')) $product = Db::name('shop_product')->where('aid',aid)->where('bid',bid)->where('id',input('post.id/d'))->find();
		if(!empty($product) && bid > 0 && $product['ischecked'] == 0){
			//商户编辑待审核的商品时不让编辑，如需修改请先在商品审核列表撤销审核
			return $this->json(['status'=>0,'msg'=>'该商品待审核中，暂不能修改，请先在【商品审核】列表撤销审核后再修改']);
		}
		$info = input('post.info/a');
		$data = array();
		$data['name'] = $info['name'];
		$data['pic'] = $info['pic'];
		$data['pics'] = $info['pics'];
		if(isset($info['procode'])) $data['procode'] = $info['procode'];
        if(isset($info['sellpoint'])) $data['sellpoint'] = $info['sellpoint'];
        if(isset($info['cid'])) $data['cid'] = $info['cid'];
        if(isset($info['freighttype'])) $data['freighttype'] = $info['freighttype'];
        if(isset($info['freightdata'])) $data['freightdata'] = $info['freightdata'];
        if(isset($info['freightcontent'])) $data['freightcontent'] = $info['freightcontent'];
		//$data['commissionset'] = $info['commissionset'];
		//$data['commissiondata1'] = jsonEncode(input('post.commissiondata1/a'));
		//$data['commissiondata2'] = jsonEncode(input('post.commissiondata2/a'));
		//$data['commissiondata3'] = jsonEncode(input('post.commissiondata3/a'));
		
		//$data['video'] = $info['video'];
		//$data['video_duration'] = $info['video_duration'];
        if(isset($info['perlimit'])) $data['perlimit'] = $info['perlimit'];
        if(isset($info['limit_start'])) $data['limit_start'] = $info['limit_start'];
		//$data['scoredkmaxset'] = $info['scoredkmaxset'];
		//$data['scoredkmaxval'] = $info['scoredkmaxval'];
        if(isset($info['gettj'])) $data['gettj'] = implode(',',$info['gettj']);
        if(isset($info['showtj'])) $data['showtj'] = implode(',',$info['showtj']);

		if(bid != 0){
			$bset = getBusinessSysset(aid);
			//if($bset['commission_canset']==0){
			//	$data['commissionset'] = '-1';
			//}
			if($bset['product_showset']==0){
				$data['showtj'] = '-1';
				$data['gettj'] = '-1';
				$data['lvprice'] = 0;
			}
			$data['cid2'] = $info['cid2'];
		}
		
		if($info['oldsales'] != $info['sales']){
			$data['sales'] = $info['sales'];
		}
		$data['sort'] = $info['sort'];
		$data['status'] = $info['status'];
		$data['price_type'] = $info['price_type']?:0;
		if($info['status'] == 2){
            if(isset($info['start_time'])) $data['start_time'] = $info['start_time'];
            if(isset($info['end_time'])) $data['end_time'] = $info['end_time'];
		}
		if($info['status'] == 3){
            if(isset($info['start_hours'])) $data['start_hours'] = $info['start_hours'];
            if(isset($info['end_hours'])) $data['end_hours'] = $info['end_hours'];
		}
        if(input('?post.pagecontent')) $data['detail'] = json_encode(input('post.pagecontent'));
        $pagecontent = input('post.pagecontent');
        if(!empty($pagecontent)){
            $data['detail'] = json_encode(input('post.pagecontent'));
        }else{
            $data['detail'] = jsonEncode([[
                'id'=>'M0000000000000',
                'temp'=>'richtext',
                'params'=>['bgcolor'=>'#FFFFFF','margin_x'=>0,'margin_y'=>0,'padding_x'=>0,'padding_y'=>0,'quanxian'=>['all'=>true],'platform'=>['all'=>true]],
                'data'=>'',
                'other'=>'',
                'content'=>''
            ]]);
        }
		if($info['gid']){
			$data['gid'] = implode(',',$info['gid']);
		}else{
			$data['gid'] = '';
		}
		if(!$product){
			$data['createtime'] = time();
			//$data['gettj'] = '-1';
		}
        if(isset($info['lvprice'])) $data['lvprice'] = $info['lvprice'];

        if(isset($info['gettjtip'])) $data['gettjtip'] = $info['gettjtip'];
        if(isset($info['gettjurl'])) $data['gettjurl'] = $info['gettjurl'];

		$gglist = input('post.gglist');
		if($info['lvprice']==1){
            $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
            $default_cid = $default_cid ? $default_cid : 0;
            $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
			$defaultlvid = $levellist[0]['id'];
			$sellprice_field = 'sell_price_'.$defaultlvid;
		}else{
			$sellprice_field = 'sell_price';
		}
		$sell_price = 0;$market_price = 0;$cost_price = 0;$weight = 0;$givescore=0;$lvprice_data = [];$i=0;
		foreach($gglist as $ks=>$v){
			if($i==0 || $v[$sellprice_field] < $sell_price){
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
			$i++;
		}
		if($info['lvprice']==1){
			$data['lvprice_data'] = json_encode($lvprice_data);
		}
		
		$data['market_price'] = $market_price;
		$data['cost_price'] = $cost_price;
		$data['sell_price'] = $sell_price;

		$business_selfscore = 0;
		if(getcustom('business_selfscore') && bid > 0){
			$bset = getBusinessSysset(aid);
			$business_selfscore = $bset['business_selfscore'];
		}

		if(bid == 0 || $business_selfscore==1){
			$data['givescore'] = $givescore;
		}
		$data['weight'] = intval($weight);
		$data['stock'] = 0;
		foreach($gglist as $v){
			$data['stock'] += $v['stock'];
		}

        //商品库存为0时自动下架
        if(getcustom('product_delisted_soldout')) {
            $shop_set = getShopSet(aid);
            if($data['stock'] <= 0 && $shop_set['product_delisted_soldout'] == 1){
                $data['status'] = 0;
            }
        }
		//多规格 规格项
		$data['guigedata'] = json_encode(input('post.guigedata'));

		$data['paramdata'] = jsonEncode(input('post.paramdata/a'));
		
		if(bid !=0 ){
			$bset = getBusinessSysset(aid);
			if($bset['product_check'] == 1){
				$data['ischecked'] = 0;
			}
		}

		if(getcustom('product_presell')){
			$presellAuth = false;
            if($this->user['auth_type']==0){
				$auth_data = json_decode($this->user['auth_data'],true);
				$auth_path = [];
				foreach($auth_data as $v){
					$auth_path = array_merge($auth_path,explode(',',$v));
				}
				$auth_data = $auth_path;
			}else{
				$auth_data = 'all';
			}
            if($auth_data == 'all' || in_array('ProductPresellAuth',$auth_data)){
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
	        			return $this->json(['status'=>0,'msg'=>'定金金额必须小于所有规格价格']);
	        		}
	        		if($data['presell_swell']){
	        			$data['presell_swell_num'] = $info['presell_swell_num'];
	        			$sweell_money = $data['presell_earnest_money'] + $data['presell_earnest_money'] * $info['presell_swell_num'];
	        			if($sweell_money>0 && $sweell_money>=$data['sell_price']){
		        			return $this->json(['status'=>0,'msg'=>'开启膨胀后，定金金额+膨胀抵扣金额必须小于所有规格价格']);
		        		}
	        		}
	        		$data['presell_start_time'] = strtotime($info['presell_start_time']);
	        		$data['presell_end_time'] = strtotime($info['presell_end_time']);
	        		$data['presell_payday'] = strtotime($info['presell_payday']);
	        		$data['presell_payday2'] = strtotime($info['presell_payday2']);
	        		//判断交付时间是否超出活动结束时间
	        		// $paybalancetime = strtotime(' +'.$data['presell_payday'].' day ',$data['presell_start_time']);
	        		if($data['presell_payday']<$data['presell_start_time'] || $data['presell_payday2']<$data['presell_start_time']){
	        			return $this->json(['status'=>0,'msg'=>'尾款支付开始时间必须大于等于定金开始时间']);
	        		}
	        		if($data['presell_payday2']<=$data['presell_end_time'] || $data['presell_payday2']<=$data['presell_end_time']){
	        			return $this->json(['status'=>0,'msg'=>'尾款支付结束时间必须大于定金结束时间']);
	        		}
        		}
        	}else{
        		$data['presell'] = 0;
        	}
        }
        $bid_product_check = (bid > 0 && $bset && $bset['product_check'] == 1); //多商户开启商品审核功能 添加商品不需要审核
		if($product){
            //如果开启了审核，判断本次修改是否需要审核
            if($bid_product_check){
                $oldguige = Db::name('shop_guige')->where('aid',aid)->where('proid',$product['id'])->select()->toArray();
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
                Db::name('shop_product')->where('aid', aid)->where('id', $product['id'])->update($data);
            }
			$proid = $product['id'];
			\app\common\System::plog('手机端后台-商城商品编辑'.$proid);
		}else{
			$data['aid'] = aid;
			$data['bid'] = bid;
            if($bid_product_check){
                $data['ischecked'] = 0;//多商户首次添加需要审核
            }
			$proid = Db::name('shop_product')->insertGetId($data);
            if($bid_product_check) {
                $auditData = Db::name('shop_product')->where('aid', aid)->where('id', $proid)->find();
                $auditData['ischecked'] = 0; //待审核
                Db::name('shop_product_audit')->insert($auditData);

                //插入完待审核数据后再把原产品更改为下架状态，审核通过时再更新原产品的上架类型（主要涉及到上架周期类的设置）
                Db::name('shop_product')->where('aid', aid)->where('id', $proid)->update(['status' => 0]);
            }
			\app\common\System::plog('手机端后台-商城商品添加'.$proid);
		}
		//dump(input('post.option/a'));die;
        if(getcustom('shop_product_log')){
            //整理规格信息，方便记录修改日志
            $old_guiges = [];
            $new_guiges = [];
        }
		//多规格
		$newggids = array();
        if($bid_product_check && $gglist){
            //删除规格审核记录
            Db::name('shop_guige_audit')->where('proid', $proid)->delete();
        }
		foreach($gglist as $ks=>$v){
			$ggdata = array();
			$ggdata['proid'] = $proid;
			$ggdata['ks'] = $v['ks'];
			$ggdata['name'] = $v['name'];
			$ggdata['pic'] = $v['pic'] ? $v['pic'] : '';
			$ggdata['market_price'] = $v['market_price']>0 ? $v['market_price']:0;
			$ggdata['cost_price'] = $v['cost_price']>0 ? $v['cost_price']:0;
			$ggdata['sell_price'] = $v['sell_price']>0 ? $v['sell_price']:0;
			$ggdata['weight'] = $v['weight']>0 ? intval($v['weight']):0;
			$ggdata['procode'] = $v['procode'];
			if(bid == 0 || $business_selfscore==1){
				$ggdata['givescore'] = $v['givescore'];
			}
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

			$guige = Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('ks',$v['ks'])->find();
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
                    Db::name('shop_guige')->where('aid',aid)->where('id',$guige['id'])->update($ggdata);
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
			$newggids[] = $ggid;
		}
        if(!$bid_product_check){
            Db::name('shop_guige')->where('aid',aid)->where('proid',$proid)->where('id','not in',$newggids)->delete();
        }
		\app\common\Wxvideo::updateproduct($proid);

        if(getcustom('shop_product_log')){
            //记录产品修改记录
            \app\model\ShopProduct::recordProductLog(aid,bid,$data,$old_guiges,$new_guiges,$this->uid);
        }
		return $this->json(['status'=>1,'msg'=>'操作成功']);
	}
	//上下架
	public function setst(){
		$st = input('post.st/d');
		$id = input('post.id/d');
		if($this->user['mendian_usercenter']){
		    //门店中心独立的产品上下架
            \app\custom\MendianUsercenter::editProductStatus(aid,$this->user['mdid'],$id,$st);
            return $this->json(['status'=>1,'msg'=>'操作成功']);
        }
        $product = Db::name('shop_product')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
        if($st==1 && $product['ischecked']==0){
            return $this->json(['status'=>0,'msg'=>'未审核通过商品禁止上架']);
        }
		Db::name('shop_product')->where(['aid'=>aid,'bid'=>bid,'id'=>$id])->update(['status'=>$st]);
		
		if($st == 0){
			\app\common\Wxvideo::delisting($id);
		}else{
			\app\common\Wxvideo::listing($id);
		}
        \app\common\System::plog('手机端后台-商城商品改状态'.$id);
		return $this->json(['status'=>1,'msg'=>'操作成功']);
	}
	//商品删除
	public function del(){
		$id = input('post.id/d');
        if(getcustom('shop_product_log')){
            $product = Db::name('shop_product')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
            $old_guiges = Db::name('shop_guige')->where('aid',aid)->where('proid',$product['id'])->column('*','ks');
        }
		$rs = Db::name('shop_product')->where(['aid'=>aid,'bid'=>bid,'id'=>$id])->delete();
		if($rs){
			Db::name('shop_guige')->where(['aid'=>aid,'proid'=>$id])->delete();
			\app\common\Wxvideo::deleteproduct($id);
            if(getcustom('shop_product_log')){
                //记录产品修改记录
                \app\model\ShopProduct::recordProductLog(aid,bid,$product,$old_guiges,[],$this->uid);
            }
            if(getcustom('extend_exchange_card_product_pickuptime')){
				//删除提货时间
				Db::name('shop_product_pickuptime')->where('proid',$product['id'])->where('aid',aid)->delete();
			}
            \app\common\System::plog('手机端后台-商城商品删除'.$id);
		}
		return $this->json(['status'=>1,'msg'=>'操作成功']);
	}

    //保存商品库存
    public function savestock(){
	    if(getcustom('product_sync_business')){
            if(input('post.id')) $product = Db::name('shop_product')->where('aid',aid)->where('bid',bid)->where('id',input('post.id/d'))->find();
            $gglist = input('post.gglist');

            if($product['lvprice']==1){
                $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
                $default_cid = $default_cid ? $default_cid : 0;
                $levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();
                $defaultlvid = $levellist[0]['id'];
                $sellprice_field = 'sell_price_'.$defaultlvid;
            }else{
                $sellprice_field = 'sell_price';
            }
            $sell_price = 0;$market_price = 0;$cost_price = 0;$lvprice_data = [];
            foreach($gglist as $ks=>$v){
                if($sell_price==0 || $v[$sellprice_field] < $sell_price){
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
            }
            $data = [];
            if($product['lvprice']==1){
                $data['lvprice_data'] = json_encode($lvprice_data);
            }
            $data['market_price'] = $market_price;
            $data['cost_price'] = $cost_price;
            $data['sell_price'] = $sell_price;
            $data['stock'] = 0;
            foreach($gglist as $v){
                $data['stock'] += $v['stock'];
            }


            if($product){
                Db::name('shop_product')->where('aid',aid)->where('id',$product['id'])->update($data);
                $proid = $product['id'];
                \app\common\System::plog('手机端后台-商城商品编辑库存'.$proid);
            }else{
                $data['aid'] = aid;
                $data['bid'] = bid;
                $proid = Db::name('shop_product')->insertGetId($data);
                \app\common\System::plog('手机端后台-商城商品编辑库存添加'.$proid);
            }

            foreach($gglist as $ks=>$v){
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
                Db::name('shop_guige')->where('id',$v['id'])->update($ggdata);
            }

            \app\common\Wxvideo::updateproduct($proid);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
	    if(getcustom('mendian_usercenter')){
            $gglist = input('post.gglist');
            //门店中心独立的产品上下架
            \app\custom\MendianUsercenter::editProductStock(aid,$this->user['mdid'],input('post.id'),$gglist);
            return $this->json(['status'=>1,'msg'=>'操作成功']);
        }

    }

    /**
     * 滤芯售后录入
     * 开发文档 功能2：https://doc.weixin.qq.com/sheet/e3_AV4AYwbFACwhK9lmw4HTpWYpjlp8K?scode=AHMAHgcfAA0s91tNOVAeYAOQYKALU&tab=lom7cg
     * @author: liud
     * @time: 2025/1/8 上午10:14
     */
    public function savelvxin(){
        if(getcustom('product_lvxin_replace_remind')){
            $post = input('post.formdata');

            $shopsyss = getShopSet(aid);
            if($shopsyss['product_lvxin_replace_remind'] != 1){
                return $this->json(['status'=>0,'msg'=>'功能已关闭']);
            }

            if(!$post['mid']){
                return json(['status'=>0,'msg'=>'请输入用户ID']);
            }
            if(!Db::name('member')->where('aid',aid)->where('id',$post['mid'])->find()){
                return json(['status'=>0,'msg'=>'用户ID不存在']);
            }
            if(!$post['day']){
                return json(['status'=>0,'msg'=>'请输入剩余天数']);
            }
            if($post['day'] < 0){
                return json(['status'=>0,'msg'=>'剩余天数不能小于0']);
            }
            if(!$post['proid']){
                return json(['status'=>0,'msg'=>'请选择适用滤芯']);
            }

            $info['day'] = $post['day'] ? intval($post['day']) : 0;
            $info['proid'] = $post['proid'] ?? 0;
            $info['mid'] = $post['mid'] ?? 0;
            $info['expiretime'] = time() + 86400 * $info['day'];
            $info['createtime'] = $info['updatetime'] = time();

            $info['aid'] = aid;
            $id = Db::name('product_lvxin_replace')->insertGetId($info);

            if(!$id){
                return json(['status'=>0,'msg'=>'录入失败']);
            }
            \app\common\System::plog('手机端后台-滤芯售后录入'.$post['proid']);
            return json(['status'=>1,'msg'=>'录入成功']);
        }
    }

    //复制商品
    public function procopy(){
        $where = [];
        if(bid > 0){
            $where[] = ['bid','=',bid];
        }
        $product = Db::name('shop_product')->where('aid',aid)->where($where)->where('id',input('post.id/d'))->find();
        if(!$product) return $this->json(['status'=>0,'msg'=>'商品不存在,请重新选择']);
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
        \app\common\System::plog('手机端后台-商城商品复制'.$newproid);
        return $this->json(['status'=>1,'msg'=>'复制成功','proid'=>$newproid]);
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
        $exit = Db::name('shop_product_audit')->where('id',$oldProduct['id'])->where('ischecked','in',[2,3])->find();
        if($exit){
            \think\facade\Log::info("商品审核中: id={$oldProduct['id']}");
            return true;
        }
        return false;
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
}