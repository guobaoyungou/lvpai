<template>
<view class="container">
	<block v-if="isload">
		<!-- 顶部搜索栏 -->
		<view class="topsearch flex-y-center">
			<view class="f1 flex-y-center">
				<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
				<input :value="keyword" placeholder="输入关键字搜索" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
			</view>
		</view>
		
		<view class="ind_business">
			<view class="ind_buslist" id="datalist">
				<block v-for="(item, index) in datalist" :key="index">
				<view @tap="goto" :data-url="'managebusiness?bid=' + item.id">
					<view class="ind_busbox ">
						<view class="top flex1 flex-row">
							<view class="ind_buspic flex0"><image :src="item.logo" mode="aspectFill"></image></view>
							<view class="flex1">
								<!-- 店铺名称 -->
								<view class="bus_title">{{item.name}}</view>
								<!-- 地区标签 -->
								<view class="bus_area">{{item.province}}{{item.city}}{{item.district}}</view>
								<!-- 创建时间 -->
								<view class="bus_create">创建时间：{{dateFormat(item.createtime)}}</view>
								<!-- 店铺地址 -->
	
							</view>
						</view>
						<view>
							<view class="bus_address flex-y-center">
								<image :src="pre_url+'/static/img/location/map-icon.png'" mode="" style="    width: 30rpx; height: 30rpx; margin-right: 5px;"></image>
								<view>{{item.province}}{{item.city}}{{item.district}}{{item.address}}</view>
							</view>
							<!-- 底部信息栏 -->
							<view class="bus_bottom flex-row">
								<view class="flex-bt" style="width: 50%;">
									<view class="bus_item">销量：{{item.sales}}</view>
									<view class="bus_item">营业额：{{item.order_price_total}}</view>
								</view>
							
<!-- 								<view class="bus_item">门店状态：{{item.status}}</view> -->
								<view class="bus_down" @tap.stop="handleDown(item)" v-if="item.status ==1">下架</view>
								<view class="bus_down" @tap.stop="handleUp(item)" v-if="item.status ==-1">上架</view>
								<view class="bus_down" style="color: red;"  v-if="item.status ==0">审核中</view>
								
							</view>
						</view>
					</view>
				</view>
				</block>
				<nomore v-if="nomore"></nomore>
				<nodata v-if="nodata"></nodata>
			</view>
		</view>

		<!-- 底部添加店铺按钮 -->
		<view class="add-shop-btn" @tap="openAddModal" :style="{background:t('color1')}">
			<text class="add-icon"></text>
			<text class="add-text">添加店铺</text>
		</view>

		<!-- 你原有的日期筛选弹窗（保留不动） -->
		<view v-if="ischooserange" class="popup__container">
			<view class="popup__overlay" @tap.stop="toggleTimeModal"></view>
			<view class="popup__modal">
				<view class="popup__title">
					<view class="headertab">
						<view :class="rangeType==1?'item on':'item'" :style="{color:rangeType==1?t('color1'):''}"  @tap="rangeTypeChange(1)">年份选择</view>
						<view :class="rangeType==2?'item on':'item'" :style="{color:rangeType==2?t('color1'):''}"  @tap="rangeTypeChange(2)">月份选择</view>
						<view :class="rangeType==3?'item on':'item'" :style="{color:rangeType==3?t('color1'):''}"  @tap="rangeTypeChange(3)">日期选择</view>
					</view>
					<image src="/static/img/close.png" class="popup__close" style="width:30rpx;height:30rpx" @tap.stop="toggleTimeModal"/>
				</view>
				<view class="popup__content">
					<view class="year-tab"  v-if="rangeType==1">
						<view class="month-label">年份</view>
						<view>
							<picker class="date" mode="date" :value="year" fields="year"  @change="bindDateChange" :end="curdate" data-field="year">
								<view class="uni-input">{{year?year:'请选择'}}</view>
							</picker>
						</view>
					</view>
					<view class="month-tab"  v-if="rangeType==2">
						<view class="month-label">月份</view>
						<view>
							<picker class="date" mode="date" :value="month" fields="month"  @change="bindDateChange" :end="curdate" data-field="month">
								<view class="uni-input">{{month?month:'请选择'}}</view>
							</picker>
						</view>
					</view>
					<view class="time-tab" v-if="rangeType==3">
						<view class="month-label">日期</view>
						<view class="time-date">
							<picker class="date" mode="date" :value="start_date"  @change="bindDateChange" :end="curdate" data-field="start_date">
								<view class="uni-input">{{start_date?start_date:'开始时间'}}</view>
							</picker>
							<text class="dt">至</text>
							<picker class="date" mode="date" :value="end_date"  @change="bindDateChange" :end="curdate" data-field="end_date">
								<view class="uni-input">{{end_date?end_date:'结束时间'}}</view>
							</picker>
						</view>
					</view>
				</view>
				<view class="popup__bottom">
					<button class="popup_btn btn1" @tap="resetTimeChoose">重 置</button>
					<button class="popup_btn" @tap="confirmTimeChoose" :style="{background:t('color1'),color:'#fff'}">确 定</button>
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

export default {
  data() {
    return {
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,
			pre_url:app.globalData.pre_url,
      field: 'juli',
			order:'asc',
			clist:[],
      datalist: [],
      pagenum: 1,
      nomore: false,
      nodata: false,
      types: "",
      showfilter: "",
			showtype:0,
			buydialogShow:false,
			count:0,
			show_order_price:0,
			show_search:0,//是否显示搜索条件
			ischooserange:false,//营业额日期筛选数据
			rangeType:0,//营业额日期筛选数据
			year:'',//营业额日期筛选数据
			month:'',//营业额日期筛选数据
			start_date:'',//营业额日期筛选数据
			end_date:'',//营业额日期筛选数据
			curdate:'',//营业额日期筛选数据
			choosetime:'',//营业额日期筛选数据
			keyword:'',//搜索关键词
			
			 // 店铺区域筛选数据
			  provinceList: [],
			  provinceIndex:0,
			  province: '',
			  cityList: ['市'],
			  cityIndex:0,
			  city: '',
			  districtList: ['区/县'],
			  districtIndex:0,
			  area: '',
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  onReachBottom: function () {
    if (!this.nodata && !this.nomore) {
      this.pagenum = this.pagenum + 1;
      this.getdata(true);
    }
  },
  methods: {
    getdata: function (loadmore) {
			if(!loadmore){
				this.pagenum = 1;
				this.datalist = [];
			}
      var that = this;
      var pagenum = that.pagenum;
      var keyword = that.keyword;
			that.loading = true;
			that.nodata = false;
			that.nomore = false;
			var rangeType = that.rangeType;
			var year = that.year;
			var month = that.month;
			var start_date = that.start_date;
			var end_date = that.end_date;
      app.post('ApiBusinessHuifuJinjian/tjblist', {
		  pagenum: pagenum,field: that.field,order: that.order,
		  rangeType:rangeType,
		  year:year,
		  month:month,
		  start_date:start_date,
		  end_date:end_date,
		  province:that.province,
		  city:that.city,
		  district:that.district,
		  keyword:keyword,
		  is_areafenhong:1
		  }, function (res) {
        that.loading = false;
		if(res.status ==0){
			app.error(res.msg);
			return;
		}
				uni.stopPullDownRefresh();
        var data = res.data;
				var count =  res.count
				that.count = count
				that.loaded();
        if (pagenum == 1) {
          that.datalist = data;
		  that.show_order_price = res.show_order_price || 0;
		  that.show_search = res.show_search || 0;
          if (data.length == 0) {
            that.nodata = true;
          }
		  if(that.show_search==1){
			  that.getAreadata();
		  }
        }else{
          if (data.length == 0) {
            that.nomore = true;
          } else {
            var datalist = that.datalist;
            var newdata = datalist.concat(data);
            that.datalist = newdata;
          }
        }

      });
    },
	searchConfirm:function(e){
		this.keyword = e.detail.value;
		this.getdata(false);
	},
	toggleTimeModal:function(){
		this.showechart = !this.showechart
		this.ischooserange = !this.ischooserange
		if(this.ischooserange){
			this.range = 5;
		}
		if(!this.rangeType){
			this.rangeType = 1;
		}
	},
	rangeTypeChange:function(rangType){
		this.rangeType = rangType
	},
	bindDateChange:function(e){
		var field = e.currentTarget.dataset.field;
		this[field] = e.detail.value;
		this.choosetime = e.detail.value;
	},
	resetTimeChoose:function(){
		this.year = '';
		this.month = '';
		this.start_date = ''
		this.end_date = ''
		this.range = 1;
		this.ischooserange = false;
		this.rangeType = 0;
		this.getdata()
	},
	confirmTimeChoose:function(){
		this.ischooserange = false;
		this.getdata()
	},
	
	getAreadata: function() {
	      var that = this;
	      that.loading = true;
	      app.get('ApiAgent/getAreaAddress', {province:that.province,city:that.city,area:that.area}, function (res) {
	        that.loading = false;
	        if(res.status == 1) {
	          that.isload = true;
	          // 如果有数据，可以在这里设置
			  that.provinceList = res.province_arr || [];
			  console.log(that.provinceList);
			  that.cityList = res.city_arr || [];
			  that.districtList = res.area_arr || [];
	        } else {
	          app.error(res.msg);
	          return;
	        }
	      });
	    },
	    
	    // 省份选择变化
	    provinceChange: function(e) {
	      this.provinceIndex = e.detail.value;
		  this.province = this.provinceList[this.provinceIndex];
		  this.getAreadata();
	    },
	    
	    // 城市选择变化
	    cityChange: function(e) {
	      this.cityIndex = e.detail.value;
		  this.city = this.cityList[this.cityIndex];
		  this.getAreadata();
	      // 根据选择的城市更新区县列表
	    },
	    
	    // 区县选择变化
	    districtChange: function(e) {
	      this.districtIndex = e.detail.value;
		  this.district = this.districtList[this.districtIndex];
	    },
		 // 查询区域代理信息
		searchArea: function() {
			this.getdata();
		},
		// 下架店铺
		handleDown:function(item){
			var that = this;
			app.confirm('确定下架该店铺吗？',function(){
				app.post('ApiBusiness/setBusinessStatus',{id:item.id,st:-1},function(res){
					if(res.status ==0){
						app.error(res.msg);
						return;
					}
					app.success('下架成功');
					that.getdata();
				})
			})
		},
		// 下架店铺
		handleUp:function(item){
			var that = this;
			app.confirm('确定上架该店铺吗？',function(){
				app.post('ApiBusiness/setBusinessStatus',{id:item.id,st:1},function(res){
					if(res.status ==0){
						app.error(res.msg);
						return;
					}
					app.success('下架成功');
					that.getdata();
				})
			})
		},
		// 打开添加店铺弹窗（可关联你之前写的弹窗组件）
		openAddModal:function(){
			// 这里调用你之前的弹窗打开方法即可
			// this.$refs.addPopup.open()
			uni.navigateTo({url:'apply'})
		},
		//管理店铺
		operateBusiness(){
			
		}
  }
};
</script>

<style>
.toplabel{width: 100%;background: #fff;padding: 30rpx;display:flex;}

/* 顶部搜索栏样式（匹配截图） */
.search-bar{
  display:flex;
  align-items:center;
  background:#fff;
  border-radius:40rpx;
  padding:0 30rpx;
  height:80rpx;
  margin:20rpx 3%;
  box-shadow:0 2rpx 10rpx rgba(0,0,0,0.05);
}
.search-icon{
  font-size:32rpx;
  color:#999;
  margin-right:20rpx;
}
.search-input{
  flex:1;
  font-size:28rpx;
  color:#333;
}
.search-btn{
  width:180rpx;
  height:60rpx;
  line-height:60rpx;
  background:#FF7A00;
  color:#fff;
  border-radius:10rpx;
  font-size:32rpx;
  font-weight:bold;
  margin-left:20rpx;
  border:none;
}

.ind_business {width: 100%;font-size:26rpx;padding:0 24rpx; margin-top: 20rpx;}
.ind_business .ind_busbox{ 
  width:100%;
  background: #fff;
  padding:20rpx;
  overflow: hidden; 
  margin-bottom:20rpx;
  border-radius:16rpx;
  position:relative;
  box-shadow:0 2rpx 8rpx rgba(0,0,0,0.05);
}
.ind_business .ind_buspic{ 
  width:180rpx;
  height:180rpx; 
  margin-right: 28rpx; 
}
.ind_business .ind_buspic image{ 
  width: 100%;
  height:100%;
  border-radius: 8rpx;
  object-fit: cover;
}
.ind_business .bus_title{ 
  font-size: 32rpx; 
  color: #222;
  font-weight:bold;
  line-height:48rpx;
  margin-bottom:10rpx;
}
.ind_business .bus_area{
  display:inline-block;
  background:#FFE8CC;
  color:#FF7A00;
  font-size:24rpx;
  padding:6rpx 20rpx;
  border-radius:8rpx;
  margin-bottom:16rpx;
}
.ind_business .bus_create{
  font-size:24rpx;
  color:#666;
  line-height:40rpx;
  margin-bottom:10rpx;
}
 .ind_busbox .bus_address{
  font-size:24rpx;
  color:#666;
  line-height:40rpx;
 margin: 15rpx 0;
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
}
.ind_business .bus_bottom{
  display:flex;
  align-items:center;
  flex-wrap:wrap;
}
.ind_business .bus_item{
  font-size:24rpx;
  color:#FF4444;
  margin-right:25rpx;
  line-height:40rpx;
}
.ind_business .bus_down{
  font-size:28rpx;
  color:#FFB86C;
  margin-left:auto;
  line-height:40rpx;
}

/* 底部添加店铺按钮 */
.add-shop-btn{
  width:50%;
  height:90rpx;
  line-height:90rpx;
  background:linear-gradient(90deg, #FF7A00, #FF9A3C);
  color:#fff;
  border-radius:16rpx;
  font-size:32rpx;
  font-weight:bold;
  display:flex;
  align-items:center;
  justify-content:center;
  box-shadow:0 4rpx 12rpx rgba(255,122,0,0.3);
  position: fixed;
  left: 25%;
  bottom: 80rpx;
}
.add-icon{
  font-size:36rpx;
  margin-right:10rpx;
}
.add-text{
  font-size:32rpx;
}
.topsearch{width:94%;margin:10rpx 3%;}
.topsearch .f1{height:60rpx;border-radius:30rpx;border:0;background-color:#fff;flex:1}
.topsearch .f1 .img{width:24rpx;height:24rpx;margin-left:10px}
.topsearch .f1 input{height:100%;flex:1;padding:0 20rpx;font-size:28rpx;color:#333;}

.headertab{display: flex;align-items: center;}
.headertab .item{padding-bottom: 10rpx;margin-right: 40rpx;}
.headertab .item.on{font-weight: bold;border-bottom: 2px solid;}
.popup__content{padding: 20rpx 50rpx;line-height: 60rpx;}
.popup__bottom{position: absolute;bottom: 20rpx;width: 80%;left: 10%;color: #fff;display: flex;justify-content: center;}
.popup__bottom .popup_btn{border-radius: 70rpx;color: #fff;width: 260rpx;}
.popup__bottom .popup_btn.btn1{border: 1px solid #c9c9c9;color: #222222;}
.time-date{display: flex;align-items: center;}
.date{width: 200rpx;border-bottom: 1px solid #ededed;}
.time-date .dt{width: 80rpx;text-align: center;}
.month-label{font-weight: bold;font-size: 30rpx;}

/* 搜索区域样式 */
.search-area{background-color:#fff;padding:30rpx;margin-bottom:20rpx;flex: 1;}
.search-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:30rpx;}
.search-title{color:#333;}
.reset-btn{color:#00c389;padding:10rpx 20rpx;border:1px solid #00c389;border-radius:30rpx;}
.region-select{display:flex;justify-content:space-between;margin-bottom:40rpx;}
.region-item{flex:1;margin:0 10rpx;}
.picker-content{height:80rpx;line-height:80rpx;border:1px solid #eee;border-radius:8rpx;text-align:center;position:relative;font-size:22rpx;color:#333;}
.arrow{font-size:24rpx;position:absolute;right:10rpx;color:#999;}
.search-btn{height:88rpx;line-height:88rpx;background:#00c389;width:90%;margin:0 auto;border-radius:8rpx;color:#fff;font-size:32rpx;}

/* 通用flex样式 */
.flex-row{display:flex;}
.flex-y-center{display:flex;align-items:center;}
.flex1{flex:1;}
.flex0{flex:0 0 auto;}
</style>