<template>
    <view class="container">
        <view class="topsearch flex-y-center">
            <view class="f1 flex-y-center">
                <image class="img" :src="PRE_URL+'/static/img/search_ico.png'"></image>
                <input :value="keyword" placeholder="输入商品名称搜索" placeholder-style="font-size:24rpx;color:#C2C2C2"
                    @confirm="searchConfirm"></input>
            </view>
        </view>
        <nodata v-if="list.length==0"></nodata>
        <scroll-view scroll-y class="scroll-view" @scrolltolower="loadList">
            <view class="log-list">
                <view class="log" v-for="(item) in list" :key="item.id">
                    <view class="header">
                        <text class="time">{{item.createtime}}</text>
                        <text class="status success" v-if="item.status==1">已通关</text>
                        <text class="status fail"
                            v-else-if="item.status==-1">未通关{{item.level>0?`，完成[第${item.level}关]`:''}}</text>
                        <text class="status success" v-else-if="[-2,2].includes(item.status)">已下单</text>
                        <text class="status fail" v-else-if="item.status==-3">未通关</text>
                        <text class="status" v-else>游戏中/已放弃</text>
                    </view>
                    <view class="goods">
                        <image class="pic" :src="item.pic" mode="aspectFit"></image>
                        <view class="info">
                            <text class="name">{{item.name}}</text>
                            <text class="ggname">{{item.ggname}}</text>
                            <view class="prices">
                                <text class="origin">原价：{{item.sell_price}}</text>
                                <text class="cost">活动价：{{item.cost_price}}</text>
                            </view>
                        </view>
                    </view>
                    <view v-if="[-2,2].includes(item.status)" class="order">
                        <text class="num">订单号：{{item.ordernum}}</text>
                        <text class="price">实付金额：{{item.totalprice}}</text>
                    </view>
                    <view v-if="item.buyable" class="order buy">
                        <button class="button" :style="{backgroundColor: t('color1')}" @tap="buy"
                            :data-item="item">立即购买</button>
                    </view>
                </view>
            </view>
        </scroll-view>
        <view v-if="verificationDialogOpen" class="verification-dialog">
            <view class="mask"></view>
            <view class="inner">
                <view class="content">
                    <image class="close" :src="PRE_URL+'/static/img/close.png'" @tap.stop="closeVerificationDialog"/>
                    <text class="title">身份验证</text>
                    <!-- 图形验证码 -->
                    <view v-if="verificationType==1" class="form-item">
                        <image :src="PRE_URL+'/static/img/reg-code.png'" class="icon" />
                        <input type="text" class="input" placeholder="请输入验证码"
                            placeholder-style="font-size:30rpx;color:#B2B5BE" @input="handleImageCaptchaInput" />
                        <image class="captcha" @tap="refreshCaptcha"
                            :src="PRE_URL+'/?s=/ApiIndex/captcha&aid='+aid+'&session_id='+session_id+'&t='+randt" />
                    </view>
                    <!-- 短信验证码 -->
                    <block v-if="verificationType==2">
                        <view class="form-item">
                            <image :src="PRE_URL+'/static/img/reg-tel.png'" class="icon" />
                            <input type="text" class="input" placeholder="请输入手机号"
                                placeholder-style="font-size:30rpx;color:#B2B5BE" @input="handleTelInput" />
                        </view>
                        <view class="form-item">
                            <image :src="PRE_URL+'/static/img/reg-code.png'" class="icon" />
                            <input type="text" class="input" placeholder="请输入短信验证码"
                                placeholder-style="font-size:30rpx;color:#B2B5BE" @input="handleSmsCaptchaInput" />
                            <button class="btn-sms" type="default" size="mini" @tap="smscode" :disabled="!!smsdjs"
                                :style="{color: smsdjs ? '#999' : t('color1')}">
                                {{ smsdjs || '获取验证码' }}
                            </button>
                        </view>
                    </block>
                    <button v-if="wxLogin && ['wx'].includes(platform)" class="submit"
                        :style="{backgroundColor: t('color1')}" @tap="submitVerification">授权并领取奖品</button>
                    <button v-else class="submit" :style="{backgroundColor: t('color1')}"
                        @tap="submitVerification">领取奖品</button>
                </view>
            </view>
        </view>
        <view v-if="showxieyi" class="xieyibox">
            <view class="xieyibox-content">
                <scroll-view id="xieyi-scroll" scroll-y style="height: 100%;" @scrolltolower='xieyiTolower' class="myElement2">
                    <parse id="xieyi-content" :content="xycontent"></parse>
                    <view style="width: 100%;height:1px;" class="myElement"></view>
                </scroll-view>
                <view class="xieyibut-view flex-y-center">
                    <view class="but-class" style="background:#A9A9A9" @tap="closeXieyi">不同意并退出</view>
                    <view class="but-class"
                        :style="{background:readingCompleted ? 'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)':'#A9A9A9'}"
                        @tap="hidexieyi">已阅读并同意</view>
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
                aid: app.globalData.aid,
                session_id: app.globalData.session_id,
                platform: app.globalData.platform,
                randt: '',
                keyword: '',
                id: 0,
                page: 1,
                list: [],
                hasMore: true,
                loading: false,
                verificationType: 0,
                verificationTrigger: 0,
                verificationDialogOpen: false,
                imageCaptcha: '',
                smsTel: '',
                smsCaptcha: '',
                smsdjs: '',
                wxLogin: 0,
                xycontent: '',
                wxloginclick: false,
                readingCompleted: false,
                showxieyi: false,
                isagree: false,
                buyUrl: '',
                countdownTimer: null
            }
        },
        onLoad(opt) {
            const opts = app.getopts(opt);
            this.id = opts.id
        },
        onShow() {         
            this.loadList(true);
        },
        onPullDownRefresh() {
            this.loadList(true);
        },
        methods: {
            loadList(reload) {
                // 避免重复加载
                if (this.loading) {
                    return;
                }
                // 重新加载数据
                if (reload === true) {
                    this.page = 1;
                    this.list = [];
                    this.hasMore = true;
                }
                // 如果没有更多数据则不处理
                if (!this.hasMore) {
                    return;
                }
                this.loading = true;
                app.get('ApiChallengeBuy/gameLogs', {
                    id: this.id,
                    page: this.page,
                    keyword: this.keyword
                }, (res) => {
                    if (res.status != 1) {
                        return app.alert(res.msg);
                    }
                    this.page++;
                    this.hasMore = res.hasMore;
                    this.list = this.list.concat(res.data);

                    // 存储数据
                    this.verificationType = res.verification.type;
                    this.verificationTrigger = res.verification.trigger;
                    this.wxLogin = res.verification.wxLogin;
                    this.xycontent = res.verification.xycontent;
                    if (this.xycontent == '') {
                        this.readingCompleted = true;
                    }

                    this.loading = false;
                    uni.stopPullDownRefresh()
                })
            },
            searchConfirm(event) {
                this.keyword = event.detail.value;
                this.loadList(true);
            },
            refreshCaptcha() {
                this.randt = Date().valueOf();
            },
            handleImageCaptchaInput(event) {
                this.imageCaptcha = event.detail.value;
            },
            handleTelInput(event) {
                this.smsTel = event.detail.value;
            },
            handleSmsCaptchaInput(event) {
                this.smsCaptcha = event.detail.value
            },
            smscode: function() {
                // 校验手机号是否为空
                if (!this.smsTel) {
                    return app.alert('请输入手机号');
                }

                // 校验手机号格式
                if (!app.isPhone(this.smsTel)) {
                    return app.alert('请输入正确的手机号');
                }

                // 防止重复点击
                if (this.smsdjs) {
                    return;
                }

                app.showLoading('发送中');
                app.post("ApiIndex/sendsms", {
                    tel: this.smsTel,
                }, (res) => {
                    app.showLoading(false);
                    if (res.status == 1) {
                        app.success('验证码已发送');

                        // 启动倒计时
                        var count = 120; // 倒计时时长
                        this.smsdjs = count + 's后重试';
                        this.countdownTimer = setInterval(() => {
                            count--;
                            if (count > 0) {
                                this.smsdjs = count + 's后重试';
                            } else {
                                clearInterval(this.countdownTimer);
                                this.smsdjs = '';
                            }
                        }, 1000);
                    } else {
                        app.error(res.msg || '验证码发送失败');
                    }
                });
            },
            xieyiTolower() {
                this.readingCompleted = true;
            },
            // 不同意协议
            closeXieyi() {
                this.showxieyi = false;
                this.isagree = false;
            },
            hidexieyi: function() {
                if (!this.readingCompleted) return app.error('请滑动到底部，阅读完协议！')
                this.showxieyi = false;
                this.isagree = true;
                if (this.wxloginclick) {
                    this.weixinLogin();
                }
            },
            weixinLogin() {
                if (!this.isagree) {
                    this.showxieyi = true;
                    this.wxloginclick = true;
                    
                    this.$nextTick(() => {
                        setTimeout(() => {
                            const query = uni.createSelectorQuery().in(this)
                                                
                            query.select('#xieyi-scroll').boundingClientRect()
                            query.select('#xieyi-content').boundingClientRect()
                            query.exec(res => {
                                if (!res[0] || !res[1]) {
                                    return;
                                }
                                
                                const scrollHeight = res[0].height
                                const contentHeight = res[1].height
                                  
                                if (contentHeight <= scrollHeight) {
                                    this.readingCompleted = true;
                                }
                            })
                        }, 300);
                    })
                    return;
                }
                app.showLoading('授权中');
                wx.login({
                    success: (res) => {
                        app.showLoading(false);
                        this.finishVerification();
                    }
                })
            },
            submitVerification() {
                // 图形验证码
                if (this.verificationType == 1) {
                    if (!this.imageCaptcha) {
                        return app.alert('请输入图形验证码');
                    }
                }

                // 短信验证码
                if (this.verificationType == 2) {
                    if (!this.smsTel) {
                        return app.alert('请输入手机号');
                    }
                    if (!this.smsCaptcha) {
                        return app.alert('请输入短信验证码');
                    }
                }

                // 开启微信验证
                if (this.wxLogin && ['wx'].includes(this.platform)) {
                    // #ifdef MP-WEIXIN
                    this.weixinLogin();
                    // #endif

                } else {
                    this.finishVerification();
                }
            },
            finishVerification() {
                // 开启游戏的选项
                const options = {};
                // 图形验证码
                if (this.verificationType == 1) {
                    options.imageCaptcha = this.imageCaptcha;
                    this.imageCaptcha = '';
                }

                // 短信验证码
                if (this.verificationType == 2) {
                    options.smsTel = this.smsTel;
                    options.smsCaptcha = this.smsCaptcha;
                    if (this.countdownTimer) {
                        clearInterval(this.countdownTimer);
                    }
                    this.smsdjs = '';
                    this.smsCaptcha = '';
                }
                this.readingCompleted = false;
                this.isagree = false;

                this.verificationDialogOpen = false;
                this.gotoBuy(options, true);
            },
            closeVerificationDialog() {
                this.verificationDialogOpen = false;
            },
            buy(event) {
                const item = event.currentTarget.dataset.item;
                this.buyUrl = `/pagesM/shop/buy?prodata=${item.proid},${item.ggid},1,cb_${item.id}`;
                this.gotoBuy();
            },
            gotoBuy(options, verifying) {
                if (verifying === true) {
                    app.showLoading();
                    app.post('ApiChallengeBuy/verifySafety', {
                        id: this.id,
                        ggid: this.ggid,
                        ...options
                    }, (res) => {
                        app.showLoading(false);
                        if (res.status != 1) {
                            return app.alert(res.msg);
                        }
                        app.goto(this.buyUrl);
                    })
                } else {
                    if ((this.verificationType != 0 || (this.wxLogin && ['wx'].includes(this.platform))) && this.verificationTrigger == 2) {
                        this.randt = Date().valueOf();
                        this.verificationDialogOpen = true;
                    } else {
                        app.goto(this.buyUrl);
                    }
                }
            }
        }
    }
</script>

<style lang="scss">
    .container {
        width: 100vw;
        height: 100vh;

        .topsearch {
            width: 100%;
            padding: 20rpx;
            box-sizing: border-box;
            display: flex;
            align-items: center;

            .f1 {
                height: 60rpx;
                border-radius: 30rpx;
                border: 0;
                background-color: #fff;
                flex: 1;

                .img {
                    width: 24rpx;
                    height: 24rpx;
                    margin-left: 10px
                }

                input {
                    height: 100%;
                    flex: 1;
                    padding: 0 20rpx;
                    font-size: 28rpx;
                    color: #333;
                }
            }
        }

        .scroll-view {
            height: calc(100% - 110rpx - env(safe-area-inset-bottom));

            .log-list {
                width: 100%;
                display: flex;
                flex-direction: column;
                gap: 20rpx;
                padding: 20rpx;
                box-sizing: border-box;

                .log {
                    width: 100%;
                    display: flex;
                    flex-direction: column;
                    background-color: #fff;
                    border-radius: 12rpx;
                    padding: 20rpx;
                    box-sizing: border-box;
                    gap: 20rpx;

                    .header {
                        width: 100%;
                        display: flex;
                        flex-direction: row;
                        align-items: center;
                        justify-content: space-between;

                        .time {}

                        .status {
                            &.success {
                                color: #008f00;
                            }

                            &.fail {
                                color: #ff2600;
                            }
                        }
                    }

                    .goods {
                        width: 100%;
                        display: flex;
                        flex-direction: row;
                        align-items: stretch;
                        gap: 20rpx;

                        .pic {
                            flex-shrink: 0;
                            width: 200rpx;
                            height: 200rpx;
                        }

                        .info {
                            flex-grow: 1;
                            display: flex;
                            flex-direction: column;
                            justify-content: space-between;

                            .name {
                                display: -webkit-box;
                                -webkit-box-orient: vertical;
                                -webkit-line-clamp: 2;
                                overflow: hidden;
                                word-break: break-all;
                            }

                            .ggname {
                                width: 100%;
                                overflow: hidden;
                                text-overflow: ellipsis;
                                white-space: nowrap;
                            }

                            .prices {
                                width: 100%;
                                display: flex;
                                flex-direction: row;
                                align-items: center;
                                justify-content: space-between;

                                .origin {
                                    text-decoration-line: line-through;
                                }

                                .cost {
                                    color: #ff2600;
                                }
                            }
                        }
                    }

                    .order {
                        width: 100%;
                        display: flex;
                        flex-direction: row;
                        align-items: center;
                        justify-content: space-between;
                        border-top: 2rpx solid #dedede;
                        padding-top: 20rpx;

                        &.buy {
                            justify-content: flex-end;

                            .button {
                                color: #fff;
                                padding: 0 20rpx;
                                box-sizing: border-box;
                                border-radius: 12rpx;
                                margin: 0;
                                height: 74rpx;
                                line-height: 74rpx;
                            }
                        }

                        .price {
                            color: #ff2600;
                        }
                    }
                }
            }
        }

        .verification-dialog {
            position: absolute;
            inset: 0;

            .mask {
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.1);
            }

            .inner {
                position: absolute;
                inset: 0;
                margin: auto;
                width: 90%;
                height: 60%;
                display: flex;
                flex-direction: column;
                align-items: center;

                .content {
                    width: 100%;
                    background: #fff;
                    border-radius: 60rpx;
                    padding: 40rpx 40rpx 40rpx 40rpx;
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
                        margin-bottom: 40rpx;
                    }

                    .form-item {
                        width: 100%;
                        display: flex;
                        flex-direction: row;
                        align-items: center;
                        gap: 10rpx;

                        .icon {
                            flex-shrink: 0;
                            width: 60rpx;
                            height: 60rpx;
                        }

                        .input {
                            flex-grow: 1;
                            border: 2rpx solid #dedede;
                            height: 80rpx;
                            line-height: 90rpx;
                            padding: 0 20rpx;
                            box-sizing: border-box;
                            border-radius: 12rpx;
                        }

                        .captcha {
                            flex-shrink: 0;
                            width: 240rpx;
                            height: 80rpx;
                        }

                        .btn-sms {
                            flex-shrink: 0;
                        }
                    }

                    .submit {
                        margin-top: 40rpx;
                        width: 100%;
                        color: #fff;
                        border-radius: 999rpx;
                        padding: 10rpx;
                        box-sizing: border-box;
                        height: 94rpx;
                        line-height: 74rpx;
                    }
                }
            }
        }

        .xieyibox {
            width: 100%;
            height: 100%;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 99;
            background: rgba(0, 0, 0, 0.7)
        }

        .xieyibox-content {
            width: 90%;
            margin: 0 auto;
            /*  #ifdef  MP-TOUTIAO */
            height: 60%;
            /*  #endif  */
            /*  #ifndef  MP-TOUTIAO */
            height: 80%;
            /*  #endif  */
            margin-top: 20%;
            background: #fff;
            color: #333;
            padding: 5px 10px 50px 10px;
            position: relative;
            border-radius: 2px;
        }

        .xieyibox-content .xieyibut-view {
            height: 60rpx;
            position: absolute;
            z-index: 9999;
            bottom: 10px;
            left: 0;
            right: 0;
            margin: 0 auto;
            justify-content: space-around;
        }

        .xieyibox-content .xieyibut-view .but-class {
            text-align: center;
            width: auto;
            height: 60rpx;
            line-height: 60rpx;
            color: #fff;
            border-radius: 8rpx;
            padding: 0rpx 25rpx;
        }
    }
</style>
