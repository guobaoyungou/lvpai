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

/**
 * 点大官方接口客户端（www.diandashop.com）
 * 官方接口地址与调用统一收口，便于替换域名、调整超时与失败降级
 */
class DiandaApi
{
	//官方接口根地址
	const API_BASE = 'https://www.diandashop.com';
	//官方接口默认超时（秒），官方接口不可用时避免长时间阻塞页面
	const TIMEOUT = 10;

	/**
	 * 文本智能识别（收货地址、车辆信息等）
	 * @param string $text 待识别文本
	 * @return array 成功返回接口原结构(province/city/county/detail/person/phonenum...)；失败返回['status'=>0,'msg'=>...]
	 */
	public static function parseAddress($text){
		$text = trim($text);
		if($text === ''){
			return ['status'=>0,'msg'=>'请输入要识别的内容'];
		}
		$rs = request_post(self::API_BASE.'/index/api/address',['text'=>$text],self::TIMEOUT);
		$rs = json_decode($rs,true);
		return is_array($rs) ? $rs : ['status'=>0,'msg'=>'识别失败，请稍后重试'];
	}

	/**
	 * 图标库接口（iconsvg）
	 * @param string $op init=初始化 geticonlist=图标列表/搜索图标
	 * @param string $domain 当前站点域名
	 * @param array $postdata 附加POST参数：init无参；geticonlist传cid；搜索图标传pagenum、keyword
	 * @return array 含 status/collection/iconslist/iconlist；失败返回空数组
	 */
	public static function iconsvg($op,$domain,$postdata = []){
		$url = self::API_BASE.'/index/api/iconsvg?op='.$op.'&domain='.$domain;
		$rs = curl_post($url,$postdata,0,[],self::TIMEOUT);
		$rs = json_decode($rs,true);
		return is_array($rs) ? $rs : [];
	}

	/**
	 * 获取官方最新版本号
	 * @param string $authkey 授权码
	 * @param string $domain 当前站点域名
	 * @return array 含 status/version；失败返回空数组
	 */
	public static function getversion($authkey,$domain){
		$rs = request_post(self::API_BASE.'/index/upgrade2/getversion',['authkey'=>$authkey,'authdomain'=>$domain],self::TIMEOUT);
		$rs = json_decode($rs,true);
		return is_array($rs) ? $rs : [];
	}

	/**
	 * 获取世界杯赛程数据（fifa2022）
	 * @param string $authkey 授权码
	 * @param string $domain 当前站点域名
	 * @return array 含 data.dataList；失败返回空数组
	 */
	public static function fifa2022($authkey,$domain){
		$rs = request_post(self::API_BASE.'/index/api/fifa2022',['authkey'=>$authkey,'domain'=>$domain],self::TIMEOUT);
		$rs = json_decode($rs,true);
		return is_array($rs) ? $rs : [];
	}
}
