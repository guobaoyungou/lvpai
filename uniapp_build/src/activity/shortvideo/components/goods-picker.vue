<template>
    <view v-if="pickerOpen">
        <view class="goods-picker-mask"></view>
        <view class="goods-picker">
            <view class="picker-header">
                <text class="title">挂载商品</text>
                <image :src="pre_url+'/static/img/close.png'" class="close" style="width:36rpx;height:36rpx" @tap.stop="closePicker" data-close="1"/>
            </view>
            <scroll-view scroll-x class="goods-types">
                <view class="goods-types-view">
                    <text v-for="item in goodsTypes" :key="item.type" class="goods-type"
                        :style="{color:item.type==currentGoodsType?t('color1'):'#333'}" @tap="switchGoodsType"
                        :data-type="item.type">{{item.name}}</text>
                </view>
            </scroll-view>
            <view class="topsearch flex-y-center">
                <view class="f1 flex-y-center">
                    <image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
                    <input :value="keyword" placeholder="输入关键字搜索" placeholder-style="font-size:24rpx;color:#C2C2C2"
                        @confirm="searchConfirm"></input>
                </view>
            </view>
            <view class="order-view">
                <view class="order-item" @tap="changeOrder" data-field="sell_price"
                    :data-order="orderDirection=='asc'?'desc':'asc'">
                    <text :style="orderField=='sell_price'?'color:'+t('color1'):''">商品价格</text>
                    <view class="direction">
                        <text class="iconfont iconshangla"
                            :style="orderField=='sell_price'&&orderDirection=='asc'?'color:'+t('color1'):''"></text>
                        <text class="iconfont icondaoxu"
                            :style="orderField=='sell_price'&&orderDirection=='desc'?'color:'+t('color1'):''"></text>
                    </view>
                </view>
                <view class="order-item" @tap="changeOrder" data-field="sales"
                    :data-order="orderDirection=='asc'?'desc':'asc'">
                    <text :style="orderField=='sales'?'color:'+t('color1'):''">商品销量</text>
                    <view class="direction">
                        <text class="iconfont iconshangla"
                            :style="orderField=='sales'&&orderDirection=='asc'?'color:'+t('color1'):''"></text>
                        <text class="iconfont icondaoxu"
                            :style="orderField=='sales'&&orderDirection=='desc'?'color:'+t('color1'):''"></text>
                    </view>
                </view>
            </view>
            <loading v-if="isLoading"></loading>
            <scroll-view scroll-y class="goods-view" @scrolltolower="loadGoodsList">
                <nodata v-if="goodsList.length<=0" />
                <checkbox-group v-else class="goods-list" @change="changeSelectedGoods">
                    <view v-for="goods in goodsList" :key="goods.id" class="goods-item">
                        <image :src="goods.pic" mode="aspectFill" class="cover"></image>
                        <view class="info">
                            <text class="name">{{goods.name}}</text>
                            <text v-if="currentGoodsType=='seckill'">秒杀日期：{{goods.seckill_start_date}}</text>
                            <view class="money" :style="{color: t('color1')}">
                                <text>￥{{goods.sell_price.toFixed(2)}}</text>
                                <text v-if="goods.formattedCommission">{{t('佣金')}}:{{goods.formattedCommission}}</text>
                            </view>
                        </view>
                        <view class="checkbox">
                            <label>
                                <checkbox :value="goods.id.toFixed(0)" :checked="goodsChecked(goods.id)" :disabled="goodsDisabled(goods.id)" style="transform:scale(1)" />
                            </label>
                        </view>
                    </view>
                </checkbox-group>
            </scroll-view>
            <view class="buttons">
                <button :style="{backgroundColor: t('color1')}" class="submit" @tap="closePicker">确定({{selectedCount}}/5)</button>
            </view>
        </view>
    </view>
</template>

<script>
    const app = getApp();
    export default {
        props: {
            goodsTypes: {
                type: Array,
                default () {
                    return []
                }
            },
            defaultSelectedGoods: {
                type: Object,
                default () {
                    return {}
                }
            }
        },
        data() {
            return {
                pre_url: app.globalData.pre_url,
                currentGoodsType: '',
                pickerOpen: false,
                keyword: '',
                selectedGoods: {...this.defaultSelectedGoods},
                goodsList: [],
                page: 1,
                hasMore: true,
                orderField: '',
                orderDirection: '',
				isLoading: false,
            }
        },
        mounted() {
            this.currentGoodsType = this.goodsTypes[0].type;
            this.loadGoodsList()
        },
        computed: {
            selectedCount() {
                let count = 0;
                for (var key in this.selectedGoods) {
                	if (this.selectedGoods[key]) {
                		count += this.selectedGoods[key].length;
                	}
                }
                return count;
            }
        },
        methods: {
            switchGoodsType(event) {
                const goodsType = event.currentTarget.dataset.type;
                if (this.currentGoodsType == goodsType || this.isLoading) {
                    return;
                }
                this.currentGoodsType = goodsType;
                this.loadGoodsList(true);
            },
            loadGoodsList(reload) {
                if (reload === true) {
                    this.goodsList = [];
                    this.page = 1;
                    this.hasMore = true;
                }
                if (!this.hasMore) {
                    return;
                }
				if (this.isLoading) {
					return;
				}
				this.isLoading = true;
                app.get('ApiShortvideo/goodsList', {
                    goodsType: this.currentGoodsType,
                    page: this.page,
                    keyword: this.keyword,
                    orderField: this.orderField,
                    orderDirection: this.orderDirection
                }, (res) => {
					this.isLoading = false;
                    if (res.status != 1) {
                        return app.alert(res.msg, () => {
                            this.closePicker();
                        })
                    }
                    this.goodsList = this.goodsList.concat(res.list);
                    this.page++;
                    this.hasMore = res.hasMore;
                    this.pickerOpen = true;
                })
            },
            searchConfirm(event) {
                this.keyword = event.detail.value;
                this.loadGoodsList(true)
            },
            changeOrder(event) {
                this.orderField = event.currentTarget.dataset.field;
                this.orderDirection = event.currentTarget.dataset.order;
                this.loadGoodsList(true)
            },
            changeSelectedGoods(event) {
                const goodsIds = event.detail.value;
                this.selectedGoods[this.currentGoodsType] = this.goodsList.filter((item)=>goodsIds.includes(item.id.toFixed())).map((item) => {
                    return {
                        id: item.id,
                        pic: item.pic,
                        name: item.name,
                        sell_price: item.sell_price,
                        commission: item.formattedCommission,
                        seckill_start_date:item.seckill_start_date || ''
                    }
                })
                this.selectedGoods = {...this.selectedGoods}
            },
            closePicker(event) {
                if (event && event.currentTarget.dataset.close) {
                    this.$emit('close', this.defaultSelectedGoods)
                } else {
                    this.$emit('close', this.selectedGoods)
                }
            },
            goodsChecked(id) {
                const currentGoodsList = this.selectedGoods[this.currentGoodsType];
                if (currentGoodsList && currentGoodsList.some((goods) => goods.id==id)) {
                	return true;
                }
                return false;
            },
            goodsDisabled(id) {
                return this.selectedCount >= 5 && !this.goodsChecked(id);
            }
        }
    }
</script>

<style lang="scss">
    .goods-picker-mask {
        position: fixed;
        inset: 0;
        background: rgba(0,0,0,0.3);
    }
    .goods-picker {
        position: fixed;
        height: 80vh;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #fff;
        border-radius: 30rpx 30rpx 0 0;
        z-index: 1111111;
        
        .picker-header {
            width: 100%;
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: center;
            padding: 20rpx 30rpx;
            box-sizing: border-box;
            border-bottom: 2rpx solid #e6e6e6;
            .title {
                font-size: 36rpx;
            }
            .close {
                position: absolute;
                right: 20rpx;
                top: 20rpx
            }
        }

        .goods-types {
            height: 80rpx;
            ::v-deep.uni-scroll-view {
                scrollbar-width: none;
            }
            ::v-deep.uni-scroll-view::-webkit-scrollbar {
                display: none;
            }

            .goods-types-view {
                height: 80rpx;
                display: flex;
                flex-direction: row;
                align-items: center;
                gap: 30rpx;
                padding: 0 20rpx;
                box-sizing: border-box;

                .goods-type {
                    flex-shrink: 0;
                    font-size: 32rpx;
                    padding: 20rpx;
                }
            }
        }

        .topsearch {
            width: 94%;
            margin: 10rpx 3%;
        }

        .topsearch .f1 {
            height: 60rpx;
            border-radius: 30rpx;
            border: 0;
            background-color: #f7f7f7;
            flex: 1
        }

        .topsearch .f1 .img {
            width: 24rpx;
            height: 24rpx;
            margin-left: 10px
        }

        .topsearch .f1 input {
            height: 100%;
            flex: 1;
            padding: 0 20rpx;
            font-size: 28rpx;
            color: #333;
        }

        .order-view {
            width: 100%;
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: space-evenly;
            padding: 20rpx 0;
            box-sizing: border-box;

            .order-item {
                display: flex;
                align-items: center;
                color: #666;

                .direction {
                    height: 100%;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: center;
                    gap: 0;
                    position: relative;

                    .iconfont {
                        font-size: 20rpx;
                        color: #7D7D7D;
                        padding: 0 6rpx;

                        &.iconshangla {
                            margin-bottom: -4rpx;
                        }

                        &.icondaoxu {
                            margin-top: -4rpx;
                        }
                    }
                }
            }
        }

        .goods-view {
            border-top: 2rpx solid #e6e6e6;
            padding-top: 20rpx;
            height: calc(80vh - 450rpx - env(safe-area-inset-bottom));

            .goods-list {
                display: flex;
                flex-direction: column;
                gap: 20rpx;
                padding: 0 20rpx;
                box-sizing: border-box;

                .goods-item {
                    width: 100%;
                    display: flex;
                    flex-direction: row;
                    align-items: stretch;
                    gap: 20rpx;

                    .cover {
                        flex-shrink: 0;
                        width: 200rpx;
                        height: 200rpx;
                        border-radius: 12rpx;
                    }

                    .info {
                        flex-grow: 1;
                        display: flex;
                        flex-direction: column;
                        align-items: flex-start;
                        justify-content: space-between;
                        .name {
                            display: -webkit-box;    
                            -webkit-box-orient: vertical;    
                            -webkit-line-clamp: 2;    
                            overflow: hidden;
                            word-break: break-all;
                        }
                        .money {
                            width: 100%;
                            display: flex;
                            flex-direction: row;
                            align-items: center;
                            justify-content: space-between;
                        }
                    }

                    .checkbox {
                        flex-shrink: 0;
                        display: flex;
                        flex-direction: row;
                        align-items: center;
                    }
                }
            }
        }
        
        .buttons {
            width: 100%;
            padding: 20rpx;
            display: flex;
            .submit {
                color: #fff;
                width: 100%;
                border-radius: 12rpx;
            }
        }
    }
</style>