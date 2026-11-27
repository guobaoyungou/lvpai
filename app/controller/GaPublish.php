<?php
/**
 * 获客 · 发布任务
 * ============================================================
 * 本期只做「任务台账 + 就绪包 + 人工回执」，不调用任何平台接口：
 *   L1 公众号官方 API / L2 资质待定 —— 创建入口直接拦截，避免用户以为已经排队；
 *   L3 半自动就绪包 —— 产出可复制的标题/摘要/正文/图片/话题，人工搬运到平台；
 *   L4 人工       —— 同上，只是没有既定平台规格，按通用流程操作。
 *
 * 状态取值按本期业务契约（0待发布/1发布中/2成功/3失败/4已取消），
 * 以本控制器与前端为准；ga_tables.sql 里旧注释不是本期口径。
 *
 * 幂等：idempotency_key 带 aid/bid 命名空间，同租户同内容同账号同计划时间
 * 只会有一条任务；重试按钮只重置已失败任务，不会再插一条新任务。
 *
 * 数据表：ddwx_ga_publish_task / ddwx_ga_publish_log / ddwx_ga_content / ddwx_ga_account / ddwx_ga_asset
 * 视图：app/view/ga_publish/{index,edit,pack}.html
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class GaPublish extends GaBase
{
	//发布任务状态（业务契约，不得扩展取值）
	public static $statusMap = [
		0 => '待发布',
		1 => '发布中',
		2 => '成功',
		3 => '失败',
		4 => '已取消',
	];

	//发布模式：L1/L2 本期只做拦截与说明，不提供任何真实调用
	public static $modeMap = [
		'L1' => 'L1 官方API',
		'L2' => 'L2 资质待定',
		'L3' => 'L3 半自动就绪包',
		'L4' => 'L4 人工',
	];

	//发布日志动作中文化：留档的是机器值，界面要给运营看得懂的中文
	public static $logActionMap = [
		'submit' => '提交',
		'poll' => '轮询',
		'callback' => '回调',
		'manual' => '人工',
		'manual_publish' => '人工标记发布',
		'retry' => '重试',
		'cancel' => '取消',
		'revive' => '重置复活',
	];

	/**
	 * 列表（layui table 数据源）
	 */
	public function index(){
		if(request()->isAjax()){
			$where = [];
			$where[] = ['t.aid','=',aid];
			$where[] = ['t.bid','=',bid];
			//status 允许为 0（待发布），不能用 if($v) 判断
			$status = input('param.status');
			if($status !== null && $status !== '') $where[] = ['t.status','=',intval($status)];
			$platform = (string)input('param.platform');
			if($platform !== '' && isset(GaAccount::$platformMap[$platform])) $where[] = ['t.platform','=',$platform];

			//联查内容标题与账号名：任务表只存 id，列表逐行再查会变成 N+1
			$count = Db::name('ga_publish_task')->alias('t')
				->leftJoin('ga_content c','t.content_id = c.id AND c.aid = t.aid AND c.bid = t.bid')
				->leftJoin('ga_account a','t.account_id = a.id AND a.aid = t.aid AND a.bid = t.bid')
				->where($where)->count();
			$datalist = Db::name('ga_publish_task')->alias('t')
				->leftJoin('ga_content c','t.content_id = c.id AND c.aid = t.aid AND c.bid = t.bid')
				->leftJoin('ga_account a','t.account_id = a.id AND a.aid = t.aid AND a.bid = t.bid')
				->where($where)
				->field('t.id,t.content_id,t.account_id,t.platform,t.publish_mode,t.status,t.scheduled_time,t.publish_time,t.retry_count,t.last_error,t.receipt_id,t.create_time,t.update_time,c.title as content_title,a.account_name as account_name')
				->order('t.id desc')
				->page(input('param.page/d',1),input('param.limit/d',20))
				->select()->toArray();

			foreach($datalist as &$v){
				$sid = intval($v['status']);
				$v['status_text'] = isset(self::$statusMap[$sid]) ? self::$statusMap[$sid] : '未知';
				//字典兜底直接输出库内原值，必须转义，否则平台/模式字段可被写入恶意脚本
				$v['mode_text'] = isset(self::$modeMap[$v['publish_mode']]) ? self::$modeMap[$v['publish_mode']] : htmlspecialchars((string)$v['publish_mode'],ENT_QUOTES,'UTF-8');
				$v['platform_text'] = isset(GaAccount::$platformMap[$v['platform']]) ? GaAccount::$platformMap[$v['platform']] : ($v['platform'] !== '' ? htmlspecialchars((string)$v['platform'],ENT_QUOTES,'UTF-8') : '未指定');
				$v['scheduled_time_text'] = intval($v['scheduled_time']) > 0 ? date('Y-m-d H:i',$v['scheduled_time']) : '立即';
				$v['publish_time_text'] = intval($v['publish_time']) > 0 ? date('Y-m-d H:i',$v['publish_time']) : '';
				//列表直接拼 HTML/属性，统一转义，账号名与标题都来自后台输入
				$v['content_title'] = htmlspecialchars((string)(isset($v['content_title']) ? $v['content_title'] : ''),ENT_QUOTES,'UTF-8');
				$v['account_name'] = htmlspecialchars((string)(isset($v['account_name']) ? $v['account_name'] : ''),ENT_QUOTES,'UTF-8');
				$v['receipt_text'] = htmlspecialchars((string)$v['receipt_id'],ENT_QUOTES,'UTF-8');
				$v['last_error'] = htmlspecialchars((string)$v['last_error'],ENT_QUOTES,'UTF-8');
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
		}
		View::assign('statusMap',self::$statusMap);
		View::assign('platformMap',GaAccount::$platformMap);
		return View::fetch();
	}

	/**
	 * 新建任务（只列出已通过审批的内容与本租户账号）
	 */
	public function edit(){
		$contentList = [];
		try{
			$contentList = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('status',2)
				->field('id,title,content_type')->order('id desc')->limit(300)->select()->toArray();
		}catch(\Throwable $e){
			$contentList = [];
		}
		foreach($contentList as &$c){
			$typeText = isset(GaContent::$typeMap[$c['content_type']]) ? GaContent::$typeMap[$c['content_type']] : $c['content_type'];
			$c['option_text'] = '#'.$c['id'].' '.htmlspecialchars((string)$c['title'],ENT_QUOTES,'UTF-8').'（'.$typeText.'）';
		}
		unset($c);

		$accountList = [];
		try{
			$accountList = Db::name('ga_account')->where('aid',aid)->where('bid',bid)
				->field('id,platform,account_name,auth_status')->order('id desc')->limit(300)->select()->toArray();
		}catch(\Throwable $e){
			$accountList = [];
		}
		foreach($accountList as &$a){
			$platformText = isset(GaAccount::$platformMap[$a['platform']]) ? GaAccount::$platformMap[$a['platform']] : htmlspecialchars((string)$a['platform'],ENT_QUOTES,'UTF-8');
			$authText = isset(GaAccount::$authMap[intval($a['auth_status'])]) ? GaAccount::$authMap[intval($a['auth_status'])] : '未授权';
			$a['option_text'] = $platformText.' · '.htmlspecialchars((string)$a['account_name'],ENT_QUOTES,'UTF-8').'（'.$authText.'）';
		}
		unset($a);

		View::assign('contentList',$contentList);
		View::assign('accountList',$accountList);
		View::assign('modeMap',self::$modeMap);
		return View::fetch();
	}

	/**
	 * 保存新任务
	 * 幂等键规则：ga.{aid}.{bid}.{content_id}.{account_id}.{md5(aid|bid|content_id|account_id|scheduled_time) 前16位}
	 * 长度：3 + 10 + 1 + 10 + 1 + 10 + 1 + 10 + 1 + 16 = 63，int(11) 上限内不会超过 64。
	 */
	public function save(){
		//写动作统一过发布总闸：开关关闭时创建不得落库，否则运营会误以为分发已生效
		$setting = $this->gaSetting();
		if(intval($setting['publish_enabled']) !== 1){
			return json(['status'=>0,'msg'=>'发布开关未开启，请先在模块设置中开启']);
		}
		$contentId = intval(input('post.content_id/d',0));
		$accountId = intval(input('post.account_id/d',0));
		$mode = (string)input('post.publish_mode');
		$scheduledTime = 0;
		$scheduledRaw = trim((string)input('post.scheduled_time'));
		if($scheduledRaw !== ''){
			$ts = strtotime($scheduledRaw);
			if($ts === false) return json(['status'=>0,'msg'=>'计划时间格式不正确，请重新选择']);
			$scheduledTime = intval($ts);
		}
		if($contentId <= 0) return json(['status'=>0,'msg'=>'请选择要发布的内容']);
		if($accountId <= 0) return json(['status'=>0,'msg'=>'请选择发布账号']);
		if(!isset(self::$modeMap[$mode])) return json(['status'=>0,'msg'=>'发布模式不在支持范围内']);

		//内容必须仍处于「已通过」：草稿/待审/驳回/已发布都不该生成发布任务
		$content = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',$contentId)->find();
		if(!$content) return json(['status'=>0,'msg'=>'内容不存在或无权使用']);
		if(intval($content['status']) !== 2){
			$statusText = isset(GaContent::$statusMap[intval($content['status'])]) ? GaContent::$statusMap[intval($content['status'])] : '未知';
			return json(['status'=>0,'msg'=>'只能选择「已通过」审批的内容，当前状态：'.$statusText]);
		}
		//账号必须属于当前 aid + bid：只传 id 不能跨租户借用别人的账号
		$account = Db::name('ga_account')->where('aid',aid)->where('bid',bid)->where('id',$accountId)->find();
		if(!$account) return json(['status'=>0,'msg'=>'账号不存在或无权使用']);

		//L1/L2 明确拦截：现在没有任何真实调用链，建了任务只会得到虚假的「待发布」
		if($mode === 'L1' || $mode === 'L2'){
			return json(['status'=>0,'msg'=>'公众号官方接口尚未接入，请先使用 L3 就绪包流转']);
		}

		$seed = aid.'|'.bid.'|'.$contentId.'|'.$accountId.'|'.$scheduledTime;
		$idempotencyKey = 'ga.'.aid.'.'.bid.'.'.$contentId.'.'.$accountId.'.'.substr(md5($seed),0,16);

		//先查后写：重复提交（如双击、浏览器重放）直接回到原任务，不产生第二条台账
		try{
			$exists = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('idempotency_key',$idempotencyKey)->find();
		}catch(\Throwable $e){
			return json(['status'=>0,'msg'=>'创建失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		if($exists){
			//幂等键不能永久占用：失败/取消的任务要能原地复活，否则用户只能靠改计划时间绕开
			return $this->gaReuseExisting($exists,$scheduledTime,$idempotencyKey);
		}

		$now = time();
		try{
			$newId = Db::name('ga_publish_task')->insertGetId([
				'aid' => aid,
				'bid' => bid,
				'content_id' => $contentId,
				'account_id' => $accountId,
				'platform' => (string)$account['platform'],
				'publish_mode' => $mode,
				'status' => 0,
				'idempotency_key' => $idempotencyKey,
				'scheduled_time' => $scheduledTime,
				'publish_time' => 0,
				'retry_count' => 0,
				'last_error' => '',
				'receipt_id' => '',
				'create_time' => $now,
				'update_time' => $now,
			]);
		}catch(\Throwable $e){
			//并发提交时唯一索引会先报错，回查一次即可走正常幂等返回，而不是把用户吓一跳
			try{
				$dup = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('idempotency_key',$idempotencyKey)->find();
			}catch(\Throwable $e2){
				$dup = null;
			}
			if($dup) return $this->gaReuseExisting($dup,$scheduledTime,$idempotencyKey);
			writeLog('GA publish task create failed: '.$e->getMessage(),'ga_publish');
			return json(['status'=>0,'msg'=>'创建失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}

		\app\common\System::plog('添加获客发布任务'.$newId.'（内容'.$contentId.'）');
		$this->gaAudit('publish_task',$newId,'create',[
			'content_id' => $contentId,
			'account_id' => $accountId,
			'publish_mode' => $mode,
			'scheduled_time' => $scheduledTime,
			'idempotency_key' => $idempotencyKey,
		]);
		return json(['status'=>1,'msg'=>'任务已创建','id'=>$newId,'url'=>(string)url('index')]);
	}

	/**
	 * 幂等命中处理
	 * 0待发布 / 1发布中 / 2成功：任务仍在流转或已完成，原样返回，不重复建账；
	 * 3失败 / 4已取消：原地复活为待发布并刷新计划时间，否则幂等键永久占用，
	 * 用户只能靠改计划时间绕开，反而更不可控。
	 * @param array $task 命中幂等键的任务行
	 * @param int $scheduledTime 本次提交的计划时间
	 * @param string $idempotencyKey 幂等键
	 * @return \think\response\Json
	 */
	private function gaReuseExisting($task,$scheduledTime,$idempotencyKey){
		$id = intval($task['id']);
		$fromStatus = intval($task['status']);
		if($fromStatus !== 3 && $fromStatus !== 4){
			//未知状态也按原样返回：不替脏数据猜业务语义
			return json(['status'=>1,'msg'=>'相同内容、账号与计划时间的任务已存在，未重复创建','id'=>$id]);
		}
		try{
			Db::startTrans();
			$now = time();
			//status 条件兼作乐观锁：复活期间若已被 retry/取消改走，不覆盖别人的结果
			$rows = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('id',$id)
				->where('status','in',[3,4])
				->update([
					'status' => 0,
					'retry_count' => Db::raw('retry_count+1'),
					'last_error' => '',
					'scheduled_time' => $scheduledTime,
					'update_time' => $now,
				]);
			if($rows === 0){
				Db::rollback();
				return json(['status'=>0,'msg'=>'该任务刚被他人处理，请刷新后重试']);
			}
			Db::name('ga_publish_log')->insert([
				'aid' => aid,
				'task_id' => $id,
				'action' => 'revive',
				'result' => 1,
				'error_code' => '',
				'error_msg' => '',
				'raw_json' => json_encode(['from_status'=>$fromStatus,'scheduled_time'=>$scheduledTime,'idempotency_key'=>$idempotencyKey],JSON_UNESCAPED_UNICODE),
				'create_time' => $now,
			]);
			$this->gaAudit('publish_task',$id,'revive',[
				'from_status' => $fromStatus,
				'scheduled_time' => $scheduledTime,
				'retry_count' => intval($task['retry_count']) + 1,
			]);
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA publish task revive failed: '.$e->getMessage(),'ga_publish');
			return json(['status'=>0,'msg'=>'创建失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客发布任务重置复活'.$id);
		return json(['status'=>1,'msg'=>'原任务已失败或已取消，已重置为待发布并更新计划时间','id'=>$id]);
	}

	/**
	 * 就绪包：把内容渲染成可搬运的成品，并展示发布日志
	 */
	public function pack(){
		$id = intval(input('param.id/d',0));
		if($id <= 0) $this->gaMissing('缺少任务 ID，请从发布任务列表进入。');
		$task = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$task) $this->gaMissing('该发布任务不存在，或不属于当前商户（可能已被删除）。');

		$content = null;
		if(intval($task['content_id']) > 0){
			$content = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',intval($task['content_id']))->find();
		}
		$account = null;
		if(intval($task['account_id']) > 0){
			$account = Db::name('ga_account')->where('aid',aid)->where('bid',bid)->where('id',intval($task['account_id']))->find();
		}

		$task['status_text'] = isset(self::$statusMap[intval($task['status'])]) ? self::$statusMap[intval($task['status'])] : '未知';
		$task['mode_text'] = isset(self::$modeMap[$task['publish_mode']]) ? self::$modeMap[$task['publish_mode']] : htmlspecialchars((string)$task['publish_mode'],ENT_QUOTES,'UTF-8');
		$task['platform_text'] = isset(GaAccount::$platformMap[$task['platform']]) ? GaAccount::$platformMap[$task['platform']] : ($task['platform'] !== '' ? htmlspecialchars((string)$task['platform'],ENT_QUOTES,'UTF-8') : '未指定');
		$task['scheduled_text'] = intval($task['scheduled_time']) > 0 ? date('Y-m-d H:i',$task['scheduled_time']) : '立即';
		$task['publish_time_text'] = intval($task['publish_time']) > 0 ? date('Y-m-d H:i',$task['publish_time']) : '';
		$task['receipt_text'] = htmlspecialchars((string)$task['receipt_id'],ENT_QUOTES,'UTF-8');

		$title = '';
		$summary = '';
		$bodyText = '';
		$tags = [];
		if($content){
			$title = htmlspecialchars((string)$content['title'],ENT_QUOTES,'UTF-8');
			$summary = htmlspecialchars((string)$content['summary'],ENT_QUOTES,'UTF-8');
			//正文转纯文本后再转义：后台允许存 HTML/Markdown，平台编辑器只认纯文本
			$bodyText = htmlspecialchars($this->gaBodyText($content['body']),ENT_QUOTES,'UTF-8');
			$tags = $this->gaTags($content['meta_json']);
		}

		View::assign('task',$task);
		View::assign('accountName',htmlspecialchars((string)($account ? $account['account_name'] : ''),ENT_QUOTES,'UTF-8'));
		View::assign('contentMissing',!$content);
		View::assign('title',$title);
		View::assign('summary',$summary);
		View::assign('bodyText',$bodyText);
		//标签同样来自用户可编辑的 meta_json：展示用转义副本，复制行用原始值再整体转义
		$tagHtml = [];
		foreach($tags as $tag) $tagHtml[] = htmlspecialchars($tag,ENT_QUOTES,'UTF-8');
		View::assign('tags',$tagHtml);
		View::assign('tagsLine',$this->gaTagsLine($tags));
		View::assign('assets',$this->gaAssets($content ? intval($content['id']) : 0));
		View::assign('guide',$this->gaGuide((string)$task['platform']));
		View::assign('canMark',in_array(intval($task['status']), [0,1], true));
		View::assign('logs',$this->gaLogs($id));
		return View::fetch();
	}

	/**
	 * 标记已发布：人工搬运完成后回填回执
	 * 任务 → 成功(2)，内容 → 已发布(4)，两处必须同事务，否则会出现「任务成功但内容还能再发一次」
	 */
	public function manualpublish(){
		//人工回填也是写动作：开关关闭时不允许绕过限制“事后补发”
		$setting = $this->gaSetting();
		if(intval($setting['publish_enabled']) !== 1){
			return json(['status'=>0,'msg'=>'发布开关未开启，请先在模块设置中开启']);
		}
		$id = intval(input('post.id/d',0));
		if($id <= 0) return json(['status'=>0,'msg'=>'参数错误']);
		$receipt = trim((string)input('post.receipt'));
		$receipt = mb_substr($receipt,0,191);

		$task = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$task) return json(['status'=>0,'msg'=>'任务不存在或无权操作']);
		$status = intval($task['status']);
		if($status !== 0 && $status !== 1){
			$statusText = isset(self::$statusMap[$status]) ? self::$statusMap[$status] : '未知';
			return json(['status'=>0,'msg'=>'当前状态（'.$statusText.'）不允许标记已发布']);
		}
		//每日上限只统计「今天成功」的任务：失败/取消不占额度，否则运营会被自己的重试卡住
		$limit = intval($setting['daily_publish_limit']);
		if($limit > 0){
			$todayStart = strtotime(date('Y-m-d'));
			try{
				$doneToday = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('status',2)
					->where('publish_time','>=',$todayStart)->where('publish_time','<',$todayStart + 86400)->count();
			}catch(\Throwable $e){
				$doneToday = 0;
			}
			if($doneToday >= $limit){
				return json(['status'=>0,'msg'=>'今日发布已达上限（'.$limit.' 条），可明天再发或调整模块设置中的每日上限']);
			}
		}

		try{
			Db::startTrans();
			$now = time();
			//status in (0,1) 作为乐观锁：两个人同时点，只会有一次真正生效
			$rows = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('id',$id)
				->where('status','in',[0,1])
				->update(['status'=>2,'publish_time'=>$now,'receipt_id'=>$receipt,'update_time'=>$now]);
			if($rows === 0){
				Db::rollback();
				return json(['status'=>0,'msg'=>'该任务已被处理，请刷新页面']);
			}
			if(intval($task['content_id']) > 0){
				//只能从「已通过(2)」推进到「已发布(4)」：不带前置条件时，
				//已驳回或已发布的内容会被抹成已发布，事后无法追责
				$cRows = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',intval($task['content_id']))
					->where('status',2)
					->update(['status'=>4,'update_time'=>$now]);
				if($cRows === 0){
					Db::rollback();
					return json(['status'=>0,'msg'=>'内容状态已变更，请刷新后重试']);
				}
			}
			Db::name('ga_publish_log')->insert([
				'aid' => aid,
				'task_id' => $id,
				'action' => 'manual_publish',
				'result' => 1,
				'error_code' => '',
				'error_msg' => '',
				'raw_json' => json_encode(['receipt'=>$receipt,'uid'=>uid],JSON_UNESCAPED_UNICODE),
				'create_time' => $now,
			]);
			$this->gaAudit('publish_task',$id,'manual_publish',[
				'content_id' => intval($task['content_id']),
				'receipt' => $receipt,
				'content_status' => 4,
			]);
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA manual publish failed: '.$e->getMessage(),'ga_publish');
			return json(['status'=>0,'msg'=>'操作失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客发布任务标记已发布'.$id);
		return json(['status'=>1,'msg'=>'已标记发布成功','url'=>(string)url('pack').'/id/'.$id]);
	}

	/**
	 * 重试：只允许失败任务；重置为待发布并清空上次错误，历史日志保留
	 */
	public function retry(){
		$setting = $this->gaSetting();
		if(intval($setting['publish_enabled']) !== 1){
			return json(['status'=>0,'msg'=>'发布开关未开启，请先在模块设置中开启']);
		}
		$id = intval(input('post.id/d',0));
		if($id <= 0) return json(['status'=>0,'msg'=>'参数错误']);
		$task = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$task) return json(['status'=>0,'msg'=>'任务不存在或无权操作']);
		if(intval($task['status']) !== 3) return json(['status'=>0,'msg'=>'只有「失败」的任务可以重试']);

		$oldRetry = intval($task['retry_count']);
		try{
			Db::startTrans();
			$now = time();
			$rows = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('id',$id)->where('status',3)
				->update(['status'=>0,'retry_count'=>Db::raw('retry_count+1'),'last_error'=>'','update_time'=>$now]);
			if($rows === 0){
				Db::rollback();
				return json(['status'=>0,'msg'=>'该任务已被处理，请刷新列表']);
			}
			Db::name('ga_publish_log')->insert([
				'aid' => aid,
				'task_id' => $id,
				'action' => 'retry',
				'result' => 1,
				'error_code' => '',
				'error_msg' => '',
				'raw_json' => json_encode(['from_status'=>3,'retry_count'=>$oldRetry + 1],JSON_UNESCAPED_UNICODE),
				'create_time' => $now,
			]);
			$this->gaAudit('publish_task',$id,'retry',['from_status'=>3,'retry_count'=>$oldRetry + 1]);
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA publish retry failed: '.$e->getMessage(),'ga_publish');
			return json(['status'=>0,'msg'=>'操作失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客发布任务重试'.$id);
		return json(['status'=>1,'msg'=>'已重置为待发布']);
	}

	/**
	 * 取消：仅待发布/失败可取消；成功与发布中的任务不允许取消，避免回执与状态对不上
	 */
	public function cancel(){
		$setting = $this->gaSetting();
		if(intval($setting['publish_enabled']) !== 1){
			return json(['status'=>0,'msg'=>'发布开关未开启，请先在模块设置中开启']);
		}
		$id = intval(input('post.id/d',0));
		if($id <= 0) return json(['status'=>0,'msg'=>'参数错误']);
		$task = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$task) return json(['status'=>0,'msg'=>'任务不存在或无权操作']);
		$status = intval($task['status']);
		if($status !== 0 && $status !== 3){
			$statusText = isset(self::$statusMap[$status]) ? self::$statusMap[$status] : '未知';
			return json(['status'=>0,'msg'=>'当前状态（'.$statusText.'）不允许取消']);
		}

		try{
			Db::startTrans();
			$now = time();
			$rows = Db::name('ga_publish_task')->where('aid',aid)->where('bid',bid)->where('id',$id)
				->where('status','in',[0,3])
				->update(['status'=>4,'update_time'=>$now]);
			if($rows === 0){
				Db::rollback();
				return json(['status'=>0,'msg'=>'该任务已被处理，请刷新列表']);
			}
			Db::name('ga_publish_log')->insert([
				'aid' => aid,
				'task_id' => $id,
				'action' => 'cancel',
				'result' => 1,
				'error_code' => '',
				'error_msg' => '',
				'raw_json' => json_encode(['from_status'=>$status],JSON_UNESCAPED_UNICODE),
				'create_time' => $now,
			]);
			$this->gaAudit('publish_task',$id,'cancel',['from_status'=>$status]);
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA publish cancel failed: '.$e->getMessage(),'ga_publish');
			return json(['status'=>0,'msg'=>'操作失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客发布任务取消'.$id);
		return json(['status'=>1,'msg'=>'任务已取消']);
	}

	/**
	 * 素材列表：封面优先，其次图片，便于按平台上传顺序复制
	 * @param int $contentId
	 * @return array
	 */
	private function gaAssets($contentId){
		if($contentId <= 0) return [];
		try{
			$rows = Db::name('ga_asset')->where('aid',aid)->where('bid',bid)->where('content_id',$contentId)
				->order('id asc')->select()->toArray();
		}catch(\Throwable $e){
			return [];
		}
		$typeMap = ['cover'=>'封面','image'=>'图片','video'=>'视频'];
		$covers = [];
		$images = [];
		$others = [];
		foreach($rows as $row){
			$path = trim((string)$row['file_path']);
			if($path === '') continue;
			//file_path 约定只存相对路径；兼容历史数据里可能带域名的情况
			$url = preg_match('/^https?:\/\//i',$path) ? $path : rtrim(request()->domain(),'/').'/'.ltrim($path,'/');
			//asset_type 正常只会是 cover/image/video，但兜底分支取的是库里的自由文本，展示前必须转义
			$typeText = isset($typeMap[$row['asset_type']]) ? $typeMap[$row['asset_type']] : $row['asset_type'];
			$item = [
				'url' => htmlspecialchars($url,ENT_QUOTES,'UTF-8'),
				'type_text' => $typeText,
				'type_text_html' => htmlspecialchars((string)$typeText,ENT_QUOTES,'UTF-8'),
				'is_img' => in_array($row['asset_type'], ['cover','image'], true),
			];
			if($row['asset_type'] === 'cover') $covers[] = $item;
			elseif($row['asset_type'] === 'image') $images[] = $item;
			else $others[] = $item;
		}
		return array_merge($covers,$images,$others);
	}

	/**
	 * 正文转纯文本：平台编辑器不认 HTML/Markdown，直接粘贴源码会把标签显示出来
	 * @param string $body
	 * @return string
	 */
	private function gaBodyText($body){
		$s = (string)$body;
		if($s === '') return '';
		//先给块级标签补换行再 strip_tags，否则段落会被粘成一行
		$s = preg_replace('/<\s*(br|hr)\s*\/?>/i',"\n",$s);
		$s = preg_replace('/<\s*\/\s*(p|div|li|h[1-6]|tr|blockquote|section)\s*>/i',"\n",$s);
		$s = strip_tags($s);
		$s = html_entity_decode($s,ENT_QUOTES,'UTF-8');
		$s = preg_replace('/^\s{0,3}#{1,6}\s*/mu','',$s);
		$s = preg_replace('/\*\*(.+?)\*\*/su','$1',$s);
		$s = preg_replace('/(?<!\*)\*(?!\*)([^*\n]+?)\*(?!\*)/u','$1',$s);
		$s = preg_replace('/^```[^\n]*$/mu','',$s);
		$s = preg_replace('/^\s*>\s?/mu','',$s);
		$s = preg_replace('/\r\n?/',"\n",$s);
		$s = preg_replace('/\n{3,}/u',"\n\n",$s);
		return trim($s);
	}

	/**
	 * 话题标签建议：内容 meta_json 里可能叫 tags/tag/topics/keywords，取到哪个用哪个
	 * @param string $metaJson
	 * @return array
	 */
	private function gaTags($metaJson){
		$meta = json_decode((string)$metaJson,true);
		if(!is_array($meta)) return [];
		foreach(['tags','tag','topics','keywords'] as $key){
			if(!isset($meta[$key]) || $meta[$key] === '' || $meta[$key] === null) continue;
			$raw = $meta[$key];
			if(is_array($raw)) $items = $raw;
			elseif(is_string($raw)) $items = preg_split('/[,，、\s#]+/u',$raw);
			else continue;
			$out = [];
			foreach($items as $one){
				if(is_array($one)) continue;
				$one = trim((string)$one);
				$one = trim($one,'#');
				if($one === '') continue;
				$out[] = mb_substr($one,0,20);
			}
			$out = array_values(array_unique($out));
			if($out) return array_slice($out,0,12);
		}
		return [];
	}

	/**
	 * @param array $tags
	 * @return string
	 */
	private function gaTagsLine(array $tags){
		if(!$tags) return '';
		$line = [];
		foreach($tags as $tag) $line[] = '#'.$tag;
		return htmlspecialchars(implode(' ',$line),ENT_QUOTES,'UTF-8');
	}

	/**
	 * 平台操作指引：文字是常量，允许带简单 HTML；不包含任何自动发布承诺
	 * @param string $platform
	 * @return string
	 */
	private function gaGuide($platform){
		$map = [
			'mp' => '<b>公众号图文：</b><br>1) 登录微信公众平台 → 内容与互动 → 草稿箱 → 新的创作 → 图文消息；<br>2) 粘贴标题、摘要与正文，图片需在编辑器内逐张上传（公众号不展示外链图片），封面使用封面素材；<br>3) 群发或发表后，把后台回执/链接填到下方「发布回执」再点「标记已发布」。',
			'channels' => '<b>视频号：</b><br>1) 登录视频号助手 → 动态/图文，按当期形态选择发布入口；<br>2) 标题用作描述首行，正文作为描述，话题标签粘贴到描述末尾；<br>3) 视频成片需先在本地剪辑后上传，本页只提供脚本与素材地址；<br>4) 发布后回填回执并标记已发布。',
			'xiaohongshu' => '<b>小红书笔记：</b><br>1) App 或创作服务平台 → 发布笔记 → 图文；<br>2) 标题控制在 20 字内，正文粘贴纯文本，图片按 3:4 规格上传；<br>3) 话题标签建议放在正文末尾，便于进入对应话题页；<br>4) 发布后复制笔记链接作为回执。',
			'douyin' => '<b>抖音：</b><br>1) 抖音创作服务平台 → 发布作品；<br>2) 图文作品上传图片，视频作品先上传成片，标题/描述粘贴正文首段；<br>3) 话题标签由平台自动识别，也可手动补充；<br>4) 发布后复制作品链接作为回执。',
			'kuaishou' => '<b>快手：</b><br>1) 快手创作者服务平台 → 发布作品；<br>2) 上传视频或图文，描述粘贴正文，封面单独上传；<br>3) 发布后复制作品链接作为回执。',
			'zhihu' => '<b>知乎：</b><br>1) 知乎 → 写文章 / 回答问题；<br>2) 标题作为文章标题，正文粘贴纯文本后按需加粗与分段；<br>3) 封面在文章设置中上传；<br>4) 发布后复制文章链接作为回执。',
			'weibo' => '<b>微博：</b><br>1) 微博 → 头条文章，标题与正文分别粘贴；<br>2) 图片按顺序上传，封面取第一张；<br>3) 话题用 #话题# 形式插入正文；<br>4) 发布后复制微博链接作为回执。',
			'bilibili' => '<b>B站：</b><br>1) 哔哩哔哩创作中心 → 专栏/动态；<br>2) 标题与正文粘贴后补充封面；<br>3) 视频稿件需先上传成片并等待转码；<br>4) 发布后复制稿件链接作为回执。',
		];
		if(isset($map[$platform])) return $map[$platform];
		return '<b>通用流程：</b><br>1) 复制标题、摘要与正文；<br>2) 下载或上传图片素材，封面单独设置；<br>3) 在目标平台手动完成发布；<br>4) 回到本页填写回执并点「标记已发布」。';
	}

	/**
	 * 发布日志（最近 50 条）
	 * @param int $taskId
	 * @return array
	 */
	private function gaLogs($taskId){
		try{
			$logs = Db::name('ga_publish_log')->where('aid',aid)->where('task_id',$taskId)
				->order('id desc')->limit(50)->select()->toArray();
		}catch(\Throwable $e){
			return [];
		}
		foreach($logs as &$log){
			//action 同样可能写入本代码未枚举的新值，兜底也必须转义
			$log['action_text'] = isset(self::$logActionMap[$log['action']]) ? self::$logActionMap[$log['action']] : htmlspecialchars((string)$log['action'],ENT_QUOTES,'UTF-8');
			$log['result_text'] = intval($log['result']) === 1 ? '成功' : '失败';
			$log['error_code'] = htmlspecialchars((string)$log['error_code'],ENT_QUOTES,'UTF-8');
			$log['error_msg'] = htmlspecialchars((string)$log['error_msg'],ENT_QUOTES,'UTF-8');
			$log['create_time_text'] = $log['create_time'] ? date('Y-m-d H:i:s',$log['create_time']) : '';
		}
		unset($log);
		return $logs;
	}

	/**
	 * 记录缺失提示页（弹层是 iframe，返回裸 JSON 用户既看不懂也关不掉）
	 * @param string $msg
	 */
	private function gaMissing($msg){
		$html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>提示</title>'
			.'<meta name="viewport" content="width=device-width,initial-scale=1"></head>'
			.'<body style="margin:0;background:#f5f6f8;font-family:-apple-system,BlinkMacSystemFont,\'PingFang SC\',\'Microsoft YaHei\',sans-serif;color:#333;">'
			.'<div style="max-width:520px;margin:16vh auto 0;background:#fff;border-radius:6px;padding:36px 40px;box-shadow:0 2px 14px rgba(0,0,0,.06);">'
			.'<h1 style="margin:0 0 14px;font-size:18px;font-weight:600;color:#1f2733;">记录不存在</h1>'
			.'<p style="margin:0 0 20px;line-height:1.9;font-size:14px;color:#4a5568;">'.htmlspecialchars($msg,ENT_QUOTES,'UTF-8').'</p>'
			.'<a href="javascript:;" onclick="var i=parent.layer.getFrameIndex(window.name);parent.layer.close(i);" '
			.'style="display:inline-block;padding:8px 22px;background:#16baaa;color:#fff;border-radius:3px;text-decoration:none;font-size:14px;">关 闭</a>'
			.'<p style="margin:18px 0 0;font-size:12px;color:#9aa4b2;">也可以直接点击弹层右上角的关闭按钮</p>'
			.'</div></body></html>';
		echo $html;
		exit;
	}
}