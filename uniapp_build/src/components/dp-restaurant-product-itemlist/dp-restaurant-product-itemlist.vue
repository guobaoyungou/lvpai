<template>
<view style="width:100%">
	<view class="dp-product-itemlist">
		<view class="item" v-for="(item,index) in data" :key="item.id" @click="goto"  :data-url="showtype == '0' ? '/restaurant/takeaway/product?id='+item[idfield] : '/restaurant/shop/product?id='+item[idfield]"  :style="{'border-radius':params.probgradius+'px','overflow':'clip'}">
			<view class="product-pic" :style="{'margin':params.picpadding_y*2.2+'rpx '+params.picpadding_x*2.2+'rpx','box-sizing':'border-box','borderRadius':params.proradius+'%'}">
				<image class="image" :src="item.pic" mode="widthFix" :style="{borderRadius:params && params.proradius ? params.proradius+'%' : ''}"/>
				<image class="saleimg" :src="saleimg" v-if="saleimg!=''" mode="widthFix"/>
			</view>
			<view class="product-info">
				<view class="p1" v-if="showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx'}">{{item.name}}</view>
				<view class="p2" v-if="showprice != '0'">
					<text class="t1" :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}"><text style="font-size:24rpx;padding-right:1px">￥</text>{{item.sell_price}}</text>
          <text v-if="item.price_show && item.price_show_text" style="margin: 0 15rpx;font-size: 22rpx;font-weight: 400;">{{item.price_show_text}}</text>
					<text class="t2" v-if="showprice == '1' && item.market_price*1 > item.sell_price*1">￥{{item.market_price}}</text>
				</view>
        <!-- 商品处显示会员价 -->
        <view v-if="item.price_show && item.price_show == 1" style="line-height: 44rpx;">
          <text style="font-size:24rpx">￥{{item.sell_putongprice}}</text>
        </view>
        <view v-if="item.priceshows && item.priceshows.length>0">
          <view v-for="(item2,index2) in item.priceshows" style="line-height: 44rpx;">
            <text style="font-size:24rpx">￥{{item2.sell_price}}</text>
            <text style="margin-left: 15rpx;font-size: 22rpx;font-weight: 400;">{{item2.price_show_text}}</text>
          </view>
        </view>
				<view class="p3">
					<view class="p3-1" v-if="showsales=='1' && item.sales>0"  :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor?params.salescolor:t('color1')}"><text style="overflow:hidden">已售{{item.sales}}件</text></view>
				</view>
				<view class="p4" :style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}" v-if="showcart!='0'" @click.stop="toBuy" :data-id="item[idfield]">
                    <text v-if="showcart=='1'" class="iconfont icon_gouwuche"></text>
                    <image v-if="showcart=='2'" :src="cartimg" class="img"/>
                </view>
			</view>
		</view>
	</view>
</view>
</template>
<script>
	export default {
		props: {
			saleimg:{default:''},
			showname:{default:1},
			showprice:{default:'1'},
			showsales:{default:'1'},
			showcart:{default:'1'},
			showtype:{default:'0'},
			cartimg:{default:'/static/imgsrc/cart.svg'},
			data:{},
			idfield:{default:'id'},
			params:{default:{}}
		},
		methods: {
			toBuy(e) {
                this.$emit('buy', e.currentTarget.dataset.id)
			}
		}
	}
</script>
<style>
.dp-product-itemlist{height: auto; position: relative;overflow: hidden; padding: 0px; display:flex;flex-wrap:wrap}
.dp-product-itemlist .item{width:100%;display: inline-block;position: relative;margin-bottom: 12rpx;background: #fff;display:flex;padding:20rpx;border-radius:10rpx}
.dp-product-itemlist .product-pic {width: 30%;height:0;overflow:hidden;background: #ffffff;padding-bottom: 30%;position: relative;border-radius:4px;}
.dp-product-itemlist .product-pic .image{position:absolute;top:0;left:0;width: 100%;height:auto}
.dp-product-itemlist .product-pic .saleimg{ position: absolute;width: 120rpx;height: auto; top: -6rpx; left:-6rpx;}
.dp-product-itemlist .product-info {width: 70%;padding:6rpx 10rpx 5rpx 20rpx;position: relative;}
.dp-product-itemlist .product-info .p1 {color:#323232;font-weight:bold;font-size:28rpx; line-height: 1.2;margin-bottom:10rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}
.dp-product-itemlist .product-info .p2{margin-top:20rpx;height:56rpx;line-height:56rpx;overflow:hidden;}
.dp-product-itemlist .product-info .p2 .t1{font-size:36rpx;}
.dp-product-itemlist .product-info .p2 .t2 {margin-left:10rpx;font-size:24rpx;color: #aaa;text-decoration: line-through;/*letter-spacing:-1px*/}
.dp-product-itemlist .product-info .p3{display:flex;align-items:center;overflow:hidden;margin-top:10rpx}
.dp-product-itemlist .product-info .p3-1{font-size:20rpx;height:30rpx;line-height:30rpx;text-align:right;color:#999}
.dp-product-itemlist .product-info .p4{width:52rpx;height:52rpx;border-radius:50%;position:absolute;display:flex;bottom:6rpx;right:4rpx;align-items:center;justify-content: center;}
.dp-product-itemlist .product-info .p4 .icon_gouwuche{font-size:30rpx;line-height:32rpx}
.dp-product-itemlist .product-info .p4 .img{width:100%;height:100%}
</style>