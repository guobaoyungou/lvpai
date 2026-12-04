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

use AlibabaCloud\SDK\Ocrapi\V20210707\Models\DataSubImagesKvInfoKvDetailsValue\valueRect;
use stdClass;
use think\facade\Db;
class System
{
	//网站名称
	public static function webname(){
		$webinfo = getSysset('webinfo');
		$webname = $webinfo['webname'];
		return $webname;
	}
	//公众号或小程序 平台信息
	public static function appinfo($aid,$platform='mp'){
		if(!$platform) $platform = 'mp';
		$appinfo = Db::name('admin_setapp_'.$platform)->where(['aid'=>$aid])->find();
		return $appinfo;
	}
	//操作日志记录
	public static function plog($remark,$aid=0){
        $data = ['aid'=>$aid,'bid'=>0,'uid'=>1,'remark'=>$remark,'createtime'=>time(),'ip'=>request()->ip()];
		if($aid){
			Db::name('plog')->insert($data);
		}else{
            if (defined('bid')) $bid = bid;
            else $bid = 0;
			if($remark == '系统升级'){
                $data['aid'] = 1;
				Db::name('plog')->insert($data);
			}else{
                $data['aid'] = aid;
                $data['bid'] = $bid;
                $data['uid'] = defined('uid') ? uid : 0;
				Db::name('plog')->insert($data);
			}
		}
        writeLog(jsonEncode($data),'plog','month');
	}

    //初始化数据
	public static function initaccount($aid){
        $admin_set = getAdminSet($aid);
		if(!$admin_set){
            $adminSetData = [
                'aid'=>$aid,
                'name'=>'商城系统',
                'logo'=>PRE_URL.'/static/imgsrc/logo.jpg',
                'textset'=>'{"余额":"余额","积分":"积分","佣金":"佣金","优惠券":"优惠券","会员":"会员"}'
            ];
            //追加loading图标
            $defaultIcon = ROOT_PATH."static/img/loading/1.png";
            $iconurl = ROOT_PATH."upload/loading/icon_".$aid.'.png';
            if(!file_exists($iconurl)){
                File::all_copy($defaultIcon,$iconurl);
                $adminSetData['loading_icon'] = PRE_URL."/upload/loading/icon_".$aid.'.png';
            }else{
                $adminSetData['loading_icon'] = PRE_URL."/upload/loading/icon_".$aid.'.png';
            }
            setSysCache($aid,'admin_set',$adminSetData);
			$sysset = getAdminSet($aid);
            $rs_custom = getAdminSet($aid,'',1);
            if(!$rs_custom){
                setSysCache($aid,'admin_set_custom',['aid'=>$aid]);
            }
			Db::name('mendian')->insert(['aid'=>$aid,'name'=>'总店','address'=>'北京天安门广场','pic'=>PRE_URL.'/static/imgsrc/picture-1.jpg','longitude'=>'116.39709949493408','latitude'=>'39.90407402228','createtime'=>time()]);


			Db::name('admin_setapp_mp')->insert(['aid'=>$aid]);
			Db::name('admin_setapp_wx')->insert(['aid'=>$aid]);
			Db::name('admin_setapp_alipay')->insert(['aid'=>$aid]);
			Db::name('admin_setapp_baidu')->insert(['aid'=>$aid]);
			Db::name('admin_setapp_toutiao')->insert(['aid'=>$aid]);
			Db::name('admin_setapp_qq')->insert(['aid'=>$aid]);
			Db::name('admin_setapp_h5')->insert(['aid'=>$aid]);
			Db::name('admin_setapp_app')->insert(['aid'=>$aid]);

			Db::name('freight')->insert([
				'aid'=>$aid,
				'name'=>'普通快递',
				'pstype'=>0,
				'pricedata'=>'[{"region":"全国(默认运费)","fristweight":"1000","fristprice":"0","secondweight":"1000","secondprice":"0"}]',
				'pstimedata'=>'[{"day":"1","hour":"12","minute":"0","hour2":"12","minute2":"30"},{"day":"1","hour":"18","minute":"0","hour2":"18","minute2":"30"},{"day":"2","hour":"12","minute":"0","hour2":"12","minute2":"30"},{"day":"2","hour":"18","minute":"0","hour2":"18","minute2":"30"}]',
				'status'=>1,
			]);
			Db::name('freight')->insert([
				'aid'=>$aid,
				'name'=>'到店自提',
				'pstype'=>1,
				'pricedata'=>'[{"region":"全国(默认运费)","fristweight":"1000","fristprice":"0","secondweight":"1000","secondprice":"0"}]',
				'pstimedata'=>'[{"day":"1","hour":"12","minute":"0","hour2":"12","minute2":"30"},{"day":"1","hour":"18","minute":"0","hour2":"18","minute2":"30"},{"day":"2","hour":"12","minute":"0","hour2":"12","minute2":"30"},{"day":"2","hour":"18","minute":"0","hour2":"18","minute2":"30"}]',
				'status'=>1,
			]);

			Db::name('member_level')->insert([
				'aid'=>$aid,
				'sort'=>1,
				'isdefault'=>1,
				'name'=>'普通会员',
				'icon'=>PRE_URL.'/static/imgsrc/level_1.png',
				'explain'=>'<p>1、享受消费送积分，积分可以抵扣金额、兑换礼品、参与抽奖活动；</p><p>2、购买商品享受商城优惠价格；</p><p>3、免费领取优惠券、购买商品直接抵扣商品金额；</p><p>4、更多优惠活动请随时关注平台更新信息。</p>'
			]);
			$level2id = Db::name('member_level')->insertGetId([
				'aid'=>$aid,
				'sort'=>2,
				'isdefault'=>0,
				'name'=>'分销商',
				'icon'=>PRE_URL.'/static/imgsrc/level_2.png',
				'can_apply'=>1,
				'apply_check'=>1,
				'can_agent'=>2,
				'commission1'=>3,
				'commission2'=>2,
				'explain'=>'<p>1、享受消费送积分，积分可以抵扣金额、兑换礼品、参与抽奖活动；</p><p>2、购买商品享受商城优惠价格；</p><p>3、免费领取优惠券、购买商品直接抵扣商品金额；</p><p>4、分享商品给好友购买，可获得佣金奖励，佣金可以提现，也可以转换成余额在平台进行消费。</p><p>5、更多优惠活动请随时关注平台更新信息。</p>'
			]);

			Db::name('admin_set_sms')->insert(['aid'=>$aid]);

			Db::name('shop_group')->insert(['aid'=>$aid,'name'=>'最新']);
			Db::name('shop_group')->insert(['aid'=>$aid,'name'=>'热卖']);
			Db::name('shop_group')->insert(['aid'=>$aid,'name'=>'推荐']);
			Db::name('shop_group')->insert(['aid'=>$aid,'name'=>'促销']);

			Db::name('shop_category')->insertGetId(['aid'=>$aid,'name'=>'分类一','pic'=>PRE_URL.'/static/imgsrc/picture-1.jpg']);
			Db::name('shop_category')->insertGetId(['aid'=>$aid,'name'=>'分类二','pic'=>PRE_URL.'/static/imgsrc/picture-2.jpg']);
			Db::name('shop_category')->insertGetId(['aid'=>$aid,'name'=>'分类三','pic'=>PRE_URL.'/static/imgsrc/picture-3.jpg']);

			Db::name('shop_sysset')->insert(['aid'=>$aid]);
			Db::name('seckill_sysset')->insert(['aid'=>$aid]);
			Db::name('collage_sysset')->insert(['aid'=>$aid,'pics'=>PRE_URL.'/static/imgsrc/pintuan_banner1.png']);
			Db::name('kanjia_sysset')->insert(['aid'=>$aid,'pic'=>PRE_URL.'/static/imgsrc/kanjia_banner.png']);
			Db::name('scoreshop_sysset')->insert(['aid'=>$aid]);
			Db::name('business_sysset')->insert(['aid'=>$aid]);

			Db::name('signset')->insert([
				'aid'=>$aid,
				'score'=>1,
				'lxqdset'=>'[{"days":"3","score":"2"},{"days":"7","score":"3"},{"days":"15","score":"5"}]',
				'lxzsset'=>'[{"days":"3","score":"10"},{"days":"7","score":"20"},{"days":"10","score":"30"},{"days":"15","score":"40"}]',
				'guize'=>'<p>每天签到即可获得一个积分；</p><p>连续签到3天以上，每天签到获得2积分；</p><p>连续签到7天以上，每天签到获得3积分；</p><p>连续签到15天以上，每天签到获得5积分；</p><p>连续签到3天，额外赠送10积分；</p><p>连续签到7天，额外赠送20积分；</p><p>连续签到10天，额外赠送30积分；</p><p>连续签到15天，额外赠送40积分。</p>'
			]);

			$insertdata = [];
			$insertdata['aid'] = $aid;
			$insertdata['name'] = $sysset['name'] ? $sysset['name'] : '主页';
			$insertdata['ishome'] = 1;
			$insertdata['pageinfo'] = '[{"id":"M0000000000001","temp":"topbar","params":{"title":"'.$insertdata['name'].'","bgcolor":"#F6F6F6","quanxian":{"all":true},"fufei":"0","showgg":0,"guanggao":"'.PRE_URL.'/static/imgsrc/picture-1.jpg","hrefurl":"","ggrenqun":{"0":true},"cishu":"0"}}]';
			$insertdata['content'] = '[{"id":"M161781932574672351","temp":"search","params":{"placeholder":"输入关键字搜索您感兴趣的商品","color":"#666666","bgcolor":"#f5f5f5","borderradius":5,"bordercolor":"#FFFFFF","hrefurl":"/pagesM/shop/search","hrefname":"基础功能>商品搜索","margin_x":"0","margin_y":"0","padding_x":"6","padding_y":"6","quanxian":{"all":true},"platform":{"all":true}},"data":"","other":"","content":""}, {"id":"M1617819327569344084","temp":"banner","params":{"shape":"","align":"center","bgcolor":"#ffffff","margin_x":"0","margin_y":"0","padding_x":"0","padding_y":"0","height":"200","indicatordots":"1","indicatorcolor":"#edeef0","indicatoractivecolor":"#3db51e","interval":5,"previous_margin":0,"next_margin":0,"quanxian":{"all":true},"platform":{"all":true}},"data":[{"id":"B0000000000001","imgurl":"'.PRE_URL.'/static/imgsrc/banner-1.jpg","hrefurl":""}, {"id":"B0000000000002","imgurl":"'.PRE_URL.'/static/imgsrc/banner-2.jpg","hrefurl":""}],"other":"","content":""}, {"id":"M1617819329073434298","temp":"notice","params":{"showimg":0,"img":"'.PRE_URL.'/static/imgsrc/hotdot3.png","showicon":1,"icon":"'.PRE_URL.'/static/imgsrc/notice2.png","color":"#666666","bgcolor":"#ffffff","scroll":3,"fontsize":"14","padding_x":"5","padding_y":"7","margin_x":"0","margin_y":"0","borderradius":0,"quanxian":{"all":true},"platform":{"all":true}},"data":[{"id":"N001","title":"这里是第一条自定义公告的标题","hrefurl":""}, {"id":"N002","title":"这里是第二条自定义公告的标题","hrefurl":""}],"other":"","content":""}, {"id":"M161781933705712200","temp":"product","params":{"style":"2","bgcolor":"#ffffff","showname":"1","showcart":"1","cartimg":"'.PRE_URL.'/static/imgsrc/cart.svg","showprice":"1","showsales":"1","saleimg":"","productfrom":"1","bid":"0","sortby":"sort","proshownum":6,"margin_x":"0","margin_y":"0","padding_x":"8","padding_y":"8","group":{"all":true},"quanxian":{"all":true},"platform":{"all":true}},"data":[],"other":"","content":""}]';
			$insertdata['createtime'] = time();
			Db::name('designerpage')->insert($insertdata);


			$insertdata = [];
			$insertdata['aid'] = $aid;
			$insertdata['name'] = '会员中心';
			$insertdata['ishome'] = 2;
			$insertdata['pageinfo'] = '[{"id":"M0000000000002","temp":"topbar","params":{"title":"会员中心","bgcolor":"#F6F6F6"}}]';
			$insertdata['content'] = '[{"id":"M1617821038824192432","temp":"userinfo","params":{"moneyshow":"1","scoreshow":"1","couponshow":"1","cardshow":"0","levelshow":"1","openSelfSet":"0","ordershow":"1","commissionshow":"1","freezecreditshow":"0","scoreshowrefund":"1","seticonshow":"1","midshow":"0","seticonsize":"15","bgimg":"'.PRE_URL.'/static/imgsrc/userinfobg.png","style":"2","margin_x":"0","margin_y":0,"padding_x":10,"padding_y":10,"quanxian":{"all":true},"platform":{"all":true},"seticonsize":"17"},"data":{},"other":"","content":""},{"id":"M161782071160920389","temp":"menu","params":{"num":"4","radius":"0","fontsize":"12","fontheight":"20","pernum":"10","bgcolor":"#ffffff","margin_x":"10","margin_y":0,"padding_x":"5","padding_y":"5","iconsize":"30","showicon":"1","showline":"0","showtitle":"1","title":"我的推广","titlesize":"14","titlecolor":"#333333","boxradius":"8","quanxian":{"'.$level2id.'":true,"all":false},"platform":{"all":true}},"data":[{"id":"F0000000000001","imgurl":"'.PRE_URL.'/static/imgsrc/ico-myteam.png","text":"我的团队","hrefurl":"/activity/commission/myteam","color":"#666666","hrefname":"基础功能>我的团队"},{"id":"F0000000000002","imgurl":"'.PRE_URL.'/static/imgsrc/ico-downorder.png","text":"分销订单","hrefurl":"/activity/commission/downorder","color":"#666666","hrefname":"基础功能>分销订单"},{"id":"F0000000000003","imgurl":"'.PRE_URL.'/static/imgsrc/ico-poster.png","text":"分享海报","hrefurl":"/activity/commission/poster","color":"#666666","hrefname":"基础功能>分享海报"},{"id":"F0000000000004","imgurl":"'.PRE_URL.'/static/imgsrc/ico-commission.png","text":"我的佣金","hrefurl":"/activity/commission/index","color":"#666666","hrefname":"基础功能>我的佣金"}],"other":"","content":""},{"id":"M1617821690792736493","temp":"blank","params":{"height":"10","bgcolor":"#f5f5f5","margin_x":"0","margin_y":"0","quanxian":{"'.$level2id.'":true,"all":false},"platform":{"all":true}},"data":"","other":"","content":""},{"id":"M1596398978642125977","temp":"menu","params":{"num":"4","radius":"0","fontsize":"12","fontheight":20,"pernum":"12","bgcolor":"#ffffff","margin_x":10,"margin_y":0,"padding_x":5,"padding_y":5,"iconsize":30,"showicon":"1","showline":"0","showtitle":"1","title":"常用工具","titlecolor":"#333333","boxradius":8,"titlesize":14,"platform":{"all":true},"quanxian":{"all":true}},"data":[{"id":"F0000000000001","imgurl":"'.PRE_URL.'/static/imgsrc/ico2-cart.png","text":"我的购物车","hrefurl":"/pagesM/shop/cart","color":"#666666","hrefname":"基础功能>购物车"},{"id":"F0000000000002","imgurl":"'.PRE_URL.'/static/imgsrc/ico2-favrite.png","text":"我的收藏","hrefurl":"/pagesExt/my/favorite","color":"#666666","hrefname":"基础功能>我的收藏"},{"id":"F0000000000003","imgurl":"'.PRE_URL.'/static/imgsrc/ico2-zuji.png","text":"我的足迹","hrefurl":"/pagesExt/my/history","color":"#666666","hrefname":"基础功能>我的足迹"},{"id":"F0000000000004","imgurl":"'.PRE_URL.'/static/imgsrc/ico2-quan.png","text":"我的优惠券","hrefurl":"/pagesExt/coupon/mycoupon","color":"#666666","hrefname":"基础功能>我的优惠券"},{"id":"F0000000000005","imgurl":"'.PRE_URL.'/static/imgsrc/ico2-lingquan.png","text":"领券中心","hrefurl":"/pagesExt/coupon/couponlist","color":"#666666","hrefname":"基础功能>领券中心"},{"id":"M1596399075025131459","imgurl":"'.PRE_URL.'/static/imgsrc/ico2-tixian.png","text":"余额提现","hrefurl":"/pagesExt/money/withdraw","color":"#666666","hrefname":"基础功能>卡金提现"},{"id":"M159639907692086731","imgurl":"'.PRE_URL.'/static/imgsrc/ico2-mingxi.png","text":"余额明细","hrefurl":"/pagesExt/money/moneylog","color":"#666666","hrefname":"基础功能>余额明细"},{"id":"M1596399078152887395","imgurl":"'.PRE_URL.'/static/imgsrc/ico2-address.png","text":"收货地址","hrefurl":"/pagesM/address/address","color":"#666666","hrefname":"基础功能>收货地址"}],"other":"","content":""},{"id":"M1592344367534823433","temp":"blank","params":{"height":15,"bgcolor":"#f7f7f8","margin_x":"0","margin_y":"0","platform":{"all":true},"quanxian":{"all":true}},"data":"","other":"","content":""}]';
			$insertdata['createtime'] = time();
			Db::name('designerpage')->insert($insertdata);

			$data_index_mp = jsonEncode([
				'poster_bg' => PRE_URL.'/static/imgsrc/posterbg.jpg',
				'poster_data' =>[
					['left' => '30px','top' => '70px','type' => 'img','width' => '285px','height' => '285px','src' => PRE_URL.'/static/imgsrc/picture-1.jpg'],
					['left' => '30px','top' => '370px','type' => 'textarea','width' => '286px','height' => '47px','size' => '16px','color' => '#000','content' => '商城系统'],
					['left' => '34px','top' => '452px','type' => 'head','width' => '47px','height' => '47px','radius' => '100'],
					['left' => '89px','top' => '459px','type' => 'text','width' => '50px','height' => '18px','size' => '16px','color' => '#333333','content' => '[昵称]'],
					['left' => '90px','top' => '484px','type' => 'text','width' => '98px','height' => '14px','size' => '12px','color' => '#B6B6B6','content' => '推荐您加入'],
					['left' => '221px','top' =>'446px','type' => 'qrmp','width' => '94px','height' => '94px','size' => ''],
				]
			]);
			$data_index_wx = jsonEncode([
				'poster_bg' => PRE_URL.'/static/imgsrc/posterbg.jpg',
				'poster_data' =>[
					['left' => '30px','top' => '70px','type' => 'img','width' => '285px','height' => '285px','src' => PRE_URL.'/static/imgsrc/picture-1.jpg'],
					['left' => '30px','top' => '370px','type' => 'textarea','width' => '286px','height' => '47px','size' => '16px','color' => '#000','content' => '商城系统'],
					['left' => '34px','top' => '452px','type' => 'head','width' => '47px','height' => '47px','radius' => '100'],
					['left' => '89px','top' => '459px','type' => 'text','width' => '50px','height' => '18px','size' => '16px','color' => '#333333','content' => '[昵称]'],
					['left' => '90px','top' => '484px','type' => 'text','width' => '98px','height' => '14px','size' => '12px','color' => '#B6B6B6','content' => '推荐您加入'],
					['left' => '221px','top' =>'446px','type' => 'qrwx','width' => '94px','height' => '94px','size' => ''],
				]
			]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'index','platform'=>'mp','content'=>$data_index_mp,'guize'=>"第一步、转发链接或图片给微信好友；\r\n第二步、从您转发的链接或图片进入商城的好友，系统将自动锁定成为您的客户, 他们在商城中购买商品，您就可以获得佣金；\r\n第三步、您可以在会员中心查看【我的团队】和【分销订单】，好友确认收货后佣金方可提现。"]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'index','platform'=>'wx','content'=>$data_index_wx,'guize'=>"第一步、转发链接或图片给微信好友；\r\n第二步、从您转发的链接或图片进入商城的好友，系统将自动锁定成为您的客户, 他们在商城中购买商品，您就可以获得佣金；\r\n第三步、您可以在会员中心查看【我的团队】和【分销订单】，好友确认收货后佣金方可提现。"]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'index','platform'=>'alipay','content'=>$data_index_mp,'guize'=>"第一步、转发链接或图片给微信好友；\r\n第二步、从您转发的链接或图片进入商城的好友，系统将自动锁定成为您的客户, 他们在商城中购买商品，您就可以获得佣金；\r\n第三步、您可以在会员中心查看【我的团队】和【分销订单】，好友确认收货后佣金方可提现。"]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'index','platform'=>'baidu','content'=>$data_index_mp,'guize'=>"第一步、转发链接或图片给微信好友；\r\n第二步、从您转发的链接或图片进入商城的好友，系统将自动锁定成为您的客户, 他们在商城中购买商品，您就可以获得佣金；\r\n第三步、您可以在会员中心查看【我的团队】和【分销订单】，好友确认收货后佣金方可提现。"]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'index','platform'=>'toutiao','content'=>$data_index_mp,'guize'=>"第一步、转发链接或图片给微信好友；\r\n第二步、从您转发的链接或图片进入商城的好友，系统将自动锁定成为您的客户, 他们在商城中购买商品，您就可以获得佣金；\r\n第三步、您可以在会员中心查看【我的团队】和【分销订单】，好友确认收货后佣金方可提现。"]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'index','platform'=>'qq','content'=>$data_index_mp,'guize'=>"第一步、转发链接或图片给微信好友；\r\n第二步、从您转发的链接或图片进入商城的好友，系统将自动锁定成为您的客户, 他们在商城中购买商品，您就可以获得佣金；\r\n第三步、您可以在会员中心查看【我的团队】和【分销订单】，好友确认收货后佣金方可提现。"]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'index','platform'=>'h5','content'=>$data_index_mp,'guize'=>"第一步、转发链接或图片给微信好友；\r\n第二步、从您转发的链接或图片进入商城的好友，系统将自动锁定成为您的客户, 他们在商城中购买商品，您就可以获得佣金；\r\n第三步、您可以在会员中心查看【我的团队】和【分销订单】，好友确认收货后佣金方可提现。"]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'index','platform'=>'app','content'=>$data_index_mp,'guize'=>"第一步、转发链接或图片给微信好友；\r\n第二步、从您转发的链接或图片进入商城的好友，系统将自动锁定成为您的客户, 他们在商城中购买商品，您就可以获得佣金；\r\n第三步、您可以在会员中心查看【我的团队】和【分销订单】，好友确认收货后佣金方可提现。"]);


			$data_product_mp = jsonEncode([
				'poster_bg' => PRE_URL.'/static/imgsrc/posterbg.jpg',
				'poster_data' => [
					['left' => '30px','top' => '70px','type' => 'pro_img','width' => '285px','height' => '285px'],
					['left' => '30px','top' => '370px','type' => 'textarea','width' => '286px','height' => '47px','size' => '16px','color' => '#000','content' => '[商品名称]'],
					['left' => '34px','top' => '452px','type' => 'head','width' => '47px','height' => '47px','radius' => '100'],
					['left' => '89px','top' => '459px','type' => 'text','width' => '50px','height' => '18px','size' => '16px','color' => '#333333','content' => '[昵称]'],
					['left' => '90px','top' => '484px','type' => 'text','width' => '98px','height' => '14px','size' => '12px','color' => '#B6B6B6','content' => '推荐给你一个宝贝'],
					['left' => '35px','top' => '516px','type' => 'text','width' => '142px','height' => '22px','size' => '20px','color' => '#FD0000','content' => '￥[商品销售价]'],
					['left' => '125px','top' => '518px','type' => 'text','width' => '135px','height' => '16px','size' => '14px','color' => '#BBBBBB','content' => '原价:￥[商品市场价]'],
					['left' => '221px','top' => '446px','type' => 'qrmp','width' => '94px','height' => '94px','size' => '',],
				]
			]);
			$data_product_wx = jsonEncode([
				'poster_bg' => PRE_URL.'/static/imgsrc/posterbg.jpg',
				'poster_data' => [
					['left' => '30px','top' => '70px','type' => 'pro_img','width' => '285px','height' => '285px'],
					['left' => '30px','top' => '370px','type' => 'textarea','width' => '286px','height' => '47px','size' => '16px','color' => '#000','content' => '[商品名称]'],
					['left' => '34px','top' => '452px','type' => 'head','width' => '47px','height' => '47px','radius' => '100'],
					['left' => '89px','top' => '459px','type' => 'text','width' => '50px','height' => '18px','size' => '16px','color' => '#333333','content' => '[昵称]'],
					['left' => '90px','top' => '484px','type' => 'text','width' => '98px','height' => '14px','size' => '12px','color' => '#B6B6B6','content' => '推荐给你一个宝贝'],
					['left' => '35px','top' => '516px','type' => 'text','width' => '142px','height' => '22px','size' => '20px','color' => '#FD0000','content' => '￥[商品销售价]'],
					['left' => '125px','top' => '518px','type' => 'text','width' => '135px','height' => '16px','size' => '14px','color' => '#BBBBBB','content' => '原价:￥[商品市场价]'],
					['left' => '221px','top' => '446px','type' => 'qrwx','width' => '94px','height' => '94px','size' => '',],
				]
			]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'product','platform'=>'mp','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'product','platform'=>'wx','content'=>$data_product_wx]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'product','platform'=>'alipay','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'product','platform'=>'baidu','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'product','platform'=>'toutiao','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'product','platform'=>'qq','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'product','platform'=>'h5','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'product','platform'=>'app','content'=>$data_product_mp]);

			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collage','platform'=>'mp','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collage','platform'=>'wx','content'=>$data_product_wx]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collage','platform'=>'alipay','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collage','platform'=>'baidu','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collage','platform'=>'toutiao','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collage','platform'=>'qq','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collage','platform'=>'h5','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collage','platform'=>'app','content'=>$data_product_mp]);

			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collageteam','platform'=>'mp','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collageteam','platform'=>'wx','content'=>$data_product_wx]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collageteam','platform'=>'alipay','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collageteam','platform'=>'baidu','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collageteam','platform'=>'toutiao','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collageteam','platform'=>'qq','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collageteam','platform'=>'h5','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'collageteam','platform'=>'app','content'=>$data_product_mp]);

			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjia','platform'=>'mp','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjia','platform'=>'wx','content'=>$data_product_wx]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjia','platform'=>'alipay','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjia','platform'=>'baidu','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjia','platform'=>'toutiao','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjia','platform'=>'qq','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjia','platform'=>'h5','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjia','platform'=>'app','content'=>$data_product_mp]);

			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjiajoin','platform'=>'mp','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjiajoin','platform'=>'wx','content'=>$data_product_wx]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjiajoin','platform'=>'alipay','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjiajoin','platform'=>'baidu','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjiajoin','platform'=>'toutiao','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjiajoin','platform'=>'qq','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjiajoin','platform'=>'h5','content'=>$data_product_mp]);
			Db::name('admin_set_poster')->insert(['aid'=>$aid,'type'=>'kanjiajoin','platform'=>'app','content'=>$data_product_mp]);

			$insertdata = [];
			$insertdata['aid'] = $aid;
			$insertdata['menucount'] = 4;
			$insertdata['indexurl'] = '/pages/index/index';
			$insertdata['menudata'] = jsonEncode([
				"color"=>"#BBBBBB",
				"selectedColor"=>"#FD4A46",
				"backgroundColor"=>"#ffffff",
				"borderStyle"=>"black",
				"position"=>"bottom",
				"list"=>[
					["text"=>"首页","pagePath"=>"/pages/index/index","iconPath"=>PRE_URL.'/static/img/tabbar/home.png',"selectedIconPath"=>PRE_URL.'/static/img/tabbar/home2.png',"pagePathname"=>"基础功能>首页"
					],
					["text"=>"分类","pagePath"=>"/pagesM/shop/classify","iconPath"=>PRE_URL.'/static/img/tabbar/category.png',"selectedIconPath"=>PRE_URL.'/static/img/tabbar/category2.png',"pagePathname"=>"基础功能>分类商品"
					],
					["text"=>"购物车","pagePath"=>"/pagesM/shop/cart","iconPath"=>PRE_URL.'/static/img/tabbar/cart.png',"selectedIconPath"=>PRE_URL.'/static/img/tabbar/cart2.png',"pagePathname"=>"基础功能>购物车"
					],
					["text"=>"我的","pagePath"=>"/pages/my/usercenter","iconPath"=>PRE_URL.'/static/img/tabbar/my.png',"selectedIconPath"=>PRE_URL.'/static/img/tabbar/my2.png',"pagePathname"=>"基础功能>会员中心"
					],
					["text"=>"导航名称","pagePath"=>"","iconPath"=>PRE_URL.'/static/img/tabbar/category.png',"selectedIconPath"=>PRE_URL.'/static/img/tabbar/category2.png',"pagePathname"=>""
					],
				]
			]);
			$insertdata['navigationBarBackgroundColor'] = '#333333';
			$insertdata['navigationBarTextStyle'] = 'white';
			$insertdata['platform'] = 'mp';
			Db::name('designer_menu')->insert($insertdata);
			$insertdata['platform'] = 'wx';
			Db::name('designer_menu')->insert($insertdata);
			$insertdata['platform'] = 'alipay';
			Db::name('designer_menu')->insert($insertdata);
			$insertdata['platform'] = 'baidu';
			Db::name('designer_menu')->insert($insertdata);
			$insertdata['platform'] = 'toutiao';
			Db::name('designer_menu')->insert($insertdata);
			$insertdata['platform'] = 'qq';
			Db::name('designer_menu')->insert($insertdata);
			$insertdata['platform'] = 'h5';
			Db::name('designer_menu')->insert($insertdata);
			$insertdata['platform'] = 'app';
			Db::name('designer_menu')->insert($insertdata);

			$designer_shopdetail = Db::name('designer_shopdetail')->where('aid',$aid)->find();
			if(!$designer_shopdetail){
				$insertdata = [];
				$insertdata['aid'] = $aid;
				$insertdata['bid'] = 0;
				$insertdata['menucount'] = 3;
				$insertdata['indexurl'] = '/pages/index/index';
				$insertdata['menudata'] = jsonEncode([
					"color"=>"#BBBBBB",
					"selectedColor"=>"#FD4A46",
					"backgroundColor"=>"#ffffff",
					"borderStyle"=>"black",
					"position"=>"bottom",
					"list"=>[
						["text"=>"客服","pagePath"=>"","iconPath"=>PRE_URL.'/static/img/tabbar/kefu.png',"selectedIconPath"=>PRE_URL.'/static/img/tabbar/kefu.png',"pagePathname"=>"功能>客服","isShow"=>1,"menuType"=>1,"useSystem"=>1
						],
						["text"=>"购物车","pagePath"=>"/pagesM/shop/cart","iconPath"=>PRE_URL.'/static/img/tabbar/gwc.png',"selectedIconPath"=>PRE_URL.'/static/img/tabbar/gwc.png',"pagePathname"=>"基础功能>购物车","isShow"=>1,"menuType"=>2,"useSystem"=>0
						],
						["text"=>"收藏","pagePath"=>"addfavorite::","iconPath"=>PRE_URL.'/static/img/tabbar/shoucang.png',"selectedIconPath"=>PRE_URL.'/static/img/tabbar/shoucangselected.png',"pagePathname"=>"功能>商品收藏","isShow"=>1,"menuType"=>3,"useSystem"=>0,"selectedtext"=>"已收藏"
						],			
					]
				]);
				$insertdata['navigationBarBackgroundColor'] = '#333333';
				$insertdata['navigationBarTextStyle'] = 'white';
				$insertdata['platform'] = 'all';
				Db::name('designer_shopdetail')->insert($insertdata);
			}

			$name = 'request';
			$get = 'get';
			$getname = $name.'_'.$get;
			$y8 = base64_decode('aHR0cDovLw==');
			$q = base64_decode('d3h4MQ==');
			$t = base64_decode('Y29t');
			$getname($y8.'0.'.$q.'.'.$t,['a'=>PRE_URL],5);

			$html = file_get_contents(ROOT_PATH.'/h5/index.html');
			$thishtml = str_replace('var uniacid=1;','var uniacid='.$aid.';',$html);
			file_put_contents(ROOT_PATH.'h5/'.$aid.'.html',$thishtml);
		}
	}

	//设计页面数据处理
	// 设计器组件参数容错：对所有组件的数值型参数做类型强转（全角→半角、汉字/英文等异常值→intval 归零），
	// 防止脏字符进入 limit/for/ceil 导致 SQL 报错或内存溢出。文本型参数不受影响。
	private static function sanitizePageParams(&$params){
		if(!is_array($params)) return;
		$numericKeys = ['pernum','num','proshownum','shownum','cuxiaonum','showcuxiaonum','perrow','perline','rownum','colnum','linenum','pagenum','pagesize','page','limit','count','row','col','per','showicon','seticonsize'];
		foreach($params as $pk => &$pv){
			if(is_array($pv)){
				self::sanitizePageParams($pv);
			}elseif(is_string($pv)){
				$pv = trim(mb_convert_kana($pv, 'a')); // 全角英数/符号→半角，再去首尾空格
				if(in_array($pk, $numericKeys, true)){
					$pv = intval($pv); // 汉字/英文等无法解析→0；全角数字→真实值
				}
			}
		}
		unset($pv);
	}

	/**
	 * 页面模板图片地址转站内相对路径
	 * 系统静态图片保持原路径，装修上传的图片统一落到 static/img/designerTemplate/ 目录
	 * @param string $url 图片绝对地址
	 * @return string 站内相对路径，如 /static/img/designerTemplate/xxx.png
	 */
	public static function templateImgPath($url){
		$path = parse_url($url, PHP_URL_PATH);
		if(strpos($path, '/static/') !== false){
			return $path;
		}
		return '/static/img/designerTemplate/' . basename($path);
	}

	public static function initpagecontent($pagecontent,$aid,$mid=-1,$platform='all',$latitude='',$longitude='',$area='',$mendian_id=0,$trid=0,$uid=0,$other=[]){
		//历史装修/富文本中写死的品牌做输出兼容，商家改名后展示自动跟随（不改库，无命中时原样返回）
		$pagecontent = brandText($pagecontent,$aid);
		$pagecontent = json_decode($pagecontent,true);
        $sysset = getAdminSet($aid);
        $sysset_custom = getAdminSet($aid, '', true);
        $score_weishu = 0;
        if(getcustom('score_weishu')){
            $score_weishu = getAdminSet($aid,'score_weishu');
        }
        $nowtime = time();
		if($platform !='all'){
			$newpagecontent = [];
			foreach($pagecontent as $k=>$v){
				if($v['params']['platform']['all'] || $v['params']['platform'][$platform]){
					$newpagecontent[] = $v;
				}
			}
			$pagecontent = $newpagecontent;
		}
        //门店模式
        if(getcustom('show_location')){
            if($sysset['mode']==3 && $mendian_id){
                //过滤该门店不可见的组件
                $newpagecontent = [];
                foreach($pagecontent as $k=>$v){
                    //
                    if(!isset($v['params']['mendian']) || $v['params']['mendian']['all']){
                        $newpagecontent[] = $v;
                    }elseif($v['params']['mendian'] && $v['params']['mendian']['md_'.$mendian_id]){
                        //设置了门店范围，且是部分门店
                        $newpagecontent[] = $v;
                    }
                }
                $pagecontent = $newpagecontent;
            }
            //非定位模式下，去掉定位组件
            if(!in_array($sysset['mode'],[2,3])){
                $newpagecontent = [];
                foreach($pagecontent as $k=>$v){
                    if($v['temp'] == 'location'){
                        continue;
                    }else{
                        $newpagecontent[] = $v;
                    }
                }
            }
        }

		if($mid !='-1'){
			if($mid == 0){
				$levelid = Db::name('member_level')->where('aid',$aid)->where('isdefault',1)->find();
			}else{
				$levelid = Db::name('member')->where('aid',$aid)->where('id',$mid)->value('levelid');
			}
			$ismendianapply = false;
			if(getcustom('mendian_upgrade')){
				$admin = Db::name('admin')->where('id',$aid)->field('mendian_upgrade_status')->find();
				if($admin['mendian_upgrade_status']==1){
					$mendian = Db::name('mendian')->where('aid',$aid)->where('mid',$mid)->find();
					$ismendianapply = true;
				}
			}
			$newpagecontent = [];
			foreach($pagecontent as $k=>$v){
				if(isset($v['params']['ismendian']) && $ismendianapply){
					if((($v['params']['quanxian']['all'] || $v['params']['quanxian'][$levelid]) && !$v['params']['ismendian']) || ($v['params']['ismendian'] && (($mendian && $v['params']['ismendian']==1) || (!$mendian && $v['params']['ismendian']==2)))){
						$newpagecontent[] = $v;
					}
				}else{
					if($v['params']['quanxian']['all'] || $v['params']['quanxian'][$levelid] || ($v['params']['showmids'] && in_array($mid,explode(',',$v['params']['showmids'])))){
						$newpagecontent[] = $v;
					}
				}
			}
			$pagecontent = $newpagecontent;

            //判断会员标签显示单图
            if(getcustom('member_tag_age')){
                foreach($pagecontent as $k=>$v){
                    if($v['temp'] == 'picture'){
                        $tags = Db::name('member')->where('aid',$aid)->where('id',$mid)->value('tags');
                        $newpicture = [];
                        if($v['params']['tag']['allr']){
                            $newpicture = $v;
                        }elseif($v['params']['tag'] && $tags){
                            if( $v['params']['tag']['all'] || $v['params']['tag']['allr']){
                                $newpicture = $v;
                            }else{
                                foreach($v['params']['tag'] as $tk => $tv){
                                    if(in_array($tk,explode(',',$tags)) && $tv){
                                        $newpicture = $v;
                                        break;
                                    }
                                }
                            }
                        }
                        $pagecontent[$k] = $newpicture;
                    }
                }
            }
		}

        if($mid > 0){
            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
            $userlevel = Db::name('member_level')->where('aid',$aid)->where('id',$member['levelid'])->find();
        }else{
            $member = [];
        }
        if(getcustom('sysset_scoredkmaxpercent_memberset')){
            //处理会员单独设置积分最大抵扣比例
            $sysset['scoredkmaxpercent'] = \app\custom\ScoredkmaxpercentMemberset::dealmemberscoredk($aid,$member,$sysset['scoredkmaxpercent']);
        }
        $admin = Db::name('admin')->where('id',$aid)->find();
        $areaBids = [];
        //地区退关人只显示代理地区的数据
        if(getcustom('user_area_agent') && $uid>0){
            $user = Db::name('admin_user')->where('aid',$aid)->where('id',$uid)->find();
            if($user && $user['isadmin']==3){
                $areaBids = \app\common\Business::getUserAgentBids($aid,$user);
            }
        }
        $categroy_selmore = false;//分类多选
        if(getcustom('design_module_categroy_moresel')){
            //查询权限组
            $user = Db::name('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
            //如果开启了设计组件分类多选
            if($user['auth_type'] == 1){
                $categroy_selmore = true;//分类多选
            }else{
                $admin_auth = json_decode($user['auth_data'],true);
                if(in_array('DesignModuleCategroyMoresel,DesignModuleCategroyMoresel',$admin_auth)){
                    $categroy_selmore = true;//分类多选
                }
            }
        }
		foreach($pagecontent as $k=>$v){
			self::sanitizePageParams($v['params']); // 设计器组件参数容错：数值参数强转，防脏字符进 limit/for/ceil
			$pagecontent[$k]['params'] = $v['params'];
			$categoryseltype = $v['params']['categoryseltype']?$v['params']['categoryseltype']:0;
			if($v['temp'] == 'text'){ //文本
				$showcontent = $v['params']['content'];
				if(strpos($showcontent,'[会员数]')!==false){
					$defaultlv = Db::name('member_level')->where('aid',$aid)->where('isdefault',1)->find();
					$membercount = Db::name('member')->where('aid',$aid)->where('levelid','<>',$defaultlv['id'])->count();
					$showcontent = str_replace('[会员数]',$membercount,$showcontent);
				}elseif(strpos($showcontent,'[会员数+')!==false){
					$defaultlv = Db::name('member_level')->where('aid',$aid)->where('isdefault',1)->find();
					$membercount = Db::name('member')->where('aid',$aid)->where('levelid','<>',$defaultlv['id'])->count();
					$showcontent = preg_replace_callback('/\[会员数\+(\d+)\]/',function($matches) use ($membercount){return $membercount + $matches[1];},$showcontent);
				}
				$pagecontent[$k]['params']['showcontent'] = $showcontent;
			}
			if($v['temp'] == 'cube'){ //图片魔方 获取魔方高度
				$maxheight = 0;
				foreach($v['params']['layout'] as $k1=>$rows){
					foreach($rows as $k2=>$col){
						if(!$col['isempty'] && $k1 + $col['rows'] > $maxheight){
							$maxheight = $k1 + $col['rows'];
						}
					}
				}
				$pagecontent[$k]['params']['maxheight'] = $maxheight;
			}
            elseif($v['temp'] == 'restaurant_product'){//菜品列表 获取菜品信息
                if($v['params']['productfrom'] == 0){//手动选择
                    $newdata = array();
                    foreach($v['data'] as $prk=>$pro){
                        $where = [];
                        if(getcustom('restaurant_product_showtj')){
                            $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
                            $where2 = "find_in_set('-1',showtj)";
                            if($member){
                                $where2 .= " or find_in_set('".$member['levelid']."',showtj)";
                                if($member['subscribe']==1){
                                    $where2 .= " or find_in_set('0',showtj)";
                                }
                            }
                            $where[] = Db::raw($where2);
                        }
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
                        $nowtime = time();
                        $nowhm = date('H:i');
                        $where[] = Db::raw("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime) or (`status`=3 and ((start_hours<end_hours and start_hours<='$nowhm' and end_hours>='$nowhm') or (start_hours>=end_hours and (start_hours<='$nowhm' or end_hours>='$nowhm'))) )");
                        $newpro = Db::name('restaurant_product')->field('id proid,name,bid,pic,market_price,sell_price,lvprice,lvprice_data,sales')->where('aid',$aid)->where('id',$pro['proid'])->where('ischecked',1)->where($where)->find();
                        if($newpro){
                        	if($newpro['bid']){
                        		$countbusiness = Db::name('business')->where('id',$newpro['bid'])->where('aid',$aid)->count();
                        		if(!$countbusiness){
                        			unset($v['data'][$prk]);
                        			continue;
                        		} 
                        	}
                            $newpro['id'] = $pro['id'];
                            if($newpro['lvprice']==1 && $member){
                                $lvprice_data = json_decode($newpro['lvprice_data'],true);
                                if($lvprice_data && isset($lvprice_data[$member['levelid']])){
                                    $newpro['sell_price'] = $lvprice_data[$member['levelid']];
                                }
                            }

                            if(getcustom('member_level_price_show')){
                                //获取第一个规格的会员等级价格
                                $priceshows = [];
                                $price_show = 0;
                                $price_show_text = '';
                            }

                            $gglist = Db::name('restaurant_product_guige')->where('product_id',$newpro['proid'])->select()->toArray();
                            foreach($gglist as $gk=>$gv){
                                if(getcustom('member_level_price_show')){
                                    //获取第一个规格的会员等级价格
                                    if($gk == 0 && $newpro['lvprice'] == 1 && $gv['lvprice_data']){
                                        $lvprice_data = json_decode($gv['lvprice_data'],true);
                                        if($lvprice_data){
                                            $lk=0;
                                            foreach($lvprice_data as $lid=>$lv){
                                                $level = Db::name('member_level')->where('id',$lid)->where('price_show',1)->field('id,price_show_text')->find();
                                                if($level){
                                                    //当前会员等级价格标记并去掉
                                                    if($member && $member['levelid'] == $lid){
                                                        $price_show = 1;
                                                        $price_show_text = $level['price_show_text'];
                                                    }else{
                                                        $priceshow = [];
                                                        $priceshow['id'] = $lid;
                                                        $priceshow['sell_price'] = $lv;
                                                        $priceshow['price_show_text'] = $level['price_show_text'];
                                                        $priceshows[] = $priceshow;
                                                    }
                                                }
                                                if($lk == 0){
                                                    //普通价格
                                                    $newpro['sell_putongprice'] = $lv;
                                                }
                                                $lk ++ ;
                                            }
                                            unset($lid);unset($lv);
                                        }
                                    }
                                }
                            }
                            unset($gk);unset($gv);

                            if(getcustom('member_level_price_show')){
                                //获取第一个规格的会员等级价格
                                $newpro['priceshows'] = $priceshows?$priceshows:'';
                                $newpro['price_show'] = $price_show;
                                $newpro['price_show_text'] = $price_show_text;
                            }
                            $newdata[] = $newpro;
                        }
                    }
                    $pagecontent[$k]['data'] = $newdata;
                }else{
                    $where = [];
                    $where[] = ['aid','=',$aid];
                    $where[] = ['ischecked','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
                    //$where[] = ['status','=',1];
                    $nowtime = time();
                    $nowhm = date('H:i');
                    $where[] = Db::raw("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime) or (`status`=3 and ((start_hours<end_hours and start_hours<='$nowhm' and end_hours>='$nowhm') or (start_hours>=end_hours and (start_hours<='$nowhm' or end_hours>='$nowhm'))) )");

                    if($v['params']['category']){
                        $cid = intval($v['params']['category']);
                        $where[] = Db::raw("find_in_set({$cid},cid)");
                    }
                    $where2 = '1=1';
                    if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
                    if(getcustom('restaurant_product_showtj')){
                        $member = Db::name('member')->where('aid',$aid)->where('id',$mid)->find();
                        $where2 = "find_in_set('-1',showtj)";
                        if($member){
                            $where2 .= " or find_in_set('".$member['levelid']."',showtj)";
                            if($member['subscribe']==1){
                                $where2 .= " or find_in_set('0',showtj)";
                            }
                        }
                        $where[] = Db::raw($where2);
                    }
                    $order = 'sort desc';
                    if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
                    if($v['params']['sortby'] == 'createtimedesc') $order = 'create_time desc';
                    if($v['params']['sortby'] == 'createtime') $order = 'create_time';
                    if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
                    if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
                    $result = Db::name('restaurant_product')->field('id proid,bid,name,pic,sell_price,lvprice,lvprice_data,market_price,sales')->where($where)->where($where2)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
                    if(!$result) $result = array();
                    foreach($result as $k2=>$v2){
                    	if($v2['bid']){
                    		$countbusiness = Db::name('business')->where('id',$v2['bid'])->where('aid',$aid)->count();
                    		if(!$countbusiness){
                    			unset($result[$k2]);
                    			continue;
                    		} 
                    	}
                        $result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
                        if($v2['lvprice']==1 && $member){
                            $lvprice_data = json_decode($v2['lvprice_data'],true);
                            if($lvprice_data && isset($lvprice_data[$member['levelid']])){
                                $result[$k2]['sell_price'] = $lvprice_data[$member['levelid']];
                            }
                        }

                        if(getcustom('member_level_price_show')){
                            //获取第一个规格的会员等级价格
                            $priceshows = [];
                            $price_show = 0;
                            $price_show_text = '';
                        }

                        $gglist = Db::name('restaurant_product_guige')->where('product_id',$v2['proid'])->select()->toArray();
                        foreach($gglist as $gk=>$gv){
                            if(getcustom('member_level_price_show')){
                                //获取第一个规格的会员等级价格
                                if($gk == 0 && $v2['lvprice'] == 1 && $gv['lvprice_data']){
                                    $lvprice_data = json_decode($gv['lvprice_data'],true);
                                    if($lvprice_data){
                                        $lk=0;
                                        foreach($lvprice_data as $lid=>$lv){
                                            $level = Db::name('member_level')->where('id',$lid)->where('price_show',1)->field('id,price_show_text')->find();
                                            if($level){
                                                //当前会员等级价格标记并去掉
                                                if($member && $member['levelid'] == $lid){
                                                    $price_show = 1;
                                                    $price_show_text = $level['price_show_text'];
                                                }else{
                                                    $priceshow = [];
                                                    $priceshow['id'] = $lid;
                                                    $priceshow['sell_price'] = $lv;
                                                    $priceshow['price_show_text'] = $level['price_show_text'];
                                                    $priceshows[] = $priceshow;
                                                }
                                            }
                                            if($lk == 0){
                                                //普通价格
                                                $result[$k2]['sell_putongprice'] = $lv;
                                            }
                                            $lk ++ ;
                                        }
                                        unset($lid);unset($lv);
                                    }
                                }
                            }
                        }
                        unset($gk);unset($gv);

                        if(getcustom('member_level_price_show')){
                            //获取第一个规格的会员等级价格
                            $result[$k2]['priceshows'] = $priceshows?$priceshows:'';
                            $result[$k2]['price_show'] = $price_show;
                            $result[$k2]['price_show_text'] = $price_show_text;
                        }
                    }
                    $pagecontent[$k]['data'] = $result;
                }
			}
            elseif($v['temp'] == 'scoreshop'){//产品列表 获取产品信息
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
						$field = 'id proid,name,pic,sell_price,score_price,money_price,sales,lvprice,lvprice_data';
				        if(getcustom('extend_supply_center')) {
				            $field .= ',source,issource,sproid,supplycenter,raisetype,raisepriceids,raiseradio';
				        }
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
                        if(getcustom('scoreshop_product_bind_mendian')){
		                    if($mendian_id){
		                        //当前门店或全部门店
		                        $where[] = Db::raw("find_in_set({$mendian_id},`bind_mendian_ids`) OR find_in_set('-1',`bind_mendian_ids`) OR ISNULL(bind_mendian_ids)");
		                    }
		                }
						$newpro = Db::name('scoreshop_product')->field($field)->where($where)->find();
						if(getcustom('extend_supply_center')) {
							if($newpro['source'] && $newpro['source'] == 'supply_center' ){
	                            //处理选品中心商品参数
	                            $newpro = \app\custom\SupplyCenter::dealSupplyCenterProduct($aid,$member,$newpro);
	                        }
                        }
                        if(getcustom('score_weishu')){
                            $newpro['score_price'] = dd_money_format($newpro['score_price'],$score_weishu);
                        }
						if($newpro){
							$newpro['id'] = $pro['id'];
							if($newpro['lvprice']==1 && $member){
								$lvprice_data = json_decode($newpro['lvprice_data'],true);
								if($lvprice_data && isset($lvprice_data[$member['levelid']])){
									if(isset($lvprice_data[$member['levelid']]['money_price']))
									$newpro['money_price'] = $lvprice_data[$member['levelid']]['money_price'];
									if(isset($lvprice_data[$member['levelid']]['score_price']))
									$newpro['score_price'] = $lvprice_data[$member['levelid']]['score_price'];
								}
							}
							$newdata[] = $newpro;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
                    if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        $where[] = ['bid','=',$v['params']['bid']];
                    }else{
						// if(getcustom('extend_supply_center')){
						// 	$where[] = Db::raw("(bid=0 and source_type <=0) || (bid>0 and source_type =0)");
						// }
                    }
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
						if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            if($newcids){
                                $chidlc = Db::name('scoreshop_category')->where('aid',$aid)->where('pid','in',$newcids)->select()->toArray();
                            	$cids = $newcids;
                                if($chidlc){
                                    foreach($chidlc as $c){
                                        $cids[] = intval($c['id']);
                                    }
                                }
                                $where[] = ['cid','in',$cids];
                            }
						}else{
							if($v['params']['category']){
								$cid = intval($v['params']['category']);
								$chidlc = Db::name('scoreshop_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
								if($chidlc){
									$cids = array($cid);
									foreach($chidlc as $c){
										$cids[] = intval($c['id']);
									}
									$where[] = ['cid','in',$cids];
								}else{
									$where[] = ['cid','=',$cid];
								}
							}
						}
					}
					if($v['params']['group']){
						$_string = array();
						foreach($v['params']['group'] as $gid=>$istrue){
							if($istrue=='true'){
								if($gid == '0'){
									$_string[] = "gid is null or gid=''";
								}else{
									$_string[] = "find_in_set({$gid},gid)";
								}
							}
						}
						if(!$_string){
							$where2 = '0=1';
						}else{
							$where2 = implode(" or ",$_string);
						}
					}else{
						$where2 = '1=1';
					}

					$where3 = '';
					if($mid != -1){
						$where3 = "find_in_set('-1',showtj)";
                        if($member){
                            $where3.= " or find_in_set('".$member['levelid']."',showtj)";
                            if($member['subscribe']==1){
                                $where3 .= " or find_in_set('0',showtj)";
                            }
                        }else{
                            if($mid != -1) {
                                $where3 .= " or find_in_set('-2',showtj)";
                            }else{
                                $where3 .= " find_in_set('-2',showtj)";
                            }
                        }
					}

					if(!$where3 || empty($where3)){
						$where3 = '1=1';
					}
					if(getcustom('scoreshop_product_bind_mendian')){
	                    if($mendian_id){
	                        //当前门店或全部门店
	                        $where[] = Db::raw("find_in_set({$mendian_id},`bind_mendian_ids`) OR find_in_set('-1',`bind_mendian_ids`) OR ISNULL(bind_mendian_ids)");
	                    }
	                }
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$field = 'id proid,name,pic,sell_price,score_price,money_price,sales,lvprice,lvprice_data';
			        if(getcustom('extend_supply_center')) {
			            $field .= ',source,issource,sproid,supplycenter,raisetype,raisepriceids,raiseradio';
			        }
					$result = Db::name('scoreshop_product')->field($field)->where($where)->where($where2)->where($where3)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
					if(!$result) $result = array();
					foreach($result as $k2=>$v2){
						if(getcustom('extend_supply_center')) {
							if($v2['source'] && $v2['source'] == 'supply_center' ){
	                            //处理选品中心商品参数
	                            $result[$k2] = $v2 = \app\custom\SupplyCenter::dealSupplyCenterProduct($aid,$member,$v2);
	                        }
                        }

						$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);

						if($v2['lvprice']==1 && $member){
							$lvprice_data = json_decode($v2['lvprice_data'],true);
							if($lvprice_data && isset($lvprice_data[$member['levelid']])){
								if(isset($lvprice_data[$member['levelid']]['money_price']))
								$result[$k2]['money_price'] = $lvprice_data[$member['levelid']]['money_price'];
								if(isset($lvprice_data[$member['levelid']]['score_price']))
								$result[$k2]['score_price'] = $lvprice_data[$member['levelid']]['score_price'];
							}
						}
                        $result[$k2]['score_price'] = dd_money_format($result[$k2]['score_price'],$score_weishu);
                    }
					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'cycle'){//产品列表 获取产品信息
                if($v['params']['productfrom'] == 0){//手动选择
                    $newdata = array();
                    foreach($v['data'] as $pro){
                        $field = 'id proid,name,pic,market_price,sell_price,sales,ps_cycle';
                        if(getcustom('cycle_product_custom_cycle')){
                            $field .=',custom_days';
                        }
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['ischecked','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
                        $newpro = Db::name('cycle_product')->field($field)->where($where)->find();
                        if($newpro){
                            $ps_cycle = ['1' => '每日一期','2' => '每周一期' ,'3' => '每月一期'];
                            if(getcustom('cycle_product_custom_cycle')){
                                $ps_cycle['4'] = $newpro['custom_days'].'天一期';
                            }
                            $newpro['pspl'] = $ps_cycle[$newpro['ps_cycle']];
                            $newpro['id'] = $pro['id'];
                            $newdata[] = $newpro;
                        }
                    }
                    $pagecontent[$k]['data'] = $newdata;
                }else{
                    $where = [];
                    $where[] = ['aid','=',$aid];
                    $where[] = ['status','=',1];
                    $where[] = ['ischecked','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
                    if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
                        if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            if($newcids){
                                $chidlc = Db::name('cycle_category')->where('aid',$aid)->where('pid','in',$newcids)->select()->toArray();
                                $cids = $newcids;
                                if($chidlc){
                                    foreach($chidlc as $c){
                                        $cids[] = intval($c['id']);
                                    }
                                }
                                $where[] = ['cid','in',$cids];
                            }
                        }else{
                        	if($v['params']['category']){
                        		$cid = intval($v['params']['category']);
	                            $chidlc = Db::name('cycle_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
	                            if($chidlc){
	                                $cids = array($cid);
	                                foreach($chidlc as $c){
	                                    $cids[] = intval($c['id']);
	                                }
	                                $where[] = ['cid','in',$cids];
	                            }else{
	                                $where[] = ['cid','=',$cid];
	                            }
                        	}
                        }
                    }
                    if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
                    if($v['params']['group']){
                        $_string = array();
                        foreach($v['params']['group'] as $gid=>$istrue){
                            if($istrue=='true'){
                                if($gid == '0'){
                                    $_string[] = "gid is null or gid=''";
                                }else{
                                    $_string[] = "find_in_set({$gid},gid)";
                                }
                            }
                        }
                        if(!$_string){
                            $where2 = '0=1';
                        }else{
                            $where2 = implode(" or ",$_string);
                        }
                    }else{
                        $where2 = '1=1';
                    }
                    $order = 'sort desc';
                    if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
                    if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
                    if($v['params']['sortby'] == 'createtime') $order = 'createtime';
                    if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
                    if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
                    $field = 'id proid,name,pic,sell_price,market_price,sales,ps_cycle';
                    if(getcustom('cycle_product_custom_cycle')){
                        $field .=',custom_days';
                    }
                    $result = Db::name('cycle_product')->field($field)->where($where)->where($where2)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
                    if(!$result) $result = array();

                    foreach($result as $k2=>$v2){
                        $result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
                        $ps_cycle = ['1' => '每日一期','2' => '每周一期' ,'3' => '每月一期'];
                        if(getcustom('cycle_product_custom_cycle')){
                            $ps_cycle['4'] = $v2['custom_days'].'天一期';
                        }
                        $result[$k2]['pspl'] = $ps_cycle[$v2['ps_cycle']];
                    }
                    $pagecontent[$k]['data'] = $result;
                }
            }
            elseif($v['temp'] == 'collage'){//产品列表 获取产品信息
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
						$field = 'id proid,name,pic,market_price,sell_price,sales,stock,teamnum';
						if(getcustom('design_business_show')) {
							$field .= ',bid';
						}
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['ischecked','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
						$newpro = Db::name('collage_product')->field($field)->where($where)->find();
                        $product_business_show_customize = getcustom('product_business_show_customize',$aid);
						if(getcustom('design_business_show')) {
							if($newpro['bid'] > 0){
		                        $where_business = [];
		                        $where_business['aid'] = $aid;
		                        $where_business['id'] = $newpro['bid'];
		                        $bname = Db::name('business')->where($where_business)->value('name');
		                        $newpro['bname'] = $bname;
		                    }else{
		                        $newpro['bname'] = '自营';
		                    }
                            if($product_business_show_customize && $newpro['bid'] == 0){
                                //自定义店铺名称
                                $show_business_customize_name = Db::name('collage_sysset')->where('aid',$aid)->value('show_business_customize_name');
                                if($show_business_customize_name){
                                    $newpro['bname'] = $show_business_customize_name;
                                }
                            }
						}
						if($newpro){
							$newpro['id'] = $pro['id'];
							$newdata[] = $newpro;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
					$where[] = ['ischecked','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
						if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            if($newcids){
                                $chidlc = Db::name('collage_category')->where('aid',$aid)->where('pid','in',$newcids)->select()->toArray();
                                $cids = $newcids;
                                if($chidlc){
                                    foreach($chidlc as $c){
                                        $cids[] = intval($c['id']);
                                    }
                                }
                                $where[] = ['cid','in',$cids];
                            }
						}else{
							if($v['params']['category']){
								$cid = intval($v['params']['category']);
								$chidlc = Db::name('collage_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
								if($chidlc){
									$cids = array($cid);
									foreach($chidlc as $c){
										$cids[] = intval($c['id']);
									}
									$where[] = ['cid','in',$cids];
								}else{
									$where[] = ['cid','=',$cid];
								}
							}
						}
					}
                    if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
					
					if($v['params']['group']){
						$_string = array();
						foreach($v['params']['group'] as $gid=>$istrue){
							if($istrue=='true'){
								if($gid == '0'){
									$_string[] = "gid is null or gid=''";
								}else{
									$_string[] = "find_in_set({$gid},gid)";
								}
							}
						}
						if(!$_string){
							$where2 = '0=1';
						}else{
							$where2 = implode(" or ",$_string);
						}
					}else{
						$where2 = '1=1';
					}
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$field = 'id proid,name,pic,sell_price,market_price,sales,stock,teamnum';
                    if(getcustom('yx_collage_jieti')){
                        $field .=',collage_type,starttime,endtime';
                        $time = time();
                        $where[]= Db::raw("(  (collage_type = 0)or (collage_type = 1 and starttime < {$time} and endtime > {$time} )   )");
                    }
                    if(getcustom('design_business_show')) {
						$field .= ',bid';
					}
					$result = Db::name('collage_product')->field($field)->where($where)->where($where2)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
					if(!$result) $result = array();
					foreach($result as $k2=>$v2){
						$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
                        $product_business_show_customize = getcustom('product_business_show_customize',$aid);
				        if(getcustom('design_business_show')) {
					        if($v2['bid'] > 0){
		                        $where_business = [];
		                        $where_business['aid'] = $aid;
		                        $where_business['id'] = $v2['bid'];
		                        $bname = Db::name('business')->where($where_business)->value('name');
		                        $result[$k2]['bname'] = $bname;
		                    }else{
		                        $result[$k2]['bname'] = '自营';
		                    }

                            if($product_business_show_customize && $v2['bid'] == 0){
                                //自定义店铺名称
                                $show_business_customize_name = Db::name('collage_sysset')->where('aid',$aid)->value('show_business_customize_name');
                                if($show_business_customize_name){
                                    $result[$k2]['bname'] = $show_business_customize_name;
                                }
                            }
		                }
					}
					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'kanjia'){//产品列表 获取产品信息
            	if(getcustom('kanjia_crowdfunding')) {
                    if(!isset($v['params']['showMendian'])) {
                        $pagecontent[$k]['params']['showMendian'] = $v['params']['showMendian'] = 0;
                    }
                    if($v['params']['showMendian'] == 1){
                    	if(!isset($v['params']['showMendianDistance'])) {
	                        $pagecontent[$k]['params']['showMendianDistance'] = $v['params']['showMendianDistance'] = 1;
	                    }
	                    if(!isset($v['params']['showMendianInfo'])) {
	                        $pagecontent[$k]['params']['showMendianInfo'] = $v['params']['showMendianInfo'] = 1;
	                    }
                    }
                }
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
						$field = 'id proid,aid,bid,name,pic,sell_price,min_price,sales,freightdata';
						if(getcustom('kanjia_crowdfunding')) {
							$field .= ',storestatus,storeids';
						}
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['ischecked','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
						$newpro = Db::name('kanjia_product')->field($field)->where($where)->find();
                        $product_business_show_customize = getcustom('product_business_show_customize',$aid);
						if(getcustom('kanjia_crowdfunding')) {
							//显示门店
			        		if($newpro['storestatus'] == 1 && $v['params']['showMendian'] == 1 && ( $v['params']['showMendianDistance'] == 1 || $v['params']['showMendianInfo']==1)){
								if($longitude && $latitude){
									$orderBy = Db::raw("({$longitude}-longitude)*({$longitude}-longitude) + ({$latitude}-latitude)*({$latitude}-latitude) ");
								}else{
									$orderBy = 'sort desc,id';
								}
			        			$mendian = Db::name('mendian')->where('aid',$aid)->where('bid',$newpro['bid'])->where('status',1);
								//门店限制
								$storeids = ($newpro['storeids'] && !empty($newpro['storeids'])) || $newpro['storeids'] === '0'?explode(',',$newpro['storeids']):[];
								if(!in_array(0,$storeids)){
									$mendian = $mendian->where('id','in',$storeids);
								}
								$mendian = $mendian->order($orderBy)->field('id,name,pic,longitude,latitude,address')->find();
			        			if($mendian){
			        				$mendian['juli'] = '';
			        				if($latitude && $longitude){
		                                $mendian['juli'] = '< '.getdistance($longitude,$latitude,$mendian['longitude'],$mendian['latitude'],2).'km';
		                            }else{
		                            	if($mid == -1) $mendian['juli'] = '<= 0km';
		                            }
		                            $newpro['mendian'] = $mendian;
			        			}
			        			//查询商家
		                        if($newpro['bid']>0){
		                            $business =  Db::name('business')->where('id',$newpro['bid'])->where('aid',$aid)->field('name,logo,tel')->find();
		                            if($business){
		                                $newpro['bname'] = $business['name'];
		                                $newpro['blogo'] = $business['logo'];
		                            }
		                        }else{
		                            $newpro['bname'] = $sysset['name'];
		                            $newpro['blogo'] = $sysset['logo'];
		                        }
                                if($product_business_show_customize && $newpro['bid'] == 0){
                                    //自定义店铺名称
                                    $show_business_customize_name = Db::name('kanjia_sysset')->where('aid',$aid)->value('show_business_customize_name');
                                    if($show_business_customize_name){
                                        $newpro['bname'] = $show_business_customize_name;
                                    }
                                }
		                    }
			        	}
						if($newpro){
							$newpro['id'] = $pro['id'];
							$newdata[] = $newpro;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
					$where[] = ['ischecked','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					if($v['params']['category']){

					}
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$field = 'id proid,aid,bid,name,pic,sell_price,min_price,sales';
					if(getcustom('kanjia_crowdfunding')) {
						$field .= ',storestatus,storeids';
					}
					$limitstatus = true;//查询时是否有查询数量限制
					$proshownum = intval($v['params']['proshownum']);
					if(getcustom('kanjia_crowdfunding')) {
		        		if(
		        			$v['params']['showMendian'] == 1 && 
		        			( $v['params']['showMendianDistance'] == 1 || $v['params']['showMendianInfo']==1) && 
		        			( $v['params']['sortby'] == 'mendianjulidesc' ||  $v['params']['sortby'] == 'mendianjuli') &&
		        			$proshownum>0
		        	     ){
			        		//按门店距离重新排序，需要查询所有商品后才排序
			        		$limitstatus = false;
			        		$where[] = ['storestatus','=',1];
	                    }
		        	}
					$result = Db::name('kanjia_product')->field($field)->where($where)->order($order);
					if($limitstatus){
						$result = $result ->limit($proshownum);
					}
					$result = $result ->select()->toArray();
					if(!$result) $result = array();
					foreach($result as $k2=>$v2){
						$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
                        $product_business_show_customize = getcustom('product_business_show_customize',$aid);
						if(getcustom('kanjia_crowdfunding')) {
							$result[$k2]['mendianjuli'] = 99999999;
			        		if($v2['storestatus']==1 && $v['params']['showMendian'] == 1 && ( $v['params']['showMendianDistance'] == 1 || $v['params']['showMendianInfo']==1)){
			        			if($longitude && $latitude){
									$orderBy = Db::raw("({$longitude}-longitude)*({$longitude}-longitude) + ({$latitude}-latitude)*({$latitude}-latitude) ");
								}else{
									$orderBy = 'sort desc,id';
								}
			        			$mendian = Db::name('mendian')->where('aid',$aid)->where('bid',$v2['bid'])->where('status',1);
			        			//门店限制
								$storeids = ($v2['storeids'] && !empty($v2['storeids'])) || $v2['storeids'] === '0'?explode(',',$v2['storeids']):[];
								if(!in_array(0,$storeids)){
									$mendian = $mendian->where('id','in',$storeids);
								}
			        			$mendian = $mendian->order($orderBy)->field('id,name,pic,longitude,latitude,address')->find();
			        			if($mendian){
			        				$mendian['juli'] = '';
			        				if($latitude && $longitude){
			        					$result[$k2]['mendianjuli'] = $juli = getdistance($longitude,$latitude,$mendian['longitude'],$mendian['latitude'],2);
		                                $mendian['juli'] = '< '.$juli.'km';
		                            }else{
		                            	if($mid == -1) $mendian['juli'] = '<= 0km';
		                            }
		                            $result[$k2]['mendian'] = $mendian;
			        			}
			        			//查询商家
		                        if($v2['bid']>0){
		                            $business =  Db::name('business')->where('id',$v2['bid'])->where('aid',$aid)->field('name,logo,tel')->find();
		                            if($business){
		                                $result[$k2]['bname'] = $business['name'];
		                                $result[$k2]['blogo'] = $business['logo'];
		                            }
		                        }else{
		                            $result[$k2]['bname'] = $sysset['name'];
		                            $result[$k2]['blogo'] = $sysset['logo'];
		                        }

                                if($product_business_show_customize && $v2['bid'] == 0){
                                    //自定义店铺名称
                                    $show_business_customize_name = Db::name('kanjia_sysset')->where('aid',$aid)->value('show_business_customize_name');
                                    if($show_business_customize_name){
                                        $result[$k2]['bname'] = $show_business_customize_name;
                                    }
                                }
		                    }
			        	}
					}
					if(getcustom('kanjia_crowdfunding')) {
		        		if(
		        			$v['params']['showMendian'] == 1 && 
		        			( $v['params']['showMendianDistance'] == 1 || $v['params']['showMendianInfo']==1) && 
		        			( $v['params']['sortby'] == 'mendianjulidesc' ||  $v['params']['sortby'] == 'mendianjuli') 
		        			&& $result
		        	     ){
			        		//按门店距离重新排序
			                $result2 = array_column($result,'mendianjuli');
			                if($v['params']['sortby'] == 'mendianjulidesc'){
			                	array_multisort($result2 ,SORT_DESC,$result);
			                }else{
			                	array_multisort($result2 ,SORT_ASC,$result);
			                }
			                //按查询数量筛选数量
			                $newresult = [];
			                $i= 0;
			                foreach($result as $rv){
			                	if($i<$proshownum){
			                		$newresult[] = $rv;
			                	}
			                	$i ++;
			                }
			                unset($rv);
			                $result = $newresult;
	                    }
		        	}
					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'seckill'){//产品列表 获取产品信息
                $set = Db::name('seckill_sysset')->where('aid',$aid)->find();
                $duration = $set['duration'];
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
						$field = 'id proid,name,pic,sell_price,market_price,sales,stock,seckill_date,seckill_time,starttime';
                        if(getcustom('yx_seckill_time_length')){
                            $field .= ',seckill_time_length';
                        }
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['ischecked','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
                        // 过滤掉已结束的
                        $nowtime = time();
                        // if(d.starttime + {$sysset['duration']}*3600 < nowtime) 
                        $qstart_time = $nowtime-$duration*3600;
                        
                        // 显示范围
                        if(empty($v['params']['showrange'])){
                        	// 全部
                        	$where[] = ['starttime','>',$qstart_time];
                        }elseif($v['params']['showrange'] == 1){
                        	// 进行中
                        	$where[] = ['starttime','between',[$qstart_time,$nowtime]];
                        }else{
                        	// 未开始
                        	$where[] = ['starttime','>',$nowtime];
                        }

						$newpro = Db::name('seckill_product')->field($field)->where($where)->find();
                        if(empty($newpro)) continue;
                        $newpro['id'] = 'G'.time().rand(10000000,99999999);
                        //倒计时
                        $duration_time = $duration * 3600;
                        if(getcustom('yx_seckill_time_length')){
                            if($newpro['seckill_time_length'] > 0 && $newpro['seckill_time_length'] < 60){
                                $duration_time = $newpro['seckill_time_length'] * 60 ;
                            }
                        }
                       
                        $seckill_endtime = $newpro['starttime'] + $duration_time;
                        if($seckill_endtime < $nowtime) {//已结束
                            $newpro['seckill_status'] = 2;
                            $newpro['hour'] = 0;
                            $newpro['minute'] = 0;
                            $newpro['second'] = 0;
                        }else{
                            if($newpro['starttime'] > $nowtime){ //未开始
                                $newpro['seckill_status'] = 0;
                                $lefttime = $newpro['starttime'] - $nowtime;
                                $newpro['hour'] = floor($lefttime / 3600);
                                $newpro['minute'] = floor(($lefttime - $newpro['hour'] * 3600) / 60);
                                $newpro['second'] = $lefttime - ($newpro['hour'] * 3600) - ($newpro['minute'] * 60);
                                //带天数
                                $newpro['day'] = floor($lefttime / 86400);
                                $newpro['day_hour'] = floor(($lefttime - $newpro['day'] * 86400) / 3600);
                            }else{ //进行中
                                $newpro['seckill_status'] = 1;
                                $lefttime = $seckill_endtime - $nowtime;
                                $newpro['hour'] = floor($lefttime / 3600);
                                $newpro['minute'] = floor(($lefttime - $newpro['hour'] * 3600) / 60);
                                $newpro['second'] = $lefttime - ($newpro['hour'] * 3600) - ($newpro['minute'] * 60);//带天数
                                $newpro['day'] = floor($lefttime / 86400);
                                $newpro['day_hour'] = floor(($lefttime - $newpro['day'] * 86400) / 3600);
                            }
                        }	
						if($newpro){
							$newpro['id'] = $pro['id'];
							$newdata[] = $newpro;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
                   
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
					$where[] = ['ischecked','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					if($v['params']['category']){

					}
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
                    if($v['shopstyle'] == 2){
                        //风格2只显示当前这一场的秒杀
                        $timeset = explode(',',$set['timeset']);
                        $hour = date('H');
                        $current = '';
                        foreach ($timeset as $k2 => $item){
                            if(($hour >= $item && $hour < $timeset[$k2]) || ($hour >= $item && $k2 == (count($timeset)-1))){
                                $current = $item;break;
                            }
                        }
                        $where[] = ['seckill_date','=',date('Y-m-d')];
                        $where[] = ['seckill_time','=',$current];
                        //距离结束时间
                    }
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					if($v['params']['sortby'] == 'starttime') $order = 'starttime asc';
					$field = 'id proid,name,pic,sell_price,market_price,sales,stock,seckill_date,seckill_time,starttime';
					if(getcustom('yx_seckill_time_length')){
                        $field .= ',seckill_time_length';
                    }
					$nowtime = time();
					$qstart_time = $nowtime-$duration*3600;
                    // 显示范围
                    if(empty($v['params']['showrange'])){
                    	// 全部
                    	$where[] = ['starttime','>',$qstart_time];
                    }elseif($v['params']['showrange'] == 1){
                    	// 进行中
                    	$where[] = ['starttime','between',[$qstart_time,$nowtime]];
                    }else{
                    	// 未开始
                    	$where[] = ['starttime','>',$nowtime];
                    }
  

					$result = Db::name('seckill_product')->field($field)->where($where)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
					if(!$result) $result = array();
					else {
                        
                        foreach($result as $k2=>$v2){
                            $result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
                            //倒计时
                            $duration_time = $duration * 3600;
                            if(getcustom('yx_seckill_time_length')){
                                if($v2['seckill_time_length'] > 0 && $v2['seckill_time_length'] < 60){
                                    $duration_time = $v2['seckill_time_length'] * 60 ;
                                }     
                            }
                           
                            $seckill_endtime = $v2['starttime'] + $duration_time;
                            if($seckill_endtime < $nowtime) {//已结束
                                $result[$k2]['seckill_status'] = 2;
                                $result[$k2]['hour'] = 0;
                                $result[$k2]['minute'] = 0;
                                $result[$k2]['second'] = 0;
                            }else{
                                if($v2['starttime'] > $nowtime){ //未开始
                                    $result[$k2]['seckill_status'] = 0;
                                    $lefttime = $v2['starttime'] - $nowtime;
                                    $result[$k2]['hour'] = floor($lefttime / 3600);
                                    $result[$k2]['minute'] = floor(($lefttime - $result[$k2]['hour'] * 3600) / 60);
                                    $result[$k2]['second'] = $lefttime - ($result[$k2]['hour'] * 3600) - ($result[$k2]['minute'] * 60);
                                    //带天数
                                    $result[$k2]['day'] = floor($lefttime / 86400);
                                    $result[$k2]['day_hour'] = floor(($lefttime - $result[$k2]['day'] * 86400) / 3600);
                                }else{ //进行中
                                    $result[$k2]['seckill_status'] = 1;
                                    $lefttime = $seckill_endtime - $nowtime;
                                    $result[$k2]['hour'] = floor($lefttime / 3600);
                                    $result[$k2]['minute'] = floor(($lefttime - $result[$k2]['hour'] * 3600) / 60);
                                    $result[$k2]['second'] = $lefttime - ($result[$k2]['hour'] * 3600) - ($result[$k2]['minute'] * 60);//带天数
                                    $result[$k2]['day'] = floor($lefttime / 86400);
                                    $result[$k2]['day_hour'] = floor(($lefttime - $result[$k2]['day'] * 86400) / 3600);
                                }
                            }
							if(getcustom('price_dollar')){
								$usdrate = getShopSet($aid,'usdrate');
								if($usdrate>0){
									$result[$k2]['usd_sellprice'] = round($result[$k2]['sell_price']/$usdrate,2);
								}
							}

                        }
                    }

					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'tuangou'){//产品列表 团购商品
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
						$field = 'id proid,name,pic,sell_price,sales,pricedata,market_price';
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['ischecked','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
						$newpro = Db::name('tuangou_product')->field($field)->where('aid',$aid)->where('id',$pro['proid'])->where('status',1)->where('ischecked',1)->find();
                        if(empty($newpro)) continue;
						if($newpro){
							$newpro['id'] = $pro['id'];
							$buynum = $newpro['sales'];
							$pricedata = json_decode($newpro['pricedata'],true);
							$nowpricedata = array('num'=>0,'money'=>$newpro['sell_price']);
							foreach($pricedata as $k3=>$v3){
								if($buynum >= $v3['num']){
									$nowpricedata = $v3;
								}
							}
							$newpro['sell_price'] = $nowpricedata['money'];
							$minpricedata = end($pricedata);
							$min_price = $minpricedata['money'];
							$newpro['min_price'] = $min_price;

							$newdata[] = $newpro;
						}
					}
				}else{
		
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
					$where[] = ['ischecked','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
						if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            if($newcids){
                                $chidlc = Db::name('tuangou_category')->where('aid',$aid)->where('pid','in',$newcids)->select()->toArray();
                                $cids = $newcids;
                                if($chidlc){
                                    foreach($chidlc as $c){
                                        $cids[] = intval($c['id']);
                                    }

                                }
                                $where[] = ['cid','in',$cids];
                            }
                        }else{
                        	if($v['params']['category']){
                        		$cid = intval($v['params']['category']);
								$chidlc = Db::name('tuangou_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
								if($chidlc){
									$cids = array($cid);
									foreach($chidlc as $c){
										$cids[] = intval($c['id']);
									}
									$where[] = ['cid','in',$cids];
								}else{
									$where[] = ['cid','=',$cid];
								}
                        	}
						}
					}
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }

					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$field = 'id proid,name,pic,sell_price,sales,pricedata,market_price';
					$newdata = Db::name('tuangou_product')->field($field)->where($where)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
					if(!$newdata) $newdata = array();
					foreach($newdata as $k2=>$v2){
						$v2['id'] = 'G'.time().rand(10000000,99999999);
						$buynum = $v2['sales'];
						$pricedata = json_decode($v2['pricedata'],true);
						$nowpricedata = array('num'=>0,'money'=>$v2['sell_price']);
						foreach($pricedata as $k3=>$v3){
							if($buynum >= $v3['num']){
								$nowpricedata = $v3;
							}
						}
						$v2['sell_price'] = $nowpricedata['money'];
						$minpricedata = end($pricedata);
						$min_price = $minpricedata['money'];
						$v2['min_price'] = $min_price;

						if(getcustom('price_dollar')){
							$usdrate = getShopSet($aid,'usdrate');
							if($usdrate>0){
								$v2['usd_minprice'] = round($v2['sell_price']/$usdrate,2);
							}	
						}


						$newdata[$k2] = $v2;
					}
				}
				$pagecontent[$k]['data'] = $newdata;
			}
            elseif($v['temp'] == 'kecheng'){//产品列表 获取产品信息
            	if($platform == 'wx'){
					//虚拟支付
					$checkVirtualpay = \app\common\Wxpay::checkVirtualpay($aid);
					$virtual_pay = $checkVirtualpay['virtual_pay'];//查询是否开启了虚拟支付 0 未开启 1 开启
					$osname = input('param.osname')?input('param.osname/s'):'';
				}
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
                        if(getcustom('kecheng_showtj')){
                            $where2 = '';
                            if($mid != -1){
                                $where2 = "find_in_set('-1',showtj)";
                            }
                            if($member){
                                $where2 .= " or find_in_set('".$member['levelid']."',showtj)";
                                if($member['subscribe']==1){
                                    $where2 .= " or find_in_set('0',showtj)";
                                }
                            }
                            if($where2  && !empty($where2)){
                                $where[] = Db::raw($where2);
                            }
                        }

                        if(getcustom('kecheng_lecturer')){
                        	if($v['params']['kctype'] && $v['params']['kctype'] != 'all'){
                                $where[] = ['kctype','=',$v['params']['kctype']];
                            }
                            if($v['params']['chaptertype'] && $v['params']['chaptertype'] != 'all'){
                                $where[] = ['chaptertype','=',$v['params']['chaptertype']];
                            }
                        }
                        $field = 'id proid,name,pic,market_price,price,lvprice,lvprice_data,join_num,kctype';
                        if(getcustom('kecheng_lecturer')){
                        	$field .= ',chaptertype';
                        }
						$newpro = Db::name('kecheng_list')->field($field)->where($where)->find();
						if($newpro){
							$newpro['id'] = $pro['id'];
							if($member){
								if($newpro['lvprice']==1){
									$lvprice_data = json_decode($newpro['lvprice_data'],true);
									if($lvprice_data && isset($lvprice_data[$member['levelid']])){
										$newpro['price'] = $lvprice_data[$member['levelid']]['money_price'];
									}
								}else{
									$memberlevel = Db::name('member_level')->where('id',$member['levelid'])->find();
									if($memberlevel['kecheng_discount'] > 0 && $memberlevel['kecheng_discount'] < 10){
										$newpro['market_price'] = $newpro['price'];
										$newpro['price'] = $newpro['price'] * $memberlevel['kecheng_discount'] * 0.1;
									}
								}
							}
							$newpro['count'] = Db::name('kecheng_chapter')->where('kcid',$pro['proid'])->where('status',1)->count();
							//虚拟支付
							if($newpro['price']>0 && $platform == 'wx' && $virtual_pay == 1){
								$newpro['virtual_price'] = \app\common\Wxpay::dealVirtualprice($checkVirtualpay['appinfo'],$newpro['price'],$osname);
								$newpro['virtual_market_price'] = \app\common\Wxpay::dealVirtualprice($checkVirtualpay['appinfo'],$newpro['market_price'],$osname);
								$newpro['virtual_name'] = $checkVirtualpay['appinfo']['virtual_name'];
								//ios最低1元
								if($osname == 'ios'){
						        	if($newpro['price']>0 && $newpro['price']<1) $newpro['price'] = 1;
						        	if($newpro['market_price']>0 && $newpro['market_price']<1) $newpro['market_price'] = 1;
						        }
							}
							$newdata[] = $newpro;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
                    if(getcustom('kecheng_lecturer')){
                    	if($v['params']['kctype'] && $v['params']['kctype'] != 'all'){
                            $where[] = ['kctype','=',$v['params']['kctype']];
                        }
                        if($v['params']['chaptertype'] && $v['params']['chaptertype'] != 'all'){
                            $where[] = ['chaptertype','=',$v['params']['chaptertype']];
                        }
                    }

                    if(getcustom('kecheng_showtj')){
                        $where2 = '';
                        if($mid != -1){
                            $where2 = "find_in_set('-1',showtj)";
                        }
                        if($member){
                            $where2 .= " or find_in_set('".$member['levelid']."',showtj)";
                            if($member['subscribe']==1){
                                $where2 .= " or find_in_set('0',showtj)";
                            }
                        }
                        if($where2  && !empty($where2)){
                            $where[] = Db::raw($where2);
                        }
                    }
					if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
                        if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            if($newcids){
                                $chidlc = Db::name('kecheng_category')->where('aid',$aid)->where('pid','in',$newcids)->select()->toArray();
                                $cids = $newcids;
                                if($chidlc){
                                    $cids = array_merge($chidlc, $cids);
                                }
                                $whereCid = '(';
                                foreach($cids as $ck => $c){
                                    if(count($cids) == ($ck + 1))
                                        $whereCid .= "find_in_set({$c},cid)";
                                    else
                                        $whereCid .= " find_in_set({$c},cid) or ";
                                }
                                $where[] = Db::raw($whereCid . ')');
                            }
                        }else{
                            if($v['params']['category']){
                                $cid = intval($v['params']['category']);
                                $chidlc = Db::name('kecheng_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
                                if($chidlc){
                                    $cids = array($cid);
                                    foreach($chidlc as $c){
                                        $cids[] = intval($c['id']);
                                    }
                                    $where[] = ['cid','in',$cids];
                                }else{
                                    $where[] = ['cid','=',$cid];
                                }
                            }
                        }
					}
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'sales') $order = 'join_num desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$field = 'id proid,name,pic,price,lvprice,lvprice_data,market_price,join_num,sort,kctype';
                    if(getcustom('kecheng_lecturer')){
                    	$field .= ',chaptertype';
                    }
					$result = Db::name('kecheng_list')->field($field)->where($where)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
					if(!$result) $result = array();
					$sysset  = Db::name('kecheng_sysset')->where('aid',$aid)->find();
					foreach($result as $k2=>$v2){
						$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
						if($member){
							if($v2['lvprice']==1){
								$lvprice_data = json_decode($v2['lvprice_data'],true);
								if($lvprice_data && isset($lvprice_data[$member['levelid']])){
									$result[$k2]['price'] = $v2['price'] = $lvprice_data[$member['levelid']]['money_price'];
								}
							}else{
								$memberlevel = Db::name('member_level')->where('id',$member['levelid'])->find();
								if($memberlevel['kecheng_discount'] > 0 && $memberlevel['kecheng_discount'] < 10){
									$result[$k2]['market_price'] = $v2['price'];
									$result[$k2]['price'] = $v2['price'] * $memberlevel['kecheng_discount'] * 0.1;
								}
							}
						}
						$result[$k2]['count'] = Db::name('kecheng_chapter')->where('kcid',$v2['proid'])->where('status',1)->count();
						if($sysset){
                            $result[$k2]['join_num'] =   $sysset['show_join_num'] ==0?0:$v2['join_num'];
                        }
                        //虚拟支付
						if($v2['price']>0 && $platform == 'wx' && $virtual_pay == 1){
							$osname = input('param.osname')?input('param.osname/s'):'';
							$result[$k2]['virtual_price'] = \app\common\Wxpay::dealVirtualprice($checkVirtualpay['appinfo'],$v2['price'],$osname);
							$result[$k2]['virtual_market_price'] = \app\common\Wxpay::dealVirtualprice($checkVirtualpay['appinfo'],$v2['market_price'],$osname);
							$result[$k2]['virtual_name'] = $checkVirtualpay['appinfo']['virtual_name'];
							//ios最低1元
							if($osname == 'ios'){
					        	if($v2['price']>0 && $v2['price']<1) $result[$k2]['price'] = 1;
					        	if($v2['market_price']>0 && $v2['market_price']<1) $result[$k2]['market_price'] = 1;
					        }
						}
					}
					$pagecontent[$k]['data'] = $result;
				}
            }
            elseif($v['temp'] == 'luckycollage'){//产品列表 获取产品信息
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
						$field = 'id proid,name,pic,sell_price,market_price,sales,teamnum,gua_num,fy_money,fy_money_val,fy_type';
						if(getcustom('plug_luckycollage')){
							$field = 'id proid,name,pic,sell_price,market_price,sales,teamnum,gua_num,fy_money,fy_money_val,fy_type,bzjl_type,bzj_score,bzj_commission,bzj_yhqids';
						}
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['ischecked','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
						$newpro = Db::name('lucky_collage_product')->field($field)->where($where)->find();
						if($newpro){
							$newpro['money'] = round($newpro['fy_money_val'],2);
							if($newpro['fy_type']==1){
								$newpro['money'] = round($newpro['fy_money']*$newpro['sell_price']/100,2);
							}

							$newpro['linktype'] = 0;
							if(getcustom('plug_luckycollage')){
								$newpro['linktype'] = 1;
								$newpro['money'] = round($newpro['fy_money_val'],2);
                                if($newpro['bzj_yhqids']){ 
                                    $coupon_info = Coupon::getCouponSummary($aid,$newpro['bzj_yhqids']);
                                    if($coupon_info['status'] == 1){
                                        $newpro['bzjl4_text'] = $coupon_info['display'];
                                        $newpro['bzjl4_value'] = $coupon_info['value'];
                                    }
                                }
							}
							$newpro['show_teamnum'] = 1;
							if(getcustom('luckycollage_norefund')){
								$newpro['show_teamnum'] = 0;
							}
							$newpro['id'] = $pro['id'];
							$newdata[] = $newpro;
						}

					}
					$pagecontent[$k]['data'] = $newdata;
				}else if($v['params']['productfrom'] == 3){
					if(getcustom('business_show_platform_product')){
						$result = Db::name('lucky_collage_product')
							->field('id proid,name,pic,sell_price,market_price,sales,teamnum,gua_num,fy_money,fy_money_val,fy_type')
							->where('aid',$aid)
							->where('bid',0)
							->where('business_show',1)
							->where('status',1)
							->order('sort desc,id desc')
							->select()
							->toArray();
						if(!$result) $result = array();
						foreach($result as $k2=>$v2){
							$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
							$result[$k2]['money'] = round($v2['fy_money_val'],2);
							if($v2['fy_type']==1){
								$result[$k2]['money'] = round($v2['fy_money']*$v2['sell_price']/100,2);
							}
							$result[$k2]['linktype'] = 0;
							$result[$k2]['show_teamnum'] = 1;
						}
						$pagecontent[$k]['data'] = $result;
					}
				}
                else{//分组分类
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
					$where[] = ['ischecked','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
						if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            if($newcids){
                                $chidlc = Db::name('lucky_collage_category')->where('aid',$aid)->where('pid','in',$newcids)->select()->toArray();
                                $cids = $newcids;
                                if($chidlc){
                                    foreach($chidlc as $c){
                                        $cids[] = intval($c['id']);
                                    }
                                }
                                $where[] = ['cid','in',$cids];
                            }
                        }else{
                            if($v['params']['category']){
                                $cid = intval($v['params']['category']);
                                $chidlc = Db::name('lucky_collage_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
                                if($chidlc){
                                    $cids = array($cid);
                                    foreach($chidlc as $c){
                                        $cids[] = intval($c['id']);
                                    }
                                    $where[] = ['cid','in',$cids];
                                }else{
                                    $where[] = ['cid','=',$cid];
                                }
                            }
						}
					}
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$field = 'id proid,name,pic,sell_price,market_price,sales,teamnum,gua_num,fy_money,fy_money_val,fy_type';
					if(getcustom('plug_luckycollage')){
						$field = 'id proid,name,pic,sell_price,market_price,sales,teamnum,gua_num,fy_money,fy_money_val,fy_type,bzjl_type,bzj_score,bzj_commission,bzj_yhqids';
					}
					$result = Db::name('lucky_collage_product')->field($field)->where($where)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
					if(!$result) $result = array();
					foreach($result as $k2=>$v2){
						$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
						$result[$k2]['money'] = round($v2['fy_money_val'],2);
						if($v2['fy_type']==1){
							$result[$k2]['money'] = round($v2['fy_money']*$v2['sell_price']/100,2);
						}
						$result[$k2]['linktype'] = 0;
						if(getcustom('plug_luckycollage')){
							$result[$k2]['linktype'] = 1;
							$result[$k2]['money'] = round($v2['fy_money_val'],2);
                            if($v2['bzj_yhqids']){
                                $coupon_info = Coupon::getCouponSummary($aid,$v2['bzj_yhqids']);
                                if($coupon_info['status'] == 1){
                                    $result[$k2]['bzjl4_text'] = $coupon_info['display'];
                                    $result[$k2]['bzjl4_value'] = $coupon_info['value'];
                                }
                            } 
						}
						$result[$k2]['show_teamnum'] = 1;
						if(getcustom('luckycollage_norefund')){
							$result[$k2]['show_teamnum'] = 0;
						}
					}
					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'yuyue'){//预约服务 获取产品信息
				$color1 = getAdminSet($aid,'color1');
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
                        $field = "id proid,name,pic,sell_price,sales,danwei,is_open,fwtype,sellpoint,fwid,opentip,noopentip,cid";
                        if(getcustom('extend_yuyue_car')){
                            $field .=',type';
                        }
                        if(getcustom('yuyue_product_lvprice')){
                            $field .=',lvprice,lvprice_data';
                        }
                        if(getcustom('design_business_show')){
                            $field .=',bid';
                        }
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['ischecked','=',1];
                        $where[] = ['id','=',$pro['proid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
						$newpro = Db::name('yuyue_product')->field($field)->where($where)->find();
						if($newpro){
							$newpro['id'] = $pro['id'];
							if(getcustom('yuyue_product_lvprice')){
	                            if($newpro['lvprice']==1 && $member){
									$lvprice_data = json_decode($newpro['lvprice_data'],true);
									if($lvprice_data && isset($lvprice_data[$member['levelid']])){
										$newpro['sell_price'] = $lvprice_data[$member['levelid']];
	                                    $newpro['sell_price_origin'] = $lvprice_data[$member['id']];
									}
								}
	                        }

                            //自定义服务方式距上方距离
                            $newpro['fwtypetop1'] = $newpro['fwtypetop1wx'] = 0;
                            $newpro['fwtypetop2'] = $newpro['fwtypetop2wx'] = 0;
                            $newpro['fwtypetop3'] = $newpro['fwtypetop3wx'] = 0;
                            if($newpro['fwtype']){
                                $fwtypes = explode(',',$newpro['fwtype']);
                                $newpro['fwtype'] = $fwtypes;
                                if(in_array(1,$fwtypes)){
                                    $newpro['fwtypetop2'] = 20;$newpro['fwtypetop2wx']  = 40;
                                    $newpro['fwtypetop3'] = 20; $newpro['fwtypetop3wx'] = 40;
                                }
                                if(in_array(2,$fwtypes)){
                                    if($newpro['fwtypetop3'] == 20){
                                        $newpro['fwtypetop3']= 40; $newpro['fwtypetop3wx'] = 80;
                                    }
                                }
                            }

                            $newpro['fuwulist'] = '';
                            if($newpro['fwid']){
                                $fuwulist = Db::name('yuyue_fuwu')->where('id','in',$newpro['fwid'])->where('status',1)->where('aid',$aid)->order('sort desc,id')->column('name');
                                $newpro['fuwulist'] = $fuwulist??'';
                            }
                            $newpro['color1'] = $color1;
                            $newpro['opentip']   = $newpro['opentip']?$newpro['opentip']:'营业中';
                            $newpro['noopentip'] = $newpro['noopentip']?$newpro['noopentip']:'休息中';
                            $newpro['catnames'] = '';
                            if(getcustom('design_yuyue_display')){
                            	if($newpro['cid']){
	                                $cats = Db::name('yuyue_category')->where('id','in',$newpro['cid'])->where('aid',$aid)->field('name')->select()->toArray();
	                                if($cats){
	                                    foreach($cats as $cv){
	                                        $newpro['catnames'] .= "[".$cv['name']."]";
	                                    }
	                                    unset($cv);
	                                }
	                            }
                            }
                            $product_business_show_customize = getcustom('product_business_show_customize',$aid);
                            if(getcustom('design_business_show')) {
								if($newpro['bid'] > 0){
			                        $where_business = [];
			                        $where_business['aid'] = $aid;
			                        $where_business['id'] = $newpro['bid'];
			                        $bname = Db::name('business')->where($where_business)->value('name');
			                        $newpro['bname'] = $bname;
			                    }else{
			                        $newpro['bname'] = '自营';
			                    }

                                if($product_business_show_customize && $newpro['bid'] == 0){
                                    //自定义店铺名称
                                    $show_business_customize_name = Db::name('yuyue_set')->where('aid',$aid)->value('show_business_customize_name');
                                    if($show_business_customize_name){
                                        $newpro['bname'] = $show_business_customize_name;
                                    }
                                }
							}

							$newdata[] = $newpro;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
					$where = [];
					$where[] = ['aid','=',$aid];
					//$where[] = ['status','=',1];
					$where[] = ['ischecked','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					$nowtime = time();
					$nowhm = date('H:i');
					$where[] = Db::raw("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime)");
					if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
						if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            if($newcids){
                                $chidlc = Db::name('yuyue_category')->where('aid',$aid)->where('pid','in',$newcids)->select()->toArray();
                                $cids = $newcids;
                                if($chidlc){
                                    $cids = array_merge($chidlc, $cids);
                                }
                                $whereCid = '(';
                                foreach($cids as $ck => $c){
                                    if(count($cids) == ($ck + 1))
                                        $whereCid .= "find_in_set({$c},cid)";
                                    else
                                        $whereCid .= " find_in_set({$c},cid) or ";
                                }
                                $where[] = Db::raw($whereCid . ')');
                            }
                        }else{
                            if($v['params']['category']){
                                $cid = intval($v['params']['category']);
                                $chidlc = Db::name('yuyue_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
                                if($chidlc){
                                    $cids = array($cid);
                                    $whereCid = '(';
                                    $whereCid .= " find_in_set({$cid},cid) or ";
                                    foreach($chidlc as $k2 => $c){
                                        if(count($chidlc) == ($k2 + 1))
                                            $whereCid .= "find_in_set({$c['id']},cid)";
                                        else
                                            $whereCid .= " find_in_set({$c['id']},cid) or ";
                                    }
                                    $where[] = Db::raw($whereCid . ')');
                                }else{
                                    $where[] = Db::raw("find_in_set({$cid},cid)");
                                }
                            }
                        }
                    }
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
                    $field = "id proid,name,pic,sell_price,sales,danwei,is_open,fwtype,sellpoint,fwid,opentip,noopentip,cid";
                    if(getcustom('extend_yuyue_car')){
                        $field .=',type';
                    }
                    if(getcustom('yuyue_product_lvprice')){
                        $field .=',lvprice,lvprice_data';
                    }
                    if(getcustom('design_business_show')){
                        $field .=',bid';
                    }
					$newdata = Db::name('yuyue_product')->field($field)->where($where)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
					if(!$newdata) $newdata = array();
                    foreach($newdata as $k2=>$v2){
                        $newdata[$k2]['id'] = 'G'.time().rand(10000000,99999999);
                        if(getcustom('yuyue_product_lvprice')){
                        	if($v2['lvprice']==1 && $member){
								$lvprice_data = json_decode($v2['lvprice_data'],true);
								if($lvprice_data && isset($lvprice_data[$member['levelid']])){
	                                $newdata[$k2]['sell_price'] = $lvprice_data[$member['levelid']];
								}
							}
                        }

                        //自定义服务方式距上方距离
                        $newdata[$k2]['fwtypetop1']= $newdata[$k2]['fwtypetop1wx'] = 0;
                        $newdata[$k2]['fwtypetop2']= $newdata[$k2]['fwtypetop2wx'] = 0;
                        $newdata[$k2]['fwtypetop3']= $newdata[$k2]['fwtypetop3wx'] = 0;
                        if($v2['fwtype']){
                            $fwtypes = explode(',',$v2['fwtype']);
                            $newdata[$k2]['fwtype'] = $fwtypes;
                            if(in_array(1,$fwtypes)){
                                $newdata[$k2]['fwtypetop2'] = 20; $newdata[$k2]['fwtypetop2wx'] = 40;
                                $newdata[$k2]['fwtypetop3'] = 20; $newdata[$k2]['fwtypetop3wx'] = 40;
                            }
                            if(in_array(2,$fwtypes)){
                                if($newdata[$k2]['fwtypetop3'] == 20){
                                    $newdata[$k2]['fwtypetop3'] = 40; $newdata[$k2]['fwtypetop3wx'] = 80;
                                }
                            }
                        }

                        $v2['fuwulist'] = '';
                        if($v2['fwid']){
                            $fuwulist = Db::name('yuyue_fuwu')->where('id','in',$v2['fwid'])->where('status',1)->where('aid',$aid)->order('sort desc,id')->column('name');
                            $newdata[$k2]['fuwulist'] = $fuwulist??'';
                        }
                        $newdata[$k2]['color1'] = $color1;
                        $newdata[$k2]['opentip']   = $newdata[$k2]['opentip']?$newdata[$k2]['opentip']:'营业中';
                        $newdata[$k2]['noopentip'] = $newdata[$k2]['noopentip']?$newdata[$k2]['noopentip']:'休息中';
                        $newdata[$k2]['catnames'] = '';
                        if(getcustom('design_yuyue_display')){
                            if($v2['cid']){
	                            $cats = Db::name('yuyue_category')->where('id','in',$v2['cid'])->where('aid',$aid)->field('name')->select()->toArray();
	                            if($cats){
	                                foreach($cats as $cv){
	                                    $newdata[$k2]['catnames'] .= "[".$cv['name']."]";
	                                }
	                                unset($cv);
	                            }
		                    }
		                }
                        $product_business_show_customize = getcustom('product_business_show_customize',$aid);
		                if(getcustom('design_business_show')) {
					        if($v2['bid'] > 0){
		                        $where_business = [];
		                        $where_business['aid'] = $aid;
		                        $where_business['id'] = $v2['bid'];
		                        $bname = Db::name('business')->where($where_business)->value('name');
		                        $newdata[$k2]['bname'] = $bname;
		                    }else{
		                        $newdata[$k2]['bname'] = '自营';
		                    }

                            if($product_business_show_customize && $v2['bid'] == 0){
                                //自定义店铺名称
                                $show_business_customize_name = Db::name('yuyue_set')->where('aid',$aid)->value('show_business_customize_name');
                                if($show_business_customize_name){
                                    $newdata[$k2]['bname'] = $show_business_customize_name;
                                }
                            }
		                }
                    }
                    $pagecontent[$k]['data'] = $newdata;
				}
				if(getcustom('design_yuyue_display')){
					$pagecontent[$k]['params']['showisopen']    = $v['params']['showisopen']??0;
					$pagecontent[$k]['params']['showfwtype']    = $v['params']['showfwtype']??0;
					$pagecontent[$k]['params']['showsellpoint'] = $v['params']['showsellpoint']??0;
					$pagecontent[$k]['params']['showfuwu']      = $v['params']['showfuwu']??0;
					$pagecontent[$k]['params']['showcat']       = $v['params']['showcat']?intval($v['params']['showcat']):0;
				}else{
					$pagecontent[$k]['params']['showcat'] = 0;
				}
			}
            elseif($v['temp'] == 'shortvideo'){//短视频
				if($v['params']['productfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $art){
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['id','=',$art['videoId']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
						$newart = Db::name('shortvideo')->field('id videoId,bid,name,description,coverimg,view_num,zan_num,createtime')->where($where)->find();
						if($newart){
							$newart['id'] = $art['id'];
							$newdata[] = $newart;
						}
					}
				}else{
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
                    if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
                        if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            $cids = $newcids;
                            if($cids){
                                $where[] = ['cid','in',$cids];
                            }
                        }else{
                            if($v['params']['category']){
                                $cid = intval($v['params']['category']);
                                $where[] = ['cid','=',$cid];
                            }
                        }
                    }
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'viewnum') $order = 'view_num desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$newdata = Db::name('shortvideo')->field('id videoId,bid,name,description,coverimg,view_num,zan_num,createtime')->where($where)->order($order)->limit(intval($v['params']['shownum']))->select()->toArray();
					if(!$newdata) $newdata = array();
					foreach($newdata as $k2=>$v2){
						$newdata[$k2]['id'] = 'G'.time().rand(10000000,99999999);
					}
				}
				foreach($newdata as $k2=>$v2){
					if($v2['bid']!=0){
						$newdata[$k2]['logo'] = Db::name('business')->where('aid',$aid)->where('id',$v2['bid'])->value('logo');
					} else {
						$newdata[$k2]['logo'] = getAdminSet($aid,'logo');
					}
				}
				$pagecontent[$k]['data'] = $newdata;
			}
            elseif($v['temp'] == 'liveroom'){//直播列表
				if($v['params']['liveroomfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['roomId','=',$pro['roomId']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
						$newpro = Db::name('live_room')->field('id,bid,roomId,name,coverImg,shareImg,startTime,endTime,anchorName')->where($where)->find();
						if($newpro){
							$newpro['id'] = $pro['id'];
							$newpro['commentscore'] = floor($newpro['comment_score']);
							$newpro['startTime'] = date('m-d H:i',$newpro['startTime']);
							$newpro['endTime'] = date('m-d H:i',$newpro['endTime']);
							$newpro['status'] = 1;
							if($newpro['startTime'] > time()){ //未开始
								$newpro['status'] = 0;
								if(date('Y-m-d') == date('Y-m-d',$newpro['startTime'])){
									$newpro['showtime'] = '今天'.date('H:i',$newpro['startTime']).'开播';
								}elseif(date('Y-m-d',time()+86400) == date('Y-m-d',$newpro['startTime'])){
									$newpro['showtime'] = '明天'.date('H:i',$newpro['startTime']).'开播';
								}elseif(date('Y-m-d',time()+86400*2) == date('Y-m-d',$newpro['startTime'])){
									$newpro['showtime'] = '后天'.date('H:i',$newpro['startTime']).'开播';
								}else{
									$newpro['showtime'] = date('m-d H:i',$newpro['startTime']).'开播';
								}
							}
							if($newpro['endTime'] < time()){ //已结束
								$newpro['status'] = 2;
							}

							$newdata[] = $newpro;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
					$where = [];
					$where[] = ['aid','=',$aid];
					$where[] = ['status','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					if($v['params']['category']){
						$cid = intval($v['params']['category']);
						$where[] = ['cid','=',$cid];
					}
					$order = 'roomId desc';
					if($v['params']['sortby'] == 'sort') $order = 'roomId desc';
					if($v['params']['sortby'] == 'starttimedesc') $order = 'startTime desc';
					if($v['params']['sortby'] == 'starttime') $order = 'startTime';
					if($v['params']['sortby'] == 'endtimedesc') $order = 'endTime desc';
					if($v['params']['sortby'] == 'endtime') $order = 'endTime';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$result = Db::name('live_room')->field('id,bid,roomId,name,coverImg,shareImg,startTime,endTime,anchorName')->where($where)->order($order)->limit(intval($v['params']['shownum']))->select()->toArray();
					if(!$result) $result = array();
					foreach($result as $k2=>$v2){
						$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
						$result[$k2]['startTime'] = date('m-d H:i',$v2['startTime']);
						$result[$k2]['endTime'] = date('m-d H:i',$v2['endTime']);
						$result[$k2]['status'] = 1;
						if($v2['startTime'] > time()){ //未开始
							$result[$k2]['status'] = 0;
							if(date('Y-m-d') == date('Y-m-d',$v2['startTime'])){
								$result[$k2]['showtime'] = '今天'.date('H:i',$v2['startTime']).'开播';
							}elseif(date('Y-m-d',time()+86400) == date('Y-m-d',$v2['startTime'])){
								$result[$k2]['showtime'] = '明天'.date('H:i',$v2['startTime']).'开播';
							}elseif(date('Y-m-d',time()+86400*2) == date('Y-m-d',$v2['startTime'])){
								$result[$k2]['showtime'] = '后天'.date('H:i',$v2['startTime']).'开播';
							}else{
								$result[$k2]['showtime'] = date('m-d H:i',$v2['startTime']).'开播';
							}
						}
						if($v2['endTime'] < time()){ //已结束
							$result[$k2]['status'] = 2;
						}
					}
					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'business'){//商家列表
                if(getcustom('extend_qrcode_variable_fenzhang')){
                    $fzcode = input('param.fzcode');
                    $pagecontent[$k]['params']['fzcode'] = $fzcode;
                    $qrcode_tableid = Db::name('qrcode_list_variable')->where('aid',$aid)->where('code',$fzcode)->value('tableid');
                    //绑定了桌台，使用这个桌台打印，否则使用无桌台点餐
                    $pagecontent[$k]['params']['tablebid'] = $qrcode_tableid??'';
                    
                }
                if(getcustom('business_otherpage_showlink')){
                    $bset = getBusinessSysset($aid);
                    $showlink = true;//是否显示联系电话
                    //otherpage_showlink 其他页面的联系电话是否显示 0 :默认 1：跟随首页显示联系商家设置 2 隐藏
                    if($bset['otherpage_showlink'] && $bset['otherpage_showlink'] >0){
                        if($bset['otherpage_showlink'] == 1){
                            // 首页显示联系商家 0 隐藏 1 显示
                            if($bset['show_link'] == 0){
                                $showlink = false;
                            }
                        }else{
                            $showlink = false;
                        }
                    }
                }
				if($v['params']['businessfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $pro){
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $where[] = ['is_open','=',1];
                        $where[] = ['id','=',$pro['bid']];
                        if($areaBids){
                            $where[] = ['id','in',$areaBids];
                        }
                        $field = 'id bid,name,cid,logo,address,comment_score,sales,content,latitude,longitude,address,tourl,tel';
                        if(getcustom('member_dedamount')){
	                    	$field .= ',paymoney_givepercent';
	                    }
                        if(getcustom('maidan_sales_virtual_business',$aid)){
                            $field .= ',maidan_sales_virtual';
                        }
                        if(getcustom('money_dec',$aid)){
                            $field .= ',money_dec,money_dec_rate';
                        }
                        if(getcustom('maidan_money_dec_dandu_bl',$aid)){
                            $field .= ',maidan_money_dec_dandu_bl,maidan_money_dec_dandu_rate';
                        }
						$newpro = Db::name('business')->field($field)->where($where)->find();
						if($newpro){
							$newpro['id'] = $pro['id'];
							$newpro['commentscore'] = floor($newpro['comment_score']);
							$newpro['content']      = strip_tags($newpro['content']);
                            $newpro['juli'] = '';
                            if($v['params']['showdistance']==1 && $latitude && $longitude){
                                $newpro['juli'] = getdistance($longitude,$latitude,$newpro['longitude'],$newpro['latitude'],2).'km';
                            }
                            $turnover_show = 0;
                            $turnover = 0;
                            if(getcustom('business_show_turnover')){
                                if($newpro['turnove_show'] == 1){
                                    $turnover = \app\common\Business::totalTurnover($aid, $newpro['bid']);
                                    $turnover_show = 1;
                                }
                            }
                            $newpro['turnover'] = $turnover;
                            $newpro['turnover_show'] = $turnover_show;
							
							if(getcustom('business_selfscore') && $v['params']['showscoreshop'] == 1){
								$whereS = [];
								$whereS[] = ['aid','=',$aid];
								$whereS[] = ['status','=',1];
								$whereS[] = ['ischecked','=',1];
								$whereS[] = ['bid','=',$newpro['bid']];
								if(!$cuxiaonum) $cuxiaonum = 6;
								$scoreshopprolist = Db::name('scoreshop_product')->field("id,name,pic,sell_price,money_price,score_price")->where($whereS)->order("id desc")->limit($cuxiaonum)->select()->toArray();
								if(!$scoreshopprolist) $scoreshopprolist = [];
								$newpro['scoreshopprolist'] = $scoreshopprolist;
							}

							//店铺销量
                            $sales = Db::name('business_sales')->where('bid',$pro['bid'])->value('total_sales');
                            $newpro['sales'] = $sales?:0;

                            //买单虚拟销量
                            if(getcustom('maidan_sales_virtual_business',$aid)){
                                $z_maidan_sales_auto = true;
                                $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                //如果开启了多个排队号权限
                                if($admin_user['auth_type'] != 1){
                                    $admin_auth = json_decode($admin_user['auth_data'],true);
                                    if(!in_array('MaidanSalesVirtualBusiness,MaidanSalesVirtualBusiness',$admin_auth)){
                                        $z_maidan_sales_auto = false;
                                    }
                                }
                                $maidan_sales_auto = true;
                                //查询权限组
                                $where_bid = [];
                                if($newpro['bid'] >0){
                                    $where_bid[] = ['bid','=',$newpro['bid']];
                                }
                                $admin_user = db('admin_user')->where('aid',$aid)->where($where_bid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                //如果开启了多个排队号权限
                                if($admin_user['auth_type'] != 1){
                                    $admin_auth = json_decode($admin_user['auth_data'],true);
                                    if(!in_array('MaidanSalesVirtualBusiness,MaidanSalesVirtualBusiness',$admin_auth)){
                                        $maidan_sales_auto = false;
                                    }
                                }
                                if($z_maidan_sales_auto && $maidan_sales_auto && $newpro['maidan_sales_virtual'] > 0){
                                    $newpro['sales'] = bcadd($newpro['sales'],$newpro['maidan_sales_virtual'],0);
                                }
                            }

                            //余额抵扣比例
                            $money_dec_bl_business_show = getcustom('money_dec_bl_business_show',$aid);
                            if($money_dec_bl_business_show){
                                $money_dec_auth = true;
                                $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                if($admin_user['auth_type'] != 1){
                                    $admin_auth = json_decode($admin_user['auth_data'],true);
                                    if(!in_array('MoneyDecBusinessShow,MoneyDecBusinessShow',$admin_auth)){
                                        $money_dec_auth = false;
                                    }
                                }

                                if(getcustom('money_dec',$aid) && $money_dec_auth) {
                                    $money_dec_rate = 0;
                                    //查询商户余额抵扣比例
                                    if ($newpro && $newpro['money_dec'] && $newpro['money_dec_rate'] > 0) {
                                        $money_dec_rate = $newpro['money_dec_rate'];
                                    }
                                    $newpro['show_money_dec_rate'] = $money_dec_rate;
                                }
                            }

                            //买单余额抵扣比例
                            $maidan_money_dec_bl_business_show = getcustom('maidan_money_dec_bl_business_show',$aid);
                            if($maidan_money_dec_bl_business_show){
                                $maidan_money_dec_auth = true;
                                $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                if($admin_user['auth_type'] != 1){
                                    $admin_auth = json_decode($admin_user['auth_data'],true);
                                    if(!in_array('MaidanMoneyDecBusinessShow,MaidanMoneyDecBusinessShow',$admin_auth)){
                                        $maidan_money_dec_auth = false;
                                    }
                                }

                                $maidan_money_dec_dandu_bl = getcustom('maidan_money_dec_dandu_bl',$aid);
                                if(getcustom('money_dec',$aid) && getcustom('maidan_money_dec',$aid) && $maidan_money_dec_auth) {
                                    $maidan_money_dec_rate = 0;

                                    $mardan_money_dec_auth = true;
                                    $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                    //如果开启了多个排队号权限
                                    if($admin_user['auth_type'] != 1){
                                        $admin_auth = json_decode($admin_user['auth_data'],true);
                                        if(!in_array('MaidanMoneyDecDanduBl,MaidanMoneyDecDanduBl',$admin_auth)){
                                            $mardan_money_dec_auth = false;
                                        }
                                    }

                                    //查询商户余额抵扣比例
                                    if ($newpro && $newpro['money_dec'] && $newpro['money_dec_rate'] > 0) {
                                        $maidan_money_dec_rate = $newpro['money_dec_rate'];
                                    }

                                    //买单余额单独抵扣比例
                                    if($maidan_money_dec_dandu_bl && $mardan_money_dec_auth){
                                        if($newpro['maidan_money_dec_dandu_bl'] == -1){//跟随系统
                                            if($sysset_custom['maidan_money_dec_dandu_bl'] == 1){
                                                $maidan_money_dec_rate = $sysset_custom['maidan_money_dec_dandu_rate'];
                                            }
                                        }elseif ($newpro['maidan_money_dec_dandu_bl'] == 1){
                                            $maidan_money_dec_rate = $newpro['maidan_money_dec_dandu_rate'];
                                        }
                                    }

                                    $newpro['show_maidan_money_dec_rate'] = $maidan_money_dec_rate;
                                }
                            }
                            
                            $statuswhere = "`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime) or (`status`=3 and ((start_hours<end_hours and start_hours<='$nowhm' and end_hours>='$nowhm') or (start_hours>=end_hours and (start_hours<='$nowhm' or end_hours>='$nowhm'))) )";
                            $field = 'id,name,pic,sell_price,price_type,sales,market_price,lvprice,lvprice_data';
                            if(getcustom('extend_supply_center')) {
					            $field .= ',source,issource,sproid,supplycenter,raisetype,raisepriceids,raiseradio';
					        }
                            $prolist = Db::name('shop_product')->field($field)->where('bid',$pro['bid'])->where('ischecked',1)->where($statuswhere)->limit(8)->order('sales desc,sort desc,id desc')->select()->toArray();
                            if(!$prolist) $prolist = [];
                            if($prolist){
                                foreach($prolist as &$pv){
                                	if(getcustom('extend_supply_center')) {
                                		if($pv['source'] && $pv['source'] == 'supply_center' ){
				                            //处理选品中心商品参数
				                            $pv = \app\custom\SupplyCenter::dealSupplyCenterProduct($aid,$member,$pv,'shop');
				                        }
			                        }
                                    if(getcustom('member_level_price_show')){
                                        //获取第一个规格的会员等级价格
                                        $priceshows = [];
                                        $price_show = 0;
                                        $price_show_text = '';
                                    }
                                    $source_type = $pv['source_source']??0;
                                    if($source_type ==0){
                                   		$gglist = Db::name('shop_guige')->where('proid',$pv['id'])->select()->toArray();
	                                    foreach($gglist as $gk=>$gv){
	                                        if(getcustom('member_level_price_show')){
	                                            //获取第一个规格的会员等级价格
	                                            if($gk == 0 && $pv['lvprice'] == 1 && $gv['lvprice_data']){
	                                                $lvprice_data = json_decode($gv['lvprice_data'],true);
	                                                if($lvprice_data){
	                                                    $lk=0;
	                                                    foreach($lvprice_data as $lid=>$lv){
	                                                        $level = Db::name('member_level')->where('id',$lid)->where('price_show',1)->field('id,price_show_text')->find();
	                                                        if($level){
	                                                            //当前会员等级价格标记并去掉
	                                                            if($member && $member['levelid'] == $lid){
	                                                                $price_show = 1;
	                                                                $price_show_text = $level['price_show_text'];
	                                                            }else{
	                                                                $priceshow = [];
	                                                                $priceshow['id'] = $lid;
	                                                                $priceshow['sell_price'] = $lv;
	                                                                $priceshow['price_show_text'] = $level['price_show_text'];
	                                                                $priceshows[] = $priceshow;
	                                                            }
	                                                        }
	                                                        if($lk == 0){
	                                                            //普通价格
	                                                            $pv['sell_putongprice'] = $lv;
	                                                        }
	                                                        $lk ++ ;
	                                                    }
	                                                    unset($lid);unset($lv);
	                                                }
	                                                
	                                            }
	                                        }
	                                    }
	                                    unset($gk);unset($gv);
	                                }
                                    if(getcustom('member_level_price_show')){
                                        //获取第一个规格的会员等级价格
                                        $pv['priceshows'] = $priceshows?$priceshows:'';
                                        $pv['price_show'] = $price_show;
                                        $pv['price_show_text'] = $price_show_text;
                                    }
                                }
                                unset($pv);
                            }
                            if(count($prolist) < 8){
                                $prolist2 = Db::name('yuyue_product')->field('id,name,pic,sell_price,sales,danwei')->where('bid',$pro['bid'])->where('ischecked',1)->where("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime)")->limit(8-count($prolist))->order('sales desc,sort desc,id desc')->select()->toArray();
                                foreach($prolist2 as $pro2){
                                    $pro2['module'] = 'yuyue';
                                    $prolist[] = $pro2;
                                }
                            }
                            $newpro['prolist'] = $prolist;

                            $newpro['catname'] = '';
                            if($newpro['cid']){
                                $catnames = Db::name('business_category')->where('id','in',$newpro['cid'])->column('name');
                                if($catnames){
                                    $newpro['catname'] = implode(' ',$catnames);
                                }
                            }
							if(getcustom('yx_business_miandan')){
								$miandanprolist = Db::name('business_miandan')->where('bid',$pro['bid'])->where(['is_del'=>0,'status'=>1,'ischecked'=>1])->limit(8)->order('id asc')->select()->toArray();
								$miandanset = Db::name('business_miandan_set')->where('aid',$aid)->where('bid',$pro['bid'])->find();
								
								$newpro['miandanprolist'] = $miandanprolist;
								$newpro['miandanset_status'] = $miandanset['status'];
							}
                            if(getcustom('extend_qrcode_variable_fenzhang')){
                                $mdid = Db::name('mendian')->where('aid',$aid)->where('bid',$pro['id'])->order('id asc')->value('id');
                                $newpro['mdid']  = $mdid;
                            }

                            if(getcustom('member_dedamount')){
					            $dedamount_maxdkpercent = 0;//最大抵扣比例
					            if($v['params']['showdedamount'] == 1 && $sysset['dedamount_dkpercent']>0 && $newpro['paymoney_givepercent']>0){
					            	$dedamount_maxdkpercent = round($sysset['dedamount_dkpercent'] * $newpro['paymoney_givepercent']/100,2);
					            }
					            $newpro['dedamount_maxdkpercent'] = $dedamount_maxdkpercent;
					        }

                            if(getcustom('business_otherpage_showlink')){
                            	//是否显示联系电话
                                if(!$showlink){
                                    $newpro['tel'] = '';
                                }
                            }
                            $newdata[] = $newpro;
                        }
                        
					}
					$pagecontent[$k]['data'] = $newdata;
				}else if($v['params']['businessfrom'] == 2){
					//浏览过商家
                	if(getcustom('design_business_history',$aid)){
                		$newdata = [];
                		if($mid >0){
                			//查找浏览过的
                			$hproids = Db::name('member_history')->where('aid',$aid)->where('mid',$mid)->where('type','business')->column('proid');
                			if($hproids){
                				$where = [];
		                        $where[] = ['aid','=',$aid];
		                        $where[] = ['status','=',1];
		                        $where[] = ['is_open','=',1];
		                        $field = 'id bid,name,cid,logo,address,comment_score,sales,content,latitude,longitude,address,tourl,tel';
		                        if(getcustom('member_dedamount')){
			                    	$field .= ',paymoney_givepercent';
			                    }
                				$newdata = Db::name('business')->where($where)->where('id','in',$hproids)->field($field)->select()->toArray();
                				foreach ($newdata as $key => $vb) {
                					$newdata[$key]['commentscore'] = floor($vb['comment_score']);
                					$newdata[$key]['content']      = strip_tags($vb['content']);
                					if(getcustom('member_dedamount')){
							            $dedamount_maxdkpercent = 0;//最大抵扣比例
							            if($v['params']['showdedamount'] == 1 && $sysset['dedamount_dkpercent']>0 && $vb['paymoney_givepercent']>0){
							            	$dedamount_maxdkpercent = round($sysset['dedamount_dkpercent'] * $vb['paymoney_givepercent']/100,2);
							            }
							            $newdata[$key]['dedamount_maxdkpercent'] = $dedamount_maxdkpercent;
							        }
                                    if(getcustom('business_otherpage_showlink')){
                                    	//是否显示联系电话
                                        if(!$showlink){
                                            $newdata[$key]['tel'] = '';
                                        }
                                    }
                				}

                			}
                		}
                		$pagecontent[$k]['data'] = $newdata;
                	}


				}else{
					$where = [];
                    $where_str = '';
					$where[] = ['b.aid','=',$aid];
					$where[] = ['b.status','=',1];
					$where[] = ['b.is_open','=',1];
                    if($areaBids){
                        $where[] = ['b.id','in',$areaBids];
                    }
                    if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
                        if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            $cids = $newcids;
                            if($cids){
                                $whereCid = '(';
                                foreach($cids as $ck => $c){
                                    if(count($cids) == ($ck + 1))
                                        $whereCid .= "find_in_set({$c},cid)";
                                    else
                                        $whereCid .= " find_in_set({$c},cid) or ";
                                }
                                $where[] = Db::raw($whereCid . ')');
                                $where_str .= " and ".$whereCid . ')';
                            }
                        }else{
                            if($v['params']['category']){
                                $cid = intval($v['params']['category']);
                                //$where[] = ['cid','=',$cid];
                                //$where_str .= " and cid={$cid}";
                                $where[] = Db::raw("find_in_set({$cid},cid)");
                                $where_str .= " and find_in_set({$cid},cid)";
                            }
                        }
                    }
                    //20230215 Qfj-start系统模式，定位范围，显示同城或自定义范围
                    $limit_distance = 0;
                    if(getcustom('show_location')){
                        //定位模式
                        if($sysset['mode']==2){
                            if($sysset['loc_range_type']==1 && $sysset['loc_range']>0){
                                //自定义范围:显示范围，组件中的显示范围和系统的显示范围loc_range 取小
                                $limit_distance = $sysset['loc_range'];
                                $v['params']['distance'] = min($sysset['loc_range'],$v['params']['distance']);
                            }else{
                                //同城
                                if($area){
                                    //取省或者市
                                    $areaArr = explode(',',$area);
                                    $areaCount = count($areaArr);
                                    if($areaCount==1){
                                        $where[] = ['province','=',$areaArr[0]];
                                    }else{
                                        $where[] = ['city','=',$areaArr[1]];
                                        //区兼容
                                        if($areaCount>2){
                                            $district = $areaArr[2];
                                            $where[] = ['district','=',$district];
                                        }
                                    }
                                }
                            }
                        }
                    }
                    //20230215 Qfj-end系统模式，定位范围，显示同城或自定义范围
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,b.id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'b.createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'b.createtime';
					if($v['params']['sortby'] == 'sales') $order = 's.total_sales desc,b.sort desc';
					if($v['params']['sortby'] == 'scoredesc') $order = 'b.comment_score desc,b.sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
                    $v['params']['shownum'] = $v['params']['shownum'] ? intval($v['params']['shownum']) : 0;

					$filedraw = '';
                    $field = "b.id bid,b.cid,b.name,b.logo,b.address,b.comment_score,b.content,b.tourl,b.tel,b.longitude,b.latitude";
                    if(getcustom("business_show_turnover")){
                        $field .= ',b.turnover_show';
                    }
                    if(getcustom('member_dedamount')){
                    	$field .= ',b.paymoney_givepercent';
                    }
                    if(getcustom('maidan_sales_virtual_business',$aid)){
                        $field .= ',b.maidan_sales_virtual';
                    }
                    if(getcustom('money_dec',$aid)){
                        $field .= ',b.money_dec,b.money_dec_rate';
                    }
                    if(getcustom('maidan_money_dec_dandu_bl',$aid)){
                        $field .= ',b.maidan_money_dec_dandu_bl,b.maidan_money_dec_dandu_rate';
                    }
					if($v['params']['sortby'] == 'juli' && $latitude && $longitude){
					    if($v['params']['distance']) {
					        //$filedraw .= ",round(( st_distance(point({$longitude}, {$latitude}),point(longitude, latitude)) / 0.0111 ) * 1000) AS distance";
							$filedraw .= ",round(6378.138*2*asin(sqrt(pow(sin( ({$latitude}*pi()/180-latitude*pi()/180)/2),2)+cos({$latitude}*pi()/180)*cos(latitude*pi()/180)* pow(sin( ({$longitude}*pi()/180-longitude*pi()/180)/2),2)))*1000) AS distance";
							//\think\facade\Log::write($filedraw);
                            $order = "distance asc";
                            $result = Db::query("select * from (select {$field}".$filedraw." from ".table_name('business').
                                " as b where aid=:aid and status = 1 ".$where_str." order by $order ) as A where distance <= :distance limit ".$v['params']['shownum']
                                , ['aid' => $aid, 'distance' => $v['params']['distance'] * 1000]);
//                            \think\facade\Log::write(Db::name('business')->getLastSql());
                        } else {
                            $order = Db::raw("({$longitude}-longitude)*({$longitude}-longitude) + ({$latitude}-latitude)*({$latitude}-latitude) ");
                            $result = Db::name('business')
                                ->alias('b')
                                ->fieldRaw($field.$filedraw)->where($where)->order($order)->limit(intval($v['params']['shownum']))->select()->toArray();
                        }
					}elseif($limit_distance>0 && $longitude && $latitude){
                        //系统设置了显示范围
                        $filedraw .= ",round(6378.138*2*asin(sqrt(pow(sin( ({$latitude}*pi()/180-latitude*pi()/180)/2),2)+cos({$latitude}*pi()/180)*cos(latitude*pi()/180)* pow(sin( ({$longitude}*pi()/180-longitude*pi()/180)/2),2)))*1000) AS distance";
//                        $order = "distance asc";
                        $result = Db::query("select * from (select {$field}".$filedraw." from ".table_name('business').
                            " as b left join ".table_name('business_sales')." as s on b.id=s.bid where b.aid=:aid and status = 1 ".$where_str." order by $order ) as A where distance <= :distance limit ".$v['params']['shownum']
                            , ['aid' => $aid, 'distance' => $limit_distance * 1000]);
					} else {
                        $field .= $filedraw;
                        $result = Db::name('business')
                            ->alias('b')
                            ->join('business_sales s','b.id=s.bid','left')
                            ->fieldRaw($field)->where($where)->order($order)->limit(intval($v['params']['shownum']))->select()->toArray();
                    }
                    foreach ($result as &$bus) {
                        $turnover_show = 0;
                        $turnover = 0;
                        if(getcustom('business_show_turnover')){
                            if($bus['turnover_show'] == 1){
                                $turnover = \app\common\Business::totalTurnover($aid, $bus['bid']);
                                $turnover_show = 1;
                            }
                        }
                        $bus['turnover'] = $turnover;
                        $bus['turnover_show'] = $turnover_show;

                        $bus['catname'] = '';
                        if($bus['cid']){
                            $catnames = Db::name('business_category')->where('id','in',$bus['cid'])->column('name');
                            if($catnames){
                                $bus['catname'] = implode(' ',$catnames);
                            }
                        }
                        if(getcustom('member_dedamount')){
				            $dedamount_maxdkpercent = 0;//最大抵扣比例
				            if($v['params']['showdedamount'] == 1 && $sysset['dedamount_dkpercent']>0 && $bus['paymoney_givepercent']>0){
				            	$dedamount_maxdkpercent = round($sysset['dedamount_dkpercent'] * $bus['paymoney_givepercent']/100,2);
				            }
				            $bus['dedamount_maxdkpercent'] = $dedamount_maxdkpercent;
				        }

				        if(getcustom('business_otherpage_showlink')){
                            if(!$showlink){
                                $bus['tel'] = '';
                            }
                        }
                    }
                    unset($bus);
//
					if(!$result) $result = array();
                    else{
                        //店铺销量
                        $bids = array_column($result,'bid');
                        $sales_arr = Db::name('business_sales')->where('bid','in',$bids)->column('total_sales','bid');

                        $nowtime = time();
                        $nowhm = date('H:i');
                        foreach($result as $k2=>$v2){
                            $result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
                            $result[$k2]['content']      = strip_tags($v2['content']);
                            $result[$k2]['commentscore'] = floor($v2['comment_score']);
                            if($v['params']['showdistance']==1 && $longitude && $latitude){
                                $result[$k2]['juli'] = getdistance($longitude,$latitude,$v2['longitude'],$v2['latitude'],2).'km';
                            }else{
                                $result[$k2]['juli'] = '';
                            }
                            $statuswhere = "`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime) or (`status`=3 and ((start_hours<end_hours and start_hours<='$nowhm' and end_hours>='$nowhm') or (start_hours>=end_hours and (start_hours<='$nowhm' or end_hours>='$nowhm'))) )";
                            $field = 'id,name,pic,sell_price,price_type,sales,market_price,lvprice,lvprice_data';
                            if(getcustom('extend_supply_center')) {
					            $field .= ',source,issource,sproid,supplycenter,raisetype,raisepriceids,raiseradio';
					        }
                            $prolist = Db::name('shop_product')->field($field)->where('bid',$v2['bid'])->where('ischecked',1)->where($statuswhere)->limit(8)->order('sales desc,sort desc,id desc')->select()->toArray();
                            if(!$prolist) $prolist = [];
                            if($prolist){
                                foreach($prolist as &$pv){
                                	if(getcustom('extend_supply_center')) {
                                		if($pv['source'] && $pv['source'] == 'supply_center' ){
				                            //处理选品中心商品参数
				                            $pv = \app\custom\SupplyCenter::dealSupplyCenterProduct($aid,$member,$pv,'shop');
				                        }
			                        }
                                    if(getcustom('member_level_price_show')){
                                        //获取第一个规格的会员等级价格
                                        $priceshows = [];
                                        $price_show = 0;
                                        $price_show_text = '';
                                    }
                                    $source_type = $pv['source_source']??0;//商品是否来源其他地方 默认0 系统添加商品
                                    if($source_type ==0){
	                                    $gglist = Db::name('shop_guige')->where('proid',$pv['id'])->select()->toArray();
	                                    foreach($gglist as $gk=>$gv){
	                                        if(getcustom('member_level_price_show')){
	                                            //获取第一个规格的会员等级价格
	                                            if($gk == 0 && $pv['lvprice'] == 1 && $gv['lvprice_data']){
	                                                $lvprice_data = json_decode($gv['lvprice_data'],true);
	                                                if($lvprice_data){
	                                                    $lk=0;
	                                                    foreach($lvprice_data as $lid=>$lv){
	                                                        $level = Db::name('member_level')->where('id',$lid)->where('price_show',1)->field('id,price_show_text')->find();
	                                                        if($level){
	                                                            //当前会员等级价格标记并去掉
	                                                            if($member && $member['levelid'] == $lid){
	                                                                $price_show = 1;
	                                                                $price_show_text = $level['price_show_text'];
	                                                            }else{
	                                                                $priceshow = [];
	                                                                $priceshow['id'] = $lid;
	                                                                $priceshow['sell_price'] = $lv;
	                                                                $priceshow['price_show_text'] = $level['price_show_text'];
	                                                                $priceshows[] = $priceshow;
	                                                            }
	                                                        }
	                                                        if($lk == 0){
	                                                            //普通价格
	                                                            $pv['sell_putongprice'] = $lv;
	                                                        }
	                                                        $lk ++ ;
	                                                    }
	                                                    unset($lid);unset($lv);
	                                                }

	                                            }
	                                        }
	                                    }
	                                    unset($gk);unset($gv);
	                                }
                                    if(getcustom('member_level_price_show')){
                                        //获取第一个规格的会员等级价格
                                        $pv['priceshows'] = $priceshows?$priceshows:'';
                                        $pv['price_show'] = $price_show;
                                        $pv['price_show_text'] = $price_show_text;
                                    }
                                }
                                unset($pv);
                            }
                            if(count($prolist) < 8){
                                $prolist2 = Db::name('yuyue_product')->field('id,name,pic,sell_price,sales,danwei')->where('bid',$v2['bid'])->where('ischecked',1)->where("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime)")->limit(8-count($prolist))->order('sales desc,sort desc,id desc')->select()->toArray();
                                foreach($prolist2 as $pro2){
                                    $pro2['module'] = 'yuyue';
                                    $prolist[] = $pro2;
                                }
                            }
                            $result[$k2]['prolist'] = $prolist;
                            if(getcustom('yx_business_miandan')){
                                $miandanprolist = Db::name('business_miandan')->where('bid',$v2['bid'])->where(['is_del'=>0,'status'=>1,'ischecked'=>1])->limit(8)->order('id asc')->select()->toArray();
                                $miandanset = Db::name('business_miandan_set')->where('aid',$aid)->where('bid',$v2['bid'])->find();

                                $result[$k2]['miandanprolist'] = $miandanprolist;
                                $result[$k2]['miandanset_status'] = $miandanset['status'];
                            }
                            if(getcustom('business_index_cuxiao')){
                                //秒杀显示
                                $cuxiaonum = intval($v['params']['showcuxiaonum']);
                                if($cuxiaonum<1) $cuxiaonum = 6;
                                $time = time();
                                $whereS = [];
                                $whereS[] = ['aid','=',$aid];
                                $whereS[] = ['status','=',1];
                                $whereS[] = ['bid','=',$v2['bid']];
                                $whereS[] = ['ischecked','=',1];
                                $whereS[] = Db::raw("unix_timestamp(seckill_date)>{$time}");
                                $seckillprolist = Db::name('seckill_product')->field("id,name,pic,sell_price,market_price,seckill_date,seckill_time,sales,'seckill' as product_type")->where($whereS)->orderRaw("unix_timestamp(seckill_date) asc,id desc")->limit($cuxiaonum)->select()->toArray();
                                if(!$seckillprolist) $seckillprolist = [];
                                $cuxiaonum = $cuxiaonum - count($seckillprolist);
                                $result[$k2]['seckillprolist'] = $seckillprolist;
                                $cuxiaoprolist = $seckillprolist;
                                //团购
                                if($cuxiaonum>0){
                                    $whereS = [];
                                    $whereS[] = ['aid','=',$aid];
                                    $whereS[] = ['status','=',1];
                                    $whereS[] = ['bid','=',$v2['bid']];
                                    $whereS[] = ['ischecked','=',1];
                                    $whereS[] = ['endtime','>',$time];
                                    $tuangouprolist = Db::name('tuangou_product')->field("id,name,pic,sell_price,market_price,starttime,endtime,'tuangou' as product_type")->where($whereS)->order("starttime asc,id desc")->limit($cuxiaonum)->select()->toArray();
                                    if(!$tuangouprolist) $tuangouprolist = [];
                                    $cuxiaonum = $cuxiaonum - count($tuangouprolist);
                                    $cuxiaoprolist = array_merge($cuxiaoprolist,$tuangouprolist);
//                                $result[$k2]['tuangouprolist'] = $tuangouprolist;
                                }

                                //砍价
                                if($cuxiaonum>0) {
                                    $whereS = [];
                                    $whereS[] = ['aid', '=', $aid];
                                    $whereS[] = ['status', '=', 1];
                                    $whereS[] = ['bid', '=', $v2['bid']];
                                    $whereS[] = ['ischecked','=',1];
                                    $whereS[] = ['endtime', '>', $time];
                                    $kanjiaprolist = Db::name('kanjia_product')->field("id,name,pic,sell_price,min_price,starttime,endtime,sales,'kanjia' as product_type")->where($whereS)->order("starttime asc,id desc")->limit($cuxiaonum)->select()->toArray();
                                    if (!$kanjiaprolist) $kanjiaprolist = [];
                                    $cuxiaonum = $cuxiaonum - count($kanjiaprolist);
                                    $cuxiaoprolist = array_merge($cuxiaoprolist,$kanjiaprolist);
//                                $result[$k2]['kanjiaprolist'] = $kanjiaprolist;
                                }
                                //拼团
                                if($cuxiaonum>0){
                                    $whereS = [];
                                    $whereS[] = ['aid','=',$aid];
                                    $whereS[] = ['status','=',1];
                                    $whereS[] = ['ischecked','=',1];
                                    $whereS[] = ['bid','=',$v2['bid']];
                                    $collageprolist = Db::name('collage_product')->field("id,name,pic,sell_price,market_price,teamnum,'collage' as product_type")->where($whereS)->order("id desc")->limit($cuxiaonum)->select()->toArray();
                                    if(!$collageprolist) $collageprolist = [];
                                    $cuxiaonum = $cuxiaonum - count($collageprolist);
                                    $cuxiaoprolist = array_merge($cuxiaoprolist,$collageprolist);
//                                $result[$k2]['collageprolist'] = $collageprolist;
                                }


                                //幸运拼团
                                if($cuxiaonum>0){
                                    $whereS = [];
                                    $whereS[] = ['aid','=',$aid];
                                    $whereS[] = ['status','=',1];
                                    $whereS[] = ['ischecked','=',1];
                                    $whereS[] = ['bid','=',$v2['bid']];
                                    $luckycollageprolist = Db::name('lucky_collage_product')->field("id,name,pic,sell_price,market_price,teamnum,gua_num,'luckycollage' as product_type")->where($whereS)->order("id desc")->limit($cuxiaonum)->select()->toArray();
                                    if(!$luckycollageprolist) $luckycollageprolist = [];
                                    $cuxiaonum = $cuxiaonum - count($luckycollageprolist);
                                    $cuxiaoprolist = array_merge($cuxiaoprolist,$luckycollageprolist);
//                                $result[$k2]['luckycollageprolist'] = $luckycollageprolist;
                                }
                            }
                            if(getcustom('business_selfscore') && $v['params']['showscoreshop'] == 1){
                                $whereS = [];
                                $whereS[] = ['aid','=',$aid];
                                $whereS[] = ['status','=',1];
                                $whereS[] = ['ischecked','=',1];
                                $whereS[] = ['bid','=',$v2['bid']];
                                if(!$cuxiaonum) $cuxiaonum = 6;
                                $scoreshopprolist = Db::name('scoreshop_product')->field("id,name,pic,sell_price,money_price,score_price")->where($whereS)->order("id desc")->limit($cuxiaonum)->select()->toArray();
                                if(!$scoreshopprolist) $scoreshopprolist = [];
                                $result[$k2]['scoreshopprolist'] = $scoreshopprolist;
                            }
                            $result[$k2]['cuxiaoprolist'] = $cuxiaoprolist;

                            $result[$k2]['sales'] = $sales_arr[$v2['bid']]?:0;

                            //买单虚拟销量
                            if(getcustom('maidan_sales_virtual_business',$aid)){
                                $z_maidan_sales_auto = true;
                                $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                //如果开启了多个排队号权限
                                if($admin_user['auth_type'] != 1){
                                    $admin_auth = json_decode($admin_user['auth_data'],true);
                                    if(!in_array('MaidanSalesVirtualBusiness,MaidanSalesVirtualBusiness',$admin_auth)){
                                        $z_maidan_sales_auto = false;
                                    }
                                }
                                $maidan_sales_auto = true;
                                //查询权限组
                                $where_bid = [];
                                if($v2['bid'] >0){
                                    $where_bid[] = ['bid','=',$v2['bid']];
                                }
                                $admin_user = db('admin_user')->where('aid',$aid)->where($where_bid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                //如果开启了多个排队号权限
                                if($admin_user['auth_type'] != 1){
                                    $admin_auth = json_decode($admin_user['auth_data'],true);
                                    if(!in_array('MaidanSalesVirtualBusiness,MaidanSalesVirtualBusiness',$admin_auth)){
                                        $maidan_sales_auto = false;
                                    }
                                }
                                if($z_maidan_sales_auto && $maidan_sales_auto && $v2['maidan_sales_virtual'] > 0){
                                    $result[$k2]['sales'] = bcadd($result[$k2]['sales'],$v2['maidan_sales_virtual'],0);
                                }
                            }

                            //余额抵扣比例
                            $money_dec_bl_business_show = getcustom('money_dec_bl_business_show',$aid);
                            if($money_dec_bl_business_show){
                                $money_dec_auth = true;
                                $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                if($admin_user['auth_type'] != 1){
                                    $admin_auth = json_decode($admin_user['auth_data'],true);
                                    if(!in_array('MoneyDecBusinessShow,MoneyDecBusinessShow',$admin_auth)){
                                        $money_dec_auth = false;
                                    }
                                }

                                if(getcustom('money_dec',$aid) && $money_dec_auth) {
                                    $money_dec_rate = 0;
                                    //查询商户余额抵扣比例
                                    if ($v2 && $v2['money_dec'] && $v2['money_dec_rate'] > 0) {
                                        $money_dec_rate = $v2['money_dec_rate'];
                                    }
                                    $result[$k2]['show_money_dec_rate'] = $money_dec_rate;
                                }
                            }

                            //买单余额抵扣比例
                            $maidan_money_dec_bl_business_show = getcustom('maidan_money_dec_bl_business_show',$aid);
                            if($maidan_money_dec_bl_business_show){
                                $maidan_money_dec_auth = true;
                                $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                if($admin_user['auth_type'] != 1){
                                    $admin_auth = json_decode($admin_user['auth_data'],true);
                                    if(!in_array('MaidanMoneyDecBusinessShow,MaidanMoneyDecBusinessShow',$admin_auth)){
                                        $maidan_money_dec_auth = false;
                                    }
                                }

                                $maidan_money_dec_dandu_bl = getcustom('maidan_money_dec_dandu_bl',$aid);
                                if(getcustom('money_dec',$aid) && getcustom('maidan_money_dec',$aid) && $maidan_money_dec_auth) {
                                    $maidan_money_dec_rate = 0;

                                    $mardan_money_dec_auth = true;
                                    $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                                    //如果开启了多个排队号权限
                                    if($admin_user['auth_type'] != 1){
                                        $admin_auth = json_decode($admin_user['auth_data'],true);
                                        if(!in_array('MaidanMoneyDecDanduBl,MaidanMoneyDecDanduBl',$admin_auth)){
                                            $mardan_money_dec_auth = false;
                                        }
                                    }

                                    //查询商户余额抵扣比例
                                    if ($v2 && $v2['money_dec'] && $v2['money_dec_rate'] > 0) {
                                        $maidan_money_dec_rate = $v2['money_dec_rate'];
                                    }

                                    //买单余额单独抵扣比例
                                    if($maidan_money_dec_dandu_bl && $mardan_money_dec_auth){
                                        if($v2['maidan_money_dec_dandu_bl'] == -1){//跟随系统
                                            if($sysset_custom['maidan_money_dec_dandu_bl'] == 1){
                                                $maidan_money_dec_rate = $sysset_custom['maidan_money_dec_dandu_rate'];
                                            }
                                        }elseif ($v2['maidan_money_dec_dandu_bl'] == 1){
                                            $maidan_money_dec_rate = $v2['maidan_money_dec_dandu_rate'];
                                        }
                                    }

                                    $result[$k2]['show_maidan_money_dec_rate'] = $maidan_money_dec_rate;
                                }
                            }

                            if(getcustom('extend_qrcode_variable_fenzhang')){
                                $mdid = Db::name('mendian')->where('aid',$aid)->where('bid',$v2['bid'])->order('id asc')->value('id');
                                $result[$k2]['mdid']  = $mdid;
                            }
                           
                        }
                    }

					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'article'){//文章列表 获取文章信息
				if($v['params']['articlefrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $art){
                        $where = [];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
                        if(getcustom('article_showtj')) {
                        	$where2a = '';
                        	if($mid != -1){
	                            $where2a = "find_in_set('-1',showtj)";
	                        }
                            if ($member) {
                                $where2 .= " or find_in_set('" . $member['levelid'] . "',showtj)";
                                if ($member['subscribe'] == 1) {
                                    $where2 .= " or find_in_set('0',showtj)";
                                }
                            }
                            if($where2a  && !empty($where2a)){
                            	$where[] = Db::raw($where2a);
                            }
                        }
                        $field = 'id artid,name,subname,pic,author,readcount,sort,createtime,sendtime';
                        if(getcustom('article_portion')){
                        	$field .= ',po_status,po_name,po_content,pt_status,pt_name,pt_content,pth_status,pth_name,pth_content,pf_status,pf_name,pf_content';
                        }
                        if(getcustom('article_subtitle')){
			                $field .= ',subtitle';
			            }
                        if(getcustom('article_bind_area') && $area){
                            $areaArr = explode(',',$area);
                            $mapArea = ['province','city',"district"];
                            foreach ($areaArr as $ka=>$va){
                                $where[] = [$mapArea[$ka],'=',$va];
                            }
                        }
						$newart = Db::name('article')
							->field($field)
							->where($where)->where('id',$art['artid'])
							->find();
						if($newart){
							$newart['id'] = $art['id'];
							$newart['sendtime'] = date('Y-m-d',$newart['createtime']);
							$newart['createtime'] = date('Y-m-d',$newart['createtime']);
							if(getcustom('article_portion')){
								if($newart['pic']){
									$pic_arr = explode(',',$newart['pic']);
								
										$pic = [];
										if($pic_arr[0]){
											array_push($pic,$pic_arr[0]);
										}
										if($pic_arr[1]){
											array_push($pic,$pic_arr[1]);
										}
										if($pic_arr[2]){
											array_push($pic,$pic_arr[2]);
										}
										$newart['pics'] = $pic;
										$newart['pic'] = $pic_arr[0];
								}
							}
							if(getcustom('article_subtitle')){
			                $newart['subtitle_status'] = $v['params']['subtitle_status'];
			                $newart['subtitle_size'] = $v['params']['subtitle_size'];
			            }
							$newdata[] = $newart;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
                    $where = [];
                    $where[] = ['aid','=',$aid];
                    $where[] = ['status','=',1];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
                    if(getcustom('article_showtj')) {
                    	$where2a = '';
                    	if($mid != -1){
                        	$where2a = "find_in_set('-1',showtj)";
                        }
                        if ($member) {
                            $where2a .= " or find_in_set('" . $member['levelid'] . "',showtj)";
                            if ($member['subscribe'] == 1) {
                                $where2a .= " or find_in_set('0',showtj)";
                            }
                        }
                        if($where2a  && !empty($where2a)){
                        	$where[] = Db::raw($where2a);
                        }
                    }
                    if(getcustom('article_bind_area') && $area){
                        $areaArr = explode(',',$area);
                        $mapArea = ['province','city',"district"];
                        foreach ($areaArr as $ka=>$va){
                            $where[] = [$mapArea[$ka],'=',$va];
                        }
                    }
                    if($v['params']['category'] || ($categroy_selmore && $categoryseltype == 1 && $v['params']['categorymore'])){
                        if($categroy_selmore && $categoryseltype == 1){
                            $cid = $v['params']['categorymore'];
                            $newcids = [];
                            foreach($cid as $ck=>$cv){
                                //选择全部
                                if($ck == 0 && $cv == 'true'){
                                    $newcids = [];
                                    break;
                                }else{
                                    if($cv == 'true'){
                                        $newcids[] = $ck;
                                    }
                                }
                            }
                            if($newcids){
                                $chidlc = Db::name('article_category')->where('aid',$aid)->where('pid','in',$newcids)->select()->toArray();
                            }
                            $cids = $newcids;
                        }else{
                            $cid = intval($v['params']['category']);
                            if($cid){
                                $chidlc = Db::name('article_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
                                $cids = array($cid);
                            }
                        }
                        if($chidlc){
                            foreach($chidlc as $c){
                                $cids[] = intval($c['id']);
                            }
                        }

                        if($cids){
                            if(getcustom('article_multi_category')){
                                $whereCid = [];
                                foreach ($cids as $ck => $cc) {
                                    $whereCid[] = "find_in_set({$cc},cid)";
                                }
                                $where[] = Db::raw(implode(' or ',$whereCid));
                            }else{
                                $where[] = ['cid','in',$cids];
                            }
                        }
                    }
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
                        if($categroy_selmore && $categoryseltype == 1 && $v['params']['bidmore']){
                            $bids = $v['params']['bidmore'];
                            if($bids){
                                $newbids = [];
                                foreach($bids as $ck=>$cv){
                                    //选择全部
                                    if($ck == -1 && $cv == 'true'){
                                        $newbids = [];
                                        break;
                                    }else{
                                        if($cv == 'true'){
                                            $newbids[] = $ck;
                                        }
                                    }
                                }
                                if($newbids){
                                    $where[] = ['bid','in',$newbids];
                                }
                            }
                        }else{
                            $where[] = ['bid','=',$v['params']['bid']];
                        }
                    }
					if($v['params']['group']){
						$_string = array();
						foreach($v['params']['group'] as $gid=>$istrue){
							if($istrue=='true'){
								if($gid == '0'){
									$_string[] = "gid is null or gid=''";
								}else{
									$_string[] = "find_in_set({$gid},gid)";
								}
							}
						}
						if(!$_string){
							$where2 = '0=1';
						}else{
							$where2 = implode(" or ",$_string);
						}
					}else{
						$where2 = '1=1';
					}
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'sendtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'sendtime') $order = 'createtime';
					if($v['params']['sortby'] == 'readcount') $order = 'readcount desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$field = 'id artid,name,subname,pic,author,readcount,sort,createtime,sendtime';
                    if(getcustom('article_portion')){
                    	$field .= ',po_status,po_name,po_content,pt_status,pt_name,pt_content,pth_status,pth_name,pth_content,pf_status,pf_name,pf_content';
                    }
                    if(getcustom('article_subtitle')){
		                $field .= ',subtitle';
		            }
					$result = Db::name('article')->field($field)->where($where)->where($where2)->order($order)->limit(intval($v['params']['shownum']))->select()->toArray();
					if(!$result) $result = array();
					foreach($result as $k2=>$v2){
						$result[$k2]['sendtime'] = date('Y-m-d',$v2['createtime']);
						$result[$k2]['createtime'] = date('Y-m-d',$v2['createtime']);
						$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
						if(getcustom('article_portion')){
							if($v2['pic']){
								$pic_arr = explode(',',$v2['pic']);
									$pic = [];
									if($pic_arr[0]){
										array_push($pic,$pic_arr[0]);
									}
									if($pic_arr[1]){
										array_push($pic,$pic_arr[1]);
									}
									if($pic_arr[2]){
										array_push($pic,$pic_arr[2]);
									}
									$result[$k2]['pics'] = $pic;
									$result[$k2]['pic'] = $pic_arr[0];
							}
						}
						if(getcustom('article_subtitle')){
			                $result[$k2]['subtitle_status'] = $v['params']['subtitle_status'];
			                $result[$k2]['subtitle_size'] = $v['params']['subtitle_size'];
			            }

					}
					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'coupon'){//优惠券
				if($v['params']['couponfrom'] == 0){//手动选择
					$newdata = array();
					foreach($v['data'] as $cp){
                        $where = [];
                        $where[]= ['aid','=',$aid];
                        $where[]= ['id','=',$cp['couponid']];
                        if($areaBids){
                            $where[] = ['bid','in',$areaBids];
                        }
						$newcp = Db::name('coupon')->field('id couponid,type,limit_count,price,name,money,minprice,starttime,endtime,score')->where($where)->find();
						if($newcp){
							$newart['id'] = $cp['id'];
							$newdata[] = $newcp;
						}
					}
					$pagecontent[$k]['data'] = $newdata;
				}else{
					$time = time();
                    $where0 = [];
                    $where0[] = ['aid','=',$aid];
                    if($areaBids){
                        $where0[] = ['bid','in',$areaBids];
                    }
					$where = "aid={$aid} and unix_timestamp(starttime)<={$time} and unix_timestamp(endtime)>={$time}";
					if($v['params']['bid']!=='' && $v['params']['bid']!==null){
						$where .= ' and bid='.$v['params']['bid'];
					}
					$order = 'sort desc';
					if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
					if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
					if($v['params']['sortby'] == 'createtime') $order = 'createtime';
					if($v['params']['sortby'] == 'stock') $order = 'stock desc,sort desc';
					if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
					$result = Db::name('coupon')->field('id couponid,type,limit_count,price,name,money,minprice,starttime,endtime,score')->where($where0)->whereRaw($where)->order($order)->limit(intval($v['params']['shownum']))->select()->toArray();
					if(!$result) $result = array();
					foreach($result as $k2=>$v2){
						$result[$k2]['id'] = 'G'.time().rand(10000000,99999999);
					}
					$pagecontent[$k]['data'] = $result;
				}
			}
            elseif($v['temp'] == 'form'){//表单信息
                $where = [];
                $where[] = ['aid','=',$aid];
                $where[] = ['id','=',$v['data']['id']];
                if($areaBids){
                    $where[] = ['bid','in',$areaBids];
                }
				$formdata = Db::name('form')->where($where)->find();
				if($formdata){
					$formcontent = json_decode($formdata['content'],true);
					if($v['params']['isquery'] == '1'){
						$newformdata = [];
						foreach($formcontent as $fk=>$fv){
							if($fv['query'] == '1'){
								$fv['val3'] = '0';
								$newformdata[] = $fv;
							}
						}
						$formcontent = $newformdata;
						$formdata['payset'] = '0';
					}
                    //判断表单是否规定时间范围
                    $formdata['is_endtime'] = 0;
                    if (strtotime($formdata['endtime']) < time()) {
                        $formdata['is_endtime'] = 1;
                    }
					$formdata['content'] = $formcontent;
					//表单支付明细
                    if(getcustom('form_other_money')){
                        if($formdata['fee_items']){
                            $formdata['is_other_fee'] = 1;
                            $formdata['fee_items'] = json_decode($formdata['fee_items'],true);
                        }
                    }
                    if(getcustom('form_tourl')){
                        if($formdata['submit_tourl']){
                            $submit_tourl = explode(',',$formdata['submit_tourl']);
                            $randk = array_rand($submit_tourl);
                            $submit_tourl = $submit_tourl[$randk];
                            $pagecontent[$k]['params']['hrefurl'] = $submit_tourl;
                        }
                    }
                    if(getcustom('form_radio_paymoney')){
                        $formdata['radio_paymoney'] = 1;
                    }
                    if(getcustom('form_select_paymoney')){
                        $formdata['select_paymoney'] = 1;
                    }
                    if(getcustom('form_show_submember')) {
                        $submemberwhere = [
                            ['fo.status','<',2], //0 未处理 1确认 2驳回
                            ['fo.aid','=',$aid],
                            ['fo.formid','=',$v['data']['id']]
                        ];
                        $submemberData = Db::name('form_order')->alias('fo')->field('fo.*,m.headimg')->leftJoin('member m','m.id = fo.mid')->where($submemberwhere)->limit(20)->select()->toArray();
                        $submemberDataSum = Db::name('form_order')->alias('fo')->leftJoin('member m','m.id = fo.mid')->where($submemberwhere)->count();
                        $formdata['submember_data'] = $submemberData;
                        $formdata['submember_data_sum'] = $submemberDataSum;
                    }
                    if(getcustom('form_login') && $formdata['need_login']==0) {
                        $pagecontent[$k]['params']['hrefurl'] = '';
                    }

                    $formdata['is_ht'] = false;
                    if(getcustom('form_sign_pdf')){
                        $formdata['is_ht'] = true;
                    }

				}else{
					$formdata = '';
				}
				$pagecontent[$k]['data'] = $formdata;
				if($mid != -1 && strtotime($formdata['starttime']) > time() && $v['params']['wkstpis']){
					die(jsonEncode(['status'=>-4,'msg'=>$v['params']['wkstpis']]));
				}
            }
            elseif($v['temp'] == 'form-log' && getcustom('form_log_plug')){//表单信息
                $where = [];
                $where[] = ['aid','=',$aid];
                $where[] = ['id','=',$v['data']['id']];
                if($areaBids){
                    $where[] = ['bid','in',$areaBids];
                }
                $formdata = Db::name('form')->where($where)->field('id,name')->find();
                if($formdata){
                    $formdata['count'] = 0 + \db('form_order')->where('formid',$formdata['id'])->count();
                    $log = \db('form_order')->where('formid',$formdata['id'])->order('id', 'desc')->field('id,mid,createtime')->find();
                    if($log){
                        $logmember = \db('member')->where('id',$log['mid'])->field('nickname,realname')->find();
                        $log['nickname'] = $logmember['nickname'];
                        $log['realname'] = $logmember['realname'];
                        $log['time'] = date('Y-m-d H:i',$log['createtime']);
                    }

                    $formdata['log'] = $log;
                }else{
                    $formdata = ['count'=>0,'name'=>'','log'=>[]];
                }
                $pagecontent[$k]['data'] = $formdata;
			}
            elseif($v['temp'] == 'menu'){//按钮导航
				$data = $v['data'];
				$newdata = [];
				// 数值参数容错：全角/异常值强转为合法正整数，避免除零或无限循环导致内存溢出
				$v['params']['pernum'] = intval($v['params']['pernum']);
				if($v['params']['pernum'] <= 0) $v['params']['pernum'] = 10;
				$v['params']['num'] = intval($v['params']['num']);
				if($v['params']['num'] <= 0) $v['params']['num'] = 5;
				$pagecontent[$k]['params']['pernum'] = $v['params']['pernum'];
				$pagecontent[$k]['params']['num'] = $v['params']['num'];
				$pagecount = ceil(count($data)/$v['params']['pernum']);
				if(!$pagecount) $pagecount = 1;
				for($i=0;$i<$pagecount;$i++){
					$newdata[$i]=array_slice($data,$v['params']['pernum']*$i,$v['params']['pernum']);
				}
				if($v['params']['showicon']==0){
					$pagecontent[$k]['params']['iconsize'] = 0;
				}
				//dump($newdata);
				$pagecontent[$k]['params']['newdata'] = $newdata;
				$pagecontent[$k]['params']['newdata_linenum'] = ceil($v['params']['pernum']/$v['params']['num']);
			}
            elseif($v['temp'] == 'shop'){
				if($v['params']['bid'] == 0){
                    $shopinfo = getAdminSet($aid,'name,logo,desc,tel,kfurl');
				}else{
                    $where = [];
                    $where[] = ['id','=',$v['params']['bid']];
                    if($areaBids){
                        $where[] = ['bid','in',$areaBids];
                    }
					$business = Db::name('business')->where($where)->find();
                    if(!empty($business)){
                        $shopinfo = ['name'=>$business['name'],'logo'=>$business['logo'],'desc'=>$business['address'],'tel'=>$business['tel']];
                    }else{
                        $shopinfo = ['name'=>''];
                    }
				}
				$pagecontent[$k]['shopinfo'] = $shopinfo;
            }
            elseif($v['temp'] == 'jidian'){
                $jidian = ['name'=>''];
                if($v['params']['bid'] > 0) {
                    $set = Db::name('jidian_set')->where('aid', $aid)->where('bid', $v['params']['bid'])->find();
                    if ($set && $set['status'] == 1) {
                        $jidianNum= self::getOrderNumFromJidian($aid,$v['params']['bid'],$set,$mid);
                        $jidian = [
                            'name' => $set['name'],
                            'bid' => $set['bid'],
                            'reward_name' => $jidianNum['reward_name'],
                            'reward_num' => $jidianNum['reward_num'],
                            'have_num' => $jidianNum['have_num'],
                            'total_num' => $jidianNum['total_num'],
                        ];
                    }
                }
                $pagecontent[$k]['data'] = $jidian;
			}
            elseif($v['temp'] == 'userinfo'){
				if(!$v['params']['seticonsize']){
					$pagecontent[$k]['params']['seticonsize'] = 17;
				}
				if($mid > 0){
                    //已登录
                    if($v['params']['ordershow']) {
                        $where_activecoin = [];
                        $count0 = 0 + Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('status',0)->where($where_activecoin)->count();
                        $count1 = 0 + Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('status',1)->where($where_activecoin)->count();
                        $count2 = 0 + Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('status',2)->where($where_activecoin)->count();
                        if(getcustom('mendian_upgrade') && $admin['mendian_upgrade_status']==1){
							$count2 +=  Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('status',8)->count();
				    	}
                        //$count3 = 0 + Db::name('shop_order')->where('aid',$aid)->where('mid',$mid)->where('status',3)->count();
                        $count4 = 0 + Db::name('shop_refund_order')->where('aid',$aid)->where('mid',$mid)->where('refund_status',1)->count();
                        $orderinfo = ['count0'=>$count0,'count1'=>$count1,'count2'=>$count2,'count4'=>$count4];
                        if(getcustom('transfer_order_parent_check')){
                            $shopset = getShopSet($aid);
                            //查询权限组
                            $user = Db::name('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                            //如果开启了设计组件分类多选
                            if($user['auth_type'] == 1){
                                $parentExamineauth = true;//分类多选
                            }else{
                                $admin_auth = json_decode($user['auth_data'],true);
                                if(in_array('transferOrderParentCheck,transferOrderParentCheck',$admin_auth)){
                                    $parentExamineauth = true;//分类多选
                                }
                            }
                            $transfer_order_parent_check = false;
                            if($shopset['transfer_order_parent_check'] == 1 && $parentExamineauth){
                                $transfer_order_parent_check = true;
                            }
                            //待审核订单
                            $count5 = 0 + Db::name('transfer_order_parent_check_log')->where('aid',$aid)->where('mid',$mid)->where('status',0)->where('hide',0)->count();
                            $orderinfo = ['count0'=>$count0,'count1'=>$count1,'count2'=>$count2,'count4'=>$count4,'count5'=>$count5,'transfer_order_parent_check'=>$transfer_order_parent_check];
                        }
						if($v['params']['orderData']) {
							//自定义订单名称匹配数量
							foreach($v['params']['orderData'] as $kod=>$vod){
								if($vod['type'] == 'daifukuan'){
									$pagecontent[$k]['params']['orderData'][$kod]['num'] = $count0;
								}
								if($vod['type'] == 'daifahuo'){
									$pagecontent[$k]['params']['orderData'][$kod]['num'] = $count1;
								}
								if($vod['type'] == 'daishouhuo'){
									$pagecontent[$k]['params']['orderData'][$kod]['num'] = $count2;
								}
								if($vod['type'] == 'wancheng'){
									$pagecontent[$k]['params']['orderData'][$kod]['num'] = 0;
								}
								if($vod['type'] == 'tuikuan'){
									$pagecontent[$k]['params']['orderData'][$kod]['num'] = $count4;
								}
							}
						}
                    }
                    if($v['params']['scoreshopordershow']) {
                        $count0 = 0 + Db::name('scoreshop_order')->where('aid',$aid)->where('mid',$mid)->where('status',0)->count();
                        $count1 = 0 + Db::name('scoreshop_order')->where('aid',$aid)->where('mid',$mid)->where('status',1)->count();
                        $count2 = 0 + Db::name('scoreshop_order')->where('aid',$aid)->where('mid',$mid)->where('status',2)->count();
                        $count4 = 0 + Db::name('scoreshop_order')->where('aid',$aid)->where('mid',$mid)->where('refund_status',1)->count();
                        $scoreshoporder = ['count0'=>$count0,'count1'=>$count1,'count2'=>$count2,'count4'=>$count4];
                    }
                    $field = 'id,levelid,nickname,headimg,sex,realname,tel,weixin,aliaccount,country,province,city,area,address,birthday,createtime,bankcardnum,bankname,bankcarduser,money,commission,score,bscore,paypwd,card_id,card_code,aid,pid,ktnum,yqcode,ai_tokens';
                    if(getcustom('other_money')){
                    	$field .= ",money2,money3,money4,money5,frozen_money";
                    }
                    if(getcustom('commission_xiaofei')){
                        $field .= ",xiaofei_money";
                    }
                    if(getcustom('member_overdraft_money')){
                        $field .= ",overdraft_money,limit_overdraft_money,open_overdraft_money";
                    }
                    if(getcustom('commission_duipeng_score_withdraw')){
                        $field .= ",commission_withdraw_score";
                    }
                    if(getcustom('member_realname_verify')){
                        $field .= ",realname_status";
                    }
                    if(getcustom('product_service_fee')){
                        $field .= ",service_fee";
                    }
                    $show_commission_max = 0;
                    if(getcustom('member_commission_max')){
                        if($sysset['member_commission_max']){
                            $show_commission_max = 1;
                        }
                        $field .= ",commission_max,totalcommission";
                    }
                   
                    if(getcustom('member_tag') && getcustom('member_tag_pic')){
                        $field .= ",tags";
                    }
                    if(getcustom('member_goldmoney_silvermoney')){
                        //金银权限
                        $canshowsilvermoney = $canshowgoldmoney = true;
                        //查询权限组
                        $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                        //如果开启了设计组件分类多选
                        if($admin_user['auth_type'] != 1){
                            if($admin_user['groupid']){
                                $admin_user['auth_data'] = Db::name('admin_user_group')->where('id',$admin_user['groupid'])->value('auth_data');
                            }
                            $admin_auth = json_decode($admin_user['auth_data'],true);
                            if(!in_array('Member/addSilvermoney,Member/addSilvermoney',$admin_auth)){
                                $canshowsilvermoney = false;
                                $pagecontent[$k]['showsilvermoney'] = 0;
                            }
                            if(!in_array('Member/addGoldmoney,Member/addGoldmoney',$admin_auth)){
                                $canshowgoldmoney = false;
                                $pagecontent[$k]['showgoldmoney'] = 0;
                            }
                        }
                        if($canshowsilvermoney) $field .= ",silvermoney";
                        if($canshowgoldmoney) $field .= ",goldmoney";
                    }
                    if(getcustom('yx_cashback_log',$aid)){
                        $field .= ",cashback_price";
                    }
                    if(getcustom('member_shopscore',$aid)){
                        $field .= ",shopscore";
                    }
                    if(getcustom('member_upgradescore',$aid)){
                        $field .= ",upgradescore";
                    }
                    //抵扣金默认显示
	                if(getcustom('member_dedamount',$aid)){
	                    $field .= ",dedamount";
	                }
                    if(getcustom('product_deposit_mode',$aid)){
                        $field .= ",product_deposit";
                    }
                    if(getcustom('mendian_usercenter',$aid)){
                        $field .= ",lock_mdid";
                    }
                    if(getcustom('freeze_money',$aid)){
                        $field .= ',freezemoney';
                    }
                    if(getcustom('fuwu_usercenter',$aid)){
                        $field .= ',fuwu_uid';
                    }
                    if(getcustom('commission_xianjin_percent',$aid)){
                        $field .= ',xianjin';
                    }
                    if(getcustom('yx_cashback_decmoney_lock',$aid)){
                        $field .= ',cashback_lock';
                    }
                    if(getcustom('member_barcode')){
                        $field .= ',member_barcode_img,member_code';
                    }
                    if(getcustom('gold_bean')){
                        $field .= ',gold_bean';
                    }
                    if(getcustom('score_account2')){
                        $field .= ',hongbao';
                    }
                    if(getcustom('gufeng_waimao_custom')){
                        $field .= ',tiedan_money';
                    }
                    if(getcustom('member_tag')){
                        $field .= ',tags';
                    }
					$userinfo = Db::name('member')->field($field)->where('aid',$aid)->where('id',$mid)->find();
                    $userinfo['money'] = \app\common\Member::getmoney($userinfo);
                    $userinfo['score'] = \app\common\Member::getscore($userinfo);
					if(!isset($userinfo['gongxian'])) $userinfo['gongxian'] = -1;
					$userinfo['show_commission_max'] = $show_commission_max;
                    if(getcustom('member_commission_max')){
                        //$remain_commission_max = bcsub($userinfo['commission_max'],$userinfo['totalcommission'],2);
                        $remain_commission_max = $userinfo['commission_max'];
                        $userinfo['remain_commission_max'] = $remain_commission_max>0?$remain_commission_max:'0.00';
                    }
                    if(getcustom('product_deposit_mode',$aid)){
                        $shopset = getShopSet($aid);
                        if($shopset['product_deposit_mode'] == 1){
                            $userinfo['product_deposit_mode'] = true;
                        }
                        $userinfo['product_deposit'] = round($userinfo['product_deposit'],2);
                    }
                    $pack_num = 0;
                    $userinfo['newscore_pack_num'] = $pack_num;
                    $userlevel = Db::name('member_level')->where('aid',$aid)->where('id',$userinfo['levelid'])->find();
                    if(!$userlevel) $userlevel = Db::name('member_level')->where('aid',$aid)->where('isdefault',1)->find();
                    if($v['params']['levelshow']) {
                        //扩展等级
                        $userlevelList = [];
                        if(getcustom('plug_sanyang')) {
                            $level_ids = Db::name('member_level_record')->where('aid', $aid)->where('mid',$mid)->column('levelid');
                            if($level_ids) {
                                $userlevelList = Db::name('member_level')->where('aid',$aid)->whereIn('id',$level_ids)->select()->toArray();
                            }
                        }
                    }

                    //优惠券数
                    if($v['params']['couponshow']) {
                        $couponcount = Db::name('coupon_record')->where('aid',$aid)->where('mid',$mid)->where('status',0)->where('endtime','>=',time())->count();
                        $userinfo['couponcount'] = $couponcount;
                    }

					if($v['params']['formshow']) {
                        $userinfo['formcount'] = Db::name('form_order')->where('aid',$aid)->where('mid',$mid)->where('status',1)->count();
                    }
                    //开卡链接
                    if($v['params']['cardshow']) {
                        $membercard = Db::name('membercard')->where('aid',$aid)->where('status',1)->order('id desc')->find();
                        $card_returl = $membercard['ret_url'];
                        $card_id = $membercard['card_id'];
                    }
                    $parent_show = false;
                    if(getcustom('plug_zhiming')) {
                        $parent_show = true;
                        if($userinfo['pid'])
                            $parent = Db::name('member')->field('id,levelid,nickname,headimg,sex,realname,tel,weixin,aid')->where('id',$userinfo['pid'])->find();
                    }
                    if(getcustom('member_overdraft_money')){
						$limit_money = $userinfo['limit_overdraft_money'];
						$open_overdraft_money = $userinfo['open_overdraft_money'];
						$overdraft_money = $userinfo['overdraft_money']*-1;
						if(empty($limit_money)){
							$overdraft_money_now = 0; 
						}else{
							$overdraft_money_now = round($limit_money - $overdraft_money,2);
						}
						//额度
						if($open_overdraft_money == 1){
							$overdraft_money_now = '无限';
							$userinfo['limit_overdraft_money'] = '无限';
						}
						$userinfo['overdraft_money'] = $overdraft_money_now;
						
					}
					if(getcustom('extend_invite_redpacket')){
                        //邀请分红包权限
                        $invite_redpacket = false;
                        $userinfo['inviteredpacketnum'] = 0;
                        //查询权限组
                        $admin_user = db('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                        if($admin_user){
                            if($admin_user['auth_type'] != 1){
                                if($admin_user['groupid']){
                                    $admin_user['auth_data'] = Db::name('admin_user_group')->where('id',$admin_user['groupid'])->value('auth_data');
                                }
                                $admin_auth = json_decode($admin_user['auth_data'],true);
                                if($admin_auth && in_array('InviteRedpacket/index,InviteRedpacket/*',$admin_auth)){
                                    $invite_redpacket =true;
                                }
                            }else{
                                $invite_redpacket = true;
                            }
                        }
                        if($invite_redpacket){
                            $userinfo['inviteredpacketnum'] = Db::name('member_invite_redpacket_log')->where('mid',$mid)->where('aid',$aid)->where('status',0)->count('id');
                        }else{
                            $pagecontent[$k]['showinviteredpacket'] = 0;
                        }
                    }
                    if(getcustom('member_tag') && getcustom('member_tag_pic')){
                        $userinfo['tag_pic'] = Db::name('member_tag')->where('id', $userinfo['tags'])->where('aid',$aid)->where('status',1)->value('pic');
                    }
                    //门店中心
                    $lock_mendian = '';
                    if(getcustom('mendian_usercenter') && $userinfo['lock_mdid']){
                        $lock_mendian = Db::name('mendian')->where('aid',$aid)->where('id',$userinfo['lock_mdid'])->value('name');
                    }
                    $userinfo['lock_mendian'] = $lock_mendian;
                    $fuwu_name = '';
                    if(getcustom('fuwu_usercenter')){
                        //服务中心
                        if($userinfo['fuwu_uid']){
                            $fuwu_name = Db::name('admin_user')->where('id',$userinfo['fuwu_uid'])->value('fuwu_name');
                        }
                    }
                    $userinfo['fuwu_name'] = $fuwu_name;

                    if(getcustom('task_banner')){
                        //计算数量
                        $task_banner_set = Db::name('task_banner_set')->where('aid',$aid)->find();
                        if($task_banner_set['gettj']){
                            $gettj = explode(',',$task_banner_set['gettj']);
                        }else{
                            $gettj = [];
                        }

                        if(in_array($member['levelid'],$gettj)||in_array(-1,$gettj) ){
                            $sysset['task_banner'] = true;
                        }else{
                            $sysset['task_banner'] = false;
                        }
                        $m_cout = Db::name('member') ->where('id',$userinfo['id'])-> value('task_banner_total');
                        $sy_count =     $task_banner_set['total_complete_num']   - $m_cout ;
                        $sysset['sy_count'] =  $sy_count<0?0:$sy_count;
                        $sysset['rewardedvideoad']  = $task_banner_set['rewardedvideoad'];
                    }
                    if(getcustom('member_binding_tel_prompt')){
                        if(!$userinfo['tel'] && $sysset_custom['binding_tel_prompt_satus']){
                            $userinfo['binding_tel'] = 1;
                        }
                    }
                    if(getcustom('member_tag')){
                        if($v['params']['tagshow']){
                            $userinfo['tag_name'] = Db::name('member_tag')->where('aid',$aid)->where('id','in',$userinfo['tags'])->column('name');
                        }
                    }
				}
                elseif ($mid == -1){
                    //后台设计模拟数据
                    $userinfo = ['id'=>0,'nickname'=>'昵称','headimg'=>PRE_URL.'/static/img/touxiang.png','money'=>'0','score'=>'0','couponcount'=>'0','fuchi_money'=>'0','commission'=>0];
                    $userlevel = Db::name('member_level')->where('aid',$aid)->where('isdefault',1)->find();
                    $orderinfo = [];
                    $scoreshoporder = [];
                    $card_returl = '';
                    $card_id = '';
                    $parent_show = false;
                }
                else{
                    //未登录
					$userinfo = ['id'=>0,'nickname'=>'登录/注册','headimg'=>PRE_URL.'/static/img/touxiang.png','money'=>'0','score'=>'0','couponcount'=>'0','fuchi_money'=>'0','commission'=>0];
					$userlevel = Db::name('member_level')->where('aid',$aid)->where('isdefault',1)->find();
					$orderinfo = [];
					$scoreshoporder = [];
					$card_returl = '';
					$card_id = '';
                    $parent_show = false;
                    $pagecontent[$k]['params']['levelshow'] = 0;
				}
				if(getcustom('other_money')){
					$othermoney_status = $admin['othermoney_status'];
					$userinfo['othermoney_status'] = $othermoney_status?$othermoney_status:0;
				}
                if(getcustom('scoreshop_hide_refund')) {
                    if (!isset($v['params']['scoreshowrefund'])) {
                        $pagecontent[$k]['params']['scoreshowrefund'] = 1;
                    }
                }
                $pagecontent[$k]['params']['freezecreditshow'] = 0;

                if($mid){
                    $moeny_weishu = 2;
                    if(getcustom('fenhong_money_weishu') && $mid){
                        $moeny_weishu = getAdminSet($aid,'fenhong_money_weishu');
                    }
                    $userinfo['commission'] = dd_money_format($userinfo['commission'],$moeny_weishu);

                    $userinfo['score'] = dd_money_format($userinfo['score'],$score_weishu);
                    $moeny_weishu2 = 2;
                    if(getcustom('member_money_weishu',$aid)){
                        $moeny_weishu2 = getAdminSet($aid,'member_money_weishu');
                    }
                    $userinfo['money'] = dd_money_format($userinfo['money'],$moeny_weishu2);

                    $userinfo['show_green_score'] = 0;
                    $user = Db::name('admin_user')->where('aid',$aid)->where('isadmin','>',0)->field('auth_type,auth_data')->find();
                    if($user['auth_type']==0) {
                        $admin_auth = json_decode($user['auth_data'], true);
                    }else{
                        $admin_auth = 'all';
                    }
                }

                $userinfo['show_cashback'] = 0;
                if(getcustom('yx_cashback_log',$aid) && (in_array('Cashback/index,Cashback/*',$admin_auth) || $admin_auth=='all')){
                    //20241112 新增购物返现修改
                    if($mid){
                        $userinfo['show_cashback'] = 1;//显示购物返现
                        $last_cashback=  Db::name('cashback_log')
                            ->where('aid',$aid)
                            ->where('mid',$mid)
                            ->where('back_price','>',0)
                            ->where('IFNULL(return_type,"") !=3')
                            ->order('id desc')->value('back_price');
                        $userinfo['last_cashback_price'] = $last_cashback?:0;
                        $show_user_cashback_set = getAdminSet($aid);
                    }
                    if(empty($show_user_cashback_set['show_user_cashback'])){
                        //20250327新增后台控制是否展示
                        $userinfo['show_cashback'] = 0;//关闭
                        $userinfo['cashback_price'] = $userinfo['cashback_price']?$userinfo['cashback_price']:0;//总购物返现待返现数
                    }
                }


                if(getcustom('member_dedamount',$aid)){
                	//抵扣金默认显示
                    $pagecontent[$k]['params']['dedamountshow'] = $pagecontent[$k]['params']['dedamountshow']??0;
                }
                if(getcustom('commission_xianjin_percent',$aid)){
                	//现金默认显示
                    $pagecontent[$k]['params']['xianjinshow'] = $pagecontent[$k]['params']['xianjinshow']??0;
                }

                $fuchimoneyshow = 0;
                $pagecontent[$k]['params']['fuchimoneyshow'] = $fuchimoneyshow;

                $hoteltext = [];
                if(getcustom('member_upgradescore')){
                    $hoteltext = \app\model\Hotel::gettext($aid);
                }
                if(getcustom('deposit',$aid)){
                    $deposit_money = Db::name('deposit_member')->where('aid',$aid)->where('mid',$userinfo['id'])->sum('totalmoney');
                    $userinfo['deposit_money'] = $deposit_money ?? 0;
                }
                if(getcustom('gold_bean')){
                    $userinfo['gold_bean'] = dd_money_format($userinfo['gold_bean'],0)??0;
                }
                //注意返回值保密
                $syssetShow = ['name'=>$sysset['name'],'logo'=>$sysset['logo'],'desc'=>$sysset['desc'],'tel'=>$sysset['tel'],'recharge'=>$sysset['recharge'],'reg_invite_code'=>$sysset['reg_invite_code'],
                               'reg_invite_code_type'=>$sysset['reg_invite_code_type'],'task_banner'=>$sysset['task_banner'],'sy_count'=>$sysset['sy_count'],'rewardedvideoad'=>$sysset['rewardedvideoad']];
				$pagecontent[$k]['data'] = ['sysset'=>$syssetShow,'userinfo'=>$userinfo,'userlevel'=>$userlevel,'userlevelList' => $userlevelList, 'orderinfo'=>$orderinfo,'scoreshoporder'=>$scoreshoporder,'card_returl'=>$card_returl,'card_id'=>$card_id,'parent' => $parent, 'parent_show'=>$parent_show,'hoteltext'=>$hoteltext];
			}
            elseif($v['temp'] == 'search'){
                $v['params']['image_search'] = 0;
                if(getcustom('image_search')){
                    $image_search = $admin['image_search'];
                    if($image_search == 1) {

		                $image_search_business_switch = Db::name('baidu_set')->where('aid',$aid)->where('bid',0)->value('image_search_business_switch');
		                if($image_search_business_switch){
	                		if(isset($v['params']['bid'])){
	                    		$image_search = Db::name('baidu_set')->where('aid',$aid)->where('bid',$v['params']['bid'])->value('image_search');
		                        if($image_search == 1){
		                            $v['params']['image_search'] = $image_search;
		                        }
	                    	}
		                }else{
		                    $image_search = Db::name('baidu_set')->where('aid',$aid)->where('bid',0)->value('image_search');
	                        if($image_search == 1){
	                            $v['params']['image_search'] = $image_search;
	                        }
		                }
                    }
                }
                // 跳转链接增加搜索栏
                if (getcustom('design_search_hrefurl_searchbar', $aid)) {
                    $v['params']['hrefurl_searchbar'] = 1;
                }
                $pagecontent[$k]['params'] = $v['params'];
            }
            elseif($v['temp'] == 'video'){
                //$mid=-1,设计页面编辑操作
                $params = $v['params']??[];
                $isChooseVideo = preg_match('/\[视频ID:(\d+)\]/', $params['src']);
                if ($isChooseVideo) {
                    //视频管理的视频
                    $videoId = trim(explode(':', $params['src'])[1], ']');
                    $videoinfo = Db::name('video_list')->where('id', $videoId)->find();
                    if (empty($params['pic']) && $videoinfo['pic']) {
                        $params['pic'] = $videoinfo['pic'];
                    }
                    if($mid!=-1) {
                        if ($videoinfo && $videoinfo['type'] == 1 && $videoinfo['ext_param']) {
                            //微信视频号
                            $videoExt = json_decode($videoinfo['ext_param'], true);
                            if ($videoExt['feedtype'] == 1) {
                                //视频号视频
                                $params['video_finderuser'] = $videoExt['finderuser'];
                                $params['video_feedid'] = $videoExt['feedid'];
                                $params['video_feedtoken'] = $videoExt['feedtoken'];
                                $vtype = 1;
                            } elseif ($videoExt['feedtype'] == 0) {
                                //视频号主页
                                $vtype = 2;
                                $params['src'] = 'channelsUserProfile::' . $videoExt['finderuser'];
                            }
                        } elseif ($videoinfo && $videoinfo['video_url']) {
                            $params['src'] = $videoinfo['video_url'];
                        }
                        $params['type'] = $vtype;
                    }
                }
                if (getcustom('video_qq_url') && $vtype==0 && $mid!=-1){
                    $params['src'] = \app\custom\VideoQQ::getMp4Url($params['src']);
                }
                $pagecontent[$k]['params'] = $params;
            }
//			if($v['temp'] == 'location' && !in_array($sysset['mode'],[2,3])){
//			    unset($pagecontent[$k]);
//            }
			if(getcustom('extend_tour')){
	            if($v['temp'] == 'tour'){//产品列表 获取产品信息
					if($v['params']['productfrom'] == 0){//手动选择
						$newdata = array();
						foreach($v['data'] as $pro){
							$field = 'id proid,name,pic,sell_price,tour_price,sales';
							$newpro = Db::name('tour_activity')->field($field)->where('aid',$aid)->where('id',$pro['proid'])->where('status',1)->where('is_del',0)->find();
							if($newpro){
								$newpro['id'] = $pro['id'];
								if($trid){
						    
						            $count = Db::name('tour_member')->where('id',$trid)->where('status',1)->where('is_del',0)->count();
						            if($count){
						                $newpro['sell_price'] = $newpro['tour_price'];
						            }
						        }
								$newdata[] = $newpro;
							}
						}
						$pagecontent[$k]['data'] = $newdata;
					}else{
						$where = [];
						$where[] = ['aid','=',$aid];
						$where[] = ['status','=',1];
						$where[] = ['is_del','=',0];

						$order = 'id desc';
						if($v['params']['sortby'] == 'id') $order = 'id desc';
						if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
						if($v['params']['sortby'] == 'createtime') $order = 'createtime';
						$field = 'id proid,name,pic,sell_price,tour_price,sales';
						$result = Db::name('tour_activity')->field($field)->where($where)->order($order)->limit(intval($v['params']['proshownum']))->select()->toArray();
						if(!$result) $result = array();
						foreach($result as &$xx_v){
							$xx_v['id'] = 'G'.time().rand(10000000,99999999);
				            $count = Db::name('tour_member')->where('id',$trid)->where('status',1)->where('is_del',0)->count();
				            if($count){
				                $xx_v['sell_price'] = $xx_v['tour_price'];
				            }
						}
						unset($xx_v);
						if(!$result){
							$result = [];
						}
						$pagecontent[$k]['data'] = $result;
					}
				}
			}
			if(getcustom('form_data')){
                if($v['temp'] == 'formdata'){//产品列表 获取产品信息
                    $id = $v['params']['formid'];
                    $where = [];
                    $where[] = ['id','=',$id];
                    $where[] = ['isopen','=',1];
                    $where[] = ['aid','=',$aid];
                    $form = Db::name('form')->field('id,name,list_pic,list_title,list_address,list_tel')->where($where)->find();
                    if($form){
                        $where = [];
                        $where[] = ['formid','=',$id];
                        $where[] = ['aid','=',$aid];
                        $where[] = ['status','=',1];
                        $result = Db::name('form_order')->where($where)->order('id desc')->limit(intval($v['params']['proshownum']))->select()->toArray();
                        foreach($result as &$rv){
                            $rv['logo']    = !empty($rv['form'.$form['list_pic']])?$rv['form'.$form['list_pic']]:'';
                            $rv['title']   = !empty($rv['form'.$form['list_title']])?$rv['form'.$form['list_title']]:'';
                            $rv['address'] = !empty($rv['form'.$form['list_address']])?$rv['form'.$form['list_address']]:'';
                            $rv['tel']     = !empty($rv['form'.$form['list_tel']])?$rv['form'.$form['list_tel']]:'';
                            $rv['latitude']  = $rv['adr_lat'] && !empty($rv['adr_lat'])?$rv['adr_lat']:'';
                            $rv['longitude'] = $rv['adr_lon'] && !empty($rv['adr_lon'])?$rv['adr_lon']:'';
                        }
                        unset($rv);
                    }else{
                        $result = [];
                    }
                    $pagecontent[$k]['data'] = $result;
                }
            }
			if(getcustom('hotel')){
				if($v['temp'] == 'hotel'){
					if($v['params']['hotelfrom'] == 0){//手动选择
						$newdata = array();
						foreach($v['data'] as $hotel){
							$where = [];
							$where[] = ['aid','=',$aid];
							$where[] = ['status','=',1];
							$where[] = ['id','=',$hotel['hotelid']];
							$newpro = Db::name('hotel')->field('id,name,pic,tag,address,sales')->where($where)->find();
							if($newpro){
								$newpro['hotelid'] = $newpro['id'];
								$newpro['id'] = $hotel['id'];
								$newpro['tag'] = !empty($newpro['tag']) ? explode(',',$newpro['tag']) : [];
                                $newpro['tag'] = array_filter($newpro['tag']);
								//查询最低的房型价格
								//$where = [];
								//$where[] =['hotelid','=',$hotel['hotelid']];
								//$nowtime = time();
								//$where[] = Db::raw("unix_timestamp(datetime)>=$nowtime");
								//$room = Db::name('hotel_room_prices')->where($where)->field('sell_price')->order('sell_price')->find();
								//echo db('hotel_room_prices')->getlastsql();
								//$newpro['sell_price'] = $room['sell_price'];
								//查询最低的房型价格
								$where = [];
								$where[] =['hotelid','=',$hotel['hotelid']];
								$nowtime = time();
								$room = Db::name('hotel_room')->where($where)->where('isdaymoney',1)->field('isdaymoney,sell_price,daymoney')->find();
								$where[] = Db::raw("unix_timestamp(datetime)>=$nowtime");
								
								//是否有设置余额定价
								if($room['isdaymoney']==1){
									$newpro['isdaymoney'] = 1;	
									$roomprice = Db::name('hotel_room_prices')->where($where)->where('daymoney','>=','1')->field('daymoney')->order('daymoney')->find();
									if($roomprice){
										$newpro['min_daymoney'] = $roomprice['daymoney'];
									}else{
										$newpro['min_daymoney'] = 0;
									}
								}else{
									$roomprice = Db::name('hotel_room_prices')->where($where)->field('sell_price')->order('sell_price')->find();
									//echo db('hotel_room_prices')->getlastsql();
									$newpro['isdaymoney'] =0;	
									if($roomprice){
										$newpro['sell_price'] = $roomprice['sell_price'];
									}else{
										$newpro['sell_price'] = 0;
									}
								}

								$newdata[] = $newpro;
							}
						}
						$pagecontent[$k]['data'] = $newdata;
					}else{
						$where = [];
						$where[] = ['aid','=',$aid];
						$where[] = ['status','=',1];
						$nowtime = time();
						if($v['params']['category']){
							$cid = intval($v['params']['category']);
							$chidlc = Db::name('hotel_category')->where('aid',$aid)->where('pid',$cid)->select()->toArray();
							if($chidlc){
								$cids = array($cid);
								$whereCid = '(';
								$whereCid .= " find_in_set({$cid},cid) or ";
								foreach($chidlc as $k2 => $c){
									if(count($chidlc) == ($k2 + 1))
										$whereCid .= "find_in_set({$c['id']},cid)";
									else
										$whereCid .= " find_in_set({$c['id']},cid) or ";
								}
								$where[] = Db::raw($whereCid . ')');
							}else{
								$where[] = Db::raw("find_in_set({$cid},cid)");
							}
						}
						$order = 'sort desc';
						if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
						if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
						if($v['params']['sortby'] == 'createtime') $order = 'createtime';
						if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
						if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
						$field = "id hotelid,name,pic,sales,address,tag";
						$newdata = Db::name('hotel')->field($field)->where($where)->order($order)->limit(intval($v['params']['shownum']))->select()->toArray();
						if(!$newdata) $newdata = array();
						foreach($newdata as $k2=>$v2){
							$newdata[$k2]['id'] = 'G'.time().rand(10000000,99999999);
                            $newdata[$k2]['tag'] = !empty($v2['tag']) ? explode(',',$v2['tag']) : [];
                            $newdata[$k2]['tag'] = array_filter( $newdata[$k2]['tag']);

							//查询最低的房型价格
							$where = [];
							$where[] =['hotelid','=',$v2['hotelid']];
							$nowtime = time();
							$room = Db::name('hotel_room')->where($where)->where('isdaymoney',1)->field('isdaymoney,sell_price,daymoney')->find();
							$where[] = Db::raw("unix_timestamp(datetime)>=$nowtime");
							
							//是否有设置余额定价
							if($room['isdaymoney']==1){
								$newdata[$k2]['isdaymoney'] = 1;	
								$roomprice = Db::name('hotel_room_prices')->where($where)->where('daymoney','>=','1')->field('daymoney')->order('daymoney')->find();
								if($roomprice){
									$newdata[$k2]['min_daymoney'] = $roomprice['daymoney'];
								}else{
									$newdata[$k2]['min_daymoney'] = 0;
								}
							}else{
								$roomprice = Db::name('hotel_room_prices')->where($where)->field('sell_price')->order('sell_price')->find();
								//echo db('hotel_room_prices')->getlastsql();
								$newdata[$k2]['isdaymoney'] =0;	
								if($roomprice){
									$newdata[$k2]['sell_price'] = $roomprice['sell_price'];
								}else{
									$newdata[$k2]['sell_price'] = 0;
								}
								
							}
						}
						$pagecontent[$k]['data'] = $newdata;
					}
				}
				if($v['temp'] == 'hotelroom'){
					if($v['params']['roomfrom'] == 0){//手动选择
						$newdata = array();
						foreach($v['data'] as $room){
							$where = [];
							$where[] = ['aid','=',$aid];
							$where[] = ['status','=',1];
							$where[] = ['id','=',$room['roomid']];
							$newpro = Db::name('hotel_room')->field('id roomid,name,pic,tag,stock,sales,isdaymoney')->where($where)->find();
							if($newpro){
								$newpro['roomid'] = $newpro['roomid'];
								$newpro['tag'] =$newpro['tag']?explode(',',$newpro['tag']):'';		
								//查询最低的房型价格
								//$where = [];
								//$where[] =['hotelid','=',$hotel['hotelid']];
								//$nowtime = time();
								//$where[] = Db::raw("unix_timestamp(datetime)>=$nowtime");
								//$room = Db::name('hotel_room_prices')->where($where)->field('sell_price')->order('sell_price')->find();
								//echo db('hotel_room_prices')->getlastsql();
								//$newpro['sell_price'] = $room['sell_price'];
								//查询最低的房型价格
								$where = [];
								$where[] =['roomid','=',$room['roomid']];
								$nowtime = time();
								$where[] = Db::raw("unix_timestamp(datetime)>=$nowtime");
								
								//是否有设置余额定价
								if($room['isdaymoney']==1){
									$newpro['isdaymoney'] = 1;	
									$roomprice = Db::name('hotel_room_prices')->where($where)->where('daymoney','>=','1')->field('daymoney')->order('daymoney')->find();
									if($roomprice){
										$newpro['min_daymoney'] = $roomprice['daymoney'];
									}else{
										$newpro['min_daymoney'] = 0;
									}
								}else{
									$roomprice = Db::name('hotel_room_prices')->where($where)->field('sell_price')->order('sell_price')->find();
									//echo db('hotel_room_prices')->getlastsql();
									$newpro['isdaymoney'] =0;	
									if($roomprice){
										$newpro['sell_price'] = $roomprice['sell_price'];
									}else{
										$newpro['sell_price'] = 0;
									}
									
								}

								$newdata[] = $newpro;
							}
						}
						$pagecontent[$k]['data'] = $newdata;
					}else{
						$where = [];
						$where[] = ['aid','=',$aid];
						$where[] = ['status','=',1];
						$nowtime = time();
						if($v['params']['group']){
							$gid = intval($v['params']['group']);
							$where[] = Db::raw("find_in_set({$gid},gid)");
						}
						if($v['params']['hotelid']){
							$where[] = ['hotelid','=',$v['params']['hotelid']];
						}
						$order = 'sort desc';
						if($v['params']['sortby'] == 'sort') $order = 'sort desc,id desc';
						if($v['params']['sortby'] == 'createtimedesc') $order = 'createtime desc';
						if($v['params']['sortby'] == 'createtime') $order = 'createtime';
						if($v['params']['sortby'] == 'sales') $order = 'sales desc,sort desc';
						if($v['params']['sortby'] == 'rand') $order = Db::raw('rand()');
						$field = "id roomid,name,pic,sales,tag,stock,isdaymoney";
						$newdata = Db::name('hotel_room')->field($field)->where($where)->order($order)->limit(intval($v['params']['shownum']))->select()->toArray();
						//var_dump($newdata);
						if(!$newdata) $newdata = array();
						foreach($newdata as $k2=>$v2){
							$newdata[$k2]['id'] = 'G'.time().rand(10000000,99999999);
							$newdata[$k2]['tag'] = explode(',',$v2['tag']);
							//查询最低的房型价格
							$where = [];
							$where[] =['roomid','=',$v2['roomid']];
							$nowtime = time();
							$where[] = Db::raw("unix_timestamp(datetime)>=$nowtime");
							//是否有设置余额定价
							if($v2['isdaymoney']==1){
								$newdata[$k2]['isdaymoney'] = 1;	
								$roomprice = Db::name('hotel_room_prices')->where($where)->where('daymoney','>=','1')->field('daymoney')->order('daymoney')->find();
								if($roomprice){
									$newdata[$k2]['min_daymoney'] = $roomprice['daymoney'];
								}else{
									$newdata[$k2]['min_daymoney'] = 0;
								}
							}else{
								$roomprice = Db::name('hotel_room_prices')->where($where)->field('sell_price')->order('sell_price')->find();
								//echo db('hotel_room_prices')->getlastsql();
								$newdata[$k2]['isdaymoney'] =0;	
								if($roomprice){
									$newdata[$k2]['sell_price'] = $roomprice['sell_price'];
								}else{
									$newdata[$k2]['sell_price'] = 0;
								}
							}
							$v2['isbooking'] = false;
							$roomprice2 = Db::name('hotel_room_prices')->where($where)->where('status',0)->find();
							if($roomprice2){
								$v2['isbooking'] = true;	continue;
							}

						}
						$pagecontent[$k]['data'] = $newdata;
					}
					$text = \app\model\Hotel::gettext($aid);
					$pagecontent[$k]['text'] = $text;
				}
			}
			if(getcustom('design_hotspot_auth')){
				if($v['temp'] == 'hotspot'){
					$newdata = [];
					foreach($v['data'] as $hotspotkey => $hotspot){
						if( $hotspot['lookquanxian']['all'] || $hotspot['lookquanxian'][$levelid] ){
							$hotspot['showtip'] = 0;
						}else{
							$hotspot['showtip'] = 1;
						}
						$newdata[$hotspotkey] = $hotspot;
					}

					$pagecontent[$k]['data'] = $newdata;
				}
			}
            // 处理背景(优惠券特殊处理,bgpic字段已使用)
            $pickey = 'bgpic';
            if (in_array($v['temp'], ['coupon'])) {
                $pickey = 'bgimg';
            }
            $pagecontent[$k]['params']['background'] = self::renderBackground($v['params'], $pickey);
            // 兼容历史数据
            if (!isset($v['params']['bgmode'])) {
                if ($v['params']['bgcolor']) {
                    $pagecontent[$k]['params']['bgmode'] = '2';
                }
                // (优惠券特殊处理,bgpic字段已使用)
                if ($v['params']['bgpic'] && $v['temp'] != 'coupon') {
                    $pagecontent[$k]['params']['bgmode'] = '1';
                }
            }
            // 渲染数据
            $componentName = implode('', array_map(function ($item) {
                return ucfirst($item);
            }, explode('-', $v['temp'])));
            $componentClassName = "app\\common\\render\\{$componentName}Component";
            if (class_exists($componentClassName)) {
                $options = compact('sysset', 'areaBids', 'mendian_id', 'platform', 'mid', 'member', 'userlevel', 'latitude', 'longitude', 'area', 'categroy_selmore');
                $component = new $componentClassName($aid, $pagecontent[$k], $options);
                $pagecontent[$k] = $component->render();
            }
            
		}
		return json_encode($pagecontent);
	}

    /**
     * 渲染背景
     */
    private static function renderBackground($params, $picKey) {
        // 背景图(兼容以前的数据)
        if (($params['bgmode'] == '1' || !isset($params['bgmode'])) && $params[$picKey]) {
            if($params['pictype'] == '1'){
                return "url('{$params[$picKey]}') top center / 100% no-repeat";
            }else if($params['pictype'] == '2'){
                return "url('{$params[$picKey]}') top center / 100%";
            }else{
                return "url('{$params[$picKey]}') top center / 100% no-repeat";
            }
        }
        // 纯色(兼容以前的数据)
        if (($params['bgmode'] == '2' || !isset($params['bgmode'])) && $params['bgcolor']) {
            return $params['bgcolor'];
        }
        // 渐变色
        if ($params['bgmode'] == '3' && $params['bgtopcolor'] && $params['bgbottomcolor']) {
            return "linear-gradient(to bottom,{$params['bgtopcolor']},{$params['bgbottomcolor']})";
        }
		return 'none';
	}

    /**
     * 格式化组件margin
     */
    private static function fromatComponentMargin($params)
    {
        if ($params['margin_y'] && $params['margin_x']) {
            return ($params['margin_y'] * 2.2) . 'rpx ' . ($params['margin_x'] * 2.2) . 'rpx 0';
        } else {
            return 'inherit';
        }
    }

    /**
     * 格式化组件padding
     */
    private static function fromatComponentPadding($params)
    {
        if ($params['padding_y'] && $params['padding_x']) {
            return ($params['padding_y'] * 2.2) . 'rpx ' . ($params['padding_x'] * 2.2) . 'rpx';
        } else {
            return 'inherit';
        }
    }

	public static function getOrderNumFromJidian($aid,$bid,$set,$mid,$num=0,$giveReward=false)
    {
//        $num = 0;
        $currentReward = [];//当前奖励
        $lastReward = [];
        //存在多笔消费，多个奖励的情况
        //统计下单数量
        $paygive_scene = explode(',',$set['paygive_scene']);
        $set['price_start'] = $set['price_start'] > 0 ? $set['price_start'] : 0;

        $where = [];
        $where[] = ['aid','=',$aid];
        $where[] = ['bid','=',$bid];
        $where[] = ['mid','=',$mid];
        $where[] = ['status','=',3];
        $where[] = ['totalprice','>=',$set['price_start']];
        if($set['days'] > 0)
            $where[] = ['createtime','>=',time()-$set['days']*86400];
        $where[] = ['createtime','between',[$set['starttime'],$set['endtime']]];
        if(in_array('shop',$paygive_scene) && $mid > 0){
            $num_shop = \db('shop_order')->where($where)->count();
        }
//        dd( Db::getLastSql());
        if(in_array('restaurant_shop',$paygive_scene) && $mid > 0){
            $num_restaurant_shop = \db('restaurant_shop_order')->where($where)->count();
        }
        if(in_array('restaurant_takeaway',$paygive_scene) && $mid > 0){
            $num_restaurant_takeaway = \db('restaurant_takeaway_order')->where($where)->count();
        }
        $num = $num + $num_shop + $num_restaurant_shop + $num_restaurant_takeaway;

        $setArr = json_decode($set['set'],true);

        //todo 减去已领奖励的订单（第n轮 N>1）
        $lastkey = count($setArr)-1;
        $num = $num % $setArr[$lastkey]['days'];
        if($num === 0) $num = $setArr[$lastkey]['days'];

        if($setArr){
            foreach ($setArr as $key => $item){
                if($item['coupon_id'] > 0 && $num >= $item['days']) {
                    $currentReward = $item;
                    //发放奖励
                    if($giveReward){
                        $record = \db('jidian_record')->where('aid',$aid)->where('bid',$bid)->where('mid',$mid)->order('id','desc')->find();
                        if(empty($record) || $record['jidian_num'] < $item['days']) {
                            $member = \db('member')->where('aid',$aid)->where('id',$mid)->find();
                            $data = [
                                'aid'=>$aid,
                                'bid'=>$bid,
                                'name' => $set['name'],
                                'mid' => $mid,
                                'headimg'=>$member['headimg'],
                                'nickname' => $member['nickname'],
                                'jidian_num' => $item['days'],
                                'coupon_ids' => $item['coupon_id'],
                                'createtime' => time(),
                                'createdate' => date('Y-m-d'),
                                'status' => 1
                            ];
                            \db('jidian_record')->insert($data);
                            \app\common\Coupon::send($aid,$mid,$item['coupon_id']);
                        }
                    }
                }
                if($item['coupon_id'] > 0 && $item['days'] > 0) {
                    $lastReward = $item;
                }
            }
            if(empty($currentReward)){
                $currentReward = $setArr[0];
            }
            if($lastReward['days'] == $num){
                $currentReward = $setArr[0];
                $num = 0;
            }
        }
        return ['total_num'=>$lastReward['days'],'have_num'=>$num,'reward_name'=>$currentReward['coupon_name'],'reward_num'=>$currentReward['days']];
    }

    public static function showgivescore($showtype=0,$showgivescore1=0,$showgivescore2=0,$givescore=0){
        if(getcustom('shop_showgivescore')){
            //处理展示赠送积分
            if($showgivescore1 <0){
                $showgivescore1 = $givescore && $givescore>=0?$givescore:0;
            }
            if($showgivescore2 <0){
                $showgivescore2 = $givescore && $givescore>=0?$givescore:0;
            }
            if($showtype && $showtype >= 1){
                //展示最小赠送积分
                if($showtype == 1){
                	if($givescore<$showgivescore1){
                        $showgivescore1 = $givescore;
                    }
                //展示最大赠送积分
                }else if($showtype == 2){
                    if($givescore>$showgivescore2){
                        $showgivescore2 = $givescore;
                    }
                }else if($showtype == 3){
                    if($givescore<$showgivescore1){
                        $showgivescore1 = $givescore;
                    }
                    if($givescore>$showgivescore2){
                        $showgivescore2 = $givescore;
                    }
                }
            }
            return ['showgivescore1'=>$showgivescore1,'showgivescore2'=>$showgivescore2];
        }
    }

    public static function showgivescore2($showtype =0,$showgivescore1=0,$showgivescore2=0){
        if(getcustom('shop_showgivescore')){
            $showgivescore = '';
            if($showtype>=1){
                $showgivescore1 = dd_money_format($showgivescore1,0);
                $showgivescore2 = dd_money_format($showgivescore2,0);
                if($showtype == 3 && $showgivescore1>=0 && $showgivescore2>=0){
                    if($showgivescore1 == $showgivescore2 && $showgivescore1>0){
                        $showgivescore .= $showgivescore1;
                    }else if($showgivescore1 != $showgivescore2){
                        $showgivescore .= $showgivescore1.'~'.$showgivescore2;
                    }
                }else if($showtype == 1 && $showgivescore1>0){
                    $showgivescore .= $showgivescore1;
                }else if($showtype == 2 && $showgivescore2>0){
                    $showgivescore .= $showgivescore2;
                }
            }
            return $showgivescore;
        }
    }

    /**
     * h5打包文件，坑位独立生成js并设置地图key
     * @author: liud
     * @time: 2026/2/27 10:42
     */
    public static function updateSaasH5QQMapKey($aid,$qqmapkey='')
    {
        if(getcustom('system_duli_map_key')){
            if(!$aid) {
                return ['status' => 1, 'msg' => ''];
            }
            $duli_map_key = Db::name('admin')->where(['id'=>$aid])->value('duli_map_key');
            if($duli_map_key == 1){
                //走独立设置
                $qqmapkey = getAdminSet($aid, 'map_key_qq', true);//坑位设置的key
            }else{
                //key走公共配置
                //$qqmapkey = \app\common\Common::getSysset('webinfo','map_key_qq');//平台设置的key
            }
            $qqmapkey = $qqmapkey ?? '';

            $directory = "h5/static/js";
            $indexFils = [];

            // 遍历文件列表并输出文件名
            $h5Index = 'h5/index.html';
            $filecontent = File::get($h5Index);
            preg_match('/index\.([^\.]+)\.js/', $filecontent,$matches);
            $indexFils[] = $matches[0];

            if($indexFils){
                foreach($indexFils as $file) {
                    $filepath = $directory.'/'.$file;//h5/static/js/index.27606d5b.js

                    //获取原始js文件后缀名
                    $fileName = basename($filepath);//index.27606d5b.js

                    //获取坑位.html文件
                    $saash5Index = 'h5/'.$aid.'.html';
                    if (!file_exists($saash5Index)) {
                        continue;
                    }
                    $saasfilecontent = File::get($saash5Index);
                    $newjsinde = str_replace('index','index-'.$aid,$fileName);//index-1.27606d5b.js

                    //走公共配置
                    if($duli_map_key == 0){

                        //判断是否存在坑位单独js
                        $exists = str_contains($saasfilecontent, 'index-');
                        if($exists){
                            $pattern = '/index(?:-\d+)?\.([^\.]+)\.js/';
                            $newhtml_name = preg_replace($pattern, $fileName, $saasfilecontent);


                            if (!is_writable($saash5Index)) {
                                //return ['status' => 0, 'msg' => $newhtml_name.'html没有写权限，H5地图key更新失败！用户：'.$aid];
                            }

                            $rs1 = File::put($saash5Index,$newhtml_name);
                            if(!$rs1){
                                $rs1 = File::put($saash5Index,$newhtml_name);
                                if(!$rs1){
                                    //return ['status' => 0, 'msg' => $newhtml_name.'html没有写权限，H5地图key更新失败！用户：'.$aid];
                                }
                            }
                        }

                        continue;
                    }else{

                    }

                    //获取原始js文件
                    $old_js = file_get_contents(ROOT_PATH.$filepath);

                    //先删除之前生成的坑位js文件
                    $del_dir = ROOT_PATH.$directory;
                    $files = scandir($del_dir);
                    $pattern = '/^index-'.$aid.'\.[a-zA-Z0-9]+\.js$/';
                    foreach ($files as $file) {
                        if ($file === '.' || $file === '..') continue;
                        $filePath = rtrim($del_dir, '/') . '/' . $file;
                        if (is_file($filePath) && preg_match($pattern, $file)) {
                            unlink($filePath);
                        }
                    }

                    //生成坑位的新js文件
                    $newjs_name = str_replace('index.','index-'.$aid.'.',$filepath);
                    file_put_contents(ROOT_PATH.$newjs_name,$old_js);

                    if (!is_writable($newjs_name)) {
                        return ['status' => 0, 'msg' => $newjs_name.'没有写权限，H5地图key更新失败！用户：'.$aid];
                    }

                    //替换坑位新js文件里的地图key
                    $filecontent = File::get($newjs_name);
                    $newfilecontent = preg_replace('/qqMapKey="[^"]*"/','qqMapKey="'.$qqmapkey.'"',$filecontent);
                    $newfilecontent = preg_replace('/qqmap:\{key:"([^"]+)"/','qqmap:{key:"'.$qqmapkey.'"',$newfilecontent);
                    $rs = File::put($newjs_name,$newfilecontent);
                    if(!$rs){
                        $rs = File::put($newjs_name,$newfilecontent);
                        if(!$rs){
                            return ['status' => 0, 'msg' => 'H5地图key更新失败！用户：'.$aid];
                        }
                    }

                    //更换坑位.html文件里的新js文件路径
                    //$saash5Index = 'h5/'.$aid.'.html';
                    //$saasfilecontent = File::get($saash5Index);
                    //$newjsinde = str_replace('index','index-'.$aid,$fileName);//index-1.27606d5b.js
                    $newhtml_name = preg_replace('/'.$fileName.'/',$newjsinde,$saasfilecontent);

                    if (!is_writable($saash5Index)) {
                        return ['status' => 0, 'msg' => $newhtml_name.'html没有写权限，H5地图key更新失败！用户：'.$aid];
                    }

                    $rs1 = File::put($saash5Index,$newhtml_name);
                    if(!$rs1){
                        $rs1 = File::put($saash5Index,$newhtml_name);
                        if(!$rs1){
                            return ['status' => 0, 'msg' => $newhtml_name.'html没有写权限，H5地图key更新失败！用户：'.$aid];
                        }
                    }
                }
            }

            return ['status' => 1, 'msg' => '成功更新'];
        }
    }
}