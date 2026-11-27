<template>
<view class="container">
	<block v-if="isload">
		<view class="totalredpacket" :style="{background:'linear-gradient(270deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}">
      <view style="display: flex;justify-content: space-between;padding: 0 60rpx;margin-top: 20rpx;text-align: left;">
        <view style="width: 40%;">
          <view class="f1" >总{{t('工分')}}</view>
          <view class="f2" style="margin-top: 20rpx;">{{totalworkpoints2}}</view>
        </view>
        <view style="width: 40%;">
          <view class="f1" >总有效{{t('工分')}}</view>
          <view class="f2" style="margin-top: 20rpx;">{{totalworkpoints}}</view>
        </view>
      </view>
      <view style="display: flex;justify-content: space-between;padding: 0 60rpx;margin-top: 20rpx;">
        <view style="width: 40%;">
          <view class="f1" >上月有效{{t('工分')}}</view>
          <view class="f2" style="margin-top: 20rpx;">{{lastmonthworkpoints}}</view>
        </view>
        <view style="width: 40%;">
          <view class="f1" >当月有效{{t('工分')}}</view>
          <view class="f2" style="margin-top: 20rpx;">{{nowmonthworkpoints}}</view>
        </view>
      </view>
		</view>
		<view class="content" id="datalist">
			<block v-for="(item, index) in datalist" :key="index"> 
			<view class="item">
				<view class="f1">
						<view class="t1">{{item.title}}</view>
						<view class="t2" style="display: flex;justify-content:space-between;align-items: center;width: 100%;">
              <view v-if="item.status == 1" :style="'color:'+t('color')">
                有效{{t('工分')}}
              </view>
              <view v-if="item.status == 0">
                无效{{t('工分')}}
              </view>
              <view>{{item.createtime}}</view>
            </view>
				</view>
				<view class="f2">
					<text class="t1" :style="item.status == 1?'':'color:#666'">+{{item.workpoints}}</text>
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
      nodata: false,
      nomore: false,
			menuindex:-1,
			pre_url:app.globalData.pre_url,

      st: 0,
      datalist: [],
      pagenum: 1,
      totalworkpoints: 0,//总有效工分
      totalworkpoints2:0,//总工分：有效+无效
      nowmonthworkpoints: 0,//当月有效工分
      lastmonthworkpoints: 0,//上个月有效工分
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
      app.post('ApiMy/workpointslog', {st: st,pagenum: pagenum}, function (res) {
				that.loading = false;
        uni.setNavigationBarTitle({
        	title: '我的'+that.t('工分')
        });
        var data = res.data;
        if (pagenum == 1) {

					that.totalworkpoints = res.totalworkpoints;
          that.totalworkpoints2 = res.totalworkpoints2;
          that.nowmonthworkpoints = res.nowmonthworkpoints;
          that.lastmonthworkpoints = res.lastmonthworkpoints;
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
.totalredpacket .f1{color:rgba(255,255,255,0.8);font-size:24rpx;}
.totalredpacket .f2{color:#fff;font-size:58rpx;font-weight:bold; position: relative;}

.totalredpacket .item {min-width: 50%;color: #FFFFFF;padding: 0 10%;margin-top: 30rpx;}
.totalredpacket .item .label{font-size: 26rpx}
.totalredpacket .item .value{font-size: 44rpx;margin-top: 10rpx;font-weight: bold;}

.totalredpacket  .btn{height: 50rpx;text-align: center;border: 1px solid #e6e6e6;border-radius: 10rpx;color: #fff;font-size: 24rpx;font-weight: bold;display: inline-flex;align-items: center;justify-content: center;margin-left: 10rpx;padding: 0 10rpx;}

.content{ width:94%;margin:0 3%;}
.content .item{width:100%;margin:20rpx 0;background:#fff;border-radius:5px;padding:20rpx 20rpx;display:flex;align-items:center}
.content .item .f1{width: 85%;}
.content .item .f1 .t1{color:#000000;font-size:30rpx;word-break:break-all;overflow:hidden;text-overflow:ellipsis;display: flex;align-items: center;margin-bottom: 10rpx;}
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