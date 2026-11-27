<?php
// +----------------------------------------------------------------------
// | 物联网设备监听命令入口       custom_file(lot_device)
// +----------------------------------------------------------------------
if(!defined('MN')){
    define('MN','index');
}
define('ROOT_PATH', __DIR__ . '/');
define('APP_PATH', __DIR__ . '/app');
if((isset($_SERVER['REQUEST_SCHEME']) && 'https' == $_SERVER['REQUEST_SCHEME']) || (isset($_SERVER['SERVER_PORT']) && ('443' == $_SERVER['SERVER_PORT'])) || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && 'https' == $_SERVER['HTTP_X_FORWARDED_PROTO']) || ('https' == $_SERVER['HTTP_X_CLIENT_SCHEME'])){
    define('PRE_URL','https://'.(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : $_SERVER['SERVER_NAME']));
}else{
    define('PRE_URL','https://'.(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : $_SERVER['SERVER_NAME']));
}
require_once  __DIR__."/extend/MqttSubscribe.php";


