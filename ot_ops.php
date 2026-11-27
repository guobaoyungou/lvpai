<?php
/**
 * 猫头音模板中心运维任务（crontab）
 * 用法: php ot_ops.php cleanup|reconcile
 * cleanup: 照片保留30天/视频保留90天，到期删除文件并标记（isdel=1 保留订单行供财务对账）
 * reconcile: 孤儿预扣（status=1/2 超30分钟无job且引擎无对应任务）→ 失败退点
 */
define("ROOT_PATH", "/home/www/ai.eivie.cn/");
define("PRE_URL", "https://ai.eivie.cn");
require ROOT_PATH . "vendor/autoload.php";
$app = new \think\App(ROOT_PATH); $app->initialize();
use think\facade\Db;
$task = isset($argv[1]) ? $argv[1] : '';
$now = time();

function delFile($val) {
    $val = trim((string)$val);
    if ($val === '') return;
    $vals = ($val[0] === '[') ? (json_decode($val, true) ?: []) : [$val];
    foreach ($vals as $v) {
        $v = trim((string)$v);
        if ($v === '') continue;
        $path = preg_replace('/^https?:\/\/[^\/]+\//i', '', $v);
        if (strpos($path, 'index.php?s=/ApiPhotoWebhook/photoUrl') !== false) {
            $q = []; parse_str((string)parse_url($v, PHP_URL_QUERY), $q);
            $path = isset($q['p']) ? (string)$q['p'] : '';
        }
        if ($path === '' || strpos($path, '..') !== false) continue;
        $f = ROOT_PATH . ltrim($path, '/');
        if (is_file($f)) @unlink($f);
    }
}

if ($task === 'cleanup') {
    $n = 0;
    // 已完成/失败订单：照片30天、视频90天（按 finish_time）
    $rows = Db::name('photo_order')->where('isdel', 0)->whereIn('status', [3, 4, 5])
        ->where('finish_time', '>', 0)->select()->toArray();
    foreach ($rows as $o) {
        $age = $now - intval($o['finish_time']);
        $photoExpired = $age > 30 * 86400;
        $videoExpired = $age > 90 * 86400;
        if (!$photoExpired && !$videoExpired) continue;
        if ($photoExpired) delFile($o['source_image']);
        if ($videoExpired || $photoExpired) { delFile($o['output_image']); delFile($o['output_video']); }
        Db::name('photo_order')->where('id', $o['id'])->update(['isdel' => 1, 'deletetime' => $now]);
        $n++;
    }
    // 孤儿私有上传文件（无订单引用且超7天）
    $base = ROOT_PATH . 'upload/ot_private/';
    if (is_dir($base)) {
        foreach (glob($base . '*', GLOB_ONLYDIR) as $mdir) {
            foreach (glob($mdir . '/*') as $f) {
                if (is_file($f) && filemtime($f) < $now - 7 * 86400) {
                    $rel = str_replace(ROOT_PATH, '', $f);
                    $used = Db::name('photo_order')->where('source_image', 'like', '%' . basename($f) . '%')->count();
                    if (!$used) @unlink($f);
                }
            }
        }
    }
    echo "CLEANUP done expired_orders=$n\n";
} elseif ($task === 'reconcile') {
    $n = 0;
    $rows = Db::name('photo_order')->whereIn('status', [1, 2])
        ->where('trigger_time', '>', 0)->where('trigger_time', '<', $now - 1800)
        ->where('point_cost', '>', 0)->where('refund_status', 0)->select()->toArray();
    foreach ($rows as $o) {
        // 引擎有任务则交给 status 对账恢复；这里只处理引擎无任务的孤儿
        $job = \photo\NodeToolClient::findRecentJob($o['aid'], $o['workflow_id'], $o['trigger_time']);
        if ($job) continue;
        Db::name('photo_order')->where('id', $o['id'])->update(['status' => 4, 'error_msg' => '对账：引擎无对应任务', 'finish_time' => $now]);
        $rs = \app\common\Member::addAiToken($o['aid'], intval($o['mid']), intval($o['point_cost']), 'refund', 'ot_template', intval($o['id']), '对账退点', (string)$o['ordernum']);
        if (is_array($rs) && $rs['status'] == 1) {
            Db::name('photo_order')->where('id', $o['id'])->update(['refund_status' => 1, 'refund_time' => $now, 'status' => 5]);
            $n++;
        } else {
            Db::name('photo_order')->where('id', $o['id'])->update(['refund_status' => 2]);
        }
    }
    echo "RECONCILE done refunded=$n\n";
} else {
    echo "usage: php ot_ops.php cleanup|reconcile\n";
}
