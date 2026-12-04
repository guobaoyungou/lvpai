-- =====================================================================
-- AI照相馆 · 模板编辑页对齐主题模板：多选创作分类 / 适合标签 / 商品分组 / 商品服务
-- photo_template 加 tag_id（单选标签）、gid（商品分组CSV）、fwid（商品服务CSV）列
-- 新建 photo_template_category 多选分类关联表（与 photo_theme_category 同构）
-- 幂等：CREATE IF NOT EXISTS / 存储过程判列 / INSERT IGNORE，可重复执行
-- 执行方式：mysql -u eivie_cn -p eivie_cn < photo_template_ops.sql
-- =====================================================================

-- 1) 模板表升级：新增标签/分组/服务列（幂等，存储过程判列后 ALTER）
DELIMITER $$
CREATE PROCEDURE `photo_template_ops_upgrade`()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='tag_id') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `tag_id` int(11) NOT NULL DEFAULT 0 COMMENT '适合标签ID,0=未设置' AFTER `cate_id`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='gid') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `gid` varchar(255) NOT NULL DEFAULT '' COMMENT '商品分组ID,逗号分隔' AFTER `tag_id`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='fwid') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `fwid` varchar(255) NOT NULL DEFAULT '' COMMENT '商品服务ID,逗号分隔' AFTER `gid`;
    END IF;
END$$
DELIMITER ;
CALL `photo_template_ops_upgrade`();
DROP PROCEDURE IF EXISTS `photo_template_ops_upgrade`;

-- 2) 模板-创作分类多选关联表（与 photo_theme_category 同构）
CREATE TABLE IF NOT EXISTS `ddwx_photo_template_category` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `template_id` int(11) NOT NULL DEFAULT 0 COMMENT '模板ID',
  `category_id` int(11) NOT NULL DEFAULT 0 COMMENT '创作分类ID',
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_tpl_category` (`template_id`,`category_id`),
  KEY `idx_aid_category` (`aid`,`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆模板-创作分类多选关联';

-- 3) 存量迁移：已有单选 cate_id 的模板写入关联表（INSERT IGNORE 幂等，cate_id 列保留兼容 C 端）
INSERT IGNORE INTO `ddwx_photo_template_category` (`aid`,`template_id`,`category_id`,`createtime`)
SELECT `aid`,`id`,`cate_id`,UNIX_TIMESTAMP() FROM `ddwx_photo_template` WHERE `cate_id` > 0;
