-- ------------------------------------------------------------------
-- 「证件照」统一主题入口预置（幂等，可重复执行）
-- 目标库 eivie_cn，aid=1，bid=0（平台自营）
-- 目的：创作 → 主题模板 建/复用一个名为「证件照」的 photo_theme，把 AI照相馆/证件照
--       体系下的全部证件照照片模板（category='idphoto'、media_type='photo'、photo_count=1）
--       统一挂载，C 端用户仅感知「主题」，进入后选类型 → 上传 → 按所选模板价付款生成。
--
-- 关联范围（动态判存，不写死 id，随上下架自愈）：
--   ddwx_photo_template 中 category='idphoto' AND media_type='photo' AND photo_count=1
--   AND（cate_id ∈ 通用尺寸照/证件办理/考试求职/生活公证 四个二级 [259,260,261,262]
--        OR id ∈ 存量一寸/二寸 [1,2,3,7]）
--   → 命中 51 条：45 新上架 + 4 存量(id1/2/3/7) + 2 下架占位(换装/儿童姿态)。
--   说明：占位模板(status=0)也一并建立关联，ApiPhoto::getThemeTemplates 现按 t.status=1
--         过滤，故 C 端此刻只展示 49 条；待 NodeTool 补齐工作流并把占位模板上架后，
--         无需重跑本脚本即自动纳入主题（关联已在）。video 类 id8 不纳入（非证件照照片模板）。
--
-- 零破坏：主题按 aid+bid+name 判存；关联 UNIQUE(theme_id,template_id) INSERT IGNORE；
--         不删除/不覆盖任何既有主题、模板、分类、订单、主题关联。
-- 范式参考：photo_theme_preset2.sql / photo_idphoto_tpl_preset.sql
-- ------------------------------------------------------------------

-- 0) photo_theme 幂等加列 select_mode（tinyint 默认0=多选批量；1=单选按模板价）
--    对应后端 ApiPhoto::themeDetail/createOrder 与后台主题编辑页「选择模式」。
SET @c_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ddwx_photo_theme' AND COLUMN_NAME='select_mode');
SET @sql = IF(@c_exists=0,
  'ALTER TABLE ddwx_photo_theme ADD COLUMN select_mode tinyint(1) NOT NULL DEFAULT 0 COMMENT ''选择模式:0多选批量(主题价)1单选(按模板价)'' AFTER included_count',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 1) 主题「证件照」：不存在则新建（status=1 上架，select_mode=1 单选按模板价）；存在则仅确保上架+单选，
--    其余字段（名称/描述/价格/排序等）一律不动，避免覆盖运营已配置内容。
INSERT INTO ddwx_photo_theme
  (aid,bid,name,description,tag_id,cover,sharetitle,sharedesc,base_price,included_count,extra_price,sales,sort,status,select_mode,createtime,updatetime)
SELECT 1,0,'证件照',
       '上传一张正面人像，选择所需证件照类型（尺寸与底色），即可生成对应规格的证件照成品。覆盖一寸/二寸/三寸等通用尺寸、护照/签证/驾照等证件办理、公务员/教资/四六级等考试求职、结婚登记/简历形象照等生活公证场景。',
       0,'','证件照','一张照片，搞定所有证件照类型',
       9.90,1,9.90,0,50,1,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM ddwx_photo_theme t WHERE t.aid=1 AND t.bid=0 AND t.name='证件照'
);

-- 已存在同名主题时，仅确保其为上架+单选模式（幂等补齐，不改其它字段）
UPDATE ddwx_photo_theme SET status=1, select_mode=1, updatetime=UNIX_TIMESTAMP()
WHERE aid=1 AND bid=0 AND name='证件照' AND (status<>1 OR select_mode<>1);

-- 2) 主题挂「证件照」二级分类（photo_theme_category，与主题编辑页分类勾选回显同构，UNIQUE 幂等）
--    路径：Ai照相馆(1) → 证件照(36)。挂到证件照节点，使装修组件/主题列表按证件照分类可命中本主题。
INSERT IGNORE INTO ddwx_photo_theme_category (aid,theme_id,category_id,createtime)
SELECT 1,th.id,36,UNIX_TIMESTAMP()
FROM ddwx_photo_theme th
WHERE th.aid=1 AND th.bid=0 AND th.name='证件照';

-- 3) 关联全部证件照照片模板（动态取，覆盖四个二级子分类挂载模板 + 存量一寸/二寸）
--    仅关联 category='idphoto' 且 media_type='photo' 且 photo_count=1 的模板；
--    含 status=0 占位（上架后自动可见）；不含 video（如 id8）。
INSERT IGNORE INTO ddwx_photo_theme_template (aid,theme_id,template_id,createtime)
SELECT 1,th.id,p.id,UNIX_TIMESTAMP()
FROM ddwx_photo_theme th
JOIN ddwx_photo_template p
  ON p.aid=1 AND p.category='idphoto' AND p.media_type='photo' AND p.photo_count=1
 AND (p.cate_id IN (
        SELECT c.id FROM ddwx_photo_category c
        WHERE c.aid=1 AND c.pid=36 AND c.name IN ('通用尺寸照','证件办理','考试求职','生活公证')
      ) OR p.id IN (1,2,3,7))
WHERE th.aid=1 AND th.bid=0 AND th.name='证件照';

-- ------------------------------------------------------------------
-- 运营/上架说明：
-- 1) 本主题在「创作 → 主题模板」名为「证件照」，status=1 已上架，关联约 51 个证件照照片模板
--    （C 端展示其中 status=1 的约 49 个）；主题封面自动取关联模板封面轮播，无需单独上传。
-- 2) base_price=9.90 / included_count=1 / extra_price=9.90 仅为“批量模式”占位价；
--    证件照诉求为「单选一种类型、按该模板 price/charge_mode 付款」，需配合前端最小改动
--    （详见交付说明“前端改动方案”）。改动上线前，若沿用现主题批量下单，将按主题价计费，
--    建议改动上线前把本主题保持下架(status=0)或确认按主题价可接受。
-- 3) 换装/儿童姿态 2 个占位模板的 workflow_id 待 NodeTool 建好工作流后在模板编辑页绑定并上架，
--    上架即自动出现在本主题，无需重跑本脚本。
-- 4) 回滚（仅撤销本批主题与关联，不动模板/分类/订单）：
--    -- 删除本主题对证件照模板的关联
--    DELETE tt FROM ddwx_photo_theme_template tt
--      JOIN ddwx_photo_theme th ON th.id=tt.theme_id AND th.aid=tt.aid
--      JOIN ddwx_photo_template p ON p.id=tt.template_id
--      WHERE th.aid=1 AND th.name='证件照' AND p.category='idphoto';
--    -- 删除本主题的分类关联
--    DELETE tc FROM ddwx_photo_theme_category tc JOIN ddwx_photo_theme th ON th.id=tc.theme_id
--      WHERE th.aid=1 AND th.name='证件照' AND tc.category_id=36;
--    -- 如需删除主题本身（确认无其它关联后再执行）
--    DELETE FROM ddwx_photo_theme WHERE aid=1 AND bid=0 AND name='证件照';
-- ------------------------------------------------------------------
