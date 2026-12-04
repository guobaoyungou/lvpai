-- ------------------------------------------------------------------
-- AI照相馆 · 主题「中式田园风」+ 9 个照片模板 幂等预置（可重复执行）
-- 范式参照 install/photo_theme_preset.sql / photo_portrait_theme_preset.sql
-- 判存：主题 aid+bid+name；模板 aid+name；关联 UNIQUE 索引 INSERT IGNORE
-- 分类：零新建。复用既有 二级「中式国风」(pid=1) + 三级「宋制清雅」，双挂
-- 状态：主题与 9 模板全部 status=0 下架、封面空、价格 0、tag_id=0，待运营确认
-- 模特基准：提示词保脸头部与 PhotoBatchRun 一致（同一人物、不美化面部、
--           面部发型完整露出）；每条提示词显式落实 色调克制/空间留白/材质真实
--           三原则，末尾附负向约束
-- 红线：不删除/覆盖任何既有主题、模板、分类、订单与关联数据
-- 执行：mysql -h<host> -P<port> -u<user> -p <db> < install/photo_tianyuan_theme_preset.sql
-- ------------------------------------------------------------------

-- 1) 主题本体（aid=1 bid=0 平台自营；计价/封面/分享留空待确认）
INSERT INTO ddwx_photo_theme
  (aid,bid,name,description,cover,sharetitle,sharepic,sharedesc,base_price,included_count,extra_price,select_mode,sales,sort,status,tag_id,media_type,createtime,updatetime)
SELECT 1,0,'中式田园风',
  '青瓦白墙、竹篱稻田、茶园荷塘、晨雾竹影。中式田园风以江南乡野为景：粗陶茶席、竹编棉麻、蓝印花布与木格窗，上传一张照片即可换装入园，只换服装与场景、不改人物面容。全系列遵循三条原则：色调克制——低饱和统一色系，主色不超过三个；空间留白——人物占画面三分之一至二分之一，保留田野、晨雾、白墙等大面积负空间；材质真实——棉麻织纹、竹编经纬、粗陶釉面颗粒清晰可辨。拒绝浓艳、堆砌与塑料感，呈现安静、透气、真实的中式田园人像。',
  '','','','',0.00,0,0.00,0,0,0,0,0,'photo',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM ddwx_photo_theme WHERE aid=1 AND bid=0 AND name='中式田园风'
);

-- 2) 9 个风格模板（互不重复细分；保脸工作流复用写真/形象照同款 754b4b3e…）
DROP TEMPORARY TABLE IF EXISTS tmp_ty_tpl;
CREATE TEMPORARY TABLE tmp_ty_tpl (
  name VARCHAR(100) NOT NULL,
  style VARCHAR(200) NOT NULL,
  prompt VARCHAR(2000) NOT NULL,
  sort INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO tmp_ty_tpl (name, style, prompt, sort) VALUES
('中式田园·竹篱小院','竹篱小院：棉麻衫裙立于竹篱院内，竹青米白青灰三色，白墙天空留白','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿米白棉麻斜襟上衣与竹青棉麻长裙，侧身立于竹篱小院中，一手轻搭竹篱，神情温和自然；背景仅竹篱、青瓦白墙、几竿翠竹三类元素。色调克制：全图低饱和、统一色系，主色仅竹青、米白、青灰三色，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留白墙与天空大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：棉麻粗布织纹、竹篱竹条经纬、青瓦苔痕与篱门木料纹理真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',9),
('中式田园·稻田晨雾','稻田晨雾：田埂提竹篮远眺，晨雾天空大留白，米白竹青土黄三色','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿土黄棉麻宽袖上衣与米白长裙，立于稻田田埂之上，手提竹编浅篮垂于身侧，目光望向远处晨雾；背景仅稻田、晨雾、远山轮廓三类元素。色调克制：全图低饱和、统一色系，主色仅米白、竹青、土黄三色，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留晨雾与天空大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：棉麻粗布织纹、竹篮经纬、稻穗颗粒与田埂泥土质感真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',8),
('中式田园·茶园采青','茶园采青：茶垄间背茶篓指尖触芽，竹青米白青灰三色，薄雾留白','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿竹青棉麻斜襟短衫与米白宽腿布裤，背负竹编茶篓立于茶垄之间，指尖轻触一枚茶芽，动作自然；背景仅茶树垄、薄雾、远处竹林三类元素。色调克制：全图低饱和、统一色系，主色仅竹青、米白、青灰三色，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留茶垄上方薄雾与天空大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：棉麻粗布织纹、茶篓竹篾经纬、茶叶叶脉与嫩芽绒毫真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',7),
('中式田园·荷塘木舟','荷塘木舟：木舟船头侧坐，墨绿米白青灰三色，水面雾气留白','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿墨绿棉麻宽袖长裙，侧坐于荷塘木舟船头，双手自然叠放膝上，目光平视水面；背景仅荷叶、平静水面、远处薄雾三类元素。色调克制：全图低饱和、统一色系，主色仅墨绿、米白、青灰三色，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留水面与雾气大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：棉麻粗布织纹、木舟船板木纹与水渍、荷叶叶脉与露珠颗粒真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',6),
('中式田园·青瓦白墙','青瓦白墙：徽派檐下静立，青灰米白墨绿三色，白墙大留白','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿青灰棉麻立领斜襟上衣与米白长裙，静立于徽派青瓦白墙院落的檐下，身体微侧，神情安静；背景仅白墙、青瓦檐口、木格窗三类元素。色调克制：全图低饱和、统一色系，主色仅青灰、米白、墨绿三色，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留素白墙面大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：棉麻粗布织纹、青瓦苔痕与瓦当纹理、白墙斑驳颗粒、木格窗木料纹理真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',5),
('中式田园·粗陶茶席','粗陶茶席：竹影下旧木茶桌端坐捧盏，土黄米白墨绿三色','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿土黄棉麻宽松袍服，端坐于竹影下的旧木茶桌旁，双手捧粗陶茶盏于胸前低位，茶盏不遮面部，神情专注平和；背景仅竹影、旧木茶桌、白墙三类元素。色调克制：全图低饱和、统一色系，主色仅土黄、米白、墨绿三色，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留白墙与竹影光斑大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：粗陶釉面颗粒与盏身砂感、旧木桌面裂纹木纹、棉麻袍服织纹、竹叶光影层次真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',4),
('中式田园·蓝印花布','蓝印花布：晒布院中轻抚布边，靛蓝米白土黄三色，白墙留白','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿靛蓝蓝印花布斜襟上衣与米白棉麻长裙，立于晒布院中，一手轻抚垂挂的蓝印花布布边，布不遮面，笑容朴素自然；背景仅垂挂蓝印花布、白墙、竹晾杆三类元素。色调克制：全图低饱和、统一色系，主色仅靛蓝、米白、土黄三色，靛蓝为灰调植物染蓝而非艳蓝，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留白墙与布幅之间大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：蓝印花布手工刮浆冰裂纹与粗布织纹、竹晾杆竹节纹理、白墙斑驳颗粒真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',3),
('中式田园·棉麻素衣','棉麻素衣：木格窗边素色长裙静立，米白青灰土黄三色','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿米白棉麻立领长裙，无任何多余饰物，静立于室内木格窗边，双手自然垂落，神情干净温和；背景仅木格窗、白墙、窗台一只粗陶瓶三类元素。色调克制：全图低饱和、统一色系，主色仅米白、青灰、土黄三色，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留素白墙面与窗光大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：棉麻粗布织纹与自然褶皱、木格窗木料纹理、粗陶瓶釉面颗粒真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',2),
('中式田园·木窗竹影','木窗竹影：倚旧木窗框竹影落墙，竹青米白青灰三色','{"prompt":"将这张人像照片转换为精致的中式田园风写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰、场景与光影。人物面容与发型完整清晰露出，不得用盖头、面纱、手部或道具遮挡面部。人物身穿竹青棉麻宽袖上衣与米白长裙，侧倚旧木窗框，竹影落在白墙与肩头但不在面部形成遮挡阴影，目光望向窗外；背景仅旧木窗、白墙竹影、窗外几片竹叶三类元素。色调克制：全图低饱和、统一色系，主色仅竹青、米白、青灰三色，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。空间留白：人物占画面约三分之一至二分之一，保留白墙竹影大面积负空间，构图简洁，不堆砌道具、无杂乱前景。材质真实：棉麻粗布织纹、旧窗框木料纹理与斑驳漆面、竹叶叶脉纹理真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR质感。竖版手机壁纸构图；写实人像质感，细腻皮肤质感，发丝清晰，服饰织纹与材质细节清晰，电影级柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。"}',1);

INSERT INTO ddwx_photo_template
  (aid,bid,name,category,cate_id,tag_id,media_type,workflow_id,params_map,cover,price,sort,status,point_price,photo_count,charge_mode,createtime,updatetime)
SELECT 1,0,t.name,'guofeng',c3.id,0,'photo','754b4b3e05f84b37a60289f12bf58608',t.prompt,'',0.00,t.sort,0,0,1,'money',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM tmp_ty_tpl t
JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=1 AND c2.name='中式国风'
JOIN ddwx_photo_category c3 ON c3.aid=1 AND c3.pid=c2.id AND c3.name='宋制清雅'
WHERE NOT EXISTS (SELECT 1 FROM ddwx_photo_template pt WHERE pt.aid=1 AND pt.name=t.name);

-- 3) 主题↔模板关联（UNIQUE(theme_id,template_id) 幂等）
INSERT IGNORE INTO ddwx_photo_theme_template (aid,theme_id,template_id,createtime)
SELECT 1,th.id,tp.id,UNIX_TIMESTAMP()
FROM tmp_ty_tpl t
JOIN ddwx_photo_theme th ON th.aid=1 AND th.bid=0 AND th.name='中式田园风'
JOIN ddwx_photo_template tp ON tp.aid=1 AND tp.name=t.name;

-- 4) 主题↔创作分类双挂：三级「宋制清雅」+ 二级「中式国风」（C 端两级可见）
INSERT IGNORE INTO ddwx_photo_theme_category (aid,theme_id,category_id,createtime)
SELECT 1,th.id,c3.id,UNIX_TIMESTAMP()
FROM ddwx_photo_theme th
JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=1 AND c2.name='中式国风'
JOIN ddwx_photo_category c3 ON c3.aid=1 AND c3.pid=c2.id AND c3.name='宋制清雅'
WHERE th.aid=1 AND th.bid=0 AND th.name='中式田园风';

INSERT IGNORE INTO ddwx_photo_theme_category (aid,theme_id,category_id,createtime)
SELECT 1,th.id,c2.id,UNIX_TIMESTAMP()
FROM ddwx_photo_theme th
JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=1 AND c2.name='中式国风'
WHERE th.aid=1 AND th.bid=0 AND th.name='中式田园风';

-- 5) 模板↔创作分类双挂（三级 + 二级）
INSERT IGNORE INTO ddwx_photo_template_category (aid,template_id,category_id,createtime)
SELECT 1,tp.id,tp.cate_id,UNIX_TIMESTAMP()
FROM ddwx_photo_template tp
JOIN tmp_ty_tpl t ON t.name=tp.name
WHERE tp.aid=1;

INSERT IGNORE INTO ddwx_photo_template_category (aid,template_id,category_id,createtime)
SELECT 1,tp.id,c2.id,UNIX_TIMESTAMP()
FROM ddwx_photo_template tp
JOIN tmp_ty_tpl t ON t.name=tp.name
JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=1 AND c2.name='中式国风'
WHERE tp.aid=1;

DROP TEMPORARY TABLE IF EXISTS tmp_ty_tpl;

-- ------------------------------------------------------------------
-- 验收查询（只读）：
--   SELECT id,name,status,base_price,included_count,extra_price,tag_id FROM ddwx_photo_theme WHERE aid=1 AND bid=0 AND name='中式田园风';
--   SELECT COUNT(*) FROM ddwx_photo_theme_template rel JOIN ddwx_photo_theme th ON th.id=rel.theme_id WHERE th.name='中式田园风';  -- 期望 9
--   SELECT tp.id,tp.name,tp.status,tp.media_type FROM ddwx_photo_template tp JOIN ddwx_photo_theme_template rel ON rel.template_id=tp.id JOIN ddwx_photo_theme th ON th.id=rel.theme_id WHERE th.name='中式田园风' ORDER BY tp.sort DESC;
-- 运营上线（封面样片与价格经确认后按需执行，勿提前）：
--   UPDATE ddwx_photo_template SET status=1,updatetime=UNIX_TIMESTAMP() WHERE aid=1 AND name LIKE '中式田园·%';
--   UPDATE ddwx_photo_theme SET status=1,base_price=?,included_count=?,extra_price=?,updatetime=UNIX_TIMESTAMP() WHERE aid=1 AND bid=0 AND name='中式田园风';
-- 回滚（仅删本批预置，不动存量；先确认无订单引用 theme_id）：
--   DELETE rel FROM ddwx_photo_theme_template rel JOIN ddwx_photo_theme th ON th.id=rel.theme_id WHERE th.aid=1 AND th.bid=0 AND th.name='中式田园风';
--   DELETE rel FROM ddwx_photo_theme_category rel JOIN ddwx_photo_theme th ON th.id=rel.theme_id WHERE th.aid=1 AND th.bid=0 AND th.name='中式田园风';
--   DELETE rel FROM ddwx_photo_template_category rel JOIN ddwx_photo_template tp ON tp.id=rel.template_id WHERE tp.aid=1 AND tp.name LIKE '中式田园·%';
--   DELETE FROM ddwx_photo_template WHERE aid=1 AND name LIKE '中式田园·%' AND status=0 AND cover='';
--   DELETE FROM ddwx_photo_theme WHERE aid=1 AND bid=0 AND name='中式田园风' AND status=0 AND base_price=0 AND cover='';
-- ------------------------------------------------------------------