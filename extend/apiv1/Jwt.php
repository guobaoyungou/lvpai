<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 网关 — JWT HS256 薄封装（无第三方依赖，避免线上 composer 变动）
// +----------------------------------------------------------------------
// | 安全要点：
// |   1. alg 硬编码 HS256，verify 时拒绝任何其他 alg（防 alg=none / 算法混淆攻击）
// |   2. exp 必填且强制校验；iat/nbf 存在时校验（±LEEWAY 容差，容忍时钟轻微偏差）
// |   3. 签名比较用 hash_equals（常数时间，防时序侧信道）
// |   4. 密钥由调用方从 .env 读取（≥32 字节），本类不落任何密钥
// | 宪法约束：PHP 7.4 兼容；纯静态工具类；不连接数据库
// +----------------------------------------------------------------------
namespace apiv1;

class Jwt
{
    const ALG    = 'HS256';
    const LEEWAY = 60; // exp/iat/nbf 容差（秒）

    /**
     * 签发 token
     * @param array  $payload 业务声明（iss/sub/aid/jti/iat/exp 等，exp 必须由调用方设置）
     * @param string $secret  HMAC 密钥（≥32 字节，来自 .env）
     * @return string
     */
    public static function encode(array $payload, $secret)
    {
        $header = self::b64(json_encode(['alg' => self::ALG, 'typ' => 'JWT']));
        $body   = self::b64(json_encode($payload, JSON_UNESCAPED_UNICODE));
        $sig    = self::b64(hash_hmac('sha256', $header . '.' . $body, $secret, true));
        return $header . '.' . $body . '.' . $sig;
    }

    /**
     * 校验 token
     * @param string      $token
     * @param string      $secret
     * @param string|null $err  失败原因引用（format/header/alg/sign/payload/exp_missing/exp/iat/nbf），便于日志留痕
     * @return array|false 成功返回 payload 数组，失败返回 false
     */
    public static function verify($token, $secret, &$err = null)
    {
        $err = '';
        if (!is_string($token) || substr_count($token, '.') !== 2) {
            $err = 'format';
            return false;
        }
        list($h, $p, $s) = explode('.', $token);

        $header = json_decode(self::unb64($h), true);
        if (!is_array($header) || !isset($header['alg'])) {
            $err = 'header';
            return false;
        }
        if (!hash_equals(self::ALG, (string)$header['alg'])) {
            $err = 'alg';
            return false;
        }

        $expect = self::b64(hash_hmac('sha256', $h . '.' . $p, $secret, true));
        if (!hash_equals($expect, (string)$s)) {
            $err = 'sign';
            return false;
        }

        $payload = json_decode(self::unb64($p), true);
        if (!is_array($payload)) {
            $err = 'payload';
            return false;
        }

        $now = time();
        // exp 必填：无过期时间的 token 一律拒绝
        if (!isset($payload['exp']) || !is_numeric($payload['exp'])) {
            $err = 'exp_missing';
            return false;
        }
        if ($now > $payload['exp'] + self::LEEWAY) {
            $err = 'exp';
            return false;
        }
        if (isset($payload['iat']) && $payload['iat'] > $now + self::LEEWAY) {
            $err = 'iat';
            return false;
        }
        if (isset($payload['nbf']) && $now < $payload['nbf'] - self::LEEWAY) {
            $err = 'nbf';
            return false;
        }
        return $payload;
    }

    /** base64url 编码（无填充） */
    private static function b64($raw)
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** base64url 解码（宽容补齐填充，strict 模式防畸形输入） */
    private static function unb64($str)
    {
        $pad = (4 - strlen($str) % 4) % 4;
        if ($pad) {
            $str .= str_repeat('=', $pad);
        }
        return base64_decode(strtr($str, '-_', '+/'), true);
    }
}
