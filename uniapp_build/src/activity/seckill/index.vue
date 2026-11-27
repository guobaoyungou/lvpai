<template>
<view class="container">
	<block v-if="isload">
		<view class="navbg" :style="'background: linear-gradient(45deg,'+t('color1')+' 0%, rgba('+t('color1rgb')+',0.8) 100%);'"></view>
		<view class="nav">
            <view v-if="opt.withsearchbar" class="topsearch flex-y-center">
                <view class="f1 flex-y-center">
                    <image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
                    <input :value="keyword" placeholder="搜索感兴趣的商品" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
                </view>
            </view>
			<scroll-view scroll-x="true" :scroll-left="top_bar_scroll">
				<view class="f1">
					<block v-for="(item, index) in navlist" :key="index">
					<view :class="'item ' + (selected==index?'active':'')" @tap="changetab" :data-index="index">
							<view class="t3">{{item.seckill_date_m}}</view>
							<view class="t1">{{item.showtime}}</view>
							<view class="t2" v-if="item.active==-1">已结束</view>
							<view class="t2" v-if="item.active==0">已开抢</view>
							<view class="t2" v-if="item.active==1">抢购中</view>
							<view class="t2" v-if="item.active==2">即将开始</view>
					</view>
					</block>
				</view>
			</scroll-view>
		</view>
		<view class="content">
			<view v-for="(item, index) in datalist" :key="index" class="item">
				<image class="f1" mode="widthFix" :src="item.pic" @tap="goto" :data-url="'product?id=' + item.id"></image>
				<view class="f2">
					<text class="t1">{{item.name}}</text>
					<view class="t2" :style="{color:t('color1')}">
						<progress :percent="item.salepercent" backgroundColor="#FFD1C9" activeColor="#FF3143" border-radius="3" class="progress"></progress>
						<text class="x2">{{item.salepercent}}%</text>
					</view>
					<view class="t3">
						<text class="x1" :style="{color:t('color1')}">
							<block v-if="item.usd_sellprice>0">
								<text style="font-size:24rpx">$</text>{{item.usd_sellprice}}
								<text style="font-size: 26rpx;"><text style="font-size:24rpx">￥</text>{{item.sell_price}}</text>
							</block>
							<block v-else>
							<text style="font-size:24rpx">￥</text>{{item.sell_price}}
							</block>
						</text>
							
						<text class="x2">￥{{item.market_price}}</text>
						<button @tap="goto" :data-url="'product?id=' + item.id" class="x3" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}" v-if="item.starttime <nowtime && (item.seckill_time_length >0?item.seckill_time_length:seckill_duration*3600)+item.starttime*1 > nowtime">立即抢购</button>
						<button @tap="goto" :data-url="'product?id=' + item.id" class="x3 xx1" v-else-if="item.starttime*1+(item.seckill_time_length >0?item.seckill_time_length:seckill_duration*3600) < nowtime">去看看</button>
						<button @tap="goto" :data-url="'product?id=' + item.id" class="x3" v-else :style="{background:t('color2')}">抢先看看</button>
					</view>
					<!-- 张传军260901 秒杀预定 -->
					<view class="reserve-row" v-if="!isNull(item.show_reserve) && item.starttime*1 >= nowtime">
						<view v-if="item.can_reserve" class="reserve-btn" :style="{background:t('color1')}" @tap.stop="doReserve(item)">立即预定</view>
						<block v-else-if="item.reserved_status==0 || item.reserved_status==1">
							<view class="reserve-btn" :style="item.reserved_status==1?{background:'#9d9d9d'}:{background:t('color1')}" @tap.stop="openReserve(item)">{{item.reserved_status==1?'赠券已领取 · 查看':'已预定 · 去领赠券'}}</view>
							<view class="reserve-btn cancel" @tap.stop="cancelReserveItem(item)">取消预定</view>
						</block>
					</view>
				</view>
			</view>
			<view class="item" style="display:block" v-if="nodata"><nodata></nodata></view>
			<nomore v-if="nomore"></nomore>
		</view>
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
			</view>
		</view>
	</block>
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
        pre_url: app.globalData.pre_url,
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,
			
			bid:'',
      st: 'all',
      datalist: [],
      pagenum: 1,
      navlist: "",
      activetime: "",
      activeindex: "",
      selected: "",
      top_bar_scroll: "",
      seckill_duration: "",
      nowtime: "",
      nomore: false,
			nodata:false,
        keyword: '',
			//张传军260901 秒杀预定
			showReserveCoupon: false,
			activeReserve: { proid: 0, rid: 0, status: -1, coupons: [] },
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.st = this.opt.st;
		this.bid = this.opt.bid || '';
        this.keyword = this.opt.keyword || '';
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  onReachBottom: function () {
    if (!this.nodata && !this.nomore) {
      this.pagenum = this.pagenum + 1;
      this.getDataList(true);
    }
  },
  methods: {
		getdata: function () {
			var that = this;
			that.loading = true;
			app.post('ApiSeckill/index', {}, function (res) {
				that.loading = false;
				if (res.status == 0) {
					app.alert(res.msg);
				} else {
					that.navlist = res.navlist;
					that.activetime = res.activetime;
					that.activeindex = res.selected;
					that.selected = res.selected;
					that.top_bar_scroll = (res.selected - 2) * uni.getSystemInfoSync().windowWidth / 750 * 150;
					that.seckill_duration = res.seckill_duration;
					that.nowtime = res.nowtime;
					that.getDataList();
				}
				that.loaded();
			});
		},
    changetab: function (e) {
      var index = e.currentTarget.dataset.index;
      uni.pageScrollTo({
        scrollTop: 0,
        duration: 0
      });
      this.selected = index;
      this.getDataList();
    },
    searchConfirm(e) {
        this.keyword = e.detail.value;
        this.getDataList();
    },
    getDataList: function (loadmore) {
			if(!loadmore){
				this.pagenum = 1;
				this.datalist = [];
			}
      var that = this;
      var selected = that.selected;
      var navlist = that.navlist;
      var pagenum = that.pagenum;
			that.nomore = false;
			that.nodata = false;
      app.post('ApiSeckill/getprolist', {
          bid:that.bid,
          seckill_date: navlist[selected].seckill_date,
          seckill_time: navlist[selected].seckill_time,
          pagenum: pagenum,
          keyword: this.keyword
      }, function (res) {
        uni.stopPullDownRefresh();
        var data = res.data;
        if (pagenum == 1) {
          that.datalist = data;
          if (data.length == 0) {
            that.nodata = true;
          }
        }else{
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
		//张传军260901 秒杀预定
		doReserve: function (item) {
			var that = this;
			that.loading = true;
			app.post('ApiSeckill/reserve', { proid: item.id }, function (res) {
				that.loading = false;
				if (res && res.status == 1) {
					var coupons = (res.data && res.data.coupons) ? res.data.coupons : [];
					if (!coupons.length) app.success('预定成功');
					that.activeReserve = { proid: item.id, rid: (res.data && res.data.rid) ? res.data.rid : 0, status: 0, coupons: coupons };
					that.showReserveCoupon = coupons.length > 0;
					that.getDataList();
				} else {
					app.alert(res && res.msg ? res.msg : '预定失败');
				}
			});
		},
		claimCoupon: function (cp) {
			var that = this;
			app.post('ApiSeckill/claim', { rid: that.activeReserve.rid, couponid: cp.id }, function (res) {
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
		closeReserve: function () {
			this.showReserveCoupon = false;
		},
		//已预定：打开领券弹窗（可再次查看/补领赠券）
		openReserve: function (item) {
			var that = this;
			app.post('ApiSeckill/reserveDetail', { proid: item.id }, function (res) {
				if (res && res.status == 1) {
					that.activeReserve = { proid: item.id, rid: res.data.reserve_id, status: res.data.status, coupons: res.data.coupons || [] };
					that.showReserveCoupon = true;
				} else {
					app.alert(res && res.msg ? res.msg : '获取失败');
				}
			});
		},
		//取消预定：退回已领取的赠券，取消后可再次预定
		cancelReserveItem: function (item) {
			var that = this;
			uni.showModal({
				title: '取消预定',
				content: '取消后将退回已领取的赠送优惠券，是否取消？',
				success: function (r) {
					if (r.confirm) {
						app.post('ApiSeckill/cancelReserve', { rid: item.reserve_id }, function (res) {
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
		}
  }
};
</script>
<style>
.container{width:100%;overflow:hidden}
.navbg{width: 100%;position:absolute;height:360rpx;}
/* .navbg:after {background: linear-gradient(90deg,rgba(253, 74, 70, 1) 0%,rgba(253, 74, 70, 0.8) 100%);content: '';width: 160%;height:300rpx;position: absolute;left: -30%;top:0;border-radius: 0 0 50% 50%;z-index:1} */
.nav {width: 100%;position:relative;z-index:2;height: 124px;}
.nav>scroll-view {padding-top:15rpx;padding-bottom:15rpx;height: 94px;}
.nav .f1 {flex-grow: 0;flex-shrink: 0;display:flex;align-items:center;color:#fff;position:relative;z-index:2}
.nav .f1 .item{flex-grow: 0;flex-shrink: 0;width:150rpx;text-align:center;padding:16rpx 0;opacity: 0.6;}
.nav .f1 .item .t1 {font-size:34rpx;font-weight:bold}
.nav .f1 .item .t2 {font-size:24rpx}
.nav .f1 .item .t3 {font-size:30rpx}
.nav .f1 .item.active {position: relative;color:#fff;opacity:1}
.nav .topsearch{width:94%;margin:10rpx 3%;}
.nav .topsearch .f1{height:60rpx;border-radius:30rpx;border:0;background-color:#fff;flex:1}
.nav .topsearch .f1 .img{width:24rpx;height:24rpx;margin-left:10px}
.nav .topsearch .f1 input{height:100%;flex:1;padding:0 20rpx;font-size:28rpx;color:#333;}

.content{width:94%;margin-left:3%;position:relative;z-index:3}
.data-empty{background:#fff;border-radius:16rpx}
.content .item{width:100%;display:flex;padding: 20rpx;background:#fff;border-radius:16rpx;margin-bottom:20rpx}
.item .f1{width:200rpx;height:200rpx;margin-right:20rpx;}
.item .f2{position: relative; padding-right: 20rpx;flex:1;display:flex;flex-direction:column}
.item .f2 .t1{font-size:28rpx;font-weight:bold;color: #222;margin-top: 2px;height:80rpx;overflow:hidden}
.item .f2 .t2{width:100%;margin-top:12rpx;display:flex;align-items:center}
.item .f2 .t2 .x2{padding-left:16rpx;font-size:24rpx;font-weight:bold}
.item .f2 .t3{width:100%;margin-top:20rpx;display:flex;align-items:flex-end}
.item .f2 .t3 .x1{font-size:32rpx;font-weight:bold}
.item .f2 .t3 .x2{color:#999999;font-size:24rpx;text-decoration:line-through;padding-left:8rpx}
.item .f2 .t3 .x3{position:absolute;bottom:0;right:0;border: 0;color: #fff;font-size:28rpx;padding:0 28rpx;height:54rpx;line-height:50rpx;border-radius:54rpx;margin:0}
.item .f2 .t3 .x3.xx1{background:#888}

.progress{width:240rpx;font-size:24rpx}
.nomore-footer-tips{background:#fff!important}
/* 秒杀预定（张传军260901） */
.reserve-row{margin-top:16rpx;display:flex;align-items:center;flex-wrap:wrap;min-height:52rpx;}
.reserve-row .reserve-btn{color:#fff;font-size:26rpx;padding:8rpx 30rpx;border-radius:40rpx;line-height:1.2;margin-right:14rpx;}
.reserve-row .reserve-btn.cancel{background:#fff;color:#e93b3d;border:1px solid #e93b3d;margin-right:0;}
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