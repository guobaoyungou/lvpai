<template>
	<view class="container">
		<block v-if="isload">
			<!-- 顶部功能卡片区 -->
			<view class="func-card-wrap">
				<view class="func-card card-blue" @tap="handleCardTap('sound')">
					<view class="card-title">播报器</view>
					<view class="card-icon">	<image :src="pre_url+'/static/img/tjbusiness/bofangqi.png'"></image></view>
				
				</view>
				<view class="func-card card-pink" @tap="handleCardTap('staff')">
					<view class="card-title">店员管理</view>
					<view class="card-icon"><image :src="pre_url+'/static/img/tjbusiness/manager.png'"></image></view>
				</view>
				<view class="func-card card-pink" @tap="handleCardTap('edit')">
					<view class="card-title">资料修改</view>
					<view class="card-icon"><image :src="pre_url+'/static/img/tjbusiness/ziliao_edit.png'"></image></view>
				</view>
				<view class="func-card card-orange" @tap="handleCardTap('detail')">
					<view class="card-title">详细资料</view>
					<view class="card-icon"><image :src="pre_url+'/static/img/tjbusiness/ziliao_detail.png'"></image></view>
				</view>
			</view>

			<!-- 业务状态区 -->
			<!-- 进件后才可开通，开通后才可实名和签约 -->
			<view class="business-section">
				<view class="section-title">微信业务</view>
				<view class="status-row">
					<text class="status-label">进件状态：</text>
					<text class="status-success" v-if="detail.audit_status == 'S'">成功</text>
					<text class="status-wait" v-else-if="detail.audit_status == 'P'">审核中</text>
					<text class="status-fail" v-else-if="detail.audit_status == 'F'"  @tap="goto" :data-url="'apply?id=' + detail.id">进件失败
						<block v-if="detail.audit_desc">
							<text>，{{detail.audit_desc}}，</text>
							<text class="status-fail">去修改</text>
						</block>
					</text>
					<text class="status-success-orange" v-else @tap="goto" :data-url="'busiopen?type=wx&id=' + detail.id">去进件</text>
				</view>
				<block v-if="detail.audit_status == 'S' || (detail.audit_status == 'P' && !detail.apply_none)">
					<view class="status-row flex flex-wp">
						<view class="status-label">开通状态：</view>
						<view class="status-success" v-if="detail.wx_business_stat == 'S' || detail.wx_business_stat == 'Y'">成功</view>
						<view class="status-wait" v-else-if="detail.wx_business_stat == 'P'">审核中</view>
						<view class="status-fail" v-else-if="detail.wx_business_stat == 'F' "  @tap="goto" :data-url="'busiopen?type=wx&id=' + detail.id">开通失败</view>
				
						<block v-else-if="detail.wx_business_stat == 'N'" >
							<view class="status-fail"  >审核拒绝</view>
							<block v-if="detail.wx_business_desc">
								<view>，{{detail.wx_business_desc}}，</view>
							</block>
							<view class="" @tap="goto" :data-url="'busiopen?type=wx&id=' + detail.id" style="color: #2196f3;">修改业务开通</view>
							<view  @tap="goto" :data-url="'apply?is_edit=1&id='+detail.id" style="color: #2196f3;margin-left: 20rpx">修改进件</view>
						</block>
					
						<view class="status-success-orange" v-else @tap="goto" :data-url="'busiopen?type=wx&id=' + detail.id">去开通</view>
					</view>
					<block v-if="detail.wx_business_stat == 'S' || detail.wx_business_stat == 'Y'">
						<view class="status-row mt-10">
							<text class="status-label">实名状态：</text>
							<text v-if="detail.wx_business_stat != 'S' && detail.wx_business_stat != 'Y' " class="status-disabled">请完成开通</text>
							<text v-else-if="detail.wx_real_name_applyment_stat == 'S'" class="status-success">实名成功</text>
							<text v-else-if="detail.wx_real_name_applyment_stat == 'P'" class="status-wait">审核中</text>
							<text v-else-if="detail.wx_real_name_applyment_stat == 'APPLYMENT_STATE_REJECTED'" class="status-fail">认证失败
								<text v-if="detail.wx_real_name_applyment_desc">，{{detail.wx_real_name_applyment_desc}}</text>
								<text style="margin-left: 20rpx;" @tap="goto" :data-url="'busiopen?type=wx&id=' + detail.id">去修改</text>
							</text>
							<text v-else-if="detail.wx_real_name_applyment_stat == 'APPLYMENT_STATE_WAITTING_FOR_CONFIRM_CONTACT'" class="status-fail">待联系人确认</text>
							<text v-else class="status-success-orange" @tap="goto" :data-url="'wxauth?id=' + detail.id">去认证{{detail.wx_real_name_applyment_stat}}</text>
						</view>
						<view class="status-row mt-10">
							<text class="status-label">授权认证：</text>
							<text v-if="detail.wx_business_stat != 'S' && detail.wx_business_stat != 'Y'" class="status-disabled">请完成开通</text>
							<text v-else-if="detail.wx_authorize_stat ==1" class="status-success">授权成功</text>
							<text v-else class="status-success-orange" @tap="getQrcode('wx')">授权认证</text>
						</view>
					</block>
				</block>
			</view>
			
			<view class="business-section mt-20">
				<view class="section-title">支付宝业务</view>
				<view class="status-row">
					<text class="status-label">进件状态：</text>
					<text class="status-success" v-if="detail.audit_status == 'S'">成功</text>
					<text class="status-wait" v-else-if="detail.audit_status == 'P'">审核中</text>
					<text class="status-fail" v-else-if="detail.audit_status == 'F'"  @tap="goto" :data-url="'busiopen?type=alipay&id=' + detail.id">进件失败
						<block v-if="detail.audit_desc">
							<text>，{{detail.audit_desc}}</text>
							<text class="status-fail">，去修改</text>
						</block>
					</text>
					<text class="status-success-orange" v-else @tap="goto" :data-url="'busiopen?type=alipay&id=' + detail.id">去进件</text>
				</view>
				<block v-if="detail.audit_status == 'S' || (detail.audit_status == 'P' && !detail.apply_none)">
					<view class="status-row flex flex-wp">
						<view class="status-label">开通状态：</view>
						<view class="status-success" v-if="detail.alipay_business_stat == 'S' || detail.alipay_business_stat == 'Y'">成功</view>
						<view class="status-wait" v-else-if="detail.alipay_business_stat == 'P'">审核中</view>
						<view class="status-fail" v-else-if="detail.alipay_business_stat == 'F'"  @tap="goto" :data-url="'busiopen?type=alipay&id=' + detail.id">开通失败</view>
						<block v-else-if="detail.alipay_business_stat == 'N'" >
							<view class="status-fail"  >审核拒绝</view>
							<block v-if="detail.alipay_business_desc">
								<view>，{{detail.alipay_business_desc}}，</view>
							</block>
							<view class="" @tap="goto" :data-url="'busiopen?type=alipay&id=' + detail.id" style="color: #2196f3;">修改业务开通</view>
							<view  @tap="goto" :data-url="'apply?is_edit=1&id='+detail.id" style="color: #2196f3;margin-left: 20rpx;">修改进件</view>
						</block>
						<view class="status-success-orange" v-else @tap="goto" :data-url="'busiopen?type=alipay&id=' + detail.id">去开通</view>
					</view>
					<block v-if="detail.alipay_business_stat == 'S' || detail.alipay_business_stat == 'Y'">
						<view class="status-row mt-10">
							<text class="status-label">实名认证状态：</text>
							<text v-if="detail.alipay_business_stat != 'S' && detail.alipay_business_stat != 'Y'" class="status-disabled">请先开通</text>
							<text v-else-if="detail.alipay_real_name_applyment_stat == 'S' " class="status-success">实名成功</text>
							<text v-else-if="detail.alipay_real_name_applyment_stat == 'P'" class="status-wait">审核中</text>
							<text v-else-if="detail.alipay_real_name_applyment_stat == 'AUDIT_REJECT'" class="status-fail">
								认证失败 
								<text v-if="detail.alipay_real_name_applyment_desc">，{{detail.alipay_real_name_applyment_desc}}</text>
								<text style="margin-left: 20rpx;" @tap="goto" :data-url="'busiopen?type=alipay&id=' + detail.id">去修改</text>
							</text>
							<text v-else-if="detail.alipay_real_name_applyment_stat == 'CONTACT_CONFIRM'" class="status-fail">待联系人确认</text>
							<text v-else class="status-success-orange" @tap="goto" :data-url="'alipayauth?id=' + detail.id">去认证</text>
						</view>
						<view class="status-row mt-10">
							<text class="status-label">授权认证：</text>
							<text v-if="detail.alipay_business_stat != 'S' && detail.alipay_business_stat != 'Y'" class="status-disabled">请完成开通</text>
							<text v-else-if="detail.alipay_authorize_stat == 'AUTHORIZED'" class="status-success">授权成功</text>
							<text v-else  class="status-success-orange" @tap="getQrcode('alipay')">去授权认证</text>
						</view>
					</block>
					
					
				</block>
			</view>

			<view style="height: 170rpx;"></view>
		</block>
		
		<uni-popup ref="wxqrcodeDialog" type="center" :isMaskClick="false">
			<uni-icons type="closeempty" size="24" class="dialog-manager--close" @click="closePopup('wxqrcodeDialog')"></uni-icons>
			<view class="hxqrbox" >
				<view class="dialog-manager--header">授权认证</view>
				<view class="qrcode-box">
					<view class="title">微信授权认证</view>
					<image v-if="wx_info.qrcode" :src="wx_info.qrcode"/>
					<view class="error-msg" v-else>{{ wx_info.error?wx_info.error:wx_info.resp_desc}}</view>
					<view class="qrcode-tips">使用法人或联系人微信扫码，完成实名认证及授权。</view>
				</view>
			</view>
			
		</uni-popup>
		<uni-popup ref="aliqrcodeDialog" type="center" :isMaskClick="false">
			<uni-icons type="closeempty" size="24" class="dialog-manager--close" @click="closePopup('aliqrcodeDialog')"></uni-icons>
			<view class="hxqrbox" >
				<view class="dialog-manager--header">授权认证</view>
				<view class="qrcode-box">
					<view style="margin-top: 20px;" class="title">支付宝授权认证</view>
					<image v-if="ali_info.qrcode" :src="ali_info.qrcode"/>
					<view class="error-msg" v-else>{{ ali_info.error }}</view>
					<view class="qrcode-tips">使用法人或联系人支付宝扫码，完成实名认证及授权。</view>
				</view>
			</view>
		</uni-popup>
		<uni-popup ref="buyPopup" type="center">
			<view class="exchange-popup">
				<view class="popup-title">绑定会员</view>
				<view class="popup-content">
					<view class="quantity-selector">
						<text class="selector-label">{{t('会员')}}ID:</text>
						<view class="selector-control">
							<input class="quantity-input" type="" v-model="bind_mid" />
						</view>
					</view>
				</view>
				<view class="popup-actions flex-xy-center">
					<text class="action-btn cancel" @tap="closeBuyPopup">取消</text>
					<text class="action-btn confirm" :style="{background:t('color1')}" @tap="toBinding">确认</text>
				</view>
			</view>
		</uni-popup>
		<loading v-if="loading"></loading>
		<dp-tabbar :opt="opt"></dp-tabbar>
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
			isload: false, // 页面加载完成，直接展示内容
			menuindex:-1,
			pre_url:app.globalData.pre_url,
			bid:0,
			detail:[],
			ali_info:[],
			wx_info:[],
			bind_mid:''
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		
		if(this.opt.bid){
			this.bid = this.opt.bid
		}	
		this.getdata();
	
  },
  onShow() {
  		this.getdata();
  },
  methods: {
		getdata: function() {
			var that = this;
			var id = that.opt.id;
			that.loading = true;
			app.get('ApiBusinessHuifuJinjian/managebusiness', {bid:that.bid}, function(res) {
				that.loading = false;
				that.detail = res.data.detail;
				that.isload = true;
					that.realnameQuery();
			})
		},
		realnameQuery: function() {
			var that = this;
			var id = that.detail.id;
			that.loading = true;
			app.get('ApiBusinessHuifuJinjian/realnameQuery', {id:id}, function(res) {
				that.loading = false;
			})
		},
		// 功能卡片点击事件
		handleCardTap(type) {
			switch(type) {
				case 'sound':
					// 播报器页面跳转
					uni.navigateTo({url: 'sound?bid='+this.detail.bid});
					break;
				case 'staff':
					// 店员管理页面跳转
					this.bind_mid = '';
					this.$refs.buyPopup.open();			
					break;
				case 'edit':
					// 资料修改页面跳转
					uni.navigateTo({url: 'apply?id='+this.detail.id});
					break;
				case 'detail':
					// 详细资料页面跳转
					uni.navigateTo({url: 'apply?isdisabled=1&id='+this.detail.id});
					break;
			}
		},
		goAuth(type=''){
			var that =this;
			if(type =='wx'){
				app.goto();
			}else{
				app.goto('alipayauth?id='+that.detail.id);
			}	
		},
		getQrcode(type){
			var that = this;
			that.loading = true;
			app.post('ApiBusinessHuifuJinjian/realnameQuery',{id:that.detail.id,type:type},function(res){
				that.loading = false;
				if(res.status == 1){
					that.ali_info = res.ali_info;
					that.wx_info = res.wx_info;
					if(type =='wx'){
						that.$refs.wxqrcodeDialog.open();
					}else{
						that.$refs.aliqrcodeDialog.open();
					}
				}else{
					app.error(res.msg);
				}
			});
		},
		toBinding(){
			var that = this;
			if(!that.bind_mid){
				app.error('请输入需要绑定的'+t('会员')+'ID');
				return;
			}
				that.loading = true;
			app.post('ApiBusinessHuifuJinjian/bindingMid',{bid:that.detail.bid,mid:that.bind_mid},function(res){
				that.loading = false;
				if(res.status == 1){
					app.success(res.msg);
					that.closeBuyPopup();
					that.getdata();
				}else{
					app.error(res.msg);
				}
			});
		},
		closeBuyPopup(){
			this.$refs.buyPopup.close();
		}
	}
};
</script>

<style>
/* 全局样式继承原有风格 */
page {
	background-color: #f7f7f7;
	font-size: 26rpx;
}
.container {
	width: 100%;
	min-height: 100vh;
	padding: 0 24rpx;
	box-sizing: border-box;
}

/* 功能卡片样式 */
.func-card-wrap {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	margin-top: 20rpx;
}
.func-card {
	width: 48%;
	height: 180rpx;
	border-radius: 12rpx;
	padding: 30rpx 24rpx;
	box-sizing: border-box;
	margin-bottom: 20rpx;
	display: flex;
	flex-direction: column;
	justify-content: space-between;
}
.card-blue {
	background-color: #e8f4ff;
}
.card-pink {
	background-color: #ffe8f0;
}
.card-orange {
	background-color: #fff3e0;
}
.card-title {
	font-size: 32rpx;
	color: #333;
	font-weight: 500;
}
.card-icon {
	width: ;
	font-size: 60rpx;
	text-align: right;
	line-height: 1;
}
.card-icon image{
	width: 80rpx;
	height: 80rpx;
}

/* 业务状态区样式 */
.business-section {
	margin-top: 40rpx;
	background: #fff;
	border-radius: 8rpx;
	padding: 30rpx 24rpx;
}
.section-title {
	font-size: 32rpx;
	color: #333;
	font-weight: 700;
	margin-bottom: 20rpx;
}
.status-row {
	display: flex;
	align-items: center;
	font-size: 28rpx;
	line-height: 40rpx;
}
.status-label {
	color: #666;
}
.status-success {
	color: #07c160;
	font-weight: 500;
}
.status-success-orange {
	color: #ff6700;
	font-weight: 500;
}
.status-fail{color: red;}
.status-empty {
	color: #999;
}
.status-wait{color: red;}
.ml-30 {
	margin-left: 30rpx;
}
.mt-10 {
	margin-top: 10rpx;
}
.mt-20 {
	margin-top: 20rpx;
}

/* 原有组件样式保留 */
.savebtn{ width: 90%; height:96rpx; line-height: 96rpx; text-align:center;border-radius:48rpx; color: #fff;font-weight:bold;margin-top:60rpx; border: none; position: fixed;bottom: 60rpx;left: 5%;}
.hxqrbox{background:#fff;padding:50rpx;position:relative;border-radius:20rpx;width: 90%;margin-left: 5%;}
.qrcode-box{
	display: flex;
	align-items: center;
	justify-content: center;
	flex-direction: column;
	padding: 20px 0;
}
.qrcode-box image{
	width: 200px;
	height: 200px;
	margin-top: 5px;
}
.qrcode-box .title{
	font-size: 18px;
	// font-weight: bold;
}
.error-msg{color:#666;min-height: 50px;}
.qrcode-tips{color:#f97601;font-size: 13px;margin-top: 20px;}

.action-btn {
	flex: 1;
	height: 88rpx;
	border-radius: 44rpx;
	font-size: 32rpx;
	font-weight: bold;
	display: flex;
	align-items: center;
	justify-content: center;
	text-align: center;
	line-height: 88rpx;
}

.action-btn.cancel {
	background: #F5F5F5;
	color: #666666;
}

.action-btn.confirm {
	background: linear-gradient(135deg, #F5A623 0%, #F8B739 100%);
	color: #FFFFFF;
	box-shadow: 0 4rpx 12rpx rgba(245, 166, 35, 0.3);
}
.quantity-selector {
	display: flex;
	flex-direction: row;
	justify-content: space-between;
	align-items: center;
}
.exchange-popup {
	width: 600rpx;
	background: #FFFFFF;
	border-radius: 24rpx;
	padding: 40rpx;
	box-sizing: border-box;
}

.popup-title {
	font-size: 36rpx;
	font-weight: bold;
	color: #333333;
	text-align: center;
	margin-bottom: 40rpx;
}

.popup-content {
	display: flex;
	flex-direction: column;
	gap: 30rpx;
	margin-bottom: 40rpx;
}
.selector-control{flex: 1; margin-left: 20rpx;}
</style>