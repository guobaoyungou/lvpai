<template>
<view class="container">
	<block v-if="isload">
		<view class="card-info-box">
			<view class="info-title">水卡信息</view>
			<view class="info-row"><text class="label">卡号：</text><text class="val">{{card_no}}</text></view>
			<view class="info-row"><text class="label">卡类型：</text><text class="val">{{card_info.card_type_hex_name}}</text></view>
			<view class="info-row" v-if="card_info.card_type_hex == '01'"><text class="label">余额：</text><text class="val price">￥{{card_info.balance}}</text></view>
			<view class="info-row" v-if="card_info.card_type_hex != '01'"><text class="label">剩余次数：</text><text class="val">{{card_info.remain_times}} / {{card_info.total_times}}</text></view>
			<view class="info-row"><text class="label">绑定会员：</text><text class="val">{{card_info.nickname || '未绑定'}}{{card_info.mid > 0 ? '(ID:'+card_info.mid+')' : ''}}</text></view>
			<view class="info-row"><text class="label">状态：</text><text class="val" :class="card_info.status == 1 ? 'c-green' : 'c-red'">{{card_info.status == 1 ? '正常' : card_info.status == 2 ? '已挂失' : card_info.status == 4 ? '已补卡' : '禁用'}}</text></view>
		</view>

		<view class="form-box" v-if="card_info.status == 1">
			<view class="section-title">方式一：仅挂失</view>
			<view class="section-desc">挂失后该卡将无法使用，余额/次数将被冻结。后续可通过补卡操作将余额/次数转移到新卡。</view>
			<view class="submit-btn warn-btn" @tap="doLoss">确认挂失</view>
		</view>

		<view class="form-box" v-if="card_info.status == 4">
			<view class="section-desc">该卡已补卡，余额/次数已转移到新卡，不能再挂失或补卡。</view>
		</view>

		<view class="divider" v-if="card_info.status != 4"></view>

		<view class="form-box" v-if="card_info.status != 4">
			<view class="section-title">方式二：挂失并补卡</view>
			<view class="section-desc">挂失当前卡的同时生成一张新卡，原卡余额/次数自动转移到新卡。</view>
			<view class="form-row">
				<text class="form-label">新卡号：</text>
				<input class="form-input" placeholder="请输入新卡号" @input="onNewCardNoInput" />
			</view>
			<view class="tip-text">请确保新卡号未被使用，转移内容：余额/次数、卡类型、消费模式</view>
			<view class="submit-btn" @tap="doReplace">确认挂失并补卡</view>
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
			card_info: {},
			new_card_no: '',
			pre_url: app.globalData.pre_url
		};
	},
	onLoad: function(opt) {
		this.opt = app.getopts(opt);
		this.card_id = parseInt(opt.id) || 0;
		this.card_no = opt.card_no || '';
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
					that.loaded();
				} else {
					app.alert(res.msg);
				}
			});
		},
		onNewCardNoInput: function(e) {
			this.new_card_no = e.detail.value;
		},
		doLoss: function() {
			var that = this;
			app.confirm('确定仅挂失卡号 ' + that.card_no + ' 吗？挂失后卡将无法使用，余额/次数将被冻结。', function() {
				that.loading = true;
				app.post('ApiAdminYuefengWater/cardLoss', { id: that.card_id, action: 'loss' }, function(res) {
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
		},
		doReplace: function() {
			var that = this;
			if (!that.new_card_no) {
				app.error('请输入新卡号');
				return;
			}
			app.confirm('确定挂失卡号 ' + that.card_no + ' 并补办新卡 ' + that.new_card_no + ' ？余额/次数将转移到新卡。', function() {
				that.loading = true;
				app.post('ApiAdminYuefengWater/cardLoss', { id: that.card_id, action: 'replace', new_card_no: that.new_card_no }, function(res) {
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
.val.c-green { color: #07C160; }
.val.c-red { color: #FA5151; }
.divider { width: 92%; margin: 0 4%; height: 1px; background: #e5e5e5; }
.form-box { width: 92%; margin: 20rpx 4%; padding: 24rpx; background: #fff; border-radius: 12rpx; }
.section-title { font-size: 28rpx; font-weight: bold; color: #333; margin-bottom: 10rpx; }
.section-desc { font-size: 24rpx; color: #999; line-height: 36rpx; margin-bottom: 20rpx; }
.form-row { display: flex; align-items: center; margin-bottom: 16rpx; }
.form-label { font-size: 26rpx; color: #666; width: 140rpx; flex-shrink: 0; }
.form-input { flex: 1; height: 64rpx; border: 1px solid #ddd; border-radius: 8rpx; padding: 0 16rpx; font-size: 26rpx; }
.tip-text { font-size: 24rpx; color: #999; margin-bottom: 16rpx; line-height: 34rpx; }
.submit-btn { width: 100%; height: 88rpx; line-height: 88rpx; text-align: center; background: linear-gradient(90deg, #2A6DF7, #5B8AF7); color: #fff; font-size: 30rpx; font-weight: bold; border-radius: 44rpx; margin-top: 10rpx; }
.warn-btn { background: linear-gradient(90deg, #FA5151, #FF7875); }
</style>
