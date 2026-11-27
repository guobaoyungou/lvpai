<template>
<view>
	<block v-if="isload">
	<view style="color:red;padding:10rpx 30rpx;margin-top:20rpx" v-if="info.id && info.check_status==2">审核不通过：{{info.reason}}，请修改后再提交</view>
		<view style="color:red;padding:10rpx 30rpx;margin-top:20rpx" v-else-if="info.id && info.check_status==0 && info.status==1">您已提交申请，请等待审核</view>
		<view style="color:red;padding:10rpx 30rpx;margin-top:20rpx" v-else-if="info.id && info.check_status==0">您已提交申请，请等待审核</view>
		<form @submit="subform">
			<view class="apply_box">
				<view class="apply_item">
					<view>{{t('门店')}}名称<text style="color:red"> *</text></view>
					<view class="flex-y-center"><input type="text" name="name" :value="info.name" :placeholder="'请输入'+ t('门店') +'名称'"></input></view>
				</view>
				<view class="apply_item">
					<view style="line-height: 100rpx;">{{t('门店')}}地址<text style="color:red"> *</text></view>
					<view class="flex-y-center">
						<uni-data-picker :localdata="items" :border="false" :placeholder="regiondata || '请选择省市区'" @change="regionchange"></uni-data-picker>
					</view>
				</view>
				<view class="apply_item">
					<view>{{t('门店')}}坐标<text style="color:red"> *</text></view>
					<view class="flex-y-center" @tap="locationSelect" ><input type="text" readonly placeholder="请选择坐标" name="zuobiao" :value="latitude ? latitude+','+longitude:''" ></input></view>
				</view>
				<view class="apply_item">
					<view>详细地址<text style="color:red"> *</text></view>
					<view class="flex-y-center"><input type="text" name="address" :value="address" :placeholder="'请输入详细地址'"></input></view>
				</view>
				<input type="text" hidden="true" style="position: fixed;left: -200%;"  name="latitude" :value="latitude"></input>
				<input type="text" hidden="true" style="position: fixed;left: -200%;" name="longitude" :value="longitude"></input>
				<view class="apply_item">
					<view>联系电话<text style="color:red"> *</text></view>
					<view class="flex-y-center"><input type="text" name="tel" :value="info.tel" placeholder="请填写联系电话"></input></view>
				</view>
			</view>
			<view class="apply_box">
				<view class="apply_item" style="border-bottom:0"><view>{{t('门店')}}图片<text style="color:red"> *</text></view></view>
				<view class="flex" style="flex-wrap:wrap;padding-bottom:20rpx;">
					<view v-for="(item, index) in pic" :key="index" class="layui-imgbox">
						<view class="layui-imgbox-close" @tap="removeimg" :data-index="index" data-field="pic"><image :src="pre_url+'/static/img/ico-del.png'"></image></view>
						<view class="layui-imgbox-img"><image :src="item" @tap="previewImage" :data-url="item" mode="widthFix"></image></view>
					</view>
					<view class="uploadbtn" :style="'background:url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 60rpx;background-size:80rpx 80rpx;background-color:#F3F3F3;'" @tap="uploadimg" data-field="pic" v-if="pic.length==0"></view>
				</view>
				<input type="text" hidden="true" name="pic" :value="pic.join(',')" maxlength="-1"></input>
			</view>
			
    
			<view class="apply_box">
				<view>
					<view class="apply_item" style="border: none;">
						<view>登录账号<text style="color:red"> *</text></view>
						<view class="flex-y-center" >
							<input type="text" name="un" :value="info.un" placeholder="请设置登录账号" autocomplete="off"></input>
						</view>
					</view>
				</view>
				
				<view class="apply_item">
					<view>登录密码<text style="color:red"> *</text></view>
					<view class="flex-y-center"><input type="password" name="pwd" :value="info.pwd" placeholder="请设置登录密码" autocomplete="off"></input></view>
				</view>
				<view class="apply_item">
					<view>确认密码<text style="color:red"> *</text></view>
					<view class="flex-y-center"><input type="password" name="repwd" :value="info.repwd" placeholder="请再次设置登录密码"></input></view>
				</view>
			</view>
			

			<view style="padding:30rpx 0">
				<button v-if="!info.id || info.check_status==2" form-type="submit" class="set-btn" :style="'background:linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'">提交申请
				</button>
			</view>
		</form>
		
	</block>
	
	<gk-city :headtitle="headtitle"	:provincedata="provincedata"	:data="selfData"
	mode="cityPicker"	ref="cityPicker"	@funcvalue="getpickerParentValue"	:pickerSize="4"></gk-city>
	<loading v-if="loading"></loading>
	<dp-tabbar :opt="opt"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
	<wxxieyi></wxxieyi>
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
			pre_url:app.globalData.pre_url,
      info: {},
      bid:0,
      latitude: '',
      longitude: '',
      address:'',
			pic:[],
			items:[],
			regiondata:""
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.bid = this.opt.bid || 0;
		this.getdata();
		var that = this;
		var url = app.globalData.pre_url+'/static/area.json';
		uni.request({
			url: url,
			data: {},
			method: 'GET',
			header: { 'content-type': 'application/json' },
			success: function(res2) {
				that.items = res2.data
				that.selfData = res2.data
			}
		});
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
		getdata: function () {
			var that = this;
			that.loading = true;
			app.get('ApiMendian/apply', {bid:that.bid}, function (res) {
				that.loading = false;
				if (res.status == 2) {
					app.alert(res.msg, function () {
						app.goto('/admin/index/index', 'redirect');
					})
					return;
				}
				uni.setNavigationBarTitle({
					title: that.t('门店') + '入驻'
				});
				that.info = res.info
				if(that.info){
					that.address = res.info.address;
					that.latitude = res.info.latitude;
					that.longitude = res.info.longitude;
					that.pic = res.info.pic ? [res.info.pic] : [];
					if (res.info.province){
						that.regiondata = res.info.province+ ',' + res.info.city+ ',' + res.info.district;
					 } else {
						that.regiondata = ''
					 }
				}
				that.loaded();
			});
		},
    locationSelect: function () {
      var that = this;
      uni.chooseLocation({
        success: function (res) {
          that.info.address = res.name;
					that.info.latitude = res.latitude;
          that.info.longitude = res.longitude;
          that.address = res.name;
          that.latitude = res.latitude;
          that.longitude = res.longitude;
        }
      });
    },
    subform: function (e) {
      var that = this;
      var info = e.detail.value;
      info.latitude = that.latitude;
      info.longitude = that.longitude;
      info.citys = that.regiondata;
      if (info.name == '') {
        app.error('请填写'+that.t('门店')+'名称');
        return false;
      }
      if(!info.citys){
        app.error('请选择'+that.t('门店')+'地址');
        return false;
      }
      if(!info.latitude && !info.longitude){
        app.error('请选择'+that.t('门店')+'坐标');
        return false;
      }
      if (info.tel == '') {
        app.error('请填写联系电话');
        return false;
      }
      if(!app.isPhone(info.tel)){
        return app.error('请填写正确的电话');
      }
      if (info.address == '') {
        app.error('请填写详细地址');
        return false;
      }
      if (info.pic == '') {
        app.error('请上传'+that.t('门店')+'图片');
        return false;
      }
			if (info.un == '') {
				app.error('请填写登录账号');
				return false;
			}
			if (info.pwd == '') {
				app.error('请填写登录密码');
				return false;
			}
			var pwd = info.pwd;
			if (pwd.length < 6) {
				app.error('密码不能小于6位');
				return false;
			}
			if (info.repwd != info.pwd) {
				app.error('两次输入密码不一致');
				return false;
			}
      if (that.info && that.info.id) {
        info.id = that.info.id;
      }
      if(that.info && that.info.apply_uid){
        info.apply_uid = that.info.apply_uid
      }
      app.post("ApiMendian/apply", {info: info,bid:that.bid}, function (res) {
				app.showLoading(false);
				app.error(res.msg);
				if(res.status == 1){
					setTimeout(function () {
						that.getdata();
					}, 1000);
				}else if(that.info.status ==2){
					setTimeout(function () {
						app.goto(app.globalData.indexurl);
					}, 1000);
				}
      });
    },
		uploadimg:function(e){
			var that = this;
			var field= e.currentTarget.dataset.field
			var pics = that[field]
			if(!pics) pics = [];
			app.chooseImage(function(urls){
				for(var i=0;i<urls.length;i++){
					pics.push(urls[i]);
				}
				if(field == 'pic') that.pic = pics;
			},1)
		},
		removeimg:function(e){
			var that = this;
			var index= e.currentTarget.dataset.index
			var field= e.currentTarget.dataset.field
			if(field == 'pic'){
				var pics = that.pic
				pics.splice(index,1);
				that.pic = pics;
			}
		},
		regionchange(e) {
			const value = e.detail.value
			this.regiondata = value[0].text + ',' + value[1].text + ',' + value[2].text
		},
  }
}
</script>
<style>
.apply_box{ padding:2rpx 24rpx 0 24rpx; background: #fff;margin: 24rpx;border-radius: 10rpx}
.apply_item{ line-height: 100rpx; display: flex;justify-content: space-between;border-bottom:1px solid #eee }
.apply_box .apply_item:last-child{ border:none}
.apply_item input{ width: 100%; border: none;color:#111;font-size:28rpx; text-align: right}
.apply_item input::placeholder{ color:#999999}
.apply_item textarea{ width:100%;min-height:200rpx;padding:20rpx 0;border: none;}
.set-btn{width: 90%;margin:0 5%;height:96rpx;line-height:96rpx;border-radius:48rpx;color:#FFFFFF;font-weight:bold;}

.layui-imgbox{margin-right:16rpx;margin-bottom:10rpx;font-size:24rpx;position: relative;}
.layui-imgbox-img{display: block;width:200rpx;height:200rpx;padding:2px;border: #d3d3d3 1px solid;background-color: #f6f6f6;overflow:hidden}
.layui-imgbox-img>image{max-width:100%;}
.uploadbtn{position:relative;height:200rpx;width:200rpx}
</style>