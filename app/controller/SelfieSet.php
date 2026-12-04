<?php
/**
 * 自拍功能 · 模块设置后台（「创作 → 自拍设置」）
 * ============================================================
 * 数据表：ddwx_selfie_set（每租户一行，aid 唯一）
 * 职责：人脸 sidecar 连接（face_url/face_secret + 测试连接）、
 *       抓拍参数（笑脸阈值/帧间隔/去重阈值/检索阈值）、合规参数（留存天数/隐私版本）、
 *       水印开关与文案、异步验签密钥（webhook_secret，独立于 photo）、
 *       门店选片相册（album_on/album_style/album_group_seconds/album_face_play/album_gen_count）。
 * 视图：app/view/selfie_set/index.html（layui 后台范式）
 * 菜单：app/common/Menu.php「创作」分组 →「自拍设置」
 * ============================================================
 */
namespace app\controller;
use think\facade\View;
use think\facade\Db;
use photo\FaceClient;

class SelfieSet extends Common
{
	/**
	 * 设置页（整页表单；aid 唯一单行记录）
	 */
	public function index(){
		$info = Db::name('selfie_set')->where('aid',aid)->find();
		if(!$info){
			// 兜底默认（与 install/selfie_tables.sql + selfie_pick_tables.sql 种子一致；未执行种子 SQL 时也可直接保存生成）
			$info = array(
				'id'=>'','face_url'=>'http://127.0.0.1:18630','face_secret'=>'',
				'smile_threshold'=>0.55,'detect_interval_ms'=>500,'dedup_cos'=>0.60,'match_threshold'=>0.50,
				'store_days'=>30,'water_on'=>1,'water_text'=>'',
				'privacy_version'=>'2026-11-27-v1','webhook_secret'=>'','status'=>1,
				'album_on'=>1,'album_style'=>'cube','album_group_seconds'=>8,'album_face_play'=>0,'album_gen_count'=>3,
			);
		}
		//密钥掩码回显：非空显示******（提交时空/******均保留库中原值）
		foreach(['face_secret','webhook_secret'] as $sf){
			if(!empty($info[$sf])) $info[$sf] = '******';
		}
		View::assign('info',$info);
		return View::fetch();
	}

	/**
	 * 保存（fail-closed 数值边界校验；secret 掩码不回显）
	 */
	public function save(){
		$info = input('post.info/a');
		if(!is_array($info)) return json(['status'=>0,'msg'=>'参数错误']);
		//人脸服务地址：仅 http(s)，去尾部斜杠（SSRF 面收敛——仅由管理员配置，运行期不可被前端注入）
		$faceUrl = trim((string)(isset($info['face_url']) ? $info['face_url'] : ''));
		if($faceUrl !== '' && !preg_match('#^https?://[\w\.\-:]+/?$#',$faceUrl)){
			return json(['status'=>0,'msg'=>'人脸服务地址格式不正确（仅支持 http/https）']);
		}
		$info['face_url'] = rtrim($faceUrl,'/');
		//数值边界（clamp，防异常配置破坏运行时）
		$info['smile_threshold'] = $this->_clamp(floatval($info['smile_threshold']),0.10,0.95);
		$info['detect_interval_ms'] = intval($this->_clamp(intval($info['detect_interval_ms']),200,2000));
		$info['dedup_cos'] = $this->_clamp(floatval($info['dedup_cos']),0.30,0.95);
		$info['match_threshold'] = $this->_clamp(floatval($info['match_threshold']),0.30,0.95);
		$info['store_days'] = intval($this->_clamp(intval($info['store_days']),0,365));
		$info['water_on'] = empty($info['water_on']) ? 0 : 1;
		$info['water_text'] = mb_substr(trim((string)(isset($info['water_text']) ? $info['water_text'] : '')),0,32);
		$info['privacy_version'] = mb_substr(trim((string)(isset($info['privacy_version']) ? $info['privacy_version'] : '')),0,32);
		//门店选片相册（需先执行 install/selfie_pick_tables.sql 落库 album_* 列）
		$albumStyle = trim((string)(isset($info['album_style']) ? $info['album_style'] : ''));
		$info['album_on'] = empty($info['album_on']) ? 0 : 1;
		$info['album_style'] = in_array($albumStyle,['ball','flip','gallery','heart','cube']) ? $albumStyle : 'cube';
		$info['album_group_seconds'] = intval($this->_clamp(intval($info['album_group_seconds']),3,60));
		$info['album_face_play'] = empty($info['album_face_play']) ? 0 : 1;
		$info['album_gen_count'] = intval($this->_clamp(intval($info['album_gen_count']),1,9));
		//隐私协议版本为合规留证键：为空时回退默认，不允许置空
		if($info['privacy_version'] === '') $info['privacy_version'] = '2026-11-27-v1';
		//密钥：空提交保留原值（掩码回显策略），非空覆盖
		$secretFields = ['face_secret','webhook_secret'];
		foreach($secretFields as $sf){
			$new = trim((string)(isset($info[$sf]) ? $info[$sf] : ''));
			if($new === '' || $new === '******'){
				unset($info[$sf]); // 保留库中原值
			}else{
				$info[$sf] = mb_substr($new,0,64);
			}
		}
		$info['status'] = empty($info['status']) ? 0 : 1;
		//防御性剔除非白名单键（info/a 可能被构造多余字段）
		$allow = ['face_url','face_secret','smile_threshold','detect_interval_ms','dedup_cos','match_threshold',
			'store_days','water_on','water_text','privacy_version','webhook_secret','status',
			'album_on','album_style','album_group_seconds','album_face_play','album_gen_count'];
		$data = [];
		foreach($allow as $f){ if(array_key_exists($f,$info)) $data[$f] = $info[$f]; }
		$row = Db::name('selfie_set')->where('aid',aid)->find();
		if($row){
			$data['updatetime'] = time();
			Db::name('selfie_set')->where('aid',aid)->update($data);
		}else{
			$data['aid'] = aid;
			$data['createtime'] = time();
			$data['updatetime'] = time();
			Db::name('selfie_set')->insert($data);
		}
		//配置缓存失效（FaceClient 静态缓存按请求生命周期，无需额外清理）
		\app\common\System::plog('保存自拍功能设置');
		return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
	}

	/**
	 * 测试人脸服务连接（FaceClient::ping → /health）
	 */
	public function ping(){
		//先落库当前表单里的连接参数（ping 使用库内配置，所见即所得）
		$faceUrl = trim((string)input('post.face_url'));
		$faceSecret = trim((string)input('post.face_secret'));
		$row = Db::name('selfie_set')->where('aid',aid)->find();
		if($row){
			$up = ['face_url'=>rtrim($faceUrl,'/'),'updatetime'=>time()];
			if($faceSecret !== '' && $faceSecret !== '******') $up['face_secret'] = $faceSecret;
			Db::name('selfie_set')->where('aid',aid)->update($up);
		}else{
			Db::name('selfie_set')->insert(['aid'=>aid,'face_url'=>rtrim($faceUrl,'/'),
				'face_secret'=>$faceSecret,'createtime'=>time(),'updatetime'=>time()]);
		}
		$rs = FaceClient::ping(aid);
		return json(['status'=>$rs['ok']?1:0,'msg'=>$rs['msg']]);
	}

	/**
	 * 重建人脸索引（对 face_id=0 的抓拍批量补 analyze；分批 50 张/次，前端循环调用直至完成）
	 * 场景：sidecar 事后部署、抓拍期间服务降级手动入库的记录
	 */
	public function rebuild(){
		$limit = 50;
		$list = Db::name('selfie_capture')
			->where('aid',aid)->where('bid',bid)->where('isdel',0)->where('face_id',0)
			->order('id asc')->limit($limit)->select()->toArray();
		$done = 0; $failed = 0; $remaining = 0;
		foreach($list as $cap){
			$file = ROOT_PATH.ltrim((string)$cap['orig_path'],'/');
			$bin = is_file($file) ? file_get_contents($file) : false;
			if($bin === false){ $failed++; continue; }
			$rs = FaceClient::analyze(aid, base64_encode($bin));
			if(!$rs['ok'] || !count($rs['faces'])){
				$failed++;
				continue;
			}
			//最大脸入库
			$best = null; $bestArea = 0;
			foreach($rs['faces'] as $f){
				$area = floatval($f['bbox'][2]) * floatval($f['bbox'][3]);
				if($area > $bestArea){ $bestArea = $area; $best = $f; }
			}
			$faceId = Db::name('selfie_face')->insertGetId([
				'aid'=>aid,'md'=>intval($cap['md']),'capture_id'=>intval($cap['id']),
				'emb'=>FaceClient::packEmb($best['embedding']),
				'gender'=>isset($best['gender'])?$best['gender']:'unknown',
				'age_group'=>isset($best['age_group'])?$best['age_group']:'young',
				'createtime'=>time(),
			]);
			Db::name('selfie_capture')->where('id',$cap['id'])->update([
				'face_id'=>$faceId,
				'gender'=>isset($best['gender'])?$best['gender']:'unknown',
				'age'=>isset($best['age'])?intval($best['age']):0,
				'age_group'=>isset($best['age_group'])?$best['age_group']:'young',
				'smile'=>isset($best['smile'])?floatval($best['smile']):0,
			]);
			$done++;
		}
		$remaining = Db::name('selfie_capture')
			->where('aid',aid)->where('bid',bid)->where('isdel',0)->where('face_id',0)->count();
		\app\common\System::plog('自拍重建人脸索引：本批成功'.$done.'失败'.$failed.'剩余'.$remaining);
		return json(['status'=>1,'msg'=>'本批完成','data'=>['done'=>$done,'failed'=>$failed,'remaining'=>$remaining]]);
	}

	/** 数值夹取 */
	private function _clamp($v,$min,$max){
		if($v < $min) return $min;
		if($v > $max) return $max;
		return $v;
	}
}
