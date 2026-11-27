<?php
/**
 * 获客 · GEO 监测（手工采样 + 引用解析）
 * ============================================================
 * 本轮定位：真实的多引擎采样尚未接入（P1 才做 API 侧探针）。
 * 本模块做的是「可落库的手工采样」：运营把各引擎 App/网页里的实际回答整段粘进来，
 * 系统落库后顺手把回答里的外链抽出来、判定是否自家站点。
 * 因此所有指标只能当趋势参考——API 侧结果不等于 App 侧真实回答，页面不对外承诺绝对值。
 *
 * 数据表（结构以 install/ga_tables.sql 为准，本模块不改表结构）：
 *   ddwx_ga_prompt   —— 与内容工厂共用同一张表。本模块只读写 prompt_type='geo_question' 的记录，
 *                       title=问题文本、content=补充说明/期望答案要点，
 *                       platform/lang/version/status 一律保持原义（内容工厂仍按 status=1、id 倒序取最新）。
 *   ddwx_ga_sample   —— 采样留档：问题、引擎、模型、回答原文、回答哈希、采样时间、成本。
 *   ddwx_ga_citation —— 回答里出现的链接明细：域名、URL、是否自有、出现序号。
 *
 * 租户隔离：本模块不封装 scope 方法，每条读写都在调用处显式带上租户条件，便于逐个审查：
 *   ddwx_ga_prompt / ddwx_ga_sample / ddwx_ga_citation 三表在 install/ga_tables.sql 里只有 aid、没有 bid 列，
 *   因此一律用 where('aid', aid) 隔离；若强行 where('bid', bid) 会因列不存在直接抛 SQL 异常、页面白屏。
 *   bid/uid 维度只随 gaAudit() 落到 ddwx_ga_audit_log（该表带 bid/uid，审计链路不丢租户信息）。
 *
 * 视图：app/view/ga_geo/{index,prompt,sample,detail}.html
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class GaGeo extends GaBase
{
	/** 提示词类型：内容工厂按 status=1、id 倒序取最新，用 prompt_type 区分用途，两类模板互不串味 */
	const PROMPT_TYPE = 'geo_question';

	/** 引用类型初值：本轮不区分链接/品牌/提及，P1 引入分类规则后再细分 */
	const CITE_TYPE_UNCUT = '未分类';

	/** 单条采样最多落库的引用条数：防止一条回答里塞上百个链接把明细表撑爆 */
	const MAX_CITE_PER_SAMPLE = 200;

	/** 单条回答允许的最大字符数：mediumtext 装得下，但正则匹配与内存会先扛不住，超限直接拒绝 */
	const MAX_ANSWER_CHARS = 200000;

	/**
	 * 引擎字典：问题集的 platform 与采样的 engine 共用同一套 key。
	 * 共用而不是各写一套，是为了让「问题按平台筛选」与「按引擎统计」口径一致，
	 * 不会出现「豆包 / doubao / DouBao」三种叫法把统计拆成三份。
	 */
	public static $engineMap = [
		'doubao' => '豆包',
		'deepseek' => 'DeepSeek',
		'kimi' => 'Kimi',
		'yuanbao' => '元宝',
		'wenxin' => '文心',
		'tongyi' => '通义',
		'general' => '通用',
	];

	/** 状态：与 ddwx_ga_prompt.status 注释一致（1启用 0停用） */
	public static $statusMap = [1 => '启用', 0 => '停用'];

	/**
	 * 主页面：问题集 / 采样记录 / 统计 三个分区
	 * 为什么列表数据也走本 action：layui table 的 url 就是当前页地址，
	 * 与项目其它列表页保持一致；采样列表与统计放在独立 action，
	 * 避免同一个 URL 靠 act 参数分叉出三种返回结构，排查时更难读。
	 */
	public function index(){
		if(request()->isAjax()){
			return $this->promptList();
		}
		View::assign('engineMap',self::$engineMap);
		View::assign('statusMap',self::$statusMap);
		// GEO 分闸只作提示、不做拦截：分闸的语义是「P1 的自动采样是否运行」，
		// 本轮是人工录入，关着开关也应该能先把问题集与样本录进去做验证。
		View::assign('geoEnabled',intval($this->gaSetting()['geo_enabled']) === 1);
		return View::fetch();
	}

	/**
	 * 采样列表（layui table 数据源，独立 URL）
	 */
	public function samples(){
		$where = [['aid','=',aid]];
		$keyword = trim((string)input('param.keyword'));
		if($keyword !== '') $where[] = ['question|answer','like','%'.$keyword.'%'];
		$engine = (string)input('param.engine');
		if($engine !== '' && isset(self::$engineMap[$engine])) $where[] = ['engine','=',$engine];
		try{
			$count = Db::name('ga_sample')->where($where)->count();
			$datalist = Db::name('ga_sample')->where($where)->order('id desc')
				->field('id,prompt_id,engine,model_name,question,answer,sample_time,cost')
				->page(input('param.page/d',1),input('param.limit/d',20))->select()->toArray();
			// 引用数按当前页的样本 id 一次性取回：逐行 count 会变成 N+1 次查询
			$citeMap = $this->citeCountMap(array_column($datalist,'id'));
		}catch(\Throwable $e){
			// 未导 install/ga_tables.sql 时给空列表 + 中文提示，不能抛致命错误把页面打成白屏
			writeLog('GA geo sample list failed: '.$e->getMessage(),'ga_geo');
			return json(['code'=>0,'msg'=>'数据表不存在，请先导入 install/ga_tables.sql','count'=>0,'data'=>[]]);
		}
		foreach($datalist as &$v){
			// engine 理论上受白名单约束，但历史脏值/手改库仍可能带标签：展示前统一转义
			$v['engine_text'] = isset(self::$engineMap[$v['engine']]) ? self::$engineMap[$v['engine']] : ($v['engine'] !== '' ? $v['engine'] : '未填写');
			$v['engine_text_html'] = htmlspecialchars((string)$v['engine_text'],ENT_QUOTES,'UTF-8');
			// model_name 是人工输入，列表 templet 直接拼 innerHTML：必须转义后再下发，
			// 否则把 <img onerror=...> 之类塞进「模型名」就能在列表页执行脚本（存储型 XSS）
			$v['model_name'] = (string)$v['model_name'];
			$v['model_name_html'] = htmlspecialchars($v['model_name'],ENT_QUOTES,'UTF-8');
			// 展示层转义：table 的 templet 是拼字符串插进 DOM 的，不转义会把用户输入里的标签当 HTML 执行
			$v['question_html'] = htmlspecialchars((string)$v['question'],ENT_QUOTES,'UTF-8');
			$v['answer_brief_html'] = htmlspecialchars($this->gaAnswerBrief((string)$v['answer']),ENT_QUOTES,'UTF-8');
			$v['cite_count'] = isset($citeMap[intval($v['id'])]) ? intval($citeMap[intval($v['id'])]) : 0;
			$v['sample_time_text'] = $v['sample_time'] ? date('Y-m-d H:i',$v['sample_time']) : '';
			unset($v['answer']); // 回答全文只在详情弹层里给，列表不背着几十 KB 的正文跑
		}
		unset($v);
		return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
	}

	/**
	 * 统计（同页面下方，不引第三方图表库：全是数字与表格，服务端算好直接返回 JSON）
	 * 口径固定写在视图的「统计口径」区块里，避免口径只活在代码注释里、运营看不见。
	 */
	public function stats(){
		$out = [
			'sample_total' => 0,
			'sample_30d' => 0,
			'citation_total' => 0,
			'self_ratio' => null,
			'engine_count' => 0,
			'top' => [],
			'engines' => [],
		];
		try{
			$now = time();
			$out['sample_total'] = Db::name('ga_sample')->where('aid',aid)->count();
			// 「近 30 天」按 sample_time（采样发生时间）而不是 create_time（录入时间）：
			// 补录昨天的采样不该被算成今天的量
			$out['sample_30d'] = Db::name('ga_sample')->where('aid',aid)
				->where('sample_time','>=',$now - 30 * 86400)->count();
			$out['citation_total'] = Db::name('ga_citation')->where('aid',aid)->count();
			$selfCnt = Db::name('ga_citation')->where('aid',aid)->where('is_self',1)->count();
			// 占比按「引用条数」算而不是按域名去重：一次回答里同一域名出现 5 次就是 5 次曝光，
			// 按域名去重会把高频曝光的站点权重压平，反而不像可引用性指标
			if($out['citation_total'] > 0){
				$out['self_ratio'] = round($selfCnt * 100 / $out['citation_total'],1);
			}
			$out['engine_count'] = Db::name('ga_sample')->where('aid',aid)->where('engine','<>','')->count('DISTINCT engine');

			// TOP 域名：同一域名（host）聚合，取引用条数前 10
			$top = Db::name('ga_citation')->where('aid',aid)
				->field('domain,COUNT(*) AS cnt,MIN(create_time) AS first_time,MAX(is_self) AS self_flag')
				->group('domain')->order('cnt DESC')->limit(10)->select()->toArray();
			foreach($top as &$t){
				$t['cnt'] = intval($t['cnt']);
				$t['is_self'] = intval($t['self_flag']) === 1 ? 1 : 0;
				// 「首次出现」= 该域名最早一条引用的入库时间（不是它在互联网上的首次出现时间）
				$t['first_time_text'] = $t['first_time'] ? date('Y-m-d H:i',$t['first_time']) : '';
			}
			unset($t);
			$out['top'] = $top;

			// 按引擎：样本数与引用数一次算完。
			// 用 LEFT JOIN 而不是分表查询，是为了让「零引用的引擎」也能出现在列表里（样本数>0、引用数=0）。
			// ON 里同时带 c.aid = s.aid 是纵深防御：即使 sample_id 全局唯一、实际不会串租户，
			// 也让联查两侧都受租户条件约束，日后改成按 id 段/分库时不会漏。
			// 注意 TP6 会按第一个 '=' 把 ON 拆成两段做字段名处理、后半段原样输出，
			// 因此 'c.sample_id = s.id AND c.aid = s.aid' 生成的是合法的单条件 ON。
			$engines = Db::name('ga_sample')->alias('s')
				->leftJoin('ga_citation c','c.sample_id = s.id AND c.aid = s.aid')
				->where('s.aid',aid)
				->field('s.engine,COUNT(DISTINCT s.id) AS sample_cnt,COUNT(c.id) AS cite_cnt')
				->group('s.engine')->order('sample_cnt DESC')->select()->toArray();
			foreach($engines as &$e){
				$sampleCnt = intval($e['sample_cnt']);
				$citeCnt = intval($e['cite_cnt']);
				$e['sample_cnt'] = $sampleCnt;
				$e['cite_cnt'] = $citeCnt;
				$e['engine_text'] = isset(self::$engineMap[$e['engine']]) ? self::$engineMap[$e['engine']] : ($e['engine'] !== '' ? $e['engine'] : '未填写');
				// 平均引用数分母用样本数（含 0 引用的样本），否则会把答案「变干净」误读成引用变多
				$e['avg_cite'] = $sampleCnt > 0 ? round($citeCnt / $sampleCnt,2) : 0;
			}
			unset($e);
			$out['engines'] = $engines;
		}catch(\Throwable $e){
			writeLog('GA geo stats failed: '.$e->getMessage(),'ga_geo');
			return json(['code'=>0,'msg'=>'数据表不存在，统计暂不可用','data'=>$out]);
		}
		return json(['code'=>0,'msg'=>'ok','data'=>$out]);
	}

	/**
	 * 问题新增/编辑页（弹层 iframe）
	 */
	public function prompt(){
		$id = input('param.id/d',0);
		if($id > 0){
			try{
				$info = Db::name('ga_prompt')->where('aid',aid)->where('prompt_type',self::PROMPT_TYPE)->where('id',$id)->find();
			}catch(\Throwable $e){
				$this->gaMissing('数据表 ddwx_ga_prompt 不存在，请先导入 install/ga_tables.sql。');
			}
			// 弹层是 iframe：返回裸 JSON 会在弹层里显示成一串花括号文本，用户既看不懂也关不掉
			if(!$info) $this->gaMissing('该问题不存在，或不属于当前商户（可能已被他人删除）。');
			// default_filter 为空，模板里直接输出会把标题里的引号/尖括号打断表单，展示层先转义
			$info['title'] = htmlspecialchars((string)$info['title'],ENT_QUOTES,'UTF-8');
			$info['content'] = htmlspecialchars((string)$info['content'],ENT_QUOTES,'UTF-8');
			// lang/version 是写进 <input value=""> 属性的短标识符：用字符白名单收敛而不是转义，
			// 既避免历史脏值打破属性，也保证界面上看到的就是库里存的值
			$info['lang'] = $this->gaTagText((string)$info['lang'],'zh');
			$info['version'] = $this->gaTagText((string)$info['version'],'v1');
		}else{
			$info = [
				'id' => 0,
				'title' => '',
				'content' => '',
				'platform' => '',
				'lang' => 'zh',
				'version' => 'v1',
				'status' => 1,
			];
		}
		View::assign('info',$info);
		View::assign('engineMap',self::$engineMap);
		return View::fetch();
	}

	/**
	 * 问题保存（白名单字段 + 枚举收敛）
	 * 只写 prompt_type='geo_question' 的行；编辑时同样带类型条件，避免构造 id 把内容工厂的模板改成问题
	 */
	public function promptSave(){
		$info = input('post.info/a');
		if(!is_array($info)) return json(['status'=>0,'msg'=>'参数错误']);
		$title = trim((string)(isset($info['title']) ? $info['title'] : ''));
		if($title === '') return json(['status'=>0,'msg'=>'请填写问题文本']);
		$platform = trim((string)(isset($info['platform']) ? $info['platform'] : ''));
		// 空 = 通用/不限平台（与 ddwx_ga_prompt.platform 注释「空=通用」一致），非空必须是字典内取值
		if($platform !== '' && !isset(self::$engineMap[$platform])) return json(['status'=>0,'msg'=>'平台不在支持范围内']);
		$lang = trim((string)(isset($info['lang']) ? $info['lang'] : ''));
		$version = trim((string)(isset($info['version']) ? $info['version'] : ''));
		$content = (string)(isset($info['content']) ? $info['content'] : '');
		$data = [
			'title' => mb_substr($title,0,191),
			// content 为 text(65535 字节)：中文按 3 字节/字算，20000 字≈60KB，留出余量避免严格模式下写库报错
			'content' => mb_substr($content,0,20000),
			'platform' => mb_substr($platform,0,32),
			// 语言/版本只收标识符字符：它们会原样出现在表单属性与统计分组里，
			// 放任任意字符既无业务意义，又给回显埋 XSS 隐患
			'lang' => mb_substr($this->gaTagText($lang,'zh'),0,16),
			'version' => mb_substr($this->gaTagText($version,'v1'),0,32),
			// status 只认 0/1：其它值一律按启用处理，避免脏值让问题在内容工厂里「消失」
			'status' => (isset($info['status']) && intval($info['status']) === 0) ? 0 : 1,
		];
		$id = intval(isset($info['id']) ? $info['id'] : 0);
		try{
			if($id > 0){
				$exists = Db::name('ga_prompt')->where('aid',aid)->where('prompt_type',self::PROMPT_TYPE)->where('id',$id)->find();
				if(!$exists) return json(['status'=>0,'msg'=>'记录不存在或无权修改']);
				$data['update_time'] = time();
				$rows = Db::name('ga_prompt')->where('aid',aid)->where('prompt_type',self::PROMPT_TYPE)->where('id',$id)->update($data);
				// 0 行有两种可能：并发删除，或同一秒内重复提交且内容完全一致；再查一次区分二者
				if($rows === 0){
					$still = Db::name('ga_prompt')->where('aid',aid)->where('prompt_type',self::PROMPT_TYPE)->where('id',$id)->find();
					if(!$still) return json(['status'=>0,'msg'=>'记录不存在或无权修改']);
				}
				\app\common\System::plog('编辑GEO问题'.$id.'（'.$data['title'].'）');
				$this->gaAudit('geo_prompt',$id,'update',['platform'=>$data['platform'],'lang'=>$data['lang'],'version'=>$data['version'],'status'=>$data['status']]);
				return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
			}
			$data['aid'] = aid;
			$data['prompt_type'] = self::PROMPT_TYPE;
			$data['create_time'] = time();
			$data['update_time'] = time();
			$newId = Db::name('ga_prompt')->insertGetId($data);
		}catch(\Throwable $e){
			writeLog('GA geo prompt save failed: '.$e->getMessage(),'ga_geo');
			return json(['status'=>0,'msg'=>'保存失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('添加GEO问题'.$newId.'（'.$data['title'].'）');
		$this->gaAudit('geo_prompt',$newId,'insert',['platform'=>$data['platform'],'lang'=>$data['lang'],'version'=>$data['version'],'status'=>$data['status']]);
		return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
	}

	/**
	 * 问题删除：仅限本 aid 且 prompt_type='geo_question'
	 * 有采样引用时先让前端二次确认（need_confirm），确认后才真正删；
	 * 删除问题不级联删采样——采样是「当时引擎怎么回答」的留档证据，
	 * 问题没了也应当能回看历史回答，否则趋势会断档。
	 */
	public function promptDel(){
		$ids = input('post.ids/a');
		if(!$ids || !is_array($ids)) return json(['status'=>0,'msg'=>'参数错误']);
		$ids = array_values(array_filter(array_map('intval',$ids)));
		if(!$ids) return json(['status'=>0,'msg'=>'参数错误']);
		try{
			// 先取回真实归属的 id：不属于本租户/非问题类型的 id 既不删也不写审计
			$realIds = Db::name('ga_prompt')->where('aid',aid)->where('prompt_type',self::PROMPT_TYPE)
				->where('id','in',$ids)->column('id');
			if(!$realIds) return json(['status'=>0,'msg'=>'没有可删除的问题']);
			$sampleCnt = Db::name('ga_sample')->where('aid',aid)->where('prompt_id','in',$realIds)->count();
			if($sampleCnt > 0 && intval(input('post.force/d',0)) !== 1){
				return json([
					'status' => 0,
					'msg' => '该问题已有 '.$sampleCnt.' 条采样，确认删除？',
					'need_confirm' => 1,
					'sample_count' => $sampleCnt,
				]);
			}
			Db::name('ga_prompt')->where('aid',aid)->where('prompt_type',self::PROMPT_TYPE)->where('id','in',$realIds)->delete();
		}catch(\Throwable $e){
			writeLog('GA geo prompt delete failed: '.$e->getMessage(),'ga_geo');
			return json(['status'=>0,'msg'=>'删除失败：数据表不存在或不可写']);
		}
		foreach($realIds as $oneId) $this->gaAudit('geo_prompt',intval($oneId),'delete',['sample_kept'=>true]);
		\app\common\System::plog('删除GEO问题'.implode(',',$realIds));
		return json(['status'=>1,'msg'=>'删除成功']);
	}

	/**
	 * 采样录入页（弹层 iframe）
	 * prompt_id 支持从问题列表带过来，进入后问题文本已预填，减少一次复制粘贴。
	 */
	public function sample(){
		$promptId = input('param.prompt_id/d',0);
		$promptList = $this->promptOptions();
		$question = '';
		$engine = '';
		if($promptId > 0){
			foreach($promptList as $p){
				if(intval($p['id']) === $promptId){
					$question = $p['title'];
					$engine = (string)$p['platform'];
					break;
				}
			}
		}
		$info = [
			'id' => 0,
			'prompt_id' => $promptId,
			'engine' => isset(self::$engineMap[$engine]) ? $engine : '',
			'model_name' => '',
			// 文本域里先转义：问题里带引号或 </textarea> 会把表单截断
			'question' => htmlspecialchars($question,ENT_QUOTES,'UTF-8'),
			'answer' => '',
			'sample_time' => date('Y-m-d H:i:s'),
			'cost' => '0',
		];
		View::assign('info',$info);
		View::assign('promptList',$promptList);
		View::assign('engineMap',self::$engineMap);
		return View::fetch();
	}

	/**
	 * 采样保存：先落库主记录，再在同一请求内抽引用。
	 * 抽取/写明细失败不允许影响主记录——回答原文是最贵的资产（人工粘贴），
	 * 明细只是派生数据，可以事后重算；因此两段分开 try/catch。
	 */
	public function sampleSave(){
		$info = input('post.info/a');
		if(!is_array($info)) return json(['status'=>0,'msg'=>'参数错误']);
		$promptId = intval(isset($info['prompt_id']) ? $info['prompt_id'] : 0);
		if($promptId <= 0) return json(['status'=>0,'msg'=>'请选择问题']);
		$engine = trim((string)(isset($info['engine']) ? $info['engine'] : ''));
		if(!isset(self::$engineMap[$engine])) return json(['status'=>0,'msg'=>'请选择采集引擎']);
		$answer = trim((string)(isset($info['answer']) ? $info['answer'] : ''));
		if($answer === '') return json(['status'=>0,'msg'=>'请粘贴回答全文']);
		if(mb_strlen($answer,'UTF-8') > self::MAX_ANSWER_CHARS){
			return json(['status'=>0,'msg'=>'回答过长（超过 '.self::MAX_ANSWER_CHARS.' 字符），请分段录入']);
		}
		$answerHash = md5($answer);
		$sampleTime = $this->gaParseTime(isset($info['sample_time']) ? $info['sample_time'] : '',time());
		// 采样时间晚于当前时间一天以上，基本是手误填了年份；这类脏数据会直接扭曲「近 30 天」口径
		if($sampleTime > time() + 86400) return json(['status'=>0,'msg'=>'采样时间不能晚于当前时间']);
		$cost = round((float)(isset($info['cost']) ? $info['cost'] : 0),4);
		if($cost < 0) $cost = 0;
		if($cost > 999999) $cost = 999999;
		try{
			// 问题必须属于本 aid 且类型正确：下拉可被伪造，后端再校验一次归属
			$prompt = Db::name('ga_prompt')->where('aid',aid)->where('prompt_type',self::PROMPT_TYPE)->where('id',$promptId)->find();
			if(!$prompt) return json(['status'=>0,'msg'=>'该问题不存在或不属于当前商户，请先刷新问题下拉']);
			// 去重：同 aid + 问题 + 引擎 + 回答哈希视为同一条样本，重复录入只会把平均值稀释
			$dup = Db::name('ga_sample')->where('aid',aid)->where('prompt_id',$promptId)
				->where('engine',$engine)->where('answer_hash',$answerHash)->find();
			if($dup){
				return json(['status'=>0,'msg'=>'该问题在「'.self::$engineMap[$engine].'」下已存在完全相同的回答（采样 ID '.$dup['id'].'），已拒绝重复录入']);
			}
			$question = trim((string)(isset($info['question']) ? $info['question'] : ''));
			if($question === '') $question = (string)$prompt['title'];
			$data = [
				'aid' => aid,
				'prompt_id' => $promptId,
				'engine' => mb_substr($engine,0,32),
				'model_name' => mb_substr(trim((string)(isset($info['model_name']) ? $info['model_name'] : '')),0,64),
				'question' => mb_substr($question,0,500),
				'answer' => $answer,
				'answer_hash' => $answerHash,
				'sample_time' => $sampleTime,
				'cost' => $cost,
				'create_time' => time(),
			];
			$sampleId = Db::name('ga_sample')->insertGetId($data);
		}catch(\Throwable $e){
			writeLog('GA geo sample save failed: '.$e->getMessage(),'ga_geo');
			return json(['status'=>0,'msg'=>'保存失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		// 引用抽取放在主记录落库之后：即使这里失败，回答也不会丢
		$citeCount = $this->gaExtractCitations($sampleId,$answer);
		\app\common\System::plog('添加GEO采样'.$sampleId.'（'.$data['question'].'）');
		$this->gaAudit('geo_sample',$sampleId,'insert',[
			'prompt_id' => $promptId,
			'engine' => $engine,
			'citation_count' => $citeCount,
			'answer_hash' => $answerHash,
		]);
		$msg = $citeCount > 0
			? '保存成功，已解析 '.$citeCount.' 条引用'
			: '保存成功（本次回答未发现 http/https 链接，引用数为 0）';
		return json(['status'=>1,'msg'=>$msg,'url'=>(string)url('index'),'id'=>$sampleId,'citation_count'=>$citeCount]);
	}

	/**
	 * 采样删除：先删引用再删样本，条件都带 aid，不能跨租户误删
	 * 为什么用事务：明细是样本的派生数据，留一半会造成「详情里引用了别的样本」的错觉
	 */
	public function sampleDel(){
		$ids = input('post.ids/a');
		if(!$ids || !is_array($ids)) return json(['status'=>0,'msg'=>'参数错误']);
		$ids = array_values(array_filter(array_map('intval',$ids)));
		if(!$ids) return json(['status'=>0,'msg'=>'参数错误']);
		try{
			$realIds = Db::name('ga_sample')->where('aid',aid)->where('id','in',$ids)->column('id');
			if(!$realIds) return json(['status'=>0,'msg'=>'没有可删除的采样记录']);
			Db::startTrans();
			Db::name('ga_citation')->where('aid',aid)->where('sample_id','in',$realIds)->delete();
			Db::name('ga_sample')->where('aid',aid)->where('id','in',$realIds)->delete();
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA geo sample delete failed: '.$e->getMessage(),'ga_geo');
			return json(['status'=>0,'msg'=>'删除失败：数据表不存在或不可写']);
		}
		foreach($realIds as $oneId) $this->gaAudit('geo_sample',intval($oneId),'delete');
		\app\common\System::plog('删除GEO采样'.implode(',',$realIds));
		return json(['status'=>1,'msg'=>'删除成功（引用明细已一并删除）']);
	}

	/**
	 * 采样详情（弹层 iframe）：回答全文 + 该样本的引用列表
	 */
	public function detail(){
		$id = input('param.id/d',0);
		$info = null;
		$cites = [];
		try{
			$info = Db::name('ga_sample')->where('aid',aid)->where('id',$id)->find();
			if($info){
				$cites = Db::name('ga_citation')->where('aid',aid)->where('sample_id',$id)
					->order('rank_no asc,id asc')->select()->toArray();
			}
		}catch(\Throwable $e){
			$info = null;
			$cites = [];
		}
		if(!$info) $this->gaMissing('该采样记录不存在，或不属于当前商户（可能已被他人删除）。');
		$info['engine_text'] = isset(self::$engineMap[$info['engine']]) ? self::$engineMap[$info['engine']] : ($info['engine'] !== '' ? $info['engine'] : '未填写');
		// 模板 default_filter 为空，engine_text 可能是库里的非白名单原值：进 HTML 前转义
		$info['engine_text_html'] = htmlspecialchars((string)$info['engine_text'],ENT_QUOTES,'UTF-8');
		$info['sample_time_text'] = $info['sample_time'] ? date('Y-m-d H:i:s',$info['sample_time']) : '—';
		$info['create_time_text'] = $info['create_time'] ? date('Y-m-d H:i:s',$info['create_time']) : '—';
		// 回答是外部粘贴的原文，必须整段转义后再进 <pre>，否则回答里的 HTML 会被当页面渲染
		$info['answer_html'] = htmlspecialchars((string)$info['answer'],ENT_QUOTES,'UTF-8');
		$info['question_html'] = htmlspecialchars((string)$info['question'],ENT_QUOTES,'UTF-8');
		// 模型名同样来自人工输入，回显前转义，避免 answer 里夹带的标签在事实行里生效
		$info['model_name'] = htmlspecialchars((string)$info['model_name'],ENT_QUOTES,'UTF-8');
		$selfCnt = 0;
		foreach($cites as &$c){
			// 域名/URL 是从回答正文里正则抽出来的，本质上是外部数据：进属性（href）前必须转义
			$c['domain'] = htmlspecialchars((string)$c['domain'],ENT_QUOTES,'UTF-8');
			$c['url'] = htmlspecialchars((string)$c['url'],ENT_QUOTES,'UTF-8');
			$c['self_text'] = intval($c['is_self']) === 1 ? '自有' : '站外';
			if(intval($c['is_self']) === 1) $selfCnt++;
		}
		unset($c);
		View::assign('info',$info);
		View::assign('cites',$cites);
		View::assign('selfCount',$selfCnt);
		return View::fetch();
	}

	/**
	 * 问题集列表（layui table 数据源）
	 */
	private function promptList(){
		$where = [['aid','=',aid],['prompt_type','=',self::PROMPT_TYPE]];
		$keyword = trim((string)input('param.keyword'));
		if($keyword !== '') $where[] = ['title','like','%'.$keyword.'%'];
		$platform = (string)input('param.platform');
		if($platform !== '' && isset(self::$engineMap[$platform])) $where[] = ['platform','=',$platform];
		// status 允许为 0（停用），不能用 if($v) 判断
		$status = input('param.status');
		if($status !== null && $status !== '') $where[] = ['status','=',intval($status)];
		try{
			$count = Db::name('ga_prompt')->where($where)->count();
			$datalist = Db::name('ga_prompt')->where($where)->order('id desc')
				->field('id,title,platform,lang,version,status,update_time')
				->page(input('param.page/d',1),input('param.limit/d',20))->select()->toArray();
		}catch(\Throwable $e){
			writeLog('GA geo prompt list failed: '.$e->getMessage(),'ga_geo');
			return json(['code'=>0,'msg'=>'数据表不存在，请先导入 install/ga_tables.sql','count'=>0,'data'=>[]]);
		}
		foreach($datalist as &$v){
			$v['platform_text'] = ($v['platform'] !== '' && isset(self::$engineMap[$v['platform']])) ? self::$engineMap[$v['platform']] : '通用';
			$v['status_text'] = isset(self::$statusMap[intval($v['status'])]) ? self::$statusMap[intval($v['status'])] : '未知';
			// 四个文本列都会进 templet 拼 HTML：title 是问题原文、lang/version 是人工输入，
			// 统一在下发前转义，视图只消费 *_html 字段（与已有 title_html 保持同一套做法）
			$v['title_html'] = htmlspecialchars((string)$v['title'],ENT_QUOTES,'UTF-8');
			$v['platform_text_html'] = htmlspecialchars((string)$v['platform_text'],ENT_QUOTES,'UTF-8');
			$v['lang_html'] = htmlspecialchars((string)$v['lang'],ENT_QUOTES,'UTF-8');
			$v['version_html'] = htmlspecialchars((string)$v['version'],ENT_QUOTES,'UTF-8');
			$v['update_time_text'] = $v['update_time'] ? date('Y-m-d H:i',$v['update_time']) : '';
		}
		unset($v);
		return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
	}

	/**
	 * 问题下拉数据源（含原始标题与转义标题）
	 * 原始标题给 textarea 预填用，转义标题给 data-* 属性用；
	 * 表未导入时返回空数组，页面照常渲染不报错
	 * @return array
	 */
	private function promptOptions(){
		try{
			$rows = Db::name('ga_prompt')->where('aid',aid)->where('prompt_type',self::PROMPT_TYPE)
				->where('status',1)->field('id,title,platform')->order('id desc')->limit(300)->select()->toArray();
		}catch(\Throwable $e){
			return [];
		}
		foreach($rows as &$v){
			$v['title'] = (string)$v['title'];
			$v['title_attr'] = htmlspecialchars($v['title'],ENT_QUOTES,'UTF-8');
			// platform 会写进 option 的 data-engine 属性：只允许字典内的 key，
			// 历史脏值（手改库/旧版本写入）一律置空，不让它进到 HTML 属性里
			$v['platform'] = isset(self::$engineMap[(string)$v['platform']]) ? (string)$v['platform'] : '';
		}
		unset($v);
		return $rows;
	}

	/**
	 * 当前页样本的引用条数（sample_id => 条数）
	 * @param array $sampleIds
	 * @return array
	 */
	private function citeCountMap(array $sampleIds){
		$sampleIds = array_values(array_filter(array_map('intval',$sampleIds)));
		if(!$sampleIds) return [];
		try{
			$rows = Db::name('ga_citation')->where('aid',aid)->whereIn('sample_id',$sampleIds)
				->field('sample_id,COUNT(*) AS cnt')->group('sample_id')->select()->toArray();
		}catch(\Throwable $e){
			return [];
		}
		$map = [];
		foreach($rows as $r) $map[intval($r['sample_id'])] = intval($r['cnt']);
		return $map;
	}

	/**
	 * 从回答正文抽取外链并写入 ddwx_ga_citation
	 * ------------------------------------------------------------
	 * 正则：#https?://[^\s<>"'`\[\]{}()（），。；：、！？《》【】]+#iu
	 *   - 只认带协议的链接：回答里裸写的 example.com 多半是正文描述，
	 *     混进来会把「品牌提及」误算成「引用链接」，本轮先不抽，留待 P1 用域名白名单补。
	 *   - 排除空白与中英文标点/括号：中文回答里链接常紧跟「，」「）」，
	 *     不排除会把标点吃进 URL，域名解析随之失败。
	 * 去重：同一条回答里完全相同的 URL 只记一次（rank_no 也按去重后的出现顺序）。
	 * 归属：host 与当前后台访问域名严格一致 → is_self=1，否则 0。
	 *   一个租户可能有多个对外域名（www/裸域、H5、小程序来源域名），
	 *   本轮不做域名白名单，因此这些都会被判成站外——多域名归属留待 P1。
	 * 失败兜底：整段 try/catch，异常只写文件日志，返回 0，绝不影响已落库的采样主记录。
	 * @param int $sampleId
	 * @param string $answer
	 * @return int 实际写入的引用条数
	 */
	private function gaExtractCitations($sampleId,$answer){
		$answer = (string)$answer;
		if(trim($answer) === '') return 0;
		$pattern = '#https?://[^\s<>"\'`\[\]{}()（），。；：、！？《》【】]+#iu';
		if(!preg_match_all($pattern,$answer,$matches)) return 0;
		$selfHost = $this->gaSelfHost();
		$rows = [];
		$seen = [];
		foreach($matches[0] as $raw){
			if(count($rows) >= self::MAX_CITE_PER_SAMPLE) break;
			// 去掉链接末尾常被正文带上的英文句读，否则 https://a.com/x. 会把句号当成路径一部分
			$url = rtrim($raw,".,;:!?'\"");
			if($url === '') continue;
			if(isset($seen[$url])) continue;
			$seen[$url] = true;
			// parse_url 对畸形串会返回 false，这里不抛错、直接跳过该条
			$host = parse_url($url,PHP_URL_HOST);
			if(!is_string($host) || $host === '') continue;
			$host = strtolower($host);
			$rows[] = [
				'aid' => aid,
				'sample_id' => intval($sampleId),
				'domain' => mb_substr($host,0,191),
				'url' => mb_substr($url,0,500),
				'cite_type' => self::CITE_TYPE_UNCUT,
				// 这里的一次比较决定了「自有域名占比」的全部含义：严格相等才算自家，
				// 多域名/子域归属（h5./m./小程序来源域名）需要白名单，P1 再做
				'is_self' => ($host === $selfHost) ? 1 : 0,
				'rank_no' => count($rows) + 1,
				'create_time' => time(),
			];
		}
		if(!$rows) return 0;
		try{
			Db::name('ga_citation')->insertAll($rows);
		}catch(\Throwable $e){
			writeLog('GA geo citation insert failed: '.$e->getMessage(),'ga_geo');
			return 0;
		}
		return count($rows);
	}

	/**
	 * 当前后台访问域名（用于 is_self 判定）
	 * request()->host() 在部分环境会原样带上端口（HTTP_HOST），
	 * 不剥端口会把 8080 端口的自家站点全部判成站外，因此统一去一次端口再比较。
	 * @return string
	 */
	private function gaSelfHost(){
		$host = strtolower(trim((string)request()->host()));
		$pos = strpos($host, ':');
		if($pos !== false) $host = substr($host,0,$pos);
		return $host;
	}

	/**
	 * 短标识符收敛（lang / version）：只保留字母数字与 . _ -，空值回落默认
	 * 为什么不在模板里转义：这两个字段要参与 selected 比较与统计分组，
	 * 转义后的值与库里不一致，会让同一个版本在表单里「看起来变了」
	 * @param string $value
	 * @param string $default
	 * @return string
	 */
	private function gaTagText($value,$default){
		$value = preg_replace('/[^A-Za-z0-9._\-]/','',trim((string)$value));
		return $value === '' ? $default : $value;
	}

	/**
	 * 时间输入解析：支持 'Y-m-d H:i:s' / 'Y-m-d H:i' / 时间戳；解析失败退回默认值
	 * @param mixed $value
	 * @param int $default
	 * @return int
	 */
	private function gaParseTime($value,$default = 0){
		$value = trim((string)$value);
		if($value === '') return $default;
		if(ctype_digit($value)) return intval($value);
		$ts = strtotime($value);
		return $ts === false ? $default : $ts;
	}

	/**
	 * 回答摘要：列表里只给一行预览，去掉 markdown 记号与多余空白
	 * 为什么不用 mb_substr 直接截原文：markdown 的 #、*、> 与连续换行会让列表行高忽高忽低
	 * @param string $answer
	 * @return string
	 */
	private function gaAnswerBrief($answer){
		$text = preg_replace('/[#*`>\-\[\]\(\)]+/u',' ',(string)$answer);
		$text = preg_replace('/\s+/u',' ',trim((string)$text));
		return mb_substr($text,0,80,'UTF-8');
	}

	/**
	 * 记录缺失提示页
	 * 为什么不用 json：这些页面都由 layui 弹层(iframe)打开，返回 JSON 会在弹层里显示成一行花括号，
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