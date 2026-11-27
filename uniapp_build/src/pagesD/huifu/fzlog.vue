<template>
<view class="container">
	<block v-if="isload">
		<dd-tab :itemdata="['全部','待分账','已分账','分账失败']" :itemst="['-1','0','1','2']" :st="st" :isfixed="false" @changetab="changetab"></dd-tab>
		<!-- 卡片列表 -->
		    <view class="card-list">
		      <view class="card-item" v-for="item in datalist" >
		      
		
        <!-- 订单信息 -->
        <view class="order-header">
          <text class="order-title">{{item.title}}</text>
          <view class="order-meta">
            <text class="meta-item" v-if="item.tablename">来自模块：{{item.tablename == 'shop' ? '商城' : item.tablename == 'maidan' ? '买单' : item.tablename == 'lot_device' ? '物联网设备' : item.tablename}}</text>
            <text class="meta-item">订单号：{{item.ordernum}}</text>
            <text class="meta-item" v-if="item.imei">设备IMEI：{{item.imei}}</text>
          </view>
        </view>
		
		        <!-- 支付信息（每条单独一行） -->
		        <view class="form-row">
		          <text class="label">汇付ID</text>
		          <view class="content text-content">
		            <text class="single-line">{{item.huifu_id}}</text>
		          </view>
		        </view>
				
				<view class="form-row">
				  <text class="label">汇付流水号</text>
				  <view class="content text-content">
					<text class="single-line">{{item.hf_seq_id}}</text>
					</view>
				</view>	
		
        <!-- 分账明细 -->
        <view class="fenzhang-section">
          <view class="fenzhang-title">分账明细</view>
          <view v-if="item.fenzhangdata" v-for="(item2,index) in item.fenzhangdata" class="fenzhang-item">
            <text class="fenzhang-label">商户号：</text>
            <text class="fenzhang-value">{{item2.huifu_id}}</text>
            <text class="fenzhang-label" style="margin-left: 20rpx;">分账金额：</text>
            <text class="fenzhang-amount">¥{{item2.div_amt}}</text>
          </view>
         
        </view>
		
        <!-- 底部状态分割行 -->
        <view class="status-bar">
          <text class="create-time" v-if="item.createtime">{{item.createtime}}</text>
          <text class="status-tag" :class="{ 'wait': item.isfenzhang == 0, 'done': item.isfenzhang == 1, 'fail': item.isfenzhang == 2 }">
            {{item.isfenzhang == 0 ? '待分账' : item.isfenzhang == 1 ? '已分账' : item.isfenzhang == 2 ? '分账失败' : ''}}
          </text>
        </view>
		      </view>
		    </view>
	</block>
	<nodata v-if="nodata"></nodata>
	<nomore v-if="nomore"></nomore>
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
			
      nodata: false,
      nomore: false,
      st: -1,
      datalist: [],
			textset:{},
      pagenum: 1,
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.st = this.opt.st || 0;
		var that = this;
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  onReachBottom: function () {
    if (!this.nodata && !this.nomore) {
      this.pagenum = this.pagenum + 1;
      this.getdata(true);
    }
  },
  methods: {
    getdata: function (loadmore) {
			if(!loadmore){
				this.pagenum = 1;
				this.datalist = [];
			}
      var that = this;
      var st = that.st;
      var pagenum = that.pagenum;
			that.loading = true;
			that.nodata = false;
      that.nomore = false;
      app.post('ApiAgent/getHuifuFzLog', {st: st,pagenum: pagenum}, function (res) {
				that.loading = false;
        var data = res.data;
        if (pagenum == 1) {
					that.textset = app.globalData.textset;
					
          that.datalist = data;
          if (data.length == 0) {
            that.nodata = true;
          }
					that.loaded();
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
    changetab: function (st) {
      this.st = st;
      uni.pageScrollTo({
        scrollTop: 0,
        duration: 0
      });
      this.getdata();
    }
  }
};
</script>
<style>


.card-list {
  display: flex;
  flex-direction: column;
  gap: 24rpx;
  padding: 24rpx;
}
.card-item {
  background: #ffffff;
  border-radius: 16rpx;
  padding: 30rpx;
  box-shadow: 0 2rpx 12rpx rgba(0, 0, 0, 0.08);
}

.card-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 24rpx;
}
.head-left {
  display: flex;
  align-items: center;
  gap: 16rpx;
}
.id-text {
  font-weight: bold;
  font-size: 28rpx;
}
.time-text {
  color: #666;
  font-size: 24rpx;
}
.form-row {
  display: flex;
  margin-bottom: 20rpx;
}
.label {
  width: 140rpx;
  color: #999;
  font-size: 26rpx;
  flex-shrink: 0;
}
.content {
  flex: 1;
  font-size: 26rpx;
  color: #333;
}
.order-header {
  margin-bottom: 24rpx;
  padding-bottom: 20rpx;
  border-bottom: 1rpx solid #f0f0f0;
}
.order-title {
  font-size: 32rpx;
  font-weight: bold;
  color: #333;
  display: block;
  margin-bottom: 12rpx;
}
.order-meta {
  display: flex;
  flex-direction: column;
  gap: 6rpx;
}
.meta-item {
  font-size: 24rpx;
  color: #999;
}
.fenzhang-section {
  background: #f8f9fa;
  border-radius: 8rpx;
  padding: 20rpx;
  margin-top: 24rpx;
}
.fenzhang-title {
  font-size: 26rpx;
  font-weight: 700;
  color: #999;
  margin-bottom: 16rpx;
}
.fenzhang-item {
  display: flex;
  flex-wrap: nowrap;
  font-size: 24rpx;
  line-height: 1.6;
  padding: 8rpx 0;
  border-bottom: 1rpx solid #e8e8e8;
  overflow: hidden;
}
.fenzhang-value {
  color: #333;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 230rpx;
}
.fenzhang-amount {
  color: #ff4d4f;
  font-weight: 500;
  white-space: nowrap;
}
.fenzhang-item:last-child {
  border-bottom: none;
}
.fenzhang-label {
  color: #999;
}
.fenzhang-value {
  color: #333;
}
.fenzhang-amount {
  color: #ff4d4f;
  font-weight: 500;
}
.member-content {
  display: flex;
  align-items: center;
  gap: 12rpx;
}
.avatar {
  width: 60rpx;
  height: 60rpx;
  border-radius: 8rpx;
}
.text-content {
  display: flex;
  flex-direction: column;
  gap: 8rpx;
}
.single-line {
  word-break: break-all; 
  line-height: 1.6;
}

.status-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-top: 24rpx;
  padding-top: 24rpx;
  border-top: 1rpx dashed #eeeeee;
}
.create-time {
  font-size: 24rpx;
  color: #999;
}

.status-tag {
  padding: 6rpx 20rpx;
  border-radius: 6rpx;
  font-size: 24rpx;
}
.wait {
  background: #fff2f2;
  color: #f53f3f;
}
.done {
  background: #f0fff4;
  color: #00b42a;
}
.fail {
  background: #fff7e6;
  color: #fa8c16;
}
</style>