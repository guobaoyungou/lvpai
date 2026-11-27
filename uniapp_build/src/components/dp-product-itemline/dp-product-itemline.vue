<template>
	<view style="width:100%">
		<scroll-view scroll-x class="dp-product-itemline" @scrolltolower="loadDataList">
			<view class="product-box">
				<view class="item" v-for="(item,index) in dataList" :key="item.id" @click="toDetail(index)" :style="{
				backgroundColor:probgcolor,'border-radius':params.probgradius+'px','overflow':'hidden'}">
					<view class="product-pic" :style="{'margin':params.picpadding_y*2.2+'rpx '+params.picpadding_x*2.2+'rpx','box-sizing':'border-box','width':220-params.picpadding_x*4.4+'rpx'}">
						<image class="image" :src="item.pic" mode="widthFix"
							:style="{borderRadius:params && params.radius ? params.radius/2+'%' : params.proradius+'%'}" />
						<image class="saleimg" :src="saleimg" v-if="saleimg!=''" mode="widthFix" />
					</view>
					<view class="product-info">
						<view class="p1" v-if="showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx','height':params.profontsize*5+'rpx'}"">{{item.name}}</view>
						<view :style="{color:t('color1')}" v-if="item.showgivescore">
							<text style="font-size: 24rpx;">赠送{{item.showgivescore}}{{t('积分')}}</text>
						</view>
						<view :style="{color:item.cost_color?item.cost_color:'#999',fontSize:'36rpx'}"
							v-if="item.show_cost && item.price_type != 1"><text
								style="font-size: 24rpx;">{{item.cost_tag}}</text>{{item.cost_price}}</view>
						<view class="p2">
							<view class="p2-1" v-if="item.no_buy_permission" style="line-height:46rpx;">
								<text class="t1" :style="{color:t('color1')}">{{item.gettjtip||'没有权限购买该商品'}}</text>
							</view>
							<view class="p2-1"
								v-if="!item.no_buy_permission && (!item.show_sellprice || (item.show_sellprice && item.show_sellprice==true)) && ( item.price_type != 1 || item.sell_price > 0) && inArray(showprice,['1','2'])" >
								<text class="t1" :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}">
									<block v-if="item.usd_sellprice">
										<text style="font-size:24rpx">$</text>{{item.usd_sellprice}}
										<text style="font-size: 28rpx;"><text
												style="font-size:24rpx">￥</text>{{item.sell_price}}</text>
										<text v-if="item.price_show && item.price_show_text"
											style="margin: 0 15rpx;font-size: 22rpx;font-weight: 400;">{{item.price_show_text}}</text>
									</block>
									<block v-else>
										<text
											style="font-size:24rpx">{{item.price_tag?item.price_tag:'￥'}}</text>{{item.sell_price}}
										<text v-if="item.price_show && item.price_show_text"
											style="margin: 0 15rpx;font-size: 22rpx;font-weight: 400;">{{item.price_show_text}}</text>
										<text
											v-if="!isNull(item.freezemoney_price) && item.freezemoney_price>0">+{{item.freezemoney_price}}{{t('冻结资金')}}</text>
									</block>
								</text>
								<text class="t2"
									v-if="item.show_sellprice && item.market_price*1 > item.sell_price*1  && showprice == '1'">￥{{item.market_price}}</text>
								<text class="t3" v-if="item.product_type==3">手工费: ￥{{item.hand_fee?item.hand_fee:0}}</text>
							</view>
							<view class="p2-1" v-if="item.xunjia_text && item.price_type == 1 && item.sell_price <= 0"
								style="height: 50rpx;line-height: 44rpx;">
								<text class="t1" :style="{color:t('color1'),fontSize:'30rpx'}">询价</text>
								<view class="lianxi" :style="{background:t('color1')}" @tap.stop="openXunjia" :data-product="item">
									{{item.xunjia_text}}
								</view>
							</view>
						</view>
						<!-- 商品处显示会员价 -->
						<view v-if="item.price_show && item.price_show == 1" style="line-height: 46rpx;">
							<text style="font-size:24rpx">￥{{item.sell_putongprice}}</text>
						</view>
						<view v-if="item.priceshows && item.priceshows.length>0">
							<view v-for="(item2,index2) in item.priceshows" style="line-height: 46rpx;">
								<text style="font-size:24rpx">￥{{item2.sell_price}}</text>
								<text
									style="margin-left: 15rpx;font-size: 22rpx;font-weight: 400;">{{item2.price_show_text}}</text>
							</view>
						</view>
						<view class="p3" v-if="item.countdown" style="color: #fd4a46">预计{{item.countdown}}天到仓</view>
						<view class="p1" v-if="item.merchant_name"
							style="color: #666;font-size: 24rpx;white-space: nowrap;text-overflow: ellipsis;margin-top: 6rpx;height: 30rpx;line-height: 30rpx;font-weight: normal">
							<text>{{item.merchant_name}}</text></view>
						<view class="p1" v-if="item.main_business"
							style="color: #666;font-size: 24rpx;margin-top: 4rpx;font-weight: normal;">
							<text>{{item.main_business}}</text></view>
						<view class="p3" v-if="showsales=='1'" :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor?params.salescolor:'#999'}">已售{{item.sales}}件</view>
						<view v-if="(showsales !='1' ||  item.sales<=0) && item.main_business" style="height: 44rpx;">
						</view>
						<view class="p4" :style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}"
							v-if="showcart==1 && !item.price_type && item.hide_cart!=true" @click.stop="openBuyDialog"
							:data-product="item"><text class="iconfont icon_gouwuche"></text></view>
						<view class="p4" :style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}"
							v-if="showcart==2 && !item.price_type && item.hide_cart!=true" @click.stop="openBuyDialog"
							:data-product="item">
							<image :src="cartimg" class="img" /></text>
						</view>
					</view>
				</view>
			</view>
		</scroll-view>
		<dp-product-buydialog v-if="buyDialogOpen" :idfield="idfield" :product="currentProduct" :menuindex="menuindex" @addcart="addcart" @close="closeBuyDialog"/>
		<dp-product-xunjia v-if="xunjiaOpen" :product="currentProduct" @close="closeXunjia"/>
		<loading v-if="isLoading" />
	</view>
</template>
<script>
	import ProductItemMixin from '../mixins/product-item.mixin.js';
	export default {
		mixins: [ProductItemMixin],
		props: {
			showstyle: {
				default: 2
			},
			data: {},
			idfield: {
				default: 'id'
			},
			probgcolor: {
				default: '#fff'
			}
		}
	}
</script>
<style>
	.dp-product-itemline {
		width: 100%;
		white-space: nowrap;
		display: flex;
	}

	.dp-product-itemline .product-box {
		display: flex;
		flex-direction: row;
		align-items: stretch;
	}

	.dp-product-itemline .item {
		min-width: 220rpx;
		width: 220rpx;
		display: inline-block;
		position: relative;
		margin-bottom: 12rpx;
		background: #fff;
		border-radius: 10rpx;
		margin-right: 4px
	}

	.dp-product-itemline .product-pic {
		width: 220rpx;
		height: 0;
		overflow: hidden;
		background: #ffffff;
		padding-bottom: 100%;
		position: relative;
	}

	.dp-product-itemline .product-pic .image {
		position: absolute;
		top: 0;
		left: 0;
		width: 100%;
		height: auto
	}

	.dp-product-itemline .product-pic .saleimg {
		position: absolute;
		width: 60px;
		height: auto;
		top: -3px;
		left: -3px;
	}

	.dp-product-itemline .product-info {
		padding: 10rpx 10rpx;
		position: relative;
	}

	.dp-product-itemline .product-info .p1 {
		color: #323232;
		font-weight: bold;
		font-size: 28rpx;
		margin-bottom: 10rpx;
		white-space: normal;
	    display: -webkit-box;
		-webkit-box-orient: vertical;
		-webkit-line-clamp: 2;
		line-height: 1.2;
		overflow: hidden;
		word-break: break-all;
	}

	.dp-product-itemline .product-info .p2 {
		display: flex;
		align-items: center;
		overflow: hidden;
		padding: 2px 0
	}

	.dp-product-itemline .product-info .p2-1 {
		flex-grow: 1;
		flex-shrink: 1;
		height: 40rpx;
		line-height: 40rpx;
		overflow: hidden;
		white-space: nowrap
	}

	.dp-product-itemline .product-info .p2-1 .t1 {
		font-size: 36rpx;
	}

	.dp-product-itemline .product-info .p2-1 .t2 {
		margin-left: 10rpx;
		font-size: 24rpx;
		color: #aaa;
		text-decoration: line-through;
		/*letter-spacing:-1px*/
	}

	.dp-product-itemline .product-info .p2-2 {
		font-size: 20rpx;
		height: 40rpx;
		line-height: 40rpx;
		text-align: right;
		padding-left: 20rpx;
		color: #999
	}

	.dp-product-itemline .product-info .p3 {
		color: #999999;
		font-size: 20rpx;
		margin-top: 10rpx
	}

	.dp-product-itemline .product-info .p4 {
		width: 48rpx;
		height: 48rpx;
		border-radius: 50%;
		position: absolute;
		display: relative;
		bottom: 8rpx;
		right: 20rpx;
		text-align: center;
	}

	.dp-product-itemline .product-info .p4 .icon_gouwuche {
		font-size: 28rpx;
		height: 48rpx;
		line-height: 48rpx
	}

	.dp-product-itemline .product-info .p4 .img {
		width: 100%;
		height: 100%
	}

	.lianxi {
		color: #fff;
		border-radius: 50rpx 50rpx;
		line-height: 50rpx;
		text-align: center;
		font-size: 22rpx;
		padding: 0 14rpx;
		display: inline-block;
		float: right;
	}
</style>