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
     * 地域树平铺选项（省-市-县区-景点 4 级）：代理 PhotoCategory
     */
    private function locOptions(){
        return \app\controller\PhotoCategory::locOptions();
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
			//分类/地域名称映射（一次查询，列表展示用）
			$cateNames = Db::name('photo_category')->where('aid',aid)->column('name','id');
			$locNames = Db::name('photo_location')->where('aid',aid)->column('name','id');
			foreach($datalist as &$v){
				$v['category_text'] = isset(self::$cateMap[$v['category']]) ? self::$cateMap[$v['category']] : $v['category'];
				//新分类树：cate_id 优先展示，未挂新分类时回落老 category 文案（过渡兼容）
				$v['cate_id'] = isset($v['cate_id']) ? intval($v['cate_id']) : 0;
				$v['cate_text'] = ($v['cate_id'] > 0 && isset($cateNames[$v['cate_id']])) ? $cateNames[$v['cate_id']] : '';
				$v['loc_ids'] = isset($v['location_ids']) ? (string)$v['location_ids'] : '';
				$locText = [];
				if($v['loc_ids'] !== ''){
					foreach(explode(',',$v['loc_ids']) as $lid){
						if(isset($locNames[$lid])) $locText[] = $locNames[$lid];
					}
				}
				$v['loc_text'] = implode(' / ', $locText);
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
		}else{
			$info = array('id'=>'','name'=>'','category'=>'idphoto','media_type'=>'photo','workflow_id'=>'','params_map'=>'','cover'=>'','price'=>'9.90','sort'=>0,'status'=>1,'charge_mode'=>'money','point_price'=>0,'photo_count'=>1);
		}
		//新分类体系字段兜底（建表 SQL 执行后列存在；未执行时不报错）
		$info['cate_id'] = isset($info['cate_id']) ? intval($info['cate_id']) : 0;
		$info['location_ids'] = isset($info['location_ids']) ? (string)$info['location_ids'] : '';
		$info['location_arr'] = $info['location_ids'] !== '' ? explode(',',$info['location_ids']) : [];
		//编辑页封面预览用完整 URL；表单提交的仍是相对路径
		$info['cover_url'] = $info['cover'] ? PRE_URL.'/'.$info['cover'] : '';
		View::assign('info',$info);
		View::assign('cateMap',self::$cateMap);
		View::assign('cateOptions',$this->cateOptions());
		View::assign('locOptions',$this->locOptions());
		return View::fetch();
	}

	/**
	 * 保存（fail-closed：params_map 必须 JSON 合法；cover 归一化相对路径）
	 */
	public function save(){
		$info = input('post.info/a');
		if(!$info['name']) return json(['status'=>0,'msg'=>'请填写模板名称']);
		//媒体类型白名单校验（photo/video）
		if(!in_array($info['media_type'],['photo','video'])) return json(['status'=>0,'msg'=>'媒体类型不合法']);
		//创作分类树（cate_id）：存在性校验；未选择时为 0（未分类）
		$cateId = isset($info['cate_id']) ? intval($info['cate_id']) : 0;
		if($cateId > 0){
			$cate = Db::name('photo_category')->where('aid',aid)->where('id',$cateId)->find();
			if(!$cate) return json(['status'=>0,'msg'=>'所选创作分类不存在']);
		}
		$info['cate_id'] = $cateId;
		//地域标签多选：逗号分隔存储，逐个校验归属当前租户
		$locArr = isset($info['location_ids']) && is_array($info['location_ids']) ? $info['location_ids'] : [];
		$locIds = [];
		foreach($locArr as $lid){ $lid = intval($lid); if($lid > 0) $locIds[] = $lid; }
		$locIds = array_values(array_unique($locIds));
		if($locIds){
			$validLoc = Db::name('photo_location')->where('aid',aid)->where('id','in',$locIds)->count();
			if($validLoc != count($locIds)) return json(['status'=>0,'msg'=>'所选地域标签不存在']);
		}
		$info['location_ids'] = implode(',',$locIds);
		//老分类字符串（过渡兼容）：仅在表单提交该字段时校验并写入，未提交则保留原值
		if(array_key_exists('category',$info)){
			$category = trim((string)$info['category']);
			if($category !== '' && !isset(self::$cateMap[$category])) return json(['status'=>0,'msg'=>'分类不合法']);
			$info['category'] = $category;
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
		if($info['id']){
			$info['updatetime'] = time();
			Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id',$info['id'])->update($info);
			\app\common\System::plog('编辑AI照相馆模板'.$info['id'].'（'.$info['name'].'）');
			return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
		}else{
			$info['aid'] = aid;
			$info['bid'] = bid;
			$info['createtime'] = time();
			$info['updatetime'] = time();
			$id = Db::name('photo_template')->insertGetId($info);
			\app\common\System::plog('添加AI照相馆模板'.$id.'（'.$info['name'].'）');
			return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
		}
	}

	/**
	 * 快捷上下架（列表页一键切换，不走 save 必填校验）
	 */
	public function setst(){
		$id = input('post.id/d');
		$st = input('post.st/d') ? 1 : 0;
		if(!$id) return json(['status'=>0,'msg'=>'参数错误']);
		Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id',$id)->update(['status'=>$st,'updatetime'=>time()]);
		\app\common\System::plog('AI照相馆模板'.($st?'上架':'下架').'，ID：'.$id);
		return json(['status'=>1,'msg'=>($st?'上架':'下架').'成功']);
	}

	/**
	 * 删除（批量；P1 直接物理删，订单侧冗余存了 template_name 不受影响）
	 */
	public function del(){
		$ids = input('post.ids/a');
		if(!$ids) return json(['status'=>0,'msg'=>'参数错误']);
		Db::name('photo_template')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->delete();
		\app\common\System::plog('删除AI照相馆模板'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
}
