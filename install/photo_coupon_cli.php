<?php
/**
 * AI 照相馆优惠券运营 CLI（后台管理界面未做前的最小可用入口）
 *
 * 用法（在站点根目录执行）：
 *   php install/photo_coupon_cli.php list
 *   php install/photo_coupon_cli.php create --name=新客立减1元 --type=1 --money=1 --minprice=0 --tpl_ids= --start=2026-12-08 --end=2026-12-31 --stock=0 --perlimit=1
 *   php install/photo_coupon_cli.php issue --coupon=1 --mid=123 --num=1
 *   php install/photo_coupon_cli.php issue --coupon=1 --all --num=1
 *   php install/photo_coupon_cli.php disable --coupon=1
 *
 * 参数说明：
 *   --type      1=代金券（按 --money 立减）  2=折扣券（--discount 存 0.80 表示 8 折）
 *   --minprice  使用门槛（模板价满多少可用，0=无门槛）
 *   --maxprice  折扣券最高抵扣额（0=不限）
 *   --tpl_ids   适用模板 id，逗号分隔；留空=全部模板
 *   --stock     总发放量（0=不限）
 *   --perlimit  每人限领张数
 *   --all       发给全部会员（仅 status=1 且未冻结）
 *
 * 说明：券模板存 ddwx_photo_coupon，发放到会员后落 ddwx_photo_coupon_record（status 0=未用/1=已用）。
 * 该表与商城 ddwx_coupon 完全隔离，商城订单不会消费照相馆券，反之亦然。
 */
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('ROOT_PATH', dirname(__DIR__) . '/');
require ROOT_PATH . 'vendor/autoload.php';
(new think\App())->initialize();

use think\facade\Db;

$AID = 1;
$argv = $_SERVER['argv'];
$cmd = isset($argv[1]) ? $argv[1] : 'list';
$opt = [];
foreach (array_slice($argv, 2) as $a) {
    if (strpos($a, '--') === 0) {
        $kv = explode('=', substr($a, 2), 2);
        $opt[$kv[0]] = isset($kv[1]) ? $kv[1] : 1;
    }
}
$arg = function ($k, $d = '') use ($opt) { return isset($opt[$k]) ? $opt[$k] : $d; };

switch ($cmd) {
    case 'list':
        $rows = Db::name('photo_coupon')->where('aid', $AID)->order('id desc')->select()->toArray();
        if (!$rows) { echo "（暂无券模板）\n"; break; }
        printf("%-4s %-22s %-4s %-8s %-8s %-8s %-18s %-10s %s\n",
            'ID', '名称', '类型', '面额/折扣', '门槛', '封顶', '适用模板', '有效期', '状态');
        foreach ($rows as $r) {
            printf("%-4d %-22s %-4d %-8s %-8s %-8s %-18s %-10s %s\n",
                $r['id'], $r['name'], $r['type'],
                $r['type'] == 2 ? $r['discount'] . '折位' : '¥' . $r['money'],
                '¥' . $r['minprice'], $r['maxprice'] > 0 ? '¥' . $r['maxprice'] : '不限',
                $r['tpl_ids'] === '' ? '全部' : $r['tpl_ids'],
                date('m-d', $r['starttime']) . '~' . date('m-d', $r['endtime']),
                $r['status'] == 1 ? '启用' : '停用');
        }
        break;

    case 'create':
        $name = $arg('name');
        if ($name === '') { exit("缺少 --name\n"); }
        $start = $arg('start', date('Y-m-d'));
        $end = $arg('end', date('Y-m-d', strtotime('+30 days')));
        $data = [
            'aid' => $AID, 'bid' => 0, 'name' => $name,
            'type' => intval($arg('type', 1)),
            'money' => floatval($arg('money', 0)),
            'discount' => floatval($arg('discount', 0)),
            'minprice' => floatval($arg('minprice', 0)),
            'maxprice' => floatval($arg('maxprice', 0)),
            'tpl_ids' => trim($arg('tpl_ids', '')),
            'starttime' => strtotime($start . ' 00:00:00'),
            'endtime' => strtotime($end . ' 23:59:59'),
            'stock' => intval($arg('stock', 0)),
            'getnum' => 0,
            'perlimit' => intval($arg('perlimit', 1)),
            'status' => intval($arg('status', 1)),
            'sort' => 0, 'createtime' => time(),
        ];
        if ($data['type'] == 1 && $data['money'] <= 0) { exit("代金券需 --money>0\n"); }
        if ($data['type'] == 2 && ($data['discount'] <= 0 || $data['discount'] >= 1)) { exit("折扣券 --discount 需在 0~1 之间，如 0.8\n"); }
        $id = Db::name('photo_coupon')->insertGetId($data);
        echo "已创建券模板 id={$id}，有效期 " . date('Y-m-d', $data['starttime']) . ' ~ ' . date('Y-m-d', $data['endtime']) . "\n";
        break;

    case 'issue':
        $cid = intval($arg('coupon', 0));
        $coupon = Db::name('photo_coupon')->where('aid', $AID)->where('id', $cid)->find();
        if (!$coupon) { exit("券模板不存在: {$cid}\n"); }
        if (intval($coupon['status']) !== 1) { exit("券模板已停用\n"); }
        $num = max(1, intval($arg('num', 1)));
        if (isset($opt['all'])) {
            $mids = Db::name('member')->where('aid', $AID)->where('checkst', 1)->where('isfreeze', 0)->column('id');
        } else {
            $mid = intval($arg('mid', 0));
            if ($mid <= 0) { exit("缺少 --mid=会员ID 或 --all\n"); }
            if (!Db::name('member')->where('aid', $AID)->where('id', $mid)->find()) { exit("会员不存在: {$mid}\n"); }
            $mids = [$mid];
        }
        $ok = 0; $skip = 0;
        foreach ($mids as $mid) {
            // 库存校验
            if (intval($coupon['stock']) > 0 && intval($coupon['getnum']) >= intval($coupon['stock'])) {
                echo "库存已发完，停止发放\n"; break;
            }
            $have = Db::name('photo_coupon_record')->where('aid', $AID)->where('mid', $mid)
                ->where('couponid', $cid)->count();
            if (intval($coupon['perlimit']) > 0 && $have >= intval($coupon['perlimit'])) { $skip++; continue; }
            for ($i = 0; $i < $num; $i++) {
                Db::name('photo_coupon_record')->insert([
                    'aid' => $AID, 'mid' => $mid, 'couponid' => $cid, 'couponname' => $coupon['name'],
                    'type' => $coupon['type'], 'money' => $coupon['money'], 'discount' => $coupon['discount'],
                    'minprice' => $coupon['minprice'], 'maxprice' => $coupon['maxprice'],
                    'tpl_ids' => $coupon['tpl_ids'], 'starttime' => $coupon['starttime'],
                    'endtime' => $coupon['endtime'], 'status' => 0, 'orderid' => 0, 'usetime' => 0,
                    'createtime' => time(),
                ]);
                $ok++;
            }
            Db::name('photo_coupon')->where('id', $cid)->inc('getnum', $num)->update();
        }
        echo "发放完成：成功 {$ok} 张，跳过 {$skip} 人（超出每人限领）\n";
        break;

    case 'disable':
        $cid = intval($arg('coupon', 0));
        Db::name('photo_coupon')->where('aid', $AID)->where('id', $cid)->update(['status' => 0]);
        echo "已停用券模板 {$cid}（已发出的券仍按各自有效期可用）\n";
        break;

    default:
        echo "用法：list | create | issue | disable\n";
}