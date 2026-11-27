<?php
// +----------------------------------------------------------------------
// | e2e 临时辅助：为测试 session 写入 mid cache（模拟已登录会员）
// | 用法：php set_login_cache.php <session_id> <mid>
// | 仅测试环境使用，验证后可删除
// +----------------------------------------------------------------------
namespace think;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = new App();
$app->initialize();

$sessionId = isset($argv[1]) ? $argv[1] : '';
$mid = isset($argv[2]) ? intval($argv[2]) : 0;
if (!$sessionId || !$mid) die("usage: php set_login_cache.php <session_id> <mid>\n");

cache($sessionId . '_mid', $mid, 7 * 86400);
echo "OK cache {$sessionId}_mid => {$mid}\n";
