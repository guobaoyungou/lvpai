<template>
    <view v-if="isLoaded" class="container" :style="{backgroundImage: `url(${background})`}">
        <view class="top-board">
            <button class="button" @tap="goto" :data-url="`log?id=${id}`"
                :style="{color: t('color1'),borderColor: t('color1')}">闯关记录</button>
            <button v-if="getplatform() == 'wx'" open-type="share" class="button"
                :style="{color: t('color1'),borderColor: t('color1')}">分享好友</button>
            <button v-else class="button" :style="{color: t('color1'),borderColor: t('color1')}"
                @tap="sharemp">分享好友</button>
        </view>
        <swiper v-if="pics.length>0" class="swiper" :indicator-dots="pics[1]?true:false" autoplay="true"
            :interval="5000">
            <block v-for="(item, index) in pics" :key="index">
                <swiper-item class="swiper-item">
                    <image :src="item" mode="widthFix"></image>
                </swiper-item>
            </block>
        </swiper>
        <view class="main">
            <text class="times">你有 {{times}} 次闯关次数</text>
            <view class="header">
                <text class="name">{{name}}</text>
                <text class="desc" :style="{color: t('color1')}" @tap="openRuleDialog">闯关购规则</text>
            </view>
            <scroll-view scroll-y class="goods-view" :style="{height: scrollViewHeight}">
                <view class="goods-list">
                    <view v-for="(goods) in goodsList" :key="goods.id" class="goods">
                        <image class="pic" :src="goods.pic" mode="aspectFit"></image>
                        <text class="price" :style="{color: t('color1')}">原价 ￥{{goods.sell_price}}</text>
                        <text class="name">{{goods.name}}</text>
                        <text v-if="goods.costCredit>0" class="credit">消耗 {{goods.costCredit}} {{t('积分')}}</text>
                        <button class="button" :style="{backgroundColor: t('color1')}" :data-ggid="goods.ggid"
                            @tap="playGame">想要这个</button>
                    </view>
                </view>
            </scroll-view>
        </view>
        <view v-if="ruleDialogOpen" class="rule-dialog">
            <view class="mask"></view>
            <view class="inner">
                <image class="close" :src="PRE_URL+'/static/img/close.png'" @tap.stop="closeRuleDialog" />
                <text class="header">闯关购规则</text>
                <view class="content">
                    <text decode="true" space="true">{{guize}}</text>
                </view>
            </view>
        </view>
        <view v-if="helpedDialogOpen" class="helped-result-dialog">
            <view class="mask"></view>
            <view class="inner">
                <view class="header">
                    <image class="firework" :src="`${PRE_URL}/static/img/challengeBuy/firework.png`" mode="widthFix">
                    </image>
                    <image class="help" :src="`${PRE_URL}/static/img/challengeBuy/help.png`" mode="widthFix"></image>
                </view>
                <view class="content">
                    <image class="close" :src="PRE_URL+'/static/img/close.png'" @tap.stop="closeHelpedDialog" />
                    <block v-if="helped == 1">
                        <text class="title">助力成功！</text>
                        <text class="message">恭喜你，获得闯关次数</text>
                    </block>
                    <block v-else>
                        <text class="title">你已经助力过了</text>
                        <text class="message">助力次数已达上限</text>
                    </block>
                    <button class="button help" @tap="closeHelpedDialog">开始闯关</button>
                </view>
            </view>
        </view>
    </view>
</template>

<script>
    const app = getApp()
    export default {
        data() {
            return {
                PRE_URL: app.globalData.pre_url,
                opt: {},
                id: '',
                isLoaded: false,
                background: '',
                pics: [],
                name: '',
                guize: '',
                goodsList: [],
                times: 0,
                ruleDialogOpen: false,
                shareInfo: {},
                helpingId: 0,
                helped: 0,
                helpedDialogOpen: false
            }
        },
        onLoad(opt) {
            const opts = app.getopts(opt);
            this.opt = opts;
            this.id = opt.id;
            this.helpingId = opt.cbid;
        },
        onShow() {
            this.queryDetail()
        },
        onPullDownRefresh() {
            this.queryDetail()
        },
        onShareAppMessage: function() {
            var title = this.name;
            if (this.shareInfo.sharetitle) title = this.shareInfo.sharetitle;
            var sharepic = this.shareInfo.sharepic || '';
            var sharelink = this.shareInfo.sharelink || `/pagesD/challengebuy/index?id=${this.id}&cbid=${this.id}`;
            var sharedesc = this.shareInfo.sharedesc || '';
            return this._sharewx({
                title: title,
                desc: sharedesc,
                link: sharelink,
                pic: sharepic,
            });
        },
        onShareTimeline: function() {
            var title = this.name;
            if (this.shareInfo.sharetitle) title = this.shareInfo.sharetitle;
            var sharepic = this.shareInfo.sharepic || '';
            var sharelink = this.shareInfo.sharelink || `/pagesD/challengebuy/index?id=${this.id}&cbid=${this.id}`;
            var sharedesc = this.shareInfo.sharedesc || '';
            var sharewxdata = this._sharewx({
                title: title,
                desc: sharedesc,
                link: sharelink,
                pic: sharepic,
            });
            var query = (sharewxdata.path).split('?')[1] + '&seetype=circle';
            return {
                title: sharewxdata.title,
                imageUrl: sharewxdata.imageUrl,
                query: query
            }
        },
        computed: {
            scrollViewHeight() {
                if (this.pics.length > 0) {
                    return 'calc(100vh - 640rpx - env(safe-area-inset-bottom))';
                } else {
                    return 'calc(100vh - 290rpx - env(safe-area-inset-bottom))';
                }
            }
        },
        methods: {
            queryDetail() {
                app.get('ApiChallengeBuy/index', {
                    id: this.id,
                    pid: app.globalData.pid,
                    helpingId: this.helpingId
                }, (res) => {
                    if (res.status != 1) {
                        return app.alert(res.msg, () => {
                            app.goback();
                        });
                    }
                    this.background = res.data.background;
                    this.pics = res.data.pics;
                    this.name = res.data.name;
                    this.guize = res.data.guize;
                    this.goodsList = res.data.goodsList;
                    this.times = res.data.times;
                    this.shareInfo = res.data.shareInfo;
                    this.helped = res.data.helped;
                    if (this.helped != 0) {
                        this.helpedDialogOpen = true;
                    }
                    this.helpingId = 0;
                    uni.setNavigationBarTitle({
                        title: this.name
                    })
                    this.isLoaded = true;
                    uni.stopPullDownRefresh()
                })
            },
            openRuleDialog() {
                this.ruleDialogOpen = true;
            },
            closeRuleDialog() {
                this.ruleDialogOpen = false;
            },
            closeHelpedDialog() {
                this.helped = 0;
                this.helpedDialogOpen = false;
            },
            playGame(event) {
                if (this.times <= 0) {
                    return app.alert('抱歉，你今日次数已用完');
                }
                // 商品规格ID
                const ggid = event.currentTarget.dataset.ggid;
                // 检测商品
                app.post('ApiChallengeBuy/checkGoods', {
                    id: this.id,
                    ggid
                }, (res) => {
                    if (res.status != 1) {
                        return app.alert(res.msg);
                    }
                    if (res.data.costCredit > 0) {
                        app.confirm(`本次闯关将扣除 ${res.data.costCredit} ${this.t('积分')}, 是否继续？`, () => {
                            app.goto(`game?id=${this.id}&ggid=${ggid}`);
                        })
                    } else {
                        app.goto(`game?id=${this.id}&ggid=${ggid}`);
                    }
                })
            },
            sharemp() {
                if (this.getplatform() == 'mp') {
                    var title = this.name;
                    if (this.shareInfo.sharetitle) title = this.shareInfo.sharetitle;
                    var sharepic = this.shareInfo.sharepic || '';
                    var sharelink = this.shareInfo.sharelink || `/pagesD/challengebuy/index?id=${this.id}&cbid=${this.id}`;
                    this._sharemp({title: title,link: sharelink,pic: sharepic});
                    app.error('点击右上角发送给好友或分享到朋友圈');
                } else {
                    const shareLink = app.globalData.pre_url +'/h5/'+app.globalData.aid+'.html#' + `/pagesD/challengebuy/index?id=${this.id}&cbid=${this.id}&scene=pid_${app.globalData.mid}`;
                    uni.setClipboardData({
                      data: shareLink,
                      success: function() {
                        uni.showToast({
                          title: '复制成功,快去分享吧！',
                          duration: 3000,
                          icon: 'none'
                        });
                      },
                      fail: function(err) {
                        uni.showToast({
                          title: '复制失败',
                          duration: 2000,
                          icon: 'none'
                        });
                      }
                    });
                }
            }
        }
    }
</script>

<style lang="scss">
    .container {
        position: relative;
        width: 100vw;
        height: 100vh;
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
        padding: 120rpx 30rpx 30rpx 30rpx;
        box-sizing: border-box;

        .top-board {
            position: absolute;
            top: 30rpx;
            left: 30rpx;
            right: 30rpx;
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: space-between;

            .button {
                margin: 0;
                border: 2rpx solid #fff;
                border-radius: 12rpx;
                color: #fff;
                padding: 0 20rpx;
                box-sizing: border-box;
                height: 74rpx;
                line-height: 74rpx;
                background: none;
            }
        }

        .swiper {
            width: 100%;
            height: 350rpx;
            border-radius: 20rpx;
            overflow: hidden;

            image {
                width: 100%;
                height: 350rpx;
                overflow: hidden;
            }
        }

        .main {
            width: 100%;
            display: flex;
            flex-direction: column;

            .times {
                width: 100%;
                text-align: center;
                height: 60rpx;
                line-height: 60rpx;
            }

            .header {
                width: 100%;
                display: flex;
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
                padding: 20rpx 0;
                box-sizing: border-box;

                .name {
                    font-size: 32rpx;
                    font-weight: bolder;
                    flex-grow: 1;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                }

                .desc {
                    flex-shrink: 0;
                }
            }

            .goods-view {

                ::v-deep.uni-scroll-view {
                    scrollbar-width: none;
                    /* Firefox */
                    -ms-overflow-style: none;

                    /* IE / Edge Legacy */
                    &::-webkit-scrollbar {
                        display: none;
                        /* Chrome / Safari / 新 Edge */
                    }
                }

                .goods-list {
                    display: grid;
                    grid-template-columns: repeat(2, minmax(calc(50% - 10rpx), 1fr));
                    gap: 20rpx;

                    .goods {
                        width: 100%;
                        display: flex;
                        flex-direction: column;
                        align-items: center;
                        gap: 10rpx;
                        background-color: #fff;
                        border: 2rpx solid rgba(0, 0, 0, 0.08);
                        border-radius: 12rpx;
                        padding: 10rpx;
                        box-sizing: border-box;

                        .pic {
                            width: 100%;
                            max-height: 100%;
                            height: 100%;
                            aspect-ratio: 1 / 1;
                            border-radius: 12rpx;
                        }

                        .price {
                            font-size: 24rpx;
                            flex-shrink: 0;
                        }

                        .name,
                        .credit {
                            flex-shrink: 0;
                            width: 100%;
                            text-align: center;
                            display: -webkit-box;
                            -webkit-box-orient: vertical;
                            -webkit-line-clamp: 1;
                            word-break: break-all;
                            overflow: hidden;
                        }

                        .button {
                            width: 100%;
                            height: 74rpx;
                            line-height: 74rpx;
                            color: #fff;
                            border-radius: 12rpx;

                            &.disabled {
                                opacity: 0.3;
                            }
                        }
                    }
                }
            }
        }

        .rule-dialog {
            position: absolute;
            inset: 0;

            .mask {
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.3);
            }

            .inner {
                position: absolute;
                inset: 0;
                margin: auto;
                height: 40%;
                width: 80%;
                background: #fff;
                border-radius: 20rpx;
                padding: 20rpx;
                box-sizing: border-box;
                display: flex;
                flex-direction: column;

                .close {
                    width: 36rpx;
                    height: 36rpx;
                    position: absolute;
                    top: 20rpx;
                    right: 20rpx;
                }

                .header {
                    width: 100%;
                    text-align: center;
                    padding: 20rpx;
                    box-sizing: border-box;
                    font-size: 36rpx;
                    font-weight: bold;
                }

                .content {
                    overflow: auto;
                }
            }
        }

        .helped-result-dialog {
            position: absolute;
            inset: 0;

            .mask {
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.3);
            }

            .inner {
                position: absolute;
                inset: 0;
                margin: 160rpx auto auto auto;
                width: 90%;
                height: 60%;
                display: flex;
                flex-direction: column;
                align-items: center;

                .header {
                    position: relative;
                    width: 80%;
                    z-index: 9;

                    .firework {
                        width: 100%;
                    }

                    .help {
                        position: absolute;
                        bottom: 100rpx;
                        left: 0;
                        right: 0;
                        margin: auto;
                        width: 155rpx;
                        height: 155rpx;
                    }
                }

                .content {
                    position: relative;
                    width: 100%;
                    margin-top: -180rpx;
                    background: #fff;
                    border: 24rpx solid #FDD073;
                    border-radius: 60rpx;
                    padding: 80rpx 40rpx 40rpx 40rpx;
                    box-sizing: border-box;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    gap: 20rpx;

                    .close {
                        position: absolute;
                        right: 40rpx;
                        top: 40rpx;
                        width: 40rpx;
                        height: 40rpx;
                        z-index: 11;
                    }

                    .title {
                        font-weight: bolder;
                        font-size: 50rpx;
                        color: #000;
                    }

                    .message {
                        margin-top: 40rpx;
                        margin-bottom: 88rpx;
                        font-size: 46rpx;
                        color: #000;
                        text-align: center;
                    }

                    .button {
                        width: 80%;
                        border-radius: 54rpx;
                        font-size: 40rpx;
                        color: #fff;
                        box-shadow: 0px 0px 4rpx 2rpx rgba(74, 30, 0, 0.16);
                        background: linear-gradient(141deg, #FDB546 0%, #FE762E 100%);
                    }
                }
            }
        }
    }
</style>
