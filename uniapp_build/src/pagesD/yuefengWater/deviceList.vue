<template>
	<view>
		<view class="banner-view" :style="{backgroundImage:`url(${bgImage})`,backgroundColor:`#89c3f6`}"></view>
		<view class="position-view">
			<view class="top-position-view flex flex-bt">
				<view class='flex flex-y-center'>
					<view class="add-icon">
						<image :src="pre_url+'/static/img/water/address_icon.png'"></image>
					</view>
					<view class="address-text">{{locationCache.street ? locationCache.street : '定位中'}}</view>
				</view>
			</view>
			<view class="pos-options-view list-view">
				<block v-for="(item,index) in datalist" :key="index">
					<view class="list-options-view flex flex-y-center flex-bt" @tap="gotoDevice" :data-id="item.id">
						<view class="flex-col left-view">
							<view class="title-text flex flex-y-center">
								{{item.device_name ? item.device_name : '跃峰水站'}}
								<view class="status-dot" :class="item.online_status == 1 ? 'online' : 'offline'"></view>
							</view>
							<view class="tisp-text">{{item.location ? item.location : '暂无位置信息'}}</view>
							<view class="info-row flex flex-y-center">
								<text class="device-code">{{item.equipment_code}}</text>
								<text class="type-tag">{{deviceTypeMap[item.device_type] ? deviceTypeMap[item.device_type] : '未知类型'}}</text>
							</view>
						</view>
						<view class="right-icon flex-col flex-xy-center">
							<image class="arrow-icon" :src="pre_url+'/static/img/water/jiantou.png'"></image>
						</view>
					</view>
				</block>
			</view>
		</view>
		<nodata v-if="nodata"></nodata>
		<nomore v-if="nomore"></nomore>
		<loading v-if="loading"></loading>
		<dp-tabbar :opt="opt"></dp-tabbar>
		<popmsg ref="popmsg"></popmsg>
		<wxxieyi></wxxieyi>
	</view>
</template>

<script>
	var app = getApp();
	export default{
		data(){
			return{
				pre_url: app.globalData.pre_url,
				opt: {},
				loading: false,
				isload: false,
				nodata: false,
				nomore: false,
				pagenum: 1,
				limit: 20,
				locationCache: {
					latitude: '',
					longitude: '',
					street: '',
				},
				bid: 0,
				datalist: [],
				bgImage: '',
				deviceTypeMap: {},
			}
		},
		onLoad: function(opt) {
			let that = this;
			that.opt = app.getopts(opt);
			that.bid = that.opt.bid || 0;
			that.checkLocation();
		},
		onPullDownRefresh: function() {
			this.pagenum = 1;
			this.getdata();
		},
		onReachBottom: function() {
			if (!this.nodata && !this.nomore) {
				this.pagenum = this.pagenum + 1;
				this.getdata(true);
			}
		},
		methods: {
			checkLocation: function() {
				var that = this;
				var locationCache = app.getLocationCache();
				// #ifdef H5
				if (locationCache.address) {
					that.locationCache.address = locationCache.address;
				}
				// #endif
				that.loadSet();
				app.getLocation(function(res) {
					that.latitude = res.latitude;
					that.longitude = res.longitude;
					that.getdata();
					app.post('ApiAddress/getAreaByLocation', {latitude: that.latitude, longitude: that.longitude}, function(res) {
						if (res.status == 1) {
							that.locationCache.latitude = that.latitude;
							that.locationCache.longitude = that.longitude;
							that.locationCache.street = res.street;
						}
					});
				}, function() {
					that.locationCache.street = '北京市';
					that.getdata();
				});
			},
			loadDeviceTypeMap: function() {
				var that = this;
				app.get('ApiYuefengWater/deviceTypeMap', {}, function(res) {
					if (res.status == 1 && res.data) that.deviceTypeMap = res.data;
				});
			},
			loadSet: function() {
				var that = this;
				app.get('ApiYuefengWater/getSet', {bid: that.bid}, function(res) {
					if (res.status == 1 && res.data) {
						if (res.data.bg_image) that.bgImage = res.data.bg_image;
						if (res.data.device_type_map) that.deviceTypeMap = res.data.device_type_map;
					} else {
						that.bgImage = that.pre_url + '/static/img/watherbg.png';
					}
				});
			},
			getdata: function(loadmore) {
				var that = this;
				if (!loadmore) {
					that.pagenum = 1;
					that.nodata = false;
					that.nomore = false;
				}
				that.loading = true;
				app.get('ApiYuefengWater/deviceList', {
					bid: that.bid,
					page: that.pagenum,
					limit: that.limit,
					latitude: that.locationCache.latitude || '',
					longitude: that.locationCache.longitude || ''
				}, function(res) {
					that.loading = false;
					that.isload = true;
					if (res.status == 0) {
						app.error(res.msg);
						return;
					}
					var data = res.data;
					if (that.pagenum == 1) {
						that.datalist = data;
						if (data.length == 0) {
							that.nodata = true;
						}
						that.loaded();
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
			gotoDevice: function(e) {
				var id = e.currentTarget.dataset.id;
				app.goto('/pagesD/yuefengWater/deviceDetail?id=' + id + '&bid=' + this.bid);
			},
		}
	}
</script>

<style>
	.banner-view{width: 100%;height: 400rpx;background-repeat: no-repeat;background-size: cover;background-position: 0rpx -235rpx;}
	.position-view{position: relative;left:50%;top:-320rpx;width: 96%;transform: translateX(-50%);height: auto;}
	.position-view .top-position-view {width: 100%;padding: 20rpx;}
	.position-view .top-position-view .address-text{font-size: 30rpx;color: #fff;font-weight: bold;margin: 0rpx 10rpx;}
	.position-view .top-position-view .add-icon{width: 50rpx;height: 50rpx;}
	.position-view .top-position-view .add-icon image{width: 100%;height: 100%;}
	.position-view .pos-options-view{background: #fff;width: 100%;height: auto;padding: 30rpx;border-radius: 30rpx;overflow: hidden;}
	.list-options-view{width: 100%;border-bottom: 1px #EEEEEE solid;padding: 30rpx 0rpx;}
	.list-options-view:last-child{border-bottom: none;}
	.list-options-view .left-view{flex: 1;}
	.list-options-view .left-view .title-text{font-size: 30rpx;font-weight: bold;color: #333333;width: 500rpx;white-space: nowrap;overflow: hidden;text-overflow: ellipsis;}
	.list-options-view .left-view .title-text .status-dot{width: 14rpx;height: 14rpx;border-radius: 50%;margin-left: 12rpx;flex-shrink: 0;}
	.list-options-view .left-view .title-text .status-dot.online{background: #4CD964;}
	.list-options-view .left-view .title-text .status-dot.offline{background: #CCCCCC;}
	.list-options-view .left-view .tisp-text{color: #999999;font-size: 24rpx;margin-top: 8rpx;width: 500rpx;white-space: nowrap;overflow: hidden;text-overflow: ellipsis;}
	.list-options-view .left-view .info-row{margin-top: 8rpx;}
	.list-options-view .left-view .info-row .device-code{color: #666666;font-size: 22rpx;margin-right: 16rpx;}
	.list-options-view .left-view .info-row .type-tag{background: rgba(204, 226, 252, 0.5);color: #0074FE;padding: 2rpx 10rpx;border-radius: 6rpx;font-size: 20rpx;}
	.list-options-view .right-icon .arrow-icon{width: 36rpx;height: 36rpx;}
</style>
