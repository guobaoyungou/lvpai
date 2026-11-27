<template>
<view>
	<block v-if="isload">
    <!-- 头部图片 -->
    <view style="width: 100%;">
      <image :src="coupon.help_toppic" mode="widthFix" style="width: 100%;height:auto;"></image>
    </view>
    
    <view style="width: 700rpx;margin: 0px auto;margin-top: 20rpx;">
      <!-- 优惠券信息 -->
      <view class="coupon_wc" :style="{background:'linear-gradient(to right, rgba('+t('color1rgb')+',0.6) 0%,rgba('+t('color1rgb')+',1) 100%)'}">
        <view class="coupon_content">
          <view class="pt_left">
            <view class="pt_left-content">
              <view class="f1" :style="{color:t('color1')}" v-if="coupon.type==1"><text class="t0">￥</text><text class="t1">{{coupon.money}}</text></view>
              <view class="f1" :style="{color:t('color1')}" v-if="coupon.type==10"><text class="t1">{{coupon.discount/10}}</text><text class="t2">折</text></view>
              <view class="f1" :style="{color:t('color1')}" v-if="coupon.type==3"><text class="t1">{{coupon.limit_count}}</text><text class="t2">次</text></view>
              <view class="f1" :style="{color:t('color1')}" v-if="coupon.type==5"><text class="t0">￥</text><text class="t1">{{coupon.money}}</text></view>
              <block v-if="coupon.type!=1 && coupon.type!=10 && coupon.type!=3 && coupon.type!=5">
                <view class="f1" :style="{color:t('color1')}">{{coupon.type_txt}}</view>
              </block>
              <view class="f2" :style="{color:t('color1')}" v-if="coupon.type==1 || coupon.type==10 || coupon.type==4 || coupon.type==5 || coupon.type==10">
                <text v-if="coupon.minprice>0">满{{coupon.minprice}}元可用</text>
                <text v-else>无门槛</text>
              </view>
            </view>
          </view>
          <view style="height: 120rpx;width: 2rpx;margin: 0 5rpx;" :style="{borderLeft:'2rpx dashed '+t('color1')}"></view>
          <view class="pt_right">
            <view class="f1">
              <view class="t1">{{coupon.name}}</view>
              <text class="t2" :style="{background:'rgba('+t('color1rgb')+',0.1)',color:t('color1')}">{{coupon.type_txt}}</text>
              <view class="t4" v-if="coupon.house_status">一户仅限一次</view>
              <view class="t3" v-if="coupon.type!=20" :style="coupon.bid>0?'margin-top:0':'margin-top:10rpx'">有效期至 {{coupon.yxqdate}}</view>
              <view class="t4" v-if="coupon.bid>0">适用商家：{{coupon.bname}}</view>
            </view>
          </view>
        </view>
      </view>
      
      <block v-if="help.self">
        <!-- 助力信息 -->
        <view class="help_wc" :style="{background:'rgba('+t('color1rgb')+',0.1)',border:'2rpx solid '+t('color1')}">
          <view :style="djstime>0 && help.status==1?'padding-bottom:80rpx':''">
            <view style="text-align: center;color:#915C51;">
              <view v-if="help.status == -1" style="color:red;font-size: 36rpx;font-weight: bold;">助力失败</view>
              <view v-else-if="help.status == 2" style="color:#915C51;font-size: 36rpx;font-weight: bold;">助力成功</view>
              <view v-else>
                <text style="font-weight: bold;font-size: 30rpx;margin-right: 10rpx;">{{djstimeformat}}</text>后本轮助力结束
              </view>
            </view>
            <view class="help_list">
              <block v-for="(item,index) in helplist" :key="index">
                <view class="help_item" :style="((index+1)%5)==0?'margin-right:0':''">
                  <view class="help_item_img" :style="{border:'2rpx solid '+t('color1'),color:t('color1')}">
                    <image v-if="item.mid && item.mid>0" :src="item.headimg" style="width: 100%;height: 100%;"></image>
                    <view v-else style="text-align: center;line-height: 106rpx;font-weight: bold;font-size:68rpx;">+</view>
                  </view>
                  <view style="line-height: 60rpx;text-align: center;">
                    <text v-if="item.mid && item.mid>0" :style="{color:t('color1')}">已邀请</text>
                    <text v-else style="color: #999;">待邀请</text>
                  </view>
                </view>
              </block>
              
            </view>
            <view v-if="help.status <2" style="text-align: center;color:#915C51;font-size: 24rpx;">
              已有{{helpnum}}位好友助力，还差{{neednum}}位好友助力即可获得{{t('优惠券')}}
            </view>
          </view>
          
          <view v-if="djstime>0 && help.status == 1" @tap="shareClick" class="share" >
            <view  class="share-content" :style="{background:'linear-gradient(to right, rgba('+t('color1rgb')+',0.6) 0%,rgba('+t('color1rgb')+',1) 100%)'}">
              <image :src="pre_url+'/static/img/shortvideo_share.png'" style="width: 50rpx;height: 50rpx;margin-right: 10rpx;"></image>
              <view>立即邀请好友助力</view>
            </view>
          </view>
          
        </view>
        
        <view v-if="help.launchhelp" @tap="gethelp" class="share2" :style="{background:'linear-gradient(to right, rgba('+t('color1rgb')+',0.6) 0%,rgba('+t('color1rgb')+',1) 100%)'}">
          <view>发起新的助力</view>
        </view>
        <!-- 规则说明 -->
        <view class="help_wc" style="margin-top: 60rpx;" :style="{background:'rgba('+t('color1rgb')+',0.1)',border:'2rpx solid '+t('color1')}">
          <view style="text-align: center;font-size: 30rpx;" :style="{color:t('color1')}">
            规则说明
          </view>
          <view style="margin-top: 20rpx;word-break: break-all;white-space: pre-wrap;">
            {{coupon.help_rule}}
          </view>
        </view>
      </block>
      
      <block v-if="!help.self">
        <view v-if="help.status==1" style="text-align: center;color:#915C51;margin-top:60rpx;">
          <view v-if="djstime<=0" style="color:#915C51;font-size: 36rpx;font-weight: bold;">助力已结束</view>
          <view v-else>
            <text style="font-weight: bold;font-size: 30rpx;margin-right: 10rpx;">{{djstimeformat}}</text>后本轮助力结束
          </view>
        </view>
        <view style="text-align: center;color:#915C51;font-size: 36rpx;font-weight: bold;margin-top:60rpx;">
          <view >{{helpmsg}}</view>
          <view v-if="sendcouponmsg" style="margin-top:20rpx;">
            {{sendcouponmsg}}
          </view>
        </view>
        
        <view v-if="help.status == 1 && djstime>0" @tap="shareClick" class="share2" :style="{background:'linear-gradient(to right, rgba('+t('color1rgb')+',0.6) 0%,rgba('+t('color1rgb')+',1) 100%)'}">
          <image :src="pre_url+'/static/img/shortvideo_share.png'" style="width: 50rpx;height: 50rpx;margin-right: 10rpx;"></image>
          <view>为好友助力</view>
        </view>
        
        <block v-if="help.status == -1 || help.status == 2">
          <view  @tap="gotoindex" class="goindex" :style="{border:'2rpx solid ' + t('color1'),color:t('color1')}">返回首页</view>
        </block>
      </block>
      
      <view style="width: 100%;height: 40rpx;"></view>
    </view>
    
    <block v-if="showcouponpic">
      <view style="width: 100%;height: 100%;background-color: #000;position: fixed;top:0;left: 0;z-index: 10;"></view>
      <view style="width: 100%;height: 100%;position: fixed;top:0;left: 0;z-index: 11;">
        <view style="width: 400rpx;margin: 0 auto;margin-top: 55%;position: relative;">
          <view style="width: 400rpx;height: 400rpx;position: relative;font-size: 30rpx;font-weight: bold;">
            <image :src="pre_url+'/static/img/fenhongzong.png'" style="width: 400rpx;height: 400rpx;"></image>
            <view style="width: 400rpx;text-align: center;line-height: 60rpx;color:#915C51;position: absolute;top:70rpx">
              <view>恭喜您获得</view>
              <view>一张{{t('优惠券')}}</view>
            </view>
            <view @tap="goto" data-url="/pagesExt/coupon/mycoupon" style="border: 2rpx solid #fff;text-align: center;line-height: 80rpx;color:#fff;width:200rpx;border-radius: 10rpx 10rpx;position: absolute;bottom:36rpx;left: 100rpx;">
              确认
            </view>
          </view>
          
          <image @tap="closeShowcouponpic" :src="pre_url+'/static/img/diylight_close.png'" style="width: 50rpx;height: 50rpx;position: absolute;top:-50rpx;right: -30rpx;"></image>
        </view>
      </view>
    </block>
		<view v-if="sharetypevisible" class="popup__container">
			<view class="popup__overlay" @tap.stop="handleClickMask"></view>
			<view class="popup__modal" style="height:320rpx;min-height:320rpx">
				<view class="popup__content">
					<view class="sharetypecontent">
						<!-- #ifdef APP -->
						<view class="f1" @tap="shareapp">
							<image class="img" :src="pre_url+'/static/img/sharefriends.png'"/>
							<text class="t1">分享给好友</text>
						</view>
						<!-- #endif -->
						<!-- #ifdef H5 -->
						<view class="f1" @tap="sharemp" >
							<image class="img" :src="pre_url+'/static/img/sharefriends.png'"/>
							<text class="t1">分享给好友</text>
						</view>
						<!-- #endif -->
						<!-- #ifndef H5 || APP -->
						<button class="f1" open-type="share" v-if="getplatform() != 'h5'">
							<image class="img" :src="pre_url+'/static/img/sharefriends.png'"/>
							<text class="t1">分享给好友</text>
						</button>
						<!-- #endif -->
					</view>
				</view>
			</view>
		</view>
		<view class="posterDialog" v-if="showposter">
			<view class="main">
				<view class="close" @tap="posterDialogClose"><image class="img" :src="pre_url+'/static/img/close.png'"/></view>
				<view class="content">
					<image class="img" :src="posterpic" mode="widthFix" @tap="previewImage" :data-url="posterpic"></image>
				</view>
			</view>
		</view>
	</block>
	<loading v-if="loading"></loading>
	<dp-tabbar :opt="opt"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
</view>
</template>

<script>
var app = getApp();
var interval = null;
export default {
  data() {
    return {
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,
			pre_url:app.globalData.pre_url,
      
      cpid:0,//优惠券ID
      chid:0,//助力表ID
      coupon:{},//优惠券信息
      help:{},//助力记录
      helplist: [],//助力人员列表
      djstime:0,//助力结束倒计时
      djstimeformat:'',
      helpnum:0,//已助力多少人
      neednum:0,//还需要多少人助力
      helpmsg:'',//助力信息
      sendcouponmsg:'',//好友助力后发送的优惠券信息
      showcouponpic:false,//是否展示优惠券弹出图片
      friendhelp:{},//好友助力记录
      
      sharetypevisible: false,
      showposter: false,
      posterpic: ""
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    this.cpid = this.opt.cpid;
    this.chid = this.opt.chid;
		this.getdata();
  },
	onUnload: function () {
		clearInterval(interval);
	},
	onShareAppMessage:function(){
		return this._sharewx({title:this.coupon.help_sharetitle || this.coupon.name,pic:this.coupon.help_sharepic || ''});
	},
	onShareTimeline:function(){
		var sharewxdata = this._sharewx({title:this.coupon.help_sharetitle  || this.coupon.name,pic:this.coupon.help_sharepic || ''});
		var query = (sharewxdata.path).split('?')[1]+'&seetype=circle';
		return {
			title: sharewxdata.title,
			imageUrl: sharewxdata.imageUrl,
			query: query
		}
	},
  methods: {
		getdata: function () {
			var that = this;
      clearInterval(interval);
			that.loading = true;
			app.post('ApiCoupon/couponhelp', {cpid: that.cpid,chid: that.chid}, function (res) {
				that.loading = false;
				if(res.status == 1) {
          var coupon = res.coupon;
          that.coupon = coupon;
          that.chid = res.chid;
          that.help = res.help;
					that.helplist = res.helplist;
          that.helpnum = res.helpnum;
          that.neednum = res.neednum;
          that.helpmsg = res.helpmsg;
          that.sendcouponmsg = res.sendcouponmsg;
          that.showcouponpic = res.showcouponpic;
          that.friendhelp = res.friendhelp;
          that.has
          that.djstime = res.djstime;
          if(that.help && that.help.status == 1 && that.djstime>0){
            that.getdjstime();
            interval =	setInterval(function () {
            	that.getdjstime();
            }, 1000);
          }
					that.loaded({title:that.coupon.help_sharetitle || that.coupon.name,desc:that.coupon.help_sharedesc || '',pic:that.coupon.help_sharepic || ''});
          
          if(res.msg){
            app.success(res.msg);
          }
				}else {
				  if (res.msg) {
				    app.alert(res.msg, function() {
				      if (res.url) app.goto(res.url);
				    });
				  } else if (res.url) {
				    if(res.opentype){
				      app.goto(res.url,res.opentype);
				    }else{
				      app.goto(res.url);
				    }
				  } else {
				    app.alert('您无查看权限');
				  }
				}
			});
		},
    getdjstime: function () {
      var that = this;
      var djstime= that.djstime - 1;
      if (djstime <= 0) {
        var djstimeformat = '00时00分00秒';
      } else {
        var date = Math.floor(djstime / 86400);
        var houer = Math.floor((djstime - date * 86400) / 3600);
        var min = Math.floor((djstime - date * 86400 - houer * 3600) / 60);
        var sec = djstime - date * 86400 - houer * 3600 - min * 60;
        var djstimeformat = (date > 0 ? date + '天' : '') + (houer < 10 ? '0' : '') + houer + '时' + (min < 10 ? '0' : '') + min + '分' + (sec < 10 ? '0' : '') + sec + '秒';
      }
      that.djstimeformat = djstimeformat;
      that.djstime = djstime;
    },
    shareClick: function () {
      this.sharetypevisible = true;
    },
    handleClickMask: function () {
      this.sharetypevisible = false;
    },
    showPoster: function () {
      var that = this;
      that.showposter = true;
      that.sharetypevisible = false;
			app.showLoading('努力生成中');
      app.post('ApiCoupon/getPoster', {proid: that.product.id,chid: that.team.id}, function (data) {
				app.showLoading(false);
        if (data.status == 0) {
          app.alert(data.msg);
        } else {
          that.posterpic = data.poster;
        }
      });
    },
    posterDialogClose: function () {
      this.showposter = false;
    },
    sharemp:function(){
      if(app.globalData.platform == 'mp'){
        var msg = '复制链接成功，或点击右上角发送给好友';
      }else{
        var msg = '复制成功,快去分享吧';
      }
    	let that = this;
    	let shareLink = app.globalData.pre_url +'/h5/'+app.globalData.aid+'.html#/pagesD/coupon/help?scene=cpid_'+that.cpid+'-chid_' + that.chid+'-pid_' + app.globalData.mid;
    	uni.setClipboardData({
    		data: shareLink,
    		success: function() {
    			uni.showToast({
    				title: msg,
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
      this.sharetypevisible = false
    },
		shareapp:function(){
			var that = this;
			uni.showActionSheet({
        itemList: ['发送给微信好友', '分享到微信朋友圈'],
        success: function (res){
					if(res.tapIndex >= 0){
						var scene = 'WXSceneSession';
						if (res.tapIndex == 1) {
							scene = 'WXSenceTimeline';
						}
						var sharedata = {};
						sharedata.provider = 'weixin';
						sharedata.type = 0;
						sharedata.scene = scene;
						sharedata.title = that.product.name;
						//sharedata.summary = app.globalData.initdata.desc;
						sharedata.href = app.globalData.pre_url +'/h5/'+app.globalData.aid+'.html#/pagesD/coupon/help?scene=cpid_'+that.cpid+'-chid_' + that.chid+'-pid_' + app.globalData.mid;
						sharedata.imageUrl = that.product.pic;
						var sharelist = app.globalData.initdata.sharelist;
						if(sharelist){
							for(var i=0;i<sharelist.length;i++){
								if(sharelist[i]['indexurl'] == '/pagesD/coupon/help'){
									sharedata.title = sharelist[i].title;
									sharedata.summary = sharelist[i].desc;
									sharedata.imageUrl = sharelist[i].pic;
									if(sharelist[i].url){
										var sharelink = sharelist[i].url;
										if(sharelink.indexOf('/') === 0){
											sharelink = app.globalData.pre_url +'/h5/'+app.globalData.aid+'.html#'+ sharelink;
										}
										if(app.globalData.mid>0){
											 sharelink += (sharelink.indexOf('?') === -1 ? '?' : '&') + 'pid='+app.globalData.mid;
										}
										sharedata.href = sharelink;
									}
								}
							}
						}
						uni.share(sharedata);
					}
        }
      });
		},
    gotoindex:function(){
      app.goto('/pages/index/index','redirect');
    },
    gethelp:function(e){
    	var that = this;
    	var help = that.help;
    	app.get('ApiCoupon/couponhelp', {cpid: help.cpid,newstatus:1}, function (res) {
    		app.showLoading(false);
    		if (res.status == 1) {
          app.goto('/pagesD/coupon/help?newstatus=1&cpid='+help.cpid+'&chid='+res.chid,'redirect');
    		} else {
    			app.error(res.msg);
    		}
    	});
    },
    closeShowcouponpic:function(){
      this.showcouponpic = !this.showcouponpic;
    }
  }
};
</script>
<style>
  .coupon_wc{height: 200rpx;padding: 14rpx;border-radius: 20rpx 20rpx;overflow: hidden;}
  .coupon_content{background-color: #fff;border-radius: 20rpx 20rpx;overflow: hidden;width: 100%;height: 100%;display: flex;align-items: center;}
  .pt_left{text-align: center;padding: 20rpx ;display:flex;flex-direction:column;align-items:center;justify-content:center}
  .pt_left-content{width:100%;height:100%;margin:30rpx 0;display:flex;flex-direction:column;align-items:center;justify-content:center}
  .pt_left .f1{font-size:40rpx;font-weight:bold;text-align:center;}
  .pt_left .t0{padding-right:0;}
  .pt_left .t1{font-size:60rpx;}
  .pt_left .t2{padding-left:10rpx;}
  .pt_left .f2{font-size:20rpx;color:#4E535B;text-align:center;}
  .pt_right{display:flex;text-align: left;padding: 20rpx;position:relative}
  .pt_right .f1{flex-grow: 1;flex-shrink: 1;}
  .pt_right .f1 .t1{font-size:28rpx;color:#2B2B2B;font-weight:bold;height:60rpx;line-height:60rpx;overflow:hidden}
  .pt_right .f1 .t2{height:36rpx;line-height:36rpx;font-size:20rpx;font-weight:bold;padding:0 16rpx;border-radius:4rpx}
  .pt_right .f1 .t3{font-size:20rpx;color:#999999;height:46rpx;line-height:46rpx;}
  .pt_right .f1 .t4{font-size:20rpx;color:#999999;height:46rpx;line-height:46rpx;max-width: 76%;text-overflow: ellipsis;overflow: hidden;white-space: nowrap;}
  .pt_right .btn{position:absolute;right:16rpx;top:49%;margin-top:-28rpx;border-radius:28rpx;width:150rpx;height:56rpx;line-height:56rpx;color:#fff}
  .pt_right .sygq{position:absolute;right:30rpx;top:50%;margin-top:-50rpx;width:100rpx;height:100rpx;}
  
  .help_wc{margin-top: 20rpx;border-radius: 20rpx 20rpx;padding: 20rpx;position: relative;}
  .help_list{display: flex;flex-wrap:wrap;margin-top: 40rpx;justify-content: center;}
  .help_item{margin-bottom:20rpx ;margin-right: 26rpx;}
  .help_item_img{width:110rpx;height: 110rpx;border-radius: 50% 50%;overflow: hidden;}
  .share{color: #fff;height: 80rpx;line-height: 80rpx;color: #fff;width: 350rpx;border-radius: 80rpx 80rpx;text-align: center;position: absolute;bottom: -40rpx;left: 180rpx;background-color: #fff;overflow: hidden;}
  .share-content{display: flex;align-items: center;justify-content: center;}
  
  .share2{color: #fff;height: 80rpx;line-height: 80rpx;color: #fff;width: 350rpx;margin:0 auto;border-radius: 80rpx 80rpx;text-align: center;display: flex;align-items: center;justify-content: center;margin-top: 60rpx;font-size: 32rpx;}
  .goindex{color: #fff;height: 80rpx;line-height: 80rpx;color: #fff;width: 100%;border-radius: 80rpx 80rpx;text-align: center;margin: 0 auto;margin-top: 60rpx;font-size: 32rpx;}
</style>