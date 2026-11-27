<template>
<view class="container">
	<block v-if="isload">
		<view class="card-info-box">
			<view class="info-title">水卡信息</view>
			<view class="info-row"><text class="label">卡号：</text><text class="val">{{card_no}}</text></view>
			<view class="info-row"><text class="label">卡类型：</text><text class="val">{{card_type_name}}</text></view>
			<view class="info-row" v-if="is_balance == 1"><text class="label">当前余额：</text><text class="val price">￥{{card_info.balance}}</text></view>
			<view class="info-row" v-if="is_balance != 1"><text class="label">剩余次数：</text><text class="val">{{card_info.remain_times}} / {{card_info.total_times}}</text></view>
		</view>

		<view class="form-box">
			<view class="form-title">充值{{is_balance == 1 ? '金额' : '次数'}}</view>
			<view class="form-row">
				<text class="form-label">{{is_balance == 1 ? '充值金额(元)：' : '充值次数：'}}</text>
				<input class="form-input" :placeholder="is_balance == 1 ? '请输入金额' : '请输入次数'" :type="is_balance == 1 ? 'digit' : 'number'" @input="onValInput" />
			</view>
			<view class="form-row">
				<text class="form-label">备注：</text>
				<input class="form-input" placeholder="充值备注(选填)" @input="onRemarkInput" />
			</view>
			<view class="submit-btn" @tap="doRecharge">确认充值</view>
		</view>
	</block>
	<loading v-if="loading"></loading>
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
			card_id: 0,
			card_no: '',
			is_balance: 1,
			card_info: {},
			card_type_name: '',
			val: '',
			remark: '',
			pre_url: app.globalData.pre_url
		};
	},
	onLoad: function(opt) {
		this.opt = app.getopts(opt);
		this.card_id = parseInt(opt.id) || 0;
		this.card_no = opt.card_no || '';
		this.is_balance = parseInt(opt.is_balance) || 1;
		this.loadCardInfo();
	},
	methods: {
		loadCardInfo: function() {
			var that = this;
			that.loading = true;
			app.post('ApiAdminYuefengWater/getCardInfo', { id: that.card_id }, function(res) {
				that.loading = false;
				if (res.status == 1) {
					that.card_info = res.info;
					that.card_type_name = res.info.card_type_hex_name || '';
					that.loaded();
				} else {
					app.alert(res.msg);
				}
			});
		},
		onValInput: function(e) {
			this.val = e.detail.value;
		},
		onRemarkInput: function(e) {
			this.remark = e.detail.value;
		},
		doRecharge: function() {
			var that = this;
			if (!that.val) {
				app.error(that.is_balance == 1 ? '请输入充值金额' : '请输入充值次数');
				return;
			}
			var tip = that.is_balance == 1 ? '确定充值 ￥' + that.val + ' 吗?' : '确定充值 ' + that.val + ' 次吗?';
			app.confirm(tip, function() {
				that.loading = true;
				app.post('ApiAdminYuefengWater/cardRecharge', { id: that.card_id, val: that.val, remark: that.remark }, function(res) {
					that.loading = false;
					if (res.status == 1) {
						app.success(res.msg, function() {
							uni.navigateBack();
						});
					} else {
						app.error(res.msg);
					}
				});
			});
		}
	}
};
</script>

<style>
.container { width: 100%; min-height: 100vh; background: #f5f5f5; }
.card-info-box { width: 92%; margin: 20rpx 4%; padding: 24rpx; background: #fff; border-radius: 12rpx; }
.info-title { font-size: 30rpx; font-weight: bold; color: #333; margin-bottom: 16rpx; border-bottom: 1px solid #f0f0f0; padding-bottom: 12rpx; }
.info-row { display: flex; align-items: center; height: 44rpx; line-height: 44rpx; }
.label { font-size: 26rpx; color: #999; }
.val { font-size: 26rpx; color: #333; }
.val.price { color: #FA5151; font-weight: bold; }
.form-box { width: 92%; margin: 20rpx 4%; padding: 24rpx; background: #fff; border-radius: 12rpx; }
.form-title { font-size: 30rpx; font-weight: bold; color: #333; margin-bottom: 20rpx; }
.form-row { display: flex; align-items: center; margin-bottom: 20rpx; }
.form-label { font-size: 26rpx; color: #666; width: 180rpx; flex-shrink: 0; }
.form-input { flex: 1; height: 64rpx; border: 1px solid #ddd; border-radius: 8rpx; padding: 0 16rpx; font-size: 26rpx; }
.submit-btn { width: 100%; height: 88rpx; line-height: 88rpx; text-align: center; background: linear-gradient(90deg, #2A6DF7, #5B8AF7); color: #fff; font-size: 30rpx; font-weight: bold; border-radius: 44rpx; margin-top: 30rpx; }
</style>
