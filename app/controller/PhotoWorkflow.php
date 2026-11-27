<?php
/**
 * 创作中心 · 工作流管理（NodeTool 画布集成）
 * ============================================================
 * 菜单：app/common/Menu.php 一级菜单「创作」→「工作流」
 * 视图：app/view/photo_workflow/index.html（layui 后台范式）
 * 职责：
 *   1) 代理列出 NodeTool 引擎侧 workflow（共享引擎池，含模板引用统计）
 *   2) 新建工作流：POST 创建空白 workflow → 返回 /editor/{id} 画布地址
 *   3) 编辑画布：地址由服务端下发（canvasUrl），前端只负责新标签页打开 + 兜底
 * 安全与合规：
 *   - 画布基址只取服务端配置，前端不得传入（杜绝开放重定向 / SSRF）
 *   - workflow ID 严格 32 位 hex 校验；所有 DB 查询带 aid/bid 租户过滤
 *   - NodeTool 为 local 模式共享引擎池（无多租户）；自 2026-11-12 起按宪法 24-5
 *     仅经 lp.eivie.cn 单域名反代对外开放，11.76:17778 只放内网，
 *     画布基址由服务端下发，不新增其它公网入口
 *   - 引擎侧生成/列表/新建调用恒走内网 nodetool_url，不经公网域名
 *   - 只增不改：新增控制器/视图/客户端方法，不触碰既有生成链路
 * 环境：PHP 7.4 兼容
 * ============================================================
 */
namespace app\controller;

use think\facade\View;
use think\facade\Db;
use photo\NodeToolClient;

class PhotoWorkflow extends Common
{
	/**
	 * 管理页（非 AJAX 渲染视图；layui table 以当前 URL 发 AJAX 取数据）
	 */
	public function index(){
		if(request()->isAjax()){
			return $this->listdata();
		}
		$base = NodeToolClient::getStudioBase(aid);
		View::assign('canvasBase', $base);
		View::assign('engineOk', NodeToolClient::pingStudio(aid) ? 1 : 0);
		View::assign('newCanvasUrl', NodeToolClient::newCanvasUrl(aid));
		return View::fetch();
	}

	/**
	 * 列表数据（代理引擎 /api/workflows + 本站模板引用统计）
	 * 返回结构遵循 layui table：{code:0,msg,count,data}
	 */
	private function listdata(){
		$r = NodeToolClient::listWorkflows(aid);
		if(!$r['status']){
			return json(['code'=>1,'msg'=>$r['msg'],'count'=>0,'data'=>[]]);
		}
		//模板引用统计：严格按 aid+bid 过滤（宪法第五条）
		$refMap = [];
		$tpls = Db::name('photo_template')->where('aid',aid)->where('bid',bid)->field('workflow_id')->select()->toArray();
		foreach($tpls as $t){
			$k = (string)$t['workflow_id'];
			$refMap[$k] = isset($refMap[$k]) ? $refMap[$k] + 1 : 1;
		}

		$keyword = trim((string)input('param.keyword'));
		$data = [];
		foreach($r['data'] as $w){
			if(!is_array($w)) continue;
			$id = isset($w['id']) ? (string)$w['id'] : '';
			if($id === '' || !preg_match('/^[a-f0-9]{32}$/i',$id)) continue; //脏数据不进列表，也不生成画布地址
			$name = isset($w['name']) && $w['name'] !== '' ? (string)$w['name'] : '(未命名工作流)';
			if($keyword !== '' && stripos($name,$keyword) === false && stripos($id,$keyword) === false) continue;
			$nodes = (isset($w['graph']['nodes']) && is_array($w['graph']['nodes'])) ? count($w['graph']['nodes']) : 0;
			$data[] = [
				'id'          => $id,
				'name'        => $name,
				'nodes'       => $nodes,
				'updated_at'  => isset($w['updated_at']) ? (string)$w['updated_at'] : '',
				'ref_count'   => isset($refMap[$id]) ? $refMap[$id] : 0,
				'canvas_url'  => NodeToolClient::canvasUrl(aid,$id),
			];
		}
		//本地分类标注映射（工作流资产在引擎侧，分类/地域标注存本站 photo_workflow_cate）
		$wfs = array_column($data, 'id');
		$annoMap = [];
		if($wfs){
			$annos = Db::name('photo_workflow_cate')->where('aid',aid)->where('workflow_id','in',$wfs)->select()->toArray();
			foreach($annos as $a){ $annoMap[(string)$a['workflow_id']] = $a; }
		}
		$cateNames = Db::name('photo_category')->where('aid',aid)->column('name','id');
		$locNames = Db::name('photo_location')->where('aid',aid)->column('name','id');
		foreach($data as &$d){
			$d['cate_text'] = '';
			$d['loc_text'] = '';
			if(isset($annoMap[$d['id']])){
				$cid = intval($annoMap[$d['id']]['cate_id']);
				$d['cate_text'] = ($cid > 0 && isset($cateNames[$cid])) ? $cateNames[$cid] : '';
				$locs = [];
				if((string)$annoMap[$d['id']]['location_ids'] !== ''){
					foreach(explode(',',$annoMap[$d['id']]['location_ids']) as $lid){
						if(isset($locNames[$lid])) $locs[] = $locNames[$lid];
					}
				}
				$d['loc_text'] = implode(' / ', $locs);
			}
		}
		unset($d);
		usort($data, function($a,$b){
			return strcmp($b['updated_at'],$a['updated_at']);
		});
		$count = count($data);
		$page  = max(1, intval(input('param.page/d',1)));
		$limit = min(100, max(1, intval(input('param.limit/d',20))));
		$data  = array_slice($data, ($page - 1) * $limit, $limit);
		return json(['code'=>0,'msg'=>'','count'=>$count,'data'=>$data]);
	}

	/**
	 * 新建工作流：引擎侧创建空白 workflow，返回可直接打开的画布地址
	 * 前端在用户点击的同步调用栈内先占住新标签页，拿到地址后再导航，避免弹窗拦截
	 */
	public function create(){
		$name = trim((string)input('post.name/s',''));
		if(mb_strlen($name) > 60) return json(['status'=>0,'msg'=>'名称不能超过 60 个字符']);
		$r = NodeToolClient::createWorkflow(aid,$name);
		if(!$r['status']) return json(['status'=>0,'msg'=>$r['msg']]);
		$url = NodeToolClient::canvasUrl(aid,$r['data']['id']);
		if($url === '') return json(['status'=>0,'msg'=>'画布地址未配置，工作流已创建但无法打开']);
		\app\common\System::plog('新建NodeTool工作流 '.$r['data']['id'].'（'.$r['data']['name'].'）');
		return json(['status'=>1,'msg'=>'创建成功','id'=>$r['data']['id'],'url'=>$url]);
	}

	/**
	 * 分类标注弹窗（行操作「分类」）：渲染标注表单视图
	 * 复用创作分类树/地域树的缩进选项（PhotoCategory 静态构建，同租户数据）
	 */
	public function cate(){
		$wid = trim((string)input('param.id'));
		if(!preg_match('/^[a-f0-9]{32}$/i',$wid)) showmsg('工作流 ID 不合法');
		$anno = Db::name('photo_workflow_cate')->where('aid',aid)->where('workflow_id',$wid)->find();
		$info = [
			'workflow_id'   => $wid,
			'cate_id'       => $anno ? intval($anno['cate_id']) : 0,
			'location_arr'  => ($anno && (string)$anno['location_ids'] !== '') ? explode(',',$anno['location_ids']) : [],
		];
		View::assign('info',$info);
		View::assign('cateOptions',PhotoCategory::cateOptions());
		View::assign('locOptions',PhotoCategory::locOptions());
		return View::fetch();
	}

	/**
	 * 保存工作流分类标注（分类单选 + 地域多选；photo_workflow_cate 本地映射表 upsert）
	 */
	public function setcate(){
		$wid = trim((string)input('post.workflow_id'));
		if(!preg_match('/^[a-f0-9]{32}$/i',$wid)) return json(['status'=>0,'msg'=>'工作流 ID 不合法']);
		$cateId = intval(input('post.cate_id'));
		if($cateId > 0){
			$cate = Db::name('photo_category')->where('aid',aid)->where('id',$cateId)->find();
			if(!$cate) return json(['status'=>0,'msg'=>'所选分类不存在']);
		}
		$locIds = [];
		foreach((array)input('post.location_ids/a') as $lid){ $lid = intval($lid); if($lid > 0) $locIds[] = $lid; }
		$locIds = array_values(array_unique($locIds));
		if($locIds){
			$valid = Db::name('photo_location')->where('aid',aid)->where('id','in',$locIds)->count();
			if($valid != count($locIds)) return json(['status'=>0,'msg'=>'所选地域标签不存在']);
		}
		$exists = Db::name('photo_workflow_cate')->where('aid',aid)->where('workflow_id',$wid)->find();
		$save = ['cate_id'=>$cateId,'location_ids'=>implode(',',$locIds),'updatetime'=>time()];
		if($exists){
			Db::name('photo_workflow_cate')->where('id',$exists['id'])->update($save);
		}else{
			$save['aid'] = aid;
			$save['workflow_id'] = $wid;
			Db::name('photo_workflow_cate')->insert($save);
		}
		\app\common\System::plog('工作流分类标注 '.$wid.'（cate_id='.$cateId.'，loc='.implode(',',$locIds).'）');
		return json(['status'=>1,'msg'=>'保存成功']);
	}

	/**
	 * 画布连通性探测（前端打开失败时刷新状态用；不阻断页面）
	 */
	public function ping(){
		return json([
			'status' => NodeToolClient::pingStudio(aid) ? 1 : 0,
			'url'    => NodeToolClient::getStudioBase(aid),
		]);
	}
}
