<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 网关控制器基类（M0 骨架 → M6 扩展商户身份）
// +----------------------------------------------------------------------
// | —— 独立实现，零触碰旧基类链（BaseController→Base→Common→ApiBase→ApiCommon）
// | —— 身份来自网关中间件注入（token 解出，绝不信任客户端参数 → 防水平越权）：
// |      apiv1Mid  会员ID（member/business 两种 scope 均可携带）
// |      apiv1Bid  商户ID（仅 business scope）
// |      apiv1Scope member|business
// | —— 响应规范：{"code":0,"message":"ok","data":{...}}；HTTP 状态码与业务 code 并用
// | 抛 HttpResponseException 为 TP6 标准短路方式（等价旧体系 echojson+exit，但可测试）
// +----------------------------------------------------------------------
namespace app\controller\v1;

use think\exception\HttpResponseException;

class Base
{
    /** @var int 会员ID（网关注入；未登录=0） */
    protected $mid = 0;

    /** @var int 商户ID（网关注入；仅商户 token 有值） */
    protected $bid = 0;

    /** @var string 身份类型 member|business（''=未登录） */
    protected $scope = '';

    /** @var string 身份来源 authed|guest */
    protected $authSource = 'guest';

    /** @var string 当前 access token 的 jti（登出拉黑用） */
    protected $jti = '';

    /** @var int 当前 access token 的 exp（登出拉黑 TTL 用） */
    protected $exp = 0;

    public function __construct()
    {
        $request          = request();
        $this->mid        = intval($request->middleware('apiv1Mid', 0));
        $this->bid        = intval($request->middleware('apiv1Bid', 0));
        $this->scope      = (string)$request->middleware('apiv1Scope', '');
        $this->authSource = (string)$request->middleware('apiv1Source', 'guest');
        $this->jti        = (string)$request->middleware('apiv1Jti', '');
        $this->exp        = intval($request->middleware('apiv1Exp', 0));
        // 存量 session_id 桥接：中间件阶段 Db 查询会 SIGSEGV（TP6.0.7 雷区，见 Gateway 注释），
        // 故在控制器实例化阶段（安全区）解析
        if ($this->mid <= 0) {
            $bridgeSid = (string)$request->middleware('apiv1BridgeSid', '');
            if ($bridgeSid !== '') {
                $sess = \think\facade\Db::name('session')
                    ->where('aid', aid)
                    ->where('session_id', $bridgeSid)
                    ->find();
                if ($sess && intval($sess['mid']) > 0) {
                    $this->mid        = intval($sess['mid']);
                    $this->scope      = 'member';
                    $this->authSource = 'bridge';
                }
            }
        }
    }

    /**
     * 会员身份校验（member scope 专用接口调用）
     * 注：business scope 的 token 携带 mid，但不允许调会员接口（1203 scope 隔离）
     */
    protected function needAuth()
    {
        if ($this->mid <= 0 || $this->scope === '') {
            $this->throwFail(1201, '请先登录', 401);
        }
        if ($this->scope !== 'member') {
            $this->throwFail(1203, '身份类型不符，请使用会员账号', 403);
        }
    }

    /**
     * 商户身份校验（business scope 专用接口调用）
     */
    protected function needBusinessAuth()
    {
        if ($this->mid <= 0 && $this->bid <= 0) {
            $this->throwFail(1201, '请先登录', 401);
        }
        if ($this->scope !== 'business' || $this->bid <= 0) {
            $this->throwFail(1203, '身份类型不符，请使用商户账号登录', 403);
        }
    }

    /** 成功响应 */
    protected function ok($data = null, $message = 'ok')
    {
        return $this->resp(0, $message, $data, 200);
    }

    /** 失败响应（正常 return 用） */
    protected function fail($code, $message, $http = 400)
    {
        return $this->resp($code, $message, null, $http);
    }

    /** 失败响应（构造器/初始化阶段短路用，直接抛出） */
    protected function throwFail($code, $message, $http = 400)
    {
        throw new HttpResponseException($this->resp($code, $message, null, $http));
    }

    /** 统一响应组装 */
    protected function resp($code, $message, $data, $http)
    {
        $payload = ['code' => $code, 'message' => $message];
        if ($data !== null) {
            $payload['data'] = $data;
        }
        return json($payload)->code($http);
    }

    /** 手机号脱敏输出（138****1234） */
    protected function maskTel($tel)
    {
        $tel = (string)$tel;
        if (strlen($tel) !== 11) {
            return $tel;
        }
        return substr($tel, 0, 3) . '****' . substr($tel, -4);
    }

    /**
     * 幂等键校验（变更类接口）：同 (mid, key) 600s 内重复提交返回原业务值
     * @param int $keyOwner 幂等键归属者（mid 或 bid）
     * @return array ['status'=>1] 首次（已在 Redis 占位）| ['status'=>1,'data'=>原值] 重复 | ['status'=>0] 同键不同体冲突
     */
    protected function idempotency($keyOwner, $bodyHash, $prefix = 'biz')
    {
        $key = trim((string)request()->header('Idempotency-Key', ''));
        if ($key === '' || strlen($key) > 64) {
            return ['status' => 0, 'code' => 1001, 'msg' => '缺少 Idempotency-Key 请求头或格式错误'];
        }
        $ck = 'apiv1_idem:' . $prefix . ':' . intval($keyOwner) . ':' . md5($key);
        $exist = \think\facade\Cache::get($ck);
        if (is_array($exist)) {
            if ($exist['h'] !== $bodyHash) {
                return ['status' => 0, 'code' => 1003, 'msg' => '幂等键冲突：同键请求体不一致'];
            }
            return ['status' => 1, 'repeat' => true, 'data' => $exist['v']];
        }
        \think\facade\Cache::set($ck, ['h' => $bodyHash, 'v' => null], 600);
        return ['status' => 1, 'repeat' => false];
    }

    /** 幂等占位回填业务值（首次处理完成后调用，重复请求可返回原单） */
    protected function idempotencyStore($keyOwner, $value, $prefix = 'biz')
    {
        $key = trim((string)request()->header('Idempotency-Key', ''));
        if ($key === '') {
            return;
        }
        $ck = 'apiv1_idem:' . $prefix . ':' . intval($keyOwner) . ':' . md5($key);
        $exist = \think\facade\Cache::get($ck);
        if (is_array($exist)) {
            \think\facade\Cache::set($ck, ['h' => $exist['h'], 'v' => $value], 600);
        }
    }
}
