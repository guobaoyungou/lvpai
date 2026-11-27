<template>
<view class="container">
	<block v-if="isload">
    <block v-if="useAmap">
      <!-- 高德地图 -->
      <amap
          ref="amapRef"
          :binfo="binfo"
          :orderinfo="orderinfo"
          :psuser="worker"
          :status="psorder.status"
      />
    </block>
    <block v-else>
      <map v-if="orderinfo.protype == 1" class="map" :longitude="psorder.longitude2" :latitude="psorder.latitude2" scale="14" :markers="[{
        id:0,
        latitude:psorder.latitude2,
        longitude:psorder.longitude2,
        iconPath: `${pre_url}/static/img/peisong/marker_kehu.png`,
        width:'44',
        height:'54'
      },{
        id:2,
        latitude:worker.latitude,
        longitude:worker.longitude,
        iconPath: `${pre_url}/static/img/peisong/marker_qishou.png`,
        width:'44',
        height:'54'
      }]"></map>
      <map v-else-if="psorder.status!=4" class="map" :longitude="binfo.longitude" :latitude="binfo.latitude" scale="14" :markers="[{
        id:0,
        latitude:binfo.latitude,
        longitude:binfo.longitude,
        iconPath: `${pre_url}/static/img/peisong/marker_business.png`,
        width:'44',
        height:'54'
      },{
        id:1,
        latitude:orderinfo.latitude,
        longitude:orderinfo.longitude,
        iconPath: `${pre_url}/static/img/peisong/marker_kehu.png`,
        width:'44',
        height:'54'
      },{
        id:2,
        latitude:worker.latitude,
        longitude:worker.longitude,
        iconPath: `${pre_url}/static/img/peisong/marker_qishou.png`,
        width:'44',
        height:'54'
      }]"></map>
      <map v-else class="map" :longitude="binfo.longitude" :latitude="binfo.latitude" scale="14" :markers="[{
        id:0,
        latitude:binfo.latitude,
        longitude:binfo.longitude,
        iconPath: `${pre_url}/static/img/peisong/marker_business.png`,
        width:'44',
        height:'54'
      },{
        id:0,
        latitude:orderinfo.latitude,
        longitude:orderinfo.longitude,
        iconPath: `${pre_url}/static/img/peisong/marker_kehu.png`,
        width:'44',
        height:'54'
      }]"></map>
    </block>

		<view class="order-box">
			<view class="head">
				<view class="fwtype1" v-if="psorder.fwtype != 2">到店</view><view v-else class="fwtype2">上门</view>
				<view v-if="psorder.fwtype==1 || psorder.fwtype==3">
					<view class="f1" v-if="psorder.status==3"><image :src="pre_url+'/static/img/peisong/ps_time.png'" class="img"/>已完成</view>
					<view class="f1" v-if="psorder.status==1"><image :src="pre_url+'/static/img/peisong/ps_time.png'" class="img"/> {{orderinfo.yydate}}<text class="t1">预计上门时间</text> </view>
					<view class="f1" v-if="psorder.status==2"><image :src="pre_url+'/static/img/peisong/ps_time.png'" class="img"/><text class="t1" style="margin-left:10rpx">服务中</text></view>
				</view>
				<view v-else-if="psorder.fwtype==2">
						<view class="f1" v-if="psorder.status==3"><image :src="pre_url+'/static/img/peisong/ps_time.png'" class="img"/>已完成</view>
						<view class="f1" v-else-if="psorder.status==1"><image :src="pre_url+'/static/img/peisong/ps_time.png'" class="img"/>期望上门时间<text class="t1">{{orderinfo.yydate}}</text> </view>
						<view class="f1" v-else-if="psorder.status==2"  ><image :src="pre_url+'/static/img/peisong/ps_time.png'" class="img"/>已到达，服务中</view>
				</view>
				<view class="flex1"></view>
				<view class="f2">
					<view class="t1" v-if="psorder.showprice">
						<text>￥{{psorder.order_totalprice}}</text>
						<text class="t11" v-if="psorder.ticheng>0">(￥{{psorder.ticheng}})</text>
					</view>
					<block v-else><text class="t1">{{psorder.ticheng}}</text>元</block>
				</view>
			</view>
			<view class="content" style="border-bottom:0">
        <block v-if="!orderinfo.protype">
          <view class="f1" v-if="psorder.fwtype == 2">
            <view class="t1"><text class="x1">{{psorder.juli}}</text><text class="x2">{{psorder.juli_unit}}</text></view>
            <view class="t2"><image :src="pre_url+'/static/img/peisong/ps_juli.png'" class="img"/></view>
            <view class="t3"><text class="x1">{{psorder.juli2}}</text><text class="x2">{{psorder.juli2_unit}}</text></view>
          </view>
          <view class="f2">
            <view class="t1">{{binfo.name}}</view>
            <view class="t2">{{binfo.address}}</view>
            <view class="t3">{{orderinfo.address}}</view>
              <view class="t2">{{orderinfo.area}}</view>
          </view>
          <view class="f3"  @tap.stop="daohang" data-protype="0" :data-fwtype="psorder.fwtype"><image :src="pre_url+'/static/img/peisong/ps_daohang.png'" class="img"/></view>
        </block>
        <block v-else>
          <view class="f1" style="margin-top: 38rpx;">
            <view class="t3"><text class="x1">{{psorder.juli2}}</text><text class="x2">{{psorder.juli2_unit}}</text></view>
          </view>
          <view class="f2">
            <view class="t3">{{orderinfo.address}}</view>
              <view class="t2">{{orderinfo.area}}</view>
          </view>
          <view class="f3" @tap.stop="daohang" data-protype="1"><image :src="pre_url+'/static/img/peisong/ps_daohang.png'" class="img"/></view>
        </block>
			</view>
		</view>

		<view class="orderinfo">
			<view class="box-title" v-if="psorder.resetname">服务项目({{orderinfo.procount}})</view>
			<view class="box-title" v-else>商品清单({{orderinfo.procount}})</view>
			<view v-for="(item, idx) in prolist" :key="idx" class="item">
				<text class="t1 flex1">{{item.name}} {{item.ggname}}</text>
				<text class="t2 flex0">￥{{item.sell_price}} ×{{item.num}} </text>
			</view>
		</view>
		
		<view class="orderinfo" v-if="psorder.status!=0">
			<view class="box-title">服务信息</view>
			<view class="item">
				<text class="t1">用户姓名</text>
				<text class="t2">{{orderinfo.linkman}}</text>
			</view>
			<view class="item">
				<text class="t1">用户电话</text>
				<text class="t2">{{orderinfo.tel}}</text>
			</view>
			<view class="item">
				<text class="t1">预约时间</text>
				<text class="t2">{{orderinfo.yydate}}</text>
			</view>
			<view class="item">
				<text class="t1">接单时间</text>
				<text class="t2">{{dateFormat(psorder.starttime)}}</text>
			</view>
			<view class="item" v-if="psorder.daodiantime">
				<text class="t1" v-if="psorder.resetname">到达时间</text>
				<text class="t1" v-else>{{yuyue_sign?'出发时间':'到店时间'}}</text>
				<text class="t2">{{dateFormat(psorder.daodiantime)}}</text>
			</view>
			<view class="item" v-if="psorder.sign_time">
				<text class="t1">开始时间</text>
				<text class="t2">{{dateFormat(psorder.sign_time)}}</text>
			</view>
			<view class="item" v-if="psorder.endtime">
				<text class="t1">完成时间</text>
				<text class="t2">{{dateFormat(psorder.endtime)}}</text>
			</view>
		</view>

		<view class="orderinfo">
			<view class="box-title">订单信息</view>
			<view class="item">
				<text class="t1">订单编号</text>
				<text class="t2" user-select="true" selectable="true">{{orderinfo.ordernum}}</text>
			</view>
			<view class="item">
				<text class="t1">下单时间</text>
				<text class="t2">{{dateFormat(orderinfo.createtime)}}</text>
			</view>
			<block v-if="orderinfo.status>0 && orderinfo.status<4">
				<view class="item">
					<text class="t1">支付时间</text>
					<text class="t2">{{dateFormat(orderinfo.paytime)}}</text>
				</view>
				<view class="item">
					<text class="t1">支付方式</text>
					<text class="t2">{{orderinfo.paytype}}</text>
				</view>
			</block>
			<view class="item">
				<text class="t1" v-if="psorder.resetname">服务金额</text>
				<text class="t1" v-else>商品金额</text>
				<text class="t2 red">¥{{orderinfo.product_price}}</text>
			</view>
			<view class="item">
				<text class="t1">订单金额</text>
				<text class="t2 red">¥{{orderinfo.totalprice}}</text>
			</view>
			<view class="item" v-if="orderinfo.shangmen_fee > 0">
				<text class="t1">上门费</text>
				<text class="t2 red">¥{{orderinfo.shangmen_fee}}</text>
			</view>
			<view class="item">
				<text class="t1">实付款</text>
				<text class="t2 red">¥{{orderinfo.paymoney}}</text>
			</view>
			<view class="item" v-if="orderinfo.message">
				<text class="t1">备注</text>
				<text class="t2 red wb-ba">{{orderinfo.message ? orderinfo.message : '无'}}</text>
			</view>
			<view class="item" v-for="item in orderinfo.formdata" :key="index" v-if="(orderinfo.formdata).length > 0">
				<text class="t1">{{item[0]}}</text>
				<view class="t2" v-if="item[2]=='upload'"><image :src="item[1]" style="width:400rpx;height:auto" mode="widthFix" @tap="previewImage" :data-url="item[1]"/></view>
				<view class="t2" v-else-if="item[2]=='upload_video'"><video :src="item[1]" style="width: 100%;"/></video></view>
        <view class="t2" v-else-if="item[2]=='upload_pics'">
          <block v-for="vv in item[1]" :key='kk'>
          	<image :src="vv" style="width:200rpx;height:auto;margin-right: 10rpx;" mode="widthFix" @tap="previewImage" :data-url="vv"/>
          </block>
        </view>
				<text class="t2 wb-ba link-tel" v-else-if="!isNull(item[3]) && item[3] == 2" @tap="call" :data-tel="item[1]">{{item[1]}}</text>
				<text class="t2 wb-ba" v-else user-select="true" selectable="true">{{item[1]}}</text>
			</view>
      <view class="item">
      	<text class="t1">服务方式</text>
      	<text class="t2">
          <block v-if="orderinfo.fwtype==2">
            {{text['上门服务']}}
          </block>
          <block v-if="orderinfo.fwtype==3">
            到商家服务
          </block>
          <block v-if="orderinfo.fwtype==1">
            {{text['到店服务']}} 
          </block>
        </text>
      </view>
      <block v-if="orderinfo.fwbid && orderinfo.fwbinfo">
        <view class="item">
        	<text class="t1">商家名称</text>
        	<text class="t2">{{orderinfo.fwbinfo.name}}</text>
        </view>
        <view class="item" v-if="orderinfo.fwbinfo.address">
        	<view class="t1">商家地址</view>
        	<view v-if="!orderinfo.fwbinfo.latitude || !orderinfo.fwbinfo.longitude" class="t2">
            {{orderinfo.fwbinfo.address}}
          </view>
          <view v-else @tap="openLocation" :data-latitude="orderinfo.fwbinfo.latitude" :data-longitude="orderinfo.fwbinfo.longitude" class="t2">
            {{orderinfo.fwbinfo.address}}
          </view>
        </view>
      </block>
		</view>
		<view class="orderinfo" v-if="psorder.show_service_pics">
			<view class="box-title">服务图片</view>
			<view class="item" style="align-items: center;" v-if="psorder.service_before_pics.length > 0">
				<text class="t1">施工前</text>
				<view class="t2">
					<view class="img-box flex-row">
						<view v-for="pic in psorder.service_before_pics" class="pic-img">
							<image :src="pic" @tap="previewImage" mode="widthFix" :data-url="pic"></image>
						</view>
					</view>
				</view>
			</view>
			<view class="item" style="align-items: center;" v-if="psorder.service_pics.length > 0">
				<text class="t1">施工中</text>
				<view class="t2">
					<view class="img-box flex-row">
						<view v-for="pic in psorder.service_pics" class="pic-img">
							<image :src="pic" @tap="previewImage" mode="widthFix" :data-url="pic"></image>
						</view>
					</view>
				</view>
			</view>
			<view class="item" style="align-items: center;" v-if="psorder.service_finish_pics.length > 0">
				<text class="t1">完成施工</text>
				<view class="t2">
					<view class="img-box flex-row">
						<view v-for="pic in psorder.service_finish_pics" class="pic-img">
							<image :src="pic" @tap="previewImage" mode="widthFix" :data-url="pic"></image>
						</view>
					</view>
				</view>
			</view>
		</view>
		<view style="width:100%;height:120rpx"></view>
		<view class="bottom yuyue_yuyue_jdorderdetail_bottom" v-if="psorder.status!=4">
			<view class="f1" v-if="psorder.status!=0" @tap="call" :data-tel="orderinfo.tel"><image :src="pre_url+'/static/img/peisong/tel1.png'" class="img"/>联系顾客</view>
			<view class="f2" v-if="psorder.status!=0" @tap="call" :data-tel="binfo.tel"><image :src="pre_url+'/static/img/peisong/tel2.png'" class="img"/>联系商家</view>
			
			<view class="btn1" @tap="qiangdan" :data-id="psorder.id" v-if="psorder.status==0 && psorder.isqd==1 && psorder.worker_confirm < 0">立即抢单</view>
			<view class="btn1" 	style="background: #BCBFC7;" v-if="psorder.status==0 && !psorder.isqd">{{psorder.djs}}后可抢单</view>
			
			<!-- 服务人员进行确认是否接单 -->
			<block v-if="psorder.status==0 && (psorder.worker_confirm==0 || psorder.worker_confirm == 2)">
				<view class="btn1" @tap="confirmOrder" :data-id="psorder.id" data-st="1" :style="{background:t('color1')}">接受订单</view>
				<view class="btn1" @tap="confirmOrder" :data-id="psorder.id" data-st="2" :style="{background:t('color2')}">拒绝订单</view>
			</block>
			
			<block v-if="psorder.fwtype==1 || psorder.fwtype==3">
				<view class="btn1" @tap="setst" :data-id="psorder.id" data-st="2" v-if="psorder.status==1">顾客已到店</view>
				<view class="btn1" @tap="setst" :data-id="psorder.id" data-st="3" v-if="psorder.status==2 && !psorder.endtime">我已完成</view>
				<view class="btn1" v-if="psorder.status==2 && psorder.endtime" style="background: #f1f1f1;color:#333">待确认</view>
			</block>
			<block v-if="psorder.fwtype==2">
        
        <block v-if="psorder.status==1">
          <block v-if="yuyuecar && psorder.protype && needstartpic">
            <view class="btn1" @tap.stop="goto" :data-url="'/pagesA/yuyuecar/uppic?id='+psorder.id+'&st=2'">我已到达</view>
          </block>
          <block v-else>
            <view class="btn1" @tap="setst" :data-id="psorder.id" data-st="2">我已到达</view>
          </block>
        </block>
        
        <block v-if="psorder.status==2 && !psorder.endtime">
          <block v-if="yuyuecar && psorder.protype && needendpic">
            <view class="btn1" @tap.stop="goto" :data-url="'/pagesA/yuyuecar/uppic?id='+psorder.id+'&st=3'">我已完成</view>    
          </block>
          <block v-else-if="yanshou_tmpl > 0">
            <view class="btn1" @tap.stop="goto" :data-url="'yanshou?id='+yanshou_tmpl+'&orderid='+orderinfo.id">我已完成</view>    
          </block>
          <block v-else>
            <view class="btn1" @tap="setst" :data-id="psorder.id" data-st="3">我已完成</view>    
          </block>
        </block>

        <view class="btn1" v-if="psorder.status==2 && psorder.endtime" style="background: #f1f1f1;color:#333">待确认</view>
        <view class="btn1" v-if="psorder.status==3" style="background: #f1f1f1;color:#333">已完成</view>
			</block>
		</view>
	</block>
	<loading v-if="loading"></loading>
	<dp-tabbar :opt="opt"></dp-tabbar>
	<popmsg ref="popmsg"></popmsg>
</view>
</template>

<script>
import Amap from '@/components/dp-map/dp-amap.vue';
var app = getApp();
var interval2 = null;
export default {
  components: {Amap },
  data() {
    return {
			opt:{},
			loading:false,
      isload: false,
			menuindex:-1,
			pre_url:app.globalData.pre_url,

      orderinfo: {},
      prolist: [],
			worker:{},
      binfo: {},
      psorder: {},
			yuyue_sign:false,
			nowtime2:'',

      yuyuecar:false,
      cancancel:false,
      needstartpic:false,
      startpic:'',
      needendpic:false,
      endpic:'',
			tmplids:'',
			text:{},
			yanshou_tmpl:0,//验收模板
      // 录音相关状态（公共）
      isRecording: false, // 是否正在录音
      currentRecordOrderId: '', // 当前录音的订单ID
      recordLock: false, // 录音操作锁（防止并发）
      isKeepScreenOn: false, // 标记是否开启屏幕常亮
      order_recording:false,
      isH5: false,               // 是否为 H5 平台
      loopRecordTimer: null, // 循环录音定时器
      currentSegmentIndex: 0, // 当前录音分段索引（从0开始）
      isLoopRecording: false, // 是否处于循环录音模式
      segmentStartTime: 0, // 每段录音开始时间戳
      xunhuanTime: 540000, // 9分钟 = 540000毫秒
      isFirstRecordStart: true, // 是否是第一次开始录音（用于控制提示）
      // #ifdef MP-WEIXIN
      recordManager: null, // 录音管理器实例（仅小程序）
      hasRecordAuth: false, // 是否有录音权限（仅小程序）
      recordTempPath: '', // 录音临时文件路径（仅小程序）
      recordCacheKey: 'jd_order_recording_status', // 录音状态缓存key（仅小程序）
      isRecorderBusy: false, // 标记录音管理器是否正忙（仅小程序）
      recordListeners: {  // 小程序录音监听（仅小程序）
        onStart: null,
        onStop: null,
        onError: null
      },
      // #endif
      // #ifdef H5
      h5WakeLock: null,   // H5 唤醒锁实例（仅H5）
      h5Recorder: {              // H5 录音对象（仅H5）
        mediaRecorder: null,
        stream: null,
        chunks: [],
        orderId: null,
        mimeType: 'audio/mp4'    // 首选 MP4，若不支持则降级
      },
      // #endif
      useAmap: false,
    };
  },
  onLoad: function (opt) {
		this.opt = app.getopts(opt);
    // #ifdef H5
    if(app.globalData.platform == 'h5' || app.globalData.platform == 'mp'){
      this.isH5 = true;
    }
    // #endif
    // #ifdef MP-WEIXIN
    if(app.globalData.platform == 'mp-weixin'){
      this.isH5 = false;
    }
    // #endif

    this.getdata();
    setTimeout(() => {
      if (this.order_recording) {
        // #ifdef H5
        if (this.isH5) {
          this.initH5Recorder();
          if (this.opt.is_ly && this.opt.is_ly == 1) {
            uni.showModal({
              title: '录音提示',
              content: '需要您点击确认后开始录音',
              confirmText: '开始录音',
              showCancel: false, // 隐藏取消按钮
              maskClick: false, // 禁止点击遮罩关闭弹窗
              success: (res) => {
                if (res.confirm) {
                  this.toggleRecord(this.opt.id,2);
                }else if (res.cancel) {
                  console.log('用户点击取消');
                  app.post('ApiYuyueWorker/addRecording', {
                    id: this.opt.id,
                    recording_status_msg: '服务人员未同意开启录音'
                  }, function(res2){
                    console.log('麦克权限异常信息保存成功', res2);
                  });
                }
              }
            });
          }
        }
        // #endif
        // #ifdef MP-WEIXIN
        if (!this.isH5) {
          // 小程序端：先检查权限，再初始化+启动
          this.checkRecordAuth((authSuccess) => {
            if (authSuccess) {
              this.initRecordManager(); // 初始化录音管理器
              if (this.opt.is_ly && this.opt.is_ly == 1) {
                this.toggleRecord(this.opt.id,2);
              }
            } else {
              uni.showToast({title: '麦克风权限未授权，无法录音', icon: 'none'});
            }
          });
        }
        // #endif
      }
    }, 2000);
  },
  onUnload:function(){
    clearInterval(this.interval2)
    this.handleRecordExit('(onUnload)');
  },

  onHide() {
    this.handleRecordExit('(onHide)');
  },
  onShow() {
    // 判断平台
    // #ifdef H5
    if(app.globalData.platform == 'h5' || app.globalData.platform == 'mp'){
      this.isH5 = true;
    }
    // #endif
    // #ifdef MP-WEIXIN
    if(app.globalData.platform == 'mp-weixin'){
      this.isH5 = false;
    }
    // #endif
    //是否开启录音功能
    if(this.order_recording){
      // 页面显示时重新获取录音管理器（保证后台返回后录音可用）
      // #ifdef H5
      if (this.isH5) {
        this.initH5Recorder();
      }
      // #endif
      // #ifdef MP-WEIXIN
      if (!this.isH5) {
        if (!this.recordManager) {
          this.initRecordManager();
        }
      }
      // #endif

      // 如果正在录音，重新开启屏幕常亮
      if (this.isRecording) {
        this.setKeepScreenOn();
      }
    }
  },

	onPullDownRefresh: function () {
		this.getdata();
	},
  methods: {
    // 统一处理录音退出逻辑（核心修复）
    async handleRecordExit(exitType) {
      if(!this.order_recording){
        return;
      }

      clearTimeout(this.loopRecordTimer);
      this.loopRecordTimer = null;
      this.isLoopRecording = false;

      // 若正在录音，强制停止并等待完成
      if (this.isRecording && this.currentRecordOrderId) {
        try {
          await this.stopRecord(
              true,
              `录音异常中断${exitType}`,
              true
          );
        } catch (e) {
          console.error('停止录音异常：', e);
        }
        //关键：等待 stopRecord 完成后再执行后续清理
        return;  // 已处理，不再执行后续清理
      }

      // #ifdef H5
      // 释放 H5 录音资源
      if (this.isH5) {
        if (this.h5Recorder.mediaRecorder) {
          try { this.h5Recorder.mediaRecorder.stop(); } catch (e) {}
          this.h5Recorder.mediaRecorder = null;
        }
        if (this.h5Recorder.stream) {
          this.h5Recorder.stream.getTracks().forEach(track => {
            try { track.stop(); } catch (e) {}
          });
          this.h5Recorder.stream = null;
        }
        this.h5Recorder.chunks = [];
        this.h5Recorder.orderId = null;
      }
      // #endif

      // #ifdef MP-WEIXIN
      // 释放小程序录音资源（仅在未调用 stopRecord 时执行）
      if (!this.isH5 && this.recordManager && !this.isRecording) {
        try {
          this.recordManager.stop();
          this.recordManager.offStart();
          this.recordManager.offStop();
          this.recordManager.offError();
        } catch (e) {}
        this.recordManager = null;
      }
      // #endif

      this.cancelKeepScreenOn();
      this.isRecording = false;
      this.currentRecordOrderId = '';
      this.recordLock = false;
    },
    // #ifdef H5
    // 初始化 H5 录音（检查兼容性）
    initH5Recorder() {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        app.alert('当前浏览器不支持录音，请使用 Chrome、Edge 等现代浏览器');
        return;
      }
      // 检查支持的 MIME 类型
      const types = [
        'audio/mp4',
        'audio/webm;codecs=opus',
        'audio/webm'
      ];
      for (let type of types) {
        if (MediaRecorder.isTypeSupported(type)) {
          this.h5Recorder.mimeType = type;
          break;
        }
      }

      console.log('H5 使用 MIME 类型：', this.h5Recorder.mimeType);
    },

    // 请求 H5 麦克风权限
    async requestH5Microphone() {
      try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        this.h5Recorder.stream = stream;
        return true;
      } catch (err) {
        console.error('获取麦克风失败', err);
        app.alert('无法访问麦克风，请检查权限');
        return false;
      }
    },

    // H5 开始录音
    h5StartRecord(orderId) {
      return new Promise(async (resolve, reject) => {
        if (!this.h5Recorder.stream && !(await this.requestH5Microphone())) {
          app.post('ApiYuyueWorker/addRecording', {
            id: orderId,
            recording_status_msg: '服务人员未授权麦克风权限'
          }, function(res2){
            console.log('麦克权限异常信息保存成功', res2);
          });
          return reject('无麦克风权限');
        }
        if (this.h5Recorder.mediaRecorder && this.h5Recorder.mediaRecorder.state === 'recording') {
          return reject('已在录音中');
        }

        // 标记循环录音
        this.isLoopRecording = true;
        this.currentSegmentIndex = 0; // 重置分段索引为0
        this.isFirstRecordStart = true; // 标记第一次开始
        // 启动单次H5分段录音
        this.startH5SingleSegmentRecord(orderId, resolve, reject);
      });
    },

// 新增：H5单次分段录音
    startH5SingleSegmentRecord(orderId, resolve, reject) {
      this.segmentStartTime = Date.now();
      this.h5Recorder.chunks = [];
      this.h5Recorder.orderId = orderId;
      this.h5Recorder.stopStatusMsg = '';

      const options = {};
      if (this.h5Recorder.mimeType) {
        options.mimeType = this.h5Recorder.mimeType;
      }
      const mediaRecorder = new MediaRecorder(this.h5Recorder.stream, options);

      mediaRecorder.ondataavailable = (e) => {
        if (e.data.size > 0) {
          this.h5Recorder.chunks.push(e.data);
        }
      };

      mediaRecorder.onstop = () => {
        const blob = new Blob(this.h5Recorder.chunks, { type: this.h5Recorder.mimeType || 'audio/webm' });
        const ext = this.h5Recorder.mimeType.includes('mp4') ? 'mp4' : 'webm';
        const fileName = `recording_${orderId}_segment${this.currentSegmentIndex + 1}_${Date.now()}.${ext}`;
        const file = new File([blob], fileName, { type: blob.type });

        // 上传（传递开始/结束时间，分段不提示）
        this.h5UploadFile(
            file,
            orderId,
            this.h5Recorder.stopStatusMsg,
            this.segmentStartTime,
            Date.now(),
            false // 分段上传不提示
        );

        // 如果是循环模式，启动下一段
        if (this.isLoopRecording) {
          // 分段索引自增（在启动下一段前）
          this.currentSegmentIndex += 1;
          // 重置首次开始标记
          this.isFirstRecordStart = false;
          setTimeout(() => {
            this.startH5SingleSegmentRecord(orderId, () => {}, (err) => {
              console.error('H5启动下一段录音失败：', err);
            });
          }, 100); // 短暂延迟避免冲突
        }

        this.h5Recorder.orderId = null;
        this.h5Recorder.stopStatusMsg = '';
      };

      // 启动9分钟分割定时器
      this.loopRecordTimer = setTimeout(() => {
        if (this.isLoopRecording && this.h5Recorder.mediaRecorder?.state === 'recording') {
          this.h5Recorder.mediaRecorder.stop(); // 分割当前段
        }
      }, this.xunhuanTime);

      mediaRecorder.start();
      this.h5Recorder.mediaRecorder = mediaRecorder;
      this.isRecording = true;
      this.currentRecordOrderId = orderId;
      this.setKeepScreenOn();

      // 只有第一次开始录音才提示
      if (this.isFirstRecordStart) {
        uni.showToast({
          title: '录音开始',
          icon: 'none',
          duration: 1500
        });
      }
      resolve();
    },

    // H5 停止录音
    h5StopRecord(isAbnormal = false, statusMsg = '', isManualStop = false) {
      // 关闭循环定时器
      clearTimeout(this.loopRecordTimer);
      this.loopRecordTimer = null;
      // 标记退出循环模式
      this.isLoopRecording = false;

      if (!this.h5Recorder.mediaRecorder || this.h5Recorder.mediaRecorder.state !== 'recording') {
        return;
      }

      this.h5Recorder.stopStatusMsg = statusMsg;
      this.h5Recorder.mediaRecorder.stop();
      this.isRecording = false;
      this.currentRecordOrderId = '';

      this.h5Recorder.stream.getTracks().forEach(track => track.stop());
      this.h5Recorder.stream = null;
      this.h5Recorder.mediaRecorder = null;

      this.cancelKeepScreenOn();

      // 手动/异常停止才提示
      if (isManualStop || isAbnormal) {
        uni.showToast({ title: '录音结束', icon: 'none' });
      }
    },

    // H5 上传文件（替代 uni.uploadFile，因 H5 下对 Blob/File 支持不统一）
    h5UploadFile(file, orderId, statusMsg, startTime, endTime, showToast = false) {
      const that = this;
      const formData = new FormData();
      formData.append('file', file);
      // 传递开始/结束时间（时间戳转字符串）
      formData.append('recording_start_time', startTime.toString());
      formData.append('recording_end_time', endTime.toString());
      formData.append('recording_status_msg', statusMsg);
      formData.append('segment_index', that.currentSegmentIndex + 1); // 分段索引

      // 分段上传不提示，手动/异常才提示
      if (showToast) {
        uni.showToast({ title: '录音结束', icon: 'none' });
      }

      const xhr = new XMLHttpRequest();
      xhr.open('POST', app.globalData.baseurl + 'ApiImageupload/uploadImg/aid/' + app.globalData.aid + '/platform/' + app.globalData.platform + '/session_id/' + app.globalData.session_id);
      xhr.onload = function () {
        if (xhr.status === 200) {
          const data = JSON.parse(xhr.responseText);
          if (data.status == 1) {
            console.log('文件 URL:', data.url);
            app.post('ApiYuyueWorker/addRecording', {
              id: orderId,
              recording_url: data.url,
              recording_status_msg: statusMsg,
              recording_start_time: new Date(startTime).toISOString(), // 格式化时间
              recording_end_time: new Date(endTime).toISOString(),
              segment_index: that.currentSegmentIndex + 1 // 分段序号
            }, function (res2) {
              console.log('录音信息保存成功', res2);
            });
          } else {
            console.log('上传文件失败', data);
          }
        } else {
          console.log('上传网络错误', xhr.status);
        }
      };
      xhr.onerror = function (err) {
        console.log('上传失败', err);
      };
      xhr.send(formData);
    },
    // #endif
    // #ifdef MP-WEIXIN
    // 初始化录音管理器
    initRecordManager() {
      try {
        this.recordManager = uni.getRecorderManager();

        // 先解绑旧监听（兼容写法：如果有旧监听函数，先解绑）
        if (this.recordListeners.onStart && typeof this.recordManager.offStart === 'function') {
          this.recordManager.offStart(this.recordListeners.onStart);
        }
        if (this.recordListeners.onStop && typeof this.recordManager.offStop === 'function') {
          this.recordManager.offStop(this.recordListeners.onStop);
        }
        if (this.recordListeners.onError && typeof this.recordManager.offError === 'function') {
          this.recordManager.offError(this.recordListeners.onError);
        }

        // 重新绑定监听，并保存函数引用
        this.recordListeners.onStart = () => {
          console.log('录音开始', new Date().toLocaleString());
          this.isRecording = true;
          this.isRecorderBusy = true;
        };
        this.recordManager.onStart(this.recordListeners.onStart);

        this.recordListeners.onStop = (res) => {
          console.log('录音停止', res);
          this.isRecording = false;
          this.isRecorderBusy = false;
          this.recordTempPath = res.tempFilePath;
        };
        this.recordManager.onStop(this.recordListeners.onStop);

        this.recordListeners.onError = (err) => {
          console.error('录音错误：', err);
          this.isRecording = false;
          this.isRecorderBusy = false;
          this.recordTempPath = '';
        };
        this.recordManager.onError(this.recordListeners.onError);

      } catch (e) {
        console.error('初始化录音管理器失败：', e);
      }
    },
    //检测录音权限
    checkRecordAuth(callback) {
      const that = this;
      // 1. 先获取小程序权限设置状态
      uni.getSetting({
        success(res) {
          // 2. 判断是否已授权录音权限
          if (res.authSetting['scope.record']) {
            // 已授权：标记状态，执行回调
            that.hasRecordAuth = true;
            console.log('用户已授权麦克风权限');
            callback && callback(true);
          } else {
            // 未授权：主动发起授权请求
            uni.authorize({
              scope: 'scope.record',
              success() {
                // 用户点击「允许」：授权成功
                that.hasRecordAuth = true;
                console.log('麦克风权限授权成功');
                callback && callback(true);
              },
              fail() {
                // 用户点击「拒绝」：引导手动开启
                that.hasRecordAuth = false;
                console.log('用户拒绝了授权麦克风权限');
                uni.showModal({
                  title: '权限提示',
                  content: '需要麦克风权限才能录音，请前往设置开启',
                  confirmText: '去设置',
                  success: (res) => {
                    if (res.confirm) {
                      uni.openSetting({
                        success: (setRes) => {
                          if (setRes.authSetting['scope.record']) {
                            that.hasRecordAuth = true;
                            callback && callback(true);
                          } else {
                            callback && callback(false);
                          }
                        }
                      });
                    } else {
                      callback && callback(false);
                    }
                  }
                });
              }
            });
          }
        },
        fail(err) {
          // 获取权限设置失败（如小程序版本过低）
          that.hasRecordAuth = false;
          console.log('检测麦克风权限失败：' + err.errMsg);
          callback && callback(false);
        }
      });
    },
    // #endif
    // 开启屏幕常亮
    setKeepScreenOn() {
      if (this.isKeepScreenOn) return;

      // #ifdef H5
      if (this.isH5) {
        // H5 使用 Wake Lock API
        if ('wakeLock' in navigator) {
          navigator.wakeLock.request('screen')
              .then(wakeLock => {
                this.h5WakeLock = wakeLock;
                this.isKeepScreenOn = true;
                console.log('H5 屏幕常亮已开启');
              })
              .catch(err => {
                console.error('H5 开启屏幕常亮失败：', err);
              });
        } else {
          console.warn('当前浏览器不支持 Wake Lock API，无法保持屏幕常亮');
        }
      }
      // #endif

      // #ifdef MP-WEIXIN
      if (!this.isH5) {
        // 小程序/App 使用 uni.setKeepScreenOn
        try {
          uni.setKeepScreenOn({
            keepScreenOn: true,
            success: () => {
              this.isKeepScreenOn = true;
              console.log('屏幕常亮已开启');
            },
            fail: (err) => {
              console.error('开启屏幕常亮失败：', err);
            }
          });
        } catch (e) {
          console.error('调用 setKeepScreenOn 异常：', e);
        }
      }
      // #endif
    },

    // 关闭屏幕常亮
    cancelKeepScreenOn() {
      if (!this.isKeepScreenOn) return;

      // #ifdef H5
      if (this.isH5) {
        if (this.h5WakeLock) {
          this.h5WakeLock.release()
              .then(() => {
                this.h5WakeLock = null;
                this.isKeepScreenOn = false;
                console.log('H5 屏幕常亮已关闭');
              })
              .catch(err => {
                console.error('H5 关闭屏幕常亮失败：', err);
              });
        } else {
          this.isKeepScreenOn = false;
        }
      }
      // #endif

      // #ifdef MP-WEIXIN
      if (!this.isH5) {
        try {
          uni.setKeepScreenOn({
            keepScreenOn: false,
            success: () => {
              this.isKeepScreenOn = false;
              console.log('屏幕常亮已关闭');
            },
            fail: (err) => {
              console.error('关闭屏幕常亮失败：', err);
            }
          });
        } catch (e) {
          console.error('调用 cancelKeepScreenOn 异常：', e);
        }
      }
      // #endif
    },

    startRecord(orderId) {
      // #ifdef H5
      if (this.isH5) {
        return this.h5StartRecord(orderId);
      }
      // #endif

      // #ifdef MP-WEIXIN
      if (!this.isH5) {
        return new Promise((resolve, reject) => {
          // 前置校验：二次检查权限
          if (!this.hasRecordAuth) {
            // 权限未就绪时，重新检查权限
            this.checkRecordAuth((authSuccess) => {
              if (!authSuccess) {
                app.post('ApiYuyueWorker/addRecording', {
                  id: orderId,
                  recording_status_msg: '服务人员未授权麦克风权限'
                }, function(res2){
                  console.log('麦克权限异常信息保存成功', res2);
                });
                return reject('无麦克权限，无法开始录音');
              }
              // 权限就绪后继续执行
              this.doStartRecord(orderId, resolve, reject);
            });
          } else {
            // 权限已就绪，直接执行
            this.doStartRecord(orderId, resolve, reject);
          }
        });
      }
      // #endif
    },

    // #ifdef MP-WEIXIN
    // 抽离实际录音启动逻辑
    doStartRecord(orderId, resolve, reject) {
      if (!this.recordManager) {
        this.initRecordManager();
        return reject('录音管理器未初始化');
      }
      if (this.isRecorderBusy || this.recordLock) {
        return reject('录音管理器正忙，请稍后再试');
      }

      try {
        //提前开启屏幕常亮
        this.setKeepScreenOn();

        // 标记进入循环录音模式
        this.isLoopRecording = true;
        this.currentSegmentIndex = 0; // 重置分段索引为0
        this.isFirstRecordStart = true; // 标记第一次开始录音
        // 执行单次录音启动
        this.startSingleSegmentRecord(orderId, resolve, reject);
      } catch (e) {
        // 启动失败则关闭常亮
        this.cancelKeepScreenOn();
        this.isRecorderBusy = false;
        console.error(`开始录音失败（订单${orderId}）：`, e);
        reject(e);
      }
    },
    // #endif

    startSingleSegmentRecord(orderId, resolve, reject) {
      // 记录当前分段开始时间
      this.segmentStartTime = Date.now();
      const options = {
        duration: 1800000, // 最长录音（大于9分钟，避免提前终止）
        sampleRate: 16000,
        numberOfChannels: 1,
        encodeBitRate: 96000,
        format: 'mp3',
        frameSize: 50
      };
      this.currentRecordOrderId = orderId;

      // 原有一次性开始成功回调（新增循环定时器）
      const oneTimeStartHandler = () => {
        console.log(`开始录制订单${orderId}的音频【第${this.currentSegmentIndex + 1}段】`, new Date().toLocaleString());
        // 启动9分钟分割定时器
        this.loopRecordTimer = setTimeout(() => {
          this.splitSegmentRecord(orderId); // 分割当前段并启动下一段
        }, this.xunhuanTime);

        // 只有第一次开始录音才提示
        if (this.isFirstRecordStart) {
          uni.showToast({
            title: '录音开始',
            icon: 'none',
            duration: 1500
          });
          // 首次提示后重置标记
          this.isFirstRecordStart = false;
        }

        if (typeof this.recordManager.offStart === 'function') {
          this.recordManager.offStart(oneTimeStartHandler);
        }
        this.isRecording = true;
        resolve();
      };

      // 原有一次性开始失败回调...
      const oneTimeErrorHandler = (err) => {
        console.error(`启动录音失败（订单${orderId}）：`, err);
        // 启动失败时关闭常亮
        this.cancelKeepScreenOn();
        if (typeof this.recordManager.offError === 'function') {
          this.recordManager.offError(oneTimeErrorHandler);
        }
        this.isRecording = false;
        this.isRecorderBusy = false;
        this.currentRecordOrderId = '';
        reject(err);
      };

      this.recordManager.onStart(oneTimeStartHandler);
      this.recordManager.onError(oneTimeErrorHandler);
      this.recordManager.start(options);
    },

    // 新增：分段分割方法（停止当前段，上传，启动下一段）
    splitSegmentRecord(orderId) {
      // 加锁防止并发分割
      if (this.recordLock || !this.isLoopRecording) return;

      // 清除当前定时器（防止重复触发）
      clearTimeout(this.loopRecordTimer);
      this.loopRecordTimer = null;

      // 记录当前段结束时间
      const segmentEndTime = Date.now();
      const currentIndex = this.currentSegmentIndex + 1;

      return new Promise((resolve) => {
        // 停止当前段录音（仅停止，不上传提示）
        const stopHandler = (res) => {
          this.isRecording = false;
          this.recordTempPath = res.tempFilePath;

          // 上传当前分段（不提示）
          this.uploadRecordFile(
              orderId,
              '',
              this.segmentStartTime,
              segmentEndTime,
              currentIndex,
              false // 分段上传不提示
          );

          // 启动下一段录音（仅当仍在循环模式）
          if (this.isLoopRecording) {
            this.currentSegmentIndex += 1;
            this.startSingleSegmentRecord(orderId, resolve, (err) => {
              console.error(`启动第${this.currentSegmentIndex + 1}段录音失败：`, err);
              resolve();
            });
          } else {
            resolve();
          }
        };

        // 绑定一次性停止回调
        this.recordManager.onStop(stopHandler);
        this.recordManager.stop();
      });
    },

    // 改造stopRecord方法，新增分段停止逻辑
    stopRecord(isAbnormal = false, statusMsg = '', isManualStop = false) {
      if (this.isH5) {
        return this.h5StopRecord(isAbnormal, statusMsg, isManualStop);
      } else {
        return new Promise((resolve, reject) => {
          // 加锁防止并发
          if (this.recordLock) return reject('录音操作中，请稍后');
          this.recordLock = true;

          // 1. 强制终止所有循环定时器（关键：防止分段逻辑继续执行）
          clearTimeout(this.loopRecordTimer);
          this.loopRecordTimer = null;
          // 2. 标记退出循环模式
          this.isLoopRecording = false;

          // 校验是否有正在进行的录音
          if (!this.isRecording || !this.currentRecordOrderId || !this.recordManager) {
            this.recordLock = false;
            this.cancelKeepScreenOn();
            console.log('无正在进行的录音，无需停止');
            return resolve();
          }

          const orderId = this.currentRecordOrderId;
          const segmentIndex = this.currentSegmentIndex + 1;
          const segmentStartTime = this.segmentStartTime;
          const segmentEndTime = Date.now();

          // 定义停止后的回调
          const stopHandler = (res) => {
            this.isRecording = false;
            this.isRecorderBusy = false;
            this.recordTempPath = res.tempFilePath;

            //使用保存的局部变量，而非 this.currentRecordOrderId
            this.uploadRecordFile(
                orderId,        // 使用保存的 orderId
                statusMsg,
                segmentStartTime,
                segmentEndTime,
                segmentIndex,   // 使用保存的索引
                isManualStop || isAbnormal
            );

            // 重置状态
            this.currentSegmentIndex = 0;
            this.currentRecordOrderId = '';
            this.segmentStartTime = 0;

            this.cancelKeepScreenOn();
            this.recordLock = false;
            resolve(res);
          };

          // 定义错误回调
          const errorHandler = (err) => {
            console.error('停止录音失败：', err);
            this.isRecording = false;
            this.isRecorderBusy = false;
            this.recordLock = false;
            this.cancelKeepScreenOn();
            reject(err);
          };

          this.recordManager.onStop(stopHandler);
          this.recordManager.onError(errorHandler);
          this.recordManager.stop();

          // 防呆：超时释放锁
          setTimeout(() => {
            if (this.recordLock) {
              this.recordLock = false;
              this.cancelKeepScreenOn();
              reject('停止录音超时');
            }
          }, 3000);
        });
      }
    },

    // 新增：单次分段停止（内部调用，不终止循环）
    stopSingleSegmentRecord(orderId, segmentEndTime, showToast = false) {
      return new Promise((resolve, reject) => {
        if (this.recordLock) return reject('录音操作中，请稍后');
        this.recordLock = true;

        if (!this.isRecording || !this.currentRecordOrderId || !this.recordManager) {
          this.recordLock = false;
          console.log('无正在进行的录音，无需停止');
          return resolve();
        }

        try {
          const oneTimeStopHandler = (res) => {
            console.log(`录音段${this.currentSegmentIndex + 1}停止`, res);
            if (typeof this.recordManager.offStop === 'function') {
              this.recordManager.offStop(oneTimeStopHandler);
            }

            this.isRecording = false;
            this.isRecorderBusy = false;
            this.recordTempPath = res.tempFilePath;

            // 上传录音文件
            uni.uploadFile({
              url: app.globalData.baseurl + 'ApiImageupload/uploadImg/aid/' + app.globalData.aid + '/platform/' + app.globalData.platform + '/session_id/' + app.globalData.session_id,
              filePath: res.tempFilePath,
              name: 'file',
              formData: {
                'recording_start_time': this.segmentStartTime.toString(),
                'recording_end_time': segmentEndTime.toString(),
                'recording_status_msg': '',
                'segment_index': this.currentSegmentIndex + 1 // 修正分段序号
              },
              success: (uploadRes) => {
                const data = JSON.parse(uploadRes.data);
                if (data.status == 1) {
                  app.post('ApiYuyueWorker/addRecording', {
                    id: orderId,
                    recording_url: data.url,
                    recording_start_time: new Date(this.segmentStartTime).toISOString(),
                    recording_end_time: new Date(segmentEndTime).toISOString(),
                    segment_index: this.currentSegmentIndex + 1 // 修正分段序号
                  }, function (res2) {
                    console.log('录音信息保存成功', res2);
                  });
                } else {
                  console.log('上传文件失败', data);
                }
              },
              fail: (uploadErr) => {
                console.log('上传文件失败', uploadErr);
              },
              complete: () => {
                this.recordLock = false;
                if (showToast) {
                  uni.showToast({ title: '录音结束', icon: 'none' });
                }
                resolve();
              }
            });
          };

          const oneTimeErrorHandler = (err) => {
            console.error(`停止录音失败：`, err);
            // 启动失败时关闭常亮
            this.cancelKeepScreenOn();
            if (typeof this.recordManager.offError === 'function') {
              this.recordManager.offError(oneTimeErrorHandler);
            }
            this.isRecording = false;
            this.isRecorderBusy = false;
            this.recordLock = false;
            reject(err);
          };

          this.recordManager.onStop(oneTimeStopHandler);
          this.recordManager.onError(oneTimeErrorHandler);
          this.recordManager.stop();

        } catch (e) {
          this.recordLock = false;
          console.error(`停止录音异常：`, e);
          reject(e);
        }
      });
    },

    // 独立的录音文件上传方法（统一处理分段）
    uploadRecordFile(orderId, statusMsg, startTime, endTime, segmentIndex, showToast = false) {
      if (!this.recordTempPath && !this.isH5) {
        console.warn('无录音文件路径，跳过上传');
        // 仅记录状态，不上传空文件
        app.post('ApiYuyueWorker/addRecording', {
          id: orderId,
          recording_status_msg: statusMsg || '无录音文件',
          segment_index: segmentIndex
        }, (res) => console.log('录音状态记录成功', res));
        return;
      }

      if (!this.isH5) {
        uni.uploadFile({
          url: app.globalData.baseurl + 'ApiImageupload/uploadImg/aid/' + app.globalData.aid + '/platform/' + app.globalData.platform + '/session_id/' + app.globalData.session_id,
          filePath: this.recordTempPath,
          name: 'file',
          formData: {
            recording_start_time: startTime.toString(),
            recording_end_time: endTime.toString(),
            recording_status_msg: statusMsg,
            segment_index: segmentIndex // 传递正确的分段索引
          },
          success: (uploadRes) => {
            const data = JSON.parse(uploadRes.data);
            if (data.status == 1) {
              app.post('ApiYuyueWorker/addRecording', {
                id: orderId,
                recording_url: data.url,
                recording_status_msg: statusMsg,
                recording_start_time: new Date(startTime).toISOString(),
                recording_end_time: new Date(endTime).toISOString(),
                segment_index: segmentIndex // 保存分段索引
              }, (res2) => {
                console.log(`第${segmentIndex}段录音上传成功`, res2);
                if (showToast) {
                  uni.showToast({ title: '录音已停止', icon: 'none' });
                }
              });
            } else {
              console.error(`第${segmentIndex}段录音上传失败`, data);
            }
          },
          fail: (err) => {
            console.error(`第${segmentIndex}段录音上传失败`, err);
          }
        });
      }
    },

    toggleRecord: async function(orderid, st) {
      var that = this;
      var targetOrderId = orderid;
      console.log('录音方法');
      try {

        // st=2：仅执行开始录音逻辑
        if (st == 2) {
          // 如果当前有其他订单在录音，先停止
          if (that.isRecording && that.currentRecordOrderId !== targetOrderId) {
            uni.showToast({
              title: '当前有正在服务的订单，请先完成订单',
              icon: 'none',
              duration: 1500
            });
            return;
            // that.stopRecord(true, '录音异常中断（切换订单）');
            // console.log(`订单${that.currentRecordOrderId}录音已停止（切换订单），准备启动订单${targetOrderId}录音`);
          }
          // 如果当前未录音，启动录音
          if (!that.isRecording) {
            that.startRecord(targetOrderId);
            console.log('开始录音');
          } else if (that.currentRecordOrderId === targetOrderId) {
            // 已在录制当前订单，提示无需重复开始
            console.log('已在录制当前订单');
          }
        }
        // st=3：仅执行结束录音逻辑
        else if (st == 3) {
          // 仅当正在录制目标订单时才停止
          if (that.isRecording ) {

            // 调用停止录音方法，标记为「手动停止」，触发结束提示
            this.stopRecord(false, '', true).then(() => {
              uni.showToast({ title: '录音已停止', icon: 'none' }); // 结束提示
            }).catch(err => {
              uni.showToast({ title: '录音停止失败：' + err, icon: 'none' });
            });

            // 停止录音：核心修复逻辑
            clearTimeout(this.loopRecordTimer); // 清除循环定时器
            this.isLoopRecording = false;      // 关闭循环录音标记
            this.currentSegmentIndex = 0;      // 重置分段索引
          } else if (!that.isRecording) {
            // 未在录音，提示无需停止
            console.log('未在录音');
          }
          console.log('结束异常');
        }

      } catch (err) {
        console.log('录音操作失败：', err);

        // 重置状态（防止锁死）
        that.isRecording = false;
        that.isRecorderBusy = false;
        that.recordLock = false;
      }
    },

    getdata: function () {
			var that = this;
			app.get('ApiYuyueWorker/orderdetail', {id: that.opt.id}, function (res) {
				if(res.status==0){
					app.alert(res.msg)
					setTimeout(function () {
					  app.goto('dating');
					}, 1000);

				}
				that.orderinfo = res.orderinfo;
				that.prolist = res.prolist;
				that.binfo = res.binfo;
				that.psorder = res.psorder;
				that.worker = res.worker;
				that.yuyue_sign = res.yuyue_sign
				that.nowtime2 = res.nowtime
				that.yanshou_tmpl = res.yanshou_tmpl || 0;
        that.order_recording = res.order_recording || false;
        that.xunhuanTime = res.xunhuanTime || 540000;
				if(res.isdelayed){
					clearInterval(interval2);
					interval2 = setInterval(function () {
						that.nowtime2 = that.nowtime2 + 1;
						that.getdjs();
					}, 1000);
				}
        if(res.yuyuecar){
          that.yuyuecar = true
          if(res.cancancel){
            that.cancancel = res.cancancel;
          }
          if(res.needstartpic){
            that.needstartpic = res.needstartpic;
          }
          if(res.needendpic){
            that.needendpic = res.needendpic;
          }
        }
				if(res.tmplids){
					that.tmplids = res.tmplids;
				}
				that.text = res.text

        // #ifdef H5 || APP-PLUS
        if (app.globalData.map_selection && app.globalData.map_selection == 1) {
          //高德地图
          that.useAmap = true;
          if (that.$refs.Amap) {
            that.$refs.amapRef.refresh();
          }
        }
        // #endif

				that.loaded();
			});
		},
		getdjs: function () {
				var that = this;
				var nowtime = that.nowtime2;
				var psorder = that.psorder
				var totalsec = psorder.createtime * 1 + psorder.delayedtime * 60 - nowtime * 1;
				if (totalsec <= 0) {
					that.psorder.isqd = true;
				} else {
					var houer = Math.floor(totalsec / 3600);
					var min = Math.floor((totalsec - houer * 3600) / 60);
					var sec = totalsec - houer * 3600 - min * 60;
					var djs =  (min < 10 ? '0' : '') + min + '分' + (sec < 10 ? '0' : '') + sec + '秒';
				}
				that.psorder.djs = djs;
			},
    qiangdan: function (e) {
      var that = this;
      var id = e.currentTarget.dataset.id;
      app.confirm('确定要接单吗?', function () {
				app.showLoading('提交中');
        app.post('ApiYuyueWorker/qiangdan', {id: id}, function (data) {
					app.showLoading(false);
					if(data.status==1){
						app.success(data.msg);
						that.subscribeMessage(function () {
							setTimeout(function () {
							  that.getdata();
							}, 1000);
						});
					}else{
					  app.error(data.msg);
						that.subscribeMessage(function () {
							setTimeout(function () {
								app.goto('dating');
							}, 1000);
						});
					}
        });
      });
    },
    setst: function (e) {
      var that = this;
      var id = e.currentTarget.dataset.id;
      var st = e.currentTarget.dataset.st;
			if(st == 2){
				var tips = '确定改为已到店吗?';
				if(that.psorder.resetname){
					tips = '已到达现场';
				}
			}if(st == 3){
				var tips = '确定改为已完成吗?';
				if(that.psorder.resetname){
					tips = '服务已完成';
				}
			}
      app.confirm(tips, function () {
				app.showLoading('提交中');
        app.post('ApiYuyueWorker/setst', {id: id,st:st}, function (data) {
					app.showLoading(false);
          if(data.status==1){
            app.success(data.msg);
            setTimeout(function () {
              that.getdata();

              //录音
              if(that.order_recording && (st == 2 || st == 3)){
                that.toggleRecord(id,st);
              }

            }, 1000);

          }else{
            app.error(data.msg);
          }
        });
      });
    },

		daohang:function(e){
			var that = this;
			var datainfo = that.psorder;
			var binfo = that.binfo
			var orderinfo = that.orderinfo
      var protype = e.currentTarget.dataset.protype;
			var fwtype = e.currentTarget.dataset.fwtype;

      if(protype==1 || fwtype == 2){
      	var list = ['导航到用户'];
      }else{
      	var list = ['导航到商家'];
      }
			uni.showActionSheet({
        itemList: list,
        success: function (res) {
					if(res.tapIndex >= 0){
						if (res.tapIndex == 0) {
							if(protype==1){
								// 用户
								var longitude = datainfo.longitude2
								var latitude = datainfo.latitude2
								var name = datainfo.orderinfo.address
								var address = datainfo.orderinfo.address
							}else{
								if(fwtype != 2){
									// 到店
									var longitude = datainfo.longitude
									var latitude = datainfo.latitude
									var name = datainfo.binfo.name
									var address = datainfo.binfo.address
								}else{
									// 上门
									var longitude = datainfo.longitude2
									var latitude = datainfo.latitude2
									var name = datainfo.orderinfo.address
									var address = datainfo.orderinfo.address
								}
							}
						}
						console.log(longitude);
						console.log(latitude);
						console.log(address);

            //#ifdef H5 || APP-PLUS
            if(app.globalData.map_selection && app.globalData.map_selection == 1){
              var company = name;
              //打开高德地图
              var amapurl = '/pagesD/map/amaplocation?lat=' + latitude + '&lng=' + longitude + '&name=' + encodeURIComponent(company || address) + '&address=' + encodeURIComponent(address);
              app.goto(amapurl);
              return;
            }
            //#endif

						uni.openLocation({
						 latitude:parseFloat(latitude),
						 longitude:parseFloat(longitude),
						 name:name,
						 address:address,
						 scale: 13
						})
					}
				}
			});
		},
		call:function(e){
			var tel = e.currentTarget.dataset.tel;
			uni.makePhoneCall({
				phoneNumber: tel
			});
		},
    openLocation:function(e){
    	var latitude = parseFloat(e.currentTarget.dataset.latitude);
    	var longitude = parseFloat(e.currentTarget.dataset.longitude);
    	var address = e.currentTarget.dataset.address;

      //#ifdef H5 || APP-PLUS
      if(app.globalData.map_selection && app.globalData.map_selection == 1){
        var company = address;
        //打开高德地图
        var amapurl = '/pagesD/map/amaplocation?lat=' + latitude + '&lng=' + longitude + '&name=' + encodeURIComponent(company || address) + '&address=' + encodeURIComponent(address);
        app.goto(amapurl);
        return;
      }
      //#endif

    	uni.openLocation({
    	 latitude:latitude,
    	 longitude:longitude,
    	 name:address,
    	 scale: 13
    	})
    },
		confirmOrder:function(e){
			var that = this;
			var id = e.currentTarget.dataset.id;
			var st = e.currentTarget.dataset.st;
			var tips = '确定要接受该订单吗?';
			if(st == 2){
				var tips = '确定拒绝该订单吗?';
			}
			app.confirm(tips, function () {
				app.showLoading('提交中');
			  app.post('ApiYuyueWorker/confirmOrder', {id: id,st:st}, function (data) {
					app.showLoading(false);
			    app.success(data.msg);
			    setTimeout(function () {
			      app.goto('/yuyue/yuyue/jdorderlist','redirect')
			    }, 1000);
			  });
			});
		}
  }
}
</script>
<style>

.map{width:100%;height:500rpx;overflow:hidden}
.ordertop{width:100%;height:220rpx;padding:50rpx 0 0 70rpx}
.ordertop .f1{color:#fff}
.ordertop .f1 .t1{font-size:32rpx;height:60rpx;line-height:60rpx}
.ordertop .f1 .t2{font-size:24rpx}

.order-box{ width: 94%;margin:20rpx 3%;padding:6rpx 3%; background: #fff;border-radius:8px}
.order-box .head{ display:flex;width:100%; border-bottom: 1px #f5f5f5 solid; height:88rpx; line-height:88rpx; overflow: hidden; color: #999;}
.order-box .head .f1{display:flex;align-items:center;color:#222222;font-size: 26rpx;}
.order-box .head .f1 .img{width:24rpx;height:24rpx;margin-right:4px}
.order-box .head .f1 .t1{color:#06A051;margin-right:10rpx}
.order-box .head .f2{color:#FF6F30}
.order-box .head .f2 .t1{font-size:36rpx;margin-right:4rpx}
.order-box .head .f2 .t11{font-size:30rpx;color: #999;}

.order-box .content{display:flex;justify-content:space-between;width: 100%; padding:16rpx 0px;border-bottom: 1px solid #f5f5f5;position:relative}
.order-box .content .f1{width:100rpx;display:flex;flex-direction:column;align-items:center}
.order-box .content .f1 .t1{display:flex;flex-direction:column;align-items:center}
.order-box .content .f1 .t1 .x1{color:#FF6F30;font-size:28rpx;font-weight:bold}
.order-box .content .f1 .t1 .x2{color:#999999;font-size:24rpx;margin-bottom:8rpx}
.order-box .content .f1 .t2 .img{width:12rpx;height:36rpx}

.order-box .content .f1 .t3{display:flex;flex-direction:column;align-items:center}
.order-box .content .f1 .t3 .x1{color:#FF6F30;font-size:28rpx;font-weight:bold}
.order-box .content .f1 .t3 .x2{color:#999999;font-size:24rpx}
.order-box .content .f2{}
.order-box .content .f2 .t1{font-size:36rpx;color:#222222;font-weight:bold;line-height:50rpx;margin-bottom:6rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;overflow:hidden;}
.order-box .content .f2 .t2{font-size:24rpx;color:#222222;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;overflow:hidden;}
.order-box .content .f2 .t3{font-size:36rpx;color:#222222;font-weight:bold;line-height:50rpx;margin-top:30rpx;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;overflow:hidden;}
.order-box .content .f3 .img{width:72rpx;height:168rpx}

.orderinfo{width: 94%;margin:20rpx 3%;margin-top:10rpx;padding: 14rpx 3%;background: #FFF;border-radius:8px}
.orderinfo .box-title{color:#161616;font-size:30rpx;height:80rpx;line-height:80rpx;font-weight:bold}
.orderinfo .item{display:flex;width:100%;padding:10rpx 0;}
.orderinfo .item .t1{width:200rpx;color:#161616}
.orderinfo .item .t2{flex:1;text-align:right;color:#222222}
.orderinfo .item .red{color:red}

.bottom{ width: 100%;background: #fff; position: fixed; bottom: 0px;left: 0px;display:flex;justify-content:flex-end;align-items:center;z-index: 1;}
.bottom .f1{width:188rpx;display:flex;align-items:center;flex-direction:column;font-size:20rpx;color:#373C55;border-right:1px solid #EAEEED}
.bottom .f1 .img{width:44rpx;height:44rpx}
.bottom .f2{width:188rpx;display:flex;align-items:center;flex-direction:column;font-size:20rpx;color:#373C55}
.bottom .f2 .img{width:44rpx;height:44rpx}
.bottom .btn1{flex:1;background:linear-gradient(-90deg, #06A051 0%, #03B269 100%);height:100rpx;line-height:100rpx;color:#fff;text-align:center;font-size:32rpx}
.fwtype1{background: linear-gradient(-90deg, #06A051 0%, #03B269 100%);color: #fff;border-radius: 8rpx;
	text-align: center;margin: 24rpx 10rpx;padding: 5rpx 8rpx;line-height: 33rpx;font-size: 22rpx;}
.fwtype2{background: #FF6F30;color: #fff;border-radius: 8rpx;text-align: center;margin: 24rpx 8rpx;padding: 5rpx 10rpx;line-height: 33rpx;font-size: 22rpx;}
.img-box {flex-wrap: wrap;}
.img-box .pic-img{width: 200rpx;margin: 10rpx;}
.img-box image{width: 100%;height: 100%;}

.wb-ba{word-break: break-all;}
.link-tel {text-decoration: underline;}

/* H5 PC 居中；窄屏 max-width 不生效与原来一致；专用类不误伤其他 .bottom */
.yuyue_yuyue_jdorderdetail_bottom{max-width:750px;left:50%;transform:translateX(-50%);box-sizing:border-box;}
</style>