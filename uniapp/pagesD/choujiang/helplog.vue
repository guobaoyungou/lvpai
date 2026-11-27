<template>
<view class="container">
	<block v-if="isload">
		<view class="recordList">
			<view v-for="(item, index) in datalist" :key="index" class="ListItem">
				<image class="firendAvatar" :src="item.headimg"></image>
				<view class="info">
					<text class="styleText">{{item.nickname}}</text>
					<text>于 {{dateFormat(item.createtime,'Y-m-d H:i')}} 助力 增加{{item.addnum}}次抽奖机会</text>
				</view>
			</view>
		</view>
		<nomore v-if="nomore"></nomore>
		<nodata v-if="nodata"></nodata>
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
			isload:true,
      pagenum: 1,
      nomore: false,
      nodata:false,

      hid:0,
      datalist: [],
      
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    this.hid = this.opt.hid || 0;
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata(true);
	},
  onReachBottom: function () {
    if (!this.nodata && !this.nomore) {
      this.pagenum = this.pagenum + 1;
      this.getdata(true);
    }
  },
  methods: {
    changetab: function (e) {
      var st = e.currentTarget.dataset.st;
      this.st = st;
      uni.pageScrollTo({
        scrollTop: 0,
        duration: 0
      });
      this.getdata();
    },
    getdata: function (loadmore) {
			if(!loadmore){
				this.pagenum = 1;
				this.datalist = [];
			}
      var that = this;
      var st = that.st;
      var pagenum = that.pagenum;
			that.loading = true;
			that.nomore = false;
			that.nodata = false;
      app.post('ApiChoujiang/helplog', {pagenum: pagenum,hid: that.hid}, function (res) {
				that.loading = false;
        var data = res.data;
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
    }
  }
};
</script>
<style>
page {background: #fff;}
.recordList .ListItem {  margin: 0 40rpx;  font-size:26rpx;  border-bottom: 1px solid #eee;  padding: 40rpx 0;display:flex;alitn-items:center}
.ListItem .firendAvatar {  float: left;  width:80rpx;  height:80rpx;  border-radius: 50%;  margin-right: 20rpx;}.ListItem .styleText {  color: #dbb243;  font-size:28rpx;
}
.ListItem .info{display:flex;flex-direction:column;}
</style>