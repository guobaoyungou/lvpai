-- +----------------------------------------------------------------------
-- | AI照相馆 · 主题模板批量生成任务（正式管理模块）
-- | 任务表：ddwx_photo_batch_task（配置+状态+进度计数）
-- | 明细表：ddwx_photo_batch_item（每主题执行明细，启动时按范围重建）
-- | 幂等可重复执行（IF NOT EXISTS）
-- +----------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `ddwx_photo_batch_task` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '任务名称',
  `scope_category_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '生成主题范围：分类id CSV（含子树）；空=全部挂Ai照相馆子树的主题',
  `skip_theme_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '排除的主题id CSV',
  `pool_json` mediumtext COMMENT '模特照片池 [{"url":"upload/1/x.jpg","face":"特征描述"}]',
  `grp_limit` int(11) NOT NULL DEFAULT '1' COMMENT '每个三级分类（无三级则二级）最多生成上架的主题数',
  `model_id` int(11) NOT NULL DEFAULT '0' COMMENT 'AI模型id（ddwx_ai_model，须kie协议）',
  `aspect_ratio` varchar(10) NOT NULL DEFAULT '3:4' COMMENT '生成比例',
  `resolution` varchar(10) NOT NULL DEFAULT '2K' COMMENT '生成分辨率',
  `tpl_price` decimal(10,2) NOT NULL DEFAULT '29.90' COMMENT '生成模板定价',
  `per_theme` int(11) NOT NULL DEFAULT '9' COMMENT '每主题生成模板数',
  `status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0待启动 1运行中 2暂停中 3已暂停 4已停止 5已完成',
  `pid` int(11) NOT NULL DEFAULT '0' COMMENT '执行器进程pid',
  `log_file` varchar(200) NOT NULL DEFAULT '' COMMENT '日志文件（runtime相对路径）',
  `total_themes` int(11) NOT NULL DEFAULT '0',
  `done_themes` int(11) NOT NULL DEFAULT '0',
  `fail_themes` int(11) NOT NULL DEFAULT '0',
  `skip_themes` int(11) NOT NULL DEFAULT '0',
  `stop_reason` varchar(255) NOT NULL DEFAULT '' COMMENT '最近一次非正常停机原因（如余额不足）',
  `createtime` int(11) DEFAULT NULL,
  `updatetime` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆主题模板批量生成任务';

CREATE TABLE IF NOT EXISTS `ddwx_photo_batch_item` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0',
  `task_id` int(11) NOT NULL DEFAULT '0',
  `theme_id` int(11) NOT NULL DEFAULT '0',
  `theme_name` varchar(100) NOT NULL DEFAULT '',
  `series` varchar(50) NOT NULL DEFAULT '' COMMENT '所属二级系列名',
  `gid` int(11) NOT NULL DEFAULT '0' COMMENT '配额分组键（三级分类id，无三级则二级id）',
  `status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0待处理 1处理中 2完成 3失败 4跳过(配额/已上架)',
  `made` int(11) NOT NULL DEFAULT '0' COMMENT '已生成模板数',
  `covers` int(11) NOT NULL DEFAULT '0' COMMENT '完成时封面数',
  `err` varchar(255) NOT NULL DEFAULT '' COMMENT '失败/跳过原因',
  `createtime` int(11) DEFAULT NULL,
  `updatetime` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_id` (`task_id`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI照相馆批量生成任务主题明细';
