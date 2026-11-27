<template>
<view class="container">
	<scroll-view scroll-y="true" style="height:100%;" @scrolltolower="scrolltolower">
		<view class="s-item" v-for="(item, index) in datalist" :key="index" @tap="goto" :data-id="item.id">
			<image class="pic" :src="item.pic" mode="aspectFill"></image>
			<view class="info">
				<view class="name">{{item.name}}</view>
				<view class="price-row">
					<view class="price">￥{{item.sell_price}}</view>
					<view class="oldprice" v-if="item.market_price > item.sell_price">￥{{item.market_price}}</view>
					<view class="sales">已售{{item.sales}}</view>
				</view>
				<view class="time-row" :class="item.seckill_status == 2 ? 'ended' : ''">
					<block v-if="item.seckill_status == 0">
						<text class="t-label">距开始</text>
						<text class="t-num">{{countdownText(item.starttime - now, 1)}}</text>
					</block>
					<block v-else-if="item.seckill_status == 1">
						<text class="t-label">距结束</text>
						<text class="t-num">{{countdownText(item.endtime - now, 1)}}</text>
					</block>
					<block v-else>
						<text class="t-label">已结束</text>
					</block>
				</view>
				<view class="reserve-line" v-if="!isNull(item.show_reserve) && item.seckill_status==0">
					<view v-if="item.can_reserve" class="rp-pill" :style="{background:'#e93b3d'}" @tap.stop="reserveItem(item, index)">立即预定</view>
					<block v-else-if="item.reserved_status==0 || item.reserved_status==1">
						<view class="rp-pill" :style="item.reserved_status==1?{background:'#9d9d9d'}:{background:'#e93b3d'}" @tap.stop="openReserve(item)">{{item.reserved_status==1?'赠券已领取 · 查看':'已预定 · 去领赠券'}}</view>
						<view class="rp-pill cancel" @tap.stop="cancelReserveItem(item)">取消预定</view>
					</block>
				</view>
			</view>
			<view class="state-badge" v-if="item.seckill_status == 0">未开始</view>
			<view class="state-badge running" v-if="item.seckill_status == 1">进行中</view>
			<view class="state-badge ended" v-if="item.seckill_status == 2">已结束</view>
		</view>
		<view class="nomore" v-if="nomore">没有更多了</view>
		<view class="nodata" v-if="nodata">暂无秒杀商品</view>
	</scroll-view>
	<!-- 预定成功赠券弹窗（张传军260901） -->
	<view v-if="showReserveCoupon" class="reserve-mask" @tap="closeReserve">
		<view class="reserve-pop" @tap.stop>
			<view class="rp-title">预定成功<text class="rp-close" @tap="closeReserve">×</text></view>
			<view class="rp-tip">点击右侧"领取"可将对应赠券发放到您的账户</view>
			<view class="cpcard" v-for="(c,i) in activeReserve.coupons" :key="i">
				<view class="cpleft" :style="{color:t('color1')}">
					<text class="cpnum">{{c.type==1?c.money:(c.type==10?(c.discount/10):(c.type==3?c.limit_count:''))}}</text>
					<text class="cpdesc">{{c.type==1?'代金券(元)':(c.type==10?'折扣券(折)':(c.type==3?'计次券(次)':''))}}</text>
				</view>
				<view class="cpright">
					<text class="cpname">{{c.name}}</text>
					<text class="cprule">{{c.minprice>0?('满'+c.minprice+'元可用'):'无门槛'}}</text>
				</view>
				<view class="cpaction">
					<view v-if="c.claimed==1" class="cpbtn done">已领取</view>
					<view v-else class="cpbtn" :style="{background:t('color1')}" @tap.stop="claimCoupon(c)">领取</view>
				</view>
			</view>
			<!-- <view class="cancel-row" v-if="activeReserve.status==0 || activeReserve.status==1" @tap.stop="doCancelReserve">取消预定（已领取的赠券将退回）</view> -->
		</view>
	</view>
</view>
</template>

<script>
var app = getApp();
export default {
	data() {
		return {
			datalist: [],
			pagenum: 1,
			nodata: false,
			nomore: false,
			loading: false,
			now: Date.parse(new Date()) / 1000,
			anchorServer: 0,
			anchorClient: 0,
			timer: null,
			showReserveCoupon: false,
			refreshing: false,
			watchdog: null,
			statusMap: {},
			activeReserve: { proid: 0, rid: 0, status: -1, coupons: [] },
			bid:'',
		};
	},
	onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.bid = this.opt.bid || '';
		this.getlist();
		var that = this;
		this.timer = setInterval(function () {
			//时间基准：服务器时间锚点 + 本地流逝时长（只依赖时间差，不受设备时间偏差与定时器节流影响）
			if (that.anchorServer) {
				that.now = Math.floor(that.anchorServer + (Date.parse(new Date()) / 1000 - that.anchorClient));
			} else {
				that.now = Math.floor(Date.parse(new Date()) / 1000);
			}
			//倒计时驱动状态自动更新：未开始0 → 进行中1 → 已结束2
			//仅在自身状态发生跃迁时刷新（不拿服务端返回值反复比对，避免刷新与重算互相打架）
			var changed = false;
			that.datalist.forEach(function (it) {
				var status = that.calcStatus(it);
				var last = that.statusMap[it.id];
				if (last === undefined || last === null) {
					that.statusMap[it.id] = status;
				} else if (last !== status) {
					that.statusMap[it.id] = status;
					changed = true;
				}
				if (it.seckill_status != status) {
					it.seckill_status = status;
				}
			});
			//状态跃迁（开售/结束）时静默刷新一次，同步预定等标记
			if (changed && !that.refreshing) {
				that.refreshing = true;
				that.pagenum = 1;
				that.getlist(true);
				//看门狗：请求异常未回调时放开标记，避免后续跃迁不再同步
				if (that.watchdog) clearTimeout(that.watchdog);
				that.watchdog = setTimeout(function () {
					that.refreshing = false;
					that.watchdog = null;
				}, 5000);
			}
		}, 1000);
	},
	onUnload: function () {
		if (this.timer) {
			clearInterval(this.timer);
			this.timer = null;
		}
		if (this.watchdog) {
			clearTimeout(this.watchdog);
			this.watchdog = null;
		}
	},
	onPullDownRefresh: function () {
		this.pagenum = 1;
		this.datalist = [];
		this.getlist();
	},
	methods: {
		getlist: function (silent) {
			var that = this;
			var page = that.pagenum;
			that.loading = !silent;
			app.get('ApiSeckill/customList', { pagenum: page,bid:that.bid, }, function (res) {
				that.loading = false;
				that.refreshing = false;
				if (that.watchdog) {
					clearTimeout(that.watchdog);
					that.watchdog = null;
				}
				uni.stopPullDownRefresh();
				//返回异常时保留原列表，避免静默刷新把列表清空
				if (!res || res.status != 1) {
					return;
				}
				//以服务器时间为基准继续本地计时
				if (res.nowtime) {
					that.anchorServer = res.nowtime * 1;
					that.anchorClient = Date.parse(new Date()) / 1000;
					that.now = that.anchorServer;
				}
				var data = res.data ? res.data : [];
				if (page == 1) {
					that.datalist = data;
					that.nodata = data.length == 0;
				} else {
					if (data.length == 0) {
						that.nomore = true;
					} else {
						that.datalist = that.datalist.concat(data);
					}
				}
				//已跃迁过的状态不回退（服务端时间与本地计时存在秒级差时不至于闪烁）
				that.datalist.forEach(function (it) {
					var last = that.statusMap[it.id];
					if (last !== undefined && last !== null && last > it.seckill_status) {
						it.seckill_status = last;
					}
				});
			});
		},
		//状态口径与后端 customList 一致：endtime 由后端下发（自定义时间型=自定义结束时间，整点型=开始时间+场次时长）
		calcStatus: function (item) {
			var endtime = item.endtime ? item.endtime * 1 : item.custom_endtime * 1;
			if (endtime && this.now >= endtime) {
				return 2;
			}
			if (this.now < item.starttime * 1) {
				return 0;
			}
			return 1;
		},
		scrolltolower: function () {
			if (!this.nodata && !this.nomore && !this.loading) {
				this.pagenum = this.pagenum + 1;
				this.getlist();
			}
		},
		countdownText: function (sec, isDown) {
			if (!sec || sec <= 0) return isDown ? '已结束' : '';
			var d = Math.floor(sec / 86400);
			var h = Math.floor((sec % 86400) / 3600);
			var m = Math.floor((sec % 3600) / 60);
			var s = sec % 60;
			var hh = h < 10 ? '0' + h : '' + h;
			var mm = m < 10 ? '0' + m : '' + m;
			var ss = s < 10 ? '0' + s : '' + s;
			if (d > 0) {
				return d + '天' + hh + ':' + mm + ':' + ss;
			}
			return hh + ':' + mm + ':' + ss;
		},
		goto: function (e) {
			var id = e.currentTarget.dataset.id;
			uni.navigateTo({ url: '/activity/seckill/product?id=' + id });
		},
		//张传军260901 秒杀预定
		reserveItem: function (item, index) {
			var that = this;
			that.loading = true;
			app.post('ApiSeckill/reserve', { proid: item.id }, function (res) {
				that.loading = false;
				if (res && res.status == 1) {
					var coupons = (res.data && res.data.coupons) ? res.data.coupons : [];
					if (!coupons.length) {
						app.success('预定成功');
					}
					that.activeReserve = { proid: item.id, rid: (res.data && res.data.rid) ? res.data.rid : 0, status: 0, coupons: coupons };
					that.showReserveCoupon = coupons.length > 0;
					//刷新列表项状态
					that.getlist();
				} else {
					app.alert(res && res.msg ? res.msg : '预定失败');
				}
			});
		},
		openReserve: function (item) {
			var that = this;
			that.loading = true;
			app.post('ApiSeckill/reserveDetail', { proid: item.id }, function (res) {
				that.loading = false;
				if (res && res.status == 1) {
					that.activeReserve = { proid: item.id, rid: res.data.reserve_id, status: res.data.status, coupons: res.data.coupons || [] };
					that.showReserveCoupon = true;
				} else {
					app.alert(res && res.msg ? res.msg : '获取失败');
				}
			});
		},
		claimCoupon: function (cp) {
			var that = this;
			that.loading = true;
			app.post('ApiSeckill/claim', { rid: that.activeReserve.rid, couponid: cp.id }, function (res) {
				that.loading = false;
				if (res && res.status == 1) {
					if (res.data && res.data.finished) {
						that.activeReserve.status = 1;
						that.datalist.forEach(function (it) {
							if (it.id == that.activeReserve.proid) it.reserved_status = 1;
						});
					}
					that.activeReserve.coupons.forEach(function (c) {
						if (c.id == cp.id) c.claimed = 1;
					});
					app.success(res.msg);
				} else {
					app.alert(res && res.msg ? res.msg : '领取失败');
				}
			});
		},
		cancelReserveItem: function (item) {
			var that = this;
			uni.showModal({
				title: '取消预定',
				content: '取消后将退回已领取的赠送优惠券，是否取消？',
				success: function (r) {
					if (r.confirm) {
						that.loading = true;
						app.post('ApiSeckill/cancelReserve', { rid: item.reserve_id }, function (res) {
							that.loading = false;
							if (res && res.status == 1) {
								that.datalist.forEach(function (it) {
									if (it.id == item.id) {
										it.can_reserve = true;
										it.reserved_status = -1;
									}
								});
								app.success(res.msg);
							} else {
								app.alert(res && res.msg ? res.msg : '取消失败');
							}
						});
					}
				}
			});
		},
		closeReserve: function () {
			this.showReserveCoupon = false;
		}
	}
};
</script>
<style>
page {height:100%;}
.container{width:100%;height:100%;max-width:640px;margin:0 auto;background:#f6f6f6;display:flex;flex-direction:column;}
.page-tip{background:#fff3d6;color:#b8790c;font-size:24rpx;padding:14rpx 24rpx;}
.s-item{position:relative;display:flex;background:#fff;margin:20rpx;border-radius:14rpx;padding:20rpx;}
.s-item .pic{width:180rpx;height:180rpx;border-radius:10rpx;flex-shrink:0;}
.s-item .info{flex:1;margin-left:16rpx;overflow:hidden;display:flex;flex-direction:column;}
.s-item .name{font-size:28rpx;color:#222;font-weight:bold;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;overflow:hidden;}
.s-item .price-row{display:flex;align-items:baseline;margin-top:12rpx;}
.s-item .price{color:#e93b3d;font-size:34rpx;font-weight:bold;}
.s-item .oldprice{color:#bbb;font-size:24rpx;text-decoration:line-through;margin-left:12rpx;}
.s-item .sales{margin-left:auto;color:#999;font-size:22rpx;}
.s-item .time-row{margin-top:auto;background:#ffecec;border-radius:8rpx;padding:8rpx 14rpx;color:#e93b3d;font-size:24rpx;}
.s-item .time-row .t-num{font-weight:bold;margin-left:6rpx;font-family:monospace;}
.s-item .time-row.ended{background:#f0f0f0;color:#999;}
.state-badge{position:absolute;top:0;right:0;background:#ff8f1f;color:#fff;font-size:20rpx;padding:4rpx 14rpx;border-radius:0 14rpx 0 14rpx;}
.state-badge.running{background:#e93b3d;}
.state-badge.ended{background:#aaa;}
.nomore{text-align:center;color:#ccc;font-size:24rpx;padding:30rpx 0;}
.nodata{text-align:center;color:#ccc;font-size:26rpx;padding:120rpx 0;}
/* 秒杀预定（张传军260901）：与详情页一致按钮形态 */
.reserve-line{margin-top:16rpx;display:flex;align-items:center;flex-wrap:wrap;}
.reserve-line .rp-pill{color:#fff;font-size:26rpx;padding:12rpx 30rpx;border-radius:40rpx;line-height:1.2;margin-right:14rpx;}
.reserve-line .rp-pill.cancel{background:#fff;color:#e93b3d;border:1px solid #e93b3d;margin-right:0;}
.cancel-row{text-align:center;color:#e93b3d;font-size:24rpx;padding:16rpx 0 4rpx;text-decoration:underline;}
.reserve-mask{position:fixed;left:0;right:0;top:0;bottom:0;background:rgba(0,0,0,0.5);z-index:99;display:flex;align-items:center;justify-content:center;}
.reserve-pop{width:600rpx;background:#fff;border-radius:20rpx;padding:30rpx;}
.rp-title{font-size:32rpx;font-weight:bold;text-align:center;position:relative;}
.rp-close{position:absolute;right:0;top:0;color:#999;font-size:40rpx;line-height:1;}
.rp-tip{color:#999;font-size:24rpx;margin:20rpx 0;}
/* 券卡样式参考 components/couponlist/couponlist.vue */
.cpcard{display:flex;flex-direction:row;align-items:center;background:#ffffff;border-radius:16rpx;padding:24rpx;margin-bottom:20rpx;border:1px solid #f2f2f2;}
.cpcard .cpleft{width:150rpx;display:flex;flex-direction:column;align-items:center;justify-content:center;flex-shrink:0;}
.cpcard .cpnum{font-size:52rpx;font-weight:bold;line-height:1.1;}
.cpcard .cpdesc{font-size:22rpx;margin-top:4rpx;}
.cpcard .cpright{margin-left:24rpx;flex:1;display:flex;flex-direction:column;overflow:hidden;}
.cpcard .cpright .cpname{font-size:30rpx;color:#000;}
.cpcard .cpright .cprule{margin-top:10rpx;font-size:24rpx;color:rgba(58,68,99,0.5);}
.cpcard .cpaction{margin-left:16rpx;flex-shrink:0;}
.cpcard .cpaction .cpbtn{color:#fff;font-size:26rpx;padding:12rpx 26rpx;border-radius:40rpx;line-height:1.2;}
.cpcard .cpaction .cpbtn.done{background:#9d9d9d;}
</style>
