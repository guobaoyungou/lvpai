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


namespace app\controller\extend;

use think\facade\View;
use think\facade\Db;
use app\controller\Common;

class Ewaybill extends Common
{
    public function index(){
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = input('param.field').' '.input('param.order');
            }else{
                $order = 'id desc';
            }
            $where = array();
            $where[] = ['aid','=',aid];
            $where[] = ['bid','=',bid];
            $where[] = ['status','<>',0];
            if(input('param.ordernum')) $where[] = ['ordernum|order_code|express_no','=',input('param.ordernum')];
            if(input('param.ordertype')) $where[] = ['ordertype','=',input('param.ordertype')];
            if(input('param.name')) $where[] = ['receiver_mobile|receiver_tel|receiver_name','like','%'.input('param.name').'%'];
            if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];

            $count = 0 + Db::name('ewaybill_order')->where($where)->count();
            $data = Db::name('ewaybill_order')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            foreach ($data as $key=>$val){
                $orderInfo = Db::name($val['ordertype'].'_order')->where('aid',aid)->where('id',$val['orderid'])->find();
                $goodsDetail = '';
                if($val['ordertype'] == 'shop'){
                    $orderGoods = Db::name('shop_order_goods')->where('aid',aid)->where('orderid',$val['orderid'])->select()->toArray();
                    $goodsLength = count($orderGoods);
                    foreach ($orderGoods  as $k => $v){
                        $goodshtml = '<div>';
                        if ($k > 2){
                            $goodshtml = '<div style="display:none;">';
                        }
                        $goodsDetail .= $goodshtml.$v['name'] . ' × ' . $v['num'] . '</div>';
                        if($k > 2 && $k+1 == $goodsLength){
                            $goodsDetail.='<div style="clear:both;margin:10px auto 0;width: 50px;cursor: pointer;text-align: center;user-select:none;color:#080" onclick="putAway(this)">展开 &#9660</div>';
                        }
                    }
                }else{
                    $goodsDetail = '<div>'.$orderInfo['proname'] . ' × ' . $orderInfo['num'] . '</div>';
                }
                $data[$key]['order_status'] = $orderInfo['status'];
                $data[$key]['goods_detail'] = $goodsDetail;
                $data[$key]['ordertypename'] = \app\common\Order::getOrderTypeName($val['ordertype']);
                if($val['expect_start_time']){
                    $data[$key]['expect_start_time'] = date('Y-m-d H:i:s',$val['expect_start_time']);
                }
                if($val['expect_end_time']){
                    $data[$key]['expect_end_time'] = date('Y-m-d H:i:s',$val['expect_end_time']);
                }
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
        }
        return View::fetch();
    }

    //创建电子面单 商城 shop_order、团购 tuangou_order、秒杀 seckill_order、拼团订单 collage_order
    public function addorder(){
        $ordertype = input('param.ordertype','');
        $ordertypeArr = \app\common\KdniaoExpress::getSupportedTypes();
        if(!in_array($ordertype,$ordertypeArr))  return json(['status'=>0,'msg'=>'参数错误']);

        $orderid = input('param.orderid/d','');
        $showtype = input('param.showtype','');
        $bid = bid;
        $order = Db::name($ordertype.'_order')->where('aid',aid)->where('id',$orderid)->find();
        if($showtype == 2){
            $bid = $order['bid'];
        }
        $set = Db::name('ewaybill_set')->where('aid',aid)->where('bid',$bid)->find();

        $maxCharsPerLine = 18; // 每行最大视觉宽度（汉字单位）
        $maxTotalLines   = 8;  // 最大总行数

        //提交
        if(request()->isPost()){
            if($order['status'] !=1){
                //重新发货
                $ewaybillOrder = Db::name('ewaybill_order')->where('orderid',$orderid)->where('ordertype',$ordertype)->where('status',1)->find();
                if($ewaybillOrder){
                    //取消订单只能取消当天的订单
                    if($ewaybillOrder['createtime'] < strtotime(date('Y-m-d'))){
                        return json(['status'=>0,'msg'=>'只能取消当天的订单']);
                    }
                    $kdniao = new \app\common\Kdniao(aid,$bid);
                    $res = $kdniao->cancelorder($ewaybillOrder);
                    if($res['status'] != 1){
                        return json(['status'=>0,'msg'=>$res['msg']]);
                    }
                    Db::name('ewaybill_order')->where('id',$ewaybillOrder['id'])->update(['status'=>2,'closetime'=>time()]);
                    Db::name($ordertype.'_order')->where('aid',aid)->where('bid',$bid)->where('id',$order['orderid'])->update(['status'=>1,'express_com'=>'','express_no'=>'','send_time'=>'']);
                    if($ordertype == 'shop'){
                        Db::name($ordertype.'_order_goods')->where('aid',aid)->where('bid',$bid)->where('orderid',$order['orderid'])->update(['status'=>1]);
                    }
                }
            }
            if($ordertype == 'tuangou') {
                $product = Db::name('tuangou_product')->where('id', $order['proid'])->find();
                if ($product['endtime'] > time()) {
                    return json(['status' => 0, 'msg' => '团购活动未结束 暂不允许发货']);
                }
            }
            $postdata = input('post.info/a');

            $validateResult = $this->validateData($postdata);
            if($validateResult['status'] == 0) {
                return json($validateResult);
            }

            list($expressId,$shipperCode,$expType) = explode('-',$postdata['delivery_info']);
            $expressInfo = Db::name('ewaybill_express_account')->where('aid',aid)->where('id',$expressId)->find();
            if(empty($expressInfo)){
                return json(['status'=>0,'msg'=>'请先绑定快递公司账号']);
            }
            if($postdata['expect_start_time']){
                if(strtotime($postdata['expect_start_time']) < time()){
                    return json(['status'=>0,'msg'=>'预计揽件时间不能早于当前时间']);
                }
            }
            $expressData = \app\common\Kdniao::expressData($shipperCode);
            //邮政/EMS 必填邮编
            if($expressData['code'] == 'YZPY' || $expressData['code'] == 'EMS'){
                if(empty($postdata['receiver_post_code'])){
                    return json(['status'=>0,'msg'=>'请输入接收人邮编']);
                }
                if(empty($postdata['sender_post_code'])){
                    return json(['status'=>0,'msg'=>'请输入发送人邮编']);
                }
            }
            if($expressData['code'] == 'KYSY'){
                if(empty($postdata['expect_start_time']) || empty($postdata['expect_end_time'])){
                    return json(['status'=>0,'msg'=>'请选择预计揽件时间']);
                }
            }
            if(isset($expressData['warmLayer']) && in_array($expType,$expressData['warmLayer'])){
                if(empty($postdata['warm_layer'])){
                    return json(['status'=>0,'msg'=>'请选择温层']);
                }
            }
            $rawRemark = $postdata['remark'];
            if($rawRemark){
                $lines = explode("\n", $rawRemark);
                $finalLines = [];
                $ellipsisLine = '';
                $otherLines = [];

                foreach($lines as $line){
                    $line = trim($line);
                    if($line === '') continue;

                    if (preg_match('/^共\d+件商品剩余已隐藏[；;]?$/', $line)) {
                        $ellipsisLine = $line;
                    } else {
                        $otherLines[] = $line;
                    }
                }

                $currentRows = 0;
                $maxAvailableLines = $ellipsisLine ? ($maxTotalLines - 1) : $maxTotalLines;

                foreach($otherLines as $line){
                    $visualWidth = $this->getVisualWidth($line);
                    $rowsNeeded = ceil($visualWidth / $maxCharsPerLine);

                    if($currentRows + $rowsNeeded <= $maxAvailableLines){
                        $finalLines[] = $line;
                        $currentRows += $rowsNeeded;
                    }else{
                        break;
                    }
                }

                if($ellipsisLine){
                    if(count($finalLines) < $maxTotalLines){
                        $finalLines[] = $ellipsisLine;
                    }
                }

                $rawRemark = implode("<br>", $finalLines);
            } else {
                $rawRemark = '无';
            }
            $postdata['remark'] = $rawRemark;

            $orderdata = [];
            $orderdata['aid'] = aid;
            $orderdata['bid'] = $bid;
            $orderdata['mid'] = $order['mid'];

            $orderdata['orderid']      = $orderid;
            $orderdata['ordertype']    = $ordertype;
            $orderdata['ordernum']     = $order['ordernum'];
            $orderdata['order_code']   = $postdata['ordercode'];
            $orderdata['express_id']   = $expressId;
            $orderdata['shipper_code'] = $shipperCode;

            //快递绑定账号信息
            $orderdata['customer_name'] = $expressInfo['customer_name'];
            $orderdata['customer_pwd']  = $expressInfo['customer_pwd'];
            $orderdata['send_site']     = $expressInfo['send_site'];
            $orderdata['send_staff']    = $expressInfo['send_staff'];
            $orderdata['month_code']    = $expressInfo['month_code'];
            $orderdata['pay_type']      = $expressInfo['paytype'];
            $orderdata['exp_type']      = $expType;

            if($postdata['expect_start_time']){
                $orderdata['expect_start_time'] = strtotime($postdata['expect_start_time']);
            }
            if($postdata['expect_end_time']){
                $orderdata['expect_end_time'] = strtotime($postdata['expect_end_time']);
            }
            $orderdata['is_notice']    = $postdata['is_notice'] ?? 0; //1：通知 0：不通知 接口相反1表示不通知
            $orderdata['quantity']     = $postdata['quantity'];
            $orderdata['weight']       = $postdata['weight'];
            $orderdata['volume']       = $postdata['volume'];
            $orderdata['insure']       = $postdata['insure'] ?? 0;
            $orderdata['insure_value'] = $postdata['insure_value'];
            $orderdata['warm_layer']   = $postdata['warm_layer'] ?? '';
            $orderdata['remark']       = $postdata['remark'];

            $orderdata['receiver_name']      = $postdata['receiver_name'];
            $orderdata['receiver_mobile']    = $postdata['receiver_mobile'];
            $orderdata['receiver_province']  = $postdata['receiver_province'];
            $orderdata['receiver_city']      = $postdata['receiver_city'];
            $orderdata['receiver_area']      = $postdata['receiver_area'];
            $orderdata['receiver_address']   = $postdata['receiver_address'];
            $orderdata['receiver_tel']       = $postdata['receiver_tel'];
            $orderdata['receiver_company']   = $postdata['receiver_company'];
            $orderdata['receiver_post_code'] = $postdata['receiver_post_code'];

            $orderdata['sender_name']      = $postdata['sender_name'];
            $orderdata['sender_mobile']    = $postdata['sender_mobile'];
            $orderdata['sender_province']  = $postdata['sender_province'];
            $orderdata['sender_city']      = $postdata['sender_city'];
            $orderdata['sender_area']      = $postdata['sender_area'];
            $orderdata['sender_address']   = $postdata['sender_address'];
            $orderdata['sender_tel']       = $postdata['sender_tel'];
            $orderdata['sender_company']   = $postdata['sender_company'];
            $orderdata['sender_post_code'] = $postdata['sender_post_code'];
            $orderdata['express_com']      = $expressInfo['express'];
            $orderdata['createtime']       = time();
            $ewaybillId = Db::name('ewaybill_order')->insertGetId($orderdata);

            $kdniao = new \app\common\Kdniao(aid,$bid);
            $res = $kdniao->addorder($orderdata,$expressInfo);
            if($res['status'] != 1){
                return json(['status'=>0,'msg'=>$res['msg']]);
            }

            $express_com = $expressInfo['express'];
            $express_no = $res['data']['Order']['LogisticCode'] ?? '';
            $sub_express_no = '';
            if(isset($res['data']['SubOrders']) && $res['data']['SubOrders']){
                $sub_express_no = implode(',',$res['data']['SubOrders']);
            }

            Db::name('ewaybill_order')->where('id',$ewaybillId)->update([
                'express_no'     => $express_no,
                'status'         => 1,
                'waybill'        => $this->waybillHtml($res['data']['PrintTemplate']),
                'sub_express_no' => $sub_express_no,
                'subwaybill'     => $res['data']['SubPrintTemplate'] ?? '',
            ]);

            Db::name($ordertype.'_order')->where('aid',aid)->where('id',$orderid)->update(['express_com'=>$express_com,'express_no'=>$express_no,'send_time'=>time(),'status'=>2]);
            if($ordertype == 'shop'){
                Db::name($ordertype.'_order_goods')->where('aid',aid)->where('orderid',$orderid)->update(['status'=>2]);
                $order = Db::name($ordertype.'_order')->where('aid',aid)->where('id',$orderid)->find();
                if($order['fromwxvideo'] == 1){
                    \app\common\Wxvideo::deliverysend($orderid);
                }

                //订单发货通知
                $tmplcontent = [];
                $tmplcontent['first'] = '您的订单已发货';
                $tmplcontent['remark'] = '请点击查看详情~';
                $tmplcontent['keyword1'] = $order['title'];
                $tmplcontent['keyword2'] = $express_com;
                $tmplcontent['keyword3'] = $express_no;
                $tmplcontent['keyword4'] = $order['linkman'].' '.$order['tel'];
                $tmplcontentNew = [];
                $tmplcontentNew['thing4'] = $order['title'];//商品名称
                $tmplcontentNew['thing13'] = $express_com;//快递公司
                $tmplcontentNew['character_string14'] = $express_no;//快递单号
                $tmplcontentNew['thing16'] = $order['linkman'].' '.$order['tel'];//收货人
                \app\common\Wechat::sendtmpl(aid,$order['mid'],'tmpl_orderfahuo',$tmplcontent,m_url('pages/my/usercenter'),$tmplcontentNew);
                //订阅消息
                $tmplcontent = [];
                $tmplcontent['thing2'] = $order['title'];
                $tmplcontent['thing7'] = $express_com;
                $tmplcontent['character_string4'] = $express_no;
                $tmplcontent['thing11'] = $order['address'];

                $tmplcontentnew = [];
                $tmplcontentnew['thing29'] = $order['title'];
                $tmplcontentnew['thing1'] = $express_com;
                $tmplcontentnew['character_string2'] = $express_no;
                $tmplcontentnew['thing9'] = $order['address'];
                \app\common\Wechat::sendwxtmpl(aid,$order['mid'],'tmpl_orderfahuo',$tmplcontentnew,'pages/my/usercenter',$tmplcontent);

                //短信通知
                $member = Db::name('member')->where('id',$order['mid'])->find();
                if($member['tel']){
                    $tel = $member['tel'];
                }else{
                    $tel = $order['tel'];
                }
                \app\common\Sms::send(aid,$tel,'tmpl_orderfahuo',['ordernum'=>$order['ordernum'],'express_com'=>$express_com,'express_no'=>$express_no]);
            }
            //发货信息录入 微信小程序+微信支付
            $order = Db::name($ordertype.'_order')->where('aid',aid)->where('id',$orderid)->find();
            if($order['platform'] == 'wx' && $order['paytypeid'] == 2){
                \app\common\Order::wxShipping($order['aid'],$order,$ordertype,['express_com'=>$express_com,'express_no'=>$express_no]);
            }

            \app\common\System::plog('生成电子面单'.$ewaybillId.'，订单号：'.$order['ordernum']);
            return json(['status'=>1,'msg'=>'发货成功']);
        }

        $order['ordercode'] = self::createOrderCode($order['ordernum']); //不可重复
        $order['ordertype'] = $ordertype;
        $order['orderid'] = $orderid;
        list($receiverRrovince,$receiverCity,$receiverArea) = explode(',',$order['area2']);
        $order['receiver_province'] = $receiverRrovince;
        $order['receiver_city'] = $receiverCity;
        $order['receiver_area'] = $receiverArea;
        //若无省份信息，通过坐标获取省市区
        if($order['latitude'] && $order['longitude'] && empty($order['receiver_province'])){
            //读取该坐标是否有缓存
            $araacache_name = aid.'-'.$order['latitude'].'-'.$order['longitude'].'-area';
            $araacache = cache($araacache_name);
            if($araacache && !empty($araacache)){
                list($receiverRrovince,$receiverCity,$receiverArea) = explode(',',$araacache);
                $order['receiver_province'] = $receiverRrovince;
                $order['receiver_city'] = $receiverCity;
                $order['receiver_area'] = $receiverArea;
            }else{
                View::assign('ordertype',$ordertype);
                View::assign('orderid',$orderid);
            }
        }

        $remark = self::buildRemark($order,$ordertype,$set,$maxCharsPerLine,$maxTotalLines);
        //根据上次订单信息获取发件人信息
        $lastOrder = Db::name('ewaybill_order')->where('aid',aid)->where('bid',$bid)->order('id desc')->find();

        //查询绑定的快递公司
        $expressList = self::getExpressOptions($bid);
        $warmLayer = \app\common\Kdniao::warmLayer();
        View::assign('expressList',$expressList);
        View::assign('warmLayer',$warmLayer);
        View::assign('order',$order);
        View::assign('lastOrder',$lastOrder);
        View::assign('remark',$remark);
        return View::fetch();
    }

    //取消电子面单
    public function quxiaoOrder(){
        $id = input('post.id');
        if(empty($id)){
            return json(['status'=>0,'msg'=>'请选择要取消的电子面单']);
        }
        $order = Db::name('ewaybill_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
        if(empty($order)){
            return json(['status'=>0,'msg'=>'订单不存在']);
        }

        //判断是否支持取消
        $expressData = \app\common\Kdniao::expressData($order['shipper_code']);
        if(!is_array($expressData) || empty($expressData['cancel'] ?? null)){
            return json(['status'=>0,'msg'=>'该快递公司不支持取消']);
        }
        //仅支持取消当日订单
        if (date('Y-m-d', $order['create_time']) !== date('Y-m-d')) {
            return json(['status' => 0, 'msg' => '仅支持取消当日订单']);
        }

        $kdniao = new \app\common\Kdniao(aid,bid);
        $res = $kdniao->cancelorder($order);
        if($res['status'] != 1) {
            return json($res);
        }

        Db::name('ewaybill_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->update(['status'=>2,'closetime'=>time()]);
        $ordertype = $order['ordertype'];

        //修改订单状态
        Db::name($ordertype.'_order')->where('aid',aid)->where('bid',bid)->where('id',$order['orderid'])->update(['status'=>1,'express_com'=>'','express_no'=>'','send_time'=>'']);
        if($ordertype == 'shop'){
            Db::name($ordertype.'_order_goods')->where('aid',aid)->where('bid',bid)->where('orderid',$order['orderid'])->update(['status'=>1]);
        }
        \app\common\System::plog('取消电子面单'.$order['orderid']);
        return json(['status'=>1,'msg'=>'取消成功']);
    }

    //删除
    public function del(){
        $ids = input('post.ids');
        if(empty($ids)){
            return json(['status'=>0,'msg'=>'请选择要删除的电子面单']);
        }
        $order = Db::name('ewaybill_order')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->find();
        if(empty($order)){
            return json(['status'=>0,'msg'=>'订单不存在']);
        }

        Db::name('ewaybill_order')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->delete();
        \app\common\System::plog('删除电子面单'.$order['orderid']);
        return json(['status'=>1,'msg'=>'删除成功']);
    }

    //查询详情
    public function getdetail(){
        $id = input('post.id/d');
        if(empty($id)){
            return json(['status'=>0,'msg'=>'请选择要打印的电子面单']);
        }
        $order = Db::name('ewaybill_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
        if(empty($order)){
            return json(['status'=>0,'msg'=>'订单不存在']);
        }
        return json(['status'=>1,'msg'=>'获取成功','data'=>$order]);
    }

    public function orderdetail(){
        $id = input('param.id/d');
        $order = Db::name('ewaybill_order')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
        if($order['expect_start_time']){
            $order['expect_start_time'] = date('Y-m-d H:i:s',$order['expect_start_time']);
        }
        if($order['expect_end_time']){
            $order['expect_end_time'] = date('Y-m-d H:i:s',$order['expect_end_time']);
        }
        if($order['remark']){
            $order['remark'] = str_replace("<br>","\n",$order['remark']);
        }
        $warmLayer = \app\common\Kdniao::warmLayer();
        View::assign('warmLayer',$warmLayer);
        View::assign('order',$order);
        return View::fetch();
    }

    //导出
    public function excel(){
        $page = input('param.page');
        $limit = input('param.limit');

        if(input('param.field') && input('param.order')){
            $order = input('param.field').' '.input('param.order');
        }else{
            $order = 'id desc';
        }
        $where = array();
        $where[] = ['aid','=',aid];
        $where[] = ['bid','=',bid];
        $where[] = ['status','<>',0];
        if(input('param.ordernum')) $where[] = ['ordernum','=',input('param.ordernum')];
        if(input('param.order_code')) $where[] = ['order_code','=',input('param.order_code')];
        if(input('param.express_no')) $where[] = ['express_no','=',input('param.express_no')];
        if(input('param.ordertype')) $where[] = ['ordertype','=',input('param.ordertype')];
        if(input('param.name')) $where[] = ['receiver_mobile|receiver_tel|receiver_name','like','%'.input('param.name').'%'];
        if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];

        $count = 0 + Db::name('ewaybill_order')->where($where)->count();
        $list = Db::name('ewaybill_order')->where($where)->page($page,$limit)->order('id desc')->select()->toArray();
        $title = ['ID','订单类型','订单号','面单订单号','快递公司','快递单号','商品信息','收件人姓名','收件人地址','收件人手机号','收件人座机号','是否保价','保价金额','包裹数量','包裹重量','包裹体积','状态','创建时间'];
        $data = [];
        foreach($list as $val){
            $orderInfo = Db::name($val['ordertype'].'_order')->where('aid',aid)->where('id',$val['orderid'])->find();
            $goodsDetail = '';
            if($val['ordertype'] == 'shop'){
                $orderGoods = Db::name('shop_order_goods')->where('aid',aid)->where('orderid',$val['orderid'])->select()->toArray();
                foreach ($orderGoods  as $k => $v){
                    $goodsDetail .= $v['name'] . ' × ' . $v['num'] . '；';
                }
            }else{
                $goodsDetail = $orderInfo['proname'] . ' × ' . $orderInfo['num'];
            }

            $tdata = array();
            $tdata[] = $val['id'];
            $tdata[] = \app\common\Order::getOrderTypeName($val['ordertype']);
            $tdata[] = $val['ordernum'];
            $tdata[] = $val['order_code'];
            $tdata[] = $val['express_com'];
            $tdata[] = $val['express_no'];
            $tdata[] = $goodsDetail;
            $tdata[] = $val['receiver_name'];
            $tdata[] = $val['receiver_province'].$val['receiver_city'].$val['receiver_area'].$val['receiver_address'];
            $tdata[] = $val['receiver_mobile'];
            $tdata[] = $val['receiver_tel'];
            $tdata[] = $val['insure']==1?'是':'否';
            $tdata[] = $val['insure_value'];
            $tdata[] = $val['quantity'];
            $tdata[] = $val['weight'].'kg';
            $tdata[] = $val['volume'].'m³';
            $tdata[] = $val['status']==2 ? '已取消' : '正常';
            $tdata[] = date('Y-m-d H:i:s',$val['createtime']);
            $data[] = $tdata;
        }
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
    }

    public function noticeInit(){
        $explist = Db::name('ewaybill_order')
            ->where('aid',aid)
            ->where('bid',bid)
            ->where('status',1)
            ->group('shipper_code')
            ->column('shipper_code');
        $express = [];
        foreach ($explist as $v){
            $thisExpress = \app\common\Kdniao::expressData($v);
            //排除没有权限的快递公司
            if(isset($thisExpress['isYuyue']) && $thisExpress['isYuyue'] == 1){
                $express[] = [
                    'name' => $thisExpress['name'],
                    'code' => $thisExpress['code'],
                ];
            }
        }
        return json(['code'=>0,'msg'=>'查询成功','data'=>$express,'count'=>count($express)]);
    }

    public function yuyueNotice(){
        $codes = input('post.codes/a');
        if(empty($codes)) {
            return json(['status'=>0, 'msg'=> '请选择快递公司']);
        }
        $codes = array_filter(array_unique($codes));
        $successList = [];
        $failList = [];
        foreach ($codes as $code) {
            $order = Db::name('ewaybill_order')
                ->where('aid', aid)
                ->where('bid', bid)
                ->where('status', 1)
                ->where('shipper_code', $code)
                ->order('id desc')
                ->find();

            if (empty($order)) {
                $expressName = \app\common\Kdniao::expressData($code)['name'] ?? '';
                $failList[] = ['express' => $expressName, 'msg' => '订单不存在'];
                continue;
            }

            $kdniao = new \app\common\Kdniao(aid, bid);
            $res = $kdniao->yuyueOrder($order);
            if ($res['status'] == 1) {
                $successList[] = $order['express_com'];
            } else {
                $failList[] = ['express' => $order['express_com'], 'msg' => $res['msg'] ?? '未知错误'];
            }
        }

        if (empty($failList)) {
            return json(['status' => 1, 'msg' => '通知成功']);
        } elseif (empty($successList)) {
            $failMsgs = array_map(function($item) {
                return "【{$item['express']}】: {$item['msg']}";
            }, $failList);
            $msg = "通知失败：\n" . implode("\n", $failMsgs);
            return json(['status' => 0, 'msg' => $msg]);
        } else {
            // 部分成功
            $failMsgs = array_map(function($item) {
                return "【{$item['express']}】: {$item['msg']}";
            }, $failList);
            $msg = "部分成功：\n- 成功：" . count($successList) . " 家\n- 失败：" . count($failList) . " 家\n\n失败详情：\n" . implode("\n", $failMsgs);
            return json(['status' => 1, 'msg' => $msg]);
        }
    }

    public function printOrder(){
        $ids = input('post.ids/a');
        if (empty($ids)) {
            return json(['status'=>0, 'msg'=> '请选择订单']);
        }
        $orderCodes = Db::name('ewaybill_order')
            ->where('aid',aid)
            ->where('bid',bid)
            ->where('id','in',$ids)
            ->where('waybill', '<>', '')
            ->column('waybill');

        if (empty($orderCodes)) {
            return json(['status'=>0, 'msg'=> '订单不存在']);
        }
        return json(['status' => 1, 'data' => $orderCodes,'datanum'=>count($orderCodes)]);
    }

    //验证
    private function validateData($postdata){
        if(empty($postdata['delivery_info'])) {
            return ['status'=>0, 'msg'=> '请选择快递公司'];
        }
        if(empty($postdata['quantity'])) {
            return ['status'=>0, 'msg'=> '请输入包裹数量'];
        }
        if($postdata['quantity'] < 1) {
            return ['status'=>0, 'msg'=> '包裹数量不能小于1'];
        }
        if(empty($postdata['weight'])) {
            return ['status'=>0, 'msg'=> '请输入包裹重量'];
        }
        if($postdata['weight'] <= 0) {
            return ['status'=>0, 'msg'=> '包裹重量不能小于等于0kg'];
        }
        if(empty($postdata['volume'])) {
            return ['status'=>0, 'msg'=> '请输入包裹体积'];
        }
        if($postdata['volume'] <= 0) {
            return ['status'=>0, 'msg'=> '包裹体积不能小于等于0m³'];
        }
        if($postdata['insure'] == 1 && empty($postdata['insure_value'])) {
            return ['status'=>0, 'msg'=> '请输入保价金额'];
        }

        //收件人
        if(empty($postdata['receiver_name'])) {
            return ['status'=>0, 'msg'=> '请输入收件人姓名'];
        }
        if(empty($postdata['receiver_province'])) {
            return ['status'=>0, 'msg'=> '请输入收件人省份'];
        }
        if(empty($postdata['receiver_city'])) {
            return ['status'=>0, 'msg'=> '请输入收件人城市'];
        }
        if(empty($postdata['receiver_area'])) {
            return ['status'=>0, 'msg'=> '请输入收件人区县'];
        }
        if(empty($postdata['receiver_address'])) {
            return ['status'=>0, 'msg'=> '请输入收件人地址'];
        }
        if(empty($postdata['receiver_tel']) && empty($postdata['receiver_mobile'])) {
            return ['status'=>0, 'msg'=> '请输入收件人座机号码或手机号'];
        }
        //发件人
        if(empty($postdata['sender_name'])) {
            return ['status'=>0, 'msg'=> '请输入发件人姓名'];
        }
        if(empty($postdata['sender_province'])) {
            return ['status'=>0, 'msg'=> '请输入发件人省份'];
        }
        if(empty($postdata['sender_city'])) {
            return ['status'=>0, 'msg'=> '请输入发件人城市'];
        }
        if(empty($postdata['sender_area'])) {
            return ['status'=>0, 'msg'=> '请输入发件人区县'];
        }
        if(empty($postdata['sender_address'])) {
            return ['status'=>0, 'msg'=> '请输入发件人地址'];
        }
        if(empty($postdata['sender_tel']) && empty($postdata['sender_mobile'])) {
            return ['status'=>0, 'msg'=> '请输入发件人座机号码或手机号'];
        }
        return ['status'=>1, 'msg'=> 'success'];
    }

    //绑定快递公司账号列表
    public function expressAccount(){
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = input('param.field').' '.input('param.order');
            }else{
                $order = 'id desc';
            }
            $where = array();
            $where[] = ['aid','=',aid];
            $where[] = ['bid','=',bid];
            $count = 0 + Db::name('ewaybill_express_account')->where($where)->count();
            $data = Db::name('ewaybill_express_account')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            foreach ($data as $key=>$val){
                $data[$key]['express'] .= '(' . $val['express_code'] . ')';
                $data[$key]['paytype_text'] = \app\common\Kdniao::paytype($val['paytype']);
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
        }
        return View::fetch();
    }

    //绑定快递公司账号
    public function bindExpressAccount(){
        if(request()->isAjax()){
            $info = input('post.info/a');
            if(empty($info['express_code'])){
                return json(['status' => 0, 'msg' => '请选择快递公司']);
            }
            $express = \app\common\Kdniao::expressData($info['express_code']);
            if(empty($express)){
                return json(['status' => 0, 'msg' => '快递公司不存在']);
            }
            $expressField = $express['field'] ?? [];
            if(in_array('CustomerName',$expressField)){
                if(empty($info['customer_name'])) {
                    return json(['status' => 0, 'msg' => '请输入客户编码']);
                }
            }
            if(in_array('CustomerPwd',$expressField)){
                if(empty($info['customer_pwd'])) {
                    return json(['status' => 0, 'msg' => '请输入客户密码']);
                }
            }
            if(in_array('MonthCode',$expressField)){
                if(empty($info['month_code'])){
                    return json(['status' => 0, 'msg' => '请输入月结号']);
                }
            }
            if(in_array('SendSite',$expressField)){
                if(empty($info['send_site'])){
                    return json(['status' => 0, 'msg' => '请输入网点编码']);
                }
            }
            if(in_array('SendStaff',$expressField)){
                if(empty($info['send_staff'])){
                    return json(['status' => 0, 'msg' => '请输入网点名称']);
                }
            }

            $customerMap = $express['customerMap'] ?? [];
            if(in_array('Param3',$customerMap)){
                if(empty($info['param3'])){
                    return json(['status' => 0, 'msg' => '请输入AppKey']);
                }
            }
            if(in_array('Param4',$customerMap)){
                if(empty($info['param4'])){
                    return json(['status' => 0, 'msg' => '请输入AppSecret']);
                }
            }
            if(in_array('Param5',$customerMap)){
                if(empty($info['param5'])){
                    return json(['status' => 0, 'msg' => '请输入AccessToken']);
                }
            }
            if(empty($info['paytype'])){
                return json(['status' => 0, 'msg' => '请选择运费支付方式']);
            }
            $info['express'] = $express['name'] ?? '';
            if($info['id']){
                Db::name('ewaybill_express_account')->where('aid', aid)->where('id',$info['id'])->update($info);
            }else{
                $check = Db::name('ewaybill_express_account')->where('aid',aid)->where('bid',bid)->where('express_code',$info['express_code'])->find();
                if($check){
                    return json(['status' => 0, 'msg' => '该快递公司已绑定']);
                }
                $info['aid'] = aid;
                $info['bid'] = bid;
                $info['createtime'] = time();
                Db::name('ewaybill_express_account')->insert($info);
            }
            $msg = '操作成功';
//            if(isset($express['isBind']) && $express['isBind'] == 1){
//                $msg .= '，需要联系客服绑定后才可使用。';
//            }
            \app\common\System::plog('电子面单绑定快递公司账号：'.$info['express']);
            return json(['status' => 1, 'msg' => $msg]);
        }
        $id = input('param.id');
        $account = Db::name('ewaybill_express_account')->where('aid', aid)->where('bid',bid)->where('id',$id)->find();
        $showField = ['CustomerName','CustomerPwd','MonthCode','SendSite','SendStaff']; //默认显示
        $isBind = 0;
        $expressData = \app\common\Kdniao::expressData();
        foreach ($expressData as &$item) {
            $field = $item['field'];
            if(isset($item['customerMap'])){
                $field = array_merge($field,$item['customerMap']);
            }
            $item['field_json'] = htmlspecialchars(jsonEncode($field), ENT_QUOTES);
            $item['isBind'] = $item['isBind'] ?? 0;
            //回显
            if($account && $account['express_code'] == $item['code']){
                $showField = $field; //编辑显示
                $isBind = $item['isBind'];
            }
            if($item['remark'] && !empty($item['remark']) ) $item['name'] .= "（".$item['remark']."）";
        }
        View::assign('expressData',$expressData);
        View::assign('info',$account?:[]);
        View::assign('showField',$showField);
        View::assign('isBind',$isBind);
        return View::fetch();
    }

    //删除快递公司账号
    public function delExpressAccount(){
        $ids = input('param.ids');
        if(empty($ids)){
            return json(['status' => 0, 'msg' => '请选择要删除的快递公司账号']);
        }
        Db::name('ewaybill_express_account')->where('id','in',$ids)->delete();
        \app\common\System::plog('电子面单解绑快递公司账号');
        return json(['status' => 1, 'msg' => '删除成功']);
    }

    //获取快递公司
    public static function getExpressOptions($bid) {
        $bindList = Db::name('ewaybill_express_account')->where('aid', aid)->where('bid', $bid)->column('express_code','id');
        if (empty($bindList)) return [];
        $allExpressData = \app\common\Kdniao::expressData();

        $express = [];
        foreach ($bindList as $id => $expressCode) {
            if (!isset($allExpressData[$expressCode])) continue;
            $item = $allExpressData[$expressCode];
            $warmLayer = $item['warmLayer'] ?? 0;
            if (!empty($item['expType'])) {
                // 有多个子类型：展开
                foreach ($item['expType'] as $typeId => $typeName) {
                    $express[] = [
                        'code' => $id . '-' . $expressCode . '-' . $typeId,
                        'name' => $item['name'] . ' - ' . $typeName,
                        'iswarm' => $warmLayer && in_array($typeId,$warmLayer) ? 1 : 0
                    ];
                }
            } else {
                //ExpType=1
                $express[] = [
                    'code' => $id . '-' . $expressCode . '-1',
                    'name' => $item['name'] . ' - 标准快递',
                    'iswarm' => 0
                ];
            }
        }
        return $express;
    }

    //生成唯一订单编号
    public static function createOrderCode($ordernum){
        $ordercode = $ordernum.'D'.mt_rand(100000, 999999);
        $check = Db::name('ewaybill_order')->where('aid',aid)->where('bid',bid)->where('order_code',$ordercode)->find();
        if($check){
            return self::createOrderCode($ordercode);
        }
        return $ordercode;
    }

    //构建电子面单备注内容
    private function buildRemark($order, $ordertype, $set,$maxCharsPerLine = 18, $maxTotalLines = 8){
        if(empty($set) || empty($order)) return '';

        $userLines = [];
        $goodsLines = [];
        $goodsDetail = [];

        //打印备注
        if($set['print_remarks'] && $order['freight_id']){
            $formfield = Db::name('freight')->where('id', $order['freight_id'])->find();
            if($formfield && !empty($formfield['formdata'])){
                $formdataSet = json_decode($formfield['formdata'], true);
                foreach($formdataSet as $k1 => $v){
                    if($v['val1'] == '备注'){
                        $message = Db::name('freight_formdata')->where('type', $ordertype . '_order')->where('orderid', $order['id'])->value('form' . $k1);
                        if($message){
                            $value = explode('^_^', $message);
                            if(!empty($value[1])){
                                $lines = explode("\n", $value[1]);
                                foreach($lines as $line){
                                    $line = trim($line);
                                    if($line !== ''){
                                        $userLines[] = [
                                            'content' => rtrim($line, "；;") . '; ',
                                            'rows'    => ceil($this->getVisualWidth($line) / $maxCharsPerLine),
                                        ];
                                    }
                                }
                            }
                        }
                        break;
                    }
                }
            }
        }

        //打印商品
        if($set['print_shop'] && $set['print_shop_content']){
            $printContent = explode(',', $set['print_shop_content']);

            if($ordertype === 'shop'){
                $orderGoods = Db::name('shop_order_goods')
                    ->alias('og')
                    ->join('shop_product sp', 'og.proid = sp.id AND og.aid = sp.aid')
                    ->where('og.aid', aid)
                    ->where('og.orderid', $order['id'])
                    ->field('og.proid, og.name, og.procode, og.barcode, og.ggname, og.num, sp.print_name')
                    ->select()
                    ->toArray();

                foreach($orderGoods as $goods){
                    $goodsDetail[] = [
                        'id'         => $goods['proid'],
                        'name'       => $goods['name'],
                        'print_name' => $goods['print_name'],
                        'procode'    => $goods['procode'],
                        'barcode'    => $goods['barcode'],
                        'ggname'     => $goods['ggname'],
                        'num'        => $goods['num'],
                    ];
                }
            }else{
                $product = Db::name($ordertype . '_product')->where('aid', aid)->where('id', $order['proid'])->find();
                $guige = [];
                if ($ordertype !== 'tuangou') {
                    $guige = Db::name($ordertype . '_guige')->where('aid', aid)->where('id', $order['ggid'])->find();
                }
                $goodsDetail[] = [
                    'id'         => $order['proid'],
                    'name'       => $order['proname'],
                    'print_name' => '',
                    'procode'    => $product['procode'] ?? '',
                    'barcode'    => $guige['procode'] ?? '',
                    'ggname'     => $guige['name'] ?? '',
                    'num'        => $order['num'],
                ];
            }

            foreach($goodsDetail as $gds){
                $goodsRemark = [];
                if(in_array('shop_name', $printContent)) $goodsRemark[] = $gds['name'];
                if(in_array('shop_alias', $printContent)){
                    $print_name = '';
                    if($ordertype === 'shop'){
                        $print_name = Db::name('shop_product')->where('aid', aid)->where('id', $gds['id'])->value('print_name');
                    }
                    //别名为空时，使用商品名称
                    if(!in_array('shop_name', $printContent) && empty($print_name)){
                        $print_name = $gds['name'];
                    }elseif(in_array('shop_name', $printContent) && $print_name){
                        $print_name = '';
                    }
                    if($print_name !== '') $goodsRemark[] = $print_name;
                }
                if(in_array('shop_code', $printContent)) $goodsRemark[] = $gds['procode'];
                if(in_array('guige_name', $printContent)) $goodsRemark[] = $gds['ggname'];
                if(in_array('guige_code', $printContent)) $goodsRemark[] = $gds['barcode'];
                $goodsRemark[] = 'x' . $gds['num'];
                $goodsRemark = array_filter($goodsRemark);

                if(!empty($goodsRemark)){
                    $line = implode(' ', $goodsRemark) . '； ';
                    $goodsLines[] = [
                        'content' => $line,
                        'rows'    => ceil($this->getVisualWidth($line) / $maxCharsPerLine),
                    ];
                }
            }
        }


        $userTotalRows = 0; //用户备注总行数
        foreach($userLines as $line){
            $userTotalRows += $line['rows'];
        }


        //备注未超 maxTotalLines 行
        if($userTotalRows >= $maxTotalLines){
            //备注过长截断到 maxTotalLines 行
            $finalLines = [];
            $cur = 0;
            foreach($userLines as $line){
                if($cur + $line['rows'] <= $maxTotalLines){
                    $finalLines[] = $line['content'];
                    $cur += $line['rows'];
                }else{
                    break;
                }
            }
            return implode("\n", $finalLines);
        }

        //无商品
        if(empty($goodsLines)){
            return implode("\n", array_column($userLines, 'content'));
        }

        //计算商品总行数
        $goodsTotalRows = 0;
        foreach($goodsLines as $line){
            $goodsTotalRows += $line['rows'];
        }

        //全部能放下
        if($userTotalRows + $goodsTotalRows <= $maxTotalLines){
            return implode("\n", array_merge(
                array_column($userLines, 'content'),
                array_column($goodsLines, 'content')
            ));
        }

        //需要裁剪商品（预留1行给省略提示）
        $maxGoodsRows = $maxTotalLines - $userTotalRows - 1;
        if($maxGoodsRows < 0){
            //连省略提示都放不下 → 只显示用户备注
            $finalLines = [];
            $cur = 0;
            foreach(array_column($userLines, 'content') as $line){
                $r = ceil($this->getVisualWidth($line) / $maxCharsPerLine);
                if($cur + $r <= $maxTotalLines){
                    $finalLines[] = $line;
                    $cur += $r;
                }else{
                    break;
                }
            }
            return implode("\n", $finalLines);
        }

        //从商品开头保留（按顺序）
        $remainingGoods = [];
        $currentGoodsRows = 0;
        for($i = 0; $i < count($goodsLines); $i++) {
            $line = $goodsLines[$i];
            if($currentGoodsRows + $line['rows'] <= $maxGoodsRows){
                $remainingGoods[] = $line;
                $currentGoodsRows += $line['rows'];
            }else{
                break;
            }
        }

        $finalLines = array_merge(
            array_column($userLines, 'content'),
            array_column($remainingGoods, 'content')
        );

        //只要有商品被隐藏，就加省略提示
        if(count($remainingGoods) < count($goodsLines)){
            $ellipsis = '共' . count($goodsDetail) . '件商品剩余已隐藏';
            if(count($finalLines) < $maxTotalLines){
                $finalLines[] = $ellipsis;
            }else{
                if(!empty($finalLines)){
                    $finalLines[count($finalLines) - 1] = $ellipsis;
                }
            }
        }
        return implode("\n", $finalLines);
    }

    /**
     * 计算字符串的视觉宽度（以汉字为单位）
     * - 中文字符：1.0
     * - 英文/数字/符号：0.5
     */
    private function getVisualWidth($str){
        $width = 0.0;
        $len = mb_strlen($str, 'UTF-8');
        for($i = 0; $i < $len; $i++){
            $char = mb_substr($str, $i, 1, 'UTF-8');
            // 判断是否为中文字符（Unicode 范围）
            if (preg_match('/^[\x{4e00}-\x{9fff}\x{3000}-\x{303f}\x{ff00}-\x{ffef}]+$/u', $char)) {
                $width += 1.0;
            } else {
                $width += 0.5;
            }
        }
        return $width;
    }

    /**
     * 修复快递面单 HTML 引号冲突
     * 解决：style='...font-family:"Microsoft Yahei"...' 导致的页面错乱
     */
    public function waybillHtml($html){
        if (empty($html)) return '';
        // 只处理 style='xxx' 格式，将内部双引号转为单引号，外层统一为双引号
        return preg_replace_callback("/style='([^']*)'/", function ($matches) {
            $styleContent = str_replace('"', "'", $matches[1]);
            return "style=\"{$styleContent}\"";
        }, $html);
    }

    //获取坐标的省市区
    public function getArea(){
        $ordertype = input('param.ordertype','');
        $ordertypeArr = \app\common\KdniaoExpress::getSupportedTypes();
        if(!in_array($ordertype,$ordertypeArr))  return json(['status'=>0,'msg'=>'参数错误']);

        $orderid = input('param.orderid/d','');
        $order = Db::name($ordertype.'_order')->where('id',$orderid)->where('aid',aid)->find();
        if(!$order)   return json(['status'=>0,'msg'=>'订单不存在']);

        $latitude = $order['latitude']??'';
        $longitude = $order['longitude']??'';
        if(!$latitude || !$longitude ) return json(['status'=>0,'msg'=>'订单坐标信息不存在']);

        $rdata = [];
        $rdata['status'] = 1;
        $rdata['msg'] = '获取成功';
        //读取该坐标是否有缓存
        $araacache_name = aid.'-'.$latitude.'-'.$longitude.'-area';
        $araacache = cache($araacache_name);
        if(!$araacache || empty($araacache)){
            $map_selection = \app\common\Common::getMapSelection(aid);
            if($map_selection){
                //高德
                $mapamap = new \app\custom\MapAmap(aid);
                $res = $mapamap->locationToAddress($latitude,$longitude);
            }else{
                //腾讯
                $mapqq = new \app\common\MapQQ(aid);
                $res = $mapqq->locationToAddress($latitude,$longitude);
            }
            if($res && $res['status']==1){
                cache($araacache_name,$res['province'].','.$res['city'].','.$res['district']);
                $rdata['receiver_province'] = $res['province'];
                $rdata['receiver_city'] = $res['city'];
                $rdata['receiver_area'] = $res['district'];
            }else{
                $msg = $res && $res['msg']?$res['msg']:'获取坐标信息出错';
                return json(['status'=>0,'msg'=>$msg]);
            }
        }else{
            list($receiverRrovince,$receiverCity,$receiverArea) = explode(',',$araacache);
            $rdata['receiver_province'] = $receiverRrovince;
            $rdata['receiver_city'] = $receiverCity;
            $rdata['receiver_area'] = $receiverArea;
        }
        return json($rdata);
    }
}