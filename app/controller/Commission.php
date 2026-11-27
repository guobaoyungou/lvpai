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
// | 佣金管理
// +----------------------------------------------------------------------
namespace app\controller;
use pay\wechatpay\WxPayV3;
use think\facade\View;
use think\facade\Db;

class Commission extends Common
{
    public $financelog_query_type = 0;//查询方式 0现有的连表查询，1不连member表独立查询速度更快
	public function initialize(){
		parent::initialize();
        if(bid > 0) showmsg('无操作权限');

        $financelog_query_type = 0;
        if(getcustom('financelog_query_type')){
            //查询方式 0现有的连表查询，1不连member表独立查询速度更快
            $financelog_query_type = $this->adminSet['financelog_query_type'];
        }
        $this->financelog_query_type = $financelog_query_type;
	}
	//佣金记录
    public function record(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = 'member_commission_record.'.input('param.field').' '.input('param.order');
			}else{
				$order = 'member_commission_record.id desc';
			}
			$where = [];
			$where[] = ['member_commission_record.aid','=',aid];
			$where[] = ['member_commission_record.status','in',[0,1,2]];
			
			if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
			if(input('param.mid')) $where[] = ['member_commission_record.mid','=',trim(input('param.mid'))];
			if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commission_record.status','=',input('param.status')];
			if(input('id')){
                $where[] = ['member_commission_record.id','=',trim(input('param.id'))];
            }

            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime/s',''));
                if(count($ctime) == 2 && $ctime[0] !== '' && $ctime[1] !== ''){
                    $where[] = ['member_commission_record.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['member_commission_record.createtime','<',strtotime($ctime[1])];
                }
            }
            if(input('param.ptime') ){
                $ptime = explode(' ~ ',input('param.ptime/s',''));
                if(count($ptime) == 2 && $ptime[0] !== '' && $ptime[1] !== ''){
                    $where[] = ['member_commission_record.endtime','>=',strtotime($ptime[0])];
                    $where[] = ['member_commission_record.endtime','<',strtotime($ptime[1])];
                }
            }
            if(input('orderid')){
                $type = input('type')?:'shop';
                $where[] = ['member_commission_record.type','=',$type];
                $where[] = ['member_commission_record.orderid','=',input('orderid')];
            }

			//订单状态/订单编号筛选
			$this->record_order_filter($where);

			$count = 0 + Db::name('member_commission_record')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->count();
			$data = Db::name('member_commission_record')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			$commission_weishu = $this->commission_weishu;
			$score_weishu = $this->score_weishu;
            if(getcustom('wx_channels')){
                $channels_order_status = \app\common\WxChannels::order_status;
            }
			foreach($data as $k=>$v){
				if($v['type'] == 'levelup'){
					$data[$k]['orderstatus'] = 1;
				}elseif($v['orderid'] && $v['type'] == 'channels'){
                	if(getcustom('wx_channels')){
	                    $channels_order = Db::name('channels_order')->where('id',$v['orderid'])->where('aid',$v['aid'])->field('status,create_time')->find();
	                    $data[$k]['orderstatus_name'] = $channels_order_status[$channels_order['status']]??'';

	                    $orderstatus = '';
	                    if($channels_order['status'] == 10){
	                        $orderstatus = 0;
	                    }else if($channels_order['status'] == 20 ){
	                        $orderstatus = 1;
	                    }else if($channels_order['status'] == 21 || $channels_order['status'] == 30){
	                        $orderstatus = 2;
	                    }else if($channels_order['status'] == 100){
	                        $orderstatus = 3;
	                    }else if($channels_order['status'] == 200 || $channels_order['status'] == 250){
	                        $orderstatus = 4;
	                    }
	                    $data[$k]['orderstatus'] = $orderstatus;
	                    
                    }
                }elseif($v['orderid'] && !in_array($v['type'],['platform','salary'])){
                	if($v['type'] == 'meituan_xinyoujie') $v['type'] = 'meituan';//type为meituan_xinyoujie 对应 meituan_order表
					$data[$k]['orderstatus'] = Db::name($v['type'].'_order')->where('id',$v['orderid'])->value('status');
				}
				if($v['frommid']){
					$frommember = Db::name('member')->where('id',$v['frommid'])->find();
					if($frommember){
						$data[$k]['fromheadimg'] = $frommember['headimg'];
						$data[$k]['fromnickname'] = $frommember['nickname'];
					}
				}
				$data[$k]['commission'] = dd_money_format($v['commission'],$commission_weishu);
                $data[$k]['score'] = dd_money_format($v['score'],$score_weishu);

                //根据佣金记录表里的type获取相应的订单信息
                $original_order = \app\model\Commission::getRecordTypeOrder($v['aid'],$v['type'],$v['orderid']);
                $data[$k]['ordernum'] = $original_order['ordernum'] ?? '';
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		return View::fetch();
    }
	//佣金记录导出
	public function recordexcel(){
		if(input('param.field') && input('param.order')){
			$order = 'member_commission_record.'.input('param.field').' '.input('param.order');
		}else{
			$order = 'member_commission_record.id desc';
		}
        $page = input('param.page')?:1;
        $limit = input('param.limit')?:10;
		$where = [];
		$where[] = ['member_commission_record.aid','=',aid];
        $where[] = ['member_commission_record.status','in',[0,1,2]];
		
		if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
		if(input('param.mid')) $where[] = ['member_commission_record.mid','=',trim(input('param.mid'))];
		if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commission_record.status','=',input('param.status')];

        if(input('param.ctime') ){
            $ctime = explode(' ~ ',input('param.ctime/s',''));
            if(count($ctime) == 2 && $ctime[0] !== '' && $ctime[1] !== ''){
                $where[] = ['member_commission_record.createtime','>=',strtotime($ctime[0])];
                $where[] = ['member_commission_record.createtime','<',strtotime($ctime[1])];
            }
        }
        if(input('param.ptime') ){
            $ptime = explode(' ~ ',input('param.ptime/s',''));
            if(count($ptime) == 2 && $ptime[0] !== '' && $ptime[1] !== ''){
                $where[] = ['member_commission_record.endtime','>=',strtotime($ptime[0])];
                $where[] = ['member_commission_record.endtime','<',strtotime($ptime[1])];
            }
        }

		//订单状态/订单编号筛选
		$this->record_order_filter($where);

		$list = Db::name('member_commission_record')->alias('member_commission_record')
            ->field('member.nickname,member.headimg,member_commission_record.*')
            ->join('member member','member.id=member_commission_record.mid')->where($where)->order($order)
            ->page($page,$limit)
            ->select()->toArray();
        $count = Db::name('member_commission_record')->alias('member_commission_record')
            ->field('member.nickname,member.headimg,member_commission_record.*')
            ->join('member member','member.id=member_commission_record.mid')->where($where)->order($order)
            ->count();
		$title = array();
		$title[] = t('会员').'信息';
		$title[] = t('佣金');
        $title[] = t('积分');
		$title[] = '状态';
		$title[] = '订单编号';
		$title[] = '产生时间';
		$title[] = '发放时间';
		$title[] = '备注';
		$data = array();
		foreach($list as $v){

            //根据佣金记录表里的type获取相应的订单信息
            $original_order = \app\model\Commission::getRecordTypeOrder($v['aid'],$v['type'],$v['orderid']);
             $status_text = '';
             if($v['status'] ==0){
                 $status_text = '未发放';  
             }elseif($v['status'] ==1){
                 $status_text = '已发放';
             } elseif($v['status'] ==2){
                 $status_text = '已退回';
             }
			$tdata = array();
			$tdata[] = $v['nickname'].'('.t('会员').'ID:'.$v['mid'].')';
			$tdata[] = $v['commission'] ? $v['commission'] : 0;
			$tdata[] = $v['score'] ? $v['score'] : 0;
			$tdata[] = $status_text;
			$tdata[] = $original_order['ordernum'] ?? '';
			$tdata[] = date('Y-m-d H:i:s',$v['createtime']);
			$tdata[] = $v['endtime'] ? date('Y-m-d H:i:s',$v['endtime']) : '';
			$tdata[] = $v['remark'];
			$data[] = $tdata;
		}
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	//佣金记录按订单状态/订单编号筛选：订单状态、订单编号存在各类型订单表中，需子查询关联
	//订单状态口径与列表显示一致：0未支付 1已支付 2已发货 3已收货 4已关闭；levelup无订单表，hotel/channels/water_happyti状态口径不同，均不参与筛选
	private function record_order_filter(&$where){
		$orderstatus = input('?param.orderstatus') ? input('param.orderstatus/s') : '';
		if(!is_numeric($orderstatus)) $orderstatus = '';
		$ordernum = trim(input('param.ordernum/s',''));
		if($orderstatus==='' && $ordernum==='') return;

		//订单编号只可能是数字字母组合，含其他字符直接返回空结果
		if($ordernum!=='' && !preg_match('/^[0-9A-Za-z_\-]+$/',$ordernum)){
			$where[] = ['member_commission_record.id','=',0];
			return;
		}

		//取当前商城佣金记录涉及的业务类型，排除无对应订单表或订单状态口径不同的类型
		$notypelist = ['levelup','platform','salary','hotel','channels','water_happyti'];
		//type→订单表映射，与 Commission::getRecordTypeOrder() 保持一致(注意 meituan_xinyoujie 对应 meituan_order)
		$typemap = ['shop'=>'shop_order','car_hailing'=>'car_hailing_order','cashier'=>'cashier_order','form'=>'form_order','collage'=>'collage_order','coupon'=>'coupon_order','cycle'=>'cycle_order','fishpond'=>'fishpond_order','kanjia'=>'kanjia_order','kecheng'=>'kecheng_order','livepay'=>'livepay_order','lucky_collage'=>'lucky_collage_order','maidan'=>'maidan_order','restaurant_shop'=>'restaurant_shop_order','restaurant_takeaway'=>'restaurant_takeaway_order','scoreshop'=>'scoreshop_order','seckill'=>'seckill_order','tuangou'=>'tuangou_order','yuyue'=>'yuyue_order','business_reward'=>'business_reward_order','lot_device'=>'lot_device_order','gift_pack'=>'gift_pack_order','gold_bean_shop'=>'gold_bean_shop_order','maidan_new'=>'maidan_new_order','yueke'=>'yueke_order','meituan_xinyoujie'=>'meituan_order','hanglvfeike'=>'hanglvfeike_order','huodong_baoming'=>'huodong_baoming_order','zhiyoubao'=>'zhiyoubao_order'];
		$typelist = Db::name('member_commission_record')->where('aid',aid)->group('type')->column('type');
		$prefix = config('database.connections.mysql.prefix');
		//一次取全量表名，订单表实际存在的类型才拼入子查询，防止表不存在导致 SQL 报错
		$alltables = [];
		foreach(Db::query("show tables like '".$prefix."%'") as $row){ $alltables[reset($row)] = 1; }
		$statusSql = [];
		$ordernumSql = [];
		foreach($typelist as $t){
			if(in_array($t,$notypelist) || !isset($typemap[$t]) || !preg_match('/^[a-z0-9_]+$/i',$t)) continue;
			$table = $prefix.$typemap[$t];
			if(!isset($alltables[$table])) continue;
			if($orderstatus!==''){
				$statusSql[] = "(member_commission_record.`type`='".$t."' and exists (select 1 from `".$table."` where `id`=member_commission_record.`orderid` and `aid`=".aid." and `status`=".intval($orderstatus)."))";
			}
			if($ordernum!==''){
				$ordernumSql[] = "(member_commission_record.`type`='".$t."' and member_commission_record.`orderid` in (select `id` from `".$table."` where `aid`=".aid." and `ordernum`='".$ordernum."'))";
			}
		}
		if($statusSql) $where[] = Db::raw(implode(' or ',$statusSql));
		if($ordernumSql) $where[] = Db::raw(implode(' or ',$ordernumSql));
	}
	//佣金记录删除
	public function recorddel(){
		$ids = input('post.ids/a');
		Db::name('member_commission_record')->where('aid',aid)->where('id','in',$ids)->delete();
		\app\common\System::plog('删除佣金记录'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}


    //佣金记录
    public function tongji(){
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = 'member_commission_record.'.input('param.field').' '.input('param.order');
            }else{
                $order = 'member_commission_record.id desc';
            }
            $where = [];
            $where[] = ['member_commission_record.aid','=',aid];
            $where[] = ['member_commission_record.status','in',[0,1]];

            if(input('param.level')) {
                if(!input('param.mid')){
                    return json(['code'=>1,'msg'=>'请先指定'.t('会员').'ID']);
                }
                if(input('param.fromid')){
                    return json(['code'=>1,'msg'=>'层级和下级ID不可同时设置']);
                }
                $mid = trim(input('param.mid'));
                $level = input('param.level/d');
                if($level <= 0) return json(['code'=>1,'msg'=>'请输入大于0的层级']);
                if($level == 1){
                    $childrenids = \app\common\Member::getdownmids(aid,$mid,$level);
                }
                if($level > 1){
                    $childrenids1 = \app\common\Member::getdownmids(aid,$mid,$level-1);
                    $childrenids2 = \app\common\Member::getdownmids(aid,$mid,$level);
                    $childrenids = array_diff($childrenids2,$childrenids1);
                }
                if($childrenids)
                    $where[] = ['member_commission_record.frommid','in',$childrenids];
            }
            if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if(input('param.mid')) $where[] = ['member_commission_record.mid','=',trim(input('param.mid'))];
            if(input('param.fromid')) $where[] = ['member_commission_record.frommid','=',trim(input('param.fromid'))];
            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['member_commission_record.createtime','>=',strtotime($ctime[0])];
                $where[] = ['member_commission_record.createtime','<',strtotime($ctime[1]) + 86400];
            }
            $where2 = [];
            $where2[] = ['aid','=',aid];
//            $where2[] = ['status','in',[1,2,3]];
            if(input('param.cid') ){
                $where2[] = Db::raw('find_in_set('.input('param.cid/d').',cid)');
            }
            if(input('param.proid') ){
                $where2[] = ['proid','=',input('param.proid/d')];
            }
            if(input('param.cid') || input('param.proid')){
                $where_ogids = Db::name('shop_order_goods')->where($where2)->column('id');
//                if($where_ogids){
                    $where[] = ['member_commission_record.ogid','in',$where_ogids];
//                }
            }
            if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commission_record.status','=',input('param.status')];
            $count = 0 + Db::name('member_commission_record')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->count();
            $data = Db::name('member_commission_record')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();

            foreach($data as $k=>$v){
                if($v['type'] == 'levelup'){
                    $data[$k]['orderstatus'] = 1;
                }else{
                    $data[$k]['orderstatus'] = Db::name($v['type'].'_order')->where('id',$v['orderid'])->value('status');
                }
                if($v['frommid']){
                    $frommember = Db::name('member')->where('id',$v['frommid'])->find();
                    if($frommember){
                        $data[$k]['fromheadimg'] = $frommember['headimg'];
                        $data[$k]['fromnickname'] = $frommember['nickname'];
                    }
                }
            }
            $ogids = Db::name('member_commission_record')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->column('ogid');
            if($ogids) $total = 0+Db::name('shop_order_goods')->whereIn('id',$ogids)->sum('real_totalprice');
            $total = round($total,2);
            $totalCommission = 0+Db::name('member_commission_record')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->sum(Db::raw('member_commission_record.commission'));
            $totalCommission = round($totalCommission,2);
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'total'=>$total,'totalCommission'=>$totalCommission]);
        }
        return View::fetch();
    }

	//佣金明细
    public function commissionlog(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = 'member_commissionlog.'.input('param.field').' '.input('param.order');
			}else{
				$order = 'member_commissionlog.id desc';
			}
            if($this->financelog_query_type==0){
                //连表member查询
                $where = [];
                $where[] = ['member.aid','=',aid];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['member_commissionlog.mid','=',trim(input('param.mid'))];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commissionlog.status','=',input('param.status')];
                if(input('param.fhtype')) $where[] = ['member_commissionlog.fhtype','=',trim(input('param.fhtype'))];
                if(input('param.fhid')) $where[] = ['member_commissionlog.fhid','=',trim(input('param.fhid'))];

                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['member_commissionlog.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['member_commissionlog.createtime','<',strtotime($ctime[1])];
                }
                if(input('param.remark')){
                    $where[] = ['member_commissionlog.remark','like','%'.trim(input('param.remark')).'%'];
                }

                if(getcustom('member_total_amount')){
                    if(input('param.islj')==1) $where[] = ['member_commissionlog.commission','>',0];
                }
                $count = 0 + Db::name('member_commissionlog')->alias('member_commissionlog')->join('member member','member.id=member_commissionlog.mid')->where($where)->count('member_commissionlog.id');
                $data = Db::name('member_commissionlog')->alias('member_commissionlog')->field('member.nickname,member.headimg,member_commissionlog.*')->join('member member','member.id=member_commissionlog.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                $moeny_weishu = $this->money_weishu;
                foreach($data as $k=>$v){
                    if($v['frommid']){
                        $frommember = Db::name('member')->where('id',$v['frommid'])->find();
                        if($frommember){
                            $data[$k]['fromheadimg'] = $frommember['headimg'];
                            $data[$k]['fromnickname'] = $frommember['nickname'];
                        }
                    }
                    $data[$k]['commission'] = dd_money_format($v['commission'],$moeny_weishu);
                    $data[$k]['after'] = dd_money_format($v['after'],$moeny_weishu);
                    $data[$k]['service_fee'] = dd_money_format($v['service_fee'],$moeny_weishu);

                    $data[$k]['un'] = '';
                    if($v['uid']){
                        $un = Db::name('admin_user')->where('id',$v['uid'])->where('aid',aid)->value('un');
                        $data[$k]['un'] = $un??'已失效';
                    }
                }
            }
            else{
                //独立查询
                $where = [];
                $where[] = ['member_commissionlog.aid','=',aid];

                $where_m = [];
                if(input('param.nickname')) $where_m[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if($where_m){
                    $mids = Db::name('member')->alias('member')->where($where_m)->column('id');
                    if(!$mids){
                        $mids = ['-1'];
                    }
                    $where[] = ['member_commissionlog.mid','in',$mids];
                }

                if(input('param.mid')) $where[] = ['member_commissionlog.mid','=',trim(input('param.mid'))];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commissionlog.status','=',input('param.status')];
                if(input('param.fhtype')) $where[] = ['member_commissionlog.fhtype','=',trim(input('param.fhtype'))];
                if(input('param.fhid')) $where[] = ['member_commissionlog.fhid','=',trim(input('param.fhid'))];

                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['member_commissionlog.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['member_commissionlog.createtime','<',strtotime($ctime[1])];
                }

                if(input('param.remark')){
                    $where[] = ['member_commissionlog.remark','like','%'.trim(input('param.remark')).'%'];
                }
                if(getcustom('member_total_amount')){
                    if(input('param.islj')==1) $where[] = ['member_commissionlog.commission','>',0];
                }
                $count = 0 + Db::name('member_commissionlog')->alias('member_commissionlog')->where($where)->count('member_commissionlog.id');
                $data = Db::name('member_commissionlog')->alias('member_commissionlog')->field('member_commissionlog.*')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                $moeny_weishu = $this->money_weishu;
                foreach($data as $k=>$v){
                    $member = Db::name('member')->where('id',$v['mid'])->where('aid',aid)->find();
                    $data[$k]['nickname'] = $member['nickname'];
                    $data[$k]['headimg'] = $member['headimg'];
                    if($v['frommid']){
                        $frommember = Db::name('member')->where('id',$v['frommid'])->find();
                        if($frommember){
                            $data[$k]['fromheadimg'] = $frommember['headimg'];
                            $data[$k]['fromnickname'] = $frommember['nickname'];
                        }
                    }
                    $data[$k]['commission'] = dd_money_format($v['commission'],$moeny_weishu);
                    $data[$k]['after'] = dd_money_format($v['after'],$moeny_weishu);
                    $data[$k]['service_fee'] = dd_money_format($v['service_fee'],$moeny_weishu);

                    $data[$k]['un'] = '';
                    if($v['uid']){
                        $un = Db::name('admin_user')->where('id',$v['uid'])->where('aid',aid)->value('un');
                        $data[$k]['un'] = $un??'已失效';
                    }
                }
            }


			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		return View::fetch();
    }
    //汇总数据异步统计
    public function commission_statistics(){
        if($this->financelog_query_type==0){
            //连表member查询
            $where = [];
            $where[] = ['member.aid','=',aid];

            if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if(input('param.mid')) $where[] = ['member_commissionlog.mid','=',trim(input('param.mid'))];
            if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commissionlog.status','=',input('param.status')];
            if(input('param.fhtype')) $where[] = ['member_commissionlog.fhtype','=',trim(input('param.fhtype'))];
            if(input('param.fhid')) $where[] = ['member_commissionlog.fhid','=',trim(input('param.fhid'))];

            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['member_commissionlog.createtime','>=',strtotime($ctime[0])];
                $where[] = ['member_commissionlog.createtime','<',strtotime($ctime[1])];
            }

            if(getcustom('member_total_amount')){
                if(input('param.islj')==1) $where[] = ['member_commissionlog.commission','>',0];
            }
        }
        else{
            //独立查询
            $where = [];
            $where[] = ['member_commissionlog.aid','=',aid];

            $where_m = [];
            if(input('param.nickname')) $where_m[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if($where_m){
                $mids = Db::name('member')->alias('member')->where($where_m)->column('id');
                if(!$mids){
                    $mids = ['-1'];
                }
                $where[] = ['member_commissionlog.mid','in',$mids];
            }

            if(input('param.mid')) $where[] = ['member_commissionlog.mid','=',trim(input('param.mid'))];
            if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commissionlog.status','=',input('param.status')];
            if(input('param.fhtype')) $where[] = ['member_commissionlog.fhtype','=',trim(input('param.fhtype'))];
            if(input('param.fhid')) $where[] = ['member_commissionlog.fhid','=',trim(input('param.fhid'))];

            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['member_commissionlog.createtime','>=',strtotime($ctime[0])];
                $where[] = ['member_commissionlog.createtime','<',strtotime($ctime[1])];
            }

            if(getcustom('member_total_amount')){
                if(input('param.islj')==1) $where[] = ['member_commissionlog.commission','>',0];
            }
        }
        $total = [];
        if(getcustom('finance_statistics')){
            //统计余额数据
            $total = \app\custom\FinanceStatistics::commission_statistics(aid,$where);
        }
        return json(['code'=>0,'msg'=>'查询成功','total'=>$total]);
    }
	//佣金明细导出
	public function commissionlogexcel(){
		if(input('param.field') && input('param.order')){
			$order = 'member_commissionlog.'.input('param.field').' '.input('param.order');
		}else{
			$order = 'member_commissionlog.id desc';
		}
        $page = input('param.page')?:1;
        $limit = input('param.limit')?:10;
        if($this->financelog_query_type==0) {
            //连表member查询
            $where = [];
            $where[] = ['member_commissionlog.aid', '=', aid];

            if (input('param.nickname')) $where[] = ['member.nickname', 'like', '%' . trim(input('param.nickname')) . '%'];
            if (input('param.mid')) $where[] = ['member_commissionlog.mid', '=', trim(input('param.mid'))];
            if (input('?param.status') && input('param.status') !== '') $where[] = ['member_commissionlog.status', '=', input('param.status')];
            if (input('param.fhtype')) $where[] = ['member_commissionlog.fhtype', '=', trim(input('param.fhtype'))];
            if (input('param.fhid')) $where[] = ['member_commissionlog.fhid', '=', trim(input('param.fhid'))];

            if (input('param.ctime')) {
                $ctime = explode(' ~ ', input('param.ctime'));
                $where[] = ['member_commissionlog.createtime', '>=', strtotime($ctime[0])];
                $where[] = ['member_commissionlog.createtime', '<', strtotime($ctime[1])];
            }
            if(input('param.remark')){
                $where[] = ['member_commissionlog.remark','like','%'.trim(input('param.remark')).'%'];
            }
            $list = Db::name('member_commissionlog')->alias('member_commissionlog')->field('member.nickname,member.headimg,member_commissionlog.*')
                ->join('member member', 'member.id=member_commissionlog.mid')->where($where)->order($order)->page($page, $limit)->select()->toArray();
            $count = Db::name('member_commissionlog')->alias('member_commissionlog')->field('member.nickname,member.headimg,member_commissionlog.*')
                ->join('member member', 'member.id=member_commissionlog.mid')->where($where)->order($order)->count();
            $title = array();
            $title[] = t('会员') . '信息';
            $title[] = '变更金额';
            $title[] = '变更后金额';
            $title[] = '变更时间';
            if (getcustom('yx_cashback_expiration')) {
                $title[] = '过期时间';
            }
            $title[] = '备注';
            $title[] = '操作员';
            $data = array();
            $moeny_weishu = $this->money_weishu;
            foreach ($list as $v) {
                $tdata = array();
                $tdata[] = $v['nickname'] . '(' . t('会员') . 'ID:' . $v['mid'] . ')';
                $tdata[] = dd_money_format($v['commission'], $moeny_weishu);
                $tdata[] = dd_money_format($v['after'], $moeny_weishu);
                $tdata[] = date('Y-m-d H:i:s', $v['createtime']);
                if (getcustom('yx_cashback_expiration')) {
                    $tdata[] = $v['expire_time'] ? date('Y-m-d H:i:s', $v['expire_time']) : '';
                }
                $tdata[] = $v['remark'];

                $un = '';
                if ($v['uid']) {
                    $un = Db::name('admin_user')->where('id', $v['uid'])->where('aid', aid)->value('un');
                    $un .= $un ?? '已失效';
                    $un .= '(操作员ID:' . $v['uid'] . ')';
                }
                $tdata[] = $un;

                $data[] = $tdata;
            }
        }else{
            //独立查询
            $where = [];
            $where[] = ['member_commissionlog.aid', '=', aid];

            $where_m = [];
            if(input('param.nickname')) $where_m[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if($where_m){
                $mids = Db::name('member')->alias('member')->where($where_m)->column('id');
                if(!$mids){
                    $mids = ['-1'];
                }
                $where[] = ['member_commissionlog.mid','in',$mids];
            }
            if (input('param.mid')) $where[] = ['member_commissionlog.mid', '=', trim(input('param.mid'))];
            if (input('?param.status') && input('param.status') !== '') $where[] = ['member_commissionlog.status', '=', input('param.status')];
            if (input('param.fhtype')) $where[] = ['member_commissionlog.fhtype', '=', trim(input('param.fhtype'))];
            if (input('param.fhid')) $where[] = ['member_commissionlog.fhid', '=', trim(input('param.fhid'))];

            if (input('param.ctime')) {
                $ctime = explode(' ~ ', input('param.ctime'));
                $where[] = ['member_commissionlog.createtime', '>=', strtotime($ctime[0])];
                $where[] = ['member_commissionlog.createtime', '<', strtotime($ctime[1])];
            }

            if(input('param.remark')){
                $where[] = ['member_commissionlog.remark','like','%'.trim(input('param.remark')).'%'];
            }
            $list = Db::name('member_commissionlog')->alias('member_commissionlog')->field('member_commissionlog.*')
                ->where($where)->order($order)->page($page, $limit)->select()->toArray();
            $count = Db::name('member_commissionlog')->alias('member_commissionlog')->field('member_commissionlog.*')
                ->where($where)->order($order)->count();
            $title = array();
            $title[] = t('会员') . '信息';
            $title[] = '变更金额';
            $title[] = '变更后金额';
            $title[] = '变更时间';
            if (getcustom('yx_cashback_expiration')) {
                $title[] = '过期时间';
            }
            $title[] = '备注';
            $title[] = '操作员';
            $data = array();
            $moeny_weishu = $this->money_weishu;
            foreach ($list as $v) {
                $member = Db::name('member')->where('id',$v['mid'])->where('aid',aid)->find();
                $v['nickname'] = $member['nickname'];
                $v['headimg'] = $member['headimg'];
                $tdata = array();
                $tdata[] = $v['nickname'] . '(' . t('会员') . 'ID:' . $v['mid'] . ')';
                $tdata[] = dd_money_format($v['commission'], $moeny_weishu);
                $tdata[] = dd_money_format($v['after'], $moeny_weishu);
                $tdata[] = date('Y-m-d H:i:s', $v['createtime']);
                if (getcustom('yx_cashback_expiration')) {
                    $tdata[] = $v['expire_time'] ? date('Y-m-d H:i:s', $v['expire_time']) : '';
                }
                $tdata[] = $v['remark'];

                $un = '';
                if ($v['uid']) {
                    $un = Db::name('admin_user')->where('id', $v['uid'])->where('aid', aid)->value('un');
                    $un .= $un ?? '已失效';
                    $un .= '(操作员ID:' . $v['uid'] . ')';
                }
                $tdata[] = $un;

                $data[] = $tdata;
            }
        }
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	//佣金明细删除
	public function commissionlogdel(){
		$ids = input('post.ids/a');
		Db::name('member_commissionlog')->where('aid',aid)->where('id','in',$ids)->delete();
		\app\common\System::plog('删除佣金明细'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//提现记录
	public function withdrawlog(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = 'member_commission_withdrawlog.'.input('param.field').' '.input('param.order');
			}else{
				$order = 'member_commission_withdrawlog.id desc';
			}
			$where = array();
			$where[] = ['member_commission_withdrawlog.aid','=',aid];

			if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
			if(input('param.mid')) $where[] = ['member_commission_withdrawlog.mid','=',trim(input('param.mid'))];
			if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commission_withdrawlog.status','=',input('param.status')];

            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['member_commission_withdrawlog.createtime','>=',strtotime($ctime[0])];
                $where[] = ['member_commission_withdrawlog.createtime','<',strtotime($ctime[1])];
            }
            if(input('id')){
                $where[] = ['member_commission_withdrawlog.id','=',input('id')];
            }
            if(getcustom('commission_withdraw_tax')) {
                if (input('tax_id')) {
                    $where[] = ['member_commission_withdrawlog.tax_id', '=', input('tax_id')];
                }
                if (input('?param.tax_status') && input('param.tax_status')!=='') {
                    $where[] = ['member_commission_withdrawlog.tax_status', '=', input('tax_status')];
                }
            }

            $field = 'member.nickname,member.headimg,member.tel,member.realname,member.usercard,member_commission_withdrawlog.*';
            if(getcustom('fuwu_usercenter')){
                $field .= ',member.fuwu_uid';
            }
			$count = 0 + Db::name('member_commission_withdrawlog')->alias('member_commission_withdrawlog')->field($field)->join('member member','member.id=member_commission_withdrawlog.mid')->where($where)->count();
			$data = Db::name('member_commission_withdrawlog')->alias('member_commission_withdrawlog')->field($field)->join('member member','member.id=member_commission_withdrawlog.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();

			// $comwithdrawbl = $this->adminSet['comwithdrawbl'];
			foreach($data as $k=>$v){
				if( !getcustom('fengdanjiangli') ){
					$data[$k]['paymoney'] = $v['money'];
					$data[$k]['tomoney'] = 0;
				}
                if(strtolower($v['wx_state'])=='fail'){
                    //获取失败原因
                    $reason_arr = explode('转账失败',$v['reason']);
                    if($reason_arr[1]){
                        $reason_msg = \app\common\Wxpay::transfer_fail_reason_msg($reason_arr[1]);
                        $data[$k]['reason'] = '转账失败:'.$reason_msg;
                    }
                }
                if(getcustom('fuwu_usercenter')){
                    //所属服务中心
                    $fuwu_name = '';
                    if($v['fuwu_uid']){
                        $admin_user = Db::name('admin_user')->where('aid',aid)->where('is_fuwu',1)->where('id',$v['fuwu_uid'])->find();
                        if($admin_user){
                            $fuwu_name = $admin_user['fuwu_name'];
                        }
                    }
                    $data[$k]['fuwu_name'] = $fuwu_name;
                }
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		return View::fetch();
    }
    //快商小额通推送记录
	public function withdrawlogxiaoetong(){
		if(getcustom('transfer_farsion')){
			if(request()->isAjax()){
				$page = input('param.page');
				$limit = input('param.limit');
				if(input('param.field') && input('param.order')){
					$order = 'member_withdrawlog_xiaoetong.'.input('param.field').' '.input('param.order');
				}else{
					$order = 'member_withdrawlog_xiaoetong.id desc';
				}
				$where = [];
				$where[] = ['member_withdrawlog_xiaoetong.aid','=',aid];
				$where[] = ['member_withdrawlog_xiaoetong.withdraw_type','=','佣金提现'];
				if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
				if(input('param.mid')) $where[] = ['member_withdrawlog_xiaoetong.mid','=',trim(input('param.mid'))];
				if(input('?param.status') && input('param.status')!=='') $where[] = ['member_withdrawlog_xiaoetong.status','=',input('param.status')];
				$count = 0 + Db::name('member_withdrawlog_xiaoetong')->alias('member_withdrawlog_xiaoetong')->field('member.nickname,member.headimg,member.tel,member.realname,member.usercard,member_withdrawlog_xiaoetong.*')->join('member member','member.id=member_withdrawlog_xiaoetong.mid')->where($where)->count();
				$data = Db::name('member_withdrawlog_xiaoetong')->alias('member_withdrawlog_xiaoetong')->field('member.nickname,member.headimg,member.tel,member.realname,member.usercard,member_withdrawlog_xiaoetong.*')->join('member member','member.id=member_withdrawlog_xiaoetong.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
				return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
			}
		}
		return View::fetch();
    }
	//提现记录导出
	public function withdrawlogexcel(){
		if(input('param.field') && input('param.order')){
			$order = 'member_commission_withdrawlog.'.input('param.field').' '.input('param.order');
		}else{
			$order = 'member_commission_withdrawlog.id desc';
		}
        $page = input('param.page')?:1;
        $limit = input('param.limit')?:10;
		$where = [];
		$where[] = ['member_commission_withdrawlog.aid','=',aid];

		if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
		if(input('param.mid')) $where[] = ['member_commission_withdrawlog.mid','=',trim(input('param.mid'))];
		if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commission_withdrawlog.status','=',input('param.status')];

        if(input('param.ctime') ){
            $ctime = explode(' ~ ',input('param.ctime'));
            $where[] = ['member_commission_withdrawlog.createtime','>=',strtotime($ctime[0])];
            $where[] = ['member_commission_withdrawlog.createtime','<',strtotime($ctime[1])];
        }
        $field = 'member.nickname,member.headimg,member.tel,member.realname,member.usercard,member_commission_withdrawlog.*';
        if(getcustom('fuwu_usercenter')){
            $field .= ',member.fuwu_uid';
        }
		$list = Db::name('member_commission_withdrawlog')->alias('member_commission_withdrawlog')
            ->field($field)
            ->join('member member','member.id=member_commission_withdrawlog.mid')->where($where)->order($order)->page($page,$limit)->select()->toArray();
        $count = Db::name('member_commission_withdrawlog')->alias('member_commission_withdrawlog')
            ->field($field)
            ->join('member member','member.id=member_commission_withdrawlog.mid')->where($where)->order($order)->count();
		$title = array();
		$title[] = t('会员').'信息';
		if(getcustom('fuwu_usercenter')){
            $title[] = '所属'.t('服务中心');
        }
        $title[] = '手机号';
		$title[] = '提现金额';
		$title[] = '打款金额';
		$title[] = '提现方式';
		$title[] = '收款账号';
        $title[] = '身份信息';
		$title[] = '提现时间';
		$title[] = '状态';
		$data = array();
		foreach($list as $v){
			$tdata = array();
			$tdata[] = $v['nickname'].'('.t('会员').'ID:'.$v['mid'].')';
			if(getcustom('fuwu_usercenter')){
                //所属服务中心
                $fuwu_name = '';
                if($v['fuwu_uid']){
                    $admin_user = Db::name('admin_user')->where('aid',aid)->where('is_fuwu',1)->where('id',$v['fuwu_uid'])->find();
                    if($admin_user){
                        $fuwu_name = $admin_user['fuwu_name'];
                    }
                }
                $tdata[] = $fuwu_name;
            }
            $tdata[] = $v['tel'];
			$tdata[] = $v['txmoney'];
			$tdata[] = $v['money'];
			$tdata[] = $v['paytype'];
			if($v['paytype'] == '支付宝'){
				$tdata[] = $v['aliaccountname'].' '.$v['aliaccount'];
			}elseif($v['paytype'] == '银行卡'){
				$tdata[] = $v['bankname'] . ' - ' .$v['bankcarduser']. ' - '.$v['bankcardnum'];
			}else{
				$tdata[] = '';
			}
            $tdata[] = $v['realname'].' '.$v['usercard'];
			$tdata[] = date('Y-m-d H:i:s',$v['createtime']);
			$st = '';
			if($v['status']==0){
				$st = '审核中';
			}elseif($v['status']==1){
				$st = '已审核';
			}elseif($v['status']==2){
				$st = '已驳回';
			}elseif($v['status']==3){
				$st = '已打款';
			}
			$tdata[] = $st;
			$data[] = $tdata;
		}
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	//提现记录改状态
	public function withdrawlogsetst(){
		$id = input('post.id/d');
        $st = input('post.st');
		$reason = input('post.reason');
		$info = Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->find();

		if(getcustom('fengdanjiangli')){
			$paymoney = $info['paymoney'];
			$tomoney = $info['tomoney'];
		}else{
			$paymoney = $info['money'];
			$tomoney = 0;
		}

        if(getcustom('commission_withdraw_score_conversion')){
            $conversion_score = $info['conversion_score'];
        }
        if(getcustom('commission_withdraw_tax')){
            //待报税的不允许审核通过
            if($info['tax_status']==0 && $st!=2){
                return json(['status'=>0,'msg'=>'待报税的提现不能审核通过']);
            }
        }
		if($st==10){//微信打款
			if($info['status']!=1) return json(['status'=>0,'msg'=>'已审核状态才能打款']);

			Db::startTrans();
            try {
                $optstatus = false;//操作状态
                $msg       = '操作失败';
                $admin_set = $this->adminSet;
                if($admin_set['wx_transfer_type']==1){
                    //使用了新版的商家转账功能
                    $paysdk = new WxPayV3(aid,$info['mid'],$info['platform']);
                    $rs = $paysdk->transfer($info['ordernum'],$paymoney,'',t('佣金').'提现','member_commission_withdrawlog',$info['id']);
                    if($rs['status']==1){
                        $data = [
                            'status' => $rs['data']['state']=='SUCCESS'?'3':'4',//状态改为处理中，用户确认收货后再改为已打款
                            'wx_package_info' => $rs['data']['package_info'],//用户确认页面的信息
                            'wx_state' => $rs['data']['state'],//转账状态
                            'wx_transfer_bill_no' => $rs['data']['transfer_bill_no'],//微信单号
                        ];
                        Db::name('member_commission_withdrawlog')->where('id',$info['id'])->update($data);
                    }else{
                        $data = [
                            'wx_transfer_msg' => $rs['msg'],
                        ];
                        Db::name('member_commission_withdrawlog')->where('id',$info['id'])->update($data);
                    }
                    $msg = $rs['msg']??'操作成功';
                }else {
                    $rs = \app\common\Wxpay::transfers(aid, $info['mid'], $paymoney, $info['ordernum'], $info['platform'], t('佣金') . '提现');
                }
                if($rs && $rs['status'] == 1){
                    $optstatus = true;

                    if($tomoney > 0){
                    	$optstatus = false;
                        $addmoney = \app\common\Member::addmoney(aid,$info['mid'],$tomoney,t('佣金').'提现');
                        if($addmoney && $addmoney['status'] ==1){
                            $optstatus = true;
                        }else{
                            $msg = $addmoney && $addmoney['msg']?$addmoney['msg']:'添加'.t('会员').'余额失败';
                        }
                    }

                    if(isset($conversion_score) && $info['conversion_score'] > 0){
                        \app\common\Member::addscore(aid,$info['mid'],$info['conversion_score'],t('佣金').'提现转换'.t('积分'));
                    }

                    if($optstatus && $admin_set['wx_transfer_type']==0){
                        $sql = Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>3,'paytime'=>time(),'paynum'=>$rs['resp']['payment_no']]);
                        if(!$sql){
                            $optstatus = false;
                            $msg       = '操作失败';
                        }else{
                            $msg = $rs['msg']?$rs['msg']:'操作成功';
                        }
                    }
                    //记录用户累计提现
                    if(getcustom('yx_cashback_yongjin')){
                        Db::name('member')->where('id',$info['mid'])->inc('cash_yongji_total',$info['txmoney'])->update();
                    }

                }else{
                    $msg = $rs && $rs['msg']?$rs['msg']:'提现失败';
                }
            } catch (\Exception $e) {
                Db::rollback();
                return json(['status'=>0,'msg'=>$msg]);
            }

            if($optstatus){
                Db::commit();

                //处理发送信息
                $this->deal_sendinfo($info,'微信打款');
                \app\common\System::plog('佣金提现微信打款'.$id);

                return json(['status'=>1,'msg'=>$msg]);
            }else{
                Db::rollback();
                return json(['status'=>0,'msg'=>$msg]);
            }
		}else if($st == 20){
            if(getcustom('pay_adapay')){
                if($info['status']!=1) return json(['status'=>0,'msg'=>'已审核状态才能打款']);
                $adapay = Db::name('adapay_member')->where('aid',aid)->where('mid',$info['mid'])->find();

                Db::startTrans();
                try {
                    $optstatus = false;//操作状态
                    $msg       = '操作失败';//
                    $reason    = '';//

                    $rs = \app\custom\AdapayPay::balancePay(aid,'h5',$adapay['member_id'],$info['ordernum'],$paymoney);
                    if($rs && $rs['status'] == 1){
                        //从用户余额中进行提现到银行卡
                        $drs = \app\custom\AdapayPay::drawcash(aid,'h5',$adapay['member_id'],$info['ordernum'],$paymoney);
                        if($drs && $drs['status'] == 1){
                            $optstatus = true;

                            if($tomoney > 0){
                                $optstatus = false;
                                $addmoney = \app\common\Member::addmoney(aid,$info['mid'],$tomoney,t('佣金').'提现');
                                if($addmoney && $addmoney['status'] ==1){
                                    $optstatus = true;
                                }else{
                                    $msg = $addmoney && $addmoney['msg']?$addmoney['msg']:'添加'.t('会员').'余额失败';
                                }
                            }

                            if(isset($conversion_score) && $info['conversion_score'] > 0){
                                \app\common\Member::addscore(aid,$info['mid'],$info['conversion_score'],t('佣金').'提现转换'.t('积分'));
                            }

                            if($optstatus){
                                $sql = Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>3,'paytime'=>time(),'paynum'=>$rs['data']['balance_seq_id'],'reason'=>'']);
                                if(!$sql){
                                    $optstatus = false;
                                    $msg       = '操作失败';
                                }
                            }
                        }else{
                            $msg    = $drs && $drs['msg']?$drs['msg']:'操作失败';
                            $reason = $msg;
                        }
                    }else{
                        $msg    = $rs && $rs['msg']?$rs['msg']:'操作失败';
                        $reason = $msg;
                        
                    }
                } catch (\Exception $e) {
                    Db::rollback();
                }

                if($optstatus){

                    Db::commit();

                    //处理发送信息
                    $this->deal_sendinfo($info,'汇付天下打款');
                    \app\common\System::plog('佣金提现汇付天下打款'.$id);

                    return json(['status'=>1,'msg'=>'已提交打款，请耐心等待']);
                }else{
                    Db::rollback();
                    if($reason){
                        Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$info['id'])->update(['reason'=>$reason]);
                    }
                    return json(['status'=>0,'msg'=>$msg]);
                }
            }
        }else if($st==30){
        	if(getcustom('alipay_auto_transfer')){
	        	//支付宝打款
				if($info['status']!=1) return json(['status'=>0,'msg'=>'已审核状态才能打款']);

				//查询会员信息
				$member = Db::name('member')->where('id',$info['mid'])->field('aliaccount,aliaccountname')->find();
				if(!$member){
					return json(['status'=>0,'msg'=>t('会员').'不存在']);
				}
				if(empty($info['aliaccount']) || empty($info['aliaccountname']) ){
					return json(['status'=>0,'msg'=>t('会员').'支付宝信息不完整']);
				}
				
				Db::startTrans();
	            try {
	                $optstatus = false;//操作状态
	                $msg       = '操作失败';

	                $rs = \app\common\Alipay::transfers(aid,$info['ordernum'],$paymoney,t('佣金').'提现',$info['aliaccount'],$info['aliaccountname'],t('佣金').'提现');
	                if($rs && $rs['status'] == 1){
	                    $optstatus = true;

	                    if($tomoney > 0){
	                    	$optstatus = false;
	                        $addmoney = \app\common\Member::addmoney(aid,$info['mid'],$tomoney,t('佣金').'提现');
	                        if($addmoney && $addmoney['status'] ==1){
	                            $optstatus = true;
	                        }else{
	                            $msg = $addmoney && $addmoney['msg']?$addmoney['msg']:'添加'.t('会员').'余额失败';
	                        }
	                    }

                        if(isset($conversion_score) && $info['conversion_score'] > 0){
                            \app\common\Member::addscore(aid,$info['mid'],$info['conversion_score'],t('佣金').'提现转换'.t('积分'));
                        }

	                    if($optstatus){
	                        $sql = Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>3,'paytime'=>time(),'paynum'=>$rs['pay_fund_order_id']]);
	                        if(!$sql){
	                            $optstatus = false;
	                            $msg       = '操作失败';
	                        }else{
	                            $msg = $rs['msg']?$rs['msg']:'操作成功';
	                        }
                            //记录用户累计提现
                            if(getcustom('yx_cashback_yongjin')){
                                Db::name('member')->where('id',$info['mid'])->inc('cash_yongji_total',$info['txmoney'])->update();
                            }
	                    }

	                }else{
	                    $msg = $rs && $rs['msg']?$rs['msg']:'提现失败';
	                }
	            } catch (\Exception $e) {
	                Db::rollback();
	                return json(['status'=>0,'msg'=>$msg]);
	            }

	            if($optstatus){
	                Db::commit();

	                //处理发送信息
	                $this->deal_sendinfo($info,'支付宝打款');
	                \app\common\System::plog('佣金提现支付宝打款'.$id);

	                return json(['status'=>1,'msg'=>$msg]);
	            }else{
	                Db::rollback();
	                return json(['status'=>0,'msg'=>$msg]);
	            }
	        }
        }else if($st=='huifu'){
            if(getcustom('pay_huifu')){
                //汇付斗拱打款 银行卡代发
                if($info['status']!=1) return json(['status'=>0,'msg'=>'已审核状态才能打款']);
                //查询会员信息
                $member = Db::name('member')->where('id',$info['mid'])->find();
                if(!$member){
                    return json(['status'=>0,'msg'=>t('会员').'不存在']);
                }

                Db::startTrans();
                try {
                    $optstatus = false;//操作状态
                    $msg       = '操作失败';

                    $appinfo = \app\common\System::appinfo(aid);
                    if(empty($appinfo['huifu_sys_id'])) $appinfo = \app\common\System::appinfo(aid,'wx');
                    if(empty($appinfo['huifu_sys_id'])) $appinfo = \app\common\System::appinfo(aid,'h5');
                    if(empty($appinfo['huifu_sys_id'])) return json(['status'=>0,'msg'=>'汇付支付信息配置错误']);
                    $huifu = new \app\custom\Huifu($appinfo,aid,bid,$member['id'],t('佣金').'提现',$info['ordernum'],$paymoney);
                    $rs = $huifu->bankSurrogate($info);
                    if($rs && $rs['status'] == 1){
                        $optstatus = true;
                        if($tomoney > 0){
                            $optstatus = false;
                            $addmoney = \app\common\Member::addmoney(aid,$info['mid'],$tomoney,t('佣金').'提现');
                            if($addmoney && $addmoney['status'] ==1){
                                $optstatus = true;
                            }else{
                                $msg = $addmoney && $addmoney['msg']?$addmoney['msg']:'添加'.t('会员').'余额失败';
                            }
                        }

                        if(isset($conversion_score) && $info['conversion_score'] > 0){
                            \app\common\Member::addscore(aid,$info['mid'],$info['conversion_score'],t('佣金').'提现转换'.t('积分'));
                        }

                        if($optstatus){
                            $sql = Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>3,'paytime'=>time(),'paynum'=>$rs['pay_fund_order_id']]);
                            if(!$sql){
                                $optstatus = false;
                                $msg       = '操作失败';
                            }else{
                                $msg = $rs['msg']?$rs['msg']:'操作成功';
                            }
                            //记录用户累计提现
                            if(getcustom('yx_cashback_yongjin')){
                                Db::name('member')->where('id',$info['mid'])->inc('cash_yongji_total',$info['txmoney'])->update();
                            }
                        }

                    }else{
                        $msg = $rs && $rs['msg']?$rs['msg']:'提现失败';
                    }
                } catch (\Exception $e) {
                    Db::rollback();
                    return json(['status'=>0,'msg'=>$msg]);
                }

                if($optstatus){
                    Db::commit();

                    //处理发送信息
                    $this->deal_sendinfo($info,$info['paytype']);
                    \app\common\System::plog('佣金提现汇付斗拱打款'.$id);

                    return json(['status'=>1,'msg'=>$msg]);
                }else{
                    Db::rollback();
                    return json(['status'=>0,'msg'=>$msg]);
                }

            }
        }else if($st=='huifu_moneypay'){
            if(getcustom('pay_huifu')){
                //汇付斗拱余额打款 余额支付
                if($info['status']!=1) return json(['status'=>0,'msg'=>'已审核状态才能打款']);
                //查询会员信息
                $member = Db::name('member')->where('id',$info['mid'])->find();
                if(!$member){
                    return json(['status'=>0,'msg'=>t('会员').'不存在']);
                }
                $m_platform = $member['platform']??'wx';
                $appinfo = \app\common\System::appinfo(aid,$m_platform);
                $huifu = new \app\custom\Huifu($appinfo,aid,bid,$member['id'],t('佣金').'提现',$info['ordernum'],$info['money']);
                $rs = $huifu->moneypayTradeAcctpaymentPay($info['huifu_id'],array_merge($info,['tablename'=>'member_commission_withdrawlog']));
                if($rs['status']==0){
                    return json(['status'=>0,'msg'=>$rs['msg']]);
                }elseif($rs['status']==2){//处理中
                    Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>4,'paynum'=>$rs['resp']['hf_seq_id']]);
                    \app\common\System::plog('佣金提汇付斗拱余额打款'.$id);
                    return json(['status'=>1,'msg'=>'支付处理中，'.$rs['msg']]);
                }else{
                    $huifu->tradeSettlementEnchashmentRequest();
                    Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>3,'paytime'=>time(),'paynum'=>$rs['resp']['hf_seq_id']]);
                    //处理发送信息
                    $this->deal_sendinfo($info,'汇付天下打款');
                    \app\common\System::plog('佣金提汇付斗拱余额打款'.$id);
                    return json(['status'=>1,'msg'=>$rs['msg']]);
                }
            }
        }else if($st=='linghuoxin'){
            if(getcustom('extend_linghuoxin')){
                if($info['paytype'] == '灵活薪支付宝' || $info['paytype'] == '灵活薪银行卡'){
                    $member = Db::name('member')->where('id',$info['mid'])->where('aid',aid)->find();
                    $gopay = \app\custom\LinghuoxinCustom::gopay(aid,0,$member,$id,$info,$info['paytype'],2);
                    if($gopay && $gopay['status'] == 1){
                        $updata = [];
                        $updata['taskNo']   = $gopay['data']['taskNo'];
                        $updata['taskdata'] = json_encode($gopay['data']);
                        Db::name('member_commission_withdrawlog')->where('id',$id)->update($updata);
                        return json(['status'=>1,'msg'=>'提交成功,请等待打款','data'=>[]]);
                    }else{
                        $msg = $gopay && $gopay['msg']?$gopay['msg']:'';
                        return json(['status'=>0,'msg'=>$msg]);
                    }
                }else{
                    return json(['status'=>0,'msg'=>'提现方式错误']);
                }
            }
        }else if($st=='jingling'){
            if(getcustom('extend_jingling')){
                if($info['paytype'] == '京东灵工'){
                    $member = Db::name('member')->where('id',$info['mid'])->where('aid',aid)->find();
                    $gopay = \app\custom\JinglingCustom::gopay(aid,$member,$id,$info,$info['paytype'],'member_commission_withdrawlog');
                    if($gopay && $gopay['status'] == 1){
                        //改为处理中，等待打款回调通知
                        $updata = [];
                        $updata['status'] = 4;
                        Db::name('member_commission_withdrawlog')->where('id',$id)->update($updata);
                        return json(['status'=>1,'msg'=>'提交成功,请等待打款','data'=>[]]);
                    }else{
                        $msg = $gopay && $gopay['msg']?$gopay['msg']:'';
                        return json(['status'=>0,'msg'=>$msg]);
                    }
                }else{
                    return json(['status'=>0,'msg'=>'提现方式错误']);
                }
            }
		}elseif($st=='shangfutong'){
            if(getcustom('shangfutong_daifu')){
                if($info['status']!=1) return json(['status'=>0,'msg'=>'已审核状态才能打款']);
                $sft = new \app\custom\Shangfutong(aid);
                $rs = $sft->transfer($info,2,t('佣金').'提现');
                if($rs['status']==0){
                    Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status' => 2,'reason'=>$rs['msg']]);
                    \app\common\Member::addcommission(aid,$info['mid'],0,$info['txmoney'],t('佣金').'提现返还',0,'withdraw_back');
                    return json(['status'=>0,'msg'=>$rs['msg']]);
                }elseif($rs['status'] == 1 && $rs['data']['state'] == 2){
                    Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>3,'paytime'=>time(),'paynum'=>$rs['data']['transferId']]);
                    \app\common\System::plog('佣金提现商福通打款'.$id);
                    return json(['status'=>1,'msg'=>$rs['msg']]);
                }else{
                    //处理中 回调修改
                    Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>4,'paynum'=>$rs['data']['transferId']]);
                    \app\common\System::plog('佣金提现商福通打款'.$id);
                    return json(['status'=>1,'msg'=>'支付处理中，'.$rs['msg']]);
                }
            }
        }else{
			$up_data = [];
			$up_data['status'] = $st;
			if($reason){
				$up_data['reason'] = $reason;
			}
			Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->update($up_data);
			if($st == 2){//驳回返还佣金
                if(getcustom('commission_withdraw_need_score')){
                    if($info['need_score']>0){
                        \app\common\Member::addscore(aid,$info['mid'],$info['need_score'],t('佣金').'提现消耗返还');
                    }
                }
                if(getcustom('commission_duipeng_score_withdraw')){
                    if($info['need_commission_withdraw_score']>0){
                        \app\common\Member::add_commission_withdraw_score(aid,$info['mid'],$info['need_commission_withdraw_score'],t('佣金').'提现消耗返还');
                    }
                }
				\app\common\Member::addcommission(aid,$info['mid'],0,$info['txmoney'],t('佣金').'提现返还',0,'withdraw_back');
                if(getcustom('yx_cashback_yongjin')){
                    //还原正在返现的商品
                    Db::name('shop_order_goods_cashback')->where('id',$info['cashback_id'])->update(['cashback_yongjin'=>1]);
                }

                if(getcustom('commission_withdraw_limit') && $info['commission_withdraw_limit'] > 0){
                    //驳回后，佣金提现额度退回
                    Db::name('member')->where('aid', aid)->where('id', $info['mid'])->update(['commission_withdraw_limit' => Db::raw("commission_withdraw_limit+" . $info['commission_withdraw_limit'])]);
                }
                if(getcustom('commission_withdraw_tax')){
                    //待报税的退回后修改报税状态
                    if($info['tax_id']){
                        Db::name('member_commission_withdraw_tax')->where('id',$info['tax_id'])->update(['status'=>2]);
                    }
                }
				//提现失败通知
				$tmplcontent = [];
				$tmplcontent['first'] = '您的提现申请被商家驳回，可与商家协商沟通。';
				$tmplcontent['remark'] = $reason.'，请点击查看详情~';
				$tmplcontent['money'] = (string) round($info['txmoney'],2);
				$tmplcontent['time'] = date('Y-m-d H:i',$info['createtime']);
				\app\common\Wechat::sendtmpl(aid,$info['mid'],'tmpl_tixianerror',$tmplcontent,m_url('pages/my/usercenter'));
				//订阅消息
				$tmplcontent = [];
				$tmplcontent['amount1'] = $info['txmoney'];
				$tmplcontent['time3'] = date('Y-m-d H:i',$info['createtime']);
				$tmplcontent['thing4'] = $reason;
				
				$tmplcontentnew = [];
				$tmplcontentnew['thing1'] = '提现失败';
				$tmplcontentnew['amount2'] = $info['txmoney'];
				$tmplcontentnew['date4'] = date('Y-m-d H:i',$info['createtime']);
				$tmplcontentnew['thing12'] = $reason;
				\app\common\Wechat::sendwxtmpl(aid,$info['mid'],'tmpl_tixianerror',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);
				//短信通知
				$member = Db::name('member')->where('id',$info['mid'])->find();
				if($member['tel']){
					$tel = $member['tel'];
					\app\common\Sms::send(aid,$tel,'tmpl_tixianerror',['reason'=>$reason]);
				}
				\app\common\System::plog('佣金提现驳回'.$id);
			}
			if($st==3){


				// 提现时计算$tomoney
				if($tomoney > 0){
					\app\common\Member::addmoney(aid,$info['mid'],$tomoney,t('佣金').'提现');
				}

                if(isset($conversion_score) && $info['conversion_score'] > 0){
                    \app\common\Member::addscore(aid,$info['mid'],$info['conversion_score'],t('佣金').'提现转换'.t('积分'));
                }

                //记录用户累计提现
                if(getcustom('yx_cashback_yongjin')){
                    Db::name('member')->where('id',$info['mid'])->inc('cash_yongji_total',$info['txmoney'])->update();
                }

                //处理发送信息
	            $this->deal_sendinfo($info,$info['paytype']);
	            \app\common\System::plog('佣金提现改为已打款'.$id);
			}
            if($st == 1){
                if(getcustom('transfer_farsion')){
                    if($info['paytype'] == '小额通支付宝' || $info['paytype'] == '小额通银行卡'){
                        $field = 'id,realname,usercard,tel,bankcardnum';
                        $userinfo = Db::name('member')->field($field)->where('aid',aid)->where('id',$info['mid'])->find();
                        $xetService = new  \app\common\Xiaoetong(aid);
                        //导入数据        
                        $xet_res = $xetService->sendData($info,$userinfo,'佣金提现');
                        if($xet_res['code'] == 0){

                        }else{
                            Db::name('member_commission_withdrawlog')->where('id',$info['id'])->update(['status' => 0]);
                            return json(['status'=>0,'msg'=>'提现失败'.$xet_res['msg']]);
                        }
                    }
                }
            }
		}

		Db::commit();
		return json(['status'=>1,'msg'=>'操作成功']);
	}

    public function withdrawlogQuery()
    {
        $id = input('post.id/d');
        $info = Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id',$id)->find();
        if($info['wx_transfer_bill_no']){
            //新版微信商户转账
            $paysdk = new WxPayV3(aid,$info['mid'],$info['platform']);
            $rs = $paysdk->transfer_query($info['ordernum'],'member_commission_withdrawlog',$id);
            if($rs['status']==1){
                $result = $rs['data'];
                if($result['state']=='SUCCESS'){
                    $this->deal_sendinfo($info);
                    return json(['status'=>1,'msg'=>'打款成功！']);
                }elseif($result['state']=='CANCELLED'){//已撤销
                    return json(['status'=>1,'msg'=>'已撤销']);
                }elseif($result['state']=='FAIL'){//转账失败
                    return json(['status'=>1,'msg'=>'转账失败']);
                }else{
                    return json(['status'=>1,'msg'=>'支付处理中']);
                }
            }else{
                return json(['status'=>0,'msg'=>$rs['msg']]);
            }
        }else {
            if(getcustom('extend_jingling')){
                if($info['paytype']=='京东灵工'){
                    $rs = \app\custom\JinglingCustom::queryResult($info['aid'],$id,'member_commission_withdrawlog');
                    if($rs['status']==1){
                        $result = $rs['data'];
                        return json(['status'=>1,'msg'=>$rs['msg']]);
                    }else{
                        return json(['status'=>0,'msg'=>$rs['msg']]);
                    }
                }
            }
            $huifu = new \app\custom\Huifu([], aid, bid, $info['mid'], t('佣金') . '提现', $info['ordernum'], $info['money']);
            $rs = $huifu->moneypayTradeAcctpaymentPayQuery($info['paynum']);
            if ($rs['status'] == 0) {
                return json(['status' => 0, 'msg' => $rs['msg']]);
            } elseif ($rs['status'] == 2) {//处理中
                return json(['status' => 1, 'msg' => '支付处理中，' . $rs['msg']]);
            } else {
                $this->deal_sendinfo($info);
                return json(['status' => 1, 'msg' => $rs['msg']]);
            }
        }
    }

	//处理发送信息
	private function deal_sendinfo($info,$paytype=""){
        if(empty($paytype)){
            $paytype = $info['paytype'];
        }
		//提现成功通知
        $tmplcontent = [];
        $tmplcontent['first']  = '您的提现申请已打款，请留意查收';
        $tmplcontent['remark'] = '请点击查看详情~';
        $tmplcontent['money']  = (string) round($info['money'],2);
        $tmplcontent['timet']  = date('Y-m-d H:i',$info['createtime']);
        $tempconNew = [];
        $tempconNew['amount2'] = (string) round($info['money'],2);//提现金额
        $tempconNew['time3'] = date('Y-m-d H:i',$info['createtime']);//提现时间
        \app\common\Wechat::sendtmpl(aid,$info['mid'],'tmpl_tixiansuccess',$tmplcontent,m_url('pages/my/usercenter'),$tempconNew);
        //订阅消息
        $tmplcontent = [];
        $tmplcontent['amount1'] = $info['money'];
        $tmplcontent['thing3']  = $paytype;
        $tmplcontent['time5']   = date('Y-m-d H:i');
        
        $tmplcontentnew = [];
        $tmplcontentnew['amount3'] = $info['money'];
        $tmplcontentnew['phrase9'] = $paytype;
        $tmplcontentnew['date8']   = date('Y-m-d H:i');
        \app\common\Wechat::sendwxtmpl(aid,$info['mid'],'tmpl_tixiansuccess',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);
        //短信通知
        $member = Db::name('member')->where('id',$info['mid'])->find();
        if($member['tel']){
            $tel = $member['tel'];
            \app\common\Sms::send(aid,$tel,'tmpl_tixiansuccess',['money'=>$info['money']]);
        }
	}

	//提现记录删除
	public function withdrawlogdel(){
		$ids = input('post.ids/a');
		Db::name('member_commission_withdrawlog')->where('aid',aid)->where('id','in',$ids)->delete();
		\app\common\System::plog('佣金提现记录删除'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}

    //冻结佣金记录
    public function xiaofei(){
	    if(getcustom('commission_xiaofei')){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'l.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'l.id desc';
                }
                $where = [];
                $where[] = ['l.aid','=',aid];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['l.mid','=',trim(input('param.mid'))];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['l.status','=',input('param.status')];
                $count = 0 + Db::name('member_xiaofei_money_log')
                        ->alias('l')
                        ->field('member.nickname,member.headimg,l.*')
                        ->join('member member','member.id=l.mid')
                        ->where($where)->count();
                $data = Db::name('member_xiaofei_money_log')
                    ->alias('l')
                    ->field('member.nickname,member.headimg,l.*')
                    ->join('member member','member.id=l.mid')
                    ->where($where)->page($page,$limit)->order($order)->select()->toArray();

                foreach($data as $k=>$v){

                    if($v['frommid']){
                        $frommember = Db::name('member')->where('id',$v['frommid'])->find();
                        if($frommember){
                            $data[$k]['fromheadimg'] = $frommember['headimg'];
                            $data[$k]['fromnickname'] = $frommember['nickname'];
                        }
                    }
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            return View::fetch();
        }
    }

    //冻结佣金导出
    public function xiaofeilogexcel(){
        if(getcustom('commission_xiaofei')) {
            if (input('param.field') && input('param.order')) {
                $order = 'l.' . input('param.field') . ' ' . input('param.order');
            } else {
                $order = 'l.id desc';
            }
            $page = input('param.page')?:1;
            $limit = input('param.limit')?:10;
            $where = [];
            $where[] = ['l.aid', '=', aid];

            if (input('param.nickname')) $where[] = ['member.nickname', 'like', '%' . trim(input('param.nickname')) . '%'];
            if (input('param.mid')) $where[] = ['l.mid', '=', trim(input('param.mid'))];
            $list = Db::name('member_xiaofei_money_log')
                ->alias('l')
                ->field('member.nickname,member.headimg,l.*')
                ->join('member member', 'member.id=l.mid')->where($where)->order($order)->page($page,$limit)->select()->toArray();
            $count = Db::name('member_xiaofei_money_log')
                ->alias('l')
                ->field('member.nickname,member.headimg,l.*')
                ->join('member member', 'member.id=l.mid')->where($where)->count();
            $title = array();
            $title[] = t('会员') . '信息';
            $title[] = '变更金额';
            $title[] = '变更后金额';
            $title[] = '变更时间';
            $title[] = '备注';
            $data = array();
            $moeny_weishu = $this->money_weishu;
            foreach ($list as $v) {
                $tdata = array();
                $tdata[] = $v['nickname'] . '(' . t('会员') . 'ID:' . $v['mid'] . ')';
                $tdata[] = dd_money_format($v['commission'], $moeny_weishu);
                $tdata[] = dd_money_format($v['after'], $moeny_weishu);
                $tdata[] = date('Y-m-d H:i:s', $v['createtime']);
                $tdata[] = $v['remark'];
                $data[] = $tdata;
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
            $this->export_excel($title, $data);
        }
    }

    //冻结佣金记录删除
    public function xiaofeilogdel(){
        if(getcustom('commission_xiaofei')) {
            $ids = input('post.ids/a');
            Db::name('member_xiaofei_money_log')->where('aid', aid)->where('id', 'in', $ids)->delete();
            \app\common\System::plog('删除冻结佣金明细' . implode(',', $ids));
            return json(['status' => 1, 'msg' => '删除成功']);
        }
    }

    //佣金上限明细
    public function maxlog(){
	    if(getcustom('member_commission_max')){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'l.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'l.id desc';
                }
                $where = [];
                $where[] = ['l.aid','=',aid];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['l.mid','=',trim(input('param.mid'))];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['l.status','=',input('param.status')];
                if(input('?param.in_type') && input('param.in_type')!==''){
                    $where[] = ['l.in_type','=',input('param.in_type')];
                }

                $count = 0 + Db::name('member_commissionmax_log')->alias('l')->field('member.nickname,member.headimg,l.*')
                        ->join('member member','member.id=l.mid')->where($where)->count();
                $data = Db::name('member_commissionmax_log')->alias('l')->field('member.nickname,member.headimg,l.*')
                    ->join('member member','member.id=l.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                foreach ($data as $key=>$val){

                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            return View::fetch();
        }
    }
    //佣金上限记录删除
    public function commission_max_del(){
        if(getcustom('member_commission_max')) {
            $ids = input('post.ids/a');
            Db::name('member_commissionmax_log')->where('aid', aid)->where('id', 'in', $ids)->delete();
            \app\common\System::plog('删除佣金上限记录' . implode(',', $ids));
            return json(['status' => 1, 'msg' => '删除成功']);
        }
    }


    public function forzengxcommissionlog(){
	    if(getcustom('member_forzengxcommission')){
	    	//冻结的贡献值佣金
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'member_forzengxcommissionlog.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'member_forzengxcommissionlog.id desc';
                }
                $where = array();
                $where[] = ['member_forzengxcommissionlog.aid','=',aid];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['member_forzengxcommissionlog.mid','=',trim(input('param.mid'))];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['member_forzengxcommissionlog.status','=',input('param.status')];
                $count = 0 + Db::name('member_forzengxcommissionlog')->alias('member_forzengxcommissionlog')->field('member.nickname,member.headimg,member_forzengxcommissionlog.*')->join('member member','member.id=member_forzengxcommissionlog.mid')->where($where)->count();
                $data = Db::name('member_forzengxcommissionlog')->alias('member_forzengxcommissionlog')->field('member.nickname,member.headimg,member_forzengxcommissionlog.*')->join('member member','member.id=member_forzengxcommissionlog.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }

            return View::fetch();
        }
    }

    public function xianjinlog(){
        if(getcustom('commission_xianjin_percent')){
            //现金明细
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'l.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'l.id desc';
                }
                $where = array();
                $where[] = ['l.aid','=',aid];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['l.mid','=',trim(input('param.mid'))];
                $count = 0 + Db::name('member_xianjinlog')->alias('l')->field('member.nickname,member.headimg,l.*')->join('member member','member.id=l.mid')->where($where)->count();
                $data = Db::name('member_xianjinlog')->alias('l')->field('member.nickname,member.headimg,l.*')->join('member member','member.id=l.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                if($data){
                    foreach($data as &$v){
                        $v['un'] = '';
                        if($v['uid']){
                            $un = Db::name('admin_user')->where('id',$v['uid'])->where('aid',aid)->value('un');
                            $v['un'] = $un??'已失效';
                        }
                    }
                    unset($v);
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            return View::fetch();
        }
    }

    public function xianjinrechargelog(){
        if(getcustom('commission_xianjin_percent')){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'xianjin_recharge_order.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'xianjin_recharge_order.id desc';
                }
                $where = [];
                $where[] = ['xianjin_recharge_order.aid','=',aid];

                $where_status = [];

                $where_status[] = ['xianjin_recharge_order.status','=',1];
                $where[] = ['xianjin_recharge_order.paytype','<>','null'];
                $status = input('param.status');
                $transfer_check = input('param.transfer_check');
                if(isset($transfer_check) && $transfer_check != '') {
                    if($transfer_check == 0) {
                        $where[] = ['xianjin_recharge_order.transfer_check','=',$transfer_check];
                        $where[] = ['xianjin_recharge_order.paytypeid','=',5];
                        $where[] = ['xianjin_recharge_order.paytype','<>','随行付支付'];
                    }else{
                        $where[] = ['xianjin_recharge_order.transfer_check','=',$transfer_check];
                    }
                }
                if($status == 1){
                    $where[] = ['xianjin_recharge_order.status','=',1];
                    $where_status = [];
                }elseif($status == 2){
                    $where[] = ['xianjin_recharge_order.status','=',0];
                    $where[] = ['xianjin_recharge_order.paytypeid','=',5];
                    $where[] = ['xianjin_recharge_order.paytype','<>','随行付支付'];
                }
                //$where[] = ['xianjin_recharge_order.status','=',1];

                if(input('param.id')) $where[] = ['xianjin_recharge_order.id','=',trim(input('param.id'))];
                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['xianjin_recharge_order.mid','=',trim(input('param.mid'))];
                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['xianjin_recharge_order.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['xianjin_recharge_order.createtime','<',strtotime($ctime[1]) ];
                }
                $count = 0 + Db::name('xianjin_recharge_order')->alias('xianjin_recharge_order')->field('member.nickname,member.headimg,xianjin_recharge_order.*')->join('member member','member.id=xianjin_recharge_order.mid')->where($where)->count();
                $data = Db::name('xianjin_recharge_order')->alias('xianjin_recharge_order')->field('member.nickname,member.headimg,xianjin_recharge_order.*')->join('member member','member.id=xianjin_recharge_order.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                foreach ($data as &$v){
                    $v['payorder'] = Db::name('payorder')->where('aid',aid)->where('orderid',$v['id'])->where('type','xianjin_recharge')->find();

	                $v['money_recharge_transfer'] = true;
	                $v['payorder_check_status'] = Db::name('payorder')->where('aid',aid)->where('type','xianjin_recharge')->where('orderid',$v['id'])->value('check_status');

                    if($v['status']==1){
                        $v['status_name'] = '<span style="color:green">充值成功</span>';
                    }else{
                        if($v['paytypeid'] == 5 && $v['paytype'] != '随行付支付'){
	                        if($v['transfer_check'] == 1){
	                            if($v['payorder_check_status'] == 2){
	                                $v['status_name'] = '<span style="color:#FC5531">凭证被驳回</span>';
	                            }else if($v['payorder_check_status'] == 1){
	                                $v['status_name'] = '<span style="color:#FC5531">审核通过</span>';
	                            }else{
	                                $v['status_name'] = '<span style="color:orange">凭证待审核</span>';
	                            }
	                        }else if($v['transfer_check'] == -1){
	                            $v['status_name'] = '<span style="color:red">已驳回</span>';
	                        }else {
	                            $v['status_name'] = '<span style="color:#888">待审核</span>';
	                        }
	                    }else{
	                        $v['status_name'] = '<span style="color:#888">充值失败</span>';
	                    }
                    }
                }
                $tdata = [];
                $total_money =  Db::name('xianjin_recharge_order')->alias('xianjin_recharge_order')->field('member.nickname,member.headimg,xianjin_recharge_order.*')->join('member member','member.id=xianjin_recharge_order.mid')->where($where)->where($where_status)->sum('xianjin_recharge_order.money');
                $tdata['total_money']  =$total_money;
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'tdata'=>$tdata]);
            }
            return View::fetch();
        }
    }

    public function xianjinrechargelogexcel(){
        if(getcustom('commission_xianjin_percent')){
            if(input('param.field') && input('param.order')){
                $order = 'xianjin_recharge_order.'.input('param.field').' '.input('param.order');
            }else{
                $order = 'xianjin_recharge_order.id desc';
            }
            $page = input('param.page')?:1;
            $limit = input('param.limit')?:10;
            $where = [];
            $where[] = ['xianjin_recharge_order.aid','=',aid];

            $where_status = [];
            $where_status[] = ['xianjin_recharge_order.status','=',1];
            $where[] = ['xianjin_recharge_order.paytype','<>','null'];
            $status = input('param.status');
            $transfer_check = input('param.transfer_check');
            if(isset($transfer_check) && $transfer_check != '') {
                if($transfer_check == 0) {
                    $where[] = ['xianjin_recharge_order.transfer_check','=',$transfer_check];
                    $where[] = ['xianjin_recharge_order.paytypeid','=',5];
                    $where[] = ['xianjin_recharge_order.paytype','<>','随行付支付'];
                }else{
                    $where[] = ['xianjin_recharge_order.transfer_check','=',$transfer_check];
                }
            }
            if($status == 1){
                $where[] = ['xianjin_recharge_order.status','=',1];
                $where_status = [];
            }elseif($status == 2){
                $where[] = ['xianjin_recharge_order.status','=',0];
                $where[] = ['xianjin_recharge_order.paytypeid','=',5];
                $where[] = ['xianjin_recharge_order.paytype','<>','随行付支付'];
            }
            //$where[] = ['xianjin_recharge_order.status','=',1];

            if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if(input('param.mid')) $where[] = ['xianjin_recharge_order.mid','=',trim(input('param.mid'))];
            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['xianjin_recharge_order.createtime','>=',strtotime($ctime[0])];
                $where[] = ['xianjin_recharge_order.createtime','<',strtotime($ctime[1]) + 86400];
            }

            $list = Db::name('xianjin_recharge_order')->alias('xianjin_recharge_order')->field('member.nickname,member.headimg,xianjin_recharge_order.*')
                ->join('member member','member.id=xianjin_recharge_order.mid')
                ->where($where)->order($order)
                ->page($page,$limit)
                ->select()->toArray();
            $count = Db::name('xianjin_recharge_order')->alias('xianjin_recharge_order')->field('member.nickname,member.headimg,xianjin_recharge_order.*')
                ->join('member member','member.id=xianjin_recharge_order.mid')
                ->where($where)->order($order)
                ->count();
            $total_money =  Db::name('xianjin_recharge_order')->alias('xianjin_recharge_order')->field('member.nickname,member.headimg,xianjin_recharge_order.*')->join('member member','member.id=xianjin_recharge_order.mid')->where($where)->where($where_status)->sum('xianjin_recharge_order.money');
            $title = array();
            $title[] = t('会员').'信息';

            $title[] = '充值金额';
            $title[] = '充值时间';
            $title[] = '支付方式';
            $title[] = '付款单号';
            $title[] = '付款时间';
            $title[] = '状态';
            $data = array();
            foreach($list as $v){

                if($v['status']==1){
                    $v['status_name'] = '充值成功';
                }else {
                    if ($v['paytypeid'] == 5 && $v['paytype'] != '随行付支付') {
	                    $v['payorder_check_status'] = Db::name('payorder')->where('aid', aid)->where('type', 'xianjin_recharge')->where('orderid', $v['id'])->value('check_status');
	                    if ($v['transfer_check'] == 1) {
	                        if ($v['payorder_check_status'] == 2) {
	                            $v['status_name'] = '凭证被驳回';
	                        } else if ($v['payorder_check_status'] == 1) {
	                            $v['status_name'] = '审核通过';
	                        } else {
	                            $v['status_name'] = '凭证待审核';
	                        }
	                    } else if ($v['transfer_check'] == -1) {
	                        $v['status_name'] = '已驳回';
	                    } else {
	                        $v['status_name'] = '待审核';
	                    }
	                } else {
	                    $v['status_name'] = '充值失败';
	                }
                }

                $tdata = array();
                $tdata[] = $v['nickname'].'('.t('会员').'ID:'.$v['mid'].')';

                $tdata[] = $v['money'];
                $tdata[] = date('Y-m-d H:i:s',$v['createtime']);
                $tdata[] = $v['paytype'];
                $tdata[] = $v['paynum'];
                $tdata[] = $v['paytime'] ? date('Y-m-d H:i:s',$v['paytime']) : '';
                $tdata[] = $v['status_name'];
                $data[] = $tdata;
            }
            if(!$data){ //最后一页没有数据的时候再追加，放到最后
                $data[]= [
                    '',
                    '',
                    '',
                    '',
                    '',
                    '累计充值金额：'.dd_money_format($total_money)
                ];
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
            $this->export_excel($title,$data);
        }
    }

    public function xianjinrechargelogdel(){
        if(getcustom('commission_xianjin_percent')){
            $ids = input('post.ids/a');
            Db::name('xianjin_recharge_order')->where('aid',aid)->where('id','in',$ids)->delete();
            \app\common\System::plog('删除现金充值记录'.implode(',',$ids));
            return json(['status'=>1,'msg'=>'删除成功']);
        }
    }
    public function getxianjinrechargeorderdetail()
    {
    	if(getcustom('commission_xianjin_percent')){
	        $orderid = input('param.orderid');
	        $order = Db::name('xianjin_recharge_order')->where('aid',aid)->where('id',$orderid)->find();
	        $payorder = Db::name('payorder')->where('id',$order['payorderid'])->where('type','xianjin_recharge')->where('aid',aid)->find();
	        if($order['paytypeid'] == 5) {
	            if($payorder) {
	                if($payorder['check_status'] === 0) {
	                    $payorder['check_status_label'] = '待审核';
	                }elseif($payorder['check_status'] == 1) {
	                    $payorder['check_status_label'] = '通过';
	                }elseif($payorder['check_status'] == 2) {
	                    $payorder['check_status_label'] = '驳回';
	                }else{
	                    $payorder['check_status_label'] = '未上传';
	                }
	                if($payorder['paypics']) {
	                    $payorder['paypics'] = explode(',', $payorder['paypics']);
	                    foreach ($payorder['paypics'] as $item) {
	                        $payorder['paypics_html'] .= '<img src="'.$item.'" style="width:200px;height:200px" onclick="preview(this)"/>';
	                    }
	                }
	            }
	        }
	        return json(['status'=>1,'order'=>$order,'payorder' => $payorder]);
	    }
    }

    public function xianjinwithdrawlog(){
        if(getcustom('commission_xianjin_percent')){
        	//现金提现记录
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'member_xianjin_withdrawlog.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'member_xianjin_withdrawlog.id desc';
                }
                $where = array();
                $where[] = ['member_xianjin_withdrawlog.aid','=',aid];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['member_xianjin_withdrawlog.mid','=',trim(input('param.mid'))];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['member_xianjin_withdrawlog.status','=',input('param.status')];

                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['member_xianjin_withdrawlog.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['member_xianjin_withdrawlog.createtime','<',strtotime($ctime[1])];
                }
                if(input('id')){
                    $where[] = ['member_xianjin_withdrawlog.id','=',input('id')];
                }

                $field = 'member.nickname,member.headimg,member.tel,member.realname,member.usercard,member_xianjin_withdrawlog.*';
                $count = 0 + Db::name('member_xianjin_withdrawlog')->alias('member_xianjin_withdrawlog')->field($field)->join('member member','member.id=member_xianjin_withdrawlog.mid')->where($where)->count();
                $data = Db::name('member_xianjin_withdrawlog')->alias('member_xianjin_withdrawlog')->field($field)->join('member member','member.id=member_xianjin_withdrawlog.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();

                foreach($data as $k=>$v){
                    $data[$k]['paymoney'] = $v['money'];
                    $data[$k]['tomoney'] = 0;
                    if(strtolower($v['wx_state'])=='fail'){
                        //获取失败原因
                        $reason_arr = explode('转账失败',$v['reason']);
                        if($reason_arr[1]){
                            $reason_msg = \app\common\Wxpay::transfer_fail_reason_msg($reason_arr[1]);
                            $data[$k]['reason'] = '转账失败:'.$reason_msg;
                        }
                    }
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            return View::fetch();
        }
    }

    public function xianjinwithdrawlogexcel(){
        if(getcustom('commission_xianjin_percent')){
        	//现金提现记录导出
            if(input('param.field') && input('param.order')){
                $order = 'member_xianjin_withdrawlog.'.input('param.field').' '.input('param.order');
            }else{
                $order = 'member_xianjin_withdrawlog.id desc';
            }
            $page = input('param.page')?:1;
            $limit = input('param.limit')?:10;
            $where = [];
            $where[] = ['member_xianjin_withdrawlog.aid','=',aid];

            if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if(input('param.mid')) $where[] = ['member_xianjin_withdrawlog.mid','=',trim(input('param.mid'))];
            if(input('?param.status') && input('param.status')!=='') $where[] = ['member_xianjin_withdrawlog.status','=',input('param.status')];

            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['member_xianjin_withdrawlog.createtime','>=',strtotime($ctime[0])];
                $where[] = ['member_xianjin_withdrawlog.createtime','<',strtotime($ctime[1])];
            }
            $field = 'member.nickname,member.headimg,member.tel,member.realname,member.usercard,member_xianjin_withdrawlog.*';
            $list = Db::name('member_xianjin_withdrawlog')->alias('member_xianjin_withdrawlog')
                ->field($field)
                ->join('member member','member.id=member_xianjin_withdrawlog.mid')->where($where)->order($order)->page($page,$limit)->select()->toArray();
            $count = Db::name('member_xianjin_withdrawlog')->alias('member_xianjin_withdrawlog')
                ->field($field)
                ->join('member member','member.id=member_xianjin_withdrawlog.mid')->where($where)->order($order)->count();
            $title = array();
            $title[] = t('会员').'信息';
            $title[] = '手机号';
            $title[] = '提现金额';
            $title[] = '打款金额';
            $title[] = '提现方式';
            $title[] = '收款账号';
            $title[] = '身份信息';
            $title[] = '提现时间';
            $title[] = '状态';
            $data = array();
            foreach($list as $v){
                $tdata = array();
                $tdata[] = $v['nickname'].'('.t('会员').'ID:'.$v['mid'].')';
                $tdata[] = $v['tel'];
                $tdata[] = $v['txmoney'];
                $tdata[] = $v['money'];
                $tdata[] = $v['paytype'];
                if($v['paytype'] == '支付宝'){
                    $tdata[] = $v['aliaccountname'].' '.$v['aliaccount'];
                }elseif($v['paytype'] == '银行卡'){
                    $tdata[] = $v['bankname'] . ' - ' .$v['bankcarduser']. ' - '.$v['bankcardnum'];
                }else{
                    $tdata[] = '';
                }
                $tdata[] = $v['realname'].' '.$v['usercard'];
                $tdata[] = date('Y-m-d H:i:s',$v['createtime']);
                $st = '';
                if($v['status']==0){
                    $st = '审核中';
                }elseif($v['status']==1){
                    $st = '已审核';
                }elseif($v['status']==2){
                    $st = '已驳回';
                }elseif($v['status']==3){
                    $st = '已打款';
                }
                $tdata[] = $st;
                $data[] = $tdata;
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
            $this->export_excel($title,$data);
        }
    }
    //提现记录改状态
    public function xianjinwithdrawlogsetst(){
        if(getcustom('commission_xianjin_percent')){
            $id = input('post.id/d');
            $st = input('post.st');
            $reason = input('post.reason');
            $info = Db::name('member_xianjin_withdrawlog')->where('aid',aid)->where('id',$id)->find();

            $paymoney = $info['money'];
            $tomoney = 0;

            if($st==10){//微信打款
                if($info['status']!=1) return json(['status'=>0,'msg'=>'已审核状态才能打款']);

                Db::startTrans();
                try {
                    $optstatus = false;//操作状态
                    $msg       = '操作失败';
                    $admin_set = $this->adminSet;
                    if($admin_set['wx_transfer_type']==1){
                        //使用了新版的商家转账功能
                        $paysdk = new WxPayV3(aid,$info['mid'],$info['platform']);
                        $rs = $paysdk->transfer($info['ordernum'],$paymoney,'',t('现金').'提现','member_xianjin_withdrawlog',$info['id']);
                        if($rs['status']==1){
                            $data = [
                                'status' => $rs['data']['state']=='SUCCESS'?'3':'4',//状态改为处理中，用户确认收货后再改为已打款
                                'wx_package_info' => $rs['data']['package_info'],//用户确认页面的信息
                                'wx_state' => $rs['data']['state'],//转账状态
                                'wx_transfer_bill_no' => $rs['data']['transfer_bill_no'],//微信单号
                            ];
                            Db::name('member_xianjin_withdrawlog')->where('id',$info['id'])->update($data);
                        }else{
                            $data = [
                                'wx_transfer_msg' => $rs['msg'],
                            ];
                            Db::name('member_xianjin_withdrawlog')->where('id',$info['id'])->update($data);
                        }
                        $msg = $rs['msg']??'操作成功';
                    }else {
                        $rs = \app\common\Wxpay::transfers(aid, $info['mid'], $paymoney, $info['ordernum'], $info['platform'], t('现金') . '提现');
                    }
                    if($rs && $rs['status'] == 1){
                        $optstatus = true;
                        if($optstatus && $admin_set['wx_transfer_type']==0){
                            $sql = Db::name('member_xianjin_withdrawlog')->where('aid',aid)->where('id',$id)->update(['status'=>3,'paytime'=>time(),'paynum'=>$rs['resp']['payment_no']]);
                            if(!$sql){
                                $optstatus = false;
                                $msg       = '操作失败';
                            }else{
                                $msg = $rs['msg']?$rs['msg']:'操作成功';
                            }
                        }
                    }else{
                        $msg = $rs && $rs['msg']?$rs['msg']:'提现失败';
                    }
                } catch (\Exception $e) {
                    Db::rollback();
                    return json(['status'=>0,'msg'=>$msg]);
                }

                if($optstatus){
                    Db::commit();

                    //处理发送信息
                    $this->deal_sendinfo($info,'微信打款');
                    \app\common\System::plog('现金提现微信打款'.$id);

                    return json(['status'=>1,'msg'=>$msg]);
                }else{
                    Db::rollback();
                    return json(['status'=>0,'msg'=>$msg]);
                }
            }else{
                $up_data = [];
                $up_data['status'] = $st;
                if($reason){
                    $up_data['reason'] = $reason;
                }
                Db::name('member_xianjin_withdrawlog')->where('aid',aid)->where('id',$id)->update($up_data);
                if($st == 2){//驳回返还现金

                	\app\custom\MemberCustom::addXianjin(aid,$info['mid'],$info['txmoney'],t('现金').'提现返还','withdraw_back');

                    //提现失败通知
                    $tmplcontent = [];
                    $tmplcontent['first'] = '您的提现申请被商家驳回，可与商家协商沟通。';
                    $tmplcontent['remark'] = $reason.'，请点击查看详情~';
                    $tmplcontent['money'] = (string) round($info['txmoney'],2);
                    $tmplcontent['time'] = date('Y-m-d H:i',$info['createtime']);
                    \app\common\Wechat::sendtmpl(aid,$info['mid'],'tmpl_tixianerror',$tmplcontent,m_url('pages/my/usercenter'));
                    //订阅消息
                    $tmplcontent = [];
                    $tmplcontent['amount1'] = $info['txmoney'];
                    $tmplcontent['time3'] = date('Y-m-d H:i',$info['createtime']);
                    $tmplcontent['thing4'] = $reason;
                    
                    $tmplcontentnew = [];
                    $tmplcontentnew['thing1'] = '提现失败';
                    $tmplcontentnew['amount2'] = $info['txmoney'];
                    $tmplcontentnew['date4'] = date('Y-m-d H:i',$info['createtime']);
                    $tmplcontentnew['thing12'] = $reason;
                    \app\common\Wechat::sendwxtmpl(aid,$info['mid'],'tmpl_tixianerror',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);
                    //短信通知
                    $member = Db::name('member')->where('id',$info['mid'])->find();
                    if($member['tel']){
                        $tel = $member['tel'];
                        \app\common\Sms::send(aid,$tel,'tmpl_tixianerror',['reason'=>$reason]);
                    }
                    \app\common\System::plog('现金提现驳回'.$id);
                }
                if($st==3){
                    //处理发送信息
                    $this->deal_sendinfo($info,$info['paytype']);
                    \app\common\System::plog('现金提现改为已打款'.$id);
                }
            }

            Db::commit();
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    public function xianjinwithdrawlogdel(){
        if(getcustom('commission_xianjin_percent')){
            $ids = input('post.ids/a');
            Db::name('member_xianjin_withdrawlog')->where('aid',aid)->where('id','in',$ids)->delete();
            \app\common\System::plog('现金提现记录删除'.implode(',',$ids));
            return json(['status'=>1,'msg'=>'删除成功']);
        }
    }

    public function xianjinwithdrawlogQuery()
    {
        if(getcustom('commission_xianjin_percent')){
            $id = input('post.id/d');
            $info = Db::name('member_xianjin_withdrawlog')->where('aid',aid)->where('id',$id)->find();
            if(!$info['wx_transfer_bill_no'] || empty($info['wx_transfer_bill_no'])) return json(['status'=>0,'msg'=>'非新版新版微信商户转账']);

            //新版微信商户转账
            $paysdk = new WxPayV3(aid,$info['mid'],$info['platform']);
            $rs = $paysdk->transfer_query($info['ordernum'],'member_xianjin_withdrawlog',$id);
            if($rs['status']==1){
                $result = $rs['data'];
                if($result['state']=='SUCCESS'){
                    $this->deal_sendinfo($info);
                    return json(['status'=>1,'msg'=>'打款成功！']);
                }elseif($result['state']=='CANCELLED'){//已撤销
                    return json(['status'=>1,'msg'=>'已撤销']);
                }elseif($result['state']=='FAIL'){//转账失败
                    return json(['status'=>1,'msg'=>'转账失败']);
                }else{
                    return json(['status'=>1,'msg'=>'支付处理中']);
                }
            }else{
                return json(['status'=>0,'msg'=>$rs['msg']]);
            }
        }
    }

    //转账审核
    public function xianjinTransferCheck(){
        if(getcustom('commission_xianjin_percent')){
            $orderid = input('post.orderid/d');
            $st = input('post.st/d');

            $order = Db::name('xianjin_recharge_order')->where('id',$orderid)->where('aid',aid)->field('id,status')->find();
            if($order['status']!=0){
                return json(['status'=>0,'msg'=>'该订单状态不允许审核']);
            }

            if($st==1){
                $up = Db::name('xianjin_recharge_order')->where('id',$orderid)->where('aid',aid)->update(['transfer_check'=>1]);
                if($up){
                    \app\common\System::plog('现金充值订单转账审核驳回'.$orderid);
                    return json(['status'=>1,'msg'=>'审核通过']);
                }else{
                    return json(['status'=>0,'msg'=>'操作失败']);
                }
            }else{
                $up = Db::name('xianjin_recharge_order')->where('id',$orderid)->where('aid',aid)->update(['transfer_check'=>-1]);
                if($up){
                    \app\common\System::plog('现金充值订单转账审核通过'.$orderid);
                    return json(['status'=>1,'msg'=>'转账已驳回']);
                }else{
                    return json(['status'=>0,'msg'=>'操作失败']);
                }
            }
        }
    }
    //付款审核
    public function xianjinPayCheck(){
        if(getcustom('commission_xianjin_percent')){
            $orderid = input('post.orderid/d');
            $st = input('post.st/d');
            $remark = input('post.remark');
            $order = Db::name('xianjin_recharge_order')->where('id',$orderid)->where('aid',aid)->find();

            if($order['status']!=0){
                return json(['status'=>0,'msg'=>'该订单状态不允许审核付款']);
            }

            if($st==2){
                Db::name('payorder')->where('id',$order['payorderid'])->where('aid',aid)->where('type','xianjin_recharge')->update(['check_status'=>2,'check_remark'=>$remark]);
                //Db::name('xianjin_recharge_order')->where('id',$orderid)->where('aid',aid)->update(['transfer_check'=>-1]);
                \app\common\System::plog('现金充值订单付款审核驳回'.$orderid);
                return json(['status'=>1,'msg'=>'付款已驳回']);
            }elseif($st == 1){

                \app\model\Payorder::payorder($order['payorderid'],t('转账汇款'),5,'');
                Db::name('payorder')->where('id',$order['payorderid'])->where('type','xianjin_recharge')->where('aid',aid)->update(['check_status'=>1,'check_remark'=>$remark]);

                Db::name('xianjin_recharge_order')->where('id',$orderid)->where('aid',aid)->update(['status'=>1,'paytime' => time()]);

                \app\common\System::plog('现金充值订单付款审核通过'.$orderid);
                return json(['status'=>1,'msg'=>'审核通过']);
            }
        }
    }

    public function repairCommissionLog()
    {
		die;
        //删除部分佣金记录后，修复佣金记录after数据错误
        $page = input('page',1);
        $mids = [];
//        $mids = explode(',','32068,32071,32080,32106,32124,32129,32188,32222,32223,32255,32270,32280,32282,32327,32395,32397,32401,32538,32557,32571,32572,32574,32592');
        foreach ($mids as $mid){
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['createtime','>',strtotime('2025-09-09')];
            $where[] = ['mid','=',$mid];
            $logs = Db::name('member_commissionlog')->where($where)->select()->order('id','asc')->toArray();
            foreach ($logs as $row){
                $before = Db::name('member_commissionlog')->where('id','<',$row['id'])->where('mid',$row['mid'])->order('id','desc')->find();
                if($before['after']+$row['commission'] != $row['after']){
                    Db::name('member_commissionlog')->where('id','=',$row['id'])->update(['after'=>$before['after']+$row['commission']]);
                }
            }
        }
    }

    /**
     * 佣金微信分账记录
     * https://doc.weixin.qq.com/doc/w3_AV4AYwbFACwCNqQ7E80UORr0n6Rqz?scode=AHMAHgcfAA0fCDs9XGAeYAOQYKALU
     * @author: liud
     * @time: 2026/4/2 16:43
     */
    public function wxfz_record(){
        $commission_fenzhang_wxpay = getcustom('commission_fenzhang_wxpay');
        if($commission_fenzhang_wxpay){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'member_commission_record.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'member_commission_record.id desc';
                }
                $where = [];
                $where[] = ['member_commission_record.aid','=',aid];
                $where[] = ['member_commission_record.status','in',[0,1,2,3]];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['member_commission_record.mid','=',trim(input('param.mid'))];
                if(input('param.ordernum')) $where[] = ['member_commission_record.ordernum','like','%'.trim(input('param.ordernum')).'%'];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commission_record.status','=',input('param.status')];
                if(input('id')){
                    $where[] = ['member_commission_record.id','=',trim(input('param.id'))];
                }

                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['member_commission_record.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['member_commission_record.createtime','<',strtotime($ctime[1])];
                }
                if(input('orderid')){
                    $type = input('type')?:'shop';
                    $where[] = ['member_commission_record.type','=',$type];
                    $where[] = ['member_commission_record.orderid','=',input('orderid')];
                }

                $count = 0 + Db::name('member_commission_record_wxfz')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->count();
                $data = Db::name('member_commission_record_wxfz')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                $commission_weishu = $this->commission_weishu;

                if(getcustom('wx_channels')){
                    $channels_order_status = \app\common\WxChannels::order_status;
                }
                foreach($data as $k=>$v){
                    if($v['type'] == 'levelup'){
                        $data[$k]['orderstatus'] = 1;
                    }elseif($v['orderid'] && $v['type'] == 'channels'){
                        if(getcustom('wx_channels')){
                            $channels_order = Db::name('channels_order')->where('id',$v['orderid'])->where('aid',$v['aid'])->field('status,create_time')->find();
                            $data[$k]['orderstatus_name'] = $channels_order_status[$channels_order['status']]??'';

                            $orderstatus = '';
                            if($channels_order['status'] == 10){
                                $orderstatus = 0;
                            }else if($channels_order['status'] == 20 ){
                                $orderstatus = 1;
                            }else if($channels_order['status'] == 21 || $channels_order['status'] == 30){
                                $orderstatus = 2;
                            }else if($channels_order['status'] == 100){
                                $orderstatus = 3;
                            }else if($channels_order['status'] == 200 || $channels_order['status'] == 250){
                                $orderstatus = 4;
                            }
                            $data[$k]['orderstatus'] = $orderstatus;

                        }
                    }elseif($v['orderid'] && !in_array($v['type'],['platform','salary'])){
                        $data[$k]['orderstatus'] = Db::name($v['type'].'_order')->where('id',$v['orderid'])->value('status');
                    }

                    //$data[$k]['commission'] = dd_money_format($v['commission'],$commission_weishu);
                    $data[$k]['commission'] = bcmul($v['commission'],1,2);

                    if($v['frommid']){
                        $frommember = Db::name('member')->where('id',$v['frommid'])->find();
                        if($frommember){
                            $data[$k]['fromheadimg'] = $frommember['headimg'];
                            $data[$k]['fromnickname'] = $frommember['nickname'];
                        }
                    }

                    //根据佣金记录表里的type获取相应的订单信息
                    $original_order = \app\model\Commission::getRecordTypeOrder($v['aid'],$v['type'],$v['orderid']);
                    $data[$k]['ordernum'] = $original_order['ordernum'] ?? '';
                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            return View::fetch();
        }
    }
    //佣金分账记录导出
    public function wxfz_recordexcel(){
        $fenhong_money_weishu = getcustom('fenhong_money_weishu');
        $commission_fenzhang_wxpay = getcustom('commission_fenzhang_wxpay');
        if ($commission_fenzhang_wxpay){
            if(input('param.field') && input('param.order')){
                $order = 'member_commission_record.'.input('param.field').' '.input('param.order');
            }else{
                $order = 'member_commission_record.id desc';
            }
            $page = input('param.page')?:1;
            $limit = input('param.limit')?:10;
            $where = [];
            $where[] = ['member_commission_record.aid','=',aid];
            $where[] = ['member_commission_record.status','in',[0,1,2,3]];

            if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if(input('param.mid')) $where[] = ['member_commission_record.mid','=',trim(input('param.mid'))];
            if(input('param.ordernum')) $where[] = ['member_commission_record.ordernum','like','%'.trim(input('param.ordernum')).'%'];
            if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commission_record.status','=',input('param.status')];

            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['member_commission_record.createtime','>=',strtotime($ctime[0])];
                $where[] = ['member_commission_record.createtime','<',strtotime($ctime[1])];
            }

            $list = Db::name('member_commission_record_wxfz')->alias('member_commission_record')
                ->field('member.nickname,member.headimg,member_commission_record.*')
                ->join('member member','member.id=member_commission_record.mid')->where($where)->order($order)
                ->page($page,$limit)
                ->select()->toArray();
            $count = Db::name('member_commission_record_wxfz')->alias('member_commission_record')
                ->field('member.nickname,member.headimg,member_commission_record.*')
                ->join('member member','member.id=member_commission_record.mid')->where($where)->order($order)
                ->count();
            $title = array();
            $title[] = t('会员').'信息';
            $title[] = t('佣金');
            $title[] = '状态';
            $title[] = '订单编号';
            $title[] = '产生时间';
            $title[] = '发放时间';

            $commission_weishu = $this->commission_weishu;

            $data = array();
            foreach($list as $v){

                //根据佣金记录表里的type获取相应的订单信息
                $original_order = \app\model\Commission::getRecordTypeOrder($v['aid'],$v['type'],$v['orderid']);
                $status_text = '';
                if($v['status'] ==0){
                    $status_text = '待分账';
                }elseif($v['status'] ==1){
                    $status_text = '已分账';
                } elseif($v['status'] ==2){
                    $status_text = '分账失败';
                    if($v['fz_errmsg']){
                        $status_text = '分账失败('.$v['fz_errmsg'].')';
                    }
                }elseif($v['status'] ==3){
                    $status_text = '已退款';
                }
                $tdata = array();
                $tdata[] = $v['nickname'].'('.t('会员').'ID:'.$v['mid'].')';
                $tdata[] = $v['commission'] ? bcmul($v['commission'],1,2) : 0;
                $tdata[] = $status_text;
                $tdata[] = $original_order['ordernum'] ?? '';
                $tdata[] = date('Y-m-d H:i:s',$v['createtime']);
                $tdata[] = $v['endtime'] ? date('Y-m-d H:i:s',$v['endtime']) : '';
                $data[] = $tdata;
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
            $this->export_excel($title,$data);
        }
    }
    //佣金分账记录删除
    public function wxfz_recorddel(){
        if (getcustom('commission_fenzhang_wxpay')){
            $ids = input('post.ids/a');
            Db::name('member_commission_record_wxfz')->where('aid',aid)->where('id','in',$ids)->delete();
            \app\common\System::plog('删除佣金分账记录'.implode(',',$ids));
            return json(['status'=>1,'msg'=>'删除成功']);
        }
    }
    //分账记录
    public function wxpay_fzlog(){
        $commission_fenzhang_wxpay = getcustom('commission_fenzhang_wxpay');
        if($commission_fenzhang_wxpay){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 'member_commission_record.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 'member_commission_record.id desc';
                }
                $where = [];
                $where[] = ['member_commission_record.aid','=',aid];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['member_commission_record.mid','=',trim(input('param.mid'))];
                if(input('?param.isfenzhang') && input('param.isfenzhang')!=='') $where[] = ['member_commission_record.isfenzhang','=',input('param.isfenzhang')];
                if(input('id')){
                    $where[] = ['member_commission_record.id','=',trim(input('param.id'))];
                }

                if(input('record_wxfz_id')){
                    $where[] = ['member_commission_record.record_wxfz_id','=',trim(input('param.record_wxfz_id'))];
                }

                if(input('type')){
                    $where[] = ['member_commission_record.tablename','=',trim(input('param.type'))];
                }

                if(input('ordernum')){
                    $where[] = ['member_commission_record.ordernum','=',trim(input('param.ordernum'))];
                }

                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['member_commission_record.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['member_commission_record.createtime','<',strtotime($ctime[1])];
                }

                $count = 0 + Db::name('wxpay_fzlog')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->count();
                $data = Db::name('wxpay_fzlog')->alias('member_commission_record')->field('member.nickname,member.headimg,member_commission_record.*')->join('member member','member.id=member_commission_record.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();

                foreach($data as $k=>$v){

                    if($v['frommid']){
                        $frommember = Db::name('member')->where('id',$v['frommid'])->find();
                        if($frommember){
                            $data[$k]['fromheadimg'] = $frommember['headimg'];
                            $data[$k]['fromnickname'] = $frommember['nickname'];
                        }
                    }

                    $data[$k]['type_name'] = \app\common\Order::getOrderTypeName($v['tablename']);

                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }

            return View::fetch();
        }
    }

    /**
     * 手动完结分账
     * @author: liud
     * @time: 2026/4/9 16:58
     */
    public function wxpay_wjfz(){
        $commission_fenzhang_wxpay = getcustom('commission_fenzhang_wxpay');
        if($commission_fenzhang_wxpay){
            $ids = input('param.ids/a');
            if(!$ids) $ids = array(input('param.id/d'));
            $list = Db::name('member_commission_record_wxfz')->where('aid',aid)->where('id','in',$ids)->select()->toArray();

            if($list) {
                $i = 1;
                foreach ($list as $v) {
                    $info = Db::name('wxpay_log')->where('aid', $v['aid'])->where('ordernum', $v['ordernum'])->where('tablename', $v['type'])->find();
                    \app\common\Order::profitsharingfinish($info['aid'], $info['transaction_id'], $info,$v);
                    $remainder = $i % 60;
                    if ($remainder == 0) {
                        sleep(1);
                    }
                    $i++;
                }
            }

            \app\common\System::plog('手动完结佣金分账'.implode(',',$ids),1);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    //税务统计
    public function withdraw_tax(){
        if(getcustom('commission_withdraw_tax')){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                if(input('param.field') && input('param.order')){
                    $order = 't.'.input('param.field').' '.input('param.order');
                }else{
                    $order = 't.id desc';
                }
                $where = array();
                $where[] = ['t.aid','=',aid];


                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['t.mid','=',trim(input('param.mid'))];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['t.status','=',input('param.status')];
                if(input('param.realname')) $where[] = ['t.realname','like','%'.trim(input('param.realname')).'%'];

                if(input('param.ctime') ){
                    $ctime = explode(' ~ ',input('param.ctime'));
                    $where[] = ['t.createtime','>=',strtotime($ctime[0])];
                    $where[] = ['t.createtime','<',strtotime($ctime[1])];
                }
                if(input('id')){
                    $where[] = ['t.id','=',input('id')];
                }

                $field = 'member.nickname,member.headimg,member.tel,member.realname,member.usercard,t.*';
                $count = 0 + Db::name('member_commission_withdraw_tax')->alias('t')->field($field)->join('member member','member.id=t.mid')->where($where)->count();
                $data = Db::name('member_commission_withdraw_tax')->alias('t')->field($field)->join('member member','member.id=t.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();

                foreach($data as $k=>$v){

                }
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            return View::fetch();
        }
    }

    //导出税务excel
    public function withdrawtaxexcel(){
        if(getcustom('commission_withdraw_tax')) {
            $page = input('param.page');
            $limit = input('param.limit');
            if (input('param.field') && input('param.order')) {
                $order = 'MIN(t.' . input('param.field') . ') ' . input('param.order');
                if (in_array(input('param.field'), ['total_money', 'tax_front_money', 'tax_front_withdraw', 'tax_back_money', 'tax_back_withdraw', 'tax_num'])) {
                    $order = input('param.field') . ' ' . input('param.order');
                }
            } else {
                $order = 'MAX(t.id) desc';
            }
            $where = array();
            $where[] = ['t.aid', '=', aid];


            if (input('param.nickname')) $where[] = ['member.nickname', 'like', '%' . trim(input('param.nickname')) . '%'];
            if (input('param.mid')) $where[] = ['t.mid', '=', trim(input('param.mid'))];
            if (input('?param.status') && input('param.status') !== '') {
                $where[] = ['t.status', '=', input('param.status')];
            }else{
                $where[] = ['t.status', '<>', 2];
            }
            if (input('param.realname')) $where[] = ['t.realname', 'like', '%' . trim(input('param.realname')) . '%'];
            if (input('param.ctime')) {
                $ctime = explode(' ~ ', input('param.ctime'));
                $where[] = ['t.createtime', '>=', strtotime($ctime[0])];
                $where[] = ['t.createtime', '<', strtotime($ctime[1])];
            }
            if (input('id')) {
                $where[] = ['t.id', '=', input('id')];
            }

            $field = 'member.nickname,member.headimg,MIN(t.tel) tel,MIN(t.realname) realname,MIN(t.usercard) usercard,MIN(t.mid) mid
        ,sum(t.total_money) total_money,sum(tax_front_money) tax_front_money,sum(t.tax_front_withdraw) tax_front_withdraw
        ,sum(t.tax_back_money) tax_back_money,sum(t.tax_back_withdraw) tax_back_withdraw,sum(t.tax_num) tax_num,group_concat(t.id) as ids';
            $count = 0 + Db::name('member_commission_withdraw_tax')
                    ->alias('t')
                    ->join('member member', 'member.id=t.mid')
                    ->group('t.mid')
                    ->where($where)
                    ->count();
            $data = Db::name('member_commission_withdraw_tax')
                ->alias('t')
                ->field($field)
                ->join('member member', 'member.id=t.mid')
                ->where($where)
                ->group('t.mid')
                ->page($page, $limit)
                ->orderRaw($order)
                ->select()
                ->toArray();
//             echo Db::getLastSql();exit;
            $new_data = [];
            foreach ($data as $k => $v) {
                $sort = ($page - 1) * $limit + $k + 1;
                $arr = [
                    $sort, $v['mid'], $v['realname'], $v['tel'], $v['usercard'], $v['total_money'], $v['tax_front_money'], $v['tax_front_withdraw']
                    , $v['tax_back_money'], $v['tax_back_withdraw'], '', '', $v['ids']
                ];
                $new_data[] = $arr;
            }
            $title = ['序号', '会员ID', '姓名', '电话', '身份证号', '总收入合计', '税前待结算', '税前可提现佣金', '税后待结算', '税后可提现佣金', '税额', '备注', '所有数据ID'];
            return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $new_data, 'title' => $title]);
        }
    }
    //导入税务excel
    public function importax(){
        if(getcustom('commission_withdraw_tax')) {
            set_time_limit(0);
            ini_set('memory_limit', -1);
            $file = input('post.file');
            $exceldata = $this->import_excel($file);
            Db::startTrans();
            foreach ($exceldata as $data) {
                $mid = $data[1];
                $ids = $data[12];
                if (empty($ids)) {
                    return json(['status' => 0, 'msg' => '数据ID错误，未查询到税务统计']);
                }
                $total_tax_num = $data[10];
                $remark = $data[11];
                $total_tax_back_money = $data[8];
                $ids = explode(',', (string)$ids);
                $logs = Db::name('member_commission_withdraw_tax')->where('id', 'in', $ids)->select()->toArray();
                if (empty($logs)) {
                    return json(['status' => 0, 'msg' => '数据ID错误，未查询到税务统计']);
                }
                $lj_tax_num = 0;//累计已分配的税额
                $i = 0;
                foreach ($logs as $log) {
                    $i++;
                    if ($i >= count($logs)) {
                        //最后一条数据用总税额-已累计的税额，否则会出现误差
                        $tax_num = bcsub($total_tax_num, $lj_tax_num, 2);
                    } else {
                        //根据金额占比计算税额
                        $bili = bcdiv($log['tax_back_money'], $total_tax_back_money, 4);
                        $tax_num = bcmul($total_tax_num, $bili, 2);
                        $lj_tax_num = bcadd($lj_tax_num, $tax_num, 2);
                    }

                    //更新税务统计数据
                    $tax_back_withdraw = bcsub($log['tax_back_money'], $log['tax_back_fee'], 2);
                    $real_money = bcsub($tax_back_withdraw, $tax_num, 2);
                    $data_u = [];
                    $data_u['tax_num'] = $tax_num;
                    $data_u['tax_back_withdraw'] = $real_money;
                    $data_u['status'] = 1;
                    $data_u['remark'] = $remark;
                    Db::name('member_commission_withdraw_tax')->where('id', $log['id'])->update($data_u);

                    //修改提现数据
                    $withdraw_log = Db::name('member_commission_withdrawlog')->where('tax_id', $log['id'])->find();
                    if (!$withdraw_log) {
                        return json(['status' => 0, 'msg' => '未查询到提现数据']);
                    }
                    Db::name('member_commission_withdrawlog')->where('id', $withdraw_log['id'])->update(['money' => $real_money, 'tax_status' => 1,'tax_money'=>$tax_num]);
                }
            }
            Db::commit();
            return json(['status' => 1, 'msg' => '处理成功！']);
        }
    }

    //填写税额
    public function edit_tax_num(){
        if(getcustom('commission_withdraw_tax')) {
            $id = input('id');
            $tax_num = input('tax_num');
            if ($tax_num < 0) {
                return json(['status' => 0, 'msg' => '请填写正确的税额']);
            }
            Db::startTrans();
            $info = Db::name('member_commission_withdraw_tax')->where('id', $id)->find();
            //修改税务统计数据
            $tax_back_withdraw = bcsub($info['tax_back_money'], $info['tax_back_fee'], 2);
            $real_money = bcsub($tax_back_withdraw, $tax_num, 2);
            $data_u = [];
            $data_u['tax_num'] = $tax_num;
            $data_u['tax_back_withdraw'] = $real_money;
            $data_u['status'] = 1;
            Db::name('member_commission_withdraw_tax')->where('id', $id)->update($data_u);

            //修改提现数据
            $withdraw_log = Db::name('member_commission_withdrawlog')->where('status', 0)->where('tax_id', $id)->find();
            if (!$withdraw_log) {
                return json(['status' => 0, 'msg' => '未查询到提现数据']);
            }
            Db::name('member_commission_withdrawlog')->where('id', $withdraw_log['id'])->update(['money' => $real_money,'tax_status'=>1,'tax_money'=>$tax_num]);
            Db::commit();
            \app\common\System::plog('修改税额' . $id);
            return json(['status' => 1, 'msg' => '修改成功！']);
        }
    }

    //报税记录删除
    public function withdrawtaxdel(){
        if(getcustom('commission_withdraw_tax')) {
            $ids = input('post.ids/a');
            Db::name('member_commission_withdraw_tax')->where('aid', aid)->where('id', 'in', $ids)->delete();
            \app\common\System::plog('佣金提现税务记录删除' . implode(',', $ids));
            return json(['status' => 1, 'msg' => '删除成功']);
        }
    }


    //佣金订单记录列表
    public function orderRecord(){
        $order_types = \app\model\Commission::getCommissionOrderType(aid);
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = 'member_commission_record.'.input('param.field').' '.input('param.order');
            }else{
                $order = 'member_commission_record.id desc';
            }
            $where = [];
            $where[] = ['member_commission_record.aid','=',aid];
            $where[] = ['member_commission_record.status','in',[0,1,2]];

            if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if(input('param.mid')) $where[] = ['member_commission_record.mid','=',trim(input('param.mid'))];
            if(input('?param.status') && input('param.status')!=='') $where[] = ['member_commission_record.status','=',input('param.status')];
            if(input('param.type')) $where[] = ['member_commission_record.type','=',input('param.type')];
            if(input('param.orderid')) $where[] = ['member_commission_record.orderid','=',trim(input('param.orderid'))];
            if(input('ordernum')){
                $type = input('param.type')?:'shop';
                $orderids = [];
                if (table_exists($type.'_order')) {
                    $orderids = Db::name($type . '_order')
                        ->where('aid', aid)->where('ordernum', input('ordernum'))
                        ->column('id');
                }
                if(empty($orderids)){
                    $orderids = [-1];
                }
                $where[] = ['member_commission_record.orderid','in',$orderids];

            }
            if(input('param.ctime')){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['member_commission_record.createtime','>=',strtotime($ctime[0])];
                $where[] = ['member_commission_record.createtime','<',strtotime($ctime[1])];
            }

            $count = Db::name('member_commission_record')
                ->alias('member_commission_record')
                ->field('member.nickname,member.headimg,member_commission_record.*')
                ->join('member member','member.id=member_commission_record.frommid')
                ->where($where)->count();
            $data = Db::name('member_commission_record')
                ->alias('member_commission_record')
                ->field('member.nickname,member.headimg,member_commission_record.*')
                ->join('member member','member.id=member_commission_record.frommid')
                ->where($where)
                ->page($page,$limit)
                ->order($order)->select()->toArray();

            $commission_weishu = $this->commission_weishu;
            $score_weishu = $this->score_weishu;

            $levelMap = [1=>t('下级'), 2=>t('下二级')];
            $statusMap = [0=>'未发放', 1=>'已发放', 2=>'已退回'];
            $platformName = '平台自营';

            foreach($data as $k=>$v){
                $field = 'ordernum,bid,createtime';
                if($v['type'] == 'channels'){
                    $field = 'ordernum,bid,create_time';
                }
                if($v['type'] == 'levelup' || $v['type'] == 'livepay'){
                    $field = 'ordernum,createtime';
                }
                $orderInfo = \app\model\Commission::getRecordTypeOrder($v['aid'],$v['type'],$v['orderid'],$field);
                $data[$k]['ordernum'] = $orderInfo['ordernum'] ?? '';
                $orderBid = $orderInfo['bid'] ?? 0;
                $data[$k]['createtime_order'] = !empty($orderInfo['createtime']) ? date('Y-m-d H:i:s',$orderInfo['createtime']) : '';

                if($orderBid > 0){
                     $merchant_name = Db::name('business')->where('id',$orderBid)->value('name') ?: '';
                    $merchant_name .= '(ID：'.$orderBid.')';
                }else{
                    $merchant_name = $platformName ?: '';
                }
                $data[$k]['merchant_name'] = $merchant_name;

                $data[$k]['type_name'] = \app\model\Commission::getCommissionOrderType(aid,$v['type']);


                $goodsInfo = \app\model\Commission::getRecordTypeGoods($v['aid'],$v['type'],$v['orderid'],$v['ogid']);
                $data[$k]['goods_name'] = $goodsInfo['name'] ?? '';
                $data[$k]['goods_pic'] = $goodsInfo['pic'] ?? '';
                $data[$k]['proid'] = $goodsInfo['proid'] ?? '';

                if($v['level']==-1 || $v['real_level']==-1){
                    $data[$k]['level_text'] = '老数据未记录';
                    $data[$k]['real_level'] = '老数据未记录';
                }else{
                    $data[$k]['level_text'] = $levelMap[$v['level']] ?? $v['level'];
                }


                $data[$k]['commission'] = floatval(dd_money_format($v['commission'],$commission_weishu));
                $data[$k]['score'] = floatval(dd_money_format($v['score'],$score_weishu));

                $data[$k]['status_text'] = $statusMap[$v['status']] ?? '';
            }

            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
        }
        View::assign('order_types',$order_types);
        View::assign('mid',input('param.mid'));
        return View::fetch();

    }
}
