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
// 相关文档 https://developers.weixin.qq.com/doc/oplatform/Third-party_Platforms/2.0/product/weapp_wxverify.html
// +----------------------------------------------------------------------
namespace app\custom;
use think\facade\Db;
use think\facade\Log;
class WxProxyverify
{
    //统一处理获取token
    public function getToken($aid,$authorizer_appid='',$type=0){
        if($aid == 1){
            $resToken = self::getAuthorizerToken($aid,$authorizer_appid,$type);
            if(!$resToken || $resToken['status'] == 0){
                $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
                return ['status'=>0,'msg'=>$msg];
            } 
            $access_token = $resToken['access_token'];
        }else{
            $iscache = false;
            if($type == 1) $iscache = true;
            $access_token = \app\common\Wechat::access_token($aid,'wx',$iscache);
        }
        if(!$access_token){
            return ['status'=>0,'msg'=>'access_token获取失败'];
        }
        return ['status'=>1,'access_token'=>$access_token];
    }

    //获取token type 0或缓存，1重新获取
    public static function getAuthorizerToken($aid,$authorizer_appid,$type=0){
        $find = Db::name('wx_proxyverify_authorizer')->where('authorizer_appid',$authorizer_appid)->where('aid',$aid)->field('id,refresh_token')->find();
        if(!$find) return ['status'=>0,'msg'=>'未查询到该小程序授权信息'];
        $authorizer_refresh_token = $find['refresh_token'];

        $componentinfo = getSysset('component');
        if(!$componentinfo['appid']) return ['status'=>0,'msg'=>'开发平台设置不全'];

        $access_token = cache('authorizer_access_token-'.$authorizer_appid);
        if($type== 1 || !$access_token || empty($access_token)){
            $appinfo = Db::name('admin_setapp_wx')->where('aid',$aid)->where('appid',$authorizer_appid)->find();

            //授权接入，查询token
            if($type== 0 && $appinfo  && $appinfo['authtype']==1){
                $tokendata = Db::name('access_token')->where('appid',$authorizer_appid)->find();
                if($tokendata && !empty($tokendata['access_token']) && $tokendata['expires_time'] > time()){
                    return ['status'=>1,'access_token'=>$tokendata['access_token']];
                }
            }

            $access_token = \app\common\Wechat::component_access_token();
            if(!$access_token){
                return ['status'=>1,'access_token'=>''];
            }
            $url = 'https://api.weixin.qq.com/cgi-bin/component/api_authorizer_token?access_token='.$access_token;
            $data = array();
            $data['component_appid']  = $componentinfo['appid'];
            $data['authorizer_appid'] = $authorizer_appid;
            $data['authorizer_refresh_token'] = $authorizer_refresh_token;
            $rs = request_post($url,jsonEncode($data));
            $rs = json_decode($rs,true);
            if($rs && $rs['authorizer_access_token']){

                $access_token = $rs['authorizer_access_token'];
                cache('authorizer_access_token-'.$authorizer_appid, $access_token,time()+7000);
                //授权接入，存储token
                if($appinfo  && $appinfo['authtype']==1){ 
                    Db::name('access_token')->where('appid',$authorizer_appid)->update(['access_token'=>$access_token,'expires_time'=>time()+7000]);
                }
                return ['status'=>1,'access_token'=>$access_token];
            }else{
                return ['status'=>1,'access_token'=>''];
            }
        }else{
            return ['status'=>1,'access_token'=>$access_token];
        }
    }

    //拉取已授权的账号信息 https://developers.weixin.qq.com/doc/oplatform/openApi/authorization-management/api_getauthorizerlist.html
    public static function getAuthorizerList($aid,$bid,$offset=0,$limit=20,$type="all"){
        if($aid > 1 || $bid > 0) showmsg('无访问权限');

        $componentinfo = getSysset('component');
        if(!$componentinfo['appid']) return ['status'=>0,'msg'=>'开发平台设置不全'];

        $data = [];
        $data['component_appid'] = $componentinfo['appid'];
        $data['offset'] = $offset;
        $data['limit'] = $limit;
        $access_token = \app\common\Wechat::component_access_token();
        if(!$access_token){
            return ['status'=>0,'msg'=>'access_token获取失败'];
        }
        $url = 'https://api.weixin.qq.com/cgi-bin/component/api_get_authorizer_list?access_token='.$access_token;
        $data = jsonEncode($data);
        $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
        $res  = json_decode($res,true);

        if($res['errcode'] == 0){
            $total_count = $res['total_count'] ??0;
            $list = $res['list'] && !empty($res['list'])?$res['list']:[];
            $nexttongbu = false;
            if($list){
                $count= count($list);
                foreach($list as $lv){

                    //查询获取授权账号详情
                    $res2 = self::getAuthorizerInfo($componentinfo['appid'],$lv['authorizer_appid']);
                    $authorizer_info = $res2['authorizer_info']??[];
                    $authorization_info = $res2['authorization_info']??[];

                    //处理数据
                    self::dealAuthorizerData($authorizer_info,$authorization_info,$lv['authorizer_appid'],$lv['refresh_token'],$lv['auth_time'],$type);
                }
                unset($lv);
                if($count>= $limit){

                    //查询是否超出了总数量
                    $getnum = ($offset+1)*$limit;
                    $chanum = $total_count - $getnum;
                    if($chanum>0){
                        $nexttongbu = true;
                    }
                    if($type == 'new'){
                        $offset++;
                        $res = self::getAuthorizerList($offset,$limit);
                        return $res;
                    }
                }
            }
            return ['status'=>1,'msg'=>'获取成功','nexttongbu'=>$nexttongbu];
        } else{
            $errormsg = \app\common\Wechat::geterror($res['errcode']);
            $errormsg = $errormsg?$errormsg:'提交失败';
            return ['status' =>0,'msg'=>$errormsg];
        }
    }

    //处理数据
    public static function dealAuthorizerData($authorizer_info,$authorization_info,$authorizer_appid='',$refresh_token='',$auth_time=0,$type="all"){
        $data = [];
        //仅记录小程序类型
        $data["MiniProgramInfo"]= $authorizer_info['MiniProgramInfo'] && !empty($authorizer_info['MiniProgramInfo'])?json_encode($authorizer_info['MiniProgramInfo'],JSON_UNESCAPED_UNICODE):'';
        if(!$data["MiniProgramInfo"]) return;
        if($authorizer_info && !empty($authorizer_info)){
            $data["nick_name"]= $authorizer_info['nick_name']??'';
            $data["head_img"]= $authorizer_info['head_img']??'';
            //公众号/小程序类型
            $data["service_type_info"]= $authorizer_info['service_type_info'] && !empty($authorizer_info['service_type_info'])?json_encode($authorizer_info['service_type_info'],JSON_UNESCAPED_UNICODE):'';
            if($data["service_type_info"]){
                $data["service_type_id"]= $authorizer_info["service_type_info"]['id']??0;
                $data["service_type_name"]= $authorizer_info["service_type_info"]['name']??'';
            }
            //公众号/小程序认证类型
            $data["verify_type_info"]= $authorizer_info['verify_type_info'] && !empty($authorizer_info['verify_type_info'])?json_encode($authorizer_info['verify_type_info'],JSON_UNESCAPED_UNICODE):'';
            if($data["verify_type_info"]){
                $data["verify_type_id"] = $authorizer_info["verify_type_info"]['id']??-1;
                if($data["verify_type_id"] > -1){
                    $data['verify_status'] = 2; //已认证
                }else{
                    $data['verify_status'] = 0; //未认证
                }
                $data["verify_type_name"]= $authorizer_info["verify_type_info"]['name']??'';
            }

            $data["user_name"]= $authorizer_info['user_name'] ??'';
            $data["alias"]= $authorizer_info['alias'] ??'';
            $data["qrcode_url"]= $authorizer_info['qrcode_url'] ??'';
            $data["business_info"]= $authorizer_info['business_info'] && !empty($authorizer_info['business_info'])?json_encode($authorizer_info['business_info'],JSON_UNESCAPED_UNICODE):'';
            $data["principal_name"]= $authorizer_info['principal_name'] ??'';
            $data["signature"]= $authorizer_info['signature'] ??'';
            //$data["MiniProgramInfo"]= $authorizer_info['MiniProgramInfo'] && !empty($authorizer_info['MiniProgramInfo'])?json_encode($authorizer_info['MiniProgramInfo'],JSON_UNESCAPED_UNICODE):'';


            $data["register_type"]= $authorizer_info['register_type'] ??0;
            $data["account_status"]= $authorizer_info['account_status'] ??0;
            $data["basic_config"]= $authorizer_info['basic_config'] && !empty($authorizer_info['basic_config'])?json_encode($authorizer_info['basic_config'],JSON_UNESCAPED_UNICODE):'';
            $data["channels_info"]= $authorizer_info['channels_info'] && !empty($authorizer_info['channels_info'])?json_encode($authorizer_info['channels_info'],JSON_UNESCAPED_UNICODE):'';
            $data["store_info"]= $authorizer_info['store_info'] && !empty($authorizer_info['store_info'])?json_encode($authorizer_info['store_info'],JSON_UNESCAPED_UNICODE):'';
            $data["talent_info"]= $authorizer_info['talent_info'] && !empty($authorizer_info['talent_info'])?json_encode($authorizer_info['talent_info'],JSON_UNESCAPED_UNICODE):'';
            $data["supplier_info"]= $authorizer_info['supplier_info'] && !empty($authorizer_info['supplier_info'])?json_encode($authorizer_info['supplier_info'],JSON_UNESCAPED_UNICODE):'';
            $data["func_info"]= $authorizer_info['func_info'] && !empty($authorizer_info['func_info'])?json_encode($authorizer_info['func_info'],JSON_UNESCAPED_UNICODE):'';
        }

        if($authorization_info && !empty($authorization_info)){
            //授权给第三方平台的权限集id列表
            $data["func_info"] = $authorization_info['func_info'] && !empty($authorization_info['func_info'])?json_encode($authorization_info['func_info'],JSON_UNESCAPED_UNICODE):'';
            //授权的公众号或者小程序 appid
            if($authorizer_appid){
                $data["authorizer_appid"]= $authorizer_appid;
            }else{
                $data["authorizer_appid"]= $authorization_info['authorizer_appid']??'';
            }
            //刷新令牌
            if($refresh_token){
                $data["refresh_token"]= $refresh_token;
            }else{
                $data["refresh_token"]= $authorization_info['authorizer_refresh_token']??'';
            }
        }

        if($auth_time){
            $data["auth_time"]= $auth_time;
        }

        //查询是否已存在
        $find = Db::name('wx_proxyverify_authorizer')->where('authorizer_appid',$authorizer_appid)->where('aid',1)->field('id,auth_time')->find();
        if($find){
            if($find['auth_time']) $data["auth_time"] = $find['auth_time'];
            $data['updatetime'] = time();
            if($type == 'all' || $type == 'updata') Db::name('wx_proxyverify_authorizer')->where('id',$find['id'])->update($data);
        }else{
            $data['aid'] = 1;
            $data['createtime'] = time();
            if($type == 'all' || $type == 'new') Db::name('wx_proxyverify_authorizer')->insertGetId($data);
        }
    }

    //获取授权账号详情 https://developers.weixin.qq.com/doc/oplatform/openApi/authorization-management/api_getauthorizerinfo.html
    private static function getAuthorizerInfo($component_appid='',$authorizer_appid=''){
        $data = [];
        $data['component_appid'] = $component_appid;
        $data['authorizer_appid']= $authorizer_appid;
        $access_token = \app\common\Wechat::component_access_token();
        if(!$access_token){
            return ['status'=>0,'msg'=>'access_token获取失败'];
        }
        $url = 'https://api.weixin.qq.com/cgi-bin/component/api_get_authorizer_info?access_token='.$access_token;
        $data = jsonEncode($data);
        $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
        $res  = json_decode($res,true);

        $authorizer_info = $authorization_info = [];
        if($res['errcode'] == 0){
            $authorizer_info = $res['authorizer_info'] && !empty($res['authorizer_info'])?$res['authorizer_info']:[];
            $authorization_info = $res['authorization_info'] && !empty($res['authorization_info'])?$res['authorization_info']:[];
        }
        return ['authorizer_info'=>$authorizer_info,'authorization_info'=>$authorization_info];
    }

    //定时查询微信代认证
    public static function wxProxyverify(){
        $set = Db::name('wx_proxyverify_set')->where('status',1)->where('aid',1)->find();
        if($set){
            //查询获取授权账号详情
            $componentinfo = getSysset('component');
            $admins = Db::name('admin')->where('status',1)->where('endtime','>=',time())->field('id')->select()->toArray();
            foreach($admins as $av){
                $aid = $av['id'];
                $proxyverifys = Db::name('wx_proxyverify')->where('apply_status','>=',0)->where('apply_status','<',3)->where('aid',$aid)->select()->toArray();
                if($proxyverifys){
                    foreach($proxyverifys as $proxyverify){
                        $res = self::queryTaskStatus($aid,$set,$proxyverify,$componentinfo);
                        if($res && $res['status'] != 1){
                            $msg = $res && $res['msg']?$res['msg']:'获取失败';
                            Log::write('定时查询微信代认证:'.$msg);
                        }
                    }
                }
            }
            unset($av);
        }
    }

    //查询认证
    public static function queryTaskStatus($aid,$set,$proxyverify,$componentinfo){
        $set = Db::name('wx_proxyverify_set')->where('aid',1)->find();
        if(!$set || $set['status'] == 0){
            return ['status'=>0,'msg'=>'系统设置不存在，或未开启'];
        }
        if(!$proxyverify) return ['status'=>0,'msg'=>'该认证记录不存在'];
        if(empty($proxyverify['taskid'])) return ['status'=>0,'msg'=>'该认证记录任务id不存在'];
        if($proxyverify['apply_status']<0 || $proxyverify['apply_status']>=4) return ['status'=>0,'msg'=>'该认证记录审核单状态不符'];


        $resToken = self::getToken($aid,$proxyverify['authorizer_appid']);
        if(!$resToken || $resToken['status'] == 0){
            $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
            return ['status'=>0,'msg'=>$msg];
        }
        $access_token = $resToken['access_token'];

        $url = 'https://api.weixin.qq.com/wxa/sec/queryauth?access_token='.$access_token;
        $data = jsonEncode(['taskid'=>$proxyverify['taskid']]);
        $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
        $rdata  = json_decode($res, true);
        $rdata2 = json_decode($res, false, 512, JSON_BIGINT_AS_STRING);
        //重新获取token
        if($rdata && $rdata['errcode'] == 42001){
            $resToken = self::getToken($aid,$proxyverify['authorizer_appid'],1);
            if(!$resToken || $resToken['status'] == 0){
                $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
                return ['status'=>0,'msg'=>$msg];
            }
            $access_token = $resToken['access_token'];
            $url = 'https://api.weixin.qq.com/wxa/sec/queryauth?access_token='.$access_token;
            $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
            $rdata  = json_decode($res, true);
            $rdata2 = json_decode($res, false, 512, JSON_BIGINT_AS_STRING);
        }
        if($rdata['errcode'] == 0){
            $updata = [];
            $updata['task_status'] = $rdata['task_status'];

            $auth_url = $rdata['auth_url']??'';
            if($auth_url) $updata['auth_url'] = $auth_url;

            $updata['apply_status'] = $rdata['apply_status'];

            $orderid = $rdata2->orderid??'';
            if($orderid) $updata['orderid'] = $orderid;

            $appid = $rdata['appid']??'';
            if($appid) $updata['appid'] = $appid;

            $refill_reason = $rdata['refill_reason']??'';
            if($refill_reason) $updata['refill_reason'] = $refill_reason;

            $fail_reason = $rdata['fail_reason']??'';
            if($fail_reason) $updata['fail_reason'] = $fail_reason;

            $up = Db::name('wx_proxyverify')->where('id',$proxyverify['id'])->update($updata);
            if(!$up) return ['status' =>0,'msg'=>'更新失败'];

            //apply_statu审核单状态，创建认证审核审核单成功后该值有效。0：审核单不存在；1：待支付；2：审核中；3：打回重填；4：认证通过；5：认证最终失败（不能再修改）
            if($updata['apply_status'] == 4){
                Db::name('wx_proxyverify_authorizer')->where('authorizer_appid',$proxyverify['authorizer_appid'])->where('verify_status',0)->update(['verify_status'=>2]);
                if($componentinfo && $componentinfo['appid']){
                    $res2 = self::getAuthorizerInfo($componentinfo['appid'],$proxyverify['authorizer_appid']);
                    $authorizer_info = $res2['authorizer_info']??[];
                    $authorization_info = $res2['authorization_info']??[];
                    //处理数据
                    self::dealAuthorizerData($authorizer_info,$authorization_info,$proxyverify['authorizer_appid']);
                }
            }

            return ['status' =>1,'msg'=>'','task_status' => $rdata['task_status']];
        } else{
            $errormsg = \app\common\Wechat::geterror($rdata['errcode']);
            $errormsg = $errormsg?$errormsg:'失败';
            return ['status' =>0,'msg'=>$errormsg];
        }
    }
}