<?php
// +----------------------------------------------------------------------
// | 自拍功能 — C 端接口（克隆 ApiPhoto 范式，门店检索链路）
// +----------------------------------------------------------------------
// | 状态机：0待支付 → 1已支付待生成 → 2生成中 → 3完成 / 4失败 → 5已退款
// | 链路：扫码进店(storeInfo,免登录) → 隐私弹窗(privacy_version 强校验) →
// |       自拍上传(upload) → 人脸检索(search,命中水印预览+自拍照即刻删) →
// |       createOrder(单模板) → 支付(复用payorder,type=selfie) →
// |       paynotify(旁路推进) → 异步生成(ApiSelfieWebhook/execute) →
// |       status轮询(补偿触发+对账) → result签名URL交付
// | 宪法约束：零侵入；查询全部带 aid；成品私有目录签名交付
// +----------------------------------------------------------------------
namespace app\controller;

use app\controller\ApiCommon;
use think\facade\Db;
use photo\NodeToolClient;
use photo\FaceClient;

class ApiSelfie extends ApiCommon
{
    public function initialize()
    {
        parent::initialize();
        if (!getcustom('selfie_module')) {
            echojson(['status' => 0, 'msg' => '自拍功能未开启']);
        }
        $check = FaceClient::checkEnabled($this->aid);
        if (!$check['status']) {
            echojson(['status' => 0, 'msg' => $check['msg']]);
        }
        $check = NodeToolClient::checkEnabled($this->aid);
        if (!$check['status']) {
            echojson(['status' => 0, 'msg' => $check['msg']]);
        }
        // P1：门店信息与模板墙免登录可浏览；其余方法各自校验登录
    }

    /** 需登录方法统一入口校验 */
    private function requireLogin()
    {
        $this->checklogin();
    }

    /**
     * 门店信息 + 推荐模板（免登录；H5 首屏数据源）
     * POST md（门店 ddwx_mendian.id，扫码 URL 参数）
     * 返回：门店名、当前隐私协议版本与链接、模板墙（绑定优先，全性别口径）
     */
    public function storeInfo()
    {
        $md = intval(input('post.md', 0));
        $store = Db::name('mendian')->where('aid', $this->aid)->where('id', $md)->where('status', 1)->find();
        if (!$store) return $this->json(['status' => 0, 'msg' => '门店不存在或已停用']);
        $set = FaceClient::getConfig($this->aid);
        $privacyVersion = $set ? (string)$set['privacy_version'] : '';
        // 模板墙：门店绑定（gender_limit=all）优先 > 上架 photo 模板兜底
        $tpls = $this->_tplWall($md, 'all');
        return $this->json(['status' => 1, 'data' => [
            'store' => ['id' => intval($store['id']), 'name' => (string)$store['name']],
            'privacy_version' => $privacyVersion,
            'privacy_url' => PRE_URL . '/h5/selfie/privacy.html?v=' . urlencode($privacyVersion),
            'templates' => $tpls,
        ]]);
    }

    /**
     * 自拍照上传（登录；格式/大小/分辨率校验；临时私有目录）
     * POST file（multipart）；返回站内路径供 search 使用
     * 检索完成（或失败）后即刻物理删除——最小化留存
     */
    public function upload()
    {
        $this->requireLogin();
        $file = request()->file('file');
        if (!$file) return $this->json(['status' => 0, 'msg' => '请选择照片']);
        $info = isset($_FILES['file']) ? $_FILES['file'] : null;
        if (!$info || intval($info['error']) !== 0) return $this->json(['status' => 0, 'msg' => '上传失败，请重试']);
        $size = intval($info['size']);
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            return $this->json(['status' => 0, 'msg' => '照片大小需在10MB以内']);
        }
        $ext = strtolower(pathinfo($info['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return $this->json(['status' => 0, 'msg' => '仅支持 JPG/PNG/WebP 格式']);
        }
        $tmp = $info['tmp_name'];
        $dim = @getimagesize($tmp);
        if (!$dim || min($dim[0], $dim[1]) < 512) {
            return $this->json(['status' => 0, 'msg' => '照片分辨率过低（最短边需≥512像素）']);
        }
        $dir = ROOT_PATH . 'upload/ot_private/' . intval($this->mid) . '/selfie_tmp/';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $name = date('ymdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!@move_uploaded_file($tmp, $dir . $name)) {
            // CLI/测试场景兜底
            if (!@rename($tmp, $dir . $name)) {
                return $this->json(['status' => 0, 'msg' => '照片保存失败']);
            }
        }
        $rel = 'upload/ot_private/' . intval($this->mid) . '/selfie_tmp/' . $name;
        return $this->json(['status' => 1, 'msg' => '上传成功', 'data' => ['path' => $rel]]);
    }

    /**
     * 人脸检索（登录）：自拍照特征 × 门店人脸索引（余弦 1:N）
     * POST md, path（upload 返回）, privacy_version（合规红线：必须等于当前版本）
     * 流程：embed → match（24h 窗口候选）→ 阈值采纳 → capture 列表（水印预览图）
     *       自拍照文件即刻物理删除（无论成败，fail-closed 不留存）
     */
    public function search()
    {
        $this->requireLogin();
        $set = FaceClient::getConfig($this->aid);
        if (!$set) return $this->json(['status' => 0, 'msg' => '自拍功能未配置']);
        // 合规红线：人脸属敏感个人信息，处理前必须同意当前版本协议
        $pv = trim((string)input('post.privacy_version', ''));
        if ($pv === '' || $pv !== (string)$set['privacy_version']) {
            return $this->json(['status' => 0, 'msg' => '请先阅读并同意最新版隐私协议']);
        }
        $md = intval(input('post.md', 0));
        $store = Db::name('mendian')->where('aid', $this->aid)->where('id', $md)->where('status', 1)->find();
        if (!$store) return $this->json(['status' => 0, 'msg' => '门店不存在或已停用']);
        $p = trim((string)input('post.path', ''));
        if (strpos($p, 'upload/ot_private/' . intval($this->mid) . '/selfie_tmp/') !== 0 || strpos($p, '..') !== false) {
            return $this->json(['status' => 0, 'msg' => '照片无效，请重新拍摄']);
        }
        $file = ROOT_PATH . ltrim($p, '/');
        $bin = is_file($file) ? file_get_contents($file) : false;
        if ($bin === false || strlen($bin) < 256) {
            $this->_purgeTmp($file);
            return $this->json(['status' => 0, 'msg' => '照片读取失败，请重新拍摄']);
        }
        // 自拍照即刻删除（先删后检索，最小化留存）
        $this->_purgeTmp($file);

        $ers = FaceClient::embed($this->aid, base64_encode($bin));
        if (!$ers['ok']) {
            if (!empty($ers['no_face'])) return $this->json(['status' => 0, 'msg' => '未检测到人脸，请正对镜头自拍']);
            return $this->json(['status' => 0, 'msg' => '人脸检索服务暂不可用，请稍后再试']);
        }
        // 候选：门店近 24h 有效人脸索引（窗口=现场当日语义，防跨天误命中）
        $cands = Db::name('selfie_face')->where('aid', $this->aid)->where('md', $md)->where('isdel', 0)
            ->where('createtime', '>', time() - 86400)->field('id,capture_id,emb')->order('id desc')->limit(500)->select()->toArray();
        if (!count($cands)) return $this->json(['status' => 1, 'data' => ['list' => [], 'msg' => '现场还没有您的照片，请让店员为您抓拍']]);

        $pack = [];
        foreach ($cands as $c) {
            $emb = FaceClient::unpackEmb($c['emb']);
            if (count($emb) == 512) $pack[] = ['id' => intval($c['capture_id']), 'emb' => $emb];
        }
        if (!count($pack)) return $this->json(['status' => 1, 'data' => ['list' => [], 'msg' => '现场还没有您的照片，请让店员为您抓拍']]);

        $mrs = FaceClient::match($this->aid, $ers['embedding'], $pack);
        if (!$mrs['ok']) return $this->json(['status' => 0, 'msg' => '人脸检索服务暂不可用，请稍后再试']);
        $threshold = floatval($set['match_threshold']);
        $hits = [];
        $seen = [];
        foreach ($mrs['hits'] as $h) {
            if (floatval($h['score']) < $threshold) continue;
            $cid = intval($h['id']);
            if ($cid <= 0 || isset($seen[$cid])) continue; // 多索引同人去重（取最高分）
            $seen[$cid] = 1;
            $hits[] = ['capture_id' => $cid, 'score' => floatval($h['score'])];
            if (count($hits) >= 30) break;
        }
        if (!count($hits)) return $this->json(['status' => 1, 'data' => ['list' => [], 'msg' => '未找到匹配照片，请正对镜头再试或请店员为您抓拍']]);

        $capIds = array_column($hits, 'capture_id');
        $caps = Db::name('selfie_capture')->where('aid', $this->aid)->where('id', 'in', $capIds)->where('isdel', 0)
            ->field('id,wm_path,gender,age_group,smile,createtime')->select()->toArray();
        $capMap = [];
        foreach ($caps as $c) $capMap[intval($c['id'])] = $c;
        $list = [];
        foreach ($hits as $h) {
            if (!isset($capMap[$h['capture_id']])) continue;
            $c = $capMap[$h['capture_id']];
            $list[] = [
                'capture_id' => intval($c['id']),
                'wm_url'     => $c['wm_path'] ? PRE_URL . '/' . ltrim($c['wm_path'], '/') : '',
                'gender'     => (string)$c['gender'],
                'age_group'  => (string)$c['age_group'],
                'smile'      => floatval($c['smile']),
                'createtime' => intval($c['createtime']),
                'score'      => round($h['score'], 3),
            ];
        }
        return $this->json(['status' => 1, 'data' => ['list' => $list]]);
    }

    /**
     * 创建生成订单（P1 单模板单照片）
     * POST md, capture_id, template_id, privacy_version
     * 免费/点数单：直接进入待生成并触发；金额单：创建 payorder 由前端唤起支付
     */
    public function createOrder()
    {
        $this->requireLogin();
        $md = intval(input('post.md', 0));
        $captureId = intval(input('post.capture_id', 0));
        $templateId = intval(input('post.template_id', 0));
        $privacyVersion = trim((string)input('post.privacy_version', ''));
        $set = FaceClient::getConfig($this->aid);
        if (!$set) return $this->json(['status' => 0, 'msg' => '自拍功能未配置']);
        // 合规红线：订单级留证，隐私协议版本必须与当前一致（升版强制重弹窗）
        if ($privacyVersion === '' || $privacyVersion !== (string)$set['privacy_version']) {
            return $this->json(['status' => 0, 'msg' => '请先阅读并同意最新版隐私协议']);
        }
        // 抓拍归属校验（门店+软删）
        $cap = Db::name('selfie_capture')->where('aid', $this->aid)->where('md', $md)
            ->where('id', $captureId)->where('isdel', 0)->find();
        if (!$cap || empty($cap['orig_path'])) return $this->json(['status' => 0, 'msg' => '所选照片不存在或已删除']);
        // 门店归属校验
        $store = Db::name('mendian')->where('aid', $this->aid)->where('id', $md)->where('status', 1)->find();
        if (!$store) return $this->json(['status' => 0, 'msg' => '门店不存在或已停用']);
        // 模板校验（P1 仅照片类型）
        $tpl = Db::name('photo_template')->where('aid', $this->aid)->where('id', $templateId)
            ->where('status', 1)->where('media_type', 'photo')->find();
        if (!$tpl || (string)$tpl['workflow_id'] === '') return $this->json(['status' => 0, 'msg' => '模板不存在或不可用']);

        $chargeMode = (isset($tpl['charge_mode']) && $tpl['charge_mode'] === 'point') ? 'point' : 'money';
        $pointPrice = intval(isset($tpl['point_price']) ? $tpl['point_price'] : 0);
        if ($chargeMode === 'point' && $pointPrice <= 0) return $this->json(['status' => 0, 'msg' => '该模板点数价格未配置']);

        // 点数余额预检
        if ($chargeMode === 'point') {
            $balance = intval(Db::name('member')->where('aid', $this->aid)->where('id', $this->mid)->value('ai_tokens'));
            if ($balance < $pointPrice) {
                return $this->json(['status' => 0, 'need_recharge' => 1, 'msg' => 'Token余额不足',
                    'data' => ['balance' => $balance, 'point_price' => $pointPrice]]);
            }
        }

        $ordernum = 'S' . date('ymdHis') . rand(10000, 99999);
        $order = [
            'aid'             => $this->aid,
            'bid'             => intval($cap['bid']),
            'md'              => $md,
            'mid'             => $this->mid,
            'capture_id'      => $captureId,
            'template_id'     => intval($tpl['id']),
            'template_name'   => $tpl['name'],
            'workflow_id'     => $tpl['workflow_id'],
            'params'          => (string)$tpl['params_map'],
            'ordernum'        => $ordernum,
            'price'           => $chargeMode === 'point' ? 0 : $tpl['price'],
            'point_cost'      => $chargeMode === 'point' ? $pointPrice : 0,
            'status'          => 0,
            'privacy_version' => $privacyVersion,
            'consent_time'    => time(),
            'createtime'      => time(),
        ];
        $orderId = Db::name('selfie_order')->insertGetId($order);
        $data = [
            'orderid'  => $orderId,
            'ordernum' => $ordernum,
            'template_name' => $tpl['name'],
            'mode'     => $chargeMode === 'point' ? 'point' : (floatval($tpl['price']) <= 0 ? 'free' : 'money'),
        ];

        // 点数单：预扣（task_id=ordernum 幂等）→ 直接触发；扣失败关单不触发
        if ($chargeMode === 'point') {
            $rs = \app\common\Member::addAiToken($this->aid, $this->mid, -$pointPrice, 'consume', 'ot_selfie', $orderId, '自拍生成:' . $tpl['name'], $ordernum);
            if (!is_array($rs) || $rs['status'] != 1) {
                Db::name('selfie_order')->where('id', $orderId)->update(['status' => 4, 'error_msg' => '点数扣减失败', 'finish_time' => time()]);
                return $this->json(['status' => 0, 'need_recharge' => 1, 'msg' => 'Token余额不足',
                    'data' => ['balance' => intval(Db::name('member')->where('id', $this->mid)->value('ai_tokens')), 'point_price' => $pointPrice]]);
            }
            self::markPaidAndTrigger($orderId);
            $data['point'] = 1;
            $data['point_cost'] = $pointPrice;
            $data['balance'] = intval($rs['after']);
            return $this->json(['status' => 1, 'msg' => '提交成功', 'data' => $data]);
        }
        // 免费单：直接进入待生成并触发
        if (floatval($tpl['price']) <= 0) {
            self::markPaidAndTrigger($orderId);
            $data['free'] = 1;
            return $this->json(['status' => 1, 'msg' => '提交成功', 'data' => $data]);
        }
        // 金额单：创建支付单（type=selfie 零侵入，bid 取抓拍归属商户）
        $payorderid = \app\model\Payorder::createorder(
            $this->aid, intval($cap['bid']), $this->mid, 'selfie',
            $orderId, $ordernum, '自拍生成-' . $tpl['name'], floatval($tpl['price'])
        );
        Db::name('selfie_order')->where('id', $orderId)->update(['payorderid' => $payorderid]);
        $data['payorderid'] = $payorderid;
        $data['price'] = floatval($tpl['price']);
        return $this->json(['status' => 1, 'msg' => '提交成功', 'data' => $data]);
    }

    /**
     * 支付确认（前端支付成功回跳调用；幂等旁路）
     * POST orderid
     */
    public function paynotify()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);

        if ($order['status'] == 0) {
            if ($order['payorderid'] <= 0) return $this->json(['status' => 0, 'msg' => '订单未关联支付单']);
            $payorder = Db::name('payorder')->where('aid', $this->aid)->where('id', $order['payorderid'])->find();
            if (!$payorder || $payorder['status'] != 1) {
                return $this->json(['status' => 1, 'data' => ['order_status' => 0, 'msg' => '支付确认中']]);
            }
            self::markPaidAndTrigger($orderId);
        }
        return $this->json(['status' => 1, 'data' => ['order_status' => 1]]);
    }

    /**
     * 订单状态查询（前端轮询；含补偿触发：已支付但 60s 未派发则当场补发；
     * 生成中超 90s 触发引擎 job 对账，超 15 分钟兜底失败退费）
     * POST orderid
     */
    public function status()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);

        // 补偿：已支付待生成且超 60s 未派发（异步触发丢失场景兜底）
        if ($order['status'] == 1 && $order['trigger_time'] > 0 && time() - $order['trigger_time'] > 60
            && $order['retry_count'] < 2) {
            self::_asyncTrigger($this->aid, $orderId);
            Db::name('selfie_order')->where('id', $orderId)->inc('retry_count')->update();
        }

        // 对账恢复：webhook 进程被 FPM 超时杀死 → 按引擎 job 状态收尾
        if ($order['status'] == 2 && $order['trigger_time'] > 0 && time() - $order['trigger_time'] > 90) {
            $this->_recoverFromEngine($order);
            $order = $this->_getMyOrder($orderId);
        }

        $statusMap = [0 => '待支付', 1 => '排队中', 2 => '生成中', 3 => '生成完成', 4 => '生成失败', 5 => '已退款'];
        return $this->json(['status' => 1, 'data' => [
            'order_status' => intval($order['status']),
            'status_text'  => isset($statusMap[$order['status']]) ? $statusMap[$order['status']] : '未知',
            'payorderid'   => intval($order['payorderid']),
            'error_msg'    => (string)$order['error_msg'],
        ]]);
    }

    /**
     * 获取成品（status=3 可取；私有目录签名 URL 交付，1800s 有效）
     * POST orderid
     */
    public function result()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);
        if (intval($order['isdel']) == 1) return $this->json(['status' => 0, 'msg' => '记录已删除']);
        if ($order['status'] != 3 || empty($order['output_path'])) {
            return $this->json(['status' => 0, 'msg' => '成品尚未就绪']);
        }
        return $this->json(['status' => 1, 'data' => [
            'url'      => $this->_signedUrl($order),
            'meta'     => json_decode($order['output_meta'] ? $order['output_meta'] : '{}', true),
            'template' => $order['template_name'],
        ]]);
    }

    /**
     * 我的生成记录（作品列表；成品走签名 URL）
     * POST page
     */
    public function orders()
    {
        $this->requireLogin();
        $page = max(1, intval(input('post.page', 1)));
        $list = Db::name('selfie_order')
            ->where('aid', $this->aid)
            ->where('mid', $this->mid)
            ->where('isdel', 0)
            ->field('id,ordernum,template_name,price,point_cost,status,payorderid,output_path,output_meta,error_msg,createtime,finish_time')
            ->order('id desc')
            ->page($page, 20)
            ->select()
            ->toArray();
        $statusMap = [0 => '待支付', 1 => '排队中', 2 => '生成中', 3 => '生成完成', 4 => '生成失败', 5 => '已退款'];
        foreach ($list as &$v) {
            $v['price'] = floatval($v['price']);
            $v['status_text'] = isset($statusMap[$v['status']]) ? $statusMap[$v['status']] : '未知';
            $v['pay_text'] = $v['point_cost'] > 0 ? $v['point_cost'] . '点' : ($v['price'] > 0 ? '¥' . $v['price'] : '免费');
            $v['output_url'] = $this->_signedUrl($v);
            unset($v['output_path']);
        }
        unset($v);
        return $this->json(['status' => 1, 'data' => ['list' => $list]]);
    }

    /**
     * 删除记录（合规删除入口：软删行 + 物理删除成品文件）
     * POST orderid（抓拍原图为门店共享资产，由留存期/管理侧管理，此处不删）
     */
    public function delete()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);
        if (intval($order['isdel']) == 1) return $this->json(['status' => 1, 'msg' => '已删除']);
        if ($order['status'] == 2) return $this->json(['status' => 0, 'msg' => '生成中订单请稍后再删除']);

        if (!empty($order['output_path'])) {
            $file = ROOT_PATH . ltrim((string)$order['output_path'], '/');
            if (is_file($file)) @unlink($file);
        }
        Db::name('selfie_order')->where('id', $orderId)->update([
            'isdel'      => 1,
            'deletetime' => time(),
        ]);
        return $this->json(['status' => 1, 'msg' => '删除成功']);
    }

    // ================== 内部方法 ==================

    /**
     * 标记已支付并异步触发生成（幂等：仅 status=0 时推进）
     */
    public static function markPaidAndTrigger($orderId)
    {
        $order = Db::name('selfie_order')->where('id', $orderId)->find();
        if (!$order || $order['status'] != 0) return false;
        Db::name('selfie_order')->where('id', $orderId)->update([
            'status' => 1, 'trigger_time' => time(),
        ]);
        self::_asyncTrigger($order['aid'], $orderId);
        return true;
    }

    /**
     * 非阻塞异步自请求（克隆 NodeToolClient::asyncTrigger；URL 与密钥换 selfie 侧：
     * 端点 ApiSelfieWebhook/execute，密钥 ddwx_selfie_set.webhook_secret；sign 纯函数复用）
     */
    private static function _asyncTrigger($aid, $orderId)
    {
        $aid = intval($aid); $orderId = intval($orderId);
        $cfg = Db::name('selfie_set')->where('aid', $aid)->find();
        if (!$cfg || !$cfg['webhook_secret']) return false;
        $ts = time();
        $sign = NodeToolClient::sign($cfg['webhook_secret'], $aid, $orderId, $ts);

        $url = PRE_URL . '/index.php?s=/ApiSelfieWebhook/execute';
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $port = parse_url($url, PHP_URL_PORT);
        if (!$port) $port = ($scheme == 'https') ? 443 : 80;

        $post = http_build_query([
            'aid'      => $aid,
            'order_id' => $orderId,
            'ts'       => $ts,
            'sign'     => $sign,
        ]);
        $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);

        $fp = @fsockopen(($scheme == 'https' ? 'ssl://' : '') . $host, $port, $errno, $errstr, 5);
        if (!$fp) {
            writeLog('selfie asyncTrigger fail: ' . $errstr . ' (order ' . $orderId . ')', 'selfie');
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
     * 成品签名 URL（p=订单id|mid|exp|secret；端点 ApiSelfieWebhook/photoUrl）
     */
    private function _signedUrl($order)
    {
        if (empty($order['output_path']) || intval($order['status']) != 3) return '';
        $secret = (string)Db::name('selfie_set')->where('aid', $this->aid)->value('webhook_secret');
        if ($secret === '') return '';
        $exp = time() + 1800;
        $sign = md5($order['id'] . '|' . $this->mid . '|' . $exp . '|' . $secret);
        return PRE_URL . '/index.php?s=/ApiSelfieWebhook/photoUrl&p=' . $order['id'] . '&mid=' . $this->mid . '&exp=' . $exp . '&sign=' . $sign;
    }

    /**
     * 对账恢复（P1 图片单简版）：webhook 进程丢失时按引擎 job 状态收尾
     * completed→提取成品落私有目录完成；failed/cancelled→失败退费；running→等待；超15分钟→失败退费
     */
    private function _recoverFromEngine($order)
    {
        $orderId = intval($order['id']);
        $job = null;
        if (!empty($order['job_id'])) {
            $job = NodeToolClient::getJob($this->aid, $order['job_id']);
        }
        if (!$job) {
            $job = NodeToolClient::findRecentJob($this->aid, $order['workflow_id'], $order['trigger_time']);
        }
        if (!$job) {
            if (time() - intval($order['trigger_time']) > 900) {
                $this->_failRefund($order, '生成超时（引擎无对应任务）');
            }
            return;
        }
        $st = isset($job['status']) ? $job['status'] : '';
        if ($st === 'completed') {
            $full = NodeToolClient::getJob($this->aid, $job['id']);
            $outputs = ($full && isset($full['outputs'])) ? $full['outputs'] : null;
            $img = NodeToolClient::extractFirstImage($outputs);
            if ($img) {
                $p = $this->_savePrivateImage($img['data'], $img['mime']);
                if ($p !== false) {
                    Db::name('selfie_order')->where('id', $orderId)->update([
                        'status' => 3, 'output_path' => $p, 'job_id' => $job['id'],
                        'finish_time' => time(), 'error_msg' => '',
                    ]);
                    writeLog('selfie order recovered id=' . $orderId . ' job=' . $job['id'], 'selfie');
                    return;
                }
            }
            $this->_failRefund($order, '引擎已完成但产物提取失败');
            return;
        }
        if ($st === 'failed' || $st === 'cancelled') {
            $this->_failRefund($order, '引擎任务失败:' . mb_substr(isset($job['error']) ? (string)$job['error'] : '', 0, 300));
            return;
        }
        // running/queued：继续等待，超 15 分钟兜底失败
        if (time() - intval($order['trigger_time']) > 900) {
            $this->_failRefund($order, '生成超时');
        }
    }

    /** 失败 + 退点/退款（复用 webhook 同款语义；module=ot_selfie） */
    private function _failRefund($order, $msg)
    {
        $orderId = intval($order['id']);
        Db::name('selfie_order')->where('id', $orderId)->update([
            'status' => 4, 'error_msg' => mb_substr($msg, 0, 480), 'finish_time' => time(),
        ]);
        $pointCost = intval(isset($order['point_cost']) ? $order['point_cost'] : 0);
        if ($pointCost > 0 && intval($order['refund_status']) == 0) {
            $rs = \app\common\Member::addAiToken($this->aid, intval($order['mid']), $pointCost, 'refund', 'ot_selfie', $orderId, '自拍生成失败退点', (string)$order['ordernum']);
            if (is_array($rs) && $rs['status'] == 1) {
                Db::name('selfie_order')->where('id', $orderId)->update(['refund_status' => 1, 'refund_time' => time(), 'status' => 5]);
            } else {
                Db::name('selfie_order')->where('id', $orderId)->update(['refund_status' => 2]);
            }
        } elseif (intval($order['refund_status']) == 0 && floatval($order['price']) <= 0) {
            Db::name('selfie_order')->where('id', $orderId)->update(['refund_status' => 1, 'refund_time' => time(), 'status' => 5]);
        }
        writeLog('selfie order fail-refund id=' . $orderId . ' msg=' . $msg, 'selfie');
    }

    /** 成品落私有目录（与 ApiSelfieWebhook::_savePrivateImage 同源，魔数校验） */
    private function _savePrivateImage($b64, $mime)
    {
        $bin = base64_decode((string)$b64, true);
        if ($bin === false || strlen($bin) < 256) return false;
        $sz = @getimagesizefromstring($bin);
        if (!$sz || !in_array($sz[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP])) return false;
        $ext = $sz[2] == IMAGETYPE_PNG ? 'png' : ($sz[2] == IMAGETYPE_WEBP ? 'webp' : 'jpg');
        $ym = date('Ym');
        $dir = ROOT_PATH . 'upload/selfie_private/' . intval($this->aid) . '/gen/' . $ym;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
        $name = date('d_His') . bin2hex(random_bytes(5)) . '.' . $ext;
        if (@file_put_contents($dir . '/' . $name, $bin) === false) return false;
        return 'upload/selfie_private/' . intval($this->aid) . '/gen/' . $ym . '/' . $name;
    }

    /** 门店模板墙（绑定优先 > 上架 photo 模板兜底补齐 8 个） */
    private function _tplWall($md, $gender)
    {
        $tpls = [];
        $bindIds = Db::name('selfie_bind')->where('aid', $this->aid)->where('md', $md)
            ->where('gender_limit', 'in', ['all', $gender])
            ->order('priority desc,id asc')->column('template_id');
        if ($bindIds) {
            $rows = Db::name('photo_template')->where('aid', $this->aid)->where('status', 1)->where('media_type', 'photo')
                ->where('id', 'in', $bindIds)
                ->field('id,name,cover,price,point_price,charge_mode,workflow_id')->select()->toArray();
            $map = [];
            foreach ($rows as $r) { $r['cover_url'] = $r['cover'] ? PRE_URL . '/' . $r['cover'] : ''; $map[$r['id']] = $r; }
            foreach ($bindIds as $tid) if (isset($map[$tid])) $tpls[] = $map[$tid];
        }
        if (count($tpls) < 8) {
            $exclude = array_map('intval', array_column($tpls, 'id'));
            $q = Db::name('photo_template')->where('aid', $this->aid)->where('status', 1)->where('media_type', 'photo');
            if ($exclude) $q->where('id', 'not in', $exclude);
            $more = $q->order('sort desc,id desc')
                ->field('id,name,cover,price,point_price,charge_mode,workflow_id')
                ->limit(8 - count($tpls))->select()->toArray();
            foreach ($more as $r) { $r['cover_url'] = $r['cover'] ? PRE_URL . '/' . $r['cover'] : ''; $tpls[] = $r; }
        }
        foreach ($tpls as &$t) {
            $t['price_text'] = $t['charge_mode'] == 'point' ? $t['point_price'] . '点'
                : (floatval($t['price']) > 0 ? '¥' . $t['price'] : '免费');
            unset($t['cover']);
        }
        unset($t);
        return $tpls;
    }

    /** 取当前会员自己的订单（aid+mid 隔离红线） */
    private function _getMyOrder($orderId)
    {
        return Db::name('selfie_order')
            ->where('aid', $this->aid)
            ->where('mid', $this->mid)
            ->where('id', intval($orderId))
            ->find();
    }

    /** 临时自拍照即刻物理删除（不留存红线） */
    private function _purgeTmp($file)
    {
        if ($file && is_file($file)) {
            if (!@unlink($file)) writeLog('selfie tmp purge fail: ' . $file, 'selfie');
        }
    }
}
