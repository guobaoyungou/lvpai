<template>
<view>
    <block v-if="isload || !id">
        <form @submit="subform">
            <view class="form-box">
                <view class="form-item">
                    <view class="f1"><text style="color:red"> *</text>卡号</view>
                    <view class="f2">
                        <input type="text" class="scan-input" name="card_no" :value="card_no" :disabled="!!id" placeholder="请输入卡号" placeholder-style="color:#888">
                        <view v-if="!id" class="scan-btn" @click="scanCode" >
                            <image :src="pre_url+'/static/img/scan-icon2.png'"></image>
                        </view>
                    </view>
                </view>
            </view>

            <view class="form-box">
                <view class="form-item" style="flex-direction:column;align-items:flex-start;line-height:60rpx;">
                    <view class="f1" style="line-height:100rpx;"><text style="color:red"> *</text>卡类型</view>
                    <view class="f2" style="width:100%;">
                        <radio-group class="radio-group" name="card_type_hex">
                            <label style="margin-right:16rpx;margin-bottom:8rpx;"><radio value="01" :checked="card_type_hex == '01' || (!id && card_type_hex === '')"></radio> 01 - 卡消费（余额卡）</label>
                            <label style="margin-right:16rpx;margin-bottom:8rpx;"><radio value="02" :checked="card_type_hex == '02'"></radio>02 - 计次消费（次卡）</label>
							<label style="margin-right:16rpx;margin-bottom:8rpx;"><radio value="02" :checked="card_type_hex == '04'"></radio>04 - 计次消费（电子卡）</label>
                        </radio-group>
                    </view>
                </view>
            </view>

            <view class="form-box">
                <view class="form-item" style="flex-direction:column;align-items:flex-start;line-height:60rpx;">
                    <view class="f1" style="line-height:100rpx;"><text style="color:red"> *</text>消费模式</view>
                    <view class="f2" style="width:100%;">
                        <radio-group class="radio-group" name="consume_mode">
							<label><radio value="0" :checked="consume_mode == 0"></radio> 免费</label>
                            <label style="margin-right:20rpx;"><radio value="1" :checked="consume_mode == 1 || (!id && consume_mode === '')"></radio> 普通会员卡</label>
                            <label style="margin-right:20rpx;"><radio value="2" :checked="consume_mode == 2"></radio> 时效套餐</label>
                        </radio-group>
                    </view>
                </view>
            </view>

            <view class="form-box" v-if="templates.length > 0">
                <view class="form-item">
                    <view class="f1">卡模板</view>
                    <view class="f2">
                        <picker @change="onTemplateChange" :value="templateIndex" :range="templateNames">
                            <view class="picker-text">{{templateNames[templateIndex] || '请选择卡模板'}}</view>
                        </picker>
                    </view>
                </view>
                <input type="text" hidden="true" name="template_id" :value="template_id">
            </view>

            <view class="form-box">
                <view class="form-item">
                    <view class="f1">有效期</view>
                    <view class="f2">
                        <picker mode="date" :value="expire_date" @change="onExpireDateChange">
                            <view class="picker-text">{{expire_date || '请选择日期'}}</view>
                        </picker>
                        <input type="text" hidden="true" name="expire_date" :value="expire_date">
                    </view>
                </view>
            </view>

            <view class="form-box">
                <view class="form-item" style="flex-direction:column;align-items:flex-start;line-height:60rpx;">
                    <view class="f1" style="line-height:100rpx;"><text style="color:red"> *</text>状态</view>
                    <view class="f2" style="width:100%;">
                        <radio-group class="radio-group" name="status">
                            <label style="margin-right:20rpx;"><radio value="1" :checked="status == 1 || (!id && status === '')"></radio> 正常</label>
                            <label style="margin-right:20rpx;"><radio value="2" :checked="status == 2"></radio> 挂失</label>
                            <label><radio value="3" :checked="status == 3"></radio> 停用</label>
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
            card_no: '',
            card_type_hex: '',
            consume_mode: '',
            template_id: 0,
            templateIndex: 0,
            templateNames: [],
            templateIds: [],
            templates: [],
            expire_date: '',
            status: '',
            cftj: false
        };
    },

    onLoad: function(opt) {
        this.opt = app.getopts(opt);
        var id = this.opt.id || '';
        this.id = id;
        if (id) {
            uni.setNavigationBarTitle({ title: '编辑水卡' });
            this.getdata();
        } else {
            uni.setNavigationBarTitle({ title: '添加水卡' });
            this.loadTemplates();
            this.isload = true;
        }
    },

    methods: {
        loadTemplates: function() {
            var that = this;
            app.get('ApiAdminYuefengWater/cardEdit', {}, function(res) {
                if (res.status == 1 && res.templates) {
                    that.templates = res.templates;
                    var names = ['不选择'];
                    var ids = [0];
                    for (var i = 0; i < res.templates.length; i++) {
                        names.push(res.templates[i].template_name);
                        ids.push(res.templates[i].id);
                    }
                    that.templateNames = names;
                    that.templateIds = ids;
                }
            });
        },

        getdata: function() {
            var that = this;
            that.loading = true;
            app.get('ApiAdminYuefengWater/cardEdit', { id: that.id }, function(res) {
                that.loading = false;
                if (res.status == 1 && res.info && res.info.id) {
                    var info = res.info;
                    that.id = info.id;
                    that.card_no = info.card_no || '';
                    that.card_type_hex = info.card_type_hex || '01';
                    that.consume_mode = String(info.consume_mode || '1');
                    that.expire_date = info.expire_date || '';
                    that.status = String(info.status || '1');
                    // 模板列表
                    if (res.templates) {
                        that.templates = res.templates;
                        var names = ['不选择'];
                        var ids = [0];
                        var tidx = 0;
                        for (var i = 0; i < res.templates.length; i++) {
                            names.push(res.templates[i].template_name);
                            ids.push(res.templates[i].id);
                            if (res.templates[i].id == info.template_id) {
                                tidx = i + 1;
                            }
                        }
                        that.templateNames = names;
                        that.templateIds = ids;
                        that.templateIndex = tidx;
                        that.template_id = info.template_id || 0;
                    }
                } else {
                    app.error('水卡不存在');
                }
                that.loaded();
            });
        },

        onTemplateChange: function(e) {
            var idx = e.detail.value;
            this.templateIndex = idx;
            this.template_id = this.templateIds[idx];
        },

        onExpireDateChange: function(e) {
            this.expire_date = e.target.value;
        },

        scanCode: function() {
            var that = this;
            var platform = app.globalData.platform;
            if (platform == 'h5') {
                app.alert('请使用微信扫一扫功能扫码');
                return;
            }
            uni.scanCode({
                success: function(res) {
                    var code = res.result;
                    if (code.indexOf('-') !== -1) {
                        code = code.split('-')[1];
                    }
                    that.card_no = code;
                },
                fail: function() {
                    app.error('扫码失败');
                }
            });
        },

        subform: function(e) {
            var that = this;
            var formdata = e.detail.value;

            if (that.cftj) return;

            if (!formdata.card_no || formdata.card_no.trim() === '') {
                app.alert('请输入卡号');
                return;
            }
            if (!formdata.card_type_hex) {
                app.alert('请选择卡类型');
                return;
            }
            if (!formdata.consume_mode) {
                app.alert('请选择消费模式');
                return;
            }
            if (!formdata.status) {
                app.alert('请选择状态');
                return;
            }
			if(that.id){
				formdata.id = that.id;
			}

            // 携带模板ID
            formdata.template_id = that.template_id;

            that.cftj = true;
            that.loading = true;
            app.post('ApiAdminYuefengWater/cardSave', { info: formdata }, function(res) {
                that.loading = false;
                if (res.status == 0) {
                    that.cftj = false;
                    app.error(res.msg);
                } else {
                    app.success(res.msg);
                    setTimeout(function() {
                        app.goto('/adminExt/yuefengWater/cardList', 'redirect');
                    }, 1000);
                }
            });
        }
    }
};
</script>

<style>
radio { transform: scale(0.6); }
.form-box { padding: 2rpx 24rpx 0 24rpx; background: #fff; margin: 24rpx; border-radius: 10rpx; }
.form-item { line-height: 100rpx; display: flex; justify-content: space-between; border-bottom: 1px solid #eee; }
.form-item .f1 { color: #222; width: 180rpx; flex-shrink: 0; }

.form-item .f2 { display: flex; align-items: center; position: relative; }
.scan-input { padding-right: 88rpx; }
.form-box .form-item:last-child { border: none; }
.form-item input { width: 100%; border: none; color: #111; font-size: 28rpx; text-align: right; }
.form-item input[disabled] { color: #999; }
.savebtn { width: 90%; height: 96rpx; line-height: 96rpx; text-align: center; border-radius: 48rpx; color: #fff; font-weight: bold; margin: 0 5%; margin-top: 60rpx; border: none; }
.radio-group { display: flex; flex-wrap: wrap; }
.radio-group label { display: flex; align-items: center; font-size: 26rpx; color: #333; }
.picker-text { font-size: 28rpx; color: #111; text-align: right; }

.scan-btn{width:56rpx;height:56rpx;position:absolute;top:50%;right:16rpx;z-index:9;transform:translateY(-50%);display:flex;align-items:center;justify-content:center;border-radius:50%;}
.scan-btn image{width:40rpx;height:40rpx}
</style>
