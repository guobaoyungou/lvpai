<?php
// 临时运维脚本：designerpage 导出/查看（与后台页面设计同一张表）
$c = include '/home/www/ai.eivie.cn/config.php';
$pdo = new PDO('mysql:host='.$c['hostname'].';port='.($c['hostport'] ?: 3306).';dbname='.$c['database'].';charset=utf8mb4', $c['username'], $c['password']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$action = $argv[1] ?? 'show';

if ($action === 'show') {
    $id = intval($argv[2] ?? 136);
    $row = $pdo->query("SELECT id,ishome,name,content FROM ddwx_designerpage WHERE id={$id}")->fetch(PDO::FETCH_ASSOC);
    $content = json_decode($row['content'], true);
    echo "id={$row['id']} ishome={$row['ishome']} name={$row['name']} blocks=" . count($content) . "\n";
    foreach ($content as $b) {
        echo "== {$b['temp']} | id=" . ($b['id'] ?? '-') . "\n";
        echo "  params: " . json_encode($b['params'], JSON_UNESCAPED_UNICODE) . "\n";
        if (!empty($b['data'])) {
            echo "  data[0]: " . json_encode($b['data'][0], JSON_UNESCAPED_UNICODE) . "\n";
        }
    }
} elseif ($action === 'color1') {
    // 找 getAdminSet 存储位置
    $tables = $pdo->query("SHOW TABLES LIKE '%admin%'")->fetchAll(PDO::FETCH_COLUMN);
    echo implode("\n", $tables), "\n";
}
