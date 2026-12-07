<?php
/**
 * AI照相馆 — 下架无封面 photo 模板批量补齐封面样片并逐个上架（幂等 CLI）
 * ----------------------------------------------------------------------
 * 目标范围：ddwx_photo_template aid=1 AND media_type='photo' AND status=0
 *           AND (cover IS NULL OR cover='')
 * 生图链路：Kie Jobs API gpt-image-2-image-to-image（与 PhotoBatchRun 同链路，
 *           平台 kie 密钥按量实扣；模板 workflow_id 同源=国风参考图生图_kie_gpt-image-2）
 * 参考图  ：upload/1/photo_batch_pool/pool_model_1.jpg（既有模特池，用户已确认）
 * 节奏    ：生成一张 → 立即下载落盘 → 回写 cover + status=1 上架 → 下一个
 * 提示词  ：保脸头部 + 模特特征硬约束（防外国人坑）+ 三核心原则（色调克制/空间留白/
 *           材质真实，已含则不重复追加）+ 负向约束尾部；保留原题材/服装/场景语义
 * 回写    ：params_map 回写优化后提示词（用户已确认）；占位符模板（{gender}等运行时
 *           填充语义）仅本次调用填充具体值，不回写 params_map
 * 保护    ：失败保持 status=0 与 cover 原状继续下一个；余额类错误连续 3 次自动中止；
 *           更新带 status=0 AND cover='' 条件防并发/重复；已有封面或已上架自动跳过
 * 用法    ：php install/photo_cover_fill.php --dry-run            仅输出优化前后对照
 *           php install/photo_cover_fill.php --only=1242          单模板试点
 *           php install/photo_cover_fill.php --limit=10           顺序前 N 个
 *           php install/photo_cover_fill.php                      全量顺序执行
 *           可选 --start=ID 从指定 id 起（含）
 */
namespace think;

if (PHP_SAPI !== 'cli') exit('CLI only');
define('MN', 'index');
define('ROOT_PATH', dirname(__DIR__) . '/');
define('PRE_URL', 'https://ai.eivie.cn');
require ROOT_PATH . 'vendor/autoload.php';
$app = new App();
$app->initialize();

use think\facade\Db;

// ---------- 参数 ----------
$opt = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) $opt[$m[1]] = isset($m[2]) ? $m[2] : true;
}
$dryRun = isset($opt['dry-run']);
$only   = isset($opt['only']) ? intval($opt['only']) : 0;
$limit  = isset($opt['limit']) ? max(1, intval($opt['limit'])) : 0;
$start  = isset($opt['start']) ? intval($opt['start']) : 0;

$AID      = 1;
$MODEL_ID = 'gpt-image-2-image-to-image';   // ai_model id=59，用户确认沿用
$REF_REL  = 'upload/1/photo_batch_pool/pool_model_1.jpg';
$FACE     = '黑色长发中分披肩、鹅蛋脸、眉目温婉知性的年轻东方女性'; // 模特池 task#9/#10 face 原文
$FACE_HARD = '人物为东亚中国面孔，与参考图为同一人，外貌特征：' . $FACE . '；严禁生成欧美外国人、混血长相。';
$THREE = '色调克制：全图低饱和、统一色系，主色不超过3种，无浓艳大红大绿、无霓虹色、无过曝与重滤镜感。'
       . '空间留白：人物占画面约三分之一至二分之一，保留大面积负空间，背景元素不超过3类，构图简洁、不堆砌道具、无杂乱前景。'
       . '材质真实：面料织纹与场景材质细节真实可辨，无塑料感、无油画涂抹感、无过度磨皮与假HDR。';
$NEG = '避免高饱和、避免拥挤构图、避免面部遮挡、避免塑料与涂抹质感。';
// 占位符模板（1227~1231 形象分析改造）运行时填充值：仅本次生图调用，不回写
$PLACEHOLDER_FILL = [
    'gender' => '年轻东方女性', 'face' => '鹅蛋脸', 'hair' => '黑色长发中分披肩',
    'makeup' => '干净清透淡妆',
    'outfit' => [1227 => '米白衬衫与卡其直筒裤', 1228 => '奶油色针织开衫与浅色半裙', 1229 => '黑灰西装质感简约单品', 1230 => '浅色卫衣与百褶裙', 1231 => '剪裁利落的深色西装'],
    'colors' => [1227 => '米白与卡其低饱和色系', 1228 => '奶油奶茶色系', 1229 => '黑白灰冷调色系', 1230 => '清浅低饱和色系', 1231 => '深灰与米白职场色系'],
];
$SAVE_DIR = 'upload/' . $AID . '/photo_cover_fill/';
$LOG_FILE = ROOT_PATH . 'runtime/cover_fill_log.txt';

function clog($msg) {
    global $LOG_FILE;
    $line = '[' . date('m-d H:i:s') . '] ' . $msg . "\n";
    @file_put_contents($LOG_FILE, $line, FILE_APPEND);
    echo $line;
}

/** 提示词优化：保脸硬约束插入 + 三原则补齐 + 负向尾部；占位符仅调用时填充 */
function optimizePrompt($tplId, $prompt, &$isPlaceholder) {
    global $FACE_HARD, $THREE, $NEG, $PLACEHOLDER_FILL;
    $isPlaceholder = (bool)preg_match('/\{[a-z_]+\}/', $prompt);
    if ($isPlaceholder) {
        $prompt = preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($tplId, $PLACEHOLDER_FILL) {
            $k = $m[1];
            if (!isset($PLACEHOLDER_FILL[$k])) return $m[0]; // 未知占位符保留→后续校验拦截
            $v = $PLACEHOLDER_FILL[$k];
            return is_array($v) ? (isset($v[$tplId]) ? $v[$tplId] : reset($v)) : $v;
        }, $prompt);
        if (preg_match('/\{[a-z_]+\}/', $prompt)) return null; // 仍有未填充占位符：不可生图
    }
    // 保脸硬约束：插在首个句号后（保脸头部之后）；无句号则前置
    if (mb_strpos($prompt, '严禁生成欧美外国人') === false) {
        $pos = mb_strpos($prompt, '。');
        if ($pos !== false && $pos < 160) {
            $prompt = mb_substr($prompt, 0, $pos + 1) . $FACE_HARD . mb_substr($prompt, $pos + 1);
        } else {
            $prompt = $FACE_HARD . $prompt;
        }
    }
    if (mb_strpos($prompt, '色调克制') === false) $prompt .= $THREE;
    if (mb_strpos($prompt, '避免高饱和') === false) $prompt .= $NEG;
    return $prompt;
}

// ---------- Kie Jobs API（与 PhotoBatchRun 同契约） ----------
function kieCreate($key, $model, $input) {
    $ch = curl_init('https://api.kie.ai/api/v1/jobs/createTask');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'input' => $input], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $j = $raw ? json_decode($raw, true) : null;
    if ($code != 200 || !is_array($j) || intval($j['code'] ?? 0) != 200 || empty($j['data']['taskId'])) {
        return ['status' => false, 'msg' => 'createTask http=' . $code . ' ' . mb_substr((string)$raw, 0, 200)];
    }
    return ['status' => true, 'taskId' => $j['data']['taskId']];
}
function kiePoll($key, $taskId, $maxSec = 600) {
    $t0 = time();
    while (time() - $t0 < $maxSec) {
        sleep(4);
        $ch = curl_init('https://api.kie.ai/api/v1/jobs/recordInfo?taskId=' . urlencode($taskId));
        curl_setopt_array($ch, [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $j = $raw ? json_decode($raw, true) : null;
        if ($code != 200 || !is_array($j) || intval($j['code'] ?? 0) != 200) continue;
        $d = $j['data'] ?? [];
        $state = (string)($d['state'] ?? '');
        if ($state === 'success') {
            $rj = json_decode((string)($d['resultJson'] ?? ''), true);
            $urls = is_array($rj) ? ($rj['resultUrls'] ?? []) : [];
            return ['status' => true, 'urls' => array_values(array_filter(array_map('strval', is_array($urls) ? $urls : [])))];
        }
        if ($state === 'fail') {
            return ['status' => false, 'msg' => 'kie fail ' . (string)($d['failCode'] ?? '') . ' ' . mb_substr((string)($d['failMsg'] ?? ''), 0, 200)];
        }
    }
    return ['status' => false, 'msg' => 'poll timeout'];
}
function kieDownload($urls, $savePath) {
    foreach ((array)$urls as $u) {
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
        $bin = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code == 200 && $bin !== false && strlen($bin) > 1024 && (substr($bin, 0, 4) === "\x89PNG" || substr($bin, 0, 2) === "\xFF\xD8")) {
            return file_put_contents($savePath, $bin) !== false ? strlen($bin) : false;
        }
    }
    return false;
}
function isBalanceErr($msg) {
    return (bool)preg_match('/insufficient|arrearage|quota|欠费|余额/i', (string)$msg);
}

// ---------- 前置 ----------
$KEY = Db::name('ai_provider')->where('aid', $AID)->where('code', 'kie')->where('status', 1)->value('api_key');
if (!$KEY) { clog('ABORT kie 密钥未配置'); exit(1); }
if (!is_file(ROOT_PATH . $REF_REL)) { clog('ABORT 参考图不存在 ' . $REF_REL); exit(1); }
if (!is_dir(ROOT_PATH . $SAVE_DIR)) { @mkdir(ROOT_PATH . $SAVE_DIR, 0755, true); @chown(ROOT_PATH . $SAVE_DIR, 'www'); @chgrp(ROOT_PATH . $SAVE_DIR, 'www'); }

$base = Db::name('photo_template')->where('aid', $AID)->where('media_type', 'photo')
    ->fieldRaw('COUNT(*) total, SUM(status=0 AND (cover IS NULL OR cover="")) target, SUM(status=1) on_shelf')->find();
clog('BASELINE photo总数=' . $base['total'] . ' 目标(下架无封面)=' . $base['target'] . ' 已上架=' . $base['on_shelf'] . ($dryRun ? ' [DRY-RUN]' : ''));

$q = Db::name('photo_template')->where('aid', $AID)->where('media_type', 'photo')
    ->where('status', 0)->where(function ($w) { $w->whereNull('cover')->whereOr('cover', ''); });
if ($only > 0) $q->where('id', $only);
if ($start > 0) $q->where('id', '>=', $start);
$rows = $q->order('id asc')->select()->toArray();
if ($limit > 0) $rows = array_slice($rows, 0, $limit);
clog('PLAN 本次处理 ' . count($rows) . ' 个模板');

$done = 0; $fail = 0; $skip = 0; $consecutiveBalance = 0; $idx = 0;
foreach ($rows as $tpl) {
    $idx++;
    $tid = intval($tpl['id']);
    $tag = '[' . $idx . '/' . count($rows) . '] #' . $tid . ' ' . $tpl['name'];
    // 幂等复查：执行时点仍须 下架+无封面
    $now = Db::name('photo_template')->where('id', $tid)->where('aid', $AID)->field('status,cover')->find();
    if (!$now || intval($now['status']) !== 0 || (string)$now['cover'] !== '') { $skip++; clog('SKIP ' . $tag . ' 状态已变化'); continue; }
    if (empty($tpl['workflow_id']) || empty($tpl['params_map'])) { $fail++; clog('FAIL ' . $tag . ' 缺工作流或params_map，不可生图，保持下架'); continue; }
    $pm = json_decode((string)$tpl['params_map'], true);
    $origPrompt = is_array($pm) && isset($pm['prompt']) ? (string)$pm['prompt'] : '';
    if ($origPrompt === '') { $fail++; clog('FAIL ' . $tag . ' params_map 无 prompt，保持下架'); continue; }
    $isPlaceholder = false;
    $prompt = optimizePrompt($tid, $origPrompt, $isPlaceholder);
    if ($prompt === null) { $fail++; clog('FAIL ' . $tag . ' 含未知占位符无法填充，保持下架待处理'); continue; }

    if ($dryRun) {
        echo json_encode(['id' => $tid, 'name' => $tpl['name'], 'placeholder' => $isPlaceholder,
            'before' => $origPrompt, 'after' => $prompt], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
        $done++;
        continue;
    }

    $t0 = microtime(true);
    // 唯一输入副本（防 Kie 按 URL 缓存），属主 www
    $inRel = $SAVE_DIR . 'input_tpl_' . $tid . '_' . date('Ymd_His') . '.jpg';
    if (!@copy(ROOT_PATH . $REF_REL, ROOT_PATH . $inRel)) { $fail++; clog('FAIL ' . $tag . ' 参考图拷贝失败'); continue; }
    @chmod(ROOT_PATH . $inRel, 0644); @chown(ROOT_PATH . $inRel, 'www'); @chgrp(ROOT_PATH . $inRel, 'www');
    $imgUrl = PRE_URL . '/' . $inRel;
    $ch = curl_init($imgUrl);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 15]);
    curl_exec($ch); $hc = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($hc != 200) { $fail++; clog('FAIL ' . $tag . ' 输入图公网不可达 http=' . $hc); continue; }

    clog('GEN  ' . $tag . ' 提交 Kie ' . $MODEL_ID . '（3:4 2K）');
    $payload = ['prompt' => $prompt, 'images' => [$imgUrl], 'aspect_ratio' => '3:4', 'resolution' => '2K'];
    $c = kieCreate($KEY, $MODEL_ID, $payload);
    if (!$c['status']) {
        $fail++; clog('FAIL ' . $tag . ' ' . $c['msg']);
        if (isBalanceErr($c['msg'])) { $consecutiveBalance++; } else { $consecutiveBalance = 0; }
        if ($consecutiveBalance >= 3) { clog('ABORT 余额类错误连续3次，自动暂停，请充值后重跑（幂等续接）'); exit(2); }
        continue;
    }
    $p = kiePoll($KEY, $c['taskId']);
    if (!$p['status']) {
        $fail++; clog('FAIL ' . $tag . ' ' . $p['msg']);
        if (isBalanceErr($p['msg'])) { $consecutiveBalance++; } else { $consecutiveBalance = 0; }
        if ($consecutiveBalance >= 3) { clog('ABORT 余额类错误连续3次，自动暂停，请充值后重跑（幂等续接）'); exit(2); }
        continue;
    }
    $consecutiveBalance = 0;
    $ext = 'png';
    $saveRel = $SAVE_DIR . 'cover_tpl_' . $tid . '_' . date('Ymd_His') . '.' . $ext;
    $n = kieDownload($p['urls'], ROOT_PATH . $saveRel);
    if ($n === false) { // 一次重试（同 PhotoBatchRun 范式）
        $saveRel = $SAVE_DIR . 'cover_tpl_' . $tid . '_' . date('Ymd_His') . '_r.jpg';
        $n = kieDownload($p['urls'], ROOT_PATH . $saveRel);
    }
    if ($n === false) { $fail++; clog('FAIL ' . $tag . ' 成品下载失败，保持下架'); continue; }
    @chmod(ROOT_PATH . $saveRel, 0644); @chown(ROOT_PATH . $saveRel, 'www'); @chgrp(ROOT_PATH . $saveRel, 'www');

    // 回写：cover + status=1 上架（+params_map 优化回写；占位符模板不回写保 C 端动态语义）
    $upd = ['cover' => $saveRel, 'status' => 1, 'updatetime' => time()];
    if (!$isPlaceholder) {
        $pm['prompt'] = $prompt;
        $upd['params_map'] = json_encode($pm, JSON_UNESCAPED_UNICODE);
    }
    $aff = Db::name('photo_template')->where('id', $tid)->where('aid', $AID)
        ->where('status', 0)->where(function ($w) { $w->whereNull('cover')->whereOr('cover', ''); })->update($upd);
    if ($aff < 1) { $fail++; clog('FAIL ' . $tag . ' 回写未生效（并发保护），封面文件保留 ' . $saveRel); continue; }
    // 缩略图增量挂接（PhotoThumb 契约，失败不阻断）
    try { \app\common\PhotoThumb::ensure($saveRel); } catch (\Throwable $e) { clog('WARN 缩略图生成失败 ' . $e->getMessage()); }
    $done++;
    $elapsed = round(microtime(true) - $t0, 1);
    clog('OK   ' . $tag . ' 已上架 cover=' . $saveRel . ' (' . round($n / 1048576, 2) . 'MB, ' . $elapsed . 's)'
        . ' 进度: 完成' . $done . ' 失败' . $fail . ' 跳过' . $skip . ' 剩余' . (count($rows) - $idx));
}

$after = Db::name('photo_template')->where('aid', $AID)->where('media_type', 'photo')
    ->fieldRaw('COUNT(*) total, SUM(status=0 AND (cover IS NULL OR cover="")) target, SUM(status=1) on_shelf')->find();
clog('SUMMARY 完成' . $done . ' 失败' . $fail . ' 跳过' . $skip
    . ' | 计数对照: photo总数 ' . $base['total'] . '→' . $after['total']
    . ' 目标剩余 ' . $base['target'] . '→' . $after['target']
    . ' 已上架 ' . $base['on_shelf'] . '→' . $after['on_shelf']);
exit($fail > 0 && $done === 0 ? 1 : 0);