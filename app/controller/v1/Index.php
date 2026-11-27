<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 网关健康检查（M0 骨架验收用）
// +----------------------------------------------------------------------
// | GET /v1/ping → 网关链路逐项自检：路由注册/租户绑定/限流放行/身份注入/时间基准
// | 无副作用、不查库，可作常驻监控探针
// +----------------------------------------------------------------------
namespace app\controller\v1;

class Index extends Base
{
    public function ping()
    {
        return $this->ok([
            'pong'  => 1,
            'aid'   => defined('aid') ? intval(aid) : 0,
            'mid'   => $this->mid,
            'auth'  => $this->authSource,
            'time'  => date('c'),
        ]);
    }
}
