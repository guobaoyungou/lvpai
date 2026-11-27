<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 网关 — 双 Token 服务（M1/M6）
// +----------------------------------------------------------------------
// | 机制：
// |   Access Token  = JWT HS256（默认 2h），payload 含 scope(member|business)/bid
// |   Refresh Token = 64hex 不透明随机串（默认 30 天，轮换式——每次刷新作废旧串）
// |   Refresh 事实源落 ddwx_session（platform='apiv1' 会员 / 'apiv1_biz' 商户），
// |   Redis 仅作加速索引；登出/踢出 = 删 session 行 + Redis + 当前 jti 拉黑
// | 宪法约束：PHP 7.4；密钥只从 .env 读取；SQL 全参数绑定
// +----------------------------------------------------------------------
namespace app\common\apiv1;

use apiv1\Jwt;
use think\facade\Cache;
use think\facade\Db;

class TokenService
{
    const SCOPE_MEMBER   = 'member';
    const SCOPE_BUSINESS = 'business';

    /**
     * 签发双 token（登录/注册成功时调用）
     * @param int    $aid   租户
     * @param int    $mid   会员ID（商户登录时为 admin_user 关联的会员ID，可为 0）
     * @param string $scope member|business
     * @param int    $bid   商户ID（business scope 必填）
     * @return array ['access_token','token_type','expires_in','refresh_token','refresh_expires_in']
     */
    public static function issue($aid, $mid, $scope = self::SCOPE_MEMBER, $bid = 0)
    {
        $secret = (string)env('apiv1.jwt_secret', '');
        if ($secret === '' || strlen($secret) < 32) {
            // fail-closed：密钥未配置拒绝签发（调用方应转为 500）
            return [];
        }
        $ttlAccess  = intval(env('apiv1.token_ttl_access', 7200)) ?: 7200;
        $ttlRefresh = intval(env('apiv1.token_ttl_refresh', 2592000)) ?: 2592000;
        $now  = time();
        $jti  = md5(uniqid($scope . '.' . $mid . '.' . mt_rand(), true));
        $payload = [
            'iss'   => 'api.eivie.cn',
            'sub'   => intval($mid),
            'aid'   => intval($aid),
            'scope' => $scope === self::SCOPE_BUSINESS ? self::SCOPE_BUSINESS : self::SCOPE_MEMBER,
            'jti'   => $jti,
            'iat'   => $now,
            'exp'   => $now + $ttlAccess,
            'pv'    => self::passwordVersion($aid, $mid), // 密码版本：改密/重置后旧 access 全灭
        ];
        if ($payload['scope'] === self::SCOPE_BUSINESS) {
            if ($bid <= 0) {
                return [];
            }
            $payload['bid'] = intval($bid);
        }
        $access = Jwt::encode($payload, $secret);

        // refresh token：事实源 ddwx_session + Redis 加速索引
        $refresh = self::randomToken();
        Db::name('session')->insert([
            'session_id' => $refresh,
            'aid'        => intval($aid),
            'mid'        => intval($mid),
            'platform'   => $payload['scope'] === self::SCOPE_BUSINESS ? 'apiv1_biz' : 'apiv1',
            'login_time' => $now,
            'login_ip'   => (string)request()->ip(),
            'user_agent' => mb_substr((string)request()->header('user-agent'), 0, 480),
        ]);
        Cache::set('apiv1_rt:' . $refresh, [
            'mid' => intval($mid), 'aid' => intval($aid),
            'scope' => $payload['scope'], 'bid' => intval($bid),
        ], $ttlRefresh);

        return [
            'access_token'        => $access,
            'token_type'          => 'Bearer',
            'expires_in'          => $ttlAccess,
            'refresh_token'       => $refresh,
            'refresh_expires_in'  => $ttlRefresh,
        ];
    }

    /**
     * 刷新（轮换式）：校验旧 refresh → 作废 → 签发新双 token
     * @param string $refreshToken
     * @return array ['status'=>1,'data'=> Issue返回] | ['status'=>0,'code'=>1202,'msg'=>...]
     */
    public static function refresh($refreshToken)
    {
        $refreshToken = (string)$refreshToken;
        if ($refreshToken === '' || strlen($refreshToken) < 32) {
            return ['status' => 0, 'code' => 1001, 'msg' => '参数错误'];
        }
        $info = Cache::get('apiv1_rt:' . $refreshToken);
        if (!is_array($info)) {
            // 回源事实源（Redis 过期/重启场景）
            $sess = Db::name('session')->where('session_id', $refreshToken)->find();
            if (!$sess) {
                return ['status' => 0, 'code' => 1202, 'msg' => '登录已失效，请重新登录'];
            }
            $isBiz = $sess['platform'] === 'apiv1_biz';
            $info = [
                'mid' => intval($sess['mid']), 'aid' => intval($sess['aid']),
                'scope' => $isBiz ? self::SCOPE_BUSINESS : self::SCOPE_MEMBER, 'bid' => 0,
            ];
        }
        // 轮换：作废旧 refresh（先查后删保证幂等——旧串二次使用直接失败）
        if (!self::revokeByRefresh($refreshToken)) {
            return ['status' => 0, 'code' => 1202, 'msg' => '登录已失效，请重新登录'];
        }
        // 商户会话校验商户仍在有效状态（防已驳回/过期商户凭旧会话续命）
        if ($info['scope'] === self::SCOPE_BUSINESS) {
            if (empty($info['bid']) || intval($info['bid']) <= 0) {
                return ['status' => 0, 'code' => 1202, 'msg' => '登录已失效，请重新登录'];
            }
            $b = Db::name('business')->where('aid', $info['aid'])->where('id', intval($info['bid']))->find();
            if (!$b || intval($b['status']) != 1) {
                return ['status' => 0, 'code' => 1202, 'msg' => '商户状态已变更，请重新登录'];
            }
        }
        $data = self::issue($info['aid'], $info['mid'], $info['scope'], isset($info['bid']) ? intval($info['bid']) : 0);
        if (!$data) {
            return ['status' => 0, 'code' => 1500, 'msg' => '服务配置异常'];
        }
        return ['status' => 1, 'data' => $data];
    }

    /**
     * 作废一个 refresh token（登出/轮换共用）
     * @return bool true=本次作废成功；false=本就不存在（可能已被轮换/登出）
     */
    public static function revokeByRefresh($refreshToken)
    {
        $cacheKey = 'apiv1_rt:' . $refreshToken;
        $had = Cache::get($cacheKey);
        Cache::delete($cacheKey);
        $deleted = Db::name('session')->where('session_id', $refreshToken)->delete();
        return ($had !== null || $deleted > 0);
    }

    /**
     * 登出：作废 refresh + 拉黑当前 access 的 jti（剩余有效期）
     * @param string $refreshToken
     * @param string $jti  当前 access token 的 jti
     * @param int    $exp  当前 access token 的 exp
     */
    public static function logout($refreshToken, $jti = '', $exp = 0)
    {
        self::revokeByRefresh((string)$refreshToken);
        if ($jti !== '') {
            $ttl = intval($exp) - time();
            if ($ttl > 0) {
                Cache::set('apiv1_jti_bl_' . $jti, 1, $ttl);
            }
        }
        return true;
    }

    /**
     * 全端踢出（改密/冻结场景）：作废该会员全部 apiv1 会话
     * @param int    $aid
     * @param int    $mid
     * @param string $scopeScope 空=全部；member/business 仅该 scope
     */
    public static function revokeAll($aid, $mid, $scope = '')
    {
        $where = [
            ['aid', '=', intval($aid)],
            ['mid', '=', intval($mid)],
        ];
        if ($scope === self::SCOPE_MEMBER) {
            $where[] = ['platform', '=', 'apiv1'];
        } elseif ($scope === self::SCOPE_BUSINESS) {
            $where[] = ['platform', '=', 'apiv1_biz'];
        } else {
            $where[] = ['platform', 'in', ['apiv1', 'apiv1_biz']];
        }
        $rows = Db::name('session')->where($where)->column('session_id');
        foreach ($rows as $sid) {
            Cache::delete('apiv1_rt:' . $sid);
        }
        if ($rows) {
            Db::name('session')->where($where)->delete();
        }
        return count($rows);
    }

    /** 64hex 加密安全随机串 */
    public static function randomToken()
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * 读取密码版本号（Redis 计数器，TTL 与 refresh 同生命周期；键丢失回 0 的影响=旧 access 最长 2h 自然过期）
     * @return int
     */
    public static function passwordVersion($aid, $mid)
    {
        return intval(Cache::get('apiv1_pv_' . intval($aid) . '_' . intval($mid))) ?: 0;
    }

    /**
     * 提升密码版本（改密/重置/全端踢出时调用）：
     * 令所有已签发 access token（payload.pv < 新版本）立即失效，配合 revokeAll 实现「全端踢出含未过期 access」
     */
    public static function bumpPasswordVersion($aid, $mid)
    {
        $key = 'apiv1_pv_' . intval($aid) . '_' . intval($mid);
        $ttl = intval(env('apiv1.token_ttl_refresh', 2592000)) ?: 2592000;
        $cur = intval(Cache::get($key)) ?: 0;
        Cache::set($key, $cur + 1, $ttl);
        return $cur + 1;
    }
}
