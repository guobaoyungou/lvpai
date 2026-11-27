<template>
  <view class="container">
    <!-- #ifdef H5 -->
    <view class="map-wrap" v-if="isH5Ready">
      <view class="back-btn" @click="goBack">
        <view class="back-arrow"></view>
      </view>

      <view id="map-container"></view>
      <!-- 去掉屏幕中心的固定图标 -->
      <view class="locate-btn" @click="resetCenter">📍</view>
    </view>
    <view class="loading-wrap" v-if="!isH5Ready">
      <view class="loading-spinner"></view>
      <text class="loading-text">地图加载中...</text>
    </view>

    <view class="bottom-bar" v-if="isH5Ready">
      <view class="info" v-if="name || address ">
        <view class="name" v-if="name">{{name}}</view>
        <view class="address" v-if="address">{{address}}</view>
      </view>
      <view class="info" v-else>
        <view class="name" >点击箭头去导航</view>
      </view>
      <view class="nav-btn" @click="openNavigation">
        <view class="nav-arrow"></view>
      </view>
    </view>
    <!-- #endif -->

    <!-- #ifdef APP-PLUS -->
    <web-view v-if="webviewUrl" :src="webviewUrl"></web-view>
    <view class="loading-wrap" v-if="!webviewUrl">
      <view class="loading-spinner"></view>
      <text class="loading-text">加载中...</text>
    </view>
    <!-- #endif -->
  </view>
</template>

<script>
var app = getApp();
export default {
  data() {
    return {
      latitude: 0,
      longitude: 0,
      name: '',
      address: '',
      map: null,
      marker: null,
      isH5Ready: false,
      webviewUrl: '',
      currentLocation: null,
      currentLocationMarker: null,
      targetMarker: null
    }
  },
  onLoad(options) {
    this.latitude = parseFloat(options.lat) || 0;
    this.longitude = parseFloat(options.lng) || 0;
    if(options.name && options.name != 'undefined') {
      this.name = options.name;
    }
    if(options.address && options.address != 'undefined') {
      this.address = options.address;
    }

    // #ifdef H5
    this.getAmapConfig();
    // #endif

    // #ifdef APP-PLUS
    this.buildWebviewUrl();
    // #endif
  },
  methods: {
    goBack() {
      uni.navigateBack();
    },
    getAmapConfig() {
      var that = this;
      that.map_key_amap = app.globalData.map_key_amap || '';
      that.js_code_amap = app.globalData.js_code_amap || '';

      if(!that.map_key_amap || that.map_key_amap == ''){
        app.get('ApiIndex/getAmapConfig', {}, function(res) {
          if (res.status == 0 || !res.map_key_amap) {
            uni.showToast({ title: '地图配置加载失败', icon: 'none' });
            return;
          }
          var map_key = res.map_key_amap;
          var js_code = res.js_code_amap || '';

          if (typeof window !== 'undefined' && js_code) {
            window._AMapSecurityConfig = { securityJsCode: js_code };
          }

          var script = document.createElement('script');
          script.src = 'https://webapi.amap.com/maps?v=2.0&key=' + map_key;
          script.onload = function() {
            that.isH5Ready = true;
            that.$nextTick(() => {
              that.initMap();
            });
          };
          script.onerror = function() {
            uni.showToast({ title: '地图加载失败', icon: 'none' });
          };
          document.head.appendChild(script);
        });
      }else {
        var map_key = that.map_key_amap;
        var js_code = that.js_code_amap || '';
        if (typeof window !== 'undefined' && js_code) {
          window._AMapSecurityConfig = { securityJsCode: js_code };
        }

        var script = document.createElement('script');
        script.src = 'https://webapi.amap.com/maps?v=2.0&key=' + map_key;
        script.onload = function() {
          that.isH5Ready = true;
          that.$nextTick(() => {
            that.initMap();
          });
        };
        script.onerror = function() {
          uni.showToast({ title: '地图加载失败', icon: 'none' });
        };
        document.head.appendChild(script);
      }

    },
    initMap() {
      var that = this;
      var mapContainer = document.getElementById('map-container');
      if (!mapContainer) {
        console.error('Map container not found');
        return;
      }

      this.map = new AMap.Map('map-container', {
        zoom: 16,
        center: [this.longitude, this.latitude],
        resizeEnable: true
      });

      // 目标位置标记（门店位置）- 红色定位图标
      var targetMarkerContent =
          '<div style="position:relative;width:30px;height:40px;pointer-events:none;">' +
          '<div style="position:absolute;top:0;left:50%;transform:translateX(-50%);width:14px;height:14px;background:#ff4444;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 3px rgba(255,68,68,0.3), 0 2px 6px rgba(0,0,0,0.3);"></div>' +
          '<div style="position:absolute;top:12px;left:50%;transform:translateX(-50%);width:2px;height:26px;background:linear-gradient(to bottom, #ff4444, rgba(255,68,68,0.6));"></div>' +
          '</div>';

      this.targetMarker = new AMap.Marker({
        position: [this.longitude, this.latitude],
        content: targetMarkerContent,
        anchor: 'bottom-center',
        offset: new AMap.Pixel(0, 0),
        zIndex: 100
      });
      this.targetMarker.setMap(this.map);

      // 初始化定位，获取用户当前位置并显示标记
      this.initGeolocation();
    },
    initGeolocation() {
      var that = this;
      AMap.plugin(['AMap.Geolocation'], function() {
        var geolocation = new AMap.Geolocation({
          enableHighAccuracy: true,
          timeout: 10000,
          buttonPosition: 'RB',
          zoomToAccuracy: true,
          convert: true,
          showButton: false,
          showMarker: false,  // 不用高德默认标记
          showCircle: false   // 不用高德默认圆圈
        });

        geolocation.getCurrentPosition(function(status, result) {
          if (status === 'complete') {
            that.currentLocation = {
              lng: result.position.lng,
              lat: result.position.lat
            };
            // 显示当前位置标记
            that.showCurrentLocationMarker(result.position.lng, result.position.lat);
          }
        });
      });
    },
    resetCenter() {
      var that = this;

      // 如果有缓存的位置，直接跳转
      if (this.currentLocation) {
        this.map.setCenter([this.currentLocation.lng, this.currentLocation.lat]);
        // 确保当前位置标记存在
        if (!this.currentLocationMarker || !this.currentLocationMarker.getMap()) {
          this.showCurrentLocationMarker(this.currentLocation.lng, this.currentLocation.lat);
        }
        return;
      }

      // 没有缓存，重新获取
      AMap.plugin(['AMap.Geolocation'], function() {
        var geolocation = new AMap.Geolocation({
          enableHighAccuracy: true,
          timeout: 10000,
          convert: true,
          showButton: false,
          showMarker: false,
          showCircle: false
        });

        uni.showLoading({ title: '定位中...' });

        geolocation.getCurrentPosition(function(status, result) {
          uni.hideLoading();

          if (status === 'complete') {
            that.currentLocation = {
              lng: result.position.lng,
              lat: result.position.lat
            };
            that.map.setCenter([result.position.lng, result.position.lat]);
            that.showCurrentLocationMarker(result.position.lng, result.position.lat);
          } else {
            that.tryBrowserGeolocation();
          }
        });
      });
    },
    // 显示当前位置标记 - 使用和高德地图官方类似的定位图标
    showCurrentLocationMarker(lng, lat) {
      // 移除旧的当前位置标记
      if (this.currentLocationMarker) {
        this.currentLocationMarker.setMap(null);
      }

      // 当前位置标记 - 和右下角按钮一样的红色定位图标
      var content =
          '<div style="' +
          'font-size:28px;' +
          'line-height:1;' +
          'filter:drop-shadow(0 2px 4px rgba(0,0,0,0.3));' +
          '">📍</div>';

      this.currentLocationMarker = new AMap.Marker({
        position: [lng, lat],
        content: content,
        anchor: 'bottom-center',
        offset: new AMap.Pixel(0, -4),  // 微调让底部尖端对准坐标
        zIndex: 101  // 比目标位置标记高
      });
      this.currentLocationMarker.setMap(this.map);
    },
    tryBrowserGeolocation() {
      var that = this;

      if (!navigator.geolocation) {
        uni.showModal({
          title: '定位失败',
          content: '您的浏览器不支持定位功能',
          showCancel: false
        });
        return;
      }

      uni.showLoading({ title: '尝试浏览器定位...' });

      navigator.geolocation.getCurrentPosition(
          function(position) {
            uni.hideLoading();
            var lat = position.coords.latitude;
            var lng = position.coords.longitude;

            AMap.convertFrom([lng, lat], 'gps', function(status, result) {
              if (status === 'complete' && result.locations && result.locations.length > 0) {
                var converted = result.locations[0];
                that.currentLocation = { lng: converted.lng, lat: converted.lat };
                that.map.setCenter([converted.lng, converted.lat]);
                that.showCurrentLocationMarker(converted.lng, converted.lat);
              } else {
                that.currentLocation = { lng: lng, lat: lat };
                that.map.setCenter([lng, lat]);
                that.showCurrentLocationMarker(lng, lat);
              }
            });
          },
          function(error) {
            uni.hideLoading();
            var msg = '定位失败';
            switch(error.code) {
              case 1: msg = '您已拒绝位置权限'; break;
              case 2: msg = '位置信息不可用'; break;
              case 3: msg = '定位超时'; break;
            }
            uni.showModal({ title: '提示', content: msg, showCancel: false });
          },
          { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
      );
    },
    openNavigation() {
      var url = 'https://uri.amap.com/navigation?to=' + this.longitude + ',' + this.latitude + ',' + encodeURIComponent(this.name) + '&mode=car&policy=1';
      // #ifdef H5
      window.open(url, '_blank');
      // #endif
      // #ifdef APP-PLUS
      plus.runtime.openURL(url);
      // #endif
    },
    buildWebviewUrl() {
      var that = this;
      app.get('ApiIndex/getAmapConfig', {}, function(res) {
        var baseUrl = app.globalData.pre_url + '/view/index/amaplocation.html';
        if (res.status != 0 && res.map_key_amap) {
          baseUrl += '?key=' + encodeURIComponent(res.map_key_amap);
          baseUrl += '&jsCode=' + encodeURIComponent(res.js_code_amap || '');
        }
        baseUrl += '&lat=' + that.latitude;
        baseUrl += '&lng=' + that.longitude;
        baseUrl += '&name=' + encodeURIComponent(that.name);
        baseUrl += '&address=' + encodeURIComponent(that.address);
        that.webviewUrl = baseUrl;
      });
    }
  }
}
</script>
<style>
.container { display: flex; flex-direction: column; height: 100vh; background: #f5f5f5; }
.map-wrap {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  bottom: 200rpx;  /* 等于 bottom-bar 的高度 */
}
#map-container { width: 100%; height: 100%; }

.locate-btn {
  position: absolute; bottom: 180rpx; right: 30rpx;
  width: 80rpx; height: 80rpx; background: #fff;
  border-radius: 50%; display: flex; align-items: center; justify-content: center;
  box-shadow: 0 2rpx 12rpx rgba(0,0,0,0.15); z-index: 10; font-size: 36rpx;
}

.bottom-bar {
  position: fixed;
  bottom: 0;
  left: 0;
  right: 0;
  height: 200rpx;  /* 固定高度，和 map-wrap 的 bottom 对应 */
  background: #fff;
  padding: 30rpx;
  display: flex;
  align-items: center;
  box-shadow: 0 -2rpx 10rpx rgba(0,0,0,0.05);
  z-index: 100;
  box-sizing: border-box;  /* padding 包含在 height 内 */
}
.bottom-bar .info { flex: 1; }
.bottom-bar .name { font-size: 32rpx; color: #333; font-weight: bold; margin-bottom: 10rpx; }
.bottom-bar .address { font-size: 26rpx; color: #999; }
.nav-btn {
  width: 120rpx;
  height: 120rpx;
  background: #2b7af6;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-left: 20rpx;
  box-shadow: 0 8rpx 24rpx rgba(43, 122, 246, 0.4);
}

/* 方案一：粗箭头（向上） */
.nav-arrow {
  position: relative;
  width: 40rpx;
  height: 52rpx;
}
.nav-arrow::before {
  content: '';
  position: absolute;
  top: 0;
  left: 50%;
  transform: translateX(-50%);
  width: 0;
  height: 0;
  border-left: 16rpx solid transparent;
  border-right: 16rpx solid transparent;
  border-bottom: 20rpx solid #fff;
}
.nav-arrow::after {
  content: '';
  position: absolute;
  top: 18rpx;
  left: 50%;
  transform: translateX(-50%);
  width: 8rpx;
  height: 30rpx;
  background: #fff;
  border-radius: 0 0 4rpx 4rpx;
}
.back-btn {
  position: absolute;
  top: 30rpx;
  left: 30rpx;
  width: 80rpx;
  height: 80rpx;
  background: #999;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 100;
  box-shadow: 0 4rpx 12rpx rgba(0,0,0,0.15);
}

.back-arrow {
  width: 24rpx;
  height: 24rpx;
  border-left: 4rpx solid #fff;
  border-bottom: 4rpx solid #fff;
  transform: rotate(45deg);
  margin-left: 8rpx;  /* 微调让箭头视觉居中 */
}
.loading-wrap {
  flex: 1; display: flex; flex-direction: column;
  align-items: center; justify-content: center; background: #fff;
}
.loading-spinner {
  width: 40px; height: 40px; border: 3px solid #f0f0f0;
  border-top-color: #07c160; border-radius: 50%;
  animation: spin 1s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }
.loading-text { margin-top: 15px; color: #999; font-size: 14px; }

:deep(.amap-logo), :deep(.amap-copyright) { display: none !important; }
</style>