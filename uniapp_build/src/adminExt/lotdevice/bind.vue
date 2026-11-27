<template>
<view class="container">
	<block v-if="isload">
		<view class="title">扫设备二维码或输入设备IMEI进行绑定</view>
		<view class="inputdiv">
			<input id="cardno" type="text" name="device_code" v-model="device_code" placeholder-style="color:#666;" placeholder="请输入设备IMEI"/>
			<view class="scanicon" @tap="saoyisao" >
				<image :src="pre_url+'/static/img/scan-icon2.png'"></image>
			</view>	
		</view>
		<view class="inputdiv">
			<input id="cardno" type="text"  v-model="mdmid" placeholder-style="color:#666;" :placeholder="huomacode ==''?'请输入需要关联的会员ID':'关联会员ID,不输入不绑定'"/>
			
		</view>
		<button class="btn" @tap="bindCode" :style="{backgroundColor:t('color1')}">确定绑定</button>
	</block>
	<loading v-if="loading"></loading>
</view>
</template>
<script>
	var app = getApp();
  var interval = null;
	export default {
		data() {
			return {
				opt: {},
				loading:false,
				isload: false,
				menuindex:-1,
				platform:app.globalData.platform,
				pre_url:app.globalData.pre_url,
				huomacode:'',//活码code，存在活码绑定设备，不存在就是绑定会员ID
				device_code:'',//设备码
				mdmid:''
			};
		},
		onLoad: function(opt) {
			var that = this;
			var opt  = app.getopts(opt);
			that.opt = opt;
			if(opt.huomacode){
				that.huomacode= opt.huomacode;
			}
			this.getdata();
		},
		onPullDownRefresh: function() {
		},
		methods: {
			getdata: function() {
				var that = this;
				var code = that.device_code;
				that.loading = true;
				app.get('ApiAdminIndex/lotDevieBind', {device_code:code}, function(res) {
					that.loading = false;
					that.isload = true;
				});
			},
			bindCode(){
				var that = this;
				
					if(that.device_code ==''){
						app.error('扫设备二维码或输入设备IMEI进行绑定');
						return;
					}
					
					if(that.huomacode =='' && that.mdmid ==''){
						app.error('请输入需要关联的会员ID');
						return;
					}
						that.loading = true;
				app.post('ApiAdminIndex/lotDevieBind', {huomacode:that.huomacode,device_code:that.device_code,mdmid:that.mdmid}, function(res) {
					that.loading = false;
					if(res.status ==0){
						app.error(res.msg);
						return;
					}
					app.alert(res.msg)
					if(res.tourl){
						setTimeout(function(){
							if(res.tourl){
								app.goto(res.tourl);
							}
						},1000)
					}else{
						that.device_code = '';
						that.mdmid = '';
					}
				});
			},
			saoyisao: function (d) {
				var that = this;
				if(app.globalData.platform == 'h5'){
					app.alert('请使用微信扫一扫功能扫码');return;
				}else if(app.globalData.platform == 'mp'){
					// #ifdef H5
					var jweixin = require('jweixin-module');
					jweixin.ready(function () {   //需在用户可能点击分享按钮前就先调用
						jweixin.scanQRCode({
							needResult: 1, // 默认为0，扫描结果由微信处理，1则直接返回扫描结果，
							scanType: ["qrCode","barCode"], // 可以指定扫二维码还是一维码，默认二者都有
							success: function (res) {
								var content = res.resultStr; // 当needResult 为 1 时，扫码返回的结果
								if(content.indexOf('?') === -1){
									var dhcode = content;
								}else{
									var contentArr = content.split('=');
									var dhcode = contentArr.pop();
								}
								
								if(dhcode.indexOf(',') !== -1){
									var contentArr = dhcode.split(',');
									dhcode = contentArr.pop();
								}
								that.device_code = dhcode;
								// that.bindCode();
							}
						});
					});
					// #endif
				}else{
					// #ifndef H5
					uni.scanCode({
						success: function (res) {
							console.log(res);
							var content = res.result;
							if(content.indexOf('?') === -1){
								var dhcode = content;
							}else{
								var contentArr = content.split('=');
								var dhcode = contentArr.pop();
							}
							if(dhcode.indexOf(',') !== -1){
								var contentArr = dhcode.split(',');
								dhcode = contentArr.pop();
							}
							console.log(dhcode);
							that.device_code = dhcode;
							// that.bindCode();
							//app.goto('prodh?dhcode='+params);
						}
					});
					// #endif
				}
			}
		}
	};
</script>
<style>
.container .title{display:flex;justify-content:center;width:100%;color:#555;font-size:32rpx;text-align:center;height:100rpx;line-height:100rpx;margin-top:60rpx}
.container .inputdiv{display:flex;width:90%;margin:0 auto;margin-top:40rpx;margin-bottom:40rpx;position:relative}
.container .inputdiv input{background:#fff;width:100%;height:120rpx;line-height:120rpx;padding:0 40rpx;font-size:40rpx;border:1px solid #f5f5f5;border-radius:20rpx}
.container .btn{ height: 88rpx;line-height: 88rpx;background: #FC4343;width:90%;margin:0 auto;border-radius:8rpx;margin-top:60rpx;color: #fff;font-size: 36rpx;}
.container .scanicon{width:44rpx;height:44rpx;position:absolute;top:50%;right:20rpx;z-index:9;transform: translateY(-50%);}
.container .scanicon image{width:100%;height:100%}
</style>
