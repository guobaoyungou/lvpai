<template>
<view class="dp-cover">
	<button @click="goto" :data-url="params.hrefurl" :open-type="params.hrefurl=='contact::'?'contact':(params.hrefurl=='share::'?'share':'')" class="dp-cover-cover" :style="{
		zIndex:10,
		top:posTop+'vh',
		left:posLeft+'vw',
		color:params.color,
		background:params.background,
		width:(params.width*2.2)+'rpx',
		height:(params.height*2.2)+'rpx',
		margin:(params.margin_y*2.2)+'rpx '+(params.margin_x*2.2)+'rpx',
		padding:(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx',
		fontSize:(params.fontsize*2.2)+'rpx',
		border:(params.border*2.2)+'rpx solid '+params.bordercolor,
		borderRadius:(params.radius*2.2)+'rpx'
	}" show-message-card="true">
		<text v-if="params.style==1" style="padding:0 4rpx">{{params.text}}</text>
		<image v-if="params.style==2" :src="params.pic" :style="{width:(params.picwidth*2.2)+'rpx',height:(params.picheight*2.2)+'rpx'}"/>
	</button>
</view>
</template>
<script>
	export default {
		props: {
			params:{},
			data:{}
		},
		computed: {
			posLeft(){
				var left = this.params.left || 0;
				var widthVw = (this.params.width || 0) * 2.2 / 7.5;
				var maxLeft = 100 - widthVw;
				var clampedLeft = Math.max(0, Math.min(left, maxLeft));
				var sysInfo = this.getSysInfo();
				// PC 端（视口宽 > 750）：把 left 重新映射到 body 居中区域（750px）内
				if (sysInfo.windowWidth > 750) {
					var bodyLeftOffset = (sysInfo.windowWidth - 750) / 2;
					var leftInBodyPx = (clampedLeft / 100) * 750;
					var leftPx = bodyLeftOffset + leftInBodyPx;
					return (leftPx / sysInfo.windowWidth) * 100;
				}
				return clampedLeft;
			},
			posTop(){
				var top = this.params.top || 0;
				var sysInfo = this.getSysInfo();
				var heightRpx = (this.params.height || 0) * 2.2;
				// rpx→vw(/7.5) 再×宽高比 → vh
				var ratio = sysInfo.windowWidth / sysInfo.windowHeight;
				var heightVh = heightRpx / 7.5 * ratio;
				var maxTop = 100 - heightVh;
				return Math.max(0, Math.min(top, maxTop));
			}
		},
		methods: {
			getSysInfo(){
				if(!this._sysInfo){
					this._sysInfo = uni.getSystemInfoSync();
				}
				return this._sysInfo;
			}
		}
	}
</script>
<style>
.dp-cover{height: auto; position: relative;}
.dp-cover-cover{position:fixed;z-index:99999;cursor:pointer;display:flex;align-items:center;justify-content:center;overflow:hidden}
</style>