<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 — 会员认证接口（M1 核心：短信/注册/登录/刷新/登出）
// +----------------------------------------------------------------------
// | 密码策略：新用户 bcrypt（password_hash）；存量 md5 用户登录命中即透明升级（$2y$ 前缀区分）
// | 验证码：6 位、300s、错 5 次作废；发送复用既有 app\common\Sms 通道与 tmpl_smscode 模板
// | 防枚举：登录失败统一 1102「账号或密码错误」；注册查重按产品需要返回 1101
// +----------------------------------------------------------------------
namespace app\controller\v1;

use app\common\apiv1\TokenService;
use think\facade\Cache;
use think\facade\Db;
use think\facade\Log;

class Auth extends Base
{
    /**
     * POST /v1/auth/sms/send  {tel, scene: register|login}
     */
    public function smsSend()
    {
        $tel   = trim((string)input('post.tel', ''));
        $scene = trim((string)input('post.scene', ''));
        if (!preg_match('/^1\d{10}$/', $tel)) {
            return $this->fail(1001, '手机号格式错误');
        }
        if (!in_array($scene, ['register', 'login', 'reset'], true)) {
            return $this->fail(1001, 'scene 参数错误');
        }
        // 场景限流：复用既有 sendsms 场景（floor 1次/分/手机号，10次/10分钟，封禁30分钟，账号维度防换IP）
        $limit = rate_limit_check('sendsms', 0, $tel);
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return $this->fail(1301, isset($limit['msg']) ? $limit['msg'] : '请求过于频繁', 429);
        }
        $has = Db::name('member')->where('aid', aid)->where('tel', $tel)->count();
        if ($scene === 'register' && $has > 0) {
            return $this->fail(1101, '该手机号已注册，请直接登录', 409);
        }
        if (($scene === 'login' || $scene === 'reset') && $has == 0) {
            return $this->fail(1102, '该手机号未注册');
        }
        $code  = strval(random_int(100000, 999999));
        Cache::set('apiv1_sms:' . $scene . ':' . $tel, ['code' => $code, 'tries' => 0], 300);
        $rs = \app\common\Sms::send(aid, $tel, 'tmpl_smscode', ['code' => $code]);
        if (!$rs || (isset($rs['status']) && $rs['status'] != 1)) {
            Cache::delete('apiv1_sms:' . $scene . ':' . $tel);
            Log::record('[apiv1] 短信发送失败 tel=' . $this->maskTel($tel) . ' msg=' . (isset($rs['msg']) ? $rs['msg'] : 'unknown'), 'error');
            return $this->fail(1500, '验证码发送失败：' . (isset($rs['msg']) ? $rs['msg'] : '短信通道异常'));
        }
        return $this->ok(['sent' => 1], '验证码已发送');
    }

    /**
     * POST /v1/auth/register  {tel, sms_code, password, invite_code?}
     */
    public function register()
    {
        // 注册场景限流（IP 维度）
        $limit = rate_limit_check('reg', 0, '');
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return $this->fail(1301, isset($limit['msg']) ? $limit['msg'] : '请求过于频繁', 429);
        }
        $tel      = trim((string)input('post.tel', ''));
        $smsCode  = trim((string)input('post.sms_code', ''));
        $password = (string)input('post.password', '');
        $yqcode   = trim((string)input('post.invite_code', ''));
        if (!preg_match('/^1\d{10}$/', $tel) || !preg_match('/^\d{6}$/', $smsCode)) {
            return $this->fail(1001, '参数错误');
        }
        if (!self::checkPwdStrength($password)) {
            return $this->fail(1001, '密码至少 8 位，且需包含字母和数字');
        }
        if (!$this->verifySmsCode('register', $tel, $smsCode)) {
            return $this->fail(1002, '验证码错误或已过期');
        }
        $has = Db::name('member')->where('aid', aid)->where('tel', $tel)->count();
        if ($has > 0) {
            return $this->fail(1101, '该手机号已注册', 409);
        }
        // 邀请码 → 上级会员（可选；沿用存量 yqcode 语义）
        $pid = 0;
        if ($yqcode !== '') {
            $p = Db::name('member')->where('aid', aid)->where('yqcode', $yqcode)->find();
            if ($p) {
                $pid = intval($p['id']);
            }
        }
        $levelid = intval(Db::name('member_level')->where('aid', aid)->where('isdefault', 1)->value('id'));
        $now = time();
        $member = [
            'aid'          => aid,
            'bid'          => 0,
            'tel'          => $tel,
            'pwd'          => password_hash($password, PASSWORD_BCRYPT),
            'paypwd_rand'  => random(16),
            'nickname'     => '用户' . substr($tel, -4),
            'levelid'      => $levelid,
            'pid'          => $pid,
            'path'         => $pid > 0 ? ($pid > 0 ? '0,' . $pid : '') : '',
            'platform'     => 'h5',
            'createtime'   => $now,
            'last_visittime' => $now,
            'yqcode'       => self::genYqcode(),
        ];
        Db::startTrans();
        try {
            $mid = Db::name('member')->insertGetId($member);
            Db::commit();
        } catch (\think\Exception $e) {
            Db::rollback();
            // 唯一键冲突（并发同号注册）转业务错误
            return $this->fail(1101, '该手机号已注册', 409);
        }
        Log::record('[apiv1] 会员注册 mid=' . $mid . ' tel=' . $this->maskTel($tel), 'info');
        $tokens = TokenService::issue(aid, $mid, TokenService::SCOPE_MEMBER);
        if (!$tokens) {
            return $this->fail(1500, '服务配置异常', 500);
        }
        $tokens['user'] = $this->memberBrief($mid);
        return $this->ok($tokens);
    }

    /**
     * POST /v1/auth/login  {tel, password} 或 {tel, sms_code, scene:"login"}
     */
    public function login()
    {
        // 登录场景限流（复用 pwd_login floor：5次/分，20次/10分钟，账号+IP 双维度防撞库）
        $tel = trim((string)input('post.tel', ''));
        $limit = rate_limit_check('pwd_login', 0, $tel);
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return $this->fail(1301, isset($limit['msg']) ? $limit['msg'] : '请求过于频繁', 429);
        }
        if (!preg_match('/^1\d{10}$/', $tel)) {
            return $this->fail(1001, '手机号格式错误');
        }
        $smsCode = trim((string)input('post.sms_code', ''));
        $password = (string)input('post.password', '');
        $member = Db::name('member')->where('aid', aid)->where('tel', $tel)->find();
        if (!$member) {
            return $this->fail(1102, '账号或密码错误');
        }
        if (intval($member['isfreeze']) == 1) {
            return $this->fail(1103, '账号已冻结，请联系客服', 403);
        }
        $passed = false;
        if ($smsCode !== '' && $password === '') {
            // 验证码登录
            $passed = $this->verifySmsCode('login', $tel, $smsCode);
            if (!$passed) {
                return $this->fail(1002, '验证码错误或已过期');
            }
        } elseif ($password !== '') {
            // 密码登录：bcrypt 优先，存量 md5 命中即透明升级
            $passed = self::verifyPwd($password, $member['pwd'], $needRehash);
            if ($passed && $needRehash) {
                Db::name('member')->where('aid', aid)->where('id', $member['id'])
                    ->update(['pwd' => password_hash($password, PASSWORD_BCRYPT)]);
            }
        }
        if (!$passed) {
            return $this->fail(1102, '账号或密码错误');
        }
        Db::name('member')->where('aid', aid)->where('id', $member['id'])->update(['last_visittime' => time()]);
        $tokens = TokenService::issue(aid, intval($member['id']), TokenService::SCOPE_MEMBER);
        if (!$tokens) {
            return $this->fail(1500, '服务配置异常', 500);
        }
        $tokens['user'] = $this->memberBrief(intval($member['id']));
        return $this->ok($tokens);
    }

    /**
     * POST /v1/auth/token/refresh  {refresh_token}
     */
    public function tokenRefresh()
    {
        $limit = rate_limit_check('pwd_login', 0, '');
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return $this->fail(1301, '请求过于频繁', 429);
        }
        $refresh = (string)input('post.refresh_token', '');
        $rs = TokenService::refresh($refresh);
        if ($rs['status'] != 1) {
            return $this->fail($rs['code'], $rs['msg'], $rs['code'] == 1202 ? 401 : 400);
        }
        return $this->ok($rs['data']);
    }

    /**
     * POST /v1/auth/logout  {refresh_token?}
     */
    public function logout()
    {
        $refresh = (string)input('post.refresh_token', '');
        TokenService::logout($refresh, $this->jti, $this->exp);
        return $this->ok(['done' => 1], '已退出登录');
    }

    /**
     * POST /v1/auth/wxlogin —— 微信登录（小程序 wx.login / 公众号网页授权，未注册自动静默注册）
     * {code, platform: wx|mp, nickname?, headimg?}
     */
    public function wxlogin()
    {
        // 场景限流（IP 维度，复用 reg floor 3次/分）
        $limit = rate_limit_check('reg', 0, '');
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return $this->fail(1301, isset($limit['msg']) ? $limit['msg'] : '请求过于频繁', 429);
        }
        $code = trim((string)input('post.code', ''));
        $plat = trim((string)input('post.platform', 'wx'));
        $nickname = trim((string)input('post.nickname', ''));
        $headimg  = trim((string)input('post.headimg', ''));
        if ($code === '' || strlen($code) > 256 || !preg_match('/^[A-Za-z0-9_\-=]+$/', $code)) {
            return $this->fail(1001, 'code 参数错误');
        }
        if (!in_array($plat, ['wx', 'mp'], true)) {
            return $this->fail(1001, 'platform 参数错误（wx 小程序 / mp 公众号）');
        }

        // —— code 换 openid/unionid（复用既有配置与通道）——
        $unionid = '';
        if ($plat === 'wx') {
            $wxapp = \app\common\System::appinfo(aid, 'wx');
            if (!$wxapp || empty($wxapp['appid'])) {
                return $this->fail(1500, '小程序未配置，无法微信登录');
            }
            if (isset($wxapp['authtype']) && $wxapp['authtype'] == 1) {
                // 第三方开放平台模式（复用存量判定与令牌）
                $url = 'https://api.weixin.qq.com/sns/component/jscode2session?appid=' . $wxapp['appid']
                    . '&component_appid=' . \app\common\Wechat::component_appid()
                    . '&js_code=' . $code . '&grant_type=authorization_code'
                    . '&component_access_token=' . \app\common\Wechat::component_access_token();
            } else {
                $url = 'https://api.weixin.qq.com/sns/jscode2session?appid=' . $wxapp['appid']
                    . '&secret=' . $wxapp['appsecret']
                    . '&js_code=' . $code . '&grant_type=authorization_code';
            }
            $rs = json_decode(request_get($url), true);
            if (!is_array($rs) || (isset($rs['errcode']) && $rs['errcode'] > 0) || empty($rs['openid'])) {
                $msg = is_array($rs) && isset($rs['errmsg']) ? $rs['errmsg'] : '未知错误';
                return $this->fail(1002, '微信授权失败：' . $msg);
            }
            $openid  = $rs['openid'];
            $unionid = isset($rs['unionid']) ? (string)$rs['unionid'] : '';
            $field   = 'wxopenid';
        } else {
            // 公众号网页授权（复用存量 Wechat 封装）
            $rs = \app\common\Wechat::getAccessTokenByCode(aid, $code);
            if (!is_array($rs) || empty($rs['openid'])) {
                return $this->fail(1002, '微信授权失败：' . (is_array($rs) && isset($rs['errmsg']) ? $rs['errmsg'] : 'code 无效或已使用'));
            }
            $openid  = $rs['openid'];
            $unionid = isset($rs['unionid']) ? (string)$rs['unionid'] : '';
            $field   = 'mpopenid';
        }

        // —— 匹配会员：openid 优先，unionid 兜底（后补绑开放平台的账号打通）——
        $member = Db::name('member')->where('aid', aid)->where($field, $openid)->find();
        if (!$member && $unionid !== '') {
            $member = Db::name('member')->where('aid', aid)->where('unionid', $unionid)->find();
            if ($member) {
                Db::name('member')->where('id', $member['id'])->update([$field => $openid]);
            }
        }

        $now = time();
        if ($member) {
            $mid = intval($member['id']);
            if (intval($member['isfreeze']) == 1) {
                return $this->fail(1103, '账号已冻结，请联系客服', 403);
            }
            $update = ['last_visittime' => $now];
            if (empty($member['unionid']) && $unionid !== '') {
                $update['unionid'] = $unionid; // 后绑定开放平台，同步 unionid
            }
            Db::name('member')->where('aid', aid)->where('id', $mid)->update($update);
        } else {
            // 自动静默注册（nickname 缺省微信用户+随机号，后续可经 PUT /user/profile 完善）
            $levelid = intval(Db::name('member_level')->where('aid', aid)->where('isdefault', 1)->value('id'));
            $mid = Db::name('member')->insertGetId([
                'aid'            => aid,
                'bid'            => 0,
                $field           => $openid,
                'unionid'        => $unionid !== '' ? $unionid : null,
                'nickname'       => $nickname !== '' ? mb_substr($nickname, 0, 30) : '微信用户' . random(4, true),
                'headimg'        => $headimg !== '' ? mb_substr($headimg, 0, 255) : '',
                'levelid'        => $levelid,
                'platform'       => $plat === 'wx' ? 'wx' : 'mp',
                'createtime'     => $now,
                'last_visittime' => $now,
                'yqcode'         => self::genYqcode(),
            ]);
            Log::record('[apiv1] 微信自动注册 mid=' . $mid . ' plat=' . $plat, 'info');
        }

        $tokens = TokenService::issue(aid, $mid, TokenService::SCOPE_MEMBER);
        if (!$tokens) {
            return $this->fail(1500, '服务配置异常', 500);
        }
        $tokens['user'] = $this->memberBrief($mid);
        return $this->ok($tokens);
    }

    /**
     * POST /v1/auth/password/reset —— 忘记密码（短信验证码重置，重置后全端踢出）
     * {tel, sms_code(scene=reset), new_password}
     */
    public function passwordReset()
    {
        // 账号维度限流（复用 reg floor 3次/分，防短信炸弹+爆破组合）
        $tel = trim((string)input('post.tel', ''));
        $limit = rate_limit_check('reg', 0, $tel);
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return $this->fail(1301, isset($limit['msg']) ? $limit['msg'] : '请求过于频繁', 429);
        }
        $smsCode  = trim((string)input('post.sms_code', ''));
        $password = (string)input('post.new_password', '');
        if (!preg_match('/^1\d{10}$/', $tel) || !preg_match('/^\d{6}$/', $smsCode)) {
            return $this->fail(1001, '参数错误');
        }
        if (!self::checkPwdStrength($password)) {
            return $this->fail(1001, '密码至少 8 位，且需包含字母和数字');
        }
        $member = Db::name('member')->where('aid', aid)->where('tel', $tel)->find();
        if (!$member) {
            return $this->fail(1102, '该手机号未注册');
        }
        if (!$this->verifySmsCode('reset', $tel, $smsCode)) {
            return $this->fail(1002, '验证码错误或已过期');
        }
        if (intval($member['isfreeze']) == 1) {
            return $this->fail(1103, '账号已冻结，请联系客服', 403);
        }
        Db::name('member')->where('aid', aid)->where('id', $member['id'])
            ->update(['pwd' => password_hash($password, PASSWORD_BCRYPT)]);
        TokenService::bumpPasswordVersion(aid, intval($member['id']));
        TokenService::revokeAll(aid, intval($member['id']), TokenService::SCOPE_MEMBER);
        Log::record('[apiv1] 密码重置 mid=' . $member['id'] . ' tel=' . $this->maskTel($tel), 'info');
        return $this->ok(['done' => 1], '密码重置成功，请使用新密码登录');
    }

    // —————————————————— 内部方法 ——————————————————

    /** 验证码校验（错 5 次作废） */
    protected function verifySmsCode($scene, $tel, $code)
    {
        $key = 'apiv1_sms:' . $scene . ':' . $tel;
        $store = Cache::get($key);
        if (!is_array($store) || $store['code'] !== $code) {
            if (is_array($store)) {
                $tries = intval($store['tries']) + 1;
                if ($tries >= 5) {
                    Cache::delete($key);
                } else {
                    Cache::set($key, ['code' => $store['code'], 'tries' => $tries], 300);
                }
            }
            return false;
        }
        Cache::delete($key); // 一次性使用
        return true;
    }

    /** 密码强度：≥8 位且含字母与数字 */
    public static function checkPwdStrength($password)
    {
        return is_string($password) && strlen($password) >= 8
            && preg_match('/[A-Za-z]/', $password) && preg_match('/\d/', $password);
    }

    /**
     * 双算法密码校验（bcrypt 优先；存量 md5 命中时 $needRehash=true 供调用方透明升级）
     * 空密码存量用户（pwd 为空/随机串）直接 false，走验证码/找回密码路径
     */
    public static function verifyPwd($plain, $stored, &$needRehash = false)
    {
        $needRehash = false;
        if (!is_string($stored) || $stored === '') {
            return false;
        }
        if (strpos($stored, '$2y$') === 0) {
            return password_verify($plain, $stored);
        }
        if (preg_match('/^[a-f0-9]{32}$/', $stored)) {
            if (md5($plain) === $stored) {
                $needRehash = true;
                return true;
            }
        }
        return false;
    }

    /** 生成唯一邀请码 */
    protected static function genYqcode()
    {
        for ($i = 0; $i < 5; $i++) {
            $code = strtoupper(substr(md5(uniqid('yw', true) . mt_rand()), 8, 8));
            $has = Db::name('member')->where('aid', aid)->where('yqcode', $code)->count();
            if ($has == 0) {
                return $code;
            }
        }
        return strtoupper(substr(md5(uniqid('yw', true) . mt_rand()), 8, 8));
    }

    /** 会员简要信息（脱敏） */
    protected function memberBrief($mid)
    {
        $m = Db::name('member')->where('aid', aid)->where('id', intval($mid))
            ->field('id,nickname,headimg,tel,levelid,money,score,createtime')->find();
        if (!$m) {
            return null;
        }
        return [
            'mid'        => intval($m['id']),
            'nickname'   => (string)$m['nickname'],
            'headimg'    => $m['headimg'] ? (string)$m['headimg'] : '',
            'tel'        => $this->maskTel($m['tel']),
            'levelid'    => intval($m['levelid']),
            'money'      => number_format(floatval($m['money']), 2, '.', ''),
            'score'      => intval($m['score']),
            'created_at' => $m['createtime'] ? date('c', intval($m['createtime'])) : '',
        ];
    }
}
