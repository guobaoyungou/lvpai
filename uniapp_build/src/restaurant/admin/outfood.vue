<template>
<view>
	<view class="container" >
		 <view  v-if="btnshow" class="btn-add"    @tap="saoyisao">扫码出餐</view>
		<loading v-if="loading"></loading>
	</view>
	<wxxieyi></wxxieyi>
</view>
</template>

<script>
var app = getApp();
export default {
  data() {
    return {
        opt:{},
        loading:false,
        pre_url:app.globalData.pre_url,
        co:'',
        type:'',
        order:{},
		btnshow:true,
		outtype:'order',//出餐类型，order:整单出 order_goods：某个餐品出
		ogid:0,
		num:1
    };
  },
  
    onLoad: function (opt) {
        this.opt   = app.getopts(opt);
        this.co    = this.opt.co? this.opt.co:'';
        this.type  = this.opt.type;
		if(this.opt.ogid){
			this.ogid = this.opt.ogid;
		}
			
		if(this.opt.outtype){
			this.outtype = this.opt.outtype;
		}
		if(this.opt.num){
			this.num = this.opt.num;
		}
		if(this.co && this.type){
			 this.getdata();
		}
    },
	onPullDownRefresh: function () {
		this.getdata();
	},
    methods: {
        getdata: function () {
            var that = this;
			that.btnshow  = false;
            that.loading = true;
            var co       = that.co;
			var id  = that.opt.id;
			var url = 'ApiAdminRestaurantShopOrder/outfood';
			var params = {type:that.type,co:co,id:id};
			if(that.outtype =='order_goods' || that.opt.ogid > 0){
				url = 'ApiAdminRestaurantShopOrder/orderGoodsOutfood';
				params = {type:that.type,co:co,id:id,ogid:that.ogid,num:that.num};
			}
		
            app.post(url,params, function (res) {
				that.loading = false;
				if(res.status ==1){
					app.success(res.msg);
				}else{
					app.error(res.msg);
					setTimeout(function(){
							app.goback();
					},2000)
				}
				setTimeout(function() {
					that.type = '';
					that.co = '';
					that.btnshow  = true;
				}, 1000);
				return;
            });
        },
		saoyisao: function (d) {
		  var that = this;
			if(app.globalData.platform == 'h5'){
				app.alert('请使用微信扫一扫功能扫码核销');return;
			}else if(app.globalData.platform == 'mp'){
				var jweixin = require('jweixin-module');
				jweixin.ready(function () {   //需在用户可能点击分享按钮前就先调用
					jweixin.scanQRCode({
						needResult: 1, // 默认为0，扫描结果由微信处理，1则直接返回扫描结果，
						scanType: ["qrCode","barCode"], // 可以指定扫二维码还是一维码，默认二者都有
						success: function (res) {
							var content = res.resultStr; // 当needResult 为 1 时，扫码返回的结果
								var params = content.split('?')[1];

							var outparam = app.getparams('?'+params);
						
							if(outparam['type'] && outparam['type'] =='outfood'){
								//如果存在ogid 为一菜一单扫码，扫码，否则就是普通小票
									console.log(outparam,'outparam');
								if(outparam['ogid']){//一菜一码
									//去出餐
									var url = '/restaurant/admin/outfood?outtype=order_goods&'+params;
									app.goto(url);
								}else{//普通小票码 take_code_print_type 0整单出，1一菜一单出
									if(that.take_code_print_type ==0){
										var url = '/restaurant/admin/outfood?'+params;
										app.goto(url);
									}else{
										//跳转出餐列表
										app.goto('/restaurant/admin/outfoodgoods?id='+outparam['id']);
									}
								}
								return;
							}
						},
						fail:function(err){
							app.error(err.errMsg);
						}
					});
				});
			}else{
				uni.scanCode({
					success: function (res) {
						console.log(res);
						var content = res.result;
						var params = content.split('?')[1];
						
						var outparam = app.getparams('?'+params);
													
						if(outparam['type'] && outparam['type'] =='outfood'){
							//如果存在ogid 为一菜一单扫码，扫码，否则就是普通小票
								console.log(outparam,'outparam');
							if(outparam['ogid']){//一菜一码
								//去出餐
								var url = '/restaurant/admin/outfood?outtype=order_goods&'+params;
								app.goto(url);
							}else{//普通小票码 take_code_print_type 0整单出，1一菜一单出
								if(that.take_code_print_type ==0){
									var url = '/restaurant/admin/outfood?'+params;
									app.goto(url);
								}else{
									//跳转出餐列表
									app.goto('/restaurant/admin/outfoodgoods?id='+outparam['id']);
								}
							}
							return;
						}
						app.goto(url);
					},
					fail:function(err){
						app.error(err.errMsg);
					}
				});
			}
		},
	}	
};
</script>
<style>
.btn-add{width:90%;max-width:700px;margin:0 auto;height:96rpx;line-height:96rpx;text-align:center;color:#fff;font-size:30rpx;font-weight:bold;border-radius:40rpx;position: fixed;left:0px;right:0;bottom:20rpx;background-color: #4CAF50;}
</style>