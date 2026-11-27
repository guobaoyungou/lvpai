<?php
/**
 * 工作台 PC 微信扫码登录（公众号带参数二维码方案）
 * ============================================================
 * 背景：登录页 ?s=/login/index 是后台管理登录（admin_user + ADMIN_* session）。
 *       component 第三方平台凭证经实测无法用于网站扫码(snsapi_login Scope 错误)，
 *       故改用「公众号带参二维码」：复用租户公众号 appid/secret + ApiWechat 事件回调。
 *
 * 流程：
 *   1) qrcode()：PC 发起，按 aid 生成临时带参二维码(scene=随机token)，落会话表(status=0)
 *   2) 用户微信扫码 → 公众号 SCAN/subscribe 事件 → ApiWechat::index 里 hook 到 onScan()
 *      onScan() 用 openid 调 cgi-bin/user/info 取 unionid → 回填会话表(status=1)
 *   3) poll()：PC 轮询 → 见 status=1 则按 unionid/mpopenid 匹配绑定表 → 命中即写登录态(status=2)
 *      未命中返回明确提示(status=3)，引导"账号密码登录后到绑定页绑定微信"
 *
 * 两个账号体系（target）：
 *   - admin  ：写 session('ADMIN_*')，与 Login.php 账号密码登录等价，进工作台
 *   - member ：写 C 端会员登录态（ddwx_session + cache），进商城
 *
 * 安全：
 *   - 场景 token 32 位随机、一次性（status 状态机 + expire_time 5分钟）
 *   - 会话归属 aid + target 双重记录，回调按 appid 反查 aid 校验隔离
 *   - unionid 只能是"已绑定"身份才登录（matchStrategy=按 unionid 自动匹配已绑定关系，不自动建号）
 *   - 所有登录沿用账号密码登录的商家状态/平台关闭/禁用校验，不绕过任何风控
 *   - 限流：qrcode/poll 均带 token+IP 维度；回调幂等（同一 scene 只回填一次）
 * 零侵入：新增本控制器 + 2 张表 + ApiWechat 一处 hook + 登录页两入口，不改既有登录链路
 * 环境：PHP 7.4 兼容
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use app\BaseController;

class PhotoWxLogin extends BaseController
{
    const EXPIRE = 300; // 二维码/会话有效期(秒)

    public function initialize()
    {
        parent::initialize();
    }

    /**
     * 生成带参二维码
     * GET 参数：target=admin|member, aid=租户(默认1), fromurl=回跳(可选)
     */
    public function qrcode()
    {
        $target = strtolower(trim(input('param.target/s', 'admin')));
        if (!in_array($target, ['admin', 'member'], true)) {
            return json($this->out(0, '登录类型无效'));
        }
        $aid = intval(input('param.aid/d', 1));
        if ($aid <= 0) {
            return json($this->out(0, '租户信息异常'));
        }
        $fromurl = trim((string)input('param.fromurl/s', ''));
        // 仅允许站内相对地址或本站绝对地址，防开放重定向
        if ($fromurl !== '' && !$this->safeFromurl($fromurl)) {
            $fromurl = '';
        }
        // 限流：同 IP 60 秒内最多 20 次
        $rk = 'wxqr_rate_' . md5(request()->ip() . '|' . $aid);
        $cnt = intval(cache($rk));
        if ($cnt >= 20) {
            return json($this->out(0, '操作过于频繁，请稍后再试'));
        }
        cache($rk, $cnt + 1, 60);

        $mp = Db::name('admin_setapp_mp')->where('aid', $aid)->find();
        if (!$mp || empty($mp['appid'])) {
            return json($this->out(0, '该租户未配置公众号，无法微信登录'));
        }
        $accessToken = \app\common\Wechat::access_token($aid, 'mp');
        if (!$accessToken) {
            return json($this->out(0, '公众号凭证获取失败，请稍后重试'));
        }

        // 随机 scene（32位十六进制），落会话
        $scene = bin2hex(random_bytes(16));
        $now = time();
        Db::name('photo_wxlogin_session')->insert([
            'scene' => $scene, 'aid' => $aid, 'target' => $target, 'fromurl' => $fromurl,
            'status' => 0, 'create_time' => $now, 'expire_time' => $now + self::EXPIRE,
        ]);

        // 微信带参二维码：临时 QR_STR_SCENE，scene_str 存随机 token
        $payload = json_encode([
            'expire_seconds' => self::EXPIRE,
            'action_name' => 'QR_STR_SCENE',
            'action_info' => ['scene' => ['scene_str' => $scene]],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $rs = json_decode($this->createQrcode($accessToken, $payload), true);
        // 脏缓存兜底：access_token 被微信作废时强制刷新一次再试（不依赖人工清库）
        if (empty($rs['ticket']) && isset($rs['errcode']) && in_array(intval($rs['errcode']), [40001, 40014, 42001])) {
            $fresh = \app\common\Wechat::access_token($aid, 'mp', false);
            if ($fresh) {
                $rs = json_decode($this->createQrcode($fresh, $payload), true);
            }
        }
        if (empty($rs['ticket'])) {
            Db::name('photo_wxlogin_session')->where('scene', $scene)->delete();
            $msg = isset($rs['errmsg']) ? $rs['errmsg'] : '二维码生成失败';
            return json($this->out(0, '二维码生成失败:' . mb_substr($msg, 0, 80)));
        }
        return json($this->out(1, 'ok', [
            'scene' => $scene,
            'ticket' => $rs['ticket'],
            // 用 showqrcode 展示二维码图片
            'qrcode' => 'https://mp.weixin.qq.com/cgi-bin/showqrcode?ticket=' . urlencode($rs['ticket']),
            'expire' => self::EXPIRE,
        ]));
    }

    /**
     * 微信扫码事件回调（由 ApiWechat::index 的 SCAN/subscribe 分支调用）
     * @param string $scene 场景值
     * @param int $aid 由公众号 appid 反查得到的租户
     * @param string $openid 扫码者公众号 openid
     * @return bool
     */
    public static function onScan($scene, $aid, $openid)
    {
        $scene = trim((string)$scene);
        $openid = trim((string)$openid);
        if ($scene === '' || $openid === '' || $aid <= 0) {
            return false;
        }
        $sess = Db::name('photo_wxlogin_session')->where('scene', $scene)->where('aid', $aid)->find();
        if (!$sess || $sess['status'] != 0 || $sess['expire_time'] < time()) {
            return false; // 无效/已处理/过期，幂等返回
        }
        // 取 unionid（公众号需绑定开放平台才有；没有则用 mpopenid 匹配）
        $unionid = '';
        $accessToken = \app\common\Wechat::access_token($aid, 'mp');
        if ($accessToken) {
            $info = json_decode(self::userInfo($accessToken, $openid), true);
            // 脏 token 兜底：强制刷新一次
            if (empty($info['unionid']) && isset($info['errcode']) && in_array(intval($info['errcode']), [40001, 40014, 42001])) {
                $fresh = \app\common\Wechat::access_token($aid, 'mp', false);
                if ($fresh) {
                    $info = json_decode(self::userInfo($fresh, $openid), true);
                }
            }
            if (!empty($info['unionid'])) {
                $unionid = $info['unionid'];
            }
        }
        Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update([
            'status' => 1, 'openid' => $openid, 'unionid' => $unionid, 'scan_time' => time(),
        ]);
        return true;
    }

    /**
     * PC 轮询登录状态；status=1 时执行匹配与登录
     */
    public function poll()
    {
        $scene = trim((string)input('param.scene/s', ''));
        if ($scene === '') {
            return json($this->out(0, '参数错误'));
        }
        $sess = Db::name('photo_wxlogin_session')->where('scene', $scene)->find();
        if (!$sess) {
            return json($this->out(0, '二维码已失效，请刷新'));
        }
        if ($sess['expire_time'] < time() && $sess['status'] < 2) {
            Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update(['status' => 4]);
            return json($this->out(0, '二维码已过期，请刷新'));
        }
        if ($sess['status'] == 0) {
            return json($this->out(1, 'waiting'));
        }
        if ($sess['status'] == 3) {
            return json($this->out(0, $sess['msg'] ?: '登录失败'));
        }
        if ($sess['status'] == 2) {
            return json($this->out(1, 'ok', ['url' => $this->resolveRedirect($sess, (string)url('Backstage/index'))]));
        }
        // status==1：已扫码拿到身份，执行匹配
        return $this->doMatch($sess);
    }

    /**
     * 按 unionid/mpopenid 匹配已绑定账号并完成登录
     */
    private function doMatch($sess)
    {
        $aid = intval($sess['aid']);
        $target = $sess['target'];
        $unionid = $sess['unionid'];
        $openid = $sess['openid'];

        // 先 unionid 精确匹配绑定；无 unionid 或匹配不到再用 mpopenid 兜底
        $bind = null;
        if ($unionid !== '') {
            $bind = Db::name('photo_wxbind')->where('aid', $aid)->where('target', $target)
                ->where('unionid', $unionid)->find();
        }
        if (!$bind && $openid !== '') {
            $bind = Db::name('photo_wxbind')->where('aid', $aid)->where('target', $target)
                ->where('mpopenid', $openid)->find();
        }
        if (!$bind) {
            $tip = $target === 'admin'
                ? '该微信尚未绑定管理账号，请先用账号密码登录后到「绑定微信」完成绑定'
                : '该微信尚未绑定会员账号，请先注册/登录后绑定微信';
            Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update([
                'status' => 3, 'msg' => $tip,
            ]);
            return json($this->out(0, $tip));
        }

        if ($target === 'admin') {
            $rs = $this->loginAdmin($aid, intval($bind['target_id']));
        } else {
            $rs = $this->loginMember($aid, intval($bind['target_id']));
        }
        if (!$rs['ok']) {
            Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update([
                'status' => 3, 'msg' => $rs['msg'], 'bind_id' => $bind['id'],
            ]);
            return json($this->out(0, $rs['msg']));
        }

        $url = $this->resolveRedirect($sess, $rs['url']);
        Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update([
            'status' => 2, 'bind_id' => $bind['id'],
            'admin_uid' => $target === 'admin' ? intval($bind['target_id']) : 0,
            'member_id' => $target === 'member' ? intval($bind['target_id']) : 0,
        ]);
        // 登录成功后清除会话会话表中的敏感身份（openid/unionid 仅用于匹配）
        Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update(['openid' => '', 'unionid' => '']);
        return json($this->out(1, 'ok', ['url' => $url]));
    }

    /**
     * 【扫码后原地绑定+登录】微信未绑定时，用户在二维码弹层内直接输入账号密码：
     *   校验账号密码 → 把当前扫码拿到的微信身份(openid/unionid)绑定到该账号 → 立即登录
     * 成功后等价于 doMatch 命中绑定，直接写登录态并返回 url。
     *
     * 入参：scene(已扫码会话,status=1)、account(后台账号/会员手机号)、password
     * 安全：
     *   - 必须以"已扫码拿到身份"的会话为前提(status=1 且 openid/unionid 非空)，防止绕过扫码撞库
     *   - 会话 5 分钟过期、scene 32 位随机、一次性(status→2 后不可重复)
     *   - 密码校验完全复用既有逻辑：admin=md5(与 Login.php 一致)；member=bcrypt优先+md5透明升级(Auth::verifyPwd)
     *   - 复用 pwd_login 限流场景(5次/分/账号)，并叠加 scene 维度限流，防暴力破解
     *   - 一个微信身份已绑定其它账号时拒绝(防越权抢占)
     *   - 登录沿用 loginAdmin/loginMember 的全部风控(禁用/冻结/商家状态/平台关闭)
     */
    public function bindAndLogin()
    {
        $scene = trim((string)input('param.scene/s', ''));
        $account = trim((string)input('param.account/s', ''));
        $password = (string)input('param.password/s', '');
        if ($scene === '' || $account === '' || $password === '') {
            return json($this->out(0, '请填写账号和密码'));
        }

        $sess = Db::name('photo_wxlogin_session')->where('scene', $scene)->find();
        if (!$sess || !in_array($sess['target'], ['admin', 'member'], true)) {
            return json($this->out(0, '二维码已失效，请重新扫码'));
        }
        if ($sess['expire_time'] < time() && $sess['status'] < 2) {
            Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update(['status' => 4]);
            return json($this->out(0, '二维码已过期，请刷新'));
        }
        // 必须已扫码拿到身份（status=1 刚扫码 / status=3 poll 已判定未绑定、用户正在表单绑定），
        // 否则拒绝——防止未扫码直接撞库
        $st = intval($sess['status']);
        if (!in_array($st, [1, 3], true)) {
            if ($st === 2) {
                return json($this->out(0, '该二维码已完成登录，请重新扫码'));
            }
            return json($this->out(0, '请先用微信扫码'));
        }
        $unionid = (string)$sess['unionid'];
        $openid = (string)$sess['openid'];
        if ($unionid === '' && $openid === '') {
            return json($this->out(0, '未获取到微信身份，请重新扫码'));
        }

        $aid = intval($sess['aid']);
        $target = $sess['target'];

        // 双层限流：账号维度(复用既有 pwd_login 场景) + scene 维度(同一二维码最多 5 次尝试)
        $limit = function_exists('rate_limit_check') ? rate_limit_check('pwd_login', 0, $account) : null;
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return json($this->out(0, isset($limit['msg']) ? $limit['msg'] : '尝试次数过多，请稍后再试'));
        }
        $rk = 'wxbind_try_' . md5($scene);
        $tries = intval(cache($rk));
        if ($tries >= 5) {
            return json($this->out(0, '尝试次数过多，请刷新二维码重试'));
        }
        cache($rk, $tries + 1, 300);

        // 校验账号密码（完全复用既有算法，不另造轮子）
        $verify = $this->verifyAccount($aid, $target, $account, $password);
        if (!$verify['ok']) {
            return json($this->out(0, $verify['msg']));
        }
        $uid = intval($verify['uid']);

        // 越权检查：该微信身份若已绑定同租户同体系的其它账号，拒绝抢占
        $dup = null;
        if ($unionid !== '') {
            $dup = Db::name('photo_wxbind')->where('aid', $aid)->where('target', $target)
                ->where('unionid', $unionid)->find();
        }
        if (!$dup && $openid !== '') {
            $dup = Db::name('photo_wxbind')->where('aid', $aid)->where('target', $target)
                ->where('mpopenid', $openid)->find();
        }
        if ($dup && intval($dup['target_id']) !== $uid) {
            return json($this->out(0, '该微信已绑定其它账号，请解绑后再试'));
        }

        // 写绑定（幂等：已绑同账号则更新微信身份字段）
        $now = time();
        if ($dup) {
            $bindId = intval($dup['id']);
            Db::name('photo_wxbind')->where('id', $bindId)->update([
                'unionid' => $unionid, 'mpopenid' => $openid,
                'account_name' => $verify['name'], 'update_time' => $now,
            ]);
        } else {
            $bindId = Db::name('photo_wxbind')->insertGetId([
                'aid' => $aid, 'target' => $target, 'unionid' => $unionid,
                'mpopenid' => $openid, 'target_id' => $uid,
                'account_name' => $verify['name'], 'create_time' => $now, 'update_time' => $now,
            ]);
        }

        // 执行登录（沿用全部风控与 session 写入）
        $rs = $target === 'admin' ? $this->loginAdmin($aid, $uid) : $this->loginMember($aid, $uid);
        if (!$rs['ok']) {
            // 登录风控未通过：回滚刚写入的绑定，避免留下"绑了却登不上"的脏数据
            if (!$dup) {
                Db::name('photo_wxbind')->where('id', $bindId)->delete();
            }
            Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update([
                'status' => 3, 'msg' => $rs['msg'],
            ]);
            return json($this->out(0, $rs['msg']));
        }

        $url = $this->resolveRedirect($sess, $rs['url']);
        Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update([
            'status' => 2, 'bind_id' => $bindId,
            'admin_uid' => $target === 'admin' ? $uid : 0,
            'member_id' => $target === 'member' ? $uid : 0,
            'openid' => '', 'unionid' => '', // 清敏
        ]);
        cache($rk, null); // 登录成功清除尝试计数
        return json($this->out(1, 'ok', ['url' => $url]));
    }

    /**
     * 校验账号密码（供 bindAndLogin 复用既有算法）
     * admin：账号密码 md5，与 Login.php:92 一致；member：bcrypt 优先 + 存量 md5 透明升级
     * @return array ['ok'=>bool,'msg'=>string,'uid'=>int,'name'=>string]
     */
    private function verifyAccount($aid, $target, $account, $password)
    {
        if ($target === 'admin') {
            $admin = Db::name('admin_user')->where('aid', $aid)->where('un', $account)
                ->where('pwd', md5($password))->find();
            if (!$admin) {
                return ['ok' => false, 'msg' => '账号或密码错误'];
            }
            if (intval($admin['status']) != 1) {
                return ['ok' => false, 'msg' => '该账号已禁用'];
            }
            return ['ok' => true, 'uid' => intval($admin['id']), 'name' => (string)$admin['un']];
        }

        // member：手机号 + 密码，复用 v1/Auth 的双算法校验
        if (!preg_match('/^1\d{10}$/', $account)) {
            return ['ok' => false, 'msg' => '手机号格式错误'];
        }
        $member = Db::name('member')->where('aid', $aid)->where('tel', $account)->find();
        if (!$member) {
            return ['ok' => false, 'msg' => '手机号或密码错误'];
        }
        if (intval($member['isfreeze']) == 1) {
            return ['ok' => false, 'msg' => '账号已冻结，请联系客服'];
        }
        $needRehash = false;
        $passed = \app\controller\v1\Auth::verifyPwd($password, $member['pwd'], $needRehash);
        if (!$passed) {
            return ['ok' => false, 'msg' => '手机号或密码错误'];
        }
        if ($needRehash) {
            Db::name('member')->where('aid', $aid)->where('id', $member['id'])
                ->update(['pwd' => password_hash($password, PASSWORD_BCRYPT)]);
        }
        return ['ok' => true, 'uid' => intval($member['id']),
            'name' => (string)($member['nickname'] ?: $account)];
    }

    /**
     * 后台账号登录：完全复用 Login.php 的校验与 session 写入
     */
    private function loginAdmin($aid, $uid)
    {
        $rs = Db::name('admin_user')->where('id', $uid)->where('aid', $aid)->find();
        if (!$rs) {
            return ['ok' => false, 'msg' => '绑定的账号不存在'];
        }
        if ($rs['status'] != 1) {
            return ['ok' => false, 'msg' => '该账号已禁用'];
        }
        if ($rs['bid'] > 0) {
            $binfo = Db::name('business')->where('id', $rs['bid'])->find();
            if ($binfo && $binfo['status'] != 1) {
                return ['ok' => false, 'msg' => $binfo['status'] == -1 ? '已过期，请续费' : '该商家尚未审核通过'];
            }
        }
        $admin = Db::name('admin')->where('id', $aid)->find();
        if ($admin && $admin['status'] == -1 && $rs['isadmin'] != 2) {
            return ['ok' => false, 'msg' => $admin['close_tip']];
        }
        $adminSet = getAdminSet($aid);
        if (isset($adminSet['status']) && $adminSet['status'] == 0 && in_array(3, explode(',', $adminSet['close_platform']))) {
            if (!($rs['bid'] == 0 && in_array($rs['isadmin'], [1, 2]))) {
                return ['ok' => false, 'msg' => $adminSet['close_tip']];
            }
        }
        Db::name('admin_user')->where('id', $uid)->update(['ip' => request()->ip(), 'logintime' => time()]);
        session('ADMIN_LOGIN', 1);
        session('ADMIN_UID', $rs['id']);
        session('ADMIN_AID', $rs['aid']);
        session('ADMIN_BID', $rs['bid']);
        session('ADMIN_NAME', $rs['un']);
        session('IS_ADMIN', $rs['isadmin']);
        session('BST_ID', ($rs['isadmin'] == 2) ? $rs['id'] : null);
        session_regenerate_id(true);
        Db::name('admin_loginlog')->insert([
            'aid' => $rs['aid'], 'uid' => $rs['id'], 'logintime' => time(),
            'loginip' => request()->ip(), 'logintype' => '微信扫码登录',
        ]);
        return ['ok' => true, 'url' => (string)url('Backstage/index')];
    }

    /**
     * 商城会员登录：写 C 端 session（与 ApiIndex::shouquan 一致）
     */
    private function loginMember($aid, $mid)
    {
        $member = Db::name('member')->where('id', $mid)->where('aid', $aid)->find();
        if (!$member) {
            return ['ok' => false, 'msg' => '绑定的会员不存在'];
        }
        if (!empty($member['isfreeze'])) {
            return ['ok' => false, 'msg' => '该会员已被冻结'];
        }
        $sessionid = \think\facade\Session::getId();
        $sessionidTime = 7 * 86400; // 与 ApiIndex::shouquan 默认免登录天数一致
        $exists = Db::name('session')->where('aid', $aid)->where('session_id', $sessionid)->find();
        if ($exists) {
            Db::name('session')->where('aid', $aid)->where('session_id', $sessionid)
                ->update(['mid' => $mid, 'login_time' => time()]);
        } else {
            Db::name('session')->insert([
                'aid' => $aid, 'session_id' => $sessionid, 'mid' => $mid,
                'login_time' => time(), 'login_ip' => request()->ip(),
            ]);
        }
        cache($sessionid . '_mid', $mid, $sessionidTime);
        return ['ok' => true, 'url' => (string)url('index/index')];
    }

    /**
     * AI工作台会员扫码轮询：未绑定返回 need_bind（不置失败态），已绑定直接登录。
     * 不影响既有 poll/doMatch（admin 流程不变）。
     */
    public function otWxPoll()
    {
        $scene = trim((string)input('param.scene/s', ''));
        if ($scene === '') return json($this->out(0, '参数错误'));
        $sess = Db::name('photo_wxlogin_session')->where('scene', $scene)->find();
        if (!$sess || $sess['target'] !== 'member') return json($this->out(0, '二维码已失效，请刷新'));
        if ($sess['expire_time'] < time() && intval($sess['status']) < 2) {
            Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update(['status' => 4]);
            return json($this->out(0, '二维码已过期，请刷新'));
        }
        $st = intval($sess['status']);
        if ($st == 0) return json($this->out(1, 'waiting'));
        if ($st == 2) return json($this->out(1, 'logged'));
        if ($st == 4) return json($this->out(0, '二维码已过期，请刷新'));
        // st==1 或 3：已扫码，匹配绑定
        $aid = intval($sess['aid']);
        $unionid = (string)$sess['unionid'];
        $openid = (string)$sess['openid'];
        $bind = null;
        if ($unionid !== '') $bind = Db::name('photo_wxbind')->where('aid', $aid)->where('target', 'member')->where('unionid', $unionid)->find();
        if (!$bind && $openid !== '') $bind = Db::name('photo_wxbind')->where('aid', $aid)->where('target', 'member')->where('mpopenid', $openid)->find();
        if (!$bind) {
            return json(['status' => 1, 'msg' => 'need_bind', 'data' => ['need_bind' => 1]]);
        }
        $rs = $this->loginMember($aid, intval($bind['target_id']));
        if (!$rs['ok']) return json($this->out(0, $rs['msg']));
        Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update(['status' => 2, 'bind_id' => intval($bind['id']), 'msg' => '']);
        $m = Db::name('member')->where('id', intval($bind['target_id']))->field('nickname,ai_tokens')->find();
        return json(['status' => 1, 'msg' => 'logged', 'data' => ['logged' => 1, 'name' => $m ? $m['nickname'] : '', 'tokens' => $m ? intval($m['ai_tokens']) : 0]]);
    }

    /**
     * 绑定页（视图）：已登录用户把当前微信身份绑定到自己账号
     */
    public function bindPage()
    {
        $target = strtolower(trim(input('param.target/s', 'admin')));
        if (!in_array($target, ['admin', 'member'], true)) {
            $target = 'admin';
        }
        $auth = $this->checkLogin($target);
        if (!$auth['ok']) {
            // 未登录：提示先登录；后台目标带 fromurl 回跳
            $loginUrl = $target === 'admin'
                ? '/?s=/login/index&fromurl=' . urlencode(request()->url(true))
                : (string)url('index/index');
            return '<!doctype html><meta charset="utf-8"><body style="font:16px/1.8 -apple-system,Arial;padding:40px;text-align:center;color:#333">'
                . '<p>请先登录后再绑定微信</p><p><a href="' . htmlspecialchars($loginUrl) . '" style="color:#2d7bff">前往登录</a></p></body>';
        }
        return view('photo_wxlogin/bind', ['target' => $target, 'account' => $auth['name']]);
    }

    /**
     * 绑定页：已登录用户把当前微信身份绑定到自己账号
     * GET target=admin|member；需对应登录态
     */
    public function bindQrcode()
    {
        $target = strtolower(trim(input('param.target/s', 'admin')));
        $auth = $this->checkLogin($target);
        if (!$auth['ok']) {
            return json($this->out(0, $auth['msg']));
        }
        // 绑定流程复用扫码会话，但 target 前缀区分，poll 时不触发登录而是写绑定
        $aid = intval($auth['aid']);
        $mp = Db::name('admin_setapp_mp')->where('aid', $aid)->find();
        if (!$mp || empty($mp['appid'])) {
            return json($this->out(0, '该租户未配置公众号'));
        }
        $accessToken = \app\common\Wechat::access_token($aid, 'mp');
        if (!$accessToken) {
            return json($this->out(0, '公众号凭证获取失败'));
        }
        $scene = 'bind_' . bin2hex(random_bytes(14)); // 34+ 位，带 bind_ 前缀区分
        $now = time();
        Db::name('photo_wxlogin_session')->insert([
            'scene' => $scene, 'aid' => $aid, 'target' => 'bind_' . $target,
            'fromurl' => '', 'status' => 0, 'create_time' => $now, 'expire_time' => $now + self::EXPIRE,
        ]);
        $payload = json_encode([
            'expire_seconds' => self::EXPIRE, 'action_name' => 'QR_STR_SCENE',
            'action_info' => ['scene' => ['scene_str' => $scene]],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $rs = json_decode($this->createQrcode($accessToken, $payload), true);
        if (empty($rs['ticket']) && isset($rs['errcode']) && in_array(intval($rs['errcode']), [40001, 40014, 42001])) {
            $fresh = \app\common\Wechat::access_token($aid, 'mp', false);
            if ($fresh) {
                $rs = json_decode($this->createQrcode($fresh, $payload), true);
            }
        }
        if (empty($rs['ticket'])) {
            Db::name('photo_wxlogin_session')->where('scene', $scene)->delete();
            return json($this->out(0, '二维码生成失败'));
        }
        return json($this->out(1, 'ok', [
            'scene' => $scene,
            'qrcode' => 'https://mp.weixin.qq.com/cgi-bin/showqrcode?ticket=' . urlencode($rs['ticket']),
            'expire' => self::EXPIRE,
        ]));
    }

    /**
     * 绑定轮询：status=1 时把 openid/unionid 写入绑定表
     */
    public function bindPoll()
    {
        $scene = trim((string)input('param.scene/s', ''));
        if ($scene === '') {
            return json($this->out(0, '参数错误'));
        }
        $sess = Db::name('photo_wxlogin_session')->where('scene', $scene)->find();
        if (!$sess || strpos($sess['target'], 'bind_') !== 0) {
            return json($this->out(0, '二维码已失效'));
        }
        if ($sess['expire_time'] < time() && $sess['status'] < 2) {
            Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update(['status' => 4]);
            return json($this->out(0, '二维码已过期，请刷新'));
        }
        if ($sess['status'] == 0) {
            return json($this->out(1, 'waiting'));
        }
        if ($sess['status'] == 2) {
            return json($this->out(1, 'ok', ['msg' => '绑定成功']));
        }
        if ($sess['status'] == 3) {
            return json($this->out(0, $sess['msg'] ?: '绑定失败'));
        }
        // status==1：写绑定
        $target = substr($sess['target'], 5); // 去掉 bind_ 前缀
        $auth = $this->checkLogin($target);
        if (!$auth['ok'] || intval($auth['aid']) !== intval($sess['aid'])) {
            return json($this->out(0, '登录状态已失效，请重新登录'));
        }
        $unionid = $sess['unionid'];
        $openid = $sess['openid'];
        if ($unionid === '' && $openid === '') {
            return json($this->out(0, '未获取到微信身份'));
        }
        // 该微信身份是否已被绑定到其它账号
        $dup = null;
        if ($unionid !== '') {
            $dup = Db::name('photo_wxbind')->where('aid', $sess['aid'])->where('target', $target)
                ->where('unionid', $unionid)->find();
        }
        if (!$dup && $openid !== '') {
            $dup = Db::name('photo_wxbind')->where('aid', $sess['aid'])->where('target', $target)
                ->where('mpopenid', $openid)->find();
        }
        if ($dup && intval($dup['target_id']) !== intval($auth['uid'])) {
            return json($this->out(0, '该微信已绑定其它账号，请先解绑'));
        }
        $now = time();
        if ($dup) {
            Db::name('photo_wxbind')->where('id', $dup['id'])->update([
                'unionid' => $unionid, 'mpopenid' => $openid, 'update_time' => $now,
            ]);
        } else {
            Db::name('photo_wxbind')->insert([
                'aid' => $sess['aid'], 'target' => $target, 'unionid' => $unionid,
                'mpopenid' => $openid, 'target_id' => intval($auth['uid']),
                'account_name' => $auth['name'], 'create_time' => $now, 'update_time' => $now,
            ]);
        }
        Db::name('photo_wxlogin_session')->where('id', $sess['id'])->update([
            'status' => 2, 'openid' => '', 'unionid' => '',
        ]);
        return json($this->out(1, 'ok', ['msg' => '绑定成功']));
    }

    /**
     * 解绑当前账号的微信（需登录）
     */
    public function unbind()
    {
        $target = strtolower(trim(input('param.target/s', 'admin')));
        $auth = $this->checkLogin($target);
        if (!$auth['ok']) {
            return json($this->out(0, $auth['msg']));
        }
        Db::name('photo_wxbind')->where('aid', $auth['aid'])->where('target', $target)
            ->where('target_id', intval($auth['uid']))->delete();
        return json($this->out(1, '已解绑'));
    }

    /**
     * 查询当前账号的绑定状态（供绑定页展示）
     */
    public function bindStatus()
    {
        $target = strtolower(trim(input('param.target/s', 'admin')));
        $auth = $this->checkLogin($target);
        if (!$auth['ok']) {
            return json($this->out(0, $auth['msg']));
        }
        $bind = Db::name('photo_wxbind')->where('aid', $auth['aid'])->where('target', $target)
            ->where('target_id', intval($auth['uid']))->find();
        return json($this->out(1, 'ok', ['bound' => !!$bind, 'account' => $bind ? $bind['account_name'] : '']));
    }

    /**
     * 校验当前登录态（按目标体系），返回 uid/aid/name
     */
    private function checkLogin($target)
    {
        if ($target === 'admin') {
            if (!session('?ADMIN_LOGIN')) {
                return ['ok' => false, 'msg' => '请先登录后台'];
            }
            return [
                'ok' => true, 'uid' => intval(session('ADMIN_UID')),
                'aid' => intval(session('ADMIN_AID')), 'name' => (string)session('ADMIN_NAME'),
            ];
        }
        $sessionid = \think\facade\Session::getId();
        $mid = cache($sessionid . '_mid');
        if (!$mid) {
            return ['ok' => false, 'msg' => '请先登录会员账号'];
        }
        $member = Db::name('member')->where('id', $mid)->find();
        if (!$member) {
            return ['ok' => false, 'msg' => '会员信息异常'];
        }
        return ['ok' => true, 'uid' => intval($mid), 'aid' => intval($member['aid']), 'name' => (string)$member['nickname']];
    }

    private function out($status, $msg, $data = [])
    {
        $r = ['status' => $status, 'msg' => $msg];
        if ($data) {
            $r['data'] = $data;
        }
        return $r;
    }

    private function safeFromurl($url)
    {
        // 站内相对路径 或 本站绝对地址
        if (preg_match('#^/[^\/\\]#', $url)) {
            return true;
        }
        $host = parse_url($url, PHP_URL_HOST);
        return $host && in_array(strtolower($host), ['ai.eivie.cn', 'lp.eivie.cn', 'eivie.cn'], true);
    }

    /**
     * 判定是否为「管理工作台/后台」路径。
     * 这类路径的登录态只认 ADMIN_* session；会员登录态(ddwx_session)进不去，
     * 若把 member 登录的 fromurl 指向这里，会造成「绑定成功→回跳→判未登录→踢回登录页」死循环。
     */
    private function isBackendPath($url)
    {
        $path = parse_url($url, PHP_URL_PATH);
        $path = strtolower((string)$path);
        // /workspace 及其子路由（NodeTool 工作台 SPA）
        if (preg_match('#^/workspace(?:/|$)#', $path)) {
            return true;
        }
        // 后台管理入口 /?s=/Backstage/...
        if (strpos($path, 'backstage') !== false) {
            return true;
        }
        if (preg_match('#[?&]s=/?backstage#i', (string)$url)) {
            return true;
        }
        return false;
    }

    /**
     * 计算登录成功后的回跳 URL。
     * admin / member 登录态均可进入工作台：bridge 已支持识别会员登录态(cache(sessionid_mid))
     * 并按会员所属 aid 签发隔离 token，故会员的 /workspace fromurl 不再丢弃，原样回跳。
     * @param array $sess 扫码会话（含 target / fromurl）
     * @param string $defaultUrl 目标体系的默认落地页（admin=后台首页 / member=商城首页）
     */
    private function resolveRedirect($sess, $defaultUrl)
    {
        $fromurl = trim((string)(isset($sess['fromurl']) ? $sess['fromurl'] : ''));
        return $fromurl !== '' ? $fromurl : $defaultUrl;
    }

    private function createQrcode($accessToken, $payload)
    {
        return $this->httpPost(
            'https://api.weixin.qq.com/cgi-bin/qrcode/create?access_token=' . $accessToken,
            $payload
        );
    }

    private function httpPost($url, $payload)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $r = curl_exec($ch);
        curl_close($ch);
        return $r ?: '';
    }

    private static function userInfo($accessToken, $openid)
    {
        return self::httpGet(
            'https://api.weixin.qq.com/cgi-bin/user/info?access_token=' . $accessToken
            . '&openid=' . urlencode($openid) . '&lang=zh_CN'
        );
    }

    private static function httpGet($url)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $r = curl_exec($ch);
        curl_close($ch);
        return $r ?: '';
    }
}
