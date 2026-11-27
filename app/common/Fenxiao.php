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
class Fenxiao
{
    public static function fenxiao($sysset,$member,$product,$num,$commission_totalprice,$isfg=0,$istc1=0,$istc2=0,$params=[]){
        $aid = $sysset['aid'];
        $ogupdate = [];

        // 短视频购买商品
		// 论坛购买商品
		if($product['commissionset']!=-1){
            if($member['pid']){
                $parent1 = Db::name('member')->where('aid',$aid)->where('id',$member['pid'])->find();
                if($parent1){
                    $agleveldata1 = Db::name('member_level')->where('aid',$aid)->where('id',$parent1['levelid'])->find();
                    if($agleveldata1['can_agent']!=0 && (!$agleveldata1['commission_appointlevelid'] || in_array($member['levelid'],explode(',',$agleveldata1['commission_appointlevelid'])))){
                        $ogupdate['parent1'] = $parent1['id'];
                        $ogupdate['parent1_levelid'] = $parent1['levelid']??0;
                    }
                }
            }

            // 短视频和论坛挂载商品受益为发帖人
            if ((getcustom('shortvideo_mount_goods') || getcustom('luntan_mount_goods')) && !empty($source_sysset)) {
                if ($source_sysset['goods_commission_member'] == 1) {
                    $parent1['pid'] = 0;
                }
            }

            if($parent1['pid']){
                $parent2 = Db::name('member')->where('aid',$aid)->where('id',$parent1['pid'])->find();
                if($parent2){
                    $agleveldata2 = Db::name('member_level')->where('aid',$aid)->where('id',$parent2['levelid'])->find();
                    if($agleveldata2['can_agent']>1 && (!$agleveldata2['commission_appointlevelid'] || in_array($member['levelid'],explode(',',$agleveldata2['commission_appointlevelid'])))){
                        $ogupdate['parent2'] = $parent2['id'];
                        $ogupdate['parent2_levelid'] = $parent2['levelid']??0;
                    }
                }
            }

            if(getcustom('commission_down_firstone_order',$aid)){
                //判断下级是否是首单才发分销奖励
                //查询用户有效订单数量
                $yyforder = Db::name('shop_order')->where('aid',$aid)->where('mid',$member['id'])->where('status','in',[1,2,3])->count();

                if($agleveldata1 && $agleveldata1['commission_first_order'] == 1 && $yyforder >= 1){
                    $ogupdate['parent1'] = $ogupdate['parent1_levelid'] = 0;
                }

                if($agleveldata2 && $agleveldata2['commission_first_order'] == 1 && $yyforder >= 1){
                    $ogupdate['parent2'] = $ogupdate['parent2_levelid'] = 0;
                }
            }

            if($product['commissionset']==1){//按商品设置的分销比例
                $commissiondata = json_decode($product['commissiondata1'],true);
                if($commissiondata){
                    if($agleveldata1) $ogupdate['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $commission_totalprice * 0.01;
                    if($agleveldata2) $ogupdate['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $commission_totalprice * 0.01;
                    if(getcustom('commission_fenzhang_wxpay',$aid)){
                        if($agleveldata1) $ogupdate['commission_fzbl_type'] = 1;//比例
                        if($agleveldata1) $ogupdate['commission1_fzbl'] = $commissiondata[$agleveldata1['id']]['commission1'] ?? 0;
                        if($agleveldata2) $ogupdate['commission2_fzbl'] = $commissiondata[$agleveldata2['id']]['commission2'] ?? 0;
                    }
                    }
            }elseif($product['commissionset']==2){//按固定金额
                $commissiondata = json_decode($product['commissiondata2'],true);
                if($commissiondata){
                    if(false){}else{
                        if($agleveldata1) $ogupdate['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $num;
                        if($agleveldata2) $ogupdate['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $num;
                        }
                }
            }elseif($product['commissionset']==3){//提成是积分
                $commissiondata = json_decode($product['commissiondata3'],true);
                if($commissiondata){
                    if($agleveldata1) $ogupdate['parent1score'] = $commissiondata[$agleveldata1['id']]['commission1'] * $num;
                    if($agleveldata2) $ogupdate['parent2score'] = $commissiondata[$agleveldata2['id']]['commission2'] * $num;
                }
            }elseif($product['commissionset']==5){//提成比例+积分
                $commissiondata = json_decode($product['commissiondata1'],true);
                if($commissiondata){
                    if($agleveldata1) $ogupdate['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $commission_totalprice * 0.01;
                    if($agleveldata2) $ogupdate['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $commission_totalprice * 0.01;
                    if(getcustom('commission_fenzhang_wxpay',$aid)){
                        if($agleveldata1) $ogupdate['commission_fzbl_type'] = 1;//比例
                        if($agleveldata1) $ogupdate['commission1_fzbl'] = $commissiondata[$agleveldata1['id']]['commission1'] ?? 0;
                        if($agleveldata2) $ogupdate['commission2_fzbl'] = $commissiondata[$agleveldata2['id']]['commission2'] ?? 0;
                    }
                }
                $commissiondata = json_decode($product['commissiondata3'],true);
                if($commissiondata){
                    if($agleveldata1) $ogupdate['parent1score'] = $commissiondata[$agleveldata1['id']]['commission1'] * $num;
                    if($agleveldata2) $ogupdate['parent2score'] = $commissiondata[$agleveldata2['id']]['commission2'] * $num;
                }
            }elseif($product['commissionset']==6){//提成金额+积分
                $commissiondata = json_decode($product['commissiondata2'],true);
                if($commissiondata){
                    if(false){}else{
                        if($agleveldata1) $ogupdate['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $num;
                        if($agleveldata2) $ogupdate['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $num;
                        }
                }
                $commissiondata = json_decode($product['commissiondata3'],true);
                if($commissiondata){
                    if($agleveldata1) $ogupdate['parent1score'] = $commissiondata[$agleveldata1['id']]['commission1'] * $num;
                    if($agleveldata2) $ogupdate['parent2score'] = $commissiondata[$agleveldata2['id']]['commission2'] * $num;
                }
            }elseif($product['commissionset']==7){//提成积分比例
                $commissiondata = json_decode($product['commissiondata4'],true);
                if($commissiondata){
                    if($agleveldata1) $ogupdate['parent1score'] = round($commissiondata[$agleveldata1['id']]['commission1'] * $commission_totalprice * 0.01);
                    if($agleveldata2) $ogupdate['parent2score'] = round($commissiondata[$agleveldata2['id']]['commission2'] * $commission_totalprice * 0.01);
                }
            }elseif($product['commissionset']==8){//提成比例+提成余额比例
                $commissiondata = json_decode($product['commissiondata1'],true);
                if($commissiondata){
                    if($agleveldata1) $ogupdate['parent1commission'] = $commissiondata[$agleveldata1['id']]['commission1'] * $commission_totalprice * 0.01;
                    if($agleveldata2) $ogupdate['parent2commission'] = $commissiondata[$agleveldata2['id']]['commission2'] * $commission_totalprice * 0.01;
                    if(getcustom('commission_fenzhang_wxpay',$aid)){
                        if($agleveldata1) $ogupdate['commission_fzbl_type'] = 1;//比例
                        if($agleveldata1) $ogupdate['commission1_fzbl'] = $commissiondata[$agleveldata1['id']]['commission1'] ?? 0;
                        if($agleveldata2) $ogupdate['commission2_fzbl'] = $commissiondata[$agleveldata2['id']]['commission2'] ?? 0;
                    }
                }
                $commissiondata = json_decode($product['commissiondata4'],true);
                if($commissiondata){
                    if($agleveldata1) $ogupdate['parent1money'] = round($commissiondata[$agleveldata1['id']]['commission1'] * $commission_totalprice * 0.01);
                    if($agleveldata2) $ogupdate['parent2money'] = round($commissiondata[$agleveldata2['id']]['commission2'] * $commission_totalprice * 0.01);
                }
            }elseif($product['commissionset']==9){//提成比例+提成现金比例
                }
            elseif($product['commissionset']==10){//提成比例+提成现金比例
            }
            else{ //按会员等级设置的分销比例
                if ($agleveldata1) {
                    if ($agleveldata1['commissiontype'] == 1) { //固定金额按单
                        if ($istc1 == 0) {
                            $ogupdate['parent1commission'] = $agleveldata1['commission1'];
                            $istc1 = 1;
                        }
                    } else {
                        $ogupdate['parent1commission'] = $agleveldata1['commission1'] * $commission_totalprice * 0.01;
                    }

                    if(getcustom('commission_fenzhang_wxpay',$aid)){
                        $ogupdate['commission_fzbl_type'] = 1;//比例
                        $ogupdate['commission1_fzbl'] =  $agleveldata1['commission1'] ?? 0;
                    }
                }
                if ($agleveldata2) {
                    if ($agleveldata2['commissiontype'] == 1) {
                        if ($istc2 == 0) {
                            $ogupdate['parent2commission'] = $agleveldata2['can_agent']>1?$agleveldata2['commission2']:0;
                            $istc2 = 1;
                        }
                    } else {
                        $ogupdate['parent2commission'] = $agleveldata2['can_agent']>1?($agleveldata2['commission2'] * $commission_totalprice * 0.01):0;
                    }

                    if(getcustom('commission_fenzhang_wxpay',$aid)){
                        $ogupdate['commission_fzbl_type'] = 1;//比例
                        $ogupdate['commission2_fzbl'] =  $agleveldata2['commission2'] ?? 0;
                    }
                }
            }
        }
        if(isset($ogupdate['parent2commission_parent'])){
            $ogupdate['parent2commission'] = bcadd($ogupdate['parent2commission'],$ogupdate['parent2commission_parent'],2);
            $ogupdate['parent2commission_parent'] = 0;
        }

        $ogupdate['istc1'] = $istc1;
        $ogupdate['istc2'] = $istc2;
        return $ogupdate;
    }


    //退款退还分销佣金
    public static function refundFenxiao($aid,$orderid,$type){
        writeLog('订单退款扣除分销佣金orderid:'.$orderid.'type:'.$type,'commissionrefund');
        $commission_record_list = Db::name('member_commission_record')->where('aid',$aid)->where('orderid',$orderid)->where('status',1)->where('type',$type)->select()->toArray();
        foreach($commission_record_list as $k=>$commission_record){
            if($commission_record['commission'] > 0){
                \app\common\Member::addcommission($aid,$commission_record['mid'],$commission_record['frommid'],-1*$commission_record['commission'],'订单退款扣除'.$commission_record['remark']);
                Db::name('member_commission_record')->where('id',$commission_record['id'])->update(['status'=>2,'endtime'=>time()]);
                    // $tmplcontent = [];
                    // $tmplcontent['first'] = '分销佣金退回'.t('佣金').'：￥'.$commission_record['commission'];
                    // $tmplcontent['remark'] = '点击进入查看~';
                    // $tmplcontent['keyword1'] = '订单退款'; //商品信息
                    // $tmplcontent['keyword2'] = 0;//商品单价
                    // $tmplcontent['keyword3'] = $commission_record['commission'].'元';//商品佣金
                    // $tmplcontent['keyword4'] = date('Y-m-d H:i:s',$commission_record['createtime']);//分销时间
                    // $rs = \app\common\Wechat::sendtmpl($aid,$commission_record['mid'],'tmpl_fenxiaosuccess',$tmplcontent,m_url('pages/my/usercenter', $aid));
            }
        }
        
    }
    /**
     * 增加分销数据统计-总单量、销售金额、有效金额
     * 分销数据统计 需求文档：https://doc.weixin.qq.com/doc/w3_AT4AYwbFACw3Bb6Vgs5S2KsqP7gW3?scode=AHMAHgcfAA0clWIGk9AeYAOQYKALU
     * 定制标记：transfer_order_parent_check
     * @author: liud
     * @time: 2024/11/26 下午3:29
     */
    public static function addTotalOrderNum($aid,$mid,$orderid,$type){
        }

    /**
     * 增加分销数据统计-上交金额、差价
     * 分销数据统计 需求文档：https://doc.weixin.qq.com/doc/w3_AT4AYwbFACw3Bb6Vgs5S2KsqP7gW3?scode=AHMAHgcfAA0clWIGk9AeYAOQYKALU
     * 定制标记：transfer_order_parent_check
     * @author: liud
     * @time: 2024/11/26 下午3:29
     */
    public static function addDifferential($aid,$mid,$orderid){
        }

    /**
     * 退款或关闭订单减掉分销数据
     * 分销数据统计 需求文档：https://doc.weixin.qq.com/doc/w3_AT4AYwbFACw3Bb6Vgs5S2KsqP7gW3?scode=AHMAHgcfAA0clWIGk9AeYAOQYKALU
     * 定制标记：transfer_order_parent_check
     * @author: liud
     * @time: 2024/11/26 下午3:29
     */
    public static function decTransferOrderCommissionTongji($aid,$mid,$orderid,$type=1){
        }

    /**
     * 用户升级判断级别减掉相应分销数据
     * 分销数据统计 需求文档：https://doc.weixin.qq.com/doc/w3_AT4AYwbFACw3Bb6Vgs5S2KsqP7gW3?scode=AHMAHgcfAA0clWIGk9AeYAOQYKALU
     * 定制标记：transfer_order_parent_check
     * @author: liud
     * @time: 2024/11/26 下午3:29
     */
    public static function decUplevelTransferOrderCommissionTongji($aid,$mid){
        }

	//根据商品和当前用户计算预计佣金
	public static function productExpectedCommission($product, $userlevel, $sysset) {
		}


    //贴单费独立记录佣金
    public static function teidan_commission_record($aid,$ordermid,$orderid,$ogid,$proid,$ggid,$commission_data){
        if(getcustom('gufeng_waimao_custom',$aid)){
            //贴单费独立记录佣金
            if($commission_data['parent1'] && ($commission_data['parent1commission']>0 || $commission_data['parent1score']>0 || $commission_data['parent1money']>0 || $commission_data['parent1xianjin']>0 || $commission_data['parent1subsidyscore']>0 || $commission_data['parent1farmseed']>0)) {
                $remrak1 = t('下级') . '购买商品'.t('贴单费',$aid).'奖励';

                $parent1_levelid = $commission_data['parent1_levelid'] ?? 0;
                $data_c = ['aid' => $aid, 'mid' => $commission_data['parent1'], 'frommid' => $ordermid, 'orderid' => $orderid, 'ogid' => $ogid, 'type' => 'shop', 'commission' => $commission_data['parent1commission'], 'score' => $commission_data['parent1score'], 'remark' => $remrak1, 'createtime' => time(), 'levelid' => $parent1_levelid];
                $data_c['proid'] = $proid;
                $data_c['level'] = 1;
                $data_c['real_level'] = 1;
                $data_c['fhtype'] = 'tiedan_fenxiao';
                Db::name('member_commission_record')->insert($data_c);
            }

            if($commission_data['parent2'] && ($commission_data['parent2commission']>0 || $commission_data['parent2score']>0 || $commission_data['parent2money']>0 || $commission_data['parent2xianjin']>0 || $commission_data['parent2subsidyscore']>0 || $commission_data['parent2farmseed']>0)) {
                $remrak1 = t('下二级') . '购买商品'.t('贴单费',$aid).'奖励';

                $parent1_levelid = $commission_data['parent2_levelid'] ?? 0;
                $data_c = ['aid' => $aid, 'mid' => $commission_data['parent2'], 'frommid' => $ordermid, 'orderid' => $orderid, 'ogid' => $ogid, 'type' => 'shop', 'commission' => $commission_data['parent2commission'], 'score' => $commission_data['parent2score'], 'remark' => $remrak1, 'createtime' => time(), 'levelid' => $parent1_levelid];
                $data_c['proid'] = $proid;
                $data_c['level'] = 2;
                $data_c['real_level'] = 2;
                $data_c['fhtype'] = 'tiedan_fenxiao';
                Db::name('member_commission_record')->insert($data_c);
            }

        }

    }

}