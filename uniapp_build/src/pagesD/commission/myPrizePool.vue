<template>
  <view class="container">
    <block v-if="isload">
      <view style="width:100%;height:20rpx"></view>

      <!-- 区域奖金池模块 -->
      <view class="pool-card" v-if="area_prize_pool_arr">
        <view class="pool-title">区域奖金池</view>
        <view class="area-pool-grid">
          <!-- 核心优化：智能自适应布局 -->
          <view class="area-pool-item" v-for="(item, index) in area_prize_pool_arr" :key="index">
            <!-- 内容区：智能判断是否换行 -->
            <view class="content-wrapper">
              <text class="province-name">{{item.name}}：</text>
              <text class="amount">{{item.money}}元</text>
            </view>
            <!-- 周期区：永远右侧垂直居中 -->
            <text class="cycle" :style="{color: t('color1')}" v-if="item.send_type_name">{{item.send_type_name}}</text>
            <view v-else class="cycle-placeholder"></view>
          </view>
        </view>
        <view class="record-btn" :style="{borderColor: t('color1'), color: t('color1')}" @tap="goto" data-url="./myPrizePoolLog?type=0">查看发放记录</view>
      </view>

      <!-- 消费达标奖金池模块-->
      <view class="pool-card" v-if="reach_prize_pool_arr">
        <view class="pool-title">消费达标奖金池</view>
        <view class="pool-list">
          <view class="pool-item">
            <view class="item-left">
              <text>总额：</text>
              <text class="amount zee" :style="{color: t('color1')}">{{reach_prize_pool_arr.money}}元</text>
            </view>
            <text class="cycle" :style="{color: t('color1')}">{{reach_prize_pool_arr.send_type_name}}</text>
          </view>
          <view class="pool-item">
            <text class="item-left">达标门槛：消费满{{reach_prize_pool_arr.reach_money}}元</text>
          </view>
          <view class="pool-item">
            <text class="item-left">达标人数：{{reach_prize_pool_arr.dbrs}}人</text>
          </view>
          <view class="pool-item">
            <text class="item-left">预计每人可分：{{reach_prize_pool_arr.yjkf}}元</text>
          </view>
        </view>
        <view class="record-btn" :style="{borderColor: t('color1'), color: t('color1')}" @tap="goto" data-url="./myPrizePoolLog?type=1">查看发放记录</view>
      </view>

      <view style="width:100%;height:120rpx"></view>
      <nodata v-if="nodata"></nodata>
    </block>
    <loading v-if="loading"></loading>
    <dp-tabbar :opt="opt"></dp-tabbar>
    <popmsg ref="popmsg"></popmsg>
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

      hiddenmodalput: true,
      userinfo: [],
      area_prize_pool_arr: null,
      reach_prize_pool_arr: null,
      nodata:false
    };
  },
  onLoad: function (opt) {
    this.opt = app.getopts(opt);
    var that = this;
    this.getdata();
  },
  onPullDownRefresh: function () {
    this.getdata();
  },
  methods: {
    getdata: function () {
      var that = this;
      that.loading = true;
      app.get('ApiMy/areareach_prize_pool', {}, function (res) {
        that.loading = false;
        that.area_prize_pool_arr = res.area_prize_pool_arr || null;
        that.reach_prize_pool_arr = res.reach_prize_pool_arr || null;
        if(!that.area_prize_pool_arr && !that.reach_prize_pool_arr){
          that.nodata = true;
        }
        that.loaded();
      });
    },
  }
};
</script>
<style>
.container{ width:100%;display:flex;flex-direction:column}
.banner{position: absolute;width: 100%;height: 900rpx;}

/* 奖金池模块核心样式 */
.pool-card {
  width: 92%;
  margin: 0 auto 30rpx;
  background: #ffffff;
  border-radius: 24rpx;
  padding: 40rpx 30rpx;
  box-sizing: border-box;
  box-shadow: 0 2rpx 12rpx rgba(0, 0, 0, 0.04);
}
.pool-title {
  font-size: 36rpx;
  font-weight: bold;
  color: #121212;
  margin-bottom: 30rpx;
  line-height: 1;
}

.area-pool-grid {
  width: 100%;
  display: grid;
  grid-template-columns: 1fr 1fr;
  grid-row-gap: 2rpx;
  grid-column-gap: 20rpx;
  margin-bottom: 10rpx;
}
/* 每个item固定结构，左右分区 */
.area-pool-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  min-height: 70rpx;
  padding: 8rpx 0;
  box-sizing: border-box;
  border-bottom: 1rpx solid #f5f5f5;
}
/* 内容区：智能判断是否换行的核心 */
.content-wrapper {
  display: flex;
  flex-wrap: wrap; /* 允许换行 */
  align-items: baseline; /* 省份和金额文字底部对齐 */
  flex: 1;
  min-width: 0;
  margin-right: 12rpx;
}
/* 省份名称：不换行，保证省份完整性 */
.province-name {
  font-size: 26rpx;
  color: #333333;
  line-height: 1.4;
  word-break: keep-all;
  white-space: nowrap;
  flex-shrink: 0; /* 省份不压缩 */
}
/* 金额：允许换行，智能判断 */
.amount {
  font-size: 26rpx;
  font-weight: 500;
  color: #333333;
  line-height: 1.4;
  word-break: break-all;
  white-space: normal;
  flex-shrink: 1; /* 金额允许压缩/换行 */
}
/* 周期区：永远右侧垂直居中 */
.cycle {
  flex: 0 0 50rpx;
  font-size: 24rpx;
  flex-shrink: 0;
  white-space: nowrap;
  text-align: center;
  padding: 4rpx 8rpx;
  border-radius: 6rpx;
  background-color: #f5f8ff;
  line-height: 1.2;
}
/* 无周期时的占位元素 */
.cycle-placeholder {
  flex: 0 0 66rpx;
  flex-shrink: 0;
}

/* 消费达标奖金池 单列列表 */
.pool-list {
  width: 100%;
}
.pool-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 24rpx 0;
  border-bottom: 1rpx solid #f5f5f5;
  font-size: 32rpx;
  color: #333333;
}
.pool-item:last-child {
  border-bottom: none;
}
.pool-item .item-left {
  line-height: 1;
}

/* 查看记录按钮 */
.record-btn {
  width: 320rpx;
  height: 72rpx;
  line-height: 72rpx;
  text-align: center;
  margin: 30rpx auto 0;
  border: 1rpx solid #1677ff;
  border-radius: 36rpx;
  font-size: 30rpx;
  background: #ffffff;
}
.zee{font-size: 32rpx}
</style>