<?php
/**
 * 获客 · 总览（只读）
 * ============================================================
 * 仅做四类计数（账号/内容/待审/发布任务），全部按 aid 统计；
 * 不接图表库、不跑聚合查询——P0 的目标是让运营确认模块已通、数据口径正确，
 * 复杂趋势分析留到 P1 有真实数据量之后再做。
 * 各计数独立 try/catch：单表缺失只让该卡片显示 0，不拖垮整页。
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class GaDashboard extends GaBase
{
	public function index(){
		$counts = [
			'account' => 0,
			'content' => 0,
			'approval' => 0,
			'task' => 0,
		];
		try{
			$counts['account'] = (int)Db::name('ga_account')->where('aid',aid)->count();
		}catch(\Throwable $e){}
		try{
			$counts['content'] = (int)Db::name('ga_content')->where('aid',aid)->count();
		}catch(\Throwable $e){}
		try{
			//待审数取审批单的待审状态，而不是内容的待审状态：审批中心才是运营的动作入口
			$counts['approval'] = (int)Db::name('ga_approval')->where('aid',aid)->where('status',0)->count();
		}catch(\Throwable $e){}
		try{
			$counts['task'] = (int)Db::name('ga_publish_task')->where('aid',aid)->count();
		}catch(\Throwable $e){}
		View::assign('counts',$counts);
		return View::fetch();
	}
}