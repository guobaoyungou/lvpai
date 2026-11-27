<template>
  <view class="container">
    <block v-if="isload">
			<view style="color:green;padding:30rpx 30rpx;margin-top:20rpx;background:#fff;margin:0 28rpx;border-radius:8rpx" v-if="info.id">您已提交，请等待客户验收</view>
			
      <form @submit="formSubmit" @reset="formReset">
        <view class="apply_box">
          <!-- 报名自定义字段 -->
          <view v-for="(item, idx) in customFormdata" :key="item.id" class="form-item-wrap" v-if="item.show_form==1">
            <!-- 标题 -->
            <view class="form-item-header">
              <text class="form-label">{{item.val1}}</text>
              <text v-if="item.val3==1" class="required-tag"> *</text>
              <text v-if="item.val13" class="example-tag">参考示例</text>
            </view>

            <!-- 输入框 -->
            <block v-if="item.key=='input'">
              <view class="input-wrap">
                <input type="text" :name="'form'+idx" class="form-input" :value="editorFormdata[idx]" :placeholder="item.val2 || ''" @input="setfield" :data-formidx="'form'+idx"/>
                <image :src="pre_url+'/static/img/dark-scan.png'" mode="aspectFit" style="width: 60rpx; height: 60rpx; margin-top: 10rpx;"  @click="scanMachineCode(idx)" v-if="item.val16"></image>
              </view>
            </block>

            <!-- 多行文本 -->
            <block v-if="item.key=='textarea'">
              <textarea type="textarea" :name="'form'+idx" @input="setfield" :data-formidx="'form'+idx" :placeholder="item.val2 || ''" placeholder-style="font-size:24rpx;color:#999;line-height:36rpx" class="form-textarea" maxlength="-1" :value="editorFormdata[idx]"></textarea>
            </block>

            <!-- 单选框 -->
            <block v-if="item.key=='radio'">
              <radio-group class="form-radio-group" :name="'form'+idx" @change="setfield" :data-formidx="'form'+idx">
                <label v-for="(item1,idx1) in item.val2" :key="idx1" class="radio-item">
                  <radio class="radio" :value="item1" :checked="editorFormdata[idx] === item1"/>{{item1}}
                </label>
              </radio-group>
            </block>

            <!-- 复选框 -->
            <block v-if="item.key=='checkbox'">
              <checkbox-group class="form-checkbox-group" :name="'form'+idx" @change="setfield" :data-idx="idx" :data-formidx="'form'+idx">
                <label v-for="(item1,idx1) in item.val2" :key="idx1" class="checkbox-item">
                  <checkbox class="checkbox" :value="item1" :checked="editorFormdata[idx] && inArray(item1,editorFormdata[idx])"/>{{item1}}
                </label>
              </checkbox-group>
            </block>

            <!-- 普通选择器 -->
            <block v-if="item.key=='selector'">
              <view class="form-picker-wrap">
                <picker mode="selector" :name="'form'+idx" :value="editorFormdata[idx]" :range="item.val2" @change="editorBindPickerChange" :data-idx="idx" :data-formidx="'form'+idx">
                  <view v-if="editorFormdata[idx]"> {{editorFormdata[idx]}}</view>
                  <view v-else style="color: #b2b5be;">请选择</view>
                </picker>
                <text class="iconfont iconjiantou"></text>
              </view>
            </block>

            <!-- 时间选择器 -->
            <block v-if="item.key=='time'">
              <view class="form-picker-wrap">
                <picker mode="time" :name="'form'+idx" :value="editorFormdata[idx] || ''" :start="item.val2[0]" :end="item.val2[1]" @change="editorBindPickerChange" :data-idx="idx" :data-formidx="'form'+idx">
                  <view v-if="editorFormdata[idx]">{{editorFormdata[idx]}}</view>
                  <view v-else style="color: #b2b5be;">请选择</view>
                </picker>
                <text class="iconfont iconjiantou"></text>
              </view>
            </block>

            <!-- 日期选择器 -->
            <block v-if="item.key=='date'">
              <view class="form-picker-wrap">
                <picker mode="date" :name="'form'+idx" :value="editorFormdata[idx] || ''" :start="item.val2[0]" :end="item.val2[1]" @change="editorBindPickerChange" :data-idx="idx" :data-formidx="'form'+idx">
                  <view v-if="editorFormdata[idx]">{{editorFormdata[idx]}}</view>
                  <view v-else style="color: #b2b5be;">请选择</view>
                </picker>
                <text class="iconfont iconjiantou"></text>
              </view>
            </block>

            <!-- 年份选择器 -->
            <block v-if="item.key=='year'">
              <view class="form-picker-wrap">
                <picker :name="'form'+idx"  :value="editorFormdata[idx]"  :start="item.val2[0]" :end="item.val2[1]" @change="yearChange" :range="yearList" :data-idx="idx" :data-formidx="'form'+idx">
                  <view v-if="editorFormdata[idx]">{{editorFormdata[idx]}}</view>
                  <view v-else style="color: #b2b5be;">请选择</view>
                </picker>
                <text class="iconfont iconjiantou"></text>
              </view>
            </block>

            <!-- 省市区选择 -->
            <block v-if="item.key=='region'">
              <uni-data-picker style="flex:1" :localdata="items" popup-title="请选择省市区" :placeholder="editorFormdata[idx] || '请选择省市区'" @change="onchange($event,idx)"></uni-data-picker>
            </block>

            <!-- 单张上传 -->
            <block v-if="item.key=='upload'">
              <input type="text" style="display:none" :name="'form'+idx" :value="editorFormdata[idx]"/>
              <view class="form-upload-wrap">
                <view v-if="editorFormdata[idx]" class="layui-imgbox">
                  <view class="layui-imgbox-close" @tap="removeimg" :data-idx="idx" :data-formidx="'form'+idx">
                    <image :src="pre_url+'/static/img/ico-del.png'" mode="widthFix" />
                  </view>
                  <view class="layui-imgbox-img">
                    <image :src="editorFormdata[idx]" @click="previewImage" :data-url="editorFormdata[idx]" mode="widthFix" />
                  </view>
                </view>
                <view v-else class="uploadbtn" :style="'background:url('+pre_url+'/static/img/shaitu_icon.png) no-repeat center;background-size:80rpx 80rpx;background-color:#F3F3F3;'" @click="uploadpic" :data-formidx="'form'+idx" :data-idx="idx"></view>
              </view>
            </block>
            
            <!-- 多张上传 -->
            <block v-if="item.key=='upload_pics'">
              <view class="form-upload-multi-wrap">
                <view v-for="(item2, index2) in editorFormdata[idx] || []" :key="index2" class="layui-imgbox">
                  <view class="layui-imgbox-close" @tap="removeimg" :data-index="index2" data-type="pics" :data-idx="idx" :data-formidx="'form'+idx">
                    <image :src="pre_url+'/static/img/ico-del.png'" mode="widthFix" />
                  </view>
                  <view class="layui-imgbox-img">
                    <image :src="item2" @tap="previewImage" :data-url="item2" mode="widthFix" />
                  </view>
                </view>
                <view class="uploadbtn" :style="'background:url('+pre_url+'/static/img/shaitu_icon.png) no-repeat center;background-size:80rpx 80rpx;background-color:#F3F3F3;'" @click="uploadpic" :data-idx="idx" :data-formidx="'form'+idx" data-type="pics"></view>
              </view>
            </block>
						
						<block v-if="item.key=='upload_video'">
							<input type="text" style="display:none" :name="'form'+idx" :value="editorFormdata[idx]"/>
							<view class="form-upload-wrap">
								<view v-if="editorFormdata[idx]" class="layui-videobox">
									<view class="layui-imgbox-close" @tap="removeimg" :data-idx="idx" :data-formidx="'form'+idx">
										<image :src="pre_url+'/static/img/ico-del.png'" mode="widthFix" />
									</view>
									<view class="layui-imgbox-img" style="padding:0; background:#000; display:flex; align-items:center; justify-content:center;">
										<video :src="editorFormdata[idx]" style="width:100%; height:100%; object-fit:cover;" />
									</view>
								</view>
								<view v-else class="uploadbtn" @click="upVideo" :data-idx="idx" :data-formidx="'form'+idx" :style="'background:url('+pre_url+'/static/img/shaitu_icon.png) no-repeat center;background-size:80rpx 80rpx;background-color:#F3F3F3;'"></view>
								<view v-if="item.val2" style="color:#999; font-size:24rpx; padding-left:10rpx;">{{item.val2}}</view>
							</view>
						</block>

            <!-- 示例图片-->
            <view v-if="item.val13" class="example-img-box" @tap="previewExampleImg(item.val13)">
              <image :src="item.val13" mode="widthFix" class="example-img" lazy-load />
            </view>
          </view>
          <!-- 报名自定义字段 end -->
        </view>
        <button class="form-submit-btn" form-type="submit" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}" v-if="!info.id">提交验收</button>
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
      opt: {},
      loading: false,
      isload: false,
      customFormdata:[],
      editorFormdata:[],
			info:[],
      items: [],
      yearList:[],
      pre_url: app.globalData.pre_url,
    }
  },
onLoad: function(opt) {
    this.opt = app.getopts(opt);
    this.getdata();
  },
  methods: {
    getdata: function() {
      var that = this;
      that.loading = true;
      app.get('ApiYuyueWorker/yanshoutmpl', {id:that.opt.id,orderid:that.opt.orderid,c:that.opt.c}, function(res) {
        that.loading = false;
        if (res.status == 0) {
          app.error(res.msg);
          setTimeout(function() {
            app.goto(res.redirect_url);
          }, 3000);
          return;
        }
				that.info = res.info;
				that.customFormdata = res.form.content || [];
        //初始化回显内容长度对齐
				if(!app.isEmpty(res.data)){
					that.editorFormdata = res.data
				}else{
					that.editorFormdata = new Array(res.form.length).fill(null);
				}
        //生成年份
        var year = [];
        for (var i = 0; i < that.customFormdata.length; i++) {
          if (that.customFormdata[i].key == 'year') {
            for (var j = that.customFormdata[i].val2[0]; j <= that.customFormdata[i].val2[1]; j++) {
              year.push(j);
            }
          }
        }
        that.yearList = year.reverse();

        // 省市区数据
        uni.request({
          url: that.pre_url + '/static/area.json',
          method: 'GET',
          success: function(res2) {
            that.items = res2.data;
          }
        });

        uni.setNavigationBarTitle({ title: res.data.name });
        that.loaded();
      });
    },
    setfield: function(e) {
      var field = e.currentTarget.dataset.formidx;
      var idx = parseInt(field.replace('form', ''), 10);
      var value = e.detail.value;
      this.$set(this.editorFormdata, idx, value);
    },
    editorBindPickerChange: function(e) {
      var idx = e.currentTarget.dataset.idx;
      var item = this.customFormdata[idx];
      var value = e.detail.value;

      if (item.key === 'selector') {
				this.$set(this.editorFormdata, idx, item.val2[value]);
      } else if (item.key === 'time' || item.key === 'date') {
        this.$set(this.editorFormdata, idx, value); //存字符串
      }
    },
    onchange: function(e, idx) {
      var text = e.detail.value.map(function(v) {
        return v.text;
      }).join(',');
      this.$set(this.editorFormdata, idx, text);
    },
    previewImage: function(e) {
      uni.previewImage({ urls: [e.currentTarget.dataset.url] });
    },
		uploadpic: function(e) {
		  var that = this;
		  var idx = e.currentTarget.dataset.idx;
		  var type = e.currentTarget.dataset.type;
		
		  app.chooseImage(function(data) {
		    if (type === 'pics') {
		      var current = that.editorFormdata[idx] || [];
		      var newPics = current.concat(data);
		      that.$set(that.editorFormdata, idx, newPics);
		    } else {
		      that.$set(that.editorFormdata, idx, data[0]);
		    }
		  }, 8);
		},
    removeimg: function(e) {
      var that = this;
      var idx = e.currentTarget.dataset.idx;
      var type = e.currentTarget.dataset.type;
    
      if (type === 'pics') {
        var index = e.currentTarget.dataset.index;
        var current = that.editorFormdata[idx] || [];
        var newPics = current.slice();
        newPics.splice(index, 1);
        that.$set(that.editorFormdata, idx, newPics);
      } else {
        that.$set(that.editorFormdata, idx, '');
      }
    },
    formSubmit: function(e) {
			var that = this;
      var customFormdata = that.customFormdata;
      var editorFormdata = that.editorFormdata;

      // 验证必填项
      for (var i = 0; i < customFormdata.length; i++) {
        var field = customFormdata[i];
        var value = editorFormdata[i];
        if(field.show_form == 0) continue; //隐藏表单不验证必填项
        if (field.val3 == '1') {
          var isEmpty = false;
          if (field.key === 'checkbox' || field.key === 'upload_pics') {
            isEmpty = !Array.isArray(value) || value.length === 0;
          } else if (['input', 'textarea', 'radio', 'selector', 'time', 'date', 'year', 'upload'].indexOf(field.key) !== -1) {
            isEmpty = value === null || value === undefined || value === '';
          } else if (field.key === 'region') {
            isEmpty = !value || value === '';
          }

          if (isEmpty) {
            app.alert(field.val1 + ' 必填');
            return;
          }
        }

        // 格式校验
        if (field.key === 'input' && field.val4 && value) {
          if (field.val4 === '2' && !app.isPhone(value)) {
            app.alert(field.val1 + ' 格式错误');
            return;
          }
          if (field.val4 === '3' && !/(^\d{15}$)|(^\d{18}$)|(^\d{17}(\d|X|x)$)/.test(value)) {
            app.alert(field.val1 + ' 格式错误');
            return;
          }
          if (field.val4 === '4' && !/^(.+)@(.+)$/.test(value)) {
            app.alert(field.val1 + ' 格式错误');
            return;
          }
        }
      }
	
      //提交数据
      var submitData = [];
      for (var i = 0; i < customFormdata.length; i++) {
        var field = customFormdata[i];
        var value = editorFormdata[i];
        if (field.key === 'selector' && typeof value === 'number') {
          value = field.val2[value] || '';
        }
        submitData.push(value);
      }

			app.showLoading('提交中');
			app.post("ApiYuyueWorker/yanshouSubmit",{id:that.opt.id,orderid:that.opt.orderid,data:submitData,machine_code: that.machineCode,user_machine_photo: that.userMachinePhoto,agreement_photo: that.agreementPhoto,notice_photo: that.noticePhoto,full_video: that.fullVideo}, function (data) {
			app.showLoading(false);
			 if (data.status == 1) {
				 app.success(data.msg);
				 setTimeout(function () {
				   app.goback(true);
				 }, 1000);
			 } else {
				 app.error(data.msg);
			 }
			});
    },
    formReset: function() {
      this.editorFormdata = new Array(this.customFormdata.length).fill(null);
    },
    inArray: function(search, array) {
      if (!array) return false;
      return Array.isArray(array) ? array.indexOf(search) !== -1 : array === search;
    },
    yearChange: function(e) {
      var idx = e.currentTarget.dataset.idx;
      var value = this.yearList[e.detail.value];
      this.$set(this.editorFormdata, idx, value);
    },
		getCurrentYearIndex: function() {
		  var currentYear = new Date().getFullYear().toString();
		  return this.yearList.indexOf(currentYear);
		},
		scanMachineCode: function(idx) {
			var that = this;
			if (app.globalData.platform == 'h5') {
				app.alert('请使用微信扫一扫功能');
				return;
			} else if (app.globalData.platform == 'mp') {
				var jweixin = require('jweixin-module');
				jweixin.ready(function () {
					jweixin.scanQRCode({
						needResult: 1,
						scanType: ["qrCode", "barCode"],
						success: function (res) {
							var content = res.resultStr; // 微信小程序返回 resultStr
							if(content.indexOf(',') > 0){
								content = content.split(',')[1];
							}
							that.$set(that.editorFormdata, idx, content);
						},
						fail: function(err) {
							console.log('扫码失败', err);
						}
					});
				});
			} else {
				// App 或其他平台
				uni.scanCode({
					success: function (res) {
						var content = res.result;
						that.$set(that.editorFormdata, idx, content);
					},
					fail: function(err) {
						console.log('扫码失败', err);
					}
				});
			}
		},
		_uploadVideoToServer(callback) {
			uni.chooseVideo({
				sourceType: ['album', 'camera'],
				maxDuration: 60,
				success: function(res) {
					var tempFilePath = res.tempFilePath;
					app.showLoading('上传中');
					uni.uploadFile({
						url: app.globalData.baseurl + 'ApiImageupload/uploadImg/aid/' + app.globalData.aid + '/platform/' + app.globalData.platform + '/session_id/' + app.globalData.session_id,
						filePath: tempFilePath,
						name: 'file',
						success: function(uploadRes) {
							app.showLoading(false);
							var data = JSON.parse(uploadRes.data);
							if (data.status == 1) {
								// 上传成功，通过回调返回 URL
								callback && callback(data.url);
							} else {
								app.alert(data.msg);
							}
						},
						fail: function(err) {
							app.showLoading(false);
							app.alert(err.errMsg);
						}
					});
				},
				fail: function(err) {
					console.log(err);
				}
			});
		},
		upVideo: function(e) {
			var that = this;
			var idx = e.currentTarget.dataset.idx;
			var formidx = e.currentTarget.dataset.formidx;
			// 调用通用上传
			that._uploadVideoToServer(function(url) {
				// 更新 editorFormdata 数组
				that.$set(that.editorFormdata, idx, url);
			});
		},
		uploadVideo(field) {
			var that = this;
			that._uploadVideoToServer(function(url) {
				that[field] = url;
			});
		},
		uploadImage(field) {
			var that = this;
			app.chooseImage(function(urls) {
				// urls 是已上传返回的网络图片地址数组
				if (urls && urls.length > 0) {
					that[field] = urls[0];
				}
			}, 1); // 限制选择1张
		},
		removeField(field) {
			this[field] = '';
		},
  }
}
</script>

<style>
.container {min-height: 100vh;background-color: #f5f5f5;padding-bottom: 120rpx;}
.apply_box {background: #fff;margin: 24rpx;border-radius: 16rpx;padding: 32rpx 24rpx;}
.form-item-wrap {margin-bottom: 32rpx;}
.form-item-wrap:last-child {margin-bottom: 0;}
.form-item-header {display: flex;align-items: center;gap: 8rpx;margin-bottom: 16rpx;flex-wrap: wrap;}
.form-label {font-size: 28rpx;color: #333;font-weight: 500;}
.required-tag {font-size: 28rpx;color: #ff4757;}
.example-tag {font-size: 20rpx;color: #007aff;background: #e8f4ff;padding: 4rpx 12rpx;border-radius: 20rpx;margin-left: 10rpx;}
.input-wrap {height: 88rpx;line-height: 88rpx;background: #fff;border: 1px solid #e5e5e5;border-radius: 10rpx;box-sizing: border-box;padding: 0 20rpx;display: flex;}
.form-input { width: 100%;height: 100%;font-size: 28rpx;color: #333;padding: 0;margin: 0;line-height: 88rpx;background: transparent;border: none;outline: none;box-sizing: border-box;}
.form-input::placeholder {color: #999;font-size: 26rpx;line-height: 88rpx;}
.form-textarea {width: 100%;min-height: 180rpx;background: #fff;border: 1px solid #e5e5e5;border-radius: 10rpx;padding: 24rpx 20rpx;font-size: 28rpx;color: #333;line-height: 36rpx;box-sizing: border-box;resize: none;outline: none;}
.form-picker-wrap {height: 88rpx;line-height: 88rpx;background: #fff;border: 1px solid #e5e5e5;border-radius: 10rpx;box-sizing: border-box;position: relative;padding: 0 20rpx;}
.form-picker-wrap .iconjiantou{position: absolute;right: 18rpx;top: 50%;transform: translateY(-50%) rotate(90deg);font-size: 30rpx;color: #999;}
.iconjiantou {font-size: 24rpx;color: #999;margin-left: 10rpx;}
.form-radio-group, .form-checkbox-group {display: flex;flex-wrap: wrap;gap: 32rpx;padding: 12rpx 0;}
.radio-item, .checkbox-item {display: flex;align-items: center;gap: 8rpx;font-size: 28rpx;color: #333;}
radio, checkbox {transform: scale(0.8);}
.upload-img-box {position: relative;width: 200rpx;height: 200rpx;}
.upload-img {width: 100%;height: 100%;border-radius: 8rpx;}
.img-close {position: absolute;top: -12rpx;right: -12rpx;width: 40rpx;height: 40rpx;background: #ff4757;border-radius: 50%;display: flex;align-items: center;justify-content: center;z-index: 2;}
.img-close image {width: 24rpx;height: 24rpx;}
.upload-btn {width: 200rpx;height: 200rpx;background: #f8f8f8;border: 1px dashed #e5e5e5;border-radius: 8rpx;display: flex;align-items: center;justify-content: center;}
.upload-icon {width: 80rpx;height: 80rpx;}

.example-img-box {margin-top: 12rpx;padding: 5rpx;background: #fff;border: 1px solid #eee;border-radius: 10rpx;box-shadow: 0 2rpx 8rpx rgba(0,0,0,0.03);box-sizing: border-box;}
.example-img {width: auto;height: auto;border-radius: 8rpx;display: block;margin: 0 auto;flex-shrink: 0;}
.form-submit-btn {width: 90%;margin: 0 5%;height: 96rpx;line-height: 96rpx;border-radius: 48rpx;font-size: 32rpx;font-weight: 500;color: #fff;margin-top: 20rpx;}

.layui-imgbox {position: relative;width: 200rpx;height: 200rpx;margin-right: 10rpx;margin-bottom: 10rpx;}
.layui-imgbox-img {display: block;width: 100%;height: 100%;padding: 2rpx;border: 1px solid #d3d3d3;background-color: #f6f6f6;border-radius: 8rpx;overflow: hidden;}
.layui-imgbox-img image {width: 100%;height: 100%;display: block;}
.layui-imgbox-close {position: absolute;top: -12rpx;right: -12rpx;width: 32rpx;height: 32rpx;border-radius: 50%;display: flex;align-items: center;justify-content: center;z-index: 2;}
.layui-imgbox-close image {width: 100%;height: 100%;}

.layui-videobox {position: relative;width: 100%;height: 350rpx;margin-right: 10rpx;margin-bottom: 10rpx;}
.uploadbtn {width: 200rpx;height: 200rpx;background: #f3f3f3;border: 1px dashed #e5e5e5;border-radius: 8rpx;display: flex;align-items: center;justify-content: center;}
.form-upload-wrap,
.form-upload-multi-wrap {display: flex;flex-wrap: wrap;gap: 10rpx;padding: 12rpx 0;}
</style>