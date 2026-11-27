<?php
//custom_file(extend_jingling)
require_once dirname(__FILE__) . '/../support/security/SecretKeyPlatformSecurity.php';
require_once dirname(__FILE__) . '/../support/constant/Constants.php';
require_once dirname(__FILE__) . '/../support/util/DateUtil.php';
require_once dirname(__FILE__) . '/../support/security/SecurityServiceFactory.php';
require_once dirname(__FILE__) . '/../support/constant/EncryptTypeEnum.php';
require_once dirname(__FILE__) . '/../support/models/SdkResponse.php';

class DefaultJddClient
{

    // 连接超时时间（单位s）
    public $connectTimeout = 10;
    // 请求超时时间（单位s）
    public $socketTimeout = 30;
    // 客户端配置信息
    private $config;

    public function __construct($config, $connectTimeout = 10, $socketTimeout = 30)
    {
        $this->config = $config;
        $this->connectTimeout = $connectTimeout;
        $this->socketTimeout = $socketTimeout;
    }

    private function curlInit($url)
    {
        $ch = curl_init();
        // 需要获取的 URL 地址
        curl_setopt($ch, CURLOPT_URL, $url);
        // 当 HTTP 状态码大于等于 400，TRUE 将将显示错误详情。
        curl_setopt($ch, CURLOPT_FAILONERROR, false);
        // FALSE 禁止 cURL 验证对等证书
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        // 设为 TRUE ，将在启用 CURLOPT_RETURNTRANSFER 时，返回原生的（Raw）输出。
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // 返回 response_header, 该选项非常重要,如果不为 true, 只会获得响应的正文
        curl_setopt($ch, CURLOPT_HEADER, true);
        // 整个curl请求过程（http request & response）的超时限制，以秒为单位，设置为0则无限制。
        // 注意，这里设置的值应该包括CURLOPT_CONNECTTIMEOUT的值。
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->socketTimeout);
        // 这是curl请求过程中的一小部分，因此必须要设得比CURLOPT_TIMEOUT小，不然CURLOPT_TIMEOUT无意义
        // 这个发起连接前等待的时间比较模糊，我倾向于这指的是完成TCP三次握手过程前所耗费的时间，
        // 或者换句话说，TCP三次握手的整个过程必须要在CURLOPT_CONNECTTIMEOUT内完成，否则就超时。
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $this->connectTimeout);
        return $ch;
    }

    private function getReqCheckSignData($reqData, $appId, $jrgwEnvKey, $requestTime, $userIdType)
    {
        $result = "biz-content=" . $reqData . "&jrgw-enterprise-user-id=" . $appId;
        if (!empty($jrgwEnvKey)) {
            $result = $result . '&jrgw-env-key=' . $jrgwEnvKey;
        }
        $result = $result . "&jrgw-request-time=" . $requestTime . "&jrgw-user-id-type=" . $userIdType;
        return $result;
    }

    private function organizeHeaders($config, $requestTime, $sign, $envelope)
    {
        // header
        $headers = array();
        $headers[] = 'jrgw-request-time: ' . $requestTime;
        $headers[] = 'gw-encrypt-type: ' . $config->getEncryptType();
        $headers[] = 'jrgw-enterprise-user-id: ' . $config->getAppId();
        $headers[] = 'jrgw-user-id-type: ' . $config->getAppIdType();
        $headers[] = 'gw-sign-type: ' . $config->getSignType();
        $headers[] = 'gw-sign: ' . $sign;
        if (!empty($envelope)) {
            $headers[] = 'jrgw-env-key: ' . $envelope;
        }
        return $headers;
    }

    private function join4SignString4Response($respData, $respHeaders)
    {
        $result = "biz-content=" . $respData . "&jrgw-resp-code=" . $respHeaders["jrgw-resp-code"];
        if (!empty($respHeaders["jrgw-resp-env-key"])) {
            $result = $result . "&jrgw-resp-env-key=" . $respHeaders["jrgw-resp-env-key"];
        }
        $result = $result . "&jrgw-resp-msg=" . urldecode($respHeaders["jrgw-resp-msg"]) . "&jrgw-respond-time=" . $respHeaders["jrgw-respond-time"];
        return $result;
    }

    /**
     * @param $req
     * @param $apiMethod
     * @return SdkResponse
     * @throws Exception
     */
    public function execute($req, $apiMethod)
    {
        $result = null;
        $ch = null;
        try {
            // http初始化
            $ch = $this->curlInit($this->config->getServer() . $apiMethod);
            $reqData = json_encode($req, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $requestTime = DateUtil::getMicrosecondTime();
            // 加密数据
            $securityService = SecurityServiceFactory::getSecurityService($this->config->getJddKeyType());
            $envelopeMap = $securityService::encrypt($this->config->getEncryptType(), $reqData, $this->config->getOpenPublicKey());
            $envelope = $envelopeMap['envelope'];
            $base64EncodeStr = $envelopeMap['encrypt'];

            // 签名原文
            $signData = self::getReqCheckSignData($reqData, $this->config->getAppId(), $envelope, $requestTime, $this->config->getAppIdType());
            // 签名
            $sign = SecretKeyPlatformSecurity::sign($this->config->getSignType(), $signData, $this->config->getAppPrivateKey(), $this->config->getMd5Salt());
            // header
            $headers = self::organizeHeaders($this->config, $requestTime, $sign, $envelope);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            // 设置使用post发送数据
            curl_setopt($ch, CURLOPT_POST, true);
            // post的变量
            if ($this->config->getEncryptType() == NONE) {
                $entity = array('biz-content' => $base64EncodeStr);
            } else {
                $entity = array('encrypt' => $base64EncodeStr);
            }
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($entity));
            // 发送http请求
            $response = curl_exec($ch);
            if (curl_errno($ch)) {
                throw new Exception(curl_error($ch), 0);
            } else {
                $httpStatusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if (200 !== $httpStatusCode) {
                    throw new Exception($response, $httpStatusCode);
                }
            }

            // 获取响应header
            $respHeaders = $this->getRespHeaders($response, $ch);
            // 获取密文
            $encrypt = $this->getEntity($response, $ch, $this->config->getEncryptType());
            if (empty($encrypt)) {
                return new SdkResponse($respHeaders['jrgw-resp-code'],
                    $respHeaders['jrgw-resp-msg'] == null ? null : urldecode($respHeaders['jrgw-resp-msg']),
                    $result,
                    $respHeaders["jrgw-respond-time"]);
            }
            // 解密
            $result = SecretKeyPlatformSecurity::decrypt($this->config->getEncryptType(), $encrypt, $this->config->getAppPrivateKey(), $respHeaders['jrgw-resp-env-key']);

            $signData = self::join4SignString4Response($result, $respHeaders);
            $flag = $securityService::verify($this->config->getSignType(), $signData, base64_decode($respHeaders["gw-sign"]), $this->config->getOpenPublicKey(), $this->config->getMd5Salt());
            if (!$flag) {
                throw new Exception("验签失败");
            }
            return new SdkResponse($respHeaders['jrgw-resp-code'], urldecode($respHeaders['jrgw-resp-msg']), $result, $respHeaders["jrgw-respond-time"]);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        } finally {
            if (!empty($ch)) {
                curl_close($ch);
            }
        }
    }

    /**
     * 拿到response中数据encrypt
     * @param $response
     * @param $ch
     * @param $encryptType
     * @return mixed
     */
    private function getEntity($response, $ch, $encryptType)
    {
        // 获得响应结果里的：头大小
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        // 根据头大小去获取头信息内容
        $result = substr($response, $headerSize);
        if (NONE == $encryptType) {
            return json_decode(str_replace("-", "_", $result))->biz_content;
        }
        return json_decode($result)->encrypt;
    }

    /**
     * 获取响应headers
     * @param $response
     * @param $ch
     * @return array
     */
    private function getRespHeaders($response, $ch)
    {
        // 获得响应结果里的：头大小
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        // 根据头大小去获取头信息内容
        $output = substr($response, 0, $headerSize);

        $respHeaders = array();

        $data = explode("\n", $output);
        array_shift($data);
        foreach ($data as $part) {
            $middle = explode(":", $part);
            $respHeaders[trim($middle[0])] = trim($middle[1]);
        }
        return $respHeaders;
    }
}