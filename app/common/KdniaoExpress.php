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

/**
 * 快递鸟即时配送 - 公共类
 * 用于封装快递鸟API的通用方法
 * https://www.yuque.com/u32894793/gw4q7c/iu1mdxs1vpgmv1zh
 */

namespace app\common;

use think\facade\Db;
use think\facade\Log;

class KdniaoExpress
{
    // API接口地址
    const API_URL = 'https://api.kdniao.com/tcpapi/orderdist';
    const SANDBOX_API_URL = 'http://183.62.170.46:38092';

    public static $ebusinessId;
    public static $apiKey;
    public static $customerCode;
    public static $isSandbox;
    public static $mode;// mode 1独立账号 0平台账号
    public static $adminset = [];
    public static $aid = 0;
    public static $bid = 0;
    /**
     * 从配置初始化
     */
    public static function initConfig($aid,$bid=0)
    {

        $kdn_where = [];
        $kdn_where[] = ['aid','=',$aid];
        //平台账号
        self::$mode = 0;

        if($bid>0){
            $kdnset_status = Db::name('business')->where('aid', $aid)->where('id',$bid)->value('kdnset_status');
            if($kdnset_status == 1){
                //使用商户配置
                $kdn_where[] = ['bid','=',$bid];
                self::$mode = 1;
            }else{
                $kdn_where[] = ['bid','=',0];
            }
        }else{
            $kdn_where[] = ['bid','=',0];
        }

        $adminset = Db::name('kdniao_express_set')->where($kdn_where)->find();

        //var_dump($adminset['customer_code']);exit;
        if(empty($adminset)){
            return ['status'=>0,'msg'=>'快递鸟即时配送配置信息未配置'];die;
            Log::write('快递鸟即时配送配置信息未配置');
            return [];
        }
        if($adminset['status'] !== 1){
            return ['status'=>0,'msg'=>'快递鸟即时配送功能未开启'];die;
            Log::write('快递鸟即时配送 - 系统账号未开启');
            return [];
        }

        self::$apiKey = $adminset['api_key'];
        self::$customerCode = $adminset['customer_code'];

        //是否是测试环境 1是测试 0正式
        self::$isSandbox = 0;
        //self::$isSandbox = 1;//$adminset['is_test'] ?? 0;

        self::$adminset = $adminset;

        self::$aid = $aid;
        self::$bid = $bid;
    }
    //获取快递鸟配置信息
    public static function getKdniaoSet($aid,$bid=0){

        $kdn_where = [];
        $kdn_where[] = ['aid','=',$aid];

        if($bid>0){
            $kdnset_status = Db::name('business')->where('aid', $aid)->where('id',$bid)->value('kdnset_status');
            if($kdnset_status == 1){//使用商户配置
                $kdn_where[] = ['bid','=',$bid];
            }else{
                $kdn_where[] = ['bid','=',0];
            }
        }else{
            $kdn_where[] = ['bid','=',0];
        }

        $express_set = Db::name('kdniao_express_set')->where($kdn_where)->find();

        if(empty($express_set)){
            return ['status'=>0,'msg'=>'快递鸟即时配送配置信息未配置'];
        }
        if($express_set['status'] !== 1){
            return ['status'=>0,'msg'=>'快递鸟即时配送功能状态未开启'];
        }

        return $express_set;
    }

    //获取快递鸟店铺信息
    public static function getKdniaoStore($aid,$bid=0){

        //获取平台店铺
        $kdniao_express_store = Db::name('kdniao_express_store')->where('aid', $aid)->where('bid',$bid)->find();
//        if($bid>0){
//            $kdnset_status = Db::name('business')->where('aid', $aid)->where('id',$bid)->value('kdnset_status');
//            if($kdnset_status == 1){//使用商户配置
//                //获取商户店铺
//                $kdniao_express_store = Db::name('kdniao_express_store')->where('aid', $aid)->where('bid',$bid)->find();
//            }
//        }

        if(empty($kdniao_express_store)){
            return ['status'=>0,'msg'=>'还未创建快递鸟即时配送店铺'];
        }
        if(!$kdniao_express_store['kdn_store_code']){
            return ['status'=>0,'msg'=>'快递鸟即时配送店铺还未创建成功'];
        }

        return $kdniao_express_store;
    }

    /**
     * 生成数据签名
     * 签名方式: Base64(MD5(请求内容(未编码)+ApiKey))
     */
    public static function getSign($requestData,$interfaceType=0)
    {
        $signStr = $requestData . self::$apiKey;
        $baseSign = base64_encode(strtolower(md5($signStr)));
        if($interfaceType=='103'){
            $sign = $baseSign;
        }else{
            $sign = urlencode($baseSign);
        }
        return $sign;
    }
    public static function apiConfig($name)
    {
       $apis = [
            'storeCreate' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'创建门店',
                'interface_type'=>'2211',
                'type'=>'post'
            ],
            'storeUpdate' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'修改门店',
                'interface_type'=>'2212',
                'type'=>'post'
            ],
            'storeStatusQuery' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'查询门店审核状态',
                'interface_type'=>'2218',
                'type'=>'post'
            ],
            'uploadimg' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'图片上传接口',
                'interface_type'=>'2213',
                'type'=>'post'
            ],
            'orderPreCreate' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'下单预创建接口',
                'interface_type'=>'2201',
                'type'=>'post'
            ],
            'orderCreate' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'创建订单',
                'interface_type'=>'2202',
                'type'=>'post'
            ],
            'orderPreCancel' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'取消预创建订单',
                'interface_type'=>'2203',
                'type'=>'post'
            ],
            'orderCancel' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'取消订单',
                'interface_type'=>'2204',
                'type'=>'post'
            ],
            'orderQuery' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'查询订单状态',
                'interface_type'=>'2205',
                'type'=>'post'
            ],
            'orderAddition' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'订单加价',
                'interface_type'=>'2207',
                'type'=>'post'
            ],
            'orderAdditionTypes'=>[
                'url'=>'tcpapi/orderdist',
                'remark'=>'订单加价类型查询接口',
                'interface_type'=>'2208',
                'type'=>'post'
            ],
            'orderAdditionQuery'=>[
                'url'=>'tcpapi/orderdist',
                'remark'=>'订单加价查询接口',
                'interface_type'=>'2209',   
                'type'=>'post'
            ],
            'lbsMapQuery' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'业务员轨迹',
                'interface_type'=>'2206',
                'type'=>'post'
            ],
            'lbsMapUrlQuery' => [
                'url'=>'tcpapi/orderdist',
                'remark'=>'路由轨迹地图轨迹',
                'interface_type'=>'2215',
                'type'=>'post'
            ]
            
        ];
        return $apis[$name] ?? [];
    }
    /*
     * 快递鸟即时配送方式
     */
    public static function getIntraCodes($type=''){
        $codes = [
            'ZXQD'=>'快递鸟优配',
            'ZNDD'=>'智选服务商',
            'SS'=>'闪送',
            'DD'=>'达达',
            'UU'=>'UU跑腿',
            'FN'=>'蜂鸟',
            'SFTC'=>'顺丰同城',
            'GXD'=>'裹小侠',
            'MTPS'=>'美团配送（未启用）',
            'SJS'=>'闪急送（未启用）',
        ];
        if($type===''){
           return $codes;
        }else{
            return $codes[$type] ?? '';
        }
    }
    /**
     * 获取后台快递鸟配送配置（kdniao_express_status + kdn_tcps_button_text）
     * 封装 shoporderdetail / 各营销订单 detail 及后台 Order 控制器中重复的快递鸟配置逻辑
     * @param int $aid 应用id
     * @param int $bid 商户id
     * @param mixed $user 后台登录用户数组（含 auth_type/auth_data），传 null 表示不做权限判断（后台 LayUI 由模板鉴权）
     * @param array $peisong_set 已查询的同城配送设置（可选，getcustom('express_tongcheng_business') 开启时会按 bid 重新查询）
     * @return array ['kdniao_express_status'=>int|null, 'kdn_tcps_button_text'=>string]
     */
    public static function getShopKdnConfig($aid, $bid, $user = null, $peisong_set = []){
        $result = ['kdniao_express_status' => '', 'kdn_tcps_button_text' => ''];

        //权限判断（传 user 时鉴权 KdniaoExpress/storeEdit）
        if($user){
            if($user['auth_type']==0){
                $auth_data = json_decode($user['auth_data'],true);
                $auth_path = \app\common\Menu::blacklist();
                foreach($auth_data as $v){
                    $auth_path = array_merge($auth_path,explode(',',$v));
                }
                $auth_data = $auth_path;
            }else{
                $auth_data = 'all';
            }
            if(!($auth_data == 'all' || in_array('KdniaoExpress/storeEdit',$auth_data))){
                return $result;
            }
        }

        //同城配送设置（express_tongcheng_business 开启时按 bid 重新查询）
        //快递鸟配送按钮文案
        $kdn_bid = 0;
        $kdn_tcps_button_text = '同城配送';
        if($bid > 0){
            $kdnset_status = Db::name('business')->where('aid', $aid)->where('id',$bid)->value('kdnset_status');
            if($kdnset_status == 1){//使用商户配置
                $kdn_bid = $bid;
            }

            $kdn_tcps_button_text = '平台同城配送';
            if(!$peisong_set || $peisong_set['status'] != 1){
                $kdn_tcps_button_text = '';
            }
        }else{
            if(!$peisong_set || $peisong_set['status'] != 1){
                $kdn_tcps_button_text = '';
            }
        }

        $kdn_where = [];
        $kdn_where[] = ['aid','=',$aid];
        $kdn_where[] = ['bid','=',$kdn_bid];
        $result['kdniao_express_status'] = Db::name('kdniao_express_set')->where($kdn_where)->value('status');
        $result['kdn_tcps_button_text'] = $kdn_tcps_button_text;

        return $result;
    }
    /**
     * 支持快递鸟即时配送的订单类型
     */
    public static function getSupportedTypes(){
        return ['shop','collage','seckill','kanjia','tuangou','lucky_collage','scoreshop','cycle','restaurant_takeaway'];
    }
    /**
     * 获取订单商品列表（兼容有/无_order_goods表）
     * @param string $ordertype 订单类型
     * @param int $aid 应用id
     * @param int $bid 商户id
     * @param int $orderid 订单id
     * @return array 商品列表 [{name,sell_price,num,pic,ggname}]
     */
    public static function getOrderGoodsList($aid,$ordertype,$orderid,$bid=0){
        if(\app\common\Order::hasOrderGoodsTable($ordertype)){
            $where = [['aid','=',$aid],['orderid','=',$orderid]];
            if($bid > 0) $where[] = ['bid','=',$bid];
            $field = 'sell_price,pic,name,ggname,num';
            if($ordertype == 'scoreshop'){
                $field .= ',score_price,money_price';
            }
            $list = Db::name($ordertype.'_order_goods')->where($where)->field($field)->select()->toArray();
        }else{
            $list = [];
            $order = Db::name($ordertype.'_order')->where('aid',$aid)->where('id',$orderid)->find();
            if($order){
                $list[] = [
                    'sell_price' => $order['sell_price'] ?? 0,
                    'cost_price' => $order['cost_price'] ?? 0,
                    'pic' => $order['propic'] ?? '',
                    'name' => $order['proname'] ?? $order['title'] ?? '',
                    'ggname' => $order['ggname'] ?? '',
                    'num' => $order['num'] ?? 1,
                ];
            }
        }

        //兼容两种字段名：name/num（prolist用）和 goodsname/goodsnum（列表展示用）
        $score_weishu = 0;
        if(getcustom('score_weishu',$aid)){
            $score_weishu = getAdminSet($aid,'score_weishu');
        }
        foreach($list as &$item){
            $item['goodsname'] = $item['name'] ?? '';
            $item['goodsnum'] = $item['num'] ?? 1;
            if($ordertype == 'scoreshop'){
                $item['score_price'] = dd_money_format($item['score_price'] ,$score_weishu);
            }
        }
        return $list;
    }
    /**
     * 退款前检查快递鸟配送单状态
     * @param array $order 订单数据（含id/aid/bid/freight_type）
     * @param string $ordertype 订单类型
     * @return string 空字符串表示可退款，否则返回拦截提示
     */
    public static function checkRefundBlock($order,$ordertype){
        if(isset($order['freight_type']) && $order['freight_type'] == 2){
            $kdniao_order_status = Db::name('kdniao_express_order')
                ->where('orderid',$order['id'])
                ->where('ordertype',$ordertype)
                ->where('aid',$order['aid'])
                ->where('bid',$order['bid'])
                ->where('order_method','create')
                ->value('order_status');
            if($kdniao_order_status && $kdniao_order_status < 300){
                return '请前往扩展-同城配送-快递鸟记录中取消配送单后才可继续操作退款给会员。';
            }
        }
        return '';
    }
    /**
     * 订单取消原因
     */
    public static function orderCancelCode($type='')
    {
        $typeArr =  [
            10 => '计划有变，暂时不需要寄件了',
            20 => '填错订单信息，取消后重新提交',
            30 => '骑士要求取消',
            40 => '暂时无法提供待配送物品',
            50 => '重复下单，取消此单',
            60 => '骑士上门时间太长',
            70 => '无人接单，换用其他平台',
            80 => '其他，请注明原因',
            90 => '暂无运力提供服务',
        ];
        if($type===''){
           return $typeArr;
        }else{
            return $typeArr[$type] ?? '';
        }
    }
    /**
     * 订单取消类型
     */
    public static function orderCancelType($type='')
    {
        $typeArr =  [
            1 => '下单人',
            2 => '平台(快递鸟商家后台)',
            3 => '商家',
            4 => '快递鸟',
            5 => '骑手',
            6 => '即时配公司',
        ];
        if($type===''){
           return $typeArr;
        }else{
            return $typeArr[$type] ?? '';
        }
    }
    
    /**
     * 订单状态映射
     */
    public static function orderStatus($type=''){
        $statusArr = [
            100 => '待接单',
            201 => '已接单',
            202 => '已到店',
            300 => '配送中',
            401 => '正常签收',
            402 => '退回签收',
            500 => '已取消',
            600 => '下单失败',
        ];
        if($type===''){
           return $statusArr;
        }else{
            return $statusArr[$type] ?? '';
        }
    }
    /**
     * 快递鸟订单状态和系统配送字段的映射
     * 0=>待骑手接单
     * 1=>配送员已接单
     * 2=>配送员已到店
     * 3=>配送员已取货
     * 4=>配送员已完成
     * 10=>配送单已取消
     */
    public static function orderStatusMap($type=''){
        $statusArr = [
            100 => 0,
            201 => 1,
            202 => 2,
            300 => 3,
            401 => 4,
            402 => 10,
            500 => 10,
            600 => 10,
        ];
        return isset($statusArr[$type]) ? $statusArr[$type] : $type;    
    }
    
    /**
     * 过滤数据
     */
    public static function filterData($data)
    {
        $filteredData = [];
        foreach ($data as $key => $value) {
            if($value==='') continue;
            $filteredData[$key] = $value;
        }
        return $filteredData;
    }

    /**
     * 发送API请求
     */
    public static function sendRequest($apiType, $requestData)
    {
        // Log::write('----------------start-----------------');
        $requestData = self::filterData($requestData);
        $requestDataJson = json_encode($requestData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $apiConf = self::apiConfig($apiType);

        $interfaceType = $apiConf['interface_type'];
        $dataSign = self::getSign($requestDataJson,$interfaceType);
        $postData = [
            'interfaceType' => $interfaceType,
            'customerCode' => self::$customerCode,
            'requestData' => $requestDataJson,
            'dataSign' => $dataSign,
        ];
        //var_dump($postData);
        $apiUrl = (self::$isSandbox ? self::SANDBOX_API_URL : self::API_URL) .'/'. $apiConf['url'];

        $response = curl_form_post($apiUrl, $postData);
        $result = json_decode($response, true);
//        var_dump(34343);
//        var_dump($postData);
//        var_dump($result);
        if(in_array($apiType,['storeCreate','storeUpdate','orderPreCreate','orderCreate','orderAddition','orderCancel'])){
            Log::write([
                's' => '快递鸟API请求：' . $apiUrl . '，请求参数：',
                'file_line' => __FILE__.__LINE__,
                '$postData' => $postData,
                '$result' => $result,
            ]);
        }

        if($result['resultCode'] != 100 || (in_array($apiType,['orderPreCreate']) && $result['data'][0]['resultCode'] != 100)){
            if($result['resultCode'] != 100){
                $msg = $result['resultCode'].''.$result['reason'];
            }
            if($result['data'][0]['resultCode'] != 100){
                $msg = $result['data'][0]['resultCode'].''.$result['data'][0]['remark'];
            }
            $notice = [];
            $notice['aid']  = self::$aid;
            $notice['bid']  = self::$bid;
            $notice['uid']  = 1;
            $notice['title']= $apiType.'-快递鸟请求失败';
            $notice['content'] = $msg;
            $notice['createtime'] = time();
            Db::name('admin_notice')->insert($notice);
        }
        if($result && $result['resultCode'] == 100){      
            return ['status' => 1, 'msg' => '操作成功', 'data' => $result['data']];
        }else{
            return ['status' => 0, 'msg' => $result['reason']];
        }
    }

    /**
     * 获取配送公司列表
     */
    public static function getShipperList()
    {
        return [
            ['code' => 'SF', 'name' => '顺丰同城'],
            ['code' => 'DADA', 'name' => '达达'],
            ['code' => 'UU', 'name' => 'UU跑腿'],
            ['code' => 'SHUNFENG', 'name' => '顺丰速运'],
            ['code' => 'MEITUAN', 'name' => '美团配送'],
            ['code' => 'ELEME', 'name' => '蜂鸟即配'],
            ['code' => 'DIANWAI', 'name' => '点我达'],
            ['code' => 'FLASH', 'name' => '闪送'],
        ];
    }
    
    /**
     * 预创建订单 - 获取运费预估
     */
    public static function orderPreCreate($order,$post=[],$auto_intra_code=false,$is_auto=0)
    {
        $aid = $order['aid'];
        $bid = $order['bid'];
        $postData = self::getOrderData($order,$post,$auto_intra_code);
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        Log::write('快递鸟预下单订单请求（ordernum）：' .$order['ordernum']);
        $res = self::sendRequest('orderPreCreate',$postData);

        if($res['status']==1){
            $kdnIntraTypes = \app\common\KdniaoExpress::getIntraCodes();
			$intraCodes = explode(',',$post['intra_code']);
			$data = $res['data'];
			$orderDataParams = [];
			$jsonField = ['goodsList','sender','receiver','expect_delivery_time'];

            //不入库的字段
			$unField = ['expect_delivery_time'];
            //入库的字段，防止后期getOrderData方法新增参数这里忘了改入库报错
            $allowFields = Db::table('ddwx_kdniao_express_order')->getFields();
			foreach($postData as $field=>$val){
				$newField = self::camelToDownline($field);
                if(in_array($newField,$unField)){
                    continue;
                }
                if(isset($allowFields[$newField])){
                    if(in_array($newField,$jsonField)){
                        $orderDataParams[$newField] = json_encode($val);
                    }else{
                        $orderDataParams[$newField] = $val;
                    }
                }
			}
			$orderDataParams['aid'] = $order['aid'];
			$orderDataParams['bid'] = $order['bid'];
			$orderDataParams['mid'] = $order['mid'];
			$orderDataParams['orderid'] = $order['id'];
			$orderDataParams['ordernum'] = $order['ordernum'];
			$orderDataParams['ordertype'] = $order['ordertype'];
			$orderDataParams['order_method'] = 'pre_create';
			$orderDataParams['updatetime'] = time();
			$orderDataParams['is_auto'] = $is_auto;
            //手动派单记录操作员
            if(!$is_auto){
                $orderDataParams['uid'] = defined('uid') && !empty(uid)?uid:0;//记录操作员ID
            }
            $exit = Db::name('kdniao_express_order')->where('aid',$order['aid'])->where('bid',$order['bid'])->where('ordertype',$order['ordertype'])->where('orderid',$order['id'])->where('order_method','pre_create')->find();
            if(!$exit){
                $orderDataParams['createtime'] = time();
                $kdnOrderId = Db::name('kdniao_express_order')->insertGetId($orderDataParams);
            }else{
                Db::name('kdniao_express_order')->where('aid',$order['aid'])->where('bid',$order['bid'])->where('id',$exit['id'])->update($orderDataParams);
                $kdnOrderId = $exit['id'];
            }

            $available_intra_list = [];
            $disabled_intra_list = [];
            foreach($data as $k=>$v){
                if($auto_intra_code || in_array($v['intraCode'],$intraCodes)){
                    $intraName = $kdnIntraTypes[$v['intraCode']];
                    $preOrderData = [
                        'aid'=>$order['aid'],
                        'bid'=>$order['bid'],
                        'mid'=>$order['mid'],
                        'ordertype' => $order['ordertype'],
                        'createtime'=>time(),
                        'updatetime'=>time(),
                        'orderid'=>$order['id'],
                        'kdn_orderid'=>$kdnOrderId,
                        'intra_code'=>$v['intraCode'],
                        'total_weight'=>$v['totalWeight']??0,
                        'total_amount'=>$v['totalAmount']??0,
                        'total_distance'=>$v['totalDistance']??0,
                        'product_type'=>1,
                        'kdn_pre_order_code'=>$v['kdnPreOrderCode']??'',
                        'actual_total_fee'=>$v['actualTotalFee']??0,
                        'discount_fee'=>$v['discountFee']??0,
                        'delivery_time'=>$v['deliveryTime']??'',
                        'reject_fee'=>$v['rejectFee']??0,
                        'addition_amount'=>$v['additionAmount']??0,
                        'status'=>$v['resultCode']==100?1:0,
                        'remark'=>$v['remark']??'',
                        'result_code'=>$v['resultCode']??'',
                        'intra_name'=>$intraName,
                    ];

                    //先删除
                    Db::name('kdniao_express_order_goods')->where('aid',$order['aid'])->where('bid',$order['bid'])->where('ordertype',$order['ordertype'])->where('orderid',$order['id'])->delete();

                    Db::name('kdniao_express_order_goods')->insert($preOrderData);

                    if($preOrderData['status']==1){
                            $available_intra_list[] = $preOrderData;
                    }else{
                            $disabled_intra_list[] = $preOrderData;
                    }
                }
            }
            $intra_list = array_merge($available_intra_list,$disabled_intra_list);
            $res['kdn_orderid'] = $kdnOrderId;
            $res['intra_list'] = $intra_list;
        }
        $res['params'] = $postData;
        return $res;
    }
     /**
     * 取消订单
     */
    public static function orderPreCancel($order,$post=[])
    {
        $aid = $order['aid'];
        $bid = $order['bid'];
        $postData = [];
        $postData['cancelType'] = $post['cancelType']??1;//1：下单人  2：平台  3：商家
        $postData['kdnOrderCode']= $order['kdn_order_code']??'';
        $postData['cancelCode']= $post['cancelCode']??'';
        $postData['cancelReason']= $post['cancelReason']??'';
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('orderPreCancel',$postData);
        $res['params'] = $postData;
        return $res;
    }
    /**
     * 创建系统配送单并同步发送快递鸟
     * @param array $order 订单数据
     * @param array $data post数据|自定义追加数据
     * @param bool $auto_intra_code 为true时,走优选模式(快递鸟自动分配运力)
     * @return array
     */
    public static function addOrder($order,$post=[],$auto_intra_code=true,$needPreCreate=false,$is_auto=0){
        $aid = $order['aid'];
        $bid = $order['bid'];
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $store = self::getKdniaoStore($aid,$bid);

        Db::startTrans();
        $intra_code = $post['intra_code']??'';
        $total_amount = $post['total_amount'];
        //是否需要预下单
        if($needPreCreate){
           //先预下单
            $rs = \app\common\KdniaoExpress::orderPreCreate($order,$post,true);
            if($rs['status']!=1){
                Db::rollback();
                Log::write([
                    's' => '-----快递鸟预下单失败---',
                    'file_line' => __FILE__.__LINE__,
                    '$orderid' => $order['id'],
                    '$rs' => $rs,
                ]);

                return $rs;
            }
            $kdn_orderid = $rs['kdn_orderid']??'';
            $intra_list = $rs['intra_list']??[];
            $intraitem = [];
            if($intra_list && $intra_list[0]['status'] == 1){
                $intraitem = $intra_list[0];
                $intra_code = $intraitem['intra_code']??'';
            }
            $orderGoods = Db::name('kdniao_express_order_goods')->where('kdn_orderid',$kdn_orderid)->where('intra_code',$intra_code)->order('id desc')->find();
            if(!$orderGoods) return json(['status'=>0,'msg'=>'运力不存在']);
            $total_amount = $orderGoods['total_amount'];
        }
        $post['order_code'] = \app\common\Common::generateOrderNo($aid,'K');//商家订单号(自定义且不可重复；同一个orderCode订单号只能下单一次)
        $rs = self::orderCreate($order,$post,$auto_intra_code);
        if($rs['status']!=1){
            Db::rollback();
            Log::write([
                's' => '-----快递鸟派单失败---',
                'file_line' => __FILE__.__LINE__,
                '$orderid' => $order['id'],
                '$rs' => $rs,
            ]);
            return $rs;
        }
        //var_dump($rs);exit;
        $data = $rs['data'];
        $params = $rs['params'];

        $express_com = '快递鸟即时配送-'.self::getIntraCodes($params['intraCode']);

        $orderDataParams = [];
        $jsonField = ['goodsList','sender','receiver'];
        //不入库的字段
        $unField = ['expect_delivery_time'];
        //入库的字段，防止后期getOrderData方法新增参数这里忘了改入库报错
        $allowFields = Db::table('ddwx_kdniao_express_order')->getFields();
        foreach($params as $field=>$val){
            $newField = self::camelToDownline($field);
            if(in_array($newField,$unField)){
                continue;
            }
            if(isset($allowFields[$newField])) {
                if (in_array($newField, $jsonField)) {
                    $orderDataParams[$newField] = json_encode($val);
                } else {
                    $orderDataParams[$newField] = $val;
                }
            }
        }
        $orderDataParams['aid'] = $order['aid'];
        $orderDataParams['bid'] = $order['bid'];
        $orderDataParams['mid'] = $order['mid'];
        $orderDataParams['orderid'] = $order['id'];
        $orderDataParams['ordernum'] = $order['ordernum'];
        $orderDataParams['order_method'] = 'create';
        $orderDataParams['ordertype'] = $order['ordertype'];
        $orderDataParams['total_amount'] = $total_amount;
        $orderDataParams['original_total_amount'] = $total_amount;
//        $orderDataParams['original_mendian_money'] = $mdmoney;
//        $orderDataParams['original_admin_money'] = $adminmoney;
        $orderDataParams['createtime'] = time();
        $orderDataParams['updatetime'] = time();
        $orderDataParams['kdn_order_code'] = $data['kdnOrderCode']??'';
        $orderDataParams['order_code'] = $data['orderCode']??'';
        $orderDataParams['total_weight'] = $data['total_weight']??$params['totalWeight'];
        $orderDataParams['reason'] = '待接单';
        $orderDataParams['create_time'] = date('Y-m-d H:i:s',time());
        $orderDataParams['status'] = 1;
        $orderDataParams['order_status'] = 100;//待接单
        $orderDataParams['insurance_money'] = $post['insurance_money'] ?? 0;//保价金额
        $orderDataParams['is_auto'] = $is_auto;
        //手动派单记录操作员
        if(!$is_auto){
            $orderDataParams['uid'] = defined('uid') && !empty(uid)?uid:0;//记录操作员ID
        }
        $kdniao_express_order_id = Db::name('kdniao_express_order')->insertGetId($orderDataParams);


        if($order['ordertype']=='cycle'){
            //周期购订单需要单独处理
            Db::name('cycle_order_stage')->where('aid',$aid)->where('bid',$bid)->where('id',$order['stage_id'])->update(['express_com'=>$express_com,'express_no'=>$data['kdnOrderCode'],'send_time'=>time(),'status'=>2,'kdniao_express_order_id' => $kdniao_express_order_id]);
            Db::name($order['ordertype'].'_order')->where('aid',$aid)->where('bid',$bid)->where('id',$order['id'])->update(['express_com'=>$express_com,'express_no'=>$data['kdnOrderCode'],'send_time'=>time(),'status'=>2,'kdniao_express_order_id' => $kdniao_express_order_id]);
        }else{
            Db::name($order['ordertype'].'_order')->where('aid',$aid)->where('bid',$bid)->where('id',$order['id'])->update(['express_com'=>$express_com,'express_no'=>$data['kdnOrderCode'],'send_time'=>time(),'status'=>2,'kdniao_express_order_id' => $kdniao_express_order_id]);
            if(\app\common\Order::hasOrderGoodsTable($order['ordertype'])){
                Db::name($order['ordertype'].'_order_goods')->where('orderid',$order['id'])->where('aid',$aid)->update(['status'=>2]);
            }
        }

        //发货信息录入 微信小程序+微信支付
        if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
            \app\common\Order::wxShipping($aid,$order,$order['ordertype']);
        }

        //获取预下单信息
        $pre_where = [];
        $pre_where[] = ['o.aid','=',$aid];
        $pre_where[] = ['o.bid','=',$bid];
        $pre_where[] = ['o.order_method','=','pre_create'];
        $pre_where[] = ['o.ordernum','=',$order['ordernum']];
        $pre_where[] = ['o.ordertype','=',$order['ordertype']];
        $pre_order = Db::name('kdniao_express_order')->alias('o')
            ->leftJoin('kdniao_express_order_goods og','og.kdn_orderid = o.id')
            ->field('o.sender,o.receiver,og.delivery_time,og.total_distance')
            ->where($pre_where)->order('og.id desc')->find();

        $business = Db::name('business')->where('aid',$aid)->where('id',$bid)->find();
        $business['name'] = $store['store_name'] ?? $business['name'];
        $business['longitude'] = $store['longitude'] ?? $business['longitude'];
        $business['latitude'] = $store['latitude'] ?? $business['latitude'];
        $business['address'] = $store['address'] ?? $business['address'];
        $business['tel'] = $store['mobile'] ?? $store['phone'];

        $psorderdata = [];
        $psorderdata['aid'] = $order['aid'];
        $psorderdata['bid'] = $order['bid'];
        $psorderdata['mid'] = $order['mid'];
        $psorderdata['orderid'] = $order['id'];
        $psorderdata['ordernum'] = $order['ordernum'];
        $psorderdata['mdid'] = $order['mdid'];
        $psorderdata['kdniao_express_order_id'] = $kdniao_express_order_id;
        $psorderdata['psid'] = -3;
        $psorderdata['createtime'] = time();
        $psorderdata['status'] = 0;
        $psorderdata['type'] = $order['ordertype'].'_order';
        $psorderdata['orderinfo'] =  jsonEncode($order);
        $psorderdata['prolist'] = $order['item_list'] ? jsonEncode($order['item_list']) :'';
        $psorderdata['binfo'] = jsonEncode($business);
        $psorderdata['longitude'] = $params['sender']['longitude'] ?? '';//商家坐标
        $psorderdata['latitude'] = $params['sender']['latitude'] ?? '';
        $psorderdata['longitude2'] = $params['receiver']['longitude2'] ?? '';//用户坐标
        $psorderdata['latitude2'] = $params['receiver']['latitude2'] ?? '';
        $psorderdata['juli'] = $pre_order ? $pre_order['total_distance'] : '';
        $psorderdata['yujitime'] = $pre_order ? strtotime($pre_order['delivery_time']) : '';

        $psorderid = Db::name('peisong_order')->insertGetId($psorderdata);

        Db::commit();
        return $rs;
    }
    /**
     * 创建订单
     */
    public static function orderCreate($order,$data,$auto_intra_code=false)
    {
        $aid = $order['aid'];
        $bid = $order['bid'];
        $postData = self::getOrderData($order,$data,$auto_intra_code);
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        Log::write('快递鸟正式下单订单请求（ordernum）：' .$order['ordernum']);
        $res = self::sendRequest('orderCreate',$postData);
        $res['params'] = $postData;
        return $res;
    }
    
    /**
     * 取消订单
     */
    public static function orderCancel($order,$post=[])
    {
        $aid = $order['aid'];
        $bid = $order['bid'];
        $postData = [];
        $postData['cancelType'] = $post['cancelType']??1;//1：下单人  2：平台  3：商家
        $postData['kdnOrderCode']= $order['kdn_order_code']??'';
        $postData['cancelCode']= $post['cancelCode']??'';
        $postData['cancelReason']= $post['cancelReason']??'';
        // Log::write('-----post---');
        // Log::write($postData);
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('orderCancel',$postData);
        // Log::write('-----res---');
        // Log::write($res);
        $res['params'] = $postData;
        return $res;
    }

    /**
     * 查询订单
     */
    public static function orderQuery($aid,$bid,$kdnOrderCode)
    {
        $postData = [];
        $postData['kdnOrderCode']= $kdnOrderCode??'';
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('orderQuery',$postData);
        $res['params'] = $postData;
        return $res;
    }

    /*
     * 订单加价类型查询接口
     */
    public static function orderAdditionTypes($aid,$bid,$kdnOrderCodes){
        $postData = [];
        if(!is_array($kdnOrderCodes)){
            $kdnOrderCodes = [$kdnOrderCodes];
        }
        $postData['kdnOrderCodes'] = $kdnOrderCodes;
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('orderAdditionTypes',$postData);
        if($res['status'] == 1){
           if(count($kdnOrderCodes) == 1){
               $res['data']= $res['data'][0];
           }
        }
        $res['params'] = $postData;
        return $res;
    }
    /*
     * 订单加价
     */
    public static function orderAddition($order,$post=[])
    {
        $aid = $order['aid'];
        $bid = $order['bid'];
        $postData = [];
        $postData['additionTypeCode'] = $post['additionTypeCode']??1;
        $postData['kdnOrderCode']= $order['kdn_order_code']??'';
        $postData['additionAmount']= $post['additionAmount']??'';
        $postData['additionSign'] = ''.date('YmdHis').$postData['additionTypeCode'].$postData['additionAmount'];
        if($post['remark']){
            $postData['remark']= $post['remark'];
        }
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('orderAddition',$postData);
        $res['params'] = $postData;

        if($res['status'] == 0 && $res['msg'] == '加价失败'){
            $res['msg'] = '骑手已接单，加价失败';
        }
        return $res;
    }
    /*
     * 订单加价查询接口
     */
    public static function orderAdditionQuery($aid,$bid,$kdnOrderCode)
    {
        $postData = [];
        $postData['kdnOrderCode']= $kdnOrderCode??'';
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('orderAdditionQuery',$postData);
        $res['params'] = $postData;
        return $res;
    }


    /**
     * 查询配送员轨迹
     */
    public  static function getOrderTimeLine($order,$title='title',$desc='desc'){
        //时间线
        $timeLineList = [
            [
                $title=>'创建时间',
                $desc=>date('Y-m-d H:i:s',$order['createtime'])
            ],
            [
                $title=>'推单时间',
                $desc=>$order['create_time']??'暂无'
            ],
            [
                $title=>'接单时间',
                $desc=>$order['accept_time']??'暂无'
            ],
            [
                $title=>'到店时间',
                $desc=>$order['arrive_time']??'暂无'
            ],
            [
                $title=>'取件时间',
                $desc=>$order['take_time']??'暂无'
            ],
            [
                $title=>'送达时间',
                $desc=>$order['delivery_time']??'暂无'
            ],
            [
                $title=>'签收时间',
                $desc=>$order['sign_time']??'暂无'
            ]
        ];
        //过滤timeLineList desc为空的
        $timeLineListnew = [];
        foreach($timeLineList as $k=>$v){
            if(!empty($v[$desc]) && $v[$desc] != '暂无'){
                $timeLineListnew[] = $v;
            }
        }
        if($order['cancel_time']){

            $timeLineListnew[] = [
                $title=>'取消时间',
                $desc=>$order['cancel_time']??'暂无'
            ];
        }
        $timeLineList = $timeLineListnew;
        $timeLineIndex = -1;
        foreach($timeLineList as $k=>$v){
            if(!empty($v[$desc]) && $v[$desc] != '暂无'){
                $timeLineIndex = $k;
            }
        }
        return ['timeLineList'=>$timeLineList,'timeLineIndex'=>$timeLineIndex];
    }
    public static function getOrderData($order,$data,$auto_intra_code=false){
        $aid = $order['aid'];
        $bid = $order['bid'];

        $goods_type = 99; //'其他';
        $goods_third_type = 2197; //'其他';
        $store = self::getKdniaoStore($aid,$bid);
        if($store['store_goods_type']){
            $goods_type = $store['store_goods_type'];
        }
        $goods_list = [];
        $order_goods = self::getOrderGoodsList($aid,$order['ordertype'],$order['id']);
        foreach($order_goods as $k=>$v){
            $goods_list[] = [
                'categoryThree'=> $goods_third_type,
                'goodsName' => $v['name'] ?? '',
                'unit'=> '个',
                'quantity' => $v['num'] ?? 1,
                'goodsPrice' => $v['sell_price'] ?? $v['cost_price'],
            ];
        }
        $postData = [
            'storeBusinessType' => 1,//1商家门店 2个人即时配送(无需创建门店即可下单)
            // 'merchantName' => $data['merchant_name'] ?? '',
            'appointmentType' => $data['appointment_type'] ?? 0,//0：立即单、1：预约单
            'travelWay' => 0,//交通方式，默认0：不指定
            'deliveryType' => 1,//1：帮我送   2：帮我取，
            'lbsType' => $data['lbs_type'] ?? 3,//1:百度地图、 2:高德地图 、3:腾讯地图
            'goodsType' => $goods_type,
            'goodsNum' => $data['total_num'] ?? 1,
            'totalWeight' => $data['total_weight'] ?? 1,
            'totalVolume' => $data['total_volume'] ?? 1,
            'insured' => $data['insured'] ?? 0,
            'orderName' => $store['contact_name'] ?? '',//下单人[默认取门店联系人]
            'orderMobile' => $store['mobile'] ?? '',//下单人手机号[默认取门店手机号]
            'orderPhone' => $store['phone'] ?? '',//下单人固定电话[默认取门店固定电话]
            'goodsList' => $goods_list,
            'pickupCode' => $order['mealcode'] ?$order['mealcode']:$data['pickup_code'] ?? '',//取件码
            'sender' => [
                'provinceName' => $store['province_name'] ?? '',
                'cityName' => $store['city_name'] ?? '',
                'areaName' => $store['area_name'] ?? '',
                'address' => $store['address'] ?? '',
                'name' => $store['contact_name'] ?? '',
                'mobile' => $store['mobile'] ?? '',
                'longitude' => $store['longitude'] ?? '',
                'latitude' => $store['latitude'] ?? '',
            ],
            'receiver' => [
                'address' => $order['area'].$order['address'] ?? '',
                'name' => $order['linkman'] ?? '',
                'mobile' => $order['tel'] ?? '',
                'longitude' => $order['longitude'] ?? '',
                'latitude' => $order['latitude'] ?? '',
            ],
            'notifyUrl' => PRE_URL.'/?s=/ApiKdniaoExpressNotify/index/aid/'.$aid,
        ];

        $postData['productTypeCode'] = $data['product_type_code'] ?? '';//产品类型编码
        $postData['intraCode'] = $data['intra_code'] ?? '';//即时配编码(预下单时支持多个,多个即时配编码用逗号分隔，示例：SFTC,UU,SS,DD,FN)

         //判断是不是预约单
        if($order['freight_time']){
            $postData['appointmentType'] = 1;//预约单

            //用户选择的配送时间
            $freight_time_arr1 = explode(' ',$order['freight_time']);
            $freight_time_arr2 = explode('~',$freight_time_arr1[1]);

            $freight_time0 = strtotime($freight_time_arr1[0].' '.$freight_time_arr2[0]);
            $freight_time1 = strtotime($freight_time_arr1[0].' '.$freight_time_arr2[1]);

            //获取一小时后时间
            $one_htime = time() + 3660;
            if($one_htime >= $freight_time0 && $one_htime <= $freight_time1){
                $freight_time = $one_htime;
            }else{
                //判断用户选择的开始时间是否大于当前时间一小时
                $user_time = $freight_time0 - time();
                if($user_time >= 3600){
                    //使用用户选择的开始时间
                    $freight_time = $freight_time0;
                }else{
                    //使用用户选择的结束时间
                    $freight_time = $freight_time1;
                }
            }

            //10分钟间隔向上取整
            $seconds = 10 * 60;
            $expectDelivery_time = (int) ceil($freight_time / $seconds) * $seconds;

            //预约单-期望送达时间
            $postData['expectDeliveryTime'] = date('Y-m-d H:i:s',$expectDelivery_time);

            //预约单-预约上门时间 暂时都传用户选择的期望送达时间
            $postData['appointmentTime'] = date('Y-m-d H:i:s',$expectDelivery_time);
        }else{
            $postData['appointmentType'] = 0;//普通单
        }
        //物品声明价值，单位：元; insured=1，物品声明价值必填，根据声明价值计算需要支付的保价费
        if($postData['insured'] == 1){
            $postData['declaredValue'] = $data['declared_value'] ?? $order['totalprice'];
        }
        if($store['kdn_store_code']){
            $postData['merchantCode'] = $store['kdn_store_code'] ?? '';
        }else{
            $postData['storeCode'] = $store['store_code'] ?? '';
        }
        if($data['order_code']){
            $postData['orderCode'] = $data['order_code'];
        }
        return $postData;
    }
    public static function getStoreData($data){
        $postData = [
            'storeCode' => $data['store_code'] ?? '',
            'storeName' => $data['store_name'] ?? '',
            'storeGoodsType' => $data['store_goods_type'] ?? '',
            'provinceName' => $data['province_name'] ?? '',
            'cityName' => $data['city_name'] ?? '',
            'areaName' => $data['area_name'] ?? '',
            'address' => $data['address'] ?? '',
            'lbsType' => 3,//$data['lbs_type'] ?? '',
            'longitude' => $data['longitude'] ?? '',
            'latitude' => $data['latitude'] ?? '',
            'contactName' => $data['contact_name'] ?? '',
            'mobile' => $data['mobile'] ?? '',
            'phone' => $data['phone'] ?? '',
            'idCardFront' => $data['id_card_front_hash'] ?? '',
            'idCardBack' => $data['id_card_back_hash'] ?? '',
            'idCard' => $data['id_card'] ?? '',
            'idCardName' => $data['id_card_name'] ?? '',
            'creditCode' => $data['credit_code'] ?? '',

            //选填
            'startBusinessTime' => $data['start_business_time'] ?? '',
            'endBusinessTime' => $data['end_business_time'] ?? '',
            'remark' => $data['remark'] ?? '',
            'attachType' => 3,//hash
            'license' => $data['license_hash'] ?? '',
            'shopPicture' => $data['shop_picture_hash'] ?? '',
            'handheldLicencePic' => $data['handheld_licence_pic_hash'] ?? '',
            'foodLicensePic' => $data['food_license_pic_hash'] ?? '',
            'medicalEquipmentLicensePic' => $data['medical_equipment_license_pic_hash'] ?? '',
            'secondMedicalEquipmentLicensePic' => $data['second_medical_equipment_license_pic_hash'] ?? '',
            'tabacooLicensePic' => $data['tabacoo_license_pic_hash'] ?? '',
            'medicalInstitutionLicensePic' => $data['medical_institution_license_pic_hash'] ?? '',
            'medicineLicensePic' => $data['medicine_license_pic_hash'] ?? '',
            'kdnBrandCode' => $data['kdn_brand_code'] ?? '',
       ];
       return $postData;
    }
    /**
     * 创建门店
     */
    public static function storeCreate($aid,$bid,$data)
    {
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $postData = self::getStoreData($data);
        $res = self::sendRequest('storeCreate',$postData);
        return $res;
    }
    
    
    /**
     * 更新门店
     */
    public static function storeUpdate($aid,$bid,$data)
    {
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;

        $postData = self::getStoreData($data);
        $res = self::sendRequest('storeUpdate',$postData);
        return $res;
    }
    
    /**
     * 查询门店审核状态
     */
    public static function storeStatusQuery($aid,$bid,$storeCode='',$kdnStoreCode='')
    {
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;

        $postData = [];
        if($kdnStoreCode){
            $postData['kdnStoreCode'] = $kdnStoreCode;
        }
        if($storeCode){
            $postData['storeCode'] = $storeCode;
        }
        $res = self::sendRequest('storeStatusQuery',$postData);
        return $res;
    }

    //刷新配送员的经纬度
    public static function refreshLbsMap($order=[]){
        if(!$order['kdn_order_code']){
            return ['status'=>0,'msg'=>'订单号不能为空'];
        }
        $postData = [];
        $postData['kdnOrderCode']= $order['kdn_order_code']??'';
        $aid = $order['aid'];
        $bid = $order['bid'];
        $res = self::lbsMapQuery($aid,$bid,$postData['kdnOrderCode']);
        if($res['status'] == 1){
            $data = $res['data'];
            $update = [];
            if($data['estimate_delivery_time']){
                $update['estimate_delivery_time'] = $data['estimate_delivery_time'];
            }
            $last_latitude = $last_longitude = '';
            $locations = $data['locations'] ?? [];
            if(count($locations) > 0){
                $last_latitude = $locations[count($locations)-1]['latitude'] ?? '';
                $last_longitude = $locations[count($locations)-1]['longitude'] ?? '';
            }
            if($last_latitude && $last_longitude){
                $update['courier_latitude'] = $last_latitude;
                $update['courier_longitude'] = $last_longitude;
            }
            // Log::write('-----配送员经纬度---');
            // Log::write($update);
            if($update){
                Db::name('kdniao_express_order')->where('id',$order['id'])->update($update);
            }
        }
        return $res;
    }

    //查询配送员轨迹地图外链
    public static function lbsMapUrlQuery($aid,$bid,$kdnOrderCode,$mapType=3){
        $postData = [];
        $postData['kdnOrderCode']= $kdnOrderCode??'';
        $postData['mapType'] = $mapType;
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('lbsMapUrlQuery',$postData);
        return $res;
    }
    //查询配送员轨迹坐标
    public static function lbsMapQuery($aid,$bid,$kdnOrderCode){
        $postData = [];
        $postData['kdnOrderCode']= $kdnOrderCode??'';
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('lbsMapQuery',$postData);
        return $res;
    }

    public static function storeTypes($type=''){
       $types = [
        1=>'文件',
        2=>'电子产品',
        3=>'蛋糕',
        4=>'快餐食品',
        5=>'鲜花绿植',
        6=>'海鲜水产',
        7=>'汽车配件',
        8=>'宠物',
        9=>'母婴',
        10=>'医疗健康',
        11=>'教育',
        12=>'服装',
        13=>'百货',
        14=>'水果',
        15=>'图文广告',
        16=>'饮品',
        99=>'其他',
       ];
       if($type===''){
           //return self::formatArray($types);
           return $types;
       }else{
           return $types[$type] ?? '';
       }
    }

    public static function formatArray($array,$value="text",$key="value"){
        $returnArr = [];
        foreach ($array as $k=>$v){
            $returnArr[] = [
                $key => $k,
                $value=>$v
            ];
        }
        return $returnArr;
    }

    public static function uploadimg($aid,$bid,$imgUrl)
    {   
        if(!$imgUrl){
            return json(['status' => 0, 'msg' => '未获取到图片信息']);
        }
		// 通过图片url得到图片的base64格式的信息
		$pathInfo = pathinfo($imgUrl);
		$suffix = '.'.$pathInfo['extension'];
		$imgContent = curl_get($imgUrl);
		$base64Img = base64_encode($imgContent);
        $init_res = self::initConfig($aid,$bid);
        if(isset($init_res['status']) && $init_res['status'] == 0) return $init_res;
        $res = self::sendRequest('uploadimg',['imageBase64'=>$base64Img, 'imageType'=>$suffix]);
        return $res;
    }

    public static function lbsTypes($type=''){
        $types = [
            // 1 => '百度地图',
            // 2 => '高德地图',
            3 => '腾讯地图',
        ];
        if ($type === '') {
            return self::formatArray($types);
        } else {
            return $types[$type] ?? '';
        }
    }


    public static function intraCodeType($type='') {
        $arr = ['ZXQD'=>'快递鸟优配','ZNDD'=>'智选服务商'];
        if($type===''){
            return self::formatArray($arr);
        }
        return $arr[$type] ?? $type;
    }

    public static function regUrl(){
        return ['isv_url'=>'https://biz.kdniao.com/bind-login?code=a60a7304e20545eb99eacf3db7fdc987&type=1','url'=>'https://biz.kdniao.com/login'];
    }

    public static function regChannels($type=''){
        $arr = [
            1=>'快速入驻', //点大服务商通道
            0=>'普通入驻',//自主入驻快递鸟
        ];
        if($type===''){
            return self::formatArray($arr);
        }
        return $arr[$type] ?? $type;
    }

    public static function getweight($aid,$order,$type)
    {
        //获取重量
        $weight = 0;//默认一千克
        $num = 0;
        $money = 0;
        if($type == 'cycle'){
            $orderinfo = Db::name('cycle_order')->where('id',$order['id'])->find();
            if($orderinfo){
                $guige = Db::name('cycle_guige')->where('id',$orderinfo['ggid'])->where('aid',$aid)->find();
                if($guige && $guige['weight'] && !empty($guige['weight'])){
                    $weight = $order['num'] * $guige['weight']/1000;
                }else{
                    $weight = 1;
                }
                $money += $order['num'] * $guige['sell_price'];
                $num += $order['num'];
            }
        }else if($type == 'restaurant_takeaway'){
            $ordergoods = Db::name('restaurant_takeaway_order_goods')->where('orderid',$order['id'])->select()->toArray();
            if($ordergoods){
                foreach($ordergoods as $ogv){
                    $guige = Db::name('restaurant_product_guige')->where('id',$ogv['ggid'])->where('aid',$aid)->find();
                    if($guige && $guige['weight'] && !empty($guige['weight'])){
                        $weight += $ogv['num'] * $guige['weight']/1000;
                    }else{
                        $weight = 1;
                    }
                    $money += $ogv['num'] * $guige['sell_price'];
                    $num += $ogv['num'];
                }
                unset($ogv);
            }
        }else{
            //查询_order位置
            //$pos = strrpos($type,'_order');
            //截取前面
            $pre = $type;

            if($type == 'collage' || $type == 'lucky_collage' || $type == 'seckill'){
                $guige = Db::name($pre.'_guige')->where('id',$order['ggid'])->where('aid',$aid)->find();
                if($guige && $guige['weight'] && !empty($guige['weight'])){
                    $weight = $order['num'] * $guige['weight']/1000;
                }else{
                    $weight = 1;
                }
                $money += $order['num'] * $order['sell_price'];
                $num = $order['num'];
            }else if($type == 'kanjia' || $type == 'tuangou'){
                $product = Db::name($pre.'_product')->where('id',$order['proid'])->where('aid',$aid)->find();
                if($product && $product['weight'] && !empty($product['weight'])){
                    $weight = $order['num'] * $product['weight']/1000;
                    $money += $order['num'] * $product['sell_price'];
                    $num = $order['num'];
                }else{
                    $weight = 1;
                    $money += $order['num'] * $order['sell_price'];
                    $num = $order['num'];
                }
            }else if($type == 'scoreshop'){
                $ordergoods = Db::name($pre.'_order_goods')->where('orderid',$order['id'])->select()->toArray();

                if($ordergoods){
                    foreach($ordergoods as $ogv){
                        $guige = Db::name($pre.'_guige')->where('id',$ogv['ggid'])->where('aid',$aid)->find();
                        if($guige && $guige['weight'] && !empty($guige['weight'])){
                            $weight += $ogv['num'] * $guige['weight']/1000;
                            $money += $ogv['num'] * $guige['sell_price'];
                            $num += $ogv['num'];
                        }else{
                            $weight += 1;
                            $money += $ogv['num'] * $ogv['sell_price'];
                            $num += $ogv['num'];
                        }
                    }
                    unset($ogv);
                }
            }else if($type == 'shop'){
                $ordergoods = Db::name($pre.'_order_goods')->where('orderid',$order['id'])->select()->toArray();

                if($ordergoods){
                    foreach($ordergoods as $ogv){
                        $weight += $ogv['total_weight']/1000;
                        $money += $ogv['totalprice'];
                        $num += $ogv['num'];
                    }
                    unset($ogv);
                }
            }
        }
        if(empty($weight)){
            $weight = 1;
        }
        //return $weight;
        return ['num' => $num,'weight' => $weight,'money'=>$money];
    }

    //驼峰转下划线
    public static function camelToDownline($str){
        $dstr = preg_replace_callback('/([A-Z]+)/',function($matchs){
            return '_'.strtolower($matchs[0]);
        },$str);
        return trim(preg_replace('/_{2,}/','_',$dstr),'_');
    }
    //下划线转驼峰
    public static function downlineToCamel($str){
        $str = preg_replace_callback('/_([a-zA-Z])/', function($matchs){
            return strtoupper($matchs[1]);
        }, $str);
        return lcfirst($str);
    }

    public static function formatArrayByField($array,$valueField='name',$keyField='id',$value="text",$key="value"){
        $returnArr = [];
        foreach ($array as $k=>$v){
            if(isset($v[$valueField]) && isset($v[$keyField])){
                $returnArr[] = [
                    $key => $v[$keyField],
                    $value=>$v[$valueField]
                ];
            }
        }
        return $returnArr;
    }

    public static function getNoorderweight($aid,$ordergoods)
    {
        //获取重量
        $weight = 0;//默认一千克
        $num = 0;
        $money = 0;
        //var_dump($ordergoods);
        if($ordergoods){
            foreach($ordergoods as $ogv){
                if($ogv['guige'] && $ogv['guige']['weight'] && !empty($ogv['guige']['weight'])){
                    $weight += $ogv['num'] * $ogv['guige']['weight']/1000;
                }
                $money += $ogv['num'] * $ogv['guige']['sell_price'];
                $num += $ogv['num'];
            }
            unset($ogv);
        }else{
            $weight = 1;
            $num = 1;
        }
        if(empty($weight)){
            $weight = 1;
        }
        //return $weight;
        return ['num' => $num,'weight' => $weight,'money'=>$money];
    }

    public static function getNoOrderData($aid,$bid,$data,$address,$order_goods,$freight_time=''){
        $goods_type = 99; //'其他';
        $goods_third_type = 2197; //'其他';
        $store = self::getKdniaoStore($aid,$bid);
        if($store['store_goods_type']){
            $goods_type = $store['store_goods_type'];
        }
        $goods_list = [];

        foreach($order_goods as $k=>$v){
            $goods_list[] = [
                'categoryThree'=> $goods_third_type,
                'goodsName' => $v['product']['name'] ?? '',
                'unit'=> '个',
                'quantity' => $v['num'] ?? 1,
                'goodsPrice' => $v['guige']['sell_price'] ?? $v['guige']['cost_price'],
            ];
        }
        $postData = [
            'storeBusinessType' => 1,//1商家门店 2个人即时配送(无需创建门店即可下单)
            // 'merchantName' => $data['merchant_name'] ?? '',
            'appointmentType' => $data['appointment_type'] ?? 0,//0：立即单、1：预约单
            'travelWay' => 0,//交通方式，默认0：不指定
            'deliveryType' => 1,//1：帮我送   2：帮我取，
            'lbsType' => 3,//1:百度地图、 2:高德地图 、3:腾讯地图
            'goodsType' => $goods_type,
            'goodsNum' => $data['total_num'] ?? 1,
            'totalWeight' => $data['total_weight'] ?? 1,
            'totalVolume' => $data['total_volume'] ?? 1,
            'insured' => $data['insured'] ?? 0,
            'orderName' => $store['contact_name'] ?? '',//下单人[默认取门店联系人]
            'orderMobile' => $store['mobile'] ?? '',//下单人手机号[默认取门店手机号]
            'orderPhone' => $store['phone'] ?? '',//下单人固定电话[默认取门店固定电话]
            'goodsList' => $goods_list,
            'sender' => [
                'provinceName' => $store['province_name'] ?? '',
                'cityName' => $store['city_name'] ?? '',
                'areaName' => $store['area_name'] ?? '',
                'address' => $store['address'] ?? '',
                'name' => $store['contact_name'] ?? '',
                'mobile' => $store['mobile'] ?? '',
                'longitude' => $store['longitude'] ?? '',
                'latitude' => $store['latitude'] ?? '',
            ],
            'receiver' => [
                'address' => $address['area'].$address['address'] ?? '',
                'name' => $address['name'] ?? '',
                'mobile' => $address['tel'] ?? '',
                'longitude' => $address['longitude'] ?? '',
                'latitude' => $address['latitude'] ?? '',
            ],
        ];

        $postData['productTypeCode'] = $data['product_type_code'] ?? '';//产品类型编码
        $postData['intraCode'] = $data['intra_code'] ?? '';////即时配编码(预下单时支持多个,多个即时配编码用逗号分隔，示例：SFTC,UU,SS,DD,FN)

        //是否是预约单
        if($freight_time){
            $postData['appointmentType'] = 1;//预约单

            //用户选择的配送时间
            $freight_time_arr1 = explode(' ',$freight_time);
            $freight_time_arr2 = explode('~',$freight_time_arr1[1]);

            $freight_time0 = strtotime($freight_time_arr1[0].' '.$freight_time_arr2[0]);
            $freight_time1 = strtotime($freight_time_arr1[0].' '.$freight_time_arr2[1]);

            //获取一小时后时间
            $one_htime = time() + 3660;
            if($one_htime >= $freight_time0 && $one_htime <= $freight_time1){
                $freight_time = $one_htime;
            }else{
                //判断用户选择的开始时间是否大于当前时间一小时
                $user_time = $freight_time0 - time();
                if($user_time >= 3600){
                    //使用用户选择的开始时间
                    $freight_time = $freight_time0;
                }else{
                    //使用用户选择的结束时间
                    $freight_time = $freight_time1;
                }
            }

            //10分钟间隔向上取整
            $seconds = 10 * 60;
            $expectDelivery_time = (int) ceil($freight_time / $seconds) * $seconds;

            //预约单-期望送达时间
            $postData['expectDeliveryTime'] = date('Y-m-d H:i:s',$expectDelivery_time);

            //预约单-预约上门时间 暂时都传用户选择的期望送达时间
            $postData['appointmentTime'] = date('Y-m-d H:i:s',$expectDelivery_time);
        }else{
            $postData['appointmentType'] = 0;//普通单
        }

        if($store['kdn_store_code']){
            $postData['merchantCode'] = $store['kdn_store_code'] ?? '';
        }else{
            $postData['storeCode'] = $store['store_code'] ?? '';
        }

        return $postData;
    }

    //下单前查询运费
    public static function getKdniaoFreightfee($aid,$bid,$address,$prodata,$ordertype='shop',$freight_time=''){

        $kdn_freight_fee_arr = null;

        //查询重量
        $weight = self::getNoorderweight($aid,$prodata);//默认一千克

        $total_weight = $weight['weight'] ?? 1;//重量，单位kg，
        $total_volume = 1;//体积立方厘米
        $total_num = $weight['num'] ?? 1;
        $goods_money = $weight['goods_money'] ?? '';

        $kdniao_express_set = self::getKdniaoSet($aid,$bid);
        if(isset($kdniao_express_set['status']) && $kdniao_express_set['status'] == 0) return $kdniao_express_set;

        //获取店铺
        $kdniao_express_store = self::getKdniaoStore($aid,$bid);

        //配送方式
        $intraCode = 'ZXQD';//快递鸟优配
        if($kdniao_express_set['express_type'] == 1){
            //手动选择配送方式
            if($kdniao_express_store['store_detail']){
                $expressList = json_decode($kdniao_express_store['store_detail'],true);
                foreach ($expressList as $k=>$v){
                    if($v['storeStatus'] == 4){
                        $intraCode = $v['intraCode'];
                        break;
                    }
                }
            }
        }

        //预下单
        $prepostdata = [
            'appointment_type' => 0,//0：立即单、1：预约单
            'total_num' => $total_num ?? 1,//物品数量
            'total_weight' => $total_weight,//重量
            'total_volume' => $total_volume,//体积
            'intra_code' => 'ZXQD',//即时配编码  预下单默认优配标准
            'product_type_code' => 'YPBZ',//产品类型编码 预下单默认优配标准
        ];

        $postData = self::getNoOrderData($aid,$bid,$prepostdata,$address,$prodata,$freight_time);
        $init_res = self::initConfig($aid,$bid);
        if(self::$adminset) {
            $res = self::sendRequest('orderPreCreate',$postData);
            if($res['status'] == 1){
                if($res['data'][0]['resultCode'] != 100){
                    $res_msg = $res['data'][0]['remark'] ?? '快递鸟错误';
                    if( $res_msg  == '里程超出计费里程上限，请重新编辑地址'){
                        $res_msg = '当前地址距离过远，超出系统计费上限，请重新编辑或更换地址';
                    }
                    return ['status'=>0,'msg'=>$res_msg];
                }
                //$kdn_freight_fee = $res['data'][0]['totalAmount'] ?? 0;
                $kdn_freight_fee = $res['data'][0]['actualTotalFee'] ?? 0;

                //根据实际运费获取加价策略后的金额
                $kdn_freight_fee_arr = self::getJiajiaFrightFee($aid,$bid,$kdn_freight_fee);
            }
        }

        return $kdn_freight_fee_arr;
    }

    //根据实际运费获取加价策略后的金额
    public static function getJiajiaFrightFee($aid,$bid,$freight_fee)
    {
        $kdn_freight_fee = $freight_fee;
        $kdnset = Db::name('kdniao_express_set')->where('aid',$aid)->where('bid',0)->find();
        if($bid == 0){
            //加价策略 平台
            if($kdnset['delivery_markup_money'] > 0){
                if($kdnset['delivery_markup'] == 0){
                    //比例
                    $bl = $kdnset['delivery_markup_money'] / 100;
                    $blm = bcmul($freight_fee, $bl,2);
                    $kdn_freight_fee = bcadd($freight_fee,$blm,2);
                }else{
                    //固定金额
                    $kdn_freight_fee = bcadd($freight_fee,$kdnset['delivery_markup_money'],2);
                }
            }
        }else{
            $kdnset_status = Db::name('business')->where('aid', $aid)->where('id',$bid)->value('kdnset_status');
            if($kdnset_status == 0){//使用平台的配置
                //商户
                //计算收取用户的配送费加价后金额
                if($kdnset['delivery_markup_money'] > 0){
                    if($kdnset['delivery_markup'] == 0){
                        //比例
                        $bl = $kdnset['delivery_markup_money'] / 100;
                        $blm = bcmul($freight_fee, $bl,2);
                        $kdn_freight_fee = bcadd($freight_fee,$blm,2);
                    }else{
                        //固定金额
                        $kdn_freight_fee = bcadd($freight_fee,$kdnset['delivery_markup_money'],2);
                    }
                }


                $kdn_freight_price_business = $freight_fee;
                //计算平台要收取商户的配送费加价后金额
                if($kdnset['delivery_markup_money_b'] > 0){
                    if($kdnset['delivery_markup_b'] == 0){
                        //比例
                        $bl = $kdnset['delivery_markup_money_b'] / 100;
                        $blm = bcmul($freight_fee, $bl,2);
                        $kdn_freight_price_business = bcadd($freight_fee,$blm,2);
                    }else{
                        //固定金额
                        $kdn_freight_price_business = bcadd($freight_fee,$kdnset['delivery_markup_money_b'],2);
                    }
                }
            }else{
                //使用商户自己的
                $kdnset = Db::name('kdniao_express_set')->where('aid',$aid)->where('bid',$bid)->find();
                if($kdnset['delivery_markup'] == 0){
                    //比例
                    $bl = $kdnset['delivery_markup_money'] / 100;
                    $blm = bcmul($freight_fee, $bl,2);
                    $kdn_freight_fee = bcadd($freight_fee,$blm,2);
                }else{
                    //固定金额
                    $kdn_freight_fee = bcadd($freight_fee,$kdnset['delivery_markup_money'],2);
                }
            }
        }

        return ['kdn_freight_fee' => $kdn_freight_fee, 'kdn_freight_price_business' => $kdn_freight_price_business ?? 0];
    }

    //自动派单
    public static function autoAddOrder($aid,$bid,$orderid,$ordertype,$yuyue_err=0){

        $kdn_auth_user = Db::name('admin_user')->where('aid',$aid)->where('bid',$bid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
        $kdn_auth_data = !empty($kdn_auth_user['auth_data'])?json_decode($kdn_auth_user['auth_data'],true):[];
        //开启快递鸟门店权限才算开启快递鸟（auth_data 元素可能为逗号分隔的多权限串，展开后匹配）
        $kdn_auth_path = [];
        foreach((array)$kdn_auth_data as $kdnauth_v){
            $kdn_auth_path = array_merge($kdn_auth_path,explode(',',$kdnauth_v));
        }
        if($kdn_auth_user['auth_type']!=1 && !in_array('KdniaoExpress/storeEdit',$kdn_auth_path) && !in_array('KdniaoExpress/*',$kdn_auth_path)){
            Log::write([
                's' => '-----快递鸟即时配送订单自动推单-快递鸟门店权限检测ssss---',
                'file_line' => __FILE__.__LINE__,
                '$orderid' => $orderid,
                'msg' => '暂无权限',
            ]);
            return ['status'=>0,'msg'=>'暂无权限'];
        }

        //获取快递鸟配置
        $kdniao_express_set = self::getKdniaoSet($aid,$bid);

        //获取店铺
        $kdniao_express_store = self::getKdniaoStore($aid,$bid);

        if(isset($kdniao_express_set['status']) && $kdniao_express_set['status'] == 0 && $kdniao_express_set['msg']){
            Log::write([
                's' => '-----快递鸟即时配送订单自动推单-快递鸟配置检测ssss---',
                'file_line' => __FILE__.__LINE__,
                '$orderid' => $orderid,
                '$kdniao_express_set[msg]' => $kdniao_express_set['msg'],
            ]);
            return $kdniao_express_set;
        }

        if(isset($kdniao_express_store['status']) && $kdniao_express_store['status'] == 0 && $kdniao_express_store['msg']){
            Log::write([
                's' => '-----快递鸟即时配送订单自动推单-快递鸟店铺检测ssss---',
                'file_line' => __FILE__.__LINE__,
                '$orderid' => $orderid,
                '$kdniao_express_set[msg]' => $kdniao_express_store['msg'],
            ]);
            return $kdniao_express_store;
        }

        if($kdniao_express_set['dispatch_type'] != 1){
            return ['status'=>0,'msg'=>'自动派单未开启'];
        }

        if($bid == 0){
            $order = Db::name($ordertype.'_order')->where('id',$orderid)->where('aid',$aid)->find();
        }else{
            $order = Db::name($ordertype.'_order')->where('id',$orderid)->where('aid',$aid)->where('bid',$bid)->find();
        }
        if($ordertype=='cycle'){
            //周期购订单特殊处理
            $stage_id = Db::name('cycle_order_stage')->where('orderid',$orderid)->where('aid',$aid)->order('id asc')->value('id');
            $order['stage_id'] = $stage_id;
        }

        //预约单推送失败转为立即单推送
        if($yuyue_err == 1){
            $order['freight_time'] = '';
        }

        $order['ordertype'] = $ordertype;
        //查询商品
        $order['item_list'] = self::getOrderGoodsList($aid,$ordertype,$order['id']);


        if (!$order){
            return ['status'=>0,'msg'=>'订单不存在'];
        }

        if ($order['status'] != 1 && $order['status'] != 12){
            return ['status'=>0,'msg'=>'当前订单状态不可操作配送'];
        }

        if($order['freight_type'] != 2){
            return ['status'=>0,'msg'=>'不是同城配送订单'];
        }

        if($bid > 0 && $order['kdn_freight_price_business'] > 0){
            $b_money = Db::name('business')->where('aid', $aid)->where('id',$bid)->value('money');
            if($order['kdn_freight_price_business'] > $b_money){
                Log::write([
                    's' => '-----快递鸟即时配送订单自动推单-商户余额检测ssss---',
                    'file_line' => __FILE__.__LINE__,
                    '$orderid' => $orderid,
                    '$order[kdn_freight_price_business]' => $order['kdn_freight_price_business'],
                    '$b_money' => $b_money,
                    'msg' => '商户余额不足无法推单',
                ]);
                return ['status'=>0,'msg'=>'商户余额不足无法推单'];
            }
        }

        if(\app\common\Order::hasOrderGoodsTable($ordertype)){
            $order['procount'] = Db::name($ordertype.'_order_goods')->where('orderid',$order['id'])->sum('num') ?? 1;
        }else{
            $order['procount'] = $order['num'] ?? 1;
        }

        //配送方式
        $intra_code = 'ZXQD';//快递鸟优配
        if($kdniao_express_set['dispatch_type'] == 1 && $kdniao_express_set['specify_express']){
            //手动选择配送方式
            $intra_code = $kdniao_express_set['specify_express'];
        }

        //获取intra_code和product_type_code产品组合
        $intar_arr = \app\common\KdniaoExpress::getIntraCode($intra_code);

        //查询重量
        $weight = self::getweight($aid,$order,$ordertype);//默认一千克

        $total_weight = $weight['weight'] ?? 1;//重量，单位kg，
        $total_volume = 1;//体积立方厘米
        $total_num = $weight['num'] ?? 1;
        $goods_money = $weight['money'] ?? '';

        //预下单
        $prepostdata = [
            'total_num' => $total_num ?? 1,//物品数量
            'total_weight' => $total_weight,//重量
            'total_volume' => $total_volume,//体积
            'intra_code' => $intar_arr['intra_code'] ?? '',//即时配编码
            'product_type_code' => $intar_arr['product_type_code'] ?? '',//产品类型编码
        ];
        $rs = self::orderPreCreate($order,$prepostdata,false,1);

        if($rs['status'] == 1){
            if($rs['data'][0]['resultCode'] != 100){
                $res_msg= $rs['data'][0]['remark'] ?? '快递鸟错误';
                Log::write([
                    's' => '-----快递鸟即时配送订单自动推单-快递鸟预下单ssss---',
                    'file_line' => __FILE__.__LINE__,
                    '$orderid' => $orderid,
                    '$rs[data][0][remark]' => $rs['data'][0]['remark'],
                ]);

                //预约单推送失败
                if(strpos($res_msg, '预约时间非法') !== false){
                    if($yuyue_err==0){
                        Log::write([
                            's' => '-----快递鸟即时配送订单自动推单-预约单推送失败转普通单ssss---',
                            'file_line' => __FILE__.__LINE__,
                            '$orderid' => $orderid,
                            '$rs[data][0][remark]' => $rs['data'][0]['remark'],
                        ]);
                        return self::autoAddOrder($aid,$bid,$orderid,$ordertype,1);
                    }
                }
            }

            $totalAmount = $rs['data'][0]['actualTotalFee'] ?? 0;//预估运费

            $totalWeight = $rs['data'][0]['totalWeight'] ?? 1;//总重量，单位kg

            if($bid > 0 && $totalAmount > 0){
                $business_total_amount = \app\common\KdniaoExpress::businessSetJiajia($aid,$bid,$totalAmount,0);
                $b_money = Db::name('business')->where('aid', $aid)->where('id',$bid)->value('money');
                if($business_total_amount > $b_money){
                    Log::write([
                        's' => '-----快递鸟即时配送订单自动推单-商户余额不足无法推单---',
                        'file_line' => __FILE__.__LINE__,
                        '$business_total_amount' => $business_total_amount,
                        '$b_money' => $b_money,
                    ]);
                    return ['status'=>0,'msg'=>'商户余额不足无法推单'];
                }
            }
        }

        $postdata = [
            'total_num' => $total_num ?? 1,//物品数量
            'total_weight' => $totalWeight ?? $total_weight,//重量
            'total_volume' => $total_volume ?? 1,//体积
            'intra_code' => $intar_arr['intra_code'] ?? '',//即时配编码
            'product_type_code' => $intar_arr['product_type_code'] ?? '',//产品类型编码
            'total_amount' => $totalAmount ?? 0,//预估运费
        ];
        $rs = self::addOrder($order,$postdata,false,false,1);

        if ($rs['status'] == 0) {
            Log::write([
                's' => '-----快递鸟即时配送订单自动推单-创建订单失败ssss---',
                'file_line' => __FILE__.__LINE__,
                '$orderid' => $orderid,
                '$rs' => $rs,
            ]);
        }

        if($rs['status'] == 1 ){

            if( $bid > 0){
                //获取商户使用平台设置应扣去的费用
                $res_freight = \app\common\KdniaoExpress::businessSetJiajia($order['aid'],$order['bid'],$totalAmount,0,1);
                $business_total_amount = $res_freight['kdn_freight_fee'];
                $business_total_amount_fuwu = $res_freight['kdn_freight_fee_fuwu'];
                if($business_total_amount > 0){
                    //扣除商家余额（加价部分独立扣除）
                    if($business_total_amount_fuwu>0){
                        $business_total_amount = bcsub($business_total_amount,$business_total_amount_fuwu,2);
                    }
                    \app\common\Business::addmoney($aid,$bid,-$business_total_amount,'快递鸟配送费扣除，订单号：'.$order['ordernum'],false,'kdniao_express_addorder',$rs['data']['ordernum']);
                    if($business_total_amount_fuwu>0){
                        \app\common\Business::addmoney($aid,$bid,-$business_total_amount_fuwu,'快递鸟配送服务费扣除，订单号：'.$order['ordernum'],false,'kdniao_express_addorder_fuwu',$rs['data']['ordernum']);
                    }
                }
            }

            //\app\common\System::plog('快递鸟即时配送订单自动推单'.$orderid,$aid);
        }

        return $rs;

    }

    //获取intra_code和product_type_code产品组合
    public static function getIntraCode($params){
        if($params=='YPTH'){
            //优配特惠
            $data = ['intra_code' => 'ZXQD','product_type_code' => 'YPTH','name' => '优配特惠'];
        }else if($params=='YPZX'){
            //优配尊享
            $data = ['intra_code' => 'ZXQD','product_type_code' => 'YPZX','name' => '优配尊享'];
        }else if($params=='YPBZ'){
            //优配标准
            $data = ['intra_code' => 'ZXQD','product_type_code' => 'YPBZ','name' => '优配标准'];
        }else if($params=='SS'){
            //闪送
            $data = ['intra_code' => 'SS','product_type_code' => 'B','name' => '闪送'];
        }else if($params=='SFTC'){
            //顺丰同城
            $data = ['intra_code' => 'SFTC','product_type_code' => 'B','name' => '顺丰同城'];
        }else if($params=='UU'){
            //UU跑腿
            $data = ['intra_code' => 'UU','product_type_code' => 'B','name' => 'UU跑腿'];
        }else if($params=='DD'){
            //达达
            $data = ['intra_code' => 'DD','product_type_code' => 'B','name' => '达达'];
        }else if($params=='FN'){
            //蜂鸟配送
            $data = ['intra_code' => 'FN','product_type_code' => 'B','name' => '蜂鸟配送'];
        }else if($params=='MTPS'){
            //美团配送
            $data = ['intra_code' => 'MTPS','product_type_code' => 'B','name' => '美团配送'];
        }else{
            //优配标准
            $data = ['intra_code' => 'ZXQD','product_type_code' => 'YPBZ','name' => '优配标准'];
        }

        return $data;
    }

    public static function getIntraCodeName($product_type_code,$intra_code){
        if($product_type_code=='YPTH' && $intra_code=='ZXQD'){
            //优配特惠
            //$data = '优配特惠';
            $data = ['ddxz' => 'YPTH','name' => '优配特惠'];
        }else if($product_type_code=='YPTH' && $intra_code=='MTPS'){
            //优配特惠
            //$data = '优配特惠';
            $data = ['ddxz' => 'YPTH','name' => '优配特惠'];
        }else if($product_type_code=='YPZX' && $intra_code=='ZXQD'){
            //优配尊享
            $data = ['ddxz' => 'YPZX','name' => '优配尊享'];
        }else if($product_type_code=='YPBZ' && $intra_code=='ZXQD'){
            //优配标准
            $data = ['ddxz' => 'YPBZ','name' => '优配标准'];
        }else if($product_type_code=='YPBZ' && $intra_code=='MTPS'){
            //优配标准
            $data = ['ddxz' => 'YPBZ','name' => '优配标准'];
        }else if($product_type_code=='YPBZ' && $intra_code=='DD'){
            //优配标准
            $data = ['ddxz' => 'YPBZ','name' => '优配标准'];
        }else if($product_type_code=='B' && $intra_code=='SS'){
            //闪送
            $data = ['ddxz' => 'SS','name' => '闪送'];
        }else if($product_type_code=='B' && $intra_code=='SFTC'){
            //顺丰同城
            $data = ['ddxz' => 'SFTC','name' => '顺丰同城'];
        }else if($product_type_code=='B' && $intra_code=='UU'){
            //UU跑腿
            $data = ['ddxz' => 'UU','name' => 'UU跑腿'];
        }else if($product_type_code=='B' && $intra_code=='DD'){
            //达达
            $data = ['ddxz' => 'DD','name' => '达达'];
        }else if($product_type_code=='B' && $intra_code=='FN'){
            //蜂鸟配送
            $data = ['ddxz' => 'FN','name' => '蜂鸟配送'];
        }else if($product_type_code=='B' && $intra_code=='MTPS'){
            //美团配送
            $data = ['ddxz' => 'MTPS','name' => '美团配送'];
        }else if($product_type_code=='YPTH'){
            //优配特惠
            //$data = '优配特惠';
            $data = ['ddxz' => 'YPTH','name' => '优配特惠'];
        }else if($product_type_code=='YPZX' ){
            //优配尊享
            $data = ['ddxz' => 'YPZX','name' => '优配尊享'];
        }else if($product_type_code=='YPBZ' ){
            //优配标准
            $data = ['ddxz' => 'YPBZ','name' => '优配标准'];
        }else{
            //优配标准
            $data = ['ddxz' => '','name' => '未知'];
        }

        return $data;
    }

    //获取商户使用平台设置应扣去的费用 $type 是否显示原价1是
    //$show_fuwu 是否返回商户配送费加价，加价单独作为服务费扣除使用
    public static function businessSetJiajia($aid,$bid,$freight_fee,$type=0,$show_fuwu=0)
    {
        $kdn_freight_fee = 0;
        if($type==1){
            $kdn_freight_fee = $freight_fee;
        }
        $kdn_freight_fee_fuwu = 0;
        if($bid > 0){
            $kdnset_status = Db::name('business')->where('aid', $aid)->where('id',$bid)->value('kdnset_status');
            if($kdnset_status == 0){
                $kdnset = Db::name('kdniao_express_set')->where('aid',$aid)->where('bid',0)->find();
                //使用平台的配置
                //商户
                $kdn_freight_fee = $freight_fee;
                if($kdnset['delivery_markup_money_b'] > 0){
                    if($kdnset['delivery_markup_b'] == 0){
                        //比例
                        $bl = $kdnset['delivery_markup_money_b'] / 100;
                        $blm = bcmul($freight_fee, $bl,2);
                        $kdn_freight_fee = bcadd($freight_fee,$blm,2);
                        $kdn_freight_fee_fuwu = $blm;
                    }else{
                        //固定金额
                        $kdn_freight_fee = bcadd($freight_fee,$kdnset['delivery_markup_money_b'],2);
                        $kdn_freight_fee_fuwu = $kdnset['delivery_markup_money_b'];
                    }
                }
            }
        }
        if($show_fuwu==1){
            return ['kdn_freight_fee'=>$kdn_freight_fee,'kdn_freight_fee_fuwu'=>$kdn_freight_fee_fuwu];
        }else{
            return $kdn_freight_fee;
        }
    }

    public static function getGoodsPl(){
        $data = [];
        $data[] = ['value' => 3000, 'name' => '电子数码(最高保价:￥3000)','ysname' => '电子数码'];
        $data[] = ['value' => 3000, 'name' => '文件(最高保价:￥3000)','ysname' => '文件'];
        $data[] = ['value' => 3000, 'name' => '证件(最高保价:￥3000)','ysname' => '证件'];
        $data[] = ['value' => 2000, 'name' => '百货(最高保价:2000)','ysname' => '百货'];
        $data[] = ['value' => 3000, 'name' => '快餐食品(最高保价:￥3000)','ysname' => '快餐食品'];
        $data[] = ['value' => 1500, 'name' => '水果(最高保价:1500)','ysname' => '水果'];
        $data[] = ['value' => 1500, 'name' => '海鲜水产(最高保价:1500)','ysname' => '海鲜水产'];
        $data[] = ['value' => 1500, 'name' => '服装(最高保价:1500)','ysname' => '服装'];
        $data[] = ['value' => 3000, 'name' => '汽车配件(最高保价:￥3000)','ysname' => '汽车配件'];
        $data[] = ['value' => 1500, 'name' => '医疗健康(最高保价:￥1500)','ysname' => '医疗健康'];
        $data[] = ['value' => 500, 'name' => '鲜花绿植(最高保价:￥500)','ysname' => '鲜花绿植'];
        return $data;
    }
}
