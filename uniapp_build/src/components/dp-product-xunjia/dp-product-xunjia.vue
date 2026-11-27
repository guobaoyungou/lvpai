<template>
	<view class="posterDialog linkDialog">
		<view class="main">
			<view class="close" @tap="closeDialog">
				<image class="img" :src="pre_url+'/static/img/close.png'" />
			</view>
			<view class="content">
				<view class="title">{{product.lx_name}}</view>
				<view class="row" v-if="product.lx_bid > 0">
					<view class="f1" style="width: 150rpx;">店铺名称</view>
					<view class="f2" style="width: 100%;max-width: 470rpx;display: flex;" @tap="goto"
						:data-url="'/pagesExt/business/index?id='+product.lx_bid">
						<view style="width: 100%;white-space: nowrap;text-overflow: ellipsis;overflow: hidden;">
							{{product.lx_bname}}</view>
						<view style="flex: 1;"></view>
						<image :src="pre_url+'/static/img/arrowright.png'" class="image" />
					</view>
				</view>
				<view class="row" v-if="product.lx_tel">
					<view class="f1" style="width: 150rpx;">联系电话</view>
					<view class="f2" style="width: 100%;max-width: 470rpx;" @tap="goto" :data-url="'tel::'+product.lx_tel"
						:style="{color:t('color1')}">{{product.lx_tel}}
						<image :src="pre_url+'/static/img/copy.png'" class="copyicon" @tap.stop="copy"
							:data-text="product.lx_tel"></image>
					</view>
				</view>
			</view>
		</view>
	</view>
</template>

<script>
	const app = getApp();
	export default {
		props: {
			product: {
				type: Object,
				required: true,
			}
		},
		data() {
			return {
				pre_url: app.globalData.pre_url
			}
		},
		methods: {
			closeDialog() {
				this.$emit('close');
			}
		}
	}
</script>

<style>
</style>