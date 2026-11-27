<template>
<view class="container">
	<view class="device-header">
		<text class="device-code">自动计价设置</text>
	</view>
	<view class="form-box">
		<view class="flow-tip">用于现场校准计费与流量，校准完成会自动下发到机器。</view>

		<!-- 设备选择 -->
		<view class="form-row">
			<text class="label">选择设备：</text>
			<picker class="picker" mode="selector" :range="deviceNames" @change="onDeviceChange">
				<view class="picker-value" :class="equipment_code ? '' : 'placeholder'">
					{{ equipment_code ? equipment_code + (device_name ? '（' + device_name + '）' : '') : '请选择设备' }}
				</view>
			</picker>
		</view>

		<!-- 通道 -->
		<view class="form-row">
			<text class="label">计价通道：</text>
			<view class="radio-group">
				<view class="radio-item" :class="form.channel == '01' ? 'checked' : ''" @tap="form.channel = '01'">1路</view>
				<view class="radio-item" :class="form.channel == '02' ? 'checked' : ''" @tap="form.channel = '02'">2路</view>
			</view>
		</view>

		<!-- 计价模式 -->
		<view class="form-row">
			<text class="label">选择计价模式：</text>
			<view class="radio-group">
				<view class="radio-item" :class="form.mode == '01' ? 'checked' : ''" @tap="form.mode = '01'">时间模式</view>
				<view class="radio-item" :class="form.mode == '02' ? 'checked' : ''" @tap="form.mode = '02'">流量模式</view>
			</view>
		</view>

		<!-- 价格 -->
		<view class="form-row">
			<text class="label">输入价格（分）：</text>
			<input class="input" type="number" v-model="form.amount" placeholder="100" />
		</view>
		<view class="form-tip">单位：分（1元 = 100分）范围：10-6000</view>

		<!-- 水量 -->
		<view class="form-row">
			<text class="label">输入水量（ML）：</text>
			<input class="input" type="number" v-model="form.water_ml" placeholder="7500" />
		</view>
		<view class="form-tip">单位：毫升（mL）范围：1-65000</view>

		<!-- 使用说明 -->
		<view class="flow-tip" style="background:#fff; color:#666; margin-top:20rpx;">
			1、机器空闲状态点击进入模式，机器进入等待模式<br>
			2、按机器上的灌装或点击开始按钮，机器自动出水<br>
			3、打水结束后，按机器上的停止灌装键或点击页面上的停止按钮<br>
			4、机器自动计算费率，并同步保存到线上<br>
			如点击开始和停止时机器没反应，可多点几次
		</view>

		<!-- 三个操作按钮 -->
		<view class="action-box">
			<button class="action-btn btn-enter" :loading="loading==='00'" @tap="sendRate('00')">① 进入自动计价</button>
			<button class="action-btn btn-start" :loading="loading==='01'" @tap="sendRate('01')">② 开始计价</button>
			<button class="action-btn btn-end"   :loading="loading==='02'" @tap="sendRate('02')">③ 结束计价</button>
		</view>
	</view>
</view>
</template>

<script>
var app = getApp();
export default {
	data() {
		return {
			loading: '',
			equipment_code: '',
			device_name: '',
			devices: [],
			deviceNames: [],
			form: {
				channel: '01',
				amount: '100',
				water_ml: '7500',
				mode: '01'
			}
		};
	},
	onLoad: function(opt) {
		this.opt = app.getopts(opt);
		// 支持从设备列表传入设备号
		this.loadDevices(this.opt.equipment_code || '');
	},
	methods: {
		loadDevices: function(preCode) {
			var that = this;
			app.post('ApiAdminYuefengWater/getDeviceList', { pagenum: 1, keyword: '' }, function(res) {
				if (res.status == 1) {
					var list = res.datalist || [];
					that.devices = list;
					that.deviceNames = list.map(function(v) { return v.equipment_code + (v.device_name ? '（' + v.device_name + '）' : ''); });
					if (preCode) {
						that.equipment_code = preCode;
						var found = list.find(function(v) { return v.equipment_code == preCode; });
						if (found) that.device_name = found.device_name || '';
					}
				}
			});
		},
		onDeviceChange: function(e) {
			var idx = Number(e.detail.value);
			if (this.devices[idx]) {
				this.equipment_code = this.devices[idx].equipment_code;
				this.device_name = this.devices[idx].device_name || '';
			}
		},
		sendRate: function(action) {
			var that = this;
			if (!that.equipment_code) { app.error('请先选择设备'); return; }
			if (!that.form.amount || Number(that.form.amount) <= 0) { app.error('请输入预扣费金额'); return; }
			if (!that.form.water_ml || Number(that.form.water_ml) <= 0) { app.error('请输入水量'); return; }

			that.loading = action;
			app.post('ApiAdminYuefengWater/autoRate', {
				equipment_code: that.equipment_code,
				channel: that.form.channel,
				action: action,
				amount: that.form.amount,
				water_ml: that.form.water_ml,
				mode: that.form.mode
			}, function(res) {
				that.loading = '';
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
.form-box { padding: 0 30rpx; }
.flow-tip { background: #e8f4ff; color: #2A6DF7; font-size: 22rpx; padding: 16rpx 20rpx; border-radius: 8rpx; margin: 20rpx 0; line-height: 1.6; }
.form-row { display: flex; align-items: center; padding: 16rpx 20rpx; background: #fff; margin-top: 10rpx; border-radius: 8rpx; }
.form-row .label { font-size: 26rpx; color: #333; width: 240rpx; flex-shrink: 0; }
.form-row .input { flex: 1; height: 56rpx; border: 1px solid #ddd; border-radius: 6rpx; padding: 0 16rpx; font-size: 26rpx; text-align: right; }
.form-tip { font-size: 22rpx; color: #999; padding: 4rpx 20rpx; background: #fff; }
.radio-group { display: flex; flex: 1; justify-content: flex-end; }
.radio-item { padding: 10rpx 24rpx; border: 1px solid #ddd; border-radius: 6rpx; font-size: 24rpx; color: #666; margin-left: 12rpx; }
.radio-item.checked { background: #2A6DF7; color: #fff; border-color: #2A6DF7; }
.picker { flex: 1; }
.picker-value { height: 56rpx; line-height: 56rpx; border: 1px solid #ddd; border-radius: 6rpx; padding: 0 16rpx; font-size: 26rpx; }
.picker-value.placeholder { color: #999; }
.action-box { margin-top: 30rpx; }
.action-btn { margin: 16rpx 0; height: 80rpx; line-height: 80rpx; border-radius: 10rpx; font-size: 28rpx; color: #fff; text-align: center; }
.btn-enter { background: #95a5a6; }
.btn-start { background: #2A6DF7; }
.btn-end { background: #e74c3c; }
</style>
