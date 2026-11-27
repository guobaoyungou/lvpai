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
use think\facade\Db;
class ApiMendian extends ApiCommon{
    public function mendianlist(){
        $bid = input('param.bid/d',0);
        $proid = input('param.proid','');//多个用逗号分隔，售卖某商品的店
        $longitude = input('param.longitude/f','');
        $latitude = input('param.latitude/f','');
        $type = input('param.type','');//查询商品类型，默认查询商城商品
        $pernum = 100;
        $pagenum = input('param.pagenum');
        if(!$pagenum) $pagenum = 1;
        $mdwhere = [];
        $mdwhere[] = ['aid','=',aid];
        $mdwhere[] = ['status','=',1];
        if(getcustom('mendian_list')){
            $keyword = input('param.keyword');
            if($keyword){
                $mdwhere[] = ['name','like','%'.$keyword.'%'];
            }
            $cid = input('param.cid');
            if($cid){
                $mdwhere[] = ['cid','=',$cid]; 
            }
        }
        $mendian_upgrade = false;  
        if(getcustom('mendian_upgrade')){
            $mendian_upgrade_status = Db::name('admin')->where('id',aid)->value('mendian_upgrade_status');
            if($mendian_upgrade_status == 1){
               $mendian_upgrade = true;  
            }
        }
		if($mendian_upgrade){
            $keyword = input('param.keyword');
            if($keyword){
                $mdwhere[] = ['xqname|name','like','%'.$keyword.'%'];
            }
			$city = input('param.city');
            if($city){
                $mdwhere[] = ['city','=',$city];
            }
        }

        if(getcustom('product_bind_mendian')){
            $needmdid = input('param.needmdid');
            if($needmdid){
                $mdwhere[] = ['id','in',$needmdid];
            }
            
        }
        $field = '*';
        //如果一个商品包含全部，则为全部门店
        if($proid){
            if($type == 'scoreshop'){
                $productlist = Db::name('scoreshop_product')->where('id','in',explode(',',$proid))->field('id,bind_mendian_ids')->select()->toArray();
            }else{
                $productlist = Db::name('shop_product')->where('id','in',explode(',',$proid))->field('id,bind_mendian_ids')->select()->toArray();
            }
            $tmpmdids = [];
            if(empty($productlist)) $productlist = [];
            foreach ($productlist as $product){
                $bindMendianIds = $product['bind_mendian_ids']?explode(',',$product['bind_mendian_ids']):[];
                if(empty($bindMendianIds) || in_array('-1',$bindMendianIds)){
					if(getcustom('business_platform_auth')){
						$bids = Db::name('business')->where('aid',aid)->where('isplatform_auth',1)->where('status',1)->column('id');		
						array_push($bids,$bid);
					}
                    break;
                }
				if(getcustom('business_platform_auth')){
					foreach($bindMendianIds as $k=>$binMendian){
						$mendian = Db::name('mendian')->where('id',$binMendian)->field('bid')->find();
						if($mendian['bid']>0){
							$business = Db::name('business')->where('id',$mendian['bid'])->find();
							if(!$business){
								unset($bindMendianIds[$k]);
							}
						}
					}
				}
				$tmpmdids = array_merge($tmpmdids,$bindMendianIds);     
            }
			if(getcustom('business_platform_auth')){
                if($bids) $mdwhere[] = ['bid','in',$bids];
            }else{
			    $mdwhere[] = ['bid','=',$bid];
			}
			if($tmpmdids){
				$mdwhere[] = ['id','in',array_unique($tmpmdids)];
			}
        }else{
			$mdwhere[] = ['bid','=',$bid];
		}

		if(getcustom('business_bind_show_page')){
			//绑定多商户显示多商户首页
			$sysset = getAdminSet(aid, 'mode,loc_business_show_type');
			if($sysset['mode'] == 1 && $sysset['loc_business_show_type'] == 2){
				if($this->member && $this->member['bind_business']){
					$mdwhere = array_filter($mdwhere, function($item) {
						return $item != ['bid','=',0];
					});
					$mdwhere[] = ['bid','=',$this->member['bind_business']];
				}
			}
		}
        if($longitude && $latitude){
            $field .= ",round(6378.138*2*asin(sqrt(pow(sin( ({$latitude}*pi()/180-latitude*pi()/180)/2),2)+cos({$latitude}*pi()/180)*cos(latitude*pi()/180)* pow(sin( ({$longitude}*pi()/180-longitude*pi()/180)/2),2)))*1000) AS distance";
            $mdorder = Db::raw("({$longitude}-longitude)*({$longitude}-longitude) + ({$latitude}-latitude)*({$latitude}-latitude) asc");
        }else{
            $field .= ",0 distance";
            $mdorder = 'sort desc,id asc';
        }
        $mendianlist = Db::name('mendian')->field($field)->where($mdwhere)->orderRaw($mdorder)->page($pagenum,$pernum)->select()->toArray();
        if(empty($mendianlist)){
            $mendianlist = [];
        }
        foreach ($mendianlist as $mdkey=>$mendian){
            if(empty($mendian['distance'])){
                $mendianlist[$mdkey]['distance'] = '';
            }elseif($mendian['distance']<1000){
                $mendianlist[$mdkey]['distance'] = round($mendian['distance'],1).'m';
            }else{
                $mendianlist[$mdkey]['distance'] = round($mendian['distance']/1000,1).'km';
            }
            $mendianlist[$mdkey]['distanceNumKm'] = $mendian['distance'] ? round($mendian['distance']/1000,1) : 0;
            $mendianlist[$mdkey]['distanceNumM'] = $mendian['distance'] ? $mendian['distance'] : 0;
            $mendianlist[$mdkey]['address'] = $mendian['address']??'';
            $mendianlist[$mdkey]['area'] = $mendian['area']??'';
            if(!$mendian['name']){
                $mendianlist[$mdkey]['name'] = '无';
            }
			// if($mendian_upgrade){
			// 	$member = Db::name('member')->field('headimg')->where('id',$mendian['mid'])->find();
			// 	$mendianlist[$mdkey]['pic'] = $member['headimg'];
			// }
        }
        return $this->json(['status'=>1,'msg'=>'','data'=>$mendianlist]);
    }
    //默认门店
    public function getNearByMendian(){
        $mendian_id = input('param.mendian_id/d',0);
        $bid = input('param.bid',0);
        $mendian_isinit = input('param.mendian_isinit');
        $latitude = input('param.latitude/f','');
        $longitude = input('param.longitude/f','');
        $bfield = 'id,name,province,city,district,address,longitude,latitude';

        $mendian_upgrade = false;  
        if(getcustom('mendian_upgrade')){
            $mendian_upgrade_status = Db::name('admin')->where('id',aid)->value('mendian_upgrade_status');
            if($mendian_upgrade_status){
               $mendian_upgrade = true;  
            }
        }
        if($mendian_upgrade){
            $bfield .=',pic,xqname';
        }
        
        if($mendian_id && !$mendian_isinit){
            //不是初始化的用户选择的门店
            $mendian = Db::name('mendian')->where('id',$mendian_id)->field($bfield)->find();
        }else if($latitude && $longitude){
            $mdorder = Db::raw("({$longitude}-longitude)*({$longitude}-longitude) + ({$latitude}-latitude)*({$latitude}-latitude) asc");
            $mendian = Db::name('mendian')->where('aid',aid)->where('status',1)->where('bid',$bid)->orderRaw($mdorder)->field($bfield)->find();
        }else{
            $mendian = Db::name('mendian')->where('aid',aid)->where('status',1)->where('bid',$bid)->order('sort desc,id asc')->field($bfield)->find();
        }
        if($mendian){
            $mendian['address'] = ($mendian['province']??'').($mendian['city']??'').($mendian['address']??'');
            $bdistance = '';
            if($mendian['latitude'] && $mendian['longitude'] && $latitude && $longitude){
                $bdistance = getdistance($longitude,$latitude,$mendian['longitude'],$mendian['latitude'],2);
            }
            $mendian['distance'] = $bdistance?$bdistance.'km':'';
			$mendian['mendian_upgrade'] = $mendian_upgrade;
            return $this->json(['status'=>1,'msg'=>'','mendian'=>$mendian??'']);
        }else{
            return $this->json(['status'=>0,'msg'=>'','msg'=>'未查询到门店']);
        }
    }
    
    public function getMendianCategory(){
        $bid = input('param.bid/d',0);
        if (getcustom('mendian_list')){
            $list = Db::name('mendian_category')->where('aid',aid)->where('bid',$bid) ->where('status',1)->order('sort desc,id desc')->select()->toArray();
            return $this->json(['status'=>1,'msg'=>'','data'=>$list]); 
        }
    }

	public function updatemendian(){
		$this->checklogin();
		$mendian_id = input('param.mendianid/d',0);
        // 如果绑定门店过就不可以再改门店了
        if (getcustom('mendian_upgrade') && getcustom('member_change_mendian')){
            $mendian_upgrade_status = Db::name('admin')->where('id',aid)->value('mendian_upgrade_status');
            $changemendian_status = Db::name('mendian_sysset')->where('aid',aid)->value('changemendian_status');
            if($mendian_upgrade_status == 1 && $changemendian_status == 0){
                $mdid = Db::name('member')->where('aid',aid)->where('id',mid)->value('mdid');
                if($mdid){
                    return $this->json(['status'=>0,'msg'=>'如需修改绑定'.t('门店').'，请联系管理员处理']);
                }
            }
        }
		Db::name('member')->where('aid',aid)->where('id',mid)->update(['mdid'=>$mendian_id]);
		return $this->json(['status'=>1,'msg'=>'']); 
	}

    /**
     * 门店核销二维码
     * @author: liud
     * @time: 2025/4/25 下午2:54
     */
    public function hxqrcode()
    {
        if(getcustom('mendian_upgrade')){
            $this->checklogin();
            $mendian_upgrade_status = Db::name('admin')->where('id',aid)->value('mendian_upgrade_status');
            if($mendian_upgrade_status != 1){
                return $this->json(['status'=>0, 'msg'=>'社区团购功能未开启']);
            }

            $field = platform.'qrcode';
            $mendian =  Db::name('mendian_memberqrcode')->where('mid',mid)->where('aid',aid)->find();

            if(!$mendian || !$mendian[$field]){
                if(platform=='wx'){
                    $mendian =  Db::name('mendian_memberqrcode')->field($field)->where('mid',mid)->where('aid',aid)->find();
                    if(!$mendian[$field]){
                        $wxthqrcode = \app\common\Wechat::getQRCode(aid,platform,'pagesA/mendiancenter/hxorderlist',['mid'=>mid]);
                        if($wxthqrcode['msg'] && $wxthqrcode['status']===0){
                            return $this->json(['status'=>0, 'msg'=>$wxthqrcode]);
                        }else{
                            $wxthqrcode = $wxthqrcode['url'];
                        }
                    }else{
                        $wxthqrcode = $mendian[$field];
                    }
                }elseif(platform=='aliapy'){
                    $rs = \app\common\Alipay::getQRCode(aid,'pagesA/mendiancenter/hxorderlist?type=shop&mid='.mid);
                    if($rs['status'] == 0){
                        $rdata['status'] = 0;
                        $rdata['msg'] = $rs['msg'] ?? '获取失败';
                    }else{
                        $wxthqrcode = $rs['url'];
                    }
                }else{//h5 mp
                    $wxthqrcode = createqrcode(m_url('pagesA/mendiancenter/hxorderlist?type=shop&mid='.mid));
                }

                if(in_array(platform,['wx','h5','mp','alipay'])){
                    if(!$mendian){
                        $mdata = [];
                        $mdata['aid'] = aid;
                        $mdata['mid'] = mid;
                        $mdata[$field] = $wxthqrcode;
                        Db::name('mendian_memberqrcode')->insert($mdata);
                    }else{
                        Db::name('mendian_memberqrcode')->where('mid',mid)->where('aid',aid)->update([$field=>$wxthqrcode]);
                    }
                }
            }else{
                $wxthqrcode = $mendian[$field];
            }

            if($this->member['mdid']){
                $mendiantel = Db::name('mendian')->where('aid',aid)->where('id',$this->member['mdid'])->value('tel');
            }

            return $this->json(['status'=>1,'data'=>['hxqrcode' => $wxthqrcode,'mendiantel' => $mendiantel??'']]);
        }
    }

    //门店入驻
    public function apply(){
        if(getcustom('mendian_apply_new')){
            $this->checklogin();
            $bid = input('param.bid',0);
            $info = Db::name('mendian')->where('aid',aid)->where('mid',mid)->where('bid',$bid)->find();
            if(request()->isPost()) {
                $formdata = input('post.info/a');
                //申请过平台门店不允许申请商户门店
                if($bid > 0 && !$formdata['id']){
                    $hasmd = Db::name('mendian')->where('aid',aid)->where('bid',0)->find();
                    if($hasmd){
                        return $this->json(['status'=>0,'msg'=>'您已申请过平台门店，不允许申请'.t('商户').'门店']);
                    }
                }
                $hasun = Db::name('admin_user')->where('id','<>',$formdata['id'])->where('un',$formdata['un'])->where('bid',$bid)->find();
                if(!$formdata['id'] && $hasun){
                    return $this->json(['status'=>0,'msg'=>'该账号已存在']);
                }
                if(!checkTel(aid,$formdata['tel'])){
                    return $this->json(['status'=>0, 'msg'=>'请输入正确的联系电话']);
                }
                if(!$formdata['name'] || !$formdata['tel'] || !$formdata['un']){
                    return $this->json(['status'=>0,'msg'=>'请将信息填写完整']);
                }
                if(!$formdata['citys']){
                    return $this->json(['status'=>0,'msg'=>'请选择所在地']);
                }
                $area = explode(',', $formdata['citys']);
                $data = [];
                $data['name'] = $formdata['name'];
                $data['pic'] = $formdata['pic'];
                $data['tel'] = $formdata['tel'];
                $data['address'] = $formdata['address'];
                $data['latitude'] = $formdata['latitude'];
                $data['longitude'] = $formdata['longitude'];
                $data['area'] = $formdata['citys'];
                $data['province'] = $area[0];
                $data['city'] = $area[1];
                $data['district'] = $area[2];
                $data['status'] = 1;
                $data['check_status'] = 0;

                $uinfo = [];
                $uinfo['un'] = $formdata['un'];
                $uinfo['pwd'] = $formdata['pwd'];

                if($formdata['id']){
                    //修改
                    Db::name('mendian')->where('id',$formdata['id'])->update($data);

                    if($uinfo['pwd']!=''){
                        $uinfo['pwd'] = md5($uinfo['pwd']);
                    }
                    Db::name('admin_user')->where('aid',aid)->where('bid',$bid)->where('id',$info['apply_uid'])->update($uinfo);
                }else{
                    $data['aid'] = aid;
                    $data['mid'] = mid;
                    $data['bid'] = $bid;
                    $data['status'] = 0;
                    $data['createtime'] = time();
                    $mdid = Db::name('mendian')->insertGetId($data);

                    $uinfo['aid'] = aid;
                    $uinfo['mid'] = mid;
                    $uinfo['bid'] = $bid;
                    $uinfo['pwd'] = md5($uinfo['pwd']);
                    $uinfo['mdid'] = $mdid;
                    $uinfo['status'] = 0; //0未启用
                    $uinfo['createtime'] = time();
                    $uinfo['random_str'] = random(16);
                    $uinfo['hexiao_auth_data'] = jsonEncode(['shop']);
                    $uinfo['wxauth_data'] = jsonEncode(['finance']);
                    $uid = Db::name('admin_user')->insertGetId($uinfo);

                    Db::name('mendian')->where('id',$mdid)->update(['apply_uid'=>$uid]);
                }
                return $this->json(['status'=>1,'msg'=>'提交成功，请等待审核']);
            }

            if($info){
                if($info['check_status']==1){
                    $tourl = '/admin/index/index';
                    return $this->json(['status'=>2,'msg'=>'您已成功入驻','tourl'=>$tourl]);
                }
                $info['un'] = Db::name('admin_user')->where('aid',aid)->where('bid',$bid)->where('id',$info['apply_uid'])->value('un');
            }
            return $this->json(['status'=>1,'info'=>$info?:[]]);
        }
    }
}