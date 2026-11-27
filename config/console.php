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
    ],
];