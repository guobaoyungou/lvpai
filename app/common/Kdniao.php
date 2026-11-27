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

//快递鸟 电子面单
//https://www.yuque.com/kdnjishuzhichi/dfcrg1
namespace app\common;

use think\facade\Db;
use think\facade\Log;

class Kdniao
{
    protected $account_id; //账号ID
    protected $account_secret;
    protected $set;
    protected $aid;
    protected $bid;
    public function __construct($aid=1,$bid=0){
        $set = Db::name("ewaybill_set")->where('aid',$aid)->where('bid',$bid)->find();
        $this->account_id = $set['account_id'];
        $this->account_secret = $set['account_secret'];
        $this->set = $set;
        $this->aid = $aid;
        $this->bid = $bid;
    }

    //创建面单
    //https://www.yuque.com/kdnjishuzhichi/dfcrg1/xxvu6s
    public function addorder($order,$expressInfo){
        $aid = $this->aid;
        $bid = $this->bid;
        $data = [
            'ShipperCode'           => $order['shipper_code'],
            'CustomerName'          => $order['customer_name'] ?: '',
            'CustomerPwd'           => $order['customer_pwd'] ?: '',
            'SendSite'              => $order['send_site'] ?: '',
            'SendStaff'             => $order['send_staff'] ?: '',
            'MonthCode'             => $order['month_code'] ?: '',
            'OrderCode'             => $order['order_code'] ?: '',
            'PayType'               => $order['pay_type'],
            'ExpType'               => $order['exp_type'],
            'Receiver'              => [
                'Name'         => $order['receiver_name'],
                'Tel'          => $order['receiver_tel'],
                'Mobile'       => $order['receiver_mobile'],
                'ProvinceName' => $order['receiver_province'],
                'CityName'     => $order['receiver_city'],
                'ExpAreaName'  => $order['receiver_area'],
                'Address'      => $order['receiver_address'],
                'PostCode'     => $order['receiver_post_code'] ?: '',
                'Company'      => $order['receiver_company'] ?: '',
            ],
            'Sender'                => [
                'Company'      => $order['sender_company'] ?: '',
                'Name'         => $order['sender_name'],
                'Tel'          => $order['sender_tel'],
                'Mobile'       => $order['sender_mobile'],
                'ProvinceName' => $order['sender_province'],
                'CityName'     => $order['sender_city'],
                'ExpAreaName'  => $order['sender_area'],
                'Address'      => $order['sender_address'],
                'PostCode'     => $order['sender_post_code'] ?: '',
            ],
            'Quantity'              => $order['quantity'],
            'Weight'                => $order['weight'],
            'Volume'                => $order['volume'],
            'Remark'                => $order['remark'],
            'IsNotice'              => $order['is_notice'] == 1 ? 0 : 1, //通知上门取件 接口 0：通知 1：不通知
            'StartDate'             => $order['expect_start_time'] ? date('Y-m-d H:i:s', $order['expect_start_time']) : '',
            'EndDate'               => $order['expect_end_time'] ? date('Y-m-d H:i:s', $order['expect_end_time']) : '',
            'IsReturnPrintTemplate' => 1, //是否返回电子面单模板 0：不需要 1：需要
            'IsSubscribe'           => 0, //是否订阅轨迹推送 0：不订阅 1：订阅
        ];

        //获取商品类型
        $orderInfo = Db::name($order['ordertype'].'_order')->where('id',$order['orderid'])->find();
        $ordertype = $order['ordertype'];
        if($ordertype == 'shop'){
            $commodity = [];
            $goods = Db::name('shop_order_goods')->where('aid',$aid)->where('bid',$bid)->where('orderid',$orderInfo['id'])->select()->toArray();
            foreach ($goods as $key => $val){
                $cid = Db::name('shop_product')->where('aid',$aid)->where('bid',$bid)->where('id',$val['proid'])->value('cid');
                if(empty($cid)){
                    $commodity[] = ['GoodsName' => '商品']; //没有分类，默认商品
                }else{
                    $cids = explode(',',$cid);
                    //获取最后一个分类名称
                    $categoryName = Db::name('shop_category')->where('aid',$aid)->where('id',$cids[count($cids)-1])->value('name');
                    $commodity[] = ['GoodsName' => $categoryName];
                }
            }
            $data['Commodity'] = $commodity;
        }else{
            $product = Db::name($ordertype.'_product')->where('aid',$aid)->where('bid',$bid)->where('id',$order['proid'])->find();
            if(isset($product['cid']) && $product['cid']){
                $cids = explode(',',$product['cid']);
                //获取最后一个分类名称
                $categoryName = Db::name($ordertype.'_category')->where('aid',$aid)->where('id',$cids[count($cids)-1])->value('name');
                $commodity[] = ['GoodsName' => $categoryName];
            }else{
                $commodity[] = ['GoodsName' => '商品']; //没有分类，默认商品
            }
            $data['Commodity'] = $commodity;
        }
        if(empty($data['Commodity'])){
            $data['Commodity'] = [['GoodsName' => '商品']];
        }
        //保价
        $AddService = [];
        if($order['insure']){
            $AddService[] = ['Name' => 'INSURE','Value' => $order['insure_value']];
        }
        $express = self::expressData($order['shipper_code']);
        //京东 客户参数
        if(isset($express['customerMap']) && $express['customerMap'] && $expressInfo){
            $customerMap = [];
            if(in_array('Param1',$express['customerMap'])){
                $customerMap['Param1'] = $expressInfo['param1'] ?: $expressInfo['customer_name'];
            }
            if(in_array('Param2',$express['customerMap'])){
                $customerMap['Param2'] = $expressInfo['param2'];
            }
            if(in_array('Param3',$express['customerMap'])){
                $customerMap['Param3'] = $expressInfo['param3'];
            }
            if(in_array('Param4',$express['customerMap'])){
                $customerMap['Param4'] = $expressInfo['param4'];
            }
            if(in_array('Param5',$express['customerMap'])){
                $customerMap['Param5'] = $expressInfo['param5'];
            }
            $data['CustomerMap'] = $customerMap;
            $data['LogisticsRouteCode'] = 'OPEN'; //OPEN-京东开发平台  默认

            //温层
            if($order['warm_layer']){
                $AddService[] = ['Name' => 'mainProductAttrs','Value' => ['warmLayer' => $order['warm_layer']]];
            }
        }
        if($AddService){
            $data['AddService'] = $AddService;
        }
        //模板
        if(isset($express['templateSize'])){
            $templateSize = $express['templateSize'];
            if(isset($templateSize[$order['ExpType']])){
                $data['TemplateSize'] = $templateSize[$order['ExpType']];
            }
        }else{
            //京东的默认P1302脱敏模板
            if($order['shipper_code'] == 'JD' || $order['shipper_code'] == 'JDKY'){
                $data['TemplateSize'] = 'P1302';
            }else{
                $data['TemplateSize'] = 130; //指定模板 大部分都快递公司都存在130模板
            }
        }
        
        $url = "https://api.kdniao.com/api/EOrderService";
        return $this->request($url,$data,'1007');
    }

    //取消面单
    //https://www.yuque.com/kdnjishuzhichi/dfcrg1/lq1g91
    public function cancelorder($order){
        $data = [
            'ShipperCode'  => $order['shipper_code'],
            'OrderCode'    => $order['order_code'],
            'ExpNo'        => $order['express_no'],
            'CustomerName' => $order['customer_name'],
            'CustomerPwd'  => $order['customer_pwd'] ?: '',
            'MonthCode'    => $order['month_code'] ?: '',
        ];
        $url = "https://api.kdniao.com/api/EOrderService";
        return $this->request($url,$data,'1147');
    }

    //预约取件
    //https://www.yuque.com/kdnjishuzhichi/dfcrg1/syz70m
    public function yuyueOrder($order){
        $aid = $this->aid;
        $bid = $this->bid;
        $data = [
            'OrderCode'   => $order['order_code'],
            'ShipperCode' => $order['shipper_code'],
            'PayType'     => $order['pay_type'],
            'ExpType'     => $order['exp_type'],
            'Receiver'    => [
                'Name'         => $order['receiver_name'],
                'Tel'          => $order['receiver_tel'],
                'Mobile'       => $order['receiver_mobile'],
                'ProvinceName' => $order['receiver_province'],
                'CityName'     => $order['receiver_city'],
                'ExpAreaName'  => $order['receiver_area'],
                'Address'      => $order['receiver_address'],
            ],
            'Sender'      => [
                'Name'         => $order['sender_name'],
                'Tel'          => $order['sender_tel'],
                'Mobile'       => $order['sender_mobile'],
                'ProvinceName' => $order['sender_province'],
                'CityName'     => $order['sender_city'],
                'ExpAreaName'  => $order['sender_area'],
                'Address'      => $order['sender_address'],
            ],
            'StartDate'   => date('Y-m-d H:i:s', strtotime('+5 minutes')), //当前时间 + 5分钟
            'EndDate'     => date('Y-m-d 23:59:59'), //今天 23:59:59
            'Quantity'    => $order['quantity'],
        ];

        //获取商品类型
        $orderInfo = Db::name($order['ordertype'].'_order')->where('id',$order['orderid'])->find();
        $ordertype = $order['ordertype'];
        if($ordertype == 'shop'){
            $commodity = [];
            $goods = Db::name('shop_order_goods')->where('aid',$aid)->where('bid',$bid)->where('orderid',$orderInfo['id'])->select()->toArray();
            foreach ($goods as $key => $val){
                $cid = Db::name('shop_product')->where('aid',$aid)->where('bid',$bid)->where('id',$val['proid'])->value('cid');
                if(empty($cid)){
                    $commodity[] = ['GoodsName' => '商品']; //没有分类，默认商品
                }else{
                    $cids = explode(',',$cid);
                    //获取最后一个分类名称
                    $categoryName = Db::name('shop_category')->where('aid',$aid)->where('id',$cids[count($cids)-1])->value('name');
                    $commodity[] = ['GoodsName' => $categoryName];
                }
            }
            $data['Commodity'] = $commodity;
        }else{
            $product = Db::name($ordertype.'_product')->where('aid',$aid)->where('bid',$bid)->where('id',$order['proid'])->find();
            if(isset($product['cid']) && $product['cid']){
                $cids = explode(',',$product['cid']);
                //获取最后一个分类名称
                $categoryName = Db::name($ordertype.'_category')->where('aid',$aid)->where('id',$cids[count($cids)-1])->value('name');
                $commodity[] = ['GoodsName' => $categoryName];
            }else{
                $commodity[] = ['GoodsName' => '商品']; //没有分类，默认商品
            }
            $data['Commodity'] = $commodity;
        }
        if(empty($data['Commodity'])){
            $data['Commodity'] = [['GoodsName' => '商品']];
        }
        $url = "https://api.kdniao.com/api/OOrderService";
        return $this->request($url,$data,'1001');
    }

    //取消预约取件
    //https://www.yuque.com/kdnjishuzhichi/dfcrg1/fu64qt
    public function cancelYuyueOrder($order){
        $data = [
            'ShipperCode' => $order['shipper_code'],
            'OrderCode'   => $order['order_code'],
        ];
        $url = "https://api.kdniao.com/api/OOrderService";
        return $this->request($url,$data,'1004');
    }

    //生成签名
    public function sign($params){
        $requestData = jsonEncode($params);
        $signStr = $requestData . $this->account_secret;
        $hash = md5($signStr);
        return base64_encode($hash);
    }

    //快递公司数据
    //isYuyue:是否支持预约取件
    //isBind:需要通知快递鸟技术后台绑定
    //cancel:是否支持取消电子面单
    //注意：此处添加name最好和common.php方法express_data()里的名字保持一致，以便查看物流接口的请求
    public static function expressData($code=''){
        //以下快递，ExpType=1 （唯一值）
        //韵达速递、优速快递、速尔快递、百世快运、腾林物流、顺心捷达、宅急送、信丰物流、远成快运、品骏快递、众邮快递、龙邦快运、承诺达、佳吉快运、苏宁物流、东方汇、京广速递、递易家、百腾物流、温通物流、京运达、宏递快运、汇霖速运、汇森速运、上海宏递、加运美、速腾物流、中原快运、西安渡石、科紫物流、泰联物流、沈阳特急送、四川药淘齐、信丰物流、易代收、邮康达、 邮速达、中通快运、三志物流、阔展物流
        $data = [
            'ZTO'    => [
                'name'         => '中通快递',
                'code'         => 'ZTO',
                'field'        => ['CustomerName', 'CustomerPwd','SendSite'],
                'expType'      => [
                    23 => '标准快递',
//                    21 => '中通好快',
//                    22 => '中通标快',
//                    1  => '标准快递', //-中通旧平台，新用户勿接
                ],
//                'templateSize' => [
//                    21 => 1301,
//                    22 => 1301,
//                ],
                'isYuyue' => 1,
                'isBind'  => 1,
            ],
            'STO'    => [
                'name'    => '申通快递',
                'code'    => 'STO',
                'field'   => ['CustomerName', 'CustomerPwd', 'SendSite'],
                'expType' => [
                    1 => '标准快递',
                    4 => '生鲜',
                ],
                'isYuyue' => 1,
            ],
            'YTO'    => [
                'name'    => '圆通速递',
                'code'    => 'YTO',
                'field'   => ['CustomerName', 'MonthCode'],
                'expType' => [
                    1 => '标准快递',
                    2 => '圆准达',
                ],
                'isYuyue' => 1,
            ],
            'YD'     => [
                'name'  => '韵达速递',
                'code'  => 'YD',
                'field' => ['CustomerName', 'CustomerPwd'],
                'isYuyue' => 1,
                'cancel' => 1,
            ],
            'YDKY'   => [
                'name'    => '韵达快运',
                'code'    => 'YDKY',
                'field'   => ['CustomerName', 'CustomerPwd'],
                'expType' => [
                    1 => '标准快运',
                    2 => '韵达智橙网',
                ]
            ],
            'YZPY'   => [
                'name'    => '邮政快递包裹',
                'code'    => 'YZPY',
                'field'   => ['CustomerName'],
                'expType' => [
                    1 => '标准快递',
                ],
            ],
            'EMS'    => [
                'name'         => 'EMS',
                'code'         => 'EMS',
                'field'        => ['CustomerName'],
                'expType'      => [
                    1  => '特快专递',
                    8  => '代收到付',
                    9  => '快递包裹',
                    10 => '电商标快', //（仅支持130规格模板）
                    11 => '国内标快', //（仅支持130规格模板）
                ],
                'templateSize' => [
                    10 => 130,
                    11 => 130,
                ],
            ],
            'SF'     => [
                'name'    => '顺丰速运',
                'code'    => 'SF',
                'field'   => ['MonthCode'],
                'expType' => [
                    1   => '顺丰特快',
                    2   => '顺丰标快',
                    6   => '顺丰即日',
                    10  => '国际小包',
                    12  => '国际特惠配送',
                    23  => '顺丰国际特惠(文件)',
                    24  => '顺丰国际特惠(包裹)',
                    29  => '国际电商专递-标准',
                    31  => '便利封/袋(特快)	',
                    32  => '二号便利箱(特快)',
                    33  => '岛内件(80CM)',
                    35  => '物资配送',
                    39  => '岛内件(110CM)',
                    50  => '千点取60',
                    53  => '电商盒子F1',
                    54  => '电商盒子F2',
                    59  => 'E顺递',
                    60  => '顺丰特快（文件）',
                    61  => 'C1类包裹',
                    111 => '顺丰干配',
                    153 => '整车直达',
//                    154 => '重货包裹（顺丰已下架）',
                    155 => '标准零担',
                    199 => '极速包裹',
                    201 => '冷运标快',
                    202 => '顺丰微小件',
                    209 => '高铁专送',
                    215 => '大票零担',
                    221 => '香港冷运到家(≤60厘米)',
                    229 => '精温专递',
                    231 => '陆运包裹',
                    233 => '精温专递（样本陆）',
                    235 => '极效前置-预售',
                    238 => '纯重特配',
                    242 => '丰网速运',
                    247 => '电商标快',
                    250 => '极置店配（z）',
                    251 => '极置店配（专线）',
                    252 => '前置小时达',
                    253 => '前置当天达',
                    255 => '顺丰卡航',
                    256 => '顺丰卡航（D类）',
                    257 => '退换上门',
                    258 => '退换自寄',
                    260 => '入仓电标',
                    261 => 'O2O店配',
                    263 => '同城半日达',
                    283 => '填舱标快',
                    285 => '填舱电标',
                    323 => '电商微小件',
                    381 => '大闸蟹专递',
                    374 => '生鲜专递',
                ],
                'isYuyue' => 1,
            ],
            'ZTOKY'  => [
                'name'  => '中通快运',
                'code'  => 'ZTOKY',
                'field' => ['CustomerName'],
                'isBind'=> 1,
            ],
//            'ZTOZY'  => [
//                'name'  => '中通智运',
//                'code'  => 'ZTOZY',
//                'field' => ['CustomerName'],
//                'isBind'=> 1,
//            ],
            'UC'     => [
                'name'  => '优速快递',
                'code'  => 'UC',
                'field' => ['CustomerName', 'CustomerPwd'],
                'isYuyue' => 1,
                'cancel' => 1,
            ],
            'DBL'    => [
                'name'    => '德邦速递',
                'code'    => 'DBL',
                'field'   => ['CustomerName'],
                'expType' => [
                    1  => '标准快递',
                    2  => '微小件特惠',
                    5  => '大件快递360',
                    6  => '精准泡货（原重包入户）',
                    10 => '特快次日（原航空大件次日达）',
                    11 => '航空大件隔日达',
                    12 => '特快专递',
                    13 => '新精准汽运',
                    14 => '新精准卡航',
                    15 => '新精准重货',
                    16 => '泡货特惠',
                    17 => '特快当日',
                    18 => 'DP联运(K)',
                    19 => 'DP联运(L)',
                    20 => '重货特惠',
                    21 => '精准大票电商',
                    22 => '精准大票',
                ]
            ],
//            'DBLKY'  => [
//                'name'    => '德邦快运',
//                'code'    => 'DBLKY',
//                'field'   => ['CustomerName'],
//                'expType' => [
//                    1  => '精准城运/卡航',
//                    21 => '整车配送',
//                    22 => '精准拼车',
//                    23 => '精准专车',
//                ]
//            ],
            'JTSD'   => [
                'name'    => '极兔速递',
                'code'    => 'JTSD',
                'field'   => ['CustomerName', 'CustomerPwd'],
                'expType' => [
                    1 => '标准快递',
                    2 => '兔优达',
                ]
            ],
            'CNSD'   => [
                'name'    => '菜鸟速递',
                'code'    => 'CNSD',
                'field'   => ['CustomerName'],
                'expType' => [
                    1 => '当日达',
                    2 => '次日达',
                    3 => '预约配送',
                    4 => '当日下午达',
                    5 => '当日夜间达',
                    6 => '次日上午达',
                ]
            ],
            'HTKYKY' => [
                'name'  => '百世快运',
                'code'  => 'HTKYKY',
                'field' => ['CustomerName', 'CustomerPwd'],
            ],
            'JD'   => [
                'name'    => '京东快递',
                'remark'  => '开放平台',
                'code'    => 'JD',
                'field'   => ['CustomerName'],
                'customerMap' => ['Param1','Param3','Param4','Param5'],
                'expType' => [
                    1 => '京东标快',
                    2 => '京东特快',
                    3 => '特瞬送城际',
                    4 => '生鲜标快（原生鲜特惠）',
                    5 => '生鲜特快',
                    6 => '函速达',
                    7 => '特惠包惠',
                    8 => '特惠小件/京东特惠',
                    9 => '特快零担',
                    10 => '特惠重货',
                    11 => '特快重货',
                    12 => '快运零担',
                    17 => '电商标快（原电商特惠）',
                    18 => '特惠专配'
                ],
                'cancel'  => 1,
                'warmLayer' => [4,5], //温层
            ],
//            'JDKY'   => [
//                'name'    => '京东快运',
//                'remark'  => '开放平台',
//                'code'    => 'JDKY',
//                'field'   => [],
//                'customerMap' => ['Param2','Param3','Param4','Param5'],
//                'expType' => [
//                    1 => '京东标快',
//                    2 => '京东特快',
//                    3 => '特瞬送城际',
//                    4 => '生鲜标快（原生鲜特惠）',
//                    5 => '生鲜特快',
//                    6 => '函速达',
//                    7 => '特惠包惠',
//                    8 => '特惠小件/京东特惠',
//                    9 => '特快零担',
//                    10 => '特惠重货',
//                    11 => '特快重货',
//                    12 => '快运零担',
//                    17 => '电商标快（原电商特惠）',
//                    18 => '特惠专配'
//                ],
//                'cancel'  => 1,
//                'warmLayer' => [4,5], //温层
//            ],
            'YMDD'   => [
                'name'    => '壹米滴答',
                'code'    => 'YMDD',
                'field'   => ['CustomerName', 'CustomerPwd'],
                'expType' => [
                    1 => '港到门',
                    2 => '港到港',
                    3 => '门到门',
                    4 => '门到港',
                ]
            ],
            'KYSY'   => [
                'name'    => '跨越速运',
                'code'    => 'KYSY',
                'field'   => ['CustomerName'],
                'expType' => [
                    1  => '当天达',
                    2  => '次日达',
                    3  => '隔日达',
                    5  => '同城即日',
                    6  => '同城次日',
                    7  => '陆运件',
                    8  => '省内次日',
                    9  => '省内即日',
                    10 => '空运',
                    11 => '专运',
                    12 => '次晨达',
                    13 => '航空件',
                    14 => '早班件',
                    15 => '中班件',
                    16 => '晚班件',
                ],
                'cancel'  => 1,
            ],
            'JGSD'   => [
                'name'  => '京广速递',
                'code'  => 'JGSD',
                'field' => ['CustomerName'],
            ],
            'XFEX'   => [
                'name'  => '信丰物流',
                'code'  => 'XFEX',
                'field' => ['CustomerName', 'CustomerPwd', 'SendSite'],
            ],
            'LHT'    => [
                'name'    => '联昊通速递',
                'code'    => 'LHT',
                'field'   => ['MonthCode'],
                'expType' => [
                    1 => '普通快件',
                    2 => '生鲜件',
                    3 => '电子商务件',
                ]
            ],
            'LB'     => [
                'name'  => '龙邦快运',
                'code'  => 'LB',
                'field' => ['CustomerName', 'CustomerPwd'],
            ],
        ];
        if($code) return $data[$code] ?? [];
        return $data;
    }

    //支付方式
    public static function paytype($code=''){
        $data = [ 1 => '现付', 2 => '到付', 3 => '月结'];
        if($code) return $data[$code] ?? '';
        return $data;
    }

    //温层
    public static function warmLayer($key=''){
        $data = [
            'usual' => '生鲜常温',
            'alive' => '生鲜鲜活',
            'control' => '生鲜控温',
            'cold' => '生鲜冷藏',
            'freezing' => '生鲜冷冻',
            'deepCool' => '生鲜深冷',
        ];
        if($key) return $data[$key] ?? '';
        return $data;
    }


    //接口请求
    public function request($url,$params,$requestType){
        $data = http_build_query([
            'EBusinessID' => $this->account_id,
            'RequestType' => $requestType,
            'RequestData' => jsonEncode($params),
            'DataSign'    => $this->sign($params),
            'DataType'    => '2',
        ]);

        $headers = ['Content-Type: application/x-www-form-urlencoded; charset=UTF-8'];
        $res = curl_post($url,$data,0,$headers);

        if ($res === null) {
            //writeLog(jsonEncode(['result'=>$res,'params'=>$params,'data'=>$data]),'Kdinao');
            return ['status'=>0,'msg'=>'请求失败','data' => $res];
        }

        $result = json_decode($res,true);
        Log::write([
            'result' => $result,
            'params' => $params,
            'data'   => $data,
        ]);
        if($result['ResultCode'] != 100){
            //writeLog(jsonEncode(['result'=>$result,'params'=>$params,'data'=>$data]),'Kdinao');
            return ['status'=>0,'msg'=>$result['Reason']?:'操作失败','data' => $result];
        }
        return ['status'=>1,'msg'=>'操作成功','data'=>$result];
    }
}