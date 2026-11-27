-- =====================================================================
-- 获客模块（GA / Growth Acquisition）· P0 骨架增量建表
-- 用途：支撑「获客中心」七个后台子页——总览、平台账号、内容工厂、
--       发布任务、审批中心、GEO 监测、模块设置。
-- 边界：本阶段只落库表结构，不建触发器、不写种子数据、不调用任何外部接口。
-- 目标库：eivie_cn（表前缀 ddwx_，与库内既有表一致）
-- 幂等：全部 CREATE TABLE IF NOT EXISTS，可重复执行，重复执行不会丢数据。
-- 零侵入：只新建 ddwx_ga_* 表，不 ALTER / DROP 任何既有表，不影响线上业务。
-- 时间：create_time / update_time / *_time 统一 int(11) 时间戳（与项目既有习惯一致）。
-- 执行方式：mysql 手动导入（不要由程序自动执行）——
--   mysql -u eivie_cn -p eivie_cn < install/ga_tables.sql
-- 说明：idempotency_key 允许 NULL 而非 DEFAULT ''，因为 MySQL 唯一索引对
--       NULL 不判重、对 '' 会判重，空串默认值会让第二条空幂等键任务直接插入失败。
-- =====================================================================

-- 1) 模块设置（每租户一行，aid 唯一）：分闸 + 发布/GEO/审批/AI 标识默认策略
CREATE TABLE IF NOT EXISTS `ddwx_ga_setting` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `module_enabled` tinyint(1) NOT NULL DEFAULT 0 COMMENT '模块分闸:1开启 0关闭(总闸在custom.php)',
  `publish_enabled` tinyint(1) NOT NULL DEFAULT 0 COMMENT '允许创建发布任务:1允许 0禁止',
  `geo_enabled` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'GEO监测:1开启 0关闭',
  `approval_required` tinyint(1) NOT NULL DEFAULT 1 COMMENT '发布前需审批:1需要 0免审',
  `ai_label_enabled` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'AI生成内容标识:1强制打标 0关闭',
  `daily_publish_limit` int(11) NOT NULL DEFAULT 3 COMMENT '单日发布条数上限,0=不限',
  `remark` varchar(255) NOT NULL DEFAULT '' COMMENT '备注',
  `create_time` int(11) NOT NULL DEFAULT 0,
  `update_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aid` (`aid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客模块设置';

-- 2) 平台账号（只登记凭据引用，不落明文 token）
CREATE TABLE IF NOT EXISTS `ddwx_ga_account` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `uid` int(11) NOT NULL DEFAULT 0 COMMENT '创建人后台用户ID',
  `platform` varchar(32) NOT NULL DEFAULT '' COMMENT '平台标识:mp公众号/channels视频号/xiaohongshu/douyin/kuaishou/zhihu/weibo/bilibili',
  `account_name` varchar(100) NOT NULL DEFAULT '' COMMENT '账号名称(后台展示用)',
  `external_account_id` varchar(191) NOT NULL DEFAULT '' COMMENT '平台侧账号唯一标识(openid/appid/uid等)',
  `credential_ref` varchar(191) NOT NULL DEFAULT '' COMMENT '凭据引用键(指向密钥存储,不存明文)',
  `token_expire_time` int(11) NOT NULL DEFAULT 0 COMMENT '授权令牌过期时间戳,0=未知',
  `auth_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '授权状态:0未授权 1已授权 2已过期',
  `last_check_time` int(11) NOT NULL DEFAULT 0 COMMENT '最近一次授权校验时间戳',
  `remark` varchar(255) NOT NULL DEFAULT '' COMMENT '备注',
  `create_time` int(11) NOT NULL DEFAULT 0,
  `update_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_platform` (`aid`,`platform`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客平台账号';

-- 3) 内容（AI 生成稿件主体；meta_json 存 Prompt 变量与生成溯源）
CREATE TABLE IF NOT EXISTS `ddwx_ga_content` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `uid` int(11) NOT NULL DEFAULT 0 COMMENT '创建人后台用户ID',
  `title` varchar(255) NOT NULL DEFAULT '' COMMENT '标题',
  `summary` varchar(500) NOT NULL DEFAULT '' COMMENT '摘要/平台描述文案',
  `body` mediumtext COMMENT '正文(图文为HTML/Markdown,短视频为脚本)',
  `content_type` varchar(32) NOT NULL DEFAULT 'article' COMMENT '内容类型:article图文/shortvideo短视频',
  `prompt_id` int(11) NOT NULL DEFAULT 0 COMMENT '使用的提示词ID(ddwx_ga_prompt.id)',
  `model_name` varchar(64) NOT NULL DEFAULT '' COMMENT '生成模型名称快照',
  `prompt_version` varchar(32) NOT NULL DEFAULT '' COMMENT '提示词版本快照',
  `word_count` int(11) NOT NULL DEFAULT 0 COMMENT '字数',
  `geo_score` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'GEO可引用性评分0-100',
  `qc_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '质检状态:0未检 1通过 2不通过',
  `ai_label` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否已带AI生成标识:1是 0否',
  `meta_json` text COMMENT '扩展元数据JSON(生成参数/溯源/tag等)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '状态:0草稿 1待审 2已通过 3已驳回 4已发布',
  `create_time` int(11) NOT NULL DEFAULT 0,
  `update_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_status` (`aid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客内容';

-- 4) 素材（内容关联的图片/视频，ready_pack 标记是否达平台就绪包规格）
CREATE TABLE IF NOT EXISTS `ddwx_ga_asset` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `content_id` int(11) NOT NULL DEFAULT 0 COMMENT '所属内容ID(ddwx_ga_content.id)',
  `asset_type` varchar(32) NOT NULL DEFAULT 'image' COMMENT '素材类型:image图片/video视频/cover封面',
  `file_path` varchar(255) NOT NULL DEFAULT '' COMMENT '文件相对路径(不带域名)',
  `file_size` int(11) NOT NULL DEFAULT 0 COMMENT '文件大小(字节)',
  `width` int(11) NOT NULL DEFAULT 0 COMMENT '宽(像素)',
  `height` int(11) NOT NULL DEFAULT 0 COMMENT '高(像素)',
  `duration` int(11) NOT NULL DEFAULT 0 COMMENT '时长(秒),图片为0',
  `platform` varchar(32) NOT NULL DEFAULT '' COMMENT '目标平台标识,空=通用素材',
  `ready_pack` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否已符合目标平台就绪包规格:1是 0否',
  `create_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_content` (`content_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客素材';

-- 5) 提示词库（按平台/语言/版本管理，内容侧只引用不内联）
CREATE TABLE IF NOT EXISTS `ddwx_ga_prompt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `prompt_type` varchar(32) NOT NULL DEFAULT '' COMMENT '提示词类型:title标题/body正文/geo问答/script脚本',
  `title` varchar(191) NOT NULL DEFAULT '' COMMENT '提示词名称',
  `content` text COMMENT '提示词正文(含变量占位)',
  `platform` varchar(32) NOT NULL DEFAULT '' COMMENT '适用平台标识,空=通用',
  `lang` varchar(16) NOT NULL DEFAULT 'zh-cn' COMMENT '语言',
  `version` varchar(32) NOT NULL DEFAULT 'v1' COMMENT '版本号',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态:1启用 0停用',
  `create_time` int(11) NOT NULL DEFAULT 0,
  `update_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_type` (`aid`,`prompt_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客提示词';

-- 6) 发布任务（publish_mode 决定对接层级；idempotency_key 保证重试不重复发布）
CREATE TABLE IF NOT EXISTS `ddwx_ga_publish_task` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `content_id` int(11) NOT NULL DEFAULT 0 COMMENT '内容ID(ddwx_ga_content.id)',
  `account_id` int(11) NOT NULL DEFAULT 0 COMMENT '平台账号ID(ddwx_ga_account.id)',
  `platform` varchar(32) NOT NULL DEFAULT '' COMMENT '平台标识(冗余,便于按平台统计)',
  `publish_mode` varchar(16) NOT NULL DEFAULT 'L4' COMMENT 'L1官方API/L2资质待定/L3半自动/L4人工',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '状态:0待发布 1发布中 2成功 3失败 4已取消',
  `external_task_id` varchar(191) NOT NULL DEFAULT '' COMMENT '平台侧任务ID',
  `idempotency_key` varchar(64) DEFAULT NULL COMMENT '幂等键(唯一)；空值不判重,P1建任务时必须写入',
  `scheduled_time` int(11) NOT NULL DEFAULT 0 COMMENT '计划发布时间戳,0=立即',
  `publish_time` int(11) NOT NULL DEFAULT 0 COMMENT '实际发布时间戳',
  `retry_count` int(11) NOT NULL DEFAULT 0 COMMENT '重试次数',
  `last_error` varchar(500) NOT NULL DEFAULT '' COMMENT '最近一次失败原因',
  `receipt_id` varchar(191) NOT NULL DEFAULT '' COMMENT '发布回执ID(平台返回的发布凭证)',
  `create_time` int(11) NOT NULL DEFAULT 0,
  `update_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_idem` (`idempotency_key`),
  KEY `idx_aid_status` (`aid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客发布任务';

-- 7) 发布日志（每次动作一条，保留原始响应便于排障与举证）
CREATE TABLE IF NOT EXISTS `ddwx_ga_publish_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `task_id` int(11) NOT NULL DEFAULT 0 COMMENT '发布任务ID(ddwx_ga_publish_task.id)',
  `action` varchar(32) NOT NULL DEFAULT '' COMMENT '动作:submit提交/poll轮询/callback回调/manual人工/retry重试/manual_publish人工标记发布/cancel取消/revive重置复活',
  `result` tinyint(1) NOT NULL DEFAULT 0 COMMENT '结果:1成功 0失败',
  `error_code` varchar(64) NOT NULL DEFAULT '' COMMENT '错误码',
  `error_msg` varchar(500) NOT NULL DEFAULT '' COMMENT '错误描述',
  `raw_json` text COMMENT '原始请求/响应JSON快照',
  `create_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_task` (`task_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客发布日志';

-- 8) 审批单（plan计划审/single单条审/batch批量审；version 支持多轮驳回重提）
CREATE TABLE IF NOT EXISTS `ddwx_ga_approval` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `content_id` int(11) NOT NULL DEFAULT 0 COMMENT '内容ID(批量审批时可为0)',
  `task_id` int(11) NOT NULL DEFAULT 0 COMMENT '发布任务ID(计划审批时可为0)',
  `approval_type` varchar(32) NOT NULL DEFAULT 'single' COMMENT 'plan/single/batch',
  `submit_uid` int(11) NOT NULL DEFAULT 0 COMMENT '提交人后台用户ID',
  `approve_uid` int(11) NOT NULL DEFAULT 0 COMMENT '审批人后台用户ID,0=未审',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '状态:0待审 1通过 2驳回 3超时',
  `timeout_time` int(11) NOT NULL DEFAULT 0 COMMENT '超时时间戳,0=不超时',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '审批意见',
  `version` int(11) NOT NULL DEFAULT 1 COMMENT '版本号(驳回后重新提交递增)',
  `create_time` int(11) NOT NULL DEFAULT 0,
  `update_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_status` (`aid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客审批单';

-- 9) 审计日志（模块内独立留痕，不复用全局操作日志，便于按对象追溯）
CREATE TABLE IF NOT EXISTS `ddwx_ga_audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `uid` int(11) NOT NULL DEFAULT 0 COMMENT '操作人后台用户ID',
  `object_type` varchar(32) NOT NULL DEFAULT '' COMMENT '对象类型:account账号/content内容/task任务/approval审批/setting设置',
  `object_id` int(11) NOT NULL DEFAULT 0 COMMENT '对象ID',
  `action` varchar(32) NOT NULL DEFAULT '' COMMENT '动作:create新增/insert插入/update修改/delete删除/approve审批/reject驳回/timeout超时/manual_publish人工标记发布/publish发布(预留)/revive重置复活/retry重试/cancel取消/generate生成/submit_approval提交审批/save_setting保存设置',
  `detail_json` text COMMENT '变更明细JSON(前后值对比)',
  `ip` varchar(64) NOT NULL DEFAULT '' COMMENT '操作IP',
  `create_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_time` (`aid`,`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='获客审计日志';

-- 10) GEO 采样（不同 AI 引擎对同一问题的回答留档，作为可引用性基线）
CREATE TABLE IF NOT EXISTS `ddwx_ga_sample` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `prompt_id` int(11) NOT NULL DEFAULT 0 COMMENT '采样所用提示词ID(ddwx_ga_prompt.id)',
  `engine` varchar(32) NOT NULL DEFAULT '' COMMENT '采样引擎标识:chatgpt/doubao/kimi/perplexity等',
  `model_name` varchar(64) NOT NULL DEFAULT '' COMMENT '引擎模型名称快照',
  `question` varchar(500) NOT NULL DEFAULT '' COMMENT '采样提问',
  `answer` mediumtext COMMENT '引擎回答原文',
  `answer_hash` varchar(64) NOT NULL DEFAULT '' COMMENT '回答内容哈希(去重/变更对比)',
  `sample_time` int(11) NOT NULL DEFAULT 0 COMMENT '采样时间戳',
  `cost` decimal(10,4) NOT NULL DEFAULT 0.0000 COMMENT '本次采样成本(元)',
  `create_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_engine_time` (`aid`,`engine`,`sample_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='GEO采样记录';

-- 11) 引用明细（回答中提及的域名/链接，is_self 标记是否自家站点）
CREATE TABLE IF NOT EXISTS `ddwx_ga_citation` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `sample_id` int(11) NOT NULL DEFAULT 0 COMMENT '采样记录ID(ddwx_ga_sample.id)',
  `domain` varchar(191) NOT NULL DEFAULT '' COMMENT '被引用域名',
  `url` varchar(500) NOT NULL DEFAULT '' COMMENT '被引用链接',
  `cite_type` varchar(32) NOT NULL DEFAULT 'link' COMMENT '引用类型:link链接/brand品牌/mention提及/未分类',
  `is_self` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否本租户站点:1是 0否',
  `rank_no` int(11) NOT NULL DEFAULT 0 COMMENT '在回答中的出现序号,0=未排序',
  `create_time` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_sample` (`sample_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='GEO引用明细';