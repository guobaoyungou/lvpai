<?php
// +----------------------------------------------------------------------
// | 物联网设备监听       custom_file(lot_device)
// +----------------------------------------------------------------------
// 运行命令      php mqtt_service.php start

use think\App;
use think\facade\Queue;
use think\facade\Log;
use Workerman\Worker;

require_once ROOT_PATH . 'vendor/autoload.php';

// 强制关闭Redis，解决报错
Worker::$pidFile = __DIR__ . '/../runtime/mqtt.pid';
// 初始化 ThinkPHP
$app = new App();
$app->initialize();

$worker = new Worker();
$worker->count = 4;          //  根据 CPU 调整
$worker->name  = 'IotQueueWorker';

$worker->onWorkerStart = function () {

    echo "IoT Queue Worker Started\n";

    try {
        // ThinkPHP Queue 自带循环
        Queue::work();
    } catch (\Throwable $e) {
        writeLog($e->getMessage(), 'mqtt');
    }
};

Worker::runAll();