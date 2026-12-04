-- =====================================================================
-- 创作应用 · 形象分析改造（「创作 → 应用」）建表
-- 应用注册表 ddwx_photo_app：每租户每个应用一行（aid+code 唯一）
-- 分析记录表 ddwx_photo_analysis：C 端自拍形象分析流水
-- 幂等：CREATE TABLE IF NOT EXISTS + 判存种子，可重复执行
-- 链路约定：
--   分析免费（status 状态机见列注释），出图付费复用 photo_order/payorder 链路；
--   5 版风格映射 5 条隐藏 photo_template（status=0，不进橱窗/主题，见 preset SQL）；
--   生成订单归因：photo_order.params JSON 内带 analysis_id，
--   photo_order.theme_batch_id 沿用 T 前缀格式以复用 ApiPhoto/themeOrder 轮询。
-- =====================================================================

CREATE TABLE IF NOT EXISTS `ddwx_photo_app` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `code` varchar(32) NOT NULL DEFAULT '' COMMENT '应用标识: analysis形象分析改造',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '应用名称',
  `subtitle` varchar(200) NOT NULL DEFAULT '' COMMENT '副标题',
  `description` text COMMENT '应用说明(前台展示)',
  `cover` varchar(255) NOT NULL DEFAULT '' COMMENT '应用卡片封面(相对路径)',
  `settings` text COMMENT '配置JSON:{price,free_daily_limit,vision_model_id,styles:[{template_id,name,desc,prompt_tpl,sort}]}',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1启用 0停用',
  `sort` int(11) NOT NULL DEFAULT 0,
  `isdel` tinyint(1) NOT NULL DEFAULT 0,
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aid_code` (`aid`,`code`),
  KEY `idx_aid_status` (`aid`,`status`,`isdel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI创作应用注册';

CREATE TABLE IF NOT EXISTS `ddwx_photo_analysis` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `mid` int(11) NOT NULL DEFAULT 0 COMMENT '会员ID',
  `app_code` varchar(32) NOT NULL DEFAULT 'analysis' COMMENT '归属应用',
  `source_image` varchar(255) NOT NULL DEFAULT '' COMMENT '用户自拍(本站相对路径,私有目录兼容)',
  `face_check` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'sidecar校验: 0未过 1通过',
  `face_meta` varchar(500) NOT NULL DEFAULT '' COMMENT '人脸客观指标JSON(gender/age/age_group/smile/bbox占比)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '状态机: 0待分析 1分析中 2分析成功 3分析失败(可重试) 4照片不合格',
  `result_json` text COMMENT '分析维度结构化结果(含前台展示字段+prompt变量)',
  `summary_text` varchar(255) NOT NULL DEFAULT '' COMMENT '诊断摘要纯文本(列表快展)',
  `batch_id` varchar(32) NOT NULL DEFAULT '' COMMENT '出图批次号(photo_order.theme_batch_id，下单后回填，兼作防重复下单)',
  `fail_reason` varchar(500) NOT NULL DEFAULT '' COMMENT '失败/不合格原因',
  `privacy_version` varchar(32) NOT NULL DEFAULT '' COMMENT '隐私协议版本(分析留证)',
  `consent_time` int(11) NOT NULL DEFAULT 0 COMMENT '同意时间',
  `isdel` tinyint(1) NOT NULL DEFAULT 0,
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  `finish_time` int(11) NOT NULL DEFAULT 0 COMMENT '终态时间',
  PRIMARY KEY (`id`),
  KEY `idx_aid_mid` (`aid`,`mid`,`status`),
  KEY `idx_aid_createtime` (`aid`,`createtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI形象分析记录';

-- 种子：形象分析改造应用（默认停用，settings 由后台应用设置页维护/预置 SQL 回填 styles）
INSERT INTO `ddwx_photo_app` (`aid`,`bid`,`code`,`name`,`subtitle`,`description`,`cover`,`settings`,`status`,`sort`,`createtime`,`updatetime`)
SELECT 1,0,'analysis','形象分析改造 · AI私人造型师','一张自拍，看懂自己的脸型、气质与风格',
'上传一张正面自拍，AI 完成人脸特征、气质风格与形象问题分析，输出专属改造方案和 5 版风格效果图参考。分析免费，效果图按次付费。',
'','{"price":19.90,"free_daily_limit":10,"vision_model_id":"","styles":[]}',0,100,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_app` WHERE `aid`=1 AND `code`='analysis');
