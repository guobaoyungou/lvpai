<?php
//custom_file(extend_jingling)
require_once dirname(__FILE__) . '/../constant/KeyTypeEnum.php';
require_once dirname(__FILE__) . '/SecretKeyPlatformSecurity.php';
require_once dirname(__FILE__) . '/AksPlatformSecurity.php';

class SecurityServiceFactory
{
    public static function getSecurityService($keyType)
    {
        if ($keyType == SECRET_KEY_PLATFORM) {
            return new SecretKeyPlatformSecurity();
        } else if ($keyType == AKS_KEY_PLATFORM) {
            return new AksPlatformSecurity();
        }
        return new AksPlatformSecurity();
    }
}