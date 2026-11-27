<template>
	<view>
		<block v-if="isload">
			<form @submit="subform">
				<view class="form-box">
					<view class="form-item">
						<view class="f1"> 起始编号<text style="color:red"> *</text> </view>
						<view class="f2">
							<input type="text" name="number" v-model="startNumber" placeholder="请填写起始机器编号" placeholder-style="color:#bbb" @input="onInputChange" />
						</view>
					</view>
					<view class="form-item">
						<view class="f1"> 添加数量<text style="color:red"> *</text> </view>
						<view class="f2">
							<input type="number" name="sum" v-model="count" placeholder="请填写添加数量" placeholder-style="color:#bbb" @input="onInputChange" />
						</view>
					</view>
				</view>

				<!-- 预览区域 -->
				<view class="preview-box" v-if="showPreview">
					<view class="preview-header">
						<text class="preview-title"> 预览生成的编号</text>
						<text class="preview-count">共 {{ previewList.length }} 个</text>
					</view>
					<scroll-view class="preview-scroll" scroll-y>
						<view class="preview-list">
							<view class="preview-item" v-for="(item, index) in previewList" :key="index">
								<text class="preview-number">{{ item }}</text>
							</view>
						</view>
					</scroll-view>
					<view class="preview-tip" v-if="previewList.length > maxPreview">
						<text>预览数量过多，仅显示前 {{maxPreview}} 个</text>
					</view>
				</view>

				<!-- 空状态提示 -->
				<view class="preview-empty" v-else>
					<text class="empty-text">填写起始编号和数量后，将在此处预览</text>
				</view>

				<button class="savebtn" :style="'background:linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'" form-type="submit"> 提交 </button>
				<view style="height:50rpx"></view>
			</form>
		</block>
		<loading v-if="loading"></loading>
		<popmsg ref="popmsg"></popmsg>
		<wxxieyi></wxxieyi>
	</view>
</template>

<script>
	var app = getApp();

	export default {
		data() {
			return {
				isload: false,
				loading: false,
				pre_url:app.globalData.pre_url,
				previewList: [],
				startNumber: '',
				maxPreview:500,
				count: '',
				submitting: false,  // 提交中状态，用于防重复点击
			};
		},

		computed: {
			showPreview() {
				return this.previewList.length > 0;
			}
		},

		onLoad: function(opt) {
			this.opt = app.getopts(opt);
			this.loaded();
		},

		methods: {
			onInputChange: function() {
				this.updatePreview();
			},

			updatePreview: function() {
				const start = this.startNumber.trim();
				const count = parseInt(this.count);

				// 清空之前的预览
				this.previewList = [];

				if (!start || !count || count <= 0) {
					return;
				}

				// 校验起始编号是否包含数字
				if (!/\d/.test(start)) {
					app.error('起始编号必须包含数字');
					return;
				}
				var maxPreview = this.maxPreview;
				const actualCount = Math.min(count, this.maxPreview);
				this.previewList = this.machineNumbers(start, actualCount);

				if (count > maxPreview) {
					app.error(`预览数量过多，仅显示前 ${maxPreview} 个`);
				}
			},
			machineNumbers: function(start, count) {
			    const result = [];
			    // 匹配末尾的数字串
			    const match = start.match(/(\d+)$/);
			    if (!match) {
			        // 如果没有数字，返回空数组（但之前已经校验了必须有数字，所以不会到这里）
			        return result;
			    }
			    const prefix = start.slice(0, start.length - match[1].length);
			    const numStr = match[1];
			    const numLen = numStr.length;
			    const baseNum = parseInt(numStr);
			
			    for (let i = 0; i < count; i++) {
			        const newNum = String(baseNum + i).padStart(numLen, '0');
			        result.push(prefix + newNum);
			    }
			    return result;
			},
			subform: function(e) {
				var that = this;
				if (that.submitting) {
					return;
				}
						
				var number = that.startNumber.trim();
				var sum = that.count.trim();

				if (!number) {
					return app.error('请输入起始机器编号');
				}
				if (!/\d/.test(number)) {
					return app.error('起始编号必须包含数字');
				}
				if (!sum) {
					return app.error('请输入添加数量');
				}
				var  sumNum = parseInt(sum);
				if (isNaN(sumNum) || sumNum <= 0) {
					return app.error('请输入有效的正整数数量');
				}
				if (sumNum > 9999) {
					return app.error('单次添加数量不能超过9999个');
				}
				that.submitting = true;
				that.loading = true;
				app.post('ApiYuyue/addmachine', {number:number,num:sumNum}, function (res) {
					that.loading = false;
					that.submitting = false;
					if (res.status == 0) {
						app.error(res.msg);
					} else {
						app.success(res.msg);
						setTimeout(function () {
						  app.goto('/yuyue/yuyue/machine');
						}, 500);
					}
				});
			},
		}
	};
</script>

<style>
	.picker-class{width:300rpx}
	.picker-class .uni-input{text-align:right}
	.form-box{padding:2rpx 24rpx 0 24rpx;background:#fff;margin:24rpx;border-radius:16rpx;box-shadow:0 2rpx 12rpx rgba(0,0,0,0.04)}
	.form-item{line-height:100rpx;display:flex;justify-content:space-between;border-bottom:1px solid #f0f0f0}
	.form-item .f1{color:#222;width:180rpx;flex-shrink:0;font-size:28rpx;font-weight:500}
	.form-item .f2{display:flex;align-items:center;flex:1}
	.form-box .form-item:last-child{border:none}
	.form-item input{width:100%;border:none;color:#111;font-size:28rpx;text-align:right;height:60rpx;line-height:60rpx;padding:0;box-sizing:border-box;vertical-align:middle}
	.form-item input::placeholder{color:#bbb}
	.preview-box{margin:0 24rpx 24rpx 24rpx;background:#fff;border-radius:16rpx;padding:24rpx 28rpx 20rpx 28rpx;box-shadow:0 2rpx 12rpx rgba(0,0,0,0.04);overflow:hidden;animation:fadeIn 0.3s ease}
	@keyframes fadeIn{from{opacity:0;transform:translateY(12rpx)}
	to{opacity:1;transform:translateY(0)}
	}.preview-header{display:flex;justify-content:space-between;align-items:center;padding-bottom:16rpx;border-bottom:1px solid #f5f5f5;margin-bottom:16rpx}
	.preview-title{font-size:28rpx;font-weight:600;color:#333}
	.preview-count{font-size:24rpx;color:#999;background:#f5f5f5;padding:4rpx 18rpx;border-radius:20rpx}
	.preview-scroll{max-height:420rpx;width:100%}
	.preview-list{display:flex;flex-wrap:wrap;gap:12rpx;padding:4rpx 0 8rpx 0}
	.preview-item{display:flex;align-items:center;border-radius:8rpx;padding:6rpx 16rpx 6rpx 10rpx;border:1px solid #999;transition:all 0.2s}
	.preview-item:active{transform:scale(0.96);background:#eef1f8}
	.preview-index{font-size:20rpx;color:#bbb;margin-right:6rpx;min-width:28rpx;text-align:center;font-weight:400}
	.preview-number{font-size:26rpx;letter-spacing:0.5rpx}
	.preview-tip{margin-top:16rpx;padding-top:14rpx;border-top:1px solid #f5f5f5;text-align:center;font-size:24rpx;color:#e6a23c}
	.preview-empty{margin:0 24rpx 24rpx 24rpx;background:#ffffff;border-radius:16rpx;padding:48rpx 28rpx;display:flex;flex-direction:column;align-items:center;justify-content:center;border:2rpx dashed #e8ecf1;min-height:160rpx}
	.empty-icon{font-size:56rpx;margin-bottom:16rpx;opacity:0.6}
	.empty-text{font-size:26rpx;color:#999;letter-spacing:2rpx}
	.savebtn{width:90%;height:96rpx;line-height:96rpx;text-align:center;border-radius:48rpx;color:#fff;font-weight:600;font-size:32rpx;margin:0 5%;margin-top:16rpx;border:none;box-shadow:0 6rpx 24rpx rgba(0,0,0,0.10);transition:all 0.3s}
	.savebtn:active{transform:scale(0.97);box-shadow:0 3rpx 12rpx rgba(0,0,0,0.08)}
	.form-box .flex-col{padding-bottom:20rpx}
	.form-item textarea{width:100%;min-height:200rpx;padding:20rpx 0;border:none}
	.form-item .upload_pic{margin:50rpx 0;background:#F3F3F3;width:90rpx;height:90rpx;text-align:center}
	.form-item .upload_pic image{width:32rpx;height:32rpx}
	.layui-imgbox{margin-right:16rpx;margin-bottom:10rpx;font-size:24rpx;position:relative}
	.layui-imgbox-img{display:block;width:200rpx;height:200rpx;padding:2px;border:#d3d3d3 1px solid;background-color:#f6f6f6;overflow:hidden}
	.layui-imgbox-img>image{max-width:100%}
	.layui-imgbox-repeat{position:absolute;display:block;width:32rpx;height:32rpx;line-height:28rpx;right:2px;bottom:2px;color:#999;font-size:30rpx;background:#fff}
	.uploadbtn{position:relative;height:200rpx;width:200rpx}
</style>