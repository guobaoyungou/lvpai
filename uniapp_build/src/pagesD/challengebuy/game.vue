<template>
    <view class="container">
        <game-stage v-if="levelOptions.length>0" ref="gameStage" :level-options="levelOptions"
            @level-success="handleLevelSuccess" @game-over="handleGameOver" />
        <view v-if="gameOverDialogOpen" class="game-result-dialog">
            <view class="mask"></view>
            <view class="inner" :style="{height: failDialogHeight}">
                <image class="header" :src="`${PRE_URL}/static/img/challengeBuy/fail.png`" mode="widthFix"></image>
                <view class="content">
                    <text class="title">闯关失败，有点可惜</text>
                    <text class="message" v-if="times">别灰心，你还有{{times}}次闯关次数</text>
                    <text class="message" v-else>闯关次数已用完，获取更多次数吧</text>
                    <block v-if="!isEmptyObject(goodsInfo)">
                        <view class="goods">
                            <image class="pic" :src="goodsInfo.pic" mode="aspectFit"></image>
                            <view class="info">
                                <text class="name">{{goodsInfo.name}}</text>
                                <view class="prices">
                                    <text class="origin">原价：{{goodsInfo.originPrice}}</text>
                                    <text class="cost">活动价：{{goodsInfo.costPrice}}</text>
                                </view>
                            </view>
                        </view>
                        <button class="button buy" @tap="gotoBuy">立即购买</button>
                    </block>
                    <button v-if="getplatform() == 'wx'" open-type="share" class="button help">好友助力获得次数</button>
                    <button v-else class="button help" @tap="sharemp">好友助力获得次数</button>
                    <!-- #ifdef MP-WEIXIN -->
                    <button v-if="videoAdAvailable" class="button video" @tap="showAd">看视频获得次数</button>
                    <!-- #endif -->
                    <button class="button retry" v-if="times" @tap="restartGame">再试一次</button>
                </view>
            </view>
        </view>
        <view v-if="gameSuccessDialogOpen" class="game-result-dialog">
            <view class="mask"></view>
            <view class="inner">
                <image class="header" :src="`${PRE_URL}/static/img/challengeBuy/success.png`" mode="widthFix"></image>
                <view class="content">
                    <text class="title">闯关成功！恭喜获得奖品</text>
                    <text class="message">你太棒了！成功闯关所有关卡，这份奖品属于你！</text>
                    <view class="goods">
                        <image class="pic" :src="goodsInfo.pic" mode="aspectFit"></image>
                        <view class="info">
                            <text class="name">{{goodsInfo.name}}</text>
                            <view class="prices">
                                <text class="origin">原价：{{goodsInfo.originPrice}}</text>
                                <text class="cost">活动价：{{goodsInfo.costPrice}}</text>
                            </view>
                        </view>
                    </view>
                    <button class="button buy" @tap="gotoBuy">立即购买</button>
                </view>
            </view>
        </view>
        <view v-if="verificationDialogOpen" class="verification-dialog">
            <view class="mask"></view>
            <view class="inner">
                <view class="content">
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
                            <input type="text" class="input" :value="smsTel" placeholder="请输入手机号"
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
                    <button v-if="wxLogin && ['wx'].includes(platform)" class="submit" :style="{backgroundColor: t('color1')}"
                        @tap="submitVerification">授权并{{verificationTrigger==1?'开始游戏':'领取奖品'}}</button>
                    <button v-else class="submit" :style="{backgroundColor: t('color1')}"
                        @tap="submitVerification">{{verificationTrigger==1?'开始游戏':'领取奖品'}}</button>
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
    import GameStage from './components/GameStage.vue';
    const app = getApp()
    export default {
        components: {
            GameStage
        },
        data() {
            return {
                PRE_URL: app.globalData.pre_url,
                aid: app.globalData.aid,
                session_id: app.globalData.session_id,
                platform: app.globalData.platform,
                randt: '',
                opt: {},
                id: 0,
                ggid: 0,
                uuid: '',
                signature: '',
                levelOptions: [],
                times: 0,
                gameOverDialogOpen: false,
                gameSuccessDialogOpen: false,
                gameId: 0,
                goodsInfo: {},
                shareInfo: {},
                // #ifdef MP-WEIXIN
                videoAd: null,
                videoAdAvailable: false,
                // #endif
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
                countdownTimer: null
            }
        },
        onLoad(opt) {
            const opts = app.getopts(opt);
            this.opt = opts;
            this.id = opts.id;
            this.ggid = opts.ggid;
            this.prepareGame();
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
                pic: sharepic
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
                pic: sharepic
            });
            var query = (sharewxdata.path).split('?')[1] + '&seetype=circle';
            return {
                title: sharewxdata.title,
                imageUrl: sharewxdata.imageUrl,
                query: query
            }
        },
        computed: {
            failDialogHeight() {
                if (this.isEmptyObject(this.goodsInfo)) {
                    return '780rpx';
                } else {
                    return '1040rpx';
                }
            }
        },
        methods: {
            prepareGame() {
                app.post('ApiChallengeBuy/prepareGame', {
                    id: this.id
                }, (res) => {
                    if (res.status != 1) {
                        return app.alert(res.msg, () => {
                            app.goback();
                        });
                    }
                    this.gameId = 0;
                    this.goodsInfo = {};
                    // 设置标题
                    uni.setNavigationBarTitle({
                        title: res.data.name,
                    })
                    // 存储数据
                    this.verificationType = res.data.verification_type;
                    this.verificationTrigger = res.data.verification_trigger;
                    this.wxLogin = res.data.wx_login;
                    this.xycontent = res.data.xycontent;
                    if (this.xycontent == '') {
                        this.readingCompleted = true;
                    }
                    // 既不需要验证也不需要微信授权
                    if (this.verificationTrigger == 2 || (this.verificationType == 0 && (this.wxLogin == 0 || !['wx'].includes(this.platform)))) {
                        this.startGame();
                    } else {
                        this.randt = Date().valueOf();
                        this.verificationDialogOpen = this.verificationTrigger == 1;
                    }
                });
            },
            startGame(options) {
                app.post('ApiChallengeBuy/startGame', {
                    id: this.id,
                    ggid: this.ggid,
                    ...options
                }, (res) => {
                    if (res.status != 1) {
                        return app.alert(res.msg, () => {
                            // 安全验证错误
                            if (res.refresh) {
                                this.prepareGame();
                            } else {
                                app.goback();
                            }
                            
                        });
                    }
                    this.uuid = res.data.uuid;
                    this.levelOptions = res.data.levelOptions;
                    this.signature = res.data.signature.split('').reverse().join('');
                    this.shareInfo = res.data.shareInfo;
                    // 初始化激励视频广告
                    if (res.data.ad.status && res.data.ad.unitId) {
                        this.initliizeAd(res.data.ad.unitId);
                    }
                    this.$nextTick(() => {
                        if (this.$refs.gameStage) {
                            this.$refs.gameStage.startGame();
                        }
                    })
                })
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
                if (this.verificationTrigger == 1) {
                    this.startGame(options);
                } else {
                    this.gotoBuy(options, true);
                }
            },
            initliizeAd(unitId) {
                // 在页面onLoad回调事件中创建激励视频广告实例
                // #ifdef MP-WEIXIN
                if (wx.createRewardedVideoAd) {
                    this.videoAd = wx.createRewardedVideoAd({
                        adUnitId: unitId
                    })
                    this.videoAd.onLoad(() => {
                        this.videoAdAvailable = true;
                    })
                    this.videoAd.onError((err) => {
                        console.error('激励视频广告加载失败', err)
                        this.videoAdAvailable = false;
                    })
                    this.videoAd.onClose((res) => {
                        if (res && res.isEnded) {
                            // 发放奖励
                            app.post('ApiChallengeBuy/grantAdAward', {
                                id: this.id,
                                ggid: this.ggid,
                                uuid: this.uuid,
                                signature: this.signature
                            }, (res) => {
                                if (res.status != 1) {
                                    return app.alert(res.msg);
                                }
                                this.times = res.data.times;
                                app.success(`成功获得 +${res.data.newTimes} 闯关次数`)
                            })
                        }
                    })
                }
                // #endif
            },
            showAd() {
                // 用户触发广告后，显示激励视频广告
                // #ifdef MP-WEIXIN
                if (this.videoAd) {
                    this.videoAd.show().catch(() => {
                        // 失败重试
                        this.videoAd.load()
                            .then(() => this.videoAd.show())
                            .catch(err => {
                                app.error('暂无可用广告')
                            })
                    })
                }
                // #endif
            },
            handleLevelSuccess(level, success) {
                if (success) {
                    app.post('ApiChallengeBuy/passGame', {
                        id: this.id,
                        ggid: this.ggid,
                        uuid: this.uuid,
                        signature: this.signature
                    }, (res) => {
                        if (res.status != 1) {
                            return app.alert(res.msg, () => {
                                app.goback();
                            });
                        }
                        this.gameId = res.data.gameId;
                        this.goodsInfo = res.data.goodsInfo;
                        if (this.$refs.gameStage) {
                            this.$refs.gameStage.stopGame();
                        }
                        this.gameSuccessDialogOpen = true;
                    })
                } else {
                    app.post('ApiChallengeBuy/checkGame', {
                        id: this.id,
                        ggid: this.ggid,
                        uuid: this.uuid,
                        signature: this.signature
                    }, (res) => {
                        if (res.status != 1) {
                            return app.alert(res.msg, () => {
                                app.goback();
                            });
                        }
                        this.signature = res.data.signature.split('').reverse().join('')
                        if (this.$refs.gameStage) {
                            this.$refs.gameStage.continueGame(true, res.data?.levelOption);
                        }
                    })
                }
            },
            handleGameOver() {
                app.post('ApiChallengeBuy/gameOver', {
                    id: this.id,
                    ggid: this.ggid,
                    uuid: this.uuid
                }, (res) => {
                    if (res.status != 1) {
                        return app.alert(res.msg, () => {
                            app.goback();
                        });
                    }
                    this.times = res.data.times;
                    if (res.data.buyable) {
                        this.gameId = res.data.gameId;
                        this.goodsInfo = res.data.goodsInfo;
                    }
                    this.gameOverDialogOpen = true;
                })
            },
            restartGame() {
                this.gameOverDialogOpen = false;
                this.prepareGame();
            },
            gotoBuy(options, verifying) {
                const url =
                    `/pagesM/shop/buy?prodata=${this.goodsInfo.proid},${this.goodsInfo.ggid},1,cb_${this.gameId}`;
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
                        app.goto(url);
                    })
                } else {
                    if ((this.verificationType != 0 || (this.wxLogin && ['wx'].includes(this.platform))) && this.verificationTrigger == 2) {
                        this.randt = Date().valueOf();
                        this.verificationDialogOpen = true;
                    } else {
                        app.goto(url);
                    }
                }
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
    .game-result-dialog {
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
            
            .header {
                flex-shrink: 0;
                width: 100%;
                z-index: 11;
            }

            .content {
                width: 100%;
                margin-top: -80rpx;
                background: #fff;
                border: 24rpx solid #FDD073;
                border-radius: 60rpx;
                padding: 80rpx 40rpx 40rpx 40rpx;
                box-sizing: border-box;
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: 20rpx;

                .title {
                    font-weight: bolder;
                    font-size: 32rpx;
                    color: #000;
                }

                .message {
                    font-size: 28rpx;
                    color: #000;
                    text-align: center;
                }

                .goods {
                    width: 100%;
                    display: flex;
                    flex-direction: row;
                    align-items: stretch;
                    gap: 20rpx;
                    background: #F5EEE4;
                    box-shadow: inset 0px 4rpx 6rpx 2rpx rgba(117, 54, 27, 0.21);
                    border-radius: 34rpx;
                    border: 1px solid rgba(221, 104, 53, 0.4);
                    padding: 40rpx 20rpx;
                    box-sizing: border-box;
                    margin-bottom: 20rpx;

                    .pic {
                        flex-shrink: 0;
                        width: 150rpx;
                        height: 150rpx;
                        background: #fff;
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

                        .prices {
                            width: 100%;
                            display: flex;
                            flex-direction: row;
                            align-items: center;
                            justify-content: space-between;
                            font-size: 24rpx;

                            .origin {
                                text-decoration-line: line-through;
                            }

                            .cost {
                                color: #f00;
                                font-weight: bold;
                            }
                        }
                    }
                }

                .button {
                    width: 80%;
                    border-radius: 54rpx;
                    font-size: 40rpx;
                    color: #fff;
                    box-shadow: 0px 0px 4rpx 2rpx rgba(74, 30, 0, 0.16);

                    &.help,
                    &.buy {
                        background: linear-gradient(141deg, #FDB546 0%, #FE762E 100%);
                    }

                    &.video {
                        background: linear-gradient(141deg, #FDB546 0%, #FEC72E 100%);
                    }

                    &.retry {
                        background: linear-gradient(141deg, #FEEED5 0%, #FFC5A7 100%);
                        color: #FE762E;
                    }
                }
            }
        }
    }

    .verification-dialog {
        position: absolute;
        inset: 0;
        z-index: 21;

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
                    box-sizing: border-box;
                    padding: 10rpx;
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
</style>