<template>
<view class="dp-product" :style="{
	background:params.background,
	margin:params.margin_y*2.2+'rpx '+params.margin_x*2.2+'rpx 0',
	padding:params.padding_y*2.2+'rpx '+params.padding_x*2.2+'rpx',
	width:'calc(100% - '+params.margin_x*2.2*2+'rpx)',
	borderRadius:params.bgradius*2.2+'rpx',
}">
	<view class="dp-product-title" v-if="params.isshowtitle==1" :style="{'margin':params.tpadding_y*2.2+'rpx '+params.tpadding_x*2.2+'rpx'}">
		<view class="dp-title" :style="{'font-size':params.titlesize*2.2+'rpx','color':params.titlecolor}">{{params.title}}</view>
		<view class="flex-y-center" @tap="goto" :data-url="params.hrefurl">
			<view class="dp-title2" :style="{'font-size':params.titlesize2*2.2+'rpx','color':params.titlecolor2}">{{params.title2}}</view>
			<image :src="pre_url+'/static/img/arrowright.png'"  style="width:32rpx;height:32rpx" v-if="params.arrowshow==1"/>
		</view>
	</view>
	<!--123排-->
	<dp-product-item v-if="inArray(params.style,['1','2','3'])" :showstyle="params.style" :data="data" :saleimg="params.saleimg" :showname="params.showname" :showprice="params.showprice" :showcost="params.showcost" :showsales="params.showsales" :showcart="params.showcart" :showbname="params.showbname" :showbdistance="params.showbdistance" :showcommission="params.showcommission" :cartimg="params.cartimg" idfield="proid" :menuindex="menuindex" :probgcolor="params.probgcolor" :params="params"/>
	<!--横排-->
	<dp-product-itemlist v-if="params.style=='list'" :data="data" :saleimg="params.saleimg" :showname="params.showname" :showprice="params.showprice" :showcost="params.showcost" :showsales="params.showsales" :showcart="params.showcart" :showbname="params.showbname" :showbdistance="params.showbdistance" :showcommission="params.showcommission" :cartimg="params.cartimg" idfield="proid" :menuindex="menuindex" :probgcolor="params.probgcolor" :params="params"/>
	<!--左右滑动-->
	<dp-product-itemline v-if="params.style=='line'" :data="data" :saleimg="params.saleimg" :showname="params.showname" :showprice="params.showprice" :showcost="params.showcost" :showsales="params.showsales" :showcart="params.showcart" :cartimg="params.cartimg" idfield="proid" :menuindex="menuindex" :probgcolor="params.probgcolor" :params="params"/>
	<!--瀑布流-->
	<dp-product-waterfall v-if="params.style=='waterfall'" :data="data" :saleimg="params.saleimg" :showname="params.showname" :showprice="params.showprice" :showcost="params.showcost" :showsales="params.showsales" :showcart="params.showcart" :showstock="params.showstock" :showbname="params.showbname" :showbdistance="params.showbdistance" :showcommission="params.showcommission" :showcoupon="params.showcoupon"  :cartimg="params.cartimg" idfield="proid" :menuindex="menuindex" :probgcolor="params.probgcolor" :params="params"/>
	<!-- 营销横排 --> <!-- 佣金横排 -->
	<dp-product-yx-itemlist v-if="inArray(params.style,['yxlist','yjlist'])" :data="data" :saleimg="params.saleimg" :showname="params.showname" :showprice="params.showprice" :showcost="params.showcost" :showsales="params.showsales" :showcart="params.showcart" :showbname="params.showbname" :showbdistance="params.showbdistance" :showcommission="params.showcommission" :cartimg="params.cartimg" idfield="proid" :menuindex="menuindex" :probgcolor="params.probgcolor" :params="params"/>
</view>
</template>
<script>
	var app = getApp();
	export default {
		data(){
			return {
				timer:null,
				pre_url:app.globalData.pre_url,
			}
		},
		props: {
			menuindex:{default:-1},
			params:{},
			data:{}
		},
		mounted(){
			this.updateCountdown();
			this.timer = setInterval(this.updateCountdown, 60000);
		},
		beforeDestroy(){
			clearInterval(this.timer);
		},
		watch: {
			data: function(newVal, oldVal) {
				this.updateCountdown();
			}
		},
		methods: {
			updateCountdown:function(){
				var that = this;
				var now = new Date().getTime();
				if(that.data && that.data.length > 0){
					that.data.forEach((item, index) => {
						var reach_days = item.product_reach_days || (item.product ? item.product.product_reach_days : '');
						if(reach_days){
							var targetDate = 0;
							var str = String(reach_days);
							if(str.match(/^\d+$/)){
								var timestamp = parseInt(str);
								if(timestamp < 100000000000){ // Seconds
									 targetDate = timestamp * 1000;
								}else{
									 targetDate = timestamp;
								}
							} else {
								// Assume date string
								targetDate = new Date(str.replace(/-/g, '/')).getTime();
							}
							if(!isNaN(targetDate)){
								var diff = targetDate - now;
								if(diff > 0){
									var days = Math.floor(diff / (1000 * 60 * 60 * 24));
									var hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
									var minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
									//var str = days + '天' + hours + '时' + minutes + '分';
									var str = days;
									that.$set(item, 'countdown', str);
								}else{
									that.$set(item, 'countdown', '');
								}
							}
						}
					})
				}
			}
		}
	}
</script>
<style>
.dp-product{width:100%;height: auto; position: relative;overflow: hidden; padding: 0px; background: #fff;}
.dp-product-title{ display: flex; justify-content: space-between; align-items: center; }
</style>