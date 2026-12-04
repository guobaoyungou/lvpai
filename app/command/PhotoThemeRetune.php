<?php
/**
 * AI照相馆 · 主题适合标签/创作分类批量校正命令
 * ============================================================
 * 用法：
 *   php think photo:themeretune --aid=1                 # 默认 dry-run，只出报告不写库
 *   php think photo:themeretune --aid=1 --apply         # 写库（自动生成回滚备份 SQL）
 *   php think photo:themeretune --aid=1 --id=437 --apply# 单个主题
 *   php think photo:themeretune --aid=1 --show=40       # 报告明细行数
 * 规则：全部走 app\common\PhotoThemeRule（名称规则优先 → 现有挂载/模板票兜底），
 *       与编辑页「自动匹配」按钮、PhotoTheme::save 保存兜底共用同一套判定，
 *       保证「批量结果 = 页面所见 = 新建自动值」三者一致。
 * 安全：写库前把原值输出为 install/photo_theme_retune_backup_*.sql（UPDATE 还原
 *       tag_id + 按主题整体重建 photo_theme_category），单主题一个事务，失败回滚。
 * ============================================================
 */
namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

class PhotoThemeRetune extends Command
{
    protected function configure()
    {
        $this->setName('photo:themeretune')
            ->setDescription('批量校正主题模板的适合标签与创作分类（默认 dry-run）')
            ->addOption('aid', null, Option::VALUE_REQUIRED, '租户ID', 1)
            ->addOption('apply', null, Option::VALUE_NONE, '真正写库（默认只输出报告）')
            ->addOption('id', null, Option::VALUE_REQUIRED, '仅处理指定主题ID')
            ->addOption('show', null, Option::VALUE_REQUIRED, '报告明细行数，默认 25');
    }

    protected function execute(Input $input, Output $output)
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');
        $aid = intval($input->getOption('aid')) ?: 1;
        $apply = (bool)$input->getOption('apply');
        $onlyId = intval($input->getOption('id'));
        $showOpt = $input->getOption('show');
        $show = $showOpt === null ? 25 : intval($showOpt);
        $tagNames = Db::name('photo_tag')->where('aid', $aid)->column('name', 'id');
        $cateNames = Db::name('photo_category')->where('aid', $aid)->column('name', 'id');

        $where = [['t.aid', '=', $aid]];
        if ($onlyId > 0) $where[] = ['t.id', '=', $onlyId];
        $themes = Db::name('photo_theme')->alias('t')->where($where)
            ->field('t.id,t.name,t.description,t.tag_id')->order('t.id asc')->select()->toArray();
        if (!$themes) { $output->writeln('无主题数据，aid=' . $aid); return 0; }

        // 现有分类挂载
        $mountMap = [];
        foreach (Db::name('photo_theme_category')->where('aid', $aid)->field('theme_id,category_id')->select()->toArray() as $r) {
            $mountMap[intval($r['theme_id'])][] = intval($r['category_id']);
        }
        // 关联模板投票（一次聚合）
        $voteMap = [];
        $rows = Db::query(
            'SELECT rel.theme_id, tpl.tag_id, tpl.cate_id, COUNT(*) n FROM ddwx_photo_theme_template rel
             JOIN ddwx_photo_template tpl ON tpl.id=rel.template_id WHERE rel.aid=? GROUP BY rel.theme_id,tpl.tag_id,tpl.cate_id',
            [$aid]);
        foreach ($rows as $r) {
            $tid = intval($r['theme_id']);
            if (!isset($voteMap[$tid])) $voteMap[$tid] = ['tags' => [], 'cates' => []];
            if (intval($r['tag_id']) > 0) $voteMap[$tid]['tags'][intval($r['tag_id'])] = intval($r['n']);
            if (intval($r['cate_id']) > 0) $voteMap[$tid]['cates'][intval($r['cate_id'])] = intval($r['n']);
        }

        $stat = ['tag_src' => [], 'cate_src' => [], 'tag_change' => 0, 'cate_change' => 0, 'cate_empty' => 0,
            'cate_fewer' => 0, 'cate_more' => 0, 'cate_same' => 0];
        $plans = [];
        foreach ($themes as $th) {
            $tid = intval($th['id']);
            $ctx = [
                'current' => isset($mountMap[$tid]) ? $mountMap[$tid] : [],
                'tags' => isset($voteMap[$tid]) ? $voteMap[$tid]['tags'] : [],
                'cates' => isset($voteMap[$tid]) ? $voteMap[$tid]['cates'] : [],
            ];
            $rs = \app\common\PhotoThemeRule::match($aid, $th['name'], isset($th['description']) ? $th['description'] : '', $ctx);
            $newTag = intval($rs['tag']['status']) === 1 ? intval($rs['tag']['tag_id']) : 0;
            $newCates = intval($rs['category']['status']) === 1 ? array_map('intval', $rs['category']['ids']) : [];
            $stat['tag_src'][$rs['tag']['source']] = isset($stat['tag_src'][$rs['tag']['source']]) ? $stat['tag_src'][$rs['tag']['source']] + 1 : 1;
            $stat['cate_src'][$rs['category']['source']] = isset($stat['cate_src'][$rs['category']['source']]) ? $stat['cate_src'][$rs['category']['source']] + 1 : 1;
            $oldTag = intval($th['tag_id']);
            $oldCates = isset($mountMap[$tid]) ? $mountMap[$tid] : [];
            sort($oldCates); $tmp = $newCates; sort($tmp); $newCatesSorted = $tmp;
            $tagDiff = $newTag !== $oldTag;
            $cateDiff = $newCatesSorted !== $oldCates;
            if ($tagDiff) $stat['tag_change']++;
            if ($cateDiff) {
                $stat['cate_change']++;
                if (count($newCates) < count($oldCates)) $stat['cate_fewer']++;
                elseif (count($newCates) > count($oldCates)) $stat['cate_more']++;
                else $stat['cate_same']++;
            }
            if (!$newCates) $stat['cate_empty']++;
            if (!$tagDiff && !$cateDiff) continue;
            $plans[] = ['id' => $tid, 'name' => $th['name'], 'old_tag' => $oldTag, 'new_tag' => $newTag,
                'tag_src' => $rs['tag']['source'], 'old_cates' => $oldCates, 'new_cates' => $newCates,
                'cate_diff' => $cateDiff, 'cate_src' => $rs['category']['source'],
                'cate_hit' => $this->hitText($rs['category']['hits'])];
        }

        $output->writeln('================ 主题自动匹配报告 ================');
        $output->writeln('主题总数 ' . count($themes) . '　需变更 ' . count($plans) . '　模式 ' . ($apply ? '★ APPLY（写库）' : 'DRY-RUN（不写库）'));
        $output->writeln('标签来源：' . $this->fmtStat($stat['tag_src'], ['name' => '名称规则', 'template' => '模板票', 'none' => '保持不限']));
        $output->writeln('分类来源：' . $this->fmtStat($stat['cate_src'], ['name' => '名称规则', 'keep' => '保留现有最深', 'template' => '模板票', 'none' => '无结果']));
        $output->writeln('标签变更 ' . $stat['tag_change'] . '　分类变更 ' . $stat['cate_change'] . '　最终无分类 ' . $stat['cate_empty']);
        $output->writeln('分类变更构成：变少=' . $stat['cate_fewer'] . '　变多=' . $stat['cate_more'] . '　同数换挂=' . $stat['cate_same']);
        $output->writeln('---------------- 明细（前 ' . $show . ' 条） ----------------');
        foreach (array_slice($plans, 0, $show) as $p) {
            $oldT = $p['old_tag'] > 0 && isset($tagNames[$p['old_tag']]) ? $tagNames[$p['old_tag']] : '不限';
            $newT = $p['new_tag'] > 0 && isset($tagNames[$p['new_tag']]) ? $tagNames[$p['new_tag']] : '不限';
            $oldC = $this->cateText($p['old_cates'], $cateNames);
            $newC = $this->cateText($p['new_cates'], $cateNames);
            $output->writeln('#' . $p['id'] . ' ' . $p['name'] . '　[' . $p['tag_src'] . '/' . $p['cate_src'] . ' 命中:' . $p['cate_hit'] . ']');
            if ($oldT !== $newT) $output->writeln('    标签: ' . $oldT . ' → ' . $newT);
            if ($p['cate_diff']) $output->writeln('    分类: ' . $oldC . ' → ' . $newC);
        }
        if (!$apply) {
            $output->writeln('--------------------------------------------------');
            $output->writeln('DRY-RUN 完成，未写库。确认无误后加 --apply 执行。');
            return 0;
        }

        // 备份 SQL（还原原值）
        $backup = ROOT_PATH . 'install/photo_theme_retune_backup_' . date('Ymd_His') . '.sql';
        $lines = ["-- 主题适合标签/创作分类批量校正前的原值备份（" . date('Y-m-d H:i:s') . "，aid={$aid}）",
            '-- 还原方式：mysql -u<user> -p<pass> <db> < 本文件'];
        foreach ($plans as $p) {
            $lines[] = 'UPDATE ddwx_photo_theme SET tag_id=' . intval($p['old_tag']) . ' WHERE aid=' . $aid . ' AND id=' . $p['id'] . ';';
            $lines[] = 'DELETE FROM ddwx_photo_theme_category WHERE aid=' . $aid . ' AND theme_id=' . $p['id'] . ';';
            foreach ($p['old_cates'] as $cid) {
                $lines[] = 'INSERT IGNORE INTO ddwx_photo_theme_category (aid,theme_id,category_id,createtime) VALUES (' . $aid . ',' . $p['id'] . ',' . intval($cid) . ',UNIX_TIMESTAMP());';
            }
        }
        if (@file_put_contents($backup, implode("\n", $lines) . "\n") === false) {
            $output->writeln('备份文件写入失败，终止写库：' . $backup);
            return 1;
        }
        $output->writeln('已生成备份：' . $backup . '（' . count($plans) . ' 个主题）');

        $now = time(); $done = 0; $fail = 0;
        foreach ($plans as $p) {
            Db::startTrans();
            try {
                Db::name('photo_theme')->where('aid', $aid)->where('id', $p['id'])->update(['tag_id' => $p['new_tag'], 'updatetime' => $now]);
                if (!$p['cate_diff']) { Db::commit(); $done++; continue; }
                Db::name('photo_theme_category')->where('aid', $aid)->where('theme_id', $p['id'])->delete();
                if ($p['new_cates']) {
                    $ins = [];
                    foreach ($p['new_cates'] as $cid) {
                        $ins[] = ['aid' => $aid, 'theme_id' => $p['id'], 'category_id' => $cid, 'createtime' => $now];
                    }
                    Db::name('photo_theme_category')->insertAll($ins);
                }
                Db::commit();
                $done++;
            } catch (\Exception $e) {
                Db::rollback();
                $fail++;
                $output->writeln('!' . $p['id'] . ' ' . $p['name'] . ' 写入失败：' . $e->getMessage());
            }
        }
        $output->writeln('完成：变更主题 ' . $done . '，失败 ' . $fail);
        return $fail > 0 ? 1 : 0;
    }

    private function fmtStat($map, $labelMap)
    {
        $out = [];
        foreach ($labelMap as $k => $lb) {
            $out[] = $lb . '=' . (isset($map[$k]) ? $map[$k] : 0);
        }
        return implode('　', $out);
    }

    private function cateText($ids, $cateNames)
    {
        if (!$ids) return '(空)';
        $arr = [];
        foreach ($ids as $id) $arr[] = isset($cateNames[$id]) ? $cateNames[$id] : ('#' . $id);
        return implode('+', $arr);
    }

    /** 命中详情：节点名/命中层（leaf 叶子名、level 层级名、alias 别名表、keep 保留现有、template 模板票） */
    private function hitText($hits)
    {
        if (!$hits) return '-';
        $arr = [];
        foreach ($hits as $h) $arr[] = $h['name'] . '/' . $h['layer'];
        return implode(',', $arr);
    }
}
