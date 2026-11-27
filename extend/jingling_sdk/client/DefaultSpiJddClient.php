<?php
//custom_file(extend_jingling)
require_once dirname(__FILE__) . '/../support/constant/EncryptTypeEnum.php';
require_once dirname(__FILE__) . '/../support/security/SecurityServiceFactory.php';
require_once dirname(__FILE__) . '/../support/security/SecretKeyPlatformSecurity.php';
require_once dirname(__FILE__) . '/../support/util/MapSortUtil.php';
require_once dirname(__FILE__) . '/../support/util/StringUtil.php';


class DefaultSpiJddClient
{
    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }

    public function callback($httpServletRequest, $spiResponse)
    {
        try {
            $gwEncryptType = $httpServletRequest->getGwEncryptType();
            $signType = $httpServletRequest->getSignType();

            // 响应数据
            $resultParams = $spiResponse['resultParams'];

            $securityService = SecurityServiceFactory::getSecurityService($this->config->getJddKeyType());
            $envelopeMap = $securityService::encrypt($gwEncryptType, $resultParams, $this->config->getOpenPublicKey());
            // 信封key
            $envelope = $envelopeMap['envelope'];
            // 密文
            $encrypt = $envelopeMap['encrypt'];

            // http headers
            $responseHeaders = array();
            $responseHeaders[GW_ENCRYPT_TYPE] = $gwEncryptType;
            $responseHeaders[JRGW_RESPOND_TIME] = $spiResponse['respondTime'];
            $responseHeaders[JRGW_RESP_CODE] = $spiResponse['code'];
            $responseHeaders[JRGW_RESP_MSG] = urlencode($spiResponse['msg']);
            if (!empty($envelope)) {
                $responseHeaders[JRGW_RESP_ENV_KEY] = $envelope;
            }

            $signText = $this->join4SignString4Response($resultParams, $responseHeaders);
            // 加签
            $sign = SecretKeyPlatformSecurity::sign($signType, $signText, $this->config->getAppPrivateKey(), $this->config->getMd5Salt());

            $responseHeaders[GW_SIGN] = $sign;

            // 兼容NONE加密类型
            if ($gwEncryptType == NONE) {
                $resultMap = json_encode(array('biz-content' => $encrypt));
            } else {
                $resultMap = json_encode(array('encrypt' => $encrypt));
            }
            $result = [
                "http_body" => $resultMap,
                "http_headers" => $responseHeaders
            ];
            return $result;
        } catch (Exception $e) {
            echo $e;
        }
        return null;
    }

    private function join4SignString4Response($encrypt, $respondHeader)
    {
        $joinSignMap = $this->convertCallBackJoinSignMap($respondHeader, $encrypt);
        return MapSortUtil::formatWithFixedPreAndKeysNoEmpty($joinSignMap, SIGNSTR_FIRST_SPLICE, SIGNSTR_SECOND_SPLICE, SIGNSTR_FIXED_PRE, array(BIZ_CONTENT));
    }

    private function convertCallBackJoinSignMap($respondHeader, $bizContent)
    {
        return [
            JRGW_RESP_CODE => $respondHeader[JRGW_RESP_CODE],
            JRGW_RESP_MSG => urldecode($respondHeader[JRGW_RESP_MSG]),
            JRGW_RESPOND_TIME => $respondHeader[JRGW_RESPOND_TIME],
            JRGW_RESP_ENV_KEY => $respondHeader[JRGW_RESP_ENV_KEY],
            BIZ_CONTENT => $bizContent
        ];
    }

    public function receive($httpServletRequest)
    {
        try {
            $jrgwEnvKey = $httpServletRequest->getJrgwEnvKey();
            // 解密明文
            $bizContent = SecretKeyPlatformSecurity::decrypt($httpServletRequest->getGwEncryptType(), $httpServletRequest->getEncrypt(), $this->config->getAppPrivateKey(), $jrgwEnvKey);

            $join4SignMap = $this->convertJoin4SignMap($httpServletRequest->getJrgwRequestTime(), $bizContent, $this->config->getAppId(), $this->config->getAppIdType(), $jrgwEnvKey);
            // 待验明文字符串
            $signText = MapSortUtil::formatWithFixedPreAndKeysNoEmpty($join4SignMap, SIGNSTR_FIRST_SPLICE, SIGNSTR_SECOND_SPLICE, SIGNSTR_FIXED_PRE, array(BIZ_CONTENT));
            // 使用平台方公钥进行验签
            $securityService = SecurityServiceFactory::getSecurityService($this->config->getJddKeyType());
            $flag = $securityService::verify($this->config->getSignType(), $signText, base64_decode($httpServletRequest->getGwSign()), $this->config->getOpenPublicKey(), $this->config->getMd5Salt());
            if (!$flag) {
                throw new Exception('verify sign error!');
            }
            return $bizContent;
        } catch (Exception $e) {
            echo $e;
        }
        return null;
    }

    private function convertJoin4SignMap($jrgwRequestTime, $bizContent, $appId, $appIdType, $jrgwEnvKey)
    {
        return [
            JRGW_ENTERPRISE_USER_ID => $appId,
            JRGW_USER_ID_TYPE => $appIdType,
            JRGW_REQUEST_TIME => $jrgwRequestTime,
            BIZ_CONTENT => $bizContent,
            JRGW_ENV_KEY => $jrgwEnvKey,
        ];
    }
}