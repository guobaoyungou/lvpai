<template>
  <view class="container">
    <block v-if="isload">
      <!-- 验收信息卡片 -->
      <view class="card">
        <view class="card-body">
          <view v-for="(item, index) in formcontent" :key="index" class="field-item" v-if="item.show_form==1">
            <text class="field-label">{{ item.val1 }}</text>
            <view v-if="item.key === 'upload'" class="field-value">
              <image 
                v-if="detail['form' + index]" 
                :src="detail['form' + index]" 
                class="preview-img single" 
                mode="aspectFit"
                @tap="previewImage" 
                :data-url="detail['form' + index]"
              />
            </view>
						<view v-else-if="item.key === 'upload_video'" class="field-value">
							<view class="field-value">
								<video v-if="detail['form' + index]" class="video" id="video" style="z-index: 100;" :autoplay="false" :src="detail['form' + index]"></video>
							</view>
						</view>
						<view v-else-if="item.key === 'upload_pics'" class="field-value">
							<view class="field-value">
								<view v-for="(img, idx2) in (detail['form' + index] || [])" :key="idx2" class="upload-img-box">
									<image 
                    v-if="img"
										:src="img" 
										class="preview-img multi" 
										mode="aspectFill"
										@tap="previewImage" 
										:data-url="img"
									/>
								</view>
							</view>
						</view>
            <text v-else class="field-value text">{{ detail['form' + index] || '—' }}</text>
          </view>
					
          <view class="field-item">
            <text class="field-label">提交时间</text>
            <text class="field-value text">{{ detail.createtime || '—' }}</text>
          </view>
        </view>
      </view>

      <!-- 操作按钮 -->
      <view class="action-btn" v-if="order.yanshou_status == 1" @tap="yanshou" :data-id="detail.id" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}">
        验收合格 <text v-if="pay_balance==1">并支付尾款</text>
      </view>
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
      opt: {},
      loading: false,
      isload: false,
      detail: {},
      order: {},
      formcontent: [],
      pay_balance:1,//是否支付尾款
    };
  },
  onLoad: function (opt) {
    this.opt = app.getopts(opt);
    this.getdata();
  },
  onPullDownRefresh: function () {
    this.getdata();
  },
  methods: {
    getdata: function () {
      var that = this;
      that.loading = true;
      app.get('ApiYuyue/yanshoudetail', { orderid: that.opt.orderid }, function (res) {
        that.loading = false;
				if(res.status == 0){
					app.alert(res.msg,function(){
						app.goback();
					});
					return;
				}
        if (res.data) {
          that.formcontent = res.data.content;
          that.detail = res.data.detail;
          that.order = res.data.order;
          if(that.order && that.order.balance_pay_orderid == 0){
              that.pay_balance = 0;
          }
        }
        that.loaded();
      });
    },
    yanshou: function (e) {
      var that = this;
			if(that.pay_balance == 1){
				app.confirm('确定要验收合格并支付尾款吗?', function () {
					app.goto('/pagesM/pay/pay?id=' + that.order.balance_pay_orderid,'redirectTo');
				});
			}else{
				//修改完成状态
				that.loading = false;
				app.post('ApiYuyue/yanshouconfirm', { orderid: that.opt.orderid }, function (res) {
				  that.loading = false;
					if(res.status == 1){
						app.success(res.msg);
						setTimeout(function () {
							app.goto('/yuyue/yuyue/orderlist','redirect');
						}, 1000);
					}else{
						 app.error(res.msg);
					}
				});
			}
    },
    previewImage: function (e) {
      uni.previewImage({
        urls: [e.currentTarget.dataset.url]
      });
    }
  }
};
</script>

<style>
.container{min-height:100vh;background-color:#f5f6f8;padding-bottom:120rpx}
.card{background:#ffffff;border-radius:16rpx;margin:24rpx;overflow:hidden;box-shadow:0 2rpx 12rpx rgba(0,0,0,0.05)}
.card-header{padding:32rpx 24rpx 20rpx;border-bottom:1rpx solid #f0f0f0}
.card-title{font-size:32rpx;font-weight:bold;color:#333333}
.card-body{padding:0 24rpx 24rpx}
.field-item{display:flex;padding:28rpx 0;border-bottom:1rpx solid #f5f6f8}
.field-item:last-child{border-bottom:none}
.field-label{width:180rpx;font-size:28rpx;flex-shrink:0}
.field-value{flex:1;font-size:28rpx;color:#333333;text-align:right;word-break:break-all}
.field-value.text{line-height:1.5}
.preview-img.single{width:180rpx;height:180rpx}
.img-scroll{white-space:nowrap;display:flex;align-items:center}
.img-wrapper{display:inline-block;margin-right:16rpx}
.form-upload-multi-wrap {display: flex;flex-wrap: wrap;gap: 20rpx;padding: 12rpx 0;}
.preview-img.multi {width: 180rpx;height: 180rpx;}
/* 操作按钮 */
.action-btn {width: 90%;margin: 0 5%;height: 96rpx;line-height: 96rpx;border-radius: 48rpx;font-size: 32rpx;font-weight: 500;color: #fff;margin-top: 20rpx;text-align: center;}
</style>