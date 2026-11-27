<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006~2018 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------
use think\facade\Route;

Route::get('think', function () {
    return 'hello,ThinkPHP6!';
});

Route::get('hello/:name', 'index/hello');
//扩展功能在下面扩展下添加
//------------------营销功能-----------------------------
Route::any('DayGive/:function', 'yingxiao.DayGive/:function');
Route::any('TeamSaleYeji/:function', 'yingxiao.TeamSaleYeji/:function');
Route::any('TeamYejiManage/:function', 'yingxiao.TeamYejiManage/:function');
Route::any('OrderCollectReward/:function', 'yingxiao.OrderCollectReward/:function');
Route::any('DataStatistics/:function', 'yingxiao.DataStatistics/:function');

if(getcustom('yx_order_discount_rand')){
    Route::any('OrderDiscountRand/:function', 'yingxiao.OrderDiscountRand/:function');
}
if(getcustom('extend_invite_redpacket')){
    Route::any('InviteRedpacket/:function', 'yingxiao.InviteRedpacket/:function');
}

if(getcustom('yx_score_freeze')){
    Route::any('ScoreFreeze/:function', 'yingxiao.ScoreFreeze/:function');
}
if(getcustom('yx_buy_product_manren_choujiang')){
    Route::any('ManrenChoujiang/:function', 'yingxiao.ManrenChoujiang/:function');
    Route::any('ApiManrenChoujiang/:function', 'yingxiao.ApiManrenChoujiang/:function');
}
if(getcustom('transfer_order_parent_check')){
    Route::any('TransferOrderParentCheckTongji/:function', 'yingxiao.TransferOrderParentCheckTongji/:function');
}
if(getcustom('cps_jutuike_douyin')){
    Route::any('ApiDouyinTuangou/:function', 'yingxiao.ApiDouyinTuangou/:function');
    Route::any('DouyinTuangouCategory/:function', 'yingxiao.DouyinTuangouCategory/:function');
    Route::any('DouyinTuangouProduct/:function', 'yingxiao.DouyinTuangouProduct/:function');
    Route::any('DouyinTuangouSet/:function', 'yingxiao.DouyinTuangouSet/:function');
}
if(getcustom('yx_task')){
    Route::any('Task/:function', 'yingxiao.Task/:function');
    Route::any('TaskLog/:function', 'yingxiao.TaskLog/:function');
}
if(getcustom('teamyeji_pv')){
    Route::any('TeamyejiPv/:function', 'yingxiao.TeamyejiPv/:function');
}

if(getcustom('yx_single_adset')){
    Route::any('AdsetSet/:function', 'yingxiao.AdsetSet/:function');
}
if(getcustom('product_luckyfree')){
    Route::any('ProductLuckyfree/:function', 'yingxiao.ProductLuckyfree/:function');
    Route::any('ApiLuckyfree/:function', 'yingxiao.ApiLuckyfree/:function');
}
if(getcustom('member_recommend_apply_business')){
	Route::any('RecommendApplyBusiness/:function', 'yingxiao.RecommendApplyBusiness/:function');
}
if(getcustom('yx_money_send_hongbao')){
    Route::any('MoneySendHongbaoSysset/:function', 'yingxiao.MoneySendHongbaoSysset/:function');
    Route::any('MoneySendHongbao/:function', 'yingxiao.MoneySendHongbao/:function');
    Route::any('ApiMoneySendHongbao/:function', 'yingxiao.ApiMoneySendHongbao/:function');
    Route::any('MoneySendHongbaoPoster/:function', 'yingxiao.MoneySendHongbaoPoster/:function');
}
if(getcustom('yx_commission_to_lingqiantong')){
    Route::any('CommissionLingqiantong/:function', 'yingxiao.CommissionLingqiantong/:function');
    Route::any('ApiCommissionLingqiantong/:function', 'yingxiao.ApiCommissionLingqiantong/:function');
}
if(getcustom('gold_bean_shop')){
    Route::any('GoldBeanShopCategory/:function', 'yingxiao.GoldBeanShopCategory/:function');
    Route::any('GoldBeanShopProduct/:function', 'yingxiao.GoldBeanShopProduct/:function');
    Route::any('GoldBeanShopCode/:function', 'yingxiao.GoldBeanShopCode/:function');
    Route::any('GoldBeanShopOrder/:function', 'yingxiao.GoldBeanShopOrder/:function');
    Route::any('GoldBeanShopPoster/:function', 'yingxiao.GoldBeanShopPoster/:function');
    Route::any('GoldBeanShopSet/:function', 'yingxiao.GoldBeanShopSet/:function');
    Route::any('ApiGoldBeanShop/:function', 'yingxiao.ApiGoldBeanShop/:function');
}
if(getcustom('yx_channels_baoguang_business')){
    Route::any('BaoguangBusinessSet/:function', 'yingxiao.BaoguangBusinessSet/:function');
}
if(getcustom('yx_xiaofei_cashback')){
    Route::any('XiaofeiCashback/:function', 'yingxiao.XiaofeiCashback/:function');
    Route::any('XiaofeiCashbackSet/:function', 'yingxiao.XiaofeiCashbackSet/:function');
    Route::any('ApiXiaofeiCashback/:function', 'yingxiao.ApiXiaofeiCashback/:function');
}
if(getcustom('yx_collage_jiqiren')){
    Route::any('CollageJiqiren/:function', 'yingxiao.CollageJiqiren/:function');
}
if(getcustom('yx_productlimitbuy')){
    Route::any('ProductlimitbuyActivity/:function', 'yingxiao.ProductlimitbuyActivity/:function');
}
if(getcustom('yx_lucky_three')){
    Route::any('LuckyThree/:function', 'yingxiao.LuckyThree/:function');
    Route::any('ApiLuckyThree/:function', 'yingxiao.ApiLuckyThree/:function');
}
//--------------------------扩展功能------------------------------------
if(getcustom('extend_certificate')){
    Route::any('CertificateList/:function', 'extend.CertificateList/:function');
    Route::any('CertificateCategory/:function', 'extend.CertificateCategory/:function');
    Route::any('CertificateJob/:function', 'extend.CertificateJob/:function');
    Route::any('CertificateEducation/:function', 'extend.CertificateEducation/:function');
}
if(getcustom('supply_zhenxin')){
    Route::any('SupplyZhenxinProduct/:function', 'extend.SupplyZhenxinProduct/:function');
    Route::any('SupplyZhenxinSet/:function', 'extend.SupplyZhenxinSet/:function');
}
if(getcustom('extend_linghuoxin')){
    Route::any('LinghuoxinSet/:function', 'extend.LinghuoxinSet/:function');
}
if(getcustom('extend_jingling')){
    Route::any('JinglingSet/:function', 'extend.JinglingSet/:function');
}
if(getcustom('pay_allinpay')){
    Route::any('AllinpayYunstSet/:function', 'extend.AllinpayYunstSet/:function');
}
if(getcustom('mobile_admin_qrcode_variable_maidan')){
    Route::any('BindQrcodeVar/:function', 'extend.BindQrcodeVar/:function');
}
if(getcustom('form_tan')){
    Route::any('FormTanSet/:function', 'extend.FormTanSet/:function');
    Route::any('FormTan/:function', 'extend.FormTan/:function');
    Route::any('ApiFormTan/:function', 'extend.ApiFormTan/:function');
}
if(getcustom('extend_elecalbum')){
    Route::any('Elecalbum/:function', 'extend.Elecalbum/:function');
}
if(getcustom('extend_exchange_card')){
    Route::any('ExchangeCard/:function', 'extend.ExchangeCard/:function');
    Route::any('ExchangeCardCategory/:function', 'extend.ExchangeCardCategory/:function');
    Route::any('ApiExchangeCard/:function', 'extend.ApiExchangeCard/:function');
}
if(getcustom('extend_exchange_card_new')){
    Route::any('ExchangeCardNew/:function', 'extend.ExchangeCardNew/:function');
    Route::any('ExchangeCardNewCategory/:function', 'extend.ExchangeCardNewCategory/:function');
    Route::any('ApiExchangeCardNew/:function', 'extend.ApiExchangeCardNew/:function');
}
if(getcustom('extend_hanglvfeike')){
    Route::any('HanglvfeikeStation/:function', 'extend.HanglvfeikeStation/:function');
    Route::any('HanglvfeikeOrder/:function', 'extend.HanglvfeikeOrder/:function');
    Route::any('HanglvfeikeOrderRefund/:function', 'extend.HanglvfeikeOrderRefund/:function');
    Route::any('HanglvfeikeAirline/:function', 'extend.HanglvfeikeAirline/:function');
    Route::any('HanglvfeikeSet/:function', 'extend.HanglvfeikeSet/:function');
}
if(getcustom('water_tongyuan')){
    Route::any('WaterTongyuanCard/:function', 'extend.WaterTongyuanCard/:function');
    Route::any('WaterTongyuanDevice/:function', 'extend.WaterTongyuanDevice/:function');
    Route::any('WaterTongyuanSet/:function', 'extend.WaterTongyuanSet/:function');
    Route::any('ApiWaterTongyuan/:function', 'extend.ApiWaterTongyuan/:function');
    Route::any('WaterTongyuanCallback/:function', 'extend.WaterTongyuanCallback/:function');
}
if(getcustom('yuefeng_water')){
    Route::any('YuefengWaterSet/:function', 'extend.YuefengWaterSet/:function');
    Route::any('YuefengWaterDevice/:function', 'extend.YuefengWaterDevice/:function');
    Route::any('YuefengWaterCard/:function', 'extend.YuefengWaterCard/:function');
    Route::any('YuefengWaterPackage/:function', 'extend.YuefengWaterPackage/:function');
    Route::any('YuefengWaterCardApply/:function', 'extend.YuefengWaterCardApply/:function');
    Route::any('YuefengWaterCardTemplate/:function', 'extend.YuefengWaterCardTemplate/:function');
    Route::any('YuefengWaterOrder/:function', 'extend.YuefengWaterOrder/:function');
    Route::any('YuefengWaterCallback/:function', 'extend.YuefengWaterCallback/:function');
    Route::any('ApiYuefengWater/:function', 'extend.ApiYuefengWater/:function');
}
if(getcustom('extend_zhiyoubao_theater')){
    Route::any('ZhiyoubaoShow/:function', 'extend.ZhiyoubaoShow/:function');
    Route::any('ZhiyoubaoPerform/:function', 'extend.ZhiyoubaoPerform/:function');
    Route::any('ZhiyoubaoOrder/:function', 'extend.ZhiyoubaoOrder/:function');
    Route::any('ZhiyoubaoOrderRefund/:function', 'extend.ZhiyoubaoOrderRefund/:function');
    Route::any('ZhiyoubaoRaiseprice/:function', 'extend.ZhiyoubaoRaiseprice/:function');
    Route::any('ZhiyoubaoSet/:function', 'extend.ZhiyoubaoSet/:function');
}
if(getcustom('meituan_xinyoujie')){
    Route::any('MeituanSupplieProduct/:function', 'extend.MeituanSupplieProduct/:function');
    Route::any('MeituanProduct/:function', 'extend.MeituanProduct/:function');
    Route::any('MeituanPriceStrategy/:function', 'extend.MeituanPriceStrategy/:function');
    Route::any('MeituanOrder/:function', 'extend.MeituanOrder/:function');
    Route::any('MeituanSet/:function', 'extend.MeituanSet/:function');
    Route::any('MeituanScenicSpot/:function', 'extend.MeituanScenicSpot/:function');
}
if(getcustom('supply_yongsheng')){
	Route::any('SupplyYongshengProduct/:function', 'extend.SupplyYongshengProduct/:function');
    Route::any('SupplyYongshengOrder/:function', 'extend.SupplyYongshengOrder/:function');
    Route::any('SupplyYongshengSet/:function', 'extend.SupplyYongshengSet/:function');
}
if(getcustom('extend_advertising')){
    Route::any('Advertising/:function', 'extend.Advertising/:function');
}
if(getcustom('extend_tencent_qian')){
    Route::any('TencentQian/:function', 'extend.TencentQian/:function');
}

Route::any('WxProxyverify/:function', 'extend.WxProxyverify/:function');
Route::any('Ewaybill/:function', 'extend.Ewaybill/:function');
Route::any('EwaybillSet/:function', 'extend.EwaybillSet/:function');
if(getcustom('lot_device')){
    Route::any('LotDeviceCategory/:function', 'extend.LotDeviceCategory/:function');
    Route::any('LotDevice/:function', 'extend.LotDevice/:function');
    Route::any('LotDeviceOrder/:function', 'extend.LotDeviceOrder/:function');
    Route::any('LotDeviceSet/:function', 'extend.LotDeviceSet/:function');
    Route::any('ApiLotDevice/:function', 'extend.ApiLotDevice/:function');
    Route::any('ApiLotDeviceForward/:function', 'extend.ApiLotDeviceForward/:function');
}
// 闯关购
if(getcustom('yx_challenge_buy')){
    Route::any('ChallengeBuy/:function', 'yingxiao.ChallengeBuy/:function');
    Route::any('ChallengeBuyGame/:function', 'yingxiao.ChallengeBuyGame/:function');
    Route::any('ApiChallengeBuy/:function', 'yingxiao.ApiChallengeBuy/:function');
}
if(getcustom('extend_supply_center')){
    Route::any('SupplyCenterProduct/:function', 'extend.SupplyCenterProduct/:function');
    Route::any('SupplyCenterOrder/:function', 'extend.SupplyCenterOrder/:function');
    Route::any('SupplyCenterProductRaiseprice/:function', 'extend.SupplyCenterProductRaiseprice/:function');
}
if(getcustom('supply_qidingdong')){
    Route::any('SupplyQidingdongProduct/:function', 'extend.SupplyQidingdongProduct/:function');
    Route::any('SupplyQidingdongCategory/:function', 'extend.SupplyQidingdongCategory/:function');
    Route::any('SupplyQidingdongBrand/:function', 'extend.SupplyQidingdongBrand/:function');
    Route::any('SupplyQidingdongOrder/:function', 'extend.SupplyQidingdongOrder/:function');
    Route::any('SupplyQidingdongRaiseprice/:function', 'extend.SupplyQidingdongRaiseprice/:function');
    Route::any('SupplyQidingdongSet/:function', 'extend.SupplyQidingdongSet/:function');
}
Route::any('KdniaoExpress/:function', 'extend.KdniaoExpress/:function');
if(getcustom('recharge_card')){
    Route::any('RechargeCard/:function', 'extend.RechargeCard/:function');
    Route::any('RechargeCardCategory/:function', 'extend.RechargeCardCategory/:function');
    Route::any('ApiRechargeCard/:function', 'extend.ApiRechargeCard/:function');
}

// AI生成模块
Route::any('AiModel/:function', 'extend.ai.AiModel/:function');
Route::any('AiProvider/:function', 'extend.ai.AiProvider/:function');
Route::any('AiSet/:function', 'extend.ai.AiSet/:function');
Route::any('ApiAi/:function', 'extend.ai.ApiAi/:function');
Route::any('AiToken/:function', 'extend.ai.AiToken/:function');
//Route::any('ApiAiToken/:function',     'extend.ai.ApiAiToken/:function');
Route::any('AiRefImage/:function', 'extend.ai.AiRefImage/:function');

Route::any('ApiAdminAiToken/:function','extend.ai.ApiAdminAiToken/:function');

// ===== api.eivie.cn v1 对外服务网关（M0 骨架；apiv1_module 开关默认关闭，回滚=移除 flag）=====
if(getcustom('apiv1_module')){
    Route::group('v1', function () {
        Route::get('ping', 'v1.Index/ping'); // 健康检查（网关链路自检：租户绑定/限流/身份注入）
        // M1 认证核心（已随 M6 交付）
        Route::post('auth/sms/send',     'v1.Auth/smsSend');
        Route::post('auth/register',     'v1.Auth/register');
        Route::post('auth/login',        'v1.Auth/login');
        Route::post('auth/token/refresh','v1.Auth/tokenRefresh');
        Route::post('auth/logout',       'v1.Auth/logout');
        Route::post('auth/wxlogin',      'v1.Auth/wxlogin');
        Route::post('auth/password/reset','v1.Auth/passwordReset');
        // M1 用户（M6 随附 + M1 补齐）
        Route::get('user/profile',       'v1.User/profile');
        Route::put('user/profile',       'v1.User/update');
        Route::put('user/password',      'v1.User/changePassword');
        // M6 多商户域
        Route::post('business/register',     'v1.Business/register');
        Route::get('business/apply/status',  'v1.Business/applyStatus');
        Route::post('business/login',        'v1.Business/login');
        Route::get('business/profile',       'v1.Business/profile');
        Route::put('business/profile',       'v1.Business/update');
        Route::get('member/levels',          'v1.Member/levels');
        Route::post('member/levelup',        'v1.Member/levelup');
        // 待后续里程碑：M2 vip/*；M3 pay/refund；M4 bills/invoices
    })->middleware([\app\middleware\apiv1\Gateway::class]);
}
