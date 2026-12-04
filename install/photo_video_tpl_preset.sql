-- ------------------------------------------------------------------
-- 「参考图生视频」模板预置：第三批创作分类末端节点各 1 个主题（幂等，可重复执行）
-- 范围：商业营销/知识科普/剧情动画 下 16 个三级分类 + 生活文旅/创意视觉 下 6 个末端二级分类
-- 归属：cate_id 挂末端分类（三级优先，无三级挂二级）；分类树判存走 aid+pid+name，本脚本不新增分类
-- 判存：模板 aid+name 同名跳过（现存 622 个模板名无冲突，已核）；不触碰已有模板/挂载/标注/主题关联
-- 状态：status=0 下架占位——系统既有规则（同 621 视频复刻）：NodeTool 图生视频工作流尚未搭建
--       （引擎当前 workflows=0），无 workflow_id 的模板若直接上架，C 端下单将无法生成。
--       上架流程：NodeTool 建工作流 → 后台模板编辑绑定 workflow_id + 上传封面 → 上架。
-- 交互：media_type=video、photo_count=1——用户仅上传 1 张参考图即可发起生成；
--       风格提示词/画幅/时长收敛在 params_map JSON，由执行器透传给绑定的工作流。
-- 范式参考 photo_theme_preset2.sql / photo_category_preset3.sql；目标库 eivie_cn，aid=1
-- ------------------------------------------------------------------

DROP TEMPORARY TABLE IF EXISTS tmp_vtpl_preset;
CREATE TEMPORARY TABLE tmp_vtpl_preset (
  l1 VARCHAR(50) NOT NULL, l2 VARCHAR(50) NOT NULL, leaf VARCHAR(50) NOT NULL,
  name VARCHAR(100) NOT NULL, dur INT NOT NULL, sort INT NOT NULL,
  prompt VARCHAR(500) NOT NULL
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4;
INSERT INTO tmp_vtpl_preset (l1, l2, leaf, name, dur, sort, prompt) VALUES
-- 商业营销 → 口播带货
('商业营销','口播带货','单品种草','单品种草·口播种草(15秒)',15,22,'让参考图中的商品成为主角，镜头缓推+光影流转，质感细节清晰，暖色调带货氛围，结尾商品特写定格'),
('商业营销','口播带货','测评对比','测评对比·分屏口播(20秒)',20,21,'分屏对比版式，同一商品两种状态左右呈现，参数字幕逐条弹出，冷静科技感，冷色调'),
('商业营销','口播带货','痛点科普','痛点科普·剧情式口播(15秒)',15,20,'生活痛点场景开场，情绪由困扰转向解决，参考图中的产品作为答案登场，真实生活质感'),
-- 商业营销 → 产品演示
('商业营销','产品演示','功能动画','功能动画·卖点悬浮(15秒)',15,19,'商品主体悬浮缓慢自转，核心卖点图标化依次浮现，干净的棚拍浅色背景，产品广告质感'),
('商业营销','产品演示','效果对比','效果对比·前后翻转(10秒)',10,18,'以参考图为效果后态先行呈现，分界线扫描转场对比前后差异，节奏干脆'),
-- 商业营销 → 品牌活动
('商业营销','品牌活动','预告造势','预告造势·悬念大片(10秒)',10,17,'暗调电影感，光束扫过参考图主视觉，文字随节奏逐行揭示，悬念式收尾留白'),
('商业营销','品牌活动','品牌故事','品牌故事·情感叙事(30秒)',30,16,'品牌图像缓推缓拉，场景流动与光影变化叙事，温暖克制的品牌调性'),
-- 知识科普 → 趣味解说
('知识科普','趣味解说','历史','历史·古风画卷解说(20秒)',20,15,'画卷缓缓展开，水墨晕染流动，参考图中人物或器物在画中微动，金红色调色，说书氛围'),
('知识科普','趣味解说','冷知识','冷知识·趣味图卡(15秒)',15,14,'参考图主体漫画式放大强调，贴纸动效与大字幕随节奏弹出，信息密度高，趣味感强'),
('知识科普','趣味解说','热点解读','热点解读·资讯速报(15秒)',15,13,'资讯条版式开场，参考图主视觉视差滚动，要点卡片滑入，稳重克制的新闻质感'),
-- 知识科普 → 教程教学
('知识科普','教程教学','实操教程','实操教程·步骤演示(30秒)',30,12,'按步骤关键帧流动，步骤序号与箭头标注浮现，关键动作处快慢镜切换，清晰直观'),
('知识科普','教程教学','原理动画','原理动画·流程图解(20秒)',20,11,'参考图中结构元素提取为扁平图解，流程箭头循环流动，高亮部位呼吸闪烁，理性清爽'),
-- 剧情动画 → 微短剧
('剧情动画','微短剧','反转剧情','反转短剧·神反转(20秒)',20,10,'参考图人物为主角，生活悬念推进，结尾节奏加快，反转瞬间黑场留白，短剧质感'),
('剧情动画','微短剧','治愈小故事','治愈故事·温柔时光(15秒)',15,9,'暖阳斜射慢快门，画面中人物或宠物轻微动作，浅景深柔光，结尾治愈系字幕浮现'),
-- 剧情动画 → IP 动画
('剧情动画','IP 动画','小剧场','IP小剧场·角色动起来(10秒)',10,8,'参考图IP角色Q版化或3D化，夸张肢体与表情小剧场动作，表情符号式音效字幕，明快配色'),
('剧情动画','IP 动画','神话童话','神话童话·东方幻境(20秒)',20,7,'参考图角色步入神话场景，云雾成形，光效变身，金红奇幻色彩，东方美学大场面'),
-- 生活文旅（末端二级，无三级）
('生活文旅','旅拍风光','旅拍风光','旅拍风光·云徙大景(10秒)',10,6,'云移延时+缓推进深，参考图风景产生层次流动，旅行vlog调色，辽阔氛围'),
('生活文旅','美食短片','美食短片','美食短片·诱人特写(10秒)',10,5,'热气升腾、油光流转特写，慢镜与快剪结合，参考图菜品食欲感拉满，美食杂志风'),
('生活文旅','生活氛围感','生活氛围感','生活氛围感·胶片日常(15秒)',15,4,'胶片颗粒与漏光，生活随拍轻微流动，手写体字幕碎碎念，松弛日常氛围'),
-- 创意视觉（末端二级，无三级）
('创意视觉','卡点 MV','卡点 MV','卡点MV·节奏变装(15秒)',15,3,'参考图一键演化多风格造型，鼓点节拍处闪切换装，节奏感强，短视频MV质感'),
('创意视觉','抽象视觉短片','抽象视觉短片','抽象视觉·流体几何(10秒)',10,2,'提取参考图色彩与元素生成流体几何运动，色波扩散变形，先锋抽象MV质地'),
('创意视觉','诗意无台词短片','诗意无台词短片','诗意空镜·东方留白(15秒)',15,1,'长镜头空镜运镜，无台词，画面呼吸感强，诗意竖排文字点缀，东方留白构图');

-- 挂末端分类：三级存在则挂三级，否则挂二级（生活文旅/创意视觉 的 6 个末端二级）
INSERT INTO ddwx_photo_template
  (aid,bid,name,category,cate_id,media_type,workflow_id,params_map,cover,price,sort,status,photo_count,charge_mode,point_price,createtime,updatetime)
SELECT 1,0,t.name,'xiezhen',COALESCE(c3.id,c2.id),'video','',
       CONCAT('{"prompt":"',t.prompt,'","ratio":"9:16","duration":',t.dur,'}'),
       '',0.00,t.sort,0,1,'money',0,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM tmp_vtpl_preset t
JOIN ddwx_photo_category c1 ON c1.aid=1 AND c1.pid=0 AND c1.name=t.l1
JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=c1.id AND c2.name=t.l2
LEFT JOIN ddwx_photo_category c3 ON c3.aid=1 AND c3.pid=c2.id AND c3.name=t.leaf
WHERE NOT EXISTS (
  SELECT 1 FROM ddwx_photo_template p WHERE p.aid=1 AND p.name=t.name
);

-- 归属双写（系统既有范式）：cate_id 字段供 C 端子树筛选，photo_template_category 关联表供
-- 后台编辑页分类勾选回显（多选源），UNIQUE(template_id,category_id)+INSERT IGNORE 幂等
INSERT IGNORE INTO ddwx_photo_template_category (aid,template_id,category_id,createtime)
SELECT 1,p.id,p.cate_id,UNIX_TIMESTAMP()
FROM ddwx_photo_template p
JOIN tmp_vtpl_preset t ON t.name=p.name
WHERE p.aid=1 AND p.cate_id>0;

DROP TEMPORARY TABLE IF EXISTS tmp_vtpl_preset;
-- ------------------------------------------------------------------
-- 回滚说明（仅删本批预置行，按 name 清单精确匹配）：
-- DELETE FROM ddwx_photo_template_category WHERE template_id IN (SELECT id FROM
--   ddwx_photo_template WHERE aid=1 AND media_type='video' AND status=0 AND name IN (上方 22 个清单名));
-- DELETE FROM ddwx_photo_template WHERE aid=1 AND media_type='video' AND status=0
--   AND name IN (上方 22 个清单名);
