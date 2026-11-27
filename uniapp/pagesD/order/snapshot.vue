<template>
<view class="container">
	<block v-if="isload">
    <view v-if="headmsg" style="padding: 20rpx;line-height: 50rpx;margin-bottom: 20rpx;background-color: #fff;">
      {{headmsg}}
    </view>
    <view class="product">
      <view v-for="(item, index) in guigelist" :key="index" class="content">
        <view style="width: 140rpx; height: 140rpx;">
          <image :src="item.pic" class="productimg"></image>
        </view>
        <view class="detail" style="width: 500rpx;">
          <viw class="t1">{{item.name}}</viw>
          <viw class="t2">{{item.ggname}}</viw>
          <view class="t3">
            <text class="x1 flex1">￥{{item.sell_price}}</text>
            <text class="x2">×{{item.num}}</text>
          </view>
          <view  style="display: flex;justify-content: flex-end;margin-top: 20rpx;">
            <view @tap="goto" :data-url="'/pagesD/order/snapshotDetail?controller='+controller+'&ogid='+item.id" style="width: 160rpx;line-height: 60rpx;border-radius: 60rpx;color: #ff4246;border: 2rpx solid #ff4246;text-align: center;">
              商品快照
            </view>
          </view>
        </view>
      </view>
    </view>
		<view style="padding-top:30rpx"></view>
	</block>
	<loading v-if="loading"></loading>
	<dp-tabbar :opt="opt"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
	<wxxieyi></wxxieyi>
</view>
</template>

<script>
var app = getApp();

export default {
  data() {
    return {
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,

			pre_url:app.globalData.pre_url,
      id: 0,
      headmsg:'',
			guigelist: [],
      controller:'ApiOrder',
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.id = this.opt.id;
    this.controller = this.opt.controller || 'ApiOrder';
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
		getdata: function () {
			var that = this;
      if(that.controller == 'ApiAdminOrder'){
        var url = 'ApiAdminOrder/snapshot';
      }else{
        var url = 'ApiOrder/snapshot';
      }
      that.loading = true;
			app.post(url, {id: that.id}, function (res) {
				that.loading = false;
        if(res.status == 1) {
          that.headmsg = res.headmsg;
          that.guigelist = res.guigelist;
          that.loaded();
        }else{
          app.alert(res.msg,function(){
            app.goback();return;
          })
        }
			});
		},
  }
};
</script>
<style>
.product{width:94%;margin:0 3%;}
.product .content{display:flex;position:relative;width: 100%; padding:16rpx 0px;padding: 14rpx 3%;background: #FFF;border-radius:8rpx;overflow:hidden;margin-top:16rpx;display: flex;justify-content: space-between;}
.product .content:last-child{ border-bottom: 0; }
.product .content .productimg{ width: 140rpx; height: 140rpx;}
.product .content .detail{display:flex;flex-direction:column;margin-left:14rpx;flex:1}
.product .content .detail .t1{font-size:26rpx;line-height:36rpx;height:72rpx;margin-bottom:10rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}
.product .content .detail .t2{height: 46rpx;line-height: 46rpx;color: #999;overflow: hidden;font-size: 26rpx;}
.product .content .detail .t3{display:flex;height:40rpx;line-height:40rpx;color: #ff4246; position: relative;}
.product .content .detail .x1{ flex:1}
.product .content .detail .x2{ width:100rpx;font-size:32rpx;text-align:right;margin-right:8rpx}
</style>
