<?php
/**
 * 自拍功能 · 留存清理命令（「php think selfie:cleanup」，crontab 每日 04:00）
 * ============================================================
 * 合规任务（方案第七章 §4 留存与删除）：
 *   1) 抓拍留存到期：按各租户 selfie_set.store_days 物理删除
 *      orig/wm 文件 + selfie_face 行（含 512 维特征向量）+ selfie_capture 行；
 *      有未完结订单的抓拍顺延——未终态（0/1/2）不删；终态未满保护期
 *      （终态后 7 天，供顾客复购/重下缓冲）不删，下次运行再判。
 *   2) 软删向量彻底清除：selfie_face.isdel=1 的行物理删除
 *      （管理端/删除权软删后，向量不留库——敏感个人信息最小化）。
 *   3) 用户删除权 48h 兜底：selfie_order.isdel=1 且 deletetime 超 48h 的，
 *      再次尝试物理删除成品文件并清空 output_path（行依法保留交易记录）。
 *   4) 检索临时照片兜底：upload/ot_private/{mid}/selfie_tmp/ 超过 1h 未清理的
 *      自拍照物理删除（用户上传后放弃检索/进程异常场景，敏感信息不留存）。
 *   5) 到期选片成片清理（install/selfie_pick_tables.sql）：未售/失败/滞留生成中的
 *      ddwx_selfie_pick 文件+行物理删除；已售(2) 行保留交易关联，文件由
 *      selfie_order 继承引用、一并保留；抓拍删除时其未售成片连带清理。
 * 游标分批 + 文件锁防重入；全部删除走 _unlink 路径白名单（upload/ 前缀 + 禁 ..）。
 * 日志通道 'selfie'。
 * ============================================================
 */
namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\facade\Db;

class SelfieCleanup extends Command
{
    /** 订单终态后抓拍保护天数（顾客重新下单同一现场照片的缓冲期） */
    const GRACE_AFTER_FINAL = 7;
    /** 用户删除权物理清理兜底时限（48h） */
    const DEL_GRACE = 172800;
    /** 检索临时自拍照兜底清理时限（1h） */
    const TMP_GRACE = 3600;

    protected function configure()
    {
        $this->setName('selfie:cleanup')
            ->setDescription('自拍功能留存清理（到期抓拍/向量/成品/临时自拍照物理删除）');
    }

    protected function execute(Input $input, Output $output)
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');
        // 文件锁防 crontab 重叠并发
        $lockFile = ROOT_PATH . 'runtime/selfie_cleanup.lock';
        $fh = @fopen($lockFile, 'w');
        if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) {
            $output->writeln('selfie:cleanup 上一次任务仍在运行，本次跳过');
            return 0;
        }
        try {
            $tmpStat = $this->cleanAbandonedSelfies();
            $capStat = $this->cleanExpiredCaptures();
            $faceStat = $this->purgeSoftdelFaces();
            $delStat = $this->cleanDeletedOrders();
            $pickStat = $this->cleanExpiredPicks();
            $msg = sprintf(
                'selfie cleanup done: tmp_files=%d captures=%d(files=%d) faces_purged=%d order_files=%d picks=%d(files=%d)',
                $tmpStat, $capStat['rows'], $capStat['files'], $faceStat, $delStat, $pickStat['rows'], $pickStat['files']
            );
            writeLog($msg, 'selfie');
            $output->writeln($msg);
        } catch (\Throwable $e) {
            writeLog('selfie cleanup error: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine(), 'selfie');
            $output->writeln('selfie cleanup error: ' . $e->getMessage());
        } finally {
            @flock($fh, LOCK_UN);
            @fclose($fh);
            @unlink($lockFile);
        }
        return 0;
    }

    /**
     * 任务一：到期抓拍清理（文件 + face 行 + capture 行物理删除）
     * 游标翻页（id > cursor）——被订单保护跳过的行也推进游标，天然无死循环，
     * 下一日运行再判（保护期过后自然命中）
     */
    private function cleanExpiredCaptures()
    {
        $now = time();
        // 各租户留存天数（store_days=0 永久跳过；无 set 行的租户不产生抓拍，不处理）
        $sets = Db::name('selfie_set')->where('store_days', '>', 0)->field('aid,store_days')->select()->toArray();
        $rows = 0;
        $files = 0;
        foreach ($sets as $s) {
            $aid = intval($s['aid']);
            $expire = $now - intval($s['store_days']) * 86400;
            $cursor = 0;
            while (true) {
                $caps = Db::name('selfie_capture')->where('aid', $aid)->where('isdel', 0)
                    ->where('createtime', '<', $expire)->where('id', '>', $cursor)
                    ->field('id,orig_path,wm_path')->order('id')->limit(200)->select()->toArray();
                if (!count($caps)) break;
                $cursor = intval(end($caps)['id']);
                $ids = array_column($caps, 'id');
                // 排除一：未终态订单仍需原图作生成入参（含待支付/排队/生成中）
                $hold = Db::name('selfie_order')->where('aid', $aid)
                    ->where('capture_id', 'in', $ids)->where('status', 'in', [0, 1, 2])
                    ->distinct(true)->column('capture_id');
                // 排除二：终态未满保护期（顾客复购/重下同一照片缓冲）
                $hold2 = Db::name('selfie_order')->where('aid', $aid)
                    ->where('capture_id', 'in', $ids)->where('status', 'in', [3, 4, 5])
                    ->where('finish_time', '>', $now - self::GRACE_AFTER_FINAL * 86400)
                    ->distinct(true)->column('capture_id');
                $holdMap = [];
                foreach (array_merge($hold, $hold2) as $cid) $holdMap[intval($cid)] = 1;
                foreach ($caps as $c) {
                    if (isset($holdMap[intval($c['id'])])) continue;
                    if ($this->_unlink($c['orig_path'])) $files++;
                    $this->_unlink($c['wm_path']);
                    // 连带清理该抓拍的选片成片：未售（0/1/3/4）删文件+删行；
                    // 已售(2) 行保留交易关联，文件已由 selfie_order 继承引用、一并保留
                    $pickDel = Db::name('selfie_pick')->where('aid', $aid)->where('capture_id', intval($c['id']))
                        ->where('status', 'in', [0, 1, 3, 4])->field('id,output_path,wm_path')->select()->toArray();
                    foreach ($pickDel as $pk) {
                        if ($this->_unlink($pk['output_path'])) $files++;
                        if ($this->_unlink($pk['wm_path'])) $files++;
                        Db::name('selfie_pick')->where('id', intval($pk['id']))->delete();
                    }
                    Db::name('selfie_face')->where('capture_id', intval($c['id']))->delete();
                    Db::name('selfie_capture')->where('id', intval($c['id']))->delete();
                    $rows++;
                }
                if (memory_get_usage() > 400 * 1024 * 1024) break; // 内存护栏
            }
        }
        return ['rows' => $rows, 'files' => $files];
    }

    /**
     * 任务二：软删向量彻底清除（selfie_face.isdel=1 → 物理删行）
     * 管理端删除权软删后向量即从库中归零（敏感个人信息不留残余）
     */
    private function purgeSoftdelFaces()
    {
        $n = 0;
        $cursor = 0;
        while (true) {
            $ids = Db::name('selfie_face')->where('isdel', 1)->where('id', '>', $cursor)
                ->order('id')->limit(500)->column('id');
            if (!count($ids)) break;
            $cursor = intval(end($ids));
            $n += Db::name('selfie_face')->where('id', 'in', $ids)->delete();
            if (memory_get_usage() > 400 * 1024 * 1024) break;
        }
        return $n;
    }

    /**
     * 任务三：用户删除权 48h 兜底（order isdel=1 → 成品文件残留再删 + 字段清空）
     * ApiSelfie/delete 删除时已即时物理删；此处兜底删失败的残留（行依法保留）
     */
    private function cleanDeletedOrders()
    {
        $n = 0;
        $cursor = 0;
        while (true) {
            $orders = Db::name('selfie_order')->where('isdel', 1)
                ->where('deletetime', '<', time() - self::DEL_GRACE)
                ->where('output_path', '<>', '')
                ->where('id', '>', $cursor)
                ->field('id,output_path')->order('id')->limit(200)->select()->toArray();
            if (!count($orders)) break;
            $cursor = intval(end($orders)['id']);
            foreach ($orders as $o) {
                $this->_unlink($o['output_path']);
                Db::name('selfie_order')->where('id', intval($o['id']))->update(['output_path' => '']);
                $n++;
            }
            if (memory_get_usage() > 400 * 1024 * 1024) break;
        }
        return $n;
    }

    /**
     * 任务四：检索临时照片兜底（上传后放弃检索/进程异常，超过 1h 物理删除）
     * 目录结构固定为 upload/ot_private/{mid}/selfie_tmp/，仅删直属文件，不动其他业务文件。
     */
    private function cleanAbandonedSelfies()
    {
        $n = 0;
        $expire = time() - self::TMP_GRACE;
        $dirs = glob(ROOT_PATH . 'upload/ot_private/*/selfie_tmp', GLOB_ONLYDIR);
        foreach ($dirs ?: [] as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                if (is_file($file) && @filemtime($file) < $expire) {
                    if (@unlink($file)) $n++;
                }
            }
            clearstatcache();
            $left = @scandir($dir);
            if (is_array($left) && count($left) === 2) @rmdir($dir); // . 与 ..
        }
        return $n;
    }

    /**
     * 任务五：到期选片成片清理（未售/失败/滞留生成中的 pick 文件+行物理删除）
     * 已售(2) 行保留交易关联（文件由 selfie_order 继承引用）；
     * 各租户口径同 store_days（0=永久跳过）
     */
    private function cleanExpiredPicks()
    {
        $now = time();
        $sets = Db::name('selfie_set')->where('store_days', '>', 0)->field('aid,store_days')->select()->toArray();
        $rows = 0;
        $files = 0;
        foreach ($sets as $s) {
            $aid = intval($s['aid']);
            $expire = $now - intval($s['store_days']) * 86400;
            $cursor = 0;
            while (true) {
                $picks = Db::name('selfie_pick')->where('aid', $aid)->where('isdel', 0)
                    ->where('status', 'in', [0, 1, 3, 4])
                    ->where('createtime', '<', $expire)->where('id', '>', $cursor)
                    ->field('id,output_path,wm_path')->order('id')->limit(200)->select()->toArray();
                if (!count($picks)) break;
                $cursor = intval(end($picks)['id']);
                foreach ($picks as $p) {
                    if ($this->_unlink($p['output_path'])) $files++;
                    if ($this->_unlink($p['wm_path'])) $files++;
                    Db::name('selfie_pick')->where('id', intval($p['id']))->delete();
                    $rows++;
                }
                if (memory_get_usage() > 400 * 1024 * 1024) break; // 内存护栏
            }
        }
        return ['rows' => $rows, 'files' => $files];
    }

    /** 私有/公开目录文件物理删除（路径白名单：upload/ 前缀 + 禁相对路径穿越） */
    private function _unlink($rel)
    {
        $rel = ltrim((string)$rel, '/');
        if ($rel === '' || strpos($rel, 'upload/') !== 0 || strpos($rel, '..') !== false) return false;
        $file = ROOT_PATH . $rel;
        if (is_file($file)) return @unlink($file);
        return false;
    }
}
