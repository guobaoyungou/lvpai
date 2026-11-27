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
// | 控制台 系统
// +----------------------------------------------------------------------
namespace app\controller;
use app\common\File;
use think\facade\View;
use think\facade\Db;

class WebSystem extends WebCommon
{
    public function initialize(){
		parent::initialize();
	}
	//首页框架
    public function index(){
		$menudata = [];

        $menudata['user'] = array(
            'name'=>'用户列表',
            'path'=>'WebUser/index'
        );

		$menudata['wxpayset'] = array(
			'name'=>'服务商配置',
			'path'=>'WebSystem/wxpayset'
		);
		$menudata['wxpaylog'] = array(
			'name'=>'微信支付记录',
			'path'=>'WebSystem/wxpaylog'
		);
        $menudata['component'] = array(
			'name'=>'开放平台设置',
			'path'=>'WebSystem/component'
		);
//控制台配置的功能不通，暂时隐藏		
        $menudata['sysset'] = array(
			'name'=>'系统设置',
			'path'=>'WebSystem/set'
		);
        $menudata['ratelimit'] = array(
            'name'=>'安全限流',
            'path'=>'WebSystem/ratelimit'
        );
		$menudata['remote'] = array(
			'name'=>'附件设置',
			'path'=>'WebSystem/remote'
		);
		$menudata['help'] = array(
			'name'=>'帮助中心',
			'path'=>'WebHelp/index'
		);
		$menudata['webmessage'] = array(
			'name'=>'网站留言',
			'path'=>'WebMessage/index'
		);
		$menudata['webnotice'] = array(
			'name'=>'通知公告',
			'path'=>'WebNotice/index'
		);
        $menudata['clearcache'] = array(
            'name'=>'清理缓存',
            'path'=>'WebSystem/clearcache'
        );

		$webinfo = getSysset('webinfo');
        if(getcustom('product_supply_chain') || getcustom('extend_supply_center') || getcustom('supply_qidingdong')){
        	$menudata['supply'] = ['name'=>'供应链','fullname'=>'供应链','child'=>$supply_child];
        }
		$menudata['upgrade'] = array(
			'name'=>'系统升级',
			'path'=>'WebUpgrade/index'
		);
        
		$myversion = file_get_contents('version.php');
		View::assign('webinfo',$webinfo);
		View::assign('menudata',$menudata);
		View::assign('myversion',$myversion);
		return View::fetch();
    }
	//服务商配置
	public function wxpayset(){
        $wxpayset = getSysset('wxpayset');
		if(request()->isPost()){
			$postinfo = input('post.info/a');
			$postinfo['apiclient_cert'] = str_replace(PRE_URL.'/','',$postinfo['apiclient_cert']);
			$postinfo['apiclient_key'] = str_replace(PRE_URL.'/','',$postinfo['apiclient_key']);
			
			if(!empty($postinfo['apiclient_cert']) && substr($postinfo['apiclient_cert'], -4) != '.pem'){
				return json(['status'=>0,'msg'=>'PEM证书格式错误']);
			}
			if(!empty($postinfo['apiclient_key']) && substr($postinfo['apiclient_key'], -4) != '.pem'){
				return json(['status'=>0,'msg'=>'证书密钥格式错误']);
			}

			if(!$wxpayset){
				$info = [];
				$info['name'] = 'wxpayset';
				$info['value'] = json_encode($postinfo);
                setSysCache('wxpayset','sysset',$info);
			}else{
                setSysCache('wxpayset','sysset',['value'=>json_encode($postinfo)]);
			}

			\app\common\System::plog('微信支付服务商配置',1);
			return json(['status'=>1,'msg'=>'设置成功','url'=>true]);
		}
		View::assign('info',$wxpayset);
		return View::fetch();
	}
	//随行付服务商
	public function sxpayset(){
        $wxpayset = getSysset('sxpayset');
		if(request()->isPost()){
			$postinfo = input('post.info/a');
			$postinfo['publicKey'] = preg_replace('/\s*/','',$postinfo['publicKey']);
			$postinfo['privateKey'] = preg_replace('/\s*/','',$postinfo['privateKey']);
			if(!$wxpayset){
				$info = [];
				$info['name'] = 'sxpayset';
				$info['value'] = json_encode($postinfo);
                setSysCache('sxpayset','sysset',$info);
			}else{
                setSysCache('sxpayset','sysset',['value'=>json_encode($postinfo)]);
			}

			\app\common\System::plog('随行付服务商配置',1);
			return json(['status'=>1,'msg'=>'设置成功','url'=>true]);
		}
		View::assign('info',$wxpayset);
		return View::fetch();
	}
    //
    public function huifuset(){
        }
	//系统设置
	public function set(){
		if(request()->isPost()){
			if($_SERVER['HTTP_HOST'] == 'v2.diandashop.com'){
				return json(['status'=>0,'msg'=>'演示站无操作权限']);
			}
            $rs = getSysset('webinfo');
            $postinfo = input('post.info/a');

            $info = jsonEncode($postinfo);
			if($rs){
                setSysCache('webinfo','sysset',['value'=>$info]);
			}else{
                setSysCache('webinfo','sysset',['name'=>'webinfo','value'=>$info]);
			}

			\app\common\System::plog('控制台系统设置',1);
            if($postinfo['map_key_qq']){
                $rsh5 = $this->updateH5QQMapKey($postinfo['map_key_qq']);
                if($rsh5){
                    if($rsh5['status'] != 1){
                        return json($rsh5);
                    }
                }
            }

            return json(['status'=>1,'msg'=>'设置成功','url'=>true]);
		}
        $info = getSysset('webinfo');
		if(!$info){
            setSysCache('webinfo','sysset',['name'=>'webinfo','value'=>'[]']);
            $info = getSysset('webinfo');
		}
        if(strpos(PHP_SAPI,'apache') === 0 || $_SERVER['SERVER_SOFTWARE'] == 'Apache' || strpos($_SERVER['SERVER_SOFTWARE'],'Apache') !== false){
			$servertype = 'apache';
		}else{
			$servertype = 'nginx';
		}
		$config = include(ROOT_PATH.'config.php');
		$autourl = request()->domain().'/index.php/ApiAuto/index/key/'.$config['authtoken'];

		$component = getSysset('component');
		if(!$component) $component = [];

		View::assign('autourl',$autourl);
		View::assign('kfport',$config['kfport']);
		View::assign('info',$info);
		View::assign('servertype',$servertype);
		View::assign('component',$component);
        View::assign('phpversion',phpversion());
        //cli模式计划任务
        $root_path = rtrim(ROOT_PATH,'/');
        $crons = 'cd '.$root_path.';sudo -u www;php think plantask jiesuanall';
        View::assign('crons',$crons);
        return View::fetch();
	}
	//修改密码
	public function setpwd(){
		if(request()->isPost()){
			$rs = Db::name('admin_user')->where('id',$this->uid)->find();
			if($rs['pwd'] != md5(input('post.oldPassword'))){
				return json(['status'=>0,'msg'=>'当前密码输入错误']);
			}
			Db::name('admin_user')->where('id',$this->uid)->update(['pwd'=>md5(input('post.password'))]);
			\app\common\System::plog('修改密码',1);
			return json(['status'=>1,'msg'=>'修改成功']);
		}
		return View::fetch();
	}
	//附件设置
	public function remote(){
		if(request()->isPost()){
            $rs = getSysset('remote');
			$info = jsonEncode(input('post.info/a'));
			if($rs){
                setSysCache('remote','sysset',['value'=>$info]);
			}else{
                setSysCache('remote','sysset',['name'=>'remote','value'=>$info]);
			}

			\app\common\System::plog('控制台附件设置',1);
			return json(['status'=>1,'msg'=>'设置成功','url'=>true]);
		}

        $config['upload_max_filesize']=ini_get('upload_max_filesize');//允许上传最大文件大小
        $config['post_max_size']=ini_get('post_max_size');//表单允许上传的最大文件大小,不能小于upload_max_filesize
        $config['max_file_uploads']=ini_get('max_file_uploads');//单个请求时，允许上传的最大文件数 ;
        $info = getSysset('remote');
		if(!$info){
			setSysCache('remote','sysset',['name'=>'remote','value'=>'[]']);
            $info = getSysset('remote');
		}
		View::assign('info',$info);
        View::assign('config',$config);
        View::assign('phpversion',phpversion());
		return View::fetch();
	}
	
	//微信开放平台设置
	public function component(){
		if(request()->isPost()){
			$postinfo = input('post.info/a');
			$info = jsonEncode($postinfo);

			$appid = $postinfo['kfappid'];
			$config = include(ROOT_PATH.'config.php');
			$authkey = $config['authkey'];
			if(input('post.op') == 'getloginqr'){
				if(!$appid) return json(['status'=>0,'msg'=>'请填写开发小程序appid']);
				$time = time();
				$token = md5('zxc156wegd5gsd1!!--xx' . $time);
				
				$window = array(
					"navigationBarBackgroundColor"=>'#333333',
					"navigationBarTextStyle"=>'white',
					"navigationBarTitleText"=>'',
					"backgroundColor"=>"#f8f8f8",
					"backgroundTextStyle"=>"dark",
					"enablePullDownRefresh"=>true
				);

				$moduleversion = file_get_contents('version.php');
				$postdata = [];
				$postdata['appid'] = $appid;
				$postdata['verson'] = $moduleversion;
				$postdata['desc'] = '于'.date('Y年m月d日 H:i:s').'上传';
				$postdata['uniacid'] = '0';
				$postdata['domain'] = request()->domain();
				$postdata['window'] = jsonEncode($window);
				$postdata['indexurl'] = 'pages/index/index';
				$postdata['custom'] = jsonEncode(getcustom());

				$url = 'http://xc2.wxx1.cn/index/index/shop?op=login&aid=0&time='.$time.'&token='.$token.'&authkey='.$authkey.'&appid='.$appid.'&moduleversion='.$moduleversion;
				$rs = curl_post($url,$postdata,0,[],120);
				//dump($rs);
				$rs = json_decode($rs,true);
				return json($rs);
			}
			elseif(input('post.op') == 'upload'){
				$time = time();
				$token = md5('zxc156wegd5gsd1!!--xx' . $time);
				$moduleversion = file_get_contents(ROOT_PATH.'version.php');
				
				$url = 'http://xc2.wxx1.cn/index/index/shop?op=upload&aid=0&time='.$time.'&token='.$token.'&authkey='.$authkey.'&appid='.$appid;
				$postdata = []; 
				$postdata['version'] = $moduleversion;
				$postdata['desc'] = '于'.date('Y年m月d日 H:i:s').'上传';
				$rs = curl_post($url,$postdata,0,[],120);
				$rs = json_decode($rs,true);
				if($rs['info']){
					$component_access_token = \app\common\Wechat::component_access_token();
					$url = 'https://api.weixin.qq.com/wxa/gettemplatedraftlist?access_token='.$component_access_token;
					$rs = request_get($url,[],120);
					$rs = json_decode($rs,true);
					if($rs['errcode']!=0){
						return json(['status'=>1,'msg'=>\app\common\Wechat::geterror($rs)]);
					}

					$draft_list = $rs['draft_list'];
					$createtimes = array_column($draft_list,'create_time');
					array_multisort($createtimes,SORT_DESC,$draft_list);
					$draft_id = $draft_list[0]['draft_id'];
					
					//$draft_data = end($rs['draft_list']);
					//$draft_id = $draft_data['draft_id'];
					
					$url = 'https://api.weixin.qq.com/wxa/addtotemplate?access_token='.$component_access_token;
					$data = array('draft_id'=>$draft_id);
					$rs = request_post($url,jsonEncode($data),120);
					$rs = json_decode($rs,true);
					if($rs['errcode']!=0){
						return json(['status'=>1,'msg'=>\app\common\Wechat::geterror($rs)]);
					}
					\app\common\System::plog('微信开放平台上传代码',1);
					return json(['status'=>1,'msg'=>'上传成功','url'=>true]);
				}else{
					if(strpos($rs['message'],'需要重新登录')){
						return json(['status'=>2,'msg'=>$rs]);
					}
					return json(['status'=>0,'msg'=>$rs['message'],'rs'=>$rs]);
				}
				return json($rs);
			}
            else{
                $rs = getSysset('component');
                if($rs){
                    setSysCache('component','sysset',['value'=>$info]);
                }else{
                    setSysCache('component','sysset',['name'=>'component','value'=>$info]);
                }
                \app\common\System::plog('微信开放平台设置',1);
                return json(['status'=>1,'msg'=>'设置成功','url'=>true]);
            }
		}

        $info = getSysset('component');
		if(!$info){
			setSysCache('component','sysset',['name'=>'component','value'=>'[]']);
            $info = getSysset('component');
		}
		if(!$info['token']) $info['token'] = random(32);
		if(!$info['key']) $info['key'] = random(43);
		View::assign('info',$info);
		View::assign('domain',str_replace(['http://','https://'],'',request()->domain()));
		return View::fetch();
	}
	//支付宝第三方应用  暂时不使用该功能配置
	public function alipayisv(){
        }
    //物联网客户端
    public function mqtt(){
        }
    //上传公众号小程序域名校验文件
    public function uploadjstxt(){
        $result = \app\common\File::uploadVerifyFile(ROOT_PATH . '/');
        if ($result !== true) {
            showmsg($result);
        }
        \app\common\System::plog('上传开放平台域名校验文件');
        showmsg('上传成功',1);
    }

    public function updateH5QQMapKey($qqmapkey='')
    {
        $from = input('param.from');
        if(empty($qqmapkey)) {
            $webinfo = getSysset('webinfo');
            $qqmapkey = $webinfo['map_key_qq'];
        }
        if(empty($qqmapkey)) {
            $return = ['status' => 0, 'msg' => 'H5地图key更新失败，请在[系统设置]配置地图key'];
            if($from == 'update'){
                $return = json($return);
            }
            return $return;
        }

        $directory = "h5/static/js";

        // 获取文件夹内的文件列表
//        $files = scandir($directory);

        $indexFils = [];
        // 遍历文件列表并输出文件名
//        foreach($files as $file) {
//            if(preg_match('/^index\.([^\.]+)\.js$/', $file)){
//                $indexFils[] = $file;
//            }
//        }

        $h5Index = 'h5/index.html';
        $filecontent = File::get($h5Index);
        preg_match('/index\.([^\.]+)\.js/', $filecontent,$matches);
        $indexFils[] = $matches[0];

        if($indexFils){
            foreach($indexFils as $file) {
                $filepath = $directory.'/'.$file;
                if (!is_writable($filepath)) {
                    $return = ['status' => 0, 'msg' => $filepath.'没有写权限，H5地图key更新失败'];
                    if($from == 'update'){
                        $return = json($return);
                    }
                    return $return;
                }
                $filecontent = File::get($filepath);
                $newfilecontent = preg_replace('/qqMapKey="[^"]*"/','qqMapKey="'.$qqmapkey.'"',$filecontent);
                $newfilecontent = preg_replace('/qqmap:\{key:"([^"]+)"/','qqmap:{key:"'.$qqmapkey.'"',$newfilecontent);
                $rs = File::put($filepath,$newfilecontent);
                if(!$rs){
                    $rs = File::put($filepath,$newfilecontent);
                    if(!$rs){
                        $return = ['status' => 0, 'msg' => 'H5地图key更新失败，请再次升级或检查更新'];
                        if($from == 'update'){
                            $return = json($return);
                        }
                        return $return;
                    }
                }
            }
        }

        $return = ['status' => 1, 'msg' => '成功更新'];
        if($from == 'update'){
            $return = json($return);
        }
        return $return;
    }

	//微支付日志
    public function wxpaylog(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = 'wl.'.input('param.field').' '.input('param.order');
			}else{
				$order = 'wl.id desc';
			}
			$where = [];
			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['wl.createtime','>=',strtotime($ctime[0])];
				$where[] = ['wl.createtime','<',strtotime($ctime[1]) + 86400];
			}
            if(input('param.ordernum')) $where[] = ['wl.ordernum','=',input('ordernum')];
            if(input('param.transaction_id')) $where[] = ['wl.transaction_id','=',input('transaction_id')];
            if(input('param.un')) $where[] = ['admin_user.un|admin_user.aid','=',input('un')];
            $business = input('param.business');
            if($business) $where[] = ['business.name|business.id','like','%'.mb_substr($business,0,30).'%'];
			if(input('isfenzhang') !== '' && input('isfenzhang') !== null){
				$fz = input('isfenzhang/d');
				if($fz == -1){
					$where[] = ['wl.fenzhangmoney','<=',0];
				}else{
					$where[] = ['wl.isfenzhang','=',$fz];
					$where[] = ['wl.fenzhangmoney','>',0];
				}
			}
		$count = 0 + Db::name('wxpay_log')->alias('wl')->field('wl.*,admin_user.un,business.name as business_name')->join('admin_user admin_user','wl.aid=admin_user.aid and admin_user.bid=0 and admin_user.isadmin in (1,2) and admin_user.bid=0')->join('business','wl.bid = business.id','left')->where($where)->count();
			$data = Db::name('wxpay_log')->alias('wl')->field('wl.*,admin_user.un,business.name as business_name')->join('admin_user admin_user','wl.aid=admin_user.aid and admin_user.bid=0 and admin_user.isadmin in (1,2) and admin_user.bid=0')->join('business','wl.bid = business.id','left')
                ->where($where)->page($page,$limit)->order($order)->select()->toArray();
			foreach($data as $k=>$v){
				$member = Db::name('member')->where('id',$v['mid'])->find();
				$data[$k]['nickname'] = $member['nickname'];
				$data[$k]['headimg'] = $member['headimg'];
                $typename= \app\common\Order::getOrderTypeName($v['tablename'],1);
                $data[$k]['typename'] = $typename?:'';
            }
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		return View::fetch();
    }
	//删除
	public function wxpaylogdel(){
		$ids = input('post.ids/a');
		if(!$ids) $ids = array(input('post.id/d'));
		Db::name('wxpay_log')->where('id','in',$ids)->delete();
		\app\common\System::plog('微信支付日志删除'.implode(',',$ids),1);
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//改为未分账 .//完结分账 https://pay.weixin.qq.com/doc/v2/merchant/4011984076
	public function wxpaylogsetst(){
		$ids = input('param.ids/a');
		$st = input('param.st/d');
		if(!$ids) $ids = array(input('param.id/d'));
		Db::name('wxpay_log')->where('id','in',$ids)->update(['isfenzhang'=>$st,'fz_errmsg'=>'']);
		if($st == 4){//取消分账
			$loglist = Db::name('wxpay_log')->where('id','in',$ids)->select();
			$sys_dbwxpayset = getSysset('wxpayset');

			foreach($loglist as $log){
                $appinfo = \app\common\System::appinfo($log['aid'],$log['platform']);
                if($log['paysetjson']){
                    $dbwxpayset = json_decode($log['paysetjson'],true);
                }else{
                    if($appinfo['wxpay_type']==1){//服务商模式
                        $dbwxpayset =$sys_dbwxpayset;
                    }else{
                        $dbwxpayset = [
                            'appid'          => $appinfo['appid'],
                            'mchid'          => $appinfo['wxpay_mchid'],
                            'mchkey'         => $appinfo['wxpay_mchkey'],
                            'apiclient_cert' => $appinfo['wxpay_apiclient_cert'],
                            'apiclient_key'  => $appinfo['wxpay_apiclient_key'],
                        ];
                    }
                }
				$sub_mchid = $log['sub_mchid'];
				if($log['bid'] > 0){
                    //多商户独立配置服务商
					$bset = getBusinessSysset($log['aid']);
					$wxpaybset = [
						'mchname'=>$bset['wxfw_mchname'],
						'appid'=>$bset['wxfw_appid'],
						'mchid'=>$bset['wxfw_mchid'],
						'mchkey'=>$bset['wxfw_mchkey'],
						'apiclient_cert'=>$bset['wxfw_apiclient_cert'],
						'apiclient_key'=>$bset['wxfw_apiclient_key'],
					];
                    $sslcert = ROOT_PATH.$wxpaybset['apiclient_cert'];
                    $sslkey = ROOT_PATH.$wxpaybset['apiclient_key'];
                    $mchkey = $wxpaybset['mchkey'];
				}else{
                    $wxpaybset = [];
                    $sslcert = ROOT_PATH.$dbwxpayset['apiclient_cert'];
                    $sslkey = ROOT_PATH.$dbwxpayset['apiclient_key'];
                    $mchkey = $dbwxpayset['mchkey'];
                }

				$pars = [];
				$pars['mch_id'] = $log['mch_id'];
                if($sub_mchid){
                    $pars['sub_mch_id'] = $sub_mchid;
                }
				$pars['appid'] = $wxpaybset['appid'] ? $wxpaybset['appid'] : $dbwxpayset['appid'];
				$pars['nonce_str'] = random(32);
				$pars['transaction_id'] = $log['transaction_id'];
				$pars['out_order_no'] = 'P'.date('YmdHis').rand(1000,9999);
				$pars['description'] = '分账已完成';
				//$pars['sign_type'] = 'MD5';
				ksort($pars, SORT_STRING);
				$string1 = '';
				foreach ($pars as $k => $v) {
					$string1 .= "{$k}={$v}&";
				} 
				$string1 .= "key=" . $mchkey;
				//$pars['sign'] = strtoupper(md5($string1));
				$pars['sign'] = strtoupper(hash_hmac("sha256",$string1 ,$mchkey));
				$dat = array2xml($pars);
				$client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
				$response = $client->request('POST',"https://api.mch.weixin.qq.com/secapi/pay/profitsharingfinish",['body'=>$dat,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
				$info = $response->getBody()->getContents();
				
				$resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
				//Log::write($resp);
				if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
					$msg = '取消成功';
				}else{
					$msg = '未知错误';
					if ($resp['return_code'] == 'FAIL') {
						$msg = $resp['return_msg'];
					} 
					if ($resp['result_code'] == 'FAIL') {
						$msg = $resp['err_code_des'];
					}
				}
			}

            \app\common\System::plog('微信支付取消分账'.implode(',',$ids),1);
			return json(['status'=>1,'msg'=>$msg,'resp'=>$resp,'ordernum'=>$pars['out_order_no']]);
		}
        elseif($st == 1){//完成分账
            $platform = input('param.platform','wx');
            $loglist = Db::name('wxpay_log')->where('id','in',$ids)->select();
            $dbwxpayset = getSysset('wxpayset');

            foreach($loglist as $log){
                $appinfo = \app\common\System::appinfo($log['aid'],$platform);
                $sub_mchid = $log['sub_mchid'];
                if($log['bid'] > 0){
                    //多商户独立配置服务商
                    $bset = getBusinessSysset($log['aid']);
                    $wxpaybset = [
                        'mchname'=>$bset['wxfw_mchname'],
                        'appid'=>$bset['wxfw_appid'],
                        'mchid'=>$bset['wxfw_mchid'],
                        'mchkey'=>$bset['wxfw_mchkey'],
                        'apiclient_cert'=>$bset['wxfw_apiclient_cert'],
                        'apiclient_key'=>$bset['wxfw_apiclient_key'],
                    ];
                    $sslcert = ROOT_PATH.$wxpaybset['apiclient_cert'];
                    $sslkey = ROOT_PATH.$wxpaybset['apiclient_key'];
                    $mchkey = $wxpaybset['mchkey'];
                }else{
                    $wxpaybset = [];
                    //$sub_mchid = ($appinfo['wxpay_type'] == 1 ? $appinfo['wxpay_sub_mchid'] : '');
                    $sslcert = ROOT_PATH.$dbwxpayset['apiclient_cert'];
                    $sslkey = ROOT_PATH.$dbwxpayset['apiclient_key'];
                    $mchkey = $dbwxpayset['mchkey'];
                }

                $pars = [];
                $pars['mch_id'] = $log['mch_id'];
                if($sub_mchid){
                    $pars['sub_mch_id'] = $sub_mchid;
                }
                $pars['appid'] = $wxpaybset['appid'] ? $wxpaybset['appid'] : $dbwxpayset['appid'];
                $pars['nonce_str'] = random(32);
                $pars['transaction_id'] = $log['transaction_id'];
                $pars['out_order_no'] = 'P'.date('YmdHis').rand(1000,9999);
                $pars['description'] = '分账已完成';
                //$pars['sign_type'] = 'MD5';
                ksort($pars, SORT_STRING);
                $string1 = '';
                foreach ($pars as $k => $v) {
                    $string1 .= "{$k}={$v}&";
                }
                $string1 .= "key=" . $mchkey;
                //$pars['sign'] = strtoupper(md5($string1));
                $pars['sign'] = strtoupper(hash_hmac("sha256",$string1 ,$mchkey));
                $dat = array2xml($pars);
                $client = new \GuzzleHttp\Client(['timeout'=>30,'verify'=>false]);
                $response = $client->request('POST',"https://api.mch.weixin.qq.com/secapi/pay/profitsharingfinish",['body'=>$dat,'cert'=>$sslcert,'ssl_key'=>$sslkey]);
                $info = $response->getBody()->getContents();

                $resp = (array)(simplexml_load_string($info,'SimpleXMLElement', LIBXML_NOCDATA));
//                dump($resp);

                \think\facade\Log::write(__FILE__.__LINE__);
                \think\facade\Log::write($resp);
                if($resp['return_code'] == 'SUCCESS' && $resp['result_code']=='SUCCESS'){
                    $msg = '操作成功';
                }else{
                    $msg = '未知错误';
                    if ($resp['return_code'] == 'FAIL') {
                        $msg = $resp['return_msg'];
                    }
                    if ($resp['result_code'] == 'FAIL') {
                        $msg = $resp['err_code_des'];
                    }
                    \think\facade\Log::write(__FILE__.__LINE__);
                    \think\facade\Log::write($resp);
                    Db::name('wxpay_log')->where('id','=',$log['id'])->update(['isfenzhang'=>0,'fz_errmsg'=>$resp['return_msg'].$resp['err_code_des']]);
                }
            }
            \app\common\System::plog('微信支付完成分账'.implode(',',$ids),1);

            return json(['status'=>1,'msg'=>$msg,'resp'=>$resp,'ordernum'=>$pars['out_order_no']]);
        }
		return json(['status'=>1,'msg'=>'操作成功']);
	}

    //查询订单待分账金额
    public function fenzhangQuery()
    {
        $id = input('id');

        $log = Db::name('wxpay_log')->where('id|transaction_id',$id)->find();
        $dbwxpayset = getSysset('wxpayset');

        if($log['bid'] > 0){
            $bset = getBusinessSysset($log['aid']);
            $dbwxpayset = [
                'mchname'=>$bset['wxfw_mchname'],
                'appid'=>$bset['wxfw_appid'],
                'mchid'=>$bset['wxfw_mchid'],
                'mchkey'=>$bset['wxfw_mchkey'],
            ];
        }

        //查询订单待分账金额
        $query = \app\common\Wxpay::fenzhangQuery($dbwxpayset['mchid'],$dbwxpayset['mchkey'],$log['transaction_id']);
        if($query['status'] == 1 && $query['resp']['unsplit_amount'] == 0){
            //待分金额为0
        }

        return json($query);
    }

    public function huifupaylog(){
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = input('param.field').' '.input('param.order');
            }else{
                $order = 'id desc';
            }
            $where = [];
            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['createtime','>=',strtotime($ctime[0])];
                $where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
            }
            $where[] = ['pay_status','=',1];
            if(input('param.ordernum')) $where[] = ['ordernum','like','%'.input('ordernum').'%'];
            if(input('param.req_seq_id')) $where[] = ['req_seq_id','like','%'.input('req_seq_id').'%'];
            $count = 0 + Db::name('huifu_log')->where($where)->count();
            $data = Db::name('huifu_log')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            foreach($data as $k=>$v){
                $member = Db::name('member')->where('id',$v['mid'])->find();
                $data[$k]['nickname'] = $member['nickname'];
                $data[$k]['headimg'] = $member['headimg'];
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
        }
        return View::fetch();
    }
    
    //删除
    public function huifupaylogdel(){
        $ids = input('post.ids/a');
        if(!$ids) $ids = array(input('post.id/d'));
        Db::name('huifu_log')->where('id','in',$ids)->delete();
        \app\common\System::plog('汇付支付日志删除'.implode(',',$ids),1);
        return json(['status'=>1,'msg'=>'删除成功']);
    }
    public function huifupaylogsetst(){
        $ids = input('param.ids/a');
        $st = input('param.st/d');
        if(!$ids) $ids = array(input('param.id/d'));
        $appinfo = getSysset('huifuset');
        if($st == 1){
            $loglist = Db::name('huifu_log')->where('id','in',$ids)->select()->toArray();
            $msg = '操作成功 ';
            foreach($loglist as $log){
                $aid = $log['aid'];
                $bid = $log['bid'];
                $mid = $log['mid'];
                $huifu = new \app\custom\Huifu($appinfo,$aid,$bid,$mid,'分账',$log['ordernum']);
                $rs = $huifu -> comfirmTrade($log);
                if($rs['status'] ==0){
                    $msg = '订单号：'.$log['ordernum'].' ,'.$rs['msg'].'      ';
                }
            }
            \app\common\System::plog('汇付支付分账'.implode(',',$ids),1);
            return json(['status'=>1,'msg'=>$msg]);
        }
    }

    public function huifupaylogexcel(){
        set_time_limit(0);
        ini_set('memory_limit', '2000M');
        $page = input('param.page');
        $limit = input('param.limit');
        if(input('param.field') && input('param.order')){
            $order = input('param.field').' '.input('param.order');
        }else{
            $order = 'id desc';
        }
        $where = [];
        if(input('param.ctime') ){
            $ctime = explode(' ~ ',input('param.ctime'));
            $where[] = ['createtime','>=',strtotime($ctime[0])];
            $where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
        }
        if(input('param.ordernum')) $where[] = ['ordernum','like','%'.input('ordernum').'%'];
        if(input('param.req_seq_id')) $where[] = ['req_seq_id','like','%'.input('req_seq_id').'%'];
        $count = 0 + Db::name('huifu_log')->where($where)->count();
        $list = Db::name('huifu_log')->where($where)->page($page,$limit)->order($order)->select()->toArray();
        $title = array('会员信息','订单号','汇付流水号','商户号','支付金额','支付时间','退款金额','分账金额','分账状态');
        $data = [];
        foreach($list as $k=>$vo){
            $member = [];
            if($vo['mid']){
                $member = Db::name('member')->where('id',$vo['mid'])->find();
            }
            $status_text = '';
            if($vo['fenzhangmoney'] < 0){
                $status_text =  '无须分账';
            }
            if($vo['isfenzhang'] == 0) $status_text =  '待分账';
            if($vo['isfenzhang'] == 1) $status_text =  '已分账';
            if($vo['isfenzhang'] == 2) $status_text =  '分账失败'.$vo['fz_errmsg'];
            if($vo['isfenzhang'] == 3) $status_text =  '退款退回';
            if($vo['isfenzhang'] == 4) $status_text =  '取消分账';
            $data[] =[
                $member?$member['nickname']:'',
                $vo['ordernum'],
                $vo['req_seq_id'],
                $vo['huifu_id'],
                $vo['trans_amt'],
                date('Y-m-d H:i:s',$vo['createtime']),
                $vo['refund_money'],
                $vo['fenzhangmoney'],
                $status_text
            ];
        }
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
        $this->export_excel($title,$data);
    }

    //查询分账结果 https://pay.weixin.qq.com/doc/v2/merchant/4011983179
    public function profitsharingquery()
    {
        $id = input('id');

        $log = Db::name('wxpay_log')->where('id|transaction_id',$id)->find();
        $dbwxpayset = getSysset('wxpayset');

        if($log['bid'] > 0){
            $bset = getBusinessSysset($log['aid']);
            $dbwxpayset = [
                'mchname'=>$bset['wxfw_mchname'],
                'appid'=>$bset['wxfw_appid'],
                'mchid'=>$bset['wxfw_mchid'],
                'mchkey'=>$bset['wxfw_mchkey'],
            ];
        }

        //查询订单待分账金额
        $query = \app\common\Wxpay::fenzhangQuery($dbwxpayset['mchid'],$dbwxpayset['mchkey'],$log['transaction_id']);
        if($query['status'] == 1 && $query['resp']['unsplit_amount'] == 0){
            //待分金额为0
        }

        return json($query);
    }
	

	//批量替换数据库字符串
	public function replacedbstr(){
		if(request()->isPost()){
			set_time_limit(0);
			ini_set('memory_limit','-1');
			$startime = time();
			$fromstr = input('post.fromstr');
			$tostr = input('post.tostr');
			if($fromstr == '' || $tostr == '') return json(['status'=>0,'msg'=>'请填写替换文本']);
            $tables = Db::query("show tables from `".\think\facade\Config::get('database.connections.mysql.database')."`");
			foreach($tables as $k=>$v){
				//var_dump(array_values($v)[0]);
				$table = array_values($v)[0];
				$fields = Db::query("SHOW COLUMNS FROM `{$table}`");
				foreach($fields as $field){
					if(strpos($field['Type'],'varchar') !== false || strpos($field['Type'],'text') !== false){
						$fieldname = $field['Field'];
						Db::execute("update `{$table}` set `{$fieldname}`=replace(`$fieldname`,'{$fromstr}','{$tostr}') where `{$fieldname}` like '%{$fromstr}%'");
					}
				}
				//var_dump($fields);
			}
			//var_dump($tables);
			$usetime = time() - $startime;
			return json(['status'=>1,'msg'=>'替换完成 用时'.$usetime.'秒','url'=>true]);
		}
		return View::fetch();
	}

	//保持连接
	public function linked(){
		return json(['status'=>1]);
	}

    public function admindefaultTongbu(){
        }

    public function editOrderRemark(){
        $id = input('?param.id')?input('param.id'):'';
        if(!$id) return json(['status'=>0,'msg'=>'请选择认证记录']);
        $proxyverify = Db::name('wx_proxyverify')->where('id',$id)->where('aid',aid)->find();
        if(!$proxyverify) return json(['status'=>0,'msg'=>'该认证记录不存在']);

        $remark = input('?param.remark')?input('param.remark'):0;
        Db::name('wx_proxyverify')->where('id',$id)->update(['remark'=>$remark]);
        \app\common\System::plog('修改微信代认证-认证列表'.$id.'备注'.$remark);
        return json(['status'=>1,'msg'=>'操作成功']);
    }

    //配置api安全
    public function apiSafety(){
        }

    //清理缓存
    public function clearcache(){
        if(request()->isPost()){

            $clean_types = input('post.clean_types/a');
            if(!$clean_types){
                return json(['status'=>0,'msg'=>'请选择清理缓存类型']);
            }
            //【全部设置缓存】只清 4 张设置表的缓存，不影响会员登录态、微信令牌等其他缓存
            if(in_array('setting_all',$clean_types)){
                foreach(['sysset','admin_set','shop_sysset','business_sysset'] as $set_table){
                    \think\facade\Cache::tag($set_table)->clear();
                }
            }
            //【全局缓存】会清空 runtime/cache，以下缓存清掉后无法自愈或受微信获取频次限制，清理前保留、清理后回写：
            //1.component_verify_ticket：微信开放平台每10分钟推送一次，清掉后最长10分钟内换不到 component_access_token，「上传小程序代码」等接口会报 41001
            //2.component_access_token、authorizer_access_token-xxx：微信获取次数有限制
            //3.adminbdtoken_xxx、staffbdtoken_xxx：绑定二维码一次性凭证，清掉后已发出的链接全部失效
            if(in_array('all',$clean_types)){
                $keep = [];
                $ticket = cache('component_verify_ticket');
                if($ticket) $keep['component_verify_ticket'] = ['value'=>$ticket,'expire'=>0];
                $component_token = cache('component_access_token');
                if($component_token) $keep['component_access_token'] = ['value'=>$component_token,'expire'=>7000];
                foreach(Db::name('access_token')->column('appid') as $appid){
                    $key = 'authorizer_access_token-'.$appid;
                    $value = cache($key);
                    if($value) $keep[$key] = ['value'=>$value,'expire'=>7000];
                }
                foreach(Db::name('admin_user')->column('id') as $user_id){
                    $key = 'adminbdtoken_'.$user_id;
                    $value = cache($key);
                    if($value) $keep[$key] = ['value'=>$value,'expire'=>86400];
                }
                foreach(Db::name('staff')->column('id') as $staff_id){
                    $key = 'staffbdtoken_'.$staff_id;
                    $value = cache($key);
                    if($value) $keep[$key] = ['value'=>$value,'expire'=>86400];
                }

                \think\facade\Cache::clear();
                foreach($keep as $key=>$item){
                    cache($key,$item['value'],$item['expire']);
                }
                \think\facade\Log::write('清理全局缓存，保留 '.count($keep).' 个令牌缓存');
            }else{
                // 只清理指定的设置缓存
                foreach($clean_types as $clean_type){
                    if($clean_type == 'setting_all') continue;
                    \think\facade\Cache::tag($clean_type)->clear();
                }
            }
            \app\common\System::plog('清理缓存');
            return json(['status'=>1,'msg'=>'清理成功','url'=>true]);
        }
        // 设置参数映射（供前端联动下拉使用）
        $settingParams = [
            'wxpayset' => [
                'mchname'        => '服务商名称',
                'appid'          => '服务商AppID',
                'mchid'          => '支付商户号',
                'mchkey'         => '支付密钥(APIv2)',
                'apiclient_cert' => 'PEM证书路径',
                'apiclient_key'  => '证书密钥路径',
                'chouchengset'   => '默认抽成(0不抽/1百分比/2固定)',
                'chouchengrate'  => '抽成比例(%)',
                'chouchengmoney' => '固定抽成金额(元)',
            ],
            'component' => [
                'status'    => '状态(1开启/0关闭)',
                'appid'     => 'AppID',
                'appsecret' => 'AppSecret',
                'token'     => '消息校验Token',
                'key'       => '消息加解密Key',
                'kfappid'   => '开发小程序AppID',
            ],
            'webinfo' => [
                'webname'        => '系统名称',
                'logo'           => 'LOGO',
                'copyright'      => '版权设置',
                'beian'          => '备案号',
                'map_key_qq'     => '腾讯地图Key',
                'map_key_amap'   => '高德地图Key(Web端)',
                'js_code_amap'   => '高德地图安全密钥',
                'ali_appcode'    => '快递查询AppCode',
                'reg_open'       => '开启注册(1开/0关)',
                'wx_proxyverify' => '微信认证(0关/1额度+自费/2额度)',
            ],
            'remote' => [
                'type'              => '存储类型(1本地/2OSS/3七牛/4COS)',
                'thumb'             => '图片压缩(1开/0关)',
                'thumb_width'       => '压缩最大宽度',
                'thumb_height'      => '压缩最大高度',
                'delete_origin'     => '压缩后删除原图',
            ],
        ];
        View::assign('settingParams', json_encode($settingParams, JSON_UNESCAPED_UNICODE));
        return View::fetch();
    }

    //测试获取缓存数据
    public function cachetest(){
        $name = input('post.category', '');
        $field = input('post.field', '');

        $validNames = ['wxpayset', 'component', 'webinfo', 'remote', 'sxpayset', 'huifuset', 'alipayisv'];
        if(!in_array($name, $validNames)){
            return json(['status'=>0, 'msg'=>'非法分类']);
        }

        // 数据库直读
        $dbRow = Db::name('sysset')->where('name', $name)->find();
        $dbRow = json_decode($dbRow['value'], true);
        $dbValue = $dbRow[$field] ?? null;

        // 缓存读取
        $cacheData = getSysset($name);
        $cacheValue = $cacheData[$field] ?? null;

        return json([
            'status'     => 1,
            'field'      => $field,
            'category'   => $name,
            'cacheValue' => $cacheValue,
            'dbValue'    => $dbValue,
        ]);
    }


    //支付宝支付日志
    public function alipaylog(){
        }
    //删除
    public function alipaylogdel(){
        }
    /**
     * @desc 分账操作
     * 1对分账失败的重新发起分账
     * 4之前有错误的分账记录，无论之前是否分账成功都再次发起分账，如果分账金额是0不传入接收分账的商户id代表全部金额分给当前商户可以触发解冻
     */
    public function alipaylogsetst(){
        }

    //安全限流（独立页面）
    public function ratelimit(){
        $sceneList = rate_limit_scenes();
        if(request()->isPost()){
            if($_SERVER['HTTP_HOST'] == 'v2.diandashop.com'){
                return json(['status'=>0,'msg'=>'演示站无操作权限']);
            }
            $ratelimit = input('post.ratelimit/a');
            if(!$ratelimit){
                return json(['status'=>0,'msg'=>'参数错误']);
            }
            //空值按系统底线兜底
            foreach($sceneList as $one){
                $scene = $one['name'];
                if(isset($ratelimit[$scene])){
                    $floor = rate_limit_floor($scene);
                    $ratelimit[$scene]['per_min']   = ($ratelimit[$scene]['per_min'] ?? '') !== '' ? (int)$ratelimit[$scene]['per_min'] : $floor['per_min'];
                    $ratelimit[$scene]['per_10min'] = ($ratelimit[$scene]['per_10min'] ?? '') !== '' ? (int)$ratelimit[$scene]['per_10min'] : $floor['per_10min'];
                    $ratelimit[$scene]['ban_sec']   = ($ratelimit[$scene]['ban_sec'] ?? '') !== '' ? (int)$ratelimit[$scene]['ban_sec'] : $floor['ban_sec'];
                }
            }
            setSysCache('ratelimit','sysset',$ratelimit);
            \app\common\System::plog('控制台安全限流配置',1);
            return json(['status'=>1,'msg'=>'设置成功','url'=>true]);
        }
        $ratelimit = getSysset('ratelimit');
        $ratelimit_floor = [];
        foreach($sceneList as $one){
            $scene = $one['name'];
            $ratelimit_floor[$scene] = rate_limit_floor($scene);
            if(empty($ratelimit[$scene])) $ratelimit[$scene] = [];
            $ratelimit[$scene]['per_min']   = $ratelimit[$scene]['per_min'] ?? '';
            $ratelimit[$scene]['per_10min'] = $ratelimit[$scene]['per_10min'] ?? '';
            $ratelimit[$scene]['ban_sec']   = $ratelimit[$scene]['ban_sec'] ?? '';
            $ratelimit[$scene]['status']    = $ratelimit[$scene]['status'] ?? 1;
        }

        View::assign('sceneList',$sceneList);
        View::assign('ratelimit',$ratelimit);
        View::assign('ratelimit_floor',$ratelimit_floor);
        return View::fetch();
    }

    public function rateLimitLog(){
        $sceneList = rate_limit_scenes();
        if(request()->isAjax()){
            $page  = input('page/d', 1);
            $limit = input('limit/d', 20);
            $scene = input('scene/s', '');
            $dimension = input('dimension/s', '');
            $status = input('status/s', '');
            $keyword = input('keyword/s', '');

            $where = [];
            if($scene) $where[] = ['scene', '=', $scene];
            if($dimension) $where[] = ['dimension', '=', $dimension];
            if($keyword){
                if(ctype_digit($keyword)){
                    //纯数字（会员id/数字型key）：等值匹配，避免 like '%kw%' 全表扫与误命中
                    $where[] = ['target|mid', '=', $keyword];
                }else{
                    //ip、账号等：保留模糊匹配
                    $where[] = ['target|mid', 'like', '%'.$keyword.'%'];
                }
            }

            if($status === 'banning'){
                $where[] = ['unban_time', '=', 0];
                $where[] = ['ban_expire', '>', time()];
            }elseif($status === 'expired'){
                $where[] = ['unban_time', '=', 0];
                $where[] = ['ban_expire', '<=', time()];
            }elseif($status === 'unbanned'){
                $where[] = ['unban_time', '>', 0];
            }

            $total = \think\facade\Db::name('rate_limit_log')->where($where)->count();
            $list = \think\facade\Db::name('rate_limit_log')->where($where)
                ->order('id desc')->page($page, $limit)->select()->toArray();
            $scene_titles = array_column($sceneList, 'title', 'name');
            $now = time();
            foreach($list as &$value){
                $value['scene_title'] = $scene_titles[$value['scene']]??$value['scene'];
                //状态 banning：封禁中 expired：已过期 unbanned：已解禁
                if($value['unban_time'] > 0){
                    $value['status'] = 'unbanned';
                }elseif($value['ban_expire'] <= $now){
                    $value['status'] = 'expired';
                }else{
                    $value['status'] = 'banning';
                }
            }

            return json([
                'code' => 0,
                'count' => $total,
                'data' => $list,
            ]);
        }
        View::assign('sceneList', $sceneList);
        return View::fetch();
    }

    public function rateLimitUnban(){
        $id = input('id/d', 0);
        if(!$id) return json(['status'=>0,'msg'=>'参数错误']);
        $record = Db::name('rate_limit_log')->where('id', $id)->find();
        if(!$record) return json(['status'=>0,'msg'=>'参数错误']);
        $res = rate_limit_clear($record['scene'], $record['ip'], $record['mid'], $record['account']);
        if($res){
            Db::name('rate_limit_log')->where('id', $id)->update(['unban_time' => time(),'unban_admin' => aid ?: 0,]);
            return json(['status'=>1,'msg'=>'解禁成功']);
        }
        return json(['status'=>0,'msg'=>'解禁失败，记录不存在或已解禁']);
    }

}