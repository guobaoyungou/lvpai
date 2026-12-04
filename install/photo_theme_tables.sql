-- =====================================================================
-- AI照相馆 · 主题模板增量建表
-- 主题 = 1 个套餐计价规则 + N 个现有照片模板
-- 幂等：可重复执行；不改动普通模板与历史订单数据
-- =====================================================================

CREATE TABLE IF NOT EXISTS `ddwx_photo_theme` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '主题名称',
  `description` text COMMENT '主题说明',
  `cid` varchar(255) NOT NULL DEFAULT '' COMMENT '商城商品分类ID,逗号分隔',
  `gid` varchar(255) NOT NULL DEFAULT '' COMMENT '商品分组ID,逗号分隔',
  `fwid` varchar(255) NOT NULL DEFAULT '' COMMENT '商品服务ID,逗号分隔',
  `cover` varchar(255) NOT NULL DEFAULT '' COMMENT '主题封面',
  `sharetitle` varchar(255) NOT NULL DEFAULT '' COMMENT '分享标题',
  `sharepic` varchar(255) NOT NULL DEFAULT '' COMMENT '分享图标',
  `sharedesc` varchar(255) NOT NULL DEFAULT '' COMMENT '分享描述',
  `base_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '基础价(元)',
  `included_count` int(11) NOT NULL DEFAULT 0 COMMENT '基础价包含模板数',
  `extra_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '超出包含数量后每个模板加价(元)',
  `sales` int(11) NOT NULL DEFAULT 0 COMMENT '基础销量',
  `member_level_discount_status` tinyint(1) NOT NULL DEFAULT -1 COMMENT '-1跟随系统 1参与会员折扣 0不参与',
  `commissionset` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0会员等级 1比例 2金额 3积分 -1不参与',
  `commissiondata1` text COMMENT '分销比例',
  `commissiondata2` text COMMENT '分销金额',
  `commissiondata3` text COMMENT '分销积分',
  `scoredkmaxset` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0系统 1比例 2金额 -1禁用',
  `scoredkmaxval` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '积分抵扣上限',
  `showtj` varchar(255) NOT NULL DEFAULT '-1,-2' COMMENT '显示条件',
  `gettj` varchar(255) NOT NULL DEFAULT '-1' COMMENT '购买条件',
  `start_time` datetime DEFAULT NULL COMMENT '上架开始时间',
  `end_time` datetime DEFAULT NULL COMMENT '上架结束时间',
  `start_hours` varchar(5) NOT NULL DEFAULT '' COMMENT '周期上架开始',
  `end_hours` varchar(5) NOT NULL DEFAULT '' COMMENT '周期上架结束',
  `sort` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1上架 0下架',
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_bid_status` (`aid`,`bid`,`status`),
  KEY `idx_aid_bid_sort` (`aid`,`bid`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆主题模板';

CREATE TABLE IF NOT EXISTS `ddwx_photo_theme_template` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `theme_id` int(11) NOT NULL DEFAULT 0 COMMENT '主题ID',
  `template_id` int(11) NOT NULL DEFAULT 0 COMMENT 'AI照相馆模板ID',
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_theme_template` (`theme_id`,`template_id`),
  KEY `idx_aid_template` (`aid`,`template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆主题模板关联';

-- 主题与创作分类多对多：一个分类一条关系，避免多选相互覆盖
CREATE TABLE IF NOT EXISTS `ddwx_photo_theme_category` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `theme_id` int(11) NOT NULL DEFAULT 0 COMMENT '主题ID',
  `category_id` int(11) NOT NULL DEFAULT 0 COMMENT '创作分类ID',
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_theme_category` (`theme_id`,`category_id`),
  KEY `idx_aid_category` (`aid`,`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆主题创作分类关联';

DELIMITER $$
CREATE PROCEDURE `photo_theme_upgrade`()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='cid') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `cid` varchar(255) NOT NULL DEFAULT '' COMMENT '商城商品分类ID,逗号分隔' AFTER `description`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='gid') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `gid` varchar(255) NOT NULL DEFAULT '' COMMENT '商品分组ID,逗号分隔' AFTER `cid`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='fwid') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `fwid` varchar(255) NOT NULL DEFAULT '' COMMENT '商品服务ID,逗号分隔' AFTER `gid`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='sharetitle') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `sharetitle` varchar(255) NOT NULL DEFAULT '' COMMENT '分享标题' AFTER `cover`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='sharepic') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `sharepic` varchar(255) NOT NULL DEFAULT '' COMMENT '分享图标' AFTER `sharetitle`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='sharedesc') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `sharedesc` varchar(255) NOT NULL DEFAULT '' COMMENT '分享描述' AFTER `sharepic`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='theme_id') THEN
        ALTER TABLE `ddwx_photo_order`
            ADD COLUMN `theme_id` int(11) NOT NULL DEFAULT 0 COMMENT '主题模板ID,0=普通模板订单' AFTER `template_id`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='theme_name') THEN
        ALTER TABLE `ddwx_photo_order`
            ADD COLUMN `theme_name` varchar(100) NOT NULL DEFAULT '' COMMENT '主题名称快照' AFTER `theme_id`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='theme_batch_id') THEN
        ALTER TABLE `ddwx_photo_order`
            ADD COLUMN `theme_batch_id` varchar(32) NOT NULL DEFAULT '' COMMENT '主题订单批次号' AFTER `theme_name`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='sales') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `sales` int(11) NOT NULL DEFAULT 0 COMMENT '基础销量' AFTER `extra_price`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='member_level_discount_status') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `member_level_discount_status` tinyint(1) NOT NULL DEFAULT -1 COMMENT '-1跟随系统 1参与会员折扣 0不参与' AFTER `sales`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='commissionset') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `commissionset` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0会员等级 1比例 2金额 3积分 -1不参与' AFTER `member_level_discount_status`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='commissiondata1') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `commissiondata1` text COMMENT '分销比例' AFTER `commissionset`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='commissiondata2') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `commissiondata2` text COMMENT '分销金额' AFTER `commissiondata1`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='commissiondata3') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `commissiondata3` text COMMENT '分销积分' AFTER `commissiondata2`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='scoredkmaxset') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `scoredkmaxset` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0系统 1比例 2金额 -1禁用' AFTER `commissiondata3`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='scoredkmaxval') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `scoredkmaxval` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '积分抵扣上限' AFTER `scoredkmaxset`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='showtj') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `showtj` varchar(255) NOT NULL DEFAULT '-1,-2' COMMENT '显示条件' AFTER `scoredkmaxval`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='gettj') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `gettj` varchar(255) NOT NULL DEFAULT '-1' COMMENT '购买条件' AFTER `showtj`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='start_time') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `start_time` datetime DEFAULT NULL COMMENT '上架开始时间' AFTER `gettj`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='end_time') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `end_time` datetime DEFAULT NULL COMMENT '上架结束时间' AFTER `start_time`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='start_hours') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `start_hours` varchar(5) NOT NULL DEFAULT '' COMMENT '周期上架开始' AFTER `end_time`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='end_hours') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `end_hours` varchar(5) NOT NULL DEFAULT '' COMMENT '周期上架结束' AFTER `start_hours`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='commission_data') THEN
        ALTER TABLE `ddwx_photo_order` ADD COLUMN `commission_data` text COMMENT '主题佣金快照' AFTER `theme_batch_id`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='discount_money') THEN
        ALTER TABLE `ddwx_photo_order` ADD COLUMN `discount_money` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '会员折扣金额' AFTER `price`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='scoredk_money') THEN
        ALTER TABLE `ddwx_photo_order` ADD COLUMN `scoredk_money` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '积分抵扣金额' AFTER `discount_money`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='scoredkscore') THEN
        ALTER TABLE `ddwx_photo_order` ADD COLUMN `scoredkscore` int(11) NOT NULL DEFAULT 0 COMMENT '本单抵扣积分' AFTER `scoredk_money`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND INDEX_NAME='idx_theme_batch') THEN
        ALTER TABLE `ddwx_photo_order`
            ADD KEY `idx_theme_batch` (`aid`,`mid`,`theme_batch_id`);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='media_type') THEN
        ALTER TABLE `ddwx_photo_theme` ADD COLUMN `media_type` varchar(20) NOT NULL DEFAULT 'photo' COMMENT '媒体类型：photo照片/video视频/music音乐' AFTER `tag_id`;
    END IF;
END$$
DELIMITER ;
CALL `photo_theme_upgrade`();
DROP PROCEDURE IF EXISTS `photo_theme_upgrade`;

-- 初始化示例主题草稿：价格与关联模板由运营在后台配置，避免零价误上架
INSERT INTO `ddwx_photo_theme`
    (`aid`,`bid`,`name`,`description`,`cover`,`base_price`,`included_count`,`extra_price`,`sort`,`status`,`createtime`,`updatetime`)
SELECT 1,0,'国风粉色婚纱礼服','一个主题包含多种粉色婚纱与国风礼服风格，上传一张照片即可多选生成。','',0.00,0,0.00,0,0,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `ddwx_photo_theme` WHERE `aid`=1 AND `bid`=0 AND `name`='国风粉色婚纱礼服'
);
