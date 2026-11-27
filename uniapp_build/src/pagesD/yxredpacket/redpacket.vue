<template>
<view style="width: 100%;height: 100%;">
	<block v-if="isload">
    <view style="width: 100%;height: 100%;">
      <view class="content" :style="'background:url('+bgpic+') no-repeat ;background-size:100% 100%;'">
        <view v-if="headtitle" style="color: #fff;text-align: center;font-size: 80rpx;font-weight: bold;line-height: 160rpx;letter-spacing: 2rpx;">{{headtitle}}</view>
        <view v-if="set.gule" @tap="changegule" class="headdesc gule">领取规则</view>
        <view @tap="goto" data-url="withdrawset" class="headdesc log" >提现设置</view>
        <view @tap="goto" data-url="redpacketlog" class="headdesc log" style="top: 200rpx;">红包记录</view>
        <view style="width: 100%;position: absolute;top:30%;left: 0;">
          <view class="centercontent" :style="'background:url('+centerpic+') no-repeat ;background-size:100% 100%;'">
            <image  @tap='openredpacket' :src="openpic" :class="animation?'rotate-image rotate-image-open':'rotate-image'"></image>
            <view style="color: #fff;font-size: 30rpx;text-align: center;margin-top: 450rpx;">
              <text style="font-size: 40rpx;">{{totalredpacket}}</text>
              <text style="margin-left: 10rpx;">元</text>
            </view>
          </view>
        </view>
      </view>
    </view>
    <view v-if="showtj" style="position: relative;top:-80rpx">
      <dd-tab :itemdata="itemdata" :itemst="itemst" :st="st" :isfixed="false" @changetab="changetab"></dd-tab>
      <view v-if="st==0" style="padding: 24rpx ;">
        <block v-if="datalist && datalist.length>0">
          <dp-product-item v-if="productlisttype=='item2'" :data="datalist" :showsales="hide_sales" :showstock="hide_stock" :menuindex="menuindex"></dp-product-item>
          <dp-product-itemlist v-if="productlisttype=='itemlist'" :data="datalist" :showsales="hide_sales" :showstock="hide_stock" :menuindex="menuindex"></dp-product-itemlist>
        </block>
        <nomore text="没有更多商品了" v-if="nomore"></nomore>
        <nodata text="没有查找到相关商品" v-if="nodata"></nodata>
      </view>
      <view v-if="st==1">
        <view class="ind_business">
        	<view class="ind_buslist" id="datalist" v-if="show_style ==0">
        		<block v-for="(item, index) in datalist" :key="index">
        		<view @tap="goto" :data-url="item.tourl ? item.tourl : '/pagesExt/business/index?id=' + item.id">
        			<view class="ind_busbox flex1 flex-row">
        				<view class="ind_buspic flex0"><image :src="item.logo"></image></view>
        				<view class="flex1" style="width: 70%;">
                  <view style="display: flex;justify-content: space-between;align-items: center;">
                    <view class="bus_title">{{item.name}}</view>
                    <view class="bus_sales" v-if="show_maidanscoredk && item.maidanscoredk_text!=''" style="margin: 0 10rpx;color:#FF9C00">{{item.maidanscoredk_text}}</view>
                    <view class="bus_sales" v-if="showviewnum">浏览：{{item.viewnum}}</view>
                    <view class="bus_sales" v-else><text v-if="show_sales==1">销量：{{item.sales}}</text></view>
                  </view>
        					<view class="bus_score">
                    <view style="display:flex;align-items:center;">
                      <image class="img" v-for="(item2,index2) in [0,1,2,3,4]" :src="pre_url+'/static/img/star' + (item.comment_score>item2?'2native':'') + '.png'"/>
                      <view class="txt">{{item.comment_score}}分</view>
                    </view>
                    <view class="bus_sales" v-if="item.turnover_show == 1" :style="{color:t('color1')}">营业额：{{item.turnover}}</view>
        					</view>
        					<view class="reward_member" v-if="item.reward_member==1" :style="{color:t('color1')}">打赏：{{item.reward_member_bili}}</view>
        					<view class="bus_address" v-if="item.address" @tap.stop="openLocation" :data-latitude="item.latitude" :data-longitude="item.longitude" :data-company="item.name" :data-address="item.address"><image :src="pre_url+'/static/img/b_addr.png'" style="width:26rpx;height:26rpx;margin-right:10rpx"/><text class="x1">{{item.address}}</text><text class="x2">{{item.juli}}</text></view>
        					<view class="bus_address" v-if="item.tel" @tap.stop="phone" :data-phone="item.tel"><image :src="pre_url+'/static/img/b_tel.png'" style="width:26rpx;height:26rpx;margin-right:10rpx"/><text class="x1">联系电话：{{item.tel}}</text></view>
        					<view class="bus_address" v-if="item.activity_time && item.activity_time_status==1" :style="{color:t('color1')}" >
        						<image :src="pre_url+'/static/img/kaishi.png'" style="width:26rpx;height:26rpx;margin-right:10rpx"/>
        						活动时间：<text class="x1">{{item.activity_time}}</text>
        					</view>
                  <view class="ratio-list flex" v-if=" item.show_money_dec_rate && item.show_money_dec_rate>0">
                    <view class="ratio-label flex-y-center" :style="{color:t('color1'),borderColor:t('color1')}" style="width: auto;">
                      <view class="label" :style="{backgroundColor:t('color1')}" style="">抵</view>
                      <view class="t1" style="width: 100%">{{t('余额')}}抵扣{{item.show_money_dec_rate}}%</view>
                    </view>
                  </view>
                  <view class="ratio-list flex" v-if=" item.show_maidan_money_dec_rate && item.show_maidan_money_dec_rate>0">
                    <view class="ratio-label flex-y-center" :style="{color:t('color1'),borderColor:t('color1')}" style="width: auto;">
                      <view class="label" :style="{backgroundColor:t('color1')}" style=";">抵</view>
                      <view class="t1" style="width: 100%">买单{{t('余额')}}抵扣{{item.show_maidan_money_dec_rate}}%</view>
                    </view>
                  </view>
        					<view class="ratio-list flex">
        						<view class="ratio-label flex-y-center" v-if="item.rate_back && item.rate_back > 0" :style="{color:t('color1'),borderColor:t('color1')}">
        							<view class="label" :style="{backgroundColor:t('color1')}">返</view>
        							<view class="t1">{{item.rate_back}}%</view>
        						</view>
        						<view class="ratio-label flex-y-center" v-if="item.scoredkmaxpercent && item.scoredkmaxpercent > 0"  :style="{color:t('color1'),borderColor:t('color1')}">
        							<view class="label" :style="{backgroundColor:t('color1')}">积</view>
        							<view class="t1">{{item.scoredkmaxpercent}}%</view>
        						</view>
        						<view class="ratio-label flex-y-center" v-if="!isNull(item.activecoin_bili) && item.activecoin_bili > 0"  :style="{color:t('color1'),borderColor:t('color1'), width: '220rpx'}">
        							<view class="label" :style="{backgroundColor:t('color1'), whiteSpace: 'nowrap', width: '120rpx'}">{{t('激活币')}}</view>
        							<view class="t1">{{item.activecoin_bili}}%</view>
        						</view>
        						<view class="ratio-label flex-y-center" v-if="!isNull(item.newscore_ratio) && item.newscore_ratio > 0"  :style="{color:t('color1'),borderColor:t('color1'), width: '220rpx'}">
        							<view class="label" :style="{backgroundColor:t('color1'), whiteSpace: 'nowrap', width: '120rpx'}">{{t('新积分')}}</view>
        							<view class="t1">{{item.newscore_ratio}}%</view>
        						</view>
        						<view class="ratio-label flex-y-center" v-if="!isNull(item.newscore_pack_ratio) && item.newscore_pack_ratio > 0"  :style="{color:t('color1'),borderColor:t('color1'), width: '220rpx'}">
        							<view class="label" :style="{backgroundColor:t('color1'), width: '120rpx'}">{{t('加速包')}}</view>
        							<view class="t1">{{item.newscore_pack_ratio}}%</view>
        						</view>
        						<view class="ratio-label flex-y-center" v-if="!isNull(item.subsidy_ratio) && item.subsidy_ratio > 0"  :style="{color:t('color1'),borderColor:t('color1'), width: '220rpx'}">
        							<view class="label" :style="{backgroundColor:t('color1'), whiteSpace: 'nowrap', width: '120rpx'}">{{t('让利')}}</view>
        							<view class="t1">{{item.subsidy_ratio}}%</view>
        						</view>
        					</view>
        				
        					<view class="flex queue-free" v-if=" item.queue_free_rate_back >0">
        						<view class="queue-free-ratio flex" :style="{color:t('color1'),borderColor:t('color1')}">
        							<view class="icon-div" :style="{backgroundColor:t('color1')}">
        								<image class="icon" :src="pre_url+'/static/img/qianbao.png'"></image>
        							</view>
        							最高排队补贴 {{item.queue_free_rate_back}}%
        						</view>
        					</view>
        					<view class="flex queue-free" v-if="item.dedamount_maxdkpercent && item.dedamount_maxdkpercent >0" style="justify-content: flex-start;">
        						<view class="queue-free-ratio flex" :style="{color:t('color1'),borderColor:t('color1')}">
        							<view class="icon-div" :style="{backgroundColor:t('color1')}">
        								<image class="icon" :src="pre_url+'/static/img/qianbao.png'"></image>
        							</view>
        							抵扣 {{item.dedamount_maxdkpercent}}%
        						</view>
        					</view>
                  <view v-if="type && type=='businessexpert'" style="width: 100%;display: flex;justify-content: flex-end;">
                    <view @tap.stop="chooseit" :data-id="item.id" :data-name="item.name" class="chooseit" :style="'background-color:'+t('color1')">选择</view>
                  </view>
        					<block v-if="showtype == 0">
        					<view class="currentScroll" style="width: 510rpx; overflow-x: scroll;">
        					<view class="prolist" v-if="(item.prolist).length > 0 || (item.restaurantProlist && (item.restaurantProlist).length > 0)">
        						<view v-for="(item2, index2) in item.prolist" class="product" @tap.stop="goto" :data-url="'/pagesM/shop/product?id=' + item2.id">
        							<image class="f1" :src="item2.pic"></image>
        							<view class="f2">￥{{item2.sell_price}}</view>
        						</view>
        						<block v-if="item.restaurantProlist && (item.restaurantProlist).length > 0">
        							<view v-for="(item3, index3) in item.restaurantProlist" :key="index3" class="product" @tap.stop="goto" :data-url="'/restaurant/takeaway/product?id=' + item3.id">
        							 	<image class="f1" :src="item3.pic"></image>
        							 	<view class="f2">￥{{item3.sell_price}}</view>
        							 </view>
        						</block>
        					</view>
        					</view>
        					</block>
        					<block v-if="showtype == 1">
        					<view class="prolist2" v-if="(item.prolist).length > 0 || (item.restaurantProlist && (item.restaurantProlist).length > 0)">
        						<view v-for="(item2, index2) in item.prolist" class="product" @tap.stop="goto" :data-url="'/pagesM/shop/product?id=' + item2.id">
        							<image class="f1" :src="item2.pic"></image>
        							<view class="f2">￥{{item2.sell_price}}</view>
        							<view class="f3" v-if="item2.market_price">￥{{item2.market_price}}</view>
        							<view class="f4">已售{{item2.sales}}件</view>
        							<view class="f5" :style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}" @click.stop="buydialogChange" :data-proid="item2.id"><text class="iconfont icon_gouwuche"></text></view>
        						</view>
        					</view>
        					</block>
        				</view>
        			</view>
        		</view>
        		<!-- 选择设置首消店铺 -->
        		<view class="op" v-if="(setfirstbuy || setlastbuy) && type == 'buylog'">
        			<view class="ops">
        				<view class="btn" :data-bid="item.id" data-type='firstbuy' @tap.stop="setFirstBuyBusiness" v-if="setfirstbuy && item.id != firstbuy_bid">设为默认店铺</view>
        				<view class="btn" :data-bid="item.id" data-type='lastbuy' @tap.stop="setFirstBuyBusiness" v-if="setlastbuy && item.id != lastbuy_bid">设为常用店铺</view>
        			</view>
        		</view>
        		<!-- 选择设置首消店铺 end -->
        		</block>
        		<nomore v-if="nomore"></nomore>
        		<nodata v-if="nodata"></nodata>
        	</view>
        	
        	<view class="busbox2"  v-for="(item, index) in datalist" :key="item.id" @tap="goto"  :data-url="'/pagesA/business/businessindex?id='+item.id" v-if="show_style ==1">
        		<view class="new_blist" >
        			<view class="f1"><image class="image" :src="item.logo" mode="aspectFill"  /></view>
        			<view class="f2">
        				<view class="t1">{{item.name}}</view>
        				<view class="t2"><image class="image" :src="pre_url+'/static/img/telphone.png'" mode="widthFix"/>{{item.tel}}</view>
        				<view class="t2" ><image class="image" :src="pre_url+'/static/img/position.png'" mode="widthFix"/>
        					<text class="text">{{item.address}}</text>
        				</view>
        				<view class="t2" v-if="item.reward_member==1" :style="{color:t('color1')}">打赏：{{item.reward_member_bili}}</view>
        			</view>
        			<view class="f3">
        				<image class="image" :src="pre_url+'/static/img/calltel.png'" @tap.stop="phone" :data-phone="item.tel" mode="widthFix" />
        				<view  style="color: #EC4149;font-size: 26rpx;margin-top: 10rpx;">{{item.juli}}</view>
        			</view>
        		</view>
        	</view>
        	
        </view>
      </view>
    </view>

    <block v-if="showgule">
      <view style="width:100%;height: 100%;background-color: #000;position: fixed;opacity: 0.5;z-index: 99;top:0"></view>
      <view style="width: 700rpx;margin: 0 auto;position: fixed;top:10%;left: 25rpx;z-index: 100;">
          <scroll-view scroll-y="true" style="background-color: #fff;border-radius: 20rpx;overflow: hidden;width: 100%;height: 900rpx;padding: 20rpx;">
            <parse :content="set.gule" ></parse>
          </scroll-view>
          <view @tap="changegule" style="width: 60rpx;height: 60rpx;line-height: 60rpx;text-align: center;font-size: 30rpx;background-color: #fff;margin: 0 auto;border-radius: 50%;margin-top: 20rpx;">
              X
          </view>
      </view>
    </block>
	</block>
	<loading v-if="loading"></loading>
	<dp-tabbar :opt="opt"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
</view>
</template>

<script>
var app = getApp();
var interval = null;
export default {
  data() {
    return {
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,
			pre_url:app.globalData.pre_url,
      
      totalredpacket:0,//累计红包
      paytype:'',//提现方式
			set:{},//设置信息
      //图片路径
      bgpic:'',
      headtitle:'',
      centerpic:'',
      openpic:'',
      animation: false,//图片动态
      showgule:false,//是否显示规则
      showtj:false,//是否显示推荐信息
      itemdata:[],
      itemst:[],
      st:0,
      latitude:'',
      longitude:'',
      pagenum:1,
      datalist:[],
      show_style:0,
      hide_sales:0,
      hide_stock:0,
      productlisttype: 'item2',
      nomore: false,
      nodata: false,
      ispost:false,
		}
  },
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
  },
  onShow:function(){
    this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  onReachBottom: function () {
    if (!this.nodata && !this.nomore && !this.ispost) {
      this.pagenum = this.pagenum + 1;
      this.gettjdata(true);
    }
  },
  methods: {
		getdata: function () {
			var that = this;
			that.loading = true;
			app.get('ApiYxRedPacket/redpacket', {}, function (res) {
				that.loading = false;
        if(res.status == 1){
          that.set   = res.set;
          uni.setNavigationBarTitle({
          	title: res.set.title
          });
          that.totalredpacket = res.totalredpacket || 0;
          that.bgpic = res.bgpic || '';
          that.headtitle = res.headtitle || '';
          that.centerpic = res.centerpic || '';
          that.openpic = res.openpic || '';
          that.paytype = res.paytype || '';
          that.showtj = res.showtj || false;
          if(that.showtj){
            that.itemdata = res.itemdata;
            that.itemst = res.itemst;
            that.st = res.st;
            that.show_style = res.show_style;
            if(res.productlisttype) that.productlisttype = res.productlisttype;
            if(that.st == 1){
              app.getLocation(function (res) {
              	var latitude = res.latitude;
              	var longitude = res.longitude;
              	that.longitude = longitude;
              	that.latitude = latitude;
              	that.gettjdata();
              },
              function () {
              	that.gettjdata();
              });
            }else{
              that.gettjdata();
            }
          }
          that.loaded();
        } else {
          if (res.msg) {
            app.alert(res.msg, function() {
              if (res.url) app.goto(res.url);
            });
          } else if (res.url) {
            app.goto(res.url);
          } else {
            app.alert('您无查看权限');
          }
        }
			});
		},
    changegule:function(){
      this.showgule = !this.showgule;
    },
    openredpacket:function(){
      var that = this;
      if(!that.paytype){
        app.alert('请先设置红包提现方式', function() {
          app.goto('/pagesD/yxredpacket/withdrawset');
        });
        return;
      }
			if(that.animation) return;
      that.animation = true;
      setTimeout(function(){
        that.takeredpacket();
      },300)
    },
    takeredpacket: function () {
    	var that = this;
    	app.get('ApiYxRedPacket/takeredpacket', {}, function (res) {
        that.animation = false;
        if(res.status == 1){
          app.alert(res.msg);
          setTimeout(function(){
            that.getdata();
          },800)
        }else if(res.need_confirm==1 && res.confirm_id){
          app.success(res.msg);
          setTimeout(function(){
            //需要用户主动确认收款
            that.shoukuan(res.confirm_id,'member_red_packet_withdrawlog','/pagesD/yxredpacket/redpacketlog');
          },800)
          return
        }else {
          if (res.msg) {
            app.alert(res.msg, function() {
              if (res.url) app.goto(res.url);
            });
          } else if (res.url) {
            app.goto(res.url);
          } else {
            app.alert('您无查看权限');
          }
        }
    	});
    },
    changegule:function(){
      this.showgule = !this.showgule;
    },
    async confirm_shoukuan(id){
    	var that = this;
    	var a = await that.shoukuan(id,'member_red_packet_withdrawlog','');
    	console.log(a);
    	that.getdata();
    },
    changetab: function (st) {
      var that = this;
      that.st = st;
      that.pagenum = 1;
      that.datalist = [];
      if(that.st == 1){
        app.getLocation(function (res) {
        	var latitude = res.latitude;
        	var longitude = res.longitude;
        	that.longitude = longitude;
        	that.latitude = latitude;
        	that.gettjdata();
        },
        function () {
        	that.gettjdata();
        });
      }else{
        that.gettjdata();
      }
    },
    gettjdata: function (loadmore) {
    	if(!loadmore){
    		this.pagenum = 1;
    		this.datalist = [];
    	}
      var that = this;
      var pagenum = that.pagenum;
      var st = that.st;
    	that.nodata = false;
    	that.nomore = false;
    	that.loading = true;
      var latitude = that.latitude;
      var longitude = that.longitude;
      if(st == 1){
        var posturl = 'ApiBusiness/blist';
      }else{
        var posturl = 'ApiYxRedPacket/tjlist';
      }
      that.ispost = true;
      app.post(posturl, {st: st,pagenum: pagenum,longitude: longitude,latitude: latitude}, function (res) {
    		that.loading = false;
        var data = res.data;
        if(res.status == 1){
        
          if(st == 0){
            if(res.shopset && res.shopset.hide_sales){
            	that.hide_sales = res.shopset.hide_sales;
            }
            if(res.shopset && res.shopset.hide_stock){
            	that.hide_stock = res.shopset.hide_stock;
            }
          }
          
          if (pagenum == 1) {
            that.datalist = data;
            if (data.length == 0) {
              that.nodata = true;
            }
          }else{
            
            if (data.length == 0) {
              that.nomore = true;
            } else {
              var datalist = that.datalist;
              var newdata = datalist.concat(data);
              that.datalist = newdata;
            }
            console.log(that.datalist)
          }
          setTimeout(function(){
            that.ispost = false;
          },2000)
        }else{
          app.error(res.msg);
          return;
        }
        
      });
    },
  }
};
</script>
<style>
  page{width: 100%;height: 100%;}
  .content{width: 100%;height: auto;min-height: 100%;position: relative;}
  .centercontent{width:510rpx;height: 620rpx;margin: 0 auto;overflow: hidden;position: relative;}
  .optred{display: flex;justify-content: space-evenly;width: 510rpx;margin: 0 auto;color: #D20800;text-align: center;}
  .optred1{background-color: #FFE72B;border-radius: 12rpx;width: 222rpx;height: 80rpx;font-size: 30rpx;font-weight: bold;}
  .join{width:710rpx;height:500rpx;border: 4rpx solid #FFCEA7;border-radius: 30rpx;margin: 0 auto;background-color: #fff;margin-top: 60rpx;}
  .jointitle{color: #7A4622;text-align: center;width: 180rpx;margin: 20rpx auto;font-size: 30rpx;font-weight: bold;}
  .joincontent{background-color:#FCF7EA ;padding: 10rpx;display: flex;justify-content: space-between;margin-top: 10rpx;align-items:center;border-radius: 12rpx;}
  .joinpic{width: 80rpx;height: 80rpx;border-radius: 80rpx;background-color: #f1f1f1;overflow: hidden;}
  .joinname{width:320rpx;margin-left: 20rpx;font-size: 32rpx;color:#80562F;white-space: nowrap;text-overflow: ellipsis;overflow: hidden;}
  .jointip{width: 180rpx;color: #FF593E;font-weight: bold;text-align: right;padding-right: 10rpx;}

  @keyframes rotate {
    from {
      transform: scaleX(1);
    }
    to {
      transform: scaleX(-1);
    }
  }
  @-webkit-keyframes rotate {
      from {
          transform: scaleX(1);
      }
      to {
          transform: scaleX(-1);
      }
  }
  .rotate-image{width: 200rpx;height: 200rpx;position: absolute;top:120rpx;left: 160rpx;}
  .rotate-image-open{ 
    animation: rotate 0.7s linear infinite;
    -moz-animation: rotate 0.7s linear infinite;
    -webkit-animation: rotate 0.7s linear infinite;
    -o-animation: rotate 0.7s linear infinite;
  }
  .headdesc{position: absolute;top: 120rpx;width: 148rpx;text-align: center;background: #F58656;line-height: 50rpx;color: #fff;font-weight: bold;box-shadow: 1px 1px 1px rgba(0, 0, 0, .29), inset 2rpx 2rpx 2rpx rgba(255, 255, 255, .44);}
  .gule{left: 0;border-radius: 0rpx 50rpx 50rpx 0rpx;}
  .log{right: 0;border-radius: 50rpx 0rpx 0rpx 50rpx;}
  
  .ind_business {width: 100%;margin-top: 20rpx;font-size:26rpx;padding:0 24rpx}
  .ind_business .ind_busbox{ width:100%;background: #fff;padding:20rpx;overflow: hidden; margin-bottom:20rpx;border-radius:8rpx;position:relative}
  .ind_business .ind_buspic{ width:120rpx;height:120rpx; margin-right: 28rpx; }
  .ind_business .ind_buspic image{ width: 100%;height:100%;border-radius: 8rpx;object-fit: cover;}
  .ind_business .bus_title{ font-size: 30rpx; color: #222;font-weight:bold;line-height:46rpx;white-space: nowrap;max-width: 380rpx;overflow: hidden;text-overflow: ellipsis;}
  .ind_business .bus_score{font-size: 24rpx;color:#FC5648;display:flex;align-items:center;justify-content: space-between;}
  .ind_business .bus_score .img{width:24rpx;height:24rpx;margin-right:10rpx}
  .ind_business .bus_score .txt{margin-left:20rpx}
  .ind_business .indsale_box{ display: flex}
  .ind_business .bus_sales{ font-size: 24rpx; color:#999;max-width: 210rpx;text-align: right;}
  .ind_business .reward_member{ font-size: 24rpx; color:#999;position:absolute;top:148rpx;right:28rpx}
  .ind_business .bus_address{color:#999;font-size: 22rpx;height:36rpx;line-height: 36rpx;margin-top:6rpx;display:flex;align-items:center;-webkit-box-orient:vertical;-webkit-line-clamp:1;overflow:hidden;}
  .ind_business .bus_address .x1{text-overflow: ellipsis;white-space: nowrap;width: 60%;overflow: hidden;flex: 1;}
  .ind_business .bus_address .x2{padding-left:20rpx}
  .ind_business .prolist{white-space: nowrap;margin-top:16rpx; margin-bottom: 10rpx;}
  .ind_business .prolist .product{width:108rpx;height:160rpx;overflow:hidden;display:inline-flex;flex-direction:column;align-items:center;margin-right:24rpx}
  .ind_business .prolist .product .f1{width:108rpx;height:108rpx;border-radius:8rpx;background:#f6f6f6}
  .ind_business .prolist .product .f2{font-size:22rpx;color:#FC5648;font-weight:bold;margin-top:4rpx}
  .ind_business .prolist2{margin-top:16rpx; margin-bottom: 10rpx;}
  .ind_business .prolist2 .product{width:118rpx;overflow:hidden;display:inline-flex;flex-direction:column;margin-right:10rpx;position:relative;min-height:200rpx;padding-bottom:20rpx}
  .ind_business .prolist2 .product .f1{width:118rpx;height:118rpx;border-radius:8rpx;background:#f6f6f6}
  .ind_business .prolist2 .product .f2{font-size:26rpx;color:#FC5648;font-weight:bold;margin-top:4rpx;}
  .ind_business .prolist2 .product .f3{font-size:22rpx;font-weight:normal;color: #aaa;text-decoration: line-through;}
  .ind_business .prolist2 .product .f4{font-size:20rpx;font-weight:normal;color: #888;}
  
  .ind_business .prolist2 .product .f5{width:48rpx;height:48rpx;border-radius:50%;position:absolute;display:relative;top:140rpx;right:0rpx;text-align:center;}
  .ind_business .prolist2 .product .f5 .icon_gouwuche{font-size:28rpx;height:48rpx;line-height:48rpx}
  .ind_business .prolist2 .product .f5 .img{width:100%;height:100%}
  
  .currentScroll::-webkit-scrollbar {display: none;width: 0 !important;height: 0 !important;-webkit-appearance: none;background: transparent;color: transparent;}
  .currentScroll {-ms-overflow-style: none;}
  .currentScroll {overflow: -moz-scrollbars-none;}
  
  .ind_business .busbox2{background: #fff;padding: 8px;overflow: hidden;width: 100%;border-bottom: 2rpx solid #f5f5f5;}
  .ind_business .busbox2:last-child{border: none;}
  .ind_business .new_blist{display:flex;width:100%;align-items: center;}
  .ind_business .new_blist .f1{width:130rpx;height:130rpx; margin-right: 30rpx;flex-shrink:0}
  .ind_business .new_blist .f1 .image{ width: 100%;height:100%;border-radius:50%;object-fit: cover;}
  .ind_business .new_blist .f2{flex:1}
  .ind_business .new_blist .f2 .t1{font-size:28rpx; color: #222;font-weight:bold;line-height:60rpx}
  .ind_business .new_blist .f2 .t2{font-size:28rpx; color: #222;line-height:40rpx;align-items: center;margin: 10rpx 0;display: flex}
  .ind_business .new_blist .f2 .t2 .image{width: 32rpx;  height:32rpx ; line-height: 60rpx;margin-right: 20rpx;}
  .ind_business .new_blist .f2 .t2 .text{width: 350rpx;overflow: hidden;text-overflow: ellipsis; white-space: nowrap}
  .ind_business .new_blist .f3{display: flex;align-items: center;flex-direction: column; justify-content: center}
  .ind_business .new_blist .f3 .image{width: 80rpx;height: 80rpx}
  .ind_business .op{background: #fff;padding: 10rpx 0px;margin: -25rpx 0 20rpx 0;border-radius: 0 0 8rpx 8rpx;}
  .ind_business .op .ops{display: flex;flex-wrap: wrap;justify-content: flex-end;align-items: center;width: 100%;border-top: 1px #f4f4f4 solid;}
  .ind_business .op .btn{margin: 10rpx 20rpx;max-width: 200rpx;height: 60rpx;line-height: 60rpx;color: #333;background: #fff;border: 1px solid #cdcdcd;border-radius: 3px;text-align: center;padding: 0 20rpx;}
  /*返利 和 积分显示*/
  .ratio-list{padding-top: 10rpx;}
  .ratio-label{height: 40rpx;border-radius: 10rpx;width:160rpx;border: 2rpx solid;margin-right:20rpx;}
  .ratio-label .label{width: 55rpx ;height: 40rpx;line-height: 40rpx;border-radius: 10rpx 20rpx 5rpx 10rpx;color: #fff;text-align: center;}
  .ratio-label .t1{text-align: center;width: 65%;font-size: 28rpx;}
  /* 最高排队免单比例 */
  .queue-free{justify-content: flex-end;margin-top: 10rpx;}
  .queue-free-ratio{line-height: 45rpx;text-align: center;border-radius: 10rpx;border:4rpx solid #FC5D2B;color: #FC5D2B;font-size: 28rpx;padding-right: 10rpx;}
  .queue-free-ratio .icon-div{height: 45rpx;width: 45rpx;display: flex;align-items: center;justify-content: center;margin-right: 10rpx}
  .queue-free-ratio .icon-div .icon{width: 40rpx;height: 40rpx}
  
  .chooseit{ background: #7A83EC; height: 60rpx; line-height: 60rpx; padding: 0 10rpx; color:#fff; border-radius:28rpx; width: 130rpx; text-align: center; margin-top: 20rpx;}
</style>