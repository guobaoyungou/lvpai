<template>
<view class="container">
	<block v-if="isload">
		<view class="qd_head qd_head2 rlbj" style="padding-top:10rpx">

      <!--轮播-->
			<view style="margin:0 0 10rpx 0" v-if="banners">
        <view class="swiper-view" style="padding: 0 14rpx">
          <swiper class="swiper-class" autoplay :interval='3000' circular style="height: 180px">
            <block v-for="(item,index) in banners">
              <swiper-item @tap.stop="goto" :data-url="item.url">
                <view class="swiper-item-img">
                  <image :src="item.pic"></image>
                </view>
              </swiper-item>
            </block>
          </swiper>
        </view>
			</view>

      <!--日历-->
			<view class="calendar" :style="{
          'background-image': bgpic ? 'url(' + bgpic.trim() + ')' : '',
          'background-size': 'cover',
          'background-position': 'center'
        }">
					<uni-calendar 
					:insert="true"
					:lunar="false"
					:start-date="start_date"
					:end-date="end_date"
					:selected='selectedDate'
					:date='d_date'
					:showMonth="false"
					:backColor= "t('color1')"
					:fontColor= "'#fff'"
          @change="xzDay"
          @monthSwitch="xzMonth"
					 />
			</view>
		</view>

    <!--文章-->
		<view class="qd_guize" v-if="article">
			<view class="gztitle" v-if="article.name">{{article.name}}</view>
			<view class="guize_txt" v-if="article.yz==1">
        <dp :pagecontent="article.content" ></dp>
			</view>
		</view>
	</block>
	<loading v-if="loading"></loading>
	<dp-tabbar :opt="opt"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
  <wxxieyi></wxxieyi>
</view>
</template>

<script>
let videoAd = null;
var app = getApp();
import uniCalendar from './uni-calendar/uni-calendar.vue';
export default {
	components: {
		uniCalendar
	},
  data() {
    return {
			opt:{},
			loading:false,
      isload: false,
			pre_url:app.globalData.pre_url,
			start_date:'',
			end_date:'',
			selectedDate:[],//{date: '2022-08-02', info: '已签'}
			nomore:false,
			nodata:false,
      banners:[],
      bgpic:'',
      bgcolor:'',
      article:{},
      monthpic1:'',
      monthpic2:'',
      monthpic3:'',
      monthpic4:'',
      monthpic5:'',
      monthpic6:'',
      monthpic7:'',
      monthpic8:'',
      monthpic9:'',
      monthpic10:'',
      monthpic11:'',
      monthpic12:'',
      date:'',
      d_date:'',
    };
  },
	onReady() {
	},
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    this.date = this.opt.date ? this.opt.date : '';
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
		getdata: function () {
			var that = this;
			that.loading = true;
			app.get('ApiHuodongCalendar/index', {d_date:that.date}, function (res) {
				that.loading = false;
        var data = res.data;
				that.banners = data.banners;
				that.selectedDate = data.selectedDate;
				that.end_date= data.today;
				that.article= data.article;
				that.bgpic= data.bgpic;
				that.d_date= data.d_date;
				that.monthpic1= data.monthpic1 || '';
				that.monthpic2= data.monthpic2 || '';
				that.monthpic3= data.monthpic3 || '';
				that.monthpic4= data.monthpic4 || '';
				that.monthpic5= data.monthpic5 || '';
				that.monthpic6= data.monthpic6 || '';
				that.monthpic7= data.monthpic7 || '';
				that.monthpic8= data.monthpic8 || '';
				that.monthpic9= data.monthpic9 || '';
				that.monthpic10= data.monthpic10 || '';
				that.monthpic11= data.monthpic11 || '';
				that.monthpic12= data.monthpic12 || '';

				that.loaded();
			});
		},
    getMonthAarticle: function (x_month) {
      var that = this;
      that.loading = true;
      app.post('ApiHuodongCalendar/getMonthAarticle', {d_date:x_month}, function (res) {
        that.loading = false;
        var data = res.data;
        that.selectedDate = data.selectedDate;
        that.loaded();
      });
    },
    getDayAarticle: function (x_month) {
      var that = this;
      that.loading = true;
      app.post('ApiHuodongCalendar/getDayAarticle', {d_date:x_month}, function (res) {
        that.loading = false;
        var data = res.data;
        that.article= data.article;
        that.loaded();
      });
    },

    //选择天
    xzDay:function(e){
      console.log('选择天')
      console.log(e)
      console.log(e.fulldate)
      var that = this;

      //切换日历背景
      that.getBgpic(e.month)

      //某天的文章
      that.getDayAarticle(e.fulldate);

      //月的文章红点
      that.getMonthAarticle(e.fulldate);

    },

    //选择月
    xzMonth:function(e){
      console.log('选择月')
      console.log(e)
      var that = this;

      //that.article = {};
      that.bgpic = '';

      //切换日历背景
      that.getBgpic(e.month)

      var year_month  = e.year + '-'+e.month+'-1'

      //月的文章红点
      that.getMonthAarticle(year_month);
    },
    getBgpic:function(month){
        var that = this;
        if(month == 1 ){
          that.bgpic = that.monthpic1;
        }else if(month == 2){
          that.bgpic = that.monthpic2;
        }else if(month == 3){
          that.bgpic = that.monthpic3;
        }else if(month == 4){
          that.bgpic = that.monthpic4;
        }else if(month == 5){
          that.bgpic = that.monthpic5;
        }else if(month == 6){
          that.bgpic = that.monthpic6;
        }else if(month == 7){
          that.bgpic = that.monthpic7;
        }else if(month == 8){
          that.bgpic = that.monthpic8;
        }else if(month == 9){
          that.bgpic = that.monthpic9;
        }else if(month == 10){
          that.bgpic = that.monthpic10;
        }else if(month == 11){
          that.bgpic = that.monthpic11;
        }else if(month == 12){
          that.bgpic = that.monthpic12;
        }else {
          that.bgpic = '';
        }
    }
  }
};
</script>
<style>
page{background:#f4f4f4}
.qd_head{width: 100%;/* height:940rpx; */position: relative;}
.qd_head2 { padding-bottom: 20rpx;background-position: center;background-repeat: no-repeat;background-size:cover;}
.qd_head2 .calendar { width: 96%;margin: 0 2%;}
.qd_guize{width:100%;margin:0;padding-bottom:20rpx}
.qd_guize .gztitle{width:100%;text-align:center;font-size:32rpx;color:#656565;font-weight:bold;height:auto;line-height:60rpx;padding: 0 10rpx}
.guize_txt{box-sizing: border-box;padding:0 30rpx;line-height:42rpx;}
.swiper-item-img{width: 100%;height: 100%;}
.swiper-item-img image{width: 100%;height: 100%;}
::v-deep .uni-calendar__content {
  background: transparent !important;
}
/* 可选：让日期格子也半透明，以便看到背景 */
//::v-deep .uni-calendar__weeks-day,
//::v-deep .uni-calendar__weeks-box {
//  background: rgba(255, 255, 255, 0.7) !important;
//}

</style>