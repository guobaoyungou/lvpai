<template>
	<view style="width:100%">
		<view class="dp-product-itemlist">
			<view class="dp-product-item" v-for="(item,index) in dataList" :key="item.id"
				:style="{backgroundColor:probgcolor,borderRadius: params.probgradius+'px'}" >
				<view class="item" @click="toDetail(index)" :style="{borderRadius:params.probgradius+'px'}" >
					<view class="product-pic" :style="{borderRadius: params.proradius/2+'%' }">
						<image class="image" :src="item.pic" mode="widthFix"
							:style="{borderRadius:params && params.radius ? params.radius/2+'%' : params.proradius+'%'}" />
						<image class="saleimg" :src="saleimg" v-if="saleimg!=''" mode="widthFix" />
					</view>
					<view class="product-info">
						<view class="p1" v-if="showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx'}">{{item.name}}</view>
						<view class="p5" :style="{color:t('color2')}" v-if="item.sellpoint">
							<text>{{item.sellpoint}}</text></view>
						<view :style="{color:t('color1')}" v-if="item.showgivescore">
							<text style="font-size: 24rpx;">赠送{{item.showgivescore}}{{t('积分')}}</text>
						</view>
						<view :style="{color:item.cost_color?item.cost_color:'#999',fontSize:'36rpx'}"
							v-if="item.show_cost && item.price_type != 1"><text
								style="font-size: 24rpx;">{{item.cost_tag}}</text>{{item.cost_price}}</view>
						<view class="p2" v-if="item.no_buy_permission">
							<text class="t1" :style="{color:t('color1')}">{{item.gettjtip||'没有权限购买该商品'}}</text>
						</view>
						<view class="p2"
							v-if="!item.no_buy_permission && (!item.show_sellprice || (item.show_sellprice && item.show_sellprice==true)) && ( item.price_type != 1 || item.sell_price > 0) && showprice != '0'">
							<view v-if="item.price_show_type=='0' || !item.price_show_type ">
								<text class="t1" :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}" >
									<block v-if="item.usd_sellprice">
										<text style="font-size:24rpx">$</text>{{item.usd_sellprice}}
										<text style="font-size: 28rpx;"><text
												style="font-size:24rpx;padding-right:1px">￥</text>{{item.sell_price}}</text><text
											style="font-size:24rpx"
											v-if="item.product_unit">/{{item.product_unit}}</text>
										<text v-if="item.price_show && item.price_show_text"
											style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{item.price_show_text}}</text>
									</block>
									<block v-else>
										<text
											style="font-size:24rpx;padding-right:1px">{{item.price_tag?item.price_tag:'￥'}}</text>{{item.sell_price}}
										<text v-if="item.price_show && item.price_show_text"
											style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{item.price_show_text}}</text>
										<text style="font-size:24rpx"
											v-if="item.product_unit">/{{item.product_unit}}</text><text
											v-if="!isNull(item.service_fee) && item.service_fee_switch && item.service_fee > 0"
											style="font-size: 28rpx;">+{{item.service_fee}}{{t('服务费')}}</text>
										<text
											v-if="!isNull(item.freezemoney_price) && item.freezemoney_price>0">+{{item.freezemoney_price}}{{t('冻结资金')}}</text>
										<text v-if="item.product_type==2 && item.unit_price && item.unit_price>0"
											class="t1-m" :style="{color:t('color1')}">
											(约{{item.unit_price}}元/斤)
										</text>
										<!-- 称重商品 单价 -->
										<view class="p6" v-if="item.fwlist && item.fwlist.length>0">
											<view class="p6-m"
												:style="'background:rgba('+t('color2rgb')+',0.15);color:'+t('color2')+';'"
												v-for="(fw,fwidx) in item.fwlist" :key="fwidx">
												{{fw}}
											</view>
										</view>
									</block>
								</text>
							</view>
							<view v-if="item.price_show_type=='1' || item.price_show_type=='2'">
								<view v-if="item.is_vip == '0'">

									<text class="t1" :style="{color:t('color1')}">
										<block v-if="item.usd_sellprice">
											<text style="font-size:24rpx">$</text>{{item.usd_sellprice}}
											<view style="font-size: 28rpx;">
												<text style="font-size:20rpx;padding-right:1px">￥</text>
												<text style="font-size: 32rpx;">{{item.sell_price}}</text>
												<text v-if="item.price_show && item.price_show_text"
													style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{item.price_show_text}}</text>
											</view>
										</block>
										<block v-else>
											<text style="font-size:20rpx;padding-right:1px">￥</text>
											<text style="font-style: 32rpx;">{{item.sell_price}}</text>
										</block>
									</text>
									<view class="member flex" v-if="item.price_show_type=='2' && item.lvprice==1 ">
										<view class="member_module flex" :style="'border-color:' + t('color1')">
											<view v-if="!isNull(item.level_name) && !isEmpty(item.level_name)"
												:style="{background:t('color1')}" class="member_lable flex-y-center">
												{{item.level_name}}</view>
											<view :style="'color:' + t('color1')" class="member_value">
												￥<text style="font-size: 26rpx ;">{{item.sell_price_origin}}</text>
												<text v-if="item.price_show && item.price_show_text"
													style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{item.price_show_text}}</text>
											</view>
										</view>
									</view>
								</view>
								<view v-if="item.is_vip == '1'">
									<view class="member flex">
										<view class="member_module flex" :style="'border-color:' + t('color1')">
											<view v-if="!isNull(item.level_name) && !isEmpty(item.level_name)"
												:style="{background:t('color1')}" class="member_lable flex-y-center">
												{{item.level_name}}</view>
											<view :style="'color:' + t('color1')" class="member_value">
												￥<text style="font-size: 32rpx;">{{item.sell_price}}<text
														v-if="item.service_fee_switch && item.service_fee > 0"
														style="font-size: 28rpx;">+{{item.service_fee}}{{t('服务费')}}</text></text>
											</view>
										</view>
									</view>

									<text class="t1" :style="{color:t('color1')}">
										<block v-if="item.usd_sellprice">
											<text style="font-size:24rpx">$</text>{{item.usd_sellprice}}
											<text style="font-size: 30rpx;"><text
													style="font-size:20rpx;padding-right:1px">￥</text>
												<text
													:style="item.lvprice =='1'?'font-size:26rpx;':'font-size:32rpx;'">{{item.sell_price_origin}}</text>
											</text>
										</block>
										<block v-else>
											<text>
												<text style="font-size:20rpx;padding-right:1px"
													v-if="item.sell_price_origin">￥</text>

												<text :style="item.lvprice =='1'?'font-size:26rpx;':'font-size:32rpx;'">
													{{item.sell_price_origin}}</text>
											</text>
										</block>
									</text>

								</view>
							</view>


							<text class="t2"
								v-if="item.show_sellprice && item.market_price*1 > item.sell_price*1 && showprice == '1'">￥{{item.market_price}}</text>

							<text class="t3" v-if="item.juli">{{item.juli}}</text>
						</view>
						<view class="p2" v-if="item.xunjia_text && item.price_type == 1 && item.sell_price <= 0"
							style="height: 50rpx;line-height: 44rpx;">
							<text class="t1" :style="{color:t('color1'),fontSize:'30rpx'}">询价</text>
							<view class="lianxi" :style="{background:t('color1')}" @tap.stop="openXunjia" :data-product="item">
								{{item.xunjia_text}}
							</view>
						</view>
						<!-- 商品处显示会员价 -->
						<view v-if="item.price_show && item.price_show == 1" style="line-height: 46rpx;">
							<text style="font-size:26rpx">￥{{item.sell_putongprice}}</text>
						</view>
						<view v-if="item.priceshows && item.priceshows.length>0">
							<view v-for="(item2,index2) in item.priceshows" style="line-height: 46rpx;">
								<text style="font-size:26rpx">￥{{item2.sell_price}}</text>
								<text
									style="margin-left: 15rpx;font-size: 22rpx;font-weight: 400;">{{item2.price_show_text}}</text>
							</view>
						</view>
						<!-- 是否显示 佣金 S-->
						<view class="couponitem" v-if="showcommission == 1 && item.commission_price>0">
							<view class="f1">
								<view class="t" :style="{background:'rgba('+t('color2rgb')+',0.1)',color:t('color2')}">
									<text>{{t('佣金')}}{{item.commission_price}}{{item.commission_desc}}</text>
								</view>
							</view>
						</view>
						<!-- 是否显示 佣金 E-->
						<view class="p1" v-if="item.merchant_name"
							style="color: #666;font-size: 24rpx;white-space: nowrap;text-overflow: ellipsis;margin-top: 6rpx;height: 30rpx;line-height: 30rpx;font-weight: normal">
							<text>{{item.merchant_name}}</text></view>
						<view class="p1" v-if="item.main_business"
							style="color: #666;font-size: 24rpx;margin-top: 4rpx;font-weight: normal;">
							<text>{{item.main_business}}</text></view>
						<view class="p3" v-if="!item.no_buy_permission && item.product_type==3">
							<view class="p3-1"><text style="overflow:hidden">手工费:
									￥{{item.hand_fee?item.hand_fee:0}}</text></view>
						</view>
						<view class="p3">
							<view class="p3-1" style="flex-grow:1;text-align: left;"
								v-if="showsales=='1' && item.sales>0"><text
									style="overflow:hidden" :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor?params.salescolor:'#999'}">已售{{item.sales}}件</text></view>
							<view class="p3-1" style="flex-grow:1;text-align: left;"
								v-if="showstock=='1' && item.stock>0"><text
									style="overflow:hidden">库存{{item.stock}}</text></view>
						</view>
						<view class="p3" v-if="item.countdown" style="color: #fd4a46">预计{{item.countdown}}天到仓</view>
						<view v-if="(showsales !='1' ||  item.sales<=0) && item.main_business" style="height: 44rpx;">
						</view>
						<block v-if="!item.price_type && item.hide_cart!=true">
							<view v-if="showcart==1" class="p4"
								:style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}"
								@click.stop="openBuyDialog" :data-product="item"><text
									class="iconfont icon_gouwuche"></text></view>
							<view v-if="showcart==2" class="p4"
								:style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}"
								@click.stop="openBuyDialog" :data-product="item">
								<image :src="cartimg" class="img" /></text>
							</view>
						</block>

					</view>
				</view>
				<!-- 是否显示商家 距离 S-->
				<view class="binfo flex-bt" v-if="(showbname=='1' || showbdistance=='1') && item.binfo">
					<view class="flex-y-center">
						<block v-if="showbname=='1'">
							<image :src="item.binfo.logo" class="t1">
								<text class="t2">{{item.binfo.name}}</text>
						</block>
					</view>
					<text class="t2" v-if="showbdistance=='1' && item.binfo.distance">{{item.binfo.distance}}</text>
				</view>
				<!-- 是否显示商家 距离 E-->
			</view>
		</view>
		<dp-product-buydialog v-if="buyDialogOpen" :idfield="idfield" :product="currentProduct" :btntype="btntype" :menuindex="menuindex" @addcart="addcart" @close="closeBuyDialog"/>
		<dp-product-xunjia v-if="xunjiaOpen" :product="currentProduct" @close="closeXunjia"/>
		<loading v-if="isLoading" />
	</view>
</template>
<script>
	import ProductItemMixin from '../mixins/product-item.mixin.js';
	export default {
		mixins: [ProductItemMixin],
		props: {
			data: {},
			idfield: {
				default: 'id'
			},
			probgcolor: {
				default: '#fff'
			},
			showcommission: {
				default: '0'
			},
			showbname: {
				default: '0'
			},
			showbdistance: {
				default: '0'
			},
		}
	}
</script>
<style>
	.dp-product-item {
		margin-bottom: 12rpx;
		padding: 20rpx;
		width: 100%;
		border-bottom: 1rpx solid #f6f6f6;
	}

	.dp-product-itemlist {
		height: auto;
		position: relative;
		overflow: hidden;
		padding: 0px;
		display: flex;
		flex-wrap: wrap
	}

	.dp-product-itemlist .item {
		width: 100%;
		display: inline-block;
		position: relative;
		background: #fff;
		display: flex;
		border-radius: 10rpx;
		align-items: center;
	}

	.dp-product-itemlist .product-pic {
		width: 30%;
		height: 0;
		overflow: hidden;
		background: #ffffff;
		padding-bottom: 30%;
		position: relative;
		border-radius: 4px;
	}

	.dp-product-itemlist .product-pic .image {
		position: absolute;
		top: 0;
		left: 0;
		width: 100%;
		height: auto
	}

	.dp-product-itemlist .product-pic .saleimg {
		position: absolute;
		width: 120rpx;
		height: auto;
		top: -6rpx;
		left: -6rpx;
	}

	.dp-product-itemlist .product-info {
		width: 70%;
		padding: 6rpx 10rpx 5rpx 20rpx;
		position: relative;
	}

	.dp-product-itemlist .product-info .p1 {
		color: #323232;
		font-weight: bold;
		font-size: 28rpx;
		display: -webkit-box;
		-webkit-box-orient: vertical;
		-webkit-line-clamp: 2;
		line-height: 1.2;
		overflow: hidden;
		word-break: break-all;
	}

	.dp-product-itemlist .product-info .p2 {
		margin-top: 10rpx;
		overflow: hidden;
	}

	.dp-product-itemlist .product-info .p2 .t1 {
		font-size: 36rpx;
	}

	.dp-product-itemlist .product-info .p2 .t2 {
		margin-left: 10rpx;
		font-size: 24rpx;
		color: #aaa;
		text-decoration: line-through;
		/*letter-spacing:-1px*/
	}

	.dp-product-itemlist .product-info .p2 .t3 {
		margin-left: 10rpx;
		font-size: 24rpx;
		color: #888;
	}

	.dp-product-itemlist .product-info .p3 {
		display: flex;
		align-items: center;
		overflow: hidden;
		margin-top: 10rpx
	}

	.dp-product-itemlist .product-info .p3-1 {
		font-size: 20rpx;
		height: 30rpx;
		line-height: 30rpx;
		text-align: right;
		color: #999
	}

	.dp-product-itemlist .product-info .p4 {
		width: 48rpx;
		height: 48rpx;
		border-radius: 50%;
		position: absolute;
		display: relative;
		bottom: 6rpx;
		right: 4rpx;
		text-align: center;
	}

	.dp-product-itemlist .product-info .p4 .icon_gouwuche {
		font-size: 28rpx;
		height: 48rpx;
		line-height: 48rpx
	}

	.dp-product-itemlist .product-info .p4 .img {
		width: 100%;
		height: 100%
	}

	.dp-product-itemlist .product-info .p2 .t1-m {
		font-size: 32rpx;
		padding-left: 8rpx;
	}

	.dp-product-itemlist .product-info .p5 {
		font-size: 24rpx;
		font-weight: bold;
		margin: 6rpx 0;
	}

	.dp-product-itemlist .product-info .p6 {
		font-size: 24rpx;
		display: flex;
		flex-wrap: wrap;
		margin-top: 6rpx;
	}

	.dp-product-itemlist .product-info .p6-m {
		text-align: center;
		padding: 6rpx 10rpx;
		border-radius: 6rpx;
		margin: 6rpx;
	}

	.dp-product-itemlist .binfo {
		padding-top: 6rpx;
		display: flex;
		align-items: center;
		min-width: 0;
	}

	.dp-product-itemlist .binfo .t1 {
		width: 40rpx;
		height: 40rpx;
		border-radius: 50%;
		margin-right: 10rpx;
		flex-shrink: 0;
	}

	.dp-product-itemlist .binfo .t2 {
		color: #666;
		font-size: 26rpx;
		font-weight: normal;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	.dp-product-itemlist .couponitem {
		width: 100%;
		/* padding: 0 20rpx 20rpx 20rpx; */
		font-size: 24rpx;
		color: #333;
		display: flex;
		align-items: center;
	}

	.dp-product-itemlist .couponitem .f1 {
		flex: 1;
		display: flex;
		flex-wrap: nowrap;
		overflow: hidden
	}

	.dp-product-itemlist .couponitem .f1 .t {
		margin-right: 10rpx;
		border-radius: 3px;
		font-size: 22rpx;
		height: 40rpx;
		line-height: 40rpx;
		padding-right: 10rpx;
		flex-shrink: 0;
		overflow: hidden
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

	.member {
		padding: 5rpx 0;
	}

	.member_module {
		position: relative;
		border-radius: 8rpx;
		border: 1rpx solid #fd4a46;
		overflow: hidden;
		box-sizing: content-box;
	}

	.member_lable {
		height: 100%;
		font-size: 22rpx;
		color: #fff;
		background: #fd4a46;
		padding: 0 15rpx;
	}

	.member_value {
		padding: 0 15rpx;
		font-size: 20rpx;
		color: #fd4a46;
	}
</style>