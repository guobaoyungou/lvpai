<template>
	<view class="container">
		<block v-if="isload">
			<view class="topsearch flex-y-center">
				<view class="f1 flex-y-center">
					<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
					<input :value="keyword" placeholder="输入关键字搜索" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
				</view>
			</view>
			<view class="order-content">
				<block v-for="(item, index) in datalist" :key="index">
					<view class="order-box">
						<view class="content" style="border-bottom:none">
							<view>
								<image :src="item.pic"></image>
							</view>
							<view class="detail">
								<view class="t1">{{item.name}}</view>
								<view class="t2" style="color:#a88;">{{item.ggname}}</view>
								<view class="t2">库存：{{item.stock}}</view>
							</view>
						</view>
					</view>
				</block>
				<nomore v-if="nomore"></nomore>
			</view>
			<!-- 底部固定转移按钮 -->
			<view class="bottom-fixed">
				<view class="bottom-op">
					<button class="transfer-btn" :style="{backgroundColor:t('color1')}" @tap="goto" data-url="producthandle?type=1">去发货</button>
					<button class="transfer-btn" :style="{backgroundColor:t('color2')}" @tap="goto" data-url="producthandle?type=2" v-if="transfer_status==1">转移</button>
				</view>
			</view>
			<!-- 底部占位 -->
			<view style="height: 120rpx;"></view>
		</block>
		<loading v-if="loading"></loading>

		<nodata v-if="nodata" text="没有查找到相关商品"></nodata>
		<popmsg ref="popmsg"></popmsg>
	</view>
</template>

<script>
	var app = getApp();

	export default {
		data() {
			return {
				opt: {},
				pagenum: 1,
				nodata: false,
				nomore: false,
				loading: false,
				isload: false,
				keyword: '',
				pre_url: app.globalData.pre_url,
				datalist: [],
				selectedIds: [], // 多选：存储选中的商品ID数组
				transfer_status:0,//转移开关
			};
		},
		onLoad: function(opt) {
			this.opt = app.getopts(opt);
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
					this.selectedIds = []; // 刷新列表时清空已选
				}
				var that = this;
				var pagenum = that.pagenum;
				that.nodata = false;
				that.nomore = false;
				that.loading = true;
				app.post('ApiCloudWarehouse/mystock', {keyword: that.keyword,pagenum: pagenum}, function(res) {
					that.loading = false;
					var data = res.datalist;
					if (pagenum == 1) {
						that.datalist = data;
						if (data.length == 0) {
							that.nodata = true;
						}
						if(res.data){
							that.transfer_status = res.data.transfer_status;
						}
						that.loaded();
					} else {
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
			searchConfirm: function(e) {
				this.keyword = e.detail.value;
				this.getdata(false);
			}
		}
	};
</script>

<style>
	.container{width:100%}
	.topsearch{width:94%;margin:10rpx 3%}
	.topsearch .f1{height:60rpx;border-radius:30rpx;border:0;background-color:#fff;flex:1}
	.topsearch .f1 .img{width:24rpx;height:24rpx;margin-left:10px}
	.topsearch .f1 input{height:100%;flex:1;padding:0 20rpx;font-size:28rpx;color:#333}
	.topsearch .screen-view{font-size:24rpx;color:#999;margin-left:10rpx}
	.topsearch .screen-view-text{width:120rpx;text-align:right}
	.topsearch .screen-view text{font-size:23rpx;font-weight:bold;margin-left:8rpx;margin-top:3rpx}
	.topsearch .screen-view image{width:22rpx;height:22rpx;margin-left:10rpx;transform:rotate(180deg)}
	.order-content{display:flex;flex-direction:column;padding-bottom:20rpx}
	.order-box{width:94%;margin:10rpx 3%;padding:6rpx 3%;background:#fff;border-radius:8px}
	.order-box .content{display:flex;width:100%;padding:16rpx 0px;border-bottom:1px #e5e5e5 dashed;position:relative;align-items:center}
	.order-box .content:last-child{border-bottom:0}
	.order-box .content image{width:140rpx;height:140rpx;margin-left:16rpx}
	.order-box .content .detail{display:flex;flex-direction:column;margin-left:14rpx;flex:1}
	.order-box .content .detail .t1{font-size:26rpx;min-height:50rpx;line-height:36rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;word-break:break-all}
	.order-box .content .detail .t2{height:36rpx;line-height:36rpx;color:#999;overflow:hidden;font-size:24rpx}
	.bottom-fixed{position:fixed;bottom:0;left:0;width:100%;background:#fff;padding:20rpx 0;box-shadow:0 -2rpx 10rpx rgba(0,0,0,0.05);z-index:100}
	.transfer-btn{flex:1;margin:0 auto;background:#ff4246;color:#fff;font-size:30rpx}
	.btn1{margin-left:20rpx}
	.btn2{margin-left:20rpx;width:120rpx;height:60rpx;line-height:60rpx;color:#333;background:#fff;border:1px solid #cdcdcd;border-radius:3px;text-align:center}
	.content .stockwarning image{width:30rpx;height:30rpx;margin-right:10rpx}
	.clist-item{display:flex;border-bottom:1px solid #f5f5f5;padding:20rpx 30rpx}
	.popup_but_view{width:92%;margin:0 auto;align-items:center;justify-content:space-between}
	.popup_but{width:48%;padding:16rpx 0rpx;border-radius:60rpx;text-align:center;font-size:28rpx;color:#FFFFFF;border:1px solid;box-sizing:border-box}
	.bottom-op{display:flex;justify-content:center;width:95%;margin:0 auto;border-radius:36px;overflow:hidden}
</style>