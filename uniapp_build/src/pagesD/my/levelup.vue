<template>
<view class="container">
  <view v-if="isload" class="head-class" :style="levelset.bgpic?'background:url('+levelset.bgpic+');background-size:100% 100%':(levelset.indexcolor==1?'background:linear-gradient(180deg,rgba('+t('color1rgb')+',0.3) 0% ,rgba('+t('color1rgb')+',0.1) 100%);':'')">
      <!-- 顶部导航 -->
      <!-- #ifndef H5 -->
      <view :style="{height:menuButtonTop+'px'}"></view>
      <!-- #endif -->
      <view class="nav" :style="'line-height:'+menuButtonHeight+'px'">
        <image @tap="goback()" class="imgback" :src="`${pre_url}/static/img/admin/goback.png`" ></image>
        <view class="nav-title">{{title}}</view>
        <view></view>
      </view>
      <view :style="'min-height:calc(100% - '+contentTop+'px);display: flex; flex-direction: column;'">
        <!-- 用户信息 -->
        <view class="user-box">
          <image class="user-avatar" :src="userinfo.headimg"></image>
          <view class="user-info">
            <view class="user-name">
              <view class="name" >{{userinfo.nickname || ''}}</view>
              <view v-if="userlevel.name" class="level-tag-wc" >
                <view class="level-tag" :style="levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.8) 0% ,rgba('+t('color1rgb')+',0.5) 100%);':''">
                  <image v-if="userlevel.icon"  :src="userlevel.icon" style="width: 20rpx;height: 20rpx;margin-right: 10rpx;"></image>
                  <view class="level-name">{{userlevel.name}}</view>
                </view>
              </view>
            </view>
            <view v-if="userinfo.levelendtimeDesc" class="user-date">{{userinfo.levelendtimeDesc}}</view>
          </view>
        </view>
        
        <!-- 内容背景色 -->
        <view class="content-wc" :style="levelset.indexcolor==1?'background: #fff;':''" >
          <!-- 主体内容#e6e6e6 100%-->
          <view class="content" :style="levelset.indexcolor==1?'background:linear-gradient(180deg,rgba('+t('color1rgb')+',0.1) 0% ,#e6e6e6 100%);':''">
            <form @submit="formSubmit">
              <!-- 输入验证码升级 -->
              <block v-if="type =='ycode'">
                <view style="width: 100%;clear: both;height: 20rpx;"></view>
                <view class="form-section">
                    <view >
                      <view class="form-item">
                        <view class="form-label">验证码</view>
                        <input class="form-input code-input" type="number" v-model="ycode" placeholder="输入验证码" placeholder-class="placeholder" />
                      </view>
                    </view>
                </view>
                <view class="submit-bar">
                  <view class="submit-btn" @tap="getlevel">确定</view>
                </view>
                <view v-if="nolevel" class="notice-section" :style="levelset.indexcolor==1?'background-color:rgba('+t('color1rgb')+',0.1)':''">
                  <view class="notice-title" style="margin-bottom: 0;">
                    <image :src="pre_url+'/static/img/member_level/apply_tip.png'" style="width: 28rpx;height: 28rpx;margin-right:10rpx"></image>
                    <view>等级不存在或不符合此级别升级条件</view>
                  </view>
                </view>
              </block>
          
              <!-- 会员等级选择 -->
              <view v-if="aglevelList && aglevelList.length>0" class="level-section">
                <view class="level-title">会员等级</view>
                <view class="level-sub">选择您要升级的会员并填写资料</view>
                <scroll-view class="level-scroll" scroll-x="true" :show-scrollbar="false">
                  <view class="level-list">
                    <view v-for="(item,index) in aglevelList" :key="index" @tap="changelevel(index,item.id)" 
                    class="level-card" :class="{active: selectedLevelIndex == index}"  
                    :style="selectedLevelIndex == index && levelset.indexcolor==1?'background-color:rgba('+t('color1rgb')+',0.2);border-color:'+t('color1'):''">
                      <view class="level-card-name">{{item.name}}</view>
                      <view style="min-height: 88rpx;margin-top: 16rpx;">
                        <view v-if="item.apply_paymoney && item.apply_paymoney>0" class="level-card-price" :style="levelset.indexcolor==1?'color:'+t('color1'):''">
                          <text class="price-symbol">¥</text>
                          <text class="price-num">{{item.apply_paymoney}}</text>
                        </view>
                        <view v-else-if="item.show_apply_paymoney" class="level-card-price" :style="levelset.indexcolor==1?'color:'+t('color1'):''">
                          <text class="price-symbol">¥</text>
                          <text class="price-num">{{item.apply_paymoney}}</text>
                        </view>
                        <view v-if="item.upneedtip" class="level-card-tip">{{item.upneedtip || ''}}</view>
                      </view>
                      <view v-if="item.upneeddesc" class="level-card-desc">{{item.upneeddesc || ''}}</view>
                    </view>
                  </view>
                </scroll-view>
              </view>
              <view v-else>
                <view v-if="type !='ycode'" class="notice-section" style="background-color: unset;">
                  <view class="notice-title" style="margin-bottom:0;justify-content: center;margin-top: 50%;margin-bottom: 0;font-size: 30rpx;">
                    <image :src="pre_url+'/static/img/member_level/apply_tip.png'" style="width: 28rpx;height: 28rpx;margin-right:10rpx"></image>
                    <view>您已达到最高可升级级别</view>
                  </view>
                </view>
              </view>
          
              <!-- 申请升级 -->
              <view v-if="aglevelList && aglevelList.length>0" class="form-section">
                <block v-if="selectedLevel.can_apply && selectedLevel.can_apply==1">
                  <!-- 申请资料 -->
                  <block v-if="selectedLevel.apply_formdata && selectedLevel.apply_formdata.length>0 && (selectedLevel.show_apply_formdata || selectedLevel.applytj_reach==1 || need_school==1)">
                    <view class="form-title" >申请资料</view>
                    <block v-for="(item,idx) in selectedLevel.apply_formdata" :key="item.id">
                      <block v-if="item.key!='upload'">
                        <view class="form-item">
                          <view class="form-label">{{item.val1}}<text v-if="item.val3==1" style="color:red"> *</text></view>
                          <view style="width: 450rpx;display: flex;justify-content: flex-end;align-items: center;">
                            <block v-if="item.key=='input'">
                              <input type="text" :name="'form'+idx" class="form-input" :placeholder="item.val2" @input="inputchange" placeholder-class="placeholder" :data-key="idx"/>
                              <block v-if="item.val4 ==2 && item.val6 ==1">
                                <view class="code-btn" :style="levelset.indexcolor==1?'color:'+t('color1'):''" @tap="showCaptchaPopup" :data-key="idx">{{smsdjs[idx]||'获取验证码'}}</view>
                              </block>
                            </block>
                            <block v-if="item.key=='textarea'">
                              <textarea :name="'form'+idx" class='textarea' :placeholder="item.val2" placeholder-class="placeholder"/>
                            </block>
                            <block v-if="item.key=='radio'">
                              <radio-group  :name="'form'+idx" class="radiocheckbox-group">
                                <label v-for="(item1,idx1) in item.val2" :key="item1.id" class="radiocheckbox">
                                    <radio class="radio" :value="item1"/>{{item1}}
                                </label>
                              </radio-group>
                            </block>
                            <block v-if="item.key=='checkbox'">
                              <checkbox-group :name="'form'+idx" class="radiocheckbox-group" >
                                <label v-for="(item1,idx1) in item.val2" :key="item1.id" class="radiocheckbox">
                                  <checkbox class="checkbox" :value="item1"/>{{item1}}
                                </label>
                              </checkbox-group>
                            </block>
                            <block v-if="item.key=='selector'">
                              <picker class="picker" mode="selector" :name="'form'+idx" value="" :range="item.val2" @change="editorBindPickerChange" :data-idx="idx">
                                <view v-if="editorFormdata[idx] || editorFormdata[idx]===0"> {{item.val2[editorFormdata[idx]]}}</view>
                                <view v-else style="color: #BABDBE;">请选择</view>
                              </picker>
                            </block>
                            <block v-if="item.key=='time'">
                              <picker class="picker" mode="time" :name="'form'+idx" value="" :start="item.val2[0]" :end="item.val2[1]" :range="item.val2" @change="editorBindPickerChange" :data-idx="idx">
                                <view v-if="editorFormdata[idx]">{{editorFormdata[idx]}}</view>
                                <view v-else style="color: #BABDBE;">请选择</view>
                              </picker>
                            </block>
                            <block v-if="item.key=='date'">
                              <picker class="picker" mode="date" :name="'form'+idx" value="" :start="item.val2[0]" :end="item.val2[1]" :range="item.val2" @change="editorBindPickerChange" :data-idx="idx">
                                <view v-if="editorFormdata[idx]">{{editorFormdata[idx]}}</view>
                                <view v-else style="color: #BABDBE;">请选择</view>
                              </picker>
                            </block>
                            
                            <block v-if="item.key=='region'">
                              <uni-data-picker :localdata="items" popup-title="请选择省市区" @change="onchange" styleData="width:100%"></uni-data-picker>
                              <input type="text" style="display:none" :name="'form'+idx" :value="regiondata"/>
                            </block>
                            <block v-if="item.key=='region2'">
                              <view class="flex-y-center">
                                <text class="cell-tip" @click="toggleMaskLocation">
                                  <text class="choose-text">{{addressByPcrs}}</text>
                                  <text class="iconfont icon-xiangxia"></text>
                                </text>
                              </view>
                              <input type="text" style="display:none" :name="'form'+idx" :value="addressByPcrs"/>
                            </block>
                            <block v-if="item.key=='zuobiao'">
                              <view class="gradeitem">
                                  <view class="flex-y-center" @tap="selectzuobiao"><input type="text" :name="'form'+idx" placeholder="请选择坐标" :value="latitude ? latitude+','+longitude:''" ></input></view>
                              </view>
                            </block>
                          </view>
                        </view>
                      </block>
                      <block v-else>
                        <view class="form-item upload-item">
                          <input type="text" style="display:none" :name="'form'+idx" :value="editorFormdata[idx]"/>
                          <view class="upload-left">
                            <view class="form-label">{{item.val1}}<text v-if="item.val3==1" style="color:red"> *</text></view>
                            <view class="upload-tip">{{item.val2}}</view>
                          </view>
                          <view class="upload-box">
                            <view v-if="editorFormdata[idx]" style="width: 100%;height: 100%;position: relative;">
                              <image class="upload-img" :src="editorFormdata[idx]" @click="previewImage" :data-url="editorFormdata[idx]" mode="aspectFit" :data-idx="idx"></image>
                              <view class="layui-imgbox-close" style="z-index: 2;" @tap="removeimg" :data-idx="idx">
                                <image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
                              </view>
                            </view>
                            <view v-else class="upload-empty">
                              <view class="upload-icon" @click="editorChooseImage" :data-idx="idx">
                                <image :src="pre_url+'/static/img/member_level/apply_pic.png'" style="width: 60rpx;height: 60rpx;"></image>
                              </view>
                              <view class="upload-view">上传图片</view>
                            </view>
                          </view>
                        </view>
                      </block>
                    </block>
                    
                    <view class="form-item" v-if="need_school">
                      <view class="form-label">班级年级<text style="color:red"> *</text></view>
                      <view class="gradeitem">
                        <picker class="picker" mode="selector" :value="gradeindex" name="grade" :range="gradelist" @change="gradeChange" range-key="name">
                          <view :class="gradeindex>-1?'':'hui'"> {{gradeindex>-1?gradelist[gradeindex].name:'请选择年级'}}</view>
                        </picker>
                        <picker v-if="gradeindex>-1" class="picker" mode="selector" :value="classindex" name="grade" :range="classlist" @change="classChange" range-key="name">
                          <view :class="classindex>-1?'':'hui'"> <text class="hui">/</text> {{classindex>-1?classlist[classindex].name:'请选择班级'}}</view>
                        </picker>
                      </view>
                    </view>
                    <view class="form-item" v-if="selectedLevel.apply_code && type !='ycode'">
                      <view class="form-label">等级验证码</view>
                      <view style="width: 450rpx;display: flex;justify-content: flex-end;align-items: center;">
                        <input type="text" name="code" class="form-input" :value="ycode" placeholder="请输入等级验证码" @input="inputycode" placeholder-class="placeholder"/>
                      </view>
                    </view>
                  </block>
                  <!-- 升级协议 -->
                  <block v-if="selectedLevel.applytj_reach==1">
                    <view v-if="selectedLevel.is_agree==1" class="xycss1" style="text-align: center;">
                      <checkbox-group @change="isagreeChange" style="display: inline-block;">
                          <checkbox style="transform: scale(0.6)"  value="1" :checked="isagree"/>
                          <text style="color: #212121;">请先阅读并同意</text>
                      </checkbox-group>
                      <text @tap="showxieyiFun" style="color:red">《升级协议》</text>
                    </view>
                    <view   class="submit-bar">
                      <button class="submit-btn" form-type="submit" :style="levelset.indexcolor==1?'background:linear-gradient(to right,rgba('+t('color1rgb')+',0.25) 0% ,rgba('+t('color1rgb')+',0.76) 100%);color:#212121':''">
                        <text v-if="selectedLevel.apply_paymoney && selectedLevel.apply_paymoney>0" style="margin-right: 10rpx;">
                          ¥{{selectedLevel.apply_paymoney}}
                        </text> 
                        申请升级
                      </button>
                    </view>
                  </block>
                  <block v-else>
                    <view  class="submit-bar">
                      <button class="submit-btn"  style="background:#999;color:#fff">
                        <text v-if="selectedLevel.apply_paymoney && selectedLevel.apply_paymoney>0" style="margin-right: 10rpx;">
                          ¥{{selectedLevel.apply_paymoney}}
                        </text> 
                        申请升级
                      </button>
                    </view>
                  </block>
                </block>
                <!-- 升级须知 -->
                <view class="notice-section" :style="levelset.indexcolor==1?'background-color:rgba('+t('color1rgb')+',0.1)':''">
                  <view class="notice-title">
                    <image :src="pre_url+'/static/img/member_level/apply_tip.png'" style="width: 28rpx;height: 28rpx;margin-right:10rpx"></image>
                    <view>升级须知</view>
                  </view>
                
                  <block v-if="selectedLevel.can_apply==1 || need_school==1">
                    <block v-if="selectedLevel.apply_paymoney>0">
                      <view >
                        <text v-if="selectedLevel.apply_paytxt">{{selectedLevel.apply_paytxt}}：</text>
                        <text v-else>升级费用：</text>
                        <text>{{selectedLevel.apply_paymoney}}元</text>
                      </view>
                      <view v-if="selectedLevel.apply_sendmsg" >{{selectedLevel.apply_sendmsg}}</view>
                    </block>
                    
                    <block v-if="selectedLevel.applytj!=''">
                      <view class="notice-item">申请条件：{{selectedLevel.applytj}}</view>
                    </block>
                    
                  </block>
                  
                  <block v-if="selectedLevel.can_up==1 && selectedLevel.up_condition_show == 1">
                    <block v-if="selectedLevel.autouptj!=''">
                      <view class="notice-item">自动升级条件：{{selectedLevel.autouptj}}</view>
                    </block>
                  </block>
                  
                  <block v-if="selectedLevel.up_give_score && selectedLevel.up_give_score>0">
                    <view class="notice-item">升级奖励{{t('积分')}}：{{selectedLevel.up_give_score}}</view>
                  </block>
                  <block v-if="selectedLevel.up_give_money && selectedLevel.up_give_money>0">
                    <view class="notice-item">升级奖励{{t('余额')}}：{{selectedLevel.up_give_money}}</view>
                  </block>
                  <block v-if="selectedLevel.up_give_commission && selectedLevel.up_give_commission>0">
                    <view class="notice-item">升级奖励{{t('佣金')}}：{{selectedLevel.up_give_commission}}</view>
                  </block>
                  <block v-if="selectedLevel.up_give_parent_money && selectedLevel.up_give_parent_money>0">
                    <view class="notice-item">升级奖励上级{{t('佣金')}}：{{selectedLevel.up_give_parent_money}}</view>
                    <view style="color: #999;">(下级升到此{{t('会员')}}等级，奖励上级{{t('佣金')}})</view>
                  </block>
                </view>
              </view>
            </form>
            <view style="width: 100%;height: 40rpx;"></view>
          </view>
        </view>
      </view>
      <view v-if="showxieyi" class="xieyibox">
      	<view class="xieyibox-content">
      		<view style="overflow:scroll;height:100%;">
      			<parse :content="selectedLevel.agree_content" @navigate="navigate"></parse>
      		</view>
      		<view style="position:absolute;z-index:9999;bottom:10px;left:0;right:0;margin:0 auto;text-align:center; width: 50%;height: 60rpx; line-height: 60rpx; color: #fff; border-radius: 8rpx;" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}"  @tap="hidexieyi">已阅读并同意</view>
      	</view>
      </view>
      <view v-if="showcaptcha" class="captcha-modal" @tap="showcaptcha=false">
        <view class="captcha-modal-box" @tap.stop>
          <view class="captcha-modal-title">请输入图形验证码</view>
          <view style="display:flex;align-items:center;margin-bottom:30rpx;">
            <input type="text" v-model="captcha" placeholder="请输入图形验证码" placeholder-class="placeholder" style="height:80rpx;line-height:80rpx;flex:1;border:1rpx solid #ddd;padding:0 16rpx;font-size:28rpx;text-align:left;"/>
            <image @tap="regetcaptcha" :src="pre_url+'/?s=/ApiIndex/captcha&aid='+aid+'&session_id='+session_id+'&t='+randt" style="width:180rpx;height:80rpx;margin-left:16rpx;flex-shrink:0;border-radius:6rpx;"/>
          </view>
          <view class="captcha-modal-btn" :style="levelset.indexcolor==1?'color:'+t('color1'):''" @tap="sendSms">发送验证码</view>
          <view class="captcha-modal-close" @tap="showcaptcha=false">✕</view>
        </view>
      </view>

      <view style="display:none">{{test}}</view>
      
      <view id="mask-rule" v-if="showreward">
      	<view class="box-rule" style="margin-top: 60%;">
      		<view class="h2" style="color: #E11F28;font-size: 32rpx;margin-top: 40rpx;">恭喜您成为{{selectedLevel.name}}等级{{t('会员')}}</view>
      		<view style="width: 500rpx;margin: 0 auto;margin-top: 40rpx;">
            <view class="reward-content">
              <view style="margin:0 20rpx ;">{{rewardmsg}}</view>
            </view>
            <view class="luru-confirm" @tap="closeshowreward">
              知道了
            </view>
          </view>
      	</view>
      </view>
  </view>
  <gk-city :headtitle="headtitle"	:provincedata="provincedata2"	:data="selfData"
  mode="cityPicker"	ref="cityPicker"	@funcvalue="getpickerParentValue"	:pickerSize="4"></gk-city>
  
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
      editorFormdata:[],
      regiondata:'',
      items: [],
      provincedata:[],
      citydata:[],
      test:'test',
      
      sysset: {},
      userinfo: {},
      selectedLevel:{},
      selectedLevelIndex: 0,
      aglevelList: [],
      userlevel: {},

      id:0,
      cid:0,
      levelid:0,
      type:0,
  
      levelupcode:false,
      nolevel:false,
      
      need_school:0,
      school_id:0,
      gradelist:[],
      gradeindex:-1,
      classindex:-1,
      classlist:[],
      sysset:{},
      bgset:{},

      showxieyi:false,
      isagree:false,

      mdid:0,//门店id
      latitude: '',
      longitude: '',
      mendian:[],
      provincedata2:[{	text:'请选择',	value:''}],
      addressByPcrs:"请选择所在地",
      headtitle:"请选择所在地",
      selfData:'',
      selected_street:'',
      gk_city_type:0,//0默认表单
      
      menuButtonTop: 24,
      menuButtonHeight: 34,
      contentTop:58,
      
      levelset:{
        bgpic:'',
        indexcolor:0,
      },
      ycode:'',
      apply_code:'',
      
      showreward:false,//展示获奖
      rewardmsg:'',
      rewardurl:'',
      captcha:'',
      randt:'',
      showcaptcha:false,
      smsdjs:{},
      hqing:{},
	  aid:app.globalData.aid,
	  session_id:app.globalData.session_id,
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
    this.contentTop = this.menuButtonTop + this.menuButtonHeight;
  },
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    if(this.opt){
      this.id = this.opt.id || 0;
      this.cid = this.opt.cid || 0;
      this.levelid = this.opt.levelid || 0;
      this.type = this.opt.type || 0;
      this.mdid = this.opt.mdid || 0;
    }

    var that = this;
    app.get('ApiIndex/getCustom',{}, function (customs) {
    	var url = app.globalData.pre_url+'/static/area.json';
    	if(customs.data.includes('plug_zhiming')) {
    		url = app.globalData.pre_url+'/static/area_gaoxin.json';
    	}
    	uni.request({
    		url: url,
    		data: {},
    		method: 'GET',
    		header: { 'content-type': 'application/json' },
    		success: function(res2) {
    			that.items = res2.data
    			var provincedata = [];
    			for(var i in res2.data){
    				provincedata.push({text:res2.data[i].text,value:res2.data[i].value})
    			}
    			that.provincedata = provincedata;
    			var citydata = [];
    			for(var i in res2.data){
    				var citys = [];
    				for(var j in res2.data[i].children){
    					citys.push({text:res2.data[i].children[j].text,value:res2.data[i].children[j].value});
    				}
    				citydata.push({text:res2.data[i].text,value:res2.data[i].value,children:citys});
    			}
    			that.citydata = citydata;
    		}
    	});
    	if(customs.data.includes('member_level_add_apply_mendian')) {
    		var url = app.globalData.pre_url+'/static/city.data.min.js';
    		uni.request({
    			url: url,
    			data: {},
    			method: 'GET',
    			header: { 'content-type': 'application/json' },
    			success: function(res) {
    				that.selfData = res.data
    			}
    		});
    	}
    });
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
		getdata: function () {
			var that = this;
			that.loading = true;
			app.get('ApiMy/levelup', {id:that.id,cid:that.cid,levelid:that.levelid,mdid:that.mdid,type:that.type}, function (res) {
				that.loading = false;
		    if(res.status == 1){
          that.title = that.t('会员')+'升级';
          that.userinfo  = res.userinfo;
		      that.userlevel = res.userlevel;
		      if(res.showuserlevel) that.showuserlevel = res.showuserlevel;
		      if(res.levelset) that.levelset = res.levelset;
          that.sysset = res.sysset || {};
          var aglevelList = res.aglevelList;
		      that.aglevelList = aglevelList;
		      if(res.selectedLevelIndex){
		        that.selectedLevelIndex = res.selectedLevelIndex;
		        that.selectedLevel = that.aglevelList[res.selectedLevelIndex] || {};
		      }else{
		        if(aglevelList && aglevelList.length>0){
              if(that.id && that.id>0){
                var len = aglevelList.length;
                for(var i=0;i<len;i++){
                  if(aglevelList[i]['id'] == that.id){
                    that.selectedLevelIndex = i;
                    that.selectedLevel = aglevelList[i] ;
                    break;
                  }
                }
              }else{
                that.selectedLevelIndex = 0;
                that.selectedLevel = aglevelList[0] ;
              }
              
            }else{
              that.selectedLevelIndex = 0;
              that.selectedLevel = {};
            }  
		      }
		      if(res.levelupcode) that.levelupcode = res.levelupcode;
          if(res.bgset){
          	if(res.bgset.title){
              that.title = res.bgset.title;
          	}
          	that.bgset = res.bgset;
          }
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
    gradeChange:function(e){
      var that = this;
      that.gradeindex = e.detail.value;
      that.classindex = -1;
      that.classlist = that.gradelist[that.gradeindex].classlist;
    },
    classChange:function(e){
      var that = this;
      that.classindex = e.detail.value;
    },
    formSubmit: function (e) {
      var that = this;
      var apply_formdata = this.selectedLevel.apply_formdata;
      var formdata = e.detail.value;
      formdata['levelid'] = that.id;
      for (var i = 0; i < apply_formdata.length;i++){
        if (apply_formdata[i].val3 == 1 && (formdata['form' + i] === '' || formdata['form' + i] === undefined || formdata['form' + i].length==0)){
          app.alert(apply_formdata[i].val1+' 必填');return;
        }
        if (apply_formdata[i].key == 'selector') {
          formdata['form' + i] = apply_formdata[i].val2[formdata['form' + i]]
        }
        if(apply_formdata[i].key =='input' && apply_formdata[i].val4 ==2){
            formdata['tel'] = formdata['form' + i];
        }
      }
      var set_is_agree = this.selectedLevel.is_agree || 0;
      if(set_is_agree && !that.isagree){
        app.alert('请先阅读并同意《升级协议》');return;
      }
      
      if (formdata.levelid == '') {
          app.alert('请选择等级');
          return;
      }
      if(that.need_school){
        if(that.classindex<0){
          app.alert('请选择年级班级信息');
          return;
        }
        formdata.school_id = that.school_id
        formdata.grade_id = that.gradelist[that.gradeindex].id
        formdata.class_id = that.classlist[that.classindex].id
      }
      if(that.levelupcode){
          formdata.code = '';
          if(that.type == 'ycode'){
              var aglevelList = that.aglevelList;
              formdata.levelid = aglevelList[0]['id'];
              formdata.code    = that.ycode;
          }else{
            formdata.code = that.ycode;
          }
      }
      app.showLoading('提交中');
      app.post('ApiMy/levelup', formdata, function (res) {
          app.showLoading(false);
          if(res.status == 1){
            app.success(res.msg);
            setTimeout(function () {
              app.goto(res.url);
            }, 1000);
          }else if(res.status == 2){
            that.showreward = true;//展示获奖
            that.rewardmsg = res.rewardmsg || '';
            that.rewardurl = res.url || '';
          }else{
            app.alert(res.msg);
            return;
          }
      });
    },
    changelevel: function (index,levelid) {
        var that = this;
        that.selectedLevelIndex = index;
        that.selectedLevel = that.aglevelList[index];
        that.id = that.aglevelList[index]['id'];
        that.editorFormdata = [];
        that.test = Math.random();
    },
    editorChooseImage: function (e) {
        var that = this;
        var idx = e.currentTarget.dataset.idx;
        var tplindex = e.currentTarget.dataset.tplindex;
        var editorFormdata = this.editorFormdata;
        if(!editorFormdata) editorFormdata = [];
        app.chooseImage(function(data){
            editorFormdata[idx] = data[0];
            console.log(editorFormdata)
            that.editorFormdata = editorFormdata
            that.test = Math.random();
        })
    },
    removeimg:function(e){
      var that = this;
      var idx = e.currentTarget.dataset.idx;
      var pics = that.editorFormdata
      pics.splice(idx,1);
      that.editorFormdata = pics;
    },
    editorBindPickerChange:function(e){
        var idx = e.currentTarget.dataset.idx;
        var tplindex = e.currentTarget.dataset.tplindex;
        var val = e.detail.value;
        var editorFormdata = this.editorFormdata;
        if(!editorFormdata) editorFormdata = [];
        editorFormdata[idx] = val;
        console.log(editorFormdata)
        this.editorFormdata = editorFormdata
        this.test = Math.random();
    },
    onchange(e) {
        const value = e.detail.value
        console.log(value[0].text + ',' + value[1].text + ',' + value[2].text)
        this.regiondata = value[0].text + ',' + value[1].text + ',' + value[2].text
    },
    inputycode:function(e){
      this.ycode  = e.detail.value;
    },
    // getlevel: function () {
    //   app.get('ApiMy/levelup', {id:0,cid:0,levelid:0,ycode:that.ycode}, function (res) {
        
    //     that.aglevelList  = res.aglevelList;
    //     that.aglevelCount = res.aglevelList.length;
    //     if(res.aglevelList.length<=0){
    //         var userlevel      = that.userlevel;
    //         that.explain       = userlevel.explain;
    //     }else{
            
    //     }
    //   });
    // },
    getlevel: function () {
    	var that = this;
      var ycode = that.ycode;
      if(!ycode){
        app.alert('请填写验证码');return;
      } 
      that.selectedLevel={};
      that.selectedLevelIndex= 0;
      that.aglevelList= [];
    	that.loading = true;
    	app.get('ApiMy/levelup', {id:0,cid:0,levelid:0,ycode:ycode}, function (res) {
    		that.loading = false;
    		if(res.status == 1){
          var aglevelList = res.aglevelList;
    			that.aglevelList = aglevelList;
    			if(aglevelList && aglevelList.length>0){
    			  that.selectedLevelIndex = 0;
    			  that.selectedLevel = aglevelList[0] ;
            
            var data = {
                'detail':{
                    'value':aglevelList[0]['id']
                }
            }
            that.changelevel(data);
    			}else{
    			  that.selectedLevelIndex = 0;
    			  that.selectedLevel = {};
    			} 
    			if(res.aglevelList.length<=0){
    					that.nolevel = true;
    			}else{
    					that.nolevel = false;
    			}
          
          //班级资料
          if(res.need_school && res.need_school==1){
            that.need_school = res.need_school
            that.school_id = res.school_id
            that.gradelist = res.gradelist
          }
    		}else if (res.status == 2) {
          app.error(res.msg)
          setTimeout(function () {
            app.goto('index');
          }, 1000);
        }else{
          app.alert(res.msg,function(){
            if(res.url){
              app.goto(res.url,'redirect')
            }
          })
        }
    	});
    },
    isagreeChange: function (e) {
    	var val = e.detail.value;
    	if (val.length > 0) {
    		this.isagree = true;
    	} else {
    		this.isagree = false;
    	}
    	console.log(this.isagree);
    },
    showxieyiFun: function () {
    	this.showxieyi = true;
    },
    hidexieyi: function () {
    	this.showxieyi = false;
    	this.isagree = true;
    },
    sendSms: function () {
      var that = this;
      var index = that.captchaFormIdx;
      if (that.hqing[index] == 1) return;
      if (!that.captcha) {
        app.alert('请先输入图形验证码');
        return;
      }
      that.$set(that.hqing, index, 1);
      var apply_formdata = this.selectedLevel.apply_formdata;
      var tel = apply_formdata[index].value;
      if (tel == '') {
        app.alert('请输入手机号码');
        that.$set(that.hqing, index, 0);
        return;
      }
      if (!app.isPhone(tel)) {
        app.alert('手机号码有误，请重填');
        that.$set(that.hqing, index, 0);
        return;
      }
      app.post('ApiIndex/sendsms', {tel: tel, captcha: that.captcha}, function (data) {
        if (data.status != 1) {
          that.$set(that.hqing, index, 0);
          if (data.needcaptcha) {
            that.showcaptcha = true;
            that.randt = (that.randt || '') + '1';
          }
          app.alert(data.msg);
          return;
        }
        that.captcha = '';
        that.showcaptcha = false;
        var time = 120;
        function tick() {
          if (time < 0) {
            that.$set(that.smsdjs, index, '重新获取');
            that.$set(that.hqing, index, 0);
          } else {
            that.$set(that.smsdjs, index, time + '秒');
            time--;
            setTimeout(tick, 1000);
          }
        }
        tick();
      });
    },
    showCaptchaPopup: function (e) {
      var that = this;
      var idx = e.currentTarget.dataset.key;
      if (that.hqing[idx] == 1) return;
      that.captchaFormIdx = idx;
      that.captcha = '';
      that.showcaptcha = true;
      that.randt = (that.randt || '') + '1';
    },
    regetcaptcha: function(){
      this.randt = this.randt + '1';
    },
    inputchange(e){
    	var value = e.detail.value;
    	var index = e.currentTarget.dataset.key;
    	var apply_formdata= this.selectedLevel.apply_formdata;
    	apply_formdata[index].value = value;
    	this.selectedLevel.apply_formdata = apply_formdata;
    },
    selectzuobiao: function (e) {
      var that = this;
    	var index = e.currentTarget.dataset.key;
    
      uni.chooseLocation({
        success: function (res) {
          console.log(res);
          that.area = res.address;
          that.address = res.name;
          that.latitude = res.latitude;
          that.longitude = res.longitude;
    			
    			var apply_formdata= this.selectedLevel.apply_formdata;
    			apply_formdata[index].value = that.latitude+','+that.longitude;
    			this.selectedLevel.apply_formdata = apply_formdata;
    			
        },
        fail: function (res) {
    			console.log(res)
          if (res.errMsg == 'chooseLocation:fail auth deny') {
            //$.error('获取位置失败，请在设置中开启位置信息');
            app.confirm('获取位置失败，请在设置中开启位置信息', function () {
              uni.openSetting({});
            });
          }
        }
      });
    },
    toggleMaskLocation:function(type=''){
    	this.$nextTick(()=>{
    		this.$refs["cityPicker"].show();
    	})
    },
    getpickerParentValue(data){
    	console.log(data.map(o=>{return o.text}));  //获取地址的value值
    	this.provincedata2=data;
    	if(this.gk_city_type == 0){
    		this.addressByPcrs=data.map(o=>{return o.text}).join(",")
    		console.log(this.addressByPcrs);
    	}
    },
    closeshowreward: function () {
      var that = this;
      that.showreward = false;
      if(that.rewardurl){
        app.goto(that.rewardurl,'redirect')
      }
    },
  }
};
</script>

<style>
page{width: 100%;height: 100vh;}
.container {
  width: 100%;
	height: 100vh;
}
.head-class{
  width: 100%;
  height: 100%;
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
	color: #212121;
	font-weight: bold;
  max-width: 420rpx;
  margin: 0 auto;
  text-align: center;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.nav-right {
	width: 40rpx;
}
/* 用户信息 */
.user-box {
	display: flex;
	align-items: center;
	padding: 30rpx 0rpx 40rpx;
  width: 700rpx;
  margin: 0 auto;
}
.user-avatar {
	width: 110rpx;
	height: 110rpx;
	border-radius: 50%;
	margin-right: 24rpx;
	background: #eee;
}
.user-info {
	flex: 1;
}
.user-name {
	display: flex;
	align-items: center;
}
.name {
	font-size: 34rpx;
	color:#3E1D11;
	font-weight: bold;
	margin-right: 16rpx;
  max-width: 300rpx;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.content-wc{
  background: linear-gradient(180deg, #fffaf2 0%, #f6f6f6 100%);
  border-radius: 40rpx 40rpx 0 0;width: 100%;flex: 1;display: flex;
}
.content{
  border-radius: 40rpx 40rpx 0 0;width: 100%;min-height:100%;
}
.level-tag-wc {
	border-radius: 20rpx;
	background: #fff;
}
.level-tag {
	padding: 6rpx 20rpx;
	border-radius: 20rpx;
	font-size: 22rpx;
	color: #fff;
	background: linear-gradient(90deg, #3d1008 0%, #8a501e 44%);
  display: flex;
  align-items: center;
}
.level-name{
  max-width: 240rpx;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.user-date {
	margin-top: 12rpx;
	font-size: 24rpx;
	color: #3E1D11;
}
/* 会员等级 */
.level-section {
	border-radius: 24rpx 24rpx 0 0;
	padding: 40rpx 0 10rpx;
}
.level-title {
	text-align: center;
	font-size: 36rpx;
	color: #282828;
	font-weight: bold;
}
.level-sub {
	text-align: center;
	font-size: 24rpx;
	color: #686D81;
	margin-top: 12rpx;
	margin-bottom: 30rpx;
}
.level-scroll {
	white-space: nowrap;
}
.level-list {
	display: flex;
	padding: 10rpx 24rpx 20rpx;
}
.level-card {
	width: 220rpx;
	flex-shrink: 0;
	margin-right: 20rpx;
	padding: 28rpx 20rpx;
	border-radius: 20rpx;
	background: #fff;
	border: 2rpx solid #f0f0f0;
	box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.04);
  min-height: 200rpx;
}
.level-card:last-child {
	margin-right: 24rpx;
}
.level-card.active {
	border: 2rpx solid #E0AD64;
	background: #FCE6C6;
	box-shadow: 0 6rpx 20rpx rgba(240, 184, 77, 0.18);
}
.level-card-name {
	font-size: 30rpx;
	color: #333;
	font-weight: bold;
	text-align: center;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.level-card-price {
	display: flex;
	align-items: baseline;
	justify-content: center;
	color: #7B4800;
}
.price-symbol {
	font-size: 24rpx;
}
.price-num {
	font-size: 40rpx;
	font-weight: bold;
}
.level-card-tip {
	text-align: center;
	font-size: 24rpx;
	color: #4B4E5C;
	margin-top: 8rpx;
}
.level-card-desc {
	text-align: center;
	font-size: 22rpx;
	color: #4B4E5C;
	margin-top: 30rpx;
	line-height: 1.6;
	white-space: pre-line;
}
/* 申请资料 */
.form-section {
	background: #fff;
  width: 700rpx;
  margin: 0 auto;
	margin-top: 20rpx;
	border-radius: 20rpx;
	padding: 32rpx 28rpx;
}
.form-title {
	text-align: center;
	font-size: 34rpx;
	color: #5a3e1b;
	font-weight: bold;
	margin-bottom: 20rpx;
}
.form-item {
	display: flex;
	align-items: center;
	min-height: 96rpx;
	border: 2rpx solid #D8D8D8;
	padding: 20rpx;
  margin-bottom: 20rpx;
  border-radius:12rpx ;
}
.form-label {
	width: 150rpx;
	font-size: 28rpx;
	color: #282828;
	font-weight: bold;
	flex-shrink: 0;
}
.form-input {
	flex: 1;
	font-size: 28rpx;
	color: #333;
	text-align: right;
}
.placeholder {
	color: #BABDBE;
}
.code-input {
	text-align: left;
	padding-left: 20rpx;
}
.code-btn {
	padding: 12rpx 24rpx;
	border-radius: 28rpx;
	font-size: 24rpx;
	color: #7B4800;
	background: #fff4e0;
	margin-left: 16rpx;
	flex-shrink: 0;
}
.upload-item {
	align-items: flex-start;
	justify-content: space-between;
}
.upload-left {
	display: flex;
	flex-direction: column;
	justify-content: center;
	min-height: 120rpx;
}
.upload-tip {
	margin-top: 8rpx;
	font-size: 24rpx;
	color: #656051;
}
.upload-box {
	width: 160rpx;
	height: 160rpx;
	border-radius: 16rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	background: #F4F4F4;
}
.upload-img {
	width: 100%;
	height: 100%;
}
.upload-empty {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
}
.upload-icon {
	font-size: 48rpx;
	color: #b88435;
	line-height: 1;
}
.upload-text {
	font-size: 22rpx;
	color: #999;
	margin-top: 8rpx;
}
.upload-view{
  color: #383641;
  text-align: center;
}
/* 升级须知 */
.notice-section {
	background: #FEFAF4;
	margin: 20rpx 0rpx;
	border-radius: 20rpx;
	padding: 28rpx;
}
.notice-title {
	display: flex;
	align-items: center;
	font-size: 28rpx;
	color: #565267;
	font-weight: bold;
	margin-bottom: 16rpx;
}
.notice-item {
	font-size: 24rpx;
	color: #656051;
	line-height: 1.8;
}
/* 提交按钮 */
.submit-space {
	height: 160rpx;
}
.submit-bar {
	padding: 20rpx 0rpx ;
}
.submit-btn {
	height: 90rpx;
	line-height: 90rpx;
	text-align: center;
	border-radius:12rpx;
	background: linear-gradient(90deg, #ffdc80 0%, #ffb65b 100%);
	color: #613E0D;
	font-size: 32rpx;
	font-weight: bold;
}

.form-item .textarea{height:180rpx;line-height:40rpx;overflow: hidden;flex:1;border:1px solid #eee;border-radius:2px;padding:8rpx}
.form-item .radio{height: 70rpx;line-height: 70rpx;display:flex;align-items:center}
.form-item .radio2{display:flex;align-items:center;}
.form-item .radio .myradio{margin-right:10rpx;display:inline-block;border:1px solid #aaa;background:#fff;height:32rpx;width:32rpx;border-radius:50%}
.form-item .checkbox{height: 70rpx;line-height: 70rpx;display:flex;align-items:center}
.form-item .checkbox2{display:flex;align-items:center;height: 40rpx;line-height: 40rpx;}
.form-item .checkbox .mycheckbox{margin-right:10rpx;display:inline-block;border:1px solid #aaa;background:#fff;height:32rpx;width:32rpx;border-radius:2px}
.form-item .layui-form-switch{}
.form-item .picker{height: 70rpx;line-height:70rpx;flex:1;text-align: right;}
.form-item .radiocheckbox-group{flex-wrap:wrap;display: flex;align-items: center;justify-content: flex-end;}
.form-item .radiocheckbox{display: flex;align-items: center;flex-wrap: wrap;margin-left: 20rpx;}

.form-imgbox{margin-right:16rpx;margin-bottom:10rpx;font-size:24rpx;position: relative;}
.form-imgbox-close{position: absolute;display: block;width:32rpx;height:32rpx;right:-16rpx;top:-16rpx;color:#999;font-size:32rpx;background:#fff}
.form-imgbox-close .image{width:100%;height:100%}
.form-imgbox-img{display: block;width:180rpx;height:180rpx;padding:2px;border: #d3d3d3 1px solid;background-color: #f6f6f6;overflow:hidden}
.form-imgbox-img>.image{width: 100%;height: 100%;}
.form-imgbox-repeat{position: absolute;display: block;width:32rpx;height:32rpx;line-height:28rpx;right: 2px;bottom:2px;color:#999;font-size:30rpx;background:#fff}
.form-uploadbtn{position:relative;height:180rpx;width:180rpx;margin-right: 16rpx;margin-bottom:10rpx;}

.apply_code{float: right;width: 100rpx;line-height: 60rpx;border-radius: 60rpx;text-align: center;color: #fff;}
.curlevel_tag{color: #b4b4b4;font-size: 24rpx;}
.gradeitem{width: 450rpx;display: flex;justify-content: flex-end;align-items: center;}
.form-item .gradeitem .picker{height: 70rpx;line-height:70rpx;flex: unset;}
.hui{color: #BBBBBB;}
.xycss1{line-height: 60rpx;font-size: 24rpx;overflow: hidden;margin-top: 20rpx;}
.xieyibox{width:100%;height:100%;position:fixed;top:0;left:0;z-index:99;background:rgba(0,0,0,0.7)}
.xieyibox-content{width:90%;margin:0 auto;height:80%;margin-top:20%;background:#fff;color:#333;padding:5px 10px 50px 10px;position:relative;border-radius:2px}
.inputcode{width:235rpx;height:70rpx;line-height: 70rpx;display: inline-block;background: none;border: 1px solid #eee}
.code1{height: 70rpx;font-size: 24rpx;line-height: 70rpx;background: #FC4343;color: #fff;text-align: center;width: 150rpx;margin-left: 20rpx;}

/*规则弹窗*/
  #mask-rule,#mask {position: fixed;left: 0;top: 0;z-index: 999;width: 100%;height: 100%;background-color: rgba(0, 0, 0, 0.45);}
  #mask-rule .box-rule {position: relative;margin: 0 auto;margin-top:40%;padding: 40rpx 0;width: 600rpx;border-radius: 20rpx;background: #fff;}
  #mask-rule .box-rule .star {position: absolute;left: 50%;top: -100rpx;margin-left: -130rpx;width: 259rpx;height:87rpx;}
  #mask-rule .box-rule .h2 {width: 100%;text-align: center;line-height: 34rpx;font-size: 34rpx;font-weight: bold;}
  #mask-rule #close-rule {position: absolute;right: 34rpx;top: 38rpx;width: 40rpx;height: 40rpx;}
  #mask-rule .con {overflow: auto;position: relative;margin: 40rpx auto;width: 580rpx;height: 82%;line-height: 48rpx;font-size: 26rpx;padding: 10rpx;border-radius: 8rpx;}
  .luru-input-wc{border-radius: 8rpx;height: 80rpx;padding:0 20rpx;overflow: hidden;}
  .luru-confirm{width: 100%;height: 80rpx;line-height: 80rpx;text-align: center;margin-top: 40rpx;background-color: #D01716;border-radius: 80rpx 80rpx;color:#fff}
  .reward-content{border-radius: 8rpx;text-align: center;line-height: 40rpx;font-size: 32rpx;color:#212121;min-height: 40rpx;}

.captcha-modal{width:100%;height:100%;position:fixed;top:0;left:0;z-index:99;background:rgba(0,0,0,0.6);display:flex;align-items:center;justify-content:center}
.captcha-modal-box{background:#fff;border-radius:16rpx;padding:40rpx;width:80%;max-width:600rpx;position:relative}
.captcha-modal-title{text-align:center;font-size:32rpx;font-weight:bold;margin-bottom:30rpx;color:#333}
.captcha-modal-btn{width:100%;height:80rpx;line-height:80rpx;text-align:center;border-radius:40rpx;font-size:30rpx;font-weight:bold;margin-top:20rpx;background:linear-gradient(90deg,#ffdc80 0%,#ffb65b 100%);color:#613E0D;box-shadow:0 4rpx 12rpx rgba(255,182,91,0.3)}
.captcha-modal-btn:active{opacity:0.85}
.captcha-modal-close{position:absolute;top:20rpx;right:20rpx;font-size:36rpx;color:#999;cursor:pointer}
</style>
