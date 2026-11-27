<?php
/**
 * 获客 · 审批中心
 * ============================================================
 * 消费 GaContent::submit() 写入的 ddwx_ga_approval 单（approval_type=single）。
 * 审批结论与内容状态必须同事务落地：
 *   只改审批单 → 内容永远停在「待审」，发布任务选不到稿件；
 *   只改内容   → 审批单变成悬空记录，事后无法还原谁在什么时候放行的。
 *
 * 超时采用「展示层派生」而不是列表接口顺手改库：
 *   1) 列表是 GET，翻页/刷新都会写库，写放大且污染审计时间线；
 *   2) 超时是对作者的结论，必须显式点「标记超时」才落 status=3；
 *      这样 approve_uid 保持 0（超时不是人工通过），责任边界更清楚。
 *
 * 数据表：ddwx_ga_approval / ddwx_ga_content（aid + bid 双重隔离）
 * 视图：app/view/ga_approval/index.html
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class GaApproval extends GaBase
{
	//审批单状态：0待审 1通过 2驳回 3超时（表契约，不得扩展取值）
	public static $statusMap = [
		0 => '待审',
		1 => '通过',
		2 => '驳回',
		3 => '超时',
	];

	//审批类型：内容模块只写 single；plan/batch 预留给发布计划与批量审批（本轮未做）
	public static $typeMap = [
		'plan' => '计划审批',
		'single' => '单条审批',
		'batch' => '批量审批',
	];

	/**
	 * 列表（layui table 数据源）
	 * 只读：任何「已超时」都只在下面派生为展示值，不回写 status。
	 */
	public function index(){
		if(request()->isAjax()){
			$where = [];
			$where[] = ['a.aid','=',aid];
			$where[] = ['a.bid','=',bid];
			//status 允许为 0（待审），不能用 if($v) 判断
			$status = input('param.status');
			if($status !== null && $status !== '') $where[] = ['a.status','=',intval($status)];

			//联查内容标题：审批单只存 content_id，列表若不联查就得每行发一次查询
			$count = Db::name('ga_approval')->alias('a')
				->leftJoin('ga_content c','a.content_id = c.id AND c.aid = a.aid AND c.bid = a.bid')
				->where($where)->count();
			$datalist = Db::name('ga_approval')->alias('a')
				->leftJoin('ga_content c','a.content_id = c.id AND c.aid = a.aid AND c.bid = a.bid')
				->where($where)
				->field('a.id,a.content_id,a.task_id,a.approval_type,a.submit_uid,a.approve_uid,a.status,a.timeout_time,a.remark,a.version,a.create_time,a.update_time,c.title as content_title')
				->order('a.id desc')
				->page(input('param.page/d',1),input('param.limit/d',20))
				->select()->toArray();

			//提交人/审批人一次性批量翻译成账号，避免 N+1；账号被删则回退显示 UID
			$uids = [];
			foreach($datalist as $row){
				if(intval($row['submit_uid']) > 0) $uids[] = intval($row['submit_uid']);
				if(intval($row['approve_uid']) > 0) $uids[] = intval($row['approve_uid']);
			}
			$nameMap = [];
			if($uids){
				try{
					//admin_user 同样按 aid+bid 隔离：同名账号在不同商户是不同的人，不能互相翻译
					$nameMap = Db::name('admin_user')->where('aid',aid)->where('bid',bid)->where('id','in',array_values(array_unique($uids)))->column('un','id');
				}catch(\Throwable $e){
					$nameMap = [];
				}
			}

			$now = time();
			foreach($datalist as &$v){
				$sid = intval($v['status']);
				$timeoutTime = intval($v['timeout_time']);
				$v['status_text'] = isset(self::$statusMap[$sid]) ? self::$statusMap[$sid] : '未知';
				//派生字段：原始 status 仍是 0，前端据此只换徽标与按钮，不信任展示层做过写操作
				$v['is_timeout'] = ($sid === 0 && $timeoutTime > 0 && $timeoutTime < $now);
				$v['timeout_text'] = $timeoutTime > 0 ? date('Y-m-d H:i',$timeoutTime) : '';
				//字典兜底走库内原值，必须转义后才能进表格 HTML
				$v['type_text'] = isset(self::$typeMap[$v['approval_type']]) ? self::$typeMap[$v['approval_type']] : htmlspecialchars((string)$v['approval_type'],ENT_QUOTES,'UTF-8');
				$v['content_title'] = htmlspecialchars((string)(isset($v['content_title']) ? $v['content_title'] : ''),ENT_QUOTES,'UTF-8');
				$v['submit_name'] = isset($nameMap[intval($v['submit_uid'])]) ? htmlspecialchars((string)$nameMap[intval($v['submit_uid'])],ENT_QUOTES,'UTF-8') : 'UID '.intval($v['submit_uid']);
				$v['approve_name'] = isset($nameMap[intval($v['approve_uid'])]) ? htmlspecialchars((string)$nameMap[intval($v['approve_uid'])],ENT_QUOTES,'UTF-8') : '';
				$v['create_time_text'] = $v['create_time'] ? date('Y-m-d H:i',$v['create_time']) : '';
				$v['update_time_text'] = $v['update_time'] ? date('Y-m-d H:i',$v['update_time']) : '';
				$v['remark'] = htmlspecialchars((string)$v['remark'],ENT_QUOTES,'UTF-8');
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
		}
		View::assign('statusMap',self::$statusMap);
		return View::fetch();
	}

	/**
	 * 通过：仅待审单可操作；审批单与内容一起改，避免「审批过了但内容还待审」
	 */
	public function approve(){
		$id = intval(input('post.id'));
		if($id <= 0) return json(['status'=>0,'msg'=>'参数错误']);
		$row = Db::name('ga_approval')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$row) return json(['status'=>0,'msg'=>'审批单不存在或无权操作']);
		if(intval($row['status']) !== 0) return json(['status'=>0,'msg'=>'该审批单已处理，请刷新列表']);

		try{
			Db::startTrans();
			$now = time();
			//status=0 作为乐观锁：两人同时点通过时，只有一个人能把单据从待审改走
			$rows = Db::name('ga_approval')->where('aid',aid)->where('bid',bid)->where('id',$id)->where('status',0)
				->update(['status'=>1,'approve_uid'=>uid,'update_time'=>$now]);
			if($rows === 0){
				Db::rollback();
				return json(['status'=>0,'msg'=>'该审批单已被他人处理，请刷新列表']);
			}
			//内容只能从「待审(1)」推进到「已通过(2)」：不带 status 前置条件时，
			//脏数据或并发场景会把已发布(4)的稿件反向拉回已通过，造成重复发布
			if(intval($row['content_id']) > 0){
				$cRows = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',intval($row['content_id']))
					->where('status',1)
					->update(['status'=>2,'update_time'=>$now]);
				if($cRows === 0){
					//审批单一起回滚：否则出现「审批通过但内容没放行」的悬空记录
					Db::rollback();
					return json(['status'=>0,'msg'=>'内容状态已变更，请刷新后重试']);
				}
			}
			$this->gaAudit('approval',$id,'approve',[
				'content_id' => intval($row['content_id']),
				'version' => intval($row['version']),
				'content_status' => 2,
			]);
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA approval approve failed: '.$e->getMessage(),'ga_approval');
			return json(['status'=>0,'msg'=>'操作失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客审批通过'.$id);
		return json(['status'=>1,'msg'=>'审批已通过，内容状态已置为「已通过」']);
	}

	/**
	 * 驳回：意见必填。没有原因的驳回会让作者无从修改，也会让审计记录失去价值
	 */
	public function reject(){
		$id = intval(input('post.id'));
		if($id <= 0) return json(['status'=>0,'msg'=>'参数错误']);
		$remark = trim((string)input('post.remark'));
		if($remark === '') return json(['status'=>0,'msg'=>'请填写驳回意见：需要说明具体修改点']);
		$remark = mb_substr($remark,0,500);

		$row = Db::name('ga_approval')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$row) return json(['status'=>0,'msg'=>'审批单不存在或无权操作']);
		if(intval($row['status']) !== 0) return json(['status'=>0,'msg'=>'该审批单已处理，请刷新列表']);

		try{
			Db::startTrans();
			$now = time();
			$rows = Db::name('ga_approval')->where('aid',aid)->where('bid',bid)->where('id',$id)->where('status',0)
				->update(['status'=>2,'approve_uid'=>uid,'remark'=>$remark,'update_time'=>$now]);
			if($rows === 0){
				Db::rollback();
				return json(['status'=>0,'msg'=>'该审批单已被他人处理，请刷新列表']);
			}
			//同样只能从「待审(1)」推进到「已驳回(3)」，避免覆盖别人已放行或已发布的结果
			if(intval($row['content_id']) > 0){
				$cRows = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',intval($row['content_id']))
					->where('status',1)
					->update(['status'=>3,'update_time'=>$now]);
				if($cRows === 0){
					Db::rollback();
					return json(['status'=>0,'msg'=>'内容状态已变更，请刷新后重试']);
				}
			}
			$this->gaAudit('approval',$id,'reject',[
				'content_id' => intval($row['content_id']),
				'version' => intval($row['version']),
				'remark' => $remark,
				'content_status' => 3,
			]);
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA approval reject failed: '.$e->getMessage(),'ga_approval');
			return json(['status'=>0,'msg'=>'操作失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客审批驳回'.$id);
		return json(['status'=>1,'msg'=>'已驳回，内容状态已置为「已驳回」']);
	}

	/**
	 * 标记超时：只有「待审 + 已过超时时间」才允许。
	 * 不改内容状态：超时只是关闭审批单，内容状态机由内容工厂负责，
	 * 审批中心越权改写会让「已驳回/已通过」的语义被稀释。
	 */
	public function markTimeout(){
		$id = intval(input('post.id'));
		if($id <= 0) return json(['status'=>0,'msg'=>'参数错误']);
		$row = Db::name('ga_approval')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$row) return json(['status'=>0,'msg'=>'审批单不存在或无权操作']);
		if(intval($row['status']) !== 0) return json(['status'=>0,'msg'=>'该审批单已处理，请刷新列表']);

		$now = time();
		$timeoutTime = intval($row['timeout_time']);
		if($timeoutTime <= 0 || $timeoutTime > $now){
			return json(['status'=>0,'msg'=>'该审批单尚未超时，不能标记超时']);
		}

		try{
			Db::startTrans();
			//approve_uid 保持 0：超时不是人工审批结论，不能冒用当前操作人作为审批人
			$rows = Db::name('ga_approval')->where('aid',aid)->where('bid',bid)->where('id',$id)
				->where('status',0)->where('timeout_time','>',0)->where('timeout_time','<',$now)
				->update(['status'=>3,'update_time'=>$now]);
			if($rows === 0){
				Db::rollback();
				return json(['status'=>0,'msg'=>'该审批单已被他人处理，请刷新列表']);
			}
			$this->gaAudit('approval',$id,'timeout',[
				'content_id' => intval($row['content_id']),
				'timeout_time' => $timeoutTime,
				//明确记录内容状态未被本动作改写，避免事后误以为超时会自动驳回内容
				'content_status' => 'unchanged',
			]);
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA approval timeout failed: '.$e->getMessage(),'ga_approval');
			return json(['status'=>0,'msg'=>'操作失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客审批标记超时'.$id);
		return json(['status'=>1,'msg'=>'已标记超时']);
	}
}