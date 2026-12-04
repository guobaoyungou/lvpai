-- =====================================================================
-- AI照相馆 · 模板地点字段升级（复用商户地址存储形态：省市区+详细地址+经纬度）
-- 替代模板编辑页原「地域标签」选择；location_ids 列保留不删，存量数据与 C 端筛选不受影响
-- 幂等：存储过程判列后 ALTER，可重复执行
-- 执行方式：mysql -u <user> -p <db> < photo_template_location.sql
-- =====================================================================

DELIMITER $$
CREATE PROCEDURE `photo_template_location_upgrade`()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='province') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `province` varchar(100) NOT NULL DEFAULT '' COMMENT '模板地点-省' AFTER `location_ids`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='city') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `city` varchar(100) NOT NULL DEFAULT '' COMMENT '模板地点-市' AFTER `province`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='district') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `district` varchar(100) NOT NULL DEFAULT '' COMMENT '模板地点-区县' AFTER `city`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='address') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `address` varchar(255) NOT NULL DEFAULT '' COMMENT '模板地点-详细地址' AFTER `district`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='longitude') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `longitude` varchar(255) NOT NULL DEFAULT '' COMMENT '模板地点-经度' AFTER `address`;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='latitude') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `latitude` varchar(255) NOT NULL DEFAULT '' COMMENT '模板地点-纬度' AFTER `longitude`;
    END IF;
END$$
DELIMITER ;
CALL `photo_template_location_upgrade`();
DROP PROCEDURE IF EXISTS `photo_template_location_upgrade`;
