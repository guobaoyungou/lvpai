<?php
/**
 * AI照相馆 · 主题模板批量生成执行器（「php think photo:batchrun --task=N」）
 * ============================================================
 * 由后台「创作 / 批量生成」任务启动（PhotoBatch::start spawn 常驻进程）。
 * 管线（与试点验证版本一致）：
 *   照片池随机抽 1 位模特 → 主题元素×9 姿态库组装 prompt → Kie Jobs API 图生图
 *   （第 1 张单图基准，第 2-N 张链式参考锁同一人物同一妆造）→ 模板入库（幂等）
 *   → 关联主题 → 主题上架。
 * 断点续跑：明细 ddwx_photo_batch_item 实时落库（dup 借首图封面续锁人物）；
 * 状态机：每张图之间检测任务 status——2 暂停中（当前主题完成后转 3 已暂停退出）、
 *   4 停止（立即转 4 退出）；余额类错误连续触发自动转 2（stop_reason 记原因）。
 * 配额：每组（三级分类，无三级则二级）最多 grp_limit 个主题生成上架，
 *   超限明细置跳过（不生成不扣费）。
 * ============================================================
 */
namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

class PhotoBatchRun extends Command
{
    /** 姿态库（9）：全部半身/坐姿近景家族，收敛景别跨度保证人物一致 */
    protected $POSES = [
        ['端坐雅致', '端坐半身像，姿态端庄，双手自然交叠于膝上'],
        ['执物半身', '半身站姿，一手于胸前轻执{E2}，神情温婉'],
        ['回眸浅笑', '半身侧身回眸浅笑，{E2}在身侧'],
        ['坐姿近景', '坐姿近景，一手轻托脸颊浅笑，背景{E1}柔和虚化'],
        ['抚物近景', '半身近景，双手于胸前轻抚{E2}，神态恬静'],
        ['执扇立姿', '半身站姿，双手于胸前持{E2}，仪态优雅'],
        ['案前静品', '端坐案前半身，案上陈列{E2}与{E3}，静雅古典'],
        ['凭栏远眺', '半身倚栏远望，侧脸含笑，{E1}背景柔和虚化'],
        ['灯影半身', '夜幕暖灯下半身站立，手持{E3}，光影氛围浓郁'],
    ];
    protected $HEADS = [
        '中式国风' => '国风古装', '西式浪漫' => '西式婚纱', '复古怀旧' => '复古怀旧风格',
        '自然外景' => '自然外景', '纪实故事' => '纪实电影感', '时尚个性' => '时尚个性',
        '童话梦幻' => '童话梦幻风格', '写真' => '质感个人', '剧情 IP' => '剧情主题风格',
    ];
    protected $TAILS = [
        '中式国风' => '国风古风写实人像', '西式浪漫' => '西式婚纱写实人像', '复古怀旧' => '复古质感写实人像',
        '自然外景' => '自然光写实人像', '纪实故事' => '纪实感写实人像', '时尚个性' => '时尚大片感写实人像',
        '童话梦幻' => '童话感写实人像', '写真' => '生活感写实人像', '剧情 IP' => '故事感写实人像',
    ];
    protected $FALLBACK = [
        '中式国风' => ['中式庭院', '刺绣团扇', '宫灯红绸'],
        '西式浪漫' => ['欧式庄园', '手捧花', '纱幔烛台'],
        '复古怀旧' => ['老式街景', '复古相机', '胶片道具'],
        '自然外景' => ['自然外景', '手捧花束', '草帽'],
        '纪实故事' => ['生活场景', '手写情书', '日常小物'],
        '时尚个性' => ['都市街景', '时尚配饰', '杂志道具'],
        '童话梦幻' => ['梦幻仙境', '童话花环', '星光道具'],
        '写真' => ['居家场景', '咖啡杯', '书本'],
        '剧情 IP' => ['主题布景', '信物道具', '故事感小物'],
    ];
    /** 系列执行顺序（中式国风优先） */
    protected $SERIES_ORDER = [2, 3, 4, 37, 38, 63, 64, 8, 68];

    protected $taskId = 0;
    protected $task = [];
    protected $logFile = '';

    protected function configure()
    {
        $this->setName('photo:batchrun')
            ->addOption('task', null, Option::VALUE_REQUIRED, '任务id')
            ->setDescription('AI照相馆主题模板批量生成执行器');
    }

    protected function execute(Input $input, Output $output)
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');
        // CLI 入口未定义 PRE_URL 时兜底（站点公网域名，供生成输入图的公网 URL）
        if (!defined('PRE_URL')) define('PRE_URL', 'https://ai.eivie.cn');
        $taskId = intval($input->getOption('task'));
        if ($taskId <= 0) { $output->writeln('参数错误：--task=N'); return 1; }
        $this->taskId = $taskId;

        // 文件锁防重入（同一任务不允许两个执行器）
        $lockFile = ROOT_PATH . 'runtime/photo_batch/task_' . $taskId . '.lock';
        $fh = @fopen($lockFile, 'w');
        if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) {
            $output->writeln('photo:batchrun 任务 ' . $taskId . ' 的执行器已在运行');
            return 0;
        }

        $task = Db::name('photo_batch_task')->where('id', $taskId)->find();
        if (!$task) { $output->writeln('任务不存在'); return 1; }
        $this->task = $task;
        // 自写 pid 兑底：Web 启动与 cron 桥接派发均可能漏写，这里以真实运行进程为准
        if (intval($task['status']) === 1 && intval($task['pid']) <= 0) {
            Db::name('photo_batch_task')->where('id', $taskId)->where('pid', 0)->update(['pid' => getmypid()]);
        }
        $this->logFile = $task['log_file'] ?: ('runtime/photo_batch/task_' . $taskId . '.log');
        $aid = intval($task['aid']);

        // 模型校验（须 kie 协议，执行器直调 Jobs API）
        $model = Db::name('ai_model')->where('aid', $aid)->where('id', intval($task['model_id']))->where('status', 1)->find();
        if (!$model || $model['provider'] !== 'kie' || $model['type'] !== 'image') {
            $this->finishBy(2, '模型不可用（须kie协议的图像模型）');
            return 1;
        }
        $prov = Db::name('ai_provider')->where('aid', $aid)->where('code', 'kie')->where('status', 1)->find();
        if (!$prov || empty($prov['api_key'])) {
            $this->finishBy(2, 'kie 密钥未配置');
            return 1;
        }
        $KEY = $prov['api_key'];
        $MODELID = (string)$model['model_id'];
        $ratio = $task['aspect_ratio'] ?: '3:4';
        $resolution = $task['resolution'] ?: '2K';
        $perTheme = max(1, intval($task['per_theme']));
        $grpLimit = max(1, intval($task['grp_limit']));

        // 照片池（相对路径 → 绝对路径校验存在）
        $pool = [];
        $poolArr = json_decode((string)$task['pool_json'], true);
        if (is_array($poolArr)) {
            foreach ($poolArr as $p) {
                $rel = ltrim((string)($p['url'] ?? ''), '/');
                $face = trim((string)($p['face'] ?? ''));
                if ($rel === '' || $face === '') continue;
                if (strpos($rel, '..') !== false) continue;
                if (is_file(ROOT_PATH . $rel)) $pool[] = ['file' => ROOT_PATH . $rel, 'face' => $face];
            }
        }
        if (!$pool) {
            $this->finishBy(2, '模特照片池为空');
            return 1;
        }

        $this->log('WORKER_START task=' . $taskId . ' model=' . $MODELID . ' pool=' . count($pool) . ' grpLimit=' . $grpLimit);
        // 证照模式：任务范围命中「证件照」分类时，为模板批量生成示例封面（明细=模板，非主题）
        if ($this->isIdPhotoMode($task)) {
            return $this->runIdPhotoWorker($aid, $KEY, $MODELID, $ratio, $resolution, $grpLimit, $pool);
        }
        $consecutiveFirstFail = 0;
        $stopNow = false;

        while (true) {
            // 控制检测（主题间隙）
            $ctl = $this->pollControl();
            if ($ctl === 'stop') { $stopNow = true; break; }
            if ($ctl === 'pause') { $this->finishBy(3); $stopNow = true; break; }

            // 取下一条待处理明细（item.id asc = 启动时排定的系列优先序）
            $item = Db::name('photo_batch_item')->where('aid', $aid)->where('task_id', $taskId)
                ->where('status', 0)->order('id asc')->find();
            if (!$item) { break; } // 全部处理完 → 已完成

            $tid = intval($item['theme_id']);
            $tname = (string)$item['theme_name'];
            $secName = (string)$item['series'];
            Db::name('photo_batch_item')->where('id', intval($item['id']))
                ->update(['status' => 1, 'updatetime' => time()]);
            $this->log('THEME_START #' . $tid . ' ' . $tname . ' [' . $secName . ']');

            // 幂等：已关联模板数 >= per_theme 直接上架
            $relCount = intval(Db::name('photo_theme_template')->where('aid', $aid)->where('theme_id', $tid)->count());
            if ($relCount >= $perTheme) {
                Db::name('photo_theme')->where('id', $tid)->update(['status' => 1, 'updatetime' => time()]);
                $this->markItem($item['id'], 2, $perTheme, $perTheme, '已有模板直接上架');
                $this->bumpTask(1, 0, 0);
                $this->log('THEME_SKIP_ONSHELF #' . $tid . ' rel=' . $relCount);
                continue;
            }

            // 配额：每组最多 grp_limit 个主题生成上架（动态统计真实上架数）
            $gid = intval($item['gid']);
            $grpDone = $this->groupDoneCount($aid, $gid);
            if ($grpDone >= $grpLimit) {
                $this->markItem($item['id'], 4, 0, 0, '配额已满（' . $grpDone . '/' . $grpLimit . '）');
                $this->bumpTask(0, 0, 1);
                $this->log('THEME_SKIP_QUOTA #' . $tid . ' ' . $tname . ' gid=' . $gid . ' done=' . $grpDone . '/' . $grpLimit);
                continue;
            }

            // 随机抽 1 位模特 → 唯一公网输入 URL（防 Kie 缓存）
            $pick = $pool[array_rand($pool)];
            $faceDesc = $pick['face'];
            $inFile = ROOT_PATH . 'upload/' . $aid . '/gufeng_tpl/xbatch_input_' . $taskId . '_' . $tid . '.jpg';
            $inRel = 'upload/' . $aid . '/gufeng_tpl/xbatch_input_' . $taskId . '_' . $tid . '.jpg';
            if (!is_dir(dirname($inFile))) @mkdir(dirname($inFile), 0755, true);
            if (!@copy($pick['file'], $inFile)) {
                $this->markItem($item['id'], 3, 0, 0, '模特照片拷贝失败');
                $this->bumpTask(0, 1, 0);
                $this->log('THEME_FAIL #' . $tid . ' copy input fail');
                continue;
            }
            @chmod($inFile, 0644);
            $imgUrl = PRE_URL . '/' . $inRel;
            $ch = curl_init($imgUrl);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 15]);
            curl_exec($ch);
            $hc = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($hc != 200) {
                @unlink($inFile);
                $this->markItem($item['id'], 3, 0, 0, '输入图URL不可达 http=' . $hc);
                $this->bumpTask(0, 1, 0);
                $this->log('THEME_FAIL #' . $tid . ' input url http=' . $hc);
                continue;
            }

            // 主题元素 → prompt 组装（元素词×姿态库×系列风格词）
            $theme = Db::name('photo_theme')->where('aid', $aid)->where('id', $tid)->find();
            $els = $this->parseElems((string)($theme['description'] ?? ''));
            $fb = $this->FALLBACK[$secName] ?? $this->FALLBACK['写真'];
            $E1 = $els[0] ?? $fb[0];
            $E2 = $els[1] ?? $fb[1];
            $E3 = $els[2] ?? $fb[2];
            $head = '将这张人像照片转换为精致的' . ($this->HEADS[$secName] ?? '质感个人') . '写真：严格保持照片中人物的五官、脸型、发型、发色、肤色与身材完全一致，与原图为同一人物，不得修改或美化面部，仅更换服装、配饰与场景。人物面容与发型完整清晰露出，不得用盖头、面纱或手部遮挡面部。';
            $tail = '；竖版手机壁纸构图；' . ($this->TAILS[$secName] ?? '生活感写实人像') . '，精致面容，冷白皮，细腻皮肤质感，精致妆造，发丝清晰，服饰纹理与材质细节清晰，电影级光影，柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。';
            $tailLock = '；竖版手机壁纸构图；' . ($this->TAILS[$secName] ?? '生活感写实人像') . '，细腻皮肤质感，发丝清晰，服饰纹理与材质细节清晰，电影级光影，柔和自然光，景深虚化背景，高清壁纸级画质，8K，AIGC生成。';

            // 9 张循环（dup 幂等 + 链式参考锁同一人物）
            $made = 0;
            $themeErr = '';
            $firstImgFail = false;
            $firstUrl = '';
            $pauseRequested = false;
            foreach ($this->POSES as $pi => [$poseName, $poseTpl]) {
                if ($made >= $perTheme) break;
                $tplName = $tname . '·' . $poseName;
                $dup = Db::query(
                    "SELECT r.template_id FROM ddwx_photo_theme_template r JOIN ddwx_photo_template tp ON tp.id=r.template_id AND tp.aid=r.aid
                     WHERE r.aid=? AND r.theme_id=? AND tp.name=? LIMIT 1", [$aid, $tid, $tplName]);
                if ($dup) {
                    $made++;
                    if ($firstUrl === '') { // 断点续跑：借用已有首图封面锁定人物
                        $cov = Db::name('photo_template')->where('id', intval($dup[0]['template_id']))->value('cover');
                        if ($cov && is_file(ROOT_PATH . $cov)) $firstUrl = PRE_URL . '/' . $cov;
                    }
                    continue;
                }
                $pose = str_replace(['{E1}', '{E2}', '{E3}'], [$E1, $E2, $E3], $poseTpl);
                if ($firstUrl === '') {
                    $prompt = $head . '主角是一位' . $faceDesc . '，画面中：' . $E1 . '，' . $E2 . '，' . $E3 . '，' . $pose . $tail;
                } else {
                    $prompt = '参考提供的两张照片生成写真，两张照片是同一位女性（' . $faceDesc . '）：第一张是人物身份基准，第二张是这位女性已生成的同主题写真造型。请生成与第二张照片完全同一人物的写真：脸型、五官、发型样式（包括刘海）、发色、肤色、身材与服装妆造均与第二张照片保持完全一致，人物必须是同一个人，不得改变面部与发型，仅将姿态与机位景别调整为：' . $pose . '；场景元素：' . $E1 . '，' . $E2 . '，' . $E3 . $tailLock;
                }

                $ok = false;
                $attempt = 0;
                while ($attempt <= 1 && !$ok) {
                    $attempt++;
                    // 每张图之间控制检测（stop 立即退出 / pause 完成当前主题后停）
                    $ctl = $this->pollControl();
                    if ($ctl === 'stop') { @unlink($inFile); $this->finishBy(4); return 0; }
                    if ($ctl === 'pause') { $pauseRequested = true; break; }
                    $imgs = $firstUrl === '' ? [$imgUrl] : [$imgUrl, $firstUrl];
                    $c = $this->kieCreate($KEY, $MODELID, $this->buildI2IPayload($MODELID, $prompt, $imgs, $ratio, $resolution));
                    if (!$c['status']) {
                        $themeErr = $c['msg'];
                        $this->log('  [' . $tplName . '] create fail: ' . $themeErr);
                        if (preg_match('/insufficient|arrearage|quota|欠费|余额/i', $themeErr)) $firstImgFail = true;
                        break;
                    }
                    $p = $this->kiePoll($KEY, $c['taskId']);
                    if (!$p['status']) {
                        $themeErr = $p['msg'];
                        $this->log('  [' . $tplName . '] poll fail: ' . $themeErr);
                        if (preg_match('/insufficient|arrearage|quota|欠费|余额/i', $themeErr)) $firstImgFail = true;
                        continue;
                    }
                    $saveRel = 'upload/' . $aid . '/gufeng_tpl/cover_' . date('Y-m-d') . '_' . $tid . '_' . ($pi + 1) . '.png';
                    $n = $this->kieDownload($p['urls'], ROOT_PATH . $saveRel);
                    if ($n === false) {
                        $saveRel = 'upload/' . $aid . '/gufeng_tpl/cover_' . date('Y-m-d') . '_' . $tid . '_' . ($pi + 1) . '.jpg';
                        $n = $this->kieDownload($p['urls'], ROOT_PATH . $saveRel);
                    }
                    if ($n === false) { $themeErr = 'download fail'; $this->log('  [' . $tplName . '] download fail'); continue; }
                    @chmod(ROOT_PATH . $saveRel, 0644);
                    $exist = Db::name('photo_template')->where('aid', $aid)->where('name', $tplName)->where('category', 'guofeng')->find();
                    if ($exist) {
                        $newId = intval($exist['id']);
                    } else {
                        $newId = intval(Db::name('photo_template')->insertGetId([
                            'aid' => $aid, 'bid' => 0, 'name' => $tplName, 'category' => 'guofeng', 'cate_id' => 4,
                            'location_ids' => '', 'media_type' => 'photo', 'workflow_id' => (string)($theme['fwid'] ?: '754b4b3e05f84b37a60289f12bf58608'),
                            'params_map' => json_encode(['prompt' => $prompt], JSON_UNESCAPED_UNICODE),
                            'cover' => $saveRel, 'price' => floatval($this->task['tpl_price']), 'sort' => 0, 'status' => 1,
                            'point_price' => 0, 'photo_count' => 1, 'charge_mode' => 'money',
                            'createtime' => time(), 'updatetime' => time(),
                        ]));
                        \app\common\PhotoThumb::ensure($saveRel); // 新封面缩略图预生成（移动端提速）
                    }
                    $rel = Db::name('photo_theme_template')->where('aid', $aid)->where('theme_id', $tid)->where('template_id', $newId)->find();
                    if (!$rel) {
                        Db::name('photo_theme_template')->insert(['aid' => $aid, 'theme_id' => $tid, 'template_id' => $newId, 'createtime' => time()]);
                    }
                    $made++;
                    $ok = true;
                    if ($firstUrl === '') $firstUrl = PRE_URL . '/' . $saveRel;
                    $this->log('  OK [' . $tplName . '] #' . $newId . ' ' . $saveRel);
                }
                if ($pauseRequested) break;
                if ($firstImgFail) break;
            }

            @unlink($inFile);
            if ($pauseRequested) { // 暂停：当前主题进度落库后停
                $this->markItem($item['id'], $made >= $perTheme ? 2 : 0, $made, $made, $themeErr);
                if ($made >= $perTheme) $this->bumpTask(1, 0, 0);
                $this->finishBy(3);
                $stopNow = true;
                break;
            }
            if ($made >= $perTheme) {
                Db::name('photo_theme')->where('id', $tid)->update(['status' => 1, 'updatetime' => time()]);
                $this->markItem($item['id'], 2, $made, $made, '');
                $this->bumpTask(1, 0, 0);
                $consecutiveFirstFail = 0;
                $this->log('THEME_DONE #' . $tid . ' ' . $tname . ' 上架');
            } else {
                $this->markItem($item['id'], 3, $made, $made, mb_substr((string)$themeErr, 0, 120));
                $this->bumpTask(0, 1, 0);
                $this->log('THEME_PARTIAL #' . $tid . ' ' . $tname . ' made=' . $made . ' err=' . $themeErr);
                if ($firstImgFail || $made === 0) $consecutiveFirstFail++;
                else $consecutiveFirstFail = 0;
                if ($consecutiveFirstFail >= 3) { // 余额/服务异常：自动转暂停，管理员处理后可继续
                    $this->finishBy(2, '连续失败自动暂停（' . mb_substr((string)$themeErr, 0, 80) . '）');
                    $stopNow = true;
                    break;
                }
            }
        }
        if (!$stopNow) $this->finishBy(5);
        $this->log('WORKER_END task=' . $taskId);
        return 0;
    }

    /** 证照模式判定：任务范围分类（含一级「证件照」或其子级）命中即启用 */
    protected function isIdPhotoMode($task)
    {
        $scope = array_values(array_filter(array_map('intval', explode(',', (string)$task['scope_category_ids']))));
        if (!$scope) return false;
        $aid = intval($task['aid']);
        $names = Db::name('photo_category')->where('aid', $aid)->where('id', 'in', $scope)->column('name');
        return in_array('证件照', $names, true);
    }

    /**
     * 证照模式执行器：明细逐条=证件照模板（item.theme_id 存 template_id），
     * 模特池抽 1 张基准人像 → 按模板 params_map（prompt/spec/bg_color）GPT Image 2 图生图
     * → 成品落盘并写回模板 cover（补齐「缺样片封面」运营待办）。
     * 幂等：cover 已指向 photo_batch_idphoto/ 目录的模板直接跳过；断点续跑安全。
     */
    protected function runIdPhotoWorker($aid, $KEY, $MODELID, $ratio, $resolution, $grpLimit, $pool)
    {
        $taskId = $this->taskId;
        $consecutiveFail = 0;
        while (true) {
            $ctl = $this->pollControl();
            if ($ctl === 'stop') { $this->finishBy(4); $this->log('WORKER_END task=' . $taskId . ' stopped'); return 0; }
            if ($ctl === 'pause') { $this->finishBy(3); $this->log('WORKER_END task=' . $taskId . ' paused'); return 0; }
            $item = Db::name('photo_batch_item')->where('aid', $aid)->where('task_id', $taskId)
                ->where('status', 0)->order('id asc')->find();
            if (!$item) break;
            $tplId = intval($item['theme_id']);
            $tpl = Db::name('photo_template')->where('aid', $aid)->where('id', $tplId)
                ->where('category', 'idphoto')->where('media_type', 'photo')->find();
            if (!$tpl) {
                $this->markItem($item['id'], 4, 0, 0, '模板不存在或已删除');
                $this->bumpTask(0, 0, 1);
                $this->log('TPL_SKIP #' . $tplId . ' 模板不存在');
                continue;
            }
            // 幂等：封面已是本模式生成的成品 → 跳过
            if ((string)$tpl['cover'] !== '' && strpos((string)$tpl['cover'], 'photo_batch_idphoto/') !== false) {
                $this->markItem($item['id'], 4, 1, 1, '封面已生成');
                $this->bumpTask(0, 0, 1);
                $this->log('TPL_SKIP #' . $tplId . ' 封面已生成');
                continue;
            }
            // 配额：每组（二级分类）最多 grp_limit 张
            $gid = intval($item['gid']);
            if ($gid > 0) {
                $grpDone = intval(Db::query("SELECT COUNT(*) AS c FROM ddwx_photo_batch_item i
                    JOIN ddwx_photo_template tp ON tp.id=i.theme_id AND tp.aid=i.aid
                    WHERE i.aid=? AND i.task_id=? AND i.status=2 AND i.gid=? AND tp.cover LIKE 'upload/%photo_batch_idphoto/%'",
                    [$aid, $taskId, $gid])[0]['c'] ?? 0);
                if ($grpDone >= $grpLimit) {
                    $this->markItem($item['id'], 4, 0, 0, '配额已满（' . $grpDone . '/' . $grpLimit . '）');
                    $this->bumpTask(0, 0, 1);
                    $this->log('TPL_SKIP_QUOTA #' . $tplId . ' gid=' . $gid . ' done=' . $grpDone . '/' . $grpLimit);
                    continue;
                }
            }
            $params = json_decode((string)$tpl['params_map'], true);
            if (!is_array($params)) $params = [];
            $basePrompt = trim((string)($params['prompt'] ?? ''));
            if ($basePrompt === '') $basePrompt = '标准证件照人像转换：严格保持参考图人物的面部特征、脸型与五官完全一致，仅整理发型与服装。';
            $bg = trim((string)($params['bg_color'] ?? ''));
            if ($bg === '' && preg_match('/[（(]([蓝白红灰绿])底[）)]/u', (string)$tpl['name'], $mm)) $bg = $mm[1];
            $spec = trim((string)($params['spec'] ?? ''));
            $pick = $pool[array_rand($pool)];
            // 模特池文字特征：作为人种/长相硬约束（图生图模型可能重绘面部，仅靠“保持同一人”不足）
            $faceNote = trim((string)($pick['face'] ?? ''));
            $inFile = ROOT_PATH . 'upload/' . $aid . '/photo_batch_idphoto/input_' . $taskId . '_' . $tplId . '.jpg';
            $inRel = 'upload/' . $aid . '/photo_batch_idphoto/input_' . $taskId . '_' . $tplId . '.jpg';
            if (!is_dir(dirname($inFile))) @mkdir(dirname($inFile), 0755, true);
            if (!@copy($pick['file'], $inFile)) {
                $this->markItem($item['id'], 3, 0, 0, '模特照片拷贝失败');
                $this->bumpTask(0, 1, 0);
                continue;
            }
            @chmod($inFile, 0644);
            $imgUrl = PRE_URL . '/' . $inRel;
            $ch = curl_init($imgUrl);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 15]);
            curl_exec($ch);
            $hc = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($hc != 200) {
                @unlink($inFile);
                $this->markItem($item['id'], 3, 0, 0, '输入图URL不可达 http=' . $hc);
                $this->bumpTask(0, 1, 0);
                $this->log('TPL_FAIL #' . $tplId . ' input http=' . $hc);
                continue;
            }
            $prompt = '将这张人像照片转换为规格证件照成品：' . $basePrompt
                . '严格保持照片中人物的五官、脸型、发型、发色与肤色完全一致，与原图为同一人物，不得美化或改变面部，仅整理服装为深色正装并统一背景。'
                . ($faceNote !== '' ? '人物为东亚中国面孔，与参考图为同一人，外貌特征：' . $faceNote . '；严禁生成欧美外国人、混血长相。' : '')
                . ($bg !== '' ? '背景颜色为' . $bg . '，纯色均匀无渐变无阴影。' : '')
                . ($spec !== '' ? '输出规格遵循' . $spec . '，竖版构图。' : '竖版构图。')
                . '免冠正面，表情自然端正目视镜头，构图居中，头部大小与肩位符合证件照规范，高清画质。';
            $ok = false; $err = ''; $attempt = 0;
            while ($attempt <= 1 && !$ok) {
                $attempt++;
                $ctl2 = $this->pollControl();
                if ($ctl2 === 'stop') { @unlink($inFile); $this->finishBy(4); return 0; }
                if ($ctl2 === 'pause') { @unlink($inFile); $this->finishBy(3); return 0; }
                $c = $this->kieCreate($KEY, $MODELID, $this->buildI2IPayload($MODELID, $prompt, [$imgUrl], $ratio, $resolution));
                if (!$c['status']) { $err = $c['msg']; $this->log('  #' . $tplId . ' create fail: ' . $err); break; }
                $p = $this->kiePoll($KEY, $c['taskId']);
                if (!$p['status']) { $err = $p['msg']; $this->log('  #' . $tplId . ' poll fail: ' . $err); continue; }
                $saveRel = 'upload/' . $aid . '/photo_batch_idphoto/tpl_' . $tplId . '_' . date('Ymd_His') . '.png';
                $n = $this->kieDownload($p['urls'], ROOT_PATH . $saveRel);
                if ($n === false) { $saveRel = 'upload/' . $aid . '/photo_batch_idphoto/tpl_' . $tplId . '_' . date('Ymd_His') . '.jpg'; $n = $this->kieDownload($p['urls'], ROOT_PATH . $saveRel); }
                if ($n === false) { $err = 'download fail'; $this->log('  #' . $tplId . ' download fail'); continue; }
                @chmod(ROOT_PATH . $saveRel, 0644);
                Db::name('photo_template')->where('aid', $aid)->where('id', $tplId)->update(['cover' => $saveRel, 'updatetime' => time()]);
                \app\common\PhotoThumb::ensure($saveRel); // 新封面缩略图预生成（移动端提速）
                $this->markItem($item['id'], 2, 1, 1, '');
                $this->bumpTask(1, 0, 0);
                $this->log('TPL_DONE #' . $tplId . ' ' . $tpl['name'] . ' -> ' . $saveRel);
                $ok = true;
            }
            @unlink($inFile);
            if (!$ok) {
                $this->markItem($item['id'], 3, 0, 0, mb_substr((string)$err, 0, 120));
                $this->bumpTask(0, 1, 0);
                $consecutiveFail++;
                if (preg_match('/insufficient|arrearage|quota|欠费|余额/i', (string)$err) && $consecutiveFail >= 3) {
                    $this->finishBy(2, '连续失败自动暂停（' . mb_substr((string)$err, 0, 80) . '）');
                    $this->log('WORKER_END task=' . $taskId . ' auto-pause');
                    return 0;
                }
            } else {
                $consecutiveFail = 0;
            }
        }
        $this->finishBy(5);
        $this->log('WORKER_END task=' . $taskId . ' all done');
        return 0;
    }

    /**
     * 图生图入参按模型族自适应：
     * - nano-banana 系列（Google 图像编辑，身份保持能力强）：收图字段为 image_urls，
     *   无 resolution 参数，aspect_ratio 仅支持固定枚举（3:4/4:5 等，不支持 2:3）；
     * - 其余（gpt-image / seedream 等）：images + resolution。
     */
    protected function buildI2IPayload($MODELID, $prompt, $imgs, $ratio, $resolution)
    {
        if (strpos((string)$MODELID, 'nano-banana') !== false) {
            $allowed = ['1:1','9:16','16:9','3:4','4:3','3:2','2:3','5:4','4:5','21:9'];
            if (!in_array((string)$ratio, $allowed, true)) {
                $ratio = '3:4';
            }
            return ['prompt' => $prompt, 'image_urls' => $imgs, 'aspect_ratio' => $ratio, 'output_format' => 'png'];
        }
        return ['prompt' => $prompt, 'images' => $imgs, 'aspect_ratio' => $ratio, 'resolution' => $resolution];
    }

    /** 读取任务控制状态：run / pause / stop */
    protected function pollControl()
    {
        $st = intval(Db::name('photo_batch_task')->where('id', $this->taskId)->value('status'));
        if ($st === 2) return 'pause';
        if ($st === 4) return 'stop';
        return 'run';
    }

    /** 终态落库：status + pid=0 + 计数同步 + stop_reason */
    protected function finishBy($status, $reason = '')
    {
        $data = ['status' => $status, 'pid' => 0, 'updatetime' => time()];
        if ($reason !== '') $data['stop_reason'] = mb_substr($reason, 0, 200);
        // fieldRaw 一次声明全部聚合（field()->fieldRaw() 链式会互相覆盖导致 total 键丢失）
        $counts = Db::name('photo_batch_item')->where('aid', intval($this->task['aid']))
            ->where('task_id', $this->taskId)
            ->fieldRaw('COUNT(*) AS total, SUM(status=2) AS done, SUM(status=3) AS fail, SUM(status=4) AS skip')->find();
        if ($counts) {
            $data['total_themes'] = intval($counts['total']);
            $data['done_themes'] = intval($counts['done']);
            $data['fail_themes'] = intval($counts['fail']);
            $data['skip_themes'] = intval($counts['skip']);
        }
        Db::name('photo_batch_task')->where('id', $this->taskId)->update($data);
        if ($reason !== '') $this->log('TASK_STOP status=' . $status . ' reason=' . $reason);
    }

    /** 明细状态落库 */
    protected function markItem($itemId, $status, $made, $covers, $err)
    {
        Db::name('photo_batch_item')->where('id', intval($itemId))->update([
            'status' => intval($status), 'made' => intval($made), 'covers' => intval($covers),
            'err' => mb_substr((string)$err, 0, 250), 'updatetime' => time(),
        ]);
    }

    /** 任务计数自增（done/fail/skip） */
    protected function bumpTask($done, $fail, $skip)
    {
        Db::name('photo_batch_task')->where('id', $this->taskId)->inc('done_themes', intval($done))
            ->inc('fail_themes', intval($fail))->inc('skip_themes', intval($skip))
            ->update(['updatetime' => time()]);
    }

    /** 每组已完成（上架）主题数：三级分类直接上架数（配额语义与试点一致） */
    protected function groupDoneCount($aid, $gid)
    {
        if ($gid <= 0) return 0;
        return intval(Db::query(
            "SELECT COUNT(*) AS c FROM ddwx_photo_theme t
             WHERE t.aid=? AND t.status=1 AND (
                t.id IN (SELECT tc.theme_id FROM ddwx_photo_theme_category tc WHERE tc.aid=? AND tc.category_id=?) )",
            [$aid, $aid, $gid])[0]['c'] ?? 0);
    }

    /** 主题元素拆分（description 顿号/逗号列表 → 词组） */
    protected function parseElems($desc)
    {
        $parts = preg_split('/[、，,。;；]/u', trim((string)$desc));
        return array_values(array_filter(array_map('trim', $parts), function ($s) {
            return $s !== '' && mb_strlen($s) <= 30;
        }));
    }

    protected function log($msg)
    {
        $line = '[' . date('m-d H:i:s') . '] ' . $msg . "\n";
        // 只写文件：spawn 时 stdout 已重定向到同一日志，echo 会双写
        @file_put_contents(ROOT_PATH . $this->logFile, $line, FILE_APPEND);
    }

    /** Kie Jobs API：createTask */
    protected function kieCreate($key, $model, $input)
    {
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

    /** Kie Jobs API：轮询（success 后 resultJson 二次解析取 resultUrls） */
    protected function kiePoll($key, $taskId, $maxSec = 600)
    {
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

    /** 结果落盘（URL 24h 过期须立即下载；PNG/JPG 魔数校验） */
    protected function kieDownload($urls, $savePath)
    {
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
}
