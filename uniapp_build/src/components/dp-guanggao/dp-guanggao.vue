<template>
<view>
	<block v-if="guanggaotype != 3 && (guanggaopic || (param && param.unitid)) && guanggaostatus=='1' && hasLaunchedad">
		<view class="advert flex-xy-center" :class="param.ggcover=='1'?'advert_cover':''" @touchmove.stop.prevent=" ">
			<view class="advert_module">
        <!-- 图片链接 -->
        <block v-if="guanggaotype=='1'">
          <image class="advert_close_img" @tap="guanggaoClick" :src="pre_url+'/static/img/close2.png'" v-if="guanggaotype=='1' && param.ggcover=='1' && param.ggskip=='1' && param.skiptype!=2" alt=""/>
          <block v-if="param.multiple_pictures && param.gglist && param.gglist.length>0">
            <swiper class="swiper" :indicator-dots="false" autoplay="true" :interval="5000" @change="swiperChange">
            	<block v-for="(item, index) in param.gglist" :key="index">
            		<swiper-item class="swiper-item">
            			<image class="swiper-image" :src="item.image" mode="widthFix" @tap="goto" :data-url="item.url"></image>
            		</swiper-item>
            	</block>
            </swiper>
            <view class="swiper-indicator">
              <block v-for="(item, index) in param.gglist" :key="index">
                <view :class="'indicator-dot'+(swiperIndex==index?' indicator-dot-active':'')"></view>
              </block>
            </view>
          </block>
          <image v-if="!param.multiple_pictures" :src="guanggaopic" @tap="goto" :data-url="guanggaourl" :mode="param.ggcover=='1'?'acceptFill':'widthFix'" class="advert_poster" alt=""/>
        </block>
        <!-- 小程序广告 -->
        <block v-if="guanggaotype=='4'"><dp-wxad :params="param"></dp-wxad></block>
				<view @tap="guanggaoClick" class="advert_close advert_close_bottom flex-xy-center" v-if="(guanggaotype=='1' || guanggaotype=='4') && param.ggcover!='1' && param.ggskip=='1'">
				<!-- <view @tap="guanggaoClick" class="advert_close advert_close_bottom flex-xy-center" v-if="param.ggskip=='1'"> -->
					<image :src="pre_url+'/static/img/close2.png'" alt=""/>
				</view>
			</view>
		</view>
    <!-- 视频 -->
		<view class="advert_video" :class="param.ggcover=='1'?'advert_cover':''" v-if="guanggaotype=='2'">
			<text v-if="guanggaotype=='2' && param.ggcover=='1' && param.ggskip=='1' && param.skiptype!=2" class="advert_close_txt" @tap="guanggaoClick">跳过</text>
			<video style="max-width: 100%; height: 850rpx;" class="dp-guanggao-video" :style="{height:windowHeight+'px',width:'100%'}" :src="guanggaopic" :show-mute-btn="true" :play-btn-position="'center'"
			:object-fit="param.ggcover==1?'cover':''" :controls="false" :autoplay="true" :loop="false" :show-center-play-btn="cpbtn" @ended="playend"></video>
			<view @tap="guanggaoClick" class="advert_close advert_close_top flex-xy-center" v-if="isend">
				<image :src="pre_url+'/static/img/close2.png'" alt=""/>
			</view>
		</view>
		<view @tap="guanggaoClick" class="dp-bottom-close-btn" v-if="(param.showgg=='2' || (param.showgg=='1' && param.ggcover=='1')) && param.ggskip=='1' &&  param.skiptype==2">
			<view class="dp-ggskip-btn" >跳过</view>
		</view>
	</block>
	<!-- #ifdef APP-PLUS -->
	<block v-if='guanggaotype == 3'>
		<ad-interstitial ref="adInterstitial" :adpid="param.adpid" :loadnext="false" v-slot:default="{loading, error}" @load="onadload" @close="onadclose" @error="onaderror">
		  <view v-if="error">{{error}}</view>
		</ad-interstitial>
	</block>
	<!-- #endif -->
</view>
</template>
<script>
	var app = getApp();
	export default {
		data(){
			return {
				guanggaostatus:'1',
				windowHeight:560,
				isend:false,
				cpbtn:false,
        hasLaunchedad:false,
				pre_url:app.globalData.pre_url,
				errMsg:'',
        swiperIndex: 0,
			}
		},
		props: {
			guanggaourl:"",
			guanggaopic:"",
			guanggaotype:{default:'1'},
			param:{ggcover:0,ggskip:0,skiptype:1,cishu:0},
			uniqueId: {default: ''}
		},
		mounted:function(){

			var sysinfo = uni.getSystemInfoSync();
			this.windowHeight = sysinfo.windowHeight;
			if(app.globalData.platform=='h5' || app.globalData.platform=='mp'){
				this.cpbtn = true
			}


      //如果开启了首次启动显示
	  let uniqueId = this.uniqueId ? `dp_guanggao_launched_${this.uniqueId}` : 'dp_guanggao_launched';
      if(this.param && this.param.cishu == 0){
        const isFirstLaunch = uni.getStorageSync(uniqueId);
        if (!isFirstLaunch) {

          // 是首次启动，显示广告
          this.hasLaunchedad = true;
					// #ifdef APP-PLUS
					if(this.guanggaotype == 3){
						this.showAd();
					}
					// #endif
          // 设置已启动标识
          uni.setStorageSync(uniqueId, true);
        }
      } else {
				// #ifdef APP-PLUS
				if(this.guanggaotype == 3){
					this.showAd();
				}
				// #endif
        this.hasLaunchedad = true;
        uni.setStorageSync(uniqueId, false);
      }
      this.autoclose();//播放时长，过时关闭
		},
        computed: {
            imageList() {
                return this.guanggaopic.split(',').filter(item => item != '');
            }
        },


		methods:{
      swiperChange(e) {
        this.swiperIndex = e.detail.current;
      },
			guanggaoClick(){
        this.guanggaostatus='0'
			},


			playend:function(e){
				this.guanggaostatus='0';
				this.isend = true;
			},
			showAd() {
				setTimeout(() => {
					this.$refs.adInterstitial.show();
				},500)
			},
			onadload(e) {},
			onadclose(e) {},
			onaderror(e) {
				this.errMsg = JSON.stringify(e.detail);
			  // 广告加载失败
				uni.showModal({
					title: '错误',
					content: this.errMsg,
					showCancel:false,
					confirmText:'已知晓'
				});
			  
			},
      autoclose:function(type){
        var that = this;
        //播放时长，过时关闭
        if(that.param && that.param.duration && that.param.duration>0){
          var duration = that.param.duration*1000;
          setTimeout(function(){
            that.guanggaoClick();
          },duration)
        }
      }
		}
	}
</script>
<style>
	.advert{
		position: fixed;
		height: 100%;
		width: 100%;
		top: 0;
		left: 0;
		z-index: 2000000;
		background: rgba(0, 0, 0, 0.7);
	}
	.advert_module{
		position: relative;
		width: 100%;
	}
    .swiper {width:90vw;margin:0 5vw;height: 120vw;margin-top: 20rpx;border-radius:20rpx;overflow:hidden}
    .swiper image {width: 100%;height: 120vw;border-radius:20rpx;overflow: hidden;}
    .swiper-indicator {position: absolute;bottom: 120rpx;width: 100%;display: flex;align-items: center;justify-content: center;gap: 20rpx;}
    .swiper-indicator .indicator-dot {width: 16rpx;height: 16rpx;border-radius: 16rpx;background-color: rgba(0, 0, 0, 0.3);}
    .swiper-indicator .indicator-dot.indicator-dot-active {width: 60rpx;background-color: #fff;}
	.advert_cover .advert_module{
		width: 100%;
		height: 100%;
	}
	.advert_poster{
		position: relative;
		width: 85%;
		display: block;
		margin: 0 auto;
	}
	.advert.advert_cover{z-index: 2000000;}
	.advert_cover .advert_poster{
		height: 100%;
	}
	.advert_cover .advert_module .advert_poster{
		width: 100%;height: 100%;
		position: absolute;
		top: 0;
		left: 0;
		width: 100%;
		height: 100%;
	}
	.advert_cover .advert_close_txt{
		position: absolute;
		top: 6rpx;
		right: 6rpx;
		width: 100rpx;
		height: 46rpx;
		background: rgba(0, 0, 0, 0.7);
		color: #ffffff;
		z-index: 2000050;
		border-radius: 30rpx;
		font-size: 22rpx;
		display: flex;
		justify-content: center;
		align-items: center;
	}
	.advert_cover .advert_module .advert_close_img{
		position: absolute;
		top: 6rpx;
		right: 6rpx;
		width: 46rpx;
		height: 46rpx;
		border-radius: 50%;
		z-index: 2000050;
	}
	.advert_close_bottom{
		position: relative;
		border: 1px solid #fff;
		margin-top: 20rpx !important;
	}
	.advert_close_top{
		position: fixed;
		top: 14rpx;
		right: 14rpx;
		background: rgba(0, 0, 0, 0.7);
	}
	.advert_close{
		height: 60rpx;
		width: 60rpx;
		margin: 0 auto;
		border-radius: 100rpx;
	}
	.advert_close image{
		height: 50rpx;
		width: 50rpx;
	}
	
	.advert_video{
		position: fixed;
		height: 100%;
		width: 100%;
		top: 0;
		left: 0;
		z-index: 2000000;
		background: rgba(0, 0, 0, 0.7);
	}
	
	.dp-bottom-close-btn{display: flex;align-items: center;justify-content: center;position: fixed;bottom: 90rpx;width: 100%;	z-index: 2000070;}
	.dp-ggskip-btn{width: 120rpx;color: #fff;background: rgba(0, 0, 0, 0.7);border-radius: 40rpx;text-align: center; padding: 8rpx 20rpx;}
</style>