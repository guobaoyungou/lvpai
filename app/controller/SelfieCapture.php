<?php
/**
 * 自拍功能 · 店员工作台（「创作 → 自拍工作台」）
 * ============================================================
 * 职责：WebRTC 摄像头帧分析（笑脸阈值自动抓拍 + 手动抓拍）、同人去重、
 *       抓拍落库（私有原图 + 公开水印预览 + 人脸特征索引）、
 *       顾客 H5 入口二维码、门店自拍选片地址二维码、门店推荐模板绑定管理；
 *       抓拍落库后按配置自动生成待售成片（门店选片相册，成本=商户Token）。
 * 入口：工作台 /SelfieCapture/index；门店专属地址 /SelfieCapture/index/md/{门店id}
 *       （需后台登录，登录回跳带 fromurl；账号门店权限 mdid 校验通过后自动绑定门店）
 * 数据表：ddwx_selfie_capture / ddwx_selfie_face / ddwx_selfie_bind
 *         ddwx_selfie_pick（选片成片，见 install/selfie_pick_tables.sql）
 * 依赖：photo\FaceClient（人脸 sidecar）、GD 水印（static/fonts/msyh.ttf）
 * 流程：前端每 detect_interval_ms 抓帧 → analyze（不落库，最大脸摘要+笑脸判定）
 *       → 达阈值/手动 → store（去重校验 → 私有原图+水印预览+特征索引）
 * 注意：capture.mid 存后台管理员 uid（运营溯源用，非 C 端会员）
 * 菜单：app/common/Menu.php「创作」分组 →「自拍工作台」
 * ============================================================
 */
namespace app\controller;
use think\facade\View;
use think\facade\Db;
use photo\FaceClient;

class SelfieCapture extends Common
{
	/**
	 * 工作台主页（左：摄像头工作区；右：顾客入口二维码+推荐模板）
	 */
	public function index(){
		$rs = $this->_ready();
		$set = ($rs['status'] == 1) ? $rs['set'] : null;
		$stores = [];
		if($set){
			$stores = Db::name('mendian')->where('aid',aid)->where('bid',bid)->where('status',1)->order('id')->column('name','id');
		}
		//专属工作台地址 /SelfieCapture/index/md/{门店id}：校验门店归属 + 账号门店权限，通过后自动绑定
		$md = intval(input('param.md'));
		$defaultmd = 0;
		if($md > 0){
			if(!$this->_checkStore($md)) return $this->_deny('门店不存在、已停用或不属于当前商户，无法进入该门店工作台。');
			if(!$this->_checkStoreAuth($md)) return $this->_deny('当前账号没有该门店的操作权限，无法进入该门店工作台。请联系管理员为该账号分配门店权限，或改用门店管理员账号登录。');
			$defaultmd = $md;
		}
		View::assign('set',$set);
		View::assign('stores',$stores);
		View::assign('closedmsg',$rs['status'] == 1 ? '' : $rs['msg']);
		View::assign('defaultmd',$defaultmd);
		View::assign('defaultname',($defaultmd && isset($stores[$defaultmd])) ? $stores[$defaultmd] : '');
		View::assign('workbase',PRE_URL.(string)url('index'));
		View::assign('h5base',PRE_URL.'/h5/selfie/index.html');
		View::assign('albumbase',PRE_URL.'/h5/selfie/album.html');
		return View::fetch();
	}

	/**
	 * 人脸服务探活（工作台状态灯，60s 轮询）
	 */
	public function faceping(){
		$rs = FaceClient::ping(aid);
		return json(['status'=>$rs['ok']?1:0,'msg'=>$rs['msg']]);
	}

	/**
	 * 帧分析（不落库）：返回最大脸摘要 + 笑脸达标判定
	 * 带宽考虑：不回传 embedding；bbox=[x,y,w,h]（前端 overlay 直接画框）
	 */
	public function analyze(){
		$rs = $this->_ready();
		if($rs['status'] != 1) return json(['status'=>0,'msg'=>$rs['msg']]);
		$set = $rs['set'];
		$b64 = (string)input('post.base64');
		if($b64 === '' || strlen($b64) > 8388608) return json(['status'=>0,'msg'=>'帧数据为空或超限']);
		$frs = FaceClient::analyze(aid,$b64);
		if(!$frs['ok']) return json(['status'=>0,'msg'=>'人脸服务暂不可用，自动抓拍暂停（可手动抓拍）']);
		if(!count($frs['faces'])) return json(['status'=>1,'face'=>null,'smile_ok'=>0]);
		$face = $this->_bestFace($frs['faces']);
		return json([
			'status'=>1,
			'face'=>[
				'bbox'=>$face['bbox'], 'score'=>$face['score'],
				'gender'=>$face['gender'], 'age'=>intval($face['age']),
				'age_group'=>$face['age_group'], 'smile'=>floatval($face['smile']),
			],
			'smile_ok' => (floatval($face['smile']) >= floatval($set['smile_threshold'])) ? 1 : 0,
		]);
	}

	/**
	 * 抓拍落库（笑脸触发/店员手动）
	 * 链路：魔数+分辨率校验 → 人脸分析（fail-closed）→ 同人去重（近60分钟余弦）
	 *       → 私有原图（重编码JPEG92）+ 公开水印预览 → capture/face 双表落库
	 */
	public function store(){
		$rs = $this->_ready();
		if($rs['status'] != 1) return json(['status'=>0,'msg'=>$rs['msg']]);
		$set = $rs['set'];
		$md = intval(input('post.md'));
		if(!$this->_checkStore($md)) return json(['status'=>0,'msg'=>'门店不存在或不可用']);
		if(!$this->_checkStoreAuth($md)) return json(['status'=>0,'msg'=>'当前账号没有该门店的操作权限']);
		$b64 = (string)input('post.base64');
		if($b64 === '' || strlen($b64) > 8388608) return json(['status'=>0,'msg'=>'图片数据为空或超限']);
		//解码（兼容 dataURL 前缀）+ 魔数校验（防伪装文件写盘）
		$payload = $b64;
		if(($p = strpos($payload,'base64,')) !== false) $payload = substr($payload,$p+7);
		$bin = base64_decode($payload,true);
		if($bin === false || strlen($bin) < 256) return json(['status'=>0,'msg'=>'图片解码失败']);
		$sz = @getimagesizefromstring($bin);
		if(!$sz || !in_array($sz[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG])) return json(['status'=>0,'msg'=>'仅支持 JPEG/PNG 图片']);
		if(min($sz[0],$sz[1]) < 512) return json(['status'=>0,'msg'=>'图片分辨率过低（最短边需≥512px）']);
		//人脸分析（服务不可用即失败返回，不留无人脸脏数据；恢复后可手动重拍）
		$frs = FaceClient::analyze(aid,base64_encode($bin));
		if(!$frs['ok']) return json(['status'=>0,'msg'=>'人脸服务暂不可用，本次抓拍未保存']);
		if(!count($frs['faces'])) return json(['status'=>0,'msg'=>'未检测到人脸，请正对镜头重试']);
		$face = $this->_bestFace($frs['faces']);
		//同人去重：近60分钟同门店特征索引，余弦≥dedup_cos 判同人（不入库）
		$cands = Db::name('selfie_face')->where('aid',aid)->where('md',$md)->where('isdel',0)
			->where('createtime','>',time()-3600)->order('id desc')->limit(50)->select()->toArray();
		if($cands){
			$pack = [];
			foreach($cands as $c){
				$emb = FaceClient::unpackEmb($c['emb']);
				if(count($emb) == 512) $pack[] = ['id'=>$c['id'],'emb'=>$emb];
			}
			if($pack){
				$mrs = FaceClient::match(aid,$face['embedding'],$pack);
				if($mrs['ok'] && count($mrs['hits']) && floatval($mrs['hits'][0]['score']) >= floatval($set['dedup_cos'])){
					\app\common\System::plog('自拍抓拍同人去重 门店'.$md.' 相似度'.round($mrs['hits'][0]['score'],3));
					return json(['status'=>1,'is_dup'=>1,'msg'=>'同人已于60分钟内抓拍，已自动去重']);
				}
			}
		}
		//落图：私有原图 + 公开水印预览
		$imgs = $this->_saveImages($bin,$set);
		if(isset($imgs['err'])) return json(['status'=>0,'msg'=>$imgs['err']]);
		//落库：capture 先行（face_id 回填）→ face 特征索引
		$capId = Db::name('selfie_capture')->insertGetId([
			'aid'=>aid,'bid'=>bid,'md'=>$md,'mid'=>uid,
			'scene'=>'store',
			'gender'=>$face['gender'],'age'=>intval($face['age']),'age_group'=>$face['age_group'],
			'smile'=>floatval($face['smile']),
			'face_json'=>json_encode(['bbox'=>$face['bbox'],'score'=>$face['score']]),
			'orig_path'=>$imgs['orig'],'wm_path'=>$imgs['wm'],
			'face_id'=>0,'isdel'=>0,'createtime'=>time(),
		]);
		$faceId = Db::name('selfie_face')->insertGetId([
			'aid'=>aid,'md'=>$md,'capture_id'=>$capId,
			'emb'=>FaceClient::packEmb($face['embedding']),
			'gender'=>$face['gender'],'age_group'=>$face['age_group'],
			'isdel'=>0,'createtime'=>time(),
		]);
		Db::name('selfie_capture')->where('id',$capId)->update(['face_id'=>$faceId]);
		\app\common\System::plog('自拍抓拍入库 id='.$capId.' 门店'.$md.' 笑脸'.round(floatval($face['smile']),2));
		// 门店选片相册：抓拍成功后按配置自动生成待售成片（独立链路，失败不阻断抓拍）
		$this->_createPickItems($capId, $md, $face['gender'], $set);
		return json(['status'=>1,'is_dup'=>0,'msg'=>'抓拍成功','data'=>[
			'id'=>$capId,'wm_url'=>$imgs['wm_url'],
			'gender'=>$face['gender'],'age_group'=>$face['age_group'],'smile'=>floatval($face['smile']),
		]]);
	}

	/**
	 * 推荐模板（工作台右侧墙 + H5 选片页同源逻辑）
	 * 优先级：门店绑定（gender_limit 适配，priority 大在前）> 上架 photo 模板兜底补齐至 8 个
	 */
	public function recTemplates(){
		$rs = $this->_ready();
		if($rs['status'] != 1) return json(['status'=>0,'msg'=>$rs['msg']]);
		$md = intval(input('post.md'));
		if(!$this->_checkStore($md)) return json(['status'=>0,'msg'=>'门店不存在或不可用']);
		if(!$this->_checkStoreAuth($md)) return json(['status'=>0,'msg'=>'当前账号没有该门店的操作权限']);
		$gender = (string)input('post.gender');
		if(!in_array($gender,['male','female'])) $gender = 'all';
		$tpls = [];
		//1) 门店绑定优先
		$bindIds = Db::name('selfie_bind')->where('aid',aid)->where('md',$md)
			->where('gender_limit','in',['all',$gender])
			->order('priority desc,id asc')->column('template_id');
		if($bindIds){
			$rows = Db::name('photo_template')->where('aid',aid)->where('status',1)->where('media_type','photo')
				->where('id','in',$bindIds)
				->field('id,name,cover,price,point_price,charge_mode')->select()->toArray();
			$map = [];
			foreach($rows as $r){ $r['cover_url'] = $r['cover'] ? PRE_URL.'/'.$r['cover'] : ''; $map[$r['id']] = $r; }
			foreach($bindIds as $tid) if(isset($map[$tid])) $tpls[] = $map[$tid];
		}
		//2) 兜底补齐：全量上架 photo 模板（sort desc）
		if(count($tpls) < 8){
			$exclude = array_map('intval',array_column($tpls,'id'));
			$q = Db::name('photo_template')->where('aid',aid)->where('status',1)->where('media_type','photo');
			if($exclude) $q->where('id','not in',$exclude);
			$more = $q->order('sort desc,id desc')
				->field('id,name,cover,price,point_price,charge_mode')
				->limit(8 - count($tpls))->select()->toArray();
			foreach($more as $r){ $r['cover_url'] = $r['cover'] ? PRE_URL.'/'.$r['cover'] : ''; $tpls[] = $r; }
		}
		return json(['status'=>1,'data'=>$tpls]);
	}

	/**
	 * 门店绑定列表（工作台 openmax 弹窗页，layui table 数据源）
	 */
	public function bindlist(){
		$md = intval(input('param.md'));
		if(!$this->_checkStore($md)) return json(['status'=>0,'msg'=>'门店不存在或不可用']);
		if(request()->isAjax()){
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['md','=',$md];
			$count = Db::name('selfie_bind')->where($where)->count();
			$list = Db::name('selfie_bind')->where($where)->order('priority desc,id asc')
				->page(input('param.page/d',1),input('param.limit/d',20))->select()->toArray();
			//模板信息内存拼装（PhotoOrder 同范式，避免 join 前缀坑）
			$tids = array_values(array_unique(array_filter(array_column($list,'template_id'))));
			$tpls = $tids ? Db::name('photo_template')->where('id','in',$tids)->column('name,price,charge_mode,point_price','id') : [];
			foreach($list as &$v){
				$t = isset($tpls[$v['template_id']]) ? $tpls[$v['template_id']] : null;
				$v['template_name'] = $t ? $t['name'] : ('tid:'.$v['template_id'].'（模板已删除）');
				$v['price_text'] = $t ? ($t['charge_mode'] == 'point' ? $t['point_price'].'点' : ($t['price'] > 0 ? '¥'.$t['price'] : '免费')) : '—';
				$v['gender_text'] = $v['gender_limit'] == 'all' ? '全部顾客' : ($v['gender_limit'] == 'male' ? '仅男性' : '仅女性');
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list]);
		}
		View::assign('md',$md);
		return View::fetch('bindlist');
	}

	/**
	 * 绑定保存（uk_bind 幂等：同门店同模板存在即更新）
	 */
	public function bindsave(){
		$md = intval(input('param.md'));
		if(!$this->_checkStore($md)) return json(['status'=>0,'msg'=>'门店不存在或不可用']);
		if(request()->isPost()){
			$info = input('post.info/a');
			if(!is_array($info)) return json(['status'=>0,'msg'=>'参数错误']);
			$templateId = intval($info['template_id']);
			//模板校验：上架 + 照片类型（P1 不支持视频模板）
			$tpl = Db::name('photo_template')->where('aid',aid)->where('id',$templateId)
				->where('status',1)->where('media_type','photo')->find();
			if(!$tpl) return json(['status'=>0,'msg'=>'模板不存在或不可用（自拍仅支持照片类型模板）']);
			$genderLimit = in_array($info['gender_limit'],['all','male','female']) ? $info['gender_limit'] : 'all';
			$priority = intval($this->_clamp($info['priority'],0,9999));
			$ex = Db::name('selfie_bind')->where('aid',aid)->where('md',$md)->where('template_id',$templateId)->find();
			if($ex){
				Db::name('selfie_bind')->where('id',$ex['id'])
					->update(['gender_limit'=>$genderLimit,'priority'=>$priority]);
			}else{
				Db::name('selfie_bind')->insert([
					'aid'=>aid,'bid'=>bid,'md'=>$md,'template_id'=>$templateId,
					'gender_limit'=>$genderLimit,'priority'=>$priority,'createtime'=>time(),
				]);
			}
			\app\common\System::plog('自拍门店绑定保存 门店'.$md.' 模板'.$templateId);
			return json(['status'=>1,'msg'=>'保存成功']);
		}
		$tplOptions = Db::name('photo_template')->where('aid',aid)->where('status',1)->where('media_type','photo')
			->order('sort desc,id desc')->field('id,name,price,charge_mode,point_price')->select()->toArray();
		View::assign('md',$md);
		View::assign('tplOptions',$tplOptions);
		return View::fetch('bindsave');
	}

	/**
	 * 绑定删除
	 */
	public function binddel(){
		$id = intval(input('post.id'));
		$md = intval(input('post.md'));
		Db::name('selfie_bind')->where('aid',aid)->where('bid',bid)->where('md',$md)->where('id',$id)->delete();
		\app\common\System::plog('自拍门店绑定删除 id='.$id);
		return json(['status'=>1,'msg'=>'已删除']);
	}

	// ================================================================
	// 内部方法
	// ================================================================

	/** 模块就绪检查（灰度开关 + 启用状态） */
	private function _ready(){
		if(!getcustom('selfie_module')) return ['status'=>0,'msg'=>'自拍功能未开启'];
		$set = Db::name('selfie_set')->where('aid',aid)->find();
		if(!$set || intval($set['status']) != 1) return ['status'=>0,'msg'=>'自拍功能未启用，请先在「创作 → 自拍设置」中开启'];
		return ['status'=>1,'set'=>$set];
	}

	/** 门店归属校验（aid+bid 双隔离） */
	private function _checkStore($md){
		return Db::name('mendian')->where('aid',aid)->where('bid',bid)->where('id',$md)->where('status',1)->find();
	}

	/** 账号门店权限：mdid=0 不限门店；mdid>0 仅限该门店（用户组配置优先，Common 已合并） */
	private function _checkStoreAuth($md){
		$limit = intval($this->mdid);
		return $limit <= 0 || $limit === intval($md);
	}

	/** 专属地址准入失败页：明确提示，不进入抓拍界面 */
	private function _deny($msg){
		View::assign('msg',$msg);
		View::assign('loginname',(string)session('ADMIN_NAME'));
		View::assign('reqmd',intval(input('param.md')));
		return View::fetch('denied');
	}

	/** bbox 面积最大脸 */
	private function _bestFace($faces){
		$best = null; $bestArea = 0;
		foreach($faces as $f){
			$area = floatval($f['bbox'][2]) * floatval($f['bbox'][3]);
			if($area > $bestArea){ $bestArea = $area; $best = $f; }
		}
		return $best;
	}

	/**
	 * 门店选片相册：抓拍落库后自动建片并异步生成（先生成后付款模式）
	 * 取门店绑定优先（性别适配）的 money 计价模板前 N 个（不足补全量上架），
	 * 每模板一张成片：price=顾客选购价，point_cost=模板 point_price（商户承担的生成成本）；
	 * 异步触发 ApiSelfieWebhook/executePick（扣商户 Token 后调引擎），失败不阻断抓拍主流程。
	 */
	private function _createPickItems($capId, $md, $gender, $set){
		try{
			if(empty($set['album_on'])) return; // 相册开关关闭：不建片
			$genCount = intval($this->_clamp(isset($set['album_gen_count']) ? $set['album_gen_count'] : 3, 1, 9));
			// 1) 门店绑定优先（gender_limit 适配抓拍性别，priority 大在前）
			$bindIds = Db::name('selfie_bind')->where('aid',aid)->where('md',$md)
				->where('gender_limit','in',['all',$gender])
				->order('priority desc,id asc')->column('template_id');
			$tpls = [];
			if($bindIds){
				$rows = Db::name('photo_template')->where('aid',aid)->where('status',1)->where('media_type','photo')
					->where('id','in',$bindIds)
					->where('price','>',0)->where('workflow_id','<>','')
					->field('id,name,price,point_price,workflow_id,params_map')->select()->toArray();
				$map = [];
				foreach($rows as $r) $map[$r['id']] = $r;
				foreach($bindIds as $tid) if(isset($map[$tid])) $tpls[] = $map[$tid];
			}
			// 2) 不足补齐：全量上架 money 模板（sort desc）
			if(count($tpls) < $genCount){
				$exclude = array_map('intval',array_column($tpls,'id'));
				$q = Db::name('photo_template')->where('aid',aid)->where('status',1)->where('media_type','photo')
					->where('price','>',0)->where('workflow_id','<>','');
				if($exclude) $q->where('id','not in',$exclude);
				$more = $q->order('sort desc,id desc')
					->field('id,name,price,point_price,workflow_id,params_map')
					->limit($genCount - count($tpls))->select()->toArray();
				foreach($more as $r) $tpls[] = $r;
			}
			if(!count($tpls)) return; // 无可用金额模板
			$tpls = array_slice($tpls, 0, $genCount);
			$now = time();
			$pickIds = [];
			foreach($tpls as $t){
				$pickNum = 'PK'.date('ymdHis').rand(10000,99999);
				$pickId = Db::name('selfie_pick')->insertGetId([
					'aid'=>aid,'bid'=>bid,'md'=>$md,'capture_id'=>$capId,
					'template_id'=>intval($t['id']),'template_name'=>$t['name'],
					'workflow_id'=>$t['workflow_id'],'params'=>(string)$t['params_map'],
					'picknum'=>$pickNum,'price'=>floatval($t['price']),
					'point_cost'=>intval($t['point_price']),
					'status'=>0,'privacy_version'=>(string)$set['privacy_version'],
					'isdel'=>0,'createtime'=>$now,
				]);
				if($pickId) $pickIds[] = $pickId;
			}
			// 3) 逐张异步触发（非阻塞 fsockopen，账目/状态机由 executePick 闭环）
			foreach($pickIds as $pickId){
				\app\controller\ApiSelfieWebhook::triggerPickGen(aid, $pickId);
			}
			\app\common\System::plog('选片成片已建片 capture='.$capId.' 门店'.$md.' 数量'.count($pickIds));
		}catch(\Throwable $e){
			// 建片失败不阻断抓拍主流程（相册侧下次抓拍重建；日志留痕排查）
			writeLog('selfie createPickItems fail: '.$e->getMessage().' @'.$e->getFile().':'.$e->getLine(), 'selfie');
		}
	}

	/**
	 * 双轨落图：私有原图（重编码 JPEG，剥离附加数据）+ 公开水印预览（短边≤720）
	 * @return array ['orig'=>相对路径,'wm'=>相对路径,'wm_url'=>完整URL] | ['err'=>信息]
	 */
	private function _saveImages($bin,$set){
		$im = @imagecreatefromstring($bin);
		if(!$im) return ['err'=>'图片解析失败'];
		$w = imagesx($im); $h = imagesy($im);
		$ym = date('Ym');
		$base = strtoupper(md5(uniqid('',true)));
		//1) 私有原图：upload/selfie_private/{aid}/cap/{Ym}/（nginx deny 直读）
		$dir = ROOT_PATH.'upload/selfie_private/'.aid.'/cap/'.$ym;
		if(!is_dir($dir) && !@mkdir($dir,0755,true)) return ['err'=>'私有目录创建失败'];
		$origRel = 'upload/selfie_private/'.aid.'/cap/'.$ym.'/'.$base.'.jpg';
		if(!imagejpeg($im,ROOT_PATH.$origRel,92)){
			@unlink(ROOT_PATH.$origRel);
			return ['err'=>'原图保存失败'];
		}
		//2) 公开水印预览：upload/{aid}/selfie/{Ym}/
		$dw = $w; $dh = $h;
		$short = min($w,$h);
		if($short > 720){
			$scale = 720 / $short;
			$dw = max(1,intval($w * $scale));
			$dh = max(1,intval($h * $scale));
		}
		$wm = imagecreatetruecolor($dw,$dh);
		if(!$wm){
			imagedestroy($im);
			@unlink(ROOT_PATH.$origRel);
			return ['err'=>'预览图创建失败'];
		}
		imagecopyresampled($wm,$im,0,0,0,0,$dw,$dh,$w,$h);
		imagedestroy($im);
		if(!empty($set['water_on'])) $this->_drawWatermark($wm,$dw,$dh,$set['water_text'], aid);
		$pubDir = ROOT_PATH.'upload/'.aid.'/selfie/'.$ym;
		if(!is_dir($pubDir) && !@mkdir($pubDir,0755,true)){
			imagedestroy($wm);
			@unlink(ROOT_PATH.$origRel);
			return ['err'=>'预览目录创建失败'];
		}
		$wmRel = 'upload/'.aid.'/selfie/'.$ym.'/'.$base.'_wm.jpg';
		if(!imagejpeg($wm,ROOT_PATH.$wmRel,85)){
			imagedestroy($wm);
			@unlink(ROOT_PATH.$origRel);
			@unlink(ROOT_PATH.$wmRel);
			return ['err'=>'预览图保存失败'];
		}
		imagedestroy($wm);
		return ['orig'=>$origRel,'wm'=>$wmRel,'wm_url'=>PRE_URL.'/'.$wmRel];
	}

	/** 右下角半透明品牌紫（#8B7BC7）底条 + 白字水印（msyh.ttf） */
	private function _drawWatermark($im,$dw,$dh,$text,$aid=0){
		$text = ($text !== '' && $text !== null) ? $text : brandName($aid) . ' · AI生成预览'; // 默认水印取后台商家名称
		$pad = 10;
		$font = ROOT_PATH.'static/fonts/msyh.ttf';
		if(is_readable($font)){
			$fs = max(13,intval($dw / 56));
			$box = imagettfbbox($fs,0,$font,$text);
			$tw = abs($box[4] - $box[0]);
			$th = abs($box[5] - $box[1]);
			$pad = max(8,intval($fs * 0.7));
			imagealphablending($im,true);
			$bg = imagecolorallocatealpha($im,0x8B,0x7B,0xC7,72);
			$x1 = max(0,$dw - $tw - $pad * 3);
			$y1 = max(0,$dh - $th - $pad * 2);
			imagefilledrectangle($im,$x1,$y1,$dw,$dh,$bg);
			$fg = imagecolorallocate($im,255,255,255);
			imagettftext($im,$fs,0,$x1 + $pad,$dh - $pad,$fg,$font,$text);
		}else{
			//字体缺失兜底（部署异常，白字黑底简易水印）
			$tw = imagefontwidth(4) * strlen($text);
			imagefilledrectangle($im,$dw - $tw - 16,$dh - 24,$dw,$dh,imagecolorallocate($im,0,0,0));
			imagestring($im,4,$dw - $tw - 8,$dh - 20,$text,imagecolorallocate($im,255,255,255));
		}
	}

	/** 数值夹取 */
	private function _clamp($v,$min,$max){
		$v = floatval($v);
		if($v < $min) return $min;
		if($v > $max) return $max;
		return $v;
	}
}
