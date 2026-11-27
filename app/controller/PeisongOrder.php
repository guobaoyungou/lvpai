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
// | 配送订单
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class PeisongOrder extends Common
{
    public function initialize(){
		parent::initialize();
	}
	//配送记录
    public function index(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = 'p.'.input('param.field').' '.input('param.order');
			}else{
				$order = 'p.id desc';
			}
			$where = array();
			$where[] = ['p.aid','=',aid];
			$where[] = ['p.kdniao_express_order_id','=',0];//后台列表暂时不显示快递鸟订单
			if(bid > 0){
				$where[] = ['p.bid','=',bid];
			}else{
                }
            if(input('param.nickname')) $where[] = ['p.mid|m.nickname|m.tel|m.realname|m.card_code','like','%'.input('param.nickname').'%'];
			if(input('param.psid')) $where[] = ['p.psid','=',input('param.psid')];
			if(input('param.ordernum')) $where[] = ['p.ordernum','=',input('param.ordernum')];
			if(input('param.mid')) $where[] = ['p.mid','=',input('param.mid')];
			if(input('?param.status') && input('param.status')!=='') $where[] = ['p.status','=',input('param.status')];
            if(input('?param.pstype') && input('param.pstype')!==''){
                $pstype = input('param.pstype');
                if($pstype == 1){
                    $where[] = ['p.psid','>=',0];
                }else if($pstype == 2){
                    $where[] = ['p.psid','=',-1];
                }else if($pstype == 3){
                    $where[] = ['p.psid','=',-2];
                }else if($pstype == 4){
                    $where[] = ['p.psid','=',-3];
                }
            }
			$count = 0 + Db::name('peisong_order')->alias('p')
                    ->leftJoin('member m','m.id=p.mid')
                    ->where($where)->count();
			$data = Db::name('peisong_order')->alias('p')
                ->leftJoin('member m','m.id=p.mid')
                ->where($where)
                ->field('p.*,m.nickname,m.headimg')
                ->page($page,$limit)->order($order)->select()->toArray();
			foreach($data as $k=>$v){
				//$data[$k]['member'] = Db::name('member')->where('id',$v['mid'])->field('id,headimg,nickname')->find();
				$data[$k]['member'] = ['id'=>$v['mid'],'headimg'=> $v['headimg'],'nickname'=> $v['nickname']];
                if($v['psid']==-2){
                    $psuser = ['realname'=>'','tel'=>'','latitude'=>'','longitude'=>''];
                    $data[$k]['reject_code'] = '';
                	$data[$k]['reject_msg']  = '';
                    $data[$k]['psuser'] = $psuser;
                }else if($v['psid']==-1){
					$data[$k]['psuser'] = ['realname'=>$v['make_rider_name'],'tel'=>$v['make_rider_mobile']];
				}else{
					$data[$k]['psuser'] = Db::name('peisong_user')->where('id',$v['psid'])->field('realname,tel')->find();
				}
				$data[$k]['orderinfo'] = json_decode($v['orderinfo'],true);
				$data[$k]['binfo'] = json_decode($v['binfo'],true);
                if($v['type'] == 'paotui_order'){
                    $data[$k]['binfo']['name'] = '（跑腿）'.$data[$k]['binfo']['name'];
                }
				$data[$k]['prolist'] = json_decode($v['prolist'],true);

				$goodsdata=array();
                $goodsdata_length = count($data[$k]['prolist']);
				foreach($data[$k]['prolist'] as $key => $og){
                    $goodshtml = '';
                    if($key > 2){
                        $goodshtml = '<div class="order-goods-item hide">';
                    }else{
                        $goodshtml = '<div class="order-goods-item">';
                    }
					if($v['type'] == 'paotui_order'){
                        $goodshtml .= '<div class="order-goods-item">'.
							'<div class="table-imgbox"><img src="'.$og['pic'].'" /></div>'.
							'<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
								'<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$og['name'].'</div>'.
								'<div style="padding-top:0px;color:#f60"><span style="color:#888">'.$og['ggname'].'</span></div>'.
								'<div style="padding-top:0px;color:#f60;"> × '.$og['num'].'</div>'.
							'</div>'.
						'</div>';
					}else{
                        $goodshtml .= '<div class="order-goods-item">'.
							'<div class="table-imgbox"><img src="'.$og['pic'].'" /></div>'.
							'<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
								'<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$og['name'].'</div>'.
								'<div style="padding-top:0px;color:#f60"><span style="color:#888">'.$og['ggname'].'</span></div>'.
								'<div style="padding-top:0px;color:#f60;">￥'.$og['sell_price'].' × '.$og['num'].'</div>'.
							'</div>'.
						'</div>';
					}
                    $goodshtml.='</div>';
                    if($key > 2 && $key+1 == $goodsdata_length){
                        $goodshtml.='<div style="clear:both;margin:10px auto 0;width: 50px;cursor: pointer;text-align: center;user-select:none;color:#080" onclick="putAway(this)">展开 &#9660</div>';
                    }
                    $goodsdata[] = $goodshtml;
				}
				$data[$k]['goodsdata'] = implode('',$goodsdata);

                $data[$k]['status_name'] = '';
                if($v['status']==0){
                    $data[$k]['status_name'] .= '<span style="color:red">待接单</span>';
                }else if($v['status']==1){
                    $data[$k]['status_name'] .= '<span style="color:green">已接单</span>';
                }else if($v['status']==2){
                    if($v['type'] =='deposit_refund_order'){
                        $data[$k]['status_name'] .= '<span style="color:green">待取件</span>';
                    } else{
                        $data[$k]['status_name'] .= '<span style="color:green">已到店</span>';
                    }
                }else if($v['status']==3){
                    $data[$k]['status_name'] .= '<span style="color:green">已取货</span>';
                }else if($v['status']==4){
                    $data[$k]['status_name'] .= '<span style="color:#999">已完成</span>';
                }else if($v['status']==10){
                    $data[$k]['status_name'] .= '<span style="color:#ccc">已取消</span>';
                    if($v['reject_code']){
                        $data[$k]['status_name'] .= "<div>拒绝码：".$v['reject_code']."</div>";
                    }
                    if($v['reject_msg']){
                        $data[$k]['status_name'] .= "<div>拒绝原因：".$v['reject_msg']."</div>";
                    }
                }

                $data[$k]['pstype'] = '';
                if($v['psid']>=0){
                    $data[$k]['pstype'] = '系统配送';
                }else if($v['psid'] == -1){
                    $data[$k]['pstype'] = t('码科').'配送';
                }else if($v['psid'] == -3){
                    $data[$k]['pstype'] = '快递鸟即时配送';
                }else{
                    }
                }
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
        $psuser_where[] = ['aid','=',aid];
        $psusers = Db::name('peisong_user')->where($psuser_where)->order('sort desc,id')->select()->toArray();
		View::assign('psusers',$psusers);
        $this->defaultSet();    
        View::assign('bid',bid);
        View::assign('auth_data',$this->auth_data);
		return View::fetch();
    }
	//配送记录导出
	public function excel(){
		if(input('param.field') && input('param.order')){
			$order = 'p.'.input('param.field').' '.input('param.order');
		}else{
			$order = 'p.id desc';
		}
        $page = input('param.page');
        $limit = input('param.limit');
		$where = array();
		$where[] = ['p.aid','=',aid];
        $where[] = ['p.kdniao_express_order_id','=',0];//后台列表暂时不显示快递鸟订单
		if(bid > 0){
			$where[] = ['p.bid','=',bid];
		}else{
            }
        if(input('param.nickname')) $where[] = ['p.mid|m.nickname|m.tel|m.realname|m.card_code','like','%'.input('param.nickname').'%'];
		if(input('param.psid')) $where[] = ['p.psid','=',input('param.psid')];
		if(input('param.ordernum')) $where[] = ['p.ordernum','=',input('param.ordernum')];
		if(input('param.mid')) $where[] = ['p.mid','=',input('param.mid')];
		if(input('?param.status') && input('param.status')!=='') $where[] = ['p.status','=',input('param.status')];
        if(input('?param.pstype') && input('param.pstype')!==''){
            $pstype = input('param.pstype');
            if($pstype == 1){
                $where[] = ['p.psid','>=',0];
            }else if($pstype == 2){
                $where[] = ['p.psid','=',-1];
            }else if($pstype == 3){
                $where[] = ['p.psid','=',-2];
            }
        }
        $count = 0 + Db::name('peisong_order')->alias('p')
                ->leftJoin('member m','m.id=p.mid')
                ->where($where)->count();
        $list = Db::name('peisong_order')->alias('p')
            ->leftJoin('member m','m.id=p.mid')
            ->where($where)
            ->field('p.*,m.nickname,m.headimg')
            ->page($page,$limit)->order($order)->select()->toArray();
		
		$title = array('所属商家','配送信息','下单人','商品信息','订单号','总价','实付款','收货地址','支付方式');
		$data = [];
		foreach($list as $k=>$vo){
			//$member = Db::name('member')->where('id',$vo['mid'])->field('id,headimg,nickname')->find();
			$member = ['id'=>$vo['mid'],'headimg'=> $vo['headimg'],'nickname'=> $vo['nickname']];
            if($vo['psid']==-2){
                $psuser = ['realname'=>'','tel'=>'','latitude'=>'','longitude'=>''];
                }else if($vo['psid']==-1){
                $psuser['psuser'] = ['realname'=>$vo['make_rider_name'],'tel'=>$vo['make_rider_mobile']];
            }else{
                $psuser = Db::name('peisong_user')->where('id',$vo['psid'])->field('realname,tel')->find();
            }
			$orderinfo = json_decode($vo['orderinfo'],true);
			$binfo = json_decode($vo['binfo'],true);
			$prolist = json_decode($vo['prolist'],true);
			$xm=array();
			foreach($prolist as $gg){
				$xm[] = $gg['name']."/".$gg['ggname']." × ".$gg['num']."";
			}
			$status='';
			if($vo['status']==0){
				$status = '待接单';
			}elseif($vo['status']==1){
				$status = '已接单';
			}elseif($vo['status']==2){
				$status = '已到店';
			}elseif($vo['status']==3){
				$status = '已取货';
			}elseif($vo['status']==4){
				$status = '已完成';
			}elseif($vo['status']==10){
				$status = '已取消';
			}
			$psstatus = '';
			if($vo['status']==0){
				$psstatus = '待配送';
			}else if($vo['status']==1){
				$psstatus = '配送中';
			}else if($vo['status']==2){
				$psstatus = '已完成';
			}

            $pstype = '';
            if($vo['psid']>=0){
                $pstype = '系统配送';
            }else if($vo['psid'] == -1){
                $pstype = t('码科').'配送';
            }else{
                }
            if($vo['type'] == 'paotui_order'){
                $b_name = '（跑腿）'.$binfo['name'];
            }else{
                $b_name = $binfo['name'];
            }
            $ticheng = $vo['ticheng'];
            if($psuser){
                $psxi = '配送类型：'.$pstype."\r\n".
                    '配送提成：'.$ticheng."\r\n".
                    '配送状态：'.$status."\r\n".
                    '配送员：'.$psuser['realname']."\r\n".
                    '配送员电话：'.$psuser['tel'];
            }else{
                $psxi = '配送类型：'.$pstype."\r\n".
                    '配送提成：'.$ticheng."\r\n".
                    '配送状态：'.$status;
            }

            $edata = [
                ' '.$b_name,
                $psxi,
                !$member ? '' : $member['nickname']."(ID:".$member['id'].")",
                implode("\r\n",$xm),
                $orderinfo['ordernum'],
                $orderinfo['product_price'],
                $orderinfo['totalprice'],
                $orderinfo['linkman'].'('.$orderinfo['tel'].') '.$orderinfo['area'].' '.$orderinfo['address'],
                $orderinfo['paytype']
            ];
            $data[] = $edata;

		}
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	//删除
	public function del(){
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['aid','=',aid];
		if(bid > 0){
			$where[] = ['bid','=',bid];
		}
		$where[] = ['id','in',$ids];
		Db::name('peisong_order')->where($where)->delete();
		\app\common\System::plog('删除配送记录'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//改状态
	public function setst(){
		$ids = input('post.ids/a');
		$st = input('post.st/d');
		$where = [];
		$where[] = ['aid','=',aid];
		if(bid > 0){
			$where[] = ['bid','=',bid];
		}
		$where[] = ['id','in',$ids];
		$psorderlist = Db::name('peisong_order')->where($where)->select()->toArray();
		foreach($psorderlist as $k=>$v){
			if($st == 10){ //取消
				\app\model\PeisongOrder::quxiao($v);
			}else{
				Db::name('peisong_order')->where('aid',aid)->where('id',$v['id'])->update(['status'=>$st]);

                }
		}
		\app\common\System::plog('配送单修改状态'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'操作成功']);
	}


    //配送记录
    public function wxOrder(){
    	
        if(request()->isAjax()){
        	if(bid > 0){
				return json(['code'=>0,'msg'=>'查询成功','count'=>0,'data'=>'']);
			}
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = input('param.field').' '.input('param.order');
            }else{
                $order = 'id desc';
            }
            $where = array();
            $where[] = ['aid','=',aid];
            if(input('param.psid')) $where[] = ['psid','=',input('param.psid')];
            if(input('param.ordernum')) $where[] = ['ordernum','=',input('param.ordernum')];
            if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];
            $count = 0 + Db::name('express_wx_order')->where($where)->count();
            $data = Db::name('express_wx_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            foreach($data as $k=>$v){
                $data[$k]['member'] = Db::name('member')->where('id',$v['mid'])->field('headimg,nickname')->find();
//                if($v['psid']==-1){
//                    $data[$k]['psuser'] = ['realname'=>$v['make_rider_name'],'tel'=>$v['make_rider_mobile']];
//                }else{
//                    $data[$k]['psuser'] = Db::name('peisong_user')->where('id',$v['psid'])->field('realname,tel')->find();
//                }
                //查状态
                $orderStatusEnd = \app\custom\ExpressWx::$orderStatusEnd;
                if($v['order_status'] && !in_array($v['order_status'],$orderStatusEnd)) {
                    $rs = \app\custom\ExpressWx::getOrder($v);
                    if($rs['status'] == 1) {
                        $data[$k] = $v = $rs['order'];
                    };
                }

                $data[$k]['orderinfo'] = json_decode($v['orderinfo'],true);
                $data[$k]['binfo'] = json_decode($v['binfo'],true);
                $data[$k]['prolist'] = json_decode($v['prolist'],true);

                $goodsdata=array();
                foreach($data[$k]['prolist'] as $og){
                    $goodsdata[] = '<div class="order-goods-item">'.
                        '<div class="table-imgbox"><img src="'.$og['pic'].'" style="max-width:60px;float:left"></div>'.
                        '<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
                        '<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$og['name'].'</div>'.
                        '<div style="padding-top:0px;color:#f60"><span style="color:#888">'.$og['ggname'].'</span></div>'.
                        '<div style="padding-top:0px;color:#f60;">￥'.$og['sell_price'].' × '.$og['num'].'</div>'.
                        '</div>'.
                        '</div>';
                }
                $data[$k]['goodsdata'] = implode('',$goodsdata);
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
        }
        return View::fetch();
    }

    public function wxOrderExcel(){

        if(bid > 0){
            return json(['code'=>0,'msg'=>'查询成功','count'=>0,'data'=>'']);
        }
        $page = input('param.page');
        $limit = input('param.limit');
        if(input('param.field') && input('param.order')){
            $order = input('param.field').' '.input('param.order');
        }else{
            $order = 'id desc';
        }
        $where = array();
        $where[] = ['aid','=',aid];
        if(input('param.psid')) $where[] = ['psid','=',input('param.psid')];
        if(input('param.ordernum')) $where[] = ['ordernum','=',input('param.ordernum')];
        if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];
        $count = 0 + Db::name('express_wx_order')->where($where)->count();
        $data = Db::name('express_wx_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
        foreach($data as $k=>$v){
            $data[$k]['member'] = Db::name('member')->where('id',$v['mid'])->field('headimg,nickname')->find();
//                if($v['psid']==-1){
//                    $data[$k]['psuser'] = ['realname'=>$v['make_rider_name'],'tel'=>$v['make_rider_mobile']];
//                }else{
//                    $data[$k]['psuser'] = Db::name('peisong_user')->where('id',$v['psid'])->field('realname,tel')->find();
//                }
            //查状态
            $orderStatusEnd = \app\custom\ExpressWx::$orderStatusEnd;
            if($v['order_status'] && !in_array($v['order_status'],$orderStatusEnd)) {
                $rs = \app\custom\ExpressWx::getOrder($v);
                if($rs['status'] == 1) {
                    $data[$k] = $v = $rs['order'];
                };
            }

            $data[$k]['orderinfo'] = json_decode($v['orderinfo'],true);
            $data[$k]['binfo'] = json_decode($v['binfo'],true);
            $data[$k]['prolist'] = json_decode($v['prolist'],true);

            $goodsdata=array();
            foreach($data[$k]['prolist'] as $og){
                $goodsdata[] = '<div class="order-goods-item">'.
                    '<div class="table-imgbox"><img src="'.$og['pic'].'" style="max-width:60px;float:left"></div>'.
                    '<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
                    '<div style="width:100%;min-height:25px;max-height:32px;overflow:hidden">'.$og['name'].'</div>'.
                    '<div style="padding-top:0px;color:#f60"><span style="color:#888">'.$og['ggname'].'</span></div>'.
                    '<div style="padding-top:0px;color:#f60;">￥'.$og['sell_price'].' × '.$og['num'].'</div>'.
                    '</div>'.
                    '</div>';
            }
            $data[$k]['goodsdata'] = implode('',$goodsdata);
        }
        $status_arr = [
            '101' => '等待分配骑手',
            '102' => '已分配骑手',
            '103' => '商家取消订单',
            '201' => '骑手到店',
            '202' => '骑手取货成功',
            '203' => '取货失败-商家取消',
            '204' => '取货失败-骑手原因',
            '205' => '取货失败-骑手因商家取消',
            '301' => '配送中',
            '302' => '配送完成',
            '303' => '返还-商家取消',
            '304' => '返还-无法联系收货人',
            '305' => '返还-收货人拒收',
            '401' => '返还-成功',
            '501' => '运力系统原因取消',
            '502' => '不可抗拒因素（天气，道路管制等原因）取消',
        ];
        $title = array('ID','配送单号','下单人','所属商家','商品信息','订单号','总价','实付款','收货地址','支付方式','配送状态','配送费');
        $list = [];
        foreach($data as $k=>$vo){
            if($vo['psid']==-2){
                $psuser = ['realname'=>'','tel'=>'','latitude'=>'','longitude'=>''];
                }else if($vo['psid']==-1){
                $psuser['psuser'] = ['realname'=>$vo['make_rider_name'],'tel'=>$vo['make_rider_mobile']];
            }else{
                $psuser = Db::name('peisong_user')->where('id',$vo['psid'])->field('realname,tel')->find();
            }
            $binfo = json_decode($vo['binfo'],true);
            $prolist = json_decode($vo['prolist'],true);
            $xm=array();
            foreach($prolist as $gg){
                $xm[] = $gg['name']."/".$gg['ggname']." × ".$gg['num']."";
            }

            if($vo['type'] == 'paotui_order'){
                $b_name = '（跑腿）'.$binfo['name'];
            }else{
                $b_name = $binfo['name'];
            }
            $list[] = [
                $vo['id'],
                $vo['waybill_id'],
                $vo['member']['nickname'].'('.$vo['member']['id'].')',
                $b_name,
                $vo['goodsdata'],
                $vo['orderinfo']['ordernum'],
                $vo['orderinfo']['product_price'],
                $vo['orderinfo']['totalprice'],
                $vo['orderinfo']['linkman'].$vo['orderinfo']['tel'].$vo['orderinfo']['area'].$vo['orderinfo']['address'],
                $vo['orderinfo']['paytype'],
                $status_arr[$vo['order_status']],
                $vo['orderinfo']['freight_price'],
            ];
        }
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list,'title'=>$title]);
    }

    public function wxOrderCancel()
    {
    	if(bid > 0){
			return json(['status'=>0,'msg'=>'操作失败']);
		}
        $id = input('post.orderid/d');
        $cancel_reason_id = input('post.cancel_reason_id/d');
        $psorder = Db::name('express_wx_order')->where('aid',aid)->where('id',$id)->find();
        //取消
        $rs = \app\custom\ExpressWx::cancelOrder($psorder,$cancel_reason_id);
        if($rs['status']==1){
            \app\common\System::plog('取消即时配送单:'.$id);
            return json(['status'=>1,'msg'=>$rs['msg']]);
        }else{
            return json($rs);
        }

    }
    //批量派单
    public function multipeisong(){
        }
    function defaultSet(){
        $set = Db::name('peisong_set')->where('aid',aid)->find();
        if(!$set){
            Db::name('peisong_set')->insert(['aid'=>aid]);
        }
    }
}