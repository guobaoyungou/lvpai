<?php
/**
 * AI照相馆 · 模板管理后台（P1 运营自助：上新/调价/上下架/换封面）
 * ============================================================
 * 数据表：ddwx_photo_template（C 端消费方 ApiPhoto/templates）
 * 封面存储约定：相对路径（upload/1/...，无域名无前导斜杠），
 *   C 端 ApiPhoto 输出时拼 PRE_URL 前缀 —— 本模块 save 时统一归一化。
 * 视图：app/view/photo_template/{index,edit}.html（layui 后台范式）
 * 菜单：app/common/Menu.php「AI配置」分组 →「AI照相馆模板」
 * ============================================================
 */
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class PhotoTemplate extends Common
{
	//分类字典（与 H5 前端瀑布流分类 chips 一一对应）
	public static $cateMap = [
		'idphoto'  => '证件照',
		'portrait' => '形象照',
		'xiezhen'  => '写真',
		'guofeng'  => '国风',
	];

    /**
     * 分类树平铺选项（下拉缩进展示）：代理 PhotoCategory，与创作分类页共用构建逻辑
     */
    private function cateOptions(){
        return \app\controller\PhotoCategory::cateOptions();
    }

	/**
	 * 模板列表（layui table 数据源）
	 */
	public function index(){
		if(request()->isAjax()){
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'sort desc,id desc';
			}
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['bid','=',bid];
			if(input('param.keyword')) $where[] = ['name','like','%'.input('param.keyword').'%'];
			if(input('param.media_type')) $where[] = ['media_type','=',input('param.media_type')];
			if(input('param.category')) $where[] = ['category','=',input('param.category')];
			if(input('param.cate_id')) $where[] = ['cate_id','=',intval(input('param.cate_id'))];
			$count = Db::name('photo_template')->where($where)->count();
			$datalist = Db::name('photo_template')->where($where)->order($order)->page(input('param.page/d',1),input('param.limit/d',20))->select()->toArray();
			//分类名称映射（一次查询，列表展示用）
			$cateNames = Db::name('photo_category')->where('aid',aid)->column('name','id');
			foreach($datalist as &$v){
				$v['category_text'] = isset(self::$cateMap[$v['category']]) ? self::$cateMap[$v['category']] : $v['category'];
				//新分类树：cate_id 优先展示，未挂新分类时回落老 category 文案（过渡兼容）
				$v['cate_id'] = isset($v['cate_id']) ? intval($v['cate_id']) : 0;
				$v['cate_text'] = ($v['cate_id'] > 0 && isset($cateNames[$v['cate_id']])) ? $cateNames[$v['cate_id']] : '';
				$v['cover_url'] = $v['cover'] ? PRE_URL.'/'.$v['cover'] : '';
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
		}
		View::assign('cateMap',self::$cateMap);
		View::assign('cateOptions',$this->cateOptions());
		return View::fetch();
	}

	/**
	 * 编辑（新增/修改）
	 */
	public function edit(){
		if(input('param.id')){
			$info = Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id',input('param.id/d'))->find();
			if(!$info) return json(['status'=>0,'msg'=>'记录不存在']);
			//多选创作分类（photo_template_category 关联表，与主题模板 photo_theme_category 同构）
			$selectedCategoryIds = Db::name('photo_template_category')->where('aid',aid)->where('template_id',$info['id'])->order('id asc')->column('category_id');
		}else{
			$info = array('id'=>'','name'=>'','category'=>'idphoto','media_type'=>'photo','workflow_id'=>'','params_map'=>'','cover'=>'','price'=>'9.90','sort'=>0,'status'=>1,'charge_mode'=>'money','point_price'=>0,'photo_count'=>1);
			$selectedCategoryIds = [];
		}
		//新分类体系字段兜底（建表 SQL 执行后列存在；未执行时不报错）
		$info['cate_id'] = isset($info['cate_id']) ? intval($info['cate_id']) : 0;
		//模板地点兜底（复用商户地址字段形态：省市区+详细地址+经纬度；列由 install/photo_template_location.sql 幂等新增）
		$info['province'] = isset($info['province']) ? (string)$info['province'] : '';
		$info['city'] = isset($info['city']) ? (string)$info['city'] : '';
		$info['district'] = isset($info['district']) ? (string)$info['district'] : '';
		$info['address'] = isset($info['address']) ? (string)$info['address'] : '';
		//经纬度空值回落北京默认（与商户编辑页 default 一致，保证地图初始化有有效中心点）
		$info['longitude'] = (isset($info['longitude']) && $info['longitude'] !== '') ? (string)$info['longitude'] : '116.39782905578613';
		$info['latitude'] = (isset($info['latitude']) && $info['latitude'] !== '') ? (string)$info['latitude'] : '39.90358020251377';
		//适合标签/商品分组/商品服务兜底（列由 install/photo_template_ops.sql 幂等新增）
		$info['tag_id'] = isset($info['tag_id']) ? intval($info['tag_id']) : 0;
		$info['gid'] = isset($info['gid']) ? (string)$info['gid'] : '';
		$info['fwid'] = isset($info['fwid']) ? (string)$info['fwid'] : '';
		$info['gid_arr'] = $this->normalizeIdList($info['gid']);
		$info['fwid_arr'] = $this->normalizeIdList($info['fwid']);
		//编辑页封面预览用完整 URL；表单提交的仍是相对路径
		$info['cover_url'] = $info['cover'] ? PRE_URL.'/'.$info['cover'] : '';
		View::assign('info',$info);
		View::assign('cateMap',self::$cateMap);
		View::assign('cateOptions',$this->cateOptions());
		View::assign('selectedCategoryIds', array_map('intval', $selectedCategoryIds));
		//适合标签：展示启用标签；已选停用标签保留回显并标注（与主题模板一致）
		$selectedTagId = $info['tag_id'];
		$tagList = [];
		foreach(Db::name('photo_tag')->where('aid',aid)->order('sort desc,id asc')->select()->toArray() as $tag){
			if(intval($tag['status']) !== 1 && intval($tag['id']) !== $selectedTagId) continue;
			$tag['disabled_text'] = intval($tag['status']) !== 1 ? '（已停用）' : '';
			$tagList[] = $tag;
		}
		View::assign('tagList',$tagList);
		View::assign('productGroups', Db::name('shop_group')->where('aid',aid)->order('sort desc,id asc')->select()->toArray());
		View::assign('productServices', Db::name('shop_fuwu')->where('aid',aid)->where('bid',bid)->order('sort desc,id asc')->select()->toArray());
		//生成工作流（模型管线）切换数据：引擎可达时拉取工作流列表（名称即生成管线/模型标识），
		//引擎不可达或拉取失败时列表为空，视图降级为原手填框，不阻断编辑
		$workflowOptions = [];
		if(\photo\NodeToolClient::pingStudio(aid)){
			$wfr = \photo\NodeToolClient::listWorkflows(aid);
			if(!empty($wfr['status']) && is_array($wfr['data'])){
				foreach($wfr['data'] as $w){
					$wid = isset($w['id']) ? (string)$w['id'] : '';
					$wname = isset($w['name']) ? trim((string)$w['name']) : '';
					if(!preg_match('/^[a-f0-9]{32}$/i',$wid) || $wname === '') continue;
					$tags = isset($w['tags']) && is_array($w['tags']) ? implode('/', $w['tags']) : '';
					$workflowOptions[] = ['id'=>$wid, 'name'=>$wname, 'text'=>$wname.($tags !== '' ? '【'.$tags.'】' : '').'（尾号'.substr($wid,-6).'）'];
				}
			}
		}
		View::assign('workflowOptions',$workflowOptions);
		return View::fetch();
	}

	/**
	 * 保存（fail-closed：params_map 必须 JSON 合法；cover 归一化相对路径）
	 */
	public function save(){
		$info = input('post.info/a');
		if(!$info['name']) return json(['status'=>0,'msg'=>'请填写模板名称']);
		//媒体类型白名单校验（photo照片/video视频/music音乐）
		if(!in_array($info['media_type'],['photo','video','music'])) return json(['status'=>0,'msg'=>'媒体类型不合法']);
		//创作分类多选（与主题模板一致）：category_ids 兼容 CSV 字符串与数组，cate_id 保留第一项兼容 C 端单选筛选
		$categoryIds = [];
		$rawCategoryIds = input('post.category_ids', []);
		if(is_string($rawCategoryIds)) $rawCategoryIds = explode(',', $rawCategoryIds);
		foreach(is_array($rawCategoryIds) ? $rawCategoryIds : [] as $cid){
			$cid = intval($cid);
			if($cid > 0 && !in_array($cid, $categoryIds, true)) $categoryIds[] = $cid;
		}
		if($categoryIds){
			$validCate = Db::name('photo_category')->where('aid',aid)->where('id','in',$categoryIds)->count();
			if($validCate != count($categoryIds)) return json(['status'=>0,'msg'=>'所选创作分类不存在，请刷新后重新选择']);
		}
		$info['cate_id'] = $categoryIds ? $categoryIds[0] : 0;
		//适合标签：单选可空（0=暂不设置）；选中时校验存在且归属当前租户（与主题模板同规则）
		$info['tag_id'] = max(0, intval(isset($info['tag_id']) ? $info['tag_id'] : 0));
		if($info['tag_id'] > 0 && !Db::name('photo_tag')->where('aid',aid)->where('id',$info['tag_id'])->count()){
			return json(['status'=>0,'msg'=>'所选适合标签不存在，请刷新后重新选择']);
		}
		//商品分组/商品服务多选（CSV 存储，与主题模板同规则）
		$info['gid'] = implode(',', $this->normalizeIdList(isset($info['gid']) ? $info['gid'] : []));
		$info['fwid'] = implode(',', $this->normalizeIdList(isset($info['fwid']) ? $info['fwid'] : []));
		foreach([
			[$info['gid'], 'shop_group', '商品分组', false],
			[$info['fwid'], 'shop_fuwu', '商品服务', true],
		] as $relation){
			$error = $this->validateRelationIds($relation[0], $relation[1], $relation[2], $relation[3]);
			if($error) return json(['status'=>0,'msg'=>$error]);
		}
		//模板地点：省市区+详细地址+经纬度（复用商户地址存储形态；经纬度由地图选点/搜索写入，选填）
		//location_ids（原地域标签）已废弃：表单不再提交，此处拒绝外部写入，update 不含该键即保留存量值，C 端地域筛选不受影响
		unset($info['location_ids']);
		foreach(['province','city','district','address','longitude','latitude'] as $locField){
			$info[$locField] = trim((string)(isset($info[$locField]) ? $info[$locField] : ''));
		}
		if(($info['longitude'] !== '' && !is_numeric($info['longitude'])) || ($info['latitude'] !== '' && !is_numeric($info['latitude']))){
			return json(['status'=>0,'msg'=>'模板地点经纬度格式不正确']);
		}
		//老分类字符串（过渡兼容）：仅在表单提交该字段时校验并写入，未提交则保留原值
		if(array_key_exists('category',$info)){
			$category = trim((string)$info['category']);
			if($category !== '' && !isset(self::$cateMap[$category])) return json(['status'=>0,'msg'=>'分类不合法']);
			$info['category'] = $category;
		}
		//生成工作流：32位hex（留空=暂不可下单）；下拉切换即选择引擎侧不同模型管线
		$info['workflow_id'] = trim((string)(isset($info['workflow_id']) ? $info['workflow_id'] : ''));
		if($info['workflow_id'] !== '' && !preg_match('/^[a-f0-9]{32}$/i', $info['workflow_id'])){
			return json(['status'=>0,'msg'=>'生成工作流ID不合法，应为32位ID（可在下拉中选择引擎工作流）']);
		}
		//params_map JSON 合法性（生成管线的入参契约，坏了整条链路瘫痪）
		if($info['params_map']){
			$params = json_decode($info['params_map'],true);
			if($params === null) return json(['status'=>0,'msg'=>'生成参数不是合法的 JSON 格式']);
			$info['params_map'] = json_encode($params,JSON_UNESCAPED_UNICODE);
		}else{
			$info['params_map'] = '';
		}
		//价格非负校验
		if(floatval($info['price']) < 0) return json(['status'=>0,'msg'=>'价格不能为负数']);
		//封面归一化：去域名前缀、去前导斜杠 → 统一相对路径（与 C 端 ApiPhoto 拼前缀逻辑配套）
		$cover = trim($info['cover']);
		$cover = preg_replace('#^https?://[^/]+/#i','',$cover);
		$cover = preg_replace('#^/#','',$cover);
		$info['cover'] = $cover;
		$info['price'] = floatval($info['price']);
		$info['sort']  = intval($info['sort']);
		$info['status'] = $info['status'] ? 1 : 0;
		// ===== P1 点数计费字段 =====
		$info['charge_mode'] = (isset($info['charge_mode']) && $info['charge_mode'] === 'point') ? 'point' : 'money';
		$info['point_price'] = max(0, intval(isset($info['point_price']) ? $info['point_price'] : 0));
		$info['photo_count'] = max(1, intval(isset($info['photo_count']) ? $info['photo_count'] : 1));
		if($info['charge_mode'] === 'point' && $info['point_price'] <= 0) return json(['status'=>0,'msg'=>'点数计费时消耗点数必须大于0']);
		$id = intval($info['id']);
		unset($info['id']);
		$now = time();
		Db::startTrans();
		try{
			if($id){
				$exists = Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
				if(!$exists) throw new \Exception('模板不存在');
				$info['updatetime'] = $now;
				Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id',$id)->update($info);
			}else{
				$info['aid'] = aid;
				$info['bid'] = bid;
				$info['createtime'] = $now;
				$info['updatetime'] = $now;
				$id = Db::name('photo_template')->insertGetId($info);
			}
			//多选创作分类关联表整体替换（与主题模板 photo_theme_category 同规则）
			Db::name('photo_template_category')->where('aid',aid)->where('template_id',$id)->delete();
			if($categoryIds){
				$categoryRows = [];
				foreach($categoryIds as $cid){
					$categoryRows[] = ['aid'=>aid,'template_id'=>$id,'category_id'=>$cid,'createtime'=>$now];
				}
				Db::name('photo_template_category')->insertAll($categoryRows);
			}
			Db::commit();
		}catch(\Exception $e){
			Db::rollback();
			return json(['status'=>0,'msg'=>$e->getMessage() ?: '保存失败']);
		}
		\app\common\System::plog(($id ? '编辑' : '添加').'AI照相馆模板'.$id.'（'.$info['name'].'）');
		return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
	}

	/**
	 * 快捷上下架（支持批量勾选与单条操作，不走 save 必填校验）
	 */
	public function setst(){
		$st = input('post.st/d') ? 1 : 0;
		//批量：ids 数组；兼容旧版单条 id 参数
		$ids = input('post.ids/a');
		if(!$ids && input('post.id')) $ids = array(input('post.id/d'));
		$ids = array_filter(array_map('intval', (array)$ids));
		if(!$ids) return json(['status'=>0,'msg'=>'参数错误']);
		$count = Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->count();
		if(!$count) return json(['status'=>0,'msg'=>'模板不存在或无权操作']);
		Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->update(array('status'=>$st,'updatetime'=>time()));
		\app\common\System::plog('AI照相馆模板'.($st?'上架':'下架').'，ID：'.implode(',',$ids));
		return json(['status'=>1,'msg'=>($st?'上架':'下架').'成功']);
	}

	/**
	 * 批量改价弹窗页（应用范围：已勾选 ids 或 媒体类型+创作分类筛选）
	 */
	public function batchPrice(){
		View::assign('cateOptions',$this->cateOptions());
		$checkedIds = trim((string)input('param.ids',''));
		View::assign('checkedIds',$checkedIds);
		return View::fetch();
	}

	/**
	 * 批量改价范围条件（勾选 ids 优先；分类筛选含自身+子孙两级；preview 与执行共用单一口径）
	 */
	private function batchPriceWhere(){
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['bid','=',bid];
		$ids = array_filter(array_map('intval', (array)input('post.ids/a', [])));
		if($ids){ $where[] = ['id','in',$ids]; return $where; }
		$mediaType = trim((string)input('post.media_type',''));
		if(in_array($mediaType,['photo','video','music'],true)) $where[] = ['media_type','=',$mediaType];
		$cateId = input('post.cate_id/d',0);
		if($cateId > 0){
			$cids = [$cateId];
			$kids = array_map('intval', Db::name('photo_category')->where('aid',aid)->where('pid','in',$cids)->column('id'));
			if($kids){
				$g3 = array_map('intval', Db::name('photo_category')->where('aid',aid)->where('pid','in',$kids)->column('id'));
				$cids = array_merge($cids,$kids,$g3);
			}
			$where[] = ['cate_id','in',array_values(array_unique($cids))];
		}
		return $where;
	}

	/**
	 * 批量改价执行（未勾选启用项不改；语义守卫：改后 charge_mode=point 的模板 point_price 必须&gt;0）
	 * preview=1 时仅返回影响数量（弹窗实时预估）
	 */
	public function doBatchPrice(){
		$where = $this->batchPriceWhere();
		if(input('post.preview/d')){
			$count = Db::name('photo_template')->where($where)->count();
			return json(['status'=>1,'count'=>$count]);
		}
		$upd = [];
		if(input('post.enable_mode/d')){
			$mode = (string)input('post.charge_mode','');
			if(!in_array($mode,['money','point'],true)) return json(['status'=>0,'msg'=>'计费方式不合法']);
			$upd['charge_mode'] = $mode;
		}
		if(input('post.enable_price/d')){
			$price = input('post.price','');
			if($price === '' || !is_numeric($price)) return json(['status'=>0,'msg'=>'请填写价格（0 表示免费）']);
			if(floatval($price) < 0) return json(['status'=>0,'msg'=>'价格不能为负数']);
			$upd['price'] = floatval($price);
		}
		if(input('post.enable_point/d')){
			$pp = (string)input('post.point_price','');
			if($pp === '' || !preg_match('/^\d+$/',$pp)) return json(['status'=>0,'msg'=>'请填写正确的消耗点数（非负整数）']);
			$upd['point_price'] = intval($pp);
		}
		if(!$upd) return json(['status'=>0,'msg'=>'请至少勾选一项要修改的内容']);
		$rows = Db::name('photo_template')->where($where)->field('id,charge_mode,point_price')->select()->toArray();
		if(!$rows) return json(['status'=>0,'msg'=>'没有符合条件的模板']);
		$bad = 0;
		foreach($rows as $r){
			$m = isset($upd['charge_mode']) ? $upd['charge_mode'] : (string)$r['charge_mode'];
			$p = isset($upd['point_price']) ? $upd['point_price'] : intval($r['point_price']);
			if($m === 'point' && $p <= 0) $bad++;
		}
		if($bad) return json(['status'=>0,'msg'=>'有 '.$bad.' 个模板的消耗点数为 0，请同时勾选「消耗点数」并填写大于 0 的点数']);
		$upd['updatetime'] = time();
		Db::name('photo_template')->where($where)->update($upd);
		$fields = [];
		if(isset($upd['charge_mode'])) $fields[] = '计费方式='.($upd['charge_mode']==='point'?'点数':'人民币');
		if(isset($upd['price'])) $fields[] = '价格='.$upd['price'].'元';
		if(isset($upd['point_price'])) $fields[] = '点数='.$upd['point_price'];
		\app\common\System::plog('批量修改AI照相馆模板计费 '.count($rows).' 个（'.implode('，',$fields).'）');
		return json(['status'=>1,'msg'=>'已修改 '.count($rows).' 个模板']);
	}

	/**
	 * 删除（批量；P1 直接物理删，订单侧冗余存了 template_name 不受影响）
	 */
	public function del(){
		$ids = input('post.ids/a');
		if(!$ids) return json(['status'=>0,'msg'=>'参数错误']);
		//同步清理多选分类关联行（与 PhotoTheme::del 同规则）
		Db::name('photo_template_category')->where('aid',aid)->where('template_id','in',$ids)->delete();
		Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->delete();
		\app\common\System::plog('删除AI照相馆模板'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}

	/**
	 * 将数组或逗号分隔字符串统一为去重后的正整数 ID 列表（与 PhotoTheme 同规则）
	 */
	private function normalizeIdList($value){
		if(is_string($value)) $value = explode(',', $value);
		$ids = [];
		foreach(is_array($value) ? $value : [] as $id){
			$id = intval($id);
			if($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
		}
		return $ids;
	}

	/**
	 * 校验模板引用的商城分组/服务均属于当前租户（与 PhotoTheme 同规则）
	 */
	private function validateRelationIds($csv, $table, $label, $withBid = false){
		$ids = $this->normalizeIdList($csv);
		if(!$ids) return '';
		$query = Db::name($table)->where('aid',aid)->where('id','in',$ids);
		if($withBid) $query->where('bid',bid);
		if($query->count() != count($ids)) return '所选'.$label.'不存在或无权使用，请刷新后重新选择';
		return '';
	}

	/**
	 * 封面人脸识别自动打标（上传成功后前端调用；服务不可用时返回提示，前端降级手动选）
	 */
	public function aiTagSuggest(){
		$image = input('post.image','');
		$name = input('post.name','');
		return json(\app\common\PhotoAiTag::suggestAll(aid, $image, $name));
	}
}
