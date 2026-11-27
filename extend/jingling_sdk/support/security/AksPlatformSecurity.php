<?php
//custom_file(extend_jingling)
require_once dirname(__FILE__) . '/DeviceCryptoService.php';
require_once dirname(__FILE__) . '/../constant/EncryptTypeEnum.php';
require_once dirname(__FILE__) . '/../constant/SignTypeEnum.php';

class AksPlatformSecurity
{

    /**
     * @param $encryptType
     * @param $srcData
     * @param $encryCert
     * @return array
     * @throws Exception
     */
    public static function encrypt($encryptType, $srcData, $encryCert)
    {
        $result = array();
        if ($encryptType == DES_RSA) {
            $result['encrypt'] = DeviceCryptoService::encrypt_envelop($srcData, $encryCert);
        } else if ($encryptType == NONE) {
            $result['encrypt'] = $srcData;
        } else {
            throw new Exception("not support encrypt type is " . $encryptType);
        }
        return $result;
    }

    public static function decrypt()
    {

    }

    public static function sign()
    {

    }

    /**
     * @param $verifyType
     * @param $data
     * @param $signature
     * @param $verifyCert
     * @param null $digestSalt
     * @return bool
     * @throws Exception
     */
    public static function verify($verifyType, $data, $signature, $verifyCert, $digestSalt = null)
    {
        if ($verifyType == SHA256withRSA) {
            return DeviceCryptoService::p1_verify($data, $signature, $verifyCert);
        } else {
            throw new Exception("not support verify type is " . $verifyType);
        }
    }
}