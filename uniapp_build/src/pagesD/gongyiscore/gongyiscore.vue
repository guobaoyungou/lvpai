<template>
	<view class="container">
		<block v-if="isload">
			<view class="custom-nav">
				<!-- 状态栏占位 (顶部留白) -->
			  <!-- #ifdef H5 --> 
				<view style="height: 40rpx;"></view>
				<!-- #endif -->
				<!-- #ifdef MP-WEIXIN -->
				<view style="height: 90rpx;"></view>
				<!-- #endif -->
				<view class="nav-content">
					<view class="back-btn" @click="goBack">
						<text class="arrow iconfont iconjiantou"></text>
					</view>
					<view class="nav-title">统计商城</view>
					<!-- <view class="right-icon">
						<view class="icon-box"></view>
					</view> -->
				</view>
			</view>

			<view class="content-box">
				
				<view class="card" @tap="goto" data-url="/admin/member/index">
					<view class="card-header">
						<text class="label">{{t('会员')}}数量</text>
						<text class="sub-label">昨日</text>
					</view>
					<view class="card-body">
						<text class="main-num">{{total.member_count}}</text>
						<text class="sub-num blue">{{total.yesterday_member_count}}</text>
					</view>
				</view>

				<view class="card" >
					<view class="card-header">
						<text class="label">商城销售额</text>
						<text class="sub-label">昨日</text>
					</view>
					<view class="card-body">
						<text class="main-num">{{total.shop_sales_money}}</text>
						<text class="sub-num black">{{total.yesterday_shop_sales_money}}</text>
					</view>
				</view>

				<view class="card">
					<view class="card-header">
						<text class="label">{{t('公益积分')}}</text>
						<text class="sub-label">昨日</text>
					</view>
					<view class="card-body">
						<text class="main-num">{{total.gongyi_score}}</text>
						<text class="sub-num blue">{{total.yesterday_gongyi_score}}</text>
					</view>
				</view>
			</view>
			
		</block>
		<loading v-if="loading"></loading>
		<dp-tabbar :opt="opt"></dp-tabbar>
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
				total:'',
				pre_url:app.globalData.pre_url,
			}
		},
		onLoad: function (opt) {
			this.opt = app.getopts(opt);
			this.getdata();
		},
		onPullDownRefresh: function () {
			this.getdata(true);
		},
		onPullDownRefresh: function () {
		  this.getdata(true);
		},
		methods: {
			getdata: function () {
				var that = this;
				that.loading = true;
				app.get('ApiGongyiScore/gongyiscoreTotal', {}, function (res) {
					that.loading = false;
					that.total = res.data;
					that.loaded();
				});
			},
			goBack() {
				uni.navigateBack();
			}
		}
	}
</script>

<style>
	.container{min-height:100vh;background:linear-gradient(to bottom,#409eff 0%,#e0efff 100%);padding-bottom:40rpx;box-sizing:border-box}
	.custom-nav{width:100%;background-color:transparent;box-sizing:border-box}
	.custom-nav .nav-content{display:flex;align-items:center;justify-content:space-between;height:88rpx;padding:0 30rpx;position:relative;margin-bottom: 20rpx;}
	.custom-nav .nav-content .back-btn{width:60rpx;height:60rpx;display:flex;align-items:center;justify-content:center;flex-shrink:0}
	.custom-nav .nav-content .back-btn .arrow{font-size:40rpx;color:#fff;font-weight:bold;transform:rotate(180deg);}
	.custom-nav .nav-content .nav-title{position:absolute;left:0;right:0;top:0;bottom:0;display:flex;align-items:center;justify-content:center;font-size:34rpx;font-weight:bold;color:#fff;pointer-events:none}
	.custom-nav .nav-content .right-icon{width:60rpx;display:flex;justify-content:flex-end;flex-shrink:0}
	.custom-nav .nav-content .right-icon .icon-box{width:50rpx;height:50rpx;border:2rpx solid #fff;border-radius:10rpx;display:flex;align-items:center;justify-content:center;color:#fff;font-size:24rpx}
	.content-box{padding:20rpx 30rpx}
	.content-box .card{background:#fff;border-radius:24rpx;padding:35rpx;margin-bottom:50rpx;box-shadow:0 4rpx 12rpx rgba(0,0,0,0.03)}
	.content-box .card .card-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:20rpx}
	.content-box .card .card-header .label{font-size:32rpx;color:#333;font-weight:bold}
	.content-box .card .card-header .sub-label{font-size:28rpx;color:#999}
	.content-box .card .card-body{display:flex;justify-content:space-between;align-items:baseline;padding:20rpx 0}
	.content-box .card .card-body .main-num{font-size:72rpx;font-weight:bold;color:#1a1a1a}
	.content-box .card .card-body .sub-num{font-size:48rpx;font-weight:bold}
	.content-box .card .card-body .sub-num.blue{color:#2563eb}
	.content-box .card .card-body .sub-num.black{color:#333}
</style>