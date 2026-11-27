<template>
<view class="dp-recommend" :style="{
	background:params.background,
	borderRadius:params.bgradius*2.2+'rpx',
	margin:params.margin_y*2.2+'rpx '+params.margin_x*2.2+'rpx 0',
	padding:params.padding_y*2.2+'rpx '+params.padding_x*2.2+'rpx',
	width:'calc(100% - '+params.margin_x*2.2*2+'rpx)'
}">
	<!-- 空状态 -->
	<view v-if="!data || data.length == 0" class="empty-state">
		暂无内容，请添加轮播图片和右侧图片
	</view>

	<!-- 左侧轮播 + 右侧两张图片 -->
	<view v-if="data && data.length > 0" class="recommend-layout" :style="{height: params.height * 2.2 + 'rpx'}">
		<!-- 左侧轮播区 -->
		<view class="recommend-left">
			<swiper :autoplay="true" :circular="true" :interval="params.interval*1000" class="recommend-swiper" @change="swiperChange">
				<swiper-item v-for="(item, index) in data" :key="item.id">
					<view class="swiper-img-wrap" @click="goto" :data-url="item.hrefurl">
						<image :src="item.imgurl" mode="aspectFill" class="swiper-img" />
					</view>
				</swiper-item>
			</swiper>
			eee
			<!-- 指示点 -->
			<view v-if="params.indicatordots=='1'" class="dp-recommend-pagination" :style="{justifyContent:(params.align=='center'?'center':(params.align=='left'?'flex-start':'flex-end')),bottom:(params.dotSite*2.2)+'rpx'}">
				<block v-for="(item,index) in data" :key="item.id">
					<block v-if="params.shape==''">
						<view v-if="swiperIndex==index" class="dp-recommend-shape0 dp-recommend-shape0-active" :style="{backgroundColor:params.indicatoractivecolor}"></view>
						<view v-else class="dp-recommend-shape0" :style="{backgroundColor:params.indicatorcolor}"></view>
					</block>
					<block v-if="params.shape=='shape1'">
						<view v-if="swiperIndex==index" class="dp-recommend-shape1" :style="{backgroundColor:params.indicatoractivecolor}"></view>
						<view v-else class="dp-recommend-shape1" :style="{backgroundColor:params.indicatorcolor}"></view> 
					</block>
					<block v-if="params.shape=='shape2'">
						<view v-if="swiperIndex==index" class="dp-recommend-shape2" :style="{backgroundColor:params.indicatoractivecolor}"></view>
						<view v-else class="dp-recommend-shape2" :style="{backgroundColor:params.indicatorcolor}"></view>
					</block>
					<block v-if="params.shape=='shape3'">
						<view v-if="swiperIndex==index" class="dp-recommend-shape3" :style="{backgroundColor:params.indicatoractivecolor}"></view>
						<view v-else class="dp-recommend-shape3" :style="{backgroundColor:params.indicatorcolor}"></view>
					</block>
				</block>
			</view>
		</view>

		<!-- 右侧两张图片上下结构 -->
		<view class="recommend-right">
			<!-- 右上图片 -->
			<view class="right-img-wrap" >
				<block v-if="params.right_top_img">
					<image :src="params.right_top_img" mode="aspectFill" class="right-img" @click="goto" :data-url="params.hrefurl" />
				</block>
				<view v-else class="right-img-placeholder">右上图片</view>
			</view>
			<!-- 右下图片 -->
			<view class="right-img-wrap" >
				<block v-if="params.right_bottom_img">
					<image :src="params.right_bottom_img" mode="aspectFill" class="right-img" @click="goto" :data-url="params.hrefurl2" />
				</block>
				<view v-else class="right-img-placeholder">右下图片</view>
			</view>
		</view>
	</view>
</view>
</template>

<script>
export default {
	data() {
		return {
			swiperIndex: 0
		}
	},
	props: {
		params: {},
		data: {}
	},
	computed: {
		wrapStyle() {
			let params = this.params;
			let style = '';
			if (params.background) {
				style += `background: ${params.background};`;
			} else if (params.bgcolor) {
				style += `background-color: ${params.bgcolor};`;
			}
			style += `margin: ${params.margin_y * 2.2}rpx ${params.margin_x * 2.2}rpx 0;`;
			style += `padding: ${params.padding_y * 2.2}rpx ${params.padding_x * 2.2}rpx;`;
			return style;
		}
	},
	methods: {
		swiperChange(e) {
			this.swiperIndex = e.detail.current;
		}
	}
}
</script>

<style>
.dp-recommend {
	position: relative;
	overflow: hidden;
}
.dp-recommend-pagination{padding:0 10px;bottom:12px;left:0;position:absolute;display:flex;justify-content:center;width:100%}
.dp-recommend-shape0{width:3px;height:3px;margin:0 2px!important;}
.dp-recommend-shape0-active{width:13px;border-radius:1.5px;}
.dp-recommend-shape1{width:12px;height:6px;border-radius:0;margin:0 2px}
.dp-recommend-shape2{width:8px;height:8px;border-radius:0;margin:0 2px}
.dp-recommend-shape3{width:8px;height:8px;border-radius:50%;margin:0 2px;}
.dp-recommend-shape4{width:8px;height:3px;border-radius:50%;margin:0 1px;}
.dp-recommend-shape4-active{width:13px;border-radius:1.5px;}

.empty-state {min-height: 240rpx;display: flex;align-items: center;justify-content: center;color: #999;font-size: 26rpx;background: #f5f5f5;	border-radius: 12rpx;}
.recommend-layout {display: flex;	width: 100%;}
.recommend-left {	flex: 0 0 50%;	overflow: hidden;position: relative;border-radius: 12rpx;}
.recommend-swiper {	width: 100%;height: 100%;}
.swiper-img-wrap {	width: 100%;height: 100%;}
.swiper-img {	width: 100%;	height: 100%;	display: block;}
.recommend-dots {	position: absolute;	bottom: 16rpx;	left: 50%;	transform: translateX(-50%);	display: flex;gap: 12rpx;z-index: 10;}
.dot {	width: 12rpx;	height: 12rpx;	border-radius: 50%;background: rgba(255, 255, 255, 0.5);}
.dot-active {	background: #fff;}
.recommend-right {	flex: 1;	margin-left: 16rpx;	display: flex;	flex-direction: column;	gap: 16rpx;}
.right-img-wrap {	flex: 1;	overflow: hidden;	border-radius: 12rpx;}
.right-img {	width: 100%;	height: 100%;	display: block;}
.right-img-placeholder {	width: 100%;	height: 100%;background: #f0f0f0;display: flex;	align-items: center;	justify-content: center;	color: #ccc;	font-size: 24rpx;}
</style>
