-- ------------------------------------------------------------------
-- 「证件照类型模板」体系预置（幂等，可重复执行）
-- 范围：创作分类 Ai照相馆(1) → 证件照(36) 下新增 4 个二级分类 + 47 个证件照模板
-- 判存：分类 aid+pid+name；模板 aid+name 同名跳过；关联 UNIQUE INSERT IGNORE
--       存量不触碰：id1 标准一寸(蓝底)/id2 标准一寸(白底)/id3 二寸(白底)/id7 免费体验红底一寸
--       仅补挂「通用尺寸照」子分类关联行，cate_id=36 与原字段一律不动
-- 工作流：常用尺寸/底色/用途模板复用已验证的证件照工作流 9a140c047b2c405c8ce20e4f874904b3（生成→裁切→换底全链），
--       补齐封面即可在售；仅「换装/儿童姿态约束」2 个变体需 NodeTool 新建工作流，
--       workflow_id 留空（待创建）、status=0 下架占位——无工作流的模板上架后
--       C 端下单将无法生成，禁止上架（同 photo_video_tpl_preset 规则）。
-- 管线契约：执行器仅透传 prompt/spec/bg_color/scene_prompt/resolution（ApiPhotoWebhook L100），
--       size_mm/dpi/head_ratio 等为订单快照元数据，尺寸与构图约束已同步写入 prompt 文本。
-- 目标库 eivie_cn，aid=1；范式参考 photo_video_tpl_preset.sql
-- ------------------------------------------------------------------

-- 一、4 个二级分类（判存 aid+pid+name，父节点内 sort 40/30/20/10）
INSERT INTO ddwx_photo_category (aid,pid,name,icon,source,tag,wf_count,sort,status,is_recommend,createtime,updatetime)
SELECT d.a,d.p,d.n,'','manual','',0,d.o,1,0,UNIX_TIMESTAMP(),UNIX_TIMESTAMP() FROM (
  SELECT 1 AS a,36 AS p,'通用尺寸照' AS n,40 AS o UNION ALL
  SELECT 1,36,'证件办理',30 UNION ALL
  SELECT 1,36,'考试求职',20 UNION ALL
  SELECT 1,36,'生活公证',10
) d
WHERE NOT EXISTS (
  SELECT 1 FROM ddwx_photo_category c WHERE c.aid=1 AND c.pid=36 AND c.name=d.n
);

-- 二、模板词典（47 行：leaf=子分类, name, spec, 尺寸mm, 底色, 头部占比, 价格, 状态, 适合标签, 排序, 服装构图语）
DROP TEMPORARY TABLE IF EXISTS tmp_idphoto_tpl;
CREATE TEMPORARY TABLE tmp_idphoto_tpl (
  leaf VARCHAR(50) NOT NULL, name VARCHAR(100) NOT NULL, spec VARCHAR(30) NOT NULL,
  w SMALLINT NOT NULL, h SMALLINT NOT NULL, bg VARCHAR(10) NOT NULL,
  hr DECIMAL(3,2) NOT NULL, price DECIMAL(10,2) NOT NULL,
  st TINYINT NOT NULL, tag TINYINT NOT NULL, sort INT NOT NULL,
  outfit VARCHAR(200) NOT NULL
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4;
INSERT INTO tmp_idphoto_tpl (leaf,name,spec,w,h,bg,hr,price,st,tag,sort,outfit) VALUES
('通用尺寸照','一寸证件照(灰底)','1inch',25,35,'gray',0.65,'9.90',1,0,59,'着深色正装衬衫'),
('通用尺寸照','一寸证件照(绿底)','1inch',25,35,'green',0.65,'9.90',1,0,57,'着深色正装衬衫'),
('通用尺寸照','一寸证件照(黑底)','1inch',25,35,'black',0.65,'9.90',1,0,55,'着深色正装衬衫'),
('通用尺寸照','小一寸证件照(蓝底)','small1inch',22,32,'blue',0.65,'9.90',1,0,53,'着深色正装衬衫'),
('通用尺寸照','小一寸证件照(白底)','small1inch',22,32,'white',0.65,'9.90',1,0,51,'着深色正装衬衫'),
('通用尺寸照','大一寸证件照(蓝底)','big1inch',33,48,'blue',0.65,'9.90',1,0,49,'着深色正装衬衫'),
('通用尺寸照','大一寸证件照(白底)','big1inch',33,48,'white',0.65,'9.90',1,0,47,'着深色正装衬衫'),
('通用尺寸照','二寸证件照(蓝底)','2inch',35,49,'blue',0.65,'12.90',1,0,45,'着深色正装衬衫'),
('通用尺寸照','二寸证件照(红底)','2inch',35,49,'red',0.65,'12.90',1,0,43,'着深色正装衬衫'),
('通用尺寸照','二寸证件照(灰底)','2inch',35,49,'gray',0.65,'12.90',1,0,41,'着深色正装衬衫'),
('通用尺寸照','小二寸证件照(蓝底)','small2inch',35,45,'blue',0.65,'12.90',1,0,39,'着深色正装衬衫'),
('通用尺寸照','小二寸证件照(红底)','small2inch',35,45,'red',0.65,'12.90',1,0,37,'着深色正装衬衫'),
('通用尺寸照','小二寸证件照(白底)','small2inch',35,45,'white',0.65,'12.90',1,0,35,'着深色正装衬衫'),
('通用尺寸照','大二寸证件照(蓝底)','big2inch',35,53,'blue',0.65,'12.90',1,0,33,'着深色正装衬衫'),
('通用尺寸照','大二寸证件照(白底)','big2inch',35,53,'white',0.65,'12.90',1,0,31,'着深色正装衬衫'),
('通用尺寸照','三寸证件照(蓝底)','3inch',55,84,'blue',0.60,'14.90',1,0,29,'着深色正装衬衫'),
('通用尺寸照','三寸证件照(白底)','3inch',55,84,'white',0.60,'14.90',1,0,27,'着深色正装衬衫'),
('证件办理','中国护照(白底)','passport',33,48,'white',0.62,'16.90',1,0,25,'着深色有领正装'),
('证件办理','中国护照(灰底)','passport',33,48,'gray',0.62,'16.90',1,0,23,'着深色有领正装'),
('证件办理','外交护照(白底)','diploma',45,35,'white',0.62,'16.90',1,0,21,'着深色西装'),
('证件办理','美国签证绿卡(白底)','us_visa',51,51,'white',0.60,'19.90',1,0,19,'着深色正装'),
('证件办理','加拿大签证(白底)','ca_visa',50,70,'white',0.60,'19.90',1,0,17,'着深色正装'),
('证件办理','泰国签证(白底)','th_visa',40,60,'white',0.62,'16.90',1,0,15,'着有领正装'),
('证件办理','居住证(白底)','residence',35,45,'white',0.65,'12.90',1,0,13,'着深色正装衬衫'),
('证件办理','社保卡(蓝底)','social',26,32,'blue',0.65,'9.90',1,0,11,'着深色正装衬衫'),
('证件办理','医疗保险(白底)','medical',26,32,'white',0.65,'9.90',1,0,9,'着深色正装衬衫'),
('证件办理','驾驶证(白底)','driver',22,32,'white',0.65,'9.90',1,0,7,'着深色正装衬衫'),
('考试求职','公务员考试(白底)','exam',35,45,'white',0.65,'12.90',1,0,5,'着深色正装衬衫'),
('考试求职','事业单位考试(白底)','shiye',35,45,'white',0.65,'12.90',1,0,3,'着深色正装衬衫'),
('考试求职','教师资格证(白底)','teacher',29,40,'white',0.65,'9.90',1,0,1,'着深色正装衬衫'),
('考试求职','计算机等级考试(白底)','it',33,48,'white',0.65,'9.90',1,0,-1,'着正装衬衫'),
('考试求职','英语四六级(白底)','cete',33,48,'white',0.65,'9.90',1,0,-3,'着正装衬衫'),
('考试求职','研究生考试(白底)','postgrad',45,60,'white',0.62,'12.90',1,0,-5,'着有领正装'),
('考试求职','职称考试(白底)','title',34,45,'white',0.65,'9.90',1,0,-7,'着深色正装衬衫'),
('考试求职','学位英语(白底)','ba',39,46,'white',0.65,'9.90',1,0,-9,'着正装衬衫'),
('考试求职','BEC商务英语(白底)','bec',33,48,'white',0.65,'9.90',1,0,-11,'着商务正装'),
('考试求职','征兵政审(红底)','conscript',35,45,'red',0.65,'12.90',1,0,-13,'着深色有领正装'),
('生活公证','结婚登记(红底4张横排)','wedding',45,60,'red',0.55,'19.90',1,5,-15,'男士深色西装、女士白色礼服，两人并肩免冠合影'),
('生活公证','申根签证(白底)','schengen',35,45,'white',0.62,'16.90',1,0,-17,'着有领正装'),
('生活公证','日本签证(白底)','jp_visa',45,45,'white',0.62,'16.90',1,0,-19,'着有领正装'),
('生活公证','英国签证(白底)','uk_visa',35,45,'white',0.62,'16.90',1,0,-21,'着有领正装'),
('生活公证','简历形象照·标准(灰底)','resume',39,54,'gray',0.55,'19.90',1,0,-23,'着修身深色西装半身构图'),
('生活公证','简历形象照·高端(白底)','resume_pro',45,60,'white',0.55,'29.90',1,0,-25,'着高级西装半身构图，影棚级布光'),
('生活公证','证件照精修美化(白底)','idphoto_hd',35,49,'white',0.60,'19.90',1,0,-27,'着深色正装衬衫，在保持本人特征前提下轻度美颜精修'),
('生活公证','宝宝证件照(白底)','baby',33,48,'white',0.60,'12.90',1,0,-29,'幼儿着浅色简洁有领上衣，中性表情口齿闭合，免哭闹自然状态'),
('通用尺寸照','换装证件照·男士西装(蓝底)','outfit_suit',25,35,'blue',0.65,'19.90',0,0,-31,'将日常着装自然替换为合身深灰西装白衬衫，衣领服帖无褶皱'),
('通用尺寸照','儿童证件照·姿态约束(白底)','child_pose',33,48,'white',0.60,'12.90',0,0,-33,'儿童正面免冠直立，双耳露出视线平视镜头');

-- 三、模板插入（category=idphoto、media_type=photo、photo_count=1、charge_mode=money、cover 空待补）
INSERT INTO ddwx_photo_template
  (aid,bid,name,category,cate_id,tag_id,media_type,workflow_id,params_map,cover,price,sort,status,photo_count,charge_mode,point_price,createtime,updatetime)
SELECT 1,0,t.name,'idphoto',s.id,t.tag,'photo',
       IF(t.st=1,'9a140c047b2c405c8ce20e4f874904b3',''),
       CASE
    WHEN t.name='一寸证件照(灰底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀浅灰色（标准证件照灰底，无渐变无阴影无杂物），专业证件照质感。成品按25×35mm、300DPI冲印比例裁切。","spec":"1inch","bg_color":"gray","size_mm":[',25,35,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='一寸证件照(绿底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯绿色（标准证件照绿底，无渐变无阴影无杂物），专业证件照质感。成品按25×35mm、300DPI冲印比例裁切。","spec":"1inch","bg_color":"green","size_mm":[',25,35,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='一寸证件照(黑底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯黑色（标准证件照黑底，无渐变无阴影无杂物），专业证件照质感。成品按25×35mm、300DPI冲印比例裁切。","spec":"1inch","bg_color":"black","size_mm":[',25,35,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='小一寸证件照(蓝底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯蓝色（标准证件照蓝底，无渐变无阴影无杂物），专业证件照质感。成品按22×32mm、300DPI冲印比例裁切。","spec":"small1inch","bg_color":"blue","size_mm":[',22,32,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='小一寸证件照(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按22×32mm、300DPI冲印比例裁切。","spec":"small1inch","bg_color":"white","size_mm":[',22,32,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='大一寸证件照(蓝底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯蓝色（标准证件照蓝底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"big1inch","bg_color":"blue","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='大一寸证件照(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"big1inch","bg_color":"white","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='二寸证件照(蓝底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯蓝色（标准证件照蓝底，无渐变无阴影无杂物），专业证件照质感。成品按35×49mm、300DPI冲印比例裁切。","spec":"2inch","bg_color":"blue","size_mm":[',35,49,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='二寸证件照(红底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯红色（标准证件照红底，无渐变无阴影无杂物），专业证件照质感。成品按35×49mm、300DPI冲印比例裁切。","spec":"2inch","bg_color":"red","size_mm":[',35,49,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='二寸证件照(灰底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀浅灰色（标准证件照灰底，无渐变无阴影无杂物），专业证件照质感。成品按35×49mm、300DPI冲印比例裁切。","spec":"2inch","bg_color":"gray","size_mm":[',35,49,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='小二寸证件照(蓝底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯蓝色（标准证件照蓝底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"small2inch","bg_color":"blue","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='小二寸证件照(红底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯红色（标准证件照红底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"small2inch","bg_color":"red","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='小二寸证件照(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"small2inch","bg_color":"white","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='大二寸证件照(蓝底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯蓝色（标准证件照蓝底，无渐变无阴影无杂物），专业证件照质感。成品按35×53mm、300DPI冲印比例裁切。","spec":"big2inch","bg_color":"blue","size_mm":[',35,53,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='大二寸证件照(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按35×53mm、300DPI冲印比例裁切。","spec":"big2inch","bg_color":"white","size_mm":[',35,53,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='三寸证件照(蓝底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.60，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯蓝色（标准证件照蓝底，无渐变无阴影无杂物），专业证件照质感。成品按55×84mm、300DPI冲印比例裁切。","spec":"3inch","bg_color":"blue","size_mm":[',55,84,'],"dpi":300,"head_ratio":0.60,"identity_lock":"strict","composable":1}')
    WHEN t.name='三寸证件照(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.60，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按55×84mm、300DPI冲印比例裁切。","spec":"3inch","bg_color":"white","size_mm":[',55,84,'],"dpi":300,"head_ratio":0.60,"identity_lock":"strict","composable":1}')
    WHEN t.name='中国护照(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.62，肩部完整可见。人物着深色有领正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"passport","bg_color":"white","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.62,"identity_lock":"strict","composable":1}')
    WHEN t.name='中国护照(灰底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.62，肩部完整可见。人物着深色有领正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀浅灰色（标准证件照灰底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"passport","bg_color":"gray","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.62,"identity_lock":"strict","composable":1}')
    WHEN t.name='外交护照(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.62，肩部完整可见。人物着深色西装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按45×35mm、300DPI冲印比例裁切。","spec":"diploma","bg_color":"white","size_mm":[',45,35,'],"dpi":300,"head_ratio":0.62,"identity_lock":"strict","composable":1}')
    WHEN t.name='美国签证绿卡(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.60，肩部完整可见。人物着深色正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按51×51mm、300DPI冲印比例裁切。","spec":"us_visa","bg_color":"white","size_mm":[',51,51,'],"dpi":300,"head_ratio":0.60,"identity_lock":"strict","composable":1}')
    WHEN t.name='加拿大签证(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.60，肩部完整可见。人物着深色正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按50×70mm、300DPI冲印比例裁切。","spec":"ca_visa","bg_color":"white","size_mm":[',50,70,'],"dpi":300,"head_ratio":0.60,"identity_lock":"strict","composable":1}')
    WHEN t.name='泰国签证(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.62，肩部完整可见。人物着有领正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按40×60mm、300DPI冲印比例裁切。","spec":"th_visa","bg_color":"white","size_mm":[',40,60,'],"dpi":300,"head_ratio":0.62,"identity_lock":"strict","composable":1}')
    WHEN t.name='居住证(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"residence","bg_color":"white","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='社保卡(蓝底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯蓝色（标准证件照蓝底，无渐变无阴影无杂物），专业证件照质感。成品按26×32mm、300DPI冲印比例裁切。","spec":"social","bg_color":"blue","size_mm":[',26,32,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='医疗保险(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按26×32mm、300DPI冲印比例裁切。","spec":"medical","bg_color":"white","size_mm":[',26,32,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='驾驶证(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按22×32mm、300DPI冲印比例裁切。","spec":"driver","bg_color":"white","size_mm":[',22,32,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='公务员考试(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"exam","bg_color":"white","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='事业单位考试(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"shiye","bg_color":"white","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='教师资格证(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按29×40mm、300DPI冲印比例裁切。","spec":"teacher","bg_color":"white","size_mm":[',29,40,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='计算机等级考试(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"it","bg_color":"white","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='英语四六级(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"cete","bg_color":"white","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='研究生考试(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.62，肩部完整可见。人物着有领正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按45×60mm、300DPI冲印比例裁切。","spec":"postgrad","bg_color":"white","size_mm":[',45,60,'],"dpi":300,"head_ratio":0.62,"identity_lock":"strict","composable":1}')
    WHEN t.name='职称考试(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按34×45mm、300DPI冲印比例裁切。","spec":"title","bg_color":"white","size_mm":[',34,45,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='学位英语(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着正装衬衫，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按39×46mm、300DPI冲印比例裁切。","spec":"ba","bg_color":"white","size_mm":[',39,46,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='BEC商务英语(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着商务正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"bec","bg_color":"white","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='征兵政审(红底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物着深色有领正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯红色（标准证件照红底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"conscript","bg_color":"red","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='结婚登记(红底4张横排)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.55，肩部完整可见。人物男士深色西装、女士白色礼服，两人并肩免冠合影，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯红色（标准证件照红底，无渐变无阴影无杂物），专业证件照质感。成品按45×60mm、300DPI冲印比例裁切。","spec":"wedding","bg_color":"red","size_mm":[',45,60,'],"dpi":300,"head_ratio":0.55,"identity_lock":"strict","composable":1}')
    WHEN t.name='申根签证(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.62，肩部完整可见。人物着有领正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"schengen","bg_color":"white","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.62,"identity_lock":"strict","composable":1}')
    WHEN t.name='日本签证(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.62，肩部完整可见。人物着有领正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按45×45mm、300DPI冲印比例裁切。","spec":"jp_visa","bg_color":"white","size_mm":[',45,45,'],"dpi":300,"head_ratio":0.62,"identity_lock":"strict","composable":1}')
    WHEN t.name='英国签证(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.62，肩部完整可见。人物着有领正装，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按35×45mm、300DPI冲印比例裁切。","spec":"uk_visa","bg_color":"white","size_mm":[',35,45,'],"dpi":300,"head_ratio":0.62,"identity_lock":"strict","composable":1}')
    WHEN t.name='简历形象照·标准(灰底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.55，肩部完整可见。人物着修身深色西装半身构图，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀浅灰色（标准证件照灰底，无渐变无阴影无杂物），专业证件照质感。成品按39×54mm、300DPI冲印比例裁切。","spec":"resume","bg_color":"gray","size_mm":[',39,54,'],"dpi":300,"head_ratio":0.55,"identity_lock":"strict","composable":1}')
    WHEN t.name='简历形象照·高端(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.55，肩部完整可见。人物着高级西装半身构图，影棚级布光，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按45×60mm、300DPI冲印比例裁切。","spec":"resume_pro","bg_color":"white","size_mm":[',45,60,'],"dpi":300,"head_ratio":0.55,"identity_lock":"strict","composable":1}')
    WHEN t.name='证件照精修美化(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.60，肩部完整可见。人物着深色正装衬衫，在保持本人特征前提下轻度美颜精修，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按35×49mm、300DPI冲印比例裁切。","spec":"idphoto_hd","bg_color":"white","size_mm":[',35,49,'],"dpi":300,"head_ratio":0.60,"identity_lock":"strict","composable":1}')
    WHEN t.name='宝宝证件照(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.60，肩部完整可见。人物幼儿着浅色简洁有领上衣，中性表情口齿闭合，免哭闹自然状态，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"baby","bg_color":"white","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.60,"identity_lock":"strict","composable":1}')
    WHEN t.name='换装证件照·男士西装(蓝底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.65，肩部完整可见。人物将日常着装自然替换为合身深灰西装白衬衫，衣领服帖无褶皱，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯蓝色（标准证件照蓝底，无渐变无阴影无杂物），专业证件照质感。成品按25×35mm、300DPI冲印比例裁切。","spec":"outfit_suit","bg_color":"blue","size_mm":[',25,35,'],"dpi":300,"head_ratio":0.65,"identity_lock":"strict","composable":1}')
    WHEN t.name='儿童证件照·姿态约束(白底)' THEN CONCAT('{"prompt":"AI证件照人像转换：保持面部特征、脸型与五官与参考图完全一致，仅整理发型与服装。构图要求：人物居中正面免冠，头顶与画面顶部保留适当空间，头部占画面高度约0.60，肩部完整可见。人物儿童正面免冠直立，双耳露出视线平视镜头，表情自然端正目视前方，双耳露出，不佩戴首饰，皮肤干净无瑕疵。背景为均匀纯白色（标准证件照白底，无渐变无阴影无杂物），专业证件照质感。成品按33×48mm、300DPI冲印比例裁切。","spec":"child_pose","bg_color":"white","size_mm":[',33,48,'],"dpi":300,"head_ratio":0.60,"identity_lock":"strict","composable":1}')
       END,
       '',t.price,t.sort,t.st,1,'money',0,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM tmp_idphoto_tpl t
JOIN ddwx_photo_category p1 ON p1.aid=1 AND p1.pid=0 AND p1.name='Ai照相馆'
JOIN ddwx_photo_category c  ON c.aid=1  AND c.pid=p1.id AND c.name='证件照'
JOIN ddwx_photo_category s  ON s.aid=1  AND s.pid=c.id AND s.name=t.leaf
WHERE NOT EXISTS (SELECT 1 FROM ddwx_photo_template e WHERE e.aid=1 AND e.name=t.name);

-- 四、双写关联（cate_id 供 C 端子树筛选，photo_template_category 供后台编辑页分类回显）
INSERT IGNORE INTO ddwx_photo_template_category (aid,template_id,category_id,createtime)
SELECT 1,p.id,p.cate_id,UNIX_TIMESTAMP()
FROM ddwx_photo_template p JOIN tmp_idphoto_tpl t ON t.name=p.name
WHERE p.aid=1 AND p.cate_id>0;

-- 存量 4 个一寸/二寸模板补挂「通用尺寸照」子分类关联（仅加关联行，原 cate_id=36 与字段不动）
INSERT IGNORE INTO ddwx_photo_template_category (aid,template_id,category_id,createtime)
SELECT 1,p.id,s.id,UNIX_TIMESTAMP()
FROM ddwx_photo_template p
JOIN ddwx_photo_category c ON c.aid=1 AND c.pid=1 AND c.name='证件照'
JOIN ddwx_photo_category s ON s.aid=1 AND s.pid=c.id AND s.name='通用尺寸照'
WHERE p.aid=1 AND p.id IN (1,2,3,7);

DROP TEMPORARY TABLE IF EXISTS tmp_idphoto_tpl;
-- ------------------------------------------------------------------
-- 上架/待办说明：
-- 1) status=1 的 45 个模板已绑定可用工作流，运营补齐竖版样片封面后即在售
--    （封面未上传前列表预览为空，与现有范式一致）；
-- 2) 「换装证件照·男士西装(蓝底)」「儿童证件照·姿态约束(白底)」workflow_id 待创建：
--    NodeTool 建好工作流 → 后台编辑页绑定 workflow_id + 上传封面 → 上架；
-- 3) 回滚（仅删本批预置行，按 name 清单精确匹配，不动存量模板/订单/主题）：
--    DELETE FROM ddwx_photo_template_category WHERE template_id IN (SELECT id FROM
--      ddwx_photo_template WHERE aid=1 AND category='idphoto' AND name IN (上方 47 个清单名));
--    DELETE FROM ddwx_photo_template WHERE aid=1 AND category='idphoto' AND name IN (上方 47 个清单名);
--    DELETE FROM ddwx_photo_template_category WHERE category_id IN (SELECT id FROM
--      ddwx_photo_category WHERE aid=1 AND pid=36 AND name IN ('通用尺寸照','证件办理','考试求职','生活公证'));
--    DELETE FROM ddwx_photo_category WHERE aid=1 AND pid=36 AND name IN ('通用尺寸照','证件办理','考试求职','生活公证');
-- ------------------------------------------------------------------
