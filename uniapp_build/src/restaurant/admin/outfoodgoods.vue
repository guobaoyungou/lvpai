<template>
<view class="container">
	<block v-if="isload">
		<view class="order-content">
			<view class="order-box" style="padding: 16rpx 20rpx 16rpx 20rpx; line-height: 60rpx;">
				<view style="font-size: 26rpx;">时间：{{dateFormat(order.createtime)}}</view>
				<view style="font-size: 26rpx;" >订单号：{{order.ordernum}}</view>
				<view style="font-size: 26rpx;" >取餐号：{{order.pickup_number}}</view>
			</view>
			<block v-for="(item2, idx) in datalist" :key="idx">
			<view class="order-box">
					<view class="content" style="border-bottom:none">
						<view  class="pic">
							<image :src="item2.pic" class="img" mode="widthFix"></image>
						</view>
						<view class="detail">
							<text class="t1">{{item2.name}}</text>
							<view v-if="(item2.ggtext && item2.ggtext.length)" class="flex-col">
								<block v-for="(item3,index) in item2.ggtext">
									<text class="t2">{{item3}}</text>
								</block>
							</view>
							<text class="t2" v-if="item2.ggname">{{item2.ggname}}{{item2.jltitle?item2.jltitle:''}}</text>
							<view class="t3">
								<!-- <text class="x1 flex1">￥{{item2.sell_price}}</text> -->
								<text class="x1 flex1" v-if="item2.jlprice">￥{{  parseFloat(parseFloat(item2.sell_price)+parseFloat(item2.jlprice)).toFixed(2) }}</text>
								<text class="x1 flex1" v-else>￥{{item2.sell_price}}</text>
								<text class="x2">×{{item2.num}}</text>
							</view>
							<text class="t2" v-if="item2.remark">备注：{{item2.remark}}</text>
						</view>
					</view>
					<view class="bottom flex-bt">
						<view>
								<text>共<text style="color: red;font-weight:  bold;">{{item2.need_out_num}}</text>个菜品，已出餐<text style="color: red;font-weight:  bold;">{{item2.to_out_num}}</text>个菜品</text>
						</view>
						<view>
								<text v-if="item2.to_out_num >= item2.need_out_num"  style="color: green;">已出餐完成</text>
								<text v-else style="color:red">制作中</text>
						</view>
					</view>
			</view>
			</block>
		</view>
		<nomore v-if="nomore"></nomore>
		<nodata v-if="nodata"></nodata>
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
		menuindex:-1,

		st: 'all',
		datalist: [],
		pagenum: 1,
		nomore: false,
		nodata:false,
		takeoutshow:false,
		orderid:0,
		order:[]
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		if(this.opt && this.opt.st){
			this.st = this.opt.st;
		}
		if(this.opt && this.opt.id){
			this.orderid = this.opt.id;
		}
		this.getdata();
  },
	onShow:function (opt) {
		this.getdata();
  },
	onPullDownRefresh: function () {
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
      var st = that.st;
			that.nodata = false;
			that.nomore = false;
			that.loading = true;
      app.post('ApiAdminRestaurantShopOrder/outfoodGoodslist', {pagenum: pagenum,orderid:that.orderid}, function (res) {
				that.loading = false;
        var data = res.datalist;
		that.order = res.order
        if (pagenum == 1) {
					that.datalist = data;
          if (data.length == 0) {
            that.nodata = true;
          }
					that.loaded();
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
		changetab: function (st) {
		  this.st = st;
		  uni.pageScrollTo({
		    scrollTop: 0,
		    duration: 0
		  });
		  this.getdata(false);
		},
  }
};
</script>
<style>
.container{ width:100%; }
.order-content{display:flex;flex-direction:column}
.order-box{ width: 94%;margin:0 3%;margin-top:20rpx;padding:6rpx 0; background: #fff;border-radius:8px}
.order-box .head{ display:flex;width: 94%;margin:0 3%;border-bottom: 1px #f4f4f4 solid; height:90rpx; line-height: 90rpx; overflow: hidden; color: #999;}
.order-box .head .f1{flex:1;display:flex;align-items:center;color:#222;font-weight:bold}
.order-box .head .f1 image{width:56rpx;height:56rpx;margin-right:20rpx;border-radius:50%}
.order-box .head .st0{ width: 140rpx; color: #ff8758; text-align: right; }
.order-box .head .st1{ width: 140rpx; color: #ffc702; text-align: right; }
.order-box .head .st2{ width: 140rpx; color: #ff4246; text-align: right; }
.order-box .head .st3{ width: 140rpx; color: #999; text-align: right; }
.order-box .head .st4{ width: 140rpx; color: #bbb; text-align: right; }

.order-box .content{display:flex;width: 100%; padding:16rpx 20rpx 16rpx 20rpx;border-bottom: 0 #f4f4f4 dashed;position:relative}
.order-box .content:last-child{ border-bottom: 0; }
.order-box .content .pic{ width: 120rpx; height: 120rpx;overflow: hidden;}
.order-box .content .pic .img{ width: 120rpx; }
.order-box .content .detail{display:flex;flex-direction:column;margin-left:20rpx;flex:1;margin-top:6rpx}
.order-box .content .detail .t1{font-size:28rpx;font-weight:bold;height:40rpx;line-height:40rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;overflow:hidden;}
.order-box .content .detail .t2{height: 36rpx;line-height: 36rpx;color: #999;overflow: hidden;font-size: 22rpx;}
.order-box .content .detail .t3{display:flex;height:40rpx;line-height:40rpx;color: #ff4246;}

.order-box .bottom{ width:100%; padding:20rpx; border-top: 0 #f4f4f4 solid; color: #555;}
.op{ display:flex;justify-content:flex-end;align-items:center;width:100%; padding:20rpx; border-top: 0 #f4f4f4 solid; color: #555; position: fixed; bottom: 0; left: 0; background-color: #fff;}

.btn1{margin-left:20rpx;width:200rpx;height:60rpx;line-height:60rpx;color:#fff;border-radius:44rpx;text-align:center;font-weight:bold}
.btn2{margin-left:20rpx;width:200rpx;height:60rpx;line-height:60rpx;color:#333;background:#fff;border:1px solid #cdcdcd;font-weight:bold;border-radius:44rpx;text-align:center}
</style>