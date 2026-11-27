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

namespace app\common;
use think\facade\Db;
use app\common\File;
class Pic
{
	//远程图片保存到本地
    /**
     * @param $picurl 图片路径 http://xxx.com/1.png
     * @param $aid
     * @param $store 是否保存数据表
     * @param $fixed_dir 指定目录
     * @param $filename 指定文件名
     * @return mixed|string
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
	public static function tolocal($picurl,$aid='',$store=false,$fixed_dir='',$filename=''){
		$PRE_URL = PRE_URL;//本地域名
        if($aid == '') $aid = aid ?? 0;
		if(strpos($picurl,$PRE_URL) !== 0){ //非本地
			if(!$picurl) return '';
			if($store){
				$info = db('pictolocal')->where('pic',$picurl)->find();
				if($info){
					return $info['url'];
				}
			}

			$picurlArr = explode('.',$picurl);
			$ext = end($picurlArr);
			if(!$ext || strlen($ext) > 6) $ext = 'jpg';
			if(!in_array($ext,explode(',',config('app.upload_type')))){
				return '';
			}

            //todo 判断占用空间

			if($fixed_dir){
                $dir = $fixed_dir;
            }else{
                $dir = "upload/{$aid}/".date('Ym');
            }
			if(!is_dir(ROOT_PATH.$dir)) mk_dir(ROOT_PATH.$dir);
			if(!$filename){
				$filename = date('d_His').rand(1000,9999).'.'.$ext;
			}
			$mediapath = $dir.'/'.$filename;
			$piccontent = request_get($picurl);
			file_put_contents(ROOT_PATH.$mediapath,$piccontent);
			$url = $PRE_URL.'/'.$mediapath;
			if($store){
				db('pictolocal')->insert(['aid'=>$aid,'pic'=>$picurl,'url'=>$url,'createtime'=>time()]);
			}
		}else{
            //本地文件 不指定目录则直接返回原文件
		    if($fixed_dir){
		        $arr = parse_url($picurl);
		        $path = $arr['path'];
				if(!$filename){
				    $file_name = basename($picurl);
				}else{
					$file_name = $filename;
				}
                $mediapath = $fixed_dir.'/'.$file_name;
                File::all_copy(ROOT_PATH.$path,ROOT_PATH.$mediapath);
                $url = $PRE_URL.'/'.$mediapath;
            }else{
                $url = $picurl;
            }
		}
		return $url;
	}
	//上传图片，未开启oss上传本地
	public static function uploadoss($picurl,$store=false,$transcode=true,$aid=0){
		$oldpicurl = $picurl;
		if(!$oldpicurl) return '';
		if($store){
			$info = db('pictolocal')->where('pic',$oldpicurl)->find();
			if($info){
				return $info['url'];
			}
		}

		if(!$aid && defined('aid') && aid > 0) $aid = aid;
		$PRE_URL = PRE_URL;//本地域名
        if($aid){
			$remoteset = db('admin')->where('id',$aid)->value('remote');
			$remoteset = json_decode($remoteset,true);
			if(!$remoteset || $remoteset['type']==0){
                $remoteset = getSysset('remote');
			}else{
                //云存储上传后删除服务器文件
                $sysset = getSysset('remote');
                $remoteset['delete_local'] = $sysset['delete_local']??0;
            }

            }else{
            $remoteset = getSysset('remote');
		}
		//dump($remoteset);
		if($remoteset['type']==2){ //阿里云
			$alyunossConf = $remoteset['alioss'];
            if($alyunossConf['key'] == '' || $alyunossConf['secret'] == '' || $alyunossConf['bucket'] == '' ||  $alyunossConf['ossurl'] == ''){
                return false;
            }
			if(strpos($picurl,$alyunossConf['url']) === 0) return $picurl;
			$picurl = \app\common\Pic::tolocal($picurl,$aid);
			$accessKeyId = $alyunossConf['key'];
			$accessKeySecret = $alyunossConf['secret'];
			$bucket= $alyunossConf['bucket'];
			// 文件名称
			$object = ltrim(str_replace($PRE_URL,'',$picurl),'/');
			// <yourLocalFile>由本地文件路径加文件名包括后缀组成，例如/users/local/myfile.txt
			$filePath = ROOT_PATH.$object;
			if(!file_exists($filePath)) return '';
			try{
				$ossClient = self::ossclient($accessKeyId, $accessKeySecret, $alyunossConf['ossurl']);
				$ossClient->uploadFile($bucket, $object, $filePath);
				if($remoteset['delete_local'] == 1 && (strpos($filePath, 'static/') === false)) @unlink($filePath);//云存储上传后删除服务器文件  static目录下的文件不允许删除
				$picurl = $alyunossConf['url'].'/'.$object;
				if($store){
					db('pictolocal')->insert(['pic'=>$oldpicurl,'url'=>$picurl,'createtime'=>time()]);
				}
				return $picurl;
			} catch(\OSS\Core\OssException $e) {
                \think\facade\Log::error([
                    'method' => '阿里云OSS上传',
                    'file'   => __FILE__,
                    'line'   => __LINE__,
                    'msg'    => '阿里云OSS上传失败：'.$e->getMessage(),
                    'bucket' => $bucket,
                    'object' => $object,
                ]);
                if(strpos($filePath, 'static/') === false){
                    //static目录下的文件不允许删除
                    @unlink($filePath);
                }
				return false;
			}
		}
        elseif($remoteset['type']==3){ //七牛云
			$qiniuConf = $remoteset['qiniu'];
            if($qiniuConf['accesskey'] == '' || $qiniuConf['secretkey'] == '' || $qiniuConf['bucket'] == '' || $qiniuConf['url'] == ''){
                return false;
            }
			if(strpos($picurl,$qiniuConf['url']) === 0) return $picurl;
			$picurl = \app\common\Pic::tolocal($picurl,$aid);

            $object = ltrim(str_replace($PRE_URL,'',$picurl),'/');
            $filePath = ROOT_PATH.$object;
            if(!file_exists($filePath)) return '';

			$auth = new \Qiniu\Auth($qiniuConf['accesskey'], $qiniuConf['secretkey']);
            $policy = null;
            if($qiniuConf['transcode'] == 'webp' && $transcode){
                $picurlPath = pathinfo($object);
                $objectWebp = $picurlPath['dirname'].'/'.$picurlPath['filename'].'.webp';
                $policy = array(
                    'persistentOps' => "imageMogr2/format/webp|saveas/" . \Qiniu\base64_urlSafeEncode($qiniuConf['bucket'] .':'.$objectWebp)
                );
            }
			$token = $auth->uploadToken($qiniuConf['bucket'],null,3600,$policy);
			$uploadMgr = new \Qiniu\Storage\UploadManager();
			// 调用 UploadManager 的 putFile 方法进行文件的上传。
			list($ret, $err) = $uploadMgr->putFile($token, $object, $filePath);
			//echo "\n====> putFile result: \n";
			if ($err !== null) {
                \think\facade\Log::error([
                    'method' => '七牛云上传',
                    'file'   => __FILE__,
                    'line'   => __LINE__,
                    'msg'    => '七牛云上传失败',
                    '$err'=>$err,
                    '$ret'=>$ret
                ]);
                if(strpos($filePath, 'static/') === false){
                    //static目录下的文件不允许删除
                    @unlink($filePath);
                }
                return false;
//				return $picurl;
				//var_dump($err);
			} else {
				if($remoteset['delete_local'] == 1 && (strpos($filePath, 'static/') === false)) @unlink($filePath);//云存储上传后删除服务器文件 static目录下的文件不允许删除
				$picurl = $qiniuConf['url'].'/'.$object;

                if($qiniuConf['transcode'] == 'webp' && $transcode){
//                    $config = new \Qiniu\Config();
//                    $bucketManager = new \Qiniu\Storage\BucketManager($auth, $config);
//                    $err = $bucketManager->delete($qiniuConf['bucket'],$object);

                    $picurl = $qiniuConf['url'].'/'.$objectWebp;
                    request_get($picurl.'?1');
                }
				if($store){
					db('pictolocal')->insert(['pic'=>$oldpicurl,'url'=>$picurl,'createtime'=>time()]);
				}
				return $picurl;
			}
		}
        elseif($remoteset['type']==4){ //腾讯云
			$cosConf = $remoteset['cos'];
            if($cosConf['appid'] =='' || $cosConf['secretid'] =='' || $cosConf['secretkey'] =='' || $cosConf['bucket'] =='' || $cosConf['url'] == ''){
                return false;
            }
			if(strpos($picurl,$cosConf['url']) === 0) return $picurl;
			$picurl = \app\common\Pic::tolocal($picurl,$aid);
			$secretId = $cosConf['secretid']; //"云 API 密钥 SecretId";
			$secretKey = $cosConf['secretkey']; //"云 API 密钥 SecretKey";
			$region = $cosConf['local']; //设置一个默认的存储桶地域
			$bucket = str_replace("-".$cosConf['appid'],'',$cosConf['bucket'])."-".$cosConf['appid'];
			$object = ltrim(str_replace($PRE_URL,'',$picurl),'/');
			$filePath = ROOT_PATH.$object;
			if(!file_exists($filePath)) return '';

			try {
				$cosClient = new \Qcloud\Cos\Client(array(
					'region' => $region,
					//'schema' => 'https', //协议头部，默认为http
					'credentials'=> array('secretId'  => $secretId ,'secretKey' => $secretKey)
				));
				$result = $cosClient->upload($bucket,$object,fopen($filePath, "rb"));

				if($remoteset['delete_local'] == 1 && (strpos($filePath, 'static/') === false)) @unlink($filePath);		//云存储上传后删除服务器文件 static目录下的文件不允许删除
				 
				$picurl = $cosConf['url'].'/'.$object;
				if($store){
					db('pictolocal')->insert(['pic'=>$oldpicurl,'url'=>$picurl,'createtime'=>time()]);
				}
				return $picurl;
			} catch (\Exception $e){
                \think\facade\Log::error([
                    'method' => '腾讯云COS上传',
                    'file'   => __FILE__,
                    'line'   => __LINE__,
                    'msg'    => '腾讯云COS上传失败：'.$e->getMessage(),
                    'bucket' => $bucket,
                    'object' => $object,
                ]);
                if(strpos($filePath, 'static/') === false){
                    //static目录下的文件不允许删除
                    @unlink($filePath);
                }
				return false;
			}
		}
        else{
			$picurl = \app\common\Pic::tolocal($picurl,$aid);
			if($store){
				db('pictolocal')->insert(['pic'=>$oldpicurl,'url'=>$picurl,'createtime'=>time()]);
			}
			return $picurl;
		}
	}
	//商品导入（跨商城、跨商户）时的媒体资源归属智能复制
	/**
	 * 属于当前商城(同aid)或当前管理员归属商户(同bid)的共用文件直接返回原地址；
	 * 外部域名、其他商城、查不到归属的资源一律复制成本商城自己的新文件，避免原商城删除后丢图
	 * @param $url 原地址（本站完整URL、站内相对路径、外部域名）
	 * @param $aid 目标商城id
	 * @param $bid 目标商户id（平台为0）
	 * @param $store 是否写入pictolocal记录
	 * @return string 复制后的新地址，无需复制或复制失败时返回原地址
	 */
	public static function transfer($url,$aid=0,$bid=0,$store=false){
		if(!$url) return '';
		if(strpos($url,'//')===0) $url = 'https:'.$url;
		if(!$aid && defined('aid')) $aid = aid;
		$PRE_URL = PRE_URL;//本地域名
		$path = parse_url($url,PHP_URL_PATH);
		if(!$path) $path = $url;
		//扩展名白名单校验，不支持的资源类型原样返回
		$ext = strtolower(pathinfo($path,PATHINFO_EXTENSION));
		if(!$ext || strlen($ext) > 6 || !in_array($ext,explode(',',config('app.upload_type')))) return $url;
		//同一次请求内去重
		static $done = [];
		$key = $aid.'|'.$bid.'|'.$url;
		if(isset($done[$key])) return $done[$key];
		//分页导入时跨请求去重
		$cacheKey = 'pic_transfer_'.md5($key);
		$cacheUrl = cache($cacheKey);
		if($cacheUrl){
			$done[$key] = $cacheUrl;
			return $cacheUrl;
		}
		//资源归属判断
		$isLocal = strpos($url,$PRE_URL)===0 || strpos($url,'http')!==0;
		$isOwn = false;
		if($isLocal){
			$isOwn = true;
			//上传目录形如 upload/{aid}/Ym/，路径中的aid不是当前商城说明属于其他商城
			if(preg_match('#(?:^|/)upload/(\d+)/#',$path,$match) && $match[1] != $aid) $isOwn = false;
			if($isOwn){
				$file = Db::name('admin_upload')->where('url',$url)->field('id,aid,bid')->find();
				if(!$file) $file = Db::name('admin_upload')->where('url',$PRE_URL.$path)->field('id,aid,bid')->find();
				$isOwn = $file && $file['aid'] == $aid && $file['bid'] == $bid;
			}
		}
		if($isOwn){
			$done[$key] = $url;
			return $url;
		}
		//复制成本商城自己的新文件
		$dir = 'upload/'.$aid.'/'.date('Ym').'/';
		if(!is_dir(ROOT_PATH.$dir)) mk_dir(ROOT_PATH.$dir);
		$newpath = $dir.date('d_His').rand(100000,999999).'.'.$ext;
		if($isLocal){
			$oldpath = ltrim($path,'/');
			if(!file_exists(ROOT_PATH.$oldpath)){
				\think\facade\Log::error(['method'=>'商品导入媒体复制','file'=>__FILE__,'line'=>__LINE__,'msg'=>'源文件不存在','url'=>$url]);
				$done[$key] = $url;
				return $url;
			}
			File::all_copy(ROOT_PATH.$oldpath,ROOT_PATH.$newpath);
		}else{
			$content = request_get($url);
			if(!$content){
				//部分服务器(如 PHP7.1 + OpenSSL 1.0.2)与某些站点 TLS1.2 握手失败(INT_RSA_VERIFY:bad signature)，
				//这里降级用 TLS1.1 重试一次，避免因环境兼容问题导致图片无法复制
				$content = self::downloadWithTls($url);
			}
			if(!$content){
				\think\facade\Log::error(['method'=>'商品导入媒体复制','file'=>__FILE__,'line'=>__LINE__,'msg'=>'远程文件下载失败','url'=>$url]);
				$done[$key] = $url;
				return $url;
			}
			file_put_contents(ROOT_PATH.$newpath,$content);
		}
		if(!file_exists(ROOT_PATH.$newpath)){
			\think\facade\Log::error(['method'=>'商品导入媒体复制','file'=>__FILE__,'line'=>__LINE__,'msg'=>'文件复制失败','url'=>$url]);
			$done[$key] = $url;
			return $url;
		}
		//开启云存储时上传到云存储，未开启则原样返回
		$newurl = self::uploadoss($PRE_URL.'/'.$newpath,$store,true,$aid);
		if(!$newurl) $newurl = $PRE_URL.'/'.$newpath;
		$done[$key] = $newurl;
		cache($cacheKey,$newurl,21600);
		return $newurl;
	}
	//降级 TLS 版本下载：应对老版本 OpenSSL 与部分站点 TLS1.2 握手失败（INT_RSA_VERIFY:bad signature）
	private static function downloadWithTls($url,$sslVersion=null){
		if($sslVersion === null){
			$sslVersion = defined('CURL_SSLVERSION_TLSv1_1') ? CURL_SSLVERSION_TLSv1_1 : 4;
		}
		$ch = curl_init($url);
		curl_setopt($ch,CURLOPT_RETURNTRANSFER,true);
		curl_setopt($ch,CURLOPT_SSL_VERIFYPEER,false);
		curl_setopt($ch,CURLOPT_SSL_VERIFYHOST,false);
		curl_setopt($ch,CURLOPT_FOLLOWLOCATION,true);
		curl_setopt($ch,CURLOPT_TIMEOUT,60);
		curl_setopt($ch,CURLOPT_CONNECTTIMEOUT,20);
		curl_setopt($ch,CURLOPT_SSLVERSION,$sslVersion);
		$content = curl_exec($ch);
		$err = curl_error($ch);
		curl_close($ch);
		if($content === false){
			\think\facade\Log::error(['method'=>'商品导入媒体复制','file'=>__FILE__,'line'=>__LINE__,'msg'=>'TLS降级下载失败','err'=>$err,'url'=>$url]);
			return '';
		}
		return $content;
	}

	//删除图片
	public static function deletepic($picurl){
        \think\facade\Log::write('deletepic:'.$picurl);
        $PRE_URL = PRE_URL;//本地域名
		if(defined('aid') && aid > 0){
			$remoteset = db('admin')->where('id',aid)->value('remote');
			$remoteset = json_decode($remoteset,true);
			if(!$remoteset || $remoteset['type']==0){
                $remoteset = getSysset('remote');
			}
            }else{
            $remoteset = getSysset('remote');
		}
		if(strpos($picurl,$PRE_URL) !== 0 && !getcustom('retain_osspic')){ //非本地
			if($remoteset['type']==2){ //阿里云
				$alyunossConf = $remoteset['alioss'];
				if(strpos($picurl,$alyunossConf['url']) !== 0) return ['status'=>0,'msg'=>''];
				$accessKeyId = $alyunossConf['key'];
				$accessKeySecret = $alyunossConf['secret'];
				$bucket= $alyunossConf['bucket'];
				// 文件名称
				$object = ltrim(str_replace($alyunossConf['url'],'',$picurl),'/');
				try{
					$ossClient = self::ossclient($accessKeyId, $accessKeySecret, $alyunossConf['ossurl']);
					$ossClient->deleteObject($bucket, $object);
					return ['status'=>1,'msg'=>''];
				} catch(\OSS\Core\OssException $e) {
					\think\facade\Log::error([
						'method' => '阿里云OSS删除',
						'file'   => __FILE__,
						'line'   => __LINE__,
						'msg'    => '阿里云OSS删除失败：'.$e->getMessage(),
						'bucket' => $bucket,
						'object' => $object,
					]);
					return ['status'=>0,'msg'=>''];
				}
			}elseif($remoteset['type']==3){ //七牛云
				$qiniuConf = $remoteset['qiniu'];
				if(strpos($picurl,$qiniuConf['url']) !== 0) return ['status'=>0,'msg'=>''];
				$auth = new \Qiniu\Auth($qiniuConf['accesskey'], $qiniuConf['secretkey']);
				$object = ltrim(str_replace($qiniuConf['url'],'',$picurl),'/');
				$config = new \Qiniu\Config();
				$bucketManager = new \Qiniu\Storage\BucketManager($auth, $config);
				$err = $bucketManager->delete($qiniuConf['bucket'],$object);
				return ['status'=>1,'msg'=>''];
			}elseif($remoteset['type']==4){ //腾讯云
				$cosConf = $remoteset['cos'];
				if(strpos($picurl,$cosConf['url']) !== 0) return ['status'=>0,'msg'=>''];
				$secretId = $cosConf['secretid'];
				$secretKey = $cosConf['secretkey'];
				$region = $cosConf['local'];
				$bucket = str_replace("-".$cosConf['appid'],'',$cosConf['bucket'])."-".$cosConf['appid'];
				$object = ltrim(str_replace($cosConf['url'],'',$picurl),'/');
				try {
					$cosClient = new \Qcloud\Cos\Client(array(
						'region' => $region,
						//'schema' => 'https', //协议头部，默认为http
						'credentials'=> array('secretId'  => $secretId ,'secretKey' => $secretKey)
					));
					$result = $cosClient->deleteObject(['Bucket'=>$bucket,'Key'=>$object]);
					return ['status'=>1,'msg'=>''];
				} catch (\Exception $e){
					\think\facade\Log::error([
						'method' => '腾讯云COS删除',
						'file'   => __FILE__,
						'line'   => __LINE__,
						'msg'    => '腾讯云COS删除失败：'.$e->getMessage(),
						'bucket' => $bucket,
						'object' => $object,
					]);
					return ['status'=>0,'msg'=>$e->getMessage()];
				}
			}
		}else{
			$filePath = ROOT_PATH.ltrim(str_replace($PRE_URL,'',$picurl),'/');
            if(strpos($filePath, 'static/') === false){
                //static目录下的文件不允许删除
                @unlink($filePath);
            }
			return ['status'=>1,'msg'=>''];
		}
	}

	//创建阿里云OSS客户端，统一使用V4签名（阿里云新Bucket已禁止V1签名）
	private static function ossclient($accessKeyId,$accessKeySecret,$ossurl){
		$ossurl = trim($ossurl);
		$useSSL = stripos($ossurl,'https://') === 0;
		$host = preg_replace('#^(https?://)+#i','',$ossurl);
		$endpoint = ($useSSL ? 'https://' : 'http://').$host;
		//V4签名必须显式指定region，从地域节点(如oss-cn-qingdao.aliyuncs.com)中解析
		$region = '';
		if(preg_match('#oss-([a-z0-9\-]+?)(-internal)?\.aliyuncs\.com#i',$host,$match)) $region = $match[1];
		if(!$region){
			//非标准地域节点(如自定义域名)无法解析region，沿用V1签名
			\think\facade\Log::error([
				'method'   => '阿里云OSS客户端',
				'file'     => __FILE__,
				'line'     => __LINE__,
				'msg'      => 'endpoint无法解析region，使用V1签名',
				'endpoint' => $endpoint,
			]);
			return new \OSS\OssClient($accessKeyId, $accessKeySecret, $endpoint);
		}
		return new \OSS\OssClient([
			'provider'         => new \OSS\Credentials\StaticCredentialsProvider($accessKeyId, $accessKeySecret),
			'endpoint'         => $endpoint,
			'region'           => $region,
			'signatureVersion' => \OSS\OssClient::OSS_SIGNATURE_VERSION_V4,
		]);
	}
}