<template>
<view class="container">
	<block v-if="isload">
		<view class="list">
			<view class="item" v-for="item in datalist" :key="item.id" @tap="goDetail(item)">
				<view class="info">
					<view class="name-row">
						<view class="name">{{item.name}}</view>
					</view>
					<view class="foot">
						<view class="time">{{item.time}}</view>
            <block v-if="item.showbtn">
              <view v-if="item.startstatus == 0" class="btn" style="background-color: orange;">未开始</view>
              <view v-if="item.startstatus == 1" @tap="goto" :data-url="item.url" class="btn">立即参与</view>
              <view v-if="item.startstatus == 2" class="btn" style="background-color: #888;">已结束</view>
            </block>
					</view>
				</view>
			</view>
		</view>
		<nomore v-if="nomore"></nomore>
		<nodata v-if="nodata"></nodata>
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
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,
      heighttop: 20,

      pagenum: 1,
      nomore: true,
      nodata: false,
      id:0,
      bid:0,
      datalist: [],
    };
  },
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    if(this.opt){
      var id = this.opt.id || app.globalData.h5ToWxTempParam;
      this.id = id || 0;
      var bid = this.opt.bid || app.globalData.maidan_bid;
      this.bid = bid || 0;
      this.levelid =  this.opt.levelid ||  0;
    }
    
    this.getdata();
  },
	onPullDownRefresh: function () {
    this.pagenum = 1;
    this.nodata = false;
    this.nomore = true;
    setTimeout(function () {
      uni.stopPullDownRefresh();
    }, 500);
	},
  methods: {
    getdata: function (loadmore) {
    	if(!loadmore){
    		this.pagenum = 1;
    		this.datalist = [];
    	}
      var that = this;
      var st = that.st;
      var pagenum = that.pagenum;
    	that.loading = true;
    	that.nomore = false;
    	that.nodata = false;

      app.post('ApiChoujiang/list', {pagenum: pagenum,id: that.id,bid:that.bid,levelid:that.levelid}, function (res) {
    		that.loading = false;
        var data = res.data;
        if (pagenum == 1) {
          that.datalist = data;
          if (data.length == 0) {
            that.nodata = true;
          }
    			that.loaded();
        }else{
          if (data.length == 0) {
            that.nomore = true;
          } else {
            var datalist = that.datalist;
            var newdata = datalist.concat(data);
            that.datalist = newdata;
          }
        }
      });
    },
    goDetail: function (item) {
      console.log('进入活动', item);
    }
  }
};
</script>

<style scoped>
.container {
	min-height: 100vh;
	background: #f6f6f8;
}
/* 顶部导航 */
.nav-bar {
	background: #fff;
}
.nav {
	height: 88rpx;
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 0 24rpx;
}
.nav-back {
	width: 18rpx;
	height: 32rpx;
}
.nav-title {
	font-size: 34rpx;
	font-weight: bold;
	color: #333;
}
.nav-right {
	width: 40rpx;
}
/* 活动列表 */
.list {
	padding: 20rpx 24rpx 40rpx;
}
.item {
	display: flex;
	background: #fff;
	border-radius: 20rpx;
	padding: 24rpx;
	margin-bottom: 20rpx;
	box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.04);
}
.info {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
	justify-content: space-between;
}
.name-row {
	display: flex;
	align-items: center;
	justify-content: space-between;
}
.name {
	font-size: 32rpx;
	color: #333;
	font-weight: bold;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	margin-right: 16rpx;
}
.startstatus {
	flex-shrink: 0;
	padding: 4rpx 16rpx;
	border-radius: 20rpx;
	font-size: 26rpx;
	color: #ff5e62;
}
.time {
	font-size: 24rpx;
	color: #999;
}
.foot {
  margin-top: 20rpx;
	display: flex;
	align-items: center;
	justify-content: space-between;
}
.count {
	font-size: 22rpx;
	color: #999;
}
.btn {
	padding: 12rpx 32rpx;
	border-radius: 32rpx;
	font-size: 26rpx;
	color: #fff;
	background: red;
  min-width: 168rpx;
  text-align: center;
}
</style>
