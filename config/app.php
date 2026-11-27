<?php
// +----------------------------------------------------------------------
// | 应用设置
// +----------------------------------------------------------------------

return [
    // 应用地址
    'app_host'         => env('app.host', ''),
    // 应用的命名空间
    'app_namespace'    => '',
    // 是否启用路由
    'with_route'       => true,
    // 默认应用
    'default_app'      => 'index',
    // 默认时区
    'default_timezone' => 'Asia/Shanghai',

    // 应用映射（自动多应用模式有效）
    'app_map'          => [],
    // 域名绑定（自动多应用模式有效）
    'domain_bind'      => [],
    // 禁止URL访问的应用列表（自动多应用模式有效）
    'deny_app_list'    => [],

    // 异常页面的模板文件
    'exception_tmpl'   => app()->getThinkPath() . 'tpl/think_exception.tpl',

    // 错误显示信息,非调试模式有效
    'error_message'    => '页面错误！请稍后再试～',
    // 显示错误信息
    'show_error_msg'   => false,
	'upload_type'      =>'jpg,jpeg,png,bmp,gif,webp,ico,pem,mp3,ogg,mp4,avi,mov,rmvb,rm,flv,3gp,mpg,mlv,mpe,mpeg,mpv,xls,xlsx,pdf,pdg,doc,docs,docx,ppt,pptx,zip,7z,rar,crt,cer,pfx,JPEG,JPG',
    'upload_mime'      => 'image/jpeg,image/pjpeg,image/png,image/x-png,image/bmp,image/x-ms-bmp,image/gif,image/webp,image/x-icon,image/vnd.microsoft.icon,application/x-x509-ca-cert,application/x-pem-file,text/plain,audio/mpeg,audio/ogg,video/mp4,video/x-msvideo,video/quicktime,application/vnd.rn-realmedia-vbr,application/vnd.rn-realmedia,video/x-flv,video/3gpp,video/mpeg,video/x-ms-asf,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/pdf,application/octet-stream,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-powerpoint,application/vnd.openxmlformats-officedocument.presentationml.presentation,application/zip,application/x-zip-compressed,application/x-7z-compressed,application/vnd.rar,application/x-rar-compressed,application/x-pkcs12',
    'upload_type_image_arr'=>['jpg','jpeg','png','bmp','gif','webp','ico'],
    'upload_type_video_arr'=>['mp4','avi','mov','rmvb','rm','flv','3gp','mpg','mlv','mpe','mpeg','mpv'],
    'upload_type_no_oss_arr'=> ['pem','xls','xlsx','crt','cer','pfx'],//不存oss文件类型
];
