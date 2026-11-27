<template>
	<view>
		<view class="banner-view" :style="{backgroundImage:`url(${bgImage})`,backgroundColor:`#89c3f6`}"></view>
		<view class="position-view">
			<view class="top-position-view flex flex-bt">
				<view class='flex flex-y-center'>
					<view class="add-icon">
						<image :src="pre_url+'/static/img/water/address_icon.png'"></image>
					</view>
					<view class="address-text">{{locationCache.street ? locationCache.street : '北京市'}}</view>
				</view>
			</view>

			<!-- 设备信息卡片 -->
			<view class="pos-options-view device-info">
				<view class="section-title flex flex-y-center">
					<text>{{device.device_name ? device.device_name : '跃峰水站'}}</text>
					<view class="status-dot" :class="device.online_status == 1 ? 'online' : 'offline'"></view>
				</view>
				<view class="info-grid">
					<view class="info-item">
						<text class="info-label">设备编号</text>
						<text class="info-value">{{device.equipment_code}}</text>
					</view>
					<view class="info-item">
						<text class="info-label">设备类型</text>
						<text class="info-value">{{deviceTypeMap[device.device_type]}}</text>
					</view>
					<view class="info-item" v-if="device.location">
						<text class="info-label">位置</text>
						<text class="info-value">{{device.location}}</text>
					</view>
					<view class="info-item" v-if="device.water_level > 0">
						<text class="info-label">当前水位</text>
						<text class="info-value">{{device.water_level}}mm</text>
					</view>
				</view>
				<view class="action-btns">
					<view class="action-btn" @tap="contactMerchant" v-if="business.tel">
						<text>联系商家</text>
					</view>
					<view class="action-btn" @tap="goRecharge">
						<text>水卡充值</text>
					</view>
				</view>
			</view>

			<!-- 停止售水提示 -->
			<view class="pos-options-view sale-stop-tip" v-if="device.water_sale_status == 0">
				<view class="stop-icon">⚠️</view>
				<view class="stop-text">设备已停止售水，暂时无法下单</view>
			</view>

			<!-- 选择出水路 -->
			<view class="pos-options-view route-section" v-if="isDual">
				<view class="section-title">选择出水路</view>
				<view class="route-row">
					<view :class="['route-btn', selectedRoute == 1 ? 'route-active' : '']" @click="switchRoute(1)">1路</view>
					<view :class="['route-btn', selectedRoute == 2 ? 'route-active' : '']" @click="switchRoute(2)">2路</view>
				</view>
			</view>

			<!-- 支付方式（始终展示） -->
			<view class="pos-options-view pay-section">
				<view class="section-title">支付方式</view>
				<!-- 有水卡时显示水卡支付选项 -->
				<block v-if="cardlist.length > 0">
					<view class="pay-option" v-for="(card, idx) in cardlist" :key="idx"
						:class="payType === 'card' && selectedCardId === card.id ? 'pay-option-active' : ''"
						@click="selectCardPay(card)">
						<view class="pay-check">
							<view class="radio-dot" :class="payType === 'card' && selectedCardId === card.id ? 'radio-checked' : ''"></view>
						</view>
						<view class="pay-info">
							<view class="pay-name">水卡支付（{{card.card_no}}）</view>
							<view class="pay-desc" :class="card.pay_insufficient ? 'pay-insufficient' : ''">{{card.pay_label}}</view>
							<view class="pay-expire" v-if="card.consume_mode ==2">有效期至：{{card.expire_date}}</view>
							</view>
						</view>
				</block>
				<!-- 在线支付选项 -->
				<view class="pay-option"
					:class="payType === 'online' ? 'pay-option-active' : ''"
					@click="selectOnlinePay">
					<view class="pay-check">
						<view class="radio-dot" :class="payType === 'online' ? 'radio-checked' : ''"></view>
					</view>
					<view class="pay-info">
						<view class="pay-name">在线支付</view>
						<!-- <view class="pay-desc">支持余额 / 微信支付</view> -->
					</view>
				</view>
				<!-- 无水卡提示 -->
				<block v-if="cardlist.length == 0">
					<view class="no-card-tip" @tap="gotoBindCard">
						暂无绑定水卡，<text class="link-text">去绑定</text>
					</view>
				</block>
			</view>

			<!-- 选择打水金额：仅在线支付时展示 -->
			<view class="pos-options-view amount-section" v-if="payType === 'online'">
				<view class="section-title">选择金额</view>
				<view class="amount-grid">
					<view v-for="(item, index) in amountOptions" :key="index"
						:class="['amount-item', selectedAmount === item.value && !showCustomInput ? 'amount-active' : '']"
						@click="selectPreset(item.value)">
						<view class="amount-value">¥{{item.value}}</view>
						<view class="amount-label">{{item.water_label}}</view>
					</view>
					<view class="amount-item" :class="showCustomInput ? 'amount-active' : ''" @click="toggleCustomInput">
						<view class="amount-value custom-val">自定义</view>
						<view class="amount-label">输入金额</view>
					</view>
				</view>
				<view class="custom-input-wrap" :class="isCustomAmount ? 'input-active' : ''" v-if="showCustomInput">
					<text class="input-prefix">¥</text>
					<input class="custom-input" type="digit" :value="customAmount" placeholder="输入金额" @input="onCustomInput" @focus="onCustomFocus" />
				</view>
			</view>

			<!-- 优惠券 -->
			<!-- <view class="pos-options-view coupon-row flex-bt" @tap="showCouponList" v-if="selectedAmount > 0">
				<view class="options-title">{{t('优惠券')}}</view>
				<block v-if="(coupons).length > 0">
					<view class="couponname" :style="{background:t('color1')}" v-for="(item,index) in coupons">{{item.couponname}}</view>
				</block>
				<block v-else>
					<view class="coupon-choose-view flex-y-center" v-if="couponNum > 0">
						{{couponNum}}张可用<image class="more-icon" :src="pre_url+'/static/img/water/jiantou.png'" style="width: 24rpx;height: 24rpx;margin-left: 10rpx;"></image>
					</view>
					<view class="coupon-choose-view flex-y-center" v-else style="color:#999">无可用{{t('优惠券')}}</view>
				</block>
			</view> -->

			<!-- 积分抵扣 -->
			<!-- <view class="pos-options-view coupon-row flex-bt" v-if="userinfo.score && userinfo.score2money > 0 && selectedAmount > 0">
				<checkbox-group @change="scoredk" class="flex" style="width:100%">
					<view class="options-title" style="margin-top: 6rpx">{{t('积分')}}抵扣</view>
					<view class="deduct-view flex flex-bt">
						<view class="flex flex-y-center">
							<view class="deduct-assistance">共</view>
							<view class="deduct-price">{{userinfo.score}}</view>
							<view class="deduct-assistance">，可抵</view>
							<view class="deduct-price">{{userinfo.scoredk_money}}</view>
							<view class="deduct-assistance">元</view>
						</view>
						<view style="font-weight:normal">
							<checkbox value="1" style="transform:scale(0.8)" :checked="usescore"></checkbox>
						</view>
					</view>
				</checkbox-group>
			</view> -->

			<!-- 温馨提示 -->
			<view class="pos-options-view flex-col" style="margin-top: 20rpx;" v-if="tips">
				<view class="section-title">温馨提示</view>
				<view class="parse-view">
					<parse :content="tips"></parse>
				</view>
			</view>
		</view>

		<view style="width: 100%;height: calc(30rpx + env(safe-area-inset-bottom));"></view>

		<!-- 底部提交栏 -->
		<view class="bottom-bar flex-bt" v-if="payType === 'online' || payType === 'card'">
			<view class="left-view flex-col">
				<view class="flex flex-y-center">
					<view style="font-size: 24rpx;padding-right: 5rpx;">应付:</view>
					<view class="flex flex-y-center" style="color: #0074FE;font-weight: bold;">
						<view style="font-size: 26rpx;">¥</view>
						<view style="font-size: 36rpx;padding: 0rpx 5rpx;">{{payType === 'card' ? deviceFee : showPrice}}</view>
					</view>
				</view>
				<view class="discount-num" v-if="payType !== 'card' && discountAmount > 0">已优惠¥{{discountAmount}}</view>
			</view>
			<view class="submit-btn submit-disabled flex flex-y-center" v-if="device.water_sale_status == 0">
				设备停售中
			</view>
			<view class="submit-btn flex flex-y-center" v-else @click="topay">
				提交订单
			</view>
		</view>

		<!-- 优惠券弹窗 -->
		<view v-if="couponvisible" class="popup__container">
			<view class="popup__overlay" @tap.stop="handleClickMask"></view>
			<view class="popup__modal coupon-modal">
				<view class="popup__title">
					<text class="popup__title-text">请选择{{t('优惠券')}}</text>
					<image :src="pre_url+'/static/img/close.png'" class="popup__close" style="width:36rpx;height:36rpx" @tap.stop="handleClickMask" />
				</view>
				<view class="popup__content">
					<couponlist :couponlist="couponList" :choosecoupon="true"
						:selectedrids="couponrids" :bid="bid" @chooseCoupon="chooseCoupon">
					</couponlist>
				</view>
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
	export default{
		data(){
			return{
				opt: {},
				loading: false,
				isload: false,
				pre_url: app.globalData.pre_url,
				deviceId: 0,
				bid: 0,
				device: {},
				business: {},
				deviceTypeMap: {},
				deviceParams: {},
				deviceFee: 0,
			isDual: false,
			selectedRoute: 1,
				// 金额选项
				amountOptions: [],
				selectedAmount: 0,
				isCustomAmount: false,
				customAmount: '',
					showCustomInput: false,
				// 支付方式: card / online
				payType: 'online',
				cardlist: [],
				selectedCardId: 0,
				// 价格
				totalPrice: 0,
				showPrice: 0,
				discountAmount: 0,
				// 优惠券
				couponvisible: false,
				couponNum: 0,
				couponList: [],
				couponrids: [],
				coupons: [],
				coupon_money: 0,
				couponrid: '',
				// 积分
				userinfo: {},
				usescore: 0,
				// 提示
				tips: '',
				// 背景图
				bgImage: '',
				// 定位
				locationCache: {
					street: '',
				},
			}
		},
		onLoad: function(opt) {
			this.opt = app.getopts(opt);
			this.deviceId = this.opt.id || 0;
			if(!this.deviceId){
				this.deviceId = app.globalData.yfid;
			}
			this.bid = this.opt.bid || 0;
			if (!this.deviceId) {
				uni.showModal({
					title: '提示',
					showCancel: false,
					content: '缺少设备参数',
					success: function() {
						uni.navigateBack({delta: 1});
					}
				});
				return;
			}
			this.checkLocation();
			this.getdata();
		},
		onPullDownRefresh: function() {
			this.getdata();
		},
		methods: {
			loadDeviceTypeMap: function() {
				var that = this;
				app.get('ApiYuefengWater/deviceTypeMap', {}, function(res) {
					if (res.status == 1 && res.data) that.deviceTypeMap = res.data;
				});
			},
			checkLocation: function() {
				var that = this;
				var locationCache = app.getLocationCache();
				app.getLocation(function(res) {
					app.post('ApiAddress/getAreaByLocation', {latitude: res.latitude, longitude: res.longitude}, function(r) {
						if (r.status == 1) {
							that.locationCache.street = r.street;
						}
					});
				}, function() {
					that.locationCache.street = '北京市';
				});
			},
			getdata: function() {
				var that = this;
				that.loading = true;
				// 并行加载设备详情、页面配置、水卡列表
				app.get('ApiYuefengWater/deviceDetail', {id: that.deviceId}, function(res) {
					that.loading = false;
					if (res.status == 0) {
						app.error(res.msg);
						setTimeout(() => {
							app.goback();
						},2000)
						return;
					}
					that.device = res.data.device || {};
					that.business = res.data.business || {};
					that.isDual = res.data.is_dual || false;
					// 设备参数：提取当前水路 card_fee 作为水卡固定扣费金额(元)
					that.deviceParams = res.data.params || {};
					that.updateDeviceFee();
					that.isload = true;
					that.getSet();
					that.loadCards();
					that.loaded();
				});
				
			},
			getSet:function(){
				// 加载页面配置
				var that = this;
				app.get('ApiYuefengWater/getSet', {bid: that.bid,device_id:that.deviceId, route_no:that.selectedRoute}, function(res) {
					if (res.status == 1 && res.data) {
						var s = res.data;
						if (s.device_type_map) that.deviceTypeMap = s.device_type_map;
						that.bgImage = s.bg_image || that.pre_url + '/static/img/watherbg.png';
						if (s.amount_options && s.amount_options.length > 0) {
							that.amountOptions = s.amount_options;
						}
						that.tips = s.tips || '请先选择打水金额，再提交订单。打水过程中如有故障请联系客服。';
						// 水路切换后，之前选中的金额若不在新选项里则重置
						if (that.selectedAmount > 0 && !that.hasPreset(that.selectedAmount)) {
							that.selectedAmount = 0;
							that.totalPrice = 0;
							that.showCustomInput = false;
							that.isCustomAmount = false;
						}
					} else {
						app.error(res.msg);return;
					}
				});
			},
			// 切换出水路：重新加载金额选项并计算该路水量
			switchRoute: function(route) {
				if (this.selectedRoute === route) return;
				this.selectedRoute = route;
				this.updateDeviceFee();
				this.getSet();
			},
			// 根据当前水路提取设备卡扣费金额（card_fee，分→元）
			updateDeviceFee: function() {
				var params = this.deviceParams || {};
				var p = params[this.selectedRoute];
				if (!p) p = params[1] || {};
				this.deviceFee = p.card_fee ? (p.card_fee / 100) : 0;
			},
			loadCards: function(autoSelect) {
				var that = this;
				// autoSelect=false 时只刷新卡列表，不自动切换支付方式（供 recheckCard 用）
				if (autoSelect === undefined) autoSelect = true;
				app.get('ApiYuefengWater/myCards', {amount: that.selectedAmount}, function(res) {
					if (res.status == 1) {
						that.cardlist = res.data || [];
						if (autoSelect) {
							if (that.cardlist.length > 0) {
								var firstValid = null;
								for (var i = 0; i < that.cardlist.length; i++) {
									if (that.cardlist[i].pay_available) {
										firstValid = that.cardlist[i];
										break;
									}
								}
								if (firstValid) {
									that.selectCardPay(firstValid);
								} else {
									that.selectOnlinePay();
								}
							} else {
								that.selectOnlinePay();
							}
						} else {
							// 刷新后若当前选中的卡已不存在，则清除选中状态
							if (that.payType === 'card') {
								var stillExists = false;
								for (var j = 0; j < that.cardlist.length; j++) {
									if (that.cardlist[j].id == that.selectedCardId) { stillExists = true; break; }
								}
								if (!stillExists) {
									that.selectedCardId = 0;
								}
							}
						}
					}
				});
			},

			// 选择预设金额
			selectPreset: function(val) {
				this.isCustomAmount = false;
				this.customAmount = '';
				this.showCustomInput = false;
				this.selectedAmount = val;
				this.totalPrice = val;
				this.calculatePrice();
				this.recheckCard();
			},
			toggleCustomInput: function() {
				this.showCustomInput = !this.showCustomInput;
				if (!this.showCustomInput) {
					this.isCustomAmount = false;
					this.customAmount = '';
					if (this.selectedAmount > 0 && !this.hasPreset(this.selectedAmount)) {
						this.selectedAmount = 0;
						this.totalPrice = 0;
						this.showPrice = 0;
					}
				}
			},
			// 自定义金额输入
			onCustomInput: function(e) {
				var val = e.detail.value;
				this.customAmount = val;
				var num = parseFloat(val);
				if (!isNaN(num) && num > 0) {
					this.isCustomAmount = true;
					this.selectedAmount = num;
					this.totalPrice = num;
				} else {
					this.isCustomAmount = false;
					this.selectedAmount = 0;
					this.totalPrice = 0;
				}
				this.calculatePrice();
				this.recheckCard();
			},
			onCustomFocus: function() {
				if (this.customAmount && parseFloat(this.customAmount) > 0) {
					this.isCustomAmount = true;
					this.selectedAmount = parseFloat(this.customAmount);
					this.totalPrice = this.selectedAmount;
				}
			},
			hasPreset: function(val) {
					for (var i = 0; i < this.amountOptions.length; i++) {
						if (this.amountOptions[i].value === val) return true;
					}
					return false;
				},
				recheckCard: function() {
				// 刷新卡列表但不自动切换支付方式（避免选金额时被强制切回水卡）
				this.loadCards(false);
			},
			selectCardPay: function(card) {
				if (!card.pay_available){
					app.error('该卡暂不可用');
					return;
				}
				this.payType = 'card';
				this.selectedCardId = card.id;
				// 水卡为固定刷卡扣费，隐藏金额选择并清空已选金额
				this.selectedAmount = 0;
				this.totalPrice = 0;
				this.isCustomAmount = false;
				this.showCustomInput = false;
			},
			selectOnlinePay: function() {
				this.payType = 'online';
				this.selectedCardId = 0;
			},
			findCard: function(id) {
				for (var i = 0; i < this.cardlist.length; i++) {
					if (this.cardlist[i].id == id) return this.cardlist[i];
				}
				return null;
			},
			// 积分抵扣
			scoredk: function(e) {
				this.usescore = this.usescore ? 0 : 1;
				this.calculatePrice();
			},
			// 优惠券弹窗
			showCouponList: function() {
				this.couponvisible = true;
			},
			handleClickMask: function() {
				this.couponvisible = false;
			},
			chooseCoupon: function(e) {
				var coupons = [];
				var couponrids = [];
				var couponList = this.couponList;
				if (!app.inArray(e.rid, this.couponrids)) {
					coupons = [couponList[e.key]];
					couponrids = [e.rid];
				}
				this.coupons = coupons;
				this.couponrids = couponrids;
				var coupon_money = 0;
				for (var i in coupons) {
					if (coupons[i]['type'] == 10) {
						coupon_money += this.totalPrice * (100 - coupons[i]['discount']) * 0.01;
					} else {
						coupon_money += parseFloat(coupons[i]['couponmoney']);
					}
					this.couponrid = coupons[i]['id'] || '';
				}
				this.coupon_money = coupon_money;
				this.couponvisible = false;
				this.calculatePrice();
			},
			// 计算价格
			calculatePrice: function() {
				var that = this;
				var total = that.totalPrice;
				total = total - that.coupon_money;
				if (total > 0 && that.userinfo.score > 0 && that.userinfo.scoredk_money > 0 && that.usescore == 1) {
					var scoredk_money = parseFloat(that.userinfo.scoredk_money);
					if (scoredk_money <= total) {
						total -= scoredk_money;
					} else {
						total = 0;
					}
				}
				total = parseFloat(total.toFixed(2));
				if (total < 0) total = 0;
				that.showPrice = total;
				that.discountAmount = parseFloat((that.totalPrice - total).toFixed(2));
			},
			// 提交订单
			topay: function() {
				var that = this;
				if (that.device && that.device.fee_status == 2) {
					app.error('设备流量费已到期，请联系商家续费');
					return;
				}
				if (that.device && that.device.water_sale_status == 0) {
					app.error('设备已停止售水，暂时无法下单');
					return;
				}
				if (that.payType === 'card') {
					// 水卡支付：固定刷卡扣费，无需选金额，金额取设备卡参数 card_fee
					if (!that.selectedCardId) {
						app.error('请选择支付方式');
						return;
					}
					var payAmount = that.deviceFee; // 设备卡扣费金额(元)
					if (!payAmount || payAmount <= 0) {
						app.error('设备未设置刷卡扣费金额');
						return;
					}
					app.showLoading('提交中');
					var params = {
						bid: that.bid,
						equipment_code: that.device.equipment_code,
						amount: payAmount,
						pay_type: that.payType,
						route_no: that.selectedRoute,
						card_id: that.selectedCardId,
					};
				} else {
					// 在线支付：必须选择金额
					if (!that.selectedAmount) {
						app.error('请选择打水金额');
						return;
					}
					app.showLoading('提交中');
					var params = {
						bid: that.bid,
						equipment_code: that.device.equipment_code,
						amount: that.totalPrice,
						pay_type: that.payType,
						route_no: that.selectedRoute,
					};
				}

				app.post('ApiYuefengWater/createOrder', params, function(res) {
					app.showLoading(false);
					if (res.status == 0) {
						app.error(res.msg);
						return;
					}
					if (that.payType === 'card') {
						app.success(res.msg || '支付成功', function() {
							app.goto('/pagesD/yuefengWater/orderList', 'redirectTo');
						});
					} else {
						if (res.payorderid) {
							app.goto('/pagesM/pay/pay?id=' + res.payorderid, 'redirectTo');
						} else {
							app.error('创建支付订单失败');
						}
					}
				});
			},
			gotoBindCard: function() {
				app.goto('/pagesD/yuefengWater/myCards');
			},
			contactMerchant: function() {
				if (this.business.tel) {
					uni.makePhoneCall({ phoneNumber: this.business.tel });
				}
			},
			goRecharge: function() {
				app.goto('/pagesD/yuefengWater/myCards');
			},
			t: function(key) {
				if (typeof this.$t === 'function') return this.$t(key);
				var map = {'优惠券': '优惠券', '积分': '积分'};
				return map[key] || key;
			},
		}
	}
</script>

<style>
	.banner-view{width: 100%;height: 400rpx;background-repeat: no-repeat;background-size: cover;background-position: 0rpx -235rpx;}
	.position-view{position: relative;left:50%;top:-320rpx;width: 96%;transform: translateX(-50%);height: auto;}
	.position-view .top-position-view {width: 100%;padding: 20rpx;}
	.position-view .top-position-view .address-text{font-size: 30rpx;color: #fff;font-weight: bold;margin: 0rpx 10rpx;}
	.position-view .top-position-view .add-icon{width: 50rpx;height: 50rpx;}
	.position-view .top-position-view .add-icon image{width: 100%;height: 100%;}
	.position-view .pos-options-view{background: #fff;width: 100%;height: auto;padding: 30rpx;border-radius: 20rpx;overflow: hidden;margin-bottom: 20rpx;}

	.section-title{font-size: 30rpx;font-weight: bold;color: #333;margin-bottom: 20rpx;}
	.section-title .status-dot{width: 14rpx;height: 14rpx;border-radius: 50%;margin-left: 12rpx;}
	.section-title .status-dot.online{background: #4CD964;}
	.section-title .status-dot.offline{background: #CCCCCC;}

	/* 设备信息 */
	.device-info .info-grid{display: flex;flex-wrap: wrap;}
	.device-info .info-item{width: 50%;margin-bottom: 16rpx;}
	.device-info .info-label{display: block;font-size: 22rpx;color: #999;margin-bottom: 4rpx;}
	.device-info .info-value{display: block;font-size: 26rpx;color: #333;}
	.action-btns{display: flex;margin-top: 20rpx;gap: 16rpx;}
	.action-btn{flex: 1;display: flex;align-items: center;justify-content: center;height: 72rpx;border-radius: 12rpx;font-size: 26rpx;color: #333;border: 1px solid #e0e0e0;background: #f9f9f9;}
	.action-btn:active{background: #ececec;}
	.action-icon{margin-right: 6rpx;}
	.action-btns .img{ width: 28rpx;height: 28rpx; vertical-align: middle;margin-right: 10rpx}

	/* 金额选择 */
	.amount-grid{display: flex;flex-wrap: wrap;justify-content: space-between;}
	.amount-item{width: 23%;border: 2px solid #E2DFDF;border-radius: 16rpx;padding: 24rpx 0;text-align: center;margin-bottom: 10rpx;}
	.amount-item .amount-value{font-size: 32rpx;font-weight: bold;color: #1A1A1A;}
	.amount-item .amount-label{font-size: 22rpx;color: #999;margin-top: 8rpx;}
	.amount-item.amount-active{border-color: #0074FE;}
	.amount-item.amount-active .amount-value{color: #0074FE;}
	.amount-item.amount-active .amount-label{color: #0074FE;}

	/* 路号选择 */
	.route-row{display: flex;}
	.route-btn{flex: 1;text-align: center;padding: 20rpx 0;border: 2px solid #E2DFDF;border-radius: 12rpx;font-size: 28rpx;color: #666;margin-right: 20rpx;}
	.route-btn:last-child{margin-right: 0;}
	.route-btn.route-active{border-color: #0074FE;color: #0074FE;font-weight: bold;background: rgba(0,116,254,0.05);}

	/* 自定义金额 */
	.custom-amount-row{display: flex;align-items: center;margin-top: 16rpx;}
	.custom-label{font-size: 26rpx;color: #666;width: 140rpx;flex-shrink: 0;}
	.custom-input-wrap{display: flex;align-items: center;flex: 1;height: 80rpx;border: 2px solid #E2DFDF;border-radius: 12rpx;padding: 0 20rpx;}
	.custom-input-wrap.input-active{border-color: #0074FE;}
	.input-prefix{font-size: 28rpx;color: #999;margin-right: 8rpx;}
	.custom-input{flex: 1;font-size: 28rpx;height: 100%;}

	/* 支付方式 */
	.pay-section .pay-option{display: flex;align-items: center;padding: 20rpx;border: 2px solid #E2DFDF;border-radius: 12rpx;margin-bottom: 16rpx;}
	.pay-section .pay-option.pay-option-active{border-color: #0074FE;background: rgba(0,116,254,0.03);}
	.pay-section .pay-option.pay-disabled{opacity: 0.5;}
	.pay-check{margin-right: 16rpx;}
	.radio-dot{width: 36rpx;height: 36rpx;border-radius: 50%;border: 2px solid #CCCCCC;}
	.radio-dot.radio-checked{border-color: #0074FE;background: #0074FE;position: relative;}
	.radio-dot.radio-checked::after{content: '';position: absolute;top: 50%;left: 50%;transform: translate(-50%,-50%);width: 14rpx;height: 14rpx;border-radius: 50%;background: #fff;}
	.pay-info{flex: 1;}
	.pay-info .pay-name{font-size: 28rpx;color: #333;font-weight: bold;margin-bottom: 4rpx;}
	.pay-info .pay-desc{font-size: 24rpx;color: #999;}
	.pay-info .pay-desc.pay-insufficient{color: #FF4444;}
	.pay-info .pay-expire{font-size: 22rpx;color: #999;margin-top: 4rpx;}

	.no-card-tip{background: #f5f5f5;border-radius: 12rpx;padding: 30rpx;text-align: center;font-size: 26rpx;color: #999;margin-bottom: 16rpx;}
	.no-card-tip .link-text{color: #0074FE;}

	/* 优惠券 */
	.coupon-row{margin-top: 0;padding: 30rpx;align-items: center;}
	.options-title{font-size: 28rpx;color: #000;font-weight: bold;letter-spacing: 2rpx;}
	.coupon-choose-view{font-size: 26rpx;color: #666;}
	.couponname{color:#fff;padding:4rpx 16rpx;font-weight:normal;border-radius:8rpx;font-size:24rpx;display:inline-block;margin:2rpx 0 2rpx 10rpx}

	/* 积分抵扣 */
	.deduct-view{flex: 1;font-size: 26rpx;margin-left: 20rpx;}
	.deduct-view .deduct-assistance{color: rgba(0, 0, 0, 0.5)}
	.deduct-view .deduct-price{color: #000000;padding: 0rpx 10rpx;}

	/* 底部栏 */
	.bottom-bar{width: 100%;background: #fff;position: fixed;bottom: 0;padding: 30rpx;padding-bottom: calc(20rpx + env(safe-area-inset-bottom));box-shadow: 0 -2rpx 10rpx rgba(0,0,0,0.05);}
	.submit-btn{background: linear-gradient(90deg, #065FFE 0%, #359BF7 100%);width: 48%;border-radius: 50px;height: 100rpx;color: #FFFFFF;font-size: 32rpx;font-weight: bold;text-align: center;justify-content: center;}
	.submit-btn.submit-disabled{background: #CCCCCC;color: #999;pointer-events: none;}

	/* 停售提示 */
	.sale-stop-tip{display: flex;align-items: center;background: #FFF3E0;border-left: 6rpx solid #FF9800;}
	.sale-stop-tip .stop-icon{font-size: 40rpx;margin-right: 16rpx;}
	.sale-stop-tip .stop-text{font-size: 28rpx;color: #E65100;font-weight: bold;}
	.bottom-bar .left-view{flex: 1;}
	.bottom-bar .left-view .discount-num{font-size: 24rpx;color: rgba(34, 34, 34, 0.6);margin-top: 5rpx;}

	/* 弹窗 */
	.popup__container{position: fixed;top: 0;left: 0;right: 0;bottom: 0;z-index: 999;}
	.popup__overlay{position: absolute;top: 0;left: 0;right: 0;bottom: 0;background: rgba(0,0,0,0.5);}
	.popup__modal{position: absolute;bottom: 0;left: 0;right: 0;background: #fff;border-radius: 24rpx 24rpx 0 0;max-height: 70vh;overflow-y: auto;}
	.popup__title{display: flex;justify-content: space-between;align-items: center;padding: 30rpx;border-bottom: 1px solid #f0f0f0;}
	.popup__title-text{font-size: 32rpx;font-weight: bold;}
	.popup__content{padding: 20rpx;max-height: 50vh;overflow-y: auto;}

	.tips-text{font-size: 24rpx;color: #999;line-height: 40rpx;}
	uni-checkbox .uni-checkbox-input{border-radius: 3upx !important;color: #ffffff !important;}
	uni-checkbox .uni-checkbox-input.uni-checkbox-input-checked{color: #fff;border-color: rgb(0, 122, 255);background: rgb(0, 122, 255);}
</style>
