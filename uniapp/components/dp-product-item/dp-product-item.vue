<template>
	<view style="width:100%">
		<view class="dp-product-normal-item">
			<view class="item" v-for="(item,index) in dataList"
				:style="'background:'+probgcolor+';'+(showstyle==2 ? 'border-radius:'+params.probgradius+'px;width:49%;margin-right:'+(index%2==0?'2%':0) : (showstyle==3 ? 'border-radius:'+params.probgradius+'px;width:32%;margin-right:'+(index%3!=2?'2%':0) :'border-radius:'+params.probgradius+'px;width:100%'))"
				:key="item.id" @click="toDetail(index)">
				<view class="product-pic" :style="{'margin':params.picpadding_y*2.2+'rpx '+params.picpadding_x*2.2+'rpx','box-sizing':'border-box'}">
					<image class="image" :src="item.pic" mode="widthFix" :style="{borderRadius:params && params.radius ? params.radius/2+'%' : params.proradius+'%'}" />
					<image class="saleimg" :src="saleimg" v-if="saleimg!=''" mode="widthFix" />
				</view>
				<view class="product-info">
					<view class="p1" v-if="showname == 1" :style="{'fontWeight':params.protitle_bold==1?'bold':'normal','color':params.protitle_color?params.protitle_color:'#000','fontSize':params.profontsize*2.2+'rpx','height':params.profontsize*5+'rpx'}">{{item.name}}</view>
					<view class="p5" v-if="showstyle=='1' && item.sellpoint" :style="{color:t('color2')}">
						<text>{{item.sellpoint}}</text></view>
					<view class="p5" v-if="item.showgivescore" :style="{color:t('color1')}">
						<text style="font-size: 24rpx;">赠送{{item.showgivescore}}{{t('积分')}}</text>
					</view>
					<!-- 是否显示商家 距离 佣金 S-->
					<view class="binfo flex-bt" v-if="(showbname=='1' || showbdistance=='1') && item.binfo">
						<view class="flex-y-center b1">
							<block v-if="showbname=='1'">
								<image :src="item.binfo.logo" class="t1">
									<text class="t2">{{item.binfo.name}}</text>
							</block>
						</view>
						<view class="b2 t2" v-if="showbdistance=='1' && item.binfo.distance">{{item.binfo.distance}}
						</view>
					</view>
					<view class="couponitem" v-if="showcommission == 1 && item.commission_price>0">
						<view class="f1">
							<view class="t" :style="{background:'rgba('+t('color2rgb')+',0.1)',color:t('color2')}">
								<text>{{t('佣金')}}{{item.commission_price}}{{item.commission_desc}}</text>
							</view>
						</view>
					</view>
					<!-- 是否显示商家 距离 佣金 E-->
					<block v-if="item.buyFields">
						<view class="field_buy" v-for="field in item.buyFields" :key="field.label">
							<span style="width: 80rpx">{{field.label}}：</span>
							<span>{{field.value}}</span>
						</view>
					</block>
					<view v-if="(showstyle=='2' || showstyle=='3') && item.price_type != 1 && item.show_cost == '1'"
						:style="{color:item.cost_color?item.cost_color:'#999',fontSize:'36rpx'}"><text
							style="font-size: 24rpx;">{{item.cost_tag}}</text>{{item.cost_price}}</view>
					<view class="p2">
						<view class="p2-1" v-if="item.no_buy_permission">
							<text class="t1" :style="{color:t('color1')}">{{item.gettjtip||'没有权限购买该商品'}}</text>
						</view>
						<view class="p2-1" :class="params.style=='1'?'flex-bt flex-y-center':''"
							v-if="!item.no_buy_permission && showprice != '0' && ( item.price_type != 1 || item.sell_price > 0)">
							<view v-if="showstyle=='1' && item.price_type != 1 && item.show_cost=='1'"
								:style="{color:item.cost_color?item.cost_color:'#999',fontSize:'36rpx'}"><text
									style="font-size: 24rpx;">{{item.cost_tag}}</text>{{item.cost_price}}</view>
							<view class="flex-y-center"
								v-if="(!item.show_sellprice || (item.show_sellprice && item.show_sellprice==true)) || item.usd_sellprice">
								<view class="t1" :style="{'fontWeight':params.pricebold==1?'bold':'normal','color':params.pricecolor?params.pricecolor:t('color1')}">
									<block v-if="item.usd_sellprice">
										<text style="font-size:24rpx">$</text>{{item.usd_sellprice}}
										<text style="font-size: 28rpx;"><text
												style="font-size:24rpx">￥</text>{{item.sell_price}}</text><text
											style="font-size:24rpx"
											v-if="item.product_unit">/{{item.product_unit}}</text>
										<text v-if="item.price_show && item.price_show_text"
											style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{item.price_show_text}}</text>
									</block>
									<block v-else>
										<text
											style="font-size:24rpx" >{{item.price_tag?item.price_tag:'￥'}}</text>{{item.sell_price}}
										<text v-if="item.price_show && item.price_show_text"
											style="margin: 0 15rpx;font-size: 24rpx;font-weight: 400;">{{item.price_show_text}}</text>
										<text
											v-if="!isNull(item.freezemoney_price) && item.freezemoney_price>0">+{{item.freezemoney_price}}{{t('冻结资金')}}</text>
										<text
											v-if="!isNull(item.service_fee) && item.service_fee_switch && item.service_fee > 0"
											style="font-size: 28rpx;">+{{item.service_fee}}{{t('服务费')}}</text><text
											style="font-size:24rpx"
											v-if="item.product_unit">/{{item.product_unit}}</text>
										<text
											v-if="showstyle!=3 && item.product_type==2 && item.unit_price && item.unit_price>0"
											class="t1-m" :style="{color:t('color1')}">
											(约{{item.unit_price}}元/斤)
										</text>
									</block>
									<text
										:style="{background:'rgba('+t('color1rgb')+',0.12)',color:t('color1'),fontSize:'12rpx'}"
										v-if="(showprice == '3' && item.nextmemberlevel_name) || showprice == '4'"
										class="tag_price_name"> 零售价 </text>
								</view>

								<text class="t2"
									v-if="(!item.show_sellprice || (item.show_sellprice && item.show_sellprice==true)) && item.market_price*1 > item.sell_price_origin*1 && showprice == '1'">￥{{item.market_price}}</text>
								<text class="t3" v-if="item.juli" style="color:#888;">{{item.juli}}</text>
							</view>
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
						<text style="font-size:26rpx">￥{{item.sell_putongprice}}</text>
					</view>
					<view v-if="item.priceshows && item.priceshows.length>0">
						<view v-for="(item2,index2) in item.priceshows" style="line-height: 46rpx;">
							<text style="font-size:26rpx">￥{{item2.sell_price}}</text>
							<text
								style="margin-left: 15rpx;font-size: 22rpx;font-weight: 400;">{{item2.price_show_text}}</text>
						</view>
					</view>

					<view class="p2" v-if="showprice == '3'">
						<view class="p2-1" style="height: 30rpx;line-height: 30rpx;">
							<view class="flex-y-center">
								<view class="t1" v-if="item.nextmemberlevel_price"
									style="height: 30rpx;line-height: 30rpx;text-align:center;">
									<text :style="{color:t('color2'),fontSize:'30rpx'}"><text
											style="font-size:22rpx">￥</text>{{item.nextmemberlevel_price}} </text>
									<text
										:style="{background:'rgba('+t('color1rgb')+',0.12)',color:t('color1'),fontSize:'12rpx'}"
										v-if="item.nextmemberlevel_name" class="tag_price_name">
										{{item.nextmemberlevel_name}} </text>
								</view>

							</view>
						</view>
					</view>
					<view class="p2" v-if="showprice == '4'">
						<view class="p2-1" style="height: 30rpx;line-height: 30rpx;">
							<view class="flex-y-center">
								<view class="t1" v-if="item.scoredk_price >=0"
									style="height: 30rpx;line-height: 30rpx;text-align:center;">
									<text :style="{color:t('color2'),fontSize:'30rpx'}"><text
											style="font-size:22rpx">￥</text>{{item.scoredk_price}} </text> <text
										:style="{background:'rgba('+t('color1rgb')+',0.12)',color:t('color1'),fontSize:'12rpx'}"
										class="tag_price_name"> 出厂价 </text>
								</view>
							</view>
						</view>
					</view>
					<view class="p6" v-if="item.countdown" style="color: #fd4a46">预计{{item.countdown}}天到仓</view>
					<view class="p6" v-if="showstyle=='1' && item.fwlist && item.fwlist.length>0">
						<view class="p6-m" :style="'background:rgba('+t('color2rgb')+',0.15);color:'+t('color2')+';'"
							v-for="(fw,fwidx) in item.fwlist" :key="fwidx">
							{{fw}}
						</view>
					</view>
					<view class="p1" v-if="item.merchant_name"
						style="color: #666;font-size: 24rpx;white-space: nowrap;text-overflow: ellipsis;margin-top: 6rpx;height: 30rpx;line-height: 30rpx;font-weight: normal;">
						<text>{{item.merchant_name}}</text></view>
					<view class="p1" v-if="item.main_business"
						style="color: #666;font-size: 24rpx;margin-top: 4rpx;font-weight: normal;">
						<text>{{item.main_business}}</text></view>
					<text class="p3" v-if="!item.no_buy_permission && item.product_type == 3">手工费: ￥{{item.hand_fee?item.hand_fee:0}}</text>
					<view class="p3" v-if="!item.no_buy_permission && item.product_show_costprice_fanwei">成本价￥{{item.cost_price_fanwei}}</view>
					<view class="p3" v-if="showstock=='1'">库存{{item.stock}}</view>
					<view class="p3" v-if="showsales=='1'" :style="{'fontWeight':params.salesbold==1?'bold':'normal','color':params.salescolor?params.salescolor:'#999'}">已售{{item.sales}}件</view>
					<view v-if="(showsales !='1' ||  item.sales<=0) && item.main_business" style="height: 44rpx;">
					</view>
					<view v-if="params.style=='2' && params.nowbuy == 1" @click.stop="openBuyDialog" data-btntype="2"
						:data-product="item" class="nowbuy"
						:style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}">
						立即购买
					</view>
					<view class="p4"
						:style="params.style=='2' && params.nowbuy == 1?'bottom:24rpx;background:rgba('+t('color1rgb')+',0.1);color:'+t('color1'):'background:rgba('+t('color1rgb')+',0.1);color:'+t('color1')"
						v-if="showcart==1 && !item.price_type && item.hide_cart!=true" @click.stop="openBuyDialog"
						data-btntype="1" :data-product="item"><text class="iconfont icon_gouwuche"></text></view>
					<view class="p4"
						:style="params.style=='2' && params.nowbuy == 1?'bottom:24rpx;background:rgba('+t('color1rgb')+',0.1);color:'+t('color1'):'background:rgba('+t('color1rgb')+',0.1);color:'+t('color1')"
						v-if="showcart==2 && !item.price_type && item.hide_cart!=true" @click.stop="openBuyDialog"
						data-btntype="1" :data-product="item">
						<image :src="cartimg" class="img" /></text>
					</view>
				</view>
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
			showstyle: {
				default: 2
			},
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
			}
		},
	}
</script>
<style>
	.dp-product-normal-item {
		height: auto;
		position: relative;
		overflow: hidden;
		padding: 0px;
		display: flex;
		flex-wrap: wrap
	}

	.dp-product-normal-item .item {
		display: inline-block;
		position: relative;
		margin-bottom: 12rpx;
		background: #fff;
		border-radius: 10rpx;
		overflow: hidden;
	}

	.dp-product-normal-item .product-pic {
		overflow: hidden;
		background: #ffffff;
		padding-bottom: 100%;
		position: relative;
	}

	.dp-product-normal-item .product-pic .image {
		position: absolute;
		top: 0;
		left: 0;
		width: 100%;
		height: auto
	}

	.dp-product-normal-item .product-pic .saleimg {
		position: absolute;
		width: 60px;
		height: auto;
		top: -3px;
		left: -3px;
	}

	.dp-product-normal-item .product-info {
		padding: 20rpx 20rpx;
		position: relative;
	}

	.dp-product-normal-item .product-info .p2 .t1-m {
		font-size: 32rpx;
		padding-left: 8rpx;
	}

	.dp-product-normal-item .product-info .p5 {
		font-size: 24rpx;
		font-weight: bold;
		margin: 8rpx 0;
	}

	.dp-product-normal-item .product-info .p6 {
		font-size: 24rpx;
		display: flex;
		flex-wrap: wrap;
		margin-top: 6rpx;
	}

	.dp-product-normal-item .product-info .p6-m {
		text-align: center;
		padding: 6rpx 10rpx;
		border-radius: 6rpx;
		margin: 6rpx;
	}

	.dp-product-normal-item .product-info .p1 {
		color: #323232;
		font-weight: bold;
		font-size: 28rpx;
		line-height: 1.2;
		margin-bottom: 10rpx;
		display: -webkit-box;
		-webkit-box-orient: vertical;
		-webkit-line-clamp: 2;
		overflow: hidden;
		word-break: break-all;
	}

	.dp-product-normal-item .product-info .p2 {
		display: flex;
		align-items: center;
		overflow: hidden;
		padding: 2px 0
	}

	.dp-product-normal-item .product-info .p2-1 {
		flex-grow: 1;
		flex-shrink: 1;
		height: 40rpx;
		line-height: 40rpx;
		overflow: hidden;
		white-space: nowrap
	}

	.dp-product-normal-item .product-info .p2-1 .t1 {
		font-size: 36rpx;
	}

	.dp-product-normal-item .product-info .p2-1 .t2 {
		margin-left: 10rpx;
		font-size: 24rpx;
		color: #aaa;
		text-decoration: line-through;
		/*letter-spacing:-1px*/
	}

	.dp-product-normal-item .product-info .p2-1 .t3 {
		margin-left: 10rpx;
		font-size: 22rpx;
		color: #999;
	}

	.dp-product-normal-item .product-info .p2-2 {
		font-size: 20rpx;
		height: 40rpx;
		line-height: 40rpx;
		text-align: right;
		padding-left: 20rpx;
		color: #999
	}

	.dp-product-normal-item .product-info .p3 {
		color: #999999;
		font-size: 20rpx;
		margin-top: 10rpx
	}

	.dp-product-normal-item .product-info .p4 {
		width: 52rpx;
		height: 52rpx;
		border-radius: 50%;
		position: absolute;
		display: relative;
		bottom: 10rpx;
		right: 20rpx;
		text-align: center;
	}

	.dp-product-normal-item .product-info .p4 .icon_gouwuche {
		font-size: 30rpx;
		height: 52rpx;
		line-height: 52rpx
	}

	.dp-product-normal-item .product-info .p4 .img {
		width: 100%;
		height: 100%
	}

	.bg-desc {
		color: #fff;
		padding: 10rpx 20rpx;
	}

	.dp-product-normal-item .product-info .binfo {
		padding-bottom: 6rpx;
		display: flex;
		align-items: center;
		min-width: 0;
	}

	.dp-product-normal-item .product-info .binfo .t1 {
		width: 30rpx;
		height: 30rpx;
		border-radius: 50%;
		margin-right: 10rpx;
		flex-shrink: 0;
	}

	.dp-product-normal-item .product-info .binfo .t2 {
		color: #666;
		font-size: 24rpx;
		font-weight: normal;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	.dp-product-normal-item .product-info .binfo .b2 {
		flex-shrink: 0;
	}

	.dp-product-normal-item .product-info .binfo .b1 {
		max-width: 75%;
	}

	.dp-product-normal-item .couponitem {
		width: 100%;
		/* padding: 0 20rpx 20rpx 20rpx; */
		font-size: 24rpx;
		color: #333;
		display: flex;
		align-items: center;
	}

	.dp-product-normal-item .couponitem .f1 {
		flex: 1;
		display: flex;
		flex-wrap: nowrap;
		overflow: hidden
	}

	.dp-product-normal-item .couponitem .f1 .t {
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

	.field_buy {
		line-height: 40rpx;
		border-bottom: 0;
		padding: 4rpx 0;
		word-break: break-all;
	}

	.nowbuy {
		width: 160rpx;
		line-height: 60rpx;
		text-align: center;
		border-radius: 4rpx;
		margin-top: 10rpx;
	}

	.tag_price_name {
		height: 25rpx;
		line-height: 25rpx;
		border: 0 #FF3143 solid;
		border-radius: 10rpx;
		color: #FF3143;
		padding: 0 8rpx;
		font-size: 20rpx;
		text-overflow: ellipsis;
	}
</style>