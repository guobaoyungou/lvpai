<template>
    <view v-if="dialogOpen" class="buydialog-collage">
        <view class="buydialog-mask">
            <view class="buydialog" :class="menuindex>-1?'tabbarbot':'notabbarbot'">
                <view class="close" @tap="closeDialog">
                    <image :src="pre_url+'/static/img/close.png'" class="image"></image>
                </view>
                <view class="title">
                    <image :src="guigelist[ks].pic?guigelist[ks].pic:product.pic" class="img" @tap="previewImage"
                        :data-url="guigelist[ks].pic?guigelist[ks].pic:product.pic"></image>
                    <view class="price"><text class="t1">￥</text>{{guigelist[ks].sell_price}} <text
                            v-if="guigelist[ks].market_price > guigelist[ks].sell_price"
                            class="t2">￥{{guigelist[ks].market_price}}</text></view>
                    <view class="choosename">已选规格: {{guigelist[ks].name}}</view>
                    <view class="stock">剩余{{guigelist[ks].stock}}件</view>
                </view>

                <view v-for="(item, index) in guigedata" :key="index" class="guigelist flex-col">
                    <view class="name">{{item.title}}</view>
                    <view class="item flex flex-y-center">
                        <block v-for="(item2, index2) in item.items" :key="index2">
                            <view :data-itemk="item.k" :data-idx="item2.k"
                                :class="'item2 ' + (ggselected[item.k]==item2.k ? 'on':'') + (canSelectSpec(item.k, item2.k) ? '' : ' disabled')" :style="canSelectSpec(item.k, item2.k) ? '#333' : ''" @tap="ggchange">
                                {{item2.title}}<text v-if="!canSelectSpec(item.k, item2.k)" class="stockout-badge">缺货</text>
                            </view>
                        </block>
                    </view>
                </view>
                <view class="buynum flex flex-y-center" v-if="!product.collage_type">
                    <view class="flex1">购买数量：</view>
                    <view class="addnum">
                        <view class="minus">
                            <image class="img" :src="pre_url+'/static/img/cart-minus.png'" @tap="gwcminus" />
                        </view>
                        <input class="input" type="number" :value="gwcnum" @input="gwcinput"></input>
                        <view class="plus">
                            <image class="img" :src="pre_url+'/static/img/cart-plus.png'" @tap="gwcplus" />
                        </view>
                    </view>
                </view>
                <view class="op">
                    <button class="tobuy" :style="{background:t('color1')}" @tap="tobuy" data-type="2">立即拼团</button>
                </view>
            </view>
        </view>
        <loading v-if="loading"></loading>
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
                guigelist: [],
                ks: '',
                gwcnum: 1,
                product: {},
                guigedata: [],
                ggselected: {},
                loading: false
            }
        },
        mounted() {
            this.getDetail();
        },
        methods: {
            getDetail() {
                this.loading = true;
                app.get('ApiLuckyCollage/product', {
                    id: this.proid
                }, (res) => {
                    this.loading = false;
                    if (res.status == 0) {
                        return app.alert(res.msg);
                    }
                    this.guigelist = res.guigelist;
                    this.ks = res.ks;
                    this.product = res.product;
                    this.guigedata = res.guigedata;
                    this.ggselected = res.ggselected;
                    //如果默认选中的规格库存为0，则选择第一个有库存的规格
                    this.initGuigeDefault();

                    this.dialogOpen = true;
                });
            },
            //选择规格

			//初始化默认规格（跳过库存为0的）
			initGuigeDefault: function() {
				var ks = this.ks;
				var guigelist = this.guigelist;
				if (!guigelist[ks] || Number(guigelist[ks].stock) <= 0) {
					for (var key in guigelist) {
						if (guigelist.hasOwnProperty(key) && Number(guigelist[key].stock) > 0) {
							this.ks = key;
							this.ggselected = key.split(',').map(function(v) { return parseInt(v); });
							break;
						}
					}
				}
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
            tobuy: function(e) {
                var proid = this.product.id;
                var ggid = this.guigelist[this.ks].id;
                var num = this.gwcnum;
                app.goto('/activity/luckycollage/buy?proid=' + proid + '&ggid=' + ggid + '&num=' + num +
                    '&buytype=2');
            },
            //加
            gwcplus: function(e) {
                var gwcnum = this.gwcnum + 1;
                var ggselected = this.ks;
                if (gwcnum > this.guigelist[ggselected].stock) {
                    app.error('库存不足');
                    return;
                }
                this.gwcnum = this.gwcnum + 1
            },
            //减
            gwcminus: function(e) {
                var gwcnum = this.gwcnum - 1;
                var ggselected = this.ks;
                if (gwcnum <= 0) {
                    return;
                }
                this.gwcnum = this.gwcnum - 1
            },
            //输入
            gwcinput: function(e) {
                var ggselected = this.ks;
                var gwcnum = parseInt(e.detail.value);
                if (gwcnum < 1) return 1;

                if (gwcnum > this.guigelist[ggselected].stock) {
                    return this.guigelist[ggselected].stock;
                }
                this.gwcnum = gwcnum;
            },
            closeDialog() {
                this.$emit('close');
            }
        }
    }
</script>

<style>
    .buydialog-collage .buydialog-mask {
        position: fixed;
        top: 0px;
        left: 0px;
        width: 100%;
        background: rgba(0, 0, 0, 0.5);
        bottom: 0px;
        z-index: 10
    }

    .buydialog-collage .buydialog {
        position: fixed;
        width: 100%;
        left: 0px;
        bottom: 0px;
        background: #fff;
        z-index: 11;
        border-radius: 20rpx 20rpx 0px 0px
    }

    .buydialog-collage .buydialog .close {
        position: absolute;
        top: 0;
        right: 0;
        padding: 20rpx;
        z-index: 12
    }

    .buydialog-collage .buydialog .close .image {
        width: 30rpx;
        height: 30rpx;
    }

    .buydialog-collage .buydialog .title {
        width: 94%;
        position: relative;
        margin: 0 3%;
        padding: 20rpx 0px;
        border-bottom: 0;
        height: 190rpx;
    }

    .buydialog-collage .buydialog .title .img {
        width: 160rpx;
        height: 160rpx;
        position: absolute;
        top: 20rpx;
        border-radius: 10rpx;
        border: 0 #e5e5e5 solid;
        background-color: #fff
    }

    .buydialog-collage .buydialog .title .price {
        padding-left: 180rpx;
        width: 100%;
        font-size: 36rpx;
        height: 70rpx;
        color: #FC4343;
        overflow: hidden;
    }

    .buydialog-collage .buydialog .title .price .t1 {
        font-size: 26rpx
    }

    .buydialog-collage .buydialog .title .price .t2 {
        font-size: 26rpx;
        text-decoration: line-through;
        color: #aaa
    }

    .buydialog-collage .buydialog .title .choosename {
        padding-left: 180rpx;
        width: 100%;
        font-size: 24rpx;
        height: 42rpx;
        line-height: 42rpx;
        color: #888888
    }

    .buydialog-collage .buydialog .title .stock {
        padding-left: 180rpx;
        width: 100%;
        font-size: 24rpx;
        height: 42rpx;
        line-height: 42rpx;
        color: #888888
    }

    .buydialog-collage .buydialog .guigelist {
        width: 94%;
        position: relative;
        margin: 0 3%;
        padding: 0px 0px 10px 0px;
        border-bottom: 0;
    }

    .buydialog-collage .buydialog .guigelist .name {
        height: 70rpx;
        line-height: 70rpx;
    }

    .buydialog-collage .buydialog .guigelist .item {
        font-size: 30rpx;
        color: #333;
        flex-wrap: wrap
    }

    .buydialog-collage .buydialog .guigelist .item2 {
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

    .buydialog-collage .buydialog .guigelist .on {
        color: #FC4343;
        background: rgba(252, 67, 67, 0.1);
        font-weight: bold
    }

    .buydialog-collage .buydialog .buynum {
        width: 94%;
        position: relative;
        margin: 0 3%;
        padding: 10px 0px 10px 0px;
    }

    .buydialog-collage .buydialog .addnum {
        font-size: 30rpx;
        color: #666;
        width: auto;
        display: flex;
        align-items: center
    }

    .buydialog-collage .buydialog .addnum .plus {
        width: 76rpx;
        height: 66rpx;
        background: #F6F8F7;
        display: flex;
        align-items: center;
        justify-content: center
    }

    .buydialog-collage .buydialog .addnum .minus {
        width: 76rpx;
        height: 66rpx;
        background: #F6F8F7;
        display: flex;
        align-items: center;
        justify-content: center
    }

    .buydialog-collage .buydialog .addnum .img {
        width: 30rpx;
        height: 30rpx
    }

    .buydialog-collage .buydialog .addnum .input {
        flex: 1;
        width: 70rpx;
        border: 0;
        text-align: center;
        color: #2B2B2B;
        font-size: 28rpx
    }

    .buydialog-collage .buydialog .op {
        width: 90%;
        margin: 20rpx 5%;
        border-radius: 36rpx;
        overflow: hidden;
        display: flex;
        margin-top: 100rpx;
    }

    .buydialog-collage .buydialog .addcart {
        flex: 1;
        height: 72rpx;
        line-height: 72rpx;
        color: #fff;
        border-radius: 0px;
        border: none;
        font-size: 28rpx;
        font-weight: bold
    }

    .buydialog-collage .buydialog .tobuy {
        flex: 1;
        height: 72rpx;
        line-height: 72rpx;
        color: #fff;
        border-radius: 0px;
        border: none;
    }

    .buydialog-collage .buydialog .nostock {
        flex: 1;
        height: 72rpx;
        line-height: 72rpx;
        background: #aaa;
        color: #fff;
        border-radius: 0px;
        border: none;
    }
    .buydialog-collage .buydialog .guigelist .item2.disabled {
        color: #bbb;
        background: #f5f5f5;
        position: relative;

    }
    .stockout-badge {
        position: absolute;
        top: -15rpx;
        right: 0;
        font-size: 24rpx;
        line-height: 1;
        color: #bbb;
        background: #f5f5f5;
        padding: 8rpx 12rpx;
        transform: scale(0.8);
        transform-origin: right top;
    }
</style>