-- =====================================================================
-- 艺为AI照相馆 · 中台 photo 模块增量建表（P1 MVP）
-- 依据《艺为AI照相馆集成开发方案.md》§3.5/§4.3 与《AI二次开发宪法》
-- 红线：只新建表，不改任何既有表结构（宪法第五条）
-- 目标库：eivie_cn（表前缀 ddwx_，与库内既有表一致）
-- 幂等：使用 IF NOT EXISTS，可重复执行
-- 执行方式：mysql -u eivie_cn -p eivie_cn < photo_tables.sql
-- =====================================================================

-- 1) photo 模块配置（每租户一行）
CREATE TABLE IF NOT EXISTS `ddwx_photo_set` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `nodetool_url` varchar(255) NOT NULL DEFAULT '' COMMENT 'NodeTool引擎地址,如 http://192.168.11.76:17778',
  `nodetool_token` varchar(255) NOT NULL DEFAULT '' COMMENT 'NodeTool Bearer Token(本地模式可空)',
  `webhook_secret` varchar(64) NOT NULL DEFAULT '' COMMENT '异步执行端点HMAC-SHA256签名密钥',
  `timeout_s` int(11) NOT NULL DEFAULT 180 COMMENT 'workflow run 同步等待超时(秒)',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1启用 0停用',
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aid` (`aid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆模块配置';

-- 2) 照片模板（模板=参数组合，引擎侧为全参数化 workflow）
CREATE TABLE IF NOT EXISTS `ddwx_photo_template` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0 COMMENT '商户ID,0=平台自营',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '模板名称',
  `category` varchar(20) NOT NULL DEFAULT 'idphoto' COMMENT '分类: idphoto证件照/portrait形象照/xiezhen写真/guofeng国风',
  `workflow_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'NodeTool workflow ID',
  `params_map` text COMMENT '管线入参JSON快照: {prompt,spec,bg_color}',
  `cover` varchar(255) NOT NULL DEFAULT '' COMMENT '封面图',
  `price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '售价(元),0=免费',
  `sort` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1上架 0下架',
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aid_bid` (`aid`,`bid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆模板';

-- 3) 生成订单（订单-生成状态机）
CREATE TABLE IF NOT EXISTS `ddwx_photo_order` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT 0 COMMENT '租户ID',
  `bid` int(11) NOT NULL DEFAULT 0,
  `mid` int(11) NOT NULL DEFAULT 0 COMMENT '会员ID',
  `ordernum` varchar(30) NOT NULL DEFAULT '' COMMENT '订单号',
  `template_id` int(11) NOT NULL DEFAULT 0,
  `template_name` varchar(100) NOT NULL DEFAULT '' COMMENT '模板名称快照',
  `workflow_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'workflow ID快照',
  `params` text COMMENT '生成参数JSON快照(订单级回放依据)',
  `source_image` varchar(255) NOT NULL DEFAULT '' COMMENT '用户人像图(本站URL路径)',
  `price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '实付金额',
  `payorderid` int(11) NOT NULL DEFAULT 0 COMMENT '关联 ddwx_payorder.id',
  `status` tinyint(2) NOT NULL DEFAULT 0 COMMENT '状态机: 0待支付 1已支付待生成 2生成中 3生成完成 4生成失败 5已退款',
  `error_msg` varchar(500) NOT NULL DEFAULT '',
  `output_image` varchar(255) NOT NULL DEFAULT '' COMMENT '成品图(本站URL路径)',
  `output_meta` varchar(500) NOT NULL DEFAULT '' COMMENT '成品元数据JSON(mime/width/height)',
  `job_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'NodeTool job ID',
  `trigger_time` int(11) NOT NULL DEFAULT 0 COMMENT '生成派发时间',
  `finish_time` int(11) NOT NULL DEFAULT 0 COMMENT '终态时间',
  `retry_count` tinyint(2) NOT NULL DEFAULT 0 COMMENT '自动补偿触发次数',
  `refund_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '退款: 0无/未退 1已退款 2退款失败',
  `refund_time` int(11) NOT NULL DEFAULT 0,
  `createtime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ordernum` (`ordernum`),
  KEY `idx_aid_mid` (`aid`,`mid`,`status`),
  KEY `idx_payorderid` (`payorderid`),
  KEY `idx_status_trigger` (`status`,`trigger_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆生成订单';

-- 4) 种子数据：默认引擎连接（上线前由部署流程替换真实地址与密钥）
INSERT IGNORE INTO `ddwx_photo_set` (`aid`,`nodetool_url`,`nodetool_token`,`webhook_secret`,`timeout_s`,`status`,`createtime`,`updatetime`)
VALUES (1,'http://192.168.11.76:17778','','CHANGE_ME_WEBHOOK_SECRET',180,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 5) 种子数据：首批模板（workflow_id 为 11.76 引擎已建生产管线）
--    photo_idphoto_mvp = 573b6ca690cd412186bfa4f9ba386030（生成→裁切→换底全链）
--    photo_art_mvp     = de154efa31c24b06bfe7a58c2e72159b（生成直出）
INSERT IGNORE INTO `ddwx_photo_template` (`aid`,`bid`,`name`,`category`,`workflow_id`,`params_map`,`price`,`sort`,`status`,`createtime`,`updatetime`) VALUES
(1,0,'标准一寸证件照(蓝底)','idphoto','573b6ca690cd412186bfa4f9ba386030','{\"prompt\":\"将这张人像照片转换为标准证件照：保持面部特征、脸型与五官和原图完全一致，仅整理发型与服装。人物着深色正装衬衫，表情自然端正目视前方，光线均匀的纯色摄影棚背景，专业证件照质感，不要佩戴首饰。\",\"spec\":\"1inch\",\"bg_color\":\"blue\"}',9.90,100,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,0,'标准一寸证件照(白底)','idphoto','573b6ca690cd412186bfa4f9ba386030','{\"prompt\":\"将这张人像照片转换为标准证件照：保持面部特征、脸型与五官和原图完全一致，仅整理发型与服装。人物着深色正装衬衫，表情自然端正目视前方，光线均匀的纯色摄影棚背景，专业证件照质感，不要佩戴首饰。\",\"spec\":\"1inch\",\"bg_color\":\"white\"}',9.90,90,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,0,'二寸证件照(白底)','idphoto','573b6ca690cd412186bfa4f9ba386030','{\"prompt\":\"将这张人像照片转换为标准证件照：保持面部特征、脸型与五官和原图完全一致，仅整理发型与服装。人物着深色正装衬衫，表情自然端正目视前方，光线均匀的纯色摄影棚背景，专业证件照质感，不要佩戴首饰。\",\"spec\":\"2inch\",\"bg_color\":\"white\"}',12.90,80,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
(1,0,'苗银民族风写真','guofeng','de154efa31c24b06bfe7a58c2e72159b','{\"prompt\":\"将这张人像照片转换为精致的国风苗银民族风写真：保持面部特征、脸型与五官和原图完全一致，仅更换服装与配饰。人物身着传统苗族盛装：深蓝色底绣花苗族上衣，佩戴全套手工银饰——大银角头冠、银项圈、银压领、银手镯与细银链流苏。妆容为清雅国风淡妆点缀红唇。背景是暖调影棚布光下的暗色渐变，柔和伦勃朗光效，整体呈现高级写真人像摄影质感。\"}',29.90,70,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());
