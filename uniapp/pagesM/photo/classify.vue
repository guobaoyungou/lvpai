<template>
<view class="container">
	<block v-if="isload">
		<view class="content-container">
			<view class="nav_left">
				<view :class="'nav_left_items all-item ' + (activeKey == 'all' ? 'active' : '')" :style="{color:activeKey == 'all'?t('color1'):'#333'}" @tap="showAll"><view class="before" :style="{background:t('color1')}"></view>全部</view>
				<!--推荐分组置顶且默认展开；推荐分类及其二级分类集中展示-->
				<view :class="'nav_left_items group-item ' + (expandedKey == 'recommend' ? 'expanded' : '')" @tap="toggleRecommend">
					<text>推荐</text><text class="cate-arrow">{{expandedKey == 'recommend' ? '▴' : '▾'}}</text>
				</view>
				<block v-if="expandedKey == 'recommend'">
					<block v-for="item in recommendedCategories" :key="'r-' + item.id">
						<view :class="'nav_left_items cate-item ' + (activeKey == 'normal-' + item.id ? 'active' : '')" :style="{color:activeKey == 'normal-' + item.id?t('color1'):'#333'}" @tap="switchRootCate" :data-key="'normal-' + item.id" :data-id="item.id">{{item.name}}</view>
						<view v-for="child in item.children || []" :key="'rc-' + child.id" :class="'nav_left_items cate-child ' + (activeKey == 'child-' + child.id ? 'active' : '')" :style="{color:activeKey == 'child-' + child.id?t('color1'):'#333'}" @tap="switchChildCate" :data-key="'normal-' + item.id" :data-id="child.id">{{child.name}}</view>
					</block>
					<view v-if="recommendedCategories.length == 0" class="cate-empty">暂无推荐分类</view>
				</block>
				<!--普通一级分类：手风琴互斥展开-->
				<block v-for="item in normalCategories" :key="'n-' + item.id">
					<view :class="'nav_left_items cate-item ' + (expandedKey == 'normal-' + item.id ? 'expanded' : '') + ' ' + (activeKey == 'normal-' + item.id ? 'active' : '')" :style="{color:activeKey == 'normal-' + item.id?t('color1'):'#333'}" @tap="switchRootCate" :data-key="'normal-' + item.id" :data-id="item.id">
						<text>{{item.name}}</text><text class="cate-arrow">{{expandedKey == 'normal-' + item.id ? '▴' : '▾'}}</text>
					</view>
					<block v-if="expandedKey == 'normal-' + item.id">
						<view v-for="child in item.children || []" :key="'c-' + child.id" :class="'nav_left_items cate-child ' + (activeKey == 'child-' + child.id ? 'active' : '')" :style="{color:activeKey == 'child-' + child.id?t('color1'):'#333'}" @tap="switchChildCate" :data-key="'normal-' + item.id" :data-id="child.id">{{child.name}}</view>
					</block>
				</block>
			</view>
			<view class="nav_right">
				<view class="view-bar">
					<view class="view-toggle" @tap="toggleDropdown">
						<view class="grid-icon"><view class="gi"></view><view class="gi"></view><view class="gi"></view><view class="gi"></view></view>
						<text class="view-name">{{styleNames[curStyle]}}</text>
						<text class="arrow">▾</text>
					</view>
					<view class="view-mask" v-if="dropdownOpen" @tap="dropdownOpen = false"></view>
					<!--显示方式下拉：style 1单排 2双排 3三排 4横排滑动 5瀑布流（默认瀑布流）-->
					<view class="view-dropdown" v-if="dropdownOpen">
						<view :class="'vd-item' + (curStyle == 1 ? ' on' : '')" :style="curStyle == 1 ? 'color:' + t('color1') : ''" @tap="pickStyle" data-style="1">单排</view>
						<view :class="'vd-item' + (curStyle == 2 ? ' on' : '')" :style="curStyle == 2 ? 'color:' + t('color1') : ''" @tap="pickStyle" data-style="2">双排</view>
						<view :class="'vd-item' + (curStyle == 3 ? ' on' : '')" :style="curStyle == 3 ? 'color:' + t('color1') : ''" @tap="pickStyle" data-style="3">三排</view>
						<view :class="'vd-item' + (curStyle == 4 ? ' on' : '')" :style="curStyle == 4 ? 'color:' + t('color1') : ''" @tap="pickStyle" data-style="4">横排滑动</view>
						<view :class="'vd-item' + (curStyle == 5 ? ' on' : '')" :style="curStyle == 5 ? 'color:' + t('color1') : ''" @tap="pickStyle" data-style="5">瀑布流</view>
					</view>
				</view>
				<scroll-view class="tpl-box" scroll-y="true" @scrolltolower="scrolltolower">
					<!--五样式卡片列表：复用 diy「AI模板」组件 dp-aitpl（style 1单排 2双排 3三排 4横排滑动 5瀑布流）-->
					<dp-aitpl v-if="datalist.length > 0" :params="tplParams" :data="tplData"></dp-aitpl>
					<view class="loadmore" v-if="loading">加载中...</view>
					<view class="loadmore" v-if="nomore && datalist.length > 0">没有更多了</view>
					<view class="nodata" v-if="!loading && datalist.length == 0">暂无相关创作模板</view>
				</scroll-view>
			</view>
		</view>
	</block>
</view>
</template>
<script>
var app = getApp();
export default {
	data() {
		return {
			isload: false,
			loading: false,
			nomore: false,
			clist: [],
			expandedKey: 'recommend',
			activeKey: 'all',
			curCateId: 0,
			requestSeq: 0,
			curStyle: 5,
			dropdownOpen: false,
			styleNames: { 1: '单排', 2: '双排', 3: '三排', 4: '横排滑动', 5: '瀑布流' },
			pagenum: 1,
			datalist: [],
			pre_url: app.globalData.pre_url
		}
	},
	computed: {
		recommendedCategories: function () {
			return this.clist.filter(function (item) { return item.is_recommend == 1; });
		},
		normalCategories: function () {
			return this.clist.filter(function (item) { return item.is_recommend != 1; });
		},
		//dp-aitpl 组件参数：style 1单排 2双排 3三排 4横排滑动 5瀑布流；边距清零贴合橱窗页
		tplParams: function () {
			return {
				style: String(this.curStyle),
				showname: '1',
				showprice: '1',
				background: 'transparent',
				margin_y: 0,
				margin_x: 0,
				padding_y: 0,
				padding_x: 0
			};
		},
		//ApiPhoto/templates 字段映射为 dp-aitpl 数据形态（pic/pricetxt/hrefurl）
		tplData: function () {
			var pre_url = this.pre_url;
			return this.datalist.map(function (item) {
				var pricetxt = item.charge_mode == 'point' ? item.point_price + '积分' : (parseFloat(item.price) == 0 ? '免费' : '¥' + item.price);
				return {
					id: item.id,
					name: item.name,
					pic: item.cover,
					pricetxt: pricetxt,
					media_type: item.media_type,
					hrefurl: 'url::' + pre_url + '/h5/photo/index.html?tpl=' + item.id
				};
			});
		}
	},
	onLoad: function (options) {
		var that = this;
		//URL 参数可选定制初始样式（/pagesM/photo/classify?style=4）
		if (options && options.style) {
			var st = parseInt(options.style);
			if (st >= 1 && st <= 5) that.curStyle = st;
		}
		//创作分类树：后台「创作→创作分类」维护，ApiPhoto/categories 免登录输出启用节点
		app.post('ApiPhoto/categories', {}, function (res) {
			if (res.status == 1) {
				that.clist = res.data.categories || [];
			}
			that.isload = true;
			that.getdata(true);
		});
	},
	methods: {
		toggleDropdown: function () {
			this.dropdownOpen = !this.dropdownOpen;
		},
		pickStyle: function (e) {
			var st = parseInt(e.currentTarget.dataset.style);
			if (st >= 1 && st <= 5) this.curStyle = st;
			this.dropdownOpen = false;
		},
		showAll: function () {
			this.activeKey = 'all';
			this.curCateId = 0;
			this.getdata(true);
		},
		toggleRecommend: function () {
			this.expandedKey = this.expandedKey == 'recommend' ? '' : 'recommend';
		},
		switchRootCate: function (e) {
			var key = e.currentTarget.dataset.key;
			this.activeKey = key;
			this.curCateId = parseInt(e.currentTarget.dataset.id) || 0;
			//再次点击已展开的一级分类时收起；点击其他分类自动互斥展开。
			this.expandedKey = this.expandedKey == key ? '' : key;
			this.getdata(true);
		},
		switchChildCate: function (e) {
			this.activeKey = 'child-' + e.currentTarget.dataset.id;
			this.expandedKey = e.currentTarget.dataset.key;
			this.curCateId = parseInt(e.currentTarget.dataset.id) || 0;
			this.getdata(true);
		},
		getdata: function (reset) {
			var that = this;
			if (reset) {
				that.pagenum = 1;
				that.datalist = [];
				that.nomore = false;
			}
			var seq = ++that.requestSeq;
			var page = that.pagenum;
			var cateId = that.curCateId;
			that.loading = true;
			//ApiPhoto/templates：一级分类含其启用子级；二级分类按自身ID筛选。仅接受最新请求响应。
			app.post('ApiPhoto/templates', {page: page, cate_id: cateId, media_type: ''}, function (res) {
				if (seq != that.requestSeq) return;
				that.loading = false;
				if (res.status == 1) {
					var list = res.data.list || [];
					that.datalist = that.datalist.concat(list);
					that.nomore = list.length < 20;
				} else {
					that.nomore = true;
				}
			});
		},
		scrolltolower: function () {
			if (!this.loading && !this.nomore) {
				this.pagenum++;
				this.getdata(false);
			}
		}
	}
}
</script>
<style>
page {height:100vh;}
.container{width: 100%;height:100%;max-width:640px;background-color: #fff;color: #939393;display: flex;flex-direction:column}
.content-container{flex:1;height:100%;display:flex;overflow: hidden;}

.nav_left{width: 25%;height:100%;background: #ffffff;overflow-y:scroll;}
.nav_left .nav_left_items{line-height:50rpx;color:#333;font-weight:bold;border-bottom:0px solid #E6E6E6;font-size:28rpx;position: relative;border-right:0 solid #E6E6E6;padding:25rpx 30rpx;}
.nav_left .nav_left_items.active{background: #fff;color:#333;font-size:28rpx;font-weight:bold}
.nav_left .nav_left_items .before{display:none;position:absolute;top:50%;margin-top:-12rpx;left:10rpx;height:24rpx;border-radius:4rpx;width:8rpx}
.nav_left .group-item{display:flex;align-items:center;justify-content:space-between;background:#faf9fc;color:#666;font-size:26rpx;}
.nav_left .cate-item{display:flex;align-items:center;justify-content:space-between;font-size:26rpx;}
.nav_left .cate-arrow{font-size:20rpx;color:#aaa;font-weight:normal;}
.nav_left .cate-child{padding-left:44rpx;font-size:24rpx;font-weight:normal;color:#777;line-height:44rpx;}
.nav_left .cate-child.active{background:#faf9fc;}
.nav_left .cate-empty{padding:18rpx 20rpx;color:#aaa;font-size:22rpx;}
.nav_left .nav_left_items.active .before{display:block}

.nav_right{width: 75%;height:100%;display:flex;flex-direction:column;background: #f6f6f6;box-sizing: border-box;padding:20rpx 20rpx 0 20rpx}
.view-bar{position:relative;display:flex;justify-content:flex-end;align-items:center;margin-bottom:14rpx;flex-shrink:0}
.view-toggle{display:flex;align-items:center;background:#FFFFFF;border-radius:10rpx;padding:12rpx 22rpx}
.grid-icon{width:28rpx;height:28rpx;display:flex;flex-wrap:wrap;align-content:space-between;justify-content:space-between;margin-right:10rpx}
.grid-icon .gi{width:12rpx;height:12rpx;background:#8B7BC7;border-radius:2rpx}
.view-name{font-size:24rpx;color:#333;margin-right:6rpx}
.view-bar .arrow{font-size:20rpx;color:#999}
.view-mask{position:fixed;top:0;left:0;right:0;bottom:0;z-index:998}
.view-dropdown{position:absolute;top:100%;right:0;margin-top:8rpx;background:#FFFFFF;border-radius:10rpx;box-shadow:0 6rpx 24rpx rgba(0,0,0,0.12);z-index:999;overflow:hidden;min-width:220rpx}
.view-dropdown .vd-item{font-size:26rpx;color:#333;line-height:72rpx;padding:0 30rpx;border-bottom:1px solid #F5F5F5}
.view-dropdown .vd-item:last-child{border-bottom:0}
.view-dropdown .vd-item.on{font-weight:bold}
.tpl-box{width: 100%;flex:1;height:0;box-sizing: border-box;}
.loadmore{height:70rpx;line-height:70rpx;text-align:center;color:#999;font-size:24rpx}
.nodata{height:200rpx;line-height:200rpx;text-align:center;color:#999;font-size:26rpx}
::-webkit-scrollbar{width: 0;height: 0;color: transparent;}
</style>
