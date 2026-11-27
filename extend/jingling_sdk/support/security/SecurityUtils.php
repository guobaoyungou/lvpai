<?php
//custom_file(extend_jingling)
require_once dirname(__FILE__) . '/rsa/RSA.php';
require_once dirname(__FILE__) . '/RSAUtils.php';
require_once dirname(__FILE__) . '/../util/MapSortUtil.php';
require_once dirname(__FILE__) . '/../constant/Constants.php';
require_once dirname(__FILE__) . '/TripleDesUtil.php';

class SecurityUtils
{
    /**
     * 生成签名串
     * @param array $paramMap
     * @return false|string
     */
    public static function getSignString(array $paramMap)
    {
        $list = array();
        $list[] = 'biz-content';
        return MapSortUtil::formatWithFixedPreAndKeysNoEmpty($paramMap, SIGNSTR_FIRST_SPLICE,
            SIGNSTR_SECOND_SPLICE, SIGNSTR_FIXED_PRE, $list);
    }

    /**
     * 加签
     * @param $data
     * @param $privateKey
     * @param $digestSalt
     * @return string
     */
    public static function sign($data, $privateKey, $digestSalt)
    {
        $rsa = new RSA();
        $rsa->signatureMode = 2;
        $rsa->loadKey($privateKey);
        $signature = $rsa->sign_with_md5_then_rsa($data, $digestSalt);
        return base64_encode($signature);
    }

    public static function verify($data, $signValue, $publicKey, $digestSalt)
    {
        $rsa = new RSA();
        $rsa->signatureMode = 2;
        $rsa->loadKey($publicKey);
        return $rsa->verify_with_md5_then_rsa($data, $digestSalt, $signValue);
    }

    public static function subEncryptByPublicKey($data, $publicKey, $asyCipherAl)
    {
        $result = '';
        try {
            if ($asyCipherAl == RSA) {
                $result = RSAUtils::subEncryptByPublicKey($data, $publicKey);
            }
        } catch (\Exception $e) {
            throw $e;
        }
        return $result;
    }

    public static function subDecryptByPrivateKey($data, $privateKey, $asyCipherAl)
    {
        $result = '';
        try {
            if ($asyCipherAl == RSA) {
                $result = RSAUtils::subDecryptByPrivateKey($data, $privateKey);
            }
        } catch (\Exception $e) {
            throw $e;
        }
        return $result;
    }

    /**
     * 信封模式一步解密
     * @param $data
     * @param $key
     * @param $privateKey
     * @return false|string
     */
    public static function decryptWithEnvelope($data, $key, $privateKey)
    {
        //解密信封
        $syKey = RSAUtils::decryptByPrivateKey($key, $privateKey);
        //解密密文
        $res = TripleDesUtil::decrypt(base64_decode($data), $syKey);
        return base64_decode($res);
    }

    /**
     * 信封模式一步加密
     * @param $data
     * @param $publicKey
     * @return array
     */
    public static function encryptWithEnvelope($data, $publicKey)
    {
        //生成对称秘钥
        $syKey = openssl_random_pseudo_bytes(24);
        $syKey = base64_encode($syKey);
//        $syKey = 'KmvvJUAla9phB3ba7J0NweY+Kdx2wjcp';
        //对明文进行对称加密
        $encryptByte = TripleDesUtil::encrypt($data, base64_decode($syKey));
        //对对称秘钥进行非对称加密生成信封
        $envelopeByte = RSAUtils::encryptByPublicKey($syKey, $publicKey);
        $result = array();
        $result['envelope'] = $envelopeByte;
        $result['encrypt'] = $encryptByte;
        return $result;
    }
}