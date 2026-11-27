<?php
/**
 * 获客 · 内容工厂
 * ============================================================
 * 链路：AI 生成正文（走项目既有 AI 封装）→ 人工编辑 → 送审。
 * 发布在 P1（GaPublish），本控制器不调用任何平台写接口，也不伪造发布结果。
 *
 * 生成走的是项目现有能力，不新增供应商、不新增依赖：
 *   \ai\AiHelper::getProvider($aid,$bid)  →  取 ddwx_ai_set 配置（商户 bid 覆盖平台 bid=0）
 *   →  \ai\bailian\Bailian::generateText($prompt,['model'=>text_model])
 * 与 app/controller/extend/ai/ApiAi.php::generate() 同一条调用链，只是入口换成本模块。
 * 计费说明：ApiAi 的 Token 扣费是 private 方法且绑定商城业务（Business::addAiToken + shop 模块），
 *   在不改既有文件的前提下无法复用；本轮只把 tokens 记进 meta_json 供 P1 统一结算，不做实时扣费。
 *
 * 数据表：ddwx_ga_content / ddwx_ga_prompt / ddwx_ga_approval（均按 aid + bid 隔离）
 * 视图：app/view/ga_content/{index,edit}.html
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class GaContent extends GaBase
{
	//内容类型：key 即落库值；短视频存脚本而非成片，成片素材走 ddwx_ga_asset（P1）
	public static $typeMap = [
		'article' => '图文',
		'shortvideo' => '短视频',
	];

	//状态机与 ga_content.status 注释一致：0草稿 1待审 2已通过 3已驳回 4已发布
	public static $statusMap = [
		0 => '草稿',
		1 => '待审',
		2 => '已通过',
		3 => '已驳回',
		4 => '已发布',
	];

	//质检由 P1 的规则引擎写入，本轮只读展示
	public static $qcMap = [
		0 => '未检',
		1 => '通过',
		2 => '不通过',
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
			if($keyword !== '') $where[] = ['title','like','%'.$keyword.'%'];
			//status 允许为 0（草稿），不能用 if($v) 判断
			$status = input('param.status');
			if($status !== null && $status !== '') $where[] = ['status','=',intval($status)];
			$count = Db::name('ga_content')->where($where)->count();
			$datalist = Db::name('ga_content')->where($where)->order('id desc')
				->field('id,title,content_type,prompt_id,model_name,prompt_version,word_count,geo_score,qc_status,ai_label,status,update_time')
				->page(input('param.page/d',1),input('param.limit/d',20))->select()->toArray();
			foreach($datalist as &$v){
				$v['id'] = intval($v['id']);
				//列表 templet 是拼字符串插进 innerHTML：标题与模型名属于用户/模型侧可控文本，必须转义后下发
				$v['title_html'] = htmlspecialchars((string)$v['title'],ENT_QUOTES,'UTF-8');
				$v['model_name_html'] = htmlspecialchars((string)$v['model_name'],ENT_QUOTES,'UTF-8');
				//content_type 正常只来自白名单，历史脏值走兜底分支时同样转义，避免非白名单原值直出
				$v['type_text'] = isset(self::$typeMap[$v['content_type']]) ? self::$typeMap[$v['content_type']] : htmlspecialchars((string)$v['content_type'],ENT_QUOTES,'UTF-8');
				$v['status_text'] = isset(self::$statusMap[intval($v['status'])]) ? self::$statusMap[intval($v['status'])] : '未知';
				$v['qc_text'] = isset(self::$qcMap[intval($v['qc_status'])]) ? self::$qcMap[intval($v['qc_status'])] : '未检';
				$v['ai_text'] = intval($v['ai_label']) === 1 ? '已标识' : '未标识';
				$v['geo_score_text'] = number_format((float)$v['geo_score'],2,'.','');
				$v['update_time_text'] = $v['update_time'] ? date('Y-m-d H:i',$v['update_time']) : '';
			}
			unset($v);
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$datalist]);
		}
		View::assign('typeMap',self::$typeMap);
		View::assign('statusMap',self::$statusMap);
		return View::fetch();
	}

	/**
	 * 新增/编辑（含提示词模板下拉）
	 */
	public function edit(){
		$id = input('param.id/d',0);
		if($id > 0){
			$info = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
			//弹层是 iframe：返回裸 JSON 会显示成一串花括号文本，用户看不懂也关不掉
			if(!$info) $this->gaMissing('该内容不存在，或不属于当前商户（可能已被他人删除）。');
			$info['type_text'] = isset(self::$typeMap[$info['content_type']]) ? self::$typeMap[$info['content_type']] : htmlspecialchars((string)$info['content_type'],ENT_QUOTES,'UTF-8');
			$info['status_text'] = isset(self::$statusMap[intval($info['status'])]) ? self::$statusMap[intval($info['status'])] : '未知';
			//展示层转义见方法末尾：统一产出 *_html 字段，原始值保持未转义
		}else{
			//新建默认带 AI 标识：本模块的主要产出是模型生成的稿件，手工稿可自行取消
			$info = [
				'id' => 0,
				'title' => '',
				'summary' => '',
				'body' => '',
				'content_type' => 'article',
				'prompt_id' => 0,
				'model_name' => '',
				'prompt_version' => '',
				'word_count' => 0,
				'geo_score' => 0,
				'qc_status' => 0,
				'ai_label' => 1,
				'status' => 0,
				'type_text' => '图文',
				'status_text' => '草稿',
			];
		}
		//统一在控制器产出转义字段，视图只消费 *_html：
		//default_filter 为空，正文里的 </textarea>、标题里的引号都会截断表单，属性值同样需要转义；
		//原始值保持未转义，避免「控制器转一次 + 视图再转一次」的二次转义
		foreach(['title','summary','body','model_name','prompt_version'] as $field){
			$info[$field.'_html'] = htmlspecialchars((string)$info[$field],ENT_QUOTES,'UTF-8');
		}
		//数值列统一收敛类型：模板里的 {$info.id} 等不再依赖数据库驱动返回字符串还是整型
		$info['id'] = intval($info['id']);
		$info['prompt_id'] = intval($info['prompt_id']);
		$info['ai_label'] = intval($info['ai_label']);
		$info['word_count'] = intval($info['word_count']);
		$info['geo_score'] = (float)$info['geo_score'];
		View::assign('info',$info);
		View::assign('typeMap',self::$typeMap);
		View::assign('promptList',$this->gaPrompts());
		return View::fetch();
	}

	/**
	 * 保存（白名单字段；字数按去掉空白后的字符数统计，中文场景比按空格分词更准）
	 */
	public function save(){
		$info = input('post.info/a');
		if(!is_array($info)) return json(['status'=>0,'msg'=>'参数错误']);
		$title = trim((string)(isset($info['title']) ? $info['title'] : ''));
		if($title === '') return json(['status'=>0,'msg'=>'请填写标题']);
		$contentType = (string)(isset($info['content_type']) ? $info['content_type'] : '');
		if(!isset(self::$typeMap[$contentType])) $contentType = 'article';
		$body = (string)(isset($info['body']) ? $info['body'] : '');
		$plain = preg_replace('/\s+/u','',$body);
		$data = [
			'title' => mb_substr($title,0,255),
			'summary' => mb_substr(trim((string)(isset($info['summary']) ? $info['summary'] : '')),0,500),
			'body' => $body,
			'content_type' => $contentType,
			'prompt_id' => intval(isset($info['prompt_id']) ? $info['prompt_id'] : 0),
			'ai_label' => empty($info['ai_label']) ? 0 : 1,
			'word_count' => mb_strlen((string)$plain,'UTF-8'),
		];
		$id = intval(isset($info['id']) ? $info['id'] : 0);
		if($id > 0){
			//先按 aid+bid+id 校验归属：只构造 id 无法跨租户改到别人的内容
			$exists = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
			if(!$exists) return json(['status'=>0,'msg'=>'记录不存在或无权修改']);
			//编辑不改 status：送审中的内容若被改，审批单与正文会不一致，重审由「送审」动作驱动
			$data['update_time'] = time();
			$rows = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',$id)->update($data);
			//0 行有两种可能：并发删除，或同一秒内重复提交且内容完全一致；
			//再查一次区分二者，避免把「没改动」报成「无权修改」
			if($rows === 0){
				$still = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
				if(!$still) return json(['status'=>0,'msg'=>'记录不存在或无权修改']);
			}
			\app\common\System::plog('编辑获客内容'.$id.'（'.$data['title'].'）');
			$this->gaAudit('content',$id,'update',['content_type'=>$contentType,'word_count'=>$data['word_count'],'ai_label'=>$data['ai_label']]);
			return json(['status'=>1,'msg'=>'保存成功','url'=>(string)url('index')]);
		}
		$data['aid'] = aid;
		$data['bid'] = bid;
		$data['uid'] = uid;
		$data['status'] = 0;
		$data['create_time'] = time();
		$data['update_time'] = time();
		$newId = Db::name('ga_content')->insertGetId($data);
		\app\common\System::plog('添加获客内容'.$newId.'（'.$data['title'].'）');
		$this->gaAudit('content',$newId,'insert',['content_type'=>$contentType,'word_count'=>$data['word_count'],'ai_label'=>$data['ai_label']]);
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
		//先取回真实归属的 id：不属于本租户的 id 既不删也不写审计
		$realIds = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id','in',$ids)->column('id');
		if(!$realIds) return json(['status'=>0,'msg'=>'没有可删除的记录']);
		Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id','in',$realIds)->delete();
		foreach($realIds as $oneId) $this->gaAudit('content',intval($oneId),'delete');
		\app\common\System::plog('删除获客内容'.implode(',',$realIds));
		return json(['status'=>1,'msg'=>'删除成功']);
	}

	/**
	 * AI 生成：新建一条草稿（不覆盖正在编辑的记录，避免误伤已人工润色的正文）
	 * 入参：title 必填、content_type、prompt_id（可选）
	 * 为什么先落库再返回：生成一次就产生一份可追溯的稿件，prompt_id/version/model/字数都要留痕，
	 * 后续送审与 GEO 评分都挂在这条记录上。
	 */
	public function generate(){
		$title = trim((string)input('post.title'));
		$contentType = (string)input('post.content_type','article');
		if(!isset(self::$typeMap[$contentType])) $contentType = 'article';
		$promptId = intval(input('post.prompt_id/d',0));
		if($title === '') return json(['status'=>0,'msg'=>'请先填写标题：生成需要明确主题']);
		$title = mb_substr($title,0,120);

		// 1) 调模型：只捕获本段，落库失败与模型失败要给出不同的提示
		$text = '';
		$modelName = '';
		$tokens = 0;
		$tplVersion = '内置';
		$tplId = 0;
		try{
			$provider = \ai\AiHelper::getProvider(aid,bid);
			if(!$provider){
				return json(['status'=>0,'msg'=>'AI 未配置：请先在 AI 设置中配置平台密钥并启用文本模型']);
			}
			$config = \ai\AiHelper::getConfig(aid,bid);
			$modelId = (string)(isset($config['text_model']) ? $config['text_model'] : '');

			list($tpl,$tplVersion,$tplId) = $this->gaResolvePrompt($promptId);
			$prompt = $this->gaMakePrompt($tpl,$title,$contentType);

			//model 为空时不能传空串：Bailian 用 ?? 取默认值，'' 不是 null，会把空模型名发给接口
			$options = ['max_tokens'=>2000];
			if($modelId !== '') $options['model'] = $modelId;
			$result = $provider->generateText($prompt,$options);
			if(empty($result['status'])){
				$err = trim((string)(isset($result['msg']) ? $result['msg'] : ''));
				return json(['status'=>0,'msg'=>$err !== '' ? '生成失败：'.$err : '生成失败：模型未配置或调用失败']);
			}
			$text = trim((string)(isset($result['text']) ? $result['text'] : ''));
			if($text === '') return json(['status'=>0,'msg'=>'生成失败：模型返回内容为空，请稍后重试']);
			$modelName = (string)(isset($result['task_model']) ? $result['task_model'] : '');
			if($modelName === '') $modelName = $modelId;
			$tokens = intval(isset($result['tokens']) ? $result['tokens'] : 0);
		}catch(\Throwable $e){
			writeLog('GA generate failed: '.$e->getMessage(),'ga_content');
			//不把异常原文/堆栈/密钥回显前端；只有本类主动抛出的 RuntimeException 才可直接展示
			$msg = ($e instanceof \RuntimeException) ? $e->getMessage() : '模型未配置或调用失败，请稍后重试';
			return json(['status'=>0,'msg'=>'生成失败：'.$msg]);
		}

		// 2) 落库：与模型调用分开捕获，未导表时不能让用户误以为是模型坏了
		try{
			$plain = preg_replace('/\s+/u','',$text);
			$summary = preg_replace('/[#*`>\-]+/u',' ',$text);
			$summary = preg_replace('/\s+/u',' ',trim((string)$summary));
			$now = time();
			$id = Db::name('ga_content')->insertGetId([
				'aid' => aid,
				'bid' => bid,
				'uid' => uid,
				'title' => mb_substr($title,0,255),
				'summary' => mb_substr(trim((string)$summary),0,500),
				'body' => $text,
				'content_type' => $contentType,
				'prompt_id' => $tplId,
				'model_name' => mb_substr($modelName,0,64),
				'prompt_version' => mb_substr($tplVersion,0,32),
				'word_count' => mb_strlen((string)$plain,'UTF-8'),
				'geo_score' => 0,
				'qc_status' => 0,
				//模型直出必须打标：平台合规与事后审计都依赖这个字段，不交给前端决定
				'ai_label' => 1,
				'meta_json' => json_encode(['source'=>'generate','tokens'=>$tokens,'prompt_chars'=>mb_strlen($prompt,'UTF-8')],JSON_UNESCAPED_UNICODE),
				'status' => 0,
				'create_time' => $now,
				'update_time' => $now,
			]);
		}catch(\Throwable $e){
			writeLog('GA generate save failed: '.$e->getMessage(),'ga_content');
			return json(['status'=>0,'msg'=>'生成成功但保存失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客内容AI生成'.$id.'（'.$title.'）');
		$this->gaAudit('content',$id,'generate',['model'=>$modelName,'prompt_id'=>$tplId,'prompt_version'=>$tplVersion,'tokens'=>$tokens]);
		return json(['status'=>1,'msg'=>'生成成功','id'=>$id,'url'=>(string)url('edit').'/id/'.$id]);
	}

	/**
	 * 送审：写审批单并把内容置为待审。
	 * ga_approval 的字段契约由 P1 审批中心消费，字段名与取值不得改动：
	 *   approval_type='single'、submit_uid=当前uid、approve_uid=0、status=0、timeout_time=time()+86400
	 * version 取「本内容历史审批单数+1」：ga_content 没有版本字段，而 ga_approval.version
	 *   的语义是「驳回后重新提交递增」，用轮次计数与之吻合，且不必为此改内容表结构。
	 */
	public function submit(){
		$id = intval(input('post.id'));
		if($id <= 0) return json(['status'=>0,'msg'=>'参数错误']);
		$content = Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
		if(!$content) return json(['status'=>0,'msg'=>'内容不存在或无权操作']);
		$status = intval($content['status']);
		if($status === 1) return json(['status'=>0,'msg'=>'该内容已在审批中，请勿重复送审']);
		//只允许草稿与已驳回送审：已通过/已发布的稿件再次送审会让审批记录与线上内容脱节
		if($status !== 0 && $status !== 3){
			$label = isset(self::$statusMap[$status]) ? self::$statusMap[$status] : '未知';
			return json(['status'=>0,'msg'=>'当前状态（'.$label.'）不允许送审']);
		}
		//双保险：内容状态可能被人工改回，这里再查一次待审单
		$pending = Db::name('ga_approval')->where('aid',aid)->where('bid',bid)
			->where('content_id',$id)->where('status',0)->count();
		if($pending > 0) return json(['status'=>0,'msg'=>'已存在待审记录，请勿重复送审']);

		try{
			$round = Db::name('ga_approval')->where('aid',aid)->where('bid',bid)->where('content_id',$id)->count() + 1;
			$now = time();
			Db::startTrans();
			$approvalId = Db::name('ga_approval')->insertGetId([
				'aid' => aid,
				'bid' => bid,
				'content_id' => $id,
				'task_id' => 0,
				'approval_type' => 'single',
				'submit_uid' => uid,
				'approve_uid' => 0,
				'status' => 0,
				'timeout_time' => $now + 86400,
				'remark' => '',
				'version' => $round,
				'create_time' => $now,
				'update_time' => $now,
			]);
			Db::name('ga_content')->where('aid',aid)->where('bid',bid)->where('id',$id)
				->update(['status'=>1,'update_time'=>$now]);
			Db::commit();
		}catch(\Throwable $e){
			Db::rollback();
			writeLog('GA submit approval failed: '.$e->getMessage(),'ga_content');
			return json(['status'=>0,'msg'=>'送审失败：数据表不存在或不可写，请先导入 install/ga_tables.sql']);
		}
		\app\common\System::plog('获客内容送审'.$id);
		$this->gaAudit('content',$id,'submit_approval',['approval_id'=>$approvalId,'version'=>$round,'approval_type'=>'single']);
		return json(['status'=>1,'msg'=>'已提交审批']);
	}

	/**
	 * 提示词类型中文名：仅用于下拉展示，不参与过滤判断。
	 * 未知类型按原值展示，避免以后新增类型时这里成为隐性白名单。
	 */
	public static $promptTypeMap = [
		'title' => '标题',
		'body' => '正文',
		'script' => '脚本',
	];

	/**
	 * 不能当稿件模板用的 prompt_type：
	 * geo_question 是 GEO 模块写入的问题集（用于采样提问，不是写作指令），
	 * 混进来会让下拉出现无关问题，兜底时甚至会把某条问题当成生成模板导致跑偏；
	 * 'geo' 是早期表述不一致的历史写法，一并排除。
	 * 用黑名单而非内容类白名单：prompt_type 在 P1 还会扩展，白名单会让新类型默认不可选，
	 * 也会把历史上未登记的类型直接挡死。
	 */
	public static $promptExcludeTypes = ['geo_question','geo'];

	/**
	 * 提示词下拉数据源；表未导入时返回空数组，页面不报错
	 * @return array
	 */
	private function gaPrompts(){
		try{
			$rows = $this->gaPromptQuery()->field('id,title,prompt_type,version')
				->order('id desc')->limit(100)->select()->toArray();
		}catch(\Throwable $e){
			return [];
		}
		foreach($rows as &$v){
			$type = (string)$v['prompt_type'];
			$v['type_text'] = isset(self::$promptTypeMap[$type]) ? self::$promptTypeMap[$type] : ($type !== '' ? $type : '未分类');
			$v['id'] = intval($v['id']);
			//<option> 的文本与 value 都是拼字符串：标题/版本是后台人工输入，必须转义后下发
			$v['title_html'] = htmlspecialchars((string)$v['title'],ENT_QUOTES,'UTF-8');
			$v['type_text_html'] = htmlspecialchars((string)$v['type_text'],ENT_QUOTES,'UTF-8');
			$v['version_html'] = htmlspecialchars((string)$v['version'],ENT_QUOTES,'UTF-8');
		}
		unset($v);
		return $rows;
	}

	/**
	 * 下拉与兜底共用的查询条件：同租户、已启用、排除 GEO 问题集。
	 * 两处必须一致，否则会出现「下拉里没有、兜底却选中」的错位。
	 * @return \think\db\Query
	 */
	private function gaPromptQuery(){
		return Db::name('ga_prompt')->where('aid',aid)->where('status',1)
			->where('prompt_type','not in',self::$promptExcludeTypes);
	}

	/**
	 * 解析模板：指定模板 → 内容类最新模板 → 内置提示词。
	 * 指定模板被停用、类型不符或正文为空时继续往下兜底，而不是让整次生成失败。
	 * 为什么按 id 倒序而不是按 version 排序：version 是字符串（v1/v10），字典序不等于版本序。
	 * @param int $promptId
	 * @return array [模板正文, 版本号, 模板ID]
	 */
	private function gaResolvePrompt($promptId){
		if($promptId > 0){
			$tpl = $this->gaPickTemplate($promptId);
			if($tpl) return $tpl;
		}
		$tpl = $this->gaPickTemplate(0);
		if($tpl) return $tpl;
		//没有任何可用模板：正文置空，由 gaMakePrompt 使用内置中文提示词
		return ['','内置',0];
	}

	/**
	 * 取一条模板并校验正文
	 * @param int $promptId 0=取最新一条
	 * @return array|false [模板正文, 版本号, 模板ID]
	 */
	private function gaPickTemplate($promptId){
		try{
			$query = $this->gaPromptQuery();
			$row = $promptId > 0 ? $query->where('id',$promptId)->find() : $query->order('id desc')->find();
		}catch(\Throwable $e){
			return false;
		}
		if(!$row) return false;
		$content = trim((string)$row['content']);
		//空白模板等于没有模板：给模型发空指令只会得到跑偏结果，直接回落下一级
		if($content === '') return false;
		$version = trim((string)$row['version']);
		return [$content,$version !== '' ? $version : 'v1',intval($row['id'])];
	}

	/**
	 * 组装最终提示词：支持 {title}/{content_type} 占位符。
	 * 为什么不用模板引擎：模板正文来自后台输入，走引擎会有执行风险，本轮也只需两个占位符。
	 * @param string $tpl
	 * @param string $title
	 * @param string $contentType
	 * @return string
	 */
	private function gaMakePrompt($tpl,$title,$contentType){
		$typeText = isset(self::$typeMap[$contentType]) ? self::$typeMap[$contentType] : '图文';
		if(trim($tpl) === ''){
			$tpl = "你是一位资深中文内容编辑，请围绕主题《{title}》撰写一篇{$typeText}。\n"
				."要求：\n"
				."1) 标题 20 字以内，正文 800-1200 字，分小标题、结构清晰；\n"
				."2) 只写可核验的事实，不编造数据与引用来源，不使用夸大承诺；\n"
				."3) 语言自然，避免营销腔与关键词堆砌，适合被搜索与 AI 引用；\n"
				."4) 直接输出正文，不要输出「好的」「以下是」这类开场语，也不要输出解释性备注。";
		}
		//用 strtr 而非 str_replace：一次性替换不会二次扫描已插入的标题，
		//标题里即使出现 {title} 字样也不会被重复展开
		$tpl = strtr($tpl,[
			'{{title}}' => $title,
			'{{content_type}}' => $typeText,
			'{title}' => $title,
			'{content_type}' => $typeText,
		]);
		//模板自带主题占位符就用模板的；没有则补一行主题，防止模型自由发挥跑题
		if(strpos($tpl,$title) === false){
			$tpl = '主题：'.$title.'（'.$typeText.'）'."\n\n".$tpl;
		}
		return $tpl;
	}

	/**
	 * 记录缺失提示页（与 GaAccount 同款：iframe 内输出 HTML 而不是 JSON）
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