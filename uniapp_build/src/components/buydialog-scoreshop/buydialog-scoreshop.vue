<template>
    <view v-if="dialogOpen" class="buydialog-scoreshop">
        <view class="buydialog-mask" @tap="closeDialog"></view>
        <view class="buydialog" :class="menuindex>-1?'tabbarbot':'notabbarbot'">
            <view class="close" @tap="closeDialog">
                <image :src="pre_url+'/static/img/close.png'" class="image" />
            </view>
            <view class="title flex">
                <image :src="nowguige.pic || product.pic" class="img" @tap="previewImage"
                    :data-url="nowguige.pic || product.pic" />
                <view class="flex1">
                    <view class="price" :style="{color:t('color1')}">
                        {{nowguige.score_price}}{{t('积分')}}<text
                            v-if="nowguige.money_price*1>0">+{{nowguige.money_price}}元</text>
                        <text v-if="nowguige.market_price > 0" class="t2">￥{{nowguige.market_price}}</text>
                    </view>
                    <view class="stock" v-if="!shopset || shopset.hide_stock!=1">库存：{{nowguige.stock}}</view>
                    <view class="choosename" v-if="product.guigeset==1">已选规格: {{nowguige.name}}</view>
                </view>
            </view>
            <view style="max-height:50vh;overflow:scroll" v-if="product.guigeset==1">
                <view v-for="(item, index) in guigedata" :key="index" class="guigelist flex-col">
                    <view class="name">{{item.title}}</view>
                    <view class="item flex flex-y-center">
                        <block v-for="(item2, index2) in item.items" :key="index2">
                            <view :data-itemk="item.k" :data-idx="item2.k"
                                :class="'item2 ' + (ggselected[item.k]==item2.k ? 'on':'') + (canSelectSpec(item.k, item2.k) ? '' : ' disabled')" :style="canSelectSpec(item.k, item2.k) ? '' : 'color:#ccc;background:#f5f5f5'" @tap="ggchange">
                                {{item2.title}}<text v-if="!canSelectSpec(item.k, item2.k)" class="stockout-badge">缺货</text>
                            </view>
                        </block>
                    </view>
                </view>
            </view>
            <view class="buynum flex flex-y-center">
                <view class="flex1">购买数量：</view>
                <view class="addnum">
                    <view class="minus" @tap="gwcminus">
                        <image class="img" :src="pre_url+'/static/img/cart-minus.png'" />
                    </view>
                    <input class="input" type="number" :value="gwcnum" @input="gwcinput"></input>
                    <view class="plus" @tap="gwcplus">
                        <image class="img" :src="pre_url+'/static/img/cart-plus.png'" />
                    </view>
                </view>
            </view>
            <view class="op">
                <block v-if="nowguige.stock <= 0">
                    <button class="nostock">库存不足</button>
                </block>
                <block v-else>
                    <button class="tobuy" :style="{backgroundColor:t('color1')}" @tap="tobuy">立即购买</button>
                </block>
            </view>
        </view>
    </view>
</template>

<script>
    const app = getApp()
    export default {
        props: {
            proid: 0,
			menuindex:{default:-1},
        },
        data() {
            return {
                pre_url: app.globalData.pre_url,
                dialogOpen: false,
                product: {},
                guigelist: [],
                guigedata: {},
                ks: '',
                nowguige: {},
                shopset: {},
                gwcnum: 1,
                scoreshop_everytime_buymin: 0
            }
        },
        mounted() {
            this.getDetail();
        },
        methods: {
            getDetail() {
                app.showLoading('加载中');
                app.post('ApiScoreshop/product', {
                    id: this.proid
                }, (res) => {
                    app.showLoading(false)
                    if (res.status == 0) {
                        return app.alert(res.msg);
                    }
                    this.product = res.product;

                    this.guigelist = res.guigelist;
                    this.guigedata = res.guigedata;
                    var ggselected = [];
                    for (var i = 0; i < (res.guigedata).length; i++) {
                        ggselected.push(0);
                    }
                    this.ks = ggselected.join(',');
                    this.nowguige = this.guigelist[this.ks];
                    this.ggselected = ggselected;
                    if (this.nowguige && Number(this.nowguige.stock) <= 0) {
                        var validKs = null;
                        for (var key in this.guigelist) {
                            if (this.guigelist.hasOwnProperty(key) && Number(this.guigelist[key].stock) > 0) {
                                validKs = key;
                                break;
                            }
                        }
                        if (validKs) {
                            this.ks = validKs;
                            this.ggselected = validKs.split(',').map(function(v) { return parseInt(v); });
                            this.nowguige = this.guigelist[validKs];
                        }
                    }

                    this.shopset = res.shopset;
                    this.scoreshop_everytime_buymin = res.scoreshop_everytime_buymin;
                    if (this.scoreshop_everytime_buymin && this.product.everytime_buymin > 0) {
                        this.gwcnum = this.product.everytime_buymin;
                    }
                    
                    this.dialogOpen = true;
                });
            },
            ggchange: function(e) {
                var idx = e.currentTarget.dataset.idx;
                var itemk = e.currentTarget.dataset.itemk;
                if (!this.canSelectSpec(itemk, idx)) return;
                var ggselected = this.ggselected;
                ggselected[itemk] = idx;
                var ks = ggselected.join(',');
                if (!this.guigelist[ks] || Number(this.guigelist[ks].stock) <= 0) {
                    for (var key in this.guigelist) {
                        if (this.guigelist.hasOwnProperty(key) && Number(this.guigelist[key].stock) > 0) {
                            var parts = key.split(',');
                            var match = true;
                            for (var i = 0; i < itemk; i++) {
                                if (parts[i] != ggselected[i]) { match = false; break; }
                            }
                            if (match && parts[itemk] == idx) {
                                ks = key;
                                ggselected = parts.map(function(v) { return parseInt(v); });
                                break;
                            }
                        }
                    }
                }
                this.ggselected = ggselected;
                this.ks = ks;
                this.nowguige = this.guigelist[this.ks];
            },
            canSelectSpec: function(itemk, idx) {
                var ggselected = this.ggselected;
                var guigelist = this.guigelist;
                if (!guigelist || !ggselected) return true;
                for (var key in guigelist) {
                    if (guigelist.hasOwnProperty(key) && Number(guigelist[key].stock) > 0) {
                        var parts = key.split(',');
                        var match = true;
                        for (var i = 0; i < itemk; i++) {
                            if (parts[i] != ggselected[i]) { match = false; break; }
                        }
                        if (match && parts[itemk] == idx) {
                            return true;
                        }
                    }
                }
                return false;
            },
            //加
            gwcplus: function(e) {
                var gwcnum = this.gwcnum + 1;
                var ks = this.ks;
                if (gwcnum > this.guigelist[ks].stock) {
                    return app.error('库存不足');
                }
                this.gwcnum = this.gwcnum + 1;
            },
            //减
            gwcminus: function(e) {
                var gwcnum = this.gwcnum - 1;

                //不能小于起兑数量
                if (this.scoreshop_everytime_buymin && this.product.everytime_buymin > 0 && gwcnum < this.product
                    .everytime_buymin) {
                    return app.error('购买数量不能小于起兑数量');
                }

                if (gwcnum <= 0) {
                    return;
                }
                this.gwcnum = this.gwcnum - 1;
            },
            //输入
            gwcinput: function(e) {
                var ks = this.ks;
                var gwcnum = parseInt(e.detail.value);
                if (gwcnum < 1) gwcnum = 1;

                //不能小于起兑数量
                if (this.scoreshop_everytime_buymin && this.product.everytime_buymin > 0 && gwcnum < this.product
                    .everytime_buymin) {
                    gwcnum = this.product.everytime_buymin;
                }

                if (gwcnum > this.guigelist[ks].stock) {
                    gwcnum = this.guigelist[ks].stock > 0 ? this.guigelist[ks].stock : 1;
                }
                this.gwcnum = gwcnum;
            },
            tobuy: function() {
                var ks = this.ks;
                var num = this.gwcnum;
                var proid = this.product.id;
                var ggid = this.guigelist[ks].id;
                var proid = this.product.id;
                var num = this.gwcnum;
                if (num < 1) num = 1;

                //不能小于起兑数量
                if (this.scoreshop_everytime_buymin && this.product.everytime_buymin > 0 && num < this.product
                    .everytime_buymin) {
                    return app.error('购买数量不能小于起兑数量');
                }

                var prodata = proid + ',' + num + ',' + (ggid == undefined ? '' : ggid);
                app.goto('/activity/scoreshop/buy?prodata=' + prodata);
            },
            closeDialog() {
                this.$emit('close')
            }
        }
    }
</script>

<style>
    .buydialog-scoreshop .buydialog-mask {
        position: fixed;
        top: 0px;
        left: 0px;
        width: 100%;
        background: rgba(0, 0, 0, 0.5);
        bottom: 0px;
        z-index: 10
    }

    .buydialog-scoreshop .buydialog {
        position: fixed;
        width: 100%;
        left: 0px;
        bottom: 0px;
        background: #fff;
        z-index: 11;
        border-radius: 20rpx 20rpx 0px 0px
    }

    .buydialog-scoreshop .buydialog .close {
        position: absolute;
        top: 0;
        right: 0;
        padding: 20rpx;
        z-index: 12
    }

    .buydialog-scoreshop .buydialog .close .image {
        width: 30rpx;
        height: 30rpx;
    }

    .buydialog-scoreshop .buydialog .title {
        width: 94%;
        position: relative;
        margin: 0 3%;
        padding: 20rpx 0px;
        border-bottom: 0;
        height: 190rpx;
    }

    .buydialog-scoreshop .buydialog .title .img {
        width: 160rpx;
        height: 160rpx;
        position: absolute;
        top: 20rpx;
        border-radius: 10rpx;
        border: 0 #e5e5e5 solid;
        background-color: #fff
    }

    .buydialog-scoreshop .buydialog .title .price {
        padding-left: 180rpx;
        width: 100%;
        font-size: 36rpx;
        height: 70rpx;
        color: #FC4343;
        overflow: hidden;
    }

    .buydialog-scoreshop .buydialog .title .price .t1 {
        font-size: 26rpx
    }

    .buydialog-scoreshop .buydialog .title .price .t2 {
        font-size: 26rpx;
        text-decoration: line-through;
        color: #aaa;
        margin-left: 10rpx
    }

    .buydialog-scoreshop .buydialog .title .choosename {
        padding-left: 180rpx;
        width: 100%;
        font-size: 24rpx;
        height: 42rpx;
        line-height: 42rpx;
        color: #888888
    }

    .buydialog-scoreshop .buydialog .title .stock {
        padding-left: 180rpx;
        width: 100%;
        font-size: 24rpx;
        height: 42rpx;
        line-height: 42rpx;
        color: #888888
    }

    .buydialog-scoreshop .buydialog .guigelist {
        width: 94%;
        position: relative;
        margin: 0 3%;
        padding: 0px 0px 10px 0px;
        border-bottom: 0;
    }

    .buydialog-scoreshop .buydialog .guigelist .name {
        height: 70rpx;
        line-height: 70rpx;
    }

    .buydialog-scoreshop .buydialog .guigelist .item {
        font-size: 30rpx;
        color: #333;
        flex-wrap: wrap
    }

    .buydialog-scoreshop .buydialog .guigelist .item2 {
        height: 60rpx;
        line-height: 60rpx;
        margin-bottom: 4px;
        border: 0;
        border-radius: 4rpx;
        padding: 0 40rpx;
        color: #666666;
        margin-right: 10rpx;
        font-size: 26rpx;
        background: #F4F4F4
    }

    .buydialog-scoreshop .buydialog .guigelist .on {
        color: #FC4343;
        background: rgba(252, 67, 67, 0.1);
        font-weight: bold
    }

    .buydialog-scoreshop .buydialog .buynum {
        width: 94%;
        position: relative;
        margin: 0 3%;
        padding: 10px 0px 10px 0px;
    }

    .buydialog-scoreshop .buydialog .addnum {
        font-size: 30rpx;
        color: #666;
        width: auto;
        display: flex;
        align-items: center
    }

    .buydialog-scoreshop .buydialog .addnum .plus {
        width: 65rpx;
        height: 48rpx;
        background: #F6F8F7;
        display: flex;
        align-items: center;
        justify-content: center
    }

    .buydialog-scoreshop .buydialog .addnum .minus {
        width: 65rpx;
        height: 48rpx;
        background: #F6F8F7;
        display: flex;
        align-items: center;
        justify-content: center
    }

    .buydialog-scoreshop .buydialog .addnum .img {
        width: 24rpx;
        height: 24rpx
    }

    .buydialog-scoreshop .buydialog .addnum .input {
        flex: 1;
        width: 50rpx;
        border: 0;
        text-align: center;
        color: #2B2B2B;
        font-size: 28rpx;
        margin: 0 15rpx;
    }

    .buydialog-scoreshop .buydialog .op {
        width: 90%;
        margin: 20rpx 5%;
        border-radius: 36rpx;
        overflow: hidden;
        display: flex;
        margin-top: 100rpx;
    }

    .buydialog-scoreshop .buydialog .addcart {
        flex: 1;
        height: 72rpx;
        line-height: 72rpx;
        color: #fff;
        border-radius: 0px;
        border: none;
        font-size: 28rpx;
        font-weight: bold
    }

    .buydialog-scoreshop .buydialog .tobuy {
        flex: 1;
        height: 72rpx;
        line-height: 72rpx;
        color: #fff;
        border-radius: 0px;
        border: none;
        font-size: 28rpx;
        font-weight: bold
    }

    .buydialog-scoreshop .buydialog .nostock {
        flex: 1;
        height: 72rpx;
        line-height: 72rpx;
        background: #aaa;
        color: #fff;
        border-radius: 0px;
        border: none;
    }
    .buydialog-scoreshop .buydialog .guigelist .item2.disabled {
        color: #ccc;
        background: #f5f5f5;
        position: relative;

    }
    .stockout-badge {
        position: absolute;
        top: -10rpx;
        right: 0;
        font-size: 24rpx;
        line-height: 1;
        color: #ccc;
        background: #f5f5f5;
        padding: 2rpx 6rpx;
        transform: scale(0.8);
        transform-origin: right top;
    }
</style>