<template>
  <view class="container">
    <block v-if="isload">
      <!-- 顶部用户信息栏 -->
      <view class="user-header" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color2rgb')+',0.8) 100%)'}">
        <view class="avatar-wrap">
          <image class="avatar" :src="userinfo.headimg ? userinfo.headimg : `${pre_url}/static/img/touxiang.png`" mode="aspectFill" />
        </view>
        <view class="user-info">
          <text class="nickname">{{userinfo.nickname}}</text>
          <text class="phone" v-if="userinfo.tel">电话：{{userinfo.tel}}</text>
        </view>
      </view>

      <!-- 功能列表 -->
      <view class="menu-list">
        <view class="menu-item" @tap="goto" data-url="mystock">
          <view class="menu-icon blue">
            <text>库</text>
          </view>
          <view class="menu-text">
            <text class="menu-title">我的库存</text>
            <text class="menu-subtitle">我的库存</text>
          </view>
        </view>
        <view class="menu-item" @tap="goto" data-url="transferlog">
          <view class="menu-icon blue">
            <text>转</text>
          </view>
          <view class="menu-text">
            <text class="menu-title">库存互转明细</text>
            <text class="menu-subtitle">库存互转明细</text>
          </view>
        </view>
				
        <view class="menu-item" @tap="goto" data-url="orderlist">
          <view class="menu-icon blue">
            <text>发</text>
          </view>
          <view class="menu-text">
            <text class="menu-title">发货订单记录</text>
            <text class="menu-subtitle">发货订单记录</text>
          </view>
        </view>
      </view>
    </block>
		
		<loading v-if="loading"></loading>
		<dp-tabbar :opt="opt"></dp-tabbar>
		<popmsg ref="popmsg"></popmsg>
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
      userinfo: {}, // 用户信息
    };
  },
  onLoad: function (opt) {
    this.opt = app.getopts(opt);
    this.getdata();
  },
  methods: {
    getdata: function () {
      var that = this;
      that.loading = true;
			app.get('ApiCloudWarehouse/myCloudWarehouse', {}, function (res) {
				that.loading = false;
				if(res.status==0){
					app.alert(res.msg);
					return;
				}
				var data = res.data;
				that.userinfo = data.userinfo || {};
				that.loaded();
			});
    }
  }
};
</script>

<style>
page {height:100%;background:#fff;overflow:hidden;}
.container {height:100%;background:#fff;}
.user-header {display: flex;align-items: center;padding: 80rpx 30rpx;color: #fff;margin: 20rpx;border-radius: 12rpx;}
.avatar-wrap {width: 140rpx;height: 140rpx;border-radius: 50%;background-color: #fff;display: flex;align-items: center;justify-content: center;overflow: hidden;margin-right: 24rpx;border:1px solid #fff;}
.avatar {width: 100%;height: 100%;background-color: #ccc;}
.user-info {display: flex;flex-direction: column;justify-content: center;}
.nickname {font-size: 32rpx;font-weight: 500;margin-bottom: 8rpx;}
.phone {font-size: 28rpx;opacity: 0.9;}
.menu-list {padding: 0 20rpx;}
.menu-item {display: flex;align-items: center;padding: 50rpx 40rpx;background-color: #fff;border-radius: 12rpx;margin-bottom: 20rpx;box-shadow: 0 2rpx 10rpx rgba(0,0,0,0.08);}
.menu-item:last-child {margin-bottom: 0;}
.menu-icon {width: 100rpx;height: 100rpx;border-radius: 50%;display: flex;align-items: center;justify-content: center;margin-right: 24rpx;}
.menu-icon.blue {background-color: #42a5db;}
.menu-icon text {color: #fff;font-size: 50rpx;font-weight: bold;}
.menu-text {display: flex;flex-direction: column;}
.menu-title {font-size: 32rpx;color: #333;margin-bottom: 20rpx;font-weight: bold;}
.menu-subtitle {font-size: 26rpx;color: #999;}
</style>