<template>
	<view class="body">
		<block v-if="isload">
			<view class="header" :style="{background:'linear-gradient(180deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0) 100%)'}"></view>
			<view class="container">
				<form @submit="formSubmit">
					<view class="box">
						<view class="form-title">
							<view class="strip" :style="{background:t('color1')}"></view>
							<view class="title">资质认证</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人姓名</view>
							<view class="form-value">
								<input type="text" name="name" v-model="form.name" placeholder="请输入联系人姓名" placeholder-class="placeholder">
							</view>
						</view>

						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人手机号</view>
							<view class="form-value">
								<input type="text" name="mobile" v-model="form.mobile" placeholder="请输入联系人手机号" placeholder-class="placeholder">
							</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人身份证号</view>
							<view class="form-value">
								<input type="text" name="id_card_number" v-model="form.id_card_number" placeholder="请输入18位身份证号" placeholder-class="placeholder">
							</view>
						</view>
						
						<!-- <view class="form-item">
							<view class="form-label"><text class="required">*</text>证书类型</view>
							<view class="form-value">
								<picker :range="cert_type_list" range-key="label" @change="itemChange" data-field="cert_type">
									<view class="form-select">
										<view class="select-txt">{{cert_type_list[cert_type_key] ? cert_type_list[cert_type_key].label : "请选择"}}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
								</picker>
							</view>
						</view> -->
					
						<!-- 营业执照（2389专用） -->
						<block v-if="form.cert_type =='CERTIFICATE_TYPE_2389'">
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>营业执照</view>
								<view class="form-value form-upload">
									<view class="imgbox">
										<view class="layui-imgbox" v-if="form.license_pic">
											<view class="layui-imgbox-close" @tap="removeimg" data-field="license_pic">
												<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
											</view>
											<view class="layui-imgbox-img">
												<image :src="form.license_pic" @tap="previewImage" :data-url="form.license_pic" mode="widthFix"></image>
											</view>
										</view>
										<view class="imgitem-pics" v-else>
											<view class="uploadbtn1" @tap="uploadimg" data-field="license_pic" :style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}"></view>
										</view>
									</view>
								</view>
							</view>
						</block>
					
						<!-- 其他证书类型 -->
						<block v-if="form.cert_type && form.cert_type !='CERTIFICATE_TYPE_2389'">
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>登记证书</view>
								<view class="form-value form-upload">
									<view class="imgbox">
										<view class="layui-imgbox" v-if="form.org_reg_cert_pic">
											<view class="layui-imgbox-close" @tap="removeimg" data-field="org_reg_cert_pic">
												<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
											</view>
											<view class="layui-imgbox-img">
												<image :src="form.org_reg_cert_pic" @tap="previewImage" mode="widthFix"></image>
											</view>
										</view>
										<view class="imgitem-pics" v-else>
											<view class="uploadbtn1" @tap="uploadimg" data-field="org_reg_cert_pic" :style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}"></view>
										</view>
									</view>
								</view>
							</view>
					
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>单位证明函</view>
								<view class="form-value form-upload">
									<view class="imgbox">
										<view class="layui-imgbox" v-if="form.org_letter_pic">
											<view class="layui-imgbox-close" @tap="removeimg" data-field="org_letter_pic">
												<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
											</view>
											<view class="layui-imgbox-img">
												<image :src="form.org_letter_pic" @tap="previewImage" mode="widthFix"></image>
											</view>
										</view>
										<view class="imgitem-pics" v-else>
											<view class="uploadbtn1" @tap="uploadimg" data-field="org_letter_pic" :style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}"></view>
										</view>
									</view>
								</view>
							</view>
						</block>
					
						<!-- 法人身份证 -->
						<block >
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>法人身份证人像面</view>
								<view class="form-value form-upload">
									<view class="imgbox">
										<view class="layui-imgbox" v-if="form.legal_cert_front_pic">
											<view class="layui-imgbox-close" @tap="removeimg" data-field="legal_cert_front_pic">
												<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
											</view>
											<view class="layui-imgbox-img">
												<image :src="form.legal_cert_front_pic" @tap="previewImage" mode="widthFix"></image>
											</view>
										</view>
										<view class="imgitem-pics" v-else>
											<view class="uploadbtn1" @tap="uploadimg" data-field="legal_cert_front_pic" :style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}"></view>
										</view>
									</view>
								</view>
							</view>
					
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>法人身份证国徽面</view>
								<view class="form-value form-upload">
									<view class="imgbox">
										<view class="layui-imgbox" v-if="form.legal_cert_back_pic">
											<view class="layui-imgbox-close" @tap="removeimg" data-field="legal_cert_back_pic">
												<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
											</view>
											<view class="layui-imgbox-img">
												<image :src="form.legal_cert_back_pic" @tap="previewImage" mode="widthFix"></image>
											</view>
										</view>
										<view class="imgitem-pics" v-else>
											<view class="uploadbtn1" @tap="uploadimg" data-field="legal_cert_back_pic" :style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}"></view>
										</view>
									</view>
								</view>
							</view>
						</block>
					</view>
					<view class="form-opt">
						<button class="btn" :style="{background:t('color1')}" @tap="submit">确认提交</button>
					</view>
				</form>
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
				opt: {},
				loading: false,
				isload: false,
				pre_url: app.globalData.pre_url,
				form: {
					
				},
				brank_list: [],
				brank_text: '',
				id:0//进件ID
			}
		},
		onLoad: function (opt) {
			var that = this;
			that.opt = app.getopts(opt);
			if(that.opt.id){
				this.id = this.opt.id;
			}
			that.getdata();
	
		},
		methods: {
			getdata: function () {
				var that = this;
				that.loading = true;
				app.get('ApiBusinessHuifuJinjian/realNameAuth', { id: that.id,type:'wx' }, function (res) {
					that.loading = false;
					if (res.status == 1) {
						that.form = res.data.info || {};
					}
					that.isload = true;
					console.log(that.form,'form');
				});
			},
			brankChange(e) {
				let arr = e.detail.value
				this.brank_text = arr.map(i => i.text).join(' ')
				this.form.branch_code = arr[2].value
			},
			uploadimg(e) {
				var that = this;
				var field = e.currentTarget.dataset.field;
				app.chooseImage(function (urls) {
					that.form[field] = urls[0];
					that.uploadHuifuImg(field);
				})
			},

			uploadHuifuImg(field){
				var that = this;
				app.post("ApiBusinessHuifuJinjian/uploatPicture", {
					pic_url: that.form[field],
					type: field
				}, (res)=>{
					if(res.status==1) that.form[field+'_code'] = res.data[field+'_code'];
				});
			},
			removeimg:function(e){
				var that = this;
				var field= e.currentTarget.dataset.field;
				that.form[field] = '';
				that.txt = Math.random();
			},
			previewImage(e) {
				let url = e.currentTarget.dataset.url;
				uni.previewImage({ urls: [url] });
			},
			submit: function () {
				var that = this;
				let f = that.form;
				if (!f.name) return app.error('请输入联系人姓名');
				if (!f.mobile) return app.error('请输入联系人手机号');
				if (!f.id_card_number) return app.error('请输入联系人身份证号');
				if (!f.contact_type) return app.error('请选择联系人类型');
				if(f.cert_type == 'CERTIFICATE_TYPE_2389'){
					if(!f.license_pic) return app.error('请上传营业执照');
				}else{
					if(!f.org_reg_cert_pic) return app.error('请上传登记证书');
					if(!f.org_letter_pic) return app.error('请上传单位证明函');
				}
				if(!f.legal_cert_front_pic) return app.error('请上传法人身份证人像面');
				if(!f.legal_cert_back_pic) return app.error('请上传法人身份证国徽面');
				that.form.type = 'wx';
				app.showLoading('提交中');
				app.post('ApiBusinessHuifuJinjian/realNameAuth', {form:that.form,type:'wx'}, function (data) {
					app.showLoading(false);
					if (data.status == 1) {
						app.success('提交成功');
						setTimeout(() => { uni.navigateBack() }, 1500);
					} else {
						app.error(data.msg);
					}
				});
			},
		}
	}
</script>

<style>
	page{position:relative;width:100%;height:100%}
	.flex-sb{display:flex;justify-content:space-between;align-items:center}
	.header{height:200rpx;position:absolute;top:0;width:100%;padding-top:70rpx;text-align:center;font-weight:bold;font-size:32rpx}
	.container{position:absolute;width:100%;top:100rpx;border-radius:16rpx;padding-bottom:100rpx}
	.box{background:#FFFFFF;border-radius:24rpx;padding:20rpx;width:92%;margin:0 4% 20rpx 4%}
	.form-item{margin-bottom:30rpx}
	.form-title{display:flex;font-size:32rpx;font-weight:bold;width:100%; border-bottom: 1px #f5f5f5 solid; height:88rpx; line-height:88rpx; overflow: hidden;}
	.form-title .strip{margin: 24rpx 10rpx;padding: 5rpx;}
	.form-label{height:70rpx;line-height:70rpx;margin-bottom:10rpx}
	.form-value{flex:1}
	.uploadbtn1{width:150rpx;height:150rpx}
	.imgbox{display:flex;align-items:center;flex-wrap:wrap}
	.imgbox .imgitem-pics{width:150rpx;height:150rpx;margin:8rpx;background:#F0F0F0;overflow: hidden;}
	.form-value .form-select,.form-value input{font-size:24rpx;border-radius:8rpx;height:70rpx;line-height:70rpx;border:1rpx solid #f0f0f0;padding:0 10rpx;flex:1}
	.form-label .required{color:#ff2400}
	.form-opt{position:fixed;bottom:0;width:92%;left:4%;height:120rpx;display:flex;align-items:center}
	.btn{text-align:center;border-radius:50rpx;color:#fff;flex:1;height:84rpx;line-height:84rpx}
	.form-select{display:flex;align-items:center;justify-content:space-between}
	.select-txt{white-space:nowrap;text-overflow:ellipsis;overflow:hidden;max-width:550rpx}
	.down{width:24rpx;height:24rpx}
	.layui-imgbox{margin-right:16rpx;margin-bottom:10rpx;position: relative;}
	.layui-imgbox-img{width:150rpx;height:150rpx;border:1rpx solid #d3d3d3;background:#f6f6f6}
	.layui-imgbox-img>image{max-width:100%;}
</style>