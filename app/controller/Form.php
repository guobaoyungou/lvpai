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
// | 表单
// +----------------------------------------------------------------------
namespace app\controller;
use app\common\File;
use think\facade\View;
use think\facade\Db;

class Form extends Common
{
	//表单列表
	public function index(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'sort desc,id desc';
			}
			$where = [];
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
                if($this->user['bids'] && !empty($this->user['bids'])){
                    $bids = explode(',',$this->user['bids']);
                    if(!in_array('0',$bids)){
                        $where[] = ['bid','in',$bids];
                    }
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
			if(getcustom('form_data')){
				if(input('param.isopen')){
					$where[] = ['isopen','=',1];
				}
		    }
			if(getcustom('luntan_form')){
				$luntan_form_status = false;
				if($this->auth_data == 'all' || in_array('LuntanCategory/form',$this->auth_data)){
		            $luntan_form_status = true;
		        }
				if($luntan_form_status && input('param.luntan_status')){
					$where[] = ['luntan_status','=',1];
				}
			}

			if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];
			$count = 0 + Db::name('form')->where($where)->count();
			$data = Db::name('form')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			foreach($data as $k=>$v){
				if(strtotime($v['starttime']) > time()){
					$data[$k]['status'] = '<span class="status-btn status-orange">未开始</span>';
				}elseif(strtotime($v['endtime']) < time()){
					$data[$k]['status'] = '<span class="status-btn status-gray">已结束</span>';
				}else{
					$data[$k]['status'] = '<span class="status-btn status-green">进行中</span>';
				}

				$where1 = [];
				$where1[] = ['formid','=',$v['id']];
				$where1[] = ['status','=',0];
				if(getcustom('form_option_adminuser')){
					if(!bid && $this->user && $this->user['isadmin']<=0){
						$where1[] = ['uid','in',"0,".$this->user['id']];
					}
				}
				if($v['payset'] == 1 && $v['price'] > 0){
					$where1[] = ['paystatus','=',1];
					$st0count = Db::name('form_order')->where($where1)->count();
                    if(getcustom('form_order_refund')){
                        $where1_r = [];
                        $where1_r[] = ['aid','=',aid];
                        $where1_r[] = ['bid','=',$v['bid']];
                        $where1_r[] = ['formid','=',$v['id']];
                        $where1_r[] = ['paystatus','=',1];
                        $where1_r[] = ['status','=',3];//退款待审核的
                        $st0count_r = Db::name('form_order')->where($where1_r)->count();
                        $st0count = bcadd($st0count_r,$st0count,0);
                    }
				}else{
					$st0count = Db::name('form_order')->where($where1)->count();
				}

				$data[$k]['st0count'] = $st0count;
				if($v['bid'] > 0){
					$data[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('name');
				}else{
					$data[$k]['bname'] = '平台';
				}
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		
		$bwhere = [];
		$bwhere[] = ['aid','=',aid];
		$bids = $this->user['bids'] && !empty($this->user['bids'])?explode(',',$this->user['bids']):[];
		if(!empty($bids) && !in_array('0',$bids)){
			$bwhere[] = ['id','in',$bids];
		}
		if(getcustom('admin_user_business_range')){
        	if(bid == 0){
        		if(input('param.bid') || input('param.showtype')==2 || input('param.showtype')=='all'){
	        		//管理商户范围
	                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user,2);
	                if($limitbids) $bwhere[] = ['id','in',$limitbids];
	            }
        	}
        }
		$blist = Db::name('business')->where($bwhere)->order('sort desc,id desc')->column('id,name');
		View::assign('blist',$blist);
		return View::fetch();
	}
	//编辑
	public function edit(){
		if(input('param.id')){
			if(bid == 0){
				$info = Db::name('form')->where('aid',aid)->where('id',input('param.id/d'))->find();
			}else{
				$info = Db::name('form')->where('aid',aid)->where('bid',bid)->where('id',input('param.id/d'))->find();
			}
			if(getcustom('admin_user_business_range')){
                if(bid == 0 && $info['bid']!= 0){
                    //管理商户范围
                    $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                    if($limitbids){
                        if(!in_array($info['bid'],$limitbids)) showmsg('无可操作的表单');
                    }
                }
            }
            $info['submit_tourl'] = explode(',',$info['submit_tourl']);
            if(getcustom('form_other_money')){
                $info['fee_items'] = $info['fee_items']?json_decode($info['fee_items'],true):[];
            }
		}else{
			$info = array('id'=>'','content'=>'[]','commissionset'=>'-1');
		}
        $default_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
        $default_cid = $default_cid ? $default_cid : 0;
        $aglevellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->where('can_agent','<>',0)->order('sort,id')->select()->toArray();
		$levellist = Db::name('member_level')->where('aid',aid)->where('cid', $default_cid)->order('sort,id')->select()->toArray();

        if(getcustom('form_sign_pdf')) {
            $maxcs = 0;
            if (!empty($info['content'])) {
                $content_arr = json_decode($info['content'], true);
                foreach ($content_arr as $vv) {
                    preg_match_all('/\d+/', $vv['val20'], $matches);
                    if ($matches[0] > $maxcs) {
                        $maxcs = $matches[0][0];
                    }
                }

            }
            View::assign('maxcs', $maxcs);
        }
        if(getcustom('shop_product_certificate')){
            $certificate_poster_name = Db::name('certificate_poster')->where('aid',aid)->where('id',$info['certificate_poster_id'])->value('name');
            $info['certificate_poster_name'] = $certificate_poster_name??'';
        }

        $score_weishu_status = getcustom('score_weishu');
        if(getcustom('form_submit_reward')){
            $shopbuy_give_coupon = json_decode($info['submit_reward_coupon'],true);
            foreach($shopbuy_give_coupon as $k=>$g){
                $level = Db::name('coupon')->field('id,name')->where('aid',aid)->where('id', $g['coupon_id'])->find();
                $shopbuy_give_coupon[$k]['name'] = $level['name'];
                $shopbuy_give_coupon[$k]['coupon_num'] = $g['coupon_num'];
            }
            View::assign('submit_reward_coupon',$shopbuy_give_coupon);

            //if($info['submit_reward_type'] == 1){
                //积分小数点
                $score_weishu = 0;
                if($score_weishu_status){
                    $score_weishu = $this->score_weishu;
                }
                $info['submit_reward_num'] = dd_money_format($info['submit_reward_num'],$score_weishu);
            //}
        }

		View::assign('aglevellist',$aglevellist);
		View::assign('levellist',$levellist);
		View::assign('info',$info);
		if(getcustom('form_print')){
			$printlist = Db::name('wifiprint_set')->where('aid',aid)->where('bid',bid)->order('id desc')->select()->toArray();
			View::assign('printlist',$printlist);
		}
		if(getcustom('form_match')){
            $memberlevelList = Db::name('member_level')->where('aid',aid)->field('id,name')->select()->toArray();
            View::assign('memberlevelList',$memberlevelList);
            $quanxian = [];
            if(!empty($info['quanxian'])){
                $quanxian = json_decode($info['quanxian'],true);
            }
            View::assign('quanxian',$quanxian);
        }

        if(getcustom('form_data')){
	        $formcontent = $info['content']?json_decode($info['content'],true):'';
	        View::assign('formcontent',$formcontent);
	        $color1 = $this->adminSet['color1'];
	        View::assign('color1',$color1);
        }
        $users = Db::name('admin_user')->where('aid',aid)->where('bid',bid)->field('id,un')->select();
        $users = $users?$users:'';
        View::assign('users',$users);
        View::assign('bid',bid);

        $luntan_form_status = false;
		if(getcustom('luntan_form')){
			if($this->auth_data == 'all' || in_array('LuntanCategory/form',$this->auth_data)){
	            $luntan_form_status = true;
	        }
		}
		View::assign('luntan_form_status',$luntan_form_status);
		if(getcustom('shop_product_certificate')){
            $certificate_form_status = 0;
            if($this->auth_data == 'all' || in_array('ShopProductCertificate',$this->auth_data)){
                $certificate_form_status = 1;
            }
            View::assign('certificate_form_status',$certificate_form_status);
        }
       
		return View::fetch();
	}
	//保存
	public function save(){
		$info = input('post.info/a');
		$info['commissiondata1'] = jsonEncode(input('post.commissiondata1/a'));
		$info['commissiondata2'] = jsonEncode(input('post.commissiondata2/a'));
        if(input('post.submit_tourl/a')){
            $submit_tourl = array_filter(input('post.submit_tourl/a'));
            $info['submit_tourl'] = implode(',',$submit_tourl);
        }
		$datatype = input('post.datatype/a');
		$dataval1 = input('post.dataval1/a');
		$dataval2 = input('post.dataval2/a');
		$dataval3 = input('post.dataval3/a');
		$dataval4 = input('post.dataval4/a');
		$dataval5 = input('post.dataval5/a');
        $dataval6 = [];
        $dataval7 = [];
		$dataval8 = input('post.dataval8/a');
		$dataval9 = input('post.dataval9/a');
		$dataval10 = input('post.dataval10/a');
		$dataval11 = input('post.dataval11/a');
        $dataval12 = [];
        $dataval13 = [];
        $dataval14 = [];
        $dataval15 = [];
        $dataval16 = [];
        $dataval17 = [];
        $dataval18 = [];
        $dataval19 = [];
        $dataval21 = [];
		$linkitem = input('post.linkitem/a');
		$bgcolor = input('post.bgcolor/a');

        if(getcustom('form_sign_pdf')){

            if($info['is_contract'] == 1 && empty($info['contract_template'])){
                return  json(['status'=>0,'msg'=>'请上传合同模版']);
            }

            $dataval20 = input('post.dataval20/a');
        }

		if(getcustom('form_auth_tel')){
            $dataval6 = input('post.dataval6/a');
        }
        if(getcustom('form_tel_need_code')){
            $dataval21 = input('post.dataval21/a');
        }
		if(getcustom('form_other_money')){
		    $otheritem = input('post.otheritem/a',[]);
		    $otherfee = input('post.otherfee/a',[]);
            $feeitems = [];
		    if($otheritem){
		        foreach ($otheritem as $ik=>$iv){
		            if(empty($iv)){
		                continue;
                    }
		            if(empty($otherfee[$ik])){
                      return  json(['status'=>0,'msg'=>$iv.'未设置金额']);
                    }
                    $feeitems[] = [
                        'name'=>$iv,
                        'money'=>$otherfee[$ik]
                    ];
                }
            }
            $info['fee_items'] = $feeitems?json_encode($feeitems):'';
        }
		//附件下载压缩包名称
        if(getcustom('form_attachment_alias')){
            $attachment_alias_type = $info['attachment_alias_type'];
            if($attachment_alias_type==1){
                $attachment_alias = $info['attachment_alias'];
                if(empty($attachment_alias)){
                    return  json(['status'=>0,'msg'=>'请填写压缩包名称']);
                }
               $info['attachment_alias'] = $attachment_alias;
            }else{
                $info['attachment_alias'] = '';
            }
            $dataval7 = input('post.dataval7/a',[]);
        }

        if(getcustom('form_map')){
            //前端是否展示
            $dataval12 = input('post.dataval12/a');
        }
        if(getcustom('form_match')){
            //是否用做数据匹配
            $dataval13 = input('post.dataval13/a');
            $info['quanxian'] = jsonEncode(input('post.quanxian/a'));
        }
        if(getcustom('form_data')){
            //详情页是否展示
            $dataval14 = input('post.dataval14/a');
        }
        $dataval15 = input('post.dataval15/a');
        if(getcustom('form_option_givescore')){
	        if(!bid){
	        	$dataval16 = input('post.dataval16/a');
	        	$dataval17 = input('post.dataval17/a');
	        	$dataval18 = input('post.dataval18/a');
	        }
        }
        if(getcustom('form_radio_paymoney') || getcustom('form_select_paymoney')){
        	$dataval19 = input('post.dataval19/a');
        }
		$dataval_query = input('post.dataval_query/a');
		$dhdata = array();
		if(getcustom('form_option_adminuser')){
			$unum = 0;//普通选项设置管理员的个数
			$uk   = -1;//哪一项设置了
		}
		foreach($datatype as $k=>$v){
			if($dataval3[$k]!=1) $dataval3[$k] = 0;
			$val19 = '';
			if(getcustom('form_radio_paymoney')){
				if($v == 'radio'){
					$val19 = $dataval19[$k]??'';
					if($val19){
						//是否设置价格
						$val19money = 0;
						foreach($val19 as $v19){
							if($v19<0){
								return  json(['status'=>0,'msg'=>"单选选项价格设置不能小于0"]);
							}
							$val19money += $v19;
						}
						if($val19money<=0){
							$val19 = '';
						}
					}
				}
	        }
	        if(getcustom('form_select_paymoney')){
				if($v == 'selector'){
					$val19 = $dataval19[$k]??'';
					if($val19){
						//是否设置价格
						$val19money = 0;
						foreach($val19 as $v19){
							if($v19<0){
								return  json(['status'=>0,'msg'=>"选项价格设置不能小于0"]);
							}
							$val19money += $v19;
						}
						if($val19money<=0){
							$val19 = '';
						}
					}
				}
	        }
			$dhdata[] = [
			'key'=>$v,
			'val1'=>$dataval1[$k],
			'val2'=>$dataval2[$k],
			'val3'=>$dataval3[$k],
			'val4'=>$dataval4[$k],
			'val5'=>($dataval5 ? $dataval5[$k] : ''),
			'val6'=>$dataval6[$k]??0,
			'val7'=>$dataval7[$k]??0,
			'val8'=>$dataval8[$k]??0,
			'val9'=>$dataval9[$k]??0,
			'val10'=>$dataval10[$k]??0,
			'val11'=>$dataval11[$k]??0,
            'val12'=>$dataval12[$k]??0,
            'val13'=>$dataval13[$k]??0,
            'val14'=>$dataval14[$k]??0,
            'val15'=>$dataval15[$k]??0,
            'val16'=>$dataval16[$k]??'',
            'val17'=>$dataval17[$k]??'',
            'val18'=>$dataval18[$k]??0,
            'val19'=>$val19,
            'val20'=>$dataval20[$k]??'',
            'val21'=>$dataval21[$k]??0,
			'query'=>($dataval_query[$k] ? $dataval_query[$k] : '0'),
			'linkitem'=>$linkitem[$k]??'',
			'bgcolor'=>$bgcolor[$k]??'',
			];

			if(getcustom('form_option_adminuser')){
				if(!bid && $v == 'selector'){
					$val18 = $dataval18[$k]??0;
					if($val18 == 1){
						$unum ++;
						$uk = $k;
					}
				}
			}
		}
		if(getcustom('form_option_adminuser')){
			if($unum>1){
				return  json(['status'=>0,'msg'=>"普通选项设置管理员重复，请设置仅一项为管理员项"]);
			}
			$info['uk'] = $uk;
		}
		$info['content'] = json_encode($dhdata,JSON_UNESCAPED_UNICODE);
		if(bid!=0){
			$info['commissionset'] = -1;
		}
		if(getcustom('form_print')){
			if(!$info['print_status']){
				$info['print_status'] = 0;
			}
			if(!$info['print_auto']){
				$info['print_auto'] = 0;
			}
		}

        $score_weishu_status = getcustom('score_weishu');
        if(getcustom('form_submit_reward')){
            $coupon_ids = input('post.coupon_ids/a');
            $coupon_nums = input('post.coupon_nums/a');
            $shopbuy_give_coupon = [];
            foreach($coupon_ids as $k=>$v){
                $shopbuy_give_coupon[] = ['coupon_id'=>$v,'coupon_num'=>$coupon_nums[$k]];
            }
            $info['submit_reward_coupon'] = json_encode($shopbuy_give_coupon);

            if($info['submit_reward_type'] == 1){
                //积分小数点
                $score_weishu = 0;
                if($score_weishu_status){
                    $score_weishu = $this->score_weishu;
                }
                $info['submit_reward_num'] = dd_money_format($info['submit_reward_num'],$score_weishu);
            }
        }

		if($info['id']){
			if(bid == 0){
				Db::name('form')->where('aid',aid)->where('id',$info['id'])->update($info);
			}else{
				Db::name('form')->where('aid',aid)->where('bid',bid)->where('id',$info['id'])->update($info);
			}
			\app\common\System::plog('编辑自定义表单'.$info['id']);
		}else{
			$info['aid'] = aid;
			$info['bid'] = bid;
			$info['createtime'] = time();
			$id = Db::name('form')->insertGetId($info);
			\app\common\System::plog('添加自定义表单'.$id);
		}
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	//删除
	public function del(){
		$ids = input('post.ids/a');

		$where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['id','in',$ids];
        if(bid !=0){
            $where[] = ['bid','=',bid];
        }
        $prolist = Db::name('form')->where($where)->select()->toArray();
        if(!$prolist) return json(['status'=>0,'msg'=>'无可操作的表单']);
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
            Db::name('form')->where('id',$pro['id'])->delete();
        }
        if(getcustom('admin_user_business_range')){
            $ids = $newids;
            if(!$ids) return json(['status'=>0,'msg'=>'无可操作的表单']);
        }

		\app\common\System::plog('删除自定义表单'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	
	//复制
	public function copyform(){
		$id = input('post.id/d');
		$form = Db::name('form')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$form){
			return json(['status'=>0,'msg'=>'表单不存在']);
		}
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $form['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids && !in_array($form['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的文章']);
            }
        }
		$form['id'] = '';
        $form['name'] = $form['name'].'-复制';
		$newid = Db::name('form')->insertGetId($form);
		return json(['status'=>1,'msg'=>'操作成功','newid'=>$newid]);
	}
	

	//表单数据
	public function record(){
		$form = Db::name('form')->where('aid',aid)->where('id',input('param.formid/d'))->find();
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $form && $form['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids && !in_array($form['bid'],$limitbids)) showmsg('无可操作的文章');
            }
        }
		$formcontent = json_decode($form['content'],true);
		if(getcustom('form_option_adminuser')){
			if(!bid){
				$options = '';
				$opk = -1;
				foreach($formcontent as $k=>$v){
					//普通选项绑定管理员
					if($v['key'] == 'selector' && $v['val18'] == 1 && $form['uk'] == $k){
						$opk = $k;
						if($this->user && $this->user['isadmin']<=0){
							$users = $v['val17'];

							if($users){
								$uks = [];
								foreach($users as $uk=>$uv){
									if(!$uv || $uv == $this->user['id']){
										if(!in_array($uk,$uks)){
											array_push($uks,$uk);
										}
									}
								}
								if($v['val2']){
									$options = [];
									foreach($v['val2'] as $k=>$v){
										if(in_array($k,$uks)){
											array_push($options,$v);
										}
									}
									unset($k);
									unset($v);
								}
							}else{
								$options = $v['val2'];
							}
						}else{
							$options = $v['val2'];
						}
					}
				}
			}
		}
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				if(getcustom('form_data')){
					$order = 'sort desc,id desc';
				}else{
					$order = 'id desc';
				}
			}
			$where = [];
			$where[] = ['aid','=',aid];
			if(bid != 0){
				$where[] = ['bid','=',bid];
			}
			if(getcustom('form_option_adminuser')){
				if(!bid){
					if($this->user && $this->user['isadmin']<=0){
						$where[] = ['uid','in',"0,".$this->user['id']];
					}
					if(input('?param.opv') && input('param.opv')!==''){
						$opv = input('param.opv');
						if($opk>=0){
							$where[] = ['form'.$opk,'=',$opv];
						}else{
							$where[] = ['id','=',0];
						}
					}
				}
			}
			if(input('param.formid')) $where[] = ['formid','=',input('param.formid/d')];
			if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];
			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['createtime','>=',strtotime($ctime[0])];
				$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
			}
			if(input('?param.status') && input('param.status')!==''){
				$where[] = ['status','=',input('param.status')];
			}
            if(input('?param.hexiao_status') && input('param.hexiao_status')!==''){
                $where[] = ['hexiao_status','=',input('param.hexiao_status')];
            }
			if(input('param.tel')){
				$where[] = ['form0|form1|form2|form3|form4|form5|form6|form7|form8|form9|form10','=',input('param.tel')];
			}
			if(input('param.keyword')){
				$where[] = ['form0|form1|form2|form3|form4|form5|form6|form7|form8|form9|form10','like','%'.input('param.keyword').'%'];
			}
			if(getcustom('shop_product_form')){
			    if(input('param.id')){//商品关联的表单
			        $where[] = ['id','=',input('param.id')];
                }
            }
			$form = Db::name('form')->where('aid',aid)->where('id',input('param.formid/d'))->find();
			$formcontent = json_decode($form['content'],true);

			$count = 0 + Db::name('form_order')->where($where)->count();
			$data = Db::name('form_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			foreach($data as $k=>$v){

                if(getcustom('form_sign_pdf')){
                    $data[$k]['is_contract'] = $form['is_contract'];
                }

				$data[$k]['headimg'] = '';
				$data[$k]['nickname'] = '';
				if($v['mid']){
					$member = Db::name('member')->where('id',$v['mid'])->find();
					if($member){
						$data[$k]['headimg'] = $member['headimg'];
						$data[$k]['nickname'] = $member['nickname'];
					}
				}
				$pics = [];
				foreach($formcontent as $k2=>$field){
					if($field['key']=='upload'){
						$pics1 = $v['form'.$k2];
						if($pics1){
							if(in_array($pics1)){
								$pics[] = $pics1[0];
								$data[$k]['form'.$k2] = $pics1[0];
							}else{
								$pics[] = $pics1;
							}
						}
					}else if($field['key'] == 'upload_pics'){
						$pics1 = $v['form'.$k2];
						if($pics1){
							if(in_array($pics1)){
								foreach($pics1 as $pv){
									$pics[] = $pv;
								}
							}else{
								$data[$k]['form'.$k2] = explode(",",$pics1);
								foreach($data[$k]['form'.$k2] as $pv){
									$pics[] = $pv;
								}
							}
						}
					}
				}
				$data[$k]['pics'] = implode(',',$pics);

                $data[$k]['refund_money'] = false;
                if(getcustom('form_order_refund') && $v['refund_money'] > 0){
                    //$data[$k]['refund_money'] = sprintf('%g',$v['refund_money']);
                    $data[$k]['refund_money'] = $v['refund_money'];
                }
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}

		View::assign('form',$form);
		View::assign('formcontent',$formcontent);
		View::assign('bid',bid);

		if(getcustom('form_option_adminuser')){
			if(!bid){

				View::assign('options',$options);
			}
		}
		if(getcustom('form_custom_number')){
            View::assign('custom_number_text',$form['custom_number_text']);
        }
		return View::fetch();
	}
	//表单数据导出
	public function recordexcel(){
		$form = Db::name('form')->where('aid',aid)->where('id',input('param.formid/d'))->find();
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $form && $form['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids && !in_array($form['bid'],$limitbids)) showmsg('无可操作的文章');
            }
        }
		$formcontent = json_decode($form['content'],true);
		if(getcustom('form_option_adminuser')){
			if(!bid){
				$options = '';
				$opk = -1;
				foreach($formcontent as $k=>$v){
					//普通选项绑定管理员
					if($v['key'] == 'selector' && $v['val18'] == 1 && $form['uk'] == $k){
						$opk = $k;
						$options = $v['val2'];
					}
				}
			}
		}
		if(input('param.field') && input('param.order')){
			$order = input('param.field').' '.input('param.order');
		}else{
			if(getcustom('form_data')){
				$order = 'sort desc,id desc';
			}else{
				$order = 'id desc';
			}
		}
		$where = [];
		$where[] = ['aid','=',aid];
		if(bid != 0){
			$where[] = ['bid','=',bid];
		}
		if(getcustom('form_option_adminuser')){
			if(!bid){
				if($this->user && $this->user['isadmin']<=0){
					$where[] = ['uid','in',"0,".$this->user['id']];
				}
				if(input('?param.opv') && input('param.opv')!==''){
					$opv = input('param.opv');
					if($opk>=0){
						$where[] = ['form'.$opk,'=',$opv];
					}else{
						$where[] = ['id','=',0];
					}
				}
			}
		}
		$where[] = ['formid','=',input('param.formid/d')];
		if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];

		if(input('param.ctime') ){
			$ctime = explode(' ~ ',input('param.ctime'));
			$where[] = ['createtime','>=',strtotime($ctime[0])];
			$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
		}
		if(input('?param.status') && input('param.status')!==''){
			$where[] = ['status','=',input('param.status')];
		}
		if(input('param.keyword')){
			$where[] = ['form0|form1|form2|form3|form4|form5|form6|form7|form8|form9|form10','like','%'.input('param.keyword').'%'];
		}

		$list = Db::name('form_order')->where($where)->order($order)->select()->toArray();
		
		$title = array();
		$title[] = '序号';
		$title[] = '昵称';
		$type = [];
        $type[] = 1;
		foreach($formcontent as $k=>$v){
			$title[]=$v['val1'];
            $type[]=$v['val4'];
		}
		if($form['payset']==1){
			$title[] = '支付状态';
            if(getcustom('yx_order_discount_rand')){
                $title[] = '随机立减';
            }
            $title[] = '支付金额';
			$title[] = '支付单号';
			$title[] = '支付时间';
		}
        if(getcustom('form_other_money')){
            $feeNames = [];
            $itemfee = $form['fee_items']?json_decode($form['fee_items'],true):[];
            foreach ($itemfee as $ik=>$iv){
                $title[] = $iv['name'];
                $feeNames[] = $iv['name'];
            }
        }
        if(getcustom('form_custom_number')){
            $title[] = $form['custom_number_text'];
        }
		$title[] = '提交时间';
		$title[] = '状态';
		$title[] = '驳回原因';
        if(getcustom('form_apply_ueditor')){
            $title[] = '回复内容';
        }
		$luntan_form_status = false;
		if(getcustom('luntan_form')){
			if($this->auth_data == 'all' || in_array('LuntanCategory/form',$this->auth_data)){
	            $luntan_form_status = true;
	        }
		}
		
		if($luntan_form_status){
			$len = count($title);
			$title[] = '评论/回复';
			$title[] = '评论/回复时间';
		}
		
		$data = array();
		foreach($list as $v){
			$tdata = array();
			$tdata[] = $v['id'];

			$nickname = '';
			if($v['mid']){
				$member = Db::name('member')->where('id',$v['mid'])->find();
				if($member){
					$nickname = $member['nickname']."(ID:".$v['mid'].")";
				}
			}
			$tdata[] = $nickname;

			foreach($formcontent as $k=>$d){
				$tdata[] = $v['form'.$k];
			}
			if($form['payset']==1){
			    $paystatus = '';
			    if($v['paystatus'] ==1){
			        if($v['isrefund'] ==1){
                        $paystatus = '已退款';
                    }else{
			            $paystatus = '已支付';
                    }
                }else{
                    $paystatus = '未支付';
                }
				$tdata[] = $paystatus;
                if(getcustom('yx_order_discount_rand')){
                    $tdata[] = $v['discount_rand_money'] > 0 ? "-".$v['discount_rand_money'] : '';
                }
				$tdata[] = $v['money'];
				$tdata[] = $v['paynum'];
				$tdata[] =  $v['paytime']? date("Y-m-d H:i:s",$v['paytime']) : '';
			}
            if(getcustom('form_other_money')){
                $_feelist = $v['fee_items']?json_decode($v['fee_items'],true):[];
                foreach ($feeNames as $fk=>$fname){
                    $feemoney = 0;
                    foreach ($_feelist as $fee){
                        if($fee['name']==$fname){
                            $feemoney = $fee['money'];
                            break;
                        }
                    }
                    $tdata[] = $feemoney;
                }
            }
            if(getcustom('form_custom_number')){
                $tdata[] = $v['custom_number'];
            }
			$tdata[] = date('Y-m-d H:i:s',$v['createtime']);
			$status = '';
			if($v['status']==0){
				$status = '待处理';
			}elseif($v['status']==1){
				$status = '已确认';
			}elseif($v['status']==2){
				$status = '已驳回';
			}elseif($v['status']==3){
				$status = '退款待审核';
			}elseif($v['status']==4){
				$status = '已退款' . ($v['refund_money'] ? '(' . $v['refund_money'] . ')' : '');
			}elseif($v['status']==5){
				$status = '退款已驳回';
			}
			if($v['isudel']==1){
				$status.=',用户已删除';
			}
			$tdata[] = $status;
			$tdata[] = $v['reason'];
            if(getcustom('form_apply_ueditor')){
                $replyContent = $v['reply_content'];
                
                // 1. 提取图片链接，将 <img src="url"> 替换为 [图片: url]
                $replyContent = preg_replace_callback('/<img[^>]+src\s*=\s*["\']([^"\']+)["\'][^>]*>/i', function($matches) {
                    return ' [图片: ' . $matches[1] . '] ';
                }, $replyContent);

                // 2. (可选) 提取超链接，将 <a href="url">text</a> 替换为 text (url)
                $replyContent = preg_replace_callback('/<a[^>]+href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/i', function($matches) {
                    return $matches[2] . ' (' . $matches[1] . ')';
                }, $replyContent);

                // 3. 去除剩余的 HTML 标签
                $replyContent = strip_tags($replyContent);
                
                // 4. 解码 HTML 实体 (包括 &nbsp; 等)
                $replyContent = html_entity_decode($replyContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                
                // 5. 将不间断空格替换为普通空格，并清理多余空白
                $replyContent = str_replace(["\xc2\xa0", '&nbsp;'], ' ', $replyContent);
                $replyContent = preg_replace('/\s+/', ' ', trim($replyContent));
                
                $tdata[] = $replyContent;
            }
			$data[] = $tdata;

			if($luntan_form_status && $v['luntanid']){
				$pingluns = Db::name('luntan_pinglun')->where('aid',aid)->where('sid',$v['luntanid'])->select()->toArray();
				foreach ($pingluns as $pinglun) {
					$tdata = [];
					$tdata[] = $pinglun['id'];
					$tdata[] = $pinglun['nickname']."(ID:".$pinglun['mid'].")";

					for ($i=0; $i < $len - 2; $i++) { 
						$tdata[] = '';
					}
					$tdata[] = '[评论]'.$pinglun['content'];
					$tdata[] = $pinglun['createtime']? date("Y-m-d H:i",$pinglun['createtime']) : '';
					$data[] = $tdata;
					// 回复
					$replys = Db::name('luntan_pinglun_reply')->where('aid',aid)->where('sid',$v['luntanid'])->where('pid',$pinglun['id'])->select()->toArray();
					foreach ($replys as $reply) {
						$tdata = [];
						$tdata[] = $reply['id'];
						$tdata[] = $reply['nickname']."(ID:".$reply['mid'].")";

						for ($i=0; $i < $len - 2; $i++) { 
							$tdata[] = '';
						}
						$tdata[] = '[回复]'.$reply['content'];
						$tdata[] = $reply['createtime']? date("Y-m-d H:i",$reply['createtime']) : '';
						$data[] = $tdata;
					}
				}
			}
		}
		return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data,$type);
	}
	//改状态
	public function recordsetst(){
		$ids = input('post.ids/a');
		$st = input('post.st/d');
		$istuikuan = input('post.istuikuan/d')?:0;

		$where = [];
		$where[] = ['aid','=',aid];
		if(bid != 0){
			$where[] = ['bid','=',bid];
		}
		if(getcustom('form_option_adminuser')){
			if(!bid && $this->user && $this->user['isadmin']<=0){
				$where[] = ['uid','in',"0,".$this->user['id']];
			}
		}
		$where[] = ['id','in',$ids];
		$orderlist = Db::name('form_order')->where($where)->select()->toArray();
        $reason = input('post.reason');
        $context = [
            'bid' => bid,
            'uid' => $this->uid,
            'mdid' => empty($this->user['mdid']) ? 0 : $this->user['mdid'],
            'reply_content' => input('param.reply_content'),
        ];

        Db::startTrans();
		foreach($orderlist as $order){
			$rs = \app\common\Form::processStatusChange(aid,$order, $st, $istuikuan, $reason, $context);
			if($rs['status'] == 0){
				return json(['status'=>0,'msg'=>$rs['msg']]);
			}
		}
        Db::commit();
		\app\common\System::plog('修改表单数据状态'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//编辑表单数据
	public function recordedit(){
		$where = [];
		$where[] = ['id','=',input('param.formid/d')];
		$where[] = ['aid','=',aid];
		if(bid != 0){
			$where[] = ['bid','=',bid];
		}
		if(getcustom('form_option_adminuser')){
			if(!bid && $this->user && $this->user['isadmin']<=0){
				$where[] = ['uid','in',"0,".$this->user['id']];
			}
		}
		$form = Db::name('form')->where($where)->find();
		if(!$form) return json(['status'=>0,'msg'=>'表单不存在']);
		if(bid !=0 && $form['bid']!=bid) return json(['status'=>0,'msg'=>'表单不存在']);
		$formcontent = json_decode($form['content'],true);
		$id = input('param.id/d');
		if($id){
			$order = Db::name('form_order')->where('aid',aid)->where('formid',$form['id'])->where('id',$id)->find();
			if(!$order) return json(['status'=>0,'msg'=>'数据不存在']);
			if($formcontent){
				foreach($formcontent as $k=>$v){
		            if($v['key'] == 'upload_pics'){
						$pics = $order['form'.$k];
						if($pics){
							$order['form'.$k.'_pics'] = explode(",",$pics);
						}
					}
				}
			}
		}else{
			$order = ['formid'=>$form['id']];
		}
		View::assign('form',$form);
		View::assign('formcontent',$formcontent);
		View::assign('info',$order);
		return View::fetch();
	}
	public function recordsave(){
		$info = input('post.info/a');
		$where = [];
		$where[] = ['id','=',input('param.formid/d')];
		$where[] = ['aid','=',aid];
		if(bid != 0){
			$where[] = ['bid','=',bid];
		}
		if(getcustom('form_option_adminuser')){
			if(!bid && $this->user && $this->user['isadmin']<=0){
				$where[] = ['uid','in',"0,".$this->user['id']];
			}
		}
		$form = Db::name('form')->where($where)->find();
		if(!$form) return json(['status'=>0,'msg'=>'表单不存在']);
		if(bid !=0 && $form['bid']!=bid) return json(['status'=>0,'msg'=>'表单不存在']);
		
		$formcontent = json_decode($form['content'],true);

		$data =[];
		$data['mid'] = $info['mid'];
		$data['status'] = $info['status'];
		if(getcustom('form_map')){
            $data['adr_lon'] = $info['adr_lon']??'';
            $data['adr_lat'] = $info['adr_lat']??'';
        }
		foreach($formcontent as $k=>$v){
			$value = $info['form'.$k];
			if(is_array($value)){
				$value = implode(',',$value);
			}
			$data['form'.$k] = strval($value);
			if($v['val3']==1 && $data['form'.$k]==='' && $v['key']!='map'){
				return json(['status'=>0,'msg'=>$v['val1'].' 必填']);
			}
		}

		if($form['payset']==1){
			$price = input('post.price/f');
			$data['money'] = $price;
			$data['paystatus'] = $info['paystatus'];
		}
		if(getcustom('form_data')){
            $data['sort'] = $info['sort']??0;
        }

		if($info['id']){
			$oldinfo = Db::name('form_order')->where('formid',$form['id'])->where('id',$info['id'])->find();
			if(!$oldinfo) return json(['status'=>0,'msg'=>'数据不存在']);
            //如果价格变动 则改支付价格
            if($form['payset']==1 && $form['paystatus']==0 && $price!=$oldinfo['money'] && $oldinfo['payorderid']){
                $newordernum = date('ymdHis').aid.rand(1000,9999);
                $data['ordernum'] = $newordernum;
                Db::name('payorder')->where('aid',aid)->where('id',$oldinfo['payorderid'])->update(['ordernum'=>$newordernum,'money'=>$price,'status'=>$info['paystatus']]);
            }
			Db::name('form_order')->where('formid',$form['id'])->where('id',$info['id'])->update($data);
			if($data['status']!= 0 && $data['status'] != $oldinfo['status']){
				$st = $data['status'];
				//审核结果通知
				$tmplcontent = [];
				$tmplcontent['first'] = ($st == 1 ? '恭喜您的提交审核通过' : '抱歉您的提交未审核通过');
				$tmplcontent['remark'] = ($st == 1 ? '' : ($info['reason'].'，')) .'请点击查看详情~';
				$tmplcontent['keyword1'] = $form['name'];
				$tmplcontent['keyword2'] = ($st == 1 ? '已通过' : '未通过');
				$tmplcontent['keyword3'] = date('Y年m月d日 H:i');
                $tempconNew = [];
                $tempconNew['thing9'] = $form['name'];
                $tempconNew['thing2'] = ($st == 1 ? '已通过' : '未通过');
                $tempconNew['time3'] = date('Y年m月d日 H:i');
				\app\common\Wechat::sendtmpl(aid,$oldinfo['mid'],'tmpl_shenhe',$tmplcontent,m_url('pagesA/form/formlog'),$tempconNew);
			}
			$orderid = $info['id'];
            \app\common\System::plog('表单数据编辑'.$orderid);
        }else{
			$data['aid'] = aid;
			$data['bid'] = $form['bid'];
			$data['formid'] = $form['id'];
			$data['title'] = $form['name'];
			$data['createtime'] = time();
			$data['ordernum'] = date('ymdHis').aid.rand(1000,9999);
			$orderid = Db::name('form_order')->insertGetId($data);
			if($form['payset']==1 && $data['money'] > 0 && $data['paystatus']!=1){
				$payorderid = \app\model\Payorder::createorder(aid,$data['bid'],$data['mid'],'form',$orderid,$data['ordernum'],$data['title'],$data['money']);
			}
            \app\common\System::plog('表单数据创建'.$orderid);
        }
		if(getcustom('shop_product_certificate')){
		    $shop_order_goods = Db::name('shop_order_goods')->where('aid',aid)->where('bid', bid)->where('form_orderid',$orderid)->find();
		    if($shop_order_goods){
                //生成商品证书
                $oglist[] = $shop_order_goods;
                \app\model\ShopProduct::createProductCertificateByForm(aid,bid,$oglist,1);
            }
        }
		return json(['status'=>1,'msg'=>'操作成功']);
	}

    //表单数据
    public function recordAll(){
        if(getcustom('form_showall')){
            $where = [];
            $where[] = ['aid','=',aid];
            if(bid != 0){
                $where[] = ['bid','=',bid];
            }
            $formlist = Db::name('form')->where($where)->order('id desc')->column('name','id');
            foreach ($formlist as $k => $v){
                $formid0 = $k;
                break;
            }

            $formid = input('param.formid/d') ? input('param.formid/d') : $formid0;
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
                if(bid != 0){
                    $where[] = ['bid','=',bid];
                }
                if(input('param.formid')) $where[] = ['formid','=',input('param.formid/d')];
                if(input('?param.paystatus') && input('param.paystatus')!=='') $where[] = ['paystatus','=',input('param.paystatus/d')];
                if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];
                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['createtime','>=',strtotime($ctime[0])];
                    $where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
                }
                if(input('?param.status') && input('param.status')!==''){
                    $where[] = ['status','=',input('param.status')];
                }
                if(input('param.tel')){
                    $where[] = ['form0|form1|form2|form3|form4|form5|form6|form7|form8|form9|form10','=',input('param.tel')];
                }
                if(input('param.keyword')){
                    $where[] = ['form0|form1|form2|form3|form4|form5|form6|form7|form8|form9|form10|paynum|ordernum','like','%'.input('param.keyword').'%'];
                }

                $form = Db::name('form')->where('aid',aid)->where('id',$formid)->find();
                $formcontent = json_decode($form['content'],true);

                $count = 0 + Db::name('form_order')->where($where)->count();
                $data = Db::name('form_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                foreach($data as $k=>$v){
                    $data[$k]['headimg'] = '';
                    $data[$k]['nickname'] = '';
                    $data[$k]['formname'] = $formlist[$v['formid']];
                    if($v['mid']){
                        $member = Db::name('member')->where('id',$v['mid'])->find();
                        if($member){
                            $data[$k]['headimg'] = $member['headimg'];
                            $data[$k]['nickname'] = $member['nickname'];
                        }
                    }
                    $pics = [];
                    foreach($formcontent as $k2=>$field){
                        if($field['key']=='upload'){
                            $pics[] = $v['form'.$k2];
                        }
                    }
                    $data[$k]['pics'] = implode(',',$pics);
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            $form = Db::name('form')->where('aid',aid)->where('id',$formid)->find();
            $formcontent = json_decode($form['content'],true);
            View::assign('form',$form);
            View::assign('formcontent',$formcontent);
            View::assign('formlist',$formlist);
            return View::fetch();
        }
    }
    //表单数据导出
    public function recordAllExcel(){
        if(getcustom('form_showall')){
            $where = [];
            $where[] = ['aid','=',aid];
            if(bid != 0){
                $where[] = ['bid','=',bid];
            }
            $formlist = Db::name('form')->where($where)->order('id desc')->column('name','id');
            foreach ($formlist as $k => $v){
                $formid0 = $k;
                break;
            }

            $formid = input('param.formid/d') ? input('param.formid/d') : $formid0;

            $where[] = ['id','=',$formid];
            $form = Db::name('form')->where($where)->find();
            $formcontent = json_decode($form['content'],true);
            if(input('param.field') && input('param.order')){
                $order = input('param.field').' '.input('param.order');
            }else{
                $order = 'id desc';
            }
            $where = [];
            $where[] = ['aid','=',aid];
            if(bid != 0){
                $where[] = ['bid','=',bid];
            }
            if(input('param.formid'))$where[] = ['formid','=',input('param.formid/d')];
            if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];

            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['createtime','>=',strtotime($ctime[0])];
                $where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
            }
            if(input('?param.status') && input('param.status')!==''){
                $where[] = ['status','=',input('param.status')];
            }
            if(input('?param.paystatus') && input('param.paystatus')!==''){
                $where[] = ['paystatus','=',input('param.paystatus')];
            }
            if(input('param.keyword')){
                $where[] = ['form0|form1|form2|form3|form4|form5|form6|form7|form8|form9|form10|paynum|ordernum','like','%'.input('param.keyword').'%'];
            }

            $list = Db::name('form_order')->where($where)->order($order)->select()->toArray();
            $title = array();
            $title[] = '序号';
            $title[] = '表单名称';
            $type = [];
            $type[] = 1;
            foreach($formcontent as $k=>$v){
                $title[]=$v['val1'];
                $type[]=$v['val4'];
            }
            if($form['payset']==1){
                $title[] = '支付状态';
                $title[] = '支付金额';
                $title[] = '支付单号';
                $title[] = '支付时间';
            }
            $title[] = '提交时间';
            $title[] = '状态';
            $title[] = '驳回原因';
            $data = array();
            foreach($list as $v){
                $tdata = array();
                $tdata[] = $v['id'];
                $tdata[] = $formlist[$v['formid']];
                foreach($formcontent as $k=>$d){
                    $tdata[] = $v['form'.$k];
                }
                if($form['payset']==1){
                    $tdata[] = $v['paystatus'] == 1?'已支付':'未支付';
                    $tdata[] = $v['money'];
                    $tdata[] = $v['paynum'];
                    $tdata[] =  $v['paytime']? date("Y-m-d H:i:s",$v['paytime']) : '';
                }
                $tdata[] = date('Y-m-d H:i:s',$v['createtime']);
				$status = '';
				if($v['status']==0){
					$status = '待处理';
				}elseif($v['status']==1){
					$status = '已确认';
				}elseif($v['status']==2){
					$status = '已驳回';
				}elseif($v['status']==3){
					$status = '退款待审核';
				}elseif($v['status']==4){
					$status = '已退款' . ($v['refund_money'] ? '(' . $v['refund_money'] . ')' : '');
				}elseif($v['status']==5){
					$status = '退款已驳回';
				}
				if($v['isudel']==1){
					$status.=',用户已删除';
				}
				if($v['status']==5 && !empty($v['refund_review_remark'])){
					$status .= '<br>' . $v['refund_review_remark'];
				}
				$tdata[] = $status;
                $tdata[] = $v['reason'];
                $data[] = $tdata;
            }
            $this->export_excel($title,$data,$type);
        }
    }

	//复制
	public function copyinfo(){
		$id = input('post.id/d');
		$order = Db::name('form_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$order){
			return json(['status'=>0,'msg'=>'数据不存在']);
		}
		$order['id'] = '';
		$newid = Db::name('form_order')->insertGetId($order);
        \app\common\System::plog('表单数据复制，新数据ID：'.$newid);
        return json(['status'=>1,'msg'=>'操作成功','newid'=>$newid]);
	}
	
	//删除
	public function recorddel(){
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['id','in',$ids];
		$where[] = ['aid','=',aid];
		if(bid != 0){
			$where[] = ['bid','=',bid];
		}
		if(getcustom('form_option_adminuser')){
			if(!bid && $this->user && $this->user['isadmin']<=0){
				$where[] = ['uid','in',"0,".$this->user['id']];
			}
		}
		Db::name('form_order')->where($where)->delete();
		\app\common\System::plog('删除表单数据'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	public function chooseform(){
		if(request()->isPost()){
			$data = Db::name('form')->where('aid',aid)->where('id',input('post.id/d'))->find();
            if(getcustom('form_show_submember')){
                $submemberwhere = [
                    ['fo.aid','=',aid],
                    ['fo.bid','=',bid],
                    ['fo.status','<',2], //0 未处理 1确认 2驳回
                    ['fo.formid','=',$data['id']]
                ];
                $submemberData = Db::name('form_order')->alias('fo')->field('fo.*,m.headimg')->leftJoin('member m','m.id = fo.mid')->where($submemberwhere)->limit(20)->select()->toArray();
                $submemberDataSum = Db::name('form_order')->alias('fo')->field('fo.*,m.headimg')->leftJoin('member m','m.id = fo.mid')->where($submemberwhere)->count();
                $data['submember_data'] = $submemberData;
                $data['submember_data_sum'] = $submemberDataSum;
            }
            return json(['status'=>1,'msg'=>'查询成功','data'=>$data]);
		}
        if(bid==0){
            //商户
            $blist = Db::name('business')->where('aid',aid)->order('sort desc,id desc')->select()->toArray();
            View::assign('blist',$blist);
        }
        if(getcustom('form_data')){
	        $isopen = input('isopen')?true:false;
	        View::assign('isopen',$isopen);
	    }else{
	    	View::assign('isopen',false);
	    }
		return View::fetch();
	}

    //批量打包下载
    public function downloadPics(){
	    if(getcustom('form_attachment_alias')) {
            $id = input('post.id/d');
            $order = Db::name('form_order')->where('aid', aid)->where('bid', bid)->where('id', $id)->find();
            if (!$order) {
                return json(['status' => 0, 'msg' => '数据不存在']);
            }
            if(getcustom('admin_user_business_range')){
	            if(bid == 0 &&  $order && $order['bid']!= 0){
	                //管理商户范围
	                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	                if($limitbids && !in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的文章']);
	            }
	        }
            //读取附件名规则
            $formdata = Db::name('form')->where('aid', aid)->where('id', $order['formid'])->find();
            $attachment_name = '';
            $attachment_name_field = '';
            $pics = [];
            if ($formdata) {
                $content = $formdata['content'] ? json_decode($formdata['content'], true) : [];
                foreach ($content as $k => $field) {
                    if ($field['key'] == 'upload') {
                        if($order['form' . $k]){
                            $pics[] = $order['form' . $k];
                        }
                    }
                    if ($field['val7'] == 1) {
                        $attachment_name_field = 'form' . $k;
                    }
                }
                if ($formdata['attachment_alias_type'] == 1) {
                    $attachment_name = $formdata['attachment_alias'];
                } elseif ($formdata['attachment_alias_type'] == 2) {
                    $attachment_name = $order[$attachment_name_field];
                }
            }
            if (count($pics) < 1) {
                return json(['status' => 0, 'msg' => '无图片数据可下载']);
            }
            //没有命名规则 则用当前日期
            if (empty($attachment_name)) {
                $attachment_name = date('YmdHis', time());
            }
            //打包,先把图片存在本地文件夹，然后文件夹内的图片一起打包
            $zipname = $attachment_name . '.zip';
            $savepath = "upload/temp/" . aid . "_form_" . $id;
            $localdir = ROOT_PATH . $savepath;
            if (!file_exists($localdir)) {
                File::creat_dir($localdir);
            } else {
                \app\common\File::clear_dir($localdir);//清空
            }
            foreach ($pics as $k => $pic) {
                \app\common\Pic::tolocal($pic, aid,false, $savepath);
            }
            $zippath = ROOT_PATH . 'upload/temp/' . $zipname;
            $myfile = fopen($zippath, "w");
            fclose($myfile);
            \app\common\File::add_file_to_zip($localdir, $zippath);
            $url = PRE_URL . '/upload/temp/' . $zipname;
            \app\common\File::remove_dir($localdir);
            return json(['status' => 1, 'msg' => '操作成功', 'name' => $attachment_name, 'pics' => $pics, 'url' => $url]);
        }
        return json(['status' => 0, 'msg' => '未获得该功能权限']);
    }

    public function print(){
    	if(getcustom('form_print')) {
    		$id = input('post.id/d');
    		$res = \app\common\Wifiprint::print2(aid,$id);
    		return json($res);
    	}
    }

    public function demoexcel(){
	    if(getcustom('form_import')){
            $id = input('id');
            $form = Db::name('form')->where('id',$id)->find();
            $content = json_decode($form['content'],true);
            $title = [
                '会员ID',
            ];
            foreach($content as $v){
                $title[] = $v['val1'];
            }
            $this->export_excel($title,[],[]);
        }
    }
    //导入
    public function importexcel(){
	    if(getcustom('form_import')) {
            set_time_limit(0);
            ini_set('memory_limit', -1);
            Db::startTrans();
            $file = input('post.file');
            $exceldata = $this->import_excel($file, 1);

            $id = input('id');
            $form = Db::name('form')->where('id',$id)->find();
            $content = json_decode($form['content'],true);
            $header_config = [
                '会员ID',
            ];
            foreach($content as $v){
                $header_config[] = $v['val1'];
            }

            //验证导入的数据表格头是否匹配
            $data_title = $exceldata[0];
            if (count($data_title) != count($header_config)) {
                return json(['status' => 0, 'msg' => '导入列数不匹配']);
            }
            foreach ($data_title as $k => $v) {
                if ($v != $header_config[$k]) {
                    $lie = $k + 1;
                    return json(['status' => 0, 'msg' => '导入第' . $lie . '列名称' . $v . '与模板' . $header_config[$k] . '不匹配']);
                }
            }
//
//            dump($exceldata);exit;
            $insertnum = 0;
            $insert_all = [];

            foreach ($exceldata as $k => $data) {
                if ($k == 0) {
                    continue;
                }
                $indata = [];
                $indata['aid'] = aid;
                $indata['formid'] = $id;
                $indata['title'] = $form['name'];
                $indata['mid'] = trim($data[0]);
                foreach($content as $index=>$v){
                    $indata['form'.$index] = trim($data[$index+1]);
                    if($v['key']=='map'){
                        $indata['adr_lon'] = '';
                        $indata['adr_lat'] = '';
                        $address = trim($data[$index+1]);
                        //地图类型获取地址经纬度
                        if($this->sysset_webinfo['map_selection']){
                            //高德
                            $mapamap = new \app\custom\MapAmap(aid);
                            $res = $mapamap->addressToLocation($address);
                        }else{
                            //腾讯
                            $mapqq = new \app\common\MapQQ(aid);
                            $res = $mapqq->addressToLocation($address);
                        }

                        if($res['status'] == 1 && $res['latitude']){
                            $indata['adr_lon'] = $res['longitude'];
                            $indata['adr_lat'] = $res['latitude'];
                        }
                    }
                }
                $indata['status'] = 1;
                $indata['createtime'] = time();
                $indata['fromurl'] = '/pages/index/main?id='.$id;
                $insert_all[] = $indata;
                $insertnum++;
            }
            Db::name('form_order')->insertAll($insert_all);
            Db::commit();
            \app\common\System::plog('导入表单数据');
            return json(['status' => 1, 'msg' => '成功新增' . $insertnum . '条数据']);
        }
    }

    //地图搜索
    public function searchFormMap(){
        $keyword = input('post.keywords');
        $lat = input('post.lat');
        $lng = input('post.lng');

        if(empty($keyword) || empty($lat) || empty($lng)){
            return json(['status' => 0, 'msg' => '参数错误']);
        }
        if($this->sysset_webinfo['map_selection']){
            //高德
            $mapamap = new \app\custom\MapAmap(aid);
            $results = $mapamap->searchNearbyPlace($keyword,['type'=>'city','lat'=>$lat,'lng'=>$lng],30000,1);
        }else{
            //腾讯
            $mapqq = new \app\common\MapQQ(aid);
            $results = $mapqq->searchNearbyPlace($keyword,['type'=>'city','lat'=>$lat,'lng'=>$lng],1000,1);
        }

        if($results['status'] == 1){
            if(empty($results['data']) && isset($results['cluster'])){
                return json(['status' => 0, 'msg' => '请输入详细地址']);
            }
            return json(['status' => 1, 'data' => $results['data']]);
        }
        return json(['status' => 0, 'msg' => '请求失败']);
    }

    /**
     * 上传合同模版
     * @return \think\response\Json|void
     * @author: liud
     * @time: 2024/9/13 上午11:41
     */
    public function uploadht(){
        if(getcustom('form_sign_pdf')){
            $file = request()->file('file');
            if($file){
                $remote = getSysset('remote');
                try {
                    $upload_type =config('app.upload_type');
                    validate(['file'=>['fileExt:'.$upload_type]])->check(['file' => $file]);
                    // 服务端 MIME 检测：防止扩展名伪造
                    $tmpPath = \app\common\UploadSecurity::getRealPath($file);
                    if ($tmpPath === false || !\app\common\UploadSecurity::validateMime($tmpPath, strtolower($file->getOriginalExtension()))) {
                        return json(['status'=>0,'msg'=>'文件类型不合法']);
                    }
                    $rinfo = [];
                    $rinfo['extension'] = strtolower($file->getOriginalExtension());
                    $rinfo['name'] = $file->getOriginalName();
                    $rinfo['bsize'] = $file->getSize();
                    $filesizeMb = $rinfo['bsize']/1024/1024;
                    $rinfo['hash'] = $file->sha1();
                    $savename = \think\facade\Filesystem::putFile(''.aid,$file);//上传目录增加aid
                    $filepath = 'upload/'.str_replace("\\",'/',$savename);
                    $insert = array(
                        'aid' => $this->aid,
                        'bid' => bid,
                        'uid' => $this->uid,
                        'name' => '',
                        'dir' => date('Ymd'),
                        'url' => '',
                        'type' => 'jpg',
                        'width' => '',
                        'height' => '',
                        'bsize' => $rinfo['bsize'],
                        'hash' => $rinfo['hash'],
                        'createtime' => time(),
                        'gid'=> cookie('browser_gid') && cookie('browser_gid')!='-1' ? cookie('browser_gid') : '0'
                    );

                    $rinfo['url'] = PRE_URL.'/'.$filepath;
                    if(!in_array($rinfo['extension'],config('app.upload_type_no_oss_arr')) ){
                        $picurl = \app\common\Pic::tolocal($rinfo['url']);
                        if($picurl === false){
                            return json(['status'=>0,'msg'=>'文件设置未配置']);
                        }
                        $rinfo['url'] = $picurl;
                        $insert['name'] = $rinfo['name'];
                        $insert['url'] = $rinfo['url'];
                        $insert['type'] = $rinfo['extension'];
                        $insert['width'] = $rinfo['width'];
                        $insert['height'] = $rinfo['height'];
                        $rinfo['id'] = Db::name('admin_upload')->insertGetId($insert);
                    }
                    \app\common\System::plog('上传合同模版文件：'.$rinfo['url']);
                    return json(['status'=>1,'state'=>'SUCCESS','msg'=>'上传成功','url'=>$rinfo['url'],'info'=>$rinfo]);
                } catch (\think\exception\ValidateException $e) {
                    return json(['status'=>0,'msg'=>$e->getMessage()]);
                }
            }else{
                $errorNo = $_FILES['file']['error'];
                switch($errorNo) {
                    case 1:
                        $errmsg = '上传的文件超过了 upload_max_filesize 选项限制的值';break;
                    case 2:
                        $errmsg = '上传文件的大小超过了 HTML 表单中 MAX_FILE_SIZE 选项指定的值';break;
                    case 3:
                        $errmsg = '文件只有部分被上传';break;
                    case 4:
                        $errmsg = '没有文件被上传';break;
                    case 6:
                        $errmsg = '找不到临时文件夹';break;
                    case 7:
                        $errmsg= '文件写入失败';break;
                    default:
                        $errmsg = '未知上传错误！';
                }
                return json(['status'=>0,'msg'=>$errmsg]);
            }
        }

    }

    /**
     * 自定义表单退款
     * 退款状态枚举值 3退款待审核、4已退款、5退款驳回
     * 功能24.2 https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwCNksKQgd84TG2sRc7J?scode=AHMAHgcfAA00tGoj7pAeYAOQYKALU
     * @author: liud
     * @time: 2026/2/25 10:10
     */
    public function refundCheck(){
        if(getcustom('form_order_refund')){
            $orderid = input('post.orderid');
            $st = input('post.st');
            $remark = input('post.remark','');

            $order = Db::name('form_order')->where('aid',aid)->where('bid',bid)->where('id',$orderid)->find();
            if(!$order){
                return json(['status'=>0,'msg'=>'数据不存在']);
            }
            if($order['status'] != 3){
                return json(['status'=>0,'msg'=>'当前状态不能退款']);
            }
            if($order['status'] == 4){
                return json(['status'=>0,'msg'=>'已退款']);
            }
            if($order['money'] <= 0){
                return json(['status'=>0,'msg'=>'无可退款金额']);
            }
            if($order['paystatus'] != 1){
                return json(['status'=>0,'msg'=>'表单未支付']);
            }
            if($order['hexiao_status'] == 1){
                return json(['status'=>0,'msg'=>'已核销的数据不能退款']);
            }
            if($order['refund_apply_money'] <= 0){
                return json(['status'=>0,'msg'=>'退款申请金额必须大于0']);
            }
            if($order['refund_apply_money'] > $order['money']){
                return json(['status'=>0,'msg'=>'退款申请金额不能大于实际付款金额']);
            }
            if($st == 4){
                $order['totalprice'] = $order['refund_apply_money'];
                if($remark){
                    $remark = '表单退款：'.$remark;
                }else{
                    $remark = '表单退款';
                }
                $rs = \app\common\Order::refund($order,$order['refund_apply_money'],$remark,['isform'=>1]);
                if($rs['status']==0){
                    return json(['status'=>0,'msg'=>$rs['msg']]);
                }
                if($order['bid']>0){
                    //扣除商户余额
                    $business_money = Db::name('business_moneylog')->where('bid',$order['bid'])
                        ->where('ordernum',$order['ordernum'])
                        ->where('type','form')
                        ->value('money');
                    if($business_money>0){
                        \app\common\Business::addmoney(aid,$order['bid'],-$business_money,'表单退款 订单号：'.$order['ordernum'],false,'form',$order['ordernum']);
                    }
                }
                $update = [];
                if($order['refund_apply_money'] == $order['money']){
                    //如果是全额退款
                    $update['isrefund'] = 1;
                }
                $update['status'] = $st;
                $update['refund_review_remark'] = input('post.remark') ?? '';
                $update['refund_review_uid'] = uid;
                $update['refund_review_time'] = time();
                $update['refund_money'] = $order['refund_apply_money'];
                if($order['is_send_commission'] == 1){
                    if($order['parent1'] && $order['parent1commission'] > 0){
                        \app\common\Member::addcommission($order['aid'],$order['parent1'],$order['mid'],-$order['parent1commission'],t('下级').'购买退款扣除',1,'form');
                    }
                    if($order['parent2'] && $order['parent2commission'] > 0){
                        \app\common\Member::addcommission($order['aid'],$order['parent2'],$order['mid'],-$order['parent2commission'],t('下二级').'购买退款扣除',1,'form');
                    }
                    $update['is_send_commission'] = 2; //是否发放分销佣金 2退回
                }
                Db::name('form_order')->where('aid',aid)->where('bid',bid)->where('id',$order['id'])->update($update);
                \app\common\System::plog('审核同意表单退款'.$order['id']);
            }
            if($st == 5){
                $update = [];
                $update['status'] = $st;
                $update['refund_review_remark'] = input('post.remark') ?? '';
                $update['refund_review_uid'] = uid;
                $update['refund_review_time'] = time();
                Db::name('form_order')->where('aid',aid)->where('bid',bid)->where('id',$order['id'])->update($update);
                \app\common\System::plog('审核驳回表单退款'.$order['id']);
            }

            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    /**
     * @title: 获取表单记录详情（含回复内容）
     * @time: 2026/7/3
     */
    public function getRecordInfo(){
        if(getcustom('form_apply_ueditor')){
            $id = input('post.id');
            if(!$id){
                return json(['status'=>0,'msg'=>'参数错误']);
            }
            $record = Db::name('form_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->field('id,reply_content')->find();
            if(!$record){
                return json(['status'=>0,'msg'=>'数据不存在']);
            }
            return json(['status'=>1,'msg'=>'获取成功','data'=>$record]);
        }
        return json(['status'=>0,'msg'=>'未开启该功能']);
    }

}