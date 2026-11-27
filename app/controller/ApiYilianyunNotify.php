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

namespace app\controller;
use app\BaseController;
use app\common\Yilianyun;
use think\facade\Db;
use think\facade\Log;

class ApiYilianyunNotify extends BaseController
{
    public function notify(){
        $message = 'ok';
        $postdata = $_POST;
        $client_id = input('param.client_id');
        $wifiprint = Db::name('wifiprint_set')->where('client_id',$client_id)->whereNotNull('rsa_publickey')->whereNotNull('aes_publickey')->find();
        $ras_publickey=  $wifiprint ? $wifiprint['rsa_publickey'] : '';
        $aes_publickey=  $wifiprint ? $wifiprint['aes_publickey'] : '';
        if(!$ras_publickey || !$aes_publickey){
            $message = '配置平台公钥';
            $this->logError('未查询到打印机或平台公钥未配置',$client_id);
        }
        $isVerify = Yilianyun::verifySignature($postdata['ciphertext'],$ras_publickey, base64_decode($postdata['signature']));
        if (!$isVerify){
            $message = '验签失败';
            $this->logError('验签失败',$client_id);
        }
        $params = Yilianyun::decode(base64_decode($postdata['ciphertext']), $aes_publickey, $postdata['iv'], base64_decode($postdata['tag']));
        if (!$params){
            $message = '解密失败';
            $this->logError('解密失败',$client_id);
        }
        $params_decode = json_decode($params,true);

        //原始数据
        $orderdata = $params_decode['order_other'];
        //扫码内容,目前支持,其他定制 https://v2d.diandashop.de/h5/32.html#/admin/hexiao/hexiao?type=shop&co=K47H54t2203F9VVC
        $scanned_code  = $orderdata['scanned_code'];
        $qqData = Yilianyun::getPathParams($scanned_code);
        $code =   $qqData['co'];
        if(empty($qqData['type']) || empty($code)){
            $this->logError('扫码内容缺少type或code参数',$client_id,$scanned_code);
            //缺少必要参数，带空参进 hexiao() 会因 $order 未定义报错并产生脏数据；直接返回 ok 避免易联云重推
            return json(Yilianyun::result($message));
        }

        //核销出错时记录原因（易联云只收到 message=ok，失败原因需靠日志排查）
        $res = $this->hexiao($qqData['type'],$code,$client_id);
        $rdata = ($res instanceof \think\Response) ? $res->getData() : array();
        if(isset($rdata['status']) && $rdata['status'] == 0){
            $this->logError('核销失败：'.$rdata['msg'],$client_id,$scanned_code);
        }
        
        return json(Yilianyun::result($message));
    }
    
    /**
     * 错误日志：统一前缀，排查时 grep「[易联云推送]」
     * @param string $msg       失败原因
     * @param string $client_id 应用ID
     * @param mixed  $extra     附加排查信息（如扫码内容）
     */
    private function logError($msg,$client_id = '',$extra = ''){
        $line = '[易联云推送] '.$msg.' | client_id='.$client_id.' | ip='.request()->ip();
        if($extra !== ''){
            $extra = is_array($extra) ? json_encode($extra,JSON_UNESCAPED_UNICODE) : $extra;
            $line .= ' | extra='.mb_substr($extra,0,500);
        }
        Log::error($line);
    }
    
    /**
     * 核销入口：只负责事务边界与异常兜底，实际核销逻辑见 hexiaoRun()
     * 订单状态与 hexiao_order 核销记录必须同成败，否则统计/限次会与实际核销状态不一致
     */
    private function hexiao($type,$code,$client_id){
        try{
            return $this->hexiaoRun($type,$code,$client_id);
        }catch(\Throwable $e){
            Db::rollback();
            $this->logError('核销写库失败：'.$e->getMessage(),$client_id);
            return json(['status'=>0,'msg'=>'系统繁忙，请稍后重试']);
        }
    }
    
    private function hexiaoRun($type,$code,$client_id){
        $remark = '扫码核销';
        $title = '';
        if($type =='coupon'){
            $order = Db::name('coupon_record')->where('code', $code)->find();
            if(!$order) return json(['status'=>0,'msg'=>t('优惠券').'不存在']);
            $aid = $order['aid'];
            //判断 订单是否在打印机所属平台商户中
            if(!self::checkAidBid($client_id,$aid,$order['bid'])){
                return json(['status'=>0,'msg'=>'未查询到打印机']);
            }

            $title = $order['couponname'];
            if($order['status']==1) return json(['status'=>0,'msg'=>t('优惠券').'已使用']);
            if($order['starttime'] > time()) return json(['status'=>0,'msg'=>t('优惠券').'尚未生效']);
            if($order['endtime'] < time()) return json(['status'=>0,'msg'=>t('优惠券').'已过期']);
            if($order['type']==3 && $order['used_count']>=$order['limit_count']) return  json(['status'=>0,'msg'=>'已达到使用次数']);
            if($order['type']==3 && $order['limit_perday'] > 0){ //是否达到每天使用次数限制
                $dayhxnum = Db::name('hexiao_order')->where('orderid',$order['id'])->where('type','coupon')->where('createtime','between',[strtotime(date('Y-m-d 00:00:00')),strtotime(date('Y-m-d 23:59:59'))])->count();
                if($dayhxnum >= $order['limit_perday']){
                    return  json(['status'=>0,'msg'=>'该计次券每天最多核销'.$order['limit_perday'].'次']);
                }
            }
            //校验全部通过，开始写库
            Db::startTrans();
            if($order['type']==3){//计次券
                $hxnum = 1;
                Db::name($type.'_record')->where(['aid'=>$aid,'code'=>$code])->inc('used_count',$hxnum)->update();
                if($order['used_count']+$hxnum>=$order['limit_count']){
                    Db::name($type.'_record')->where(['aid'=>$aid,'code'=>$code])->update(['status'=>1,'usetime'=>time(),'remark'=>$remark]);
                }
            }else{
                Db::name($type.'_record')->where(['aid'=>$aid,'code'=>$code])->update(['status'=>1,'usetime'=>time(),'remark'=>$remark]);
                $record = Db::name($type.'_record')->where(['aid'=>$aid,'code'=>$code])->find();
                //useCoupon 移到事务 commit 后执行（见方法末尾），避免与 Coupon::send() 内部 startTrans 嵌套
            }
        }elseif ($type =='shop'){
            $order = db($type.'_order')->where(['hexiao_code'=>$code])->find();
            if(!$order) return json(['status'=>0,'msg'=>'订单不存在']);
            $title = $order['title'];
            $aid = $order['aid'];
            //判断 订单是否在打印机所属平台和商户中
            if(!self::checkAidBid($client_id,$aid,$order['bid'])){
                return json(['status'=>0,'msg'=>'未查询到打印机']);
            }
            if($order['status']==0) return json(['status'=>0,'msg'=>'订单未支付']);
            if($order['status']==3) return json(['status'=>0,'msg'=>'订单已核销']);
            if($order['status']==4) return json(['status'=>0,'msg'=>'订单已关闭']);
            //校验全部通过，开始写库
            Db::startTrans();
            db($type.'_order')->where(['aid'=>$aid,'hexiao_code'=>$code])->update(['status'=>3,'collect_time'=>time(),'collect_source'=>4,'collect_operator'=>defined('uid') ? uid : 0,'remark'=>$remark]);
            Db::name($type.'_order_goods')->where(['aid'=>$aid,'orderid'=>$order['id']])->update(['status'=>3,'endtime'=>time()]);
            \app\common\Member::uplv($aid,$order['mid']);
        }else{
            //非法type：既不走优惠券也不走商城订单，$order 未定义，继续向下会往 hexiao_order 写一条 aid/bid 全空的脏记录
            $this->logError('不支持的核销类型：'.$type,$client_id,$code);
            return json(['status'=>0,'msg'=>'不支持的核销类型']);
        }
                
        $data = array();
        $data['aid'] = $order['aid'];
        $data['bid'] = $order['bid'];
        $data['uid'] = 0;
        $data['mid'] = $order['mid'];
        $data['orderid'] = $order['id'];
        $data['ordernum'] = date('ymdHis').$aid.rand(1000,9999);
        $data['title'] = $title;
        $data['type'] = $type;
        $data['createtime'] = time();
        $data['remark'] = $remark;
        $data['mdid']   = 0;
        Db::name('hexiao_order')->insert($data);
        Db::commit();

        //事务外的副作用（无法回滚）：useCoupon 触发积分/余额/赠券/模板消息，且 Coupon::send() 内部自开事务，放此处避免嵌套悬挂
        if($type =='coupon' && $order['type'] != 3){
            \app\common\Coupon::useCoupon($aid,$record['id'],'hexiao');
        }

        //打印属外部副作用、无法回滚，放在事务提交后执行，避免事务回滚时小票已出
        if($type =='coupon'){
            \app\common\Wifiprint::couponPrint($aid,$order['bid'],$order['id'],0);
        }elseif ($type =='shop'){
            //print_zt_type k8扫码，自提订单强制打印,不受自提订单设置控制
            \app\common\Wifiprint::print($aid,'shop',$order['id'],0,-1,-1,'shop',-1,['print_zt_type' => 1]);
        }
    }
    
    //检测核销订单的aid,bid是否有配置 该应用
    public static function checkAidBid($client_id,$aid,$bid){
        $wifiprint_list =Db::name('wifiprint_set')->where('client_id',$client_id)->field('aid,bid')->where('status',1)->select()->toArray();
        $is_have = 0;
        foreach($wifiprint_list as $key=>$val){
            if($val['aid'] == $aid && $val['bid'] == $bid){
                $is_have = 1;
            }
        }
         return $is_have;
    }
    
    //TODO: 打印回调未完成 —— 当前是调试桩，把易联云推送的任意请求参数序列化后往 ddwx_test 表灌数据，
    //生产环境会累积大量噪声数据，应改为解析易联云推送回调（订单/打印机/打印结果）并更新对应订单/记录的打印状态
    public function printFinish(){
        $param = input('param.');
        $insert = [
            'content' => json_encode($param,JSON_UNESCAPED_UNICODE)
        ];
        Db::name('test') -> insert($insert);
        return json(['data' => 'OK']);
    }
}
