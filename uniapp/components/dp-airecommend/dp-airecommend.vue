<template>
<view class="dp-airecommend" :style="{
	background:params.background,
	margin:(params.margin_y*2.2)+'rpx '+(params.margin_x*2.2)+'rpx 0',
	padding:(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx'
}">
	<view class="airec-item" v-for="item in dataList" :key="item.id" :style="{borderRadius:(params.probgradius?params.probgradius*2.2:26)+'rpx'}" @click="goto" :data-url="item.hrefurl">
		<view class="airec-pic">
			<video v-if="item.videosrc && item.media_type=='video' && params.autoplay!='0'" :src="item.videosrc" class="item-video" muted loop autoplay webkit-playsinline playsinline :controls="false" :show-play-btn="false" :show-center-play-btn="false" :enable-progress-gesture="false" object-fit="cover"></video>
			<image v-else :src="item.pic" mode="aspectFill" class="item-image"></image>
			<view class="airec-badge" v-if="item.media_type=='video' && params.showvideo!='0'">视频</view>
			<!--抖音式右侧竖向悬浮互动栏：头像+关注/点赞/评论/收藏/分享/音乐（点击均阻断卡片跳转冒泡）-->
			<view class="airec-bar" v-if="params.showbar!='0'">
				<view class="bar-item">
					<view class="bar-avatar-wrap">
						<image class="bar-avatar" :src="item.avatar || icons.defavatar" mode="aspectFill" @click.stop="openProfile(item)"></image>
						<view class="bar-follow" v-if="!item._followed" @click.stop="doFollow(item)">+</view>
					</view>
				</view>
				<view class="bar-item" @click.stop="doLike(item)">
					<image class="bar-icon" :src="item._liked ? icons.likeOn : icons.like"></image>
					<text class="bar-num">{{fmtCount(item._likes)}}</text>
				</view>
				<view class="bar-item" @click.stop="doComment(item)">
					<image class="bar-icon" :src="icons.comment"></image>
					<text class="bar-num">{{fmtCount(item._cmts)}}</text>
				</view>
				<view class="bar-item" @click.stop="doFav(item)">
					<image class="bar-icon" :src="item._faved ? icons.favOn : icons.fav"></image>
					<text class="bar-num">{{fmtCount(item._favs)}}</text>
				</view>
				<view class="bar-item" @click.stop="doShare(item)">
					<image class="bar-icon" :src="icons.share"></image>
					<text class="bar-num">分享</text>
				</view>
				<view class="bar-item" @click.stop="doMusic(item)">
					<image class="bar-icon bar-music" :src="icons.music"></image>
					<text class="bar-num">音乐</text>
				</view>
			</view>
		</view>
		<view class="airec-info" v-if="params.showname!='0' || params.showhot!='0' || params.showprice!='0' || params.showbtn!='0'">
			<view class="airec-name" v-if="params.showname!='0'">{{item.name}}</view>
			<view class="airec-hot" v-if="params.showhot!='0'">{{item.use_count || 0}}人制作过</view>
			<view class="airec-bottom">
				<view class="airec-price" v-if="params.showprice!='0'">{{item.pricetxt}}</view>
				<view class="airec-btn" v-if="params.showbtn!='0'">{{params.btntxt || '制作同款'}}</view>
			</view>
		</view>
	</view>
	<view class="airec-empty" v-if="!dataList || dataList.length==0">暂无推荐内容</view>
</view>
</template>
<script>
	// AI推荐组件（temp=airecommend）：仿推荐流沉浸式单列卡片流，数据由后端 AirecommendComponent
	// 按用户画像（photo_order 历史创作分类偏好+热度）个性化排序输出，无画像回落热门排序
	// 点击卡片经全局 goto → url:: 外链协议打开 H5 模板详情页（/h5/photo/template.html?id=）制作同款
	// 右侧竖向互动栏（params.showbar 开关）：头像/关注/点赞/评论/收藏/分享/音乐，白图标+白字标签
	//   点赞/收藏本地选中态（高亮+计数±1）；评论/分享/关注/用户主页为占位交互（后端接口本期待开发）
	//   头像为内容出品方头像（后端降级输出品牌 logo），profileurl 有值则跳用户详情页，否则占位提示
	//   音乐播放规则桩：视频自带音频播原声；图片/无声视频随机播系统背景音乐（音乐库本期待开发 TODO）
	//   点赞/评论/收藏基线为基于模板 id 的确定性伪随机展示值（无后端计数表），接后端后由接口输出替换
	// 视频：模板无示例视频源时（videosrc 为空）降级为封面+角标；配置示例视频且 autoplay 开启时
	// 卡片内静音循环自动播放（muted/loop/playsinline，仿推荐流沉浸式体验）
	const app = getApp();
	// 互动栏内联 SVG 图标（URL 编码 data URI，白描边风格贴近抖音；选中态红/黄实心）
	var SVG_WRAP = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' ";
	var PATH_LIKE = "M12 20.3C7.4 16.6 3.8 13.3 3.8 9.4A4.2 4.2 0 0 1 12 7.1a4.2 4.2 0 0 1 8.2 2.3c0 3.9-3.6 7.2-8.2 10.9Z";
	var PATH_FAV = "M12 3.6l2.6 5.2 5.8.9-4.2 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L3.6 9.7l5.8-.9L12 3.6Z";
	export default {
		props: {
			params:{},
			data:{}
		},
		data() {
			return {
				dataList: this.initList(this.data),
				icons: {
					defavatar: SVG_WRAP + "%3E%3Ccircle cx='12' cy='8.2' r='4' fill='%23CCCCCC'/%3E%3Cpath d='M4 20.5c0-4.2 3.6-6.6 8-6.6s8 2.4 8 6.6Z' fill='%23CCCCCC'/%3E%3C/svg%3E",
					like: SVG_WRAP + "fill='none' stroke='%23FFFFFF' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='" + PATH_LIKE + "'/%3E%3C/svg%3E",
					likeOn: SVG_WRAP + "%3E%3Cpath d='" + PATH_LIKE + "' fill='%23FE2C55'/%3E%3C/svg%3E",
					comment: SVG_WRAP + "fill='none' stroke='%23FFFFFF' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M21 11.3a8.3 8.3 0 0 1-12.2 7.4L3.5 20.5l1.8-5.3A8.3 8.3 0 1 1 21 11.3Z'/%3E%3C/svg%3E",
					fav: SVG_WRAP + "fill='none' stroke='%23FFFFFF' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='" + PATH_FAV + "'/%3E%3C/svg%3E",
					favOn: SVG_WRAP + "%3E%3Cpath d='" + PATH_FAV + "' fill='%23FEBA0C'/%3E%3C/svg%3E",
					share: SVG_WRAP + "fill='none' stroke='%23FFFFFF' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M21.5 2.5L11 13M21.5 2.5l-6.8 19.4-3.7-8.4-8.5-3.7L21.5 2.5Z'/%3E%3C/svg%3E",
					music: SVG_WRAP + "fill='none' stroke='%23FFFFFF' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M9 18V5.5L21 3v12.5'/%3E%3Ccircle cx='6' cy='18' r='3'/%3E%3Ccircle cx='18' cy='15.5' r='3'/%3E%3C/svg%3E"
				}
			}
		},
		watch: {
			data(newData) {
				this.dataList = this.initList(newData);
			}
		},
		methods: {
			// 附加互动栏本地态：点赞/收藏/关注 + 确定性伪随机计数基线（同 id 恒定，接后端后替换）
			initList(list) {
				var arr = list || [];
				for (var i = 0; i < arr.length; i++) {
					var it = arr[i];
					if (it._likes === undefined) {
						it._liked = false;
						it._faved = false;
						it._followed = false;
						it._likes = this.seededCount(it.id, 'like');
						it._favs = this.seededCount(it.id, 'fav');
						it._cmts = this.seededCount(it.id, 'cmt');
					}
				}
				return arr;
			},
			// 基于 id 的确定性伪随机（100~999），同模板每次刷新一致，避免假数据跳变
			seededCount(id, salt) {
				var s = String(id) + ':' + salt, h = 0;
				for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) % 100000;
				return 100 + h % 900;
			},
			fmtCount(n) {
				n = n || 0;
				if (n >= 10000) return (Math.round(n / 1000) / 10) + 'w';
				return n;
			},
			doLike(item) {
				item._liked = !item._liked;
				item._likes += item._liked ? 1 : -1;
			},
			doFav(item) {
				item._faved = !item._faved;
				item._favs += item._faved ? 1 : -1;
			},
			doFollow(item) {
				item._followed = true;
				uni.showToast({title: '关注成功（演示占位，关注接口待开发）', icon: 'none'});
			},
			doComment(item) {
				uni.showToast({title: '评论功能开发中', icon: 'none'});
			},
			doShare(item) {
				uni.showToast({title: '分享功能开发中', icon: 'none'});
			},
			openProfile(item) {
				if (item.profileurl) {
					this.goto({currentTarget: {dataset: {url: item.profileurl}}});
				} else {
					uni.showToast({title: '用户主页暂未开放（占位）', icon: 'none'});
				}
			},
			doMusic(item) {
				// 音乐播放规则（桩位，本期待开发 TODO）：
				// 1) 视频模板自带音频（item.videosrc 有值且含音轨）→ 播放视频原声（需将卡片静音播放切换为有声/独立 audio 控制器）
				// 2) 图片或无声视频 → 从系统背景音乐库随机配乐（后台音乐库管理+随机配乐接口本期待开发）
				// 3) 音乐图标点击切换播放/暂停，播放中唱片持续旋转
				uni.showToast({title: '背景音乐库待开发，敬请期待', icon: 'none'});
			}
		}
	}
</script>
<style>
.dp-airecommend{width:100%;}
.dp-airecommend .airec-item{background:#FFFFFF;overflow:hidden;margin-bottom:16rpx;box-shadow:0 3rpx 12rpx rgba(0,0,0,0.06);}
.dp-airecommend .airec-pic{position:relative;width:100%;}
.dp-airecommend .item-image{display:block;width:100%;height:480rpx;}
.dp-airecommend .item-video{display:block;width:100%;height:480rpx;}
.dp-airecommend .airec-badge{position:absolute;top:12rpx;right:12rpx;background:rgba(0,0,0,0.55);color:#FFFFFF;font-size:20rpx;line-height:34rpx;padding:0 14rpx;border-radius:18rpx;}
.dp-airecommend .airec-info{padding:14rpx 20rpx 20rpx;}
.dp-airecommend .airec-name{font-size:28rpx;color:#333333;font-weight:600;line-height:40rpx;height:40rpx;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.dp-airecommend .airec-hot{font-size:22rpx;color:#999999;line-height:32rpx;margin-top:4rpx;}
.dp-airecommend .airec-bottom{display:flex;flex-direction:row;align-items:center;margin-top:10rpx;}
.dp-airecommend .airec-price{flex:1;font-size:30rpx;color:#8B7BC7;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.dp-airecommend .airec-btn{flex:0 0 auto;background:linear-gradient(90deg,#8B7BC7,#A78FD6);color:#FFFFFF;font-size:24rpx;line-height:52rpx;padding:0 28rpx;border-radius:26rpx;}
.dp-airecommend .airec-empty{width:100%;text-align:center;color:#999999;font-size:26rpx;line-height:120rpx;}
/* 抖音式右侧竖向互动栏（封面区内右下，白图标+白字标签，阻断卡片跳转冒泡） */
.dp-airecommend .airec-bar{position:absolute;right:16rpx;bottom:16rpx;display:flex;flex-direction:column;align-items:center;z-index:5;}
.dp-airecommend .airec-bar .bar-item{display:flex;flex-direction:column;align-items:center;margin-top:26rpx;}
.dp-airecommend .airec-bar .bar-item:first-child{margin-top:0;}
.dp-airecommend .bar-avatar-wrap{position:relative;width:76rpx;height:96rpx;}
.dp-airecommend .bar-avatar{width:76rpx;height:76rpx;border-radius:50%;border:2rpx solid #FFFFFF;box-sizing:border-box;background:#EEEEEE;}
.dp-airecommend .bar-follow{position:absolute;left:50%;top:64rpx;margin-left:-18rpx;width:36rpx;height:36rpx;line-height:32rpx;border-radius:50%;background:#FFFFFF;color:#333333;font-size:28rpx;font-weight:600;text-align:center;}
.dp-airecommend .bar-icon{width:64rpx;height:64rpx;}
.dp-airecommend .bar-music{animation:airec-spin 4s linear infinite;}
.dp-airecommend .bar-num{color:#FFFFFF;font-size:22rpx;line-height:30rpx;margin-top:4rpx;text-shadow:0 1rpx 4rpx rgba(0,0,0,0.5);max-width:110rpx;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
@keyframes airec-spin{0%{transform:rotate(0deg);}100%{transform:rotate(360deg);}}
</style>
