<?php
/**
 * 页面设计：AI照相馆首页装修重建（designerpage#136）
 * 全部使用平台原装组件（banner/menu/text/pictures），数据来自 ddwx_photo_template 实时生成，
 * 链接为平台 H5 外链格式 url::https://...（App.vue goto 原生支持：H5 直跳/小程序 webView）
 * 标题文案取自「后台 - 系统 - 系统设置 - 商家名称」，未在源码里写死品牌；未配置时回落中性文案
 * 用法：php dp_rebuild.php build   # 备份原 content 并写入新装修
 *       php dp_rebuild.php restore # 恢复最近一次备份
 */
$c = include '/home/www/ai.eivie.cn/config.php';
$pdo = new PDO('mysql:host='.$c['hostname'].';port='.($c['hostport'] ?: 3306).';dbname='.$c['database'].';charset=utf8mb4', $c['username'], $c['password']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$action = $argv[1] ?? 'build';
$PAGE = 136;
$HOST = 'https://ai.eivie.cn';

/* 品牌名：后台 - 系统 - 系统设置 - 商家名称（本脚本直连 PDO，未引导框架，故按同名同口径取值） */
$pageTitle = 'AI照相馆';
$brandRow = $pdo->query('SELECT name FROM ddwx_admin_set WHERE aid=1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
if ($brandRow && trim((string)$brandRow['name']) !== '') $pageTitle = trim($brandRow['name']).'照相馆';

if ($action === 'restore') {
    $bk = glob(__DIR__.'/dp136_backup_*.json');
    if (!$bk) { echo "无备份\n"; exit(1); }
    sort($bk);
    $data = json_decode(file_get_contents(end($bk)), true);
    $st = $pdo->prepare('UPDATE ddwx_designerpage SET content=?, pageinfo=?, name=?, updatetime=? WHERE id=?');
    $st->execute([$data['content'], $data['pageinfo'], $data['name'], time(), $PAGE]);
    echo "已恢复备份 ".basename(end($bk))."\n";
    exit(0);
}

/* ---------- 模板数据（与 ApiPhoto/templates 同口径） ---------- */
$tpls = $pdo->query("SELECT id,name,cover,media_type,charge_mode,price,point_price FROM ddwx_photo_template WHERE aid=1 AND status=1 ORDER BY sort DESC,id")->fetchAll(PDO::FETCH_ASSOC);
if (!$tpls) { echo "无模板数据\n"; exit(1); }
$cover = function ($cv) { global $HOST; if (!$cv) return ''; return preg_match('~^https?://~', $cv) ? $cv : $HOST.'/'.$cv; };
$priceTx = function ($t) {
    if ($t['charge_mode'] === 'point') return intval($t['point_price']).'点';
    $n = floatval($t['price']);
    return $n > 0 ? '¥'.number_format($n, 2) : '免费';
};

/* ---------- 组件骨架（键集与线上真实样例一致） ---------- */
$base = ['quanxian' => ['all' => true], 'platform' => ['all' => true], 'mendian' => ['all' => true], 'mendian_sort' => 'sort'];
$bid = function ($i) { return 'M' . (intdiv(intval(microtime(true) * 1000), 1) + $i) . rand(100, 999); };
$blocks = [];

/* 1. 欢迎标题 */
$blocks[] = ['id' => $bid(1), 'temp' => 'text', 'params' => $base + [
    'content' => $pageTitle, 'bgcolor' => '#FFFFFF', 'fontsize' => 24, 'lineheight' => 20,
    'letter_spacing' => 1, 'bgpic' => '', 'align' => 'center', 'color' => '#333333',
    'margin_x' => 0, 'margin_y' => 14, 'padding_x' => 5, 'padding_y' => 5,
    'hrefurl' => '', 'fontbold' => true, 'showcontent' => $pageTitle,
    'background' => '#FFFFFF', 'bgmode' => 2,
], 'other' => '', 'content' => ''];

/* 2. banner 轮播：精选样片（苗银写真/汉服/相册视频/免费体验） */
$pick = [4, 29, 12, 7];
$bannerData = []; $i = 1;
foreach ($tpls as $t) {
    if (!in_array($t['id'], $pick) || !$t['cover']) continue;
    $bannerData[] = ['id' => 'B00000000000' . str_pad($i, 2, '0', STR_PAD_LEFT), 'imgurl' => $cover($t['cover']),
        'hrefurl' => 'url::'.$HOST.'/h5/photo/template.html?id=' . $t['id']];
    $i++;
}
$blocks[] = ['id' => $bid(2), 'temp' => 'banner', 'params' => $base + [
    'shape' => '', 'align' => 'center', 'bgcolor' => 'rgba(255, 255, 255, 1)', 'margin_x' => 12, 'margin_y' => 10,
    'padding_x' => 0, 'padding_y' => 0, 'height' => 175, 'borderradius' => 12, 'dotSite' => 8,
    'indicatordots' => 1, 'indicatorcolor' => '#edeef0', 'indicatoractivecolor' => 'rgba(255, 68, 68, 1)',
    'interval' => 5, 'previous_margin' => 0, 'next_margin' => 0, 'background' => '#FFFFFF', 'bgmode' => 2,
], 'data' => $bannerData, 'other' => '', 'content' => ''];

/* 3. menu 图文导航（1 行 4 个：创作/作品/免费体验/隐私协议） */
$menuItems = [
    ['imgurl' => $HOST.'/static/img/camera.png', 'text' => '开始创作', 'hrefurl' => 'url::'.$HOST.'/h5/photo/index.html'],
    ['imgurl' => $HOST.'/static/img/my.png', 'text' => '我的作品', 'hrefurl' => 'url::'.$HOST.'/h5/photo/index.html?tab=mine'],
    ['imgurl' => $HOST.'/static/img/play.png', 'text' => '免费体验', 'hrefurl' => 'url::'.$HOST.'/h5/photo/template.html?id=7'],
    ['imgurl' => $HOST.'/static/img/lock.png', 'text' => '隐私协议', 'hrefurl' => 'url::'.$HOST.'/h5/photo/privacy.html'],
];
$menuData = []; $mi = 1;
foreach ($menuItems as $m) { $menuData[] = ['id' => 'F00000000000' . str_pad($mi, 2, '0', STR_PAD_LEFT)] + $m + ['color' => '#666666', 'hrefname' => '']; $mi++; }
$blocks[] = ['id' => $bid(3), 'temp' => 'menu', 'params' => $base + [
    'num' => '4', 'radius' => '50', 'fontsize' => '12', 'fontheight' => '28', 'pernum' => '4',
    'bgcolor' => '#ffffff', 'margin_x' => '10', 'margin_y' => '0', 'padding_x' => '10', 'padding_y' => '8',
    'iconsize' => '40', 'showicon' => '1', 'showline' => '0', 'showtitle' => '0', 'title' => '',
    'titlesize' => '14', 'titlecolor' => '#333333', 'boxradius' => '10',
    'newdata' => [$menuData], 'newdata_linenum' => 1,
], 'data' => $menuData, 'other' => '', 'content' => ''];

/* 4. 栏目标题「热门模板」 */
$blocks[] = ['id' => $bid(4), 'temp' => 'text', 'params' => $base + [
    'content' => '热门模板', 'bgcolor' => '#FFFFFF', 'fontsize' => 17, 'lineheight' => 20,
    'letter_spacing' => 0, 'bgpic' => '', 'align' => 'left', 'color' => '#333333',
    'margin_x' => 12, 'margin_y' => 6, 'padding_x' => 2, 'padding_y' => 5,
    'hrefurl' => '', 'fontbold' => true, 'showcontent' => '热门模板',
    'background' => '#FFFFFF', 'bgmode' => 2,
], 'other' => '', 'content' => ''];

/* 5. pictures 模板橱窗：全部上架模板（两列），点击进模板详情页 */
$picData = []; $pi = 1;
foreach ($tpls as $t) {
    if (!$t['cover']) continue;
    $picData[] = ['id' => 'PS0000000000' . str_pad($pi, 2, '0', STR_PAD_LEFT), 'imgurl' => $cover($t['cover']),
        'hrefurl' => 'url::'.$HOST.'/h5/photo/template.html?id=' . $t['id'],
        'option' => '0', 'gototype' => '0', 'hrefname' => $t['name'].'>'.$priceTx($t)];
    $pi++;
}
$blocks[] = ['id' => $bid(5), 'temp' => 'pictures', 'params' => $base + [
    'style' => '2', 'bgcolor' => '#FFFFFF', 'margin_x' => 12, 'margin_y' => 8, 'padding_x' => 0, 'padding_y' => 0,
    'background' => '#FFFFFF', 'bgmode' => 2,
], 'data' => $picData, 'other' => '', 'content' => ''];

/* 6. 合规声明 */
$blocks[] = ['id' => $bid(6), 'temp' => 'text', 'params' => $base + [
    'content' => '本服务生成内容由人工智能（AI）产生', 'bgcolor' => '#FFFFFF', 'fontsize' => 12, 'lineheight' => 18,
    'letter_spacing' => 0, 'bgpic' => '', 'align' => 'center', 'color' => '#999999',
    'margin_x' => 0, 'margin_y' => 12, 'padding_x' => 5, 'padding_y' => 8,
    'hrefurl' => 'url::'.$HOST.'/h5/photo/privacy.html', 'fontbold' => false,
    'showcontent' => '本服务生成内容由人工智能（AI）产生', 'background' => '#FFFFFF', 'bgmode' => 2,
], 'other' => '', 'content' => ''];

$content = json_encode($blocks, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$pageinfo = json_encode([[ 'id' => 'M0000000000000', 'temp' => 'topbar', 'params' => [
    'title' => $pageTitle, 'bgcolor' => 'rgba(255, 255, 255, 1)', 'quanxian' => ['all' => true],
    'fufei' => '0', 'showgg' => '0', 'guanggao' => '', 'hrefurl' => '/pages/index/index',
    'ggrenqun' => ['0' => true], 'cishu' => '0', 'NavColorType' => '0', 'NavFontColor' => '0', 'bgmode' => '0',
]]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$row = $pdo->query('SELECT content,pageinfo,name FROM ddwx_designerpage WHERE id='.$PAGE)->fetch(PDO::FETCH_ASSOC);
if (!$row) { echo "页面不存在\n"; exit(1); }

$bkFile = __DIR__.'/dp136_backup_'.date('Ymd_His').'.json';
file_put_contents($bkFile, json_encode(['content' => $row['content'], 'pageinfo' => $row['pageinfo'], 'name' => $row['name']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

$st = $pdo->prepare('UPDATE ddwx_designerpage SET content=?, pageinfo=?, name=?, updatetime=? WHERE id=?');
$st->execute([$content, $pageinfo, $pageTitle, time(), $PAGE]);
echo "OK 备份=".basename($bkFile)." blocks=".count($blocks)." 橱窗=".count($picData)." 轮播=".count($bannerData)."\n";
