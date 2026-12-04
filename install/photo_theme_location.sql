-- =====================================================================
-- AI照相馆 · 主题模板地点字段升级（复用商户地址存储形态：省市区+详细地址+经纬度）
-- 与模板地点（photo_template_location.sql）同构，photo_theme 原无地点/地域字段，纯新增
-- 幂等：存储过程判列后 ALTER，可重复执行
-- 执行方式：mysql -u <user> -p <db> < photo_theme_location.sql
-- =====================================================================

DELIMITER $$
CREATE PROCEDURE `photo_theme_location_upgrade`()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='province') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `province` varchar(100) NOT NULL DEFAULT '' COMMENT '模板地点-省' AFTER `fwid`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='city') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `city` varchar(100) NOT NULL DEFAULT '' COMMENT '模板地点-市' AFTER `province`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='district') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `district` varchar(100) NOT NULL DEFAULT '' COMMENT '模板地点-区县' AFTER `city`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='address') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `address` varchar(255) NOT NULL DEFAULT '' COMMENT '模板地点-详细地址' AFTER `district`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='longitude') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `longitude` varchar(255) NOT NULL DEFAULT '' COMMENT '模板地点-经度' AFTER `address`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='latitude') THEN
        ALTER TABLE `ddwx_photo_theme`
            ADD COLUMN `latitude` varchar(255) NOT NULL DEFAULT '' COMMENT '模板地点-纬度' AFTER `longitude`;
    END IF;
END$$
DELIMITER ;
CALL `photo_theme_location_upgrade`();
DROP PROCEDURE IF EXISTS `photo_theme_location_upgrade`;
