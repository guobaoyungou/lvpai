<template>
	<view class="body">
		<block v-if="isload">
			<view class="header" :style="{background:'linear-gradient(180deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0) 100%)'}"></view>
			<view class="container">

				<!-- ===================== 支付宝实名认证 ===================== -->
				<view class="box" v-if="type=='ali'">
					<view class="form-title">
						<view class="strip" :style="{background:t('color1')}"></view>
						<view class="title">支付宝实名认证</view>
					</view>

					<!-- 主体类型 -->
					<!-- <view class="form-item">
						<view class="form-label"><text class="required">*</text>主体类型</view>
						<view class="form-value">
							<picker :range="business_type_list" range-key="name" v-model="form.business_type" @change="itemChange" data-field="business_type">
								<view class="form-select">
									<text>{{business_type_list[business_type_key] ? business_type_list[business_type_key].name : '请选择主体类型'}}</text>
									<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
								</view>
							</picker>
						</view>
					</view> -->

					<!-- 联系人姓名 -->
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>联系人姓名</view>
						<view class="form-value">
							<input type="text" v-model="form.name" placeholder="请填写联系人姓名" />
						</view>
					</view>

					<!-- 联系人手机号 -->
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>联系人手机号</view>
						<view class="form-value">
							<input type="text" v-model="form.mobile" placeholder="请填写联系人手机号" />
						</view>
					</view>

					<!-- 联系人身份证号码 -->
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>联系人身份证号码</view>
						<view class="form-value">
							<input type="text" v-model="form.id_card_number" placeholder="请填写联系人身份证号码" />
						</view>
					</view>

					<!-- ===================== 主体类型 1/2/3/4/5/7 显示 ===================== -->
					 <!-- <block v-if="inArray(form.business_type,['1','2','3','4','5','7'])"> -->

						<!-- 登记证书类型 -->
					<!-- 	<view class="form-item">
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

						<!-- 证书编号 -->
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>证书编号</view>
							<view class="form-value">
								<input type="text" v-model="form.license_code" placeholder="请填写证书编号" />
							</view>
						</view>


						<!-- 营业执照（2389专用） -->
						<block v-if="form.cert_type =='CERTIFICATE_TYPE_2389'">
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>证照图片</view>
								<view class="form-value form-upload">
									<view class="imgbox">
										<view class="layui-imgbox" v-if="form.cert_copy">
											<view class="layui-imgbox-close" @tap="removeimg" data-field="cert_copy">
												<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
											</view>
											<view class="layui-imgbox-img">
												<image :src="form.cert_copy" @tap="previewImage" :data-url="form.cert_copy" mode="widthFix"></image>
											</view>
										</view>
										<view class="imgitem-pics" v-else>
											<view class="uploadbtn1" @tap="uploadimg" data-field="cert_copy" :style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}"></view>
										</view>
									</view>
								</view>
							</view>
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>证照商户名称</view>
								<view class="form-value">
									<input type="text" v-model="form.cert_merchant_name" placeholder="请填写证照商户名称" />
								</view>
							</view>
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>证照法人姓名</view>
								<view class="form-value">
									<input type="text" v-model="form.cert_legal_person" placeholder="请填写证照法人姓名" />
								</view>
							</view>
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>证照注册地址</view>
								<view class="form-value">
									<input type="text" v-model="form.cert_company_address" placeholder="请填写证照注册地址" />
								</view>
							</view>
						</block>
						
						
						<!-- 其他证书类型 -->
					<!-- 	<block v-if="form.cert_type && form.cert_type !='CERTIFICATE_TYPE_2389'">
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
						</block> -->
						
						<!-- 法人身份证 -->
						<!-- <block v-if="form.cert_type">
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
						</block>	 -->
					<!-- </block> -->
				</view>

				<view class="form-opt">
					<button class="btn" :style="{background:t('color1')}" @tap="submit">确认提交</button>
				</view>
			</view>
		</block>
		<loading v-if="loading"></loading>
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
				form:{},
				type: 'ali',
				business_type_list: [
					{ name: '个人/小微', value: '1' },
					{ name: '个体工商户', value: '2' },
					{ name: '事业单位', value: '3' },
					{ name: '社会组织', value: '4' },
					{ name: '政府机构', value: '5' },
					{ name: '个人', value: '6' },
					{ name: '其他组织', value: '7' }
				],
				business_type_key:3,
				cert_type_list: [
				  { label: "事业单位法人证书", value: "CERTIFICATE_TYPE_2388" },
				  { label: "统一社会信用代码证书", value: "CERTIFICATE_TYPE_2389" },
				],
				cert_type_key:-1
			
			}
		},
		onLoad(opt) {
			this.opt = app.getopts(opt);
			this.getdata();
		},
		methods: {
			getdata() {
				let that = this;
				that.loading = true;
				app.get('ApiBusinessHuifuJinjian/realNameAuth', { id: that.opt.id ,type:'alipay'}, res => {
					that.loading = false;
					if (res.status == 1) {
						that.form = res.data.info || {};
							console.log(that.form,'==============');
					}
				
						that.isload = true;
				});
			},
			// 判断数组
			inArray(val, arr) {
				return arr.includes(val);
			},
			// 主体类型切换
			businessTypeChange(e) {
				this.ali_auth_identity_info.business_type = this.config.business_type[e.detail.value].value;
			},
			// 上传图片
			uploadImg(field) {
				let that = this;
				app.chooseImage(url => {
					that.form[field] = url;
						that.uploadHuifuImg(field);
				},1,'huifu_entry');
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
			itemChange: function(e) {
				var that = this;
				var field = e.currentTarget.dataset.field;
				var val = e.detail.value;
				if(field == 'business_type'){
					that.business_type_key = val;
					console.log();
					that.form.business_type = that.business_type_list[val].value;
				}
				if(field == 'cert_type'){
					that.cert_type_key = val;
					that.form.cert_type = that.cert_type_list[val].value;
				}
			},
			// 提交
			submit() {
				let that = this;
					let f = that.form;
				if(!f.cert_type) return app.error('请选择证书类型');
				
				if(f.cert_type == 'CERTIFICATE_TYPE_2389'){
					if(!f.license_pic) return app.error('请上传营业执照');
				}else{
					if(!f.org_reg_cert_pic) return app.error('请上传登记证书');
					if(!f.org_letter_pic) return app.error('请上传单位证明函');
				}
				if(!f.legal_cert_front_pic) return app.error('请上传法人身份证人像面');
				if(!f.legal_cert_back_pic) return app.error('请上传法人身份证国徽面');
				
				app.showLoading('提交中');
				app.post('ApiBusinessHuifuJinjian/realNameAuth', {
					form:that.form, type: 'alipay', id:that.opt.id
				}, res => {
					app.showLoading(false);
					if (res.status == 1) {
						app.success('提交成功');
						setTimeout(() => uni.navigateBack(), 1500);
					} else {
						app.error(res.msg);
					}
				});
			}
		}
	}
</script>

<style>
	page{position:relative;width:100%;height:100%}
	
	.header{height:200rpx;position:absolute;top:0;width:100%}
	.container{position:absolute;width:100%;top:100rpx;border-radius:16rpx;padding-bottom:100rpx}
	.box{background:#FFFFFF;border-radius:24rpx;padding:20rpx;width:92%;margin:0 4% 20rpx 4%}
	.form-item{margin-bottom:30rpx}
	.form-title{display:flex;font-size:32rpx;font-weight:bold;width:100%;border-bottom:1rpx solid #f5f5f5;height:88rpx;line-height:88rpx}
	.form-title .strip{margin:24rpx 10rpx;padding:5rpx}
	.form-label{height:70rpx;line-height:70rpx;margin-bottom:10rpx}
	.uploadbtn1{width:150rpx;height:150rpx;background:#F3F3F3}
	.imgbox{display:flex;align-items:center;flex-wrap:wrap}
	.imgitem-pics{width:150rpx;height:150rpx;margin:8rpx;background:#F0F0F0}
	.form-select,.form-value input{font-size:24rpx;border-radius:8rpx;height:70rpx;line-height:70rpx;border:1rpx solid #f0f0f0;padding:0 10rpx;flex:1}
	.form-label .required{color:#ff2400}
	.form-tips{font-size:24rpx;color:#999;margin-top:15rpx}
	.form-opt{position:fixed;bottom:0;width:92%;left:4%;height:120rpx;display:flex;align-items:center}
	.btn{text-align:center;border-radius:50rpx;color:#fff;flex:1;height:84rpx;line-height:84rpx}
	.form-select{display:flex;align-items:center;justify-content:space-between}
	.select-txt{white-space:nowrap;text-overflow:ellipsis;overflow:hidden;max-width:550rpx}
	.down{width:24rpx;height:24rpx}
	.layui-imgbox{margin-right:16rpx;margin-bottom:10rpx;position:relative}
	.layui-imgbox-img{width:150rpx;height:150rpx;border:1rpx solid #d3d3d3;background:#f6f6f6}
	.layui-imgbox-img>image{max-width:100%;}
</style>