<template>
<view class="container">
	<block v-if="isload">
		<block v-if="cartlist.length>0">
			<view class="cartmain">
				<block v-for="(item, index) in cartlist" :key="item.bid">
					<view class="item">
						<view class="btitle">
							<view class="flex flex-xy-center click-radio" @tap.stop="changeradio" :data-index="index" >
								<view class="radio" :style="item.checked ? 'background:'+t('color1')+';border:0' : ''">
									<image class="radio-img" :src="pre_url+'/static/img/checkd.png'"/>
								</view>
							</view>
							<view class="btitle-name" v-if="item.business" @tap="goto" :data-url="item.bid==0?indexurl:'/pagesExt/business/index?id=' + item.business.id">{{item.business.name}}</view>
							<view class="flex1"> </view>
							<view class="btitle-del" @tap="cartdeleteb" :data-bid="item.bid"><image class="img" :src="pre_url+'/static/img/del.png'"/><text style="margin-left:10rpx">删除</text></view>
						</view>
            <!-- 购物满减提示条 -->
            <block v-if="cartTipShow && manjianDateArr[item.bid] && manjianDateArr[item.bid].content">
              <view class="cart-tip" @tap="gotoManjian" :data-bid="item.bid" :data-url="cartTipLinkUrl" :data-linkt="manjianDateArr[item.bid].linkText">
                <view class="cart-tip-left">
                  <text class="cart-tip-left-label">{{cartTipLabel}}</text>
                  <text class="cart-tip-left-content">{{manjianDateArr[item.bid].content}}</text>
                </view>
                <view class="cart-tip-right" v-if="manjianDateArr[item.bid].linkText == '去凑单'">
                  <text class="cart-tip-right-link">{{manjianDateArr[item.bid].linkText}}</text>
                </view>
              </view>
            </block>
						<view class="content" v-for="(item2,index2) in item.prolist" @tap="goto" :data-url="'/pagesM/shop/product?id=' + item2.product.id" :key="index2">
							<view class="flex flex-xy-center click-radio"  @tap.stop="changeradio2" :data-index="index" :data-index2="index2">
								<view class="radio" :style="item2.checked ? 'background:'+t('color1')+';border:0' : ''">
									<image class="radio-img" :src="pre_url+'/static/img/checkd.png'"/>
								</view>
							</view>
							<view class="proinfo" :style="(item.prolist).length == index2+1 ? 'border:0' : ''">
								<image :src="item2.guige.pic?item2.guige.pic:item2.product.pic" class="img"/>
								<view class="detail">
									<view class="title"><text>{{item2.product.name}}</text></view>
									<view class="desc"><text>{{item2.guige.name}}</text></view>
                  <view class="desc" v-if="!item2.product.no_buy_permission && item2.product.product_type==3"><text>手工费:￥{{item2.guige.hand_fee}}</text></view>
                  <view class="desc" v-if="!item2.product.no_buy_permission && set.product_show_costprice_fanwei==1"><text>成本:￥{{item2.guige.cost_price}}</text></view>
									<view class="price" :style="{color:t('color1')}">
										<block v-if="item2.product.no_buy_permission">{{item2.product.gettjtip||'没有权限购买该商品'}}</block>
										<block v-else>
										<view v-if="!isNull(item2.product.service_fee_switch) && !isNull(item2.guige.service_fee) && item2.product.service_fee_switch == 1 && item2.guige.service_fee > 0" style="line-height: initial;font-size: 26rpx;">
											<text style="display: block;"><text style="font-size:24rpx">￥</text>{{item2.guige.sell_price}}</text>
											<text style="display: block;">+{{item2.guige.service_fee}}{{t('服务费')}}</text>
										</view>
										<view v-else>
											<text style="font-size:24rpx">￥</text>{{item2.guige.sell_price}}
										</view>
										</block>
								
									</view>
									
									<view class="addnum">
										<view class="minus" @tap.stop="gwcminus" :data-index="index" :data-index2="index2" :data-cartid="item2.id" :data-num="item2.num" :data-limit_start="item2.product.limit_start" :data-limit_start_guige="item2.guige.limit_start"><image class="img" :src="pre_url+'/static/img/cart-minus.png'" /></view>
										<input class="input" @tap.stop="" type="number" :value="item2.num" @blur="gwcinput" :data-max="item2.guige.store_nums" :data-index="index" :data-index2="index2" :data-cartid="item2.id" :data-num="item2.num" :data-limit_start="item2.product.limit_start" :data-limit_start_guige="item2.guige.limit_start"></input>
										<view class="plus" @tap.stop="gwcplus" :data-index="index" :data-index2="index2" :data-max="item2.guige.store_nums" :data-num="item2.num" :data-cartid="item2.id" :data-limit_start="item2.product.limit_start" :data-limit_start_guige="item2.guige.limit_start"><image class="img" :src="pre_url+'/static/img/cart-plus.png'"/></view>
									</view>
								</view>
								<view class="prodel" @tap.stop="cartdelete" :data-cartid="item2.id"><image class="prodel-img" :src="pre_url+'/static/img/del.png'"/></view>
							</view>
						</view>
					</view>
				</block>
			</view>
		</block>
        
		<block v-if="cartlist.length<=0">
			<view class="data-empty">
				<image :src="pre_url+'/static/img/cartnull.png'" class="data-empty-img" style="width:120rpx;height:120rpx"/>
				<view class="data-empty-text" style="margin-top:20rpx;font-size:24rpx">购物车空空如也~</view>
				<view style="width:400rpx;border:0;height:80rpx;line-height:80rpx;margin:40rpx auto;border-radius:6rpx;color:#fff" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}" @tap="goto" :data-url="indexurl" data-opentype="reLaunch">去选购</view>
			</view>
		</block>
	</block>
	<view v-if="tjdatalist.length > 0">
		<view class="xihuan">
			<view class="xihuan-line"></view>
			<view class="xihuan-text">
				<image :src="pre_url+'/static/img/xihuan.png'" class="img"/>
				<text class="txt">为您推荐</text>
			</view>
			<view class="xihuan-line"></view>
		</view>
		<view class="prolist">
			<dp-product-item :data="tjdatalist" @addcart="addcart" :menuindex="menuindex" :showsales="set.hide_sales?0:1"></dp-product-item>
		</view>
	</view>

	<loading v-if="loading"></loading>
	<block v-if="cartlist.length>0">
	<view style="height:auto;position:relative">
		<view style="width:100%;height:110rpx"></view>
		<view class="footer flex" :class="menuindex>-1?'tabbarbot':'notabbarbot'">
			<view @tap.stop="changeradioAll" class="radio" :style="allchecked ? 'background:'+t('color1')+';border:0' : ''"><image class="radio-img" :src="pre_url+'/static/img/checkd.png'"/></view>
			<view @tap.stop="changeradioAll" class="text0">全选（{{selectedcount}}）</view>
			<view class="flex1"></view>
			<view class="text1">合计：</view>
			<block v-if="noBuyTip">
				<view class="text2">{{noBuyTip}}</view>
			</block>
			<block  v-else-if="showprice_dollar">
				<view class="text2" style="font-size: 32rpx;"><text style="font-size:20rpx">$</text>{{usdtotalprice}}</view>
				<view class="text3" ><text style="font-size:18rpx">￥</text>{{totalprice}}</view>
			</block>
			<block v-else-if="allservice_fee > 0">
				<view class="text2">
					<view class="text3"><text style="font-size:18rpx">￥</text>{{totalprice}}</view>
					<view class="text3"><text style="font-size:18rpx">+</text>{{allservice_fee}}{{t('服务费')}}</view>
				</view>
			</block>
			<block v-else>
				<view class="text2"><text style="font-size:20rpx">￥</text>{{totalprice}}</view>
			</block>
			<block v-if="set && set.share_cart == 1 && getplatform() != 'h5'">
				<view class="op" :style="{background:'linear-gradient(-90deg,'+t('color2')+' 0%,rgba('+t('color2rgb')+',0.8) 100%)',width:'120rpx',marginLeft:'15rpx',padding:'0 20rpx'}" @tap="goto" :data-url="'/pagesD/shop/sharecart'">分享</view>
				<view class="op" :style="{background:'linear-gradient(-90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)',width:'145rpx',marginLeft:'10rpx'}" @tap="toOrder">去结算</view>
			</block>
			<block v-else>
				<view class="op" :style="{background:'linear-gradient(-90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}" @tap="toOrder">去结算</view>
			</block>
		</view>
	</view>
	</block>
	<dp-tabbar :opt="opt" @getmenuindex="getmenuindex"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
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
      isload: false,
			menuindex:-1,
			pre_url:app.globalData.pre_url,
			indexurl:app.globalData.indexurl,
			cartlist:[],
			tjdatalist:[],
      totalprice: '0.00',
      selectedcount: 0,
			allchecked:true,
			showprice_dollar:false,
			usdrate:0,
			usdtotalprice:0,
			show_service_fee:false,
			allservice_fee:0 ,//总服务费
			set:{},
      cartTipShow: false,//购物满减
      cartTipLabel: '',
      manjianDateArr: {},
      cartTipLinkUrl: ''
    };
  },
  
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
  },
	onShow:function(){
    if(app.globalData.platform=='wx' && app.globalData.hide_home_button==1){
      uni.hideHomeButton();
    }
		this.getdata();
	},
	onPullDownRefresh: function () {
		this.getdata();
	},
  computed: {
    //无购买权限价格显示 定制：购物车中存在无购买权限商品时，合计显示提示文案
    noBuyTip: function (){
			var cartlist = this.cartlist;
			for(var i in cartlist){
				for(var j in cartlist[i].prolist){
					var pro = cartlist[i].prolist[j];
					if(pro.product && pro.product.no_buy_permission){
						return pro.product.gettjtip || '没有权限购买该商品';
					}
				}
			}
			return '';
		}
  },
  methods: {
    getdata: function (){
			var that = this;
			var bid = that.opt.bid ? that.opt.bid : '';
			if(bid){
				that.indexurl = '/pagesExt/business/index?id='+bid;
			}
			//如果设置过地域限制【定位模式下】
			var locationCache =  that.checkLocationCache();
			that.loading = true;
        app.get('ApiShop/cart', {bid:bid,latitude:locationCache.latitude,longitude:locationCache.longitude,area:locationCache.area,mendian_id:locationCache.mendian_id}, function (res) {
						that.loading = false;
            that.cartlist = res.cartlist;
            that.tjdatalist = res.tjdatalist;

						if(res.share_cart){
							that.share_cart = 1;
						}
            that.cartTipShow = res.cartTipShow || false;
						that.showprice_dollar = res.price_dollar
						that.usdrate = res.usdrate
						that.set = res.set;
						that.calculate();
						that.loaded();
      });
    },
		checkLocationCache:function(){
			var that  = this
			var locationCache = app.getLocationCache();
			if(!locationCache.latitude){
				locationCache.latitude = ''
			}
			if(!locationCache.longitude){
				locationCache.longitude = ''
			}
			if(!locationCache.mendian_id){
				locationCache.mendian_id = 0
			}
			if(!locationCache.area){
				locationCache.area = ''
			}
			if(locationCache && locationCache.area){
				var area = '';
				var areaArr = locationCache.area.split(',');
				var showlevel = locationCache.showlevel?locationCache.showlevel:2
				if(showlevel==1 && areaArr.length>0){
					area = areaArr[0]
				}else if(showlevel==2 && areaArr.length>1){
					area = areaArr[0] + ','+areaArr[1]
				}else if(showlevel==3 && areaArr.length>2){
					area = areaArr[0] + ','+areaArr[1] + ','+areaArr[2]
				}
				locationCache.area = area;
			}
			return locationCache;
		},
    calculate: function () {
      var that = this;
      var cartlist = that.cartlist;
      var ids = [];
      var totalprice = 0.00;
	    var totalservicefee = 0.00;
      var selectedcount = 0;
      var manjianDate = {};
			for(var i in cartlist){
        var sdsd = '';
					for(var j in cartlist[i].prolist){
							if(cartlist[i].prolist[j].checked){
									ids.push(cartlist[i].prolist[j].id);
									var thispro = cartlist[i].prolist[j];
									totalprice += thispro.guige.sell_price * thispro.num;
									selectedcount += thispro.num;
									if(!app.isNull(thispro.product.service_fee_switch) && thispro.product.service_fee_switch == 1){
										totalservicefee += thispro.guige.service_fee * thispro.num;
									}

                  sdsd += thispro.product.id+'-'+thispro.guige.sell_price * thispro.num +',';
                  manjianDate[cartlist[i].bid] = sdsd;
							}
					}
			}
      that.totalprice = totalprice.toFixed(2);
			that.allservice_fee = totalservicefee.toFixed(2);
			if(that.showprice_dollar && that.usdrate){
					that.usdtotalprice = (totalprice/that.usdrate).toFixed(2);
			}

      //计算满减
      if(that.cartTipShow){
        that.changeManjian(manjianDate);
      }

      that.selectedcount = selectedcount;
    },
    changeManjian: function (manjianDate) {
      var that = this;
      app.post('ApiShop/getManjian', {manjianDate:manjianDate}, function (res) {
        if(res.status == 1){
          var resData = res.mjdata;
          that.manjianDateArr = resData.manjianDateArr || {};
          that.cartTipLabel = resData.label || '';
          that.cartTipLinkUrl = resData.linkUrl || '';
        }
      });
    },
    gotoManjian:function (e){
      var url = e.currentTarget.dataset.url;
      var bid = e.currentTarget.dataset.bid;
      var linkt = e.currentTarget.dataset.linkt;
      if(linkt == '去逛逛'){
        return;
      }
      app.goto(url+"?bid="+bid);
    },
    changeradio: function (e) {
        var that = this;
        var index = e.currentTarget.dataset.index;
        var cartlist = that.cartlist;
        var checked = cartlist[index].checked;
        if(checked){
            cartlist[index].checked = false;
        }else{
            cartlist[index].checked = true;
        }
        for(var i in cartlist[index].prolist){
            cartlist[index].prolist[i].checked = cartlist[index].checked;
        }
        that.cartlist = cartlist;

        that.calculate();
    },
		
    changeradio2: function (e) {
        var that = this;
        var index = e.currentTarget.dataset.index;
        var index2 = e.currentTarget.dataset.index2;
        var cartlist = that.cartlist;
        var checked = cartlist[index].prolist[index2].checked;
        if(checked){
          cartlist[index].prolist[index2].checked = false;
        }else{
          cartlist[index].prolist[index2].checked = true;
        }
        var isallchecked = true;
        for(var i in cartlist[index].prolist){
          if(cartlist[index].prolist[i].checked == false){
            isallchecked = false;
          }
        }
        if(isallchecked){
          cartlist[index].checked = true;
        }else{
          cartlist[index].checked = false;
        }
        that.cartlist = cartlist;

        that.calculate();
    },
		changeradioAll:function(){
            var that = this;
			var cartlist = that.cartlist;
			var allchecked = that.allchecked
			for(var i in cartlist){
				cartlist[i].checked = allchecked ? false : true;
				for(var j in cartlist[i].prolist){
					cartlist[i].prolist[j].checked = allchecked ? false : true;
				}
			}
			that.cartlist = cartlist;

			that.allchecked = allchecked ? false : true;
            that.calculate();
		},
        cartdelete: function (e) {
            var that = this;
            var id = e.currentTarget.dataset.cartid;
            app.confirm('确定要从购物车移除吗?', function () {
                app.post('ApiShop/cartdelete', {id: id}, function (data) {
                    app.success(data.msg);
                    if(data.status == 1){
                        setTimeout(function () {
                          that.getdata();
                        }, 1000);
                    }
                });
            });
        },
		cartdeleteb:function(e){
            var that = this;
            var bid   = e.currentTarget.dataset.bid;

            app.confirm('确定要从购物车移除吗?', function () {
                app.post('ApiShop/cartdelete', {bid: bid}, function (data) {
                    app.success('操作成功');
                    setTimeout(function () {
                        that.getdata();
                    }, 1000);
                });
            });
        },
    toOrder: function () {
        var that = this;
        var cartlist = that.cartlist;
        var ids = [];
        var prodata = [];

        //订单总金额限制
        if(that.set && that.set.totalprice_limit && that.set.totalprice_limit > 0 && that.set.totalprice_limit != that.totalprice){
          app.alert(that.set.totalprice_limit_text);
          return;
        }

        for(var i in cartlist){
            for(var j in cartlist[i].prolist){
                if(cartlist[i].prolist[j].checked){
					var thispro = cartlist[i].prolist[j];
					var tmpprostr = thispro.product.id + ',' + thispro.guige.id + ',' + thispro.num;
					if(thispro.glassrecord){
						tmpprostr += ',' + thispro.glassrecord.id
					}	
					prodata.push(tmpprostr);
                }
            }
        }
        var jldata = [];
		for(var i in cartlist){
		    for(var j in cartlist[i].prolist){
		        if(cartlist[i].prolist[j].checked){
					var thispro = cartlist[i].prolist[j];	
					var jldatastr = thispro.jldata;
					var jl = [];
					if(jldatastr){
						jl = JSON.parse(jldatastr)
					}
					jldata.push(jl);
		        }
		    }
		}
        if (prodata == undefined || prodata.length == 0) {
            app.error('请先选择产品');
            return;
        }
		var tourl = '/pagesM/shop/buy?prodata=' + prodata.join('-');
		if(jldata.length >0){
			tourl +='&jldata='+JSON.stringify(jldata);
		}
        app.goto(tourl);
    },
    //加
    gwcplus: function (e) {
        var index  = parseInt(e.currentTarget.dataset.index);
        var index2 = parseInt(e.currentTarget.dataset.index2);
        var cartid = e.currentTarget.dataset.cartid;
        
        var num = parseInt(e.currentTarget.dataset.num);
        var maxnum = parseInt(e.currentTarget.dataset.max);
        if (num >= maxnum) {
            app.error('库存不足');
            return;
        }
        var cartlist = this.cartlist;
        cartlist[index].prolist[index2].num++;
        this.cartlist = cartlist

        
        this.calculate();
        var that = this;
        app.post('ApiShop/cartChangenum', {id: cartid,num: num + 1}, function (data){
            if (data.status == 1) {
                 //that.getdata();
            }else if(data.status==2){
							app.error(data.msg);
							cartlist[index].prolist[index2].num = data.num;
						} else {
                app.error(data.msg);
                cartlist[index].prolist[index2].num--;
            }
        });
    },
    //减
    gwcminus: function (e) {
        var index = parseInt(e.currentTarget.dataset.index);
        var index2 = parseInt(e.currentTarget.dataset.index2);
        var cartid = e.currentTarget.dataset.cartid;
        
        var num = parseInt(e.currentTarget.dataset.num);
        if (num == 1) return;
        var maxnum = parseInt(e.currentTarget.dataset.max);
        var limit_start = parseInt(e.currentTarget.dataset.limit_start);
        var limit_start_guige = parseInt(e.currentTarget.dataset.limit_start_guige);
        if(limit_start_guige > 0 && num <= limit_start_guige){
          app.error('该商品规格'+limit_start_guige+'件起售');
          return;
        }
        if(limit_start > 0 && num <= limit_start){
          app.error('该商品'+limit_start+'件起售');
          return;
        }
        var cartlist = this.cartlist;
        cartlist[index].prolist[index2].num--;
        this.cartlist = cartlist
        this.calculate();


        var that = this;
        app.post('ApiShop/cartChangenum', {id: cartid,num: num - 1}, function (data) {
        if (data.status == 1) {
            //that.getdata();
        } else {
            app.error(data.msg);
            cartlist[index].prolist[index2].num++;
        }
      });
    },
    //输入
    gwcinput: function (e) {

        var index = parseInt(e.currentTarget.dataset.index);
        var index2 = parseInt(e.currentTarget.dataset.index2);
        var maxnum = parseInt(e.currentTarget.dataset.max);
        var cartid = e.currentTarget.dataset.cartid;
        var num = e.currentTarget.dataset.num;
        var newnum = parseInt(e.detail.value);
        if (num == newnum) return;
        if (newnum < 1) {
            app.error('最小数量为1');
            return;
        }

        var limit_start = parseInt(e.currentTarget.dataset.limit_start);
        var limit_start_guige = parseInt(e.currentTarget.dataset.limit_start_guige);
        if(limit_start_guige > 0 && newnum < limit_start_guige){
            app.error('该商品规格'+limit_start_guige+'件起售');
            return;
        }
        if(limit_start > 0 && newnum < limit_start){
            app.error('该商品'+limit_start+'件起售');
            return;
        }
        if (newnum > maxnum) {
            app.error('库存不足');
            return;
        }
        var cartlist = this.cartlist;
        cartlist[index].prolist[index2].num = newnum;
        this.cartlist = cartlist
        this.calculate();

        var that = this;
        app.post('ApiShop/cartChangenum', {id: cartid,num: newnum}, function (data) {
            if (data.status == 1) {
                //that.getdata();
            }else if(data.status==2){
							app.error(data.msg);
							cartlist[index].prolist[index2].num = data.num;
						} else {
                app.error(data.msg);
            }
        });
    },
    addcart:function(){
        this.getdata();
    }
  }
};
</script>
<style>
.container{height:100%}
.cartmain .item {width: 94%;margin:20rpx 3%;background: #fff;border-radius:20rpx;padding:30rpx 3% 30rpx 1%;}
.cartmain .item .click-radio{width: 64rpx;height: 64rpx;margin-right: 15rpx;border-radius: 50%;}
.cartmain .item .radio{flex-shrink:0;width: 32rpx;height: 32rpx;background: #FFFFFF;border: 2rpx solid #BFBFBF;border-radius: 50%;}
.cartmain .item .radio .radio-img{width:100%;height:100%}

.cartmain .item .btitle{width:100%;display:flex;align-items:center;margin-bottom:30rpx}
.cartmain .item .btitle-name{color:#222222;font-weight:bold;font-size:28rpx;}
.cartmain .item .btitle-del{display:flex;align-items:center;color:#999999;font-size:24rpx;}
.cartmain .item .btitle-del .img{width:24rpx;height:24rpx}

.cartmain .item .content {width:100%;position: relative;display:flex;align-items:center;}
.cartmain .item .content .proinfo{flex:1;display:flex;padding:20rpx 0;border-bottom:1px solid #f2f2f2}
.cartmain .item .content .proinfo .img {width: 176rpx;height: 176rpx;}
.cartmain .item .content .detail {flex:1;margin-left:20rpx;height: 176rpx;position: relative;}
.cartmain .item .content .detail .title {color: #222222;font-weight:bold;font-size:28rpx;line-height:34rpx;margin-bottom:0;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;height:68rpx;word-break: break-all;}
.cartmain .item .content .detail .desc {margin-top:0rpx;height: auto;color: #999;overflow: hidden;font-size: 20rpx;}
.cartmain .item .content .detail .desc text{width: 350rpx;display: block;display: -webkit-box;-webkit-box-orient: vertical;-webkit-line-clamp: 2;overflow: hidden;}
.cartmain .item .content .prodel{width:24rpx;height:24rpx;position:absolute;top:90rpx;right:0}
.cartmain .item .content .prodel-img{width:100%;height:100%}
.cartmain .item .content .price{margin-top:10rpx;height:60rpx;line-height:60rpx;font-size:32rpx;font-weight:bold;display:flex;align-items:center}
.cartmain .item .content .addnum {position: absolute;right: 0;bottom:0rpx;font-size: 30rpx;color: #666;width:auto;display:flex;align-items:center}
.cartmain .item .content .addnum .plus {width:65rpx;height:48rpx;background:#F6F8F7;display:flex;align-items:center;justify-content:center}
.cartmain .item .content .addnum .minus {width:65rpx;height:48rpx;background:#F6F8F7;display:flex;align-items:center;justify-content:center}
.cartmain .item .content .addnum .img{width:24rpx;height:24rpx}
.cartmain .item .content .addnum .i {padding: 0 20rpx;color:#2B2B2B;font-weight:bold;font-size:24rpx}
.cartmain .item .content .addnum .input{flex:1;width:50rpx;border:0;text-align:center;color:#2B2B2B;font-size:24rpx;margin: 0 15rpx;}

.cartmain .item .bottom{width: 94%;margin: 0 3%;border-top: 1px #e5e5e5 solid;padding: 10rpx 0px;overflow: hidden;color: #ccc;display:flex;align-items:center;justify-content:flex-end}
.cartmain .item .bottom .f1{display:flex;align-items:center;color:#333}
.cartmain .item .bottom .f1 image{width:40rpx;height:40rpx;border-radius:4px;margin-right:4px}
.cartmain .item .bottom .op {border: 1px #ff4246 solid;border-radius: 10rpx;color: #ff4246;padding: 0 10rpx;height: 46rpx;line-height: 46rpx;margin-left: 10rpx;}

.footer {width: 100%;background: #fff;margin-top: 5px;position: fixed;left: 0px;bottom: 0px;z-index:8;display:flex;align-items:center;padding:0 20rpx;border-top:1px solid #EFEFEF}
.footer .radio{flex-shrink:0;width: 32rpx;height: 32rpx;background: #FFFFFF;border: 2rpx solid #BFBFBF;border-radius: 50%;margin-right:10rpx}
.footer .radio .radio-img{width:100%;height:100%}
.footer .text0{color:#666666;font-size:24rpx;}
.footer .text1 {height: 110rpx;line-height: 110rpx;color:#444;font-weight:bold;font-size:24rpx;}
.footer .text2 {color: #F64D00;font-size: 36rpx;font-weight:bold}
.footer .text3 {color: #F64D00;font-size: 28rpx;font-weight:bold}
.footer .op{width: 216rpx;height: 80rpx;line-height:80rpx;border-radius: 6rpx;font-weight:bold;color:#fff;font-size:28rpx;text-align:center;margin-left:30rpx}

.xihuan{height: auto;overflow: hidden;display:flex;align-items:center;width:100%;padding:12rpx 160rpx}
.xihuan-line{height: auto; padding: 0; overflow: hidden;flex:1;height:0;border-top:1px solid #eee}
.xihuan-text{padding:0 32rpx;text-align:center;display:flex;align-items:center;justify-content:center}
.xihuan-text .txt{color:#111;font-size:30rpx}
.xihuan-text .img{text-align:center;width:36rpx;height:36rpx;margin-right:12rpx}

.prolist{width: 100%;height:auto;padding: 8rpx 20rpx;}

.data-empty {width: 100%; text-align: center; padding-top:100rpx;padding-bottom:100rpx}
.data-empty-img{ width: 300rpx; height: 300rpx; display: inline-block; }
.data-empty-text{ display: block; text-align: center; color: #999999; font-size:32rpx; width: 100%; margin-top: 30rpx; }

.cart-tip {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 16rpx 24rpx;
  background-color: #fef7f0;
  border-radius: 12rpx;
  margin: 0 0 20rpx 10rpx;
  font-size: 24rpx;
  box-shadow: 0 2rpx 8rpx rgba(0,0,0,0.05);
}
.cart-tip-left {
  display: flex;
  align-items: center;
}
.cart-tip-left-label {
  color: #ff672b;
  font-size: 24rpx;
  font-weight: bold;
  margin-right: 10rpx;
  padding: 2rpx 8rpx;
  background-color: #fff0e6;
  border-radius: 4rpx;
}
.cart-tip-left-content {
  color: #333;
  font-size: 24rpx;
  font-weight: normal;
  line-height: 1.4;
}
.cart-tip-right {
  color: #ff672b;
  font-size: 24rpx;
  font-weight: bold;
}
.cart-tip-right-link {
  position: relative;
  padding-right: 20rpx;
}
.cart-tip-right-link::after {
  content: '';
  position: absolute;
  right: 0;
  top: 50%;
  transform: translateY(-50%);
  width: 12rpx;
  height: 12rpx;
  border-top: 2rpx solid #ff672b;
  border-right: 2rpx solid #ff672b;
  transform: translateY(-50%) rotate(45deg);
}
</style>