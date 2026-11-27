<template>
  <view class="container">
    <block v-if="isload">
      <view class="search-container">
        <block>
          <view class="topsearch flex-y-center" style="display: none">
            <view class="f1 flex-y-center">
              <image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
              <input :value="keyword" placeholder="搜索感兴趣的商品" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm" @input="searchChange"></input>
            </view>
          </view>
        </block>
      </view>
      <!-- 新增促销栏 -->
      <view class="promotion-bar" v-if="mj_content">
        <text class="promotion-main">{{mj_content}}</text>
        <!--            <text class="promotion-sub">再购120元，可减260元</text>-->
      </view>
      <view class="product-container" >
        <block v-if="datalist && datalist.length>0">
          <dp-product-item :data="datalist" @getprolist="getprolist" :showsales="hide_sales" :showstock="hide_stock" :menuindex="menuindex"></dp-product-item>
        </block>
        <nomore text="没有更多商品了" v-if="nomore"></nomore>
        <nodata text="没有查找到相关商品" v-if="nodata"></nodata>
        <loading v-if="loading"></loading>
      </view>
    </block>
    <loading v-if="loading"></loading>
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
      isload: true,
      menuindex:-1,
      hide_sales:0,
      hide_stock:0,
      nomore:false,
      nodata:false,
      keyword: '',
      pagenum: 1,
      datalist: [],
      pre_url:app.globalData.pre_url,
      mj_content:'',
      mj_bid:'',
    };
  },
  onLoad: function (opt) {
    this.opt = app.getopts(opt);
    this.mj_bid = this.opt.mj_bid || ''
    this.getprolist();
  },
  onPullDownRefresh: function () {
    this.getprolist();
  },
  onReachBottom: function () {
    if (!this.nodata && !this.nomore) {
      this.pagenum = this.pagenum + 1;
      this.getprolist();
    }
  },
  methods: {
    getprolist: function (e) {
      var that = this;
      var pagenum = that.pagenum;
      var keyword = that.keyword;
      that.loading = true;
      that.nodata = false;
      that.nomore = false;
      var bid = that.opt.bid ? that.opt.bid : '';
      app.post('ApiShop/getprolist',{pagenum: pagenum,keyword: keyword,isManjian: 1,bid:bid}, function (res) {
        that.loading = false;
        var data = res.data;
        var shopset = res.shopset;
        if(shopset && shopset.hide_sales){
          that.hide_sales = shopset.hide_sales;
        }
        if(shopset && shopset.hide_stock){
          that.hide_stock = shopset.hide_stock;
        }
        that.mj_content = shopset.mj_content || '';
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
        }
      });
    },
    searchChange: function (e) {
      this.keyword = e.detail.value;
      if (e.detail.value == '') {
        this.datalist = [];
      }
    },
    searchConfirm: function (e) {
      var that = this;
      var keyword = e.detail.value;
      that.keyword = keyword
      that.searchproduct();
    }
  }
};
</script>
<style>
.search-container {position: fixed;width: 100%;background: #fff;z-index:9;top:var(--window-top)}
.topsearch{width:100%;padding:16rpx 20rpx;}
.topsearch .f1{height:60rpx;border-radius:30rpx;border:0;background-color:#f7f7f7;flex:1}
.topsearch .f1 .img{width:24rpx;height:24rpx;margin-left:10px}
.topsearch .f1 input{height:100%;flex:1;padding:0 20rpx;font-size:28rpx;color:#333;}
.topsearch .search-btn{display:flex;align-items:center;color:#5a5a5a;font-size:30rpx;width:60rpx;text-align:center;margin-left:20rpx}
.product-container {width: 100%;font-size:26rpx;padding:0 24rpx}
.search-history-list .tjgroup{background: #F4F4F4;}

.promotion-bar {
  background-color: #fff0f0;
  color: #ff4544;
  padding: 12rpx 20rpx;
  display: flex;
  flex-direction: column;
  gap: 4rpx;
  font-size: 26rpx;
  border: 1rpx solid #ffe0e0;
  //border-bottom: 1rpx solid #ffe0e0;
  margin: 0 20rpx 16rpx;
  border-radius: 8rpx;
  text-align: center;
}
.promotion-main {
  font-weight: bold;
  font-size: 28rpx;
}
.promotion-sub {
  font-size: 24rpx;
  opacity: 0.8;
}
</style>