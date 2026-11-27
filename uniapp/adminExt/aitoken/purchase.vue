<template>
<view class="container">
    <block v-if="isload">
        <view class="mymoney" :style="{background:t('color1')}">
            <view class="f1">{{t('token')}}余额</view>
            <view class="f2">{{ balance }}</view>
            <view class="f3" @tap="goto" data-url="/adminExt/aitoken/tokenlog"><text>消费记录</text><text class="iconfont iconjiantou" style="font-size:20rpx"></text></view>
        </view>

        <view class="content2">
            <view class="item2"><view class="f1">购买{{t('token')}}流量包</view></view>
            <view v-if="packages.length==0" class="empty">暂无可用套餐</view>
            <view class="giveset" v-if="packages.length>0">
                <view v-for="(p, idx) in packages" :key="idx" class="item" :class="selectedIdx==idx?'active':''" :style="selectedIdx==idx?'background:'+t('color1'):''" @tap="selectPackage(idx)">
                    <text class="t1">{{ p.name }}</text>
                    <text class="t2">{{ p.tokens }} {{t('token')}}</text>
                    <text class="t2">¥{{ parseFloat(p.price).toFixed(2) }}</text>
                    <!-- <text class="t2" v-if="p.description">{{ p.description }}</text> -->
                </view>
            </view>
			<view class="item2" v-if="!isNull(selectPack) && !isNull(selectPack.description)">
				<view class="f2">{{selectPack.description}}</view>
			</view>
        </view>

		<block v-if="packages.length>0">
			<view class="op">
				<view class="btn" @tap="buyByPay" :style="{background:t('color1')}">在线支付</view>
			</view>
			<view class="op">
				<view class="btn" @tap="buyByBalance" :style="{background:t('color2')}">商户余额兑换</view>
			</view>
		</block>
    </block>
    <loading v-if="loading"></loading>
    <dp-tabbar :opt="opt"></dp-tabbar>
    <popmsg ref="popmsg"></popmsg>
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
            balance: 0,
            packages: [],
            selectedIdx: -1,
			selectPack:{}
        };
    },
    onLoad: function(opt) {
        this.opt = app.getopts(opt);
        this.getdata();
    },
    onPullDownRefresh: function() {
        this.getdata();
    },
    methods: {
        getdata: function() {
            var that = this;
            app.loading = true;
            that.isload = false;
            app.get('ApiAdminAiToken/packages', {}, function(res) {
                app.loading = false;
                if (res.status == 1 && res.data) {
                    that.packages = res.data;
					that.balance = res.ai_tokens || 0;
                } else {
                    that.packages = [];
					that.balance = 0;
                }
                that.loaded();
            });
        },
        selectPackage: function(idx) {
            this.selectedIdx = idx;
			var p = this.packages[idx];
			this. selectPack = p;
        },
        buyByBalance: function() {
            var that = this;
            var p = that.packages[that.selectedIdx];
            if (!p) {
                app.error('请选择一个套餐');
                return;
            }
			app.confirm('确定要使用商户余额兑换吗？将直接扣除商户余额',function(){
				that.loading = true;
				app.post('ApiAdminAiToken/buy', {package_id: p.id}, function(res) {
				    that.loading = false;
				    if (res.status == 1) {
				        app.success(res.msg || '购买成功');
				        that.getdata();
				    } else {
				        app.error(res.msg || '购买失败');
				    }
				});
			})
        },
        buyByPay: function() {
            var that = this;
            var p = that.packages[that.selectedIdx];
            if (!p) {
                app.error('请选择一个套餐');
                return;
            }
			app.confirm('在线支付将使用当前登录会员创建支付订单',function(){
				that.loading = true;
				app.post('ApiAdminAiToken/createOrder', {package_id: p.id}, function(res) {
					that.loading = false;
					if (res.status == 1 && res.data && res.data.payorderid) {
						app.goto('/pagesM/pay/pay?id=' + res.data.payorderid);
					} else {
						app.error(res.msg || '下单失败');
					}
				});
			})
        }
    }
};
</script>

<style>
.container{display:flex;flex-direction:column}
.mymoney{width:94%;margin:20rpx 3%;border-radius:10rpx 56rpx 10rpx 10rpx;position:relative;display:flex;flex-direction:column;padding:70rpx 0}
.mymoney .f1{margin:0 0 0 60rpx;color:rgba(255,255,255,0.8);font-size:24rpx;}
.mymoney .f2{margin:20rpx 0 0 60rpx;color:#fff;font-size:64rpx;font-weight:bold}
.mymoney .f3{height:56rpx;padding:0 10rpx 0 20rpx;border-radius:28rpx 0px 0px 28rpx;background:rgba(255,255,255,0.2);font-size:20rpx;font-weight:bold;color:#fff;display:flex;align-items:center;position:absolute;top:94rpx;right:0}

.content2{width:94%;margin:10rpx 3%;border-radius:10rpx;display:flex;flex-direction:column;background:#fff}
.content2 .item2{display:flex;width:100%;padding:0 30rpx}
.content2 .item2 .f1{height:120rpx;line-height:120rpx;color:#999;font-size:28rpx}
.content2 .item2 .f2{height:120rpx;color:#999;font-size:22rpx}

.giveset{width:100%;padding:20rpx 0;display:flex;flex-wrap:wrap;justify-content:center}
.giveset .item{margin:10rpx;padding:15rpx 0;width:210rpx;min-height:120rpx;background:#FDF6F6;border-radius:10rpx;display:flex;flex-direction:column;align-items:center;justify-content:center}
.giveset .item .t1{color:#545454;font-size:28rpx;margin-bottom:4rpx}
.giveset .item .t2{color:#8C8C8C;font-size:20rpx;margin-top:4rpx;padding-left: 20rpx;padding-right: 20rpx;}
.giveset .item.active .t1{color:#fff;font-size:28rpx}
.giveset .item.active .t2{color:#fff;font-size:20rpx;}

.op{width:96%;margin:20rpx 2%;display:flex;align-items:center;margin-top:40rpx}
.op .btn{flex:1;height:100rpx;line-height:100rpx;width:90%;margin:0 10rpx;border-radius:10rpx;color:#fff;font-size:28rpx;font-weight:bold;display:flex;align-items:center;justify-content:center}

.empty{text-align:center;padding:40rpx 0;color:#999;}
</style>
