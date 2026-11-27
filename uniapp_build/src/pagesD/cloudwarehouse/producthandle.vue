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
						<view class="content">
							<image :src="item.pic" class="pro-img"></image>
							<view class="info">
								<view class="t1">{{item.name}}</view>
								<view class="t2" style="color:#a88;">{{item.ggname}}</view>
								<view class="stock-row">
									<text class="stock-text">库存：{{item.stock}}</text>
									<view class="addnum">
										<view class="minus" @tap.stop="changeNum(index, -1)">
											<image class="img" :src="pre_url+'/static/img/cart-minus.png'" />
										</view>
										<input class="input" type="number" :value="item.num" @input="onNumInput(index, $event)" @blur="onNumBlur(index, $event)" />
										<view class="plus" @tap.stop="changeNum(index, 1)">
											<image class="img" :src="pre_url+'/static/img/cart-plus.png'" />
										</view>
									</view>
								</view>
							</view>
						</view>
					</view>
				</block>
				<nomore v-if="nomore"></nomore>
			</view>
			<!-- 底部固定按钮 -->
			<view class="bottom-fixed">
				<view class="bottom-op">
					<button class="transfer-btn" :style="{backgroundColor:t('color1')}" @tap="onConfirm" v-if="type==1">发货</button>
					<button class="transfer-btn" :style="{backgroundColor:t('color2')}" @tap="onConfirm" v-if="type==2">转移</button>
				</view>
			</view>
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
				type: 0, //1:发货 2：转移
			};
		},
		onLoad: function(opt) {
			this.opt = app.getopts(opt);
			this.type = this.opt.type || 0;
			if(this.type == 1){
				uni.setNavigationBarTitle({ title: '发货' });
			}
			if(this.type == 2){
				uni.setNavigationBarTitle({ title: '库存转移' });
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
		methods: {
			getdata: function(loadmore) {
				if (!loadmore) {
					this.pagenum = 1;
					this.datalist = [];
				}
				var that = this;
				var pagenum = that.pagenum;
				that.nodata = false;
				that.nomore = false;
				that.loading = true;
				app.post('ApiCloudWarehouse/mystock', {
					keyword: that.keyword,
					pagenum: pagenum
				}, function(res) {
					that.loading = false;
					var data = res.datalist;
					if (pagenum == 1) {
						if (data.length == 0) {
							that.nodata = true;
						}
						if (data && data.length) {
							data.forEach(function(item) {
								item.num = 0;
							});
						}
						that.datalist = data;
						if (res.data) {
							if(res.data.transfer_status == 0 && that.type == 2){
								return app.alert('库存转移功能已关闭');
							}
						}
						that.loaded();
					} else {
						if (data.length == 0) {
							that.nomore = true;
						} else {
							data.forEach(function(item) {
								item.num = 0;
							});
							var newdata = that.datalist.concat(data);
							that.datalist = newdata;
						}
					}
				});
			},
			changeNum: function(index, delta) {
				var item = this.datalist[index];
				var newVal = item.num + delta;
				if (newVal < 0) newVal = 0;
				if (newVal > item.stock) newVal = item.stock;
				this.$set(item, 'num', newVal);
			},
			onNumBlur: function(index, e) {
				var val = parseInt(e.detail.value);
				if (isNaN(val)) val = 0;
				var item = this.datalist[index];
				if (val < 0) val = 0;
				if (val > item.stock) val = item.stock;
				this.$set(item, 'num', val);
			},
			onNumInput: function(index, e) {
				var val = e.detail.value;
				this.datalist[index].num = val === '' ? 0 : parseInt(val);
			},
			// 统一确认方法：构建 prodata 字符串并跳转（兼容 ES5）
			onConfirm: function() {
				var parts = [];
				var that = this;
				that.datalist.forEach(function(item) {
					if (item.num > 0) {
						parts.push(item.id + ',' + item.num);
					}
				});
				var prodata = parts.join('-');
				if (!prodata) {
					app.error('请先选择商品');
					return;
				}
				app.goto('/pagesD/cloudwarehouse/confirmorder?type=' + that.type + '&prodata=' + prodata);
			},
			searchConfirm: function(e) {
				this.keyword = e.detail.value;
				this.getdata(false);
			}
		}
	};
</script>

<style>
	/* 样式保持不变 */
	.container{width:100%}
	.topsearch{width:94%;margin:10rpx 3%}
	.topsearch .f1{height:60rpx;border-radius:30rpx;border:0;background-color:#fff;flex:1}
	.topsearch .f1 .img{width:24rpx;height:24rpx;margin-left:10px}
	.topsearch .f1 input{height:100%;flex:1;padding:0 20rpx;font-size:28rpx;color:#333}
	.order-content{display:flex;flex-direction:column;padding-bottom:20rpx}
	.order-box{width:94%;margin:10rpx 3%;padding:6rpx 3%;background:#fff;border-radius:8px}
	.order-box .content{display:flex;align-items:center;padding:16rpx 0;}
	.pro-img{width:140rpx;height:140rpx;margin-right:16rpx;flex-shrink:0}
	.info{flex:1;display:flex;flex-direction:column}
	.info .t1{font-size:28rpx;font-weight:500;line-height:1.4;margin-bottom:8rpx;word-break:break-all;color:#333}
	.info .t2{font-size:24rpx;line-height:36rpx;color:#999}
	.stock-row{display:flex;align-items:center;justify-content:space-between}
	.stock-text{font-size:24rpx;color:#999}
	.addnum{font-size:30rpx;color:#666;width:auto;display:flex;align-items:center;flex-shrink:0}
	.addnum .plus,.addnum .minus{width:76rpx;height:66rpx;background:#F6F8F7;display:flex;align-items:center;justify-content:center}
	.addnum .img{width:30rpx;height:30rpx}
	.addnum .input{flex:1;width:70rpx;border:0;text-align:center;color:#2B2B2B;font-size:28rpx;background:transparent}
	.bottom-fixed{position:fixed;bottom:0;left:0;width:100%;background:#fff;padding:20rpx 0;box-shadow:0 -2rpx 10rpx rgba(0,0,0,0.05);z-index:100}
	.transfer-btn{flex:1;margin:0 auto;background:#ff4246;color:#fff;font-size:30rpx}
	.bottom-op{display:flex;justify-content:center;width:95%;margin:0 auto;border-radius:36px;overflow:hidden}
	.btn1{margin-left:20rpx}
	.btn2{margin-left:20rpx;width:120rpx;height:60rpx;line-height:60rpx;color:#333;background:#fff;border:1px solid #cdcdcd;border-radius:3px;text-align:center}
	.content .stockwarning image{width:30rpx;height:30rpx;margin-right:10rpx}
	.clist-item{display:flex;border-bottom:1px solid #f5f5f5;padding:20rpx 30rpx}
	.popup_but_view{width:92%;margin:0 auto;align-items:center;justify-content:space-between}
	.popup_but{width:48%;padding:16rpx 0rpx;border-radius:60rpx;text-align:center;font-size:28rpx;color:#FFFFFF;border:1px solid;box-sizing:border-box}
</style>