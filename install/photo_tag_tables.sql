-- =====================================================================
-- AI照相馆 · 适合标签建表 + 主题关联列升级 + 默认标签
-- 标签独立成表（aid 租户隔离），主题模板通过 photo_theme.tag_id 单选关联
-- 幂等：CREATE IF NOT EXISTS / 存储过程判列 / INSERT IGNORE，可重复执行
-- 执行方式：mysql -u eivie_cn -p eivie_cn < photo_tag_tables.sql
-- =====================================================================

-- 1) 适合标签表
CREATE TABLE IF NOT EXISTS `ddwx_photo_tag` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '标签名称',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '序号,越大越靠前',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1启用 0停用',
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aid_name` (`aid`,`name`),
  KEY `idx_aid_status` (`aid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆适合标签';

-- 2) 主题表升级：新增单选标签列（幂等，存储过程判列后 ALTER）
DELIMITER $$
CREATE PROCEDURE `photo_tag_upgrade`()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='tag_id') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `tag_id` int(11) NOT NULL DEFAULT 0 COMMENT '适合标签ID,0=未设置' AFTER `description`;
    END IF;
END$$
DELIMITER ;
CALL `photo_tag_upgrade`();
DROP PROCEDURE IF EXISTS `photo_tag_upgrade`;

-- 3) 默认标签：8 个内置人群标签（INSERT IGNORE + uk_aid_name 保证幂等）
INSERT IGNORE INTO `ddwx_photo_tag` (`aid`,`name`,`sort`,`status`,`createtime`,`updatetime`) VALUES
(1,'男士',100,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,'女士',90,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,'男宝',80,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,'女宝',70,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,'情侣',60,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,'全家福',50,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,'闺蜜',40,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,'兄弟',30,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());
