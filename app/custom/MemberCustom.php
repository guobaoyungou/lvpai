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
class MemberCustom
{
    /**
     * 增加现金账户余额
     */
    public static function addXianjin($aid,$mid,$money,$remark,$paytype=''){
        }

    //检测冻结资金有效期，过期的扣除
    public function check_freeze_money($aid,$set=[]){
        if(getcustom('freeze_money',$aid)){
            //扣除冻结资金时按记录扣除
            $logs = Db::name('member_freezemoneylog')
                ->where('aid',$aid)
                ->where('remain','>',0)
                ->where('end_time','>',0)
                ->where('end_time','<',time())
                ->order('id asc')
                ->select()->toArray();
            foreach($logs as $log){
                Db::name('member_freezemoneylog')->where('id',$log['id'])->update(['remain'=>0]);
                \app\common\Member::addFreezeMoney($aid,$log['mid'],-$log['freezemoney'],'到期扣除');
            }
        }
    }
    //没有待返现余额时冻结余额
    public function cashback_lock($aid,$mid,$money,$remark){
        if(getcustom('yx_cashback_decmoney_lock',$aid)) {
            //查询剩余待返现额度
            $where = [];
            $where[] = ['aid', '=', $aid];
            $where[] = ['mid', '=', $mid];
            $where[] = ['status', '<>', 2];
            $where[] = ['moneystatus', '<>', 2];
            $where[] = ['commissionstatus', '<>', 2];
            $where[] = ['scorestatus', '<>', 2];
            $cashback = Db::name('shop_order_goods_cashback')
                ->where($where)
                ->order('id asc')
                ->field('sum(back_price) back_price_total,sum(send_all) send_all_total')
                ->find();
            $remain = 0;
            if($cashback){
                $remain = bcsub($cashback['back_price_total'] , $cashback['send_all_total'],2);
            }
            if($money<=$remain){
                return ['status'=>1,'msg'=>'','money' =>$money ];
            }
            //当前余额大于待返现数据时，剩下的余额冻结
            $cashback_lock = 0;
            if($money>$remain){
                $cashback_lock = bcsub($money,$remain,2);
            }
            self::add_cashback_lock($aid,$mid,$cashback_lock,$remark);
            return ['status'=>1,'msg'=>'','money' =>$remain ];

        }
    }

    //加冻结余额
    public static function add_cashback_lock($aid,$mid,$money,$remark){
        if(getcustom('yx_cashback_decmoney_lock',$aid)){
            if($money==0) return ;
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $money_weishu = 2;

            $money = dd_money_format($money,$money_weishu);
            $after = $member['cashback_lock'] + $money;
            //减后 余额为负数的情况
            if($after < 0 && $money < 0){
                return ['status'=>0,'msg'=>t('会员').'余额不足'];
            }
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['cashback_lock'=>$after]);

            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['money'] = $money;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['uid'] = defined('uid') && !empty(uid)?uid:0;//记录操作员ID 2024.9.13增加
            $log_id = Db::name('member_cashback_locklog')->insertGetId($data);

            return ['status'=>1,'msg'=>''];
        }
    }

    //加贴单费
    public static function add_tiedan($aid,$mid,$money,$orderid,$proid,$ggid,$remark='',$pay_type=''){
        if(getcustom('gufeng_waimao_custom',$aid)){
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $money_weishu = 2;

            $money = dd_money_format($money,$money_weishu);
            $after = bcadd($member['tiedan_money'],$money,$money_weishu);
            //减后 余额为负数的情况
            if($after < 0 && $money < 0){
                return ['status'=>0,'msg'=>t('会员').'余额不足'];
            }
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['tiedan_money'=>$after]);

            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['orderid'] = $orderid;
            $data['proid'] = $proid;
            $data['ggid'] = $ggid;
            $data['money'] = $money;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['pay_type'] = $pay_type;
            $data['uid'] = defined('uid') && !empty(uid)?uid:0;
            $log_id = Db::name('member_tiedanmoney_log')->insertGetId($data);

            return ['status'=>1,'msg'=>''];
        }

    }

    //增加贴单费佣金明细
    public static function add_tiedan_commission($aid,$record=[]){
        if(getcustom('gufeng_waimao_custom',$aid)) {
            if($record['fhtype']!='tiedan_fenxiao'){
                return ['status'=>0,'msg'=>''];
            }
            $mid = $record['mid'] ?? 0;
            $commission = $record['commission'] ?? 0;
            $score = $record['score'] ?? 0;
            $og = Db::name('shop_order_goods')->where('id', $record['ogid'])->find();

            $remark = $record['remark'] ?? '';
            //插入独立贴单费佣金记录
            $log = [];
            $log['aid'] = $aid;
            $log['mid'] = $mid;
            $log['orderid'] = $record['orderid'] ?? 0;
            $log['ogid'] = $record['ogid'] ?? 0;
            $log['proid'] = $og['proid'] ?? 0;
            $log['ggid'] = $og['ggid'] ?? 0;
            $log['commission'] = $commission;
            $log['score'] = $score;
            $log['createtime'] = time();
            $log['remark'] = $remark;
            Db::name('member_tiedancommission_log')->insert($log);
            return ['status' => 1, 'msg' => ''];
        }
    }

    //获取会员累计获得积分数量
    public static function get_member_totalscore($aid,$mid){
        if(getcustom('member_levelup_totalscore',$aid)){
            return Db::name('member_scorelog')->where('aid',$aid)->where('mid',$mid)->where('score','>',0)->sum('score');
        }
    }

    //扣除订单贴单费
    public static function dec_order_tiedan($aid,$payorder){
        if(getcustom('gufeng_waimao_custom',$aid)){
            //古风外贸-贴单费从创建订单扣除挪到了支付扣除
            if($payorder['tiedan_money'] > 0 ) {
                $orderid = $payorder['orderid'];
                if($payorder['type']=='daifu'){
                    $orderid = Db::name('payorder')->where('id', $payorder['pid'])->value('orderid');
                }
                $og_list = Db::name('shop_order_goods')->where('aid', $aid)->where('orderid', $orderid)->select()->toArray();
                if($payorder['type']=='shop_hb'){
                    $orderids = Db::name('shop_order')->where('ordernum','like',$payorder['ordernum'].'%')->column('id');
                    $og_list = Db::name('shop_order_goods')->where('aid', $aid)->where('orderid', 'in', $orderids)->select()->toArray();
                }
                foreach ($og_list as $og) {
                    $og_tiedan_price = bcmul($og['tiedan_price'], $og['num'], 2);
                    if ($og_tiedan_price > 0) {
                        $remark = '订单ID' . $orderid . '购买产品【' . $og['name'] . '】扣除' . t('贴单费');
                        $res = self::add_tiedan($aid, $og['mid'], -$og_tiedan_price, $orderid, $og['proid'], $og['ggid'], $remark,'order');
                        if (!$res['status']) {
                            return ['status' => 0, 'msg' => '扣除' . t('贴单费') . '失败：' . $res['msg'], 'need_tiedan_money' => 1];
                        }
                    }
                }
            }
            return ['status' => 1, 'msg' => ''];
        }
    }

    //分配运营服务费
    public static function fuwu_price($aid,$orderid){
        if(getcustom('gufeng_waimao_custom',$aid)){
            $order = Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->find();
            $og_list = Db::name('shop_order_goods')->where('aid',$aid)->where('orderid',$orderid)->select()->toArray();
            foreach ($og_list as $og) {
                $num = $og['num'] - $og['refund_num'];
                $total_fuwu_price = bcmul($og['fuwu_price'],$num,2);
                if($total_fuwu_price<=0){
                    continue;
                }
                $fuwu_user_set = Db::name('fuwu_user_set')->where('aid',$aid)->find();
                $member = Db::name('member')->where('aid',$aid)->where('id',$order['mid'])->find();
                $remark = '订单ID' . $orderid . '购买产品ID【' . $og['proid'] . '】分配'.t('运营服务费',$aid);
                if($member['yunying_id']){
                    $yunying = Db::name('fuwu_user')->where('aid',$aid)->where('id',$member['yunying_id'])->find();
                    $yunying_money = bcmul($total_fuwu_price,$fuwu_user_set['yunying_ratio']/100,2);
                    self::add_fuwu_price($aid,$yunying,$yunying_money,$remark,$orderid,$og['proid']);
                    $gongsi_money = bcmul($total_fuwu_price,$fuwu_user_set['gongsi_ratio']/100,2);
                    if($yunying['branch_id']) {
                        $gongsi = Db::name('fuwu_user')->where('aid', $aid)->where('id', $yunying['branch_id'])->find();
                        self::add_fuwu_price($aid,$gongsi,$gongsi_money,$remark,$orderid,$og['proid']);
                    }
                }
                if($member['jishu_id']) {
                    $jishu = Db::name('fuwu_user')->where('aid', $aid)->where('id', $member['jishu_id'])->find();
                    $jishu_money = bcmul($total_fuwu_price,$fuwu_user_set['jishu_ratio']/100,2);
                    self::add_fuwu_price($aid,$jishu,$jishu_money,$remark,$orderid,$og['proid']);
                }
                if($member['zhaoshang_id']) {
                    $zhaoshang = Db::name('fuwu_user')->where('aid', $aid)->where('id', $member['zhaoshang_id'])->find();
                    $zhaoshang_money = bcmul($total_fuwu_price,$fuwu_user_set['zhaoshang_ratio']/100,2);
                    self::add_fuwu_price($aid,$zhaoshang,$zhaoshang_money,$remark,$orderid,$og['proid']);
                }
                if($member['zonggongsi_id']) {
                    $zonggongsi = Db::name('fuwu_user')->where('aid', $aid)->where('id', $member['zonggongsi_id'])->find();
                    $zonggongsi_money = bcmul($total_fuwu_price, $fuwu_user_set['zonggongsi_ratio'] / 100, 2);
                    if ($zonggongsi && $zonggongsi['mid']) {
                        self::add_fuwu_price($aid, $zonggongsi, $zonggongsi_money, $remark, $orderid, $og['proid']);
                    }
                }
                //插入分配日志
                $log = [];
                $log['aid'] = $aid;
                $log['bid'] = $order['bid'];
                $log['mid'] = $order['mid'];
                $log['orderid'] = $orderid;
                $log['ordernum'] = $order['ordernum'];
                $log['ogid'] = $og['id'];
                $log['proid'] = $og['proid'];
                $log['total_fuwu_price'] = $total_fuwu_price??0;
                $log['yunying_money'] = $yunying_money??0;
                $log['gongsi_money'] = $gongsi_money ?? 0;
                $log['jishu_money'] = $jishu_money??0;
                $log['zhaoshang_money'] = $zhaoshang_money??0;
                $log['zonggongsi_money'] = $zonggongsi_money??0;
                $log['yunying_id'] = $yunying['id']??0;
                $log['gongsi_id'] = $gongsi['id'] ?? 0;
                $log['jishu_id'] = $jishu['id']??0;
                $log['zhaoshang_id'] = $zhaoshang['id']??0;
                $log['zonggongsi_id'] = $zonggongsi['id']??0;
                $log['createtime'] = time();
                Db::name('fuwu_price_log')->insert($log);
            }
            return ['status' => 1, 'msg' => ''];

        }
    }

    //增加组织架构的服务费
    public static function add_fuwu_price($aid,$fuwu_user,$money,$remark='',$orderid=0,$proid=0){
        if(getcustom('gufeng_waimao_custom',$aid)){
            $mid = $fuwu_user['mid'];
            $member = Db::name('fuwu_user')->where('aid',$aid)->where('id',$fuwu_user['id'])->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $money_weishu = 2;

            $money = dd_money_format($money,$money_weishu);
            $after = bcadd($member['fuwu_money'],$money,$money_weishu);
            //减后 余额为负数的情况
            if($after < 0 && $money < 0){
                return ['status'=>0,'msg'=>t('会员').'余额不足'];
            }
            Db::name('fuwu_user')->where('aid',$aid)->where('id',$fuwu_user['id'])->update(['fuwu_money'=>$after]);

            $order_mid = 0;
            if($orderid){
                $order_mid = Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->value('mid');
            }
            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $order_mid;
            $data['fuwu_id'] = $fuwu_user['id'];
            $data['money'] = $money;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['orderid'] = $orderid;
            $data['proid'] = $proid;
            $data['remark'] = $remark;
            $data['department'] = $member['department'];
            $data['uid'] = defined('uid') && !empty(uid)?uid:0;
            $log_id = Db::name('member_fuwu_money_log')->insertGetId($data);

            Db::name('fuwu_user')->where('aid',$aid)->where('id',$fuwu_user['id'])->update(['total_money'=>bcadd($fuwu_user['total_money'],$money,$money_weishu)]);
            return ['status'=>1,'msg'=>''];
        }
    }

    //检测订单运营服务费-目前仅用于古风外贸代付订单
    public static function check_order_daifu($aid,$orderid,$to_pay=0){
        if(getcustom('gufeng_waimao_custom',$aid)){
            $payorder = Db::name('payorder')->where('id', $orderid)->where('aid', $aid)->find();
            if($payorder['type']=='daifu'){
                $payorder = Db::name('payorder')->where('id', $payorder['pid'])->find();
            }
            $order_mid = $payorder['mid'];
            //古风外贸定制-扣除贴单费
            $orderMember = Db::name('member')->where('aid', $aid)->where('id', $order_mid)->field('id,nickname,headimg,money,tiedan_money')->find();
            if($payorder['tiedan_money'] > 0 && $payorder['tiedan_money']>$orderMember['tiedan_money']){
                return ['status'=>0,'msg'=>'下单人'.t('贴单费').'不足'];
            }
            if($payorder['type'] == 'shop' || $payorder['type'] == 'shop_hb') {
                $query_type = $payorder['type'] == 'shop_hb' ? 'shop_fuwu_hb' : 'shop_fuwu';
                $other = Db::name('payorder')->where('aid', $aid)->where('mid', $payorder['mid'])
                    ->where('orderid', $payorder['orderid'])
                    ->where('type', $query_type)
                    ->where('status', 0)->find();
                if ($other && $other['money'] > 0 && $other['money'] > $orderMember['money']) {
                    return ['status' => 0, 'msg' => '下单人' . t('余额') . '不足'];
                }
            }

            if($to_pay==1){
                //古风外贸-贴单费从创建订单扣除挪到了支付扣除
                if($payorder['tiedan_money'] > 0){
                    \app\custom\MemberCustom::dec_order_tiedan($aid,$payorder);
                }
                //古风外贸-运营服务费
                if($payorder['type'] == 'shop' || $payorder['type'] == 'shop_hb'){
                    $query_type = $payorder['type'] == 'shop_hb'?'shop_fuwu_hb':'shop_fuwu';
                    $other = Db::name('payorder')->where('aid',$aid)->where('mid',$payorder['mid'])
                        ->where('orderid',$payorder['orderid'])
                        ->where('type',$query_type)
                        ->where('status',0)->find();
                    if($other) {
                        \app\common\Member::addmoney($aid, $order_mid, -$other['money'], '支付订单'.t('运营服务费').',订单号: ' . $other['ordernum']);
                        \app\model\Payorder::payorder($other['id'], t('余额') . '支付', 1, $other['ordernum']);
                    }
                }
            }
            return ['status' => 1, 'msg' => ''];
        }
    }
}