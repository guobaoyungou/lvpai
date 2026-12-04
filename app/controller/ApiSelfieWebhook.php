<?php
// +----------------------------------------------------------------------
// | 自拍功能 — 异步生成执行端点（克隆 ApiPhotoWebhook 范式，secret 独立）
// +----------------------------------------------------------------------
// | 职责：接收 HMAC-SHA256 验签的异步触发（来自 ApiSelfie 的非阻塞自请求），
// |       执行自拍订单生成状态机：1已支付待生成 → 2生成中 → 3完成/4失败 → 5已退款
// |       选片成片生成：0待生成 → 4生成中 → 1待付款/3失败（抓拍后自动，成本=商户Token）
// |       源图取自 ddwx_selfie_capture.orig_path（私有目录），成品落
// |       upload/selfie_private/{aid}/gen/（私有目录，photoUrl 签名端点交付）
// |       计费主体=商户：生成前扣商户 Token（ai_token_log 流水可追溯），失败退回；
// |       C 端用户不扣点；免费单关账、金额单微信渠道退款
// | 安全：无登录态（BaseController 直继承），全靠验签 + aid 归属校验
// | 超时防护：执行限时 15 分钟；订单级互斥（status=1 乐观锁防并发重复执行）
// +----------------------------------------------------------------------
namespace app\controller;

use app\BaseController;
use think\facade\Db;
use photo\NodeToolClient;

class ApiSelfieWebhook extends BaseController
{
    public function initialize()
    {
        // 无登录态；安全完全依赖 HMAC 验签（与 ApiPhotoWebhook 同级）
    }

    /**
     * 生成执行入口
     * POST aid, order_id, ts, sign（HMAC-SHA256，±300s 时间窗；密钥=ddwx_selfie_set.webhook_secret）
     */
    public function execute()
    {
        @set_time_limit(900);
        @ini_set('memory_limit', '512M');

        $aid     = intval(input('post.aid', 0));
        $orderId = intval(input('post.order_id', 0));
        $ts      = intval(input('post.ts', 0));
        $sign    = trim((string)input('post.sign', ''));
        if ($aid <= 0 || $orderId <= 0) die('params error');

        $cfg = Db::name('selfie_set')->where('aid', $aid)->find();
        if (!$cfg || !$cfg['webhook_secret'] || $cfg['status'] != 1) die('not enabled');
        if (!NodeToolClient::verifySign($cfg['webhook_secret'], $aid, $orderId, $ts, $sign)) {
            writeLog('selfie webhook sign verify failed, order=' . $orderId, 'selfie');
            die('sign error');
        }

        // 订单级互斥：仅 status=1（已支付待生成）允许进入，防并发重复执行
        $order = Db::name('selfie_order')->where('aid', $aid)->where('id', $orderId)->find();
        if (!$order) die('order not found');
        if ($order['status'] != 1) die('skip status=' . $order['status']);

        $updated = Db::name('selfie_order')
            ->where('id', $orderId)
            ->where('status', 1) // 乐观锁：并发时只有一个请求能推进
            ->update(['status' => 2, 'trigger_time' => time(), 'job_id' => '', 'error_msg' => '']);
        if (!$updated) die('already running');

        $this->_runOrder($aid, $order);
        die('done');
    }

    /**
     * 选片成片生成执行入口（门店选片相册：抓拍落库后自动生成待售成片）
     * POST aid, pick_id, ts, sign（HMAC-SHA256，±300s 时间窗；密钥=ddwx_selfie_set.webhook_secret）
     * 状态机：0待生成 → 4生成中 → 1待付款(可轮播可选) / 3失败（乐观锁防并发重复执行）
     */
    public function executePick()
    {
        @set_time_limit(900);
        @ini_set('memory_limit', '512M');

        $aid    = intval(input('post.aid', 0));
        $pickId = intval(input('post.pick_id', 0));
        $ts     = intval(input('post.ts', 0));
        $sign   = trim((string)input('post.sign', ''));
        if ($aid <= 0 || $pickId <= 0) die('params error');

        $cfg = Db::name('selfie_set')->where('aid', $aid)->find();
        if (!$cfg || !$cfg['webhook_secret'] || $cfg['status'] != 1) die('not enabled');
        if (!NodeToolClient::verifySign($cfg['webhook_secret'], $aid, $pickId, $ts, $sign)) {
            writeLog('selfie pick sign verify failed, pick=' . $pickId, 'selfie');
            die('sign error');
        }

        $pick = Db::name('selfie_pick')->where('aid', $aid)->where('id', $pickId)->find();
        if (!$pick) die('pick not found');
        if ($pick['status'] != 0) die('skip status=' . $pick['status']);

        // 乐观锁：仅 0待生成 允许进入，并发时只有一个请求能推进
        $updated = Db::name('selfie_pick')->where('id', $pickId)->where('status', 0)->update([
            'status' => 4, 'gen_time' => time(), 'job_id' => '', 'error_msg' => '',
        ]);
        if (!$updated) die('already running');

        $this->_runPick($aid, $pick, $cfg);
        die('done');
    }

    /**
     * 选片成片生成（计费主体=商户：C 端用户不扣点不支付 token）
     * 生成前按模板 point_price 扣抓拍所属商户 Token（余额不足即失败，不产生欠账）；
     * 引擎失败/落图失败退回商户 Token。bid<=0 或商户无行（平台自营）0 成本生成。
     */
    private function _runPick($aid, $pick, $cfg)
    {
        $pickId = intval($pick['id']);

        // 1) 源图：抓拍私有原图（capture 归属校验）
        $cap = Db::name('selfie_capture')->where('aid', $aid)->where('id', intval($pick['capture_id']))->find();
        if (!$cap || empty($cap['orig_path'])) {
            $this->_failPick($aid, $pickId, '抓拍原图缺失（可能已到期清理）');
            return;
        }
        $file = ROOT_PATH . ltrim((string)$cap['orig_path'], '/');
        $bin = is_file($file) ? file_get_contents($file) : false;
        if ($bin === false || strlen($bin) < 256) {
            $this->_failPick($aid, $pickId, '抓拍原图读取失败');
            return;
        }

        // 2) 商户扣点（成本承担方=抓拍所属商户；流水 task_id=picknum 可追溯）
        $cost = intval($pick['point_cost']);
        if ($cost > 0) {
            $rs = self::businessConsumeToken($aid, intval($pick['bid']), $cost, (string)$pick['picknum'], '选片成片生成:' . $pick['template_name']);
            if (!$rs['status']) {
                $this->_failPick($aid, $pickId, $rs['msg'] ? $rs['msg'] : '商户Token扣减失败');
                return;
            }
        }

        // 3) 组装管线入参（模板参数快照透传 + 用户照片；P1 单照片契约，键=photo）
        $tplParams = json_decode($pick['params'] ? $pick['params'] : '{}', true);
        if (!is_array($tplParams)) $tplParams = [];
        $params = ['photo' => ['type' => 'image', 'data' => base64_encode($bin)]];
        foreach (['prompt', 'spec', 'bg_color'] as $k) {
            if (isset($tplParams[$k]) && $tplParams[$k] !== '') $params[$k] = (string)$tplParams[$k];
        }

        // 4) 调引擎执行
        $result = NodeToolClient::runWorkflow($aid, $pick['workflow_id'], $params);
        if (!empty($result['job_id'])) {
            Db::name('selfie_pick')->where('id', $pickId)->update(['job_id' => $result['job_id']]);
        }
        if (!$result['status']) {
            $this->_failPick($aid, $pickId, $result['msg'] ? $result['msg'] : '生成失败', $cost > 0);
            return;
        }

        // 5) 提取成品：私有目录落无水印成片 + 公开目录落水印预览（轮播/选片展示用）
        $img = NodeToolClient::extractFirstImage($result['outputs']);
        if (!$img) {
            $this->_failPick($aid, $pickId, '生成结果中无图像输出', $cost > 0);
            return;
        }
        $relPath = $this->_savePickImage($aid, $img['data'], $img['mime']);
        if ($relPath === false) {
            $this->_failPick($aid, $pickId, '成片保存失败', $cost > 0);
            return;
        }
        $wmPath = $this->_savePickPreview($aid, $img['data'], $cfg);
        if ($wmPath === false) {
            @unlink(ROOT_PATH . $relPath);
            $this->_failPick($aid, $pickId, '成片预览保存失败', $cost > 0);
            return;
        }

        // 6) 完成（仅生成中可收尾，防并发覆盖）
        $updated = Db::name('selfie_pick')->where('id', $pickId)->where('status', 4)->update([
            'status'      => 1,
            'output_path' => $relPath,
            'wm_path'     => $wmPath,
            'output_meta' => json_encode([
                'mime'  => $img['mime'],
                'width' => $img['width'],
                'height' => $img['height'],
            ], JSON_UNESCAPED_UNICODE),
            'error_msg'   => '',
        ]);
        if (!$updated) {
            // 状态已被并发推进，不留孤立成品
            @unlink(ROOT_PATH . $relPath);
            @unlink(ROOT_PATH . $wmPath);
            return;
        }
        writeLog('selfie pick completed id=' . $pickId . ' path=' . $relPath . ' biz_cost=' . $cost, 'selfie');
    }

    /**
     * 选片成片失败：4生成中 → 3失败；已扣商户 Token 时先退回（不欠账不留残账）
     */
    private function _failPick($aid, $pickId, $errorMsg, $refundPoint = false)
    {
        if ($refundPoint) {
            $pick = Db::name('selfie_pick')->where('id', $pickId)->find();
            if ($pick && intval($pick['point_cost']) > 0) {
                self::businessRefundToken($aid, intval($pick['bid']), intval($pick['point_cost']), (string)$pick['picknum'], '选片成片生成失败退点');
            }
        }
        $updated = Db::name('selfie_pick')->where('id', $pickId)->where('status', 4)->update([
            'status'    => 3,
            'error_msg' => mb_substr($errorMsg, 0, 240),
        ]);
        if ($updated) writeLog('selfie pick failed id=' . $pickId . ' err=' . $errorMsg, 'selfie');
    }

    /**
     * 无水印成片落私有目录（魔数校验；upload/selfie_private/{aid}/pick/{Ym}/，nginx deny 直读）
     * @return string|false 相对路径 | false
     */
    private function _savePickImage($aid, $b64, $mime)
    {
        $bin = base64_decode((string)$b64, true);
        if ($bin === false || strlen($bin) < 256) return false;
        $sz = @getimagesizefromstring($bin);
        if (!$sz || !in_array($sz[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP])) return false;
        $ext = $sz[2] == IMAGETYPE_PNG ? 'png' : ($sz[2] == IMAGETYPE_WEBP ? 'webp' : 'jpg');
        $ym = date('Ym');
        $dir = ROOT_PATH . 'upload/selfie_private/' . intval($aid) . '/pick/' . $ym;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
        $name = date('d_His') . bin2hex(random_bytes(5)) . '.' . $ext;
        if (@file_put_contents($dir . '/' . $name, $bin) === false) return false;
        return 'upload/selfie_private/' . intval($aid) . '/pick/' . $ym . '/' . $name;
    }

    /**
     * 水印预览落公开目录（upload/{aid}/selfie_pick/{Ym}/，短边≤720，GD 水印与工作台同源）
     * @return string|false 相对路径 | false
     */
    private function _savePickPreview($aid, $b64, $cfg)
    {
        $bin = base64_decode((string)$b64, true);
        if ($bin === false || strlen($bin) < 256) return false;
        $im = @imagecreatefromstring($bin);
        if (!$im) return false;
        $w = imagesx($im); $h = imagesy($im);
        $dw = $w; $dh = $h;
        $short = min($w, $h);
        if ($short > 720) {
            $scale = 720 / $short;
            $dw = max(1, intval($w * $scale));
            $dh = max(1, intval($h * $scale));
        }
        $wm = imagecreatetruecolor($dw, $dh);
        if (!$wm) { imagedestroy($im); return false; }
        imagecopyresampled($wm, $im, 0, 0, 0, 0, $dw, $dh, $w, $h);
        imagedestroy($im);
        if (!empty($cfg['water_on'])) $this->_drawWatermark($wm, $dw, $dh, isset($cfg['water_text']) ? $cfg['water_text'] : '', $aid);
        $ym = date('Ym');
        $pubDir = ROOT_PATH . 'upload/' . intval($aid) . '/selfie_pick/' . $ym;
        if (!is_dir($pubDir) && !@mkdir($pubDir, 0755, true)) { imagedestroy($wm); return false; }
        $rel = 'upload/' . intval($aid) . '/selfie_pick/' . $ym . '/' . date('d_His') . bin2hex(random_bytes(5)) . '_wm.jpg';
        if (!imagejpeg($wm, ROOT_PATH . $rel, 85)) { imagedestroy($wm); return false; }
        imagedestroy($wm);
        return $rel;
    }

    /** 右下角半透明品牌紫（#8B7BC7）底条 + 白字水印（msyh.ttf；与 SelfieCapture 同源） */
    private function _drawWatermark($im, $dw, $dh, $text, $aid = 0)
    {
        $text = ($text !== '' && $text !== null) ? $text : brandName($aid) . ' · AI生成预览'; // 默认水印取后台商家名称
        $pad = 10;
        $font = ROOT_PATH . 'static/fonts/msyh.ttf';
        if (is_readable($font)) {
            $fs = max(13, intval($dw / 56));
            $box = imagettfbbox($fs, 0, $font, $text);
            $tw = abs($box[4] - $box[0]);
            $th = abs($box[5] - $box[1]);
            $pad = max(8, intval($fs * 0.7));
            imagealphablending($im, true);
            $bg = imagecolorallocatealpha($im, 0x8B, 0x7B, 0xC7, 72);
            $x1 = max(0, $dw - $tw - $pad * 3);
            $y1 = max(0, $dh - $th - $pad * 2);
            imagefilledrectangle($im, $x1, $y1, $dw, $dh, $bg);
            $fg = imagecolorallocate($im, 255, 255, 255);
            imagettftext($im, $fs, 0, $x1 + $pad, $dh - $pad, $fg, $font, $text);
        } else {
            // 字体缺失兜底（部署异常，白字黑底简易水印）
            $tw = imagefontwidth(4) * strlen($text);
            imagefilledrectangle($im, $dw - $tw - 16, $dh - 24, $dw, $dh, imagecolorallocate($im, 0, 0, 0));
            imagestring($im, 4, $dw - $tw - 8, $dh - 20, $text, imagecolorallocate($im, 255, 255, 255));
        }
    }

    /**
     * 执行单个订单的生成（状态机核心）
     */
    private function _runOrder($aid, $order)
    {
        $orderId = $order['id'];

        // 1) 源图：抓拍私有原图（capture 归属校验）
        $cap = Db::name('selfie_capture')->where('aid', $aid)->where('id', intval($order['capture_id']))->find();
        if (!$cap || empty($cap['orig_path'])) {
            $this->_fail($aid, $orderId, '抓拍原图缺失（可能已到期清理）');
            return;
        }
        $file = ROOT_PATH . ltrim((string)$cap['orig_path'], '/');
        $bin = is_file($file) ? file_get_contents($file) : false;
        if ($bin === false || strlen($bin) < 256) {
            $this->_fail($aid, $orderId, '抓拍原图读取失败');
            return;
        }

        // 2) 组装管线入参（模板参数快照透传 + 用户照片；P1 单照片契约，键=photo）
        $tplParams = json_decode($order['params'] ? $order['params'] : '{}', true);
        if (!is_array($tplParams)) $tplParams = [];
        $params = ['photo' => ['type' => 'image', 'data' => base64_encode($bin)]];
        foreach (['prompt', 'spec', 'bg_color'] as $k) {
            if (isset($tplParams[$k]) && $tplParams[$k] !== '') $params[$k] = (string)$tplParams[$k];
        }

        // 3) 调引擎执行（P1 单次调用；派发丢失由 ApiSelfie::status 补偿触发兜底）
        $result = NodeToolClient::runWorkflow($aid, $order['workflow_id'], $params);

        if (!empty($result['job_id'])) {
            Db::name('selfie_order')->where('id', $orderId)->update(['job_id' => $result['job_id']]);
        }
        if (!$result['status']) {
            $this->_fail($aid, $orderId, $result['msg'] ? $result['msg'] : '生成失败');
            return;
        }

        // 4) 提取成品并落私有目录（区别于 photo 公开目录：签名 URL 交付，防盗链）
        $img = NodeToolClient::extractFirstImage($result['outputs']);
        if (!$img) {
            $this->_fail($aid, $orderId, '生成结果中无图像输出');
            return;
        }
        $relPath = $this->_savePrivateImage($aid, $img['data'], $img['mime']);
        if ($relPath === false) {
            $this->_fail($aid, $orderId, '成品保存失败');
            return;
        }

        // 5) 完成（仅生成中可收尾，防人工退款/并发恢复覆盖）
        $updated = Db::name('selfie_order')->where('id', $orderId)->where('status', 2)->update([
            'status'       => 3,
            'output_path'  => $relPath,
            'output_meta'  => json_encode([
                'mime'  => $img['mime'],
                'width' => $img['width'],
                'height' => $img['height'],
            ], JSON_UNESCAPED_UNICODE),
            'finish_time'  => time(),
            'error_msg'    => '',
        ]);
        if (!$updated) {
            @unlink(ROOT_PATH . $relPath); // 状态已被推进，不留孤立成品
            return;
        }
        writeLog('selfie order completed id=' . $orderId . ' path=' . $relPath, 'selfie');
    }

    /**
     * 成品落私有目录（魔数校验；upload/selfie_private/{aid}/gen/{Ym}/，nginx deny 直读）
     * @return string|false 相对路径 | false
     */
    private function _savePrivateImage($aid, $b64, $mime)
    {
        $bin = base64_decode((string)$b64, true);
        if ($bin === false || strlen($bin) < 256) return false;
        $sz = @getimagesizefromstring($bin);
        if (!$sz || !in_array($sz[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP])) return false;
        $ext = $sz[2] == IMAGETYPE_PNG ? 'png' : ($sz[2] == IMAGETYPE_WEBP ? 'webp' : 'jpg');
        $ym = date('Ym');
        $dir = ROOT_PATH . 'upload/selfie_private/' . intval($aid) . '/gen/' . $ym;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
        $name = date('d_His') . bin2hex(random_bytes(5)) . '.' . $ext;
        if (@file_put_contents($dir . '/' . $name, $bin) === false) return false;
        return 'upload/selfie_private/' . intval($aid) . '/gen/' . $ym . '/' . $name;
    }

    /**
     * 失败处理：状态 4 + 自动退款
     */
    private function _fail($aid, $orderId, $errorMsg)
    {
        $order = Db::name('selfie_order')->where('id', $orderId)->find();
        $updated = Db::name('selfie_order')->where('id', $orderId)->where('status', 2)->update([
            'status'      => 4,
            'error_msg'   => mb_substr($errorMsg, 0, 480),
            'finish_time' => time(),
        ]);
        if (!$updated) return; // 已被并发恢复/人工退款推进，不覆盖
        writeLog('selfie order failed id=' . $orderId . ' err=' . $errorMsg, 'selfie');
        if (!$order) return;
        self::autoRefund($order);
    }

    /**
     * 成品属主签名读取（无登录态；nginx 对 selfie_private 直读 deny，仅本接口放行）
     * GET p=订单ID, mid=属主会员, exp, sign=md5(p|mid|exp|selfie_set.webhook_secret)
     * 与 photo 的路径签名不同：p 为订单 id（不暴露文件路径参数，属主与状态由订单行校验）
     */
    public function photoUrl()
    {
        $p    = intval(input('param.p', 0));
        $mid  = intval(input('param.mid', 0));
        $exp  = intval(input('param.exp', 0));
        $sign = trim((string)input('param.sign', ''));
        if ($p <= 0 || $mid <= 0 || $exp < time()) die('expired');
        $order = Db::name('selfie_order')->where('id', $p)->find();
        if (!$order || intval($order['mid']) != $mid || intval($order['status']) != 3) die('bad order');
        if (empty($order['output_path']) || strpos($order['output_path'], 'upload/selfie_private/') !== 0) die('bad path');
        // 密钥取订单所属租户（不依赖调用方传 aid）
        $secret = (string)Db::name('selfie_set')->where('aid', $order['aid'])->value('webhook_secret');
        if ($secret === '' || !hash_equals(md5($p . '|' . $mid . '|' . $exp . '|' . $secret), $sign)) die('sign error');
        $file = ROOT_PATH . ltrim((string)$order['output_path'], '/');
        if (!is_file($file)) die('not found');
        $mime = 'image/jpeg';
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'png') $mime = 'image/png';
        if ($ext === 'webp') $mime = 'image/webp';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, max-age=1800');
        readfile($file);
        die;
    }

    /**
     * 选片成片非阻塞异步触发（SelfieCapture 抓拍落库后调用；克隆 NodeToolClient::asyncTrigger 结构，
     * 端点 ApiSelfieWebhook/executePick，密钥 ddwx_selfie_set.webhook_secret；sign 纯函数复用）
     */
    public static function triggerPickGen($aid, $pickId)
    {
        $aid = intval($aid); $pickId = intval($pickId);
        $cfg = Db::name('selfie_set')->where('aid', $aid)->find();
        if (!$cfg || !$cfg['webhook_secret']) return false;
        $ts = time();
        $sign = NodeToolClient::sign($cfg['webhook_secret'], $aid, $pickId, $ts);

        $url = PRE_URL . '/index.php?s=/ApiSelfieWebhook/executePick';
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $port = parse_url($url, PHP_URL_PORT);
        if (!$port) $port = ($scheme == 'https') ? 443 : 80;

        $post = http_build_query([
            'aid'     => $aid,
            'pick_id' => $pickId,
            'ts'      => $ts,
            'sign'    => $sign,
        ]);
        $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);

        $fp = @fsockopen(($scheme == 'https' ? 'ssl://' : '') . $host, $port, $errno, $errstr, 5);
        if (!$fp) {
            writeLog('selfie triggerPickGen fail: ' . $errstr . ' (pick ' . $pickId . ')', 'selfie');
            return false;
        }
        stream_set_timeout($fp, 2);
        $req = "POST {$path} HTTP/1.1\r\n"
             . "Host: {$host}\r\n"
             . "Content-Type: application/x-www-form-urlencoded\r\n"
             . "Content-Length: " . strlen($post) . "\r\n"
             . "Connection: close\r\n\r\n"
             . $post;
        @fwrite($fp, $req);
        @fclose($fp);
        return true;
    }

    /**
     * 商户 Token 扣减（生成成本由商户承担；C 端用户不扣点不支付 token）
     * 并发安全：事务 + 行锁 + 扣前余额校验，余额不足拒绝（不允许欠账）；
     * 流水：ddwx_ai_token_log（type=consume_selfie，module=ot_selfie，task_id=$taskId 可追溯）；
     * bid<=0 或商户无行（平台自营）→ 0 成本放行（不扣点不记流水）。
     */
    public static function businessConsumeToken($aid, $bid, $cost, $taskId, $remark = '')
    {
        $aid = intval($aid); $bid = intval($bid); $cost = intval($cost);
        if ($cost <= 0) return ['status' => 1, 'msg' => ''];
        if ($bid <= 0) return ['status' => 1, 'msg' => '']; // 平台自营无商户账户，0 成本放行
        Db::startTrans();
        try {
            $b = Db::name('business')->where('aid', $aid)->where('id', $bid)->lock(true)->find();
            if (!$b) {
                Db::rollback();
                return ['status' => 1, 'msg' => '']; // 商户行缺失等同平台自营，0 成本放行
            }
            $current = intval(isset($b['ai_tokens']) ? $b['ai_tokens'] : 0);
            if ($current < $cost) {
                Db::rollback();
                return ['status' => 0, 'msg' => '商家Token余额不足，暂无法生成，请稍后再试'];
            }
            Db::name('business')->where('aid', $aid)->where('id', $bid)->dec('ai_tokens', $cost)->update();
            Db::name('ai_token_log')->insert([
                'aid' => $aid, 'bid' => $bid, 'tokens' => -$cost, 'after' => $current - $cost,
                'type' => 'consume_selfie', 'module' => 'ot_selfie', 'ref_id' => 0,
                'remark' => mb_substr($remark, 0, 120), 'task_id' => mb_substr((string)$taskId, 0, 64),
                'task_status' => '', 'ai_log_id' => 0, 'createtime' => time(),
            ]);
            Db::commit();
            return ['status' => 1, 'msg' => ''];
        } catch (\Throwable $e) {
            Db::rollback();
            writeLog('selfie biz consume token fail: ' . $e->getMessage(), 'selfie');
            return ['status' => 0, 'msg' => 'Token扣减异常，请稍后再试'];
        }
    }

    /**
     * 商户 Token 退回（生成失败/退款补偿；与扣减同一流水体系，type=refund_selfie）
     * bid<=0 或商户无行 → 无账可退，直接放行。
     */
    public static function businessRefundToken($aid, $bid, $cost, $taskId, $remark = '')
    {
        $aid = intval($aid); $bid = intval($bid); $cost = intval($cost);
        if ($cost <= 0) return ['status' => 1, 'msg' => ''];
        if ($bid <= 0) return ['status' => 1, 'msg' => ''];
        Db::startTrans();
        try {
            $b = Db::name('business')->where('aid', $aid)->where('id', $bid)->lock(true)->find();
            if (!$b) {
                Db::rollback();
                return ['status' => 1, 'msg' => ''];
            }
            $current = intval(isset($b['ai_tokens']) ? $b['ai_tokens'] : 0);
            Db::name('business')->where('aid', $aid)->where('id', $bid)->inc('ai_tokens', $cost)->update();
            Db::name('ai_token_log')->insert([
                'aid' => $aid, 'bid' => $bid, 'tokens' => $cost, 'after' => $current + $cost,
                'type' => 'refund_selfie', 'module' => 'ot_selfie', 'ref_id' => 0,
                'remark' => mb_substr($remark, 0, 120), 'task_id' => mb_substr((string)$taskId, 0, 64),
                'task_status' => '', 'ai_log_id' => 0, 'createtime' => time(),
            ]);
            Db::commit();
            return ['status' => 1, 'msg' => ''];
        } catch (\Throwable $e) {
            Db::rollback();
            writeLog('selfie biz refund token fail: ' . $e->getMessage(), 'selfie');
            return ['status' => 0, 'msg' => 'Token退回异常'];
        }
    }

    /**
     * 统一自动/手动退款：免费单关账；金额单走渠道退款（计费主体=商户，失败补偿退商户 Token）。
     * refund_status: 0未退 1已退 2失败 3处理中；原子认领防并发重复退款，
     * 处理中超过 10 分钟允许重新认领（进程中断兜底）。
     */
    public static function autoRefund($order, $reason = '自拍生成失败自动退款')
    {
        $orderId = intval($order['id']);
        $now = time();
        $claimed = Db::name('selfie_order')->where('id', $orderId)->where('refund_status', 0)
            ->update(['refund_status' => 3, 'refund_time' => $now]);
        if (!$claimed) {
            $claimed = Db::name('selfie_order')->where('id', $orderId)->where('refund_status', 3)
                ->where('refund_time', '<', $now - 600)->update(['refund_status' => 3, 'refund_time' => $now]);
        }
        if (!$claimed) return ['status' => 0, 'msg' => '该订单已有退款记录或正在退款'];
        $order = Db::name('selfie_order')->where('id', $orderId)->find();
        if (!$order) return ['status' => 0, 'msg' => '订单不存在'];

        $pointCost = intval($order['point_cost']);
        if ($pointCost > 0) {
            // 计费主体=商户：point_cost 语义为该订单消耗的商户 Token，失败补偿退回商户（bid 维度）
            $rs = self::businessRefundToken($order['aid'], intval($order['bid']), $pointCost, (string)$order['ordernum'], '自拍生成失败退点');
            if (is_array($rs) && $rs['status'] == 1) {
                Db::name('selfie_order')->where('id', $orderId)->where('refund_status', 3)->update([
                    'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
                ]);
                writeLog('selfie biz point order refunded id=' . $orderId . ' bid=' . intval($order['bid']) . ' points=' . $pointCost, 'selfie');
                return ['status' => 1, 'msg' => '退款成功，已退回商家 ' . $pointCost . ' 点'];
            }
            return self::_refundFailed($orderId, is_array($rs) && $rs['msg'] ? $rs['msg'] : '退点失败');
        }
        $price = floatval($order['price']);
        if ($price <= 0) {
            Db::name('selfie_order')->where('id', $orderId)->where('refund_status', 3)->update([
                'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
            ]);
            return ['status' => 1, 'msg' => '免费单已关账'];
        }
        if (intval($order['payorderid']) <= 0) return self::_refundFailed($orderId, '订单未关联支付流水');
        $payorder = Db::name('payorder')->where('aid', $order['aid'])->where('id', $order['payorderid'])->find();
        if (!$payorder || $payorder['status'] != 1) return self::_refundFailed($orderId, '支付流水不存在或未支付成功');

        $rs = \app\common\Wxpay::refund(
            $order['aid'], $payorder['platform'], $payorder['ordernum'],
            $payorder['money'], $order['price'], $reason, $order['bid'], $payorder
        );
        if (is_array($rs) && $rs['status'] == 1) {
            Db::name('selfie_order')->where('id', $orderId)->where('refund_status', 3)->update([
                'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
            ]);
            writeLog('selfie order refunded id=' . $orderId, 'selfie');
            return ['status' => 1, 'msg' => '退款成功，退款金额 ¥' . $order['price']];
        }
        return self::_refundFailed($orderId, is_array($rs) ? (string)$rs['msg'] : '渠道异常');
    }

    /** 退款失败留痕（refund_status=2，保留订单供人工重试） */
    private static function _refundFailed($orderId, $errorMsg)
    {
        Db::name('selfie_order')->where('id', $orderId)->where('refund_status', 3)->update([
            'refund_status' => 2,
            'error_msg'     => '退款失败:' . mb_substr($errorMsg, 0, 300),
        ]);
        writeLog('selfie order refund FAILED id=' . $orderId . ' err=' . $errorMsg, 'selfie');
        return ['status' => 0, 'msg' => '退款失败：' . $errorMsg];
    }
}
