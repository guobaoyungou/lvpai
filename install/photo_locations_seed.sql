-- =====================================================================
-- 艺为AI照相馆 · 地域标签种子数据（省-市-县区-景点 4 级示例）
-- 随 photo_category_tables.sql 之后执行；按名称幂等（同名同父不重复插入）
-- 更多地域由后台「创作分类 → 地域标签 → 批量导入」按行维护，每行格式：省/市/县区/景点
-- 执行方式：mysql -u eivie_cn -p eivie_cn < photo_locations_seed.sql
-- =====================================================================

-- 湖南省/湘西土家族苗族自治州/凤凰县/凤凰古城
INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, 0, '湖南省', 1, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` WHERE `aid`=1 AND `pid`=0 AND `name`='湖南省');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT `id` FROM `ddwx_photo_location` WHERE `aid`=1 AND `pid`=0 AND `name`='湖南省'), '湘西土家族苗族自治州', 2, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` l, `ddwx_photo_location` p WHERE l.`aid`=1 AND p.`aid`=1 AND p.`pid`=0 AND p.`name`='湖南省' AND l.`pid`=p.`id` AND l.`name`='湘西土家族苗族自治州');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT l.`id` FROM `ddwx_photo_location` l JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` WHERE l.`aid`=1 AND p.`aid`=1 AND p.`pid`=0 AND p.`name`='湖南省' AND l.`name`='湘西土家族苗族自治州'), '凤凰县', 3, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` l JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` JOIN `ddwx_photo_location` g ON p.`pid`=g.`id` WHERE l.`aid`=1 AND g.`aid`=1 AND g.`pid`=0 AND g.`name`='湖南省' AND p.`name`='湘西土家族苗族自治州' AND l.`name`='凤凰县');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT l2.`id` FROM `ddwx_photo_location` l2 JOIN `ddwx_photo_location` p2 ON l2.`pid`=p2.`id` JOIN `ddwx_photo_location` g2 ON p2.`pid`=g2.`id` WHERE l2.`aid`=1 AND g2.`aid`=1 AND g2.`pid`=0 AND g2.`name`='湖南省' AND p2.`name`='湘西土家族苗族自治州' AND l2.`name`='凤凰县'), '凤凰古城', 4, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` c JOIN `ddwx_photo_location` l ON c.`pid`=l.`id` JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` JOIN `ddwx_photo_location` g ON p.`pid`=g.`id` WHERE c.`aid`=1 AND g.`aid`=1 AND g.`pid`=0 AND g.`name`='湖南省' AND p.`name`='湘西土家族苗族自治州' AND l.`name`='凤凰县' AND c.`name`='凤凰古城');

-- 湖南省/张家界市/武陵源区/张家界国家森林公园
INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, 0, '湖南省', 1, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` WHERE `aid`=1 AND `pid`=0 AND `name`='湖南省');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT `id` FROM `ddwx_photo_location` WHERE `aid`=1 AND `pid`=0 AND `name`='湖南省'), '张家界市', 2, 90, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` l, `ddwx_photo_location` p WHERE l.`aid`=1 AND p.`aid`=1 AND p.`pid`=0 AND p.`name`='湖南省' AND l.`pid`=p.`id` AND l.`name`='张家界市');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT l.`id` FROM `ddwx_photo_location` l JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` WHERE l.`aid`=1 AND p.`aid`=1 AND p.`pid`=0 AND p.`name`='湖南省' AND l.`name`='张家界市'), '武陵源区', 3, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` l JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` JOIN `ddwx_photo_location` g ON p.`pid`=g.`id` WHERE l.`aid`=1 AND g.`aid`=1 AND g.`pid`=0 AND g.`name`='湖南省' AND p.`name`='张家界市' AND l.`name`='武陵源区');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT l2.`id` FROM `ddwx_photo_location` l2 JOIN `ddwx_photo_location` p2 ON l2.`pid`=p2.`id` JOIN `ddwx_photo_location` g2 ON p2.`pid`=g2.`id` WHERE l2.`aid`=1 AND g2.`aid`=1 AND g2.`pid`=0 AND g2.`name`='湖南省' AND p2.`name`='张家界市' AND l2.`name`='武陵源区'), '张家界国家森林公园', 4, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` c JOIN `ddwx_photo_location` l ON c.`pid`=l.`id` JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` JOIN `ddwx_photo_location` g ON p.`pid`=g.`id` WHERE c.`aid`=1 AND g.`aid`=1 AND g.`pid`=0 AND g.`name`='湖南省' AND p.`name`='张家界市' AND l.`name`='武陵源区' AND c.`name`='张家界国家森林公园');

-- 云南省/大理白族自治州/大理市/洱海
INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, 0, '云南省', 1, 90, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` WHERE `aid`=1 AND `pid`=0 AND `name`='云南省');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT `id` FROM `ddwx_photo_location` WHERE `aid`=1 AND `pid`=0 AND `name`='云南省'), '大理白族自治州', 2, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` l, `ddwx_photo_location` p WHERE l.`aid`=1 AND p.`aid`=1 AND p.`pid`=0 AND p.`name`='云南省' AND l.`pid`=p.`id` AND l.`name`='大理白族自治州');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT l.`id` FROM `ddwx_photo_location` l JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` WHERE l.`aid`=1 AND p.`aid`=1 AND p.`pid`=0 AND p.`name`='云南省' AND l.`name`='大理白族自治州'), '大理市', 3, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` l JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` JOIN `ddwx_photo_location` g ON p.`pid`=g.`id` WHERE l.`aid`=1 AND g.`aid`=1 AND g.`pid`=0 AND g.`name`='云南省' AND p.`name`='大理白族自治州' AND l.`name`='大理市');

INSERT INTO `ddwx_photo_location` (`aid`,`pid`,`name`,`level`,`sort`,`status`,`createtime`)
SELECT 1, (SELECT l2.`id` FROM `ddwx_photo_location` l2 JOIN `ddwx_photo_location` p2 ON l2.`pid`=p2.`id` JOIN `ddwx_photo_location` g2 ON p2.`pid`=g2.`id` WHERE l2.`aid`=1 AND g2.`aid`=1 AND g2.`pid`=0 AND g2.`name`='云南省' AND p2.`name`='大理白族自治州' AND l2.`name`='大理市'), '洱海', 4, 100, 1, UNIX_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `ddwx_photo_location` c JOIN `ddwx_photo_location` l ON c.`pid`=l.`id` JOIN `ddwx_photo_location` p ON l.`pid`=p.`id` JOIN `ddwx_photo_location` g ON p.`pid`=g.`id` WHERE c.`aid`=1 AND g.`aid`=1 AND g.`pid`=0 AND g.`name`='云南省' AND p.`name`='大理白族自治州' AND l.`name`='大理市' AND c.`name`='洱海');
