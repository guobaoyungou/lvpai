<?php
// +----------------------------------------------------------------------
// | 自拍功能 — 异步生成执行端点（克隆 ApiPhotoWebhook 范式，secret 独立）
// +----------------------------------------------------------------------
// | 职责：接收 HMAC-SHA256 验签的异步触发（来自 ApiSelfie 的非阻塞自请求），
// |       执行自拍订单生成状态机：1已支付待生成 → 2生成中 → 3完成/4失败 → 5已退款
// |       源图取自 ddwx_selfie_capture.orig_path（私有目录），成品落
// |       upload/selfie_private/{aid}/gen/（私有目录，photoUrl 签名端点交付）
// |       生成失败自动退款（免费单标记、点数单退点、微信单渠道退款）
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

        // 5) 完成
        Db::name('selfie_order')->where('id', $orderId)->update([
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
        Db::name('selfie_order')->where('id', $orderId)->update([
            'status'      => 4,
            'error_msg'   => mb_substr($errorMsg, 0, 480),
            'finish_time' => time(),
        ]);
        writeLog('selfie order failed id=' . $orderId . ' err=' . $errorMsg, 'selfie');
        if (!$order) return;
        $this->_autoRefund($order);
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
     * 自动退款：点数单退点；免费单直接标记；微信支付单走渠道退款（Wxpay::refund）
     * 退款失败记录 refund_status=2 留人工处理
     */
    private function _autoRefund($order)
    {
        if ($order['refund_status'] != 0) return; // 幂等
        // ===== 点数单：全额退点（不走支付渠道；module=ot_selfie） =====
        $pointCost = intval(isset($order['point_cost']) ? $order['point_cost'] : 0);
        if ($pointCost > 0) {
            $rs = \app\common\Member::addAiToken($order['aid'], intval($order['mid']), $pointCost, 'refund', 'ot_selfie', intval($order['id']), '自拍生成失败退点', (string)$order['ordernum']);
            if (is_array($rs) && $rs['status'] == 1) {
                Db::name('selfie_order')->where('id', $order['id'])->update([
                    'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
                ]);
                writeLog('selfie point order refunded id=' . $order['id'] . ' points=' . $pointCost, 'selfie');
            } else {
                Db::name('selfie_order')->where('id', $order['id'])->update(['refund_status' => 2]);
                writeLog('selfie point refund FAILED id=' . $order['id'], 'selfie');
            }
            return;
        }
        $price = floatval($order['price']);
        if ($price <= 0) {
            // 免费单无需退款，直接关账
            Db::name('selfie_order')->where('id', $order['id'])->update([
                'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
            ]);
            return;
        }
        if ($order['payorderid'] <= 0) return;

        $payorder = Db::name('payorder')->where('aid', $order['aid'])->where('id', $order['payorderid'])->find();
        if (!$payorder || $payorder['status'] != 1) return;

        $rs = \app\common\Wxpay::refund(
            $order['aid'], $payorder['platform'], $payorder['ordernum'],
            $payorder['money'], $order['price'],
            '自拍生成失败自动退款', $order['bid'], $payorder
        );
        if (is_array($rs) && $rs['status'] == 1) {
            Db::name('selfie_order')->where('id', $order['id'])->update([
                'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
            ]);
            writeLog('selfie order refunded id=' . $order['id'], 'selfie');
        } else {
            Db::name('selfie_order')->where('id', $order['id'])->update([
                'refund_status' => 2,
                'error_msg'     => '退款失败:' . mb_substr(is_array($rs) ? (string)$rs['msg'] : 'unknown', 0, 300),
            ]);
            writeLog('selfie order refund FAILED id=' . $order['id'] . ' rs=' . json_encode($rs, JSON_UNESCAPED_UNICODE), 'selfie');
        }
    }
}
