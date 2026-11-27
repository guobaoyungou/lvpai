<template>
<view class="container">
	<block v-if="isload">
	<view class="search-container">
		<view class="topsearch flex-y-center">
			<view class="f1 flex-y-center">
				<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
				<input :value="keyword" placeholder="搜索你感兴趣的商家" placeholder-style="font-size:24rpx;color:#C2C2C2" confirm-type="search" @confirm="search"></input>
			</view>
		</view>
	</view>
	<view class="content-container">
		<view class="nav_left">
			<scroll-view scroll-y style="height:100%;">
				<block v-for="(item, index) in levellist" :key="index">
					<view :class="'nav_left_items ' + (curLevelid == item.levelid ? 'active' : '')" @tap="switchLevel" :data-levelid="item.levelid"><view class="before"></view>
						<image v-if="item.icon" class="levelicon" :src="item.icon" mode="aspectFit"></image>{{item.name}}({{item.num}})
					</view>
				</block>
			</scroll-view>
		</view>
		<view class="nav_right">
			<view class="nav_right-content">
				<scroll-view class="classify-box" scroll-y="true" @scrolltolower="scrolltolower">
					<view v-for="(item, index) in datalist" :key="index" class="item" @tap="goto" :data-url="'/pagesExt/business/index?id=' + item.id">
						<image class="logo" :src="item.logo" mode="aspectFill"></image>
						<view class="detail">
							<view class="f1">
								<text class="f1name">{{item.name}}</text>
								<!-- <text class="leveltag">{{item.levelname}}</text> -->
							</view>
							<view class="f4" v-if="item.tel">电话：{{item.tel}}</view>
							<view class="f4" v-if="item.tel">地址：{{item.address}}</view>
							<view class="f5" v-if="!isNull(item.juli)">距离：{{item.juli}}</view>
							<!-- <view class="f3">销量：{{item.sales}}</view> -->
						</view>
					</view>
					<view class="nomore" v-if="nomore">没有更多商家了</view>
					<view class="nodata" v-if="nodata">暂无相关商家</view>
				</scroll-view>
			</view>
		</view>
	</view>
	</block>
</view>
</template>

<script>
var app = getApp();
export default {
	data() {
		return {
			loading: false,
			isload: false,
			nodata: false,
			nomore: false,
			pagenum: 1,
			datalist: [],
			levellist: [],
			curLevelid: -1,
			pre_url: app.globalData.pre_url,
			longitude: '',
			latitude: '',
			keyword:'',
		};
	},
	onLoad: function (opt) {
		this.getlevels();
		var locationCache =  app.getLocationCache();
		if(locationCache){
		  //如果设置过地域限制【定位模式下】
			if(locationCache.area && locationCache.latitude){
				this.latitude = locationCache.latitude
				this.longitude = locationCache.longitude
			}
		}
		
		var that = this;
		if(that.latitude == '' && that.longitude == '' ){
		  app.getLocation(function (res) {
		    var latitude = res.latitude;
		    var longitude = res.longitude;
		    that.longitude = longitude;
		    that.latitude = latitude;
		  },
		  function () {
		    //that.getDataList();
		  });
		}
	},
	onPullDownRefresh: function () {
		this.getlevels();
	},
	methods: {
		getlevels: function () {
			var that = this;
			app.get('ApiBusiness/levelList', { type: 'levels' }, function (res) {
				if (res && res.status == 1) {
					that.levellist = res.data || [];
				} else {
					that.levellist = [{ levelid: -1, name: '全部', num: 0 }];
				}
				that.pagenum = 1;
				that.datalist = [];
				that.getlist();
			});
		},
		getlist: function () {
			var that = this;
			var pagenum = that.pagenum;
			var levelid = that.curLevelid;
			that.loading = true;
			that.nodata = false;
			that.nomore = false;
			app.get('ApiBusiness/levelList', { type: 'list', levelid: levelid, pagenum: pagenum,longitude: that.longitude,latitude: that.latitude,keyword:that.keyword }, function (res) {
				that.loading = false;
				uni.stopPullDownRefresh();
				var data = (res && res.status == 1 && res.data) ? res.data : [];
				if (pagenum == 1) {
					that.datalist = data;
					if (data.length == 0) {
						that.nodata = true;
					}
				} else {
					if (data.length == 0) {
						that.nomore = true;
					} else {
						that.datalist = that.datalist.concat(data);
					}
				}
				that.loaded();
			});
		},
		scrolltolower: function () {
			if (!this.nodata && !this.nomore && !this.loading) {
				this.pagenum = this.pagenum + 1;
				this.getlist();
			}
		},
		switchLevel: function (e) {
			this.curLevelid = parseInt(e.currentTarget.dataset.levelid);
			this.pagenum = 1;
			this.datalist = [];
			this.getlist();
		},
		search: function (e) {
		  var that = this;
		  var keyword = e.detail.value;
		  that.keyword = keyword;
		  that.pagenum = 1;
		  that.datalist = [];
		  that.getlist();
		},
	}
};
</script>
<style>
page {height:100%;}
.container{width:100%;height:100%;max-width:640px;background-color:#fff;color:#939393;display:flex;flex-direction:column}
.search-container {position: fixed;width: 100%;background: #fff;z-index:9;top:var(--window-top)}
.topsearch{width:100%;padding:16rpx 20rpx;}
.topsearch .f1{height:60rpx;border-radius:30rpx;border:0;background-color:#f7f7f7;flex:1}
.topsearch .f1 .img{width:24rpx;height:24rpx;margin-left:10px}
.topsearch .f1 input{height:100%;flex:1;padding:0 20rpx;font-size:28rpx;color:#333;}
.topsearch .search-btn{display:flex;align-items:center;color:#5a5a5a;font-size:30rpx;width:60rpx;text-align:center;margin-left:20rpx}
.content-container{flex:1;height:100%;display:flex;overflow:hidden;margin-top: 90rpx;}
.nav_left{width:30%;height:100%;background:#f7f7f7;overflow-y:scroll;}
.nav_left .nav_left_items{line-height:44rpx;color:#666;font-size:24rpx;position:relative;padding:24rpx 20rpx;border-bottom:1px solid #f0f0f0;}
.nav_left .nav_left_items.active{background:#fff;color:#222;font-size:26rpx;font-weight:bold;border-left:6rpx solid #e93b3d;}
.nav_left .nav_left_items .before{display:none;}
.nav_left .nav_left_items.active .before{display:none;}
.nav_left .levelicon{width:34rpx;height:34rpx;vertical-align:middle;margin-right:6rpx;}
.nav_right{width:70%;height:100%;display:flex;flex-direction:column;background:#f6f6f6;box-sizing:border-box;padding:20rpx 20rpx 0 20rpx;}
.nav_right-content{background:#fff;padding:0 20rpx;height:100%;}
.classify-box{padding:0 0 20rpx 0;width:100%;height:100%;overflow-y:scroll;border-top:1px solid #F5F6F8;box-sizing:border-box;}
.nav_right .item{display:flex;width:100%;padding:16rpx 0px;border-bottom:1px #f5f5f5 solid;position:relative;}
.nav_right .item .logo{width:140rpx;height:140rpx;border-radius:10rpx;}
.nav_right .item .detail{width:100%;overflow:hidden;display:flex;flex-direction:column;margin-left:14rpx;flex:1;}
.nav_right .item .detail .f1{color:#323232;font-weight:bold;font-size:28rpx;line-height:40rpx;display:flex;align-items:center;}
.nav_right .item .detail .f1 .f1name{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.nav_right .item .detail .leveltag{margin-left:10rpx;background:#ffecec;color:#e93b3d;font-size:20rpx;padding:2rpx 10rpx;border-radius:20rpx;font-weight:normal;}
.nav_right .item .detail .f3{margin-top:6rpx;line-height:36rpx;color:#e93b3d;font-size:24rpx;}
.nav_right .item .detail .f4{margin-top:6rpx;line-height:36rpx;color:#999;font-size:24rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}
.nav_right .item .detail .f5{margin-top:6rpx;line-height:36rpx;color:#52D1A0;font-size:24rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}
.nomore{text-align:center;color:#ccc;font-size:24rpx;padding:30rpx 0;}
.nodata{text-align:center;color:#ccc;font-size:26rpx;padding:80rpx 0;}
</style>
