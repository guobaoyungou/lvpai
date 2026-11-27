<template>
<view class="container">
	<block v-if="isload">
		<dd-tab :itemdata="['全部','待支付','已支付','退款中','已退款']" :itemst="['all','0','1','2','3']" :st="st" :isfixed="true" @changetab="changetab"></dd-tab>
		<view style="width:100%;height:100rpx"></view>
		<!-- #ifndef H5 || APP-PLUS -->
		<view class="topsearch flex-y-center">
			<view class="f1 flex-y-center">
				<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
				<input :value="keyword" placeholder="搜索订单号/设备编号/卡号" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
			</view>
		</view>
		<!-- #endif -->
		<view class="order-content">
			<block v-for="(item, index) in datalist" :key="index">
				<view class="order-box">
					<view class="head">
						<view>{{item.ordernum}}</view>
						<view class="flex1"></view>
						<text class="st" :class="'st-'+item.consume_status">{{item.pay_status_name}}{{item.consume_status > 0 ? '·'+item.consume_status_name : ''}}</text>
					</view>
					<view class="content">
						<view class="detail">
							<view class="t1">设备编号：{{item.equipment_code}}</view>
							<view class="t1">水卡号：{{item.card_no || '--'}}</view>
							<view class="t1">支付方式：{{item.pay_type_name}}</view>
							<view class="t1">支付时间：{{item.paytime}}</view>
						</view>
					</view>
					<view class="content">
						<view class="detail">
							<view>预付金额：￥{{item.pay_amount}}</view>
							<view>实付金额：￥{{item.actual_amount}}</view>
							<view v-if="item.refund_amount > 0">退款金额：￥{{item.refund_amount}}</view>
							<view v-if="item.water_volume > 0">打水量：{{item.water_volume}}升</view>
							<view v-if="item.water_duration > 0">打水时长：{{item.water_duration}}秒</view>
						</view>
					</view>
					<view class="bottom flex-y-center" v-if="item.member">
						<image :src="item.member.headimg" style="width:40rpx;height:40rpx;border-radius:50%;margin-right:10rpx" />
						<text style="font-weight:bold;color:#333;margin-right:8rpx">{{item.member.nickname}}</text>(ID:{{item.mid}})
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
			pre_url: app.globalData.pre_url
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
		this.getdata();
	},
	onReachBottom: function() {
		if (!this.nodata && !this.nomore) {
			this.pagenum = this.pagenum + 1;
			this.getdata(true);
		}
	},
	onNavigationBarSearchInputConfirmed: function(e) {
		this.searchConfirm({ detail: { value: e.text } });
	},
	methods: {
		getdata: function(loadmore) {
			if (!loadmore) {
				this.pagenum = 1;
				this.datalist = [];
			}
			var that = this;
			var pagenum = that.pagenum;
			var st = that.st;
			that.nodata = false;
			that.nomore = false;
			that.loading = true;
			app.post('ApiAdminYuefengWater/getOrderList', { keyword: that.keyword, st: st, pagenum: pagenum }, function(res) {
				that.loading = false;
				var data = res.datalist;
				if (pagenum == 1) {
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
		changetab: function(st) {
			this.st = st;
			uni.pageScrollTo({ scrollTop: 0, duration: 0 });
			this.getdata();
		},
		searchConfirm: function(e) {
			this.keyword = e.detail.value;
			this.getdata(false);
		}
	}
};
</script>

<style>
.container { width: 100%; }
.topsearch { width: 94%; margin: 10rpx 3%; }
.topsearch .f1 { height: 60rpx; border-radius: 30rpx; border: 0; background-color: #fff; flex: 1; }
.topsearch .f1 .img { width: 24rpx; height: 24rpx; margin-left: 10px; }
.topsearch .f1 input { height: 100%; flex: 1; padding: 0 20rpx; font-size: 28rpx; color: #333; }
.order-content { display: flex; flex-direction: column; }
.order-box { width: 94%; margin: 10rpx 3%; padding: 16rpx 3%; background: #fff; border-radius: 8px; }
.order-box .head { display: flex; width: 100%; border-bottom: 1px #f4f4f4 solid; height: 70rpx; line-height: 70rpx; overflow: hidden; color: #999; font-size: 24rpx; }
.order-box .head .st { font-size: 24rpx; }
.order-box .head .st-0 { color: #FF9500; }
.order-box .head .st-1 { color: #2A6DF7; }
.order-box .head .st-2 { color: #07C160; }
.order-box .head .st-3 { color: #FA5151; }
.order-box .content { display: flex; width: 100%; padding: 16rpx 0px; border-bottom: 1px #f4f4f4 dashed; position: relative; }
.order-box .content:last-child { border-bottom: 0; }
.order-box .content .detail { display: flex; flex-direction: column; margin-left: 14rpx; flex: 1; font-size: 26rpx; line-height: 36rpx; }
.order-box .content .detail .t1 { font-size: 26rpx; line-height: 36rpx; margin-bottom: 10rpx; }
.order-box .bottom { width: 100%; padding: 10rpx 0px; border-top: 1px #f4f4f4 solid; color: #555; font-size: 24rpx; }
</style>
