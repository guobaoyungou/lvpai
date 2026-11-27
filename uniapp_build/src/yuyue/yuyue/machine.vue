<template>
<view class="container">
	<block v-if="isload">
		<view class="topsearch flex-y-center">
			<view class="f1 flex-y-center">
				<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
				<input :value="keyword" placeholder="输入编号搜索" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
			</view>
		</view>
		<view class="content" id="datalist">
			<block v-for="(item, index) in datalist" :key="index"> 
				<view class="item" @tap="goto" :data-url="item.status == 1 ? '/yuyue/yuyue/orderdetail?id=' + item.orderid : '/yuyue/yuyue/prolist'">
					<view class="f1">
							<text class="t1">设备编号：{{item.number}}</text>
							<text class="t2" v-if="item.status==1">订单编号：{{item.ordernum}}</text>
							<text class="t2">添加时间：{{item.createtime}}</text>
					</view>
					<view class="f2">
						<text class="t2" v-if="item.status==0">未安装</text>
						<text class="t1" v-if="item.status==1">已安装</text>
					</view>
				</view>
			</block>
		</view>
	</block>

  <view class="fab-btn" @tap="goto" :data-url="'addmachine'" :style="{background:t('color1')}">
    <text class="fab-icon">+</text>
    <text class="fab-text">添加编号</text>
  </view>
	<nodata v-if="nodata"></nodata>
	<nomore v-if="nomore"></nomore>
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
      datalist: [],
      pagenum: 1,
			nodata:false,
      nomore: false,
			keyword:'',
			pre_url:app.globalData.pre_url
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
	onNavigationBarSearchInputConfirmed:function(e){
		this.searchConfirm({detail:{value:e.text}});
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
			this.nodata = false;
			this.nomore = false;
			this.loading = true;
      app.post('ApiYuyue/getMachineList', {pagenum: pagenum,keyword:that.keyword}, function (res) {
				that.loading = false;
        var data = res.data;
        if (pagenum == 1) {
					that.datalist = data;
          if (data.length == 0) {
            that.nodata = true;
          }
					that.canrefund = res.canrefund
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
		searchConfirm:function(e){
			this.keyword = e.detail.value;
      this.getdata(false);
		}
  }
};
</script>
<style>
.topsearch{width:94%;margin:10rpx 3%;}
.topsearch .f1{height:60rpx;border-radius:30rpx;border:0;background-color:#fff;flex:1}
.topsearch .f1 .img{width:24rpx;height:24rpx;margin-left:10px}
.topsearch .f1 input{height:100%;flex:1;padding:0 20rpx;font-size:28rpx;color:#333;}
.content{ width:94%;margin:0 3%;}
.content .item{width:100%;margin:20rpx 0;background:#fff;border-radius:5px;padding:20rpx 20rpx;display:flex;align-items:center}
.content .item:last-child{border:0}
.content .item .f1{flex:1;display:flex;flex-direction:column}
.content .item .f1 .t1{color:#000000;height:50rpx;line-height:50rpx;word-break:break-all;overflow:hidden;text-overflow:ellipsis;}
.content .item .f1 .t2{color:#666666;height:50rpx;line-height:50rpx;word-break:break-all;overflow:hidden;text-overflow:ellipsis;}
.content .item .f1 .t3{color:#666666}
.content .item .f2{text-align:right}
.content .item .f2 .t1{color:#03bc01}
.content .item .f2 .t2{color:#666666}

/* 悬浮按钮样式 */
.fab-btn {position: fixed;bottom: 120rpx;right: 40rpx;width: 120rpx;height: 120rpx;border-radius: 50%;box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.3);display: flex;flex-direction: column;align-items: center;justify-content: center;color: #fff;z-index: 99;transition: transform 0.2s;}
.fab-btn:active {transform: scale(0.92);}
.fab-icon {font-weight: bold; line-height: 1.2;font-size: 36rpx;}
.fab-text {font-size: 24rpx; margin-top: -4rpx;}
</style>