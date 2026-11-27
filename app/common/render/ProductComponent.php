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


namespace app\common\render;

use think\facade\Db;

class ProductComponent extends AbstractComponent
{
    // 分页大小
    const PAGE_SIZE = 20;

    public function paginate($params)
    {
        return $this->formatAutomaticData($params);
    }

    protected function formatParams($params)
    {
        if (getcustom('yx_invite_cashback')) {
            if (!$params['icback']) {
                $params['icback'] = 0;
            }
        }

        if (getcustom('shop_showgivescore')) {
            $params['showgivescore'] = $params['showgivescore'] ?? '0';
        }

        if (!getcustom('design_product_pic_radius')) {
            $params['radius'] = null;
        }

        // 如果是水平滑动，且显示数量超过分页大小，且没有开启分页，则默认开启分页
        if ($params['style'] == 'line' && intval($params['proshownum']) > self::PAGE_SIZE) {
            $params['pagination'] = '1';
        }

        return $params;
    }

    protected function formatData($data, $params)
    {

        if ($params['productfrom'] == 0) { // 手动选择
            return $this->formatManualData($data, $params);
        } elseif ($params['productfrom'] == 2) { // 商品柜跟随设备
            return $this->formatPickupDeviceData($data, $params);
        } elseif ($params['productfrom'] == 3) { // 主商城授权产品
            return $this->formatPlatformData($data, $params);
        } else { // 默认分类跟随
            return $this->formatAutomaticData($params);
        }

        return $data;
    }

    /**
     * 格式化手动选择的商品数据
     */
    private function formatManualData($data, $params)
    {
        // 准备数据选项
        [
            'pdwhere' => $pdwhere,
            'price_tag' => $price_tag,
            'price_color' => $price_color,
            'cost_tag' => $cost_tag,
            'cost_color' => $cost_color,
            'show_sellprice' => $show_sellprice,
            'show_cost' => $show_cost,
            'hidecart' => $hidecart,
            'bArr' => $bArr,
            'nextlevelid' => $nextlevelid,
            'nextlevelname' => $nextlevelname,
            'shoppresell' => $shoppresell,
        ] = $this->prepareDataOptions($params);
        // 获取需要的参数
        $aid = $this['aid'];
        $member = $this['member'];
        $sysset = $this['sysset'];
        $mid = $this['mid'];
        $userlevel = $this['userlevel'];
        $longitude = $this['longitude'];
        $latitude = $this['latitude'];

        $newdata = [];
        foreach ($data as $pro) {
            $field = 'id proid,aid,bid,name,pic,market_price,sell_price,lvprice,lvprice_data,sales,price_type,stock,cid,cid2,product_type,guigedata,product_type,weight,fwid,sellpoint,cost_price,showtj,gettj';
            if (getcustom('product_gettj_price_show')) {//无购买权限价格显示 定制
                $field .= ',gettjtip,gettjurl';
            }
            if (getcustom('shop_other_infor')) {
                $field .= ',bid,xunjia_text';
            }
            if (getcustom('design_product_commission') || getcustom('home_product_show_binfo')) {
                $field .= ',commissionset,commissiondata1,commissiondata2,commissiondata3';
            }
            if (getcustom('product_field_buy')) {
                $field .= ',procode,guige,brand,unit,valid_time,remark';
            }
            if (getcustom('product_unit')) {
                $field .= ',product_unit';
            }
            if (getcustom('product_handwork')) {
                $field .= ',hand_fee';
            }
            if (getcustom('product_service_fee')) {
                $field .= ',service_fee,service_fee_switch,service_fee_data';
            }
            if (getcustom('product_scoredk_price_show')) {
                $field .= ',scoredkmaxset,scoredkmaxval';
            }
            if (getcustom('product_promotion_tag')) {
                $field .= ',commissionset,commissiondata1,commissiondata2,commissiondata3,commissiondata4';
            }
            if (getcustom('freeze_money')) {
                $field .= ',freezemoney_price,freezemoney_price_data';
            }
            if (getcustom('product_presell')) {
                $field .= ',presell,presell_swell,presell_swell_num,presell_earnest_money,presell_start_time,presell_end_time,presell_payday,presell_payday2';
            }
            if (getcustom('extend_exchange_card') || getcustom('extend_exchange_card_new')) {
                //预售类型的不展示，用与兑换卡使用
                $pdwhere[] = ['product_type', '<>', 11];
            }
            if(getcustom('extend_exchange_card_product_pickuptime')){
                //兑换预约的不展示，用与兑换卡使用
                $pdwhere[] = ['product_type' ,'<>',12];
            }
            if (getcustom('gufeng_waimao_custom')) {
                $field .= ',product_reach_days';
            }
            if(getcustom('extend_supply_center')) {
                $field .= ',source,issource,sproid,supplycenter,raisetype,raisepriceids,raiseradio,raiseprice';
            }
            $newpro = Db::name('shop_product')->field($field)->where($pdwhere)->where('id', $pro['proid'])->find();
            if (empty($newpro)) {
                continue;
            }
            if(getcustom('gufeng_waimao_custom')) {
                $newpro['countdown'] = \app\model\ShopProduct::getReachDays($newpro['product_reach_days']);
            }
            // 显示条件
            $showtj = explode(',', $newpro['showtj']);
            if (!in_array('-1', $showtj) && !in_array($member['levelid'], $showtj)) {
                continue;
            }
            // 购买条件
            $gettj = explode(',', $newpro['gettj']);
            $gettjLevelid = $member ? $member['levelid'] : '';
            $gettjSubscribe = $member && $member['subscribe'] == 1;
            $isNoBuyPermission = !in_array('-1', $gettj) && ($gettjLevelid === '' || !in_array($gettjLevelid, $gettj)) && !($gettjSubscribe && in_array('0', $gettj));
            //无购买权限价格显示 定制：开启隐藏价格时保留商品（价格在下方统一打标隐藏），未开启时保持原有不展示逻辑
            if ($isNoBuyPermission && !needHideGettjPrice($aid)) {
                continue;
            }
            $gglist = [];
            if(getcustom('extend_supply_center')) {
                if($newpro['source'] && $newpro['source'] == 'supply_center' ){
                    $dealSupplyCenter = \app\custom\SupplyCenter::dealSupplyCenter(aid,$member,$newpro,'shop');
                    if($dealSupplyCenter || $dealSupplyCenter['status'] != 1){
                        continue;
                    }
                    $newpro = $dealSupplyCenter['product'];
                    $gglist  = $dealSupplyCenter['gglist'];
                }
            }
            $newpro['sell_price_origin'] = $newpro['sell_price'];
            $newpro['price_tag'] = $price_tag;
            $newpro['price_color'] = $price_color;
            $newpro['cost_tag'] = $cost_tag;
            $newpro['cost_color'] = $cost_color;
            $newpro['show_sellprice'] = $show_sellprice;
            $newpro['show_cost'] = $show_cost;
            $newpro['hide_cart'] = $hidecart;
            if ($params['showbname'] == '1' || $params['showbdistance'] == '1') {
                $newpro['binfo'] = $bArr[$newpro['bid']];
            }
            if (getcustom('shop_other_infor')) {
                if ($newpro) {
                    $newpro['is_soi'] = 1;
                    //联系系统名称
                    $newpro['lx_name'] = $sysset['name'] ? $sysset['name'] : '';
                    //联系商家id
                    $newpro['lx_bid']  = $newpro['bid'];
                    //联系商家名称
                    $newpro['lx_bname']  = '';
                    //联系电话
                    $newpro['lx_tel']  = '';

                    $newpro['merchant_name'] = '';
                    $newpro['main_business'] = '';
                    //查询商家
                    if ($newpro['bid'] > 0) {
                        $merchant_name =  Db::name('business')
                            ->where('id', $newpro['bid'])
                            ->where('aid', $aid)
                            ->field('name,main_business,tel')
                            ->find();
                        if ($merchant_name) {
                            $newpro['merchant_name'] = $merchant_name['name'];
                            $newpro['main_business'] = $merchant_name['main_business'];

                            //联系商家名称
                            $newpro['lx_bname']  = $merchant_name['name'] ? $merchant_name['name'] : '';
                            //联系电话
                            $newpro['lx_tel']    = $merchant_name['tel'] ? $merchant_name['tel'] : '';
                        }
                    } else {
                        $newpro['merchant_name'] = $sysset['name'];
                        $newpro['main_business'] = $sysset['main_business'];
                        //联系电话
                        $newpro['lx_tel']    = $sysset['tel'] ? $sysset['tel'] : '';
                    }
                }
            }
            if (getcustom('product_field_buy')) {
                if ($newpro) {
                    $newpro['barcode'] = $newpro['procode']; //编码
                    $newpro['ggname']  = $newpro['guige']; //规格名称
                    $newpro['ggstock'] = 0; //规格库存
                    //查询规格信息
                    $guige =  Db::name('shop_guige')->where('proid', $newpro['proid'])->where('aid', $aid)->order('id asc')->find();
                    if ($guige) {
                        //$newpro['barcode'] = $guige['barcode'];//编码
                        //$newpro['ggname']  = $guige['name'];//规格名称
                        $newpro['ggstock'] = $guige['stock']; //规格库存
                    }
                }
            }
            $newpro['nextmemberlevel_price'] = '';
            if ($newpro) {
                $newpro['id'] = $pro['id'];
                if ($newpro['lvprice'] == 1 && $member) {
                    $lvprice_data = json_decode($newpro['lvprice_data'], true);
                    if ($lvprice_data && isset($lvprice_data[$member['levelid']])) {
                        $newpro['sell_price'] = $lvprice_data[$member['levelid']];
                        $newpro['sell_price_origin'] = $lvprice_data[$member['id']];
                    }
                    if (getcustom('product_service_fee') && $newpro['service_fee_switch'] == 1) {
                        $service_fee_data = json_decode($newpro['service_fee_data'], true);
                        if ($service_fee_data && isset($service_fee_data[$member['levelid']])) {
                            $newpro['service_fee'] = $service_fee_data[$member['levelid']];
                        }
                    }
                    //查询下级会员价
                    if (getcustom('product_nextmemberlevel_price_show') && $member && $params['showprice'] == 3) {
                        if ($lvprice_data && isset($lvprice_data[$nextlevelid])) {
                            $newpro['nextmemberlevel_price'] = $lvprice_data[$nextlevelid];
                            $newpro['nextmemberlevel_name'] = $nextlevelname;
                        }
                    }
                    if (getcustom('freeze_money')) {
                        $freezemoney_data = json_decode($newpro['freezemoney_price_data'], true);
                        if ($freezemoney_data && isset($freezemoney_data[$member['levelid']])) {
                            $newpro['freezemoney_price'] = $freezemoney_data[$member['levelid']];
                        }
                    }
                }
                //积分抵扣金额
                if (getcustom('product_scoredk_price_show')) {
                    $scoredk_price = 0;
                    if ($newpro['scoredkmaxset'] == 0) {
                        if ($sysset['scoredkmaxpercent'] == 0) {
                            $scoredk_price = 0;
                        } else {
                            if ($sysset['scoredkmaxpercent'] > 0 && $sysset['scoredkmaxpercent'] <= 100) {
                                $scoredk_price = $sysset['scoredkmaxpercent'] * 0.01 * $newpro['sell_price'];
                            } else {
                                $scoredk_price = $newpro['sell_price'];
                            }
                        }
                    } elseif ($newpro['scoredkmaxset'] == 1) {
                        $scoredk_price = $newpro['scoredkmaxval'] * 0.01 * $newpro['sell_price'];
                    } elseif ($newpro['scoredkmaxset'] == 2) {
                        $scoredk_price = $newpro['scoredkmaxval'];
                    }
                    $newpro['scoredk_price'] = ($newpro['sell_price'] - $scoredk_price) < 0 ? 0 : $newpro['sell_price'] - $scoredk_price;
                    $newpro['scoredk_price'] = round($newpro['scoredk_price'], 2);
                }

                if (getcustom('product_price_rate') && $member) {
                    $newpro['sell_price'] = $newpro * $member['price_rate_agent'];
                }
                if (getcustom('member_product_price')) {
                    //一客一价,存在用户时，存在设置的专享商品时 ,不查询规格的 默认一条
                    $member_product = Db::name('member_product')->where('aid', $aid)->where('mid', $mid)->where('proid', $newpro['proid'])->order('sell_price asc')->find();
                    if ($member_product) {
                        $newpro['sell_price'] = $member_product['sell_price'];
                    }
                }
                if ($params['showbname'] == '1' || $params['showbdistance'] == '1') {
                    $newpro['binfo'] = $bArr[$newpro['bid']];
                }
                //是否计算距离
                if (getcustom('home_product_show_binfo')) {
                    if ($params['showbdistance'] == '1' && $newpro['binfo'] && $newpro['binfo']['latitude'] && $newpro['binfo']['longitude']) {
                        //计算用户当前距离当商家的距离
                        $bdistance = getdistance($longitude, $latitude, $newpro['binfo']['longitude'], $newpro['binfo']['latitude']);
                        if ($bdistance > 1000) {
                            $newpro['binfo']['distance'] = round($bdistance / 1000, 1) . 'km';
                        } else {
                            $newpro['binfo']['distance'] = round($bdistance, 1) . 'm';
                        }
                    } else {
                        $newpro['binfo']['distance'] = '';
                    }
                }
                if ($params['showcoupon']) {
                    $couponlist = Db::name('coupon')->where('aid', $aid)->where('bid', $newpro['bid'])->where('isgive', '<>', 2)->where('tolist', 1)->where('type', 'in', '1')->where("unix_timestamp(starttime)<=" . time() . " and unix_timestamp(endtime)>=" . time())->order('sort desc,id desc')->select()->toArray();
                    $newcplist = [];
                    foreach ($couponlist as $k3 => $v3) {
                        $showtj = explode(',', $v3['showtj']);
                        if (!in_array('-1', $showtj) && !in_array($member['levelid'], $showtj)) { //不是所有人
                            continue;
                        }
                        //0全场通用,1指定类目,2指定商品,6指定商家类目可用
                        if (!in_array($v3['fwtype'], [0, 1, 2, 6])) {
                            continue;
                        }
                        if ($v3['fwtype'] == 2) { //指定商品可用
                            $productids = explode(',', $v3['productids']);
                            if (!in_array($newpro['proid'], $productids)) {
                                continue;
                            }
                        }
                        if ($v3['fwtype'] == 1) { //指定类目可用
                            $categoryids = explode(',', $v3['categoryids']);
                            $cids = explode(',', $newpro['cid']);
                            $clist = Db::name('shop_category')->where('aid', $aid)->where('pid', 'in', $categoryids)->select()->toArray();
                            foreach ($clist as $kc => $vc) {
                                $categoryids[] = $vc['id'];
                                $cate2 = Db::name('shop_category')->where('aid', $aid)->where('pid', $vc['id'])->find();
                                $categoryids[] = $cate2['id'];
                            }
                            if (!array_intersect($cids, $categoryids)) {
                                continue;
                            }
                        }
                        if ($v3['fwtype'] == 6) { //指定商家类目可用
                            $categoryids2 = explode(',', $v3['categoryids2']);
                            $cids2 = explode(',', $newpro['cid2']);
                            $clist2 = Db::name('shop_category2')->where('pid', 'in', $categoryids2)->select()->toArray();
                            foreach ($clist2 as $kc => $vc) {
                                $categoryids2[] = $vc['id'];
                                $cate2 = Db::name('shop_category2')->where('pid', $vc['id'])->find();
                                $categoryids2[] = $cate2['id'];
                            }
                            if (!array_intersect($cids2, $categoryids2)) {
                                continue;
                            }
                        }
                        $newcplist[] = $v3;
                    }
                    $newpro['couponlist'] = $newcplist;
                }
                $commission = 0;
                $newpro['commission_desc'] = '元';
                if (getcustom('design_product_commission') || getcustom('home_product_show_binfo')) {
                    if ($params['showcommission'] && $userlevel) {
                        if ($userlevel['can_agent'] != 0) {
                            if ($newpro['commissionset'] == 1) { //按比例
                                $commissiondata = json_decode($newpro['commissiondata1'], true);
                                if ($commissiondata) {
                                    $commission = $commissiondata[$userlevel['id']]['commission1'] * ($newpro['sell_price_origin'] - ($sysset['fxjiesuantype'] == 2 ? $newpro['cost_price'] : 0)) * 0.01;
                                }
                            } elseif ($newpro['commissionset'] == 2) { //按固定金额
                                $commissiondata = json_decode($newpro['commissiondata2'], true);
                                if ($commissiondata) {
                                    $commission = $commissiondata[$userlevel['id']]['commission1'];
                                }
                            } elseif ($newpro['commissionset'] == 3) { //提成是积分
                                $commissiondata = json_decode($newpro['commissiondata3'], true);
                                if ($commissiondata) {
                                    $commission = $commissiondata[$userlevel['id']]['commission1'];
                                }
                                $newpro['commission_desc'] = t('积分');
                            } elseif ($newpro['commissionset'] === 0) { //按会员等级
                                //fxjiesuantype 0按商品价格,1按成交价格,2按销售利润
                                if ($userlevel['commissiontype'] == 1) { //固定金额按单
                                    $commission = $userlevel['commission1'];
                                } else {
                                    $commission = $userlevel['commission1'] * ($newpro['sell_price_origin'] - ($sysset['fxjiesuantype'] == 2 ? $newpro['cost_price'] : 0)) * 0.01;
                                }
                            }
                            $newpro['commission_price'] = round($commission * 100) / 100;
                        }
                    }
                }
                $guigedata = json_decode($pro['guigedata'], true);
                $newpro['gg_num'] =  count($guigedata);
                //未登录查看价格
                if (getcustom('show_price_unlogin')) {
                    if (!isset($shopset)) $shopset = getShopSet($aid);
                    if ($mid < 1 && $shopset['is_show_price_unlogin'] == 0) {
                        $newpro['sell_price'] =  $shopset['show_price_unlogin_txt'];
                    }
                }
                //未审核查看价格
                if (getcustom('show_price_uncheck')) {
                    if (!isset($shopset)) $shopset = getShopSet($aid);
                    if ($mid > 1 && $member['checkst'] != 1 && $shopset['is_show_price_uncheck'] == 0) {
                        $newpro['sell_price'] =  $shopset['show_price_uncheck_txt'];
                    }
                }
                if (getcustom('product_weight') && $newpro['product_type'] == 2) {
                    $_price = $newpro['sell_price']; //价格
                    $_weight = round($newpro['weight'] / 500, 2); //化成斤
                    //单价
                    if ($_weight > 0) {
                        $unit_price = round($_price / $_weight, 2);
                    } else {
                        $unit_price = $_price;
                    }
                    $newpro['unit_price'] = $unit_price;
                }
                if (!getcustom('product_show_sellpoint')) {
                    $newpro['sellpoint'] = '';
                }
                //商品服务
                $fwnames = [];
                if (getcustom('product_show_fwlist')) {
                    if ($newpro['fwid']) {
                        $fwid = explode(',', $newpro['fwid']);
                        $fwnames = Db::name('shop_fuwu')->where('aid', $aid)->whereIn('id', $fwid)->column('name');
                        if (empty($fwnames)) $fwnames = [];
                    }
                }
                $newpro['fwlist'] = $fwnames;
                if (getcustom('product_promotion_tag')) {
                    if ($params['style'] == 'yjlist') {
                        //佣金率 =（商品售价-成本价）÷ 商品售价
                        $tag_commission_rate = ($newpro['sell_price'] - $newpro['cost_price']) / $newpro['sell_price'] * 100;
                        $commission =  0; //预计佣金
                        $tag_upgrade_money = 0; //升级多赚 = 下级佣金 - 预计佣金

                        //预计佣金
                        if ($mid > 0) {
                            $expected_commission = \app\common\Fenxiao::productExpectedCommission($newpro, $userlevel, $sysset);
                            $commission = $expected_commission;

                            //下级预计佣金
                            $nextlevel = Db::name('member_level')->where('aid', $aid)->where('sort', '>', $userlevel['sort'])->order('sort,id')->find();
                            if ($nextlevel) {
                                $next_expected_commission = \app\common\Fenxiao::productExpectedCommission($newpro, $nextlevel, $sysset);
                                $nextCommission = $next_expected_commission;
                                $tag_upgrade_money = dd_money_format($nextCommission - $commission, 1);
                            }
                        }
                        $newpro['product_promotion_tag'] = 1;
                        if (!$shopset['show_promotion_rate_tag']) {
                            $newpro['tag_commission_rate'] = 0;
                        } else {
                            $newpro['tag_commission_rate'] = dd_money_format($tag_commission_rate, 1) . '%';
                        }
                        $newpro['tag_commission'] = dd_money_format($commission, 1);
                        $newpro['tag_upgrade_money'] = $tag_upgrade_money;
                    }
                }
                if (!getcustom('product_cost_show')) {
                    unset($newpro['cost_price']);
                }

                if (getcustom('member_level_price_show')) {
                    //获取第一个规格的会员等级价格
                    $priceshows = [];
                    $price_show = 0;
                    $price_show_text = '';
                }

                if(!$gglist) $gglist = Db::name('shop_guige')->where('proid', $newpro['proid'])->select()->toArray();
                if (getcustom('shop_showgivescore')) {
                    $showgivescore1 = -1; //最小赠送积分
                    $showgivescore2 = -1; //最大赠送积分
                }
                foreach ($gglist as $gk => $gv) {
                    if (getcustom('member_level_price_show')) {
                        //获取第一个规格的会员等级价格
                        if ($gk == 0 && $newpro['lvprice'] == 1 && $gv['lvprice_data']) {
                            $lvprice_data = json_decode($gv['lvprice_data'], true);
                            if ($lvprice_data) {
                                $lk = 0;
                                foreach ($lvprice_data as $lid => $lv) {
                                    $level = Db::name('member_level')->where('id', $lid)->where('price_show', 1)->field('id,price_show_text')->find();
                                    if ($level) {
                                        //当前会员等级价格标记并去掉
                                        if ($member && $member['levelid'] == $lid) {
                                            $price_show = 1;
                                            $price_show_text = $level['price_show_text'];
                                        } else {
                                            $priceshow = [];
                                            $priceshow['id'] = $lid;
                                            $priceshow['sell_price'] = $lv;
                                            $priceshow['price_show_text'] = $level['price_show_text'];
                                            $priceshows[] = $priceshow;
                                        }
                                    }
                                    if ($lk == 0) {
                                        //普通价格
                                        $newpro['sell_putongprice'] = $lv;
                                    }
                                    $lk++;
                                }
                                unset($lid);
                                unset($lv);
                            }
                        }
                    }
                    if (getcustom('shop_showgivescore')) {
                        $sgres = $this->showgivescore(3, $showgivescore1, $showgivescore2, $gv['givescore']);
                        if ($sgres) {
                            $showgivescore1 = $sgres['showgivescore1']; //最小赠送积分
                            $showgivescore2 = $sgres['showgivescore2']; //最大赠送积分
                        }
                    }
                }
                unset($gk);
                unset($gv);
                if (getcustom('shop_showgivescore')) {
                    $newpro['showgivescore1'] = $showgivescore1;
                    $newpro['showgivescore2'] = $showgivescore2;
                    $newpro['showgivescore3'] = $this->showgivescore2(3, $showgivescore1, $showgivescore2);
                    $newpro['showgivescore']  = $this->showgivescore2($params['showgivescore'], $showgivescore1, $showgivescore2);
                }

                if (getcustom('member_level_price_show')) {
                    //获取第一个规格的会员等级价格
                    $newpro['priceshows'] = $priceshows ? $priceshows : '';
                    $newpro['price_show'] = $price_show;
                    $newpro['price_show_text'] = $price_show_text;
                }
                if (getcustom('shop_yingxiao_tag')) {
                    $shopTag =  \app\model\ShopProduct::getShopYingxiaoTag($newpro);
                    $newpro['yingxiao_tag'] =  $shopTag ? $shopTag : [];
                }

                if (getcustom('product_show_price_fanwei', $aid)) {
                    $shopset = getShopSet($aid);
                    if ($shopset['product_show_price_fanwei'] == 1) {
                        foreach ($newpro as &$dv) {
                            $gglist = Db::name('shop_guige')->where('aid', $aid)->where('proid', $dv['proid'])->select()->toArray();
                            if (count($gglist) > 1) {
                                $jgarr = [];
                                foreach ($gglist as $gek => $gev) {
                                    if ($dv['lvprice'] == 1 && $gev['lvprice_data'] && $member) {
                                        //会员价格
                                        $lvprice_data = json_decode($gev['lvprice_data'], true);
                                        foreach ($lvprice_data as $lid => $lv) {
                                            if ($member['levelid'] == $lid) {
                                                $jgarr[] = $lv;
                                            }
                                        }
                                    } else {
                                        $jgarr[] = $gev['sell_price'];
                                    }
                                }
                                $dv['min_price'] = min($jgarr);
                                $dv['max_price'] = max($jgarr);

                                if ($dv['min_price'] == 0 && $dv['max_price'] == 0) {
                                    $dv['product_show_price_fanwei'] = 0;
                                } else if ($dv['min_price'] == $dv['max_price']) {
                                    $dv['product_show_price_fanwei'] = $dv['min_price'];
                                } else {
                                    $dv['sell_price'] = sprintf('%g', $dv['min_price']) . '-' . sprintf('%g', $dv['max_price']);
                                }
                            }
                        }
                        unset($dv);
                    }
                }

                if (getcustom('product_show_costprice_fanwei', $aid)) {
                    $shopset = getShopSet($aid);
                    if ($shopset['product_show_costprice_fanwei'] == 1) {
                        $costprice_levelids = explode(',', $shopset['costprice_levelids']);
                        if (($member && in_array($member['levelid'], $costprice_levelids)) || in_array('-1', $costprice_levelids)) {
                            foreach ($newpro as &$dv) {
                                $dv['product_show_costprice_fanwei'] = 1;
                                //关闭划线市场价
                                //$dv['market_price'] = 0;

                                $gglist = Db::name('shop_guige')->where('aid', $aid)->where('proid', $dv['proid'])->select()->toArray();
                                if ($gglist) {
                                    $jgarr = [];
                                    foreach ($gglist as $gek => $gev) {
                                        $jgarr[] = $gev['cost_price'];
                                    }
                                    $dv['min_price'] = min($jgarr);
                                    $dv['max_price'] = max($jgarr);

                                    if ($dv['min_price'] == 0 && $dv['max_price'] == 0) {
                                        $dv['cost_price_fanwei'] = $dv['cost_price'];
                                    } else if ($dv['min_price'] == $dv['max_price']) {
                                        $dv['cost_price_fanwei'] = $dv['min_price'];
                                    } else {
                                        $dv['cost_price_fanwei'] = sprintf('%g', $dv['min_price']) . '-' . sprintf('%g', $dv['max_price']);
                                    }
                                } else {
                                    $dv['cost_price_fanwei'] = $dv['cost_price'];
                                }

                                if (is_null($dv['cost_price_fanwei'])) {
                                    $dv['product_show_costprice_fanwei'] = 0;
                                }
                            }
                            unset($dv);
                        }
                    }
                }

                if (getcustom('product_show_marketprice', $aid)) {
                    $shopset = getShopSet($aid);
                    if ($shopset['product_show_marketprice'] == 0) {
                        foreach ($newpro as &$dv) {
                            //关闭划线市场价
                            $dv['market_price'] = 0;
                        }
                        unset($dv);
                    }
                }

                if (getcustom('product_presell')) {
                    //商品预售
                    $newpro = \app\model\ShopProduct::product_presell($newpro, $shoppresell);
                }
                //无购买权限价格显示 定制
                if (getcustom('product_gettj_price_show') && $mid != -1 && needHideGettjPrice($aid) && gettjNoBuyPermission($newpro, $member)) {
                    gettjDealHidePrice($newpro, isset($newpro['gettjtip']) ? $newpro['gettjtip'] : '');
                }
                // 处理购买字段
                $this->formatBuyFields($newpro, $params);
                $newdata[] = $newpro;
            }
        }
        return $newdata;
    }

    /**
     * 商品柜跟随设备
     */
    private function formatPickupDeviceData($data, $params)
    {
        if (!getcustom('product_pickup_device')) {
            return $data;
        }

        // 获取必要参数
        $aid = $this['aid'];
        $member = $this['member'];

        //跟随商品柜设备查询产品
        $device_id = input('param.deviceid');
        $dgroup = 'id';
        $type = Db::name('product_pickup_device_set')->where('aid', $aid)->value('type');
        if ($type == 0) {
            $dgroup = 'goods_lane,ggid';
        }
        $subQuery = Db::name('product_pickup_device_goods')->where('aid', $aid)->where('device_id', $device_id)->fieldRaw('MAX(id) as id')->group($dgroup)->buildSql();
        $result = Db::name('product_pickup_device_goods')
            ->alias('m')
            ->join([$subQuery => 's'], 's.id = m.id')
            ->field('m.*,m.proname as name')
            ->select()
            ->toArray();
        foreach ($result as &$item) {
            $product_guige = Db::name('shop_guige')->alias('gg')
                ->join('shop_product sp', 'sp.id = gg.proid')
                ->where('gg.aid', $item['aid'])
                ->where('gg.id', $item['ggid'])
                ->field('gg.sell_price,sp.lvprice,gg.lvprice_data')
                ->find();
            $item['sell_price'] = $product_guige['sell_price'];
            if ($product_guige['lvprice'] == 1 && $member) {
                $lvprice_data = json_decode($product_guige['lvprice_data'], true);
                if ($lvprice_data && isset($lvprice_data[$member['levelid']])) {
                    $item['sell_price'] = $lvprice_data[$member['levelid']];
                }
            }
            // 处理购买字段
            $this->formatBuyFields($item, $params);
        }
        return $result;
    }

    /**
     * 主商城授权产品
     */
    private function formatPlatformData($data, $params)
    {
        if (!getcustom('business_show_platform_product')) {
            return $data;
        }

        // 获取必要参数
        $aid = $this['aid'];
        $member = $this['member'];
        $mid = $this['mid'];

        $data = Db::name('shop_product')
            ->field('*,id as proid')
            ->where('aid', $aid)
            ->where('bid', 0)
            ->where('business_show', 1)
            ->where('status', 1)
            ->order('sort asc,id desc')
            ->select()
            ->toArray();
        foreach ($data as &$item) {
            //无购买权限价格显示 定制
            if (getcustom('product_gettj_price_show') && $mid != -1 && needHideGettjPrice($aid) && gettjNoBuyPermission($item, $member)) {
                gettjDealHidePrice($item, isset($item['gettjtip']) ? $item['gettjtip'] : '');
            }
            $this->formatBuyFields($item, $params);
        }

        return $data;
    }

    private function formatAutomaticData($params)
    {
        // 准备数据查询条件
        [
            'icback' => $icback,
            'icback_all' => $icback_all,
            'backcids' => $backcids,
            'proids' => $proids,
            'pdwhere' => $pdwhere,
            'inbackcids' => $inbackcids,
            'price_tag' => $price_tag,
            'price_color' => $price_color,
            'cost_tag' => $cost_tag,
            'cost_color' => $cost_color,
            'show_sellprice' => $show_sellprice,
            'show_cost' => $show_cost,
            'hidecart' => $hidecart,
            'bArr' => $bArr,
            'nextlevelid' => $nextlevelid,
            'nextlevelname' => $nextlevelname,
            'shoppresell' => $shoppresell,
        ] = $this->prepareDataOptions($params);
        // 获取必要参数
        $aid = $this['aid'];
        $sysset = $this['sysset'];
        $member = $this['member'];
        $mid = $this['mid'];
        $userlevel = $this['userlevel'];
        $longitude = $this['longitude'];
        $latitude = $this['latitude'];
        $area = $this['area'];
        $categroy_selmore = $this['categroy_selmore'];

        if (getcustom('yx_invite_cashback')) {
            //如果邀请返现没有设置全部商品
            if ($icback == 1 && !$icback_all) {
                //没有则数据为了0
                if (!$backcids && !$proids) {
                    $pdwhere[] = ['id', '=', 0];
                } else {
                    if (!$backcids && $proids) {
                        $pdwhere[] = ['id', 'in', $proids];
                    }
                }
                if ($backcids) {
                    $inbackcids = true;
                }
            }
        }

        $where = $pdwhere;
        //如果是定位模式下，仅显示满足距离限制[同城或多少公里以内]的商家商品
        if (getcustom('show_location')) {
            if ($sysset['mode'] == 2) {
                $b_where = [];
                $b_where[] = ['aid', '=', $aid];
                $b_where[] = ['status', '=', 1];
                $b_where[] = ['is_open', '=', 1];
                if ($sysset['loc_range_type'] == 1) {
                    if ($latitude && $longitude) {
                        $b_distance = $sysset['loc_range'] ? $sysset['loc_range'] * 1000 : 0;
                        $b_having = "round(6378.138*2*asin(sqrt(pow(sin( ({$latitude}*pi()/180-latitude*pi()/180)/2),2)+cos({$latitude}*pi()/180)*cos(latitude*pi()/180)* pow(sin( ({$longitude}*pi()/180-longitude*pi()/180)/2),2)))*1000) <={$b_distance}";
                        $limitBusiness = Db::name('business')->having($b_having)->where($b_where)->select()->toArray();
                        if ($limitBusiness) {
                            $limitBids = array_column($limitBusiness, 'id');
                            $limitBids[] = 0; //追加平台0
                            $where[] = ['bid', 'in', $limitBids];
                        } else {
                            $where[] = ['bid', '=', 0]; //仅显示平台商品
                        }
                    }
                } else {
                    //同城
                    if ($area) {
                        //取省或者市
                        $areaArr = explode(',', $area);
                        $areaCount = count($areaArr);
                        if ($areaCount == 1) {
                            $b_where[] = ['province', '=', $areaArr[0]];
                        } else {
                            $b_where[] = ['city', '=', $areaArr[1]];
                            //区兼容
                            if ($areaCount > 2) {
                                $district = $areaArr[2];
                                $b_where[] = ['district', '=', $district];
                            }
                        }
                        $limitBids = Db::name('business')->where($b_where)->column('id');
                        if ($limitBids) {
                            $limitBids[] = 0;
                            $where[] = ['bid', 'in', $limitBids];
                        } else {
                            $where[] = ['bid', '=', 0]; //仅显示平台商品
                        }
                    }
                }
            }
        }

        if (defined('isdouyin') && isdouyin == 1) {
            $where[] = ['douyin_product_id', '<>', ''];
        } else {
            $where[] = ['douyin_product_id', '=', ''];
        }

        $categoryseltype = $params['categoryseltype'] ?: 0;
        $cids = [];
        if ($params['category'] || ($categroy_selmore && $categoryseltype == 1 && $params['categorymore'])) {
            $where2 = '';
            if ($mid != -1) {
                $where2 = "find_in_set('-1',showtj)";
            }
            if ($member) {
                $where2 .= " or find_in_set('" . $member['levelid'] . "',showtj)";
                if ($member['subscribe'] == 1) {
                    $where2 .= " or find_in_set('0',showtj)";
                }
            }

            $tjwhere = [];
            if ($where2 && !empty($where2)) {
                $tjwhere[] = Db::raw($where2);
            }


            if ($categroy_selmore && $categoryseltype == 1) {
                $cid = $params['categorymore'];
                $newcids = [];
                foreach ($cid as $ck => $cv) {
                    //选择全部
                    if ($ck == 0 && $cv == 'true') {
                        $newcids = [];
                        break;
                    } else {
                        if ($cv == 'true') {
                            //查询是否在$backcids内
                            if ($inbackcids && !in_array($ck, $backcids)) {
                                if (!in_array(-1, $newcids)) {
                                    $newcids[] = -1;
                                }
                            } else {
                                $newcids[] = $ck;
                            }
                        }
                    }
                }
                if ($newcids) {
                    $chidlc = Db::name('shop_category')->where($tjwhere)->where('aid', $aid)->where('pid', 'in', $newcids)->column('id');
                }
                $cids = $newcids;
            } else {
                $cid = $params['category'];
                $cid = intval($cid);
                if ($cid) {
                    if (getcustom('yx_invite_cashback')) {
                        //查询是否在$backcids内
                        if ($inbackcids && !in_array($cid, $backcids)) {
                            $cid = 0;
                        }
                    }
                    $chidlc = Db::name('shop_category')->where($tjwhere)->where('aid', $aid)->where('pid', $cid)->column('id');
                    $cids = [$cid];
                } else {
                    $cids = [];
                }
            }
            if ($cids) {
                if ($chidlc) {
                    $cids = array_merge($chidlc, $cids);
                    $whereCid = '(';
                    foreach ($cids as $ck => $c) {
                        if (count($cids) == ($ck + 1))
                            $whereCid .= "find_in_set({$c},cid)";
                        else
                            $whereCid .= " find_in_set({$c},cid) or ";
                    }
                    $where[] = Db::raw($whereCid . ')');
                } else {
                    $whereCid = [];
                    foreach ($cids as $ck => $cc) {
                        //查询是否在$backcids内
                        if ($inbackcids) {
                            if (in_array($cc, $backcids)) {
                                $whereCid[] = "find_in_set({$cc},cid)";
                            }
                        } else {
                            $whereCid[] = "find_in_set({$cc},cid)";
                        }
                    }
                    if (!empty($whereCid)) {
                        $where[] = Db::raw(implode(' or ', $whereCid));
                    } else {
                        $where[] = ['cid', '=', 0];
                    }
                }
            }
        } else {
            if (getcustom('product_cat_showtj')) {
                $where2 = '';
                if ($mid != -1) {
                    $where2 = "find_in_set('-1',showtj)";
                }
                if ($member) {
                    $where2 .= " or find_in_set('" . $member['levelid'] . "',showtj)";
                    if ($member['subscribe'] == 1) {
                        $where2 .= " or find_in_set('0',showtj)";
                    }
                }
                $tjwhere = [];
                if ($where2  && !empty($where2)) {
                    $tjwhere[] = Db::raw($where2);
                }
                $clist = Db::name('shop_category')->where($tjwhere)->where('aid', $aid)->column('id');
                if ($clist) {
                    $whereCid = [];
                    foreach ($clist as $c2) {
                        $whereCid[] = "find_in_set({$c2},cid)";
                    }
                    $where[] = Db::raw(implode(' or ', $whereCid));
                }
            }
            if (getcustom('yx_invite_cashback')) {
                if ($inbackcids) {
                    $whereCid = [];
                    if ($proids) {
                        $proid_str = implode(',', $proids);
                        $whereCid[] = 'id in (' . $proid_str . ')';
                    }
                    foreach ($cids as $c2) {
                        $whereCid[] = "find_in_set({$c2},cid)";
                    }
                    $where[] = Db::raw(implode(' or ', $whereCid));
                }
            }
        }
        if ($params['category2'] || ($categroy_selmore && $categoryseltype == 1 && $params['categorymore2'])) {
            if ($categroy_selmore && $categoryseltype == 1) {
                $cid2 = $params['categorymore2'];
                $newcids2 = [];
                foreach ($cid2 as $ck2 => $cv2) {
                    //选择全部
                    if ($ck2 == 0 && $cv2 == 'true') {
                        $newcids2 = [];
                        break;
                    } else {
                        if ($cv2 == 'true') {
                            $newcids2[] = $ck2;
                        }
                    }
                }
                if ($newcids2) {
                    $chidlc2 = Db::name('shop_category2')->where('aid', $aid)->where('pid', 'in', $newcids2)->column('id');
                    $cids2 = $newcids2;
                    if ($chidlc2) {
                        $cids2 = array_merge($chidlc2, $cids2);
                    }
                    $whereCid2 = '(';
                    foreach ($cids2 as $k2 => $c2) {
                        if (count($cids2) == ($k2 + 1))
                            $whereCid2 .= "find_in_set({$c2},cid2)";
                        else
                            $whereCid2 .= " find_in_set({$c2},cid2) or ";
                    }
                    $where[] = Db::raw($whereCid2 . ')');
                }
            } else {
                if ($params['category2']) {
                    $cid2 = intval($params['category2']);
                    if ($cid2 > 0) {
                        $chidlc2 = Db::name('shop_category2')->where('aid', $aid)->where('pid', $cid2)->column('id');
                        if ($chidlc2) {
                            $chidlc2 = array_merge($chidlc2, [$cid2]);
                            $whereCid2 = '(';
                            foreach ($chidlc2 as $k2 => $c) {
                                if (count($chidlc2) == ($k2 + 1))
                                    $whereCid2 .= "find_in_set({$c},cid2)";
                                else
                                    $whereCid2 .= " find_in_set({$c},cid2) or ";
                            }
                            $where[] = Db::raw($whereCid2 . ')');
                        } else {
                            $where[] = Db::raw("find_in_set({$cid2},cid2)");
                        }
                    }
                }
            }
        }
        if ($params['group']) {
            $_string = array();
            foreach ($params['group'] as $gid => $istrue) {
                $gid = strval($gid);
                if ($istrue) {
                    if ($gid == 'all') {
                        $_string[] = "1=1";
                    } elseif ($gid == '0') {
                        $_string[] = "gid is null or gid=''";
                    } else {
                        $_string[] = "find_in_set({$gid},gid)";
                    }
                }
            }
            if (!$_string) {
                $where2 = '0=1';
            } else {
                $where2 = implode(" or ", $_string);
            }
        } else {
            $where2 = '1=1';
        }

        if ($params['bid'] !== '' && $params['bid'] !== null) {
            if ($categroy_selmore && $categoryseltype == 1 && $params['bidmore']) {
                $bids = $params['bidmore'];
                if ($bids) {
                    $newbids = [];
                    foreach ($bids as $ck => $cv) {
                        //选择全部
                        if ($ck == -1 && $cv == 'true') {
                            $newbids = [];
                            break;
                        } else {
                            if ($cv == 'true') {
                                $newbids[] = $ck;
                            }
                        }
                    }
                    if ($newbids) {
                        $where[] = ['bid', 'in', $newbids];
                    }
                }
            } else {
                $where[] = ['bid', '=', $params['bid']];
            }
        }

        $where3 = '';
        if ($mid != -1) {
            $where3 = "find_in_set('-1',showtj)";
            if ($member) {
                $where3 .= " or find_in_set('" . $member['levelid'] . "',showtj)";
                if ($member['subscribe'] == 1) {
                    $where3 .= " or find_in_set('0',showtj)";
                }
            } else {
                if ($mid != -1) {
                    $where3 .= " or find_in_set('-2',showtj)";
                } else {
                    $where3 .= " find_in_set('-2',showtj)";
                }
            }
        }

        if (!$where3 || empty($where3)) {
            $where3 = '1=1';
        }
        $order = 'sort desc';
        if ($params['sortby'] == 'sort') $order = 'sort desc,id desc';
        if ($params['sortby'] == 'createtimedesc') $order = 'createtime desc';
        if ($params['sortby'] == 'createtime') $order = 'createtime';
        if ($params['sortby'] == 'sales') $order = 'sales desc,sort desc';
        if ($params['sortby'] == 'rand') $order = Db::raw('rand()');

        $bjuli = [];
        if ($params['sortby'] == 'juli' && $latitude && $longitude) {
            $border = Db::raw("({$longitude}-longitude)*({$longitude}-longitude) + ({$latitude}-latitude)*({$latitude}-latitude) ");
            $blist = Db::name('business')->where('aid', $aid)->where('status', 1)->where("longitude!='' and latitude!=''")->field('id,longitude,latitude')->order($border)->select()->toArray();
            $bids = [];
            $b0juli = getdistance($longitude, $latitude, $sysset['longitude'], $sysset['latitude'], 2);
            foreach ($blist as $binfo) {
                $juli = getdistance($longitude, $latitude, $binfo['longitude'], $binfo['latitude'], 2);
                if ($juli > $b0juli && !in_array('0', $bids)) {
                    $bids[] = '0';
                    $bjuli['0'] = '' . $b0juli . 'km';
                }
                $bids[] = $binfo['id'];
                $bjuli['' . $binfo['id']] = '' . $juli . 'km';
            }
            $order = Db::raw('field(bid,' . implode(',', $bids) . '),sort desc,id desc');
        }

        $field = 'id proid,aid,bid,name,pic,sell_price,lvprice,lvprice_data,market_price,sales,sort,price_type,stock,cid,cid2,product_type,guigedata,product_type,weight,fwid,sellpoint,cost_price';
        if (getcustom('product_gettj_price_show')) {//无购买权限价格显示 定制
            $field .= ',gettj,gettjtip,gettjurl';
        }
        if (getcustom('shop_other_infor')) {
            $field .= ',xunjia_text';
        }
        if (getcustom('design_product_commission') || getcustom('home_product_show_binfo')) {
            $field .= ',commissionset,commissiondata1,commissiondata2,commissiondata3';
        }
        if (getcustom('product_field_buy')) {
            $field .= ',procode,guige,brand,unit,valid_time,remark';
        }
        if (getcustom('product_unit')) {
            $field .= ',product_unit';
        }
        if (getcustom('product_handwork')) {
            $field .= ',hand_fee';
        }
        if (getcustom('product_service_fee')) {
            $field .= ',service_fee,service_fee_switch,service_fee_data';
        }
        if (getcustom('product_scoredk_price_show')) {
            $field .= ',scoredkmaxset,scoredkmaxval';
        }
        if (getcustom('product_promotion_tag')) {
            $field .= ',commissionset,commissiondata1,commissiondata2,commissiondata3,commissiondata4';
        }
        if (getcustom('freeze_money')) {
            $field .= ',freezemoney_price,freezemoney_price_data';
        }
        if (getcustom('product_presell')) {
            $field .= ',presell,presell_swell,presell_swell_num,presell_earnest_money,presell_start_time,presell_end_time,presell_payday,presell_payday2';
        }
        if (getcustom('extend_exchange_card') || getcustom('extend_exchange_card_new')) {
            //预售类型的不展示，用与兑换卡使用
            $where[] = ['product_type', '<>', 11];
        }
        if(getcustom('extend_exchange_card_product_pickuptime')){
            //兑换预约的不展示，用与兑换卡使用
            $where[] = ['product_type' ,'<>',12];
        }
        if (getcustom('gufeng_waimao_custom')) {
            $field .= ',product_reach_days';
        } 
        if(getcustom('extend_supply_center')) {
            $field .= ',source,issource,sproid,supplycenter,raisetype,raisepriceids,raiseradio,raiseprice';
        }
        $proshownum = intval($params['proshownum']);
        $pageSize = self::PAGE_SIZE;
        $requestUrl = request()->controller() . '/' . request()->action();
        $page = input('param.page/d', 1);
        // 判断是否启用分页
        $enablePagination = false;
        if (input('param.version_code', 2640) >= 2710) {
            if (in_array($requestUrl, ['ApiIndex/index', 'ApiMy/usercenter', 'ApiDesigner/getProductList']) && $params['pagination'] == '1') {
                $enablePagination = true;
            }
        }
        if ($enablePagination) {
            // 开启分页时，每页数量固定应为 pageSize
            $offset = ($page - 1) * $pageSize;
            $maxpage = ceil($proshownum / $pageSize);
            if($proshownum > $pageSize){
                if ($page * $pageSize > $proshownum) {
                    $pageSize = max($proshownum - ($page - 1) * $pageSize, 0);
                }
            }else{ //如果数量小于 pageSize ，则使用proshownum数量
                $pageSize = $proshownum;
                $maxpage = 1;
            }
            if ($pageSize <= 0 || $page > $maxpage) {
                $result = [];
            }else{
                $result = Db::name('shop_product')->field($field)->where($where)->where($where2)->where($where3)->order($order)->limit($offset, $pageSize)->select()->toArray();
            }
        } else {
            //未开启分页 page大于1 时，返回空数组 前端已增加判断，这里是避免重复加载
            if($page>1){
                $result = [];
            }else{
                $result = Db::name('shop_product')->field($field)->where($where)->where($where2)->where($where3)->order($order)->limit($proshownum)->select()->toArray();
            }
        }
        if (!$result) $result = array();
        foreach ($result as $k2 => $v2) {
            $gglist = [];
            if(getcustom('extend_supply_center')) {
                if($v2['source'] && $v2['source'] == 'supply_center' ){
                    $dealSupplyCenter = \app\custom\SupplyCenter::dealSupplyCenter(aid,$member,$v2,'shop');
                    if(!$dealSupplyCenter || $dealSupplyCenter['status'] != 1){
                        unset($result[$k2]);
                        continue;
                    }
                    $result[$k2] = $v2 = $dealSupplyCenter['product'];
                    $gglist  = $dealSupplyCenter['gglist'];
                }
            }
            $result[$k2]['price_tag'] = $price_tag;
            $result[$k2]['price_color'] = $price_color;
            $result[$k2]['cost_tag'] = $cost_tag;
            $result[$k2]['cost_color'] = $cost_color;
            $result[$k2]['show_sellprice'] = $show_sellprice;
            $result[$k2]['show_cost'] = $show_cost;
            $result[$k2]['hide_cart'] = $hidecart;
            $result[$k2]['sell_price_origin'] = $v2['sell_price'];
            $result[$k2]['id'] = 'G' . time() . rand(10000000, 99999999);
            if ($v2['lvprice'] == 1 && $member) {
                $lvprice_data = json_decode($v2['lvprice_data'], true);
                if ($lvprice_data && isset($lvprice_data[$member['levelid']])) {
                    $result[$k2]['sell_price'] = $lvprice_data[$member['levelid']];
                }

                if (getcustom('product_service_fee') && $v2['service_fee_switch'] == 1) {
                    $service_fee_data = json_decode($v2['service_fee_data'], true);
                    if ($service_fee_data && isset($service_fee_data[$member['levelid']])) {
                        $result[$k2]['service_fee'] = $service_fee_data[$member['levelid']];
                    }
                }
                //查询下级会员价
                if (getcustom('product_nextmemberlevel_price_show') && $member && $params['showprice'] == 3) {
                    if ($lvprice_data && isset($lvprice_data[$nextlevelid])) {
                        $result[$k2]['nextmemberlevel_price'] = $lvprice_data[$nextlevelid];
                        $result[$k2]['nextmemberlevel_name'] = $nextlevelname;
                    }
                }
                if (getcustom('freeze_money')) {
                    $freezemoney_data = json_decode($v2['freezemoney_price_data'], true);
                    if ($freezemoney_data && isset($freezemoney_data[$member['levelid']])) {
                        $result[$k2]['freezemoney_price'] = $freezemoney_data[$member['levelid']];
                    }
                }
            }
            //积分抵扣金额
            if (getcustom('product_scoredk_price_show')) {
                $scoredk_price = 0;
                if ($v2['scoredkmaxset'] == 0) {
                    if ($sysset['scoredkmaxpercent'] == 0) {
                        $scoredk_price = 0;
                    } else {
                        if ($sysset['scoredkmaxpercent'] > 0 && $sysset['scoredkmaxpercent'] <= 100) {
                            $scoredk_price = $sysset['scoredkmaxpercent'] * 0.01 * $result[$k2]['sell_price'];
                        } else {
                            $scoredk_price = $result[$k2]['sell_price'];
                        }
                    }
                } elseif ($v2['scoredkmaxset'] == 1) {
                    $scoredk_price = $v2['scoredkmaxval'] * 0.01 * $result[$k2]['sell_price'];
                } elseif ($v2['scoredkmaxset'] == 2) {
                    $scoredk_price = $v2['scoredkmaxval'];
                }
                $result[$k2]['scoredk_price'] = ($result[$k2]['sell_price'] - $scoredk_price) < 0 ? 0 : $result[$k2]['sell_price'] - $scoredk_price;
                $result[$k2]['scoredk_price'] = round($result[$k2]['scoredk_price'], 2);
            }
            if (getcustom('product_price_rate') && $member) {
                $result[$k2]['sell_price'] = $result[$k2]['sell_price'] * $member['price_rate_agent'];
            }
            if (getcustom('member_product_price')) {
                //一客一价,存在用户时，存在设置的专享商品时 ,不查询规格的 默认一条
                $member_product = Db::name('member_product')->where('aid', $aid)->where('mid', $mid)->where('proid', $v2['proid'])->order('sell_price asc')->find();
                if ($member_product) {
                    $result[$k2]['sell_price'] = $member_product['sell_price'];
                }
            }
            //价格显示方式
            if (getcustom('price_show_type')) {
                $price_show_type = getShopSet($aid,'price_show_type');
                $result[$k2]['price_show_type'] = $price_show_type;
                $defalut_level = Db::name('member_level')->where('aid', $aid)->order('id asc')->find();
                if (empty($userlevel) || $defalut_level['id'] == $member['levelid']) {
                    $result[$k2]['is_vip'] = 0;
                } else {
                    $result[$k2]['is_vip'] = 1;
                }

                if (in_array($price_show_type, [1, 2])) { //开启会员价
                    $lvprice_data = json_decode($v2['lvprice_data'], true);
                    if ($result[$k2]['is_vip'] == 0) { //不是会员 查询下个会员
                        $nextlevel = Db::name('member_level')->where('aid', $aid)->where('sort', '>', $userlevel['sort'])->order('sort,id')->find();

                        if (empty($nextlevel) || $v2['lvprice'] == 0) {
                            $nextlevel = Db::name('member_level')->where('aid', $aid)->where('sort', '>', $defalut_level['sort'])->order('sort,id')->find();
                        }
                        $level_name = $nextlevel['name'];

                        $result[$k2]['sell_price_origin'] = $lvprice_data[$nextlevel['id']];
                    } else {

                        if ($userlevel && $v2['lvprice'] == 1) {
                            $level_name =  $userlevel['name'];
                        } else {
                            $level_name = '';
                        }
                    }
                    $result[$k2]['level_name'] =  $level_name;
                }
            }

            if (getcustom('price_dollar')) {
                $usdrate = getShopSet($aid,'usdrate');
                if ($usdrate > 0) {
                    $result[$k2]['usd_sellprice'] = round($result[$k2]['sell_price'] / $usdrate, 2);
                }
            }
            if ($bjuli) {
                $result[$k2]['juli'] = $bjuli['' . $v2['bid']];
            }
            if ($params['showbname'] == '1' || $params['showbdistance'] == '1') {
                $result[$k2]['binfo'] = $bArr[$v2['bid']];
            }
            //是否计算距离
            if (getcustom('home_product_show_binfo')) {
                $binfo = $bArr[$v2['bid']] ?? [];
                if ($params['showbdistance'] == '1' && $binfo && $binfo['latitude'] && $binfo['longitude']) {
                    //计算用户当前距离当商家的距离
                    $bdistance = getdistance($longitude, $latitude, $binfo['longitude'], $binfo['latitude']);
                    if ($bdistance > 1000) {
                        $result[$k2]['binfo']['distance'] = round($bdistance / 1000, 1) . 'km';
                    } else {
                        $result[$k2]['binfo']['distance'] = round($bdistance, 1) . 'm';
                    }
                } else {
                    $result[$k2]['binfo']['distance'] = '';
                }
            }
            if ($params['showcoupon']) {
                $couponlist = Db::name('coupon')->where('aid', $aid)->where('bid', $v2['bid'])->where('isgive', '<>', 2)->where('tolist', 1)->where('type', 'in', '1,4,10')->where("unix_timestamp(starttime)<=" . time() . " and unix_timestamp(endtime)>=" . time())->order('sort desc,id desc')->select()->toArray();
                $newcplist = [];
                foreach ($couponlist as $k3 => $v3) {
                    $showtj = explode(',', $v3['showtj']);
                    if (!in_array('-1', $showtj) && !in_array($member['levelid'], $showtj)) { //不是所有人
                        continue;
                    }
                    //0全场通用,1指定类目,2指定商品,6指定商家类目可用
                    if (!in_array($v3['fwtype'], [0, 1, 2, 6])) {
                        continue;
                    }
                    if ($v3['fwtype'] == 2) { //指定商品可用
                        $productids = explode(',', $v3['productids']);
                        if (!in_array($v2['proid'], $productids)) {
                            continue;
                        }
                    }
                    if ($v3['fwtype'] == 1) { //指定类目可用
                        $categoryids = explode(',', $v3['categoryids']);
                        $cids = explode(',', $v2['cid']);
                        $clist = Db::name('shop_category')->where('aid', $aid)->where('pid', 'in', $categoryids)->select()->toArray();
                        foreach ($clist as $kc => $vc) {
                            $categoryids[] = $vc['id'];
                            $cate2 = Db::name('shop_category')->where('aid', $aid)->where('pid', $vc['id'])->find();
                            $categoryids[] = $cate2['id'];
                        }
                        if (!array_intersect($cids, $categoryids)) {
                            continue;
                        }
                    }
                    if ($v3['fwtype'] == 6) { //指定商家类目可用
                        $categoryids2 = explode(',', $v3['categoryids2']);
                        $cids2 = explode(',', $v2['cid2']);
                        $clist2 = Db::name('shop_category2')->where('pid', 'in', $categoryids2)->select()->toArray();
                        foreach ($clist2 as $kc => $vc) {
                            $categoryids2[] = $vc['id'];
                            $cate2 = Db::name('shop_category2')->where('pid', $vc['id'])->find();
                            $categoryids2[] = $cate2['id'];
                        }
                        if (!array_intersect($cids2, $categoryids2)) {
                            continue;
                        }
                    }
                    $newcplist[] = $v3;
                }
                $result[$k2]['couponlist'] = $newcplist;
            }
            if (getcustom('design_product_commission') || getcustom('home_product_show_binfo')) {
                if ($params['showcommission'] && $userlevel) {
                    if ($userlevel['can_agent'] != 0) {
                        $commission = 0;
                        $result[$k2]['commission_desc'] = '元';
                        if ($v2['commissionset'] == 1) { //按比例
                            $commissiondata = json_decode($v2['commissiondata1'], true);
                            if ($commissiondata) {
                                $commission = $commissiondata[$userlevel['id']]['commission1'] * ($result[$k2]['sell_price_origin'] - ($sysset['fxjiesuantype'] == 2 ? $v2['cost_price'] : 0)) * 0.01;
                            }
                        } elseif ($v2['commissionset'] == 2) { //按固定金额
                            $commissiondata = json_decode($v2['commissiondata2'], true);
                            if ($commissiondata) {
                                $commission = $commissiondata[$userlevel['id']]['commission1'];
                            }
                        } elseif ($v2['commissionset'] == 3) { //提成是积分
                            $commissiondata = json_decode($v2['commissiondata3'], true);
                            if ($commissiondata) {
                                $commission = $commissiondata[$userlevel['id']]['commission1'];
                            }
                            $result[$k2]['commission_desc'] = t('积分');
                        } elseif ($v2['commissionset'] == 5) { //提成比例+积分
                            $commissiondata = json_decode($v2['commissiondata1'], true);
                            if ($commissiondata) {
                                $commission = $commissiondata[$userlevel['id']]['commission1'] * ($result[$k2]['sell_price_origin'] - ($sysset['fxjiesuantype'] == 2 ? $v2['cost_price'] : 0)) * 0.01;
                            }
                            if (bccomp($commission, 0) <= 0) {
                                $commissiondata = json_decode($v2['commissiondata3'], true);
                                if ($commissiondata) {
                                    $commission = $commissiondata[$userlevel['id']]['commission1'] * ($result[$k2]['sell_price_origin'] - ($sysset['fxjiesuantype'] == 2 ? $v2['cost_price'] : 0)) * 0.01;
                                }
                                $result[$k2]['commission_desc'] = t('积分');
                            }
                        } elseif ($v2['commissionset'] == 6) { //提成金额+积分
                            $commissiondata = json_decode($v2['commissiondata2'], true);
                            if ($commissiondata) {
                                $commission = $commissiondata[$userlevel['id']]['commission1'];
                            }
                            if (bccomp($commission, 0) <= 0) {
                                $commissiondata = json_decode($v2['commissiondata3'], true);
                                if ($commissiondata) {
                                    $commission = $commissiondata[$userlevel['id']]['commission1'];
                                }
                                $result[$k2]['commission_desc'] = t('积分');
                            }
                        } elseif ($v2['commissionset'] == 7) { //积分比例
                            $commissiondata = json_decode($v2['commissiondata3'], true);
                            if ($commissiondata) {
                                $commission = $commissiondata[$userlevel['id']]['commission1'] * ($result[$k2]['sell_price_origin'] - ($sysset['fxjiesuantype'] == 2 ? $v2['cost_price'] : 0)) * 0.01;
                            }
                            $result[$k2]['commission_desc'] = t('积分');
                        } elseif ($v2['commissionset'] === 0) { //按会员等级
                            //fxjiesuantype 0按商品价格,1按成交价格,2按销售利润
                            if ($userlevel['commissiontype'] == 1) { //固定金额按单
                                $commission = $userlevel['commission1'];
                            } else {
                                $commission = $userlevel['commission1'] * ($result[$k2]['sell_price_origin'] - ($sysset['fxjiesuantype'] == 2 ? $v2['cost_price'] : 0)) * 0.01;
                            }
                        }
                        $result[$k2]['commission_price'] = round($commission * 100) / 100;
                    }
                }
            }
            $guigedata = json_decode($v2['guigedata'], true);
            $result[$k2]['gg_num'] =  count($guigedata);
            //未登录查看价格
            if (getcustom('show_price_unlogin')) {
                $shopset = getShopSet($aid);
                if (!$mid && $shopset['is_show_price_unlogin'] == 0) {
                    $result[$k2]['sell_price'] =  $shopset['show_price_unlogin_txt'];
                }
            }
            //未审核查看价格
            if (getcustom('show_price_uncheck')) {
                $shopset = getShopSet($aid);
                if ($mid && $member['checkst'] != 1 && $shopset['is_show_price_uncheck'] == 0) {
                    $result[$k2]['sell_price'] =  $shopset['show_price_uncheck_txt'];
                }
            }
            if (getcustom('product_weight') && $v2['product_type'] == 2) {
                $_price = $result[$k2]['sell_price']; //价格
                $_weight = round($v2['weight'] / 500, 2); //化成斤
                //单价
                if ($_weight > 0) {
                    $unit_price = round($_price / $_weight, 2);
                } else {
                    $unit_price = $_price;
                }
                $result[$k2]['unit_price'] = $unit_price;
            }
            if (!getcustom('product_show_sellpoint')) {
                $result[$k2]['sellpoint'] = '';
            }
            //商品服务
            $fwnames = [];
            if (getcustom('product_show_fwlist')) {
                if ($v2['fwid']) {
                    $fwid = explode(',', $v2['fwid']);
                    $fwnames = Db::name('shop_fuwu')->where('aid', $aid)->whereIn('id', $fwid)->column('name');
                    if (empty($fwnames)) $fwnames = [];
                }
            }
            $result[$k2]['fwlist'] = $fwnames;
            if (!getcustom('product_cost_show')) {
                unset($result[$k2]['cost_price']);
            }

            if (getcustom('member_level_price_show')) {
                //获取第一个规格的会员等级价格
                $priceshows = [];
                $price_show = 0;
                $price_show_text = '';
            }

            if(!$gglist) $gglist = Db::name('shop_guige')->where('proid', $v2['proid'])->select()->toArray();
            if (getcustom('shop_showgivescore')) {
                $showgivescore1 = -1; //最小赠送积分
                $showgivescore2 = -1; //最大赠送积分
            }
            foreach ($gglist as $gk => $gv) {
                if (getcustom('member_level_price_show')) {
                    //获取第一个规格的会员等级价格
                    if ($gk == 0 && $v2['lvprice'] == 1 && $gv['lvprice_data']) {
                        $lvprice_data = json_decode($gv['lvprice_data'], true);
                        if ($lvprice_data) {
                            $lk = 0;
                            foreach ($lvprice_data as $lid => $lv) {
                                $level = Db::name('member_level')->where('id', $lid)->where('price_show', 1)->field('id,price_show_text')->find();
                                if ($level) {
                                    //当前会员等级价格标记并去掉
                                    if ($member && $member['levelid'] == $lid) {
                                        $price_show = 1;
                                        $price_show_text = $level['price_show_text'];
                                    } else {
                                        $priceshow = [];
                                        $priceshow['id'] = $lid;
                                        $priceshow['sell_price'] = $lv;
                                        $priceshow['price_show_text'] = $level['price_show_text'];
                                        $priceshows[] = $priceshow;
                                    }
                                }
                                if ($lk == 0) {
                                    //普通价格
                                    $result[$k2]['sell_putongprice'] = $lv;
                                }
                                $lk++;
                            }
                            unset($lid);
                            unset($lv);
                        }
                    }
                }
                if (getcustom('shop_showgivescore')) {
                    $sgres = $this->showgivescore($params['showgivescore'], $showgivescore1, $showgivescore2, $gv['givescore']);
                    if ($sgres) {
                        $showgivescore1 = $sgres['showgivescore1']; //最小赠送积分
                        $showgivescore2 = $sgres['showgivescore2']; //最大赠送积分
                    }
                }
            }
            unset($gk);
            unset($gv);
            if (getcustom('shop_showgivescore')) {
                $result[$k2]['showgivescore1'] = $showgivescore1;
                $result[$k2]['showgivescore2'] = $showgivescore2;
                $result[$k2]['showgivescore3'] = $this->showgivescore2(3, $showgivescore1, $showgivescore2);
                $result[$k2]['showgivescore']  = $this->showgivescore2($params['showgivescore'], $showgivescore1, $showgivescore2);
            }

            if (getcustom('member_level_price_show')) {
                //获取第一个规格的会员等级价格
                $result[$k2]['priceshows'] = $priceshows ? $priceshows : '';
                $result[$k2]['price_show'] = $price_show;
                $result[$k2]['price_show_text'] = $price_show_text;
            }
            if (getcustom('shop_yingxiao_tag')) {
                $shopTag =  \app\model\ShopProduct::getShopYingxiaoTag($v2);
                $result[$k2]['yingxiao_tag'] =  $shopTag ? $shopTag : [];
            }
            if (getcustom('product_promotion_tag')) {
                if ($params['style'] == 'yjlist') {
                    //佣金率 =（商品售价-成本价）÷ 商品售价
                    $tag_commission_rate = ($v2['sell_price'] - $v2['cost_price']) / $v2['sell_price'] * 100;
                    $commission =  0; //预计佣金
                    $tag_upgrade_money = 0; //升级多赚 = 下级佣金 - 预计佣金

                    //预计佣金
                    if ($mid > 0) {
                        $expected_commission = \app\common\Fenxiao::productExpectedCommission($v2, $userlevel, $sysset);
                        $commission          = $expected_commission;

                        //下级预计佣金
                        $nextlevel = Db::name('member_level')->where('aid', $aid)->where('sort', '>', $userlevel['sort'])->order('sort,id')->find();
                        if ($nextlevel) {
                            $next_expected_commission = \app\common\Fenxiao::productExpectedCommission($v2, $nextlevel, $sysset);
                            $nextCommission           = $next_expected_commission;
                            $tag_upgrade_money        = dd_money_format($nextCommission - $commission, 1);
                        }
                    }
                    $result[$k2]['product_promotion_tag'] = 1;
                    if (!$shopset['show_promotion_rate_tag']) {
                        $result[$k2]['tag_commission_rate'] = 0;
                    } else {
                        $result[$k2]['tag_commission_rate'] = dd_money_format($tag_commission_rate, 1) . '%';
                    }
                    $result[$k2]['tag_commission'] = dd_money_format($commission, 1);
                    $result[$k2]['tag_upgrade_money'] = $tag_upgrade_money;
                }
            }
            if (getcustom('product_presell')) {
                //商品预售
                $result[$k2] = \app\model\ShopProduct::product_presell($result[$k2], $shoppresell);
            }
            if(getcustom('gufeng_waimao_custom')) {
                $result[$k2]['countdown'] = \app\model\ShopProduct::getReachDays($result[$k2]['product_reach_days']);
            }
        }
        if (getcustom('shop_other_infor')) {
            if ($result) {
                foreach ($result as &$rv) {
                    //特别标识
                    $rv['is_soi'] = 1;
                    //联系系统名称
                    $rv['lx_name'] = $sysset['name'] ? $sysset['name'] : '';
                    //联系商家id
                    $rv['lx_bid']  = $rv['bid'];
                    //联系商家名称
                    $rv['lx_bname']  = '';
                    //联系电话
                    $rv['lx_tel']  = '';

                    $rv['merchant_name'] = '';
                    $rv['main_business'] = '';
                    //查询商家
                    if ($rv['bid'] > 0) {
                        $merchant_name =  Db::name('business')
                            ->where('id', $rv['bid'])
                            ->where('aid', $aid)
                            ->field('name,main_business,tel')
                            ->find();
                        if ($merchant_name) {
                            $rv['merchant_name'] = $merchant_name['name'];
                            $rv['main_business'] = $merchant_name['main_business'];

                            //联系商家名称
                            $rv['lx_bname']  = $merchant_name['name'] ? $merchant_name['name'] : '';
                            //联系电话
                            $rv['lx_tel']    = $merchant_name['tel'] ? $merchant_name['tel'] : '';
                        }
                    } else {
                        $rv['merchant_name'] = $sysset['name'];
                        $rv['main_business'] = $sysset['main_business'];
                        //联系电话
                        $rv['lx_tel']    = $sysset['tel'] ? $sysset['tel'] : '';
                    }
                }
                unset($rv);
            }
        }
        if (getcustom('product_field_buy')) {
            if ($result) {
                foreach ($result as &$rv) {
                    $rv['barcode'] = $rv['procode']; //编码
                    $rv['ggname']  = $rv['guige']; //规格名称
                    $rv['ggstock'] = 0; //库存
                    //查询规格信息
                    $guige =  Db::name('shop_guige')->where('proid', $rv['proid'])->where('aid', $aid)->order('id asc')->find();
                    if ($guige) {
                        //$rv['barcode'] = $guige['barcode'];//编码
                        //$rv['ggname']  = $guige['name'];//规格名称
                        $rv['ggstock']   = $guige['stock']; //库存
                    }
                }
                unset($rv);
            }
        }

        if (getcustom('product_show_price_fanwei', $aid)) {
            $shopset = getShopSet($aid);
            if ($shopset['product_show_price_fanwei'] == 1) {
                foreach ($result as &$dv) {
                    $gglist = Db::name('shop_guige')->where('aid', $aid)->where('proid', $dv['proid'])->select()->toArray();
                    if (count($gglist) > 1) {
                        $jgarr = [];
                        foreach ($gglist as $gek => $gev) {
                            if ($dv['lvprice'] == 1 && $gev['lvprice_data'] && $member) {
                                //会员价格
                                $lvprice_data = json_decode($gev['lvprice_data'], true);
                                foreach ($lvprice_data as $lid => $lv) {
                                    if ($member['levelid'] == $lid) {
                                        $jgarr[] = $lv;
                                    }
                                }
                            } else {
                                $jgarr[] = $gev['sell_price'];
                            }
                        }
                        $dv['min_price'] = min($jgarr);
                        $dv['max_price'] = max($jgarr);

                        if ($dv['min_price'] == 0 && $dv['max_price'] == 0) {
                            $dv['product_show_price_fanwei'] = 0;
                        } else if ($dv['min_price'] == $dv['max_price']) {
                            $dv['product_show_price_fanwei'] = $dv['min_price'];
                        } else {
                            $dv['sell_price'] = sprintf('%g', $dv['min_price']) . '-' . sprintf('%g', $dv['max_price']);
                        }
                    }
                }
                unset($dv);
            }
        }

        if (getcustom('product_show_costprice_fanwei', $aid)) {
            $shopset = getShopSet($aid);
            if ($shopset['product_show_costprice_fanwei'] == 1) {
                $costprice_levelids = explode(',', $shopset['costprice_levelids']);
                if (($member && in_array($member['levelid'], $costprice_levelids)) || in_array('-1', $costprice_levelids)) {
                    foreach ($result as &$dv) {
                        $dv['product_show_costprice_fanwei'] = 1;
                        //关闭划线市场价
                        //$dv['market_price'] = 0;

                        $gglist = Db::name('shop_guige')->where('aid', $aid)->where('proid', $dv['proid'])->select()->toArray();
                        if ($gglist) {
                            $jgarr = [];
                            foreach ($gglist as $gek => $gev) {
                                $jgarr[] = $gev['cost_price'];
                            }
                            $dv['min_price'] = min($jgarr);
                            $dv['max_price'] = max($jgarr);

                            if ($dv['min_price'] == 0 && $dv['max_price'] == 0) {
                                $dv['cost_price_fanwei'] = $dv['cost_price'];
                            } else if ($dv['min_price'] == $dv['max_price']) {
                                $dv['cost_price_fanwei'] = $dv['min_price'];
                            } else {
                                $dv['cost_price_fanwei'] = sprintf('%g', $dv['min_price']) . '-' . sprintf('%g', $dv['max_price']);
                            }
                        } else {
                            $dv['cost_price_fanwei'] = $dv['cost_price'];
                        }

                        if (is_null($dv['cost_price_fanwei'])) {
                            $dv['product_show_costprice_fanwei'] = 0;
                        }
                    }
                    unset($dv);
                }
            }
        }

        if (getcustom('product_show_marketprice', $aid)) {
            $shopset = getShopSet($aid);
            if ($shopset['product_show_marketprice'] == 0) {
                foreach ($result as &$dv) {
                    //关闭划线市场价
                    $dv['market_price'] = 0;
                }
                unset($dv);
            }
        }

        //无购买权限价格显示 定制
        if (getcustom('product_gettj_price_show') && $mid != -1 && needHideGettjPrice($aid)) {
            foreach ($result as $rk => $rv) {
                if (gettjNoBuyPermission($rv, $member)) {
                    gettjDealHidePrice($result[$rk], isset($rv['gettjtip']) ? $rv['gettjtip'] : '');
                }
            }
        }

        foreach ($result as &$item) {
            // 处理购买字段
            $this->formatBuyFields($item, $params);
        }

        return $result;
    }

    /**
     * 准备数据选项
     */
    private function prepareDataOptions($params)
    {
        // 获取需要的参数
        $aid = $this['aid'];
        $sysset = $this['sysset'];
        $areaBids = $this['areaBids'];
        $mendian_id = $this['mendian_id'];
        $platform = $this['platform'];
        $member = $this['member'];

        if ($params['showbname'] == '1' || $params['showbdistance'] == '1') {
            $bArr = Db::name('business')->where('aid', $aid)->column('id,name,logo,latitude,longitude', 'id');
            $bArr['0'] = ['id' => 0, 'name' => $sysset['name'], 'logo' => $sysset['logo'], 'latitude' => $sysset['latitude'], 'longitude' => $sysset['longitude']];
            $options['bArr'] = $bArr;
        }

        $pdwhere = [];
        $pdwhere[] = ['aid', '=', $aid];
        $options['inbackcids'] = false; //是否在$backcids内
        if (getcustom('yx_invite_cashback')) {
            //是否读取仅读取邀请返现商品
            $icback = intval($params['icback']);
            if ($icback == 1) {
                $res_icback = \app\custom\DesignerPageCustom::deal_icback($aid);
                $options['icback_all'] = $res_icback['icback_all'];
                $options['backcids'] = $res_icback['cids'];
                $options['proids'] = $res_icback['proids'];
            }
        }
        if ($areaBids) {
            $pdwhere[] = ['bid', 'in', $areaBids];
        }

        $nowtime = time();
        $nowhm = date('H:i');
        $pdwhere[] = Db::raw("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime) or (`status`=3 and ((start_hours<end_hours and start_hours<='$nowhm' and end_hours>='$nowhm') or (start_hours>=end_hours and (start_hours<='$nowhm' or end_hours>='$nowhm'))) )");

        //$pdwhere[] = ['ischecked', '=', 1];

        if (getcustom('product_bind_mendian')) {
            if ($mendian_id) {
                //当前门店或全部门店
                $pdwhere[] = Db::raw("find_in_set({$mendian_id},`bind_mendian_ids`) OR find_in_set('-1',`bind_mendian_ids`) OR ISNULL(bind_mendian_ids)");
            }
        }

        $options['price_tag'] = $options['cost_tag'] = '￥';
        $options['price_color'] = $options['cost_color'] = '';
        $options['show_sellprice'] = true;
        $options['show_cost'] = false;
        $options['hidecart']  = false;
        if (getcustom('product_cost_show') || getcustom('product_sellprice_show') || getcustom('product_list_nocart')) {
            $shopset = getShopSet($aid);
            if ($params['showprice'] == 0 || (isset($shopset['hide_sellprice']) && $shopset['hide_sellprice'] == 1)) {
                $options['show_sellprice'] = false;
            }
            if ($params['showcost'] == 1 && isset($shopset['hide_cost']) && $shopset['hide_sellprice'] == 0) {
                $options['show_cost'] = true;
            }
            if ($shopset['sellprice_name']) {
                $options['price_tag'] = $shopset['sellprice_name'];
            }
            if ($shopset['sellprice_color']) {
                $options['price_color'] = $shopset['sellprice_color'];
            }
            if ($shopset['cost_name']) {
                $options['cost_tag'] = $shopset['cost_name'];
            }
            if ($shopset['sellprice_color']) {
                $options['cost_color'] = $shopset['cost_color'];
            }
            if (getcustom('product_list_nocart') && $shopset['list_nocart_platform']) {
                $cartnoplatform = explode(',', $shopset['list_nocart_platform']);
                if (in_array($platform, $cartnoplatform)) {
                    $options['hidecart'] = true;
                }
            }
        }
        if (getcustom('product_promotion_tag')) {
            if (!$shopset) {
                $shopset = getShopSet($aid);
            }
        }
        //获取会员下一等级
        $nextlevelid = 0;
        $nextlevelname = '';
        if (getcustom('product_nextmemberlevel_price_show') && $member && $params['showprice'] == 3) {
            $nextlevelid = $member['levelid'];
            $nowlv = Db::name('member_level')->where('aid', $aid)->where('id', $member['levelid'])->find();
            $nextlevelname = $nowlv['name'];
            //等级列表
            $nextlv = Db::name('member_level')->where('aid', $aid)->where('sort', '>', $nowlv['sort'])->order('sort,id')->find();
            if ($nextlv) {
                $nextlevelid = $nextlv['id'];
                $nextlevelname = $nextlv['name'];
            }
        }
        $options['nextlevelid'] = $nextlevelid;
        $options['nextlevelname'] = $nextlevelname;

        if (getcustom('product_presell')) {
            //平台商品预售设置
            $options['shoppresell'] = getShopSet($aid,'presell');
        }

        // 存储条件
        $options['pdwhere'] = $pdwhere;

        return $options;
    }

    private function showgivescore($showtype = 0, $showgivescore1 = 0, $showgivescore2 = 0, $givescore = 0)
    {
        if (getcustom('shop_showgivescore')) {
            //处理展示赠送积分
            if ($showgivescore1 < 0) {
                $showgivescore1 = $givescore && $givescore >= 0 ? $givescore : 0;
            }
            if ($showgivescore2 < 0) {
                $showgivescore2 = $givescore && $givescore >= 0 ? $givescore : 0;
            }
            if ($showtype && $showtype >= 1) {
                //展示最小赠送积分
                if ($showtype == 1) {
                    if ($givescore < $showgivescore1) {
                        $showgivescore1 = $givescore;
                    }
                    //展示最大赠送积分
                } else if ($showtype == 2) {
                    if ($givescore > $showgivescore2) {
                        $showgivescore2 = $givescore;
                    }
                } else if ($showtype == 3) {
                    if ($givescore < $showgivescore1) {
                        $showgivescore1 = $givescore;
                    }
                    if ($givescore > $showgivescore2) {
                        $showgivescore2 = $givescore;
                    }
                }
            }
            return ['showgivescore1' => $showgivescore1, 'showgivescore2' => $showgivescore2];
        }
    }

    private function showgivescore2($showtype = 0, $showgivescore1 = 0, $showgivescore2 = 0)
    {
        if (getcustom('shop_showgivescore')) {
            $showgivescore = '';
            if ($showtype >= 1) {
                $showgivescore1 = dd_money_format($showgivescore1, 0);
                $showgivescore2 = dd_money_format($showgivescore2, 0);
                if ($showtype == 3 && $showgivescore1 >= 0 && $showgivescore2 >= 0) {
                    if ($showgivescore1 == $showgivescore2 && $showgivescore1 > 0) {
                        $showgivescore .= $showgivescore1;
                    } else if ($showgivescore1 != $showgivescore2) {
                        $showgivescore .= $showgivescore1 . '~' . $showgivescore2;
                    }
                } else if ($showtype == 1 && $showgivescore1 > 0) {
                    $showgivescore .= $showgivescore1;
                } else if ($showtype == 2 && $showgivescore2 > 0) {
                    $showgivescore .= $showgivescore2;
                }
            }
            return $showgivescore;
        }
    }

    /**
     * 格式化购买字段
     */
    private function formatBuyFields(&$item, $params)
    {
        if ($params['style'] != 2) {
            $item['buyFields'] = [];
        } else {
            $fields = [];
            if (getcustom('product_field_buy')) {
                if ($params['brand'] == 1 && !empty($item['brand'])) {
                    $fields[] = ['label' => '品牌', 'value' => $item['brand']];
                }
                if ($params['barcode'] == 1 && !empty($item['barcode'])) {
                    $fields[] = ['label' => '货号', 'value' => $item['barcode']];
                }
                if ($params['guige'] == 1 && !empty($item['ggname'])) {
                    $fields[] = ['label' => '规格', 'value' => $item['ggname']];
                }
                if ($params['unit'] == 1 && !empty($item['unit'])) {
                    $fields[] = ['label' => '单位', 'value' => $item['unit']];
                }
                if ($params['ggstock'] == 1) {
                    $fields[] = ['label' => '库存', 'value' => $item['ggstock']];
                }
                if ($params['valid_time'] == 1 && !empty($item['valid_time'])) {
                    $fields[] = ['label' => '有效期', 'value' => $item['valid_time']];
                }
                if ($params['remark'] == 1 && !empty($item['remark'])) {
                    $fields[] = ['label' => '备注', 'value' => $item['remark']];
                }
            }
            $item['buyFields'] = $fields;
        }
    }
}
