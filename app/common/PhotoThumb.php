<?php
/**
 * AI 照相馆封面缩略图（移动端提速）
 * ============================================================
 * 背景：存量封面多为 2K PNG（古风 578 张均 3.9MB、证照 49 张均 1.8MB），
 *       移动端列表/轮播直用原图，一屏 20 张即 70MB+，加载缓慢。
 * 方案：GD 按需生成 800px JPEG 缩略图落盘 upload/photo_thumb/w800/（约 100KB，减 96%），
 *       移动端接口输出点经 path()/url() 取缩略图；缺失时惰性生成，失败兜底原图。
 * 原图始终保留：后台编辑、详情大图等场景不受影响。
 */
namespace app\common;

class PhotoThumb
{
    /** 缩略图宽度档位（移动端 375-390 视口 @2x 足够） */
    const WIDTH = 800;
    /** JPEG 生成质量 */
    const QUALITY = 82;
    /** 免处理阈值：JPEG 且宽不超档且体积小于此值直接用原图 */
    const SKIP_SIZE = 204800;

    /** 返回缩略图相对路径（不含域名；不可处理/失败一律兜底原图原值） */
    public static function path($cover, $w = 0)
    {
        $cover = trim((string)$cover);
        if ($cover === '') return '';
        $w = $w > 0 ? intval($w) : self::WIDTH;
        $rel = self::normalize($cover);
        if ($rel === '' || !is_file(ROOT_PATH . $rel)) return $cover;
        $thumb = 'upload/photo_thumb/w' . $w . '/' . md5($rel) . '_' . $w . '.jpg';
        $abs = ROOT_PATH . $thumb;
        if (is_file($abs)) return $thumb;
        if (self::isSmallJpeg(ROOT_PATH . $rel, $w)) return $cover;
        return self::generate(ROOT_PATH . $rel, $abs, $w) ? $thumb : $cover;
    }

    /** 返回缩略图完整 URL（PRE_URL 未定义时兜底站点域名，与 PhotoBatchRun 同规则） */
    public static function url($cover, $w = 0)
    {
        $cover = trim((string)$cover);
        if ($cover === '' || preg_match('#^https?://#i', $cover)) return $cover; // 空/完整 URL 原样
        $rel = self::path($cover, $w);
        if ($rel === '' || self::normalize($cover) === '') return $cover; // 非法值（穿越等）不拼域名
        $pre = defined('PRE_URL') ? PRE_URL : 'https://ai.eivie.cn';
        return $pre . '/' . ltrim($rel, '/');
    }

    /** 仅生成缩略文件（预热/增量挂接用），返回是否可用（含已存在/免处理） */
    public static function ensure($cover, $w = 0)
    {
        $cover = trim((string)$cover);
        if ($cover === '') return false;
        $w = $w > 0 ? intval($w) : self::WIDTH;
        $rel = self::normalize($cover);
        if ($rel === '' || !is_file(ROOT_PATH . $rel)) return false;
        $abs = ROOT_PATH . 'upload/photo_thumb/w' . $w . '/' . md5($rel) . '_' . $w . '.jpg';
        if (is_file($abs)) return true;
        if (self::isSmallJpeg(ROOT_PATH . $rel, $w)) return true;
        return self::generate(ROOT_PATH . $rel, $abs, $w);
    }

    /** 规范化：只接受 upload/ 目录内图片（禁止目录穿越，与 PhotoAiTag::readImage 同规则），返回相对路径 */
    private static function normalize($cover)
    {
        if (preg_match('#^https?://#i', $cover)) {
            // 本站绝对 URL 剥域名；外域图交给 is_file 兜底原值
            $cover = preg_replace('#^https?://[^/]+/#i', '', $cover);
        }
        $cover = ltrim($cover, '/');
        if (strpos($cover, 'upload/') !== 0 || strpos($cover, '..') !== false) return '';
        $ext = strtolower(pathinfo($cover, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) return ''; // 视频等非图片直接兜底
        return $cover;
    }

    private static function isSmallJpeg($src, $w)
    {
        $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg'])) return false;
        if (filesize($src) > self::SKIP_SIZE) return false;
        $info = @getimagesize($src);
        return $info && $info[0] <= $w;
    }

    /** GD 缩放转 JPEG；不放大（目标宽取 min(档位, 源宽)），白底兜 PNG 透明通道 */
    private static function generate($src, $dst, $w)
    {
        try {
            if (!function_exists('imagecreatetruecolor')) return false;
            $info = @getimagesize($src);
            if (!$info || $info[0] <= 0) return false;
            list($sw, $sh) = $info;
            if ($info[2] === IMAGETYPE_JPEG) $im = @imagecreatefromjpeg($src);
            elseif ($info[2] === IMAGETYPE_PNG) $im = @imagecreatefrompng($src);
            elseif ($info[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) $im = @imagecreatefromwebp($src);
            else return false;
            if (!$im) return false;
            $tw = min($w, $sw);
            $th = max(1, intval(round($sh * $tw / $sw)));
            $out = imagecreatetruecolor($tw, $th);
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
            imagecopyresampled($out, $im, 0, 0, 0, 0, $tw, $th, $sw, $sh);
            imagedestroy($im);
            $dir = dirname($dst);
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $ok = @imagejpeg($out, $dst, self::QUALITY);
            imagedestroy($out);
            // 极端小图缩略反而更大时弃用（兜底原图）
            if ($ok && @filesize($dst) >= filesize($src)) { @unlink($dst); return false; }
            return (bool)$ok;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
