<template>
	<view class="container">
		<block v-if="isload">
			<view class="bind-section">
				<view class="section-title">{{cardlist.length > 0 ? '绑定新卡' : '绑定水卡'}}</view>
				<view class="input-row">
					<input class="card-input" type="text" :value="cardno" placeholder="请输入卡号" placeholder-style="color:#999;" @input="onCardInput" />
					<view class="scan-btn" @tap="scanCode">
						<image :src="pre_url+'/static/img/scan-icon2.png'"></image>
					</view>
				</view>
				<view class="btn-bind" @tap="bindCard">绑定</view>
			</view>
			<view class="ecard-entry">
				<view class="btn-ecard" @tap="buyEcard">购买电子卡</view>
			</view>
			
			<block v-if="cardlist.length > 0">
				<view class="card-tabs">
					<view class="tab-item" :class="activeTab == 'valid' ? 'tab-active' : ''" @tap="activeTab='valid'">有效卡</view>
					<view class="tab-item" :class="activeTab == 'invalid' ? 'tab-active' : ''" @tap="activeTab='invalid'">无效卡</view>
				</view>
				<view class="card-item" v-for="(item, index) in filteredCards" :key="index">
					<view class="card-bg" :class="item.bgClass"></view>
					<view class="card-info flex">
						<!-- <view class="card-left">
							<image :src="pre_url+'/static/img/water/card-icon.png'" mode="aspectFit"></image>
						</view> -->
						<view class="card-right">
							<text class="card-name">{{item.card_name ? item.card_name : '跃峰水卡'}}</text>
							<text class="card-no">{{item.card_no}}</text><text class="card-type-tag" v-if="item.card_type_hex == '04'">电子卡</text>
							<text class="card-balance" v-if="item.card_type_hex == '01'">余额：¥{{item.balance}}</text>
							<text class="card-balance" v-else>剩余次数：{{item.remain_times}}次</text>
							<text class="card-expire" v-if="item.expire_date > 0">有效期至：{{formatDate(item.expire_date)}}</text>
							<text class="card-status" v-if="item.status == 2">已挂失</text>
							<text class="card-status" v-if="item.status == 0 || item.status == 3">已停用</text>
							<text class="card-status" v-if="item.status == 4">已补卡</text>
						</view>
					</view>
					<view class="card-actions">
						<view class="btn-recharge" v-if="item.status == 1 && item.card_type_hex != '04'" :data-card="item" @tap.stop="showRecharge">充值</view>
						<view class="btn-detail" :data-card="item" @tap.stop="gotoCardLog">明细</view>
						<view class="btn-loss" v-if="item.status == 1" :data-cardno="item.card_no" @tap.stop="loss">挂失</view>
						<view class="btn-loss" v-if="item.status == 2" :data-cardno="item.card_no" @tap.stop="unloss">解除挂失</view>
						<view class="btn-unbind" :data-cardno="item.card_no" @tap.stop="unbind">解绑</view>
					</view>
				</view>
				<view class="card-empty" v-if="filteredCards.length == 0">暂无{{activeTab == 'valid' ? '有效' : '无效'}}卡</view>
			</block>

			

			<view class="tips-section">
				<view class="section-title">温馨提示</view>
				<view class="tips-text">
					<parse :content="tips"></parse>
				</view>
			</view>
		</block>
		<!-- 充值弹窗 -->
		<view class="recharge-mask" v-if="rechargeShow" @tap="hideRecharge">
			<view class="recharge-dialog" @tap.stop="">
				<view class="recharge-title">{{rechargeCard.card_name || '水卡充值'}}</view>
				<view class="recharge-card-no">{{rechargeCard.card_no}}</view>
				<block v-if="rechargeCard.card_type_hex == '01'">
					<view class="recharge-label">充值金额（1:1到账余额）</view>
					<view class="recharge-input-row">
						<text class="recharge-unit">¥</text>
						<input class="recharge-input" type="digit" :value="rechargeValue" placeholder="请输入金额" @input="onRechargeInput" />
					</view>
				</block>
				<block v-else>
					<view class="recharge-label">充值次数（单价 ¥{{cardTimesFee}}/次）</view>
					<view class="times-grid">
						<view class="times-item" :class="selectedFixedTimes == t ? 'times-active' : ''" v-for="t in timesOptions" :key="t" :data-val="t" @tap="selectTimes">{{t}}次</view>
					</view>
					<view class="recharge-input-row" style="margin-top:20rpx">
						<text class="recharge-unit">自定义</text>
						<input class="recharge-input" type="number" :value="rechargeValue" placeholder="输入次数" @input="onRechargeInput" />
					</view>
				</block>
				<view class="recharge-total" v-if="rechargeAmount > 0">
					应付：<text class="total-price">¥{{rechargeAmount}}</text>
					<text v-if="rechargeCard.card_type_hex != '01' && rechargeValue > 0">（{{rechargeValue}}次 × ¥{{cardTimesFee}}/次）</text>
				</view>
				<view class="recharge-btn" :class="rechargeAmount > 0 ? 'btn-active' : 'btn-disabled'" @tap="submitRecharge">确认充值</view>
			</view>
		</view>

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
				opt: {},
				loading: false,
				isload: false,
				pre_url: app.globalData.pre_url,
				cardlist: [],
				cardno: '',
				tips: '',
				cardTimesFee: 0,
				rechargeShow: false,
				rechargeCard: {},
				rechargeValue: 0,
				rechargeAmount: 0,
				selectedFixedTimes: 0,
				timesOptions: [10, 20, 50, 100],
				activeTab: 'valid',   // 'valid'=有效卡  'invalid'=无效卡
			};
		},
		onLoad: function(opt) {
			this.opt = app.getopts(opt);
			if (this.opt && this.opt.cardno) this.cardno = this.opt.cardno;
			this.getdata();
		},
		onPullDownRefresh: function() {
			this.getdata();
		},
		methods: {
			getdata: function() {
				var that = this;
				that.loading = true;
				app.get('ApiYuefengWater/myCards', {}, function(res) {
					that.loading = false;
					that.isload = true;
					if (res.status == 0) {
						app.error(res.msg);
						return;
					}
					that.cardlist = (res.data || []).map(function(c) {
						c.bgClass = that.cardBgClass(c);
						return c;
					});
					that.tips = res.tips || '';
					// 获取次卡单价
					app.get('ApiYuefengWater/getSet', {}, function(setRes) {
						if (setRes.status == 1 && setRes.data) {
							that.cardTimesFee = parseFloat(setRes.data.card_times_fee) || 0;
						}
					}); 
					that.loaded();
				});
			},
			onCardInput: function(e) {
				this.cardno = e.detail.value;
			},
			bindCard: function() {
				var that = this;
				var cardno = that.cardno.trim();
				if (!cardno) {
					app.error('请输入卡号');
					return;
				}
				that.loading = true;
				app.post('ApiYuefengWater/bindCard', { card_no: cardno }, function(res) {
					that.loading = false;
					if (res.status == 0) {
						app.error(res.msg);
						return;
					}
					that.cardno = '';
					app.success(res.msg, function() {
						that.getdata();
					});
				});
			},
			unbind: function(e) {
				var that = this;
				var cardno = e.currentTarget.dataset.cardno;
				app.confirm('确定要解绑该水卡吗？解绑后可在其他账号重新绑定。', function() {
					that.loading = true;
					app.post('ApiYuefengWater/unbindCard', { card_no: cardno }, function(res) {
						that.loading = false;
						if (res.status == 0) {
							app.error(res.msg);
							return;
						}
						app.success(res.msg, function() {
							that.getdata();
						});
					});
				});
			},
			loss: function(e) {
				var that = this;
				var cardno = e.currentTarget.dataset.cardno;
				app.confirm('确定要挂失该水卡吗？挂失后该卡将无法消费。', function() {
					that.loading = true;
					app.post('ApiYuefengWater/lossCard', { card_no: cardno }, function(res) {
						that.loading = false;
						if (res.status == 0) {
							app.error(res.msg);
							return;
						}
						app.success(res.msg, function() {
							that.getdata();
						});
					});
				});
			},
			unloss: function(e) {
				var that = this;
				var cardno = e.currentTarget.dataset.cardno;
				app.confirm('确定要解除该水卡的挂失吗？', function() {
					that.loading = true;
					app.post('ApiYuefengWater/unlossCard', { card_no: cardno }, function(res) {
						that.loading = false;
						if (res.status == 0) {
							app.error(res.msg);
							return;
						}
						app.success(res.msg, function() {
							that.getdata();
						});
					});
				});
			},
			scanCode: function() {
				var that = this;
				if (app.globalData.platform == 'h5') {
					app.alert('请使用微信扫一扫功能扫码');
					return;
				} else if (app.globalData.platform == 'mp') {
					// #ifdef H5
					var jweixin = require('jweixin-module');
					jweixin.ready(function() {
						jweixin.scanQRCode({
							needResult: 1,
							scanType: ["qrCode", "barCode"],
							success: function(res) {
								var content = res.resultStr;
								if (content.indexOf('-') !== -1) {
									content = content.split('-')[1];
								}
								that.cardno = content;
							}
						});
					});
					// #endif
				} else {
					// #ifndef H5
					uni.scanCode({
						success: function(res) {
							var content = res.result;
							if (content.indexOf('-') !== -1) {
								content = content.split('-')[1];
							}
							that.cardno = content;
						}
					});
					// #endif
				}
			},
		showRecharge: function(e) {
				var card = e.currentTarget.dataset.card;
				var that = this;
				that.rechargeCard = card;
				that.rechargeValue = 0;
				that.rechargeAmount = 0;
				that.selectedFixedTimes = 0;
				that.rechargeShow = true;
				// 次卡先拉取单价
				if (card.card_type_hex != '01' && !that.cardTimesFee) {
					app.get('ApiYuefengWater/getSet', {}, function(setRes) {
						if (setRes.status == 1 && setRes.data) {
							that.cardTimesFee = parseFloat(setRes.data.card_times_fee) || 0;
						}
					});
				}
			},
			hideRecharge: function() {
				this.rechargeShow = false;
			},
			onRechargeInput: function(e) {
				var val = parseFloat(e.detail.value) || 0;
				this.selectedFixedTimes = 0;
				this.rechargeValue = val;
				if (this.rechargeCard.card_type_hex == '01') {
					this.rechargeAmount = val;
				} else {
					// 次卡：金额 = 次数 × 次卡每次费用
					this.rechargeAmount = parseFloat((val * this.cardTimesFee).toFixed(2));
				}
			},
			selectTimes: function(e) {
				var val = parseInt(e.currentTarget.dataset.val) || 0;
				this.selectedFixedTimes = val;
				this.rechargeValue = val;
				// 次卡：金额 = 次数 × 次卡每次费用
				this.rechargeAmount = parseFloat((val * this.cardTimesFee).toFixed(2));
			},
			submitRecharge: function() {
				var that = this;
				if (that.rechargeAmount <= 0) {
					app.error(that.rechargeCard.card_type_hex == '01' ? '请输入充值金额' : '请选择充值次数');
					return;
				}
				var postData = {
					card_id: that.rechargeCard.id,
					recharge_type: that.rechargeCard.card_type_hex == '01' ? 'balance' : 'times',
					value: that.rechargeValue
				};
				that.loading = true;
				app.post('ApiYuefengWater/createRechargeOrder', postData, function(res) {
					that.loading = false;
					if (res.status == 0) {
						app.error(res.msg);
						return;
					}
					that.rechargeShow = false;
					if (res.payorderid) {
						app.goto('/pagesM/pay/pay?id=' + res.payorderid, 'redirectTo');
					} else {
						app.error('创建支付订单失败');
					}
				});
			},
			buyEcard: function() {
				app.goto('/pagesD/yuefengWater/buyEcard');
			},
			// 卡片背景色：状态优先（禁用灰），再按卡类型区分三种颜色
			cardBgClass: function(item) {
				if (item.status != 1) return 'card-disabled';   // 挂失/停用/补卡等统一灰
				if (item.card_type_hex == '01') return 'card-balance'; // 余额卡 橙
				if (item.card_type_hex == '04') return 'card-ecard';   // 电子卡 紫
				return 'card-times';                             // 次卡（含 '02'、'03' 等兜底）蓝
			},
			gotoCardLog: function(e) {
				var card = e.currentTarget.dataset.card;
				console.log(card);
				app.goto( "/pagesD/yuefengWater/cardLog?card_id=" + card.id);
			},
			formatDate: function(timestamp) {
				var date = new Date(timestamp * 1000);
				var y = date.getFullYear();
				var m = (date.getMonth() + 1).toString().padStart(2, '0');
				var d = date.getDate().toString().padStart(2, '0');
				return y + '-' + m + '-' + d;
			},
		},
		computed: {
			// 按当前 tab 过滤水卡列表（有效=status正常 且 未过期）
			filteredCards: function() {
				var that = this;
				return this.cardlist.filter(function(c) {
					var isExpired = c.consume_mode == 2 && c.expire_date > 0 && c.expire_date < Math.floor(Date.now() / 1000);
					var isValid = c.status == 1 && !isExpired;
					return that.activeTab == 'invalid' ? !isValid : isValid;
				});
			},
		}
	}
</script>

<style>
	.container{display: flex;flex-direction: column;min-height: 100vh;background: #f5f5f5;}

	.card-item{position: relative;width: 92%;margin: 20rpx 4%;border-radius: 16rpx;overflow: hidden;}
	.card-bg{position: absolute;width: 100%;height: 100%;border-radius: 16rpx;}
	.card-bg.card-times{background: linear-gradient(135deg, #0074FE 0%, #359BF7 100%);}    /* 次卡 蓝（沿用原色） */
	.card-bg.card-balance{background: linear-gradient(135deg, #FF8C00 0%, #FFB84D 100%);}  /* 余额卡 橙 */
	.card-bg.card-ecard{background: linear-gradient(135deg, #7B4DFF 0%, #B06CFF 100%);}    /* 电子卡 紫 */
	.card-bg.card-disabled{background: linear-gradient(135deg, #999999 0%, #BBBBBB 100%);} /* 禁用/挂失 灰（沿用原色） */
	.card-tabs{display:flex;width:92%;margin:20rpx 4% 0;background:#fff;border-radius:12rpx;padding:8rpx;box-sizing:border-box;}
	.tab-item{flex:1;height:72rpx;line-height:72rpx;text-align:center;font-size:28rpx;color:#666;border-radius:8rpx;}
	.tab-item.tab-active{background:#0074FE;color:#fff;font-weight:bold;}
	.card-empty{padding:40rpx 0;text-align:center;font-size:26rpx;color:#999;}
	.card-info{position: relative;z-index: 1;padding: 30rpx 30rpx 12rpx 30rpx;display: flex;align-items: center;}
	.card-left{width: 100rpx;height: 100rpx;margin-right: 20rpx;}
	.card-left image{width: 100%;height: 100%;border-radius: 50%;}
	.card-right{display: flex;flex-direction: column;flex: 1;}
	.card-right .card-name{color: #fff;font-size: 32rpx;font-weight: bold;margin-bottom: 6rpx;}
	.card-right .card-no{color: rgba(255,255,255,0.85);font-size: 26rpx;margin-bottom: 6rpx;}
	.card-right .card-balance{color: #fff;font-size: 28rpx;font-weight: bold;margin-bottom: 4rpx;}
	.card-right .card-expire{color: rgba(255,255,255,0.7);font-size: 22rpx;}
	.card-right .card-status{color: #FF4444;font-size: 26rpx;font-weight: bold;}

	.card-actions{position: relative;z-index: 1;display: flex;gap: 16rpx;padding: 0 30rpx 30rpx 30rpx;justify-content: flex-end;}
	.btn-unbind{color: #fff;border: 1px solid rgba(255,255,255,0.7);padding: 8rpx 24rpx;border-radius: 8rpx;font-size: 24rpx;}
	.btn-recharge{color: #fff;background: rgba(255,255,255,0.25);border: 1px solid rgba(255,255,255,0.5);padding: 8rpx 24rpx;border-radius: 8rpx;font-size: 24rpx;}
	.btn-detail{color: #fff;border: 1px solid rgba(255,255,255,0.7);padding: 8rpx 24rpx;border-radius: 8rpx;font-size: 24rpx;}
	.btn-loss{color: #FF4444;font-weight: bold;background: rgba(255,255,255,0.9);border: 1px solid rgba(255,255,255,0.9);padding: 8rpx 24rpx;border-radius: 8rpx;font-size: 24rpx;}

	/* 充值弹窗 */
	.recharge-mask{position: fixed;top: 0;left: 0;right: 0;bottom: 0;background: rgba(0,0,0,0.5);z-index: 999;display: flex;align-items: center;justify-content: center;}
	.recharge-dialog{width: 86%;background: #fff;border-radius: 20rpx;padding: 40rpx 30rpx;}
	.recharge-title{font-size: 34rpx;font-weight: bold;color: #333;text-align: center;}
	.recharge-card-no{font-size: 24rpx;color: #999;text-align: center;margin-top: 10rpx;margin-bottom: 30rpx;}
	.recharge-label{font-size: 28rpx;color: #666;margin-bottom: 16rpx;}
	.recharge-input-row{display: flex;align-items: center;border: 2px solid #E2DFDF;border-radius: 12rpx;padding: 0 20rpx;height: 80rpx;}
	.recharge-unit{font-size: 32rpx;color: #333;margin-right: 10rpx;}
	.recharge-input{flex: 1;font-size: 32rpx;color: #333;}
	.times-grid{display: flex;flex-wrap: wrap;gap: 16rpx;}
	.times-item{width: 22%;border: 2px solid #E2DFDF;border-radius: 12rpx;padding: 16rpx 0;text-align: center;font-size: 26rpx;color: #333;}
	.times-item.times-active{border-color: #0074FE;color: #0074FE;background: rgba(0,116,254,0.05);}
	.card-type-tag{display: inline-block;background: rgba(255,255,255,0.25);border: 1px solid rgba(255,255,255,0.6);color: #fff;font-size: 20rpx;padding: 2rpx 12rpx;border-radius: 8rpx;margin-left: 12rpx;vertical-align: middle;}
	.ecard-entry{width: 92%;margin: 20rpx 4%;}
	.btn-ecard{height: 88rpx;line-height: 88rpx;background: linear-gradient(135deg,#FF7E21 0%,#FFA53D 100%);color: #fff;text-align: center;border-radius: 12rpx;font-size: 32rpx;font-weight: bold;}
	.recharge-total{text-align: center;font-size: 28rpx;color: #666;margin-top: 30rpx;}
	.recharge-total .total-price{font-size: 36rpx;color: #e74c3c;font-weight: bold;}
	.recharge-btn{margin-top: 30rpx;text-align: center;padding: 20rpx;border-radius: 44rpx;font-size: 32rpx;}
	.recharge-btn.btn-active{background: #0074FE;color: #fff;}
	.recharge-btn.btn-disabled{background: #ccc;color: #fff;}


	.bind-section{width: 92%;margin: 20rpx 4%;background: #fff;border-radius: 16rpx;padding: 30rpx;}
	.section-title{font-size: 30rpx;font-weight: bold;color: #333;margin-bottom: 20rpx;}
	.input-row{display: flex;align-items: center;margin-bottom: 30rpx;}
	.card-input{flex: 1;height: 88rpx;background: #f5f5f5;border-radius: 12rpx;padding: 0 24rpx;font-size: 28rpx;}
	.scan-btn{width: 60rpx;height: 60rpx;margin-left: 16rpx;}
	.scan-btn image{width: 100%;height: 100%;}
	.btn-bind{height: 88rpx;line-height: 88rpx;background: #0074FE;color: #fff;text-align: center;border-radius: 12rpx;font-size: 32rpx;}

	.tips-section{width: 92%;margin: 20rpx 4% 40rpx;background: #fff;border-radius: 16rpx;padding: 30rpx;}
	.tips-text{font-size: 24rpx;color: #999;line-height: 44rpx;}
</style>
