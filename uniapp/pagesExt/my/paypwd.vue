<template>
<view class="container">
	<block v-if="isload">
		<form @submit="formSubmit" @reset="formReset">
		<view class="form">
			<view class="form-item" v-if="haspwd==1">
				<text class="label">原密码</text>
				<input type="text" class="input" placeholder="输入您的原密码" placeholder-style="font-size:28rpx;color:#BBBBBB" name="oldpaypwd" value="" password="true"></input>
			</view>
			<view class="form-item">
				<text class="label">新密码</text>
				<input type="text" class="input" placeholder="输入您的新密码" placeholder-style="font-size:28rpx;color:#BBBBBB" name="paypwd" value="" password="true"></input>
			</view>
			<view class="form-item">
				<text class="label">确认新密码</text>
				<input type="text" class="input" placeholder="再次输入新密码" placeholder-style="font-size:28rpx;color:#BBBBBB" name="repaypwd" value="" password="true"></input>
			</view>
      <view class="form-item" v-if="needsms && showcaptcha">
      	<input type="text" class="input" placeholder="请输入图形验证码" placeholder-style="font-size:30rpx;color:#B2B5BE" name="captcha" v-model="captcha"/>
      	<image @tap="regetcaptcha" :src="pre_url+'/?s=/ApiIndex/captcha&aid='+aid+'&session_id='+session_id+'&t='+randt" style="width:180rpx;height:80rpx;margin-top:10rpx"/>
      </view>
      <view class="form-item" v-if="needsms">
      	<input type="text" class="input" placeholder="请输入验证码" placeholder-style="font-size:30rpx;color:#B2B5BE" name="smscode" value=""/>
      	<view class="code" @tap="smscode">{{smsdjs||'获取验证码'}}</view>
      </view>
		</view>
		<view style="width:94%;margin:0 3%;padding:20rpx;color:#BBBBBB">注：用于{{t('余额')}}支付等敏感操作时输入，请妥善保管</view>
		<button class="set-btn" form-type="submit" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}">确 认</button>
		</form>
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
		
      haspwd: 0,

      smsdjs: '',
      tel:'',
      hqing: 0,
      needsms: false,
      captcha:'',
      randt:'',
      showcaptcha:false,
      pre_url:app.globalData.pre_url,
      aid:app.globalData.aid,
      session_id:app.globalData.session_id,
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
		getdata: function () {
			var that = this;
			that.loading = true;
			app.get('ApiMy/paypwd', {type:1}, function (data) {
				that.loading = false;
        if (data.status == 1) {
          that.haspwd = data.haspwd;
          that.needsms = data.needsms || false;
          that.showcaptcha = data.showcaptcha || false;
          if(that.needsms) that.tel = data.tel || '';
          that.loaded();
        }else {
          //弹出提示
          if (data.msg) {
            if (data.url){
              app.alert(data.msg, function() {
              	if (data.url) app.goto(data.url);
              });
            }else{
              app.error(data.msg);
            }
          } else if (data.url) {
          	app.goto(data.url);
          } else {
          	app.alert('您无查看权限');
          }
        }
			});
		},
    formSubmit: function (e) {
      var formdata = e.detail.value;
      if (this.haspwd == 1) {
        if (formdata.oldpaypwd == '') {
          app.alert('请输入原密码');
          return;
        }
      } else {
        formdata.oldpaypwd = '';
      }
      if (formdata.paypwd == '') {
        app.alert('请输入新密码');
        return;
      }
      if (formdata.paypwd.length < 6) {
        app.alert('新密码不小于6位');
        return;
      }
      if (formdata.repaypwd == '') {
        app.alert('请再次输入新密码');
        return;
      }
      if (formdata.paypwd != formdata.repaypwd) {
        app.alert('两次密码不一致');
        return;
      }
	  if (this.showcaptcha && !this.captcha) {
	    app.alert('请先输入图形验证码');
	    return false;
	  }
			app.showLoading('提交中');
      app.post("ApiMy/paypwd", {oldpaypwd: formdata.oldpaypwd,paypwd: formdata.paypwd,smscode:formdata.smscode,needsms:this.needsms}, function (data) {
				app.showLoading(false);
        if (data.status == 1) {
          app.success(data.msg);
          setTimeout(function () {
            app.goback();
          }, 1000);
        } else {
          //弹出提示
          if (data.msg) {
            if (data.url){
              app.alert(data.msg, function() {
              	if (data.url) app.goto(data.url);
              });
            }else{
              app.error(data.msg);
            }
          } else if (data.url) {
          	app.goto(data.url);
          } else {
          	app.alert('您无查看权限');
          }
        }
      });
    },
    smscode: function () {
      var that = this;
      if (that.hqing == 1) return;
      // that.randt = (that.randt || '') + '1';
      if (that.showcaptcha && !that.captcha) {
        app.alert('请先输入图形验证码，再重新点击获取');
        that.hqing = 0;
        return false;
      }
      that.hqing = 1;
      var tel = that.tel;
      if (tel == '') {
        that.hqing = 0;
        app.alert('请先设置个人手机号码', function() {
        	app.goto('/pagesExt/my/settel') 
        });
        return false;
      }
      if (!app.isPhone(tel)) {
        app.alert("手机号码有误，请重填");
        that.hqing = 0;
        return false;
      }
      app.post("ApiIndex/sendsms", {tel: tel, captcha: that.captcha}, function (data) {
        if (data.status != 1) {
          that.hqing = 0;
          if(data.needcaptcha){
            that.showcaptcha = true;
            that.randt = (that.randt || '') + '1';
          }
          app.alert(data.msg);
          return;
        }
        var time = 120;
        var interval1 = setInterval(function () {
          time--;
          if (time < 0) {
            that.smsdjs = '重新获取';
            that.hqing = 0;
            clearInterval(interval1);
          } else if (time >= 0) {
            that.smsdjs = time + '秒';
          }
        }, 1000);
      });
    },
    regetcaptcha: function(){
      this.randt = this.randt + '1';
    }
  }
};
</script>
<style>
.container{overflow: hidden;}
.form{ width:94%;margin:20rpx 3%;border-radius:5px;padding:20rpx 20rpx;padding: 14rpx 3%;background: #FFF;}
.form-item{display:flex;align-items:center;width:100%;border-bottom: 1px #ededed solid;height:100rpx;line-height:100rpx;}
.form-item:last-child{border:0}
.form-item .label{color:#8B8B8B;font-weight:bold;width:200rpx;}
.form-item .input{flex:1;color: #000;}
.set-btn{width: 90%;margin:60rpx 5%;height:96rpx;line-height:96rpx;border-radius:48rpx;color:#FFFFFF;font-weight:bold;}
</style>