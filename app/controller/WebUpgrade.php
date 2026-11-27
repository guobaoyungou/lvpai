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
// | 系统升级（在线对比官方文件并升级）
// | 说明：本文件原为加密文件，因加密体损坏按页面(app/view/web_upgrade)
// | 与升级脚本契约重建。官方接口统一走 app\common\DiandaApi 收口，
// | 版本检测接口 /index/upgrade2/getversion 与官方一致。
// +----------------------------------------------------------------------

namespace app\controller;

use think\facade\View;
use think\facade\Db;

class WebUpgrade extends Common
{
	public function initialize(){
		parent::initialize();
		//系统升级属于控制台功能，仅平台管理员(isadmin=2)可操作
		if($this->user && $this->user['isadmin'] != 2){
			if(input('param.apifrom')=='vue'){
				echojson(['status'=>0,'msg'=>'无访问权限']);die();
			}else{
				die('无访问权限');
			}
		}
	}
	//升级首页
	public function index(){
		$rsdata = $this->apiRequest('getversion');
		$myversion = trim(file_get_contents(ROOT_PATH.'version.php'));
		$needupgrade = 0;
		$newversion = $myversion;
		$remark = '';
		if($rsdata && $rsdata['status']==1 && $rsdata['version']){
			$newversion = $rsdata['version'];
			$remark = isset($rsdata['remark']) ? $rsdata['remark'] : '';
			if(version_compare($myversion,$newversion,'<')){
				$needupgrade = 1;
			}
		}
		View::assign('needupgrade',$needupgrade);
		View::assign('myversion',$myversion);
		View::assign('newversion',$newversion);
		View::assign('remark',$remark);
		return View::fetch();
	}
	//对比官方文件清单，返回需新增/变更的文件列表
	public function getfilllist(){
		$rsdata = $this->apiRequest('getfilelist');
		if(!$rsdata || $rsdata['status'] != 1){
			$msg = ($rsdata && !empty($rsdata['msg'])) ? $rsdata['msg'] : '获取升级文件列表失败，请稍后重试（请检查服务器网络及授权状态）';
			return json(['status'=>0,'msg'=>$msg]);
		}
		$filelist = [];
		if(isset($rsdata['filelist']) && is_array($rsdata['filelist'])){
			$filelist = $rsdata['filelist'];
		}elseif(isset($rsdata['data']) && is_array($rsdata['data'])){
			$filelist = $rsdata['data'];
		}
		$newfileArr = array();
		$modifyfileArr = array();
		$allfile = array();
		foreach($filelist as $k=>$v){
			//兼容 [ ['path'=>..,'md5'=>..],.. ] 与 ['path'=>'md5'] 两种结构
			if(is_array($v)){
				$path = isset($v['path']) ? $v['path'] : $k;
				$md5 = isset($v['md5']) ? $v['md5'] : '';
			}else{
				$path = $k;
				$md5 = $v;
			}
			$path = ltrim(str_replace('\\','/',$path),'/');
			if($path==='' || !$this->checkFilePath($path)) continue;
			$localpath = ROOT_PATH.$path;
			if(!file_exists($localpath)){
				$newfileArr[] = $path;
				$allfile[] = $path;
			}elseif($md5 && strcasecmp(md5_file($localpath),(string)$md5)!==0){
				$modifyfileArr[] = $path;
				$allfile[] = $path;
			}
		}
		return json(['status'=>1,'newfileArr'=>$newfileArr,'modifyfileArr'=>$modifyfileArr,'allfile'=>$allfile]);
	}
	//旧版一次性升级入口（新版改为逐文件updatefile，保留兼容）
	public function doup(){
		$rs = $this->getfilllist();
		$data = $rs->getData();
		if($data['status'] != 1){
			return json($data);
		}
		foreach($data['allfile'] as $filename){
			$this->saveUpgradeFile($filename);
		}
		$this->doupsql();
		return json(['status'=>1,'msg'=>'升级完成']);
	}
	//下载并写入单个升级文件
	public function updatefile(){
		$filename = input('post.filename');
		$result = $this->saveUpgradeFile($filename);
		return json($result);
	}
	//下载并保存升级文件（供updatefile/doup复用）
	private function saveUpgradeFile($filename){
		$filename = ltrim(str_replace('\\','/',$filename),'/');
		if($filename==='' || !$this->checkFilePath($filename)){
			return ['status'=>0,'msg'=>'文件路径不合法：'.$filename];
		}
		$rsdata = $this->apiRequest('getfile',['filename'=>$filename]);
		if(!$rsdata || $rsdata['status'] != 1){
			$msg = ($rsdata && !empty($rsdata['msg'])) ? $rsdata['msg'] : '获取文件失败：'.$filename;
			return ['status'=>0,'msg'=>$msg];
		}
		$content = isset($rsdata['content']) ? base64_decode($rsdata['content']) : false;
		if($content === false || $content === ''){
			return ['status'=>0,'msg'=>'文件内容为空：'.$filename];
		}
		//官方返回md5时做完整性校验，防止传输损坏
		if(!empty($rsdata['md5']) && md5($content) != $rsdata['md5']){
			return ['status'=>0,'msg'=>'文件校验失败：'.$filename];
		}
		$filepath = ROOT_PATH.$filename;
		$dir = dirname($filepath);
		if(!is_dir($dir) && !mkdir($dir,0755,true)){
			return ['status'=>0,'msg'=>'目录创建失败：'.$dir];
		}
		if(file_put_contents($filepath,$content) === false){
			return ['status'=>0,'msg'=>'文件写入失败：'.$filename];
		}
		@chmod($filepath,0755);
		//数据库升级脚本落地后立即执行（脚本内部均有存在性判断，可重复执行）
		if(preg_match('/^upgrade[a-z0-9_]*\.php$/i',$filename)){
			$this->runUpgradeScript($filepath);
		}
		return ['status'=>1,'msg'=>'success'];
	}
	//升级数据库（执行根目录upgrade.php，脚本内部幂等可重复执行）
	public function doupsql(){
		$file = ROOT_PATH.'upgrade.php';
		if(file_exists($file)){
			$this->runUpgradeScript($file);
		}
		return json(['status'=>1,'msg'=>'数据库升级完成']);
	}
	//更新H5前端（官方演示站专用）
	public function douph5(){
		return $this->douph5test();
	}
	public function douph5test(){
		$rsdata = $this->apiRequest('geth5');
		if(!$rsdata || $rsdata['status'] != 1){
			$msg = ($rsdata && !empty($rsdata['msg'])) ? $rsdata['msg'] : '获取H5更新包失败';
			return json(['status'=>0,'msg'=>$msg]);
		}
		$zippath = ROOT_PATH.'runtime/h5update.zip';
		$content = isset($rsdata['content']) ? base64_decode($rsdata['content']) : false;
		if($content === false || file_put_contents($zippath,$content) === false){
			return json(['status'=>0,'msg'=>'H5更新包保存失败']);
		}
		$zip = new \ZipArchive;
		if($zip->open($zippath) === true){
			$zip->extractTo(ROOT_PATH.'h5/');
			$zip->close();
		}else{
			@unlink($zippath);
			return json(['status'=>0,'msg'=>'H5更新包解压失败']);
		}
		@unlink($zippath);
		return json(['status'=>1,'msg'=>'H5更新完成']);
	}
	//官方更新记录
	public function getupgradelog(){
		$rsdata = $this->apiRequest('getupgradelog');
		if(!$rsdata || $rsdata['status'] != 1){
			$msg = ($rsdata && !empty($rsdata['msg'])) ? $rsdata['msg'] : '获取更新记录失败';
			return json(['status'=>0,'msg'=>$msg]);
		}
		$loglist = [];
		if(isset($rsdata['data']) && is_array($rsdata['data'])){
			$loglist = $rsdata['data'];
		}elseif(isset($rsdata['log']) && is_array($rsdata['log'])){
			$loglist = $rsdata['log'];
		}
		return json(['status'=>1,'data'=>$loglist]);
	}

	/**
	 * 官方升级接口统一请求（自动附加授权码/域名/当前版本）
	 * @param string $action upgrade2下的接口名
	 * @param array $postdata 附加POST参数
	 * @return array
	 */
	private function apiRequest($action,$postdata=array()){
		$config = include(ROOT_PATH.'config.php');
		$postdata['authkey'] = $config['authkey'];
		$postdata['authdomain'] = $_SERVER['HTTP_HOST'];
		$postdata['version'] = trim(file_get_contents(ROOT_PATH.'version.php'));
		$rs = request_post(\app\common\DiandaApi::API_BASE.'/index/upgrade2/'.$action,$postdata,\app\common\DiandaApi::TIMEOUT);
		$rs = json_decode($rs,true);
		return is_array($rs) ? $rs : [];
	}
	/**
	 * 升级文件路径校验：只允许站点根目录内的相对路径，禁止穿越
	 * @param string $path
	 * @return bool
	 */
	private function checkFilePath($path){
		if(strpos($path,'..') !== false) return false;
		if(strpos($path,"\0") !== false) return false;
		if(strlen($path) > 500) return false;
		if(!preg_match('/^[a-zA-Z0-9_\-\/\.]+\.(php|js|css|html|htm|jpg|jpeg|png|gif|ico|json|svg|woff|woff2|ttf|map|txt)$/i',$path)) return false;
		$realpath = realpath(dirname(ROOT_PATH.$path));
		if($realpath === false) return true; //目录尚不存在（新增文件），路径已通过上面的字符校验
		return strpos($realpath,ROOT_PATH) === 0;
	}
	/**
	 * 执行数据库升级脚本
	 * @param string $filepath
	 */
	private function runUpgradeScript($filepath){
		try{
			ob_start();
			include $filepath;
			ob_end_clean();
		}catch(\Throwable $e){
			\think\facade\Log::write('升级脚本执行失败 '.$filepath.'：'.$e->getMessage());
		}
	}
}
