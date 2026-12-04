<?php
// +----------------------------------------------------------------------
// | 控制台配置
// +----------------------------------------------------------------------
return [
    // 指令定义
    'commands' => [
        'plantask'=>'app\command\PlanTask',//奖金发放计划任务
        'mqtt'=>'app\command\Mqtt',
        'selfie:cleanup'=>'app\command\SelfieCleanup',//自拍留存清理(每日 crontab 04:00)
        'photo:batchrun'=>'app\command\PhotoBatchRun',//AI照相馆主题模板批量生成执行器(创作/批量生成)
        'photo:batchdispatch'=>'app\command\PhotoBatchDispatch',//批量生成派发flag桥接(cron 每分钟)
        'photo:themeretune'=>'app\command\PhotoThemeRetune',//主题适合标签/创作分类批量校正(默认dry-run)
    ],
];