<template>
<view class="container">
  <view v-if="isload" class="head-class" :style="levelset.bgpic?'background:url('+levelset.bgpic+');background-size:100% 100%;':(levelset.indexcolor==1?'background:linear-gradient(180deg,rgba('+t('color1rgb')+',0.3) 0% ,#f6f6f6 100%);':'')">
    <!-- #ifndef H5 -->
    <view :style="{height:menuButtonTop+'px'}"></view>
    <!-- #endif -->
    <view class="nav" :style="'line-height:'+menuButtonHeight+'px'">
      <image @tap="goback()" class="imgback" :src="`${pre_url}/static/img/admin/goback.png`" ></image>
      <view class="nav-title">{{levelname}}</view>
      <view></view>
    </view>
    
    <!-- 会员卡片滑动切片 -->
    <view style="width: 749rpx;margin: 0 auto;">
      <swiper class="level-swiper" :indicator-dots="false" :autoplay="false" previous-margin="40rpx" next-margin="40rpx" :current="selectedLevelIndex" @change="onSwiperChange">
        <swiper-item v-for="(item,index) in aglevelList" :key="index">
          <view class="hero">
            <view class="hero-card" >
              <view class="card-left" :style="item.bgpic?'background:url('+item.bgpic+');background-size:100% 100%;':(levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.2) 0% ,rgba('+t('color1rgb')+',0.8) 100%);':'')">
                
                <view>
                  <view style="display: flex;justify-content: space-between;align-items: center;">
                    <view class="level-name">{{item.name}}</view>
                    <image v-if="item.icon"  :src="item.icon" style="width: 100rpx;height: 100rpx;"></image>
                  </view>
                  <view v-if="item.levelDesc"  @tap="showMsg" :data-msg="item.levelDesc" class="card-desc">{{item.levelDesc || ''}}</view>
                  <view v-if="item.levelDesc2"  @tap="showMsg" :data-msg="item.levelDesc2" class="card-desc">{{item.levelDesc2  || ''}}</view>
                </view>
                <view style="display: flex;justify-content: space-between;align-items: center;">
                  <view class="card-price">

                    <view @tap="showMsg" :data-msg="item.levelBottomDesc" class="price-txt" :style="item.canupstatus ==2?'max-width: 390rpx;':(item.canupstatus ==1?'max-width: 420rpx;':'')" >
                      <image class="price-txt-img" v-if="item.levelBottomPic" :src="item.levelBottomPic" style="width: 30rpx;height: 30rpx;margin-right: 4rpx;"></image>
                      <view  class="price-txt-desc" :style="item.canupstatus ==2?'max-width: 348rpx;':(item.canupstatus ==1?'max-width: 378rpx;':'')"> {{item.levelBottomDesc || ''}}</view>
                    </view>
                  </view>
                  <view  v-if="item.canupstatus " class="upgrade-btn-wc">
                    <block v-if="item.canupstatus == 1 ">
                      
                      <view v-if="item.applytj_reach == 1 " @tap="goto" :data-url="'/pagesD/my/levelup?id='+item.id" class="upgrade-btn" :style="levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.2) 0% ,rgba('+t('color1rgb')+',0.5) 100%);':''">去升级</view>
                      <view v-else class="upgrade-btn" style="background: #9d9d9d;color: #fff;">去升级</view>
                    </block>
                    
                    <view v-if="item.canupstatus == 2 " class="upgrade-btn" :style="levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.2) 0% ,rgba('+t('color1rgb')+',0.5) 100%);':''" @tap="goto" data-url="/pagesM/index/login" data-opentype="redirect">注册/登录</view>
                  </view>
                </view>
              </view>
            </view>
          </view>
        </swiper-item>
      </swiper>
    </view>
    <view style="position: relative;margin-top: 50rpx;">
      <view v-if="maskrulestatus" class="rule">
        <view @tap="changemaskrule"  class="rule-content" :style="levelset.indexcolor==1?'background:linear-gradient(180deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.5) 100% );':''">
          升级规则
        </view>
      </view>
    </view>

    <!-- 购物权益 -->
    <view v-if="rights && rights.length>0" class="section" >
      <view class="section-head" style="justify-content:normal">
        <view class="section-title">购物权益</view>
        <view v-if="rightsmsg" class="section-sub" style="margin-left: 20rpx;color:#AA9C96">{{rightsmsg}}</view>
      </view>
      <view class="rights-grid">
        <block v-for="(item,index) in rights" :key="index">
          <view @tap="gorights" :data-index="index" :data-type="item.type" data-opttype="1" class="right-item">
            <view class="right-icon">
              <image  :src="item.icon" style="width: 100%;height: 100%;"></image>
            </view>
            <view class="right-info">
              <view class="right-name">{{item.name}}</view>
              <view class="right-desc">{{item.desc}}</view>
            </view>
          </view>
        </block>
      </view>
    </view>

    <!-- 升级特权 -->
    <view v-if="privileges && privileges.length>0" class="section">
      <view class="section-head">
        <view class="section-title">升级特权</view>
        <view v-if="privilegesmsg" class="section-sub" style="color:#AA9C96">{{privilegesmsg}}</view>
      </view>
      <view class="privilege-row">
        <block v-for="(item,index) in privileges" :key="index">
          <view @tap="gorights" :data-index="index" :data-type="item.type" data-opttype="2" class="privilege-item" >
            <view class="privilege-icon">
              <image  :src="item.icon" style="width: 100%;height: 100%;"></image>
            </view>
            <view class="privilege-name">{{item.name}}</view>
            <view class="privilege-desc">{{item.desc}}</view>
          </view>
        </block>
      </view>
    </view>

    <!-- 专属优惠券 -->
    <view v-if="coupons && coupons.length>0" class="section coupon-section">
      <view class="section-head">
        <view class="section-title">专属{{t('优惠券')}}</view>
        <view  @tap="goto" :data-url="'/pagesExt/coupon/couponlist?levelid='+selectedLevel.id" class="section-more coupon-more" :style="levelset.indexcolor==1?'color:'+t('color1'):''">查看更多 ></view>
      </view>
      <view class="coupon-list">
        <view class="coupon-item" v-for="(item,index) in coupons" :key="index">
          <view class="coupon-left">
            <view class="coupon-value" :style="levelset.indexcolor==1?'color:'+t('color1'):''">
              <!-- 前缀 -->
              <text  v-if="item.prefix" class="value-symbol">{{item.prefix}}</text>
              <!-- 内容 -->
              <text v-if="item.content"  class="value-num">{{item.content}}</text>
              <text v-if="!item.content && item.type_txt">{{item.type_txt}}</text>
              <!-- 后缀 -->
              <text  v-if="item.suffix" class="value-unit">{{item.suffix}}</text>
            </view>
            <view v-if="item.othermsg" class="value-othermsg">{{item.othermsg}}</view>
            <view v-if="item.othermsg2" class="value-othermsg">{{item.othermsg2}}</view>
          </view>
          <view class="coupon-center">
            <view class="coupon-name" :style="levelset.indexcolor==1?'color:'+t('color1'):''">{{item.name}}</view>
            <view v-if="item.type_txt" class="coupon-desc">{{item.type_txt}}</view>
            <view v-if="item.house_status" class="coupon-desc">一户仅限一次</view>
            <view v-if="item.type!=20" class="coupon-desc">有效期至 {{item.yxqdate}}</view>
            <view v-if="item.bid>0" class="coupon-desc">适用商家：{{item.bname}}</view>
            <view v-if="item.platformname" class="coupon-desc">适用平台：{{item.platformname}}</view>
          </view>
          <view class="coupon-right">
            <view class="coupon-line"></view>
            <view class="coupon-notch top"></view>
            <view class="coupon-notch bottom"></view>
            
            <view v-if="item.neeup" class="coupon-btn" :style="levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.4) 0% ,rgba('+t('color1rgb')+',0.8) 100%);':''">升级可领</view>
            <block v-else>
              <view v-if="item.perlimit > 0 && item.haveget>=item.perlimit" class="coupon-btn" style="background:#9d9d9d">已领取</view>
              <view v-else-if="item.stock<=0" class="coupon-btn" style="background:#9d9d9d">已抢光了</view>
              <block v-else-if="item.canget">
                <block v-if="item.is_birthday_coupon==1 && item.birthday_coupon_status > 0">
                  <view class="coupon-btn" v-if="item.birthday_coupon_status==1" style="background:#9d9d9d">不可领取</view>
                  <view class="coupon-btn" :style="levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.4) 0% ,rgba('+t('color1rgb')+',0.8) 100%);':''" v-else  @tap.stop="goto" :data-url="'/pagesExt/my/setbirthday'" :data-key="index">设置生日</view>
                </block>
                <view v-else-if="item.help_status && item.help_status==1" class="coupon-btn" :style="levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.4) 0% ,rgba('+t('color1rgb')+',0.8) 100%);':''"  @tap.stop="gethelp" :data-id="item.id" :data-key="index">助力领取</view>
                <view v-else class="coupon-btn" :style="levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.4) 0% ,rgba('+t('color1rgb')+',0.8) 100%);':''"  @tap.stop="getcoupon" :data-id="item.id" :data-price="item.price" :data-score="item.score" :data-key="index">{{item.price > 0 ? '购买' : (item.score>0?'兑换':'领取')}}</view>
              </block>
              <view v-else class="coupon-btn" style="background:#9d9d9d">不可领取</view>
            </block>
          </view>
        </view>
      </view>
    </view>

    <view class="bottom-space"></view>
  </view>
  
  <view id="mask-rule" v-if="showmaskrule">
  	<view class="box-rule">
  		<view class="h2">升级规则</view>
  		<view id="close-rule" :style="'background-image:url('+pre_url+'/static/img/dzp/close.png);background-size:100%'" @tap="changemaskrule"></view>
  		<view class="con" style="background-color: #fff;line-height: 40rpx;">
        <block  v-if="selectedLevel">
          <block v-if="selectedLevel.can_apply==1">
            <block v-if="selectedLevel.apply_paymoney>0">
              <view>
                <text v-if="selectedLevel.apply_paytxt">{{selectedLevel.apply_paytxt}}：</text>
                <text v-else>升级费用：</text>
                <text>{{selectedLevel.apply_paymoney}}元</text>
              </view>
              <view v-if="selectedLevel.apply_sendmsg">{{selectedLevel.apply_sendmsg}}</view>
            </block>
            
            <block v-if="selectedLevel.applytj!=''">
              <view>申请条件：{{selectedLevel.applytj}}</view>
            </block>
            
          </block>
          
          <block v-if="selectedLevel.can_up==1 && selectedLevel.up_condition_show == 1">
            <block v-if="selectedLevel.autouptj!=''">
              <view>自动升级条件：{{selectedLevel.autouptj}}</view>
            </block>
          </block>
          <block v-if="selectedLevel.up_give_score && selectedLevel.up_give_score>0">
            <view>升级奖励{{t('积分')}}：{{selectedLevel.up_give_score}}</view>
          </block>
          <block v-if="selectedLevel.up_give_money && selectedLevel.up_give_money>0">
            <view>升级奖励{{t('余额')}}：{{selectedLevel.up_give_money}}</view>
          </block>
          <block v-if="selectedLevel.up_give_commission && selectedLevel.up_give_commission>0">
            <view>升级奖励{{t('佣金')}}：{{selectedLevel.up_give_commission}}</view>
          </block>
          <block v-if="selectedLevel.up_give_parent_money && selectedLevel.up_give_parent_money>0">
            <view>升级奖励上级{{t('佣金')}}：{{selectedLevel.up_give_parent_money}}</view>
            <view style="color: #999;">(下级升到此{{t('会员')}}等级，奖励上级{{t('佣金')}})</view>
          </block>
          <block v-if="selectedLevel.showrulemsg">
            <view>{{selectedLevel.showrulemsg}}</view>
          </block>
          <block v-if="selectedLevel.showexplain">
            <parse :content="selectedLevel.explain" />
          </block>
        </block>
        
  		</view>
  	</view>
  </view>
  
  <view id="mask-rule" v-if="showlevelmsg">
  	<view class="box-rule" style="margin-top: 65%;height: auto;background: #fff;text-align: center;padding: 0;">
      <view id="close-rule" :style="'top:20rpx;background-image:url('+pre_url+'/static/img/close.png);background-size:100%'" @tap="changeshowlevelmsg"></view>
  		<view style="width: 500rpx;margin: 0rpx auto;">
        <view class="reward-content">
          <view style="padding: 100rpx 20rpx;">{{levelmsg}}</view>
        </view>
      </view>
  	</view>
  </view>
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
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,
			pre_url:app.globalData.pre_url,
      
      id:0,
      userlevel: {},
      menuButtonTop: 24,
      menuButtonHeight: 34,
      
      levelset:{
        bgpic:'',
        indexcolor:0,
      },
      selectedLevel:{},
			selectedLevelIndex: 0,
			levelname: '',
			aglevelList: [],
			rights: [],//购物权益
      rightsmsg:'',//购物权益描述
			privileges: [],//升级特权
      privilegesmsg:'',//升级特权描述
			coupons: [],//专属优惠券
      couponsmsg:'',//专属优惠券描述
      
      maskrulestatus:false,//当前等级是否展示升级规则
      showmaskrule:false,//展示升级规则
      showlevelmsg:false,//展示等级权益信息
      levelmsg:'',//等级权益信息
    };
  },
  onReady() {
    this.menuButtonTop = uni.getSystemInfoSync().statusBarHeight;
    // #ifdef MP-WEIXIN || MP-ALIPAY || MP-BAIDU || MP-TOUTIAO || MP-QQ
      const menuButtonInfo = uni.getMenuButtonBoundingClientRect();
      if(menuButtonInfo){
        if(menuButtonInfo.top) this.menuButtonTop = menuButtonInfo.top;
        if(menuButtonInfo.height) this.menuButtonHeight = menuButtonInfo.height;
      }
    // #endif
  },
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    this.id = this.opt.id || 0;
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
		getdata: function () {
			var that = this;
			that.loading = true;
			app.post('ApiMy/levelinfo', {id:that.id}, function (res) {
				that.loading = false;
        if(res.status == 1){
          that.userlevel = res.userlevel;
          if(res.levelset) that.levelset = res.levelset;
          that.aglevelList = res.aglevelList;
          //处理当前会员显示
          that.dealcurrentlevel(res);
          that.loaded();
        }else{
          app.alert(res.msg,function(){
            if(res.url){
              app.goto(res.url,'redirect')
            }else{
              app.goback();
            }
          })
        }
        
			});
		},
    dealcurrentlevel:function(res){//当前会员显示
      var that = this
      var aglevelList = res.aglevelList || [];
      if(res.selectedLevelIndex===0 || res.selectedLevelIndex>0){
        that.selectedLevelIndex = res.selectedLevelIndex;
        if(aglevelList && aglevelList.length>0){
          that.selectedLevel = aglevelList[res.selectedLevelIndex];
          that.levelname = aglevelList[res.selectedLevelIndex]['name'];
          that.maskrulestatus = aglevelList[res.selectedLevelIndex]['maskrulestatus'];
          //处理当前会员权益显示
          that.dealcurrentlevelrights();
        }else{
          that.maskrulestatus = false;
        }
      }else{
        if(aglevelList && aglevelList.length>0){
          if(that.id && that.id>0){
            var len = aglevelList.length;
            for(var i=0;i<len;i++){
              if(aglevelList[i]['id'] == that.id){
                that.selectedLevelIndex = i;
                that.selectedLevel = aglevelList[i] ;
                that.levelname = aglevelList[i]['name'];
                that.maskrulestatus = aglevelList[i]['maskrulestatus'];
                //处理当前会员权益显示
                that.dealcurrentlevelrights();
                break;
              }
            }
          }else{
            that.selectedLevelIndex = 0;
            that.selectedLevel = aglevelList[0] ;
            that.levelname = aglevelList[0]['name'];
            //处理当前会员权益显示
            that.dealcurrentlevelrights();
          }
        }else{
          that.selectedLevelIndex = 0;
          that.selectedLevel = {};
          that.maskrulestatus = false;
          if(that.userlevel){
            that.selectedLevel = that.userlevel;
            //处理当前会员权益显示
            that.dealcurrentlevelrights();
          } 
        }  
      }
    },
    dealcurrentlevelrights:function(){//当前会员权益显示
      var that = this
      var selectedLevel = that.selectedLevel;
      that.rights = selectedLevel['rights'] || [];
      that.rightsmsg = selectedLevel['rightsmsg'] || '';
      that.privileges = selectedLevel['privileges'] || [];
      that.privilegesmsg = selectedLevel['privilegesmsg'] || '';
      that.coupons = selectedLevel['coupons'] || [];
      that.couponsmsg = selectedLevel['couponsmsg'] || '';
      that.maskrulestatus = selectedLevel['maskrulestatus'];
    },
		changemaskrule: function () {
			this.showmaskrule = !this.showmaskrule;
		},
		onSwiperChange: function (e) {
      var that = this;
			that.selectedLevelIndex = e.detail.current;
      that.selectedLevel = that.aglevelList[e.detail.current];
      that.id = that.aglevelList[e.detail.current].id;
			that.levelname = that.aglevelList[e.detail.current].name;
      //处理当前会员权益显示
      that.dealcurrentlevelrights();
		},
		upgrade: function (item) {
			console.log('去升级', item);
		},
    gethelp:function(e){
      var that = this;
      var id = e.currentTarget.dataset.id;
      app.get('ApiCoupon/couponhelp', {cpid: id}, function (res) {
        app.showLoading(false);
        if (res.status == 1) {
          app.goto('/pagesD/coupon/help?cpid='+id+'&chid='+res.chid);
        } else {
          app.error(res.msg);
        }
      });
    },
    gorights:function(e){
      var that = this;
      var index = e.currentTarget.dataset.index;
      var type = e.currentTarget.dataset.type;
      var opttype = e.currentTarget.dataset.opttype;
      if(opttype == 1){
        var rights = that.rights;
        var url = rights[index]['url'] || '';
        var desc = rights[index]['desc'] || '';
      }else{
        var privileges = that.privileges;
        var url = privileges[index]['url'] || '';
        var desc = privileges[index]['desc'] || '';
      }
      
      if(url){
        app.goto(url);
      }else if(desc){
        that.changeshowlevelmsg(desc);
      }
    },
    showMsg:function(e){
      var msg = e.currentTarget.dataset.msg;
      this.changeshowlevelmsg(msg);
    },
    changeshowlevelmsg:function(msg=''){
      var that = this;
      that.levelmsg = msg;
      that.showlevelmsg = !that.showlevelmsg
    }
  }
};
</script>

<style>
page{width: 100%;height: 100%;}
.container {
  width: 100%;
	height: 100%;
}
.head-class{
  width: 100%;
  min-height: 100%;
  background: linear-gradient(180deg, #fbeed8 0%, #fce5d4 26%, #f6f6f6 100%);
}
/* 顶部导航 */
.nav {
	padding: 0rpx 20rpx;
  padding-bottom: 40rpx;
	width: 100%;
	position: relative;
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.imgback{width: 18rpx;height: 32rpx;}
.nav-title {
	font-size: 34rpx;
	color: #000;
	font-weight: bold;
  max-width: 420rpx;
  margin: 0 auto;
  text-align: center;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.rule{position: absolute;top:-30rpx;right: 0;width: 70rpx;text-align: center;background:#fff;border-radius: 12rpx 0 0 12rpx;color: #fff;}
.rule-content{
  width: 70rpx;padding: 20rpx;background:linear-gradient(180deg, #f2974c 0%, #ffc46b 100%);border-radius: 12rpx 0 0 12rpx;
}
.nav-right {
	font-size: 26rpx;
	color: #000;
}
/* 会员卡片滑动切片 */
.level-swiper {
	height: 340rpx;
}
.hero {
	height: 100%;
	padding: 0 10rpx;
	box-sizing: border-box;
}
.hero-card {
	height: 100%;
	box-sizing: border-box;
	border-radius: 24rpx;
	overflow: hidden;
	position: relative;
	display: flex;
	justify-content: space-between;
  background-color: #fff;
}
.card-left {
  padding: 30rpx 36rpx;
  background:linear-gradient(to right,#FFEFC8 0%,#FFBC63 100%);
	flex: 1;
	display: flex;
	flex-direction: column;
	justify-content: space-between;
	z-index: 1;
}
.level-name {
	font-size: 44rpx;
	font-weight: bold;
}
.card-desc {
	margin-top: 12rpx;
	font-size: 26rpx;
	color: #15161A;
  width: 480rpx;
  display:-webkit-box;
  -webkit-box-orient:vertical;
  -webkit-line-clamp:2;
  overflow:hidden;
  word-break: break-all;
}
.card-price {
	display: flex;
	align-items: baseline;
}
.price-txt {
  font-size: 24rpx;
	color: #6E4530;
  display: flex;align-items: center;
}
.card-right {
	display: flex;
	align-items: center;
	justify-content: center;
	margin-left: 20rpx;
  
}
.diamond {
	width: 140rpx;
	height: 140rpx;
	border-radius: 50%;
	background: linear-gradient(135deg, #c9e6ff, #7bbcff);
	display: flex;
	align-items: center;
	justify-content: center;
	box-shadow: 0 8rpx 24rpx rgba(123, 188, 255, 0.35);
}
.diamond-v {
	font-size: 72rpx;
	color: #fff;
	font-weight: bold;
	font-style: italic;
}
.upgrade-btn-wc {
  background-color: #fff;border-radius: 32rpx;overflow: hidden;
}
.upgrade-btn {
  widht:100%;
  line-height: 60rpx;
	padding: 0rpx 32rpx;
	background: #fff;
	color: #58401D;
	font-size: 26rpx;
	font-weight: bold;
  background: linear-gradient(90deg, #fff6e7 0%, #ffdfb2 100%);
}
.swiper-dots {
	display: flex;
	justify-content: center;
	align-items: center;
	margin-top: 20rpx;
}
.swiper-dots .dot {
	width: 12rpx;
	height: 12rpx;
	border-radius: 50%;
	background: rgba(0, 0, 0, 0.15);
	margin: 0 8rpx;
}
.swiper-dots .dot.active {
	width: 28rpx;
	border-radius: 8rpx;
	background: #7bbcff;
}
/* 区块 */
.section {
  width:720rpx;
	margin: 24rpx auto;
	padding: 32rpx 28rpx;
	background: #fff;
	border-radius: 20rpx;
}
.section-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 28rpx;
}
.section-title {
	font-size: 32rpx;
	font-weight: bold;
	color: #333;
}
.section-sub {
	font-size: 24rpx;
	color: #999;
}
.section-more {
	font-size: 24rpx;
	color: #999;
}
/* 购物权益 */
.rights-grid {
	display: flex;
	flex-wrap: wrap;
}
.right-item {
	width: 50%;
	display: flex;
	align-items: center;
	margin-bottom: 32rpx;
}
.right-icon {
	width: 84rpx;
	height: 84rpx;
	border-radius: 50%;
	display: flex;
	align-items: center;
	justify-content: center;
	margin-right: 20rpx;
}
.right-info {
	flex: 1;
	min-width: 0;
}
.right-name {
	font-size: 28rpx;
	color: #3E1D11;
	font-weight: bold;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.right-desc {
	margin-top: 6rpx;
	font-size: 22rpx;
	color: #AA9C96;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
/* 升级特权 */
.privilege-row {
	display: flex;
  flex-wrap: wrap;
}
.privilege-item {
	width: 25%;
	display: flex;
	flex-direction: column;
	align-items: center;
}
.privilege-icon {
	width: 84rpx;
	height: 84rpx;
	border-radius: 50%;
	display: flex;
	align-items: center;
	justify-content: center;
}
.privilege-symbol {
	font-size: 36rpx;
	color: #fff;
	font-weight: bold;
}
.privilege-name {
  width: 100%;
	margin-top: 12rpx;
	font-size: 24rpx;
	color: #3E1D11;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  text-align: center;
}
.privilege-desc {
  width: 100%;
	margin: 6rpx 0;
	font-size: 22rpx;
	color: #AA9C96;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  text-align: center;
}
/* 优惠券 */
.coupon-more {
	color: #FF9C21;
}
.coupon-item {
	display: flex;
	align-items: center;
	margin-bottom: 24rpx;
	border-radius: 20rpx;
	overflow: hidden;
	background: #FDE9CD;
	height: 180rpx;
	position: relative;
}
.coupon-item:last-child {
	margin-bottom: 0;
}
.coupon-left {
	width: 170rpx;
	padding-left: 10rpx;
}
.coupon-value {
	display: flex;
	align-items: baseline;
  justify-content: center;
	color: #FF6F0D;
}
.value-symbol {
	font-size: 28rpx;
	font-weight: bold;
}
.value-num {
	font-size: 60rpx;
	font-weight: bold;
	line-height: 1;
}
.value-unit {
	font-size: 28rpx;
	font-weight: bold;
}
.value-othermsg {
  font-size:22rpx;color:#3E1D11;text-align:center;
}
.coupon-center {
	width: 300rpx;
	padding: 0 16rpx;
}
.coupon-name {
	font-size: 30rpx;
	color: #FF6F0D;
	font-weight: bold;
}
.coupon-desc {
	margin-top: 4rpx;
	font-size: 22rpx;
	color: #3E1D11;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.coupon-right {
	width: 200rpx;
	height: 100%;
	display: flex;
	align-items: center;
	justify-content: center;
	position: relative;
}
.coupon-line {
	position: absolute;
	left: 0;
	top: 30rpx;
	bottom: 30rpx;
	width: 2rpx;
	border-left: 2rpx dashed #ffd8b2;
}
.coupon-notch {
	position: absolute;
	left: -16rpx;
	width: 32rpx;
	height: 32rpx;
	border-radius: 50%;
	background: #fff;
	z-index: 2;
}
.coupon-notch.top {
	top: -16rpx;
}
.coupon-notch.bottom {
	bottom: -16rpx;
}
.coupon-btn {
	position: relative;
	z-index: 1;
	padding: 14rpx 0rpx;
	border-radius: 30rpx;
	background: linear-gradient(270deg, #ff6f0d 0%, #ffb65b 100%);
	color: #fff;
	font-size: 26rpx;
  min-width: 150rpx;
  text-align: center;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
/* 底部按钮 */
.bottom-space {
	height: 40rpx;
}
.bottom-bar {
	position: fixed;
	left: 0;
	right: 0;
	bottom: 0;
  z-index: 10;
	padding: 16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));
	background: #fff;
	box-shadow: 0 -4rpx 12rpx rgba(0, 0, 0, 0.06);
}
.bottom-btn {
	height: 88rpx;
	line-height: 88rpx;
	text-align: center;
	border-radius: 44rpx;
	background: linear-gradient(135deg, #f7d88b, #e8b04c);
	color: #8c5a1e;
	font-size: 32rpx;
	font-weight: bold;
}
.price-txt-img{width: 30rpx;height: 30rpx;margin-right: 10rpx;}
.price-txt-desc{
  max-width:530rpx;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

/*规则弹窗*/
  #mask-rule,#mask {position: fixed;left: 0;top: 0;z-index: 999;width: 100%;height: 100%;background-color: rgba(0, 0, 0, 0.45);}
  #mask-rule .box-rule {position: relative;margin: 0 auto;margin-top:40%;padding-top: 40rpx;width: 600rpx;height: 675rpx;border-radius: 20rpx;background: linear-gradient(to bottom, #FFE0A6 30%, #fff 100%);}
  #mask-rule .box-rule .star {position: absolute;left: 50%;top: -100rpx;margin-left: -130rpx;width: 259rpx;height:87rpx;}
  #mask-rule .box-rule .h2 {width: 100%;text-align: center;line-height: 34rpx;font-size: 34rpx;font-weight: bold;}
  #mask-rule #close-rule {position: absolute;right: 34rpx;top: 38rpx;width: 40rpx;height: 40rpx;}
  #mask-rule .con {overflow: auto;position: relative;margin: 40rpx auto;width: 580rpx;height: 82%;line-height: 48rpx;font-size: 26rpx;padding: 10rpx;border-radius: 8rpx;}
  .reward-content{border-radius: 8rpx;text-align: center;line-height: 40rpx;font-size: 32rpx;color:#212121}
</style>
