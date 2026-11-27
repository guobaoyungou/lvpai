<?php
//custom_file(extend_jingling)
require_once dirname(__FILE__) . '/SecurityUtils.php';
require_once dirname(__FILE__) . '/../constant/EncryptTypeEnum.php';
require_once dirname(__FILE__) . '/../constant/SignTypeEnum.php';

class SecretKeyPlatformSecurity
{

    /**
     * @param $encryptType
     * @param $srcData
     * @param $publicKey
     * @return array
     * @throws Exception
     */
    public static function encrypt($encryptType, $srcData, $publicKey)
    {
        $result = array();
        if ($encryptType == RSA) {
            $result['encrypt'] = SecurityUtils::subEncryptByPublicKey($srcData, $publicKey, $encryptType);
        } else if ($encryptType == ENV_RSA) {
            $encryptEnv = SecurityUtils::encryptWithEnvelope($srcData, $publicKey);
            $result['envelope'] = $encryptEnv['envelope'];
            $result['encrypt'] = $encryptEnv['encrypt'];
        } else if ($encryptType == NONE) {
            $result['encrypt'] = $srcData;
        } else {
            throw new Exception("not support encrypt type is " . $encryptType);
        }
        return $result;
    }

    /**
     * @param $decryptType
     * @param $decryptData
     * @param $privateKey
     * @param null $jrgwEnvKey
     * @return bool|string
     * @throws Exception
     */
    public static function decrypt($decryptType, $decryptData, $privateKey, $jrgwEnvKey = null)
    {
        if ($decryptType == RSA) {
            return SecurityUtils::subDecryptByPrivateKey($decryptData, $privateKey, $decryptType);
        } else if ($decryptType == ENV_RSA || $decryptType == DES_RSA) {
            return SecurityUtils::decryptWithEnvelope($decryptData, $jrgwEnvKey, $privateKey);
        } else if ($decryptType == NONE) {
            return $decryptData;
        } else {
            throw new Exception("not support decrypt type is " . $decryptType);
        }
    }

    /**
     * @param $signType
     * @param $signData
     * @param $privateKey
     * @param $digestSalt
     * @return string
     * @throws Exception
     */
    public static function sign($signType, $signData, $privateKey, $digestSalt)
    {
        if ($signType == MD5_RSA) {
            return SecurityUtils::sign($signData, $privateKey, $digestSalt);
        } else if ($signType == SHA256withRSA) {
            $appPrivateKey = "-----BEGIN RSA PRIVATE KEY-----\n" . $privateKey . "\n-----END RSA PRIVATE KEY-----";
            openssl_sign($signData, $signature, $appPrivateKey, OPENSSL_ALGO_SHA256);
            if (!$signature) {
                throw new Exception('openssl_sign failed: ' . openssl_error_string());
            }
            return base64_encode($signature);
        } else {
            throw new Exception("not support sign type is " . $signType);
        }
    }

    /**
     * @param $verifyType
     * @param $data
     * @param $signature
     * @param $publicKey
     * @param $digestSalt
     * @return bool
     * @throws Exception
     */
    public static function verify($verifyType, $data, $signature, $publicKey, $digestSalt)
    {
        if ($verifyType == MD5_RSA) {
            return SecurityUtils::verify($data, $signature, $publicKey, $digestSalt);
        } else if ($verifyType == SHA256withRSA) {
            $pubKey = "-----BEGIN CERTIFICATE-----\n" . wordwrap($publicKey, 64, "\n", true) . "\n-----END CERTIFICATE-----";
            $pub_id = openssl_get_publickey($pubKey);
            if (!$pub_id) {
                // 尝试作为公钥解析
                $pubKey = "-----BEGIN PUBLIC KEY-----\n" . wordwrap($publicKey, 64, "\n", true) . "\n-----END PUBLIC KEY-----";
                $pub_id = openssl_get_publickey($pubKey);
            }
            if (!$pub_id) {
                throw new Exception('openssl_get_publickey failed: ' . openssl_error_string());
            }
            $result = openssl_verify($data, $signature, $pub_id, OPENSSL_ALGO_SHA256);
            openssl_free_key($pub_id);
            return $result === 1;
        } else {
            throw new Exception("not support verify type is " . $verifyType);
        }
    }
}