<template>
	<view class="content">
		<block v-if="isload">
			
			<view class="item" v-if="type == 1">
				<view class="title-view flex-y-center">
					<view>收货地址</view>
				</view>
				<view class="warmlayer">
					<view class="flex-y-center input-view">
						<text class="input-title">联 系 人：</text>
						<input placeholder="请输入收货人姓名" v-model="linkman" placeholder-style="color:#626262;font-size:28rpx" style="flex:1" />
					</view>
					<view class="flex-y-center input-view">
						<text class="input-title">联系电话：</text>
						<input type="number" placeholder="请输入收货人手机号" v-model="tel" placeholder-style="color:#626262;font-size:28rpx" style="flex:1" />
					</view>
					<view class="flex-y-center input-view">
						<text class="input-title">所在地区：</text>
						<view class="region-select" style="flex:1">
							<uni-data-picker ref="unidatapicker" :localdata="items" :border="false" :placeholder="regiondata || '请选择省市区'" @change="regionchange"></uni-data-picker>
						</view>
					</view>
					<view class="flex-y-center input-view">
						<text class="input-title">详细地址：</text>
						<input type="text" placeholder="请输入详细地址" v-model="address" placeholder-style="color:#626262;font-size:28rpx" style="flex:1" />
					</view>
					<view class="flex-y-center">
						<view class="f2 flex-y-center flex1">
							<textarea id="addressxx" placeholder="粘贴地址信息，可自动识别并填写，如：张三，188********，广东省 东莞市 xx区 xx街道 xxxx" placeholder-style="font-size:24rpx;color:#BBBBBB" style="width:85%;font-size:24rpx;margin:20rpx 0;height:100rpx;padding:4rpx 10rpx" @input="setaddressxx"></textarea>
							<view style="width:15%;text-align:center;" @tap="shibie">识别</view>
						</view>
					</view>
				</view>
			</view>

			<view class="item" v-if="type == 2">
				<view class="flex-y-center input-view">
					<text class="input-title">接收方：</text>
					<input :placeholder="'输入'+t('会员')+'ID'" v-model="tomid" @blur="changeQuery" placeholder-style="color:#626262;font-size:28rpx" style="flex:1" />
				</view>
				<view v-if="memberinfo" class="user-info-card">
					<image class="avatar" :src="memberinfo.headimg"></image>
					<view class="user-detail">
						<text>ID：{{memberinfo.id}}</text>
						<text>昵称：{{memberinfo.nickname}}</text>
					</view>
				</view>
				<view v-if="searchError" class="error-msg">{{searchError}}</view>
			</view>

			<!-- 商品列表 -->
			<view class="item">
				<view class="title-view flex-y-center">
					<view>商品列表</view>
				</view>
				<view class="product">
					<view v-for="(item, idx) in prolist" :key="idx" class="product-item">
						<image :src="item.pic" class="product-img"></image>
						<view class="product-info">
							<view class="product-name">{{item.name}}</view>
							<view class="product-sku">规格：{{item.ggname}}</view>
							<view class="product-num">数量：{{item.num}}</view>
						</view>
					</view>
				</view>
			</view>

			<view style="height: 140rpx;"></view>

			<!-- 底部提交按钮 -->
			<view class="footer">
				<button class="submit-btn" :style="{background:'linear-gradient(-90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}" @click="doSubmit">提交</button>
			</view>
			
		</block>
		<loading v-if="loading"></loading>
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
				pre_url: app.globalData.pre_url,
				type: 0,
				prodata: '',
				prolist: [],
				// 发货字段
				linkman: '',
				tel: '',
				address: '',
				regiondata: '',
				express_com: '',
				express_no: '',
				remark:'',
				items: [],
				// 转移字段
				tomid: '',
				memberinfo: '',
				searchError: '',
				submitting: false, // 防止重复提交
				addressxx:''
			}
		},
		onLoad: function(opt) {
			var that = this;
			that.opt = app.getopts(opt);
			that.type = opt.type || 0;
			that.prodata = opt.prodata || '';
			if(this.type == 1){
				app.get('ApiIndex/getCustom',{}, function (customs) {
					var url = app.globalData.pre_url+'/static/area.json';
					uni.request({
						url: url,
						data: {},
						method: 'GET',
						header: { 'content-type': 'application/json' },
						success: function(res2) {
							that.items = res2.data
						}
					});
				});
				uni.setNavigationBarTitle({ title: '发货' });
			}
			if(this.type == 2){
				uni.setNavigationBarTitle({ title: '库存转移' });
			}
			that.getdata();
		},
		methods: {
			getdata: function () {
				var that = this;
				that.loading = true;
				app.post('ApiCloudWarehouse/confirmorder', { type: that.type, prodata: that.prodata }, function(res) {
					that.loading = false;
					if(res.status == 0) {
						return app.alert(res.msg);
					}
					that.prolist = res.data || [];
					that.loaded();
				});
			},
			regionchange: function(e) {
				var value = e.detail.value;
				if (value && value.length >= 3) {
					this.regiondata = value[0].text + '/' + value[1].text + '/' + value[2].text;
				} else {
					this.regiondata = '';
				}
			},
			// 失去焦点时查询会员
			changeQuery: function() {
				var that = this;
				var tomid = that.tomid.trim();
				if(!tomid) {
					that.searchError = '请输入'+that.t('会员')+'ID';
					return;
				}
				that.memberinfo = '';
				that.searchError = '';
				app.get('ApiMy/getMemberBase',{mid:tomid},function (res) {
					that.loading = false
					if(res.status == 1){
						that.memberinfo = res.data;
					}else{
						that.searchError = '未查询到此'+that.t('会员')+'';
					}
				});
			},
			doSubmit: function() {
				var that = this;
				if (that.submitting) return;
				if (that.prolist.length === 0) return app.alert('商品列表为空');
				
				if (that.type == 1) {
					if (!that.linkman) return app.alert('请输入联系人');
					if (!that.tel) return app.alert('请输入联系电话');
					if (!that.regiondata) return app.alert('请选择所在地区');
					if (!that.address) return app.alert('请输入详细地址');
				}
				if (that.type == 2) {
					if (!that.tomid) return app.alert('请输入'+that.t('会员')+'ID');
				}
				that.submitting = true;
				var msg = '确认发货给客户吗？';
				if(that.type == 2){
					msg = '确认转移库存给该'+ that.t('会员') +'吗？'
				}
				app.confirm(msg, function () {
					that.submitRequest();
				}, function() {
					that.submitting = false;
				});
			},
			submitRequest: function() {
				var that = this;
				that.loading = true;
				var params = {
					prodata: that.prodata,
				};
				if (that.type == 1) {
					params.linkman = that.linkman;
					params.tel = that.tel;
					params.region = that.regiondata;
					params.address = that.address;
					params.remark = that.remark;
					params.express_com = that.express_com;
					params.express_no = that.express_no;
					app.post('ApiCloudWarehouse/sendOrder', params, function(res) {
						that.loading = false;
						if (res.status == 1) {
							app.success(res.msg || '发货成功');
							setTimeout(function () {
							  app.goto('/pagesD/cloudwarehouse/orderlist','redirect');
							}, 1000);
						} else {
							app.error(res.msg || '发货失败');
						}
					});
				} else {
					params.tomid = that.tomid;
					app.post('ApiCloudWarehouse/transferStock', params, function(res) {
						that.loading = false;
						if (res.status == 1) {
							app.success(res.msg || '转移成功');
							setTimeout(function () {
							  app.goto('/pagesD/cloudwarehouse/mystock','redirect');
							}, 1000);
						} else {
							app.alert(res.msg || '转移失败');
						}
					});
				}
			},
			setaddressxx: function (e) {
				this.addressxx = e.detail.value;
			},
			shibie: function () {
				var that = this;
				var addressxx = that.addressxx;
				app.post('ApiAddress/shibie', {addressxx: addressxx}, function (res) {
					var isrs = 0;
					if (res.province) {
						isrs = 1;
						that.regiondata = res.province + ',' +res.city + ',' +res.county
					}
					if (res.detail) {
						isrs = 1;
						that.address = res.detail
					}
					if (res.person) {
						isrs = 1;
						that.linkman = res.person
					}
					if (res.phonenum) {
						isrs = 1;
						that.tel = res.phonenum
					}
					if (isrs == 0) {
						app.error('识别失败');
					} else {
						app.success('识别完成');
					}
			  });
			}
		}
	}
</script>

<style>
	.content{width:95%;margin:0 auto;padding-bottom:20rpx}
	.item{background:#fff;border-radius:16rpx;padding:20rpx;margin-top:20rpx}
	.input-view{padding:15rpx 0;display:flex;align-items:center}
	.input-title{width:150rpx;font-size:28rpx;color:#333}
	.warmlayer input, .express input{padding: 0 10rpx;}
	.express .input-view input {height: 76rpx;  line-height: 76rpx;box-sizing: border-box;}
	.warmlayer .input-view{display: flex;align-items: center;width: 100%;border-bottom: 1px #ededed solid;height: 98rpx;}
	.user-info-card{background:#f8f8f8;border-radius:16rpx;padding:20rpx;margin-top:20rpx;display:flex;align-items:center}
	.avatar{width:100rpx;height:100rpx;border-radius:50%;margin-right:20rpx}
	.user-detail{flex:1;display:flex;flex-direction:column}
	.user-detail text{font-size:28rpx;margin-bottom:8rpx;color:#333}
	.error-msg{color:#f56c6c;font-size:26rpx;margin-top:20rpx;text-align:center}
	.title-view{justify-content:space-between;padding-bottom:15rpx;font-size:30rpx;font-weight:bold}
	.product-item{display:flex;padding:20rpx 0;border-bottom:1px solid #f4f4f4}
	.product-img{width:140rpx;height:140rpx;margin-right:20rpx}
	.product-info{flex:1;display:flex;flex-direction:column;justify-content:center}
	.product-name{font-size:28rpx;font-weight:bold;margin-bottom:10rpx}
	.product-sku{font-size:24rpx;color:#999;margin-bottom:8rpx}
	.product-num{font-size:26rpx;color:#ff4246}
	.footer{position:fixed;bottom:0;left:0;width:100%;background:#fff;padding:20rpx 30rpx;box-shadow:0 -2rpx 10rpx rgba(0,0,0,0.05);z-index:100}
	.submit-btn{width:100%;height:90rpx;line-height:90rpx;color:#fff;font-size:32rpx;border-radius:48rpx;border:none}
	.submit-btn::after{border:none}
	
</style>