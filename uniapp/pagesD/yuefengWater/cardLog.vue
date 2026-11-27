<template>
	<view class="container">
		<view class="card-header">
			<view class="header-title">{{cardName}}</view>
			<view class="header-sub">变动明细</view>
		</view>

		<view class="log-list">
			<block v-for="(item, index) in datalist" :key="index">
				<view class="log-item">
					<view class="log-top flex flex-bt">
						<view class="log-type" :class="item.money > 0 || item.times > 0 ? 'type-in' : 'type-out'">
							{{item.money > 0 || item.times > 0 ? '充值' : (item.money < 0 || item.times < 0 ? '消费' : '其他')}}
						</view>
						<view class="log-time">{{item.createtime}}</view>
					</view>
					<view class="log-body">
						<block v-if="card_type_hex=='01'">
							<view class="log-row">
								<text class="log-label">金额变动：</text>
								<text class="log-value" :class="item.money > 0 ? 'val-in' : 'val-out'">{{item.money > 0 ? '+' : ''}}{{item.money}}元</text>
							</view>
							<view class="log-row">
								<text class="log-label">变动前：</text>
								<text class="log-value">余额：¥{{item.before_balance}}</text>
							</view>
							<view class="log-row">
								<text class="log-label">变动后：</text>
								<text class="log-value">余额：¥{{item.after_balance}} </text>
							</view>
						</block>
						<block v-if="card_type_hex=='02'">
							<view class="log-row">
								<text class="log-label">次数变动：</text>
								<text class="log-value" :class="item.times > 0 ? 'val-in' : 'val-out'">{{item.times > 0 ? '+' : ''}}{{item.times}}次</text>
							</view>
							<view class="log-row">
								<text class="log-label">变动前：</text>
								<text class="log-value"> 次数：{{item.before_times}}</text>
							</view>
							<view class="log-row">
								<text class="log-label">变动后：</text>
								<text class="log-value">  次数：{{item.after_times}}</text>
							</view>
						</block>
						<view class="log-row" v-if="item.remark">
							<text class="log-label">备注：</text>
							<text class="log-value log-remark">{{item.remark}}</text>
						</view>
					</view>
				</view>
			</block>
		</view>

		<nodata v-if="nodata"></nodata>
		<nomore v-if="nomore"></nomore>
		<loading v-if="loading"></loading>
	</view>
</template>

<script>
	var app = getApp();

	export default {
		data() {
			return {
				cardId: 0,
				cardName: '水卡明细',
				datalist: [],
				pagenum: 1,
				limit: 20,
				loading: false,
				nodata: false,
				nomore: false,
				card_type_hex:'01'
			};
		},
		onLoad: function(opt) {
			this.opt = app.getopts(opt);
			this.cardId = parseInt(this.opt.card_id) || 0;
			this.cardName = decodeURIComponent(this.opt.card_name || '水卡明细');
			if (!this.cardId) {
				app.error('参数错误');
				return;
			}
			this.getdata();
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
			getdata: function(loadmore) {
				var that = this;
				if (!loadmore) {
					that.pagenum = 1;
					that.nodata = false;
					that.nomore = false;
				}
				that.loading = true;
				app.get('ApiYuefengWater/cardLog', {
					card_id: that.cardId,
					page: that.pagenum,
					limit: that.limit,
				}, function(res) {
					that.loading = false;
					if (res.status == 0) {
						app.error(res.msg);
						return;
					}
					var data = res.data || [];
					if (that.pagenum == 1) {
						that.datalist = data;
						if (data.length == 0) that.nodata = true;
						that.card_type_hex = res.card_type_hex;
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
	}
</script>

<style>
	.container{display: flex;flex-direction: column;min-height: 100vh;background: #f5f5f5;}
	.card-header{background: linear-gradient(135deg, #0074FE, #359BF7);padding: 40rpx 30rpx;color: #fff;}
	.header-title{font-size: 36rpx;font-weight: bold;}
	.header-sub{font-size: 24rpx;opacity: 0.7;margin-top: 8rpx;}

	.log-list{padding: 20rpx 4%;}
	.log-item{background: #fff;border-radius: 12rpx;padding: 24rpx;margin-bottom: 16rpx;}
	.log-top{display: flex;justify-content: space-between;align-items: center;margin-bottom: 16rpx;padding-bottom: 16rpx;border-bottom: 1px solid #f0f0f0;}
	.log-type{font-size: 28rpx;font-weight: bold;padding: 4rpx 16rpx;border-radius: 6rpx;}
	.log-type.type-in{color: #27ae60;background: rgba(39,174,96,0.1);}
	.log-type.type-out{color: #e74c3c;background: rgba(231,76,60,0.1);}
	.log-time{font-size: 24rpx;color: #999;}
	.log-body{}
	.log-row{display: flex;align-items: center;margin-bottom: 8rpx;font-size: 26rpx;}
	.log-label{color: #999;width: 140rpx;flex-shrink: 0;}
	.log-value{color: #333;}
	.log-value.val-in{color: #27ae60;font-weight: bold;}
	.log-value.val-out{color: #e74c3c;font-weight: bold;}
	.log-remark{color: #666;font-size: 24rpx;}
</style>
