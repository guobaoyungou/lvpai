<?php
/**
 * 获客 · 模块设置
 * ============================================================
 * 本页是灰度分闸的唯一入口：显示总闸（custom.php）只读状态，
 * 并维护本租户的分闸与默认策略（发布/GEO/审批/AI标识/日上限/备注）。
 * 为什么允许分闸关闭也能进本页：分闸若也拦本页，就会出现
 * 「分闸关 → 进不了设置页 → 永远开不了」的自锁死结。
 * 总闸仍强制：custom.php 未配置时任何 Ga 页面（含本页）都不可用。
 * ============================================================
 */
namespace app\controller;

use think\facade\View;

class GaSetting extends GaBase
{
	//只对总闸放行：保证分闸关闭时仍能进来开启
	protected $gaAllowWhenModuleOff = true;

	/**
	 * 设置页（整页表单，aid 唯一单行记录）
	 */
	public function index(){
		View::assign('info',$this->gaSetting());
		View::assign('total_on',$this->gaTotalEnabled());
		return View::fetch();
	}

	/**
	 * 保存（upsert by aid；返回体与项目其它 save 同构：status/msg/url）
	 */
	public function save(){
		$info = input('post.info/a');
		if(!is_array($info)) return json(['status'=>0,'msg'=>'参数错误']);
		if(!$this->saveGaSetting($info)){
			return json(['status'=>0,'msg'=>$this->gaLastError() ?: '保存失败']);
		}
		\app\common\System::plog('保存获客模块设置');
		$saved = $this->gaSetting();
		//审计只留开关与策略，不落 remark 全文：备注可能含运营内部信息
		$this->gaAudit('setting',aid,'save_setting',[
			'module_enabled' => intval($saved['module_enabled']),
			'publish_enabled' => intval($saved['publish_enabled']),
			'geo_enabled' => intval($saved['geo_enabled']),
			'approval_required' => intval($saved['approval_required']),
			'ai_label_enabled' => intval($saved['ai_label_enabled']),
			'daily_publish_limit' => intval($saved['daily_publish_limit']),
		]);
		//url 与项目其它 save 保持同构，便于以后把整页表单改成弹层时直接复用
		return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
	}
}