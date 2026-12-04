<?php
// +----------------------------------------------------------------------
// | 自拍功能 · 人脸识别 sidecar 客户端（PHP 7.4，零侵入新增）
// +----------------------------------------------------------------------
// | 职责：封装 Python 人脸微服务（install/selfie_face_service，127.0.0.1:18630）
// |       的 HTTP 契约：/health /analyze /embed /match
// | 配置：ddwx_selfie_set（face_url / face_secret）
// | 容错：fail-closed（与 NodeToolClient 同风格）——任何网络/协议/结构异常
// |       返回 ['ok'=>false,'error'=>..]，由调用方决定降级路径（工作台降级手动
// |       抓拍、H5 检索提示稍后再试），绝不吞错返回伪造数据。
// | 安全：仅内网回环调用（sidecar 只监听 127.0.0.1）+ X-Face-Secret 密钥头；
// |       请求图片不落盘（sidecar 侧日志只记维度不记图像）。
// | 向量协议：512 维 float32（2048 字节小端），sidecar 返回归一化向量数组；
// |       落库 pack('f*', ...)，读库 unpack('f*', blob)。
// +----------------------------------------------------------------------
namespace photo;

use think\facade\Db;

class FaceClient
{
    /** @var array 侧配置缓存（aid => row|null） */
    private static $cfgCache = [];

    /**
     * 读取自拍模块配置（ddwx_selfie_set，每租户一行）
     * @return array|null
     */
    public static function getConfig($aid)
    {
        $aid = intval($aid);
        if (isset(self::$cfgCache[$aid])) return self::$cfgCache[$aid];
        $row = Db::name('selfie_set')->where('aid', $aid)->find();
        self::$cfgCache[$aid] = $row ?: null;
        return self::$cfgCache[$aid];
    }

    /**
     * 人脸服务是否可用（灰度开关 + 配置完整性；不发起网络请求，探活用 ping）
     * @return array ['status'=>bool,'msg'=>'']
     */
    public static function checkEnabled($aid)
    {
        if (!getcustom('selfie_module')) {
            return ['status' => false, 'msg' => '自拍功能未开启'];
        }
        $cfg = self::getConfig($aid);
        if (!$cfg || $cfg['status'] != 1 || !$cfg['face_url']) {
            return ['status' => false, 'msg' => '自拍功能未配置'];
        }
        return ['status' => true, 'msg' => ''];
    }

    /**
     * 探活（设置页「测试连接」按钮）
     * @return array ['ok'=>bool,'msg'=>'']
     */
    public static function ping($aid)
    {
        $rs = self::request($aid, '/health', [], 2, 3);
        if (!$rs['ok']) return ['ok' => false, 'msg' => '人脸服务不可达：' . $rs['error']];
        $data = $rs['data'];
        if (empty($data['status']) || $data['status'] !== 'ok') {
            return ['ok' => false, 'msg' => '人脸服务状态异常'];
        }
        return ['ok' => true, 'msg' => '连接成功（模型：' . (isset($data['model']) ? $data['model'] : 'unknown') . '）'];
    }

    /**
     * 人脸分析（工作台帧分析 / 抓拍入库共用）
     * @param  string $b64 JPEG/PNG/WebP 纯 base64（不带 data: 前缀）
     * @return array ['ok'=>true,'faces'=>[[bbox,score,gender,age,smile,embedding]]]
     *               ['ok'=>false,'error'=>..]（fail-closed）
     */
    public static function analyze($aid, $b64)
    {
        $b64 = self::stripDataPrefix($b64);
        if ($b64 === '') return ['ok' => false, 'error' => 'empty image'];
        $rs = self::request($aid, '/analyze', ['image' => $b64], 3, 8);
        if (!$rs['ok']) return $rs;
        $faces = isset($rs['data']['faces']) && is_array($rs['data']['faces']) ? $rs['data']['faces'] : [];
        // 结构校验：每张脸必须带 bbox 与 embedding（坏数据不进库）
        $clean = [];
        foreach ($faces as $f) {
            if (!is_array($f) || !isset($f['bbox']) || !isset($f['embedding']) || !is_array($f['embedding'])) continue;
            if (count($f['embedding']) !== 512) continue;
            $clean[] = $f;
        }
        return ['ok' => true, 'faces' => $clean];
    }

    /**
     * 单图特征提取（H5 检索：用户自拍照 → 512 维向量；取最大人脸）
     * @return array ['ok'=>true,'embedding'=>[...512]] | ['ok'=>false,'error'=>..,'no_face'=>bool]
     */
    public static function embed($aid, $b64)
    {
        $rs = self::analyze($aid, $b64);
        if (!$rs['ok']) return $rs;
        if (!count($rs['faces'])) return ['ok' => false, 'error' => 'no face', 'no_face' => true];
        // 最大脸 = bbox 面积最大
        $best = null; $bestArea = 0;
        foreach ($rs['faces'] as $f) {
            $area = (isset($f['bbox'][2]) ? floatval($f['bbox'][2]) : 0) * (isset($f['bbox'][3]) ? floatval($f['bbox'][3]) : 0);
            if ($area > $bestArea) { $bestArea = $area; $best = $f; }
        }
        if (!$best) return ['ok' => false, 'error' => 'no face', 'no_face' => true];
        return ['ok' => true, 'embedding' => array_values($best['embedding'])];
    }

    /**
     * 余弦匹配（1:N 检索：probe 向量 × 候选向量集，sidecar 批量计算）
     * @param  array $probe      512 维浮点数组
     * @param  array $candidates [[id, emb=>[...512]], ...]
     * @return array ['ok'=>true,'hits'=>[[id,score],...按分降序]] | fail-closed
     */
    public static function match($aid, $probe, $candidates)
    {
        if (!is_array($probe) || count($probe) !== 512) return ['ok' => false, 'error' => 'bad probe'];
        // base64(小端 float32) 比 JSON 浮点数组小约 70%，降低 500 候选检索的网络/解析开销。
        $pack = [];
        foreach ((array)$candidates as $c) {
            if (!is_array($c) || !isset($c['id']) || !is_array($c['emb']) || count($c['emb']) !== 512) continue;
            $pack[] = ['id' => intval($c['id']), 'emb_b64' => base64_encode(pack('g*', ...array_map('floatval', $c['emb'])))];
        }
        if (!count($pack)) return ['ok' => true, 'hits' => []];
        $rs = self::request($aid, '/match', [
            'probe_b64' => base64_encode(pack('g*', ...array_map('floatval', $probe))),
            'candidates' => $pack,
        ], 3, 5);
        if (!$rs['ok']) return $rs;
        $hits = isset($rs['data']['hits']) && is_array($rs['data']['hits']) ? $rs['data']['hits'] : [];
        $clean = [];
        foreach ($hits as $h) {
            if (!is_array($h) || !isset($h['id'])) continue;
            $clean[] = ['id' => intval($h['id']), 'score' => floatval(isset($h['score']) ? $h['score'] : 0)];
        }
        return ['ok' => true, 'hits' => $clean];
    }

    /**
     * 中文 CLIP 零样本图文匹配（封面 × 候选文本 → TopN；自动匹配创作分类/地域标签）
     * 首次调用触发权重加载（约 5~10 秒），后续常驻；候选文本向量在 sidecar 进程内缓存
     * @param  string $b64        JPEG/PNG/WebP 纯 base64（不带 data: 前缀）
     * @param  array  $candidates [[id, text], ...]（text 为分类/地域叶子名）
     * @param  int    $topn       返回前 N 条（降序）
     * @return array ['ok'=>true,'hits'=>[[id,score],...按分降序]] | ['ok'=>false,'error'=>..]（fail-closed）
     */
    public static function scene($aid, $b64, $candidates, $topn = 3)
    {
        $b64 = self::stripDataPrefix($b64);
        if ($b64 === '') return ['ok' => false, 'error' => 'empty image'];
        $pack = [];
        foreach ((array)$candidates as $c) {
            if (!is_array($c) || !isset($c['id'])) continue;
            $text = trim((string)(isset($c['text']) ? $c['text'] : ''));
            $cid = intval($c['id']);
            if ($text === '' || $cid <= 0) continue;
            $pack[] = ['id' => $cid, 'text' => $text];
        }
        if (!count($pack)) return ['ok' => true, 'hits' => []];
        $rs = self::request($aid, '/scene', ['image' => $b64, 'candidates' => $pack, 'topn' => max(1, intval($topn))], 3, 20);
        if (!$rs['ok']) return $rs;
        $hits = isset($rs['data']['hits']) && is_array($rs['data']['hits']) ? $rs['data']['hits'] : [];
        $clean = [];
        foreach ($hits as $h) {
            if (!is_array($h) || !isset($h['id'])) continue;
            $clean[] = ['id' => intval($h['id']), 'score' => floatval(isset($h['score']) ? $h['score'] : 0)];
        }
        return ['ok' => true, 'hits' => $clean];
    }

    // ================================================================
    // 内部方法
    // ================================================================

    /** 去 data:image/...;base64, 前缀 */
    private static function stripDataPrefix($b64)
    {
        $b64 = trim((string)$b64);
        if (strpos($b64, 'data:image') === 0 && ($p = strpos($b64, ',')) !== false) {
            $b64 = substr($b64, $p + 1);
        }
        return $b64;
    }

    /**
     * POST JSON 请求（curl；超时 [连接, 执行] 秒；错误写 selfie 日志）
     * @return array ['ok'=>true,'data'=>..] | ['ok'=>false,'error'=>..]
     */
    private static function request($aid, $path, $payload, $connTimeout, $execTimeout)
    {
        $cfg = self::getConfig($aid);
        if (!$cfg || !$cfg['face_url']) return ['ok' => false, 'error' => 'not configured'];
        $url = rtrim($cfg['face_url'], '/') . $path;
        $headers = ['Content-Type: application/json'];
        if (!empty($cfg['face_secret'])) $headers[] = 'X-Face-Secret: ' . $cfg['face_secret'];
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => intval($connTimeout),
            CURLOPT_TIMEOUT        => intval($execTimeout),
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) {
            if (function_exists('writeLog')) writeLog('face request fail: ' . $err . ' (' . $path . ')', 'selfie');
            return ['ok' => false, 'error' => 'network'];
        }
        if ($http != 200) {
            if (function_exists('writeLog')) writeLog('face http ' . $http . ' (' . $path . ')', 'selfie');
            return ['ok' => false, 'error' => 'http ' . $http];
        }
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) return ['ok' => false, 'error' => 'bad json'];
        return ['ok' => true, 'data' => $data];
    }

    /** 512 维浮点数组 → 2048 字节 BLOB（落库 ddwx_selfie_face.emb） */
    public static function packEmb($emb)
    {
        return pack('f*', ...array_map('floatval', (array)$emb));
    }

    /** 2048 字节 BLOB → 512 维浮点数组（读库检索） */
    public static function unpackEmb($blob)
    {
        $arr = unpack('f*', (string)$blob);
        return $arr ? array_values($arr) : [];
    }
}
