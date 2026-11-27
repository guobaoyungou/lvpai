<template>
<view>
    <block v-if="isload">
        <form @submit="subform">
            <view class="form-box">
                <view class="form-item">
                    <view class="f1"><text style="color:red"> *</text>设备号</view>
                    <view class="f2">
                        <input class="scan-input" type="text" name="equipment_code" :value="equipment_code" :disabled="!!id" placeholder="请输入设备号" placeholder-style="color:#888">
						<view class="scanicon" hover-class="scanicon-hover" @tap="saoyisao" >
							<image :src="pre_url+'/static/img/scan-icon2.png'"></image>
						</view>
					</view>
                </view>
            </view>

            <view class="form-box">
                <view class="form-item">
                    <view class="f1">设备名称</view>
                    <view class="f2">
                        <input type="text" name="device_name" :value="device_name" placeholder="请输入设备名称" placeholder-style="color:#888">
                    </view>
                </view>
            </view>

            <view class="form-box" v-if="bid==0">
                <view class="form-item">
                    <view class="f1"><text style="color:red"> *</text>所属商家</view>
                    <view class="f2">
                        <picker mode="selector" :range="bidList" range-key="name" @change="onBidChange">
                            <view class="picker-text">{{selectBidName || '平台自营'}}</view>
                        </picker>
                        <input type="text" hidden="true" name="bid" :value="selectBid">
                    </view>
                </view>
            </view>

            <view class="form-box">
                <view class="form-item" style="flex-direction:column;align-items:flex-start;line-height:60rpx;">
                    <view class="f1" style="line-height:100rpx;"><text style="color:red"> *</text>设备类型</view>
                    <view class="f2" style="width:100%;">
                        <radio-group class="radio-group" name="device_type">
                            <label style="margin-right:20rpx;"><radio value="10" :checked="device_type == 10 || (!id && device_type === '')"></radio> 单路售水</label>
                            <label style="margin-right:20rpx;"><radio value="15" :checked="device_type == 15"></radio> 双路售水</label>
                            <label><radio value="11" :checked="device_type == 11"></radio> 液晶水控</label>
                        </radio-group>
                    </view>
                    <view class="f1" style="color:#999;font-size:22rpx;line-height:40rpx;width: 100%;">认真核实设备类型，否则可能影响设备使用</view>
                </view>
            </view>

            <view class="form-box">
                <view class="form-item">
                    <view class="f1">地址</view>
                    <view class="f2" @tap="locationSelect">
                        <input type="text" readonly :value="latitude && longitude ? latitude+','+longitude : ''" placeholder="点击选择坐标" placeholder-style="color:#888">
                    </view>
                </view>
            </view>

            <input type="text" hidden="true" style="position:fixed;left:-200%;" name="latitude" :value="latitude">
            <input type="text" hidden="true" style="position:fixed;left:-200%;" name="longitude" :value="longitude">

            <view class="form-box">
                <view class="form-item">
                    <view class="f1">详细地址</view>
                    <view class="f2">
                        <input type="text" name="address" :value="address" placeholder="请输入详细地址" placeholder-style="color:#888">
                    </view>
                </view>
            </view>

            <view class="form-box" v-if="bid==0">
                <view class="form-item">
                    <view class="f1">流量费到期</view>
                    <view class="f2">
                        <picker mode="date" :value="data_fee_expire" @change="onDataFeeExpireChange">
                            <view class="picker-text">{{data_fee_expire || '请选择日期'}}</view>
                        </picker>
                        <input type="text" hidden="true" name="data_fee_expire" :value="data_fee_expire">
                    </view>
                </view>
            </view>

            <view class="form-box">
                <view class="form-item">
                    <view class="f1">排序</view>
                    <view class="f2">
                        <input type="number" name="sort" :value="sort" placeholder="越大越靠前" placeholder-style="color:#888">
                    </view>
                </view>
            </view>

            <view class="form-box">
                <view class="form-item">
                    <view class="f1">1路金额选项</view>
                    <view class="f2">
                        <input type="text" name="amount_options" :value="amount_options" placeholder="逗号分隔，如：5,10,20,50" placeholder-style="color:#888">
                    </view>
                </view>
				 <view class="f1" style="color:#999;font-size:22rpx;line-height:40rpx;width: 100%;">用于前端用户打水页面展示可选金额，留空则使用系统设置的金额选项</view>
            </view>

            <view class="form-box">
                <view class="form-item">
                    <view class="f1">2路金额选项</view>
                    <view class="f2">
                        <input type="text" name="amount_options2" :value="amount_options2" placeholder="逗号分隔，如：5,10,20,50" placeholder-style="color:#888">
                    </view>
                </view>
				<view class="f1" style="color:#999;font-size:22rpx;line-height:40rpx;width: 100%;">用于前端用户打水页面展示可选金额，留空则使用系统设置的金额选项</view>
            </view>

            <view class="form-box">
                <view class="form-item" style="flex-direction:column;align-items:flex-start;line-height:60rpx;">
                    <view class="f1" style="line-height:100rpx;"><text style="color:red"> *</text>状态</view>
                    <view class="f2" style="width:100%;">
                        <radio-group class="radio-group" name="status">
                            <label style="margin-right:20rpx;"><radio value="1" :checked="status == 1 || (!id && status === '')"></radio> 正常</label>
                            <label><radio value="0" :checked="status == 0"></radio> 停用</label>
							<label><radio value="2" :checked="status == 2"></radio> 异常</label>
                        </radio-group>
                    </view>
                </view>
            </view>

            <button class="savebtn" :style="'background:linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'" form-type="submit">提交</button>
            <view style="height:50rpx"></view>
        </form>
    </block>
    <loading v-if="loading"></loading>
</view>
</template>

<script>
var app = getApp();

export default {
    data() {
        return {
            isload: false,
            loading: false,
            pre_url: app.globalData.pre_url,
            id: '',
            equipment_code: '',
            device_name: '',
            device_type: '',
            address: '',
            latitude: '',
            longitude: '',
            data_fee_expire: '',
            sort: 0,
            amount_options: '',
            amount_options2: '',
            status: '',
            cftj: false,
			bid:0,
			// 所属商家选择（平台管理员）
			bidList: [],
			selectBid: 0,
			selectBidName: '平台自营'
        };
    },

    onLoad: function(opt) {
        this.opt = app.getopts(opt);
        var id = this.opt.id || '';
        this.id = id;
        if (id) {
            uni.setNavigationBarTitle({ title: '编辑设备' });
        } else {
            uni.setNavigationBarTitle({ title: '添加设备' });
        }
		this.getdata();
    },

    methods: {
        getdata: function() {
            var that = this;
            that.loading = true;
            app.get('ApiAdminYuefengWater/deviceEdit', { id: that.id }, function(res) {
                that.loading = false;
                if (res.status == 1) {
                    var info = res.info;
                    that.id = info.id;
                    that.equipment_code = info.equipment_code || '';
                    that.device_name = info.device_name || '';
                    that.device_type = String(info.device_type || '10');
                    that.address = info.address || '';
                    that.latitude = info.latitude || '';
                    that.longitude = info.longitude || '';
                    that.data_fee_expire = info.data_fee_expire || '';
                    that.sort = info.sort || 0;
                    that.amount_options = info.amount_options || '';
                    that.amount_options2 = info.amount_options2 || '';
                    that.status = String(info.status || '1');
					that.bid = res.bid || 0;
					// 商家列表 + 编辑时回显当前归属商家
					if (res.bid_list) that.bidList = res.bid_list;
					if (info.bid !== undefined && info.bid !== '' && info.bid != 0) {
						that.selectBid = info.bid;
						for (var i = 0; i < that.bidList.length; i++) {
							if (that.bidList[i].id == info.bid) {
								that.selectBidName = that.bidList[i].name;
								break;
							}
						}
					}
					that.loaded();
                } else {
                    app.error('设备不存在');
                }
            });
        },

        subform: function(e) {
            var that = this;
            var formdata = e.detail.value;

            if (that.cftj) return;

            if (!formdata.equipment_code || formdata.equipment_code.trim() === '') {
                app.alert('请输入设备号');
                return;
            }
            if (!formdata.device_type) {
                app.alert('请选择设备类型');
                return;
            }
            if (!formdata.status) {
                app.alert('请选择状态');
                return;
            }
			if(that.id){
				formdata.id = that.id;
			}

            that.cftj = true;
            that.loading = true;
            app.post('ApiAdminYuefengWater/deviceSave', { info: formdata }, function(res) {
                that.loading = false;
                if (res.status == 0) {
                    that.cftj = false;
                    app.error(res.msg);
                } else {
                    app.success(res.msg);
                    setTimeout(function() {
                        app.goto('/adminExt/yuefengWater/deviceList', 'redirect');
                    }, 1000);
                }
            });
        },

        onDataFeeExpireChange: function(e) {
            this.data_fee_expire = e.target.value;
        },

		onBidChange: function(e) {
			var idx = e.detail.value;
			var item = this.bidList[idx];
			this.selectBid = item ? item.id : 0;
			this.selectBidName = item ? item.name : '平台自营';
		},

        locationSelect: function() {
            var that = this;
            uni.chooseLocation({
                success: function(res) {
                    that.address = res.name || res.address || '';
                    that.latitude = res.latitude;
                    that.longitude = res.longitude;
                }
            });
        },
		saoyisao: function (d) {
			var that = this;
			if(app.globalData.platform == 'h5'){
				app.alert('请使用微信扫一扫功能扫码');return;
			}else if(app.globalData.platform == 'mp'){
				// #ifdef H5
				var jweixin = require('jweixin-module');
				jweixin.ready(function () {   //需在用户可能点击分享按钮前就先调用
					jweixin.scanQRCode({
						needResult: 1, // 默认为0，扫描结果由微信处理，1则直接返回扫描结果，
						scanType: ["qrCode","barCode"], // 可以指定扫二维码还是一维码，默认二者都有
						success: function (res) {
							var content = res.resultStr; // 当needResult 为 1 时，扫码返回的结果
							if(content.indexOf('?') === -1){
								var dhcode = content;
							}else{
								var contentArr = content.split('=');
								var dhcode = contentArr.pop();
							}
							
							if(dhcode.indexOf(',') !== -1){
								var contentArr = dhcode.split(',');
								dhcode = contentArr.pop();
							}
							that.equipment_code = dhcode;
							// that.bindCode();
						}
					});
				});
				// #endif
			}else{
				// #ifndef H5
				uni.scanCode({
					success: function (res) {
						console.log(res);
						var content = res.result;
						if(content.indexOf('?') === -1){
							var dhcode = content;
						}else{
							var contentArr = content.split('=');
							var dhcode = contentArr.pop();
						}
						if(dhcode.indexOf(',') !== -1){
							var contentArr = dhcode.split(',');
							dhcode = contentArr.pop();
						}
						console.log(dhcode);
						that.equipment_code = dhcode;
						// that.bindCode();
						//app.goto('prodh?dhcode='+params);
					}
				});
				// #endif
			}
		}
    }
};
</script>

<style>
radio { transform: scale(0.6); }
.form-box { padding: 2rpx 24rpx 0 24rpx; background: #fff; margin: 24rpx; border-radius: 10rpx; }
.form-item { line-height: 100rpx; display: flex; justify-content: space-between; border-bottom: 1px solid #eee; }
.form-item .f1 { color: #222; width: 200rpx; flex-shrink: 0; }
.form-item .f2 { display: flex; align-items: center; position: relative; }
.scan-input { padding-right: 88rpx; }
.form-box .form-item:last-child { border: none; }
.form-item input { width: 100%; border: none; color: #111; font-size: 28rpx; text-align: right; }
.form-item input[disabled] { color: #999; }
.savebtn { width: 90%; height: 96rpx; line-height: 96rpx; text-align: center; border-radius: 48rpx; color: #fff; font-weight: bold; margin: 0 5%; margin-top: 60rpx; border: none; }
.radio-group { display: flex; flex-wrap: wrap; }
.radio-group label { display: flex; align-items: center; font-size: 26rpx; color: #333; }
.picker-text { font-size: 28rpx; color: #111; text-align: right; }

.scanicon{width:56rpx;height:56rpx;position:absolute;top:50%;right:16rpx;z-index:9;transform:translateY(-50%);display:flex;align-items:center;justify-content:center;border-radius:50%;}
.scanicon image{width:40rpx;height:40rpx}
</style>
