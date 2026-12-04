<?php
// +----------------------------------------------------------------------
// | 创作应用 · 形象分析改造 C 端接口（「创作 → 应用」analysis）
// +----------------------------------------------------------------------
// | 链路：上传(ApiImageupload) → check 人脸预检 → analyze 免费分析（同步：
// |       FaceClient sidecar 客观校验 + VisionClient 大模型理解）→ createOrder
// |       出图付费（复用 photo_order/payorder 链路，5 版隐藏模板各一单）→
// |       ApiPhoto/themeOrder 批次轮询（theme_batch_id 同格式复用）。
// | 状态机（photo_analysis.status）：0待分析 1分析中 2分析成功 3失败可重试 4照片不合格
// | 宪法约束：全部新增零侵入；查询全部带 aid；分析免费但有单用户日限次；
// |       sidecar/大模型不可用一律 fail-closed，不产出半成品报告。
// +----------------------------------------------------------------------
namespace app\controller;

use app\controller\ApiCommon;
use app\common\PhotoAppAnalysis;
use think\facade\Db;
use photo\NodeToolClient;
use photo\FaceClient;
use photo\VisionClient;

class ApiPhotoAnalysis extends ApiCommon
{
    /** 允许分析的图片扩展名（与 PhotoAiTag 同口径） */
    private $allowExt = ['jpg', 'jpeg', 'png', 'webp'];
    /** 单图上限 8MB（sidecar 读图约束） */
    private $maxSize = 8388608;

    public function initialize()
    {
        parent::initialize();
        if (!getcustom('photo_module')) {
            echojson(['status' => 0, 'msg' => 'AI照相馆功能未开启']);
        }
        $check = NodeToolClient::checkEnabled($this->aid);
        if (!$check['status']) {
            echojson(['status' => 0, 'msg' => $check['msg']]);
        }
    }

    private function requireLogin()
    {
        $this->checklogin();
    }

    /** 启用中的应用行，未启用直接出参终止 */
    private function activeApp()
    {
        $app = PhotoAppAnalysis::getApp($this->aid);
        if (!$app || intval($app['status']) !== 1) {
            $this->json(['status' => 0, 'msg' => '该应用暂未开放']);
            return null;
        }
        return $app;
    }

    /**
     * 应用信息（免登录，橱窗可见性）：名称/文案/价格/5 版风格与封面
     * POST/GET 无参
     */
    public function appInfo()
    {
        $app = PhotoAppAnalysis::getApp($this->aid);
        if (!$app || intval($app['status']) !== 1) return $this->json(['status' => 0, 'msg' => '该应用暂未开放']);
        $styles = PhotoAppAnalysis::getStyles($this->aid);
        if (!count($styles)) return $this->json(['status' => 0, 'msg' => '应用尚未配置完成，请稍后再试']);
        $covers = [];
        foreach ($styles as $s) if ($s['cover'] !== '') $covers[] = $s['cover'];
        return $this->json(['status' => 1, 'data' => [
            'code' => PhotoAppAnalysis::CODE,
            'name' => $app['name'],
            'subtitle' => $app['subtitle'],
            'description' => $app['description'],
            'price' => floatval($app['settings']['price']),
            'free_daily_limit' => intval($app['settings']['free_daily_limit']),
            'styles' => array_map(function ($s) {
                return ['template_id' => $s['template_id'], 'name' => $s['name'], 'desc' => $s['desc'], 'cover' => $s['cover']];
            }, $styles),
            'covers' => $covers,
        ]]);
    }

    /**
     * 人脸预检（登录）：仅校验不落库、不产生分析成本
     * POST image=上传返回的图片路径
     */
    public function check()
    {
        $this->requireLogin();
        $photo = $this->_normalizePhoto((string)input('post.image', ''));
        if ($photo === '') return $this->json(['status' => 0, 'msg' => '照片无效，请重新上传']);
        $rs = $this->_faceCheck($photo);
        if (!$rs['ok']) return $this->json(['status' => 0, 'msg' => $rs['msg']]);
        return $this->json(['status' => 1, 'data' => ['face' => $rs['face']]]);
    }

    /**
     * 提交分析（登录，免费）：校验 → 落记录 → sidecar+大模型同步分析 → 返回结果
     * POST image=图片路径；或 POST id=既有记录（失败重试，复用原图不重复计数之外的语义）
     * POST privacy_version 必传且须为最新版（与主题下单同口径留证）
     */
    public function analyze()
    {
        $this->requireLogin();
        $app = $this->activeApp();
        if (!$app) return null;
        $privacyVersion = trim((string)input('post.privacy_version', ''));
        $engine = NodeToolClient::getConfig($this->aid);
        $currentPrivacy = is_array($engine) && !empty($engine['privacy_version']) ? (string)$engine['privacy_version'] : '';
        if ($privacyVersion === '' || ($currentPrivacy !== '' && $privacyVersion !== $currentPrivacy)) {
            return $this->json(['status' => 0, 'msg' => '请先阅读并同意最新版隐私协议']);
        }

        $retryId = intval(input('post.id', 0));
        if ($retryId > 0) {
            // 失败重试：复用原记录原图，不新建记录、不重复校验隐私之外的入参
            $rec = Db::name('photo_analysis')->where('aid', $this->aid)->where('mid', $this->mid)->where('id', $retryId)->where('isdel', 0)->find();
            if (!$rec) return $this->json(['status' => 0, 'msg' => '分析记录不存在']);
            if (intval($rec['status']) === 2) return $this->json(['status' => 1, 'data' => $this->_formatDetail($rec, $app)]);
            if (intval($rec['status']) === 1) return $this->json(['status' => 1, 'data' => ['id' => intval($rec['id']), 'status' => 1, 'status_text' => '分析中']]);
            $photo = $rec['source_image'];
            $faceMeta = json_decode((string)$rec['face_meta'], true);
            Db::name('photo_analysis')->where('id', $rec['id'])->update(['status' => 1, 'fail_reason' => '', 'updatetime' => time()]);
        } else {
            $photo = $this->_normalizePhoto((string)input('post.image', ''));
            if ($photo === '') return $this->json(['status' => 0, 'msg' => '照片无效，请重新上传']);
            // 单会员日限次防刷（免费功能成本护栏）
            $todayStart = strtotime(date('Y-m-d'));
            $used = Db::name('photo_analysis')->where('aid', $this->aid)->where('mid', $this->mid)
                ->where('createtime', '>=', $todayStart)->where('isdel', 0)->count();
            if ($used >= intval($app['settings']['free_daily_limit'])) {
                return $this->json(['status' => 0, 'msg' => '今日分析次数已用完，请明天再来']);
            }
            $rs = $this->_faceCheck($photo);
            if (!$rs['ok']) {
                // 不合格照片也落一条 status=4 记录备查（不产生分析成本）
                $failId = Db::name('photo_analysis')->insertGetId([
                    'aid' => $this->aid, 'bid' => intval($app['bid']), 'mid' => $this->mid,
                    'app_code' => PhotoAppAnalysis::CODE, 'source_image' => $photo,
                    'face_check' => 0, 'status' => 4, 'fail_reason' => $rs['msg'],
                    'privacy_version' => $privacyVersion, 'consent_time' => time(),
                    'createtime' => time(), 'updatetime' => time(), 'finish_time' => time(),
                ]);
                return $this->json(['status' => 0, 'msg' => $rs['msg'], 'data' => ['id' => intval($failId), 'status' => 4]]);
            }
            $faceMeta = $rs['face'];
            $retryId = Db::name('photo_analysis')->insertGetId([
                'aid' => $this->aid, 'bid' => intval($app['bid']), 'mid' => $this->mid,
                'app_code' => PhotoAppAnalysis::CODE, 'source_image' => $photo,
                'face_check' => 1, 'face_meta' => json_encode($faceMeta, JSON_UNESCAPED_UNICODE),
                'status' => 1, 'privacy_version' => $privacyVersion, 'consent_time' => time(),
                'createtime' => time(), 'updatetime' => time(),
            ]);
        }

        // 视觉大模型分析（同步，10–30s）
        $imageUrl = $this->_publicUrlForVision($photo);
        $vrs = VisionClient::describe($this->aid, $imageUrl, PhotoAppAnalysis::visionPrompt(is_array($faceMeta) ? $faceMeta : []), (string)$app['settings']['vision_model_id']);
        if (!$vrs['ok']) {
            Db::name('photo_analysis')->where('id', $retryId)->update(['status' => 3, 'fail_reason' => mb_substr($vrs['error'], 0, 200), 'updatetime' => time(), 'finish_time' => time()]);
            return $this->json(['status' => 0, 'msg' => '分析失败，未产生任何费用，请点击重试', 'data' => ['id' => $retryId, 'status' => 3]]);
        }
        $parsed = PhotoAppAnalysis::parseVision($vrs['text']);
        if (!$parsed['ok']) {
            Db::name('photo_analysis')->where('id', $retryId)->update(['status' => 3, 'fail_reason' => '结果解析失败:' . mb_substr($parsed['error'], 0, 100), 'updatetime' => time(), 'finish_time' => time()]);
            return $this->json(['status' => 0, 'msg' => '分析结果异常，请点击重试', 'data' => ['id' => $retryId, 'status' => 3]]);
        }
        $result = $parsed['data'];
        Db::name('photo_analysis')->where('id', $retryId)->update([
            'status' => 2, 'result_json' => json_encode($result, JSON_UNESCAPED_UNICODE),
            'summary_text' => mb_substr($result['summary'], 0, 200), 'fail_reason' => '',
            'updatetime' => time(), 'finish_time' => time(),
        ]);
        if (function_exists('writeLog')) writeLog('photo analysis ok id=' . $retryId . ' aid=' . $this->aid . ' mid=' . $this->mid, 'photo');
        $rec = Db::name('photo_analysis')->where('id', $retryId)->find();
        return $this->json(['status' => 1, 'data' => $this->_formatDetail($rec, $app)]);
    }

    /**
     * 分析记录状态轮询/详情（登录）POST id
     */
    public function status()
    {
        $this->requireLogin();
        $app = PhotoAppAnalysis::getApp($this->aid);
        if (!$app) return $this->json(['status' => 0, 'msg' => '该应用暂未开放']);
        $id = intval(input('post.id', 0));
        $rec = Db::name('photo_analysis')->where('aid', $this->aid)->where('mid', $this->mid)->where('id', $id)->where('isdel', 0)->find();
        if (!$rec) return $this->json(['status' => 0, 'msg' => '分析记录不存在']);
        return $this->json(['status' => 1, 'data' => $this->_formatDetail($rec, $app)]);
    }

    /**
     * 我的分析记录列表（登录）POST page
     */
    public function analyses()
    {
        $this->requireLogin();
        $page = max(1, intval(input('post.page', 1)));
        $where = [['aid', '=', $this->aid], ['mid', '=', $this->mid], ['app_code', '=', PhotoAppAnalysis::CODE], ['isdel', '=', 0]];
        $count = Db::name('photo_analysis')->where($where)->count();
        $rows = Db::name('photo_analysis')->where($where)->order('id desc')->page($page, 20)->select()->toArray();
        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'id' => intval($r['id']), 'status' => intval($r['status']),
                'status_text' => $this->_statusText(intval($r['status'])),
                'summary' => $r['summary_text'], 'fail_reason' => $r['fail_reason'],
                'image' => $this->_publicUrl($r['source_image']), 'batch_id' => $r['batch_id'],
                'createtime' => intval($r['createtime']),
            ];
        }
        return $this->json(['status' => 1, 'data' => ['count' => intval($count), 'list' => $list]]);
    }

    /**
     * 出图下单（登录）：基于分析成功的记录生成 5 版效果图订单 + 单笔支付
     * POST analysis_id, privacy_version
     * 幂等：同一分析记录已下过单直接返回原批次（防重复扣款）
     */
    public function createOrder()
    {
        $this->requireLogin();
        $app = $this->activeApp();
        if (!$app) return null;
        $privacyVersion = trim((string)input('post.privacy_version', ''));
        $engine = NodeToolClient::getConfig($this->aid);
        $currentPrivacy = is_array($engine) && !empty($engine['privacy_version']) ? (string)$engine['privacy_version'] : '';
        if ($privacyVersion === '' || ($currentPrivacy !== '' && $privacyVersion !== $currentPrivacy)) {
            return $this->json(['status' => 0, 'msg' => '请先阅读并同意最新版隐私协议']);
        }
        $analysisId = intval(input('post.analysis_id', 0));
        $rec = Db::name('photo_analysis')->where('aid', $this->aid)->where('mid', $this->mid)->where('id', $analysisId)->where('isdel', 0)->find();
        if (!$rec) return $this->json(['status' => 0, 'msg' => '分析记录不存在，请重新分析']);
        if (intval($rec['status']) !== 2) return $this->json(['status' => 0, 'msg' => '请先完成形象分析']);
        // 防重复下单：已回填批次且订单仍在，直接复用
        if ($rec['batch_id'] !== '') {
            $exists = Db::name('photo_order')->where('aid', $this->aid)->where('mid', $this->mid)->where('theme_batch_id', $rec['batch_id'])->where('isdel', 0)->count();
            if ($exists) {
                $first = Db::name('photo_order')->where('aid', $this->aid)->where('theme_batch_id', $rec['batch_id'])->order('id asc')->find();
                return $this->json(['status' => 1, 'msg' => '已提交', 'data' => [
                    'theme_batch_id' => $rec['batch_id'], 'payorderid' => intval($first['payorderid']),
                    'count' => intval($exists), 'money' => 0, 'reused' => 1,
                ]]);
            }
        }
        $styles = PhotoAppAnalysis::getStyles($this->aid);
        if (!count($styles)) return $this->json(['status' => 0, 'msg' => '应用尚未配置完成，请稍后再试']);
        foreach ($styles as $s) if ($s['workflow_id'] === '') return $this->json(['status' => 0, 'msg' => '生成通道未配置完成，请联系客服']);
        $photo = $this->_normalizePhoto($rec['source_image']);
        if ($photo === '' || !\app\common\Pic::tolocal($photo, $this->aid)) return $this->json(['status' => 0, 'msg' => '照片已失效，请重新上传分析']);

        $result = json_decode((string)$rec['result_json'], true);
        if (!is_array($result)) $result = [];
        $faceMeta = json_decode((string)$rec['face_meta'], true);
        if (!is_array($faceMeta)) $faceMeta = [];

        $totalCents = intval(round(floatval($app['settings']['price']) * 100));
        $n = count($styles);
        $per = $n > 0 ? intdiv($totalCents, $n) : 0;
        $batchId = 'T' . date('ymdHis') . bin2hex(random_bytes(9));
        $now = time();
        $orderIds = [];
        $orders = [];
        Db::startTrans();
        try {
            foreach ($styles as $i => $s) {
                $priceCents = $i === 0 ? $totalCents - $per * ($n - 1) : $per;
                $params = is_array($s['params']) ? $s['params'] : [];
                $params['prompt'] = PhotoAppAnalysis::renderPrompt(isset($params['prompt']) ? $params['prompt'] : '', $result, $faceMeta);
                $params['analysis_id'] = $analysisId;
                $ordernum = 'P' . date('ymdHis') . rand(10000, 99999);
                $orderId = Db::name('photo_order')->insertGetId([
                    'aid' => $this->aid,
                    'bid' => intval($app['bid']),
                    'mid' => $this->mid,
                    'ordernum' => $ordernum,
                    'template_id' => $s['template_id'],
                    'template_name' => $s['name'],
                    'workflow_id' => $s['workflow_id'],
                    'params' => json_encode($params, JSON_UNESCAPED_UNICODE),
                    'source_image' => $photo,
                    'price' => number_format($priceCents / 100, 2, '.', ''),
                    'status' => 0,
                    'media_type' => 'photo',
                    'theme_id' => 0,
                    'theme_name' => $app['name'],
                    'theme_batch_id' => $batchId,
                    'privacy_version' => $privacyVersion,
                    'consent_time' => $now,
                    'createtime' => $now,
                ]);
                if (!$orderId) throw new \RuntimeException('create app order failed');
                $orderIds[] = $orderId;
                $orders[] = ['orderid' => $orderId, 'ordernum' => $ordernum, 'template_id' => intval($s['template_id']), 'template_name' => $s['name']];
            }
            $payorderid = 0;
            if ($totalCents > 0) {
                $payorderid = \app\model\Payorder::createorder(
                    $this->aid, intval($app['bid']), $this->mid, 'photo',
                    $orderIds[0], $orders[0]['ordernum'], '形象分析改造-改造效果图', $totalCents / 100
                );
                if ($payorderid <= 0) throw new \RuntimeException('create payorder failed');
                Db::name('photo_order')->where('aid', $this->aid)->where('mid', $this->mid)
                    ->where('theme_batch_id', $batchId)->update(['payorderid' => $payorderid]);
            }
            Db::name('photo_analysis')->where('id', $analysisId)->update(['batch_id' => $batchId, 'updatetime' => $now]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            writeLog('photo analysis order failed id=' . $analysisId . ' err=' . $e->getMessage(), 'photo');
            return $this->json(['status' => 0, 'msg' => '订单创建失败，请稍后重试']);
        }
        // 免费出图在事务提交后直接触发生成（与主题链路一致）
        if ($totalCents === 0) foreach ($orderIds as $orderId) \app\controller\ApiPhoto::markPaidAndTrigger($orderId);
        return $this->json(['status' => 1, 'msg' => '提交成功', 'data' => [
            'theme_batch_id' => $batchId,
            'analysis_id' => $analysisId,
            'orders' => $orders,
            'count' => $n,
            'orderid' => $orderIds[0],
            'money' => $totalCents / 100,
            'payorderid' => $payorderid,
        ]]);
    }

    // ------------------------------------------------------------------
    // 内部工具
    // ------------------------------------------------------------------

    /** 照片路径归一（与 ApiPhoto::createThemeOrder 同口径：签名URL→相对路径） */
    private function _normalizePhoto($photo)
    {
        $photo = trim((string)$photo);
        if ($photo === '') return '';
        if (strpos($photo, '/index.php?s=/ApiPhotoWebhook/photoUrl') !== false) {
            $query = [];
            parse_str((string)parse_url(html_entity_decode($photo, ENT_QUOTES, 'UTF-8'), PHP_URL_QUERY), $query);
            $photo = isset($query['p']) ? trim((string)$query['p']) : '';
        }
        $photo = preg_replace('#^https?://[^/]+/#i', '', $photo);
        $photo = ltrim(rawurldecode($photo), '/');
        if ($photo === '' || strpos($photo, '..') !== false) return '';
        if (strpos($photo, 'upload/ot_private/') === 0 && strpos($photo, 'upload/ot_private/' . intval($this->mid) . '/') !== 0) return '';
        return $photo;
    }

    /**
     * 人脸校验：读本地文件 → sidecar → 单脸/大小/置信度门槛（fail-closed）
     * @return array ['ok'=>bool,'msg'=>string,'face'=>array]
     */
    private function _faceCheck($photo)
    {
        $file = ROOT_PATH . ltrim($photo, '/');
        if (!is_file($file)) return ['ok' => false, 'msg' => '照片无效，请重新上传', 'face' => []];
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowExt, true)) return ['ok' => false, 'msg' => '请选择 JPG/PNG/WebP 格式的图片', 'face' => []];
        if (filesize($file) > $this->maxSize) return ['ok' => false, 'msg' => '图片过大（限8MB内），请压缩后重试', 'face' => []];
        $rs = FaceClient::analyze($this->aid, base64_encode(file_get_contents($file)));
        if (empty($rs['ok'])) return ['ok' => false, 'msg' => '人像识别服务暂不可用，请稍后再试', 'face' => []];
        $faces = $rs['faces'];
        if (!count($faces)) return ['ok' => false, 'msg' => '没有检测到人脸，请换一张正面清晰照片', 'face' => []];
        // 取最大脸做门槛判断
        $best = null; $bestArea = 0;
        foreach ($faces as $f) {
            $area = (isset($f['bbox'][2]) ? floatval($f['bbox'][2]) : 0) * (isset($f['bbox'][3]) ? floatval($f['bbox'][3]) : 0);
            if ($area > $bestArea) { $bestArea = $area; $best = $f; }
        }
        if (count($faces) > 1 && $bestArea > 0) {
            // 存在第二大脸且非小入镜路人的情形按多人处理
            $areas = [];
            foreach ($faces as $f) $areas[] = floatval($f['bbox'][2]) * floatval($f['bbox'][3]);
            rsort($areas);
            if (isset($areas[1]) && $areas[1] > $areas[0] * 0.25) {
                return ['ok' => false, 'msg' => '请上传只有你一个人的正面自拍', 'face' => []];
            }
        }
        $imgInfo = @getimagesize($file);
        $imgW = $imgInfo && $imgInfo[0] > 0 ? intval($imgInfo[0]) : 0;
        $faceW = isset($best['bbox'][2]) ? floatval($best['bbox'][2]) : 0;
        $detScore = isset($best['score']) ? floatval($best['score']) : 0;
        if ($detScore < 0.5) return ['ok' => false, 'msg' => '人脸不够清晰，请换一张正面照片', 'face' => []];
        if ($imgW > 0 && $faceW / $imgW < 0.12) return ['ok' => false, 'msg' => '人脸在画面中太小，请靠近一些重新拍摄', 'face' => []];
        return ['ok' => true, 'msg' => '', 'face' => [
            'gender' => isset($best['gender']) ? $best['gender'] : 'unknown',
            'age' => isset($best['age']) ? intval($best['age']) : 0,
            'age_group' => isset($best['age_group']) ? $best['age_group'] : 'young',
            'smile' => isset($best['smile']) ? floatval($best['smile']) : 0,
            'ratio' => $imgW > 0 ? round($faceW / $imgW, 3) : 0,
            'det_score' => round($detScore, 3),
        ]];
    }

    /** 送视觉模型的可访问 URL：私有目录走签名（与 createGen 参考图同机制），普通路径直连 */
    private function _publicUrlForVision($photo)
    {
        if (strpos($photo, 'upload/ot_private/') === 0) {
            $cfg = NodeToolClient::getConfig($this->aid);
            $secret = $cfg ? (string)$cfg['webhook_secret'] : '';
            if ($secret !== '' && $this->mid > 0) {
                $exp = time() + 1800;
                $sign = md5($photo . '|' . $this->mid . '|' . $exp . '|' . $secret);
                return PRE_URL . '/index.php?s=/ApiPhotoWebhook/photoUrl&aid=' . $this->aid . '&p=' . urlencode($photo) . '&mid=' . $this->mid . '&exp=' . $exp . '&sign=' . $sign;
            }
            return '';
        }
        if (preg_match('#^https?://#i', $photo)) return $photo;
        return PRE_URL . '/' . ltrim($photo, '/');
    }

    /** 记录列表缩略图地址 */
    private function _publicUrl($photo)
    {
        if (strpos($photo, 'upload/ot_private/') === 0) {
            $cfg = NodeToolClient::getConfig($this->aid);
            $secret = $cfg ? (string)$cfg['webhook_secret'] : '';
            if ($secret !== '' && $this->mid > 0) {
                $exp = time() + 1800;
                $sign = md5($photo . '|' . $this->mid . '|' . $exp . '|' . $secret);
                return PRE_URL . '/index.php?s=/ApiPhotoWebhook/photoUrl&aid=' . $this->aid . '&p=' . urlencode($photo) . '&mid=' . $this->mid . '&exp=' . $exp . '&sign=' . $sign;
            }
            return '';
        }
        return $photo === '' ? '' : (preg_match('#^https?://#i', $photo) ? $photo : PRE_URL . '/' . ltrim($photo, '/'));
    }

    private function _statusText($status)
    {
        $map = [0 => '待分析', 1 => '分析中', 2 => '分析完成', 3 => '分析失败', 4 => '照片不合格'];
        return isset($map[$status]) ? $map[$status] : '未知';
    }

    /** 详情出参：前台 7 卡数据 + 推荐版本置顶的风格列表 + 批次状态摘要 */
    private function _formatDetail($rec, $app)
    {
        $status = intval($rec['status']);
        $data = [
            'id' => intval($rec['id']),
            'status' => $status,
            'status_text' => $this->_statusText($status),
            'image' => $this->_publicUrl($rec['source_image']),
            'summary' => $rec['summary_text'],
            'fail_reason' => $rec['fail_reason'],
            'batch_id' => $rec['batch_id'],
            'price' => floatval($app['settings']['price']),
            'createtime' => intval($rec['createtime']),
        ];
        if ($status === 2) {
            $result = json_decode((string)$rec['result_json'], true);
            $data['result'] = is_array($result) ? $result : [];
            $styles = PhotoAppAnalysis::getStyles($this->aid);
            $recommendId = PhotoAppAnalysis::matchRecommendStyle(isset($result['recommend_style']) ? $result['recommend_style'] : '', $styles);
            $data['recommend_template_id'] = $recommendId;
            $list = [];
            foreach ($styles as $s) {
                $list[] = ['template_id' => $s['template_id'], 'name' => $s['name'], 'desc' => $s['desc'], 'cover' => $s['cover'], 'recommend' => $s['template_id'] === $recommendId ? 1 : 0];
            }
            // 推荐版置顶，其余保持默认改造幅度序
            usort($list, function ($a, $b) { return $b['recommend'] - $a['recommend']; });
            $data['styles'] = $list;
        }
        return $data;
    }
}
