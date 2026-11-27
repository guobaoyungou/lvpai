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


namespace app\controller\yingxiao;
use app\controller\Common;
use think\facade\View;
use think\facade\Db;

class DataStatistics extends Common
{
    public function initialize(){
		parent::initialize();
	}
	//index
    public function index(){
        //统计的模块
        $types = ['shop','collage','kanjia','seckill','tuangou' ,'yuyue'];

        //判断权限
        $admin_user = db('admin_user')->where('aid',aid)->where('bid',bid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
        if($admin_user['auth_type'] != 1){
            $admin_auth = json_decode($admin_user['auth_data'],true);
            //只判断是否有每个模块的商品权限，如果没有商品权限，就不会显示此模块数据
            //商城
            if(!in_array('ShopProduct/index,ShopProduct/*,ShopCode/*',$admin_auth)){
                $key = array_search('shop', $types);
                if ($key !== false) {
                    unset($types[$key]);
                }
            }

            //多人拼团
            if(!in_array('CollageProduct/index,CollageProduct/*,CollageCode/*',$admin_auth)){
                $key = array_search('collage', $types);
                if ($key !== false) {
                    unset($types[$key]);
                }
            }

            //砍价
            if(!in_array('KanjiaProduct/index,KanjiaProduct/*,KanjiaCode/*',$admin_auth)){
                $key = array_search('kanjia', $types);
                if ($key !== false) {
                    unset($types[$key]);
                }
            }

            //秒杀
            if(!in_array('SeckillProduct/index,SeckillProduct/*,SeckillCode/*',$admin_auth)){
                $key = array_search('seckill', $types);
                if ($key !== false) {
                    unset($types[$key]);
                }
            }

            //团购
            if(!in_array('TuangouProduct/index,TuangouProduct/*,TuangouCode/*',$admin_auth)){
                $key = array_search('tuangou', $types);
                if ($key !== false) {
                    unset($types[$key]);
                }
            }

            //预约
            if(!in_array('YuyueList/index,YuyueList/*',$admin_auth)){
                $key = array_search('yuyue', $types);
                if ($key !== false) {
                    unset($types[$key]);
                }
            }
        }

        if(empty($types)){
            showmsg('无权限操作');
        }

        $type_arr=[];
        foreach ($types as $type){
            $type_arr[$type] = \app\common\Order::getOrderTypeName($type,1);
        }

        $money_arr = ['￥0.01~100','￥100.01~400','￥400.01~700','￥700.01~1000','￥1000.01~1300','￥1300.01~1900','￥1900.01~2900','￥2900.01~3600','￥3600.01~4600','￥4600.01~5000','￥5000+',];
        if(request()->isAjax()){
            $params = input('param.params');

            $b_id = null;
            if(bid > 0){
                $b_id = bid;
            }else{
                $b_id = ($params['sousData']['b_name'] != '-1') ? $params['sousData']['b_name'] : null;
            }

            $freight_id = $params['sousData']['freight_id'] ? trim($params['sousData']['freight_id']) : '';
            $timeRange = $params['timeRange'] ?? 'today';
            $ctime = $params['customDate'] ?? '';
            $qus = $params['qus'] ?? 'sales';

            //时间
            $time_where = [];
            $a_time_where = [];
            if($timeRange == 'today'){
                //今日
                $s_time = strtotime(date('Y-m-d',time()).' 00:00:00');
                $e_time = time();
                $date_arr = $this->getSevenTimePoints($s_time,$e_time,'H:i');
            }else if($timeRange == '7days'){
                //最近7天
                $e_time = strtotime(date('Y-m-d',time())) + 86399;
                $s_time = strtotime("-7 days", $e_time);
                $date_arr = $this->getSevenTimePoints($s_time,$e_time,'Y-m-d');
            }else if($timeRange == '30days'){
                //最近30天
                $e_time = strtotime(date('Y-m-d',time())) + 86399;
                $s_time = strtotime("-30 days", $e_time);
                $date_arr = $this->getSevenTimePoints($s_time,$e_time,'Y-m-d');
            }else if($timeRange == 'month'){
                //本月
                $s_time = mktime(0,0,0,date("m"),1,date("Y"));
                $e_time = mktime(23,59,59,date('m'),date('t'),date('Y'));
                $date_arr = $this->getSevenTimePoints($s_time,$e_time,'Y-m-d');
            }else if($timeRange == 'custom'){
                if ($ctime) {
                    $ctimeArr = explode(' ~ ', $ctime);
                    $s_time = strtotime($ctimeArr[0]);
                    $e_time = strtotime($ctimeArr[1]) + 86400 - 1;
                    $date_arr = $this->getSevenTimePoints($s_time,$e_time,'Y-m-d');
                }
            }

            if($s_time && $e_time){
                $time_where[] = ['p.createtime', 'between', [$s_time, $e_time]];
                $a_time_where[] = ['createtime', 'between', [$s_time, $e_time]];
            }

            $data = [];
            $data_arr =[];

            //商品类型销售占比
            $total_money = $total_order_num = $total_member_num = $total_kdj = 0;
            $type_member_nums = []; // 存储各类型的会员数（用于展示）
            $all_mids = []; // 收集所有会员ID
            foreach ($type_arr as $kk=>$vv){
                $where = [];
                $where[] = ['p.aid','=',aid];
                $where[] = ['p.status', '=', 1];
                //$where[] = ['o.status', 'in', [1,2,3]];
                if(!is_null($b_id)){
                    $where[] = ['p.bid','=',$b_id];
                }
                $where[] = ['p.type','=',$kk];
                if($kk != 'yuyue'){
                    if($freight_id){
                        $where[] = ['o.freight_id','=',$freight_id];
                    }
                }

                if($kk == 'shop'){
                    $where[] = ['o.platform', '<>', 'admin'];

                    $a_where = [];
                    $a_where[] = ['aid','=',aid];
                    $a_where[] = ['platform','=','admin'];
                    $a_where[] = ['status', 'in', [1,2,3]];
                    if(!is_null($b_id)){
                        $a_where[] = ['bid','=',$b_id];
                    }
                    if($freight_id){
                        $a_where[] = ['freight_id','=',$freight_id];
                    }
                }

                //累计销售额
                $z_money = Db::name('payorder')->alias('p')->Join($kk.'_order o','o.id = p.orderid')->where($where)->where($time_where)->field('sum(p.money - p.refund_money) as z_money,sum(p.refund_money) as z_refund_money')->find();
                $total_money += round($z_money['z_money'], 2);
                $data_arr[$kk]['total_money'] = round($z_money['z_money'], 2);
                $data_arr[$kk]['z_refund_money'] = round($z_money['z_refund_money'], 2);

                //后台录入订单
                if($kk == 'shop'){
                    $a_z_money = Db::name('shop_order')->where($a_where)->where($a_time_where)->field('sum(totalprice - refund_money) as z_money,sum(refund_money) as z_refund_money')->find();

                    $data_arr[$kk]['total_money'] += round($a_z_money['z_money'], 2);
                    $total_money += round($a_z_money['z_money'], 2);
                    $data_arr[$kk]['z_refund_money'] += round($a_z_money['z_refund_money'], 2);
                }

                //累计订单数
                $ljdds = Db::name('payorder')->alias('p')->Join($kk.'_order o','o.id = p.orderid')->where($where)->where($time_where)->count();
                $total_order_num += $ljdds;
                $data_arr[$kk]['order_num'] = $ljdds;

                //后台录入订单
                if($kk == 'shop'){
                    $a_total_order_num = Db::name('shop_order')->where($a_where)->where($a_time_where)->count();
                    $total_order_num +=  $a_total_order_num;
                    $data_arr[$kk]['order_num'] += $a_total_order_num;
                }

                //退款订单数
                $refund_order_num = Db::name('payorder')->alias('p')->Join($kk.'_order o','o.id = p.orderid')->where($where)->where($time_where)->where('p.refund_money','>',0)->count();

                //后台录入订单
                if($kk == 'shop'){
                    $a_refund_order_num = Db::name('shop_order')->where($a_where)->where($a_time_where)->where('refund_money','>',0)->count();
                    $refund_order_num += $a_refund_order_num;
                }

                //退款率
                $data_arr[$kk]['tkl'] = bcmul(($refund_order_num / $data_arr[$kk]['order_num']),100,2);

                //减掉退款订单
                $total_order_num = $total_order_num - $refund_order_num;
                $data_arr[$kk]['order_num'] = $data_arr[$kk]['order_num'] - $refund_order_num;

                //累计支付会员
                $data_arr[$kk]['member_num'] = Db::name('payorder')->alias('p')->Join($kk.'_order o','o.id = p.orderid')->where($where)->where($time_where)->where('p.refund_money','=',0)->group('p.mid')->count();

                //后台录入订单
                if($kk == 'shop'){
                    $a_member_num = Db::name('shop_order')->where($a_where)->where($a_time_where)->where('refund_money','=',0)->group('mid')->count();
                    $data_arr[$kk]['member_num'] += $a_member_num;
                }

                $type_kdj = bcdiv($data_arr[$kk]['total_money'],$data_arr[$kk]['order_num'],2);//客单价 = 总销售额 ÷ 总订单数
                $data_arr[$kk]['type_kdj'] = $type_kdj ? '￥'.$type_kdj : "￥0";
                $data_arr[$kk]['name'] = $vv;

                // 统计该类型的会员ID列表
                $mids = Db::name('payorder')->alias('p')
                    ->Join($kk.'_order o','o.id = p.orderid')
                    ->where($where)->where($time_where)
                    //->where('p.refund_money','=',0)
                    ->column('p.mid');

                $type_member_nums[$kk] = count(array_unique($mids));
                $all_mids = array_merge($all_mids, $mids);

                if($kk == 'shop'){
                    $a_mids = Db::name('shop_order')->where($a_where)->where($a_time_where)->column('mid');
                    $a_rr_mids = array_merge($mids, $a_mids);
                    $type_member_nums[$kk] = count(array_unique($a_rr_mids));

                    $all_mids = array_merge($all_mids, $a_mids);
                }
            }

            $total_money = round($total_money,2);
            $data['total_money'] = '￥'.sprintf('%g',$total_money);
            $data['total_order_num'] = $total_order_num;
           // $data['total_member_num'] = $total_member_num;
            // 全局去重的总会员数
            $real_total_member_num = count(array_unique($all_mids));
            $data['total_member_num'] = $real_total_member_num;
            $total_kdj = bcdiv($total_money,$total_order_num,2);//客单价 = 总销售额 ÷ 总订单数
            $data['total_kdj'] = $total_kdj ? '￥'.sprintf('%g',$total_kdj) : "￥0";

            //销售占比
            $xszb = [];
            $type_date_arr =[];
            $i = 0;
            foreach ($data_arr as $kkk=>$vvv){
                $xszb[] = ['value' => $vvv['total_money'],'percent'=>bcmul(( $vvv['total_money'] / $total_money),100,2),'name'=>$vvv['name']];
                $type_date_arr[$i]['total_money'] = $vvv['total_money'] ?? 0;
                $type_date_arr[$i]['z_refund_money'] = $vvv['z_refund_money'] ?? 0;
                $type_date_arr[$i]['type_kdj'] = $vvv['type_kdj'] ?? 0;
                $type_date_arr[$i]['tkl'] = $vvv['tkl'] > 0 ? $vvv['tkl'].'%' : 0;
                $type_date_arr[$i]['order_num'] = $vvv['order_num'] ?? 0;
                $type_date_arr[$i]['name'] = $vvv['name'] ?? '';
                $type_date_arr[$i]['member_num'] = $vvv['member_num'] ?? 0;
                $i++;
            }
            //var_dump($data_arr);

            $data['type_date_arr'] = $type_date_arr;
            $data['xszb'] = $xszb;
            $data['date_arr'] = $date_arr ?? [];

            //销售趋势对比图
            $sxqsdb = [];
            foreach ($type_arr as $kk=>$vv){
                $time_date = [];
                if ($date_arr){
                    $dyg_vd = '';
                    foreach ($date_arr as $vk => $vd){
                        if($vk == 0){
                            $dyg_vd = $vd;
                        }
                        $where = [];
                        $where[] = ['p.aid','=',aid];
                        $where[] = ['p.status', '=', 1];
                        if(!is_null($b_id)){
                            $where[] = ['p.bid','=',$b_id];
                        }
                        $where[] = ['p.type','=',$kk];
                        if($kk != 'yuyue'){
                            if($freight_id){
                                $where[] = ['o.freight_id','=',$freight_id];
                            }
                        }

                        if($kk == 'shop'){
                            $where[] = ['o.platform', '<>', 'admin'];

                            $a_where = [];
                            $a_where[] = ['aid','=',aid];
                            $a_where[] = ['platform','=','admin'];
                            $a_where[] = ['status', 'in', [1,2,3]];
                            if(!is_null($b_id)){
                                $a_where[] = ['bid','=',$b_id];
                            }
                            if($freight_id){
                                $a_where[] = ['freight_id','=',$freight_id];
                            }
                        }

                        if($timeRange == 'today'){
                            $s_time = strtotime(date('Y-m-d',time()).' '. $dyg_vd);
                            $e_time = strtotime(date('Y-m-d',time()).' '. $vd.':59');
                        }else{
                            //$s_time = strtotime($vd.' 00:00:00');
                            $s_time = strtotime($dyg_vd.' 00:00:00');
                            $e_time = strtotime($vd.' 23:59:59');
                        }
                        $time_where1 = [];
                        $a_time_where1 = [];
                        $time_where1[] = ['p.createtime', 'between', [$s_time, $e_time]];
                        $a_time_where1[] = ['createtime', 'between', [$s_time, $e_time]];

                        if($qus == 'sales'){
                            //累计销售额
                            $z_money = Db::name('payorder')->alias('p')->Join($kk.'_order o','o.id = p.orderid')->where($where)->where($time_where1)->field('sum(p.money - p.refund_money) as z_money')->find();
                            $zzmoney = round($z_money['z_money'], 2);

                            if($kk == 'shop'){
                                $a_z_money = Db::name('shop_order')->where($a_where)->where($a_time_where1)->fieldRaw('sum(totalprice - refund_money) as z_money')->find();
                                $zzmoney += round($a_z_money['z_money'], 2);
                            }

                            $time_date[] = round($zzmoney, 2);

                        }else if ($qus == 'orders'){
                            //累计订单数
                            $zzmoney = Db::name('payorder')->alias('p')->Join($kk.'_order o','o.id = p.orderid')->where($where)->where($time_where1)->count();

                            if($kk == 'shop'){
                                $a_time_date = Db::name('shop_order')->where($a_where)->where($a_time_where1)->count();
                                $zzmoney += $a_time_date;
                            }

                            $time_date[] = round($zzmoney, 2);
                        }else if ($qus == 'members'){
                            //累计支付会员
                            $zzmoney = Db::name('payorder')->alias('p')->Join($kk.'_order o','o.id = p.orderid')->where($where)->where($time_where1)->group('p.mid')->count();
                            //var_dump(Db::name('payorder')->getLastSql());

                            if($kk == 'shop'){
                                $a_time_date = Db::name('shop_order')->where($a_where)->where($a_time_where1)->group('mid')->count();
                                $zzmoney += $a_time_date;
                            }

                            $time_date[] = round($zzmoney, 2);
                        }

                    }
                }
                $sxqsdb[] = ['name' => $vv,'type' => 'line','stack' => '总量','data' => $time_date];
                $data['sxqsdb'] = $sxqsdb ?? [];

            }

            //会员消费数据
            $member_data = [];
            $all_mids = array_unique($all_mids);
            $new_member_xfsj = [];
            if($all_mids){
                foreach ($all_mids as $k=>$v){
                    $totalConsumption = 0;
                    foreach ($type_arr as $kk=>$vv){
                        $where = [];
                        $where[] = ['p.aid','=',aid];
                        $where[] = ['p.status', '=', 1];
                        $where[] = ['p.mid', '=', $v];
                        if(!is_null($b_id)){
                            $where[] = ['p.bid','=',$b_id];
                        }
                        $where[] = ['p.type','=',$kk];
                        if($kk != 'yuyue'){
                            if($freight_id){
                                $where[] = ['o.freight_id','=',$freight_id];
                            }
                        }

                        if($kk == 'shop') {
                            $where[] = ['o.platform', '<>', 'admin'];

                            $a_where = [];
                            $a_where[] = ['aid', '=', aid];
                            $a_where[] = ['platform', '=', 'admin'];
                            $a_where[] = ['status', 'in', [1, 2, 3]];
                            $a_where[] = ['mid', '=', $v];
                            if (!is_null($b_id)) {
                                $a_where[] = ['bid', '=', $b_id];
                            }
                            if ($freight_id) {
                                $a_where[] = ['freight_id', '=', $freight_id];
                            }
                        }
                        $sub_total  = Db::name('payorder')->alias('p')->Join($kk.'_order o','o.id = p.orderid')
                            ->where($where)->where($time_where)
                            ->sum(Db::raw('p.money - p.refund_money'));
                        $totalConsumption += (float)$sub_total ?? 0;

                        if($kk == 'shop'){
                            $a_sub_total  = Db::name('shop_order')->where($a_where)->where($a_time_where)->sum(Db::raw('totalprice - refund_money'));
                            $totalConsumption += (float)$a_sub_total ?? 0;
                        }
                    }

                    $new_member_xfsj[$v]['totalConsumption'] = $totalConsumption ?? 0;
                }
            }
            foreach ($money_arr as $km=>$vm){
                $sj = explode('~',$vm);
                $sj[0] = ltrim($sj[0],'￥');
                $sj[0] = rtrim($sj[0],'+');
                $sj[1] = $sj[1] ?? 99999999;

                $lej_xf = 0;//累计消费
                $lej_rs = 0;//累计人数
                foreach ($new_member_xfsj as $k=>$v){
                    if($v['totalConsumption'] >= $sj[0] && $v['totalConsumption'] <= $sj[1]){
                        $lej_xf += $v['totalConsumption'];
                        $lej_rs++;
                    }
                }

                $member_data[] = ['value' =>$lej_rs,'totalConsumption' =>$lej_xf ? sprintf('%g',round($lej_xf,2)) : 0,'zb' => sprintf('%g',bcmul(( $lej_rs / $data['total_member_num']),100,2)),'rjxf' =>sprintf('%g',bcdiv($lej_xf,$lej_rs,2) ?? 0)];
            }
            $data['member_data'] = $member_data ?? [];

            return json(['status'=>1,'msg'=>'查询成功','data'=>$data]);
        }

        $where_f = [];
        $where_f[] = ['aid','=',aid];
        $where_f[] = ['status','=',1];
        if(bid > 0){
            $where_f[] = ['bid','=',bid];
        }
        $freight = Db::name('freight')->where($where_f)->field('id,bid,name')->select()->toArray();
        if($freight){
            foreach ($freight as &$fv){
                if($fv['bid'] == 0){
                    $fv['name'] = $fv['name']."(平台)";
                }else{
                    $fv['name'] = $fv['name']."(商户ID:".$fv['bid'].")";
                }
            }
            unset($fv);
        }
        View::assign('freight',$freight);

        if(!bid){
            $business = Db::name('business')->where('aid',aid)->where('status',1)->field('id,name')->order('id desc')->select()->toArray();
            if($business){
                foreach ($business as &$bv){
                    $bv['name'] = $bv['name']."(ID:".$bv['id'].")";
                }
                unset($bv);
            }
            View::assign('business',$business);
        }

        $type_name = [];
        foreach ($type_arr as $key => $value) {
            $type_name[] = $value;
        }
        View::assign('type_name',$type_name);
        View::assign('bid',bid);
        View::assign('money_arr',$money_arr);

        return View::fetch();
    }

    public function getFreightList() {
        $bid = input('param.bid');

        $where = [];
        $where[] = ['aid','=',aid];
        if($bid != '-1'){
            $where[] = ['bid','=',$bid];
        }

        $freight = Db::name('freight')->where($where)->field('id,bid,name')->select()->toArray();
        if($freight){
            foreach ($freight as &$fv){
                if($fv['bid'] == 0){
                    $fv['name'] = $fv['name']."(平台)";
                }else{
                    $fv['name'] = $fv['name']."(商户ID:".$fv['bid'].")";
                }
            }
        }

        return json(['status'=>1,'data'=>$freight]);
    }

    /**
     * 获取两个时间点之间的7个间隔时间点
     * @param string $startTime 开始时间（Y-m-d H:i:s 或 Y-m-d）
     * @param string $endTime   结束时间（Y-m-d H:i:s 或 Y-m-d）
     * @param string $format    返回格式（默认 'Y-m-d H:i'）
     * @return array
     */
    public function getSevenTimePoints($startTime, $endTime, $format = 'Y-m-d H:i') {
        // 转换为时间戳
        $start = $startTime;
        $end = $endTime;

        if ($start === false || $end === false) {
            return [];
        }

        // 计算总时间差（秒）
        $totalSeconds = $end - $start;

        // 计算每个间隔的秒数（7个点，6个间隔）
        $interval = floor($totalSeconds / 6);

        $timePoints = [];
        for ($i = 0; $i < 7; $i++) {
            $timePoints[] = date($format, $start + ($i * $interval));

        }

        return $timePoints;
    }
}
