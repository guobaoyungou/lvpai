<?php
//custom_file(extend_jingling)
require_once dirname(__FILE__) . '/../support/security/SecretKeyPlatformSecurity.php';
require_once dirname(__FILE__) . '/../support/security/SecurityServiceFactory.php';
require_once dirname(__FILE__) . '/../support/util/MapSortUtil.php';

/**
 * 商户端接口类
 */
class DefaultNapiJddClient
{
    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }

    /**
     * 获取并解析请求的业务数据
     * @param $serverRequest
     * @return bool|string
     * @throws Exception
     */
    public function getBizContent($serverRequest)
    {
        $jrgwEnvKey = $serverRequest->getJrgwEnvKey();
        // 解密明文
        $bizContent = SecretKeyPlatformSecurity::decrypt($serverRequest->getGwEncryptType(), $serverRequest->getEncrypt(), $this->config->getAppPrivateKey(), $jrgwEnvKey);

        // 签名密文信息
        $notifyMap = $this->convertNotifyMap($serverRequest->getJrgwNotifyNo(), $serverRequest->getJrgwRequestTime(), $bizContent, $jrgwEnvKey);
        // 待验明文字符串
        $signText = MapSortUtil::formatWithFixedPreAndKeysNoEmpty($notifyMap, SIGNSTR_FIRST_SPLICE, SIGNSTR_SECOND_SPLICE, SIGNSTR_FIXED_PRE, array(BIZ_CONTENT));
        // 使用平台方公钥进行验签
        $securityService = SecurityServiceFactory::getSecurityService($this->config->getJddKeyType());
        $flag = $securityService::verify($this->config->getSignType(), $signText, base64_decode($serverRequest->getGwSign()), $this->config->getOpenPublicKey(), $this->config->getMd5Salt());
        if (!$flag) {
            throw new Exception('verify sign error!');
        }
        return $bizContent;
    }

    /**
     * 生成待加签map
     * @param $jrgwNotifyNo
     * @param $jrgwRequestTime
     * @param $bizContent
     * @param $jrgwEnvKey
     * @return array
     */
    private function convertNotifyMap($jrgwNotifyNo, $jrgwRequestTime, $bizContent, $jrgwEnvKey)
    {
        $notifyMap = array();
        // 通知流水号
        $notifyMap[JRGW_NOTIFY_NO] = $jrgwNotifyNo;
        // 通知时间
        $notifyMap[JRGW_REQUEST_TIME] = $jrgwRequestTime;
        // 通知报文
        $notifyMap[BIZ_CONTENT] = $bizContent;
        // 加密模式为:信封
        if (!empty($jrgwEnvKey)) {
            // 加入信封秘钥
            $notifyMap[JRGW_ENV_KEY] = $jrgwEnvKey;
        }
        return $notifyMap;
    }

    /**
     * 获取HTTP请求头
     * @param $request
     * @return array
     */
    public function getRequestHeader($request)
    {
        $headers = array();
        foreach ($request as $key => $value) {
            if ('HTTP_' == substr($key, 0, 5)) {
                $headers[str_replace('_', '-', substr($key, 5))] = $value;
            }
        }
        return $headers;
    }
}