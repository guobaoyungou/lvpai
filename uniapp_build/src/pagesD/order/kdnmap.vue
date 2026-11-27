<template>
<view class="container">
	<block v-if="isload">
		<!-- 订单状态 -->
		<view class="ordertop" :style="'background:url('+ pre_url + '/static/img/ordertop.png'+');background-size:100% 100%'">
			<view class="f1">
				<view class="t1">{{order.order_status_str || '待接单'}}</view>
				<view class="t2" v-if="!isNull(order.estimate_delivery_time)">预计送达 {{order.estimate_delivery_time}}</view>
			</view>
		</view>
		<block v-if="showMap">
			<!-- 地图轨迹：H5 用 web-view 内嵌；APP/小程序用按钮打开全屏 -->
			<!-- #ifdef H5 -->
			<view class="map-section">
				<web-view v-if="routeMapUrl" :src="routeMapUrl"></web-view>
				<view v-else class="map-placeholder">
					<view class="map-placeholder-icon">
						<image class="btn-icon-img" :src="pre_url + '/static/img/location/map-icon.png'" mode="aspectFit"/>
					</view>
					<text>地图轨迹暂不可用</text>
				</view>
			</view>
			<!-- #endif -->
			<!-- #ifndef H5 -->
			<view class="map-btn-section" v-if="routeMapUrl" @tap="openFullMap">
				<view class="open-map-btn">
					<image class="btn-icon-img" :src="pre_url + '/static/img/location/map-icon.png'" mode="aspectFit"/>
					<text class="open-map-text">查看地图轨迹</text>
				</view>
			</view>
			<view class="map-btn-section" v-if="!routeMapUrl">
				<view class="open-map-btn" style="color:#999">
					<image class="btn-icon-img" :src="pre_url + '/static/img/location/map-icon.png'" mode="aspectFit"/>
					<text class="open-map-text">地图轨迹暂不可用</text>
				</view>
			</view>
			<!-- #endif -->
		</block>

		<!-- 联系骑手 / 联系商家 -->
		<!-- <view class="contact-bar">
			<view class="contact-btn" :class="!isNull(order.courier_mobile) ? '' : 'disabled'" @tap="phone" :data-phone="order.courier_mobile">
				<image class="contact-btn-icon" :src="pre_url + '/static/img/telwhite.png'" mode="aspectFit"/>
				<text>联系骑手</text>
			</view>
			<view class="contact-btn" :class="!isNull(business.tel) ? '' : 'disabled'" @tap="phone" :data-phone="business.tel">
				<image class="contact-btn-icon" :src="pre_url + '/static/img/telwhite.png'" mode="aspectFit"/>
				<text>联系商家</text>
			</view>
		</view> -->
		<!-- 骑手信息 -->
		<view class="card">
			<view class="card-title">骑手信息</view>
			<view class="info-row">
				<text class="info-label">骑手</text>
				<text class="info-value">{{order.courier_name || '待分配骑手'}}</text>
			</view>
			<view class="info-row" v-if="order.courier_mobile">
				<text class="info-label">联系电话</text>
				<text class="info-value" user-select="true">{{order.courier_mobile}}</text>
				<text class="copy-btn" @tap="copyText(order.courier_mobile)">复制</text>
			</view>
		</view>
		<!-- 商家信息 -->
		<view class="card">
			<view class="card-title">商家信息</view>
			<view class="info-row" >
				<text class="info-label">商家</text>
				<text class="info-value">{{business.name}}</text>
			</view>
			<view class="info-row">
				<text class="info-label">联系电话</text>
				<text class="info-value" user-select="true">{{sender.mobile}}</text>
				<text class="copy-btn" @tap="copyText(sender.mobile)">复制</text>
			</view>
		</view>
		<!-- 收货地址 -->
		<view class="card">
			<view class="card-title"><image class="btn-icon-img" :src="pre_url + '/static/img/location/map-icon.png'" mode="aspectFit"/>收货地址</view>
			<block v-if="receiver && (receiver.name || receiver.address)">
				<view class="address-main">{{receiver.name || ''}}　{{receiver.mobile || ''}}</view>
				<view class="address-sub">{{receiver.address || ''}}</view>
			</block>
			<view v-else class="address-sub">暂无收货信息</view>
		</view>

		<!-- 订单信息 -->
		<view class="card">
			<view class="card-title">订单信息</view>
			<view class="info-row" v-if="order.ordernum">
				<text class="info-label">订单编号</text>
				<text class="info-value" user-select="true">{{order.ordernum}}</text>
				<text class="copy-btn" @tap="copyText(order.ordernum)">复制</text>
			</view>
			<view class="info-row" v-if="order.kdn_order_code">
				<text class="info-label">配送编号</text>
				<text class="info-value" user-select="true">{{order.kdn_order_code}}</text>
				<text class="copy-btn" @tap="copyText(order.kdn_order_code)">复制</text>
			</view>
			<view class="info-row">
				<text class="info-label">配送费</text>
				<text class="info-value highlight">￥{{order.total_amount || 0}}</text>
			</view>
			<view class="info-row" v-if="totalWeight">
				<text class="info-label">重量</text>
				<text class="info-value">{{order.total_weight}}kg</text>
			</view>
			<view class="info-row" v-if="order.total_distance>0">
				<text class="info-label">距离</text>
				<text class="info-value">{{order.total_distance}}m</text>
			</view>
			<view class="info-row" v-if="order.appointment_time">
				<text class="info-label">预约送达</text>
				<text class="info-value">{{order.appointment_time}}</text>
			</view>
		</view>

		<!-- 商品列表 -->
		<view class="card">
			<view class="card-title">
				商品信息
			</view>
			<block v-if="goodsList.length > 0">
				<view class="goods-list">
					<view class="goods-item" v-for="(g, idx) in goodsList" :key="idx">
						<image class="goods-pic" :src="g.pic" mode="aspectFill"></image>
						<view class="goods-info">
							<view class="goods-name">{{g.goodsname}}</view>
							<view class="goods-gg" v-if="g.ggname">{{g.ggname}}</view>
						</view>
						<view class="goods-price">
							<view class="price" v-if="ordertype=='scoreshop'">
								<text class="x1 flex1"><text v-if="g.money_price>0">￥{{g.money_price}}+</text>{{g.score_price}}{{t('积分')}}</text>
							</view>
							<view class="price" v-else>￥{{g.sell_price}}</view>
							<view class="num">×{{g.goodsnum}}</view>
						</view>
					</view>
				</view>
			</block>
			<view v-else class="goods-empty">暂无商品信息</view>
		</view>

		<!-- 配送时间线 -->
		<view class="card">
			<view class="card-title">配送时间线</view>
			<view class="timeline">
				<view class="tl-node" v-for="(node, k) in timeLineList" :key="k">
					<view class="tl-dot-wrap">
						<view class="tl-dot" :class="k < timeLineIndex ? 'done' : (k == timeLineIndex ? 'current' : 'pending')">{{ k == timeLineIndex ? '✓' : '' }}</view>
					</view>
					<view class="tl-content">
						<view class="tl-title" :class="k < timeLineIndex ? 'done' : (k == timeLineIndex ? 'current' : 'pending')">{{node.title}}</view>
						<view class="tl-time">{{node.desc}}</view>
					</view>
				</view>
			</view>
		</view>

		<view style="width:100%;height:calc(160rpx + env(safe-area-inset-bottom))"></view>

		<!-- 底部固定操作栏-->
		<view class="bottom notabbarbot pagesD_order_kdnmap_bottom">
			<view class="btn1" :style="{background:t('color1')}" v-if="sender.mobile" @tap="phone" :data-phone="sender.mobile">联系商家</view>
			<view class="btn1" :style="{background:t('color2')}" v-if="order.courier_mobile" @tap="phone" :data-phone="order.courier_mobile">联系骑手</view>
		</view>
	</block>
	<loading v-if="loading"></loading>
	<nodata v-else-if="isload && !order" text="暂无数据"></nodata>
</view>
</template>

<script>
var app = getApp();

export default {
  data() {
    return {
      opt: {},
      loading: false,
      isload: false,
      pre_url: app.globalData.pre_url,
      orderid: 0,
      ordertype: 'shop',
      stageid: 0,
      routeMapUrl: '',
      channelName: '',
      timeLineList: [],
      timeLineIndex: -1,
      goodsList: [],
      receiver: {},
      sender: {},
      business: {},
      order: {},
	  showMap:0,//是否展示地图
    };
  },
  onLoad: function (opt) {
    this.opt = app.getopts(opt);
    this.orderid = this.opt.orderid || 0;
    this.ordertype = this.opt.ordertype || 'shop';
    this.stageid = this.opt.stageid || 0;
    this.getdata();
  },
  methods: {
    getdata: function () {
      var that = this;
      that.loading = true;
      app.get('ApiOrder/getRouteMapUrl', { orderid: that.orderid, ordertype: that.ordertype, stageid: that.stageid }, function (res) {
        that.loading = false;
        that.isload = true;
        if (res.status == 1) {
          var data = res.data;
          that.order = data.order;
          that.routeMapUrl = data.routeMapUrl || '';
          that.channelName = data.channelName || '';
          that.timeLineList = data.timeLineList || [];
          that.timeLineIndex = data.timeLineIndex || -1;
          that.goodsList = data.goodsList || [];
          that.receiver = data.receiver || {};
          that.sender = data.sender || {};
          that.business = data.business || {};
		  that.showMap = data.showMap || 0;
        } else {
          uni.showToast({ title: res.msg || '加载失败', icon: 'none' });
        }
      });
    },
    openFullMap: function () {
      uni.navigateTo({ url: '/pages/index/webView?url=' + encodeURIComponent(this.routeMapUrl) });
    },
	//复制文本到剪贴板
	copyText: function (text) {
		uni.setClipboardData({ data: text, success: function () { uni.showToast({ title: '已复制', icon: 'none', duration: 1500 }); } });
	},
	phone:function(e) {
		var phone = e.currentTarget.dataset.phone;
		uni.makePhoneCall({
			phoneNumber: phone,
			fail: function () {
			}
		});
	},
  },
}
</script>

<style>
.container { background: #f5f5f5; min-height: 100vh; }
/* 地图 */
.map-section { width: 100%; height: 40vh; min-height: 260px; background: #e8f3ff; overflow: hidden; position: relative; }
.map-iframe { width: 100%; height: 100%; border: none; }
.map-placeholder { width: 100%; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; color: #999; font-size: 28rpx; }
.map-placeholder-icon { font-size: 64rpx; margin-bottom: 16rpx; }
/* 小程序地图入口 */
.map-btn-section { margin: 20rpx 24rpx 0; }
.open-map-btn { height: 88rpx; background: #fff; border-radius: 16rpx; display: flex; align-items: center; justify-content: center; font-size: 30rpx; color: #07C160; font-weight: 600; box-shadow: 0 2rpx 8rpx rgba(0,0,0,.05); }
.open-map-text { margin-left: 10rpx; }

/* 订单状态顶部（仿 detail.vue） */
.ordertop { width: 100%; height: 180rpx; padding: 34rpx 0 0 70rpx; }
.ordertop .f1 { color: #fff; }
.ordertop .f1 .t1 { font-size: 32rpx; height: 60rpx; line-height: 60rpx; }
.ordertop .f1 .t2 { font-size: 24rpx; line-height: 40rpx; }

/* 联系按钮 */
.contact-bar { display: flex; gap: 20rpx; margin: 20rpx 24rpx; }
.contact-btn { flex: 1; height: 80rpx; border-radius: 10rpx; display: flex; align-items: center; justify-content: center; font-size: 28rpx; font-weight: 500; color: #fff; background: linear-gradient(90deg, #07C160, #00A75A); box-shadow: 0 2rpx 8rpx rgba(7,193,96,.3); }
.contact-btn-icon { width: 30rpx; height: 30rpx; margin-right: 10rpx; }
.contact-btn.disabled { background: #c8c9cc; box-shadow: none; }
.btn-icon-img { width: 28rpx; height: 28rpx; margin-right: 10rpx; vertical-align: middle; }

/* 通用卡片 */
.card { background: #fff; border-radius: 20rpx; margin: 20rpx 24rpx; padding: 26rpx 24rpx; box-shadow: 0 2rpx 8rpx rgba(0,0,0,.05); }
.card-title { font-size: 28rpx; font-weight: 600; color: #333; margin-bottom: 22rpx; display: flex; align-items: center; }
.title-icon { margin-right: 10rpx; font-size: 30rpx; }

/* 信息行 */
.info-row { display: flex; font-size: 26rpx; margin-bottom: 18rpx; line-height: 1.6; }
.info-row:last-child { margin-bottom: 0; }
.info-label { color: #999; width: 140rpx; flex-shrink: 0; }
.info-value { color: #333; flex: 1; word-break: break-all; }
.info-value.highlight { color: #f60; font-weight: 600; }
.copy-btn { color: #07C160; font-size: 24rpx; border: 1px solid #07C160; border-radius: 6rpx; padding: 2rpx 12rpx; flex-shrink: 0; }

/* 商品列表 */
.goods-list .goods-item { display: flex; padding: 18rpx 0; border-bottom: 1rpx solid #f2f2f2; }
.goods-list .goods-item:last-child { border-bottom: 0; }
.goods-pic { width: 104rpx; height: 104rpx; border-radius: 14rpx; overflow: hidden; flex-shrink: 0; margin-right: 20rpx; background: #f5f5f5; }
.goods-info { flex: 1; min-width: 0; }
.goods-name { font-size: 26rpx; color: #333; line-height: 1.4; }
.goods-gg { font-size: 22rpx; color: #999; margin-top: 8rpx; }
.goods-price { text-align: right; flex-shrink: 0; margin-left: 16rpx; }
.goods-price .price { color: #f60; font-size: 26rpx; }
.goods-price .num { color: #999; font-size: 22rpx; margin-top: 6rpx; }
.goods-empty { text-align: center; color: #999; font-size: 26rpx; padding: 30rpx 0; }

/* 时间线：圆点与竖线同轴居中（left:50% + translateX(-50%)），竖线从圆点中部重叠延伸，避免机型 rpx 换算偏差 */
.timeline { position: relative; padding-left: 4rpx; }
.tl-node { display: flex; margin-bottom: 28rpx; position: relative; }
.tl-node:last-child { margin-bottom: 0; }
.tl-dot-wrap { width: 44rpx; position: relative; margin-right: 20rpx; flex-shrink: 0; }
.tl-dot-wrap::after { content: ''; position: absolute; left: 50%; transform: translateX(-50%); top: 17rpx; bottom: -45rpx; width: 2rpx; background: #e6e6e6; z-index: 1; }
.tl-node:last-child .tl-dot-wrap::after { display: none; }
.tl-dot { position: absolute; left: 50%; transform: translateX(-50%); top: 6rpx; width: 22rpx; height: 22rpx; border-radius: 50%; background: #ccc; z-index: 2; }
.tl-dot.done { background: #07C160; }
.tl-dot.current { width: 34rpx; height: 34rpx; background: #07C160; top: 6rpx; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 20rpx; line-height: 1; }
.tl-dot.pending { background: #ccc; }
.tl-content { flex: 1; padding-bottom: 6rpx; }
.tl-title.done { color: #333; font-size: 28rpx; }
.tl-title.current { color: #07C160; font-weight: 600; font-size: 28rpx; }
.tl-title.pending { color: #999; font-size: 28rpx; }
.tl-time { color: #999; font-size: 24rpx; margin-top: 6rpx; }

/* 地址 */
.address-main { font-size: 28rpx; font-weight: 500; margin-bottom: 10rpx; }
.address-sub { font-size: 24rpx; color: #999; line-height: 1.5; }

/* 底部固定操作栏 */
.bottom{ width: 100%; height:calc(92rpx + env(safe-area-inset-bottom));background: #fff; position: fixed; bottom: 0px;left: 0px;display:flex;justify-content:flex-end;align-items:center;padding: 0 15rpx;}
.btn1{height:60rpx;line-height:60rpx;color:#fff;border-radius:3px;text-align:center;flex-shrink: 0;margin: 0 0 0 15rpx;padding: 0 15rpx;}


/* H5 PC 居中；窄屏 max-width 不生效与原来一致；专用类不误伤其他 .bottom */
.pagesD_order_kdnmap_bottom{max-width:750px;left:50%;transform:translateX(-50%);box-sizing:border-box;}
</style>
