<template>
<view style="width:100%">
	<view class="dp-product-itemlist">
		<view class="item" v-for="(item,index) in data" :key="item.id" @click="goto" :data-url="!item.chaptertype || item.chaptertype==1?'/activity/kecheng/product?id='+item[idfield]:'/pagesB/kecheng/lecturermldetail?kcid='+item[idfield]" :style="{'border-radius':params.probgradius+'px','overflow':'clip'}">
			<view class="product-pic" v-if="params.showpic == 1"  :style="{'margin':params.picpadding_y*2.2+'rpx '+params.picpadding_x*2.2+'rpx','box-sizing':'border-box','borderRadius':params.proradius+'%'}">
				<image class="image" :src="item.pic" mode="widthFix"/>
				<image class="saleimg" :src="params.saleimg" v-if="params.saleimg" mode="widthFix"/>
				<view style="color:#fff;line-height:40rpx;position:absolute;right:4px;bottom:4px;background-color: rgba(0, 0, 0, 0.3);border-radius:12rpx;width:70rpx;" >
					<view style="display:flex;align-items:center;justify-content:center;font-size:22rpx">
						<view v-if="item.kctype === 1">图文</view>
						<view v-else-if="item.kctype  === 2">音频</view>
						<view v-else-if="item.kctype  === 3">视频</view>
						<view v-else>综合</view>
					</view>
				</view>
			</view>
			<view class="product-info" :style="params.showpic == 0 ? 'width:100%':''">
				<view class="p1" v-if="params.showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx'}">{{item.name}}</view>
				<view class="p2" :style="{'justify-content':params.showprice != '0'?'flex-start':'flex-end'}">
					<view class="p2-1" v-if="params.showprice != '0'">
              <view class="t1" :style="{color:t('color1')}">
                <block v-if="item.price>0">
                  <block v-if="item.virtual_price" ><text  :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}">{{item.virtual_price}}{{item.virtual_name}}</text></block>
                  <block v-else><text  :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}">￥{{item.price}}</text></block>
                </block>
                <block v-else ><text :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}">免费</text></block>
              </view>
              <view class="t2" v-if="params.showprice == '1' && item.market_price*1 > item.price*1">
                <block v-if="item.virtual_market_price">{{item.virtual_market_price}}{{item.virtual_name}}</block>
                <block v-else>￥{{item.market_price}}</block>
              </view>
          </view>
          <view v-if="params.showcart!='0'&&(!item.chaptertype || item.chaptertype==1)&&item.price>0" class="p2-2" @tap.stop="buy" :data-id="item[idfield]" :style="'background:rgba('+t('color1rgb')+',0.1);color:'+t('color1')">
              <text v-if="params.showcart=='1'" class="iconfont icon_gouwuche" />
              <image v-if="params.showcart=='2'" :src="params.cartimg" class="img"/>
          </view>
				</view>
				<view v-if="!item.chaptertype || item.chaptertype==1" class="p3">
					<view class="p3-1">共{{item.count}}节课 <block v-if="params.showsales == 1 &&item.join_num > 0">
						<text style="margin: 0 6rpx;">|</text>
						<text :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor}">{{item.join_num}}人已加入学习</text>
						</block>
					</view>
				</view>
			</view>
			<view class="product-details" :style="{color:t('color1')}">查看详情</view>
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
                        saleimg: '',
                        showname: 1,
                        showprice: '1',
                        showsales: '1',
                        showcart: '1',
                        showpic: 1
                    }
                }
            },
			data:{},
			sysset:{},
			idfield:{default:'id'},
		},
		methods: {
			buy(event) {
			    this.$emit('buy', event.currentTarget.dataset.id)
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
.dp-product-itemlist .product-info .p2{margin-top:20rpx;height:56rpx;line-height:56rpx;overflow:hidden;display: flex;align-items: center;}
.dp-product-itemlist .product-info .p2 .p2-1 {flex-grow: 1;display: flex;}
.dp-product-itemlist .product-info .p2 .p2-1 .t1{font-size:36rpx;}
.dp-product-itemlist .product-info .p2 .p2-1 .t2 {margin-left:10rpx;font-size:24rpx;color: #aaa;text-decoration: line-through;/*letter-spacing:-1px*/ margin-top:10rpx;}
.dp-product-itemlist .product-info .p2-2 {width:52rpx;height:52rpx;border-radius:50%;display:flex;align-items:center;justify-content: center;}
.dp-product-itemlist .product-info .p2-2 .icon_gouwuche{font-size:30rpx;line-height:32rpx;display:flex;align-items:center;justify-content: center;}
.dp-product-itemlist .product-info .p2-2 .img{width:100%;height:100%}
.dp-product-itemlist .product-info .p3{display:flex;align-items:center;overflow:hidden;margin-top:10rpx}
.dp-product-itemlist .product-info .p3-1{font-size:20rpx;height:30rpx;line-height:30rpx;text-align:right;color:#999}
.dp-product-itemlist .product-details{position: absolute;right: 30rpx;bottom: 30rpx;font-size:28rpx;}
</style>