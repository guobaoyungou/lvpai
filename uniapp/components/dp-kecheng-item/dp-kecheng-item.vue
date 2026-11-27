<template>
<view style="width:100%">
	<view class="dp-product-item">
		<view class="item" v-for="(item,index) in data" :style="params.style==2 ?  'border-radius:'+params.probgradius+'px;width:49%;margin-right:'+(index%2==0?'2%':0) : (params.style==3 ?  'border-radius:'+params.probgradius+'px;width:32%;margin-right:'+(index%3!=2?'2%':0) : 'border-radius:'+params.probgradius+'px;width:100%')" :key="item.id" @click="goto" :data-url="!item.chaptertype || item.chaptertype==1?'/activity/kecheng/product?id='+item[idfield]:'/pagesB/kecheng/lecturermldetail?kcid='+item[idfield]">
			<view class="product-pic" :style="{'margin':params.picpadding_y*2.2+'rpx '+params.picpadding_x*2.2+'rpx','box-sizing':'border-box'}">
				<image class="image" :src="item.pic" mode="widthFix" :style="{'border-radius':params.proradius + '%'}" />
				<image v-if="params.saleimg" class="saleimg" :src="params.saleimg" mode="widthFix"/>
				<view style="color:#fff;line-height:40rpx;position:absolute;right:4px;bottom:4px;background-color: rgba(0, 0, 0, 0.3);border-radius:12rpx;width:70rpx;" >
					<view style="display:flex;align-items:center;justify-content:center;font-size:22rpx">
						<view v-if="item.kctype === 1">图文</view>
						<view v-else-if="item.kctype  === 2">音频</view>
						<view v-else-if="item.kctype  === 3">视频</view>
						<view v-else>综合</view>
					</view>
				</view>
			</view>

			<view class="product-info">
				<view class="p1" v-if="params.showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx','height':params.profontsize*5+'rpx'}">{{item.name}}</view>
				<view class="p2" :style="{'justify-content':params.showprice != '0'?'flex-start':'flex-end'}">
					<view class="p2-1" v-if="params.showprice != '0'">
						<view class="t1" :style="{'fontWeight':params.proprice_bold==1?'bold':'normal','color':params.proprice_color?params.proprice_color:'#000','fontSize':params.propricefontsize*2.2+'rpx'}">
              <block v-if="item.price>0">
                <block v-if="item.virtual_price"><text  :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}">{{item.virtual_price}}{{item.virtual_name}}</text></block>
                <block v-else><text  :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}">￥{{item.price}}</text></block>
              </block>
              <block v-else >
				<text style="font-size:24rpx" :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}">免费</text>
			  </block>
            </view>					
            <view class="t2" v-if="params.showprice == '1' && item.market_price*1 > item.price*1">
              <block v-if="item.virtual_market_price">{{item.virtual_market_price}}{{item.virtual_name}}</block>
              <block v-else><text style="font-size:24rpx">￥{{item.market_price}}</text></block>
            </view>
					</view>
          <view v-if="params.showcart!='0'&&(!item.chaptertype || item.chaptertype==1)&&item.price>0" class="p2-2" @tap.stop="buy" :data-id="item[idfield]" :style="'background:rgba('+t('color1rgb')+',0.1);color:'+t('color1')">
              <text v-if="params.showcart=='1'" class="iconfont icon_gouwuche" />
              <image v-if="params.showcart=='2'" :src="params.cartimg" class="img"/>
          </view>
				</view>
				<view v-if="!item.chaptertype || item.chaptertype==1" class="p3">共{{item.count}}节
					<block v-if="params.showsales == 1 &&item.join_num > 0">
						<text style="margin: 0 6rpx;">|</text>
						<text :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor}">{{item.join_num}}人已学习</text>
					</block>
				</view>
			</view>
		</view>
	</view>
</view>
</template>
<script>
	export default {
		props: {
            params: {
                default() {
                    return {
                        style: 2,
                        saleimg: '',
                        showname: 1,
                        showprice: '1',
                        showsales: '1',
                        showcart: '1'
                    }
                }
            },
			data:{},
			sysset:{},
			idfield:{default:'id'}
		},
		methods: {
            buy(event) {
                this.$emit('buy', event.currentTarget.dataset.id)
            }
        }
	}
</script>
<style>
.dp-product-item{height: auto; position: relative;overflow: hidden; padding: 0px; display:flex;flex-wrap:wrap}
.dp-product-item .item{display: inline-block;position: relative;margin-bottom: 12rpx;background: #fff;border-radius:10rpx;overflow:hidden}
.dp-product-item .product-pic {width: 100%;height:0;overflow:hidden;background: #ffffff;padding-bottom: 100%;position: relative;}
.dp-product-item .product-pic .image{position:absolute;top:0;left:0;width: 100%;height:auto}
.dp-product-item .product-pic .saleimg{ position: absolute;width: 60px;height: auto; top: -3px; left:-3px;}
.dp-product-item .product-info {padding:20rpx 20rpx;position: relative;}
.dp-product-item .product-info .p1 {color:#323232;font-weight:bold;font-size:28rpx; line-height: 1.2;margin-bottom:10rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}
.dp-product-item .product-info .p2{display:flex;align-items:center;overflow:hidden;padding:2px 0}
.dp-product-item .product-info .p2-1{flex-grow:1;flex-shrink:1;height:40rpx;line-height:40rpx;overflow:hidden;white-space: nowrap;display: flex;}
.dp-product-item .product-info .p2-1 .t1{font-size:36rpx;}
.dp-product-item .product-info .p2-1 .t2 {margin-left:10rpx;font-size:24rpx;color: #aaa;text-decoration: line-through; margin-top:6rpx;}
.dp-product-item .product-info .p2-2 {width:52rpx;height:52rpx;border-radius:50%;display:flex;align-items:center;justify-content: center;}
.dp-product-item .product-info .p2-2 .icon_gouwuche{font-size:30rpx;line-height:32rpx;display:flex;align-items:center;justify-content: center;}
.dp-product-item .product-info .p2-2 .img{width:100%;height:100%}
.dp-product-item .product-info .p3{color:#999999;font-size:20rpx;margin-top:10rpx}
</style>