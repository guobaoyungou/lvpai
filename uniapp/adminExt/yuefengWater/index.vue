<template>
<view class="container">
	<block v-if="isload">
		<view class="surverycontent">
			<view class="item">
				<view class="t2"><text>今日</text></view>
				<view class="t3">销售金额：￥{{info.d_xiaoshou}}</view>
				<text class="t3">实收金额：￥{{info.d_shishou}}</text>
				<text class="t3">退款金额：￥{{info.d_tuikuan}}</text>
			</view>
			<view class="item">
				<view class="t2"><text>本月</text></view>
				<view class="t3">销售金额：￥{{info.m_xiaoshou}}</view>
				<text class="t3">实收金额：￥{{info.m_shishou}}</text>
				<text class="t3">退款金额：￥{{info.m_tuikuan}}</text>
			</view>
		</view>

		<view class="listcontent">
			<view class="list">
				<view class="item" @tap="goto" data-url="/adminExt/yuefengWater/deviceList">
					<view class="f1"><image :src="pre_url+'/static/img/admin/financenbg1.png'"></image></view>
					<view class="f2">设备管理</view>
					<text class="f3"></text>
					<image :src="pre_url+'/static/img/admin/financejiantou.png'" class="f4"></image>
				</view>
				<view class="item" @tap="goto" data-url="/adminExt/yuefengWater/cardList">
					<view class="f1"><image :src="pre_url+'/static/img/admin/financenbg2.png'"></image></view>
					<view class="f2">水卡管理</view>
					<text class="f3"></text>
					<image :src="pre_url+'/static/img/admin/financejiantou.png'" class="f4"></image>
				</view>
				<view class="item" @tap="goto" data-url="/adminExt/yuefengWater/orderList">
					<view class="f1"><image :src="pre_url+'/static/img/admin/financenbg2.png'"></image></view>
					<view class="f2">打水订单</view>
					<text class="f3"></text>
					<image :src="pre_url+'/static/img/admin/financejiantou.png'" class="f4"></image>
				</view>
			</view>
		</view>
	</block>
	<popmsg ref="popmsg"></popmsg>
	<loading v-if="loading"></loading>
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
			bid: 0,
			info: {}
		};
	},
	onLoad: function(opt) {
		this.opt = app.getopts(opt);
		this.getdata();
	},
	onPullDownRefresh: function() {
		this.getdata();
	},
	methods: {
		getdata: function() {
			var that = this;
			that.loading = true;
			app.post('ApiAdminYuefengWater/index', {}, function(res) {
				that.loading = false;
				if (res.status == 0) {
					app.alert(res.msg);
					return;
				}
				that.info = res.info;
				that.bid = res.bid;
				uni.setNavigationBarTitle({
					title: that.t('跃峰水站') + '管理'
				});
				that.loaded();
			});
		}
	}
};
</script>

<style>
.container { width: 100%; display: flex; flex-direction: column; }
page { background: #fff; }
.surverycontent { width: 100%; padding: 20rpx 24rpx 30rpx; display: flex; flex-wrap: wrap; background: #fff; padding-top: 20rpx; justify-content: space-between; }
.surverycontent .item { width: 340rpx; background: linear-gradient(to right, #ddeafe, #e6effe); margin-bottom: 20rpx; padding: 26rpx 30rpx; display: flex; flex-direction: column; border-radius: 20rpx; }
.surverycontent .item .t2 { width: 100%; color: #222; font-size: 36rpx; font-weight: bold; overflow-wrap: break-word; display: flex; align-items: flex-end; justify-content: flex-start; padding: 15rpx 0rpx; }
.surverycontent .item .t3 { width: 100%; color: #999; font-size: 24rpx; display: flex; align-items: center; flex-wrap: wrap; }
.listcontent { width: 100%; padding: 0 40rpx; background: #fff; position: relative; top: -20rpx; }
.list { width: 100%; background: #fff; margin-bottom: 20rpx; }
.list .item { height: 100rpx; line-height: 100rpx; display: flex; align-items: center; }
.list .f1 { width: 56rpx; height: 56rpx; line-height: 56rpx; display: flex; align-items: center; }
.list .f1 image { width: 56rpx; height: 56rpx; }
.list .f2 { font-size: 28rpx; color: #222; font-weight: bold; margin-left: 20rpx; }
.list .f3 { color: #979797; text-align: right; flex: 1; font-size: 24rpx; margin-right: 20rpx; display: flex; justify-content: flex-end; }
.list .f4 { width: 40rpx; height: 40rpx; }
</style>
