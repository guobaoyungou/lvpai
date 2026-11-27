<?php
/**
 * 获客模块 · 后台控制器基类（P0 骨架）
 * ============================================================
 * 继承链 GaBase → Common（与 PhotoTemplate 同一做法），复用登录态、
 * aid/bid/uid 常量与后台权限校验，不重复实现鉴权。
 * 职责：灰度双闸 + 设置读写工具方法，供 Ga* 子控制器共用一处判定，
 *   避免每个页面各写一遍开关逻辑导致判定口径漂移。
 * 视图约定：app/view/ga_xxx/{index,edit}.html
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;

class GaBase extends Common
{
	/**
	 * 分闸关闭时是否仍放行：默认 false。
	 * 仅 GaSetting 置 true —— 否则「分闸关 → 进不了设置页 → 永远开不了」自锁死结。
	 * @var bool
	 */
	protected $gaAllowWhenModuleOff = false;

	/** @var array|null 设置行请求内缓存，避免同一次请求反复查库 */
	private $gaSettingRow = null;

	/** @var string 设置写入失败原因（给 controller 拼中文提示） */
	private $gaSettingError = '';

	public function initialize(){
		parent::initialize();

		// 总闸读的是站点根目录 custom.php：文件缺失/未配置都按关闭处理（fail-closed）
		if(!$this->gaTotalEnabled()){
			$this->gaDeny('获客模块未开启：请先在站点根目录 custom.php 的数组中追加 \'acquisition\'，保存后刷新本页。');
		}
		// 分闸按租户判定；表不存在时 gaSetting() 已回落默认值 0，同样视为未开启
		if(!$this->gaAllowWhenModuleOff){
			$setting = $this->gaSetting();
			if(empty($setting['module_enabled'])){
				$this->gaDeny('获客模块未开启：请先在 custom.php 开启总闸，并在「获客 → 模块设置」中为当前商户开启模块。');
			}
		}
	}

	/**
	 * 双闸综合结果（子控制器做业务前置判断时用，例如发布开关对按钮置灰）
	 * @return bool
	 */
	protected function gaEnabled(){
		if(!$this->gaTotalEnabled()) return false;
		$setting = $this->gaSetting();
		return !empty($setting['module_enabled']);
	}

	/**
	 * 总闸：getcustom 只读根目录 custom.php，未配置即 false
	 * @return bool
	 */
	protected function gaTotalEnabled(){
		try{
			return getcustom('acquisition', aid) ? true : false;
		}catch(\Throwable $e){
			return false;
		}
	}

	/**
	 * 当前租户设置；未建行或未导表时回落默认值（P0 允许先上代码后导 SQL 而不白屏）
	 * @return array
	 */
	protected function gaSetting(){
		if($this->gaSettingRow !== null) return $this->gaSettingRow;
		$default = [
			'id' => 0,
			'aid' => aid,
			'module_enabled' => 0,
			'publish_enabled' => 0,
			'geo_enabled' => 0,
			'approval_required' => 1,
			'ai_label_enabled' => 1,
			'daily_publish_limit' => 3,
			'remark' => '',
			'create_time' => 0,
			'update_time' => 0,
		];
		try{
			$row = Db::name('ga_setting')->where('aid',aid)->find();
		}catch(\Throwable $e){
			// ddwx_ga_setting 不存在（未导 install/ga_tables.sql）时不得抛致命错误
			$row = null;
		}
		if(!$row){
			$this->gaSettingRow = $default;
			return $this->gaSettingRow;
		}
		// 老行缺列兜底：列新增后未回填时仍能正常渲染
		foreach($default as $k=>$v){
			if(!isset($row[$k])) $row[$k] = $v;
		}
		$this->gaSettingRow = $row;
		return $row;
	}

	/**
	 * 设置 upsert（按 aid）：白名单 + 取值收敛，防表单构造出任意列写入
	 * @param array $data
	 * @return bool
	 */
	protected function saveGaSetting(array $data){
		$allow = ['module_enabled','publish_enabled','geo_enabled','approval_required','ai_label_enabled','daily_publish_limit','remark'];
		$row = [];
		foreach($allow as $f){
			if(array_key_exists($f,$data)) $row[$f] = $data[$f];
		}
		if(!$row){
			$this->gaSettingError = '没有需要保存的字段';
			return false;
		}
		foreach(['module_enabled','publish_enabled','geo_enabled','approval_required','ai_label_enabled'] as $f){
			if(array_key_exists($f,$row)) $row[$f] = empty($row[$f]) ? 0 : 1;
		}
		if(array_key_exists('daily_publish_limit',$row)){
			// 0 表示不限，上限 100 防止误填过大值把日闸变成摆设
			$row['daily_publish_limit'] = max(0,min(100,intval($row['daily_publish_limit'])));
		}
		if(array_key_exists('remark',$row)){
			$row['remark'] = mb_substr(trim((string)$row['remark']),0,255);
		}
		try{
			$exists = Db::name('ga_setting')->where('aid',aid)->find();
			$row['update_time'] = time();
			if($exists){
				Db::name('ga_setting')->where('aid',aid)->update($row);
			}else{
				$row['aid'] = aid;
				$row['create_time'] = time();
				Db::name('ga_setting')->insert($row);
			}
		}catch(\Throwable $e){
			$this->gaSettingError = '数据表 ddwx_ga_setting 不存在或不可写，请先导入 install/ga_tables.sql';
			return false;
		}
		$this->gaSettingRow = null; // 缓存失效，同请求后续读取拿到新值
		return true;
	}

	/**
	 * 最近一次 saveGaSetting 失败原因
	 * @return string
	 */
	protected function gaLastError(){
		return $this->gaSettingError;
	}

	/**
	 * 审计留痕：写 ddwx_ga_audit_log。
	 * 为什么不复用 System::plog：全局日志按后台用户+字符串记录，无法按业务对象反查；
	 * 而账号、内容、设置、送审这些动作后续要能按 object_type+object_id 还原时间线。
	 * 审计是旁路能力——未导表或写入失败都不允许阻断主业务，因此整段 try/catch 并只写文件日志。
	 * @param string $objectType account/content/task/approval/setting
	 * @param int $objectId 业务对象ID（批量操作传 0，明细见 $detail）
	 * @param string $action insert/update/delete/save_setting/submit_approval 等
	 * @param array $detail 变更明细，落库前转 JSON
	 */
	protected function gaAudit($objectType,$objectId,$action,array $detail = []){
		try{
			Db::name('ga_audit_log')->insert([
				'aid' => aid,
				'bid' => bid,
				'uid' => uid,
				'object_type' => mb_substr((string)$objectType,0,32),
				'object_id' => intval($objectId),
				'action' => mb_substr((string)$action,0,32),
				'detail_json' => $detail ? json_encode($detail,JSON_UNESCAPED_UNICODE) : '',
				'ip' => (string)request()->ip(),
				'create_time' => time(),
			]);
		}catch(\Throwable $e){
			writeLog('GA audit failed: '.$e->getMessage(),'ga_audit');
		}
	}

	/**
	 * 闸门未通过：输出提示页并终止。
	 * 不再抛异常给框架——异常页在 iframe 里会暴露堆栈路径，且无法给出可执行的中文指引。
	 * @param string $msg
	 */
	protected function gaDeny($msg){
		// ajax 返回整页 HTML 会污染 layui table 的 JSON 解析，按请求类型分流
		if(request()->isAjax()){
			echo json_encode([
				'status' => 0,
				'code' => 1,
				'msg' => $msg,
				'count' => 0,
				'data' => [],
			],JSON_UNESCAPED_UNICODE);
			exit;
		}
		$html = '<!DOCTYPE html><html><head><meta charset="utf-8">'
			.'<meta name="viewport" content="width=device-width,initial-scale=1">'
			.'<title>获客模块未开启</title></head>'
			.'<body style="margin:0;background:#f5f6f8;font-family:-apple-system,BlinkMacSystemFont,\'PingFang SC\',\'Microsoft YaHei\',sans-serif;color:#333;">'
			.'<div style="max-width:620px;margin:14vh auto 0;background:#fff;border-radius:6px;padding:40px 44px;box-shadow:0 2px 14px rgba(0,0,0,.06);">'
			.'<div style="font-size:12px;letter-spacing:2px;color:#9aa4b2;margin-bottom:12px;">GA / GROWTH ACQUISITION</div>'
			.'<h1 style="margin:0 0 16px;font-size:20px;font-weight:600;color:#1f2733;">获客模块未开启</h1>'
			.'<p style="margin:0 0 12px;line-height:1.9;font-size:14px;color:#4a5568;">'.htmlspecialchars($msg,ENT_QUOTES,'UTF-8').'</p>'
			.'<p style="margin:0;line-height:1.9;font-size:12px;color:#9aa4b2;">该模块为灰度能力，默认关闭；未开启时不创建任务、不采集数据、不调用任何外部接口。</p>'
			.'</div></body></html>';
		echo $html;
		exit;
	}
}