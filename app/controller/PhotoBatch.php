<?php
/**
 * AI照相馆 · 主题模板批量生成任务管理
 * ============================================================
 * 管理批量生成任务的配置（模特照片池/生成范围/分类配额/模型参数）与执行控制。
 * 启动后派发常驻执行器 `php think photo:batchrun --task=N`（app/command/PhotoBatchRun.php）：
 *   每主题 9 张模板（姿态库×主题元素，链式参考锁同一人物）→ 模板入库 → 主题上架；
 *   明细 ddwx_photo_batch_item 实时落库（断点续跑）；每张图之间响应暂停/停止指令；
 *   余额类错误连续触发自动暂停保护。
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class PhotoBatch extends Common
{
    /** 系列执行顺序（中式国风优先；不在表内的系列排最后） */
    protected $SERIES_ORDER = [2, 3, 4, 37, 38, 63, 64, 8, 68];
    /** 任务状态文案：0待启动 1运行中 2暂停中 3已暂停 4已停止 5已完成 */
    protected $STATUS_TEXT = [0 => '待启动', 1 => '运行中', 2 => '暂停中', 3 => '已暂停', 4 => '已停止', 5 => '已完成'];
    /** 明细状态文案：0待处理 1处理中 2完成 3失败 4跳过 */
    protected $ITEM_TEXT = [0 => '待处理', 1 => '处理中', 2 => '完成', 3 => '失败', 4 => '跳过'];

    /** 任务列表 */
    public function index()
    {
        if (request()->isAjax()) {
            $where = [['aid', '=', aid]];
            if (input('param.keyword')) $where[] = ['name', 'like', '%' . input('param.keyword') . '%'];
            $page = max(1, input('param.page/d', 1));
            $limit = min(100, max(1, input('param.limit/d', 15)));
            $count = Db::name('photo_batch_task')->where($where)->count();
            $list = Db::name('photo_batch_task')->where($where)->order('id desc')
                ->page($page, $limit)->select()->toArray();
            $modelIds = array_values(array_unique(array_filter(array_column($list, 'model_id'))));
            $models = $modelIds ? Db::name('ai_model')->where('aid', aid)->where('id', 'in', $modelIds)->column('name', 'id') : [];
            $cateNames = Db::name('photo_category')->where('aid', aid)->column('name', 'id');
            foreach ($list as &$row) {
                $row['model_name'] = isset($models[$row['model_id']]) ? $models[$row['model_id']] : '';
                $poolArr = json_decode((string)$row['pool_json'], true);
                $row['pool_count'] = is_array($poolArr) ? count($poolArr) : 0;
                $row['status_text'] = isset($this->STATUS_TEXT[intval($row['status'])]) ? $this->STATUS_TEXT[intval($row['status'])] : '未知';
                // 执行器探活：运行中但进程已消失（服务器重启/被杀）→ 前端提示可重启
                $row['alive'] = 1;
                if (intval($row['status']) === 1 && intval($row['pid']) > 0 && !@file_exists('/proc/' . intval($row['pid']))) {
                    $row['alive'] = 0;
                }
                $scopeArr = self::csvIds($row['scope_category_ids']);
                if ($scopeArr) {
                    $names = [];
                    foreach ($scopeArr as $cid) {
                        if (isset($cateNames[$cid])) $names[] = $cateNames[$cid];
                    }
                    $scopeText = $names ? implode('、', array_slice($names, 0, 4)) . (count($names) > 4 ? ' 等' : '') : '指定分类';
                } else {
                    $scopeText = '全部未上架主题';
                }
                $row['scope_text'] = $scopeText;
                $row['createtime_text'] = intval($row['createtime']) > 0 ? date('Y-m-d H:i', $row['createtime']) : '';
            }
            unset($row);
            return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $list]);
        }
        return View::fetch();
    }

    /** 新增/编辑（弹窗） */
    public function edit()
    {
        $id = input('param.id/d', 0);
        if ($id) {
            $info = Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->find();
            if (!$info) return json(['status' => 0, 'msg' => '任务不存在']);
        } else {
            $info = ['id' => '', 'name' => '', 'scope_category_ids' => '', 'skip_theme_ids' => '', 'grp_limit' => 1,
                'model_id' => 0, 'aspect_ratio' => '3:4', 'resolution' => '2K', 'tpl_price' => '29.90', 'per_theme' => 9];
        }
        // 分类选项（xm-select 数据源，与主题模板编辑页同源）
        $categories = PhotoCategory::cateOptions();
        // kie 协议图像模型（执行器直调 Kie Jobs API）
        $models = Db::name('ai_model')->where('aid', aid)->where('status', 1)
            ->where('provider', 'kie')->where('type', 'image')->order('id asc')->column('name', 'id');
        // 排除主题下拉：未上架主题
        $themeOptions = Db::name('photo_theme')->where('aid', aid)->where('status', 0)
            ->order('sort desc,id asc')->column('name', 'id');
        // 新增时默认选中首个可用模型（避免必填校验打断提交流程）
        if (!$id && intval($info['model_id']) === 0) {
            $firstModel = array_keys($models);
            $info['model_id'] = $firstModel ? intval($firstModel[0]) : 0;
        }
        // 比例选项预生成（模板 {if} 表达式含冒号字面量会触发 think-template 解析坑）
        $ratioOptions = '';
        foreach (['3:4', '1:1', '9:16', '4:3', '16:9'] as $v) {
            $ratioOptions .= '<option value="' . $v . '"' . ((string)$info['aspect_ratio'] === $v ? ' selected' : '') . '>比例 ' . $v . '</option>';
        }
        // 模特池卡片回显：相对路径拼完整封面 URL（与模板编辑页 cover_url 同规则）
        $poolList = json_decode((string)$info['pool_json'], true) ?: [];
        foreach ($poolList as &$pl) {
            $pl['url'] = isset($pl['url']) ? (string)$pl['url'] : '';
            $pl['face'] = isset($pl['face']) ? (string)$pl['face'] : '';
            $pl['cover_url'] = $pl['url'] !== '' ? PRE_URL . '/' . ltrim($pl['url'], '/') : '';
        }
        unset($pl);
        View::assign([
            'info' => $info,
            'categories' => $categories,
            'selectedScope' => self::csvIds($info['scope_category_ids']),
            'selectedSkip' => self::csvIds($info['skip_theme_ids']),
            'models' => $models,
            'themeOptions' => $themeOptions,
            'ratioOptions' => $ratioOptions,
            'poolList' => $poolList,
        ]);
        return View::fetch();
    }

    /** 保存 */
    public function save()
    {
        $info = input('post.info/a', []);
        $id = intval(isset($info['id']) ? $info['id'] : 0);
        unset($info['id']);
        if ($id > 0) {
            $exists = Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->find();
            if (!$exists) return json(['status' => 0, 'msg' => '任务不存在']);
            if (in_array(intval($exists['status']), [1, 2], true)) {
                return json(['status' => 0, 'msg' => '任务正在运行，请先停止后再编辑']);
            }
        }
        $info['name'] = trim((string)(isset($info['name']) ? $info['name'] : ''));
        if ($info['name'] === '') return json(['status' => 0, 'msg' => '请填写任务名称']);
        if (mb_strlen($info['name']) > 50) return json(['status' => 0, 'msg' => '任务名称不能超过50个字']);
        // 生成范围/排除主题
        $scope = self::csvIds(isset($info['scope_category_ids']) ? $info['scope_category_ids'] : '');
        $skip = self::csvIds(isset($info['skip_theme_ids']) ? $info['skip_theme_ids'] : '');
        $info['scope_category_ids'] = implode(',', $scope);
        $info['skip_theme_ids'] = implode(',', $skip);
        // 模特照片池（相对路径 + 人物特征文字锚点）
        $pool = input('post.pool/a', []);
        $poolData = [];
        foreach ((array)$pool as $p) {
            $url = ltrim(trim((string)(isset($p['url']) ? $p['url'] : '')), '/');
            $face = trim((string)(isset($p['face']) ? $p['face'] : ''));
            if ($url === '' && $face === '') continue;
            if ($url === '' || $face === '') return json(['status' => 0, 'msg' => '模特池：请补全照片与人物特征描述']);
            if (strpos($url, '..') !== false || preg_match('#^(https?:)?//#i', $url)) {
                return json(['status' => 0, 'msg' => '模特池照片须为站内相对路径（如 upload/1/xx.jpg）']);
            }
            $poolData[] = ['url' => $url, 'face' => mb_substr($face, 0, 100)];
        }
        if (!$poolData) return json(['status' => 0, 'msg' => '请至少添加 1 位模特照片并填写人物特征描述']);
        $info['pool_json'] = json_encode($poolData, JSON_UNESCAPED_UNICODE);
        // 模型：须 kie 协议图像模型（执行器直调 Kie Jobs API）
        $modelId = intval(isset($info['model_id']) ? $info['model_id'] : 0);
        $model = Db::name('ai_model')->where('aid', aid)->where('id', $modelId)->where('status', 1)->find();
        if (!$model || $model['provider'] !== 'kie' || $model['type'] !== 'image') {
            return json(['status' => 0, 'msg' => '请选择 kie 协议的图像模型']);
        }
        $info['model_id'] = $modelId;
        // 生成参数
        $ratio = trim((string)(isset($info['aspect_ratio']) ? $info['aspect_ratio'] : '3:4'));
        if (!preg_match('/^\d{1,2}:\d{1,2}$/', $ratio)) return json(['status' => 0, 'msg' => '生成比例格式错误（如 3:4）']);
        $info['aspect_ratio'] = $ratio;
        $resolution = strtoupper(trim((string)(isset($info['resolution']) ? $info['resolution'] : '2K')));
        if (!in_array($resolution, ['1K', '2K', '4K'], true)) return json(['status' => 0, 'msg' => '分辨率仅支持 1K/2K/4K']);
        $info['resolution'] = $resolution;
        $info['grp_limit'] = max(1, min(50, intval(isset($info['grp_limit']) ? $info['grp_limit'] : 1)));
        $info['per_theme'] = max(1, min(9, intval(isset($info['per_theme']) ? $info['per_theme'] : 9)));
        $info['tpl_price'] = round(max(0, floatval(isset($info['tpl_price']) ? $info['tpl_price'] : 29.9)), 2);
        $now = time();
        if ($id > 0) {
            unset($info['status'], $info['pid'], $info['log_file'], $info['stop_reason'],
                $info['total_themes'], $info['done_themes'], $info['fail_themes'], $info['skip_themes']);
            $info['updatetime'] = $now;
            Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->update($info);
            \app\common\System::plog('编辑批量生成任务#' . $id . '（' . $info['name'] . '）');
        } else {
            $info['aid'] = aid;
            $info['status'] = 0;
            $info['createtime'] = $now;
            $info['updatetime'] = $now;
            $id = intval(Db::name('photo_batch_task')->insertGetId($info));
            \app\common\System::plog('添加批量生成任务#' . $id . '（' . $info['name'] . '）');
        }
        return json(['status' => 1, 'msg' => '保存成功']);
    }

    /** 启动（批量生产）：重建明细 → 派发执行器常驻进程 */
    public function start()
    {
        $id = input('param.id/d', 0);
        $task = Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->find();
        if (!$task) return json(['status' => 0, 'msg' => '任务不存在']);
        $st = intval($task['status']);
        if ($st === 1) {
            if (intval($task['pid']) > 0 && @file_exists('/proc/' . intval($task['pid']))) {
                return json(['status' => 0, 'msg' => '执行器进程仍在运行，请先暂停或停止']);
            }
            if ($this->dispatchFlagFile($id, false) !== false) {
                return json(['status' => 1, 'msg' => '派发请求已排队，1 分钟内自动启动，请稍候']);
            }
            // status=1 但无存活进程且无排队派发：视为崩溃/禁用函数残留，放行重新派发（断点续跑）
        }
        if ($st === 2) return json(['status' => 0, 'msg' => '暂停指令待执行器确认，请稍候再操作']);
        // 前置校验：模型与 kie 密钥
        $model = Db::name('ai_model')->where('aid', aid)->where('id', intval($task['model_id']))->where('status', 1)->find();
        if (!$model || $model['provider'] !== 'kie' || $model['type'] !== 'image') {
            return json(['status' => 0, 'msg' => '模型不可用：须 kie 协议的图像模型']);
        }
        $prov = Db::name('ai_provider')->where('aid', aid)->where('code', 'kie')->where('status', 1)->find();
        if (!$prov || empty($prov['api_key'])) return json(['status' => 0, 'msg' => 'kie 渠道密钥未配置']);
        // 重建明细（幂等：保留已完成/失败/跳过，遗留处理中重置为待处理）
        $n = $this->rebuildItems($task);
        if ($n <= 0) return json(['status' => 0, 'msg' => '生成范围内没有待处理主题（均已上架或被排除），无需启动']);
        // 派发执行器（文件锁防重入，双击安全）
        if (!is_dir(ROOT_PATH . 'runtime/photo_batch')) @mkdir(ROOT_PATH . 'runtime/photo_batch', 0755, true);
        $logFile = 'runtime/photo_batch/task_' . intval($id) . '.log';
        // 先置运行态再派发：执行器快速结束时 finishBy 必须晚于本写入，避免状态竞态
        Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->update([
            'status' => 1, 'pid' => 0, 'log_file' => $logFile, 'stop_reason' => '', 'updatetime' => time(),
        ]);
        $cmd = 'cd ' . escapeshellarg(ROOT_PATH) . ' && nohup php think photo:batchrun --task=' . intval($id)
            . ' >> ' . escapeshellarg($logFile) . ' 2>&1 & echo $!';
        // 宝塔 disable_functions 会令 shell_exec 静默返回空：先探针验证，不可用则走 cron 派发桥
        $probe = @shell_exec('echo PBPROBE_OK');
        $pid = (trim((string)$probe) === 'PBPROBE_OK') ? intval(trim((string)shell_exec($cmd))) : 0;
        if ($pid <= 0) {
            if ($this->dispatchFlagFile($id, true) === false) {
                Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->where('status', 1)->where('pid', 0)
                    ->update(['status' => 0, 'updatetime' => time()]);
                return json(['status' => 0, 'msg' => '派发失败：无法启动执行器且派发目录不可写']);
            }
            $unit = $this->isIdPhotoMode($task) ? '个模板' : '个主题';
            \app\common\System::plog('启动批量生成任务#' . $id . '（' . $task['name'] . '，cron桥接派发），待处理' . $n . $unit);
            return json(['status' => 1, 'msg' => '已排队派发，1 分钟内自动启动（服务器已禁用直接执行，走定时任务桥接）；待处理 ' . $n . ' ' . $unit]);
        }
        // 条件补写 pid：执行器秒级完成转终态后不再回写（探活仅 status=1 时使用）
        Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->where('status', 1)
            ->update(['pid' => $pid, 'updatetime' => time()]);
        $unit = $this->isIdPhotoMode($task) ? '个模板' : '个主题';
        \app\common\System::plog('启动批量生成任务#' . $id . '（' . $task['name'] . '），待处理' . $n . $unit);
        return json(['status' => 1, 'msg' => '已启动，待处理 ' . $n . ' ' . $unit]);
    }

    /**
     * 派发 flag 文件（cron 桥接用）：$create=true 写入/刷新派发请求，false 仅检测是否存在
     * @return string|false flag 路径，失败/不存在返回 false
     */
    private function dispatchFlagFile($id, $create = true)
    {
        $dir = ROOT_PATH . 'runtime/photo_batch/dispatch';
        $flag = $dir . '/task_' . intval($id) . '.flag';
        if (!$create) return is_file($flag) ? $flag : false;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
        return @file_put_contents($flag, json_encode(['task' => intval($id), 'tries' => 0, 'time' => time()])) !== false ? $flag : false;
    }

    /** 暂停：状态置 2，执行器在当前主题完成后转「已暂停」退出（断点续跑） */
    public function pause()
    {
        $id = input('param.id/d', 0);
        $task = Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->find();
        if (!$task) return json(['status' => 0, 'msg' => '任务不存在']);
        if (intval($task['status']) !== 1) return json(['status' => 0, 'msg' => '任务不在运行中']);
        // 条件更新：终态落库后（已完成/已停止）不被延迟到达的指令覆盖
        Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->where('status', 1)
            ->update(['status' => 2, 'updatetime' => time()]);
        \app\common\System::plog('暂停批量生成任务#' . $id . '（' . $task['name'] . '）');
        return json(['status' => 1, 'msg' => '暂停指令已下发：当前主题完成后自动暂停']);
    }

    /** 停止：终止当前任务（执行器立即退出，遗留处理中明细下次启动自动重置） */
    public function stop()
    {
        $id = input('param.id/d', 0);
        $task = Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->find();
        if (!$task) return json(['status' => 0, 'msg' => '任务不存在']);
        if (!in_array(intval($task['status']), [1, 2], true)) return json(['status' => 0, 'msg' => '任务不在运行中']);
        // 条件更新：终态落库后（已完成）不被延迟到达的指令覆盖
        Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->whereIn('status', [1, 2])
            ->update(['status' => 4, 'pid' => 0, 'updatetime' => time()]);
        if (intval($task['pid']) > 0) @shell_exec('kill ' . intval($task['pid']) . ' >/dev/null 2>&1');
        \app\common\System::plog('停止批量生成任务#' . $id . '（' . $task['name'] . '）');
        return json(['status' => 1, 'msg' => '停止指令已下发，执行器进程已终止']);
    }

    /** 重试失败明细：失败状态重置为待处理（须非运行中），配合启动实现充值后续跑 */
    public function retryfail()
    {
        $id = input('param.task_id/d', 0);
        $task = Db::name('photo_batch_task')->where('aid', aid)->where('id', $id)->find();
        if (!$task) return json(['status' => 0, 'msg' => '任务不存在']);
        if (intval($task['status']) === 1) return json(['status' => 0, 'msg' => '任务运行中，请先暂停或停止']);
        $n = Db::name('photo_batch_item')->where('aid', aid)->where('task_id', $id)
            ->where('status', 3)->update(['status' => 0, 'err' => '', 'updatetime' => time()]);
        \app\common\System::plog('批量生成任务#' . $id . '重置失败明细 ' . $n . ' 条为待处理');
        return json(['status' => 1, 'msg' => '已重置 ' . $n . ' 条失败明细，请点击「启动」继续']);
    }

    /** 删除（运行中/暂停中不可删） */
    public function del()
    {
        $ids = array_filter(array_map('intval', (array)input('post.ids/a', [])));
        if (!$ids) return json(['status' => 0, 'msg' => '参数错误']);
        $rows = Db::name('photo_batch_task')->where('aid', aid)->where('id', 'in', $ids)->select()->toArray();
        if (!$rows) return json(['status' => 0, 'msg' => '任务不存在']);
        foreach ($rows as $r) {
            if (in_array(intval($r['status']), [1, 2], true)) {
                return json(['status' => 0, 'msg' => '任务「' . $r['name'] . '」运行中/暂停中不可删除，请先停止']);
            }
        }
        Db::name('photo_batch_task')->where('aid', aid)->where('id', 'in', $ids)->delete();
        Db::name('photo_batch_item')->where('aid', aid)->where('task_id', 'in', $ids)->delete();
        \app\common\System::plog('删除批量生成任务#' . implode(',', $ids));
        return json(['status' => 1, 'msg' => '删除成功']);
    }

    /** 主题执行明细（弹层分页） */
    public function items()
    {
        $taskId = input('param.task_id/d', 0);
        $task = Db::name('photo_batch_task')->where('aid', aid)->where('id', $taskId)->find();
        if (!$task) return json(['status' => 0, 'msg' => '任务不存在']);
        $where = [['aid', '=', aid], ['task_id', '=', $taskId]];
        $st = input('param.st/d', -1);
        if (in_array($st, [0, 1, 2, 3, 4], true)) $where[] = ['status', '=', $st];
        $page = max(1, input('param.page/d', 1));
        $limit = min(200, max(1, input('param.limit/d', 20)));
        $count = Db::name('photo_batch_item')->where($where)->count();
        $list = Db::name('photo_batch_item')->where($where)->order('id asc')
            ->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['status_text'] = isset($this->ITEM_TEXT[intval($row['status'])]) ? $this->ITEM_TEXT[intval($row['status'])] : '未知';
        }
        unset($row);
        return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $list]);
    }

    /** 运行日志（尾部 200 行） */
    public function log()
    {
        $taskId = input('param.task_id/d', 0);
        $task = Db::name('photo_batch_task')->where('aid', aid)->where('id', $taskId)->find();
        if (!$task) return json(['status' => 0, 'msg' => '任务不存在']);
        $rel = (string)$task['log_file'];
        if ($rel === '' || strpos($rel, 'runtime/photo_batch/') !== 0 || strpos($rel, '..') !== false) {
            return json(['status' => 1, 'data' => '暂无日志（任务尚未启动）']);
        }
        $file = ROOT_PATH . $rel;
        $text = '';
        if (is_file($file)) {
            $fp = @fopen($file, 'rb');
            if ($fp) {
                $size = filesize($file);
                $from = max(0, $size - 65536); // 最多取尾部 64KB
                @fseek($fp, $from);
                $text = (string)@stream_get_contents($fp);
                @fclose($fp);
                if ($from > 0 && ($pos = strpos($text, "\n")) !== false) $text = substr($text, $pos + 1);
                $lines = preg_split('/\r?\n/', trim($text));
                $lines = array_values(array_filter($lines, function ($s) { return $s !== ''; }));
                $text = implode("\n", array_slice($lines, -200));
            }
        }
        if ($text === '') $text = '暂无日志';
        return json(['status' => 1, 'data' => $text]);
    }

    /** 已有模特池列表（导入源：同 aid 其他任务，只读不改来源数据） */
    public function poolList()
    {
        $where = [['aid', '=', aid]];
        $excludeId = input('param.exclude_id/d', 0);
        if ($excludeId > 0) $where[] = ['id', '<>', $excludeId];
        if (input('param.keyword')) $where[] = ['name', 'like', '%' . input('param.keyword') . '%'];
        $query = Db::name('photo_batch_task')->where($where)
            ->whereNotNull('pool_json')->where('pool_json', '<>', '');
        $count = (clone $query)->count();
        $page = max(1, input('param.page/d', 1));
        $limit = min(50, max(1, input('param.limit/d', 5)));
        $list = (clone $query)->order('updatetime desc,id desc')->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $poolArr = json_decode((string)$row['pool_json'], true);
            $pool = [];
            foreach (is_array($poolArr) ? $poolArr : [] as $p) {
                $url = ltrim(trim((string)(isset($p['url']) ? $p['url'] : '')), '/');
                if ($url === '') continue;
                $pool[] = [
                    'url' => $url,
                    'face' => trim((string)(isset($p['face']) ? $p['face'] : '')),
                    'cover_url' => PRE_URL . '/' . $url,
                ];
            }
            $row['pool'] = $pool;
            $row['pool_count'] = count($pool);
            $row['thumbs'] = array_slice(array_column($pool, 'cover_url'), 0, 3);
            $row['status_text'] = isset($this->STATUS_TEXT[intval($row['status'])]) ? $this->STATUS_TEXT[intval($row['status'])] : '未知';
            $row['updatetime_text'] = intval($row['updatetime']) > 0 ? date('Y-m-d H:i', intval($row['updatetime'])) : '';
            unset($row['pool_json']);
        }
        unset($row);
        return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $list]);
    }

    /** 人物特征反推（视觉理解复用 VisionClient；fail-closed，失败由前端降级不影响上传/保存） */
    public function faceRecognize()
    {
        $url = ltrim(trim((string)input('post.url', '')), '/');
        if ($url === '' || strpos($url, '..') !== false || preg_match('#^(https?:)?//#i', $url)) {
            return json(['status' => 0, 'msg' => '照片须为站内相对路径']);
        }
        // 归属校验：仅识别本租户 upload 目录照片，禁止跨商户读取
        if (strpos($url, 'upload/' . aid . '/') !== 0) {
            return json(['status' => 0, 'msg' => '仅支持识别本商户上传目录的照片']);
        }
        if (!is_file(ROOT_PATH . $url)) return json(['status' => 0, 'msg' => '照片文件不存在']);
        // 模型与形象分析应用同源：读 photo_app settings.vision_model_id（未配置回落 VisionClient 默认）
        $visionModel = '';
        $appSet = Db::name('photo_app')->where('aid', aid)->order('id asc')->value('settings');
        $setArr = json_decode((string)$appSet, true);
        if (is_array($setArr) && !empty($setArr['vision_model_id'])) $visionModel = trim((string)$setArr['vision_model_id']);
        $vrs = \photo\VisionClient::describe(aid, PRE_URL . '/' . $url, self::facePrompt(), $visionModel);
        if (!$vrs['ok']) return json(['status' => 0, 'msg' => $vrs['error'] !== '' ? $vrs['error'] : '识别失败']);
        $face = self::cleanFace($vrs['text']);
        if ($face === '') return json(['status' => 0, 'msg' => '识别结果为空']);
        return json(['status' => 1, 'msg' => '识别成功', 'data' => ['face' => $face]]);
    }

    /** 反推指令：仅客观外貌（性别年龄/脸型/五官/发型发色/肤色/眼镜等配饰），不含服装场景光影 */
    protected static function facePrompt()
    {
        return '观察这张照片中的人物，仅输出一段60至100字的中文外貌特征描述，用于生图提示词锁定人物特征。'
            . '内容覆盖：性别与大致年龄段、脸型、五官特点、发型与发色、肤色、是否佩戴眼镜等显著面部配饰。'
            . '只描述客观外貌，不做美化评价；不包含服装、场景、光影、姿态等会随模板变化的元素；'
            . '不要输出任何多余文字、序号列表或markdown标记。';
    }

    /** 反推结果清洗：去换行/markdown/引号，截断100字（与 save 及 textarea maxlength 同口径） */
    protected static function cleanFace($text)
    {
        $t = trim((string)$text);
        $t = preg_replace('/^```[a-zA-Z]*\s*/u', '', $t);
        $t = preg_replace('/\s*```$/u', '', $t);
        $t = str_replace(["\r", "\n"], '', $t);
        $t = preg_replace('/\s+/u', ' ', $t);
        $t = trim($t, "\"'“”‘’");
        return mb_substr(trim($t), 0, 100);
    }

    /** 重建明细：按当前配置展开范围 → 系列优先排序 → 幂等 upsert（保留终态） */
    protected function rebuildItems(array $task)
    {
        $aid = intval($task['aid']);
        $taskId = intval($task['id']);
        // 证照模式：明细=范围内证件照模板（逐模板生成示例封面）
        if ($this->isIdPhotoMode($task)) return $this->rebuildItemsIdPhoto($task);
        // 分类根（pid=0）与二级层：系列归属与配额分组的通用口径
        $roots = Db::name('photo_category')->where('aid', $aid)->where('pid', 0)->column('id');
        $roots = array_map('intval', $roots);
        $s2 = $roots ? Db::name('photo_category')->where('aid', $aid)->where('pid', 'in', $roots)->column('id') : [];
        $s2 = array_map('intval', $s2);
        // 范围分类含子孙（两层展开）
        $scopeArr = self::csvIds($task['scope_category_ids']);
        if ($scopeArr) {
            $kids = Db::name('photo_category')->where('aid', $aid)->where('pid', 'in', $scopeArr)->column('id');
            $kids = array_map('intval', $kids);
            $g3 = $kids ? array_map('intval', Db::name('photo_category')->where('aid', $aid)->where('pid', 'in', $kids)->column('id')) : [];
            $scopeArr = array_values(array_unique(array_merge($scopeArr, $kids, $g3)));
        }
        $skipArr = self::csvIds($task['skip_theme_ids']);
        // 范围主题：未上架 + 范围内 + 未排除，排序与试点口径一致
        $skipSql = $skipArr ? ' AND t.id NOT IN (' . implode(',', $skipArr) . ')' : '';
        if ($scopeArr) {
            $rows = Db::query(
                "SELECT t.id, t.name, t.sort FROM ddwx_photo_theme t
                 WHERE t.aid=? AND t.status=0{$skipSql} AND EXISTS (
                    SELECT 1 FROM ddwx_photo_theme_category tc JOIN ddwx_photo_category c ON c.id=tc.category_id AND c.aid=?
                    WHERE tc.aid=? AND tc.theme_id=t.id AND c.id IN (" . implode(',', $scopeArr) . "))
                 ORDER BY t.sort DESC, t.id ASC", [$aid, $aid, $aid]);
        } else {
            $rows = Db::query(
                "SELECT t.id, t.name, t.sort FROM ddwx_photo_theme t
                 WHERE t.aid=? AND t.status=0{$skipSql} ORDER BY t.sort DESC, t.id ASC", [$aid]);
        }
        if (!$rows) {
            $this->syncTaskCounts($taskId, $aid);
            return 0;
        }
        // 主题-分类关系批量取（系列/配额分组解析）
        $themeIds = array_map('intval', array_column($rows, 'id'));
        $relMap = [];
        $relRows = Db::query(
            "SELECT tc.theme_id, c.id AS cid, c.pid, c.name FROM ddwx_photo_theme_category tc
             JOIN ddwx_photo_category c ON c.id=tc.category_id AND c.aid=?
             WHERE tc.aid=? AND tc.theme_id IN (" . implode(',', $themeIds) . ")",
            [$aid, $aid]);
        foreach ($relRows as $r) {
            $relMap[intval($r['theme_id'])][] = ['cid' => intval($r['cid']), 'pid' => intval($r['pid']), 'name' => (string)$r['name']];
        }
        // 逐主题解析：系列（优先直接挂二级，否则三级父级）+ 配额组键（三级id，无三级则二级id）
        foreach ($rows as &$r) {
            $rels = isset($relMap[intval($r['id'])]) ? $relMap[intval($r['id'])] : [];
            $direct = null;
            $viaChild = null;
            $g3 = 0;
            $g2 = 0;
            foreach ($rels as $c) {
                if (in_array($c['pid'], $s2, true) && !$g3) $g3 = $c['cid'];
                if (in_array($c['cid'], $s2, true) && !$g2) $g2 = $c['cid'];
                if ($direct === null && in_array($c['cid'], $s2, true)) $direct = ['name' => $c['name'], 'id' => $c['cid']];
                if ($viaChild === null && in_array($c['pid'], $s2, true)) $viaChild = ['name' => $c['name'], 'id' => $c['pid']];
            }
            $sec = $direct ?: $viaChild;
            $secName = $sec ? $sec['name'] : '写真';
            $secId = $sec ? intval($sec['id']) : 0;
            if ((string)$secName === '') { $secName = '写真'; $secId = 0; }
            $r['sec'] = $secName;
            $r['secid'] = $secId;
            $r['gid'] = $g3 ?: $g2;
        }
        unset($r);
        // 系列优先排序（延续试点：中式国风优先），组内 sort desc, id asc
        usort($rows, function ($a, $b) {
            $oa = array_search(intval($a['secid']), $this->SERIES_ORDER);
            $ob = array_search(intval($b['secid']), $this->SERIES_ORDER);
            $oa = $oa === false ? 99 : $oa;
            $ob = $ob === false ? 99 : $ob;
            if ($oa !== $ob) return $oa - $ob;
            return intval($b['sort']) - intval($a['sort']) ?: intval($a['id']) - intval($b['id']);
        });
        // 幂等 upsert：已有明细保留终态（完成/失败/跳过），遗留「处理中」重置待处理；新主题插入
        $existMap = Db::name('photo_batch_item')->where('aid', $aid)->where('task_id', $taskId)
            ->column('id,status', 'theme_id');
        $now = time();
        $newIds = [];
        foreach ($rows as $r) {
            $tid = intval($r['id']);
            $newIds[] = $tid;
            if (isset($existMap[$tid])) {
                $ex = $existMap[$tid];
                $upd = ['theme_name' => (string)$r['name'], 'series' => (string)$r['sec'], 'gid' => intval($r['gid']), 'updatetime' => $now];
                if (intval($ex['status']) === 1) $upd['status'] = 0;
                Db::name('photo_batch_item')->where('id', intval($ex['id']))->update($upd);
            } else {
                Db::name('photo_batch_item')->insert([
                    'aid' => $aid, 'task_id' => $taskId, 'theme_id' => $tid,
                    'theme_name' => (string)$r['name'], 'series' => (string)$r['sec'], 'gid' => intval($r['gid']),
                    'status' => 0, 'createtime' => $now, 'updatetime' => $now,
                ]);
            }
        }
        // 范围外旧明细删除（计数干净）
        $stale = array_diff(array_map('intval', array_keys($existMap)), $newIds);
        if ($stale) {
            Db::name('photo_batch_item')->where('aid', $aid)->where('task_id', $taskId)->where('theme_id', 'in', $stale)->delete();
        }
        return $this->syncTaskCounts($taskId, $aid);
    }

    /** 证照模式判定：范围分类（一级「证件照」或其直接子级）命中即启用 */
    protected function isIdPhotoMode(array $task)
    {
        $scope = self::csvIds(isset($task['scope_category_ids']) ? $task['scope_category_ids'] : '');
        if (!$scope) return false;
        $aid = intval($task['aid']);
        $names = Db::name('photo_category')->where('aid', $aid)->where('id', 'in', $scope)->column('name');
        return in_array('证件照', $names, true);
    }

    /** 证照模式明细重建：范围内上架证件照照片模板逐条建明细（theme_id 存 template_id），幂等 upsert */
    protected function rebuildItemsIdPhoto(array $task)
    {
        $aid = intval($task['aid']);
        $taskId = intval($task['id']);
        $scope = self::csvIds($task['scope_category_ids']);
        $kids = $scope ? array_map('intval', Db::name('photo_category')->where('aid', $aid)->where('pid', 'in', $scope)->column('id')) : [];
        $cids = array_values(array_unique(array_merge($scope, $kids)));
        $rows = Db::name('photo_template')->where('aid', $aid)->where('category', 'idphoto')
            ->where('media_type', 'photo')->where('photo_count', 1)->where('status', 1)
            ->where('cate_id', 'in', $cids)
            ->field('id,name,cate_id')->order('cate_id asc,sort desc,id asc')->select()->toArray();
        $cateNames = Db::name('photo_category')->where('aid', $aid)->column('name', 'id');
        $existMap = Db::name('photo_batch_item')->where('aid', $aid)->where('task_id', $taskId)
            ->column('id,status', 'theme_id');
        $now = time();
        $newIds = [];
        foreach ($rows as $r) {
            $tid = intval($r['id']);
            $newIds[] = $tid;
            $series = isset($cateNames[intval($r['cate_id'])]) ? $cateNames[intval($r['cate_id'])] : '证件照';
            if (isset($existMap[$tid])) {
                $ex = $existMap[$tid];
                $upd = ['theme_name' => (string)$r['name'], 'series' => $series, 'gid' => intval($r['cate_id']), 'updatetime' => $now];
                if (intval($ex['status']) === 1) $upd['status'] = 0;
                Db::name('photo_batch_item')->where('id', intval($ex['id']))->update($upd);
            } else {
                Db::name('photo_batch_item')->insert([
                    'aid' => $aid, 'task_id' => $taskId, 'theme_id' => $tid,
                    'theme_name' => (string)$r['name'], 'series' => $series, 'gid' => intval($r['cate_id']),
                    'status' => 0, 'createtime' => $now, 'updatetime' => $now,
                ]);
            }
        }
        $stale = array_diff(array_map('intval', array_keys($existMap)), $newIds);
        if ($stale) {
            Db::name('photo_batch_item')->where('aid', $aid)->where('task_id', $taskId)->where('theme_id', 'in', $stale)->delete();
        }
        return $this->syncTaskCounts($taskId, $aid);
    }

    /** 同步任务进度计数（SUM 聚合明细状态） */
    protected function syncTaskCounts($taskId, $aid)
    {
        $agg = Db::name('photo_batch_item')->where('aid', $aid)->where('task_id', $taskId)
            ->field('COUNT(*) AS total')
            ->fieldRaw('SUM(status=2) AS done, SUM(status=3) AS fail, SUM(status=4) AS skip')->find();
        Db::name('photo_batch_task')->where('aid', $aid)->where('id', $taskId)->update([
            'total_themes' => intval($agg['total']),
            'done_themes' => intval($agg['done']),
            'fail_themes' => intval($agg['fail']),
            'skip_themes' => intval($agg['skip']),
            'updatetime' => time(),
        ]);
        return intval($agg['total']);
    }

    /** CSV/数组 → id 数组（兼容 xm-select 提交与 CSV 存储） */
    protected static function csvIds($v)
    {
        if (is_array($v)) $v = implode(',', (array)$v);
        $parts = preg_split('/[,\s]+/u', trim((string)$v));
        return array_values(array_unique(array_filter(array_map('intval', $parts))));
    }
}
