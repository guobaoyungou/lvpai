<?php
// +----------------------------------------------------------------------
// | AI照相馆 — 异步生成执行端点（P1 中台 photo 模块）
// +----------------------------------------------------------------------
// | 职责：接收 HMAC-SHA256 验签的异步触发（来自 ApiPhoto/ApiAuto 的非阻塞自请求），
// |       执行订单-生成状态机：1已支付待生成 → 2生成中 → 3完成/4失败 → 5已退款
// |       生成失败自动退款（免费单标记、微信支付单走渠道退款）
// | 安全：无登录态（BaseController 直继承，同 ApiAuto 模式），全靠验签 + aid 归属校验
// | 超时防护：执行限时 15 分钟；订单级互斥（status=1 才进入生成，防并发重复执行）
// +----------------------------------------------------------------------
namespace app\controller;

use app\BaseController;
use think\facade\Db;
use photo\NodeToolClient;

class ApiPhotoWebhook extends BaseController
{
    public function initialize()
    {
        // 无登录态；安全完全依赖 HMAC 验签，与 ApiAuto 的 authtoken 模式同级
    }

    /**
     * 生成执行入口
     * POST aid, order_id, ts, sign（HMAC-SHA256，±300s 时间窗）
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

        $cfg = NodeToolClient::getConfig($aid);
        if (!$cfg || !$cfg['webhook_secret'] || $cfg['status'] != 1) die('not enabled');
        if (!NodeToolClient::verifySign($cfg['webhook_secret'], $aid, $orderId, $ts, $sign)) {
            writeLog('photo webhook sign verify failed, order=' . $orderId, 'photo');
            die('sign error');
        }

        // 订单级互斥：仅 status=1（已支付待生成）允许进入，防并发重复执行
        $order = Db::name('photo_order')->where('aid', $aid)->where('id', $orderId)->find();
        if (!$order) die('order not found');
        if ($order['status'] != 1) die('skip status=' . $order['status']);

        $updated = Db::name('photo_order')
            ->where('id', $orderId)
            ->where('status', 1) // 乐观锁：并发时只有一个请求能推进
            ->update(['status' => 2, 'trigger_time' => time(), 'job_id' => '', 'error_msg' => '']);
        if (!$updated) die('already running');

        $this->_runOrder($aid, $order);
        die('done');
    }

    /**
     * 执行单个订单的生成（状态机核心，ApiAuto 巡检超时单也复用此处失败退款逻辑）
     */
    private function _runOrder($aid, $order)
    {
        $orderId = $order['id'];

        // 1) 照片解析：source_image 为 JSON 数组时多照片，否则单照片（兼容旧单）
        $srcRaw = trim((string)$order['source_image']);
        $photoList = [];
        if ($srcRaw !== '' && $srcRaw[0] === '[') {
            $arr = json_decode($srcRaw, true);
            if (is_array($arr)) foreach ($arr as $p) { $p = trim((string)$p); if ($p !== '') $photoList[] = $p; }
        }
        if (!$photoList && $srcRaw !== '') $photoList[] = $srcRaw;

        // 2) 组装管线入参（模板参数快照 + 用户照片）
        $tplParams = json_decode($order['params'] ? $order['params'] : '{}', true);
        if (!is_array($tplParams)) $tplParams = [];
        $params = [];
        $slots = isset($tplParams['photo_slots']) && is_array($tplParams['photo_slots']) ? $tplParams['photo_slots'] : null;
        if ($slots && count($photoList) >= count($slots)) {
            // 多照片契约：photo_slots=["photo1","photo2","photo3"] 按序映射
            foreach ($slots as $i => $slotName) {
                $b64 = NodeToolClient::imageToBase64($aid, $photoList[$i]);
                if ($b64 === false) {
                    $this->_fail($aid, $orderId, '照片' . ($i + 1) . '读取失败');
                    return;
                }
                $params[(string)$slotName] = ['type' => 'image', 'data' => $b64];
            }
        } else {
            $photoB64 = NodeToolClient::imageToBase64($aid, $photoList ? $photoList[0] : '');
            if ($photoB64 === false) {
                $this->_fail($aid, $orderId, '人像照片读取失败');
                return;
            }
            $params['photo'] = ['type' => 'image', 'data' => $photoB64];
        }
        foreach (['prompt', 'spec', 'bg_color', 'scene_prompt', 'resolution'] as $k) {
            if (isset($tplParams[$k]) && $tplParams[$k] !== '') $params[$k] = (string)$tplParams[$k];
        }

        // 3) 调引擎执行
        //    灰度开关 photo_gen_retry（custom.php）：未开启时严格保持原单次调用路径，
        //    一键退回只需移除该 flag；开启后仅对「快速返回的偶发失败」最多重试 1 次。
        $result = getcustom('photo_gen_retry')
            ? $this->_runWorkflowWithRetry($aid, $order['workflow_id'], $params, $orderId)
            : NodeToolClient::runWorkflow($aid, $order['workflow_id'], $params);

        if (!empty($result['job_id'])) {
            Db::name('photo_order')->where('id', $orderId)->update(['job_id' => $result['job_id']]);
        }
        if (!$result['status']) {
            $this->_fail($aid, $orderId, $result['msg'] ? $result['msg'] : '生成失败');
            return;
        }

        // 4) 提取成品并落盘（视频单走视频分支，图片单走图片分支）
        if ($order['media_type'] === 'video') {
            $video = NodeToolClient::extractFirstVideo($result['outputs']);
            if (!$video) {
                $this->_fail($aid, $orderId, '生成结果中无视频输出');
                return;
            }
            $videoPath = NodeToolClient::saveOutputVideo($aid, $video);
            if ($videoPath === false) {
                $this->_fail($aid, $orderId, '视频成品保存失败');
                return;
            }
            // 封面帧：若管线同时输出图像则存为封面（可选，无则前端用视频首帧）
            $posterPath = '';
            $img = NodeToolClient::extractFirstImage($result['outputs']);
            if ($img) {
                $p = NodeToolClient::saveOutputImage($aid, $img['data'], $img['mime']);
                if ($p !== false) $posterPath = $p;
            }
            Db::name('photo_order')->where('id', $orderId)->update([
                'status'       => 3,
                'output_video' => $videoPath,
                'output_image' => $posterPath,
                'output_meta'  => json_encode([
                    'mime'         => 'video/mp4',
                    'gen_attempts' => isset($result['gen_attempts']) ? intval($result['gen_attempts']) : 1,
                ], JSON_UNESCAPED_UNICODE),
                'finish_time'  => time(),
                'error_msg'    => '',
            ]);
            writeLog('photo video order completed id=' . $orderId . ' path=' . $videoPath, 'photo');
            return;
        }

        $img = NodeToolClient::extractFirstImage($result['outputs']);
        if (!$img) {
            $this->_fail($aid, $orderId, '生成结果中无图像输出');
            return;
        }
        $relPath = NodeToolClient::saveOutputImage($aid, $img['data'], $img['mime']);
        if ($relPath === false) {
            $this->_fail($aid, $orderId, '成品保存失败');
            return;
        }

        // 5) 完成
        Db::name('photo_order')->where('id', $orderId)->update([
            'status'       => 3,
            'output_image' => $relPath,
            'output_meta'  => json_encode([
                'mime'         => $img['mime'],
                'width'        => $img['width'],
                'height'       => $img['height'],
                'gen_attempts' => isset($result['gen_attempts']) ? intval($result['gen_attempts']) : 1,
            ], JSON_UNESCAPED_UNICODE),
            'finish_time'  => time(),
            'error_msg'    => '',
        ]);
        writeLog('photo order completed id=' . $orderId . ' path=' . $relPath, 'photo');
    }

    /**
     * 生成调用 + 至多 1 次自动重试（只增方法，供 photo_gen_retry 灰度开关调用）
     * ----------------------------------------------------------------------
     * - 不新增订单字段、不改状态机、不重复下单/扣费：重试只是同一订单内再调一次引擎；
     *   最终仍由 _runOrder 统一落 status=3 或由 _fail 走自动退款，幂等性不变。
     * - 重试资格完全交给 NodeToolClient::isRetryableGenError() 纯函数判定，
     *   欠费/参数/鉴权/慢失败/未知错误一律直接返回，避免放大故障与浪费。
     * - 返回值只增一个 gen_attempts 键（写入 output_meta 供后台排查），既有键不变。
     *
     * @return array runWorkflow 原样返回结构 + gen_attempts
     */
    private function _runWorkflowWithRetry($aid, $workflowId, $params, $orderId)
    {
        $attempts = 0;
        $result   = ['status' => false, 'error' => 'unknown', 'msg' => '生成失败', 'outputs' => null, 'job_id' => ''];
        for ($i = 0; $i < 2; $i++) { // 首调 + 最多 1 次重试
            $t0 = microtime(true);
            $result = NodeToolClient::runWorkflow($aid, $workflowId, $params);
            $elapsed = microtime(true) - $t0;
            $attempts++;
            if (!empty($result['status']) || $i > 0) break;
            if (!NodeToolClient::isRetryableGenError($result, $elapsed)) break;
            if (function_exists('writeLog')) {
                writeLog('photo gen retry order=' . $orderId . ' attempt=2 first_elapsed=' . round($elapsed, 1)
                    . 's err=' . mb_substr((string)(isset($result['msg']) ? $result['msg'] : ''), 0, 160), 'photo');
            }
            sleep(2); // 给上游喘息，避免立刻撞上同一次抖动
        }
        if (is_array($result)) $result['gen_attempts'] = $attempts;
        return $result;
    }

    /**
     * 失败处理：状态 4 + 自动退款
     */
    private function _fail($aid, $orderId, $errorMsg)
    {
        $order = Db::name('photo_order')->where('id', $orderId)->find();
        Db::name('photo_order')->where('id', $orderId)->update([
            'status'      => 4,
            'error_msg'   => mb_substr($errorMsg, 0, 480),
            'finish_time' => time(),
        ]);
        writeLog('photo order failed id=' . $orderId . ' err=' . $errorMsg, 'photo');
        if (!$order) return;
        $this->_autoRefund($order);
    }

    /**
     * 私有照片属主签名读取（无登录态；nginx 对 ot_private 直读 deny，仅本接口放行）
     * GET p=站内相对路径, mid, exp, sign=md5(p|mid|exp|webhook_secret)
     */
    public function photoUrl()
    {
        $p = trim((string)input('param.p', ''));
        $mid = intval(input('param.mid', 0));
        $exp = intval(input('param.exp', 0));
        $sign = trim((string)input('param.sign', ''));
        if ($p === '' || $mid <= 0 || $exp < time()) die('expired');
        if (strpos($p, 'upload/ot_private/') !== 0 || strpos($p, '..') !== false) die('bad path');
        // aid 由路径无关，取默认租户配置密钥（与 signPhoto 同 aid=调用方）
        $aid = intval(input('param.aid', 1));
        $cfg = NodeToolClient::getConfig($aid);
        $secret = $cfg ? (string)$cfg['webhook_secret'] : '';
        if ($secret === '' || !hash_equals(md5($p . '|' . $mid . '|' . $exp . '|' . $secret), $sign)) die('sign error');
        $file = ROOT_PATH . ltrim($p, '/');
        if (!is_file($file)) die('not found');
        $mime = 'image/jpeg';
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'png') $mime = 'image/png';
        if ($ext === 'webp') $mime = 'image/webp';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, max-age=300');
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
        // ===== P1 点数单：全额退点给计费主体商户（不走支付渠道）；平台自营/商户无行无账可退直接放行 =====
        $pointCost = intval(isset($order['point_cost']) ? $order['point_cost'] : 0);
        if ($pointCost > 0) {
            $rs = \app\common\PhotoBizToken::refund(intval($order['aid']), intval($order['bid']), $pointCost, (string)$order['ordernum'], '模板生成失败退点', intval($order['id']));
            if (is_array($rs) && $rs['status'] == 1) {
                Db::name('photo_order')->where('id', $order['id'])->update([
                    'refund_status' => 1, 'refund_time' => time(), 'status' => 5,
                ]);
                writeLog('photo point order refunded id=' . $order['id'] . ' points=' . $pointCost, 'photo');
            } else {
                Db::name('photo_order')->where('id', $order['id'])->update(['refund_status' => 2]);
                writeLog('photo point refund FAILED id=' . $order['id'], 'photo');
            }
            return;
        }
        $price = floatval($order['price']);
        if ($price <= 0) {
            // 免费单（含积分全额抵扣主题）关账并返还抵扣积分。
            if (!\app\controller\ApiPhoto::completePhotoRefund($order['id'])) {
                Db::name('photo_order')->where('id', $order['id'])->update(['refund_status' => 2]);
            }
            return;
        }
        if ($order['payorderid'] <= 0) return;

        $payorder = Db::name('payorder')->where('aid', $order['aid'])->where('id', $order['payorderid'])->find();
        if (!$payorder || $payorder['status'] != 1) return;

        $rs = \app\common\Wxpay::refund(
            $order['aid'], $payorder['platform'], $payorder['ordernum'],
            $payorder['money'], $order['price'],
            'AI照片生成失败自动退款', $order['bid'], $payorder
        );
        if (is_array($rs) && $rs['status'] == 1) {
            if (!\app\controller\ApiPhoto::completePhotoRefund($order['id'])) {
                Db::name('photo_order')->where('id', $order['id'])->where('refund_status', 0)->update(['refund_status' => 2]);
            }
            writeLog('photo order refunded id=' . $order['id'], 'photo');
        } else {
            Db::name('photo_order')->where('id', $order['id'])->update([
                'refund_status' => 2,
                'error_msg'     => '退款失败:' . mb_substr(is_array($rs) ? (string)$rs['msg'] : 'unknown', 0, 300),
            ]);
            writeLog('photo order refund FAILED id=' . $order['id'] . ' rs=' . json_encode($rs, JSON_UNESCAPED_UNICODE), 'photo');
        }
    }
}
