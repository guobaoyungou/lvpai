<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 对外网关中间件（M0 骨架 → M6 扩展 scope/bid）
// +----------------------------------------------------------------------
// | 职责（按执行顺序）：
// |   0. CORS 预检直通（OPTIONS → 204 + CORS 头）
// |   1. 平台租户绑定：aid 从 .env 读取固定值（fail-closed：未配置即 500，绝不信任客户端）
// |   2. 网关级 IP 粗限流（固定窗口计数，阈值 .env 可调；场景级细限流由控制器叠加）
// |   3. 身份解析：Authorization: Bearer <JWT> 优先（含轮换宽限/黑名单/租户匹配/scope 解析），
// |      缺失时兼容 param session_id 存量桥接（member scope）；公开接口不强制，
// |      受控接口由 v1\Base::needAuth() / needBusinessAuth() 把关
// | 宪法约束：零侵入（仅随 apiv1_module 开关注册的路由组生效）；不新增全局常量（aid/platform
// | 沿用既有常量名，每请求只定义一次）；SQL 全参数绑定
// +----------------------------------------------------------------------
namespace app\middleware\apiv1;

use apiv1\Jwt;
use think\facade\Cache;
use think\facade\Log;
use think\Response;

class Gateway
{
    public function handle($request, \Closure $next)
    {
        // —— 0) CORS 预检直通 ——
        $origin = $request->header('origin');
        if (strtoupper($request->method()) === 'OPTIONS') {
            return $this->withCors(response('', 204), $origin);
        }

        // —— 1) 平台租户绑定（每请求只定义一次；沿用既有常量名）——
        if (!defined('aid')) {
            $gwAid = intval(env('apiv1.aid', 0));
            if ($gwAid <= 0) {
                return $this->fail(1500, '服务暂不可用', 500, $origin);
            }
            define('aid', $gwAid);
        }
        if (!defined('platform')) {
            define('platform', 'h5'); // v1 网关默认 H5 端语义；微信登录等场景由控制器按入参处理
        }

        // —— 2) 网关级 IP 粗限流 ——
        $limited = $this->ipLimit($request);
        if ($limited !== true) {
            return $limited; // Response(429)
        }

        // —— 3) 身份解析并注入（TP6 官方中间件传参：__set → $request->middleware()）——
        $identity = $this->resolveIdentity($request);
        $request->apiv1Mid       = $identity['mid'];
        $request->apiv1Bid       = $identity['bid'];
        $request->apiv1Scope     = $identity['scope'];
        $request->apiv1Jti       = $identity['jti'];
        $request->apiv1Exp       = $identity['exp'];
        $request->apiv1BridgeSid = isset($identity['bridge_sid']) ? $identity['bridge_sid'] : '';
        $request->apiv1Source    = $identity['mid'] > 0 ? 'authed' : 'guest';

        return $this->withCors($next($request), $origin);
    }

    /**
     * 解析身份：Bearer JWT 优先（member/business 双 scope），失败/缺失时兼容存量 session_id 桥接
     * @param \think\Request $request
     * @return array ['mid','bid','scope','jti','exp']
     */
    protected function resolveIdentity($request)
    {
        $base = ['mid' => 0, 'bid' => 0, 'scope' => '', 'jti' => '', 'exp' => 0];
        // ① Authorization: Bearer <JWT>
        $auth = $request->header('authorization');
        if ($auth && preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
            $identity = $this->identityFromJwt($m[1]);
            if ($identity !== null) {
                return $identity;
            }
            return $base; // 带了 token 但无效：不再走 session 桥接（明确 401 语义）
        }

        // ② 存量 session_id 桥接（member scope，过渡期兼容）
        //    ⚠ 雷区规避（实测确认）：路由中间件阶段调用 $request->param() 与 Db 查询均触发
        //    php74-fpm SIGSEGV（TP6.0.7 本环境）——中间件只读 get() 并透传 session_id，
        //    查库延迟到 v1\Base 构造器（控制器实例化阶段，等同 ApiCommon::initialize 安全区）
        $sid = $request->get('session_id', '');
        if (is_string($sid) && $sid !== '' && $sid !== 'undefined' && $sid !== 'null') {
            $base['bridge_sid'] = $sid; // 由 Base 构造器查库解析（member scope）
        }
        return $base;
    }

    /**
     * JWT → 身份（含：密钥未配置 fail-closed、双密钥轮换宽限、登出黑名单、租户匹配、scope/bid 解析）
     * @param string $token
     * @return array|null null=无效
     */
    protected function identityFromJwt($token)
    {
        $secret = (string)env('apiv1.jwt_secret', '');
        if ($secret === '' || strlen($secret) < 32) {
            // 密钥未配置：拒绝一切 JWT 身份（fail-closed），受控接口将返回 401
            return null;
        }
        $err     = '';
        $payload = Jwt::verify($token, $secret, $err);
        if ($payload === false) {
            // 轮换宽限：上一把密钥也试一次（平滑换钥不停服）
            $prev = (string)env('apiv1.jwt_secret_previous', '');
            if ($prev !== '' && strlen($prev) >= 32) {
                $payload = Jwt::verify($token, $prev, $err);
            }
        }
        if (!is_array($payload) || empty($payload['sub'])) {
            return null;
        }
        // 登出/刷新轮换拉黑检查
        if (!empty($payload['jti']) && Cache::get('apiv1_jti_bl_' . $payload['jti'])) {
            return null;
        }
        // 租户匹配：跨租户 token 一律无效
        if (!isset($payload['aid']) || intval($payload['aid']) !== intval(aid)) {
            return null;
        }
        // 密码版本校验：改密/重置后 bump，旧版本 access 立即失效（全端踢出的 JWT 无状态实现）
        if (isset($payload['pv']) && intval($payload['pv']) < \app\common\apiv1\TokenService::passwordVersion(intval(aid), intval($payload['sub']))) {
            return null;
        }
        $mid   = intval($payload['sub']);
        $scope = (isset($payload['scope']) && $payload['scope'] === 'business') ? 'business' : 'member';
        $bid   = ($scope === 'business' && !empty($payload['bid'])) ? intval($payload['bid']) : 0;
        if ($mid <= 0 || ($scope === 'business' && $bid <= 0)) {
            return null;
        }
        return [
            'mid'   => $mid,
            'bid'   => $bid,
            'scope' => $scope,
            'jti'   => isset($payload['jti']) ? (string)$payload['jti'] : '',
            'exp'   => isset($payload['exp']) ? intval($payload['exp']) : 0,
        ];
    }

    /**
     * 网关级 IP 粗限流：固定窗口计数（与既有 rate_limit_check 独立，避免动 common.php 白名单；
     * 阈值 .env 可调，默认 60 次/分/IP；0 = 关闭）
     * @param \think\Request $request
     * @return true|Response true=放行；Response=429 拦截
     */
    protected function ipLimit($request)
    {
        $max = intval(env('apiv1.ip_limit_per_min', 60));
        if ($max <= 0) {
            return true;
        }
        $key = 'apiv1_gw_1m_' . md5($request->ip());
        $cnt = Cache::get($key);
        if ($cnt === null) {
            Cache::set($key, 1, 60);
            return true;
        }
        if (intval($cnt) >= $max) {
            Log::record('[apiv1] 网关限流 ip=' . $request->ip() . ' url=' . $request->url(), 'info');
            return $this->fail(1301, '请求过于频繁，请稍后再试', 429);
        }
        Cache::inc($key);
        return true;
    }

    /** 统一错误响应（带 CORS） */
    protected function fail($code, $message, $http, $origin = null)
    {
        return $this->withCors(json(['code' => $code, 'message' => $message])->code($http), $origin);
    }

    /**
     * 附加 CORS 响应头：仅放行自有域名（*.eivie.cn），非通配
     * （Authorization 头跨域时通配 * 无效；来源不在白名单则不加头，由浏览器侧拦截）
     */
    protected function withCors($response, $origin)
    {
        if ($response instanceof Response) {
            $response->header(['X-Content-Type-Options' => 'nosniff']);
        }
        if ($origin && $this->allowOrigin($origin)) {
            $response->header([
                'Access-Control-Allow-Origin'  => $origin,
                'Access-Control-Allow-Methods' => 'GET, POST, PUT, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-Requested-With, Idempotency-Key',
                'Access-Control-Max-Age'       => 86400,
            ]);
        }
        return $response;
    }

    /** 自有域名判定：host 等于 eivie.cn 或 *.eivie.cn 子域 */
    protected function allowOrigin($origin)
    {
        $host = parse_url($origin, PHP_URL_HOST);
        return $host && ($host === 'eivie.cn' || substr($host, -9) === '.eivie.cn');
    }
}
