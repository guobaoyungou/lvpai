<template>
<view class="container">
	<block v-if="isload">
		<view class="swiper-container" >
			<swiper class="swiper" :indicator-dots="true" :autoplay="true" :interval="500000" @change="swiperChange">
				<block v-for="(item, index) in data.pics" :key="index">
					<swiper-item class="swiper-item">
						<view class="swiper-item-view"><image class="img" :src="item" mode="widthFix"/></view>
					</swiper-item>
				</block>
			</swiper>
		</view>
		<view class="content"v-if="data.sy_num > 0">
			<view class="label" style="margin-bottom: 20rpx;">剩余：<text style="font-size: 32rpx;">{{data.sy_num}}</text><text style="font-size: 24rpx;">次</text></view>
			<view class="start_btn" :style="{background:t('color1')}" style="margin-bottom: 20rpx;" @tap="openDevice" >启动</view>
		
		</view>
		<view class="content">
			<view class="flex-bt flex-y-center">
				<view class="label">选择套餐</view>
					<view class="tips-box">运行时间{{data.runtime}}分钟</view>
			</view>
			
			<view class="list flex-wrap flex-bt">
				<block  v-for="(item,index) in packagelist">
					<view class="item" @click="changePackage" :data-key="index"  :style="packagekey == index ? 'color:' + t('color1') +';background:rgba('+t('color1rgb')+',0.1);font-weight:bold':''" >{{item.price}}元享{{item.num}}次 </view>
				</block>
			</view>
		</view>
		<view style="height: 240rpx;"></view>
		<view class="footer notabbarbot " v-if="totalprice > 0">
			<view class="desc" >
				<checkbox-group @change="isagreeChange" style="display: inline-block;">
				    <checkbox style="transform: scale(0.6)"  value="1" :checked="isagree"  />
					我已阅读并同意
				    <text style="color: #3388FF" @tap="showdescClick">《服务协议》</text>
				</checkbox-group>
			</view>
			<view class=" flex-y-center" >
				<view class="text1 flex1">总计：
					<text style="font-weight:bold;font-size:36rpx">￥{{totalprice}}</text>
				</view>
				<button class="op" @tap="toCreateorder" :style="{background:'linear-gradient(-90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}">提交订单</button>
			</view>
		</view>
	</block>
	<view v-if="showxieyi" class="xieyibox">
		<view class="xieyibox-content">
			<view style="overflow:scroll;height:100%;">
				<parse :content="xieyi_content" @navigate="navigate"></parse>
			</view>
			<view style="position:absolute;z-index:9999;bottom:10px;left:0;right:0;margin:0 auto;text-align:center; width: 50%;height: 60rpx; line-height: 60rpx; color: #fff; border-radius: 8rpx;" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}"  @tap="hidedescClick">已阅读并同意</view>
		</view>
	</view>
	<loading v-if="loading"></loading>
</view>
</template>
<script>
var app = getApp();
var interval = null;
export default {
	data() {
		return {
			pre_url: app.globalData.pre_url,
			opt:{},
			loading:false,
			isload: false,
			data:[],
			lot_device:[],
			current:0,//轮播图
			code: '',
			sysset:[],
			packagelist:[],//套餐列表
			packagekey:'-1',//选中套餐key
			packagedata:[],//当前选中的套餐，不选中就是空使用分类的价格
			xieyi_content:'',
			showxieyi:false,
			isagree:false,
			totalprice:0,
			channel:''//通道 
		};
	},
	onLoad: function(opt) {
		var that = this;
		// 关键修改1：解析扫码跳转的scene参数，兼容两种传参方式
		if(opt.code){
			that.code = opt.code;
		}
		var options = app.getopts(opt) || opt;
		console.log(options,'optionsoptions');
		that.opt = opt;
		let url = '';//url 在登录回跳的时候又encode了一遍，使用两边解析
		// #ifdef MP-WEIXIN
		 if (options.q) {
			 url = decodeURIComponent(decodeURIComponent(options.q) )
			   console.log(url,'url')
		 }
		// #endif
		// #ifdef MP-ALIPAY
		if (options.qrCode) {
			url = decodeURIComponent(decodeURIComponent(options.qrCode))
			console.log(url,'url')
		}
		// #endif
		var outparams = {};
		if(url){
			var query = url.split('?')[1];
			var vars = query.split("&");
			for (var i = 0; i < vars.length; i++) {
				var pair = vars[i].split("=");
				console.log(pair,'pair');
				if(pair[1] !=''){
					outparams[pair[0]] = pair[1];
				}
			}
		}
		console.log(outparams,'outparams');
		if(outparams){
			if(outparams.code !=''){
				that.code = outparams.code
			}
			if(outparams.channel !=''){
				that.channel = outparams.channel
			}
		}
		if(opt.code && opt.code !=''){
			that.code = opt.code;
		}
		if(opt.channel && opt.channel !=''){
			that.channel = opt.channel;
		}
		// 校验code是否存在
		if (!that.code) {
			console.log('未获取到code，参数：', options);
			app.alert('请扫描设备二维码');
			return;
		}
		that.getdata();
	},
	onPullDownRefresh: function() {},
	methods: {
		getdata: function() {
			var that = this;
			var code = that.code;
			var channel = that.channel;
			app.showLoading('加载中');
			app.post('ApiLotDevice/index', {
				code: code,
				channel:channel
			}, function(res) {
				app.showLoading(false);
				if (res.status == 0) {
					app.alert(res.msg);
					return;
				}
				that.data = res.data;
				that.lot_device = res.lot_device;
				that.packagelist = that.data.packagelist;
				that.sysset = res.sysset;
				that.totalprice = that.data.price;
				that.xieyi_content = that.sysset.xieyi;
				//默认选中
				that.packagekey = 0;
				if( that.packagelist.length > 0){
					that.packagedata = that.packagelist[that.packagekey];
					that.totalprice =  parseFloat( that.packagedata.price).toFixed(2);
				}
			
				
				that.loaded();
			});
		},
		
		swiperChange: function (e) {
		
			var that = this;
		
			that.current = e.detail.current
		
		},
		changePackage(e){
			var that = this;
			var key = e.currentTarget.dataset.key
			console.log(key);
			var packagedata =that.packagelist[key];
			that.packagedata = packagedata;
			that.totalprice =  parseFloat( packagedata.price).toFixed(2);
			that.packagekey = key;
		},
		showdescClick: function () {
			this.xieyi_content = this.sysset.xieyi;
		  this.showxieyi = true;
		},
		hidedescClick:function(){
			this.showxieyi = false;
			this.isagree = 1;	
		},
		isagreeChange: function (e) {
			console.log('isagreeChange',e);
		  var val = e.detail.value;
		
		  if (val.length > 0) {
		    this.isagree = true;
		  } else {
		    this.isagree = false;
		  }
		},
		toCreateorder(){
			var that  =this;
			if(!that.isagree){
				that.showxieyi = 1;
				return;
			}
			that.loading = true;
			
			app.post('ApiLotDevice/createorder', {package_id: that.packagedata.id,id:that.lot_device.id,cid:that.data.id,channel:that.channel}, function (res) {
				that.loading = false;
				if (res.status == 0) {
					app.alert(res.msg);
					return;
				} 
				 app.goto('/pages/pay/pay?id=' + res.payorderid);
				    
			});
		},
		openDevice(){
			var that  =this;
			if(that.loading === true){
				return;
			}
			that.loading = true;
			app.post('ApiLotDevice/openDevice', {id:that.lot_device.id,channel:that.channel}, function (res) {
				if (res.status == 0) {
					that.loading = false;
					app.alert(res.msg);
					return;
				} 
				app.success(res.msg);
				that.selectOpenRes(res.log_id)
			});
		},
		//轮询查询状态
		selectOpenRes(log_id){
			const that = this;
			let retryCount = 0;
			const maxRetries = 5;
			const interval = 3000;
		
			const poll = () => {
				app.post('ApiLotDevice/getStartLogStatus', { log_id: log_id }, function(res) {
					if (res.status === 0) {
						app.alert('查询失败：' + res.msg);
						return;
					}
					const status = res.data.status;
					if (status === 1) {
						app.success('设备启动成功！');
						that.loading = false; // 结束 loading
						setTimeout(function(){
							that.getdata(); // 刷新设备信息
						},2000)
						
						return;
					} else if (status === 2) {
						app.alert('设备启动失败');
					} else if (status === 0 && retryCount < maxRetries) {
						retryCount++;
						setTimeout(poll, interval);
						return;
					} else {
						app.alert('设备无响应，请稍后重试');
					}
					that.loading = false; // 结束 loading
				});
			};
		
			that.loading = true; // 轮询期间保持 loading
			poll();
		}
		
	}
};
</script>
<style>
.swiper-container{position:relative;border-radius: 20rpx;overflow: hidden;width: 90%;margin: 0 auto;}
.swiper {width: 100%;overflow: hidden;height: 450rpx;}
.swiper-item-view{width: 100%;height: 750rpx;}
.swiper .img {width: 100%;height: 750rpx;overflow: hidden;}
.imageCount {width:100rpx;height:50rpx;background-color: rgba(0, 0, 0, 0.3);border-radius:40rpx;line-height:50rpx;color:#fff;text-align:center;font-size:26rpx;position:absolute;right:13px;bottom:20rpx;}

.content{
	background-color: #fff;
	width: 90%;margin: 0 auto;
	margin-top: 20rpx;
	border-radius: 20rpx;
	padding: 20rpx;
}
.content .price{font-size: 32rpx ;color: red;padding: 10rpx;}
.content .label{font-size: 28rpx;padding: 10rpx;font-weight: 700;}
.content .list{flex-wrap: wrap;justify-content: space-between;}
.content .list .item{
	padding: 0 10rpx;
	height: 85rpx;
	line-height: 85rpx;
	text-align: center;
	border-radius: 10rpx;
	margin:20rpx;
	background: #F4F4F4;
	width: 42%;
}
.footer {width: 94%;background: #fff;margin-top: 5px;position: fixed;left: 0px;bottom: 0px;padding: 0 3%;z-index: 8;box-sizing:content-box}
.footer .text1 {height:80rpx;line-height:80rpx;color: #2a2a2a;font-size: 30rpx;}
.footer .text1  text{color: #e94745;font-size: 32rpx;}
.footer .op{width: 200rpx;height:80rpx;line-height:80rpx;color: #fff;text-align: center;font-size: 30rpx;border-radius:44rpx}
.footer .desc{margin-top: 20rpx;}

.xieyibox{width:100%;height:100%;position:fixed;top:0;left:0;z-index:99;background:rgba(0,0,0,0.7)}
.xieyibox-content{width:90%;margin:0 auto;height:80%;margin-top:20%;background:#fff;color:#333;padding:5px 10px 50px 10px;position:relative;border-radius:2px}

.start_btn{width: 300rpx;height:90rpx;line-height:90rpx;color: #fff;text-align: center;font-size: 30rpx;border-radius:20rpx;margin: 0 auto;}
.tips-box {
    /* margin: 0 3%; */
    /* padding: 20rpx 0; */
    /* border-top: 1px solid #F0F0F0; */
	/* margin-top: 20rpx; */
	color: #616161;
}
</style>