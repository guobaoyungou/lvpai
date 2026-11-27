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

class Wifiprint
{
    public static function areaPrint($aid,$bid,$orderid,$type='shop'){
        if(getcustom('shop_wifiprint_area',$aid)){
            $areaList = db('shop_wifiprint_area')
                ->where('aid', $aid)
                ->where('bid', $bid)
                ->where('status', 1)
                ->select()->toArray();
            if (!empty($areaList)) {
                $printNum = 0;
                $failmsg = '';
                foreach ($areaList as $area) {
                    $area_id = $area['id']??0;
                    $print_template_type = $area['print_template_type'];//0:全部商品 1:区域商品
                    $params = ['area_id' => $area_id,'print_template_type' => $print_template_type];
                    $res = \app\common\Wifiprint::print($aid,$type,$orderid,-1,-1,$bid,$type,-1,$params);
                    if ($res['status']) {
                        $printNum += ($res['printnum'] ?? 1);
                    } else {
                        $failmsg .= ($res['msg'] ? $res['msg'] : '打印失败').'；';
                    }
                }
                if($printNum == 0 && $failmsg){
                    return ['status' => 0,'msg' => '打印失败：'.rtrim($failmsg,'；')];
                }
                return [
                    'status' => 1,
                    'msg' => "成功打印".$printNum."张",
                   
                ];
            }
            $rs =  self::print($aid,$type,$orderid);
            return $rs;
        }
        //未开启区域打印时兜底走默认打印，避免返回 null
        return self::print($aid,$type,$orderid);
    }
    //打印小票 aid 模块 订单号
    /**
     * @param $aid
     * @param $type 订单类型 shop:商城
     * @param $orderid 订单id
     * @param int $autoprint 是否自动打印
     * @param int $machineType 打印机类型 0：小票打印机 1:标签打印机
     * @param int $bid
     * @param string $module 适用模块
     * @param string $brandType 打印机品牌 0:易联云 1:飞鹅 2：映美云
     * @param array $params 其他参数 如 'opttype'=>'collage_refund' 拼团退款操作
     * @return array
     */
    public static function print($aid,$type,$orderid,$autoprint=1,$machineType=-1,$bid=-1,$module='shop',$brandType=-1,$params = []){
        $order = db($type.'_order')->where('aid',$aid)->where('id',$orderid)->find();
        $failmsg = ''; //收集打印失败原因，便于前端暴露真实错误
        if($bid!=='' && $bid>-1){
            $bid = $bid;
        }else{
            $bid = $order['bid']??0;
        }
        if(getcustom('maidan_new',$aid)){
            if($type =='maidan_new')$type = 'maidan';
        }
        $where = [];
        $where[] = ['aid', '=', $aid];
        $where[] = ['status', '=', 1];
        if($autoprint == 1) {
            $where[] = ['autoprint', '=', $autoprint];
        }
        if(is_numeric($machineType) && $machineType>-1){
            $where[] = ['machine_type', '=', $machineType];
        }
        if(is_numeric($brandType) && $brandType>-1){
            $where[] = ['type', '=', $brandType];
        }
        if(getcustom('wifiprint_bind_user',$aid) && defined('uid') && uid>0){
            //该管理员绑定的打印机
            $print_ids = Db::name('wifiprint_user')->where('aid',$aid)->where('bid',$bid)->where('uid',uid)->column('print_id');
            if(empty($print_ids)) $print_ids = [];
            $print_ids[] = -1;//没有绑定打印机
            $where[] = ['id','in',$print_ids];
        }
        if(getcustom('restaurant_wifiprint_yingmeiyun',$aid)) {
            if(strpos($module, ',')!==false){
                $module = explode(',',$module);
                $where[] = ['module','in',$module];
            }else{
                $where[] = ['module','=',$module];
            }
        }
        if(getcustom('shop_wifiprint_area',$aid)){
            $area_id = $params['area_id'] ?? 0;
            if ($area_id > 0) {
                $printIds = db('shop_wifiprint_area')->where('aid',$aid)->where('id', $area_id)->column('print_ids');
                if (!empty($printIds)) {
                    $printIds_arr = implode(',',$printIds);
                    $where[] = ['id', 'in', $printIds_arr];
                }
            } 
            //查询打印的订单有没有绑定区域
            if(($params['print_template_type'] ?? 0)==1 && $type=='shop') {//区域商品
                $ogids = db('shop_order_goods')->alias('og')
                    ->join('shop_product p','p.id = og.proid')
                    ->where('og.aid',$aid)
                    ->where('og.orderid',$orderid)
                    ->where('p.wifiprint_area_id',$area_id)
                    ->column('og.id');
               if(!$ogids){
                   return ['status'=>1,'msg'=>'成功打印0张','printnum'=>0];
               }
            }
        }
        $machinelist = db('wifiprint_set')->where($where)->where('bid',$bid)->select()->toArray(); //打印机列表
        if(!$machinelist) return ['status'=>0,'msg'=>'没有配置小票打印机'];
        //if($type == 'shop' && $order['bid']!=0) return [];
        $order['formdata'] = \app\model\Freight::getformdata($order['id'],$type.'_order');

        if(getcustom('sys_print_set',$aid)){
            //记录今天打印了几次
            $nowtime = strtotime(date("Y-m-d",time()));
            $printdaynum        = 'print_day_ordernum'.$aid.$bid.$nowtime;
            $print_day_ordernum = '';
            if($order['printdaynum']){
                if($type == 'shop' || $type == 'cashier' || $type == 'maidan' || $type == 'scoreshop'){
                    $print_day_ordernum = $order['printdaynum'];
                }
            }else{
                $print_day_ordernum = cache($printdaynum);
                if(!$print_day_ordernum || empty($print_day_ordernum)){
                    cache($printdaynum,1);
                    $print_day_ordernum = 1;
                }
            }
            //打印状态次数
            $print_status = 0;
        }

        if($params && $params['opttype']){
            //如果操作类型是拼团退款，则把$type重置为collage_refund
            if($params['opttype'] == 'collage_refund'){
                $type = 'collage_refund';
            }
        }
        //查找配送方式
        $freight = [];
        if(isset($order['freight_id']) && $order['freight_id'] ){
            $freight = Db::name('freight')->where('aid',$order['aid'])->where('id',$order['freight_id'])->field('print_tag_switch,print_tag_minutes,print_tag_yuyue_text,print_tag_jishi_text')->find();
        }
        $printnum = 0;
        foreach($machinelist as $machine){
            if(isset($order['freight_type']) && $order['freight_type']==0){ //配送订单
                if($machine['print_ps']==0) continue;
                if(getcustom('wifiprint_print_ps_mendian',$aid)){
                    if($type == 'shop' && $order['uid']>1 && $machine['print_ps']==2){ //指定门店，根据管用员绑定门店
                        $user = Db::name('admin_user')->where('id',$order['uid'])->where('aid',$order['aid'])->field('id,groupid,mdid')->find();
                        if(!$user) continue;
                        $mdid = $user['mdid'];
                        if($user['groupid'] != 0){
                            $user_group = Db::name('admin_user_group')->where('id',$user['groupid'])->where('aid',$order['aid'])->field('mdid')->find();
                            if(!$user_group) continue;
                            $mdid = $user_group['mdid'];
                        }
                        if($mdid != 0){
                            $print_ps_mdids = !empty($machine['print_ps_mdids'])?explode(',',$machine['print_ps_mdids']):[];
                            if(!in_array($mdid,$print_ps_mdids)) continue;
                        }
                    }
                }
            } 
            if($type == 'maidan' &&  $machine['print_maidan']==0){ //买单订单
                continue;
            }
            if($type == 'cashier' &&  $machine['print_cashdesk']==0){ //收银台订单
                continue;
            }
            if($type == 'collage' &&  $machine['print_collage']==0) continue;
            if($type == 'lucky_collage' &&  $machine['print_lucky_collage']==0) continue;
            if($type == 'kanjia' &&  $machine['print_kanjia']==0) continue;
            if($type == 'seckill' &&  $machine['print_seckill']==0) continue;
            if($type == 'tuangou' &&  $machine['print_tuangou']==0) continue;
            if($type == 'scoreshop' &&  $machine['print_scoreshop']==0) continue;
            if($type == 'cycle' &&  $machine['print_cycle']==0) continue;
            if(getcustom('recharge_order_wifiprint',$aid)){
                if($type == 'recharge' &&  $machine['print_recharge']==0){ //充值订单
                    continue;
                }
            }
            if(getcustom('hexiao_auto_wifiprint',$aid)){
                if($params && $params['opttype'] =='hexiao'){
                    if(!$machine['print_hexiao'])  continue;
                }
            }
            //print_zt_type k8扫码，自提订单强制打印,不受自提订单设置控制
            if($params && $params['print_zt_type'] && $machine['print_zt_type']==0){
                $machine['print_zt_type'] = $params['print_zt_type'];
            }
            if(($order['freight_type'] ?? 0)==1 || ($order['freight_type'] ?? 0)==5){ //自提订单
                if($machine['print_zt_type']==0) continue;
                if($machine['print_zt_type']==2){ //指定门店
                    $mdids = explode(',',$machine['print_zt_mdid']);
                    if(!in_array($order['mdid'],$mdids)) continue;
                }
            }
            $num = 1;
            if(getcustom('sys_print_set',$aid)){
                //打印次数
                $num =  $machine['print_num']?$machine['print_num']:1;
            }
            if(getcustom('restaurant_wifiprint_yingmeiyun',$aid)){
                if(($order['product_type'] ?? 0)==2 && $machine['type']==2 && $machine['module']!='shop_weight'){
                    continue;
                }
            }
            for($i=0;$i<$num;$i++){
                $rs = [];//每轮先置空，避免沿用上一台机器的返回值
                if($machine['type']==0){
                    $tmpltype = 0;
                    if(getcustom('sys_print_set',$aid)){
                        //易联云小票自定义（暂没使用，使用的是底部自定义）
                        $tmpltype =  $machine['tmpltype']?$machine['tmpltype']:0;
                    }
                    if(getcustom('wifiprint_hidetel',$aid)){
                        //联系电话隐藏中间四位
                        if($machine['machine_type'] == 0 && $machine['print_hidetel'] && $order['tel'] && !empty($order['tel'])){
                            $order['tel'] = hidePhoneNumber($order['tel']);
                        }
                    }
                    if(!$tmpltype){
                        $content = '';
                        $consignee = '';//收货信息暂存，在小票底部输出
                        $content = "<MS>1,".$machine['voice']."</MS>";
                        if(getcustom('sys_print_set',$aid)){
                            if($print_day_ordernum && $machine['day_ordernum']){
                                $content .=  '<FB><center>#'.$print_day_ordernum."</center></FB>\r\r";
                            }
                        }
                        $content .= "<center>@@2 ** ".$machine['title']." **</center>\r\r";
                        if($params && $params['headtitle']){
                            $content .= "<center>".$params['headtitle']."</center>";
                        }
                        if($type=='shop_refund'){
                            $content .= "<center>申请退款</center>";
                            $order['refund_num'] = db('shop_refund_order_goods')->where('refund_orderid',$order['id'])->sum('refund_num');
                            $originalOrder = Db::name('shop_order')->where('aid',$order['aid'])->where('id',$order['orderid'])->find();
                            $order['num'] = db('shop_order_goods')->where('orderid',$order['orderid'])->sum('num');
                            $replaceField = ['num','freight_text','freight_time','linkman','tel','area','address','paytime','paytype','product_type','customer_id'];
                            foreach ($replaceField as $field){
                                $order[$field]  = $originalOrder[$field];
                            }
                        }else if($type=='collage_refund'){
                            $content .= "<center>申请退款</center>";
                            $order['refund_num'] = $order['num'];
                        }
                        if($type=='maidan'){
                            $content .= "订单标题：".$order['title']."\r";
                        }
                        //小票头部置顶：立即送达/预约标签 + 送达日期、时段（各占一行、居中放大）
                        $content .= self::getPrintHeadBlock($order,$freight,$type,$machine['type']);
                        $content .= "订单编号：".$order['ordernum']."\r";
                        if($type=='cashier' || $type=='maidan'){
                            //收银台无收货信息
                        }elseif($type=='yuyue' ){
                            if(getcustom('yuyue_order_wifiprint',$aid)){
                                $content .= "服务时间：".$order['yy_time']."\r";
                                $fwtype = $order['fwtype']==1?'到店服务':'上门服务';
                                $content .= "服务方式：".$fwtype."\r";
                                if($order['fwtype'] ==1){
                                    if($order['bid'] == 0){
                                        $bname = getAdminSet($order['aid'], 'name');
                                    }else{
                                        $bname = Db::name('business')->where('id',$order['bid'])->value('name');
                                    }
                                    $content .= "服务门店:" .$bname."\r";
                                }
                                $master_order = db('yuyue_worker_order')->field('worker_id,status')->where(['orderid'=>$order['id'],'ordernum'=>$order['ordernum']])->find();
                                if($master_order && $master_order['worker_id']){
                                    $master = db('yuyue_worker')->where(['id'=>$master_order['worker_id']])->find();
                                    if($master){
                                        $content .= "服务人员：" . $master['realname'] . "\r";
                                        $content .= "服务人员电话：" . $master['tel'] . "\r";
                                    } else{
                                        $content .= "服务人员：未接单\r";
                                    }
                                }else{
                                    $content .= "服务人员：未接单\r";
                                }
                                if($order['fwtype'] ==2){
                                    $content .= "服务地址:" . $order['area'] . " " . $order['address'] . "\r";
                                } 
                                
                                $content .= "客户姓名:<FS>".$order['linkman']."</FS>\r";
                                $content .= "联系电话:<FS>".$order['tel']."</FS>\r";
                                if($fwtype ==2){
                                    $content .= "服务地址:<FS>".$order['area']." ".$order['address']."</FS>\r";
                                }
                            }
                        }else{
                            $print_template_type = 0;//0全部商品时打印，默认 1：区域商品
                            if(getcustom('shop_wifiprint_area',$aid)){
                                if(($params['print_template_type'] ?? 0)){
                                    $print_template_type = $params['print_template_type'] ?? 0; 
                                }
                            }
                            //收货信息移至小票底部，区域打印（仅打印区域内商品）时不打印
                            $consignee = '';
                            if($print_template_type ==0){
                                $content .= self::getPrintFreight($order,$machine['type']);//配送方式/配送时间保留在小票顶部
                                $consignee = self::getPrintConsignee($order,$machine['type']);
                            }
                           
                        }
                        if($order['paytime']){
                            $content .= "付款时间：".date('Y-m-d H:i:s',$order['paytime'])."\r";
                        }
                        $content .= "付款方式：".$order['paytype']."\r";
                        $content .="--------------------------------\r";
                        if($type=='maidan'){ //买单没有商品信息
                            //买单没有商品信息
                        }elseif ($type=='cycle'){
                            $content .= "<table>";
                            $content .= "<tr><td>商品名称</td><td>数量</td><td>期数</td><td>总价</td></tr>";
                        }elseif($type=='shop' && isset($order['product_type']) && $order['product_type']==2){
                            //称重订单
                            $content .= "<table>";
                            $content .= "<tr><td>商品名称</td><td>单价</td><td>重量</td><td>总价</td></tr>";
                        }else{
                            $content .= "<table>";
                            $content .= "<tr><td>商品名称</td><td>数量</td><td>总价</td></tr>";
                        }
                        if($type == 'shop'){
                            $og_totalprice = 0;//打印的order_goods 总金额
                            $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                            foreach($ordergoods as $item){
                                if(getcustom('shop_product_jialiao',$aid)){
                                    if($item['jltitle']){
                                        $item['ggname'] = $item['ggname'].$item['jltitle'];
                                    }
                                }
                                $pro_field = 'print_name';
                                if(getcustom('shop_wifiprint_area',$aid)){
                                    $pro_field .=',wifiprint_area_id';
                                }
								$product = db($type.'_product')->field($pro_field)->where('id',$item['proid'])->find();
                                if(getcustom('shop_wifiprint_area',$aid)){
                                    if(($params['print_template_type'] ?? 0) == 1){//只打区域内商品
                                         if($product['wifiprint_area_id'] != ($params['area_id'] ?? 0)){ //当前商品绑定的区域是当前区域
                                             continue;
                                         }
                                    }
                                    $og_totalprice += $item['real_totalmoney'];
                                }
								$name = $product['print_name']?$product['print_name']:$item['name'];
                                if($type=='shop' && isset($order['product_type']) && $order['product_type']==2){
                                    $content .= "<tr><td><FB>".$name.'('.$item['ggname'].')'."</FB></td></tr>";
                                    $content .= "</tr><td></td><td>".$item['real_sell_price']."</td><td>".$item['real_total_weight']."</td><td>".$item['real_totalprice']."</td></tr>";
                                }else{
                                    $content .= "<tr><td><FB>".$name.'('.$item['ggname'].')'."</FB></td><td>".$item['num']."</td><td>".$item['totalprice']."</td></tr>";
                                }
                                if(getcustom('product_glass',$aid)){
                                    //打印追加：视力档案输出
                                    $grrowArr = \app\model\ShopOrder::getGlassRecordRow($item);
                                    if($grrowArr){
                                        $row1 = str_replace('</p>','',str_replace('<p>','',$grrowArr['row1']));
                                        $row2 = str_replace('</p>','',str_replace('<p>','',$grrowArr['row2']));
                                        $row3 = str_replace('</p>','',str_replace('<p>','',$grrowArr['row3']));
                                        $content .= "<tr><td colspan='3'>".$row1."</td></tr>";
                                        $content .= "<tr><td colspan='3'>".$row2."</td></tr>";
                                        $content .= "<tr><td colspan='3'>".$row3."</td></tr>";
                                    }
                                }
                            }
                        }elseif($type == 'cycle'){
                            $content .= "<tr><td><FB>".$order['proname'].'('.$order['ggname'].')'."</FB></td><td>".$order['num']."</td><td>".$order['qsnum']."</td><td>".dd_money_format($order['product_price'])."</td></tr>";
                        }elseif($type=='collage'){
                            $content .= "<tr><td><FB>".$order['proname'].'('.$order['ggname'].')'."</FB></td><td>".$order['num']."</td><td>".dd_money_format($order['product_price'])."</td></tr>";
                        }elseif($type=='lucky_collage'){
                            $content .= "<tr><td><FB>".$order['proname'].'('.$order['ggname'].')'."</FB></td><td>".$order['num']."</td><td>".dd_money_format($order['product_price'])."</td></tr>";
                        }elseif($type=='seckill'){
                            $content .= "<tr><td><FB>".$order['proname'].'('.$order['ggname'].')'."</FB></td><td>".$order['num']."</td><td>".dd_money_format($order['product_price'])."</td></tr>";
                        }elseif($type=='kanjia'){
                            $content .= "<tr><td>".$order['proname']."</td><td>1</td><td>".dd_money_format($order['product_price'])."</td></tr>";
                        }elseif($type=='tuangou'){
                            $content .= "<tr><td>".$order['proname']."</td><td>".$order['num']."</td><td>".dd_money_format($order['product_price'])."</td></tr>";
                        }elseif($type=='scoreshop'){

                            $ordergoods = db('scoreshop_order_goods')->where('orderid',$order['id'])->select()->toArray();
                            foreach($ordergoods as $item){
                                if($item['totalmoney'] > 0 && $item['totalscore'] > 0){
                                    $price = floatval($item['totalmoney'])."元+".floatval($item['totalscore']).t('积分',$aid);
                                }elseif($item['totalmoney'] > 0){
                                    $price = floatval($item['totalmoney'])."元";
                                }else{
                                    $price =floatval( $item['totalscore']).t('积分',$aid);
                                }
                                $content .= "<tr><td><FB>".$item['name']."</FB></td></tr>";
                                $content .="<tr><td></td><td>".$item['num']." </td><td>".$price."</td></tr>";
                            }
                        }elseif($type == 'shop_refund'){
                            $ordergoods = db($type.'_order_goods')->where('refund_orderid',$order['id'])->select()->toArray();
                            foreach($ordergoods as $item){
                                $content .= "<tr><td><FB>".$item['name']."(".$item['ggname'].")</FB></td><td>".$item['refund_num']." </td><td>".$item['refund_money']."</td></tr>";
                            }
                        }elseif($type=='cashier'){
                            $ordergoods = db('cashier_order_goods')->where('orderid',$order['id'])->select()->toArray();
                            foreach($ordergoods as $item){
                                $content .= "<tr><td><FB>".$item['proname'].'('.$item['ggname'].')'."</FB></td><td>".$item['num']."</td><td>".$item['totalprice']."</td></tr>";
                            }
                            $order['message'] = $order['remark'];
                        } elseif($type=='yuyue' ){
                            if(getcustom('yuyue_order_wifiprint',$aid)){
                                $content .= "<tr><td><FB>".$order['proname'].'('.$order['ggname'].')'."</FB></td><td>".$order['num']."</td><td>".$order['totalprice']."</td></tr>";
                            }
                        }elseif($type == 'collage_refund'){
                            $content .= "<tr><td><FB>".$order['proname']."(".$order['ggname'].")</FB></td>\r\n";
                            $content .=  "               <td>".$order['num']." </td><td>".$order['refund_money']."</td></tr>";
                        }
                        if($type=='maidan'){ //买单没有商品信息
                            //买单没有商品信息
                        }else{
                            $content .= "</table>";//表格行自带换行，不再补空行
                        }
                       
                        $print_template_type = 0;//0全部商品时打印，默认 1：区域商品
                        if(getcustom('shop_wifiprint_area',$aid)){
                            $print_template_type = $params['print_template_type'] ?? 0;
                        }
                        //金额明细：参考后台订单详情，统一左对齐
                        $content .= self::getPrintAmount($order,$type,"\r",$og_totalprice ?? 0,$print_template_type);
                        if($type=='cashier' && $order['remark']){
                            $content .= "<FS>备注：".$order['remark']."</FS>\r";
                        }
                        if($order['formdata']) {
                            foreach ($order['formdata'] as $formdata) {
                                if($formdata[2] != 'upload') {
                                    if($formdata[0] == '备注') {
                                        $content .= $formdata[0]."：<FS>".$formdata[1]."</FS>\r\r";
                                    } else {
                                        $content .= $formdata[0]."：<FS>".$formdata[1]."</FS>\r";
                                    }
                                }
                            }
                        }
                        if(getcustom('wifiprint_zthexiaoqr',$aid)){
                            //到店自提打印二维码
                            if($machine['machine_type'] == 0 && $order['freight_type']==1 && $machine['print_zthexiaoqr'] && $order['hexiao_code'] && !empty($order['hexiao_code'])){
                                //获取核销码
                                $hexiao_qr = gethexiaoqr($aid,$type,$order['hexiao_code']);
                                $content .= "\r<center><QR>".$hexiao_qr."</QR></center>";
                            }
                        }
                        $content .= $consignee;//收货信息在小票底部输出
                        if(getcustom('sys_print_set',$aid)){
                            //易联云小票底部自定义
                            $boot_custom =  $machine['boot_custom']?$machine['boot_custom']:0;
                            if($boot_custom){
                                $deal_content = \app\custom\WifiprintCustom::deal_content($type,$order,$machine,$print_day_ordernum,2);
                                if($deal_content && $deal_content['status'] == 1){
                                    $content .= "\r\r".$deal_content['data'];
                                }
                            }
                        }
                        if(getcustom('shop_peisong_wifiprint_tmpl',$aid)){   
                            //开启商城标签，且不是自提订单
                            if($type== 'shop' && $machine['shop_tmpltype'] ==1 && $order['freight_type']!=1){
                               $content =  self::shopPeisongTmpl($type,$machine,$order);
                            }
                        }
                        if(getcustom('recharge_order_wifiprint',$aid)){
                            if($type =='recharge' && $params['opttype'] =='recharge'){
                                $content= self::getRechargeContent($order,$machine['type']);
                            }
                        }
                        if(getcustom('member_recharge_detail_refund',$aid)){
                            //退款打印
                            if($type =='recharge' && $params['opttype'] =='recharge_refund'){
                                $content= self::getRechargeRefundContent($order,$machine['type'],$params['un']);
                            }
                        }
                        $content .= "\r\r";
                        if(!empty($content)){
                            $rs = self::yilianyun_print($machine['client_id'],$machine['client_secret'],$machine['access_token'],$machine['machine_code'],$machine['msign'],$content);
                            if($rs['status'] ==0){
                                $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'易联云',$rs);
                                continue;
                            }
                            $printnum++;
                        }
                    }else{
                        if(getcustom('sys_print_set',$aid)){
                            //易联云小票自定义
                            $deal_content = \app\custom\WifiprintCustom::deal_content($type,$order,$machine,$print_day_ordernum,1);
                            if($deal_content && $deal_content['status'] == 1){
                                $content = $deal_content['data'];

                                //易联云小票底部自定义
                                $boot_custom =  $machine['boot_custom']?$machine['boot_custom']:0;
                                if($boot_custom){
                                    $deal_content = \app\custom\WifiprintCustom::deal_content($type,$order,$machine,$print_day_ordernum,2);
                                    if($deal_content && $deal_content['status'] == 1){
                                        $content .= "\r\r".$deal_content['data'];
                                    }
                                }

                                $content .= "\r\r";
                                $rs = self::yilianyun_print($machine['client_id'],$machine['client_secret'],$machine['access_token'],$machine['machine_code'],$machine['msign'],$content);
                                if($rs['status'] ==0){
                                    $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'易联云',$rs);
                                    continue;
                                }
                                $printnum++;
                            }else{
                                continue;
                            }
                        }
                    }
                }
                elseif($machine['type']==1 || $machine['type']==3 || $machine['type']==4){
                    //machine_type 0小票打印机   1:machine_type
                    if($machine['machine_type']==1){ //标签打印机
                        if($machine['type']==3){
                            continue;//大趋打印机无标签
                        }
                        if($type == 'shop'){
                            $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                            $count = count($ordergoods);
                            $showType = 'shop';
                            //称重商品打印
                            if(getcustom('product_weight',$aid) && ($order['product_type'] ?? 0)==2){
                                $showType = 'weightShop';
                                if($order['customer_id']>0){
                                    $customer = Db::name('sh_customer')->where('id',$order['customer_id'])->find();
                                    $pcustomer = [];
                                    if($customer['pid']>0){
                                        $pcustomer = Db::name('sh_customer')->where('id',$customer['pid'])->find();
                                    }
                                }elseif($order['mid']>0){
                                    $member = Db::name('member')->where('aid',$aid)->where('id',$order['mid'])->find();
                                }
                                $count = count($ordergoods);
                                foreach ($ordergoods as $k=>$item){
                                   // [只打印已发货的有效订单]
                                    if(in_array($item['status'],[0,1,4])){
                                        continue;
                                    }
                                    $content = '';
                                    $content.= '<TEXT x="5" y="20" font="12" w="1" h="1" r="0">#'.$order['ordernum'].'('.($k+1).'/'.$count.')</TEXT>';
                                    $height = 20;
                                    $stepLen = 30;
                                    if($order['customer_id']>0){
                                        if($pcustomer){
                                            $height = $height+$stepLen;
                                            //$content.= '<B x="9" y="'.$height.'">客户：'.$pcustomer['name'].'</B>';
                                            $content.= '<TEXT x="5" y="'.$height.'" font="12" w="2" h="2" r="0">'.$pcustomer['name'].'</TEXT>';
                                        }
                                        if($customer){
                                            $height = $height+2*$stepLen;
                                            $customerName = $customer['name'].($customer['number']?'('.$customer['number'].')':'');
                                            $content.= '<TEXT x="5" y="'.$height.'" font="12" w="2" h="2" r="0">'.$customerName.'</TEXT>';
                                        }
                                    }else if($order['mid']>0){
                                        $height = $height+$stepLen;
                                        $content.= '<TEXT x="5" y="'.$height.'" font="12" w="2" h="2" r="0">客户：'.$member['nickname'].'</TEXT>';
                                    }

                                    $height = $height + 2*$stepLen;
                                    $content .= '<TEXT x="5" y="'.$height.'" font="12" w="2" h="2" r="0">'.$item['name'].$item['ggname'].'</TEXT>';
                                    $height = $height + $stepLen*2;
                                    /*$content .= '<TEXT x="9" y="'.$height.'" font="12" w="1" h="1" r="0">'.$item['real_sell_price'].'元/斤,'.round($item['real_total_weight']/500,2).'斤,￥'.$item['real_totalprice'].'</TEXT>';*/
                                    $content .= '<TEXT x="5" y="'.$height.'" font="12" w="1" h="1" r="0">购买数量：'.$item['num'].'  ，  分拣重量：'.round($item['real_total_weight']/500,2).'斤</TEXT>';
                                    $height = $height + $stepLen;
                                    $content .= '<TEXT x="5" y="'.$height.'" font="12" w="2" h="2" r="0">'.$item['remark'].'</TEXT>';
                                    if($machine['type']==1){
                                        $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                                    }else if($machine['type']==4){
                                        $voice = 1;//默认静音
                                        if($order['status'] == 1){
                                            $voice = 2;//来单播报
                                        }
                                        $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                                    }
                                    if(($rs['status'] ?? 0) == 1){
                                        $printnum++;
                                    }else{
                                        $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                                    }
                                }

                            }
                            if($showType=='shop'){
                                foreach($ordergoods as $k=>$item){
                                    $pro_field = 'print_name';
                                    if(getcustom('shop_wifiprint_area',$aid)){
                                        $pro_field .=',wifiprint_area_id';
                                    }
									$product = db($showType.'_product')->field($pro_field)->where('id',$item['proid'])->find();
                                    if(getcustom('shop_wifiprint_area',$aid)){
                                        if(($params['print_template_type'] ?? 0) == 1){//只打区域内商品
                                            if($product['wifiprint_area_id'] != ($params['area_id'] ?? 0)){ //当前商品绑定的区域是当前区域
                                                continue;
                                            }
                                        }
                                    }
									$name = $product['print_name']?$product['print_name']:$item['name'];
                                    $content = '';
                                    $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].' '.($k+1).'/'.$count.'</TEXT>';
                                    $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$name.'</TEXT>';
                                    $content .= '<TEXT x="9" y="70" font="12" w="1" h="1" r="0">'.$item['ggname'] .' × '.$item['num'].'  共'.$item['totalprice'].'元</TEXT>';
                                    $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">配送方式:'.$order['freight_text'].'</TEXT>';
                                    $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">收货人:'.$order['linkman'] .'('.$order['tel'].')</TEXT>';
                                    $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">'.$order['area'].'</TEXT>';
                                    $content .= '<TEXT x="9" y="180" font="12" w="1" h="1" r="0">'.$order['address'].'</TEXT>';
                                    $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">实付金额：'.$order['totalprice'].'</TEXT>';

                                    if($machine['print_qrcode'] == 1){
                                        if($machine['type']==1){
                                            if($item['barcode']){
                                                $content .= '<QR x="270"  y="210"  e="L"  w="5">'.$item['barcode'].'</QR>';
                                            }elseif($item['procode']){
                                                $content .= '<QR x="270"  y="210"  e="L"  w="5">'.$item['procode'].'</QR>';
                                            }
                                        }else if($machine['type']==4){
                                            if($item['barcode']){
                                                $content .= '<QRC x="270"  y="210"  e="L"  w="5">'.$item['barcode'].'</QRC>';
                                            }elseif($item['procode']){
                                                $content .= '<QRC x="270"  y="210"  e="L"  w="5">'.$item['procode'].'</QRC>';
                                            }
                                        }
                                    }
                                    if(getcustom('print_label_barcode',$aid)){
                                        if($machine['print_barcode'] == 1){
                                            if($machine['print_qrcode']){
                                                if($item['barcode']){
                                                    $content .= '<BC128 x="9" y="320" s="1" r="0" n="2" w="4">'.$item['barcode'].'</BC128>';
                                                }elseif($item['procode']){
                                                    $content .= '<BC128 x="9" y="320" s="1" r="0" n="2" w="4">'.$item['procode'].'</BC128>';
                                                }
                                            }else{
                                                if($item['barcode']){
                                                    $content .= '<BC128 x="9" y="240" s="1" r="0" n="2" w="4">'.$item['barcode'].'</BC128>';
                                                }elseif($item['procode']){
                                                    $content .= '<BC128 x="9" y="240" s="1" r="0" n="2" w="4">'.$item['procode'].'</BC128>';
                                                }
                                            }
                                        }
                                    }
                                    if($machine['type']==1){
                                        $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                                    }else if($machine['type']==4){
                                        $voice = 1;//默认静音
                                        if($order['status'] == 1){
                                            $voice = 2;//来单播报
                                        }
                                        $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                                    }
                                    if(($rs['status'] ?? 0) == 1){
                                        $printnum++;
                                    }else{
                                        $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                                    }
                                }
                            }
                        }elseif($type=='collage'){
                            $content = '';
                            $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].' 1/1</TEXT>';
                            $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$order['proname'].'</TEXT>';
                            $content .= '<TEXT x="9" y="70" font="12" w="1" h="1" r="0">    × '.$order['num'].'  共'.$order['totalprice'].'元</TEXT>';
                            $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">配送方式:'.$order['freight_text'].'</TEXT>';
                            $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">收货人:'.$order['linkman'] .'('.$order['tel'].')</TEXT>';
                            $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">'.$order['area'].'</TEXT>';
                            $content .= '<TEXT x="9" y="180" font="12" w="1" h="1" r="0">'.$order['address'].'</TEXT>';
                            $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">实付金额：'.$order['totalprice'].'</TEXT>';
                            if($machine['type']==1){
                                $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                            }else if($machine['type']==4){
                                $voice = 1;//默认静音
                                if($order['status'] == 1){
                                    $voice = 2;//来单播报
                                }
                                $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                            }
                            if(($rs['status'] ?? 0) == 1){
                                $printnum++;
                            }else{
                                $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                            }
                        }elseif($type=='lucky_collage'){
                            $content = '';
                            $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].' 1/1</TEXT>';
                            $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$order['proname'].'</TEXT>';
                            $content .= '<TEXT x="9" y="70" font="12" w="1" h="1" r="0">    × '.$order['num'].'  共'.$order['totalprice'].'元</TEXT>';
                            $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">配送方式:'.$order['freight_text'].'</TEXT>';
                            $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">收货人:'.$order['linkman'] .'('.$order['tel'].')</TEXT>';
                            $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">'.$order['area'].'</TEXT>';
                            $content .= '<TEXT x="9" y="180" font="12" w="1" h="1" r="0">'.$order['address'].'</TEXT>';
                            $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">实付金额：'.$order['totalprice'].'</TEXT>';
                            if($machine['type']==1){
                                $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                            }else if($machine['type']==4){
                                $voice = 1;//默认静音
                                if($order['status'] == 1){
                                    $voice = 2;//来单播报
                                }
                                $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                            }
                            if(($rs['status'] ?? 0) == 1){
                                $printnum++;
                            }else{
                                $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                            }
                        }elseif($type=='seckill'){
                            $content = '';
                            $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].' 1/1</TEXT>';
                            $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$order['proname'].'</TEXT>';
                            $content .= '<TEXT x="9" y="70" font="12" w="1" h="1" r="0">    × '.$order['num'].'  共'.$order['totalprice'].'元</TEXT>';
                            $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">配送方式:'.$order['freight_text'].'</TEXT>';
                            $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">收货人:'.$order['linkman'] .'('.$order['tel'].')</TEXT>';
                            $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">'.$order['area'].'</TEXT>';
                            $content .= '<TEXT x="9" y="180" font="12" w="1" h="1" r="0">'.$order['address'].'</TEXT>';
                            $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">实付金额：'.$order['totalprice'].'</TEXT>';
                            if($machine['type']==1){
                                $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                            }else if($machine['type']==4){

                                $voice = 1;//默认静音
                                if($order['status'] == 1){
                                    $voice = 2;//来单播报
                                }
                                $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                            }
                            if(($rs['status'] ?? 0) == 1){
                                $printnum++;
                            }else{
                                $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                            }
                        }elseif($type=='kanjia'){
                            $content = '';
                            $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].' 1/1</TEXT>';
                            $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$order['proname'].'</TEXT>';
                            $content .= '<TEXT x="9" y="70" font="12" w="1" h="1" r="0">    × 1  共'.$order['totalprice'].'元</TEXT>';
                            $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">配送方式:'.$order['freight_text'].'</TEXT>';
                            $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">收货人:'.$order['linkman'] .'('.$order['tel'].')</TEXT>';
                            $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">'.$order['area'].'</TEXT>';
                            $content .= '<TEXT x="9" y="180" font="12" w="1" h="1" r="0">'.$order['address'].'</TEXT>';
                            $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">实付金额：'.$order['totalprice'].'</TEXT>';
                            if($machine['type']==1){
                                $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                            }else if($machine['type']==4){
                                $voice = 1;//默认静音
                                if($order['status'] == 1){
                                    $voice = 2;//来单播报
                                }
                                $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                            }
                            if(($rs['status'] ?? 0) == 1){
                                $printnum++;
                            }else{
                                $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                            }
                        }elseif($type=='tuangou'){
                            $content = '';
                            $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].' 1/1</TEXT>';
                            $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$order['proname'].'</TEXT>';
                            $content .= '<TEXT x="9" y="70" font="12" w="1" h="1" r="0">    × '.$order['num'].'  共'.$order['totalprice'].'元</TEXT>';
                            $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">配送方式:'.$order['freight_text'].'</TEXT>';
                            $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">收货人:'.$order['linkman'] .'('.$order['tel'].')</TEXT>';
                            $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">'.$order['area'].'</TEXT>';
                            $content .= '<TEXT x="9" y="180" font="12" w="1" h="1" r="0">'.$order['address'].'</TEXT>';
                            $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">实付金额：'.$order['totalprice'].'</TEXT>';
                            if($machine['type']==1){
                                $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                            }else if($machine['type']==4){
                                $voice = 1;//默认静音
                                if($order['status'] == 1){
                                    $voice = 2;//来单播报
                                }
                                $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                            }
                            if(($rs['status'] ?? 0) == 1){
                                $printnum++;
                            }else{
                                $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                            }
                        }elseif($type=='scoreshop'){
                            $content = '';
                            $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].' 1/1</TEXT>';
                            $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$order['proname'].'</TEXT>';

                            if($order['totalprice'] > 0 && $order['score_price'] > 0){
                                $price = $order['totalprice']."元+".$order['score_price'].t('积分',$aid);
                            }elseif($order['totalprice'] > 0){
                                $price = $order['totalprice']."元";
                            }else{
                                $price = $order['score_price'].t('积分',$aid);
                            }
                            $content .= '<TEXT x="9" y="70" font="12" w="1" h="1" r="0"> ×'.$order['num'].' 共'.$price.'</TEXT>';
                            $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">配送方式:'.$order['freight_text'].'</TEXT>';
                            $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">收货人:'.$order['linkman'] .'('.$order['tel'].')</TEXT>';
                            $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">'.$order['area'].'</TEXT>';
                            $content .= '<TEXT x="9" y="180" font="12" w="1" h="1" r="0">'.$order['address'].'</TEXT>';
                            $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">实付金额：'.$order['totalprice'].'</TEXT>';
                            if($machine['type']==1){
                                $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                            }else if($machine['type']==4){
                                $voice = 1;//默认静音
                                if($order['status'] == 1){
                                    $voice = 2;//来单播报
                                }
                                $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                            }
                            if(($rs['status'] ?? 0) == 1){
                                $printnum++;
                            }else{
                                $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                            }
                        }elseif($type == 'cashier'){
                            $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                            $count = count($ordergoods);
                            foreach($ordergoods as $k=>$item){
                                $content = '';
                                $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].' '.($k+1).'/'.$count.'</TEXT>';
                                $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$item['proname'].'</TEXT>';
                                $content .= '<TEXT x="9" y="70" font="12" w="1" h="1" r="0">'.$item['ggname'] .' × '.$item['num'].'  共'.$item['totalprice'].'元</TEXT>';
                                $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">优惠券抵扣:'.$order['coupon_money'].'</TEXT>';
                                $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">会员折扣:'.$order['leveldk_money'].'</TEXT>';
                                $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">积分抵扣:'.$order['scoredk_money'].'</TEXT>';
                                $content .= '<TEXT x="9" y="180" font="12" w="1" h="1" r="0">抹零金额:'.$order['moling_money'].'</TEXT>';
                                $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">订单总价：'.$order['pre_totalprice'].'</TEXT>';
                                $content .= '<TEXT x="9" y="240" font="12" w="1" h="1" r="0">实付金额：'.$order['totalprice'].'</TEXT>';
                                if($machine['type']==1){
                                    $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                                }else if($machine['type']==4){
                                    $voice = 1;//默认静音
                                    if($order['status'] == 1){
                                        $voice = 2;//来单播报
                                    }
                                    $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                                }
                                if(($rs['status'] ?? 0) == 1){
                                    $printnum++;
                                }else{
                                    $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                                }
                            }
                        }elseif($type == 'maidan'){
                            $content = '';
                            $content .= '<TEXT x="9" y="5" font="12" w="1" h="1" r="0">#'.$order['ordernum'].'</TEXT>';
                            $content .= '<TEXT x="9" y="40" font="12" w="1" h="1" r="0">'.$order['title'].'</TEXT>';
                            $content .= '<TEXT x="9" y="100" font="12" w="1" h="1" r="0">优惠券抵扣:'.$order['couponmoney'].'</TEXT>';
                            $content .= '<TEXT x="9" y="130" font="12" w="1" h="1" r="0">会员折扣:'.$order['disprice'].'</TEXT>';
                            $content .= '<TEXT x="9" y="155" font="12" w="1" h="1" r="0">积分抵扣:'.$order['scoredk'].'</TEXT>';
                            $content .= '<TEXT x="9" y="210" font="12" w="1" h="1" r="0">订单总价：'.$order['money'].'</TEXT>';
                            $content .= '<TEXT x="9" y="240" font="12" w="1" h="1" r="0">实付金额：'.$order['paymoney'].'</TEXT>';
                            if($machine['type']==1){
                                $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,1);
                            }else if($machine['type']==4){
                                $voice = 1;//默认静音
                                if($order['status'] == 1){
                                    $voice = 2;//来单播报
                                }
                                $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                            }
                            if(($rs['status'] ?? 0) == 1){
                                $printnum++;
                            }else{
                                $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'标签机',$rs);
                            }
                        }
                    }else{
                        $otherRemark = '';
                        if(getcustom('wifiprint_hidetel',$aid)){
                            //联系电话隐藏中间四位
                            if($machine['machine_type'] == 0 && $machine['print_hidetel'] && $order['tel'] && !empty($order['tel'])){
                                $order['tel'] = hidePhoneNumber($order['tel']);
                            }
                        }
                        //自定义模板
                        if($machine['tmpltype']==1){
                            if($type == 'shop'){
                                $ordergoods = db('shop_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                $order['num'] = db('shop_order_goods')->where('orderid',$order['id'])->sum('num');
                            }elseif($type=='scoreshop'){
                                $ordergoods = db('scoreshop_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                $order['num'] = db('scoreshop_order_goods')->where('orderid',$order['id'])->sum('num');
                                if($order['totalprice'] > 0 && $order['score_price'] > 0){
                                    $order['totalprice'] = $order['totalprice']."元 + ".$order['score_price'].t('积分',$aid);
                                }elseif($order['totalprice'] > 0){
                                    $order['totalprice'] = $order['totalprice']."元";
                                }else{
                                    $order['totalprice'] = $order['score_price'].t('积分',$aid);
                                }
                            }elseif($type=='shop_refund'){
                                $ordergoods = db('shop_refund_order_goods')->where('refund_orderid',$order['id'])->field('*,refund_num as num,refund_money as totalprice')->select()->toArray();
                                $order['refund_num'] = db('shop_refund_order_goods')->where('refund_orderid',$order['id'])->sum('refund_num');
                                $originalOrder = Db::name('shop_order')->where('aid',$order['aid'])->where('id',$order['orderid'])->find();
                                $originalOrder['num'] = db('shop_order_goods')->where('orderid',$order['orderid'])->sum('num');
                                $order['product_type'] = $originalOrder['product_type'];
                                $order['customer_id'] = $originalOrder['customer_id']??0;
                                $otherRemark = '申请退款';
                            }elseif($type == 'cashier'){
                                $ordergoods = db('cashier_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                $order['num'] = db('cashier_order_goods')->where('orderid',$order['id'])->sum('num');
                            }elseif($type=='collage_refund'){
                                $order['refund_num'] = $order['num'];
                                $otherRemark         = '申请退款';
                            }else{
                                $ordergoods = [['name'=>$order['proname'],'ggname'=>$order['ggname'],'num'=>$order['num'],'totalprice'=>$order['product_price']]];
                            }

                            $message = '';
                            if(isset($order['formdata']) && $order['formdata']) {
                                foreach ($order['formdata'] as $formdata) {
                                    if($formdata[2] != 'upload') {
                                        if($formdata[0] == '备注') {
                                            $message = $formdata[1];
                                        }
                                    }
                                }
                            }

                            $tmplcontent = $machine['tmplcontent'];
                            if(strpos($tmplcontent,'<PLOOP>')!==false){
                                $tmplcontentArr = explode('<PLOOP>',$tmplcontent);
                                $tmplcontent1 = $tmplcontentArr[0];
                                $tmplcontentArr = explode('</PLOOP>',$tmplcontentArr[1]);
                                $tmplcontent2 = $tmplcontentArr[0];
                                $tmplcontent3 = $tmplcontentArr[1];
                            }else{
                                $tmplcontent1 = $tmplcontent;
                                $tmplcontent2 = '';
                                $tmplcontent3 = '';
                            }
                            if($type=='maidan'){
                                $textReplaceArr = [
                                    '[订单号]'=>$order['ordernum'],
                                    '[付款时间]'=>date('Y-m-d H:i:s',$order['paytime']),
                                    '[付款方式]'=>$order['paytype'],
                                    '[价格]'=>$order['money'],
                                    '[实付金额]'=>$order['paymoney'],
                                    '[备注]'=>$message,
                                ];
                            }elseif ($type=='shop' && isset($order['product_type']) && $order['product_type']==2){
                                //称重商品
                                if(getcustom('product_weight',$aid)){
                                    $customer = Db::name('sh_customer')->where('id',$order['customer_id'])->find();
                                    $customer_name = $customer?$customer['name']:'';
                                    if($customer['pid']){
                                        $pcustomer_name =  Db::name('sh_customer')->where('id',$customer['pid'])->value('name');
                                        if($pcustomer_name) $customer_name = $pcustomer_name.' '.$customer_name;
                                    }
                                    $textReplaceArr = [
                                        '[订单号]'=>$order['ordernum'],
                                        '[客户]'=>$customer_name,
                                        '[配送方式]'=>$order['freight_text'],
                                        '[收货人]'=>$order['linkman'],
                                        '[联系电话]'=>$order['tel'],
                                        '[收货地址]'=>$order['address'],
                                        '[付款方式]'=>$order['paytype'],
                                        '[商品名称]'=>$order['title'],
                                        '[实付金额]'=>$order['totalprice'],
                                        '[备注]'=>$message,
                                    ];
                                }
                            }elseif($type=='yuyue' ){
                                if(getcustom('yuyue_order_wifiprint',$aid)) {
                                    $fwtype = $order['fwtype'] == 1 ? '到店服务' : '上门服务';
                                    $textReplaceArr = [
                                        '[订单号]' => $order['ordernum'],
                                        '[服务时间]' => $order['yy_time'],
                                        '[服务方式]' => $fwtype,
                                        '[客户姓名]' => $order['linkman'],
                                        '[联系电话]' => $order['tel'],
                                        '[服务地址]' => $order['area'] . " " . $order['address'],
                                        '[付款时间]' => date('Y-m-d H:i:s', $order['paytime']),
                                        '[付款方式]' => $order['paytype'],
                                        '[商品名称]' => $order['title'],
                                        '[数量]' => $order['num'],
                                        '[价格]' => $order['product_price'],
                                        '[实付金额]' => $order['totalprice'],
                                        '[备注]' => $message,
                                    ];
                                }
                            }elseif ($type=='shop_refund'){
                                $textReplaceArr = [
                                    '[订单号]'=>$originalOrder['ordernum'],
                                    '[配送方式]'=>$originalOrder['freight_text'],
                                    '[配送时间]'=>$originalOrder['freight_time'],
                                    '[收货人]'=>$originalOrder['linkman'],
                                    '[联系电话]'=>$originalOrder['tel'],
                                    '[收货地址]'=>$originalOrder['area']." ".$originalOrder['address'],
                                    '[付款时间]'=>date('Y-m-d H:i:s',$originalOrder['paytime']),
                                    '[付款方式]'=>$originalOrder['paytype'],
                                    '[商品名称]'=>$originalOrder['title'],
                                    '[数量]'=>$originalOrder['num'],
                                    '[退款数量]'=>$order['refund_num'],
                                    '[价格]'=>$originalOrder['product_price'],
                                    '[实付金额]'=>$originalOrder['totalprice'],
                                    '[退款金额]'=>$order['refund_money'],
                                    '[备注]'=>$message,
                                    '[其他备注]'=>$otherRemark,
                                ];
                            }elseif($type=='collage_refund'){
                                $textReplaceArr = [
                                    '[订单号]'=>$order['ordernum'],
                                    '[配送方式]'=>$order['freight_text'],
                                    '[配送时间]'=>$order['freight_time'],
                                    '[收货人]'=>$order['linkman'],
                                    '[联系电话]'=>$order['tel'],
                                    '[收货地址]'=>$order['area']." ".$order['address'],
                                    '[付款时间]'=>date('Y-m-d H:i:s',$order['paytime']),
                                    '[付款方式]'=>$order['paytype'],
                                    '[商品名称]'=>$order['title'],
                                    '[数量]'=>$order['num'],
                                    '[退款数量]'=>$order['num'],
                                    '[价格]'=>$order['product_price'],
                                    '[实付金额]'=>$order['totalprice'],
                                    '[退款金额]'=>$order['refund_money'],
                                    '[备注]'=>$message,
                                    '[其他备注]'=>$otherRemark,
                                ];
                            }else{
                                $tag_content = '';
                                if(!in_array($type,['cashier','maidan','yuyue'])){
                                    if($freight && $freight['print_tag_switch'] && $order['freight_type'] ==2){
                                        $tag_content= self::getPrintTag($order,$freight);
                                    }
                                }
                                $totalprice = $order['totalprice'];
                                $product_price =$order['product_price'];  
                                if($type =='scoreshop'){
                                    $order['totalmoney'] = dd_money_format($order['totalmoney'] + $order['freight_price']);
                                    
                                    if($order['totalmoney'] > 0 && $order['totalscore'] > 0){
                                        $totalprice = floatval($order['totalmoney'])."元+".floatval($order['totalscore']).t('积分',$aid);
                                    }elseif($order['totalmoney'] > 0){
                                        $totalprice = floatval($order['totalmoney'])."元";
                                    }else{
                                        $totalprice =floatval( $order['totalscore']).t('积分',$aid);
                                    }
                                    $product_price =  $totalprice;
                                }
                               
                                $textReplaceArr = [
                                    '[订单号]'=>$order['ordernum'],
                                    '[配送方式]'=>$order['freight_text'],
                                    '[配送时间]'=>$order['freight_time'],
                                    '[收货人]'=>$order['linkman'],
                                    '[联系电话]'=>$order['tel'],
                                    '[收货地址]'=>$order['area']." ".$order['address'],
                                    '[付款时间]'=>date('Y-m-d H:i:s',$order['paytime']),
                                    '[付款方式]'=>$order['paytype'],
                                    '[商品名称]'=>$order['title'],
                                    '[数量]'=>$order['num'],
                                    '[价格]'=>$product_price,
                                    '[实付金额]'=>$totalprice,
                                    '[备注]'=>$message,
                                    '[小票时间标签]'=>$tag_content,
                                ];
                            }
                            $tmplcontent1 = str_replace(array_keys($textReplaceArr),array_values($textReplaceArr),$tmplcontent1);
                            if($tmplcontent3){
                                $tmplcontent3 = str_replace(array_keys($textReplaceArr),array_values($textReplaceArr),$tmplcontent3);
                            }
                            if($tmplcontent2){
                                $tmplcontent2Arr = [];
                                foreach($ordergoods as $item){
                                    if(getcustom('shop_wifiprint_area',$aid)){
                                        if ($type == 'shop'){
                                            $product = db($type.'_product')->field('wifiprint_area_id')->where('id',$item['proid'])->find();
                                            if(($params['print_template_type'] ?? 0) == 1){//只打区域内商品
                                                if($product['wifiprint_area_id'] != ($params['area_id'] ?? 0)){ //当前商品绑定的区域是当前区域
                                                    continue;
                                                }
                                            }
                                        }
                                    }

                                    if($type=='scoreshop'){
                                        if($item['totalscore'] > 0 && $item['totalmoney'] > 0){
                                            $item['totalprice'] = $item['totalmoney']."元 + ".floatval($item['totalscore']).t('积分',$aid);
                                        }elseif($item['totalmoney'] > 0){
                                            $item['totalprice'] = $item['totalmoney']."元";
                                        }else{
                                            $item['totalprice'] = floatval($item['totalscore']).t('积分',$aid);
                                        }
                                    }else{
                                        $item['totalprice'] = ''.$item['totalprice'];
                                    }
                                    $textReplaceArr2 = [
                                        '[订单号]'=>$order['ordernum'],
                                        '[配送方式]'=>$order['freight_text'],
                                        '[配送时间]'=>$order['freight_time'],
                                        '[收货人]'=>$order['linkman'],
                                        '[联系电话]'=>$order['tel'],
                                        '[收货地址]'=>$order['area']." ".$order['address'],
                                        '[付款时间]'=>date('Y-m-d H:i:s',$order['paytime']),
                                        '[付款方式]'=>$order['paytype'],
                                        '[商品名称]'=>$item['name'],
                                        '[规格]'=>$item['ggname'],
                                        '[数量]'=>$item['num'],
                                        '[价格]'=>$item['totalprice'],
                                        '[实付金额]'=>floatval($order['totalprice']),
                                        '[备注]'=>$message,
                                        '[其他备注]'=>$otherRemark,
                                    ];
                                    $tmplcontent2Arr[] = str_replace(array_keys($textReplaceArr2),array_values($textReplaceArr2),$tmplcontent2);
                                }
                                $tmplcontent2 = implode('<BR>',$tmplcontent2Arr);
                            }
                            $content =  '';
                            if(getcustom('sys_print_set',$aid)){
                                if($machine['type']==1 || $machine['type']==4){
                                    if($print_day_ordernum && $machine['day_ordernum']){
                                        $content .=  '<CB>#'.$print_day_ordernum."</CB><BR><BR>";
                                    }
                                    if($params && $params['headtitle']){
                                        $content .=  '<CB>#'.$params['headtitle']."</CB><BR><BR>";
                                    }
                                }else if($machine['type']==3){
                                    if($print_day_ordernum && $machine['day_ordernum']){
                                        $content .=  '<C><font# height=2 width=2>#'.$print_day_ordernum."</font#></C><BR><BR>";
                                    }
                                    if($params && $params['headtitle']){
                                        $content .=  '<C><font# height=2 width=2>#'.$params['headtitle']."</font#></C><BR><BR>";
                                    }
                                }
                            }
                            $content .= $tmplcontent1.$tmplcontent2.$tmplcontent3;

                            if(getcustom('sys_print_set',$aid)){
                                //底部自定义
                                $boot_custom =  $machine['boot_custom']?$machine['boot_custom']:0;
                                if($boot_custom){
                                    $boot_custom_content = $machine['boot_custom_content'];
                                    if($boot_custom_content){
                                        $content .= "<BR><BR>".$boot_custom_content;
                                    }
                                }
                            }
                            $content = str_replace(["\r","\n"],'',$content);
                        }else{
                            $content = '';
                            $consignee = '';//收货信息暂存，在小票底部输出
                            //飞鹅打印机
                            if($machine['type']==1){
                                if(getcustom('sys_print_set',$aid)){
                                    if($print_day_ordernum && $machine['day_ordernum']){
                                        $content .=  '<CB>#'.$print_day_ordernum."</CB>";
                                    }
                                }
                                $content .= "<CB>** ".$machine['title']." **</CB>";
                                if($params && $params['headtitle']){
                                    $content .= "<C>".$params['headtitle']."</C>";
                                }
                                if($type=='shop_refund'){
                                    $content .= "<C>申请退款</C>";
                                    //$ordergoods = db('shop_refund_order_goods')->where('refund_orderid',$order['id'])->select()->toArray();
                                    $order['refund_num'] = db('shop_refund_order_goods')->where('refund_orderid',$order['id'])->sum('refund_num');
                                    $originalOrder = Db::name('shop_order')->where('aid',$order['aid'])->where('id',$order['orderid'])->find();
                                    $order['num'] = db('shop_order_goods')->where('orderid',$order['orderid'])->sum('num');
                                    $replaceField = ['num','freight_text','freight_time','linkman','tel','area','address','paytime','paytype','product_type','customer_id'];
                                    foreach ($replaceField as $field){
                                        $order[$field]  = $originalOrder[$field];
                                    }
                                }else if($type=='collage_refund'){
                                    $content .= "<C>申请退款</C>";
                                    $order['refund_num'] = $order['num'];
                                }
                                //小票头部置顶：立即送达/预约标签 + 送达日期、时段（各占一行、居中放大）
                                $content .= self::getPrintHeadBlock($order,$freight,$type,$machine['type'],'<BR><BR>');
                                
                                if($type=='maidan'){
                                    $content .= "订单标题：".$order['title']."<BR>";
                                }
                                $content .= "订单编号：".$order['ordernum']."<BR>";
                                if($type=='cashier' || $type=='maidan'){
                                    //收银台无收货信息
                                }elseif($type=='yuyue'){
                                    if(getcustom('yuyue_order_wifiprint',$aid)) {
                                        $fwtype = $order['fwtype'] == 1 ? '到店服务' : '上门服务';
                                        $content .= "服务时间：" . $order['yy_time'] . "<BR>";
                                        $content .= "服务方式：" . $fwtype . "<BR>";
                                        if($order['fwtype'] ==1){
                                            if($order['bid'] == 0){
                                                $bname = getAdminSet($order['aid'], 'name');
                                            }else{
                                                $bname = Db::name('business')->where('id',$order['bid'])->value('name');
                                            }
                                            $content .= "服务门店:" .$bname."<BR>";
                                        }
                                        $master_order = db('yuyue_worker_order')->field('worker_id,status')->where(['orderid'=>$order['id'],'ordernum'=>$order['ordernum']])->find();
                                        if($master_order && $master_order['worker_id']){
                                            $master = db('yuyue_worker')->where(['id'=>$master_order['worker_id']])->find();
                                            if($master){
                                                $content .= "服务人员：" . $master['realname'] . "<BR>";
                                                $content .= "服务人员电话：" . $master['tel'] . "<BR>";
                                            } else{
                                                $content .= "服务人员：未接单<BR>";
                                            }
                                        }else{
                                            $content .= "服务人员：未接单<BR>";
                                        }
                                        $content .= "客户姓名:" . $order['linkman'] . "<BR>";
                                        $content .= "联系电话:" . $order['tel'] . "<BR>";
                                        if($order['fwtype'] ==2){
                                            $content .= "服务地址:" . $order['area'] . " " . $order['address'] . "<BR>";
                                        }
                                    }
                                }else{
                                    $print_template_type = 0;//0全部商品时打印，默认 1：区域商品
                                    if(getcustom('shop_wifiprint_area',$aid)){
                                        if(($params['print_template_type'] ?? 0)){
                                            $print_template_type = $params['print_template_type'] ?? 0;
                                        }
                                    }
                                    //收货信息移至小票底部，区域打印（仅打印区域内商品）时不打印
                                    $consignee = '';
                                    if($print_template_type ==0){
                                        $content .= self::getPrintFreight($order,$machine['type']);//配送方式/配送时间保留在小票顶部
                                        $consignee = self::getPrintConsignee($order,$machine['type']);
                                    }
                                }
                                $paytime =  $order['paytime']?date('Y-m-d H:i:s',$order['paytime']):'未支付';
                                $content .= "付款时间：".$paytime."<BR>";
                                $paytype = isset($order['paytype'])?$order['paytype']:'未支付';
                                $content .= "付款方式：".$paytype."<BR>";
                                $content .="--------------------------------<BR>";//商品前虚线，与易联云格式统一
                                if($type=='maidan'){
                                    //买单没有商品信息
                                }elseif($type=='cycle'){
                                    $content .= "商品名称  数量  期数  总价<BR>";
                                }else{
                                    $content .= "商品名称       数量      小计<BR>";
                                }
                                //\app\common\Order::hasOrderGoodsTable($type) 判断是否有order goods表
                                if($type == 'shop'){
                                    $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                    $og_totalprice = 0;//打印的order_goods 总金额
                                    foreach($ordergoods as $item){
                                        if(getcustom('shop_product_jialiao',$aid)){
                                            if($item['jltitle']){
                                                $item['ggname'] = $item['ggname']. '(' .rtrim($item['jltitle'],'/').')';
                                            }
                                        }
                                        $pro_field = 'print_name';
                                        if(getcustom('shop_wifiprint_area',$aid)){
                                            $pro_field .=',wifiprint_area_id';
                                        }
										$product = db($type.'_product')->field($pro_field)->where('id',$item['proid'])->find();
                                        if(getcustom('shop_wifiprint_area',$aid)){
                                            if(($params['print_template_type'] ?? 0) == 1){//只打区域内商品
                                                if($product['wifiprint_area_id'] != ($params['area_id'] ?? 0)){ //当前商品绑定的区域是当前区域
                                                    continue;
                                                }
                                            }
                                            $og_totalprice += $item['real_totalmoney'];
                                        }
										$name = $product['print_name']?$product['print_name']:$item['name'];
                                        $content .=  "<BOLD>".$name.'</BOLD>['.$item['ggname'].']<BR>';
                                        $content .= '               '.$item['num']."      <RIGHT>".$item['totalprice']."</RIGHT>";//<RIGHT>自带换行，不再补<BR>
                                    }
                                }elseif($type == 'shop_refund'){
                                    $ordergoods = db($type.'_order_goods')->where('refund_orderid',$order['id'])->select()->toArray();
                                    foreach($ordergoods as $item){
                                        $content .= "<BOLD>".$item['name']."(".$item['ggname'].")</BOLD>   ".$item['refund_num']."  ".$item['refund_money']."<BR>";
                                    }
                                }elseif($type=='cycle'){
                                    $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."   ".$order['qsnum']."  ".dd_money_format($order['product_price'])."<BR>";
                                }elseif($type=='collage'){
                                    $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".dd_money_format($order['product_price'])."<BR>";
                                }elseif($type=='lucky_collage'){
                                    $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".dd_money_format($order['product_price'])."<BR>";
                                }elseif($type=='seckill'){
                                    $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".dd_money_format($order['product_price'])."<BR>";
                                }elseif($type=='kanjia'){
                                    $content .= "".$order['proname']."  1  ".dd_money_format($order['product_price'])."<BR>";
                                }elseif($type=='tuangou'){
                                    $content .= "".$order['proname']."  ".$order['num']."  ".dd_money_format($order['product_price'])."<BR>";
                                }elseif($type=='scoreshop'){
                                    $ordergoods = db('scoreshop_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                    foreach($ordergoods as $item){
                                        if($item['totalmoney'] > 0 && $item['totalscore'] > 0){
                                            $price = $item['totalmoney']."元+".floatval($item['totalscore']).t('积分',$aid);
                                        }elseif($item['totalmoney'] > 0){
                                            $price = $item['totalmoney']."元";
                                        }else{
                                            $price = floatval($item['totalscore']).t('积分',$aid);
                                        }
                                        $content .= "<BOLD>".$item['name']."</BOLD><BR>            ".$item['num']."  ".$price."<BR>";
                                    }
                                }elseif($type == 'cashier'){
                                    $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                                    foreach($ordergoods as $item){
                                        $content .= "<BOLD>".$item['proname']."(".$item['ggname'].")</BOLD>   ".$item['num']."  ".$item['totalprice']."<BR>";
                                    }
                                    $order['message'] = $order['remark'];
                                } elseif($type=='yuyue'){
                                    $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".$order['totalprice']."<BR>";
                                }elseif($type == 'collage_refund'){
                                    $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".$order['refund_money']."<BR>";
                                }
                                $print_template_type = 0;//0全部商品时打印，默认 1：区域商品
                                if(getcustom('shop_wifiprint_area',$aid)){
                                    $print_template_type = $params['print_template_type'] ?? 0;
                                }
                                //金额明细：参考后台订单详情，统一左对齐
                                $content .= self::getPrintAmount($order,$type,'<BR>',$og_totalprice ?? 0,$print_template_type);
                                //备注统一放在金额之后
                                if($order['message']){
                                    $content .= "备注：<B>".$order['message']."</B><BR><BR>";
                                }
                                if($order['formdata']) {
                                    foreach ($order['formdata'] as $formdata) {
                                        if($formdata[2] != 'upload') {
                                            if($formdata[0] == '备注') {
                                                $content .= $formdata[0]."：<B>".$formdata[1]."</B><BR>";
                                            } else {
                                                $content .= $formdata[0]."：".$formdata[1]."<BR>";
                                            }
                                        }
                                    }
                                }
                                if(getcustom('wifiprint_zthexiaoqr',$aid)){
                                    //到店自提打印二维码
                                    if($machine['machine_type'] == 0 && $order['freight_type']==1 && $machine['print_zthexiaoqr'] && $order['hexiao_code'] && !empty($order['hexiao_code'])){
                                        //获取核销码
                                        $hexiao_qr = gethexiaoqr($aid,$type,$order['hexiao_code']);
                                        $content .= "<BR><C><QR>".$hexiao_qr."</QR></C>";
                                    }
                                }
                                $content .= $consignee;//收货信息在小票底部输出
                            }else if($machine['type']==3){
                                if(getcustom('sys_print_daqu',$aid)){
                                    //大趋打印机
                                    if(getcustom('sys_print_set',$aid)){
                                        if($print_day_ordernum && $machine['day_ordernum']){
                                            $content .=  '<C><font# height=2 width=2>#'.$print_day_ordernum."</font#></C>";
                                        }
                                    }
                                    if($params && $params['headtitle']){
                                        $content .=  '<C><font# height=2 width=2>#'.$params['headtitle']."</font#></C>";
                                    }
                                    $content = self::daqu_content($machine,$order,$type,$content,$freight);
                                }
                            }else if($machine['type']==4){
                                if(getcustom('sys_print_xinye',$aid)){
                                    //芯烨打印机
                                    if(getcustom('sys_print_set',$aid)){
                                        if($print_day_ordernum && $machine['day_ordernum']){
                                            $content .=  '<CB>#'.$print_day_ordernum."</CB>";
                                        }
                                    }
                                    if($params && $params['headtitle']){
                                        $content .=  '<CB>#'.$params['headtitle']."</CB>";
                                    }
                                    $content = self::xinye_content($machine,$order,$type,$content,$params,$freight);
                                }
                            }

                            if(getcustom('sys_print_set',$aid)){
                                //底部自定义
                                $boot_custom =  $machine['boot_custom']?$machine['boot_custom']:0;
                                if($boot_custom){
                                    $boot_custom_content = $machine['boot_custom_content'];
                                    if($boot_custom_content){
                                        $content .= "<BR><BR>".$boot_custom_content;
                                    }
                                }
                            }
                            $content .= "<BR><BR>";
                        }
                        if($machine['type']==1){
                            if(getcustom('recharge_order_wifiprint',$aid)){
                                if($type =='recharge' && $params['opttype'] =='recharge'){
                                    $content= self::getRechargeContent($order,$machine['type']);
                                }
                            }
                            if(getcustom('member_recharge_detail_refund',$aid)){
                                //退款打印
                                if($type =='recharge' && $params['opttype'] =='recharge_refund'){
                                    $content= self::getRechargeRefundContent($order,$machine['type'],$params['un']);
                                }
                            }
                            if(!empty($content)){
                                $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content);
                                if($rs['status'] ==0){
                                    $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'飞鹅',$rs);
                                    continue;
                                }
                                $printnum++;
                            }
                        }else if($machine['type']==3){
                            if(getcustom('sys_print_daqu',$aid)){
                                $voice = 0;
                                if($order['status'] == 1){
                                    $voice = 4;
                                }
                                $rs = self::daqu_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,$machine['aid']);
                                if($rs['status'] ==0){
                                    $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'大趋',$rs);
                                    continue;
                                }
                                $printnum++;
                            }
                        }else if($machine['type']==4){
                            if(getcustom('sys_print_xinye',$aid)){
                                $voice = 1;//默认静音
                                if($order['status'] == 1 && $type !='recharge'){
                                    $voice = 2;//来单播报
                                }
                                $rs = self::xinye_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$content,$voice,2,$machine['aid']);
                                if($rs['status'] ==0){
                                    $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'芯烨',$rs);
                                    continue;
                                }
                                $printnum++;
                            }
                        }
                    }

                }elseif($machine['type']==2){//映美云
                    if(getcustom('restaurant_wifiprint_yingmeiyun',$aid)) {
                        if(in_array($type,['maidan'])){//在里面 不让打印
                            return ['status' => 0, 'msg' => ''];
                        }
                        //称重订单
                        if(getcustom('product_weight',$aid) && ($order['product_type'] ?? 0)==2) {
                            if ($order['customer_id'] > 0) {
                                $customer = Db::name('sh_customer')->where('id', $order['customer_id'])->find();
                                $pcustomer = [];
                                $order['customerMendian'] = $customer['name'];
                                if ($customer['pid'] > 0) {
                                    $pcustomer = Db::name('sh_customer')->where('id', $customer['pid'])->find();
                                    $order['customerName'] = $pcustomer['name'];
                                }
                            } elseif ($order['mid'] > 0) {
                                $member = Db::name('member')->where('aid', $aid)->where('id', $order['mid'])->find();
                                $order['customerName'] = $member['nickname'];
                            }
                        }
                        if($type=='shop_refund' || $type=='collage_refund'){
                            $machine['title'] = '申请退款';//页眉信息
                        }
                        //按模板打印
                        $res = self::yingmeiyunPrintByTemplateId($machine,$order,$type);
                        if(empty($res['status'])){
                            $failmsg .= self::printFailMsg($aid,$bid,$order,$type,'映美云',$res);
                            continue;
                        }
                        $printnum++;
                    }
                }
            }
        }
        if(getcustom('sys_print_set',$aid)){
            if(!$order['printdaynum']){
                if($type == 'shop' || $type == 'cashier' || $type == 'maidan' || $type == 'scoreshop'){
                    //更新日单号
                    Db::name($type.'_order')->where('id',$order['id'])->update(['printdaynum'=>$print_day_ordernum]);

                    $print_day_ordernum ++;
                    cache($printdaynum,$print_day_ordernum);
                }
            }
        }
        if($printnum==0 && $failmsg){
            return ['status'=>0,'msg'=>'打印失败：'.rtrim($failmsg,'；')];
        }
        return ['status'=>1,'msg'=>'成功打印'.$printnum.'张','printnum'=>$printnum];
    }
    /**
     * @title 优惠券打印
     * @param $aid
     * @param $type 订单类型 shop:商城
     * @param $recordid 记录ID
     * @param $brandType  打印机品牌 0:易联云
     * @return array
     */
    public static function couponPrint($aid,$bid,$recordid,$brandType=0){
        $data = Db::name('coupon_record')->where('aid',$aid)->where('bid',$bid)->where('id',$recordid)->find();
        $member =Db::name('member')->where('aid',$aid)->where('id',$data['mid'])->find();
        $where = [];
        $where[] = ['aid', '=', $aid];
        $where[] = ['status', '=', 1];
        if(is_numeric($brandType) && $brandType>-1){
            $where[] = ['type', '=', $brandType];
        }
        $machinelist = db('wifiprint_set')->where($where)->where('bid',$bid)->select()->toArray();
        if(!$machinelist) return ['status'=>0,'msg'=>'没有配置小票打印机'];
        $printnum = 0;
        $failmsg = '';
        foreach($machinelist as $machine){
            $content = '';
            $type_txt =  \app\common\Coupon::getCouponTypeTxt($data['type']); 
            $content .= "<FS2><center>优惠券核销</center></FS2>";
            $content .= "优惠券名称：".$data['couponname']."\r";
            $content .= "优惠券类型：".$type_txt."\r";
            if($data['type'] ==1){
                $content .= "优惠券金额：￥".$data['money'];
                if($data['minprice'] > 0){
                    $content .= "，满".$data['minprice']."元可用\r";
                }else{
                    $content .= "，无门槛\r";
                }
            }elseif ($data['type'] ==3){
                $content .= "次数：".$data['limit_count']."次\r";
            }  elseif ($data['type'] ==10){
                $content .= "折扣：".$data['discount']."%\r";
            }
            if($data['type'] ==3){
                $content .= "已使用/总次数：".$data['used_count'].'/'.$data['limit_count']."\r";
            }
            $content .= "领取人：".$member['nickname'].'(ID：'.$member['id'].")\r";
            $content .= "领取时间：".date('Y-m-d H:i:s',$data['createtime'])."\r";
            $content .= "到期时间：".date('Y-m-d H:i:s',$data['endtime'])."\r";
          
            $content .= "使用时间：".date('Y-m-d H:i:s',time())."\r";
            $content .= "\r\r";
            $rs = self::yilianyun_print($machine['client_id'],$machine['client_secret'],$machine['access_token'],$machine['machine_code'],$machine['msign'],$content);
            if($rs['status'] == 1){
                $printnum++;
            }else{
                $failmsg .= self::printFailMsg($aid,$bid,['ordernum'=>$data['ordernum'] ?? $data['id']],'coupon','易联云',$rs);
            }
        }
        if($printnum == 0 && $failmsg){
            return ['status'=>0,'msg'=>'打印失败：'.rtrim($failmsg,'；')];
        }
        return ['status'=>1,'msg'=>'成功打印'.$printnum.'张'];
    }
    public static function yingmeiyunPrintByTemplateId($machine,$order=[],$type='shop'){
        $machinecontent = $machine['tmplcontent'];
        if (!$machinecontent) {
            return ['status' => 0, 'msg' => '未配置打印模板'];
        }
        $machinecontent = json_decode($machinecontent, true);
        $ordergoods = [];
        if (\app\common\Order::hasOrderGoodsTable($type)) {
            $ordergoods = db($type . '_order_goods')->where('orderid', $order['id'])->select()->toArray();
        }
        $message = \app\model\ShopOrder::checkOrderMessage($order['id'],$order);
//        $templateId = $machine['template_id'];
        if($machine['module']=='shop_weight' && $machine['machine_type']==1){
            //称重标签[按规格打]
            $count = count($ordergoods);
            $tmpNum = 1;
            foreach ($ordergoods as $k=>$og){
                $textReplaceArr = [
                    '订单编号' => $order['ordernum'],
                    '序号' => $tmpNum.'/'.$count,
                    '客户名称' => $order['customerName'],
                    '客户门店' => $order['customerMendian'],
                    '商品名称' => $og['name'].$og['ggname'],
                    '数量' => $og['num'],
                    '重量' => round($og['real_total_weight']/500,2),
                    '商品备注' => empty($og['remark'])?'':$og['remark'],
                    '订单备注' => empty($message)?'':$message,
                ];
                $bill_contet = [];
                foreach ($machinecontent as $key => $template) {
                    $bill_contet[$key] = str_replace(array_keys($textReplaceArr), array_values($textReplaceArr), $template);
                    if ($key == 'bottom') {
                        $bill_contet[$key] = $machine['boot_custom_content'];
                    }
                }
                $bill_contet = json_encode($bill_contet, JSON_UNESCAPED_UNICODE);
                $printerData2['template_id'] = $machine['template_id'];
                $printerData2['time_out'] = 86400;
                $res = \app\custom\Yingmeiyun::sendPrintTask($machine['client_id'], $machine['client_secret'], $machine['machine_code'], $bill_contet, 5, $printerData2);
                if(!$res || $res['status']!=1){
                    break;
                }
            }
        }elseif($machine['module']=='shop_weight' && $machine['machine_type']==0){
            //称重配送单
            $shipping_pagetitle = getShopSet($order['aid'],'shipping_pagetitle');
            if($order['bid'] == 0){
                $bname = getAdminSet($order['aid'], 'name');
            }else{
                $bname = Db::name('business')->where('id',$order['bid'])->value('name');
            }
            $textReplaceArr = [
                '标题'=> $bname.$shipping_pagetitle,//某某送货单
                '订单编号' => $order['ordernum'],
                '配送时间' => date('Y-m-d H:i:s'),
                '配送方式' => $order['freight_text'],
                '客户名称' => $order['customerName'].' '.$order['customerMendian'],
                '客户电话' => $order['tel'],
                '客户地址' => $order['area'].$order['address'],
                '订单备注' => $message,
            ];
            $oglist = [];
            $totalprice = 0;
            foreach ($ordergoods as $goods) {
                //挂单未发货
                if($goods['status']==22){
                    $oglist[] = [
                        'name' => $goods['name'],
                        'num' => 0,
                        'ggname' => $goods['ggname'],
                        'real_total_weight' =>0,
                        'real_sell_price' =>dd_money_format($goods['real_sell_price'],2),
                        'real_totalprice' =>0,
                        'remark' => '挂单未发货',
                    ];
                }else{
                    $oglist[] = [
                        'name' => $goods['name'],
                        'num' => $goods['num'],
                        'ggname' => $goods['ggname'],
                        'real_total_weight' =>round($goods['real_total_weight']/500,2),
                        'real_sell_price' =>dd_money_format($goods['real_sell_price'],2),
                        'real_totalprice' =>dd_money_format($goods['real_totalprice'],2),
                        'remark' => $goods['remark']?$goods['remark']:$message,
                    ];
                    $totalprice = $totalprice+$goods['real_totalprice'];
                }
            }
            $bill_contet = [];
            foreach ($machinecontent as $key => $template) {
                $bill_contet[$key] = str_replace(array_keys($textReplaceArr), array_values($textReplaceArr), $template);
                $adminname = $peisongName =  $peisongTel = '';
                if(defined('uid') && uid>0){
                    $adminname = Db::name('admin_user')->where('aid',$order['aid'])->where('id',uid)->value('un');
                }
                if(getcustom('customer_peisonguser',$order['aid'])){
                    if($order['customer_id']){
                        $peisong_uid = Db::name('sh_customer')->where('aid',$order['aid'])->where('id',$order['customer_id'])->value('peisong_uid');
                        if($peisong_uid>0){
                            $peisong = Db::name('peisong_user')->where('aid',$order['aid'])->where('id',$peisong_uid)->find();
                            $peisongName = $peisong['realname']??'';
                            $peisongTel = $peisong['tel']??'';
                        }
                    }
                }
                if ($key == '商品信息') {
                    $bill_contet[$key] = [
                        'content' => $oglist,
                        '运费' => dd_money_format($order['freight_price'],2),
                        '合计金额小写' => $totalprice,
                        '合计金额大写' => num_to_rmb($totalprice),
                        '制单人'=>$adminname,
                        '送货人'=>$peisongName.' '.$peisongTel
                    ];
                }
                if ($key == 'bottom') {
                    $bill_contet[$key] = $machine['boot_custom_content'];
                }
            }
            $bill_contet = json_encode($bill_contet, JSON_UNESCAPED_UNICODE);
            $printerData2['template_id'] = $machine['template_id'];
            $printerData2['time_out'] = 86400;
            $res = \app\custom\Yingmeiyun::sendPrintTask($machine['client_id'], $machine['client_secret'], $machine['machine_code'], $bill_contet, 5, $printerData2);
        }else{
            //默认之前模板533000abf8989582
            $textReplaceArr = [
                '标题' => $machine['title'],
                '付款时间' => date('Y-m-d H:i:s', $order['paytime']),
                '配送方式' => $order['freight_text'],
                '订单号' => $order['ordernum'],
                '支付单号' => $order['paynum'],
                '收货人' => $order['linkman'], 
                '收货地址' => $order['area'].$order['address'],
                '联系电话' => $order['tel'],
                '备注' => $message,
            ];
            $oglist = [];
            foreach ($ordergoods as $goods) {
                $oglist[] = [
                    'name' => $goods['name'],
                    'procode' => $goods['procode'],
                    'num' => $goods['num'],
                    'ggname' => $goods['ggname'],
                    'sell_price' =>$goods['sell_price'],
                    'product_price' => dd_money_format($goods['sell_price'] *$goods['num']),
                ];
            }
            $bill_contet = [];
            foreach ($machinecontent as $key => $template) {
                $bill_contet[$key] = str_replace(array_keys($textReplaceArr), array_values($textReplaceArr), $template);
                if ($key == '商品信息') {
                    $bill_contet[$key] = ['content' => $oglist, '订单总价' => $order['product_price'], '应付金额' => $order['totalprice']];
                }
                if ($key == 'bottom') {
                    $bill_contet[$key] = $machine['boot_custom_content'];
                }
            }
            $bill_contet = json_encode($bill_contet, JSON_UNESCAPED_UNICODE);
            $printerData2['template_id'] = $machine['template_id'];
            $printerData2['time_out'] = 86400;
            $res = \app\custom\Yingmeiyun::sendPrintTask($machine['client_id'], $machine['client_secret'], $machine['machine_code'], $bill_contet, 5, $printerData2);
        }
        return $res;
    }

    //打印小票 aid 订单id
    public static function print2($aid,$orderid){
        if(getcustom('form_print',$aid)){

            $info = db('form_order')->where('id',$orderid)->where('aid',$aid)->find();
            if(!$info){
                return ['status'=>0,'msg'=>'表单数据不存在'];
            }

            $form = Db::name('form')->where('id',$info['formid'])->where('aid',$aid)->find();

            if(!$form){
                return ['status'=>0,'msg'=>'表单不存在'];
            }
            if(!$form['print_status']){
                return ['status'=>0,'msg'=>'表单打印未开启'];
            }
            if(!$form['printid']){
                return ['status'=>0,'msg'=>'表单未绑定打印机'];
            }
            if(!$form['print_num'] || $form['print_num']<=0){
                return ['status'=>0,'msg'=>'表单打印数量为0'];
            }

            if($form['content']){
                $formcontent = json_decode($form['content'],true);
            }else{
                return ['status'=>0,'msg'=>'表单内容设置为空'];
            }

            if(empty($info['bid'])){
                $info['bid'] = 0;
            }
            if($info['bid'] == 0){
                $binfor = getAdminSet($aid, 'id,name,tel');
            }else{
                $binfor = Db::name('business')->where('aid',$aid)->where('id',$info['bid'])->field('id,name,tel')->find();
            }

            $where = [];
            $where[] = ['id', '=', $form['printid']];
            $where[] = ['aid', '=', $aid];
            $machinelist = db('wifiprint_set')->where($where)->where('bid',$info['bid'])->select()->toArray(); //打印机列表
            if(!$machinelist) return ['status'=>0,'msg'=>'没有配置小票打印机'];

            $printnum = 0;
            $failmsg = '';
            foreach($machinelist as $machine){
                $num = $form['print_num'];
                for($i=0;$i<$num;$i++){
                    if($machine['type']==0){
                        $content = '';

                        $content .= "<center>".$binfor['name']." </center>\r";
                        
                        $content .= "--------------------------------\r";

                        $title = $info['title']?$info['title']:'';
                        $content .= "表单名称：".$title."\r";

                        $createtime = $info['createtime']?date('Y-m-d H:i:s',$info['createtime']):'';
                        $content .= "提交时间：".$createtime."\r";

                        $content .= "商家电话：".$binfor['tel']."\r";
                        $content .= "--------------------------------\r";

                        if($formcontent){
                            foreach($formcontent as $k=>$field){

                                $pre_title = '';
                                if($field['key']=='separate'){
                                    $pre_title = '<FB>'.$field['val1']."</FB>";
                                }else{
                                    if($field['val3']==1){
                                        $pre_title = '*'.$field['val1']."";
                                    }else{
                                        $pre_title = $field['val1']."";
                                    }
                                }

                                if($field['key'] == 'input' || $field['key'] == 'textarea' || $field['key'] == 'time' || $field['key'] == 'date' || $field['key'] == 'region' || $field['key']== 'upload'){
                                    $content .= $pre_title.'：'.$info['form'.$k]."\r";
                                }else if($field['key'] == 'radio' || $field['key']== 'selector'){
                                    $after = '';
                                    foreach($field['val2'] as $k2=>$v2){
                                        if($info['form'.$k] && $info['form'.$k] == $v2){
                                            $after .= '√'.$v2."\r";
                                        }else{
                                            $after .= $v2."\r";
                                        }
                                    }
                                    unset($v2);
                                    $content .= $pre_title."：\r".$after."\r";
                                }else if($field['key']== 'checkbox'){
                                    $after = '';
                                    foreach($field['val2'] as $k2=>$v2){
                                        if($info['form'.$k] && in_array($v2,explode(',',$info['form'.$k]))){
                                            $after .= '√'.$v2."\r";
                                        }else{
                                            $after .= $v2."\r";
                                        }
                                    }
                                    unset($v2);
                                    $content .= $pre_title."：\r".$after."\r";
                                }

                            }
                            unset($fv);
                        }
                        $content .= "--------------------------------\r";
                        $content .= "打印时间：".date("Y-m-d H:i:s",time())."\r";
                        $rs = self::yilianyun_print($machine['client_id'],$machine['client_secret'],$machine['access_token'],$machine['machine_code'],$machine['msign'],$content);
                        if($rs['status'] == 1){
                            $printnum++;
                        }else{
                            $failmsg .= self::printFailMsg($aid,$info['bid'],['ordernum'=>$info['ordernum'] ?? $info['id']],'form','易联云',$rs);
                        }
                    }elseif($machine['type']==1){
                        if($machine['machine_type']==1){ //标签打印机
                            return ['status'=>0,'msg'=>'不支持标签打印机'];
                        }else{
                            $content = '';

                            $content .= "<CB>".$binfor['name']."</CB><BR>";
                            
                            $content .= '--------------------------------<BR>';

                            $title = $info['title']?$info['title']:'';
                            $content .= "表单名称：".$title."<BR>";

                            $createtime = $info['createtime']?date('Y-m-d H:i:s',$info['createtime']):'';
                            $content .= "提交时间：".$createtime."<BR>";

                            $content .= "商家电话：".$binfor['tel']."<BR>";
                            $content .= '--------------------------------<BR>';

                            if($formcontent){
                                foreach($formcontent as $k=>$field){

                                    $pre_title = '';
                                    if($field['key']=='separate'){
                                        $pre_title = '<B>'.$field['val1']."</B>";
                                    }else{
                                        if($field['val3']==1){
                                            $pre_title = '*'.$field['val1']."";
                                        }else{
                                            $pre_title = $field['val1']."";
                                        }
                                    }

                                    if($field['key'] == 'input' || $field['key'] == 'textarea' || $field['key'] == 'time' || $field['key'] == 'date' || $field['key'] == 'region' || $field['key']== 'upload'){
                                        $content .= $pre_title.'：'.$info['form'.$k]."<BR>";
                                    }else if($field['key'] == 'radio' || $field['key']== 'selector'){
                                        $after = '';
                                        foreach($field['val2'] as $k2=>$v2){
                                            if($info['form'.$k] && $info['form'.$k] == $v2){
                                                $after .= '√'.$v2.'<BR>';
                                            }else{
                                                $after .= $v2.'<BR>';
                                            }
                                        }
                                        unset($v2);
                                        $content .= $pre_title.'：<BR>'.$after."<BR>";
                                    }else if($field['key']== 'checkbox'){
                                        $after = '';
                                        foreach($field['val2'] as $k2=>$v2){
                                            if($info['form'.$k] && in_array($v2,explode(',',$info['form'.$k]))){
                                                $after .= '√'.$v2.'<BR>';
                                            }else{
                                                $after .= $v2.'<BR>';
                                            }
                                        }
                                        unset($v2);
                                        $content .= $pre_title.'：<BR>'.$after."<BR>";
                                    }

                                }
                                unset($fv);
                            }
                            $content .= '--------------------------------<BR>';
                            $content .= "打印时间：".date("Y-m-d H:i:s",time())."<BR>";
                        }
                        $rs = self::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content);
                        if($rs['status'] == 1){
                            $printnum++;
                        }else{
                            $failmsg .= self::printFailMsg($aid,$info['bid'],['ordernum'=>$info['ordernum'] ?? $info['id']],'form','飞鹅',$rs);
                        }
                    }
                }
            }
            if($printnum == 0 && $failmsg){
                return ['status'=>0,'msg'=>'打印失败：'.rtrim($failmsg,'；')];
            }
            return ['status'=>1,'msg'=>'成功打印'.$printnum.'张'];
        }
    }
    //易联云文本打印 $machine_code:易联云打印机终端号 $msign:易联云终端密钥 $content:打印内容
    /**
     * 易联云：文本打印
     * 官方文档：
     *   - 文本打印 print/index：https://www.kancloud.cn/elind-dev/openapi/372519
     *   - 获取/刷新 Access Token oauth/oauth：https://www.kancloud.cn/elind-dev/openapi/371770
     * 返回码：error=0 成功；error=18 access_token已过期（自动调 oauth/oauth 重新授权后重试）
     */
    public static function yilianyun_print($client_id,$client_secret,$access_token,$machine_code,$msign,$content){
        if(!$machine_code || !$content) return ['status'=>0,'error'=>1,'msg'=>'参数错误'];
        //清洗打印内容：易联云接口对控制字符、4字节emoji会静默拒绝（返回error!=0），
        //导致前端误显示“成功打印0张”。此处统一过滤，保证能打印的尽量打印。
        if(is_string($content)){
            $content = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $content); //去除不可见控制字符（保留\r\n\t）
            $content = preg_replace('/[\xF0-\xF4][\x80-\xBF]{3}/', '', $content);     //去除4字节emoji等
        }
        $data = [];
        $data['client_id'] = $client_id;
        $data['access_token'] = $access_token;
        $data['machine_code'] = $machine_code;
        $data['content'] = $content;
        $data['origin_id'] = date('YmdHis').rand(10000,99999);
        $data['timestamp'] = time();
        $data['id'] = self::uuid4();
        $data['sign'] = md5($data['client_id'].$data['timestamp'].$client_secret);
        $rs = request_post('https://open-api.10ss.net/print/index',$data);
        $rs = json_decode($rs,true);
        // access_token 过期，自动重新授权后重试
        if($rs && $rs['error'] == 18){
            $auth = [];
            $auth['client_id'] = $client_id;
            $auth['grant_type'] = 'client_credentials';
            $auth['scope'] = 'all';
            $auth['timestamp'] = time();
            $auth['id'] = self::uuid4();
            $auth['sign'] = md5($client_id.$auth['timestamp'].$client_secret);
            $authRs = request_post('https://open-api.10ss.net/oauth/oauth',$auth);
            $authRs = json_decode($authRs,true);
            if($authRs && $authRs['error']==0 && !empty($authRs['body']['access_token'])){
                $data['access_token'] = $authRs['body']['access_token'];
                Db::name('wifiprint_set')->where('client_id',$client_id)->update(['access_token'=>$data['access_token']]);
                $data['timestamp'] = time();
                $data['id'] = self::uuid4();
                $data['sign'] = md5($client_id.$data['timestamp'].$client_secret);
                $rs = request_post('https://open-api.10ss.net/print/index',$data);
                $rs = json_decode($rs,true);
            }else{
                $rs = $authRs;
            }
        }
        if(!$rs){
            //请求失败或返回非json，补齐结构避免调用方取下标报错
            return ['status' => 0, 'error' => -1, 'msg' => '易联云接口请求失败'];
        }
        if($rs['error']==0){
            $rs['status'] = 1;
            $rs['msg'] = '打印成功';
        }else{
            $rs['status'] = 0;
            $rs['msg'] = $rs['error_description'] ?? '';
            if($rs['error']==16){
                $rs['msg'] = '终端号配置错误，请检查终端号';
            }
        }
        return $rs;
    }
    //飞鹅小票打印机文本打印
    public static function feie_print($user,$ukey,$sn,$key,$content,$type=0){
        $postdata = [];
        $postdata['user'] = $user;
        $postdata['stime'] = time();
        $postdata['sig'] = sha1($user.$ukey.$postdata['stime']);
        if($type==1){
            $postdata['apiname'] = 'Open_printLabelMsg';
        }else{
            $postdata['apiname'] = 'Open_printMsg';
        }
        $postdata['sn'] = $sn;
        //清洗打印内容：飞鹅接口对控制字符、4字节emoji会静默拒绝（返回ret!=0），
        //导致前端误显示“成功打印0张”。此处统一过滤，保证能打印的尽量打印。
        if(is_string($content)){
            $content = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $content); //去除不可见控制字符
            $content = preg_replace('/[\xF0-\xF4][\x80-\xBF]{3}/', '', $content);     //去除4字节emoji等
        }
        //飞鹅单条内容上限 5000 字节，超过会直接“不打印”（0张）。
        //超长时按内容结构自动分片为多个打印任务，逐段发送，内容完整不丢失；
        //每段加“续页 X/Y”标识，多张连续小票看起来是“一张长票分多段”（打印机在每段末尾切纸无法避免）。
        $limit = 4800;
        if(strlen($content) <= $limit){
            $postdata['content'] = $content;
            return self::feie_send($postdata);
        }
        //按行拆（内容以 <BR> / \r 换行），保证每个行块内部完整、单块不超限
        $lines = preg_split('/(\r|<BR>|<br>)/i', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        $units = [];
        $buf = '';
        foreach($lines as $ln){
            $buf .= $ln;
            if(preg_match('/^(\r|<BR>|<br>)$/i', $ln)){
                if($buf !== '') $units[] = $buf;
                $buf = '';
            }
        }
        if($buf !== '') $units[] = $buf;
        //对仍超长的单块（如超长备注/地址，无换行）按字符数兜底切，不丢内容
        $units2 = [];
        $chunkChars = (int)floor($limit / 3); // 保守：CJK 3字节/字，确保每片字节数 <= limit
        foreach($units as $u){
            if(strlen($u) <= $limit){
                $units2[] = $u;
                continue;
            }
            $chars = mb_strlen($u, 'UTF-8');
            $posc = 0;
            while($posc < $chars){
                $piece = mb_substr($u, $posc, $chunkChars, 'UTF-8');
                if($piece === '') break;
                $units2[] = $piece;
                $posc += mb_strlen($piece, 'UTF-8');
            }
        }
        //贪心打包成若干段，每段 <= limit 字节
        $segments = [];
        $seg = '';
        foreach($units2 as $u){
            if($seg !== '' && strlen($seg) + strlen($u) > $limit){
                $segments[] = $seg;
                $seg = '';
            }
            $seg .= $u;
        }
        if($seg !== '') $segments[] = $seg;
        $total = count($segments);
        $fail = ['status' => 1, 'msg' => '', 'ret' => 0];
        $last = ['status' => 1, 'msg' => 'ok', 'ret' => 0];
        foreach($segments as $i => $segContent){
            if($total > 1){
                if($i > 0){
                    //非首页：开头标注续页页码
                    $segContent = "<C>续页 (" . ($i + 1) . "/" . $total . ")</C><BR>" . $segContent;
                }
                if($i < $total - 1){
                    //非末页：末尾标注下页续，保证中间页同样有提示
                    $segContent = $segContent . "<C>下页续 (" . ($i + 1) . "/" . $total . ")</C><BR>";
                }
            }
            $postdata['content'] = $segContent;
            $rs = self::feie_send($postdata);
            if($rs['status'] == 0){
                $fail['status'] = 0;
                $fail['msg']   = $rs['msg'] ?? '';
                $fail['ret']   = $rs['ret'] ?? -1;
            }else{
                $last = $rs;//保留最后一次成功返回（含 data 打印任务号），供接口原样返回给前端
            }
        }
        if($fail['status'] == 1){
            return $last;
        }
        return $fail;
    }
    //飞鹅底层单次发送（feie_print 复用的单次请求封装）
    private static function feie_send($postdata){
        $rs = request_post('http://api.feieyun.cn/Api/Open/',$postdata);
        $rs = json_decode($rs,true);
        if(!$rs){
            //请求失败或返回非json，补齐结构避免调用方取下标报错
            return ['status' => 0, 'ret' => -1, 'msg' => '飞鹅接口请求失败'];
        }
        if(isset($rs['ret']) && $rs['ret'] == 0){
            $rs['status'] = 1;
        }else{
            $rs['status'] = 0;
        }
        return $rs;
    }

    public static function uuid4(){
        mt_srand((double)microtime() * 10000);
        $charid = strtolower(md5(uniqid(rand(), true)));
        $hyphen = '-';
        $uuidV4 =
            substr($charid, 0, 8) . $hyphen .
            substr($charid, 8, 4) . $hyphen .
            substr($charid, 12, 4) . $hyphen .
            substr($charid, 16, 4) . $hyphen .
            substr($charid, 20, 12);
        return $uuidV4;
    }
    //交班打印
    public static function jiaobanPrint($printdata=[]){
        $cashier_info = $printdata['cashier_info'];
        $jiaoban_print_ids =explode(',',$cashier_info['jiaoban_print_ids']);
        $printnum = 0;
        $failmsg = '';
        $where = [];
        $where[] = ['aid', '=', $cashier_info['aid']];
        $where[] = ['id', 'in', $jiaoban_print_ids];

        $machineList = Db::name('wifiprint_set')->where($where)->select()->toArray();
        if(empty($machineList)) {
            return ['status'=>0,'msg'=>'未配置交班打印机'];
        }

        foreach ($machineList as $machine) {
            if($machine['type'] ==0){  //易联云
                $content = $printdata['title']."\r";
                $content .=  "--------------------------------\r";
                if($printdata['cashdesk_user']) {
                    $content .= "当前账号：" . $printdata['cashdesk_user'] . "\r";
                    $content .= "--------------------------------\r";
                }
                $content .=  "登录时间：".$printdata['logintime']."\r";
                $content .=  "--------------------------------\r";
                $content .=  "交班时间：".$printdata['jiaobantime']."\r";
                $content .=  "--------------------------------\r";
                $content .=  "订单总数：".$printdata['total_ordercount']."\r";
                $content .=  "   收银机订单数：".$printdata['cashdesk_ordercount']."\r";
                $content .=  "   线上订单数：".$printdata['online_ordercount']."\r";
                $content .=  "--------------------------------\r";
                $content .=  "<FB>收银机营业额： ".$printdata['today_total_money']."</FB>\r";
                if($printdata['cashpay_show'] && $printdata['today_cash_money']>0 && in_array($printdata['search_paytype'] ,['',0])){
                    $content .=  "-现金支付         金额：".$printdata['today_cash_money']."\r";
                }
                if($printdata['yuepay_show'] && $printdata['today_yue_money']>0 && in_array($printdata['search_paytype'] ,['',1])){
                    $content .=  "-余额支付         金额：".$printdata['today_yue_money']."\r";
                }
                if(getcustom('restaurant_cashdesk_mix_pay',$cashier_info['aid'])){
                    if(in_array($printdata['search_paytype'] ,['',0])){
                        if($printdata['mix_wx_pay'] > 0) {
                            $content .= "--混合支付微信     金额：" . $printdata['mix_wx_pay'] . "\r";
                        }
                        if($printdata['mix_alipay_pay'] > 0) {
                            $content .= "--混合支付支付宝    金额：" . $printdata['mix_alipay_pay'] . "\r";
                        }
                        if($printdata['mix_sxf_pay'] > 0 && $printdata['sxfpay_show']) {
                            $content .= "--混合支付随行付   金额：" . $printdata['mix_sxf_pay'] . "\r";
                        }
                    }
                }
                if($printdata['sxfpay_show'] && $printdata['today_sxf_money']>0 && in_array($printdata['search_paytype'] ,['',81]) ){
                    $content .=  "-随行付支付        金额：".$printdata['today_sxf_money']."\r";
                }
                if($printdata['douyinhx_show'] && $printdata['today_douyin_hexaio_money']>0 && in_array($printdata['search_paytype'] ,['',121])){
                    $content .=  "-抖音核销          金额：".$printdata['today_douyin_hexaio_money']."\r";
                }
                if($printdata['wxpay_show'] && $printdata['today_wx_money'] > 0 && in_array($printdata['search_paytype'] ,['',2])) {
                    $content .= "-微信           金额：" . $printdata['today_wx_money'] . "\r";
                }
                if($printdata['alipay_show'] && $printdata['today_alipay_money'] > 0 && in_array($printdata['search_paytype'] ,['',3])) {
                    $content .= "-支付宝         金额：" . $printdata['today_alipay_money'] . "\r";
                }
                //自定义支付
                if(getcustom('restaurant_cashdesk_custom_pay',$cashier_info['aid'])){
                    if($printdata['today_custom_pay_list']){
                        foreach($printdata['today_custom_pay_list'] as $ckey=>$cval){
                            if($cval['money'] > 0 && in_array($printdata['search_paytype'] ,['',$cval['paytypeid']])){
                                $content .=  "-".$cval['title']."         金额：".$cval['money']."\r";
                            }
                        }
                    }
                }

                $content .=  "--------------------------------\r";
                $content .=  "<FB>线上营业额(会员消费归集在这里)：".$printdata['online_total_money']."</FB> \r";
                if($printdata['online_yue_money'] > 0 && in_array($printdata['search_paytype'] ,['',1])) {
                    $content .= "-会员余额消费     金额：" . $printdata['online_yue_money'] . "\r";
                }
                if($printdata['online_wx_money'] > 0 && in_array($printdata['search_paytype'] ,['',2]) ) {
                    $content .= "-微信线上支付         金额：" . $printdata['online_wx_money'] . "\r";
                }
                if($printdata['online_alipay_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',3]) ) {
                    $content .= "-支付宝线上支付         金额：" . $printdata['online_alipay_money'] . "\r";
                }
                if($printdata['online_admin_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',0]) ) {
                    $content .= "-后台补录         金额：" . $printdata['online_admin_money'] . "\r";
                }
                $content .=  "--------------------------------\r";
                $content .=  "<FB>优惠金额（不参与其他统计）：-".$printdata['youhui_total']."</FB> \r";
                if($printdata['recharge_show']){
                    $content .=  "--------------------------------\r";
                    $content .=  "<FB>会员储值 (预付款)收款小计：".$printdata['recharge_total_money']."</FB> \r";
                    if($printdata['recharge_cash_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',0]) ) {
                        $content .= "-现金支付         金额：" . $printdata['recharge_cash_money'] . "\r";
                    }
                    if($printdata['recharge_sxf_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',81]) ) {
                        $content .= "-随行付支付    金额：" . $printdata['recharge_sxf_money'] . "\r";
                    }
                    if($printdata['recharge_wx_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',2]) ) {
                        $content .= "-微信线上支付    金额：" . $printdata['recharge_wx_money'] . "\r";
                    }
                    if($printdata['recharge_alipay_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',3]) ) {
                        $content .= "-支付宝上支付    金额：" . $printdata['recharge_alipay_money'] . "\r";
                    }
                }

                $content .=  "--------------------------------\r";
                $content .=  "<FB>退款总额：".$printdata['refund_total_money']."</FB> \r";
                if($printdata['refund_cash_money'] > 0 && in_array($printdata['search_paytype'] ,['',0])) {
                    $content .= "-现金退款       金额：" . $printdata['refund_cash_money'] . "\r";
                }
                if(getcustom('restaurant_cashdesk_mix_pay',$cashier_info['aid'])){
                    if(in_array($printdata['search_paytype'] ,['',0])) {
                        if ($printdata['mix_refund_wx_pay'] > 0) {
                            $content .= "--混合支付微信退款   金额：" . $printdata['mix_refund_wx_pay'] . "\r";
                        }
                        if ($printdata['mix_refund_alipay_pay'] > 0) {
                            $content .= "--混合支付支付宝退款  金额：" . $printdata['mix_refund_alipay_pay'] . "\r";
                        }
                        if ($printdata['mix_refund_sxf_pay'] > 0 && $printdata['sxfpay_show']) {
                            $content .= "-混合支付随行付退款  金额：" . $printdata['mix_refund_sxf_pay'] . "\r";
                        }
                    }
                }
                if($printdata['refund_yue_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',1])) {
                    $content .= "-余额退款     金额：" . $printdata['refund_yue_money'] . "\r";
                }
                if($printdata['refund_wx_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',2])) {
                    $content .= "-微信线上退款     金额：" . $printdata['refund_wx_money'] . "\r";
                }
                if($printdata['refund_alipay_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',3])) {
                    $content .= "-支付宝线上退款     金额：" . $printdata['refund_alipay_money'] . "\r";
                }
                if($printdata['refund_sxf_money'] > 0 && $printdata['sxfpay_show'] &&  in_array($printdata['search_paytype'] ,['',81])) {
                    $content .= "-随行付退款     金额：" . $printdata['refund_sxf_money'] . "\r";
                }
                if($printdata['refund_douyin_hexaio_money'] > 0 && $printdata['douyinhx_show'] &&  in_array($printdata['search_paytype'] ,['',121])) {
                    $content .= "-抖音核销券退款     金额：" . $printdata['refund_douyin_hexaio_money'] . "\r";
                }
                if(getcustom('restaurant_cashdesk_custom_pay',$cashier_info['aid'])){
                    if($printdata['refund_custom_list']){
                        foreach($printdata['refund_custom_list'] as $ckey=>$cval){
                            if($cval['refund_money'] > 0 && in_array($printdata['search_paytype'] ,['',$cval['paytypeid']])){
                                $content .=  "-".$cval['title']."退款      金额：".$cval['refund_money']."\r";
                            }
                        }
                    }
                }

                if(false){
                    $content .=  "      -银行卡     金额：0.00\r";
                    $content .=  "      -抖音团购   金额：0.00\r";
                    $content .=  "      -美团团购\r";
                }
                $content .=  "--------------------------------\r";
                $content .=  "<FB>营业额汇总（包含会员储值与会员消费）：".$printdata['all_yingyee_money']."</FB> \r";
                $content .=  "<FB>营业额汇总（仅不含会员储值）：".$printdata['yingyee_money']."</FB> \r";
                $content .=  "<FB>收款汇总（仅不含会员余额消费）：".$printdata['total_in_money']."</FB> \r";
//                $content .=  "<FB>收款汇总：".$printdata['all_total_in_money']."</FB> \r";
                $content .=  "<FB>余额支付汇总（线上+线下）：".$printdata['all_yue_money']."</FB> \r";
                if (false){
                    $content .=  "  -现金           金额：0.00\r";
                    $content .=  "  -随行付         金额：0.00\r";
                    $content .=  "  -微信           金额：0.00\r";
                    $content .=  "  -支付宝         金额：0.00\r";
                    $content .=  "  -银行卡         金额：0.00\r";
                    $content .=  "  -退款明细       金额：0.00\r";
                    $content .=  "      -现金       金额：0.00\r";
                    $content .=  "      -随行付     金额：0.00\r";
                    $content .=  "      -微信       金额：0.00\r";
                    $content .=  "      -支付宝     金额：0.00\r";
                    $content .=  "      -银行卡     金额：0.00\r";
                }
                if(false){
                    $content .=  "———————————————\r";
                    $content .=  "<FB>钱箱预留：0.00</FB>\r";
                    $content .=  "<FB>存入备用金：0.00</FB>\r";
                }
                if(false){
                    $content .=  "<FB>应有现金：0.00</FB>\r";
                    $content .=  "———————————————\r";
                    $content .=  "<FB>上交现金：0.00</FB>\r";
                    $content .=  "<FB>钱箱留存：0.00</FB>\r";
                }
                $content .=  "───────────────\r";
                $content .=  "<FB>打印日期：".date('Y-m-d H:i:s')."</FB>\r";
                $content .= "\r\r";
                $rs = \app\common\Wifiprint::yilianyun_print($machine['client_id'],$machine['client_secret'],$machine['access_token'],$machine['machine_code'],$machine['msign'],$content);
                if($rs['status'] == 1){
                    $printnum++;
                }else{
                    $failmsg .= self::printFailMsg($cashier_info['aid'],$cashier_info['bid'] ?? 0,['ordernum'=>$printdata['title']],'jiaoban','易联云',$rs);
                }
            }elseif ($machine['type']==1){ //飞鹅
                $content = $printdata['title']."<BR>";
                $content .=  "--------------------------------<BR>";
                if($printdata['cashdesk_user']){
                    $content .=  "当前账号：".$printdata['cashdesk_user']."<BR>";
                    $content .=  "--------------------------------<BR>";
                }
                $content .=  "登录时间：".$printdata['logintime']."<BR>";
                $content .=  "--------------------------------<BR>";
                $content .=  "交班时间：".$printdata['jiaobantime']."<BR>";
                $content .=  "--------------------------------<BR>";
                $content .=  "订单总数：".$printdata['total_ordercount']."<BR>";
                $content .=  "   收银机订单数：".$printdata['cashdesk_ordercount']."<BR>";
                $content .=  "   线上订单数：".$printdata['online_ordercount']."<BR>";
                $content .=  "--------------------------------<BR>";
                $content .=  "<BOLD>收银机营业额： ".$printdata['today_total_money']."</BOLD> <BR>";
                if($printdata['cashpay_show'] && $printdata['today_cash_money']>0 && in_array($printdata['search_paytype'] ,['',0])){
                    $content .=  "-现金支付         金额：".$printdata['today_cash_money']."<BR>";
                }
                if($printdata['yuepay_show'] && $printdata['today_yue_money']>0 && in_array($printdata['search_paytype'] ,['',1])){
                    $content .=  "-余额支付         金额：".$printdata['today_yue_money']."<BR>";
                }
                if(getcustom('restaurant_cashdesk_mix_pay',$cashier_info['aid'])){
                    if(in_array($printdata['search_paytype'] ,['',0])){
                        if($printdata['mix_wx_pay'] > 0) {
                            $content .= "--混合支付微信     金额：" . $printdata['mix_wx_pay'] . "<BR>";
                        }
                        if($printdata['mix_alipay_pay'] > 0) {
                            $content .= "--混合支付支付宝    金额：" . $printdata['mix_alipay_pay'] . "<BR>";
                        }
                        if($printdata['mix_sxf_pay'] > 0 && $printdata['sxfpay_show']) {
                            $content .= "--混合支付随行付   金额：" . $printdata['mix_sxf_pay'] . "<BR>";
                        }
                    }
                }
                if($printdata['sxfpay_show'] && $printdata['today_sxf_money']>0 && in_array($printdata['search_paytype'] ,['',81]) ){
                    $content .=  "-随行付支付        金额：".$printdata['today_sxf_money']."<BR>";
                }
                if($printdata['douyinhx_show'] && $printdata['today_douyin_hexaio_money']>0 && in_array($printdata['search_paytype'] ,['',121])){
                    $content .=  "-抖音核销          金额：".$printdata['today_douyin_hexaio_money']."<BR>";
                }
                if($printdata['wxpay_show'] && $printdata['today_wx_money'] > 0 && in_array($printdata['search_paytype'] ,['',2])) {
                    $content .= "-微信           金额：" . $printdata['today_wx_money'] . "<BR>";
                }
                if($printdata['alipay_show'] && $printdata['today_alipay_money'] > 0 && in_array($printdata['search_paytype'] ,['',3])) {
                    $content .= "-支付宝         金额：" . $printdata['today_alipay_money'] . "<BR>";
                }
                //自定义支付
                if(getcustom('restaurant_cashdesk_custom_pay',$cashier_info['aid'])){
                    if($printdata['today_custom_pay_list']){
                        foreach($printdata['today_custom_pay_list'] as $ckey=>$cval){
                            if($cval['money'] > 0 && in_array($printdata['search_paytype'] ,['',$cval['paytypeid']])){
                                $content .=  "-".$cval['title']."         金额：".$cval['money']."<BR>";
                            }
                        }
                    }
                }
                
                $content .=  "--------------------------------<BR>";
                $content .=  "<BOLD>线上营业额：".$printdata['online_total_money']."</BOLD> <BR>";
                if($printdata['online_yue_money'] > 0 && in_array($printdata['search_paytype'] ,['',1])) {
                    $content .= "-会员余额消费     金额：" . $printdata['online_yue_money'] . "<BR>";
                }
                if($printdata['online_wx_money'] > 0 && in_array($printdata['search_paytype'] ,['',2]) ) {
                    $content .= "-微信线上支付         金额：" . $printdata['online_wx_money'] . "<BR>";
                }
                if($printdata['online_alipay_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',3]) ) {
                    $content .= "-支付宝线上支付         金额：" . $printdata['online_alipay_money'] . "<BR>";
                }
                if($printdata['online_admin_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',0]) ) {
                    $content .= "-后台补录         金额：" . $printdata['online_admin_money'] . "<BR>";
                }
                $content .=  "--------------------------------<BR>";
                $content .=  "<BOLD>优惠金额（不参与其他统计）：-".$printdata['youhui_total']."</BOLD> <BR>";
                if($printdata['recharge_show']){
                    $content .=  "--------------------------------<BR>";
                    $content .=  "<BOLD>会员储值 (预付款)收款小计：".$printdata['recharge_total_money']."</BOLD> <BR>";
                    if($printdata['recharge_cash_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',0]) ) {
                        $content .= "-现金支付         金额：" . $printdata['recharge_cash_money'] . "<BR>";
                    }
                    if($printdata['recharge_sxf_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',81]) ) {
                        $content .= "-随行付支付    金额：" . $printdata['recharge_sxf_money'] . "<BR>";
                    }
                    if($printdata['recharge_wx_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',2]) ) {
                        $content .= "-微信线上支付    金额：" . $printdata['recharge_wx_money'] . "<BR>";
                    }
                    if($printdata['recharge_alipay_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',3]) ) {
                        $content .= "-支付宝上支付    金额：" . $printdata['recharge_alipay_money'] . "<BR>";
                    }
                }

                $content .=  "--------------------------------<BR>";
                $content .=  "<BOLD>退款总额：".$printdata['refund_total_money']."</BOLD> <BR>";
                if($printdata['refund_cash_money'] > 0 && in_array($printdata['search_paytype'] ,['',0])) {
                    $content .= "-现金退款       金额：" . $printdata['refund_cash_money'] . "<BR>";
                }
                if(getcustom('restaurant_cashdesk_mix_pay',$cashier_info['aid'])){
                    if(in_array($printdata['search_paytype'] ,['',0])) {
                        if ($printdata['mix_refund_wx_pay'] > 0) {
                            $content .= "--混合支付微信退款   金额：" . $printdata['mix_refund_wx_pay'] . "<BR>";
                        }
                        if ($printdata['mix_refund_alipay_pay'] > 0) {
                            $content .= "--混合支付支付宝退款  金额：" . $printdata['mix_refund_alipay_pay'] . "<BR>";
                        }
                        if ($printdata['mix_refund_sxf_pay'] > 0 && $printdata['sxfpay_show']) {
                            $content .= "--混合支付随行付退款  金额：" . $printdata['mix_refund_sxf_pay'] . "<BR>";
                        }
                    }
                }
                if($printdata['refund_yue_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',1])) {
                    $content .= "-余额退款     金额：" . $printdata['refund_yue_money'] . "<BR>";
                }
                if($printdata['refund_wx_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',2])) {
                    $content .= "-微信线上退款     金额：" . $printdata['refund_wx_money'] . "<BR>";
                }
                if($printdata['refund_alipay_money'] > 0 &&  in_array($printdata['search_paytype'] ,['',3])) {
                    $content .= "-支付宝线上退款     金额：" . $printdata['refund_alipay_money'] . "<BR>";
                }
                if($printdata['refund_sxf_money'] > 0 && $printdata['sxfpay_show'] &&  in_array($printdata['search_paytype'] ,['',81])) {
                    $content .= "-随行付退款     金额：" . $printdata['refund_sxf_money'] . "<BR>";
                }
                if($printdata['refund_douyin_hexaio_money'] > 0 && $printdata['douyinhx_show'] &&  in_array($printdata['search_paytype'] ,['',121])) {
                    $content .= "-抖音核销券退款     金额：" . $printdata['refund_douyin_hexaio_money'] . "<BR>";
                }
                if(getcustom('restaurant_cashdesk_custom_pay',$cashier_info['aid'])){
                    if($printdata['refund_custom_list']){
                        foreach($printdata['refund_custom_list'] as $ckey=>$cval){
                            if($cval['refund_money'] > 0 && in_array($printdata['search_paytype'] ,['',$cval['paytypeid']])){
                                $content .=  "-".$cval['title']."退款      金额：".$cval['refund_money']."<BR>";
                            }
                        }
                    }
                }
               
                if(false){
                    $content .=  "      -银行卡     金额：0.00<BR>";
                    $content .=  "      -抖音团购   金额：0.00<BR>";
                    $content .=  "      -美团团购<BR>";

                }
                //店内扫码
                if(false) {
                    $content .= "  -现金           金额：0.00<BR>";
                    $content .= "  -随行付         金额：0.00<BR>";
                    $content .= "  -微信           金额：0.00<BR>";
                    $content .= "  -支付宝         金额：0.00<BR>";
                    $content .= "  -银行卡         金额：0.00<BR>";
                    $content .= "  -退款明细       金额：0.00<BR>";
                    $content .= "      -现金       金额：0.00<BR>";
                    $content .= "      -随行付     金额：0.00<BR>";
                    $content .= "      -微信       金额：0.00<BR>";
                    $content .= "      -支付宝     金额：0.00<BR>";
                    $content .= "      -银行卡     金额：0.00<BR>";
                }
                if(false) {
                    $content .=  "───────────────<BR>";
                    $content .= "<BOLD>钱箱预留：0.00</BOLD><BR>";
                    $content .= "<BOLD>存入备用金：0.00</BOLD><BR>";
                }
                $content .=  "--------------------------------<BR>";
                $content .=  "<BOLD>营业额汇总（包含会员储值与会员消费）：".$printdata['all_yingyee_money']."</BOLD><BR>";
                $content .=  "<BOLD>营业额汇总（仅不含会员储值）：".$printdata['yingyee_money']."</BOLD><BR>";

                $content .=  "<BOLD>收款汇总（仅不含会员余额消费）：".$printdata['total_in_money']."</BOLD><BR>";
//                $content .=  "<BOLD>收款汇总：".$printdata['all_total_in_money']."</BOLD><BR>";
                $content .=  "<BOLD>余额支付汇总（线上+线下）：".$printdata['all_yue_money']."</BOLD><BR>";
                
                if(false) {
                    $content .=  "<BOLD>应有现金：0.00</BOLD><BR>";
                    $content .=  "<BOLD>上交现金：0.00</BOLD><BR>";
                    $content .=  "<BOLD>钱箱留存：0.00</BOLD><BR>";
                }
                $content .=  "───────────────<BR>";
                $content .=  "<BOLD>打印日期：".date('Y-m-d H:i:s')."</BOLD><BR>";
                $content .= "<BR><BR>";
                $rs = \app\common\Wifiprint::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,$machine['machine_type']);
                if(($rs['status'] ?? 0) == 1){
                    $printnum++;
                }else{
                    $failmsg .= self::printFailMsg($cashier_info['aid'],$cashier_info['bid'] ?? 0,['ordernum'=>$printdata['title']],'jiaoban','飞鹅',$rs);
                }
            }
            elseif ($machine['type']==4){ //芯烨
                if (getcustom('sys_print_xinye', $cashier_info['aid'])) {
                    $content = $printdata['title'] . "<BR>";
                    $content .= "--------------------------------<BR>";
                    if ($printdata['cashdesk_user']) {
                        $content .= "当前账号：" . $printdata['cashdesk_user'] . "<BR>";
                        $content .= "--------------------------------<BR>";
                    }
                    $content .= "登录时间：" . $printdata['logintime'] . "<BR>";
                    $content .= "--------------------------------<BR>";
                    $content .= "交班时间：" . $printdata['jiaobantime'] . "<BR>";
                    $content .= "--------------------------------<BR>";
                    $content .= "订单总数：" . $printdata['total_ordercount'] . "<BR>";
                    $content .= "   收银机订单数：" . $printdata['cashdesk_ordercount'] . "<BR>";
                    $content .= "   线上订单数：" . $printdata['online_ordercount'] . "<BR>";
                    $content .= "--------------------------------<BR>";
                    $content .= "<BOLD>收银机营业额： " . $printdata['today_total_money'] . "<BR></BOLD> ";
                    if ($printdata['cashpay_show'] && $printdata['today_cash_money'] > 0 && in_array($printdata['search_paytype'], ['', 0])) {
                        $content .= "-现金支付         金额：" . $printdata['today_cash_money'] . "<BR>";
                    }
                    if ($printdata['yuepay_show'] && $printdata['today_yue_money'] > 0 && in_array($printdata['search_paytype'], ['', 1])) {
                        $content .= "-余额支付         金额：" . $printdata['today_yue_money'] . "<BR>";
                    }
                    if (getcustom('restaurant_cashdesk_mix_pay',$cashier_info['aid'])) {
                        if (in_array($printdata['search_paytype'], ['', 0])) {
                            if ($printdata['mix_wx_pay'] > 0) {
                                $content .= "--混合支付微信     金额：" . $printdata['mix_wx_pay'] . "<BR>";
                            }
                            if ($printdata['mix_alipay_pay'] > 0) {
                                $content .= "--混合支付支付宝    金额：" . $printdata['mix_alipay_pay'] . "<BR>";
                            }
                            if ($printdata['mix_sxf_pay'] > 0 && $printdata['sxfpay_show']) {
                                $content .= "--混合支付随行付   金额：" . $printdata['mix_sxf_pay'] . "<BR>";
                            }
                        }
                    }
                    if ($printdata['sxfpay_show'] && $printdata['today_sxf_money'] > 0 && in_array($printdata['search_paytype'], ['', 81])) {
                        $content .= "-随行付支付        金额：" . $printdata['today_sxf_money'] . "<BR>";
                    }
                    if ($printdata['douyinhx_show'] && $printdata['today_douyin_hexaio_money'] > 0 && in_array($printdata['search_paytype'], ['', 121])) {
                        $content .= "-抖音核销          金额：" . $printdata['today_douyin_hexaio_money'] . "<BR>";
                    }
                    if ($printdata['wxpay_show'] && $printdata['today_wx_money'] > 0 && in_array($printdata['search_paytype'], ['', 2])) {
                        $content .= "-微信           金额：" . $printdata['today_wx_money'] . "<BR>";
                    }
                    if ($printdata['alipay_show'] && $printdata['today_alipay_money'] > 0 && in_array($printdata['search_paytype'], ['', 3])) {
                        $content .= "-支付宝         金额：" . $printdata['today_alipay_money'] . "<BR>";
                    }//自定义支付
                    if (getcustom('restaurant_cashdesk_custom_pay',$cashier_info['aid'])) {
                        if ($printdata['today_custom_pay_list']) {
                            foreach ($printdata['today_custom_pay_list'] as $ckey => $cval) {
                                if ($cval['money'] > 0 && in_array($printdata['search_paytype'], ['', $cval['paytypeid']])) {
                                    $content .= "-" . $cval['title'] . "         金额：" . $cval['money'] . "<BR>";
                                }
                            }
                        }
                    }
                    $content .= "--------------------------------<BR>";
                    $content .= "<BOLD>线上营业额：" . $printdata['online_total_money'] . "<BR></BOLD> ";
                    if ($printdata['online_yue_money'] > 0 && in_array($printdata['search_paytype'], ['', 1])) {
                        $content .= "-会员余额消费     金额：" . $printdata['online_yue_money'] . "<BR>";
                    }
                    if ($printdata['online_wx_money'] > 0 && in_array($printdata['search_paytype'], ['', 2])) {
                        $content .= "-微信线上支付         金额：" . $printdata['online_wx_money'] . "<BR>";
                    }
                    if ($printdata['online_alipay_money'] > 0 && in_array($printdata['search_paytype'], ['', 3])) {
                        $content .= "-支付宝线上支付         金额：" . $printdata['online_alipay_money'] . "<BR>";
                    }
                    if ($printdata['online_admin_money'] > 0 && in_array($printdata['search_paytype'], ['', 0])) {
                        $content .= "-后台补录         金额：" . $printdata['online_admin_money'] . "<BR>";
                    }
                    $content .= "-------------------------------<BR>";
                    $content .= "<BOLD>优惠金额（不参与其他统计）：    -" . $printdata['youhui_total'] . "</BOLD> <BR>";
                    if ($printdata['recharge_show']) {
                        $content .= "--------------------------------<BR>";
                        $content .= "<BOLD>会员储值 (预付款)收款小计：      " . $printdata['recharge_total_money'] . "</BOLD> <BR>";
                        if ($printdata['recharge_cash_money'] > 0 && in_array($printdata['search_paytype'], ['', 0])) {
                            $content .= "-现金支付         金额：" . $printdata['recharge_cash_money'] . "<BR>";
                        }
                        if ($printdata['recharge_sxf_money'] > 0 && in_array($printdata['search_paytype'], ['', 81])) {
                            $content .= "-随行付支付    金额：" . $printdata['recharge_sxf_money'] . "<BR>";
                        }
                        if ($printdata['recharge_wx_money'] > 0 && in_array($printdata['search_paytype'], ['', 2])) {
                            $content .= "-微信线上支付    金额：" . $printdata['recharge_wx_money'] . "<BR>";
                        }
                        if ($printdata['recharge_alipay_money'] > 0 && in_array($printdata['search_paytype'], ['', 3])) {
                            $content .= "-支付宝上支付    金额：" . $printdata['recharge_alipay_money'] . "<BR>";
                        }
                    }
                    $content .= "--------------------------------<BR>";
                    $content .= "<BOLD>退款总额：" . $printdata['refund_total_money'] . "<BR></BOLD> ";
                    if ($printdata['refund_cash_money'] > 0 && in_array($printdata['search_paytype'], ['', 0])) {
                        $content .= "-现金退款       金额：" . $printdata['refund_cash_money'] . "<BR>";
                    }
                    if (getcustom('restaurant_cashdesk_mix_pay',$cashier_info['aid'])) {
                        if (in_array($printdata['search_paytype'], ['', 0])) {
                            if ($printdata['mix_refund_wx_pay'] > 0) {
                                $content .= "--混合支付微信退款   金额：" . $printdata['mix_refund_wx_pay'] . "<BR>";
                            }
                            if ($printdata['mix_refund_alipay_pay'] > 0) {
                                $content .= "--混合支付支付宝退款  金额：" . $printdata['mix_refund_alipay_pay'] . "<BR>";
                            }
                            if ($printdata['mix_refund_sxf_pay'] > 0 && $printdata['sxfpay_show']) {
                                $content .= "--混合支付随行付退款  金额：" . $printdata['mix_refund_sxf_pay'] . "<BR>";
                            }
                        }
                    }
                    if ($printdata['refund_yue_money'] > 0 && in_array($printdata['search_paytype'], ['', 1])) {
                        $content .= "-余额退款     金额：" . $printdata['refund_yue_money'] . "<BR>";
                    }
                    if ($printdata['refund_wx_money'] > 0 && in_array($printdata['search_paytype'], ['', 2])) {
                        $content .= "-微信线上退款     金额：" . $printdata['refund_wx_money'] . "<BR>";
                    }
                    if ($printdata['refund_alipay_money'] > 0 && in_array($printdata['search_paytype'], ['', 3])) {
                        $content .= "-支付宝线上退款     金额：" . $printdata['refund_alipay_money'] . "<BR>";
                    }
                    if ($printdata['refund_sxf_money'] > 0 && $printdata['sxfpay_show'] && in_array($printdata['search_paytype'], ['', 81])) {
                        $content .= "-随行付退款     金额：" . $printdata['refund_sxf_money'] . "<BR>";
                    }
                    if ($printdata['refund_douyin_hexaio_money'] > 0 && $printdata['douyinhx_show'] && in_array($printdata['search_paytype'], ['', 121])) {
                        $content .= "-抖音核销券退款     金额：" . $printdata['refund_douyin_hexaio_money'] . "<BR>";
                    }
                    if (getcustom('restaurant_cashdesk_custom_pay',$cashier_info['aid'])) {
                        if ($printdata['refund_custom_list']) {
                            foreach ($printdata['refund_custom_list'] as $ckey => $cval) {
                                if ($cval['refund_money'] > 0 && in_array($printdata['search_paytype'], ['', $cval['paytypeid']])) {
                                    $content .= "-" . $cval['title'] . "退款      金额：" . $cval['refund_money'] . "<BR>";
                                }
                            }
                        }
                    }
                    if (false) {
                        $content .= "      -银行卡     金额：0.00<BR>";
                        $content .= "      -抖音团购   金额：0.00<BR>";
                        $content .= "      -美团团购<BR>";

                    }//店内扫码
                    if (false) {
                        $content .= "  -现金           金额：0.00<BR>";
                        $content .= "  -随行付         金额：0.00<BR>";
                        $content .= "  -微信           金额：0.00<BR>";
                        $content .= "  -支付宝         金额：0.00<BR>";
                        $content .= "  -银行卡         金额：0.00<BR>";
                        $content .= "  -退款明细       金额：0.00<BR>";
                        $content .= "      -现金       金额：0.00<BR>";
                        $content .= "      -随行付     金额：0.00<BR>";
                        $content .= "      -微信       金额：0.00<BR>";
                        $content .= "      -支付宝     金额：0.00<BR>";
                        $content .= "      -银行卡     金额：0.00<BR>";
                    }
                    if (false) {
                        $content .= "───────────────<BR>";
                        $content .= "<BOLD>钱箱预留：0.00</BOLD><BR>";
                        $content .= "<BOLD>存入备用金：0.00</BOLD><BR>";
                    }
                    $content .= "-------------------------------<BR>";
                    $content .= "<BOLD>营业额汇总（包含会员储值与会员消费）：" . $printdata['all_yingyee_money'] . "<BR></BOLD>";
                    $content .= "<BOLD>营业额汇总（仅不含会员储值）：    " . $printdata['yingyee_money'] . "<BR></BOLD>";
                    $content .= "<BOLD>收款汇总（仅不含会员余额消费）：" . $printdata['total_in_money'] . "<BR></BOLD>";//                $content .=  "<BOLD>收款汇总：".$printdata['all_total_in_money']."</BOLD><BR>";
                    $content .= "<BOLD>余额支付汇总（线上+线下）：      " . $printdata['all_yue_money'] . "<BR></BOLD>";
                    if (false) {
                        $content .= "<BOLD>应有现金：0.00</BOLD><BR>";
                        $content .= "<BOLD>上交现金：0.00</BOLD><BR>";
                        $content .= "<BOLD>钱箱留存：0.00</BOLD><BR>";
                    }
                    $content .= "───────────────<BR>";
                    $content .= "<BOLD>打印日期：" . date('Y-m-d H:i:s') . "<BR></BOLD>";
                    $content .= "<BR><BR>";
                    $rs = self::xinye_print($machine['client_id'], $machine['client_secret'], $machine['machine_code'], $content, 1, 0, $machine['aid']);
                    if(($rs['status'] ?? 0) == 1){
                        $printnum++;
                    }else{
                        $failmsg .= self::printFailMsg($cashier_info['aid'],$cashier_info['bid'] ?? 0,['ordernum'=>$printdata['title']],'jiaoban','芯烨',$rs);
                    }
                }
            }
        }
        if($printnum == 0 && $failmsg){
            return ['status'=>0,'msg'=>'打印失败：'.rtrim($failmsg,'；')];
        }
        return ['status'=>1,'msg'=>'成功打印'.$printnum.'张'];
    }

    //普通收银台 交班打印
    public static function jiaobanPrintCashier($printdata=[]){
        $cashier_info = $printdata['cashier_info'];
        $jiaoban_print_ids =explode(',',$cashier_info['jiaoban_print_ids']);
        $printnum = 0;
        $failmsg = '';
        $where = [];
        $where[] = ['aid', '=', $cashier_info['aid']];
        $where[] = ['id', 'in', $jiaoban_print_ids];

        $machineList = Db::name('wifiprint_set')->where($where)->select()->toArray();
        if(empty($machineList)) {
            return ['status'=>0,'msg'=>'未配置交班打印机'];
        }

        foreach ($machineList as $machine) {
            if($machine['type'] ==0){  //易联云
                $content = $printdata['title']."\r";
                $content .=  "--------------------------------\r";
                $content .=  "Pos机：1\r";
                $content .=  "收银员：".$printdata['cashdesk_user']."\r";
                $content .=  "开始时间：".$printdata['logintime']."\r";
                $content .=  "结束时间：".$printdata['jiaobantime']."\r";
                $content .=  "———————————————\r";
                $content .=  "<FB>当班营业额，金额 ".$printdata['today_total_money']."</FB> \r";
                if($printdata['cashpay_show']){
                    $content .=  "  -现金           金额：".$printdata['today_cash_money']."\r";
                }
                if($printdata['yuepay_show']){
                    $content .=  "  -".t('会员',$cashier_info['aid'])."余额       金额：".$printdata['today_yue_money']."\r";
                }
                if($printdata['sxfpay_show']){
//                    $content .=  "  -随行付          金额：".$printdata['today_sxf_money']."\r";
                    $content .=  "  -随行付微信      金额：".$printdata['today_sxf_wx_money']."\r";
                    $content .=  "  -随行付支付宝    金额：".$printdata['today_sxf_alipay_money']."\r";
                }
                if($printdata['wxpay_show']){
                    $content .=  "  -微信           金额：".$printdata['today_wx_money']."\r";
                }
                if($printdata['alipay_show']) {
                    $content .= "  -支付宝         金额：" . $printdata['today_alipay_money'] . "\r";
                }
                if(false) {
                    $content .=  "  -银行卡         金额：0.00\r";
                    $content .=  "  -抖音团购       金额：0.00\r";
                    $content .=  "  -美团团购\r";
                }
                //自定义支付
                if(getcustom('restaurant_cashdesk_custom_pay',$cashier_info['aid'])){
                    if($printdata['today_custom_pay_list']){
                        foreach($printdata['today_custom_pay_list'] as $ckey=>$cval){
                            $content .=  "-".$cval['title']."         金额：".$cval['money']."\r";
                        }
                    }
                }
                $content .=  "  -退款明细\r";
                if($printdata['cashpay_show']) {
                    $content .= "      -现金       金额：" . $printdata['today_refund_cash_money'] . "\r";
                }
                if($printdata['sxfpay_show']) {
                    $content .= "      -随行付     金额：" . $printdata['today_refund_sxf_money'] . "\r";
                }
                if($printdata['wxpay_show']) {
                    $content .= "      -微信       金额：" . $printdata['today_refund_wx_money'] . "\r";
                }
                if($printdata['alipay_show']) {
                    $content .= "      -支付宝     金额：" . $printdata['today_refund_alipay_money'] . "\r";
                }
                if(false){
                    $content .=  "      -银行卡     金额：0.00\r";
                    $content .=  "      -抖音团购   金额：0.00\r";
                    $content .=  "      -美团团购\r";

                }
                //店内扫码
                $content .= "-店内扫码           金额：" . $printdata['today_scan_code_money'] . "\r";
                $content .=  "———————————————\r";
                if($printdata['recharge_show']) {
                    $total_recharge = $printdata['total_recharge'] > 0 ? $printdata['total_recharge'] : 0.00;
                    $content .= "<FB>会员储值（预付款）:" . $total_recharge . "</FB> \r";
                }
                if (false){
                    $content .=  "  -现金           金额：0.00\r";
                    $content .=  "  -随行付         金额：0.00\r";
                    $content .=  "  -微信           金额：0.00\r";
                    $content .=  "  -支付宝         金额：0.00\r";
                    $content .=  "  -银行卡         金额：0.00\r";
                    $content .=  "  -退款明细       金额：0.00\r";
                    $content .=  "      -现金       金额：0.00\r";
                    $content .=  "      -随行付     金额：0.00\r";
                    $content .=  "      -微信       金额：0.00\r";
                    $content .=  "      -支付宝     金额：0.00\r";
                    $content .=  "      -银行卡     金额：0.00\r";
                }
                if(false){
                    $content .=  "———————————————\r";
                    $content .=  "<FB>钱箱预留：0.00</FB>\r";
                    $content .=  "<FB>存入备用金：0.00</FB>\r";
                }
                $content .=  "———————————————\r";
                $content .=  "<FB>总收款（实收金额）：".$printdata['total_money']."</FB>\r";
                if(false){
                    $content .=  "<FB>应有现金：0.00</FB>\r";
                    $content .=  "———————————————\r";
                    $content .=  "<FB>上交现金：0.00</FB>\r";
                    $content .=  "<FB>钱箱留存：0.00</FB>\r";
                }
                $content .=  "———————————————\r";
                $content .=  "<FB>打印日期：".date('Y-m-d H:i:s')."</FB>\r";
                $content .= "\r\r";
                $rs = \app\common\Wifiprint::yilianyun_print($machine['client_id'],$machine['client_secret'],$machine['access_token'],$machine['machine_code'],$machine['msign'],$content);
                if($rs['status'] == 1){
                    $printnum++;
                }else{
                    $failmsg .= self::printFailMsg($cashier_info['aid'],$cashier_info['bid'] ?? 0,['ordernum'=>$printdata['title']],'jiaoban','易联云',$rs);
                }
            }elseif ($machine['type']==1){ //飞鹅
                $content = $printdata['title']."<BR>";
                $content .=  "--------------------------------<BR>";
                $content .=  "Pos机：1<BR>";
                $content .=  "收银员：".$printdata['cashdesk_user']."<BR>";
                $content .=  "开始时间：".$printdata['logintime']."<BR>";
                $content .=  "结束时间：".$printdata['jiaobantime']."<BR>";
                $content .=  "───────────────<BR>";
                $content .=  "<BOLD>当班营业额，金额 ".$printdata['today_total_money']."</BOLD> <BR>";
                if($printdata['cashpay_show'] ){
                    $content .=  "-现金           金额：".$printdata['today_cash_money']."<BR>";
                }
                if($printdata['yuepay_show']) {
                    $content .= "-" . t('会员',$cashier_info['aid']) . "余额       金额：" . $printdata['today_yue_money'] . "<BR>";
                }
                if($printdata['sxfpay_show'] ) {
//                    $content .= "-随行付         金额：" . $printdata['today_sxf_money'] . "<BR>";
                    $content .= "-随行付微信         金额：" . $printdata['today_sxf_wx_money'] . "<BR>";
                    $content .= "-随行付支付宝       金额：" . $printdata['today_sxf_alipay_money'] . "<BR>";
                }
                if($printdata['wxpay_show']) {
                    $content .= "-微信           金额：" . $printdata['today_wx_money'] . "<BR>";
                }
                if($printdata['alipay_show']) {
                    $content .= "-支付宝         金额：" . $printdata['today_alipay_money'] . "<BR>";
                }
                if(false){
                    $content .=  "-银行卡         金额：0.00<BR>";
                    $content .=  "-抖音团购       金额：0.00<BR>";
                    $content .=  "-美团团购<BR>";
                }
                //自定义支付
                if(getcustom('restaurant_cashdesk_custom_pay',$cashier_info['aid'])){
                    if($printdata['today_custom_pay_list']){
                        foreach($printdata['today_custom_pay_list'] as $ckey=>$cval){
                            $content .=  "-".$cval['title']."         金额：".$cval['money']."<BR>";
                        }
                    }
                }
                $content .=  "-退款明细<BR>";
                if($printdata['cashpay_show'] > 0) {
                    $content .= "      -现金       金额：" . $printdata['today_refund_cash_money'] . "<BR>";
                }
                if($printdata['sxfpay_show']) {
                    $content .= "      -随行付     金额：" . $printdata['today_refund_sxf_money'] . "<BR>";
                }
                if($printdata['wxpay_show']) {
                    $content .= "      -微信       金额：" . $printdata['today_refund_wx_money'] . "<BR>";
                }
                if($printdata['alipay_show']) {
                    $content .= "      -支付宝     金额：" . $printdata['today_refund_alipay_money'] . "<BR>";
                }
                if(false){
                    $content .=  "      -银行卡     金额：0.00<BR>";
                    $content .=  "      -抖音团购   金额：0.00<BR>";
                    $content .=  "      -美团团购<BR>";

                }
                //店内扫码
                $content .= "-店内扫码           金额：" . $printdata['today_scan_code_money'] . "<BR>";
                $content .=  "───────────────<BR>";
                if($printdata['recharge_show']){
                    $total_recharge = $printdata['total_recharge']>0?$printdata['total_recharge']:0.00;
                    $content .=  "<BOLD>预付款数据(会员储值): ".$total_recharge."</BOLD> <BR>";
                }
              
                if(false) {
                    $content .= "  -现金           金额：0.00<BR>";
                    $content .= "  -随行付         金额：0.00<BR>";
                    $content .= "  -微信           金额：0.00<BR>";
                    $content .= "  -支付宝         金额：0.00<BR>";
                    $content .= "  -银行卡         金额：0.00<BR>";
                    $content .= "  -退款明细       金额：0.00<BR>";
                    $content .= "      -现金       金额：0.00<BR>";
                    $content .= "      -随行付     金额：0.00<BR>";
                    $content .= "      -微信       金额：0.00<BR>";
                    $content .= "      -支付宝     金额：0.00<BR>";
                    $content .= "      -银行卡     金额：0.00<BR>";
                }
                if(false) {
                    $content .=  "───────────────<BR>";
                    $content .= "<BOLD>钱箱预留：0.00</BOLD><BR>";
                    $content .= "<BOLD>存入备用金：0.00</BOLD><BR>";
                }
                $content .=  "───────────────<BR>";
                $content .=  "<BOLD>总收款（今日实际收到金额）：".$printdata['total_money']."</BOLD><BR>";
                if(false) {
                    $content .=  "<BOLD>应有现金：0.00</BOLD><BR>";
                    $content .=  "<BOLD>上交现金：0.00</BOLD><BR>";
                    $content .=  "<BOLD>钱箱留存：0.00</BOLD><BR>";
                }
                $content .=  "───────────────<BR>";
                $content .=  "<BOLD>打印日期：".date('Y-m-d H:i:s')."</BOLD><BR>";
                $content .= "<BR><BR>";
                $rs = \app\common\Wifiprint::feie_print($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['msign'],$content,$machine['machine_type']);
                if(($rs['status'] ?? 0) == 1){
                    $printnum++;
                }else{
                    $failmsg .= self::printFailMsg($cashier_info['aid'],$cashier_info['bid'] ?? 0,['ordernum'=>$printdata['title']],'jiaoban','飞鹅',$rs);
                }
            }
        }
        if($printnum == 0 && $failmsg){
            return ['status'=>0,'msg'=>'打印失败：'.rtrim($failmsg,'；')];
        }
        return ['status'=>1,'msg'=>'成功打印'.$printnum.'张'];
    }
    public static function printModule(){
        return [
            'shop'=>'商城',
            'shop_weight'=>'称重',
            'restaurant'=>'餐饮',
        ];
    }

    //检查是否配置了某种打印机
    public static function checkWifiprintType($aid,$bid=-1,$type=0,$machineType=-1,$module=''){
        $where = [];
        if($bid!=='' && $bid>-1){
            $bid = $bid;
            $where[] = ['bid', '=', $bid];
        }
        $where[] = ['aid', '=', $aid];
        $where[] = ['status', '=', 1];
        if(is_numeric($machineType) && $machineType>-1){
            $where[] = ['machine_type', '=', $machineType];
        }
        $where[] = ['type', '=', $type];
        if(getcustom('wifiprint_bind_user',$aid) && defined('uid') && uid>0){
            //该管理员绑定的打印机
            $print_ids = Db::name('wifiprint_user')->where('aid',$aid)->where('bid',$bid)->where('uid',uid)->column('print_id');
            if(empty($print_ids)) $print_ids = [];
            $print_ids[] = -1;//没有绑定打印机
            $where[] = ['id','in',$print_ids];
        }
        if(getcustom('restaurant_wifiprint_yingmeiyun',$aid) && !empty($module)) {
            $where[] = ['module','=',$module];
        }
        $machine = db('wifiprint_set')->where($where)->find();
        return $machine;
    }
    public static function daqu_print($user,$ukey,$sn,$content,$voice=0,$aid=0){
        if(getcustom('sys_print_daqu',$aid)){
            //芯烨标签打印
            $postdata = [];
            $postdata['sn']        = $sn;
            if($voice){
                //播报音源 不传参数视为不播报语音，只打印小票;
                $postdata['voice'] = $voice;
            }
            $postdata['content']   = $content;


            $uid  = uniqid('rxid');
            $time = time();
            $json = json_encode($postdata);
            $str  = $uid . $user . $time . $ukey . $json;
            $md5  = md5($str);
            $header = [
                'Content-Type: application/json',
                "uid:" . $uid,
                "appid:" . $user,
                "stime:" . $time,
                "sign:" . $md5
            ];
            $rs = curl_post('https://iot-device.trenditiot.com/openapi/print', $json, 0,$header);
            $rs = json_decode($rs,true);
            if(!$rs){
                //请求失败或返回非json，补齐结构避免调用方取下标报错
                return ['status' => 0, 'code' => -1, 'msg' => '大趋接口请求失败'];
            }
            if($rs['code'] == 0){
                $rs['status'] = 1;
            }else{
                $rs['status'] = 0;
            }
            return $rs;
        }
    }
     public static function daqu_content($machine,$order=[],$type,$content='',$freight=[]){
        if(getcustom('sys_print_daqu',$order['aid'])){
            $content .= "<C><font# height=2 width=2>** ".$machine['title']." **</font#></C>";
            if($type=='shop_refund'){
                $content .= "<C>申请退款</C>";
                $order['refund_num'] = db('shop_refund_order_goods')->where('refund_orderid',$order['id'])->sum('refund_num');
                $originalOrder = Db::name('shop_order')->where('aid',$order['aid'])->where('id',$order['orderid'])->find();
                $order['num'] = db('shop_order_goods')->where('orderid',$order['orderid'])->sum('num');
                $replaceField = ['num','freight_text','freight_time','linkman','tel','area','address','paytime','paytype','product_type','customer_id'];
                foreach ($replaceField as $field){
                    $order[$field]  = $originalOrder[$field];
                }
            }else if($type=='collage_refund'){
                $content .= "<C>申请退款</C>";
                $order['refund_num'] = $order['num'];
            }

            //小票头部置顶：立即送达/预约标签 + 送达日期、时段（各占一行、居中放大）
            $content .= self::getPrintHeadBlock($order,$freight,$type,$machine['type'],'<BR><BR>');
            
            if($type=='maidan'){
                $content .= "订单标题：".$order['title']."<BR>";
            }
            $content .= "订单编号：".$order['ordernum']."<BR>";
            if($type=='cashier' || $type=='maidan'){
                //收银台无收货信息
            }else{
                $content .= self::getPrintFreight($order,$machine['type']);//配送方式/配送时间保留在小票顶部
            }
            $content .= "付款时间：".date('Y-m-d H:i:s',$order['paytime'])."<BR>";
            $content .= "付款方式：".$order['paytype']."<BR>";
            $content .="--------------------------------<BR>";//商品前虚线，与易联云、飞鹅格式统一
            if($type=='maidan'){
                //买单没有商品信息
            }elseif($type=='cycle'){
                $content .= "商品名称     数量     期数     总价<BR>";
            }else{
                $content .= "商品名称     数量     总价<BR>";
            }
            //\app\common\Order::hasOrderGoodsTable($type) 判断是否有order goods表
            if($type == 'shop'){
                $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                foreach($ordergoods as $item){
                    $content .= "<font# bolder=1>".$item['name']."(".$item['ggname'].")</font#>   ".$item['num']."  ".$item['totalprice']."<BR>";
                }
            }elseif($type == 'shop_refund'){
                $ordergoods = db($type.'_order_goods')->where('refund_orderid',$order['id'])->select()->toArray();
                foreach($ordergoods as $item){
                    $content .= "<font# bolder=1>".$item['name']."(".$item['ggname'].")</font#>   ".$item['refund_num']."  ".$item['refund_money']."<BR>";
                }
            }elseif($type=='cycle'){
                $content .= "<font# bolder=1>".$order['proname']."(".$order['ggname'].")</font#>   ".$order['num']."   ".$order['qsnum']."  ".$order['totalprice']."<BR>";
            }elseif($type=='collage'){
                $content .= "<font# bolder=1>".$order['proname']."(".$order['ggname'].")</font#>   ".$order['num']."  ".$order['totalprice']."<BR>";
            }elseif($type=='lucky_collage'){
                $content .= "<font# bolder=1>".$order['proname']."(".$order['ggname'].")</font#>   ".$order['num']."  ".$order['totalprice']."<BR>";
            }elseif($type=='seckill'){
                $content .= "<font# bolder=1>".$order['proname']."(".$order['ggname'].")</font#>   ".$order['num']."  ".$order['totalprice']."<BR>";
            }elseif($type=='kanjia'){
                $content .= "".$order['proname']."  1  ".$order['totalprice']."<BR>";
            }elseif($type=='tuangou'){
                $content .= "".$order['proname']."  ".$order['num']."  ".$order['totalprice']."<BR>";
            }elseif($type=='scoreshop'){
                $ordergoods = db('scoreshop_order_goods')->where('orderid',$order['id'])->select()->toArray();
                foreach($ordergoods as $item){
                    if($item['totalmoney'] > 0 && $item['totalscore'] > 0){
                        $price = $item['totalmoney']."元+".floatval($item['totalscore']).t('积分',$order['aid']);
                    }elseif($item['totalmoney'] > 0){
                        $price = $item['totalmoney']."元";
                    }else{
                        $price = floatval($item['totalscore']).t('积分',$order['aid']);
                    }
                    $content .= "<font# bolder=1>".$item['name']."</font#>   ".$item['num']."  ".$price."<BR>";
                }
            }elseif($type == 'cashier'){
                $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                foreach($ordergoods as $item){
                    $content .= "<font# bolder=1>".$item['proname']."(".$item['ggname'].")</font#>   ".$item['num']."  ".$item['totalprice']."<BR>";
                }
                $order['message'] = $order['remark'];
            }elseif($type == 'collage_refund'){
                $content .= "<font# bolder=1>".$order['proname']."(".$order['ggname'].")</font#>   ".$order['num']."  ".$order['refund_money']."<BR>";
            }
            //金额明细：参考后台订单详情，统一左对齐
            $content .= self::getPrintAmount($order,$type,'<BR>');
            //备注统一放在金额之后
            if($order['message']){
                $content .= "备注：<font# height=2 width=2>".$order['message']."</font#><BR><BR>";
            }
            if($order['formdata']) {
                foreach ($order['formdata'] as $formdata) {
                    if($formdata[2] != 'upload') {
                        if($formdata[0] == '备注') {
                            $content .= $formdata[0]."：<font# height=2 width=2>".$formdata[1]."</font#><BR>";
                        } else {
                            $content .= $formdata[0]."：".$formdata[1]."<BR>";
                        }
                    }
                }
            }
            //收货信息在小票底部输出
            if($type=='cashier' || $type=='maidan'){
                //收银台无收货信息
            }else{
                $content .= self::getPrintConsignee($order,$machine['type']);
            }
            return $content;
        }
    }
    public static function xinye_print($user,$ukey,$sn,$content,$voice=1,$type=1,$aid=0){
        if(getcustom('sys_print_xinye',$aid)){
            //芯烨标签打印
            $postdata = [];
            $postdata['user']      = $user;
            $postdata['timestamp'] = time();
            $postdata['sign']      = sha1($user.$ukey.$postdata['timestamp']);
            $postdata['sn']        = $sn;
            $postdata['content']   = $content;
            //声音播放模式，0 为取消订单模式，1 为静音模式，2 为来单播放模式，3 为有用户申请退单了，默认为2 来单播放模式
//            $postdata['voice']     = $voice;  //先注释 走默认
            $header = [
                'Content-Type: application/json;charset=UTF-8'
            ];
            if($type == 1){
                $url = 'https://open.xpyun.net/api/openapi/xprinter/printLabel';
            }else{
                $url = 'https://open.xpyun.net/api/openapi/xprinter/print';
            }
            $rs = curl_post($url, json_encode($postdata), 0,$header);
            $rs = json_decode($rs,true);
            if(!$rs){
                //请求失败或返回非json，补齐结构避免调用方取下标报错
                return ['status' => 0, 'code' => -1, 'msg' => '芯烨接口请求失败'];
            }
            if($rs['code'] == 0){
                $rs['status'] = 1;
            }else{
                $rs['status'] = 0;
            }
            return $rs;
        }
    }
    //清空待打印队列（按打印机类型分发到各厂商云端接口）
    public static function clearQueue($machine){
        $type = $machine['type'];
        if($type==0){
            if(!$machine['access_token']) return ['status'=>0,'msg'=>'Access Token缺失，请重新保存打印机'];
            return self::yilianyun_clearQueue($machine['client_id'],$machine['client_secret'],$machine['access_token'],$machine['machine_code']);
        }elseif($type==1){
            return self::feie_clearQueue($machine['client_id'],$machine['client_secret'],$machine['machine_code']);
        }elseif($type==2){
            if(!getcustom('restaurant_wifiprint_yingmeiyun',$machine['aid'])) return ['status'=>0,'msg'=>'暂不支持'];
            return \app\custom\Yingmeiyun::cancelNotPrintTask($machine['client_id'],$machine['client_secret'],$machine['machine_code']);
        }elseif($type==3){
            return self::daqu_clearQueue($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['aid']);
        }elseif($type==4){
            return self::xinye_clearQueue($machine['client_id'],$machine['client_secret'],$machine['machine_code'],$machine['aid']);
        }
        return ['status'=>0,'msg'=>'暂不支持'];
    }
    /**
     * 易联云：取消所有未打印订单（清空待打印队列）
     * 官方文档：
     *   - 取消所有未打印订单 printer/cancelall：https://www.kancloud.cn/elind-dev/openapi/372526
     *   - 获取/刷新 Access Token oauth/oauth：https://www.kancloud.cn/elind-dev/openapi/371770
     * 返回码：error=0 成功；error=18 access_token已过期（自动调 oauth/oauth 重新授权后重试）
     */
    public static function yilianyun_clearQueue($client_id,$client_secret,$access_token,$machine_code){
        $data = [];
        $data['client_id'] = $client_id;
        $data['access_token'] = $access_token;
        $data['machine_code'] = $machine_code;
        $data['timestamp'] = time();
        $data['id'] = self::uuid4();
        $data['sign'] = md5($client_id.$data['timestamp'].$client_secret);
        $rs = request_post('https://open-api.10ss.net/printer/cancelall',$data);
        $rs = json_decode($rs,true);
        // access_token 过期，自动重新授权后重试
        if($rs && $rs['error']==18){
            $auth = [];
            $auth['client_id'] = $client_id;
            $auth['grant_type'] = 'client_credentials';
            $auth['scope'] = 'all';
            $auth['timestamp'] = time();
            $auth['id'] = self::uuid4();
            $auth['sign'] = md5($client_id.$auth['timestamp'].$client_secret);
            $authRs = request_post('https://open-api.10ss.net/oauth/oauth',$auth);
            $authRs = json_decode($authRs,true);
            if($authRs && $authRs['error']==0 && !empty($authRs['body']['access_token'])){
                $newToken = $authRs['body']['access_token'];
                Db::name('wifiprint_set')->where('client_id',$client_id)->update(['access_token'=>$newToken]);
                $data['access_token'] = $newToken;
                $data['timestamp'] = time();
                $data['id'] = self::uuid4();
                $data['sign'] = md5($client_id.$data['timestamp'].$client_secret);
                $rs = request_post('https://open-api.10ss.net/printer/cancelall',$data);
                $rs = json_decode($rs,true);
            }else{
                $msg = isset($authRs['error_description'])?$authRs['error_description']:'请检查应用ID与密钥';
                return ['status'=>0,'msg'=>'自动授权失败：'.$msg];
            }
        }
        if($rs && $rs['error']==0){
            return ['status'=>1,'msg'=>'清空成功'];
        }
        return ['status'=>0,'msg'=> isset($rs['error_description'])?$rs['error_description']:'清空失败'];
    }
    /**
     * 飞鹅：清空待打印队列（Open_delPrinterSqs）
     * 官方文档：http://help.feieyun.com/document.php （清空待打印队列 Open_delPrinterSqs）
     */
    public static function feie_clearQueue($user,$ukey,$sn){
        $postdata = [];
        $postdata['user'] = $user;
        $postdata['stime'] = time();
        $postdata['sig'] = sha1($user.$ukey.$postdata['stime']);
        $postdata['apiname'] = 'Open_delPrinterSqs';
        $postdata['sn'] = $sn;
        $rs = request_post('http://api.feieyun.cn/Api/Open/',$postdata);
        $rs = json_decode($rs,true);
        if($rs && $rs['ret']==0){
            return ['status'=>1,'msg'=>'清空成功'];
        }
        return ['status'=>0,'msg'=> isset($rs['msg'])?$rs['msg']:'清空失败'];
    }
    /**
     * 大趋：清空设备待打印队列（openapi/cleanWaitingQueue）
     * 官方文档：https://doc.trenditiot.com/docs/API文档/清空设备待打印队列
     * 请求：POST /openapi/cleanWaitingQueue，参数 sn；响应 code=0 成功，message 为错误信息
     */
    public static function daqu_clearQueue($user,$ukey,$sn,$aid=0){
        if(!getcustom('sys_print_daqu',$aid)) return ['status'=>0,'msg'=>'暂不支持'];
        $postdata = [];
        $postdata['sn'] = $sn;
        $uid  = uniqid('rxid');
        $time = time();
        $json = json_encode($postdata);
        $str  = $uid.$user.$time.$ukey.$json;
        $md5  = md5($str);
        $header = [
            'Content-Type: application/json',
            "uid:".$uid,
            "appid:".$user,
            "stime:".$time,
            "sign:".$md5
        ];
        $rs = curl_post('https://iot-device.trenditiot.com/openapi/cleanWaitingQueue',$json,0,$header);
        $rs = json_decode($rs,true);
        if($rs && $rs['code']==0){
            return ['status'=>1,'msg'=>'清空成功'];
        }
        return ['status'=>0,'msg'=> isset($rs['message'])?$rs['message']:'清空失败'];
    }
    /**
     * 芯烨：清空待打印队列（xprinter/delPrinterQueue）
     * 官方文档：https://www.xpyun.net/open/ （芯烨云开放平台，接口7.清空待打印队列）
     * 请求：POST open.xpyun.net/api/openapi/xprinter/delPrinterQueue，参数 user/timestamp/sign/sn；响应 code=0 成功
     */
    public static function xinye_clearQueue($user,$ukey,$sn,$aid=0){
        if(!getcustom('sys_print_xinye',$aid)) return ['status'=>0,'msg'=>'暂不支持'];
        $postdata = [];
        $postdata['user'] = $user;
        $postdata['timestamp'] = time();
        $postdata['sign'] = sha1($user.$ukey.$postdata['timestamp']);
        $postdata['sn'] = $sn;
        $header = ['Content-Type: application/json;charset=UTF-8'];
        $rs = curl_post('https://open.xpyun.net/api/openapi/xprinter/delPrinterQueue',json_encode($postdata),0,$header);
        $rs = json_decode($rs,true);
        if($rs && $rs['code']==0){
            return ['status'=>1,'msg'=>'清空成功'];
        }
        return ['status'=>0,'msg'=> isset($rs['msg'])?$rs['msg']:'清空失败'];
    }
    public static function xinye_content($machine,$order=[],$type,$content='',$params=[],$freight=[]){
        if(getcustom('sys_print_xinye',$order['aid'])){
            if($type =='recharge' && $params['opttype'] =='recharge'){
                //充值订单打印 ，直接重置
                $content= self::getRechargeContent($order,$machine['type']);
                return  $content ;
            }
            if($type =='recharge' && $params['opttype'] =='recharge_refund'){
                //充值订单打印 ，直接重置
                $content= self::getRechargeRefundContent($order,$machine['type'],$params['un']);
                return  $content ;
            }
            $content .= "<CB>** ".$machine['title']." **</CB>";
            if($type=='shop_refund'){
                $content .= "<C>申请退款</C>";
                //$ordergoods = db('shop_refund_order_goods')->where('refund_orderid',$order['id'])->select()->toArray();
                $order['refund_num'] = db('shop_refund_order_goods')->where('refund_orderid',$order['id'])->sum('refund_num');
                $originalOrder = Db::name('shop_order')->where('aid',$order['aid'])->where('id',$order['orderid'])->find();
                $order['num'] = db('shop_order_goods')->where('orderid',$order['orderid'])->sum('num');
                $replaceField = ['num','freight_text','freight_time','linkman','tel','area','address','paytime','paytype','product_type','customer_id'];
                foreach ($replaceField as $field){
                    $order[$field]  = $originalOrder[$field];
                }
            }elseif($type=='collage_refund'){
                $content .= "<C>申请退款</C>";
                $order['refund_num'] = $order['num'];
            }
            //小票头部置顶：立即送达/预约标签 + 送达日期、时段（各占一行、居中放大）
            $content .= self::getPrintHeadBlock($order,$freight,$type,$machine['type'],'<BR><BR>');
            
            if($type=='maidan'){
                $content .= "订单标题：".$order['title']."<BR>";
            }
            $content .= "订单编号：".$order['ordernum']."<BR>";
            if($type=='cashier' || $type=='maidan'){
                //收银台无收货信息
            }else{
                $content .= self::getPrintFreight($order,$machine['type']);//配送方式/配送时间保留在小票顶部
            }
            $content .= "付款时间：".date('Y-m-d H:i:s',$order['paytime'])."<BR>";
            $content .= "付款方式：".$order['paytype']."<BR>";
            $content .="--------------------------------<BR>";//商品前虚线，与易联云、飞鹅格式统一
            if($type=='maidan'){
                //买单没有商品信息
            }elseif($type=='cycle'){
                $content .= "商品名称     数量     期数     总价<BR>";
            }else{
                $content .= "商品名称     数量     总价<BR>";
            }
            //\app\common\Order::hasOrderGoodsTable($type) 判断是否有order goods表
            if($type == 'shop'){
                $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                foreach($ordergoods as $item){
                    $content .= "<BOLD>".$item['name']."(".$item['ggname'].")</BOLD>   ".$item['num']."  ".$item['totalprice']."<BR>";
                }
            }elseif($type == 'shop_refund'){
                $ordergoods = db($type.'_order_goods')->where('refund_orderid',$order['id'])->select()->toArray();
                foreach($ordergoods as $item){
                    $content .= "<BOLD>".$item['name']."(".$item['ggname'].")</BOLD>   ".$item['refund_num']."  ".$item['refund_money']."<BR>";
                }
            }elseif($type=='cycle'){
                $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."   ".$order['qsnum']."  ".$order['totalprice']."<BR>";
            }elseif($type=='collage'){
                $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".$order['totalprice']."<BR>";
            }elseif($type=='lucky_collage'){
                $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".$order['totalprice']."<BR>";
            }elseif($type=='seckill'){
                $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".$order['totalprice']."<BR>";
            }elseif($type=='kanjia'){
                $content .= "".$order['proname']."  1  ".$order['totalprice']."<BR>";
            }elseif($type=='tuangou'){
                $content .= "".$order['proname']."  ".$order['num']."  ".$order['totalprice']."<BR>";
            }elseif($type=='scoreshop'){
                $ordergoods = db('scoreshop_order_goods')->where('orderid',$order['id'])->select()->toArray();
                foreach($ordergoods as $item){
                    if($item['totalmoney'] > 0 && $item['totalscore'] > 0){
                        $price = $item['totalmoney']."元+".floatval($item['totalscore']).t('积分',$order['aid']);
                    }elseif($item['totalmoney'] > 0){
                        $price = $item['totalmoney']."元";
                    }else{
                        $price = floatval($item['totalscore']).t('积分',$order['aid']);
                    }
                    $content .= "<BOLD>".$item['name']."</BOLD>   ".$item['num']."  ".$price."<BR>";
                }
            }elseif($type == 'cashier'){
                $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
                foreach($ordergoods as $item){
                    $content .= "<BOLD>".$item['proname']."(".$item['ggname'].")</BOLD>   ".$item['num']."  ".$item['totalprice']."<BR>";
                }
                $order['message'] = $order['remark'];
            }elseif($type == 'collage_refund'){
                $content .= "<BOLD>".$order['proname']."(".$order['ggname'].")</BOLD>   ".$order['num']."  ".$order['refund_money']."<BR>";
            }
            //金额明细：参考后台订单详情，统一左对齐
            $content .= self::getPrintAmount($order,$type,'<BR>');
            //备注统一放在金额之后
            if($order['message']){
                $content .= "备注：<B>".$order['message']."<BR><BR></B>";
            }
            if($order['formdata']) {
                foreach ($order['formdata'] as $formdata) {
                    if($formdata[2] != 'upload') {
                        if($formdata[0] == '备注') {
                            $content .= $formdata[0]."：<B>".$formdata[1]."<BR></B>";
                        } else {
                            $content .= $formdata[0]."：".$formdata[1]."<BR>";
                        }
                    }
                }
            }
            //收货信息在小票底部输出
            if($type=='cashier' || $type=='maidan'){
                //收银台无收货信息
            }else{
                $content .= self::getPrintConsignee($order,$machine['type']);
            }
            return $content;
        }
    }
    //获取充值订单的打印内容 $machine_type 打印机类型
    public function getRechargeContent($order, $machine_type){
        if(getcustom('recharge_order_wifiprint',$order['aid'])){
            $member =Db::name('member')->alias('m')
                ->join('member_level ml','ml.id = m.levelid')
                ->where('m.aid',$order['aid'])
                ->where('m.id',$order['mid'])
                ->field('m.id,ml.name as level_name,m.money')->find();
            $content = '';
            if($machine_type ==1){//飞鹅
                $content .= "<CB>充值凭证</CB><BR>";
                $content .= "会员ID：".$member['id']."<BR>";
                $content .= "会员等级：".$member['level_name']."<BR>";
                if($order['uid'] > 0){
                    $content .= "收银员 ID：".$order['uid']."<BR>";
                }else{
                    $content .= "收银员 ID：消费者线上充值<BR>";
                }
                $content .= '-----------------------------<BR>';
                $content .= '付款时间：'.date('Y-m-d H:i:s',$order['paytime'])."<BR>";
                $content .= '充值订单号：'.$order['ordernum']."<BR>";
                $content .= '付款方式：'.$order['paytype']."<BR>";
                if($order['paynum'] && $order['paynum'] !=1){
                    $content .= '付款单号：'.$order['ordernum']."<BR>";
                }
                $content .= "-----------------------------<BR>";
                $content .= "本次充值金额:<BR>";
                $content .= "<B>".$order['money']."元</B><BR>";
                $content .= '本次赠送金额:'.$order['give_money']."元<BR>";
                $totalmoney =  dd_money_format($order['money']+ $order['give_money'] );
                $content .= '合计到账:'.$totalmoney."元<BR>";
                $content .= "-----------------------------<BR>";
                $content .= "平台会员可用余额:<BR>";
                $content .= $member['money']."元<BR>";
                $content .= "-----------------------------<BR>";
                $content .= "更多优惠与福利请咨询店员";
            }elseif($machine_type ==0){//易联云
                $content .= "<FS><center>充值凭证</center></FS>\r";
                $content .= "会员ID：".$member['id']."\r";
                $content .= "会员等级：".$member['level_name']."\r";
                if($order['uid'] > 0){
                    $content .= "收银员 ID：".$order['uid']."\r";
                }else{
                    $content .= "收银员 ID：消费者线上充值\r";
                }
                $content .= "-----------------------------\r";
                $content .= '付款时间：'.date('Y-m-d H:i:s',$order['paytime'])."\r";
                $content .= '充值订单号：'.$order['ordernum']."\r";
                $content .= '付款方式：'.$order['paytype']."\r";
                if($order['paynum'] && $order['paynum'] !=1){
                    $content .= '付款单号：'.$order['ordernum']."\r";
                }
                $content .= "-----------------------------\r";
                $content .= "本次充值金额:\r";
                $content .= "<FS>".$order['money']."元</FS>\r";
                $content .= '本次赠送金额:'.$order['give_money']."元\r";
                $totalmoney =  dd_money_format($order['money']+ $order['give_money'] );
                $content .= '合计到账:'.$totalmoney."元\r";
                $content .= "-----------------------------\r";
                $content .= "平台会员可用余额:\r";
                $content .= $member['money']."元\r";
                $content .= "-----------------------------\r";
                $content .= "更多优惠与福利请咨询店员";
            } elseif($machine_type ==4){//芯烨
                $content .= "<CB>充值凭证<BR></CB>";
                $content .= "会员ID：".$member['id']."<BR>";
                $content .= "会员等级：".$member['level_name']."<BR>";
                if($order['uid'] > 0){
                    $content .= "收银员 ID：".$order['uid']."<BR>";
                }else{
                    $content .= "收银员 ID：消费者线上充值<BR>";
                }
                $content .= '-----------------------------<BR>';
                $content .= '付款时间：'.date('Y-m-d H:i:s',$order['paytime'])."<BR>";
                $content .= '充值订单号：'.$order['ordernum']."<BR>";
                $content .= '付款方式：'.$order['paytype']."<BR>";
                if($order['paynum'] && $order['paynum'] !=1){
                    $content .= '付款单号：'.$order['ordernum']."<BR>";
                }
                $content .= "-----------------------------<BR>";
                $content .= "本次充值金额:<BR>";
                $content .= "<B>".$order['money']."元<BR></B>";
                $content .= '本次赠送金额:'.$order['give_money']."元<BR>";
                $totalmoney =  dd_money_format($order['money']+ $order['give_money'] );
                $content .= '合计到账:'.$totalmoney."元<BR>";
                $content .= "-----------------------------<BR>";
                $content .= "平台会员可用余额:<BR>";
                $content .= $member['money']."元<BR>";
                $content .= "-----------------------------<BR>";
                $content .= "更多优惠与福利请咨询店员";
            }
            return $content;
        }
    }
    //充值退款打印
    public function getRechargeRefundContent($order, $machine_type,$un=''){
        if (getcustom('member_recharge_detail_refund',$order['aid'])){
            $member =Db::name('member')->alias('m')
                ->join('member_level ml','ml.id = m.levelid')
                ->where('m.aid',$order['aid'])
                ->where('m.id',$order['mid'])
                ->field('m.id,ml.name as level_name,m.money')->find();
            $content = '';
            if($machine_type ==1){//飞鹅
                $content .= "<CB>充值退款凭证</CB><BR>";
                $content .= "会员ID：".$member['id']."<BR>";
                $content .= "会员等级：".$member['level_name']."<BR>";
                $content .= "操作员 ID：".$un."<BR>";
                $content .= '操作时间：'.date('Y-m-d H:i:s',$order['refund_time'])."<BR>";
                $content .= '-----------------------------<BR>';
                $content .= '原充值单号：'.$order['ordernum']."<BR>";
                $content .= '原付款方式：'.$order['paytype']."<BR>";
                $content .= '原付款时间：'.date('Y-m-d H:i:s',$order['paytime'])."<BR>";
                $content .= '原实际支付金额：'.$order['money']."元<BR>";
                $content .= '原赠送金额:'.$order['give_money']."元<BR>";
                $totalmoney =  dd_money_format($order['money']+ $order['give_money'] );
                $content .= '原合计到账:'.$totalmoney."元<BR>";
                $content .= "-----------------------------<BR>";
                $content .= "依照双方签订的相关协议本次应退:<BR>";
                $content .= "<B>".$order['refund_money']."元</B><BR>";
                $out_refund_no = Db::name('wxrefund_log')->where('aid',$order['aid'])->where('ordernum',$order['ordernum'])->value('out_refund_no');
                if($out_refund_no){
                    $content .= "退款单号：".$out_refund_no."<BR>";
                } else{
                    $content .= "退款说明：已退回到原付款方式<BR>";
                }
                $content .= "-----------------------------<BR>";
                $content .= '退款后可用余额:'.$member['money']."元<BR>";
                $content .= '备注:<BR>';
                $content .= "<B>".$order['refund_reason']."</B><BR>";
               
            } 
            elseif($machine_type ==0){//易联云
                $content .= "<FS><center>充值退款凭证</center></FS>\r";
                $content .= "会员ID：".$member['id']."\r";
                $content .= "会员等级：".$member['level_name']."\r";
                $content .= "操作员 ID：".$un."\r";
                $content .= '操作时间：'.date('Y-m-d H:i:s',$order['refund_time'])."\r";
                $content .= "-----------------------------\r";
                $content .= '原充值单号：'.$order['ordernum']."\r";
                $content .= '原付款方式：'.$order['paytype']."\r";
                $content .= '原付款时间：'.date('Y-m-d H:i:s',$order['paytime'])."\r";
                $content .= '原实际支付金额：'.$order['money']."元\r";
                $content .= '原赠送金额:'.$order['give_money']."元\r";
                $totalmoney =  dd_money_format($order['money']+ $order['give_money'] );
                $content .= '原合计到账:'.$totalmoney."元\r";
                $content .= "-----------------------------\r";
                $content .= "依照双方签订的相关协议本次应退:\r";
                $content .= "<FS>".$order['refund_money']."元</FS>\r";
                $out_refund_no = Db::name('wxrefund_log')->where('aid',$order['aid'])->where('ordernum',$order['ordernum'])->value('out_refund_no');
                if($out_refund_no){
                    $content .= "退款单号：".$out_refund_no."\r";
                } else{
                    $content .= "退款说明：已退回到原付款方式\r";
                }
                $content .= "-----------------------------\r";
                $content .= '退款后可用余额:'.$member['money']."元\r";
                $content .= "备注:\r";
                $content .= "<FB>".$order['refund_reason']."</FB>\r";

            }elseif($machine_type ==4){//芯烨

                $content .= "<CB>充值退款凭证<BR></CB>";
                $content .= "会员ID：".$member['id']."<BR>";
                $content .= "会员等级：".$member['level_name']."<BR>";
                $content .= "操作员 ID：".$un."<BR>";
                $content .= '操作时间：'.date('Y-m-d H:i:s',$order['refund_time'])."<BR>";
                $content .= '-----------------------------<BR>';
                $content .= '原充值单号：'.$order['ordernum']."<BR>";
                $content .= '原付款方式：'.$order['paytype']."<BR>";
                $content .= '原付款时间：'.date('Y-m-d H:i:s',$order['paytime'])."<BR>";
                $content .= '原实际支付金额：'.$order['money']."元<BR>";
                $content .= '原赠送金额:'.$order['give_money']."元<BR>";
                $totalmoney =  dd_money_format($order['money']+ $order['give_money'] );
                $content .= '原合计到账:'.$totalmoney."元<BR>";
                $content .= "-----------------------------<BR>";
                $content .= "依照双方签订的相关协议本次应退:<BR>";
                $content .= "<B>".$order['refund_money']."元<BR></B>";
                $out_refund_no = Db::name('wxrefund_log')->where('aid',$order['aid'])->where('ordernum',$order['ordernum'])->value('out_refund_no');
                if($out_refund_no){
                    $content .= "退款单号：".$out_refund_no."<BR>";
                }else{
                    $content .= "退款说明：已退回到原付款方式<BR>";
                }
                $content .= "-----------------------------<BR>";
                $content .= '退款后可用余额:'.$member['money']."元<BR>";
                $content .= '备注:<BR>';
                $content .= "<B>".$order['refund_reason']."<BR></B>";
            }
            return $content;
        }
    }
    public static function  shopPeisongTmpl($type,$machine,$order){
        if(getcustom('shop_peisong_wifiprint_tmpl',$order['aid'])){
            $content = '';
            $tel =  substr_replace($order['tel'],'****',3,4); 
            $left_text = $machine['left_top_text'];
            $right_text = $machine['right_top_text'];
            $content .='<LR>'.$left_text.','.$right_text.'</LR>';
            $content .="\r";
            $content .= "<center>@@2 ** ".$machine['title']." **</center>\r";
            $content .="<FS>收</FS>"."<LR>  ".$order['linkman']."  ".$tel."</LR>";
            $content .= ''.$order['area'].' '.$order['address']."\r";
            $content .="--------------------------------\r";  

            if($order['bid']>0) {
                $business = Db::name('business')->where('aid', $order['aid'])->where('id', $order['bid'])->field('name,tel,address,province,city,district')->find();
                
                $address =$business['province'].$business['city'].$business['district'].' '.$business['address'];
            }else{
                $business = getAdminSet($order['aid'], 'name,tel,address');
                $address =$business['address'];
            }
            $blinkname =  $business['name'];
            $btel =  substr_replace($business['tel'],'****',3,4);
          
            $content .="<FS>寄</FS>".'<LR>  '.$blinkname.'  '.$btel."</LR>";
            $content .=$address."\r";
            $content .="--------------------------------\r";
            $content .='<LR>订单编号：'.$order['ordernum'].'</LR>';
            $content .='<LR>配送方式：'.$order['freight_text'].'</LR>';
            $content .='<LR>付款时间：'.date('Y-m-d H:i:s',$order['paytime']).'</LR>';
            $content .='<LR>付款方式：'.$order['paytype'].'</LR>';
            $content .="--------------------------------\r";
            
            $content .= "<table>";
            $content .= "<tr><td>商品名称</td><td>数量</td></tr>";
            $ordergoods = db($type.'_order_goods')->where('orderid',$order['id'])->select()->toArray();
            foreach($ordergoods as $item){
                $product = db($type.'_product')->field('print_name')->where('id',$item['proid'])->find();
                $name = $product['print_name']?$product['print_name']:$item['name'];
                if($type=='shop' && isset($order['product_type']) && $order['product_type']==2){
                    $content .= "<tr><td><FB>".$name.'('.$item['ggname'].')'."</FB></td><td>".$item['real_sell_price']."</td><td>".$item['real_total_weight']."</td></tr>";
                }else{
                    $content .= "<tr><td><FB>".$name.'('.$item['ggname'].')'."</FB></td><td>".$item['num']."</td></tr>";
                }
            }
            $content .= "</table>";

            return    $content;
        }
    }
    //获取打印标签，预约订单 立即配送
    public static function getPrintTag($order,$freight){
        $tag_content = '';
        if($order['freight_time']){
            $freight_time_sub = explode('~',$order['freight_time']);
            $freight_time = $freight_time_sub[0];
            $diff_time =  strtotime($freight_time)- time();
            if($diff_time> 0){
                if($diff_time >= $freight['print_tag_minutes'] * 60){  //会员选择的[送达时间]距离当前 ≥ 阈值时，小票显示预约订单
                    $tag_content = "【".$freight['print_tag_yuyue_text']."】";
                }else{  // 会员选择的[送达时间]距离当前 < 阈值时，小票显示 立即配送
                    $tag_content = "【".$freight['print_tag_jishi_text']."】";
                }

            }else{
                $tag_content = "【".$freight['print_tag_jishi_text']."】";  
            }
        }
        return  $tag_content;
    }
    //各品牌小票打印指令：br 换行 / c1 居中 / c2 居中放大，{v} 为内容占位
    private static function printCmd($type){
        $cmd = [
            0 => ['br'=>"\r",'c1'=>'<center>{v}</center>','c2'=>'<center>@@2{v}</center>'],//易联云
            1 => ['br'=>'<BR>','c1'=>'<C>{v}</C>','c2'=>'<CB>{v}</CB>'],//飞鹅
            3 => ['br'=>'<BR>','c1'=>'<C>{v}</C>','c2'=>'<C><font# height=2 width=2>{v}</font#></C>'],//大趋
            4 => ['br'=>'<BR>','c1'=>'<C>{v}</C>','c2'=>'<CB>{v}</CB>'],//芯烨
        ];
        return $cmd[$type] ?? $cmd[1];
    }
    //小票头部置顶：立即送达/预约标签 + 送达日期、时段（各占一行、居中放大）
    public static function getPrintHead($order,$freight,$type){
        $cmd = self::printCmd($type);
        $content = '';
        if($freight && $freight['print_tag_switch'] && $order['freight_type']==2 && $freight['print_tag_minutes']>0){
            $tag_content = self::getPrintTag($order,$freight);
            if($tag_content){
                $content .= str_replace('{v}',$tag_content,$cmd['c2']).$cmd['br'];
            }
        }
        if($order['freight_time']){
            foreach(explode(' ',$order['freight_time']) as $time_item){
                if($time_item){
                    $time_item = preg_replace('/^\d{4}-/','',$time_item); //预约时间去掉年份，日期只显示 月-日
                    $content .= str_replace('{v}',$time_item,$cmd['c2']).$cmd['br'];
                }
            }
        }
        return $content;
    }
    //小票头部区块前置拼接：排除收银台/买单等无头部类型；有头部时头部自带换行、不再补空行，无头部时返回 $empty_gap 原间距
    public static function getPrintHeadBlock($order,$freight,$type,$machine_type,$empty_gap=''){
        if(in_array($type,['cashier','maidan','yuyue','shop_refund','collage_refund'])){
            return $empty_gap;
        }
        $head = self::getPrintHead($order,$freight,$machine_type);
        return $head ? $head : $empty_gap;
    }
    /**
     * 小票金额明细：参考后台订单详情，按订单类型输出金额项，统一左对齐
     * @param array  $order               订单数据
     * @param string $type                订单类型
     * @param string $br                  换行命令：易联云 "\r"，飞鹅/大趋/芯烨 "<BR>"
     * @param float  $area_money          区域打印时区域内商品总金额
     * @param int    $print_template_type 0全部商品 1区域商品
     * @return string
     */
    public static function getPrintAmount($order,$type,$br,$area_money=0,$print_template_type=0){
        $content = '';
        if($type=='scoreshop'){
            $money = dd_money_format($order['totalmoney'] + $order['freight_price']);
            if($money > 0 && $order['totalscore'] > 0){
                $price = floatval($money)."元+".floatval($order['totalscore']).t('积分',$order['aid']);
            }elseif($money > 0){
                $price = floatval($money)."元";
            }else{
                $price = floatval($order['totalscore']).t('积分',$order['aid']);
            }
            $content .= "--------------------------------".$br;
            $content .= "实付金额：".$price.$br;
        }elseif($type=='cashier'){
            $content .= "--------------------------------".$br;
            $content .= "订单总价：".dd_money_format($order['pre_totalprice']).$br;
            if($order['scoredk_money'] > 0){
                $content .= t('积分',$order['aid'])."抵扣：".dd_money_format($order['scoredk_money']).$br;
            }
            if($order['coupon_money'] > 0){
                $content .= t('优惠券',$order['aid'])."抵扣：".dd_money_format($order['coupon_money']).$br;
            }
            if($order['leveldk_money'] > 0){
                $content .= t('会员',$order['aid'])."折扣：".dd_money_format($order['leveldk_money']).$br;
            }
            if($order['moling_money'] > 0){
                $content .= "抹零金额：".dd_money_format($order['moling_money']).$br;
            }
            $content .= "实付金额：".dd_money_format($order['totalprice']).$br;
        }elseif($type=='maidan'){
            $content .= "--------------------------------".$br;
            $content .= "订单总价：".dd_money_format($order['money']).$br;
            if($order['scoredk_money'] > 0){
                $content .= t('积分',$order['aid'])."抵扣：".$order['scoredk'].$br;
            }
            if($order['leveldk_money'] > 0){
                $content .= t('会员',$order['aid'])."折扣：".dd_money_format($order['disprice']).$br;
            }
            if($order['decmoney'] > 0){
                $content .= t('余额',$order['aid'])."抵扣：".dd_money_format($order['decmoney']).$br;
            }
            if($order['couponmoney'] > 0){
                $content .= t('优惠券',$order['aid'])."抵扣：".dd_money_format($order['couponmoney']).$br;
            }
            $content .= "实付金额：".dd_money_format($order['paymoney']).$br;
        }elseif($type=='yuyue'){
            if(getcustom('yuyue_order_wifiprint',$order['aid'])){
                $content .= "--------------------------------".$br;
                if($order['balance_price'] > 0){
                    $content .= "尾款金额：".dd_money_format($order['balance_price']).$br;
                }
                $content .= "实付金额：".dd_money_format($order['totalprice']).$br;
            }
        }elseif($type=='shop_refund' || $type=='collage_refund'){
            $content .= "--------------------------------".$br;
            $content .= "退款金额：".dd_money_format($order['refund_money']).$br;
        }else{
            //区域打印：只打印区域内商品时，输出区域内商品总金额
            if($print_template_type ==1 && $area_money > 0){
                $content .= "--------------------------------".$br;
                $content .= "总金额：".dd_money_format($area_money).$br;
            }
            if($print_template_type ==0){
                $content .= "--------------------------------".$br;
                //金额明细：参考后台订单详情，值为0的抵扣项不打印
                if(isset($order['product_price'])){
                    $content .= "商品金额：".dd_money_format($order['product_price']).$br;
                }
                if(isset($order['freight_price']) && $order['freight_price'] > 0){
                    $content .= "配送费：".dd_money_format($order['freight_price']).$br;
                }
                if(isset($order['leveldk_money']) && $order['leveldk_money'] > 0){
                    $content .= t('会员',$order['aid'])."折扣：-".dd_money_format($order['leveldk_money']).$br;
                }
                if(isset($order['manjian_money']) && $order['manjian_money'] > 0){
                    $content .= "满减：-".dd_money_format($order['manjian_money']).$br;
                }
                if(isset($order['coupon_money']) && $order['coupon_money'] > 0){
                    $content .= t('优惠券',$order['aid'])."抵扣：-".dd_money_format($order['coupon_money']).$br;
                }
                if(isset($order['scoredk_money']) && $order['scoredk_money'] > 0){
                    $content .= t('积分',$order['aid'])."抵扣：-".dd_money_format($order['scoredk_money']).$br;
                }
                if(isset($order['dec_money']) && $order['dec_money'] > 0){
                    $content .= t('余额',$order['aid'])."抵扣：-".dd_money_format($order['dec_money']).$br;
                }
                $content .= "实付金额：".dd_money_format($order['totalprice']).$br;
            }
        }
        return $content;
    }
    //小票配送方式块：配送方式/配送时间（保留在小票顶部）
    public static function getPrintFreight($order,$type){
        $cmd = self::printCmd($type);
        $content = "配送方式：".$order['freight_text'].$cmd['br'];
        if($order['freight_time']){
            $content .= "配送时间：".$order['freight_time'].$cmd['br'];
        }
        return $content;
    }
    //小票底部收货信息块：分块线 + 姓名电话同行/地址（居中放大）
    public static function getPrintConsignee($order,$type){
        $consignee = trim($order['linkman'].' '.$order['tel']);
        $address = trim($order['area'].' '.$order['address']);
        if(!$consignee && !$address){
            //没有收货信息时不打印分块线
            return '';
        }
        $cmd = self::printCmd($type);
        //分块线铺满一行：58mm小票一行32个字符位，"收货信息"占8个字符位，两侧各补12个短横线
        $dashes = str_repeat('-',floor((32 - mb_strwidth('收货信息')) / 2));
        $content = str_replace('{v}',$dashes.'收货信息'.$dashes,$cmd['c1']).$cmd['br'];
        if($consignee){
            $content .= str_replace('{v}',$consignee,$cmd['c2']).$cmd['br'];
        }
        if($address){
            $content .= str_replace('{v}',$address,$cmd['c2']).$cmd['br'];
        }
        return $content;
    }
    //打印机返回失败时统一处理：记录失败原因并通知管理员，返回失败原因文案供 $failmsg 拼接
    private static function printFailMsg($aid,$bid,$order,$type,$brand,$rs){
        $typename = \app\common\Order::getOrderTypeName($type);
        //各厂商错误码字段不同：易联云 error、飞鹅 ret、大趋/芯烨 code
        $errcode = $rs['error'] ?? $rs['ret'] ?? $rs['code'] ?? '';
        $errmsg  = ($rs['msg'] ?? '') ?: ($errcode === '' ? '未知错误' : 'error '.$errcode);
        $msg = '['.$brand.']订单号为'.$order['ordernum'].'的'.$typename.'，打印失败，原因：'.$errmsg.'。';
        self::setAdminNotice($aid,$bid,$msg,'['.$brand.']打印失败');
        return '订单号'.$order['ordernum'].'的'.$typename.'，'.$brand.'返回：'.$errmsg.'；';
    }
    //$msg  [易联云]订单号为xxxx的商城订单,打印失败，错误原因：xxxxx
    public static function setAdminNotice($aid,$bid,$msg='',$titlle='打印机打印失败'){
        $notice = [];
        $notice['aid']  = $aid;
        $notice['bid']  = $bid;
        $notice['uid']  = defined('uid')?uid:0;
        $notice['title']= $titlle;
        $notice['content'] = $msg;
        $notice['createtime'] = time();
        Db::name('admin_notice')->insert($notice);
    }
    
}