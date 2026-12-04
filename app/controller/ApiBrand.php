<?php
// +----------------------------------------------------------------------
// | 品牌信息接口 —— C 端静态页（h5/photo、h5/selfie）运行时读取品牌
// +----------------------------------------------------------------------
// | 说明：
// | 1、免登录、无业务依赖，只回品牌名称与 LOGO，引擎不可达时同样可用；
// | 2、继承 ApiBase（不复用 ApiCommon/ApiPhoto），避免写入 session 记录、
// |    避免被 photo_module 开关与 NodeTool 引擎可用性校验拦截；
// | 3、数据源与兜底链统一由 app/common.php 的 brand* 助手提供。
// +----------------------------------------------------------------------
namespace app\controller;

use app\controller\ApiBase;

class ApiBrand extends ApiBase
{
    /**
     * GET /index.php?s=/ApiBrand/index&aid=1&t=brand
     * t=brand   商家端（后台-系统-系统设置：商家名称/商家 LOGO）
     * t=platform 平台端（后台-控制台-系统设置：系统名称/LOGO）
     */
    public function index()
    {
        $info = brandInfo($this->aid);
        if (input('param.t') === 'platform') {
            return json(['status' => 1, 'data' => [
                'name' => $info['platform_name'],
                'logo' => $info['platform_logo'],
            ]]);
        }
        return json(['status' => 1, 'data' => $info]);
    }
}
