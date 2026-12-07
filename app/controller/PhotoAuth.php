<?php
/**
 * 工作台登录授权桥接（ai.eivie.cn/workspace · NodeTool 数据隔离）
 * ============================================================
 * 职责：
 *   1) bridge()：校验后台登录态 → 按租户 aid 签发/复用引擎 per-user token
 *   2) 前端注入脚本（_fmt=js）在 SPA 启动前同步执行：
 *      - 已登录：把 token 注入 window.__NT_AUTH_TOKEN__，hook fetch / WebSocket 注入 Bearer
 *      - 已登录：在顶栏设置图标右侧挂载「账号名 + 头像」用户信息区（零侵入 DOM 注入）
 *      - 未登录：允许工作台页面渲染，拦截引擎业务请求/WS 时跳登录页（fromurl 回跳当前页）
 *   使引擎按 req.userId 隔离会话/消息/数据，不同租户互不可见
 * 安全设计：
 *   - 继承 Base 而非 Common：避免未登录时 302 破坏 AJAX（本接口返回 JSON/JS）
 *   - 登录态取 session('ADMIN_LOGIN') + session('ADMIN_AID')，与 Common 基类一致
 *   - 引擎用户按 aid 隔离（username=aid_{aid}），不同租户 token 互不通用
 *   - token 复用前先探测有效性：外部 resetToken / users.json 重建会使缓存 token 失效，
 *     探测失败则重新签发并回写映射表，避免全租户 401
 *   - 探测用 loopback + Host=ai.eivie.cn 强制走 token 鉴权，防止本机信任白名单造成假阳性
 *   - 引擎用户管理走 loopback（127.0.0.1），以 user1=admin 身份操作
 *   - _fmt=js 输出加 no-store，token 不落浏览器缓存
 * 零侵入：只新增本控制器 + 一张映射表 + nginx sub_filter 注入，不改既有登录/生成链路
 * 环境：PHP 7.4 兼容
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use photo\NodeToolClient;

class PhotoAuth extends Base
{
    /**
     * 工作台 token 桥接接口（GET/POST）
     * _fmt=json（默认）→ JSON；_fmt=js → 同步注入脚本（供 nginx sub_filter 内联）
     */
    public function bridge()
    {
        $fmt = strtolower(trim(input('param._fmt', 'json')));
        $fromurl = input('param.fromurl', '');
        $isJs = ($fmt === 'js');
        $jsHeader = ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'no-store'];

        $result = $this->resolveToken();

        if ($isJs) {
            return response($this->renderJs($result, $fromurl), 200, $jsHeader);
        }
        return json($result);
    }

    public function otLogin()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $tel = trim((string)input('post.tel'));
        $pwd = (string)input('post.pwd');
        if ($tel === '' || $pwd === '') return json(['status' => 0, 'msg' => '手机号或密码不能为空']);
        $limit = function_exists('rate_limit_check') ? rate_limit_check('pwd_login', 0, $tel) : null;
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return json(['status' => 0, 'msg' => isset($limit['msg']) ? $limit['msg'] : '尝试次数过多，请稍后再试']);
        }
        $aid = 1;
        $member = Db::name('member')->where('aid', $aid)->where('tel', $tel)
            ->where('pwd', md5($pwd))->find();
        if (!$member) {
            cache('pwd_login_fail_ip_' . request()->ip(), intval(cache('pwd_login_fail_ip_' . request()->ip())) + 1, 600);
            cache('pwd_login_fail_acct_' . $tel, intval(cache('pwd_login_fail_acct_' . $tel)) + 1, 600);
            return json(['status' => 0, 'msg' => '手机号或密码输入错误']);
        }
        if (intval($member['isfreeze']) == 1) return json(['status' => 0, 'msg' => '该账号已被冻结']);
        $sid = \think\facade\Session::getId();
        $exists = Db::name('session')->where('aid', $aid)->where('session_id', $sid)->find();
        if ($exists) {
            Db::name('session')->where('aid', $aid)->where('session_id', $sid)
                ->update(['mid' => $member['id'], 'login_time' => time()]);
        } else {
            Db::name('session')->insert(['aid' => $aid, 'session_id' => $sid, 'mid' => $member['id'],
                'login_time' => time(), 'login_ip' => request()->ip()]);
        }
        cache($sid . '_mid', intval($member['id']), 7 * 86400);
        $this->otRememberMember(intval($member['id']));
        return json(['status' => 1, 'msg' => '登录成功',
            'name' => trim((string)$member['nickname']), 'mid' => intval($member['id']),
            'balance' => floatval($member['money'])]);
    }
    public function otGuest()
    {
        $w = getSysset('webinfo');
        if (intval(isset($w['showweb']) ? $w['showweb'] : 0) != 3) {
            return json(['status' => 0, 'msg' => '未开启AI工作台']);
        }
        $row = Db::name('photo_engine_user')->where('username', 'ot_guest')->find();
        $base = 'http://127.0.0.1:17777';
        if ($row && !empty($row['token']) && $this->verifyEngineToken($base, $row['token'])) {
            return json(['status' => 1, 'token' => $row['token']]);
        }
        $resp = $this->trpcCall($base, 'users.create', ['username' => 'ot_guest', 'role' => 'user']);
        $token = isset($resp['result']['data']['token']) ? $resp['result']['data']['token'] : '';
        if ($token === '' && isset($resp['error']['message']) && stripos($resp['error']['message'], 'already exists') !== false) {
            $resp = $this->trpcCall($base, 'users.resetToken', ['username' => 'ot_guest']);
            $token = isset($resp['result']['data']['token']) ? $resp['result']['data']['token'] : '';
        }
        if ($token === '') return json(['status' => 0, 'msg' => '游客token签发失败']);
        $uid = isset($resp['result']['data']['user_id']) ? $resp['result']['data']['user_id'] : 'ot_guest';
        $now = time();
        if ($row) {
            Db::name('photo_engine_user')->where('username', 'ot_guest')
                ->update(['token' => $token, 'engine_user_id' => $uid, 'updated_at' => $now]);
        } else {
            Db::name('photo_engine_user')->insert(['aid' => 0, 'username' => 'ot_guest',
                'engine_user_id' => $uid, 'token' => $token, 'status' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }
        // 存量工作流给游客 viewer 协作者（可浏览不可改），失败不阻断
        try {
            $aidTok = Db::name('photo_engine_user')->where('aid', 1)->value('token');
            if ($aidTok) {
                $ws = $this->trpcCallHost($base, 'workflows.list', [], $aidTok);
                $list = isset($ws['result']['data']['workflows']) ? $ws['result']['data']['workflows'] : [];
                foreach ($list as $wf) {
                    $lk = $this->trpcCallHost($base, 'workflows.sharing.createLink',
                        ['id' => $wf['id'], 'role' => 'viewer'], $aidTok);
                    $st = isset($lk['result']['data']['token']) ? $lk['result']['data']['token'] : '';
                    if ($st !== '') $this->trpcCallHost($base, 'workflows.sharing.accept', ['token' => $st], $token);
                }
            }
        } catch (\Throwable $e) { /* 浏览授权失败不阻断游客token签发 */ }
        return json(['status' => 1, 'token' => $token]);
    }
    private function trpcCallHost($base, $method, $input, $token)
    {
        $ch = curl_init(rtrim($base, '/') . '/trpc/' . $method);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($input, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Host: ai.eivie.cn',
                'Authorization: Bearer ' . $token],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 20,
        ]);
        $raw = curl_exec($ch); curl_close($ch);
        return $raw ? json_decode($raw, true) : null;
    }

    /**
     * 边缘内部鉴权（nginx auth_request 专用）：为 /api/storage/ 资产直读解析属主 token
     * 请求头 X-Original-URI 形如 /api/storage/{engine_user_id}/{file}
     * 属主存在且启用 → 200 + X-NT-Token（nginx 注入 Authorization 转发引擎）；否则 401
     * 资产 id 为 32 位随机 hex 不可枚举（capability-URL），与工作台原生分享面一致
     */
    public function storageAuth()
    {
        $uri = (string)($_SERVER['HTTP_X_ORIGINAL_URI'] ?? '');
        $path = (string)parse_url($uri, PHP_URL_PATH);
        if (strpos($path, '/api/storage/') !== 0 || strpos($path, '..') !== false) return response('', 401);
        $rest = substr($path, strlen('/api/storage/'));
        $seg = explode('/', $rest);
        $uid = (string)($seg[0] ?? '');
        if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $uid)) return response('', 401);
        $row = Db::name('photo_engine_user')->where('engine_user_id', $uid)->where('status', 1)->find();
        if (!$row || empty($row['token'])) return response('', 401);
        return response('', 200, ['X-NT-Token' => (string)$row['token']]);
    }

    // ==================== AI工作台 token计费 API（2026-11-20，复用AI配置模型管理） ====================

    /** 会话状态 + token余额 + 汇率（桥接JS启动与轮询用） */
    public function otSession()
    {
        $aid = 0; $mid = 0; $source = ''; $name = ''; $headimg = ''; $score = 0;
        if (session('?ADMIN_LOGIN')) {
            $aid = intval(session('ADMIN_AID')); $source = 'admin';
            $name = trim((string)session('ADMIN_NAME'));
        } else {
            $sid = \think\facade\Session::getId();
            $mid = intval(cache($sid . '_mid'));
            if ($mid > 0) {
                $m = Db::name('member')->where('id', $mid)->field('id,aid,nickname,headimg,isfreeze,ai_tokens,score')->find();
                if ($m && intval($m['isfreeze']) != 1) {
                    $aid = intval($m['aid']); $source = 'member';
                    $name = trim((string)$m['nickname']);
                    $headimg = trim((string)$m['headimg']);
                    $score = intval($m['score']);
                } else { $mid = 0; }
            }
        }
        if ($source === 'member' && $mid > 0) {
            $this->otRememberMember($mid);
        }
        // 服务端兜底结算：扫描引擎已完成未扣费生成（不依赖浏览器 WS 钩子），60s 节流
        if ($source === 'member' && $mid > 0) {
            $lk = 'ot_sweep_' . $mid;
            if (!cache($lk)) {
                cache($lk, 1, 60);
                try { $this->otSweep($mid); } catch (\Throwable $e) {}
            }
        }
        $tokens = null;
        if ($source === 'member' && $mid > 0) {
            $tokens = intval(Db::name('member')->where('id', $mid)->value('ai_tokens'));
        }
        $cfg = $this->otBillingCfg();
        return json([
            'status' => 1, 'logged_in' => ($aid > 0), 'source' => $source,
            'mid' => $mid, 'aid' => $aid, 'name' => $name, 'headimg' => $headimg,
            'score' => $score,
            'tokens' => $tokens, 'token_rate' => $cfg['rate'],
            'estimate' => $this->otEstimate(),
        ]);
    }

    /** 会员费用页：仅当前登录会员的点数消费（总额/按日/按模型/记录）；未登录 need_login */
    public function otMemberCosts()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        $isAdmin = session('?ADMIN_LOGIN');
        if ($mid <= 0 && !$isAdmin) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        $days = intval(input('param.days', 30));
        if ($days <= 0) $days = 30;
        if ($days > 365) $days = 365;
        $since = time() - $days * 86400;
        $q = Db::name('ai_token_log')->where('aid', 1)->where('type', 'consume')->where('tokens', '<', 0);
        if ($mid > 0) $q = $q->where('uid', $mid); // 管理员会话：全租户；会员：仅本人
        $rows = $q->where('createtime', '>=', $since)->order('id', 'desc')->limit(2000)->select()->toArray();
        $total = 0; $refund = 0;
        $byDay = []; $byModel = []; $list = [];
        foreach ($rows as $r) {
            $tk = abs(intval($r['tokens']));
            $total += $tk;
            $day = date('Y-m-d', intval($r['createtime']));
            $byDay[$day] = ($byDay[$day] ?? 0) + $tk;
            $models = [];
            $tr = json_decode((string)($r['task_result'] ?? ''), true);
            if (is_array($tr)) {
                if (isset($tr['model'])) $models[] = ['model' => (string)$tr['model'], 'tokens' => $tk];
                else foreach ($tr as $it) if (is_array($it) && isset($it['model'])) $models[] = ['model' => (string)$it['model'], 'tokens' => intval($it['tokens'] ?? 0)];
            }
            if (!$models) {
                $name = (string)($r['remark'] ?? '');
                if ($r['module'] === 'ot_template') {
                    $tpl = Db::name('photo_order')->where('id', intval($r['ref_id']))->value('template_name');
                    if ($tpl) $name = (string)$tpl;
                }
                $models[] = ['model' => $name !== '' ? $name : (string)$r['module'], 'tokens' => $tk];
            }
            foreach ($models as $m) {
                $k = $m['model'] !== '' ? $m['model'] : '未知';
                $byModel[$k] = ($byModel[$k] ?? 0) + max(0, intval($m['tokens']));
            }
            $list[] = [
                'id' => intval($r['id']),
                'time' => intval($r['createtime']),
                'module' => (string)$r['module'],
                'remark' => (string)($r['remark'] ?? ''),
                'tokens' => $tk,
                'model' => $models[0]['model'],
                'status' => (string)($r['task_status'] ?? ''),
            ];
        }
        $rq = Db::name('ai_token_log')->where('aid', 1)->where('type', 'refund')->where('createtime', '>=', $since);
        if ($mid > 0) $rq = $rq->where('uid', $mid);
        foreach ($rq->field('tokens')->select()->toArray() as $r) $refund += abs(intval($r['tokens']));
        ksort($byDay);
        $daysOut = [];
        foreach ($byDay as $d => $v) $daysOut[] = ['day' => $d, 'tokens' => $v];
        arsort($byModel);
        $modelsOut = [];
        foreach ($byModel as $k => $v) $modelsOut[] = ['model' => $k, 'tokens' => $v];
        $cfg = $this->otBillingCfg();
        return json(['status' => 1, 'data' => [
            'mid' => $mid, 'scope' => $mid > 0 ? 'member' : 'admin', 'days' => $days,
            'total' => $total, 'refund' => $refund, 'count' => count($list),
            'rate' => $cfg['rate'],
            'days_series' => $daysOut, 'models' => $modelsOut, 'list' => $list,
        ]]);
    }

    /** 会员素材库：该会员生成的全部图片/视频 + 上传的文件；未登录 need_login */
    public function otMemberMedia()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        $isAdmin = session('?ADMIN_LOGIN');
        if ($mid <= 0 && !$isAdmin) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        $out = [];
        // 1) 工作台生成：消费流水 task_id(generation_id) → 引擎资产 metadata.generation_id
        $bid = NodeToolClient::currentBid();
        $q = Db::name('ai_token_log')->where('aid', 1)->where('module', 'ot_workbench')->where('task_id', '<>', '');
        if ($mid > 0) $q = $q->where('uid', $mid);
        if ($bid > 0) $q = $q->where('bid', $bid);
        $logs = $q->order('id', 'desc')->limit(300)->select()->toArray();
        $jobIds = [];
        $jobMeta = [];
        foreach ($logs as $r) {
            $gid = (string)$r['task_id'];
            $jobIds[$gid] = intval($r['createtime']);
            $model = '';
            $tr = json_decode((string)($r['task_result'] ?? ''), true);
            if (is_array($tr)) {
                if (isset($tr['model'])) $model = (string)$tr['model'];
                elseif (isset($tr[0]['model'])) $model = (string)$tr[0]['model'];
            }
            $jobMeta[$gid] = ['prompt' => '', 'model' => $model];
        }
        if ($jobIds) {
            $eu = Db::name('photo_engine_user')->where('aid', 1)->where('bid', $bid)->find();
            $tok = NodeToolClient::engineToken(1, $bid);
            $base = NodeToolClient::getStudioApiBase(1);
            if ($eu && $tok !== '' && $base !== '') {
                $hdr = ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok];
                $ch = curl_init($base . '/trpc/assets.list?input=' . urlencode(json_encode(['json' => ['page_size' => 500]])));
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => $hdr]);
                $raw = curl_exec($ch);
                curl_close($ch);
                $d = json_decode((string)$raw, true);
                $assets = $d['result']['data']['assets'] ?? [];
                // 生成提示词：引擎 generations.list 按 generation_id 映射（500窗口，避免失败记录挤占）
                $ch = curl_init($base . '/trpc/generations.list?input=' . urlencode(json_encode(['json' => ['limit' => 500]])));
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => $hdr]);
                $raw = curl_exec($ch);
                curl_close($ch);
                $d = json_decode((string)$raw, true);
                $gens = $d['result']['data']['generations'] ?? [];
                if (is_array($gens)) {
                    foreach ($gens as $g) {
                        $gid = (string)($g['generation_id'] ?? '');
                        if ($gid !== '' && isset($jobMeta[$gid])) {
                            $jobMeta[$gid]['prompt'] = (string)($g['prompt'] ?? '');
                            if ($jobMeta[$gid]['model'] === '') $jobMeta[$gid]['model'] = (string)($g['model'] ?? '');
                        }
                    }
                }
                if (is_array($assets)) {
                    foreach ($assets as $a) {
                        $gid = (string)($a['metadata']['generation_id'] ?? '');
                        if ($gid === '' || !isset($jobIds[$gid])) continue;
                        $ct = (string)($a['content_type'] ?? '');
                        $kind = strpos($ct, 'video') === 0 ? 'video' : (strpos($ct, 'audio') === 0 ? 'audio' : 'image');
                        $out[] = ['id' => (string)$a['id'], 'kind' => $kind, 'source' => '生成',
                            'name' => (string)($a['name'] ?? '生成素材'), 'time' => $jobIds[$gid],
                            'url' => '/index.php?s=/ApiPhoto/assetProxy&aid=1&id=' . $a['id'],
                            'prompt' => $jobMeta[$gid]['prompt'], 'model' => $jobMeta[$gid]['model'], 'template_id' => 0];
                    }
                }
            }
        }
        // 2) 模板订单产物（视频/图片）
        $oq = Db::name('photo_order')->where('aid', 1)->where('status', 3)->where('isdel', 0);
        if ($mid > 0) $oq = $oq->where('mid', $mid);
        $orders = $oq->order('id', 'desc')->limit(200)->select()->toArray();
        foreach ($orders as $o) {
            $u = (string)($o['output_video'] ?? '');
            $kind = 'video';
            if ($u === '') { $u = (string)($o['output_image'] ?? ''); $kind = 'image'; }
            if ($u === '') continue;
            $out[] = ['id' => 'order_' . $o['id'], 'kind' => $kind, 'source' => '模板',
                'name' => (string)($o['template_name'] ?? '模板作品'), 'time' => intval($o['createtime']), 'url' => $u,
                'prompt' => '', 'model' => '', 'template_id' => intval($o['template_id'] ?? 0)];
        }
        // 3) 上传的文件：会员私有目录扫描 + 属主签名URL
        if ($mid > 0) {
            $dir = ROOT_PATH . 'upload/ot_private/' . $mid . '/';
            if (is_dir($dir)) {
                $cfg = NodeToolClient::getConfig(1);
                $secret = $cfg ? (string)$cfg['webhook_secret'] : '';
                $files = scandir($dir) ?: [];
                foreach ($files as $f) {
                    if ($f === '.' || $f === '..' || strpos($f, '.') === 0) continue;
                    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'mp4', 'mp3', 'wav'], true)) continue;
                    $p = 'upload/ot_private/' . $mid . '/' . $f;
                    $url = '';
                    if ($secret !== '') {
                        $exp = time() + 1800;
                        $sign = md5($p . '|' . $mid . '|' . $exp . '|' . $secret);
                        $url = PRE_URL . '/index.php?s=/ApiPhotoWebhook/photoUrl&aid=1&p=' . urlencode($p) . '&mid=' . $mid . '&exp=' . $exp . '&sign=' . $sign;
                    }
                    $kind = in_array($ext, ['mp4'], true) ? 'video' : (in_array($ext, ['mp3', 'wav'], true) ? 'audio' : 'image');
                    $out[] = ['id' => 'up_' . $f, 'kind' => $kind, 'source' => '上传', 'name' => $f,
                        'time' => intval(filemtime($dir . $f)), 'url' => $url,
                        'prompt' => '', 'model' => '', 'template_id' => 0];
                }
            }
        }
        usort($out, function ($a, $b) { return $b['time'] - $a['time']; });
        return json(['status' => 1, 'data' => ['mid' => $mid, 'list' => array_slice($out, 0, 600), 'count' => count($out)]]);
    }

    /** 会员聊天记录：仅当前登录会员的引擎会话列表；未登录 need_login */
    public function otMemberChats()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        $isAdmin = session('?ADMIN_LOGIN');
        if ($mid <= 0 && !$isAdmin) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        $bid = NodeToolClient::currentBid();
        $eu = Db::name('photo_engine_user')->where('aid', 1)->where('bid', $bid)->find();
        $tok = NodeToolClient::engineToken(1, $bid);
        $base = NodeToolClient::getStudioApiBase(1);
        if (!$eu || $tok === '' || $base === '') return json(['status' => 0, 'msg' => '引擎不可用']);
        $ch = curl_init($base . '/trpc/threads.list?input=' . urlencode(json_encode(['json' => ['limit' => 500]])));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $d = json_decode((string)$raw, true);
        $threads = $d['result']['data']['threads'] ?? [];
        $prefix = (string)$eu['engine_user_id'];
        $list = [];
        if (is_array($threads)) {
            foreach ($threads as $t) {
                $tid = (string)($t['id'] ?? '');
                if ($tid === '') continue;
                // 会员隔离：会话 project_id 形如 {engine_user_id}_m{mid}（新会话）；
                // 管理员看全部；历史无标记会话仅管理员可见
                $pid = (string)($t['project_id'] ?? '');
                if ($mid > 0 && strpos($pid, $prefix . '_m' . $mid) !== 0) continue;
                $list[] = ['id' => $tid, 'title' => (string)($t['title'] ?? '聊天'),
                    'time' => (string)($t['updated_at'] ?? ($t['created_at'] ?? ''))];
            }
        }
        return json(['status' => 1, 'data' => ['mid' => $mid, 'engine_user' => $prefix, 'list' => $list, 'count' => count($list)]]);
    }

    /** 会员头像悬停面板：真实数据（会员系统积分score+流水/会员卡/AI点数/存储/新作品/商户绑定）；兼容管理员会话 */
    public function otMemberPanel()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        $m = null; $aid = 1; $isAdmin = false;
        if ($mid > 0) {
            $m = Db::name('member')->where('id', $mid)->find();
            if (!$m || intval($m['isfreeze']) == 1) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
            $aid = intval($m['aid']);
        } elseif (session('?ADMIN_LOGIN')) {
            $isAdmin = true;
            $aid = intval(session('ADMIN_AID')) ?: 1;
            $mid = intval(session('ADMIN_UID'));
        } else {
            return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        }
        // 商户绑定：business.mid 属主 或 admin_user.mid 店长账号（与 mybusiness 同源）
        $biz = null;
        if (!$isAdmin && $mid > 0) {
            $biz = Db::name('business')->where('aid', $aid)->where('mid', $mid)->order('id desc')->find();
            if (!$biz) {
                $auBid = Db::name('admin_user')->where('aid', $aid)->where('mid', $mid)->where('bid', '>', 0)->order('id desc')->value('bid');
                if ($auBid) $biz = Db::name('business')->where('aid', $aid)->where('id', $auBid)->find();
            }
        } else {
            $auBid = intval(session('ADMIN_BID'));
            if ($auBid > 0) $biz = Db::name('business')->where('aid', $aid)->where('id', $auBid)->find();
        }
        $bizData = null;
        if ($biz) {
            $st = intval($biz['status']);
            $bizData = ['bid' => intval($biz['id']), 'name' => trim((string)$biz['name']), 'status' => $st,
                'status_text' => $st == 1 ? '营业中' : ($st == 0 ? '审核中' : '已停用')];
        }
        // 会员卡（usercard_end_date 真实到期时间）
        $endTs = 0;
        $rawEnd = $m ? trim((string)($m['usercard_end_date'] ?? '')) : '';
        if ($rawEnd !== '') $endTs = is_numeric($rawEnd) ? intval($rawEnd) : intval(strtotime($rawEnd));
        $vipActive = $endTs > time();
        $vipDays = $vipActive ? intval(ceil(($endTs - time()) / 86400)) : ($endTs > 0 ? intval(floor((time() - $endTs) / 86400)) : 0);
        // 会员系统真实积分：member.score 为主数；member_scorelog 明细（type1获得/used消耗）
        $score = $m ? intval($m['score']) : 0;
        $scoreLogs = (!$isAdmin && $mid > 0) ? Db::name('member_scorelog')->where('aid', $aid)->where('mid', $mid)
            ->field('score,used,type,is_cancel,remark')->select()->toArray() : [];
        $gain = 0; $usedScore = 0;
        foreach ($scoreLogs as $l) {
            if (intval($l['is_cancel']) == 1) continue;
            $n = intval($l['score']);
            if (intval($l['type']) == 1 && $n > 0) $gain += $n; elseif ($n < 0) $usedScore += -$n;
            $usedScore += intval($l['used']);
        }
        // AI 点数流水分类合计（真实 ai_token_log，独立行展示）
        $logs = (!$isAdmin && $mid > 0) ? Db::name('ai_token_log')->where('aid', $aid)->where('uid', $mid)
            ->field('type,module,tokens')->select()->toArray() : [];
        $sum = ['recharge' => 0, 'consume' => 0, 'refund' => 0, 'gift' => 0];
        foreach ($logs as $l) {
            $t = strtolower((string)$l['type']); $mod = (string)$l['module']; $n = intval($l['tokens']);
            if (strpos($t, 'refund') !== false) $sum['refund'] += $n;
            elseif ($n < 0 || strpos($t, 'consume') !== false) $sum['consume'] += -$n;
            elseif (strpos($t, 'recharge') !== false || strpos($mod, 'recharge') !== false || strpos($mod, 'token_order') !== false) $sum['recharge'] += $n;
            else $sum['gift'] += $n;
        }
        // 存储占用：私有照片按会员目录实测；成品按订单文件实测（管理员会话无会员资产=0）
        $used = 0;
        $privDir = ROOT_PATH . 'upload/ot_private/' . ($isAdmin ? 0 : $mid);
        if (is_dir($privDir)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($privDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) { if ($f->isFile()) $used += $f->getSize(); }
        }
        $orders = (!$isAdmin && $mid > 0) ? Db::name('photo_order')->where('aid', $aid)->where('mid', $mid)->where('isdel', 0)
            ->field('output_image,output_video')->select()->toArray() : [];
        foreach ($orders as $o) {
            foreach (['output_image', 'output_video'] as $k) {
                $p = trim((string)$o[$k]);
                if ($p !== '' && strpos($p, '..') === false) { $fp = ROOT_PATH . ltrim($p, '/'); if (is_file($fp)) $used += filesize($fp); }
            }
        }
        // 新作品提醒：上次查看面板之后完成的订单
        $seenKey = 'ot_panel_seen_' . ($isAdmin ? 'a' : 'm') . $mid;
        $seen = intval(cache($seenKey));
        $newWorks = 0; $recent = [];
        if ($seen > 0 && !$isAdmin && $mid > 0) {
            $rows = Db::name('photo_order')->where('aid', $aid)->where('mid', $mid)->where('isdel', 0)
                ->where('status', 3)->where('finish_time', '>', $seen)->order('id desc')->limit(5)
                ->field('id,template_name,finish_time')->select()->toArray();
            $newWorks = count($rows); $recent = $rows;
        }
        cache($seenKey, time(), 30 * 86400);
        return json(['status' => 1, 'data' => [
            'mid' => $mid, 'name' => $m ? trim((string)$m['nickname']) : trim((string)session('ADMIN_NAME')),
            'headimg' => $m ? trim((string)$m['headimg']) : '', 'source' => $isAdmin ? 'admin' : 'member',
            'score' => $score, 'score_gain' => $gain, 'score_used' => $usedScore,
            'ai_tokens' => $m ? intval($m['ai_tokens']) : 0, 'rate' => $this->otBillingCfg()['rate'],
            'vip' => ['active' => $vipActive ? 1 : 0, 'days' => $vipDays, 'end' => $endTs],
            'plan' => $this->otMemberPlan($mid, $aid),
            'points' => ['recharge' => $sum['recharge'], 'consume' => $sum['consume'], 'refund' => $sum['refund'], 'gift' => $sum['gift']],
            'storage' => ['used' => $used, 'quota' => 3 * 1024 * 1024 * 1024],
            'train_left' => 0,
            'new_works' => $newWorks, 'recent_works' => $recent,
            'biz' => $bizData,
        ]]);
    }

    /** 注册商户（创建团队入口真实化）：镜像 ApiBusiness/apply 核心（business+店长admin_user），已绑定则拒绝重复 */
    public function otRegBusiness()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录会员账号']);
        $m = Db::name('member')->where('id', $mid)->find();
        if (!$m || intval($m['isfreeze']) == 1) return json(['status' => 0, 'msg' => '账号状态异常']);
        $aid = intval($m['aid']);
        $exist = Db::name('business')->where('aid', $aid)->where('mid', $mid)->find();
        if (!$exist) {
            $auBid = Db::name('admin_user')->where('aid', $aid)->where('mid', $mid)->where('bid', '>', 0)->value('bid');
            if ($auBid) $exist = Db::name('business')->where('id', $auBid)->find();
        }
        if ($exist) return json(['status' => 0, 'msg' => '您已绑定商户「' . $exist['name'] . '」，无需重复注册']);
        $name = trim((string)input('post.name'));
        $linkman = trim((string)input('post.linkman'));
        $linktel = trim((string)input('post.linktel'));
        $address = trim((string)input('post.address', ''));
        if ($name === '' || mb_strlen($name) > 30) return json(['status' => 0, 'msg' => '商户名称需1-30字']);
        if ($linkman === '') return json(['status' => 0, 'msg' => '请填写联系人']);
        if (!preg_match('/^1[3-9]\d{9}$/', $linktel)) return json(['status' => 0, 'msg' => '请填写正确的联系人手机号']);
        if (getcustom('business_num_limit')) {
            $lim = intval(getAdminSet($aid, 'business_num_limit'));
            if ($lim > 0 && Db::name('business')->where('aid', $aid)->count() >= $lim) return json(['status' => 0, 'msg' => '多商户数量已达上限']);
        }
        // 商户设置容错读取（部分租户无 admin_set_business 表，缺省=待审核/默认费率0）
        $bset = [];
        try { if (function_exists('getBusinessSysset')) $bset = (array)getBusinessSysset($aid, 'business_apply_check,default_rate'); } catch (\Throwable $e) { $bset = []; }
        $status = 0;
        if (getcustom('business_apply_check') && isset($bset['business_apply_check']) && intval($bset['business_apply_check']) == 0) $status = 1;
        $rate = isset($bset['default_rate']) ? floatval($bset['default_rate']) : 0;
        $bid = Db::name('business')->insertGetId([
            'aid' => $aid, 'mid' => $mid, 'cid' => 0, 'name' => $name, 'desc' => '', 'linkman' => $linkman,
            'linktel' => $linktel, 'tel' => $linktel, 'logo' => '', 'pics' => '', 'content' => '', 'address' => $address,
            'status' => $status, 'feepercent' => $rate, 'createtime' => time(),
        ]);
        // 店长后台账号（镜像 apply：un=手机号，初始密码=手机后6位，isadmin=1）
        $un = (string)$m['tel'];
        if (Db::name('admin_user')->where('aid', $aid)->where('un', $un)->find()) $un = 'm' . $mid . '_' . substr((string)$m['tel'], -4);
        Db::name('admin_user')->insert([
            'aid' => $aid, 'bid' => $bid, 'mid' => $mid, 'un' => $un,
            'pwd' => md5(substr((string)$m['tel'], -6)), 'status' => 1, 'isadmin' => 1, 'createtime' => time(),
        ]);
        \app\common\System::plog('官网会员注册商户 mid=' . $mid . ' bid=' . $bid . ' name=' . $name, $aid);
        return json(['status' => 1, 'msg' => $status == 1 ? '注册成功，商户已开通' : '注册成功，等待平台审核',
            'data' => ['bid' => $bid, 'name' => $name, 'status' => $status, 'admin_un' => $un, 'admin_pwd_init' => substr((string)$m['tel'], -6)]]);
    }

    /** 账号设置：修改密码（校验旧密码，与 otLogin 同款 md5） */
    public function otChangePwd()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        $old = (string)input('post.old'); $new = (string)input('post.new');
        if ($old === '' || $new === '') return json(['status' => 0, 'msg' => '请输入旧密码和新密码']);
        if (strlen($new) < 6) return json(['status' => 0, 'msg' => '新密码至少6位']);
        $m = Db::name('member')->where('id', $mid)->find();
        if (!$m) return json(['status' => 0, 'msg' => '会员不存在']);
        if (trim((string)$m['pwd']) === '') return json(['status' => 0, 'msg' => '该账号未设置密码（扫码/验证码注册），暂不支持修改']);
        if (md5($old) !== (string)$m['pwd']) return json(['status' => 0, 'msg' => '旧密码错误']);
        Db::name('member')->where('id', $mid)->update(['pwd' => md5($new)]);
        return json(['status' => 1, 'msg' => '密码已修改']);
    }

    /** 计费配置：ai_set.token_rate/token_multiplier */
    private function otBillingCfg()
    {
        $bid = NodeToolClient::currentBid();
        $set = $bid > 0 ? Db::name('ai_set')->where('aid', 1)->where('bid', $bid)->find() : null;
        if (!$set) $set = Db::name('ai_set')->where('aid', 1)->where('bid', 0)->find();
        return [
            'rate' => max(1, intval($set['token_rate'] ?? 1000)),
            'mult' => floatval($set['token_multiplier'] ?? 1.0) > 0 ? floatval($set['token_multiplier']) : 1.0,
        ];
    }

    /** 运行前预检估算token：默认文本模型按估算usage(50入/1000出)换算 */
    private function otEstimate()
    {
        $bid = NodeToolClient::currentBid();
        $set = $bid > 0 ? Db::name('ai_set')->where('aid', 1)->where('bid', $bid)->find() : null;
        if (!$set) $set = Db::name('ai_set')->where('aid', 1)->where('bid', 0)->find();
        $cfg = $this->otBillingCfg();
        $model = Db::name('ai_model')->where('aid', 1)->where('status', 1)
            ->where('model_id', $set['text_model'] ?? '')->find();
        if (!$model) $model = Db::name('ai_model')->where('aid', 1)->where('status', 1)->where('type', 'text')->order('sort desc,id asc')->find();
        if (!$model) return 1;
        $cost = \ai\AiHelper::calcTokenCost($model, ['_est_usage' => ['prompt_tokens' => 50, 'completion_tokens' => 1000]], 1, 0, $cfg['rate'], $cfg['mult']);
        return max(1, intval($cost['tokens']));
    }

    /** 消费预检：会员token余额≥估算才放行；不足返回need_recharge；管理员豁免 */
    public function otConsume()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        if (session('?ADMIN_LOGIN')) return json(['status' => 1, 'exempt' => 'admin']);
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        $m = Db::name('member')->where('id', $mid)->field('id,aid,ai_tokens,isfreeze')->find();
        if (!$m || intval($m['isfreeze']) == 1) return json(['status' => 0, 'need_login' => 1, 'msg' => '账号不可用']);
        $est = $this->otEstimate();
        $bal = intval($m['ai_tokens']);
        if ($bal < $est) {
            return json(['status' => 0, 'need_recharge' => 1, 'tokens' => $bal, 'estimate' => $est, 'msg' => 'Token余额不足']);
        }
        return json(['status' => 1, 'tokens' => $bal, 'estimate' => $est]);
    }

    /** 运行后结算：读引擎predictions实际用量×模型单价扣费（幂等，按job_id去重） */
    public function otSettle()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        if (session('?ADMIN_LOGIN')) return json(['status' => 1, 'exempt' => 'admin', 'charged' => 0]);
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0) return json(['status' => 0, 'need_login' => 1]);
        $jobId = trim((string)input('post.job_id'));
        if ($jobId === '' || !preg_match('/^[a-zA-Z0-9\-]{8,64}$/', $jobId)) return json(['status' => 0, 'msg' => 'job_id无效']);
        $dup = Db::name('ai_token_log')->where('uid', $mid)->where('module', 'ot_workbench')->where('task_id', $jobId)->where('tokens', '<>', 0)->find();
        if ($dup) return json(['status' => 1, 'charged' => 0, 'dup' => 1, 'tokens' => intval(Db::name('member')->where('id', $mid)->value('ai_tokens'))]);
        $cfg = $this->otBillingCfg();
        $rows = $this->otPredictions($jobId);
        $total = 0; $detail = [];
        foreach ($rows as $r) {
            if (($r['status'] ?? '') !== 'completed') continue;
            $tokens = $this->otPriceRow($r, $cfg);
            if ($tokens <= 0) continue;
            $total += $tokens;
            $detail[] = ['model' => $r['model'], 'tokens' => $tokens];
        }
        if ($total > 0) {
            $rs = \app\common\Member::addAiToken(1, $mid, -$total, 'consume', 'ot_workbench', NodeToolClient::currentBid(), 'AI工作台运行消费', $jobId, 'completed', json_encode($detail, JSON_UNESCAPED_UNICODE));
            if (is_array($rs) && isset($rs['status']) && $rs['status'] == 0) {
                return json(['status' => 0, 'need_recharge' => 1, 'tokens' => intval(Db::name('member')->where('id', $mid)->value('ai_tokens')), 'msg' => 'Token余额不足']);
            }
        }
        // 无可计费用量时不写0点占位记录，避免掩盖漏扣；待成本对账后重试结算
        return json(['status' => 1, 'charged' => $total, 'tokens' => intval(Db::name('member')->where('id', $mid)->value('ai_tokens'))]);
    }

    /** 按引擎 request_id 结算（rpc_response 兜底路径；查 predictions.request_id 后复用 otSettle 逻辑） */
    public function otSettleReq()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $rid = trim((string)input('post.request_id'));
        if ($rid === '' || strlen($rid) > 128) return json(['status' => 0, 'msg' => 'request_id无效']);
        $tok = NodeToolClient::engineToken(1, NodeToolClient::currentBid());
        $base = NodeToolClient::getStudioApiBase(1);
        if ($tok === '' || $base === '') return json(['status' => 0, 'msg' => '引擎不可用']);
        $ch = curl_init($base . '/trpc/generations.list?input=' . urlencode(json_encode(['json' => ['limit' => 500]])));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $d = json_decode((string)$raw, true);
        $gens = $d['result']['data']['generations'] ?? [];
        $ids = [];
        if (is_array($gens)) {
            foreach ($gens as $g) {
                if ((string)($g['request_id'] ?? '') === $rid && !empty($g['generation_id'])) $ids[] = $g['generation_id'];
            }
        }
        if (!$ids) return json(['status' => 1, 'charged' => 0, 'pending' => 1]);
        // 复用 otSettle：逐个 generation_id 结算（幂等）
        $charged = 0;
        foreach ($ids as $gid) {
            $_POST['job_id'] = $gid;
            request()->withPost(['job_id' => $gid]);
            $resp = $this->otSettle();
            $d = json_decode($resp->getContent(), true);
            if (is_array($d) && isset($d['charged'])) $charged += intval($d['charged']);
        }
        return json(['status' => 1, 'charged' => $charged]);
    }

    /** 服务端兜底结算：扫描本租户引擎已完成生成，未扣费的按 AI模型管理定价补扣（幂等） */
    private function otSweep($mid)
    {
        $bid = NodeToolClient::currentBid();
        $eu = Db::name('photo_engine_user')->where('aid', 1)->where('bid', $bid)->find();
        if (!$eu) return;
        $tok = NodeToolClient::engineToken(1, $bid);
        $base = NodeToolClient::getStudioApiBase(1);
        if ($tok === '' || $base === '') return;
        $ch = curl_init($base . '/trpc/generations.list?input=' . urlencode(json_encode(['json' => ['limit' => 500]])));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $d = json_decode((string)$raw, true);
        $gens = $d['result']['data']['generations'] ?? [];
        if (!is_array($gens)) return;
        $cfg = $this->otBillingCfg();
        $prefix = (string)$eu['engine_user_id'];
        foreach ($gens as $g) {
            if ((string)($g['status'] ?? '') !== 'completed') continue;
            $pid = (string)($g['project_id'] ?? '');
            if (strpos($pid, $prefix) === false) continue; // 仅本租户引擎用户的生成
            $gid = (string)($g['generation_id'] ?? '');
            if ($gid === '') continue;
            $dup = Db::name('ai_token_log')->where('uid', $mid)->where('module', 'ot_workbench')->where('task_id', $gid)->where('tokens', '<>', 0)->find();
            if ($dup) continue;
            $tokens = $this->otPriceRow($g, $cfg);
            if ($tokens > 0) {
                \app\common\Member::addAiToken(1, $mid, -$tokens, 'consume', 'ot_workbench', $bid, 'AI工作台运行消费(服务端结算)', $gid, 'completed', json_encode(['model' => $g['model'] ?? '', 'tokens' => $tokens], JSON_UNESCAPED_UNICODE));
            }
            // 成本未对账/无定价时不写0点占位，下一轮扫描重试
        }
    }

    /** 统一定价：文本按usage×官方价；图片按张×后台单价；视频按秒×后台单价；引擎真实成本(USD)兜底 */
    private function otPriceRow($g, $cfg)
    {
        $modelId = (string)($g['model'] ?? '');
        $model = Db::name('ai_model')->where('aid', 1)->where('model_id', $modelId)->find();
        $unit = (string)($g['billing_unit'] ?? '');
        $isVideo = $unit === 'second' || ($model && ($model['type'] ?? '') === 'video');
        $tokens = 0;
        if ($model) {
            if (($model['type'] ?? '') === 'text') {
                $usage = ['prompt_tokens' => intval($g['input_tokens'] ?? 0), 'completion_tokens' => intval($g['output_tokens'] ?? 0), 'total_tokens' => intval($g['total_tokens'] ?? 0)];
                $cost = \ai\AiHelper::calcTokenCost($model, ['response' => ['usage' => $usage]], 1, 0, $cfg['rate'], $cfg['mult']);
                $tokens = intval($cost['tokens']);
            } elseif ($isVideo) {
                $secs = floatval($g['quantity'] ?? 0);
                if ($secs <= 0) $secs = floatval($g['duration'] ?? 0);
                if ($secs <= 0 && floatval($g['unit_price'] ?? 0) > 0) $secs = floatval($g['cost']) / floatval($g['unit_price']);
                if ($secs > 0) $tokens = intval(round(floatval($model['charge_value']) * $cfg['rate'] * $cfg['mult'] * $secs));
            } else {
                $cnt = intval($g['quantity'] ?? 0);
                if ($cnt <= 0 && !empty($g['asset_ids']) && is_array($g['asset_ids'])) $cnt = count($g['asset_ids']);
                $cnt = max(1, $cnt);
                $cost = \ai\AiHelper::calcTokenCost($model, [], $cnt, 0, $cfg['rate'], $cfg['mult']);
                $tokens = intval($cost['tokens']);
            }
        }
        // 兜底：模型未入库/无定价/缺时长 → 引擎真实 provider 成本(USD) × 美元汇率 × token汇率
        if ($tokens <= 0 && floatval($g['cost'] ?? 0) > 0) {
            $tokens = max(1, intval(round(floatval($g['cost']) * 7.2 * $cfg['rate'] * $cfg['mult'])));
        }
        return $tokens;
    }

    /** 读引擎用量（generations.list HTTP + Bearer；站点 open_basedir 禁止直读 docker 卷 sqlite） */
    private function otPredictions($jobId)
    {
        $tok = NodeToolClient::engineToken(1, NodeToolClient::currentBid());
        $base = NodeToolClient::getStudioApiBase(1);
        if ($tok === '' || $base === '') return [];
        $ch = curl_init($base . '/trpc/generations.list?input=' . urlencode(json_encode(['json' => ['limit' => 500]])));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $d = json_decode((string)$raw, true);
        $gens = $d['result']['data']['generations'] ?? [];
        if (!is_array($gens)) return [];
        $rows = [];
        foreach ($gens as $g) {
            $gid = (string)($g['generation_id'] ?? '');
            $jid = (string)($g['job_id'] ?? '');
            // 前端部分钩子直接传 prediction.id（=generation_id），兼容匹配
            if ($gid !== $jobId && $jid !== $jobId) continue;
            $rows[] = [
                'id' => $gid, 'model' => (string)($g['model'] ?? ''), 'status' => (string)($g['status'] ?? ''),
                'cost' => $g['cost'] ?? null, 'quantity' => $g['quantity'] ?? null,
                'billing_unit' => $g['billing_unit'] ?? null, 'unit_price' => $g['unit_price'] ?? null,
                'asset_ids' => $g['asset_ids'] ?? [],
                'input_tokens' => $g['input_tokens'] ?? 0, 'output_tokens' => $g['output_tokens'] ?? 0,
                'total_tokens' => $g['total_tokens'] ?? (intval($g['input_tokens'] ?? 0) + intval($g['output_tokens'] ?? 0)),
            ];
        }
        return $rows;
    }

    /** 退出登录：清会员/管理员会话，302回工作台（未登录可浏览） */
    public function otLogout()
    {
        $sid = \think\facade\Session::getId();
        cache($sid . '_mid', null);
        Db::name('session')->where('session_id', $sid)->delete();
        if (session('?ADMIN_LOGIN')) {
            session('ADMIN_LOGIN', null); session('ADMIN_UID', null); session('ADMIN_AID', null);
            session('ADMIN_NAME', null); session('IS_ADMIN', null); session('BST_ID', null);
        }
        // 清自动登录 cookie，防退出后被 remember 复活
        foreach (['remember', 'username', 'password'] as $ck) {
            setcookie($ck, '', time() - 3600, '/');
        }
        header('Location: /'); die;
    }

    /** 工作流卡片→画布同源跳转：/editor/{id} 经边缘 map 分流到 .237 主引擎（桥接注入登录态） */
    public function otCanvas()
    {
        $id = trim((string)input('param.id', ''));
        if (!preg_match('/^[a-f0-9]{32}$/i', $id)) {
            header('Location: /'); die;
        }
        header('Location: /editor/' . $id); die;
    }

    /** 微信扫码后手机号绑定/自动注册并登录（AI工作台会员通道） */
    public function otWxBind()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $scene = trim((string)input('post.scene'));
        $tel = trim((string)input('post.tel'));
        if ($scene === '' || $tel === '') return json(['status' => 0, 'msg' => '参数错误']);
        if (!preg_match('/^1[3-9]\d{9}$/', $tel)) return json(['status' => 0, 'msg' => '请填写正确的手机号']);
        $sess = Db::name('photo_wxlogin_session')->where('scene', $scene)->find();
        if (!$sess || $sess['target'] !== 'member') return json(['status' => 0, 'msg' => '二维码已失效，请刷新']);
        if ($sess['expire_time'] < time() && intval($sess['status']) < 2) {
            return json(['status' => 0, 'msg' => '二维码已过期，请刷新']);
        }
        if (!in_array(intval($sess['status']), [1, 3], true)) {
            return json(['status' => 0, 'msg' => '请先用微信扫码']);
        }
        $unionid = (string)$sess['unionid'];
        $openid = (string)$sess['openid'];
        if ($unionid === '' && $openid === '') return json(['status' => 0, 'msg' => '未获取到微信身份，请重新扫码']);
        $aid = intval($sess['aid']);
        // 限流：scene 维度最多5次 + 手机号维度复用 pwd_login
        $rk = 'otwxbind_try_' . md5($scene);
        $tries = intval(cache($rk));
        if ($tries >= 5) return json(['status' => 0, 'msg' => '尝试次数过多，请刷新二维码重试']);
        cache($rk, $tries + 1, 300);
        $limit = function_exists('rate_limit_check') ? rate_limit_check('pwd_login', 0, $tel) : null;
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return json(['status' => 0, 'msg' => isset($limit['msg']) ? $limit['msg'] : '尝试次数过多，请稍后再试']);
        }
        // 越权检查：微信身份已绑其它会员则拒绝抢占
        $dup = null;
        if ($unionid !== '') $dup = Db::name('photo_wxbind')->where('aid', $aid)->where('target', 'member')->where('unionid', $unionid)->find();
        if (!$dup && $openid !== '') $dup = Db::name('photo_wxbind')->where('aid', $aid)->where('target', 'member')->where('mpopenid', $openid)->find();
        // 手机号对应会员：存在则绑定，不存在自动注册
        $member = Db::name('member')->where('aid', $aid)->where('tel', $tel)->find();
        $registered = 0;
        if (!$member) {
            $data = [
                'aid' => $aid, 'tel' => $tel,
                'nickname' => substr($tel, 0, 3) . '****' . substr($tel, -4),
                'sex' => 3, 'headimg' => PRE_URL . '/static/img/touxiang.png',
                'createtime' => time(), 'last_visittime' => time(),
                'platform' => 'h5', 'checkst' => 1, 'money' => 0, 'ai_tokens' => 0,
            ];
            $mid = Db::name('member')->insertGetId($data);
            $member = Db::name('member')->where('id', $mid)->find();
            $registered = 1;
        }
        if (intval($member['isfreeze']) == 1) return json(['status' => 0, 'msg' => '该手机号账号已被冻结']);
        $mid = intval($member['id']);
        if ($dup && intval($dup['target_id']) !== $mid) {
            return json(['status' => 0, 'msg' => '该微信已绑定其它账号，请解绑后再试']);
        }
        $now = time();
        if ($dup) {
            Db::name('photo_wxbind')->where('id', $dup['id'])->update([
                'unionid' => $unionid ?: $dup['unionid'], 'mpopenid' => $openid ?: $dup['mpopenid'],
                'account_name' => $member['nickname'], 'update_time' => $now,
            ]);
        } else {
            Db::name('photo_wxbind')->insert([
                'aid' => $aid, 'target' => 'member', 'unionid' => $unionid, 'mpopenid' => $openid,
                'target_id' => $mid, 'account_name' => $member['nickname'],
                'create_time' => $now, 'update_time' => $now,
            ]);
        }
        // 写会员登录态（与 loginMember 同款）
        $sid = \think\facade\Session::getId();
        $exists = Db::name('session')->where('aid', $aid)->where('session_id', $sid)->find();
        if ($exists) {
            Db::name('session')->where('aid', $aid)->where('session_id', $sid)->update(['mid' => $mid, 'login_time' => time()]);
        } else {
            Db::name('session')->insert(['aid' => $aid, 'session_id' => $sid, 'mid' => $mid, 'login_time' => time(), 'login_ip' => request()->ip()]);
        }
        cache($sid . '_mid', $mid, 7 * 86400);
        Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update(['status' => 2, 'bind_id' => $dup ? intval($dup['id']) : 0, 'msg' => '']);
        return json(['status' => 1, 'msg' => $registered ? '注册并登录成功' : '绑定并登录成功',
            'registered' => $registered, 'name' => $member['nickname'], 'mid' => $mid,
            'tokens' => intval($member['ai_tokens'])]);
    }
    /** 登录/注册弹窗：发送短信验证码（复用既有 Sms 通道 tmpl_smscode；60s/日5条限频） */
    public function otSmsSend()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $tel = trim((string)input('post.tel'));
        if (!preg_match('/^1[3-9]\d{9}$/', $tel)) return json(['status' => 0, 'msg' => '请填写正确的手机号']);
        if (intval(cache('ot_sms_last_' . $tel)) > time() - 60) return json(['status' => 0, 'msg' => '发送过于频繁，请60秒后再试']);
        if (intval(cache('ot_sms_day_' . $tel)) >= 5) return json(['status' => 0, 'msg' => '今日发送次数已达上限']);
        $limit = function_exists('rate_limit_check') ? rate_limit_check('admin_sendsms', 0, $tel) : null;
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return json(['status' => 0, 'msg' => isset($limit['msg']) ? $limit['msg'] : '发送过于频繁，请稍后再试']);
        }
        $code = (string)rand(100000, 999999);
        $rs = \app\common\Sms::send(1, $tel, 'tmpl_smscode', ['code' => $code]);
        // 既有 Sms::send 会把通道失败强制覆盖为 status=1，这里识别真实失败（error 键或失败文案），失败不写验证码
        $bad = !is_array($rs) || intval($rs['status']) != 1 || isset($rs['error'])
            || (isset($rs['msg']) && strpos((string)$rs['msg'], '失败') !== false);
        if ($bad) {
            $why = is_array($rs) ? (isset($rs['error']) ? $rs['error'] : (isset($rs['msg']) ? $rs['msg'] : '通道异常')) : '通道异常';
            return json(['status' => 0, 'msg' => '短信通道暂不可用（' . mb_substr((string)$why, 0, 60) . '），请使用微信扫码登录']);
        }
        cache('ot_sms_' . $tel, md5($tel . '-' . $code), 600);
        cache('ot_sms_last_' . $tel, time(), 60);
        cache('ot_sms_day_' . $tel, intval(cache('ot_sms_day_' . $tel)) + 1, 86400);
        return json(['status' => 1, 'msg' => '验证码已发送']);
    }

    /** 登录/注册弹窗：手机号+验证码登录，未注册手机号自动注册（与微信绑定注册同款） */
    public function otSmsLogin()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $tel = trim((string)input('post.tel'));
        $code = trim((string)input('post.code'));
        if (!preg_match('/^1[3-9]\d{9}$/', $tel)) return json(['status' => 0, 'msg' => '请填写正确的手机号']);
        if ($code === '') return json(['status' => 0, 'msg' => '请输入验证码']);
        $tries = intval(cache('ot_sms_try_' . $tel));
        if ($tries >= 5) return json(['status' => 0, 'msg' => '尝试次数过多，请重新获取验证码']);
        $stored = (string)cache('ot_sms_' . $tel);
        if ($stored === '' || md5($tel . '-' . $code) !== $stored) {
            cache('ot_sms_try_' . $tel, $tries + 1, 600);
            return json(['status' => 0, 'msg' => '验证码错误或已过期']);
        }
        cache('ot_sms_' . $tel, null);
        cache('ot_sms_try_' . $tel, null);
        $aid = 1;
        $member = Db::name('member')->where('aid', $aid)->where('tel', $tel)->find();
        $registered = 0;
        if (!$member) {
            $mid = Db::name('member')->insertGetId([
                'aid' => $aid, 'tel' => $tel,
                'nickname' => substr($tel, 0, 3) . '****' . substr($tel, -4),
                'sex' => 3, 'headimg' => PRE_URL . '/static/img/touxiang.png',
                'createtime' => time(), 'last_visittime' => time(),
                'platform' => 'h5', 'checkst' => 1, 'money' => 0, 'ai_tokens' => 0,
            ]);
            $member = Db::name('member')->where('id', $mid)->find();
            $registered = 1;
        }
        if (intval($member['isfreeze']) == 1) return json(['status' => 0, 'msg' => '该账号已被冻结']);
        $mid = intval($member['id']);
        $sid = \think\facade\Session::getId();
        $exists = Db::name('session')->where('aid', $aid)->where('session_id', $sid)->find();
        if ($exists) {
            Db::name('session')->where('aid', $aid)->where('session_id', $sid)->update(['mid' => $mid, 'login_time' => time()]);
        } else {
            Db::name('session')->insert(['aid' => $aid, 'session_id' => $sid, 'mid' => $mid, 'login_time' => time(), 'login_ip' => request()->ip()]);
        }
        cache($sid . '_mid', $mid, 7 * 86400);
        return json(['status' => 1, 'msg' => $registered ? '注册并登录成功' : '登录成功',
            'registered' => $registered, 'name' => trim((string)$member['nickname']), 'mid' => $mid,
            'tokens' => intval($member['ai_tokens'])]);
    }

    /** 协议设置（租户后台 系统设置→注册协议：admin_set_xieyi 开启状态/名称） */
    public function otAgreementCfg()
    {
        $row = Db::name('admin_set_xieyi')->where('aid', 1)->find();
        $on = $row && intval($row['status']) == 1;
        $name = $on && trim((string)$row['name']) !== '' ? trim((string)$row['name']) : '用户注册协议';
        $name2 = $on && trim((string)$row['name2']) !== '' ? trim((string)$row['name2']) : '隐私政策';
        $has2 = $on && trim(strip_tags((string)$row['content2'])) !== '';
        return json(['status' => 1, 'data' => ['enabled' => $on ? 1 : 0, 'name' => $name, 'name2' => $name2, 'has_privacy' => $has2 ? 1 : 0]]);
    }

    /** 用户协议与隐私政策公开页：读取租户后台注册协议开启状态与内容（type=1协议 type=2隐私政策） */
    public function otAgreement()
    {
        $type = intval(input('param.type', 1)) === 2 ? 2 : 1;
        $row = Db::name('admin_set_xieyi')->where('aid', 1)->find();
        $head = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>协议与政策 · 猫头音 OTOBot</title><style>body{font:14px/1.9 system-ui,"PingFang SC","Microsoft YaHei",sans-serif;color:#1f2329;background:#f7f8fa;margin:0}.wrap{max-width:760px;margin:0 auto;padding:32px 20px;background:#fff;min-height:100vh}h1{font-size:20px}h2{font-size:16px;margin-top:26px}p{color:#4e5969}img{max-width:100%}</style></head><body><div class="wrap">';
        $tail = '</div></body></html>';
        if (!$row || intval($row['status']) != 1) {
            return response($head . '<h1>协议暂未开启</h1><p>管理员尚未开启用户注册协议，请稍后再试或联系平台客服。</p>' . $tail, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        if ($type === 2) {
            $title = trim((string)$row['name2']) !== '' ? trim((string)$row['name2']) : '隐私政策';
            $content = (string)$row['content2'];
        } else {
            $title = trim((string)$row['name']) !== '' ? trim((string)$row['name']) : '用户注册协议';
            $content = (string)$row['content'];
        }
        if (trim(strip_tags($content)) === '') {
            return response($head . '<h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1><p>内容待管理员在后台「系统设置→注册协议」填写。</p>' . $tail, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        // 后台富文本原样渲染（与既有 C 端协议展示同源）；仅剥离 script/iframe/on* 事件属性防注入
        $content = preg_replace('/<\s*(script|iframe)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $content);
        $content = preg_replace('/<\s*(script|iframe)\b[^>]*\/?\s*>/is', '', $content);
        $content = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/is', '', $content);
        $html = $head . '<h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>' . $content . $tail;
        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** 充值套餐列表（ai_token_package） */
    public function otPackages()
    {
        $list = Db::name('ai_token_package')->where('aid', 1)->where('status', 1)
            ->order('sort desc,id desc')->field('id,name,tokens,price,description')->select()->toArray();
        return json(['status' => 1, 'packages' => $list, 'token_rate' => $this->otBillingCfg()['rate']]);
    }

    /** 会员购买流量包：套餐或自定义金额→ai_token_order+支付单→H5支付 */
    public function otBuy()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        $packageId = intval(input('post.package_id', 0));
        $money = floatval(input('post.money', 0));
        $cfg = $this->otBillingCfg();
        if ($packageId > 0) {
            $pk = Db::name('ai_token_package')->where('aid', 1)->where('id', $packageId)->where('status', 1)->find();
            if (!$pk) return json(['status' => 0, 'msg' => '套餐不存在或已下架']);
            $tokens = intval($pk['tokens']); $price = floatval($pk['price']); $name = $pk['name'];
        } else {
            if ($money < 0.01) return json(['status' => 0, 'msg' => '充值金额必须大于0']);
            $price = round($money, 2); $tokens = intval(round($price * $cfg['rate'])); $name = '自定义充值';
            $packageId = 0;
        }
        $ordernum = date('ymdHis') . '1' . rand(1000, 9999);
        $orderid = Db::name('ai_token_order')->insertGetId([
            'aid' => 1, 'bid' => 0, 'uid' => $mid, 'package_id' => $packageId, 'package_name' => $name,
            'tokens' => $tokens, 'price' => $price, 'ordernum' => $ordernum, 'status' => 0, 'createtime' => time(),
        ]);
        $payorderid = \app\model\Payorder::createorder(1, 0, $mid, 'ai_token', $orderid, $ordernum, 'AI Token充值', $price);
        return json(['status' => 1, 'orderid' => $orderid, 'payorderid' => $payorderid, 'tokens' => $tokens, 'price' => $price]);
    }
    /**
     * 解析 token：校验登录态 → 按 aid 复用/签发引擎用户 token
     * @return array
     */
    private function resolveToken()
    {
        // 登录态双通道（同一租户隔离模型）：
        //   1) 后台管理员：session ADMIN_LOGIN / ADMIN_AID / ADMIN_NAME
        //   2) 商城会员：cache(sessionid.'_mid') → ddwx_member(id, aid, nickname)
        //      —— 与 ApiIndex / PhotoWxLogin::loginMember 写入的会员登录态完全一致，不另造轮子。
        // 两者都解析出 (aid, displayName) 后，共用下面「按 aid 签发 aid_{aid} 引擎 token」的逻辑，
        // 因此会员进入的是自己所属租户的工作台，与其它租户严格隔离。
        $aid = 0;
        $displayName = '';
        // 用户区真实资料：source=admin|member，headimg 为空则前端回退首字符头像
        $userInfo = ['source' => 'admin', 'name' => '', 'headimg' => '', 'mid' => 0];
        if (session('?ADMIN_LOGIN')) {
            $aid = intval(session('ADMIN_AID'));
            // 展示名与后台登录态一致：优先 ADMIN_NAME（登录页写入 admin_user.un），兜底登录标识
            $displayName = trim((string)session('ADMIN_NAME'));
            if ($displayName === '') {
                $displayName = trim((string)session('ADMIN_LOGIN'));
            }
            $userInfo = ['source' => 'admin', 'name' => $displayName, 'headimg' => '', 'mid' => 0];
        } else {
            $sessionid = \think\facade\Session::getId();
            $mid = intval(cache($sessionid . '_mid'));
            if ($mid > 0) {
                // 只取展示需要的字段，避免手机号/真实姓名等敏感信息下发到前端脚本
                $member = Db::name('member')->where('id', $mid)
                    ->field('id,aid,nickname,headimg,isfreeze')->find();
                if ($member && intval($member['aid']) > 0 && intval($member['isfreeze']) != 1) {
                    $aid = intval($member['aid']);
                    $displayName = trim((string)$member['nickname']);
                    if ($displayName === '') {
                        $displayName = '会员' . $mid;
                    }
                    $headimg = trim((string)$member['headimg']);
                    // 头像只接受 http(s) 绝对地址，防止异常数据注入 javascript: 等危险协议
                    if ($headimg !== '' && !preg_match('#^https?://#i', $headimg)) {
                        $headimg = '';
                    }
                    $userInfo = [
                        'source' => 'member', 'name' => $displayName,
                        'headimg' => $headimg, 'mid' => intval($member['id']),
                    ];
                }
            }
        }
        if ($aid <= 0) {
            return ['status' => -1, 'msg' => '请先登录'];
        }
        if ($displayName === '') {
            $displayName = '账号' . $aid;
            $userInfo['name'] = $displayName;
        }

        $force = intval(input('param.force', 0)) === 1;

        // 商户上下文 bid：管理员取 ADMIN_BID；会员取会话/入口 bid（C端会员归平台，bid 由入口决定）
        $bid = NodeToolClient::currentBid();

        $cfg = NodeToolClient::getConfig($aid);
        if (!$cfg || empty($cfg['nodetool_url'])) {
            return ['status' => -3, 'msg' => '引擎未配置'];
        }
        $base = rtrim($cfg['nodetool_url'], '/');

        $username = $bid > 0 ? 'aid_' . $aid . '_bid_' . $bid : 'aid_' . $aid;
        $now = time();

        $row = Db::name('photo_engine_user')->where('aid', $aid)->where('bid', $bid)->find();

        // 命中缓存映射：先探测 token 是否仍被引擎认可。
        // 运维 resetToken / 引擎 users.json 重建会让旧 token 失效，若不探测会导致该 aid 全量 401。
        if ($row && $row['status'] == 1 && !empty($row['token']) && !$force
            && $this->verifyEngineToken($base, $row['token'])) {
            return [
                'status' => 1, 'token' => $row['token'], 'aid' => $aid, 'bid' => $bid,
                'username' => $username, 'engine_user_id' => $row['engine_user_id'], 'cached' => 1,
                'display_name' => $displayName, 'user_info' => $userInfo,
            ];
        }

        $method = ($row && !empty($row['engine_user_id'])) ? 'users.resetToken' : 'users.create';
        $resp = $this->trpcCall($base, $method, ['username' => $username, 'role' => 'user']);
        $token = isset($resp['result']['data']['token']) ? $resp['result']['data']['token'] : '';
        // create 报"已存在"（如历史遗留用户未登记映射）→ 用 resetToken 兜底复用
        if ($token === '' && $method === 'users.create'
            && isset($resp['error']['message']) && stripos($resp['error']['message'], 'already exists') !== false) {
            $resp = $this->trpcCall($base, 'users.resetToken', ['username' => $username]);
            $token = isset($resp['result']['data']['token']) ? $resp['result']['data']['token'] : '';
        }
        if ($token === '') {
            $msg = isset($resp['error']['message']) ? $resp['error']['message'] : '引擎签发token失败';
            return ['status' => -4, 'msg' => '引擎签发失败:' . mb_substr($msg, 0, 120)];
        }
        $engineUid = isset($resp['result']['data']['user_id']) ? $resp['result']['data']['user_id'] : $username;

        $save = [
            'aid' => $aid, 'bid' => $bid, 'username' => $username, 'engine_user_id' => $engineUid,
            'token' => $token, 'status' => 1, 'updated_at' => $now,
        ];
        if ($row) {
            Db::name('photo_engine_user')->where('aid', $aid)->where('bid', $bid)->update($save);
        } else {
            $save['created_at'] = $now;
            Db::name('photo_engine_user')->insert($save);
        }

        return [
            'status' => 1, 'token' => $token, 'aid' => $aid, 'bid' => $bid,
            'username' => $username, 'engine_user_id' => $engineUid, 'cached' => 0,
            'display_name' => $displayName, 'user_info' => $userInfo,
        ];
    }

    /**
     * 渲染同步注入脚本
     */
    private function renderJs($result, $fromurl)
    {
        if ($result['status'] !== 1) {
            // AI工作台门禁：未登录可浏览（guest只读token）；写操作/运行触发登录卡片
            return $this->otGateJs(0, '', $fromurl);
        }
        $token = json_encode($result['token']);
        $aid = intval($result['aid']);
        // 顶栏用户信息区：读取登录后解析出的真实资料（会员=昵称+headimg，管理员=后台账号名）
        $ui = isset($result['user_info']) && is_array($result['user_info']) ? $result['user_info'] : [];
        $displayName = isset($ui['name']) ? trim((string)$ui['name']) : '';
        if ($displayName === '') {
            $displayName = isset($result['display_name']) ? (string)$result['display_name'] : ('账号' . $aid);
        }
        $headimg = isset($ui['headimg']) ? trim((string)$ui['headimg']) : '';
        $initial = mb_strtoupper(mb_substr($displayName, 0, 1));
        if ($initial === '') { $initial = '用'; }
        $jsonFlag = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $nameJs = json_encode($displayName, $jsonFlag);
        $initJs = json_encode($initial, $jsonFlag);
        $avatarJs = json_encode($headimg, $jsonFlag);
        // 会员中心真实入口（uniapp H5 hash 路由，同域 PHPSESSID 自动同步登录态）
        $links = [
            ['label' => '模板中心', 'url' => '/ot/'],
            ['label' => '订单中心', 'url' => '/h5/#/pagesExt/order/orderlist'],
            ['label' => '个人信息', 'url' => '/h5/#/pages/my/usercenter'],
        ];
        // 平台管理员：追加后台管理入口（会员不显示）
        if (isset($ui['source']) && $ui['source'] === 'admin') {
            $links[] = ['label' => '后台管理', 'url' => '/?s=/Backstage/index'];
        }
        $linksJs = json_encode($links, $jsonFlag);
        // 样式：头像用真图(<img>)，无图回退首字符圆形；点击用户区弹出下拉菜单
        $userCss = '.{C}{position:relative;display:inline-flex;align-items:center;gap:6px;height:28px;'
            . 'padding:0 4px 0 0;margin-left:2px;border-radius:6px;color:#f7f8f8;'
            . 'font-size:12px;line-height:1;white-space:nowrap;user-select:none;cursor:pointer;}'
            . '.{A}{display:inline-flex;align-items:center;justify-content:center;overflow:hidden;'
            . 'width:24px;height:24px;flex:0 0 auto;border-radius:50%;'
            . 'background:linear-gradient(135deg,#6d5efc,#37c2f0);color:#fff;'
            . 'font-size:11px;font-weight:600;line-height:1;}'
            . '.{A} img{width:100%;height:100%;object-fit:cover;display:block;}'
            . '.{N}{max-width:140px;overflow:hidden;text-overflow:ellipsis;}'
            . '.{M}{display:none;position:absolute;top:32px;right:0;min-width:132px;'
            . 'background:#fff;color:#333;border-radius:8px;box-shadow:0 6px 24px rgba(0,0,0,.18);'
            . 'padding:4px 0;z-index:99999;}'
            . '.{M}.{MO}{display:block;}'
            . '.{M} a{display:block;padding:9px 16px;color:#333;text-decoration:none;font-size:12px;line-height:1.4;}'
            . '.{M} a:hover{background:#f2f4f8;}'
            . '@media(max-width:768px){.{N}{display:none;}.{C}{padding:0;margin-left:0;}}';
        $cssJs = json_encode($userCss, $jsonFlag);
        // 脚本内容：设置全局 token，hook fetch 与 WebSocket，对引擎请求注入 Bearer
        return '(function(){'
            . 'window.__NT_AUTH_TOKEN__=' . $token . ';'
            . 'window.__NT_AUTH_AID__=' . $aid . ';'
            // fresh：清工作台持久化标签页，重载后必回「你想创建什么」创作首页（防 SPA 恢复旧编辑/结果视图）
            . '(function(){var q0=new URLSearchParams(location.search);if(q0.get("fresh")&&q0.get("embed")){try{localStorage.removeItem("workspace-tabs-storage");}catch(e){}q0.delete("fresh");history.replaceState(null,"",location.pathname+(q0.toString()?"?"+q0.toString():""));location.reload();return;}})();'
            // 创作子菜单深链：/workspace?mode=xx → 复用工作台 UI 设置 composer 模式
            . '(function(){var mm=new URLSearchParams(location.search).get("mode");if(!mm)return;'
            . 'var L={chat:"聊天",image:"生成图像",image_edit:"编辑图像",video:"生成视频",image_to_video:"让图像动起来",reference_to_video:"参考图生成视频",retake:"重拍",extend:"延长",audio:"朗读",music:"生成音乐",audio_to_video:"音频生成视频",motion_control:"动作控制"};'
            . 'var label=L[mm];if(!label)return;var tries=0;'
            . 'function findTrigger(){var bs=document.querySelectorAll("button");for(var i=0;i<bs.length;i++){var t=(bs[i].textContent||"").trim();if(/^(聊天|生成图像|编辑图像|生成视频|让图像动起来|参考图生成视频|重拍|延长|朗读|生成音乐)$/.test(t))return bs[i];}return null;}'
            . 'function apply(){tries++;var trig=findTrigger();if(trig){trig.click();setTimeout(function(){var its=document.querySelectorAll("[role=menuitem],[role=option],li");for(var i=0;i<its.length;i++){var t=(its[i].textContent||"").trim();if(t===label||t.indexOf(label)===0){its[i].click();return;}}},150);return;}if(tries<40)setTimeout(apply,300);}'
            . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",function(){setTimeout(apply,500)});else setTimeout(apply,500);})();'
            // 内嵌模式：隐藏工作台左栏/顶栏，只留主内容；明暗随父页（模板三）主题
            . '(function(){var q=new URLSearchParams(location.search);var theme=q.get("theme");var embed=q.get("embed");'
            . 'function setTheme(t){if(!t)return;try{localStorage.setItem("mui-mode",t);localStorage.setItem("mui-color-scheme",t);}catch(e){}'
            . 'var r=document.documentElement;r.classList.remove("dark","light");r.classList.add(t);if(document.body){document.body.classList.remove("dark","light");document.body.classList.add(t);}}'
            . 'if(theme)setTheme(theme);'
            . 'if(embed){var st=document.createElement("style");st.textContent=".panel-left-container,.tab-rail,.nl-rail,.rail-app-logo,.workspace-tabbar,.panel-tabbar,.mobile-rail-launcher{display:none!important}.workspace-main,.workspace-center,.workspace-content{margin-left:0!important;padding-left:0!important;width:100%!important;max-width:100%!important}html,body{height:100%!important;overflow:hidden!important}#root,.workspace-shell,.workspace-main{height:100%!important;overflow:hidden!important}.workspace-center,.workspace-content{height:100%!important;overflow-y:auto!important}html.light body,html.light #root,html.light .workspace-shell,html.light .workspace-main,html.light .workspace-center,html.light .workspace-content{background:#f7f8fa!important}html.dark body,html.dark #root,html.dark .workspace-shell,html.dark .workspace-main,html.dark .workspace-center,html.dark .workspace-content{background:#14181b!important}";'
            . 'function inj(){(document.head||document.documentElement).appendChild(st);}if(document.head)inj();else document.addEventListener("DOMContentLoaded",inj);}'
            . 'window.addEventListener("message",function(ev){var d=ev.data;if(d&&d.type==="ot-theme")setTheme(d.theme);});})();'
            // storage 直链重写：img/video/audio 无法带 Bearer → 经 assetProxy 同源代理（服务端带 token）
            . '(function(){function rw(u){if(typeof u!=="string"||u.indexOf("/api/storage/")!==0||u.indexOf("file=")>=0)return u;var k=u.slice("/api/storage/".length).split("?")[0];return "/index.php?s=/ApiPhoto/assetProxy&aid="+(window.__NT_AUTH_AID__||1)+"&file="+encodeURIComponent(k);}'
            . 'function fix(el){var s=el.getAttribute&&el.getAttribute("src");if(s&&s.indexOf("/api/storage/")===0)el.setAttribute("src",rw(s));}'
            . 'function scan(n){if(!n||n.nodeType!==1)return;if(n.tagName==="IMG"||n.tagName==="VIDEO"||n.tagName==="AUDIO"||n.tagName==="SOURCE")fix(n);if(n.querySelectorAll){var l=n.querySelectorAll("img[src],video[src],audio[src],source[src]");for(var i=0;i<l.length;i++)fix(l[i]);}}'
            . 'var mo=new MutationObserver(function(ms){for(var i=0;i<ms.length;i++){var m=ms[i];if(m.type==="attributes"){fix(m.target);}else{for(var j=0;j<m.addedNodes.length;j++)scan(m.addedNodes[j]);}}});'
            . 'function start(){scan(document.documentElement);mo.observe(document.documentElement,{subtree:true,childList:true,attributes:true,attributeFilter:["src"]});}'
            . 'if(document.documentElement)start();else document.addEventListener("DOMContentLoaded",start);})();'
            // 程序化图像加载拦截（Sketch 测量等 new Image()/setAttribute/XHR 不走 DOM observer）
            . '(function(){function rw2(u){if(typeof u!=="string"||u.indexOf("/api/storage/")!==0)return u;var k=u.slice(13).split("?")[0];return "/index.php?s=/ApiPhoto/assetProxy&aid="+(window.__NT_AUTH_AID__||1)+"&file="+encodeURIComponent(k);}'
            . 'try{var d=Object.getOwnPropertyDescriptor(HTMLImageElement.prototype,"src");if(d&&d.set){Object.defineProperty(HTMLImageElement.prototype,"src",{configurable:true,get:d.get,set:function(v){d.set.call(this,rw2(v));}});}}catch(e){}'
            . 'try{var sa=Element.prototype.setAttribute;Element.prototype.setAttribute=function(n,v){if(n==="src"&&this.tagName&&/^(IMG|VIDEO|AUDIO|SOURCE)$/.test(this.tagName))v=rw2(v);return sa.call(this,n,v);};}catch(e){}'
            . 'try{var xo=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(m,u){if(typeof u==="string"&&u.indexOf("/api/storage/")===0)u=rw2(u);return xo.apply(this,[m,u].concat([].slice.call(arguments,2)));};}catch(e){}'
            . '})();'
            . 'var T=window.__NT_AUTH_TOKEN__;'
            . 'function isEngine(u){try{var a=document.createElement("a");a.href=u;'
            . 'var p=a.pathname||"";return /^\/(api|trpc|ws|stream)(?:\/|$)/.test(p)}catch(e){return false}}'
            . 'var of=window.fetch;'
            . 'window.fetch=function(input,init){'
            . 'var u=(typeof input==="string")?input:(input&&input.url)||"";'
            . 'if(isEngine(u)){init=init||{};var h={};'
            . 'var eh=init.headers;'
            . 'if(eh){if(eh instanceof Headers){eh.forEach(function(v,k){h[k]=v})}else if(Array.isArray(eh)){eh.forEach(function(x){h[x[0]]=x[1]})}else{for(var k in eh){h[k]=eh[k]}}}'
            . 'h["Authorization"]="Bearer "+T;init.headers=h;'
            . 'if(input&&typeof input==="object"&&!(input instanceof Request)){try{input.headers=h}catch(e){}}}'
            . 'return of.apply(this,arguments)};'
            // 交易闭环（登录分支）：报价确认 → 提交 → 完成结算扣点
            . 'var OT_ADM=' . (isset($ui['source']) && $ui['source'] === 'admin' ? '1' : '0') . ';'
            . 'function otJ(u,b){return fetch(u,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(b||{})}).then(function(r){return r.json()})}'
            . 'function otSettle2(id){if(!id||OT_ADM)return;console.log("[ot-settle]",id);otJ("/index.php?s=/photo_auth/otSettle&aid=1",{job_id:id}).then(function(r){console.log("[ot-settle-resp]",JSON.stringify(r))}).catch(function(e){console.log("[ot-settle-err]",String(e))})}'
            . 'function otCard2(html){var old=document.getElementById("ot-confirm-mask");if(old)old.remove();'
            . 'var mk=document.createElement("div");mk.id="ot-confirm-mask";mk.style.cssText="position:fixed;inset:0;background:rgba(4,10,14,.62);z-index:99998;display:flex;align-items:center;justify-content:center";'
            . 'var cd=document.createElement("div");cd.style.cssText="background:#1d2327;border:1px solid rgba(39,255,249,.25);border-radius:14px;max-width:380px;width:92%;padding:20px 22px;color:#e8edee;font:13.5px/1.7 system-ui,sans-serif;box-shadow:0 20px 60px rgba(0,0,0,.5)";'
            . 'cd.innerHTML=html;mk.appendChild(cd);document.body.appendChild(mk);return cd}'
            . 'function otSidePay(q){var old=document.getElementById("ot-pay-side");if(old)old.remove();'
            . 'var sd=document.createElement("div");sd.id="ot-pay-side";sd.style.cssText="position:fixed;top:0;right:0;bottom:0;width:340px;max-width:92vw;background:#1d2327;border-left:1px solid rgba(39,255,249,.25);box-shadow:-12px 0 40px rgba(0,0,0,.5);z-index:99998;padding:22px;color:#e8edee;font:13.5px/1.7 system-ui,sans-serif;animation:otside .22s ease";'
            . 'var st=document.createElement("style");st.textContent="@keyframes otside{from{transform:translateX(100%)}to{transform:none}}";document.head.appendChild(st);'
            . 'sd.innerHTML="<div style=\\"display:flex;align-items:center;margin-bottom:14px\\"><b style=\\"font-size:16px;color:#f7f8f8;flex:1\\">AI点数不足</b><span id=\\"ot-pay-x\\" style=\\"cursor:pointer;color:#8b979e;font-size:18px;padding:0 4px\\">✕</span></div>"'
            . '+"<div style=\\"color:#b9c4c9;margin-bottom:14px\\">本次预计消耗 <b style=\\"color:#27FFF9\\">"+Number(q.need).toLocaleString()+" 点</b><br>当前余额 "+Number(q.balance).toLocaleString()+" 点<br>还需充值 <b style=\\"color:#ff7a6b\\">"+Math.max(0,q.need-q.balance).toLocaleString()+" 点</b></div>"'
            . '+"<button id=\\"ot-pay-go\\" style=\\"width:100%;background:linear-gradient(135deg,#27FFF9,#0fd8cf);color:#061824;border:none;border-radius:10px;padding:11px;font-size:14px;font-weight:700;cursor:pointer\\">去充值</button>"'
            . '+"<div style=\\"color:#8b979e;font-size:12px;margin-top:10px\\">充值完成后回到本页重新提交即可。</div>";'
            . 'document.body.appendChild(sd);'
            . 'sd.querySelector("#ot-pay-x").onclick=function(){sd.remove()};'
            . 'sd.querySelector("#ot-pay-go").onclick=function(){window.open("/h5/#/pagesExt/recharge/recharge","_blank")};}'
            . 'window.otSidePay=otSidePay;'
            . 'function otQuoteGate(proceed,quote){if(OT_ADM){proceed();return}quote=quote||{};'
            . 'otJ("/index.php?s=/ApiPhoto/modelQuote&aid=1",{model_id:quote.model||"",kind:quote.kind||"image",count:quote.count||1,duration:quote.duration||0}).then(function(r){'
            . 'if(r.status!==1||!r.data){proceed();return}var q=r.data;'
            . 'var fmt=function(n){return Number(n||0).toLocaleString()+" 点"};'
            . 'if(q.enough){window.__otPendingReq=(window.__otPendingReq||0)+1;if(window.otProgStart)window.otProgStart();proceed();}'
            . 'else{otSidePay(q)}'
            . '}).catch(function(){proceed()})}'
            . '(function(){try{var d=sessionStorage.getItem("ot_draft")||localStorage.getItem("ot_draft");if(!d)return;var n=0;function tf(){n++;var els=document.querySelectorAll("textarea,[contenteditable=true],[role=textbox]");for(var i=0;i<els.length;i++){var el=els[i];if(el.offsetParent===null)continue;if(el.tagName==="TEXTAREA"){var st=Object.getOwnPropertyDescriptor(window.HTMLTextAreaElement.prototype,"value").set;st.call(el,d);}else{el.focus();el.innerText=d;}el.dispatchEvent(new Event("input",{bubbles:true}));sessionStorage.removeItem("ot_draft");localStorage.removeItem("ot_draft");return}if(n<30)setTimeout(tf,400)}setTimeout(tf,600);}catch(e){}})();'
            . 'var NativeWS=window.WebSocket;'
            . 'window.WebSocket=function(url,protocols){'
            . 'if(isEngine(url)){try{var u=new URL(url,location.href);u.searchParams.set("api_key",T);'
            . 'var s=protocols!==undefined?new NativeWS(u.toString(),protocols):new NativeWS(u.toString());'
            . 's.addEventListener("open",function(){try{var rf=sessionStorage.getItem("ot_pending_fetch");if(rf){sessionStorage.removeItem("ot_pending_fetch");var pf=JSON.parse(rf);if(pf&&pf.u&&Date.now()-pf.ts<600000){setTimeout(function(){fetch(pf.u,{method:pf.m||"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","Authorization":"Bearer "+T},body:pf.b||"{}"}).catch(function(){})},500);}}'
            . 'var raw=sessionStorage.getItem("ot_pending_cmd");if(!raw)return;sessionStorage.removeItem("ot_pending_cmd");'
            . 'var p=JSON.parse(raw);if(!p||!p.b64||Date.now()-p.ts>600000)return;var bin=atob(p.b64);var payload;'
            . 'if(p.str){payload=decodeURIComponent(escape(bin))}else{var u8=new Uint8Array(bin.length);for(var i=0;i<bin.length;i++)u8[i]=bin.charCodeAt(i);payload=u8.buffer}'
            . 'var jm=null;try{jm=(typeof payload==="string")?JSON.parse(payload):(window.__otMP2&&window.__otMP2!=="l"?window.__otMP2.unpack(new Uint8Array(payload)):null)}catch(e){}'
            . 'if(jm&&jm.data){delete jm.data.thread_id;delete jm.data.project_id}'
            . 'if(typeof payload==="string"){payload=JSON.stringify(jm)}else if(window.__otMP2&&window.__otMP2!=="l"){payload=window.__otMP2.pack(jm)}'
            . 'setTimeout(function(){s.send(payload)},400);}catch(e){}});'
            . 'var os2=s.send.bind(s);s.send=function(data){var cmd=null,quote={};'
            . 'if(typeof data==="string"){try{var jm=JSON.parse(data)||{};cmd=jm.command;var jd=jm.data||{};quote={model:jd.model||"",kind:jd.mode||"image",count:jd.variations||1,duration:jd.duration||0}}catch(e){}}'
            . 'else if(window.__otMP2&&window.__otMP2!=="l"){try{var dm=window.__otMP2.unpack(new Uint8Array(data))||{};cmd=dm.command;var dd=dm.data||{};quote={model:dd.model||"",kind:dd.mode||"image",count:dd.variations||1,duration:dd.duration||0}}catch(e){}}'
            . 'if(cmd==="run_job"||cmd==="generate_media"||cmd==="chat_message"){try{var els=document.querySelectorAll("textarea,[contenteditable=true],[role=textbox]");for(var ti=0;ti<els.length;ti++){var vv=(els[ti].tagName==="TEXTAREA")?els[ti].value:(els[ti].innerText||"");if(vv&&vv.trim()){sessionStorage.setItem("ot_draft",vv);localStorage.setItem("ot_draft",vv);break}}}catch(e){}'
            . 'if(cmd==="chat_message")quote.kind="chat";otQuoteGate(function(){os2(data)},quote);return}'
            . 'return os2(data)};'
            . 's.addEventListener("message",function(ev){if(typeof ev.data==="string"){try{var jm2=JSON.parse(ev.data);if(jm2&&jm2.type==="job_update"&&jm2.job_id&&(jm2.status==="completed"||jm2.status==="failed"))otSettle2(jm2.job_id)}catch(e){}return}'
            . 'if(!window.__otMP2){window.__otMP2="l";import("/static/ot_msgpack.js").then(function(mp){window.__otMP2={unpack:mp.r}}).catch(function(){window.__otMP2=null});return}'
            . 'if(window.__otMP2==="l"||!window.__otMP2)return;'
            . 'try{var m=window.__otMP2.unpack(new Uint8Array(ev.data));if(!m)return;'
            . 'if(m.type==="prediction"&&m.id&&window.otProgUpd)window.otProgUpd(m);'
            . 'if(m.type==="resource_change"&&m.resource_type==="prediction"&&m.resource&&m.resource.id){if(window.otProgUpd)window.otProgUpd(m.resource);if(m.resource.status==="completed")otSettle2(m.resource.id)}'
            . 'if(m.type==="rpc_response"&&m.command==="generate_media"&&m.result&&m.result.asset_ids&&m.result.asset_ids.length){var ids=m.result.asset_ids;'
            . 'fetch("/trpc/assets.list?input="+encodeURIComponent(JSON.stringify({json:{page_size:20}})),{credentials:"same-origin",headers:{Authorization:"Bearer "+T}}).then(function(r){return r.json()}).then(function(d){var as=(d&&d.result&&d.result.data&&d.result.data.assets)||[];var done={};for(var i=0;i<as.length;i++){var g=as[i].metadata&&as[i].metadata.generation_id;if(g&&ids.indexOf(as[i].id)>=0&&!done[g]){done[g]=1;otSettle2(g)}}}).catch(function(){})}'
            . 'if(m.type==="rpc_response"&&m.error&&(m.command==="generate_media"||m.command==="chat_message")&&window.otProgFail)window.otProgFail(String(m.error.message||"生成失败"));'
            . 'if(m.type==="rpc_response"&&m.command==="generate_media"&&m.result&&window.__otPendingReq>0){window.__otPendingReq--;var rid=m.request_id||m.result.request_id;'
            . 'if(rid){setTimeout(function(){otJ("/index.php?s=/photo_auth/otSettleReq&aid=1",{request_id:String(rid)}).catch(function(){})},4000)}}'
            . '}catch(e){}});'
            . 'return s}catch(e){}}'
            . 'return protocols!==undefined?new NativeWS(url,protocols):new NativeWS(url)};'
            . 'window.WebSocket.prototype=NativeWS.prototype;'
            . 'window.WebSocket.OPEN=NativeWS.OPEN;window.WebSocket.CLOSED=NativeWS.CLOSED;'
            . 'window.WebSocket.CONNECTING=NativeWS.CONNECTING;window.WebSocket.CLOSING=NativeWS.CLOSING;'
            . '})();'
            // ===== 提交按钮旁实时价格徽标（切换模型/参数即按 AI模型管理定价刷新）=====
            . '(function(){window.__otPriceIIFE=1;var MODELS=null,cache={},lastKey="",badge=null;'
            . 'function loadModels(){if(MODELS)return Promise.resolve(MODELS);'
            . 'return fetch("/trpc/models.all?input="+encodeURIComponent(JSON.stringify({json:[]})),{credentials:"same-origin",headers:{Authorization:"Bearer "+T}}).then(function(r){return r.json()}).then(function(d){MODELS={};var rows=(d&&d.result&&d.result.data)||[];rows.forEach(function(m){var nm=String(m.name||m.id).toLowerCase();MODELS[nm]=m;MODELS[String(m.id).toLowerCase()]=m;MODELS[nm.replace(/[^a-z0-9.]/g,"")]=m;MODELS[String(m.id).toLowerCase().replace(/[^a-z0-9.]/g,"")]=m});return MODELS}).catch(function(){return null})}'
            . 'function findComposer(){var ta=document.querySelector("textarea[placeholder*=\\"描述你想创建\\"],textarea[placeholder*=\\"聊天提示\\"],textarea[placeholder*=\\"随便问\\"]");if(!ta)return null;var el=ta;for(var i=0;i<6&&el;i++){el=el.parentElement;if(el&&el.querySelectorAll("button").length>=3)return el}return null}'
            . 'function placeBadge(comp,text,cls){if(!badge||!badge.isConnected){badge=document.createElement("span");badge.id="ot-price-badge";badge.style.cssText="font-size:12px;margin-right:8px;white-space:nowrap;color:#8b979e";}'
            . 'badge.textContent=text;badge.style.color=cls==="err"?"#ff7a6b":(cls==="ok"?"#27FFF9":"#8b979e");'
            . 'var ctrl=null;var spans=comp.querySelectorAll("span,div");for(var i=0;i<spans.length;i++){var t=(spans[i].textContent||"").trim();if(t==="Ctrl Enter"||t==="Ctrl+Enter"){ctrl=spans[i];break}}'
            . 'if(ctrl){if(badge.nextSibling!==ctrl)ctrl.parentNode.insertBefore(badge,ctrl)}'
            . 'else{badge.style.cssText+=";position:absolute;right:56px;bottom:14px";if(getComputedStyle(comp).position==="static")comp.style.position="relative";if(badge.parentNode!==comp)comp.appendChild(badge)}}'
            . 'function scan(){var comp=findComposer();window.__otPriceDbg={comp:!!comp,models:MODELS?Object.keys(MODELS).length:0};if(!comp)return;'
            . 'loadModels().then(function(M){if(!M){window.__otPriceDbg.models="fail";return}'
            . 'var model=null,kind="image",count=1,duration=0;'
            . 'var btns=comp.querySelectorAll("button");var cand="";for(var i=0;i<btns.length;i++){var t=(btns[i].textContent||"").trim().toLowerCase();if(!t)continue;var tn=t.replace(/[^a-z0-9.]/g,"");if(M[t]){model=M[t];break}if(tn&&M[tn]){model=M[tn];break}if(t.length>cand.length&&t.length<60&&!/^(附加文件|实体|视频|图像|聊天|新建项目|预设)/.test(t))cand=t}'
            . 'if(!model&&cand){var cn=cand.replace(/[^a-z0-9.]/g,"");for(var k in M){var nm=String(M[k].name||"").toLowerCase().replace(/[^a-z0-9.]/g,"");if(nm&&cn.indexOf(nm)>=0){model=M[k];break}}}'
            . 'window.__otPriceDbg={comp:!!comp,cand:cand,found:model?model.id:null};'
            . 'var qid=model?model.id:cand;if(!qid)return;'
            . 'kind=model?((model.type==="video")?"video":((model.type==="audio"||model.type==="music")?model.type:"image")):"image";'
            . 'var txt=comp.textContent||"";var md=txt.match(/(\\d+)\\s*秒/);if(md)duration=parseInt(md[1],10);var mc=txt.match(/(\\d+)\\s*张/);if(mc)count=parseInt(mc[1],10);'
            . 'var key=qid+"|"+kind+"|"+count+"|"+duration;if(key===lastKey&&badge&&badge.isConnected)return;lastKey=key;'
            . 'var ck=key;if(cache[ck]){placeBadge(comp,cache[ck].t,cache[ck].c);return}'
            . 'fetch("/index.php?s=/ApiPhoto/modelQuote&aid=1",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({model_id:qid,kind:kind,count:count,duration:duration})}).then(function(r){return r.json()}).then(function(r){'
            . 'if(r.status!==1||!r.data)return;var q=r.data;var t,c;'
            . 'if(q.exempt){t="预计 "+Number(q.need).toLocaleString()+" 点（管理员豁免）";c="ok"}'
            . 'else if(!q.enough){t="预计 "+Number(q.need).toLocaleString()+" 点 · 余额不足";c="err"}'
            . 'else{t="预计 "+Number(q.need).toLocaleString()+" 点";c=""}'
            . 'cache[ck]={t:t,c:c};if(lastKey===key)placeBadge(comp,t,c);'
            . '}).catch(function(){})})}'
            . 'setInterval(scan,1500);setTimeout(scan,1200);})();'
            // ===== 顶栏用户信息区（零侵入 DOM 注入，真实会员资料 + 会员中心入口）=====
            . '(function(){'
            . 'var N=' . $nameJs . ',I=' . $initJs . ',IMG=' . $avatarJs . ',LINKS=' . $linksJs . ',CSS=' . $cssJs . ';'
            . 'var CL="nt-user-chip-pro",CA="nt-user-avatar-pro",CN="nt-user-name-pro",'
            . 'CM="nt-user-menu-pro",MO="nt-user-menu-open";'
            . 'try{CSS=CSS.replace(/\{C\}/g,CL).replace(/\{A\}/g,CA).replace(/\{N\}/g,CN)'
            . '.replace(/\{M\}/g,CM).replace(/\{MO\}/g,MO)}catch(e){}'
            . 'var st=document.createElement("style");st.type="text/css";st.textContent=CSS;'
            . '(document.head||document.documentElement).appendChild(st);'
            . 'function avatarEl(){'
            . 'var av=document.createElement("span");av.className=CA;'
            . 'if(IMG){var im=document.createElement("img");im.src=IMG;im.alt=N;'
            . 'im.referrerPolicy="no-referrer";'
            . 'im.onerror=function(){if(im.parentNode){im.parentNode.removeChild(im);av.textContent=I}};'
            . 'av.appendChild(im)}else{av.textContent=I}'
            . 'return av;}'
            . 'function mount(){'
            // 原生顶栏已含账号菜单时不再注入，避免双头像
            . 'if(document.querySelector(".ot-topbar"))return true;'
            . 'var bar=document.querySelector(".right-actions");'
            . 'if(!bar)return false;'
            . 'if(bar.style.width!=="auto"){bar.style.width="auto"}' // 原 class 固定 64px，改自适应容纳新区域
            . 'if(bar.querySelector("."+CL))return true;' // 幂等
            . 'var setBtn=bar.querySelector("button[aria-label=\\"设置\\"]");'
            . 'var chip=document.createElement("div");chip.className=CL;chip.title=N;'
            . 'chip.appendChild(avatarEl());'
            . 'var nm=document.createElement("span");nm.className=CN;nm.textContent=N;chip.appendChild(nm);'
            . 'var menu=document.createElement("div");menu.className=CM;'
            // 复用模板三会员浮窗：结构/数据与 upanel 一致（otMemberPanel），hover 展开
            . 'var PCSS=".nt-user-menu-pro{width:400px;max-width:92vw;padding:14px;font:13px/1.6 system-ui,sans-serif;color:#e8edee;background:#1d2327;border:1px solid rgba(255,255,255,.1);border-radius:16px;max-height:82vh;overflow:auto}'
            . '.nt-up-head{display:flex;align-items:center;gap:10px;margin-bottom:10px}.nt-up-head img{width:44px;height:44px;border-radius:50%;object-fit:cover}.nt-up-head .nm{flex:1;min-width:0}.nt-up-head b{display:block;font-size:14px;color:#f7f8f8}.nt-up-head .uid{color:#8b979e;font-size:11.5px}'
            . '.nt-up-vip{background:linear-gradient(135deg,rgba(39,255,249,.12),rgba(15,216,207,.06));border:1px solid rgba(39,255,249,.25);border-radius:10px;padding:9px 12px;margin-bottom:10px;font-size:12.5px;color:#b9c4c9;display:flex;align-items:center;justify-content:space-between;gap:8px}'
            . '.nt-up-vip .nt-plan-btn{background:linear-gradient(135deg,#27FFF9,#0fd8cf);color:#061824;border-radius:8px;padding:4px 12px;font-weight:700;cursor:pointer;font-size:12px;white-space:nowrap}'
            . '.nt-up-pts{border:1px solid rgba(255,255,255,.09);border-radius:10px;padding:10px 12px;margin-bottom:10px}.nt-up-pts .r1{display:flex;align-items:center;gap:8px;margin-bottom:8px}.nt-up-pts .lab b{color:#27FFF9;font-size:15px}.nt-up-pts .lk{color:#27FFF9;cursor:pointer;font-size:12px}.nt-up-pts .grid{display:grid;grid-template-columns:1fr 1fr;gap:4px 10px;color:#8b979e;font-size:11.5px}.nt-up-pts .grid b{color:#e8edee}'
            . '.nt-up-menu{display:flex;flex-direction:column}.nt-up-menu a{display:block;padding:9px 10px;border-radius:8px;color:#e8edee;text-decoration:none;font-size:13px}.nt-up-menu a:hover{background:rgba(255,255,255,.06)}";'
            . 'var st2=document.createElement("style");st2.textContent=PCSS;(document.head||document.documentElement).appendChild(st2);'
            . 'function fmtN(n){return Number(n||0).toLocaleString()}'
            . 'function fmtSz(n){n=Number(n||0);if(n>1073741824)return (n/1073741824).toFixed(1)+"GB";if(n>1048576)return (n/1048576).toFixed(1)+"MB";return Math.round(n/1024)+"KB"}'
            . 'function renderUp(d){'
            . 'var pl=d.plan&&d.plan.name?d.plan:{name:"Free",monthly:0};'
            . 'var vip="当前套餐："+String(pl.name).replace(/</g,"&lt;")+" · 每月 "+fmtN(pl.monthly)+" 点";'
            . 'var h="<div class=\\"nt-up-head\\"><img src=\\""+String(d.headimg||"/logo.png").replace(/"/g,"")+"\\"><div class=\\"nm\\"><b>"+String(d.name||"").replace(/</g,"&lt;")+"</b><span class=\\"uid\\">"+(d.source==="admin"?"管理员":"UID "+d.mid)+"</span></div></div>"'
            . '+"<div class=\\"nt-up-vip\\"><span>"+vip+"</span><span class=\\"nt-plan-btn\\" data-a=\\"plan\\">"+(String(pl.name)==="Free"?"开通会员":"管理套餐")+"</span></div>"'
            . '+"<div class=\\"nt-up-pts\\"><div class=\\"r1\\"><span class=\\"lab\\">积分余额 <b>"+fmtN(d.score)+"</b></span><span style=\\"flex:1\\"></span><span class=\\"lk\\" data-a=\\"pay\\">充值</span></div>"'
            . '+"<div class=\\"grid\\"><span>累计获得 <b>"+fmtN(d.score_gain)+"</b></span><span>累计使用 <b>"+fmtN(d.score_used)+"</b></span><span>AI点数余额 <b>"+fmtN(d.ai_tokens)+"</b> 点</span><span>AI充值 <b>"+fmtN(d.points&&d.points.recharge)+"</b> 点</span><span>AI消耗 <b>"+fmtN(d.points&&d.points.consume)+"</b> 点</span><span>失败退回 <b>"+fmtN(d.points&&d.points.refund)+"</b> 点</span></div></div>"'
            . '+"<div class=\\"nt-up-pts\\"><div class=\\"r1\\"><span class=\\"lab\\">存储空间</span><span style=\\"flex:1\\"></span><span class=\\"lk\\" data-a=\\"asset\\">管理资产</span></div><div style=\\"color:#8b979e;font-size:12px\\">"+fmtSz(d.storage&&d.storage.used)+" / "+fmtSz(d.storage&&d.storage.quota)+"</div></div>"'
            . '+"<div class=\\"nt-up-menu\\"><a href=\\"/h5/#/pages/my/usercenter\\" target=\\"_blank\\">个人中心</a><a href=\\"javascript:void(0)\\" data-a=\\"set\\">账号设置</a><a href=\\"/index.php?s=/photo_auth/otLogout\\">退出登录</a></div>";'
            . 'menu.innerHTML=h;'
            . 'menu.querySelectorAll("[data-a]").forEach(function(el){el.addEventListener("click",function(ev){ev.stopPropagation();var a=el.getAttribute("data-a");'
            . 'if(a==="pay"){window.open("/h5/#/pagesExt/recharge/recharge","_blank")}'
            . 'else if(a==="asset"){if(window.parent!==window){try{parent.postMessage({type:"ot-nav",nav:"asset"},"*")}catch(e){}}else{location.href="/ot/#works"}}'
            . 'else if(a==="set"){if(window.parent!==window){try{parent.postMessage({type:"ot-nav",nav:"account"},"*")}catch(e){}}else{location.href="/h5/#/pages/my/usercenter"}}'
            . 'else if(a==="plan"){location.href="/studio/account"}})});}'
            . 'var upLoaded=false;'
            . 'function loadUp(){if(upLoaded)return;upLoaded=true;menu.innerHTML="<div style=\\"padding:16px;color:#8b979e\\">加载中…</div>";'
            . 'fetch("/index.php?s=/photo_auth/otMemberPanel&aid=1",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-Requested-With":"XMLHttpRequest"},body:"{}"}).then(function(r){return r.json()}).then(function(r){if(r.status===1&&r.data){renderUp(r.data)}else{menu.innerHTML="<div style=\\"padding:16px;color:#8b979e\\">加载失败</div>";upLoaded=false}}).catch(function(){upLoaded=false});}'
            . 'chip.appendChild(menu);'
            . 'var hideT=null;'
            . 'chip.addEventListener("mouseenter",function(){clearTimeout(hideT);loadUp();menu.classList.add(MO)});'
            . 'chip.addEventListener("mouseleave",function(){hideT=setTimeout(function(){menu.classList.remove(MO)},260)});'
            . 'menu.addEventListener("mouseenter",function(){clearTimeout(hideT)});'
            . 'chip.addEventListener("click",function(e){'
            . 'if(e.target&&e.target.tagName==="A")return;'
            . 'e.stopPropagation();loadUp();menu.classList.toggle(MO)});'
            . 'if(setBtn&&setBtn.parentNode===bar){bar.insertBefore(chip,setBtn.nextSibling)}else{bar.appendChild(chip)}'
            . 'return true;}'
            . 'document.addEventListener("click",function(){'
            . 'var op=document.querySelector("."+CM+"."+MO);if(op)op.classList.remove(MO)});'
            // SPA 会在视口变化/重渲染时替换顶栏 DOM：observer 常驻，且仅在用户区缺失时重挂（避免高频挂载）
            . 'var need=function(){if(document.querySelector(".ot-topbar"))return false;return !document.querySelector(".right-actions ."+CL)};'
            . 'var mo=new MutationObserver(function(){if(need()){mount()}});'
            . 'try{mo.observe(document.documentElement,{childList:true,subtree:true})}catch(e){}'
            . 'var tries=0;'
            . 'var iv=setInterval(function(){if(need()){mount()};if(++tries>60){clearInterval(iv)}},150);'
            . '})();'
            . $this->otGateJs(1, $result['token'], $fromurl);
    }

    /**
     * AI工作台门禁脚本（guest/logged 两模式共用）。
     * guest：注入只读token可浏览；写操作/运行→登录卡片；登录成功原地切换logged模式。
     * logged：运行(run_job/REST run)预检余额→不足弹充值购买卡片并阻止；充足扣费放行。
     */
    private function otGateJs($logged, $token, $fromurl)
    {
        $js = <<<'JS'
(function(){
window.__otGateEnter=1;
// 业务宿主标记：引擎前端据此启用原生侧栏/顶栏（纯引擎部署无此标记，保持原布局）
window.__OT_CHROME__=true;
if(window.__NT_GATE__)return;window.__NT_GATE__=true;
(function(){var q0=new URLSearchParams(location.search);if(q0.get("fresh")&&q0.get("embed")){try{localStorage.removeItem("workspace-tabs-storage");}catch(e){}q0.delete("fresh");history.replaceState(null,"",location.pathname+(q0.toString()?"?"+q0.toString():""));location.reload();return;}})();
(function(){var q=new URLSearchParams(location.search);var theme=q.get("theme");var embed=q.get("embed");
function setTheme(t){if(!t)return;try{localStorage.setItem("mui-mode",t);localStorage.setItem("mui-color-scheme",t);}catch(e){}
var r=document.documentElement;r.classList.remove("dark","light");r.classList.add(t);if(document.body){document.body.classList.remove("dark","light");document.body.classList.add(t);}}
if(theme)setTheme(theme);
if(embed){var st=document.createElement("style");st.textContent=".panel-left-container,.tab-rail,.nl-rail,.rail-app-logo,.workspace-tabbar,.panel-tabbar,.mobile-rail-launcher{display:none!important}.workspace-main,.workspace-center,.workspace-content{margin-left:0!important;padding-left:0!important;width:100%!important;max-width:100%!important}html,body{height:100%!important;overflow:hidden!important}#root,.workspace-shell,.workspace-main{height:100%!important;overflow:hidden!important}.workspace-center,.workspace-content{height:100%!important;overflow-y:auto!important}html.light body,html.light #root,html.light .workspace-shell,html.light .workspace-main,html.light .workspace-center,html.light .workspace-content{background:#f7f8fa!important}html.dark body,html.dark #root,html.dark .workspace-shell,html.dark .workspace-main,html.dark .workspace-center,html.dark .workspace-content{background:#14181b!important}";
function inj(){(document.head||document.documentElement).appendChild(st);}if(document.head)inj();else document.addEventListener("DOMContentLoaded",inj);}
window.addEventListener("message",function(ev){var d=ev.data;if(d&&d.type==="ot-theme")setTheme(d.theme);});})();
(function(){function rw(u){if(typeof u!=="string"||u.indexOf("/api/storage/")!==0||u.indexOf("file=")>=0)return u;var k=u.slice("/api/storage/".length).split("?")[0];return "/index.php?s=/ApiPhoto/assetProxy&aid=1&file="+encodeURIComponent(k);}
function fix(el){var s=el.getAttribute&&el.getAttribute("src");if(s&&s.indexOf("/api/storage/")===0)el.setAttribute("src",rw(s));}
function scan(n){if(!n||n.nodeType!==1)return;if(n.tagName==="IMG"||n.tagName==="VIDEO"||n.tagName==="AUDIO"||n.tagName==="SOURCE")fix(n);if(n.querySelectorAll){var l=n.querySelectorAll("img[src],video[src],audio[src],source[src]");for(var i=0;i<l.length;i++)fix(l[i]);}}
var mo=new MutationObserver(function(ms){for(var i=0;i<ms.length;i++){var m=ms[i];if(m.type==="attributes"){fix(m.target);}else{for(var j=0;j<m.addedNodes.length;j++)scan(m.addedNodes[j]);}}});
function start(){scan(document.documentElement);mo.observe(document.documentElement,{subtree:true,childList:true,attributes:true,attributeFilter:["src"]});}
if(document.documentElement)start();else document.addEventListener("DOMContentLoaded",start);})();
(function(){function rw2(u){if(typeof u!=="string"||u.indexOf("/api/storage/")!==0)return u;var k=u.slice(13).split("?")[0];return "/index.php?s=/ApiPhoto/assetProxy&aid=1&file="+encodeURIComponent(k);}
try{var d=Object.getOwnPropertyDescriptor(HTMLImageElement.prototype,"src");if(d&&d.set){Object.defineProperty(HTMLImageElement.prototype,"src",{configurable:true,get:d.get,set:function(v){d.set.call(this,rw2(v));}});}}catch(e){}
try{var sa=Element.prototype.setAttribute;Element.prototype.setAttribute=function(n,v){if(n==="src"&&this.tagName&&/^(IMG|VIDEO|AUDIO|SOURCE)$/.test(this.tagName))v=rw2(v);return sa.call(this,n,v);};}catch(e){}
try{var xo=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(m,u){if(typeof u==="string"&&u.indexOf("/api/storage/")===0)u=rw2(u);return xo.apply(this,[m,u].concat([].slice.call(arguments,2)));};}catch(e){}
})();
var LOGGED=__LOGGED__,T=__TOKEN__,AID=1,TOKENS=null,EST=1,RATE=1000,NAME='',SOURCE='';
if(!LOGGED){jfetch('/index.php?s=/ApiPhoto/engineToken&aid=1',{method:'POST',headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},body:'{}'}).then(function(r){if(r&&r.status===1&&r.data&&r.data.token){T=r.data.token;window.__NT_AUTH_TOKEN__=T}}).catch(function(){});}
var BIZ=/^\/(api|trpc|ws|stream)(?:\/|$)/;
function pathOf(u){try{var a=document.createElement('a');a.href=u;return a.pathname||''}catch(e){return ''}}
function isBiz(u){return BIZ.test(pathOf(u))}
function isRun(u){var p=pathOf(u);return /\/api\/workflows\/[^\/]+\/run$/.test(p)||/\/trpc\/(jobs|runs|workflows)\.(run|start|execute)/.test(p)||/\/trpc\/[a-zA-Z]+\.(run|start|execute|submit|send|generate|generateMedia)/.test(p)}
function isWrite(m,u){m=(m||'GET').toUpperCase();if(m==='GET'||m==='HEAD'||m==='OPTIONS')return false;var p=pathOf(u);return p.indexOf('/trpc/')===0||p.indexOf('/api/')===0}
function jfetch(u,opt){opt=opt||{};opt.credentials='same-origin';opt.headers=opt.headers||{};return fetch(u,opt).then(function(r){return r.json()})}
function post(u,body){return jfetch(u,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body||{})})}
var st=document.createElement('style');st.textContent='.ntg-mask{position:fixed;inset:0;background:rgba(4,10,14,.62);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);z-index:99998;display:flex;align-items:center;justify-content:center;animation:ntgFade .18s ease}@keyframes ntgFade{from{opacity:0}to{opacity:1}}@keyframes ntgUp{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:none}}.ntg-card{background:linear-gradient(180deg,#1d2327 0%,#161b1f 100%);border:1px solid rgba(255,255,255,.09);border-radius:16px;max-width:400px;width:92%;padding:22px 24px 24px;box-shadow:0 24px 64px rgba(0,0,0,.55),0 0 0 1px rgba(39,255,249,.06),inset 0 1px 0 rgba(255,255,255,.05);font:14px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif;color:#e8edee;max-height:84vh;overflow:auto;animation:ntgUp .22s cubic-bezier(.2,.8,.3,1)}.ntg-brand{display:flex;align-items:center;gap:10px;margin:0 0 14px;padding-bottom:12px;border-bottom:1px solid rgba(255,255,255,.07)}.ntg-brand img{width:30px;height:30px;border-radius:8px;box-shadow:0 0 12px rgba(39,255,249,.35)}.ntg-brand span{font-size:15px;font-weight:700;letter-spacing:.5px;color:#f7f8f8}.ntg-brand em{font-style:normal;color:#27FFF9;font-weight:600;margin-left:6px;font-size:12px;letter-spacing:1px}.ntg-card h3{margin:0 0 6px;font-size:17px;color:#f7f8f8;font-weight:600}.ntg-card p{margin:0 0 12px;color:#93a1a8;font-size:13px}.ntg-card input{width:100%;box-sizing:border-box;margin:0 0 10px;padding:10px 12px;border:1px solid rgba(255,255,255,.12);border-radius:10px;font-size:14px;background:#10151a;color:#e8edee;outline:none;transition:border-color .15s,box-shadow .15s}.ntg-card input::placeholder{color:#5d6b73}.ntg-card input:focus{border-color:rgba(39,255,249,.55);box-shadow:0 0 0 3px rgba(39,255,249,.12)}.ntg-btn{display:inline-block;background:linear-gradient(135deg,#27FFF9,#0fd8cf);color:#061824;border:none;border-radius:10px;padding:10px 18px;font-size:14px;font-weight:700;cursor:pointer;margin-right:8px;box-shadow:0 4px 16px rgba(39,255,249,.25);transition:transform .12s,box-shadow .12s}.ntg-btn:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(39,255,249,.35)}.ntg-btn.ghost{background:transparent;color:#93a1a8;border:1px solid rgba(255,255,255,.14);box-shadow:none}.ntg-btn.ghost:hover{color:#e8edee;border-color:rgba(255,255,255,.28)}.ntg-err{color:#ff7a6b;min-height:20px;margin:0 0 8px;font-size:13px}.ntg-pk{border:1px solid rgba(255,255,255,.12);border-radius:10px;padding:10px 12px;margin:0 0 8px;cursor:pointer;display:flex;justify-content:space-between;align-items:center;background:#10151a;transition:border-color .15s,background .15s}.ntg-pk:hover{border-color:rgba(39,255,249,.4)}.ntg-pk.on{border-color:#27FFF9;background:rgba(39,255,249,.08);box-shadow:0 0 0 3px rgba(39,255,249,.1)}.ntg-pk b{font-size:15px;color:#f7f8f8}.ntg-pk span{color:#93a1a8;font-size:12px}.ntg-pk.on span{color:#27FFF9}.ntg-bal{font-size:13px;color:#93a1a8;margin:0 0 10px}.ntg-qrbox{width:196px;height:196px;margin:0 auto;background:#fff;border-radius:12px;padding:8px;box-sizing:border-box;box-shadow:0 0 0 1px rgba(39,255,249,.35),0 0 24px rgba(39,255,249,.18)}.ntg-qrbox img{width:100%;height:100%;border-radius:6px;display:block}.ntg-qrhint{font-size:12px;color:#8b979e;margin-top:8px;text-align:center}.ntg-link{color:#27FFF9;font-size:13px;text-decoration:none}.ntg-link:hover{text-decoration:underline}';
(document.head||document.documentElement).appendChild(st);
var mask=null;
function closeCard(){if(mask&&mask.parentNode)mask.parentNode.removeChild(mask);mask=null}
function card(html){closeCard();mask=document.createElement('div');mask.className='ntg-mask';var d=document.createElement('div');d.className='ntg-card';d.innerHTML='<div class="ntg-brand"><img src="/logo.png" alt="猫头音 OTOBot"><span>猫头音<em>OTOBot</em></span></div>'+html;mask.appendChild(d);mask.addEventListener('click',function(e){if(e.target===mask)closeCard()});document.body.appendChild(mask);return d}
var pendingRun=null;
function showLogin(after){
// 原生优先：引擎内已有品牌登录弹窗时交给它，登录成功后回调续跑；否则用注入卡片
if(window.__otBrandLogin){try{window.__otBrandLogin(function(){refreshSession().then(function(){if(after)after()})});return}catch(e){}}
var d=card('<h3>微信扫码登录</h3><p>使用微信扫描下方二维码登录；未注册手机号将自动注册。</p><div id="ntg-qr" style="text-align:center;margin:0 0 10px"><div style="width:196px;height:196px;margin:0 auto;background:#10151a;border:1px dashed rgba(255,255,255,.15);border-radius:12px;display:flex;align-items:center;justify-content:center;color:#5d6b73;font-size:13px">二维码加载中…</div></div><div class="ntg-err" id="ntg-err"></div><div id="ntg-bindbox" style="display:none"><input id="ntg-tel" placeholder="手机号（未注册自动注册）" autocomplete="tel"><button class="ntg-btn" id="ntg-bindok">绑定并登录</button></div><div style="margin-top:10px"><a href="javascript:void(0)" id="ntg-pwdtoggle" class="ntg-link">使用账号密码登录</a></div><div id="ntg-pwdbox" style="display:none;margin-top:8px"><input id="ntg-ptel" placeholder="手机号"><input id="ntg-pwd" type="password" placeholder="密码"><button class="ntg-btn" id="ntg-ok">登录</button></div><button class="ntg-btn ghost" id="ntg-cancel" style="margin-top:10px">取消</button>');
d.querySelector('#ntg-cancel').onclick=function(){stopPoll();closeCard()};
var scene=null,pollTimer=null,bindShown=false;
function stopPoll(){if(pollTimer){clearInterval(pollTimer);pollTimer=null}}
function setErr(t){d.querySelector('#ntg-err').textContent=t||''}
function loadQR(){setErr('');bindShown=false;d.querySelector('#ntg-bindbox').style.display='none';
jfetch('/?s=/PhotoWxLogin/qrcode&target=member&aid=1').then(function(r){if(r.status===1&&r.data&&r.data.qrcode){scene=r.data.scene;
d.querySelector('#ntg-qr').innerHTML='<div class="ntg-qrbox"><img src="'+r.data.qrcode+'" alt="微信登录二维码"></div><div class="ntg-qrhint">微信扫码登录 · <a href="javascript:void(0)" id="ntg-refresh" class="ntg-link">刷新</a></div>';
var rf=d.querySelector('#ntg-refresh');if(rf)rf.onclick=loadQR;
startPoll();}else{setErr(r.msg||'二维码生成失败');d.querySelector('#ntg-qr').innerHTML='<div style="width:196px;height:196px;margin:0 auto;background:#10151a;border:1px dashed rgba(255,255,255,.15);border-radius:12px;display:flex;align-items:center;justify-content:center"><a href="javascript:void(0)" id="ntg-refresh" class="ntg-link">点击重试</a></div>';var rf2=d.querySelector('#ntg-refresh');if(rf2)rf2.onclick=loadQR;}}).catch(function(){setErr('网络错误')});}
function startPoll(){stopPoll();pollTimer=setInterval(function(){if(!scene)return;
jfetch('/?s=/PhotoWxLogin/otWxPoll&scene='+encodeURIComponent(scene)).then(function(r){
if(r.status===1&&r.msg==='waiting')return;
if(r.status===1&&r.data&&r.data.logged){stopPoll();LOGGED=1;NAME=r.data.name||'';TOKENS=r.data.tokens;closeCard();refreshSession().then(function(){if(after)after()});return}
if(r.status===1&&r.data&&r.data.need_bind){if(!bindShown){bindShown=true;d.querySelector('#ntg-bindbox').style.display='block';setErr('该微信未绑定会员，请输入手机号绑定（未注册自动注册）')}return}
if(r.status===0){stopPoll();setErr(r.msg||'二维码已失效');}
}).catch(function(){})},2000);}
d.querySelector('#ntg-bindok').onclick=function(){var tel=d.querySelector('#ntg-tel').value.trim();if(!tel){setErr('请输入手机号');return}
post('/?s=/photo_auth/otWxBind',{scene:scene,tel:tel}).then(function(r){if(r.status===1){stopPoll();LOGGED=1;NAME=r.name||'';TOKENS=r.tokens;closeCard();refreshSession().then(function(){if(after)after()})}else{setErr(r.msg||'绑定失败')}}).catch(function(){setErr('网络错误')})};
d.querySelector('#ntg-pwdtoggle').onclick=function(){var b=d.querySelector('#ntg-pwdbox');b.style.display=b.style.display==='none'?'block':'none'};
d.querySelector('#ntg-ok').onclick=function(){var tel=d.querySelector('#ntg-ptel').value.trim(),pwd=d.querySelector('#ntg-pwd').value;
post('/?s=/photo_auth/otLogin',{tel:tel,pwd:pwd}).then(function(r){if(r.status===1){stopPoll();NAME=r.name||'';LOGGED=1;closeCard();refreshSession().then(function(){if(after)after()})}else{setErr(r.msg||'登录失败')}}).catch(function(){setErr('网络错误')})};
loadQR();}
var chosenPk=0,customMoney=0;
function showRecharge(){
if(window.__otBrandRecharge){try{window.__otBrandRecharge(function(){refreshSession()});return}catch(e){}}
jfetch('/?s=/photo_auth/otPackages').then(function(pr){var pks=((pr&&pr.packages)||[]).filter(function(x){return Number(x.price)>0});RATE=(pr&&pr.token_rate)||RATE;
var html='<h3>Token余额不足，请充值</h3><div class="ntg-bal">当前余额 '+fmtTok(TOKENS)+' ，本次运行约需 '+fmtTok(EST)+'（1元='+RATE+'Token）</div><div id="ntg-pks"></div><input id="ntg-money" type="number" min="1" placeholder="或输入自定义金额（元）"><div class="ntg-err" id="ntg-err"></div><button class="ntg-btn" id="ntg-pay">去支付</button><button class="ntg-btn ghost" id="ntg-cancel">取消</button>';
var d=card(html);var box=d.querySelector('#ntg-pks');
pks.forEach(function(p){var el=document.createElement('div');el.className='ntg-pk';el.innerHTML='<b>'+p.name+'</b><span>'+fmtTok(p.tokens)+' · ¥'+p.price+'</span>';
el.onclick=function(){chosenPk=p.id;customMoney=0;d.querySelector('#ntg-money').value='';box.querySelectorAll('.ntg-pk').forEach(function(x){x.className='ntg-pk'});el.className='ntg-pk on'};box.appendChild(el)});
if(pks.length){chosenPk=pks[0].id;box.firstChild.className='ntg-pk on'}
d.querySelector('#ntg-money').oninput=function(){customMoney=parseFloat(this.value)||0;if(customMoney>0){chosenPk=0;box.querySelectorAll('.ntg-pk').forEach(function(x){x.className='ntg-pk'})}};
d.querySelector('#ntg-cancel').onclick=closeCard;
d.querySelector('#ntg-pay').onclick=function(){d.querySelector('#ntg-err').textContent='';
var body=chosenPk>0?{package_id:chosenPk}:{money:customMoney};
if(chosenPk<=0&&customMoney<=0){d.querySelector('#ntg-err').textContent='请选择套餐或输入金额';return}
post('/?s=/photo_auth/otBuy',body).then(function(r){if(r.status===1&&r.payorderid){closeCard();window.open('/h5/#/pagesB/pay/pay?payorderid='+r.payorderid,'_blank');pollBalance()}else if(r.need_login){showLogin(function(){showRecharge()})}else{d.querySelector('#ntg-err').textContent=r.msg||'下单失败'}}).catch(function(){d.querySelector('#ntg-err').textContent='网络错误'})};});}
function fmtTok(n){if(n==null)return '--';return Number(n).toLocaleString()+' Token'}
var pollTimer=null;
function pollBalance(){if(pollTimer)clearInterval(pollTimer);var n=0;pollTimer=setInterval(function(){refreshSession().then(function(){if(TOKENS!=null&&TOKENS>=EST){clearInterval(pollTimer);pollTimer=null;closeCard();if(pendingRun){var f=pendingRun;pendingRun=null;f()}}});if(++n>150){clearInterval(pollTimer);pollTimer=null}},4000);}
function refreshSession(){return jfetch('/?s=/photo_auth/otSession').then(function(r){if(r.status===1){LOGGED=r.logged_in?1:0;SOURCE=r.source||'';TOKENS=r.tokens;EST=r.estimate||EST;RATE=r.token_rate||RATE;NAME=r.name||NAME;
if(LOGGED&&!T){return jfetch('/?s=/photo_auth/bridge&_fmt=json').then(function(b){if(b.status===1){T=b.token;window.__NT_AUTH_TOKEN__=T}})}}return r}).catch(function(){return null})}
function gateRun(proceed,quote){if(!LOGGED){pendingRun=proceed;showLogin(function(){gateRun(proceed,quote)});return}
if(SOURCE==='admin'){proceed();return}
quote=quote||{};
post('/index.php?s=/ApiPhoto/modelQuote&aid=1',{model_id:quote.model||'',kind:quote.kind||'image',count:quote.count||1,duration:quote.duration||0}).then(function(r){
if(r.status===1&&r.data){var q=r.data;TOKENS=q.balance;
if(q.enough){window.__otPendingReq=(window.__otPendingReq||0)+1;if(!OT_PROG.poll)OT_PROG.poll=setInterval(otProgPoll,3000);setTimeout(otProgPoll,1500);proceed()}
else{pendingRun=proceed;EST=q.need;if(window.otSidePay){window.otSidePay(q)}else{showRecharge()}}
}else{post('/?s=/photo_auth/otConsume',{}).then(function(r2){if(r2.status===1){proceed()}else if(r2.need_login){pendingRun=proceed;showLogin(function(){gateRun(proceed,quote)})}else{pendingRun=proceed;EST=(r2.estimate||EST);showRecharge()}}).catch(function(){pendingRun=proceed;showRecharge()})}
}).catch(function(){pendingRun=proceed;showRecharge()});}
function otConfirm(q,proceed){var d=card('<h3>确认生成</h3><div class="ntg-bal">模型：'+String(q.name||'').replace(/</g,'&lt;')+'<br>预计消耗 <b style="color:#27FFF9">'+fmtTok(q.need)+'</b>'+(q.known?'':'（该模型未单独定价，完成后按实际成本结算）')+'<br>当前余额 '+fmtTok(q.balance)+'</div><div class="ntg-err" id="ntg-err"></div><button class="ntg-btn" id="ntg-go">确认生成</button><button class="ntg-btn ghost" id="ntg-cancel">取消</button>');
d.querySelector('#ntg-go').onclick=function(){closeCard();window.__otPendingReq=(window.__otPendingReq||0)+1;proceed()};
d.querySelector('#ntg-cancel').onclick=closeCard;}
function otBalanceChanged(){try{window.dispatchEvent(new CustomEvent('ot-balance-changed'))}catch(e){}}
window.addEventListener('ot-balance-short',function(){if(LOGGED&&SOURCE==='member'){refreshSession().then(function(){showRecharge()})}});
function settle(jobId){if(!jobId||SOURCE==='admin')return;post('/?s=/photo_auth/otSettle',{job_id:jobId}).then(function(r){if(r.status===1){TOKENS=r.tokens;otBalanceChanged()}else if(r.need_recharge){TOKENS=r.tokens;otBalanceChanged();showRecharge()}}).catch(function(){});}
var of=window.fetch;
window.fetch=function(input,init){var u=(typeof input==='string')?input:(input&&input.url)||'';init=init||{};
if(isBiz(u)){var h={};var eh=init.headers;if(eh){if(eh instanceof Headers){eh.forEach(function(v,k){h[k]=v})}else if(Array.isArray(eh)){eh.forEach(function(x){h[x[0]]=x[1]})}else{for(var k in eh){h[k]=eh[k]}}}
var method=(init.method||(input&&input.method)||'GET');
if(!LOGGED){
var isExec=isRun(u)||/\/trpc\/[a-zA-Z]+\.(run|start|execute|submit|send|generate)/.test(pathOf(u))||(method.toUpperCase()!=='GET'&&method.toUpperCase()!=='HEAD');
if(isExec){otSaveDraft();try{var pb=(typeof init.body==='string')?init.body:'';sessionStorage.setItem('ot_pending_fetch',JSON.stringify({u:u,m:method,b:pb,ts:Date.now()}));}catch(e){}
try{parent.postMessage({type:'ot-login'},'*')}catch(e){}return new Promise(function(){})}
if(T)h['Authorization']='Bearer '+T;}
else{if(T)h['Authorization']='Bearer '+T;
if(isRun(u)){return new Promise(function(res,rej){gateRun(function(){h['Authorization']='Bearer '+T;init.headers=h;
of.call(window,input,init).then(function(resp){try{resp.clone().json().then(function(j){var jid=j&&(j.job_id||j.id);if(jid)settle(jid)}).catch(function(){})}catch(e){}res(resp)}).catch(rej)})})}}
init.headers=h;if(input&&typeof input==='object'&&!(input instanceof Request)){try{input.headers=h}catch(e){}}}
return of.apply(this,arguments)};
var OT_PROG={jobs:{},poll:null};
function otProgCss(){if(document.getElementById('ot-prog-css'))return;var s=document.createElement('style');s.id='ot-prog-css';s.textContent='.ot-pbar{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:72%;max-width:300px;min-width:150px;display:flex;flex-direction:column;align-items:center;gap:9px;z-index:6;pointer-events:none}.ot-pbar em{font-style:normal;font-size:12px;letter-spacing:.5px;color:#fff;text-shadow:0 1px 8px rgba(0,0,0,.75),0 0 16px rgba(0,0,0,.45);white-space:nowrap}.ot-pbar .tr{position:relative;width:100%;height:6px;border-radius:99px;background:rgba(8,14,20,.55);box-shadow:0 0 0 1px rgba(255,255,255,.14),0 2px 12px rgba(0,0,0,.35);overflow:hidden}.ot-pbar i{position:absolute;top:0;left:0;height:100%;width:42%;border-radius:99px;background:linear-gradient(90deg,rgba(39,255,249,.25),#27FFF9 50%,#7dfff9 62%,rgba(39,255,249,.25));box-shadow:0 0 10px rgba(39,255,249,.9),0 0 22px rgba(39,255,249,.5);animation:otpflow 1.2s cubic-bezier(.45,.05,.55,.95) infinite}@keyframes otpflow{0%{left:-42%}100%{left:100%}}';(document.head||document.documentElement).appendChild(s);}
function otProgTiles(){var out=[];var seen=[];var els=document.querySelectorAll('div,figure,span');
for(var i=0;i<els.length;i++){var el=els[i];var cl=String(el.className||'');if(cl.indexOf('tile-overlay')>=0||cl.indexOf('ot-pbar')>=0)continue;if(el.querySelector('img,video,textarea,button'))continue;var r=el.getBoundingClientRect();if(r.width<120||r.height<120||r.width>900||r.bottom<0||r.top>window.innerHeight)continue;var bg=getComputedStyle(el).backgroundImage;if(!bg||bg.indexOf('gradient')<0)continue;var host=el;var dup=false;for(var k=0;k<seen.length;k++){if(seen[k]===host){dup=true;break}}if(dup)continue;seen.push(host);out.push(host)}
return out;}
function otProgWant(){var n=0;Object.keys(OT_PROG.jobs).forEach(function(id){var j=OT_PROG.jobs[id];if(j.status==='completed'||j.status==='failed'||j.status==='cancelled')return;n+=Math.max(1,j.count||1)});return n;}
function otProgRender(){otProgCss();var tiles=otProgTiles();var now=Date.now();
var act=Object.keys(OT_PROG.jobs).filter(function(id){var s=OT_PROG.jobs[id].status;return s!=='completed'&&s!=='failed'&&s!=='cancelled'});
Object.keys(OT_PROG.jobs).forEach(function(id){var j=OT_PROG.jobs[id];if(j.status!=='completed'&&j.status!=='failed'&&now-j.t0>600000){delete OT_PROG.jobs[id]}});
document.querySelectorAll('.ot-pbar').forEach(function(b){var h=b.parentElement;var alive=false;for(var i=0;i<tiles.length;i++){if(tiles[i]===h){alive=true;break}}if(!alive)b.remove()});
var want=Math.max(tiles.length,otProgWant());
for(var i2=0;i2<tiles.length;i2++){var host=tiles[i2];if(i2>=want)continue;if(getComputedStyle(host).position==='static')host.style.position='relative';if(!host.querySelector(':scope > .ot-pbar')){var bar=document.createElement('div');bar.className='ot-pbar';bar.innerHTML='<em>猫头音AI正在努力生成中，请稍后...</em><span class="tr"><i></i></span>';host.appendChild(bar)}}
if(!act.length&&!tiles.length&&OT_PROG.poll){clearInterval(OT_PROG.poll);OT_PROG.poll=null}}
function otProgUpd(p){var id=p.id;if(!id)return;var st=p.status||'';var j=OT_PROG.jobs[id];
if(!j){if(st==='completed'||st==='failed'||st==='cancelled')return;j=OT_PROG.jobs[id]={t0:Date.now(),model:p.model||'',status:st}}
if(st==='needs_attention'||st==='interrupted')st='failed';
j.status=st;if(p.model)j.model=p.model;
if(st==='completed'||st==='failed'||st==='cancelled'){setTimeout(function(){delete OT_PROG.jobs[id];otProgRender()},400)}
if(!OT_PROG.poll)OT_PROG.poll=setInterval(otProgPoll,2500);
otProgRender();}
function otProgPoll(){var tk=window.__NT_AUTH_TOKEN__||(typeof T!=='undefined'?T:'');if(!tk)return;
fetch('/trpc/generations.list?input='+encodeURIComponent(JSON.stringify({json:{limit:30}})),{credentials:'same-origin',headers:{Authorization:'Bearer '+tk}}).then(function(r){return r.json()}).then(function(d){
var gs=(d&&d.result&&d.result.data&&d.result.data.generations)||[];var now=Date.now();var active=0;
gs.forEach(function(g){var gid=g.generation_id;if(!gid)return;var st=String(g.status||'');
if(st==='pending'||st==='running'||st==='recovering'){var ts=Date.parse(g.started_at||g.created_at||'')||now;if(now-ts<600000){var cnt=parseInt(g.quantity||0,10);if(!cnt&&g.asset_ids&&g.asset_ids.length)cnt=g.asset_ids.length;OT_PROG.jobs[gid]={t0:ts,model:g.model||'',status:st,count:cnt||1};active++}}
else if(OT_PROG.jobs[gid]){delete OT_PROG.jobs[gid]}});
otProgRender();
if(!active&&!otProgTiles().length&&OT_PROG.poll){clearInterval(OT_PROG.poll);OT_PROG.poll=null}
}).catch(function(){});}
function otProgFail(msg){Object.keys(OT_PROG.jobs).forEach(function(id){delete OT_PROG.jobs[id]});otProgRender();}
function otProgStart(){if(!OT_PROG.poll)OT_PROG.poll=setInterval(otProgPoll,2500);setTimeout(otProgPoll,1200);setTimeout(otProgRender,600);}
window.otProgUpd=otProgUpd;window.otProgFail=otProgFail;window.otProgStart=otProgStart;
var NW=window.WebSocket;
function otSaveDraft(){try{var els=document.querySelectorAll('textarea,[contenteditable="true"],[contenteditable="plaintext-only"],[role="textbox"]');
for(var i=0;i<els.length;i++){var el=els[i];var v=(el.tagName==='TEXTAREA')?el.value:(el.innerText||el.textContent||'');
if(v&&v.trim()){sessionStorage.setItem('ot_draft',v);localStorage.setItem('ot_draft',v);return}}}catch(e){}}
function otRestoreDraft(){try{var d=sessionStorage.getItem('ot_draft')||localStorage.getItem('ot_draft');if(!d)return;var n=0;
function tryFill(){n++;var els=document.querySelectorAll('textarea,[contenteditable="true"],[contenteditable="plaintext-only"],[role="textbox"]');
for(var i=0;i<els.length;i++){var el=els[i];if(el.offsetParent===null)continue;
if(el.tagName==='TEXTAREA'){var set=Object.getOwnPropertyDescriptor(window.HTMLTextAreaElement.prototype,'value').set;set.call(el,d);}
else{el.focus();el.innerText=d;}
el.dispatchEvent(new Event('input',{bubbles:true}));
sessionStorage.removeItem('ot_draft');localStorage.removeItem('ot_draft');return true}
if(n<30)setTimeout(tryFill,400)}
setTimeout(tryFill,600);}catch(e){}}
otRestoreDraft();
function otReplayPending(sock){sock.addEventListener('open',function(){try{
if(!LOGGED)return;
var rf=sessionStorage.getItem('ot_pending_fetch');if(rf){sessionStorage.removeItem('ot_pending_fetch');var pf=JSON.parse(rf);if(pf&&pf.u&&Date.now()-pf.ts<600000){setTimeout(function(){fetch(pf.u,{method:pf.m||'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Authorization':'Bearer '+T},body:pf.b||'{}'}).catch(function(){})},500);}}
var raw=sessionStorage.getItem('ot_pending_cmd');if(!raw)return;sessionStorage.removeItem('ot_pending_cmd');
var p=JSON.parse(raw);if(!p||!p.b64||Date.now()-p.ts>600000)return;
var bin=atob(p.b64);var payload;
if(p.str){payload=decodeURIComponent(escape(bin))}else{var u8=new Uint8Array(bin.length);for(var i=0;i<bin.length;i++)u8[i]=bin.charCodeAt(i);payload=u8.buffer}
var jd=null;try{var jm=(typeof payload==='string')?JSON.parse(payload):(window.__otMP&&window.__otMP!=='loading'?window.__otMP.unpack(new Uint8Array(payload)):null);jd=jm&&jm.data}catch(e){}
if(jd){delete jd.thread_id;delete jd.project_id}
if(typeof payload==='string'){payload=JSON.stringify(jm)}else if(window.__otMP&&window.__otMP!=='loading'){payload=window.__otMP.pack(jm)}
setTimeout(function(){sock.send(payload)},400);
}catch(e){}})}
function wrapWS(sock){otReplayPending(sock);var os=sock.send.bind(sock);sock.send=function(data){var cmd=null,quote={};
if(typeof data==='string'){try{var jm=JSON.parse(data)||{};cmd=jm.command;var jd=jm.data||{};quote={model:jd.model||'',kind:jd.mode||'image',count:jd.variations||1,duration:jd.duration||0}}catch(e){}}
else{try{var u8=(data instanceof ArrayBuffer)?new Uint8Array(data):data;
if(window.__otMP&&window.__otMP!=='loading'){try{var dm=window.__otMP.unpack(u8)||{};cmd=dm.command;var dd=dm.data||{};quote={model:dd.model||'',kind:dd.mode||'image',count:dd.variations||1,duration:dd.duration||0}}catch(e){}}
if(!cmd){var s='';for(var i=0;i<u8.length&&i<400;i++){var c=u8[i];s+=(c>=32&&c<127)?String.fromCharCode(c):'.';}var m=s.match(/run_job|generate_media|chat_message/);cmd=m?m[0]:null;}}catch(e){}}
if(!LOGGED){var SAFE=/^(ping|pong|subscribe|unsubscribe|authenticate|auth|hello|client_ready|ready|get_|list_|fetch_|read_)/;
if(!cmd||!SAFE.test(cmd)){otSaveDraft();try{var b64x='';
if(typeof data==='string'){b64x=btoa(unescape(encodeURIComponent(data)))}else{var u8x=(data instanceof ArrayBuffer)?new Uint8Array(data):new Uint8Array(data.buffer||data);var binx='';for(var bx=0;bx<u8x.length;bx++)binx+=String.fromCharCode(u8x[bx]);b64x=btoa(binx)}
sessionStorage.setItem('ot_pending_cmd',JSON.stringify({b64:b64x,str:typeof data==='string',ts:Date.now()}));}catch(e){}
try{parent.postMessage({type:'ot-login'},'*')}catch(e){}return}}
if(cmd==='run_job'||cmd==='generate_media'||cmd==='chat_message'){if(!LOGGED){otSaveDraft();try{var b64='';
if(typeof data==='string'){b64=btoa(unescape(encodeURIComponent(data)))}else{var u8b=(data instanceof ArrayBuffer)?new Uint8Array(data):new Uint8Array(data.buffer||data);var bin='';for(var bi=0;bi<u8b.length;bi++)bin+=String.fromCharCode(u8b[bi]);b64=btoa(bin)}
sessionStorage.setItem('ot_pending_cmd',JSON.stringify({b64:b64,str:typeof data==='string',ts:Date.now()}));}catch(e){}
try{parent.postMessage({type:'ot-login'},'*')}catch(e){}return}
if(cmd==='chat_message')quote.kind='chat';
gateRun(function(){os(data)},quote);return}
return os(data)};
sock.addEventListener('message',function(ev){
if(typeof ev.data==='string'){try{var m=JSON.parse(ev.data);if(m&&m.type==='job_update'&&m.job_id&&(m.status==='completed'||m.status==='failed')){settle(m.job_id)}}catch(e){}return}
if(!window.__otMP){window.__otMP='loading';import('/static/ot_msgpack.js').then(function(mp){window.__otMP={unpack:mp.r}}).catch(function(){window.__otMP=null});return}
if(window.__otMP==='loading'||!window.__otMP)return;
try{var m2=window.__otMP.unpack(new Uint8Array(ev.data));if(!m2)return;
if(m2.type==='job_update'&&m2.job_id&&(m2.status==='completed'||m2.status==='failed')){settle(m2.job_id);return}
if(m2.type==='resource_change'&&m2.resource_type==='prediction'&&m2.resource&&m2.resource.status==='completed'&&m2.resource.id){settle(m2.resource.id);return}
if(m2.type==='rpc_response'&&m2.command==='generate_media'&&m2.result){var ids=m2.result.asset_ids||[];if(ids.length){jfetch('/trpc/assets.list?input='+encodeURIComponent(JSON.stringify({json:{page_size:20}}))).then(function(d){var as=(d&&d.result&&d.result.data&&d.result.data.assets)||[];var done={};for(var i=0;i<as.length;i++){var g=as[i].metadata&&as[i].metadata.generation_id;if(g&&ids.indexOf(as[i].id)>=0&&!done[g]){done[g]=1;settle(g)}}}).catch(function(){})}}
if(m2.type==='prediction'&&m2.id){otProgUpd(m2)}
if(m2.type==='resource_change'&&m2.resource_type==='prediction'&&m2.resource&&m2.resource.id){var r2=m2.resource;if(m2.event==='removed'&&r2.status!=='completed')r2.status='failed';otProgUpd(r2)}
if(m2.type==='rpc_response'&&m2.error&&(m2.command==='generate_media'||m2.command==='chat_message')){otProgFail(String(m2.error.message||'生成失败'))}
if(m2.type==='rpc_response'&&m2.command==='generate_media'&&m2.result&&window.__otPendingReq>0){window.__otPendingReq--;var rid=m2.request_id||m2.result.request_id;if(rid){setTimeout(function(){post('/index.php?s=/photo_auth/otSettleReq&aid=1',{request_id:String(rid)}).catch(function(){})},4000)}}}catch(e){}});
return sock}
window.WebSocket=function(url,protocols){var u=(typeof url==='string')?url:'';
if(isBiz(u)){try{var uu=new URL(u,location.href);if(T)uu.searchParams.set('api_key',T);u=uu.toString()}catch(e){}
var s=protocols!==undefined?new NW(u,protocols):new NW(u);return wrapWS(s)}
return protocols!==undefined?new NW(url,protocols):new NW(url)};
window.WebSocket.prototype=NW.prototype;window.WebSocket.OPEN=NW.OPEN;window.WebSocket.CLOSED=NW.CLOSED;window.WebSocket.CONNECTING=NW.CONNECTING;window.WebSocket.CLOSING=NW.CLOSING;
// 原生登录弹窗登录成功后调用：重新读取会话并补签引擎 token
window.__otRefreshSession=function(){return refreshSession().then(function(){otBalanceChanged()})};
refreshSession();
// ===== 常驻登录入口（恢复 11-24 移除的登录按钮；分权：C端登录卡/管理员退出）=====
(function(){var b=document.createElement('button');b.id='ntg-authbtn';
b.style.cssText='position:fixed;right:16px;bottom:16px;z-index:99997;background:#061824;color:#27FFF9;border:1px solid rgba(39,255,249,.35);border-radius:20px;padding:8px 18px;font-size:13px;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.3)';
function upd(){if(LOGGED){b.textContent=(SOURCE==='admin'?'管理员':'退出登录')+(NAME?'·'+NAME:'');b.title='点击退出登录'}else{b.textContent='登录 / 注册';b.title='登录后使用AI创作'}}
b.onclick=function(){if(LOGGED){location.href='/?s=/photo_auth/otLogout';}else{showLogin(function(){refreshSession().then(function(){location.reload()})});}};
document.body.appendChild(b);upd();setInterval(upd,1500);})();
})();

JS;
        $js = str_replace('__LOGGED__', $logged ? '1' : '0', $js);
        $js = str_replace('__TOKEN__', $token !== '' ? json_encode($token) : '""', $js);
        return $js;
    }

    /**
     * 探测缓存 token 是否仍被引擎认可。
     * 关键点：必须带 Host=ai.eivie.cn（不在引擎 ALLOWED_HOSTS），强制绕过本机信任白名单，
     * 这样只有 token 真正有效才会返回 2xx；否则用 IP Host 会因 trustLocalhost 永远 200 而误判。
     * @return bool
     */
    private function verifyEngineToken($base, $token)
    {
        $url = preg_replace('#^https?://[^/:]+#', 'http://127.0.0.1', $base) . '/trpc/threads.list';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '{}',
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Host: ai.eivie.cn',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        // 只有明确 401 才判定 token 失效。429（限流）/5xx/网络失败一律视为“仍有效”：
        // 否则限流高峰会让每次 bridge 调用都 resetToken，作废在途页面的 token 形成雪崩。
        return ($code !== 401);
    }

    /**
     * 调用引擎 tRPC 接口（内网直连，Host=IP 命中信任白名单，以 admin 身份）
     */
    private function trpcCall($base, $method, $input)
    {
        // 用户管理属运维操作：必须走 loopback（127.0.0.1），这样命中引擎 trustLocalhost，
        // 以 user1=admin 身份管理；若用对外 IP 会因来源非信任网段被 401。
        $url = preg_replace('#^https?://[^/:]+#', 'http://127.0.0.1', $base) . '/trpc/' . $method;
        $payload = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
        if (!$raw) return null;
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /** 引擎账本桥鉴权：仅内网 + 引擎 Bearer，防止外部直接读写会员账本 */
    private function otLedgerGate()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        $okIp = strpos($ip, '192.168.') === 0 || strpos($ip, '172.') === 0
            || strpos($ip, '10.') === 0 || $ip === '127.0.0.1' || $ip === '::1';
        $auth = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
        $tok = NodeToolClient::engineToken(1);
        if (!$okIp || $tok === '' || $auth !== 'Bearer ' . $tok) {
            return json(['status' => 0, 'msg' => 'forbidden']);
        }
        return null;
    }

    /** 引擎计费层读同一账本：会员 ai_tokens 余额 + 累计获得/使用（积分=token） */
    public function otLedgerStatus()
    {
        $deny = $this->otLedgerGate();
        if ($deny) return $deny;
        $mid = intval(input('param.mid', 0));
        if ($mid <= 0) return json(['status' => 0, 'msg' => 'mid无效']);
        $balance = intval(Db::name('member')->where('id', $mid)->value('ai_tokens'));
        $rows = Db::name('ai_token_log')->where('aid', 1)->where('uid', $mid)
            ->field('type,tokens')->select()->toArray();
        $granted = 0; $spent = 0;
        foreach ($rows as $r) {
            $tk = intval($r['tokens']);
            if ($tk > 0) $granted += $tk; else $spent += abs($tk);
        }
        return json(['status' => 1, 'mid' => $mid, 'balance' => $balance,
            'granted' => $granted, 'spent' => $spent]);
    }

    /** 会员当前套餐（ai_token_package）；未开通默认 Free */
    private function otMemberPlan($mid, $aid = 1)
    {
        $pid = $mid > 0 ? intval(Db::name('member')->where('id', $mid)->value('ai_plan_id')) : 0;
        $pkg = $pid > 0 ? Db::name('ai_token_package')->where('aid', $aid)->where('id', $pid)->find() : null;
        if (!$pkg) $pkg = Db::name('ai_token_package')->where('aid', $aid)->where('name', 'Free')->find();
        if (!$pkg) $pkg = Db::name('ai_token_package')->where('aid', $aid)->order('sort asc')->find();
        return [
            'id' => $pkg ? intval($pkg['id']) : 0,
            'name' => $pkg ? (string)$pkg['name'] : 'Free',
            'monthly' => $pkg ? intval($pkg['tokens']) : 0,
            'price' => $pkg ? floatval($pkg['price']) : 0,
            'blurb' => $pkg ? (string)($pkg['description'] ?? '') : '',
        ];
    }

    /** 切换会员套餐：付费档预留支付校验；发放当月额度（task_id 幂等） */
    private function otApplyMemberPlan($mid, $pkgId)
    {
        $m = Db::name('member')->where('id', $mid)->find();
        if (!$m || intval($m['isfreeze']) == 1) return [0, '账号状态异常'];
        $aid = intval($m['aid']);
        $pkg = Db::name('ai_token_package')->where('aid', $aid)->where('id', intval($pkgId))->find();
        if (!$pkg) return [0, '套餐不存在'];
        if (floatval($pkg['price']) > 0) {
            // 支付服务接入点：上线后在此校验已支付订单，未支付拒绝切换
        }
        Db::name('member')->where('id', $mid)->update(['ai_plan_id' => intval($pkg['id'])]);
        $period = date('Y-m');
        $taskId = 'plan:m' . $mid . ':' . $pkg['id'] . ':' . $period;
        $dup = Db::name('ai_token_log')->where('aid', $aid)->where('module', 'ot_workbench')->where('task_id', $taskId)->find();
        if (!$dup && intval($pkg['tokens']) > 0) {
            \app\common\Member::addAiToken($aid, $mid, intval($pkg['tokens']), 'plan_grant', 'ot_workbench', 0, $pkg['name'] . ' 套餐月度发放 ' . $period, $taskId, 'completed', ['source' => 'member_plan']);
        }
        return [1, '已切换至 ' . $pkg['name'] . ' 套餐'];
    }

    /** 浮窗「开通会员/管理套餐」入口：切换会员套餐 */
    public function otSetPlan()
    {
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0) return json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        list($ok, $msg) = $this->otApplyMemberPlan($mid, intval(input('post.plan_id', 0)));
        return json(['status' => $ok, 'msg' => $msg, 'plan' => $this->otMemberPlan($mid)]);
    }

    /** 引擎桥：会员当前套餐 */
    public function otLedgerPlan()
    {
        $deny = $this->otLedgerGate();
        if ($deny) return $deny;
        $mid = intval(input('param.mid', 0));
        if ($mid <= 0) return json(['status' => 0, 'msg' => 'missing mid']);
        return json(['status' => 1, 'plan' => $this->otMemberPlan($mid)]);
    }

    /** 引擎桥：切换会员套餐（与浮窗同一账本/同一记录） */
    public function otLedgerSetPlan()
    {
        $deny = $this->otLedgerGate();
        if ($deny) return $deny;
        $mid = intval(input('param.mid', 0));
        if ($mid <= 0) return json(['status' => 0, 'msg' => 'missing mid']);
        list($ok, $msg) = $this->otApplyMemberPlan($mid, intval(input('post.package_id', 0)));
        return json(['status' => $ok, 'msg' => $msg, 'plan' => $this->otMemberPlan($mid)]);
    }

    /** 引擎提交前硬闸门：会员余额≤0 或 余额<本次估算 → 拒绝提交（暂停任务） */
    public function otLedgerGateCheck()
    {
        $deny = $this->otLedgerGate();
        if ($deny) return $deny;
        $mid = intval(input('param.mid', 0));
        if ($mid <= 0) return json(['status' => 1, 'allow' => 1]);
        $bal = intval(Db::name('member')->where('id', $mid)->value('ai_tokens'));
        if ($bal <= 0) return json(['status' => 1, 'allow' => 0, 'balance' => $bal, 'need' => 0, 'msg' => 'AI点数余额不足，任务已暂停，请充值后继续']);
        $modelId = trim((string)input('param.model', ''));
        $kind = trim((string)input('param.kind', ''));
        $need = 0;
        $model = $modelId !== '' ? Db::name('ai_model')->where('aid', 1)->where('model_id', $modelId)->find() : null;
        if ($model) {
            $cfg = $this->otBillingCfg();
            if (($model['type'] ?? '') === 'text') {
                $cost = \ai\AiHelper::calcTokenCost($model, ['_est_usage' => ['prompt_tokens' => 50, 'completion_tokens' => 1000]], 1, 0, $cfg['rate'], $cfg['mult']);
                $need = max(0, intval($cost['tokens']));
            } elseif (($model['type'] ?? '') === 'video') {
                $secs = floatval(input('param.duration', 0));
                if ($secs <= 0) $secs = 8; // 视频默认时长估算
                $need = intval(round(floatval($model['charge_value']) * $cfg['rate'] * $cfg['mult'] * $secs));
            } else {
                $cost = \ai\AiHelper::calcTokenCost($model, [], 1, 0, $cfg['rate'], $cfg['mult']);
                $need = max(0, intval($cost['tokens']));
            }
        }
        if ($need > 0 && $bal < $need) return json(['status' => 1, 'allow' => 0, 'balance' => $bal, 'need' => $need, 'msg' => 'AI点数余额不足，任务已暂停，请充值后继续']);
        return json(['status' => 1, 'allow' => 1, 'balance' => $bal, 'need' => $need]);
    }

    /** 记录当前登录会员使用的引擎用户（单活跃会员/共享引擎账户场景） */
    private function otRememberMember($mid)
    {
        $eu = Db::name('photo_engine_user')->where('aid', 1)->find();
        if (!$eu || empty($eu['engine_user_id'])) return;
        cache('ot_engine_member_' . $eu['engine_user_id'], intval($mid), 7 * 86400);
    }

    /** 共享引擎用户 → 会员：登录映射优先，其次最近生成的 project 标记 `_m{mid}` */
    public function otLedgerMid()
    {
        $deny = $this->otLedgerGate();
        if ($deny) return $deny;
        $uid = trim((string)input('param.engine_user', ''));
        if ($uid === '') return json(['status' => 0, 'msg' => 'engine_user无效']);
        $mapped = intval(cache('ot_engine_member_' . $uid));
        if ($mapped > 0) return json(['status' => 1, 'mid' => $mapped]);
        // 引擎会话用户（如 "1"）与引擎 user_id 不同：回退到本租户引擎用户的活跃会员映射
        $eu = Db::name('photo_engine_user')->where('aid', 1)->find();
        if ($eu && !empty($eu['engine_user_id'])) {
            $mapped = intval(cache('ot_engine_member_' . $eu['engine_user_id']));
            if ($mapped > 0) return json(['status' => 1, 'mid' => $mapped]);
        }
        $tok = NodeToolClient::engineToken(1);
        $base = NodeToolClient::getStudioApiBase(1);
        if ($tok === '' || $base === '') return json(['status' => 0, 'msg' => '引擎不可用']);
        $ch = curl_init($base . '/trpc/generations.list?input=' . urlencode(json_encode(['json' => ['limit' => 500]])));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $d = json_decode((string)$raw, true);
        $gens = $d['result']['data']['generations'] ?? [];
        $mid = 0;
        if (is_array($gens)) {
            foreach ($gens as $g) {
                $pid = (string)($g['project_id'] ?? '');
                if (strpos($pid, $uid) !== 0) continue;
                if (preg_match('/_m(\d+)$/', $pid, $m)) { $mid = intval($m[1]); break; }
            }
        }
        return json(['status' => 1, 'mid' => $mid]);
    }

    /** 引擎计费层写同一账本：充值/套餐发放/消费/调整，task_id 幂等 */
    public function otLedgerAdd()
    {
        $deny = $this->otLedgerGate();
        if ($deny) return $deny;
        if (!request()->isPost()) return json(['status' => 0, 'msg' => '非法请求']);
        $mid = intval(input('post.mid', 0));
        $delta = intval(input('post.delta', 0));
        $type = trim((string)input('post.type', 'adjustment'));
        $remark = trim((string)input('post.remark', '引擎账本同步'));
        $taskId = trim((string)input('post.task_id', ''));
        if ($mid <= 0 || $delta === 0) return json(['status' => 0, 'msg' => '参数无效']);
        $allow = ['recharge', 'consume', 'adjustment', 'plan_grant', 'signup_grant', 'refund'];
        if (!in_array($type, $allow, true)) $type = 'adjustment';
        if ($taskId !== '') {
            $dup = Db::name('ai_token_log')->where('aid', 1)->where('uid', $mid)
                ->where('module', 'ot_workbench')->where('task_id', $taskId)->find();
            if ($dup) return json(['status' => 1, 'dup' => 1, 'balance' => intval(Db::name('member')->where('id', $mid)->value('ai_tokens'))]);
        }
        $rs = \app\common\Member::addAiToken(1, $mid, $delta, $type, 'ot_workbench', 0, $remark, $taskId !== '' ? $taskId : 0, 'completed', json_encode(['source' => 'engine_ledger'], JSON_UNESCAPED_UNICODE));
        $balance = intval(Db::name('member')->where('id', $mid)->value('ai_tokens'));
        return json(['status' => 1, 'balance' => $balance, 'rs' => $rs ? 1 : 0]);
    }
}
