<template>
<view class="container">
	<block v-if="isload">
		<view class="device-header">
			<text class="device-code">设备编号：{{equipment_code}}</text>
		</view>

		<view class="form-box">
			<!-- ========== 水控机参数 (device_type 11/17) ========== -->
			<block v-if="isWaterControl">
				<view class="ch-title">水控机参数</view>
				<view class="section-title">基本参数</view>
				<view class="form-row">
					<text class="label">费率(分)：</text>
					<input class="input" type="number" placeholder="100" v-model="form.ch1.card_fee" />
				</view>
				<view class="form-tip">范围：50-900分，默认100分</view>
				<view class="form-row">
					<text class="label">出液量(ml)：</text>
					<input class="input" type="number" placeholder="10" v-model="form.water_volume" />
				</view>
				<view class="form-tip">范围：1-65000ml，默认10ml</view>
				<view class="form-row">
					<text class="label">流量计脉冲数：</text>
					<input class="input" type="number" placeholder="450" v-model="form.pulse_count" />
				</view>
				<view class="form-tip">范围：1-2000个，默认450个</view>
				<view class="form-row">
					<text class="label">出水时间(秒)：</text>
					<input class="input" type="number" placeholder="45" v-model="form.ch1.card_water_time" />
				</view>
				<view class="form-tip">范围：1-1000秒，默认45秒</view>
				<view class="section-save" @tap="doSectionSave('wc_basic')">保存并下发设备</view>

				<view class="section-title">运行设置</view>
				<view class="form-row">
					<text class="label">计费模式：</text>
					<view class="radio-group">
						<view class="radio-item" :class="form.billing_mode == 1 ? 'checked' : ''" @tap="form.billing_mode = 1">时间模式</view>
						<view class="radio-item" :class="form.billing_mode == 2 ? 'checked' : ''" @tap="form.billing_mode = 2">流量模式</view>
					</view>
				</view>
				<view class="form-row">
					<text class="label">按键启用：</text>
					<view class="radio-group">
						<view class="radio-item" :class="form.key_enable == 1 ? 'checked' : ''" @tap="form.key_enable = 1">开启</view>
						<view class="radio-item" :class="form.key_enable == 2 ? 'checked' : ''" @tap="form.key_enable = 2">关闭</view>
					</view>
				</view>
				<view class="section-save" @tap="doSectionSave('wc_runtime')">保存并下发设备</view>
			</block>

			<!-- ========== 售水机参数 (售水机/售液机) ========== -->
			<block v-if="!isWaterControl">
				<!-- ========== 1路参数 ========== -->
				<view class="ch-title">1路参数</view>
				<view class="section-title">刷卡参数</view>
				<view class="form-row">
					<text class="label">刷卡扣费金额(分)：</text>
					<input class="input" type="number" placeholder="100" v-model="form.ch1.card_fee" />
				</view>
				<view class="form-row">
					<text class="label">刷卡打水时间(秒)：</text>
					<input class="input" type="number" placeholder="45" v-model="form.ch1.card_water_time" />
				</view>
				<view class="form-row">
					<text class="label">刷卡打水水量(mL)：</text>
					<input class="input" type="number" placeholder="7500" v-model="form.ch1.card_water_volume" />
				</view>
				<view class="section-save" @tap="doSectionSave('ch1_card')">保存并下发设备</view>
				<view class="section-title">投币参数</view>
				<view class="form-row">
					<text class="label">5角投币打水时间(秒)：</text>
					<input class="input" type="number" placeholder="22" v-model="form.ch1.coin_water_time" />
				</view>
				<view class="form-row">
					<text class="label">5角投币打水量(mL)：</text>
					<input class="input" type="number" placeholder="3750" v-model="form.ch1.coin_water_volume" />
				</view>
				<view class="section-save" @tap="doSectionSave('ch1_coin')">保存并下发设备</view>
				<view class="section-title">微信参数</view>
				<view class="form-row">
					<text class="label">微信打水金额(分)：</text>
					<input class="input" type="number" placeholder="100" v-model="form.ch1.wechat_fee" />
				</view>
				<view class="form-row">
					<text class="label">微信打水时间(秒)：</text>
					<input class="input" type="number" placeholder="45" v-model="form.ch1.wechat_water_time" />
				</view>
				<view class="form-row">
					<text class="label">微信打水量(mL)：</text>
					<input class="input" type="number" placeholder="7500" v-model="form.ch1.wechat_water_volume" />
				</view>
				<view class="section-save" @tap="doSectionSave('ch1_wechat')">保存并下发设备</view>

				<!-- ========== 2路参数 ========== -->
				<block v-if="isDual">
				<view class="ch-title">2路参数</view>
				<view class="section-title">刷卡参数</view>
				<view class="form-row">
					<text class="label">刷卡扣费金额(分)：</text>
					<input class="input" type="number" placeholder="100" v-model="form.ch2.card_fee" />
				</view>
				<view class="form-row">
					<text class="label">刷卡打水时间(秒)：</text>
					<input class="input" type="number" placeholder="45" v-model="form.ch2.card_water_time" />
				</view>
				<view class="form-row">
					<text class="label">刷卡打水水量(mL)：</text>
					<input class="input" type="number" placeholder="7500" v-model="form.ch2.card_water_volume" />
				</view>
				<view class="section-save" @tap="doSectionSave('ch2_card')">保存并下发设备</view>
				<view class="section-title">投币参数</view>
				<view class="form-row">
					<text class="label">5角投币打水时间(秒)：</text>
					<input class="input" type="number" placeholder="22" v-model="form.ch2.coin_water_time" />
				</view>
				<view class="form-row">
					<text class="label">5角投币打水量(mL)：</text>
					<input class="input" type="number" placeholder="3750" v-model="form.ch2.coin_water_volume" />
				</view>
				<view class="section-save" @tap="doSectionSave('ch2_coin')">保存并下发设备</view>
				<view class="section-title">微信参数</view>
				<view class="form-row">
					<text class="label">微信打水金额(分)：</text>
					<input class="input" type="number" placeholder="100" v-model="form.ch2.wechat_fee" />
				</view>
				<view class="form-row">
					<text class="label">微信打水时间(秒)：</text>
					<input class="input" type="number" placeholder="45" v-model="form.ch2.wechat_water_time" />
				</view>
				<view class="form-row">
					<text class="label">微信打水量(mL)：</text>
					<input class="input" type="number" placeholder="7500" v-model="form.ch2.wechat_water_volume" />
				</view>
				<view class="section-save" @tap="doSectionSave('ch2_wechat')">保存并下发设备</view>
				</block>

				<!-- ========== 公共参数 ========== -->
				<view class="ch-title">公共参数</view>
				<view class="section-title">投币设置</view>
				<view class="form-row">
					<text class="label">投币数量(个)：</text>
					<input class="input" type="number" placeholder="5" v-model="form.coin_count" />
				</view>
				<view class="section-save" @tap="doSectionSave('coin')">保存并下发设备</view>
				<view class="section-title">计费与流量</view>
				<view class="form-row">
					<text class="label">计费模式：</text>
					<view class="radio-group">
						<view class="radio-item" :class="form.billing_mode == 1 ? 'checked' : ''" @tap="form.billing_mode = 1">时间模式</view>
						<view class="radio-item" :class="form.billing_mode == 2 ? 'checked' : ''" @tap="form.billing_mode = 2">流量模式</view>
					</view>
				</view>
				<view class="form-row">
					<text class="label">流量计脉冲数：</text>
					<input class="input" type="number" placeholder="450" v-model="form.pulse_count" />
				</view>
				<view class="section-save" @tap="doSectionSave('billing')">保存并下发设备</view>
				<view class="section-title">时间设置</view>
				<view class="form-row">
					<text class="label">钱数回收时间(秒)：</text>
					<input class="input" type="number" placeholder="60" v-model="form.money_recycle_time" />
				</view>
				<view class="form-row">
					<text class="label">打水灯延时(秒)：</text>
					<input class="input" type="number" placeholder="60" v-model="form.light_delay" />
				</view>
				<view class="form-row">
					<text class="label">打水锁延时(秒)：</text>
					<input class="input" type="number" placeholder="60" v-model="form.lock_delay" />
				</view>
				<view class="form-row">
					<text class="label">制水延时(分)：</text>
					<input class="input" type="number" placeholder="1" v-model="form.water_make_delay" />
				</view>
				<view class="section-save" @tap="doSectionSave('timing')">保存并下发设备</view>
				<view class="section-title">语音设置</view>
				<view class="form-row">
					<text class="label">语音模式：</text>
					<view class="radio-group">
						<view class="radio-item" :class="form.voice_mode == 1 ? 'checked' : ''" @tap="form.voice_mode = 1">开启语音</view>
						<!-- <view class="radio-item" :class="form.voice_mode == 2 ? 'checked' : ''" @tap="form.voice_mode = 2">关闭语音播报</view> -->
						<view class="radio-item" :class="form.voice_mode == 3 ? 'checked' : ''" @tap="form.voice_mode = 3">关闭语音</view>
					</view>
				</view>
				<!-- <view class="form-row">
					<text class="label">刷卡后播报：</text>
					<input class="input" type="text" placeholder="刷卡成功后播放" v-model="form.voice_after_swipe" style="text-align:left" />
				</view>
				<view class="form-row">
					<text class="label">余额不足播报：</text>
					<input class="input" type="text" placeholder="余额不足时播放" v-model="form.voice_insufficient" style="text-align:left" />
				</view>
				<view class="form-row">
					<text class="label">金额播报后：</text>
					<input class="input" type="text" placeholder="金额播报结束后播放" v-model="form.voice_after_amount" style="text-align:left" />
				</view> -->
				<view class="section-save" @tap="doSectionSave('voice')">保存并下发设备</view>
				<view class="section-title">冲洗与杀菌</view>
				<view class="form-row">
					<text class="label">废水冲洗时间(秒)：</text>
					<input class="input" type="number" placeholder="10" v-model="form.waste_flush_time" />
				</view>
				<view class="form-row">
					<text class="label">废水冲洗间隔(分)：</text>
					<input class="input" type="number" placeholder="60" v-model="form.waste_flush_interval" />
				</view>
				<view class="form-row">
					<text class="label">臭氧杀菌时间(秒)：</text>
					<input class="input" type="number" placeholder="10" v-model="form.ozone_time" />
				</view>
				<view class="form-row">
					<text class="label">臭氧杀菌间隔(分)：</text>
					<input class="input" type="number" placeholder="60" v-model="form.ozone_interval" />
				</view>
				<view class="form-row">
					<text class="label">循环冲洗时间(秒)：</text>
					<input class="input" type="number" placeholder="10" v-model="form.cycle_flush_time" />
				</view>
				<view class="form-row">
					<text class="label">循环冲洗间隔(时)：</text>
					<input class="input" type="number" placeholder="4" v-model="form.cycle_flush_interval" />
				</view>
				<view class="section-save" @tap="doSectionSave('flush')">保存并下发设备</view>
				<view class="section-title">温控设置</view>
				<view class="form-row">
					<text class="label">加热温度下限(℃)：</text>
					<input class="input" type="number" placeholder="10" v-model="form.temp_low" />
				</view>
				<view class="form-row">
					<text class="label">加热温度上限(℃)：</text>
					<input class="input" type="number" placeholder="15" v-model="form.temp_high" />
				</view>
				<view class="section-save" @tap="doSectionSave('temp')">保存并下发设备</view>
				<view class="section-title">广告灯设置</view>
				<view class="form-row">
					<text class="label">开启时间：</text>
					<view class="time-group">
						<input class="time-input" type="number" placeholder="19" v-model="form.light_on_hour" /><text>时</text>
						<input class="time-input" type="number" placeholder="10" v-model="form.light_on_min" /><text>分</text>
					</view>
				</view>
				<view class="form-row">
					<text class="label">关闭时间：</text>
					<view class="time-group">
						<input class="time-input" type="number" placeholder="23" v-model="form.light_off_hour" /><text>时</text>
						<input class="time-input" type="number" placeholder="30" v-model="form.light_off_min" /><text>分</text>
					</view>
				</view>
				<view class="section-save" @tap="doSectionSave('light')">保存并下发设备</view>
			</block>
		</view>
	</block>
	<loading v-if="loading"></loading>
	<popmsg ref="popmsg"></popmsg>
</view>
</template>

<script>
var app = getApp();
var chFields = ['card_fee','card_water_time','card_water_volume','coin_water_time','coin_water_volume','wechat_fee','wechat_water_time','wechat_water_volume'];

export default {
	data() {
		return {
			loading: false,
			isload: false,
			isDual: false,
			isWaterControl: false,
			device_type: '',
			equipment_code: '',
			form: {
				ch1: { card_fee:'100', card_water_time:'45', card_water_volume:'7500', coin_water_time:'22', coin_water_volume:'3750', wechat_fee:'100', wechat_water_time:'45', wechat_water_volume:'7500' },
				ch2: { card_fee:'100', card_water_time:'45', card_water_volume:'7500', coin_water_time:'22', coin_water_volume:'3750', wechat_fee:'100', wechat_water_time:'45', wechat_water_volume:'7500' },
				coin_count:'5', billing_mode:1, pulse_count:'450', money_recycle_time:'60', light_delay:'60', lock_delay:'60', water_make_delay:'1',
				waste_flush_time:'10', waste_flush_interval:'60', ozone_time:'10', ozone_interval:'60',
				temp_low:'10', temp_high:'15', light_on_hour:'19', light_on_min:'10', light_off_hour:'23', light_off_min:'30',
				cycle_flush_time:'10', cycle_flush_interval:'4', voice_mode:1,
				voice_content:'',
				voice_after_swipe:'',
				voice_insufficient:'',
				voice_after_amount:'',
				water_volume:'10', key_enable:1
			}
		};
	},
	onLoad: function(opt) {
		this.opt = app.getopts(opt);
		var code = this.opt.equipment_code || '';
		if (!code) { app.error('缺少设备编号'); uni.navigateBack(); return; }
		this.equipment_code = code;
		this.loadParams();
	},
	methods: {
		loadParams: function() {
			var that = this;
			that.loading = true;
			app.get('ApiAdminYuefengWater/deviceParams', { equipment_code: that.equipment_code }, function(res) {
				that.loading = false;
				if (res.status == 1) {
					that.device_type = String(res.device_type || '');
					that.isDual = res.is_dual || false;
					that.isWaterControl = (that.device_type == '11' || that.device_type == '17');
					// 水控机默认计费模式为流量模式
					if (that.isWaterControl) {
						that.form.billing_mode = 2;
					}
					if (res.ch1) {
						for (var k in res.ch1) { that.form.ch1[k] = String(res.ch1[k]); }
					}
					if (res.ch2) {
						for (var k in res.ch2) { that.form.ch2[k] = String(res.ch2[k]); }
					}
					if (res.common) {
						for (var k in res.common) { that.form[k] = typeof res.common[k] === 'number' ? res.common[k] : String(res.common[k]); }
					}
					that.isload = true;
				} else {
					app.error(res.msg);
				}
			});
		},
		doSectionSave: function(section) {
			var that = this;
			var info = { ch1: {}, ch2: {} };

			// 每个 section 对应要提交的字段
			var sectionFields = {
				ch1_card:    { ch1: ['card_fee','card_water_time','card_water_volume'] },
				ch1_coin:    { ch1: ['coin_water_time','coin_water_volume'] },
				ch1_wechat:  { ch1: ['wechat_fee','wechat_water_time','wechat_water_volume'] },
				ch2_card:    { ch2: ['card_fee','card_water_time','card_water_volume'] },
				ch2_coin:    { ch2: ['coin_water_time','coin_water_volume'] },
				ch2_wechat:  { ch2: ['wechat_fee','wechat_water_time','wechat_water_volume'] },
				coin:        { common: ['coin_count'] },
				billing:     { common: ['billing_mode','pulse_count'] },
				timing:      { common: ['money_recycle_time','light_delay','lock_delay','water_make_delay'] },
				voice:       { common: ['voice_mode','voice_after_swipe','voice_insufficient','voice_after_amount'] },
				flush:       { common: ['waste_flush_time','waste_flush_interval','ozone_time','ozone_interval','cycle_flush_time','cycle_flush_interval'] },
				temp:        { common: ['temp_low','temp_high'] },
				light:       { common: ['light_on_hour','light_on_min','light_off_hour','light_off_min'] },
				wc_basic:    { ch1: ['card_fee','card_water_time'], common: ['water_volume','pulse_count'] },
				wc_runtime:  { common: ['billing_mode','key_enable'] }
			};

			var fields = sectionFields[section];
			if (!fields) return;

			if (fields.ch1) {
				fields.ch1.forEach(function(k) { info.ch1[k] = that.form.ch1[k]; });
			}
			if (fields.ch2) {
				fields.ch2.forEach(function(k) { info.ch2[k] = that.form.ch2[k]; });
			}
			if (fields.common) {
				fields.common.forEach(function(k) { info[k] = that.form[k]; });
			}

			that.loading = true;
			app.post('ApiAdminYuefengWater/deviceParams', { equipment_code: that.equipment_code, info: info }, function(res) {
				that.loading = false;
				if (res.status == 1) { app.success(res.msg); } else { app.error(res.msg); }
			});
		}
	}
};
</script>

<style>
.container { width: 100%; background: #f5f5f5; min-height: 100vh; padding-bottom: 40rpx; }
.device-header { background: #fff; padding: 24rpx 30rpx; border-bottom: 1px solid #eee; }
.device-code { font-size: 28rpx; color: #333; font-weight: bold; }
.ch-title { font-size: 30rpx; font-weight: bold; color: #FF5722; padding: 24rpx 30rpx 12rpx; background: #fff; margin-top: 16rpx; border-left: 6rpx solid #FF5722; }
.form-box { padding: 0 30rpx; }
.section-title { font-size: 28rpx; font-weight: bold; color: #2A6DF7; padding: 20rpx 0 10rpx; margin-top: 10rpx; border-bottom: 1px dashed #e0e0e0; }
.form-row { display: flex; align-items: center; padding: 16rpx 0; background: #fff; margin-top: 10rpx; border-radius: 8rpx; padding: 16rpx 20rpx; }
.form-row .label { font-size: 26rpx; color: #333; width: 310rpx; flex-shrink: 0; }
.form-row .input { flex: 1; height: 56rpx; border: 1px solid #ddd; border-radius: 6rpx; padding: 0 16rpx; font-size: 26rpx; text-align: right; }
.form-tip { font-size: 22rpx; color: #999; padding: 4rpx 20rpx; background: #fff; }
.radio-group { display: flex; flex: 1; justify-content: flex-end; }
.radio-item { padding: 10rpx 24rpx; border: 1px solid #ddd; border-radius: 6rpx; font-size: 24rpx; color: #666; margin-left: 12rpx; }
.radio-item.checked { background: #2A6DF7; color: #fff; border-color: #2A6DF7; }
.time-group { display: flex; align-items: center; flex: 1; justify-content: flex-end; }
.time-input { width: 100rpx; height: 56rpx; border: 1px solid #ddd; border-radius: 6rpx; padding: 0 10rpx; font-size: 26rpx; text-align: center; margin: 0 8rpx; }
.section-save { margin: 12rpx auto 4rpx; height: 56rpx; line-height: 56rpx; text-align: center; background: #2A6DF7; color: #fff; font-size: 24rpx; border-radius: 8rpx; width: 190rpx; }
</style>
