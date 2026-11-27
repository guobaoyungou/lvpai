<template>
<view class="container" :style="form.form_query==1 && form.form_query_bgcolor ? 'min-height:100vh;background-color:'+form.form_query_bgcolor : ''">
	<block v-if="isload">
		<view class="orderinfo" :style="form.form_query==1 && form.form_query_bgcolor ? 'background-color:'+form.form_query_bgcolor+';color:'+form.form_query_txtcolor+'!important' : ''">
			<view class="item" v-if="form.show_name==1">
				<text class="t1">标题</text>
				<text class="t2">{{detail.title}}</text>
			</view>
			<block v-for="(item, index) in formcontent" :key="index" >
			<view class="item" v-if="!item.hidden && item.val12">
				<text class="t1" :class="item.key=='separate'?'title':''">{{item.val1}}</text>
				<text class="t2" v-if="item.key!='upload' && item.key!='upload_file' && item.key!='upload_video' && item.key!='upload_pics'">
				{{detail['form'+index]}}
				</text>
				
				<view class="t2" v-if="item.key=='upload'"><image :src="detail['form'+index]" style="width:50px" mode="widthFix" @tap="previewImage" :data-url="detail['form'+index]"></image></view>
				<!-- #ifdef !H5 && !MP-WEIXIN -->
				<view class="t2" v-if="item.key=='upload_file'" style="overflow: hidden;white-space: pre-wrap;word-wrap: break-word;color: #4786BC;">
						{{detail['form'+index]}}
				</view>
				<!-- #endif -->
				<!-- #ifdef H5 || MP-WEIXIN -->
				<view class="t2" v-if="item.key=='upload_file'"  @tap="download" :data-file="detail['form'+index]" style="overflow: hidden;white-space: pre-wrap;word-wrap: break-word;color: #4786BC;">
						点击下载查看
				</view>
				<!-- #endif -->
        <view class="t2" v-if="item.key=='upload_video'"><video :src="detail['form'+index]"  style="width:80%;height:300rpx;margin-top:20rpx"></video></view>
			</view>
			<view class="item" v-if="item.key=='map' && detail.show_distance" @tap="openLocation" :data-latitude="detail.adr_lat" :data-longitude="detail.adr_lon" >
				<text class="t1">
				</text>
				<view class="t2">
					距离您{{detail.distance}}
					<image :src="pre_url+'/static/img/b_addr.png'" style="width:26rpx;height:26rpx;margin-right:10rpx"/>
					点击导航
				</view>  
			</view>
      <view class="t2" v-if="item.key=='upload_pics'" >
        <block v-for="(item2,index2) in detail['form'+index]" :key="index2">
          <image :src="item2" mode="widthFix" @tap="previewImage" :data-url="item2" style="width:50px;margin-right: 10rpx;"></image>
        </block>
      </view>
			</block>
			
			<view class="feebox" v-if="detail.is_other_fee==1">
				<text class="title">费用明细</text>
				<view class="feelist">
					<view class="feeitem" v-for="(item,index) in detail.fee_items" :key="index">
						<view>{{item.name}}</view>
						<view class="price">￥{{item.money}}</view>
					</view>
				</view>
			</view>
			
			<view class="item" v-if="form.show_time==1">
				<text class="t1">提交时间</text>
				<text class="t2">{{detail.createtime}}</text>
			</view>
			<view class="item" v-if="form.show_audit==1">
				<text class="t1">审核状态</text>
				<text class="t2" v-if="detail.status==0 && (!detail.payorderid||detail.paystatus==1)" style="color:#88e">待确认</text>
				<text class="t2" v-if="detail.status==0 && detail.payorderid && detail.paystatus==0" style="color:red">待支付</text>
				<text class="t2" v-if="detail.status==1" style="color:green">已确认</text>
				<text class="t2" v-if="detail.status==2" style="color:red">已驳回</text>
				<text class="t2" v-if="detail.status==3" style="">退款待审核</text>
				<text class="t2" v-if="detail.status==4" style="color:red">已退款</text>
				<text class="t2" v-if="detail.status==5" style="">退款已驳回</text>
			</view>
			<view class="item" v-if="detail.status==2 && detail.reason">
				<text class="t1">驳回原因</text>
				<text class="t2" style="color:red">{{detail.reason}}</text>
			</view>
			<view class="item" v-if="detail.reply_content && detail.show_reply_content" style="flex-direction: column;">
				<text class="t1" style="width:100%;margin-bottom:30rpx;">回复内容</text>
				<view style="width:100%;">
					<parse :content="detail.reply_content" @navigate="navigate"></parse>
				</view>
			</view>
			<block v-if="detail.payorderid">
        <view class="item" v-if="detail.yx_order_discount_rand && detail.discount_rand_money>0">
          <text class="t1">随机立减</text>
          <text class="t2" style="font-size:32rpx;color:#e94745">-￥{{detail.discount_rand_money}}</text>
        </view>
				<view class="item">
					<text class="t1">付款金额</text>
					<text class="t2" style="font-size:32rpx;color:#e94745">￥{{detail.money}}</text>
				</view>
				<view class="item">
					<text class="t1">付款方式</text>
					<text class="t2">{{detail.paytype || ''}}</text>
				</view>
				<view class="item">
					<text class="t1">付款状态</text>
					<text class="t2" v-if="detail.paystatus==1 && detail.isrefund==0" style="color:green">已付款</text>
					<text class="t2" v-if="detail.paystatus==1 && detail.isrefund==1" style="color:red">已退款</text>
					<text class="t2" v-if="detail.paystatus==0" style="color:red">未付款</text>
				</view>
				<view class="item" v-if="detail.paystatus>0 && detail.paytime">
					<text class="t1">付款时间</text>
					<text class="t2">{{detail.paytime}}</text>
				</view>
        <view class="item" v-if="detail.status > 2 && detail.refund_name">
          <text class="t1">退款状态</text>
          <text class="t2">{{detail.refund_name}}</text>
        </view>
        <view class="item" v-if="detail.status == 4 && detail.refund_review_time">
          <text class="t1">退款时间</text>
          <text class="t2">{{detail.refund_review_time}}</text>
        </view>
        <view class="item" v-if="detail.status == 5 && detail.refund_review_remark">
          <text class="t1">退款驳回原因</text>
          <text class="t2">{{detail.refund_review_remark}}</text>
        </view>
			</block>
			
			<block v-if="detail.form_hxqrcode && hexiaoqr && form.hxqrcode_status == 1 && (form.payset == 0 || detail.paystatus == 1)">
				<view class="item">
					<text class="t1">核销状态</text>
					<text class="t2" v-if="detail.hexiao_status==0" style="color:#88e">待核销</text>
					<text class="t2" v-if="detail.hexiao_status==1" style="color:green">已核销</text>
				</view>
<!--				<view class="item flex-col flex-y-center" v-if="detail.hexiao_status==0">-->
<!--					<view>核销码</view>-->
<!--					<image :src="hexiaoqr" style="width:250rpx;height:250rpx" @tap="previewImage" :data-url="hexiaoqr"></image>-->
<!--				</view>-->
			</block>
      <block v-if="xystatus == 1">
        <view class="xycss1 dp-form-item">
          <text>我已阅读并同意</text>
          <text @tap="showxieyiFun" :style="{color:t('color1')}">{{form.agree_title}}</text>
        </view>
      </block>

      <view v-if="showxieyi" class="xieyibox">
        <view class="xieyibox-content">
          <view style="overflow:scroll;height:100%;">
            <parse :content="form.agree_desc" @navigate="navigate"></parse>
          </view>
          <view style="position:absolute;z-index:9999;bottom:10px;left:0;right:0;margin:0 auto;text-align:center; width: 50%;height: 60rpx; line-height: 60rpx; color: #fff; border-radius: 8rpx;" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}"  @tap="hidexieyi">{{form.agree_button}}</view>
        </view>
      </view>
			
		</view>

		
		<view style="width:100%;height:calc(160rpx + env(safe-area-inset-bottom));"></view>

		<view class="bottom notabbarbot pagesA_form_formdetail_bottom" v-if="opt.op != 'view'">
      <!-- #ifdef H5 || MP-WEIXIN -->
      <view class="btn2" v-if="detail.is_ht && detail.contract_file" @tap="download" :data-file="detail.contract_file">查看合同</view>
      <!-- #endif -->
      <view class="btn2" @click="refund" v-if="detail.form_order_refund && detail.payorderid && detail.paystatus==1 && detail.hexiao_status==0" :data-id="detail.id">退款</view>
      <view class="btn2" @click="showQr" v-if="detail.form_hxqrcode && hexiaoqr && form.hxqrcode_status == 1 && (form.payset == 0 || detail.paystatus == 1) && detail.hexiao_status==0 && detail.status!=4">核销码</view>
			<view class="btn2" @tap="todel" :data-id="detail.id">删除</view>
			<view class="btn2" @tap="goto" :data-url="detail.fromurl+'&fromrecord='+detail.id+'&type=edit'" v-if="detail.fromurl && detail.edit_status">{{detail.edit_name?detail.edit_name:'编辑'}}</view>
			<view class="btn2" @tap="goto" :data-url="detail.fromurl+'&fromrecord='+detail.id" v-if="detail.fromurl && detail.againsubmit && detail.hexiao_status!=1">{{againname}}</view>
			<block v-if="detail.payorderid && detail.paystatus==0">
				<view class="btn1" :style="{background:t('color1')}" @tap="goto" :data-url="'/pagesM/pay/pay?id=' + detail.payorderid">去付款</view>
			</block>
		</view>
	</block>
  <uni-popup id="dialogQr" ref="dialogQr" type="dialog" :key="'popup_qr'">
    <view class="hxqrbox">
      <image :src="hexiaoqr" @tap="previewImage" :data-url="hexiaoqr" class="img"/>
        <view class="txt">请出示核销码给核销员进行核销</view>
        <view class="close" @tap="closeQr">
        <image :src="pre_url+'/static/img/close2.png'" style="width:100%;height:100%"/>
      </view>
    </view>
  </uni-popup>
  <uni-popup id="dialogRefund" ref="dialogRefund" type="dialog" :key="'popup_refund'">
    <view class="uni-popup-dialog">
      <view class="uni-dialog-title">
        <text class="uni-dialog-title-text">退款申请</text>
      </view>
      <view class="uni-dialog-content">
        <view>
<!--          <view class="flex-y-center flex-x-center" style="margin:20rpx 20rpx;height: 80rpx">-->
<!--            <view style="font-size:28rpx;color:#555">退款金额：</view>-->
<!--            <input type="text" placeholder="请输入退款金额" @input="refundMoney" adjust-position="false" :value="refundTotalprice" style="border: 1px #eee solid;height:70rpx;border-radius:4px;flex:1;font-size:28rpx;padding:0 10rpx"/>-->
<!--          </view>-->
          <view class="flex-y-center flex-x-center" style="margin:20rpx 20rpx;height: 80rpx;">
            <view style="font-size:28rpx;color:#555">退款原因：</view>
            <input type="text" placeholder="请输入退款原因" @input="refundMoneyReason" adjust-position="false" style="border: 1px #eee solid;height:70rpx;border-radius:4px;flex:1;font-size:28rpx;padding:0 10rpx"/>
          </view>
        </view>
      </view>
      <view class="uni-dialog-button-group">
        <view class="uni-dialog-button" @click="dialogRefundClose">
          <text class="uni-dialog-button-text">取消</text>
        </view>
        <view class="uni-dialog-button uni-border-left" @click="gotoRefundMoney()">
          <text class="uni-dialog-button-text uni-button-color">确定</text>
        </view>
      </view>
    </view>
  </uni-popup>
	<loading v-if="loading"></loading>
	<dp-tabbar :opt="opt"></dp-tabbar>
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
			
			detail:{},
			formcontent:[],
			againname:'',
			form:{},
			latitude:'',
			longitude:'',
			hexiaoqr:'',//核销码
			pre_url: app.globalData.pre_url,
      refundReason:'',//退款理由
      refundTotalprice:0,//退款总金额
      xystatus:0,
      showxieyi:false,
    };
  },
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    // 页面加载时确保关闭所有弹窗，防止状态残留
    this.closeAllDialogs();
    this.getdata();
  },
  onShow: function () {
    // 页面显示时（包括从其他页面返回）也确保关闭弹窗
    this.closeAllDialogs();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
    closeAllDialogs: function () {
      if (this.$refs.dialogQr) {
        this.$refs.dialogQr.close();
      }
      if (this.$refs.dialogRefund) {
        this.$refs.dialogRefund.close();
      }
    },
		getdata: function () {
			var that = this;
      // 获取数据前也关闭一下弹窗
      that.closeAllDialogs();
			that.loading = true;
			app.get('ApiMy/formdetail', {id: that.opt.id,op:that.opt.op,latitude:that.latitude,longitude:that.longitude}, function (res) {
				that.loading = false;
				that.form = res.form;
				that.formcontent = res.formcontent;
				that.detail = res.detail;
				that.againname = res.againname;
        that.refundTotalprice = that.detail.money || '';
        that.xystatus = that.form.xystatus || 0;
				if(res.detail.hexiao_qr) that.hexiaoqr = res.detail.hexiao_qr;
				
				if(res.status == 0){
					app.error(res.msg);
					setTimeout(function () {
						app.goto(res.redirect_url);
					}, 3000);
					return;
				}
				
				if(res.detail.show_distance && !res.detail.distance){
					app.getLocation(function(resL){
						that.latitude = resL.latitude
						that.longitude = resL.longitude
						that.getdata()
					})
				}
				that.loaded();
			});
		},
		todel:function(e){
			var id = e.currentTarget.dataset.id;
			app.confirm('确定要删除吗?',function(){
				app.showLoading('删除中');
        app.post('ApiMy/formdelete', {id: id}, function (data) {
					app.showLoading(false);
          app.success(data.msg);
          setTimeout(function () {
            app.goback(true);
          }, 1000);
        });
			})
		},
		download:function(e){
			var that = this;
			var file = e.currentTarget.dataset.file;
			// #ifdef H5
					window.location.href= file;
			// #endif
			
			// #ifdef MP-WEIXIN
			uni.downloadFile({
				url: file, 
				success: (res) => {
					var filePath = res.tempFilePath;
					if (res.statusCode === 200) {
						uni.openDocument({
							filePath: filePath,
							showMenu: true,
							success: function (res) {
								console.log('打开文档成功');
							}
						});
					}
				}
			});
			// #endif
		},
		openLocation:function(e){
			//console.log(e)
			var latitude = parseFloat(e.currentTarget.dataset.latitude)
			var longitude = parseFloat(e.currentTarget.dataset.longitude)
			var address = e.currentTarget.dataset.address

      //#ifdef H5 || APP-PLUS
      if(app.globalData.map_selection && app.globalData.map_selection == 1){
        var company = address;
        //打开高德地图
        var amapurl = '/pagesD/map/amaplocation?lat=' + latitude + '&lng=' + longitude + '&name=' + encodeURIComponent(company || address) + '&address=' + encodeURIComponent(address);
        app.goto(amapurl);
        return;
      }
      //#endif

			uni.openLocation({
			 latitude:latitude,
			 longitude:longitude,
			 name:address,
			 scale: 13
		 })		
		},
    //查看核销码
    showQr:function(e){
      if (this.$refs.dialogQr) {
        this.$refs.dialogQr.open();
      }
    },
    closeQr:function(){
      if (this.$refs.dialogQr) {
        this.$refs.dialogQr.close();
      }
    },
    //申请退款
    refund:function(e){
      if (this.$refs.dialogRefund) {
        this.$refs.dialogRefund.open();
      }
    },
    dialogRefundClose:function(){
      this.refundReason = '';
      if (this.$refs.dialogRefund) {
        this.$refs.dialogRefund.close();
      }
    },
    refundMoneyReason:function(e){
      this.refundReason = e.detail.value;
    },
    refundMoney:function(e){
      this.refundTotalprice = e.detail.value;
    },
    gotoRefundMoney:function(){
      var that = this;
      var id = that.detail.id;
      that.refundTotalprice = that.detail.money;
      if(that.refundTotalprice <= 0){
        app.error('退款金额必须大于0');
        return;
      }
      if(that.refundTotalprice > that.detail.money){
        app.error('退款金额不能超过实际付款金额');
        return;
      }
      app.confirm('确定要申请退款吗?',function(){
        app.showLoading('申请中');
        app.post('ApiMy/formOrderRefund', {id: id,refundTotalprice:that.refundTotalprice,refundReason:that.refundReason}, function (data) {
          app.showLoading(false);
          that.refundReason = '';
          that.dialogRefundClose();
          app.success(data.msg);
          that.getdata();
        });
      })
    },
    showxieyiFun: function () {
      this.showxieyi = true;
    },
    hidexieyi: function () {
      this.showxieyi = false;
    },
  }
};
</script>
<style>
.container{padding-top:10rpx}
.orderinfo{ width:100%;padding: 14rpx 3%;background: #FFF;}
.orderinfo .item{display:flex;width:100%;padding:20rpx 0;border-bottom:1px dashed #ededed;}
.orderinfo .item:last-child{ border-bottom: 0;}
.orderinfo .item .t1{width:200rpx;}
.orderinfo .item .t1.title{font-size: 36rpx;font-weight: 600;line-height: 80rpx;width:100%}
.orderinfo .item .t2{flex:1;text-align:right}
.orderinfo .item .red{color:red}

.bottom{ width: 100%; padding: 20rpx;background: #fff; position: fixed; bottom: 0px;left: 0px;display:flex;justify-content:flex-end;align-items:center;flex-wrap: wrap;}

.btn1{margin-left:20rpx;min-width:160rpx;padding: 0 20rpx;height:60rpx;line-height:60rpx;color:#fff;border-radius:3px;text-align:center;}
.btn2{margin-left:20rpx;width:160rpx;height:60rpx;line-height:60rpx;color:#333;background:#fff;border:1px solid #cdcdcd;border-radius:3px;text-align:center;}
.btn3{position:absolute;top:60rpx;right:10rpx;font-size:24rpx;width:120rpx;height:50rpx;line-height:50rpx;color:#333;background:#fff;border:1px solid #cdcdcd;border-radius:3px;text-align:center}

.feebox{border-bottom:1px dashed #ededed;padding: 20rpx 0;}
.feelist{line-height: 50rpx;font-size: 24rpx;}
.feeitem{display: flex;align-items: center;justify-content: space-between;}
.feeitem .price{color: #e9393b;}
.feebox .title{ 
	font-size: 28rpx;
	color: #9c9c9c;
	border-bottom: 2rpx solid #d2d1d1;
	padding-bottom: 4rpx;
	display: inline-block;
	margin-bottom: 8rpx;
}
.hxqrbox{background:#fff;padding:50rpx;position:relative;border-radius:20rpx}
.hxqrbox .img{width:400rpx;height:400rpx}
.hxqrbox .txt{color:#666;margin-top:20rpx;font-size:26rpx;text-align:center}
.hxqrbox .close{width:50rpx;height:50rpx;position:absolute;bottom:-100rpx;left:50%;margin-left:-25rpx;border:1px solid rgba(255,255,255,0.5);border-radius:50%;padding:8rpx}
.uni-popup-dialog {width: 300px;border-radius: 5px;background-color: #fff;}
.uni-dialog-title {display: flex;flex-direction: row;justify-content: center;padding-top: 15px;padding-bottom: 5px;}
.uni-dialog-title-text {font-size: 16px;font-weight: 500;}
.uni-dialog-content {display: flex;flex-direction: row;justify-content: center;align-items: center;padding: 5px 15px 15px 15px;}
.uni-dialog-button-group {display: flex;flex-direction: row;border-top-color: #f5f5f5;border-top-style: solid;border-top-width: 1px;}
.uni-dialog-button {display: flex;flex: 1;flex-direction: row;justify-content: center;align-items: center;height: 45px;}
.uni-border-left {border-left-color: #f0f0f0;border-left-style: solid;border-left-width: 1px;}
.uni-dialog-button-text {font-size: 14px;}
.uni-button-color {color: #007aff;}
.xycss1{line-height: 60rpx;font-size: 24rpx;overflow: hidden;margin-top: 20rpx;}
.xieyibox{width:100%;height:100%;position:fixed;top:0;left:0;z-index:99;background:rgba(0,0,0,0.7)}
.xieyibox-content{width:90%;margin:0 auto;height:80%;margin-top:20%;background:#fff;color:#333;padding:5px 10px 50px 10px;position:relative;border-radius:2px}

/* H5 PC 居中；窄屏 max-width 不生效与原来一致；专用类不误伤其他 .bottom */
.pagesA_form_formdetail_bottom{max-width:750px;left:50%;transform:translateX(-50%);box-sizing:border-box;}
</style>