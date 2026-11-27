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
// | 商城-商品订单
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class ScoreshopOrder extends Common
{
    public function initialize(){
		parent::initialize();
		//if(bid > 0) showmsg('无访问权限');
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
            if (getcustom('scoreshop_wx_hongbao')){
                $where[] = ['type','=',0];
            }
            if (getcustom('scoreshop_to_money')){
                $where[] = ['type','in',[0,2]];
            }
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
			if($this->mdid){
				$where[] = ['mdid','=',$this->mdid];
			}
            if(input('?param.ogid')){
                if(input('param.ogid')==''){

                }else{
                    $ids = Db::name('scoreshop_order_goods')->where('id','in',input('param.ogid'))->column('orderid');
                    $where[] = ['id','in',$ids];
                }
            }
            if(getcustom('supply_yongsheng') || getcustom('supply_qidingdong')){
                if(input('?param.source') && input('param.source')!==''){
                	$source = input('param.source');
                	if($source == 'self'){
                		$where[] = ['issource','=',0];
                	}else if($source == 'supply_qidingdong'){
                		$where[] = ['source_source','=','supply_qidingdong'];
                	}else{
                		$where[] = ['issource','=',1];
                		$where[] = ['source','=',$source];
                	}
                }
                if(input('param.sordernum')) $where[] = ['order.sordernum','like','%'.input('param.sordernum').'%'];
            }
			if(input('param.orderid')) $where[] = ['id','=',input('param.orderid')];
			if(input('param.mid')) $where[] = ['mid','=',input('param.mid')];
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
            if(getcustom('scoreshop_otheradmin_buy')){
                if(input('param.otheraid')) $where[] = ['otheraid','=',input('param.otheraid')];
                if(input('param.othermid')) $where[] = ['othermid','=',input('param.othermid')];
            }
            if(getcustom('fuwu_usercenter')){
                if($this->user['is_fuwu']){
                    $where[] = ['fuwu_uid','=',$this->user['id']];
                }
            }
            if(getcustom('user_auth_province')){
                //管理员省市权限
                $bids = \app\common\Business::get_auth_bids($this->user);
                if($bids!='all'){
                    $where[] = ['bid','in',$bids];
                }
            }

			$count = 0 + Db::name('scoreshop_order')->where($where)->count();
			//echo M()->_sql();
			$list = Db::name('scoreshop_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            $score_weishu = 0;
            if(getcustom('score_weishu')){
                $score_weishu = $this->adminSet['score_weishu'];
                $score_weishu = $score_weishu?$score_weishu:0;
            }
			foreach($list as $k=>$vo){
				$member = Db::name('member')->where('id',$vo['mid'])->find();
				$oglist = Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$vo['id'])->select()->toArray();
				$goodsdata=array();
				foreach($oglist as $og){
                    $og['score_price'] = dd_money_format($og['score_price'],$score_weishu);
					$goodsdata[] = '<div class="order-goods-item">'.
						'<div class="table-imgbox"><img src="'.$og['pic'].'" style="max-width:60px;float:left"></div>'.
						'<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
							'<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$og['name'].'</div>'.
							($og['ggname'] ? '<div style="padding-top:0px;color:#f60"><span style="color:#666">规格：'.$og['ggname'].'</span></div>' : '<div style="padding-top:0px;color:#f60"><span style="color:#888">价值：￥'.$og['sell_price'].'</span></div>').
							'<div style="padding-top:0px;color:#f60;">'.($og['money_price']>0?'￥'.$og['money_price'].'+':'').$og['score_price'].t('积分').' × '.$og['num'].'</div>'.
						'</div>'.
					'</div>';
				}
				$list[$k]['goodsdata'] = implode('',$goodsdata);
				$list[$k]['nickname'] = $member['nickname'];
				$list[$k]['headimg'] = $member['headimg'];
				$list[$k]['m_remark'] = $member['remark'];
				$list[$k]['platform'] = getplatformname($vo['platform']);

				if($vo['bid'] > 0){
					$list[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$vo['bid'])->value('name');
				}else{
					$list[$k]['bname'] = '平台自营';
				}
                $list[$k]['totalscore'] = dd_money_format($vo['totalscore'],$score_weishu);
                if(getcustom('scoreshop_otheradmin_buy')){
                    $otherinfo = '';
                    //查询是否其他账号购买
                    if($vo['othermid']){
                    	$appname = '';
                        $admin_user = Db::name('admin_user')->where('aid',$vo['otheraid'])->where('isadmin','>',0)->where('bid',0)->field('un as name')->find();
                        if($admin_user && !empty($admin_user['name'])){
                            $appname = $admin_user['name'];
                        }
                        $otherinfo = '来自平台:ID'.$vo['otheraid'].' '.$appname.'<br>用户:ID'.$vo['othermid'].'兑换';
                    }
                    $list[$k]['otherinfo'] = $otherinfo;
                }
                if(getcustom('fuwu_usercenter')){
                    $fuwu_name = '';
                    if($vo['fuwu_uid']){
                        $fuwu_name = Db::name('admin_user')->where('id',$vo['fuwu_uid'])->where('aid',aid)->value('fuwu_name');
                    }
                    $list[$k]['fuwu_name'] = $fuwu_name;
                }

                $canPay = $canEdit = $canFahuo = $canCheckredund = true;
                if( getcustom('supply_yongsheng')){
                    if($vo['issource'] == 1 && $vo['source'] == 'supply_yongsheng'){
                        $canPay = $canEdit = $canFahuo = $canCheckredund = false;
                    }
                }
                if( getcustom('supply_qidingdong')){
                    if($vo['issource'] == 1 && $vo['source_source'] == 'supply_qidingdong'){
                        $canPay = $canEdit = $canFahuo = $canCheckredund = false;
                    }
                }
                $list[$k]['canPay']  = $canPay;
                $list[$k]['canEdit'] = $canEdit;
                $list[$k]['canFahuo']  = $canFahuo;
                $list[$k]['canCheckredund']  = $canCheckredund;
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list]);
		}
		$peisong_set = Db::name('peisong_set')->where('aid',aid)->find();
		if($peisong_set['status']==1 && bid>0 && $peisong_set['businessst']==0 && $peisong_set['make_status']==0) $peisong_set['status'] = 0;
        $myt_status = 0;//麦芽田状态
        if(getcustom('express_maiyatian')){
            $myt_status = $peisong_set['myt_status'];
        }
        $peisong_set['myt_status'] = $myt_status;
		View::assign('peisong_set',$peisong_set);
		View::assign('express_data',express_data(['aid'=>aid,'bid'=>bid]));

        //订单详情展示分红、分销明细
        $view_order_fenhong = 0;
        $view_order_fenxiao = 0;
        if(getcustom('view_order_fenhong') && bid==0){
            $view_order_fenxiao = 1;
        }
        View::assign('view_order_fenhong',$view_order_fenhong);
        View::assign('view_order_fenxiao',$view_order_fenxiao);

        if(getcustom('supply_yongsheng')){
			//永盛商品
			$yongshengname = '永盛';
            if($this->sysset_webinfo){
                $yongshengname = $this->sysset_webinfo['ysname']??'永盛';
            }
            View::assign('yongshengname',$yongshengname);
        }
        $machinelist = Db::name('wifiprint_set')->where('aid',aid)->where('status',1)->where('bid',bid)->select()->toArray();
        $hasprint = 0;
        if($machinelist){
            $hasprint = 1;
        }
        View::assign('hasprint',$hasprint);

        //快递鸟配送
        $kdnConfig = \app\common\KdniaoExpress::getShopKdnConfig(aid, bid, null, $peisong_set);
        View::assign('kdniao_express_status',$kdnConfig['kdniao_express_status']);
        View::assign('kdn_tcps_button_text',$kdnConfig['kdn_tcps_button_text']);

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
        $page = input('param.page')?:1;
        $limit = input('param.limit')?:10;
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
		if($this->mdid){
			$where[] = ['mdid','=',$this->mdid];
		}
		if(getcustom('supply_yongsheng')){
            if(input('?param.source') && input('param.source')!==''){
            	$source = input('param.source');
            	if($source == 'self'){
            		$where[] = ['issource','=',0];
            	}else{
            		$where[] = ['issource','=',1];
            		$where[] = ['source','=',$source];
            	}
            }
            if(input('param.sordernum')) $where[] = ['order.sordernum','like','%'.input('param.sordernum').'%'];
        }
        if(getcustom('supply_yongsheng') || getcustom('supply_qidingdong')){
            if(input('?param.source') && input('param.source')!==''){
            	$source = input('param.source');
            	if($source == 'self'){
            		$where[] = ['issource','=',0];
            	}else if($source == 'supply_qidingdong'){
            		$where[] = ['source_source','=','supply_qidingdong'];
            	}else{
            		$where[] = ['issource','=',1];
            		$where[] = ['source','=',$source];
            	}
            }
            if(input('param.sordernum')) $where[] = ['order.sordernum','like','%'.input('param.sordernum').'%'];
        }
		if(input('param.mid')) $where[] = ['mid','=',input('param.mid')];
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
        if($this->user['is_fuwu']){
            $where[] = ['fuwu_uid','=',$this->user['id']];
        }
        if(getcustom('user_auth_province')){
            //管理员省市权限
            $bids = \app\common\Business::get_auth_bids($this->user);
            if($bids!='all'){
                $where[] = ['bid','in',$bids];
            }
        }
		$list = Db::name('scoreshop_order')->where($where)->order($order)->page($page,$limit)->select()->toArray();
        $count = Db::name('scoreshop_order')->where($where)->order($order)->count();
		$title = array('订单号','下单人','商品名称','规格数量','支付积分','支付金额','支付方式','姓名','电话','收货地址','配送方式','配送/提货时间','快递信息','客户留言','后台备注','下单时间','状态','备注','其他');
		$data = [];
		foreach($list as $k=>$vo){
			$member = Db::name('member')->where('id',$vo['mid'])->find();
			$oglist = Db::name('scoreshop_order_goods')->where('orderid',$vo['id'])->select()->toArray();
			$xm=array();
			foreach($oglist as $og){
				$xm[] = $og['name']." × ".$og['num']."";
			}
			$status='';
			if($vo['status']==0){
				$status = '未支付';
			}elseif($vo['status']==2){
				$status = '已发货';
			}elseif($vo['status']==1){
				$status = '已支付';
			}elseif($vo['status']==3){
				$status = '已收货';
			}elseif($vo['status']==4){
				$status = '已关闭';
			}
			$otherinfo = '';
			if(getcustom('scoreshop_otheradmin_buy')){
                //查询是否其他账号购买
                if($vo['othermid']){
                	$appname = '';
                    $admin_user = Db::name('admin_user')->where('aid',$vo['otheraid'])->where('isadmin','>',0)->where('bid',0)->field('un as name')->find();
                    if($admin_user && !empty($admin_user['name'])){
                        $appname = $admin_user['name'];
                    }
                    $otherinfo = '来自平台:ID'.$vo['otheraid'].' '.$appname." \n\r 用户:ID".$vo['othermid'].'兑换';
                }
                $list[$k]['otherinfo'] = $otherinfo;
            }
			$data[$k] = [
				' '.$vo['ordernum'],
				$member['nickname'],
				$vo['title'],
				implode("\r\n",$xm),
                $vo['totalscore'],
				$vo['totalprice'],
				$vo['paytype'],
				$vo['linkman'],
				$vo['tel'],
				$vo['area'].' '.$vo['address'],
				$vo['freight_text'],
				$vo['freight_time'],
				($vo['express_com'] ? $vo['express_com'].'('.$vo['express_no'].')':''),
				$vo['message'],
				$vo['remark'],
				date('Y-m-d H:i:s',$vo['createtime']),
				$status,
                '',
                $otherinfo
			];
            //配送自定义表单
            $vo['formdata'] = \app\model\Freight::getformdata($vo['id'],'scoreshop_order');
            if($vo['formdata']) {
                foreach ($vo['formdata'] as $formdata) {
                    if($formdata[2] != 'upload') {
                        if($formdata[0] == '备注') {
                            $data[$k][17] = $formdata[1];
                        } else {
                            $data[$k][18] .= $formdata[0].':'.$formdata[1]."\r\n";
                        }
                    }
                }
            }
		}
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	//订单详情
	public function getdetail(){
		$orderid = input('post.orderid');
		$order = Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->find();
		if(!$order) return json(['status'=>1,'msg'=>'订单不存在']);
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
		if($order['coupon_rid']){
			$couponrecord = Db::name('coupon_record')->where('id',$order['coupon_rid'])->find();
		}else{
			$couponrecord = false;
		}
        $score_weishu = 0;
        if(getcustom('score_weishu')){
            $score_weishu = $this->adminSet['score_weishu'];
            $score_weishu = $score_weishu?$score_weishu:0;
        }
        $order['totalscore'] = dd_money_format($order['totalscore'],$score_weishu);
		$oglist = Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$orderid)->select()->toArray();
		$member = Db::name('member')->field('id,nickname,headimg,realname,tel,wxopenid,unionid')->where('id',$order['mid'])->find();
		if(!$member) $member = ['id'=>$order['mid'],'nickname'=>'','headimg'=>''];
		$comdata = array();
		$comdata['parent1'] = ['mid'=>'','nickname'=>'','headimg'=>'','money'=>0,'score'=>0];
		$comdata['parent2'] = ['mid'=>'','nickname'=>'','headimg'=>'','money'=>0,'score'=>0];
        $ogids = [];
		foreach($oglist as $v){
			$ogids[] = $v['id'];
			if($v['parent1']){
				$parent1 = Db::name('member')->where('id',$v['parent1'])->find();
				$comdata['parent1']['mid'] = $v['parent1'];
				$comdata['parent1']['nickname'] = $parent1['nickname'];
				$comdata['parent1']['headimg'] = $parent1['headimg'];
				$comdata['parent1']['money'] += $v['parent1commission'];
				$comdata['parent1']['score'] += $v['parent1score'];

				$record_where = [];
				$record_where['r.aid'] = aid;
				$record_where['r.type'] = 'scoreshop';
				$record_where['r.orderid'] = $orderid;
				$record_where['r.mid'] = $v['parent1'];
				$level_name = Db::name('member_commission_record')->alias('r')
						->join('member_level l','l.id=r.levelid')
						->where($record_where)->value('l.name');
				$comdata['parent1']['level_name'] = $level_name;
			}
			if($v['parent2']){
				$parent2 = Db::name('member')->where('id',$v['parent2'])->find();
				$comdata['parent2']['mid'] = $v['parent2'];
				$comdata['parent2']['nickname'] = $parent2['nickname'];
				$comdata['parent2']['headimg'] = $parent2['headimg'];
				$comdata['parent2']['money'] += $v['parent2commission'];
				$comdata['parent2']['score'] += $v['parent2score'];

				$record_where = [];
				$record_where['r.aid'] = aid;
				$record_where['r.type'] = 'scoreshop';
				$record_where['r.orderid'] = $orderid;
				$record_where['r.mid'] = $v['parent2'];
				$level_name = Db::name('member_commission_record')->alias('r')
						->join('member_level l','l.id=r.levelid')
						->where($record_where)->value('l.name');
				$comdata['parent2']['level_name'] = $level_name;
			}
			
		}
		$order['formdata'] = \app\model\Freight::getformdata($order['id'],'scoreshop_order');

        if($order['formdata']){
            foreach ($order['formdata'] as $fk => $fv){
                //如果是多图
                if($fv[2] == 'upload_pics'){
                    if (getcustom('freight_upload_pics')){
                        $order['formdata'][$fk][1] = explode(',',$fv[1]);
                    }else{
                        unset($order['formdata'][$fk]);
                    }
                }
            }
        }

       

        $canPay = $canEdit = $canFahuo = $canCheckredund = true;
         if(getcustom('supply_yongsheng')){
            if($order['issource'] == 1 && $order['source'] == 'supply_yongsheng'){
                $canPay = $canEdit = $canFahuo = $canCheckredund = false;
            }
        }
        if(getcustom('supply_qidingdong')){
            if($order['issource'] == 1 && $order['source_source'] == 'supply_qidingdong'){
                $canPay = $canEdit = $canFahuo = $canCheckredund = false;
            }
        }
        $order['canPay'] = $canPay;
        $order['canEdit'] = $canEdit;
        $order['canFahuo'] = $canFahuo;
        $order['canCheckredund'] = $canCheckredund;

        $refund_pics = $order['refund_pics']??'';
        if($refund_pics){
        	$order['refund_pics'] = explode(',',$refund_pics);
        }
		$miandanst = $this->adminSet['miandanst'];
        //2.6.7新增 物流助手独立设置
        $miandanset = Db::name('miandan_set')->where('aid',aid)->where('bid',bid)->find();
        if($miandanset) {
            $miandanst = $miandanset['status'];
        }
		if($order['bid']==0 && $miandanst==1 && in_array('wx',$this->platform) && ($member['wxopenid'] || $member['unionid'])){ //可以使用小程序物流助手发货
			$canmiandan = 1;
		}else{
			$canmiandan = 0;
		}
		if(getcustom('supply_yongsheng')){
            if($order['source'] == 'supply_yongsheng' && $order['issource']){
                $express_content = \app\custom\SupplyYongsheng::dealExpressContent($order,'scoreshop');
                $order['express_content'] = $express_content?json_decode($express_content,true):[];
                $order['express_no'] = '';
                if($express_content){
                    $express_contentArr = json_decode($express_content,true);
                    $express_contentNum = count($express_contentArr);
                    if($express_contentNum == 1){
                        $order['express_com'] = $express_contentArr[0]['express_com'];
                        $order['express_com'] = $express_contentArr[0]['express_no'];
                    }else{
                        $order['express_com'] = '多单发货';
                    }
                }else{
                    $order['express_com'] = '无';
                }
            }
        }
        if($order['express_content']) $order['express_content'] = json_decode($order['express_content'],true);
		if($order['status'] == 1){
			$order['express_ogids'] = implode(',',$ogids);
		}
		if($order['express_ogids']){
			$order['express_ogids'] = explode(',',$order['express_ogids']);
		}else{
			$order['express_ogids'] = [];
		}
		foreach($order['express_content'] as $k=>$v){
			if(!$v['express_ogids']){
				$v['express_ogids'] = [];
			}else{
				$v['express_ogids'] = explode(',',$v['express_ogids']);
			}
			$order['express_content'][$k] = $v;
		}
		return json(['order'=>$order,'couponrecord'=>$couponrecord,'oglist'=>$oglist,'member'=>$member,'comdata'=>$comdata,'canmiandan'=>$canmiandan]);
	}
	
	//设置备注
	public function setremark(){
		$orderid = input('post.orderid/d');
		$content = input('post.content');

		$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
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
			Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['remark'=>$content]);
		}else{
			Db::name('scoreshop_order')->where('aid',aid)->where('bid',bid)->where('id',$orderid)->update(['remark'=>$content]);
		}
		\app\common\System::plog('积分商城订单设置备注'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'设置完成']);
	}
	//改价格
	public function changeprice(){
		$orderid = input('post.orderid/d');
		$newprice = input('post.newprice/f');
		$newordernum = date('ymdHis').rand(100000,999999);

		$order = Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->find();
		if(!$order) return json(['status'=>0,'msg'=>'订单不存在']);
		if(getcustom('extend_supply_center')){
            //标记选品中心订单状态
            if($order['source'] == 'supply_center' && $order['source_source'] == 'supply_qidingdong' && !empty($order['sordernum'])){
                return json(['status'=>0,'msg'=>'该订单商品不支持改价']);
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
		if(bid == 0){
			Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['totalprice'=>$newprice,'ordernum'=>$newordernum]);
			Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$orderid)->update(['ordernum'=>$newordernum]);
		}else{
			Db::name('scoreshop_order')->where('aid',aid)->where('bid',bid)->where('id',$orderid)->update(['totalprice'=>$newprice,'ordernum'=>$newordernum]);
			Db::name('scoreshop_order_goods')->where('aid',aid)->where('bid',bid)->where('orderid',$orderid)->update(['ordernum'=>$newordernum]);
		}
		\app\common\System::plog('积分商城订单改价格'.$orderid.'，订单号：'.$newordernum);
		return json(['status'=>1,'msg'=>'修改完成']);
	}
	//关闭订单
	public function closeOrder(){
		$orderid = input('post.orderid/d');
		$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if(!$order || $order['status']!=0){
			return json(['status'=>0,'msg'=>'关闭失败,订单状态错误']);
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
        if(getcustom('extend_supply_center')){
            //标记选品中心订单状态
            if($order['source'] == 'supply_center'){
                $center_order = Db::name('supply_center_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                if($center_order){
                    Db::name('supply_center_order')->where('id',$center_order['id'])->update(['status'=>4,'closetime'=>time()]);
                }
                //$center_product = Db::name('supply_center_product')->where('id',$order['sproid'])->where('aid',$order['aid'])->find();
                if($order['source_source'] == 'supply_qidingdong'){
                    $qidingdong_order = Db::name('supply_qidingdong_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                    if($qidingdong_order){
                        Db::name('supply_qidingdong_order')->where('id',$qidingdong_order['id'])->update(['status'=>4,'closetime'=>time()]);
                        Db::name('supply_qidingdong_order_goods')->where('orderid',$qidingdong_order['id'])->update(['status'=>4,'closetime'=>time()]);
                    }
                    if(!empty($order['sordernum'])){
                        //取消订单
                        \app\custom\SupplyQidingdong::orderCancel($order['aid'],0,['orderSn'=>$order['sordernum']]);
                    }
                    //返回平台余额
                    if($order['aid'] != 1 && $order['allsecond_price']> 0 && $order['admin_money_status'] == 1){
                        \app\common\Admin::addmoney($order['aid'],$order['allsecond_price'],t('积分').'商品订单关闭返回，订单号：'.$order['ordernum'],'',$order['id'],'scoreshop');
                    }
                }
            }
        }
		//加库存
		$oglist = Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$orderid)->select()->toArray();
		foreach($oglist as $og){
			Db::name('scoreshop_product')->where('aid',aid)->where('id',$og['proid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("sales-".$og['num'])]);
            if($og['ggid'])Db::name('scoreshop_guige')->where('aid',aid)->where('id',$og['ggid'])->update(['stock'=>Db::raw("stock+".$og['num']),'sales'=>Db::raw("sales-".$og['num'])]);
		}
		
		//优惠券抵扣的返还
		if($order['coupon_rid'] > 0){
			\app\common\Coupon::refundCoupon2($order['aid'],$order['mid'],$order['coupon_rid'],$order);
		}
		$rs = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->update(['status'=>4,'closetime'=>time()]);
		Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',aid)->update(['status'=>4,'closetime'=>time()]);
        \app\common\Order::order_close_done(aid,$orderid,'scoreshop');
		\app\common\System::plog('积分商城订单关闭订单'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//改为已支付
	public function ispay(){
		if(bid > 0) showmsg('无权限操作');
		$orderid = input('post.orderid/d');
		$order = Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->find();
		if(!$order){
			return json(['status'=>0,'msg'=>'订单不存在']);
		}
		if( getcustom('supply_yongsheng')){
            if($order['issource'] == 1 && $order['source'] == 'supply_yongsheng'){
            	return json(['status'=>0,'msg'=>'该订单不支持手动改为已支付']);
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
        if( getcustom('supply_qidingdong')){
            if($order['issource'] == 1 && $order['source_source'] == 'supply_qidingdong'){
            	return json(['status'=>0,'msg'=>'该订单不支持手动改为已支付']);
            }
        }
		Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['status'=>1,'paytime'=>time(),'paytype'=>'后台支付']);
		Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',aid)->update(['status'=>1]);
		//奖励积分
		if($order['givescore'] > 0){
			\app\common\Member::addscore(aid,$order['mid'],$order['givescore'],'购买产品奖励'.t('积分'));
		}
		\app\common\System::plog('积分商城订单改为已支付'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//发货
	public function sendExpress(){
		$orderid = input('post.orderid/d');
		$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
		if(!$order){
			return json(['status'=>0,'msg'=>'订单不存在']);
		}
		if( getcustom('supply_yongsheng')){
            if($order['issource'] == 1 && $order['source'] == 'supply_yongsheng'){
            	return json(['status'=>0,'msg'=>'该订单不允许发货']);
            }
        }
        if( getcustom('supply_qidingdong')){
            if($order['issource'] == 1 && $order['source_source'] == 'supply_qidingdong'){
            	return json(['status'=>0,'msg'=>'该订单不允许发货']);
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
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if($order['freight_type']==10){
			$pic = input('post.pic');
			$fhname = input('post.fhname');
			$fhaddress = input('post.fhaddress');
			$shname = input('post.shname');
			$shaddress = input('post.shaddress');
			$remark = input('post.remark');
			$data = [];
			$data['aid'] = aid;
			$data['pic'] = $pic;
			$data['fhname'] = $fhname;
			$data['fhaddress'] = $fhaddress;
			$data['shname'] = $shname;
			$data['shaddress'] = $shaddress;
			$data['remark'] = $remark;
			$data['createtime'] = time();
			$id = Db::name('freight_type10_record')->insertGetId($data);
			$express_com = '货运托运';
			$express_no = $id;
		}else{
			$express_com = input('post.express_com');
			$express_no = input('post.express_no');
			if(empty($express_no)){
				return json(['status'=>0,'msg'=>'请填写单号']);
			}
		}
		if($order['status']!=1){ //修改物流信息
			Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['express_com'=>$express_com,'express_no'=>$express_no]);
			return json(['status'=>1,'msg'=>'操作成功']);
		}

		Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['express_com'=>$express_com,'express_no'=>$express_no,'send_time'=>time(),'status'=>2]);
		Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',aid)->update(['status'=>2]);

		if(getcustom('extend_supply_center')){
            //标记选品中心订单状态
            if($order['source'] == 'supply_center'){
                Db::name('supply_center_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->update(['send_time'=>time(),'status'=>2]);
            }
        }

        //发货信息录入 微信小程序+微信支付
        if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
            \app\common\Order::wxShipping($order['aid'],$order,'scoreshop',['express_com'=>$express_com,'express_no'=>$express_no]);
        }
		
		//订单发货通知
		$tmplcontent = [];
		$tmplcontent['first'] = '您的订单已发货';
		$tmplcontent['remark'] = '请点击查看详情~';
		$tmplcontent['keyword1'] = $order['title'];
		$tmplcontent['keyword2'] = $express_com;
		$tmplcontent['keyword3'] = $express_no;
		$tmplcontent['keyword4'] = $order['linkman'].' '.$order['tel'];
        $tmplcontentNew = [];
        $tmplcontentNew['thing4'] = $order['title'];//商品名称
        $tmplcontentNew['thing13'] = $express_com;//快递公司
        $tmplcontentNew['character_string14'] = $express_no;//快递单号
        $tmplcontentNew['thing16'] = $order['linkman'].' '.$order['tel'];//收货人
		\app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_orderfahuo',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['thing2'] = $order['title'];
		$tmplcontent['thing7'] = $express_com;
		$tmplcontent['character_string4'] = $express_no;
		$tmplcontent['thing11'] = $order['address'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['thing29'] = $order['title'];
		$tmplcontentnew['thing1'] = $express_com;
		$tmplcontentnew['character_string2'] = $express_no;
		$tmplcontentnew['thing9'] = $order['address'];
		\app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_orderfahuo',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

		//短信通知
		$member = Db::name('member')->where('id',$order['mid'])->find();
		if($member['tel']){
			$tel = $member['tel'];
		}else{
			$tel = $order['tel'];
		}
		$rs = \app\common\Sms::send(aid,$tel,'tmpl_orderfahuo',['ordernum'=>$order['ordernum'],'express_com'=>$express_com,'express_no'=>$express_no]);
		
		\app\common\System::plog('积分商城订单发货'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//配送
	public function peisong(){
		$orderid = input('post.orderid/d');
		$psid = input('post.psid/d');
		
		$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
		if(!$order){
			return json(['status'=>0,'msg'=>'订单不存在']);
		}
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
		$psorderdata = [];
		$psorderdata['aid'] = aid;
		$psorderdata['psid'] = $psid;
		$psorderdata['orderid'] = $order['id'];
		$psorderdata['ordernum'] = $order['ordernum'];
		$psorderdata['createtime'] = time();
		$psorderdata['status'] = 0;
		$psorderdata['type'] = 'scoreshop_order';
		$psorderdata['ticheng'] = Db::name('peisong_set')->where('aid',aid)->value('ticheng');
		$psorderid = Db::name('peisong_order')->insertGetId($psorderdata);
		Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['express_com'=>'商家配送','express_no'=>$psorderid,'send_time'=>time(),'status'=>2]);
		Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',aid)->update(['status'=>2]);

		if(getcustom('extend_supply_center')){
            //标记选品中心订单状态
            if($order['source'] == 'supply_center'){
                Db::name('supply_center_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->update(['send_time'=>time(),'status'=>2]);
            }
        }

        //发货信息录入 微信小程序+微信支付
        if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
            \app\common\Order::wxShipping($order['aid'],$order,'scoreshop');
        }

		//新配送订单通知
		$psmid = Db::name('peisong_user')->where('id',$psid)->value('mid');
		$tmplcontent = [];
		$tmplcontent['first'] = '您有新的订单待配送，请及时配送';
		$tmplcontent['remark'] = '请点击查看详情~';
		$tmplcontent['keyword1'] = $order['linkman'];
		$tmplcontent['keyword2'] = $order['tel'];
		$tmplcontent['keyword3'] = $order['area'] .' '. $order['address'];
		$tmplcontent['keyword4'] = $order['title'];
		$tmplcontent['keyword5'] = date('Y-m-d H:i',$order['paytime']);
        if($order['bid']>0){
            $business = Db::name('business')->field('name,address,tel,logo,longitude,latitude')->where('id',$order['bid'])->find();
        }else{
            $business = getAdminSet(aid, 'name,address,tel,logo,longitude,latitude');
        }
        $tempconNew = [];
        $tempconNew['character_string1'] = $order['ordernum'];//订单编号
        $tempconNew['thing16'] = $business['name'];//门店名称
        $tempconNew['thing8'] = $order['title'];//商品名称
        $tempconNew['thing5'] = $order['address']?$order['address']:'无';//客户地址
        $tempconNew['time2'] = date('Y-m-d H:i',$order['paytime']);//订单时间
		\app\common\Wechat::sendtmpl(aid,$psmid,'tmpl_peisongorder',$tmplcontent,m_url('pages/peisong/orderlist'),$tempconNew);
		
		//订单发货通知
		$tmplcontent = [];
		$tmplcontent['first'] = '您的订单已分派配送人员进行配送';
		$tmplcontent['remark'] = '请点击查看详情~';
		$tmplcontent['keyword1'] = $order['title'];
		$tmplcontent['keyword2'] = '商家配送';
		$tmplcontent['keyword3'] = '';
		$tmplcontent['keyword4'] = $order['linkman'].' '.$order['tel'];
        $tmplcontentNew = [];
        $tmplcontentNew['thing4'] = $order['title'];//商品名称
        $tmplcontentNew['thing13'] = '商家配送';//快递公司
        $tmplcontentNew['character_string14'] = '';//快递单号
        $tmplcontentNew['thing16'] = $order['linkman'].' '.$order['tel'];//收货人
		\app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_orderfahuo',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['thing2'] = $order['title'];
		$tmplcontent['thing7'] = '商家配送';
		$tmplcontent['character_string4'] = '';
		$tmplcontent['thing11'] = $order['address'];
		
		$tmplcontentnew = [];
		$tmplcontentnew['thing29'] = $order['title'];
		$tmplcontentnew['thing1'] = '商家配送';
		$tmplcontentnew['character_string2'] = '';
		$tmplcontentnew['thing9'] = $order['address'];
		\app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_orderfahuo',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

		//短信通知
		$member = Db::name('member')->where('id',$order['mid'])->find();
		if($member['tel']){
			$tel = $member['tel'];
		}else{
			$tel = $order['tel'];
		}
		$rs = \app\common\Sms::send(aid,$tel,'tmpl_orderfahuo',['ordernum'=>$order['ordernum'],'express_com'=>'商家配送','express_no'=>'']);
		\app\common\System::plog('积分商城订单配送'.$orderid.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//批量发货
	public function plfh(){
		$express_com = input('post.plfh_express');
		$file = input('post.plfh_file');
		$exceldata = $this->import_excel($file);
		//dump($exceldata);
		// $countnum = count($exceldata);
		$countnum = 0;
		$successnum = 0;
		$errornum = 0;
		if(getcustom('admin_user_business_range')){
			$limitbids = [];
        }
		foreach($exceldata as $v){
			$ordernum = trim($v[0]); 
			//$express_com = $v[1];
			//$express_no = $v[2];
			$express_no = $v[1];
			if(!$ordernum || !$express_no){
				continue;
			}
			$countnum++;
			
			$order = Db::name('scoreshop_order')->where('aid',aid)->where('ordernum',$ordernum)->find();
			if(!$order || $order['status'] != 1 && $order['status'] != 2){
				$errornum++;
				continue;
			}
			if(bid != 0 && $order['bid']!=bid){
				$errornum++;
				continue;
			}
			if( getcustom('supply_yongsheng')){
	            if($order['issource'] == 1 && $order['source'] == 'supply_yongsheng'){
	                continue;
	            }
	        }
	        if(getcustom('admin_user_business_range')){
	            if(bid == 0 && $order['bid']!= 0){
	                //管理商户范围
	                if(!$limitbids) $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	                if($limitbids && !in_array($order['bid'],$limitbids)) continue;
	            }
	        }
	        if( getcustom('supply_qidingdong')){
	            if($order['issource'] == 1 && $order['source_source'] == 'supply_qidingdong'){
	                continue;
	            }
	        }
			$orderid = $order['id'];
			Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['express_com'=>$express_com,'express_no'=>$express_no,'send_time'=>time(),'status'=>2]);
			Db::name('scoreshop_order_goods')->where('orderid',$orderid)->where('aid',aid)->update(['status'=>2]);

			if(getcustom('extend_supply_center')){
	            //标记选品中心订单状态
	            if($order['source'] == 'supply_center'){
	                Db::name('supply_center_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->update(['send_time'=>time(),'status'=>2]);
	            }
	        }
            //发货信息录入 微信小程序+微信支付
            if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
                \app\common\Order::wxShipping($order['aid'],$order,'scoreshop',['express_com'=>$express_com,'express_no'=>$express_no]);
            }
			
			//订单发货通知
			$tmplcontent = [];
			$tmplcontent['first'] = '您的订单已发货';
			$tmplcontent['remark'] = '请点击查看详情~';
			$tmplcontent['keyword1'] = $order['title'];
			$tmplcontent['keyword2'] = $express_com;
			$tmplcontent['keyword3'] = $express_no;
			$tmplcontent['keyword4'] = $order['linkman'].' '.$order['tel'];
            $tmplcontentNew = [];
            $tmplcontentNew['thing4'] = $order['title'];//商品名称
            $tmplcontentNew['thing13'] = $express_com;//快递公司
            $tmplcontentNew['character_string14'] = $express_no;//快递单号
            $tmplcontentNew['thing16'] = $order['linkman'].' '.$order['tel'];//收货人
			\app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_orderfahuo',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
			//订阅消息
			$tmplcontent = [];
			$tmplcontent['thing2'] = $order['title'];
			$tmplcontent['thing7'] = $express_com;
			$tmplcontent['character_string4'] = $express_no;
			$tmplcontent['thing11'] = $order['address'];
			
			$tmplcontentnew = [];
			$tmplcontentnew['thing29'] = $order['title'];
			$tmplcontentnew['thing1'] = $express_com;
			$tmplcontentnew['character_string2'] = $express_no;
			$tmplcontentnew['thing9'] = $order['address'];
			\app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_orderfahuo',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

			//短信通知
			$member = Db::name('member')->where('id',$order['mid'])->find();
			if($member['tel']){
				$tel = $member['tel'];
			}else{
				$tel = $order['tel'];
			}
			$rs = \app\common\Sms::send(aid,$tel,'tmpl_orderfahuo',['ordernum'=>$order['ordernum'],'express_com'=>$express_com,'express_no'=>$express_no]);
			$successnum++;
		}
		\app\common\System::plog('积分商城订单批量发货');
		return json(['status'=>1,'msg'=>'共导入 '.$countnum.' 条数据，成功发货 '.$successnum.' 条，失败 '.$errornum.' 条']);
	}
	//查物流
	public function getExpress(){
		$orderid = input('post.orderid/d');
		$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
		if($order['freight_type'] == '10'){
			$data = Db::name('freight_type10_record')->where('id',$order['express_no'])->find();
			return json(['status'=>1,'data'=>$data]);
		}

		$list2 = [];
		if(getcustom('supply_yongsheng')){
        	if($order['source'] == 'supply_yongsheng' && $order['issource']){
        		$list2 = \app\custom\SupplyYongsheng::dealexpress($order,'scoreshop');
        		if($list2) return json(['status'=>1,'data'=>[],'data2'=>$list2]);
        	}
        }

		if($order['express_com'] == '顺丰速运' || $order['express_com'] == '中通快递'){
			$totel = $order['tel'];
			$order['express_no'] = $order['express_no'].":".substr($totel,-4);
		}

		//物流名称是否存在 0: 不存在 1：存在（默认） 2：相似存在
		$hasexpress = 1;
		$source_source = $order['source_source']??'';
		$expressData = array_keys(express_data());

		$list =[];
		$order['express_content'] = $order['express_content']??'';
		$order['express_type'] = $order['express_content']??'';
		if($order['express_content']) {
		    $expressArr = json_decode($order['express_content'],true);
		    foreach ($expressArr as $item) {

		    	if($source_source == 'supply_qidingdong'){
					//查询快递信息
					$express_com = Db::name('supply_qidingdong_freight')->where('name',$item['express_com'])->value('express_com');
					if($express_com && !empty($express_com)){
						$item['express_com'] = $express_com;
					}
				}

                if($item['express_com'] == '顺丰速运' || $item['express_com'] == '中通快递'){
                    $totel = $order['tel'];
                    $item['express_no'] = $item['express_no'].":".substr($totel,-4);
                }
				if($item['express_ogids']){
					$oglist = Db::name('scoreshop_order_goods')->where('aid',aid)->where('id','in',$item['express_ogids'])->select()->toArray();
				}else{
					$oglist = [];
				}

                $list[] = [
                    'express_no' => $item['express_no'],
                    'express_com' => $item['express_com'],
                    'express_data' => \app\common\Common::getwuliu($item['express_no'],$item['express_com'],$order['express_type'], aid),
					'oglist'=>$oglist,
                ];
            }
        } else {
        	if($order['express_ogids'] && !empty($order['express_ogids'])){
				$oglist = Db::name('scoreshop_order_goods')->where('aid',aid)->where('id','in',$order['express_ogids'])->select()->toArray();
			}else{
				$oglist = [];
			}

			if(!empty($order['express_no'])){
				if($source_source == 'supply_qidingdong'){
					//查询快递信息
					$express_com = Db::name('supply_qidingdong_freight')->where('name',$order['express_com'])->value('express_com');
					if($express_com && !empty($express_com)){
						$order['express_com'] = $express_com;
						if($order['express_com'] == '顺丰速运' || $order['express_com'] == '中通快递'){
							$totel = $order['tel'];
							$order['express_no'] = $order['express_no'].":".substr($totel,-4);
						}
					}
				}
				$list[] = [
	                'express_no' => $order['express_no'],
	                'express_com' => $order['express_com'],
	                'express_data' => \app\common\Common::getwuliu($order['express_no'],$order['express_com'],$order['express_type'], aid),
					'oglist'=>$oglist,
	            ];
				//$list = \app\common\Common::getwuliu($order['express_no'],$order['express_com'], '', aid);
			}
		}
		$list2 = [];
		if(getcustom('supply_yongsheng')){
        	if($order['source'] == 'supply_yongsheng' && $order['issource']){
        		$list2 = \app\custom\SupplyYongsheng::dealexpress($order,'scoreshop');
        	}
        }
		return json(['status'=>1,'data'=>$list,'data2'=>$list2]);
	}
	//退款审核
	public function refundCheck(){
		$orderid = input('post.orderid/d');
		$st = input('post.st/d');
		$remark = input('post.remark');
		$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
		if(!$order){
			return json(['status'=>0,'msg'=>'订单不存在']);
		}
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
        if(getcustom('supply_qidingdong')){
            if($order['issource'] && $order['source_source'] == 'supply_qidingdong'){
                return json(['status'=>0,'msg'=>'该商品订单暂不支持此操作']);
            }
        }
        if($st==2){
			$refundnopass = \app\model\ScoreshopOrder::refundnopass(aid,$orderid,$order,$remark);
			return json($refundnopass);
		}elseif($st == 1){
			if($order['status']!=1 && $order['status']!=2){
				return json(['status'=>0,'msg'=>'该订单状态不允许退款']);
			}
			//查询快递鸟配送单
			if($order['freight_type'] == 2){
				$kdniao_order_status = Db::name('kdniao_express_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('aid',aid)->where('bid',$order['bid'])->where('order_method','create')->value('order_status');
				if($kdniao_order_status && $kdniao_order_status < 300){
					$kdn_msg = '请前往扩展-同城配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
					if ($order['bid'] > 0){
						if(!getcustom('express_maiyatian') && !getcustom('express_tongcheng_business') && !getcustom('wx_express_intracity')){
							$kdn_msg = '请前往扩展-快递鸟配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
						}
					}
					return json(['status'=>0,'msg'=>$kdn_msg]);
				}
			}

            $refundpass = \app\model\ScoreshopOrder::refundpass(aid,$orderid,$order,$remark);
			return json($refundpass);
		}
	}
	
	//退款
	public function refund(){
		$orderid = input('post.orderid/d');
		$reason = input('post.reason');
		$order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
		if(!$order){
			return json(['status'=>0,'msg'=>'订单不存在']);
		}
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
		$res =\app\model\ScoreshopOrder::refund(aid,bid,$order,$orderid,$reason);
    	if(!$res) return json(['status'=>0,'msg'=>'退款失败']);
        return json($res);
	}
    //核销并确认收货
    function orderHexiao(){
        $post = input('post.');
        $orderid = intval($post['orderid']);
        $order = Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->find();
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
        if(!$order || !in_array($order['status'], [1,2]) || $order['freight_type'] != 1){
            return json(['status'=>0,'msg'=>'订单状态不符合核销收货要求']);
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
        try {
            Db::startTrans();
            $data = array();
            $data['aid'] = aid;
            $data['bid'] = $order['bid'];
            $data['uid'] = $this->uid;
            $data['mid'] = $order['mid'];
            $data['orderid'] = $order['id'];
            $data['ordernum'] = $order['ordernum'];
            $data['title'] = $order['title'];
            $data['type'] = 'scoreshop';
            $data['createtime'] = time();
            $data['remark'] = '核销员['.$this->user['un'].']核销';
            $data['mdid']   = empty($this->user['mdid'])?0:$this->user['mdid'];
            Db::name('hexiao_order')->insert($data);

            $rs = \app\common\Order::collect($order, 'scoreshop', $this->user['mid']);
            if($rs['status']==0) return $rs;
            Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['status'=>3,'collect_time'=>time(),'collect_source'=>4,'collect_operator'=>defined('uid') ? uid : 0]);
            Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$orderid)->update(['status'=>3,'endtime'=>time()]);
            \app\common\Member::uplv(aid,$order['mid']);
            //发货信息录入 微信小程序+微信支付
            if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
                \app\common\Order::wxShipping($order['aid'],$order,'scoreshop');
            }

            if(getcustom('scoreshop_mendian_hexiao_givemoney') && $order['mdid'] && !getcustom('mendian_usercenter')){
                $mendian = Db::name('mendian')->where('aid',aid)->where('id',$order['mdid'])->find();
                if($mendian){
                    $givemoney = 0;
                    $commission_to_money = 0;
                    $oglist = Db::name('scoreshop_order_goods')->where(['aid'=>aid,'orderid'=>$order['id']])->select()->toArray();
                    if($oglist){
                        foreach ($oglist as $og){
                        	$totalprice = $og['totalmoney'];
                        	if(getcustom('mendian_hexiao_givemoney_price')){
                        		$hexiao_price = $this->adminSet['hexiao_price'];
                        		if($hexiao_price){
                        			$totalprice = $og['totalmoney'];
                        		}
                            }
                            $pro = Db::name('scoreshop_product')->where('aid',aid)->where('id',$og['proid'])->find();
                            if(!is_null($pro['hexiaogivepercent']) || !is_null($pro['hexiaogivemoney'])){
                                $givemoney += $pro['hexiaogivepercent'] * 0.01 * $totalprice + $pro['hexiaogivemoney']*$og['num'];
                                if(getcustom('mendian_hexiao_commission_to_money') && $pro['commission_to_money']){
                                    $commission_to_money += $pro['hexiaogivepercent'] * 0.01 * $og['totalmoney'] + $pro['hexiaogivemoney']*$og['num'];
                                }
                            }else{
                                $givemoney += $mendian['hexiaogivepercent'] * 0.01 * $totalprice + $mendian['hexiaogivemoney'];
                                if(getcustom('mendian_hexiao_commission_to_money') && $mendian['commission_to_money']){
                                    $commission_to_money += $mendian['hexiaogivepercent'] * 0.01 * $og['totalmoney'] + $mendian['hexiaogivemoney'];
                                }
                            }
                        }
                    }
                    if($givemoney > 0){
                        if(getcustom('mendian_hexiao_commission_to_money') && $commission_to_money > 0){
                            \app\common\Member::addmoney(aid,$this->user['mid'],$commission_to_money,'核销订单'.$order['ordernum']);
                            $givemoney -= $commission_to_money;
                        }
                        if($givemoney > 0){
                            \app\common\Mendian::addmoney(aid,$mendian['id'],$givemoney,'核销订单'.$order['ordernum']);
                        }
                    }
                    if(getcustom('business_platform_auth')){
                        if($mendian['bid']>0 && $order['bid']!=$mendian['bid']){
                            $business = Db::name('business')->where('aid',aid)->where('id',$mendian['bid'])->find();
                            if($business['isplatform_auth']==1){
                                \app\common\Business::addmoney(aid,$mendian['bid'],$givemoney,$mendian['name'].'核销平台商品 订单号：'.$order['ordernum']);
                            }
                        }
                    }
                }
            }
            Db::commit();
            \app\common\System::plog('积分商城订单核销确认收货'.$orderid.'，订单号：'.$order['ordernum']);
            return json(['status'=>1,'msg'=>'核销成功']);
        } catch (\Exception $e) {
            Log::write([
                'file' => __FILE__ . ' L' . __LINE__,
                'function' => __FUNCTION__,
                'error' => $e->getMessage(),
            ]);
            Db::rollback();
            return json(['status'=>0,'msg'=>'系统繁忙','error'=>$e->getMessage()]);
        }
    }
	function orderCollect(){ //确认收货
		$post = input('post.');
		$orderid = intval($post['orderid']);
		$order = Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->find();
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }
		if(!$order || ($order['status']!=2)){
			$return = ['status'=>0,'msg'=>'订单状态不符合收货要求'];
		}else{
            $rs = \app\common\Order::collect($order, 'scoreshop', $this->user['mid']);
            if($rs['status']==0) return $rs;
			Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['status'=>3,'collect_time'=>time(),'collect_source'=>2,'collect_operator'=>defined('uid') ? uid : 0]);
			Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$orderid)->update(['status'=>3,'endtime'=>time()]);
			\app\common\Member::uplv(aid,$order['mid']);
			\app\common\System::plog('积分商城订单确认收货'.$orderid.'，订单号：'.$order['ordernum']);
			$return = ['status'=>1,'msg'=>'确认收货成功'];
		}
		return json($return);
	}
	//打印小票
    public function wifiprint(){
        $id = input('post.id/d');
        $rs = \app\common\Wifiprint::print(aid,'scoreshop',$id,0);
        return json($rs);
    }
	//删除
	public function del(){
		$id = input('post.id/d');
		$order = Db::name('scoreshop_order')->where('id',$id)->where('aid',aid)->find();
		if(!$order){
			return json(['status'=>0,'msg'=>'订单不存在']);
		}
		if(bid != 0 && $order['bid']!=bid) showmsg('无权限操作');
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $order['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($order['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }

        \app\common\Order::order_close_done(aid,$id,'scoreshop');
		if(bid == 0){
			Db::name('scoreshop_order')->where('aid',aid)->where('id',$id)->delete();
			Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$id)->delete();
		}else{
			Db::name('scoreshop_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->delete();
			Db::name('scoreshop_order_goods')->where('aid',aid)->where('bid',bid)->where('orderid',$id)->delete();
		}
		\app\common\System::plog('积分商城订单删除'.$id.'，订单号：'.$order['ordernum']);
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//编辑
	public function edit(){
		$orderid = input('param.id/d');
		$info = Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->find();
		if(!$info){
			return json(['status'=>0,'msg'=>'订单不存在']);
		}
		if(bid != 0 && $info['bid']!=bid) showmsg('无权限操作');
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $info['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($info['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }

		$order_goods = Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$orderid)->select()->toArray();
		foreach($order_goods as $k=>$v){
			$order_goods[$k]['lvprice'] = Db::name('scoreshop_product')->where('id',$v['proid'])->value('lvprice'); //是否开启会员价
		}
		$member = Db::name('member')->where('id',$info['mid'])->find();
		$userlevel = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
		if($userlevel && $userlevel['discount']>0 && $userlevel['discount']<10){
			$discount = $userlevel['discount']*0.1; //会员折扣
		}else{
			$discount = 1;
		}

		if(request()->isAjax()){
			if(getcustom('supply_yongsheng')){
	            if($info['issource'] == 1 && $info['source'] == 'supply_yongsheng'){
	            	return $this->json(['status'=>0,'msg'=>'该订单不支持修改']);
	            }
	        }
	        if(getcustom('supply_qidingdong')){
	            if($info['issource'] == 1 && $info['source_source'] == 'supply_qidingdong'){
	            	return $this->json(['status'=>0,'msg'=>'该订单不支持修改']);
	            }
	        }
			$postinfo = input('post.info/a');
			Db::name('scoreshop_order')->where('id',$orderid)->update($postinfo);
			$order = Db::name('scoreshop_order')->where('id',$orderid)->find();
			$goods_id = input('post.goods_id/a');
			$goods_ggname = input('post.goods_ggname/a');
			$goods_sell_price = input('post.goods_sell_price/a');
			$goods_num = input('post.goods_num/a');
			foreach($goods_id as $k=>$ogid){
				$oginfo = Db::name('scoreshop_order_goods')->where('id',$ogid)->find();
				$ogdata = [];
				$ogdata['ggname'] = $goods_ggname[$k];
				$ogdata['sell_price'] = $goods_sell_price[$k];
				$ogdata['num'] = $goods_num[$k];
				$ogdata['totalprice'] = $ogdata['sell_price'] * $ogdata['num'];
				
				$product = Db::name('scoreshop_product')->where('id',$oginfo['proid'])->find();
				$ogtotalprice = $ogdata['totalprice'];
				$commissiontype = $this->adminSet['commissiontype'];
				if($commissiontype == 1){
					$allgoodsprice = $order['goodsprice'] - $order['disprice'];
					$couponmoney = $order['couponmoney'];
					$scoredk = $order['scoredk'];
					$disprice = 0;
					$ogcouponmoney = 0;
					$ogscoredk = 0;
					if($product['lvprice']==0 && $userlevel && $userlevel['discount']>0 && $userlevel['discount']<10){ //未开启会员价
						$disprice = $ogtotalprice * (1 - $userlevel['discount'] * 0.1);
						$ogtotalprice = $ogtotalprice - $disprice;
					}
					if($couponmoney){
						$ogcouponmoney = $ogtotalprice / $allgoodsprice * $couponmoney;
					}
					if($scoredk){
						$ogscoredk = $ogtotalprice / $allgoodsprice * $scoredk;
					}
					$ogtotalprice = round($ogtotalprice - $ogcouponmoney - $ogscoredk,2);
					if($ogtotalprice < 0) $ogtotalprice = 0;
				}
				$agleveldata = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
				
				if($product['commissionset']!=-1){
					if($member['pid']){
						$parent1 = Db::name('member')->where('aid',aid)->where('id',$member['pid'])->find();
						
						if($parent1){
							$agleveldata1 = Db::name('member_level')->where('aid',aid)->where('id',$parent1['levelid'])->find();
							if($agleveldata1['can_agent']!=0){
								$ogdata['parent1'] = $parent1['id'];
							}
						}
						//return json(['status'=>0,'msg'=>'11','data'=>$parent1,'data2'=>$agleveldata1]);
					}
					if($parent1['pid']){
						$parent2 = Db::name('member')->where('aid',aid)->where('id',$parent1['pid'])->find();
						if($parent2){
							$agleveldata2 = Db::name('member_level')->where('aid',aid)->where('id',$parent2['levelid'])->find();
							if($agleveldata2['can_agent']>1){
								$ogdata['parent2'] = $parent2['id'];
							}
						}
					}
					if($parent2['pid']){
					}
					if($product['commissionset']==1){//按比例
						$commissiondata = json_decode($product['commissiondata1'],true);
						if($commissiondata){
							$ogdata['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $ogtotalprice * 0.01;
							$ogdata['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $ogtotalprice * 0.01;
						}
					}elseif($product['commissionset']==2){//按固定金额
						$commissiondata = json_decode($product['commissiondata2'],true);
						if($commissiondata){
							$ogdata['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $ogdata['num'];
							$ogdata['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $ogdata['num'];
						}
					}else{
						$ogdata['parent1commission'] = $agleveldata1['commission1'] * $ogtotalprice * 0.01;
						$ogdata['parent2commission'] = $agleveldata2['commission2'] * $ogtotalprice * 0.01;
					}
				}

				Db::name('scoreshop_order_goods')->where('aid',aid)->where('id',$ogid)->update($ogdata);
			}
			
			$newordernum = date('ymdHis').rand(100000,999999);
			Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->update(['ordernum'=>$newordernum]);
			Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$orderid)->update(['ordernum'=>$newordernum]);
			\app\common\System::plog('积分商城订单编辑'.$orderid.'，订单号：'.$order['ordernum']);
			return json(['status'=>1,'msg'=>'修改成功']);
		}
		View::assign('info',$info);
		View::assign('order_goods',$order_goods);
		View::assign('discount',$discount);
		View::assign('express_data',express_data(['aid'=>aid,'bid'=>bid]));
		return View::fetch();
	}
	//送货单
	public function shd(){
		$set = getAdminSet(aid, '');
		$orderid = input('param.id/d');
		$info = Db::name('scoreshop_order')->where('aid',aid)->where('id',$orderid)->find();
		if(!$info){
			return json(['status'=>0,'msg'=>'订单不存在']);
		}
		if(getcustom('business_scoreshop')){
			$bname = Db::name('business')->where('id',$info['bid'])->value('name');
			if($bname){
				$set['name'] = $bname;
			}
			
		}
		
		if(bid != 0 && $info['bid']!=bid) showmsg('无权限操作');		
		if(getcustom('admin_user_business_range')){
            if(bid == 0 && $info['bid']!= 0){
                //管理商户范围
                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
                if($limitbids){
                    if(!in_array($info['bid'],$limitbids)) return json(['status'=>0,'msg'=>'无可操作的商品订单']);
                }
            }
        }

		$order_goods = Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$orderid)->select()->toArray();
		
		
		$member = Db::name('member')->where('id',$info['mid'])->find();
		$userlevel = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
		if($userlevel && $userlevel['discount']>0 && $userlevel['discount']<10){
			$discount = $userlevel['discount']*0.1; //会员折扣
		}else{
			$discount = 1;
		}

        $field = 'shipping_pagetitle,shipping_pagenum,shipping_linenum';
        if(bid > 0){
            $sysset = Db::name('business')->where('id', bid)->field($field)->find();
        } else {
            $sysset = getShopSet(aid,$field);
        }
		$order_goods2 = [];
		$order_goods2[] = ['type'=>'yf'];
        $order_goods2[] = ['type'=>'totalscore'];
		$order_goods2[] = ['type'=>'totalprice'];
		$order_goods2[] = ['type'=>'totalprice2'];
        $order_goods3 = \app\common\Order::shdLinenum($order_goods,$sysset['shipping_pagenum'],$order_goods2);
		$info['totalprice2'] = num_to_rmb($info['totalprice']);
		View::assign('set',$set);
		View::assign('info',$info);
		View::assign('order_goods3',$order_goods3);
		View::assign('discount',$discount);
		View::assign('express_data',express_data(['aid'=>aid,'bid'=>bid]));
        View::assign('sysset',$sysset);
        View::assign('count',count($order_goods3));
		return View::fetch();
	}
	//订单统计
	public function tongji(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'totalprice desc';
			}
			$where = [];
			$where[] = ['og.aid','=',aid];
			$where[] = ['og.bid','=',bid];
			$where[] = ['og.status','in','1,2,3'];
			if($this->mdid){
				$where[] = ['mdid','=',$this->mdid];
			}
			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['og.createtime','>=',strtotime($ctime[0])];
				$where[] = ['og.createtime','<',strtotime($ctime[1]) + 86400];
			}
			if(input('param.paytime') ){
				$ctime = explode(' ~ ',input('param.paytime'));
				$where[] = ['scoreshop_order.paytime','>=',strtotime($ctime[0])];
				$where[] = ['scoreshop_order.paytime','<',strtotime($ctime[1]) + 86400];
			}
			if(input('param.proname')){
				$where[] = ['og.name','like','%'.input('param.proname').'%'];
			}
			if(input('param.cid')){
				$where[] = ['og.cid','=',input('param.cid')];
			}
			if(input('param.type')==2){
				$count = 0 + Db::name('scoreshop_order_goods')->alias('og')->join('scoreshop_order','scoreshop_order.id=og.orderid')->field('og.proid,og.name,sum(og.num) num,sum(og.money_price) totalprice')->where($where)->group('ggid')->count();
				$list = Db::name('scoreshop_order_goods')->alias('og')->join('scoreshop_order','scoreshop_order.id=og.orderid')->field('MAX(og.name) name,MAX(og.pic) pic,MAX(og.ggname) ggname,sum(og.num) num,sum(og.money_price) totalprice,sum(og.money_price)/sum(og.num) as avgprice')->where($where)->group('ggid')->page($page,$limit)->order($order)->select()->toArray();
			}else{
				$count = 0 + Db::name('scoreshop_order_goods')->alias('og')->join('scoreshop_order','scoreshop_order.id=og.orderid')->field('og.proid,og.name,sum(og.num) num,sum(og.money_price) totalprice')->where($where)->group('proid')->count();
				$list = Db::name('scoreshop_order_goods')->alias('og')->join('scoreshop_order','scoreshop_order.id=og.orderid')->field('MAX(og.name) name,MAX(og.pic) pic,MAX(og.ggname) ggname,sum(og.num) num,sum(og.money_price) totalprice,sum(og.money_price)/sum(og.num) as avgprice')->where($where)->group('proid')->page($page,$limit)->order($order)->select()->toArray();
			}
			foreach($list as $k=>$v){
				$list[$k]['ph'] = ($k+1) + ($page-1)*$limit;
				$list[$k]['avgprice'] = number_format($v['avgprice'],2,'.','');
			}

			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list]);
		}
		return View::fetch();
	}
	//导出
	public function tjexcel(){
		set_time_limit(0);
		ini_set('memory_limit', '2000M');
		if(input('param.field') && input('param.order')){
			$order = input('param.field').' '.input('param.order');
		}else{
			$order = 'totalprice desc';
		}
		$where = [];
		$where[] = ['og.aid','=',aid];
		$where[] = ['og.bid','=',bid];
		$where[] = ['og.status','in','1,2,3'];
		if($this->mdid){
			$where[] = ['mdid','=',$this->mdid];
		}
		if(input('param.ctime') ){
			$ctime = explode(' ~ ',input('param.ctime'));
			$where[] = ['og.createtime','>=',strtotime($ctime[0])];
			$where[] = ['og.createtime','<',strtotime($ctime[1]) + 86400];
		}
		if(input('param.paytime') ){
			$ctime = explode(' ~ ',input('param.paytime'));
			$where[] = ['scoreshop_order.paytime','>=',strtotime($ctime[0])];
			$where[] = ['scoreshop_order.paytime','<',strtotime($ctime[1]) + 86400];
		}
		if(input('param.proname')){
			$where[] = ['og.name','like','%'.input('param.proname').'%'];
		}
		if(input('param.cid')){
			$where[] = ['og.cid','=',input('param.cid')];
		}
		if(input('param.type')==2){
			$list = Db::name('scoreshop_order_goods')->alias('og')->join('scoreshop_order','scoreshop_order.id=og.orderid')->field('MAX(og.name) name,MAX(og.pic) pic,MAX(og.ggname) ggname,sum(og.num) num,sum(og.totalprice) totalprice,sum(og.totalprice)/sum(og.num) as avgprice')->where($where)->group('ggid')->order($order)->select()->toArray();
		}else{
			$list = Db::name('scoreshop_order_goods')->alias('og')->join('scoreshop_order','scoreshop_order.id=og.orderid')->field('MAX(og.name) name,MAX(og.pic) pic,MAX(og.ggname) ggname,sum(og.num) num,sum(og.totalprice) totalprice,sum(og.totalprice)/sum(og.num) as avgprice')->where($where)->group('proid')->order($order)->select()->toArray();
		}
		foreach($list as $k=>$v){
			$list[$k]['ph'] = ($k+1);
			$list[$k]['avgprice'] = number_format($v['avgprice'],2,'.','');
		}
		if(input('param.type')==2){
			$title = array('排名','商品名称','商品规格','销售数量','销售金额','平均单价');
			$data = [];
			foreach($list as $k=>$vo){
				$data[] = [
					$vo['ph'],
					$vo['name'],
					$vo['ggname'],
					$vo['num'],
					$vo['totalprice'],
					$vo['avgprice'],
				]; 
			}
		}else{
			$title = array('排名','商品名称','销售数量','销售金额','平均单价');
			$data = [];
			foreach($list as $k=>$vo){
				$data[] = [
					$vo['ph'],
					$vo['name'],
					$vo['num'],
					$vo['totalprice'],
					$vo['avgprice'],
				]; 
			}
		}
		$this->export_excel($title,$data);
	}
	
	//红包记录
    public function hongbaoRecord(){
        if(getcustom('scoreshop_wx_hongbao')){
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
                $where[] = ['type','=',1];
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
                }else{
                    $where[] = ['bid','=',bid];
                }
                if($this->mdid){
                    $where[] = ['mdid','=',$this->mdid];
                }
                if(input('?param.ogid')){
                    if(input('param.ogid')==''){
    
                    }else{
                        $ids = Db::name('scoreshop_order_goods')->where('id','in',input('param.ogid'))->column('orderid');
                        $where[] = ['id','in',$ids];
                    }
                }
                if(input('param.orderid')) $where[] = ['id','=',input('param.orderid')];
                if(input('param.mid')) $where[] = ['mid','=',input('param.mid')];
                if(input('param.proname')) $where[] = ['proname','like','%'.input('param.proname').'%'];
                if(input('param.ordernum')) $where[] = ['ordernum','like','%'.input('param.ordernum').'%'];
                if(input('param.linkman')) $where[] = ['linkman','like','%'.input('param.linkman').'%'];
                if(input('param.tel')) $where[] = ['tel','like','%'.input('param.tel').'%'];
                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['createtime','>=',strtotime($ctime[0])];
                    $where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
                }
                if(input('param.sendtime') ){
                    $sendtime = explode(' ~ ',input('param.sendtime'));
                    $where[] = ['send_time','>=',strtotime($sendtime[0])];
                    $where[] = ['send_time','<',strtotime($sendtime[1]) + 86400];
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
                $count = 0 + Db::name('scoreshop_order')->where($where)->count();
                //echo M()->_sql();
                $list = Db::name('scoreshop_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
    
                foreach($list as $k=>$vo){
                    $member = Db::name('member')->where('id',$vo['mid'])->find();
                    $oglist = Db::name('scoreshop_order_goods')->where('aid',aid)->where('orderid',$vo['id'])->select()->toArray();
                    $goodsdata=array();
                    foreach($oglist as $og){
                       
                        $goodsdata[] = '<div class="order-goods-item">'.
                            '<div class="table-imgbox"><img src="'.$og['pic'].'" style="max-width:60px;float:left"></div>'.
                            '<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
                            '<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$og['name'].'</div>'.
                            ($og['ggname'] ? '<div style="padding-top:0px;color:#f60"><span style="color:#666">规格：'.$og['ggname'].'</span></div>' : '<div style="padding-top:0px;color:#f60"><span style="color:#888">价值：￥'.$og['sell_price'].'</span></div>').
                            '<div style="padding-top:0px;color:#f60;">'.($og['money_price']>0?'￥'+$og['money_price'].'+':'').$og['score_price'].t('积分').' × '.$og['num'].'</div>'.
                            '</div>'.
                            '</div>';
                    }
                   
                    $list[$k]['goodsdata'] = implode('',$goodsdata);
                    $list[$k]['nickname'] = $member['nickname'];
                    $list[$k]['headimg'] = $member['headimg'];
                    $list[$k]['m_remark'] = $member['remark'];
                    $list[$k]['platform'] = getplatformname($vo['platform']);
                    $list[$k]['send_time'] = $vo['send_time']?date('Y-m-d H:i:s',$vo['send_time']):'';
                    if($vo['bid'] > 0){
                        $list[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$vo['bid'])->value('name');
                    }else{
                        $list[$k]['bname'] = '平台自营';
                    }
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list]);
            }
            $peisong_set = Db::name('peisong_set')->where('aid',aid)->find();
            if($peisong_set['status']==1 && bid>0 && $peisong_set['businessst']==0 && $peisong_set['make_status']==0) $peisong_set['status'] = 0;
            View::assign('peisong_set',$peisong_set);
            View::assign('express_data',express_data(['aid'=>aid,'bid'=>bid]));
            return View::fetch();
        }
    }
    //导出
    public function hongbaoexcel(){
        if(getcustom('scoreshop_wx_hongbao')){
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
            $where[] = ['type','=',1];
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
            }else{
                $where[] = ['bid','=',bid];
            }
            if($this->mdid){
                $where[] = ['mdid','=',$this->mdid];
            }
            if(input('param.mid')) $where[] = ['mid','=',input('param.mid')];
            if(input('param.proname')) $where[] = ['proname','like','%'.input('param.proname').'%'];
            if(input('param.ordernum')) $where[] = ['ordernum','like','%'.input('param.ordernum').'%'];
            if(input('param.linkman')) $where[] = ['linkman','like','%'.input('param.linkman').'%'];
            if(input('param.tel')) $where[] = ['tel','like','%'.input('param.tel').'%'];
            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['createtime','>=',strtotime($ctime[0])];
                $where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
            }
            if(input('param.sendtime') ){
                $sendtime = explode(' ~ ',input('param.sendtime'));
                $where[] = ['send_time','>=',strtotime($sendtime[0])];
                $where[] = ['send_time','<',strtotime($sendtime[1]) + 86400];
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
            $list = Db::name('scoreshop_order')->where($where)->order($order)->page($page,$limit)->select()->toArray();
            $count = Db::name('scoreshop_order')->where($where)->order($order)->count();
            $title = array('订单号','下单人','商品名称','规格数量','支付积分','支付金额','支付方式','姓名','电话','下单时间','发放时间','状态','备注','发放备注','其他');
            $data = [];
            foreach($list as $k=>$vo){
                $member = Db::name('member')->where('id',$vo['mid'])->find();
                $oglist = Db::name('scoreshop_order_goods')->where('orderid',$vo['id'])->select()->toArray();
                $xm=array();
                foreach($oglist as $og){
                    $xm[] = $og['name']." × ".$og['num']."";
                }
                $status='';
                if($vo['status']==0){
                    $status = '未支付';
                }elseif($vo['status']==2){
                    $status = '发放未成功';
                }elseif($vo['status']==1){
                    $status = '待发放';
                }elseif($vo['status']==3){
                    $status = '发放成功';
                }elseif($vo['status']==4){
                    $status = '已关闭';
                }
           
                $data[$k] = [
                    ' '.$vo['ordernum'],
                    $member['nickname'],
                    $vo['title'],
                    implode("\r\n",$xm),
                    $vo['totalscore'],
                    $vo['totalmoney'],
                    $vo['paytype'],
                    $vo['linkman'],
                    $vo['tel'],
                    date('Y-m-d H:i:s',$vo['createtime']),
                    date('Y-m-d H:i:s',$vo['send_time']),
                    $status,
                    $vo['remark'],
                    $vo['send_remark'],
                    ''
                ];
                //配送自定义表单
                $vo['formdata'] = \app\model\Freight::getformdata($vo['id'],'scoreshop_order');
                if($vo['formdata']) {
                    foreach ($vo['formdata'] as $formdata) {
                        if($formdata[2] != 'upload') {
                            if($formdata[0] == '备注') {
                                $data[$k][15] = $formdata[1];
                            } else {
                                $data[$k][16] .= $formdata[0].':'.$formdata[1]."\r\n";
                            }
                        }
                    }
                }
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
            $this->export_excel($title,$data);
        }
    }
    //发放
    public function sendHongbao(){
        if(getcustom('scoreshop_wx_hongbao')){
            $orderid = input('param.orderid');
            $order = Db::name('scoreshop_order')->where('id',$orderid)->find();
            if(getcustom('admin_user_business_range')){
	            if(bid == 0 && $order['bid']!= 0){
	                //管理商户范围
	                $limitbids = \app\common\Business::getUserTjBids(aid,$this->user);
	                if($limitbids){
	                    if(!in_array($order['bid'],$limitbids)) showmsg('无可操作的商品订单');
	                }
	            }
	        }
            if($order['freight_type']==3){
                $og = Db::name('scoreshop_order_goods')->where('orderid',$order['id'])->find();
                if($og['type'] ==1){
                    $hb_scoreshop_product = Db::name('scoreshop_product')->where('id',$og['proid'])->field('hongbao_money,scene_id')->find();
                    if($hb_scoreshop_product['hongbao_money'] > 0){
                        $money =  dd_money_format($hb_scoreshop_product['hongbao_money'],2);
                        $rs = \app\common\Wxpay::sendredpackage($order['aid'],$order['mid'],$order['platform'],$money,mb_substr($order['title'],0,10),'微信红包','恭喜发财','微信红包',$hb_scoreshop_product['scene_id']);
                        if($rs['status']==0){ //发放失败
                            Db::name('scoreshop_order')->where('id',$order['id'])->update(['send_remark'=>$rs['msg'],'send_time' => time(),'status' => 2]);
                            return json(['code'=>0,'msg'=>$rs['msg']]);
                        }else{
                            //修改订单状态
                            Db::name('scoreshop_order')->where('id',$order['id'])->update(['status'=>3,'send_time'=>time(),'send_remark'=>'红包发放成功']);
                            Db::name('scoreshop_order_goods')->where('orderid',$order['id'])->update(['status'=>3]);
                        }
                    }
                }
            }
            \app\common\System::plog('积分商城发放红包，订单号：'.$order['ordernum']);
            return json(['code'=>0,'msg'=>'发放成功']);
        }
    }

    public function createOrderQidingdong(){
    	if(getcustom('supply_qidingdong')){
    		die;//暂时停止坑位使用，控制台处有统一的手动下单，后期会移除此方法
    		$orderid = input('param.orderid');
            $order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
            if(!$order)  return json(['status'=>0,'msg'=>'订单不存在']);
            if($order['source_source'] != 'supply_qidingdong' || empty($order['sordernum'])) return json(['status'=>0,'msg'=>'该订单状态不符']);
            $res = \app\custom\SupplyQidingdong::orderPay(aid,0,['ordertype'=>'scoreshop','orderid'=>$order['id'],'orderSn'=>$order['sordernum']]);

            if($res && $res['status'] == 1){
                $qidingdong_order = Db::name('supply_qidingdong_order')->where('orderid',$order['id'])->where('ordertype','scoreshop')->where('mid',$order['mid'])->where('aid',$order['aid'])->find();
                if($qidingdong_order){
                    Db::name('supply_qidingdong_order')->where('id',$qidingdong_order['id'])->update(['status'=>1,'paytime'=>$order['paytime']]);
                    Db::name('supply_qidingdong_order_goods')->where('orderid',$qidingdong_order['id'])->update(['status'=>1,'paytime'=>$order['paytime']]);
                }
            }else{
            	$msg = $res && $res['msg']?$res['msg']:'操作失败';
            	return json(['status'=>0,'msg'=>$msg]);
            }

            \app\common\System::plog(t('积分').'选品订单手动下单'.$orderid.'，订单号：'.$order['ordernum']);
            return json(['status'=>1,'msg'=>'操作成功']);
    	}
    }

    public function qidingdongRefundCheck(){
    	if(getcustom('supply_qidingdong')){
    		$orderid = input('param.orderid');
    		$st = input('param.st');
    		if($st !=1 && $st !=2)  return json(['status'=>0,'msg'=>'参数错误']);
            $order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
            if(!$order) return json(['status'=>0,'msg'=>'订单不存在']);
            if($order['status']!=1 && $order['status']!=2){
				return json(['status'=>0,'msg'=>'该订单状态不允许退款']);
			}

            if($order['source_source'] != 'supply_qidingdong' || empty($order['sordernum']) || empty($order['source_serviceId'])) return json(['status'=>0,'msg'=>'该订单状态不符']);

            if($st==1){
            	
            	//查询预约服务信息
            	$res = \app\custom\SupplyQidingdong::refundServiceDetail(aid,0,['serviceId'=>$order['source_serviceId']]);
	            if($res && $res['status'] == 1){

	            	//预约服务状态：1未受理，2已受理，3已完成，4已取消
					if($res['data']['serviceStatus'] == 4){
						$refundnopass = \app\model\ScoreshopOrder::refundnopass(aid,$orderid,$order);
						if(!$refundnopass || ($refundnopass && $refundnopass['status'] !=1)){
							$msg = $refundnopass && $refundnopass['msg']?$refundnopass['msg']:'操作失败';
	            			return json(['status'=>0,'msg'=>$msg]);
						}
					}else{
						$refundinfo = $res['data']['refund']??[];
						//售后申请单状态：1提交，21已驳回，5完成，6完善信息完成，61取消，其余状态是进行中
						if($refundinfo){
							if($refundinfo['status'] == 5){
								$refundpass = \app\model\ScoreshopOrder::refundpass(aid,$orderid,$order);
								if(!$refundpass || ($refundpass && $refundpass['status'] !=1)){
									$msg = $refundpass && $refundpass['msg']?$refundpass['msg']:'操作失败';
			            			return json(['status'=>0,'msg'=>$msg]);
								}
							}else if($refundinfo['status'] == 21){
								$refundnopass = \app\model\ScoreshopOrder::refundnopass(aid,$orderid,$order);
								if(!$refundnopass || ($refundnopass && $refundnopass['status'] !=1)){
									$msg = $refundnopass && $refundnopass['msg']?$refundnopass['msg']:'操作失败';
			            			return json(['status'=>0,'msg'=>$msg]);
								}
							}
						}
					}
	                Db::name('scoreshop_order')->where('id',$orderid)->update(['source_serviceId_status'=>$res['data']['serviceStatus']]);
	            }else{
	            	$msg = $res && $res['msg']?$res['msg']:'操作失败';
	            	return json(['status'=>0,'msg'=>$msg]);
	            }

	            \app\common\System::plog(t('积分').'选品订单同步退款状态'.$orderid.'，订单号：'.$order['ordernum']);
            }else{

            	//取消预约服务
            	$res = \app\custom\SupplyQidingdong::refundServiceCancel(aid,0,['serviceId'=>$order['source_serviceId']]);
	            if($res && $res['status'] == 1){
					$refundnopass = \app\model\ScoreshopOrder::refundnopass(aid,$orderid,$order);
					if(!$refundnopass || ($refundnopass && $refundnopass['status'] !=1)){
						$msg = $refundnopass && $refundnopass['msg']?$refundnopass['msg']:'操作失败';
            			return json(['status'=>0,'msg'=>$msg]);
					}
	                Db::name('scoreshop_order')->where('id',$orderid)->update(['source_serviceId_status'=>0]);
	            }else{
	            	$msg = $res && $res['msg']?$res['msg']:'操作失败';
	            	return json(['status'=>0,'msg'=>$msg]);
	            }
	            \app\common\System::plog(t('积分').'选品订单取消退款申请'.$orderid.'，订单号：'.$order['ordernum']);
            }
            return json(['status'=>1,'msg'=>'操作成功']);
    	}
    }


    public function qidingdongRefundPass(){
        if(getcustom('supply_qidingdong')){
            $orderid = input('param.orderid');
    		$st = input('param.st');
    		if($st !=1 && $st !=2)  return json(['status'=>0,'msg'=>'参数错误']);
            $order = Db::name('scoreshop_order')->where('id',$orderid)->where('aid',aid)->find();
            if(!$order) return json(['status'=>0,'msg'=>'订单不存在']);
            if($order['status']!=1 && $order['status']!=2){
				return json(['status'=>0,'msg'=>'该订单状态不允许退款']);
			}

            $refundpass = \app\model\ScoreshopOrder::refundpass(aid,$orderid,$order);
            if(!$refundpass || ($refundpass && $refundpass['status'] !=1)){
                $msg = $refundpass && $refundpass['msg']?$refundpass['msg']:'操作失败';
                return json(['status'=>0,'msg'=>$msg]);
            }
            \app\custom\SupplyQidingdong::refundServiceCancel(aid,0,['serviceId'=>$order['source_serviceId']]);

            \app\common\System::plog(t('积分').'选品订单直接退款'.$orderid.'，订单号：'.$order['ordernum']);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }
}
