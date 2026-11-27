<template>
<view class="container">
	<block v-if="isload">
		<!-- #ifndef H5 || APP-PLUS -->
		<view class="topsearch flex-y-center">
			<view class="f1 flex-y-center">
				<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
				<input :value="keyword" placeholder="输入关键字搜索" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
			</view>
		</view>
		<!--  #endif -->
		<view class="content" id="datalist">
			<block v-for="(item, index) in datalist" :key="index"> 
			<view class="item" @tap="goto" :data-url="'maidandetail?id=' + item.id">
				<view class="f1">
						<text class="t1">{{item.paytime}}</text>
						<text class="t2">订单编号：{{item.ordernum}}</text>
						<text class="t2">支付方式：{{item.paytype}}</text>
						<text class="t2" v-if="canrefund && item.refund_money>0">退款金额：￥{{item.refund_money}}</text>
						<text class="t2" v-if="item.mendian_name && item.mdid > 0">所属门店：{{item.mendian_name}}</text>
				</view>
				<view class="f2">
					<text class="t1">-￥{{item.money}}</text>
				</view>
				<!-- 好运三连：待选号提醒 -->
				<view class="lucky-tagbar" v-if="item.lucky_three && item.lucky_three.status == 0" @tap.stop="goluckyPick" :data-id="item.lucky_three.id">
					<view class="lucky-tagbar-in">
						<view class="lucky-bar-tag" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}">好运三连</view>
						<text class="flex1 lucky-tagtxt">获得 1 次选号机会，点此立即选号</text>
						<text class="lucky-goto" :style="{color:t('color1')}">去选号 ›</text>
					</view>
				</view>
			</view>
			</block>
		</view>
	</block>
	<nodata v-if="nodata"></nodata>
	<nomore v-if="nomore"></nomore>
	<loading v-if="loading"></loading>
	<!-- 好运三连：选号提醒弹窗 -->
	<uni-popup ref="popupLucky" type="center" :maskClick="false">
		<view class="lucky-pop">
			<view class="lucky-pop-top" :style="'background:linear-gradient(135deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.85) 100%)'">
				<text class="lucky-pop-h1">恭喜获得</text>
				<text class="lucky-pop-h2">1 次好运三连选号机会</text>
			</view>
			<view class="lucky-pop-desc">选一组 3 位幸运号码，每日自动开奖，幸运好礼等你来拿</view>
			<view class="lucky-pop-btns">
				<view class="lucky-pop-btn" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.9) 100%)',color:'#fff'}" @tap="goluckyNow">立即选号</view>
				<view class="lucky-pop-btn lucky-pop-btn-ghost" @tap="goluckyLater">稍后再选</view>
			</view>
		</view>
	</uni-popup>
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

      st: 0,
      datalist: [],
      pagenum: 1,
			nodata:false,
      nomore: false,
			keyword:'',
			canrefund:false,
			pre_url:app.globalData.pre_url,
			lucky_three_id:0,//好运三连：本次待选号提醒的记录id
			id:0,
			tmplids:[]
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.id = opt.id;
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
      app.post('ApiMaidan/maidanlog', {st: st,pagenum: pagenum,keyword:that.keyword,id:that.id}, function (res) {
				that.loading = false;
        var data = res.data;
        if (pagenum == 1) {
					that.datalist = data; 
          if (data.length == 0) {
            that.nodata = true;
          }
					that.canrefund = res.canrefund
					that.loaded();
          if(res.isLuckyThree){
          	that.checkLuckyThree();
          }
          that.tmplids = res.tmplids;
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
    //好运三连：有本次待选号记录时提醒一次（同一条只提醒一次）
    checkLuckyThree: function () {
      var that = this;
      var rid = 0;
      for (var i = 0; i < that.datalist.length; i++) {
        if (that.datalist[i].lucky_three && that.datalist[i].lucky_three.status == 0) {
          rid = that.datalist[i].lucky_three.id;
          break;
        }
      }
      if (!rid) return;
      that.lucky_three_id = rid;
      if (uni.getStorageSync('lucky_three_prompt_' + rid)) return;
      uni.setStorageSync('lucky_three_prompt_' + rid, 1);
      that.$refs.popupLucky.open();
    },
    //好运三连：立即选号
    goluckyNow: function () {
      var rid = this.lucky_three_id;
      if (!rid) return;
      this.lucky_three_id = 0;
      this.$refs.popupLucky.close();
      uni.navigateTo({
        url: '/pagesC/luckythree/pick?rid=' + rid
      });
    },
    //好运三连：稍后再选
    goluckyLater: function () {
      var that = this;
      this.lucky_three_id = 0;
			that.$refs.popupLucky.close();
      that.subscribeMessage(function () {
      setTimeout(function () {
          uni.navigateTo({
						url: '/pagesC/luckythree/myrecord'
					});
        }, 300);
			})
    },
    //好运三连：买单记录角标去选号
    goluckyPick: function (e) {
      var rid = e.currentTarget.dataset.id;
      if (!rid) {
        return;
      }
      uni.navigateTo({
        url: '/pagesC/luckythree/pick?rid=' + rid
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
.content .item{width:100%;margin:20rpx 0;background:#fff;border-radius:5px;padding:20rpx 20rpx;display:flex;align-items:center;flex-wrap:wrap}
.content .item:last-child{border:0}
.content .item .f1{flex:1;display:flex;flex-direction:column}
.content .item .f1 .t1{color:#000000;font-size:32rpx;height:50rpx;line-height:50rpx;word-break:break-all;overflow:hidden;text-overflow:ellipsis;}
.content .item .f1 .t2{color:#666666}
.content .item .f1 .t3{color:#666666}
.content .item .f2{ font-size:36rpx;text-align:right}
.content .item .f2 .t1{color:#03bc01}
.content .item .f2 .t2{color:#000000}
.content .item .f3{ flex:1;font-size:32rpx;text-align:right}
.content .item .f3 .t1{color:#03bc01}
.content .item .f3 .t2{color:#000000}
.lucky-tagbar{width:100%;padding:14rpx 0 0;margin-top:14rpx;border-top:1px #f4f4f4 solid;}
.lucky-tagbar-in{display:flex;align-items:center;}
.lucky-bar-tag{height:40rpx;line-height:40rpx;padding:0 18rpx;border-radius:20rpx;color:#fff;font-size:22rpx;flex-shrink:0;}
.lucky-tagtxt{font-size:24rpx;color:#a05a00;margin-left:16rpx;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;}
.lucky-goto{font-size:24rpx;flex-shrink:0;}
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