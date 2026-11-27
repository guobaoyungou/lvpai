<?php
/**
 * 获客 · 平台账号
 * ============================================================
 * 只做账号登记（平台 / 名称 / 外部ID / 授权状态 / 备注），
 * 本轮不做真实 OAuth：credential_ref 与 token 相关字段由 P1 的官方 API 接入回填，
 * 后台不接收明文密钥，也不提供「一键授权」假流程。
 * 数据表：ddwx_ga_account（aid + bid 双重隔离，与商城数据一致）
 * 视图：app/view/ga_account/{index,edit}.html
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class GaAccount extends GaBase
{
	//平台字典：key 为落库值，顺序即下拉顺序
	public static $platformMap = [
		'mp' => '公众号',
		'channels' => '视频号',
		'xiaohongshu' => '小红书',
		'douyin' => '抖音',
		'kuaishou' => '快手',
		'zhihu' => '知乎',
		'weibo' => '微博',
		'bilibili' => 'B站',
	];

	//授权状态：0未授权 / 1已授权 / 2已过期
	public static $authMap = [
		0 => '未授权',
		1 => '已授权',
		2 => '已过期',
	];

	/**
	 * 列表（layui table 数据源）
	 */
	public function index(){
		if(request()->isAjax()){
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['bid','=',bid];
			$keyword = trim((string)input('param.keyword'));
			if($keyword !== '') $where[] = ['account_name|external_account_id','like','%'.$keyword.'%'];
			$platform = (string)input('param.platform');
			if($platform !== '' && isset(self::$platformMap[$platform])) $where[] = ['platform','=',$platform];
			//auth_status 允许为 0（未授权），不能用 if($v) 判断
			$authStatus = input('param.auth_status');
			if($authStatus !== null && $authStatus !== '') $where[] = ['auth_status','=',intval($authStatus)];
			$count = Db::name('ga_account')->where($where)->count();
			$datalist = Db::name('ga_account')->where($where)->order('id desc')
				->page(input('param.page/d',1),input('param.limit/d',20))->select()->toArray();
			foreach($datalist as &$v){
				//数值列收敛类型：id 会拼进 onclick 的 JS 字符串，不能依赖数据库驱动返回字符串还是整型
				$v['id'] = intval($v['id']);
				$v['aid'] = intval($v['aid']);
				$v['bid'] = intval($v['bid']);
				$v['auth_status'] = intval($v['auth_status']);
				//field 与 templet 都是拼字符串插进 innerHTML：三个自由文本列必须转义后下发，原始值只留在 JSON 里
				$v['account_name_html'] = htmlspecialchars((string)$v['account_name'],ENT_QUOTES,'UTF-8');
				$v['external_account_id_html'] = htmlspecialchars((string)$v['external_account_id'],ENT_QUOTES,'UTF-8');
				$v['remark_html'] = htmlspecialchars((string)$v['remark'],ENT_QUOTES,'UTF-8');
				//platform 受白名单约束，但历史脏值/手改库仍可能带标签：兜底分支就地转义（视图直接消费该值）
				$v['platform_text'] = isset(self::$platformMap[$v['platform']]) ? self::$platformMap[$v['platform']] : htmlspecialchars((string)$v['platform'],ENT_QUOTES,'UTF-8');
				$v['auth_text'] = isset(self::$authMap[intval($v['auth_status'])]) ? self::$authMap[intval($v['auth_status'])] : '未授权';
				$v['last_check_text'] = $v['last_check_time'] ? date('Y-m-d H:i',$v['last_check_time']) : '';
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
		}
		View::assign('platformMap',self::$platformMap);
		View::assign('authMap',self::$authMap);
		return View::fetch();
	}

	/**
	 * 新增/编辑
	 */
	public function edit(){
		if(input('param.id')){
			$info = Db::name('ga_account')->where('aid',aid)->where('bid',bid)->where('id',input('param.id/d'))->find();
			//弹层是 iframe：返回裸 JSON 会显示成一串花括号文本，用户既看不懂也关不掉
			if(!$info) $this->gaMissing('该账号不存在，或不属于当前商户（可能已被他人删除）。');
		}else{
			$info = ['id'=>'','platform'=>'mp','account_name'=>'','external_account_id'=>'','auth_status'=>0,'remark'=>''];
		}
		//展示层转义：default_filter 为空，账号名里的引号会闭合 value 属性、备注里的 </textarea> 会截断表单；
		//原始值保持未转义，表单提交走原文，避免「控制器转一次、入库再存一份转义」
		foreach(['account_name','external_account_id','remark'] as $field){
			$info[$field.'_html'] = htmlspecialchars((string)$info[$field],ENT_QUOTES,'UTF-8');
		}
		//数值列收敛类型：{$info.id} 会进 hidden input 并参与 if 判断
		$info['id'] = intval($info['id']);
		$info['auth_status'] = intval($info['auth_status']);
		View::assign('info',$info);
		View::assign('platformMap',self::$platformMap);
		View::assign('authMap',self::$authMap);
		return View::fetch();
	}

	/**
	 * 保存（白名单字段 + 平台/状态枚举校验，未知值一律拒绝而非静默落库）
	 */
	public function save(){
		$info = input('post.info/a');
		if(!is_array($info)) return json(['status'=>0,'msg'=>'参数错误']);
		$name = trim((string)(isset($info['account_name']) ? $info['account_name'] : ''));
		if($name === '') return json(['status'=>0,'msg'=>'请填写账号名称']);
		$platform = (string)(isset($info['platform']) ? $info['platform'] : '');
		if(!isset(self::$platformMap[$platform])) return json(['status'=>0,'msg'=>'平台不在支持范围内']);
		$authStatus = intval(isset($info['auth_status']) ? $info['auth_status'] : 0);
		if(!isset(self::$authMap[$authStatus])) $authStatus = 0;
		$externalId = trim((string)(isset($info['external_account_id']) ? $info['external_account_id'] : ''));
		//同租户同平台下外部账号ID唯一：否则后续发布任务会落到两个同源账号上，统计与回执都会重复
		if($externalId !== ''){
			$dup = Db::name('ga_account')->where('aid',aid)->where('bid',bid)
				->where('platform',$platform)->where('external_account_id',$externalId)
				->where('id','<>',intval(isset($info['id']) ? $info['id'] : 0))->count();
			if($dup > 0) return json(['status'=>0,'msg'=>'该平台下已存在相同的外部账号ID']);
		}
		$data = [
			'platform' => $platform,
			'account_name' => mb_substr($name,0,100),
			'external_account_id' => mb_substr($externalId,0,191),
			'auth_status' => $authStatus,
			'remark' => mb_substr(trim((string)(isset($info['remark']) ? $info['remark'] : '')),0,255),
		];
		$id = intval(isset($info['id']) ? $info['id'] : 0);
		if($id > 0){
			//先按 aid+bid+id 校验归属：只构造 id 无法跨租户改到别人的账号
			$exists = Db::name('ga_account')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
			if(!$exists) return json(['status'=>0,'msg'=>'记录不存在或无权修改']);
			$data['update_time'] = time();
			$rows = Db::name('ga_account')->where('aid',aid)->where('bid',bid)->where('id',$id)->update($data);
			//并发删除时 update 影响 0 行；此时绝不能仍报保存成功，否则用户以为改成了
			if($rows === 0) return json(['status'=>0,'msg'=>'记录不存在或无权修改']);
			\app\common\System::plog('编辑获客平台账号'.$id.'（'.$data['account_name'].'）');
			$this->gaAudit('account',$id,'update',['platform'=>$data['platform'],'account_name'=>$data['account_name'],'auth_status'=>$data['auth_status']]);
			return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
		}
		$data['aid'] = aid;
		$data['bid'] = bid;
		$data['uid'] = uid;
		$data['create_time'] = time();
		$data['update_time'] = time();
		$newId = Db::name('ga_account')->insertGetId($data);
		\app\common\System::plog('添加获客平台账号'.$newId.'（'.$data['account_name'].'）');
		$this->gaAudit('account',$newId,'insert',['platform'=>$data['platform'],'account_name'=>$data['account_name'],'auth_status'=>$data['auth_status']]);
		return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
	}

	/**
	 * 删除（硬删：本项目无软删约定；条件限定 aid+bid，不能跨租户误删）
	 */
	public function del(){
		$ids = input('post.ids/a');
		if(!$ids || !is_array($ids)) return json(['status'=>0,'msg'=>'参数错误']);
		$ids = array_values(array_filter(array_map('intval',$ids)));
		if(!$ids) return json(['status'=>0,'msg'=>'参数错误']);
		//先取回真实归属的 id：避免把不属于本租户的 id 也写进审计日志
		$realIds = Db::name('ga_account')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->column('id');
		if(!$realIds) return json(['status'=>0,'msg'=>'没有可删除的记录']);
		Db::name('ga_account')->where('aid',aid)->where('bid',bid)->where('id','in',$realIds)->delete();
		foreach($realIds as $oneId) $this->gaAudit('account',intval($oneId),'delete');
		\app\common\System::plog('删除获客平台账号'.implode(',',$realIds));
		return json(['status'=>1,'msg'=>'删除成功']);
	}

	/**
	 * 记录缺失提示页
	 * 为什么不用 json：edit 由 layui 弹层(iframe)打开，返回 JSON 会在弹层里显示一行花括号文本，
	 * 用户既看不懂也找不到关闭入口；这里输出带关闭按钮的 HTML，保证从任何入口进来都能退出。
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