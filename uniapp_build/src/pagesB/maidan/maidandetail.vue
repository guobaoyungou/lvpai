<template>
<view class="container">
	<block v-if="isload">
		<view class="orderinfo">
			<view class="item">
				<text class="t1">订单编号</text>
				<text class="t2">{{detail.ordernum}}</text>
			</view>
			<view class="item"  v-if="detail.paynum">
				<text class="t1">支付流水</text>
				<text class="t2">{{detail.paynum}}</text>
			</view>
			<view class="item" v-if="mendian">
				<text class="t1">付款门店</text>
				<text class="t2">{{mendian.name}}</text>
			</view>
			<view class="item">
				<text class="t1">付款金额</text>
				<text class="t2">￥{{detail.money}}</text>
			</view>
			<view class="item">
				<text class="t1">实付金额</text>
				<text class="t2" style="font-size:32rpx;color:#e94745">￥{{detail.paymoney}}</text>
			</view>
			<view class="item" v-if="detail.canrefund">
				<text class="t1">退款金额</text>
				<text class="t2" style="color: #ff9b00;">￥{{detail.refund_money}}</text>
			</view>
			<view class="item">
				<text class="t1">付款方式</text>
				<text class="t2">{{detail.paytype}}</text>
			</view>
			<view class="item">
				<text class="t1">状态</text>
				<text class="t2" v-if="detail.status==1" style="color:green">已付款</text>
				<text class="t2" v-else style="color:red">未付款</text>
			</view>
			<view class="item" v-if="detail.status>0 && detail.paytime">
				<text class="t1">付款时间</text>
				<text class="t2">{{detail.paytime}}</text>
			</view>
			<view class="item" v-if="detail.disprice>0">
				<text class="t1">{{t('会员')}}折扣</text>
				<text class="t2">-￥{{detail.disprice}}</text>
			</view>
			<view class="item" v-if="detail.scoredk>0">
				<text class="t1">{{t('积分')}}抵扣</text>
				<text class="t2">-￥{{detail.scoredk}}</text>
			</view>
			<view class="item" v-if="detail.couponrid">
				<text class="t1">{{t('优惠券')}}抵扣</text>
				<text class="t2">-￥{{detail.couponmoney}}</text>
			</view>
			<view class="item" v-if="couponrecord">
				<text class="t1">{{t('优惠券')}}名称</text>
				<text class="t2">{{couponrecord.couponname}}</text>
			</view>
      <view class="item" v-if="dec_money">
      	<text class="t1">{{t('余额')}}名称</text>
      	<text class="t2">{{dec_money}}</text>
      </view>
      <view class="item" v-if="detail.dedamount_dkmoney && detail.dedamount_dkmoney>0">
      	<text class="t1">抵扣金</text>
      	<text class="t2">-￥{{detail.dedamount_dkmoney}}</text>
      </view>
      <view class="item" v-if="detail.combine_money && detail.combine_money > 0">
      	<text class="t1">{{t('余额')}}已付</text>
      	<text class="t2 red">-¥{{detail.combine_money}}</text>
      </view>
      <view class="item" v-if="detail.shopscoredk_money && detail.shopscoredk_money > 0">
      	<text class="t1">{{t('产品积分')}}抵扣</text>
      	<text class="t2 red">-¥{{detail.shopscoredk_money}}</text>
      </view>
      <view class="item" v-if="detail.hongbaodk_money && detail.hongbaodk_money > 0">
      	<text class="t1">{{t('红包')}}抵扣</text>
      	<text class="t2 red">-¥{{detail.hongbaodk_money}}</text>
      </view>
      <view class="item" v-if="detail.paytypeid == 2 && detail.combine_wxpay && detail.combine_wxpay > 0">
      	<text class="t1">微信已付</text>
      	<text class="t2 red">-¥{{detail.combine_wxpay}}</text>
      </view>
      <view class="item" v-if="(detail.paytypeid == 3 || (detail.paytypeid>=302 && detail.paytypeid<=330)) && detail.combine_alipay && detail.combine_alipay > 0">
      	<text class="t1">支付宝已付</text>
      	<text class="t2 red">-¥{{detail.combine_alipay}}</text>
      </view>
			<view class="item">
				<text class="t1">订单备注</text>
				<text class="t2">{{detail.remark}}</text>
			</view>
		</view>

		<!-- 好运三连：选号信息 -->
		<view class="lucky-card" v-if="lucky_three && lucky_three.id">
			<view class="lucky-card-main">
				<view class="lucky-card-tag" :style="{background:'linear-gradient(135deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}">好运三连</view>
				<view class="flex1">
					<view class="lucky-card-t1" v-if="lucky_three.status == 0">获得 1 次选号机会</view>
					<view class="lucky-card-t1" v-else>我的号码：<text class="lucky-card-num" :style="{color:t('color1')}">{{lucky_three.number}}</text></view>
					<view class="lucky-card-t2" v-if="lucky_three.status == 1">开奖状态：{{lucky_three.lucky_state_text || ''}}</view>
					<view class="lucky-card-t2" v-else>选一组 3 位幸运号码，每期自动开奖</view>
				</view>
				<block v-if="lucky_three.lottery_status == 1">
					<view class="lucky-card-t2">{{lucky_three.audit_status_text || ''}}</view>
				</block>
				<view class="lucky-card-btn" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.9) 100%)'}" v-if="lucky_three.status == 0" @tap="goluckyPick" >去选号</view>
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
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,
			
      detail: {},
      couponrecord: {},
      mendian: {},
	  lucky_three: {},
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
		getdata: function (option) {
			var that = this;
			that.loading= true;
			app.get('ApiMaidan/maidandetail', {id: that.opt.id}, function (res) {
				that.loading= false;
				that.detail = res.detail;
				that.couponrecord = res.couponrecord;
				that.mendian = res.mendian;
				that.lucky_three = res.lucky_three;
				that.loaded();
			});
		},
		//好运三连：订单详情去选号
		goluckyPick: function (e) {
			var that = this;
			var rid = that.lucky_three.id;
			if(!rid){
				return;
			}
			uni.navigateTo({
				url: '/pagesC/luckythree/pick?rid=' + rid
			});
		},
  }
};
</script>
<style>
.orderinfo{ width:94%;margin:20rpx 3%;border-radius:5px;padding:20rpx 20rpx;padding: 14rpx 3%;background: #FFF;}
.orderinfo .item{display:flex;width:100%;padding:20rpx 0;border-bottom:1px dashed #ededed;}
.orderinfo .item:last-child{ border-bottom: 0;}
.orderinfo .item .t1{width:200rpx;}
.orderinfo .item .t2{flex:1;text-align:right}
.orderinfo .item .red{color:red}
/* 好运三连 */
.lucky-card{width:96%;margin:16rpx 2% 0;background:linear-gradient(135deg,#fff7ec 0%,#ffe9cc 100%);border-radius:12rpx;padding:20rpx 24rpx;box-sizing:border-box;}
.lucky-card-main{display:flex;align-items:center;}
.lucky-card-tag{height:44rpx;line-height:44rpx;padding:0 20rpx;border-radius:22rpx;color:#fff;font-size:22rpx;flex-shrink:0;margin-right:20rpx;}
.lucky-card-t1{font-size:28rpx;color:#333;font-weight:bold;}
.lucky-card-t2{font-size:22rpx;color:#a05a00;margin-top:6rpx;}
.lucky-card-num{font-size:34rpx;font-weight:bold;}
.lucky-card-btn{height:60rpx;line-height:60rpx;color:#fff;font-size:24rpx;border-radius:30rpx;padding:0 28rpx;flex-shrink:0;}
.lucky-pop{width:560rpx;background:#fff;border-radius:16rpx;overflow:hidden;text-align:center;}
.lucky-pop-top{padding:40rpx 30rpx 30rpx;color:#fff;}
.lucky-pop-top text{display:block;}
.lucky-pop-top .lucky-pop-h1{font-size:28rpx;opacity:0.9;}
.lucky-pop-top .lucky-pop-h2{font-size:34rpx;font-weight:bold;margin-top:10rpx;}
.lucky-pop-desc{padding:24rpx 40rpx;font-size:24rpx;color:#666;line-height:36rpx;}
.lucky-pop-btns{display:flex;justify-content:center;align-items:center;padding:0 30rpx 40rpx;}
.lucky-pop-btn{height:76rpx;line-height:76rpx;border-radius:38rpx;font-size:28rpx;text-align:center;padding:0 46rpx;color:#fff;flex-shrink:0;}
.lucky-pop-btn-ghost{margin-left:24rpx;color:#333;background:#f5f5f5;}
</style>