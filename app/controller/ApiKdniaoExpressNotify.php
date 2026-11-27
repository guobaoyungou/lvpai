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
// | 快递鸟即时配送异步通知
// +----------------------------------------------------------------------
namespace app\controller;
use app\BaseController;
use think\facade\Db;
use think\facade\Log;

class ApiKdniaoExpressNotify extends BaseController
{
    public function index(){
        \think\facade\Log::write('-------快递鸟即时配送[回调]ssss-----');
        $post = input('param.');
        \think\facade\Log::write($post);
        \think\facade\Log::write('-------快递鸟即时配送[回调]eeee-----');
        $aid = input('param.aid');
        $aid = $aid ?? 1;

        $kdnOrderCode = '';
        if($post && $post['interfaceType']=='103'){
            $data = $post['requestData']?json_decode($post['requestData'],true):[];
            $where = [];
            $where[] = ['aid','=',$aid];
            $where[] = ['order_method','=','create'];
            if($data['kdnOrderCode']){
                $where[] =['kdn_order_code','=',$data['kdnOrderCode']];
            }elseif($data['orderCode']){
                $where[] =['order_code','=',$data['orderCode']];
            }
            $kdniaoOrder = Db::name('kdniao_express_order')->where($where)->find();
            if(empty($kdniaoOrder)){
                die(jsonEncode(['resultCode'=>500,'reason'=>'订单查询失败','responseTime'=>date('Y-m-d H:i:s'),'kdnOrderCode'=>$data['kdnOrderCode']]));
            }
            //订单状态推送
            $psorderdata = $update = $orderUpdate = [];

            switch($data['orderStatus']){
                case '600'://下单失败
                    $update['order_status'] = $data['orderStatus'];
                    $update['fail_code'] = $data['failCode'] ?? '';
                    $update['fail_reason'] = $data['failReason'] ?? '';
                    if($data['remark']){
                        $update['remark'] = $data['remark'] ?? '';
                    }
                    break;
                case '100'://待接单

                    //实际需支付的费用
                    $actualTotalFee = $data['actualTotalFee'];

                    //商户订单根据实际运费获取加价策略后的金额
                    $actualTotalFee = \app\common\KdniaoExpress::businessSetJiajia($aid,$kdniaoOrder['bid'],$actualTotalFee,1);

                    $update['order_status'] = $data['orderStatus'];
                    //$update['total_amount'] = $data['totalAmount'] ?? 0;
                    $update['total_distance'] = $data['totalDistance'] ?? 0;
                    $update['actual_total_fee'] = $actualTotalFee ?? 0;//实付

                    $psorderdata['status'] = 0;
                    $psorderdata['juli'] = $data['totalDistance'] ?? 0;
                    break;
                case '201'://已接单
                    $courierInfo = $data['courierInfo']??[];
                    $update['order_status'] = $data['orderStatus'];
                    $update['intra_code'] = $data['intraCode'] ?? '';
                    $update['accept_time'] = $data['acceptTime'] ?? date('Y-m-d H:i:s',time());
                    $data['arriveTime'] && $update['arrive_time'] = $data['arriveTime'];

                    if($courierInfo){
                        $update['courier_name'] = $courierInfo['courierName'] ?? '';
                        $update['courier_mobile'] = $courierInfo['courierMobile'] ?? '';
                        $courierInfo['longitude'] && $update['courier_longitude'] = $courierInfo['longitude'];
                        $courierInfo['latitude'] && $update['courier_latitude'] = $courierInfo['latitude'];
                        $courierInfo['uploadTime'] && $update['upload_time'] = date('Y-m-d H:i:s',$courierInfo['uploadTime']/1000); //毫秒级
                    }

                    $psorderdata['status'] = 1;
                    $psorderdata['starttime'] = time();

                    break;
                case '202'://已到达
                    $courierInfo = $data['courierInfo']??[];
                    $update['order_status'] = $data['orderStatus'];
                    $update['arrive_time'] = $data['arriveTime'] ?? date('Y-m-d H:i:s',time());
                    if($courierInfo){
                        $courierInfo['longitude'] && $update['courier_longitude'] = $courierInfo['longitude'];
                        $courierInfo['latitude'] && $update['courier_latitude'] = $courierInfo['latitude'];
                        $courierInfo['uploadTime'] && $update['upload_time'] = date('Y-m-d H:i:s',$courierInfo['uploadTime']/1000); //毫秒级;
                    }

                    $psorderdata['status'] = 2;
                    $psorderdata['daodiantime'] = time();
                    break;
                case '300'://配送中
                    $courierInfo = $data['courierInfo']??[];
                    $update['order_status'] = $data['orderStatus'];
                    $update['take_time'] = $data['takeTime'] ?? date('Y-m-d H:i:s',time());
                    if($courierInfo){
                        $courierInfo['longitude'] && $update['courier_longitude'] = $courierInfo['longitude'];
                        $courierInfo['latitude'] && $update['courier_latitude'] = $courierInfo['latitude'];
                        $courierInfo['uploadTime'] && $update['upload_time'] = date('Y-m-d H:i:s',$courierInfo['uploadTime']/1000); //毫秒级;
                    }

                    $psorderdata['status'] = 3;
                    $psorderdata['quhuotime'] = time();
                    break;
                case '401'://正常签收
                    $orderUpdate['status'] = 3;//已完成
                    $courierInfo = $data['courierInfo']??[];
                    $update['order_status'] = $data['orderStatus'];
                    $update['sign_time'] = $data['signTime'] ?? date('Y-m-d H:i:s',time());
                    $update['delivery_time'] = $data['deliveryTime'] ?? date('Y-m-d H:i:s',time());
                    if($courierInfo){
                        $courierInfo['longitude'] && $update['courier_longitude'] = $courierInfo['longitude'];
                        $courierInfo['latitude'] && $update['courier_latitude'] = $courierInfo['latitude'];
                        $courierInfo['uploadTime'] && $update['upload_time'] = date('Y-m-d H:i:s',$courierInfo['uploadTime']/1000); //毫秒级;
                    }

                    $psorderdata['status'] = 4;
                    $psorderdata['endtime'] = time();
                    break;
                case '402'://退回签收
                    $courierInfo = $data['courierInfo']??[];
                    $update['order_status'] = $data['orderStatus'];
                    if($courierInfo){
                        $courierInfo['longitude'] && $update['courier_longitude'] = $courierInfo['longitude'];
                        $courierInfo['latitude'] && $update['courier_latitude'] = $courierInfo['latitude'];
                        $courierInfo['uploadTime'] && $update['upload_time'] = date('Y-m-d H:i:s',$courierInfo['uploadTime']/1000); //毫秒级;
                    }
                    $psorderdata['status'] = 20;
                    break;
                case '500'://已取消 后台主动调用接口取消即时配订单，不会再异步推送取消（orderStatus：500）状态
                    $update['order_status'] = $data['orderStatus'];
                    $update['cancel_type'] = $data['cancelType'] ?? '';
                    $update['cancel_code'] = $data['cancelCode'] ?? '';
                    $update['cancel_reason'] = $data['cancelReason'] ?? '';
                    $update['cancel_time'] = $data['cancelTime'] ?? date('Y-m-d H:i:s',time());
                    $update['punish_amount'] = $data['punishAmount'] ?? 0;
                    $update['closetime'] = time();

                    $psorderdata['status'] = 10;

                    break;
                case '206'://订单费用

                    //实际需支付的费用
                    $actualTotalFee = $data['actualTotalFee'];

                    //商户订单根据实际运费获取加价策略后的金额
                    $actualTotalFee = \app\common\KdniaoExpress::businessSetJiajia($aid,$kdniaoOrder['bid'],$actualTotalFee,1);

                    $data['totalWeight'] && $update['total_weight'] = $data['totalWeight'];
                    $data['totalVolume'] && $update['total_volume'] = $data['totalVolume'];
                    $data['totalDistance'] && $update['total_distance'] = $data['totalDistance'];
                    //$data['totalAmount'] && $update['total_amount'] = $data['totalAmount'];
                    $data['actualTotalFee'] && $update['actual_total_fee'] = $actualTotalFee;//实付
                    $data['punishAmount'] && $update['punish_amount'] = $data['punishAmount'];
                    $data['additionAmount'] && $update['addition_total_amount'] = $data['additionAmount'];
                    $data['additionDesc'] && $update['addition_desc'] = $data['additionDesc'];
                    $data['remark'] && $update['remark'] = $data['remark'];
                    break;
                default:
                    break;
            }
            if($update){

                if($kdniaoOrder['order_status'] == 500){
                    unset($update['order_status']);
                }
                Db::name('kdniao_express_order')->where($where)->update($update);

                //下单失败
                if($update['order_status'] == 600){
                    //下单失败，订单返回已支付状态待发货状态
                    Db::name($kdniaoOrder['ordertype'].'_order')->where('aid',$aid)->where('bid',$kdniaoOrder['bid'])->where('id',$kdniaoOrder['orderid'])->update(['express_com'=>'','express_no'=>'','send_time'=>'','status'=>1,'kdniao_express_order_id' => 0]);
                    if(\app\common\Order::hasOrderGoodsTable($kdniaoOrder['ordertype'])){
                        Db::name($kdniaoOrder['ordertype'].'_order_goods')->where('orderid',$kdniaoOrder['orderid'])->where('aid',$aid)->where('bid',$kdniaoOrder['bid'])->update(['status'=>1]);
                    }

                    //删除配送单表
                    Db::name('peisong_order')->where('aid',$aid)->where('type',$kdniaoOrder['ordertype'].'_order')->where('orderid',$kdniaoOrder['orderid'])->where('kdniao_express_order_id',$kdniaoOrder['id'])->delete();
                }
            }

            if($psorderdata){
                Db::name('peisong_order')->where('aid',$aid)->where('type',$kdniaoOrder['ordertype'].'_order')->where('orderid',$kdniaoOrder['orderid'])->where('kdniao_express_order_id',$kdniaoOrder['id'])->update($psorderdata);
            }

            //计算是否有差价
            if($kdniaoOrder['bid'] > 0 && $data['actualTotalFee'] ){
                //商户订单根据实际运费获取加价策略后的金额
                $businessactualTotalFee = \app\common\KdniaoExpress::businessSetJiajia($aid,$kdniaoOrder['bid'], $data['actualTotalFee'],0);

                //查询订单扣除的金额
                $kdn_freight_price_business = Db::name($kdniaoOrder['ordertype'].'_order')->where('aid',$kdniaoOrder['aid'])->where('id',$kdniaoOrder['orderid'])->value('kdn_freight_price_business');

                if(($kdn_freight_price_business > 0) && ($businessactualTotalFee > 0) && ($businessactualTotalFee > $kdn_freight_price_business)){

                    $cj = bcsub($businessactualTotalFee,$kdn_freight_price_business,2);

                    if($cj > 0){
                        //扣除商家余额
                        \app\common\Business::addmoney($kdniaoOrder['aid'],$kdniaoOrder['bid'],-$cj,'快递鸟扣除实际支付配送费差价('.$businessactualTotalFee.'-'.$kdn_freight_price_business.')，订单号：'.$kdniaoOrder['ordernum'],false,'kdniao_express_cj',$kdniaoOrder['kdn_order_code']);

                        //记录扣除商家的余额金额
                        Db::name($kdniaoOrder['ordertype'].'_order')->where('aid',$kdniaoOrder['aid'])->where('id',$kdniaoOrder['orderid'])->update(['kdn_freight_price_business' => $businessactualTotalFee]);
                    }

                }

            }

            $kdnOrderCode = $data['kdnOrderCode']??'';
        }
        die(jsonEncode(['resultCode'=>100,'reason'=>'接收成功','responseTime'=>date('Y-m-d H:i:s'),'kdnOrderCode'=>$kdnOrderCode]));
    }



}