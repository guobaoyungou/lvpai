<template>
  <view class="sign-page">
    <!-- 顶部：活动名称 + 签到状态 + 倒计时 -->
    <view class="sign-header">
      <view class="activity-name">
        <text>{{signSet.name || ''}}</text>
      </view>
      <view class="status-box">
        <text class="status-dot" :class="signSet.sign_class"></text>
        <text class="status-text">{{ signSet.sign_status_name}}</text>
      </view>
      <view class="time-box" id="countDownText" v-if="countDown > 0 && countDownText">
        <text class="time-label">距可打卡还剩</text>
        <text class="time-value">{{ countDownText }}</text>
      </view>
    </view>

    <!-- 中间：地图组件 + 定位围栏 + 双按钮 -->
    <view class="map-container" v-if="showMaps">
      <!-- H5 端根据 mapType 渲染高德地图或腾讯地图 -->
      <!-- #ifdef H5 -->
      <view v-if="mapType === 'amap'" id="amap-container" class="sign-map amap-container"></view>
      <map
          v-else
          ref="signMap"
          class="sign-map"
          :latitude="mapLat"
          :longitude="mapLng"
          :scale="mapScale"
          :markers="markers"
          :circles="circles"
          show-location
          @regionchange="handleMapRegionChange"
      ></map>
      <!-- #endif -->
      <!-- #ifndef H5 -->
      <map
          ref="signMap"
          class="sign-map"
          :latitude="mapLat"
          :longitude="mapLng"
          :scale="mapScale"
          :markers="markers"
          :circles="circles"
          show-location
          @regionchange="handleMapRegionChange"
      ></map>
      <!-- #endif -->

      <!-- 地图操作按钮组 -->
      <view class="map-btn-group">
        <!-- 查看围栏按钮（蓝色） -->
        <view class="map-btn" @click="moveToFenceLocation">
          <view class="fence-icon"></view>
        </view>
        <!-- 定位当前位置按钮（红色水滴形） -->
        <view class="map-btn" @click="moveToCurrentLocation">
          <view class="location-icon"></view>
        </view>
      </view>
    </view>
    <view v-else class="map-placeholder"></view>

    <!-- 照片预览 + 拍照入口 -->
    <view class="photo-section" v-if="signSet.qdpz">
      <view class="section-title">现场照片</view>
      <view class="photo-wrapper">
        <view v-if="photoUrl" class="has-photo-box" @click="previewPhoto">
          <image :src="photoUrl" mode="aspectFill" class="preview-img"></image>
          <view class="photo-tip"></view>
        </view>
        <!-- 微信H5专用：纯点击，无input嵌套 -->
        <view v-else class="empty-photo" @tap="takePhoto">
          <text class="camera-icon">📷</text>
          <text class="empty-tip">点击拍照</text>
        </view>
        <view v-if="photoUrl" class="delete-photo-btn" @click="clearPhoto">
          <text class="delete-icon">🗑️</text>
          <text class="delete-text">删除</text>
        </view>
      </view>
    </view>

    <!-- 底部提交按钮 -->
    <view class="submit-section" v-if="signSet.tj_button">
      <view class="submit-btn" @click="submitSign">
        <text>{{ signSet.tj_button}}</text>
      </view>
    </view>

    <view class="safe-bottom"></view>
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
      opt: {},
      loading: false,
      countDown: '',
      countDownText: '',
      countDownTimer: null,
      // 围栏配置（默认初始化为数字类型，避免字符串解析问题）
      centerLat: 0,
      centerLng: 0,
      fenceRadius: 0,
      mapLat: 0,
      mapLng: 0,
      mapScale: 16,
      markers: [],
      circles: [],
      signSet: {}, // 改为对象，原数组类型不合理
      signLog: [],
      photoUrl: '',
      locationInfo: {
        latitude: 0,
        longitude: 0,
        address: ''
      },
      uploadUrl: app.globalData.baseurl + 'ApiImageupload/uploadImg/aid/' + app.globalData.aid + '/platform/' + app.globalData.platform + '/session_id/' + app.globalData.session_id,
      mapContext: null, // 地图上下文
      isMapReady: false, // 地图是否初始化完成
      isH5CameraSupported: true, // 标记H5相机是否支持
      showMaps: true,        // 控制地图组件的 v-if
      domReady: false,      // 页面 DOM 是否就绪（H5 高德地图需要）
      // H5 端地图类型：tencent=腾讯地图，amap=高德地图
      mapType: 'tencent',
      amapKey: '',
      amapSecurityConfig: '',
      amapMap: null,
      amapMarker: null,
      amapCircle: null,
      amapInfoWindow: null,
    };
  },
  watch: {
    showMaps(val) {
      // #ifdef H5
      if (val && this.mapType === 'amap') {
        // 地图恢复显示后，重新初始化高德地图（v-if 导致容器重建，resize 无效）
        this.$nextTick(() => {
          this.reinitAMap();
        });
      }
      // #endif
    }
  },
  onLoad(opt) {
    this.opt = app.getopts(opt);
    this.getdata();
  },
  onReady() {
    // 页面渲染完成后创建地图上下文（兼容H5/小程序）
    this.domReady = true;
    this.initMapContext();
  },
  onPullDownRefresh() {
    this.getdata();
  },
  onUnload() {
    clearInterval(this.countDownTimer);
    // #ifdef H5
    this.destroyAMap();
    // #endif
  },
  methods: {
    // 初始化地图上下文
    initMapContext() {
      // #ifdef H5
      // H5 端使用高德地图时，不需要创建 uni mapContext
      if (this.mapType === 'amap') {
        return;
      }
      // H5端需延迟确保map组件渲染完成
      setTimeout(() => {
        this.mapContext = uni.createMapContext('signMap', this);
        this.isMapReady = true;
      }, 500);
      // #endif
      // #ifndef H5
      this.mapContext = uni.createMapContext('signMap', this);
      this.isMapReady = true;
      // #endif
    },
    getdata() {
      const that = this;
      that.loading = true;
      app.get('ApiHuodongBaoming/sign', { id: that.opt.id }, function (res) {
        that.loading = false;
        if (res.status === 0) {
          app.error(res.msg);
          return;
        }
        that.signSet = res.set || {};
        that.signLog = res.log || [];

        // H5 端根据后台参数选择地图类型（兼容字段 map_type / mapType，值支持 tencent/qq/1 或 amap/gaode/2）
        // #ifdef H5
        var map_info = that.signSet.map_info
        // 读取地图类型（默认为 qq）
        if(map_info.map_selection ==1){
          that.mapType = 'amap';
        }else{
          that.mapType = 'tencent';
        }

        that.amapKey = map_info.map_key_amap;
        // #endif

        // 围栏配置（转换为数字类型，避免字符串导致H5渲染失败）
        const lat = Number(that.signSet.sign_fanwei_lat) || 0;
        const lng = Number(that.signSet.sign_fanwei_lng) || 0;
        const radius = Number(that.signSet.sign_fanwei_range) || 0;
        if (lat && lng && radius) {
          that.centerLat = lat;
          that.centerLng = lng;
          that.fenceRadius = radius;
        }

        that.countDown = Number(that.signSet.daojis) || 0;

        // 先初始化定位，再初始化围栏（确保数据就绪）
        that.getUserLocation().then(() => {
          that.initMapFence();
          // #ifdef H5
          if (that.mapType === 'amap') {
            that.renderAMapWhenReady();
          }
          // #endif
        }).catch(() => {
          // 定位失败也继续初始化地图（以围栏为中心）
          that.initMapFence();
          // #ifdef H5
          if (that.mapType === 'amap') {
            that.renderAMapWhenReady();
          }
          // #endif
        });
        that.startCountDown();
      });
    },
    // 统一地图类型字段：只返回 tencent 或 amap
    normalizeMapType(val) {
      if (!val) return 'tencent';
      const t = val.toString().toLowerCase();
      if (['amap', 'gaode', '2', '高德'].includes(t)) return 'amap';
      return 'tencent';
    },
    // 优化围栏初始化（兼容H5端显示）
    initMapFence() {
      if (!this.centerLat || !this.centerLng || !this.fenceRadius) return;

      // 统一circles配置，优化H5兼容性
      const circleConfig = {
        latitude: this.centerLat,
        longitude: this.centerLng,
        radius: this.fenceRadius,
        strokeWidth: 4,
        // H5端增强渲染：调整颜色透明度和边框，确保显示
        color: '#065FFE',
        fillColor: 'rgba(6, 95, 254, 0.2)', // 提高透明度，避免H5渲染异常
        zIndex: 5 // 增加层级，避免被覆盖
      };

      // #ifdef H5
      // H5 端使用高德地图时，围栏在高德地图初始化后单独绘制
      if (this.mapType === 'amap') {
        return;
      }
      this.circles = [circleConfig];
      // 强制触发视图更新
      this.$nextTick(() => {
        if (this.isMapReady) {
          // H5端主动更新地图视角，确保围栏可见
          this.mapContext?.includePoints({
            points: [{ latitude: this.centerLat, longitude: this.centerLng }],
            padding: [100, 100, 100, 100]
          });
        }
      });
      // #endif

      // #ifndef H5
      this.circles = [{
        ...circleConfig,
        color: '#0055FF',
        strokeWidth: 3,
        fillColor: 'rgba(6, 95, 254, 0.15)'
      }];
      // #endif
    },
    // 获取定位（改为Promise，确保顺序执行）
    getUserLocation() {
      return new Promise((resolve, reject) => {
        const that = this;

        // #ifdef H5
        // H5 端优先使用浏览器原生定位，避免 uni.getLocation 在某些浏览器中的 then 报错
        if (typeof navigator !== 'undefined' && navigator.geolocation) {
          navigator.geolocation.getCurrentPosition(
              (position) => {
                let lat = position.coords.latitude;
                let lng = position.coords.longitude;
                // 转换为 GCJ-02（国内地图统一使用）
                const gcj = that.wgs84ToGcj02(lat, lng);
                lat = gcj.latitude;
                lng = gcj.longitude;

                that.locationInfo = { latitude: lat, longitude: lng, address: '当前位置' };
                that.mapLat = lat;
                that.mapLng = lng;
                that.mapScale = 17;
                that.markers = [{
                  id: 1,
                  latitude: lat,
                  longitude: lng,
                  width: 30,
                  height: 30,
                  callout: { content: '当前位置', color: '#333', fontSize: 12, borderRadius: 4, bgColor: '#fff', padding: 4, display: 'ALWAYS' }
                }];
                resolve();
              },
              (err) => { /* 错误处理保持不变 */ },
              { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 } // 提高精度
          );
          return;
        }
        // #endif

        // 小程序端保持原有逻辑
        if (!uni.getLocation) {
          app.error('当前环境不支持定位');
          reject();
          return;
        }
        uni.getLocation({
          type: 'gcj02',
          altitude: false,
          success: (res) => {
            const { latitude, longitude } = res;
            that.locationInfo = {
              latitude,
              longitude,
              address: res.address || '未知位置'
            };
            that.mapLat = latitude;
            that.mapLng = longitude;
            that.mapScale = 17;
            that.markers = [{
              id: 1,
              latitude,
              longitude,
              width: 30,
              height: 30,
              callout: {
                content: '当前位置',
                color: '#333',
                fontSize: 12,
                borderRadius: 4,
                bgColor: '#fff',
                padding: 4,
                display: 'ALWAYS'
              }
            }];
            resolve();
          },
          fail: (err) => {
            console.log('定位失败', err);
            app.error(err.errMsg || '定位失败');
            reject(err);
          }
        });
      });
    },
    // 回到我的位置（兼容H5主动控制视角）
    moveToCurrentLocation() {
      if (!this.locationInfo.latitude || !this.locationInfo.longitude) {
        return app.error('定位未获取');
      }
      const { latitude, longitude } = this.locationInfo;

      // 更新地图中心数据
      this.mapLat = latitude;
      this.mapLng = longitude;
      this.mapScale = 17;

      // ★ 关键修复：强制更新 markers，确保图标显示
      this.markers = [{
        id: 1,
        latitude,
        longitude,
        width: 30,
        height: 30,
        callout: { content: '当前位置', color: '#333', fontSize: 12, borderRadius: 4, bgColor: '#fff', padding: 4, display: 'ALWAYS' }
      }];

      // 高德地图走独立逻辑
      // #ifdef H5
      if (this.mapType === 'amap') {
        if (this.amapMap) {
          this.setAMapMarker(latitude, longitude, '当前位置');
          this.amapMap.setZoomAndCenter(17, [longitude, latitude]);
        }
        return;
      }
      // #endif

      // 腾讯地图/小程序端：使用 includePoints 确保视野包含该点
      if (this.isMapReady && this.mapContext) {
        this.mapContext.includePoints({
          points: [{ latitude, longitude }],
          padding: [50, 50, 50, 50]
        });
      }
    },
    // 查看围栏范围（兼容H5）
    moveToFenceLocation() {
      if (!this.centerLat || !this.centerLng) {
        return app.error('暂无围栏信息');
      }
      // 更新数据
      this.mapLat = this.centerLat;
      this.mapLng = this.centerLng;
      this.mapScale = 14;

      // #ifdef H5
      if (this.mapType === 'amap') {
        this.ensureAMapReady().then(() => {
          this.setAMapCircle(this.centerLat, this.centerLng, this.fenceRadius);
          this.amapMap.setFitView([this.amapCircle], false, [100, 100, 100, 100], 16);
        }).catch(err => console.error('查看围栏失败', err));
        return;
      }
      // #endif

      // H5端主动控制视角
      if (this.isMapReady && this.mapContext) {
        this.mapContext.includePoints({
          points: [{ latitude: this.centerLat, longitude: this.centerLng }],
          padding: [100, 100, 100, 100],
          scale: 14
        });
      }
    },
    // 监听地图区域变化（H5端标记地图是否被手动滑动）
    handleMapRegionChange(e) {
      // 仅监听结束事件，避免频繁触发
      if (e.type === 'end') {
        this.isMapReady = true; // 滑动后确认地图就绪
      }
    },
    // ==================== H5 高德地图专用方法 ====================
    // #ifdef H5
    // 动态加载高德地图 JSAPI（只加载一次）
    loadAMapScript() {
      return new Promise((resolve, reject) => {
        if (typeof window === 'undefined') {
          return reject('非 H5 环境');
        }
        if (window.AMap) {
          return resolve(window.AMap);
        }
        if (window._amapScriptPromise) {
          return window._amapScriptPromise.then(resolve).catch(reject);
        }
        if (!this.amapKey) {
          return reject('缺少高德地图 Key');
        }
        window._amapScriptPromise = new Promise((res, rej) => {
          if (this.amapSecurityConfig) {
            window._AMapSecurityConfig = window._AMapSecurityConfig || {};
            window._AMapSecurityConfig.securityJsCode = this.amapSecurityConfig;
          }
          const script = document.createElement('script');
          script.type = 'text/javascript';
          script.src = 'https://webapi.amap.com/maps?v=2.0&key=' + this.amapKey;
          script.onerror = () => rej('高德地图脚本加载失败');
          script.onload = () => {
            if (window.AMap) {
              res(window.AMap);
            } else {
              rej('高德地图初始化失败');
            }
          };
          document.head.appendChild(script);
        });
        window._amapScriptPromise.then(resolve).catch(reject);
      });
    },
    // 等待 DOM 就绪后初始化高德地图
    ensureAMapReady() {
      return new Promise((resolve, reject) => {
        if (this.amapMap) return resolve();
        if (!this.amapKey) return reject('缺少高德地图 Key');
        if (!this.domReady) {
          const check = setInterval(() => {
            if (this.domReady) {
              clearInterval(check);
              this.doInitAMap().then(resolve).catch(reject);
            }
          }, 50);
          setTimeout(() => {
            clearInterval(check);
            reject('等待地图容器超时');
          }, 5000);
          return;
        }
        this.doInitAMap().then(resolve).catch(reject);
      });
    },
    doInitAMap() {
      return this.loadAMapScript().then(AMap => {
        return new Promise((resolve, reject) => {
          this.$nextTick(() => {
            try {
              const centerLng = this.mapLng || this.centerLng || 116.397428;
              const centerLat = this.mapLat || this.centerLat || 39.90923;
              this.amapMap = new AMap.Map('amap-container', {
                zoom: this.mapScale || 16,
                center: [centerLng, centerLat],
                viewMode: '2D'
              });
              this.amapMap.on('moveend', () => {
                this.isMapReady = true;
              });
              this.isMapReady = true;
              resolve();
            } catch (e) {
              reject(e);
            }
          });
        });
      });
    },
    // 设置/更新高德地图当前位置标记
    setAMapMarker(latitude, longitude, content) {
      if (!this.amapMap) return;
      const AMap = window.AMap;
      if (this.amapMarker) {
        this.amapMarker.setPosition([longitude, latitude]);
      } else {
        this.amapMarker = new AMap.Marker({
          position: [longitude, latitude],
          map: this.amapMap
        });
      }
      if (this.amapInfoWindow) {
        this.amapInfoWindow.setContent(content);
        this.amapInfoWindow.open(this.amapMap, [longitude, latitude]);
      } else {
        this.amapInfoWindow = new AMap.InfoWindow({
          content: content,
          offset: new AMap.Pixel(0, -30)
        });
        this.amapInfoWindow.open(this.amapMap, [longitude, latitude]);
      }
    },
    // 设置/更新高德地图围栏圆
    setAMapCircle(latitude, longitude, radius) {
      if (!this.amapMap) return;
      const AMap = window.AMap;
      if (this.amapCircle) {
        this.amapCircle.setCenter([longitude, latitude]);
        this.amapCircle.setRadius(radius);
      } else {
        this.amapCircle = new AMap.Circle({
          center: [longitude, latitude],
          radius: radius,
          strokeColor: '#065FFE',
          strokeOpacity: 0.8,
          strokeWeight: 4,
          fillColor: '#065FFE',
          fillOpacity: 0.2,
          zIndex: 5
        });
        this.amapMap.add(this.amapCircle);
      }
    },
    // 在数据就绪后渲染高德地图覆盖物及视角
    renderAMapWhenReady() {
      if (this.mapType !== 'amap') return;
      this.ensureAMapReady().then(() => {
        // 优先显示当前位置；有围栏时只绘制围栏，不移动视野
        if (this.centerLat && this.centerLng && this.fenceRadius) {
          this.setAMapCircle(this.centerLat, this.centerLng, this.fenceRadius);
        }
        if (this.locationInfo.latitude && this.locationInfo.longitude) {
          this.setAMapMarker(this.locationInfo.latitude, this.locationInfo.longitude, '当前位置');
          this.amapMap.setZoomAndCenter(17, [this.locationInfo.longitude, this.locationInfo.latitude]);
        } else if (this.centerLat && this.centerLng) {
          // 无定位时回退到围栏中心
          this.amapMap.setZoomAndCenter(14, [this.centerLng, this.centerLat]);
        }
      }).catch(err => {
        console.error('高德地图初始化失败', err);
        app.error(typeof err === 'string' ? err : '高德地图初始化失败');
      });
    },
    // 销毁高德地图实例
    destroyAMap() {
      if (this.amapMap) {
        try {
          this.amapMap.destroy();
        } catch (e) {
          console.error('销毁高德地图失败', e);
        }
        this.amapMap = null;
        this.amapMarker = null;
        this.amapCircle = null;
        this.amapInfoWindow = null;
      }
    },
    // 高德地图容器重建后重新初始化
    reinitAMap() {
      if (this.mapType !== 'amap') return;
      this.destroyAMap();
      this.renderAMapWhenReady();
    },
    // #endif
    // 全屏预览图片
    previewPhoto() {
      if (!this.photoUrl) return;
      uni.previewImage({ urls: [this.photoUrl], current: this.photoUrl });
    },
    // 倒计时
    startCountDown() {
      clearInterval(this.countDownTimer); // 先清理旧定时器
      if (this.countDown <= 0) {
        this.countDownText = '00:00';
        return;
      }
      this.countDownTimer = setInterval(() => {
        if (this.countDown <= 0) {
          clearInterval(this.countDownTimer);
          this.countDownText = '00:00';
          return;
        }
        this.countDown--;
        const total = this.countDown;
        const hours = Math.floor(total / 3600);
        const minutes = Math.floor((total % 3600) / 60);
        const seconds = total % 60;

        if (hours > 0) {
          this.countDownText = `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        } else {
          this.countDownText = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        }
      }, 1000);
    },
    // 上传图片
    uploadImage(filePath) {
      return new Promise((resolve, reject) => {
        this.photoUploading = true;
        // #ifdef H5
        // H5端不走这个方法（单独处理），直接reject避免冲突
        reject('H5端使用独立上传逻辑');
        // #endif
        // #ifndef H5
        app.showLoading('上传中');
        uni.uploadFile({
          url: this.uploadUrl,
          filePath: filePath,
          name: 'file',
          header: {
            'content-type': 'multipart/form-data'
          },
          success: (res) => {
            this.photoUploading = false;
            app.showLoading(false);
            try {
              const data = JSON.parse(res.data);
              if (data.status === 1 && data.url) {
                resolve(data.url);
              } else {
                app.error(data.msg || '图片上传失败');
                reject(data.msg || '图片上传失败');
              }
            } catch (e) {
              app.error('上传结果解析失败');
              reject('上传结果解析失败');
            }
          },
          fail: (err) => {
            this.photoUploading = false;
            app.showLoading(false);
            app.error('图片上传失败，请检查网络');
            reject(err);
          }
        });
        // #endif
      });
    },
    checkH5CameraSupport() {
      // #ifdef H5
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        this.isH5CameraSupported = false;
        app.error('当前浏览器不支持相机功能，请更换浏览器重试');
      }
      // #endif
    },
    // 拍照（禁用相册）
    takePhoto() {
      // #ifdef H5
      if (this.photoUploading) return;

      // --- 新增：隐藏地图 ---
     // this.showMaps = false;

      const input = document.createElement('input');
      input.type = 'file';
      input.accept = 'image/*';
      input.capture = 'environment';
      input.style.display = 'none';

      input.onchange = (e) => {
        const file = e.target.files[0];
        if (!file) {
          // 用户取消，恢复地图
          this.showMaps = true;
          document.body.removeChild(input);
          return;
        }
        this.uploadWxH5File(file);
        document.body.removeChild(input);
      };

      document.body.appendChild(input);
      input.click();
      // #endif

      // #ifndef H5
      // 小程序端保持原样
      if (this.photoUploading) return;
      uni.chooseImage({
        count: 1,
        sizeType: ['compressed'],
        sourceType: ['camera'],
        success: async (res) => {
          const serverUrl = await this.uploadImage(res.tempFilePaths[0]);
          this.photoUrl = serverUrl;
        }
      });
      // #endif
    },
    uploadWxH5File(file) {
      this.photoUploading = true;
      uni.showLoading({ title: '上传中', mask: true });

      const formData = new FormData();
      formData.append('file', file);

      const xhr = new XMLHttpRequest();
      xhr.open('POST', this.uploadUrl);
      xhr.onload = () => {
        this.photoUploading = false;
        uni.hideLoading();
        try {
          const res = JSON.parse(xhr.responseText);
          if (res.status === 1) {
            // 先更新图片链接
            this.photoUrl = res.url;
            // 延迟一帧后恢复地图，确保 photoUrl 的更新已完成
            this.$nextTick(() => {
              this.showMaps = true;
            });
          } else {
            uni.showToast({ title: res.msg, icon: 'none' });
            this.showMaps = true; // 恢复地图
          }
        } catch (e) {
          uni.showToast({ title: '上传失败', icon: 'none' });
          this.showMaps = true;
        }
      };
      xhr.onerror = () => {
        this.photoUploading = false;
        uni.hideLoading();
        uni.showToast({ title: '网络错误', icon: 'none' });
        this.showMaps = true;
      };
      xhr.send(formData);
    },
    resetInput() {
      // #ifdef H5
      const input = document.getElementById('h5-camera-input');
      if (input) input.value = '';
      // #endif
    },
    // H5拍照处理
    handleH5FileChange(e) {
      const file = e.target.files?.[0];
      if (!file || !file.type.startsWith('image/')) {
        return;
      }

      this.photoUploading = true;
      app.showLoading('上传中');

      // 核心修复：H5端用FormData + uni.request上传（最稳方案）
      const formData = new FormData();
      formData.append('file', file);

      uni.request({
        url: this.uploadUrl,
        method: 'POST',
        header: {}, // 注意：不要手动设置Content-Type，浏览器会自动生成boundary
        data: formData,
        success: (res) => {
          this.photoUploading = false;
          app.showLoading(false);

          const data = typeof res.data === 'string' ? JSON.parse(res.data) : res.data;
          if (data.status === 1 && data.url) {
            this.photoUrl = data.url;
          } else {
            app.error(data.msg || '上传失败');
          }
        },
        fail: () => {
          this.photoUploading = false;
          app.showLoading(false);
          app.error('网络错误，请重试');
        }
      });
    },
    // 删除照片
    clearPhoto() {
      this.photoUrl = '';
    },
    // 提交数据
    submitSign() {
      const that = this;
      if (that.photoUploading) return app.error('图片正在上传中，请稍候');
      that.loading = true;
      app.showLoading('提交中');

      app.post('ApiHuodongBaoming/saveSign', {
        latitude: that.locationInfo.latitude,
        longitude: that.locationInfo.longitude,
        photo_url: that.photoUrl,
        id: that.opt.id
      }, (res) => {
        that.loading = false;
        app.showLoading(false);
        if (res.status === 1) {
          app.alert(res.msg, () => {
            // 核心：返回前刷新上一页
            const pages = getCurrentPages();
            const prevPage = pages[pages.length - 2];
            if (prevPage) {
              (prevPage.$vm || prevPage).getdata(); // 假设上一页的刷新方法叫 getdata()
            }

            setTimeout(function(){
              app.goback();
            },500)
            //that.getdata();
          });
        } else {
          app.alert(res.msg);
        }
      }, (err) => {
        that.loading = false;
        app.showLoading(false);
        app.error('提交失败，请重试');
      });
    },
    // WGS-84 转 GCJ-02（轻量算法，适用于国内）
    wgs84ToGcj02(lat, lon) {
      const pi = 3.14159265358979324;
      const a = 6378245.0;
      const ee = 0.00669342162296594323;
      let dLat = this.transformLat(lon - 105.0, lat - 35.0);
      let dLon = this.transformLon(lon - 105.0, lat - 35.0);
      const radLat = lat / 180.0 * pi;
      let magic = Math.sin(radLat);
      magic = 1 - ee * magic * magic;
      const sqrtMagic = Math.sqrt(magic);
      dLat = (dLat * 180.0) / ((a * (1 - ee)) / (magic * sqrtMagic) * pi);
      dLon = (dLon * 180.0) / (a / sqrtMagic * Math.cos(radLat) * pi);
      return {
        latitude: lat + dLat,
        longitude: lon + dLon
      };
    },
    transformLat(x, y) {
      let ret = -100.0 + 2.0 * x + 3.0 * y + 0.2 * y * y + 0.1 * x * y + 0.2 * Math.sqrt(Math.abs(x));
      ret += (20.0 * Math.sin(6.0 * x * Math.PI) + 20.0 * Math.sin(2.0 * x * Math.PI)) * 2.0 / 3.0;
      ret += (20.0 * Math.sin(y * Math.PI) + 40.0 * Math.sin(y / 3.0 * Math.PI)) * 2.0 / 3.0;
      ret += (160.0 * Math.sin(y / 12.0 * Math.PI) + 320 * Math.sin(y * Math.PI / 30.0)) * 2.0 / 3.0;
      return ret;
    },
    transformLon(x, y) {
      let ret = 300.0 + x + 2.0 * y + 0.1 * x * x + 0.1 * x * y + 0.1 * Math.sqrt(Math.abs(x));
      ret += (20.0 * Math.sin(6.0 * x * Math.PI) + 20.0 * Math.sin(2.0 * x * Math.PI)) * 2.0 / 3.0;
      ret += (20.0 * Math.sin(x * Math.PI) + 40.0 * Math.sin(x / 3.0 * Math.PI)) * 2.0 / 3.0;
      ret += (150.0 * Math.sin(x / 12.0 * Math.PI) + 300.0 * Math.sin(x / 30.0 * Math.PI)) * 2.0 / 3.0;
      return ret;
    }
  }
};
</script>

<style scoped>
.sign-page {
  width: 100%;
  min-height: 100vh;
  background: #f5f7fa;
  display: flex;
  flex-direction: column;
}
.sign-header {
  background: linear-gradient(90deg, #065FFE, #359BF7);
  padding: 40rpx 30rpx 60rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
  color: #fff;
  border-radius: 0 0 40rpx 40rpx;
}
.activity-name {
  font-size: 36rpx;
  font-weight: bold;
  margin-bottom: 30rpx;
}
.status-box {
  display: flex;
  align-items: center;
  gap: 16rpx;
  margin-bottom: 40rpx;
}
.status-text {
  font-size: 32rpx;
}
.status-dot {
  width: 24rpx;
  height: 24rpx;
  border-radius: 50%;
}
.status-dot.no {
  background: #b0afaf;
}
.status-dot.in {
  background: #00ff88;
}
.status-dot.out {
  background: #ff6b6b;
}
.time-label {
  font-size: 26rpx;
  opacity: 0.9;
  margin-bottom: 12rpx;
}
.time-value {
  font-size: 48rpx;
  font-weight: bold;
  letter-spacing: 4rpx;
}
.map-container {
  height: 500rpx;
  margin: -30rpx 30rpx 30rpx;
  border-radius: 24rpx;
  overflow: hidden;
  box-shadow: 0 8rpx 30rpx rgba(0, 0, 0, 0.1);
  position: relative;
  z-index: 10;
}
.sign-map {
  width: 100%;
  height: 100%;
}
.amap-container {
  width: 100%;
  height: 100%;
}
.map-btn-group {
  position: absolute;
  right: 20rpx;
  bottom: 20rpx;
  display: flex;
  flex-direction: column;
  gap: 20rpx;
  z-index: 20;
}
.map-btn {
  width: 80rpx;
  height: 80rpx;
  background: #fff;
  border-radius: 50%;
  box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.15);
  display: flex;
  align-items: center;
  justify-content: center;
}
/* 水滴定位图标（上圆下尖 红色） */
.location-icon {
  width: 30rpx;
  height: 30rpx;
  background: #ff4d4f;
  border-radius: 50% 50% 50% 0;
  transform: rotate(-45deg);
  border: 3rpx solid #fff;
  box-shadow: 0 2rpx 8rpx rgba(255, 77, 79, 0.5);
  position: relative;
}
.location-icon::after {
  content: '';
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%) rotate(45deg);
  width: 10rpx;
  height: 10rpx;
  background: #fff;
  border-radius: 50%;
}
/* 蓝色围栏图标 */
.fence-icon {
  width: 32rpx;
  height: 32rpx;
  border: 4rpx solid #065FFE;
  border-radius: 50%;
  position: relative;
  background: rgba(6, 95, 254, 0.1);
}
.fence-icon::after {
  content: '';
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  width: 8rpx;
  height: 8rpx;
  background: #065FFE;
  border-radius: 50%;
}
.photo-section {
  margin: 0 30rpx 30rpx;
}
.section-title {
  font-size: 30rpx;
  font-weight: bold;
  color: #333;
  margin-bottom: 20rpx;
}
.photo-wrapper {
  width: 100%;
  min-height: 400rpx;
  border-radius: 20rpx;
  overflow: hidden;
  background: #fff;
  box-shadow: 0 4rpx 20rpx rgba(0, 0, 0, 0.06);
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
}
.has-photo-box {
  width: 100%;
  height: 400rpx;
  position: relative;
}
.preview-img {
  width: 100%;
  height: 100%;
}
.photo-tip {
  position: absolute;
  bottom: 0;
  padding: 20rpx;
  background: linear-gradient(to top, rgba(0,0,0,0.6), transparent);
  color: #fff;
  font-size: 24rpx;
  text-align: center;
  width: 100%;
}
.empty-photo {
  width: 100%;
  height: 400rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  background: #f9fafb;
  position: relative;
}
.camera-icon {
  font-size: 80rpx;
  margin-bottom: 20rpx;
}
.empty-tip {
  font-size: 28rpx;
  color: #999;
}

.delete-photo-btn {
  position: absolute;
  top: 20rpx;
  right: 20rpx;
  background: #fff;
  padding: 12rpx 20rpx;
  border-radius: 50rpx;
  box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.15);
  display: flex;
  align-items: center;
  gap: 8rpx;
  z-index: 30;
}
.submit-section {
  padding: 0 30rpx;
}
.submit-btn {
  width: 100%;
  height: 100rpx;
  background: linear-gradient(90deg, #065FFE, #359BF7);
  border-radius: 50rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 32rpx;
  font-weight: bold;
  box-shadow: 0 8rpx 24rpx rgba(6, 95, 254, 0.3);
}
.safe-bottom {
  width: 100%;
  height: calc(30rpx + env(safe-area-inset-bottom));
}
.map-placeholder {
  height: 500rpx;
  margin: -30rpx 30rpx 30rpx;
  border-radius: 24rpx;
  background: #eef0f3;
  box-shadow: 0 8rpx 30rpx rgba(0, 0, 0, 0.1);
}
</style>