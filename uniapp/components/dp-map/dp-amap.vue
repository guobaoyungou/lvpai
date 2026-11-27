<template>
  <view class="map-wrap">
    <view :id="containerId" class="amap-container"></view>
  </view>
</template>

<script>
var app = getApp();
export default {
  props: {
    // 商家位置
    binfo: {
      type: Object,
      required: true,
      default: () => ({ latitude: 0, longitude: 0, name: '', address: '' })
    },
    // 客户位置
    orderinfo: {
      type: Object,
      required: false,
      default: () => ({ latitude: 0, longitude: 0, address: '' })
    },
    // 骑手位置
    psuser: {
      type: Object,
      default: () => ({ latitude: 0, longitude: 0, realname: '' })
    },
    // 配送状态：0待接单 1已接单 2已到店 3配送中 4已完成
    status: {
      type: Number,
      default: 0
    },
  },
  data() {
    return {
      pre_url:getApp().globalData.pre_url,
      containerId: 'amap-container-' + getApp().globalData.mid,
      map: null,
      markers: []
    }
  },
  mounted() {
    // #ifdef H5 || APP-PLUS
    this.initMap();
    // #endif
  },
  activated() {
    // #ifdef H5 || APP-PLUS
    this.initMap();
    // #endif
  },
  deactivated() {
    this.destroyMap();
  },
  beforeDestroy() {
    this.destroyMap();
  },
  methods: {
    initMap() {
      var that = this;

      //app.get('ApiIndex/getAmapConfig', {}, function(res) {
        //if (res.status == 0 || !res.map_key_amap) return;

        var map_key = app.globalData.map_key_amap || '';//res.map_key_amap;
        var js_code = app.globalData.js_code_amap || '';//res.js_code_amap || '';

        if (typeof window !== 'undefined' && js_code) {
          window._AMapSecurityConfig = { securityJsCode: js_code };
        }

        var doInit = function() {
          that.$nextTick(() => {
            var container = document.getElementById(that.containerId);
            if (!container) return;

            that.destroyMap();

            that.map = new AMap.Map(that.containerId, {
              zoom: 15,
              center: [that.binfo.longitude, that.binfo.latitude],
              resizeEnable: true,
              animateEnable: false,
              zoomEnable: false ,//是否允许缩放
              dragEnable: true
            });

            that.clearMarkers();
            var preUrl = that.pre_url;

            // 商家标记
            if(that.binfo && that.binfo.longitude && that.binfo.latitude){
              console.log(that.iconPath);
              if(that.binfo.iconPath && that.binfo.iconPath != ''){
                var bIcon = new AMap.Icon({
                  image: preUrl + that.binfo.iconPath,
                  size: new AMap.Size(60, 30),
                  imageSize: new AMap.Size(60, 30),
                  //offset: new AMap.Pixel(-30, -30),
                });
              }else {
                var bIcon = new AMap.Icon({
                  image: preUrl + '/static/img/peisong/marker_business.png',
                  size: new AMap.Size(44, 54),
                  imageSize: new AMap.Size(44, 54),
                  //offset: new AMap.Pixel(-22, -54),
                });
              }

              var bMarker = new AMap.Marker({
                position: [that.binfo.longitude, that.binfo.latitude],
                title: that.binfo.name || '商家',
                icon: bIcon,
                anchor: 'bottom-center',
                animation: 'AMAP_ANIMATION_NONE'
              });

              if(that.binfo.iconPath && that.binfo.iconPath != ''){
                bMarker.on('click', function() {
                  that.goToWeiz(that.binfo.latitude, that.binfo.longitude);
                });
              }

              that.map.add(bMarker);
              that.markers.push(bMarker);
            }

            // 客户标记
            if (that.orderinfo && that.orderinfo.latitude && that.orderinfo.longitude) {
              var cIcon = new AMap.Icon({
                image: preUrl + '/static/img/peisong/marker_kehu.png',
                size: new AMap.Size(44, 54),
                imageSize: new AMap.Size(44, 54),
              });
              var cMarker = new AMap.Marker({
                position: [that.orderinfo.longitude, that.orderinfo.latitude],
                title: that.orderinfo.address || '客户',
                icon: cIcon,
                //offset: new AMap.Pixel(-22, -54),
                anchor: 'bottom-center',
                animation: 'AMAP_ANIMATION_NONE'
              });

              // cMarker.on('click', function() {
              //   that.goToWeiz(that.orderinfo.latitude, that.orderinfo.longitude);
              // });

              that.map.add(cMarker);
              that.markers.push(cMarker);
            }

            // 骑手标记（非已完成状态）
            if (that.psuser && that.status != 4 && that.psuser.latitude && that.psuser.longitude) {
              var qIcon = new AMap.Icon({
                image: preUrl + '/static/img/peisong/marker_qishou.png',
                size: new AMap.Size(44, 54),
                imageSize: new AMap.Size(44, 54),
              });
              var qMarker = new AMap.Marker({
                position: [that.psuser.longitude, that.psuser.latitude],
                title: that.psuser.realname || '骑手',
                icon: qIcon,
                //offset: new AMap.Pixel(-22, -54),
                anchor: 'bottom-center',
                animation: 'AMAP_ANIMATION_NONE'
              });

              // qMarker.on('click', function() {
              //   that.goToWeiz(that.psuser.latitude, that.psuser.longitude);
              // });

              that.map.add(qMarker);
              that.markers.push(qMarker);
            }

            // 自适应视野
            if (that.markers.length > 1) {
              that.map.setFitView(that.markers, false, [60, 60, 60, 60], 14);
            }
          });
        };

        if (typeof AMap === 'undefined') {
          var script = document.createElement('script');
          script.src = 'https://webapi.amap.com/maps?v=2.0&key=' + map_key;
          script.onload = doInit;
          document.head.appendChild(script);
        } else {
          doInit();
        }
      //});
    },
    //坐标位置
    goToWeiz: function (latitude, longitude,address='') {
      //#ifdef H5 || APP-PLUS
      var company = address || '';
      //打开高德地图
      var amapurl = '/pagesD/map/amaplocation?lat=' + latitude + '&lng=' + longitude + '&name=' + encodeURIComponent(company || address) + '&address=' + encodeURIComponent(address);
      getApp().goto(amapurl);
      //#endif
    },
    clearMarkers() {
      this.markers.forEach(function(m) { m.setMap(null); });
      this.markers = [];
    },

    destroyMap() {
      if (this.map) {
        this.clearMarkers();
        this.map.destroy();
        this.map = null;
      }
      // 清空容器内容，防止残留
      var container = document.getElementById(this.containerId);
      if (container) {
        container.innerHTML = '';
      }
    },

    // 外部调用刷新
    refresh() {
      this.initMap();
    }
  }
}
</script>

<style>
.map-wrap {
  width: 100%;
  height: 500rpx;
  overflow: hidden;
  position: relative;
}
.amap-container {
  width: 100%;
  height: 100%;
}
:deep(.amap-logo),
:deep(.amap-copyright) {
  display: none !important;
}
</style>