-- =====================================================================
-- AI照相馆 · 创作分类 + 地域标签（创作中心「创作分类」菜单）
-- 依据《AI创作分类开发方案》：参照商城-商品分类（pid 树形）设计
-- 红线：只新建表；既有表只做幂等加列（宪法第五条，范式沿 photo_upgrade_h5.sql）
-- 目标库：eivie_cn（表前缀 ddwx_）
-- 幂等：IF NOT EXISTS / 存储过程判列存在，可重复执行
-- 执行方式：mysql -u eivie_cn -p eivie_cn < photo_category_tables.sql
-- =====================================================================

-- 1) 创作分类树（仿 ddwx_shop_category：pid 树，最深 3 级）
--    source=nodetool 的行来自「从 NodeTool 同步分类」（引擎 workflow.tags 聚合导入）
CREATE TABLE IF NOT EXISTS `ddwx_photo_category` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `pid` int(11) NOT NULL DEFAULT 0 COMMENT '父分类ID,0=一级',
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '分类名称',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT '分类图标(相对路径)',
  `source` varchar(20) NOT NULL DEFAULT 'manual' COMMENT '来源: manual手动/nodetool引擎同步',
  `tag` varchar(64) NOT NULL DEFAULT '' COMMENT '引擎标签原名(source=nodetool时)',
  `wf_count` int(11) NOT NULL DEFAULT 0 COMMENT '同步时该标签下引擎工作流数',
  `sort` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1启用 0停用',
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_pid` (`aid`,`pid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI创作分类树';

-- 2) 地域标签树（省-市-县区-景点 固定 4 级，独立于创作分类的筛选维度）
CREATE TABLE IF NOT EXISTS `ddwx_photo_location` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `pid` int(11) NOT NULL DEFAULT 0 COMMENT '父级ID,0=省',
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '名称(省/市/县区/景点)',
  `level` tinyint(2) NOT NULL DEFAULT 1 COMMENT '层级: 1省 2市 3县区 4景点',
  `sort` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1启用 0停用',
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_pid` (`aid`,`pid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI创作地域标签树';

-- 3) 工作流分类标注映射（工作流数据在 NodeTool 引擎侧，本站只存本地标注）
CREATE TABLE IF NOT EXISTS `ddwx_photo_workflow_cate` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `workflow_id` varchar(32) NOT NULL DEFAULT '' COMMENT 'NodeTool workflow ID(32位hex)',
  `cate_id` int(11) NOT NULL DEFAULT 0 COMMENT '创作分类ID,0=未分类',
  `location_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '地域标签ID集合,逗号分隔',
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aid_wf` (`aid`,`workflow_id`),
  KEY `idx_cate` (`aid`,`cate_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='工作流分类标注';

-- 4) 既有表 photo_template 幂等加列（只加列，不改既有列）
DELIMITER $$
DROP PROCEDURE IF EXISTS `photo_upgrade_category`$$
CREATE PROCEDURE `photo_upgrade_category`()
BEGIN
    -- is_recommend 推荐分类（移动端创作分类页推荐分组）
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_category' AND COLUMN_NAME='is_recommend') THEN
        ALTER TABLE `ddwx_photo_category`
            ADD COLUMN `is_recommend` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1推荐分类 0普通分类' AFTER `status`;
    END IF;
    -- cate_id 创作分类ID（原 category 字符串字段保留兼容，C 端老参数不受影响）
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='cate_id') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `cate_id` int(11) NOT NULL DEFAULT 0 COMMENT '创作分类ID(ddwx_photo_category.id),0=未分类' AFTER `category`;
    END IF;
    -- location_ids 地域标签ID集合（逗号分隔，多选）
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND COLUMN_NAME='location_ids') THEN
        ALTER TABLE `ddwx_photo_template`
            ADD COLUMN `location_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '地域标签ID集合,逗号分隔(ddwx_photo_location.id)' AFTER `cate_id`;
    END IF;
    -- 列表按分类筛选索引
    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_template' AND INDEX_NAME='idx_cate_id') THEN
        ALTER TABLE `ddwx_photo_template` ADD INDEX `idx_cate_id` (`cate_id`);
    END IF;
END$$
DELIMITER ;
CALL `photo_upgrade_category`();
DROP PROCEDURE IF EXISTS `photo_upgrade_category`;

-- 5) 种子：按现有 cateMap 建 4 个一级分类（同名不重复，幂等）
INSERT INTO `ddwx_photo_category` (`aid`,`pid`,`name`,`source`,`tag`,`sort`,`status`,`createtime`,`updatetime`)
SELECT 1, 0, t.name, 'manual', '', t.sort, 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM (
    SELECT '证件照' AS name, 100 AS sort UNION ALL
    SELECT '形象照', 90 UNION ALL
    SELECT '写真',   80 UNION ALL
    SELECT '国风',   70
) t
WHERE NOT EXISTS (
    SELECT 1 FROM `ddwx_photo_category` c WHERE c.`aid`=1 AND c.`pid`=0 AND c.`name`=t.name
);

-- 6) 存量迁移：模板按老 category 字符串回填 cate_id（仅回填 cate_id=0 的行，幂等）
UPDATE `ddwx_photo_template` p
JOIN `ddwx_photo_category` c ON c.`aid`=p.`aid` AND c.`pid`=0 AND c.`name`=(
    CASE p.`category`
        WHEN 'idphoto'  THEN '证件照'
        WHEN 'portrait' THEN '形象照'
        WHEN 'xiezhen'  THEN '写真'
        WHEN 'guofeng'  THEN '国风'
        ELSE '' END
)
SET p.`cate_id`=c.`id`
WHERE p.`cate_id`=0 AND p.`category` IN ('idphoto','portrait','xiezhen','guofeng');
