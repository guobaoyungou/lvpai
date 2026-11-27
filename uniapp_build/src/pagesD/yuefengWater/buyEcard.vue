<template>
	<view class="container">
		<view class="top-bar">
			<view class="top-title">购买电子卡</view>
			<!-- <view class="top-tip">购买充值套餐即时生成一张<text class="hl">电子卡</text>，无需实体卡，打水时扣次数，多次购买互不影响</view> -->
		</view>

		<view class="pkg-list" v-if="packageList.length > 0">
			<view class="pkg-item" :class="selectedPackageId == p.id ? 'pkg-active' : ''" v-for="p in packageList" :key="p.id" :data-pkg="p" @tap="selectPackage">
				<view class="pkg-top">
					<view class="pkg-name">{{p.name}}</view>
					<view class="pkg-type">{{p.type_name}}</view>
					<!-- <view class="pkg-bid" v-if="p.bid_name">{{p.bid_name}}</view> -->
					<view class="pkg-price" v-if="p.type == 1">¥{{Number(p.amount).toFixed(2)}}/次</view>
					<view class="pkg-price" v-else>¥{{Number(p.amount).toFixed(2)}}</view>
				</view>
				<view class="pkg-info">
					<block v-if="p.type == 1">按次购买，次数自选</block>
					<block v-else>{{p.max_times == 0 ? '不限次数' : p.max_times+'次'}}<text v-if="p.valid_days > 0"> · 有效期{{p.valid_days_text}}</text></block>
				</view>
				<view class="pkg-info" v-if="p.gift_text">
					<text v-if="p.gift_text" class="pkg-gift">赠 {{p.gift_text}}</text>
				</view>
				<view class="pkg-times" v-if="selectedPackageId == p.id && p.type == 1">
					<view class="times-label">选择充值次数</view>
					<view class="times-grid">
						<view class="times-item" :class="selectedTimes == t ? 'times-active' : ''" v-for="t in timesOptions" :key="t" :data-val="t" @tap.stop="selectTimes">{{t}}次</view>
					</view>
					<view class="times-custom">
						<text class="times-custom-label">自定义</text>
						<input class="times-input" type="number" :value="customTimes" placeholder="输入次数" @input="onCustomInput" />
					</view>
				</view>
			</view>
		</view>
		<view class="pkg-empty" v-if="isload && packageList.length == 0">暂无可购买的充值套餐</view>

		<view class="footer">
			<view class="footer-left">
				<text class="footer-label">合计</text>
				<text class="footer-price">¥{{totalAmount}}</text>
				<text class="footer-detail" v-if="selectedPackageType == 1 && selectedTimes > 0">（{{selectedTimes}}次 × ¥{{unitPrice}}/次）</text>
			</view>
			<view class="footer-btn" :class="totalAmount > 0 ? 'btn-active' : 'btn-disabled'" @tap="submit">立即购买</view>
		</view>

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
				packageList: [],
				selectedPackageId: 0,
				selectedPackageType: 0,
				unitPrice: 0,
				selectedTimes: 0,
				customTimes: '',
				timesOptions: [10, 20, 50, 100],
				totalAmount: 0,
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
				app.get('ApiYuefengWater/packageList', {}, function(res) {
					that.loading = false;
					that.isload = true;
					if (res.status == 0) {
						app.error(res.msg);
						return;
					}
					that.packageList = res.data || [];
				});
			},
			selectPackage: function(e) {
				var pkg = e.currentTarget.dataset.pkg;
				this.selectedPackageId = pkg.id;
				this.selectedPackageType = parseInt(pkg.type) || 0;
				this.unitPrice = parseFloat(pkg.amount) || 0;
				this.selectedTimes = 0;
				this.customTimes = '';
				if (this.selectedPackageType == 1) {
					// 次卡型电子卡：金额等选择次数后计算
					this.totalAmount = 0;
				} else {
					// 时效套餐：固定金额
					this.totalAmount = parseFloat(this.unitPrice.toFixed(2));
				}
			},
			selectTimes: function(e) {
				var val = parseInt(e.currentTarget.dataset.val) || 0;
				this.selectedTimes = val;
				this.customTimes = '';
				this.calcAmount();
			},
			onCustomInput: function(e) {
				this.customTimes = e.detail.value;
				this.selectedTimes = parseInt(e.detail.value) || 0;
				this.calcAmount();
			},
			calcAmount: function() {
				this.totalAmount = parseFloat((this.selectedTimes * this.unitPrice).toFixed(2));
			},
			submit: function() {
				var that = this;
				if (that.selectedPackageId <= 0) {
					app.error('请先选择套餐');
					return;
				}
				if (that.totalAmount <= 0) {
					app.error('请选择充值次数');
					return;
				}
				var postData = { package_id: that.selectedPackageId };
				if (that.selectedPackageType == 1) {
					postData.times = that.selectedTimes;
				}
				that.loading = true;
				app.post('ApiYuefengWater/createPackageOrder', postData, function(res) {
					that.loading = false;
					if (res.status == 0) {
						app.error(res.msg);
						return;
					}
					if (res.payorderid) {
						app.goto('/pagesM/pay/pay?id=' + res.payorderid, 'redirectTo');
					} else {
						app.error('创建支付订单失败');
					}
				});
			},
		}
	}
</script>

<style>
	.container{display: flex;flex-direction: column;min-height: 100vh;background: #f5f5f5;padding-bottom: 140rpx;}
	.top-bar{width: 100%;background: linear-gradient(135deg, #0074FE 0%, #359BF7 100%);padding: 40rpx 30rpx 60rpx;color: #fff;}
	.top-title{font-size: 40rpx;font-weight: bold;margin-bottom: 10rpx;}
	.top-tip{font-size: 24rpx;color: rgba(255,255,255,0.85);line-height: 38rpx;}
	.top-tip .hl{color: #FFD54A;font-weight: bold;}

	.pkg-list{width: 92%;margin: -20rpx 4% 0;position: relative;z-index: 1;}
	.pkg-item{background: #fff;border-radius: 16rpx;padding: 26rpx;margin-bottom: 20rpx;border: 2px solid transparent;}
	.pkg-item.pkg-active{border-color: #0074FE;background: rgba(0,116,254,0.03);}
	.pkg-top{display: flex;align-items: center;}
	.pkg-name{font-size: 30rpx;font-weight: bold;color: #333;}
	.pkg-type{margin-left: 14rpx;font-size: 20rpx;color: #0074FE;border: 1px solid #0074FE;border-radius: 6rpx;padding: 0 10rpx;}
	.pkg-bid{margin-left: 10rpx;font-size: 20rpx;color: #999;}
	.pkg-price{margin-left: auto;font-size: 32rpx;color: #e74c3c;font-weight: bold;}
	.pkg-info{margin-top: 14rpx;font-size: 24rpx;color: #666;line-height: 36rpx;}
	.pkg-gift{color: #ff8c00;margin-left: 16rpx;}
	.pkg-times{margin-top: 20rpx;padding-top: 20rpx;border-top: 1px dashed #E2DFDF;}
	.times-label{font-size: 24rpx;color: #666;margin-bottom: 14rpx;}
	.times-grid{display: flex;flex-wrap: wrap;gap: 16rpx;}
	.times-item{width: 22%;border: 2px solid #E2DFDF;border-radius: 12rpx;padding: 14rpx 0;text-align: center;font-size: 26rpx;color: #333;}
	.times-item.times-active{border-color: #0074FE;color: #0074FE;background: rgba(0,116,254,0.05);}
	.times-custom{margin-top: 16rpx;display: flex;align-items: center;border: 2px solid #E2DFDF;border-radius: 12rpx;padding: 0 20rpx;height: 72rpx;}
	.times-custom-label{font-size: 26rpx;color: #333;margin-right: 10rpx;}
	.times-input{flex: 1;font-size: 28rpx;color: #333;}

	.pkg-empty{width: 92%;margin: 40rpx 4%;background: #fff;border-radius: 16rpx;padding: 60rpx 0;text-align: center;font-size: 26rpx;color: #999;}

	.footer{position: fixed;left: 0;right: 0;bottom: 0;background: #fff;padding: 20rpx 30rpx calc(20rpx + env(safe-area-inset-bottom));display: flex;align-items: center;box-shadow: 0 -4rpx 16rpx rgba(0,0,0,0.06);}
	.footer-left{flex: 1;}
	.footer-label{font-size: 24rpx;color: #999;}
	.footer-price{font-size: 40rpx;color: #e74c3c;font-weight: bold;margin-left: 10rpx;}
	.footer-detail{font-size: 22rpx;color: #999;margin-left: 10rpx;}
	.footer-btn{width: 240rpx;height: 84rpx;line-height: 84rpx;text-align: center;border-radius: 42rpx;font-size: 30rpx;color: #fff;}
	.footer-btn.btn-active{background: #0074FE;}
	.footer-btn.btn-disabled{background: #ccc;}
</style>