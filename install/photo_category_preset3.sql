-- ------------------------------------------------------------------
-- 创作分类第三批预置：视频/动画向五级一级分类树（幂等，可重复执行）
-- 结构：一级 5 个 → 二级 13 个 → 三级 16 个（生活文旅/创意视觉部分二级无三级）
-- 判存：分类 aid+pid+name 同名跳过，不触碰已有分类/模板挂载/工作流标注/主题关联
-- 状态：新增默认启用(status=1)；sort 按清单顺序递减（列表 sort desc,id asc 与清单一致）
--   一级 200/190/180/170/160 置于现有分类组首位；二级父内 30/20/10；三级 sort=0 按插入序
-- 名称严格对齐清单：含「IP 动画」「卡点 MV」中的半角空格
-- 范式参考 photo_theme_preset2.sql；目标库 eivie_cn，aid=1
-- ------------------------------------------------------------------

-- 1) 一级分类 5 个
DROP TEMPORARY TABLE IF EXISTS tmp_preset3_l1;
CREATE TEMPORARY TABLE tmp_preset3_l1 (name VARCHAR(50) NOT NULL, sort INT NOT NULL) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4;
INSERT INTO tmp_preset3_l1 (name, sort) VALUES
('商业营销',200),
('知识科普',190),
('剧情动画',180),
('生活文旅',170),
('创意视觉',160);
INSERT INTO ddwx_photo_category (aid,pid,name,source,sort,status,createtime,updatetime)
SELECT 1,0,t.name,'manual',t.sort,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM tmp_preset3_l1 t
WHERE NOT EXISTS (
  SELECT 1 FROM ddwx_photo_category c WHERE c.aid=1 AND c.pid=0 AND c.name=t.name
);

-- 2) 二级分类 13 个（挂对应一级下，sort 父内递减对齐清单顺序）
DROP TEMPORARY TABLE IF EXISTS tmp_preset3_l2;
CREATE TEMPORARY TABLE tmp_preset3_l2 (parent_name VARCHAR(50) NOT NULL, name VARCHAR(50) NOT NULL, sort INT NOT NULL) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4;
INSERT INTO tmp_preset3_l2 (parent_name, name, sort) VALUES
('商业营销','口播带货',30),
('商业营销','产品演示',20),
('商业营销','品牌活动',10),
('知识科普','趣味解说',20),
('知识科普','教程教学',10),
('剧情动画','微短剧',20),
('剧情动画','IP 动画',10),
('生活文旅','旅拍风光',30),
('生活文旅','美食短片',20),
('生活文旅','生活氛围感',10),
('创意视觉','卡点 MV',30),
('创意视觉','抽象视觉短片',20),
('创意视觉','诗意无台词短片',10);
INSERT INTO ddwx_photo_category (aid,pid,name,source,sort,status,createtime,updatetime)
SELECT 1,p.id,t.name,'manual',t.sort,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM tmp_preset3_l2 t
JOIN ddwx_photo_category p ON p.aid=1 AND p.pid=0 AND p.name=t.parent_name
WHERE NOT EXISTS (
  SELECT 1 FROM ddwx_photo_category c WHERE c.aid=1 AND c.pid=p.id AND c.name=t.name
);

-- 3) 三级分类 16 个（挂对应二级下，sort=0 按插入序保持清单顺序）
DROP TEMPORARY TABLE IF EXISTS tmp_preset3_l3;
CREATE TEMPORARY TABLE tmp_preset3_l3 (parent2 VARCHAR(50) NOT NULL, name VARCHAR(50) NOT NULL) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4;
INSERT INTO tmp_preset3_l3 (parent2, name) VALUES
('口播带货','单品种草'),
('口播带货','测评对比'),
('口播带货','痛点科普'),
('产品演示','功能动画'),
('产品演示','效果对比'),
('品牌活动','预告造势'),
('品牌活动','品牌故事'),
('趣味解说','历史'),
('趣味解说','冷知识'),
('趣味解说','热点解读'),
('教程教学','实操教程'),
('教程教学','原理动画'),
('微短剧','反转剧情'),
('微短剧','治愈小故事'),
('IP 动画','小剧场'),
('IP 动画','神话童话');
INSERT INTO ddwx_photo_category (aid,pid,name,source,sort,status,createtime,updatetime)
SELECT 1,p2.id,t.name,'manual',0,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM tmp_preset3_l3 t
JOIN ddwx_photo_category p1 ON p1.aid=1 AND p1.pid=0 AND p1.name IN ('商业营销','知识科普','剧情动画')
JOIN ddwx_photo_category p2 ON p2.aid=1 AND p2.pid=p1.id AND p2.name=t.parent2
WHERE NOT EXISTS (
  SELECT 1 FROM ddwx_photo_category c WHERE c.aid=1 AND c.pid=p2.id AND c.name=t.name
);

DROP TEMPORARY TABLE IF EXISTS tmp_preset3_l1;
DROP TEMPORARY TABLE IF EXISTS tmp_preset3_l2;
DROP TEMPORARY TABLE IF EXISTS tmp_preset3_l3;

-- ------------------------------------------------------------------
-- 回滚说明（谨慎执行，仅删本批预置且无任何挂载引用的行）：
-- DELETE FROM ddwx_photo_category WHERE aid=1 AND source='manual'
--   AND name IN (上述 34 个清单名) AND sort IN (200,190,180,170,160,30,20,10,0)
--   AND id NOT IN (SELECT cate_id FROM ddwx_photo_template WHERE cate_id>0)
--   AND id NOT IN (SELECT cate_id FROM ddwx_photo_workflow_cate WHERE cate_id>0)
--   AND id NOT IN (SELECT category_id FROM ddwx_photo_theme_category);
-- ------------------------------------------------------------------
