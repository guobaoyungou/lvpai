<template>
<view class="container">
	<!-- 排序栏 -->
	<view class="sort-bar">
		<view class="sort-item" :style="{color:(!field||field=='createtime')?t('color1'):'#323232'}" @tap="changeOrder" data-field="createtime" data-order="desc">最新</view>
		<view class="sort-item" @tap="changeOrder" data-field="sales" :data-order="order=='asc'?'desc':'asc'">
			<text :style="field=='sales'?'color:'+t('color1'):''">销量</text>
			<text class="iconfont iconshangla" :style="field=='sales'&&order=='asc'?'color:'+t('color1'):''"></text>
			<text class="iconfont icondaoxu" :style="field=='sales'&&order=='desc'?'color:'+t('color1'):''"></text>
		</view>
		<view class="sort-item" @tap="changeOrder" data-field="sell_price" :data-order="order=='asc'?'desc':'asc'">
			<text :style="field=='sell_price'?'color:'+t('color1'):''">价格</text>
			<text class="iconfont iconshangla" :style="field=='sell_price'&&order=='asc'?'color:'+t('color1'):''"></text>
			<text class="iconfont icondaoxu" :style="field=='sell_price'&&order=='desc'?'color:'+t('color1'):''"></text>
		</view>
		<view class="sort-item" @tap="changeOrder" data-field="stock" :data-order="order=='asc'?'desc':'asc'">
			<text :style="field=='stock'?'color:'+t('color1'):''">库存</text>
			<text class="iconfont iconshangla" :style="field=='stock'&&order=='asc'?'color:'+t('color1'):''"></text>
			<text class="iconfont icondaoxu" :style="field=='stock'&&order=='desc'?'color:'+t('color1'):''"></text>
		</view>
	</view>

	<!-- 商品列表 -->
	<scroll-view class="list-box" scroll-y="true" @scrolltolower="scrolltolower">
		<view v-for="(item, index) in datalist" :key="index" class="item">
			<view :data-url="'/pagesM/shop/product?id='+item.proid" @tap="goto" class="product-item2">
				<view class="product-pic">
					<image :src="item.product.pic" mode="widthFix"></image>
				</view>
				<view class="product-info">
					<view class="p1">{{item.product.name}}</view>
					<view class="p2">
						<view class="t1" :style="{color:t('color1')}"><text style="font-size:22rpx">￥</text>{{item.product.sell_price}}</view>
						<view v-if="item.product.market_price*1 > item.product.sell_price*1">
							<text class="t2">￥{{item.product.market_price}}</text>
						</view>
					</view>
					<view class="p3">
						<text class="p3-item" v-if="item.product.sales>0">已售{{item.product.sales}}件</text>
						<text class="p3-item stock-item">库存{{item.product.stock}}</text>
						<!-- <text class="p3-item" v-if="item.product.sellpoint">{{item.product.sellpoint}}</text> -->
					</view>
				</view>
			</view>
			<view class="foot">
				<text class="flex1">收藏时间：{{item.createtime}}</text>
				<text v-if="item.ismine" class="btn" @tap="favoritedel" :data-id="item.id">取消收藏</text>
			</view>
		</view>

		<nomore v-if="nomore"></nomore>
		<nodata v-if="nodata"></nodata>
		<loading v-if="loading"></loading>
		<view style="width:100%;height:100rpx"></view>
	</scroll-view>

	<dp-tabbar :opt="opt"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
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
			menuindex:-1,
			datalist: [],
			pagenum: 1,
			nodata: false,
			nomore: false,
			order: '',
			field: '',
			mid:0,
			pre_url: app.globalData.pre_url,
		};
	},
	onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.mid = this.opt.mid || 0;
		var title_nickname = this.opt.title_nickname || '';
		if(title_nickname && title_nickname != ''){
			uni.setNavigationBarTitle({
				title: title_nickname
			});
		}
		this.getdata();
	},
	onPullDownRefresh: function () {
		this.pagenum = 1;
		this.datalist = [];
		this.getdata();
	},
	onReachBottom: function () {
		if (!this.nodata && !this.nomore) {
			this.pagenum = this.pagenum + 1;
			this.getdata(true);
		}
	},
	methods: {
		getdata: function (loadmore) {
			if(!loadmore){
				this.pagenum = 1;
				this.datalist = [];
			}
			var that = this;
			var pagenum = that.pagenum;
			that.loading = true;
			that.nomore = false;
			that.nodata = false;
			var wherefield = {
				pagenum: pagenum,
				mid: that.mid,
				field: that.field,
				order: that.order
			};
			app.post('ApiMy/favoriteproduct', wherefield, function (res) {
				that.loading = false;
				uni.stopPullDownRefresh();
				var data = res.data;
				if (pagenum == 1) {
					that.datalist = data;
					if (data.length == 0) {
						that.nodata = true;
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
		// 改变排序规则
		changeOrder: function (e) {
			var t = e.currentTarget.dataset;
			this.field = t.field;
			this.order = t.order;
			this.pagenum = 1;
			this.datalist = [];
			this.nomore = false;
			this.getdata();
		},
		scrolltolower: function () {
			if (!this.nomore) {
				this.pagenum = this.pagenum + 1;
				this.getdata(true);
			}
		},
		favoritedel: function (e) {
			var that = this;
			var id = e.currentTarget.dataset.id;
			app.post('ApiMy/favoritedel', {id: id}, function (data) {
				app.success(data.msg);
				setTimeout(function () {
					that.pagenum = 1;
					that.datalist = [];
					that.getdata();
				}, 1000);
			});
		}
	}
};
</script>
<style>
page {height:100vh;background:#f5f5f5;}
.container{width: 100%;height:100%;max-width:640px;background-color: #f5f5f5;color: #939393;display: flex;flex-direction:column}

/* 排序栏 */
.sort-bar{width:100%;display:flex;align-items:center;background:#fff;padding:0 20rpx;border-bottom:1rpx solid #f0f0f0;}
.sort-item{flex:1;text-align:center;color:#323232;font-size:28rpx;font-weight:bold;position:relative;height:80rpx;line-height:80rpx;}
.sort-item .iconshangla{position:absolute;top:-4rpx;padding:0 6rpx;font-size:20rpx;color:#7D7D7D}
.sort-item .icondaoxu{position:absolute;top:8rpx;padding:0 6rpx;font-size:20rpx;color:#7D7D7D}

/* 列表 */
.list-box{flex:1;width:100%;overflow-y:scroll;}
.item{width:94%;margin:0 3%;padding:0 20rpx;background:#fff;margin-top:20rpx;border-radius:20rpx}
.product-item2{display:flex;padding:20rpx 0;border-bottom:1rpx solid #E6E6E6}
.product-item2 .product-pic{width:180rpx;height:180rpx;background:#ffffff;overflow:hidden}
.product-item2 .product-pic image{width:100%;height:100%;}
.product-item2 .product-info{flex:1;padding:5rpx 10rpx;}
.product-item2 .product-info .p1{word-break:break-all;text-overflow:ellipsis;overflow:hidden;display:block;height:80rpx;line-height:40rpx;font-size:30rpx;color:#111111}
.product-item2 .product-info .p2{font-size:32rpx;height:40rpx;line-height:40rpx;display:flex;}
.product-item2 .product-info .p2 .t2{margin-left:10rpx;font-size:26rpx;color:#888;text-decoration:line-through;}
.product-item2 .product-info .p3{font-size:24rpx;height:50rpx;line-height:50rpx;overflow:hidden;display:flex;align-items:center}
.product-item2 .product-info .p3-item{color:#aaa;font-size:24rpx;margin-right:20rpx}
.product-item2 .product-info .p3-item.stock-item{color:#999}
.foot{display:flex;align-items:center;width:100%;height:100rpx;line-height:100rpx;color:#999999;font-size:24rpx;}
.foot .btn{padding:2rpx 10rpx;height:50rpx;line-height:50rpx;color:#FF4C4C}
</style>
