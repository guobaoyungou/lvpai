<?php
// +----------------------------------------------------------------------
// | AI照相馆 — NodeTool 引擎客户端（P1 中台 photo 模块）
// +----------------------------------------------------------------------
// | 职责：
// |   1. 封装 NodeTool REST API（workflow run，同步阻塞，超时可控）
// |   2. 生成订单异步触发（fsockopen 非阻塞自请求，与 app/common.php 同风格）
// |   3. HMAC-SHA256 签名/验签（异步执行端点防伪造）
// |   4. 成品图像落盘（base64 → upload/{aid}/photo/）
// | 依据：《AI照相馆集成开发方案.md》§4.3/§3.5；《AI二次开发宪法》数据最小化
// | 环境：PHP 7.4 兼容（线上 12.231 PHP-FPM 7.4）
// | 引擎事实（2026-11-12 实测 192.168.11.76:17778）：
// |   POST /api/workflows/{id}/run  body {"params":{"<Input节点name>":<值>}}
// |   响应 {"job_id","status":"completed|failed","outputs":{"<Output节点name>":[{type,data,mimeType,width,height}]},"error"}
// |   params 键 = Input 节点 data.name；outputs 键 = Output 节点 data.name；输出为数组
// +----------------------------------------------------------------------
namespace photo;

use think\facade\Db;

class NodeToolClient
{
    /**
     * NodeTool 画布对外唯一公网域名（2026-11-12 主人钦定，宪法第二十四条第 5 款）
     * 映射链：https://lp.eivie.cn/editor/{32位工作流ID}
     *   → 192.168.12.231:443 → http://192.168.11.76:17778 → http://127.0.0.1:17777
     * 服务端引擎调用不走此域名，仍走 ddwx_photo_set.nodetool_url 内网地址。
     * 可用常量 PHOTO_NODETOOL_STUDIO_URL 覆盖（部署侧切换，无需改库）。
     */
    const STUDIO_PUBLIC_URL = 'https://lp.eivie.cn';

    /** 配置缓存（每请求内） */
    private static $configCache = [];

    /**
     * 引擎调用身份 token（与画布 PhotoAuth 桥接统一为 aid_{aid} 用户）。
     * 服务端经回环调引擎默认命中本地信任被认成 admin(user1)，导致新建/迁移的
     * 私有工作流归 user1，而画布以 aid_{aid} 身份查不到（WORKFLOW_NOT_FOUND）。
     * 这里取 photo_engine_user 的 per-user token 注入 Authorization，使服务端
     * 调用与画布同身份；token 鉴权优先于回环信任。失效则经回环 admin 重签回写。
     * @return string Bearer token（不含前缀）；无法取得时返回空串（调用方退回原行为）
     */
    public static function engineToken($aid, $bid = 0)
    {
        $aid = intval($aid);
        $bid = intval($bid);
        // 商户级引擎账号：bid>0 独立账号（素材/聊天/工作流天然隔离）；bid=0 平台账号（兼容存量）
        $row = Db::name('photo_engine_user')->where('aid', $aid)->where('bid', $bid)->where('status', 1)->find();
        $token = $row ? trim((string)$row['token']) : '';
        $base = self::getStudioApiBase($aid);
        if ($base === '') return $token;
        $loop = preg_replace('#^https?://[^/:]+#', 'http://127.0.0.1', $base);
        // 校验现有 token：回环 + Host=ai.eivie.cn 强制走 token 鉴权（绕开本机信任）
        if ($token !== '') {
            $ch = curl_init($loop . '/trpc/threads.list');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}',
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Host: ai.eivie.cn',
                    'Authorization: Bearer ' . $token],
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8,
            ]);
            curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code !== 401) return $token; // 429/5xx/网络失败视为仍有效，避免雪崩重签
        }
        // 失效或缺失：经回环 admin 重签（users.resetToken 复用既有用户，create 兜底）
        // bid=0 保持 aid_{aid}（存量兼容）；bid>0 用 aid_{aid}_bid_{bid}
        $username = $bid > 0 ? 'aid_' . $aid . '_bid_' . $bid : 'aid_' . $aid;
        $call = function ($method, $input) use ($loop) {
            $ch = curl_init($loop . '/trpc/' . $method);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($input, JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 15,
            ]);
            $raw = curl_exec($ch); curl_close($ch);
            return $raw ? json_decode($raw, true) : null;
        };
        $resp = $call('users.resetToken', ['username' => $username]);
        $new = isset($resp['result']['data']['token']) ? $resp['result']['data']['token'] : '';
        if ($new === '') {
            $resp = $call('users.create', ['username' => $username, 'role' => 'user']);
            $new = isset($resp['result']['data']['token']) ? $resp['result']['data']['token'] : '';
        }
        if ($new === '') return $token;
        $uid = isset($resp['result']['data']['user_id']) ? $resp['result']['data']['user_id'] : $username;
        $now = time();
        if ($row) {
            Db::name('photo_engine_user')->where('aid', $aid)->where('bid', $bid)->update(
                ['token' => $new, 'engine_user_id' => $uid, 'updated_at' => $now]);
        } else {
            Db::name('photo_engine_user')->insert(
                ['aid' => $aid, 'bid' => $bid, 'username' => $username, 'engine_user_id' => $uid,
                 'token' => $new, 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        return $new;
    }

    /**
     * 当前会话的商户上下文 bid（C端会员归平台，bid 由入口 URL/会话决定；管理员取 ADMIN_BID）
     * @return int bid（0=平台）
     */
    public static function currentBid($aid = 0)
    {
        if (session('?ADMIN_LOGIN')) return intval(session('ADMIN_BID'));
        $aid = intval($aid) > 0 ? intval($aid) : intval(input('param.aid/d', 1));
        $sid = \think\facade\Session::getId();
        $valid = function ($b) use ($aid) {
            return $b > 0 && Db::name('business')->where('id', $b)->where('aid', $aid)->find();
        };
        $b = intval(cache($sid . '_bid'));
        if ($valid($b)) return $b;
        $b = intval(input('param.bid/d', 0));
        if ($valid($b)) { cache($sid . '_bid', $b, 7 * 86400); return $b; }
        return 0;
    }

    /**
     * 读取 photo 模块配置（ddwx_photo_set）
     * @param int $aid
     * @return array|null
     */
    public static function getConfig($aid)
    {
        $aid = intval($aid);
        if (isset(self::$configCache[$aid])) return self::$configCache[$aid];
        $row = Db::name('photo_set')->where('aid', $aid)->find();
        self::$configCache[$aid] = $row ?: null;
        return self::$configCache[$aid];
    }

    /**
     * 生成模块是否可用
     * @param int $aid
     * @return array ['status'=>bool,'msg'=>'']
     */
    public static function checkEnabled($aid)
    {
        if (!getcustom('photo_module')) {
            return ['status' => false, 'msg' => 'AI照相馆功能未开启'];
        }
        $cfg = self::getConfig($aid);
        if (!$cfg || $cfg['status'] != 1 || !$cfg['nodetool_url']) {
            return ['status' => false, 'msg' => 'AI照相馆未配置'];
        }
        return ['status' => true, 'msg' => ''];
    }

    /**
     * 执行 workflow（同步阻塞，超时由 photo_set.timeout_s 控制）
     * @param int    $aid
     * @param string $workflowId NodeTool workflow ID
     * @param array  $params     入参（键=Input节点name，如 photo/prompt/spec/bg_color）
     * @return array ['status'=>bool(生成成功),'job_id','outputs','error','msg']
     */
    public static function runWorkflow($aid, $workflowId, $params)
    {
        $cfg = self::getConfig($aid);
        if (!$cfg || !$cfg['nodetool_url']) {
            return ['status' => false, 'error' => 'config', 'msg' => 'AI照相馆引擎未配置', 'outputs' => null, 'job_id' => ''];
        }
        // 基址优先部署覆盖常量（回环），与 studioRequest 一致，避免内网IP不在信任网段致401
        $base = self::getStudioApiBase($aid);
        if ($base === '') $base = rtrim($cfg['nodetool_url'], '/');
        $url  = $base . '/api/workflows/' . rawurlencode($workflowId) . '/run';
        $timeout = max(30, intval($cfg['timeout_s'] ? $cfg['timeout_s'] : 180));

        $headers = ['Content-Type: application/json'];
        // 引擎回环信任绕过优先于token：Host须为非本机域名，才走token鉴权认per-user身份
        $headers[] = 'Host: ai.eivie.cn';
        // 身份统一：per-user token（与画布同身份），兜底配置 token
        $etok = self::engineToken($aid);
        if ($etok !== '') {
            $headers[] = 'Authorization: Bearer ' . $etok;
        } elseif (!empty($cfg['nodetool_token'])) {
            $headers[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        }
        $body = json_encode(['params' => $params], JSON_UNESCAPED_UNICODE);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $raw  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => false, 'error' => 'network', 'msg' => '引擎连接失败:' . $err, 'outputs' => null, 'job_id' => ''];
        }
        $data = json_decode($raw, true);
        if ($code != 200 || !is_array($data)) {
            return ['status' => false, 'error' => 'http' . $code, 'msg' => '引擎响应异常(HTTP ' . $code . ')', 'outputs' => null, 'job_id' => ''];
        }
        $jobId = isset($data['job_id']) ? $data['job_id'] : '';
        if (isset($data['status']) && $data['status'] === 'completed' && isset($data['outputs']) && is_array($data['outputs'])) {
            return ['status' => true, 'error' => null, 'msg' => '', 'outputs' => $data['outputs'], 'job_id' => $jobId];
        }
        $errmsg = '';
        if (isset($data['error'])) {
            $errmsg = is_array($data['error']) ? json_encode($data['error'], JSON_UNESCAPED_UNICODE) : (string)$data['error'];
        }
        if ($errmsg === '' && isset($data['message'])) $errmsg = (string)$data['message'];
        if ($errmsg === '') $errmsg = '生成失败(status=' . (isset($data['status']) ? $data['status'] : 'unknown') . ')';
        return ['status' => false, 'error' => 'workflow', 'msg' => mb_substr($errmsg, 0, 480), 'outputs' => null, 'job_id' => $jobId];
    }

    /**
     * 判断一次生成失败是否值得自动重试（纯函数，可单测，无副作用）
     * ----------------------------------------------------------------------
     * 设计红线（风险优先，宁可少重试也不白花钱）：
     *   1. 成功结果 / 非数组 / 慢失败一律不重试。慢失败不重试是因为生成是同步长调用，
     *      再跑一次会把单次 webhook 逼近 fpm request_terminate_timeout=600s 被硬杀，
     *      反而丢掉订单终态；240s 阈值下最坏 240+300=540s，仍在安全区。
     *   2. 欠费 / 配额 / 参数 / 鉴权等确定性错误一律不重试（重试不会产生不同结果）。
     *   3. 只认网络抖动、网关 5xx/429、以及引擎侧明确的偶发/算法/内部错误关键词；
     *      拿不准的未知错误走 fail-closed，不重试。
     *
     * @param array|mixed $result     runWorkflow 返回值
     * @param float       $elapsed    本次引擎调用耗时（秒）
     * @param int         $maxElapsed 允许重试的首次耗时上限（秒，默认 240）
     * @return bool
     */
    public static function isRetryableGenError($result, $elapsed, $maxElapsed = 240)
    {
        if (!is_array($result) || !empty($result['status'])) return false;
        if (!is_numeric($elapsed) || $elapsed < 0 || $elapsed > $maxElapsed) return false;

        $error = isset($result['error']) ? strtolower((string)$result['error']) : '';
        $msg   = isset($result['msg']) ? strtolower((string)$result['msg']) : '';

        // 1) 确定性错误优先否决（顺序在放行规则之前，避免被 AlgoError 等关键词误放行）
        $denyWords = [
            'arrearage', 'overdue-payment', '欠费', '余额不足', 'insufficient',
            'quota', '配额', 'invalidparameter', '参数错误', 'invalidapikey',
            'unauthorized', 'forbidden', 'permission', 'not allowed',
            'modelnotfound', '模型不存在', '签名', '401', '403',
        ];
        foreach ($denyWords as $w) {
            if (strpos($msg, $w) !== false) return false;
        }

        // 2) 网络抖动 / 网关临时不可用
        if ($error === 'network') return true;
        if (preg_match('/^http(429|500|502|503|504)$/', $error)) return true;

        // 3) 引擎任务失败：只认偶发类关键词（线上真实样本：
        //    Node "n_gen" failed: yiwei-providers：视频生成任务失败 AlgoError Traceback ...）
        if ($error !== 'workflow') return false;
        $retryWords = [
            'algoerror', 'algo', 'algorithm', 'internalerror', 'internal error', '内部错误',
            'timed out', 'timeout', '超时', 'temporarily', 'temporary',
            'serviceunavailable', '服务不可用', 'try again', '请稍后重试',
            '任务失败', '生成任务失败', '插帧', 'traceback', 'failed to', 'servererror',
        ];
        foreach ($retryWords as $w) {
            if (strpos($msg, $w) !== false) return true;
        }
        return false; // 未知错误 fail-closed
    }

    /**
     * 从 outputs 提取第一张成品图
     * @param array $outputs run 响应 outputs（键=Output节点name）
     * @return array|null ['data'=>纯base64,'mime','width','height'] 或 null
     */
    public static function extractFirstImage($outputs)
    {
        if (!is_array($outputs)) return null;
        foreach ($outputs as $key => $list) {
            if (!is_array($list)) continue;
            foreach ($list as $item) {
                if (is_array($item) && isset($item['type']) && $item['type'] === 'image'
                    && !empty($item['data'])) {
                    return [
                        'data'   => $item['data'],
                        'mime'   => isset($item['mimeType']) ? $item['mimeType'] : 'image/jpeg',
                        'width'  => isset($item['width']) ? intval($item['width']) : 0,
                        'height' => isset($item['height']) ? intval($item['height']) : 0,
                    ];
                }
            }
        }
        return null;
    }

    /**
     * 提取工作流输出中的首个视频（视频管线骨架）
     * 兼容两种输出形态：
     *   1) 标准结构：type==='video' + base64 data（与 image 同构）
     *   2) 字符串：引擎直接返回可访问的 http(s) URL
     * @return array|null {mode:'b64'|'url', data, url, mime}
     */
    public static function extractFirstVideo($outputs)
    {
        if (!is_array($outputs)) return null;
        foreach ($outputs as $key => $list) {
            // 引擎输出层可能是字符串 URL 列表
            if (is_string($list) && preg_match('#^https?://#i', $list)) {
                return ['mode' => 'url', 'url' => $list, 'mime' => 'video/mp4'];
            }
            if (!is_array($list)) continue;
            foreach ($list as $item) {
                if (is_string($item) && preg_match('#^https?://#i', $item)) {
                    return ['mode' => 'url', 'url' => $item, 'mime' => 'video/mp4'];
                }
                if (is_array($item) && isset($item['type']) && $item['type'] === 'video') {
                    if (!empty($item['data'])) {
                        return [
                            'mode' => 'b64',
                            'data' => $item['data'],
                            'mime' => isset($item['mimeType']) ? $item['mimeType'] : 'video/mp4',
                        ];
                    }
                    if (!empty($item['url']) && preg_match('#^https?://#i', $item['url'])) {
                        return ['mode' => 'url', 'url' => $item['url'], 'mime' => 'video/mp4'];
                    }
                }
            }
        }
        return null;
    }

    /**
     * 成品视频落盘到 upload/{aid}/photo/video/（视频管线骨架）
     * @param int    $aid
     * @param array  $video extractFirstVideo 的返回值
     * @return string|false 成功返回本站相对路径
     */
    public static function saveOutputVideo($aid, $video)
    {
        if (!is_array($video)) return false;
        $dir = 'upload/' . intval($aid) . '/photo/video/' . date('Ym');
        $path = ROOT_PATH . $dir;
        if (!is_dir($path)) mk_dir($path);
        $file = date('d_His') . rand(100000, 999999) . '.mp4';

        if ($video['mode'] === 'b64') {
            $bin = base64_decode($video['data'], true);
            // mp4 魔数校验：偏移 4-8 处为 ftyp（防伪造非视频数据）
            if ($bin === false || strlen($bin) < 1024 || substr($bin, 4, 4) !== 'ftyp') return false;
            if (file_put_contents($path . '/' . $file, $bin) === false) return false;
        } elseif ($video['mode'] === 'url') {
            // 引擎返回远程 URL：服务器侧拉回本地（视频大，客户端代理下载不可靠）
            $bin = self::httpGet($video['url']);
            if ($bin === false || strlen($bin) < 1024 || substr($bin, 4, 4) !== 'ftyp') return false;
            if (file_put_contents($path . '/' . $file, $bin) === false) return false;
        } else {
            return false;
        }
        return $dir . '/' . $file;
    }

    /**
     * P1 对账：按工作流+时间窗找最近 job（webhook 进程被 FPM 超时杀死后的恢复入口）
     * @return array|null job 行（id/status/started_at/completed_at/error_message）
     */
    public static function findRecentJob($aid, $workflowId, $sinceTs)
    {
        $tok = Db::name('photo_engine_user')->where('aid', intval($aid))->value('token');
        if (!$tok) return null;
        $input = json_encode(['workflow_id' => $workflowId, 'limit' => 10, 'include_outputs' => false]);
        $ch = curl_init('http://127.0.0.1:17777/trpc/jobs.list?input=' . urlencode($input));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok, 'Accept: application/json']]);
        $raw = curl_exec($ch); curl_close($ch);
        $d = $raw ? json_decode($raw, true) : null;
        $jobs = isset($d['result']['data']['jobs']) ? $d['result']['data']['jobs'] : [];
        $sinceIso = gmdate('Y-m-d\TH:i:s', intval($sinceTs) - 120) . 'Z';
        foreach ($jobs as $j) {
            $t = isset($j['started_at']) && $j['started_at'] ? (string)$j['started_at']
                : (isset($j['finished_at']) && $j['finished_at'] ? (string)$j['finished_at'] : '');
            if ($t !== '' && strcmp($t, $sinceIso) >= 0) return $j;
        }
        return null;
    }

    /**
     * P1 对账：取 job 详情（含 outputs）
     */
    public static function getJob($aid, $jobId)
    {
        $tok = Db::name('photo_engine_user')->where('aid', intval($aid))->value('token');
        if (!$tok) return null;
        $input = json_encode(['id' => $jobId]);
        $ch = curl_init('http://127.0.0.1:17777/trpc/jobs.get?input=' . urlencode($input));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok, 'Accept: application/json']]);
        $raw = curl_exec($ch); curl_close($ch);
        $d = $raw ? json_decode($raw, true) : null;
        return isset($d['result']['data']) ? $d['result']['data'] : null;
    }

    /**
     * P1 对账：引擎资产字节下载（asset:// 或 /api/storage/ 引用）
     * @return string|false 二进制
     */
    public static function fetchAssetBytes($aid, $ref)
    {
        $ref = trim((string)$ref);
        if ($ref === '') return false;
        if (strpos($ref, 'asset://') === 0) $ref = substr($ref, 8);
        if (strpos($ref, '/api/storage/') === 0) $ref = substr($ref, strlen('/api/storage/'));
        if ($ref === '' || strpos($ref, '..') !== false) return false;
        $tok = Db::name('photo_engine_user')->where('aid', intval($aid))->value('token');
        if (!$tok) return false;
        $ch = curl_init('http://127.0.0.1:17777/api/storage/' . rawurlencode($ref));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
        $bin = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code != 200 || $bin === false || strlen($bin) < 64) return false;
        return $bin;
    }

    /**
     * 简易 HTTP GET（引擎 URL 拉视频用，走 engine 侧网络）
     */
    private static function httpGet($url, $timeout = 120)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code >= 200 && $code < 300 && $body !== false) ? $body : false;
    }

    /**
     * 成品 base64 落盘到 upload/{aid}/photo/
     * @param int    $aid
     * @param string $base64    纯 base64（不含 data: 前缀）
     * @param string $mime      image/jpeg 等
     * @return string|false 成功返回本站相对路径 upload/{aid}/photo/xxx.jpg
     */
    public static function saveOutputImage($aid, $base64, $mime)
    {
        $map = [
            'image/jpeg' => 'jpg', 'image/jpg' => 'jpg', 'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $ext = isset($map[$mime]) ? $map[$mime] : 'jpg';
        $bin = base64_decode($base64, true);
        if ($bin === false || strlen($bin) < 64) return false;
        // 魔数校验（防伪造非图像数据）
        $head = substr($bin, 0, 4);
        $ok = ($ext == 'jpg' && substr($head, 0, 2) === "\xFF\xD8")
           || ($ext == 'png' && $head === "\x89PNG")
           || ($ext == 'webp' && substr($bin, 0, 4) === 'RIFF');
        if (!$ok) $ext = (substr($head, 0, 2) === "\xFF\xD8") ? 'jpg' : ((substr($bin, 0, 4) === 'RIFF') ? 'webp' : $ext);
        if (substr($head, 0, 2) === "\xFF\xD8") $ext = 'jpg';
        elseif ($head === "\x89PNG") $ext = 'png';
        elseif (substr($bin, 0, 4) === 'RIFF') $ext = 'webp';
        else return false; // 非图像字节拒绝落盘

        $dir = 'upload/' . intval($aid) . '/photo/' . date('Ym');
        $path = ROOT_PATH . $dir;
        if (!is_dir($path)) mk_dir($path);
        $file = date('d_His') . rand(100000, 999999) . '.' . $ext;
        if (file_put_contents($path . '/' . $file, $bin) === false) return false;
        return $dir . '/' . $file;
    }

    /**
     * 用户人像图（相对路径/本站URL/远程URL）读取为纯 base64
     * 相对路径与本站URL直接读本地文件；远程URL才走 Pic::tolocal 拉回
     * @param int    $aid
     * @param string $imageUrl 本站相对路径（/upload/... 或 upload/...）或完整URL
     * @return string|false 纯 base64（不含前缀），失败 false
     */
    public static function imageToBase64($aid, $imageUrl)
    {
        // 兼容历史订单中被全局过滤器转义的 &amp;
        $imageUrl = trim(html_entity_decode($imageUrl, ENT_QUOTES, 'UTF-8'));
        if ($imageUrl === '') return false;
        $preUrl = rtrim(PRE_URL, '/');

        $file = '';
        if (!preg_match('/^https?:\/\//i', $imageUrl)) {
            // 相对路径（兼容带/不带前导斜杠）
            $file = ROOT_PATH . ltrim($imageUrl, '/');
        } elseif (strpos($imageUrl, $preUrl . '/index.php?s=/ApiPhotoWebhook/photoUrl') === 0) {
            // P1 私有照片签名URL：验签后本地直读，避免服务器公网回环
            $q = [];
            parse_str((string)parse_url($imageUrl, PHP_URL_QUERY), $q);
            $p = isset($q['p']) ? (string)$q['p'] : '';
            $mid = intval(isset($q['mid']) ? $q['mid'] : 0);
            $exp = intval(isset($q['exp']) ? $q['exp'] : 0);
            $sign = isset($q['sign']) ? (string)$q['sign'] : '';
            $cfg = self::getConfig($aid);
            $secret = $cfg ? (string)$cfg['webhook_secret'] : '';
            if ($p === '' || strpos($p, 'upload/ot_private/') !== 0 || strpos($p, '..') !== false
                || $secret === '' || $exp < time()
                || !hash_equals(md5($p . '|' . $mid . '|' . $exp . '|' . $secret), $sign)) {
                return false;
            }
            $file = ROOT_PATH . ltrim($p, '/');
        } elseif (strpos($imageUrl, $preUrl) === 0) {
            // 本站完整URL
            $file = ROOT_PATH . ltrim(substr($imageUrl, strlen($preUrl)), '/');
        } else {
            // 远程URL：Pic::tolocal 拉回本地（返回 PRE_URL 开头的本站URL）
            $localUrl = \app\common\Pic::tolocal($imageUrl, $aid);
            if (!$localUrl) return false;
            if (strpos($localUrl, $preUrl) === 0) {
                $file = ROOT_PATH . ltrim(substr($localUrl, strlen($preUrl)), '/');
            } else {
                $file = ROOT_PATH . ltrim($localUrl, '/');
            }
        }
        if ($file === '' || !is_file($file) || filesize($file) == 0) return false;
        // 10MB 上限（引擎与百炼单图限制）
        if (filesize($file) > 10 * 1024 * 1024) return false;
        // 魔数校验：仅接受 PNG/JPEG/WebP
        $head = @file_get_contents($file, false, null, 0, 12);
        if ($head === false) return false;
        $isPng  = substr($head, 0, 4) === "\x89PNG";
        $isJpg  = substr($head, 0, 2) === "\xFF\xD8";
        $isWebp = substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP';
        if (!$isPng && !$isJpg && !$isWebp) return false;
        $bin = @file_get_contents($file);
        if ($bin === false) return false;
        return base64_encode($bin);
    }

    /**
     * 异步触发签名（HMAC-SHA256）
     * @param string $secret  photo_set.webhook_secret
     * @param int    $aid
     * @param int    $orderId photo_order.id
     * @param int    $ts      秒级时间戳（±300s 有效）
     * @return string hex 签名
     */
    public static function sign($secret, $aid, $orderId, $ts)
    {
        return hash_hmac('sha256', intval($aid) . '|' . intval($orderId) . '|' . intval($ts), $secret);
    }

    /**
     * 常数时间比较验签（时间窗 ±300s）
     * @return bool
     */
    public static function verifySign($secret, $aid, $orderId, $ts, $sign)
    {
        if (!$secret || !$sign) return false;
        if (abs(time() - intval($ts)) > 300) return false;
        $expect = self::sign($secret, $aid, $orderId, $ts);
        return hash_equals($expect, (string)$sign);
    }

    /**
     * 非阻塞异步触发生成（fsockopen 写完即断，服务端继续执行）
     * 与 app/common.php 请求风格一致；ssl 站点自动走 ssl://
     * @param int    $aid
     * @param int    $orderId
     * @return bool 是否成功发出（不代表执行结果）
     */
    public static function asyncTrigger($aid, $orderId)
    {
        $aid = intval($aid); $orderId = intval($orderId);
        $cfg = self::getConfig($aid);
        if (!$cfg || !$cfg['webhook_secret']) return false;
        $ts = time();
        $sign = self::sign($cfg['webhook_secret'], $aid, $orderId, $ts);

        $url = PRE_URL . '/index.php?s=/ApiPhotoWebhook/execute';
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
            writeLog('photo asyncTrigger fail: ' . $errstr . ' (order ' . $orderId . ')', 'photo');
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

    // ================================================================
    // 工作流画布（中台「创作→工作流」管理页专用，只增不改）
    // ---------------------------------------------------------------
    // 画布路由事实（2026-11-12 线上 bundle 实证，禁止凭猜测拼接）：
    //   /app/web/dist/assets/index-ikgQe5XV.js 路由 "editor/:workflow"
    //   CommandPalette / PanelBottom / WorkflowDeleteDialog 等均 navigate(`/editor/${id}`)
    //   裸 /editor 为无参新建入口；中台采用「先 POST 创建空白 workflow → 再打开 /editor/{id}」
    //   以保证新标签页目标地址确定、且工作流立即出现在管理列表中。
    // 安全：画布基址只来自服务端配置，绝不接受前端传入；工作流 ID 必须 32 位 hex，
    //   防止开放重定向 / SSRF / 路径穿越。NodeTool 为 local 模式共享引擎池（无多租户），
    //   公网仅经 lp.eivie.cn 单一域名反代（宪法 24-5），11.76:17778 只放内网。
    // ================================================================

    /**
     * 画布（Studio Web UI）对外基址（浏览器侧使用）
     * 优先级：常量 PHOTO_NODETOOL_STUDIO_URL > 类常量 STUDIO_PUBLIC_URL（lp.eivie.cn）
     *         > ddwx_photo_set.nodetool_url（公网映射停用时的内网兜底）
     * @return string 归一化基址；配置缺失/非法时返回空串（fail-closed）
     */
    public static function getStudioBase($aid)
    {
        $raw = '';
        if (defined('PHOTO_NODETOOL_STUDIO_URL')) {
            $raw = trim((string)constant('PHOTO_NODETOOL_STUDIO_URL'));
        }
        if ($raw === '' && self::STUDIO_PUBLIC_URL !== '') $raw = self::STUDIO_PUBLIC_URL;
        if ($raw === '') {
            $cfg = self::getConfig($aid);
            $raw = $cfg ? trim((string)$cfg['nodetool_url']) : '';
        }
        if ($raw === '') return '';
        $p = parse_url($raw);
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) return '';
        $scheme = strtolower($p['scheme']);
        // 仅允许 http/https，杜绝 javascript:/file:/data: 等伪协议
        if ($scheme !== 'http' && $scheme !== 'https') return '';
        $base = $scheme . '://' . $p['host'];
        if (!empty($p['port'])) $base .= ':' . intval($p['port']);
        $path = isset($p['path']) ? rtrim($p['path'], '/') : '';
        $path = preg_replace('#/api$#i', '', $path); // 兼容配置为 .../api 的旧写法
        if ($path !== '' && $path !== '/') $base .= $path;
        return $base;
    }

    /**
     * 引擎侧 HTTP 调用基址（服务端使用，恒走内网）
     * 公网映射只服务浏览器画布；列表/新建/健康检查及生成链路仍从
     * ddwx_photo_set.nodetool_url 取内网地址，避免本机经公网域名回流。
     * 可用常量 PHOTO_NODETOOL_ENGINE_URL 覆盖。
     * @return string 归一化基址；配置缺失返回空串（fail-closed）
     */
    public static function getStudioApiBase($aid)
    {
        $raw = '';
        if (defined('PHOTO_NODETOOL_ENGINE_URL')) {
            $raw = trim((string)constant('PHOTO_NODETOOL_ENGINE_URL'));
        }
        if ($raw === '') {
            $cfg = self::getConfig($aid);
            $raw = $cfg ? trim((string)$cfg['nodetool_url']) : '';
        }
        if ($raw === '') return '';
        $raw = rtrim($raw, '/');
        return rtrim(preg_replace('#/api$#i', '', $raw), '/'); // 兼容配置为 .../api 的旧写法
    }

    /**
     * 画布编辑地址 /editor/{id}；ID 非法或配置缺失返回空串
     */
    public static function canvasUrl($aid, $workflowId)
    {
        $base = self::getStudioBase($aid);
        if ($base === '') return '';
        $id = (string)$workflowId;
        if (!preg_match('/^[a-f0-9]{32}$/i', $id)) return '';
        return $base . '/editor/' . $id;
    }

    /**
     * 画布新建入口（备用兜底：引擎创建接口不可用时可让用户手工新建）
     */
    public static function newCanvasUrl($aid)
    {
        $base = self::getStudioBase($aid);
        return $base === '' ? '' : $base . '/editor';
    }
    
    /**
     * 聊天工作台直达入口（/chat 无参：前端无条件 handleViewChange("chats") 切到聊天视图，
     * 等同左侧「创作>聊天」导航项；URL 落在 /workspace 壳层但展示的是聊天工作台）
     */
    public static function chatUrl($aid)
    {
        $base = self::getStudioBase($aid);
        return $base === '' ? '' : $base . '/chat';
    }

    /**
     * Studio 引擎请求是否值得重试一次（纯函数，fail-closed）
     * ------------------------------------------------------------
     * 背景：NodeTool 画布 SPA 并发拉 200+ JS chunk 会触发引擎应用层限流，
     *   紧随的后台工作流列表请求得到 HTTP 429。该限流是短时抖动，重试一次即可恢复。
     * 红线：
     *   1) 仅放行幂等 GET；POST /api/workflows 重试会重复创建空白工作流（孤儿数据）；
     *   2) 仅放行 429 / 5xx / 网络层失败；401·403·404 等确定性错误不重试；
     *   3) 其余未知状态一律不重试，避免放大引擎压力。
     * @param string $method   HTTP 方法
     * @param int    $httpCode CURLINFO_HTTP_CODE（网络层失败时为 0）
     * @param string $curlErr  curl_error（仅网络层失败时非空）
     * @return bool
     */
    public static function isRetryableStudioError($method, $httpCode, $curlErr = '')
    {
        if (strtoupper((string)$method) !== 'GET') return false;
        $code = intval($httpCode);
        if ($code === 429) return true;
        if ($code >= 500 && $code <= 599) return true;
        // 读取超时（/api/workflows 响应约 24MB，引擎负载高时传输慢）重试只会放大
        // 引擎压力与总耗时，直接失败交由上层提示；连接类抖动才重试。
        if ($code === 0 && stripos((string)$curlErr, 'timed out') !== false) return false;
        if ($code === 0 && trim((string)$curlErr) !== '') return true;
        return false;
    }

    /**
     * 引擎侧 HTTP 请求（列表 / 创建 / 健康探测共用，走内网基址）
     * ------------------------------------------------------------
     * 429/5xx 短时抖动由 getcustom('photo_studio_retry') 灰度开关控制，
     * 仅 GET 最多 3 次尝试（重试 2 次，递增退避 1s / 3s）；
     * 删除该 flag 即严格回到单次请求旧路径。
     * @return array ['status'=>bool,'msg','data','http','attempts'=>int]
     */
    private static function studioRequest($aid, $method, $path, $body = null, $timeout = 8)
    {
        $base = self::getStudioApiBase($aid);
        if ($base === '') {
            return ['status' => false, 'msg' => 'NodeTool 引擎地址未配置，请先在系统设置中填写', 'data' => null, 'http' => 0, 'attempts' => 0];
        }
        $cfg = self::getConfig($aid);
        $headers = ['Accept: application/json'];
        if ($body !== null) $headers[] = 'Content-Type: application/json';
        // 引擎回环信任绕过优先于token：Host须为非本机域名，才走token鉴权认per-user身份
        $headers[] = 'Host: ai.eivie.cn';
        // 身份统一：优先 per-user token（与画布 aid_{aid} 同身份），兜底配置 token
        $etok = self::engineToken($aid);
        if ($etok !== '') {
            $headers[] = 'Authorization: Bearer ' . $etok;
        } elseif ($cfg && !empty($cfg['nodetool_token'])) {
            $headers[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        }
        // 实测：连续打开画布 SPA 后引擎限流可持续 5s 以上，700ms 单次重试不足，
        // 故最多 3 次尝试（重试 2 次），退避递增 1s / 3s，总退避 4s 且不放大压力。
        $maxAttempts = (strtoupper($method) === 'GET' && \getcustom('photo_studio_retry')) ? 3 : 1;
        $attempt = 0;
        while (true) {
            $attempt++;
            $ch = curl_init($base . $path);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_HTTPHEADER     => $headers,
            ];
            if (strtoupper($method) === 'POST') {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
            }
            curl_setopt_array($ch, $opts);
            $raw  = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                $r = ['status' => false, 'msg' => '引擎连接失败：' . $err . '（请检查内网引擎地址与引擎状态）', 'data' => null, 'http' => 0];
            } elseif ($code < 200 || $code >= 300) {
                $r = ['status' => false, 'msg' => '引擎响应异常(HTTP ' . $code . ')', 'data' => null, 'http' => $code];
            } else {
                $r = ['status' => true, 'msg' => '', 'data' => json_decode($raw, true), 'http' => $code];
            }
            if ($r['status'] || $attempt >= $maxAttempts
                || !self::isRetryableStudioError($method, $code, ($raw === false ? $err : ''))) {
                $r['attempts'] = $attempt;
                return $r;
            }
            // 递增退避：第 1 次失败等 1s，第 2 次失败等 3s；429 为快速返回，
            // 总成本主要是退避，不会把请求堆到引擎上。
            usleep($attempt === 1 ? 1000000 : 3000000);
        }
    }

    /**
     * 拉取引擎侧 workflow 列表
     */
    public static function listWorkflows($aid)
    {
        // /api/workflows 返回全部 workflow 的完整 graph（线上实测约 24MB），
        // 引擎负载高时 10s 读取超时；放宽到 30s（正常单次仅 0.16s）。
        $r = self::studioRequest($aid, 'GET', '/api/workflows', null, 30);
        if (!$r['status']) return $r;
        $rows = (is_array($r['data']) && isset($r['data']['workflows']) && is_array($r['data']['workflows']))
            ? $r['data']['workflows'] : [];
        return ['status' => true, 'msg' => '', 'data' => $rows, 'http' => 200];
    }

    /**
     * 聚合引擎侧全部工作流的 tags 标签（创作分类「从 NodeTool 同步」数据源，只读）
     * 2026-11-27 线上实证：/api/workflows 每条 workflow 携带 tags 数组
     * （68 工作流 / 15 带标签 / 去重 28 个标签）。
     * @return array ['status'=>bool,'msg','data'=>[tag名=>工作流数]]（引擎不可用时 data=[]）
     */
    public static function collectWorkflowTags($aid)
    {
        $r = self::listWorkflows($aid);
        if (!$r['status']) {
            return ['status' => false, 'msg' => $r['msg'], 'data' => [], 'http' => isset($r['http']) ? $r['http'] : 0];
        }
        $map = [];
        foreach ($r['data'] as $w) {
            if (!is_array($w) || empty($w['tags']) || !is_array($w['tags'])) continue;
            foreach ($w['tags'] as $t) {
                $t = trim((string)$t);
                // 过滤空标签与超长脏数据（tag 原名存入分类表 tag 字段，上限 64）
                if ($t === '' || mb_strlen($t) > 64) continue;
                $map[$t] = isset($map[$t]) ? $map[$t] + 1 : 1;
            }
        }
        return ['status' => true, 'msg' => '', 'data' => $map, 'http' => 200];
    }

    /**
     * 创建空白 workflow（新建工作流按钮的服务端动作）
     * @return array ['status'=>bool,'msg','data'=>['id','name'],'http']
     */
    public static function createWorkflow($aid, $name)
    {
        $name = trim((string)$name);
        if (mb_strlen($name) > 60) $name = mb_substr($name, 0, 60);
        if ($name === '') $name = '新工作流 ' . date('Ymd-His');
        $body = [
            'name'        => $name,
            'access'      => 'private',
            'description' => '',
            'tags'        => [],
            'graph'       => ['nodes' => [], 'edges' => []],
        ];
        $r = self::studioRequest($aid, 'POST', '/api/workflows', $body, 15);
        if (!$r['status']) return $r;
        $id = (is_array($r['data']) && isset($r['data']['id'])) ? (string)$r['data']['id'] : '';
        if (!preg_match('/^[a-f0-9]{32}$/i', $id)) {
            return ['status' => false, 'msg' => '引擎返回的工作流 ID 不合法，已中止打开画布', 'data' => null, 'http' => 200];
        }
        return ['status' => true, 'msg' => '', 'data' => ['id' => $id, 'name' => $name], 'http' => 200];
    }

    /**
     * 画布服务健康探测（页面加载时给出可达性警示，不阻断页面）
     */
    public static function pingStudio($aid)
    {
        $r = self::studioRequest($aid, 'GET', '/health', null, 3);
        return (bool)$r['status'];
    }

    /**
     * 引擎不可用原因码：ok / unreachable / balance / failure_rate
     * 供下单接口区分文案与日志，避免"服务维护"一句话盖住所有故障。
     */
    public static function engineHealth($aid, $ttl = 60)
    {
        $aid = intval($aid);
        $key = 'photo_engine_health_' . $aid;
        try {
            $cached = cache($key);
            if (is_array($cached) && !empty($cached['expire_at']) && $cached['expire_at'] > time()) return $cached;
        } catch (\Throwable $e) {
        }

        $detail = ['ok' => true, 'reason' => 'ok', 'msg' => '', 'rate' => 0.0, 'total' => 0, 'fail' => 0, 'expire_at' => time() + $ttl];

        // 1) 存活探测：/health 3s
        if (!self::pingStudio($aid)) {
            $detail = ['ok' => false, 'reason' => 'unreachable', 'msg' => 'AI 生成服务正在维护，请稍后再试（本次未扣费）',
                       'rate' => 0.0, 'total' => 0, 'fail' => 0, 'expire_at' => time() + $ttl];
        } else {
            // 2) 近 10 分钟失败率熔断：ping 得通但批量失败（如点数耗尽）同样要挡在收费之前
            $stat = self::engineFailureRate($aid);
            $judge = self::judgeFailureRate($stat['total'], $stat['fail'], $stat['balance_fail']);
            if ($judge !== 'ok') {
                $detail = [
                    'ok'     => false,
                    'reason' => $judge,
                    'msg'    => $judge === 'balance'
                        ? 'AI 生成额度正在补充，请稍后再试（本次未扣费）'
                        : 'AI 生成服务繁忙，请稍后再试（本次未扣费）',
                    'rate'   => $stat['rate'], 'total' => $stat['total'], 'fail' => $stat['fail'],
                    'expire_at' => time() + 120, // 熔断状态缓存短一些，便于自动恢复
                ];
                \think\facade\Log::write('[photo] 引擎熔断触发 reason=' . $judge . ' total=' . $stat['total']
                    . ' fail=' . $stat['fail'] . ' balance_fail=' . $stat['balance_fail'], 'photo');
            }
        }
        try { cache($key, $detail, max(30, intval($ttl) + 30)); } catch (\Throwable $e) {
        }
        return $detail;
    }

    /** 兼容旧调用：只要布尔值 */
    public static function engineHealthy($aid, $ttl = 60)
    {
        $d = self::engineHealth($aid, $ttl);
        return !empty($d['ok']);
    }

    /**
     * 近 N 分钟生成失败率（数据源：photo_order 已结束单据）
     * 只统计已进入终态的单：3=成功 / 4=失败 / 5=已退款；失败以 error_msg 非空为准，
     * 避免把"用户主动退款"算成引擎故障。
     * @return array ['total','fail','rate','balance_fail']
     */
    public static function engineFailureRate($aid, $minutes = 10)
    {
        $aid = intval($aid);
        $since = time() - max(1, intval($minutes)) * 60;
        try {
            $rows = Db::name('photo_order')->where('aid', $aid)
                ->where('status', 'in', [3, 4, 5])
                ->where('finish_time', '>=', $since)
                ->field('status,error_msg')
                ->select()->toArray();
        } catch (\Throwable $e) {
            return ['total' => 0, 'fail' => 0, 'rate' => 0.0, 'balance_fail' => 0];
        }
        $total = count($rows);
        $fail = 0;
        $balanceFail = 0;
        foreach ($rows as $r) {
            $msg = trim((string)(isset($r['error_msg']) ? $r['error_msg'] : ''));
            if ($msg === '') continue; // 无错误信息视为正常结束（含用户主动退款）
            $fail++;
            if (stripos($msg, 'OT_BALANCE') !== false || mb_strpos($msg, '余额不足', 0, 'UTF-8') !== false) {
                $balanceFail++;
            }
        }
        $rate = $total > 0 ? round($fail / $total, 3) : 0.0;
        return ['total' => $total, 'fail' => $fail, 'rate' => $rate, 'balance_fail' => $balanceFail];
    }

    /**
     * 熔断判定（纯函数，便于单测）
     * 规则：
     *   a) 余额类失败 >= 3 单 → balance（点数耗尽是确定性故障，不等到样本够就拦）
     *   b) 样本 >= 6 且失败率 >= 0.6 → failure_rate
     *   c) 其余 → ok
     * @return string ok|balance|failure_rate
     */
    public static function judgeFailureRate($total, $fail, $balanceFail, $minSamples = 6, $rateThreshold = 0.6)
    {
        $total = intval($total);
        $fail = intval($fail);
        $balanceFail = intval($balanceFail);
        if ($balanceFail >= 3) return 'balance';
        if ($total >= $minSamples && $total > 0 && ($fail / $total) >= $rateThreshold) return 'failure_rate';
        return 'ok';
    }

    /**
     * 工作台「示例」工作流列表（Templates Gallery，引擎 /api/workflows/examples）
     */
    public static function listExamples($aid)
    {
        $r = self::studioRequest($aid, 'GET', '/api/workflows/examples', null, 30);
        if (!$r['status']) return $r;
        $rows = (is_array($r['data']) && isset($r['data']['workflows']) && is_array($r['data']['workflows']))
            ? $r['data']['workflows'] : [];
        return ['status' => true, 'msg' => '', 'data' => $rows, 'http' => 200];
    }

    /**
     * 将示例工作流导入为用户工作流（create + from_example_*），返回新 ID 供打开画布
     */
    public static function createFromExample($aid, $package, $exampleFile, $name)
    {
        $name = trim((string)$name);
        if (mb_strlen($name) > 60) $name = mb_substr($name, 0, 60);
        if ($name === '') $name = '示例工作流 ' . date('Ymd-His');
        $body = [
            'name' => $name, 'access' => 'private', 'description' => '', 'tags' => [],
            'graph' => ['nodes' => [], 'edges' => []],
            'from_example_package' => (string)$package,
            'from_example_name' => (string)$exampleFile,
        ];
        $r = self::studioRequest($aid, 'POST', '/api/workflows', $body, 20);
        if (!$r['status']) return $r;
        $id = (is_array($r['data']) && isset($r['data']['id'])) ? (string)$r['data']['id'] : '';
        if (!preg_match('/^[a-f0-9]{32}$/i', $id)) {
            return ['status' => false, 'msg' => '示例导入返回 ID 不合法', 'data' => null, 'http' => 200];
        }
        return ['status' => true, 'msg' => '', 'data' => ['id' => $id, 'name' => $name], 'http' => 200];
    }

    /**
     * 示例缩略图二进制读取（供同源代理）
     */
    public static function fetchExampleThumb($aid, $urlPath)
    {
        $base = self::getStudioApiBase($aid);
        if ($base === '' || strpos($urlPath, '/api/workflows/examples/thumbnails/') !== 0) return false;
        $cfg = self::getConfig($aid);
        $headers = ['Host: ai.eivie.cn'];
        $etok = self::engineToken($aid);
        if ($etok !== '') $headers[] = 'Authorization: Bearer ' . $etok;
        elseif ($cfg && !empty($cfg['nodetool_token'])) $headers[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        $ch = curl_init($base . $urlPath);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => $headers]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $mime = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($code != 200 || $raw === false) return false;
        return ['bin' => $raw, 'mime' => $mime ?: 'image/jpeg'];
    }

    // ================================================================
    // 工作台「示例」六类创作素材（应用/分镜/时间线/草图/3D模型/游戏）
    // ---------------------------------------------------------------
    // 数据源（2026-11-24 线上实证）：
    //   应用   REST  GET /api/applications/examples（36，thumbnailUrl）
    //   分镜   tRPC  GET /trpc/storyboards.examples（28，thumbnailUrl）
    //   时间线 tRPC  GET /trpc/timeline.examples（7，posterUri=package://）
    //   游戏   tRPC  GET /trpc/games.examples（8，posterUri=package://）
    //   草图   前端静态目录 installExampleSketch（14，SVG 图层 /examples/sketches/{slug}/{layer}.svg）
    //   3D模型 资产包 /api/assets/packages/nodetool-base/game-models/{pack}/catalog.json（6 包）
    // 查看路由（边缘 .231 已代理 studio/timeline/sketch/game/miniapp/models 到 .237:17777）：
    //   应用 install→workflows[0].workflowId→/miniapp/{id}
    //   分镜 install→id→/studio/storyboard/{id}
    //   时间线 install→id→/timeline/{id}
    //   游戏 只读 /game/example/{slug}
    //   草图 sketch.create+update→/sketch/{id}
    //   3D 上传 glb→/models（库页）
    // ================================================================

    /**
     * tRPC GET 查询（examples 只读，无需 input）
     * @return array|null result.data
     */
    public static function trpcQuery($aid, $procedure, $input = [])
    {
        $base = self::getStudioApiBase($aid);
        if ($base === '') return null;
        $url = $base . '/trpc/' . $procedure . '?input=' . urlencode(json_encode(['json' => $input], JSON_UNESCAPED_UNICODE));
        $cfg = self::getConfig($aid);
        $headers = ['Host: ai.eivie.cn', 'Accept: application/json'];
        $etok = self::engineToken($aid);
        if ($etok !== '') $headers[] = 'Authorization: Bearer ' . $etok;
        elseif ($cfg && !empty($cfg['nodetool_token'])) $headers[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => $headers]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code != 200 || $raw === false) return null;
        $d = json_decode($raw, true);
        return isset($d['result']['data']) ? $d['result']['data'] : null;
    }

    /**
     * tRPC POST mutation（install 示例）
     * @return array|null result.data
     */
    public static function trpcMutate($aid, $procedure, $input = [])
    {
        $base = self::getStudioApiBase($aid);
        if ($base === '') return null;
        $cfg = self::getConfig($aid);
        $headers = ['Host: ai.eivie.cn', 'Accept: application/json', 'Content-Type: application/json'];
        $etok = self::engineToken($aid);
        if ($etok !== '') $headers[] = 'Authorization: Bearer ' . $etok;
        elseif ($cfg && !empty($cfg['nodetool_token'])) $headers[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        $ch = curl_init($base . '/trpc/' . $procedure);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($input, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $headers,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code != 200 || $raw === false) return null;
        $d = json_decode($raw, true);
        return isset($d['result']['data']) ? $d['result']['data'] : null;
    }

    /**
     * 六类示例列表（统一返回轻量卡片字段）
     * @param string $type apps|storyboards|timelines|games|sketches|models3d
     * @return array ['status'=>bool,'msg','data'=>list]
     */
    public static function listGalleryExamples($aid, $type)
    {
        $type = (string)$type;
        $list = [];
        if ($type === 'apps') {
            $r = self::studioRequest($aid, 'GET', '/api/applications/examples', null, 30);
            if (!$r['status']) return $r;
            $rows = is_array($r['data']) ? $r['data'] : [];
            foreach ($rows as $w) {
                if (!is_array($w) || empty($w['slug'])) continue;
                $list[] = [
                    'slug' => (string)$w['slug'],
                    'name' => trim((string)($w['name'] ?? '')) ?: '未命名应用',
                    'description' => mb_substr(trim((string)($w['description'] ?? '')), 0, 120),
                    'thumbnail' => self::resolveThumbUrl($aid, (string)($w['thumbnailUrl'] ?? '')),
                    'meta' => intval($w['operationCount'] ?? 0) . ' 个操作',
                    'kind' => 'apps',
                ];
            }
        } elseif ($type === 'storyboards' || $type === 'timelines' || $type === 'games') {
            $proc = $type === 'storyboards' ? 'storyboards.examples' : ($type === 'timelines' ? 'timeline.examples' : 'games.examples');
            $rows = self::trpcQuery($aid, $proc);
            if (!is_array($rows)) return ['status' => false, 'msg' => '引擎不可用', 'data' => []];
            foreach ($rows as $w) {
                if (!is_array($w) || empty($w['slug'])) continue;
                $thumb = (string)($w['thumbnailUrl'] ?? $w['posterUri'] ?? '');
                $meta = '';
                if ($type === 'storyboards') $meta = intval($w['shotCount'] ?? 0) . ' 个镜头';
                elseif ($type === 'timelines') $meta = round(intval($w['durationMs'] ?? 0) / 1000) . ' 秒 · ' . intval($w['clipCount'] ?? 0) . ' 片段';
                else $meta = intval($w['sceneCount'] ?? 0) . ' 个场景';
                $list[] = [
                    'slug' => (string)$w['slug'],
                    'name' => trim((string)($w['name'] ?? '')) ?: '未命名',
                    'description' => mb_substr(trim((string)($w['description'] ?? '')), 0, 120),
                    'thumbnail' => self::resolveThumbUrl($aid, $thumb),
                    'meta' => $meta,
                    'kind' => $type,
                ];
            }
        } elseif ($type === 'sketches') {
            foreach (self::sketchCatalog() as $w) {
                $list[] = [
                    'slug' => $w['slug'],
                    'name' => $w['name'],
                    'description' => mb_substr($w['description'], 0, 120),
                    'thumbnail' => '/index.php?s=/ApiPhoto/galleryThumb&aid=' . intval($aid) . '&u=' . rawurlencode('/examples/sketches/' . $w['slug'] . '/preview.svg'),
                    'meta' => $w['category'] . ' · ' . count($w['layers']) . ' 个图层',
                    'kind' => 'sketches',
                ];
            }
        } elseif ($type === 'models3d') {
            $packs = ['adventure' => '冒险', 'dungeon' => '地牢', 'platformer' => '平台跳跃', 'seaside' => '海岸', 'scifi' => '科幻', 'scifi-expansion' => '科幻前哨站'];
            foreach ($packs as $pack => $label) {
                $r = self::studioRequest($aid, 'GET', '/api/assets/packages/nodetool-base/game-models/' . $pack . '/catalog.json', null, 20);
                if (!$r['status'] || !is_array($r['data'])) continue;
                $models = isset($r['data']['models']) && is_array($r['data']['models']) ? $r['data']['models'] : [];
                foreach ($models as $m) {
                    if (!is_array($m) || empty($m['slug'])) continue;
                    $list[] = [
                        'slug' => (string)$m['slug'],
                        'name' => trim((string)($m['name'] ?? '')) ?: $m['slug'],
                        'description' => $label . '包 · ' . number_format(intval($m['triangles'] ?? 0)) . ' 个三角面',
                        'thumbnail' => '/index.php?s=/ApiPhoto/galleryThumb&aid=' . intval($aid) . '&u=' . rawurlencode('/api/assets/packages/nodetool-base/game-models/' . $pack . '/overview.png'),
                        'meta' => $label . ' · ' . number_format(intval($m['triangles'] ?? 0)) . ' 三角面',
                        'kind' => 'models3d',
                        'pack' => $pack,
                        'file' => (string)($m['file'] ?? ''),
                        'uri' => (string)($m['uri'] ?? ''),
                    ];
                }
            }
        } else {
            return ['status' => false, 'msg' => '未知类型', 'data' => []];
        }
        return ['status' => true, 'msg' => '', 'data' => $list];
    }

    /**
     * 缩略图 URL 归一化（package:// → 同源代理；/api/... → 同源代理；http 直连）
     */
    public static function resolveThumbUrl($aid, $thumb)
    {
        $thumb = trim((string)$thumb);
        if ($thumb === '') return '';
        if (strpos($thumb, 'package://') === 0) {
            $rest = substr($thumb, 10);
            $pos = strpos($rest, '/');
            if ($pos === false) return '';
            $pkg = substr($rest, 0, $pos);
            $path = ltrim(substr($rest, $pos + 1), '/');
            $thumb = '/api/assets/packages/' . $pkg . '/' . $path;
        }
        if (strpos($thumb, '/api/') === 0 || strpos($thumb, '/examples/') === 0) {
            return '/index.php?s=/ApiPhoto/galleryThumb&aid=' . intval($aid) . '&u=' . rawurlencode($thumb);
        }
        return $thumb;
    }

    /**
     * 通用示例缩略图/资产代理（仅放行 examples/thumbnails、assets/packages、examples/sketches）
     * @return array|false ['bin','mime']
     */
    public static function fetchGalleryThumb($aid, $urlPath)
    {
        $base = self::getStudioApiBase($aid);
        if ($base === '') return false;
        $path = (string)parse_url($urlPath, PHP_URL_PATH);
        $query = (string)parse_url($urlPath, PHP_URL_QUERY);
        $ok = strpos($path, '/api/workflows/examples/thumbnails/') === 0
           || strpos($path, '/api/assets/packages/') === 0
           || strpos($path, '/examples/sketches/') === 0;
        if (!$ok || strpos($path, '..') !== false) return false;
        $full = $path . ($query !== '' ? '?' . $query : '');
        $cfg = self::getConfig($aid);
        $headers = ['Host: ai.eivie.cn'];
        $etok = self::engineToken($aid);
        if ($etok !== '') $headers[] = 'Authorization: Bearer ' . $etok;
        elseif ($cfg && !empty($cfg['nodetool_token'])) $headers[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        $ch = curl_init($base . $full);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => $headers]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $mime = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($code != 200 || $raw === false) return false;
        return ['bin' => $raw, 'mime' => $mime ?: 'image/jpeg'];
    }

    /**
     * 取引擎个人项目 ID（install 示例用）
     */
    public static function personalProjectId($aid)
    {
        $rows = self::trpcQuery($aid, 'projects.list');
        if (is_array($rows)) {
            foreach ($rows as $p) {
                if (is_array($p) && !empty($p['isPersonal']) && !empty($p['id'])) return (string)$p['id'];
            }
            foreach ($rows as $p) {
                if (is_array($p) && !empty($p['id'])) return (string)$p['id'];
            }
        }
        return 'default';
    }

    /**
     * 安装示例到用户项目并返回查看地址
     * @param string $type apps|storyboards|timelines|games|sketches|models3d
     * @param string $slug
     * @return array ['status'=>bool,'msg','data'=>['url']]
     */
    public static function installGalleryExample($aid, $type, $slug, $name = '')
    {
        $slug = trim((string)$slug);
        if ($slug === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            return ['status' => false, 'msg' => '参数错误', 'data' => null];
        }
        $base = self::getStudioBase($aid);
        $projectId = self::personalProjectId($aid);
        $name = trim((string)$name);
        if ($type === 'games') {
            // 游戏有只读示例路由，无需 install
            return ['status' => true, 'msg' => '', 'data' => ['url' => $base . '/game/example/' . $slug]];
        }
        if ($type === 'apps') {
            $r = self::studioRequest($aid, 'POST', '/api/applications/examples/' . rawurlencode($slug) . '/install', ['projectId' => $projectId], 60);
            if (!$r['status']) return $r;
            $wf = '';
            if (is_array($r['data'])) {
                if (isset($r['data']['workflows'][0]['workflowId'])) $wf = (string)$r['data']['workflows'][0]['workflowId'];
                elseif (isset($r['data']['document']['operations'][0]['workflowId'])) $wf = (string)$r['data']['document']['operations'][0]['workflowId'];
            }
            if ($wf === '') return ['status' => false, 'msg' => '应用安装失败', 'data' => null];
            return ['status' => true, 'msg' => '', 'data' => ['url' => $base . '/miniapp/' . $wf]];
        }
        if ($type === 'storyboards') {
            $input = ['slug' => $slug, 'projectId' => $projectId];
            if ($name !== '') $input['name'] = $name;
            $d = self::trpcMutate($aid, 'storyboards.installExample', $input);
            if (!is_array($d) || empty($d['id'])) return ['status' => false, 'msg' => '分镜安装失败', 'data' => null];
            return ['status' => true, 'msg' => '', 'data' => ['url' => $base . '/studio/storyboard/' . $d['id']]];
        }
        if ($type === 'timelines') {
            $input = ['slug' => $slug, 'projectId' => $projectId];
            if ($name !== '') $input['name'] = $name;
            $d = self::trpcMutate($aid, 'timeline.installExample', $input);
            if (!is_array($d) || empty($d['id'])) return ['status' => false, 'msg' => '时间线安装失败', 'data' => null];
            return ['status' => true, 'msg' => '', 'data' => ['url' => $base . '/timeline/' . $d['id']]];
        }
        if ($type === 'sketches') {
            return self::installSketchExample($aid, $slug, $projectId);
        }
        if ($type === 'models3d') {
            return self::install3dExample($aid, $slug);
        }
        return ['status' => false, 'msg' => '未知类型', 'data' => null];
    }

    /**
     * 草图示例目录（与引擎前端 installExampleSketch 静态目录一致）
     */
    public static function sketchCatalog()
    {
        return [
            ['category' => 'NodeTool', 'slug' => 'nodetool-brief-to-screen', 'name' => 'NodeTool：从简报到银幕', 'description' => '一张 NodeTool 发布广告草图，包含相连的工作流节点、手绘色带和宣传文案。', 'layers' => [['midnight-grid', '午夜网格'], ['painted-ribbon', '手绘色带'], ['connected-nodes', '相连的工作流节点'], ['campaign-copy', '宣传文字'], ['direction-notes', '方向标注']]],
            ['category' => 'NodeTool', 'slug' => 'nodetool-directors-desk', 'name' => 'NodeTool：导演工作台', 'description' => '用三张镜头草图、一份共享创意简报和一段从分镜板到时间线的序列来策划一部产品影片。', 'layers' => [['paper', '桌面纸张'], ['frame-layout', '分镜画框'], ['shot-sketches', '产品镜头草图'], ['shot-labels', '镜头标签与标题'], ['brief-and-arrows', '简报与方向箭头']]],
            ['category' => 'Ads', 'slug' => 'serein-fragrance-ad', 'name' => 'Serein：香水广告企划', 'description' => '为一个虚构香水品牌制作的琥珀色瓶身广告。探索玻璃质感、植物光影与标题排布。', 'layers' => [['warm-paper', '暖色纸张'], ['arch-and-plinth', '拱门与产品展台'], ['amber-bottle', '琥珀色瓶身'], ['leaves-and-highlights', '植物光影与高光'], ['advertising-copy', '广告文字']]],
            ['category' => 'Ads', 'slug' => 'volt-running-ad', 'name' => 'Volt：跑步营销活动', 'description' => '一次虚构的跑鞋发布，包含斜向笔触、插画风格的主打产品和醒目的宣传文字。', 'layers' => [['forest-paper', '森林绿纸张'], ['lime-motion-strokes', '青柠色动感笔触'], ['runner-shoe', '跑鞋插画'], ['speed-accents', '速度点缀'], ['launch-copy', '发布文字']]],
            ['category' => 'Movies', 'slug' => 'signal-09-film-poster', 'name' => 'Signal 09：电影海报', 'description' => '原创科幻主视觉。一名孤独的宇航员、一颗被掩食的行星，以及独立的标题图层。', 'layers' => [['star-paper', '星空'], ['eclipse', '被掩食的行星'], ['alien-terrain', '异星地貌'], ['astronaut-and-antenna', '宇航员与天线'], ['film-title', '影片标题与宣传语']]],
            ['category' => 'Movies', 'slug' => 'last-train-storyboard', 'name' => '最后一班列车：故事板', 'description' => '一个原创黑色电影场景，分三帧呈现：建立车站场景、跟随视线，然后揭示一位陌生人。', 'layers' => [['storyboard-paper', '分镜纸张'], ['frame-layout', '画框布局'], ['noir-shot-sketches', '黑色电影镜头草图'], ['camera-direction', '运镜方向标记'], ['scene-and-shot-labels', '场景标题与镜头标签']]],
            ['category' => '美术习作', 'slug' => 'moonlit-tide', 'name' => '月光潮汐', 'description' => '长长的青蓝色笔触、一轮淡月，以及细碎的金色倒影。', 'layers' => [['sky', '傍晚天空'], ['moon', '月亮与星星'], ['water', '海面笔触'], ['reflections', '金色倒影'], ['headland', '岬角与浪花']]],
            ['category' => '美术习作', 'slug' => 'golden-koi', 'name' => '金色锦鲤', 'description' => '朱红色锦鲤在墨色深水中游弋，荡开细细的涟漪。', 'layers' => [['pond', '深水'], ['ripples', '细细的涟漪'], ['koi', '手绘锦鲤'], ['lilies', '睡莲叶'], ['petals', '漂浮的花瓣']]],
            ['category' => '美术习作', 'slug' => 'saffron-dunes', 'name' => '藏红沙丘', 'description' => '温暖的弧形沙脊、陶土色阴影，以及风勾勒出的轮廓。', 'layers' => [['sky', '纸面天空与太阳'], ['distant-ridges', '远处沙脊'], ['sunlit-dune', '阳光下的沙丘'], ['foreground', '前景沙地'], ['wind-lines', '风的线条与商队']]],
            ['category' => '美术习作', 'slug' => 'indigo-herbarium', 'name' => '靛蓝草木', 'description' => '一幅墨色植物习作，暖色纸张上描绘着纤细的叶脉。', 'layers' => [['paper', '纹理纸张'], ['ochre-disk', '赭色圆盘'], ['stems', '枝条笔触'], ['leaves', '靛蓝叶片'], ['ink-details', '叶脉与墨样']]],
            ['category' => '美术习作', 'slug' => 'pelagic-light', 'name' => '远洋之光', 'description' => '一只发光的水母，拖着飘逸的淡紫色触手和半透明的伞体。', 'layers' => [['deep-water', '午夜海水'], ['halo', '柔和的蓝色光晕'], ['tentacles', '丝带般的触手'], ['bell', '发光的伞体'], ['plankton', '浮游生物与气泡']]],
            ['category' => '美术习作', 'slug' => 'vermilion-crane', 'name' => '朱红仙鹤', 'description' => '一只丹顶鹤、羽毛般的墨色笔触，以及一轮温暖的朱红太阳。', 'layers' => [['paper', '暖色纸张'], ['sun', '朱红太阳'], ['water', '浅水'], ['crane', '鹤与羽毛笔触'], ['reeds', '芦苇']]],
            ['category' => '美术习作', 'slug' => 'alpine-silence', 'name' => '高山静谧', 'description' => '雪刻的山峰与深色松树倒映在碧蓝的高山湖泊中。', 'layers' => [['sky', '淡色天空与太阳'], ['clouds', '云朵笔触'], ['peaks', '积雪与山体阴影'], ['lake', '湖面倒影'], ['pines', '松树与湖岸']]],
            ['category' => '美术习作', 'slug' => 'chromatic-current', 'name' => '流彩', 'description' => '舒展的珊瑚色与蓝色笔触色带、纤细的墨线回环，以及散落的颜料。', 'layers' => [['paper', '颗粒纸张'], ['color-fields', '赭色与珊瑚色色块'], ['blue-ribbon', '蓝色笔触色带'], ['coral-ribbon', '珊瑚色笔触色带'], ['ink-accents', '墨线回环与颜料']]],
        ];
    }

    /**
     * 安装草图示例（读取 SVG 图层 → sketch.create + update）
     */
    private static function installSketchExample($aid, $slug, $projectId)
    {
        $cat = null;
        foreach (self::sketchCatalog() as $w) {
            if ($w['slug'] === $slug) { $cat = $w; break; }
        }
        if (!$cat) return ['status' => false, 'msg' => '草图示例不存在', 'data' => null];
        $base = self::getStudioApiBase($aid);
        $cfg = self::getConfig($aid);
        $headers = ['Host: ai.eivie.cn'];
        $etok = self::engineToken($aid);
        if ($etok !== '') $headers[] = 'Authorization: Bearer ' . $etok;
        elseif ($cfg && !empty($cfg['nodetool_token'])) $headers[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        // 读取各 SVG 图层
        $layers = [];
        $lastId = '';
        foreach ($cat['layers'] as $lr) {
            $layerSlug = $lr[0];
            $layerName = $lr[1];
            $ch = curl_init($base . '/examples/sketches/' . $slug . '/' . $layerSlug . '.svg');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => $headers]);
            $svg = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code != 200 || $svg === false || strpos($svg, '<svg') === false) {
                return ['status' => false, 'msg' => '草图图层读取失败', 'data' => null];
            }
            // 与引擎 vectorLayer 一致：data = ntlayer: + base64(JSON{version,image,bounds})
            $img = 'data:image/svg+xml;charset=utf-8,' . rawurlencode($svg);
            $payload = json_encode(['version' => 1, 'image' => $img, 'bounds' => ['x' => 0, 'y' => 0, 'width' => 1200, 'height' => 900]], JSON_UNESCAPED_UNICODE);
            $data = 'ntlayer:' . base64_encode($payload);
            $lid = bin2hex(random_bytes(16));
            $layers[] = [
                'id' => $lid, 'name' => $layerName, 'type' => 'vector', 'visible' => true,
                'opacity' => 1, 'locked' => true, 'alphaLock' => false, 'blendMode' => 'normal',
                'data' => $data,
                'transform' => ['kind' => 'affine', 'x' => 0, 'y' => 0, 'scaleX' => 1, 'scaleY' => 1, 'rotation' => 0],
                'contentBounds' => ['x' => 0, 'y' => 0, 'width' => 1200, 'height' => 900],
                'exposedAsInput' => true, 'exposedAsOutput' => true, 'effects' => [],
            ];
            $lastId = $lid;
        }
        $docId = bin2hex(random_bytes(16));
        $created = self::trpcMutate($aid, 'sketch.create', [
            'id' => $docId, 'name' => $cat['name'], 'projectId' => $projectId,
            'width' => 1200, 'height' => 900, 'backgroundColor' => '#ffffff',
        ]);
        if (!is_array($created) || empty($created['id'])) return ['status' => false, 'msg' => '草图创建失败', 'data' => null];
        $doc = [
            'sketch' => [
                'version' => 3,
                'canvas' => ['width' => 1200, 'height' => 900, 'backgroundColor' => '#ffffff'],
                'layers' => $layers,
                'activeLayerId' => $lastId,
                'maskLayerId' => null,
                'activeTool' => 'move',
                'viewport' => ['zoom' => 1, 'pan' => ['x' => 0, 'y' => 0]],
                'history' => [], 'historyIndex' => -1,
            ],
            'layerBindings' => [],
        ];
        $updated = self::trpcMutate($aid, 'sketch.update', ['id' => $created['id'], 'document' => $doc]);
        if (!is_array($updated)) {
            self::trpcMutate($aid, 'sketch.delete', ['id' => $created['id']]);
            return ['status' => false, 'msg' => '草图写入失败', 'data' => null];
        }
        $studio = self::getStudioBase($aid);
        return ['status' => true, 'msg' => '', 'data' => ['url' => $studio . '/sketch/' . $created['id']]];
    }

    /**
     * 安装 3D 模型示例（下载 glb → 上传资产 → /models 库页）
     */
    private static function install3dExample($aid, $slug)
    {
        $packs = ['adventure', 'dungeon', 'platformer', 'seaside', 'scifi', 'scifi-expansion'];
        $base = self::getStudioApiBase($aid);
        $cfg = self::getConfig($aid);
        $headers = ['Host: ai.eivie.cn'];
        $etok = self::engineToken($aid);
        if ($etok !== '') $headers[] = 'Authorization: Bearer ' . $etok;
        elseif ($cfg && !empty($cfg['nodetool_token'])) $headers[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        $found = null;
        foreach ($packs as $pack) {
            $ch = curl_init($base . '/api/assets/packages/nodetool-base/game-models/' . $pack . '/catalog.json');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => $headers]);
            $raw = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code != 200 || $raw === false) continue;
            $cat = json_decode($raw, true);
            if (!is_array($cat) || empty($cat['models'])) continue;
            foreach ($cat['models'] as $m) {
                if (is_array($m) && ($m['slug'] ?? '') === $slug) { $found = $m; $found['pack'] = $pack; break 2; }
            }
        }
        if (!$found) return ['status' => false, 'msg' => '3D 模型不存在', 'data' => null];
        // 下载 glb
        $glbUrl = $base . '/api/assets/packages/nodetool-base/game-models/' . $found['pack'] . '/' . $found['file'];
        $ch = curl_init($glbUrl);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $headers]);
        $glb = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code != 200 || $glb === false || strlen($glb) < 64) return ['status' => false, 'msg' => '3D 模型下载失败', 'data' => null];
        // multipart 上传（file + json metadata）
        $tmp = tempnam(sys_get_temp_dir(), 'ot3d_');
        file_put_contents($tmp, $glb);
        $meta = json_encode(['content_type' => 'model/gltf-binary', 'name' => $found['name'] ?? $slug], JSON_UNESCAPED_UNICODE);
        $post = [
            'file' => new \CURLFile($tmp, 'model/gltf-binary', $found['file'] ?? ($slug . '.glb')),
            'json' => $meta,
        ];
        $upHeaders = ['Host: ai.eivie.cn', 'Accept: application/json'];
        if ($etok !== '') $upHeaders[] = 'Authorization: Bearer ' . $etok;
        elseif ($cfg && !empty($cfg['nodetool_token'])) $upHeaders[] = 'Authorization: Bearer ' . $cfg['nodetool_token'];
        $ch = curl_init($base . '/api/assets');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_HTTPHEADER => $upHeaders]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        @unlink($tmp);
        $d = json_decode($raw, true);
        if ($code != 200 || !is_array($d) || empty($d['id'])) return ['status' => false, 'msg' => '3D 模型上传失败', 'data' => null];
        $studio = self::getStudioBase($aid);
        return ['status' => true, 'msg' => '', 'data' => ['url' => $studio . '/models', 'asset_id' => $d['id']]];
    }
}
