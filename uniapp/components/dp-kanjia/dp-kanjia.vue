<template>
<view class="dp-kanjia" :style="{
	background:params.background,
	borderRadius:params.bgradius+'rpx',
	margin:(params.margin_y*2.2)+'rpx '+params.margin_x*2.2+'rpx 0',
	padding:(params.padding_y*2.2)+'rpx '+params.padding_x*2.2+'rpx'
}">
	<view class="dp-kanjia-title" v-if="params.isshowtitle==1" :style="{'margin':params.tpadding_y*2.2+'rpx '+params.tpadding_x*2.2+'rpx'}">
		<view class="dp-title" :style="{'font-size':params.titlesize*2.2+'rpx','color':params.titlecolor}">{{params.title}}</view>
		<view class="flex-y-center" @tap="goto" :data-url="params.hrefurl">
			<view class="dp-title2" :style="{'font-size':params.titlesize2*2.2+'rpx','color':params.titlecolor2}">{{params.title2}}</view>
			<image v-if="params.arrowshow==1" :src="pre_url+'/static/img/arrowright.png'" style="width:32rpx;height:32rpx"/>
		</view>
	</view> 

	<view class="dp-kanjia-item" v-if="params.style=='1' || params.style=='2' || params.style=='3'">
		<view class="item" v-for="(item,index) in data" :style="params.style==2 ? 'border-radius:'+params.probgradius+'px;width:49%;margin-right:'+(index%2==0?'2%':0) : (params.style==3 ? 'border-radius:'+params.probgradius+'px;width:32%;margin-right:'+(index%3!=2?'2%':0) :'border-radius:'+params.probgradius+'px;width:100%')" :key="item.id" @click="goto" :data-url="'/activity/kanjia/product?id='+item.proid">
			<view class="product-pic" :style="{'margin':params.picpadding_y*2.2+'rpx '+params.picpadding_x*2.2+'rpx','box-sizing':'border-box'}">
				<image class="image" :src="item.pic" mode="widthFix" :style="{borderRadius:params.proradius+'%' }"/> 
				<image class="saleimg" :src="params.saleimg" v-if="params.saleimg!=''" mode="widthFix"/>
			</view>
			<view class="product-info">
				<view class="p1" v-if="params.showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx','height':params.profontsize*5+'rpx'}">{{item.name}}</view>
				<view class="p2" :style="{'justify-content':params.showprice != '0'?'flex-start':'flex-end'}">
					<view class="p2-1" v-if="params.showprice != '0'">
						<text class="t1" :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}"><text style="font-size:24rpx">￥</text>{{item.min_price}}</text>
						<text class="t2" v-if="params.showprice == '1'">￥{{item.sell_price}}</text>
					</view>
                    <view v-if="params.showcart!=0" class="p2-2" @tap.stop="goto" :data-url="`/activity/kanjia/join?proid=${item.proid}`" :style="'background:rgba('+t('color1rgb')+',0.1);color:'+t('color1')">
                        <text v-if="params.showcart==1" class="iconfont icon_gouwuche" />
                        <image v-if="params.showcart==2" :src="params.cartimg" class="img"/>
                    </view>
				</view>
				<view v-if="params.showMendian == '1' && item.mendian" style="margin:10rpx 0;font-size:26rpx">
					<view v-if="params.showMendianInfo == '1'" style="display: flex;align-items: center;margin-bottom: 6rpx ;">
						<image class="image" :src="item.blogo" style="width:60rpx;height:60rpx;border-radius:50% 50%;overflow:hidden" />
						<view style="margin-left:10rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;width:calc(100% - 70rpx);word-break: break-word;">{{item.bname}}({{item.mendian.name}})</view>
					</view>
					<view v-if="params.showMendianDistance == '1' && item.mendian.juli" :style="'color:'+t('color1')">
						距我 {{item.mendian.juli}}
					</view>
				</view>
				<view class="p3">
					<view class="p3-1" :style="{background:'rgba('+t('color1rgb')+',0.12)',color:t('color1')}">砍价</view>
					<view class="p3-2" v-if="params.showsales=='1' && item.sales>0" :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor?params.salescolor:t('color1')}"><text style="overflow:hidden">已砍走{{item.sales}}件</text></view>
				</view>
			</view>
		</view>
	</view>
			<view class="dp-kanjia-itemlist" v-if="params.style=='list'">
		<view class="item" :style="{'border-radius':params.probgradius*2.2+'rpx','overflow':'clip'}" v-for="(item,index) in data" :key="item.id" @click="goto" :data-url="'/activity/kanjia/product?id='+item.proid">
			<view class="product-pic" :style="{'margin':params.picpadding_y*2.2+'rpx '+params.picpadding_x*2.2+'rpx','box-sizing':'border-box','borderRadius':params.proradius+'%'}">
				<image class="image" :src="item.pic" mode="widthFix" :style="{borderRadius:params && params.proradius ? params.proradius+'%' : ''}"/>
				<image class="saleimg" :src="params.saleimg" v-if="params.saleimg!=''" mode="widthFix"/>
			</view>
			<view class="product-info">
				<view class="p1" v-if="params.showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx'}">{{item.name}}</view>
				<view class="p2" :style="{'justify-content':params.showprice != '0'?'flex-start':'flex-end'}">
                    <view class="p2-1" v-if="params.showprice != '0'">
                        <text class="t1" :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}"><text style="font-size:24rpx">￥</text>{{item.min_price}}</text>
                        <text class="t2" v-if="params.showprice == '1'">￥{{item.sell_price}}</text>
                    </view>
                    <view v-if="params.showcart!=0" class="p2-2" @tap.stop="goto" :data-url="`/activity/kanjia/join?proid=${item.proid}`" :style="'background:rgba('+t('color1rgb')+',0.1);color:'+t('color1')">
                        <text v-if="params.showcart==1" class="iconfont icon_gouwuche" />
                        <image v-if="params.showcart==2" :src="params.cartimg" class="img"/>
                    </view>
				</view>
        <view v-if="params.showMendian == '1' && item.mendian" style="margin:10rpx 0;font-size:26rpx">
          <view v-if="params.showMendianInfo == '1'" style="display: flex;align-items: center;margin-bottom: 6rpx ;">
            <image class="image" :src="item.blogo" style="width:60rpx;height:60rpx;border-radius:50% 50%;overflow:hidden" />
            <view style="margin-left:10rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;width:calc(100% - 70rpx);word-break: break-word;">{{item.bname}}({{item.mendian.name}})</view>
          </view>
          <view v-if="params.showMendianDistance == '1' && item.mendian.juli" :style="'color:'+t('color1')">
            距我 {{item.mendian.juli}}
          </view>
        </view>
				<view class="p3">
					<view class="p3-1" :style="{background:'rgba('+t('color1rgb')+',0.12)',color:t('color1')}">砍价</view>
					<view class="p3-2" v-if="params.showsales=='1' && item.sales>0" :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor?params.salescolor:t('color1')}"><text style="overflow:hidden">已砍走{{item.sales}}件</text></view>
				</view>
			</view>
		</view>
	</view>
	<view class="dp-kanjia-itemline" v-if="params.style=='line'">
		<view class="item" :style="{'border-radius':params.probgradius*2.2+'rpx','overflow':'hidden'}" v-for="(item,index) in data" :key="item.id" @click="goto" :data-url="'/activity/kanjia/product?id='+item.proid" >
			<view class="product-pic" :style="{'margin':params.picpadding_y*2.2+'rpx '+params.picpadding_x*2.2+'rpx','box-sizing':'border-box','width':220-params.picpadding_x*4.4+'rpx'}">
				<image class="image" :src="item.pic" mode="widthFix"  :style="{borderRadius:params && params.proradius ? params.proradius+'%' : ''}"/>
				<image class="saleimg" :src="params.saleimg" v-if="params.saleimg!=''" mode="widthFix"/>
			</view>
			<view class="product-info">
				<view class="p1" v-if="params.showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx','height':params.profontsize*5+'rpx'}">{{item.name}}</view>
				<view class="p2" :style="{'justify-content':params.showprice != '0'?'flex-start':'flex-end'}">
					<view class="p2-1" v-if="params.showprice != '0'">
						<text class="t1" :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}"><text style="font-size:24rpx">￥</text>{{item.min_price}}</text>
						<text class="t2" v-if="params.showprice == '1'">￥{{item.sell_price}}</text>
					</view>
                    <view v-if="params.showcart!=0" class="p2-2" @tap.stop="goto" :data-url="`/activity/kanjia/join?proid=${item.proid}`" :style="'background:rgba('+t('color1rgb')+',0.1);color:'+t('color1')">
                        <text v-if="params.showcart==1" class="iconfont icon_gouwuche" />
                        <image v-if="params.showcart==2" :src="params.cartimg" class="img"/>
                    </view>
				</view>
        <view v-if="params.showMendian == '1' && item.mendian" style="margin:10rpx 0;font-size:26rpx">
          <view v-if="params.showMendianInfo == '1'" style="display: flex;align-items: center;margin-bottom: 6rpx ;">
            <image class="image" :src="item.blogo" style="width:60rpx;height:60rpx;border-radius:50% 50%;overflow:hidden" />
            <view style="margin-left:10rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;width:calc(100% - 70rpx);word-break: break-word;">{{item.bname}}({{item.mendian.name}})</view>
          </view>
          <view v-if="params.showMendianDistance == '1' && item.mendian.juli" :style="'color:'+t('color1')">
            距我 {{item.mendian.juli}}
          </view>
        </view>
				<view class="p3">
					<view class="p3-1" :style="{background:'rgba('+t('color1rgb')+',0.12)',color:t('color1')}">砍价</view>
					<view class="p3-2" v-if="params.showsales=='1' && item.sales>0" :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor}"><text style="overflow:hidden">已砍走{{item.sales}}件</text></view>
				</view>
			</view>
		</view>
	</view>
</view>
</template>
<script>
	var app = getApp();
	export default {
		props: {
			params:{},
			data:{}
		},
		data() {
			return {
				pre_url: app.globalData.pre_url
			}
		}
	}
</script>
<style>
.dp-kanjia{height: auto; position: relative;overflow: hidden; padding: 0px; background: #fff;}
.dp-kanjia-title{ display: flex; justify-content: space-between; align-items: center; }
.dp-kanjia-item{height: auto; position: relative;overflow: hidden; padding: 0px; display:flex;flex-wrap:wrap}
.dp-kanjia-item .item{display: inline-block;position: relative;margin-bottom: 12rpx;background: #fff;border-radius:10rpx;overflow:hidden}
.dp-kanjia-item .product-pic {overflow:hidden;background: #ffffff;padding-bottom: 100%;position: relative;}
.dp-kanjia-item .product-pic .image{position:absolute;top:0;left:0;width: 100%;height:auto}
.dp-kanjia-item .product-pic .saleimg{ position: absolute;width: 60px;height: auto; top: -3px; left:-3px;}
.dp-kanjia-item .product-info {padding:20rpx 20rpx;position: relative;}
.dp-kanjia-item .product-info .p1 {color:#323232;font-weight:bold;font-size:28rpx;margin-bottom:10rpx;line-height:1.2;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}
.dp-kanjia-item .product-info .p2{display:flex;align-items:center;overflow:hidden;padding:2px 0}
.dp-kanjia-item .product-info .p2-1{flex-grow:1;flex-shrink:1;height:40rpx;line-height:40rpx;overflow:hidden;white-space: nowrap}
.dp-kanjia-item .product-info .p2-1 .t1{font-size:36rpx;}
.dp-kanjia-item .product-info .p2-1 .t2 {margin-left:10rpx;font-size:24rpx;color: #aaa;text-decoration: line-through;/*letter-spacing:-1px*/}
.dp-kanjia-item .product-info .p3{display:flex;align-items:center;overflow:hidden;margin-top:10rpx;justify-content:space-between}
.dp-kanjia-item .product-info .p3-1{height:40rpx;line-height:40rpx;border:0 #FF3143 solid;border-radius:10rpx;color:#FF3143;padding:0 24rpx;font-size:24rpx}
.dp-kanjia-item .product-info .p3-2{color:#999999;font-size:20rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;}

.dp-kanjia-itemlist{height: auto; position: relative;overflow: hidden; padding: 0px; display:flex;flex-wrap:wrap}
.dp-kanjia-itemlist .item{width:100%;display: inline-block;position: relative;margin-bottom: 12rpx;background: #fff;display:flex;padding:20rpx;border-radius:10rpx}
.dp-kanjia-itemlist .product-pic {width: 30%;height:0;overflow:hidden;background: #ffffff;padding-bottom: 30%;position: relative;border-radius:4px;}
.dp-kanjia-itemlist .product-pic .image{position:absolute;top:0;left:0;width: 100%;height:auto}
.dp-kanjia-itemlist .product-pic .saleimg{ position: absolute;width: 120rpx;height: auto; top: -6rpx; left:-6rpx;}
.dp-kanjia-itemlist .product-info {width: 70%;padding:6rpx 10rpx 5rpx 20rpx;position: relative;}
.dp-kanjia-itemlist .product-info .p1 {color:#323232;font-weight:bold;font-size:28rpx;line-height:1.2;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}
.dp-kanjia-itemlist .product-info .p2{margin-top:20rpx;height:56rpx;line-height:56rpx;overflow:hidden;display: flex;align-items: center;}
.dp-kanjia-itemlist .product-info .p2 .p2-1 {flex-grow: 1;}
.dp-kanjia-itemlist .product-info .p2 .p2-1 .t1{font-size:36rpx;}
.dp-kanjia-itemlist .product-info .p2 .p2-1 .t2 {margin-left:10rpx;font-size:24rpx;color: #aaa;text-decoration: line-through;/*letter-spacing:-1px*/}
.dp-kanjia-itemlist .product-info .p3{display:flex;align-items:center;overflow:hidden;margin-top:10rpx;justify-content:space-between}
.dp-kanjia-itemlist .product-info .p3-1{height:40rpx;line-height:40rpx;border:0 #FF3143 solid;border-radius:10rpx;color:#FF3143;padding:0 24rpx;font-size:24rpx}
.dp-kanjia-itemlist .product-info .p3-2{color:#999999;font-size:20rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;}

.dp-kanjia-itemline{width:100%;display:flex;overflow-x:scroll;overflow-y:hidden;   scrollbar-width: none;        
    -ms-overflow-style: none;    }
.dp-kanjia-itemline::-webkit-scrollbar{display: none;width:0;height:0}
.dp-kanjia-itemline .item{min-width: 220rpx;display: inline-block;position: relative;margin-bottom: 12rpx;background: #fff;border-radius:10rpx;margin-right:4px}
.dp-kanjia-itemline .product-pic {width:220rpx;height:0;overflow:hidden;background: #ffffff;padding-bottom: 100%;position: relative;}
.dp-kanjia-itemline .product-pic .image{position:absolute;top:0;left:0;width: 100%;height:auto}
.dp-kanjia-itemline .product-pic .saleimg{ position: absolute;width: 60px;height: auto; top: -3px; left:-3px;}
.dp-kanjia-itemline .product-info {padding:20rpx 20rpx;position: relative;}
.dp-kanjia-itemline .product-info .p1 {color:#323232;font-weight:bold;font-size:28rpx;margin-bottom:10rpx;line-height:1.2;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}
.dp-kanjia-itemline .product-info .p2{display:flex;align-items:center;overflow:hidden;padding:2px 0}
.dp-kanjia-itemline .product-info .p2-1{flex-grow:1;flex-shrink:1;height:40rpx;line-height:40rpx;overflow:hidden;white-space: nowrap}
.dp-kanjia-itemline .product-info .p2-1 .t1{font-size:36rpx;}
.dp-kanjia-itemline .product-info .p2-1 .t2 {margin-left:10rpx;font-size:24rpx;color: #aaa;text-decoration: line-through;/*letter-spacing:-1px*/}
.dp-kanjia-itemline .product-info .p3{display:flex;align-items:center;overflow:hidden;margin-top:10rpx;justify-content:space-between}
.dp-kanjia-itemline .product-info .p3-1{height:40rpx;line-height:40rpx;border:0 #FF3143 solid;border-radius:10rpx;color:#FF3143;padding:0 24rpx;font-size:24rpx}
.dp-kanjia-itemline .product-info .p3-2{color:#999999;font-size:20rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;}

.dp-kanjia .p2-2 {width:52rpx;height:52rpx;border-radius:50%;display:flex;align-items:center;justify-content: center;}
.dp-kanjia .p2-2 .icon_gouwuche{font-size:30rpx;line-height:32rpx;display:flex;align-items:center;justify-content: center;}
.dp-kanjia .p2-2 .img{width:100%;height:100%}
</style>