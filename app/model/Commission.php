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


namespace app\model;

use think\Model;
use think\facade\Db;

class Commission extends Model
{
    /**
     * 获取大、小市场业绩及团队业绩-废弃
     * 团队业绩包含会员自己
     */
    public static function getTeamYeji($aid,$mid,$starttime='',$endtime='')
    {
        return 0;
    }

    /**
     * 根据佣金记录表里的type获取相应的订单信息
     * $field 里增加需要的字段
     * @author: liud
     * @time: 2025/8/1 17:08
     */
    public static function getRecordTypeOrder($aid,$type,$orderid,$fields='ordernum')
    {

        switch ($type){
            case 'shop':
                $field = $fields;//要查询的数据
                $order = Db::name('shop_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'car_hailing':
                $field = $fields;//要查询的数据
                $order = Db::name('car_hailing_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'cashier':
                $field = $fields;//要查询的数据
                $order = Db::name('cashier_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'channels':
                $fieldParts = explode(',', $fields);
                $mappedParts = [];
                foreach ($fieldParts as $part) {
                    $part = trim($part);
                    if ($part === 'ordernum') {
                        $mappedParts[] = 'order_id as ordernum';
                    } else {
                        $mappedParts[] = $part;
                    }
                }
                $field = implode(',', $mappedParts);
                $order = Db::name('channels_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'form':
                $field = $fields;//要查询的数据
                $order = Db::name('form_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'collage':
                $field = $fields;//要查询的数据
                $order = Db::name('collage_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'coupon':
                $field = $fields;//要查询的数据
                $order = Db::name('coupon_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'cycle':
                $field = $fields;//要查询的数据
                $order = Db::name('cycle_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'fishpond':
                $field = $fields;//要查询的数据
                $order = Db::name('fishpond_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'hotel':
                $field = $fields;//要查询的数据
                $order = Db::name('hotel_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'kanjia':
                $field = $fields;//要查询的数据
                $order = Db::name('kanjia_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'kecheng':
                $field = $fields;//要查询的数据
                $order = Db::name('kecheng_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'levelup':
                $field = $fields;//要查询的数据
                $order = Db::name('member_levelup_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'livepay':
                $field = $fields;//要查询的数据
                $order = Db::name('livepay_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'lucky_collage':
                $field = $fields;//要查询的数据
                $order = Db::name('lucky_collage_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'maidan':
                $field = $fields;//要查询的数据
                $order = Db::name('maidan_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'restaurant_shop':
                $field = $fields;//要查询的数据
                $order = Db::name('restaurant_shop_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'restaurant_takeaway':
                $field = $fields;//要查询的数据
                $order = Db::name('restaurant_takeaway_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'scoreshop':
                $field = $fields;//要查询的数据
                $order = Db::name('scoreshop_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'seckill':
                $field = $fields;//要查询的数据
                $order = Db::name('seckill_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'tuangou':
                $field = $fields;//要查询的数据
                $order = Db::name('tuangou_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'water_happyti':
                $field = $fields;//要查询的数据
                $order = Db::name('water_happyti_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'yuyue':
                $field = $fields;//要查询的数据
                $order = Db::name('yuyue_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'business_reward':
                $field = $fields;//要查询的数据
                $order = Db::name('business_reward_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'lot_device':
                $field = $fields;//要查询的数据
                $order = Db::name('lot_device_order')->where('aid',$aid)->where('id',$orderid)->field($field)->find();
                break;
            case 'gift_pack':
                if(getcustom('yx_gift_pack',$aid)) {
                    $field = $fields;//要查询的数据
                    $order = Db::name('gift_pack_order')->where('aid', $aid)->where('id', $orderid)->field($field)->find();
                }
                break;
            case 'gold_bean_shop':
                if(getcustom('gold_bean_shop',$aid)) {
                    $field = $fields;//要查询的数据
                    $order = Db::name('gold_bean_shop_order')->where('aid', $aid)->where('id', $orderid)->field($field)->find();
                }
                break;
            case 'maidan_new':
                if(getcustom('maidan_new',$aid)) {
                    $field = $fields;//要查询的数据
                    $order = Db::name('maidan_new_order')->where('aid', $aid)->where('id', $orderid)->field($field)->find();
                }
                break;
            case 'yueke':
                if(getcustom('yueke',$aid)) {
                    $field = $fields;//要查询的数据
                    $order = Db::name('yueke_order')->where('aid', $aid)->where('id', $orderid)->field($field)->find();
                }
                break;
            case 'meituan_xinyoujie':
                if(getcustom('meituan_xinyoujie',$aid)) {
                    $field = $fields;//要查询的数据
                    $order = Db::name('meituan_order')->where('aid', $aid)->where('id', $orderid)->field($field)->find();
                }
                break;
            case 'hanglvfeike':
                if(getcustom('hanglvfeike',$aid)) {
                    $field = $fields;//要查询的数据
                    $order = Db::name('hanglvfeike_order')->where('aid', $aid)->where('id', $orderid)->field($field)->find();
                }
                break;
            case 'huodong_baoming':
                if(getcustom('huodong_baoming',$aid)) {
                    $field = $fields;//要查询的数据
                    $order = Db::name('huodong_baoming_order')->where('aid', $aid)->where('id', $orderid)->field($field)->find();
                }
                break;
            case 'zhiyoubao':
                if(getcustom('extend_zhiyoubao_theater',$aid)) {
                    $field = $fields;//要查询的数据
                    $order = Db::name('zhiyoubao_order')->where('aid', $aid)->where('id', $orderid)->field($field)->find();
                }
                break;
           default :
               $order = [];
        }

        return $order;
    }

    //获取订单商品信息
    public static function getRecordTypeGoods($aid, $type, $orderid,$ogid=0)
    {
        if (empty($orderid) || empty($type)) return null;

        if (\app\common\Order::hasOrderGoodsTable($type)) {
            if($type=='cashier'){
                $goods = Db::name($type . '_order_goods')
                    ->where('aid', $aid)->where('id', $ogid)
                    ->field('proname as name, propic as pic,proid')->find();
            }else if($type=='hanglvfeike'){
                $goods = Db::name($type . '_order_goods')
                    ->where('aid', $aid)->where('id', $ogid)
                    ->field('name, proid')->find();
                $goods['pic'] = '';
            }else if($type!='zhiyoubao'){
                $goods = Db::name($type . '_order_goods')
                    ->where('aid', $aid)->where('id', $ogid)
                    ->field('name, pic,proid')->find();
            }
            return $goods ?: null;
        }


        switch ($type) {
            case 'kecheng':
                $goods = Db::name('kecheng_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('title as name, pic,kcid proid')->find();
                break;
            case 'maidan':
                $goods = Db::name('maidan_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('title as name')->find();
                if ($goods) $goods['pic'] = '';
                break;
            case 'yuyue':
                $goods = Db::name('yuyue_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('proname as name, propic as pic,proid')->find();
                break;
            case 'collage':
                $goods = Db::name('collage_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('proname as name, propic pic,proid')->find();
                break;
            case 'lucky_collage':
                $goods = Db::name('lucky_collage_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('proname as name, propic as pic,proid')->find();
                break;
            case 'form':
                $goods = Db::name('form_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('title as name, formid as proid')->find();
                if ($goods) $goods['pic'] = '';
                break;
            case 'kanjia':
                $goods = Db::name('kanjia_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('proname as name, propic as pic,proid')->find();
                break;
            case 'tuangou':
                $goods = Db::name('tuangou_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('proname as name, propic as pic,proid')->find();
                break;
            case 'seckill':
                $goods = Db::name('seckill_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('proname as name, propic as pic,proid')->find();
                break;
            case 'coupon':
                $goods = Db::name('coupon_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('title as name,cpid as proid')->find();
                if ($goods) $goods['pic'] = '';
                break;
            case 'levelup':
                $goods = Db::name('member_levelup_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('title as name,levelid as proid')->find();
                if ($goods) $goods['pic'] = '';
                break;
            case 'car_hailing':
                $goods = Db::name('car_hailing_order')
                    ->where('aid', $aid)->where('id', $orderid)
                    ->field('title as name,proid')->find();
                if ($goods) $goods['pic'] = '';
                break;
            case 'fishpond':
                if(getcustom('extend_fish_pond',$aid)) {
                    $goods = Db::name('fishpond_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('proname as name,propic as pic,proid')->find();
                }
                break;
            case 'gift_pack':
                if(getcustom('yx_gift_pack',$aid)) {
                    $goods = Db::name('gift_pack_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('title as name,propic as pic,giftid as proid')->find();
                }
                break;
            case 'hotel':
                if(getcustom('hotel',$aid)) {
                    $goods = Db::name('hotel_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('title as name,pic,roomid as proid')->find();
                }
                break;
            case 'livepay':
                if(getcustom('extend_chongzhi',$aid)) {
                    $goods = Db::name('livepay_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('type_name as name')->find();
                }
                break;
            case 'maidan_new':
                if(getcustom('maidan_new',$aid)) {
                    $goods = Db::name('maidan_new_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('title as name')->find();
                    if ($goods) $goods['pic'] = '';
                }
                break;
            case 'yueke':
                if(getcustom('yueke',$aid)) {
                    $goods = Db::name('yueke_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('proname as name,propic as pic,proid')->find();
                }
                break;
            case 'meituan_xinyoujie':
                if(getcustom('meituan_xinyoujie',$aid)) {
                    $goods = Db::name('meituan_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('title as name,proid')->find();
                    if ($goods) $goods['pic'] = '';
                }
                break;
            case 'lot_device':
                if(getcustom('lot_device',$aid)) {
                    $goods = Db::name('lot_device_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('title as name,device_id as proid')->find();
                }
                break;
            case 'zhiyoubao':
                if(getcustom('zhiyoubao',$aid)) {
                    $goods = Db::name('zhiyoubao_order')
                        ->where('aid', $aid)->where('id', $orderid)
                        ->field('title as name,pic,performid as proid')->find();
                }
                break;
            default:
                $goods = null;
                break;
        }

        return $goods ?: null;
    }

    //获取分销订单类型
    public static function getCommissionOrderType($aid,$type='')
    {
        $order_types = [
            'shop' => '商城订单',
            'maidan' => '买单付款',
            'collage' => '多人拼团',
            'lucky_collage' => t('幸运拼团').'订单',
            'seckill' => '整点秒杀',
            'tuangou' => '团购活动',
            'scoreshop' => t('积分').'兑换',
            'kecheng' => '知识付费',
            'restaurant_shop' => '点餐',
            'restaurant_takeaway' => '外卖',
            'form' => '自定义表单',

            'levelup' => '会员升级费用',
        ];
        if(getcustom('yuyue_commission',$aid)){
            $order_types['yuyue'] = '预约服务订单';
        }
        if(getcustom('commission_times_coupon',$aid)){
            $order_types['coupon'] = t('优惠券').'订单';
        }
        if(getcustom('cashdesk_commission',$aid)){
            $order_types['cashier'] = '收银台订单';
        }
        if(getcustom('kanjia_commission',$aid)){
            $order_types['kanjia'] = t('砍价').'订单';
        }
        if(getcustom('car_hailing',$aid)){
            $order_types['car_hailing'] = '约车';
        }
        //todo 未测试
        if(getcustom('wx_channels',$aid)){
            $order_types['channels'] = '微信小店';
        }
        if(getcustom('extend_fish_pond',$aid)){
            $order_types['fishpond'] = '场地订单';
        }
        if(getcustom('yx_gift_pack',$aid)){
            $order_types['gift_pack'] = '礼包订单';
        }
        if(getcustom('gold_bean_shop',$aid)){
            $order_types['gold_bean_shop'] = '金豆商城订单';
        }
        if(getcustom('hotel',$aid)){
            $order_types['hotel'] = '酒店订单';
        }
        if(getcustom('extend_chongzhi',$aid)){
            $order_types['livepay'] = '生活缴费';
        }
        //todo 未测试
        if(getcustom('lot_device',$aid)){
            $order_types['lot_device'] = '物联网设备';
        }
        if(getcustom('maidan_new',$aid)){
            $order_types['maidan_new'] = '新买单订单';
        }
        if(getcustom('water_happy_ti',$aid)){
            $order_types['water_happyti'] = '打水订单';
        }
        if(getcustom('yueke',$aid)){
            $order_types['yueke'] = '约课订单';
        }
        if(getcustom('extend_hanglvfeike',$aid)){
            $order_types['hanglvfeike'] = '机票订单';
        }
        if(getcustom('extend_zhiyoubao_theater',$aid)){
            $order_types['zhiyoubao'] = '演艺票务';
        }
        if($type){
            return $order_types[$type] ?? $type;
        }else{
            return $order_types;
        }
    }

}