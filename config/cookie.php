<?php
// +----------------------------------------------------------------------
// | Cookie设置
// +----------------------------------------------------------------------
return [
    // cookie 保存时间
    'expire'    => 0,
    // cookie 保存路径
    'path'      => '/',
    // cookie 有效域名
    'domain'    => '',
    //  cookie 启用安全传输 (生产环境设为 true)
    'secure'    => false,
    // httponly设置 (防止 XSS 脚本读取 cookie)
    'httponly'  => true,
    // 是否使用 setcookie
    'setcookie' => true,
    // samesite 设置，支持 'strict' 'lax' (阻止跨站 POST 请求)
    'samesite'  => 'lax',
];
