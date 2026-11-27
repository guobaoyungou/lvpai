-- 艺为AI照相馆 H5 上线升级（P1 末段）
-- 用途：隐私同意留证 + 用户删除入口（合规三件套之留证/删除）
-- 执行：mysql -u eivie_cn -p*** eivie_cn < photo_upgrade_h5.sql
-- 幂等：ALTER 前先判断列存在（MySQL 5.7 无 IF NOT EXISTS，用存储过程兜底）

DELIMITER $$
DROP PROCEDURE IF EXISTS `photo_upgrade_h5`$$
CREATE PROCEDURE `photo_upgrade_h5`()
BEGIN
    -- isdel 用户删除标记
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='isdel') THEN
        ALTER TABLE `ddwx_photo_order`
            ADD COLUMN `isdel` tinyint(1) NOT NULL DEFAULT 0 COMMENT '用户删除: 0否 1已删除' AFTER `refund_status`;
    END IF;
    -- deletetime 删除时间
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='deletetime') THEN
        ALTER TABLE `ddwx_photo_order`
            ADD COLUMN `deletetime` int(11) NOT NULL DEFAULT 0 COMMENT '删除时间' AFTER `isdel`;
    END IF;
    -- privacy_version 隐私协议版本（留证）
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='privacy_version') THEN
        ALTER TABLE `ddwx_photo_order`
            ADD COLUMN `privacy_version` varchar(20) NOT NULL DEFAULT '' COMMENT '同意的隐私协议版本' AFTER `deletetime`;
    END IF;
    -- consent_time 同意时间（留证）
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_order' AND COLUMN_NAME='consent_time') THEN
        ALTER TABLE `ddwx_photo_order`
            ADD COLUMN `consent_time` int(11) NOT NULL DEFAULT 0 COMMENT '隐私协议同意时间' AFTER `privacy_version`;
    END IF;
END$$
DELIMITER ;
CALL `photo_upgrade_h5`();
DROP PROCEDURE IF EXISTS `photo_upgrade_h5`;
