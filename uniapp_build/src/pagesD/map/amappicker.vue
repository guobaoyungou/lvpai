<template>
  <view class="container">
    <!-- 加载中 -->
    <view class="loading-wrap" v-if="!isMapReady && !loadError">
      <view class="loading-spinner"></view>
      <text class="loading-text">地图加载中...</text>
    </view>

    <!-- 加载失败 -->
    <view class="error-wrap" v-if="loadError">
      <text class="error-text">{{ loadError }}</text>
      <text class="retry-btn" @click="getdata">重新加载</text>
    </view>

    <!-- H5 地图和内容区域（仅 H5 显示） -->
    <!-- #ifdef H5 -->
    <block v-if="isMapReady">
      <!-- 地图区域 -->
      <view id="map-container">
        <!-- 悬浮按钮：取消 & 确定 -->
        <view class="float-btns">
          <view class="float-btn cancel-btn" @click="goBack">取消</view>
          <view class="float-btn confirm-btn" @click="confirmLocation">确定</view>
        </view>

        <!-- 中心标记（固定不动） -->
        <view class="center-pin">📍</view>
        <!-- 定位按钮 -->
        <view class="locate-btn" @click="locateCurrentPosition">📍</view>
      </view>

      <!-- 搜索框（放在地图下方） -->
      <view class="search-box">
        <view class="search-inner">
          <text class="search-icon">🔍</text>
          <input
              class="search-input"
              type="text"
              v-model="searchKeyword"
              placeholder="搜索地点"
              confirm-type="search"
              @confirm="doSearch"
          />
          <text class="search-btn" @click="doSearch">搜索</text>
        </view>
      </view>

      <!-- 搜索建议列表 -->
      <scroll-view class="suggestion-list" scroll-y v-if="showSuggestion && suggestionList.length > 0">
        <view
            class="suggestion-item"
            v-for="(item, index) in suggestionList"
            :key="index"
            @tap="selectSuggestion(item)"
        >
          <view class="suggestion-name">{{ item.name }}</view>
          <view class="suggestion-addr">{{ item.district || '' }}{{ item.address || '' }}</view>
        </view>
      </scroll-view>

      <!-- 地址列表 -->
      <scroll-view class="address-list" scroll-y>
        <view
            class="address-item"
            v-for="(item, index) in poiList"
            :key="index"
            :class="{ active: selectedIndex === index }"
            @tap="selectPoi(index)"
        >
          <view class="radio">
            <view class="radio-inner" v-if="selectedIndex === index"></view>
          </view>
          <view class="address-info">
            <view class="address-name">{{ item.name }}</view>
            <view class="address-detail">{{ item.regionPrefix }}{{ item.address || item.name }}</view>
          </view>
        </view>
        <view class="empty-tip" v-if="poiList.length === 0">
          <text>暂无地址信息，请点击地图或搜索</text>
        </view>
      </scroll-view>
    </block>
    <!-- #endif -->

    <!-- APP 端提示 -->
    <!-- #ifdef APP-PLUS -->
    <view class="loading-wrap" v-if="!appJumped">
      <view class="loading-spinner"></view>
      <text class="loading-text">正在打开地图...</text>
    </view>
    <!-- #endif -->
  </view>
</template>

<script>
var app = getApp();

export default {
  data() {
    return {
      map: null,
      geocoder: null,
      autoComplete: null,
      placeSearch: null,
      geolocation: null,
      currentCenter: null,
      selectedIndex: 0,
      poiList: [],
      searchKeyword: '',
      suggestionList: [],
      showSuggestion: false,
      isMapReady: false,
      isDragging: false,
      pluginsLoaded: false,
      map_key_amap: '',
      js_code_amap: '',
      loadError: '',
      appJumped: false,
    };
  },

  onLoad(options) {
    var that = this;
    var lat = parseFloat(options.lat);
    var lng = parseFloat(options.lng);

    if (lat && lng) {
      // 有传入坐标，直接用
      that.currentCenter = { lng: lng, lat: lat };
    } else {
      // 没有传入坐标：先用默认坐标让地图立刻显示，后台再定位
      that.currentCenter = { lng: 116.397428, lat: 39.90923 };
      that.locateInBackground();
    }

    // 立即开始加载地图，不等定位结果
    that.getdata();
  },

  methods: {
    locateInBackground() {
      var that = this;
      app.getLocation(function(res) {
        var lat = parseFloat(res.latitude);
        var lng = parseFloat(res.longitude);

        if (!lat || !lng) return;

        var lnglat = new AMap.LngLat(lng, lat);
        that.currentCenter = { lng: lng, lat: lat };

        // 如果地图已经初始化好了，直接移过去并刷新附近POI
        if (that.map) {
          that.map.setCenter([lng, lat]);
          that.centerMarker.setPosition(lnglat);
          that.searchNearbyPois(lnglat);
        }
      });
    },
    getdata: function() {
      var that = this;
      that.loadError = '';
      uni.showLoading({ title: '配置加载中...' });

      that.map_key_amap = app.globalData.map_key_amap || '';
      that.js_code_amap = app.globalData.js_code_amap || '';

      if(!that.map_key_amap || that.map_key_amap == ''){
        app.get('ApiIndex/getAmapConfig', {}, function(res) {
          uni.hideLoading();

          if (res.status == 0 || !res.map_key_amap) {
            that.loadError = '地图配置加载失败，请检查后台配置';
            return;
          }

          that.map_key_amap = res.map_key_amap;
          that.js_code_amap = res.js_code_amap || '';

          // #ifdef H5
          that.isMapReady = true;
          that.$nextTick(function() {
            that.initAmap();
          });
          // #endif

          // #ifdef APP-PLUS
          that.openAmapInApp();
          // #endif

        }, function() {
          uni.hideLoading();
          that.loadError = '网络请求失败，请检查网络';
        });
      }else {
        // #ifdef H5
        that.isMapReady = true;
        that.$nextTick(function() {
          that.initAmap();
        });
        // #endif

        // #ifdef APP-PLUS
        that.openAmapInApp();
        // #endif
      }

    },

    initAmap: function() {
      var that = this;
      this.loadAmapScript().then(() => {
        return this.initPlugins();
      }).then(() => {
        that.$nextTick(function() {
          that.initMap();
        });
      }).catch((err) => {
        console.error('地图加载失败:', err);
        that.loadError = '地图加载失败，请重试';
        uni.showToast({ title: '地图加载失败', icon: 'none' });
      });
    },

    loadAmapScript() {
      var that = this;
      return new Promise((resolve, reject) => {
        if (typeof AMap !== 'undefined') {
          resolve();
          return;
        }
        if (typeof window !== 'undefined' && that.js_code_amap) {
          window._AMapSecurityConfig = {
            securityJsCode: that.js_code_amap,
          };
        }
        var script = document.createElement('script');
        script.src = 'https://webapi.amap.com/maps?v=2.0&key=' + that.map_key_amap;
        script.onload = function() {
          resolve();
        };
        script.onerror = function() {
          reject('script load error');
        };
        document.head.appendChild(script);
      });
    },

    initPlugins() {
      var that = this;
      return new Promise((resolve, reject) => {
        if (typeof AMap === 'undefined') {
          reject('AMap not loaded');
          return;
        }
        AMap.plugin(['AMap.AutoComplete', 'AMap.Geocoder', 'AMap.Geolocation', 'AMap.PlaceSearch'], function() {
          that.pluginsLoaded = true;
          resolve();
        });
      });
    },

    initMap() {
      var that = this;
      var center = [this.currentCenter.lng, this.currentCenter.lat];

      this.map = new AMap.Map('map-container', {
        zoom: 18,
        center: center,
        resizeEnable: true,
        dragEnable: true,
      });

      this.map.clearMap();

      var markerContent = '<div class="custom-map-marker"><div class="pin"><div class="pin-dot"></div></div></div>';

      this.centerMarker = new AMap.Marker({
        position: center,
        content: markerContent,
        offset: new AMap.Pixel(-15, -36),
        anchor: 'bottom-center',
        zIndex: 100,
      });

      this.centerMarker.setMap(this.map);

      this.geocoder = new AMap.Geocoder({ radius: 100, extensions: 'all' });
      this.autoComplete = new AMap.AutoComplete({ city: '全国' });
      this.placeSearch = new AMap.PlaceSearch({ pageSize: 30, pageIndex: 1, citylimit: true });

      this.geolocation = new AMap.Geolocation({
        enableHighAccuracy: true,
        timeout: 10000,
        buttonPosition: 'RB',
        zoomToAccuracy: true,
        convert: true,
        showButton: false,
        showMarker: false,
        showCircle: false,
      });

      this.lastSearchLngLat = new AMap.LngLat(center[0], center[1]);

      this.map.on('moveend', function() {
        if (!that.isDragging) return;
        var center = that.map.getCenter();
        that.currentCenter = center;
        that.centerMarker.setPosition(center);
        that.lastSearchLngLat = center;
        that.searchNearbyPois(center);
        that.isDragging = false;
      });

      this.map.on('dragstart', function() {
        that.isDragging = true;
      });

      this.map.on('click', function(e) {
        var clickLngLat = e.lnglat;
        that.lastSearchLngLat = clickLngLat;
        that.currentCenter = clickLngLat;
        that.centerMarker.setPosition(clickLngLat);
        that.searchNearbyPois(clickLngLat);
        that.map.setCenter(clickLngLat);
      });

      this.isMapReady = true;
      this.searchNearbyPois(this.currentCenter);
    },

    searchNearbyPois(lnglat) {
      var that = this;
      if (!this.placeSearch || !this.geocoder) return;

      var preciseLng = parseFloat(lnglat.lng.toFixed(6));
      var preciseLat = parseFloat(lnglat.lat.toFixed(6));
      var preciseLngLat = new AMap.LngLat(preciseLng, preciseLat);

      uni.showLoading({ title: '获取附近地点...' });

      this.geocoder.getAddress(preciseLngLat, function(geoStatus, geoResult) {
        var province = '', city = '', district = '', street = '';
        var formattedAddress = '';
        var regeoPois = [];

        if (geoStatus === 'complete' && geoResult.regeocode) {
          var addrComp = geoResult.regeocode.addressComponent;
          province = addrComp.province || '';
          city = addrComp.city || addrComp.province || '';
          district = addrComp.district || '';
          street = addrComp.street || '';
          formattedAddress = geoResult.regeocode.formattedAddress || '';
          regeoPois = geoResult.regeocode.pois || [];
        }

        var regionStr = [province, city, district].filter(Boolean).join('');
        var poiList = [];

        regeoPois.forEach(function(poi) {
          poiList.push({
            name: poi.name,
            address: poi.address || formattedAddress,
            location: poi.location || preciseLngLat,
            province: province,
            city: city,
            district: district,
            street: street,
            regionPrefix: regionStr,
            isExact: true
          });
        });

        that.placeSearch.searchNearBy('', [preciseLng, preciseLat], 2000, function(status, result) {
          uni.hideLoading();

          if (status === 'complete' && result.info === 'OK' && result.poiList && result.poiList.pois) {
            var nearbyPois = result.poiList.pois;
            nearbyPois.forEach(function(poi) {
              var exists = poiList.some(function(item) {
                return item.name === poi.name ||
                    (item.location && poi.location &&
                        item.location.lng === poi.location.lng &&
                        item.location.lat === poi.location.lat);
              });
              if (!exists) {
                poiList.push({
                  name: poi.name,
                  address: poi.address || formattedAddress,
                  location: poi.location,
                  province: province,
                  city: city,
                  district: district,
                  street: street,
                  regionPrefix: regionStr,
                  isExact: false
                });
              }
            });
          }

          if (poiList.length === 0) {
            var detailAddress = formattedAddress;
            if (regionStr && detailAddress.startsWith(regionStr)) {
              detailAddress = detailAddress.substring(regionStr.length);
            }
            poiList.push({
              name: detailAddress || formattedAddress || '当前位置',
              address: detailAddress || formattedAddress,
              location: preciseLngLat,
              province: province,
              city: city,
              district: district,
              street: street,
              regionPrefix: regionStr,
              isExact: true
            });
          }

          that.poiList = poiList;
          that.selectedIndex = 0;
        });
      });
    },

    selectPoi(index) {
      this.selectedIndex = index;
      var poi = this.poiList[index];
      if (poi.location) {
        this.map.setCenter(poi.location);
        this.currentCenter = poi.location;
      }
    },

    doSearch() {
      var that = this;
      var keywords = this.searchKeyword.trim();

      if (!keywords) {
        this.showSuggestion = false;
        this.suggestionList = [];
        return;
      }

      if (!this.pluginsLoaded || !this.autoComplete) {
        uni.showToast({ title: '地图加载中，请稍候', icon: 'none' });
        return;
      }

      uni.showLoading({ title: '搜索中...' });

      this.autoComplete.search(keywords, function(status, result) {
        uni.hideLoading();

        if (status === 'complete' && result.tips && result.tips.length > 0) {
          that.suggestionList = result.tips.filter(function(tip) {
            return tip.location && tip.location.lng && tip.location.lat;
          });
          that.showSuggestion = true;
        } else {
          that.showSuggestion = false;
          that.suggestionList = [];
          uni.showToast({ title: '未找到相关地点', icon: 'none' });
        }
      });
    },

    selectSuggestion(item) {
      var that = this;
      var lnglat = new AMap.LngLat(item.location.lng, item.location.lat);

      this.geocoder.getAddress(lnglat, function(status, result) {
        var province = '', city = '', district = '', street = '';

        if (status === 'complete' && result.regeocode) {
          var addrComp = result.regeocode.addressComponent;
          province = addrComp.province || '';
          city = addrComp.city || addrComp.province || '';
          district = addrComp.district || '';
          street = addrComp.street || '';
        }

        var regionPrefix = [province, city, district].filter(Boolean).join('');

        that.map.setCenter(lnglat);
        that.currentCenter = lnglat;
        that.poiList = [{
          name: item.name,
          address: item.address || item.name,
          location: lnglat,
          province: province,
          city: city,
          district: district,
          street: street,
          regionPrefix: regionPrefix
        }];
        that.selectedIndex = 0;
        that.showSuggestion = false;
        that.searchKeyword = item.name;
      });
    },

    locateCurrentPosition() {
      var that = this;

      if (!this.pluginsLoaded || !this.geolocation) {
        uni.showToast({ title: '地图加载中', icon: 'none' });
        return;
      }

      uni.showLoading({ title: '定位中...' });

      this.geolocation.getCurrentPosition(function(status, result) {
        uni.hideLoading();

        if (status === 'complete') {
          var lnglat = new AMap.LngLat(result.position.lng, result.position.lat);
          that.map.setCenter([result.position.lng, result.position.lat]);
          that.currentCenter = lnglat;
          that.searchNearbyPois(lnglat);
        } else {
          that.tryBrowserGeolocation();
        }
      });
    },

    tryBrowserGeolocation() {
      var that = this;

      if (!navigator.geolocation) {
        uni.showModal({
          title: '定位失败',
          content: '您的浏览器不支持定位功能，请直接拖动地图选择位置',
          showCancel: false,
          confirmText: '我知道了'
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
                that.map.setCenter([converted.lng, converted.lat]);
                that.currentCenter = converted;
                that.searchNearbyPois(converted);
              } else {
                that.map.setCenter([lng, lat]);
                that.currentCenter = new AMap.LngLat(lng, lat);
                that.searchNearbyPois(that.currentCenter);
              }
            });
          },
          function(error) {
            uni.hideLoading();
            console.error('浏览器定位失败:', error);

            var content = '定位失败';
            switch(error.code) {
              case 1:
                content = '您已拒绝位置权限。\n\n请按以下步骤开启：\n1. 点击地址栏左侧 🔒 图标\n2. 将"位置"权限改为"允许"\n3. 刷新页面后重试\n\n或者直接在地图上拖动选择位置';
                break;
              case 2:
                content = '位置信息不可用，请检查网络或GPS';
                break;
              case 3:
                content = '定位超时，请重试';
                break;
            }

            uni.showModal({
              title: '定位失败',
              content: content,
              showCancel: false,
              confirmText: '我知道了'
            });
          },
          { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
      );
    },

    openAmapInApp: function() {
      var that = this;
      this.appJumped = true;

      var pickerUrl = app.globalData.pre_url + '/view/index/amappicker.html';
      pickerUrl += '?key=' + encodeURIComponent(this.map_key_amap);
      pickerUrl += '&jsCode=' + encodeURIComponent(this.js_code_amap);
      pickerUrl += '&lat=' + this.currentCenter.lat;
      pickerUrl += '&lng=' + this.currentCenter.lng;

      var webview = plus.webview.create(pickerUrl, 'amapPicker', {
        top: '0px',
        bottom: '0px',
        width: '100%',
        height: '100%'
      });

      // 监听 webview 中的 postMessage
      webview.addEventListener('message', function(msg) {
        var data = msg.data;
        if (data && data.action === 'locationSelected') {
          // 从 storage 读取位置数据
          var result = plus.storage.getItem('amap_location_result');
          if (result) {
            try {
              var locationData = JSON.parse(result);
              // 存到 app cache 中，让 addressadd.vue 的 onShow 能读取到
              app.setCache('amap_location_result', result);
              // 清理 storage
              plus.storage.removeItem('amap_location_result');
            } catch (e) {
              console.error('解析位置数据失败', e);
            }
          }
        }
      });

      webview.show('slide-in-right');

      webview.addEventListener('close', function() {
        // webview 关闭后，触发返回并刷新数据
        uni.navigateBack();
      });
    },

    confirmLocation() {
      if (this.poiList.length === 0) {
        uni.showToast({ title: '请选择位置', icon: 'none' });
        return;
      }

      var that = this;
      var poi = this.poiList[this.selectedIndex];

      var fullAddress = poi.regionPrefix + (poi.address || poi.name);

      var resultData = {
        name: poi.name,
        address: fullAddress,
        province: poi.province,
        city: poi.city,
        district: poi.district,
        street: poi.street,
        regiondata: [poi.province, poi.city, poi.district].filter(Boolean).join(','),
        latitude: poi.location.lat,
        longitude: poi.location.lng
      };

      // #ifdef H5 || APP-PLUS
      if (typeof window !== 'undefined') {
        app.setCache('amap_location_result', JSON.stringify(resultData));
      }
      // #endif

      uni.navigateBack();
    },

    goBack() {
      uni.navigateBack();
    }
  }
};
</script>

<style>
.container {
  display: flex;
  flex-direction: column;
  height: 100vh;
  background: #f5f5f5;
}

/* 加载中 */
.loading-wrap {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
}

.loading-spinner {
  width: 40px;
  height: 40px;
  border: 3px solid #f0f0f0;
  border-top-color: #07c160;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.loading-text {
  margin-top: 15px;
  color: #999;
  font-size: 14px;
}

/* 加载失败 */
.error-wrap {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 0 40px;
}

.error-text {
  color: #666;
  font-size: 15px;
  text-align: center;
  margin-bottom: 20px;
}

.retry-btn {
  padding: 10px 30px;
  background: #07c160;
  color: #fff;
  border-radius: 20px;
  font-size: 14px;
}

/* 地图区域 */
#map-container {
  position: relative;
  height: 50vh;
  background: #e5e5e5;
}

/* 悬浮按钮 */
.float-btns {
  position: absolute;
  top: 12px;
  left: 0;
  right: 0;
  display: flex;
  justify-content: space-between;
  padding: 0 15px;
  z-index: 100;
  pointer-events: none;
}

.float-btn {
  pointer-events: auto;
  padding: 6px 16px;
  border-radius: 16px;
  font-size: 14px;
  font-weight: 500;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}

.cancel-btn {
  background: #fff;
  color: #333;
}

.confirm-btn {
  background: #07c160;
  color: #fff;
}

/* 地图中心标记 */
.center-pin {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -100%);
  font-size: 36px;
  z-index: 10;
  pointer-events: none;
  filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.3));
}

/* 定位按钮 */
.locate-btn {
  position: absolute;
  bottom: 15px;
  right: 15px;
  width: 40px;
  height: 40px;
  background: #fff;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
  z-index: 10;
  font-size: 18px;
}

/* 搜索框（地图下方） */
.search-box {
  padding: 10px 15px;
  background: #fff;
  border-bottom: 1px solid #f0f0f0;
}

.search-inner {
  background: #f2f2f2;
  border-radius: 8px;
  display: flex;
  align-items: center;
  padding: 8px 12px;
}

.search-icon {
  color: #999;
  font-size: 14px;
  margin-right: 6px;
}

.search-input {
  flex: 1;
  border: none;
  background: transparent;
  font-size: 14px;
  outline: none;
  color: #333;
  height: 24px;
  line-height: 24px;
}

.search-btn {
  font-size: 14px;
  color: #07c160;
  margin-left: 8px;
  padding: 2px 8px;
}

/* 搜索建议列表 */
.suggestion-list {
  position: absolute;
  top: calc(50vh + 50px);
  left: 0;
  right: 0;
  bottom: 0;
  background: #fff;
  z-index: 300;
}

.suggestion-item {
  padding: 12px 15px;
  border-bottom: 1px solid #f5f5f5;
}

.suggestion-item:active {
  background: #f5f5f5;
}

.suggestion-name {
  font-size: 15px;
  color: #333;
}

.suggestion-addr {
  font-size: 13px;
  color: #999;
  margin-top: 3px;
}

/* 地址列表 */
.address-list {
  flex: 1;
  background: #fff;
  overflow-y: auto;
  border-top: 1px solid #f0f0f0;
}

.address-item {
  padding: 12px 15px;
  border-bottom: 1px solid #f5f5f5;
  display: flex;
  align-items: flex-start;
}

.address-item.active {
  background: #f0f9ff;
}

.address-item .radio {
  width: 20px;
  height: 20px;
  border-radius: 50%;
  border: 2px solid #ddd;
  margin-right: 10px;
  margin-top: 2px;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.address-item.active .radio {
  border-color: #07c160;
}

.address-item .radio-inner {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: #07c160;
}

.address-info {
  flex: 1;
}

.address-name {
  font-size: 15px;
  color: #333;
  font-weight: 500;
  line-height: 1.4;
}

.address-detail {
  font-size: 13px;
  color: #999;
  margin-top: 4px;
  line-height: 1.4;
}

.empty-tip {
  text-align: center;
  padding: 40px 20px;
  color: #999;
  font-size: 14px;
}

:deep(.amap-logo),
:deep(.amap-copyright) {
  display: none !important;
}
</style>