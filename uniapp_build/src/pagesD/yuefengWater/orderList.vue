<template>
	<view class="container">
		<block v-if="isload">
			<dd-tab :itemdata="['全部','待支付','消费成功','已退款']" :itemst="['all','0','cs2','3']" :st="st" :isfixed="true" @changetab="changetab"></dd-tab>
			<view style="width:100%;height:100rpx"></view>
			<!-- #ifndef H5 || APP-PLUS -->
			<view class="topsearch flex-y-center">
				<view class="f1 flex-y-center">
					<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
					<input :value="keyword" placeholder="输入关键字搜索" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
				</view>
			</view>
			<!-- #endif -->
			<view class="order-content">
				<block v-for="(item, index) in datalist" :key="index">
					<view class="order-box">
						<view class="head">
							<view>订单号：{{item.ordernum}}</view>
							<view class="flex1"></view>
							<text class="st-tag" :class="'st-'+item.consume_status">{{item.pay_status_name}}{{item.consume_status > 0 ? '·'+item.consume_status_name : ''}}</text>
						</view>
						<view class="content">
							<view class="detail">
								<view class="t1">设备编号：{{item.equipment_code}}</view>
								<view class="t1" v-if="item.pay_type==1">水卡号：{{item.card_no}}</view>
								<view class="t1" v-if="item.pay_type==2">支付方式：{{item.paytype}}</view>
								<view class="t1">下单时间：{{formatTime(item.createtime)}}</view>
							</view>
						</view>
						<view class="content">
							<view class="detail">
								<view>预扣金额：<text class="price">¥{{item.pay_amount}}</text></view>
								<view v-if="item.actual_amount > 0">实际消费：<text class="price">¥{{item.actual_amount}}</text></view>
								<view v-if="item.refund_amount > 0">退款金额：<text class="price refund">¥{{item.refund_amount}}</text></view>
								<view v-if="item.water_volume > 0">出水量：{{item.water_volume}}升</view>
							</view>
						</view>
					</view>
				</block>
			</view>
			<nomore v-if="nomore"></nomore>
			<nodata v-if="nodata"></nodata>
		</block>
		<loading v-if="loading"></loading>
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
				st: 'all',
				datalist: [],
				pagenum: 1,
				nomore: false,
				nodata: false,
				keyword: '',
				pre_url: app.globalData.pre_url,
				statusMap: {
					0: '待消费',
					1: '消费中',
					2: '消费成功',
					3: '消费失败',
				},
			};
		},
		onLoad: function(opt) {
			this.opt = app.getopts(opt);
			if (this.opt && this.opt.st) {
				this.st = this.opt.st;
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
		onNavigationBarSearchInputConfirmed: function(e) {
			this.searchConfirm({detail: {value: e.text}});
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
				var params = {page: that.pagenum, limit: 20};
				if (that.st == 'cs2') {
					params.status = 1;
					params.consume_status = 2;
				} else if (that.st !== 'all') {
					params.status = that.st;
				}
				if (that.keyword) params.keyword = that.keyword;
				app.get('ApiYuefengWater/orderList', params, function(res) {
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
				});
			},
			changetab: function(st) {
				this.st = st;
				uni.pageScrollTo({scrollTop: 0, duration: 0});
				this.getdata();
			},
			searchConfirm: function(e) {
				this.keyword = e.detail.value;
				this.getdata(false);
			},
			formatTime: function(timestamp) {
				if (!timestamp) return '';
				var date = new Date(timestamp * 1000);
				var y = date.getFullYear();
				var m = (date.getMonth() + 1).toString().padStart(2, '0');
				var d = date.getDate().toString().padStart(2, '0');
				var h = date.getHours().toString().padStart(2, '0');
				var min = date.getMinutes().toString().padStart(2, '0');
				var s = date.getSeconds().toString().padStart(2, '0');
				return y + '-' + m + '-' + d + ' ' + h + ':' + min + ':' + s;
			},
		}
	};
</script>

<style>
	.container{width:100%;min-height:100vh;background:#f5f5f5;}
	.topsearch{width:94%;margin:10rpx 3%;}
	.topsearch .f1{height:60rpx;border-radius:30rpx;border:0;background-color:#fff;flex:1}
	.topsearch .f1 .img{width:24rpx;height:24rpx;margin-left:10px}
	.topsearch .f1 input{height:100%;flex:1;padding:0 20rpx;font-size:28rpx;color:#333;}
	.order-content{display:flex;flex-direction:column}
	.order-box{width:94%;margin:10rpx 3%;padding:16rpx 3%;background:#fff;border-radius:8px}
	.order-box .head{display:flex;width:100%;border-bottom:1px #f4f4f4 solid;height:70rpx;line-height:70rpx;overflow:hidden;color:#999;font-size:24rpx;}
	.order-box .head .st-tag{text-align:right;font-size:24rpx;}
	.order-box .head .st-0{color:#FF9500;}
	.order-box .head .st-1{color:#0074FE;}
	.order-box .head .st-2{color:#4CD964;}
	.order-box .head .st-3{color:#FF4444;}

	.order-box .content{display:flex;width:100%;padding:16rpx 0px;border-bottom:1px #f4f4f4 dashed;position:relative}
	.order-box .content:last-child{border-bottom:0;}
	.order-box .content .detail{display:flex;flex-direction:column;margin-left:14rpx;flex:1;font-size:26rpx;color:#666;line-height:40rpx;}
	.order-box .content .detail .t1{font-size:26rpx;line-height:36rpx;margin-bottom:6rpx;color:#333;}
	.order-box .content .detail .price{color:#333;font-weight:bold;}
	.order-box .content .detail .price.refund{color:#FF4444;}

	.flex1{flex:1;}
</style>
