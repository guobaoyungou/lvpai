<?php
/**
 * AI照相馆：未上架主题补齐校验后批量上架（幂等 CLI）
 *
 * 用法：
 *   php install/photo_theme_shelf.php --dry-run          只诊断输出，不写库
 *   php install/photo_theme_shelf.php --only=220         只处理指定主题
 *   php install/photo_theme_shelf.php --exclude=42       排除待确认主题
 *   php install/photo_theme_shelf.php --categories       （需用户确认）上架「形象照」分类子树13节点
 *   php install/photo_theme_shelf.php --fix-tianyuan     （需用户确认）中式田园风定价补全 1.90/2/0.70 + tag女士
 *
 * 上架资格（执行时点逐一复查，任一不满足则保持 status=0 并记录原因）：
 *   1) aid=1 且 status=0（其它状态跳过，绝不触碰 status=2/3 定时/周期配置）
 *   2) media_type=photo
 *   3) C端可选模板数>0（t.status=1 AND t.media_type='photo' AND t.photo_count IN(1,2)）——严禁上架空主题
 *   4) 已挂创作分类的父级链路全部 status=1（否则C端分类页不可见）
 *   5) select_mode=0（多选按主题价）时 base_price>0 且 included_count>0（零价风险拦截）
 * 零破坏：只改 photo_theme.status/updatetime；分类与定价改动仅在显式开关下执行；
 *         不新增/解绑任何关联，不改其它主题/模板/订单，不覆盖非空配置字段。
 */
namespace think;

define('MN', 'theme_shelf');
define('ROOT_PATH', dirname(__DIR__) . '/');
require ROOT_PATH . 'vendor/autoload.php';

$c = include ROOT_PATH . 'config.php';
$pdo = new \PDO("mysql:host={$c['hostname']};port={$c['hostport']};dbname={$c['database']};charset=utf8mb4", $c['username'], $c['password'], [\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
$AID = 1;
$LOG = ROOT_PATH . 'runtime/theme_shelf_log.txt';

$opt = [];
foreach ($argv as $a) { if (preg_match('/^--([\w-]+)(?:=(.*))?$/', $a, $m)) $opt[$m[1]] = $m[2] ?? true; }
$DRY = isset($opt['dry-run']);
$ONLY = isset($opt['only']) ? intval($opt['only']) : 0;
$EXCLUDE = isset($opt['exclude']) ? array_map('intval', explode(',', $opt['exclude'])) : [];

function clog($msg) { global $LOG; $line = '[' . date('m-d H:i:s') . '] ' . $msg . "\n"; file_put_contents($LOG, $line, FILE_APPEND); echo $line; }
function counts($pdo, $aid) {
    $r = $pdo->query("SELECT COUNT(*) total,SUM(status=0) off_shelf,SUM(status=1) on_shelf FROM ddwx_photo_theme WHERE aid=$aid")->fetch();
    $rel = $pdo->query("SELECT COUNT(*) n FROM ddwx_photo_theme_template WHERE aid=$aid")->fetch()['n'];
    $cat = $pdo->query("SELECT COUNT(*) n FROM ddwx_photo_theme_category WHERE aid=$aid")->fetch()['n'];
    return "主题总数={$r['total']} 未上架={$r['off_shelf']} 已上架={$r['on_shelf']} 模板关联={$rel} 分类关联={$cat}";
}
// 分类父链是否全部上架
function chainActive($pdo, $cid) {
    $seen = [];
    while ($cid > 0 && !isset($seen[$cid])) {
        $seen[$cid] = 1;
        $r = $pdo->query("SELECT status,pid FROM ddwx_photo_category WHERE id=$cid")->fetch();
        if (!$r || intval($r['status']) !== 1) return false;
        $cid = intval($r['pid']);
    }
    return true;
}

clog('BASELINE ' . counts($pdo, $AID));

// ---- 开关1：上架「形象照」分类子树（按名称判存，不写死id）----
if (isset($opt['categories'])) {
    $root = $pdo->query("SELECT id FROM ddwx_photo_category WHERE aid=$AID AND pid=1 AND name='形象照'")->fetch();
    if ($root) {
        $rid = intval($root['id']);
        $ids = [$rid];
        foreach ($pdo->query("SELECT id FROM ddwx_photo_category WHERE aid=$AID AND pid=$rid") as $r) $ids[] = intval($r['id']);
        $in = implode(',', $ids);
        $n = $pdo->query("SELECT COUNT(*) n FROM ddwx_photo_category WHERE id IN ($in) AND status=0")->fetch()['n'];
        if ($DRY) { clog("CAT-PLAN 形象照子树 " . count($ids) . " 节点，其中待上架 $n 个（dry-run 不执行）"); }
        else {
            $pdo->exec("UPDATE ddwx_photo_category SET status=1 WHERE id IN ($in) AND status=0");
            clog("CAT-DONE 形象照子树分类上架 $n 个节点（id: $in）");
        }
    } else { clog('CAT-SKIP 未找到「形象照」二级分类'); }
}

// ---- 开关2：中式田园风定价补全（仅补零值，不覆盖非空）----
if (isset($opt['fix-tianyuan'])) {
    $t = $pdo->query("SELECT id,base_price,included_count,extra_price,tag_id FROM ddwx_photo_theme WHERE aid=$AID AND name='中式田园风' AND status=0")->fetch();
    if ($t) {
        if ($DRY) { clog("PRICE-PLAN 中式田园风#{$t['id']} 0/0/0 → 1.90/2/0.70，tag 0→2女士（dry-run 不执行）"); }
        else {
            $pdo->exec("UPDATE ddwx_photo_theme SET base_price=IF(base_price=0,1.90,base_price), included_count=IF(included_count=0,2,included_count), extra_price=IF(extra_price=0,0.70,extra_price), tag_id=IF(tag_id=0,2,tag_id), updatetime=" . time() . " WHERE id={$t['id']} AND status=0");
            clog("PRICE-DONE 中式田园风#{$t['id']} 定价补全 1.90/2/0.70 tag=2");
        }
    } else { clog('PRICE-SKIP 中式田园风不存在或已上架'); }
}

// ---- 主流程：逐主题资格校验 → 上架 ----
$sql = "SELECT id,name,media_type,select_mode,base_price,included_count FROM ddwx_photo_theme WHERE aid=$AID AND status=0";
if ($ONLY) $sql .= " AND id=$ONLY";
$sql .= ' ORDER BY id';
$rows = $pdo->query($sql)->fetchAll();
clog('PLAN 待校验 ' . count($rows) . ' 个未上架主题' . ($DRY ? '（dry-run）' : ''));

$ok = $fail = $skip = 0; $reasons = [];
foreach ($rows as $i => $t) {
    $tid = intval($t['id']); $no = $i + 1;
    if (in_array($tid, $EXCLUDE, true)) { $skip++; clog("SKIP [{$no}/" . count($rows) . "] #{$tid} {$t['name']} 在排除清单（待用户确认）"); continue; }
    if ($t['media_type'] !== 'photo') { $skip++; $reasons[] = "#$tid 非photo({$t['media_type']})"; continue; }
    // C端可选模板数
    $sel = $pdo->query("SELECT COUNT(*) n FROM ddwx_photo_theme_template tt JOIN ddwx_photo_template t ON t.id=tt.template_id WHERE tt.theme_id=$tid AND t.status=1 AND t.media_type='photo' AND t.photo_count IN (1,2)")->fetch()['n'];
    if ($sel <= 0) { $skip++; $reasons[] = "#$tid {$t['name']} 无C端可选模板（严禁上架空主题）"; continue; }
    // 分类父链
    $cats = $pdo->query("SELECT category_id FROM ddwx_photo_theme_category WHERE theme_id=$tid")->fetchAll();
    if (!$cats) { $skip++; $reasons[] = "#$tid {$t['name']} 未挂创作分类"; continue; }
    $badCat = [];
    foreach ($cats as $cr) { if (!chainActive($pdo, intval($cr['category_id']))) $badCat[] = $cr['category_id']; }
    if ($badCat) { $skip++; $reasons[] = "#$tid {$t['name']} 分类链路未上架(" . implode(',', $badCat) . ")"; continue; }
    // 零价拦截（多选按主题价）
    if (intval($t['select_mode']) === 0 && (floatval($t['base_price']) <= 0 || intval($t['included_count']) <= 0)) {
        $skip++; $reasons[] = "#$tid {$t['name']} 零价/零包含数待确认"; continue;
    }
    if ($DRY) { $ok++; clog("PASS [{$no}/" . count($rows) . "] #{$tid} {$t['name']} 可选模板{$sel}个 分类链路OK 价格OK → 可上架（dry-run 不执行）"); continue; }
    // 条件更新防并发：仅 status=0 时上架
    $st = $pdo->prepare("UPDATE ddwx_photo_theme SET status=1,updatetime=? WHERE id=? AND aid=? AND status=0");
    $st->execute([time(), $tid, $AID]);
    if ($st->rowCount() > 0) { $ok++; clog("OK   [{$no}/" . count($rows) . "] #{$tid} {$t['name']} 已上架（可选模板{$sel}个）进度: 完成{$ok} 拦截{$skip} 剩余" . (count($rows) - $no)); }
    else { $skip++; clog("SKIP [{$no}/" . count($rows) . "] #{$tid} 状态已变化（并发保护）"); }
}
clog('SUMMARY 可上架/已上架=' . $ok . ' 拦截跳过=' . $skip);
foreach ($reasons as $r) clog('  拦截原因: ' . $r);
clog('AFTER ' . counts($pdo, $AID));
if (is_file($LOG)) @chown($LOG, 'www'); @chgrp($LOG, 'www');