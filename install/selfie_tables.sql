-- =====================================================================
-- 「创作 → 自拍功能」· 增量建表（第一阶段开发）
-- 依据《自拍功能技术方案_9d4f2c7a.md》第六节
-- 红线：只新建表，不改任何既有表结构（零侵入）
-- 目标库：eivie_cn（表前缀 ddwx_）
-- 幂等：使用 IF NOT EXISTS，可重复执行
-- 执行方式：mysql -u eivie_cn -p eivie_cn < selfie_tables.sql
-- =====================================================================

-- 1) 自拍模块配置（每租户一行；人脸 sidecar 连接 + 合规参数 + 水印）
CREATE TABLE IF NOT EXISTS `ddwx_selfie_set` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `face_url` varchar(255) NOT NULL DEFAULT 'http://127.0.0.1:18630' COMMENT '人脸识别sidecar地址(仅内网回环)',
  `face_secret` varchar(64) NOT NULL DEFAULT '' COMMENT 'sidecar访问密钥(X-Face-Secret头)',
  `smile_threshold` decimal(4,2) NOT NULL DEFAULT 0.55 COMMENT '笑脸自动抓拍阈值0-1',
  `detect_interval_ms` int(11) NOT NULL DEFAULT 500 COMMENT '工作台帧分析间隔(毫秒)',
  `dedup_cos` decimal(4,2) NOT NULL DEFAULT 0.60 COMMENT '同人去重余弦阈值',
  `match_threshold` decimal(4,2) NOT NULL DEFAULT 0.50 COMMENT '检索采纳余弦阈值',
  `store_days` int(11) NOT NULL DEFAULT 30 COMMENT '抓拍留存天数(合规,0=永久)',
  `water_on` tinyint(1) NOT NULL DEFAULT 1 COMMENT '水印开关1开0关',
  `water_text` varchar(64) NOT NULL DEFAULT '' COMMENT '水印文字(空=默认品牌文案)',
  `privacy_version` varchar(32) NOT NULL DEFAULT '2026-11-27-v1' COMMENT '自拍隐私协议版本(升版强制重弹窗)',
  `webhook_secret` varchar(64) NOT NULL DEFAULT '' COMMENT '异步生成端点HMAC-SHA256签名密钥(独立于photo)',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1启用 0停用',
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aid` (`aid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自拍功能模块配置';

-- 2) 抓拍记录（管理端工作台产出；原图私有目录+水印预览公开目录双轨）
CREATE TABLE IF NOT EXISTS `ddwx_selfie_capture` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0,
  `md` int(11) NOT NULL DEFAULT 0 COMMENT '门店 ddwx_mendian.id',
  `mid` int(11) NOT NULL DEFAULT 0 COMMENT '操作店员会员ID',
  `scene` varchar(16) NOT NULL DEFAULT 'store' COMMENT '场景 store=工作台抓拍 h5=用户自拍入库(预留)',
  `gender` varchar(16) NOT NULL DEFAULT 'unknown' COMMENT '识别性别 male/female/unknown(仅分组,PIPL最小必要)',
  `age` int(11) NOT NULL DEFAULT 0 COMMENT '识别年龄(仅运营统计,可清零)',
  `age_group` varchar(16) NOT NULL DEFAULT 'young' COMMENT '年龄段 child/teen/young/middle/senior',
  `smile` decimal(4,2) NOT NULL DEFAULT 0.00 COMMENT '笑脸分数0-1',
  `face_json` varchar(1000) NOT NULL DEFAULT '' COMMENT '分析摘要JSON(bbox/score,不含向量)',
  `orig_path` varchar(255) NOT NULL DEFAULT '' COMMENT '私有原图相对路径 upload/selfie_private/{aid}/',
  `wm_path` varchar(255) NOT NULL DEFAULT '' COMMENT '公开水印预览图 upload/{aid}/selfie/',
  `face_id` int(11) NOT NULL DEFAULT 0 COMMENT '关联 ddwx_selfie_face.id(0=未建索引,手动抓拍降级)',
  `isdel` tinyint(1) NOT NULL DEFAULT 0 COMMENT '软删(用户删除权/管理删除)',
  `deletetime` int(11) NOT NULL DEFAULT 0,
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_md_time` (`aid`,`md`,`createtime`),
  KEY `idx_face` (`face_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自拍抓拍记录';

-- 3) 人脸特征索引（检索核心；512维float32=2048字节BLOB；留存期物理删除）
--    向量为明文存储：检索需明文余弦比较（技术方案§7.3已披露残余风险与缓解措施）
CREATE TABLE IF NOT EXISTS `ddwx_selfie_face` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `md` int(11) NOT NULL DEFAULT 0 COMMENT '门店 ddwx_mendian.id',
  `capture_id` int(11) NOT NULL DEFAULT 0 COMMENT '关联 ddwx_selfie_capture.id',
  `emb` blob NOT NULL COMMENT '归一化512维特征向量(2048字节小端float32)',
  `gender` varchar(16) NOT NULL DEFAULT 'unknown',
  `age_group` varchar(16) NOT NULL DEFAULT 'young',
  `isdel` tinyint(1) NOT NULL DEFAULT 0,
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_md_time` (`aid`,`md`,`createtime`),
  KEY `idx_capture` (`capture_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自拍人脸特征索引';

-- 4) 门店-模板绑定（推荐模板优先级数据源；模板消费 ddwx_photo_template 只读）
CREATE TABLE IF NOT EXISTS `ddwx_selfie_bind` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0,
  `md` int(11) NOT NULL DEFAULT 0 COMMENT '门店 ddwx_mendian.id',
  `template_id` int(11) NOT NULL DEFAULT 0 COMMENT '模板 ddwx_photo_template.id',
  `gender_limit` varchar(16) NOT NULL DEFAULT 'all' COMMENT '适用性别 all/male/female',
  `priority` int(11) NOT NULL DEFAULT 0 COMMENT '优先级,大在前',
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bind` (`aid`,`md`,`template_id`),
  KEY `idx_md` (`md`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自拍门店模板绑定';

-- 5) 自拍订单（订单即生成记录；结构与 ddwx_photo_order 同构克隆+门店/抓拍关联）
--    状态机: 0待支付 1已支付待生成 2生成中 3生成完成 4生成失败 5已退款
CREATE TABLE IF NOT EXISTS `ddwx_selfie_order` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0,
  `md` int(11) NOT NULL DEFAULT 0 COMMENT '门店 ddwx_mendian.id',
  `mid` int(11) NOT NULL DEFAULT 0 COMMENT '购买会员ID',
  `capture_id` int(11) NOT NULL DEFAULT 0 COMMENT '抓拍记录 ddwx_selfie_capture.id',
  `template_id` int(11) NOT NULL DEFAULT 0,
  `template_name` varchar(100) NOT NULL DEFAULT '' COMMENT '模板名称快照(模板删除免疫)',
  `workflow_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'workflow ID快照',
  `params` text COMMENT '生成参数JSON快照(订单级回放依据,同photo)',
  `ordernum` varchar(30) NOT NULL DEFAULT '' COMMENT '订单号',
  `payorderid` int(11) NOT NULL DEFAULT 0 COMMENT '关联 ddwx_payorder.id(type=selfie)',
  `price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '实付金额',
  `point_cost` int(11) NOT NULL DEFAULT 0 COMMENT '点数计费消耗(>0即点数单)',
  `status` tinyint(2) NOT NULL DEFAULT 0 COMMENT '状态机: 0待支付 1已支付待生成 2生成中 3生成完成 4生成失败 5已退款',
  `error_msg` varchar(500) NOT NULL DEFAULT '',
  `output_path` varchar(255) NOT NULL DEFAULT '' COMMENT '成品图私有目录相对路径(签名URL交付)',
  `output_meta` varchar(500) NOT NULL DEFAULT '' COMMENT '成品元数据JSON(mime/width/height)',
  `job_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'NodeTool job ID',
  `trigger_time` int(11) NOT NULL DEFAULT 0 COMMENT '生成派发时间',
  `finish_time` int(11) NOT NULL DEFAULT 0 COMMENT '终态时间',
  `retry_count` tinyint(2) NOT NULL DEFAULT 0 COMMENT '自动补偿触发次数',
  `refund_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '退款: 0未退 1已退款 2退款失败 3退款中',
  `refund_time` int(11) NOT NULL DEFAULT 0,
  `refund_log` text COMMENT '退款留痕',
  `privacy_version` varchar(32) NOT NULL DEFAULT '' COMMENT '隐私协议同意版本(合规红线留证)',
  `consent_time` int(11) NOT NULL DEFAULT 0 COMMENT '同意时间戳',
  `isdel` tinyint(1) NOT NULL DEFAULT 0 COMMENT '用户删除权(软删+物理清理)',
  `deletetime` int(11) NOT NULL DEFAULT 0,
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ordernum` (`ordernum`),
  KEY `idx_aid_mid` (`aid`,`mid`,`status`),
  KEY `idx_aid_md` (`aid`,`md`,`createtime`),
  KEY `idx_payorderid` (`payorderid`),
  KEY `idx_status_trigger` (`status`,`trigger_time`),
  KEY `idx_capture` (`capture_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自拍生成订单';

-- 6) 种子数据：默认租户配置（上线前替换真实密钥；face_url 默认本机回环）
INSERT IGNORE INTO `ddwx_selfie_set`
  (`aid`,`face_url`,`face_secret`,`webhook_secret`,`water_text`,`status`,`createtime`,`updatetime`)
VALUES (1,'http://127.0.0.1:18630','','CHANGE_ME_SELFIE_WEBHOOK_SECRET','',1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());
