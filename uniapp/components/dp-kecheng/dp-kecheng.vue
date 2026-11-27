<template>
<view class="dp-product" :style="{
	background:params.background,
	borderRadius:params.bgradius+'rpx',
	margin:params.margin_y*2.2+'rpx '+params.margin_x*2.2+'rpx 0',
	padding:params.padding_y*2.2+'rpx '+params.padding_x*2.2+'rpx',
	width:'calc(100% - '+params.margin_x*2.2*2+'rpx)'
}">
	<view class="dp-kecheng-title" v-if="params.isshowtitle==1" :style="{'margin':params.tpadding_y*2.2+'rpx '+params.tpadding_x*2.2+'rpx'}">
		<view class="dp-title" :style="{'font-size':params.titlesize*2.2+'rpx','color':params.titlecolor}">{{params.title}}</view>
		<view class="flex-y-center" @tap="goto" :data-url="params.hrefurl">
			<view class="dp-title2" :style="{'font-size':params.titlesize2*2.2+'rpx','color':params.titlecolor2}">{{params.title2}}</view>
			<image v-if="params.arrowshow==1" :src="pre_url+'/static/img/arrowright.png'" style="width:32rpx;height:32rpx"/>
		</view>
	</view> 
	<!--123排-->
	<dp-kecheng-item v-if="inArray(params.style,['1','2','3'])" :params="params" :data="data" idfield="proid" @buy="buy" />
	<!--横排-->
	<dp-kecheng-itemlist v-if="params.style=='list'" :params="params" :data="data" idfield="proid" @buy="buy" />
	<loading v-if="loading"></loading>
</view>
</template>
<script>
    const app = getApp()
	export default {
		props: {
			params:{},
			data:{}
		},
        data() {
            return {
                loading: false,
                pre_url: app.globalData.pre_url,
            }
        },
        methods: {
            buy(id) {
                this.loading = true;
                uni.getSystemInfo({
                	success: (res) => {
                        const osName = res.osName;
                        app.get('ApiKecheng/detail', {id: id}, (res) => {
                            const kechengset = res.kechengset;
                            if(osName == 'ios' && !kechengset.ios_canbuy){
                                this.loading = false;
                                return app.alert(kechengset.ios_tip);
                            }
                            
                            //购买
                            app.post('ApiKecheng/createOrder', {
                                kcid: id,
                                hostSDKVersion:res.hostSDKVersion,
                                osVersion:res.osVersion
                            }, (res) => {
                                this.loading = false;
                                if (res.status == 0) {
                                    return app.error(res.msg);
                                }
                                app.goto('/pagesM/pay/pay?id=' + res.payorderid);
                            });
                        });
                	}
                })
            }
        }
	}
</script>
<style>
.dp-product{width:100%;height: auto; position: relative;overflow: hidden; padding: 0px; background: #fff;}
.dp-kecheng-title{ display: flex; justify-content: space-between; align-items: center; }
</style>