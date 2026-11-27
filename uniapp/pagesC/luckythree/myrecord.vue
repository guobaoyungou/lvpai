<template>
  <view class="container">
    <block v-if="isload">
      <view class="content">
        <view class="record-item" v-for="(item, index) in datalist" :key="index">
          <view class="record-info">
            <view class="record-left" v-if="item.status == -1">
              <view class="record-number">{{item.number?item.number : '- - -'}}</view>
              <view class="record-date">{{item.period_date?item.period_date + '期' : '已失效'}}</view>
            </view>
            <view class="record-left" v-else>
              <view class="record-number">{{item.status == 1 ? item.number : '- - -'}}</view>
              <view class="record-date">{{item.status == 1 ? (item.period_date + '期') : '待选号'}}</view>
            </view>

            <view class="record-right">
              <view class="record-status" :style="{color: statusColor(item)}">{{statusText(item)}}</view>
              <view class="record-meta">订单号：{{item.ordernum}}</view>
              <view class="record-meta">获得时间：{{item.createtime_text}}</view>
              <view class="btn1" v-if="item.status == 0" :style="{background:t('color1')}" @tap.stop="gopick(item)">去选号</view>
              <view class="record-btn" v-if="item.status == 1">
                <view class="btn2" style="margin-right:20rpx;" v-if="item.lottery_status == 1" @tap.stop="showPrize(item)">查看中奖信息</view>
                <block v-if="item.module == 'shop'">
                  <view class="btn2" @tap.stop="goto" :data-url="'/pagesExt/order/detail?id='+item.orderid">关联订单</view>
                </block>
                <block  v-if="item.module == 'maidan'">
                 <view class="btn2" @tap.stop="goto" :data-url="'/pagesB/maidan/maidanlog?id='+item.orderid" >关联订单</view>
                </block>
              </view>
            </view>
          </view>
        
        </view>
        <nodata v-if="nodata"></nodata>
      </view>
      <nomore v-if="nomore"></nomore>
    </block>

    <loading v-if="loading"></loading>
    <view class="qr-mask" v-if="qrshow" @tap="closeQr">
      <view class="qr-box" @tap.stop>
        <view class="qr-title">实物奖品核销码</view>
        <image class="qr-img" :src="qrurl" mode="aspectFit"></image>
        <view class="qr-tip">请向管理员出示此二维码核销</view>
        <view class="qr-close" :style="{background:t('color1')}" @tap="closeQr">关闭</view>
      </view>
    </view>

    <!-- 中奖信息弹窗 -->
    <view class="prize-mask" v-if="prizeshow" @tap="closePrize">
      <view class="prize-box" @tap.stop>
        <view class="prize-title">中奖信息</view>
        <view class="prize-content">
          <view class="prize-item">
            <view class="prize-label">中奖号码</view>
            <view class="prize-value">{{prizeitem.number}}</view>
          </view>
          <view class="prize-item">
            <view class="prize-label">中奖期数</view>
            <view class="prize-value">{{prizeitem.period_date}}期</view>
          </view>
          <view class="prize-item">
            <view class="prize-label">中奖奖项</view>
            <view class="prize-value" style="color:#f44;font-weight:bold;">{{prizeitem.level_name}}</view>
          </view>
          <view class="prize-item" v-if="prizeitem.prize_text">
            <view class="prize-label">奖品</view>
            <view class="prize-value">{{prizeitem.prize_text}}</view>
          </view>
          <view class="prize-item">
            <view class="prize-label">状态</view>
            <view class="prize-value" :style="{color: auditColor(prizeitem)}">{{prizeitem.audit_status_text}}</view>
          </view>
          <block v-if="prizeitem.is_goods == 1 && prizeitem.audit_status == 1 && prizeitem.hx_code">
            <view class="prize-item" >
              <view class="prize-label">核销状态</view>
              <view class="prize-value">
                <text v-if="prizeitem.hx_status == 1" style="color:#999;">已核销</text>
                <text class="hx-btn" :style="{background:t('color1')}" v-else @tap.stop="showHxQr(prizeitem)">查看核销码</text>
              </view>
            </view>
            <view class="prize-item" v-if="prizeitem.hx_time>0 && prizeitem.hxtime_text">
              <view class="prize-label">核销时间</view>
              <view class="prize-value">{{prizeitem.hxtime_text}}</view>
            </view>
          </block>
        </view>
        <view class="prize-close" :style="{background:t('color1')}" @tap="closePrize">关闭</view>
      </view>
    </view>

    <popmsg ref="popmsg"></popmsg>
  </view>
</template>

<script>
  var app = getApp();
  export default {
    data() {
      return {
        loading: false,
        isload: false,
        datalist: [],
        pagenum: 1,
        nodata: false,
        nomore: false,
        qrshow: false,
        qrurl: '',
        prizeshow: false,
        prizeitem: {}
      };
    },
    onLoad: function() {
      this.getdata();
    },
    onPullDownRefresh: function() {
      this.getdata();
    },
    onReachBottom: function() {
      if (!this.nodata && !this.nomore) {
        this.pagenum = this.pagenum + 1;
        this.getdata(true);
      }
    },
    methods: {
      getdata: function(loadmore) {
        if (!loadmore) {
          this.pagenum = 1;
          this.datalist = [];
        }
        var that = this;
        var pagenum = that.pagenum;
        that.loading = true;
        that.nodata = false;
        that.nomore = false;
        app.post('ApiLuckyThree/myRecords', { pagenum: pagenum }, function(res) {
          that.loading = false;
          if (res.status == 1) {
            var data = res.datalist;
            if (pagenum == 1) {
              that.datalist = data;
              if (data.length == 0) {
                that.nodata = true;
              }
              that.loaded();
              that.isload = true;
            } else {
              if (data.length == 0) {
                that.nomore = true;
              } else {
                that.datalist = that.datalist.concat(data);
              }
            }
          } else {
            if (res.url) {
              app.alert(res.msg, function() {
                app.goto(res.url);
              });
            } else {
              app.error(res.msg || '加载失败');
            }
          }
        });
      },
      statusText: function(item) {
        if (item.status == 0) return '待选号';
        if (item.status == -1) return '已失效';
        if (item.lottery_status == 0) return '待开奖';
        if (item.lottery_status == 1) return '已中奖';
        if (item.lottery_status == 2) return '未中奖';
        return '';
      },
      statusColor: function(item) {
        if (item.status == -1) return '#989898';
        if (item.status == 0 || item.lottery_status == 0) return '#ff9800';
        if (item.lottery_status == 1) return '#f44';
        return '#999';
      },
      auditColor: function(item) {
        if (item.audit_status == 0) return '#ff9800';
        if (item.audit_status == 1) return '#18a058';
        if (item.audit_status == 2) return '#f44';
        return '#999';
      },
      showPrize: function(item) {
        this.prizeitem = item;
        this.prizeshow = true;
      },
      closePrize: function() {
        this.prizeshow = false;
      },
      showHxQr: function(item) {
        if (!item.hx_qrcode) {
          app.error('核销二维码生成中，请稍后重试');
          return;
        }
        this.qrurl = item.hx_qrcode;
        this.qrshow = true;
      },
      closeQr: function() {
        this.qrshow = false;
      },
      gopick: function(item) {
        uni.navigateTo({
          url: '/pagesC/luckythree/pick?rid=' + item.id
        });
      }
    }
  };
</script>

<style>
.content{width:94%;margin:20rpx 3%;}
.record-item{width:100%;background:#fff;border-radius:12rpx;margin-bottom:20rpx;overflow:hidden;}
.record-info{display:flex;}
.record-left{width:230rpx;background:linear-gradient(160deg,#ffe7c9 0%,#ffd19c 100%);display:flex;flex-direction:column;align-items:center;justify-content:center;padding:30rpx 0;}
.record-number{font-size:44rpx;font-weight:bold;color:#a05a00;letter-spacing:6rpx;}
.record-date{font-size:22rpx;color:#a05a00;margin-top:14rpx;}
.record-right{flex:1;padding:26rpx 24rpx;text-align:right;}
.record-status{font-size:30rpx;font-weight:bold;}
.record-meta{font-size:22rpx;color:#999;margin-top:8rpx;word-break:break-all;}
.record-right .btn1{display:inline-block;height:56rpx;line-height:56rpx;padding:0 30rpx;color:#fff;font-size:24rpx;border-radius:28rpx;margin-top:16rpx;}
.btn2{display:inline-block;height:52rpx;line-height:50rpx;padding:0 26rpx;color:#a05a00;font-size:24rpx;background:#fff;border:1rpx solid #ffb35c;border-radius:26rpx;margin-top:16rpx;}
.hx-btn{display:inline-block;margin-left:10rpx;padding:0 16rpx;height:36rpx;line-height:36rpx;font-size:22rpx;color:#fff;background:#18a058;border-radius:18rpx;}
.qr-mask{position:fixed;left:0;top:0;right:0;bottom:0;background:rgba(0,0,0,0.6);display:flex;align-items:center;justify-content:center;z-index:1001;}
.qr-box{width:520rpx;background:#fff;border-radius:16rpx;padding:40rpx 30rpx;display:flex;flex-direction:column;align-items:center;}
.qr-title{font-size:30rpx;font-weight:bold;color:#333;margin-bottom:30rpx;}
.qr-img{width:400rpx;height:400rpx;}
.qr-tip{font-size:24rpx;color:#999;margin-top:24rpx;}
.qr-close{margin-top:30rpx;width:100%;height:72rpx;line-height:72rpx;text-align:center;font-size:28rpx;color:#fff;background:#18a058;border-radius:36rpx;}
.prize-mask{position:fixed;left:0;top:0;right:0;bottom:0;background:rgba(0,0,0,0.6);display:flex;align-items:center;justify-content:center;z-index:999;}
.prize-box{width:600rpx;background:#fff;border-radius:16rpx;padding:40rpx 30rpx 30rpx;}
.prize-title{font-size:32rpx;font-weight:bold;color:#333;text-align:center;margin-bottom:20rpx;}
.prize-content{border-top:1rpx solid #f0f0f0;padding-top:10rpx;}
.prize-item{display:flex;align-items:center;justify-content:space-between;padding:18rpx 0;font-size:26rpx;}
.prize-label{color:#999;font-size:26rpx;}
.prize-value{color:#333;font-size:26rpx;text-align:right;flex:1;margin-left:20rpx;word-break:break-all;}
.prize-close{margin-top:20rpx;width:100%;height:72rpx;line-height:72rpx;text-align:center;font-size:28rpx;color:#fff;background:#18a058;border-radius:36rpx;}

</style>
