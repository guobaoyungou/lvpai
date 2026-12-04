<template>
<view class="an-page">
	<block v-if="isload">
		<!-- hero 封面轮播（5 版效果图示意） -->
		<view class="an-hero">
			<swiper v-if="covers.length" class="an-hero-swiper" :indicator-dots="covers.length > 1" indicator-color="rgba(255,255,255,.5)" indicator-active-color="#ffffff" :autoplay="true" :circular="true" :interval="4000">
				<swiper-item v-for="(c, i) in covers" :key="i">
					<image :src="c" mode="aspectFill" class="an-hero-img"></image>
				</swiper-item>
			</swiper>
			<view v-else class="an-hero-swiper an-hero-ph"></view>
			<view class="an-hero-cap">
				<view class="t1">{{app.name}}</view>
				<view class="t2">{{app.subtitle}}</view>
			</view>
		</view>

		<!-- 上传卡：未传态 / 已传态 -->
		<view class="an-up" @tap="onUpload">
			<block v-if="uploaded">
				<image :src="preview" mode="aspectFill" class="an-up-ava"></image>
				<view class="b">已上传 · 点击更换</view>
				<view class="s">更换照片将重新分析</view>
			</block>
			<block v-else>
				<view class="an-up-ico">＋</view>
				<view class="b">上传自拍，免费分析</view>
				<view class="s">正面免冠 · JPG/PNG/WebP ≤10MB · 建议单人脸清晰照</view>
			</block>
		</view>

		<!-- 分析加载态 -->
		<view class="an-card an-loading" v-if="analyzing">
			<view class="an-spin"></view>
			<view class="lt">AI 正在分析你的形象…</view>
			<view class="ls">{{loadingText}}</view>
			<view class="ll">约需 10–30 秒，可稍后回到本页查看结果</view>
		</view>

		<!-- 失败/不合格 -->
		<view class="an-card an-fail" v-if="failText && !analyzing">
			<view class="ft">{{failText}}</view>
			<button v-if="retryId" class="fb" :style="{background:t('color1')}" @tap="startAnalyze(retryId)">重试分析</button>
		</view>

		<!-- 方案卡区（分析成功后） -->
		<block v-if="detail && detail.status == 2">
			<view class="an-sect">你的专属改造方案</view>
			<view class="an-card an-sum">
				<view class="lead">{{detail.result.summary || detail.summary}}</view>
				<view class="chips">
					<text class="chip" v-if="detail.result.face_shape">{{detail.result.face_shape}}</text>
					<text class="chip" v-if="detail.result.temperament && detail.result.temperament.main">气质 · {{detail.result.temperament.main}}</text>
					<text class="chip" v-for="(s, i) in detail.result.scenes || []" :key="'sc' + i">{{s}}</text>
				</view>
			</view>
			<view class="an-card an-plan">
				<view class="ph"><view class="pi">格</view><view class="pt">风格定位</view></view>
				<view class="pl" v-if="detail.result.temperament && detail.result.temperament.main">核心气质：{{detail.result.temperament.main}}<text v-if="detail.result.temperament.alt"> · 备选方向：{{detail.result.temperament.alt}}</text></view>
				<view class="pl" v-if="detail.result.proportion">{{detail.result.proportion}}</view>
				<view class="pl" v-if="detail.result.skin">{{detail.result.skin}}</view>
			</view>
			<view class="an-card an-plan">
				<view class="ph"><view class="pi">发</view><view class="pt">发型建议</view></view>
				<block v-if="detail.result.hair && (detail.result.hair.recommend || []).length">
					<view class="psub">推荐尝试</view>
					<view class="pl" v-for="(x, i) in detail.result.hair.recommend" :key="'hr' + i">{{x}}</view>
				</block>
				<block v-if="detail.result.hair && (detail.result.hair.avoid || []).length">
					<view class="psub">建议回避</view>
					<view class="pl bad" v-for="(x, i) in detail.result.hair.avoid" :key="'ha' + i">{{x}}</view>
				</block>
			</view>
			<view class="an-card an-plan" v-if="(detail.result.makeup || []).length">
				<view class="ph"><view class="pi">妆</view><view class="pt">妆容建议</view></view>
				<view class="pl" v-for="(x, i) in detail.result.makeup" :key="'mk' + i">{{x}}</view>
			</view>
			<view class="an-card an-plan" v-if="detail.result.outfit">
				<view class="ph"><view class="pi">穿</view><view class="pt">穿搭建议</view></view>
				<view class="colors">
					<text class="color" v-if="detail.result.outfit.palette">{{detail.result.outfit.palette}}</text>
					<text class="color" v-for="(c, i) in detail.result.outfit.colors || []" :key="'oc' + i">{{c}}</text>
				</view>
				<view class="pl" v-for="(x, i) in detail.result.outfit.items || []" :key="'oi' + i">{{x}}</view>
			</view>
			<view class="an-card an-plan" v-if="(detail.result.photo_tips || []).length || (detail.result.retouch || []).length">
				<view class="ph"><view class="pi">拍</view><view class="pt">拍摄 / 修图建议</view></view>
				<block v-if="(detail.result.photo_tips || []).length">
					<view class="psub">拍摄</view>
					<view class="pl" v-for="(x, i) in detail.result.photo_tips" :key="'pt' + i">{{x}}</view>
				</block>
				<block v-if="(detail.result.retouch || []).length">
					<view class="psub">修图方向</view>
					<view class="pl" v-for="(x, i) in detail.result.retouch" :key="'rt' + i">{{x}}</view>
				</block>
			</view>
			<view class="an-card an-plan" v-if="(detail.result.avoid || []).length">
				<view class="ph"><view class="pi">避</view><view class="pt">避免事项</view></view>
				<view class="pl bad" v-for="(x, i) in detail.result.avoid" :key="'av' + i">{{x}}</view>
			</view>

			<!-- 5 版风格 -->
			<view class="an-card" v-if="(detail.styles || []).length">
				<view class="an-ct">改造效果图 · 5 版风格</view>
				<view class="an-styles">
					<view class="an-style" v-for="(s, i) in detail.styles" :key="'st' + s.template_id">
						<view class="tag" v-if="s.recommend">为你推荐</view>
						<image v-if="s.cover" :src="s.cover" mode="aspectFill" class="as-img"></image>
						<view v-else class="as-img as-noimg">效果示意待补</view>
						<view class="as-body">
							<view class="as-n">{{s.name}}</view>
							<view class="as-d">{{s.desc}}</view>
						</view>
					</view>
				</view>
			</view>
		</block>

		<!-- 应用说明 + 费用 -->
		<view class="an-card">
			<view class="an-ct">应用说明</view>
			<view class="an-desc">{{app.description}}</view>
			<view class="an-steps">
				<view class="st"><view class="sb">① 先分析</view><view class="ss">免费 · 人脸与气质诊断</view></view>
				<view class="st"><view class="sb">② 再方案</view><view class="ss">7 张卡 · 条条可执行</view></view>
				<view class="st"><view class="sb">③ 后出图</view><view class="ss">5 版效果图 · 先看再动手</view></view>
			</view>
			<view class="an-prices">
				<view class="pr"><text>形象分析</text><text>免费</text></view>
				<view class="pr"><text>5 版改造效果图（打包）</text><text>{{app.price > 0 ? '¥' + app.price.toFixed(2) : '免费'}}</text></view>
				<view class="pr total"><text>出图一次应付</text><text class="tp" :style="{color:t('color1')}">{{app.price > 0 ? '¥' + app.price.toFixed(2) : '免费'}}</text></view>
			</view>
		</view>

		<!-- 我的分析记录 -->
		<view class="an-card" v-if="records.length">
			<view class="an-ct">我的分析记录</view>
			<view class="an-rec" v-for="(r, i) in records" :key="'r' + r.id">
				<image v-if="r.image" :src="r.image" mode="aspectFill" class="rc-img"></image>
				<view v-else class="rc-img"></view>
				<view class="rc-t">
					<view class="rc-b">{{r.summary || r.fail_reason || ('分析记录 #' + r.id)}}</view>
					<view class="rc-s">{{fmtTime(r.createtime)}}<text v-if="r.batch_id"> · 已生成效果图</text></view>
				</view>
				<text class="rc-st" :style="{color:stColor(r.status)}">{{r.status_text}}</text>
				<view class="rc-btn" :style="{color:t('color1')}" @tap="openRecord(r)">{{r.status == 2 ? '查看' : (r.status == 3 ? '重试' : (r.status == 1 ? '进度' : '—'))}}</view>
			</view>
		</view>

		<view class="an-foot">本服务分析内容由人工智能（AI）产生，仅供参考</view>
		<view style="height:140rpx"></view>

		<!-- 底部固定栏：三态 -->
		<view class="an-bar">
			<view class="bar-info">
				<view class="bi">{{barInfo}}</view>
				<view class="bp" :style="{color:t('color1')}">{{barPrice}}</view>
			</view>
			<button class="bar-btn" :class="barDisabled ? 'dis' : ''" :style="barDisabled ? '' : {background:t('color1')}" @tap="onBar">{{barText}}</button>
		</view>

		<!-- 隐私同意弹窗（首次分析/下单前） -->
		<view class="an-mask" v-if="showPrivacy">
			<view class="an-dlg">
				<view class="dg-t">人像信息处理告知</view>
				<scroll-view class="dg-c" scroll-y="true">
					<view>在使用「形象分析改造」前，请仔细阅读并理解以下内容：</view>
					<view class="dg-p">1. 人像属于生物识别相关敏感个人信息。你上传的人像照片将仅用于本次 AI 形象分析与生成服务：发送至人脸检测服务与 AI 大模型完成形象诊断与效果图生成；生成完成后原图与成品默认保留，用于你随时重新查看与下载；我们不会将你的人像用于模型训练，也不会向无关第三方提供。</view>
					<view class="dg-p">2. 保存期限：成品与原图在你主动删除前持续保留；你也可以随时在「我的作品」中删除，删除后服务器上的图片文件将一并清除。</view>
					<view class="dg-p">3. 你有权拒绝：不同意本告知将无法使用本服务，但不影响你使用平台其他功能。</view>
				</scroll-view>
				<view class="dg-agree" @tap="privacyChecked = !privacyChecked">
					<view class="ckbox" :class="privacyChecked ? 'on' : ''">{{privacyChecked ? '✓' : ''}}</view>
					<text>我已阅读并同意上述人像信息处理告知</text>
				</view>
				<view class="dg-btns">
					<view class="dg-refuse" @tap="showPrivacy = false">不同意</view>
					<view class="dg-ok" :class="privacyChecked ? '' : 'na'" :style="privacyChecked ? {background:t('color1')} : ''" @tap="agreePrivacy">同意并继续</view>
				</view>
			</view>
		</view>
	</block>
	<view v-else class="an-empty">{{emptyText}}</view>
</view>
</template>

<script>
var app = getApp();
// 与 h5/photo/app.js CFG.privacyVersion、privacy.html 保持同步（升版即重新弹窗留证）
var PRIVACY_VERSION = '2026-11-12-v1';
var LOAD_TEXTS = ['识别脸型轮廓…', '分析五官比例…', '判断肤色冷暖…', '解读气质风格…', '整理改造建议…'];
export default {
	data() {
		return {
			isload: false,
			emptyText: '应用加载中…',
			app: {name: '', subtitle: '', description: '', price: 0},
			covers: [],
			uploaded: '',
			preview: '',
			analyzing: false,
			loadingText: LOAD_TEXTS[0],
			failText: '',
			retryId: 0,
			detail: null,
			records: [],
			submitting: false,
			showPrivacy: false,
			privacyChecked: false,
			pendingAction: '',
			loadingTimer: 0,
			pollTimer: 0
		}
	},
	computed: {
		barInfo: function () {
			if (this.analyzing || (this.detail && this.detail.status == 1)) return 'AI 正在分析，预计 10–30 秒';
			if (this.detail && this.detail.status == 2 && this.detail.batch_id) return '效果图生成中/已完成';
			if (this.detail && this.detail.status == 2) return '方案已生成 · 含 5 版全部效果图';
			if (this.uploaded) return '照片就绪，分析免费';
			return '一张自拍，看懂自己的脸型、气质与风格';
		},
		barPrice: function () {
			if (this.detail && this.detail.status == 2 && !this.detail.batch_id) return this.app.price > 0 ? '¥' + this.app.price.toFixed(2) : '';
			if (this.detail && this.detail.status == 2) return '';
			return this.uploaded || this.analyzing ? '免费' : '分析免费';
		},
		barText: function () {
			if (this.analyzing || (this.detail && this.detail.status == 1)) return '分析中…';
			if (this.detail && this.detail.status == 2 && this.detail.batch_id) return '查看生成进度';
			if (this.detail && this.detail.status == 2) return this.app.price > 0 ? '生成 5 版效果图 ¥' + this.app.price.toFixed(2) : '免费生成效果图';
			if (this.uploaded) return '开始免费分析';
			return '上传自拍，免费分析';
		},
		barDisabled: function () {
			return this.analyzing || (this.detail && this.detail.status == 1) || this.submitting;
		}
	},
	onLoad: function (options) {
		var that = this;
		app.post('ApiPhotoAnalysis/appInfo', {}, function (res) {
			if (res.status != 1 || !res.data) {
				that.emptyText = res.msg || '该应用暂未开放';
				return;
			}
			that.app = res.data;
			that.covers = res.data.covers || [];
			that.isload = true;
			try { uni.setNavigationBarTitle({title: res.data.name || '形象分析改造'}); } catch (e) {}
			// 登录态：拉记录恢复；?id= 直达详情
			if (app.globalData.mid > 0) {
				that.loadRecords();
				var initId = options && options.id ? parseInt(options.id) : 0;
				if (initId) that.fetchStatus(initId);
			}
		});
	},
	onUnload: function () {
		this.clearTimers();
	},
	methods: {
		stColor: function (st) {
			var m = {1: '#909399', 2: '#67c23a', 3: '#d36b83', 4: '#e6a23c'};
			return m[st] || '#999';
		},
		fmtTime: function (ts) {
			if (!ts) return '';
			var d = new Date(ts * 1000);
			var p = function (n) { return n < 10 ? '0' + n : n; };
			return (d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
		},
		clearTimers: function () {
			if (this.loadingTimer) { clearInterval(this.loadingTimer); this.loadingTimer = 0; }
			if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = 0; }
		},
		privacyOk: function () {
			try { return uni.getStorageSync('photo_privacy_v') === PRIVACY_VERSION; } catch (e) { return false; }
		},
		needPrivacy: function (action) {
			if (this.privacyOk()) return true;
			this.pendingAction = action;
			this.privacyChecked = false;
			this.showPrivacy = true;
			return false;
		},
		agreePrivacy: function () {
			if (!this.privacyChecked) return;
			try { uni.setStorageSync('photo_privacy_v', PRIVACY_VERSION); } catch (e) {}
			this.showPrivacy = false;
			var act = this.pendingAction; this.pendingAction = '';
			if (act === 'analyze') this.startAnalyze(0);
			else if (act === 'order') this.createOrder();
		},
		onUpload: function () {
			var that = this;
			if (!(app.globalData.mid > 0)) {
				var frompage = encodeURIComponent(app._fullurl());
				app.goto('/pagesM/index/login?frompage=' + frompage, 'reLaunch');
				return;
			}
			app.chooseImage(function (urls) {
				if (!urls || !urls.length) return;
				that.uploaded = urls[0];
				that.preview = urls[0];
				that.failText = '';
				that.retryId = 0;
				that.startAnalyze(0);
			}, 1);
		},
		/* ---------- 分析 ---------- */
		startAnalyze: function (id) {
			var that = this;
			if (that.analyzing) return;
			if (!that.needPrivacy('analyze')) return;
			var param = {privacy_version: PRIVACY_VERSION};
			if (id) param.id = id; else if (that.uploaded) param.image = that.uploaded;
			else { uni.showToast({title: '请先上传一张正面自拍', icon: 'none'}); return; }
			that.analyzing = true;
			that.retryId = id || 0;
			that.failText = '';
			that.detail = null;
			var li = 0;
			that.loadingText = LOAD_TEXTS[0];
			that.loadingTimer = setInterval(function () {
				li = (li + 1) % LOAD_TEXTS.length;
				that.loadingText = LOAD_TEXTS[li];
			}, 2500);
			app.post('ApiPhotoAnalysis/analyze', param, function (res) {
				if (that.loadingTimer) { clearInterval(that.loadingTimer); that.loadingTimer = 0; }
				that.analyzing = false;
				var d = res.data || {};
				if (res.status == -1) { uni.showToast({title: '请先登录', icon: 'none'}); return; }
				if (res.status == 1 && d.status == 2) { that.renderDetail(d); return; }
				if (res.status == 1 && d.status == 1) { that.pollStatus(d.id); return; }
				// 失败/照片不合格：单句提示；4 需换照片不给重试
				if (d.status == 4) {
					that.uploaded = ''; that.preview = '';
					that.failText = (res.msg || '照片不符合要求') + '，请更换照片后重新上传';
					that.retryId = 0;
				} else {
					that.retryId = d.id || that.retryId;
					that.failText = res.msg || '分析失败，未产生任何费用，请点击重试';
				}
				if (app.globalData.mid > 0) that.loadRecords();
			});
		},
		pollStatus: function (id) {
			var that = this;
			if (!id) return;
			that.analyzing = true;
			var waited = 0;
			that.pollTimer = setInterval(function () {
				waited += 3;
				if (waited == 30) that.loadingText = '仍在分析中，稍后可在「分析记录」中查看结果';
				app.post('ApiPhotoAnalysis/status', {id: id}, function (res) {
					if (res.status != 1 || !res.data) return;
					var d = res.data;
					if (d.status == 2) {
						if (that.pollTimer) { clearInterval(that.pollTimer); that.pollTimer = 0; }
						that.analyzing = false;
						that.renderDetail(d);
					} else if (d.status == 3 || d.status == 4) {
						if (that.pollTimer) { clearInterval(that.pollTimer); that.pollTimer = 0; }
						that.analyzing = false;
						that.retryId = d.status == 3 ? d.id : 0;
						that.failText = d.fail_reason || '分析失败，请点击重试';
					}
				});
			}, 3000);
		},
		fetchStatus: function (id) {
			var that = this;
			app.post('ApiPhotoAnalysis/status', {id: id}, function (res) {
				if (res.status != 1 || !res.data) return;
				var d = res.data;
				if (d.status == 2) that.renderDetail(d);
				else if (d.status == 1) that.pollStatus(d.id);
				else if (d.status == 3) { that.retryId = d.id; that.failText = d.fail_reason || '分析失败，请点击重试'; }
			});
		},
		renderDetail: function (d) {
			this.detail = d;
			this.failText = '';
			this.analyzing = false;
		},
		openRecord: function (r) {
			if (r.status == 2 || r.status == 1) { this.fetchStatus(r.id); return; }
			if (r.status == 3) { this.startAnalyze(r.id); return; }
			uni.showToast({title: '该照片未通过校验，请换一张重新上传', icon: 'none'});
		},
		/* ---------- 记录 ---------- */
		loadRecords: function () {
			var that = this;
			app.post('ApiPhotoAnalysis/analyses', {page: 1}, function (res) {
				if (res.status == 1 && res.data) that.records = (res.data.list || []).slice(0, 5);
			});
		},
		/* ---------- 出图下单（复用 payorder → theme-order 静态轮询页） ---------- */
		orderUrl: function (batch, fromPay) {
			var u = app.globalData.pre_url + '/h5/photo/theme-order.html?batch=' + batch;
			if (fromPay) u += '&from=pay';
			return 'url::' + u;
		},
		createOrder: function () {
			var that = this;
			var d = that.detail;
			if (that.submitting || !d || d.status != 2) return;
			if (!that.needPrivacy('order')) return;
			that.submitting = true;
			app.post('ApiPhotoAnalysis/createOrder', {analysis_id: d.id, privacy_version: PRIVACY_VERSION}, function (res) {
				that.submitting = false;
				if (res.status == -1) { uni.showToast({title: '请先登录', icon: 'none'}); return; }
				if (res.status != 1 || !res.data || !res.data.theme_batch_id) {
					uni.showToast({title: res.msg || '下单失败，请重试', icon: 'none'});
					return;
				}
				d.batch_id = res.data.theme_batch_id;
				if (res.data.payorderid) {
					app.goto('/pagesM/pay/pay?id=' + res.data.payorderid + '&tourl=' + encodeURIComponent(that.orderUrl(res.data.theme_batch_id, true)));
				} else {
					app.goto(that.orderUrl(res.data.theme_batch_id));
				}
			});
		},
		/* ---------- 底部栏 ---------- */
		onBar: function () {
			if (this.barDisabled) return;
			var d = this.detail;
			if (d && d.status == 2 && d.batch_id) { app.goto(this.orderUrl(d.batch_id)); return; }
			if (d && d.status == 2) { this.createOrder(); return; }
			if (this.uploaded) { this.startAnalyze(0); return; }
			this.onUpload();
		}
	}
}
</script>

<style>
page{background:#faf8fd;}
.an-page{max-width:640px;margin:0 auto;padding-bottom:40rpx;box-sizing:border-box;}
.an-empty{padding:200rpx 40rpx;text-align:center;color:#8b8296;font-size:28rpx;line-height:2;}
/* hero */
.an-hero{position:relative;margin-bottom:-70rpx;}
.an-hero-swiper{width:100%;height:560rpx;background:linear-gradient(135deg,#ddd4f2,#f7dce5);}
.an-hero-img{width:100%;height:560rpx;}
.an-hero-ph{height:400rpx;}
.an-hero:after{content:"";position:absolute;left:0;right:0;bottom:0;height:200rpx;background:linear-gradient(transparent,rgba(37,25,58,.5));pointer-events:none;}
.an-hero-cap{position:absolute;left:30rpx;right:30rpx;bottom:100rpx;z-index:2;}
.an-hero-cap .t1{font-size:42rpx;font-weight:bold;color:#fff;text-shadow:0 2rpx 8rpx rgba(37,25,58,.4);}
.an-hero-cap .t2{font-size:24rpx;color:rgba(255,255,255,.92);margin-top:10rpx;}
/* 上传卡（磨砂叠压，对齐 h5/photo theme 范式） */
.an-up{position:relative;z-index:5;margin:0 28rpx 24rpx;background:#fff;border:1rpx solid rgba(255,255,255,.7);border-radius:24rpx;padding:30rpx 36rpx;text-align:center;box-shadow:0 10rpx 40rpx rgba(60,40,95,.14);}
.an-up-ico{width:88rpx;height:88rpx;border-radius:50%;background:rgba(139,123,199,.16);color:#7c67b4;font-size:44rpx;line-height:88rpx;margin:0 auto 14rpx;}
.an-up-ava{width:88rpx;height:88rpx;border-radius:50%;object-fit:cover;display:block;border:4rpx solid #e7defc;box-sizing:border-box;margin:0 auto 14rpx;}
.an-up .b{font-size:30rpx;color:#372b49;font-weight:bold;}
.an-up .s{font-size:22rpx;color:#9b91a8;margin-top:8rpx;}
/* 加载/失败 */
.an-card{background:#fff;border-radius:24rpx;padding:30rpx;margin:0 24rpx 24rpx;box-shadow:0 6rpx 30rpx rgba(93,69,135,.06);}
.an-loading{text-align:center;padding:50rpx 30rpx 60rpx;}
.an-spin{width:64rpx;height:64rpx;margin:0 auto 26rpx;border:6rpx solid #e9e2f5;border-top-color:#8b7bc7;border-radius:50%;animation:anrot .9s linear infinite;}
@keyframes anrot{to{transform:rotate(360deg)}}
.an-loading .lt{font-size:30rpx;color:#372b49;font-weight:bold;}
.an-loading .ls{font-size:25rpx;color:#8b8296;margin-top:12rpx;min-height:36rpx;}
.an-loading .ll{font-size:22rpx;color:#aaa1b4;margin-top:18rpx;}
.an-fail{text-align:center;padding:40rpx 30rpx;}
.an-fail .ft{font-size:27rpx;color:#a4586f;line-height:1.7;margin-bottom:26rpx;}
.an-fail .fb{border:none;border-radius:40rpx;color:#fff;font-size:28rpx;padding:0 52rpx;line-height:76rpx;background:#8b7bc7;}
/* 方案卡 */
.an-sect{font-size:32rpx;color:#372b49;font-weight:bold;margin:10rpx 30rpx 20rpx;}
.an-sum{background:linear-gradient(135deg,#efe8fb,#fbeef4);}
.an-sum .lead{font-size:32rpx;line-height:1.7;color:#3d2f55;font-weight:bold;}
.chips{display:flex;flex-wrap:wrap;margin-top:18rpx;}
.chip{background:rgba(139,123,199,.14);color:#6d5aa6;font-size:23rpx;border-radius:26rpx;padding:8rpx 22rpx;margin:0 12rpx 10rpx 0;}
.an-plan .ph{display:flex;align-items:center;margin-bottom:20rpx;}
.an-plan .pi{width:44rpx;height:44rpx;border-radius:14rpx;background:#f0eafa;color:#8b7bc7;font-size:25rpx;line-height:44rpx;text-align:center;margin-right:14rpx;}
.an-plan .pt{font-size:29rpx;color:#4a3d60;font-weight:bold;}
.an-plan .pl{font-size:27rpx;line-height:1.65;color:#5c5468;margin-bottom:14rpx;padding-left:30rpx;position:relative;}
.an-plan .pl:before{content:"";position:absolute;left:6rpx;top:18rpx;width:11rpx;height:11rpx;border-radius:50%;background:#c9bce6;}
.an-plan .pl.bad:before{background:#f0b8c4;}
.psub{font-size:25rpx;color:#8b7bc7;margin:20rpx 0 12rpx;font-weight:bold;}
.colors{display:flex;flex-wrap:wrap;margin-bottom:16rpx;}
.color{background:#f7f3fd;border-radius:24rpx;padding:10rpx 24rpx;font-size:25rpx;color:#6d5aa6;margin:0 14rpx 12rpx 0;}
/* 风格网格 */
.an-ct{font-size:30rpx;color:#372b49;font-weight:bold;margin-bottom:22rpx;}
.an-styles{display:flex;flex-wrap:wrap;margin:0 -8rpx;}
.an-style{width:50%;box-sizing:border-box;padding:0 8rpx 16rpx;position:relative;}
.an-style .tag{position:absolute;left:8rpx;top:0;z-index:2;background:linear-gradient(135deg,#8b7bc7,#b48bd8);color:#fff;font-size:20rpx;padding:6rpx 16rpx;border-radius:16rpx 0 16rpx 0;}
.as-img{width:100%;height:340rpx;border-radius:18rpx;background:#f5f2f8;display:block;}
.as-noimg{display:flex;align-items:center;justify-content:center;color:#aaa1b4;font-size:23rpx;}
.as-body{padding:12rpx 4rpx 0;}
.as-n{font-size:27rpx;color:#372b49;font-weight:bold;}
.as-d{font-size:22rpx;color:#9b91a8;margin-top:6rpx;line-height:1.5;height:60rpx;overflow:hidden;}
/* 说明 */
.an-desc{font-size:27rpx;line-height:1.8;color:#665e71;}
.an-steps{display:flex;margin-top:22rpx;}
.an-steps .st{flex:1;background:#f7f3fd;border-radius:18rpx;text-align:center;padding:20rpx 8rpx;margin-right:14rpx;}
.an-steps .st:last-child{margin-right:0;}
.an-steps .sb{color:#7c67b4;font-size:27rpx;font-weight:bold;}
.an-steps .ss{font-size:21rpx;color:#8b8296;margin-top:8rpx;}
.an-prices{margin-top:24rpx;}
.an-prices .pr{display:flex;justify-content:space-between;font-size:26rpx;color:#776d82;margin:16rpx 0;}
.an-prices .total{border-top:1rpx solid #f0ebf5;padding-top:20rpx;margin-top:20rpx;color:#372b49;font-weight:bold;}
.an-prices .tp{font-size:36rpx;}
/* 记录 */
.an-rec{display:flex;align-items:center;padding:20rpx 0;border-bottom:1rpx solid #f2edf7;}
.an-rec:last-child{border-bottom:none;}
.rc-img{width:84rpx;height:108rpx;border-radius:14rpx;background:#f3eef8;flex-shrink:0;margin-right:20rpx;}
.rc-t{flex:1;min-width:0;}
.rc-b{font-size:26rpx;color:#493e56;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.rc-s{font-size:22rpx;color:#9a90a6;margin-top:8rpx;}
.rc-st{flex-shrink:0;font-size:23rpx;margin:0 16rpx;}
.rc-btn{flex-shrink:0;background:#f2edfa;border-radius:26rpx;font-size:23rpx;padding:10rpx 24rpx;}
.an-foot{text-align:center;font-size:22rpx;color:#aaa1b4;padding:10rpx 0 30rpx;}
/* 底部栏 */
.an-bar{position:fixed;left:0;right:0;bottom:0;z-index:20;background:rgba(255,255,255,.98);border-top:1rpx solid #eee7f5;padding:18rpx 28rpx;box-sizing:border-box;display:flex;align-items:center;max-width:640px;margin:0 auto;}
.bar-info{flex:1;min-width:0;}
.bar-info .bi{font-size:22rpx;color:#8b8296;line-height:1.5;}
.bar-info .bp{font-size:36rpx;font-weight:bold;}
.bar-btn{border:none;border-radius:44rpx;background:#8b7bc7;color:#fff;font-size:28rpx;padding:0 36rpx;line-height:80rpx;flex-shrink:0;max-width:56%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.bar-btn.dis{background:#d9d3e3;}
/* 弹窗 */
.an-mask{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(20,12,32,.55);z-index:100;display:flex;align-items:center;justify-content:center;}
.an-dlg{width:86%;max-width:560rpx;background:#fff;border-radius:28rpx;padding:40rpx 36rpx;box-sizing:border-box;}
.dg-t{font-size:32rpx;color:#372b49;font-weight:bold;text-align:center;margin-bottom:24rpx;}
.dg-c{max-height:480rpx;font-size:25rpx;color:#665e71;line-height:1.75;}
.dg-c .dg-p{margin-top:18rpx;}
.dg-agree{display:flex;align-items:center;margin:26rpx 0;font-size:25rpx;color:#4a3d60;}
.ckbox{width:36rpx;height:36rpx;border:2rpx solid #cfc6de;border-radius:8rpx;margin-right:14rpx;text-align:center;line-height:36rpx;font-size:26rpx;color:#fff;flex-shrink:0;}
.ckbox.on{background:#8b7bc7;border-color:#8b7bc7;}
.dg-btns{display:flex;justify-content:space-between;}
.dg-refuse{flex:1;margin-right:18rpx;border:1rpx solid #d9d3e3;border-radius:44rpx;text-align:center;line-height:78rpx;font-size:28rpx;color:#8b8296;}
.dg-ok{flex:1;border-radius:44rpx;text-align:center;line-height:78rpx;font-size:28rpx;color:#fff;background:#8b7bc7;}
.dg-ok.na{background:#d9d3e3;}
</style>
