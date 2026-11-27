<template>
<view class="container">
	<block v-if="isload">
		<scroll-view @scroll="scroll" :scrollIntoView="scrollToViewId" :scrollTop="scrollTop" :scroll-y="true" class="scr" style="height:100%;" :style="intotype && intotype=='pc'?'':'overflow:scroll'">
      <view id="scroll_view_tab0">
        <!-- 定制：如果没有主图和视频，则商品头图不显示，页面整体上移 -->
        <block v-if="shopset.show_header_pic !== 0 ">
          <view class="swiper-container" v-if="isplay==0">
            <swiper class="swiper" :indicator-dots="false" :autoplay="true" :interval="5000" @change="swiperChange"   :current="current" :style="{ height: swiperHeight + 'px' }">
              <block v-for="(item, index) in product.pics" :key="index">
                <swiper-item class="swiper-item">
                  <view v-if="show_image == 1" class="filter-background"></view>
                  <view class="swiper-item-view" :id="'content-wrap' + index" :style="{ height: swiperHeight + 'px' }">
                    <image class="img" :src="item" mode="widthFix" @tap="previewImage" :data-urls="product.pics" :data-url="item" @load="loadImg"  />
                  </view>
                </swiper-item>
              </block>
            </swiper>
            <view class="imageCount" v-if="product.diypics" @tap="goto" :data-url="'/pagesExt/shop/diylight?id='+product.id" style="bottom: 92rpx; width: 140rpx;">自助试灯</view>
            <view class="imageCount">{{current+1}}/{{(product.pics).length}}</view>
            <block v-if="product.video && show_image == 0">
              <block v-if="product.video_type==1" >
                <view v-if="product.video_feedtype==1"  class="wxfeedvideo">
                  <view class="videop"><image class="playicon" :src="pre_url+'/static/img/video.png'"/><view class="txt">播放视频</view></view>
                  <!-- #ifdef MP-WEIXIN  -->
                  <channel-video class="feedvideo" :feed-token="product.video_feedtoken" :feed-id="product.video_feedid" :finder-user-name="product.video_finderuser" ></channel-video>
                  <!-- #endif -->
                </view>
                <view v-if="product.video_feedtype==0" @tap="goto" :data-url="product.video" class="provideo">
                  <image :src="pre_url+'/static/img/video.png'"/><view class="txt">查看视频</view>
                </view>
              </block>
              <view v-if="product.video_type==0" class="provideo" @tap="payvideo">
                <image :src="pre_url+'/static/img/video.png'"/><view class="txt">{{product.video_duration}}</view>
              </view>
            </block>
          </view>
        </block>
        <view class="videobox" v-if="isplay==1">
          <video :autoplay="true" class="video" id="video" :initial-time="initialTime" :src="product.video" :muted="mutedStatus" :show-mute-btn="showMuteBtnStatus"></video>
          <view class="parsevideo" @tap="parsevideo">退出播放</view>
        </view>

        <view class="header">
          <block v-if="!custom.product_detail_special || (custom.product_detail_special && shopset.show_product_name)">
            <block v-if="product.price_type != 1 || product.min_price > 0">
              <view v-if="sysset.price_show_type=='0' || !sysset.price_show_type ">
                <!-- 定制的显示方式：字号 颜色等 -->
                <view v-if="custom.show_price">
                  <view class="price_share custom_price" v-if="shopset.hide_cost==0 || shopset.hide_sellprice==0">
                    <view>
                      <view class="price price-row2" v-if="shopset.hide_cost==0" :style="{color:shopset.cost_color?shopset.cost_color:t('color1')}"><text :style="{color:shopset.cost_color?shopset.cost_color:t('color1')}"><text class="custom_price_tag">{{shopset.cost_name?shopset.cost_name:'成本价：￥'}}</text>{{product.cost_price}}</text></view>
                      <view class="price price-row1" v-if="shopset.hide_sellprice==0">
                        
                        <view class="flex-s" v-if="sell_price" :style="{color:shopset.sellprice_color?shopset.sellprice_color:t('color1')}">
                          <text class="custom_price_tag" >{{shopset.sellprice_name?shopset.sellprice_name:'￥'}}</text>{{sell_price}}</text>
                          <text v-if="product.price_show && product.price_show_text" style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{product.price_show_text}}</text>
                        </view>
                        <view class="flex-s" v-else :style="{color:shopset.sellprice_color?shopset.sellprice_color:t('color1')}">
                          <text class="custom_price_tag" >{{shopset.sellprice_name?shopset.sellprice_name:'￥'}}</text>{{product.min_price}}<text v-if="product.max_price!=product.min_price">-{{product.max_price}}</text><text v-if="product.product_unit">/{{product.product_unit}}</text>
                          <text v-if="product.price_show && product.price_show_text" style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{product.price_show_text}}</text>
                        </view>
                        <view class="market_price" v-if="product.market_price*1 > product.sell_price*1">￥{{product.market_price}}<text v-if="product.max_price!=product.min_price">起</text></view>
                      </view>
                    </view>
                  </view>
                </view>
                <!-- 系统默认显示方式 -->
                <view v-else>
                  <view class="price_share">
                    <!-- 价格 -->
                    <view class="price">
                      <view class="f1 flex-s" :style="{color:t('color1')}">
                        <block v-if="showprice_dollar && product.usdmin_price !=0">
                          <view style="margin-right:20rpx;"><text style="font-size:36rpx">$</text>{{product.usdmin_price}}<text v-if="product.usdmax_price!=product.usdmin_price">-{{product.usdmax_price}}</text></view>
                          <view style="font-size: 40rpx;"><text style="font-size:32rpx">￥</text>{{product.min_price}}<text v-if="product.max_price!=product.min_price">-{{product.max_price}}</text></view>
                          <text v-if="product.price_show && product.price_show_text" style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{product.price_show_text}}</text>
                        </block>
                        <block v-else>
                          <block  v-if="custom.product_guige_showtype && shopset.show_guigetype==2">
                            <text style="font-size:36rpx">￥</text>{{sell_price}}
                          </block>
                          <block v-else>
                            <text style="font-size:36rpx">￥</text>{{product.min_price}}
                            <text v-if="product.max_price!=product.min_price">-{{product.max_price}}</text>	
                            <text v-if="product.product_unit">/{{product.product_unit}}</text>
                            <text v-if="product.price_show && product.price_show_text" style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{product.price_show_text}}</text>
                            <text v-if="!isNull(product.min_service_fee) && product.service_fee_switch && product.service_fee > 0" style="font-size: 38rpx;">+{{product.min_service_fee}}
                            <text v-if="!isNull(product.max_service_fee) && product.max_service_fee!=product.min_service_fee">-{{product.max_service_fee}}</text>{{t('服务费')}}</text>
                            <text v-if="!isNull(product.freezemoney_price) && product.freezemoney_price>0">+{{product.freezemoney_price}}{{t('冻结资金')}}</text>
                          </block>
                        </block>
                        <block v-if="show_money_price">
                          <view class="moneyprice" :style="'color:'+t('color1')+';background:rgba('+t('color1rgb')+',0.2)'">{{t('余额')}}</view>	
                        </block>
                      </view>
                      <!-- 营销标签 -->
                      <!-- <view class="yingxiao_tag" v-if="product.yingxiao_tag && product.yingxiao_tag.content">
                        {{product.yingxiao_tag.content}}
                        <view class="jiantou"></view>
                      </view> -->
                      <!-- 营销标签 end-->
                      <view class="f2" v-if="product.market_price*1 > product.sell_price*1">￥{{product.market_price}}<text v-if="product.max_price!=product.min_price">起</text></view>
                      <!--成本价范围-->
                      <view class="f2" v-if="product.product_show_costprice_fanwei == 1" style="text-decoration:none !important;">￥{{product.cost_price_fanwei}}</view>
                    </view>
                  </view>
                </view>
                <!-- 商品处显示会员价 -->
                <view v-if="product.price_show && product.price_show == 1" style="line-height: 50rpx;">
                  <text style="font-size:30rpx">￥{{product.sell_putongprice}}</text>
                </view>
                <view v-if="product.priceshows && product.priceshows.length>0">
                  <view v-for="(item,index) in product.priceshows" style="line-height: 50rpx;">
                    <text style="font-size:30rpx">￥{{item.sell_price}}</text>
                    <text style="margin-left: 15rpx;font-size: 24rpx;font-weight: 400;">{{item.price_show_text}}</text>
                  </view>
                </view>
              </view>
              <!-- <view v-if="product.ictips" :style="'color:'+t('color1')+';line-height: 50rpx;'">{{product.ictips}}</view> -->
              <view v-if="sysset.price_show_type=='2' || sysset.price_show_type=='1'">
                <view v-if="product.is_vip=='1'">
                  <view class="flex" v-if="product.lvprice == '1'">
                    <view class="member flex" :style="'border-color:' + t('color1')">
                      <view :style="{background:t('color1')}" class="member_lable flex-y-center">{{product.level_name}}</view>
                      <view :style="'color:' + t('color1')" class="member_value">
                        <text :style="product.lvprice == '1'?'font-size:36rpx':'font-size:26rpx'">￥</text>
                        <text :style="product.lvprice == '1'?'font-size:50rpx':'font-size:26rpx'">{{product.sell_price || 0}}</text>
                      </view>
                    </view>
                  </view>
                  <view class="price_share" style="height: auto;">
                    <view class="price">
                      <view class="f1 flex-s" :style="{color:t('color1')}">
                        <block v-if="showprice_dollar &&usdmin_price">
                          <view style="margin-right:20rpx;"><text style="font-size:30rpx" v-if="product.usdmin_price">$</text>{{product.usdmin_price}}<text v-if="product.usdmax_price!=product.usdmin_price">-{{product.usdmax_price}}</text></view>
                          <view style="font-size: 44rpx;"><text style="font-size:22rpx">￥</text>{{product.min_price}}<text v-if="product.max_price!=product.min_price">-{{product.max_price}}</text></view>
                        </block>
                        <block v-else>
                          <text>
                            <text :style="product.lvprice == '1'?'font-size:26rpx':'font-size:36rpx'">￥</text>
                            <text :style="product.lvprice == '1'?'font-size:26rpx':'font-size:50rpx'">{{product.min_price}}</text>
                          </text>
                        </block>
                        <block v-if="show_money_price">
                          <view class="moneyprice" :style="'color:'+t('color1')+';background:rgba('+t('color1rgb')+',0.2)'">{{t('余额')}}</view>	
                        </block>
                      </view>
                    </view>
                  </view>
                </view>
                <view v-if="product.is_vip=='0'">
                  <view class="price_share">
                    <view class="price">
                      <view class="f1 flex-s" :style="{color:t('color1')}">
                        <block v-if="showprice_dollar">
                          <view style="margin-right:20rpx;"><text style="font-size:36rpx">$</text>{{product.usdmin_price}}<text v-if="product.usdmax_price!=product.usdmin_price">-{{product.usdmax_price}}</text></view>
                          <view>
                            <text style="font-size:32rpx">￥</text>
                            <text style="font-size: 40rpx;">{{product.min_price}}</text>
                            <text v-if="product.max_price!=product.min_price">-{{product.max_price}}</text></view>
                        </block>
                        <block v-else>
                          <text>
                            <text style="font-size:36rpx">￥</text>
                            <text style="font-size:50rpx">{{product.min_price}}</text>
                          </text>
                        </block>
                        <block v-if="show_money_price">
                          <view class="moneyprice" :style="'color:'+t('color1')+';background:rgba('+t('color1rgb')+',0.2)'">{{t('余额')}}</view>	
                        </block>
                      </view>
                      <view class="f2" v-if="product.market_price*1 > product.sell_price*1">￥{{product.market_price}}<text v-if="product.max_price!=product.min_price">起</text></view>
                      <!--成本价范围-->
                      <view class="f2" v-if="product.product_show_costprice_fanwei == 1" style="text-decoration:none !important;">￥{{product.cost_price_fanwei}}</view>
                    </view>
                  </view>
                  <view class="flex" v-if="sysset.price_show_type=='2' &&  product.lvprice ==1 ">
                    <view class="member flex" :style="'border-color:' + t('color1')">
                      <view :style="{background:t('color1')}" class="member_lable flex-y-center">{{product.level_name}}</view>
                      <view :style="'color:' + t('color1')" class="member_value">
                        <text style="font-size:26rpx">￥</text>
                        <text style="font-size:26rpx">{{product.vip_price}}</text>
                      </view>
                    </view>
                  </view>
                </view>
              </view>
              
              <!-- <view class="sales_stock" v-if="product.yuanbao" style="margin: 0;font-size: 26rpx;margin-bottom: 10rpx;">
                <view class="f2">元宝价：{{product.yuanbao}}</view>
              </view> -->
              <!-- <view class="sales_stock" v-if="!isNull(product.tiedan_price) && product.tiedan_price>0" style="margin: 0;font-size: 26rpx;margin-bottom: 10rpx;">
                <view class="f2">{{t('贴单费')}}：￥{{product.tiedan_price}}</view>
              </view> -->
              

              <view class="title">
                <!-- <view v-if="product.categoryDetailpics" style="display: flex;flex-wrap: wrap;">
                  <block v-for="(item,index) in product.categoryDetailpics" >
                    <image :src="item" mode="heightFix" style="height:80rpx;margin-right: 10rpx;margin-bottom: 10rpx;"></image>
                  </block>
                </view>
                <block v-if="product.labels && product.labels.length>0 ">
                  <view v-for="(item,index) in product.labels" class="shop_label" :style="'color:'+product.labelcolor+';background-color:'+product.labelbgcolor">
                  {{item.name}}
                  </view>
                </block> -->
                {{product.name}}
              </view>
            </block>
          </block>
          <view class="sellpoint" v-if="product.sellpoint"  @tap="copy1" >{{product.sellpoint}}</view>


          <!-- <view style="margin:20rpx 0;color:#333;font-size:22rpx" v-if="product.balance_price > 0">首付款<text v-if="product.presell_swell_money && product.presell_swell_money>0">定金</text>金额：{{product.advance_price}}元，尾款金额：{{product.balance_price}}元</view> -->
        </view>
        <!-- 分期 -->
        <view class="choose-fenqi" v-if="product.product_type == 5">
          <view class="f0">分期</view>
          <view class="fenqi-info-view">
            <view class="commission-fenqi" :style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}">不分期购买商品包含{{product.fenqigive_couponnum}}张{{t('优惠券')}}</view>
            <view class="fenqi-list-view">
              <scroll-view scroll-x style="white-space: nowrap;width: 100%;">
                <block v-for="(item,index) in product.fenqi_data">
                  <view class="fenqi-options">
                    <view class="fenqi-num">
                      <text>{{item.fenqi_num}}期</text>
                      <text class="fenqi-bili" v-if="item.fenqi_num_ratio">支付比例{{item.fenqi_num_ratio}}%</text>
                    </view>
                    <view class='fenqi-give' v-if="item.fenqi_give_num">包含{{item.fenqi_give_num}}张{{t('优惠券')}}</view>
                    <view class='fenqi-give' v-else>无赠送{{t('优惠券')}}</view>
                  </view>
                </block>
              </scroll-view>
            </view>
          </view>
        </view>
        <!-- 推广标签 -->
        <!-- <view class="promotion-tag" v-if="shopset && shopset.show_promotion_tag">
          <view class="promotion-tag-box" :style="{color:t('color1')}">
            <view class="pro-tag" v-if="product && product.tag_commission_rate">{{t('佣金')}}率：<text>{{product.tag_commission_rate}}</text></view>
            <view class="pro-tag" v-if="product && product.tag_commission">预估{{t('佣金')}}：<text>￥{{product.tag_commission}}</text></view>
            <view class="pro-tag" v-if="product && product.tag_upgrade_money">{{t('升级多赚')}}：<text>￥{{product.tag_upgrade_money}}</text></view>
          </view>
        </view> -->
        <!-- END 推广标签 -->

        <block >
          <block v-if="(!custom.product_detail_special || (custom.product_detail_special && shopset.show_guige)) && dgprodata ==''">
            <view class="choose" data-btntype="2">
              <view class="f0">规格</view>
              <view class="f1 flex1">
                {{product.snapshot_ggname}} X {{product.snapshot_ggnum}}
              </view>
              <!-- <image class="f2" :src="pre_url+'/static/img/arrowright.png'"/> -->
            </view>
          </block>
        </block>
        
        <!-- <view class="cuxiaodiv" v-if="product.givescore">
          <view class="cuxiaopoint">
            <view class="f0">送{{t('积分')}}</view>
            <view class="f1" style="font-size:26rpx">购买可得{{t('积分')}}{{product.givescore}}个</view>
          </view>
        </view>
        <view class="cuxiaodiv" v-if="product.give_commission_max > 0">
          <view class="cuxiaopoint">
            <view class="f0">送{{t('佣金上限')}}</view>
            <view class="f1" style="font-size:26rpx">购买可得{{t('佣金上限')}}{{product.give_commission_max}}</view>
          </view>
        </view> -->
        
        <view class="cuxiaodiv" v-if="cuxiaolist.length>0 || couponlist.length>0 || fuwulist.length>0 || product.discount_tips!='' || product.presell_earnest_money">
          <view class="fuwupoint cuxiaoitem" v-if="fuwulist.length>0">
            <view class="f0">服务</view>
            <view class="f1" @tap="showfuwudetail">
              <view class="t" v-for="(item, index) in fuwulist" :key="index">{{item.name}}</view>
            </view>
            <view class="f2" @tap="showfuwudetail">
              <image :src="pre_url+'/static/img/arrow-point.png'" mode="widthFix"/>
            </view>
          </view>
          
          <!-- <view class="cuxiaopoint cuxiaoitem" v-if="product.presellmsg" style="color:red;">
            <view class="f0">定金</view>
            <view class="f1">{{product.presellmsg}}</view>
          </view> -->
        </view>
        <view v-if="showfuwudialog" class="popup__container">
          <view class="popup__overlay" @tap.stop="hidefuwudetail"></view>
          <view class="popup__modal">
              <view class="popup__title">
                <text class="popup__title-text">服务</text>
                <image :src="pre_url+'/static/img/close.png'" class="popup__close" style="width:36rpx;height:36rpx" @tap.stop="hidefuwudetail"/>
              </view>
              <view class="popup__content">
                <view v-for="(item, index) in fuwulist" :key="index" class="service-item">
                  <view class="fuwudialog-content">
                    <view class="f1">{{item.name}}</view>
                    <text class="f2">{{item.desc}}</text>
                  </view>
                </view>
              </view>
          </view>
        </view>
      </view>

      <view id="scroll_view_tab2">
        <!-- <view v-if="product.choujiang && product.choujiang.custom_text">
          <view class="choujiangtext" :style="'background:'+product.choujiang.text_bgcolor+';color:'+product.choujiang.text_color">{{product.choujiang.custom_text}}</view>
        </view> -->

        <block v-if="!isEmpty(product.paramdata)">
          <view class="detail_title"><view class="t1"></view><view class="t2"></view><view class="t0">商品参数</view><view class="t2"></view><view class="t1"></view></view>
          <view style="background:#fff;padding:20rpx 40rpx;" class="paraminfo">
            <view v-for="(item, index) in product.paramdata" class="paramitem">
              <view class="f1">{{index}}</view>
              <view class="f2">{{item}}</view>
            </view>
          </view>
        </block>
        
        <view v-if="shopset.prodetailtitle_type && shopset.prodetailtitle_type==1" class="detail_title"><view class="t1"></view><view class="t2"></view><view class="t0">{{shopset.prodetailtitle_value}}</view><view class="t2"></view><view class="t1"></view></view>
        <view v-else-if="shopset.prodetailtitle_type && shopset.prodetailtitle_type==2" class="detail_title"><image :src="shopset.prodetailtitle_value" mode="heightFix" style="height:60rpx"/></view>
        <view v-else-if="shopset.prodetailtitle_type && shopset.prodetailtitle_type==3"></view>
        <view v-else class="detail_title"><view class="t1"></view><view class="t2"></view>
        
        <view class="t0">商品描述</view><view class="t2"></view><view class="t1"></view></view>
        <view class="detail">
          <dp :pagecontent="pagecontent"></dp>
          <image v-if="bottomImg" class="bottomimg" :src="bottomImg" mode="widthFix" />
        </view>
      </view>
      <view style="width:100%;height:140rpx;"></view>
		</scroll-view>

		<view class="scrolltop" v-show="scrolltopshow" @tap="changetoptab" data-index="0"><image class="image" :src="pre_url+'/static/img/gotop.png'"/></view>
	</block>
	<loading v-if="loading"></loading>
	<dp-tabbar :opt="opt" @getmenuindex="getmenuindex"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
	<wxxieyi></wxxieyi>
</view>
</template>

<script>
var app = getApp();
var interval = null;

export default {
	data() {
		return {
			opt:{},
			loading:false,
	    isload: false,
			menuindex:-1,
			pre_url: app.globalData.pre_url,
			textset:{},
			isload:false,
			btntype:1,
			current: 0,
			isplay: 0,
			showcuxiaodialog: false,
			showfuwudialog:false,
			business: "",
			product: [],
			cuxiaolist: "",
			couponlist: "",
			fuwulist: [],
			pagecontent: "",
			shopset: {},
			sysset:{},
			custom:{},
			title: "",
			bboglist: "",
			sharepic: "",
			sharetypevisible: false,
			showposter: false,
			posterpic: "",
			scrolltopshow: false,
			kfurl:'',
			showLinkStatus:false,
			showjiesheng:0,
			is_member_auto_addlogin:0,
			tjdatalist:[],
			showtoptabbar:0,
			toptabbar_show:0,
			toptabbar_index:0,
	    scrollToViewId: "",
			scrollTop:0,
			scrolltab0Height:0,
			scrolltab1Height:0,
			scrolltab2Height:0,
			scrolltab3Height:0,
			xcx_scheme:false,
			showScheme:false,
			schemeurl:'',
			showprice_dollar:false,
			show_money_price:false,
			//自提商品门店显示
			showNearbyMendian:false,
			longitude: '',
			latitude: '',
			mendianids:[],
			mendian:{},
			mendian_id:0,
			//自提商品门店显示
			commentposition:0,//评论显示位置
			swiperHeight: '',
			sell_price:0,
			isloadAd:0,
			shopdetail_menudataList:[],
			bottomImg:'',//公共底部图片
			dgprodata:'',//商品柜带购买参数
			purchaseOrderShow:false, //采购单
			show_image:0, //产品详情大图限制观看
			scrollLeft:0,
			classIndex:0,
			guigelist:{},
			guigedata:{},
			ksk:0, //默认选择第一个规格数组
			nowguigeProduct:{}, //默认规格
			gwcnum:0,
			show_guige_type:0,//显示规格
	    
	    farm_textset:[],//农场自定义文字
	    initialTime:0,//视频初始播放的位置，单位（s）
	    mutedStatus:false,//视频是否静音播放
	    showMuteBtnStatus:false,//视频是否显示静音按钮
      
      ogid:0,//订单商品表ID
      controller:'ApiOrder',//请求接口
      intotype:'',//进入类型
		};
	},
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    this.ogid = this.opt.ogid;
    this.controller = this.opt.controller || 'ApiOrder';
    this.intotype = this.opt.intotype || '';
		this.getdata();
	},
	onShow:function(e){
		// if(this.product.product_type==1){
		// 	uni.$emit('getglassrecord');
		// }
	},
	onPullDownRefresh: function () {
		this.getdata();
	},
	onUnload: function () {
		clearInterval(interval);
	},
	methods: {
		getdata:function(){
			var that = this;
			if(that.controller == 'ApiAdminOrder'){
			  var url = 'ApiAdminOrder/snapshot_product';
			}else{
			  var url = 'ApiOrder/snapshot_product';
			}
			that.loading = true;
			app.get(url, {ogid: that.ogid}, function (res) {
				that.loading = false;
				if (res.status == 0) {
					app.alert(res.msg,function(){
						app.goback();
					});
					return;
				}
				that.textset = app.globalData.textset;
				var product = res.product;
				var pagecontent = JSON.parse(product.detail);
				if(res.shopdetail_menudata){
					//that.shopdetail_menudataList = res.shopdetail_menudata.list;
					that.bottomImg = res.shopdetail_menudata.bottomImg;
				}else{
					//that.shopdetail_menudataList = false;
					that.bottomImg = '';
				}
				//that.business = res.business;
				that.product  = product;

				that.fuwulist = res.fuwulist;
				that.pagecontent = pagecontent;
				if(res.shopset) that.shopset = res.shopset;
				if(res.custom) that.custom = res.custom;
				that.sysset = res.sysset;
				that.title  = product.name;

				that.showtoptabbar = res.showtoptabbar || 0;
				that.sharepic = product.pics[0];
			 
				that.showprice_dollar = res.showprice_dollar
				that.show_money_price = res.show_money_price;
				that.farm_textset = res.farm_textset;
			
				//图片限制观看
				if(that.opt && that.opt.show_image != 0){
					if(res.show_image){
						that.show_image = res.show_image;
					}
				}
				uni.setNavigationBarTitle({
					title: product.name
				});

        if(res.autoplay_video){
          if(app.globalData.platform != 'mp'){
            that.initialTime = 0;
            that.mutedStatus = that.showMuteBtnStatus = true;//静音播放
            that.payvideo();
          }
        }
				if(app.globalData.platform == 'wx' && that.product.rewardedvideoad && wx.createRewardedVideoAd){
					if(that.isloadAd == 0){
						that.isloadAd = 1;
						app.showLoading();
						if(!app.globalData.rewardedVideoAd[that.product.rewardedvideoad]){
							app.globalData.rewardedVideoAd[that.product.rewardedvideoad] = wx.createRewardedVideoAd({ adUnitId: that.product.rewardedvideoad});
						}
						var rewardedVideoAd = app.globalData.rewardedVideoAd[that.product.rewardedvideoad];
						rewardedVideoAd.load().then(() => {app.showLoading(false);rewardedVideoAd.show();}).catch(err => { app.alert('加载失败');});
						rewardedVideoAd.onError((err) => {
							app.showLoading(false);
							//app.alert(err.errMsg);
							console.log('onError event emit', err)
							rewardedVideoAd.offLoad()
							rewardedVideoAd.offClose();
							that.loaded({title:product.sharetitle || product.name,pic:product.sharepic || product.pic,desc:product.sharedesc || product.sellpoint});
						});
						rewardedVideoAd.onClose(res => {
							app.globalData.rewardedVideoAd[that.product.rewardedvideoad] = null;
							if (res && res.isEnded) {
								//app.alert('播放结束 发放奖励');
								that.loaded({title:product.sharetitle || product.name,pic:product.sharepic || product.pic,desc:product.sharedesc || product.sellpoint});
							} else {
								//console.log('播放中途退出，不发奖励');
								//that.loaded({title:product.sharetitle || product.name,pic:product.sharepic || product.pic,desc:product.sharedesc || product.sellpoint});
							}
							rewardedVideoAd.offLoad()
							rewardedVideoAd.offClose();
						});
					}
				}else{
					that.loaded({title:product.sharetitle || product.name,pic:product.sharepic || product.pic,desc:product.sharedesc || product.sellpoint});
				}
				
				setTimeout(function(){
					let view0 = uni.createSelectorQuery().in(that).select('#scroll_view_tab0')
					view0.fields({
						size: true,//是否返回节点尺寸（width height）
						rect: false,//是否返回节点的 scrollLeft scrollTop，节点必须是 scroll-view 或者 viewport
						scrollOffset: false,//是否返回节点的 scrollLeft scrollTop，节点必须是 scroll-view 或者 viewport
					}, (res) => {
						if(res)
						that.scrolltab0Height = res.height
					}).exec();
					let view1 = uni.createSelectorQuery().in(that).select('#scroll_view_tab1')
					view1.fields({
						size: true,//是否返回节点尺寸（width height）
						rect: false,//是否返回节点的 scrollLeft scrollTop，节点必须是 scroll-view 或者 viewport
						scrollOffset: false,//是否返回节点的 scrollLeft scrollTop，节点必须是 scroll-view 或者 viewport
					}, (res) => {
						if(res)
						that.scrolltab1Height = res.height
					}).exec();
					let view2 = uni.createSelectorQuery().in(that).select('#scroll_view_tab2')
					view2.fields({
						size: true,//是否返回节点尺寸（width height）
						rect: false,//是否返回节点的 scrollLeft scrollTop，节点必须是 scroll-view 或者 viewport
						scrollOffset: false,//是否返回节点的 scrollLeft scrollTop，节点必须是 scroll-view 或者 viewport
					}, (res) => {
						if(res)
						that.scrolltab2Height = res.height
					}).exec();
				},500)
			});
		},
	  loadImg() {
			this.getCurrentSwiperHeight('.img');
		},
		swiperChange: function (e) {
			var that = this;
			that.current = e.detail.current;
			// 禁止错误滑动事件
			if(!e.detail.source) return that.current = 0;
			//动态设置swiper的高度，使用nextTick延时设置
			this.$nextTick(() => {
			  this.getCurrentSwiperHeight('.img');
			});
		},
		// 动态获取内容高度
	  getCurrentSwiperHeight(element) {
				// #ifndef MP-ALIPAY
				let query = uni.createSelectorQuery().in(this);
				query.selectAll(element).boundingClientRect();
				var imgList = this.product.pics;
	      query.exec((res) => {
	        // 切换到其他页面swiper的change事件仍会触发，这时获取的高度会是0，会导致回到使用swiper组件的页面不显示了
	        if (imgList.length && res[0][this.current].height) {
	          this.swiperHeight = res[0][this.current].height;
	        }
	      });	
				// #endif
				// #ifdef MP-ALIPAY
				var imgList = this.product.pics;
				my.createSelectorQuery().select(element).boundingClientRect().exec((ret) => {
					if (imgList.length && ret[this.current].height) {
					  this.swiperHeight = ret[this.current].height;
					}
					});
				// #endif
		},
		payvideo: function () {
			this.isplay = 1;
			uni.createVideoContext('video').play();
		},
		parsevideo: function () {
			this.isplay = 0;
			uni.createVideoContext('video').stop();
		},
		showfuwudetail: function () {
			this.showfuwudialog = true;
		},
		hidefuwudetail: function () {
			this.showfuwudialog = false
		},
		showcuxiaodetail: function () {
			this.showcuxiaodialog = true;
		},
		hidecuxiaodetail: function () {
			this.showcuxiaodialog = false
		},
		onPageScroll: function (e) {
			uni.$emit('onPageScroll',e);
		},
		changetoptab:function(e){
			var index = e.currentTarget.dataset.index;
			this.scrollToViewId = 'scroll_view_tab'+index;
			this.toptabbar_index = index;
			if(index == 0) this.scrollTop = 0;
			console.log(index);
		},
		scroll:function(e){
			var scrollTop = e.detail.scrollTop;
			//console.log(e)
			var that = this;
			if (scrollTop > 200) {
				that.scrolltopshow = true;
			}
			if(scrollTop < 150) {
				that.scrolltopshow = false
			}
			if (scrollTop > 100) {
				that.toptabbar_show = true;
			}
			if(scrollTop < 50) {
				that.toptabbar_show = false
			}
			var height0 = that.scrolltab0Height;
			var height1 = that.scrolltab0Height + that.scrolltab1Height;
			var height2 = that.scrolltab0Height + that.scrolltab1Height + that.scrolltab2Height;
			//var height3 = that.scrolltab0Height + that.scrolltab1Height + that.scrolltab2Height + that.scrolltab3Height;
			if(scrollTop >=0 && scrollTop < height0){
				//this.scrollToViewId = 'scroll_view_tab0';
				this.toptabbar_index = 0;
			}else if(scrollTop >= height0 && scrollTop < height1){
				//this.scrollToViewId = 'scroll_view_tab1';
				this.toptabbar_index = 1;
			}else if(scrollTop >= height1 && scrollTop < height2){
				//this.scrollToViewId = 'scroll_view_tab2';
				this.toptabbar_index = 2;
			}else if(scrollTop >= height2){
				//this.scrollToViewId = 'scroll_view_tab3';
				this.toptabbar_index = 3;
			}
		},
		callMendian:function(e){
			var tel = e.currentTarget.dataset.tel;
			uni.makePhoneCall({
				phoneNumber: tel,
				fail: function () {
				}
			});
		},
		toMendian:function(e){
			var latitude = parseFloat(e.currentTarget.dataset.latitude);
			var longitude = parseFloat(e.currentTarget.dataset.longitude);
			var address = e.currentTarget.dataset.address;
			if(!latitude || !longitude){
				return;
			}

      //#ifdef H5 || APP-PLUS
      if(app.globalData.map_selection && app.globalData.map_selection == 1){
        var company = address;
        //打开高德地图
        var amapurl = '/pagesD/map/amaplocation?lat=' + latitude + '&lng=' + longitude + '&name=' + encodeURIComponent(company || address) + '&address=' + encodeURIComponent(address);
        app.goto(amapurl);
        return;
      }
      //#endif

			uni.openLocation({
			 latitude:latitude,
			 longitude:longitude,
			 name:address,
			 scale: 13
			})
		},
    copy1: function(e) {
      var that=this
      var text = that.product.name+'\n\n'+that.product.sellpoint;
      uni.setClipboardData({
        data: text,
        success: function () {
          getApp().error('复制成功')
        }
      });
    },
    toLocation(){	
      //#ifdef MP-ALIPAY
      var that = this;
      app.getLocation(function(res) {
        that.latitude = res.latitude;
        that.longitude = res.longitude;
        that.getdata()
      },function(error){
        console.log(error)
      })
      //#endif
    },
	},
	
};
</script>
<style scoped>
page {position: relative;width: 100%;}
.container{height:100%}

.swiper-container{position:relative;overflow: hidden;}
.swiper {width: 100%;height: 750rpx;overflow: hidden;}
.swiper-item-view{width: 100%;height: 750rpx;}
.swiper .img {width: 100%;height: 750rpx;overflow: hidden;}

.imageCount {width:100rpx;height:50rpx;background-color: rgba(0, 0, 0, 0.3);border-radius:40rpx;line-height:50rpx;color:#fff;text-align:center;font-size:26rpx;position:absolute;right:13px;bottom:20rpx;}

.provideo{background:rgba(255,255,255,0.7);width:190rpx;height:54rpx;padding:0 20rpx 0 4rpx;border-radius:27rpx;position:absolute;bottom:30rpx;left:50%;margin-left:-80rpx;display:flex;align-items:center;justify-content:space-between}
.provideo image,.playicon{width:50rpx;height:50rpx;}
.provideo .txt{flex:1;text-align:center;padding-left:10rpx;font-size:24rpx;color:#333}
.wxfeedvideo{background:rgba(255,255,255,0.7);width:190rpx;height:54rpx;padding:0 20rpx 0 4rpx;border-radius:27rpx;position:absolute;bottom:30rpx;left:50%;margin-left:-80rpx;}
.wxfeedvideo .videop{display:flex;align-items:center;justify-content:space-between}
.wxfeedvideo .feedvideo{position: relative;height: 54rpx;width: 100%;top: -54rpx;z-index: 9999;width: 200rpx;opacity: 0;}
.videobox{width:100%;height:750rpx;text-align:center;background:#000}
.videobox .video{width:100%;height:650rpx;}
.videobox .parsevideo{margin:0 auto;margin-top:20rpx;height:40rpx;line-height:40rpx;color:#333;background:#ccc;width:140rpx;border-radius:25rpx;font-size:24rpx}

.header {width: 100%;padding: 20rpx 3%;background: #fff;}
.header .price_share{width:100%;min-height:100rpx;display:flex;align-items:center;justify-content:space-between}
.header .price_share .price{display:flex;align-items:flex-end}
.header .price_share .price .f1{font-size:50rpx;color:#51B539;font-weight:bold}
.header .price_share .price .f2{font-size:26rpx;color:#C2C2C2;text-decoration:line-through;margin-left:30rpx;padding-bottom:5px}
.header .price_share .share{display:flex;flex-direction:column;align-items:center;justify-content:center;min-width: 60rpx;}
.header .price_share .share .img{width:32rpx;height:32rpx;margin-bottom:2px}
.header .price_share .share .txt{color:#333333;font-size:20rpx}
.header .title {color:#000000;font-size:32rpx;line-height:42rpx;font-weight:bold;word-break: break-all;}
.header .price_share .title { display:flex;align-items:flex-end;}
.header .sellpoint{font-size:28rpx;color: #666;padding-top:20rpx;}
.header .sales_stock{display:flex;justify-content:space-between;height:60rpx;line-height:60rpx;margin-top:30rpx;font-size:24rpx;color:#777777}
.header .commission{display:inline-block;margin-top:20rpx;margin-bottom:10rpx;border-radius:10rpx;font-size:20rpx;height:44rpx;line-height:44rpx;padding:0 20rpx}
//.header .upsavemoney{display:flex;align-items:center;margin-top:20rpx;margin-bottom:10rpx;border-radius:10rpx;font-size:28rpx;height:70rpx;padding:0 20rpx}
.header .upsavemoney{display:flex;align-items:center;margin-top:20rpx; margin-bottom:10rpx;border-radius:10rpx;font-size:28rpx;min-height:70rpx;padding:12rpx 20rpx;line-height:1.4;}
.header .upsavemoney .flex1{flex:1;word-break: break-word;}
.header .upsavemoney .upgrade-btn{ white-space: nowrap;flex-shrink: 0;}
/* 定制的价格字体和颜色 */
.header .custom_price .price{font-size: 32rpx;}
.header .custom_price .market_price{font-size:26rpx;color:#C2C2C2;text-decoration:line-through;margin-left:20rpx;}
.header .custom_price .custom_price_tag{font-size: 20rpx;}

/* 分期 */
.choose-fenqi{width: 100%;display: flex;align-items:center;background: #fff;margin-top: 20rpx; height: auto;padding: 25rpx 3%; color: #333;}
.choose-fenqi .f0{color:#555;font-weight:bold;font-size:24rpx;padding-right:30rpx;white-space: nowrap;}
.choose-fenqi .fenqi-info-view{width: 88%;}
.choose-fenqi .fenqi-info-view .commission-fenqi{display: inline-block;margin-bottom:30rpx;border-radius:10rpx;font-size:20rpx;height:44rpx;line-height:44rpx;padding:0 20rpx;}
.choose-fenqi .fenqi-info-view .fenqi-list-view{width: 100%;}
.fenqi-info-view .fenqi-list-view .fenqi-options{width: 200rpx;display: inline-block;margin-right: 20rpx;background:#f6f6f6;border-radius:8rpx;padding: 8rpx 0rpx;}
.fenqi-options .fenqi-num{font-size: 24rpx;color: #333;width: 100%;text-align: center;padding: 3rpx 0rpx;display: flex;align-items: center;justify-content: center;}
.fenqi-options .fenqi-num .fenqi-bili{font-size: 20rpx;color: #5b5b5b;margin-left: 10rpx;}
.fenqi-options .fenqi-give{font-size: 22rpx;color: #5b5b5b;width: 100%;text-align: center;padding: 3rpx 0rpx;}

.choose{ display:flex;align-items:center;width: 100%; background: #fff;  margin-top: 20rpx; height: 88rpx; line-height: 88rpx;padding: 0 3%; color: #333; }
.choose .f0{color:#555;font-weight:bold;height:32rpx;font-size:24rpx;padding-right:30rpx;display:flex;justify-content:center;align-items:center}
.choose .f2{ width: 32rpx; height: 32rpx;}

.cuxiaodiv{background:#fff;margin-top:20rpx;padding:0 3%;}
.cuxiaodiv .cuxiaopoint .shouquan{height:55rpx;line-height:55rpx;color:#FFFFFF;border-radius:32rpx;margin-left:20rpx;flex-shrink:0;padding:0 20rpx;font-size:24rpx;font-weight:bold}
.fuwupoint{width:100%;font-size:24rpx;color:#333;height:88rpx;line-height:88rpx;padding:12rpx 0;display:flex;align-items:center}
.fuwupoint .f0{color:#555;font-weight:bold;height:32rpx;font-size:24rpx;padding-right:30rpx;display:flex;justify-content:center;align-items:center}
.fuwupoint .f1{margin-right:20rpx;flex:1;display:flex;flex-wrap:nowrap;overflow:hidden}
.fuwupoint .f1 .t{ padding:4rpx 20rpx 4rpx 0;color:#777;flex-shrink:0}
.fuwupoint .f1 .t:before{content: "";display: inline-block;vertical-align: middle;	margin-top: -4rpx;margin-right: 10rpx;	width: 24rpx;	height: 24rpx;	background: url('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABgAAAAYBAMAAAASWSDLAAAABGdBTUEAALGPC/xhBQAAAAFzUkdCAK7OHOkAAAAwUExURUdwTOU5O+Q5POU5POQ4O+U4PN80P+M4O+Q4O+Q4POQ5POQ4OuQ4O+Q4O+I4PuQ5PJxkAycAAAAPdFJOUwAf+VSoeAvzws7ka7miLboUzckAAADJSURBVBjTY2BgYGCMWVR5VIABDBid/gPBFwjP/JOzQKKtfjGIzf3fEUSJ/N8AJO21Iao3fQbqqA+AcLi/CzCwfGGAAn8HBnlFMIttBoP4R4b4C2BOzk8G3q8M5w3AnPsLGZj/MKwHW8b6/QED4y8G/QQQx14ZSHwCcWYkMOtvAHOAyvqnPf8KcuMvkAGZP9eDjAQaEO/AwDb/D0gj0GiQpRnTQIYIfUR1DopDGexVIZygz8ieC4B6WyzRBOJtBkZ/pAABBZUWOKgAispF5e7ibycAAAAASUVORK5CYII=') no-repeat;background-size: 24rpx auto;}
.fuwupoint .f2{flex-shrink:0;display:flex;align-items:center;width:32rpx;height: 32rpx;}
.fuwupoint .f2 .img{width:32rpx;height:32rpx;}
.fuwudialog-content{font-size:24rpx}
.fuwudialog-content .f1{color:#333;height:80rpx;line-height:80rpx;font-weight:bold}
.fuwudialog-content .f1:before{content: "";display: inline-block;vertical-align: middle;	margin-top: -4rpx;margin-right: 10rpx;	width: 24rpx;	height: 24rpx;	background: url('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABgAAAAYBAMAAAASWSDLAAAABGdBTUEAALGPC/xhBQAAAAFzUkdCAK7OHOkAAAAwUExURUdwTOU5O+Q5POU5POQ4O+U4PN80P+M4O+Q4O+Q4POQ5POQ4OuQ4O+Q4O+I4PuQ5PJxkAycAAAAPdFJOUwAf+VSoeAvzws7ka7miLboUzckAAADJSURBVBjTY2BgYGCMWVR5VIABDBid/gPBFwjP/JOzQKKtfjGIzf3fEUSJ/N8AJO21Iao3fQbqqA+AcLi/CzCwfGGAAn8HBnlFMIttBoP4R4b4C2BOzk8G3q8M5w3AnPsLGZj/MKwHW8b6/QED4y8G/QQQx14ZSHwCcWYkMOtvAHOAyvqnPf8KcuMvkAGZP9eDjAQaEO/AwDb/D0gj0GiQpRnTQIYIfUR1DopDGexVIZygz8ieC4B6WyzRBOJtBkZ/pAABBZUWOKgAispF5e7ibycAAAAASUVORK5CYII=') no-repeat;background-size: 24rpx auto;}
.fuwudialog-content .f2{color:#777}

.cuxiaodiv .cuxiaoitem{border-bottom:1px solid #E6E6E6;}
.cuxiaodiv .cuxiaoitem:last-child{border-bottom:0}

.popup__container{position: fixed;bottom: 0;left: 0;right: 0;width:100%;height:auto;z-index:10;background:#fff}
.popup__overlay{position: fixed;bottom: 0;left: 0;right: 0;width:100%;height: 100%;z-index: 11;opacity:0.3;background:#000}
.popup__modal{width: 100%;position: absolute;bottom: 0;color: #3d4145;overflow-x: hidden;overflow-y: hidden;opacity:1;padding-bottom:20rpx;background: #fff;border-radius:20rpx 20rpx 0 0;z-index:12;min-height:600rpx;max-height:1000rpx;}
.popup__title{text-align: center;padding:30rpx;position: relative;position:relative}
.popup__title-text{font-size:32rpx}
.popup__close{position:absolute;top:34rpx;right:34rpx}
.popup__content{width:100%;max-height:880rpx;overflow-y:scroll;padding:20rpx 0;}
.service-item{display: flex;padding:0 40rpx 20rpx 40rpx;}
.service-item .prefix{padding-top: 2px;}
.service-item .suffix{padding-left: 10rpx;}
.service-item .suffix .type-name{font-size:28rpx; color: #49aa34;margin-bottom: 10rpx;}

.shop{display:flex;align-items:center;width: 100%; background: #fff;  margin-top: 20rpx; padding: 20rpx 3%;position: relative; min-height: 100rpx;}
.shop .p1{width:90rpx;height:90rpx;border-radius:6rpx;flex-shrink:0}
.shop .p2{padding-left:10rpx}
.shop .p2 .t1{width: 100%;height:40rpx;line-height:40rpx;overflow: hidden;color: #111;font-weight:bold;font-size:30rpx;}
.shop .p2 .t2{width: 100%;height:30rpx;line-height:30rpx;overflow: hidden;color: #999;font-size:24rpx;margin-top:8rpx}
.shop .p4{height:64rpx;line-height:64rpx;color:#FFFFFF;border-radius:32rpx;margin-left:20rpx;flex-shrink:0;padding:0 30rpx;font-size:24rpx;font-weight:bold}

.detail{min-height:200rpx;}

.detail_title{width:100%;display:flex;align-items:center;justify-content:center;margin-top:60rpx;margin-bottom:30rpx}
.detail_title .t0{font-size:28rpx;font-weight:bold;color:#222222;margin:0 20rpx}
.detail_title .t1{width:12rpx;height:12rpx;background:rgba(253, 74, 70, 0.2);transform:rotate(45deg);margin:0 4rpx;margin-top:6rpx}
.detail_title .t2{width:18rpx;height:18rpx;background:rgba(253, 74, 70, 0.4);transform:rotate(45deg);margin:0 4rpx}

.bottombar{ width: 94%; position: fixed;bottom: 0px; left: 0px; background: #fff;display:flex;height:100rpx;padding:0 4% 0 2%;align-items:center;box-sizing:content-box}
.bottombar .f1{display:flex;align-items:center;margin-right:15rpx;}
.bottombar .f1 .item{display:flex;flex-direction:column;align-items:center;width:82rpx;position:relative;}
.bottombar .f1 .item .img{ width:44rpx;height:44rpx}
.bottombar .f1 .item .t1{font-size:18rpx;color:#222222;height:30rpx;line-height:30rpx;margin-top:6rpx}
.bottombar .op{border-radius:36rpx;overflow:hidden;display:flex;flex: 1;}

.bottombar .op2{width:60%;overflow:hidden;display:flex;}
.bottombar .tocart2{ flex:1;height: 80rpx;border-radius:10rpx;color: #fff; background: #fa938a; font-size: 28rpx;display:flex;flex-direction:column;align-items:center;justify-content:center;margin-right:10rpx;}

.paramitem{display:flex;border-bottom:1px solid #f5f5f5;padding:20rpx}
.paramitem .f1{width:30%;color:#666}
.paramitem .f2{color:#333}
.paramitem:last-child{border-bottom:0}

.prolist{width: 100%;height:auto;padding: 8rpx 20rpx;}

.toptabbar_tab{display:flex;width:100%;height:90rpx;background: #fff;top:var(--window-top);z-index:11;position:fixed;border-bottom:1px solid #f3f3f3}
.toptabbar_tab .item{flex:1;font-size:28rpx; text-align:center; color:#666; height: 90rpx; line-height: 90rpx;overflow: hidden;position:relative}
.toptabbar_tab .item .after{display:none;position:absolute;left:50%;margin-left:-16rpx;bottom:10rpx;height:3px;border-radius:1.5px;width:32rpx}
.toptabbar_tab .on{color: #323233;}
.toptabbar_tab .on .after{display:block}

.scrolltop{position:fixed;bottom:160rpx;right:20rpx;width:60rpx;height:60rpx;background:rgba(0,0,0,0.4);color:#fff;border-radius:50%;padding:12rpx 10rpx 8rpx 10rpx;z-index:9;}
.scrolltop .image{width:100%;height:100%;}

.schemeDialog {background:rgba(0,0,0,0.4);z-index:12;}
.schemeDialog .main{ position: absolute;top:30%}
.schemecon{padding: 40rpx 30rpx; }
.copybtn{ text-align: center; margin-top: 30rpx; padding:15rpx 20rpx; border-radius: 50rpx; color:#fff}

.member{position: relative;border-radius: 8rpx;border: 1rpx solid #fd4a46;overflow: hidden;box-sizing: content-box;}
.member_lable{height: 100%;font-size: 22rpx;color: #fff;background: #fd4a46;padding: 0 15rpx;}
.member_value{padding: 0 15rpx;font-size: 30rpx;font-weight: bold;color: #fd4a46;}
.flex-s{display: flex;justify-content: flex-start;align-items: center;}
.moneyprice{font-size: 26rpx;font-weight: 400;padding: 4rpx 10rpx;min-width: 90rpx;text-align: center;margin-left: 10rpx;border-radius: 20rpx;}

/*附近门店S*/
.pd10{padding-left: 10rpx;}
/*附近门店E*/
.bottomimg{width: 100%;}
.shop_label{display: inline-block;padding: 0rpx 8rpx;border-radius: 8rpx;margin-right: 10rpx;height: 38rpx;line-height: 38rpx;font-size: 24rpx;font-weight: 400;}
/* 采购单悬浮框 */
.suspension{position: fixed;right: 10rpx; bottom: 280rpx;width: 100rpx; height: 100rpx; background-color: rgba(0, 0, 0, 0.3); color: white;border-radius: 100%;display: flex;justify-content: center;align-items: center; z-index: 10;}
.suspension .suspension-purchase{text-align: center;}
.suspension .suspension-text{display: block;font-size: 24rpx;padding: 2rpx;}
/* 模糊图片的样式 */
.filter-background {position: absolute;left: 0;top: 0;width: 100%;height: 100%;backdrop-filter: blur(8px);z-index: 1;}
.lock-image{position: absolute; top: 50%;left: 50%;transform: translate(-50%, -50%);	z-index: 10;}
.lock-image image{width: 200rpx;height: 200rpx;}
/* 营销标签 */
.yingxiao_tag{text-align: center;color: #fff;border-radius: 8rpx;background:#FA3218;position: relative;padding: 5rpx 30rpx; margin-left: 40rpx;margin-bottom: 10rpx;}
.yingxiao_tag .jiantou{width: 0;height: 0;border-top: 10rpx solid transparent;border-bottom: 10rpx solid transparent;border-right: 10rpx solid #FA3218;position: absolute;left: -10rpx;top: 15rpx;}
.choujiangtext{line-height: 40rpx;padding: 20rpx 0;width: 98%;text-align: center;border-radius: 8rpx;margin:0 auto}
/* 眼镜 */

.promotion-tag{background: #fff; padding: 20rpx 0; display: flex; justify-content: center;margin-top: 20rpx;font-size: 24rpx;}
.promotion-tag-box{  display: flex;display: inline-flex;align-items: center;padding: 10rpx 20rpx;border: 1px solid #FCCE9A;border-radius: 100rpx;margin: 0 auto;background: #fff;}
.pro-tag {padding: 0 20rpx;border-right: 1px solid #FCCE9A;font-weight: bold;white-space: nowrap;}
.pro-tag:last-child { border-right: none; padding-right: 0;}

/*返利 和 积分显示*/
.ratio-list{padding-top: 10rpx;}
.ratio-label{height: 40rpx;border-radius: 10rpx;width:160rpx;border: 2rpx solid;margin-right:20rpx;}
.ratio-label .label{width: 55rpx ;height: 40rpx;line-height: 40rpx;border-radius: 10rpx 20rpx 5rpx 10rpx;color: #fff;text-align: center;}
.ratio-label .t1{text-align: center;width: 65%;font-size: 28rpx;}
</style>