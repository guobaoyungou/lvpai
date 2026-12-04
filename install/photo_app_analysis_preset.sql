-- =====================================================================
-- 创作应用 · 形象分析改造 预置（幂等，可重复执行）
-- 目标库 eivie_cn，aid=1，bid=0（平台自营）；须先执行 photo_app_analysis_tables.sql
-- 内容：
--   1) 5 条隐藏风格模板 photo_template（category='portrait'，status=0 固定隐藏位：
--      不进 C 端模板橱窗、不挂任何主题，仅供应用按现有保脸工作流派发）；
--      复用形象照同款保脸工作流 754b4b3e05f84b37a60289f12bf58608，photo_count=1。
--   2) 把 5 条模板回填到 photo_app(code=analysis).settings.styles —— 仅当 styles
--      仍为空数组时写入，不覆盖后台已做的配置修改。
-- 判存：模板 aid+name+category；params_map.prompt 内含 {gender}{face}{hair}
--       {makeup}{outfit}{colors} 占位变量，由 ApiPhotoAnalysis 下单时渲染。
-- =====================================================================

-- 1) 五条隐藏风格模板（全部 status=0，封面运营后补）
INSERT INTO `ddwx_photo_template` (`aid`,`bid`,`name`,`category`,`cate_id`,`tag_id`,`media_type`,`workflow_id`,`params_map`,`cover`,`price`,`sort`,`status`,`point_price`,`photo_count`,`charge_mode`,`createtime`,`updatetime`)
SELECT 1,0,t.name,'portrait',0,0,'photo','754b4b3e05f84b37a60289f12bf58608',t.params,'',0.00,t.sort,0,0,1,'money',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM (
  SELECT '形象分析改造·自然通勤版' AS name, 50 AS sort,
    '{"prompt":"让照片中的{gender}保持完全相同的脸部与身份，生成一张自然通勤风格形象照：在原有基础上做最小改动，发型轮廓更贴合{face}、妆面干净清透（{makeup}），服装为简约日常的通勤单品（{outfit}），整体色调接近{colors}；自然光、生活感、低修饰，竖版3:4，真实摄影质感"}' AS params
  UNION ALL SELECT '形象分析改造·轻法式版', 40,
    '{"prompt":"让照片中的{gender}保持完全相同的脸部与身份，生成一张轻法式风格形象照：松弛感发型（{hair}），奶油奶茶系淡妆（{makeup}），法式简约穿搭（{outfit}），主色调{colors}；柔光、暖米色调、微乱发丝的空气感，竖版3:4，真实摄影质感"}'
  UNION ALL SELECT '形象分析改造·清冷高级版', 30,
    '{"prompt":"让照片中的{gender}保持完全相同的脸部与身份，生成一张清冷高级感形象照：利落直发或低髻（{hair}），哑光雾面妆容（{makeup}），直线条剪裁的西装配饰穿搭（{outfit}），主色调{colors}；冷调、简洁纯色背景、硬朗质感光线，突出面部留白，竖版3:4，真实摄影质感"}'
  UNION ALL SELECT '形象分析改造·元气校园版', 20,
    '{"prompt":"让照片中的{gender}保持完全相同的脸部与身份，生成一张元气校园风形象照：减龄马尾或短发（{hair}），清透腮红淡妆（{makeup}），卫衣学院风年轻穿搭（{outfit}），明快色彩{colors}；高亮通透光线、青春亲和力，竖版3:4，真实摄影质感"}'
  UNION ALL SELECT '形象分析改造·职场形象版', 10,
    '{"prompt":"让照片中的{gender}保持完全相同的脸部与身份，生成一张影棚标准半身职场形象照：专业得体发型（{hair}），精致干练职场妆（{makeup}），质感通勤职业装（{outfit}），主色调{colors}；影棚均匀布光、纯灰或纯蓝背景、可用作头像与工牌，竖版3:4，真实摄影质感"}'
) t
WHERE NOT EXISTS (
  SELECT 1 FROM `ddwx_photo_template` m WHERE m.`aid`=1 AND m.`name`=t.name AND m.`category`='portrait'
);

-- 2) 回填应用 settings.styles（仅 styles 为空时；template_id 按名称动态解析，不写死 id）
UPDATE `ddwx_photo_app` a
SET a.`settings` = JSON_REPLACE(a.`settings`, '$.styles', COALESCE((
  SELECT JSON_ARRAYAGG(JSON_OBJECT(
    'template_id', t.`id`, 'name', t.`name`,
    'desc', CASE t.`name`
      WHEN '形象分析改造·自然通勤版' THEN '最小改动，今天就能照做的日常优化'
      WHEN '形象分析改造·轻法式版' THEN '松弛感与气质放大'
      WHEN '形象分析改造·清冷高级版' THEN '面部留白优势放大，去甜腻'
      WHEN '形象分析改造·元气校园版' THEN '减龄、亲和力最强'
      WHEN '形象分析改造·职场形象版' THEN '专业感，可用作头像与工牌'
      ELSE '' END,
    'sort', t.`sort`
  ))
  FROM `ddwx_photo_template` t
  WHERE t.`aid`=1 AND t.`category`='portrait' AND t.`name` LIKE '形象分析改造·%'
), JSON_ARRAY()))
WHERE a.`aid`=1 AND a.`code`='analysis' AND JSON_EXTRACT(a.`settings`, '$.styles') = JSON_ARRAY();

-- ---------------------------------------------------------------------
-- 上线三步（运营）：
--   1. 后台「创作 → AI照相馆模板」为 5 条隐藏模板补竖版样片封面（status 保持下架）；
--   2. 后台「创作 → 应用 → 形象分析改造」检查风格/prompt/价格后启用（status=1）；
--   3. C 端入口：/h5/photo/analysis.html（创作首页应用卡自动按状态显隐）。
-- 回滚：
--   UPDATE ddwx_photo_app SET status=0 WHERE aid=1 AND code='analysis';
--   DELETE FROM ddwx_photo_template WHERE aid=1 AND category='portrait' AND name LIKE '形象分析改造·%';
--   （photo_app.settings.styles 可保留，重新启用时自愈）
-- ---------------------------------------------------------------------
