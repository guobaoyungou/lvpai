<?php
/**
 * 点大商城（www.diandashop.com） - 微信公众号小程序商城系统!
 * Copyright © 2020 山东点大网络科技有限公司 保留所有权利
 * =========================================================
 * 版本：V2
 * 授权主体：shop.guobaoyungou.cn
 * 授权域名：guobaoyungou.cn
 * 授权码：TZJcxBSGGdtDBIxFerKVJo
 * ----------------------------------------------
 * 您只能在商业授权范围内使用，不可二次转售、分发、分享、传播
 * 任何企业和个人不得对代码以任何目的任何形式的再发布
 * =========================================================
 */

// +----------------------------------------------------------------------
// | 课程-学习记录
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class KechengStudylog extends Common
{
    public function initialize(){
        parent::initialize();
        $this->defaultSet();
    }
	//订单列表
    public function index(){
		if(request()->isAjax()){
			$page = input('param.page/d') ?: 1;
			$limit = input('param.limit/d') ?: 20;
			$allowfield = ['id','mid','mlid','kcid','jindu','status','createtime'];
			$field = input('param.field/s');
			$orderdir = input('param.order/s','desc');
			if(!in_array($field,$allowfield)) $field = 'id';
			if(!in_array(strtolower($orderdir),['asc','desc'])) $orderdir = 'desc';
			$order = $field.' '.$orderdir;
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['bid','=',bid];
			if($this->mdid){
				$where[] = ['mdid','=',$this->mdid];
			}
			$mid = input('param.mid/d');
			if($mid) $where[] = ['mid','=',$mid];
			if(input('param.ctime')){
				$ctime = explode(' ~ ',input('param.ctime'));
				if(count($ctime) == 2){
					$where[] = ['createtime','>=',strtotime($ctime[0])];
					$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
				}
			}
			if(input('?param.status') && input('param.status')!==''){
				$where[] = ['status','=',input('param.status')];
			}
			$count = 0 + Db::name('kecheng_studylog')->where($where)->count();
			$list = Db::name('kecheng_studylog')->where($where)->page($page,$limit)->order($order)->select()->toArray();

			//批量取会员/课程/章节，避免循环内查询数据库
			$mids = array_unique(array_column($list,'mid'));
			$kcids = array_unique(array_column($list,'kcid'));
			$mlids = array_unique(array_column($list,'mlid'));
			$memberlist = $mids ? Db::name('member')->where('id','in',$mids)->column('headimg,nickname','id') : [];
			$kechenglist = $kcids ? Db::name('kecheng_list')->where('id','in',$kcids)->column('name','id') : [];
			$chapterlist = $mlids ? Db::name('kecheng_chapter')->where('id','in',$mlids)->column('name','id') : [];
			foreach($list as $k=>$vo){
				$list[$k]['chaptername'] = $chapterlist[$vo['mlid']] ?? '';
				$list[$k]['kecheng'] = $kechenglist[$vo['kcid']] ?? '';
				$list[$k]['headimg'] = $memberlist[$vo['mid']]['headimg'] ?? '';
				$list[$k]['nickname'] = $memberlist[$vo['mid']]['nickname'] ?? '';
				$list[$k]['platform'] = getplatformname($vo['platform']);
				// 避免进度null值
				$list[$k]['jindu'] = $vo['jindu'] ?? '0';
			}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$list]);
		}
		$where = [];
		if(input('param.')) $where = input('param.');
		$where = json_encode($where);
		View::assign('where',$where);
		return View::fetch();
    }

	//删除
	public function del(){
		$id = input('post.ids/a');

		if(is_array($id)){
			Db::name('kecheng_studylog')->where('aid',aid)->where('bid',bid)->where('id','in',$id)->delete();
		}else{
			Db::name('kecheng_studylog')->where('aid',aid)->where('bid',bid)->where('id',intval($id))->delete();
		}
        \app\common\System::plog('学习记录删除'.(is_array($id)?implode(',',$id):$id));
        return json(['status'=>1,'msg'=>'删除成功']);
	}
    function defaultSet(){
        $set = Db::name('kecheng_sysset')->where('aid',aid)->find();
        if(!$set){
            Db::name('kecheng_sysset')->insert(['aid'=>aid]);
        }
    }
}
