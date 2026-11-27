<template>
<view class="container">
	<!-- #ifndef H5 || APP-PLUS -->
	<view class="topsearch flex-y-center">
		<view class="f1 flex-y-center">
			<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
			<input :value="keyword" placeholder="搜索设备编号/名称/地址" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
		</view>
	</view>
	<!-- #endif -->
	<view class="filter-bar">
		<view class="bid-filter" v-if="bid == 0">
			<picker mode="selector" :range="bidList" range-key="name" @change="onBidChange">
				<view class="bid-picker">
					<text class="bid-label">所属商家</text>
					<text class="bid-value" v-if="selectBidName">{{selectBidName}}</text>
					<text class="bid-value" v-else>全部</text>
					<text class="picker-arrow">▼</text>
				</view>
			</picker>
		</view>
		<view class="add-bar"  v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterDevice_edit'))">
			<view class="add-btn" @tap="gotoAdd">+ 添加设备</view>
		</view>
	</view>
	<view class="order-content">
		<block v-for="(item, index) in datalist" :key="index">
			<view class="device-box">
				<view class="content">
					<view class="detail">
						<view class="t1">
							{{item.device_name || item.equipment_code}}
							<view class="status-dot" :class="item.online_status == 1 ? 'online' : 'offline'"></view>
							<text class="status-text">{{item.online_status == 1 ? '在线' : '离线'}}</text>
							<view class="del-btn" @tap.stop="doDelete" :data-id="item.id" :data-name="item.device_name || item.equipment_code"
								v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterDevice_del'))">删除设备</view>
						</view>
						<view class="t2">设备编号：{{item.equipment_code}}</view>
						<view class="t2">设备类型：{{item.device_type_name}}</view>
						<view class="t2" v-if="bid == 0 && item.bname">所属商户：{{item.bname}}</view>
						<view class="t2">地址：{{item.location}}</view>
						<view class="t2" v-if="item.water_level !== null && item.water_level !== ''">水位：{{item.water_level}}%</view>
						<view class="t2" v-if="item.machine_status !== null && item.machine_status !== ''">机器状态：{{item.machine_status == 0 ? '正常' : '忙碌' }}</view>
						<view class="t2">最后在线：{{item.last_online_time || '暂无'}}</view>
							<view class="t2 fee-row" v-if="item.data_fee > 0" style="height: 50rpx;">
								流量费到期：<text :class="item.fee_status == 2 ? 'fee-expired' : item.fee_status == 1 ? 'fee-warning' : 'fee-normal'">{{item.data_fee_expire || '未设置'}}</text>
								<text class="fee-amount">（{{item.data_fee}}元/年）</text>
								<view class="pay-btn" v-if="item.fee_status != 0 && item.data_fee > 0" @tap.stop="topayFee" :data-device="item">续费</view>
							</view>
						<view class="switch-row">
								<text class="switch-status" v-for="s in [{k:'water_sale',l:'售水',v:item.water_sale_status},{k:'water_make',l:'制水',v:item.water_make_status},{k:'temp_control',l:'温控',v:item.temp_control_status},{k:'free_water',l:'免费',v:item.free_water_status}]" :key="s.k" :style="{background:s.v==1?'#e8f5e9':'#f5f5f5',color:s.v==1?'#5fb878':'#999',border:'1px solid '+(s.v==1?'#5fb878':'#ddd')}">{{s.l}}</text>
								<view class="switch-ctrl-btn" @tap.stop="showSwitchPopup" :data-code="item.equipment_code" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterDevice_control'))">控制</view>
						</view>
					</view>
				</view>
				<view class="op-btns">
					
					<view class="btn-row">
						<view class="ctrl-btn param-btn" @tap="gotoParams" :data-code="item.equipment_code" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterDevice_params'))">参数设置</view>
						<view class="ctrl-btn rate-btn" @tap="gotoAutoRate" :data-code="item.equipment_code" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterDevice_autoRate'))">自动计价</view>
						<view class="ctrl-btn edit-btn" @tap="gotoEdit" :data-id="item.id" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterDevice_edit'))">编辑设备</view>
					</view>
					<!-- <view class="tank-row" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterDevice_water'))">
						<text class="tank-label">水箱容量设置（L）：</text>
						<view class="tank-inputs">
							<input class="tank-input" :value="item.tank_capacity" placeholder="容量(L)" @input="onTankInput" :data-code="item.equipment_code" data-field="capacity" />
							<input class="tank-input" :value="item.tank_threshold" placeholder="阈值(L)" @input="onTankInput" :data-code="item.equipment_code" data-field="threshold" />
							<view class="ctrl-btn tank-btn" @tap="doTankCapacity" :data-code="item.equipment_code">设置</view>
						</view>
					</view> -->
				</view>
			</view>
		</block>
	</view>
	<loading v-if="loading"></loading>
	<nomore v-if="nomore"></nomore>
	<nodata v-if="nodata"></nodata>
	<!-- 控制弹窗 -->
	<view class="switch-popup" v-if="switchPopupShow">
		<view class="switch-popup-mask" @tap="closeSwitchPopup"></view>
		<view class="switch-popup-body">
			<view class="switch-popup-title">设备控制</view>
			<view class="switch-popup-item" v-for="(s, si) in switchOptions" :key="si" @tap="onSwitchSelect(si)">{{s.label}}</view>
			<view class="switch-popup-cancel" @tap="closeSwitchPopup">取消</view>
		</view>
	</view>
	<popmsg ref="popmsg"></popmsg>
</view>
</template>

<script>
var app = getApp();

export default {
	data() {
		return {
			datalist: [],
			pagenum: 1,
			nomore: false,
			loading: false,
			isload: false,
			nodata: false,
			keyword: '',
			tankData: {},
			pre_url: app.globalData.pre_url,
			auth_data_menu:{},
			// 控制弹窗
			switchPopupShow: false,
			switchPopupCode: '',
			switchOptions: [
				{ key: 'water_sale', label: '售水-开启', val: 1 },
				{ key: 'water_sale', label: '售水-关闭', val: 0 },
				{ key: 'water_make', label: '制水-开启', val: 1 },
				{ key: 'water_make', label: '制水-关闭', val: 0 },
				{ key: 'temp_control', label: '温控-开启', val: 1 },
				{ key: 'temp_control', label: '温控-关闭', val: 0 },
				{ key: 'free_water', label: '免费打水-开启', val: 1 },
				{ key: 'free_water', label: '免费打水-关闭', val: 0 },
			],
			// 平台管理员商家筛选
			bid: 'all',
			bidList: [],
			selectBid: 'all',
			selectBidName: '全部'
		};
	},
	onLoad: function(opt) {
		this.opt = app.getopts(opt);
		this.getdata();
	},
	onPullDownRefresh: function() {
		this.getdata();
	},
	onReachBottom: function() {
		if (!this.nodata && !this.nomore) {
			this.pagenum = this.pagenum + 1;
			this.getdata(true);
		}
	},
	onNavigationBarSearchInputConfirmed: function(e) {
		this.searchConfirm({ detail: { value: e.text } });
	},
	methods: {
		getdata: function(loadmore) {
			if (!loadmore) {
				this.pagenum = 1;
				this.datalist = [];
			}
			var that = this;
			var pagenum = that.pagenum;
			that.nodata = false;
			that.nomore = false;
			that.loading = true;
			app.post('ApiAdminYuefengWater/getDeviceList', { keyword: that.keyword, pagenum: pagenum, bid: that.selectBid }, function(res) {
				that.loading = false;
				var data = res.datalist;
				if (pagenum == 1) {
					that.datalist = data;
					if (data.length == 0) { that.nodata = true; }
					that.auth_data_menu = res.auth_data_menu;
					if (res.bid !== undefined) that.bid = res.bid;
					if (res.bid_list) that.bidList = res.bid_list;
					that.loaded();
				} else {
					if (data.length == 0) {
						that.nomore = true;
					} else {
						that.datalist = that.datalist.concat(data);
					}
				}
			});
		},
		doControl: function(e) {
			var code = e.currentTarget.dataset.code;
			var action = e.currentTarget.dataset.action;
			var actionName = { power_on: '开机', power_off: '关机', water_on: '开启售水', water_off: '关闭售水', water_make_on: '开启制水', water_make_off: '关闭制水', temp_control_on: '开启温控', temp_control_off: '关闭温控', free_on: '开启免费打水', free_off: '关闭免费打水' };
			var that = this;
			app.confirm('确定要对设备 ' + code + ' 执行"' + (actionName[action] || action) + '"操作吗?', function() {
				that.loading = true;
				app.post('ApiAdminYuefengWater/deviceControl', { equipment_code: code, action: action }, function(res) {
					that.loading = false;
					if (res.status == 1) {
						app.success(res.msg);
					} else {
						app.error(res.msg);
					}
				});
			});
		},
		showSwitchPopup: function(e) {
			this.switchPopupCode = e.currentTarget.dataset.code;
			this.switchPopupShow = true;
		},
		closeSwitchPopup: function() {
			this.switchPopupShow = false;
		},
		onSwitchSelect: function(idx) {
			var s = this.switchOptions[idx];
			var code = this.switchPopupCode;
			this.switchPopupShow = false;
			this.loading = true;
			var that = this;
			app.post('ApiAdminYuefengWater/deviceToggleSwitch', { equipment_code: code, switch_type: s.key, new_status: s.val }, function(res) {
				that.loading = false;
				if (res.status == 1) { app.success(res.msg); that.getdata(false); }
				else { app.error(res.msg); }
			});
		},
		onTankInput: function(e) {
			var code = e.currentTarget.dataset.code;
			var field = e.currentTarget.dataset.field;
			if (!this.tankData[code]) { this.tankData[code] = {}; }
			this.tankData[code][field] = e.detail.value;
		},
		doTankCapacity: function(e) {
			var code = e.currentTarget.dataset.code;
			var data = this.tankData[code] || {};
			var device = null;
			for (var i = 0; i < this.datalist.length; i++) {
				if (this.datalist[i].equipment_code == code) {
					device = this.datalist[i];
					break;
				}
			}
			var capacity = parseInt(data.capacity) || (device ? parseInt(device.tank_capacity) : 0) || 0;
			var threshold = parseInt(data.threshold) || (device ? parseInt(device.tank_threshold) : 0) || 0;
			if (capacity <= 0 || threshold <= 0) {
				app.error('请输入有效的容量和阈值');
				return;
			}
			var that = this;
			app.confirm('确定设置设备 ' + code + ' 的水箱容量为 ' + capacity + 'L，阈值为 ' + threshold + 'L 吗?', function() {
				that.loading = true;
				app.post('ApiAdminYuefengWater/deviceTankCapacity', { equipment_code: code, capacity: capacity, threshold: threshold }, function(res) {
					that.loading = false;
					if (res.status == 1) {
						app.success(res.msg);
					} else {
						app.error(res.msg);
					}
				});
			});
		},
			topayFee: function(e) {
				var device = e.currentTarget.dataset.device;
				var that = this;
				app.post('ApiYuefengWater/createDataFeeOrder', {
					bid: device.bid || that.opt.bid || 0,
					device_id: device.id
				}, function(res) {
					if (res.status == 1 && res.payorderid) {
						uni.navigateTo({ url: '/pagesM/pay/pay?id=' + res.payorderid });
					} else {
						app.error(res.msg || '创建订单失败');
					}
				});
			},
			gotoParams: function(e) {
				var code = e.currentTarget.dataset.code;
				app.goto('/adminExt/yuefengWater/deviceParams?equipment_code=' + code);
			},
			gotoAutoRate: function(e) {
				var code = e.currentTarget.dataset.code;
				app.goto('/adminExt/yuefengWater/autoRate?equipment_code=' + code);
			},
			gotoAdd: function() {
				app.goto('/adminExt/yuefengWater/deviceEdit');
			},
			gotoEdit: function(e) {
				var id = e.currentTarget.dataset.id;
				app.goto('/adminExt/yuefengWater/deviceEdit?id=' + id);
			},
		searchConfirm: function(e) {
			this.keyword = e.detail.value;
			this.getdata(false);
		},
		onBidChange: function(e) {
			var idx = e.detail.value;
			var item = this.bidList[idx];
			this.selectBid = item ? item.id : 0;
			this.selectBidName = item ? item.name : '全部商家';
			this.getdata(false);
		},
		doDelete: function(e) {
			var id = e.currentTarget.dataset.id;
			var name = e.currentTarget.dataset.name;
			var that = this;
			app.confirm('确定要删除设备「' + name + '」吗？删除后不可恢复！', function() {
				that.loading = true;
				app.post('ApiAdminYuefengWater/deviceDel', { id: id }, function(res) {
					that.loading = false;
					if (res.status == 1) {
						app.success(res.msg);
						that.getdata(false);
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
.container { width: 100%; }
.filter-bar { width: 94%; margin: 10rpx 3%; display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.bid-filter { flex: 1; min-width: 0; }
.bid-picker { display: flex; align-items: center; height: 64rpx; padding: 0 20rpx; background: #fff; border-radius: 8rpx; }
.bid-label { font-size: 26rpx; color: #999; margin-right: 16rpx; flex-shrink: 0; }
.bid-value { flex: 1; font-size: 28rpx; color: #333; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.picker-arrow { font-size: 22rpx; color: #999; }
.add-bar { flex-shrink: 0; }
.add-btn { padding: 12rpx 30rpx; background: #2A6DF7; color: #fff; border-radius: 30rpx; font-size: 26rpx; }
.topsearch { width: 94%; margin: 10rpx 3%; }
.topsearch .f1 { height: 60rpx; border-radius: 30rpx; border: 0; background-color: #fff; flex: 1; }
.topsearch .f1 .img { width: 24rpx; height: 24rpx; margin-left: 10px; }
.topsearch .f1 input { height: 100%; flex: 1; padding: 0 20rpx; font-size: 28rpx; color: #333; }
.order-content { display: flex; flex-direction: column; padding-bottom: 80rpx; }
.device-box { width: 94%; margin: 10rpx 3%; padding: 16rpx 3%; background: #fff; border-radius: 8px; }
.device-box .content { display: flex; width: 100%; padding: 10rpx 0px; position: relative; }
.device-box .content .detail { display: flex; flex-direction: column; margin-left: 14rpx; flex: 1; }
.device-box .content .detail .t1 { font-size: 30rpx; font-weight: bold; min-height: 50rpx; line-height: 50rpx; display: flex; align-items: center; }
.device-box .content .detail .t2 { height: 36rpx; line-height: 36rpx; color: #999; overflow: hidden; font-size: 24rpx; }
.status-dot { width: 16rpx; height: 16rpx; border-radius: 50%; margin: 0 8rpx 0 16rpx; }
.status-dot.online { background: #07C160; }
.status-dot.offline { background: #ccc; }
.status-text { font-size: 24rpx; color: #999; font-weight: normal; }
.del-btn { margin-left: auto; font-size: 22rpx; padding: 8rpx 20rpx; background: #e74c3c; color: #fff; border-radius: 8rpx; }
.op-btns { border-top: 1px solid #eee; padding-top: 16rpx; margin-top: 6rpx; }
.btn-row { display: flex; margin-bottom: 12rpx; }
.ctrl-btn { margin-left: 16rpx; padding: 10rpx 24rpx; background: #f0f0f0; border: 1px solid #ddd; border-radius: 6rpx; font-size: 24rpx; color: #333; text-align: center; }
.ctrl-btn:first-child { margin-left: 0; }
.tank-row { display: flex; flex-direction: column; }
.tank-label { font-size: 24rpx; color: #666; margin-bottom: 8rpx; }
.tank-inputs { display: flex; align-items: center; }
.tank-input { width: 140rpx; height: 56rpx; border: 1px solid #ddd; border-radius: 6rpx; padding: 0 12rpx; font-size: 24rpx; margin-right: 12rpx; }
.tank-btn { background: #2A6DF7; color: #fff; border-color: #2A6DF7; }
.param-btn { background: #2A6DF7; color: #fff; border-color: #2A6DF7; }
.edit-btn { background: #FF9800; color: #fff; border-color: #FF9800; }
.switch-row { display: flex; flex-wrap: wrap; align-items: center; margin-top: 12rpx; padding-top: 10rpx; border-top: 1px dashed #eee; }
.switch-status { display: inline-block; margin: 0 4rpx 4rpx 0; padding: 2rpx 10rpx; border-radius: 16rpx; font-size: 20rpx; }
.switch-ctrl-btn { padding: 4rpx 16rpx; background: #2A6DF7; color: #fff; border-radius: 14rpx; font-size: 30rpx; margin-left: auto; }
.fee-row { display: flex; align-items: center; flex-wrap: wrap; }
.fee-expired { color: #e74c3c; font-weight: bold; }
.fee-warning { color: #f39c12; font-weight: bold; }
.fee-normal { color: #27ae60; }
.fee-amount { color: #999; margin-left: 6rpx; font-size: 22rpx; }
.pay-btn { margin-left: 16rpx; padding: 4rpx 20rpx; background: #e74c3c; color: #fff; border-radius: 20rpx; font-size: 22rpx; }
/* 控制弹窗 */
.switch-popup-mask { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999; }
.switch-popup-body { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; border-radius: 24rpx 24rpx 0 0; padding-bottom: env(safe-area-inset-bottom); z-index: 1000; }
.switch-popup-title { text-align: center; padding: 30rpx; font-size: 32rpx; font-weight: bold; border-bottom: 1px solid #f0f0f0; }
.switch-popup-item { padding: 28rpx 30rpx; font-size: 30rpx; text-align: center; border-bottom: 1px solid #f5f5f5; }
.switch-popup-item:active { background: #f5f5f5; }
.switch-popup-cancel { padding: 28rpx 30rpx; font-size: 30rpx; text-align: center; color: #999; border-top: 8rpx solid #f5f5f5; }
</style>
