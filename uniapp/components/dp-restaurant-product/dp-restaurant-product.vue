<template>
<view class="dp-product" :style="{
	background:params.background,
    borderRadius:params.bgradius+'rpx',
	margin:params.margin_y*2.2+'rpx '+params.margin_x*2.2+'rpx 0',
	padding:params.padding_y*2.2+'rpx '+params.padding_x*2.2+'rpx',
    width:'calc(100% - '+params.margin_x*2.2*2+'rpx)',
}">
    <view class="dp-product-title" v-if="params.isshowtitle==1" :style="{'margin':params.tpadding_y*2.2+'rpx '+params.tpadding_x*2.2+'rpx'}">
		<view class="dp-title" :style="{'font-size':params.titlesize*2.2+'rpx','color':params.titlecolor}">{{params.title}}</view>
		<view class="flex-y-center" @tap="goto" :data-url="params.hrefurl">
			<view class="dp-title2" :style="{'font-size':params.titlesize2*2.2+'rpx','color':params.titlecolor2}">{{params.title2}}</view>
			<image v-if="params.arrowshow==1" :src="pre_url+'/static/img/arrowright.png'" style="width:32rpx;height:32rpx"/>
		</view>
	</view> 
	<!--123排-->
	<dp-restaurant-product-item v-if="inArray(params.style,['1','2','3'])" :showstyle="params.style" :data="data" :saleimg="params.saleimg" :showname="params.showname" :showtype="params.showtype" :showprice="params.showprice" :showsales="params.showsales" :showcart="params.showcart" :cartimg="params.cartimg" idfield="proid" @buy="toBuy" :params="params" />
	<!--横排-->
	<dp-restaurant-product-itemlist v-if="params.style=='list'" :data="data" :saleimg="params.saleimg" :showname="params.showname" :showtype="params.showtype" :showprice="params.showprice" :showsales="params.showsales" :cartimg="params.showcart" idfield="proid" @buy="toBuy" :params="params" />
	<!--左右滑动-->
	<dp-restaurant-product-itemline v-if="params.style=='line'" :data="data" :saleimg="params.saleimg" :showname="params.showname" :showtype="params.showtype" :showprice="params.showprice" :showsales="params.showsales" :cartimg="params.showcart" idfield="proid" @buy="toBuy" :params="params" />
    
    <buydialog-restaurant v-if="buyDialogOpen" :proid="buyProid" :btntype="buyBtntype" @buydialogChange="closeBuyDialog" :menuindex="menuindex" :controller="params.showtype == '0' ? 'ApiRestaurantTakeaway' : 'ApiRestaurantShop'" />
	<loading v-if="loading"></loading>
</view>
</template>
<script>
    const app = getApp();
	export default {
		props: {
			menuindex:{default:-1},
			params:{},
			data:{}
		},
        data() {
            return {
                buyDialogOpen: false,
                buyProid: 0,
                buyBtntype: '0',
                loading: false,
                pre_url: app.globalData.pre_url,
            }
        },
        methods: {
            toBuy(proid) {
                this.loading = true;
                const url = this.params.showtype == '0' ? 'ApiRestaurantTakeaway/product' : 'ApiRestaurantShop/product';
                app.get(url, {id: proid}, (res) => {
                	this.loading = false;
                	if (res.status == 0) {
                		return app.alert(res.msg);
                	}
                	var product = res.product;
                    if (product.stock > 0 && product.stock_daily > product.sales_daily) {
                      if (product.freighttype!=3 && product.freighttype!=4 && (this.isNull(product.duli_buy) || product.duli_buy==0)) {
                          this.buyBtntype = '1';
                      } else if (!this.isNull(product.duli_buy) && product.duli_buy==1) {
                          this.buyBtntype = '2';
                      } else {
                          return;
                      }
                    } else {
                      return app.alert('已售罄');
                    }
                    this.buyProid = proid;
                    this.buyDialogOpen = true;
                });
            },
            closeBuyDialog() {
                this.buyProid = 0;
                this.buyDialogOpen = false;
            }
        }
	}
</script>
<style>
.dp-product{width:100%;height: auto; position: relative;overflow: hidden; padding: 0px; background: #fff;}
.dp-product-title{ display: flex; justify-content: space-between; align-items: center; }
</style>