-- =====================================================================
-- 自拍功能 · 门店选片相册增量建表
-- 选片成片（抓拍自动生成的待售成片）+ 选片支付批次
-- 幂等：可重复执行；不改动既有自拍表结构（selfie_set 仅增列）
-- 计费口径（商户承担生成成本）：
--   生成前按模板 point_price 扣抓拍所属商户 ddwx_business.ai_tokens（流水 ai_token_log，
--   type=consume_selfie/refund_selfie，module=ot_selfie，task_id=picknum/ordernum 可追溯）；
--   bid<=0 或商户无行（平台自营）时 0 成本生成，不扣点不欠账。
--   C 端用户不消耗不支付 token；选片支付经 payorder(bid=商户) 全额归商户。
-- =====================================================================

CREATE TABLE IF NOT EXISTS `ddwx_selfie_pick` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID(生成成本承担方)',
  `md` int(11) NOT NULL DEFAULT 0 COMMENT '门店ID',
  `capture_id` int(11) NOT NULL DEFAULT 0 COMMENT '抓拍记录ID(ddwx_selfie_capture.id)',
  `template_id` int(11) NOT NULL DEFAULT 0 COMMENT 'AI照相馆模板ID',
  `template_name` varchar(100) NOT NULL DEFAULT '' COMMENT '模板名称快照',
  `workflow_id` varchar(64) NOT NULL DEFAULT '' COMMENT '生成工作流ID',
  `params` text COMMENT '模板参数快照(params_map)',
  `picknum` varchar(32) NOT NULL DEFAULT '' COMMENT '选片编号(Token流水task_id)',
  `price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '顾客选购价(元)，支付全额归商户',
  `point_cost` int(11) NOT NULL DEFAULT 0 COMMENT '生成消耗商户Token数(=模板point_price)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0待生成 1待付款(可轮播可选) 2已售(已关联账户) 3生成失败 4生成中',
  `output_path` varchar(255) NOT NULL DEFAULT '' COMMENT '无水印成片(私有目录，签名交付)',
  `wm_path` varchar(255) NOT NULL DEFAULT '' COMMENT '水印预览(公开目录)',
  `output_meta` varchar(255) NOT NULL DEFAULT '' COMMENT '成品元数据JSON(mime/width/height)',
  `job_id` varchar(64) NOT NULL DEFAULT '' COMMENT '引擎任务ID',
  `gen_time` int(11) NOT NULL DEFAULT 0 COMMENT '本次生成开始时间',
  `mid` int(11) NOT NULL DEFAULT 0 COMMENT '购买会员ID(售出后回填)',
  `batch_id` int(11) NOT NULL DEFAULT 0 COMMENT '选片批次ID(售出后回填)',
  `payorderid` int(11) NOT NULL DEFAULT 0 COMMENT '支付单ID(售出后回填)',
  `privacy_version` varchar(32) NOT NULL DEFAULT '' COMMENT '隐私协议版本(生成时留证)',
  `error_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '生成失败原因',
  `isdel` tinyint(1) NOT NULL DEFAULT 0,
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_picknum` (`picknum`),
  KEY `idx_aid_md_cap` (`aid`,`md`,`capture_id`),
  KEY `idx_aid_status` (`aid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自拍门店选片成片';

CREATE TABLE IF NOT EXISTS `ddwx_selfie_pick_batch` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID(收款方)',
  `md` int(11) NOT NULL DEFAULT 0 COMMENT '门店ID',
  `mid` int(11) NOT NULL DEFAULT 0 COMMENT '购买会员ID',
  `picknum` varchar(32) NOT NULL DEFAULT '' COMMENT '批次编号',
  `item_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '所选成片ID,逗号分隔',
  `total_money` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '应付总额(元)',
  `payorderid` int(11) NOT NULL DEFAULT 0 COMMENT '支付单ID(ddwx_payorder.id)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0待支付 1已支付(成片已关联账户)',
  `paidtime` int(11) NOT NULL DEFAULT 0,
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_picknum` (`picknum`),
  KEY `idx_aid_mid_status` (`aid`,`mid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自拍选片支付批次';

-- selfie_set 相册配置增列（幂等，不修改既有列）
DELIMITER $$
CREATE PROCEDURE `selfie_pick_upgrade`()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_selfie_set' AND COLUMN_NAME='album_on') THEN
        ALTER TABLE `ddwx_selfie_set`
            ADD COLUMN `album_on` tinyint(1) NOT NULL DEFAULT 1 COMMENT '门店选片相册开关' AFTER `status`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_selfie_set' AND COLUMN_NAME='album_style') THEN
        ALTER TABLE `ddwx_selfie_set`
            ADD COLUMN `album_style` varchar(20) NOT NULL DEFAULT 'cube' COMMENT '相册样式:ball球/flip翻书/gallery瀑布流/heart爱心墙/cube立方体' AFTER `album_on`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_selfie_set' AND COLUMN_NAME='album_group_seconds') THEN
        ALTER TABLE `ddwx_selfie_set`
            ADD COLUMN `album_group_seconds` int(11) NOT NULL DEFAULT 8 COMMENT '每组人像轮播切换时间(秒,3-60)' AFTER `album_style`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_selfie_set' AND COLUMN_NAME='album_face_play') THEN
        ALTER TABLE `ddwx_selfie_set`
            ADD COLUMN `album_face_play` tinyint(1) NOT NULL DEFAULT 0 COMMENT '人像识别播放开关(拍照找人并跳组)' AFTER `album_group_seconds`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_selfie_set' AND COLUMN_NAME='album_gen_count') THEN
        ALTER TABLE `ddwx_selfie_set`
            ADD COLUMN `album_gen_count` int(11) NOT NULL DEFAULT 3 COMMENT '每人像自动生成成片数(1-9)' AFTER `album_face_play`;
    END IF;
END$$
CALL `selfie_pick_upgrade`()$$
DROP PROCEDURE IF EXISTS `selfie_pick_upgrade`$$
DELIMITER ;
