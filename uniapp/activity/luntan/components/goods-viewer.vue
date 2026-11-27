<template>
    <view class="goods-viewer">
        <view class="goods-preview" :style="{marginBottom: pronum>1?'0':'40rpx'}" @tap.stop="gotoUrl" :data-url="product.detail_url" :data-disabled="product.mounted_status!=1">
            <view class="goods">
                <image :src="product.pic" mode="aspectFill" class="cover"></image>
                <view>
                    <text class="name">{{product.name}}</text>
                    <text v-if="product.seckill_start_date">秒杀日期：{{product.seckill_start_date}}</text>
                </view>
            </view>
            <image class="icon" :src="pre_url+'/static/img/arrowright.png'"/>
        </view>
        <button v-if="pronum>1" class="more-btn" @tap.stop="loadGoodsList">查看更多商品 &gt;&gt;</button>
        <view class="probox" v-if="pickerOpen">
            <view class="probox_title">
                <text class="probox_title-t1">全部商品</text>
                <text class="plbox_title-t2">({{pronum}})</text>
            </view>
            <image :src="pre_url+'/static/img/close.png'" class="plbox-close" @tap.stop="closePicker" />
            <scroll-view class="probox_content" scroll-y="true">
                <view v-for="(item, idx) in goodsList" :key="item.id" class="probox_content-item" @tap.stop="gotoUrl" :data-url="item.detail_url" :data-disabled="item.mounted_status!=1">
                    <image :src="item.pic" class="probox_content-item-img" />
                    <view class="probox_content-item-info">
                        <text class="probox_content-item-name">{{item.name}}</text>
                        <text class="probox_content-item-sales" style="color: #000;" v-if="item.seckill_start_date">秒杀日期：{{item.seckill_start_date}}</text>
                        <text class="probox_content-item-sales">{{item.sales}}人购买</text>
                        <text class="probox_content-item-price">￥{{item.sell_price}}</text>
                    </view>
                    <view :class="'probox_content-item-btn'+(item.mounted_status?'':' disabled')">
                        <text class="probox_content-item-btn-txt">立即抢购</text>
                    </view>
                </view>
            </scroll-view>
        </view>
    </view>
</template>

<script>
    const app = getApp()
    export default {
        props: {
            postId: {
                type: [Number, String],
                required: true
            },
            pronum: 0,
            product: {
                type: Object,
                required: true
            }
        },
        data() {
            return {
                pre_url: app.globalData.pre_url,
                pickerOpen: false,
                goodsList: []
            }
        },
        methods: {
            loadGoodsList() {
                app.post('ApiLuntan/getprolist', {id: this.postId}, (res) => {
                    if (res.status != 1) {
                        return app.alert(res.msg);
                    }
                    this.goodsList = res.list;
                    this.pickerOpen = true;
                });
            },
            gotoUrl: function(e) {
                if (e.currentTarget.dataset.disabled) {
                    return app.alert('商品已下架，看看其他的吧')
                } else {
                    app.goto(e.currentTarget.dataset.url, e.currentTarget.dataset.opentype)
                }
            },
            closePicker() {
                this.pickerOpen = false;
            }
        }
    }
</script>

<style lang="scss"> 
    .goods-viewer {
        .goods-preview {
            width: 100%;
            display: flex;
            flex-direction: row;
            align-items: center;
            border: 2rpx solid #e6e6e6;
            border-radius: 12rpx;
            padding: 20rpx;
            box-sizing: border-box;
            .goods {
                flex-grow: 1;
                display: flex;
                flex-direction: row;
                align-items: flex-start;
                gap: 20rpx;
                .cover {
                    flex-shrink: 0;
                    width: 100rpx;
                    height: 100rpx;
                    border-radius: 12rpx;
                }
                .name {
                    display: -webkit-box;    
                    -webkit-box-orient: vertical;    
                    -webkit-line-clamp: 2;    
                    overflow: hidden;
                    word-break: break-all;
                }
            }   
            .icon {
                width:30rpx;
                height:30rpx;
                flex-shrink: 0;
            }
        }
        .probox {
            position: fixed;
            left: 0;
            right: 0;
            bottom: 0;
            height: 700rpx;
            padding: 20rpx 20rpx;
            background: #fff;
            z-index: 100000;
            border-radius: 40rpx 40rpx 0 0;
            box-shadow: 0 -4rpx 8rpx rgba(0, 0, 0, 0.3);
        }
        
        .probox-replyshadow {
            position: absolute;
            z-index: 7;
            background: rgba(0, 0, 0, 0.4);
            width: 750rpx;
            flex: 1;
            left: 0;
            right: 0;
            top: 0;
            bottom: 0;
        }
        
        .probox-close {
            position: absolute;
            top: 10rpx;
            right: 10rpx;
            z-index: 7;
            width: 50rpx;
            height: 50rpx;
            padding: 10rpx;
        }
        
        .probox_title {
            height: 60rpx;
            line-height: 60rpx;
            margin-bottom: 20rpx;
            display: flex;
            flex-direction: row
        }
        
        .probox_title-t1 {
            font-size: 28rpx;
            color: #000;
            font-weight: bold
        }
        
        .probox_title-t2 {
            font-size: 28rpx;
            color: #000;
            font-weight: bold
        }
        
        .probox_content {
            height: 580rpx;
            overflow: scroll;
            display: flex;
        }
        
        .probox_content-item {
            display: flex;
            flex-direction: row;
            flex: 1;
            padding: 20rpx;
            position: relative
        }
        
        .probox_content-item-img {
            width: 188rpx;
            height: 188rpx;
            border-radius: 10rpx;
            flex-shrink: 0
        }
        
        .probox_content-item-info {
            flex: 1;
            display: flex;
            flex-direction: column;
            padding-left: 20rpx
        }
        
        .probox_content-item-name {
            color: #212121;
            font-size: 28rpx;
            height: 80rpx;
            line-height: 40rpx;
            font-weight: bold;
            display: -webkit-box;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            overflow: hidden;
        }
        
        .probox_content-item-sales {
            color: #999999;
            font-size: 24rpx;
            height: 50rpx;
            line-height: 50rpx
        }
        
        .probox_content-item-price {
            color: #FD4A46;
            font-size: 36rpx;
            font-weight: bold;
            height: 50rpx;
            line-height: 50rpx
        }
        
        .probox_content-item-btn {
            position: absolute;
            top: 140rpx;
            right: 20rpx;
            background: linear-gradient(-90deg, #FD4A46 0%, rgba(253, 74, 70, 0.76) 100%);
            border-radius: 26px;
            width: 150rpx;
            height: 54rpx;
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: center;
            &.disabled {
                background: #cdcdcd;
            }
        }
        
        .probox_content-item-btn-txt {
            color: #FFFFFF;
            font-size: 24rpx;
            font-weight: bold;
            text-align: center
        }

        .plbox-close {
            position: absolute;
            top: 20rpx;
            right: 20rpx;
            width: 50rpx;
            height: 50rpx;
            padding: 10rpx;
        }
    }
</style>