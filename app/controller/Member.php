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
// | 会员
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
use app\model\Member as m;
class Member extends Common
{
    public function initialize(){
		parent::initialize();
       
		if(bid>0){
            //平台权限
            if(getcustom('member_business') ){
                $admin_user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                if($admin_user){
                    if($admin_user['auth_type'] !=1 ){
                        $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                   
                        if(!in_array('MemberBusiness,MemberBusiness',$admin_auth)){
                            showmsg('无访问权限');
                        }
                    }
                }
            }
            $action = request()->action();
            if(!in_array('Member/'.$action,$this->auth_data)){
                showmsg('无访问权限');
            }
        }
	}
	//会员列表
    public function index(){
		$levelArr = Db::name('member_level')->where('aid',aid)->order('sort,id')->column('name','id');
		$defaultCat = Db::name('member_level_category')->where('aid',aid)->where('isdefault', 1)->value('id');
		if($defaultCat > 0) {
            $levelIdsDefault = Db::name('member_level')->where('aid',aid)->where('cid', $defaultCat)->column('id');
        }
        $shop_set = getShopSet(aid);
		//会员标签
		if(getcustom('member_tag')){
			$tagdata = Db::name('member_tag')->where('aid',aid)->column('name','id');
		}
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
            if(getcustom('member_business')){
                if(bid){
                    $where[] = ['bid','=',bid];
                }else{
                    if(input('?param.bid') && input('param.bid')!=='') $where[] = ['bid','=',input('param.bid')];
                }
            }

			if(input('param.mid')) {
                if(getcustom('order_show_onlychildren')) {
                    if ($this->admin['order_show_onlychildren']) {
                        $uid = Db::name('admin_user')->where('aid',aid)->where('bid',bid)->order('id','asc')->value('id');
                        if($uid != $this->uid){
                            $childmids = \app\common\Member::getdownmids(aid,$this->user['mid']);
                            if(in_array(input('param.mid'),$childmids))
                                $where[] = ['id','=',input('param.mid')];
                            else
                                $where[] = ['id','in',$childmids];
                        }
                    }else{
                        $where[] = ['id','=',input('param.mid')];
                    }
                }else{
                    $where[] = ['id','=',input('param.mid')];
                }
            }else{
                if(getcustom('order_show_onlychildren')) {
                    if ($this->admin['order_show_onlychildren']) {
                        $uid = Db::name('admin_user')->where('aid',aid)->where('bid',bid)->order('id','asc')->value('id');
                        if($uid != $this->uid){
                            $childmids = \app\common\Member::getdownmids(aid,$this->user['mid']);
                            if(in_array(input('param.mid'),$childmids))
                                $where[] = ['id','=',input('param.mid')];
                            else
                                $where[] = ['id','in',$childmids];
                        }
                    }
                }else{
                    if(input('param.card_id')) {
                        $mids = Db::name('membercard_record')->where('aid',aid)->where('card_id',input('param.card_id'))->column('mid');
                        $where[] = ['id','in',$mids];
                    }
                }
            }
			if(input('param.pid')) $where[] = ['pid','=',input('param.pid')];
            if(input('param.pid_origin')) $where[] = ['pid_origin','=',input('param.pid_origin')];
			if(input('param.isgetcard')){
				if(input('param.isgetcard') == 1){
					$where[] = ['','exp',Db::raw('card_code is not null')];
				}else{
					$where[] = ['','exp',Db::raw('card_code is null')];
				}
			}
			if(input('param.nickname')) $where[] = ['id|nickname|tel|realname|card_code','like','%'.input('param.nickname').'%'];
           
            if(input('param.realname')) $where[] = ['realname','like','%'.input('param.realname').'%'];
			if(input('param.levelid')) {
			    if($levelIdsDefault && !in_array(input('param.levelid'),$levelIdsDefault)) {
                    $mids = Db::name('member_level_record')->where('aid',aid)->where('levelid', input('param.levelid'))->column('mid');
                    $where[] = ['id','in',$mids];
                } else
                    $where[] = ['levelid','=',input('param.levelid')];
            }
            if(input('param.tel')) $where[] = ['tel','like','%'.input('param.tel').'%'];

			//其他分组等级的筛选

			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['createtime','>=',strtotime($ctime[0])];
				$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
			}

			if(input('param.fxmid')){
				$fxmid = input('param.fxmid/d');
				if(input('param.deep') == 1){
					$where[] = ['pid','=',$fxmid];
				}elseif(input('param.deep') == 2){
					$where[] = Db::raw("pid in(select id from ".table_name('member')." where pid=".$fxmid.")");
				}elseif(input('param.deep') == 3){
					$where[] = Db::raw("pid in(select id from ".table_name('member')." where pid in(select id from ".table_name('member')." where pid=".$fxmid."))");
				}
			}

			if(getcustom('member_tag')){
				if(input('?param.tagid') && input('param.tagid')!==''){
					$where[] = Db::raw("find_in_set(".input('param.tagid/d').",tags)");
				}
			}
            if(getcustom('register_fields_extend')){
                $search_fields_extend = input('search_fields_extend');
                if($search_fields_extend){
                    $form_record_id = Db::name('register_form_record')
                        ->where('aid',aid)
                        ->where('form0|form1|form2|form3|form4|form5|form6|form7|form8|form9|form10','like','%'.$search_fields_extend.'%')
                        ->column('id');
                    $where[] = ['form_record_id','in',$form_record_id];
                }
            }
	        if(getcustom('member_set')){
	            $set_keywords = input('param.set_keywords');
	            if($set_keywords){
                    $set = Db::name('member_set')->where('aid',aid)->find();
                  
                    if($set) {
                        $setcontent = json_decode($set['content'], true);
                        $form_arr = [];
                        for($si=0;$si < count($setcontent);$si ++){
                            $form_arr[] = 'form'.$si;
                        }
                        if($form_arr){
                            $form_str = implode('|',$form_arr);
                            $set_mid = Db::name('member_set_log')->where('aid',aid)->where($form_str,$set_keywords)->column('mid');
                            if($set_mid){
                                $where[] = ['id','in',$set_mid];
                            }
                        }
                    }
                }
            }

            if(getcustom('mendian_member_levelup_fenhong') || getcustom('mendian_member_list')){
                if(input('?param.mdid') && input('param.mdid')!==''){
                    $where[] = ['mdid','=',input('param.mdid')];
                }
            }

            if(getcustom('mendian_usercenter')){
                if(input('lock_mdid')){
                    $where[] = ['lock_mdid','=',input('lock_mdid')];
                }
            }
            if(getcustom('fuwu_usercenter')){
                //服务中心
                if(input('fuwu_name')){
                    $fuwu_uids = Db::name('admin_user')->where('aid',aid)
                        ->where('is_fuwu',1)
                        ->where('fuwu_name','like','%'.input('fuwu_name').'%')
                        ->column('id');
                    if($fuwu_uids){
                        $where[] = ['fuwu_uid','in',$fuwu_uids];
                    }else{
                        $where[] = ['fuwu_uid','=',-1];
                    }
                }
                if($this->user['is_fuwu']){
                    $where[] = ['fuwu_uid','=',$this->user['id']];
                }
            }


            $member_unused_days = getcustom('member_unused_days');//会员未消费天数
            if($member_unused_days) {

                //商品购买，积分兑换，商家打赏，买单
                $unusedPayType = ['shop','scoreshop','maidan','business_reward'];
                $unusedPayType_s = implode("','",$unusedPayType);

                //根据payorder表的paytime时间联查每个会员的未消费天数
                $unused_days = input('param.unused_days');
                $unused_days_end = input('param.unused_days_end');

                if((isset($unused_days) && $unused_days !== '') && (isset($unused_days_end) && $unused_days_end !== '')){

                    if($unused_days <= 0){
                        showmsg('未消费天数开始值必须大于0（若查询某一天，开始值和结束值输入相同值）');
                    }
                    if($unused_days_end <= 0){
                        showmsg('未消费天数结束值必须大于0（若查询某一天，开始值和结束值输入相同值）');
                    }
                    if($unused_days && !$unused_days_end){
                        showmsg('请输入未消费天数结束值（若查询某一天，开始值和结束值输入相同值）');
                    }
                    if(!$unused_days && $unused_days_end){
                        showmsg('请输入未消费天数开始值（若查询某一天，开始值和结束值输入相同值）');
                    }
                    if($unused_days_end < $unused_days){
                        showmsg('未消费天数结束值不能小于开始值');
                    }

                    $having_where = 'unused_days > 0 and unused_days >= ' . floatval($unused_days) . ' and unused_days <= ' . floatval($unused_days_end);
                    if($unused_days_end == $unused_days){
                        $having_where = 'unused_days > 0 and unused_days = ' . floatval($unused_days);
                    }
                    //$unused_days = $unused_days + 1;
                    $count_sql = Db::name('member')
                        ->whereExists(function ($query) {
                            $query->name('payorder')
                                ->where('ddwx_payorder.mid=ddwx_member.id');
                        })
                        ->field([
                            "ROUND((UNIX_TIMESTAMP(NOW()) - COALESCE((SELECT MAX(paytime) FROM ddwx_payorder WHERE ddwx_payorder.mid = ddwx_member.id and ddwx_payorder.aid=".aid." and ddwx_payorder.status = 1 and ddwx_payorder.type in('".$unusedPayType_s."')), 0)) / 86400, 0)" => "unused_days"
                        ])
                        ->where($where)
                        // 添加未消费天数筛选条件（使用HAVING）
                        ->having($having_where)
                        ->buildSql();
                    $count = Db::table([$count_sql => 'temp'])->count();

                    $data =  Db::name('member')
                        ->whereExists(function ($query) {
                            $query->name('payorder')
                                ->where('ddwx_payorder.mid=ddwx_member.id');
                        })
                        ->field([
                            "ddwx_member.*",
                            "ROUND((UNIX_TIMESTAMP(NOW()) - COALESCE((SELECT MAX(paytime) FROM ddwx_payorder WHERE ddwx_payorder.mid = ddwx_member.id and ddwx_payorder.aid=".aid." and ddwx_payorder.status = 1 and ddwx_payorder.type in('".$unusedPayType_s."')), 0)) / 86400, 0)" => "unused_days"
                        ])
                        // 添加未消费天数筛选条件（使用HAVING）
                        ->having($having_where)
                        ->where($where)->page($page,$limit)->order($order)->select()->toArray();
                    //var_dump(Db::name('member')->getLastSql());exit;
                }else{
                    $count = 0 + Db::name('member')->where($where)->count();
                    $data = Db::name('member')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                }

            }else{
                $count = 0 + Db::name('member')->where($where)->count();
                $data = Db::name('member')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            }

            //var_dump(Db::name('member')->getLastSql());exit;

            $moeny_weishu = $this->money_weishu;
            $score_weishu = $this->score_weishu;
            $moeny_weishu2 = $this->money_weishu2;


            if(getcustom('register_fields_extend')) {
                $registerForm = Db::name('register_form')->field('content,savetype')->where('aid', aid)->find();
            }
            foreach($data as $k=>$v){

				$data[$k]['levelname'] = $levelArr[$v['levelid']];
				if(getcustom('plug_sanyang')) {
                    $level_ids = Db::name('member_level_record')->where('aid', aid)->where('mid',$v['id'])->column('levelid');
                    if($level_ids) {
                        foreach ($level_ids as $lid)
                        $data[$k]['levelname'] .= '<br>'.$levelArr[$lid];
                    }
                }
				if(getcustom('member_level_down_commission')){
					$userlevel = Db::name('member_level')->field('id,name,down_level_totalcommission,down_level_id2')->where('aid', aid)->where('id',$v['levelid'])->find();
					$isauto_down = $v['isauto_down'];
					$showleveldown=true;
					if(!$v['isauto_down'] && $userlevel['down_level_totalcommission']>0){
						$leveldown = Db::name('member_level')->field('id,name')->where('id',$userlevel['down_level_id2'])->find();
						$leveldowncommission =$userlevel['down_level_totalcommission']-($v['totalcommission']-$v['down_commission']);
						$data[$k]['levelname'].='<br>还差'.$leveldowncommission.'佣金，降为'.$leveldown['name'];
					}else if($v['isauto_down']==1){
						$leveldown = Db::name('member_level')->field('id,name,recovery_level_proid')->where('id',$v['up_levelid'])->find();
						$proids = explode(',',$leveldown['recovery_level_proid']);
						$pro = Db::name('shop_product')->field('id,name')->where('id','in',$proids)->select()->toArray();
						$pros=[];
						foreach($pro as $p){
							$pros[] = $p['name'];
						}
						$data[$k]['levelname'].='<br>已降级，需购买'.implode(',',$pros).'才可恢复等级';
					}
				}

				if($v['pid']){
					$parent = Db::name('member')->where('aid',aid)->where('id',$v['pid'])->find();
				}else{
					$parent = array();
				}
                if($v['pid_origin']){
                    $parent_origin = Db::name('member')->where('aid',aid)->where('id',$v['pid_origin'])->find();
                }else{
                    $parent_origin = array();
                }

				$data[$k]['parent'] = $parent;
                $data[$k]['parent_origin'] = $parent_origin;
                $data[$k]['money'] = \app\common\Member::getmoney($v);
                $data[$k]['score'] = \app\common\Member::getscore($v);
                $data[$k]['money'] = dd_money_format($v['money'],$moeny_weishu2);
                $data[$k]['score'] = dd_money_format($v['score'],$score_weishu);
                $data[$k]['commission'] = dd_money_format($v['commission'],$moeny_weishu);
                $data[$k]['commission_max'] = dd_money_format($v['commission_max'],$moeny_weishu);
                $data[$k]['totalcommission'] = dd_money_format($v['totalcommission'],$moeny_weishu);

                if(getcustom('member_total_amount')) {
                    $totalmoney = Db::name('member_moneylog')->where('aid',aid)->where('mid',$v['id'])->where('money','>',0)->sum('money');
                    $data[$k]['totalmoney'] =  $totalmoney ? dd_money_format($totalmoney,$moeny_weishu) : 0;
                }
                if(getcustom('memberlist_showteamyeji')){
                    if(input('param.teamyeji_time') ){
                        $teamyeji_time = explode(' ~ ',input('param.teamyeji_time'));
                        $date_start2 = strtotime($teamyeji_time[0]);
                        $date_end2 = strtotime($teamyeji_time[1]) + 86399;
                    }
                    $yejiwhere = [];
                    $yejiwhere[] = ['status','in','1,2,3'];
                    if($date_start2 && $date_end2){
                        $yejiwhere[] = ['createtime','between',[$date_start2,$date_end2]];
                    }
                    $yejiwhere_g = $yejiwhere;

                    $downmids = \app\common\Member::getdownmids(aid,$v['id']);
                    if($downmids){
                        $teamyeji = Db::name('shop_order_goods')->where('aid',aid)->where('mid','in',$downmids)->where($yejiwhere_g)->sum('real_totalmoney');
                        
                        $teamyeji += 0+ Db::name('shop_order_goods')->where('aid',aid)->where('mid','in',$downmids)->where($yejiwhere_g)->where('real_totalmoney',0)->where('real_totalprice','>',0)->sum('real_totalprice');
                        
                        $ordercount = Db::name('shop_order')->where('aid',aid)->where('mid','in',$downmids)->where($yejiwhere)->count();
                        if($include_maidan_yeji) {
                            $maidan_where = [];
                            $maidan_where[] = ['aid', '=', aid];
                            $maidan_where[] = ['status', '=', 1];
                            $maidan_where[] = ['mid', 'in', $downmids];
                            if($date_start2 && $date_end2){
                                $maidan_where[] = ['createtime','between',[$date_start2,$date_end2]];
                            }
                            $maidan_yeji = 0 + Db::name('maidan_order')->where($maidan_where)->sum('paymoney');
                            $teamyeji = dd_money_format( $teamyeji+$maidan_yeji);
                        }

                        $data[$k]['teamyeji'] = dd_money_format($teamyeji,2);
                        $data[$k]['ordercount'] = $ordercount;
                        $data[$k]['downcount'] = count($downmids);
                    }else{
                        $data[$k]['teamyeji'] = 0;
                        $data[$k]['ordercount'] = 0;
                        $data[$k]['downcount'] = 0;
                    }
                }

                $data[$k]['yeji_jianshu'] = '件';//默认件数

                $yeji_self_manually_product = getcustom('yeji_self_manually_product');

                //会员标签
                if(getcustom('member_tag')){
                    if($v['tags']){ 
						$tags = explode(',',$v['tags']);
						foreach ($tags as $t){
							$data[$k]['tagname'] .= $tagdata[$t].'<br>';
						}
					}else{
						$data[$k]['tagname'] = '暂无';
					}
                }
                if(getcustom('member_business')){
                    if($v['bid'] > 0){
                        $data[$k]['bname'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('name');
                    }else{
                        $data[$k]['bname'] = '平台';
                    }
                }
                if(getcustom('shop_label')){
                    $labelnames = '无';
                    if(!empty($v['labelid'])){
                        $labels = Db::name('shop_label')->where('id','in',$v['labelid'])->where('aid',aid)->order('sort desc,id desc')->column('name');
                        if($labels){
                            $labelnames = implode(' ',$labels);
                        }
                    }
                    $data[$k]['labelnames'] = $labelnames;
                }
                if(getcustom('register_fields_extend')){
                    $record = Db::name('register_form_record')->where('aid',aid)->where('bid',$v['bid'])->where('id',$v['form_record_id'])->find();
                    if($record){
                        if($registerForm && $registerForm['savetype'] == 2){
                            $content = json_decode($registerForm['content'],true);
                        }else{
                            $content = json_decode($record['content'],true);
                        }
                        $fieldsHtml = '<ul>';
                        foreach ($content as $k1 => $v1){
                            if($v1['key'] == 'upload'){
                                $fieldsHtml .= '<li>'. $v1['val1'] .'：<img src="'. $record['form'.$k1] . '" style="max-width:50px;" onclick="previewImg(\'' .$record['form' . $k1]. '\')"></li>';
                            }else{
                                $fieldsHtml .= '<li>'. $v1['val1'] .'：'. $record['form'.$k1] .'</li>';
                            }
                        }
                        $fieldsHtml.='</ul>';
                        $data[$k]['fields_extend_info'] = $fieldsHtml;
                    }
                }
                //新增优惠券数量
                $coupon_count = 0 + Db::name('coupon_record')->where('aid',aid)->where('mid',$v['id'])->where('status',0)->count();
                $data[$k]['coupon_count'] =$coupon_count;

                if(getcustom('member_forzengxcommission')){
                    //冻结贡献值佣金
                    $forzengxcommission = Db::name('member_forzengxcommissionlog')->where('mid',$v['id'])->where('status',0)->where('aid',aid)->sum('commission2');
                    $data[$k]['forzengxcommission']= dd_money_format($forzengxcommission,2);
                }

                if(getcustom('form_tan')){
                    $form_tan_id = Db::name('form_tan')->where('aid',aid)->where('mid',$v['id'])->value('id');          
                    $data[$k]['form_tan_id'] = $form_tan_id??0; 
                }
                if(getcustom('mendian_usercenter')){
                    //锁定门店
                    if($v['lock_mdid']){
                        $data[$k]['lock_mendian'] = Db::name('mendian')->where('aid',aid)->where('id',$v['lock_mdid'])->value('name');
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
                if(getcustom('deposit')){
                    $deposit_totalmoney = 0 + Db::name('deposit_member')->where('aid',aid)->where('mid',$v['id'])->where('num','>',0)->sum('totalmoney');
                    $data[$k]['deposit_totalmoney']  = $deposit_totalmoney;
                }
                if(getcustom('member_show_is_business')){
                    $isBusiness = Db::name('business')->where('aid',aid)->where('mid',$v['id'])->find();
                    $data[$k]['member_is_business'] = $isBusiness ? 1 : 0;
                }

                if(getcustom('member_unused_days')){
                    if(!$unused_days && !$unused_days_end){
                        $payData = Db::name('payorder')->where('aid',aid)->where('mid',$v['id'])->where('status',1)->where('type','in',$unusedPayType)->whereNotNull('paytime')->order('paytime','desc')->find();
                        //var_dump(Db::name('payorder')->getLastSql());
                        if(!$payData){
                            $data[$k]['unused_days'] = '未消费过';
                        }else{
                            $wxf = bcdiv(strtotime(date('Y-m-d').' 23:59:59') - $payData['paytime'],86400,0);
                            $wxfd = ($wxf < 0) ? 0 : $wxf;
                            $data[$k]['unused_days'] = $wxfd.'天未消费';
                        }
                    }else{
                        $data[$k]['unused_days'] = intval($v['unused_days']).'天未消费';
                    }
                }
                if(getcustom('yx_cashback_expiration') && ($this->auth_data == 'all' || in_array('CashbackExpiration',$this->auth_data))){
                    $tempData = $this->memberTempData($v); //查询临时余额、积分、佣金
                    $data[$k]['temp_money'] = dd_money_format($tempData['temp_money'],$moeny_weishu2);
                    $data[$k]['permanent_money'] = dd_money_format($v['money'] - $tempData['temp_money'],$moeny_weishu2);
                    $data[$k]['temp_score'] = dd_money_format($tempData['temp_score'],$score_weishu);
                    $data[$k]['permanent_score'] = dd_money_format($v['score'] - $tempData['temp_score'],$score_weishu);
                    $data[$k]['temp_commission'] = dd_money_format($tempData['commission'],$moeny_weishu);
                    $data[$k]['permanent_commission'] = dd_money_format($v['commission'] - $tempData['commission'],$moeny_weishu);
                }
                if(getcustom('member_tag_addinput')){
                    $html = '';
                    $tagIds = array_filter(explode(',', $v['tags'] ?? ''));
                    if (!empty($tagIds)) {
                        $tagOrders = Db::name('member_tag_age_apply_order')->where('mid', $v['id'])->where('status', 1)->whereIn('tag_id', $tagIds)->select()->toArray();

                        if (!empty($tagOrders)) {
                            $memberTag = Db::name('member_tag')->whereIn('id', $tagIds)->column('apply_formdata', 'id');
                            $first = true;
                            foreach ($tagOrders as $order) {
                                $rawdata = $memberTag[$order['tag_id']] ?? '';
                                $rawdata = json_decode($rawdata, true);
                                if (!is_array($rawdata)) continue;

                                $html .= $first ? '' : '<hr style="border-top:1px dashed #ccc; margin:10px 0;">';
                                $first = false;

                                foreach ($rawdata as $idx => $field) {
                                    $rawValue = $order['form' . $idx] ?? '';
                                    $value = strpos($rawValue, '^_^') !== false ? explode('^_^', $rawValue)[1] ?? '' : $rawValue;
                                    if ($value) {
                                        $html .= "<div>" . $field['val1'] . "：{$value}</div>";
                                    }
                                }
                            }
                        }
                    }
                    $data[$k]['member_tag_data'] = $html;
                }
                if(getcustom('gufeng_waimao_custom')){
                    //统计运营服务费
                    $fuwu_money = 0+ Db::name('fuwu_user')->where('mid',$v['id'])->sum('fuwu_money');
                    $data[$k]['fuwu_money'] = $fuwu_money;
                }
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'role'=>$role]);
		}

		if($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/recharge',$this->auth_data)){
			$haverechargeAuth = true;
		}else{
			$haverechargeAuth = false;
		}
		if($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/addscore',$this->auth_data)){
			$haveaddscoreAuth = true;
		}else{
			$haveaddscoreAuth = false;
		}
		if($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/addcommission',$this->auth_data)){
			$haveaaddcommissionAuth = true;
		}else{
			$haveaaddcommissionAuth = false;
		}
		if($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/addtoken',$this->auth_data)){
			$haveaddtokenAuth = true;
		}else{
			$haveaddtokenAuth = false;
		}
        if(getcustom('pay_yuanbao') && ($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/addyuanbao',$this->auth_data))){
            $haveaddyuanbaoAuth = true;
        }else{
            $haveaddyuanbaoAuth = false;
        }
        if(getcustom('member_friend') && ($this->auth_data == 'all' || in_array('Friend/*',$this->auth_data) || in_array('Friend/index',$this->auth_data))){
            View::assign('haveFriendAuth',true);
        }
        if(getcustom('member_overdraft_money') && ($this->auth_data == 'all' || in_array('OverdraftMoney/recharge',$this->auth_data))){
            View::assign('rechargeOverdraftMoneyAuth',true);
        }
        if(getcustom('product_service_fee') && ($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/addServiceFee',$this->auth_data))){
            $haveaddservicefeeAuth = true;
        }else{
            $haveaddservicefeeAuth = false;
        }
		View::assign('aid',aid);
		View::assign('levelArr',$levelArr);
		$sort = true;
        if(getcustom('w7moneyscore')) {
            $w7moneyscore = $this->adminSet['w7moneyscore'];
            if($w7moneyscore == 1)
            $sort = false;
        }

		$adminset = getAdminSet();
        $admin = Db::name('admin')->where('id',aid)->find();

        View::assign('haverechargeAuth',$haverechargeAuth);
        View::assign('haveaddscoreAuth',$haveaddscoreAuth);
        View::assign('haveaddservicefeeAuth',$haveaddservicefeeAuth);
        View::assign('haveaaddcommissionAuth',$haveaaddcommissionAuth);
        View::assign('haveaddtokenAuth',$haveaddtokenAuth);
        View::assign('haveaddyuanbaoAuth',$haveaddyuanbaoAuth);
        View::assign('sort',$sort);
        View::assign('adminset',$adminset);
        View::assign('admin',$admin);
        if(getcustom('other_money')){
            //是否有多账户权限
            $othermoney_status = Db::name('admin')->where('id',aid)->value('othermoney_status');
            if($othermoney_status != 1){
                View::assign('othermoney_status',false);
            }else{
                View::assign('othermoney_status',true);
            }
            View::assign('haveaddmoney2Auth',true);
            View::assign('haveaddmoney3Auth',true);
            View::assign('haveaddmoney4Auth',true);
            View::assign('haveaddmoney5Auth',true);
            View::assign('haveaddfrozen_moneyAuth',true);
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data)){
                if(!in_array('Member/addmoney2',$this->auth_data)){
                    View::assign('haveaddmoney2Auth',false);
                }
                if(!in_array('Member/addmoney3',$this->auth_data)){
                    View::assign('haveaddmoney3Auth',false);
                }
                if(!in_array('Member/addmoney4',$this->auth_data)){
                    View::assign('haveaddmoney4Auth',false);
                }
                if(!in_array('Member/addmoney5',$this->auth_data)){
                    View::assign('haveaddmoney5Auth',false);
                }
                if(!in_array('Member/addfrozen_money',$this->auth_data)){
                    View::assign('haveaddfrozen_moneyAuth',false);
                }
            }
        }

		
		$business_selfscore = 0;
		if(getcustom('business_selfscore')){
			$bset = getBusinessSysset(aid);
			if($bset['business_selfscore']==1 && $bset['business_selfscore2']==1){
				$business_selfscore = 1;
			}
		}
		View::assign('business_selfscore',$business_selfscore);
        if(getcustom('member_business')){
            if(!bid){
                $blist = Db::name('business')->where('aid',aid)->field('id,name')->select()->toArray();
                View::assign('blist',$blist);
            }
            if($this->auth_data == 'all' || in_array('MemberBusiness',$this->auth_data)){
                $showbusiness = true;
            }else{
                $showbusiness = false;
            }
            View::assign('showbusiness',$showbusiness);
        }
		if(getcustom('member_tag')){
			View::assign('taglist',$tagdata);
		}
        if(getcustom('member_goldmoney_silvermoney')){
            $showgoldmoney = true;$showsilvermoney = true;
            //平台权限
            if($this->auth_data != 'all' && !in_array('Member/addGoldmoney',$this->auth_data)){
                $showgoldmoney = false;
            }
            if($this->auth_data != 'all' && !in_array('Member/addSilvermoney',$this->auth_data)){
                $showsilvermoney = false;
            }
            View::assign('showgoldmoney',$showgoldmoney);
            View::assign('showsilvermoney',$showsilvermoney);
        }
		if(getcustom('hotel')){
			$text = \app\model\Hotel::gettext(aid);
			View::assign('text',$text);
		}
        if(getcustom('member_shopscore')){
            $membershopscoreauth = false;
            $haveaddshopscoreAuth = false;
            //查询权限组
            if(!$user){
                $user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            }
            //如果开启了产品积分权限
            if($user['auth_type'] == 1){
                $membershopscoreauth = true;
            }else{
                $admin_auth = json_decode($user['auth_data'],true);
                if(in_array('MemberShopscoreAuth,MemberShopscoreAuth',$admin_auth)){
                    $membershopscoreauth = true;
                }
            }
            if($membershopscoreauth){
                if($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/addshopscore',$this->auth_data)){
                    $haveaddshopscoreAuth = true;
                }
            }
            View::assign('haveaddshopscoreAuth',$haveaddshopscoreAuth);
            View::assign('membershopscoreauth',$membershopscoreauth);
        }
        if(getcustom('member_upgradescore')){
            $memberupgradescoreauth = false;
            $haveaddupgradescoreAuth = false;
            //查询权限组
            if(!$user){
                $user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            }
            //如果开启了升级积分权限
            if($user['auth_type'] == 1){
                $memberupgradescoreauth = true;
            }else{
                $admin_auth = json_decode($user['auth_data'],true);
                if(in_array('MemberUpgradescoreAuth,MemberUpgradescoreAuth',$admin_auth)){
                    $memberupgradescoreauth = true;
                }
            }
            if($memberupgradescoreauth){
                if($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/addupgradescore',$this->auth_data)){
                    $haveaddupgradescoreAuth = true;
                }
            }
            View::assign('haveaddupgradescoreAuth',$haveaddupgradescoreAuth);
            View::assign('memberupgradescoreauth',$memberupgradescoreauth);
            $text = \app\model\Hotel::gettext(aid);
            View::assign('text',$text);
        }

        $freeze_show = 0;
        if(getcustom('yx_score_freeze') || getcustom('yx_score_freeze_release')){
            $freeze_set = Db::name('score_freeze_set')->where('aid',aid)->where('bid',0)->find();
            if($freeze_set['status']){
                $freeze_show = 1;
            }
        }
        View::assign('freeze_show',$freeze_show);
		return View::fetch();
    }
	//导出
	public function excel(){
        set_time_limit(0);
        ini_set('memory_limit',-1);
		$levelList = Db::name('member_level')->where('aid',aid)->select()->toArray();
		$levelArr = array();
		foreach($levelList as $v){
			$levelArr[$v['id']] = $v['name'];
		}

		if(input('param.field') && input('param.order')){
			$order = input('param.field').' '.input('param.order');
		}else{
			$order = 'id desc';
		}
        $page = input('param.page')?:1;
        $limit = input('param.limit')?:10;
		$where = [];
		$where[] = ['aid','=',aid];
        if(getcustom('member_business')){
            if(bid){
                $where[] = ['bid','=',bid];
            }else{
                if(input('?param.bid') && input('param.bid')!=='') $where[] = ['bid','=',input('param.bid')];
            }
        }
		if(input('param.mid')) $where[] = ['id','=',input('param.mid')];
		if(input('param.pid')) $where[] = ['pid','=',input('param.pid')];
		if(input('param.isgetcard')){
			if(input('param.isgetcard') == 1){
				$where[] = ['','exp',Db::raw('card_code is not null')];
			}else{
				$where[] = ['','exp',Db::raw('card_code is null')];
			}
		}
		if(input('param.nickname')) $where[] = ['nickname|tel|realname','like','%'.input('param.nickname').'%'];
		if(input('param.realname')) $where[] = ['realname','like','%'.input('param.realname').'%'];
		if(input('param.levelid')) $where[] = ['levelid','=',input('param.levelid')];
		if(input('param.ctime') ){
			$ctime = explode(' ~ ',input('param.ctime'));
			$where[] = ['createtime','>=',strtotime($ctime[0])];
			$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
		}

		if(input('param.fxmid')){
			$fxmid = input('param.fxmid/d');
			if(input('param.deep') == 1){
				$where[] = ['pid','=',$fxmid];
			}elseif(input('param.deep') == 2){
				$where[] = Db::raw("pid in(select id from ".table_name('member')." where pid=".$fxmid.")");
			}elseif(input('param.deep') == 3){
				$where[] = Db::raw("pid in(select id from ".table_name('member')." where pid in(select id from ".table_name('member')." where pid=".$fxmid."))");
			}
		}
		if(getcustom('member_tag')){
			if(input('?param.tagid') && input('param.tagid')!==''){
				$where[] = Db::raw("find_in_set(".input('param.tagid/d').",tags)");
			}
		}

        $member_unused_days = getcustom('member_unused_days');//会员未消费天数
        if($member_unused_days) {

            //商品购买，积分兑换，商家打赏，买单
            $unusedPayType = ['shop','scoreshop','maidan','business_reward'];
            $unusedPayType_s = implode("','",$unusedPayType);

            //根据payorder表的paytime时间联查每个会员的未消费天数
            $unused_days = input('param.unused_days');
            $unused_days_end = input('param.unused_days_end');

            if((isset($unused_days) && $unused_days !== '') && (isset($unused_days_end) && $unused_days_end !== '')){

                if($unused_days <= 0){
                    showmsg('未消费天数开始值必须大于0（若查询某一天，开始值和结束值输入相同值）');
                }
                if($unused_days_end <= 0){
                    showmsg('未消费天数结束值必须大于0（若查询某一天，开始值和结束值输入相同值）');
                }
                if($unused_days && !$unused_days_end){
                    showmsg('请输入未消费天数结束值（若查询某一天，开始值和结束值输入相同值）');
                }
                if(!$unused_days && $unused_days_end){
                    showmsg('请输入未消费天数开始值（若查询某一天，开始值和结束值输入相同值）');
                }
                if($unused_days_end < $unused_days){
                    showmsg('未消费天数结束值不能小于开始值');
                }

                $having_where = 'unused_days > 0 and unused_days >= ' . floatval($unused_days) . ' and unused_days <= ' . floatval($unused_days_end);
                if($unused_days_end == $unused_days){
                    $having_where = 'unused_days > 0 and unused_days <= ' . floatval($unused_days);
                }
                //$unused_days = $unused_days + 1;
                $count_sql = Db::name('member')
                    ->whereExists(function ($query) {
                        $query->name('payorder')
                            ->where('ddwx_payorder.mid=ddwx_member.id');
                    })
                    ->field([
                        "ROUND((UNIX_TIMESTAMP(NOW()) - COALESCE((SELECT MAX(paytime) FROM ddwx_payorder WHERE ddwx_payorder.mid = ddwx_member.id and ddwx_payorder.aid=".aid." and ddwx_payorder.status = 1 and ddwx_payorder.type in('".$unusedPayType_s."')), 0)) / 86400, 0)" => "unused_days"
                    ])
                    ->where($where)
                    // 添加未消费天数筛选条件（使用HAVING）
                    ->having($having_where)
                    ->buildSql();
                $count = Db::table([$count_sql => 'temp'])->count();

                $list =  Db::name('member')
                    ->whereExists(function ($query) {
                        $query->name('payorder')
                            ->where('ddwx_payorder.mid=ddwx_member.id');
                    })
                    ->field([
                        "ddwx_member.*",
                        "ROUND((UNIX_TIMESTAMP(NOW()) - COALESCE((SELECT MAX(paytime) FROM ddwx_payorder WHERE ddwx_payorder.mid = ddwx_member.id and ddwx_payorder.aid=".aid." and ddwx_payorder.status = 1 and ddwx_payorder.type in('".$unusedPayType_s."')), 0)) / 86400, 0)" => "unused_days"
                    ])
                    // 添加未消费天数筛选条件（使用HAVING）
                    ->having($having_where)
                    ->where($where)->page($page,$limit)->order($order)->select()->toArray();
                //var_dump(Db::name('member')->getLastSql());exit;
            }else{
                $count = 0 + Db::name('member')->where($where)->count();
                $list = Db::name('member')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            }

        }else{
            $count = 0 + Db::name('member')->where($where)->count();
            $list = Db::name('member')->where($where)->page($page,$limit)->order($order)->select()->toArray();
        }

        $title = array('ID','头像','昵称','来源','推荐人','省份','城市','姓名','电话',t('余额'),t('积分'),t('佣金'),'等级','身份证号','性别','生日','备注','加入时间','关注状态','公众号openid','小程序openid');


        if(getcustom('member_business')){
            if(!bid && ($this->auth_data == 'all' || in_array('MemberBusiness',$this->auth_data))){
                $title = array('ID','头像','昵称','所属商家','来源','推荐人','省份','城市','姓名','电话',t('余额'),t('积分'),t('佣金'),'等级','加入时间','关注状态','公众号openid','小程序openid');
            }
        }
        elseif(getcustom('pay_yuanbao')){
            $title = array('ID','头像','昵称','来源','推荐人','省份','城市','姓名','电话',t('余额'),t('积分'),t('佣金'),t('元宝'),'等级','加入时间','关注状态','公众号openid','小程序openid');
        }
        elseif(getcustom('memberlist_showteamyeji')){
            $title = array('ID','头像','昵称','来源','推荐人','省份','城市','姓名','电话',t('余额'),t('积分'),t('佣金'),'等级','团队人数','团队业绩','团队订单数','加入时间','关注状态','公众号openid','小程序openid');
        }
		elseif(getcustom('member_tag')){
			$title = array('ID','头像','昵称','来源','推荐人',t('会员').'标签','省份','城市','姓名','电话',t('余额'),t('积分'),t('佣金'),'等级','加入时间','关注状态','公众号openid','小程序openid');
		}
        elseif(getcustom('shop_label')){
            $title[] = '商品标签';
        }

        if(getcustom('member_unused_days')){
            $title[] = '未消费天数';
        }
        if(getcustom('member_shopscore')){
            $membershopscoreauth = false;
            //查询权限组
            if(!$user){
                $user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            }
            //如果开启了产品积分权限
            if($user['auth_type'] == 1){
                $membershopscoreauth = true;
            }else{
                $admin_auth = json_decode($user['auth_data'],true);
                if(in_array('MemberShopscoreAuth,MemberShopscoreAuth',$admin_auth)){
                    $membershopscoreauth = true;
                }
            }
            if($membershopscoreauth){
                $title[] = t('产品积分');
            }
        }
        if(getcustom('member_upgradescore')){
            $memberupgradescoreauth = false;
            //查询权限组
            if(!$user){
                $user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            }
            //如果开启了升级积分权限
            if($user['auth_type'] == 1){
                $memberupgradescoreauth = true;
            }else{
                $admin_auth = json_decode($user['auth_data'],true);
                if(in_array('MemberUpgradescoreAuth,MemberUpgradescoreAuth',$admin_auth)){
                    $memberupgradescoreauth = true;
                }
            }
            if($memberupgradescoreauth){
                $text = \app\model\Hotel::gettext(aid);
                $title[] = $text['升级积分'];
            }
        }
        $moeny_weishu = $this->money_weishu;
        $moeny_weishu2 = $this->money_weishu2;

        if(getcustom('register_fields')){
            //自定义注册导出
            $form = Db::name("register_form")->where('aid', aid)->find();
            if($form){
                $formcontent = $form['content']?json_decode($form['content'],true):[];
                foreach($formcontent as $k=>$v){
                    $title[]=$v['val1'];
                }
            }
        }
        if(getcustom('commission_xianjin_percent')){
            $title[] = '现金';
        }
		$data = array();
		foreach($list as $k=>$vo){
			if($vo['platform']=='wx'){
				$vo['platform'] = '小程序';
			}elseif($vo['platform']=='mp'){
				$vo['platform'] = '公众号';
			}elseif($vo['platform']=='h5'){
				$vo['platform'] = 'H5';
			}elseif($vo['platform']=='wx_channels'){
                $vo['platform'] = '微信小店';
            }
			if($vo['subscribe']==1){
				$vo['subscribe'] = '已关注';
			}else{
				$vo['subscribe'] = '未关注';
			}
            $vo['money'] = \app\common\Member::getmoney($vo);
            $vo['score'] = \app\common\Member::getscore($vo);
			$vo['levelname'] = $levelArr[$vo['levelid']];
			//上级
            $pmember = Db::name('member')->where('id',$vo['pid'])->field('id,nickname')->find();
            if($pmember){
                $vo['pmember'] = $pmember['nickname'].'(ID:'.$pmember['id'].')';
            }else{
                $vo['pmember'] = '暂无';
            }
            $vo['commission'] = dd_money_format($vo['commission'],$moeny_weishu);
            $vo['money']      = dd_money_format($vo['money'],$moeny_weishu2);

            $sex = '';
            if($vo['sex'] == 1){
                $sex = '男';
            }else if($vo['sex'] == 2){
                $sex = '女';
            }else if($vo['sex'] == 0){
                $sex = '未知';
            }
            $newdata = array($vo['id'],$vo['headimg'],$vo['nickname'],$vo['platform'],$vo['pmember'],$vo['province'],$vo['city'],$vo['realname'],$vo['tel'],$vo['money'],$vo['score'],$vo['commission'],$vo['levelname'],$vo['usercard'],$sex,$vo['birthday'],$vo['remark'],date('Y-m-d H:i',$vo['createtime']),$vo['subscribe'],$vo['mpopenid'],$vo['wxopenid']);
            //上面要定义表头标题
            if(getcustom('member_business')){
                if(!bid && ($this->auth_data == 'all' || in_array('MemberBusiness',$this->auth_data))){
                    if($vo['bid'] > 0){
                        $bname = Db::name('business')->where('aid',aid)->where('id',$vo['bid'])->value('name');
                    }else{
                        $bname = '平台';
                    }
                    $newdata = array($vo['id'],$vo['headimg'],$vo['nickname'],$bname,$vo['platform'],$vo['pmember'],$vo['province'],$vo['city'],$vo['realname'],$vo['tel'],$vo['money'],$vo['score'],$vo['commission'],$vo['levelname'],date('Y-m-d H:i',$vo['createtime']),$vo['subscribe'],$vo['mpopenid'],$vo['wxopenid']);
                }
            }else if(getcustom('pay_yuanbao')){
                $newdata = array($vo['id'],$vo['headimg'],$vo['nickname'],$vo['platform'],$vo['pmember'],$vo['province'],$vo['city'],$vo['realname'],$vo['tel'],$vo['money'],$vo['score'],$vo['commission'],$vo['yuanbao'],$vo['levelname'],date('Y-m-d H:i',$vo['createtime']),$vo['subscribe'],$vo['mpopenid'],$vo['wxopenid']);
            }else if(getcustom('memberlist_showteamyeji')){
                if(input('param.teamyeji_time') ){
                    $teamyeji_time = explode(' ~ ',input('param.teamyeji_time'));
                    $date_start2 = strtotime($teamyeji_time[0]);
                    $date_end2 = strtotime($teamyeji_time[1]) + 86399;
                }               
                
                $yejiwhere = [];
                $yejiwhere[] = ['status','in','1,2,3'];
                if($date_start2 && $date_end2){
                    $yejiwhere[] = ['createtime','between',[$date_start2,$date_end2]];
                }
                $yejiwhere_g = $yejiwhere;

                $downmids = \app\common\Member::getdownmids(aid,$vo['id']);
                if($downmids){
                    $teamyeji = Db::name('shop_order_goods')->where('aid',aid)->where('mid','in',$downmids)->where($yejiwhere_g)->sum('real_totalprice');
                    $ordercount = Db::name('shop_order')->where('aid',aid)->where('mid','in',$downmids)->where($yejiwhere)->count();
                    

                    $vo['teamyeji'] = dd_money_format($teamyeji,2);
                    $vo['ordercount'] = $ordercount;
                    $vo['downcount'] = count($downmids);
                }else{
                    $vo['teamyeji'] = 0;
                    $vo['ordercount'] = 0;
                    $vo['downcount'] = 0;
                    $vo['prosum'] = 0;
                }
                
                $newdata = array($vo['id'],$vo['headimg'],$vo['nickname'],$vo['platform'],$vo['pmember'],$vo['province'],$vo['city'],$vo['realname'],$vo['tel'],$vo['money'],$vo['score'],$vo['commission'],$vo['levelname'],$vo['downcount'],$vo['teamyeji'],$vo['ordercount'],date('Y-m-d H:i',$vo['createtime']),$vo['subscribe'],$vo['mpopenid'],$vo['wxopenid']);
            }elseif(getcustom('member_tag')){
                $tagname='';
				$tagdata = Db::name('member_tag')->where('aid',aid)->column('name','id');
				if($vo['tags']){ 
					$tags = explode(',',$vo['tags']);
					foreach ($tags as $t){
						$tagname .= $tagdata[$t].",";
					}
                    $tagname = rtrim($tagname,',');
				}else{
					$tagname = '';
				}
                $vo['tagname'] = $tagname;
				 $newdata = array($vo['id'],$vo['headimg'],$vo['nickname'],$vo['platform'],$vo['pmember'],$vo['tagname'],$vo['province'],$vo['city'],$vo['realname'],$vo['tel'],$vo['money'],$vo['score'],$vo['commission'],$vo['levelname'],date('Y-m-d H:i',$vo['createtime']),$vo['subscribe'],$vo['mpopenid'],$vo['wxopenid']);
			}
            if(getcustom('shop_label')){
                $labelnames = '无';
                if($vo['labelid'] > 0){
                    $labels = Db::name('shop_label')->where('id','in',$vo['labelid'])->where('aid',aid)->order('sort desc,id desc')->column('name');
                    if($labels){
                        $labelnames = implode(' ',$labels);
                    }
                }
                $newdata[] = $labelnames;
            }
            if(getcustom('member_shopscore')){
                if($membershopscoreauth){
                    $newdata[] = $vo['shopscore'];
                }
            }
            if(getcustom('member_upgradescore')){
                if($memberupgradescoreauth){
                    $newdata[] = $vo['upgradescore'];
                }
            }

            if(getcustom('register_fields')){
                //自定义注册导出

                if($form){
                    $record = Db::name('register_form_record')->where('id',$vo['form_record_id'])->where('bid',bid)->where('aid',aid)->find();
                    if($record){
                        foreach($formcontent as $k=>$d){
                            $newdata[] = $record['form'.$k];
                        }
                    }
                }
            }
            if(getcustom('commission_xianjin_percent')){
                $newdata[] = $vo['xianjin'];
            }

            if(getcustom('member_unused_days')){
                if(getcustom('member_unused_days')){
                    if(!$unused_days && !$unused_days_end){
                        $payData = Db::name('payorder')->where('aid',aid)->where('mid',$vo['id'])->where('status',1)->where('type','in',$unusedPayType)->whereNotNull('paytime')->order('paytime','desc')->find();
                        //var_dump(Db::name('payorder')->getLastSql());
                        if(!$payData){
                            $newdata[] = '未消费过';
                        }else{
                            $wxf = bcdiv(strtotime(date('Y-m-d').' 23:59:59') - $payData['paytime'],86400,0);
                            $wxfd = ($wxf < 0) ? 0 : $wxf;
                            $newdata[] = $wxfd.'天未消费';
                        }
                    }else{
                        $newdata[] = intval($vo['unused_days']).'天未消费';
                    }
                }
            }
            $data[] = $newdata;
		}
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	//导入
	public function importexcel(){
		set_time_limit(0);
		ini_set('memory_limit',-1);
		$file = input('post.file');
		$exceldata = $this->import_excel($file);
		$levelList = Db::name('member_level')->where('aid',aid)->select()->toArray();
		$levelArr = array();
		foreach($levelList as $v){
			$levelArr[$v['name']] = $v['id'];
		}
		$defaultlevel = Db::name('member_level')->where('aid',aid)->where('isdefault',1)->find();

		$insertnum = 0;
		$updatenum = 0;
		foreach($exceldata as $data){
			if($data[6]){
				$indata = [];
				$indata['headimg'] = $data[0] ? $data[0] : PRE_URL.'/static/img/touxiang.png';
				$indata['nickname'] = preg_replace('/[\x{10000}-\x{10FFFF}]/u', ' ', $data[1]);
				$indata['platform'] = $this->getplatform(trim($data[2]));
				$indata['province'] = trim($data[3]);
				$indata['city'] = trim($data[4]);
				$indata['realname'] = trim($data[5]);
				$indata['tel'] = trim($data[6]);
				$indata['money'] = trim($data[7]);
				$indata['score'] = trim($data[8]);
				$indata['commission'] = trim($data[9]);
				$indata['levelid'] = $levelArr[$data[10]] ? $levelArr[$data[10]] : $defaultlevel['id'];
				$indata['subscribe'] = ($data[11] == '已关注' ? 1 : 0);
				$indata['mpopenid'] = trim($data[12]);
				$indata['wxopenid'] = trim($data[13]);
				if($data[14] && trim($data[14])!=''){
					$indata['pwd'] = md5(trim($data[14]));
				}
				$member = [];
				if(!$member && $indata['wxopenid']){
					$member = Db::name('member')->where('aid',aid)->where('wxopenid',$indata['wxopenid'])->find();
				}
				if(!$member && $indata['mpopenid']){
					$member = Db::name('member')->where('aid',aid)->where('mpopenid',$indata['mpopenid'])->find();
				}
				if(!$member && $indata['tel']){
					$member = Db::name('member')->where('aid',aid)->where('tel',$indata['tel'])->find();
				}
                $update = $indata;
				// if($indata['money'] === '') unset($indata['money']);
				// if($indata['score'] === '') unset($indata['score']);
				// if($indata['commission'] === '') unset($indata['commission']);
                //通过统一方法更新以下字段
                unset($indata['money']);
                unset($indata['score']);
                unset($indata['commission']);
				if($indata['mpopenid'] == '') unset($indata['mpopenid']);
				if($indata['wxopenid'] == '') unset($indata['wxopenid']);
				if($indata['tel'] == '') unset($indata['tel']);
				if($member){
					if($indata['headimg'] == PRE_URL.'/static/img/touxiang.png') unset($indata['headimg']);
					if($indata['nickname'] == '') unset($indata['nickname']);
					if($indata['platform'] == '') unset($indata['platform']);
					if($indata['province'] == '') unset($indata['province']);
					if($indata['city'] == '') unset($indata['city']);
					if($indata['realname'] == '') unset($indata['realname']);
					if($indata['tel'] == '') unset($indata['tel']);
					if($indata['levelid'] == '') unset($indata['levelid']);
					if($indata['subscribe'] == '') unset($indata['subscribe']);
					if(getcustom('member_import')){
                        if($data[16]) $data[16] = preg_replace('/[\x{10000}-\x{10FFFF}]/u', ' ', $data[16]);
						if(trim($data[15]) && trim($data[16])){
							$pmember = Db::name('member')->where(['aid'=>aid,'tel'=>$data[15],'nickname'=>$data[16]])->find();
						}elseif(trim($data[15])){
							$pmember = Db::name('member')->where(['aid'=>aid,'tel'=>$data[15]])->find();
						}elseif(trim($data[16])){
							$pmember = Db::name('member')->where(['aid'=>aid,'tel'=>$data[16]])->find();
						}
                        if($pmember){
                            $indata['pid'] = $pmember['id'];
                        }
						$indata['id'] = $member['id'];
						$mid = \app\model\Member::edit(aid,$indata);
                        if(!empty($update['money'])) {
                            \app\common\Member::addmoney(aid,$member['id'],$member['money']*-1,'导入编辑会员');
                            \app\common\Member::addmoney(aid,$member['id'],$update['money'],'导入编辑会员');
                        }
                        if(!empty($update['score'])) {
                            \app\common\Member::addscore(aid,$member['id'],$member['score']*-1,'导入编辑会员');
                            \app\common\Member::addscore(aid,$member['id'],$update['score'],'导入编辑会员');
                        }
                        if(!empty($update['commission'])) {
                            \app\common\Member::addcommission(aid,$member['id'],0,$member['commission']*-1,'导入编辑会员');
                            \app\common\Member::addcommission(aid,$member['id'],0,$update['commission'],'导入编辑会员');
                        }
					}else{
						Db::name('member')->where('aid',aid)->where('id',$member['id'])->update($indata);
                        if(!empty($update['money'])) {
                            \app\common\Member::addmoney(aid,$member['id'],$member['money']*-1,'导入编辑会员');
                            \app\common\Member::addmoney(aid,$member['id'],$update['money'],'导入编辑会员');
                        }
                        if(!empty($update['score'])) {
                            \app\common\Member::addscore(aid,$member['id'],$member['score']*-1,'导入编辑会员');
                            \app\common\Member::addscore(aid,$member['id'],$update['score'],'导入编辑会员');
                        }
                        if(!empty($update['commission'])) {
                            \app\common\Member::addcommission(aid,$member['id'],0,$member['commission']*-1,'导入编辑会员');
                            \app\common\Member::addcommission(aid,$member['id'],0,$update['commission'],'导入编辑会员');
                        }
					}
                    $mid = $member['id'];
                    \app\common\System::plog('导入编辑会员'.$member['id']);
					$updatenum++;
				}else{
					if(getcustom('member_import')){
						if(trim($data[15]) && trim($data[16])){
							$pmember = Db::name('member')->where(['aid'=>aid,'tel'=>$data[15],'nickname'=>$data[16]])->find();
						}elseif(trim($data[15])){
							$pmember = Db::name('member')->where(['aid'=>aid,'tel'=>$data[15]])->find();
						}elseif(trim($data[16])){
							$pmember = Db::name('member')->where(['aid'=>aid,'nickname'=>$data[16]])->find();
						}
						$indata['aid'] = aid;
						$indata['sex'] = 3;
						$indata['createtime'] = time();
						$indata['pid'] = $pmember['id'];
                        if(getcustom('member_business')){
                            //商户注册会员
                            if(bid){
                                $indata['bid'] = bid;
                            }
                        }
						$mid = \app\model\Member::add(aid,$indata);
                        if(!empty($update['money'])) \app\common\Member::addmoney(aid,$mid,$update['money'],'导入添加会员');
                        if(!empty($update['score']))  \app\common\Member::addscore(aid,$mid,$update['score'],'导入添加会员');
                        if(!empty($update['commission'])) \app\common\Member::addcommission(aid,$mid,0,$update['commission'],'导入添加会员',1);
                        \app\common\System::plog('导入添加会员'.$mid);
					}else{		
						$indata['aid'] = aid;
						$indata['sex'] = 3;
						$indata['createtime'] = time();
                        $indata['random_str'] = random(16);
                        if(getcustom('member_business')){
                            //商户注册会员
                            if(bid){
                                $indata['bid'] = bid;
                            }
                        }
                        $mid = Db::name('member')->insertGetId($indata);
                        if(!empty($update['money'])) \app\common\Member::addmoney(aid,$mid,$update['money'],'导入添加会员');
                        if(!empty($update['score']))  \app\common\Member::addscore(aid,$mid,$update['score'],'导入添加会员');
                        if(!empty($update['commission'])) \app\common\Member::addcommission(aid,$mid,0,$update['commission'],'导入添加会员',1);
                        \app\common\System::plog('导入添加会员'.$mid);
					}
					$insertnum++;
				}

                if(getcustom('member_sync_xiaoe')){
                    //小鹅通会员同步
                    \app\custom\Xiaoe::getUserInfo(aid,$mid);

                    if($member){
                        //更新小鹅通会员信息
                        \app\custom\Xiaoe::updateUser(aid,$mid);
                    }
                }
			}
		}
		\app\common\System::plog('导入会员');
		return json(['status'=>1,'msg'=>'成功新增'.$insertnum.'条数据，修改'.$updatenum.'条数据']);
	}
    public function importexcel_dyzx(){
        if(getcustom('member_import_dyzx')){
            //东营中讯定制导入
            set_time_limit(0);
            ini_set('memory_limit',-1);
            $file = input('post.file');
            $exceldata = $this->import_excel($file);
            $levelList = Db::name('member_level')->where('aid',aid)->select()->toArray();
            $levelArr = array();
            foreach($levelList as $v){
                $levelArr[$v['name']] = $v['id'];
            }
            $defaultlevel = Db::name('member_level')->where('aid',aid)->where('isdefault',1)->find();

            Db::startTrans();
            $ids = [];
            $insertnum = 0;
            $updatenum = 0;
            foreach($exceldata as $data){
                $indata = [];
                $indata['headimg'] = $data[0] ? $data[0] : PRE_URL.'/static/img/touxiang.png';
                $indata['realname'] = trim($data[2]);
                $indata['tel'] = trim($data[3]);
                $indata['nickname'] = trim($data[5]);
                $indata['levelid'] = $levelArr[$data[4]] ? $levelArr[$data[4]] : $defaultlevel['id'];
                $indata['money'] = trim($data[6]);
                $indata['score'] = trim($data[7]);
                $indata['random_str'] = random(16);
                if(trim($data[8])){
                    $indata['import_yeji'] = trim($data[8]);
                }
                if(trim($data[9])){
                    $indata['wxopenid'] = trim($data[9]);
                }
                if($data[14] && trim($data[14])!=''){
                    $indata['pwd'] = md5(trim($data[14]));
                }
                $member = [];

                if(!$member && $indata['tel']){
                    $member = Db::name('member')->where('aid',aid)->where('tel',$indata['tel'])->find();
                }
                $update = $indata;
                //通过统一方法更新以下字段
                unset($indata['money']);
                unset($indata['score']);
                unset($indata['commission']);

                $indata['aid'] = aid;
                $indata['sex'] = 1;
                $indata['createtime'] = time();
                $mid = Db::name('member')->insertGetId($indata);
                $pid = trim($data[1]);
                $old_mid = trim($data[0]);
                $mids[$old_mid] = $mid;
                $pids[$old_mid] = $pid;
                if(!empty($update['money'])) \app\common\Member::addmoney(aid,$mid,$update['money'],'导入添加会员');
                if(!empty($update['score']))  \app\common\Member::addscore(aid,$mid,$update['score'],'导入添加会员');
                \app\common\System::plog('导入添加会员'.$mid);
                $insertnum++;
            }
            foreach($mids as $old_mid => $mid){
                $old_pid = $pids[$old_mid];
                $pid = $mids[$old_pid];
                $rs = m::edit(aid,['id'=>$mid,'pid'=>$pid]);
            }
            Db::commit();
            \app\common\System::plog('导入会员');
            return json(['status'=>1,'msg'=>'成功新增'.$insertnum.'条数据，修改'.$updatenum.'条数据']);
        }
    }

	public function getplatform($str){
		if($str == '公众号'){
			return 'mp';
		}elseif($str == '小程序'){
			return 'wx';
		}elseif($str == 'H5'){
			return 'h5';
		}else{
			return $str;
		}
	}
	//会员充值
	public function recharge(){
        if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/recharge',$this->auth_data)){
            return json(['status'=>0,'msg'=>'无权限']);
        }

		$mid = input('post.rechargemid/d');
        $where = [];
        $where[] = ['id','=',$mid];
        if(getcustom('member_business')){
            if(bid){
                $where[] = ['bid','=',bid];
            }
        }
        $where[] = ['aid','=',aid];
        $count = Db::name('member')->where($where)->count('id');
        if(!$count){
             return json(['status'=>0,'msg'=>t('会员').'不存在']);
        }

		$money = input('post.rechargemoney/f');
        $type = input('post.rechargetype');
		$actionname = '充值';
		if($money == 0 || $money == ''){
			return json(['status'=>0,'msg'=>'请输入金额']);
		}
		if($money < 0) $actionname = '扣费';
		if(session('IS_ADMIN')==0){
			$user = Db::name('admin_user')->where('aid',aid)->where('id',$this->uid)->find();
			$remark = '商家'.$actionname.'，操作员：'.$user['un'];
		}else{
			$remark = '商家'.$actionname;
		}
		$remark1 =  input('post.remark');
		if($remark1) $remark = $remark1;
		$params = [];
        if(getcustom('recharge_use_mendian')){
            $params['mdid'] =  $this->user['mdid']??0;
        }

		$rs = \app\common\Member::addmoney(aid,$mid,$money,$remark,0,$type,'',$params);
		\app\common\System::plog('给会员'.$mid.$actionname.'，金额'.$money);
		if($rs['status']==0) return json($rs);
        //充值余额
        if(getcustom('sms_temp_money_recharge')){
            $tel = Db::name('member')->where('aid',aid)->where('id',$mid)->value('tel');
            if($tel){
                $rs = \app\common\Sms::send(aid,$tel,'tmpl_money_recharge',['money'=>$money,'givemoney'=>0]);
            }
        }
        if(getcustom('recharge_use_mendian')){
            if($money > 0){
                $paytypeid_list = ['wxpay' => 2,'cash' => '0','alipay' => 3];
                $paytypeid= ['wxpay' => '微信支付','cash' => '现金支付','alipay' => '支付宝支付'];
                //增加消费记录
                $ordernum = date('ymdHis').aid.rand(1000,9999);
                $orderdata = [];
                $orderdata['aid'] = aid;
                $orderdata['mid'] = $mid;
                $orderdata['createtime']= time();
                $orderdata['money'] = $money;
                $orderdata['ordernum'] = $ordernum;
                $orderdata['mdid'] =$this->user['mdid']??0;
                $orderdata['status'] = 1;
                $orderdata['uid'] = $this->uid;
                $orderdata['paytype'] = $paytypeid[$type];
                $orderdata['paytypeid'] = $paytypeid_list[$type];
                $orderid = Db::name('recharge_order')->insertGetId($orderdata);
            }
        }
        //马到成功新增短信通道，余额变更通知
        $tel = Db::name('member')->where('aid',aid)->where('id',$mid)->value('tel');
        if($tel){
            $admin_set = getAdminSet(aid, 'name,tel');
            $bname = $admin_set['name'];
            $operate = $money<0?'减少':'增加';
           \app\common\Sms::send(aid,$tel,'tmpl_admin_operate_money',['bname'=>$bname,'remark'=>'充值','operate' => $operate,'money' => $money]);
        }
		return json(['status'=>1,'msg'=>$actionname.'成功']);
	}
	//充值积分
	public function addscore(){
        if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addscore',$this->auth_data)){
            return json(['status'=>0,'msg'=>'无权限']);
        }

		$mid = input('post.id/d');
        $where = [];
        $where[] = ['id','=',$mid];
        if(getcustom('member_business')){
            if(bid){
                $where[] = ['bid','=',bid];
            }
        }
        $where[] = ['aid','=',aid];
        $count = Db::name('member')->where($where)->count('id');
        if(!$count){
             return json(['status'=>0,'msg'=>t('会员').'不存在']);
        }

		$score = input('post.score');
		$remark = input('post.remark');
        $actionname = '增加';
		if($score == 0){
			return json(['status'=>0,'msg'=>'请输入'.t('积分').'数']);
		}
        if($score < 0) $actionname = '扣除';
        $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');

        $is_release = 0;
        if(getcustom('yx_score_freeze') && getcustom('yx_score_freeze_release')){
            $freeze_set = Db::name('score_freeze_set')->where('aid',aid)->where('bid',0)->find();
            if($freeze_set['status']){
                $is_release = 1;
            }
        }
         
        $rs = \app\common\Member::addscore(aid,$mid,$score,$remark,'admin',bid,0,1,['is_release'=>$is_release]);
		\app\common\System::plog('给会员'.$mid.$actionname.'积分'.$score);
		if($rs['status']==0) return json($rs);
		return json(['status'=>1,'msg'=>'操作成功']);
	}

	/** 后台给会员加/扣 AI token（镜像 addscore；走 addAiToken 行锁+ai_token_log 留痕） */
	public function addtoken(){
        if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addtoken',$this->auth_data)){
            return json(['status'=>0,'msg'=>'无权限']);
        }
		$mid = input('post.id/d');
        $where = [];
        $where[] = ['id','=',$mid];
        if(getcustom('member_business')){
            if(bid){
                $where[] = ['bid','=',bid];
            }
        }
        $where[] = ['aid','=',aid];
        $count = Db::name('member')->where($where)->count('id');
        if(!$count){
             return json(['status'=>0,'msg'=>t('会员').'不存在']);
        }
		$tokens = intval(input('post.tokens'));
		$remark = trim((string)input('post.remark'));
        $actionname = '增加';
		if($tokens == 0){
			return json(['status'=>0,'msg'=>'请输入token数']);
		}
        if($tokens < 0) $actionname = '扣除';
        $remark = $remark ? '后台修改：'.$remark : '后台修改';
        $rs = \app\common\Member::addAiToken(aid,$mid,$tokens,'admin_gift','admin',0,$remark);
		\app\common\System::plog('给会员'.$mid.$actionname.'token'.$tokens);
		if($rs['status']==0) return json($rs);
		return json(['status'=>1,'msg'=>'操作成功，当前余额 '.$rs['after'].' 点']);
	}
    //充值金豆
    public function addGoldBean(){
        if(getcustom('gold_bean')) {
            if ($this->auth_data != 'all' && !in_array('addGoldBean', $this->auth_data)) {
                return json(['status' => 0, 'msg' => '无权限']);
            }

            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id', '=', $mid];
            $where[] = ['aid', '=', aid];
            $count = Db::name('member')->where($where)->count('id');
            if (!$count) {
                return json(['status' => 0, 'msg' => t('会员') . '不存在']);
            }

            $gold_bean = input('post.gold_bean');
            $remark = input('post.remark');
            $actionname = '增加';
            if ($gold_bean == 0) {
                return json(['status' => 0, 'msg' => '请输入' . t('金豆') . '数']);
            }
            if ($gold_bean < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改') ? t('后台修改') . '：' . $remark : $remark) : t('后台修改');

            $is_release = 0;

            $rs = \app\common\Member::addgoldbean(aid, $mid, $gold_bean, $remark, 'admin', bid,  ['is_release' => $is_release]);
            \app\common\System::plog('给会员' . $mid . $actionname . t('金豆') . $gold_bean);
            if ($rs['status'] == 0) return json($rs);
            return json(['status' => 1, 'msg' => '操作成功']);
        }
    }
    //充值冻结积分
    public function addfreezescore(){
        if(getcustom('yx_score_freeze_release') || getcustom('yx_score_freeze')){
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addfreezescore',$this->auth_data)){
                return json(['status'=>0,'msg'=>'无权限']);
            }

            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id','=',$mid];
            if(getcustom('member_business')){
                if(bid){
                    $where[] = ['bid','=',bid];
                }
            }
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                 return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }

            $score = input('post.score');
            $remark = input('post.remark');
            $actionname = '增加';
            if($score == 0){
                return json(['status'=>0,'msg'=>'请输入冻结'.t('积分').'数']);
            }
            if($score < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');

            $rs = \app\common\Member::addscorefree(aid,$mid,$score,$remark,'admin',bid);
            \app\common\System::plog('给会员'.$mid.$actionname.'冻结积分'.$score);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);  
        }
        
    }
	//加佣金
	public function addcommission(){
        if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addcommission',$this->auth_data)){
            return json(['status'=>0,'msg'=>'无权限']);
        }

		$mid = input('post.id/d');
        $where = [];
        $where[] = ['id','=',$mid];
        if(getcustom('member_business')){
            if(bid){
                $where[] = ['bid','=',bid];
            }
        }
        $where[] = ['aid','=',aid];
        $count = Db::name('member')->where($where)->count('id');
        if(!$count){
             return json(['status'=>0,'msg'=>t('会员').'不存在']);
        }

		$commission = input('post.commission/f');
		$remark = input('post.remark');
        $actionname = '增加';
		if($commission == 0){
			return json(['status'=>0,'msg'=>'请输入'.t('佣金').'金额']);
		}
        if($commission < 0) $actionname = '扣除';
        $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');
		$rs = \app\common\Member::addcommission(aid,$mid,0,$commission,$remark,1, 'admin');
		\app\common\System::plog('给会员'.$mid.$actionname.t('佣金').$commission);
		if($rs['status']==0) return json($rs);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//编辑
	public function edit(){
		if(input('param.id')){
            $where = [];
            $where[] = ['id','=',input('param.id/d')];
            if(getcustom('member_business')){
                if(bid){
                    $where[] = ['bid','=',bid];
                }
            }
            $where[] = ['aid','=',aid];
			$info = Db::name('member')->where($where)->find();
            $info['money'] = \app\common\Member::getmoney($info);
            $info['score'] = \app\common\Member::getscore($info);
			if(getcustom('member_tag')){
				$info['tags'] = explode(',',$info['tags']);
			}
		}else{
			$info = array('id'=>'');
		}
		$level_cid = Db::name('member_level_category')->where('aid',aid)->where('isdefault',1)->value('id');
        $level_cid = $level_cid ? $level_cid : 0;
		$levelList = Db::name('member_level')->where('aid',aid)->where('cid', $level_cid)->order('sort')->select()->toArray();
		$defaultlevel = Db::name('member_level')->where('aid',aid)->where('isdefault',1)->find();
		$levelArr = Db::name('member_level')->where('aid',aid)->order('sort')->column('name','id');
		if(getcustom('plug_sanyang')) {
            $level_category_extend = Db::name('member_level_category')->where('aid',aid)->where('isdefault',0)->select()->toArray();
            if($level_category_extend) {
                foreach ($level_category_extend as $key => $item) {
                    $level_category_extend[$key]['level_list'] = Db::name('member_level')->where('aid',aid)->where('cid', $item['id'])->order('sort')->select()->toArray();
                }
            }

            View::assign('level_category_extend',$level_category_extend);

            $levelExtendList = Db::name('member_level_record')->where('aid', aid)->where('mid', input('param.id'))->select()->toArray();
            View::assign('levelExtendList',$levelExtendList);
        }
		if(getcustom('register_fields')){
            $sys_form = Db::name("register_form")->where('aid', aid)->find();
            $record = [];
            if($info['form_record_id']){
                $record = Db::name('register_form_record')->where('aid',aid)->where('bid',bid)->where('id',$info['form_record_id'])->find();
            }
            if($sys_form){
                $formcontent = $sys_form['content']?json_decode($sys_form['content'],true):[];
                $record['content'] = $formcontent;
            }
		    View::assign('register_record',$record);
        }

		//标签
		if(getcustom('member_tag')){
			$tagsdata =  Db::name('member_tag')->where('aid',aid)->where('status',1)->select()->toArray();
			View::assign('tagsdata',$tagsdata);
		}

		View::assign('defaultlevel',$defaultlevel);
		View::assign('info',$info);
		View::assign('levelList',$levelList);
		View::assign('levelArr',$levelArr);
		$blist = Db::name('business')->field('id,name')->where('aid',aid)->order('sort desc,id')->select()->toArray();
        View::assign('blist',$blist);

        if(getcustom('member_set')){

            $set        = '';
            $setcontent = '';
            $log        = '';

            $set = Db::name('member_set')->where('aid',aid)->find();
            if($set){
                $setcontent = json_decode($set['content'],true);
                $log = Db::name('member_set_log')->where('formid',$set['id'])->where('mid',$info['id'])->where('aid',aid)->find();
            }

            View::assign('set',$set);
            View::assign('setcontent',$setcontent);
            View::assign('log',$log);
        }
		if(getcustom('member_levelup_auth')){
			if($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/recharge',$this->auth_data)){
				$haverechargeAuth = true;
			}else{
				$haverechargeAuth = false;
			}
			View::assign('haverechargeAuth',$haverechargeAuth);
		}
        if(getcustom('shop_label')){
            //分类
            $labels = Db::name('shop_label')->Field('id,name')->where('aid',aid)->order('sort desc,id desc')->select()->toArray();
            View::assign('labels',$labels);
        }
        if(getcustom('member_tag_pic')){
            View::assign('member_tag_pic',true);
        }

        if($this->auth_data == 'all' || in_array('Member/*',$this->auth_data) || in_array('Member/clearpaypwd',$this->auth_data)){
            $clearpaypwdAuth = true;
        }else{
            $clearpaypwdAuth = false;
        }
        View::assign('clearpaypwdAuth',$clearpaypwdAuth);
		return View::fetch();
	}
	//保存
	public function save(){
		$info = input('post.info/a');
		$defaultlevel = Db::name('member_level')->where('aid',aid)->where('isdefault',1)->find();
		if($info['levelid'] == $defaultlevel['id'] || input('post.levelcq') == 1){
			$info['levelendtime'] = 0;
		}else{
			$info['levelendtime'] = strtotime($info['levelendtime']);
		}

        if($info['pwd']){
			$info['pwd'] = md5($info['pwd']);
		}else{
			unset($info['pwd']);
		}

		if(getcustom('member_richinfo')){
			$info['richinfo'] = \app\common\Common::geteditorcontent($info['richinfo']);
		}

        //验证身份证号唯一性
        if(getcustom('usercard_unique')){
            if($info['usercard']){
                $where_usercard = [];
                $where_usercard[] = ['aid','=',aid];
                $where_usercard[] = ['usercard','=',$info['usercard']];
                if($info['id']){
                    $where_usercard[] = ['id','<>',$info['id']];
                }
                $exit = Db::name('member')->where($where_usercard)->find();
                if($exit){
                    return json(['status'=>0,'msg'=>'身份证号已存在']);
                }
            }
        }
		if($info['id']){

            $where = [];

            $where[] = ['id','=',$info['id']];
            if(getcustom('member_business')){
                if(bid){
                    $where[] = ['bid','=',bid];
                }
            }
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                 return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }

            $member = Db::name('member')->where('id',$info['id'])->find();
            if($info['paypwd']){
                $info['paypwd_rand'] = $member['paypwd_rand']?:make_rand_code(2,4);
                $info['paypwd'] = md5($info['paypwd'].$info['paypwd_rand']);
            }else{
                unset($info['paypwd']);
            }
            if(getcustom('member_add')){
                $tel_member = Db::name('member')->where('aid',aid)->where('tel',$info['tel'])->find();
                if($info['tel'] && $tel_member && $tel_member['id'] != $info['id']){
                    return json(['status'=>0,'msg'=>'当前手机号已存在']);
                }
            }
            $member_tag_age = getcustom('member_tag_age');
            if(getcustom('member_tag')){
                $tags_imp = implode(',',$info['tags']);
                $tags = $info['tags'];
                if($member_tag_age){
                    $tags_old = explode(',',$member['tags']);
                    foreach ($info['tags'] as $v){
                        if(!in_array($v,$tags_old)){
                            $taginfo = Db('member_tag')->where('aid',aid)->where('id',$v)->find();
                            if($taginfo['give_score'] > 0){
                                //判断赠送积分
                                \app\common\Member::addscore(aid,$info['id'],$taginfo['give_score'],'获得会员标签['.$taginfo['name'].']赠送','',0,$taginfo['id']);
                            }
                        }
                    }
                }
                $info['tags'] = $tags_imp;
            }
            if(getcustom('member_tag_pic')){
                $info['tags'] = $tags ?? 0;
            }

			$rs = m::edit(aid,$info);
			if($rs['status'] == 0) return json($rs);
			\app\common\System::plog('编辑会员'.$info['id']);

            if(getcustom('member_vip_edit')){
                //1.原用户的等级 是普通用户 2. 修改的登记 不等于 当前用户的登记
                if($member['levelid'] == $defaultlevel['id'] && $info['levelid'] != $member['levelid']){
                    //增加升级记录
                    $order = [
                        'aid' => aid,
                        'mid' => $info['id'],
                        'from_mid' => 0,
                        'pid'=>$info['pid'],
                        'levelid' => $info['levelid'] ,
                        'title' => '后台升级',
                        'totalprice' => 0,
                        'createtime' => time(),
                        'levelup_time' => time(),
                        'beforelevelid' => $member['levelid'],
                        'form0' => '类型^_^后台升级',
                        'platform' => platform,
                        'status' => 2
                    ];
                    Db::name('member_levelup_order')->insert($order);
                }
            }
            //升级
            if($info['levelid'] != $member['levelid'] && $member['pid'] > 0){
                \app\common\Member::uplv(aid,$member['pid']);
            }
            if($info['pid'] != $member['pid'] && $info['pid'] > 0){
                \app\common\Member::uplv(aid,$info['pid']);
            }
            if($info['levelid'] != $member['levelid']){
                //插入级别变动记录
                $level_sort = Db::name('member_level')->where('aid',aid)->column('sort','id');
                $level_type = $level_sort[$info['levelid']]>$level_sort[$member['levelid']]?'0':'1';
                $remark =  $level_sort[$info['levelid']]>$level_sort[$member['levelid']]?'后台升级':'后台降级';
                $order = [
                    'aid' => $member['aid'],
                    'mid' => $member['id'],
                    'from_mid' => $member['id'],
                    'pid'=>$member['pid'],
                    'levelid' => $info['levelid'],
                    'title' => t('后台修改'),
                    'totalprice' => 0,
                    'createtime' => time(),
                    'levelup_time' => time(),
                    'beforelevelid' => $member['levelid'],
                    'form0' => '类型^_^' . $remark,
                    'platform' => '',
                    'status' => 2,
                    'type' => $level_type
                ];
                Db::name('member_levelup_order')->insert($order);
                //等级变更通知
                $tel = $member['tel']?$member['tel']:'';
                if($tel){
                    //短信通知
                    $oldlevelname = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->value('name');
                    $newlevelname = Db::name('member_level')->where('aid',aid)->where('id',$info['levelid'])->value('name');
                    $expiration_days = '永久';
                    if($info['levelendtime'] > 0){
                        $expiration_days= getTimeDiff(time(),$info['levelendtime']);
                    }
                     \app\common\Sms::send(aid,$tel,'tmpl_member_uplevel',['old_level' => $oldlevelname,'new_level' => $newlevelname,'expiration_days' => $expiration_days]);
                }
            }

            //若头像、昵称、姓名、手机号发生改动，则删除他的会员海报
            if($info['headimg'] != $member['headimg'] || $info['nickname'] != $member['nickname'] || $info['realname'] != $member['realname'] || $info['tel'] != $member['tel']){
                Db::name('member_poster')->where('mid',$info['id'])->where('aid',aid)->delete();
            }
		}else{
            if(getcustom('member_add')){
                $tel_member = Db::name('member')->where('aid',aid)->where('tel',$info['tel'])->find();
                if($info['tel'] && $tel_member ){
                    return json(['status'=>0,'msg'=>'当前手机号已存在']);
                }
            }
            if($info['paypwd']){
                $info['paypwd_rand'] = make_rand_code(2,4);
                $info['paypwd'] = md5($info['paypwd'].$info['paypwd_rand']);
            }else{
                unset($info['paypwd']);
            }

			$info['aid'] = aid;
			$info['createtime'] = time();
			$info['platform'] = 'admin';
            if(getcustom('member_business')){
                if(bid){
                    $info['bid'] = bid;
                }
            }
            $info['id'] = m::add(aid,$info);
			\app\common\System::plog('添加会员'.$info['id']);
            if(getcustom('member_vip_edit')){
                if($info['levelid'] != $defaultlevel['id']){
                    //增加升级记录
                    $order = [
                        'aid' => aid,
                        'mid' => $info['id'],
                        'from_mid' => 0,
                        'pid'=>$info['pid'],
                        'levelid' => $info['levelid'] ,
                        'title' => '后台升级',
                        'totalprice' => 0,
                        'createtime' => time(),
                        'levelup_time' => time(),
                        'beforelevelid' => $defaultlevel['id'],
                        'form0' => '类型^_^后台升级',
                        'platform' => platform,
                        'status' => 2
                    ];
                    Db::name('member_levelup_order')->insert($order);
                }
            }
            //升级
            if($info['pid'])
                \app\common\Member::uplv(aid,$info['pid']);
		}

        if(getcustom('plug_sanyang')) {
            $record = input('post.record/a');
            if($record['level_extend_cq'] == 1){
                $record['levelendtime'] = 0;
            }else{
                $record['levelendtime'] = strtotime($record['levelendtime']);
            }
            unset($record['level_extend_cq']);

            if($record['levelid']) {
                $record['cid'] = Db::name('member_level')->where('aid',aid)->where('id',$record['levelid'])->value('cid');
            }
            if($record['id']) {
                if(empty($record['levelid'])) {
                    Db::name('member_level_record')->where('aid',aid)->where('mid', $info['id'])->where('id', $record['id'])->delete();
                } else {
                    $count = Db::name('member_level_record')->where('aid',aid)->where('mid', $info['id'])->where('cid', $record['cid'])->where('id','<>',$record['id'])->count();
                    if($count) {
                        return json(['status'=>0,'msg'=>'不能添加两个相同分组的等级']);
                    }
                    Db::name('member_level_record')->where('aid',aid)->where('mid', $info['id'])->where('id', $record['id'])->update($record);
                }
            } else {
                if($record['levelid']) {
                    $count = Db::name('member_level_record')->where('aid',aid)->where('mid', $info['id'])->where('cid', $record['cid'])->count();
                    if($count) {
                        return json(['status'=>0,'msg'=>'不能添加两个相同分组的等级']);
                    }
                    $record['aid'] = aid;
                    $record['mid'] = $info['id'];
                    $record['bid'] = bid;
                    $record['createtime'] = time();
                    Db::name('member_level_record')->insertGetId($record);
                }
            }
        }
        if(getcustom('register_fields')){
            $formdata = input('post.formdata/a');
            $set = Db::name("register_form")->where('aid', aid)
                ->where('bid', bid)
                ->find();
            if($formdata){
                if($formdata['id']){
                    foreach ($formdata as $k=>$v){
                        if(is_array($v)){
                            $formdata[$k] = implode(',',$v);
                        }
                    }
                    $formdata['content'] = $set['content'];
                    Db::name('register_form_record')->where('aid',aid)->where('bid',bid)->where('id',$formdata['id'])->update($formdata);
                }else{
                    $logdata = [];
                    $logdata['aid'] = aid;
                    $logdata['bid'] = bid;
                    $logdata['formid'] = $set['id'];
                    $logdata['content'] = $set['content'];
                    foreach ($formdata as $k=>$v){
                        if(is_array($v)){
                            $logdata[$k] = implode(',',$v);
                        }else{
                            $logdata[$k] = $v;
                        }
                    }
                    $logdata['createtime'] = time();
                    $up = Db::name('register_form_record')->insertGetId($logdata);
                    Db::name("member")->where('id', $info['id'])->save([
                        "form_record_id"=>$up
                    ]);
                }

            }
        }
        if(getcustom('member_set')){
            if(input('set')){
                $setinfo  = input('post.set/a');

                $set = Db::name('member_set')->where('aid',aid)->find();
                if(!$set){
                    return json(['status'=>0,'msg'=>'资料自定义设置不存在']);
                } 
                $setcontent = json_decode($set['content'],true);
                if(!$setcontent){
                    return json(['status'=>0,'msg'=>'资料自定义设置不存在']);
                }

                $data =[];
                foreach($setcontent as $k=>$v){
                    $value = $setinfo['form'.$k];
                    if(is_array($value)){
                        $value = implode(',',$value);
                    }
                    $data['form'.$k] = strval($value);
                    if($v['val3']==1 && $data['form'.$k]===''){
                        return json(['status'=>0,'msg'=>$v['val1'].' 必填']);
                    }
                }

                //查询是否设置过
                $log = Db::name('member_set_log')->where('mid',$info['id'])->where('formid',$set['id'])->where('aid',aid)->field('id')->find();
                if($log){
                    Db::name('member_set_log')->where('id',$log['id'])->update($data);
                }else{
                    $data['aid']    = aid;
                    $data['mid']    = $info['id'];
                    $data['formid'] = $set['id'];
                    $data['createtime'] = time();
                    $orderid = Db::name('member_set_log')->insertGetId($data);
                }
            }
        }

        if(getcustom('member_sync_xiaoe')){
            //更新小鹅通会员信息
            \app\custom\Xiaoe::updateUser(aid,$info['id']);
        }
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	//会员删除
	public function del(){
		$ids = input('post.ids/a');
		$res = m::del(aid,$ids,bid);
        if($res['status']){
            \app\common\System::plog('删除会员'.implode(',',$ids));
            return json(['status'=>1,'msg'=>'删除成功']);
		}else{
			return json(['status'=>0,'msg'=>'删除失败:'.$res['msg']]);
		}
	}
    //编辑
	public function check(){
        $where = [];
        $where[] = ['id','=',input('param.id/d')];
        if(getcustom('member_business')){
            if(bid){
                $where[] = ['bid','=',bid];
            }
        }
        $where[] = ['aid','=',aid];
        $info = Db::name('member')->where($where)->find();
        if(getcustom('register_fields')){
            if($info['form_record_id']){
                $record = Db::name('register_form_record')->where('aid',aid)->where('bid',bid)->where('id',$info['form_record_id'])->find();
                if(!empty($record)){
                    $formcontent = $record['content']?json_decode($record['content'],true):[];
                    $record['content'] = $formcontent;
                }else{
                    $record = [];
                }
            }
            View::assign('register_record',$record);
        }
        if(getcustom('member_set')){

            $set        = '';
            $setcontent = '';
            $log        = '';

            $set = Db::name('member_set')->where('aid',aid)->find();
            if($set){
                $setcontent = json_decode($set['content'],true);
                $log = Db::name('member_set_log')->where('formid',$set['id'])->where('mid',$info['id'])->where('aid',aid)->find();
            }

            View::assign('set',$set);
            View::assign('setcontent',$setcontent);
            View::assign('log',$log);
        }
        View::assign('info',$info);
		return View::fetch();
	}
	//会员审核
	public function setst(){
		$id = input('post.id/d');
		$st = input('post.st/d');
		$checkreason = input('post.checkreason');

        $where = [];
        $where[] = ['id','=',$id];
        if(getcustom('member_business')){
            if(bid){
                $where[] = ['bid','=',bid];
            }
        }
        $where[] = ['aid','=',aid];
		$member = Db::name('member')->where($where)->find();
		if(!$member) return json(['status'=>0,'msg'=>'未找到该用户']);
		Db::name('member')->where('id',$id)->where('aid',aid)->update(['checkst'=>$st,'checkreason'=>$checkreason]);
		if($st == 1){
			$rs = \app\common\Sms::send(aid,$member['tel'],'tmpl_checksuccess',[]);
		}elseif($st == 2){
			$rs = \app\common\Sms::send(aid,$member['tel'],'tmpl_checkerror',['reason'=>$checkreason]);
		}
		
		//审核结果通知
		$tmplcontent = [];
		$tmplcontent['first'] = ($st == 1 ? '恭喜您的注册审核通过' : '抱歉您的注册未审核通过');
		$tmplcontent['remark'] = ($st == 1 ? '' : ($checkreason.'，')) .'请点击查看详情~';
		$tmplcontent['keyword1'] = '用户注册';
		$tmplcontent['keyword2'] = ($st == 1 ? '已通过' : '未通过');
		$tmplcontent['keyword3'] = date('Y年m月d日 H:i');
        $tempconNew = [];
        $tempconNew['thing9'] = '用户注册';
        $tempconNew['thing2'] = ($st == 1 ? '已通过' : '未通过');
        $tempconNew['time3'] = date('Y年m月d日 H:i');
		\app\common\Wechat::sendtmpl(aid,$id,'tmpl_shenhe',$tmplcontent,m_url('pages/my/usercenter'),$tempconNew);
		//订阅消息
		$tmplcontent = [];
		$tmplcontent['thing8'] = '用户注册';
		$tmplcontent['phrase2'] = ($st == 1 ? '已通过' : '未通过');
		$tmplcontent['thing4'] = $checkreason;
		
		$tmplcontentnew = [];
		$tmplcontentnew['thing2'] = '用户注册';
		$tmplcontentnew['phrase1'] = ($st == 1 ? '已通过' : '未通过');
		$tmplcontentnew['thing5'] = $checkreason;
		\app\common\Wechat::sendwxtmpl(aid,$id,'tmpl_shenhe',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);
        \app\common\System::plog(t('会员').'审核'. ($st == 1 ? '已通过' : '未通过').$id);
        return json(['status'=>1,'msg'=>'操作成功','res'=>$rs]);
	}
	//冻结 解冻
	public function setfreeze(){
		$id = input('post.id/d');
		$st = input('post.st/d');
		$member = Db::name('member')->where('id',$id)->where('aid',aid)->find();
		if(!$member) return json(['status'=>0,'msg'=>'未找到该用户']);
		Db::name('member')->where('id',$id)->where('aid',aid)->update(['isfreeze'=>$st]);
        \app\common\System::plog(t('会员'). ($st == 0 ? '解冻' : '冻结').$id);
        return json(['status'=>1,'msg'=>'操作成功']);
	}
	//会员卡详情
	public function getcarddetail(){
		$card_id = input('post.card_id');
		$card_code = input('post.card_code');
		$info = Db::name('membercard_record')->where('aid',aid)->where('card_id',$card_id)->where('card_code',$card_code)->find();
		return json(['status'=>1,'data'=>$info]);
	}
	//更新用户的unionid 仅支持公众号 不支持小程序
	public function updateunionid(){
		$platform = input('param.platform');
		if(!$platform) $platform = 'mp';
		$url = 'https://api.weixin.qq.com/cgi-bin/user/info/batchget?access_token='.\app\common\Wechat::access_token(aid,$platform);
		$memberlist = Db::name('member')->field('id,mpopenid,unionid,headimg,nickname')->where('aid',aid)->where("mpopenid!='' and mpopenid is not null")->select()->toArray();
		$user_list = [];
		$thismemberlist = [];
		foreach($memberlist as $k=>$member){
			$user_list[] = ['openid'=>$member['mpopenid'],'lang'=>'zh_CN'];
			$thismemberlist[$member['mpopenid']] = $member;
			if(count($user_list) >= 100 || $k+1 == count($memberlist)){
				$rs = curl_post($url,jsonEncode(['user_list'=>$user_list]));
				$rs = json_decode($rs,true);
				if($rs['errcode']!=0 && $rs['errcode']!=1){
					return json(['status'=>0,'msg'=>\app\common\Wechat::geterror($rs)]);
				}
				$user_info_list = $rs['user_info_list'];
				foreach($user_info_list as $k2=>$v2){
					$thismember = $thismemberlist[$v2['openid']];
					if($v2['unionid'] && $v2['unionid'] != $thismember['unionid']){
						Db::name('member')->where('aid',aid)->where('id',$thismember['id'])->update(['unionid'=>$v2['unionid']]);
						echo "ID:{$thismember['id']}，昵称:{$thismember['nickname']} unionid已更新:{$v2['unionid']}<br>";
					}
				}
				$user_list = [];
				$thismemberlist = [];
			}
		}
		die('success');
	}


	//注册赠送
    public function registerGive()
    {
        if(getcustom('member_goldmoney_silvermoney')){
            $SendSilvermoney = true;//赠送银值权限
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('SendSilvermoney',$this->auth_data)){
                $SendSilvermoney = false;
            }
            $SendGoldmoney = true;//赠送金值权限
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('SendGoldmoney',$this->auth_data)){
                $SendGoldmoney = false;
            }
        }

        if(request()->isPost()){
            $info = input('post.info/a');
            if(getcustom('member_goldmoney_silvermoney')){
                if(!$SendGoldmoney && $info['goldmoney']){
                    unset($info['goldmoney']);
                }
                if(!$SendSilvermoney && $info['silvermoney']){
                    unset($info['silvermoney']);
                }
            }

            //上级优惠券
            if(getcustom('yx_reg_give_parent_coupons')){
                $coupon_ids = input('post.coupon_ids/a');
                $coupon_nums = input('post.coupon_nums/a');
                $give_parent_coupons = [];
                foreach($coupon_ids as $k=>$v){
                    $give_parent_coupons[] = ['coupon_id'=>$v,'coupon_num'=>$coupon_nums[$k]];
                }
                $info['give_parent_coupons'] = json_encode($give_parent_coupons);
                //dump($info);
            }
            if($info['id']){
                Db::name('register_giveset')->where('aid',aid)->where('id',$info['id'])->update($info);
                \app\common\System::plog('编辑注册赠送'.$info['id']);
            }else{
                $info['aid'] = aid;
                $info['createtime'] = time();
                $id = Db::name('register_giveset')->insertGetId($info);
                \app\common\System::plog('编辑注册赠送'.$id);
            }
            return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('registerGive')]);
        }

        $info = Db::name('register_giveset')->where('aid',aid)->find();
        if($info) {
            $coupon_ids = explode(',', $info['coupon_ids']);
            $couponList = Db::name('coupon')->where('aid',aid)->where('bid', 0)->whereIn('id', $coupon_ids)->select()->toArray();
            $info['score'] = dd_money_format($info['score'],$this->score_weishu);
            $info['wanshan_score'] = dd_money_format($info['wanshan_score'],$this->score_weishu);
            if (getcustom('member_register_give_parent_score')){
                $info['introscore'] = dd_money_format($info['introscore'],$this->score_weishu);
            }
        }
        View::assign('couponList',$couponList);
        View::assign('info',$info);
        if(getcustom('member_goldmoney_silvermoney')){
            View::assign('SendGoldmoney',$SendGoldmoney);
            View::assign('SendSilvermoney',$SendSilvermoney);
        }

        if(getcustom('yx_reg_give_parent_coupons')){
            $give_parent_coupons = json_decode($info['give_parent_coupons'],true);
            foreach($give_parent_coupons as $k=>$g){
                $coupon = Db::name('coupon')->field('id,name,stock')->where('aid',aid)->where('id', $g['coupon_id'])->find();
                $give_parent_coupons[$k]['name'] = $coupon['name'];
                $give_parent_coupons[$k]['stock'] = $coupon['stock'];
                $give_parent_coupons[$k]['coupon_num'] = $g['coupon_num'];
            }
            View::assign('give_parent_coupons',$give_parent_coupons);     
        }
        return View::fetch();
    }

	//会员path
	public function updatepath(){
		$memberlist = Db::name('member')->where('aid',aid)->order('id')->select()->toArray();
		foreach($memberlist as $member){
			$pathArr = $this->getpath($member,$path=[]);
			if($pathArr){
				$pathArr = array_reverse($pathArr);
				$pathstr = implode(',',$pathArr);
				Db::name('member')->where('aid',aid)->where('id',$member['id'])->update(['path'=>$pathstr]);
				//var_dump($member['id'].'----'.$pathstr);
				if($member['path'] != $pathstr){
					var_dump($member['path'].'----'.$pathstr);
				}
			}else{
				Db::name('member')->where('aid',aid)->where('id',$member['id'])->update(['path'=>'']);
			}
		}
		die('success');
	}
	public function getpath($member,$path,$deep=1){
		if($member['pid'] && $deep < 10){
			if(in_array($member['pid'],$path)) return $path;
			$path[] = $member['pid'];
			$parent = Db::name('member')->where('aid',aid)->where('id',$member['pid'])->find();
			$deep = $deep + 1;
			return $this->getpath($parent,$path,$deep);
		}
		return $path;
	}

	//增加开团次数
	public function addktnum(){
		$mid = input('post.ktmid/d');
		$ktnum = input('post.ktnum/d');
		if($ktnum == 0){
			return json(['status'=>0,'msg'=>'请输入开团次数']);
		}
		if(session('IS_ADMIN')==0){
			$user = Db::name('admin_user')->where('aid',aid)->where('id',$this->uid)->find();
			$remark = '商家充值，操作员：'.$user['un'];
		}else{
			$remark = '商家充值';
		}
		$member = Db::name('member')->where('aid',aid)->where('id',$mid)->find();
        if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
		$after = $member['ktnum'] + $ktnum;
        Db::name('member')->where('aid',aid)->where('id',$mid)->update(['ktnum'=>$after]);
		\app\common\System::plog('给会员'.$mid.'增加开团次数'.$ktnum);
		return json(['status'=>1,'msg'=>'操作成功']);
	}

 	//充值元宝
    public function addyuanbao(){
        if(getcustom('pay_yuanbao')){
            $mid = input('post.id/d');
            $yuanbao = input('post.yuanbao/f');
            $remark = input('post.remark');
            $actionname = '增加';
            if($yuanbao == 0){
                return json(['status'=>0,'msg'=>'请输入'.t('元宝').'数']);
            }
            if($yuanbao < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');
            $rs = \app\common\Member::addyuanbao(aid,$mid,$yuanbao,$remark);
            \app\common\System::plog('给会员'.$mid.$actionname.t('元宝').$yuanbao);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);
        }else{
            return json(['status'=>0,'msg'=>'操作失败']);
        }
    }
	
	//锁定
	public function dolock(){
		if(session('IS_ADMIN') == 0) return json(['status'=>1,'msg'=>'无权限操作']);
		$id = input('post.id/d');
		$st = input('post.st/d');
		Db::name('member')->where('aid',aid)->where('id',$id)->update(['islock'=>$st]);
        \app\common\System::plog(t('会员').'锁定'.$id);
        return json(['status'=>1,'msg'=>'操作成功']);
	}

    public function choosemember(){
        if(request()->isPost()){
            $data = Db::name('member')->where('aid',aid)->where('bid',bid)->where('id',input('post.id/d'))->find();
            if(getcustom('product_glass') && input('param.glass_record')){
                //视力档案
                $glass_record = Db::name('glass_record')->where('mid',$data['id'])->find();
                $data['glass_record'] = $glass_record;
            }
            if(getcustom('order_add_optimize')){
                $user_level = Db::name('member_level')->where('aid',aid)->where('id',$data['levelid'])->find();
                $data['user_level'] = $user_level;
            }
            return json(['status'=>1,'msg'=>'查询成功','data'=>$data]);
        }
        View::assign('from',input('param.from'));
        return View::fetch();
    }

    //加其他余额
    public function addOtherMoney(){
        if(getcustom('other_money')){
            //是否有多账户权限
            $othermoney_status = Db::name('admin')->where('id',aid)->value('othermoney_status');
            if($othermoney_status != 1){
                return json(['status'=>0,'msg'=>'无权限操作']);
            }

            $mid    = input('post.id/d');
            $type   = input('post.type');
            if($type == 'money2'){
                if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addmoney2',$this->auth_data)){
                    return json(['status'=>0,'msg'=>'无权限操作']);
                }
                $type_name = t('余额2');
            }else if($type == 'money3'){
                if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addmoney3',$this->auth_data)){
                    return json(['status'=>0,'msg'=>'无权限操作']);
                }
                $type_name = t('余额3');
            }else if($type == 'money4'){
                if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addmoney4',$this->auth_data)){
                    return json(['status'=>0,'msg'=>'无权限操作']);
                }
                $type_name = t('余额4');
            }else if($type == 'money5'){
                if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addmoney5',$this->auth_data)){
                    return json(['status'=>0,'msg'=>'无权限操作']);
                }
                $type_name = t('余额5');
            }else if($type == 'frozen_money'){
                if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addfrozen_money',$this->auth_data)){
                    return json(['status'=>0,'msg'=>'无权限操作']);
                }
                $type_name = t('冻结金额');
            }else{
                return json(['status'=>0,'msg'=>'操作类型错误']);
            }
            $money  = input('post.money/f');
            $remark = input('post.remark')?input('post.remark'):'';

            $actionname = '增加';
            if($money == 0 || $money == ''){
                return json(['status'=>0,'msg'=>'请输入金额']);
            }
            if($money < 0) $actionname = '扣除';
            // if(session('IS_ADMIN')==0){
            //     $user = Db::name('admin_user')->where('aid',aid)->where('id',$this->uid)->find();
            //     $remark = $remark?$remark:'商家'.$actionname.'，操作员：'.$user['un'];
            // }else{
            //     $remark = $remark?$remark:'商家'.$actionname;
            // }
            $rs = \app\common\Member::addOtherMoney(aid,$mid,$type,$money,$remark);
            \app\common\System::plog('给会员'.$mid.$actionname.$type_name.'，金额'.$money);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>$actionname.'成功']);
        }
    }
    public function yejitongji(){
	    if(getcustom('coupon_xianxia_buy')){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                $mid = input('param.mid');
                $couponid = input('param.couponid');
                if(input('param.field') && input('param.order')){
                    $order = input('param.field').' '.input('param.order');
                }else{
                    $order = 'MAX(id) desc';
                }
                $where = [];
                $where[] = ['aid','=',aid];
                $where[] = ['mid','=',$mid];
                if(input('param.bid') == 'all'){
                }else{
                    $where[] = ['bid','=',bid];
                }
                if($couponid){
                    $where[] = ['couponid','=',$couponid];
                }
                if(input('param.id/d')) $where[] = ['coupon_record.couponid','=',input('param.id/d')];
                if(getcustom('yuyueworker_searchmember')){
                    if(input('param.mid/d')){
                        $where[] = ['coupon_record.mid','=',input('param.mid/d')];
                        $where[] = ['coupon_record.type','=',3];
                    }
                }
                if(input('param.recordmid')) $where[] = ['coupon_record.mid','=',input('param.recordmid/d')];

                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.input('param.nickname').'%'];
                $count = 0 + Db::name('coupon_record')
                        ->where($where)->group('couponid')->count();
                $data = Db::name('coupon_record')
                    ->where($where)->page($page,$limit) 
                    ->field('MAX(id) as id,MAX(couponname) as couponname')
                    ->group('couponid')->orderRaw($order)->select()->toArray();
               
                foreach($data as $k=>$v){
                    
                    $mycount = Db::name('coupon_record')->where('aid',aid)->where('mid',$mid)->where('bid',bid)->where('is_xianxia_buy','=',1)->where('status',0)->where('couponid',$v['couponid'])->count();
                    $mytoalcount = Db::name('coupon_record')->where('aid',aid)->where('mid',$mid)->where('bid',bid)->where('is_xianxia_buy','=',1)->where('couponid',$v['couponid'])->count();
                    $data[$k]['mycount'] = $mycount;
                    //已发放下去的 （销售数）
                    $sendcount =0+ Db::name('coupon_send')->alias('cs')
                            ->join('coupon_record cr','cs.`rid` = cr.id')
                            ->where('cs.aid',aid)
                            ->where('cs.from_mid',$mid)
                            ->where('cr.couponid',$v['couponid'])
                            ->count();
                    $myusecount  =0+ Db::name('coupon_record')
                        ->where('aid',aid)->where('mid',$v['mid'])->where('couponid',$v['couponid'])->where('is_xianxia_buy',1)->where('status',1)->where('from_mid','null')->count();
                    $data[$k]['sendcount'] = $sendcount + $myusecount;
                    $data[$k]['totalcount'] = $sendcount + $mytoalcount;
                }
                 $member = Db::name('member')->alias('m')
                     ->join('member_level ml','ml.id = m.levelid')
                     ->where('m.aid',aid)
                     ->where('m.id',$mid)
                     ->field('m.*,ml.yeji_reward_data')
                     ->find();
                $yeji_reward_data  = json_decode($member['yeji_reward_data'],true);
                 $totaldata = \app\common\Member::xianxiaYeji(aid,$member,$yeji_reward_data);
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'totaldata' => $totaldata]);
            }
            return View::fetch();
        }
    }
    public function getTeamYeji(){
        $mid = input('param.id/d');
        $userinfo = Db::name('member')->field('id,nickname,headimg,levelid')->where('aid',aid)->where('id',$mid)->find();
        //总业绩
        $yejiwhere = [];
        $yejiwhere[] = ['status','in','1,2,3'];
        $downmids = \app\common\Member::getteammids(aid,$mid);
        if(empty($downmids)){
            return json(['status'=>0,'msg'=>'暂无团队业绩信息']);
        }
        //下级人数
        $userinfo['team_down_total'] = count($downmids);
        $userinfo['teamyeji'] = Db::name('shop_order_goods')->where('aid',aid)->where('mid','in',$downmids)->where($yejiwhere)->sum('real_totalprice');
        return json(['status'=>1,'member'=>$userinfo]);
    }
    //回归到以前的推荐人下面
    public function huigui()
    {
        $mid = input('param.id/d');
        $member = Db::name('member')->where('aid',aid)->where('id',$mid)->find();
        if($member['pid_origin']){
            //230909 pid_origin=0改为pid_origin=null
            \app\model\Member::edit(aid,['id'=>$mid,'pid'=>$member['pid_origin'],'pid_origin'=>null,'path_origin'=>'','change_pid_time'=>time()]);
            Db::name('member_pid_changelog')->where('aid',aid)->where('mid',$mid)->where('pid_origin',$member['pid_origin'])->update(['isback'=>1,'updatetime'=>time()]);
            \app\common\System::plog('操作会员'.$mid.'回归');
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    public function addServiceFee(){
        if(getcustom('product_service_fee')) {
            $mid = input('post.id/d');
            $fee = input('post.service_fee/f');
            $remark = input('post.remark');
            $actionname = '增加';
            if($fee == 0){
                return json(['status'=>0,'msg'=>"请输入".t('服务费')."金额"]);
            }
            if($fee < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');
            $rs = \app\common\Member::addServiceFee(aid,$mid,$fee,$remark);
            \app\common\System::plog('给会员'.$mid.$actionname.t('服务费').$fee);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    //加佣金上限
    public function addcommissionMax(){
	    if(getcustom('member_commission_max')){
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addcommissionmax',$this->auth_data)){
                return json(['status'=>0,'msg'=>'无权限']);
            }

            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id','=',$mid];
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }

            $commission = input('post.commission/f');
            $remark = input('post.remark');
            $in_type = input('in_type');
            $actionname = '增加';
            if($commission == 0){
                return json(['status'=>0,'msg'=>'请输入'.t('佣金上限').'数量']);
            }
            if($commission < 0) $actionname = '扣除';

            if($commission<0){
                $member = Db::name('member')->where('id',$mid)->find();
                if($in_type == 1){
                    //不可大于当前佣金
                    if(abs($commission) > $member['commission_max_plate']){
                        return json(['status'=>0,'msg'=>'数量错误，不可大于当前佣金']);
                    }
                }else{
                    if(abs($commission) > $member['commission_max_self']){
                        return json(['status'=>0,'msg'=>'数量错误，不可大于当前佣金']);
                    }
                }
            }

            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');
            $rs = \app\common\Member::addcommissionmax(aid,$mid,$commission,$remark,0, '0',$in_type);
            \app\common\System::plog('给会员'.$mid.$actionname.t('佣金上限').$commission);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }


    public function addgoldmoney(){
        if(getcustom('member_goldmoney_silvermoney')){
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addGoldmoney',$this->auth_data)){
                return json(['status'=>0,'msg'=>'无权限']);
            }

            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id','=',$mid];
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                 return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }

            $goldmoney  = input('post.goldmoney');
            $remark     = input('post.remark');
            $actionname = '增加';
            if($goldmoney == 0){
                return json(['status'=>0,'msg'=>'请输入'.t('金值').'数']);
            }
            if($goldmoney < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');
            $rs = \app\common\Member::addgoldmoney(aid,$mid,$goldmoney,$remark);
            \app\common\System::plog('给会员'.$mid.$actionname.'金值'.$goldmoney);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    public function addsilvermoney(){
        if(getcustom('member_goldmoney_silvermoney')){
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addGoldmoney',$this->auth_data)){
                return json(['status'=>0,'msg'=>'无权限']);
            }

            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id','=',$mid];
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                 return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }

            $silvermoney  = input('post.silvermoney');
            $remark     = input('post.remark');
            $actionname = '增加';
            if($silvermoney == 0){
                return json(['status'=>0,'msg'=>'请输入'.t('金值').'数']);
            }
            if($silvermoney < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');
            $rs = \app\common\Member::addsilvermoney(aid,$mid,$silvermoney,$remark);
            \app\common\System::plog('给会员'.$mid.$actionname.'银值'.$silvermoney);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    public function addshopscore(){
        if(getcustom('member_shopscore')){
            $membershopscoreauth = false;
            //查询权限组
            $user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            //如果开启了产品积分权限
            if($user['auth_type'] == 1){
                $membershopscoreauth = true;
            }else{
                $admin_auth = json_decode($user['auth_data'],true);
                if(in_array('MemberShopscoreAuth,MemberShopscoreAuth',$admin_auth)){
                    $membershopscoreauth = true;
                }
            }
            if(!$membershopscoreauth) return json(['status'=>0,'msg'=>'无权限']);

            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addshopscore',$this->auth_data)){
                return json(['status'=>0,'msg'=>'无权限']);
            }

            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id','=',$mid];
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                 return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }
            $shopscore  = input('post.shopscore');
            $remark = input('post.remark');
            $actionname = '增加';
            if($shopscore == 0){
                return json(['status'=>0,'msg'=>'请输入'.t('产品积分').'数']);
            }
            if($shopscore < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');
            $params=['orderid'=>0,'ordernum'=>'','paytype'=>'admin'];
            $rs = \app\common\Member::addshopscore(aid,$mid,$shopscore,$remark,$params);
            \app\common\System::plog('给会员'.$mid.$actionname.'产品积分'.$shopscore);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    public function addupgradescore(){
        if(getcustom('member_upgradescore')){
            $memberupgradescoreauth = false;
            //查询权限组
            $user = Db::name('admin_user')->where('aid',aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            //如果开启了升级积分权限
            if($user['auth_type'] == 1){
                $memberupgradescoreauth = true;
            }else{
                $admin_auth = json_decode($user['auth_data'],true);
                if(in_array('MemberUpgradescoreAuth,MemberUpgradescoreAuth',$admin_auth)){
                    $memberupgradescoreauth = true;
                }
            }
            if(!$memberupgradescoreauth) return json(['status'=>0,'msg'=>'无权限']);

            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addupgradescore',$this->auth_data)){
                return json(['status'=>0,'msg'=>'无权限']);
            }

            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id','=',$mid];
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                 return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }
            $upgradescore  = input('post.upgradescore');
            $remark = input('post.remark');
            $actionname = '增加';
            if($upgradescore == 0){
                return json(['status'=>0,'msg'=>'请输入'.t('产品积分').'数']);
            }
            if($upgradescore < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');
            $params=['orderid'=>0,'ordernum'=>'','paytype'=>'admin'];
            $rs = \app\common\Member::addupgradescore(aid,$mid,$upgradescore,$remark,$params);
            \app\common\System::plog('给会员'.$mid.$actionname.'升级积分'.$upgradescore);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    public function addCommissionWithdrawLimit(){
        if(getcustom('commission_withdraw_limit')){
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addCommissionWithdrawLimit',$this->auth_data)){
                return json(['status'=>0,'msg'=>'无权限']);
            }

            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id','=',$mid];
            $where[] = ['aid','=',aid];
            $user_info = Db::name('member')->where($where)->field('id,commission_withdraw_limit')->find();
            if(!$user_info){
                return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }
            $addCommissionWithdrawLimit  = input('post.addCommissionWithdrawLimit');
            $actionname = '增加';
            if($addCommissionWithdrawLimit == 0){
                return json(['status'=>0,'msg'=>'请输入'.t('佣金提现额度').'数']);
            }
            if($addCommissionWithdrawLimit < 0) $actionname = '扣除';
            $afte = $user_info['commission_withdraw_limit'] + $addCommissionWithdrawLimit;
            $afte = ($afte <= 0) ? 0 : $afte;
            Db::name('member')->where($where)->update(['commission_withdraw_limit' => $afte]);
            \app\common\System::plog('给会员'.$mid.$actionname.t('佣金提现额度').$addCommissionWithdrawLimit);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    /**
     * 增加个人业绩 （按照商品双数来算，一个商品是一双），只自己升级的时候用
     * https://doc.weixin.qq.com/doc/w3_AT4AYwbFACw1wUhSphOT7uiVDwQeP?scode=AHMAHgcfAA0Ppza0NSAeYAOQYKALU
     * @author: liud
     * @time: 2025/1/2 上午11:52
     */
    public function addselfyeji(){
        if(getcustom('yeji_self_manually_product')){
            $mid = input('post.id/d');
            $yeji_self_manually_product = input('post.selfyeji');
            $actionname = '增加';
            if($yeji_self_manually_product == 0){
                return json(['status'=>0,'msg'=>'请输入个人业绩数量']);
            }
            if($yeji_self_manually_product < 0) $actionname = '扣除';
            $member = Db::name('member')->where('aid', aid)->where('id', $mid)->lock(true)->find();
            if (!$member) return ['status' => 0, 'msg' => t('会员') . '不存在'];
            $after = $member['yeji_self_manually_product'] + $yeji_self_manually_product;
            Db::name('member')->where('aid', aid)->where('id', $mid)->update(['yeji_self_manually_product' => $after]);
            //会员升级
            \app\common\Member::uplv(aid,$mid);
            \app\common\System::plog('给会员'.$mid.$actionname.'个人业绩'.$yeji_self_manually_product);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    //清除会员汇付进件资料
    public function clearHuifu(){
        Db::name('member')->where('aid',aid)->whereNotNull('huifu_id')->update(['huifu_token_no'=>null,'huifu_id'=>null]);
        \app\common\System::plog('清除会员汇付进件资料');
        return json(['status'=>1,'msg'=>'操作成功']);
    }

    //充值冻结资金
    public function addfreezemoney(){
        if(getcustom('freeze_money')){
            $mid = input('post.id/d');
            $where = [];
            $where[] = ['id','=',$mid];
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }

            $freezemoney = input('post.freezemoney');
            $remark = input('post.remark');
            $actionname = '增加';
            if($freezemoney == 0){
                return json(['status'=>0,'msg'=>'请输入'.t('冻结资金').'数']);
            }
            if($freezemoney < 0) $actionname = '扣除';
            $remark = $remark ? (t('后台修改')?t('后台修改').'：'.$remark:$remark) : t('后台修改');

            $rs = \app\common\Member::addfreezemoney(aid,$mid,$freezemoney,$remark);
            \app\common\System::plog('给会员'.$mid.$actionname.t('冻结资金').$freezemoney);
            if($rs['status']==0) return json($rs);
            return json(['status'=>1,'msg'=>'操作成功']);
        }

    }

    public function addxianjin(){
        if(getcustom('commission_xianjin_percent')){
            if($this->auth_data != 'all' && !in_array('Member/*',$this->auth_data) && !in_array('Member/addxianjin',$this->auth_data)){
                return json(['status'=>0,'msg'=>'无权限']);
            }

            $mid = input('post.xinjinrechargemid/d');
            $where = [];
            $where[] = ['id','=',$mid];
            $where[] = ['aid','=',aid];
            $count = Db::name('member')->where($where)->count('id');
            if(!$count){
                 return json(['status'=>0,'msg'=>t('会员').'不存在']);
            }

            $money = input('post.rechargemoney/f');
            $type = input('post.rechargetype');
            $actionname = '充值现金';
            if($money == 0 || $money == ''){
                return json(['status'=>0,'msg'=>'请输入金额']);
            }
            if($money < 0) $actionname = '扣费现金';
            if(session('IS_ADMIN')==0){
                $user = Db::name('admin_user')->where('aid',aid)->where('id',$this->uid)->find();
                $remark = '商家'.$actionname.'，操作员：'.$user['un'];
            }else{
                $remark = '商家'.$actionname;
            }
            $remark1 =  input('post.remark');
            if($remark1) $remark = $remark1;
            $rs = \app\custom\MemberCustom::addXianjin(aid,$mid,$money,$remark,$type);
            if($rs && $rs['status']==0) return json($rs);

            \app\common\System::plog('给会员'.$mid.$actionname.'，金额'.$money);
            return json(['status'=>1,'msg'=>$actionname.'成功']);
        }
    }

    public function setblocked(){
        if(getcustom('member_blocked')){
            $id = input('post.id/d');
            $st = input('post.st/d');
            $member = Db::name('member')->where('id',$id)->where('aid',aid)->find();
            if(!$member) return json(['status'=>0,'msg'=>'未找到该用户']);
            Db::name('member')->where('id',$id)->where('aid',aid)->update(['is_blocked'=>$st]);
            \app\common\System::plog(t('会员'). ($st == 0 ? '取消拉黑' : '拉黑').$id);
            return json(['status'=>1,'msg'=>'操作成功']);
        }
    }

    //加红包
    public function addHongBao(){
        if(getcustom('score_account2')){
            if ($this->auth_data != 'all' && !in_array('addHongBao', $this->auth_data)) {
                return json(['status' => 0, 'msg' => '无权限']);
            }

            $mid = input('post.id/d');
            $hongbao = input('post.hongbao');
            $remark = input('post.remark');

            $where = [];
            $where[] = ['id', '=', $mid];
            $where[] = ['aid', '=', aid];
            $count = Db::name('member')->where($where)->count('id');
            if (!$count) {
                return json(['status' => 0, 'msg' => t('会员') . '不存在']);
            }
            if ($hongbao == 0) {
                return json(['status' => 0, 'msg' => '请输入' . t('红包') . '数']);
            }

            $action = $hongbao > 0 ? '增加' : '扣除';
            $remark = $remark ? (t('后台修改') . '：' . $remark) : t('后台修改');

            $rs = \app\common\Member::addhongbao(aid, $mid, $hongbao, $remark, bid);
            \app\common\System::plog('给会员' . $mid . $action . t('红包') . $hongbao);
            if ($rs['status'] == 0) return json($rs);
            return json(['status' => 1, 'msg' => '操作成功']);
        }
    }

    //加贴单费
    public function addtiedan(){
        if(getcustom('gufeng_waimao_custom')){
            $mid = input('post.id/d');
            $tiedan = input('post.tiedan');
            $remark = input('post.remark');

            $where = [];
            $where[] = ['id', '=', $mid];
            $where[] = ['aid', '=', aid];
            $count = Db::name('member')->where($where)->count('id');
            if (!$count) {
                return json(['status' => 0, 'msg' => t('会员') . '不存在']);
            }
            if ($tiedan == 0) {
                return json(['status' => 0, 'msg' => '请输入' . t('贴单费') . '数']);
            }

            $action = $tiedan > 0 ? '增加' : '扣除';
            $remark = $remark ? (t('后台修改') . '：' . $remark) : t('后台修改');
            $pay_type = $tiedan>0?'recharge_admin':'recharge_dec';
            $rs = \app\custom\MemberCustom::add_tiedan(aid,$mid,$tiedan,0,0,0,$remark,$pay_type);
            \app\common\System::plog('给会员' . $mid . $action . t('贴单费') . $tiedan);
            if ($rs['status'] == 0) return json($rs);
            return json(['status' => 1, 'msg' => '操作成功']);
        }
    }

    //查询临时余额、积分、佣金
    public function memberTempData($member){
        if(getcustom('yx_cashback_expiration')){
            if(empty($member)) {
                return['temp_money' => 0,'temp_score' => 0,'temp_commission' => 0];
            }
            $temp_money = Db::name('member_moneylog')
                ->where('aid', aid)
                ->where('mid', $member['id'])
                ->where('expire_time', '>', 0)
                ->where('status', 0)
                ->whereColumn('money', '>', 'used')
                ->sum(Db::raw('money - used'));
            if($temp_money < 0) $temp_money = 0;

            $temp_score = Db::name('member_scorelog')
                ->where('aid', aid)
                ->where('mid', $member['id'])
                ->where('expire_time', '>', 0)
                ->where('status', 0)
                ->whereColumn('score', '>', 'used')
                ->sum(Db::raw('score - used'));
            if($temp_score < 0) $temp_score = 0;

            $temp_commission = Db::name('member_commissionlog')
                ->where('aid', aid)
                ->where('mid', $member['id'])
                ->where('expire_time', '>', 0)
                ->where('status', 0)
                ->whereColumn('commission', '>', 'used')
                ->sum(Db::raw('commission - used'));
            if($temp_commission < 0) $temp_commission = 0;

            return  ['temp_money' => $temp_money,'temp_score' => $temp_score,'temp_commission' => $temp_commission];
        }
    }

    //预约机器统计
    public function machinetotal(){
        if(getcustom('yuyue_machine_install')){
            if(request()->isAjax()){
                $page = input('param.page');
                $limit = input('param.limit');
                $order = 'machine.id desc';
                if(input('param.field') && input('param.order')){
                    $order = 'machine.'.input('param.field').' '.input('param.order');
                }
                $where = [];
                $where[] = ['machine.aid','=',aid];
                if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
                if(input('param.mid')) $where[] = ['machine.mid','=',trim(input('param.mid'))];
                if(input('param.number')) $where[] = ['machine.number','like','%'.trim(input('param.number')).'%'];
                if(input('?param.status') && input('param.status')!=='') $where[] = ['machine.status','=',input('param.status')];
                $count = 0 + Db::name('yuyue_machine')->alias('machine')->field('member.nickname,member.headimg,machine.*')->join('member member','member.id = machine.mid')->where($where)->count();
                $data = Db::name('yuyue_machine')->alias('machine')->field('member.nickname,member.headimg,machine.*')->join('member member','member.id=machine.mid')->where($where)->page($page,$limit)->order($order)->select()->toArray();
                return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
            }
            return View::fetch();
        }
    }

    //预约机器统计删除
    public function machinetotaldel(){
        if(request()->isAjax()) {
            $ids = input('post.ids/a');
            Db::name('yuyue_machine')->where('aid', aid)->where('id', 'in', $ids)->delete();
            \app\common\System::plog('删除预约机器统计记录' . implode(',', $ids));
            return json(['status' => 1, 'msg' => '删除成功']);
        }
    }

    public function clearpaypwd(){
        $id = input('?param.id')?input('param.id/d'):0;
        if(!$id) return json(['status'=>0,'msg'=>'操作失败']);
        Db::name('member')->where('id',$id)->where('aid',aid)->update(['paypwd'=>'']);
        \app\common\System::plog('清除会员支付密码'.$id);
        return json(['status'=>1,'msg'=>'清除成功']);
    }
}
