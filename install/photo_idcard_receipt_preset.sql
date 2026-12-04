-- ============================================================================
-- 身份证照（带回执单）模板预置 + 公安回执单链路数据预留（幂等，可重复执行）
-- 日期：2026-12-04
-- 依赖：证件照主题 id=437（select_mode=1）与分类体系已存在；
--       引擎工作流 photo_idphoto_idcard（id=731d69b3171d40fabfa7da4eb4283cc6，
--       n_crop=人脸构图裁切/350DPI）已建；插件 SPECS 已含 'idcard'（26×32mm 358×441px）。
-- 内容：
--   1) photo_template 新增「身份证照(白底带回执单)」单照模板（camera 实拍链路）
--   2) 挂入主题 437（C 端证件照主题列表可见可选）
--   3) photo_order 预留回执单申报字段（回执号/状态/文件/审核意见，默认值不影响存量单）
--   4) 新建商户公安回执账号绑定表 + 操作留痕表（仅预留契约，本阶段不对接公安系统）
-- 幂等范式：按 aid+name 判重插入；主题关联 WHERE NOT EXISTS；
--           加列走 information_schema 判存 + PREPARE；建表 CREATE TABLE IF NOT EXISTS。
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 1) 模板新增（身份证照规范：白底正面免冠，头高 15-20mm/照片高 32mm ≈ 47%-62%，
--    成品 358×441px @350DPI，满足公安制证/回执申报尺寸质量要求）
-- ---------------------------------------------------------------------------
INSERT INTO ddwx_photo_template
    (aid, bid, name, category, cate_id, tag_id, gid, fwid, location_ids,
     media_type, workflow_id, params_map, cover, price, sort, status,
     createtime, updatetime, point_price, photo_count, charge_mode)
SELECT 1, 0, '身份证照(白底带回执单)', 'idphoto', 260, 0, '', '', '',
     'photo', '731d69b3171d40fabfa7da4eb4283cc6',
     JSON_UNQUOTE(JSON_OBJECT(
       'spec', 'idcard',
       'dpi', 762,
       'size_mm', JSON_ARRAY(26, 32),
       'px', JSON_ARRAY(780, 960),
       'bg_color', 'white',
       'head_ratio', 0.55,
       'upload_mode', 'camera',
       'identity_lock', 'strict',
       'composable', 1,
       'prompt', '身份证照片制证标准：保持面部特征、脸型与五官与参考图完全一致。白色无阴影纯色背景，正面免冠坐姿，头部端正不倾斜，双眼平视镜头并自然睁开，嘴闭合不露齿，表情自然。眉毛、双耳完整露出，无头发遮挡面部，不戴帽子、头饰、墨镜及粗框眼镜，不化浓妆，不佩戴耳环项链等饰品。身着深色有领常服，衣领整齐。头顶与画面顶部保留适当空间，头部(含发顶至下巴)高度约占画面高度55%，人脸水平居中，双肩对称可见。图像清晰、无明显噪点、无修图美颜痕迹。',
       'capture_tip', '身份证制证标准：白色背景 · 正面免冠 · 露眉露耳 · 不戴帽子墨镜 · 不化浓妆 · 深色有领服装',
       'receipt', JSON_OBJECT('enabled', 1, 'standard', 'GA45007', 'channel', '', 'receipt_price', 15.00, 'delivery_options', JSON_ARRAY('email', 'post'))
     )),
     '', 9.90, 12, 1,
     UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 1, 'money'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM ddwx_photo_template WHERE aid = 1 AND name = '身份证照(白底带回执单)'
);

-- 已存在时对齐关键字段（幂等修复：工作流绑定/单照契约/采集方式，运营改价改文案不覆盖）
UPDATE ddwx_photo_template
SET workflow_id = '731d69b3171d40fabfa7da4eb4283cc6',
    photo_count = 1,
    params_map = JSON_SET(
        IF(JSON_VALID(params_map), params_map, '{}'),
        '$.spec', 'idcard', '$.dpi', 762, '$.px', JSON_ARRAY(780, 960),
        '$.upload_mode', 'camera',
        '$.receipt', JSON_OBJECT('enabled', 1, 'standard', 'GA45007', 'channel', '', 'receipt_price', 15.00, 'delivery_options', JSON_ARRAY('email', 'post'))
    ),
    updatetime = UNIX_TIMESTAMP()
WHERE aid = 1 AND name = '身份证照(白底带回执单)';

-- 封面补齐（仅空或旧问题图时回填，运营自传封面不覆盖；图片文件随仓库分发）
UPDATE ddwx_photo_template
SET cover = 'upload/1/photo_batch_idphoto/tpl_1237_20261204_132000.png'
WHERE aid = 1 AND name = '身份证照(白底带回执单)'
  AND (cover IS NULL OR cover = '' OR cover = 'upload/1/photo_batch_idphoto/tpl_1237_20261204_131200.png');

-- ---------------------------------------------------------------------------
-- 2) 挂入证件照主题 437（C 端 themeDetail 展示；仅新增关联行，不动既有挂载）
-- ---------------------------------------------------------------------------
INSERT INTO ddwx_photo_theme_template (aid, theme_id, template_id, createtime)
SELECT 1, 437, t.id, UNIX_TIMESTAMP()
FROM ddwx_photo_template t
WHERE t.aid = 1 AND t.name = '身份证照(白底带回执单)'
  AND NOT EXISTS (
      SELECT 1 FROM ddwx_photo_theme_template r
      WHERE r.aid = 1 AND r.theme_id = 437 AND r.template_id = t.id
  );

-- ---------------------------------------------------------------------------
-- 3) photo_order 回执单申报预留字段（默认空/0，存量单与既有链路零影响；
--    params 快照已含模板 receipt.{enabled,standard}，可判定订单是否带回执单）
-- ---------------------------------------------------------------------------
SET @dbname = DATABASE();
SET @tbl = 'ddwx_photo_order';

SET @has = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME=@tbl AND COLUMN_NAME='receipt_no');
SET @sql = IF(@has=0,
    CONCAT('ALTER TABLE ', @tbl, ' ADD COLUMN receipt_no varchar(64) NOT NULL DEFAULT "" COMMENT "公安回执单号(预留)"'),
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME=@tbl AND COLUMN_NAME='receipt_status');
SET @sql = IF(@has=0,
    CONCAT('ALTER TABLE ', @tbl, ' ADD COLUMN receipt_status tinyint NOT NULL DEFAULT 0 COMMENT "回执状态 0未申报 1待提交 2已提交待审核 3审核通过 4审核驳回(预留)"'),
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME=@tbl AND COLUMN_NAME='receipt_file');
SET @sql = IF(@has=0,
    CONCAT('ALTER TABLE ', @tbl, ' ADD COLUMN receipt_file varchar(255) NOT NULL DEFAULT "" COMMENT "公安回执文件相对路径(预留)"'),
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME=@tbl AND COLUMN_NAME='receipt_time');
SET @sql = IF(@has=0,
    CONCAT('ALTER TABLE ', @tbl, ' ADD COLUMN receipt_time int NOT NULL DEFAULT 0 COMMENT "回执提交/生成时间戳(预留)"'),
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME=@tbl AND COLUMN_NAME='receipt_audit_msg');
SET @sql = IF(@has=0,
    CONCAT('ALTER TABLE ', @tbl, ' ADD COLUMN receipt_audit_msg varchar(255) NOT NULL DEFAULT "" COMMENT "公安审核意见(预留)"'),
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 回执单收件方式与费用（下单时选择：email 电子邮件自印 / post 邮寄；金额另计 receipt_fee）
SET @has = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME=@tbl AND COLUMN_NAME='receipt_method');
SET @sql = IF(@has=0,
    CONCAT('ALTER TABLE ', @tbl, ' ADD COLUMN receipt_method varchar(20) NOT NULL DEFAULT "" COMMENT "回执收件方式 email电子邮件 post邮寄 空=未选回执"'),
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME=@tbl AND COLUMN_NAME='receipt_contact');
SET @sql = IF(@has=0,
    CONCAT('ALTER TABLE ', @tbl, ' ADD COLUMN receipt_contact varchar(255) NOT NULL DEFAULT "" COMMENT "回执收件信息(邮箱地址或邮寄地址,按method含义)"'),
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME=@tbl AND COLUMN_NAME='receipt_fee');
SET @sql = IF(@has=0,
    CONCAT('ALTER TABLE ', @tbl, ' ADD COLUMN receipt_fee decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT "回执单费(下单时服务端计价,已含在price合计内)"'),
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- 4) 商户公安回执账号绑定表 + 操作留痕表（接口契约预留，凭证字段存密文）
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ddwx_photo_police_account (
    id int NOT NULL AUTO_INCREMENT,
    aid int NOT NULL DEFAULT 0 COMMENT '租户/站点',
    bid int NOT NULL DEFAULT 0 COMMENT '商户 0=站点级',
    platform varchar(32) NOT NULL DEFAULT 'default' COMMENT '公安回执平台标识(如 gd/zj/sz,default=通用)',
    name varchar(100) NOT NULL DEFAULT '' COMMENT '绑定账号名称(展示用)',
    api_url varchar(255) NOT NULL DEFAULT '' COMMENT '公安接口地址',
    notify_url varchar(255) NOT NULL DEFAULT '' COMMENT '我方回调地址',
    app_id varchar(128) NOT NULL DEFAULT '' COMMENT '平台账号标识',
    credential_cipher text COMMENT '凭证密文(AES,禁止明文;空=未设置)',
    bind_status tinyint NOT NULL DEFAULT 0 COMMENT '0未绑定 1已绑定 2异常',
    last_test_time int NOT NULL DEFAULT 0 COMMENT '最近连通性测试时间',
    last_test_msg varchar(255) NOT NULL DEFAULT '' COMMENT '最近测试结果摘要',
    remark varchar(255) NOT NULL DEFAULT '',
    admin_uid int NOT NULL DEFAULT 0 COMMENT '最近操作管理员',
    createtime int NOT NULL DEFAULT 0,
    updatetime int NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_aid_bid (aid, bid),
    KEY idx_aid_platform (aid, platform)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='照相馆-公安回执账号绑定(预留)';

CREATE TABLE IF NOT EXISTS ddwx_photo_police_log (
    id int NOT NULL AUTO_INCREMENT,
    aid int NOT NULL DEFAULT 0,
    bid int NOT NULL DEFAULT 0,
    account_id int NOT NULL DEFAULT 0,
    action varchar(32) NOT NULL DEFAULT '' COMMENT 'bind/unbind/test/submit/query',
    admin_uid int NOT NULL DEFAULT 0 COMMENT '操作管理员(留痕)',
    detail varchar(500) NOT NULL DEFAULT '' COMMENT '操作摘要(禁止记录凭证明文)',
    createtime int NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_aid_account (aid, account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='照相馆-公安回执操作留痕(预留)';

-- 校验输出
SELECT id, name, photo_count, workflow_id,
       JSON_UNQUOTE(JSON_EXTRACT(params_map,'$.spec')) spec,
       JSON_UNQUOTE(JSON_EXTRACT(params_map,'$.upload_mode')) upload_mode,
       JSON_EXTRACT(params_map,'$.receipt') receipt
FROM ddwx_photo_template WHERE aid=1 AND name='身份证照(白底带回执单)';
SELECT r.template_id FROM ddwx_photo_theme_template r
JOIN ddwx_photo_template t ON t.id=r.template_id
WHERE r.aid=1 AND r.theme_id=437 AND t.name='身份证照(白底带回执单)';
