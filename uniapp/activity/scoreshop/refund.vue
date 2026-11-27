<template>
<view class="container">
  <block v-if="isload">
    <form @submit="formSubmit" @reset="formReset" report-submit="true">
      <view v-if="showrefundtype" class="form-item" style="display: flex;justify-content: space-between;">
        <view class="label" style="width: auto;">退款类型</view>
        <view class="flex">
          <picker @change="refundtypeChange" :value="refundtypeindex" :range="refundtypelist" range-key='name' style="width: 100%;line-height: 60rpx;">
            <view style="width: 100%;display: flex;justify-content: space-between;align-items: center;">
              <view style="max-width: 450rpx;margin-right: 10rpx;">{{refundtypelist[refundtypeindex]['name']}}</view>
              <image :src="pre_url+'/static/img/arrowright.png'" style="width: 30rpx;height: 30rpx;"></image>
            </view>
          </picker>
        </view>
      </view>
      <view v-if="showrefundmobile" class="form-item">
        <text class="label">退款手机号</text>
        <view class="input-item">
          <input name="mobile" type="text" value="" placeholder="请输入用于联系的手机号" style="border:2rpx solid #f1f1f1;background-color: #fff;"></input>
        </view>
      </view>
      
      <view v-if="showrefundpics" class="form-item flex-col">
      	<view class="label">上传图片</view>
      	<view id="refund_picspreview" class="flex" style="flex-wrap:wrap;padding-top:20rpx">
      		<view v-for="(item, index) in refund_pics" :key="index" class="layui-imgbox">
      			<view class="layui-imgbox-close" @tap="removeimg" :data-index="index" data-field="refund_pics"><image :src="pre_url+'/static/img/ico-del.png'"></image></view>
      			<view class="layui-imgbox-img"><image :src="item" @tap="previewImage" :data-url="item" mode="widthFix"></image></view>
      		</view>
      		<view class="uploadbtn" :style="'background:url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 60rpx;background-size:80rpx 80rpx;background-color:#F3F3F3;'" @tap="uploadimg" data-field="refund_pics" v-if="refund_pics.length<refund_pics_num"></view>
      	</view>
      </view>

      <view class="form-item">
        <text class="label">退款原因</text>
        <view class="input-item"><textarea placeholder="请输入退款原因" placeholder-style="color:#999;padding:10rpx" name="reason" style="border:2rpx solid #f1f1f1;background-color: #fff;width: 100%;"></textarea></view>
      </view>
      <view class="form-item">
        <text class="label">退款金额(元)</text>
        <view class="flex"><input name="money" type="digit" disabled="true" :value="totalprice" placeholder="请输入退款金额" placeholder-style="color:#999;"></input></view>
      </view>
      <view class="form-item">
        <text class="label">退回{{t('积分')}}</text>
        <view class="flex"><input name="score" type="number" disabled="true" :value="totalscore" placeholder="请输入退款金额" placeholder-style="color:#999;"></input></view>
      </view>
      <button class="ref-btn" form-type="submit">确定</button>
    </form>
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

      orderid: '',
      totalprice: 0,
      totalscore: 0,
      
      showrefundtype:false,//是否显示退款类型
      refundtypeindex:0,//退款类型数据默认key
      refundtypelist:{},//退款类型数据
      refundtype:0,//选择的退款类型
      showrefundmobile:false,//是否显示退款手机号
      showrefundpics:false,//是否显示退款退款图片
      refund_pics:[],//退款图片
      refund_pics_num:3,//退款图片数量
      mobile:'',//手机号
      ispost:false//是点击已提交
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.orderid = this.opt.orderid;
		this.totalprice = this.opt.price;
    this.totalscore = this.opt.score;
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
		getdata: function () {
      var that = this;
      that.loading = true;
      app.post('ApiScoreshop/refundinit', {orderid:that.orderid}, function (res) {
        that.loading = false;
        if(res.status == 1){

          that.showrefundtype = res.showrefundtype || false;
          if(that.showrefundtype){
            that.refundtypelist = res.refundtypelist;
            that.refundtype = res.refundtypelist[0]['type'];
          } 
          that.showrefundmobile = res.showrefundmobile || false;
          that.showrefundpics = res.showrefundpics || false;
          if(that.showrefundpics){
            if(res.refund_pics_num) that.refund_pics_num = res.refund_pics_num;
          }
          that.tmplids = res.tmplids;
          that.loaded();
        }else{
          app.alert(res.msg,function(){
            app.goback();
          });
          return
        }
      });
    },
    formSubmit: function (e) {
      var that = this;
      var orderid = that.orderid;
      var reason = e.detail.value.reason;
      var money = parseFloat(e.detail.value.money);
      var score = parseInt(e.detail.value.score);

      if (reason == '') {
        app.alert('请填写退款原因');
        return;
      }
      
      var refundtype = that.refundtype;
      var refundtype_name = '';
      var mobile = e.detail.value.mobile;
      var refund_pics = that.refund_pics;
      if(that.showrefundtype){
        if(refundtype<=0){
          app.alert('请选择退款类型');
          return;
        }
        refundtype_name = that.refundtypelist[that.refundtypeindex]['name'];
      } 
      if(that.showrefundmobile && !mobile){
        app.alert('请填写退款手机号');
        return;
      }
      if(that.showrefundpics && (!refund_pics || refund_pics.length<=0)){
        app.alert('请上传图片');
        return;
      }
      if(that.ispost) return;
      that.ispost = true;
    
			app.showLoading('提交中');
      app.post('ApiScoreshop/refund', {orderid: orderid,reason: reason,money: money,score:score,refundtype:refundtype,refundtype_name:refundtype_name,refund_pics:refund_pics,mobile:mobile}, function (res) {
        app.showLoading(false);
        app.alert(res.msg);
        if (res.status == 1) {
          that.subscribeMessage(function () {
            setTimeout(function () {
              app.goback(true);
            }, 1000);
          });
        }
      });
    },
    refundtypeChange:function(e){
      var that = this;
      var refundtypeindex  = e.detail.value;
      that.refundtypeindex = refundtypeindex;
      that.refundtype      = that.refundtypelist[refundtypeindex]['type'];
    },
    uploadimg:function(e){
      var that = this;
      var field= e.currentTarget.dataset.field
      var pics = that[field]
      if(!pics) pics = [];
      app.chooseImage(function(urls){
        for(var i=0;i<urls.length;i++){
          pics.push(urls[i]);
        }
      },1)
    },
    removeimg:function(e){
      var that = this;
      var index= e.currentTarget.dataset.index
      var field= e.currentTarget.dataset.field
      var pics = that[field]
      pics.splice(index,1)
    },
  }
};
</script>
<style>
.form-item{ width:100%;background: #fff; padding: 20rpx;}
.form-item .label{ width:100%;height:60rpx;line-height:60rpx}
.form-item .input-item{ width:100%;}
.form-item input{ width:100%;border: 1px #eee solid;padding: 10rpx;height:80rpx; background-color: #EEEEEE;}
.form-item input{ width:100%;border: 1px #eee solid;padding: 10rpx;height:80rpx}
.form-item .mid{ height:80rpx;line-height:80rpx;padding:0 20rpx;}
.ref-btn{ width: 90%; margin: 0 5%; height: 40px; line-height: 40px; text-align: center; color: #fff; font-size: 16px; border-radius: 8px;border: none; background: #ff8758; }

.layui-imgbox{margin-right:16rpx;margin-bottom:10rpx;font-size:24rpx;position: relative;}
.layui-imgbox-img{display: block;width:200rpx;height:200rpx;padding:2px;border: #d3d3d3 1px solid;background-color: #f6f6f6;overflow:hidden}
.layui-imgbox-img>image{max-width:100%;}
.layui-imgbox-repeat{position: absolute;display: block;width:32rpx;height:32rpx;line-height:28rpx;right: 2px;bottom:2px;color:#999;font-size:30rpx;background:#fff}
.uploadbtn{position:relative;height:200rpx;width:200rpx}
</style>