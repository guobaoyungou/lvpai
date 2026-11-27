<template>
<view class="container">
	<block v-if="isload">
		<view class="header-box">
			<text class="header-title">卡号：{{card_no}}</text>
		</view>
		<view class="log-content">
			<block v-for="(item, index) in datalist" :key="index">
				<view class="log-box">
					<view class="log-time">{{item.createtime}}</view>
					<view class="log-row" v-if="item.money != 0">
						<text class="log-label">余额变动：</text>
						<text class="log-val" :class="item.money > 0 ? 'up' : 'down'">{{item.money > 0 ? '+' : ''}}{{item.money}}元</text>
					</view>
					<view class="log-row" v-if="item.times != 0">
						<text class="log-label">次数变动：</text>
						<text class="log-val" :class="item.times > 0 ? 'up' : 'down'">{{item.times > 0 ? '+' : ''}}{{item.times}}次</text>
					</view>
					<view class="log-row" v-if="item.before_balance !== null">
						<text class="log-label">变动前余额：</text><text class="log-val">￥{{item.before_balance}}</text>
						<text class="log-label" style="margin-left:20rpx">变动后余额：</text><text class="log-val">￥{{item.after_balance}}</text>
					</view>
					<view class="log-row" v-if="item.before_times !== null">
						<text class="log-label">变动前次数：</text><text class="log-val">{{item.before_times}}</text>
						<text class="log-label" style="margin-left:20rpx">变动后次数：</text><text class="log-val">{{item.after_times}}</text>
					</view>
					<view class="log-remark" v-if="item.remark">备注：{{item.remark}}</view>
					<view class="log-ordernum" v-if="item.ordernum">订单号：{{item.ordernum}}</view>
				</view>
			</block>
		</view>
	</block>
	<loading v-if="loading"></loading>
	<nomore v-if="nomore"></nomore>
	<nodata v-if="nodata"></nodata>
	<popmsg ref="popmsg"></popmsg>
</view>
</template>

<script>
var app = getApp();

export default {
	data() {
		return {
			loading: false,
			isload: false,
			card_id: 0,
			card_no: '',
			datalist: [],
			pagenum: 1,
			nomore: false,
			nodata: false,
			pre_url: app.globalData.pre_url
		};
	},
	onLoad: function(opt) {
		this.opt = app.getopts(opt);
		this.card_id = parseInt(opt.id) || 0;
		this.card_no = opt.card_no || '';
		this.getdata();
	},
	onPullDownRefresh: function() {
		this.getdata();
	},
	onReachBottom: function() {
		if (!this.nodata && !this.nomore) {
			this.pagenum = this.pagenum + 1;
			this.getdata(true);
		}
	},
	methods: {
		getdata: function(loadmore) {
			if (!loadmore) {
				this.pagenum = 1;
				this.datalist = [];
			}
			var that = this;
			that.nodata = false;
			that.nomore = false;
			that.loading = true;
			app.post('ApiAdminYuefengWater/cardLog', { card_id: that.card_id, pagenum: that.pagenum }, function(res) {
				that.loading = false;
				var data = res.datalist;
				if (that.pagenum == 1) {
					that.datalist = data;
					if (data.length == 0) { that.nodata = true; }
					that.loaded();
				} else {
					if (data.length == 0) {
						that.nomore = true;
					} else {
						that.datalist = that.datalist.concat(data);
					}
				}
			});
		},
	}
};
</script>

<style>
.container { width: 100%; min-height: 100vh; background: #f5f5f5; }
.header-box { width: 100%; padding: 24rpx 4%; background: #fff; border-bottom: 1px solid #f0f0f0; }
.header-title { font-size: 28rpx; color: #333; font-weight: bold; }
.log-content { display: flex; flex-direction: column; padding-bottom: 40rpx; }
.log-box { width: 92%; margin: 16rpx 4%; padding: 20rpx; background: #fff; border-radius: 10rpx; }
.log-time { font-size: 24rpx; color: #999; margin-bottom: 10rpx; }
.log-row { display: flex; align-items: center; height: 40rpx; line-height: 40rpx; }
.log-label { font-size: 24rpx; color: #999; }
.log-val { font-size: 24rpx; color: #333; }
.log-val.up { color: #07C160; font-weight: bold; }
.log-val.down { color: #FA5151; font-weight: bold; }
.log-remark { font-size: 24rpx; color: #666; margin-top: 6rpx; }
.log-ordernum { font-size: 22rpx; color: #bbb; margin-top: 4rpx; }
</style>
