<template>
<view class="container">
	<block v-if="isload">
		<!-- #ifndef H5 || APP-PLUS -->
		<view class="topsearch flex-y-center">
			<view class="f1 flex-y-center">
				<image class="img" :src="pre_url+'/static/img/search_ico.png'"></image>
				<input :value="keyword" placeholder="搜索卡号/会员昵称/手机号" placeholder-style="font-size:24rpx;color:#C2C2C2" @confirm="searchConfirm"></input>
			</view>
		</view>
		<!-- #endif -->
		<view class="filter-row flex-y-center">
			<picker class="filter-picker" :range="cardTypeOptions" range-key="name" :value="cardTypeIndex" @change="onCardTypeChange">
				<view class="filter-item">{{cardTypeOptions[cardTypeIndex].name}} <text class="arrow">&#9660;</text></view>
			</picker>
			<picker class="filter-picker" :range="statusOptions" range-key="name" :value="statusIndex" @change="onStatusChange">
				<view class="filter-item">{{statusOptions[statusIndex].name}} <text class="arrow">&#9660;</text></view>
			</picker>
		</view>
		<view class="add-bar" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterCard_edit'))">
			<view class="add-btn" @tap="gotoAdd">+ 添加水卡</view>
		</view>
		<view class="card-content">
			<block v-for="(item, index) in datalist" :key="index">
				<view class="card-box">
					<view class="card-head flex-y-center">
						<text class="card-no">{{item.card_no}}</text>
						<view class="flex1"></view>
						<text class="card-st" :class="item.status == 1 ? 'st-normal' : item.status == 2 ? 'st-loss' : 'st-disable'">{{item.status_name}}</text>
					</view>
					<view class="card-body">
						<view class="info-row">
							<text class="info-label">卡类型：</text>
							<text class="info-val">{{item.card_type_hex_name}}</text>
						</view>
						<view class="info-row">
							<text class="info-label">消费模式：</text>
							<text class="info-val">{{item.consume_mode_name}}</text>
						</view>
						<view class="info-row" v-if="item.card_type_hex == '01'">
							<text class="info-label">余额：</text>
							<text class="info-val price">￥{{item.balance}}</text>
						</view>
						<view class="info-row" v-if="item.card_type_hex != '01'">
							<text class="info-label">剩余次数：</text>
							<text class="info-val">{{item.remain_times}} / {{item.total_times}}</text>
						</view>
						<view class="info-row" v-if="item.mid > 0">
							<text class="info-label">绑定会员：</text>
							<image class="member-avatar" :src="item.headimg" mode="aspectFill" />
							<text class="info-val">{{item.nickname || '--'}}(ID:{{item.mid}})</text>
						</view>
						<view class="info-row" v-if="!item.mid || item.mid == 0">
							<text class="info-label">绑定会员：</text>
							<text class="info-val" style="color:#999">未绑定</text>
						</view>
						<view class="info-row" v-if="item.expire_date">
							<text class="info-label">有效期：</text>
							<text class="info-val">{{item.expire_date}}</text>
						</view>
					</view>
					<view class="card-op">
						<block v-if="item.status == 1">
							<view class="op-btn recharge-btn" @tap="gotoRecharge" :data-id="item.id" :data-card-no="item.card_no" :data-is-balance="item.card_type_hex == '01' ? 1 : 0" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterCard_recharge'))">充值</view>
							<view class="op-btn" @tap="gotoLoss" :data-id="item.id" :data-card-no="item.card_no" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterCard_loss'))">挂失</view>
						</block>
						<block v-if="item.status == 2">
							<view class="op-btn recharge-btn" @tap="gotoLoss" :data-id="item.id" :data-card-no="item.card_no" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterCard_loss'))">补卡</view>
						</block>
						<view class="op-btn" @tap="gotoCardLog" :data-id="item.id" :data-card-no="item.card_no" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterCard_log'))">记录</view>
						<view class="op-btn edit-btn" @tap="gotoEdit" :data-id="item.id" v-if="(auth_data_menu.includes('all') || auth_data_menu.includes('YuefengWaterCard_edit'))">编辑</view>
					</view>
				</view>
			</block>
		</view>
	</block>
	<loading v-if="loading"></loading>
	<nomore v-if="nomore"></nomore>
	<nodata v-if="nodata"></nodata>
	<popmsg ref="popmsg"></popmsg>
</view>
</template>

<script>
var app = getApp();

export default {
	data() {
		return {
			datalist: [],
			pagenum: 1,
			nomore: false,
			loading: false,
			isload: false,
			nodata: false,
			keyword: '',
			cardTypeIndex: 0,
			cardTypeOptions: [],
			statusIndex: 0,
			statusOptions: [],
			card_type_hex: '',
			filterStatus: '',
			pre_url: app.globalData.pre_url,
			auth_data_menu:{}
		};
	},
	onLoad: function(opt) {
		this.opt = app.getopts(opt);
		this.loadOptions();
		this.getdata();
	},
	onPullDownRefresh: function() {
		this.getdata();
	},
	onReachBottom: function() {
		if (!this.nodata && !this.nomore) {
			this.pagenum = this.pagenum + 1;
			this.getdata(true);
		}
	},
	onNavigationBarSearchInputConfirmed: function(e) {
		this.searchConfirm({ detail: { value: e.text } });
	},
	onShow: function() {
		this.getdata();
	},
	methods: {
		loadOptions: function() {
			var that = this;
			app.post('ApiAdminYuefengWater/getCardOptions', {}, function(res) {
				if (res.status == 1) {
					that.cardTypeOptions = [{name: '全部类型', value: ''}].concat(res.typeOptions || []);
					that.statusOptions = res.statusOptions || [];
				}
			});
		},
		getdata: function(loadmore) {
			if (!loadmore) {
				this.pagenum = 1;
				this.datalist = [];
			}
			var that = this;
			that.nodata = false;
			that.nomore = false;
			that.loading = true;
			app.post('ApiAdminYuefengWater/getCardList', {
				keyword: that.keyword,
				card_type_hex: that.card_type_hex,
				status: that.filterStatus,
				pagenum: that.pagenum
			}, function(res) {
				that.loading = false;
				var data = res.datalist;
				if (that.pagenum == 1) {
					that.datalist = data;
					if (data.length == 0) { that.nodata = true; }
					that.auth_data_menu = res.auth_data_menu;
					that.loaded();
				} else {
					if (data.length == 0) {
						that.nomore = true;
					} else {
						that.datalist = that.datalist.concat(data);
					}
				}
			});
		},
		gotoRecharge: function(e) {
			var id = e.currentTarget.dataset.id;
			var cardNo = e.currentTarget.dataset.cardNo;
			var isBalance = e.currentTarget.dataset.isBalance;
			app.goto('/adminExt/yuefengWater/cardRecharge?id=' + id + '&card_no=' + cardNo + '&is_balance=' + isBalance);
		},
		gotoLoss: function(e) {
			var id = e.currentTarget.dataset.id;
			var cardNo = e.currentTarget.dataset.cardNo;
			app.goto('/adminExt/yuefengWater/cardLoss?id=' + id + '&card_no=' + cardNo);
		},
		gotoCardLog: function(e) {
			var id = e.currentTarget.dataset.id;
			var cardNo = e.currentTarget.dataset.cardNo;
			app.goto('/adminExt/yuefengWater/cardLog?id=' + id + '&card_no=' + cardNo);
		},
		gotoAdd: function() {
			uni.navigateTo({ url: '/adminExt/yuefengWater/cardEdit' });
		},
		gotoEdit: function(e) {
			var id = e.currentTarget.dataset.id;
			uni.navigateTo({ url: '/adminExt/yuefengWater/cardEdit?id=' + id });
		},
		onCardTypeChange: function(e) {
			this.cardTypeIndex = e.detail.value;
			this.card_type_hex = this.cardTypeOptions[this.cardTypeIndex].value;
			this.getdata();
		},
		onStatusChange: function(e) {
			this.statusIndex = e.detail.value;
			this.filterStatus = this.statusOptions[this.statusIndex].value;
			this.getdata();
		},
		searchConfirm: function(e) {
			this.keyword = e.detail.value;
			this.getdata(false);
		}
	}
};
</script>

<style>
.container { width: 100%; }
.add-bar { width: 94%; margin: 10rpx 3%; display: flex; justify-content: flex-end; }
.add-btn { padding: 12rpx 30rpx; background: #2A6DF7; color: #fff; border-radius: 30rpx; font-size: 26rpx; }
.topsearch { width: 94%; margin: 10rpx 3%; }
.topsearch .f1 { height: 60rpx; border-radius: 30rpx; border: 0; background-color: #fff; flex: 1; }
.topsearch .f1 .img { width: 24rpx; height: 24rpx; margin-left: 10px; }
.topsearch .f1 input { height: 100%; flex: 1; padding: 0 20rpx; font-size: 28rpx; color: #333; }
.filter-row { width: 94%; margin: 10rpx 3%; display: flex; }
.filter-item { padding: 12rpx 24rpx; background: #f0f0f0; border-radius: 6rpx; font-size: 24rpx; color: #666; margin-right: 16rpx; }
.arrow { font-size: 18rpx; margin-left: 4rpx; }
.card-content { display: flex; flex-direction: column; padding-bottom: 80rpx; }
.card-box { width: 94%; margin: 10rpx 3%; padding: 16rpx 3%; background: #fff; border-radius: 8px; }
.card-head { display: flex; width: 100%; border-bottom: 1px #f4f4f4 solid; height: 60rpx; line-height: 60rpx; }
.card-no { font-weight: bold; color: #333; font-size: 28rpx; }
.card-st { font-size: 24rpx; }
.card-st.st-normal { color: #07C160; }
.card-st.st-loss { color: #FA5151; }
.card-st.st-disable { color: #999; }
.card-body { padding: 12rpx 0; }
.info-row { display: flex; align-items: center; height: 40rpx; line-height: 40rpx; margin-bottom: 4rpx; }
.info-label { font-size: 24rpx; color: #999; }
.info-val { font-size: 24rpx; color: #333; }
.info-val.price { color: #FA5151; font-weight: bold; }
.member-avatar { width: 36rpx; height: 36rpx; border-radius: 50%; margin-right: 8rpx; }
.card-op { display: flex; border-top: 1px solid #f4f4f4; padding-top: 12rpx; }
.op-btn { padding: 10rpx 24rpx; background: #f0f0f0; border: 1px solid #ddd; border-radius: 6rpx; font-size: 24rpx; color: #333; margin-right: 16rpx; text-align: center; }
.recharge-btn { background: #2A6DF7; color: #fff; border-color: #2A6DF7; }
.edit-btn { background: #FF9800; color: #fff; border-color: #FF9800; }
</style>
