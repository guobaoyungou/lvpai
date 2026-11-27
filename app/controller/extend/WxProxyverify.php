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
use app\controller\Common;
use think\facade\View;
use think\facade\Db;

//相关文档：https://developers.weixin.qq.com/doc/oplatform/Third-party_Platforms/2.0/product/weapp_wxverify.html
class WxProxyverify extends Common
{
    public $task_status_names = ['-1'=>'未提交','0'=>'初始状态','1'=>'任务超时，24小时内有效','2'=>'用户授权拒绝','3'=>'用户授权同意','4'=>'发起人脸流程','5'=>'人脸认证失败','6'=>'人脸认证ok','7'=>'人脸认证后，已经提交手机号码下发验证码','8'=>'手机验证失败','9'=>'手机验证成功','11'=>'创建认证审核单失败','12'=>'创建认证审核审核单成功','14'=>'验证失败','15'=>'等待支付'];
    public $apply_status_names = ['-1'=>'未提交','0'=>'审核单不存在','1'=>'待支付','2'=>'审核中','3'=>'打回重填','4'=>'认证通过','5'=>'认证最终失败'];

    public $customer_types = [
        ["type"=>"1","name"=>"企业"],["type"=>"12","name"=>"个体工商户"],["type"=>"15","name"=>"个人"],
        //["type"=>"2","name"=>"企业媒体"],["type"=>"3","name"=>"政府"],["type"=>"4","name"=>"非盈利组织"],["type"=>"5","name"=>"民营非企业"],["type"=>"6","name"=>"盈利组织"],["type"=>"8","name"=>"社会团体"],["type"=>"9","name"=>"事业媒体"],["type"=>"11","name"=>"事业单位"],["type"=>"14","name"=>"海外企业"]
    ];
    public function initialize(){
        parent::initialize();
        if(bid > 0) showmsg('无访问权限');
    }

    public function index(){
        if(aid > 1 || bid > 0) showmsg('无访问权限');
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = input('param.field').' '.input('param.order');
            }else{
                $order = 'createtime desc,id desc';
            }
            $where = [];
            $where[] = ['aid','=',aid];
            if(input('?param.authorizer_appid') && input('param.authorizer_appid')!==''){
                $where[] = ['authorizer_appid','=',input('param.authorizer_appid')];
            }
            if(input('?param.nick_name') && input('param.nick_name')!==''){
                $where[] = ['nick_name','=',input('param.nick_name')];
            }
            if(input('?param.principal_name') && input('param.principal_name')!==''){
                $where[] = ['principal_name','=',input('param.principal_name')];
            }
            if(input('?param.verify_status') && input('param.verify_status')!==''){
                $where[] = ['verify_status','=',input('param.verify_status')];
            }
            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['auth_time','>=',strtotime($ctime[0])];
                $where[] = ['auth_time','<',strtotime($ctime[1]) + 86400];
            }
            $count = 0 + Db::name('wx_proxyverify_authorizer')->where($where)->count();
            $data = Db::name('wx_proxyverify_authorizer')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            return ['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data];
        }
        View::assign('aid',aid);
        return View::fetch();
    }

    //拉取已授权的账号信息
    public function getAuthorizerList(){
        if(aid > 1 || bid > 0) showmsg('无访问权限');
        $offset= input('?param.offset')?input('param.offset/d'):0;
        $limit = input('?param.limit')?input('param.limit/d'):10;
        $type = input('?param.type')?input('param.type'):'all';
        $res = \app\custom\WxProxyverify::getAuthorizerList(aid,bid,$offset,$limit,$type);
        return json($res);
    }

    public function editRemark(){
        if(aid > 1 || bid > 0) showmsg('无访问权限');
        $id = input('?param.remark_id')?input('param.remark_id'):'';
        if(!$id) return json(['status'=>0,'msg'=>'请选择小程序']);
        $proxyverify = Db::name('wx_proxyverify_authorizer')->where('id',$id)->where('aid',aid)->find();
        if(!$proxyverify) return json(['status'=>0,'msg'=>'该小程序不存在']);

        $remark = input('?param.remark')?input('param.remark'):0;
        Db::name('wx_proxyverify_authorizer')->where('id',$id)->update(['remark'=>$remark]);
        \app\common\System::plog('修改微信代认证-小程序'.$id.'备注'.$remark);
        return json(['status'=>1,'msg'=>'操作成功']);
    }

    //删除
    public function del(){
        if(aid > 1 || bid > 0) showmsg('无访问权限');
        $ids = input('post.ids/a');
        $authorizers = Db::name('wx_proxyverify_authorizer')->where('aid',aid)->where('id','in',$ids)->select()->toArray();
        if(!$authorizers) json(['status'=>0,'msg'=>'无可删除的数据']);
        foreach($authorizers as $av){
            Db::name('wx_proxyverify_authorizer')->where('id',$av['id'])->where('aid',aid)->delete();
            Db::name('wx_proxyverify')->where('authorizer_appid',$av['authorizer_appid'])->where('aid',aid)->delete();
        }
        \app\common\System::plog('微信代认证-小程序删除'.implode(',',$ids));
        return json(['status'=>1,'msg'=>'删除成功']);
    }

    //授权绑定
    public function sqbangding(){
        if(aid > 1 || bid > 0) showmsg('无访问权限');
        $component_access_token = \app\common\Wechat::component_access_token();
        if(!$component_access_token){
            showmsg('获取component_access_token失败');
        }
        //获取预授权码
        $url = 'https://api.weixin.qq.com/cgi-bin/component/api_create_preauthcode?component_access_token='.$component_access_token;
        $data = array();
        $data['component_appid'] = \app\common\Wechat::component_appid();
        $rs = request_post($url,jsonEncode($data));
        $rs = json_decode($rs,true);
        if(isset($rs['errcode']) && $rs['errcode']!=0){
            showmsg(\app\common\Wechat::geterror($rs));
        }
        $pre_auth_code = $rs['pre_auth_code'];
        $type = input('param.type');
        if($type=='mp'){
            $auth_type = 1;
            showmsg('此处暂不支持公众号授权绑定');
        }else{
            $auth_type = 2;
        }
        $authurl = 'https://mp.weixin.qq.com/cgi-bin/componentloginpage?component_appid='.\app\common\Wechat::component_appid().'&pre_auth_code='.$pre_auth_code.'&auth_type='.$auth_type.'&redirect_uri='.urlencode(PRE_URL.'/?s=/WxProxyverify/callbackxcx');
        return redirect($authurl);
    }

    //授权回调
    public function callbackxcx(){
        if(aid != 1) showmsg('无权限');
        $authorization_code = input('param.auth_code');
        if($authorization_code){
            $rs = \app\common\Wechat::setauthinfo2(aid,$authorization_code,0);
            if($rs['status']==0) showmsg($rs['msg']);
            return redirect((string)url('index'));
        }
    }

    public function order(){
        if(aid>1){
            $appinfo = \app\common\System::appinfo(aid,wx);
            $authorizer_appid = $appinfo['appid'];
        }else{
            $authorizer_appid = input('?param.authorizer_appid')?input('param.authorizer_appid'):'';
        }
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = input('param.field').' '.input('param.order');
            }else{
                $order = 'id desc';
            }
            $where = [];
            $where[] = ['aid','=',aid];
            if(aid == 1 && $authorizer_appid && $authorizer_appid!==''){
                $where[] = ['authorizer_appid','=',$authorizer_appid];
            }
            if(input('?param.customer_type') && input('param.customer_type')!==''){
                $where[] = ['customer_type','=',input('param.customer_type')];
            }
            if(input('?param.contact_name') && input('param.contact_name')!==''){
                $where[] = ['contact_name','=',input('param.contact_name')];
            }
            if(input('?param.account_name') && input('param.account_name')!==''){
                $where[] = ['account_name','=',input('param.account_name')];
            }
            if(input('?param.pay_type') && input('param.pay_type')!==''){
                $where[] = ['pay_type','=',input('param.pay_type')];
            }
            if(input('?param.task_status') && input('param.task_status')!==''){
                $where[] = ['task_status','=',input('param.task_status')];
            }
            if(input('?param.apply_status') && input('param.apply_status')!==''){
                $where[] = ['apply_status','=',input('param.apply_status')];
            }
            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['createtime','>=',strtotime($ctime[0])];
                $where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
            }
            $count = 0 + Db::name('wx_proxyverify')->where($where)->count();
            $data = Db::name('wx_proxyverify')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            if($data){
                foreach($data as &$dv){
                    $dv['task_status_name']  = $this->task_status_names[$dv['task_status']]??'';
                    $dv['apply_status_name'] = $this->apply_status_names[$dv['apply_status']]??'';
                }
                unset($dv);
            }
            return ['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data];
        }
        View::assign('task_status_names',$this->task_status_names);
        View::assign('apply_status_names',$this->apply_status_names);
        View::assign('authorizer_appid',$authorizer_appid);
        View::assign('aid',aid);
        View::assign('customer_types',$this->customer_types);
        return View::fetch();
    }
    public function orderedit(){

        //是否开启微信认证功能  -1，关闭微信认证功能 0：跟随系统 1：服务商费付费+商家自付 2：服务商费 
        $wx_proxyverify = $this->admin['wx_proxyverify'];
        if($wx_proxyverify != -1){
            //跟随系统
            if($wx_proxyverify == 0){

                if(!$this->sysset_webinfo){
                    if(aid == 1){
                        showmsg('微信认证功能暂未开启，请在控制台-系统设置-微信认证设置');
                    }else{
                        showmsg('微信认证功能暂未开启，请联系客服开启');
                    }
                }else{
                    if(!$this->sysset_webinfo['wx_proxyverify'] || empty($this->sysset_webinfo['wx_proxyverify']) || $this->sysset_webinfo['wx_proxyverify'] == 0){
                        if(aid == 1){
                            showmsg('微信认证功能暂未开启，请在控制台-系统设置-微信认证设置');
                        }else{
                            showmsg('微信认证功能暂未开启，请联系客服开启');
                        }
                    }
                    $wx_proxyverify = $this->sysset_webinfo['wx_proxyverify'];
                }
            }
        }else{
            if(aid == 1){
                //showmsg('站点微信认证功能暂未开启，请在控制台-用户列表-操作-微信认证中设置');
            }else{
                showmsg('站点微信认证功能暂未开启，请联系客服开启');
            }
        }
        if(aid>1){
            $appinfo = \app\common\System::appinfo(aid,wx);
            $authorizer_appid = $appinfo['appid'];
        }else{
            $authorizer_appid = input('?param.authorizer_appid')?input('param.authorizer_appid'):'';
        }
        $id = input('param.id/d');
        if($id){
            $info = Db::name('wx_proxyverify')->where(['aid'=>aid,'id'=>$id])->find();
        }else{
            $info = ['authorizer_appid'=>$authorizer_appid];
        }
        $set = Db::name('wx_proxyverify_set')->where('aid',1)->find();
        if(request()->isPost()){
            $data = input('post.info/a');

            if(!$set || $set['status'] == 0){
                return json(['status'=>0,'msg'=>'系统设置不存在，或未开启']);
            }

            if(empty($set['service_appid'])){
                return json(['status'=>0,'msg'=>'系统未设置服务市场appid']);
            }
            $data['service_appid'] = $set['service_appid'];

            if(empty($set['third_party_phone'])){
                return json(['status'=>0,'msg'=>'系统未设置第三方联系电话']);
            }
            $data['third_party_phone'] = $set['third_party_phone'];
            
            if($data['customer_type'] != 1 && $data['customer_type'] != 12 && $data['customer_type'] != 15){
                return json(['status'=>0,'msg'=>'机构类型错误']);
            }

            if(!$data['contact_name']){
                return json(['status'=>0,'msg'=>'认证联系人姓名必须填写']);
            }
            if(!$data['contact_email']){
                return json(['status'=>0,'msg'=>'认证联系人邮箱必须填写']);
            }

            if($data['customer_type'] == 1 || $data['customer_type'] == 12){
                if(!$data['company_pic']) return json(['status'=>0,'msg'=>'请上传工商营业执照']);
            }

            if($data['invoice_type'] != 1 && $data['invoice_type'] != 2 && $data['invoice_type'] != 4){
                return json(['status'=>0,'msg'=>'发票类型错误']);
            }
            if($data['invoice_type'] == 2){
                if(!$data['electronic_id']) return json(['status'=>0,'msg'=>'请填写发票类型的纳税识别号']);
            }

            if($data['invoice_type'] == 4){
                if(!$data['vat_enterprise_phone']) return json(['status'=>0,'msg'=>'请填写发票类型的企业联系电话']);
                if(!$data['vat_enterprise_address']) return json(['status'=>0,'msg'=>'请填写发票类型的企业注册地址']);
                if(!$data['vat_id']) return json(['status'=>0,'msg'=>'请填写发票类型的纳税识别号']);
            }

            if(!$info['id'] || ($info['id'] && $info['apply_status']=='-1') ){
                if($data['pay_type'] != 1 && $data['pay_type'] != 2){
                    return json(['status'=>0,'msg'=>'支付类型错误']);
                }
            }

            if($info['id']){
                if($info['apply_status']!='-1') $data['pay_type'] = $info['pay_type'];
            }else{
                //微信认证功能-支付方式 0：未开启 1：服务商费付费+商家自付 2：服务商费 -1，关闭微信认证功能
                if($wx_proxyverify == 2){
                    $data['pay_type'] = 1;
                }
            }

            if($data['customer_type'] == 15 && $data['auth_identification'] && !empty($data['auth_identification']) ){
                if(!$data['auth_ident_material'] || empty($data['auth_ident_material'])){
                    return json(['status'=>0,'msg'=>'选择了个人认证类型必须上传身份证明材料']);
                }
            }
            if($info['id']){
                if($info['task_status'] != -1 &&$info['apply_status'] != 3) return json(['status'=>0,'msg'=>'该认证记录状态不符，不能再次提交']);
                Db::name('wx_proxyverify')->where(['id'=>$info['id']])->update($data);
                $id = $info['id'];
                \app\common\System::plog('编辑微信代认证-认证列表'.$id);
            }else{

                //使用服务商包需要检查额度次数是否足够
                if($data['pay_type'] == 1){
                    //企业
                    if($data['customer_type'] == 1){
                        if ( $set['num']<=0 || $set['all'] <=0){
                            return json(['status'=>0,'msg'=>'系统设置中的企业当前可用代缴次数不足，无法下单']);
                        }
                        if(aid>1){
                            if($this->admin['wx_proxyverify_wxnum']<=0){
                                return json(['status'=>0,'msg'=>'企业认证额度不足，请联系客服购买']);
                            }
                        }
                    }
                    //个体工商户
                    if($data['customer_type'] == 12){ 
                        if($set['num2']<=0 || $set['all2'] <=0){
                            return json(['status'=>0,'msg'=>'系统设置中的个体工商户当前可用代缴次数不足，无法下单']);
                        }
                        if(aid>1){
                            if($this->admin['wx_proxyverify_wxnum2']<=0){
                                return json(['status'=>0,'msg'=>'个体工商户额度不足，请联系客服购买']);
                            }
                        }
                    }
                    //个人
                    if($data['customer_type'] == 15){
                        if($set['num3']<=0 || $set['all3'] <=0){
                            return json(['status'=>0,'msg'=>'系统设置中的个人当前可用代缴次数不足，无法下单']);
                        }
                        if(aid>1){
                            if($this->admin['wx_proxyverify_wxnum3']<=0){
                                return json(['status'=>0,'msg'=>'个人认证额度不足，请联系客服购买']);
                            }
                        }
                    }
                }
                
                $data['aid'] = aid;
                $data['createtime'] = time();
            }
            //处理认证
            $res = $this->dealverify(aid,$id,$info,$data);
            return json($res);
        }else{
            if(!$set || $set['status'] == 0){
                if(aid == 1){
                    showmsg('系统设置不存在或未开启，请在扩展-微信代认证-系统设置中设置');
                }else{
                    showmsg('系统设置不存在或未开启');
                }
            }
        }
        View::assign('info',$info);
        View::assign('authorizer_appid',$authorizer_appid);

        View::assign('wx_proxyverify',$wx_proxyverify);
        View::assign('wx_proxyverify_wxnum',$this->admin['wx_proxyverify_wxnum']);
        View::assign('wx_proxyverify_wxnum2',$this->admin['wx_proxyverify_wxnum2']);
        View::assign('wx_proxyverify_wxnum3',$this->admin['wx_proxyverify_wxnum3']);
        View::assign('customer_types',$this->customer_types);
        return View::fetch();
    }

    //处理认证
    public function dealverify($aid,$id,$info,$data){
        $reqData = [];
        //机构类型
        $reqData['customer_type'] = $data['customer_type'];

        //重新审核
        if($info['apply_status'] == 3){
            $reqData['taskid'] = $info['taskid'];
        }

        //联系人信息
        $contact_info = [];
        $contact_info['name'] = $data['contact_name'];
        $contact_info['email'] = $data['contact_email'];
        //重新审核
        if($info['apply_status'] == 3){
            $contact_info['mobile'] = $data['contact_mobile'];
        }
        $reqData['contact_info'] = $contact_info;

        //发票信息
        $invoice_info = [];
        $invoice_info['invoice_type'] = $data['invoice_type'];
        if($data['invoice_type'] == 2){
            //电子发票
            $electronic = [];
            $electronic['id'] = $data['electronic_id'];
            $electronic['desc'] = $data['electronic_desc']??'';
            $invoice_info['electronic'] = $electronic;
        }else if($data['invoice_type'] == 4){
            //增值税专票（数电类型）
            $vat = [];
            $vat['enterprise_phone']  = $data['vat_enterprise_phone'];
            $vat['id'] = $data['vat_id'];
            $vat['enterprise_address']= $data['vat_enterprise_address'];
            $vat['bank_name']   = $data['vat_bank_name']??'';
            $vat['bank_account']= $data['vat_bank_account']??'';
            $vat['desc']= $data['vat_desc']??'';
            $invoice_info['vat'] = $vat;
        }
        $reqData['invoice_info'] = $invoice_info;

        //主体资质材料
        if($data['customer_type'] == 1 || $data['customer_type'] == 12){
            $reqData['qualification'] = '';
            $res = $this->uploadauthmaterial($aid,$data['company_pic'],$data['authorizer_appid']);
            if(!$res || $res['status'] == 0){
                $msg = $res && $res['msg']?'工商营业执照:'.$res['msg']:'工商营业执照提交失败';
                return ['status' =>0,'msg'=>$msg];
            }
            $reqData['qualification'] = $res['mediaid'];

            //主体资质其他证明材料
            $qualification_otherArr = !empty($data['qualification_other'])?explode(',',$data['qualification_other']):[];
            $qualification_other = [];
            if($qualification_otherArr){
                foreach ($qualification_otherArr as $supplemental) {
                    $res = $this->uploadauthmaterial($aid,$supplemental,$data['authorizer_appid']);
                    if(!$res || $res['status'] == 0){
                        $msg = $res && $res['msg']?'主体资质其他证明材料:'.$res['msg']:'主体资质其他证明材料提交失败';
                        return ['status' =>0,'msg'=>$msg];
                    }
                    $qualification_other[] = $res['mediaid'];
                }
            }
            $reqData['qualification_other'] = $qualification_other;
        }

        //小程序账号名称
        $reqData['account_name'] = $data['account_name'];
        //小程序账号名称命名类型
        $reqData['account_name_type'] = $data['account_name_type'];
        //名称命中关键词-补充材料
        $account_supplementalArr = !empty($data['account_supplemental'])?explode(',',$data['account_supplemental']):[];
        $account_supplemental = [];
        if($account_supplementalArr){
            foreach ($account_supplementalArr as $supplemental) {
                $res = $this->uploadauthmaterial($aid,$supplemental,$data['authorizer_appid']);
                if(!$res || $res['status'] == 0){
                    $msg = $res && $res['msg']?'小程序命名补充材料:'.$res['msg']:'小程序命名补充材料提交失败';
                    return ['status' =>0,'msg'=>$msg];
                }
                $account_supplemental[] = $res['mediaid'];
            }
        }
        $reqData['account_supplemental'] = $account_supplemental;

        //支付方式
        $reqData['pay_type'] = $data['pay_type'];

        //认证类型为个人类型时可以选择要认证的身份，从查询个人认证身份选项列表里获取，填叶节点的name
        if($data['customer_type'] == 15){
            $reqData['auth_identification'] = $data['auth_identification']??'';
            $auth_ident_materialArr = $data['auth_ident_material'] && !empty($data['auth_ident_material'])?explode(',',$data['auth_ident_material']):[];
            $auth_ident_material = [];
            if($auth_ident_materialArr){
                foreach ($auth_ident_materialArr as $supplemental) {
                    $res = $this->uploadauthmaterial($aid,$supplemental,$data['authorizer_appid']);
                    if(!$res || $res['status'] == 0){
                        $msg = $res && $res['msg']?'身份证明材料:'.$res['msg']:'身份证明材料提交失败';
                        return ['status' =>0,'msg'=>$msg];
                    }
                    $auth_ident_material[] = $res['mediaid'];
                }
            }
            $reqData['auth_ident_material'] = $qualification_other;
        }

        //第三方联系电话
        $reqData['third_party_phone'] = $data['third_party_phone'];
        //服务市场appid
        $reqData['service_appid'] = $data['service_appid'];

        $resToken = \app\custom\WxProxyverify::getToken($aid,$data['authorizer_appid']);
        if(!$resToken || $resToken['status'] == 0){
            $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
            return ['status'=>0,'msg'=>$msg];
        }
        $access_token = $resToken['access_token'];

        //重新审核
        if($info['apply_status'] == 3){
            $posturl = 'https://api.weixin.qq.com/wxa/sec/reauth?access_token=';
        }else{
            $posturl = 'https://api.weixin.qq.com/wxa/sec/wxaauth?access_token=';
        }

        $url = $posturl.$access_token;
        $resData2= jsonEncode(['auth_data'=>$reqData]);
        $res  = curl_post($url,$resData2,0,array('Content-Type: application/json'));
        $res  = json_decode($res,true);
        //重新获取token
        if($res && $res['errcode'] == 42001){
            $resToken = \app\custom\WxProxyverify::getToken($aid,$data['authorizer_appid'],1);
            if(!$resToken || $resToken['status'] == 0){
                $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
                return ['status'=>0,'msg'=>$msg];
            }
            $access_token = $resToken['access_token'];
            $url = $posturl.$access_token;
            $res  = curl_post($url,$resData2,0,array('Content-Type: application/json'));
            $res  = json_decode($res,true);
        }

        if($res['errcode'] == 0){
            if(!$info['id']){
                $id = Db::name('wx_proxyverify')->insertGetId($data);
                \app\common\System::plog('添加微信代认证-认证列表'.$id);
            }
            $auth_url_img = $res['auth_url'] && !empty($res['auth_url'])? createqrcode($res['auth_url']):'';
            Db::name('wx_proxyverify')->where('id',$id)->update(['task_status'=>0,'apply_status'=>0,'taskid'=>$res['taskid'],'auth_url'=>$res['auth_url'],'auth_url_img'=>$auth_url_img]);
            Db::name('wx_proxyverify_authorizer')->where('authorizer_appid',$data['authorizer_appid'])->where('verify_status',0)->update(['verify_status'=>1]);

            //减少站点的服务额度
            if($reqData['pay_type'] == 1 && $info['apply_status'] != 3){

                //减去扩展-系统设置中的额度
                if($reqData['customer_type'] == 1){
                    if($aid>1 ){
                        Db::name('admin')->where('id',$aid)->dec('wx_proxyverify_wxnum',1)->update();
                    }
                    Db::name('wx_proxyverify_set')->where('aid',1)->dec('num',1)->update();
                    Db::name('wx_proxyverify_set')->where('aid',1)->inc('used',1)->update();
                }else if($reqData['customer_type'] == 12){
                    if($aid>1 ){
                        Db::name('admin')->where('id',$aid)->dec('wx_proxyverify_wxnum2',1)->update();
                    }
                    Db::name('wx_proxyverify_set')->where('aid',1)->dec('num2',1)->update();
                    Db::name('wx_proxyverify_set')->where('aid',1)->inc('used2',1)->update();
                }else if($reqData['customer_type'] == 15){
                    if($aid>1 ){
                        Db::name('admin')->where('id',$aid)->dec('wx_proxyverify_wxnum3',1)->update();
                    }
                    Db::name('wx_proxyverify_set')->where('aid',1)->dec('num3',1)->update();
                    Db::name('wx_proxyverify_set')->where('aid',1)->inc('used3',1)->update();
                }
            }
            return ['status' =>1,'msg'=>'提交成功','taskid'=>$res['taskid'],'auth_url'=>$res['auth_url']];
        } else{
            //if(strpos(PRE_URL,'diandashop')!==false && $aid == 1){
                //Db::name('test')->insertGetId(['content'=>$data]);
            //}
            $errormsg = $res['errmsg']??\app\common\Wechat::geterror($res['errcode']);
            $errormsg = $errormsg?$errormsg:'提交失败';
            return ['status' =>0,'msg'=>$errormsg];
        }
    }

    //删除
    public function orderdel(){
        $ids = input('post.ids/a');
        Db::name('wx_proxyverify')->where('aid',aid)->where('id','in',$ids)->update(['delete'=>1]);
        \app\common\System::plog('微信代认证记录删除'.implode(',',$ids));
        return json(['status'=>1,'msg'=>'删除成功']);
    }

    //查询个人认证身份选项列表
    public function chooseidentity(){
        if(request()->isAjax()){
            if(aid>1){
                $appinfo = \app\common\System::appinfo(aid,wx);
                $authorizer_appid = $appinfo['appid'];
            }else{
                $authorizer_appid = input('?param.authorizer_appid')?input('param.authorizer_appid'):'';
            }
            $find = Db::name('wx_proxyverify_authorizer')->where('authorizer_appid',$authorizer_appid)->where('aid',aid)->field('id,refresh_token')->find();
            if(!$find) return json(['status'=>0,'msg'=>'未查询到该小程序授权信息']);

            $resToken = \app\custom\WxProxyverify::getToken(aid,$authorizer_appid);
            if(!$resToken || $resToken['status'] == 0){
                $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
                return ['status'=>0,'msg'=>$msg];
            }
            $access_token = $resToken['access_token'];

            $url = 'https://api.weixin.qq.com/wxa/sec/authidentitytree?access_token='.$access_token;
            $res  = curl_get($url);
            $res  = json_decode($res,true);
            //重新获取token
            if($res && $res['errcode'] == 42001){
                $resToken = \app\custom\WxProxyverify::getToken(aid,$authorizer_appid,1);
                if(!$resToken || $resToken['status'] == 0){
                    $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
                    return ['status'=>0,'msg'=>$msg];
                }
                $access_token = $resToken['access_token'];
                $url = 'https://api.weixin.qq.com/wxa/sec/authidentitytree?access_token='.$access_token;
                $res  = curl_get($url);
                $res  = json_decode($res,true);
            }

            $identity_tree_list = [];
            if($res['errcode'] == 0){
                $identity_tree_list = $res['identity_tree_list'];
                //return json(['status' =>1,'msg'=>$msg,'identity_tree_list'=>$res['identity_tree_list']]);
            } else{
                // $errormsg = \app\common\Wechat::geterror($res['errcode']);
                // $errormsg = $errormsg?$errormsg:'读取失败';
                // return json(['status' =>0,'msg'=>$errormsg]);
            }

            // $identity_tree_list = [
            //     [
            //         'name'=>'123',
            //         'node_id'=>1,
            //         'node_list'=>[
            //             [
            //                 'name'=>123,
            //                 'node_id'=>11,
            //                 'leaf_info'=>[
            //                     'requirement'=>456
            //                 ]
            //             ]
            //         ]
            //     ]
            // ];
            $data = [];
            foreach($identity_tree_list as $c0){
                $c0['id'] = $c0['node_id'];
                $c0['desc'] = '';
                if($c0['leaf_info'] && !empty($c0['leaf_info'])){
                    $c0['desc'] = $c0['leaf_info']['requirement']??'';
                }
                $c0['showname'] = $c0['name'];
                $c0['deep'] = 0;
                $data[] = $c0;
                $cate1  = $c0['node_list']??[];
                foreach($cate1 as $k1=>$c1){
                    $c1['id'] = $c1['node_id'];
                    $c1['desc'] = '';
                    if($c1['leaf_info'] && !empty($c1['leaf_info'])){
                        $c1['desc'] = $c1['leaf_info']['requirement']??'';
                    }

                    if($k1 < count($cate1)-1){
                        $c1['showname'] = '<span style="color:#aaa">&nbsp;&nbsp;&nbsp;&nbsp;├ </span>'.$c1['name'];
                    }else{
                        $c1['showname'] = '<span style="color:#aaa">&nbsp;&nbsp;&nbsp;&nbsp;└ </span>'.$c1['name'];
                    }
                    $c1['deep'] = 1;
                    $data[] = $c1;
                }
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>count($identity_tree_list),'data'=>$data]);
        }
        return View::fetch();
    }

    //检查小程序名称是否合规
    public function checkNickName(){
        if(request()->isPost()){
            if(aid>1){
                $appinfo = \app\common\System::appinfo(aid,wx);
                $authorizer_appid = $appinfo['appid'];
            }else{
                $authorizer_appid = input('?param.authorizer_appid')?input('param.authorizer_appid'):'';
            }
            $nick_name = input('?param.nick_name')?input('param.nick_name'):'';
            if(!$nick_name) return json(['status'=>0,'msg'=>'请填写小程序账号名称']);

            $find = Db::name('wx_proxyverify_authorizer')->where('authorizer_appid',$authorizer_appid)->where('aid',aid)->field('id,refresh_token')->find();
            if(!$find) return json(['status'=>0,'msg'=>'未查询到该小程序授权信息']);

            $resToken = \app\custom\WxProxyverify::getToken(aid,$authorizer_appid);
            if(!$resToken || $resToken['status'] == 0){
                $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
                return ['status'=>0,'msg'=>$msg];
            }
            $access_token = $resToken['access_token'];

            $url = 'https://api.weixin.qq.com/cgi-bin/wxverify/checkwxverifynickname?access_token='.$access_token;
            $data = jsonEncode(['nick_name'=>$nick_name]);
            $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
            $res  = json_decode($res,true);
            //重新获取token
            if($res && $res['errcode'] == 42001){
                $resToken = \app\custom\WxProxyverify::getToken(aid,$authorizer_appid,1);
                if(!$resToken || $resToken['status'] == 0){
                    $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
                    return ['status'=>0,'msg'=>$msg];
                }
                $access_token = $resToken['access_token'];
                $url = 'https://api.weixin.qq.com/cgi-bin/wxverify/checkwxverifynickname?access_token='.$access_token;
                $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
                $res  = json_decode($res,true);
            }

            if($res['errcode'] == 0){
                $msg = $res['wording'] && !empty($res['wording'])?'命中关键字策略，可能需要补充材料:'.$res['wording']:'验证通过';
                return json(['status' =>1,'msg'=>$msg]);
            } else{
                $errormsg = \app\common\Wechat::geterror($res['errcode']);
                $errormsg = $errormsg?$errormsg:'验证失败';
                return json(['status' =>0,'msg'=>$errormsg]);
            }
        }
    }

    // 图片转为二进制
    private function binaryEncodeImage($img_file){
        header("Content-type:text/html;charset=utf-8");
        $p_size = filesize($img_file);
        return fread(fopen($img_file, "rb"), $p_size);
    }

    //小程序认证上传补充材料
    public function uploadauthmaterial($aid,$media = '',$authorizer_appid=''){
        if(!$media){
            $media = input('?param.media')?input('param.media'):'';
        }
        if(!$media) return json(['status'=>0,'msg'=>'不能为空']);

        $resToken = \app\custom\WxProxyverify::getToken($aid,$authorizer_appid);
        if(!$resToken || $resToken['status'] == 0){
            $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
            return ['status'=>0,'msg'=>$msg];
        }
        $access_token = $resToken['access_token'];

        $picurl = \app\common\Pic::tolocal($media,$aid);
        $picpath = ROOT_PATH.str_replace(PRE_URL.'/','',$picurl);
        $media = new \CurlFile($picpath);
        $url = 'https://api.weixin.qq.com/wxa/sec/uploadauthmaterial?access_token='.$access_token;
        $data = ['media'=>$media];
        $res  = curl_post($url,$data);
        if(!$res || empty($res)) return ['status' =>0,'msg'=>'小程序认证上传补充材料接口请求失败'];
        $res  = json_decode($res,true);
        //重新获取token
        if($res && $res['errcode'] == 42001){
            $resToken = \app\custom\WxProxyverify::getToken($aid,$authorizer_appid,1);
            if(!$resToken || $resToken['status'] == 0){
                $msg = $resToken && $resToken['msg']?$resToken['msg']:'获取token失败';
                return ['status'=>0,'msg'=>$msg];
            }
            $access_token = $resToken['access_token'];
            $url = 'https://api.weixin.qq.com/wxa/sec/uploadauthmaterial?access_token='.$access_token;
            $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
            if(!$res || empty($res)) return ['status' =>0,'msg'=>'小程序认证上传补充材料接口请求失败'];
            $res  = json_decode($res,true);
        }
        if($res['errcode'] == 0){
            $msg = '通过';
            return ['status' =>1,'msg'=>$msg,'mediaid' => $res['mediaid']];
        } else{
            $errormsg = \app\common\Wechat::geterror($res['errcode']);
            $errormsg = $errormsg?$errormsg:'失败';
            return ['status' =>0,'msg'=>$errormsg];
        }
    }

    //查询认证
    public function queryTaskStatus(){
        $set = Db::name('wx_proxyverify_set')->where('aid',1)->find();
        if(!$set || $set['status'] == 0){
            return json(['status'=>0,'msg'=>'系统设置不存在，或未开启']);
        }
        $id = input('?param.id')?input('param.id'):'';
        if(!$id) return json(['status'=>0,'msg'=>'请选择认证记录']);
        $proxyverify = Db::name('wx_proxyverify')->where('id',$id)->where('aid',aid)->find();
        if(!$proxyverify) return json(['status'=>0,'msg'=>'该认证记录不存在']);
        $res = \app\custom\WxProxyverify::queryTaskStatus(aid,$set,$proxyverify);
        return json($res);
    }

    public function editOrderRemark(){
        $id = input('?param.remark_id')?input('param.remark_id'):'';
        if(!$id) return json(['status'=>0,'msg'=>'请选择认证记录']);
        $proxyverify = Db::name('wx_proxyverify')->where('id',$id)->where('aid',aid)->find();
        if(!$proxyverify) return json(['status'=>0,'msg'=>'该认证记录不存在']);

        $remark = input('?param.remark')?input('param.remark'):0;
        Db::name('wx_proxyverify')->where('id',$id)->update(['remark'=>$remark]);
        \app\common\System::plog('修改微信代认证-认证列表'.$id.'备注'.$remark);
        return json(['status'=>1,'msg'=>'操作成功']);
    }

    public function set(){
        if(aid > 1 || bid > 0) showmsg('无访问权限');
        $set = Db::name('wx_proxyverify_set')->where('aid',1)->find();
        if(!$set){
            $inserid = Db::name('wx_proxyverify_set')->insertGetId(['aid'=>1,'createtime'=>time()]);
            if(!$inserid) showmsg('数据添加出错');
            $set = ['id'=>$inserid,'aid'=>1];
        }
        if(request()->isPost()){
            $info = input('post.info/a');
            $info['updatetime'] = time();
            $up = Db::name('wx_proxyverify_set')->where('id',$info['id'])->update($info);
            if(!$up){
                return json(['status'=>0,'msg'=>'保存失败']);
            }
            \app\common\System::plog('编辑微信代认证设置');
            return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('set')]);
        }else{
            //查询资源包数据量
            View::assign('aid',aid);
            View::assign('info',$set);
            return View::fetch();
        }
    }

    //查询可分配的sku列表
    public function getConvertibleSkus(){
        if(request()->isPost()){
            if(aid > 1 || bid > 0) showmsg('无访问权限');
            $orderId = input('?param.orderId')?input('param.orderId'):'';
            $spSpuId = input('?param.spSpuId')?input('param.spSpuId'):'';
            $spSkuId = input('?param.spSkuId')?input('param.spSkuId'):'';

            $data = [];
            if($orderId){
                $data['orderId'] = $orderId;
            }
            if($spSpuId){
                $data['spSpuId'] = $spSpuId;
            }
            if($spSkuId){
                $data['spSkuId'] = $spSkuId;
            }
            $access_token = \app\common\Wechat::component_access_token();
            if(!$access_token){
                return ['status'=>0,'msg'=>'access_token获取失败'];
            }
            $url = 'https://api.weixin.qq.com/wxa/charge/service-provider/package/get_convertible_skus?access_token='.$access_token;
            $data = jsonEncode($data);
            $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
            $res  = json_decode($res,true);
            //已使用、总量
            if($res['errcode'] == 0){
                $skuList = $res['skuList'] && !empty($res['skuList'])?$res['skuList']:[];
                if($skuList){
                    $count= count($skuList);
                    $used = $used2 = $used3 = 0;
                    $all = $all2 = $all3 = 0;
                    $num = $num2 = $num3 = 0;
                    foreach($skuList as $sku){
                        $spuId = $sku['spuId']??'';
                        $skuName = $sku['skuName']??'';
                        if($spuId && $skuName){
                            $res = $this->getusage($spuId);
                            if($skuName == '集采-小程序认证费-企业主体'){
                                $used += $res['used'];
                                $all += $res['all'];
                                $num += $res['num'];
                            }else if($skuName == '集采-小程序认证费-个体工商户主体'){
                                $used2 += $res['used'];
                                $all2 += $res['all'];
                                $num2 += $res['num'];
                            }else if($skuName == '集采-小程序认证费-个人主体'){
                                $used3 += $res['used'];
                                $all3 += $res['all'];
                                $num3 += $res['num'];
                            }
                        }
                    }
                    Db::name('wx_proxyverify_set')->where('aid',1)->insertGetId([
                        'used'=>$used,'all'=>$all,'num'=>$num,
                        'used2'=>$used2,'all2'=>$all2,'num2'=>$num2,
                        'used3'=>$used3,'all3'=>$all3,'num3'=>$num3
                    ]);
                }
                return json(['status'=>1,'msg'=>'刷新成功','url'=>(string)url('set')]);
            } else{
                $errormsg = \app\common\Wechat::geterror($res['errcode']);
                $errormsg = $errormsg?$errormsg:'提交失败';
                return json(['status' =>0,'msg'=>$errormsg]);
            }
        }
    }

    //查询已购资源包的用量情况
    private  function getusage($spuId,$offset=0,$limit=20,$status='all',$used=0,$all=0){
        if(request()->isPost()){
            if(!$spuId) return json(['status'=>0,'msg'=>'请填写商品SPUID']);

            $data = [];
            $data['spuId'] = $spuId;
            $data['offset'] = $offset;
            $data['limit'] = $limit;
            if($status !='all'){
                $data['status'] = $status;
            }

            $access_token = \app\common\Wechat::component_access_token();
            if(!$access_token){
                return ['status'=>0,'msg'=>'access_token获取失败'];
            }
            $url = 'https://api.weixin.qq.com/wxa/charge/service-provider/usage/get?access_token='.$access_token;
            $data = jsonEncode($data);
            $res  = curl_post($url,$data,0,array('Content-Type: application/json'));
            $res  = json_decode($res,true);

            //已使用、总量
            if($res['errcode'] == 0){
                $detailList = $res['detailList'] && !empty($res['detailList'])?$res['detailList']:[];
                if($detailList){
                    $count= count($detailList);
                    foreach($detailList as $sku){
                        $used += $sku['used'];
                        $all += $sku['all'];
                    }
                    if($count>= $limit){
                        $offset++;
                        $res = $this->getusage($spuId,$offset,$limit,$status,$used,$all);
                        return $res;
                    }
                }
            }
            //返回已使用、总量、剩余
            return ['used'=>$used,'all'=>$all,'num'=>($all-$used)];
        }
    }
}