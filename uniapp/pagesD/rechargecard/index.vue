<template>
<view class="container" >
	<block v-if="isload">
	<view   class="bg2">
		<view class="content">
			<view class="title"  style="background-color: #fff;">绑定储值卡</view>
			<block >
				
				<view class="inputdiv flex-y-center">
					<view class="label">卡号</view>
					<input id="dhcode" type="text" v-model="card_no"  placeholder-style="color:#757575;font-size:28rpx" placeholder="请输入您的卡号"/>		
				</view>
				<view class="inputdiv flex-y-center">
					<view class="label">卡密</view>
					<input id="dhcode" type="text" v-model="code" placeholder-style="color:#757575;font-size:28rpx" placeholder="请输入您的卡密"/>
				</view>
			</block>
			<button class="btn" @tap="toBind" :style="{background:t('color1')}">确定</button>
		</view>
		<view class="content" style="margin-top: 40rpx;">
			<dd-tab :itemdata="['绑卡记录','金额变动记录']" :itemst="['1','2']" :st="st" @changetab="changetab" ></dd-tab>
			<view class="scroll-wrapper">
			<scroll-view class="classify-box" scroll-y="true" scroll-with-animation :lower-threshold="50" @scrolltolower="loadmore" :show-scrollbar="false">			
				<block v-if="st ==1">
					<view class="givelist" >
						<view class="gitem flex-bt flex-y-center" v-for="(item, index) in datalist"  >
							<view style="padding: 0 10rpx;">
								<text >{{item.name}}（卡号：{{item.card_no}}）</text>
							</view>
							<view >
									<text class="red">￥{{item.money}}</text>
							</view>
						</view>
					</view>
				</block>
				<block v-else>
					<view v-for="(item, index) in datalist" :key="index" class="list">
						<view class="f1">
								<text class="t1" >{{item.name}}（卡号：{{item.card_no}}）</text>
								<text class="t3">变更后: ￥<text style="font-size: 28rpx;">{{item.after}}</text></text>
								<text class="t2">{{item.createtime}}</text>
								<text class="t2">{{item.remark}}</text>
						</view>
						<view class="f2">
								<text class="t1" v-if="item.money>0">+{{item.money}}</text>
								<text class="t2" v-else>{{item.money}}</text>
						</view>
					</view>
				</block>
				<nomore text="没有更多了" v-if="nomore"></nomore>
				<nodata text="暂无相关信息" v-if="nodata"></nodata>
			</scroll-view>
			</view>
		</view>
		<view style="width:100%;"></view>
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
		nomore: false,
		nodata: false,
		menuindex:-1,
		platform:app.globalData.platform,
		pre_url:app.globalData.pre_url,
		pagenum: 1,
		card_no:'',
		code:'',
		st:1,
		datalist:[]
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
		getdata: function (loadmore) {
				if(!loadmore){
					this.pagenum = 1;
					this.datalist = [];
				}
		  var that = this;
		  var st = that.st;
		  var pagenum = that.pagenum;
				that.loading = true;
				that.nodata = false;
		  that.nomore = false;
		  app.post('ApiMy/getRechargeCardList', {st: st,pagenum: pagenum}, function (res) {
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
		},
		changetab: function(st) {
			this.st = st;
			this.datalist = [];
			this.pagenum = 1;
			this.getdata()
		},
		loadmore: function() {
			if (this.nomore || this.loading) return;  // 避免重复加载
			this.pagenum++;
			this.getdata(true);
		},
		toBind(){
			var that = this;
			if(that.card_no ==''){
				app.error('请输入卡号');return;
			}
			if(that.code ==''){
				app.error('请输入卡密');return;
			}
			app.showLoading('提交中');
			app.post('ApiMy/bindRechargecard', {card_no:that.card_no,code:that.code}, function (res) {
					app.showLoading(false);
					if (res.status == 0) {
						app.alert(res.msg);
						return;
					}
					app.success(res.msg);
					that.card_no = '';
					that.code = '';
					that.st = 1;
					that.getdata();
			});
		}
	}
}
</script>
<style>
.container{display:flex;flex-direction:column}
.container .title{display:flex;justify-content:center;width:100%;color:#555;font-size:36rpx;text-align:center;height:100rpx;line-height:100rpx;font-weight: bold;letter-spacing: 8rpx;}
.container .content{
	background-color: #fff;width: 92%;border-radius: 20rpx;padding: 20rpx;overflow: hidden; margin-left: 4%;
}
.bg2{background-size: 100%;background-repeat: no-repeat;min-height: 100vh;}
.container .inputdiv{display:flex;width:93%;margin:0 auto;position:relative;border-radius:15rpx;padding:0 20rpx;margin-top: 20rpx;background: #eeeeee;}
.container .inputdiv input{width:100%;height:80rpx;line-height:80rpx;font-size:40rpx;padding: 0 10rpx;}
.container .inputdiv .label{width: 120rpx;}
.dh-btn{background: #eeeeee; width: 220rpx;height: 65rpx;border-radius: 50rpx; line-height: 65rpx;text-align: center;font-size: 28rpx;margin-bottom: 20rpx;}
.container .btn{ height: 100rpx;line-height: 100rpx;background: #FC4343;width:93%;margin:0 auto;border-radius:10rpx;margin-top:40rpx;color: #fff;font-size: 30rpx;}
/* 余额变动记录 */
.list{width:100%;background:#fff;margin:20rpx 0;padding:20rpx 20rpx;border-radius:8px;display:flex;align-items:center}
.list .f1{width:500rpx;display:flex;flex-direction:column}
.list .f1 .t1{color:#000000;font-size:32rpx;word-break:break-all;overflow:hidden;text-overflow:ellipsis;}
.list .f1 .t2{color:#666666;font-size:24rpx;margin-top:10rpx}
.list .f1 .t3{color:#666666;font-size:24rpx;margin-top:10rpx;display: flex;}
.list .f2{ flex:1;font-size:36rpx;text-align:right}
.list .f2 .t1{color:#03bc01}
.list .f2 .t2{color:#000000}
/* 绑卡记录 */
.givelist .gitem{line-height: 80rpx;margin: 10rpx 0;border-radius: 10rpx;}
.givelist .gitem .red{color: red; font-size: 36rpx;}
.givelist .radio{flex-shrink:0;width: 32rpx;height: 32rpx;background: #FFFFFF;border: 2rpx solid #BFBFBF;border-radius: 50%;margin-right:30rpx}
.givelist .radio .radio-img{width:100%;height:100%;display:block}
.scroll-wrapper{width: 100%;height:730rpx;overflow: hidden;border-top:1px solid #F5F6F8;padding-right: 40rpx;box-sizing: content-box}
.classify-box{padding: 0 0 20rpx 0;width: 100%;height:100%;margin-right: -40rpx}
.classify-box /deep/ ::-webkit-scrollbar {
  display: none;
  width: 0;
  height: 0;
}
</style>