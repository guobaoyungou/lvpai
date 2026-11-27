<template>
	<view v-if="isload">
		<view class="content-text">京东灵工入驻</view>
		<view class="qrcode-view">
			<view class="qrcode-img-box" @tap="previewQrcode">
				<image :src="qrcode" mode="widthFix" class="qrcode-img"></image>
			</view>
			<view class="qrcode-tips">{{tips}}</view>
			<view class="qrcode-down" @tap="downloadQrcode">
				<image :src="pre_url+'/static/img/ic_download.png'" class="down-icon" v-if="false"></image>
				<text>下载二维码</text>
			</view>
		</view>
		<view class="url-view" v-if="url">
			<view class="url-title">入驻链接</view>
			<view class="url-box">
				<view class="url-text">{{url}}</view>
				<view class="url-copy" @tap="copyUrl">复制</view>
			</view>
		</view>
	</view>
</template>

<script>
	var app = getApp();
	export default {
		data(){
			return{
				loading:false,
				isload: false,
				qrcode:'',
				url:'',
				pre_url:app.globalData.pre_url,
				tips:''
			}
		},
		onLoad: function (opt) {
			this.getdata();
		},
		onPullDownRefresh: function () {
			this.getdata();
		},
		methods:{
			getdata: function () {
				var that = this;
				that.loading = true;
				app.get('ApiMy/jinglingurl', {}, function (res) {
					that.loading = false;
					if(res.status == 1){
						that.qrcode = res.qrcode;
						that.url = res.url;
						that.tips = res.tips || '长按或点击二维码识别入驻';
						that.isload = true;
					} else {
						if (res.msg) {
							app.alert(res.msg, function() {
								if (res.url) app.goto(res.url);
							});
						} else if (res.url) {
							app.goto(res.url);
						} else {
							app.alert('您无查看权限');
						}
					}
				});
			},
			previewQrcode(){
				if(this.qrcode){
					uni.previewImage({
						urls: [this.qrcode],
						current: this.qrcode
					});
				}
			},
			downloadQrcode(){
				var that = this;
				if(!that.qrcode){
					app.error('暂无二维码');
					return;
				}
				uni.showLoading({title:'下载中...'});
				uni.downloadFile({
					url: that.qrcode,
					success: function(res){
						uni.hideLoading();
						if(res.statusCode === 200){
							uni.saveImageToPhotosAlbum({
								filePath: res.tempFilePath,
								success: function(){
									app.success('二维码已保存到相册');
								},
								fail: function(err){
									if(err.errMsg.indexOf('auth deny') > -1 || err.errMsg.indexOf('authorize') > -1){
										uni.showModal({
											title: '提示',
											content: '需要授权保存图片到相册',
											success: function(m){
												if(m.confirm){
													uni.openSetting();
												}
											}
										});
									}else{
										app.error('保存失败，请长按二维码保存');
									}
								}
							});
						}else{
							app.error('下载失败，请长按二维码保存');
						}
					},
					fail: function(){
						uni.hideLoading();
						app.error('下载失败，请长按二维码保存');
					}
				});
			},
			copyUrl(){
				if(this.url){
					uni.setClipboardData({
						data: this.url,
						success: function(){
							app.success('链接已复制');
						},
						fail: function(){
							app.error('复制失败');
						}
					});
				}
			}
		}
	}
</script>

<style>
	page{background: #f5f5f5;}
	.content-text{width:94%;margin: 0 auto;padding: 30rpx 10rpx 20rpx;font-size: 28rpx;color: #333;font-weight: bold;text-align: center;}
	.qrcode-view{width:94%;margin: 20rpx auto;background:#fff;border-radius:10rpx;padding: 40rpx 20rpx;display: flex;flex-direction: column;align-items: center;}
	.qrcode-img-box{width: 400rpx;height: 400rpx;display: flex;align-items: center;justify-content: center;background: #fafafa;border-radius: 10rpx;overflow: hidden;}
	.qrcode-img{width: 360rpx;height: 360rpx;}
	.qrcode-tips{font-size: 24rpx;color: #999;margin-top: 20rpx;}
	.qrcode-down{display: flex;align-items: center;justify-content: center;margin-top: 30rpx;padding: 16rpx 40rpx;border: 1px solid #a9000e;border-radius: 40rpx;color: #a9000e;font-size: 26rpx;}
	.qrcode-down .down-icon{width: 32rpx;height: 32rpx;margin-right: 10rpx;}
	.url-view{width:94%;margin: 20rpx auto;background:#fff;border-radius:10rpx;padding: 30rpx 20rpx;}
	.url-title{font-size: 28rpx;color: #333;font-weight: bold;margin-bottom: 20rpx;}
	.url-box{display: flex;align-items: center;background:#f8f8f8;border-radius:10rpx;padding: 16rpx 20rpx;}
	.url-text{flex:1;font-size: 24rpx;color: #666;word-break: break-all;line-height: 1.5;}
	.url-copy{flex-shrink:0;margin-left: 20rpx;padding: 10rpx 24rpx;background: #a9000e;color: #fff;border-radius: 30rpx;font-size: 24rpx;}
</style>
