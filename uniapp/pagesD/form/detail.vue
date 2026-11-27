<template>
  <view class="container" v-if="isload">
    <block>
      <dp-form :params="params" :data="data" :content="content" :latitude="latitude" :longitude="longitude" :htsignatureurl="htsignatureurl"></dp-form>
    </block>
    <popmsg ref="popmsg"></popmsg>
    <loading v-if="loading"></loading>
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
		menuindex:-1,

		st: 'all',
		datalist: [],
		pagenum: 1,
		nomore: false,
		nodata:false,
    content:'',
		id:0,
    params:{},
    data:{},
    latitude:'',
    longitude:'',
    htsignatureurl:'',
    };
  },

  onLoad: function (opt) {
		this.opt = app.getopts(opt);
		this.id = this.opt.id || 0;
		this.getdata();
  },
	onPullDownRefresh: function () {
		this.getdata();
	},
  onShow() {
    console.log(343434)
    // 从其他页面返回时，触发刷新
    this.getdata();
  },
  methods: {
    getdata: function (loadmore) {

      var that = this;
      var pagenum = that.pagenum;
			that.nodata = false;
			that.nomore = false;
			that.loading = true;
      app.post('ApiForm/getFormDetail', {id:that.id}, function (res) {
				that.loading = false;
        that.isload = true;
        if (res.status == 0) {
          app.alert(res.msg, function() {
            app.goto('/pages/index/index', 'redirect');
          });
          return;
        }
        that.data = res.data;
        that.params = res.params;

        if(that.data.name && that.data.name != ''){
          uni.setNavigationBarTitle({
            title: that.data.name
          });
        }

      });
    },
    hidehtqm:function (signatureurl){
      console.log(signatureurl)
      this.htsignatureurl = signatureurl ?? '';
    },
  }
};
</script>
<style>
.container{width: 100%;min-height: 100vh;overflow: hidden;}
</style>