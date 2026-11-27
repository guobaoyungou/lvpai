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

namespace app\custom;

use think\facade\Db;
use think\facade\Log;

/**
 * 前端我的佣金页面数据查询处理
 */
class AgentData
{

    private $show_now = 1;//0手动加载 1主动加载
    private $aid = 1;
    private $sysset = [];
    private $money_weishu = 2;
    private $commission_weishu = 2;
    private $score_weishu = 0;
    public function __construct($aid=1,$show_now,$sysset=[]){
        $this->aid = intval($aid);
        $this->show_now = (int)$show_now;
        if(!$sysset){
            $sysset = getAdminSet($aid);
        }
        $this->sysset = $sysset;
    }

    //获取佣金页面数据
    public function getCommissionPageData($aid,$mid,$field_name){
        if(!$this->show_now){
            return 0;
        }
        //累计提现
        if($field_name=='count3'){
            $count3 = 0 + Db::name('member_commission_withdrawlog')->where('aid',$aid)->where('mid',$mid)->where('status',3)->sum('txmoney');
            $count3 = number_format($count3,$this->commission_weishu,'.','');
            return $count3;
        }
    }
    //获取累计待结算佣金
    public function getCommissionYj($aid,$mid){
        if(!$this->show_now){
            return 0;
        }
        $commissionyj_collage1 = Db::name('collage_order')->where('aid',$aid)->where('parent1',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent1commission');
        $commissionyj_collage2 = Db::name('collage_order')->where('aid',$aid)->where('parent2',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent2commission');
        $commissionyj_score1 = Db::name('scoreshop_order_goods')->where('aid',$aid)->where('parent1',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent1commission');
        $commissionyj_score2 = Db::name('scoreshop_order_goods')->where('aid',$aid)->where('parent2',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent2commission');
        //ddwx_seckill_order 不存在iscommission字段
        $commissionyj_yuyue1 = Db::name('yuyue_order')->where('aid',$aid)->where('parent1',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent1commission');
        $commissionyj_yuyue2 = Db::name('yuyue_order')->where('aid',$aid)->where('parent2',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent2commission');
        $commissionyj_ke1 = Db::name('kecheng_order')->where('aid',$aid)->where('parent1',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent1commission');
        $commissionyj_ke2 = Db::name('kecheng_order')->where('aid',$aid)->where('parent2',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent2commission');
        $commissionyj_tuan1 = Db::name('tuangou_order')->where('aid',$aid)->where('parent1',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent1commission');
        $commissionyj_tuan2 = Db::name('tuangou_order')->where('aid',$aid)->where('parent2',$mid)->whereIn('status',[1,2,3])->where('iscommission',0)->sum('parent2commission');
        //todo 未插入record的其他佣金
//        $recordyj = Db::name('member_commission_record')->where('aid',aid)->where('mid',mid)->where('type','<>','shop')->where('status',0)->sum('commission');
        $recordyjshop = Db::name('member_commission_record')->alias('r')->leftJoin('shop_order o','r.orderid=o.id')->where('r.aid',$aid)->where('r.mid',$mid)->where('r.type','shop')->where('r.status',0)->where('o.status','in',[1,2,3])->sum('r.commission');
        $commissionyj = 0 /*+ $commissionyj1[0]['c'] + $commissionyj2[0]['c'] + $commissionyj3[0]['c']*/
            + $commissionyj_collage1 + $commissionyj_collage2
            + $commissionyj_score1 + $commissionyj_score2
            + $commissionyj_yuyue1 + $commissionyj_yuyue2
            + $commissionyj_ke1 + $commissionyj_ke2
            + $commissionyj_tuan1 + $commissionyj_tuan2
//            + $recordyj
            + $recordyjshop;
        if(getcustom('wx_channels')){
            $channels_status = [20,21,30,100];
            $commissionyj_channels1 = Db::name('channels_order_goods')
                ->alias('og')
                ->join('channels_order o','og.order_id=o.order_id')
                ->where('o.aid',$aid)->where('og.parent1',$mid)->whereIn('o.status',$channels_status)->where('og.iscommission',0)->sum('og.parent1commission');
            $commissionyj_channels2 = Db::name('channels_order_goods')
                ->alias('og')
                ->join('channels_order o','og.order_id=o.order_id')
                ->where('o.aid',$aid)->where('og.parent2',$mid)->whereIn('o.status',$channels_status)->where('og.iscommission',0)->sum('og.parent2commission');
            $commissionyj = $commissionyj+$commissionyj_channels1+$commissionyj_channels2;
        }
        return dd_money_format($commissionyj,$this->commission_weishu);
    }

    //佣金统计
    public function getCommissionCount($aid,$mid,$day_type='today'){
        if(getcustom('member_commission_count',$aid)){
            if(!$this->show_now){
                return 0;
            }
            //今日佣金
            if($day_type=='today'){
                $total_commission = Db::name('member_commissionlog')->where('aid',$aid)->where('mid',$mid)->where('commission','>',0)
                    ->where('createtime','>',strtotime(date('Y-m-d')))->sum('commission');
            }
            //昨日佣金
            if($day_type=='yesterday') {
                $count_etime = strtotime(date('Y-m-d'));
                $count_stime = $count_etime - 86400;
                $total_commission = Db::name('member_commissionlog')->where('aid', $aid)->where('mid', $mid)->where('commission', '>', 0)
                    ->where('createtime', 'between', [$count_stime, $count_etime])->sum('commission');
            }
            //本月佣金
            if($day_type=='month') {
                $total_commission = Db::name('member_commissionlog')->where('aid', $aid)->where('mid', $mid)->where('commission', '>', 0)
                    ->where('createtime', '>', strtotime(date('Y-m-01')))->sum('commission');
            }
            //上月佣金
            if($day_type=='last_month') {
                $count_etime = strtotime(date('Y-m-01'));
                $count_stime = mktime(0, 0, 0, date('m') - 1, 1, date('Y'));
                $total_commission = Db::name('member_commissionlog')->where('aid', $aid)->where('mid', $mid)->where('commission', '>', 0)
                    ->where('createtime', 'between', [$count_stime, $count_etime])->sum('commission');
            }
            return dd_money_format($total_commission,$this->commission_weishu);
        }
    }

    //按类型统计佣金
    public function getCommissionCountBytype($aid,$mid,$commission_type=''){
        if(!$this->show_now){
            return 0;
        }
        if($commission_type=='zt_commission'){
            $commission = Db::name('member_commissionlog')->where('mid',$mid)->where('remark','like','直推奖%')->sum('commission');
        }
        if($commission_type=='yeji_commission'){
            $commission = Db::name('member_commissionlog')->where('mid',$mid)->where('remark','业绩奖')->sum('commission');
        }
        return dd_money_format($commission,$this->commission_weishu);
    }

    //获取会员当月累计消费金额
    public function get_buymoney_thismonth($aid,$mid){
        if(!$this->show_now){
            return 0;
        }
        $yejiwhere = [];
        $yejiwhere[] = ['status','in','1,2,3'];
        $starttime = strtotime(date('Y-m-01'));
        $endtime = time();
        $yejiwhere[] = ['createtime','between',[$starttime,$endtime]];
        $buymoney_thismonth = Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where($yejiwhere)->sum('real_totalprice');
        return dd_money_format($buymoney_thismonth,2);
    }
    //分销补贴待发放
    public function getCommissionButie($aid,$mid){
        if(!$this->show_now){
            return 0;
        }
        //待发放补贴
        $butie_total = Db::name('member_commission_butie')->where('aid',$aid)->where('mid',$mid)->sum('remain');
        return dd_money_format($butie_total,2);
    }
    //分销补贴已发放
    public function getCommissionButieSend($aid,$mid){
        if(!$this->show_now){
            return 0;
        }
        //已发放补贴
        $butie_send = Db::name('member_commission_butie')->where('aid',$aid)->where('mid',$mid)->sum('have_send');
        return dd_money_format($butie_send,2);
    }
    //团队业绩
    public function getYxTeamYejiAddYeji($aid,$mid,$type=''){
        if(!$this->show_now){
            return 0;
        }
        if($type=='month'){
            //当月新增业绩
            $addyeji = Db::name('member_yeji_log')->where('aid',$aid)->where('mid',$mid)->whereTime('createtime','month')->sum('yeji');
        }
        if(empty($type)){
            //总业绩
            $addyeji = Db::name('member_yeji_log')->where('aid',$aid)->where('mid',$mid)->sum('yeji');
        }
        return $addyeji;
    }

    public function getXianxiaYeji($aid,$mid,$member,$level_info=[]){
        if(!$this->show_now){
            return [];
        }
        }

    //获取会员提现税务统计
    public function getWithdrawTax($aid,$mid){
        if(getcustom('commission_withdraw_tax',$aid)){
            if($this->show_now){
                $where = [];
                $where[] = ['aid','=',$aid];
                $where[] = ['mid','=',$mid];
                //总佣金（佣金提现表：累计发起提现的佣金(驳回的不统计)）
                $total_withdraw = Db::name('member_commission_withdrawlog')->where($where)->where('status','in',[0,1,3])->sum('txmoney');
                //税前已提现（佣金提现表：提现不用报税且已审核通过的部分）
                $tax_front_withdraw = Db::name('member_commission_withdrawlog')
                    ->where($where)
                    ->where('status','in',[1,3])
                    ->where('tax_status','=','-1')
                    ->sum('txmoney');
                //税前待结算（佣金提现表：提现不用报税且未审核的部分）
                $tax_front_withdraw_wait = Db::name('member_commission_withdrawlog')
                    ->where($where)
                    ->where('status','=',0)
                    ->where('tax_status','=','-1')
                    ->sum('txmoney');
                //税后已提现（佣金提现表：提现已报税且已审核通过的部分）
                $tax_after_withdraw = Db::name('member_commission_withdrawlog')
                    ->where($where)
                    ->where('status','in',[1,3])
                    ->where('tax_status','=',1)
                    ->sum('txmoney');
                //税后可提现（佣金提现表：已报税还未审核通过的提现数据）
                $tax_after_withdraw_unaudit = Db::name('member_commission_withdrawlog')
                    ->where($where)
                    ->where('status','=',0)
                    ->where('tax_status','=',1)
                    ->sum('txmoney');
                //税后待结算（佣金提现表：提现未报税且未审核的部分）
                $tax_after_withdraw_wait = Db::name('member_commission_withdrawlog')
                    ->where($where)
                    ->where('status','=',0)
                    ->where('tax_status','<>','-1')
                    ->sum('txmoney');
                //总税额（税务统计表：累计已报税的税额）
                $total_tax = Db::name('member_commission_withdraw_tax')->where($where)->where('status','=',1)->sum('tax_num');
            }

            //组织前端展示使用的数据
            $data = [
                [
                    'name' => '总'.t('佣金').'合计',
                    'value' => dd_money_format($total_withdraw,2),
                    'type' => 'total_withdraw',
                ],
                [
                    'name' => '税前已提现'.t('佣金'),
                    'value' => dd_money_format($tax_front_withdraw,2),
                    'type' => 'tax_front_withdraw',
                ],
                [
                    'name' => '税前待结算'.t('佣金'),
                    'value' => dd_money_format($tax_front_withdraw_wait,2),
                    'type' => 'tax_front_withdraw_wait',
                ],
                [
                    'name' => '税后待结算'.t('佣金'),
                    'value' => dd_money_format($tax_after_withdraw_wait,2),
                    'type' => 'tax_after_withdraw',
                ],
                [
                    'name' => '税后可提现'.t('佣金'),
                    'value' => dd_money_format($tax_after_withdraw_unaudit,2),
                    'type' => 'tax_after_withdraw_wait',
                ],
                [
                    'name' => '税后已提现'.t('佣金'),
                    'value' => dd_money_format($tax_after_withdraw,2),
                    'type' => 'tax_after_withdraw_unaudit',
                ],
                [
                    'name' => '税额(当月)',
                    'value' => dd_money_format($total_tax,2),
                    'type' => 'total_tax',
                ],
            ];
            return [
                'show_withdraw_tax' => 1,
                'total_withdraw' => dd_money_format($total_withdraw,2),
                'tax_front_withdraw' => dd_money_format($tax_front_withdraw,2),
                'tax_front_withdraw_wait' => dd_money_format($tax_front_withdraw_wait,2),
                'tax_after_withdraw' => dd_money_format($tax_after_withdraw,2),
                'tax_after_withdraw_wait' => dd_money_format($tax_after_withdraw_wait,2),
                'total_tax' => dd_money_format($total_tax,2),
                'tax_after_withdraw_unaudit' => dd_money_format($tax_after_withdraw_unaudit,2),
                'data' => $data,
            ];
        }
    }

}