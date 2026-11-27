<template>
<view class="container">
	<block v-if="isload">
		<view class="totalredpacket" :style="{background:'linear-gradient(270deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}">
			<view class="f1">
				累计领取红包金额
			</view>
			<view class="f2">
        <text style="font-size: 30rpx;">￥</text>
        <text>{{totalredpacket}}</text>
      </view> 
		</view>
		<view class="content" id="datalist">
			<block v-for="(item, index) in datalist" :key="index"> 
			<view class="item">
				<view class="f1">
						<view v-if="item.money>0" class="t1">
              现金：+{{item.money}}
              <view v-if="item.moneystatus==0" class="moneystatus" style="mcolor:red">打款中</view>
              <view v-if="item.moneystatus==1" class="moneystatus" style="color:green">已发放</view>
              <block v-if="item.moneystatus==4">
              	<view class="btn1" :style="{background:t('color1')}" @click="confirm_shoukuan(item.confirm_id)" v-if="item.wx_state=='WAIT_USER_CONFIRM' || item.wx_state=='TRANSFERING'">确认收款</view>
              	<view class="moneystatus" v-else-if="item.wx_state=='FAIL'" style="color: red;">转账失败</view>
              	<view class="moneystatus" v-else style="color: red;">处理中</view>
              </block>
            </view>
            <view v-if="item.score>0" class="t1">
              {{t('积分')}}：+{{item.score}}
              <view v-if="item.scorestatus==0" class="moneystatus" style="color:red">发放失败</view>
              <view v-if="item.scorestatus==1" class="moneystatus" style="color:green">已发放</view>
            </view>
						<view class="t2">{{item.createtime}}</view>
				</view>
				<view class="f2">
          红包：
					<block v-if="item.redpacket>0">
						<text class="t1">+{{item.redpacket}}</text>
					</block>
					<block v-else>
						<text class="t2">{{item.redpacket}}</text>
					</block>
				</view>
			</view>
		</block>
		<nodata v-if="nodata"></nodata>
		</view>
		<nomore v-if="nomore"></nomore>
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
			pre_url:app.globalData.pre_url,
      st: 0,
      datalist: [],
      pagenum: 1,
      totalredpacket: 0,
      nodata: false,
      nomore: false,
			set:{}
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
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
      app.post('ApiYxRedPacket/redpacketlog', {st: st,pagenum: pagenum}, function (res) {
				that.loading = false;
        var data = res.data;
        if (pagenum == 1) {

					that.totalredpacket = res.totalredpacket;
					that.datalist = data;
					that.set = res.set;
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
    changetab: function (e) {
      var st = e.currentTarget.dataset.st;
      this.st = st;
      uni.pageScrollTo({
        scrollTop: 0,
        duration: 0
      });
      this.getdata();
    },
    async confirm_shoukuan(id){
    	var that = this;
    	var a = await that.shoukuan(id,'member_red_packet_withdrawlog','');
    	console.log(a);
    	that.getdata();
    }
  }
};
</script>
<style>
.totalredpacket{width:94%;margin:20rpx 3%;border-radius: 12rpx 12rpx;position:relative;display:flex;flex-direction:column;padding:70rpx 0}
.totalredpacket .f1{margin:0 0 0 60rpx;color:rgba(255,255,255,0.8);font-size:24rpx;}
.totalredpacket .f2{margin:20rpx 0 0 60rpx;color:#fff;font-size:64rpx;font-weight:bold; position: relative;}

.totalredpacket .item {min-width: 50%;color: #FFFFFF;padding: 0 10%;margin-top: 30rpx;}
.totalredpacket .item .label{font-size: 26rpx}
.totalredpacket .item .value{font-size: 44rpx;margin-top: 10rpx;font-weight: bold;}

.totalredpacket  .btn{height: 50rpx;text-align: center;border: 1px solid #e6e6e6;border-radius: 10rpx;color: #fff;font-size: 24rpx;font-weight: bold;display: inline-flex;align-items: center;justify-content: center;margin-left: 10rpx;padding: 0 10rpx;}

.content{ width:94%;margin:0 3%;}
.content .item{width:100%;margin:20rpx 0;background:#fff;border-radius:5px;padding:20rpx 20rpx;display:flex;align-items:center}
.content .item .f1{flex:1;display:flex;flex-direction:column}
.content .item .f1 .t1{color:#000000;font-size:30rpx;word-break:break-all;overflow:hidden;text-overflow:ellipsis;display: flex;align-items: center;}
.content .item .f1 .t2{color:#666666}
.content .item .f1 .t3{color:#666666}
.content .item .f2{ flex:1;font-size:36rpx;text-align:right}
.content .item .f2 .t1{color:#03bc01}
.content .item .f2 .t2{color:#000000}
.content .item .f3{ flex:1;font-size:32rpx;text-align:right}
.content .item .f3 .t1{color:#03bc01}
.content .item .f3 .t2{color:#000000}
.score{color:#fff;font-size:64rpx;font-weight:bold;}
.btn1{height:50rpx;line-height:50rpx;color:#fff;border-radius:3px;text-align:center;padding: 0 15rpx;float: right;font-size: 25rpx;margin-left: 10rpx}
.moneystatus{margin-left: 10rpx;font-size:24rpx}
</style>