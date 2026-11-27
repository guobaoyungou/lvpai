<?php
/**
 * 点大商城（www.diandashop.com） - 微信公众号小程序商城系统!
 * Copyright © 2020 山东点大网络科技有限公司 保留所有权利
 * =========================================================
 * 版本：V2
 * 授权主体：shop.guobaoyungou.cn
 * 授权域名：guobaoyungou.cn
 * 授权码：TZJcxBSGGdtDBIxFerKVJo
 * ----------------------------------------------
 * 您只能在商业授权范围内使用，不可二次转售、分发、分享、传播
 * 任何企业和个人不得对代码以任何目的任何形式的再发布
 * =========================================================
 */

namespace app\middleware;

use think\facade\Log;

/**
 * CSRF 跨站请求伪造保护中间件
 *
 * 防护逻辑：
 * 1. 开发环境 (DEBUG=true) → 跳过检查
 * 2. 白名单（支付/第三方回调/开放 API/文件上传）：
 *    - 专用入口 MN（notify/notify2/notify3/notify_v3_transfer/
 *      linghuoxinpay/linghuoxinsign/payreturn）→ 放行
 *    - 控制器/动作以 Notify/Callback 结尾 → 放行（第三方平台回调）
 *    - Open 系列对外接口控制器（Open/OpenHuiDong/OpenRainbow，自带签名鉴权）
 *      → 放行（Openapi 是后台设置页，不在内）
 *    - 已知对外通知控制器（ApiWechat 等，微信消息/事件推送，自带签名解密）
 *      → 放行（这类控制器无浏览器态方法，整控制器对外）
 *    - 文件上传接口（ApiImageupload/uploadImg、uploadBase64）→ 放行
 *      （uni.uploadFile 不带 X-Requested-With，打包 APP 等客户端不发 Referer，会被误杀）
 *    注：全局中间件在路由解析前执行，$request->controller() 此时为空，
 *    上述控制器/动作判断改从 URL pathinfo 首段解析（单应用下即控制器名小写），已验证可覆盖全部目标。
 * 3. 安全方法 (GET/HEAD/OPTIONS) → 跳过检查
 * 4. 无浏览器特征头的请求（无 Referer、无 Origin、无 Cookie）
 *    → 判定为服务端到服务端请求，放行
 * 5. 有浏览器特征头 → 执行 CSRF 验证
 *    - 带 X-Requested-With: XMLHttpRequest → 放行（前端 uni-app AJAX）
 *    - Referer 属于小程序平台域名白名单 → 放行（小程序端请求）
 *    - Referer 或 Origin 匹配当前域名 → 放行
 *    - 其余 → 拒绝
 */
class Csrf
{
    // 小程序平台 Referer 域名白名单（浏览器无法伪造这些域名）
    private $mpRefererWhitelist = [
        'servicewechat.com',                  // 微信小程序
        'smartapps.cn',                       // 百度小程序
        'tmaservice.developer.toutiao.com',   // 抖音/头条小程序（官方真机 referer）
        'bytedance.com',                      // 抖音/头条（保留：旧基础库兼容）
        'bytescm.com',                        // 抖音/头条（保留：同上）
        'alipay-eco.com',                     // 支付宝小程序（真机 {appid}.hybrid.alipay-eco.com）
        'alipaydev.com',                      // 支付宝小程序（IDE 模拟器/沙箱）
        'appservice.qq.com',                  // QQ 小程序
    ];

    public function handle($request, \Closure $next)
    {
        // 开发环境跳过
        if (defined('DEBUG') && DEBUG) {
            return $next($request);
        }

        // 支付/第三方平台回调（服务端到服务端通知）免 CSRF 校验
        // 这些接口由微信/支付宝/美团/快递鸟等平台服务器调用，必须放行，
        // 否则一旦 DEBUG 关闭，会被误拦截并返回 403，导致支付回调异常、订单不置已支付
        if ($this->isWebhook($request)) {
            return $next($request);
        }

        // 文件上传接口免 CSRF 校验
        // uni.uploadFile 不会带 X-Requested-With，打包 APP、第三方内嵌 webview 等客户端还可能
        // 不发 Referer，会被此处误杀（表现为上传图片提示"CSRF 验证失败"）。这类接口 URL 必带
        // session_id（登录态随机串，攻击者不可预测，等价同步令牌），且为二进制上传、拿不到响应
        // 内容，CSRF 对其无实际可利用性
        if ($this->isFileUpload($request)) {
            return $next($request);
        }

        // 安全方法不检查
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'])) {
            return $next($request);
        }

        $host = $request->host();
        $referer  = $request->header('referer');
        $origin   = $request->header('origin');
        $cookie   = $request->header('cookie');
        $xrw      = $request->header('X-Requested-With');

        // 无浏览器特征头 → 服务端请求（支付回调等），放行
        if (!$referer && !$origin && !$cookie) {
            return $next($request);
        }

        // 浏览器 AJAX 请求 → 放行
        if ($xrw === 'XMLHttpRequest') {
            return $next($request);
        }

        // 检查 Referer
        if ($referer) {
            $refererHost = parse_url($referer, PHP_URL_HOST);
            if ($refererHost && $refererHost === $host) {
                return $next($request);
            }
            // 小程序平台请求 → 放行
            if ($refererHost) {
                foreach ($this->mpRefererWhitelist as $domain) {
                    if ($refererHost === $domain || substr($refererHost, -strlen('.' . $domain)) === '.' . $domain) {
                        return $next($request);
                    }
                }
            }
        }

        // 检查 Origin
        if ($origin) {
            $originHost = parse_url($origin, PHP_URL_HOST);
            if ($originHost && $originHost === $host) {
                return $next($request);
            }
        }

        // CSRF 攻击：有浏览器头但来源不匹配 → 记录日志便于排查误杀
        $this->logBlocked($request, $host, $referer, $origin, $cookie, $xrw);
        return json(['status' => -1, 'msg' => 'CSRF 验证失败'], 403);
    }

    /**
     * 判断是否为服务端回调（Webhook）请求
     * 支付异步通知、第三方平台回调均为服务器到服务器调用，不应做 CSRF 校验
     * @param $request
     * @return bool
     */
    private function isWebhook($request)
    {
        // 1) 专用回调入口脚本（notify.php / notify2.php ... 通过 MN 常量标识）
        $webhookMn = [
            'notify', 'notify2', 'notify3',
            'notify_v3_transfer', 'linghuoxinpay', 'linghuoxinsign', 'payreturn',
        ];
        if (defined('MN') && in_array(MN, $webhookMn, true)) {
            return true;
        }

        // 2-4) 控制器 / 动作判断
        list($controller, $action) = $this->parseRoute($request);

        // 2) 第三方平台回调：控制器以 Notify / Callback 结尾，或动作为 notify / callback
        if (($controller && (preg_match('/notify$/', $controller) || preg_match('/callback$/', $controller)))
            || ($action && preg_match('/(notify|callback)$/i', $action))) {
            return true;
        }

        // 3) 开放 API 控制器（Open 系列）：自带 sign/timestamp/IP白名单 鉴权，是纯对外接口，
        //    CSRF 对其无意义且可能误杀，整体放行。注：Openapi 是后台管理设置页（管理员操作），不放行
        if ($controller && strpos($controller, 'open') === 0 && $controller !== 'openapi') {
            return true;
        }

        // 4) 已知对外通知控制器：微信消息/事件推送等，由微信服务器调用、自带签名解密，
        //    无浏览器态方法。整控制器放行，避免被 WAF/CDN 注入 Cookie 后误杀导致推送重试
        $externalControllers = [
            'apiwechat',
        ];
        if (in_array($controller, $externalControllers, true)) {
            return true;
        }

        return false;
    }

    /**
     * 解析当前请求的控制器名与动作名（统一转小写）
     * 重要：全局中间件在路由解析【之前】执行，此时 $request->controller()/$request->action()
     * 均为空，必须从 URL pathinfo 解析（单应用下 path 首段即控制器名的小写形式）。
     * 优先用框架已解析的值（兼容未来改为控制器中间件的情况），否则回退到 pathinfo 解析。
     * @param $request
     * @return array [controller, action]
     */
    private function parseRoute($request)
    {
        $controller = $request->controller();
        $action     = $request->action();
        if (!$controller) {
            $path = trim($request->pathinfo(), '/');
            if ($path !== '') {
                $segs       = explode('/', $path);
                $controller = $segs[0];
                $action     = $segs[1] ?? '';
            }
        }
        return [strtolower($controller ?: ''), strtolower($action ?: '')];
    }

    /**
     * 判断是否为文件上传接口
     * uni.uploadFile 不带 X-Requested-With，打包 APP / 第三方内嵌 webview 还可能不发 Referer，
     * 仅靠 Referer、Origin 判断来源会误杀。上传接口 URL 必带 session_id（登录态随机串），
     * 且为二进制上传、攻击者拿不到响应，CSRF 无实际可利用性，整体放行
     * @param $request
     * @return bool
     */
    private function isFileUpload($request)
    {
        list($controller, $action) = $this->parseRoute($request);
        $uploadActions = ['uploadimg', 'uploadbase64'];
        return $controller === 'apiimageupload' && in_array($action, $uploadActions, true);
    }

    /**
     * 记录被 CSRF 拦截的请求，便于排查"误杀"（如某回调被 403 导致订单不置已支付）
     * 日志文件：runtime/log/ 下 error 级，含 [CSRF拦截] 前缀，可直接 grep
     */
    private function logBlocked($request, $host, $referer, $origin, $cookie, $xrw)
    {
        $msg = sprintf(
            '[CSRF拦截] ip=%s method=%s url=%s host=%s referer=%s origin=%s cookie=%s xrw=%s controller=%s action=%s',
            $request->ip(),
            $request->method(),
            $request->url(),
            $host,
            $referer ?: '-',
            $origin ?: '-',
            $cookie ? 'Y' : 'N',
            $xrw ?: '-',
            $request->controller() ?: '-',
            $request->action() ?: '-'
        );
        Log::error($msg);
    }
}
