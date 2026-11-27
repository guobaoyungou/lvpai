<?php
/**
 * 自拍功能 · 抓拍库后台（「创作 → 自拍抓拍库」）
 * ============================================================
 * 数据表：ddwx_selfie_capture（软删 isdel + 物理文件清理）
 * 职责：抓拍记录透视（门店/性别/年龄段/笑脸分）、删除权
 *       （删除 = 软删留痕 + 立即物理删除私有原图与公开水印预览，
 *         人脸特征索引同步软删——公开预览即刻下线，合规优先）
 * 菜单：app/common/Menu.php「创作」分组 →「自拍抓拍库」
 * ============================================================
 */
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class SelfieStore extends Common
{
	public static $genderMap = ['male'=>'男','female'=>'女','unknown'=>'未知'];
	public static $ageGroupMap = ['child'=>'儿童','teen'=>'少年','young'=>'青年','middle'=>'中年','senior'=>'老年'];

	/**
	 * 抓拍记录列表（layui table 数据源）
	 */
	public function index(){
		if(request()->isAjax()){
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['bid','=',bid];
			$where[] = ['isdel','=',0];
			if(input('?param.md') && input('param.md') !== '') $where[] = ['md','=',input('param.md/d')];
			if(input('?param.gender') && input('param.gender') !== '') $where[] = ['gender','=',input('param.gender')];
			$count = Db::name('selfie_capture')->where($where)->count();
			$datalist = Db::name('selfie_capture')->where($where)
				->order('id desc')
				->page(input('param.page/d',1),input('param.limit/d',20))
				->select()->toArray();
			//门店名内存拼装（PhotoOrder 同范式）
			$mds = array_values(array_unique(array_filter(array_column($datalist,'md'))));
			$stores = $mds ? Db::name('mendian')->where('id','in',$mds)->column('name','id') : [];
			foreach($datalist as &$v){
				$v['store_name'] = isset($stores[$v['md']]) ? $stores[$v['md']] : ('门店:'.$v['md']);
				$v['gender_text'] = isset(self::$genderMap[$v['gender']]) ? self::$genderMap[$v['gender']] : $v['gender'];
				$v['age_group_text'] = isset(self::$ageGroupMap[$v['age_group']]) ? self::$ageGroupMap[$v['age_group']] : $v['age_group'];
				$v['wm_url'] = $v['wm_path'] ? PRE_URL.'/'.$v['wm_path'] : '';
				$v['face_ok'] = intval($v['face_id']) > 0 ? 1 : 0; //0=待重建索引
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
		}
		$stores = Db::name('mendian')->where('aid',aid)->where('bid',bid)->where('status',1)->order('id')->column('name','id');
		View::assign('stores',$stores);
		View::assign('genderMap',self::$genderMap);
		return View::fetch();
	}

	/**
	 * 删除（用户删除权/管理删除）：软删留痕 + 立即物理删两文件 + 特征索引同步软删
	 */
	public function del(){
		$id = input('post.id/d');
		$cap = Db::name('selfie_capture')->where('aid',aid)->where('bid',bid)->where('id',$id)->where('isdel',0)->find();
		if(!$cap) return json(['status'=>0,'msg'=>'记录不存在']);
		//物理删文件（原图 + 公开水印预览；失败仅留痕不阻断，SelfieCleanup 兜底清理）
		$unlinked = [];
		foreach(['orig_path','wm_path'] as $f){
			if(!empty($cap[$f]) && is_file(ROOT_PATH.$cap[$f])){
				$unlinked[] = @unlink(ROOT_PATH.$cap[$f]) ? 1 : 0;
			}
		}
		Db::name('selfie_capture')->where('id',$cap['id'])->update(['isdel'=>1,'deletetime'=>time()]);
		Db::name('selfie_face')->where('aid',aid)->where('capture_id',$cap['id'])->update(['isdel'=>1]);
		\app\common\System::plog('自拍抓拍删除 id='.$cap['id'].' 文件清理('.implode('/',$unlinked).')');
		return json(['status'=>1,'msg'=>'已删除（原图与预览图已同步清理）']);
	}
}
