<?php
/**
 * AI照相馆 · 批量生成任务派发桥（「php think photo:batchdispatch」）
 * ============================================================
 * 背景：宝塔面板默认在 php.ini disable_functions 禁用了 shell_exec/exec/proc_open，
 * 后台 PhotoBatch::start 无法从 Web 进程直接 spawn 执行器（静默返回空），
 * 改为写入派发请求 runtime/photo_batch/dispatch/task_N.flag，由本命令
 * （crontab 每分钟）在 CLI 环境（不受 disable_functions 限制）拉起执行器。
 * 防并发：flag 先 rename 认领为 .claim；任务非运行态/执行器进程已存在则清理跳过；
 * 失败保护：spawn 返回空则回写 flag 重试，连续 5 次失败撤销派发并将任务置「已暂停」，
 * 后台可重新点击启动。
 * ============================================================
 */
namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\facade\Db;

class PhotoBatchDispatch extends Command
{
    protected function configure()
    {
        $this->setName('photo:batchdispatch')
            ->setDescription('批量生成任务派发flag扫描与执行器拉起(cron桥接)');
    }

    protected function execute(Input $input, Output $output)
    {
        $dir = ROOT_PATH . 'runtime/photo_batch/dispatch';
        // 残留 .claim 回收：上轮 cron 拉起后异常退出未清理的，改回 .flag 重新入队
        foreach ((array)glob($dir . '/task_*.flag.claim') as $stale) {
            if (time() - (int)@filemtime($stale) < 60) continue; // 60 秒内可能是正在处理的并发 claim
            @rename($stale, preg_replace('/\.claim$/', '', $stale));
        }
        $flags = glob($dir . '/task_*.flag');
        if (!$flags) return 0;
        foreach ($flags as $flag) {
            if (!preg_match('/task_(\d+)\.flag$/', $flag, $m)) { @unlink($flag); continue; }
            $taskId = intval($m[1]);
            $claim = $flag . '.claim';
            if (!@rename($flag, $claim)) continue; // 已被并发处理
            $data = json_decode((string)@file_get_contents($claim), true);
            $tries = intval(is_array($data) ? ($data['tries'] ?? 0) : 0);

            $task = Db::name('photo_batch_task')->where('id', $taskId)->find();
            if (!$task || intval($task['status']) !== 1) {
                $output->writeln('DISPATCH SKIP #' . $taskId . ' not_running');
                @unlink($claim);
                continue;
            }
            $pid = intval($task['pid']);
            if ($pid > 0 && file_exists('/proc/' . $pid)) {
                $output->writeln('DISPATCH SKIP #' . $taskId . ' executor alive pid=' . $pid);
                @unlink($claim);
                continue;
            }
            $logFile = $task['log_file'] ?: ('runtime/photo_batch/task_' . $taskId . '.log');
            $cmd = 'cd ' . escapeshellarg(ROOT_PATH) . ' && nohup ' . escapeshellarg(PHP_BINARY)
                 . ' think photo:batchrun --task=' . $taskId . ' >> ' . escapeshellarg($logFile) . ' 2>&1 & echo $!';
            $out = [];
            @exec($cmd, $out);
            $newPid = intval(trim((string)($out[0] ?? '')));
            if ($newPid > 0) {
                // 条件补写 pid：不覆盖执行器/其他派发已写入的存活 pid
                Db::name('photo_batch_task')->where('id', $taskId)->where('status', 1)->where('pid', 0)
                    ->update(['pid' => $newPid, 'updatetime' => time()]);
                $output->writeln('DISPATCH OK #' . $taskId . ' pid=' . $newPid);
                @unlink($claim);
                continue;
            }
            // spawn 失败：回写 flag 重试，连续 5 次撤销派发并置任务「已暂停」等待人工重新启动
            $tries++;
            if ($tries >= 5) {
                Db::name('photo_batch_task')->where('id', $taskId)->where('status', 1)->where('pid', 0)
                    ->update(['status' => 3, 'stop_reason' => '派发失败：执行器拉起连续5次为空，请重新点击启动', 'updatetime' => time()]);
                $output->writeln('DISPATCH FAIL #' . $taskId . ' retries exhausted, task paused');
                @unlink($claim);
            } else {
                @file_put_contents($flag, json_encode(['task' => $taskId, 'tries' => $tries, 'time' => time()]));
                $output->writeln('DISPATCH RETRY #' . $taskId . ' tries=' . $tries);
                @unlink($claim);
            }
        }
        return 0;
    }
}
