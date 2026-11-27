<?php
/**
 * 点大商城（www.diandashop.com） - 微信公众号小程序商城系统!
 * Copyright © 2020 山东点大网络科技有限公司 保留所有权利
 * =========================================================
 * 版本：V2
 * 授权主体：shop.guobaoyungou.cn
 * 授权域名：guobaoyungou.cn
 * 授权码：TZJcxBSGGdtDBIxFerKVJo
 * ----------------------------------------------
 * 您只能在商业授权范围内使用，不可二次转售、分发、分享、传播
 * 任何企业和个人不得对代码以任何目的任何形式的再发布
 * =========================================================
 */

namespace app\common;

/**
 * 文件上传安全校验工具
 * 提供服务端 MIME 检测，防止扩展名伪造攻击
 */
class UploadSecurity
{
    /**
     * 扩展名 => 合法 MIME 类型映射表
     * 与 config/app.php 的 upload_type 保持同步
     */
    private static $mimeMap = [
        // 图片
        'jpg'   => ['image/jpeg', 'image/pjpeg'],
        'jpeg'  => ['image/jpeg', 'image/pjpeg'],
        'png'   => ['image/png', 'image/x-png'],
        'gif'   => ['image/gif'],
        'bmp'   => ['image/bmp', 'image/x-ms-bmp'],
        'webp'  => ['image/webp'],
        'ico'   => ['image/x-icon', 'image/vnd.microsoft.icon'],
        // 证书/密钥
        'pem'   => ['application/x-x509-ca-cert', 'application/x-pem-file', 'application/octet-stream', 'text/plain'],
        'crt'   => ['application/x-x509-ca-cert', 'application/octet-stream', 'text/plain'],
        'cer'   => ['application/x-x509-ca-cert', 'application/octet-stream', 'text/plain'],
        'pfx'   => ['application/x-pkcs12', 'application/octet-stream'],
        'key'   => ['application/octet-stream', 'text/plain', 'application/x-iwork-keynote-sffkey'],
        // 音频
        'mp3'   => ['audio/mpeg'],
        'ogg'   => ['audio/ogg', 'video/ogg', 'application/ogg'],
        // 视频
        'mp4'   => ['video/mp4'],
        'avi'   => ['video/x-msvideo'],
        'mov'   => ['video/quicktime'],
        'rmvb'  => ['application/vnd.rn-realmedia-vbr', 'application/octet-stream'],
        'rm'    => ['application/vnd.rn-realmedia', 'application/octet-stream'],
        'flv'   => ['video/x-flv', 'application/octet-stream'],
        '3gp'   => ['video/3gpp', 'application/octet-stream'],
        'mpg'   => ['video/mpeg', 'application/octet-stream'],
        'mlv'   => ['application/octet-stream'],
        'mpe'   => ['video/mpeg', 'application/octet-stream'],
        'mpeg'  => ['video/mpeg', 'application/octet-stream'],
        'mpv'   => ['video/mp4', 'application/octet-stream'],
        // 文档
        'pdf'   => ['application/pdf'],
        'doc'   => ['application/msword', 'application/octet-stream', 'application/cdfv2', 'application/x-ole-storage'],
        'docs'  => ['application/msword', 'application/octet-stream', 'application/cdfv2', 'application/x-ole-storage'],
        'docx'  => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip', 'application/octet-stream'],
        'xls'   => ['application/vnd.ms-excel', 'application/octet-stream', 'application/cdfv2', 'application/x-ole-storage'],
        'xlsx'  => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/x-zip', 'application/octet-stream'],
        'ppt'   => ['application/vnd.ms-powerpoint', 'application/octet-stream', 'application/cdfv2', 'application/x-ole-storage'],
        'pptx'  => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/x-zip', 'application/octet-stream'],
        'pdg'   => ['application/octet-stream'],
        // 压缩包
        'zip'   => ['application/zip', 'application/x-zip-compressed', 'application/x-zip'],
        '7z'    => ['application/x-7z-compressed'],
        'rar'   => ['application/vnd.rar', 'application/x-rar-compressed'],
        // 纯文本（校验文件专用）
        'txt'   => ['text/plain'],
        'html'  => ['text/html'],
    ];

    /**
     * 检测文件的真实 MIME 类型（基于文件内容，非客户端上报）
     *
     * @param string $filePath 文件绝对路径（临时文件或已移动的文件）
     * @return string|false MIME 类型，失败返回 false
     */
    public static function detectMime($filePath)
    {
        if (!file_exists($filePath)) {
            return false;
        }
        if (function_exists('finfo_file')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $filePath);
            finfo_close($finfo);
            if ($mime !== false) {
                return strtolower($mime);
            }
        }
        // 回退方案（PHP 4.3+ 内置）
        if (function_exists('mime_content_type')) {
            $mime = mime_content_type($filePath);
            if ($mime !== false) {
                return strtolower($mime);
            }
        }
        // 最终回退：通过文件头魔数（Magic Bytes）检测
        // 兼容 fileinfo 未安装或 magic 数据库损坏的 LNMP 环境
        return self::detectMimeByHeader($filePath);
    }

    /**
     * 通过文件头魔数检测文件格式
     * 当 finfo_file / mime_content_type 不可用时的兜底方案
     *
     * @param string $filePath
     * @return string|false
     */
    private static function detectMimeByHeader($filePath)
    {
        $fp = @fopen($filePath, 'rb');
        if (!$fp) return false;
        $header = @fread($fp, 16);
        @fclose($fp);
        if ($header === false || strlen($header) < 4) return false;

        // OLE2 复合文档：DOC / XLS / PPT 共用
        if (substr($header, 0, 8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            return 'application/vnd.ms-excel';
        }
        // ZIP 压缩包：DOCX / XLSX / PPTX / ZIP 共用
        if (substr($header, 0, 4) === "\x50\x4B\x03\x04") {
            return 'application/zip';
        }
        // PDF
        if (substr($header, 0, 4) === "\x25\x50\x44\x46") {
            return 'application/pdf';
        }
        // PEM / CRT / CER / KEY（以 -----BEGIN 开头的文本证书）
        if (substr($header, 0, 5) === "\x2D\x2D\x2D\x2D\x2D") {
            return 'text/plain';
        }
        // PFX（PKCS#12 二进制证书，DER 开头）
        if (substr($header, 0, 4) === "\x30\x82") {
            return 'application/x-pkcs12';
        }
        // ICO
        if (substr($header, 0, 4) === "\x00\x00\x01\x00") {
            return 'image/x-icon';
        }
        // PNG
        if (substr($header, 0, 8) === "\x89\x50\x4E\x47\x0D\x0A\x1A\x0A") {
            return 'image/png';
        }
        // JPEG
        if (substr($header, 0, 3) === "\xFF\xD8\xFF") {
            return 'image/jpeg';
        }
        // GIF
        if (substr($header, 0, 4) === "\x47\x49\x46\x38") {
            return 'image/gif';
        }
        // BMP
        if (substr($header, 0, 2) === "\x42\x4D") {
            return 'image/bmp';
        }
        // WebP (RIFF + WEBP)
        if (substr($header, 0, 4) === "\x52\x49\x46\x46" && substr($header, 8, 4) === "\x57\x45\x42\x50") {
            return 'image/webp';
        }
        // AVI (RIFF + AVI)
        if (substr($header, 0, 4) === "\x52\x49\x46\x46" && substr($header, 8, 4) === "\x41\x56\x49\x20") {
            return 'video/x-msvideo';
        }
        // MOV/MP4/3GP/MPV (ISO BMFF ftyp box)
        if (strlen($header) >= 12 && substr($header, 4, 4) === "\x66\x74\x79\x70") {
            $brand = substr($header, 8, 4);
            $brandMap = [
                'qt  ' => 'video/quicktime',
                'mp42' => 'video/mp4',
                'mp41' => 'video/mp4',
                'isom' => 'video/mp4',
                'avc1' => 'video/mp4',
                '3gp'  => 'video/3gpp',
                '3g2'  => 'video/3gpp',
            ];
            return isset($brandMap[$brand]) ? $brandMap[$brand] : 'video/mp4';
        }
        // FLV
        if (substr($header, 0, 3) === "\x46\x4C\x56") {
            return 'video/x-flv';
        }
        // MPG / MPE / MPEG (MPEG-PS or MPEG sequence)
        if (substr($header, 0, 4) === "\x00\x00\x01\xBA" || substr($header, 0, 4) === "\x00\x00\x01\xB3") {
            return 'video/mpeg';
        }
        // MP3 (ID3 tag or MPEG frame sync)
        if (substr($header, 0, 3) === "\x49\x44\x33" || substr($header, 0, 2) === "\xFF\xFB") {
            return 'audio/mpeg';
        }
        // OGG
        if (substr($header, 0, 4) === "\x4F\x67\x67\x53") {
            return 'audio/ogg';
        }
        // RM / RMVB (RealMedia .RMF)
        if (substr($header, 0, 4) === "\x2E\x52\x4D\x46") {
            return 'application/vnd.rn-realmedia';
        }
        // RAR
        if (substr($header, 0, 4) === "\x52\x61\x72\x21") {
            return 'application/vnd.rar';
        }
        // 7z
        if (substr($header, 0, 4) === "\x37\x7A\xBC\xAF") {
            return 'application/x-7z-compressed';
        }
        // MLV（Magic Lantern 原始视频，无标准头；其他未知二进制）
        // 返回 octet-stream 作为安全兜底：扩展名白名单已限制类型 + upload 目录禁PHP
        // 注意：此兜底仅在 finfo_file 和 mime_content_type 均不可用时触发
        return 'application/octet-stream';
    }

    /**
     * 通过文件头魔数校验图片格式（最终兜底）
     * 用于 finfo_file 和 getimagesize 均无法正确识别的特殊图片
     * （如微信截图、APNG、含非标准 chunk 的 PNG 等）
     *
     * @param string $filePath  文件绝对路径
     * @param string $extension 声明的扩展名（小写）
     * @return bool  文件头匹配返回 true
     */
    public static function validateByMagicBytes($filePath, $extension)
    {
        $fp = @fopen($filePath, 'rb');
        if (!$fp) return false;
        $header = @fread($fp, 16);
        @fclose($fp);
        if ($header === false || strlen($header) < 4) return false;

        // 扩展名与文件头签名一一对应校验
        switch ($extension) {
            case 'png':
                // PNG 签名: 89 50 4E 47 0D 0A 1A 0A (固定 8 字节)
                return (strlen($header) >= 8 && substr($header, 0, 8) === "\x89\x50\x4E\x47\x0D\x0A\x1A\x0A");
            case 'jpg':
            case 'jpeg':
                // JPEG 签名: FF D8 FF
                return (substr($header, 0, 3) === "\xFF\xD8\xFF");
            case 'gif':
                // GIF 签名: 47 49 46 38 (GIF8)
                return (substr($header, 0, 4) === "\x47\x49\x46\x38");
            case 'bmp':
                // BMP 签名: 42 4D (BM)
                return (substr($header, 0, 2) === "\x42\x4D");
            case 'webp':
                // WebP 签名: RIFF....WEBP
                return (strlen($header) >= 12 && substr($header, 0, 4) === "\x52\x49\x46\x46" && substr($header, 8, 4) === "\x57\x45\x42\x50");
            case 'ico':
                // ICO 签名: 00 00 01 00
                return (substr($header, 0, 4) === "\x00\x00\x01\x00");
            default:
                return false;
        }
    }

    /**
     * 暂存文件到临时目录并获取路径（用于上传后检测真实 MIME）
     * 仅用于 ThinkPHP request()->file() 获取的文件对象
     *
     * @param \think\File $file ThinkPHP 文件对象
     * @return string|false 文件真实路径，失败返回 false
     */
    public static function getRealPath($file)
    {
        if (method_exists($file, 'getRealPath')) {
            return $file->getRealPath() ?: false;
        }
        if (method_exists($file, 'getPathname')) {
            return $file->getPathname() ?: false;
        }
        return false;
    }

    /**
     * 危险 MIME 黑名单（非图片文件兜底检测）
     * finfo_file 对不同系统/版本的 Office 文档返回值千差万别，
     * 无法靠白名单穷举，因此对非图片文件改为黑名单策略：
     * 只要真实 MIME 不是脚本/可执行文件等危险类型，就放行
     */
    private static $dangerousMimes = [
        'text/x-php',
        'application/x-php',
        'application/x-httpd-php',
        'text/html',
        'application/xhtml+xml',
        'text/javascript',
        'application/javascript',
        'application/x-javascript',
        'text/x-perl',
        'application/x-perl',
        'text/x-python',
        'application/x-python',
        'application/x-sh',
        'text/x-shellscript',
        'application/x-executable',
        'application/x-msdownload',
        'application/x-dosexec',
        'application/x-msdos-program',
        'application/x-shockwave-flash',
        'application/x-csh',
        'application/x-ksh',
        // PHP 短标签/混淆代码可能被 finfo 误判为纯文本，加入黑名单
        // 不影响 .txt/.pem/.crt/.cer/.key 的正常使用（白名单精确匹配直接通过）
        'text/plain',
    ];

    /**
     * 校验上传文件的真实 MIME 是否匹配声明的扩展名
     * - 图片类型：严格 finfo + getimagesize 双重检测
     * - 非图片类型：扩展名白名单 + 危险 MIME 黑名单兜底
     *
     * @param string $filePath   文件绝对路径
     * @param string $extension  声明的扩展名（小写）
     * @return bool  通过返回 true，不通过返回 false
     */
    public static function validateMime($filePath, $extension)
    {
        $extension = strtolower($extension);

        // 扩展名不在白名单内，直接拒绝
        if (!isset(self::$mimeMap[$extension])) {
            return false;
        }

        $realMime = self::detectMime($filePath);
        $allowedMimes = self::$mimeMap[$extension];

        // 如果 finfo_file 能正常工作，优先用 MIME 精确匹配
        if ($realMime !== false && in_array($realMime, $allowedMimes)) {
            return true;
        }

        // 如果 finfo_file 失败（Windows 常见），或 MIME 不匹配，
        // 图片类型用 getimagesize 做二次验证
        $imageTypes = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'ico'];
        if (in_array($extension, $imageTypes)) {
            $imgInfo = @getimagesize($filePath);
            if ($imgInfo !== false) {
                // getimagesize 成功读取 → 确认是合法图片文件
                // 不要求类型必须和扩展名完全匹配：
                // 微信截图、浏览器等工具常把 JPEG 保存为 .png 扩展名
                // 安全性：扩展名白名单已限制 + upload 目录禁 PHP 执行
                $icoType = defined('IMAGETYPE_ICO') ? IMAGETYPE_ICO : 17;
                $validImageTypes = [
                    IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF,
                    IMAGETYPE_BMP, IMAGETYPE_WEBP, $icoType,
                ];
                if (in_array($imgInfo[2], $validImageTypes)) {
                    return true;
                }
            }
            // 最终兜底：通过文件头魔数校验
            // 某些特殊 PNG（如 APNG、含非标准 chunk 的 PNG）会导致
            // finfo_file 返回非标准 MIME 且 getimagesize 识别失败，
            // 但文件头签名证明它确实是合法的该格式图片
            if (self::validateByMagicBytes($filePath, $extension)) {
                return true;
            }
            return false;
        }

        // 非图片类型：黑名单兜底检测
        // finfo_file 对文档/压缩包/音视频的返回值因系统而异，
        // 只要未命中危险 MIME（脚本/可执行文件），即放行
        // 安全性：扩展名白名单已限制类型 + upload 目录禁止 PHP 执行
        if ($realMime !== false && !in_array($realMime, self::$dangerousMimes)) {
            return true;
        }

        return false;
    }
}
