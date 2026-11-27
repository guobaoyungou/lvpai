<template>
	<view class="container">
		<block v-if="isload">
			<dd-tab :itemdata="['当前记录','历史记录']" :itemst="['0','1']" :st="st" :isfixed="false" @changetab="changetab"></dd-tab>
			<view class="transfer-list">
				<block v-for="(item, idx) in datalist" :key="idx">
					<view class="transfer-card">
						<view class="card-header">
							<text class="time">{{ item.createtime }}</text>
							<text class="target">{{ item.direction === 'out' ? '转给：' : '转自：' }}{{ item.nickname }}</text>
						</view>
						<view class="product-list">
							<block v-for="(pro, pidx) in item.product" :key="pidx">
								<view class="product-item" :style="(pidx >= 2 && !item.showAll) ? 'display:none;' : ''">
									<view>
										<image :src="pro.pic" mode='aspectFill'></image>
									</view>
									<view class="detail">
										<view class="t1" :title="pro.name">{{ pro.name }}</view>
										<view class="t3">
											<text class="x1 flex1">{{ pro.ggname }} </text>
											<text class="x2"> × {{ pro.num }}</text>
										</view>
									</view>
								</view>
							</block>
							<!-- 展开/收起按钮（仅当商品数量 > 2 时显示） -->
							<view v-if="item.product.length > 2" class="toggle-btn" @tap="toggleProductShow(idx)">
								{{ item.showAll ? '收起' : '查看更多' }}
							</view>
						</view>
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
				opt: {},
				pagenum: 1,
				nodata: false,
				nomore: false,
				loading: false,
				isload: false,
				pre_url: app.globalData.pre_url,
				st: '0',// '0' 当前记录，'1' 历史记录
				datalist: []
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
			// Tab 切换
			changetab: function(e) {
				this.st = e;
				this.pagenum = 1;
				this.datalist = [];
				this.nodata = false;
				this.nomore = false;
				this.getdata();
			},
			// 获取数据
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
				app.post('ApiCloudWarehouse/transferlog', { st: that.st, pagenum: pagenum }, function(res) {
					that.loading = false;
					var data = res.datalist;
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
							var newdata = that.datalist.concat(data);
							that.datalist = newdata;
						}
					}
				});
			},
			// 切换商品列表展开/收起
			toggleProductShow: function(index) {
				this.$set(this.datalist[index], 'showAll', !this.datalist[index].showAll);
			}
		}
	};
</script>

<style>
	.container{background-color:#f8f8f8}
	.transfer-list{padding:20rpx 30rpx}
	.transfer-card{background:#fff;border-radius:16rpx;margin-bottom:20rpx;padding:24rpx;box-shadow:0 2rpx 8rpx rgba(0,0,0,0.03)}
	.card-header{display:flex;justify-content:space-between;padding-bottom:20rpx;border-bottom:1px solid #f0f0f0;margin-bottom:20rpx}
	.time{font-size:26rpx;color:#999}
	.target{font-size:28rpx;color:#333;font-weight:500}
	.product-list{width:100%}
	.product-item{display: flex;width: 100%;padding: 16rpx 0px;border-bottom: 1px #f4f4f4 dashed;position: relative;align-items: center;}
	.product-item:last-child{border-bottom:none}
	.product-name{font-size:28rpx;color:#333;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:400rpx}
	.product-spec{font-size:26rpx;flex-shrink:0;margin-left:20rpx}
	.toggle-btn{text-align:center;color:#999;font-size:26rpx;padding-top:10rpx;cursor:pointer;-webkit-tap-highlight-color: transparent;}
	.toggle-btn:active { background-color: transparent;}
	.product-list .product-item image{ width: 140rpx; height: 140rpx;}
	.product-list .product-item .detail{display:flex;flex-direction:column;margin-left:14rpx;flex:1;height: 140rpx;}
	.product-list .product-item .detail .t1{font-size:26rpx;line-height:36rpx;margin-bottom:10rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;word-break: break-all;}
	.product-list .product-item .detail .t2{height: 44rpx;line-height: 44rpx;color: #999;overflow: hidden;font-size: 24rpx;}
	.product-list .product-item .detail .t3{display:flex;height:40rpx;line-height:40rpx;color: #999;}
	.product-list .product-item .detail .x1{flex:1}
	.product-list .product-item .detail .x2{width:110rpx;font-size:32rpx;text-align:right;margin-right:8rpx}
</style>