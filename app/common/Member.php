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

namespace app\common;
use think\facade\Db;
use think\facade\Log;


class Member
{
    //升级
    public static function uplv($aid,$mid,$type='shop',$params = []){
        if(getcustom('member_levelup_async')){
            //开启异步升级后，升级操作来源不是异步任务的先记录，然后等到异步任务处理
            $webinfo = getSysset('webinfo');
            $from_async = $params['from_async']??0;
            if(!$from_async && $webinfo['member_levelup_type']==1){
                $log = [
                    'aid' => $aid,
                    'mid' => $mid,
                    'type' => $type,
                    'params' => json_encode($params),
                    'createtime' => time(),
                ];
                $last_id = Db::name('member_levelup_async_log')->insertGetId($log);
                //相同会员前面没执行的记录改掉状态，计划任务只让执行最新的记录就可以了
                Db::name('member_levelup_async_log')
                    ->where('aid',$aid)
                    ->where('mid',$mid)
                    ->where('status',0)
                    ->where('id','<',$last_id)
                    ->update(['status'=>2]);
                return true;
            }
        }
        $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
        if(!$member['id']) return;
        if(getcustom('member_level_down_commission',$aid)){
            if($member['isauto_down']==1){
                return;
            }
        }
        if($member['path']) {
            //处理path异常问题
            $patharr = explode(',', $member['path']);
            $patharr = array_filter($patharr);
            $patharr = array_unique($patharr);
            $newpath = implode(',', $patharr);
            if($newpath != $member['path']) {
                Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['path'=>$newpath]);
            }
            $member['path'] = $newpath;
        }
        self::douplv($aid,$member,$type,$params);
        //他的上级
        if($member['path']){
            $parentList = Db::name('member')->where('aid',$aid)->where('id','in',$member['path'])->order(Db::raw('field(id,'.$member['path'].')'))->select()->toArray();
            if($parentList){
                $parentList = array_reverse($parentList);
                foreach($parentList as $parent){
                    self::douplv($aid,$parent,$type,$params);
                }
            }
        }
    }
    //处理升级逻辑
    public static function douplv($aid,$member,$type='shop',$params = []){
        $mid = $member['id'];
        //查询会有最后一次降级时间
        $downWhere = [];
        if(getcustom('refund_update_level')){
            $downWhere[] = ['title','<>','退款降级'];
        }
        $down_level_time = Db::name('member_levelup_order')->where('mid',$mid)->where($downWhere)->where('type',1)->order('createtime desc')->value('createtime');
        $down_level_time = $down_level_time?:0;
        $wxpaymoney = 0 + Db::name('wxpay_log')->where('aid',$aid)->where('mid',$mid)->where('createtime','>',$down_level_time)->sum('total_fee');
        if($type=='cashier'){
            $ordermoney = 0 + Db::name('cashier_order')->where('aid',$aid)->where('mid',$mid)->where('status',1)->where('paytime','>',$down_level_time)->sum('totalprice');
        }else{
            $ordermoney = 0 + Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('status','in','1,2,3')->where('paytime','>',$down_level_time)->sum('totalprice');
        }
        if(!empty($member['import_yeji'])){
            $ordermoney = bcadd($ordermoney,$member['import_yeji']);
        }
        $rechargemoney = 0 + Db::name('recharge_order')->where('aid',$aid)->where('mid',$mid)->where('status',1)->where('createtime','>',$down_level_time)->sum('money');
        if(getcustom('member_level_down_commission',$aid)){
            if($member['isauto_down']==1){
                return;
            }
        }
        self::upLevel($aid, $member, $member, $ordermoney, $wxpaymoney, $rechargemoney,0,$down_level_time,$params);

        //其他分组等级
        if(getcustom('plug_sanyang',$aid)) {
            $categoryList = Db::name('member_level_category')->where('aid',$aid)->where('isdefault', 0)->where('status', 1)->select()->toArray();
            if($categoryList) {
                foreach ($categoryList as $cat) {
                    $level_records = Db::name('member_level_record')->where('aid',$aid)->where('mid',$mid)->where('cid', $cat['id'])->find();
                    $level_records = $level_records ? $level_records : [];//无其他分组等级
                    self::upLevel($aid, $member, $level_records, $ordermoney, $wxpaymoney, $rechargemoney, $cat['id']);
                }
            }
        }
    }

    /**
     * @param $aid
     * @param $member
     * @param $levelInfo 等级信息 levelid,levelstarttime
     * @param $ordermoney
     * @param $wxpaymoney
     * @param $rechargemoney
     * @param $cid 其他分组等级为空时使用此字段
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function upLevel($aid, $member, $levelInfo, $ordermoney, $wxpaymoney, $rechargemoney, $cid = 0,$down_level_time=0,$params=[])
    {
        $sendSgReward = true;
        $mid = $member['id'];
        $nowlv = ['sort' => -1];
        if($levelInfo['levelid'])
            $nowlv = Db::name('member_level')->where('aid',$aid)->where('id',$levelInfo['levelid'])->find();
        $cid = $cid ? $cid : $nowlv['cid'];
        //等级列表
        $lvlist = Db::name('member_level')->where('aid',$aid)->where('cid', $cid)->where('can_up',1)->where('sort','>',$nowlv['sort'])->order('sort,id')->select();
        $shop_set = getShopSet($aid);
        $newlv = $nowlv;
        foreach($lvlist as $lv){
            if(getcustom('levelup_from_levelid',$aid)) {
                //升级前置等级条件
                $gettj = explode(',',$lv['gettj']);
                if ($lv['gettj'] && !in_array('-1', $gettj) && !in_array($nowlv['id'], $gettj)) {
                    continue;
                }
            }
            $condition_or = false;
            if($lv['maxnum'] > 0){
                $lvmembercount = Db::name('member')->where('aid',$aid)->where('levelid',$lv['id'])->count();
                if($lvmembercount >= $lv['maxnum']) continue;
            }
            if(getcustom('level_auto_up',$aid)){
                //自动降级的再自动升级
                if($lv['up_level_days']>0 && $lv['up_level_teamyeji']>0){
                    $able_starttime = time()-$lv['up_level_days']*86400;
                    $down_log = Db::name('member_levelup_order')
                        ->where('mid',$mid)->where('type',1)->where('beforelevelid',$lv['id'])
                        ->where('createtime','>',$able_starttime)->find();
                    if($down_log){
                        $downmids = self::getdownmids($aid,$mid);
                        if(!$downmids){
                            $downmids = [];
                        }
                        array_push($downmids,$member['id']);
                        $s_time = $down_log['createtime'];
                        $map = [];
                        $map[] = ['aid','=',$aid];
                        $map[] = ['mid','in',$downmids];
                        $map[] = ['createtime','>',$s_time];
                        $map[] = ['status','in',[1,2,3]];
                        $order_yeji = Db::name('shop_order_goods')->where($map)->sum('real_totalmoney');
                        if($order_yeji>=$lv['up_level_teamyeji']){
                            $isup = 1;
                            $newlv = $lv;
                            continue;
                        }
                    }
                }
            }
            $tjor = false; //or条件 有一个满足就变成true 有and条件不满足直接continue跳过
            $hasor = false; //是否有or条件
            $hasand = false; //是否有and条件

            if($lv['up_wxpaymoney'] > 0){
                $hasor = true;
                if($wxpaymoney >= $lv['up_wxpaymoney']) $tjor = true;
            }
            if(!$tjor && $lv['up_ordermoney'] > 0){
                $hasor = true;
                if($ordermoney >= $lv['up_ordermoney']) $tjor = true;
            }
            if(!$tjor && $lv['up_rechargemoney'] > 0){
                $hasor = true;
                if($rechargemoney >= $lv['up_rechargemoney']) $tjor = true;
            }
            if(!$tjor && $lv['up_getmembercard']==1){
                $hasor = true;
                if($member['card_code']) $tjor = true;
            }

            if(!$tjor && getcustom('levelup_perpaymoney',$aid) && $lv['up_perpaymoney']>0){
                $hasor = true;
                $max_wxpaymoney = 0 + Db::name('wxpay_log')->where('aid',$aid)->where('mid',$mid)->where('createtime','>',$down_level_time)->max('total_fee');
                if($max_wxpaymoney >= $lv['up_perpaymoney']){
                    $tjor = true;
                }else{
                    $max_fxordermoney = Db::name('shop_order')->where('aid',$aid)->where('status','in','1,2,3')->where('mid',$mid)->where('createtime','>',$down_level_time)->max('totalprice');
                    if($max_fxordermoney >= $lv['up_perpaymoney']){
                        $tjor = true;
                    }else{
                        $max_fxordermoney = Db::name('maidan_order')->where('aid',$aid)->where('status','=',1)->where('mid',$mid)->where('createtime','>',$down_level_time)->max('money');
                        if($max_fxordermoney >= $lv['up_perpaymoney']){
                            $tjor = true;
                        }
                    }
                }
            }

            //hasor true tjor false 商城订单单笔金额满
            if (getcustom('member_levelup_orderprice',$aid) && ((!$tjor && $lv['up_orderprice_condition'] == 'or') || $lv['up_orderprice_condition'] == 'and') && $lv['up_orderprice'] > 0) {
                if($lv['up_orderprice_condition'] == "or")$hasor = true;
                $ismeet = false;
                $max_orderprice = Db::name('shop_order')->where('aid', $aid)->where('status', 'in', '1,2,3')->where('mid', $mid)->where('createtime', '>', $down_level_time)->max('totalprice');
                if ($max_orderprice >= $lv['up_orderprice']) {
                    $ismeet = true;
                }
                if($lv['up_orderprice_condition'] == 'or'){
                    if($ismeet) $tjor = true;
                }else{
                    if(!$ismeet) continue;
                    $hasand = true;
                }
            }



            if(getcustom('up_downbuyprocount',$aid) && !$tjor && $lv['up_downbuypronum']>0){
                $hasor = true;
                $downmids = self::getdownmids($aid,$mid,$lv['up_downbuyprolvnum']);
                $downbuypronum = 0;
                if($downmids){
                    if($lv['up_downbuyproid']){
                        $downbuypronum = Db::name('shop_order_goods')->where('aid',$aid)->where('status','in','1,2,3')->where('mid','in',$downmids)->where('proid','in',$lv['up_downbuyproid'])->where('createtime','>',$down_level_time)->sum('num');
                    }else{
                        $downbuypronum = Db::name('shop_order_goods')->where('aid',$aid)->where('status','in','1,2,3')->where('mid','in',$downmids)->where('createtime','>',$down_level_time)->sum('num');
                    }
                    if($downbuypronum >= $lv['up_downbuypronum']){
                        $tjor = true;
                    }
                }
            }
            if(getcustom('up_cat_ordermoney',$aid)){
                if(!$tjor && ($lv['up_cat_ordermoney']>0 && $lv['up_catid']!='')){
                    $hasor = true;
                    //购买分类商品,单笔订单金额满
                    //查询最后一笔订单
                    $up_catids = explode(',',str_replace('，',',',$lv['up_catid']));
                    $last_order = Db::name('shop_order')->field('id,aid,bid,mid,ordernum,totalprice,status')->where('aid',$aid)->where('mid',$mid)->where('status','in','1,2,3')->order('id desc')->find();
                    if($last_order['totalprice'] >= $lv['up_cat_ordermoney']){
                        $oglist = Db::name('shop_order_goods')->field('id,aid,bid,mid,orderid,proid,cid,real_totalprice,status')->where('aid',$aid)->where('mid',$mid)->where('status','in','1,2,3')->where('orderid',$last_order['id'])->where('createtime','>',$down_level_time)->select()->toArray();
                        if($oglist){
                            $allcids=[];
                            $up_cat_total=0;
                            $cids = Db::name('shop_category')->where('id','in',$lv['up_catid'])->where('aid',$aid)->column('id');
                            if($cids){
                                $cids2 = Db::name('shop_category')->where('aid',$aid)->where('pid','in',$cids)->column('id');
                                if($cids2){
                                    $cids3 = Db::name('shop_category')->where('aid',$aid)->where('pid','in',$cids2)->column('id');
                                    if($cids3)
                                        $allcids = array_merge($cids,$cids2,$cids3);
                                    else
                                        $allcids = array_merge($cids,$cids2);
                                }else{
                                    $allcids = $cids;
                                }
                                foreach ($oglist as $og){
                                    $ogcid = explode(',',$og['cid']);
                                    if(empty($ogcid)) continue;
                                    if(array_intersect($allcids,$ogcid)){
                                        $up_cat_total += $og['real_totalprice'];
                                    }
                                }
                                if($up_cat_total >= $lv['up_cat_ordermoney']){
                                    $tjor = true;
                                }
                            }
                        }
                    }
                }
            }
            //购买指定商品
            if(((!$tjor && $lv['up_buygoods_condition'] == 'or') || $lv['up_buygoods_condition'] == 'and') && ($lv['up_proid']!='0' && $lv['up_proid']!='')){
                if($lv['up_buygoods_condition'] == 'or') $hasor = true;
                $ismeet = false;
                $up_proids = explode(',',str_replace('，',',',$lv['up_proid']));
                $up_pronums = explode(',',str_replace('，',',',$lv['up_pronum']));

                $where = [];
                $up_pro_orderrange = 0;//统计订单范围 0:仅自己订单 1:自己及下级订单

                if(!$up_pro_orderrange){
                    $where[] = ['mid','=',$mid];
                }else{
                    $mids =[$mid];
                    $mids2 = self::getdownmids($aid,$mid);
                    if($mids2){
                        $mids = array_merge($mids,$mids2);
                    }
                    $where[] = ['mid','in',$mids];
                }

                $up_pro_orderstatus = 0;//统计订单状态 0:付款后所有订单 1:仅确认收货订单
                if(!$up_pro_orderstatus){
                    $where[] = ['status','in','1,2,3'];
                }else{
                    $where[] = ['status','=',3];
                }

                $where[] = ['aid','=',$aid];
                $where[] = ['createtime','>',$down_level_time];

                if(count($up_pronums) > 1) {
                    foreach($up_proids as $k=>$up_proid){
                        $pronum = $up_pronums[$k];
                        if(!$pronum) $pronum = 1;
                        if(getcustom('refund_update_level') && isset($params['refund_mode']) && $params['refund_mode']){
                            $orderGoods = Db::name('shop_order_goods')->field('sum(num - refund_num) as num')->where('proid',$up_proid)->where($where)->find();
                            $buynum = $orderGoods['num'];
                        }else{
                            $buynum = Db::name('shop_order_goods')->where('proid',$up_proid)->where($where)->sum('num');
                        }
                        if($buynum >= $pronum){
                            $ismeet = true;
                        }
                    }
                } else {
                    $pronum = $up_pronums[0];
                    if(!$pronum) $pronum = 1;
                    $buynum = 0;
                    foreach($up_proids as $k=>$up_proid){
                        if(getcustom('refund_update_level') && isset($params['refund_mode']) && $params['refund_mode']){
                            $orderGoods = Db::name('shop_order_goods')->field('sum(num - refund_num) as num')->where('proid',$up_proid)->where($where)->find();
                            $buynum += $orderGoods['num'];
                        }else{
                            $buynum += Db::name('shop_order_goods')->where('proid',$up_proid)->where($where)->sum('num');
                        }
                        if($buynum >= $pronum){
                            $ismeet = true;
                        }
                    }
                }

                if($lv['up_buygoods_condition'] == 'or'){
                    if($ismeet) $tjor = true;
                }else{
                    if(!$ismeet) continue;
                    $hasand = true;
                }
                
            }



            if(getcustom('levelup_wx_channels',$aid)){
                //购买小店指定商品(商品ID)
                if(((!$tjor && $lv['up_wxchannels_buygoods_condition'] == 'or') || $lv['up_wxchannels_buygoods_condition'] == 'and') && ($lv['up_wxchannels_proid']!='0' && $lv['up_wxchannels_proid']!='')){
                    if($lv['up_wxchannels_buygoods_condition'] == 'or') $hasor = true;
                    $ismeet = false;
                    $up_wxchannels_proids = explode(',',str_replace('，',',',$lv['up_wxchannels_proid']));
                    $up_wxchannels_pronums = explode(',',str_replace('，',',',$lv['up_wxchannels_pronum']));

                    $where = [];
                    $up_pro_orderrange = 0;//统计订单范围 0:仅自己订单 1:自己及下级订单
                    if(!$up_pro_orderrange){
                        $where[] = ['co.mid','=',$mid];
                    }else{
                        $mids =[$mid];
                        $mids2 = self::getdownmids($aid,$mid);
                        if($mids2){
                            $mids = array_merge($mids,$mids2);
                        }
                        $where[] = ['co.mid','in',$mids];
                    }

                    $up_pro_orderstatus = 0;//统计订单状态 0:付款后所有订单 1:仅确认收货订单
                    if(!$up_pro_orderstatus){
                        $where[] = ['co.status','>=',20];
                        $where[] = ['co.status','<=',100];
                    }else{
                        $where[] = ['co.status','=',100];
                    }

                    $where[] = ['co.aid','=',$aid];
                    $where[] = ['co.create_time','>',$down_level_time];

                    if(count($up_wxchannels_pronums) > 1) {
                        foreach($up_wxchannels_proids as $k=>$up_wxchannels_proid){
                            $pronum = $up_wxchannels_pronums[$k];
                            if(!$pronum) $pronum = 1;
                            $buynum = Db::name('channels_order_goods')->alias('og')
                                ->join('channels_order co','co.order_id = og.order_id')
                                ->join('channels_product cp','cp.product_id = og.product_id')
                                ->where('cp.id',$up_wxchannels_proid)->where($where)->sum('og.sku_cnt');
                            if($buynum >= $pronum){
                                $ismeet = true;
                            }
                        }
                    } else {
                        $pronum = $up_wxchannels_pronums[0];
                        if(!$pronum) $pronum = 1;
                        $buynum = 0;
                        foreach($up_wxchannels_proids as $k=>$up_wxchannels_proid){
                            $buynum += Db::name('channels_order_goods')->alias('og')
                                ->join('channels_order co','co.order_id = og.order_id')
                                ->join('channels_product cp','cp.product_id = og.product_id')
                                ->where('cp.id',$up_wxchannels_proid)->where($where)->sum('og.sku_cnt');
                            if($buynum >= $pronum){
                                $ismeet = true;
                            }
                        }
                    }
                    if($lv['up_wxchannels_buygoods_condition'] == 'or'){
                        if($ismeet) $tjor = true;
                    }else{
                        if(!$ismeet) continue;
                        $hasand = true;
                    }
                    
                }
            }

            if(getcustom('member_levelup_becomebusiness',$aid)){
                //入驻成为商家条件
                if(
                    (
                        (!$tjor && $lv['up_becomebusiness_condition'] == 'or') || $lv['up_becomebusiness_condition'] == 'and'
                    ) 
                    && $lv['up_becomebusiness'] == 1
                ){
                    if($lv['up_becomebusiness_condition'] == 'or') $hasor = true;
                    $ismeet = false;

                    //判断他是否是某个商家的主商户
                    $business = Db::name('business')->where('mid',$mid)->where('status',1)->count();
                    //判断金额是否达标
                    if($business){
                        $ismeet = true;
                    }

                    if($lv['up_becomebusiness_condition'] == 'or'){
                        if($ismeet) $tjor = true;
                    }else{
                        if(!$ismeet) continue;
                        $hasand = true;
                    }
                }
            }

            if($hasor && !$tjor){
                $isup = false;
            }elseif(!$hasor && !$tjor && !$hasand){
                $isup = false;
            }else{
                $isup = true;
            }

            if(getcustom('member_up_binding_tel',$aid)){
                if($lv['up_binding_tel'] ==1){
                    $is_tel = 0;
                    if($member['tel']) $is_tel = 1;
                    if ($lv['up_binding_tel_condition'] == 'and') {
                        $isup = $isup && $is_tel;
                    } else {
                        $isup = $isup || $is_tel;
                    }
                }
            }

            if(getcustom('member_levelup_totalscore')){
                //根据会员累计积分数量判断是否升级
                if($lv['up_totalscore']>0){
                    $total_score = \app\custom\MemberCustom::get_member_totalscore($aid,$mid);
                    $score_meet = $total_score >= $lv['up_totalscore'];
                    if ($lv['up_totalscore_condition'] == 'and') {
                        $isup = $isup && $score_meet;
                    } else {
                        $isup = $isup || $score_meet;
                    }
                }
            }
            if($isup) $newlv = $lv;
        }

        $handleUpLevel = true;//是否处理自动升级
        //开启升级协议先记录，等前台点击同意协议再进行升级
        if(getcustom('up_level_agree',$aid) && !empty($newlv['is_agree'])  || (getcustom('extend_tencent_qian',$aid) && !empty($newlv['tencent_qian'])) ){
            if($newlv && $newlv['id'] != $levelInfo['levelid']) {
                $handleUpLevel = false;

                $update = [];
                $update['aid'] = $aid;
                $update['mid'] = $mid;
                $update['newlv_id'] = $newlv['id'];
                $update['sort'] = $newlv['sort'];
                $update['cid'] = $cid;
                $update['w_time'] = time();

                $member_level_agree = true;//是否记录升级
                if((getcustom('extend_tencent_qian',$aid) && !empty($newlv['tencent_qian'])) ){
                    $update['type'] = 1;
                    $updata['createflowid'] = $newlv['tencent_qian_createflowid'];
                    //查询是否已签署过相同签署
                    $countqian = Db::name('member_tencent_qianlog')->where('mid',$mid)->where('createflowid',$newlv['tencent_qian_createflowid'])->where('status',2)->count();
                    //若签署过，则可直接升级
                    if(!empty($countqian) && $countqian>0){
                        $handleUpLevel = true;
                        $member_level_agree = false;
                    }
                }
                if($member_level_agree){
                    Db::name('member_level_agree')->insert($update);
                }
            }
        }
        if($handleUpLevel){
            if(getcustom('refund_update_level')){
                if(isset($params['refund_mode']) && $params['refund_mode']){
                    return $newlv;
                }
            }
            self::handleUpLevel($aid,$mid,$newlv,$levelInfo,$member,$cid,$params);
        }

        if(!$isup && $newlv['id'] == $nowlv['id']){
            if(getcustom('levelup_pro_extend_time',$aid) && $nowlv['up_pro_extend_time'] == 1 && $nowlv['up_pro_keep_time'] == 0){
                //不升级，判断是否延期，通过member_levelup_order的时间对比订单时间
                //注意两种方式不可同时开启
                if($nowlv['yxqdate'] > 0){
                    $isextend = false;
                    $last_levelup_order = Db::name('member_levelup_order')->where('aid',$aid)->where('mid',$mid)->where('levelid',$nowlv['id'])->order('createtime','desc')->find();
                    $have_orderids = Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('createtime','>',$last_levelup_order['createtime'])->whereIn('status',[1,2,3])->column('id');
                    if($have_orderids){
                        $up_proids = explode(',',str_replace('，',',',$nowlv['up_proid']));
                        $up_pronums = explode(',',str_replace('，',',',$nowlv['up_pronum']));
                        if(count($up_pronums) > 1) {
                            foreach($up_proids as $k=>$up_proid){
                                $pronum = $up_pronums[$k];
                                if(!$pronum) $pronum = 1;
                                $buynum = Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where('proid',$up_proid)->whereIn('orderid',$have_orderids)->where('status','in','1,2,3')->sum('num');
                                if($buynum >= $pronum){
                                    $isextend = true;
                                }
                            }
                        } else {
                            $pronum = $up_pronums[0];
                            if(!$pronum) $pronum = 1;
                            $buynum = 0;
                            foreach($up_proids as $k=>$up_proid){
                                $buynum += Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where('proid',$up_proid)->whereIn('orderid',$have_orderids)->where('status','in','1,2,3')->sum('num');
                                if($buynum >= $pronum){
                                    $isextend = true;
                                }
                            }
                        }
                        //满足条件，累加延长等级时间
                        if($isextend){
                            $levelendtime = $member['levelendtime'] + 86400 * $nowlv['yxqdate'];
                            //todo 判断是否默认分组
                            Db::name('member')->where('aid', $aid)->where('id', $mid)->update(['levelendtime' => $levelendtime]);
                            $order = [
                                'aid' => $aid,
                                'mid' => $mid,
                                'from_mid' => $mid,
                                'pid' => $member['pid'],
                                'levelid' => $nowlv['id'],
                                'title' => '复购延期',
                                'totalprice' => 0,
                                'createtime' => time(),
                                'levelup_time' => time(),
                                'beforelevelid' => $nowlv['id'],
                                'form0' => '类型^_^购买商品延长等级',
                                'platform' => platform,
                                'status' => 2
                            ];
                            Db::name('member_levelup_order')->insert($order);
                        }
                    }
                }
            }
            if(getcustom('levelup_pro_keep_time',$aid) && $nowlv['up_pro_keep_time'] == 1 && $nowlv['up_pro_extend_time'] == 0){
                //不升级，判断是否保持有效期（购买时间+有效期天数=过期时间），通过member_levelup_order的时间对比订单时间
                //注意两种方式不可同时开启
                if($nowlv['yxqdate'] > 0){
                    $isextend = false;
                    $last_levelup_order = Db::name('member_levelup_order')->where('aid',$aid)->where('mid',$mid)->where('levelid',$nowlv['id'])->order('createtime','desc')->find();
                    $have_orderids = Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('createtime','>',$last_levelup_order['createtime'])->whereIn('status',[1,2,3])->column('id');
                    if($have_orderids){
                        $up_proids = explode(',',str_replace('，',',',$nowlv['up_proid']));
                        $up_pronums = explode(',',str_replace('，',',',$nowlv['up_pronum']));
                        if(count($up_pronums) > 1) {
                            foreach($up_proids as $k=>$up_proid){
                                $pronum = $up_pronums[$k];
                                if(!$pronum) $pronum = 1;
                                $buynum = Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where('proid',$up_proid)->whereIn('orderid',$have_orderids)->where('status','in','1,2,3')->sum('num');
                                if($buynum >= $pronum){
                                    $isextend = true;
                                }
                            }
                        } else {
                            $pronum = $up_pronums[0];
                            if(!$pronum) $pronum = 1;
                            $buynum = 0;
                            foreach($up_proids as $k=>$up_proid){
                                $buynum += Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where('proid',$up_proid)->whereIn('orderid',$have_orderids)->where('status','in','1,2,3')->sum('num');
                                if($buynum >= $pronum){
                                    $isextend = true;
                                }
                            }
                        }
                        //满足条件，保持等级时间
                        if($isextend){
                            $levelendtime = time() + 86400 * $nowlv['yxqdate'];
                            //todo 判断是否默认分组
                            Db::name('member')->where('aid', $aid)->where('id', $mid)->update(['levelendtime' => $levelendtime]);
                            $order = [
                                'aid' => $aid,
                                'mid' => $mid,
                                'from_mid' => $mid,
                                'pid' => $member['pid'],
                                'levelid' => $nowlv['id'],
                                'title' => '复购延期',
                                'totalprice' => 0,
                                'createtime' => time(),
                                'levelup_time' => time(),
                                'beforelevelid' => $nowlv['id'],
                                'form0' => '类型^_^购买商品延长等级',
                                'platform' => platform,
                                'status' => 2
                            ];
                            Db::name('member_levelup_order')->insert($order);
                        }
                    }
                }
            }
        }
        if(getcustom('member_shougou_parentreward_wait',$aid) && $sendSgReward){
            $sendSgRewardList = Db::name('member_commission_record_wait')->where('type','shop')->where('orderid',$params['onebuy_orderid'])->select()->toArray();
            $sgRewardList = [];
            $wsids = [];
            foreach ($sendSgRewardList as $k=>$v){
                $wsids[] = $v['id'];
                unset($v['id']);
                $sgRewardList[] = $v;
            }
            if($sgRewardList){
                Db::name('member_commission_record_wait')->whereIn('id',$wsids)->update(['status'=>1]);
                Db::name('member_commission_record')->insertAll($sgRewardList);
            }
        }

        if(getcustom('transfer_order_parent_check')) {
            //用户升级判断级别减掉相应分销数据
            \app\common\Fenxiao::decUplevelTransferOrderCommissionTongji($aid, $mid);
        }
    }
    //处理升级操作
    public static function handleUpLevel($aid,$mid,$newlv,$levelInfo,$member,$cid,$params=[]){
        if($newlv && $newlv['id'] != $levelInfo['levelid']) {
            Log::write([
                'file'=>__FILE__,
                'line'=>__LINE__,
                'handleUpLevel member'=>jsonEncode($member),
                'newlevel'=>jsonEncode($newlv)
            ]);
            if ($newlv['yxqdate'] > 0) {
                $levelendtime = strtotime(date('Y-m-d')) + 86400 + 86400 * $newlv['yxqdate'];
            } else {
                $levelendtime = 0;
            }
            //判断是否默认分组
            if($newlv['cid'] > 0)
                $is_default = Db::name('member_level_category')->where('id', $newlv['cid'])->value('isdefault');
            if ($is_default || $newlv['cid'] == 0) {
                $update = ['levelid' => $newlv['id'], 'levelendtime' => $levelendtime,'levelstarttime' => time()];
               // if(getcustom('coupon_xianxia_buy')){
               //     $update['is_zt_up'] = 0; 
               // }
                Db::name('member')->where('aid', $aid)->where('id', $mid)->update($update);
            } else {
                if (getcustom('plug_sanyang',$aid)) {
                    $count = Db::name('member_level_record')->where('aid', $aid)->where('mid', $mid)->where('cid', $newlv['cid'])->count();
                    if($count) Db::name('member_level_record')->where('aid', $aid)->where('mid', $mid)->where('cid', $newlv['cid'])->update(['levelid' => $newlv['id'], 'levelendtime' => $levelendtime]);
                    else {
                        $record_data = ['levelid' => $newlv['id'], 'levelendtime' => $levelendtime];
                        $record_data['aid'] = $aid;
                        $record_data['mid'] = $mid;
                        $record_data['createtime'] = time();
                        $record_data['cid'] = $newlv['cid'];
                        Db::name('member_level_record')->insertGetId($record_data);
                    }
                    Db::name('member_level_record')->where('aid', $aid)->where('mid', $mid)->where('cid', $newlv['cid'])->update(['levelstarttime' => time()]);
                }
            }

            Wechat::updatemembercard($aid, $mid);
            //赠送积分
            if($newlv['up_give_score'] > 0) {
                self::addscore($aid, $mid, $newlv['up_give_score'], '升级奖励');
            }
            //奖励佣金
            if($newlv['up_give_commission'] > 0) {
                self::addcommission($aid,$mid,0,$newlv['up_give_commission'],'升级奖励');
            }
            //奖励余额
            if($newlv['up_give_money'] > 0) {
                self::addmoney($aid,$mid,$newlv['up_give_money'],'升级奖励');
            }

            if(getcustom('member_levelup_parentcommission',$aid)){
                //会员升级奖励不同会员等级的推荐佣金
                if($newlv['levelup_parentcommission'] && !empty($newlv['levelup_parentcommission']) && $member['pid']){
                    $levelup_parentcommission = json_decode($newlv['levelup_parentcommission'],true);
                    $parent = Db::name('member')->where('aid',$aid)->where('id',$member['pid'])->find();
                    if($parent){
                        $commission_money = $levelup_parentcommission[$parent['levelid']] ??0;
                        $commission_money = dd_money_format($commission_money);
                        if($commission_money > 0){ 
                            \app\common\Member::addcommission($aid, $member['pid'], $member['id'], $commission_money, '直推-会员升级奖励');
                        }
                    }
                }
                $newlv['up_give_parent_money'] = 0;//有该定制标识不走赠送上级佣金逻辑，需要重置up_give_parent_money为0
            }
            //赠送上级佣金
            if($newlv['up_give_parent_money'] > 0 && $member['pid']) {
                if(getcustom('coupon_xianxia_buy',$aid)){
                    $next_level = Db::name('member_level')->where('aid',$aid)->where('sort','>',$newlv['sort'])->order('sort asc')->find();
                    if($next_level){
                        self::addcommission($aid, $member['pid'], $mid, $newlv['up_give_parent_money'], '直推奖');
                    }
                }else{
                    self::addcommission($aid, $member['pid'], $mid, $newlv['up_give_parent_money'], '直推奖');
                }
            }
            if(getcustom('coupon_pack')){
                if($newlv['up_give_couponpack']) {
                    \app\common\Coupon::send($aid,$mid,$newlv['up_give_couponpack'],true);
                }
            }

            if($newlv['up_give_parent_coupon_ids'] && $newlv['up_give_parent_coupon_nums'] && $member['pid']){
                $coupon_ids = explode(',',$newlv['up_give_parent_coupon_ids']);
                $coupon_nums = explode(',',$newlv['up_give_parent_coupon_nums']);
                if($coupon_ids){
                    foreach($coupon_ids as $ck=>$coupon_id){
                        if(!$coupon_nums[$ck]){
                            $coupon_nums[$ck] = 1;
                        }
                        for($i=0;$i<$coupon_nums[$ck];$i++){
                            \app\common\Coupon::send($aid,$member['pid'],$coupon_id,true);
                        }
                    }
                }
            }

            //升级赠送优惠券
            if(getcustom('up_give_coupon',$aid)){
                //商城优惠券赠送
                $shop_coupon = $newlv['up_give_coupon']?json_decode($newlv['up_give_coupon'],true):[];
                foreach($shop_coupon as $k=>$v){
                    if($v['num']<1){
                        continue;
                    }
                    for($i=0;$i<$v['num'];$i++){
                        \app\common\Coupon::send($aid,$member['id'],$v['id'],true);
                    }
                }
                //餐饮优惠券赠送
                $restaurant_coupon = $newlv['up_give_restaurant_coupon']?json_decode($newlv['up_give_restaurant_coupon'],true):[];
                foreach($restaurant_coupon as $k=>$v){
                    if($v['num']<1){
                        continue;
                    }
                    for($i=0;$i<$v['num'];$i++){
                        \app\common\Coupon::send($aid,$member['id'],$v['id'],true);
                    }
                }
            }

            // 推荐人有效期
            if(getcustom('levelup_add_parent_time',$aid)){
                self::addParentTime($aid,$member['pid'],$newlv['id']);
            }
            
            Log::write([
                'file'=>__FILE__,
                'line'=>__LINE__,
                'mid'=>$mid,
                'newlvid'=>$newlv['id']
            ]);

            //升级记录
            $order = [
                'aid' => $aid,
                'mid' => $mid,
                'from_mid' => $mid,
                'pid' => $member['pid'],
                'levelid' => $newlv['id'] ,
                'title' => '自动升级',
                'totalprice' => 0,
                'createtime' => time(),
                'levelup_time' => time(),
                'beforelevelid' => $levelInfo['levelid'],
                'form0' => '类型^_^自动升级',
                'platform' => platform,
                'status' => 2,
            ];
            //自动降级，记录是否检测降级状态，并更新之前的升级记录不再检测
            if(getcustom('level_auto_down',$aid)){
                Db::name('member_levelup_order')->where('mid',$mid)->update(['check_down'=>1]);
                $order['check_down'] = 0;
            }
            Db::name('member_levelup_order')->insert($order);
            $tmplcontent = [];
            $tmplcontent['first'] = '恭喜您成功升级为'.$newlv['name'];
            $tmplcontent['remark'] = '点击进入查看~';
            $tmplcontent['keyword1'] = $newlv['name']; //会员等级
            $tmplcontent['keyword2'] = '已生效';//审核状态
            $rs = \app\common\Wechat::sendtmpl($aid,$mid,'tmpl_uplv',$tmplcontent,m_url('pages/my/usercenter', $aid));
            //等级变更通知
            $tel = $member['tel']?$member['tel']:'';
            if($tel){
                //短信通知
                $oldlevelname = Db::name('member_level')->where('aid',$aid)->where('id',$levelInfo['levelid'])->value('name');
                $expiration_days = '永久';
                if($levelendtime > 0){
                    $expiration_days= getTimeDiff(time(),$levelendtime);
                }
                 \app\common\Sms::send($aid,$tel,'tmpl_member_uplevel',['old_level' => $oldlevelname,'new_level' => $newlv['name'],'expiration_days' => $expiration_days]);
            }
            

        }
    }

    //加余额
    //新增$$params['canminus']=1的情况下可以扣成负数 2025-07-19
    /**
     * 会员AI Token余额增减（镜像 Business::addAiToken，行锁+防负+ai_token_log）。
     * module 默认 ot_workbench（AI工作台消费/充值）。
     */
    public static function addAiToken($aid, $mid, $tokens, $type, $module = 'ot_workbench', $refId = 0, $remark = '', $taskId = '', $taskStatus = '', $taskResult = '', $aiLogId = 0)
    {
        // photo 模块计费主体=商户桥（2026-12-02）：C端按次付费，生成成本由商户承担 ——
        // ot_template 的消费/退点按 refId(photo_order.id) 解析 bid 走商户账本 PhotoBizToken；
        // 平台自营(bid<=0/商户无行)0成本放行。待 ApiPhoto 直连 PhotoBizToken 后此桥可撤。
        if ($module === 'ot_template' && ($type === 'consume' || $type === 'refund')) {
            $bid = intval(Db::name('photo_order')->where('id', intval($refId))->value('bid'));
            return $type === 'consume'
                ? \app\common\PhotoBizToken::consume($aid, $bid, abs(intval($tokens)), (string)$taskId, $remark, intval($refId))
                : \app\common\PhotoBizToken::refund($aid, $bid, abs(intval($tokens)), (string)$taskId, $remark, intval($refId));
        }
        $tokens = intval($tokens);
        if ($tokens == 0) return ['status' => 0, 'msg' => 'Token数量无效'];
        $member = Db::name('member')->where('aid', $aid)->where('id', $mid)->lock(true)->find();
        if (!$member) return ['status' => 0, 'msg' => '会员不存在'];
        $current = intval($member['ai_tokens'] ?? 0);
        if ($current + $tokens < 0) return ['status' => 0, 'msg' => 'Token余额不足'];
        $after = $current + $tokens;
        Db::name('member')->where('aid', $aid)->where('id', $mid)->update(['ai_tokens' => $after]);
        Db::name('ai_token_log')->insert([
            'aid' => $aid, 'bid' => 0, 'uid' => $mid, 'tokens' => $tokens, 'after' => $after,
            'type' => $type, 'module' => $module, 'ref_id' => $refId, 'remark' => $remark,
            'task_id' => $taskId, 'createtime' => time(), 'task_status' => $taskStatus,
            'task_result' => $taskResult, 'ai_log_id' => $aiLogId,
        ]);
        return ['status' => 1, 'after' => $after];
    }

    public static function addmoney($aid,$mid,$money,$remark,$frommid=0,$paytype='',$rechargeid='',$params=[]){
        if($money==0) return ;
        $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
        if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
        //冻结余额
        $cashback_lock = 0;
        if(getcustom('yx_cashback_decmoney_lock',$aid)){
            $cashback_lock = getAdminSet($aid, 'cashback_decmoney_lock');
        }
        if($cashback_lock && $money>0){
            //冻结余额(排除购物返现自身释放的金额)
            if(empty($params['type']) || ($params['type']!='cashback' && $params['type']!='new_score')) {
                $res = \app\custom\MemberCustom::cashback_lock($aid, $mid, $money, $remark);
                $money = $res['money'];
                if ($money <= 0) {
                    return ['status'=>1,'msg'=>'转入'.t('冻结余额')];
                }
            }
        }
        if(getcustom('w7moneyscore')) {
            $w7moneyscore = getAdminSet($aid, 'w7moneyscore');
            if($w7moneyscore == 1){
                return self::addw7moneyscore($aid,$member,2,$money,$remark);
            }else{
                $after = $member['money'] + $money;
                Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['money'=>$after]);
            }
        } else {
            $money_weishu = 2;
            if(getcustom('member_money_weishu')){
                $money_weishu = getAdminSet($aid, 'member_money_weishu');
            }
            $money = dd_money_format($money,$money_weishu);
            $after = $member['money'] + $money;
            //减后 余额为负数的情况
            if($after < 0 && $money < 0 && !$params['canminus']){
                return ['status'=>0,'msg'=>t('会员').'余额不足'];
            }
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['money'=>$after]);
        }

        $data = [];
        $data['aid'] = $aid;
        $data['mid'] = $mid;
        $data['money'] = $money;
        $data['after'] = $after;
        $data['createtime'] = time();
        $data['remark'] = $remark;
        $data['paytype'] = $paytype;
        if(getcustom('money_transfer') || getcustom('money_friend_transfer')) {
            $data['from_mid'] = $frommid;
        }
        if($rechargeid){
            $data['rechargeid'] = $rechargeid;
        }
        if($params){
            if(getcustom('scoreshop_otheradmin_buy',$aid)){
                //其他平台兑换总平台扣除其他平记录扣除来源aid
                if($params['optaid']){
                    $data['optaid'] = $params['optaid'];
                }
            }
            if(getcustom('moneylog_detail') || getcustom('money_pay_fee_rate',$aid)){
                $data['ordernum'] = $params['ordernum'];
                $data['type'] = $params['type'];
            }
            if(getcustom('recharge_use_mendian')){
                $data['mdid'] = $params['mdid']??0;
            }
            if(getcustom('yx_cashback_decmoney')){
                $data['type'] = $params['type']??'';
            }
            if(getcustom('yx_cashback_expiration')){
                if($params['expire_time'] && $params['expire_time']>0){
                    $data['expire_time'] = $params['expire_time'];
                }
            }
        }
        $data['uid'] = defined('uid') && !empty(uid)?uid:0;//记录操作员ID 2024.9.13增加
        $log_id = Db::name('member_moneylog')->insertGetId($data);
        if(getcustom('yx_cashback_decmoney',$aid)){
            if(empty($data['type']) || $data['type']!='cashback'){
                \app\custom\OrderCustom::dec_cashback($aid,$mid,$money,$log_id,$remark);
            }
        }
        if(getcustom('yx_cashback_expiration')){
            if($money < 0 && $remark != '撤销操作' && $remark != '过期扣除'){
                $money2 = $money*-1;
                $loglist = Db::name('member_moneylog')
                    ->where('aid',$aid)
                    ->where('mid',$mid)
                    ->where('money','>',0)
                    ->where('status',0)
                    ->orderRaw("IF(expire_time>0,0,1), IF(expire_time>0,expire_time,9999999999)")
                    ->order('createtime', 'asc')
                    ->select()
                    ->toArray();
                foreach ($loglist as $item){
                    if($item['money'] - $item['used'] <= $money2){
                        Db::name('member_moneylog')->where('id',$item['id'])->update(['used'=>$item['money'],'status'=>1]);
                    }else{
                        Db::name('member_moneylog')->where('id',$item['id'])->update(['used'=>$item['used']+$money2]);
                        break;
                    }
                    $money2 = $money2 - ($item['money'] - $item['used']);
                }
            }
        }
        //20250707 因升级操作过于耗时注释掉
        //self::uplv($aid,$mid);
        Wechat::updatemembercard($aid,$mid);
        $is_send_tmpl = 1;
        if(getcustom('restaurant_finance_notice_switch')){
            if(!$member['is_receive_finance_tmpl']) $is_send_tmpl = 0;
        }
        if($is_send_tmpl){
            $tmplcontent = [];
            $tmplcontent['first'] = '您的'.t('余额').'发生变动，变动金额：'.$money;
            $tmplcontent['remark'] = '点击进入查看~';
            $tmplcontent['keyword1'] = date('Y-m-d H:i'); //变动时间
            $tmplcontent['keyword2'] = $remark;  //变动类型
            $tmplcontent['keyword3'] = (string) round($money,2);  //变动金额
            $tmplcontent['keyword4'] = (string) round($after,2);  //当前余额
            $tmplcontentNew = [];
            $tmplcontentNew['thing2'] = str_replace(',','',mb_substr($remark,0,5));//消费项目
            $tmplcontentNew['amount3'] = round($money,2);//消费金额
            $tmplcontentNew['amount4'] = round($after,2);//卡内余额
            $tmplcontentNew['time6'] = date('Y-m-d H:i'); //变动时间
            $rs = \app\common\Wechat::sendtmpl($aid,$mid,'tmpl_moneychange',$tmplcontent,m_url('pages/my/usercenter', $aid),$tmplcontentNew);
        }
        if(getcustom('hotel')){
            //小程序消息通知
            $text = \app\model\Hotel::gettext($aid);
            $tmplcontent = [];
            $tmplcontentNew = [];
            $tmplcontentNew['amount2'] = (string) round($after,2);
            $tmplcontentNew['amount1'] = (string) round($money,2);
            $tmplcontentNew['time3'] =  date('Y-m-d H:i');
            $tmplcontentNew['thing4'] = $remark;
            $tmplcontentNew['thing5'] =  '点击进入查看~';
            if($member['wxopenid']){
                //$aid=1,$mid,$tmpltype,$contentnew,$tourl='',$content
                \app\common\Wechat::sendwxtmpl($aid,$member['id'],'tmpl_moneychange',$tmplcontentNew,'pages/my/usercenter',$tmplcontentNew);
            }
        }
        if(getcustom('restaurant_finance_notice_switch')){
            if($member['tel'] && $money < 0 && $member['is_receive_finance_sms']){
                $rs = \app\common\Sms::send($aid,$member['tel'],'tmpl_money_change',['money'=>$money,'sy_money'=>$after]);
            }
        }
         //变动通知
        if(getcustom('sms_temp_money_use')){
            if($member['tel'] && $money < 0){
                $rs = \app\common\Sms::send($aid,$member['tel'],'tmpl_money_use',['money'=>$money,'real_money'=>$money,'sy_money'=>$after]);
            }
        }
		if(getcustom('sms_money_score_change')){
			if($member['tel'] && $money < 0){
				$tmplcontent = ['year' => date('Y'),'month' => date('m'),'day' => date('d'),'time' => date('H:i'),'money' => $money,'score' => 0,'sy_money' => $after,'sy_score' => $member['score']];
				\app\common\Sms::send($aid,$member['tel'],'tmpl_scorechange',$tmplcontent);
			}
		}
        return ['status'=>1,'msg'=>''];
    }
    //加积分
    //@update 22-7-21 增加渠道
    //params 参数数组 如 'canminus'=>true 可以为负 
    public static function addscore($aid,$mid,$score,$remark,$channel='',$bid=0,$frommid=0,$addtotal=1,$params = []){
        if($score==0) return ;
        $score_weishu = 0;
        if(getcustom('score_weishu',$aid)){
            $score_weishu = getAdminSet($aid, 'score_weishu');
            $score = dd_money_format($score,$score_weishu);
        }
        if($score_weishu==0){
            $score = intval($score);
            if($score==0){
                return ;
            }
        }

        $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
        if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
        if(getcustom('andun_jiuxuan',$aid) && $member['levelid'] == 5){
            return ['status'=>0,'msg'=>'该等级不能获取积分'];
        }

        $canminus = false;//可以为负
        if($params && $params['canminus']){
            $canminus = true;
        }

        if(getcustom('yx_score_freeze',$aid)){
            $score_freeze_set = Db::name('score_freeze_set')->where('aid',$aid)->where('bid',0)->find();
            //如果积分冻结开启，且是增加积分，且不是释放的时候 加入冻结
            if($score_freeze_set['status'] ==1){
                if( $score > 0 && !$params['is_release']){
                    if(getcustom('yx_score_freeze_release') && mb_strpos($remark, '退款') !== false){
                        // 退款的不进冻结
                    }else{
                        return  self::addscorefree($aid,$mid,$score,$remark,$channel,$bid);
                    }
                }else{
                    if(mb_strpos($remark, '退款') !== false){
                        return  self::addscorefree($aid,$mid,$score,$remark,$channel,$bid);
                    }
                }
                
            }
        }

        $member['score'] = self::getscore($member);
        if($score < 0 && $member['score'] < $score*-1) {
            if($remark == '过期扣除'){
                $score = $member['score'] *-1;
            }else{
                if(!$canminus){
                    return ['status'=>0,'msg'=>t('积分').'不足'];
                }
            }
        }

        $updata = [];
        $after = $member['score'] + $score;
        $after = dd_money_format($after,$score_weishu);
        if($score_weishu==0){
            $after = intval($after);
        }
        $updata['score'] = $after;

        $totalscore = $member['totalscore']?$member['totalscore']:0;
        //如果已定时任务执行统计过累计积分，且积分大于0，则走累计积分
        if($member['iscountscore'] && $score > 0 && $addtotal==1){
            $totalscore = $totalscore + $score;
        }
        $updata['totalscore'] = $totalscore;

        if(getcustom('member_tag_age',$aid) && $score < 0){
            $updata['tag_age_score'] = $member['tag_age_score'] + $score;
            if(!$updata['tag_age_score'] || $updata['tag_age_score'] <= 0){
                $updata['tag_age_score'] = 0;
            }
        }
        if(getcustom('score_to_money_and_commission',$aid)){
            //积分转余额和佣金
            $field = 'score_to_money_and_commission,score_to_money_bili,score_to_money_ratio,score_to_commission_bili,score_to_commission_ratio';
            $set = getAdminSet($aid, $field);
            if($set['score_to_money_and_commission'] == 1){
                $moneyRatio = $set['score_to_money_bili'] / 100;
                $commissionRatio = $set['score_to_commission_bili'] / 100;
                $totalRatio = $moneyRatio + $commissionRatio;

                //换算比例
                $money = $score * $moneyRatio * $set['score_to_money_ratio'];
                $commission = $score * $commissionRatio * $set['score_to_commission_ratio'];

                if($money > 0){
                    self::addmoney($aid, $mid, $money, t('积分').'转'.t('余额'));
                }
                if($commission > 0){
                    self::addcommission($aid, $mid, 0, $commission, t('积分').'转'.t('佣金'));
                }

                //总比例大于100的时候结束
                if ($totalRatio >= 1) return ['status' => 1, 'msg' => ''];

                //计算剩余积分
                $remainingScore = $score * (1 - $totalRatio);
                $score = $remainingScore;
                if($score <= 0) return ['status' => 1,'msg' => ''];
                $updata['score'] = $member['score'] + $score;
                $updata['totalscore'] = $member['totalscore'] + $score;
            }

        }
        if(getcustom('w7moneyscore',$aid)) {
            $w7moneyscore = getAdminSet($aid, 'w7moneyscore');
            if($w7moneyscore == 1){
                return self::addw7moneyscore($aid,$member,1,$score,$remark);
            }else{
                Db::name('member')->where('aid',$aid)->where('id',$mid)->update($updata);
            }
        } else {
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update($updata);
        }

        $data = [];
        $data['aid'] = $aid;
        $data['bid'] = $bid;
        $data['mid'] = $mid;
        $data['score'] = $score;
        $data['after'] = $after;
        $data['createtime'] = time();
        $data['remark'] = $remark;
        $data['type'] = 1;
        $data['channel'] = $channel;
        $data['status'] = ($remark == '过期扣除') ? -1 : 0;
        $data['is_cancel'] = ($remark == '撤销操作') ? 1 : 0;
        if(getcustom('score_transfer',$aid) || getcustom('score_friend_transfer',$aid)) {
            $data['from_mid'] = $frommid;
        }
        if($params){
            if(getcustom('scoreshop_otheradmin_buy',$aid)){
                //其他平台兑换总平台扣除其他平记录扣除来源aid
                if($params['optaid']){
                    $data['optaid'] = $params['optaid'];
                }
            }
            if(getcustom('yx_cashback_expiration',$aid)){
                //增加有效时间
                if($params['expire_time'] && $params['expire_time']>0){
                    $data['expire_time'] = $params['expire_time'];
                }
            }
        }
        $data['uid'] = defined('uid') && !empty(uid)?uid:0;//记录操作员ID 2024.9.13增加
        Db::name('member_scorelog')->insert($data);
        Wechat::updatemembercard($aid,$mid,$remark);

        if($score < 0 && $remark != '撤销操作' && $remark != '过期扣除'){
            $score2 = $score*-1;
            $logsql = Db::name('member_scorelog')->where('aid',$aid)->where('mid',$mid)->where('score','>',0)
                ->where('status',0)->where('is_cancel',0);
            if(getcustom('yx_cashback_expiration')){
                //优先抵扣临时积分
                $logsql->orderRaw("IF(expire_time>0,0,1), IF(expire_time>0,expire_time,9999999999)");
            }
            $loglist = $logsql->order('createtime','asc')->select()->toArray();
            foreach ($loglist as $item){
                if($item['score'] - $item['used'] <= $score2){
                    Db::name('member_scorelog')->where('id',$item['id'])->update(['used'=>$item['score'],'status'=>1]);
                }else{
                    Db::name('member_scorelog')->where('id',$item['id'])->update(['used'=>$item['used']+$score2]);
                    break;
                }
                $score2 = $score2 - ($item['score'] - $item['used']);
            }
			//变动通知
			if(getcustom('sms_money_score_change')){
				if($member['tel']){
					$tmplcontent = ['year' => date('Y'),'month' => date('m'),'day' => date('d'),'time' => date('H:i'),'money' => 0,'score' => $score2,'sy_money' => $member['money'],'sy_score' => $after];
					\app\common\Sms::send($aid,$member['tel'],'tmpl_scorechange',$tmplcontent);
				}
			}
        }

        if(getcustom('business_selfscore',$aid) && $bid ==0){
            Db::name('admin')->where('id',$aid)->inc('score',-$score)->update();
            $data = [];
            $data['aid'] = $aid;
            $data['score'] = -$score;
            $data['after'] = Db::name('admin')->where('id',$aid)->value('score');
            $data['createtime'] = time();
            if($score > 0){
                $data['remark'] = '给用户'.$member['nickname'].'加'.t('积分');
            }else{
                $data['remark'] = '用户'.$member['nickname'].'花费'.t('积分');
            }
            Db::name('admin_scorelog')->insert($data);
        }

        if(getcustom('member_sync_xiaoe',$aid) && (strpos($remark, '小鹅通同步') === false)){//同步小鹅通
            $isadd = ($score < 0) ? 0 : 1;
            $xe_remark = '商城同步';
            if($remark){
                $xe_remark = '商城同步:'. $remark;
            }
            \app\custom\Xiaoe::updateScore($aid,$mid,$score,$xe_remark,$isadd);
        }

        if(getcustom('member_levelup_totalscore')){
            //根据累计积分升级
            if($score>0){
                self::uplv($aid,$mid);
            }

        }
        return ['status'=>1,'msg'=>''];
    }

    //加金豆
    public static function addgoldbean($aid,$mid,$gold_bean,$remark,$channel='',$bid=0,$params = []){
        if(getcustom('gold_bean')) {
            if ($gold_bean == 0) return;

            $member = Db::name('member')->where('aid', $aid)->where('id', $mid)->lock(true)->find();
            if (!$member) return ['status' => 0, 'msg' => t('会员') . '不存在'];

            $canminus = true;//可以为负

            if ($gold_bean < 0 && $member['gold_bean'] < $gold_bean * -1) {
                if ($remark == '过期扣除') {
                    $gold_bean = $member['score'] * -1;
                } else {
                    if (!$canminus) {
                        return ['status' => 0, 'msg' => t('金豆') . '不足'];
                    }
                }
            }

            $updata = [];
            $after = $member['gold_bean'] + $gold_bean;
            $updata['gold_bean'] = $after;

            $total_gold_bean = $member['total_gold_bean'] ? $member['gold_bean'] : 0;
            $updata['total_gold_bean'] = $total_gold_bean;
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update($updata);


            $data = [];
            $data['aid'] = $aid;
            $data['bid'] = $bid;
            $data['mid'] = $mid;
            $data['gold_bean'] = $gold_bean;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['type'] = 1;
            $data['channel'] = $channel;
            $data['status'] = ($remark == '过期扣除') ? -1 : 0;
            $data['is_cancel'] = ($remark == '撤销操作') ? 1 : 0;
            if ($params) {

            }
            $data['uid'] = defined('uid') && !empty(uid) ? uid : 0;//记录操作员ID 2024.9.13增加
            Db::name('member_gold_bean_log')->insert($data);
            Wechat::updatemembercard($aid, $mid, $remark);

            if ($gold_bean < 0 && $remark != '撤销操作' && $remark != '过期扣除') {
                $score2 = $gold_bean * -1;
                $loglist = Db::name('member_gold_bean_log')->where('aid', $aid)->where('mid', $mid)->where('gold_bean', '>', 0)
                    ->where('status', 0)->where('is_cancel', 0)->order('createtime', 'asc')->select()->toArray();
                foreach ($loglist as $item) {
                    if ($item['score'] - $item['used'] <= $score2) {
                        Db::name('member_gold_bean_log')->where('id', $item['id'])->update(['used' => $item['gold_bean'], 'status' => 1]);
                    } else {
                        Db::name('member_gold_bean_log')->where('id', $item['id'])->update(['used' => $item['used'] + $score2]);
                        break;
                    }
                    $score2 = $score2 - ($item['gold_bean'] - $item['used']);
                }
            }
            return ['status' => 1, 'msg' => ''];
        }
    }



    //积分过期
    public static function scoreExpire(){
        if(getcustom('score_expire') || getcustom('yx_cashback_expiration')){
            if(getcustom('score_expire')){
                $admin_setlist = Db::name('admin_set')->where('score_expire_status','=',1)->where('score_expire_days','>',0)->column('aid,score_expire_status,score_expire_days','aid');
            }
            if(getcustom('yx_cashback_expiration')){
                $admin_setlist = Db::name('admin_set')->column('aid');
            }
            $time = time();
            foreach($admin_setlist as $set){
                //查询有效期等于0，且过期的数据
                if(isset($set['score_expire_days']) && $set['score_expire_days']>0){
                    $scoreloglist = Db::name('member_scorelog')->where('aid',$set['aid'])->where('status',0)->where('is_cancel',0)->where('score','>',0)
                        ->where('createtime','<',$time - $set['score_expire_days'] * 86400)->whereRaw('expire_time is null or expire_time = 0')->select()->toArray();
                    foreach ($scoreloglist as $item){
                        Db::name('member_scorelog')->where('id',$item['id'])->update(['expire_time'=>$time,'status'=>-1]);
                        $expirScore = ($item['score']-$item['used']) * -1;//过期积分=获得积分-已用积分
                        self::addscore($item['aid'],$item['mid'],$expirScore,'过期扣除');
                    }
                }
                if(getcustom('yx_cashback_expiration')){
                    $scoreloglist2 = Db::name('member_scorelog')
                        ->where('aid', $set['aid'])
                        ->where('status', 0)
                        ->where('is_cancel', 0)
                        ->where('score', '>', 0)
                        ->where('expire_time', '>', 0)
                        ->where('expire_time', '<', $time)
                        ->select()
                        ->toArray();

                    foreach ($scoreloglist2 as $item2){
                        Db::name('member_scorelog')->where('id',$item2['id'])->update(['expire_time'=>$time,'status'=>-1]);
                        $expirScore = ($item2['score'] - $item2['used']) * -1;
                        self::addscore($item2['aid'], $item2['mid'], $expirScore, '过期扣除');
                    }
                }
            }
        }
    }
    
    //加提现积分
    public static function addscore_withdraw($aid,$mid,$score,$remark){
        if($score==0) return ;
        $score = intval($score);
        $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
        if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
        if($score < 0 && $member['score_withdraw'] < $score*-1) return ['status'=>0,'msg'=>t('积分').'不足'];

        $after = $member['score_withdraw'] + $score;
        Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['score_withdraw'=>$after]);

        $data = [];
        $data['aid'] = $aid;
        $data['mid'] = $mid;
        $data['score'] = $score;
        $data['after'] = $after;
        $data['createtime'] = time();
        $data['remark'] = $remark;
        $data['type'] = 2;
        Db::name('member_scorelog')->insert($data);
        return ['status'=>1,'msg'=>''];
    }
    //加佣金

    /**
     * @param $aid
     * @param $mid
     * @param $frommid
     * @param $commission
     * @param $remark
     * @param $addtotal
     * @param $fhtype 类型 枚举值 'unfrozen'解冻,'withdraw_back'提现退回,admin管理员修改
     * @param $levelid 订单支付之前的会员级别，不传使用会员当前级别，用于判断扶持金条件
     * @param $oldlogid 原记录id,member_fenhonglog.id
     * @return array|void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function addcommission($aid,$mid,$frommid=0,$commission=0,$remark='',$addtotal=1,$fhtype='',$levelid=0,$ispj=0,$oldlogid=0,$params=[]){
        if($commission==0) return ;
        $real_commission = $commission;
        $commission_service_fee = 0;
        $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();

        if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

        $set = getAdminSet($aid);
        $commission_weishu = 2;//佣金位数
        if(getcustom('fenhong_money_weishu',$aid)){
            $commission_weishu = $set['fenhong_money_weishu'];
        }
        if(getcustom('commission_service_fee',$aid)){
            if(!empty($set['commission_service_fee']) && $commission > 0 && !in_array($fhtype, ['unfrozen','withdraw_back','admin'])){
                //平台服务费
                $commission_service_fee = round($set['commission_service_fee'] * $commission / 100,2);
                $commission -= $commission_service_fee;
            }
        }

        if($commission > 0 && $set['commission2scorepercent'] > 0 && !in_array($fhtype, ['unfrozen','withdraw_back','admin'])){
            $oldcommission = $commission;
            $commission = round($commission * (1-$set['commission2scorepercent']*0.01),2);
            $score = $oldcommission - $commission;
            self::addscore($aid,$mid,$score,$remark);
        }

        if(getcustom('commission_xiaofei',$aid)){
            if($commission > 0 && !in_array($fhtype, ['unfrozen','withdraw_back'])){
                //佣金金冻结
                $frozen_levelids = explode(',',$set['xiaofei_levelids']);
                if(in_array(-1,$frozen_levelids) || in_array($member['levelid'],$frozen_levelids)){
                    if($set['xiaofei_percent'] > 0 && $set['xiaofei_percent'] <= 100){
                        $xiaofei_money = round($set['xiaofei_percent'] * $commission / 100,2);
                        $commission -= $xiaofei_money;
                        self::addXiaofei($aid,$mid,$frommid,$xiaofei_money,$remark);

                    }
                }
            }
        }
        // 等级限制 达到奖励上限不再发放任何佣金，0表示不限制
        if(getcustom('commission_max',$aid)){
            $m_level_com = Db::name('member_level')->where('id',$member['levelid'])->value('commission_max');
            if($m_level_com > 0){
                // totalcommission是字符型
                $m_total = floatval($member['totalcommission']);
                if($m_total >= $m_level_com){
                    return ['status'=>0,'msg'=>t('佣金').'已达上限！'];
                }
                $com = $m_level_com - $m_total;
                if($com <= $commission){
                    $commission = $com;
                }
            }
        }

        // 佣金上限限制 达到奖励上限不再发放任何佣金
        if(getcustom('member_commission_max',$aid)){
            $member_commission_max = floatval($member['commission_max']);
            if($set['member_commission_max'] && $commission>0){
//                $m_total = $member['totalcommission'];
//                if($m_total >= $member_commission_max){
//                    return ['status'=>0,'msg'=>t('佣金').'已达上限！'];
//                }
//                $com = $member_commission_max - $m_total;
//                if($com <= $commission){
//                    $commission = $com;
//                }
                if($member_commission_max <= $commission){
                    $commission = $member_commission_max;
                }
                if($commission<=0){
                    return ['status'=>0,'msg'=>t('佣金').'已达上限！'];
                }
            }
            if($fhtype!='admin'){
                $addtotal = 1;
            }
        }

        $totalcommission = $member['totalcommission'];

        //佣金发放到余额 0:关闭 1：开启
        $iscommission_send_money = 0;
        if(getcustom('commission_to_money',$aid)){
            //判断是否开启了佣金发放到余额功能，开启了则佣金数额发放到余额
            $commission_send_money   = getAdminSet($aid, 'commission_send_money');
            $iscommission_send_money = $commission_send_money?1:0;
            //兼容判断，判断佣金是否自动打款，不是则减少的佣金不走发放到余额步骤
            if($iscommission_send_money == 1){
                if($commission<0){
                    // if(strpos($remark,'后台修改：') !== 0 ){
                        $iscommission_send_money = 0;
                    // }
                    if($set['commission_autowithdraw'] && $remark == '佣金打款成功'){
                        $iscommission_send_money = 1;
                        $commission_autowithdraw_back  = 1;
                    }
                }
            }


            //开启有效则会员佣金不变
            if($iscommission_send_money){

                if(isset($commission_autowithdraw_back) && $commission_autowithdraw_back == 1){
                    $fa_yue = $commission ;
                    $after           = $member['commission'];
                    $addtotal = 0;
                }else{
                    $commission_send_money_bili   = getAdminSet($aid, 'commission_send_money_bili');
                    if($commission_send_money_bili >= 0){
                        if($commission_send_money_bili > 100){
                            $commission_send_money_bili = 100;
                        }
                        $fa_yue = dd_money_format($commission * $commission_send_money_bili * 0.01);
                        $commission -= $fa_yue;
                        $after           = $member['commission'] + $commission;
                        if($commission > 0 && $addtotal==1){
                            $totalcommission += $commission;
                        }
                    }

                    $has_log = 1;
                }
                $update_member   = ['totalcommission'=>$totalcommission,'commission'=>$after];
            }
        }

        // 佣金自动提现
        if(getcustom('commission_autowithdraw',$aid) &&  $iscommission_send_money == 0){
            $commission_autowithdraw = $set['commission_autowithdraw'];
            $iscommission_send_money = $commission_autowithdraw?1:0;
            if($iscommission_send_money  > 0){
                if($commission<0){
                    // if(strpos($remark,'后台修改：') !== 0 ){
                        $iscommission_send_money = 0;
                    // }
                    if($remark == '佣金打款成功'){
                        $iscommission_send_money = 1;
                    }
                }
                //开启有效则会员佣金不变
                if($iscommission_send_money){
                    $fa_yue = $commission;
                    $addtotal = 0;
                    $totalcommission = $member['totalcommission'];
                    $after           = $member['commission'];
                    $update_member   = ['totalcommission'=>$totalcommission,'commission'=>$after];
                }
            }
            
        }

        if(!$iscommission_send_money){
            $after = $member['commission'] + $commission;
             if($commission > 0 && $addtotal==1){
                $totalcommission += $commission;
             }
            $update_member = ['totalcommission'=>dd_money_format($totalcommission,$commission_weishu),'commission'=>dd_money_format($after,$commission_weishu)];
        }

        if(getcustom('commission_perc_to_score',$aid)){
            if($set['commission_perc_to_score']>0 && $commission>0){
                $scoreNum = round($set['commission_perc_to_score'] * $commission / 100,2);
                \app\common\Member::addscore($aid,$mid,$scoreNum,t('佣金').'到'.t('积分'));
            }
        }

        if(getcustom('commission_to_money',$aid) || getcustom('commission_autowithdraw',$aid)){
            //判断是否开启了佣金发放到余额功能，开启了则佣金数额发放到余额
            if($iscommission_send_money){
                if(strpos($remark,'后台修改：')==0){
                    $remark = str_replace('后台修改','后台修改佣金',$remark);
                }
                //佣金数额发放到余额
                if(!empty($fa_yue) && $fa_yue != 0){
                    $res = self::addmoney($aid,$mid,$fa_yue,$remark,$frommid,$fhtype);
                    if(!$res || $res['status'] != 1){
                        $msg = $res['msg']?$res['msg']:'操作失败';
                        return ['status'=>0,'msg'=>$msg];
                    } 
                }
                
            }
        }

        Db::name('member')->where('aid',$aid)->where('id',$mid)->update($update_member);

        if(!$iscommission_send_money || (isset($has_log) && $commission!=0)){
            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['frommid'] = $frommid;
            $data['commission'] = $commission;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            if($fhtype) $data['fhtype'] = $fhtype;
            $data['service_fee'] = $commission_service_fee > 0 ? $commission_service_fee : 0;
            $data['uid'] = defined('uid') && !empty(uid)?uid:0;//记录操作员ID 2024.9.13增加
            $data['fhid'] = $oldlogid;//记录来源分红数据id
            if($params){
                if(getcustom('yx_cashback_expiration')){
                    if($params['expire_time'] && $params['expire_time']>0){
                        $data['expire_time'] = $params['expire_time'];
                    }
                }
            }
            Db::name('member_commissionlog')->insert($data);

            if(getcustom('yx_cashback_expiration')){
                if($commission < 0 && $remark != '撤销操作' && $remark != '过期扣除'){
                    $commission2 = $commission*-1;
                    $loglist = Db::name('member_commissionlog')
                        ->where('aid',$aid)
                        ->where('mid',$mid)
                        ->where('commission','>',0)
                        ->where('status',0)
                        ->orderRaw("IF(expire_time>0,0,1), IF(expire_time>0,expire_time,9999999999)")
                        ->order('createtime', 'asc')
                        ->select()
                        ->toArray();
                    foreach ($loglist as $item){
                        if($item['commission'] - $item['used'] <= $commission2){
                            Db::name('member_commissionlog')->where('id',$item['id'])->update(['used'=>$item['commission'],'status'=>1]);
                        }else{
                            Db::name('member_commissionlog')->where('id',$item['id'])->update(['used'=>$item['used']+$commission2]);
                            break;
                        }
                        $commission2 = $commission2 - ($item['commission'] - $item['used']);
                    }
                }
            }
        }
        if(getcustom('member_commission_max',$aid)){
            if($commission>0 && $fhtype!='withdraw_back'){
                //减少会员佣金上限
                self::addcommissionmax($aid,$mid,-$commission,$remark,'',0,0);
            }
        }

        if(getcustom('commission_autowithdraw',$aid)){
            if(strpos($remark,'后台修改：')!==0){
                $commission_autowithdraw = $set['commission_autowithdraw'];
                if($commission_autowithdraw == 1){ //佣金自动打款
                    if(!empty($fa_yue) && $fa_yue > 0){
                        $rs = \app\common\Wxpay::transfers($aid,$mid,$fa_yue,'','',$remark);
                        if($rs && $rs['status']==1){ //打款成功
                            self::addcommission($aid,$mid,'',-$fa_yue,'佣金打款成功');
                        }else{
                            Log::write('自动打款失败--'.$fa_yue);
                            Log::write($rs);
                        }
                    }

                }
            }
        }

        if(getcustom('forcerebuy',$aid) && $commission > 0){
            $forcerebuyList = Db::name('forcerebuy')->where('aid',$aid)->where('type',0)->where('status',1)->where('commission','<=',$totalcommission)->where("find_in_set('-1',gettj) or find_in_set('".$member['levelid']."',gettj)")->select()->toArray();
            foreach($forcerebuyList as $forcerebuy){
                $orderwhere = [];
                $orderwhere[] = ['aid','=',$aid];
                $orderwhere[] = ['mid','=',$mid];
                $orderwhere[] = ['isfg','=',1];
                $orderwhere[] = ['status','in','1,2,3'];
                if($forcerebuy['fwtype'] == 1){
                    $orderwhere[] = ['cid','in',$forcerebuy['categoryids']];
                }elseif($forcerebuy['fwtype'] == 2){
                    $orderwhere[] = ['proid','in',$forcerebuy['productids']];
                }
                $totalprice = Db::name('shop_order_goods')->where($orderwhere)->sum('real_totalmoney');
                if($totalprice < $forcerebuy['price']){
                    if($forcerebuy['wfgtype'] == 0){
                        Db::name('member')->where('id', $mid)->update(['commission_isfreeze' => 1]);
                    }else{
                        Db::name('member')->where('id', $member['id'])->update(['levelid' => $forcerebuy['wfglvid'], 'levelendtime' => 0]);
                    }
                }
            }
        }

        /*佣金累计达到X元降级*/
        if(getcustom('member_level_down_commission',$aid)){
            $member = Db::name('member')->field('id,totalcommission,levelid,levelendtime,pid')->where('aid',$aid)->where('id',$mid)->find();
            $memberlevel =  Db::name('member_level')->field('id,down_level_totalcommission,down_level_id2,recovery_level_proid')->where('id',$member['levelid'])->find();
            if(!$member['isauto_down'] && $memberlevel['down_level_totalcommission']>0 && ($member['totalcommission']-$member['down_commission'])>=$memberlevel['down_level_totalcommission']){
                self::level_autodown_commission($aid,$member,$memberlevel['down_level_id2']);
            }
        }
        if(getcustom('yx_commission_to_lingqiantong',$aid)){
            if($commission > 0){
                $check = \app\custom\CommissionLingqiantong::checklingqiantongorder($aid,$mid,$commission,$remark);
                if($check['status'] == 1){
                    return $check;
                }
            }
        }

        return ['status'=>1,'msg'=>''];
    }

    //加冻结佣金
    public static function addXiaofei($aid,$mid,$frommid,$commission,$remark){
        if(getcustom('commission_xiaofei')){
            if($commission==0) return ;
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $after = $member['xiaofei_money'] + $commission;
            $update_member = ['xiaofei_money'=>$after];
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update($update_member);

            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['frommid'] = $frommid;
            $data['commission'] = $commission;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            Db::name('member_xiaofei_money_log')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }

    //佣金对碰提现积分
    public static function add_commission_withdraw_score($aid,$mid,$score,$remark,$from_id=0){
        if($score==0) return ;
        $score = intval($score);
        $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
        if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
        if($score < 0 && $member['commission_withdraw_score'] < $score*-1) return ['status'=>0,'msg'=>'提现积分不足'];

        $after = $member['commission_withdraw_score'] + $score;
        Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['commission_withdraw_score'=>$after]);

        $data = [];
        $data['aid'] = $aid;
        $data['mid'] = $mid;
        $data['score'] = $score;
        $data['after'] = $after;
        $data['createtime'] = time();
        $data['remark'] = $remark;
        $data['from_mid'] = $from_id;
        Db::name('member_commission_withdraw_scorelog')->insert($data);
        return ['status'=>1,'msg'=>''];
    }
    //获取余额
    public static function getmoney($member){
        if(!$member || !$member['id']) return '0.00';
        $member = db('member')->where(['id'=>$member['id']])->find();
        if(getcustom('w7moneyscore')) {
            static $w7moneyscore = -1;
            if($w7moneyscore == -1){
                $w7moneyscore = getAdminSet($member['aid'], 'w7moneyscore');
            }
            $w7uniacid = getAdminSet($member['aid'], 'w7uniacid');
//            Log::write([
//                'file' => __FILE__,
//                'line' => __LINE__,
//                '$w7uniacid' => $w7uniacid
//            ]);
            if($w7moneyscore == 1 && $w7uniacid){
                $fansinfo = Db::connect('w7')->table('ims_mc_mapping_fans')->where("uniacid='{$w7uniacid}' and (openid='{$member['mpopenid']}' or (unionid!='' && unionid is not null && unionid='{$member['unionid']}') or (openid!='' && openid is not null && openid='{$member['wxopenid']}'))")->find();
//                Log::write([
//                    'file' => __FILE__,
//                    'line' => __LINE__,
//                    '$fansinfo' => $fansinfo
//                ]);
                $uid = $fansinfo['uid'];
                $mcmember = Db::connect('w7')->table('ims_mc_members')->where(['uid'=>$uid])->find();
//                Log::write([
//                    'file' => __FILE__,
//                    'line' => __LINE__,
//                    '$uid' => $uid,
//                    '$mcmember' => $mcmember
//                ]);
                if(!$uid || !$mcmember) return '0.00';
                return $mcmember['credit2'];
            }
        }

        $money_weishu = 2;
        if(getcustom('member_money_weishu',$member['aid'])){
            $money_weishu = getAdminSet($member['aid'], 'member_money_weishu');
            $money_weishu = $money_weishu??2;
        }
        //取最小余额位数，防止五入超出最大值
        $tenpow = pow(10, $money_weishu);
        if($tenpow>0){
            $member['money'] = bcmul($member['money'],$tenpow,0)/$tenpow;
        }
        return $member['money'];
    }
    //获取积分
    public static function getscore($member){
        if(!$member || !$member['id']) return '0';
        $member = db('member')->where(['id'=>$member['id']])->find();

        if(getcustom('w7moneyscore')) {
            static $w7moneyscore = -1;
            if($w7moneyscore == -1){
                $w7moneyscore = getAdminSet($member['aid'], 'w7moneyscore');
            }
            $w7uniacid = getAdminSet($member['aid'], 'w7uniacid');
            if($w7moneyscore == 1 && $w7uniacid){
                $fansinfo = Db::connect('w7')->table('ims_mc_mapping_fans')->where("uniacid='{$w7uniacid}' and (openid='{$member['mpopenid']}' or (unionid!='' && unionid is not null && unionid='{$member['unionid']}') or (openid!='' && openid is not null && openid='{$member['wxopenid']}'))")->find();
                $uid = $fansinfo['uid'];
                $mcmember = Db::connect('w7')->table('ims_mc_members')->where(['uid'=>$uid])->find();
                if(!$uid || !$mcmember) return '0';
                return intval($mcmember['credit1']);
            }
        }

        return $member['score'];
    }

    public static function addw7moneyscore($aid,$member,$type,$money,$remark){
        $w7uniacid = getAdminSet($aid, 'w7uniacid');
        if(empty($w7uniacid)) {
            return ['status'=>0,'msg'=>'w7uniacid empty'];
        }
        $fansinfo = Db::connect('w7')->table('ims_mc_mapping_fans')->where("uniacid='{$w7uniacid}' and (openid='{$member['mpopenid']}' or (unionid!='' && unionid is not null && unionid='{$member['unionid']}') or (openid!='' && openid is not null && openid='{$member['wxopenid']}'))")->find();
//        \think\facade\Log::write([
//            'file' => __FILE__,
//            'line' => __LINE__,
//            '$member' => $member,
//            '$fansinfo' => $fansinfo,
//            'sql' =>  Db::connect('w7')->table('ims_mc_mapping_fans')->getLastSql()
//        ]);
        $openid = $member['mpopenid'];
        if(!$openid) $openid = $member['unionid'];
        if(!$openid) $openid = $member['wxopenid'];
        if(!$fansinfo){
            $rec = array();
            $rec['acid'] = $w7uniacid;
            $rec['uniacid'] = $w7uniacid;
            $rec['openid'] = '';//$openid
            $rec['nickname'] = $member['nickname'];
            $rec['unionid'] = $member['unionid'];
            $rec['follow'] = $member['subscribe'] ? 1 : 0;
            $rec['followtime'] = $member['subscribe_time'] ? $member['subscribe_time'] : $member['createtime'];
            $rec['tag'] = base64_encode(serialize([
                'openid'=>$openid,
                'nickname'=>$member['nickname'],
                'sex'=>$member['sex'],
                'province'=>$member['province'],
                'city'=>$member['city'],
                'country'=>$member['country'],
                'unionid'=>$member['unionid'],
                'subscribe'=>$member['subscribe'],
                'subscribe_time'=>$member['subscribe_time'],
            ]));
            $member2 = array();
            $member2['uniacid'] = $w7uniacid;
            $member2['email'] = md5($openid).'@we7.cc';
            $member2['salt'] = random(8);
            $default_groupid = Db::connect('w7')->table('ims_mc_groups')->where(['uniacid'=>$w7uniacid,'isdefault'=>1])->value('groupid');
            $member2['groupid'] = $default_groupid;
            $member2['createtime'] = time();
            $member2['nickname'] = $member['nickname'];
            $member2['avatar'] = $member['headimg'];
            $member2['nationality'] = $member['country'];
            $member2['resideprovince'] = $member['province'];
            $member2['residecity'] = $member['city'];
            $config = include(ROOT_PATH.'config.php');
            $member2['password'] = md5($openid . $member2['salt'] . $config['authkey']);
            $rec['uid'] = Db::connect('w7')->table('ims_mc_members')->insertGetId($member2);
            Db::connect('w7')->table('ims_mc_mapping_fans')->insertGetId($rec);
        }
        $fansinfo = Db::connect('w7')->table('ims_mc_mapping_fans')->where("uniacid='{$w7uniacid}' and (openid='{$member['mpopenid']}' or (unionid!='' && unionid is not null && unionid='{$member['unionid']}') or (openid!='' && openid is not null && openid='{$member['wxopenid']}'))")->find();
        $uid = $fansinfo['uid'];
        $mcmember = Db::connect('w7')->table('ims_mc_members')->where(['uid'=>$uid])->find();
        if($uid == 0 || !$mcmember){
            $member2 = array();
            $member2['uniacid'] = $w7uniacid;
            $member2['email'] = md5($openid).'@we7.cc';
            $member2['salt'] = random(8);
            $default_groupid = Db::connect('w7')->table('ims_mc_groups')->where(['uniacid'=>$w7uniacid,'isdefault'=>1])->value('groupid');
            $member2['groupid'] = $default_groupid;
            $member2['createtime'] = time();
            $member2['nickname'] = $member['nickname'];
            $member2['avatar'] = $member['headimg'];
            $member2['nationality'] = $member['country'];
            $member2['resideprovince'] = $member['province'];
            $member2['residecity'] = $member['city'];
            $config = include(ROOT_PATH.'config.php');
            $member2['password'] = md5($openid . $member2['salt'] . $config['authkey']);
            $uid = Db::connect('w7')->table('ims_mc_members')->insertGetId($member2);
            Db::connect('w7')->table('ims_mc_mapping_fans')->where(['fanid'=>$fansinfo['fanid']])->update(['uid'=>$uid]);
            $mcmember = Db::connect('w7')->table('ims_mc_members')->where(['uid'=>$uid])->find();
        }
        $after = $mcmember['credit'.$type] + $money;
        Db::connect('w7')->table('ims_mc_members')->where(['uid'=>$uid])->update(['credit'.$type=>$after]);
        $data = array(
            'uid' => $uid,
            'credittype' => 'credit'.$type,
            'uniacid' => $w7uniacid,
            'num' => $money,
            'createtime' => time(),
            'operator' => '',
            'module' => 'ddwx_shop',
            'clerk_id' => '',
            'store_id' => '',
            'clerk_type' => 1,
            'remark' => $remark,
            'real_uniacid' => $uid
        );
        Db::connect('w7')->table('ims_mc_credits_record')->insert($data);

        if($type == 2){
            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $member['id'];
            $data['money'] = $money;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            Db::name('member_moneylog')->insert($data);
            Db::name('member')->where(['aid'=>$aid,'id'=>$member['id']])->update(['money'=>$after]);
            Wechat::updatemembercard($aid,$member['id']);
        }else{
            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $member['id'];
            $data['score'] = $money;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            Db::name('member_scorelog')->insert($data);
            Db::name('member')->where(['aid'=>$aid,'id'=>$member['id']])->update(['score'=>$after]);
            Wechat::updatemembercard($aid,$member['id'],$remark);
        }

        return ['status'=>1,'msg'=>''];
    }
    //获取多少级以内的下级
    /**
     * @param $aid
     * @param $mid
     * @param $levelnum 层级
     * @param $levelid 指定等级id 可以逗号多个等级id
     * @param $with_origin 脱离后作为原上级的升级条件，0不包含 1包含
     * @param $with_new 脱离后作为新上级的升级条件，0不包含 1包含
     * @return array
     */
    public static function getdownmids($aid,$mid,$levelnum=0,$levelid=0,$with_origin = 0,$with_new = 1,$down_level_time=0){
        $downmids = [];
        if($levelid == 0){
            if($with_new)
                $memberlist = Db::name('member')->field('id,path')->where('aid',$aid)->where('find_in_set('.$mid.',path)')->where('createtime','>',$down_level_time)->select()->toArray();
            else
                $memberlist = Db::name('member')->field('id,path')->where('aid',$aid)->where('find_in_set('.$mid.',path)')->where(function ($query){
                    $query->whereNull('pid_origin')->whereOr('pid_origin','=',0);
                })->where('createtime','>',$down_level_time)->select()->toArray();
            //230909兼容原有回归会员 pid_origin=0的情况
            if($with_origin){
                $memberlistOrigin = Db::name('member')->field('id,path')->where('aid',$aid)->where('pid_origin',$mid)->where('createtime','>',$down_level_time)->select()->toArray();
            }
        }else{
            $levelid = str_replace('，',',',$levelid);
            if($with_new)
                $memberlist = Db::name('member')->field('id,path')->where('aid',$aid)->where('levelid','in',$levelid)->where('find_in_set('.$mid.',path)')->where('createtime','>',$down_level_time)->select()->toArray();
            else
                $memberlist = Db::name('member')->field('id,path')->where('aid',$aid)->where('levelid','in',$levelid)->where('find_in_set('.$mid.',path)')->where(function ($query){
                    $query->whereNull('pid_origin')->whereOr('pid_origin','=',0);
                })->where('createtime','>',$down_level_time)->select()->toArray();
            if (getcustom('plug_sanyang')) {
                $levelmids = Db::name('member_level_record')->where('aid', $aid)->where('levelid','in',$levelid)->column('mid');
                if(!empty($levelmids)) {
                    $levelmids = array_unique($levelmids);
                    $memberlist2 = Db::name('member')->field('id,path')->where('aid',$aid)->whereIn('id',$levelmids)->where('find_in_set('.$mid.',path)')->where('createtime','>',$down_level_time)->select()->toArray();
                    if(!empty($memberlist2)) {
                        $memberlist = array_merge($memberlist, $memberlist2);
                        $memberlist = array_unique($memberlist,SORT_REGULAR);
                    }
                }
            }
            if($with_origin){
                $memberlistOrigin = Db::name('member')->field('id,path')->where('aid',$aid)->where('levelid','in',$levelid)->where('pid_origin',$mid)->where('createtime','>',$down_level_time)->select()->toArray();
            }
        }
        foreach($memberlist as $member){
            if($levelnum == 0){
                $downmids[] = $member['id'];
            }else{
                $path = explode(',',$member['path']);
                $path = array_reverse($path);
                $key = array_search($mid,$path);
                if($key!==false && $key < $levelnum){
                    $downmids[] = $member['id'];
                }
            }
        }
        if($with_origin && $memberlistOrigin){
            foreach($memberlistOrigin as $member){
                $downmids[] = $member['id'];
            }
        }
        return $downmids;
    }

    //获取多少级以外的下级
    /**
     * @param $aid
     * @param $mid
     * @param $levelnum 层级
     * @param $levelid 指定等级id
     * @param $with_origin 脱离后作为原上级的升级条件，0不包含 1包含
     * @param $with_new 脱离后作为新上级的升级条件，0不包含 1包含
     * @param string $where 其他查询条件
     * @return array
     */
    public static function getdowntotalmids($aid,$mid,$levelnum=0,$levelid=0,$with_origin = 0,$with_new = 1,$where='1=1'){
        $downmids = [];
        if($levelid == 0){
            if($with_new){
                $memberlist = Db::name('member')->field('id,path')->where('aid',$aid)->where('find_in_set('.$mid.',path)')->where($where)->select()->toArray();
            } else{
                $memberlist = Db::name('member')->field('id,path')->where('aid',$aid)->where('find_in_set('.$mid.',path)')->where(function ($query){
                    $query->whereNull('pid_origin')->whereOr('pid_origin','=',0);
                })->where($where)->select()->toArray();
            }
            if($with_origin){
                $memberlistOrigin = Db::name('member')->field('id,path')->where('aid',$aid)->where('pid_origin',$mid)->where($where)->select()->toArray();
            }
        }else{
            $levelid = str_replace('，',',',$levelid);
            if($with_new)
                $memberlist = Db::name('member')->field('id,path')->where('aid',$aid)->where('levelid','in',$levelid)->where('find_in_set('.$mid.',path)')->where($where)->select()->toArray();
            else
                $memberlist = Db::name('member')->field('id,path')->where('aid',$aid)->where('levelid','in',$levelid)->where('find_in_set('.$mid.',path)')->where($where)->where(function ($query){
                    $query->whereNull('pid_origin')->whereOr('pid_origin','=',0);
                })->select()->toArray();
            if (getcustom('plug_sanyang')) {
                $levelmids = Db::name('member_level_record')->where('aid', $aid)->where('levelid','in',$levelid)->column('mid');
                if(!empty($levelmids)) {
                    $levelmids = array_unique($levelmids);
                    $memberlist2 = Db::name('member')->field('id,path')->where('aid',$aid)->whereIn('id',$levelmids)->where('find_in_set('.$mid.',path)')->select()->toArray();
                    if(!empty($memberlist2)) {
                        $memberlist = array_merge($memberlist, $memberlist2);
                        $memberlist = array_unique($memberlist,SORT_REGULAR);
                    }
                }
            }
            if($with_origin){
                $memberlistOrigin = Db::name('member')->field('id,path')->where('aid',$aid)->where('levelid','in',$levelid)->where('pid_origin',$mid)->where($where)->select()->toArray();
            }
        }
        foreach($memberlist as $member){
            if($levelnum == 0){
                $downmids[] = $member['id'];
            }else{
                $path = explode(',',$member['path']);
                $path = array_reverse($path);
                $key = array_search($mid,$path);
                if($key!==false && $key >= $levelnum){
                    $downmids[] = $member['id'];
                }
            }
        }
        if($with_origin && $memberlistOrigin){
            foreach($memberlistOrigin as $member){
                $downmids[] = $member['id'];
            }
        }
        return $downmids;
    }

    //获取多少级以内的下级 小区的(即除了人数最多的区的所有区)
    public static function getdownmids_xiao($aid,$mid,$levelnum=0,$levelid=0){
        $childList = Db::name('member')->field('id,path')->where('aid',$aid)->where('pid',$mid)->select()->toArray();

        $downmidsArr = [];
        foreach($childList as $cmember){
            $thisdownmids = self::getdownmids($aid,$cmember['id'],$levelnum,$levelid);
            if(!$thisdownmids){
                $thisdownmids = $cmember['id'];
            }else{
                $thisdownmids[] = $cmember['id'];
            }
            $downmidsArr[] = ['count'=>count($thisdownmids),'mids'=>$thisdownmids];
        }
        $counts = array_column($downmidsArr,'count');
        array_multisort($counts,SORT_DESC,$downmidsArr);

        $downmids = [];
        foreach($downmidsArr as $k=>$v){
            if($k > 0){
                $downmids = array_merge($downmids,$v['mids']);
            }
        }
        return $downmids;
    }

    //获取多少级以内的下级 去除业绩最高的一个
    public static function getdownmids_removemax($aid,$mid,$levelnum=0,$levelid=0){
        $childList = Db::name('member')->field('id,path')->where('aid',$aid)->where('pid',$mid)->select()->toArray();
        $downmidsArr = [];
        foreach($childList as $cmember){
            $thisdownmids = self::getdownmids($aid,$cmember['id'],$levelnum,$levelid);
            if(!$thisdownmids){
                $thisdownmids = [$cmember['id']];
            }else{
                $thisdownmids[] = $cmember['id'];
            }
            //\think\facade\Log::write($thisdownmids);
            $fxordermoney = 0 + Db::name('shop_order_goods')->where('status','in','1,2,3')->where('mid','in',$thisdownmids)->sum('real_totalmoney');
            $downmidsArr[] = ['count'=>count($thisdownmids),'mids'=>$thisdownmids,'fxordermoney'=>$fxordermoney];
        }
        //\think\facade\Log::write($downmidsArr);
        $counts = array_column($downmidsArr,'fxordermoney');
        array_multisort($counts,SORT_DESC,$downmidsArr);
        //\think\facade\Log::write($downmidsArr);

        $downmids = [];
        foreach($downmidsArr as $k=>$v){
            if($k > 0){
                $downmids = array_merge($downmids,$v['mids']);
            }
        }
        return $downmids;
    }
    //获取团队的会员id集合 团队中有和他平级或超过他等级的就跳出
    private static $mids = [];
    public static function getteammids($aid,$mid,$deep=999,$levelids=[],$mids=[],$thisdeep=0){
        if($thisdeep == 0){
            self::$mids = [];
        }
        $thisdeep = $thisdeep+1;
        if($thisdeep > $deep) return self::$mids;
        $where = [];
        $where[] = ['aid','=',$aid];
        $where[] = ['pid','=',$mid];
        if(!empty($levelids)){
            $where[] = ['levelid','in',$levelids];
        }
        $dowmids = Db::name('member')->where($where)->column('id');
        if($dowmids){
            foreach($dowmids as $downmid){
                if(!in_array($downmid,self::$mids)){
                    self::$mids[] = $downmid;
                    $down2mids = self::getteammids($aid,$downmid,$deep,$levelids,$mids,$thisdeep);
                }
            }
        }
        return self::$mids;
    }
    //每条线查找到 某一个等级就停，不再继续查询
    private static $mids2 = [];
    public static function getteammidsByStoplevelid($aid,$mid,$deep=999,$mids2=[],$stoplevelid=0,$thisdeep=0,$levelnum=0,$find_mid=0){
        if($thisdeep == 0){
            self::$mids2 = [];
        }
        $thisdeep = $thisdeep+1;
        if($thisdeep > $deep) return self::$mids;
        $where = [];
        $where[] = ['aid','=',$aid];
        $where[] = ['pid','=',$mid];
        $dowmids = Db::name('member')->where($where)->column('id,levelid,path');
        if($dowmids){
            foreach($dowmids as $downmid){
                if($levelnum > 0 && $find_mid){
                    $path = explode(',',$downmid['path']);
                    $path = array_reverse($path);
                    $key = array_search($find_mid,$path);
                    if($key!==false && $key < $levelnum){
                        self::getteammidsByStoplevelid($aid,$downmid['id'],$deep,$mids2,$stoplevelid,$thisdeep,$levelnum,$find_mid);
                        continue;
                    }
                }
                //如果等级和 停止等级一样
                if(!in_array($downmid['id'],self::$mids2)){
                    self::$mids2[] = $downmid['id'];
                    if($downmid['levelid'] ==$stoplevelid ){
                        continue;
                    }
                    self::getteammidsByStoplevelid($aid,$downmid['id'],$deep,$mids2,$stoplevelid,$thisdeep,$levelnum,$find_mid);
                }
            }
        }
        return self::$mids2;
    }

    /**
     * @param $aid
     * @param $path
     * @param $where
     * @param $sort true 由近到远；false 由远到近
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function getParentsByPath($aid,$path,$where=[],$sort=true)
    {
        if(empty($path)) return [];
        $parentList = Db::name('member')->where('aid',$aid)->where('id','in',$path)->where($where)
            ->order(Db::raw('field(id,'.$path.')'))->select()->toArray();
        if($parentList){
            if($sort) $parentList = array_reverse($parentList);
            return $parentList;
        }
        return [];
    }

    //加元宝
    public static function addyuanbao($aid,$mid,$yuanbao,$remark){
        if(getcustom('pay_yuanbao')){
            if($yuanbao==0) return ;
            $yuanbao = round($yuanbao,2);
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            if($yuanbao < 0 && $member['yuanbao'] < $yuanbao*-1) return ['status'=>0,'msg'=>t('元宝').'不足'];

            $after = $member['yuanbao'] + $yuanbao;
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['yuanbao'=>$after]);

            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['yuanbao'] = $yuanbao;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['type'] = 1;
            Db::name('member_yuanbaolog')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }
    //加其他余额
    public static function addOtherMoney($aid,$mid,$type,$money,$remark){
        if(getcustom('other_money')){
            if($money==0) return ;
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            if($type == 'money2'){
                $type_name = t('余额2');
                $log_type  = 2;
                if($money < 0 && $member['money2'] < $money*-1){
                    return ['status'=>0,'msg'=>$type_name.'不足'];
                }
                $after = $member['money2'] + $money;
                $up = Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['money2'=>$after]);
            }else if($type == 'money3'){
                $type_name = t('余额3');
                $log_type  = 3;
                if($money < 0 && $member['money3'] < $money*-1){
                    return ['status'=>0,'msg'=>$type_name.'不足'];
                }
                $after = $member['money3'] + $money;
                $up = Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['money3'=>$after]);
            }else if($type == 'money4'){
                $type_name = t('余额4');
                $log_type  = 4;
                if($money < 0 && $member['money4'] < $money*-1){
                    return ['status'=>0,'msg'=>$type_name.'不足'];
                }
                $after = $member['money4'] + $money;
                $up = Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['money4'=>$after]);
            }else if($type == 'money5'){
                $type_name = t('余额5');
                $log_type  = 5;
                if($money < 0 && $member['money5'] < $money*-1){
                    return ['status'=>0,'msg'=>$type_name.'不足'];
                }
                $after = $member['money5'] + $money;
                $up = Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['money5'=>$after]);
            }else if($type == 'frozen_money'){
                $type_name = t('冻结金额');
                $log_type  = 0;
                if($money < 0 && $member['frozen_money'] < $money*-1){
                    return ['status'=>0,'msg'=>$type_name.'不足'];
                }
                $after = $member['frozen_money'] + $money;
                $up = Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['frozen_money'=>$after]);
            }else{
                return ['status'=>0,'msg'=>'操作类型错误'];
            }

            if(!$up){
                return ['status'=>0,'msg'=>'操作失败'];
            }

            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['type']= $log_type;
            $data['money'] = $money;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            Db::name('member_othermoneylog')->insert($data);

            $tmplcontent = [];
            $tmplcontent['first'] = '您的'.$type_name.'发生变动，变动金额：'.$money;
            $tmplcontent['remark'] = '点击进入查看~';
            $tmplcontent['keyword1'] = date('Y-m-d H:i'); //变动时间
            $tmplcontent['keyword2'] = $remark;  //变动类型
            $tmplcontent['keyword3'] = (string) round($money,2);  //变动金额
            $tmplcontent['keyword4'] = (string) round($after,2);  //当前余额
            $tmplcontentNew = [];
            $tmplcontentNew['thing2'] = $remark;//消费项目
            $tmplcontentNew['amount3'] = round($money,2);//消费金额
            $tmplcontentNew['amount4'] = round($after,2);//卡内余额
            $tmplcontentNew['time6'] = date('Y-m-d H:i'); //变动时间
            $rs = \app\common\Wechat::sendtmpl($aid,$mid,'tmpl_moneychange',$tmplcontent,m_url('pages/my/usercenter', $aid),$tmplcontentNew);
            return ['status'=>1,'msg'=>''];
        }
    }


    /**
     * 验证支付密码
     * @param $member 会员信息
     * @param $paypwd 输入的支付密码
     */
    public static function checkPayPwd($member,$paypwd){
        //设置过MD5加密的
        if($member['paypwd_rand']){
            if($member['paypwd'] == md5($paypwd.$member['paypwd_rand'])){
                return true;
            }else{
                return false;
            }
        }else{
            //未设置过MD5加密的
            if($member['paypwd'] == $paypwd){
                //验证通过后更新密码为加密后的
                $rand_str = make_rand_code(2,4);
                $paypwd = md5($paypwd.$rand_str);
                Db::name('member')->where('id',$member['id'])->update(['paypwd_rand'=>$rand_str,'paypwd'=>$paypwd]);
                return true;
            }else{
                return false;
            }
        }
    }

    public static function createMemberCode($aid,$mid)
    {
        if(getcustom('member_code')){
            $set = Db::name('member_code_set')->where('aid',$aid)->find();
            if($set['status'] == 1)
            {
                $last = Db::name('member')->where('aid',$aid)->where('member_code','<>','')->order('member_code','desc')->limit(1)->value('member_code');
                if($last){
                    $member_code = $last + 1;
                }else{
                    $member_code = $set['no_start'];
                }
                $member_code_img = createqrcode($member_code,'',$aid);
                Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['member_code'=>$member_code,'member_code_img'=>$member_code_img]);
                return ['status'=>1,'member_code'=>$member_code,'member_code_img'=>$member_code_img];
            }
            return ['status'=>0];
        }
    }

    /**
     * 自动降级
     */
    public function checkDownLevelCon($member,$level_data){
        //查询的是级别到期的会员，所以默认是需要降级
        $is_down = 1;
        $desc = '级别到期';
        if(getcustom('level_auto_down')){
            $date_start = $member['levelstarttime'];
            $date_end = $member['levelendtime'];
            //查询直推人数
            if($level_data['down_level_tjr']>0){
                $able_level_sort = Db::name('member_level')->where('id',$level_data['tjr_level_id'])->value('sort');
                $map = [];
                $map[] = ['sort','>=',$able_level_sort];
                $map[] = ['aid','=',$member['aid']];
                $able_level_ids = Db::name('member_level')->where($map)->column('id');
                $map = [];
                $map[] = ['pid','=',$member['id']];
                $map[] = ['createtime','between',[$date_start,$date_end]];
                $map[] = ['levelid','in',$able_level_ids];
                $tjnum = Db::name('member')->where($map)->count();

                if($tjnum<$level_data['down_level_tjr']){
                    $is_down = 1;
                    $desc = '直推人数'.$tjnum.',未达到'.$level_data['down_level_tjr'];
                }else{
                    $is_down = 0;
                    $desc = '直推人数'.$tjnum.'>='.$level_data['down_level_tjr'];
                }
            }
            //直推人数达到了，检测团队业绩
            if($is_down==0 && $level_data['down_level_teamyeji']>0){
                //团队业绩
                $yejiwhere = [];
                $yejiwhere[] = ['status','in','1,2,3'];
                $yejiwhere[] = ['createtime','between',[$date_start,$date_end]];
                $downmids = self::getteammids($member['aid'],$member['id']);
                $teamyeji = Db::name('shop_order_goods')->where('aid',$member['aid'])->where('mid','in',$downmids)->where($yejiwhere)->sum('real_totalmoney');
                if($teamyeji<$level_data['down_level_teamyeji']){
                    $is_down = 1;
                    $desc = '团队业绩'.$teamyeji.',未达到'.$level_data['down_level_teamyeji'];
                }else{
                    $is_down = 0;
                    $desc = '团队业绩'.$teamyeji.'>='.$level_data['down_level_teamyeji'];
                }
            }
        }
        if(getcustom('level_auto_down_xiaofei')){
            //消费考核
            if($level_data['down_level_xiaofei_num']>0){
                $date_start = $member['levelstarttime'];
                $date_end = $member['levelendtime'];
                $shop_order_xiaofei = Db::name('shop_order_goods')
                    ->where('mid',$member['id'])
                    ->where('status','in',[1,2,3])
                    ->where('createtime','between',[$date_start,$date_end])
                    ->sum('real_totalmoney');
                $maidan_xiaofei = Db::name('maidan_order')
                    ->where('mid',$member['id'])
                    ->where('status','=',1)
                    ->where('createtime','between',[$date_start,$date_end])
                    ->sum('paymoney');
                $total_xiaofei = bcadd($shop_order_xiaofei,$maidan_xiaofei,2);
                if($total_xiaofei<$level_data['down_level_xiaofei_num']){
                    $is_down = 1;
                    $desc = '消费金额'.$total_xiaofei.'未满足条件'.$level_data['down_level_xiaofei_num'];
                }else{
                    $is_down = 0;
                    $desc = '消费金额'.$total_xiaofei.'>='.$level_data['down_level_xiaofei_num'];
                }
            }
        }
        return ['is_down'=>$is_down,'desc'=>$desc];
    }

    //信用额度钱包
    public static function addOverdraftMoney($aid,$mid,$money,$remark){
        if(getcustom('member_overdraft_money')) {
            if ($money == 0) return;
            $member = Db::name('member')->where('aid', $aid)->where('id', $mid)->lock(true)->find();
            if (!$member) return ['status' => 0, 'msg' => t('会员') . '不存在'];
            $after = $member['overdraft_money'] + $money;
            Db::name('member')->where('aid', $aid)->where('id', $mid)->update(['overdraft_money' => $after]);
            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['money'] = $money;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            Db::name('member_overdraft_moneylog')->insert($data);
            self::uplv($aid, $mid);
            Wechat::updatemembercard($aid, $mid);

            $tmplcontent = [];
            $tmplcontent['first'] = '您的'.t('信用额度').'发生变动，变动金额：' . $money;
            $tmplcontent['remark'] = '点击进入查看~';
            $tmplcontent['keyword1'] = date('Y-m-d H:i'); //变动时间
            $tmplcontent['keyword2'] = $remark;  //变动类型
            $tmplcontent['keyword3'] = (string)round($money, 2);  //变动金额
            $tmplcontent['keyword4'] = (string)round($after, 2);  //当前余额
            $tmplcontentNew = [];
            $tmplcontentNew['thing2'] = $remark;//消费项目
            $tmplcontentNew['amount3'] = round($money, 2);//消费金额
            $tmplcontentNew['amount4'] = round($after, 2);//卡内余额
            $tmplcontentNew['time6'] = date('Y-m-d H:i'); //变动时间
            $rs = \app\common\Wechat::sendtmpl($aid, $mid, 'tmpl_moneychange', $tmplcontent, m_url('pages/my/usercenter', $aid), $tmplcontentNew);
            return ['status' => 1, 'msg' => ''];
        }
        return ['status' => 0, 'msg' => 'failed'];
    }
    
    //线下优惠券直接升级 $member=》 领取的会员
    public static function xianxiaUpLevel($member,$persendnum,$form_mid=0){
        if(getcustom('coupon_xianxia_buy')){
            //1.根据优惠券数量进行升级 2.发放奖励
            $aid = $member['aid'];
            $newlv = $now_level = Db::name('member_level')->where('aid',$aid)->where('id',$member['levelid'])->find();
            $lvlist = Db::name('member_level')->where('aid',$aid)->where('cid', 0)->where('sort','>',$now_level['sort'])->order('sort,id')->select()->toArray();
            $isup = false;
            foreach($lvlist as $lv){
                //如果下个等级的优惠券数量  =  当前转入的数量 就进行升级
                if($persendnum >=$lv['up_get_couponnum'] && $lv['up_get_couponnum']>0){
                    $newlv =  $lv;
                    $isup = true;
                }
            }
            if($isup){
                if ($newlv['yxqdate'] > 0) {
                    $levelendtime = strtotime(date('Y-m-d')) + 86400 + 86400 * $newlv['yxqdate'];
                } else {
                    $levelendtime = 0;
                }
                //判断是否是升级到最高等级 且判断是直接升级
                $next_level = Db::name('member_level')->where('aid',$aid)->where('sort','>',$newlv['sort'])->order('sort asc')->find();
                //升级记录 
                $level_record = Db::name('member_levelup_order')->where('aid',$aid)->where('mid',$member['id'])->find();
                $is_zt_up = 0;
                if(!$next_level && !$level_record){
                     $is_zt_up = 1;
                }
                $order = [
                    'aid' => $aid,
                    'mid' => $member['id'],
                    'from_mid' => $form_mid,
                    'pid' => $member['pid'],
                    'levelid' => $newlv['id'],
                    'title' => '续费延期',
                    'totalprice' => 0,
                    'createtime' => time(),
                    'levelup_time' => time(),
                    'beforelevelid' => $now_level['id'],
                    'form0' => '类型^_^购买优惠券升级',
                    'platform' => platform,
                    'status' => 2
                ];
                Db::name('member_levelup_order')->insert($order);
                Db::name('member')->where('id',$member['id'])->update(['levelid' => $newlv['id'],'levelendtime' => $levelendtime]);
                if($member['pid']){
                    \app\common\Member::uplv($aid,$member['pid']);
                }
                //直推发放奖励                   
                if($newlv['up_give_parent_money'] > 0 && $member['pid'] && ($is_zt_up==1 || $next_level)) {
                    \app\common\Member::addcommission($aid, $member['pid'], $member['id'], $newlv['up_give_parent_money'], '直推奖');
                }
            }
            //发放每组优惠券奖励 推荐人链中 父级的最近团购和分公司
            $parent = Db::name('member')->where('aid',$aid)->field('id,levelid,path')->where('id',$member['pid'])->find();
            //查询关系链
            $path  =$parent['path'].','.$parent['id'];
            $parent_list = Db::name('member')->where('aid',$aid)->where('id','in',$path)->field('id,levelid')->select()->toArray();
            $parent_list = array_reverse($parent_list);
           
            //发放排序
            $sort = Db::name('member_level')->where('aid',$aid)->where('sort','>',$newlv['sort'])->order('sort asc')->where('isdefault','=',0)->column('id');
            if($newlv['xianxia_coupon_vip_tj'] && $member['pid']){
                $xianxia_coupon_tj  = json_decode($newlv['xianxia_coupon_vip_tj'],true);
                $jl_data = $xianxia_coupon_tj[$parent['levelid']]; 
                if($jl_data){
                    //循环关系链的父级的等级 是否有和设置中levelid 相同，相同  取出 佣金
                    $have_level = [];//已送佣金的等级，直送最近的，防止重复
                    foreach($parent_list as $key=>$val){
                        $nowlevelid =  $val['levelid'];
                        if($jl_data[$nowlevelid] && !in_array($nowlevelid,$have_level)){
                            $have_level[] = $nowlevelid;
                            $money = $jl_data[$val['levelid']];
                            $commission_money =  dd_money_format($money*  $persendnum);
                            if($commission_money > 0) {
                                $p_levelname =Db::name('member_level')->where('id',$val['levelid'])->value('name');
                                $remark = '团队'.$p_levelname.'('.$val['id'].')推荐'.$newlv['name'].'('.$member['id'].')奖励';
                                $give_mid = self::getXianxiaSortMid($parent_list,$sort);
                                if($give_mid ==0){
                                    \app\common\Member::addcommission($aid, $val['id'], $member['id'], $commission_money, $remark);
                                }else{
                                    self::addXianxiaCommissionLog($aid, $val['id'], $give_mid, $member['id'],$commission_money,$persendnum, $remark);
                                }
                            }
                        }
                    }
                }
            }
            
            $form_member = Db::name('member')->where('aid',$aid)->where('id',$form_mid)->find();
            $form_level = Db::name('member_level')->where('aid',$aid)->where('id',$form_member['levelid'])->find();
         
            if($form_level['xianxia_full'] && $form_member){
                $xianxia_full = json_decode($form_level['xianxia_full'],true);
                if($xianxia_full['levelid'] ==$form_member['levelid']){//推荐人的ID  = 设置的ID
                    $coupon_send = 0+Db::name('coupon_send')->where('aid',$aid)->where('from_mid',$form_member['id'])->count();
                    if($xianxia_full['num'] && $coupon_send > $xianxia_full['num']){
                        $commission_money =  dd_money_format($xianxia_full['money']*  $persendnum);
                        if($commission_money > 0){
                            \app\common\Member::addcommission($aid, $form_member['id'], $member['id'], $commission_money, '发券满'.$xianxia_full['num'].'组奖励');
                        }
                      
                    }
                } 
                
            }
        }
    }
    //线下优惠券 佣金应该谁发放
    public static function getXianxiaSortMid($parent_list,$sort){
        if(getcustom('coupon_xianxia_buy')) {
            $mid = 0;
            if($sort){
                foreach ($parent_list as $key=>$parent) {
                    if (in_array($parent['levelid'],$sort) && $key>0) {
                        $mid = $parent['id'];
                        break;
                    }
                }
            }
            return $mid;
        }
    }
    //添加线下优惠券 发放记录
    public static function addXianxiaCommissionLog($aid,$tomid,$give_mid,$frommid,$commission,$num,$remark=''){
        if(getcustom('coupon_xianxia_buy')) {
            $insert = [
                'aid' => $aid,
                'mid' => $give_mid,
                'tomid' => $tomid,
                'frommid' => $frommid,
                'commission' => $commission,
                'status' => 0,
                'remark' => $remark,
                'num' => $num,
                'createtime' => time()
            ];
            Db::name('xianxia_commission_log')->insert($insert);
        }
    }
    public static function xianxiaYeji($aid,$member,$yeji_reward_data,$month_start='',$month_end=''){
        //直推会员的支付金额
        $mids = Db::name('member')->where('aid',$aid)->where('pid',$member['id'])->column('id');
        $owhere = [];
        if($month_start && $month_end){
            $owhere[] = ['paytime','between',[$month_start,$month_end]];
        }
        $total_order_yeji =0+ Db::name('shop_order')->where('aid',$aid)->where('mid','in',$mids)->where('status','in',[1,2,3])->where($owhere)->sum('totalprice');
        //该用户转发的 =》 接收的用户的 等级 对应的商品的 会员价格，就是业绩
        $swhere = [];
        if($month_start && $month_end){
            $swhere[] = ['send_time','between',[$month_start,$month_end]];
        }
        $total_coupon_yeji = 0;   //(销售额)
        $my_total_coupon_yeji = 0;//按照自己的价格的销售额
        $sendcount = 0; //销售数量
        $shouyi = 0;    //收益额
        $coupon_send = Db::name('coupon_send')->where('aid',$aid)->where('from_mid',$member['id'])->where($swhere)->select()->toArray();
        foreach($coupon_send as $send){
            $total_coupon_yeji += $send['coupon_yeji'];
            $my_total_coupon_yeji += $send['from_coupon_yeji'];
            $shouyi +=$send['shouyi'];
            $sendcount++;
        }
        
        $total_yeji = dd_money_format($total_coupon_yeji + $total_order_yeji); //销售额 + 支付金额 = 总业绩
        $rewardkey = -1;
        foreach ($yeji_reward_data as $key => $reward){
            if($total_yeji >$reward['limit']){
                $rewardkey = $key;
            }
        }
        $get_commission = 0; //业绩奖励 
        if($yeji_reward_data[$rewardkey]){
            $get_commission = dd_money_format($yeji_reward_data[$rewardkey]['reward']/100 * $total_yeji);
        }
        
        
        //自己使用的也算
         $myuselist = Db::name('coupon_record')->alias('cr')
             ->join('coupon c','c.id = cr.couponid')
             ->where('cr.aid',$aid)->where('cr.mid',$member['id'])->where('cr.is_xianxia_buy',1)->where('status',1)->where('cr.from_mid','null')
             ->field('cr.*,c.productids')
             ->select()->toArray();
         $myuseryeji = 0;
        $myusecount = 0;
        foreach($myuselist as $record){
            $product_id =   explode(',',$record['productids']);
            $product = Db::name('shop_product')->where('aid',$aid)->where('id',$product_id[0])->find();
            if($product['lvprice']==1){
                $lvprice_data = json_decode($product['lvprice_data'],true);
                $myuseryeji += $lvprice_data[$member['levelid']];
            }else{
                $myuseryeji +=$product['sell_price'];
            }
            $myusecount++;
        }
        $total_coupon_yeji = $total_coupon_yeji + $myuseryeji;     
             
    
        //购买总数
        //目前我的优惠券数量
        $mycount =0+ Db::name('coupon_record')->where('aid',$aid)->where('mid',$member['id'])->where('is_xianxia_buy',1)->where('status',0)->count();
        
        //已发放下去的 （销售数）
        $mytoalcount =0+ Db::name('coupon_record')->where('aid',$aid)->where('mid',$member['id'])->where('is_xianxia_buy',1)->count();
        $total_count = $mytoalcount + $sendcount;
        $return =  [
            'totalyeji' => $total_yeji,//总业绩
            'order_yeji'  => $total_order_yeji,
            'coupon_yeji' => dd_money_format($total_coupon_yeji), //销售额，只出售优惠券额度
            'commission' => $get_commission,// 业绩奖励
            'shouyi' => $shouyi,          //收益额
            'mycount' => $mycount,        //目前剩余数量
            'sendcount' =>$sendcount + $myusecount,    //销售数
            'totalcount' => $total_count //总购买数
        ];
        return $return;
    }
    public function level_autodown_commission($aid,$member,$newlevelid){
        if(getcustom('member_level_down_commission')){
            $level_data = Db::name('member_level')->where('id',$newlevelid)->find();
            //var_dump($level_data);die;
            $data_u = [];
            $data_u['levelid'] = $newlevelid;
            if($level_data['yxqdate']>0){
                $data_u['levelendtime'] = $member['levelendtime']+86400 * $level_data['yxqdate'];
            }else{
                $data_u['levelendtime'] = 0;
            }
            $data_u['isauto_down']=1;
            $data_u['up_levelid']=$member['levelid'];
            $data_u['down_commission'] = $member['down_commission']+$member['totalcommission'];
            Db::name('member')->where('id', $member['id'])->update($data_u);
            
            //降级记录
            $order = [
                'aid' => $aid,
                'mid' => $member['id'],
                'from_mid' => $member['id'],
                'pid'=>$member['pid'],
                'levelid' => $newlevelid,
                'title' => '自动降级',
                'totalprice' => 0,
                'createtime' => time(),
                'levelup_time' => time(),
                'beforelevelid' => $member['levelid'],
                'form0' => '类型^_^' .'自动降级',
                'platform' => '',
                'status' => 2,
            ];
            Db::name('member_levelup_order')->insert($order);
        }
    }
    public function recovery_level($aid,$member){
        if(getcustom('member_level_down_commission')){
            $level_data = Db::name('member_level')->where('id',$member['up_levelid'])->find();
            $data_u = [];
            $data_u['levelid'] = $member['up_levelid'];
            if($level_data['yxqdate']>0){
                $data_u['levelendtime'] = $member['levelendtime']+86400 * $level_data['yxqdate'];
            }else{
                $data_u['levelendtime'] = 0;
            }
            $data_u['isauto_down'] = 0;
            $data_u['up_levelid'] = 0;
            Db::name('member')->where('id', $member['id'])->update($data_u);
            //升级记录
            $order = [
                'aid' => $member['aid'],
                'mid' => $member['id'],
                'from_mid' => $member['id'],
                'pid'=>$member['pid'],
                'levelid' =>  $member['levelid'],
                'title' => '自动升级',
                'totalprice' => 0,
                'createtime' => time(),
                'levelup_time' => time(),
                'beforelevelid' => $level_data['id'],
                'form0' => '类型^_^' .'恢复等级',
                'platform' => '',
                'status' => 2,
            ];
            Db::name('member_levelup_order')->insert($order);
        }
    }

    //分销补贴按期发放
    public static function commission_butie($aid,$ids=[]){
        //查询所有待发放补贴
        $now_time = time();
        if($ids){
            $lists = Db::name('member_commission_butie')->where('aid',$aid)->where('status',0)->whereIn('id',$ids)->select()->toArray();
        }else{
            $lists = Db::name('member_commission_butie')->where('aid',$aid)->where('status',0)->where('next_send_time','<=',$now_time)->select()->toArray();
        }
        if(!$lists){
            return true;
        }
        foreach($lists as $v){
            $can_send = 0;
            if($v['send_circle']==0){
                $can_send = 1;
            }else if($now_time>$v['next_send_time']){
                $can_send = 1;
            }
            if(!$can_send){
                continue;
            }
            $send_bonus = bcdiv($v['commission'],$v['fx_butie_circle'],2);
            //发放补贴
            $send_circle = $v['send_circle'] + 1;
            if($send_circle>=$v['fx_butie_circle']){
                //最后一期发放剩余所有的
                $send_bonus = $v['remain'];
            }
            $remark = '订单'.$v['orderid'].'产生的'.t('分销补贴',$aid).'第'.$send_circle.'期发放';
            \app\common\Member::addcommission($aid,$v['mid'],$v['frommid'],$send_bonus,$remark,1,'commission_butie');
            //更新记录
            $data_u = [];
            $data_u['have_send'] = bcadd($v['have_send'],$send_bonus,2);
            $data_u['remain'] = bcsub($v['commission'],$data_u['have_send'],2);
            $data_u['send_circle'] = $send_circle;
            if($send_circle>=$v['fx_butie_circle'] || $data_u['remain']<=0){
                $data_u['status'] = 1;
            }
            //判断下一次发放时间
            if($v['fx_butie_type']==1){
                //按周
                $send_day = $v['fx_butie_send_week'];
                $s_time = strtotime('+1 week last monday');
                $send_time = $s_time+$send_day*86400-86400;
            }else{
                //按月
                $s_time = strtotime(date('Y-m-t 23:59:59'))+86400;
                $t = date('t',$s_time);
                $send_day = $v['fx_butie_send_day'];
                if($t<$send_day){
                    //有可能设置31号，但是本月只到30号，取本月最后一天
                    $send_day = $t;
                }
                $send_time = strtotime(date('Y-m-'.$send_day,$s_time));
            }
            $data_u['next_send_time'] = $send_time;
            Db::name('member_commission_butie')->where('id',$v['id'])->update($data_u);
            //插入发放明细
            $data_log = [];
            $data_log['aid'] = $aid;
            $data_log['mid'] = $v['mid'];
            $data_log['pid'] = $v['id'];
            $data_log['send_num'] = $send_bonus;
            $data_log['send_circle'] = $send_circle;
            $data_log['send_time'] = time();
            Db::name('member_commission_butie_log')->insert($data_log);
        }
        return true;
    }

    public static function membercard_jiangli($aid,$mid,$membercard){
        if(getcustom('membercard_custom')){
            if($membercard['givemoney']>0){
                \app\common\Member::addmoney($aid,$mid,$membercard['givemoney'],'会员卡开卡赠送');
            }
            if($membercard['givescore']>0){
                \app\common\Member::addscore($aid,$mid,$membercard['givescore'],'会员卡开卡赠送');
            }
            if($membercard['coupon_ids']){
                $coupon_ids = explode(',',$membercard['coupon_ids']);
                $couponids = '';
                foreach ($coupon_ids as $couponid){
                    //查看是否发放完成 本次活动优惠券已派送完毕
                    $coupon = Db::name('coupon')->where('aid',$aid)->where('id',$couponid)->find();
                    if($coupon['stock']<=0){
                        $couponids.= $couponid;
                        continue;
                    }
                    \app\common\Coupon::send($aid,$mid,$couponid);
                }
            }
            //查询推荐人
            $member = Db::name('member')->field('id,pid,nickname,headimg')->where('id',$mid)->find();
            //赠送上级
            if($member['pid']){
                $pmember = Db::name('member')->where('id',$member['pid'])->find();
                if($pmember){
                    $share = Db::name('membercard_sharelog')->where('aid',$aid)->where('mid',$mid)->where('pid',$member['pid'])->where('card_id',$membercard['card_id'])->find();
                    if(!$share){

                        if($membercard['parent_givemoney']>0){
                            \app\common\Member::addmoney($aid,$member['pid'],$membercard['parent_givemoney'],'推荐开卡赠送');
                        }
                        if($membercard['parent_givescore']>0){
                            \app\common\Member::addscore($aid,$member['pid'],$membercard['parent_givescore'],'推荐开卡赠送');
                        }
                        if($membercard['parent_coupon_ids']){
                            $coupon_ids = explode(',',$membercard['parent_coupon_ids']);
                            $couponids = '';
                            $count = 0;
                            foreach ($coupon_ids as $couponid){
                                //查看是否发放完成 本次活动优惠券已派送完毕
                                $coupon = Db::name('coupon')->where('aid',$aid)->where('id',$couponid)->find();
                                if($coupon['stock']<=0){
                                    $couponids.= $couponid;
                                    continue;
                                }
                                $count++;
                                \app\common\Coupon::send($aid,$member['pid'],$couponid);
                            }
                        }
                        $record = Db::name('membercard_record')->where('aid',$aid)->where('mid',$member['pid'])->where('card_id',$membercard['card_id'])->find();
                        $data = [];
                        $data['totalmoney'] = $record['totalmoney']+$membercard['parent_givemoney'];
                        $data['totalscore'] = $record['totalscore']+$membercard['parent_givescore'];
                        $data['totalcoupon'] = $record['totalcoupon']+$count;
                        Db::name('membercard_record')->where('aid',$aid)->where('mid',$member['pid'])->where('card_id',$membercard['card_id'])->update($data);
                        $log = [];
                        $log['aid'] = $aid;
                        $log['mid'] = $mid;
                        $log['record_id'] = $record['id'];
                        $log['createtime'] = time();
                        $log['title'] = $membercard['title'];
                        $log['givemoney'] = $membercard['givemoney'];
                        $log['givescore'] = $membercard['givescore'];
                        $log['give_couponids'] = $membercard['coupon_ids'];
                        $log['pid'] = $member['pid'];
                        if($member['pid']>0){
                            $log['parent_givemoney'] = $membercard['parent_givemoney'];
                            $log['parent_givescore'] = $membercard['parent_givescore'];
                            $log['parent_couponids'] = $membercard['parent_coupon_ids'];
                            $log['card_id'] = $membercard['card_id'];
                        }
                        $log['nickname'] = $member['nickname'];
                        $log['headimg'] = $member['headimg'];
                        Db::name('membercard_sharelog')->insert($log);
                    }
                }
            }
        }
    }

    //增加会员佣金上限
    //$in_type 1平台修改 0自己获得
    public static function addcommissionmax($aid,$mid,$value,$remark,$channel='',$orderid=0,$in_type=0){
        $add_commission_max = getcustom('add_commission_max',$aid)?:0;
        if(getcustom('member_commission_max')){
            if($value==0) return ;
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            if($value < 0 && $member['commission_max'] < $value*-1) return ['status'=>0,'msg'=>t('佣金上限').'不足'];

            $after = $member['commission_max'] + $value;
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['commission_max'=>$after]);

            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['value'] = $value;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['channel'] = $channel;
            $data['orderid'] = $orderid;
            if($add_commission_max){
                $data['in_type'] = $in_type?:0;
                if($value>0){
                    //增加佣金上限时根据选择的类型
                    if($in_type==1){
                        Db::name('member')->where('aid',$aid)->where('id',$mid)->inc('commission_max_plate',$value)->update();
                    }else{
                        Db::name('member')->where('aid',$aid)->where('id',$mid)->inc('commission_max_self',$value)->update();
                    }
                }else{
                    //减少佣金上限时优先减会员自己的佣金上限
                    $abs_value = abs($value);
                    $dec_self = $abs_value;
                    $dec_plate = 0;
                    if($abs_value>$member['commission_max_self']){
                        $dec_self = $member['commission_max_self']?:0;
                        $dec_plate = bcsub($abs_value , $dec_self,2);
                    }
                    Db::name('member')->where('aid',$aid)->where('id',$mid)->dec('commission_max_self',$dec_self)->update();
                    Db::name('member')->where('aid',$aid)->where('id',$mid)->dec('commission_max_plate',$dec_plate)->update();
                }
            }
            $log_id = Db::name('member_commissionmax_log')->insertGetId($data);

            return ['status'=>1,'msg'=>''];
        }
    }
    
    //增加服务费
    public static function addServiceFee($aid,$mid,$serviceFee,$remark=''){
        if(getcustom('product_service_fee',$aid)) {
            if($serviceFee==0) return ;
            $serviceFee = round($serviceFee,2);
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            if($serviceFee < 0 && $member['service_fee'] < $serviceFee*-1) return ['status'=>0,'msg'=>t('服务费').'不足'];

            $after = $member['service_fee'] + $serviceFee;
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['service_fee'=>$after]);

            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['service_fee'] = $serviceFee;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['type'] = 1;
            Db::name('member_servicefee_log')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }

    //加消费赠送积分记录
    public static function scoreinlog($aid,$bid,$mid,$type,$orderid,$ordernum,$score,$totalprice=0){
        if($score<=0) return;
        //查询是否有合并
        $typelen = strlen($type);
        $hbpos   = strpos($type,'_hb');
        //如果有合并，且合并'_hb'标识位于最后方
        if($hbpos && $hbpos == ($typelen-3)){
            //查询合并订单
            $ordertype = substr($type, 0,$hbpos);
            $orders = Db::name($ordertype.'_order')->where('ordernum','like',$ordernum.'%')->where('mid',$mid)->where('aid',$aid)->field('id,bid,ordernum,totalprice')->select()->toArray();
            if($orders){
                $klen = count($orders)-1;//key长度
                $allscore = $score;//赋值积分
                foreach($orders as $ok=>$order){
                    //如果循环到最后一个，则把剩余积分都归它
                    if($ok == $klen){
                        $givescore = $allscore;
                    }else{
                        //计算所占积分比例
                        $radio = $order['totalprice']/$totalprice;
                        $givescore = floor($radio*$score);
                    }
                    if($givescore<0){
                        $givescore = 0;
                    }
                    self::scoreinlog2($aid,$bid,$mid,$ordertype,$order['id'],$order['ordernum'],$givescore);
                    $allscore -= $givescore;
                }
                unset($order);
            }
        }else{
            self::scoreinlog2($aid,$bid,$mid,$type,$orderid,$ordernum,$score);
        }
    }
    //加消费赠送积分记录2
    public static function scoreinlog2($aid,$bid,$mid,$type,$orderid,$ordernum,$score){
        $data = [];
        $data['aid']      = $aid;
        $data['bid']      = $bid;
        $data['mid']      = $mid;
        $data['type']     = $type;
        $data['orderid']  = $orderid;
        $data['ordernum'] = $ordernum;
        $data['score']    = $score;//赠送积分
        $data['residue']  = $score;//剩余赠送积分（扣除时用）
        $data['createtime'] = time();
        Db::name('member_score_scoreinlog')->insert($data);
        return ['status'=>1,'msg'=>''];
    }
    //扣除消费赠送积分
    public static function decscorein($aid,$type,$orderid,$ordernum,$remark='订单退款扣除消费赠送'){

        // 开了积分释放功能，不再扣除
        if(getcustom('yx_score_freeze') && getcustom('yx_score_freeze_release')){
            $freeze_set = Db::name('score_freeze_set')->where('aid',$aid)->where('bid',0)->find();
            if($freeze_set['status']){
                return;
            }
        }

        $where = [];
        $where[] = ['orderid','=',$orderid];
        $where[] = ['ordernum','=',$ordernum];
        $where[] = ['type','=',$type];
        $where[] = ['residue','>',0];
        $where[] = ['score','>',0];
        $where[] = ['aid','=',$aid];
        $scoreinlogs = Db::name('member_score_scoreinlog')->where($where)->select()->toArray();
        if($scoreinlogs){
            foreach($scoreinlogs as $log){
                $res = self::addscore($aid,$log['mid'],-$log['residue'],$remark,$type,0,0,1,['canminus'=>true]);
                if($res && $res['status'] == 1){
                    //修改赠送记录
                    Db::name('member_score_scoreinlog')->where('id',$log['id'])->update(['residue'=>0,'updatetime'=>time()]);
                }
            }
            unset($log);
        }
    }
    //增加会员给下级升级数量
    public static function addMemberLevelupNum($aid,$mid,$team_levelup_data){
        if(getcustom('member_levelup_givechild',$aid)){
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
            $where = [];
            $where[] = ['mid','=',$mid];
            $where[] = ['aid','=',$aid];
            
            if($team_levelup_data){
                $team_levelup_data = json_decode($team_levelup_data,true);
                foreach($team_levelup_data as $k=>$v){
                    $usenum = Db::name('member_levelup_uesnum')->where($where)->where('levelupid',$k)->find();
                    if($usenum){
                        $info = [];
                        $info['levelid'] = $member['levelid'];
                        $info['num'] = $v+$usenum['num'];
                        $res = Db::name('member_levelup_uesnum')->where('aid',$aid)->where('id',$usenum['id'])->update($info);
                    }else{
                        $info = [];
                        $info['aid'] = $aid;
                        $info['mid'] = $mid;
                        $info['levelid'] = $member['levelid'];
                        $info['levelupid'] = $k;
                        $info['num'] = $v;
                        $info['createtime'] = time();
                        $id = Db::name('member_levelup_uesnum')->insertGetId($info);
                    }
                }
            }
        }
    }

    public static function addstaffcommission($aid,$bid,$sid,$commission,$remark='',$params = []){
        if(getcustom('extend_staff',$aid)){
            //员工提成
            if($commission==0) return ;
            $staff = Db::name('staff')->where('id',$sid)->where('aid',$aid)->where('bid',$bid)->lock(true)->find();
            if(!$staff) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $after = $staff['commission'] + $commission;
            Db::name('staff')->where('id',$sid)->update(['commission'=>$after]);

            $data = [];
            $data['aid'] = $aid;
            $data['bid'] = $bid??0;
            $data['sid'] = $sid;
            $data['commission'] = $commission;
            $data['after']      = $after;
            $data['remark']     = $remark;

            $data['commission_type'] = $params && $params['commission_type']?$params['commission_type']:0;
            $data['commission_data'] = $params && $params['commission_data']?$params['commission_data']:'';
            $data['commission_rate'] = $params && $params['commission_rate']?$params['commission_rate']:0;
            $data['orderid'] = $params && $params['orderid']?$params['orderid']:0;
            $data['type']    = $params && $params['type']?$params['type']:'';
            $data['uid']     = $params && $params['uid']?$params['uid']:0;
            $data['totalprice'] = $params && $params['totalprice']?$params['totalprice']:0;

            $data['createtime'] = time();
            Db::name('staff_commission_log')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }

    public static function addgoldmoney($aid,$mid,$goldmoney,$remark='',$ordernum=0){
        if(getcustom('member_goldmoney_silvermoney',$aid)){
            //添加金值
            if($goldmoney==0) return ;
            $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $updata = [];
            $after = $member['goldmoney'] + $goldmoney;
            $updata['goldmoney'] = $after;
            $up = Db::name('member')->where('id',$mid)->where('aid',$aid)->update($updata);
            if(!$up) return ['status'=>0,'msg'=>'变动失败'];
            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['goldmoney']  = $goldmoney;
            $data['after']      = $after;
            $data['remark']     = $remark;
            $data['ordernum']   = $ordernum;
            $data['createtime'] = time();
            Db::name('member_goldmoneylog')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }

    public static function addsilvermoney($aid,$mid,$silvermoney,$remark='',$ordernum=0){
        if(getcustom('member_goldmoney_silvermoney',$aid)){
            //添加金值
            if($silvermoney==0) return ;
            $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $updata = [];
            $after = $member['silvermoney'] + $silvermoney;
            $updata['silvermoney'] = $after;
            $up = Db::name('member')->where('id',$mid)->where('aid',$aid)->update($updata);
            if(!$up) return ['status'=>0,'msg'=>'变动失败'];
            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['silvermoney']= $silvermoney;
            $data['after']      = $after;
            $data['remark']     = $remark;
            $data['ordernum']   = $ordernum;
            $data['createtime'] = time();
            Db::name('member_silvermoneylog')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }

    /**
     * 查询原上级，每一层都判断是否有原上级
     * @param $aid
     * @param $mid
     * @param $path
     */
    public static function queryOriginPath($aid,$mid,$max_ceng=1,$now_ceng=0,$parent_arr=[],$field='*'){
        if($max_ceng>=50){
            //限制一下最大50层，防止查询超时
            return $parent_arr;
        }
        $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->find();
        if($member['pid_origin']){
            $parent = Db::name('member')->where('id',$member['pid_origin'])->where('aid',$aid)->field($field)->find();
        }else{
            $parent = Db::name('member')->where('id',$member['pid'])->where('aid',$aid)->field($field)->find();
        }
        $parent_arr[] = $parent;
        if(($parent['pid'] || $parent['pid_origin']) && $now_ceng<$max_ceng){
            $now_ceng++;
            return self::queryOriginPath($aid,$parent['id'],$max_ceng,$now_ceng,$parent_arr,$field);
        }else{
            return $parent_arr;
        }
    }
    //添加积分冻结
    public static function addscorefree($aid,$mid,$score,$remark,$channel='',$bid=0){
        if(getcustom('yx_score_freeze')){
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
            if($score < 0 && $member['score_freeze'] < $score*-1) {
                return ['status'=>0,'msg'=>t('积分').'冻结不足'];
            }
            $updata = [];
            $after = $member['score_freeze'] + $score;
            $updata['score_freeze'] = $after;
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update($updata);
            
            $data = [];
            $data['aid'] = $aid;
            $data['bid'] = $bid;
            $data['mid'] = $mid;
            $data['score'] = $score;
            $data['after'] = $after;
            $data['createtime'] = time();
            $data['remark'] = $remark;
            $data['channel'] = $channel;
            $data['status'] =  0;
            $data['is_cancel'] = 0;
            $data['uid'] = defined('uid') && !empty(uid)?uid:0;//记录操作员ID
            Db::name('score_freeze_log')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }

    public static function autoReg($aid,$sessionid,$platform)
    {
        $member = Db::name('member')->where('aid',$aid)->where('session_id',$sessionid)->find();
        if(!$member){
            $data = [];
            $data['aid'] = $aid;
            $data['sex'] = 3;
            $data['nickname'] = '用户'.random(6);
            //$data['tel'] = time().random(1,1);
            $data['headimg'] = PRE_URL.'/static/img/touxiang.png';

            $data['createtime'] = time();
            $data['session_id'] = $sessionid;
            $data['last_visittime'] = time();
            $data['platform'] = $platform;

            $mid = \app\model\Member::add($aid,$data);
            Db::name('session')->where('aid',$aid)->where('session_id',$sessionid)->update([
                'mid' => $mid,
                'login_time' => time()
            ]);
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
        }else{
            $mid = $member['id'];
            Db::name('session')->where('aid',$aid)->where('session_id',$sessionid)->update([
                'mid' => $mid,
                'login_time' => time()
            ]);
        }
        $sessionid_time = 7*86400;
        if(getcustom('system_nologin_day')){
            //后台设置的免登录天数
            $nologin_day = getAdminSet($aid, 'nologin_day');
            if($nologin_day>0){
                $sessionid_time = $nologin_day*86400;
            }
        }
        cache($sessionid.'_mid',$mid,$sessionid_time);
        return $member;
    }

    public static function adddedamount($aid,$bid,$mid,$dedamount,$remark='',$params=['orderid'=>'','ordernum'=>'','from_mid'=>'','paytype'=>'','status'=>1]){
        if(getcustom('member_dedamount')){
            //抵扣金
            if($dedamount==0) return ['status'=>1,'msg'=>'','dedamount'=>$dedamount];

            $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->field('id,dedamount')->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $after = $member['dedamount'] + $dedamount;
            //减少抵扣金
            if($dedamount < 0){
                if($member['dedamount']<=0) return ['status'=>1,'msg'=>'','dedamount'=>0];

                if($after<0){
                    $dedamount = -$member['dedamount'];
                    $after = 0;
                }

                //return ['status'=>0,'msg'=>t('会员').'抵扣金不足'];
            }
            $up = Db::name('member')->where('id',$mid)->where('aid',$aid)->update(['dedamount'=>$after]);
            if(!$up){
                return ['status'=>0,'msg'=>t('会员').'抵扣金更新失败'];
            }
            if($dedamount>0){
                $orderid  = $params['orderid']??0;
                $ordernum = $params['ordernum']??'';
                $from_mid = $params['from_mid']??0;
                $paytype  = $params['paytype']??'';//来源类型
                $opttype  = $params['opttype']??'';//操作类型

                $data = [];
                $data['aid']        = $aid;
                $data['bid']        = $bid;
                $data['mid']        = $mid;
                $data['remark']     = $remark;
                $data['orderid']    = $orderid;
                $data['ordernum']   = $ordernum;
                $data['from_mid']   = $from_mid;
                $data['paytype']    = $paytype;
                $data['uid']        = defined('uid') && !empty(uid)?uid:0;//记录操作员ID 
                $data['type']       = 1;//类型 1：增加 2：减少
                $data['status']     = $params['status']??1;//支付类型 0：待支付 1：已支付
                $data['createtime'] = time();

                if($opttype == 'return'){
                    //查询是否已返还过
                    $count = Db::name('member_dedamountlog')->where('ordernum',$ordernum)->where('mid',$mid)->where('paytype',$paytype)->where('dedamount','>',0)->where('type',1)->count('id');
                    if($count) return ['status'=>0,'msg'=>'已经返还过'];

                    $alldedamount = $dedamount;//剩余待增加抵扣金
                    //查询所有此订单减少的抵扣金
                    $logs = Db::name('member_dedamountlog')->where('ordernum',$ordernum)->where('mid',$mid)->where('paytype',$paytype)->where('dedamount','<',0)->where('orderid',0)->where('type',2)->select()->toArray();
                    if($logs){
                        foreach($logs as $log){
                            if($alldedamount<=0) continue;

                            $cha = $alldedamount + $log['dedamount'];//判断剩余待增加抵扣金
                            if($cha<0){
                                $incdedamount = $alldedamount;//要增加的数值
                                $alldedamount = 0;//减少剩余待增加抵扣金
                            }else{
                                $incdedamount = -$log['dedamount'];//要增加的数值
                                $alldedamount += $log['dedamount'];//减少剩余待增加抵扣金
                            }

                            $data2 = [];
                            $data2 = $data;
                            $data2['pid']        = $log['pid'];
                            $data2['dedamount']  = $incdedamount;//固定抵扣金，不可变动
                            if(!$data2['pid']){
                                $data2['dedamount2']  = $incdedamount;//变动抵扣金，减少时变动
                                Db::name('member_dedamountlog')->insert($data2);
                            }else{
                                //增加
                                $incnum = Db::name('member_dedamountlog')->where('id',$log['pid'])->inc('dedamount2',$incdedamount)->update();
                                if($incnum){
                                    Db::name('member_dedamountlog')->insert($data2);
                                }
                            }
                        }
                    }

                    //若有未退回的则新增加
                    if($alldedamount>0){
                        $data2 = [];
                        $data2 = $data;
                        $data2['dedamount']= $data2['dedamount2'] = $alldedamount;
                        $data2['after']    = $after;
                        Db::name('member_dedamountlog')->insert($data2);
                    }
                }else{
                    $data2 = [];
                    $data2 = $data;
                    $data2['dedamount']  = $dedamount;//固定抵扣金，不可变动
                    $data2['dedamount2'] = $dedamount;//变动抵扣金，减少时变动
                    $data2['after']      = $after;
                    Db::name('member_dedamountlog')->insert($data2);
                }
            }else if($dedamount<0){
                 //减少抵扣金
                self::decdedamount($aid,$bid,$mid,$dedamount,$remark,$params);
            }
            return ['status'=>1,'msg'=>'','dedamount'=>$dedamount];
        }
    }

    public static function decdedamount($aid,$bid,$mid,$dedamount,$remark='',$params=['orderid'=>'','ordernum'=>'','from_mid'=>'','paytype'=>'','status'=>1]){
        if(getcustom('member_dedamount')){
            //减少抵扣金
            if($dedamount>=0) return;
            //抵扣金取正数
            $dedamount = abs($dedamount);

            $data = [];
            $data['aid']        = $aid;
            $data['bid']        = $bid;
            $data['mid']        = $mid;
            $data['remark']     = $remark;
            $data['orderid']    = $params['orderid']??0;
            $data['ordernum']   = $params['ordernum']??'';
            $data['paytype']    = $params['paytype']??'';
            $data['uid']        = defined('uid') && !empty(uid)?uid:0;//记录操作员ID
            $data['type']       = 2;//类型 1：增加 2：减少
            $data['status']     = $params['status']??1;//支付类型 0：待支付 1：已支付
            $data['createtime'] = time();
            //查询最早的可减少的抵扣金记录
            $log = Db::name('member_dedamountlog')->where('mid',$mid)->where('pid',0)->where('dedamount2','>',0)->where('aid',$aid)->field('id,dedamount,dedamount2')->order('id asc')->lock(true)->find();
            if($log){
                $data['pid'] = $log['id'];//减少的记录值
                if($log['dedamount2']>=$dedamount){
                    $decnum    = $dedamount;//减少的数额
                    $dedamount = 0;//剩余待减少抵扣金
                }else{
                    $decnum     = $log['dedamount2'];//减少的数额
                    $dedamount -= $log['dedamount2'];//剩余待减少抵扣金
                }
                $decnum    = round($decnum,2);
                $dedamount = round($dedamount,2);
                if($decnum>0){
                    $up = Db::name('member_dedamountlog')->where('id',$log['id'])->dec('dedamount2',$decnum)->update(['updatetime'=>time()]);
                    if($up){
                        //记录减少
                        $data['dedamount'] = -$decnum;//固定抵扣金，不可变动
                        Db::name('member_dedamountlog')->insert($data);
                    }
                }
                if($dedamount<=0) return;
                //继续减少
                self::decdedamount($aid,$bid,$mid,-$dedamount,$remark,$params);
            }else{
                if($dedamount>0){
                    //记录减少
                    $data['dedamount'] = -$dedamount;//固定抵扣金，不可变动
                    Db::name('member_dedamountlog')->insert($data);
                }
            }
        }
    }

    public static function deal_staydecdedamount($aid,$bid=0,$mid=0,$remark='',$params=['ordernum'=>'','paytype'=>'','type'=>'return','opttype'=>0]){
        if(getcustom('member_dedamount')){
            //处理待支付抵扣金记录
            $type = $params['type']??'return';//类型return 返还，pay 支付

            $where = [];
            $where[] = ['aid','=',$aid];
            if($bid ===0 || $bid>0){
                $where[] = ['bid','=',$bid];
            }
            if($mid){
                $where[] = ['mid','=',$mid];
            }
            $ordernum = $params['ordernum']??0;
            if($ordernum){
                $where[] = ['ordernum','=',$ordernum];
            }
            $paytype = $params['paytype']??0;
            if($paytype){
                $where[] = ['paytype','=',$paytype];
            }
            $where[] = ['status','=',0];
            $where[] = ['dedamount','<',0];
            $opttype = $params['opttype']??0;
            if($opttype == 1){
                //一个小时前
                $endtime = time()-3600;
                $where[] = ['createtime','<=',$endtime];
            }
            $logs =  Db::name('member_dedamountlog')->where($where)->order('id asc')->select()->toArray();
            if($logs){
                foreach($logs as $lv){
                    $up = Db::name('member_dedamountlog')->where('id',$lv['id'])->where('status',0)->update(['status'=>1]);
                    //进行返还
                    if($up){
                        if($type == 'return'){
                            $dedamount = abs($lv['dedamount']);
                            $params=['orderid'=>$lv['orderid'],'ordernum'=>$lv['ordernum'],'paytype'=>$lv['paytype']];
                            self::adddedamount($lv['aid'],$lv['bid'],$lv['mid'],$dedamount,$remark,$params);
                            if($lv['paytype'] == 'maidan' || $lv['paytype'] == 'maidan_new'){
                                Db::name($lv['paytype'].'_order')->where('ordernum',$lv['ordernum'])->where('status',0)->update(['status'=>-1]);
                            }
                        }
                    }
                }
                unset($lv);
            }
            
        }
    }
    //仅获取链动脱离人员的团队
    public static function getdowntotalmids_origin($aid,$mid,$where='1=1'){
        $downmids = [];
        $memberlistOrigin = Db::name('member')->field('id,path')->where('aid',$aid)->where('pid_origin',$mid)->where($where)->select()->toArray();
        if($memberlistOrigin){
            foreach($memberlistOrigin as $member){
                $downmids[] = $member['id'];
            }
        }
        return $downmids;
    }

    public static function addshopscore($aid,$mid,$shopscore,$remark,$params = []){
        if(getcustom('member_shopscore')){
            //产品积分
            if($shopscore==0) return ;

            $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            if($shopscore < 0 && $member['shopscore'] < $shopscore*-1) {
                return ['status'=>0,'msg'=>t('产品积分').'不足'];
            }

            $updata = [];
            $after = $member['shopscore'] + $shopscore;
            $updata['shopscore'] = $after;
            $up = Db::name('member')->where('aid',$aid)->where('id',$mid)->update($updata);
            if($up){
                $data = [];
                $data['aid'] = $aid;
                $data['mid'] = $mid;
                $data['shopscore']   = $shopscore;
                $data['after']   = $after;
                $data['remark']  = $remark;
                $data['uid']     = defined('uid') && !empty(uid)?uid:0;//记录操作员ID

                $data['frommid']    = $params['frommid']??0;
                $data['orderid']    = $params['orderid']??0;
                $data['ordernum']   = $params['ordernum']??'';
                $data['paytype']    = $params['paytype']??'';
                $data['createtime'] = time();
                Db::name('member_shopscorelog')->insert($data);
                return ['status'=>1,'msg'=>''];
            }else{
                return ['status'=>0,'msg'=>'操作失败'];
            }
        }
    }
    public static function addupgradescore($aid,$mid,$upgradescore,$remark,$params = []){
        if(getcustom('member_upgradescore')){
            //升级积分
            if($upgradescore==0) return ;
            $text = \app\model\Hotel::gettext($aid);
            $upgradescorename = $text['升级积分'];

            $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            if($upgradescore < 0 && $member['upgradescore'] < $upgradescore*-1) {
                return ['status'=>0,'msg'=>$upgradescorename.'不足'];
            }

            $updata = [];
            $after = $member['upgradescore'] + $upgradescore;
            $updata['upgradescore'] = $after;
            $up = Db::name('member')->where('aid',$aid)->where('id',$mid)->update($updata);
            if($up){
                $data = [];
                $data['aid'] = $aid;
                $data['mid'] = $mid;
                $data['upgradescore']   = $upgradescore;
                $data['after']   = $after;
                $data['remark']  = $remark;
                $data['uid']     = defined('uid') && !empty(uid)?uid:0;//记录操作员ID

                $data['frommid']    = $params['frommid']??0;
                $data['orderid']    = $params['orderid']??0;
                $data['ordernum']   = $params['ordernum']??'';
                $data['paytype']    = $params['paytype']??'';
                $data['createtime'] = time();
                Db::name('member_upgradescorelog')->insert($data);
                return ['status'=>1,'msg'=>''];
            }else{
                return ['status'=>0,'msg'=>'操作失败'];
            }
        }
    }
    // 推荐人，没有原上级，找现上级
    public static function getPids($aid,$sysset,$mid,$path=''){

        $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
        
        if($sysset['gangwei_give_origin_status'] == 0){//现上级
            return $member['path'];
        }elseif($sysset['gangwei_give_origin_status'] == 1){//原上级
            return $member['path'];
        }else{//每层原上级
            if($member['pid_origin']){
                $member['pid'] = $member['pid_origin'];
            }
            if($member['pid']){
                $path = $path ? $member['pid'].','.$path : $member['pid'];
                return self::getPids($aid,$sysset,$member['pid'],$path);
            }
            return $path;
        }
        
    }

    public static function addforzengxcommission($aid,$mid,$commission,$type='',$logid=0,$sendmonth=0){
        if(getcustom('member_forzengxcommission')){
            //冻结贡献值佣金，按月释放
            $log = [];
            $log['aid'] = $aid;
            $log['mid'] = $mid;
            $log['type'] = $type;
            $log['logid']= $logid;

            $log['commission'] = $commission;//固定不变
            $log['commission2']= $commission;//可变
            //计算每个月应发佣金
            if($log['commission']>0 && $sendmonth>0){
                $log['avgcommission'] = $log['commission']/$sendmonth;
            }
            $log['sendmonth']  = $sendmonth;//发放几个月
            $log['sendmonth2'] = 0;//已发放几个月
            $log['status'] = 0;//状态 0：未发放完 1：已发放完
            $log['createtime'] = time();
            $log['updatetime'] = time();
            Db::name('member_forzengxcommissionlog')->insert($log);
        }
    }

    /**
     * 自动检测赋予会员标签
     * 标签：member_tag_age
     * 开发文档，第7条：https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwL9yuYq8HSTagBwsGZK?scode=AHMAHgcfAA0EtMV8gaAeYAOQYKALUhttps://doc.weixin.qq.com/doc/w3_AT4AYwbFACwL9yuYq8HSTagBwsGZK?scode=AHMAHgcfAA0EtMV8gaAeYAOQYKALU
     * @author: liud
     * @time: 2025/3/12 下午6:55
     */
    public static function checktagageapply($aid,$mid,$oid)
    {
        $member_tag_levelup = getcustom('member_tag_levelup');
        if (getcustom('member_tag_age')){
            $age_apply_order = Db::name('member_tag_age_apply_order')->where('aid',$aid)->where('mid',$mid)->where('id',$oid)->where('status',0)->find();
            if(!$age_apply_order){
                return ['status'=>0,'msg'=>'申请信息不存在'];
            }

            $tag_age = Db::name('member_tag')->where('aid',$aid)->where('id',$age_apply_order['tag_id'])->find();
            if(!$tag_age){
                return ['status'=>0,'msg'=>'标签信息不存在'];
            }

            if($tag_age['status'] != 1){
                return ['status'=>0,'msg'=>'标签['.$tag_age['name'].']已关闭!'];
            }

            $minfo = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
            $tags_arr = explode(',',$minfo['tags']);

            //会员等级排序
            $member_level_sort = Db::name('member_level')->where('aid',$aid)->where('id',$minfo['levelid'])->value('sort');
            $member_level_sort = $member_level_sort??0;

            //注册时间
            $regdatestatus=1;
            if($tag_age['regdatestatus']==1){
                $starttime = time() - $tag_age['maxdays']*86400;
                $endtime = time() - $tag_age['mindays']*86400;
                $regdatestatus=0;
                if($minfo['createtime'] >= $starttime && $minfo['createtime'] <= $endtime){
                    $regdatestatus = 1;
                }
            }

            //会员等级
            $levelstatus=1;
            if($tag_age['levelstatus']==1){
                $levelstatus=0;
                if($minfo['levelid'] = $tag_age['levelid']){
                    $levelstatus = 1;
                }
            }

            //消费次数
            $buystatus=1;
            if($tag_age['buystatus']==1){
                $buystatus=0;
                if($minfo['buynum'] >= $tag_age['buynum']){
                    $buystatus = 1;
                }
            }

            //消费金额
            $buymoneystatus=1;
            if($tag_age['buymoneystatus']==1){
                $buymoneystatus=0;
                if($minfo['buymoney'] >= $tag_age['buymoney']){
                    $buymoneystatus = 1;
                }
            }

            //指定商品
            $prostatus=1;
            if($tag_age['prostatus']==1){
                $proids = explode(',',$tag_age['productids']);
                $prostatus = Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where('proid','in',$proids)->where('status','in','1,2,3')->count();
            }

            //判断之前条件
            $zqtj = 0;
            if($tag_age['condition'] == 'or'){
                if($regdatestatus>0 || $levelstatus>0 || $buystatus>0 || $buymoneystatus>0 || $prostatus>0){
                    $zqtj = 1;
                }
            }else {
                if($regdatestatus>0 && $levelstatus>0 && $buystatus>0 && $buymoneystatus>0 && $prostatus>0){
                    $zqtj = 1;
                }
            }

            if($zqtj == 0){
                return ['status'=>0,'msg'=>'不满足条件设置！'];
            }

            $apply_give_tagid = 0;
            if($tag_age['tag_age_type'] == 0){
                //普通标签直接赋予
                if(!in_array($tag_age['id'],$tags_arr)){
                    Db::name('member')->where('aid',$aid)->where('id',$mid)->update(['tags' => $minfo['tags'].','.$tag_age['id']]);
                    $apply_give_tagid = $tag_age['id'];

                    //判断赠送积分
                    if($tag_age['give_score'] > 0){
                        //增加积分记录
                        \app\common\Member::addscore($aid,$mid,$tag_age['give_score'],'获得会员标签['.$tag_age['name'].']赠送','',0,$tag_age['id']);
                    }

                    //标签等级信息
                    $tag_age_level_sort = Db::name('member_level')->where('aid',$aid)->where('id',$tag_age['up_levelid'])->value('sort');
                    $tag_age_level_sort = $tag_age_level_sort??0;

                    //获取标签后同时升级会员等级
                    if($member_tag_levelup && $tag_age['type'] == 3 && $tag_age['up_levelid'] > 0 && $tag_age_level_sort > $member_level_sort){

                        //升级
                        Db::name('member')->where('aid', $aid)->where('id', $minfo['id'])->update(['levelid' => $tag_age['up_levelid'], 'levelendtime' => 0,'levelstarttime' => time()]);

                        if($tag_age['up_levelid'] != $minfo['levelid'] && $minfo['pid'] > 0){
                            \app\common\Member::uplv($aid,$minfo['pid']);
                        }

                        if($tag_age['up_levelid'] != $minfo['levelid']){
                            //插入级别变动记录
                            $level_sort = Db::name('member_level')->where('aid',$aid)->column('sort','id');
                            $level_type = $level_sort[$tag_age['up_levelid']]>$level_sort[$minfo['levelid']]?'0':'1';
                            $remark =  $level_sort[$tag_age['up_levelid']]>$level_sort[$minfo['levelid']]?'获得标签同步升级':'获得标签同步降级';
                            $order = [
                                'aid' => $minfo['aid'],
                                'mid' => $minfo['id'],
                                'from_mid' => $minfo['id'],
                                'pid'=>$minfo['pid'],
                                'levelid' => $tag_age['up_levelid'],
                                'title' => t('会员').'标签同步获取',
                                'totalprice' => 0,
                                'createtime' => time(),
                                'levelup_time' => time(),
                                'beforelevelid' => $minfo['levelid'],
                                'form0' => '类型^_^' . $remark,
                                'platform' => '',
                                'status' => 2,
                                'type' => $level_type
                            ];
                            Db::name('member_levelup_order')->insert($order);
                        }
                    }
                }
            }else{
                //年龄标签
                //获取提交的出生日期
                if($age_apply_order['birthday']){
                    //获取年龄(岁)
                    // 计算两个时间戳之间的差异（秒）
                    $ageInSeconds = strtotime(date('Y-m-d')) - strtotime($age_apply_order['birthday']);

                    // 将秒转换为年（考虑到不是每一年都是365天，这里使用更精确的方法）
                    $ageInYears = floor($ageInSeconds / (60 * 60 * 24 * 365.25)); // 使用365.25考虑到闰年
                }


                if(!$ageInYears){
                    return ['status'=>0,'msg'=>'出生日期不正确!'];
                }

                //获取所有子标签
                if($zi_tag = Db::name('member_tag')->where('aid',$aid)->where('pid',$tag_age['id'])->where('status',1)->order('sort desc')->select()->toArray()){
                    $fhnl = 0;
                    foreach ($zi_tag as $vt) {
                        if ($ageInYears >= $vt['age_type_start'] && $ageInYears <= $vt['age_type_end']) {
                            // 找到符合年龄要求的子标签
                            if (!in_array($vt['id'], $tags_arr)) {
                                Db::name('member')->where('aid', $aid)->where('id', $mid)->update(['tags' => $minfo['tags']. ','. $vt['id']]);

                                //判断赠送积分
                                if($vt['give_score'] > 0){
                                    //增加积分记录
                                    \app\common\Member::addscore($aid,$mid,$vt['give_score'],'获得会员标签['.$vt['name'].']赠送','',0,$vt['id']);
                                }

                                //标签等级信息
                                $tag_age_level_sort = Db::name('member_level')->where('aid',$aid)->where('id',$vt['up_levelid'])->value('sort');
                                $tag_age_level_sort = $tag_age_level_sort??0;

                                //获取标签后同时升级会员等级
                                if($member_tag_levelup && $vt['type'] == 3 && $vt['up_levelid'] > 0 && $tag_age_level_sort > $member_level_sort){
                                    //升级
                                    Db::name('member')->where('aid', $aid)->where('id', $minfo['id'])->update(['levelid' => $vt['up_levelid'], 'levelendtime' => 0,'levelstarttime' => time()]);

                                    if($vt['up_levelid'] != $minfo['levelid'] && $minfo['pid'] > 0){
                                        \app\common\Member::uplv($aid,$minfo['pid']);
                                    }

                                    if($vt['up_levelid'] != $minfo['levelid']){
                                        //插入级别变动记录
                                        $level_sort = Db::name('member_level')->where('aid',$aid)->column('sort','id');
                                        $level_type = $level_sort[$vt['up_levelid']]>$level_sort[$minfo['levelid']]?'0':'1';
                                        $remark =  $level_sort[$vt['up_levelid']]>$level_sort[$minfo['levelid']]?'获得标签同步升级':'获得标签同步降级';
                                        $order = [
                                            'aid' => $minfo['aid'],
                                            'mid' => $minfo['id'],
                                            'from_mid' => $minfo['id'],
                                            'pid'=>$minfo['pid'],
                                            'levelid' => $vt['up_levelid'],
                                            'title' => t('会员').'标签同步获取',
                                            'totalprice' => 0,
                                            'createtime' => time(),
                                            'levelup_time' => time(),
                                            'beforelevelid' => $minfo['levelid'],
                                            'form0' => '类型^_^' . $remark,
                                            'platform' => '',
                                            'status' => 2,
                                            'type' => $level_type
                                        ];
                                        Db::name('member_levelup_order')->insert($order);
                                    }
                                }
                            }
                            $fhnl = 1;
                            $apply_give_tagid = $vt['id'];
                            break;
                        }
                    }

                    //如果没找符年龄的子标签-直接赋父标签
                    if($fhnl == 0){
                        if (!in_array($tag_age['id'], $tags_arr)) {
                            Db::name('member')->where('aid', $aid)->where('id', $mid)->update(['tags' => $minfo['tags']. ','. $tag_age['id']]);
                            $apply_give_tagid = $tag_age['id'];

                            //判断赠送积分
                            if($tag_age['give_score'] > 0){
                                //增加积分记录
                                \app\common\Member::addscore($aid,$mid,$tag_age['give_score'],'获得会员标签['.$tag_age['name'].']赠送','',0,$tag_age['id']);
                            }

                            //标签等级信息
                            $tag_age_level_sort = Db::name('member_level')->where('aid',$aid)->where('id',$tag_age['up_levelid'])->value('sort');
                            $tag_age_level_sort = $tag_age_level_sort??0;

                            //获取标签后同时升级会员等级
                            if($member_tag_levelup && $tag_age['type'] == 3 && $tag_age['up_levelid'] > 0 && $tag_age_level_sort > $member_level_sort){

                                //升级
                                Db::name('member')->where('aid', $aid)->where('id', $minfo['id'])->update(['levelid' => $tag_age['up_levelid'], 'levelendtime' => 0,'levelstarttime' => time()]);

                                if($tag_age['up_levelid'] != $minfo['levelid'] && $minfo['pid'] > 0){
                                    \app\common\Member::uplv($aid,$minfo['pid']);
                                }

                                if($tag_age['up_levelid'] != $minfo['levelid']){
                                    //插入级别变动记录
                                    $level_sort = Db::name('member_level')->where('aid',$aid)->column('sort','id');
                                    $level_type = $level_sort[$tag_age['up_levelid']]>$level_sort[$minfo['levelid']]?'0':'1';
                                    $remark =  $level_sort[$tag_age['up_levelid']]>$level_sort[$minfo['levelid']]?'获得标签同步升级':'获得标签同步降级';
                                    $order = [
                                        'aid' => $minfo['aid'],
                                        'mid' => $minfo['id'],
                                        'from_mid' => $minfo['id'],
                                        'pid'=>$minfo['pid'],
                                        'levelid' => $tag_age['up_levelid'],
                                        'title' => t('会员').'标签同步获取',
                                        'totalprice' => 0,
                                        'createtime' => time(),
                                        'levelup_time' => time(),
                                        'beforelevelid' => $minfo['levelid'],
                                        'form0' => '类型^_^' . $remark,
                                        'platform' => '',
                                        'status' => 2,
                                        'type' => $level_type
                                    ];
                                    Db::name('member_levelup_order')->insert($order);
                                }
                            }
                        }
                    }
                }
            }

            //修改申请单信息
            Db::name('member_tag_age_apply_order')->where('aid',$aid)->where('mid',$mid)->where('id',$oid)->update(['status' => 1,'apply_time' => time(),'apply_give_tagid' => $apply_give_tagid]);

            return ['status'=>1,'msg'=>''];
        }
    }

    //冻结账户
    public static function addFreezeMoney($aid,$mid,$money,$remark='',$ordernum=0){
        if(getcustom('freeze_money',$aid)){
            if($money==0) return ;
            $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];

            $updata = [];
            $after = $member['freezemoney'] + $money;
            //减后 余额为负数的情况
            if($after < 0 && $money < 0){
                return ['status'=>0,'msg'=>t('冻结资金').'余额不足'];
            }
            $updata['freezemoney'] = $after;
            $up = Db::name('member')->where('id',$mid)->where('aid',$aid)->update($updata);
            if(!$up) return ['status'=>0,'msg'=>'变动失败'];
            $data = [];
            $data['aid'] = $aid;
            $data['mid'] = $mid;
            $data['freezemoney']  = $money;
            $data['after']      = $after;
            $data['remark']     = $remark;
            $data['ordernum']   = $ordernum;
            $data['createtime'] = time();
            $set_custom = getAdminSet($aid, '', true);
            if($money>0 && $set_custom['freeze_money_able_days']>0){
                $data['end_time'] = time()+$set_custom['freeze_money_able_days']*86400;
            }
            $data['remain'] = $money>0?$money:0;
            Db::name('member_freezemoneylog')->insert($data);
            if($money<0){
                //扣除冻结资金时按记录扣除
                $logs = Db::name('member_freezemoneylog')
                    ->where('mid',$mid)->where('aid',$aid)
                    ->where('remain','>',0)
                    ->where('end_time','>',0)
                    ->where('end_time','>',time())
                    ->order('id asc')
                    ->select()->toArray();
                if($logs){
                    $dec_money = abs($money);
                    foreach($logs as $log){
                        if($dec_money<=$log['remain']){
                            Db::name('member_freezemoneylog')->where('id',$log['id'])->dec('remain',$dec_money)->update();
                            break;
                        }else{
                            Db::name('member_freezemoneylog')->where('id',$log['id'])->dec('remain',$log['remain'])->update();
                            $dec_money -= $log['remain'];
                        }
                        if($dec_money<=0){
                            break;
                        }
                    }
                }
            }
            return ['status'=>1,'msg'=>''];
        }
    }

    //增加推荐人有效期
    public static function addParentTime($aid = 0,$pid = 0,$newlvid = 0){
        if(getcustom('levelup_add_parent_time',$aid)){

            $plevelinfo = Db::name('member_level')->alias('l')
                ->join('member m','m.levelid=l.id')
                ->where('l.aid',$aid)
                ->where('m.id',$pid)
                ->field('l.id,l.upadd_pidtime_levelids,l.upadd_pidtime_num,m.levelendtime')
                ->find();

            if($plevelinfo['upadd_pidtime_num'] > 0 && $plevelinfo['upadd_pidtime_levelids'] !== '' && $plevelinfo['levelendtime']){
                $upadd_pidtime_levelids = explode(',', $plevelinfo['upadd_pidtime_levelids']);
                if(in_array(0, $upadd_pidtime_levelids) || in_array($newlvid, $upadd_pidtime_levelids)){
                    $paddtime = $plevelinfo['upadd_pidtime_num'] * 86400;
                    Db::name('member')->where('aid',$aid)->where('id',$pid)->inc('levelendtime',$paddtime)->update();
                }
            }
        }
    }
    //押金操作
    //$param 其他扩展字段
    public static function addDeposit($aid,$bid,$mid,$num,$deposit_id,$remark='',$param = []){
        if(getcustom('deposit')){
            if($num==0) return ;
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->lock(true)->find();
            if(!$member) return ['status'=>0,'msg'=>t('会员').'不存在'];
            
            $deposit = Db::name('deposit')->where('aid',$aid)->where('id',$deposit_id)->find();
            if(!$deposit) return ['status'=>0,'msg'=>t('押金').'不存在'];
            
            $deposit_member = Db::name('deposit_member')->where('aid',$aid)->where('mid',$mid)->where('deposit_id',$deposit_id)->find();
            if(!$deposit_member){
                if($num > 0){
                    $deposit_member = [
                        'aid' => $aid,
                        'bid' =>$bid,
                        'mid' => $mid,
                        'deposit_id' => $deposit_id,
                        'name' => $deposit['name'],
                        'num' => abs($num),
                        'money' => $deposit['money'],
                        'totalmoney' => $deposit['money'] * abs($num) ,
                        'createtime' => time()
                    ];
                    Db::name('deposit_member')->insertGetId($deposit_member);
                }else{
                     return false;
                }
            }else{
                $update_num = $deposit_member['num'] + $num;
                $totalmoney = $update_num * $deposit_member['money'];
                $update = [
                    'num' =>   $update_num,
                    'totalmoney' => $totalmoney
                ];
                Db::name('deposit_member')->where('aid',$aid)->where('mid',$mid)->where('id',$deposit_member['id'])->update($update);
            }
            
            //增加日志
            $log = [
                'aid' => $aid,
                'bid' => $bid??0,
                'mid' => $mid,
                'deposit_id' => $deposit_id,
                'name' => $deposit_member['name'],
                'num' => $num,
                'from_type' => $param['from_type']??'shop',
                'type' => $num > 0?'0':1,
                'money' => $deposit_member['money'],
                'totalmoney' => dd_money_format($num * $deposit_member['money']),
                'orderid' => $param['orderid']??0,
                'remark' => $remark,
                'status' => 1,
                'createtime' => time(),
            ];
            Db::name('deposit_log')->insertGetId($log);
            return true;
        }
    }
    //押金数量
    //  可退押金有：已送达和申请退款的、已退款的  不可退:已付款和配送状态的押金 和 单独购买的押金
    public static function getCanRefundDepositNum($aid,$mid,$deposi_id = 0){
        if(getcustom('deposit')){
            //已送达的
            $where = [];
            $where[] = ['aid','=',$aid];
            $where[] = ['mid','=',$mid];
            if($deposi_id){
                $where[] = ['deposit_id','=',$deposi_id];
            } else{
               $deposit_arr =  Db::name('deposit_member')->where('aid',$aid)->where('mid',$mid)->group('deposit_id')->where('num','>',0)->column('deposit_id');
               if($deposit_arr){
                   $where[] = ['deposit_id','in',$deposit_arr];
               }
            }
            $cannot_refund_num =0+Db::name('shop_order_goods')
                    ->where($where)
                    ->where('deposit_buy_num','>',0)
                    ->where('status','in',[1,2])
                    ->sum('deposit_buy_num');
            $totalnum = Db::name('deposit_member')->where($where)->where('num','>',0)->sum('num');
            $can_refund_num =$totalnum - $cannot_refund_num ;
            $can_refund_num = $can_refund_num <=0?0:$can_refund_num;
            return   $can_refund_num;
        }
    }
    //退款降级
    public static function refundNextLevel($aid, $mid) {
        if (getcustom('refund_update_level')) {
            $member = Db::name('member')->where('aid', $aid)->where('id', $mid)->find();
            if (!$member || empty($member['id']) || empty($member['levelid'])) return false;

            // 判断是否手动升级
            $latestUpgrade = Db::name('member_levelup_order')
                ->where('aid', $aid)
                ->where('mid', $mid)
                ->where('levelid', $member['levelid'])
                ->where('type', 0)
                ->where('status', 2)
                ->order('createtime desc')
                ->find();

            if ($latestUpgrade && ($latestUpgrade['title'] == t('后台修改') || $latestUpgrade['ordernum'])) {
                return false;
            }

            //获取最后一次升级时间 排除当前等级
            $down_level_time = Db::name('member_levelup_order')
                ->where('mid', $mid)
                ->where('type', 0)
                ->where('levelid','<>',$member['levelid'])
                ->order('createtime desc')
                ->value('createtime') ?: 0;

            //重新计算业绩 扣除退款订单金额
            $wxpaylog = Db::name('wxpay_log')
                    ->where('aid', $aid)->where('mid', $mid)
                    ->where('createtime', '>=', $down_level_time)
                    ->field('sum(total_fee - refund_money) as total_fee')
                    ->find();

            $wxpaymoney = 0 + ($wxpaylog['total_fee'] ?? 0);

            $shoporder = Db::name('shop_order')
                    ->where('aid', $aid)->where('mid', $mid)
                    ->where('status', 'in', [1,2,3])
                    ->where('paytime', '>=', $down_level_time)
                    ->field('sum(totalprice - refund_money) as totalprice')
                    ->find();
            $ordermoney = 0 + ($shoporder['totalprice'] ?? 0);

            if (!empty($member['import_yeji'])) {
                $ordermoney = bcadd($ordermoney, $member['import_yeji']);
            }

            $rechargemoney = 0 + Db::name('recharge_order')
                    ->where('aid', $aid)->where('mid', $mid)
                    ->where('status', 1)
                    ->where('createtime', '>=', $down_level_time)
                    ->sum('money');

            //查询最低等级
            $levelInfo = Db::name('member_level')->where('aid', $aid)->where('id',$member['levelid'])->find();
            $defaultMember = $member;
            $defaultLevel = Db::name('member_level')->where('aid', $aid)->where('isdefault', 1)->find();
            $defaultMember['levelid'] = $defaultLevel['id'];
            $newLevel = self::upLevel($aid, $member, $defaultMember, $ordermoney, $wxpaymoney, $rechargemoney, 0, 0, ['refund_mode' => true]);

            //判断是否需要降级
            $rs = false;
            if ($newLevel && $newLevel['sort'] < $levelInfo['sort'] && $newLevel['id'] != $member['levelid']) {
                $levelendtime = $newLevel['yxqdate'] > 0 ? (strtotime(date('Y-m-d')) + 86400 * ($newLevel['yxqdate'] + 1)) : 0;

                Db::name('member')->where('aid', $aid)->where('id', $mid)->update([
                    'levelid' => $newLevel['id'],
                    'levelstarttime' => time(),
                    'levelendtime' => $levelendtime
                ]);

                Db::name('member_levelup_order')->insert([
                    'aid'           => $aid,
                    'mid'           => $mid,
                    'from_mid'      => $mid,
                    'pid'           => $member['pid'],
                    'levelid'       => $newLevel['id'],
                    'beforelevelid' => $member['levelid'],
                    'title'         => '退款降级',
                    'totalprice'    => 0,
                    'createtime'    => time(),
                    'levelup_time'  => time(),
                    'type'          => 1,
                    'form0'         => '类型^_^退款降级',
                    'platform'      => '',
                    'status'        => 2
                ]);
                $rs = true;
            }
            if($member['pid']){
                self::refundNextLevel($aid,$member['pid']);
            }
            return $rs;
        }
    }
    //加消费赠送积分记录2
    public static function goldbeaninlog($aid,$bid,$mid,$type,$orderid,$ordernum,$score){
        if(getcustom('gold_bean')){
            $data = [];
            $data['aid']      = $aid;
            $data['bid']      = $bid;
            $data['mid']      = $mid;
            $data['type']     = $type;
            $data['orderid']  = $orderid;
            $data['ordernum'] = $ordernum;
            $data['gold_bean']    = $score;//赠送积分
            $data['residue']  = $score;//剩余赠送积分（扣除时用）
            $data['createtime'] = time();
            Db::name('member_gold_bean_inlog')->insert($data);
            return ['status'=>1,'msg'=>''];
        }
    }
    //扣除消费赠送积分
    public static function decgoldbeanin($aid,$type,$orderid,$ordernum,$remark='订单退款扣除消费赠送'){
       if(getcustom('gold_bean')) {
           // 开了积分释放功能，不再扣除
           $where = [];
           $where[] = ['orderid', '=', $orderid];
           $where[] = ['ordernum', '=', $ordernum];
           $where[] = ['type', '=', $type];
           $where[] = ['residue', '>', 0];
           $where[] = ['gold_bean', '>', 0];
           $where[] = ['aid', '=', $aid];
           $scoreinlogs = Db::name('member_gold_bean_inlog')->where($where)->select()->toArray();
           if ($scoreinlogs) {
               foreach ($scoreinlogs as $log) {
                   $res = self::addgoldbean($aid, $log['mid'], -$log['residue'], $remark, $type, 0, ['canminus' => true]);
                   if ($res && $res['status'] == 1) {
                       //修改赠送记录
                       Db::name('member_gold_bean_inlog')->where('id', $log['id'])->update(['residue' => 0, 'updatetime' => time()]);
                   }
               }
               unset($log);
           }
       }
    }
    //加红包
    public static function addhongbao($aid,$mid,$hongbao,$remark,$bid=0,$frommid=0,$addtotal=1,$params=[]){
        if(getcustom('score_account2')) {
            if ($hongbao == 0) return ['status' => 1, 'msg' => 0];

            $member = Db::name('member')->where('aid', $aid)->where('id', $mid)->lock(true)->find();
            if (!$member) return ['status' => 0, 'msg' => t('会员') . '不存在'];

            $canminus = false;//可以为负
            if($params && $params['canminus']){
                $canminus = true;
            }

            if ($hongbao < 0 && $member['hongbao'] < $hongbao * -1) {
                if ($remark == '过期扣除') {
                    $hongbao = $member['hongbao'] * -1;
                } else {
                    if(!$canminus){
                        return ['status' => 0, 'msg' => t('红包') . '不足'];
                    }
                }
            }

            $after = bcadd($member['hongbao'], $hongbao, 2);
            $updata = ['hongbao' => $after];

            //累计总额
            if ($hongbao > 0 && $addtotal == 1) {
                $total_hongbao = $member['total_hongbao'] ?? 0;
                $updata['total_hongbao'] = bcadd($total_hongbao, $hongbao, 2);
            }
            Db::name('member')->where('aid',$aid)->where('id',$mid)->update($updata);

            $data               = [];
            $data['aid']        = $aid;
            $data['bid']        = $bid;
            $data['mid']        = $mid;
            $data['hongbao']    = $hongbao;
            $data['after']      = $after;
            $data['remark']     = $remark;
            $data['from_mid']   = $frommid;
            $data['type']       = ($hongbao > 0) ? 1 : 2;//1增加，2扣除
            $data['status']     = ($remark == '过期扣除') ? -1 : 0;
            $data['is_cancel']  = ($remark == '撤销操作') ? 1 : 0;
            $data['uid']        = defined('uid') && !empty(uid) ? uid : 0;
            $data['orderid']    = $params['orderid']??0;
            $data['ordernum']   = $params['ordernum']??'';
            $data['paytype']    = $params['paytype']??'';
            $data['paygive']    = $params['paygive']??0; //消费赠送
            $data['createtime'] = time();
            Db::name('member_hongbao_log')->insert($data);

            if($hongbao < 0 && $remark != '撤销操作' && $remark != '过期扣除'){
                $hongbao2 = $hongbao*-1;
                $loglist = Db::name('member_hongbao_log')
                    ->where('aid',$aid)
                    ->where('mid',$mid)
                    ->where('hongbao','>',0)
                    ->where('status',0)
                    ->where('is_cancel',0)
                    ->order('createtime','asc')
                    ->select()
                    ->toArray();
                foreach ($loglist as $item){
                    if($item['hongbao'] - $item['used'] <= $hongbao2){
                        Db::name('member_hongbao_log')->where('id',$item['id'])->update(['used'=>$item['hongbao'],'status'=>1]);
                    }else{
                        Db::name('member_hongbao_log')->where('id',$item['id'])->update(['used'=>$item['used']+$hongbao2]);
                        break;
                    }
                    $hongbao2 = $hongbao2 - ($item['hongbao'] - $item['used']);
                }
            }
            return ['status' => 1, 'msg' => ''];
        }
    }
    //余额过期
    public static function moneyExpire(){
        if(getcustom('yx_cashback_expiration')){
            $time = time();
            $moneyloglist = Db::name('member_moneylog')
                ->where('status', 0)
                ->where('money', '>', 0)
                ->where('expire_time', '>', 0)
                ->where('expire_time', '<', $time)
                ->select()
                ->toArray();
            foreach ($moneyloglist as $item2){
                Db::name('member_moneylog')->where('id', $item2['id'])->update(['expire_time' => $time, 'status' => -1]);
                $expirMoney = ($item2['money'] - $item2['used']) * -1;
                self::addmoney($item2['aid'], $item2['mid'], $expirMoney, '过期扣除');
            }
        }
    }
    //佣金过期
    public static function commissionExpire(){
        if(getcustom('yx_cashback_expiration')){
            $time = time();
            $commissionloglist2 = Db::name('member_commissionlog')
                ->where('status', 0)
                ->where('commission', '>', 0)
                ->where('expire_time', '>', 0)
                ->where('expire_time', '<', time())
                ->select()
                ->toArray();

            foreach ($commissionloglist2 as $item2){
                Db::name('member_commissionlog')->where('id', $item2['id'])->update(['expire_time' => $time, 'status' => -1]);
                $expirCommission = ($item2['commission'] - $item2['used']) * -1;
                self::addcommission($item2['aid'], $item2['mid'],0, $expirCommission, '过期扣除');
            }
        }
    }
    
    //储值卡金额操作
    public static function addRechargeCardMoney($aid,$code_id,$money,$remark='',$uid=0){
        if(getcustom('recharge_card')){
            if($money==0) return ['status'=>0];
            $where = [];
            $where[] = ['id','=',$code_id];
            $where[] = ['aid','=',$aid];
            $codelist = Db::name('recharge_card_codelist')->where($where)->find();
            if(!$codelist) return ['status'=>0,'msg'=>'卡号不存在'];
            $money = dd_money_format($money);
            $after = $codelist['money'] + $money;
            if($after < 0 && $money < 0){
                return ['status'=>0,'msg'=>'余额不足'];
            }
//            Db::name('recharge_card_codelist')->where('aid',$aid)->where('id',$code_id)->update(['money'=>$after]);
            Db::name('recharge_card_codelist')->where('aid',$aid)->where('id',$code_id)->where('money','>=',abs($money))->inc('money',$money);
            $ordernum = date('ymdHis').rand(100000,999999);
            $data = [];
            $data['aid'] = $aid;
            $data['hid'] = $codelist['hid'];
            $data['code_id'] = $code_id;
            $data['mid'] = $codelist['mid']??0;
            $data['money'] = $money;
            $data['after'] = $after;
            $data['ordernum'] = $ordernum;
            $data['card_no'] = $codelist['card_no'];
            $data['remark'] = $remark??'';
            $data['uid'] = $uid??0;
            $data['createtime'] = time();
            $log_id = Db::name('recharge_card_moneylog')->insertGetId($data);
            return ['status'=>1,'msg'=>''];
        }
    }
}