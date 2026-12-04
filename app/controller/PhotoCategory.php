<?php
/**
 * 创作中心 · 创作分类（分类树 + 地域标签）
 * ============================================================
 * 菜单：app/common/Menu.php 一级菜单「创作」→「创作分类」
 * 视图：app/view/photo_category/{index,edit,location_edit,location_import}.html
 * 范式：参照商城-商品分类 ShopCategory（pid 树形 + layui treetable）
 * 设计（《AI创作分类开发方案》）：
 *   1) 创作分类树（ddwx_photo_category，最深3级）：一级分类可「从 NodeTool 同步」
 *      ——引擎 workflow.tags 聚合导入（NodeToolClient::collectWorkflowTags，只读）
 *   2) 地域标签树（ddwx_photo_location，省-市-县区-景点 固定4级）：手动维护+按行批量导入
 *   3) 分类挂载对象：AI照相馆模板（photo_template.cate_id/location_ids）
 *      与 NodeTool 工作流（photo_workflow_cate 本地标注映射）
 * 安全：全部查询带 aid 租户过滤；删除前校验子级与引用；同步只读引擎 GET
 * ============================================================
 */
namespace app\controller;
use think\facade\View;
use think\facade\Db;
use photo\NodeToolClient;

class PhotoCategory extends Common
{
	/** 分类树最深层级数（deep 0/1/2 → 一/二/三级） */
	const CATE_MAX_DEEP = 2;
	/** 地域树最深层级数（level 1省/2市/3县区/4景点） */
	const LOC_MAX_LEVEL = 4;

	//==================== 创作分类 ====================

	/**
	 * 管理页（双Tab：创作分类 / 地域标签）；AJAX 返回分类树数据
	 */
	public function index(){
		if(request()->isAjax()){
			return $this->catelist();
		}
		View::assign('cateCount', Db::name('photo_category')->where('aid',aid)->count());
		View::assign('locCount', Db::name('photo_location')->where('aid',aid)->count());
		View::assign('engineOk', NodeToolClient::pingStudio(aid) ? 1 : 0);
		View::assign('canvasBase', NodeToolClient::getStudioBase(aid));
		return View::fetch();
	}

	/**
	 * 分类树数据（treetable 数据源：父前子后平铺 + deep 层级）
	 * 附带关联统计：tpl_count=挂载模板数（photo_template.cate_id）
	 */
	private function catelist(){
		if(input('param.field') && input('param.order')){
			$order = input('param.field').' '.input('param.order');
		}else{
			$order = 'sort desc,id asc';
		}
		$where = [];
		$where[] = ['aid','=',aid];
		$data = [];
		$cate0 = Db::name('photo_category')->where($where)->where('pid',0)->order($order)->select()->toArray();
		//挂载模板数统计（一次聚合，避免每行一查）
		$refMap = Db::name('photo_template')->where('aid',aid)->where('cate_id','>',0)
			->group('cate_id')->column('COUNT(*)','cate_id');
		foreach($cate0 as $c0){
			$c0['deep'] = 0;
			$c0['tpl_count'] = isset($refMap[$c0['id']]) ? intval($refMap[$c0['id']]) : 0;
			$data[] = $c0;
			$cate1 = Db::name('photo_category')->where($where)->where('pid',$c0['id'])->order($order)->select()->toArray();
			foreach($cate1 as $c1){
				$c1['deep'] = 1;
				$c1['tpl_count'] = isset($refMap[$c1['id']]) ? intval($refMap[$c1['id']]) : 0;
				$data[] = $c1;
				$cate2 = Db::name('photo_category')->where($where)->where('pid',$c1['id'])->order($order)->select()->toArray();
				foreach($cate2 as $c2){
					$c2['deep'] = 2;
					$c2['tpl_count'] = isset($refMap[$c2['id']]) ? intval($refMap[$c2['id']]) : 0;
					$data[] = $c2;
				}
			}
		}
		return json(['code'=>0,'msg'=>'查询成功','count'=>count($cate0),'data'=>$data]);
	}

	/**
	 * 分类选择弹窗（参照商城商品分类：树形列表，支持多选）
	 */
	public function choosecategory(){
		$selected = array_filter(array_map('intval', explode(',', (string)input('param.selected', ''))));
		$categories = self::cateOptions();
		foreach($categories as &$cate){
			$cate['showname'] = $cate['pre'].$cate['name'];
			$cate['LAY_CHECKED'] = in_array(intval($cate['id']), $selected, true);
		}
		unset($cate);
		View::assign('categories', $categories);
		return View::fetch();
	}

	/**
	 * 分类编辑（新增/修改；弹窗）
	 */
	public function edit(){
		if(input('param.id')){
			$info = Db::name('photo_category')->where('aid',aid)->where('id',input('param.id/d'))->find();
			if(!$info) showmsg('分类不存在');
		}else{
			$info = array('id'=>'','pid'=>0,'name'=>'','icon'=>'','sort'=>0,'status'=>1,'is_recommend'=>0,'source'=>'manual','tag'=>'');
		}
		//编辑页图标预览用完整 URL（与 photo_template 封面范式一致）
		$info['icon_url'] = !empty($info['icon']) ? PRE_URL.'/'.$info['icon'] : '';
		if(input('param.pid')) $info['pid'] = input('param.pid/d');
		//上级分类候选：排除自身及其子树（防自挂环）
		$exclude = [];
		if($info['id']){
			$exclude[] = intval($info['id']);
			$childIds = Db::name('photo_category')->where('aid',aid)->where('pid',$info['id'])->column('id');
			foreach($childIds as $cid) $exclude[] = intval($cid);
		}
		$pcatelist = Db::name('photo_category')->where('aid',aid)->where('pid',0)
			->where('id','not in',$exclude)->order('sort desc,id asc')->select()->toArray();
		foreach($pcatelist as $k=>$v){
			$pcatelist[$k]['child'] = Db::name('photo_category')->field('id,name')
				->where('aid',aid)->where('pid',$v['id'])->where('id','not in',$exclude)
				->order('sort desc,id asc')->select()->toArray();
		}
		View::assign('info',$info);
		View::assign('pcatelist',$pcatelist);
		return View::fetch();
	}

	/**
	 * 分类保存（fail-closed：名称必填、层级≤3、来源行 tag 原名保留）
	 */
	public function save(){
		$info = input('post.info/a');
		$info['name'] = trim((string)($info['name'] ?? ''));
		if($info['name'] === '') return json(['status'=>0,'msg'=>'请填写分类名称']);
		if(mb_strlen($info['name']) > 50) return json(['status'=>0,'msg'=>'分类名称不能超过50个字符']);
		$pid = intval($info['pid'] ?? 0);
		if($pid > 0){
			$parent = Db::name('photo_category')->where('aid',aid)->where('id',$pid)->find();
			if(!$parent) return json(['status'=>0,'msg'=>'上级分类不存在']);
			//父级 deep ≤1 才允许挂子级（保证最深3级）
			$pdeep = $parent['pid'] == 0 ? 0 : 1;
			if($pdeep >= self::CATE_MAX_DEEP) return json(['status'=>0,'msg'=>'分类最深支持3级，不能再挂子级']);
		}
		$info['pid'] = $pid;
		$info['sort'] = intval($info['sort'] ?? 0);
		$info['status'] = intval($info['status'] ?? 0) ? 1 : 0;
		$info['is_recommend'] = intval($info['is_recommend'] ?? 0) ? 1 : 0;
		//封面归一化：统一相对路径（与 photo_template.cover 同规则）
		$icon = trim((string)($info['icon'] ?? ''));
		$icon = preg_replace('#^https?://[^/]+/#i','',$icon);
		$info['icon'] = preg_replace('#^/#','',$icon);
		//来源字段不接受前端改写（manual/nodetool 由系统写入）
		unset($info['source']); unset($info['tag']); unset($info['wf_count']);
		if($info['id']){
			$old = Db::name('photo_category')->where('aid',aid)->where('id',intval($info['id']))->find();
			if(!$old) return json(['status'=>0,'msg'=>'分类不存在']);
			if($old['id'] == $pid) return json(['status'=>0,'msg'=>'上级分类不能选择自身']);
			$info['updatetime'] = time();
			Db::name('photo_category')->where('aid',aid)->where('id',$old['id'])->update($info);
			\app\common\System::plog('编辑创作分类'.$old['id'].'（'.$info['name'].'）');
		}else{
			$info['aid'] = aid;
			$info['source'] = 'manual';
			$info['createtime'] = time();
			$info['updatetime'] = time();
			$id = Db::name('photo_category')->insertGetId($info);
			\app\common\System::plog('添加创作分类'.$id.'（'.$info['name'].'）');
		}
		return json(['status'=>1,'msg'=>'操作成功']);
	}

	/**
	 * 分类删除（校验：无子级、无模板挂载、无工作流标注引用）
	 */
	public function del(){
		$ids = input('post.ids/a');
		if(!$ids) return json(['status'=>0,'msg'=>'参数错误']);
		$ids = array_map('intval',$ids);
		$hasChild = Db::name('photo_category')->where('aid',aid)->where('pid','in',$ids)->count();
		if($hasChild > 0) return json(['status'=>0,'msg'=>'存在下级分类，请先删除下级']);
		$tplRef = Db::name('photo_template')->where('aid',aid)->where('cate_id','in',$ids)->count();
		if($tplRef > 0) return json(['status'=>0,'msg'=>'有 '.$tplRef.' 个模板挂载在该分类下，请先调整模板分类']);
		$wfRef = Db::name('photo_workflow_cate')->where('aid',aid)->where('cate_id','in',$ids)->count();
		if($wfRef > 0) return json(['status'=>0,'msg'=>'有 '.$wfRef.' 个工作流标注在该分类下，请先调整工作流分类']);
		Db::name('photo_category')->where('aid',aid)->where('id','in',$ids)->delete();
		\app\common\System::plog('删除创作分类'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}

	/**
	 * 分类启停（列表快捷切换）
	 */
	public function setst(){
		$id = input('post.id/d');
		$st = input('post.st/d') ? 1 : 0;
		if(!$id) return json(['status'=>0,'msg'=>'参数错误']);
		Db::name('photo_category')->where('aid',aid)->where('id',$id)->update(['status'=>$st,'updatetime'=>time()]);
		\app\common\System::plog('创作分类'.($st?'启用':'停用').'，ID：'.$id);
		return json(['status'=>1,'msg'=>'操作成功']);
	}

	/**
	 * 从 NodeTool 同步分类（核心：引擎 workflow.tags 聚合导入为一级分类）
	 * 幂等：同名分类跳过；已同步分类回写 wf_count 统计；引擎不可达仅提示
	 */
	public function sync(){
		$r = NodeToolClient::collectWorkflowTags(aid);
		if(!$r['status']){
			return json(['status'=>0,'msg'=>'引擎连接失败：'.$r['msg']]);
		}
		$tags = is_array($r['data']) ? $r['data'] : []; // tag名 => 工作流数
		if(empty($tags)){
			return json(['status'=>1,'msg'=>'引擎工作流暂无 tags 标签，未同步新分类','added'=>0,'skipped'=>0,'updated'=>0]);
		}
		$exist = Db::name('photo_category')->where('aid',aid)->where('pid',0)->column('id','name');
		$added = 0; $skipped = 0; $updated = 0;
		foreach($tags as $tag=>$cnt){
			if(isset($exist[$tag])){
				//同名分类回写同步统计（不论来源，名称一致即视为同一分类）
				Db::name('photo_category')->where('aid',aid)->where('id',$exist[$tag])
					->update(['source'=>'nodetool','tag'=>$tag,'wf_count'=>intval($cnt),'updatetime'=>time()]);
				$updated++; $skipped++;
				continue;
			}
			Db::name('photo_category')->insert([
				'aid'=>aid, 'pid'=>0, 'name'=>$tag, 'icon'=>'',
				'source'=>'nodetool', 'tag'=>$tag, 'wf_count'=>intval($cnt),
				'sort'=>0, 'status'=>1, 'createtime'=>time(), 'updatetime'=>time(),
			]);
			$added++;
		}
		\app\common\System::plog('创作分类同步NodeTool标签：新增'.$added.'，回写'.$updated.'，跳过'.$skipped);
		$msg = '同步完成：新增 '.$added.' 个分类'.($updated>0 ? '，更新统计 '.$updated.' 个' : '').($skipped>0 ? '，跳过已存在 '.$skipped.' 个' : '');
		return json(['status'=>1,'msg'=>$msg,'added'=>$added,'skipped'=>$skipped,'updated'=>$updated]);
	}

	//==================== 地域标签（省-市-县区-景点） ====================

	/**
	 * 地域树数据（Tab2 treetable 数据源，固定4级父前子后平铺）
	 */
	public function locationlist(){
		$order = 'sort desc,id asc';
		$where = [];
		$where[] = ['aid','=',aid];
		$data = [];
		//挂载统计：模板 + 工作流标注的 location_ids 均为逗号分隔，取 LIKE 粗算展示
		$l0 = Db::name('photo_location')->where($where)->where('pid',0)->order($order)->select()->toArray();
		$locRef = $this->locRefCount();
		foreach($l0 as $c0){
			$c0['deep'] = 0; $c0['ref_count'] = isset($locRef[$c0['id']]) ? $locRef[$c0['id']] : 0;
			$data[] = $c0;
			$l1 = Db::name('photo_location')->where($where)->where('pid',$c0['id'])->order($order)->select()->toArray();
			foreach($l1 as $c1){
				$c1['deep'] = 1; $c1['ref_count'] = isset($locRef[$c1['id']]) ? $locRef[$c1['id']] : 0;
				$data[] = $c1;
				$l2 = Db::name('photo_location')->where($where)->where('pid',$c1['id'])->order($order)->select()->toArray();
				foreach($l2 as $c2){
					$c2['deep'] = 2; $c2['ref_count'] = isset($locRef[$c2['id']]) ? $locRef[$c2['id']] : 0;
					$data[] = $c2;
					$l3 = Db::name('photo_location')->where($where)->where('pid',$c2['id'])->order($order)->select()->toArray();
					foreach($l3 as $c3){
						$c3['deep'] = 3; $c3['ref_count'] = isset($locRef[$c3['id']]) ? $locRef[$c3['id']] : 0;
						$data[] = $c3;
					}
				}
			}
		}
		return json(['code'=>0,'msg'=>'查询成功','count'=>count($l0),'data'=>$data]);
	}

	/** 地域挂载统计（模板 + 工作流标注，LIKE 逗号匹配粗算，仅列表展示用） */
	private function locRefCount(){
		$ref = [];
		$rows = Db::name('photo_template')->where('aid',aid)->where('location_ids','<>','')->column('location_ids');
		$rows = array_merge($rows, Db::name('photo_workflow_cate')->where('aid',aid)->where('location_ids','<>','')->column('location_ids'));
		foreach($rows as $s){
			foreach(explode(',',(string)$s) as $v){
				$v = intval($v);
				if($v > 0) $ref[$v] = isset($ref[$v]) ? $ref[$v] + 1 : 1;
			}
		}
		return $ref;
	}

	/**
	 * 地域编辑（新增/修改；弹窗）
	 */
	public function location_edit(){
		if(input('param.id')){
			$info = Db::name('photo_location')->where('aid',aid)->where('id',input('param.id/d'))->find();
			if(!$info) showmsg('地域不存在');
		}else{
			$info = array('id'=>'','pid'=>0,'name'=>'','sort'=>0,'status'=>1,'level'=>1);
		}
		if(input('param.pid')) $info['pid'] = input('param.pid/d');
		//上级候选：排除自身及子树；下一层级由父级 level 决定
		$exclude = [];
		if($info['id']){
			$exclude[] = intval($info['id']);
			$childIds = Db::name('photo_location')->where('aid',aid)->where('pid',$info['id'])->column('id');
			foreach($childIds as $cid) $exclude[] = intval($cid);
		}
		$plist = Db::name('photo_location')->where('aid',aid)->where('pid',0)
			->where('id','not in',$exclude)->order('sort desc,id asc')->select()->toArray();
		foreach($plist as $k=>$p0){
			$p0['child'] = Db::name('photo_location')->field('id,name,level')->where('aid',aid)->where('pid',$p0['id'])
				->where('id','not in',$exclude)->order('sort desc,id asc')->select()->toArray();
			foreach($plist[$k]['child'] as $k1=>$p1){
				$plist[$k]['child'][$k1]['child'] = Db::name('photo_location')->field('id,name,level')->where('aid',aid)
					->where('pid',$p1['id'])->where('id','not in',$exclude)->order('sort desc,id asc')->select()->toArray();
			}
		}
		View::assign('info',$info);
		View::assign('plist',$plist);
		return View::fetch();
	}

	/**
	 * 地域保存（层级强约束：子级 level=父级level+1，最深4级）
	 */
	public function location_save(){
		$info = input('post.info/a');
		$info['name'] = trim((string)($info['name'] ?? ''));
		if($info['name'] === '') return json(['status'=>0,'msg'=>'请填写名称']);
		if(mb_strlen($info['name']) > 50) return json(['status'=>0,'msg'=>'名称不能超过50个字符']);
		$pid = intval($info['pid'] ?? 0);
		$level = 1;
		if($pid > 0){
			$parent = Db::name('photo_location')->where('aid',aid)->where('id',$pid)->find();
			if(!$parent) return json(['status'=>0,'msg'=>'上级地域不存在']);
			if($parent['level'] >= self::LOC_MAX_LEVEL) return json(['status'=>0,'msg'=>'地域最深支持4级（省-市-县区-景点），不能再挂子级']);
			$level = intval($parent['level']) + 1;
		}
		$info['pid'] = $pid;
		$info['level'] = $level;
		$info['sort'] = intval($info['sort'] ?? 0);
		$info['status'] = intval($info['status'] ?? 0) ? 1 : 0;
		unset($info['createtime']);
		if($info['id']){
			$old = Db::name('photo_location')->where('aid',aid)->where('id',intval($info['id']))->find();
			if(!$old) return json(['status'=>0,'msg'=>'地域不存在']);
			if($old['id'] == $pid) return json(['status'=>0,'msg'=>'上级地域不能选择自身']);
			//层级变更需与其下子级兼容：若降级导致子级超出4级则拒绝
			if($level != intval($old['level'])){
				$child = Db::name('photo_location')->where('aid',aid)->where('pid',$old['id'])->find();
				if($child && $level + 1 > self::LOC_MAX_LEVEL) return json(['status'=>0,'msg'=>'该地域存在下级，调整层级将超出4级上限']);
			}
			Db::name('photo_location')->where('aid',aid)->where('id',$old['id'])->update($info);
			\app\common\System::plog('编辑地域标签'.$old['id'].'（'.$info['name'].'）');
		}else{
			$info['aid'] = aid;
			$info['createtime'] = time();
			$id = Db::name('photo_location')->insertGetId($info);
			\app\common\System::plog('添加地域标签'.$id.'（'.$info['name'].'）');
		}
		return json(['status'=>1,'msg'=>'操作成功']);
	}

	/**
	 * 地域删除（校验无子级、无挂载）
	 */
	public function location_del(){
		$ids = input('post.ids/a');
		if(!$ids) return json(['status'=>0,'msg'=>'参数错误']);
		$ids = array_map('intval',$ids);
		$hasChild = Db::name('photo_location')->where('aid',aid)->where('pid','in',$ids)->count();
		if($hasChild > 0) return json(['status'=>0,'msg'=>'存在下级地域，请先删除下级']);
		$ref = $this->locRefCount();
		$refCount = 0;
		foreach($ids as $id) $refCount += isset($ref[$id]) ? $ref[$id] : 0;
		if($refCount > 0) return json(['status'=>0,'msg'=>'该地域被 '.$refCount.' 个模板/工作流引用，请先解除引用']);
		Db::name('photo_location')->where('aid',aid)->where('id','in',$ids)->delete();
		\app\common\System::plog('删除地域标签'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}

	/**
	 * 地域启停
	 */
	public function location_setst(){
		$id = input('post.id/d');
		$st = input('post.st/d') ? 1 : 0;
		if(!$id) return json(['status'=>0,'msg'=>'参数错误']);
		Db::name('photo_location')->where('aid',aid)->where('id',$id)->update(['status'=>$st]);
		\app\common\System::plog('地域标签'.($st?'启用':'停用').'，ID：'.$id);
		return json(['status'=>1,'msg'=>'操作成功']);
	}

	/**
	 * 地域批量导入页（textarea 按行，每行格式：省/市/县区/景点）
	 */
	public function location_import(){
		return View::fetch();
	}

	/**
	 * 地域批量导入保存（按名称自动挂层级：同名同父复用，缺失逐级创建）
	 */
	public function import_save(){
		$text = trim((string)input('post.text',''));
		if($text === '') return json(['status'=>0,'msg'=>'请粘贴要导入的地域数据']);
		$lines = preg_split('/[\r\n]+/', $text);
		if(count($lines) > 500) $lines = array_slice($lines,0,500); //单次上限500行，防误灌
		$linesDone = 0; $created = 0; $linesFail = 0;
		foreach($lines as $line){
			$line = trim($line);
			if($line === '' || strpos($line,'#') === 0) continue; //空行与#注释行跳过
			$parts = preg_split('/[\/／|\\\\]+/u', $line); // u flag: match full-width slash as a whole UTF-8 char (no byte-level split of CJK)
			$parts = array_filter(array_map('trim',$parts), function($v){ return $v !== ''; });
			if(empty($parts)) continue;
			$pid = 0;
			$level = 0;
			foreach($parts as $name){
				if($level >= self::LOC_MAX_LEVEL) break;
				if(mb_strlen($name) > 50) continue;
				$level++;
				$row = Db::name('photo_location')->where('aid',aid)->where('pid',$pid)->where('name',$name)->find();
				if($row){
					$pid = intval($row['id']);
				}else{
					$pid = intval(Db::name('photo_location')->insertGetId([
						'aid'=>aid,'pid'=>$pid,'name'=>$name,'level'=>$level,'sort'=>0,'status'=>1,'createtime'=>time(),
					]));
					$created++;
				}
			}
			$linesDone++;
		}
		if($linesDone == 0) return json(['status'=>0,'msg'=>'未解析到有效数据行，请检查格式（每行：省/市/县区/景点）']);
		\app\common\System::plog('地域标签批量导入：'.$linesDone.' 行，新建 '.$created.' 个节点');
		return json(['status'=>1,'msg'=>'导入完成：处理 '.$linesDone.' 行，新建 '.$created.' 个地域节点']);
	}

	//==================== 静态工具：树形选项构建（PhotoTemplate/PhotoWorkflow 共用） ====================

	/**
	 * 分类树平铺选项（下拉缩进展示）：[{id,name,deep,pre}]，父前子后
	 */
	public static function cateOptions(){
		$opts = [];
		$c0 = Db::name('photo_category')->where('aid',aid)->where('pid',0)->order('sort desc,id asc')->select()->toArray();
		foreach($c0 as $a){
			$a['deep'] = 0; $a['pre'] = ''; $opts[] = $a;
			$c1 = Db::name('photo_category')->where('aid',aid)->where('pid',$a['id'])->order('sort desc,id asc')->select()->toArray();
			foreach($c1 as $b){
				$b['deep'] = 1; $b['pre'] = '&nbsp;&nbsp;&nbsp;'; $opts[] = $b;
				$c2 = Db::name('photo_category')->where('aid',aid)->where('pid',$b['id'])->order('sort desc,id asc')->select()->toArray();
				foreach($c2 as $c){ $c['deep'] = 2; $c['pre'] = '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;'; $opts[] = $c; }
			}
		}
		return $opts;
	}

	/**
	 * 地域树平铺选项（省-市-县区-景点 4 级）：[{id,name,deep,pre,level}]
	 */
	public static function locOptions(){
		$opts = [];
		$pre = ['', '&nbsp;&nbsp;&nbsp;', '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;', '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;'];
		$l0 = Db::name('photo_location')->where('aid',aid)->where('pid',0)->order('sort desc,id asc')->select()->toArray();
		foreach($l0 as $a){
			$a['deep'] = 0; $a['pre'] = $pre[0]; $opts[] = $a;
			$l1 = Db::name('photo_location')->where('aid',aid)->where('pid',$a['id'])->order('sort desc,id asc')->select()->toArray();
			foreach($l1 as $b){
				$b['deep'] = 1; $b['pre'] = $pre[1]; $opts[] = $b;
				$l2 = Db::name('photo_location')->where('aid',aid)->where('pid',$b['id'])->order('sort desc,id asc')->select()->toArray();
				foreach($l2 as $c){
					$c['deep'] = 2; $c['pre'] = $pre[2]; $opts[] = $c;
					$l3 = Db::name('photo_location')->where('aid',aid)->where('pid',$c['id'])->order('sort desc,id asc')->select()->toArray();
					foreach($l3 as $d){ $d['deep'] = 3; $d['pre'] = $pre[3]; $opts[] = $d; }
				}
			}
		}
		return $opts;
	}
}
