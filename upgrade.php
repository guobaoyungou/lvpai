<?php

function pdo_fieldexists2($tablename, $fieldname){
	$fields = \think\facade\Db::query("SHOW COLUMNS FROM " . $tablename);
	if(empty($fields)){
		return false;
	}
	foreach ($fields as $field) {
		if ($fieldname == $field['Field']){
			return true;
		}
	}
	return false;
}

//检查表是否存在
 function pdo_fieldexists3($tablename){
	$table = \think\facade\Db::query("SHOW TABLES LIKE '". $tablename."'");
	if(empty($table)){
		return false;
	}else{
		return true;
	}
}

//检查索引是否存在
function pdo_indexExists($tablename, $indexname){
    $table = \think\facade\Db::query("SHOW INDEX FROM " . $tablename. " WHERE key_name = '" .$indexname. "'");
    if(empty($table)){
        return false;
    }else{
        return true;
    }
}

//同步表结构
function syncTableField($oldtablename, $newtablename, $exclude = []){
    $oldFields = \think\facade\Db::query("SHOW COLUMNS FROM " . $oldtablename);
    $oldNames = array_column($oldFields, 'Field');

    $newFields = \think\facade\Db::query("SHOW COLUMNS FROM " . $newtablename);
    $newNames = array_column($newFields, 'Field');

    $toAdd = array_diff($oldNames, $newNames, $exclude);
    foreach($toAdd as $field){
        $def = \think\facade\Db::query("SHOW COLUMNS FROM " . $oldtablename . " LIKE '" . $field . "'")[0];
        $columnDef = "`" . $field . "` " . $def['Type'];
        //增加默认值
        if ($def['Default'] !== null) {
            $default = $def['Default'];
            if (preg_match('/^CURRENT_/i', $default) || strtoupper($default) === 'NULL') {
                $columnDef .= " DEFAULT " . $default;
            } else {
                $columnDef .= " DEFAULT '" . addslashes($default) . "'";
            }
        }
        if ($def['Null'] === 'NO') $columnDef .= " NOT NULL";
        \think\facade\Db::execute("ALTER TABLE " . $newtablename . " ADD COLUMN " . $columnDef);
    }

    $toRemove = array_diff($newNames, $oldNames, $exclude);
    foreach($toRemove as $field){
        \think\facade\Db::execute("ALTER TABLE `{$newtablename}` DROP COLUMN `{$field}`");
    }
    return ['added' => $toAdd, 'removed' => $toRemove];
}
/*
if(!pdo_fieldexists2("ddwx_wifiprint_set", "printauto3")) {
	\think\facade\Db::execute("ALTER TABLE ddwx_wifiprint_set ADD `printauto3` tinyint(1) DEFAULT '1';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_test` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL,
  `value` longtext,
  PRIMARY KEY (`id`),
  KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;");
*/

if(file_exists('upgrade_restaurant.php')){
	require('upgrade_restaurant.php');
}

if(!pdo_fieldexists2("ddwx_member", "yqcode")){
	require('upgrade_1.php');
}

if(!pdo_fieldexists2("ddwx_member_level","up_catid")) {
	require('upgrade_2.php');
}

if(getcustom('extend_tour')) {
    if (!pdo_fieldexists3("ddwx_tour_ecs_region")) {
    	require('upgrade_3.php');
    }
}

if(!pdo_fieldexists2("ddwx_shop_order_goods","gg_group_title")){
	require('upgrade_4.php');
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_admin_set_custom` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='系统设置定制字段表';");

if(file_exists(ROOT_PATH.'custom.php')){
    $custom = include(ROOT_PATH.'custom.php');
    if($custom){
        require('upgrade_c1.php');
        require('upgrade_c2.php');
    }
    if(getcustom('wx_channels')){
        require('upgrade_wxchannels.php');
    }
}


    // ---------- 二开定制：数据库索引优化（2026-07-29）----------
    // 每条均用 pdo_indexExists 守卫，可重复执行，索引已存在则跳过，不报错。
    // 低峰期执行（后台触发系统更新时自动跑）。
    // ordernum 业务唯一但历史数据可能重复，用普通索引（非唯一），避免脏数据导致建索引失败。
    // 列表复合索引设计依据（已读源码核实）：
    //   订单列表 WHERE aid+bid+[status] ORDER BY id DESC（id 主键，排序无需额外列）
    //   商品列表 WHERE aid+bid+[status] ORDER BY sort DESC,id DESC（sort 非主键，须放索引末位）
    if (!pdo_indexExists("ddwx_shop_order", "idx_ordernum")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order` ADD INDEX `idx_ordernum` (`ordernum`);");
    }
    if (!pdo_indexExists("ddwx_shop_order_goods", "idx_ordernum")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order_goods` ADD INDEX `idx_ordernum` (`ordernum`);");
    }
    if (!pdo_indexExists("ddwx_member", "idx_tel")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_member` ADD INDEX `idx_tel` (`tel`);");
    }
    // 注册防竞态：aid+tel 唯一约束（保护“无手机号注册”模式，空tel不参与唯一）
    // 用生成列 NULLIF(tel,'') 将空/ NULL 的tel转为NULL，唯一索引允许多个NULL；低版本MySQL不支持生成列时降级为普通复合索引
    if (!pdo_indexExists("ddwx_member", "uk_aid_tel")) {
        $added = false;
        try {
            if (!pdo_fieldexists2("ddwx_member", "tel_uniq")) {
                // 仅当不存在重复的非空tel时才建唯一索引，避免ALTER失败
                $dup = \think\facade\Db::query("SELECT COUNT(*) AS c FROM (SELECT aid,tel FROM ddwx_member WHERE tel<>'' GROUP BY aid,tel HAVING COUNT(*)>1) t");
                if (empty($dup) || $dup[0]['c'] == 0) {
                    \think\facade\Db::execute("ALTER TABLE `ddwx_member` ADD COLUMN `tel_uniq` varchar(50) GENERATED ALWAYS AS (NULLIF(`tel`,'')) STORED");
                    \think\facade\Db::execute("ALTER TABLE `ddwx_member` ADD UNIQUE KEY `uk_aid_tel` (`aid`, `tel_uniq`)");
                    $added = true;
                }
            } else {
                \think\facade\Db::execute("ALTER TABLE `ddwx_member` ADD UNIQUE KEY `uk_aid_tel` (`aid`, `tel_uniq`)");
                $added = true;
            }
        } catch (\Exception $e) {
            // 低版本MySQL(<?5.7)不支持生成列，降级为普通复合索引，唯一性由注册接口应用层try/catch保证
            \think\facade\Log::write('ddwx_member 唯一索引 uk_aid_tel 创建失败，已降级为普通复合索引 idx_aid_tel：'.$e->getMessage());
        }
        if (!$added && !pdo_indexExists("ddwx_member", "idx_aid_tel")) {
            \think\facade\Db::execute("ALTER TABLE `ddwx_member` ADD INDEX `idx_aid_tel` (`aid`, `tel`)");
        }
    }
    if (!pdo_indexExists("ddwx_payorder", "idx_status")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_payorder` ADD INDEX `idx_status` (`status`);");
    }
    if (!pdo_indexExists("ddwx_shop_order", "idx_aid_bid_status")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order` ADD INDEX `idx_aid_bid_status` (`aid`, `bid`, `status`);");
    }
    if (!pdo_indexExists("ddwx_shop_product", "idx_aid_bid_status_sort")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_shop_product` ADD INDEX `idx_aid_bid_status_sort` (`aid`, `bid`, `status`, `sort`);");
    }


if(!pdo_fieldexists2("ddwx_admin","ali_appcode_choose")) {
	\think\facade\Db::execute("ALTER TABLE `ddwx_admin` ADD COLUMN `ali_appcode_choose` tinyint(1) DEFAULT '1' COMMENT '1跟随系统0独立设置';");
}
if(!pdo_fieldexists2("ddwx_admin_set","ali_appcode")) {
	\think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` ADD COLUMN `ali_appcode` varchar(60) DEFAULT NULL COMMENT '快递查询code';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ali_wuliu` (
`id` int(11) NOT NULL AUTO_INCREMENT,
`aid` int(11) DEFAULT NULL,
`bid` int(11) DEFAULT '0',
`type` varchar(50) DEFAULT NULL COMMENT '物流类型',
`no` varchar(50) DEFAULT NULL COMMENT '物流单号',
`content` text COMMENT '内容',
`createtime` int(11) DEFAULT NULL COMMENT '创建时间',
PRIMARY KEY (`id`),
KEY `aid` (`aid`),
KEY `bid` (`bid`),
KEY `type` (`type`),
KEY `no` (`no`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 COMMENT='物流查询记录';");
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ordernum_change_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT '0',
  `mid` int(11) DEFAULT NULL,
  `tablename` varchar(60) DEFAULT NULL,
  `orderid` int(11) DEFAULT NULL,
  `ordernum` varchar(100) DEFAULT NULL,
  `ordernum_new` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `aid` (`aid`) USING BTREE,
  KEY `bid` (`bid`) USING BTREE,
  KEY `mid` (`mid`) USING BTREE,
  KEY `tablename` (`tablename`) USING BTREE,
  KEY `orderid` (`orderid`) USING BTREE,
  KEY `ordernum` (`ordernum`) USING BTREE,
  KEY `ordernum_new` (`ordernum_new`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 COMMENT '订单号修改记录';");

if(!pdo_fieldexists2("ddwx_business","bottomImg")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business` ADD COLUMN `bottomImg` varchar(255) DEFAULT '' COMMENT '商品详情公共底部图片';");
}

if(!pdo_fieldexists2("ddwx_shop_sysset","classify_show_stock")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_sysset` ADD COLUMN `classify_show_stock` tinyint(1) DEFAULT '0';");
}

if(!pdo_fieldexists2("ddwx_shop_sysset","shipping_pagenum")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_sysset` 
    	ADD COLUMN `shipping_pagenum` int(3) NOT NULL DEFAULT '18' COMMENT '送货单每页行数',
    	ADD COLUMN `shipping_linenum` int(3) NOT NULL DEFAULT '2' COMMENT '送货单品名及规格行数';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_express_data` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`aid` int(11) NOT NULL DEFAULT 0,
	`bid` int(11) NOT NULL DEFAULT 0,
	`express_data` text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '快递数据',
	`createtime` int(11) UNSIGNED NOT NULL DEFAULT 0,
	`updatetime` int(11) UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`id`) USING BTREE,
	INDEX `aid`(`aid`) USING BTREE,
	INDEX `bid`(`bid`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 COMMENT '自定义快递数据';");
if(!pdo_fieldexists2("ddwx_business","shipping_pagenum")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business` 
    	ADD COLUMN `shipping_pagetitle` varchar(100) NOT NULL DEFAULT '送货单' COMMENT '送货单名称',
    	ADD COLUMN `shipping_pagenum` int(3) NOT NULL DEFAULT '18' COMMENT '送货单每页行数',
    	ADD COLUMN `shipping_linenum` int(3) NOT NULL DEFAULT '2' COMMENT '送货单品名及规格行数';");
}
if(!pdo_fieldexists2("ddwx_shop_product","contact_require")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_product` 
    	ADD COLUMN `contact_require` tinyint(1) NULL DEFAULT 0 COMMENT '自动发货|在线卡密是否必填联系人信息 0 否 1 是' AFTER `freighttype`;");
}
if(!pdo_fieldexists2("ddwx_collage_product","contact_require")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_collage_product` 
    	ADD COLUMN `contact_require` tinyint(1) NULL DEFAULT 0 COMMENT '自动发货|在线卡密是否必填联系人信息 0 否 1 是' AFTER `freighttype`;");
}
if(!pdo_fieldexists2("ddwx_kanjia_product","contact_require")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kanjia_product` 
    	ADD COLUMN `contact_require` tinyint(1) NULL DEFAULT 0 COMMENT '自动发货|在线卡密是否必填联系人信息 0 否 1 是' AFTER `freighttype`;");
}
if(!pdo_fieldexists2("ddwx_seckill_product","contact_require")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_seckill_product` 
    	ADD COLUMN `contact_require` tinyint(1) NULL DEFAULT 0 COMMENT '自动发货|在线卡密是否必填联系人信息 0 否 1 是' AFTER `freighttype`;");
}
if(!pdo_fieldexists2("ddwx_tuangou_product","contact_require")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_tuangou_product` 
    	ADD COLUMN `contact_require` tinyint(1) NULL DEFAULT 0 COMMENT '自动发货|在线卡密是否必填联系人信息 0 否 1 是' AFTER `freighttype`;");
}
if(!pdo_fieldexists2("ddwx_scoreshop_product","contact_require")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_product` 
    	ADD COLUMN `contact_require` tinyint(1) NULL DEFAULT 0 COMMENT '自动发货|在线卡密是否必填联系人信息 0 否 1 是' AFTER `freighttype`;");
}
if(!pdo_fieldexists2("ddwx_lucky_collage_product","contact_require")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_lucky_collage_product` 
    	ADD COLUMN `contact_require` tinyint(1) NULL DEFAULT 0 COMMENT '自动发货|在线卡密是否必填联系人信息 0 否 1 是' AFTER `freighttype`;");
}
if(!pdo_fieldexists2("ddwx_admin_set","miandan_wx")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` 
    	ADD COLUMN `miandan_wx` tinyint(1)  NOT NULL DEFAULT 0 COMMENT '是否优先使用微信物流助手查询物流轨迹 0 否 1 是';");
}

//商品名称兼容emoj表情
\think\facade\Db::execute("ALTER TABLE `ddwx_collage_product` MODIFY COLUMN `name`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_collage_product` MODIFY COLUMN `sellpoint`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_collage_order` DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_general_ci;");
\think\facade\Db::execute("ALTER TABLE `ddwx_collage_order` MODIFY COLUMN `title`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_kanjia_product` MODIFY COLUMN `name`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_kanjia_order` DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_general_ci;");
\think\facade\Db::execute("ALTER TABLE `ddwx_kanjia_order` MODIFY COLUMN `title`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_seckill_product` MODIFY COLUMN `name`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_seckill_order` DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_general_ci;");
\think\facade\Db::execute("ALTER TABLE `ddwx_seckill_order` MODIFY COLUMN `title`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_tuangou_product` MODIFY COLUMN `name`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_tuangou_product` MODIFY COLUMN `sellpoint`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_tuangou_order` DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_general_ci;");
\think\facade\Db::execute("ALTER TABLE `ddwx_tuangou_order` MODIFY COLUMN `title`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_product` MODIFY COLUMN `name`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_product` MODIFY COLUMN `sellpoint`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_order` DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_general_ci;");
\think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_order` MODIFY COLUMN `title`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_choujiang` MODIFY COLUMN `name`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT '幸运大转盘活动开始啦';");
\think\facade\Db::execute("ALTER TABLE `ddwx_choujiang` MODIFY COLUMN `guize`  text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '活动规则';");
\think\facade\Db::execute("ALTER TABLE `ddwx_lucky_collage_product` MODIFY COLUMN `name`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_lucky_collage_product` MODIFY COLUMN `sellpoint`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL;");
\think\facade\Db::execute("ALTER TABLE `ddwx_lucky_collage_order` DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_general_ci;");
\think\facade\Db::execute("ALTER TABLE `ddwx_lucky_collage_order` MODIFY COLUMN `title`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");

\think\facade\Db::execute("ALTER TABLE `ddwx_form_order` DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_general_ci;");
\think\facade\Db::execute("ALTER TABLE `ddwx_form_order` 
    MODIFY COLUMN `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form0` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form1` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form2` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form3` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form4` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form5` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form6` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form7` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form8` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form9` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form10` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form11` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form12` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form13` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form14` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form15` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form16` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form17` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form18` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form19` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form20` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form21` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form22` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form23` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form24` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form25` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form26` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form27` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form28` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form29` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form30` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form31` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form32` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form33` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form34` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form35` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form36` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form37` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form38` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form39` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form40` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form41` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form42` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form43` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form44` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form45` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form46` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form47` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form48` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form49` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    MODIFY COLUMN `form50` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;");

if(!pdo_fieldexists2("ddwx_shop_sysset","price_show_type")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_sysset` ADD COLUMN `price_show_type` tinyint(1) DEFAULT '0' COMMENT '价格显示方式';");
}
if(!pdo_fieldexists2("ddwx_yuyue_product","tichengtype")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_product` ADD COLUMN `tichengtype` tinyint(1) DEFAULT '0' COMMENT '提成金额结算';");
}
//修复会员表path以逗号开头的数据（Db::raw( field(id,’.$member['path'.')')会报错）
$lists =  \think\facade\Db::name('member')->where('path like ",%"')->field('id,path')->select();
if($lists){
    foreach($lists as $v){
        $path = ltrim($v['path'],',');
        \think\facade\Db::name('member')->where('id',$v['id'])->update(['path'=>$path]);
    }
}
$lists =  \think\facade\Db::name('member')->where('path_origin like ",%"')->field('id,path_origin')->select();
if($lists){
    foreach($lists as $v){
        $path_origin = ltrim($v['path_origin'],',');
        \think\facade\Db::name('member')->where('id',$v['id'])->update(['path_origin'=>$path_origin]);
    }
}
if(!pdo_fieldexists2("ddwx_member_levelup_order","type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_levelup_order` ADD COLUMN `type` tinyint(1) NOT NULL DEFAULT '0' COMMENT '记录类型 0升级 1降级';");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_admin_wxicp` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL,
  `appid` varchar(30) DEFAULT '' COMMENT '关联小程序id',
  `face_verify_task_id` varchar(100) DEFAULT NULL COMMENT '人脸核身任务id',
  `face_is_finish` tinyint(1) DEFAULT '0' COMMENT '核身任务是否已经完成 0 否 1 是',
  `face_status` tinyint(1) DEFAULT '0' COMMENT '任务状态 0. 未开始；1. 等待中；2. 失败；3. 成功',
  `face_finish_time` int(11) DEFAULT NULL COMMENT '核验通知时间',
  `face_send_time` int(11) DEFAULT NULL COMMENT '核验通知发起时间，用于验证通知有效期，避免重复发起',
  `beian_status` varchar(100) DEFAULT NULL COMMENT '备案状态值',
  `beian_reason` text COMMENT '备案返回内容',
  `subject_province` varchar(100) DEFAULT NULL,
  `subject_city` varchar(100) DEFAULT NULL,
  `subject_district` varchar(100) DEFAULT NULL,
  `subject_address` varchar(100) DEFAULT NULL,
  `subject_comment` varchar(200) DEFAULT NULL,
  `subject_type` varchar(100) DEFAULT NULL,
  `subject_name` varchar(100) DEFAULT NULL,
  `subject_certificate_type` varchar(100) DEFAULT NULL,
  `subject_certificate_photo` varchar(255) DEFAULT NULL,
  `subject_certificate_photo_media_id` varchar(100) DEFAULT '',
  `subject_certificate_address` varchar(255) DEFAULT NULL,
  `subject_certificate_number` varchar(100) DEFAULT NULL,
  `subject_residence_permit` varchar(255) DEFAULT NULL,
  `subject_residence_permit_media_id` varchar(100) DEFAULT '',
  `principal_name` varchar(100) DEFAULT NULL,
  `principal_mobile` varchar(20) DEFAULT NULL,
  `principal_emergency_contact` varchar(20) DEFAULT NULL,
  `principal_email` varchar(50) DEFAULT NULL,
  `principal_certificate_type` varchar(100) DEFAULT NULL,
  `principal_certificate_photo_front` varchar(255) DEFAULT NULL,
  `principal_certificate_photo_front_media_id` varchar(100) DEFAULT '',
  `principal_certificate_photo_back` varchar(255) DEFAULT NULL,
  `principal_certificate_photo_back_media_id` varchar(100) DEFAULT '',
  `principal_certificate_number` varchar(100) DEFAULT NULL,
  `principal_certificate_validity_date_start` varchar(50) DEFAULT NULL,
  `principal_certificate_validity_date_end` varchar(50) DEFAULT NULL,
  `principal_certificate_validity_date_cq` tinyint(1) DEFAULT '0',
  `principal_authorization_letter_media_id` varchar(100) DEFAULT '',
  `principal_authorization_letter` varchar(255) DEFAULT NULL,
  `legal_person_name` varchar(50) DEFAULT NULL,
  `legal_person_certificate_number` varchar(20) DEFAULT NULL,
  `service_content_types` varchar(255) DEFAULT NULL,
  `nrlx_details` text COMMENT '[{\"type\":\"\",\"code\":\"\",\"media\":\"\",\"media_id\":\"\"}]',
  `app_comment` varchar(200) DEFAULT NULL,
  `manager_name` varchar(100) DEFAULT NULL,
  `manager_mobile` varchar(20) DEFAULT NULL,
  `manager_email` varchar(50) DEFAULT NULL,
  `manager_emergency_contact` varchar(20) DEFAULT NULL,
  `manager_certificate_type` varchar(100) DEFAULT NULL,
  `manager_certificate_photo_front` varchar(255) DEFAULT NULL,
  `manager_certificate_photo_front_media_id` varchar(100) DEFAULT '',
  `manager_certificate_photo_back` varchar(255) DEFAULT NULL,
  `manager_certificate_photo_back_media_id` varchar(100) DEFAULT '',
  `manager_certificate_number` varchar(50) DEFAULT NULL,
  `manager_certificate_validity_date_start` varchar(20) DEFAULT NULL,
  `manager_certificate_validity_date_end` varchar(20) DEFAULT NULL,
  `manager_certificate_validity_date_cq` tinyint(1) DEFAULT '0' COMMENT '是否长期',
  `manager_authorization_letter` varchar(255) DEFAULT NULL,
  `manager_authorization_letter_media_id` varchar(100) DEFAULT '',
  `commitment_letter` varchar(255) DEFAULT NULL,
  `commitment_letter_media_id` varchar(100) DEFAULT '',
  `business_name_change_letter` varchar(255) DEFAULT NULL,
  `business_name_change_letter_media_id` varchar(100) DEFAULT '',
  `create_time` int(11) DEFAULT NULL,
  `update_time` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `aid` (`aid`,`appid`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='小程序备案记录';");

if (!pdo_fieldexists2("ddwx_admin_wxicp", "beian_reason")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_wxicp` ADD COLUMN `beian_reason` text COMMENT '备案返回内容';");
}

\think\facade\Db::execute('update ddwx_admin_user set auth_data=replace(auth_data,\'getproduct,Member\\\/index\"\',\'getproduct,Member\\\/choosemember\"\')');//录入订单
\think\facade\Db::execute('update ddwx_admin_user set auth_data=replace(auth_data,\'setst,Member\\\/choosemember\"\',\'setst,Member\\\/choosemember,Member\\\/check\"\')');
\think\facade\Db::execute('update ddwx_admin_user set auth_data=replace(auth_data,\'getproduct,Member\\\/choosemember,Member\\\/check\"\',\'getproduct,Member\\\/choosemember\"\')');//错误替换恢复 2.6.0 移除

if (!pdo_fieldexists2("ddwx_mp_tmplset", "tmpl_message_link")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_mp_tmplset` ADD COLUMN `tmpl_message_link` varchar(11) DEFAULT 'mp' COMMENT '模板消息链接 mp公众号 wx小程序';");
}
if (!pdo_fieldexists2("ddwx_mp_tmplset_new", "tmpl_message_link")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_mp_tmplset_new` ADD COLUMN `tmpl_message_link` varchar(11) DEFAULT 'mp' COMMENT '模板消息链接 mp公众号 wx小程序';");
}
if (!pdo_fieldexists2("ddwx_coupon", "bg_color")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_coupon` 
    ADD COLUMN `font_color` varchar(10) DEFAULT '#2B2B2B' COMMENT '字体颜色',
    ADD COLUMN `title_color` varchar(10) DEFAULT '#2B2B2B' COMMENT '标题颜色',
    ADD COLUMN `bg_color` varchar(10) DEFAULT '#FFFFFF' COMMENT '背景颜色';");
}
if (!pdo_fieldexists2("ddwx_shop_product", "print_name")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_product` 
    ADD COLUMN `print_name` varchar(50) DEFAULT NULL COMMENT '小票打印机标题';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_video_list` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT '0',
  `name` varchar(255) DEFAULT NULL,
  `pic` varchar(255) DEFAULT NULL,
  `status` int(1) DEFAULT '1',
  `sort` int(11) DEFAULT '1',
  `createtime` int(11) DEFAULT NULL,
  `type` tinyint(4) DEFAULT '0' COMMENT '0本地视频 1微信视频号视频',
  `video_url` varchar(255) DEFAULT '',
  `video_duration` decimal(10,2) DEFAULT '0.00',
  `ext_param` text COMMENT '扩展数据，json格式',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `aid` (`aid`) USING BTREE,
  KEY `bid` (`bid`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='视频管理';");
//原单独表的降级记录合并到升级记录表中
$lists = \think\facade\Db::name('member_leveldown_record')->where('1=1')->select()->toArray();
if($lists){
    $data_all = [];
    foreach($lists as $k=>$v){
        $data = $v;
        unset($data['id']);
        unset($data['remark']);
        $data['levelup_time'] = $v['createtime'];
        $data['type'] = 1;
        $data['form0'] = $v['remark'];
        $data_all[] = $data;
    }
    \think\facade\Db::name('member_levelup_order')->insertAll($data_all);
    \think\facade\Db::execute('TRUNCATE TABLE ddwx_member_leveldown_record');
}
if (!pdo_fieldexists2("ddwx_admin_setapp_alipay", "openid_set")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_alipay` ADD COLUMN `openid_set` varchar(10) NULL DEFAULT 'userid' COMMENT 'openid配置管理，userid、openid';");
}
if (!pdo_fieldexists2("ddwx_payorder", "refund_money")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_payorder` 
        ADD COLUMN `refund_money` decimal(11,2) DEFAULT '0.00' COMMENT '退款金额',
        ADD COLUMN `refund_time` int(11) DEFAULT '0' COMMENT '退款时间';");
}

if(!pdo_fieldexists2("ddwx_collage_sysset","team_refund")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_collage_sysset` ADD COLUMN `team_refund` tinyint(1) NOT NULL DEFAULT 0 COMMENT '团长发起订单退款 0:不解散团 1：解散团';");
}

if (!pdo_fieldexists2("ddwx_coupon", "buyyuyueprogive")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_coupon` 
        ADD COLUMN `buyyuyueprogive` tinyint(1) NULL DEFAULT 0 COMMENT '购买服务商品赠送 0:关闭 1：开启',
        ADD COLUMN `buyyuyueproids` text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '购买服务商品集合',
        ADD COLUMN `buyyuyuepro_give_num` text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '购买服务商品数量';");
}

if (!pdo_fieldexists2("ddwx_toupiao", "jump_url")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_toupiao` 
    ADD COLUMN `jump_url` varchar(255) DEFAULT '' COMMENT '投票成功后跳转链接';");
}
if (!pdo_fieldexists2("ddwx_toupiao", "group_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_toupiao` 
    ADD COLUMN `group_id` int(11) DEFAULT '0' COMMENT '分组id';");
}

if (!pdo_fieldexists2("ddwx_restaurant_takeaway_sysset", "auto_send_order")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_restaurant_takeaway_sysset` 
    ADD COLUMN `auto_send_order` tinyint(1) DEFAULT 0 COMMENT '自动发单 1:开启 0:关闭';");
}

if (pdo_indexExists("ddwx_restaurant_deposit_order", "order_no")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_restaurant_deposit_order` 
    DROP INDEX `order_no`,
    ADD INDEX `name`(`name`) USING BTREE;");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_member_score_scoreinlog` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL,
  `bid` int(11) NOT NULL DEFAULT 0,
  `mid` int(1) NOT NULL DEFAULT 0,
  `type` varchar(20) NOT NULL DEFAULT '' COMMENT '类型',
  `orderid` int(11) NOT NULL DEFAULT 0 COMMENT '订单id',
  `ordernum` varchar(50) NOT NULL DEFAULT '' COMMENT '订单号',
  `score` decimal(12, 3) NOT NULL DEFAULT 0.000,
  `residue` decimal(12, 3) NOT NULL DEFAULT 0.00 COMMENT '剩余积分',
  `createtime` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `updatetime` int(11) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `aid`(`aid`) USING BTREE,
  INDEX `mid`(`mid`) USING BTREE,
  INDEX `orderid`(`orderid`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='会员消费赠送积分记录';");

if (!pdo_fieldexists2("ddwx_admin_set", "maidan_payaftertourl")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set`  ADD COLUMN `maidan_payaftertourl` text DEFAULT NULL;");
}
if (!pdo_fieldexists2("ddwx_restaurant_takeaway_freight", "peisong_lng2")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_restaurant_takeaway_freight`  
        ADD COLUMN `peisong_lng2` varchar(50) DEFAULT NULL,
        ADD COLUMN `peisong_lat2` varchar(50) DEFAULT NULL;");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_wxpay_fzlog` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT '0',
  `mid` int(11) DEFAULT NULL,
  `logid` int(11) DEFAULT NULL,
  `openid` varchar(100) DEFAULT NULL,
  `tablename` varchar(60) DEFAULT NULL COMMENT '字段为ordertype,非表名',
  `ordernum` varchar(60) DEFAULT NULL,
  `mch_id` varchar(100) DEFAULT NULL,
  `sub_mchid` varchar(100) DEFAULT NULL,
  `transaction_id` varchar(100) DEFAULT NULL,
  `out_order_no` varchar(100) DEFAULT NULL,
  `receiversjson` text,
  `platform` varchar(255) DEFAULT NULL,
  `createtime` int(11) DEFAULT NULL,
  `fenzhangmoney` decimal(11,2) DEFAULT '0.00',
  `fenzhangmoney2` decimal(11,2) DEFAULT '0.00',
  `isfenzhang` tinyint(1) DEFAULT '0' COMMENT '0待分账，1已分账，2分账失败，3退款退回，4取消分账',
  `fz_ordernum` varchar(100) DEFAULT NULL,
  `fz_errmsg` varchar(255) DEFAULT NULL,
  `isfinish` tinyint(1) DEFAULT '0' COMMENT '0未结束，1已结束',
  `finish_error_times` int(5) DEFAULT '0',
  `finish_error_time` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `aid` (`aid`) USING BTREE,
  KEY `mid` (`mid`) USING BTREE,
  KEY `logid` (`logid`) USING BTREE,
  KEY `transaction_id` (`transaction_id`) USING BTREE,
  KEY `createtime` (`createtime`) USING BTREE,
  KEY `isfenzhang` (`isfenzhang`) USING BTREE,
  KEY `isfinish` (`isfinish`) USING BTREE,
  KEY `finish_error_times` (`finish_error_times`),
  KEY `finish_error_time` (`finish_error_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;");
if (!pdo_fieldexists2("ddwx_business", "maidan_payaftertourl")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business`  ADD COLUMN `maidan_payaftertourl` text DEFAULT NULL;");
}
if (!pdo_fieldexists2("ddwx_cashback_member", "type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_cashback_member` ADD COLUMN `type` varchar(30) NOT NULL DEFAULT 'shop' COMMENT '订单类型';");
    \think\facade\Db::execute("ALTER TABLE `ddwx_cashback_member_log` ADD COLUMN `type` varchar(30) NOT NULL DEFAULT 'shop' COMMENT '订单类型';");
}
if (!pdo_fieldexists2("ddwx_payaftergive", "bid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_payaftergive` ADD COLUMN `bid` int(11) NULL DEFAULT '0' AFTER `aid`;");
}
if (!pdo_fieldexists2("ddwx_yuyue_product", "is_open")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_product` 
        ADD COLUMN `is_open` tinyint(1) NOT NULL DEFAULT 1 COMMENT '显示状态  0：停业 1：营业',
        ADD COLUMN `noopentip` varchar(100) NOT NULL DEFAULT '' COMMENT '停业提示' ;");
}
if (!pdo_fieldexists2("ddwx_yuyue_product", "opentip")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_product` ADD COLUMN `opentip` varchar(100) NOT NULL DEFAULT '' COMMENT '营业提示';");
}

if(!pdo_fieldexists2("ddwx_business_sales","maidan_sales")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_sales` ADD COLUMN `maidan_sales`  int(11) NOT NULL DEFAULT '0' COMMENT '买单销量';");
}

if (!pdo_fieldexists2("ddwx_kecheng_sysset", "ios_canbuy")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kecheng_sysset` ADD COLUMN `ios_canbuy` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'ios端购买 0 ：关闭 1：开启';");
}
if (!pdo_fieldexists2("ddwx_scoreshop_product", "everyday_buymax")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_product` ADD COLUMN `everyday_buymax` int(4) DEFAULT '0';");
}
if (!pdo_fieldexists2("ddwx_admin_wxicp", "applets_other_materials")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_wxicp` 
ADD COLUMN `applets_other_materials` varchar(255) NULL COMMENT '小程序其他附件' AFTER `business_name_change_letter_media_id`,
ADD COLUMN `applets_other_materials_media_id` varchar(100) NULL DEFAULT '' AFTER `applets_other_materials`;");
}
if (!pdo_fieldexists2("ddwx_coupon", "categoryids2")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_coupon` ADD COLUMN `categoryids2` varchar(255) NULL COMMENT '指定商家类目ids';");
}
if(!pdo_fieldexists2("ddwx_cashier_order_goods","real_totalprice")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_cashier_order_goods` ADD COLUMN `real_totalprice` decimal(10,2) DEFAULT '0.00' COMMENT '实际商品销售金额 减去了优惠券抵扣会员折扣满减积分抵扣的金额';");
}
if(!pdo_fieldexists2("ddwx_wifiprint_set","rsa_publickey")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wifiprint_set` 
        ADD COLUMN `rsa_publickey` text COMMENT 'k8打印机平台公钥 验签',
        ADD COLUMN `aes_publickey` text COMMENT 'k8打印机平台公钥 解密公钥';");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_member_wximage_log` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL,
  `mid` int(11) NOT NULL,
  `headimg` text CHARACTER SET utf8 COLLATE utf8_general_ci NULL,
  `createtime` int(11) NULL DEFAULT NULL,
  `updatetime` int(11) NULL DEFAULT NULL,
  `trace_id` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL,
  `status` tinyint(2) NULL DEFAULT 0 COMMENT '1通过2检测不通过',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `aid`(`aid`) USING BTREE,
  INDEX `mid`(`mid`) USING BTREE,
  INDEX `trace_id`(`trace_id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8 COLLATE = utf8_general_ci COMMENT = '小程序音视频安全检测' ROW_FORMAT = Dynamic;");
if(!pdo_fieldexists2("ddwx_shop_order_goods","real_totalmoney")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order_goods` ADD COLUMN `real_totalmoney` decimal(11,2) DEFAULT '0.00' COMMENT '实际支付金额（减去优惠券抵扣、会员折扣、满减积分抵扣），区别于real_totalprice)';");
}

if(!pdo_fieldexists2("ddwx_shop_order", "transfer_check")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order` ADD COLUMN `transfer_check` tinyint(1) NOT NULL DEFAULT 0 COMMENT '转账审核 -1 驳回 0：待审核 1：通过';");
}
if(!pdo_fieldexists2("ddwx_admin_set", "score_from_xianxiapay")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` ADD COLUMN `score_from_xianxiapay` tinyint(1) DEFAULT '0' COMMENT '货到付款是否赠送积分 0否 1是';");
}
if(!pdo_fieldexists2("ddwx_member_fenhonglog", "send_commission")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `send_commission`  decimal(12,2) NULL DEFAULT 0.00 COMMENT '发放到佣金的数量';");
}
if(!pdo_fieldexists2("ddwx_member_fenhonglog", "send_money")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `send_money`  decimal(12,2) NULL DEFAULT 0.00 COMMENT '发放到余额的数量';");
}
if(!pdo_fieldexists2("ddwx_member_fenhonglog", "send_score")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `send_score`  decimal(12,2) NULL DEFAULT 0.00 COMMENT '发放到积分的数量';");
}
if(!pdo_fieldexists2("ddwx_member_fenhonglog", "send_fuchi")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `send_fuchi`  decimal(12,2) NULL DEFAULT 0.00 COMMENT '发放到扶持金的数量' ;");
}
if(!pdo_fieldexists2("ddwx_member_fenhonglog", "frommid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `frommid`  int(11) NULL DEFAULT 0 COMMENT '来源会员id';");
}
if(!pdo_fieldexists2("ddwx_member_fenhonglog", "levelid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `levelid`  int(11) NULL DEFAULT 0;");
}

if(!pdo_fieldexists2("ddwx_member_moneylog", "uid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_moneylog` ADD COLUMN `uid` int(11) NULL DEFAULT 0;");
}
if(!pdo_fieldexists2("ddwx_member_commissionlog", "uid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commissionlog` ADD COLUMN `uid` int(11) NULL DEFAULT 0;");
}
if(!pdo_fieldexists2("ddwx_member_scorelog", "uid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_scorelog` ADD COLUMN `uid` int(11) NULL DEFAULT 0;");
}
if(!pdo_fieldexists2("ddwx_member_fenhonglog", "send_remark")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `send_remark`  varchar (100) NULL DEFAULT '' COMMENT '发放备注';");
}
if(!pdo_fieldexists2("ddwx_member_fenhonglog", "status")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `status`  tinyint(1) NULL DEFAULT 1 COMMENT '是否发放 0未发放 1已发放 2已退回';");
    //结算老订单分红
//    \app\common\Fenhong::jiesuanAll();
}
if(!pdo_fieldexists2("ddwx_cashier", "is_use_mid_search")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_cashier` ADD COLUMN `is_use_mid_search`  tinyint(1) DEFAULT '1' COMMENT '会员ID搜索';");
}
if(!pdo_fieldexists2("ddwx_member_commissionlog", "fhid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commissionlog` ADD COLUMN `fhid`  int(11) DEFAULT 0 COMMENT '来源分红数据id';");
}
if(!pdo_fieldexists2("ddwx_admin_set_sms","code_length")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set_sms` 
    ADD COLUMN `tmpl_orderpay_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_orderfahuo_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_collagesuccess_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_tixianerror_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_checkerror_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_tuierror_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_tuisuccess_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_tixiansuccess_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_fenxiaosuccess_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `tmpl_restaurant_booking_txy` varchar(64) DEFAULT NULL,
    ADD COLUMN `code_length` tinyint(1) DEFAULT '0' COMMENT '变量长度 0:不限制 1:6个字符';");
}

if(pdo_fieldexists2("ddwx_yuyue_product","cid")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_product` MODIFY COLUMN cid VARCHAR(64);");
}
if(!pdo_fieldexists2("ddwx_shop_order", "lipin_dhcode")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order` ADD COLUMN `lipin_dhcode` varchar(60) NOT NULL DEFAULT '' COMMENT '礼品卡兑换码';");
}
if(!pdo_fieldexists2("ddwx_mingpian_set", "bgbtncolor")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_mingpian_set` ADD COLUMN `bgbtncolor` tinyint(1) NULL DEFAULT '0' COMMENT '背景|按钮颜色 0默认 1跟随系统';");
}
if(!pdo_fieldexists2("ddwx_coupon", "give_num_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_coupon` ADD COLUMN `give_num_type` tinyint(1) NULL DEFAULT '0' COMMENT '赠送数量类型,0按设置数量,1按设置数量*购买数量';");
}
if(!pdo_fieldexists2('ddwx_cashier','cashdesk_give_score_set')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_cashier`
        ADD COLUMN `cashdesk_give_score_set` tinyint(1) DEFAULT '1' COMMENT '积分赠送  1按系统设置消费送积分 2按商品独立设置送积分';");
}
if(!pdo_fieldexists2('ddwx_business_sysset','weixin_withdraw_max')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_sysset` 
        ADD COLUMN	`weixin_withdraw_max` decimal(11,2) DEFAULT '0.00' COMMENT '商户提现自动打款-微信限额',
        ADD COLUMN	`alipay_withdraw_max` decimal(11,2) DEFAULT '0.00' COMMENT '商户提现自动打款-支付宝限额';");
}
if(!pdo_fieldexists2("ddwx_maidan_order","refund_money")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_maidan_order` ADD COLUMN `refund_money`  float(10,2) NULL DEFAULT 0 AFTER `remark`;");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS  `ddwx_maidan_refund_order` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `aid` int(11) DEFAULT NULL,
      `bid` int(11) DEFAULT '0',
      `mdid` int(11) DEFAULT NULL,
      `mid` int(11) DEFAULT NULL,
      `refund_ordernum` varchar(60) DEFAULT NULL,
      `orderid` int(11) DEFAULT '0',
      `ordernum` varchar(60) DEFAULT NULL,
      `title` text,
      `product_price` float(11,2) DEFAULT '0.00',
      `createtime` int(11) DEFAULT NULL,
      `status` int(11) DEFAULT '0' COMMENT '0未支付;1已支付;2已发货,3已收货',
      `message` varchar(255) DEFAULT NULL,
      `remark` varchar(255) DEFAULT NULL,
      `payorderid` int(11) DEFAULT NULL,
      `paytypeid` int(11) DEFAULT NULL,
      `paytype` varchar(50) DEFAULT NULL,
      `paynum` varchar(60) DEFAULT NULL,
      `paytime` int(11) DEFAULT NULL,
      `refund_type` varchar(20) DEFAULT NULL COMMENT 'refund退款，return退货退款',
      `refund_reason` varchar(255) DEFAULT NULL,
      `refund_money` decimal(11,2) DEFAULT '0.00',
      `refund_status` int(1) DEFAULT '1' COMMENT '0取消 1申请退款审核中 2已同意退款 4同意待退货 3已驳回',
      `refund_time` int(11) DEFAULT NULL,
      `refund_checkremark` varchar(255) DEFAULT NULL,
      `refund_pics` text,
      `platform` varchar(255) DEFAULT 'wx',
      `uid` int(11) DEFAULT '0',
      PRIMARY KEY (`id`) USING BTREE,
      KEY `aid` (`aid`) USING BTREE,
      KEY `bid` (`bid`) USING BTREE,
      KEY `mid` (`mid`) USING BTREE,
      KEY `createtime` (`createtime`) USING BTREE,
      KEY `orderid` (`orderid`) USING BTREE,
      KEY `refund_ordernum` (`refund_ordernum`) USING BTREE,
      KEY `ordernum` (`ordernum`) USING BTREE
    ) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='买单退款记录表';");

if(!pdo_fieldexists2("ddwx_member_fenhonglog","sendtime_yj")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_fenhonglog` ADD COLUMN `sendtime_yj` int(10) DEFAULT '0' COMMENT '预计发放时间';");
}
if(!pdo_fieldexists2("ddwx_admin_set","reg_invite_code_show")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set`
ADD COLUMN `reg_invite_code_show` tinyint(1) UNSIGNED NOT NULL DEFAULT '1' COMMENT '显示邀请人邀请码 0隐藏，1显示' AFTER `reg_invite_code_type`;");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_pay_transaction` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT NULL,
  `mid` int(11) DEFAULT NULL,
  `transaction_num` varchar(100) DEFAULT NULL COMMENT '支付流水号',
  `payorderid` int(11) DEFAULT NULL,
  `orderid` int(11) DEFAULT NULL,
  `ordernum` varchar(100) DEFAULT NULL,
  `title` varchar(200) DEFAULT NULL,
  `money` decimal(11,2) DEFAULT '0.00',
  `score` int(11) DEFAULT NULL,
  `type` varchar(100) DEFAULT NULL COMMENT 'shop collage scoreshop kanjia seckill recharge maidan designerpage form',
  `createtime` int(11) DEFAULT NULL,
  `status` tinyint(1) DEFAULT '0' COMMENT '0未支付 1已支付 2已取消',
  `paynum` varchar(100) DEFAULT NULL,
  `paytypeid` tinyint(1) DEFAULT '0' COMMENT '1余额支付 2微信支付 3支付宝支付 4货到付款 5转账汇款 11百度小程序 12头条小程序',
  `paytype` varchar(200) DEFAULT NULL,
  `paytime` int(11) DEFAULT NULL,
  `paypics` text,
  `check_status` tinyint(1) DEFAULT NULL COMMENT '0待审核，1审核通过，2驳回',
  `check_remark` varchar(200) DEFAULT NULL,
  `platform` varchar(100) DEFAULT NULL,
  `issettle` tinyint(1) DEFAULT '0',
  `isbusinesspay` tinyint(1) DEFAULT '0',
  `issxpay` tinyint(1) DEFAULT '0',
  `refund_money` decimal(11,2) DEFAULT '0.00' COMMENT '退款金额',
  `refund_time` int(11) DEFAULT '0' COMMENT '退款时间',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`),
  KEY `mid` (`mid`),
  KEY `orderid` (`orderid`),
  KEY `ordernum` (`ordernum`),
  KEY `payorderid` (`payorderid`),
  KEY `transaction_num` (`transaction_num`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 COMMENT='支付流水';");

if(!pdo_fieldexists2("ddwx_coupon_record","is_api_get")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_coupon_record` ADD COLUMN `is_api_get` tinyint(1) NULL DEFAULT '0' COMMENT '是否api领取';");
}
if(!pdo_fieldexists2("ddwx_coupon_record","api_params")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_coupon_record` ADD COLUMN `api_params` varchar(120) NULL DEFAULT '' COMMENT 'api关键参数，json格式';");
}
if(!pdo_fieldexists2("ddwx_yuyue_set","show_free")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_set` ADD COLUMN `show_free` tinyint(1) NOT NULL DEFAULT '0' COMMENT '显示免费 1显示 0关闭';");
}
/*************新版商家转账功能 start********************/
if(!pdo_fieldexists2("ddwx_admin_set","wx_transfer_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` ADD COLUMN `wx_transfer_type`  tinyint(1) NULL DEFAULT 0 COMMENT '使用微信新版商家转账功能 0关闭 1开启';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_mp","wxpay_wechatpay_pem")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `wxpay_wechatpay_pem`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信支付平台证书v3使用';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_mp","transfer_scene_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `transfer_scene_id`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '商家转账场景ID(目前仅支持1005)';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_mp","transfer_scene_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `transfer_scene_type`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '转账场景报备信息-岗位类型';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_mp","transfer_scene_content")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `transfer_scene_content`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '转账场景报备信息-报酬说明';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_mp","wxpay_mchkey_v3")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `wxpay_mchkey_v3`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信支付APIv3密钥密钥';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_wx","transfer_scene_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `transfer_scene_id`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '商家转账场景ID(目前仅支持1005)';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_wx","transfer_scene_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `transfer_scene_type`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '转账场景报备信息-岗位类型';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_wx","transfer_scene_content")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `transfer_scene_content`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '转账场景报备信息-报酬说明';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_wx","wxpay_mchkey_v3")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `wxpay_mchkey_v3`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信支付APIv3密钥密钥';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_wx","wxpay_wechatpay_pem")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `wxpay_wechatpay_pem`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信支付平台证书v3使用';");
}
if(!pdo_fieldexists2("ddwx_member_withdrawlog","wx_package_info")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_withdrawlog` ADD COLUMN `wx_package_info`  text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '微信商家转账确认页package信息';");
}
if(!pdo_fieldexists2("ddwx_member_withdrawlog","wx_state")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_withdrawlog` ADD COLUMN `wx_state`  varchar(50) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信商家转账状态\r\nACCEPTED: 转账已受理\r\nPROCESSING: 转账处理中，转账结果尚未明确，如一直处于此状态，建议检查账户余额是否足够\r\nWAIT_USER_CONFIRM: 待收款用户确认，可拉起微信收款确认页面进行收款确认\r\nTRANSFERING: 转账结果尚未明确，可拉起微信收款确认页面再次重试确认收款\r\nSUCCESS: 转账成功\r\nFAIL: 转账失败\r\nCANCELING: 商户撤销请求受理成功，该笔转账正在撤销中\r\nCANCELLED: 转账撤销完成';");
}
if(!pdo_fieldexists2("ddwx_member_withdrawlog","wx_transfer_bill_no")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_withdrawlog` ADD COLUMN `wx_transfer_bill_no`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT '' COMMENT '微信转账单号，微信商家转账系统返回的唯一标识';");
}
if(!pdo_fieldexists2("ddwx_member_withdrawlog","wx_transfer_msg")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_withdrawlog` ADD COLUMN `wx_transfer_msg`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信转账错误信息';");
}

if(!pdo_fieldexists2("ddwx_member_commission_withdrawlog","wx_package_info")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commission_withdrawlog` ADD COLUMN `wx_package_info`  text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '微信商家转账确认页package信息';");
}
if(!pdo_fieldexists2("ddwx_member_commission_withdrawlog","wx_state")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commission_withdrawlog` ADD COLUMN `wx_state`  varchar(50) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信商家转账状态\r\nACCEPTED: 转账已受理\r\nPROCESSING: 转账处理中，转账结果尚未明确，如一直处于此状态，建议检查账户余额是否足够\r\nWAIT_USER_CONFIRM: 待收款用户确认，可拉起微信收款确认页面进行收款确认\r\nTRANSFERING: 转账结果尚未明确，可拉起微信收款确认页面再次重试确认收款\r\nSUCCESS: 转账成功\r\nFAIL: 转账失败\r\nCANCELING: 商户撤销请求受理成功，该笔转账正在撤销中\r\nCANCELLED: 转账撤销完成';");
}
if(!pdo_fieldexists2("ddwx_member_commission_withdrawlog","wx_transfer_bill_no")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commission_withdrawlog` ADD COLUMN `wx_transfer_bill_no`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT '' COMMENT '微信转账单号，微信商家转账系统返回的唯一标识';");
}
if(!pdo_fieldexists2("ddwx_member_commission_withdrawlog","wx_transfer_msg")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commission_withdrawlog` ADD COLUMN `wx_transfer_msg`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信转账错误信息';");
}

if(!pdo_fieldexists2("ddwx_business_withdrawlog","wx_package_info")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_withdrawlog` ADD COLUMN `wx_package_info`  text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '微信商家转账确认页package信息';");
}
if(!pdo_fieldexists2("ddwx_business_withdrawlog","wx_state")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_withdrawlog` ADD COLUMN `wx_state`  varchar(50) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信商家转账状态\r\nACCEPTED: 转账已受理\r\nPROCESSING: 转账处理中，转账结果尚未明确，如一直处于此状态，建议检查账户余额是否足够\r\nWAIT_USER_CONFIRM: 待收款用户确认，可拉起微信收款确认页面进行收款确认\r\nTRANSFERING: 转账结果尚未明确，可拉起微信收款确认页面再次重试确认收款\r\nSUCCESS: 转账成功\r\nFAIL: 转账失败\r\nCANCELING: 商户撤销请求受理成功，该笔转账正在撤销中\r\nCANCELLED: 转账撤销完成';");
}
if(!pdo_fieldexists2("ddwx_business_withdrawlog","wx_transfer_bill_no")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_withdrawlog` ADD COLUMN `wx_transfer_bill_no`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT '' COMMENT '微信转账单号，微信商家转账系统返回的唯一标识';");
}
if(!pdo_fieldexists2("ddwx_business_withdrawlog","wx_transfer_msg")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_withdrawlog` ADD COLUMN `wx_transfer_msg`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信转账错误信息';");
}
if(!pdo_fieldexists2("ddwx_business_withdrawlog","platform")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_withdrawlog` ADD COLUMN `platform`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '操作平台';");
}
if(pdo_fieldexists3('ddwx_wx_transfer_log')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_wx_transfer_log` MODIFY COLUMN `status_code`  varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '微信支付 API 返回的状态码，用于表示转账操作的状态';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_wx_transfer_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `mid` int(11) DEFAULT '0' COMMENT '会员id',
  `ordernum` varchar(255) DEFAULT NULL COMMENT '订单号',
  `money` decimal(12,2) DEFAULT NULL COMMENT '转账的金额',
  `realname` varchar(255) DEFAULT NULL COMMENT '收款人的真实姓名',
  `desc` varchar(255) DEFAULT NULL COMMENT '对此次转账操作的描述信息',
  `data_tbl` varchar(255) DEFAULT NULL COMMENT '与该转账操作相关的数据表名称',
  `data_id` int(11) DEFAULT NULL COMMENT '与该转账操作相关的数据表的行的唯一标识符',
  `status_code` varchar(50) DEFAULT NULL COMMENT '微信支付 API 返回的状态码，用于表示转账操作的状态',
  `createtime` int(11) DEFAULT NULL COMMENT '转账操作的时间戳',
  `package_info` text COMMENT '用户确认页面的信息',
  `state` varchar(255) DEFAULT NULL COMMENT '转账状态',
  `transfer_bill_no` varchar(255) DEFAULT NULL COMMENT '微信支付返回的转账单号',
  `message` text COMMENT '转账失败的原因',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='新版微信转账记录';");

if(!pdo_fieldexists2("ddwx_admin_setapp_wx","sign_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `sign_type`  tinyint(1) NULL DEFAULT 0 COMMENT '微信支付加密验签方式 0平台证书 1支付公钥';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_wx","public_key_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `public_key_id`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '支付公钥ID';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_wx","public_key_pem")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `public_key_pem`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '支付公钥文件路径';");
}

if(!pdo_fieldexists2("ddwx_admin_setapp_mp","sign_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `sign_type`  tinyint(1) NULL DEFAULT 0 COMMENT '微信支付加密验签方式 0平台证书 1支付公钥';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_mp","public_key_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `public_key_id`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '支付公钥ID';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_mp","public_key_pem")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `public_key_pem`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '支付公钥文件路径';");
}
if(!pdo_fieldexists2('ddwx_payorder','wxpay_typeid')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_payorder` ADD COLUMN `wxpay_typeid` int(11) NOT NULL DEFAULT '0' COMMENT '微信支付模式 0 普通模式1  服务商模式2  二级商户3  随行付4  汇付天下斗拱5  银盛支付6 通联支付 7 微信收款码（定制pay_wx_native_h5）8 B2b模式';");
}
//预约服务人员
if(!pdo_fieldexists2("ddwx_yuyue_worker_withdrawlog","wx_package_info")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_worker_withdrawlog` ADD COLUMN `wx_package_info`  text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '微信商家转账确认页package信息';");
}
if(!pdo_fieldexists2("ddwx_yuyue_worker_withdrawlog","wx_state")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_worker_withdrawlog` ADD COLUMN `wx_state`  varchar(50) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信商家转账状态\r\nACCEPTED: 转账已受理\r\nPROCESSING: 转账处理中，转账结果尚未明确，如一直处于此状态，建议检查账户余额是否足够\r\nWAIT_USER_CONFIRM: 待收款用户确认，可拉起微信收款确认页面进行收款确认\r\nTRANSFERING: 转账结果尚未明确，可拉起微信收款确认页面再次重试确认收款\r\nSUCCESS: 转账成功\r\nFAIL: 转账失败\r\nCANCELING: 商户撤销请求受理成功，该笔转账正在撤销中\r\nCANCELLED: 转账撤销完成';");
}
if(!pdo_fieldexists2("ddwx_yuyue_worker_withdrawlog","wx_transfer_bill_no")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_worker_withdrawlog` ADD COLUMN `wx_transfer_bill_no`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT '' COMMENT '微信转账单号，微信商家转账系统返回的唯一标识';");
}
if(!pdo_fieldexists2("ddwx_yuyue_worker_withdrawlog","wx_transfer_msg")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_worker_withdrawlog` ADD COLUMN `wx_transfer_msg`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信转账错误信息';");
}
//配送员
if(!pdo_fieldexists2("ddwx_peisong_withdrawlog","wx_package_info")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_peisong_withdrawlog` ADD COLUMN `wx_package_info`  text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '微信商家转账确认页package信息';");
}
if(!pdo_fieldexists2("ddwx_peisong_withdrawlog","wx_state")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_peisong_withdrawlog` ADD COLUMN `wx_state`  varchar(50) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信商家转账状态\r\nACCEPTED: 转账已受理\r\nPROCESSING: 转账处理中，转账结果尚未明确，如一直处于此状态，建议检查账户余额是否足够\r\nWAIT_USER_CONFIRM: 待收款用户确认，可拉起微信收款确认页面进行收款确认\r\nTRANSFERING: 转账结果尚未明确，可拉起微信收款确认页面再次重试确认收款\r\nSUCCESS: 转账成功\r\nFAIL: 转账失败\r\nCANCELING: 商户撤销请求受理成功，该笔转账正在撤销中\r\nCANCELLED: 转账撤销完成';");
}
if(!pdo_fieldexists2("ddwx_peisong_withdrawlog","wx_transfer_bill_no")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_peisong_withdrawlog` ADD COLUMN `wx_transfer_bill_no`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT '' COMMENT '微信转账单号，微信商家转账系统返回的唯一标识';");
}
if(!pdo_fieldexists2("ddwx_peisong_withdrawlog","wx_transfer_msg")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_peisong_withdrawlog` ADD COLUMN `wx_transfer_msg`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信转账错误信息';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_wx","wxpay_plate_serialno")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` ADD COLUMN `wxpay_plate_serialno`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '平台证书序列号';");
}

if(!pdo_fieldexists2("ddwx_admin_setapp_mp","wxpay_plate_serialno")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_mp` ADD COLUMN `wxpay_plate_serialno`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '平台证书序列号';");
}
//app配置
if(!pdo_fieldexists2("ddwx_admin_setapp_app","transfer_scene_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `transfer_scene_id`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '商家转账场景ID(目前仅支持1005)';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","transfer_scene_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `transfer_scene_type`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '转账场景报备信息-岗位类型';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","transfer_scene_content")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `transfer_scene_content`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '转账场景报备信息-报酬说明';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","wxpay_mchkey_v3")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `wxpay_mchkey_v3`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信支付APIv3密钥密钥';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","wxpay_wechatpay_pem")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `wxpay_wechatpay_pem`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信支付平台证书v3使用';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","sign_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `sign_type`  tinyint(1) NULL DEFAULT 0 COMMENT '微信支付加密验签方式 0平台证书 1支付公钥';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","public_key_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `public_key_id`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '支付公钥ID';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","public_key_pem")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `public_key_pem`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '支付公钥文件路径';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","wxpay_plate_serialno")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `wxpay_plate_serialno`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '平台证书序列号';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_app","wxpay_serial_no")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_app` ADD COLUMN `wxpay_serial_no`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '商户证书序列号';");
}
//提现操作之外的微信打款订单，目前有幸运拼团失败红包
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_wx_transfer_order` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `aid` int(11) DEFAULT '0',
      `mid` int(11) DEFAULT '0' COMMENT '会员id',
      `data_tbl` varchar(120) DEFAULT '' COMMENT '来源订单表',
      `orderid` int(11) DEFAULT '0' COMMENT '幸运拼团订单id',
      `ordernum` varchar(120) DEFAULT '' COMMENT '幸运拼团订单号',
      `paytype` varchar(120) DEFAULT '' COMMENT '为了兼容提现默认微信',
      `money` varchar(120) DEFAULT '0' COMMENT '打款金额',
      `status` int(10) DEFAULT '0' COMMENT '状态 0未打款 1处理中等待确认 2打款失败 3打款成功',
      `createtime` int(11) DEFAULT NULL,
      `wx_package_info` varchar(255) DEFAULT NULL COMMENT '微信商家转账确认页package信息',
      `wx_state` varchar(255) DEFAULT NULL COMMENT '微信商家转账状态',
      `wx_transfer_bill_no` varchar(255) DEFAULT NULL COMMENT '微信转账单号，微信商家转账系统返回的唯一标识',
      `platform` varchar(255) DEFAULT NULL,
      `wx_transfer_msg` varchar(255) DEFAULT NULL COMMENT '微信转账错误信息',
      `remark` varchar(255) DEFAULT '' COMMENT '备注',
      PRIMARY KEY (`id`),
      KEY `orderid` (`orderid`),
      KEY `data_tbl` (`data_tbl`),
      KEY `mid` (`mid`)
    ) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='提现操作之外的新版微信打款订单';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS  `ddwx_wx_transfer_auth` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `aid` int(11) DEFAULT NULL,
      `mid` int(11) DEFAULT '0' COMMENT '会员id',
      `mchid` varchar(20) DEFAULT '' COMMENT '微信支付商户id',
      `appid` varchar(20) DEFAULT '' COMMENT '微信支付appid',
      `out_authorization_no` varchar(50) DEFAULT '' COMMENT '授权单号',
      `platform` varchar(20) DEFAULT '' COMMENT '平台',
      `state` varchar(50) DEFAULT '' COMMENT '状态 WAIT_USER_CONFIRM未确认 TAKING_EFFECT已确认 CLOSED已拒绝',
      `createtime` int(11) DEFAULT '0' COMMENT '创建时间',
      `authorization_id` varchar(100) DEFAULT NULL COMMENT '微信免确认收款授权单号',
      `authorize_time` int(11) DEFAULT NULL,
      `close_info` text,
      PRIMARY KEY (`id`),
      KEY `mid` (`mid`),
      KEY `out_authorization_no` (`out_authorization_no`),
      KEY `state` (`state`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='微信转账免确认授权记录';");
/*************新版商家转账功能 end********************/

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_wechat_send_tmpl_data` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0',
  `bid` int(11) NOT NULL DEFAULT '0',
  `mid` int(11) NOT NULL DEFAULT '0',
  `tmpl_name` varchar(30) NOT NULL DEFAULT '' COMMENT '模版名称',
  `tmpl_content` text COMMENT '发送内容 存json',
  `m_url` varchar(60) NOT NULL DEFAULT '' COMMENT '跳转链接',
  `mdid` int(11) NOT NULL DEFAULT '0',
  `tmpl_content_new` text,
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0未发送 1已发送',
  `type` varchar(20) DEFAULT NULL COMMENT '类型：sendhttmpl，sendtmpl，sendhtwxtmpl 等..',
  `createtime` int(11) DEFAULT NULL,
  `updatetime` int(11) DEFAULT NULL COMMENT '发送时间',
  PRIMARY KEY (`id`),
  KEY `status` (`status`,`type`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 COMMENT='微信模版消息统一发放数据表';");

if(pdo_fieldexists2("ddwx_wechat_send_tmpl_data","tmpl_content_a")) {
    \think\facade\Db::execute("ALTER TABLE ddwx_wechat_send_tmpl_data CHANGE COLUMN tmpl_content_a tmpl_content text;");
}
if(pdo_fieldexists2("ddwx_wechat_send_tmpl_data","tmpl_content_b")) {
    \think\facade\Db::execute("ALTER TABLE ddwx_wechat_send_tmpl_data CHANGE COLUMN tmpl_content_b tmpl_content_new text;");
}
if(!pdo_fieldexists2("ddwx_sxpay_fenzhang","ledger_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_sxpay_fenzhang` ADD COLUMN `ledger_type` tinyint(1) UNSIGNED NULL DEFAULT 1 COMMENT '分账方式：1同步，2异步';");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_sxpay_paylog` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `ordernum` varchar(60) DEFAULT NULL COMMENT '订单号',
  `tablename` varchar(60) DEFAULT NULL,
  `uuid` varchar(60) DEFAULT NULL COMMENT '天阙平台订单号',
  `mno` varchar(100) DEFAULT NULL COMMENT '商户编号',
  `ordNo` varchar(100) DEFAULT NULL COMMENT '商户订单号',
  `amt` varchar(100) DEFAULT NULL COMMENT '订单总金额(元)',
  `payType` varchar(30) DEFAULT NULL COMMENT '支付渠道',
  `payWay` varchar(30) DEFAULT NULL COMMENT '支付方式',
  `fenzhang_jsondata` text,
  `transaction_id` varchar(60) DEFAULT NULL COMMENT '微信交易号',
  `notify_data` text,
  `createtime` int(11) DEFAULT NULL,
  `status` tinyint(1) DEFAULT '0',
  `fz_uuid` varchar(60) DEFAULT NULL COMMENT '分账订单号',
  `fz_status` varchar(20) NULL DEFAULT '' COMMENT '分账结果：00 分账成功,01 分账失败,05 分账中',
  `fz_msg` varchar(60),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8;");

if(pdo_fieldexists2("ddwx_sxpay_paylog","fz_status")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_sxpay_paylog` MODIFY COLUMN `fz_status` varchar(20) NULL DEFAULT '' COMMENT '分账结果：00 分账成功,01 分账失败,05 分账中';");
}
if(!pdo_fieldexists2("ddwx_sxpay_paylog","fz_uuid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_sxpay_paylog` ADD COLUMN `fz_uuid` varchar(60) DEFAULT NULL COMMENT '分账订单号';");
}
if(!pdo_fieldexists2("ddwx_restaurant_shop_order_goods","remark")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_restaurant_shop_order_goods` 
            ADD COLUMN `remark` varchar(100) DEFAULT NULL COMMENT '备注';");
}
if(!pdo_fieldexists2("ddwx_admin_setapp_alipay","pay_mode")){
	\think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_alipay` 
		ADD `pay_mode` tinyint(1) DEFAULT 1 COMMENT '支付模式 1:普通支付 2:直付通支付',
		ADD `msid` varchar(20) DEFAULT NULL COMMENT '直付通二级商户id';");
}
if(!pdo_fieldexists2("ddwx_miandan_order","shop_detail_list")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_miandan_order` ADD COLUMN `shop_detail_list` text NULL AFTER `shop_goods_count`,
 ADD COLUMN `createtime` int(11) NULL;");
}
if(!pdo_fieldexists2("ddwx_member_commission_record","levelid")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commission_record` ADD COLUMN `levelid` int(11) DEFAULT NULL COMMENT '等级ID';");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_miandan_set` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT '0',
  `status` tinyint(1) DEFAULT NULL COMMENT '物流助手面单开关，1开启，0关闭，null使用admin_set.miandanst设置',
  `query_status` tinyint(1) DEFAULT NULL COMMENT '优先使用物流助手查询物流，1开启，0关闭，null使用admin_set.miandan_wx设置',
  `print_type` tinyint(1) DEFAULT '0' COMMENT '打印面单类型，1：一联单，0：二联单',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='物流助手电子面单设置';");

if(!pdo_fieldexists2("ddwx_yuyue_product","gettj")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_product`
         ADD COLUMN `gettj` varchar(100) DEFAULT '-1' COMMENT '购买等级限制',
         ADD COLUMN `gettjurl` varchar(100) DEFAULT NULL COMMENT '无权限跳转链接',
	     ADD COLUMN `gettjtip` varchar(100) DEFAULT NULL COMMENT '无权限提示';");
}
if (!pdo_fieldexists2("ddwx_freight", "select_address_status")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_freight` ADD COLUMN  `select_address_status` tinyint(1) DEFAULT '0' COMMENT '选择收货地址1开启0关闭';");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_payorder_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ordernum` varchar(60) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ordernum` (`ordernum`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='支付回调记录';");

if (pdo_fieldexists2("ddwx_luntan_pinglun", "content")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_luntan_pinglun` MODIFY COLUMN `content` TEXT NULL;");
}
if (pdo_fieldexists2("ddwx_luntan_pinglun_reply", "content")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_luntan_pinglun_reply` MODIFY COLUMN `content` TEXT NULL;");
}
if (!pdo_fieldexists2("ddwx_business_sysset", "platform_fee_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_sysset` ADD COLUMN `platform_fee_type` tinyint(1) DEFAULT '0' COMMENT '商家返款平台费率计算 0后计算1先计算';");
}
if (!pdo_fieldexists2("ddwx_kecheng_list", "showtj")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kecheng_list` ADD COLUMN `showtj` varchar(100) DEFAULT '-1' COMMENT '显示等级';");
}

if (!pdo_fieldexists2("ddwx_admin_upload", "remote_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_upload` ADD COLUMN `remote_type` varchar(20) NULL COMMENT '附件类型，aliyun,qiniu,tencent,local';");
}
if (!pdo_fieldexists2("ddwx_wx_tmplset", "tmpl_orderpay")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wx_tmplset` ADD COLUMN `tmpl_orderpay` varchar(200) DEFAULT NULL COMMENT '支付成功通知';");
}
if (!pdo_fieldexists2("ddwx_member_level", "apply_level_range")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_level` ADD COLUMN `apply_level_range` tinyint(1) NULL DEFAULT '1' COMMENT '申请等级：1所有等级，2小于等于推荐人等级，3小于推荐人等级' AFTER `apply_paymoney`;");
}
if (pdo_fieldexists2("ddwx_shop_comment", "content_pic")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_comment` MODIFY COLUMN `content_pic` text NULL;");
}
if (pdo_fieldexists2("ddwx_business_comment", "content_pic")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business_comment` MODIFY COLUMN `content_pic` text NULL;");
}
if (!pdo_fieldexists2("ddwx_form_order", "parent1")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_form_order` 
        ADD COLUMN `parent1` int(11) DEFAULT NULL,
        ADD COLUMN `parent2` int(11) DEFAULT NULL,
        ADD COLUMN `parent1commission` decimal(11,2) DEFAULT '0.00',
        ADD COLUMN `parent2commission` decimal(11,2) DEFAULT '0.00',
        ADD COLUMN `is_send_commission` tinyint(1) DEFAULT '0' COMMENT '是否发放分销佣金';");
}
if(pdo_fieldexists2("ddwx_member_level","up_proid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_level`
        MODIFY COLUMN `up_proid` text COMMENT '';");
}
if(pdo_fieldexists3('ddwx_mendian_withdrawlog')) {
    if (!pdo_fieldexists2("ddwx_mendian_withdrawlog", "wx_package_info")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_mendian_withdrawlog` ADD COLUMN `wx_package_info`  text CHARACTER SET utf8 COLLATE utf8_general_ci NULL COMMENT '微信商家转账确认页package信息';");
    }
    if (!pdo_fieldexists2("ddwx_mendian_withdrawlog", "wx_state")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_mendian_withdrawlog` ADD COLUMN `wx_state`  varchar(50) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信商家转账状态\r\nACCEPTED: 转账已受理\r\nPROCESSING: 转账处理中，转账结果尚未明确，如一直处于此状态，建议检查账户余额是否足够\r\nWAIT_USER_CONFIRM: 待收款用户确认，可拉起微信收款确认页面进行收款确认\r\nTRANSFERING: 转账结果尚未明确，可拉起微信收款确认页面再次重试确认收款\r\nSUCCESS: 转账成功\r\nFAIL: 转账失败\r\nCANCELING: 商户撤销请求受理成功，该笔转账正在撤销中\r\nCANCELLED: 转账撤销完成';");
    }
    if (!pdo_fieldexists2("ddwx_mendian_withdrawlog", "wx_transfer_bill_no")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_mendian_withdrawlog` ADD COLUMN `wx_transfer_bill_no`  varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT '' COMMENT '微信转账单号，微信商家转账系统返回的唯一标识';");
    }
    if (!pdo_fieldexists2("ddwx_mendian_withdrawlog", "wx_transfer_msg")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_mendian_withdrawlog` ADD COLUMN `wx_transfer_msg`  varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT '微信转账错误信息';");
    }
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_shortcut_menu` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL,
  `bid` int(11) NOT NULL,
  `uid` int(11) NOT NULL,
  `menus` text NULL,
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`),
  KEY `uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='快捷菜单表';");

if (!pdo_fieldexists2("ddwx_admin_wxicp", "subject_other_materials")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_wxicp` 
        ADD COLUMN `subject_other_materials` varchar(255) NULL COMMENT '主体其他附件' AFTER `applets_other_materials_media_id`,
        ADD COLUMN `subject_other_materials_media_id` varchar(100) NULL AFTER `subject_other_materials`;");
}
if (!pdo_fieldexists2("ddwx_mp_tmplset_new", "tmpl_yuyue_jiedan")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_mp_tmplset_new` 
        ADD COLUMN `tmpl_yuyue_jiedan` varchar(64) DEFAULT NULL COMMENT '预约接单提醒';");
}
if (!pdo_fieldexists2("ddwx_yuyue_set", "finish_confirm")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_set` 
        ADD COLUMN `finish_confirm` tinyint(1) DEFAULT '0' COMMENT '服务完成确认：1开启，0关闭',
        ADD COLUMN `confirm_type` tinyint(1) DEFAULT '1' COMMENT '确认方式：1会员确认，2商家确认',
        ADD COLUMN `autoconfirm` int(11) DEFAULT '1' COMMENT '自动确认天数';");
}
if(!pdo_fieldexists2("ddwx_yuyue_order", "isticheng")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_order` 
        ADD COLUMN `isticheng` tinyint(1) DEFAULT '0' COMMENT '是否服务提成：1是，0否';");
}
if(!pdo_fieldexists2("ddwx_cashback_member", "ogid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_cashback_member` 
        ADD COLUMN `ogid` int(11) DEFAULT '0';");
}
if(!pdo_fieldexists2("ddwx_cashback", "shuoming")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_cashback` 
        ADD COLUMN `shuoming` text NULL COMMENT '说明';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_order_collect_reward` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT 0,
  `start_time` int(11) DEFAULT 0 COMMENT '开始时间',
  `end_time` int(11) DEFAULT 0 COMMENT '结束时间',
  `reward_type` tinyint(1) DEFAULT 0 COMMENT '奖励类型：1 积分 2优惠券 3余额 4佣金',
  `score` int(11) DEFAULT 0 COMMENT '奖励积分',
  `coupon_id` int(11) DEFAULT 0 COMMENT '优惠券id',
  `money` decimal(11,2) DEFAULT '0.00' COMMENT '奖励余额',
  `commission` decimal(11,2) DEFAULT '0.00' COMMENT '奖励佣金',
  `order_type` varchar(100) DEFAULT '' COMMENT '订单范围',
  `platform`  varchar(50) DEFAULT '' COMMENT '使用平台',
  `gettj` varchar(255) DEFAULT '-1' COMMENT '参与条件 -1不限制',
  `min_order_amount` decimal(11,2) DEFAULT '0.00' COMMENT '单笔订单满额门槛',
  `max_daily_return` int(11) DEFAULT 0 COMMENT '每账号每日最多返单数',
  `max_month_return` int(11) DEFAULT 0 COMMENT '每账号每月最多返单数',
  `prompt` varchar(255) DEFAULT '' COMMENT '引导话术',
  `bgcolor` varchar(50) DEFAULT '#EF9B39' COMMENT '背景颜色',
  `fontcolor` varchar(50) DEFAULT '' COMMENT '字体颜色',
  `status` tinyint(1) DEFAULT 0 COMMENT '状态：0关闭 1开启',
  `createtime` int(11) DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='订单确认收货奖励';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_order_collect_reward_record` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT 0,
  `mid` int(11) DEFAULT NULL,
  `orderid` int(11) DEFAULT 0 COMMENT '订单id',
  `ordernum` varchar(60) DEFAULT NULL COMMENT '订单号',
  `ordertype` varchar(20) DEFAULT '' COMMENT '订单类型',
  `reward_type` tinyint(1) DEFAULT 0 COMMENT '奖励类型：1 积分 2优惠券 3余额 4佣金',
  `reward` decimal(11,2) DEFAULT '0.00' COMMENT '奖励',
  `ordertime` int(11) DEFAULT NULL COMMENT '订单时间',
  `createtime` int(11) DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `mid` (`mid`),
  KEY `orderid` (`orderid`),
  UNIQUE KEY `ordertype` (`ordertype`, `orderid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='订单确认收货奖励记录';");
//定制短信通道
if(!pdo_fieldexists2('ddwx_admin_set_sms','tmpl_send_coupon_st')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set_sms` 
        ADD COLUMN `tmpl_send_coupon_st` tinyint(1) DEFAULT '1' COMMENT '发放优惠券通知开关',
        ADD COLUMN `tmpl_send_coupon`  varchar(64) DEFAULT NULL COMMENT '发放优惠券通知', 
        ADD COLUMN `tmpl_coupon_expired_st` tinyint(1) DEFAULT '1' COMMENT '优惠券快过期通知开关',
        ADD COLUMN `tmpl_coupon_expired`  varchar(64) DEFAULT NULL COMMENT '优惠券快过期通知通知',
        ADD COLUMN `tmpl_admin_operate_money_st` tinyint(1) DEFAULT '1' COMMENT '后台操作余额变更开关',
        ADD COLUMN `tmpl_admin_operate_money`  varchar(64) DEFAULT NULL COMMENT '后台操作余额变更',
        ADD COLUMN `tmpl_admin_recharge_money_st` tinyint(1) DEFAULT '1' COMMENT '余额充值通知开关',
        ADD COLUMN `tmpl_admin_recharge_money`  varchar(64) DEFAULT NULL COMMENT '余额充值通知',
        ADD COLUMN `tmpl_member_uplevel_st` tinyint(1) DEFAULT '1' COMMENT '后台操作余额变更开关',
        ADD COLUMN `tmpl_member_uplevel`  varchar(64) DEFAULT NULL COMMENT '后台操作余额变更',   
        ADD COLUMN `tmpl_member_uplevel_expired_st` tinyint(1) DEFAULT '1' COMMENT '后台操作余额变更开关',
        ADD COLUMN `tmpl_member_uplevel_expired`  varchar(64) DEFAULT NULL COMMENT '后台操作余额变更';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ewaybill_set` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT 0,
  `account_id` varchar(30) DEFAULT NULL COMMENT '用户ID',
  `account_secret` varchar(60) DEFAULT NULL COMMENT 'appkey',
  `print_remarks` tinyint(1) DEFAULT '1' COMMENT '打印备注',
  `print_shop` tinyint(1) DEFAULT '1' COMMENT '打印商品',
  `print_shop_content` varchar(255) DEFAULT NULL COMMENT '打印内容',
  `createtime` int(11) DEFAULT NULL COMMENT '创建时间',
  `status` tinyint(1) DEFAULT '0' COMMENT '状态：0关闭 1开启',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='电子面单设置';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ewaybill_express_account` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT 0,
  `express` varchar(20) DEFAULT NULL COMMENT '快递公司',
  `express_code` varchar(10) DEFAULT NULL COMMENT '快递公司',
  `customer_name` varchar(100) DEFAULT NULL COMMENT '客户编码',
  `customer_pwd` varchar(100) DEFAULT NULL COMMENT '客户密码',
  `month_code` varchar(100) DEFAULT NULL,
  `send_site` varchar(100) DEFAULT NULL,
  `send_staff` varchar(100) DEFAULT NULL,
  `paytype` tinyint(1) DEFAULT NULL COMMENT '运费支付方式 1：现结 2：到付 3：月结',
  `createtime` int(11) DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`),
  KEY `express_code` (`express_code`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='绑定快递账号';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ewaybill_order` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT 0,
  `mid` int(11) DEFAULT NULL,
  `orderid` int(11) DEFAULT NULL,
  `ordertype` varchar(255) DEFAULT NULL,
  `ordernum` varchar(100) DEFAULT NULL,
  `order_code` varchar(100) DEFAULT NULL COMMENT '订单编号',
  `express_id` int(11) DEFAULT NULL COMMENT '快递公司',
  `shipper_code` varchar(20) DEFAULT NULL COMMENT '快递公司编码',
  `customer_name` varchar(100) DEFAULT NULL COMMENT '客户编码',
  `customer_pwd` varchar(100) DEFAULT NULL COMMENT '客户密码',
  `send_site` varchar(100) DEFAULT NULL,
  `send_staff` varchar(100) DEFAULT NULL,
  `month_code` varchar(100) DEFAULT NULL,
  `pay_type` tinyint(1) DEFAULT NULL COMMENT '运费支付方式 1：现结 2：到付 3：月结',
  `exp_type` int(11) DEFAULT NULL COMMENT '快递公司类型',
  `expect_start_time` int(11) DEFAULT NULL COMMENT '上门揽件开始时间',
  `expect_end_time` int(11) DEFAULT NULL COMMENT '上门揽件结束时间',
  `is_notice` int(11) DEFAULT 0 COMMENT '是否通知快递员上门揽件 1:通知 0:不通知',
  `quantity` int(11) DEFAULT NULL COMMENT '包裹数量',
  `weight` double DEFAULT NULL COMMENT '包裹重量',
  `volume` double DEFAULT NULL COMMENT '包裹体积',
  `insure` tinyint(1) DEFAULT 0 COMMENT '是否保价 1:是 0:否',
  `insure_value` decimal(11,2) DEFAULT '0.00' COMMENT '保价金额',
  `remark` varchar(255) DEFAULT NULL COMMENT '备注',
  `receiver_name` varchar(30) DEFAULT NULL COMMENT '收件人姓名',
  `receiver_mobile` varchar(20) DEFAULT NULL COMMENT '收件人手机号',
  `receiver_province` varchar(60) DEFAULT NULL COMMENT '收件人省份',
  `receiver_city` varchar(60) DEFAULT NULL COMMENT '收件人城市',
  `receiver_area` varchar(60) DEFAULT NULL COMMENT '收件人区县',
  `receiver_address` varchar(255) DEFAULT NULL COMMENT '收件人详细地址',
  `receiver_tel` varchar(20) DEFAULT NULL COMMENT '收件人座机号码',
  `receiver_company` varchar(255) DEFAULT NULL COMMENT '收件人公司名称',
  `receiver_post_code` varchar(20) DEFAULT NULL COMMENT '收件人邮政编码',
  `sender_name` varchar(30) DEFAULT NULL COMMENT '发件人姓名',
  `sender_mobile` varchar(20) DEFAULT NULL COMMENT '发件人手机号',
  `sender_province` varchar(60) DEFAULT NULL COMMENT '发件人省份',
  `sender_city` varchar(60) DEFAULT NULL COMMENT '发件人城市',
  `sender_area` varchar(60) DEFAULT NULL COMMENT '发件人区县',
  `sender_address` varchar(255) DEFAULT NULL COMMENT '发件人详细地址',
  `sender_tel` varchar(20) DEFAULT NULL COMMENT '发件人座机号码',
  `sender_company` varchar(255) DEFAULT NULL COMMENT '发件人公司名称',
  `sender_post_code` varchar(20) DEFAULT NULL COMMENT '发件人邮政编码',
  `waybill` text COMMENT '电子面单HTML数据',
  `goods_detail` text COMMENT '商品信息',
  `subwaybill` text COMMENT '子单HTML数据',
  `sub_express_no` varchar(255) DEFAULT NULL COMMENT '子单快递单号',
  `express_com` varchar(60) DEFAULT NULL COMMENT '快递公司',
  `express_no` varchar(255) DEFAULT NULL COMMENT '快递单号',
  `status` tinyint(1) DEFAULT '0',
  `createtime` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`) USING BTREE,
  KEY `bid` (`bid`) USING BTREE,
  KEY `mid` (`mid`) USING BTREE,
  KEY `orderid` (`orderid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='电子面单记录';");

if(!pdo_fieldexists2("ddwx_ewaybill_express_account","param1")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_ewaybill_express_account` 
        ADD COLUMN `param1` varchar(100) DEFAULT NULL,
        ADD COLUMN `param2` varchar(100) DEFAULT NULL,
        ADD COLUMN `param3` varchar(100) DEFAULT NULL,
        ADD COLUMN `param4` varchar(100) DEFAULT NULL,
        ADD COLUMN `param5` varchar(100) DEFAULT NULL;");
}
if(!pdo_fieldexists2("ddwx_ewaybill_order","warm_layer")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_ewaybill_order` 
        ADD COLUMN `warm_layer` varchar(10) DEFAULT NULL COMMENT '温层';");
}

if(pdo_fieldexists2("ddwx_shop_order","express_ogids")) {
	\think\facade\Db::execute("ALTER TABLE `ddwx_shop_order` MODIFY COLUMN `express_ogids` text NULL;");
}

//微信代认证start
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_wx_proxyverify` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `aid` int(11) NULL DEFAULT NULL,
    `authorizer_appid` varchar(50)  NULL DEFAULT NULL COMMENT '已授权账号的 appid',
    `customer_type` tinyint(2) NULL DEFAULT 0 COMMENT '企业为1，个体工商户 为12，个人是15',
    `company_name` varchar(100)  NULL DEFAULT NULL COMMENT '企业名称',
    `company_pic` varchar(255)  NULL DEFAULT NULL COMMENT '营业执照照片',
    `company_license_number` varchar(100)  NULL DEFAULT NULL COMMENT '统一社会信用代码',
    `company_address` varchar(255)  NULL DEFAULT NULL COMMENT '企业地址',
    `company_tel` varchar(50)  NULL DEFAULT '' COMMENT '企业联系电话',
    `contact_name` varchar(100)  NULL DEFAULT NULL COMMENT '认证联系人姓名',
    `contact_email` varchar(100)  NULL DEFAULT NULL COMMENT '认证联系人邮箱',
    `contact_mobile` varchar(30)  NULL DEFAULT NULL COMMENT '认证联系人手机号',
    `invoice_type` tinyint(1) NULL DEFAULT 1 COMMENT '发票类型 1: 不开发票 2: 电子发票 3: ~~增值税专票~~（2024年4月3日起废弃） 4: 增值税专票（数电类型）',
    `electronic_id` varchar(50)  NULL DEFAULT '' COMMENT '2: 电子发票 纳税识别号（15位、17、18或20位）',
    `electronic_desc` varchar(255)  NULL DEFAULT NULL COMMENT '2: 电子发票 备注',
    `vat_enterprise_phone` varchar(50)  NULL DEFAULT NULL COMMENT '4: 增值税专票 企业电话',
    `vat_id` varchar(50)  NULL DEFAULT '' COMMENT '4: 增值税专票  纳税识别号（15位、17、18或20位）',
    `vat_enterprise_address` varchar(255)  NULL DEFAULT NULL COMMENT '4: 增值税专票 企业地址',
    `vat_desc` varchar(255)  NULL DEFAULT NULL COMMENT '4: 增值税专票 备注',
    `vat_bank_name` varchar(50)  NULL DEFAULT '' COMMENT '4: 增值税专票 企业开户银行',
    `vat_bank_account` varchar(50)  NULL DEFAULT NULL COMMENT '4: 增值税专票 企业银行账号',
    `qualification` varchar(255)  NULL DEFAULT NULL COMMENT '主体材料（暂没有用到）',
    `qualification_other` text  NULL COMMENT '主体材料其他材料',
    `account_name` varchar(100)  NULL DEFAULT '' COMMENT '小程序账号名称',
    `account_name_type` tinyint(1) NULL DEFAULT 0 COMMENT '小程序账号名称命名类型 1：基于自选词汇命名 2：基于商标命名',
    `account_supplemental` text  NULL COMMENT '名称命中关键词-补充材料',
    `pay_type` tinyint(1) NULL DEFAULT 1 COMMENT '支付方式 1：消耗服务商预购包 2：小程序开发者自行支付',
    `third_party_phone` varchar(50)  NULL DEFAULT '' COMMENT '第三方联系电话',
    `taskid` varchar(50)  NULL DEFAULT '' COMMENT '认证任务id，打回重审调用reauth时为必填',
    `errmsg` text  NULL COMMENT '错误信息',
    `task_status` tinyint(1) NULL DEFAULT -1 COMMENT '任务状态',
    `apply_status` tinyint(1) NULL DEFAULT -1 COMMENT '申请状态',
    `auth_url` text  NULL COMMENT '小程序管理员授权链接',
    `auth_url_img` text  NULL COMMENT '小程序管理员授权链接图片',
    `createtime` int(11) NULL DEFAULT 0,
    `updatetime` int(11) NULL DEFAULT 0,
    `service_appid` varchar(100)  NULL DEFAULT NULL COMMENT '服务市场appid',
    `orderid` varchar(50) NULL DEFAULT '0' COMMENT '小程序后台展示的认证订单号',
    `appid` varchar(50)  NULL DEFAULT NULL COMMENT '小程序appid',
    `refill_reason` varchar(255)  NULL DEFAULT NULL COMMENT '当审核单被打回重填(apply_status=3)时有效',
    `fail_reason` varchar(255)  NULL DEFAULT NULL COMMENT '审核最终失败的原因(apply_status=5)时有效',
    `service_money` decimal(12, 2) NULL DEFAULT 0.00 COMMENT '服务费',
    `auth_identification` varchar(255)  NULL DEFAULT NULL COMMENT '个人认证的身份',
    `auth_ident_material` text  NULL COMMENT '身份证明材料',
    `remark` varchar(255)  NULL DEFAULT NULL,
    PRIMARY KEY (`id`) USING BTREE,
    INDEX `aid`(`aid`) USING BTREE,
    INDEX `authorizer_appid`(`authorizer_appid`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='微信代认证-订单列表';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_wx_proxyverify_set` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `aid` int(11) NULL DEFAULT NULL,
    `status` tinyint(1) NULL DEFAULT 0 COMMENT '状态 0：关闭 1开启',
    `quota` decimal(12, 2) NULL DEFAULT 0.00 COMMENT '代缴额度',
    `used` int(11) NULL DEFAULT 0 COMMENT '企业当前可用代缴次数 已使用',
    `all` int(11) NULL DEFAULT 0 COMMENT '企业当前可用代缴次数 总量',
    `num` int(11) NULL DEFAULT 0 COMMENT '企业当前可用代缴次数 剩余',
    `used2` int(11) NULL DEFAULT 0 COMMENT '个体工商户当前可用代缴次数 已使用',
    `all2` int(11) NULL DEFAULT 0 COMMENT '个体工商户当前可用代缴次数 总量',
    `num2` int(11) NULL DEFAULT 0 COMMENT '个体工商户当前可用代缴次数 剩余',
    `used3` int(11) NULL DEFAULT 0 COMMENT '个人当前可用代缴次数 已使用',
    `all3` int(11) NULL DEFAULT 0 COMMENT '个人当前可用代缴次数 总量',
    `num3` int(11) NULL DEFAULT 0 COMMENT '个人当前可用代缴次数 剩余',
    `updatetime` int(11) NULL DEFAULT 0,
    `createtime` int(11) NULL DEFAULT 0,
    `service_appid` varchar(100)  NULL DEFAULT NULL COMMENT '服务市场appid',
    `third_party_phone` varchar(100)  NULL DEFAULT NULL COMMENT '第三方联系电话',
    PRIMARY KEY (`id`) USING BTREE,
    INDEX `aid`(`aid`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='微信代认证-设置表';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_wx_proxyverify_authorizer` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `aid` int(11) NULL DEFAULT NULL,
    `authorizer_appid` varchar(50)  NULL DEFAULT '' COMMENT '已授权账号的 appid',
    `refresh_token` varchar(255)  NULL DEFAULT NULL COMMENT '刷新令牌authorizer_refresh_token',
    `auth_time` int(11) NULL DEFAULT 0 COMMENT '授权的时间',
    `nick_name` varchar(255)  NULL DEFAULT NULL COMMENT '昵称',
    `head_img` varchar(255)  NULL DEFAULT NULL,
    `service_type_info` text  NULL COMMENT '公众号/小程序类型',
    `service_type_id` int(11) NULL DEFAULT 0 COMMENT '公众号/小程序类型 id',
    `service_type_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT '0' COMMENT '公众号/小程序类型 name',
    `verify_type_info` text  NULL COMMENT '公众号/小程序认证类型',
    `verify_type_id` int(11) NULL DEFAULT 0 COMMENT '公众号/小程序类型 id',
    `verify_type_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT '0' COMMENT '公众号/小程序类型 name',
    `user_name` varchar(255)  NULL DEFAULT NULL COMMENT '原始 ID',
    `alias` varchar(255)  NULL DEFAULT NULL COMMENT '公众号所设置的微信号，可能为空',
    `qrcode_url` varchar(255)  NULL DEFAULT NULL COMMENT '二维码图片的 URL',
    `business_info` text  NULL COMMENT '用以了解功能的开通状况',
    `principal_name` varchar(255)  NULL DEFAULT NULL COMMENT '主体名称',
    `signature` varchar(255)  NULL DEFAULT NULL COMMENT '小程序账号介绍',
    `MiniProgramInfo` text  NULL COMMENT '小程序配置信息，可根据这个字段判断是否为小程序类型授权',
    `register_type` int(11) NULL DEFAULT 0 COMMENT '小程序注册方式',
    `account_status` int(11) NULL DEFAULT NULL COMMENT '账号状态，该字段小程序也返回',
    `basic_config` text  NULL COMMENT '基础配置信息',
    `channels_info` text  NULL COMMENT '视频号账号类型；如果该授权账号为视频号则返回该字段',
    `store_info` text  NULL COMMENT '小店账号类型；如果该授权账号为小店则返回该字段',
    `talent_info` text  NULL COMMENT '带货助手账号类型；如果该授权账号为带货助手则返回该字段',
    `supplier_info` text  NULL COMMENT '供货商账号类型；如果该授权账号为供货商则返回该字段',
    `func_info` text  NULL COMMENT '授权给第三方平台的权限集id列表',
    `createtime` int(11) NULL DEFAULT 0,
    `updatetime` int(11) NULL DEFAULT 0,
    `verify_status` tinyint(1) NULL DEFAULT 0 COMMENT '认证状态',
    `benan_status` tinyint(1) NULL DEFAULT 0 COMMENT '备案状态',
    `remark` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '备注',
    PRIMARY KEY (`id`) USING BTREE,
    INDEX `aid`(`aid`) USING BTREE,
    INDEX `authorizer_appid`(`authorizer_appid`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='微信代认证-小程序列表';");

if(!pdo_fieldexists2("ddwx_admin","wx_proxyverify")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin` 
        ADD COLUMN `wx_proxyverify` tinyint(1) NULL DEFAULT 0 COMMENT '微信认证 0：跟随系统 1：服务商额度+自费 2：服务商额度 -1关闭';;");
}
if(!pdo_fieldexists2("ddwx_admin","wx_proxyverify_wxnum")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin` ADD COLUMN `wx_proxyverify_wxnum` int(11) NULL DEFAULT 0 COMMENT '微信认证 企业认证额度';");
}
if(!pdo_fieldexists2("ddwx_admin","wx_proxyverify_wxnum2")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin` ADD COLUMN `wx_proxyverify_wxnum2` int(11) NULL DEFAULT 0 COMMENT '微信认证 个体工商户认证额度';");
}
if(!pdo_fieldexists2("ddwx_admin","wx_proxyverify_wxnum3")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin` ADD COLUMN `wx_proxyverify_wxnum3` int(11) NULL DEFAULT 0 COMMENT '微信认证 个人认证额度';");
}
if(pdo_fieldexists2("ddwx_wx_proxyverify","orderid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wx_proxyverify` MODIFY COLUMN `orderid` varchar(50) NULL DEFAULT '0' COMMENT '小程序后台展示的认证订单号';");
}
//微信代认证end
if(!pdo_fieldexists2("ddwx_admin", "close_tip")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin` ADD COLUMN `close_tip` varchar(255) DEFAULT NULL COMMENT '关闭文字提示';");
}
if(!pdo_fieldexists2('ddwx_admin_set','status')) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` 
        ADD COLUMN `status` tinyint(1) NULL DEFAULT 1 COMMENT '状态 0：关闭 1：开启',
        ADD COLUMN `close_platform` varchar(100) DEFAULT NULL COMMENT '1：手机会员端 2：手机管理端 3：PC管理端',
        ADD COLUMN `close_tip`  varchar(255) DEFAULT NULL COMMENT '关闭文字提示';");
}
if(!pdo_fieldexists2("ddwx_admin_upload","other_param")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_upload` ADD COLUMN `other_param` varchar(255) DEFAULT NULL;");
}
if(!pdo_fieldexists2("ddwx_admin_wxalog","speedupaudit")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_wxalog` 
        ADD COLUMN `speedupaudit` tinyint(1) NULL DEFAULT 0 COMMENT '加急操作 0：未加急 1：已加急',
        ADD COLUMN `speedupaudit_time` int(11) NULL COMMENT '加急操作时间';");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_designer_template` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8 DEFAULT NULL,
  `type` tinyint(1) DEFAULT '0' COMMENT '0：普通页面；1：首页；2：会员中心',
  `pageinfo` text,
  `content` longtext,
  `createtime` int(11) DEFAULT NULL,
  `updatetime` int(11) DEFAULT NULL,
  `sort` int(11) DEFAULT '0',
  `remark` varchar(255) DEFAULT '' COMMENT '页面备注',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='页面模板';");

if(!pdo_fieldexists2("ddwx_admin_wxreglog","taskid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_wxreglog` 
        ADD COLUMN `taskid` varchar(200) DEFAULT NULL COMMENT '任务id query查询使用',
        ADD COLUMN `authorize_url` varchar(255) DEFAULT NULL COMMENT '授权url',
        ADD COLUMN `authorize_qrcode_url` varchar(255) DEFAULT NULL COMMENT '授权二维码url';");
}

if (pdo_fieldexists2("ddwx_kecheng_studylog", "jindu")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kecheng_studylog` MODIFY COLUMN `jindu` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT '0' COMMENT '学习进度';");
    \think\facade\Db::execute("UPDATE `ddwx_kecheng_studylog` SET `jindu`='0' WHERE `jindu` IS NULL;");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_mendian_withdrawlog` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NULL DEFAULT NULL,
  `bid` int(11) NULL DEFAULT NULL,
  `mid` int(11) NOT NULL DEFAULT 0 COMMENT '会员id',
  `mdid` int(11) NOT NULL DEFAULT 0 COMMENT '门店id',
  `money` decimal(11, 2) NULL DEFAULT NULL,
  `txmoney` decimal(11, 2) NULL DEFAULT NULL,
  `weixin` varchar(255) NULL DEFAULT NULL,
  `aliaccount` varchar(255) NULL DEFAULT NULL,
  `ordernum` varchar(60) NULL DEFAULT NULL,
  `paytype` varchar(60) NULL DEFAULT NULL,
  `status` tinyint(1) NULL DEFAULT 0,
  `createtime` int(11) NULL DEFAULT NULL,
  `bankname` varchar(255) NULL DEFAULT NULL,
  `bankcarduser` varchar(255) NULL DEFAULT NULL,
  `bankcardnum` varchar(255) NULL DEFAULT NULL,
  `paytime` int(11) NULL DEFAULT NULL,
  `paynum` varchar(60) NULL DEFAULT NULL,
  `reason` varchar(255) NULL DEFAULT NULL,
  `platform` varchar(50) NOT NULL DEFAULT '',
  `wx_package_info` text NULL COMMENT '微信商家转账确认页package信息',
  `wx_transfer_bill_no` varchar(100) NULL DEFAULT '' COMMENT '微信转账单号，微信商家转账系统返回的唯一标识',
  `wx_transfer_msg` varchar(255) NULL DEFAULT NULL COMMENT '微信转账错误信息',
  `wx_state` varchar(50) NULL DEFAULT NULL COMMENT '微信商家转账状态\r\nACCEPTED: 转账已受理\r\nPROCESSING: 转账处理中，转账结果尚未明确，如一直处于此状态，建议检查账户余额是否足够\r\nWAIT_USER_CONFIRM: 待收款用户确认，可拉起微信收款确认页面进行收款确认\r\nTRANSFERING: 转账结果尚未明确，可拉起微信收款确认页面再次重试确认收款\r\nSUCCESS: 转账成功\r\nFAIL: 转账失败\r\nCANCELING: 商户撤销请求受理成功，该笔转账正在撤销中\r\nCANCELLED: 转账撤销完成',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `aid`(`aid`) USING BTREE,
  INDEX `bid`(`bid`) USING BTREE,
  INDEX `status`(`status`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='门店余额提现记录';");

if (!pdo_fieldexists2("ddwx_toupiao", "participate_peoples_text")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_toupiao` 
    ADD COLUMN `participate_peoples_text` varchar(50) NULL DEFAULT NULL COMMENT '参与人数自定义文本',
    ADD COLUMN `player_name_text` varchar(50) NULL DEFAULT NULL COMMENT '选手名称自定义文本';");
}

if(!pdo_fieldexists2("ddwx_member_commission_record","proid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commission_record` ADD COLUMN `proid`  int(11) NULL DEFAULT 0 COMMENT '商品id';");
}
if(!pdo_fieldexists2("ddwx_member_commission_record","level")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commission_record` ADD COLUMN `level`  tinyint(1) NULL DEFAULT -1 COMMENT '分销层级';");
}
if(!pdo_fieldexists2("ddwx_member_commission_record","real_level")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_commission_record` ADD COLUMN `real_level`  tinyint(1) NULL DEFAULT -1 COMMENT '真实的分销层级';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_shop_order_goods_snapshot` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `aid` int(11) NULL DEFAULT NULL,
    `bid` int(11) NULL DEFAULT 0,
    `mid` int(11) NULL DEFAULT NULL,
    `orderid` int(11) NULL DEFAULT NULL,
    `ordernum` varchar(50)  NULL DEFAULT NULL,
    `ogid` int(11) NULL DEFAULT 0,
    `levelid` int(11) NULL DEFAULT 0,
    `proid` int(11) NULL DEFAULT NULL,
    `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT '',
    `market_price` float(11, 2) NULL DEFAULT NULL,
    `sell_price` float(11, 2) NULL DEFAULT 0.00,
    `cost_price` float(11, 2) NULL DEFAULT 0.00,
    `productdata` longtext  NULL,
    `ggid` int(11) NULL DEFAULT NULL,
    `ggname` varchar(255)  NULL DEFAULT NULL,
    `num` int(11) UNSIGNED NOT NULL DEFAULT 0,
    `guigedata` longtext  NULL,
    `shopsetdata` longtext  NULL,
    `rdata` longtext  NULL COMMENT '请求product方法返回的数据(暂未使用)',
    `compress_image` text NULL COMMENT '压缩的图片地址',
    `createtime` int(11) NULL DEFAULT 0,
    `updatetime` int(11) NULL DEFAULT 0,
    `compress_image_status` tinyint(1) NULL DEFAULT 1 COMMENT '压缩图片状态 0：未压缩 1：已压缩',
    PRIMARY KEY (`id`) USING BTREE,
    INDEX `aid`(`aid`) USING BTREE,
    INDEX `bid`(`bid`) USING BTREE,
    INDEX `mid`(`mid`) USING BTREE,
    INDEX `orderid`(`orderid`) USING BTREE,
    INDEX `proid`(`proid`) USING BTREE,
    INDEX `ogid`(`ogid`) USING BTREE,
    INDEX `ggid`(`ggid`) USING BTREE
) ENGINE = InnoDB COMMENT = '商品快照记录' ROW_FORMAT=DYNAMIC;");
if(!pdo_fieldexists2('ddwx_shop_sysset','snapshot')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_sysset` 
        ADD COLUMN `snapshot` tinyint(1) NULL DEFAULT 0 COMMENT '商品快照 0：关闭 1：开启',
        ADD COLUMN `snapshot_delday` int(11) NULL DEFAULT 180 COMMENT '快照删除天数';");
}
if(!pdo_fieldexists2('ddwx_business','snapshot')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_business` 
        ADD COLUMN `snapshot` tinyint(1) NULL DEFAULT 0 COMMENT '商品快照 0：关闭 1：开启',
        ADD COLUMN `snapshot_delday` int(11) NULL DEFAULT 180 COMMENT '快照删除天数';");
}
if(!pdo_fieldexists2('ddwx_shop_order_goods_snapshot','compress_image')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order_goods_snapshot` ADD COLUMN `compress_image` text NULL COMMENT '压缩的图片地址';");
}
if(!pdo_fieldexists2('ddwx_shop_order_goods_snapshot','compress_image_status')){
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order_goods_snapshot` ADD COLUMN `compress_image_status` tinyint(1) NULL DEFAULT 1 COMMENT '压缩图片状态 0：未压缩 1：已压缩';");
}

/**********快递鸟即时配送start****************/
if(!pdo_fieldexists2("ddwx_business","kdnset_status")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business` ADD COLUMN `kdnset_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '快递鸟即时配送设置 0使用平台 1独立设置';");
}

if(!pdo_fieldexists2("ddwx_shop_order","kdniao_express_order_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order` ADD COLUMN `kdniao_express_order_id` int(11) NOT NULL DEFAULT '0' COMMENT '快递鸟即时配送表id';");
}

if(!pdo_fieldexists2("ddwx_peisong_order","kdniao_express_order_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_peisong_order` ADD COLUMN `kdniao_express_order_id` int(11) NOT NULL DEFAULT '0' COMMENT '快递鸟即时配送表id';");
}

if (!pdo_fieldexists2("ddwx_freight", "pricing_type")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_freight` ADD COLUMN `pricing_type` tinyint(1) DEFAULT '0' COMMENT '计价方式:0平台同城配送 1快递鸟即时配送';");
}
if (!pdo_fieldexists2("ddwx_shop_order", "kdn_freight_price_business")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order` ADD COLUMN `kdn_freight_price_business` decimal(10,2) DEFAULT '0.00' COMMENT '快递鸟配送费应扣除商家余额的金额';");
}

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_kdniao_express_set` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0',
  `bid` int(11) NOT NULL DEFAULT '0' COMMENT '商户ID',
  `customer_code` varchar(50) NOT NULL DEFAULT '' COMMENT '用户ID 客户编码',
  `api_key` varchar(100) NOT NULL DEFAULT '' COMMENT 'API密钥key',
  `is_test` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否测试环境：0-正式环境，1-测试环境',
  `express_type` tinyint(1) NOT NULL DEFAULT '0' COMMENT '配送方式 0快递鸟优配 1手动指定',
  `specify_express` varchar(30) NOT NULL DEFAULT '' COMMENT '指定运力渠道',
  `delivery_markup` tinyint(1) NOT NULL DEFAULT '0' COMMENT '配送费加价策略 0比例 1固定金额',
  `delivery_markup_money` decimal(10,2) DEFAULT '0.00' COMMENT '配送费加价数值',
  `delivery_markup_b` tinyint(1) NOT NULL DEFAULT '0' COMMENT '商户配送费加价策略 0比例 1固定金额',
  `delivery_markup_money_b` decimal(10,2) DEFAULT '0.00' COMMENT '商户配送费加价数值',
  `notify_url` varchar(200) NOT NULL DEFAULT '' COMMENT '回调通知URL',
  `createtime` int unsigned NOT NULL DEFAULT '0',
  `updatetime` int unsigned NOT NULL DEFAULT '0',
  `status` tinyint DEFAULT '0',
  `mendian_self_money` tinyint(1) DEFAULT '0',
  `kdniao_min_money` decimal(10,2) DEFAULT '0.00',
  `dispatch_type` tinyint(1) DEFAULT '0' COMMENT '派单模式 0手动派单 1自动派单',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='快递鸟配置表';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_kdniao_express_store` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0',
  `bid` int(11) NOT NULL DEFAULT '0' COMMENT '商户ID',
  `poid` int(11) NOT NULL DEFAULT '0' COMMENT 'peisong_order表id',
  `store_code` varchar(50) NOT NULL DEFAULT '' COMMENT '门店编码',
  `store_name` varchar(50) NOT NULL DEFAULT '' COMMENT '门店名称',
  `province_name` varchar(20) NOT NULL DEFAULT '' COMMENT '省份',
  `city_name` varchar(20) NOT NULL DEFAULT '' COMMENT '城市',
  `area_name` varchar(20) NOT NULL DEFAULT '' COMMENT '区/县',
  `address` varchar(100) NOT NULL DEFAULT '' COMMENT '详细地址',
  `longitude` varchar(30) NOT NULL DEFAULT '' COMMENT '经度',
  `latitude` varchar(30) NOT NULL DEFAULT '' COMMENT '纬度',
  `contact_name` varchar(30) NOT NULL DEFAULT '' COMMENT '联系人姓名',
  `mobile` varchar(20) NOT NULL DEFAULT '' COMMENT '联系人手机号',
  `phone` varchar(20) NOT NULL DEFAULT '' COMMENT '联系人座机',
  `lbs_type` tinyint(1) NOT NULL DEFAULT '3' COMMENT '坐标类型：1-百度，2-高德，3-腾讯',
  `start_business_time` varchar(50) NOT NULL DEFAULT '' COMMENT '营业时间',
  `end_business_time` varchar(50) NOT NULL DEFAULT '' COMMENT '营业时间',
  `store_goods_type` tinyint(1) NOT NULL DEFAULT '99' COMMENT '门店物品类型',
  `audit_status` varchar(20) NOT NULL DEFAULT '' COMMENT '审核状态：auditing-审核中，passed-已通过，rejected-已拒绝',
  `audit_remark` varchar(200) NOT NULL DEFAULT '' COMMENT '审核备注',
  `createtime` int unsigned NOT NULL DEFAULT '0',
  `updatetime` int unsigned NOT NULL DEFAULT '0',
  `mdid` int DEFAULT '0',
  `attach_type` tinyint(1) DEFAULT '3' COMMENT '1：URL地址 (仅限于单个接口中，单张图片2m内上传的场景) 2：Base64(暂不支持) 3：图片hash值 (接口中有多张图片上传时，使用此方式)',
  `id_card_front` varchar(200) DEFAULT '',
  `id_card_front_hash` varchar(200) DEFAULT NULL,
  `id_card_back` varchar(200) DEFAULT '',
  `id_card_back_hash` varchar(200) DEFAULT NULL,
  `id_card_name` varchar(50) DEFAULT '',
  `id_card` varchar(50) DEFAULT '',
  `license` varchar(200) DEFAULT '',
  `license_hash` varchar(200) DEFAULT NULL,
  `credit_code` varchar(20) DEFAULT '',
  `shop_picture_hash` varchar(200) DEFAULT NULL,
  `shop_picture` varchar(200) DEFAULT '',
  `handheld_licence_pic` varchar(200) DEFAULT '',
  `handheld_licence_pic_hash` varchar(155) DEFAULT NULL,
  `status` tinyint(1) DEFAULT '0',
  `remark` varchar(200) DEFAULT '',
  `food_license_pic` varchar(200) DEFAULT '',
  `food_license_pic_hash` varchar(200) DEFAULT NULL,
  `medical_equipment_license_pic` varchar(200) DEFAULT '',
  `medical_equipment_license_pic_hash` varchar(200) DEFAULT NULL,
  `second_medical_equipment_license_pic` varchar(200) DEFAULT '',
  `second_medical_equipment_license_pic_hash` varchar(200) DEFAULT NULL,
  `tabacoo_icense_pic` varchar(200) DEFAULT '',
  `tabacoo_icense_pic_hash` varchar(200) DEFAULT NULL,
  `medical_institution_license_pic` varchar(200) DEFAULT '',
  `medical_institution_license_pic_hash` varchar(200) DEFAULT NULL,
  `medicine_license_pic` varchar(200) DEFAULT '',
  `medicine_license_pic_hash` varchar(200) DEFAULT NULL,
  `tabacoo_license_pic` varchar(200) DEFAULT '',
  `tabacoo_license_pic_hash` varchar(200) DEFAULT NULL,
  `kdn_store_code` varchar(50) DEFAULT '' COMMENT '门店编码',
  `kdn_store_status` tinyint(1) DEFAULT '0',
  `store_detail` text,
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`),
  KEY `store_code` (`store_code`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='快递鸟门店表';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_kdniao_express_order` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0',
  `bid` int(11) NOT NULL DEFAULT '0' COMMENT '商户ID',
  `mid` int(11) NOT NULL DEFAULT '0',
  `createtime` int unsigned NOT NULL DEFAULT '0',
  `updatetime` int unsigned NOT NULL DEFAULT '0',
  `orderid` int DEFAULT '0',
  `ordernum` varchar(50) DEFAULT '',
  `ordertype` varchar(50) DEFAULT '',
  `store_business_type` int DEFAULT '1' COMMENT '1商家门店 2个人即时配送(无需创建门店即可下单)',
  `product_type_code` varchar(10) DEFAULT 'B' COMMENT '产品类型编码',
  `intra_code` varchar(100) DEFAULT NULL COMMENT '即时配编码，多个用逗号分隔，示例：SFTC,UU,SS,DD,FN',
  `appointment_type` int DEFAULT '0' COMMENT '0：立即单、1：预约单',
  `appointment_time` datetime DEFAULT NULL COMMENT '预约送达时间',
  `travel_way` int DEFAULT '0' COMMENT '交通方式，默认0：不指定',
  `delivery_type` int DEFAULT '1' COMMENT '1：帮我送 2：帮我取',
  `lbs_type` int DEFAULT '3' COMMENT '1:百度地图、2:高德地图、3:腾讯地图',
  `goods_type` varchar(50) DEFAULT NULL COMMENT '物品类型',
  `goods_num` int DEFAULT '1' COMMENT '物品数量',
  `total_weight` decimal(10,2) DEFAULT '0.00' COMMENT '总重量(单位：kg)',
  `total_volume` decimal(10,2) DEFAULT '0.00' COMMENT '总体积(单位：m³)',
  `insured` tinyint DEFAULT '0' COMMENT '是否保价 0否 1是',
  `declared_value` decimal(10,2) DEFAULT NULL COMMENT '物品声明价值(单位：元)，insured=1时必填',
  `order_name` varchar(50) DEFAULT NULL COMMENT '下单人姓名',
  `order_mobile` varchar(20) DEFAULT NULL COMMENT '下单人手机号',
  `order_phone` varchar(20) DEFAULT NULL COMMENT '下单人固定电话',
  `merchant_code` varchar(50) DEFAULT NULL COMMENT '商家编码(KDN门店编码)',
  `store_code` varchar(50) DEFAULT NULL COMMENT '门店编码',
  `notify_url` varchar(150) DEFAULT NULL COMMENT '回调通知地址',
  `goods_list` text,
  `receiver` text,
  `sender` text,
  `status` tinyint DEFAULT '0',
  `order_method` varchar(20) DEFAULT '' COMMENT 'create直接下单; pre_create预下单',
  `reason` varchar(200) DEFAULT '',
  `order_code` varchar(50) DEFAULT '',
  `kdn_order_code` varchar(50) DEFAULT '',
  `addition_total_amount` decimal(10,2) DEFAULT '0.00',
  `addition_desc` text,
  `addition` text COMMENT '加价记录',
  `order_status` varchar(10) DEFAULT '',
  `actual_total_fee` decimal(10,2) DEFAULT '0.00',
  `discount_fee` decimal(10,2) DEFAULT '0.00' COMMENT '优惠费用',
  `punish_amount` decimal(10,2) DEFAULT '0.00' COMMENT '取消订单惩罚金额',
  `courier_id` int DEFAULT '0' COMMENT '骑手id',
  `courier_name` varchar(50) DEFAULT '' COMMENT '骑手姓名',
  `courier_mobile` varchar(20) DEFAULT '' COMMENT '骑手电话',
  `courier_latitude` varchar(30) DEFAULT '' COMMENT '骑手经纬度',
  `courier_longitude` varchar(30) DEFAULT '' COMMENT '骑手经纬度',
  `upload_time` varchar(50) DEFAULT NULL,
  `cancel_code` varchar(50) DEFAULT '',
  `cancel_reason` varchar(50) DEFAULT '',
  `cancel_time` varchar(50) DEFAULT '' COMMENT '取消时间',
  `create_time` varchar(50) DEFAULT '' COMMENT '推单时间',
  `accept_time` varchar(50) DEFAULT '' COMMENT '接单时间',
  `take_time` varchar(50) DEFAULT '' COMMENT '取件时间',
  `delivery_time` varchar(50) DEFAULT '' COMMENT '送达时间',
  `sign_time` varchar(50) DEFAULT '' COMMENT '签收时间',
  `arrive_time` varchar(50) DEFAULT '' COMMENT '到店时间',
  `fail_code` varchar(50) DEFAULT '',
  `fail_reason` varchar(50) DEFAULT '',
  `total_distance` decimal(10,2) DEFAULT '0.00',
  `original_total_amount` decimal(10,2) DEFAULT '0.00' COMMENT '预下单扣除的金额,后期根据实际金额进行差额计算',
  `total_amount` decimal(10,2) DEFAULT NULL,
  `normal_fee` decimal(10,2) DEFAULT NULL,
  `cancel_type` varchar(50) DEFAULT NULL,
  `remark` varchar(200) DEFAULT '',
  `estimate_delivery_time` varchar(50) DEFAULT '',
  `pickup_code` varchar(20) DEFAULT '',
  `continuous_distance_amount` decimal(10,2) DEFAULT '0.00' COMMENT '超距离费用',
  `continuous_weight_amount` decimal(10,2) DEFAULT '0.00' COMMENT '超重费用',
  `dynamic_subsidy_amount` decimal(10,2) DEFAULT '0.00' COMMENT '限时补贴费用',
  `increment_fee` decimal(10,2) DEFAULT '0.00' COMMENT '增值费用',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='快递鸟订单表';");

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_kdniao_express_order_goods` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0',
  `bid` int(11) NOT NULL DEFAULT '0' COMMENT '商户ID',
  `mid` int(11) NOT NULL DEFAULT '0',
  `createtime` int unsigned NOT NULL DEFAULT '0',
  `updatetime` int unsigned NOT NULL DEFAULT '0',
  `ordertype` varchar(50) DEFAULT '',
  `orderid` int DEFAULT '0',
  `kdn_orderid` int DEFAULT '0' COMMENT 'kdniao_order表主键',
  `intra_code` varchar(20) DEFAULT '' COMMENT '配送机构代码 SS-顺丰 DD-达达',
  `total_weight` double(10,2) DEFAULT '0.00',
  `total_amount` double(10,2) DEFAULT '0.00',
  `total_distance` double(10,2) DEFAULT '0.00',
  `product_type` tinyint DEFAULT '1' COMMENT '下单方式\n1：指定即时配\n2：智选渠道\n3：智能调度',
  `kdn_pre_order_code` varchar(50) DEFAULT '',
  `actual_total_fee` decimal(10,2) DEFAULT '0.00',
  `discount_fee` decimal(10,2) DEFAULT '0.00',
  `delivery_time` varchar(50) DEFAULT '' COMMENT '预计送达时间',
  `reject_fee` decimal(10,2) DEFAULT '0.00' COMMENT '拒收费',
  `addition_amount` decimal(10,2) DEFAULT '0.00' COMMENT '加价费用',
  `status` tinyint DEFAULT '1',
  `result_code` int DEFAULT '0',
  `remark` varchar(200) DEFAULT '',
  `intra_name` varchar(50) DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='快递鸟订单运力表';");

/**********快递鸟即时配送-扩展订单类型start****************/
$kdniao_express_tables = ['collage_order','seckill_order','kanjia_order','tuangou_order','lucky_collage_order','scoreshop_order','cycle_order','cycle_order_stage','restaurant_takeaway_order'];
foreach($kdniao_express_tables as $kdniao_express_table){
    if(!pdo_fieldexists2("ddwx_".$kdniao_express_table,"kdniao_express_order_id")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_".$kdniao_express_table."` ADD COLUMN `kdniao_express_order_id` int(11) NOT NULL DEFAULT '0' COMMENT '快递鸟即时配送表id';");
    }
    if(!pdo_fieldexists2("ddwx_".$kdniao_express_table,"kdn_freight_price_business")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_".$kdniao_express_table."` ADD COLUMN `kdn_freight_price_business` decimal(10,2) DEFAULT '0.00' COMMENT '快递鸟配送费应扣除商家余额的金额';");
    }
}
if(pdo_fieldexists2("ddwx_kdniao_express_order","total_weight")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kdniao_express_order` MODIFY COLUMN `total_weight`  decimal(12,3) NULL DEFAULT 0.000 COMMENT '总重量(单位：kg)';");
}
/**********快递鸟即时配送-扩展订单类型end******************/

\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_shop_product_audit` LIKE `ddwx_shop_product`;"); //复制商品表
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_shop_guige_audit` LIKE `ddwx_shop_guige`;"); //复制规格表
if(pdo_fieldexists3('ddwx_shop_product') && pdo_fieldexists3('ddwx_shop_product_audit')){
    syncTableField('ddwx_shop_product','ddwx_shop_product_audit');
}
if(pdo_fieldexists3('ddwx_shop_guige') && pdo_fieldexists3('ddwx_shop_guige_audit')){
    syncTableField('ddwx_shop_guige','ddwx_shop_guige_audit');
}
if (pdo_fieldexists2("ddwx_ewaybill_order", "waybill")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_ewaybill_order` MODIFY COLUMN `waybill` MEDIUMTEXT COMMENT '电子面单HTML数据';");
}

if (!pdo_fieldexists2("ddwx_coupon", "maxprice")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_coupon` ADD COLUMN `maxprice` float(12, 2) NULL DEFAULT 0 COMMENT '最高抵扣金额';");
    \think\facade\Db::execute("ALTER TABLE `ddwx_coupon_record` ADD COLUMN `maxprice` float(12, 2) NULL DEFAULT 0 COMMENT '最高抵扣金额';");
}

if (!pdo_fieldexists2("ddwx_admin_wxalog", "revert_appversion")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_wxalog` 
        ADD COLUMN `revert_appversion` varchar(50) NULL COMMENT '回退版本号' ,
        ADD COLUMN `revert_appversion_status` tinyint(1) NULL DEFAULT 0 COMMENT '回退版本状态 0：未回退 1：已回退' ,
        ADD COLUMN `revert_appversion_time` int(11) NULL DEFAULT 0 COMMENT '回退版本时间';");
}
if(pdo_fieldexists2("ddwx_member_level","can_agent")) {
    \think\facade\Db::execute("UPDATE ddwx_member_level SET can_agent = 2 WHERE can_agent = 3");
}

if(!pdo_fieldexists2("ddwx_designerpage","template_id")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_designerpage` 
        ADD COLUMN `template_id` int(11) NULL DEFAULT 0 COMMENT '模板库模版id';");
}

//删除分销分红自定义文字数据
if (pdo_fieldexists2("ddwx_admin_set", "textset")) {
    $removeKeys = [
        "股东分红", "下三级", "团队业绩", "团队", "等级团队分红", "商品团队分红", "贡献", "余额宝", "扶持金",
        "投资分红", "团队收益", "商家团队分红", "团队级差分红", "商家团队分红平级奖",
        "团队分红共享奖", "团队分红伯乐奖", "分红份数", "消费盲返", "可享消费盲返",
        "冻结账户", "排队奖励分账", "绿色积分", "奖金池", "封顶额度", "激活币",
        "红包排队返利", "团队业绩阶梯奖", "红包排队返利", "排队免单", "免单设置",
        "排队奖励返现", "消费返利", "返利比例", "排队返利", "排队返现", "已返金额",
        "排队免单", "加权分红", "基金池", "级差奖励", "发起人", "入股人", "团队分红",
        "股东分红", "区域代理分红", "等级价格极差分销", "股东加权分红", "购车基金",
        "旅游基金", "贡献值", "回本股东分红", "回本股东分红额度", "团队级差分红",
        "排名分红", "团队见点奖", "团队扶持金", "团队分红平级奖", "区域代理加权分红",
        "团队见点奖", "业绩加权奖", "金币", "增值释放积分", "预备金", "团长分红",
        "团队业绩阶梯分红", "互助积分", "补贴积分", "返现积分", "让利", "新积分",
        "待返现额度", "冻结额度", "加速包", "数字消费", "数字权益", "数字价格",
        "数字奖金池", "团队股东分红", "市场统筹奖", "市场业绩", "工分", "下级同级奖",
        "区域代理分红直推平级奖", "股东奖金池", "三级", "见点奖"
    ];

    $list = \think\facade\Db::name('admin_set')->field('id, textset')->select();

    //因为删除后要保持字段里json的顺序不变，纯sql很难实现，只能用循环的方式
    foreach ($list as $row) {
        $text = $row['textset'];
        if (empty($text)) continue;
        $data = json_decode($text, true);// 转为有序数组
        if (!is_array($data)) continue;

        foreach ($removeKeys as $key) {
            unset($data[$key]);// 删除指定键，顺序保持不变
        }

        $newText = json_encode($data, JSON_UNESCAPED_UNICODE);
        \think\facade\Db::name('admin_set')
            ->where('id', $row['id'])
            ->update(['textset' => $newText]);
    }
}

if(!pdo_fieldexists2("ddwx_shop_order_goods","cuxiaobuyprice")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order_goods` ADD COLUMN `cuxiaobuyprice` decimal(11, 2) NULL DEFAULT -1 COMMENT '满额赠送的满额金额（默认-1，用于兼容之前逻辑处理）';");
}

//预约-会员等级折扣
if(!pdo_fieldexists2("ddwx_yuyue_product","member_level_discount_status")){
    \think\facade\Db::execute("ALTER TABLE ddwx_yuyue_product ADD `member_level_discount_status` tinyint(1) DEFAULT '-1' COMMENT '会员等级折扣 -1跟随系统 1参与 0不参与';");
}
//买单设置-  会员等级折扣
if(!pdo_fieldexists2("ddwx_admin_set","maidan_discount")){
    \think\facade\Db::execute("ALTER TABLE ddwx_admin_set ADD `maidan_discount` tinyint(1) DEFAULT '1' COMMENT '会员等级折扣 1参与 0不参与';");
}

//多人拼团-会员等级折扣
if(!pdo_fieldexists2("ddwx_collage_sysset","discount")){
    \think\facade\Db::execute("ALTER TABLE ddwx_collage_sysset 
        ADD `discount` tinyint(1) DEFAULT '1' COMMENT '会员等级折扣 1开启 0关闭';");
}
if(!pdo_fieldexists2("ddwx_collage_product","member_level_discount_status")){
    \think\facade\Db::execute("ALTER TABLE ddwx_collage_product ADD `member_level_discount_status` tinyint(1) DEFAULT '-1' COMMENT '会员等级折扣 -1跟随系统 1参与 0不参与';");
}
//幸运拼团-会员等级折扣
if(!pdo_fieldexists2("ddwx_lucky_collage_sysset","discount")){
    \think\facade\Db::execute("ALTER TABLE ddwx_lucky_collage_sysset 
        ADD `discount` tinyint(1) DEFAULT '1' COMMENT '会员等级折扣 1开启 0关闭';");
}
if(!pdo_fieldexists2("ddwx_lucky_collage_product","member_level_discount_status")){
    \think\facade\Db::execute("ALTER TABLE ddwx_lucky_collage_product ADD `member_level_discount_status` tinyint(1) DEFAULT '-1' COMMENT '会员等级折扣 -1跟随系统 1参与 0不参与';");
}
//团购活动-会员等级折扣
if(!pdo_fieldexists2("ddwx_tuangou_sysset","discount")){
    \think\facade\Db::execute("ALTER TABLE ddwx_tuangou_sysset 
        ADD `discount` tinyint(1) DEFAULT '1' COMMENT '会员等级折扣 1开启 0关闭';");
}
if(!pdo_fieldexists2("ddwx_tuangou_product","member_level_discount_status")){
    \think\facade\Db::execute("ALTER TABLE ddwx_tuangou_product ADD `member_level_discount_status` tinyint(1) DEFAULT '-1' COMMENT '会员等级折扣 -1跟随系统 1参与 0不参与';");
}
//商城
if(!pdo_fieldexists2("ddwx_shop_product","member_level_discount_status")){
    \think\facade\Db::execute("ALTER TABLE ddwx_shop_product ADD `member_level_discount_status` tinyint(1) DEFAULT '-1' COMMENT '会员等级折扣 -1跟随系统 1参与 0不参与';");
}
if(!pdo_fieldexists2("ddwx_shop_sysset","discount")){
    \think\facade\Db::execute("ALTER TABLE ddwx_shop_sysset 
        ADD `discount` tinyint(1) DEFAULT '1' COMMENT '会员等级折扣 1开启 0关闭';");
}
//周期购
if(!pdo_fieldexists2("ddwx_cycle_sysset","discount")){
    \think\facade\Db::execute("ALTER TABLE ddwx_cycle_sysset 
        ADD `discount` tinyint(1) DEFAULT '1' COMMENT '会员等级折扣 1开启 0关闭';");
}
if(!pdo_fieldexists2("ddwx_cycle_sysset","period_fee")){
    \think\facade\Db::execute("ALTER TABLE ddwx_cycle_sysset 
        ADD `period_fee` tinyint(1) DEFAULT '0' COMMENT '按期数计算配送费 1开启 0关闭';");
}
if(!pdo_fieldexists2("ddwx_cycle_product","member_level_discount_status")){
    \think\facade\Db::execute("ALTER TABLE ddwx_cycle_product ADD `member_level_discount_status` tinyint(1) DEFAULT '-1' COMMENT '会员等级折扣 -1跟随系统 1参与 0不参与';");
}
if(!pdo_fieldexists2("ddwx_admin_set","member_paypwd_status")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` ADD COLUMN `member_paypwd_status` tinyint(1) NULL DEFAULT 2 COMMENT '支付密码 0关闭 1：开启 2：会员自选（默认）' ;");
}
if(pdo_fieldexists2("ddwx_kdniao_express_order","courier_latitude")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kdniao_express_order` 
            MODIFY COLUMN `courier_latitude` varchar(100) DEFAULT '' COMMENT '骑手经纬度',
            MODIFY COLUMN `courier_longitude` varchar(100) DEFAULT '' COMMENT '骑手经纬度';");
}
//06-27
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_coupon_set` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT '0',
  `expire_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '过期提醒状态 0：关闭 1：开启',
  `expire_rules` varchar(255) NOT NULL DEFAULT '' COMMENT '提醒规则',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4;");
if (!pdo_fieldexists2("ddwx_wx_tmplset", "tmpl_coupon_expire")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wx_tmplset` ADD COLUMN `tmpl_coupon_expire` varchar(200) DEFAULT NULL COMMENT '优惠券到期通知';");
}
if (!pdo_fieldexists2("ddwx_mp_tmplset_new", "tmpl_coupon_expire")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_mp_tmplset_new` ADD COLUMN `tmpl_coupon_expire` varchar(200) DEFAULT NULL COMMENT '优惠券到期通知';");
}
if (pdo_fieldexists2("ddwx_yuyue_product", "fwpeoid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_product` 
        MODIFY COLUMN `fwpeoid` text COMMENT '服务人员';");
}
//打印，预约订单和立即配送
if (!pdo_fieldexists2("ddwx_freight", "print_tag_switch")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_freight` 
        ADD COLUMN `print_tag_switch` tinyint(1) DEFAULT '0'  COMMENT '小票时间标签 1开启 0关闭',
        ADD COLUMN `print_tag_minutes` int(11) DEFAULT '30'  COMMENT '时间阈值，单位分钟',
        ADD COLUMN `print_tag_yuyue_text` varchar (32) DEFAULT '预约订单'  COMMENT '预约标签',
        ADD COLUMN `print_tag_jishi_text` varchar (32) DEFAULT '立即配送'  COMMENT '即时标签';");
}
//微信小程序虚拟支付
if (!pdo_fieldexists2("ddwx_admin_setapp_wx", "virtual_pay")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_setapp_wx` 
        ADD COLUMN `virtual_pay` tinyint(1) NULL DEFAULT 0 COMMENT '虚拟支付 0：关闭 1：开启' ,
        ADD COLUMN `virtual_offerid` text NULL COMMENT '虚拟支付 OfferID(支付应用ID)' ,
        ADD COLUMN `virtual_appkey` text NULL COMMENT '虚拟支付 现网APPkey' ,
        ADD COLUMN `virtual_name` text NULL COMMENT '虚拟支付 代币名称',
        ADD COLUMN `virtual_radio` tinyint(1) NULL DEFAULT 3 COMMENT '虚拟支付 代币比例 1 1:1 2 1:10  3 1:100',
        ADD COLUMN `virtual_payscene` varchar(255) NULL DEFAULT 'kecheng' COMMENT '虚拟支付 支付场景 默认知识付费',
        ADD COLUMN `virtual_businessfee` tinyint(0) NULL DEFAULT 1 COMMENT '虚拟支付 商家代币服务费 0：由平台承担 1：由商家承担';");
}
if (!pdo_fieldexists2("ddwx_kecheng_order", "virtual_totalprice")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kecheng_order` 
        ADD COLUMN `virtual_totalprice` int(11) NULL DEFAULT 0 COMMENT '虚拟支付代币价格',
        ADD COLUMN `virtual_price` int(11) NULL DEFAULT 0 COMMENT '虚拟支付代币价格',
        ADD COLUMN `virtual_name` text NULL COMMENT '虚拟支付代币名称',
        ADD COLUMN `virtual_osname`  varchar(30)  NULL DEFAULT 0 COMMENT '虚拟支付 手机操作系统名称',
        ADD COLUMN `virtual_remark` text NULL COMMENT '虚拟支付 备注',
        ADD COLUMN `virtual_jisanfee` decimal(10, 2)  NULL DEFAULT 0.00 COMMENT '虚拟支付 货款结算服务费';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_virtual_order` (
    `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `aid` int(11) NULL DEFAULT 0,
    `bid` int(11) NULL DEFAULT 0,
    `mid` int(11) NULL DEFAULT 0,
    `ordernum` varchar(100) NULL DEFAULT NULL,
    `title` text NULL COMMENT '标题',
    `from_orderid` int(11)  NULL DEFAULT NULL COMMENT '来源订单ID',
    `from_ordernum` varchar(100) NULL DEFAULT NULL COMMENT '来源订单号',
    `from_ordertype` text NULL COMMENT '来源订单类型',
    `totalprice` decimal(10, 2)  NULL DEFAULT 0.00 COMMENT '实际支付金额',
    `paid_fee` int(11) NULL DEFAULT 0 COMMENT '用户实际支付金额(分)',
    `virtual_totalprice` int(11) NULL DEFAULT 0 COMMENT '虚拟币价格（数量）',
    `payorderid` int(11) NULL DEFAULT NULL,
    `paytypeid` int(11) NULL DEFAULT NULL,
    `paytype` varchar(100) NULL DEFAULT NULL,
    `paynum` varchar(255) NULL DEFAULT NULL,
    `paytime` int(11) NULL DEFAULT 0,
    `platform` varchar(100) NULL DEFAULT NULL,
    `osname` varchar(30) NULL DEFAULT NULL COMMENT '虚拟支付 手机操作系统名称',
    `refund_ordernum` varchar(50) NULL DEFAULT NULL,
    `refund_status` tinyint(1) NULL DEFAULT 0 COMMENT '1申请退款审核中 2已同意退款 3已驳回',
    `refund_time` int(11) NULL DEFAULT 0,
    `refund_money` decimal(11, 2) NULL DEFAULT 0.00 COMMENT '退款',
    `refund_reason` varchar(255) NULL DEFAULT NULL,
    `isios` tinyint(255) NULL DEFAULT 0 COMMENT '是否是ios端 0：不是 1 是',
    `status` tinyint(1) NULL DEFAULT 0 COMMENT '状态  0：未支付 1 已支付 4已关闭',
    `sett_time` int(11) NULL DEFAULT 0 COMMENT '结算时间的秒级时间戳，大于0表示结算成功',
    `sett_state` tinyint(1) NULL DEFAULT 0 COMMENT '结算状态0-未开始结算 1-结算中 2-结算成功 3-待结算（与0相同）',
    `platform_fee_fen` int(11) NULL DEFAULT 0 COMMENT '虚拟支付技术服务费，单位为分；sett_state = 2时返回',
    `cps_fee_fen` int(11) NULL DEFAULT 0 COMMENT '公众号、视频号平台的cps服务费，单位为分；sett_state = 2时返回',
    `createtime` int(11) NULL DEFAULT 0,
    `autotime` int(11) NULL DEFAULT 0 COMMENT '计划任务时间',
    `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间',
    PRIMARY KEY (`id`) USING BTREE,
    INDEX `aid`(`aid`) USING BTREE,
    INDEX `mid`(`mid`) USING BTREE,
    INDEX `from_orderid`(`from_orderid`) USING BTREE,
    INDEX `from_ordernum`(`from_ordernum`) USING BTREE,
    INDEX `ordernum`(`ordernum`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8 COMMENT '微信虚拟支付表';");

if (!pdo_fieldexists2("ddwx_kdniao_express_order", "insurance_money")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kdniao_express_order` ADD COLUMN `insurance_money` decimal(10,2) DEFAULT '0.00' COMMENT '保价金额';");
}

if (!pdo_fieldexists2("ddwx_shop_fuwu", "pic")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_fuwu` ADD COLUMN `pic` varchar(255) NULL COMMENT '图标' ;");
}
if (!pdo_fieldexists2("ddwx_admin_set", "nav_fontcolor")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` ADD COLUMN `nav_fontcolor` varchar(10) DEFAULT 'white' COMMENT '导航文字颜色' ;");
}
//增加关闭时间
if (!pdo_fieldexists2("ddwx_shop_order", "closetime")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order_goods` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_refund_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_refund_order_goods` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");

    if (!pdo_fieldexists2("ddwx_seckill_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_seckill_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_scoreshop_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
        \think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_order_goods` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_yuyue_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_collage_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_collage_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_lucky_collage_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_lucky_collage_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_cycle_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_cycle_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_kanjia_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_kanjia_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_tuangou_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_tuangou_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_kecheng_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_kecheng_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_miandan_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_miandan_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_yuyue_worker_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_worker_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_cashier_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_cashier_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_ewaybill_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_ewaybill_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
    if (!pdo_fieldexists2("ddwx_kdniao_express_order", "closetime")) {
        \think\facade\Db::execute("ALTER TABLE `ddwx_kdniao_express_order` ADD COLUMN `closetime` int(11) NULL DEFAULT 0 COMMENT '关闭时间';");
    }
}

//快递鸟订单增加派单方式
if (!pdo_fieldexists2("ddwx_kdniao_express_order", "is_auto")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kdniao_express_order` ADD COLUMN `is_auto` tinyint(1) NOT NULL DEFAULT '0' COMMENT '派单模式 0手动派单 1自动派单';");
}
if (!pdo_fieldexists2("ddwx_admin_set", "nav_bgcolortype")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` ADD COLUMN `nav_bgcolortype` tinyint(1) NOT NULL DEFAULT '0' COMMENT '导航栏背景颜色 0跟随主色调 1自定义颜色';");
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set` ADD COLUMN `nav_bgcolor` varchar(20) DEFAULT '' COMMENT '小程序导航栏背景颜色' ;");
}

//AI生成商品信息相关数据表
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ai_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0',
  `bid` int(11) NOT NULL DEFAULT '0',
  `admin_id` int(11) NOT NULL DEFAULT '0' COMMENT '操作人ID',
  `api_key` varchar(255) DEFAULT NULL,
  `module` varchar(50) NOT NULL DEFAULT 'product' COMMENT '使用模块: product/article/marketing',
  `ref_id` int(11) NOT NULL DEFAULT '0' COMMENT '关联记录ID(如商品ID)',
  `field_name` varchar(255) DEFAULT NULL COMMENT '生成字段: name/sellpoint/pic/pics/video',
  `model_type` varchar(30) NOT NULL DEFAULT '' COMMENT '生成类型: text_model|image_model|video_model',
  `input` text COMMENT '用户输入的描述',
  `result_text` text COMMENT '生成结果(JSON)',
  `result_urls` text,
  `tokens_used` int(11) NOT NULL DEFAULT '0' COMMENT '消耗Token数',
  `money_used` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '实际消耗金额(元)，图片/视频模型用',
  `cost_ms` int(11) NOT NULL DEFAULT '0' COMMENT '耗时(毫秒)',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1成功 0失败',
  `error_msg` text COMMENT '错误信息',
  `createtime` int(11) NOT NULL DEFAULT '0',
  `task_id` varchar(255) DEFAULT NULL COMMENT '本次任务id',
  `task_model` varchar(255) DEFAULT NULL COMMENT '使用的模型',
  `task_result` text COMMENT '完整返回的数据',
  `task_status` varchar(50) DEFAULT NULL,
  `update_time` int(11) DEFAULT '0' COMMENT '更新时间',
  `charge_type` varchar(255) DEFAULT '' COMMENT '扣费类型 token|amount',
  `charge_value` decimal(12,2) DEFAULT '0.00' COMMENT '扣费数量',
  `is_download` tinyint(1) DEFAULT '0' COMMENT '是否已下载 0未下载 1已下载',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `module_ref` (`module`,`ref_id`),
  KEY `createtime` (`createtime`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='AI生成记录';");
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ai_token_package` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `name` varchar(255) DEFAULT '' COMMENT '套餐名称',
  `tokens` int(11) DEFAULT '0' COMMENT 'Token数量',
  `price` decimal(11,2) DEFAULT '0.00' COMMENT '价格(元)',
  `description` varchar(500) DEFAULT '' COMMENT '描述',
  `status` tinyint(1) DEFAULT '1' COMMENT '1启用 0停用',
  `sort` int(11) DEFAULT '0',
  `createtime` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='AI Token套餐';");
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ai_token_order` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT NULL COMMENT '商户ID',
  `uid` int(11) DEFAULT NULL COMMENT '操作管理员ID',
  `package_id` int(11) DEFAULT NULL,
  `package_name` varchar(255) DEFAULT '' COMMENT '套餐名称(冗余)',
  `tokens` int(11) DEFAULT '0' COMMENT 'Token数',
  `price` decimal(11,2) DEFAULT '0.00' COMMENT '金额',
  `ordernum` varchar(100) DEFAULT '' COMMENT '订单号',
  `payorderid` int(11) DEFAULT '0' COMMENT '关联payorder.id',
  `status` tinyint(1) DEFAULT '0' COMMENT '0待支付 1已支付 2已取消',
  `paytime` int(11) DEFAULT NULL,
  `createtime` int(11) DEFAULT NULL,
  `paytype` varchar(50) DEFAULT NULL,
  `paytypeid` int(11) DEFAULT NULL,
  `platform` varchar(50) DEFAULT NULL,
  `paynum` varchar(50) DEFAULT NULL,
  `paystatus` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`),
  KEY `ordernum` (`ordernum`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='AI Token购买订单';");
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ai_token_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL,
  `bid` int(11) DEFAULT NULL COMMENT '商户ID',
  `uid` int(11) DEFAULT '0' COMMENT '管理员ID',
  `tokens` int(11) DEFAULT '0' COMMENT '正=充值 负=消费',
  `after` int(11) DEFAULT '0' COMMENT '变动后余额',
  `type` varchar(50) DEFAULT '' COMMENT 'purchase/consume_name/consume_sellpoint/consume_pic/consume_pics/consume_video/refund/trial',
  `module` varchar(50) DEFAULT '',
  `ref_id` int(11) DEFAULT '0',
  `remark` varchar(255) DEFAULT '',
  `task_id` varchar(100) DEFAULT '' COMMENT '关联异步任务ID',
  `createtime` int(11) DEFAULT NULL,
  `task_status` varchar(20) NOT NULL DEFAULT '' COMMENT 'AI异步任务状态 PENDING/SUCCEEDED/FAILED/DOWNLOADED',
  `task_result` text COMMENT 'AI异步任务结果 JSON(remote_urls/local_urls/error_msg)',
  `ai_log_id` int(11) NOT NULL DEFAULT '0' COMMENT '关联 ddwx_ai_log.id',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `bid` (`bid`),
  KEY `type` (`type`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='AI Token变动日志';");
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ai_set` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0' COMMENT '应用ID',
  `bid` int(11) NOT NULL DEFAULT '0' COMMENT '商户ID（0=平台全局配置）',
  `provider` varchar(50) NOT NULL DEFAULT 'bailian' COMMENT 'AI提供商: bailian',
  `api_key` varchar(255) NOT NULL DEFAULT '' COMMENT 'API Key',
  `billing_mode` varchar(20) NOT NULL DEFAULT 'paygo' COMMENT '计费模式: paygo=按量付费, tokenplan=Token Plan',
  `token_rate` int(11) NOT NULL DEFAULT '1000' COMMENT '1元=多少Token',
  `token_multiplier` decimal(4,2) NOT NULL DEFAULT '1.00' COMMENT '扣费倍数(加价系数)',
  `text_model` varchar(100) NOT NULL DEFAULT 'qwen3-plus' COMMENT '文本生成模型',
  `image_model` varchar(100) NOT NULL DEFAULT 'wan2.6-t2i' COMMENT '图片生成模型',
  `video_model` varchar(100) NOT NULL DEFAULT 'wan2.6-t2v' COMMENT '视频生成模型',
  `enable_field` varchar(255) NOT NULL DEFAULT '' COMMENT '可使用ai生成的字段',
  `prompt_template_name` text COMMENT '名称提示词模板',
  `prompt_template_sellpoint` text COMMENT '卖点提示词模板',
  `prompt_template_image` text COMMENT '图片提示词模板',
  `prompt_template_video` text COMMENT '视频提示词模板',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1启用 0停用',
  `createtime` int(11) NOT NULL DEFAULT '0',
  `updatetime` int(11) NOT NULL DEFAULT '0',
  `agent_id` varchar(100) DEFAULT '' COMMENT '百炼Agent Studio智能体ID',
  `agent_version` int(11) DEFAULT '1' COMMENT '当前智能体版本号',
  `agent_env_id` varchar(100) DEFAULT '' COMMENT 'Environment ID',
  `agent_enable` tinyint(1) DEFAULT '0' COMMENT '一键生成开关',
  `workspace_id` varchar(100) DEFAULT '' COMMENT '工作空间ID',
  PRIMARY KEY (`id`),
  KEY `aid` (`aid`),
  KEY `aid_bid` (`aid`,`bid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='AI通用生成模块配置';");
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_ai_model` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NOT NULL DEFAULT '0' COMMENT '应用ID（0=全局）',
  `provider` varchar(50) NOT NULL DEFAULT 'bailian' COMMENT '提供商',
  `type` varchar(20) NOT NULL COMMENT '模型类型(text/image/video)',
  `model_id` varchar(100) NOT NULL COMMENT '模型标识',
  `name` varchar(200) NOT NULL COMMENT '显示名称',
  `desc` varchar(500) DEFAULT '' COMMENT '描述',
  `url` varchar(500) DEFAULT '' COMMENT '模型API请求地址',
  `charge_type` varchar(10) DEFAULT 'token' COMMENT '扣费方式: token/amount',
  `charge_value` decimal(12,2) DEFAULT '0.00' COMMENT '扣费数值',
  `input_price` decimal(12,2) NOT NULL DEFAULT '0.00' COMMENT '输入单价(元/百万Token)，文本模型用',
  `output_price` decimal(12,2) NOT NULL DEFAULT '0.00' COMMENT '输出单价(元/百万Token)，文本模型用',
  `protocol` varchar(20) DEFAULT '' COMMENT '仅image: multimodal同步/async异步',
  `sizes` varchar(500) DEFAULT '' COMMENT '仅image: 可用尺寸逗号分隔',
  `ref_images` tinyint(1) DEFAULT '0' COMMENT '是否支持参考图',
  `max_ref_images` int(11) DEFAULT '0' COMMENT '最大参考图数量',
  `requires_ref_images` tinyint(1) DEFAULT '0' COMMENT '是否必须传参考图',
  `video_type` varchar(20) DEFAULT '' COMMENT '仅video: t2v/i2v/r2v',
  `resolutions` varchar(200) DEFAULT '' COMMENT '仅video: 可选分辨率逗号分隔',
  `ratios` varchar(200) DEFAULT '' COMMENT '仅video: 可选比例逗号分隔',
  `sort` int(11) NOT NULL DEFAULT '0' COMMENT '排序(越大越靠前)',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1启用 0停用',
  `createtime` int(11) DEFAULT NULL,
  `updatetime` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `provider_type` (`provider`,`type`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='ai模型管理';");
if (!pdo_fieldexists2("ddwx_business", "ai_tokens")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business` ADD COLUMN `ai_tokens`  int(11) NULL DEFAULT 0 COMMENT 'AI生成Token余额';");
}
if (!pdo_fieldexists2("ddwx_business", "ai_api_key")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_business` ADD COLUMN `ai_api_key`  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT '' COMMENT 'ai模型独立apikey';");
}else{
    //老版站点该列是 utf8/utf8_general_ci，统一为 utf8mb4，避免与其它 utf8mb4 列比较时报混排错误
    $ai_key_field = \think\facade\Db::query("SHOW FULL COLUMNS FROM `ddwx_business` LIKE 'ai_api_key'");
    if (!empty($ai_key_field[0]['Collation']) && $ai_key_field[0]['Collation'] != 'utf8mb4_general_ci') {
        \think\facade\Db::execute("ALTER TABLE `ddwx_business` MODIFY COLUMN `ai_api_key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT '' COMMENT 'ai模型独立apikey';");
    }
}
//AI生成模块：老版站点补列（上面建表用的是 CREATE TABLE IF NOT EXISTS，表已存在时不会补列，此处按字段守护补上，可重复执行）
if (pdo_fieldexists3("ddwx_ai_log") && !pdo_fieldexists2("ddwx_ai_log", "money_used")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_ai_log` ADD COLUMN `money_used` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '实际消耗金额(元)，图片/视频模型用';");
}
if (pdo_fieldexists3("ddwx_ai_set") && !pdo_fieldexists2("ddwx_ai_set", "bid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_ai_set`
        ADD COLUMN `bid` int(11) NOT NULL DEFAULT '0' COMMENT '商户ID（0=平台全局配置）' AFTER `aid`,
        ADD COLUMN `billing_mode` varchar(20) NOT NULL DEFAULT 'paygo' COMMENT '计费模式: paygo=按量付费, tokenplan=Token Plan',
        ADD COLUMN `token_rate` int(11) NOT NULL DEFAULT '1000' COMMENT '1元=多少Token',
        ADD COLUMN `token_multiplier` decimal(4,2) NOT NULL DEFAULT '1.00' COMMENT '扣费倍数(加价系数)';");
}
if (pdo_fieldexists3("ddwx_ai_set") && !pdo_indexExists("ddwx_ai_set", "aid_bid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_ai_set` ADD INDEX `aid_bid` (`aid`,`bid`);");
}
if (pdo_fieldexists3("ddwx_ai_model") && !pdo_fieldexists2("ddwx_ai_model", "input_price")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_ai_model`
        ADD COLUMN `input_price` decimal(12,2) NOT NULL DEFAULT '0.00' COMMENT '输入单价(元/百万Token)，文本模型用',
        ADD COLUMN `output_price` decimal(12,2) NOT NULL DEFAULT '0.00' COMMENT '输出单价(元/百万Token)，文本模型用',
        MODIFY COLUMN `charge_value` decimal(12,2) NULL DEFAULT '0.00' COMMENT '扣费数值';");
}
if (!pdo_fieldexists2("ddwx_wifiprint_set", "print_collage")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wifiprint_set` 
            ADD COLUMN  `print_collage` tinyint(1) DEFAULT '1' COMMENT '拼团订单 1打印 0不打印',
            ADD COLUMN  `print_lucky_collage` tinyint(1) DEFAULT '1' COMMENT '幸运拼团订单 1打印 0不打印',
            ADD COLUMN  `print_kanjia` tinyint(1) DEFAULT '1' COMMENT '砍价订单 1打印 0不打印',
            ADD COLUMN  `print_seckill` tinyint(1) DEFAULT '1' COMMENT '整点秒杀订单 1打印 0不打印',
            ADD COLUMN  `print_tuangou` tinyint(1) DEFAULT '1' COMMENT '团购订单 1打印 0不打印',
            ADD COLUMN  `print_scoreshop` tinyint(1) DEFAULT '1' COMMENT '积分兑换订单 1打印 0不打印',
            ADD COLUMN  `print_cycle` tinyint(1) DEFAULT '1' COMMENT '周期购订单 1打印 0不打印' ;");
}
//退货退款优化
if (!pdo_fieldexists2("ddwx_shop_sysset", "return_autoclose")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_sysset` 
        ADD COLUMN `return_autoclose` int NULL DEFAULT 7 COMMENT '退货时限（默认7天）',
        ADD COLUMN `return_skipreturn` tinyint(1) NULL DEFAULT 0 COMMENT '跳过退货 0：关闭 1：开启',
        ADD COLUMN `return_overtime_remind` tinyint(1) NULL DEFAULT 0 COMMENT '退货超时提醒 0：关闭 1：开启',
        ADD COLUMN `return_overtime_remind_time` int(11) NULL DEFAULT 0 COMMENT '退货超时提前提醒时间（天）';");
    \think\facade\Db::execute("ALTER TABLE `ddwx_business` 
        ADD COLUMN `return_autoclose` int NULL DEFAULT 7 COMMENT '退货时限（默认7天）',
        ADD COLUMN `return_skipreturn` tinyint(1) NULL DEFAULT 0 COMMENT '跳过退货 0：关闭 1：开启',
        ADD COLUMN `return_overtime_remind` tinyint(1) NULL DEFAULT 0 COMMENT '退货超时提醒 0：关闭 1：开启',
        ADD COLUMN `return_overtime_remind_time` int(11) NULL DEFAULT 0 COMMENT '退货超时提前提醒时间（天）';");
}
if (!pdo_fieldexists2("ddwx_shop_refund_order", "return_passtime")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_refund_order`ADD COLUMN `return_passtime` int(11) NULL DEFAULT 0 COMMENT '退款退货同意时间';");
}
if (!pdo_fieldexists2("ddwx_shop_product", "canrefund")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_product`ADD COLUMN `canrefund` tinyint(1) DEFAULT '-1' COMMENT '退款退货 -1跟随系统设置 0关闭 1开启';");
}
if (!pdo_fieldexists2("ddwx_shop_refund_order", "return_overtime_remind_status")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_refund_order` ADD COLUMN `return_overtime_remind_status` tinyint(1) NULL DEFAULT 0 COMMENT '退货提前提醒 0：未提醒 1：提醒' ;");
}
if (!pdo_fieldexists2("ddwx_wx_tmplset", "tmpl_return_overtime_remind")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wx_tmplset` ADD COLUMN `tmpl_return_overtime_remind` varchar(100) NULL COMMENT '退货订单待发货通知' ;");
}
if(!pdo_fieldexists2("ddwx_mp_tmplset_new", "tmpl_return_overtime_remind")){
    \think\facade\Db::execute("ALTER TABLE `ddwx_mp_tmplset_new` ADD COLUMN `tmpl_return_overtime_remind` varchar(64) NULL COMMENT '退货订单待发货通知';");
}

//==================== 微信平台代退款（随行付纠纷/退款通知）====================
//新建表 ddwx_sxpay_dispute_log（纠纷/退款通知流水，也作异步处理队列）
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_sxpay_dispute_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) DEFAULT NULL COMMENT '商城aid（mno反查）',
  `bid` int(11) DEFAULT '0' COMMENT '商户id（锚定后回填）',
  `mid` int(11) DEFAULT NULL COMMENT '会员id（锚定后回填）',
  `type` tinyint(1) DEFAULT '0' COMMENT '通知类型 0纠纷 1退款',
  `sxf_uuid` varchar(100) DEFAULT NULL COMMENT '落单号（幂等键）',
  `disputed_type` varchar(10) DEFAULT NULL COMMENT 'disputedType枚举 0纠纷',
  `ord_no` varchar(100) DEFAULT NULL COMMENT '通知内ordNo（纠纷单号，不可锚定）',
  `transaction_id` varchar(100) DEFAULT NULL COMMENT '微信订单号（主锚点）',
  `sub_mchid` varchar(100) DEFAULT NULL COMMENT '微信子商户号',
  `mno` varchar(100) DEFAULT NULL COMMENT '天阙商编',
  `business_code` varchar(100) DEFAULT NULL COMMENT '纠纷业务单号',
  `business_state` varchar(100) DEFAULT NULL COMMENT '纠纷业务状态',
  `business_time` varchar(30) DEFAULT NULL COMMENT '业务发生时间',
  `orig_uuid` varchar(100) DEFAULT NULL COMMENT '原支付uuid（次锚点）',
  `orig_ord_no` varchar(100) DEFAULT NULL COMMENT '原支付ordNo（次锚点）',
  `is_disputed` varchar(10) DEFAULT NULL COMMENT 'Y=微信主动退款',
  `real_refund_amount` decimal(11,2) DEFAULT NULL COMMENT '微信实退金额（元）',
  `orderid` int(11) DEFAULT NULL COMMENT '锚定订单id',
  `ordernum` varchar(100) DEFAULT NULL COMMENT '锚定订单号',
  `refund_orderid` int(11) DEFAULT NULL COMMENT '生成的shop_refund_order id',
  `notify_data` text COMMENT '原始通知JSON',
  `status` tinyint(1) DEFAULT '0' COMMENT '0已收到待处理 1处理成功 2处理失败待重试',
  `retry_count` tinyint(1) DEFAULT '0' COMMENT '本地重试次数',
  `handle_time` int(11) DEFAULT NULL COMMENT '处理完成时间',
  `createtime` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sxf_uuid` (`sxf_uuid`),
  KEY `status` (`status`),
  KEY `transaction_id` (`transaction_id`),
  KEY `aid` (`aid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='随行付纠纷/退款通知流水表';");

if (!pdo_fieldexists2("ddwx_sxpay_dispute_log", "ordertype")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_sxpay_dispute_log` ADD COLUMN `ordertype` varchar(50) DEFAULT NULL COMMENT '订单类型';");
}
if (!pdo_fieldexists2("ddwx_wxrefund_log", "is_disputed")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wxrefund_log` ADD COLUMN `is_disputed` tinyint(1) DEFAULT '0' COMMENT '1=平台代退款（is_disputed）';");
}
if (!pdo_fieldexists2("ddwx_wxrefund_log", "sxf_uuid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wxrefund_log` ADD COLUMN `sxf_uuid` varchar(100) DEFAULT NULL;");
}

//ddwx_shop_refund_order 加字段（退款单打标，商户后台可查）
if (!pdo_fieldexists2("ddwx_shop_refund_order", "is_disputed")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_refund_order` ADD COLUMN `is_disputed` tinyint(1) DEFAULT '0' COMMENT '1=平台强制代退款';");
}
if (!pdo_fieldexists2("ddwx_shop_refund_order", "sxf_uuid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_refund_order` ADD COLUMN `sxf_uuid` varchar(100) DEFAULT NULL;");
}
//==================== 微信平台代退款 end ====================
//--会员升级 start--
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_member_level_set` (
   `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` int(11) NULL DEFAULT 0,
  `bgpic` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `indexcolor` tinyint(1) NULL DEFAULT 0 COMMENT '页面颜色 0默认 1跟随系统',
  `field_list` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `field_list_up` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `coupon_showstatus` tinyint(1) NULL DEFAULT 0 COMMENT '优惠券显示状态 0：隐藏 1：显示',
  `coupon_shownum` int(11) NULL DEFAULT 6 COMMENT '优惠券显示数量',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `aid`(`aid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='会员升级设置表';");

//配送方式 即时标签默认值 立即送达 改为 立即配送
if (pdo_fieldexists2("ddwx_freight", "print_tag_jishi_text")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_freight` MODIFY COLUMN `print_tag_jishi_text` varchar(32) DEFAULT '立即配送' COMMENT '即时标签';");
}
if (!pdo_fieldexists2("ddwx_member_levelup_order", "rewardmsg")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_member_levelup_order` 
        ADD COLUMN `rewardmsg` text NULL COMMENT '升级奖励提示信息' ,
        ADD COLUMN `rewardmsgstatus` tinyint(1) NULL DEFAULT 0 COMMENT '升级奖励提示信息状态 0：没有提示信息 1：未读有提示信息 2：已读提示信息' ;");
}
//--会员升级 end--

if (!pdo_fieldexists2("ddwx_shop_refund_order", "isrefundstock")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_refund_order` ADD COLUMN `isrefundstock` tinyint(1) DEFAULT '1' COMMENT '退款是否退库存（兼容发货仅退款不退库存问题） 0 未退库存 1 已退库存(默认)';");
}
\think\facade\Db::execute("CREATE TABLE IF NOT EXISTS `ddwx_rate_limit_log` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `aid` int(11) NOT NULL DEFAULT '0',
      `mid` int(11) DEFAULT '0' COMMENT '会员id',
      `ip` varchar(50) DEFAULT '' COMMENT '请求ip',
      `account` varchar(50) DEFAULT '' COMMENT '账号信息(后台登录账号、前台短信手机号码等)',
      `scene` varchar(50) DEFAULT '' COMMENT '操作场景',
      `dimension` varchar(20) DEFAULT 'ip' COMMENT 'ip/mid/acct',
      `target` varchar(255) DEFAULT '' COMMENT '缓存key',
      `ban_expire` int(11) DEFAULT '0' COMMENT '封禁缓存过期时间',
      `ban_sec` int(11) DEFAULT '0' COMMENT '封禁秒数',
      `ban_desc` varchar(255) DEFAULT '' COMMENT '封禁说明',
      `create_time` int(11) DEFAULT '0',
      `unban_time` int(11) DEFAULT '0' COMMENT '解禁时间',
      `unban_admin` int(11) DEFAULT '0' COMMENT '解禁管理id',
      `remark` varchar(255) DEFAULT '',
      PRIMARY KEY (`id`),
      KEY `idx_scene_dim_target` (`scene`,`dimension`,`target`),
      KEY `idx_ban_expire` (`ban_expire`),
      KEY `idx_aid` (`aid`),
      KEY `idx_mid` (`mid`)
    ) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='安全限流封禁记录';");
if (!pdo_fieldexists2("ddwx_admin_set_sms", "tmpl_yuyueorderassign_worker_st")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set_sms` 
        ADD COLUMN `tmpl_yuyueorderassign_worker_st` tinyint(1) DEFAULT '0' COMMENT '预约服务人员新订单提醒管理开关',
        ADD COLUMN `tmpl_yuyueorderassign_worker`  varchar(64) DEFAULT NULL COMMENT '预约服务人员新订单提醒管理';");
}
if (!pdo_fieldexists2("ddwx_kdniao_express_set", "nojiedan_notice")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kdniao_express_set` 
        ADD COLUMN `nojiedan_notice` tinyint(1) NULL DEFAULT 0 COMMENT '无人接单通知 0：关闭 1：派单人 2：所有管理员 3：指定管理员',
        ADD COLUMN `nojiedan_nodispatch_notice` tinyint(1) NULL DEFAULT 0 COMMENT '无派单人时通知： 2：所有管理员 3：指定管理员' ,
        ADD COLUMN `nojiedan_notice_times` text NULL COMMENT '无人接单通知时间',
        ADD COLUMN `nojiedan_wifiprint` tinyint(1) NULL DEFAULT 0 COMMENT '无人接单小票打印 0：关闭 1：开启',
        ADD COLUMN `nojiedan_notice_uids` text NULL COMMENT '无人接单通知指定管理员',
        ADD COLUMN `nojiedan_nodispatch_notice_uids` text NULL COMMENT '无派单人时通知指定管理员';");
}
if (!pdo_fieldexists2("ddwx_kdniao_express_order", "uid")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kdniao_express_order` 
        ADD COLUMN `uid` int NULL DEFAULT 0 COMMENT '操作员ID',
        ADD COLUMN `nojiedan_notice_time` int NULL DEFAULT 0 COMMENT '无人接单通知时间';");
}
if (!pdo_fieldexists2("ddwx_wx_tmplset", "tmpl_jiedantimeout")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_wx_tmplset` ADD COLUMN `tmpl_jiedantimeout` varchar(100) DEFAULT NULL COMMENT '接单超时通知';");
}
if (!pdo_fieldexists2("ddwx_mp_tmplset_new", "tmpl_jiedantimeout")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_mp_tmplset_new` ADD COLUMN `tmpl_jiedantimeout` varchar(100) DEFAULT NULL COMMENT '接单超时通知';");
}
if (!pdo_fieldexists2("ddwx_admin_set_sms", "tmpl_jiedantimeout_st")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_set_sms` 
            ADD COLUMN `tmpl_jiedantimeout_st` tinyint(1) DEFAULT '0' COMMENT '接单超时提醒管理开关',
            ADD COLUMN `tmpl_jiedantimeout`  varchar(64) DEFAULT NULL COMMENT '接单超时提醒';");
}
if (!pdo_fieldexists2("ddwx_admin_user", "tmpl_jiedantimeout")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_admin_user` ADD COLUMN `tmpl_jiedantimeout` tinyint(1) NULL DEFAULT 0 COMMENT '接单超时通知 0：关闭 1：开启' ;");
}





// ---------- 订单收货来源区分：补 collect_source / collect_operator（2026-09-21）----------
// collect_source 收货来源：0未知/历史 1会员确认 2后台确认 3自动收货 4核销
// collect_operator 收货操作人：会员为mid，后台/核销为管理员uid，自动为「系统自动」
// 逐表显式声明，每条 pdo_fieldexists2 守卫，可重复执行、已存在则跳过。
if (!pdo_fieldexists2("ddwx_collage_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_collage_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_kanjia_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_kanjia_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_scoreshop_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_scoreshop_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_seckill_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_seckill_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_shop_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_shop_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_yuyue_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_yuyue_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_tuangou_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_tuangou_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_lucky_collage_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_lucky_collage_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_cycle_order", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_cycle_order`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
if (!pdo_fieldexists2("ddwx_cycle_order_stage", "collect_source")) {
    \think\facade\Db::execute("ALTER TABLE `ddwx_cycle_order_stage`
        ADD COLUMN `collect_source` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收货来源 0未知/历史 1会员确认 2后台确认 3自动收货 4核销',
        ADD COLUMN `collect_operator` varchar(255) DEFAULT NULL COMMENT '收货操作人：会员为mid 后台/核销为管理员uid 自动为系统自动';");
}
// ---------- 买单订单号唯一索引：配合后台收款幂等，并发重复提交时由数据库兜底拦截（2026-10-09）----------
if (!pdo_indexExists("ddwx_maidan_order", "idx_aid_bid_ordernum")) {
    try {
        \think\facade\Db::execute("ALTER TABLE `ddwx_maidan_order` ADD UNIQUE INDEX `idx_aid_bid_ordernum` (`aid`,`bid`,`ordernum`);");
    } catch (\Exception $e) {
        //历史数据存在重复订单号时索引创建失败，不中断更新，仅记录日志便于人工清理后重新执行
        \think\facade\Log::write('ddwx_maidan_order 唯一索引 idx_aid_bid_ordernum 创建失败：'.$e->getMessage());
    }
}
if (pdo_fieldexists3("ddwx_maidan_new_order") && !pdo_indexExists("ddwx_maidan_new_order", "idx_aid_bid_ordernum")) {
    try {
        \think\facade\Db::execute("ALTER TABLE `ddwx_maidan_new_order` ADD UNIQUE INDEX `idx_aid_bid_ordernum` (`aid`,`bid`,`ordernum`);");
    } catch (\Exception $e) {
        \think\facade\Log::write('ddwx_maidan_new_order 唯一索引 idx_aid_bid_ordernum 创建失败：'.$e->getMessage());
    }
}

/**
 * 重要-必须放在最后执行、必须放在最后执行、必须放在最后执行
 * 新增字段会导致读取缓存方法getAdminSet、getShopSet等读取不到默认值
 * 比如ddwx_admin_set表新增字段test默认值为1，那么在后台操作保存设置之前getAdminSet方法读取的值会一直是null
 * 所以更新完成后直接清除所有缓存
 */
$clean_types = ['admin_set','shop_sysset','business_sysset','sysset'];
foreach ($clean_types as $clean_type) {
    \think\facade\Cache::tag($clean_type)->clear();
}

