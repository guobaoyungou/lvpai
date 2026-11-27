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
// | 快递鸟即时配送
// | 开发文档 https://doc.weixin.qq.com/doc/w3_AUkAeQYdALECNptTB4D6oSNyIi59A?scode=AHMAHgcfAA0XXWCkrHAeYAOQYKALU
// | 官方接口：https://www.yuque.com/u32894793/gw4q7c
// | author: liud
// +----------------------------------------------------------------------
namespace app\controller\extend;
use app\controller\Common;
use think\facade\Log;
use think\facade\View;
use think\facade\Db;

class KdniaoExpress extends Common
{
    public function set(){
//        if(bid > 0) showmsg('无访问权限');
        $ly = input('param.ly');
        $info = Db::name('kdniao_express_set')->where(['aid'=>aid,'bid'=>bid])->find();
        if(!$info){
            Db::name('kdniao_express_set')->insertGetId(['aid'=>aid,'bid'=>bid,'createtime' => time()]);
            $info = Db::name('kdniao_express_set')->where(['aid'=>aid,'bid'=>bid])->find();
        }
        View::assign('info',$info);
        View::assign('bid',bid);

        //无人接单通知
        $nojiedan_notice_uids = $nojiedan_nodispatch_notice_uids = $nojiedan_notice_times = [];
        if(!empty($info['nojiedan_notice_uids'])) $nojiedan_notice_uids = explode(',',$info['nojiedan_notice_uids']);
        if(!empty($info['nojiedan_nodispatch_notice_uids'])) $nojiedan_nodispatch_notice_uids = explode(',',$info['nojiedan_nodispatch_notice_uids']);
        if(!empty($info['nojiedan_notice_times'])) $nojiedan_notice_times = explode(',',$info['nojiedan_notice_times']);
        View::assign('nojiedan_notice_uids',$nojiedan_notice_uids);
        View::assign('nojiedan_nodispatch_notice_uids',$nojiedan_nodispatch_notice_uids);
        View::assign('nojiedan_notice_times',$nojiedan_notice_times);

        $set_show = true;
        if(bid > 0){
            $kdnset_status = Db::name('business')->where('aid', aid)->where('id',bid)->value('kdnset_status');
            if($kdnset_status ==0){
                $set_show = false;
            }
        }
        View::assign('set_show',$set_show);

        //获取门店
        $md_bid = 0;
        if(bid > 0){
            $kdnset_status = Db::name('business')->where('aid', aid)->where('id',bid)->value('kdnset_status');
            if($kdnset_status ==1){
                $md_bid = bid;
            }
        }
        $kdniao_express_store = Db::name('kdniao_express_store')->where('aid', aid)->where('bid',$md_bid)->find();

        //门店运力注册查询
        if($kdniao_express_store['kdn_store_code']){
            $queryRes = \app\common\KdniaoExpress::storeStatusQuery(aid, $md_bid, $kdniao_express_store['store_code']);
            //if($queryRes['status'] == 0 ) showmsg($queryRes['msg']);
            if($queryRes['status'] == 1 && $queryRes['data']['storeDetail']){
                $storeDetail = $queryRes['data']['storeDetail'];
                Db::name('kdniao_express_store')->where('aid', aid)->where('bid', $md_bid)->where('id', $kdniao_express_store['id'])->update(['store_detail'=>jsonEncode($storeDetail)]);
            }
            $kdniao_express_store = Db::name('kdniao_express_store')->where('aid', aid)->where('bid',$md_bid)->find();
        }

        //运力
        $psliset = [];
        $psliset[] = ['ddxz'=>'YPBZ','intraCode' => 'ZXQD','intraName' => '优配标准','storeStatus' => 4];
        $psliset[] = ['ddxz'=>'YPTH','intraCode' => 'ZXQD','intraName' => '优配特惠','storeStatus' => 4];
        $psliset[] = ['ddxz'=>'YPZX','intraCode' => 'ZXQD','intraName' => '优配尊享','storeStatus' => 4];

        //所有绑定会员的管理员
        $users = Db::name('admin_user')->where('aid',aid)->where('bid',bid)->where('mid','>',0)->field('id,un')->select()->toArray();
        View::assign('users',$users);

        View::assign('yl_list',$psliset);
        View::assign('ly',$ly??'');
        View::assign('kdniao_express_store',$kdniao_express_store ?? null);
        return View::fetch();
    }

    public function saveset(){
        $info = input('post.info/a');

        $where = [];
        $where[] = ['id','=',$info['id']];
        $where[] = ['aid','=',aid];
        $where[] = ['bid','=',bid];

        if($info['dispatch_type'] == 1 && !$info['specify_express']){
            return json(['status'=>0,'msg'=>'请选择默认配送渠道']);
        }

        $info['updatetime'] = time();

        //无人接单通知
        $info['nojiedan_notice_uids'] = $info['nojiedan_notice_uids']?implode(',',$info['nojiedan_notice_uids']):'';
        if(!$info['nojiedan_notice_uids'] && $info['nojiedan_notice'] && $info['nojiedan_notice'] == 3){
            return json(['status'=>0,'msg'=>'无人接单通知请指定管理员']);
        }
        $info['nojiedan_nodispatch_notice_uids'] = $info['nojiedan_nodispatch_notice_uids']?implode(',',$info['nojiedan_nodispatch_notice_uids']):'';
        if($info['nojiedan_notice'] == 1 && !$info['nojiedan_nodispatch_notice_uids'] && $info['nojiedan_nodispatch_notice'] && $info['nojiedan_nodispatch_notice'] == 3){
            return json(['status'=>0,'msg'=>'无派单人时通知请指定管理员']);
        }
        if($info['nojiedan_notice_times'] && !empty($info['nojiedan_notice_times'])){
            sort($info['nojiedan_notice_times']);
        }else{
            if($info['nojiedan_notice'] && $info['nojiedan_notice']>0) return json(['status'=>0,'msg'=>'请选择无人接单通知时间']);
        }
        $info['nojiedan_notice_times'] = $info['nojiedan_notice_times']?implode(',',$info['nojiedan_notice_times']):'';

        Db::name('kdniao_express_set')->where($where)->update($info);

        \app\common\System::plog('编辑快递鸟设置');
        return json(['status'=>1,'msg'=>'保存成功','url'=>true]);
    }

	//编辑
    public function storeEdit()
    {
        $set_error = '';
        $pzan_button = false;
        $set_config = \app\common\KdniaoExpress::getKdniaoSet(aid, bid);

        if(!$set_config || !$set_config['customer_code'] || !$set_config['api_key']){

            if(bid > 0){
                $set_error = '平台未设置快递鸟配置信息，请联系管理员配置';
                $kdnset_status = Db::name('business')->where('aid', aid)->where('id',bid)->value('kdnset_status');
                if($kdnset_status == 1){
                    if(isset($set_config['status']) && $set_config['status'] == 0 && $set_config['msg']) {
                        $set_error = $set_config['msg'];
                    }else{
                        $set_error = '请先设置快递鸟配置信息';
                    }
                    $pzan_button = true;
                }
            }else{
                if(isset($set_config['status']) && $set_config['status'] == 0 && $set_config['msg']) {
                    $set_error = $set_config['msg'];
                }else{
                    $set_error = '请先设置快递鸟配置信息';
                }
                $pzan_button = true;
            }
        }

        $id = input('param.id/d');
        if(bid == 0){
            $mendian = getAdminSet(aid, '');
        }else{
            $mendian = Db::name('business')->where('aid', aid)->where('id',bid)->find();

            $mendian['tel'] = $mendian['linktel'] ? $mendian['linktel'] : $mendian['tel'];
        }
        $info = Db::name('kdniao_express_store')->where('aid', aid)->where('bid', bid)->find();
        if(empty($info['store_code'])){
            $code = make_rand_code(6, 20);
        }else{
            $code = $info['store_code'];
        }
        if(empty($info)){
            $info = [
                'kdn_store_code' => '',
                'store_code' => $code,
                'store_name' => $mendian['name'],
                'province' => $mendian['province'],
                'city' => $mendian['city'],
                'district' => $mendian['district'],
                'address' => $mendian['address'],
                'longitude' => $mendian['longitude'],
                'id_card_back' => '',
                'id_card_front' => '',
                'handheld_licence_pic' => '',
                'license' => '',
                'latitude' => $mendian['latitude'],
                'contact_name' => $mendian['linkman'] ?? '',
                'contact_mobile' => $mendian['tel'],
                'contact_phone' => $mendian['tel'],
                'lbs_type' => 3,//1：百度地图 2：高德地图 3：腾讯地图
                'shop_picture' => $mendian['pic'],
                'store_goods_type' => 99,
                'status' => 1,
                'mobile' => $mendian['tel'],
            ];
        }else{
            $info['province'] = $info['province_name'];
            $info['city'] = $info['city_name'];
            $info['district'] = $info['area_name'];
        }
        $info['store_area'] = $info['province_name'] . '/' . $info['city_name'] . '/' . $info['area_name'];
        $info['lbs_type'] = 3;
        $config['store_types'] = \app\common\KdniaoExpress::storeTypes();
        $config['lbs_types'] = \app\common\KdniaoExpress::lbsTypes();

        //查询运力
        if($info['kdn_store_code']){
            $queryRes = \app\common\KdniaoExpress::storeStatusQuery(aid, bid, $info['store_code']);
            //if($queryRes['status'] == 0 ) showmsg($queryRes['msg']);
            if($queryRes['status'] == 1 && $queryRes['data']['storeDetail']){
                $storeDetail = $queryRes['data']['storeDetail'];
                Db::name('kdniao_express_store')->where('aid', aid)->where('bid', bid)->where('id', $info['id'])->update(['store_detail'=>jsonEncode($storeDetail)]);
            }
        }

        if(request()->isAjax()){
            $store_detail = Db::name('kdniao_express_store')->where('aid', aid)->where('bid', bid)->value('store_detail');

            $catelist = json_decode($store_detail, true);
            if($catelist){
                foreach ($catelist as $k => $v) {
                    //美团配送（未启用）闪急送（未启用）
                    if(in_array($v['intraCode'],['MTPS','SJS'])){
                        unset($catelist[$k]);
                    }
                }
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>count($catelist),'data'=>$catelist]);
        }

        View::assign('info',$info);
        View::assign('config',$config);
        View::assign('mendian',$mendian);
        View::assign('set_error',$set_error);
        View::assign('pzan_button',$pzan_button);
        return View::fetch();
    }

	public function storeSave(){
        $info = input('post.info/a');
        $kdnSyncType = 0;//0：不同步 1：新增  2修改
        $oldinfo = Db::name('kdniao_express_store')->where('aid', aid)->where('bid', bid)->find();
        $uploadFields = [
            'id_card_front','id_card_back','license','shop_picture','handheld_licence_pic','food_license_pic','medical_equipment_license_pic','second_medical_equipment_license_pic','tabacoo_license_pic','medical_institution_license_pic','medicine_license_pic'
        ];

        if(!$info['id_card_front']){
            return json(['status'=>0,'msg'=>'请上传身份证人像面图片']);
        }
        if(!$info['id_card_back']){
            return json(['status'=>0,'msg'=>'请上传身份证国徽面图片']);
        }
        if(!checkIdCard($info['id_card'])){
            return json(['status'=>0,'msg'=>'身份证号格式不正确']);
        }
        if(!$info['license']){
            return json(['status'=>0,'msg'=>'请上传营业执照图片']);
        }
        if(!$info['shop_picture']){
            return json(['status'=>0,'msg'=>'请上传门店图片图片']);
        }
        if(!$info['handheld_licence_pic']){
            return json(['status'=>0,'msg'=>'请上传店主手持证件照图片']);
        }

        if($info['longitude'] && $info['latitude'] &&  $oldinfo['province_name'] && $oldinfo['city_name']){
            //通过坐标获取省市区
            if($this->sysset_webinfo['map_selection']){
                //高德
                $mapamap = new \app\custom\MapAmap(aid);
                $res = $mapamap->locationToAddress($info['latitude'],$info['longitude']);
            }else{
                //腾讯
                $mapqq = new \app\common\MapQQ(aid);
                $res = $mapqq->locationToAddress($info['latitude'],$info['longitude']);
            }
            Log::write([
                's' => '快递鸟创建门店根据经纬度获取地址：',
                'file_line' => __FILE__.__LINE__,
                '$res' => $res,
            ]);

            if($res && $res['status']==1){

                if($res['province'] && $res['city'] && ($res['province'] != $oldinfo['province_name'] || $res['city'] != $oldinfo['city_name'])){
                    return json(['status'=>0,'msg'=>'仅支持同省同市内的门店地址的修改！请重新选择门店坐标']);
                }
            }
        }

        foreach($uploadFields as $v){
            if(empty($info[$v])){
                $info[$v.'_hash'] = '';
                continue;
            }else if($info[$v]!=$oldinfo[$v]){
                if($info[$v.'_hash']){
                    $info[$v] = $info[$v.'_hash'];
                }else{
                    $res = \app\common\KdniaoExpress::uploadimg(aid,bid,$info[$v]);
                    if($res['status'] == 1){
                        $info[$v.'_hash'] = $res['data']['imageHash'];
                    }else{
                        Log::write($v.'上传图片失败：' . $res['msg']);
                        $info[$v.'_hash'] = '';
                    }
                }
                $postData[$v] = $info[$v] ?? '';
            }
        }
        unset($info['store_area']);

        if($oldinfo){
            // 更新配置
            $xzid = $oldinfo['id'];
            unset($info['id']);

            //清除运力
            $info['store_detail'] = '';

            $info['updatetime'] = time();
            $res  = Db::name('kdniao_express_store')->where('aid', aid)->where('bid', bid)->where('id',$xzid)->update($info);
            if($res){
                $kdnSyncType = $oldinfo['kdn_store_code']? 2: 1;
            }else if(!$oldinfo['kdn_store_code']){
                $kdnSyncType = 1;
                $newcode = $info['store_code'] = make_rand_code(6, 20);
                Db::name('kdniao_express_store')->where('aid', aid)->where('bid', bid)->where('id', $oldinfo['id'])->update(['store_code' => $newcode]);
            }

            \app\common\System::plog('修改快递鸟配送门店'.$oldinfo['id']);
        }else{
            $info['aid'] = aid;
            $info['bid'] = bid;
            $info['createtime'] = time();
            unset($info['id']);
            $kdnSyncType = 1;
            // 新增配置
            $xzid = Db::name('kdniao_express_store')->insertGetId($info);
            \app\common\System::plog('新增快递鸟配送门店'.$xzid);

        }

        // Log::write('快递鸟保存门店');
        // Log::write($info);
        // Log::write($kdnSyncType.'=kdnSyncType');
        if($kdnSyncType == 1){
            // 调用快递鸟创建门店接口
            $result = \app\common\KdniaoExpress::storeCreate(aid, bid, $info);

        }else if($kdnSyncType == 2){
            // Log::write('快递鸟修改门店');
            // 调用快递鸟修改门店接口
            //unset($info['store_code']);
            $result = \app\common\KdniaoExpress::storeUpdate(aid, bid, $info);

        }else{
            //$result = ['status'=>1,'msg'=>'保存成功'];
            return json(['status'=>1,'msg'=>'保存成功']);
        }
        if($kdnSyncType>0 && $result['status'] == 1){
            // 更新配置
            $kdndata = $result['data'];
            Db::name('kdniao_express_store')->where('aid', aid)->where('bid', bid)->where('id', $xzid)->update(['kdn_store_code'=>$kdndata['kdnStoreCode'],'kdn_store_status'=>$kdndata['kdnStoreStatus']]);
            return json(['status'=>1,'msg'=>'保存成功，等待审核','result'=>$result]);
        }else{
            return json(['status'=>0,'msg'=>$result['msg']]);
        }
	}

    //创建订单
	public function addOrder(){
        $ordertype = input('param.ordertype','shop');
        $orderid = input('param.orderid');
        $yuyue_err = input('param.yuyue_err','');
        $order_types = \app\common\KdniaoExpress::getSupportedTypes();
        if(!in_array($ordertype,$order_types)){
            return json(['status'=>0,'msg'=>'当前订单类型不支持']);
        }
        if(bid == 0){
            $order = Db::name($ordertype.'_order')->where('id',$orderid)->where('aid',aid)->find();
        }else{
            $order = Db::name($ordertype.'_order')->where('id',$orderid)->where('aid',aid)->where('bid',bid)->find();
        }
        if(!$order){
            return json(['status'=>0,'msg'=>'订单不存在']);
        }
        if($ordertype=='cycle'){
            //周期购订单需要单独处理
            $order['stage_id'] = input('stage_id');
        }

        $error_msg = '';
        $error_yuyue = '';
        $order['ordertype'] = $ordertype;
        $bid = $order['bid'];
        //查询商品
        $order['item_list'] = \app\common\KdniaoExpress::getOrderGoodsList(aid,$ordertype,$order['id']);

        $kdniao_express_set = \app\common\KdniaoExpress::getKdniaoSet(aid,$bid);
        if(isset($kdniao_express_set['status']) && $kdniao_express_set['status'] == 0 && $kdniao_express_set['msg']){
            //showmsg($kdniao_express_set['msg']);
            $error_msg = $kdniao_express_set['msg'];
        }

        //获取店铺
        $kdniao_express_store = \app\common\KdniaoExpress::getKdniaoStore(aid,$bid);
        if(isset($kdniao_express_store['status']) && $kdniao_express_store['status'] == 0 && $kdniao_express_store['msg']){
            //showmsg($kdniao_express_store['msg']);
            $error_msg = $kdniao_express_store['msg'];
        }

        //预约单推送失败改为立即单推送
        if($yuyue_err){
            $order['freight_time'] = '';
        }

        //提交
        if(request()->isPost()){
            $info = input('param.info/a');

            if(isset($kdniao_express_set['status']) && $kdniao_express_set['status'] == 0 && $kdniao_express_set['msg']){
                return json($kdniao_express_set);
            }

            if(isset($kdniao_express_store['status']) && $kdniao_express_store['status'] == 0 && $kdniao_express_store['msg']){
                return json($kdniao_express_store);
            }

            if (!$order){
                return json(['status'=>0,'msg'=>'订单不存在']);
            }
            if($ordertype=='cycle'){
                $order_stage = Db::name('cycle_order_stage')->where('aid', aid)->where('id', $info['stage_id'])->find();
                if ($order_stage['status'] != 1 ){
                    return json(['status'=>0,'msg'=>'当前订单状态不可操作配送1']);
                }
            }else{
                if ($order['status'] != 1 && $order['status'] != 12){
                    return json(['status'=>0,'msg'=>'当前订单状态不可操作配送2']);
                }
            }


            if(empty($info['total_weight'])){
                return json(['status'=>0,'msg'=>'请填写物品总重量']);
            }

            if(empty($info['total_volume'])){
                return json(['status'=>0,'msg'=>'请填写物品总体积']);
            }

            if($info['insured'] == 1 ){
                if( $info['declared_value'] <= 0){
                    return json(['status'=>0,'msg'=>'请填写物品价值金额']);
                }

                $getGoodsPl = \app\common\KdniaoExpress::getGoodsPl();
                if($info['goods_jz']){
                    foreach ($getGoodsPl as $k=>$v){
                        if(($v['name'] == $info['goods_jz']) && ($info['declared_value'] > $v['value'])){
                            return json(['status'=>0,'msg'=>'物品价值不能高于最高保价金额']);
                        }
                    }
                }

            }

            if($bid > 0 && $info['business_total_amount'] > 0){
                $b_money = Db::name('business')->where('aid', aid)->where('id',$bid)->value('money');
                if($info['business_total_amount'] > $b_money){
                    return json(['status'=>0,'msg'=>'商户余额不足无法推单']);
                }
            }

            //预约单推送失败改为立即单推送
            if($info['error_yuyue']){
                $order['freight_time'] = '';
            }

            if(\app\common\Order::hasOrderGoodsTable($ordertype)){
                $order['procount'] = Db::name($ordertype.'_order_goods')->where('orderid',$order['id'])->sum('num');
            }else{
                $order['procount'] = $order['num'] ?? 1;
            }

            //获取intra_code和product_type_code产品组合
            $intar_arr = \app\common\KdniaoExpress::getIntraCode($info['intra_code']);

            $insurance_money = str_replace("元", "", $info['insurance_money']);

            $postdata = [
                'total_num' => $info['total_num'] ?? 1,//物品数量
                'total_weight' => $info['total_weight'] ?? 1,//重量
                'total_volume' => $info['total_volume'] ?? 1,//体积
                'insured' => $info['insured'] ?? 0,//是否保价
                'declared_value' => $info['declared_value'] ?? '',//保价金额
                'intra_code' => $intar_arr['intra_code'] ?? '',//即时配编码
                'product_type_code' => $intar_arr['product_type_code'] ?? '',//产品类型编码
                'total_amount' => $info['total_amount'] ?? 0,//预估运费
                'insurance_money' => $insurance_money ?? 0,//保价金额
            ];
            $rs = \app\common\KdniaoExpress::addOrder($order,$postdata,false);

            if($rs['status'] == 1 ){
                if($bid > 0 && $info['business_total_amount'] > 0){
                    //扣除商家余额
                    $business_total_amount = $info['business_total_amount'];
                    $business_total_amount_fuwu = $info['business_total_amount_fuwu'];
                    if($business_total_amount_fuwu>0){
                        $business_total_amount = bcsub($business_total_amount,$business_total_amount_fuwu,2);
                    }
                    \app\common\Business::addmoney(aid,$bid,-$business_total_amount,'快递鸟配送费扣除，订单号：'.$order['ordernum'],false,'kdniao_express_addorder',$rs['data']['kdnOrderCode']);
                    if($business_total_amount_fuwu>0){
                        \app\common\Business::addmoney(aid,$bid,-$business_total_amount_fuwu,'快递鸟配送服务费扣除，订单号：'.$order['ordernum'],false,'kdniao_express_addorder_fuwu',$rs['data']['kdnOrderCode']);
                    }
                    //记录扣除商家的余额金额
                    Db::name($ordertype.'_order')->where('aid',$order['aid'])->where('id',$order['id'])->update(['kdn_freight_price_business' => $info['business_total_amount']]);
                }

                \app\common\System::plog('快递鸟即时配送订单推单'.$orderid);
            }

            return json($rs);
        }

        if(empty($error_msg)){

            //配送方式
            $expressList = [];
            $expressList[] = ['ddxz'=>'YPBZ','intraCode' => 'ZXQD','intraName' => '优配标准','storeStatus' => 4];
            $expressList[] = ['ddxz'=>'YPTH','intraCode' => 'ZXQD','intraName' => '优配特惠','storeStatus' => 4];
            $expressList[] = ['ddxz'=>'YPZX','intraCode' => 'ZXQD','intraName' => '优配尊享','storeStatus' => 4];

            //$kdniao_express_set的specify_express排在最前面
            if(!empty($kdniao_express_set['specify_express'])){
                foreach($expressList as $k => $v){
                    if($v['ddxz'] == $kdniao_express_set['specify_express']){
                        $item = $expressList[$k];
                        unset($expressList[$k]);
                        array_unshift($expressList, $item);
                        break;
                    }
                }
            }

            //店铺开通的送方式
//            $store_detail = json_decode($kdniao_express_store['store_detail'], true);
//            if ($store_detail) {
//                foreach ($store_detail as $k => &$v) {
//                    if ($v['storeStatus'] == 4) {
//                        $v['ddxz'] =  $v['intraCode'];
//                        $expressList[] = $v;
//                    }
//                }
//            }

            View::assign('expressList',$expressList ?? []);

            //查询重量
            $weight = \app\common\KdniaoExpress::getweight(aid,$order,$ordertype);//默认一千克

            $total_weight = $weight['weight'] ?? 1;//重量，单位kg，
            $total_volume = 1;//体积立方厘米
            $total_num = $weight['num'] ?? 1;
            $goods_money = $weight['goods_money'] ?? '';


            $store_goods_type_name = \app\common\KdniaoExpress::storeTypes($kdniao_express_store['store_goods_type']);
            View::assign('store_goods_type_name',$store_goods_type_name);

            $getGoodsPl = \app\common\KdniaoExpress::getGoodsPl();
            View::assign('getGoodsPl',$getGoodsPl);

            View::assign('total_weight',$total_weight);
            View::assign('total_volume',$total_volume);
            View::assign('total_num',$total_num);
            View::assign('goods_money',$goods_money);
            View::assign('orderid',$orderid);
            View::assign('ordertype',$ordertype);
            //周期购专用
            View::assign('stage_id',$order['stage_id']);

            //预下单
            $prepostdata = [
                'total_num' => $total_num ?? 1,//物品数量
                'total_weight' => $total_weight,//重量
                'total_volume' => $total_volume,//体积
                'intra_code' => 'ZXQD',//即时配编码  预下单默认优配标准
                'product_type_code' => 'YPBZ',//产品类型编码 预下单默认优配标准
            ];
            $rs = \app\common\KdniaoExpress::orderPreCreate($order,$prepostdata);

            if($rs['status'] == 1){
                if($rs['data'][0]['resultCode'] != 100){
                    $res_msg = $rs['data'][0]['remark'] ?? '快递鸟错误';
                    if( $res_msg  == '里程超出计费里程上限，请重新编辑地址'){
                        $res_msg = '里程超出快递鸟计费里程上限，无法下单';
                    }

                    //预约单推送失败
                    if(strpos($res_msg, '预约时间非法') !== false){
                        $error_yuyue = 1;
                        $res_msg = '预约单预下单失败';
                    }
                    //showmsg($res_msg);
                    $error_msg = $res_msg;
                }

                $totalAmount = $rs['data'][0]['actualTotalFee'] ?? 0;//预估运费

                //获取商户使用平台设置应扣去的费用
                if($order['bid'] > 0){
                    $res_freight = \app\common\KdniaoExpress::businessSetJiajia($order['aid'],$order['bid'],$totalAmount,0,1);
                    $business_total_amount = $res_freight['kdn_freight_fee'];
                    $business_total_amount_fuwu = $res_freight['kdn_freight_fee_fuwu'];
                    if($business_total_amount > 0 && $business_total_amount != $totalAmount){
                        $totalAmount = $business_total_amount;
                    }
                }


                $totalWeight = $rs['data'][0]['totalWeight'] ?? 1;//总重量，单位kg
                $totalDistance = $rs['data'][0]['totalDistance'] ?? 0;//总距离，单位米
                View::assign('total_amount',$totalAmount ?? 0);
                View::assign('business_total_amount',$business_total_amount ?? 0);
                View::assign('business_total_amount_fuwu',$business_total_amount_fuwu ?? 0);
                View::assign('total_weight',$totalWeight ?? 1);
                View::assign('total_distance',$totalDistance ?? 0);
            }else{
                //showmsg($rs['msg']);
                $error_msg = $rs['msg'];
            }
        }

        View::assign('error_msg',$error_msg ?? '');
        View::assign('error_yuyue',$error_yuyue ?? '');

        return View::fetch();
    }

    //根据配送方式预下单
    public function getOrderPre(){

        $ordertype = input('param.ordertype','shop');
        $orderid = input('param.orderid');
        $kdn_order_id = input('param.kdn_order_id','');
        $total_num = input('param.total_num');
        $total_volume = input('param.total_volume');
        $intra_code = input('param.intra_code');
        $total_weight = input('param.total_weight');
        $yuyue_err = input('param.yuyue_err',0);
        $declared_value = input('param.declared_value');
        $insured = input('param.insured');//是否保价
        $order_types = \app\common\KdniaoExpress::getSupportedTypes();
        if(!in_array($ordertype,$order_types)){
            return json(['status'=>0,'msg'=>'当前订单类型不支持']);
        }
        if($kdn_order_id){
            $kdn_order = Db::name('kdniao_express_order')->where('aid',aid)->where('id',$kdn_order_id)->where('order_method','create')->find();
            if(!$kdn_order){
                return json(['status'=>0,'msg'=>'配送单不存在']);
            }

            $orderid = $kdn_order['orderid'];
            $ordertype = $kdn_order['ordertype'];

            $expressList = [];
            $expressList[] = ['ddxz'=>'YPBZ','intraCode' => 'ZXQD','intraName' => '优配标准','storeStatus' => 4];
            $expressList[] = ['ddxz'=>'YPTH','intraCode' => 'ZXQD','intraName' => '优配特惠','storeStatus' => 4];
            $expressList[] = ['ddxz'=>'YPZX','intraCode' => 'ZXQD','intraName' => '优配尊享','storeStatus' => 4];

            $kdniao_express_store = \app\common\KdniaoExpress::getKdniaoStore($kdn_order['aid'],$kdn_order['bid']);

            // 使用已保存订单的值作为未传参时的默认值
            if(!$total_weight) $total_weight = $kdn_order['total_weight'];
            if(!$total_volume) $total_volume = $kdn_order['total_volume'];
            if($insured === null || $insured === '') $insured = $kdn_order['insured'];
            if(!$declared_value) $declared_value = $kdn_order['declared_value'];

            //店铺开通的送方式
//            $store_detail = json_decode($kdniao_express_store['store_detail'], true);
//            if ($store_detail) {
//                foreach ($store_detail as $k => &$v) {
//                    if ($v['storeStatus'] == 4) {
//                        $v['ddxz'] =  $v['intraCode'];
//                        $expressList[] = $v;
//                    }
//                }
//            }
        }

        if(bid == 0){
            $order = Db::name($ordertype.'_order')->where('id',$orderid)->where('aid',aid)->find();
        }else{
            $order = Db::name($ordertype.'_order')->where('id',$orderid)->where('aid',aid)->where('bid',bid)->find();
        }
        //预约单推送失败改为立即单推送
        if($yuyue_err && $yuyue_err == 1){
            $order['freight_time'] = '';
        }

        if($intra_code){
            //获取intra_code和product_type_code产品组合
            $intar_arr = \app\common\KdniaoExpress::getIntraCode($intra_code);
        }

        //预下单
        $prepostdata = [
            'appointment_type' => 0,//0：立即单、1：预约单
            'total_num' => $total_num ?? 1,//物品数量
            'total_weight' => $total_weight ?? 1,//重量
            'total_volume' => $total_volume,//体积
            'intra_code' => 'ZXQD',//即时配编码  预下单默认优配标准
            'product_type_code' => 'YPBZ',//产品类型编码 预下单默认优配标准
        ];

        //是否有默认的
        if($kdn_order_id && $kdn_order){
            $prepostdata['intra_code'] = $kdn_order['intra_code'] ?? '';//即时配编码
            $prepostdata['product_type_code'] = $kdn_order['product_type_code'] ?? '';//即时配编码
        }

        //物品价值
        if($insured == 1 && $declared_value){
            $prepostdata['insured'] = $insured;//物品价值
            $prepostdata['declared_value'] = $declared_value;//物品价值
        }

        //选择的配送方式
        if($intra_code && $intar_arr){
            $prepostdata['intra_code'] = $intar_arr['intra_code'] ?? '';//即时配编码
            $prepostdata['product_type_code'] = $intar_arr['product_type_code'] ?? '';//即时配编码
        }

        $order['ordertype'] = $ordertype;
        $rs = \app\common\KdniaoExpress::orderPreCreate($order,$prepostdata);
        if($rs['status'] != 1){
            return json($rs);
        }

        if($rs['data'][0]['resultCode'] != 100){
            $res_msg = $rs['data'][0]['remark'] ?? '快递鸟错误';
            if( $res_msg  == '里程超出计费里程上限，请重新编辑地址'){
                $res_msg = '里程超出快递鸟计费里程上限，无法下单';
            }

            //预约单推送失败
            if(strpos($res_msg, '预约时间非法') !== false){
                $error_yuyue = 1;
                $res_msg = '预约单预下单失败';
            }
            //showmsg($res_msg);
            return json(['status'=>$error_yuyue ? -1 : 0,'msg'=>$res_msg,'error_yuyue'=>$error_yuyue ?? 0]);
            $error_msg = $res_msg;
        }

        $freight_fee = $rs['data'][0]['actualTotalFee'] ?? 0;

        //获取商户使用平台设置应扣去的费用
        if($order['bid'] > 0){
            $business_total_amount = \app\common\KdniaoExpress::businessSetJiajia($order['aid'],$order['bid'],$freight_fee,0);

            if($business_total_amount > 0 && $business_total_amount != $freight_fee){
                $freight_fee = $business_total_amount;
            }
        }

        $psqd = \app\common\KdniaoExpress::getIntraCodeName($kdn_order['product_type_code'],$kdn_order['intra_code']);

        $response = [
            'status' => 1,
            'total_amount' => $freight_fee,//预估运费
            'business_total_amount' => $business_total_amount ?? 0,//要扣除商家的运费费用
            'total_weight' => $rs['data'][0]['totalWeight'] ?? 1,//总重量，单位kg
            'total_distance' => $rs['data'][0]['totalDistance'] ?? 0,//总距离，单位米
            'express_list' => $expressList ?? [],//配送渠道
            'yuyue_err' => $yuyue_err ?? 0,
            'insurance_fee' =>$rs['data'][0]['insuranceFee'] ? $rs['data'][0]['insuranceFee'].'元' : '',//保价金额
            'currentChannel' =>$psqd['ddxz'],
        ];
        if($kdn_order_id && $kdn_order){
            $response['saved_total_weight'] = $kdn_order['total_weight'];
            $response['saved_total_volume'] = $kdn_order['total_volume'];
            $response['saved_insured'] = $kdn_order['insured'];
            $response['saved_declared_value'] = $kdn_order['declared_value'];
        }
        return json($response);
    }

    //配送订单列表
    public function orderList(){
        $reasonArr = \app\common\KdniaoExpress::orderCancelCode();
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = 'p.'.input('param.field').' '.input('param.order');
            }else{
                $order = 'p.id desc';
            }
            $bid = bid;
            $where = array();
            $where[] = ['p.aid','=',aid];
            $where[] = ['p.order_method','=','create'];
            //if($bid > 0){
                $where[] = ['p.bid','=',$bid];
           // }

            if(input('param.nickname')) $where[] = ['p.mid|m.nickname|m.tel|m.realname|m.card_code','like','%'.input('param.nickname').'%'];
            if(input('param.mid')) $where[] = ['p.mid','=',input('param.mid')];
            if(input('param.ordernum')) $where[] = ['p.ordernum|p.kdn_order_code','like','%'.input('param.ordernum').'%'];
            if(input('param.ordertype')) $where[] = ['p.ordertype','=',input('param.ordertype')];
            if(input('?param.order_status') && input('param.order_status')!=='') $where[] = ['p.order_status','=',input('param.order_status')];

            $count = 0 + Db::name('kdniao_express_order')->alias('p')
                    ->leftJoin('member m','m.id=p.mid')
                    ->leftJoin('business b','b.id=p.bid')
                    ->where($where)->count();
            $data = Db::name('kdniao_express_order')->alias('p')
                ->leftJoin('member m','m.id=p.mid')
                ->leftJoin('business b','b.id=p.bid')
                ->where($where)
                ->field('p.*,m.nickname,m.headimg,b.name as bname')
                ->page($page,$limit)->order($order)->select()->toArray();
            foreach($data as $k=>&$v){
                $v['member'] = ['id'=>$v['mid'],'headimg'=> $v['headimg'],'nickname'=> $v['nickname']];

                if(!$v['bname']){
                    $v['bname'] = '平台';
                }

                $v['receiver'] = $v['receiver']?json_decode($v['receiver'],true):'';
                $v['total_weight'] = $v['total_weight'] ? sprintf('%g',$v['total_weight']).'kg' : '';
                $v['total_volume'] = $v['total_volume'] ? sprintf('%g',$v['total_volume']).'m³' : '';
                $v['total_amount'] = $v['total_amount'] ? sprintf('%g',$v['total_amount']) : 0;
                $v['addition_total_amount'] = $v['addition_total_amount'] ? sprintf('%g',$v['addition_total_amount']) : 0;
                $v['actual_total_fee'] = $v['actual_total_fee'] ? sprintf('%g',$v['actual_total_fee']) : 0;

                $goods_list = \app\common\KdniaoExpress::getOrderGoodsList(aid,$v['ordertype'],$v['orderid']);
                $v['o_createtime'] = Db::name($v['ordertype'].'_order')->where('aid',aid)->where('id',$v['orderid'])->value('createtime');

                $goodsdata=[];
                $goodsdata_length = count($goods_list);
                foreach($goods_list as $key => $og){
                    if($key > 2){
                        $goodshtml = '<div class="order-goods-item hide">';
                    }else{
                        $goodshtml = '<div class="order-goods-item">';
                    }
                    if($v['ordertype'] == 'scoreshop'){
                        $goodshtml .= '<div class="table-imgbox"><img src="'.$og['pic'].'"></div>'.
                            '<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
                            '<div class="proname">'.$og['goodsname'].'</div>'.
                            '<div style="padding-top:0px;color:#f60"><span style="color:#888">'.$og['ggname'].'</span></div>'.
                            '<div style="padding-top:0px;color:#f60;">￥'.$og['money_price'].'+'.$og['score_price'].t('积分').' × '.$og['goodsnum'].'</div>'.
                            '</div>';
                    }else{
                        $goodshtml .= '<div class="table-imgbox"><img src="'.$og['pic'].'"></div>'.
                            '<div style="float: left;width:160px;margin-left: 10px;white-space:normal;line-height:16px;">'.
                            '<div class="proname">'.$og['goodsname'].'</div>'.
                            '<div style="padding-top:0px;color:#f60"><span style="color:#888">'.$og['ggname'].'</span></div>'.
                            '<div style="padding-top:0px;color:#f60;">￥'.$og['sell_price'].' × '.$og['goodsnum'].'</div>'.
                            '</div>';
                    }
                    $goodshtml.='</div>';
                    if($key > 2 && $key+1 == $goodsdata_length){
                        $goodshtml.='<div style="clear:both;margin:10px auto 0;width: 50px;cursor: pointer;text-align: center;user-select:none;color:#080" onclick="putAway(this)">展开 &#9660</div>';
                    }
                    $goodsdata[] = $goodshtml;
                }
                $v['goodsdata'] = implode('',$goodsdata);

                $canAddition = $canCancel = $updatePs= false;

                if($v['order_status'] == 100){
                    $canAddition = true;//待接单下可以取消可以加价
                    $updatePs = true;//待接单下可以更换配送方式
                }

                //配送之前可以取消
                if($v['order_status'] < 300){
                    $canCancel = true;
                }
                $v['canAddition'] = $canAddition;
                $v['canCancel'] = $canCancel;
                $v['updatePs'] = $updatePs;

                //配送单状态
                $status_str = \app\common\KdniaoExpress::orderStatus($v['order_status']);
                $status_extra = '';

                if($v['order_status'] == 500){//已取消
                    //取消原因
                    $cancel_reason = '';
                    if($v['cancel_reason']){
                        $cancel_reason = '('.$v['cancel_reason'].')';
                    }
                    $v['can_cancel_yuany'] = $reasonArr[$v['cancel_code']]. $cancel_reason;
                    $status_extra = $v['can_cancel_yuany'];

                }else if($v['order_status'] == 600){ //下单失败
                    if($v['remark']){
                        $status_extra = $v['remark'];
                    }
                }
                $v['order_status_str'] = $status_str??'未接单';
                //状态附加信息来自第三方 cancel_reason/remark，转义后再透传给前端表格，避免 XSS
                $v['order_status_extra'] = $status_extra !== '' ? htmlspecialchars($status_extra, ENT_QUOTES) : '';

                //是否保价
                if($v['insured'] == 1){
                    $insured_text = '保价费：￥'.sprintf('%g', $v['insurance_money'] ?? 0).'（物品价值：￥'.sprintf('%g', $v['declared_value'] ?? 0).'）';
                }else{
                    $insured_text = '未保价';
                }
                $v['insured_text'] = $insured_text;

                //主动查询订单实付价格信息
                if($v['actual_total_fee'] == 0 && $v['order_status'] == 500){
                    $order_info = \app\common\KdniaoExpress::orderQuery($v['aid'],$v['bid'],$v['kdn_order_code']);
                    if($order_info['status'] == 1 && $order_info['data']['actualTotalFee']){
                        $v['actual_total_fee'] = $order_info['data']['actualTotalFee'];
                    }
                }

                $psqd = \app\common\KdniaoExpress::getIntraCodeName($v['product_type_code'],$v['intra_code']);
                $v['psqd'] = $psqd['name'];
                $v['ordertype_name'] = \app\common\Order::getOrderTypeName($v['ordertype'],1);

                $v['un'] = '';
                if($v['uid']){
                    $v['un'] = Db::name('admin_user')->where('id',$v['uid'])->where('aid',aid)->value('un');
                }

            }
            unset($v);
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
        }

        $orderMethodArr = ['create'=>'派单','pre_create'=>'预下单'];
        $orderStatusList = \app\common\KdniaoExpress::orderStatus();
        //订单类型筛选
        $kdniaoOrderTypeList = [];
        $order_types = \app\common\KdniaoExpress::getSupportedTypes();
        foreach($order_types as $kdniao_support_type){
            if(bid>0){
                if(!getcustom('business_scoreshop') && $kdniao_support_type=='scoreshop'){
                    continue;
                }
            }
            $kdniaoOrderTypeList[$kdniao_support_type] = \app\common\Order::getOrderTypeName($kdniao_support_type);
        }
        View::assign('kdniaoOrderTypeList',$kdniaoOrderTypeList);
        View::assign('reasonArr',$reasonArr);
        View::assign('orderMethodArr',$orderMethodArr);
        View::assign('orderStatusList',$orderStatusList);
        View::assign('bid',bid);
        return View::fetch();
    }

    public function order_excel(){

        $page = input('param.page');
        $limit = input('param.limit');

        if(input('param.field') && input('param.order')){
            $order = 'p.'.input('param.field').' '.input('param.order');
        }else{
            $order = 'p.id desc';
        }
        $bid = bid;
        $where = array();
        $where[] = ['p.aid','=',aid];
        $where[] = ['p.order_method','=','create'];
        //if($bid > 0){
            $where[] = ['p.bid','=',$bid];
        //}

        $reasonArr = \app\common\KdniaoExpress::orderCancelCode();

        if(input('param.nickname')) $where[] = ['p.mid|m.nickname|m.tel|m.realname|m.card_code','like','%'.input('param.nickname').'%'];
        if(input('param.mid')) $where[] = ['p.mid','=',input('param.mid')];
        if(input('param.ordernum')) $where[] = ['p.ordernum|p.kdn_order_code','like','%'.input('param.ordernum').'%'];
        if(input('?param.order_status') && input('param.order_status')!=='') $where[] = ['p.order_status','=',input('param.order_status')];
        if(input('param.ordertype')) $where[] = ['p.ordertype','=',input('param.ordertype')];
        $count = 0 + Db::name('kdniao_express_order')->alias('p')
                ->leftJoin('member m','m.id=p.mid')
                ->where($where)->count();
        $data = Db::name('kdniao_express_order')->alias('p')
            ->leftJoin('member m','m.id=p.mid')
            ->where($where)
            ->field('p.*,m.nickname,m.headimg')
            ->page($page,$limit)->order($order)->select()->toArray();
        //订单类型
        $kdniaoOrderTypeList = [];
        $order_types = \app\common\KdniaoExpress::getSupportedTypes();
        foreach($order_types as $kdniao_support_type){
            if(bid>0){
                if(!getcustom('business_scoreshop') && $kdniao_support_type=='scoreshop'){
                    continue;
                }
            }
            $kdniaoOrderTypeList[$kdniao_support_type] = \app\common\Order::getOrderTypeName($kdniao_support_type);
        }
        $title = array('下单人','订单类型','订单编号','下单时间','递鸟配送编号','推单时间','商品信息','收货信息','总重量','总体积','是否保价','金额','配送渠道','派单方式','状态');
        $extel_data = [];
        foreach($data as $k=>&$v){
            $v['member'] = ['id'=>$v['mid'],'headimg'=> $v['headimg'],'nickname'=> $v['nickname']];

//                $v['orderinfo'] = json_decode($v['orderinfo'],true);
//                $v['binfo'] = json_decode($v['binfo'],true);
//                $v['prolist'] = json_decode($v['prolist'],true);

            $v['receiver'] = $v['receiver']?json_decode($v['receiver'],true):'';
            $v['total_weight'] = $v['total_weight'] ? sprintf('%g',$v['total_weight']).'kg' : '';
            $v['total_volume'] = $v['total_volume'] ? sprintf('%g',$v['total_volume']).'m³' : '';
            $v['total_amount'] = $v['total_amount'] ? sprintf('%g',$v['total_amount']) : 0;
            $v['addition_total_amount'] = $v['addition_total_amount'] ? sprintf('%g',$v['addition_total_amount']) : 0;
            $v['actual_total_fee'] = $v['actual_total_fee'] ? sprintf('%g',$v['actual_total_fee']) : 0;

            $goods_list = \app\common\KdniaoExpress::getOrderGoodsList(aid,$v['ordertype'],$v['orderid'],$bid);
            $v['o_createtime'] = Db::name($v['ordertype'].'_order')->where('aid',aid)->where('bid',$bid)->where('id',$v['orderid'])->value('createtime');

            //商品
            $xm=array();
            foreach($goods_list as $gg){
                $xm[] = $gg['goodsname']."/".$gg['ggname']."(￥".$gg['sell_price'].") × ".$gg['goodsnum']."；";
            }

            //配送单状态
            $status_str = \app\common\KdniaoExpress::orderStatus($v['order_status']);

            if($v['order_status'] == 500){//已取消
                //取消原因
                $cancel_reason = '';
                if($v['cancel_reason']){
                    $cancel_reason = '('.$v['cancel_reason'].')';
                }
                $v['can_cancel_yuany'] = $reasonArr[$v['cancel_code']]. $cancel_reason;
                $status_str .= "，".$v['can_cancel_yuany'];

            }else if($v['order_status'] == 600){ //下单失败
                if($v['remark']){
                    $status_str .= "，".$v['remark'];
                }
            }
            $v['order_status_str'] = $status_str??'未接单';

            //是否保价
            if($v['insured'] == 1){
                $insured_text = '保价费：￥'.sprintf('%g', $v['insurance_money'] ?? 0).'（物品价值：￥'.sprintf('%g', $v['declared_value'] ?? 0).'）';
            }else{
                $insured_text = '未保价';
            }
            $v['insured_text'] = $insured_text;

            //主动查询订单实付价格信息
            if($v['actual_total_fee'] == 0 && $v['order_status'] == 500){
                $order_info = \app\common\KdniaoExpress::orderQuery($v['aid'],$v['bid'],$v['kdn_order_code']);
                if($order_info['status'] == 1 && $order_info['data']['actualTotalFee']){
                    $v['actual_total_fee'] = $order_info['data']['actualTotalFee'];
                }
            }

            //金额
            $amount= [];
            $amount[] = '预估：￥'.$v['total_amount']."；";
            $amount[] = '加价：￥'.$v['addition_total_amount']."；";
            $amount[] = '实付：￥'.$v['actual_total_fee']."；";

            $psqd = \app\common\KdniaoExpress::getIntraCodeName($v['product_type_code'],$v['intra_code']);

            $extel_data[] = [
                !$v['member'] ? '' : $v['member']['nickname']."(ID:".$v['member']['id'].")",
                $kdniaoOrderTypeList[$v['ordertype']],
                $v['ordernum'],
                !empty($v['o_createtime'])?date("Y-m-d H:i:s",$v['o_createtime']):'',
                $v['kdn_order_code'],
                !empty($v['createtime'])?date("Y-m-d H:i:s",$v['createtime']):'',
                implode("\r\n",$xm),
                $v['receiver']['name'].'('.$v['receiver']['mobile'].') '.$v['receiver']['address'],
                $v['total_weight'],
                $v['total_volume'],
                $v['insured_text'],
                implode("\r\n",$amount),
                $psqd['name'],
                $v['is_auto'] == 1 ? '自动派单' : '手动派单',
                $v['order_status_str'],
            ];
        }
        unset($v);

        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$extel_data,'title'=>$title]);
        $this->export_excel($title,$extel_data);
        exit();

    }

    //取消配送单
    public function orderCancel(){
        $post = input('post.');
        $id = $post['orderid']??0;
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['bid','=',bid];
        $where[] = ['id','=',$id];
        $kdniao_express_order = Db::name('kdniao_express_order')->where($where)->find();
        if(!$kdniao_express_order){
            return json(['status'=>0,'msg'=>'配送单不存在']);
        }
        if($kdniao_express_order['order_status'] == 500){
            return json(['status'=>0,'msg'=>'配送单已是取消状态']);
        }

        if($kdniao_express_order['order_status'] >= 300){
            return json(['status'=>0,'msg'=>'当前配送单状态不可取消']);
        }

        $post['cancelType'] = 3;//取消发起人 1：下单人  2：平台  3：商家
        $res = \app\common\KdniaoExpress::orderCancel($kdniao_express_order,$post);
        if($res['status']==1){
            Db::name('kdniao_express_order')->where('id',$kdniao_express_order['id'])->update(['cancel_time'=>date('Y-m-d H:i:s',time()),'cancel_type'=>$post['cancelTypeCode'],'cancel_code'=>$post['cancelCode'],'cancel_reason'=>$post['cancelReason'],'order_status'=>500,'closetime'=>time()]);

            //取消订单返回已支付状态待发货状态
            Db::name($kdniao_express_order['ordertype'].'_order')->where('aid',$kdniao_express_order['aid'])->where('bid',$kdniao_express_order['bid'])->where('id',$kdniao_express_order['orderid'])->update(['express_com'=>'','express_no'=>'','send_time'=>'','status'=>1,'kdniao_express_order_id' => 0]);
            if(\app\common\Order::hasOrderGoodsTable($kdniao_express_order['ordertype'])){
                Db::name($kdniao_express_order['ordertype'].'_order_goods')->where('orderid',$kdniao_express_order['orderid'])->where('aid',$kdniao_express_order['aid'])->where('bid',$kdniao_express_order['bid'])->update(['status'=>1]);
            }

            Db::name('peisong_order')->where('aid',aid)->where('kdniao_express_order_id',$kdniao_express_order['id'])->update(['status'=>10]);

            if($kdniao_express_order['bid'] > 0){
                //获取商户快递鸟扣除费用
                $kdn_business_sum_money = Db::name('business_moneylog')->where('ordernum',$kdniao_express_order['kdn_order_code'])->where('aid',aid)->where('bid',$kdniao_express_order['bid'])->where('money','<',0)->where('type','like','kdniao_express%')->sum('money');
                $kdn_business_sum_money = abs($kdn_business_sum_money);

                if($kdn_business_sum_money){
                    //如果有取消扣费
                    $kcmsg = '';
                    if($res['data']['totalFee'] > 0){
                        //减去快递鸟扣除的费用
                        $kdn_business_sum_money = bcsub ($kdn_business_sum_money,$res['data']['totalFee'],2);
                        $kcmsg = "(扣除取消违约金:".$res['data']['totalFee'].")";
                    }

                    $kdn_business_sum_money = ($kdn_business_sum_money < 0) ? 0 : $kdn_business_sum_money;

                    if($kdn_business_sum_money > 0){
                        //返还商家余额
                        \app\common\Business::addmoney(aid,$kdniao_express_order['bid'],$kdn_business_sum_money,'快递鸟配送单取消返还'.$kcmsg.'，订单号：'.$kdniao_express_order['ordernum'],false,'kdniao_express_fh',$kdniao_express_order['kdn_order_code']);
                    }
                }
            }
        }
        \app\common\System::plog('取消快递鸟配送单['.$id.']');
        return json($res);
    }

    //获取加价类型
    public function getorderAddition(){
        $id = input('param.id/d');
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['bid','=',bid];
        $where[] = ['id','=',$id];
        $order = Db::name('kdniao_express_order')->where($where)->find();
        if(!$order){
            return json(['status'=>0,'msg'=>'配送单不存在']);
        }

        $res = \app\common\KdniaoExpress::orderAdditionTypes($order['aid'],$order['bid'],$order['kdn_order_code']);
        //转数组类型,兼容uni-data-select
        if($res['status'] == 1) {
            $newdata = [];
            $data = $res['data'];
            if ($data['code'] === true) {
                $additionTypes = $data['additionTypes'];
                $newdata = [
                    'kdnOrderCode' => $data['kdnOrderCode'],
                    'additionTypes' => \app\common\KdniaoExpress::formatArrayByField($additionTypes, 'additionTypeName', 'additionTypeCode'),
                    'additionAmount' => 1,
                    'additionTypeCode' => '',
                ];
            }
            //订单的加价
            $addition = \app\common\KdniaoExpress::orderAdditionQuery($order['aid'], $order['bid'], $newdata['kdnOrderCode']);

            return json(['status' => 1, 'msg' => '获取成功', 'data' => $newdata, 'addition' => $addition]);
        }
    }

    //配送单加价
    public function orderAddition(){
        $id = input('param.orderid');
        $where = [];
        $bid = bid;
        $where[] = ['aid','=',aid];
        $where[] = ['bid','=',$bid];
        $where[] = ['id','=',$id];
        $order = Db::name('kdniao_express_order')->where($where)->find();
        if(!$order){
            return json(['status'=>0,'msg'=>'配送单不存在']);
        }
        //查找加价的订单
        $post = input('post.');
        if(empty($post['additionTypeCode'])){
            return json(['status'=>0,'msg'=>'请选择加价类型']);
        }
        if(empty($post['additionAmount'])){
            return json(['status'=>0,'msg'=>'请输入加价金额']);
        }

        if(!$this->isIntegerAmount($post['additionAmount'])){
            return json(['status'=>0,'msg'=>'加价金额必须是整数']);
        }

        //若使用平台配置扣除商户余额
        $business = Db::name('business')->where('aid', aid)->where('id',$bid)->field('kdnset_status,money')->find();
        if($bid > 0 && $business['kdnset_status'] == 0 && ($business['money'] < $post['additionAmount'])){//使用平台配置
            return json(['status'=>0,'msg'=>'商户余额不足，无法加价']);
        }

        $res = \app\common\KdniaoExpress::orderAddition($order,$post);
        $addition = $order['addition']?json_decode($order['addition'],true):[];
        if($res['status']==1){
            //同步保存加价数据
            $addition[] = [
                'additionTypeCode'=>$post['additionTypeCode'],
                'additionTypeName'=>$res['data']['additionTypeName'],
                'additionAmount'=>$res['data']['additionAmount'],
                'additionRemark'=>$post['remark']??'',
                'additionTime'=>date('Y-m-d H:i:s'),
            ];
            $addition_total_amount = $res['data']['totalAdditionAmount'];
            //var_dump($addition);
            Db::name('kdniao_express_order')->where('aid',$order['aid'])->where('id',$order['id'])->update(['addition'=>jsonEncode($addition),'addition_total_amount'=>$addition_total_amount]);

            if($bid > 0 && $business['kdnset_status'] == 0){//使用平台配置
                \app\common\Business::addmoney(aid,$bid,-$post['additionAmount'],'快递鸟配送单加价扣除，订单号：'.$order['ordernum'],false,'kdniao_express_jiajia',$order['kdn_order_code']);
            }
            \app\common\System::plog('快递鸟配送单加价['.$id.']');
        }
        return json($res);
    }

    //判断整数
    public function isIntegerAmount($amount) {
        if (!is_numeric($amount)) {
            return false;
        }
        // 转为浮点数，再与取整后的值比较（使用宽松比较，支持字符串）
        return $amount == (int)$amount;
    }

    //查询加价记录
    public function orderAdditionQuery(){
        $id = input('param.orderid/d');
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['bid','=',bid];
        $where[] = ['id','=',$id];
        $order = Db::name('kdniao_express_order')->where($where)->find();
        if(!$order){
            return json(['status'=>0,'msg'=>'配送单不存在']);
        }
        $res = \app\common\KdniaoExpress::orderAdditionQuery($order['aid'],$order['bid'],$order['kdn_order_code']);
        //var_dump($res);
        if($res['status']==1){
            $data = $res['data'];
            $addition = [];
            $totalAdditionAmount = $data['totalAdditionAmount'];
            foreach($data['additionDetail'] as $k=>$v){
                if(!$v['additionStatus']) continue;
                $addition[] = [
                    'additionTypeCode'=>$v['additionTypeCode'],
                    'additionTypeName'=>$v['additionTypeName'],
                    'additionAmount'=>$v['additionAmount'],
                    'additionRemark'=>$v['additionRemark']??'',
                    'additionTime'=>$v['additionTime'],
                ];
            }
            Db::name('kdniao_express_order')->where('aid',$order['aid'])->where('id',$order['id'])->update([
                //'addition'=>jsonEncode($addition),
                'addition_total_amount'=>$totalAdditionAmount,
            ]);

            $res['additionList'] = json_decode($order['addition'],true);
        }
        return json($res);
    }

    //查看物流
    public function orderQuery(){
        $id = input('param.orderid/d');
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['bid','=',bid];
        $where[] = ['id','=',$id];
        $order = Db::name('kdniao_express_order')->where($where)->find();
        if(!$order){
            return json(['status'=>0,'msg'=>'配送单不存在']);
        }

        $res = [];
        $res['status'] = 1;
        $order['order_status_str'] = \app\common\KdniaoExpress::orderStatus($order['order_status']);
        $timeLineRes = \app\common\KdniaoExpress::getOrderTimeLine($order);
        $timeLineIndex = $timeLineRes['timeLineIndex'];
        $timeLineList = $timeLineRes['timeLineList'];
        $res['timeLineList'] = $timeLineList;
        $res['timeLineIndex'] = $timeLineIndex;//当前步骤
        $res['order'] = $order;
        return json($res);
    }
    //地图轨迹详情页
    public function orderMap(){
        $id = input('param.orderid/d');
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['bid','=',bid];
        $where[] = ['id','=',$id];
        $order = Db::name('kdniao_express_order')->where($where)->find();
        if(!$order){
            showmsg('配送单不存在');
            exit;
        }
        //收货人
        $receiver = $order['receiver'] ? json_decode($order['receiver'],true) : [];
        //寄件人（商家）
        $sender = $order['sender'] ? json_decode($order['sender'],true) : [];
        //关联订单
        $shopOrder = [];
        if($order['orderid']){
            $shopOrder = Db::name($order['ordertype'].'_order')->where('id',$order['orderid'])->where('aid',$order['aid'])->find();
        }
        $order['total_amount'] = $shopOrder['freight_price'] ?? 0;
        //商品列表
        $goodsList = [];
        if($order['orderid']){
            $goodsList = \app\common\KdniaoExpress::getOrderGoodsList($order['aid'],$order['ordertype'],$order['orderid']);
        }
        //商户信息（联系商家兜底）
        $business = [];
        if($order['bid'] > 0){
            $business = Db::name('business')->where('aid',$order['aid'])->where('id',$order['bid'])->field('id,name,tel')->find();
        }else{
            $business = Db::name('admin_set')->where('aid',$order['aid'])->field('id,name,tel')->find();
        }
        //地图轨迹
        $routeMapUrl = '';
        $showMap = 0;
        if(in_array($order['order_status'],[201,202,300])){
            $showMap = 1;
            $mapRes = \app\common\KdniaoExpress::lbsMapUrlQuery(aid,bid,$order['kdn_order_code']);
            if($mapRes['status'] == 1){
                $routeMapUrl = $mapRes['data']['routeMapUrl'] ?? '';
            }
            $routeMapUrl = 'https://intramap.kdniao.com/#/?code=yRprT5Im2YtYxRXosCSUCL94KYDBxzy0n%2FeNDRIebIo%3D';
        }

        //订单状态
        $orderStatusStr = \app\common\KdniaoExpress::orderStatus($order['order_status']);
        //时间线
        $timeLineRes = \app\common\KdniaoExpress::getOrderTimeLine($order);
        $timeLineIndex = $timeLineRes['timeLineIndex'];
        $timeLineList = $timeLineRes['timeLineList'];
        //配送渠道
        $channelInfo = \app\common\KdniaoExpress::getIntraCodeName($order['product_type_code'],$order['intra_code']);
        $channelName = $channelInfo['name'] ?? '';

        View::assign('order',$order);
        View::assign('receiver',$receiver);
        View::assign('sender',$sender);
        View::assign('shopOrder',$shopOrder);
        View::assign('goodsList',$goodsList);
        View::assign('business',$business);
        View::assign('routeMapUrl',$routeMapUrl);
        View::assign('orderStatusStr',$orderStatusStr);
        View::assign('timeLineList',$timeLineList);
        View::assign('timeLineIndex',$timeLineIndex);
        View::assign('channelName',$channelName);
        View::assign('showMap',$showMap);
        return View::fetch();
    }

    //修改配送渠道
    public function updateOrderChannel(){
        $id = input('param.orderid/d');
        $intra_code = input('param.intra_code');
        $total_amount = input('param.total_amount');
        $business_total_amount = input('param.business_total_amount');
        $yuyue_err = input('param.yuyue_err');
        $total_weight = input('param.total_weight');
        $total_volume = input('param.total_volume');
        $insured = input('param.insured');
        $declared_value = input('param.declared_value');

        $kdniao_express_order = Db::name('kdniao_express_order')->where('aid',aid)->where('id',$id)->where('order_method','create')->find();
        if(!$kdniao_express_order){
            return json(['status'=>0,'msg'=>'配送单不存在']);
        }

        if($kdniao_express_order['order_status'] != 100){
            return json(['status'=>0,'msg'=>'当前配送单状态暂不支持修改配送渠道']);
        }

        if(!$intra_code){
            return json(['status'=>0,'msg'=>'请选择配送渠道']);
        }

        if($kdniao_express_order['bid'] == 0){
            $order = Db::name($kdniao_express_order['ordertype'].'_order')->where('id',$kdniao_express_order['orderid'])->where('aid',$kdniao_express_order['aid'])->find();
        }else{
            $order = Db::name($kdniao_express_order['ordertype'].'_order')->where('id',$kdniao_express_order['orderid'])->where('aid',$kdniao_express_order['aid'])->where('bid',$kdniao_express_order['bid'])->find();
        }

        $order['ordertype'] = $kdniao_express_order['ordertype'];

        //查询商品
        $order['item_list'] = \app\common\KdniaoExpress::getOrderGoodsList($kdniao_express_order['aid'],$kdniao_express_order['ordertype'],$order['id']);

        //获取intra_code和product_type_code产品组合
        $intar_arr = \app\common\KdniaoExpress::getIntraCode($intra_code);

        if(($intar_arr['intra_code'] == $kdniao_express_order['intra_code']) && ($intar_arr['product_type_code'] == $kdniao_express_order['product_type_code'])){
            return json(['status'=>0,'msg'=>'当前配送单配送渠道已是【'.$intar_arr['name'].'】']);
        }

        //先取消配送单
        $post = [];
        $post['orderid'] = $kdniao_express_order['id'];
        $post['cancelCode'] = 20;//20 => '填错订单信息，取消后重新提交'
        $post['cancelType'] = 3;//取消发起人 1：下单人  2：平台  3：商家
        $res = \app\common\KdniaoExpress::orderCancel($kdniao_express_order,$post);

        if($res['status']!=1){
            return json($res);
        }
        if($res['status']==1){
            Db::name('kdniao_express_order')->where('id',$kdniao_express_order['id'])->update(['cancel_time'=>date('Y-m-d H:i:s',time()),'cancel_type'=>$post['cancelTypeCode'],'cancel_code'=>$post['cancelCode'],'cancel_reason'=>$post['cancelReason'],'order_status'=>500,'closetime'=>time(),'order_method' => 'update_channel']);

            //取消订单返回已支付状态待发货状态
            Db::name($kdniao_express_order['ordertype'].'_order')->where('aid',$kdniao_express_order['aid'])->where('bid',$kdniao_express_order['bid'])->where('id',$kdniao_express_order['orderid'])->update(['express_com'=>'','express_no'=>'','send_time'=>'','status'=>1,'kdniao_express_order_id' => 0]);
            if(\app\common\Order::hasOrderGoodsTable($kdniao_express_order['ordertype'])){
                Db::name($kdniao_express_order['ordertype'].'_order_goods')->where('orderid',$kdniao_express_order['orderid'])->where('aid',$kdniao_express_order['aid'])->where('bid',$kdniao_express_order['bid'])->update(['status'=>1]);
            }

            Db::name('peisong_order')->where('aid',aid)->where('kdniao_express_order_id',$kdniao_express_order['id'])->delete();

            if($kdniao_express_order['bid'] > 0){
                //获取商户快递鸟扣除费用
                $kdn_business_sum_money = Db::name('business_moneylog')->where('ordernum',$kdniao_express_order['kdn_order_code'])->where('aid',aid)->where('bid',$kdniao_express_order['bid'])->where('money','<',0)->where('type','like','kdniao_express%')->sum('money');
                $kdn_business_sum_money = abs($kdn_business_sum_money);

                if($kdn_business_sum_money){
                    //如果有取消扣费
                    $kcmsg = '';
                    if($res['data']['totalFee'] > 0){
                        //减去快递鸟扣除的费用
                        $kdn_business_sum_money = bcsub ($kdn_business_sum_money,$res['data']['totalFee'],2);
                        $kcmsg = "(扣除取消违约金:".$res['data']['totalFee'].")";
                    }

                    $kdn_business_sum_money = ($kdn_business_sum_money < 0) ? 0 : $kdn_business_sum_money;

                    if($kdn_business_sum_money > 0){
                        //返还商家余额
                        \app\common\Business::addmoney(aid,$kdniao_express_order['bid'],$kdn_business_sum_money,'快递鸟配送单修改配送渠道取消返还'.$kcmsg.'，订单号：'.$kdniao_express_order['ordernum'],false,'kdniao_express_back',$kdniao_express_order['kdn_order_code']);

                        Db::name($kdniao_express_order['ordertype'].'_order')->where('aid',$kdniao_express_order['aid'])->where('id',$kdniao_express_order['orderid'])->update(['kdn_freight_price_business' => 0]);
                    }
                }
            }
        }

        //商品数量
        if(\app\common\Order::hasOrderGoodsTable($kdniao_express_order['ordertype'])){
            $order['procount'] = Db::name($kdniao_express_order['ordertype'].'_order_goods')->where('orderid',$order['id'])->sum('num');
        }else{
            $order['procount'] = $order['num'] ?? 1;
        }

        //预约单推送失败改为立即单推送
        if($yuyue_err && $yuyue_err == 1){
            $order['freight_time'] = '';
        }

        $postdata = [
            'total_num' => $kdniao_express_order['goods_num'] ?? 1,//物品数量
            'total_weight' => $total_weight ?: $kdniao_express_order['total_weight'] ?? 1,//重量（优先用前端传值）
            'total_volume' => $total_volume ?: $kdniao_express_order['total_volume'] ?? 1,//体积（优先用前端传值）
            'insured' => ($insured !== null && $insured !== '') ? $insured : ($kdniao_express_order['insured'] ?? 0),//是否保价（优先用前端传值）
            'declared_value' => $declared_value ?: $kdniao_express_order['declared_value'] ?? '',//保价金额（优先用前端传值）
            'intra_code' => $intar_arr['intra_code'] ?? '',//即时配编码
            'product_type_code' => $intar_arr['product_type_code'] ?? '',//产品类型编码
            'total_amount' => $total_amount ?? 0,//预估运费
            'insurance_money' => $kdniao_express_order['insurance_money'] ?? 0,//保价金额
        ];
        $rs = \app\common\KdniaoExpress::addOrder($order,$postdata,false);

        if($rs['status'] == 1 ) {

            \app\common\System::plog('快递鸟即时配送订单修改配送渠道'.$id);

            if ($kdniao_express_order['bid'] > 0 && $business_total_amount > 0) {
                //扣除商家余额
                \app\common\Business::addmoney(aid, $kdniao_express_order['bid'], -$business_total_amount, '快递鸟配送费扣除，订单号：' . $order['ordernum'], false, 'kdniao_express_addorder', $rs['data']['kdnOrderCode']);

                //记录扣除商家的余额金额
                Db::name($kdniao_express_order['ordertype'] . '_order')->where('aid', $order['aid'])->where('id', $order['id'])->update(['kdn_freight_price_business' => $business_total_amount]);
            }
        }else{
            return json(['status'=>0,'msg'=>'请重新发起配送：'.$rs['msg']]);
        }
        return json(['status'=>1,'msg'=>'操作成功']);
    }
}
