<template>
  <view class="container">
    <block v-if="isload">
      <view class="activity-box" :style="{background:'linear-gradient(135deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.82) 100%)'}">
        <view class="deco deco-a"></view>
        <view class="deco deco-b"></view>
        <view class="activity-name">{{info.name || '好运三连'}}</view>
        <view class="activity-tip" v-if="in_period == 1">订单实付满{{info.usemoney}}元即送选号机会 · 每日{{info.lottery_time}}开奖</view>
        <view class="activity-tip" v-else-if="info.activity_status == 0">活动已关闭</view>
        <view class="activity-tip" v-else>活动已结束</view>
      </view>
  
      <block v-if="!success">
        <view class="banner" v-if="info.pic1">
          <image :src="info.pic1" mode="widthFix"></image>
        </view>
        <!-- 上一期开奖号码 -->
        <view class="panel_last" v-if="info.last_lottery">
          <view class="last-title" :style="{backgroundColor:t('color1')}">开奖</view>
          <view class="last-date">{{info.last_lottery.period_date}}期   <text class="last-num" :style="{color:t('color1')}">{{info.last_lottery.lottery_num}}</text></view>
        </view>

        <!-- 选号 -->
        <view class="panel">
          <view class="panel-title">
            <text>选择你的好运号码</text>
            <text class="picked-num" :style="{color:t('color1')}">{{number}}</text>
          </view>
 
          <view class="num-row" v-for="(col,ci) in cols" :key="ci">
            <view class="row-label">{{col.label}}</view>
            <view class="digit-list">
              <view class="digit" v-for="d in digits" :key="d" @tap="chooseDigit(ci,d)"
                :class="{'active': col.v == d}" :style="col.v == d ? 'background:'+t('color1') : ''">{{d}}</view>
            </view>
          </view>
        </view>
        <view class="btn-box">
          <view class="btn" :style="{color:t('color1'),border:'1rpx solid '+t('color1')}" @tap="randomPick">随机生成</view>
          <view class="btn" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.9) 100%)'}" @tap="submit">确认选号</view>
        </view>
        <view class="go-record" @tap="gotoMyrecord" style="margin-top:30rpx;">
          <view class="go-record-content">
            <text class="go-record-bar" :style="{background:t('color1')}"></text>
            <text class="go-record-text">查看我的抽奖码</text>
            <text class="go-record-arrow" > › </text>
          </view>
        </view>
        <!-- 奖项预览入口：点击弹窗展示 -->
        <view class="go-record" v-if="info.prize_list && info.prize_list.length > 0" @tap="showPrize">
          <view class="go-record-content">
            <text class="go-record-bar" :style="{background:t('color1')}"></text>
            <text class="go-record-text">奖项预览</text>
            <text class="go-record-arrow" > › </text>
          </view>
        </view>
      </block>

      <block v-else>
        <!-- 选号成功 -->
        <view class="banner" style="padding:30rpx" v-if="info.pic2">
            <image :src="info.pic2" mode="widthFix"></image>
        </view>
        <view class="succ-box">
   
          <view class="succ-icon" :style="{background:t('color1')}">
            <text class="succ-tick"></text>
          </view>

          <view class="succ-title">选号成功</view>
          <view class="succ-label">我的号码</view>
          <view class="digit-show">
            <text class="digit-box succ" :style="{color:t('color1'),borderColor:t('color1')}" v-for="(d,i) in successDigits" :key="i">{{d}}</text>
          </view>
          <view class="succ-time">本期开奖时间：{{successLotteryTime}}</view>
          <view class="succ-btn" :style="{background:t('color1')}" @tap="gotoMyrecord">查看我的抽奖码</view>
        </view>

        <view class="rule-box" v-if="info.guize">
          <view class="rule-title">
            <text class="rule-bar" :style="{background:t('color1')}"></text>中奖规则说明
          </view>
          <rich-text :nodes="info.guize"></rich-text>
        </view>
      </block>


      <view style="height:100rpx;"></view>
    </block>
    <loading v-if="loading"></loading>

    <!-- 奖项预览弹窗 -->
    <view class="prize-mask" v-if="prizeshow" @tap="closePrize">
      <view class="prize-box" @tap.stop>
        <view class="prize-title">奖项预览</view>
        <view class="prize-content">
          <view class="prize-item" v-for="(p,i) in info.prize_list" :key="i">
            <view class="prize-label">{{p.level_name}}</view>
            <view class="prize-value">{{p.text}}</view>
          </view>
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
        rid: 0,
        orderid: 0,
        info: {},
        in_period: 0,
        cols: [
          { label: '第一位', v: 0 },
          { label: '第二位', v: 0 },
          { label: '第三位', v: 0 }
        ],
        digits: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
        success: false,
        successNumber: '',
        successLotteryTime: '',
        prizeshow: false,
        tmplids: []
      };
    },
    computed: {
      number: function() {
        return this.cols[0].v + '' + this.cols[1].v + '' + this.cols[2].v;
      },
      lastDigits: function() {
        return this.info.last_lottery ? (this.info.last_lottery.lottery_num + '').split('') : [];
      },
      successDigits: function() {
        return this.successNumber ? (this.successNumber + '').split('') : [];
      }
    },
    onLoad: function(opt) {
      var that = this;
      opt = app.getopts(opt);
      that.rid = opt.rid || 0;
      that.orderid = opt.orderid || 0;
      if (!that.rid && !that.orderid) {
        app.error('参数错误');
        setTimeout(function() {
          app.goback();
        }, 1000);
        return;
      }
      that.getset();
    },
    methods: {
      getset: function() {
        var that = this;
        that.loading = true;
        app.post('ApiLuckyThree/setInfo', {}, function(res) {
          that.loading = false;
          if (res.status == 1) {
            that.info = res.data;
            //console.log(that.info);
            that.in_period = res.data.in_period;
            that.tmplids = res.data.tmplids;
            that.isload = true;
          } else {
            app.alert(res.msg || '活动未配置');
          }
        });
      },
      chooseDigit: function(ci, d) {
        this.cols[ci].v = d;
      },
      randomPick: function() {
        for (var i = 0; i < 3; i++) {
          this.cols[i].v = Math.floor(Math.random() * 10);
        }
      },
      submit: function() {
        var that = this;
        if (that.in_period != 1) {
          app.error(that.info.activity_status == 0 ? '活动未开启' : '活动已结束');
          return;
        }
        app.showLoading('提交中');
        app.post('ApiLuckyThree/pick', {
          recordid: that.rid, 
          number: that.number,
          orderid: that.orderid
        }, function(res) {
          app.showLoading(false);
          if (res.status == 1) {
            if(that.tmplids.length > 0){
            	that.subscribeMessage((function () {
                that.successNumber = res.number;
                that.successLotteryTime = res.period_date + ' ' + res.lottery_time;
              }));
            }else{
                that.successNumber = res.number;
                that.successLotteryTime = res.period_date + ' ' + res.lottery_time;
            }
            that.success = true;
            uni.pageScrollTo({ scrollTop: 0, duration: 0 });
          } else {
            if (res.url) {
              app.alert(res.msg, function() {
                app.goto(res.url);
              });
            } else {
              app.error(res.msg);
            }
          }
        });
      },
      gotoMyrecord: function() {
        uni.navigateTo({
          url: '/pagesC/luckythree/myrecord'
        });
      },
      showPrize: function() {
        this.prizeshow = true;
      },
      closePrize: function() {
        this.prizeshow = false;
      }
    }
  };
</script>

<style>
.container{min-height:100vh;background:#f5f6f9;padding-bottom:60rpx;}
.activity-box{position:relative;width:100%;padding:64rpx 40rpx 40rpx;box-sizing:border-box;color:#fff;text-align:center;overflow:hidden;border-radius:0 0 36rpx 36rpx;}
.deco{position:absolute;border-radius:50%;background:rgba(255,255,255,0.12);}
.deco-a{width:280rpx;height:280rpx;top:-130rpx;right:-80rpx;}
.deco-b{width:180rpx;height:180rpx;bottom:-90rpx;left:-60rpx;background:rgba(255,255,255,0.08);}
.activity-name{position:relative;font-size:44rpx;font-weight:bold;letter-spacing:2rpx;margin-bottom:18rpx;}
.activity-tip{position:relative;font-size:24rpx;opacity:0.92;}
.panel{position:relative;margin:20rpx;background:#fff;border-radius:20rpx;padding:32rpx 24rpx;box-sizing:border-box;box-shadow:0 8rpx 24rpx rgba(31,45,61,0.06);}
.panel-title{font-size:28rpx;font-weight:bold;color:#333;margin-bottom:26rpx; height: 60rpx; display: flex; align-items: center;}
.digit-show{display:flex;justify-content:center;align-items:center;}
.digit-box{width:92rpx;height:92rpx;line-height:92rpx;text-align:center;font-size:46rpx;font-weight:bold;color:#fff;border-radius:50%;margin:0 18rpx;box-shadow:0 8rpx 16rpx rgba(31,45,61,0.16);}

.banner{ padding: 20rpx; width: 100%;}
.banner image{width: 100%;}
/*上一期开奖号码*/
.panel_last{display: flex; align-items: center; padding:20rpx; background: #fff; margin:0rpx 20rpx 0; border-radius: 10rpx;}
.last-title{font-size:24rpx;color:#fff;text-align:center; padding:0 12rpx; border-radius:12rpx; margin-right: 20rpx;}

.last-date{text-align:center;font-size:24rpx;color:#aaa;}
.last-num{font-size:26rpx;font-weight:bold;letter-spacing:6rpx;margin-left:18rpx; }

.last-empty{text-align:center;font-size:26rpx;color:#bbb;padding:24rpx 0; margin-left: 20rpx;}
.picked-tip{display:flex;align-items:center;justify-content:center;font-size:24rpx;color:#999;margin-bottom:26rpx;}
.picked-num{font-size:36rpx;font-weight:bold;letter-spacing:6rpx;margin-left:18rpx;}
.num-row{display:flex;align-items:center;margin-top:20rpx;}
.row-label{width:100rpx;flex-shrink:0;font-size:24rpx;color:#888;}
.digit-list{display:flex; flex-wrap: wrap; }
.digit{width:68rpx;line-height:68rpx;text-align:center;margin:10rpx;border-radius:50%;font-size:28rpx;color:#333;background:#f5f6f9;}
.digit.active{color:#fff;font-weight:bold;box-shadow:0 6rpx 14rpx rgba(0,0,0,0.16);}

.btn-box{display:flex;justify-content:center;align-items:center;}
.btn{width:45%;margin:24rpx auto 0;height:94rpx;line-height:94rpx;text-align:center;color:#fff;font-size:32rpx;font-weight:bold;border-radius:47rpx;box-shadow:0 12rpx 26rpx rgba(0,0,0,0.14);}
/*入口卡片：查看我的抽奖码 / 奖项预览*/
.go-record{margin:1rpx 20rpx 0;background:#fff;padding:20rpx 26rpx;box-shadow:0 8rpx 24rpx rgba(31,45,61,0.06);}
.go-record-content{ box-sizing:border-box;display:flex;align-items:center; }
.go-record-bar{width:8rpx;height:30rpx;border-radius:4rpx;margin-right:14rpx;}
.go-record-text{flex:1;font-size:28rpx;color:#333;}
.go-record-arrow{font-size:26rpx;margin-left:12rpx;}
.succ-box{position:relative;margin:0rpx 30rpx;background:#fff;border-radius:20rpx;padding:56rpx 24rpx 44rpx;box-sizing:border-box;text-align:center;box-shadow:0 8rpx 24rpx rgba(31,45,61,0.06);}
.succ-icon{position:relative;width:120rpx;height:120rpx;border-radius:50%;margin:0 auto 28rpx;box-shadow:0 10rpx 20rpx rgba(0,0,0,0.12);}
.succ-tick{position:absolute;left:52%;top:46%;width:42rpx;height:20rpx;border-left:6rpx solid #fff;border-bottom:6rpx solid #fff;transform:translate(-50%,-50%) rotate(-45deg);}
.succ-title{font-size:38rpx;font-weight:bold;color:#333;}
.succ-label{font-size:24rpx;color:#999;margin:24rpx 0 22rpx;}
.digit-box.succ{background:#fff;border:2rpx solid;box-shadow:0 8rpx 16rpx rgba(31,45,61,0.08);}
.succ-time{font-size:26rpx;color:#666;margin-top:34rpx;}
.succ-btn{width:520rpx;margin:44rpx auto 0;height:84rpx;line-height:84rpx;text-align:center;color:#fff;font-size:30rpx;font-weight:bold;border-radius:42rpx;box-shadow:0 10rpx 22rpx rgba(0,0,0,0.12);}
.rule-box{width:690rpx;margin:24rpx auto 0;background:#fff;border-radius:20rpx;padding:32rpx 26rpx;box-sizing:border-box;box-shadow:0 8rpx 24rpx rgba(31,45,61,0.06);}
.rule-title{display:flex;align-items:center;font-size:30rpx;font-weight:bold;color:#333;margin-bottom:20rpx;}
.rule-bar{width:8rpx;height:30rpx;border-radius:4rpx;margin-right:14rpx;}
.rule-box rich-text{font-size:26rpx;color:#666;line-height:40rpx;word-break:break-all;}
/*奖项预览弹窗*/
.prize-mask{position:fixed;left:0;top:0;right:0;bottom:0;background:rgba(0,0,0,0.6);display:flex;align-items:center;justify-content:center;z-index:999;}
.prize-box{width:600rpx;background:#fff;border-radius:16rpx;padding:40rpx 30rpx 30rpx;}
.prize-title{font-size:32rpx;font-weight:bold;color:#333;text-align:center;margin-bottom:20rpx;}
.prize-content{border-top:1rpx solid #f0f0f0;padding-top:10rpx;}
.prize-item{display:flex;align-items:center;justify-content:space-between;padding:18rpx 0;font-size:26rpx;}
.prize-label{color:#999;font-size:26rpx;}
.prize-value{color:#333;font-size:26rpx;text-align:right;flex:1;margin-left:20rpx;word-break:break-all;}
.prize-close{margin-top:20rpx;width:100%;height:72rpx;line-height:72rpx;text-align:center;font-size:28rpx;color:#fff;background:#18a058;border-radius:36rpx;}
</style>
