<template>
	<view class="body">
		<block v-if="isload">
			<view class="header" :style="{background:'linear-gradient(180deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0) 100%)'}"></view>
			<view class="container">
				<form @submit="formSubmit">

					<!-- 业务开通配置 -->
					<view class="box">
						<view class="form-title">
							<view class="strip" :style="{background:t('color1')}"></view>
							<view class="title">业务开通配置</view>
						</view>

						<!-- <view class="form-item">
							<view class="form-label"><text class="required">*</text>支付场景</view>
							<view class="form-value">
								<picker :range="pay_scene_list" range-key="label" @change="itemChange" data-field="pay_scene">
									<view class="form-select">
										<view class="select-txt">{{pay_scene_list[pay_scene_key] ? pay_scene_list[pay_scene_key].label : "请选择"}}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
								</picker>
							</view>
						</view> -->
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>支付场景</view>
							<view class="form-value">
								
								<input type="text" name="fee_rate" value="线下扫码" disabled="true" placeholder-class="placeholder">
							</view>
						</view>

						<view class="form-item">
							<view class="form-label"><text class="required">*</text>MCC类目</view>
							<view class="form-value">
								<uni-data-picker :localdata="mcc_select_list" placeholder="请选择行业" popup-title="请选择行业" @change="pickerChange">
									<view class="form-select">
										<view class="select-txt">{{!form.mcc_text? "请选择行业": form.mcc_text}}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
								</uni-data-picker>
							</view>
						</view>

						<view class="form-item">
							<view class="form-label"><text class="required">*</text>费率(%)</view>
							<view class="form-value">
								<input type="text" name="fee_rate" v-model="form.fee_rate" placeholder="0.38" placeholder-class="placeholder">
							</view>
							<view class="form-tips">如 0.38 代表 0.38%</view>
						</view>
					</view>

					<!-- 微信实名 -->
					<view class="box">
						<view class="form-title">
							<view class="strip" :style="{background:t('color1')}"></view>
							<view class="title">微信实名认证</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人姓名</view>
							<view class="form-value">
								<input type="text" v-model="form.wx_name" placeholder="请输入联系人姓名" placeholder-class="placeholder">
							</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人手机号</view>
							<view class="form-value">
								<input type="text" v-model="form.wx_mobile" placeholder="请输入联系人手机号" placeholder-class="placeholder">
							</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人身份证号</view>
							<view class="form-value">
								<input type="text" v-model="form.wx_id_card_number" placeholder="请输入18位身份证号" placeholder-class="placeholder">
							</view>
						</view>

						<!-- <view class="form-item">
							<view class="form-label"><text class="required">*</text>证书类型</view>
							<view class="form-value">
								<picker :range="cert_type_list" range-key="label" @change="itemChange" data-field="wx_cert_type">
									<view class="form-select">
										<view class="select-txt">{{cert_type_list[wx_cert_type_key] ? cert_type_list[wx_cert_type_key].label : "请选择"}}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
								</picker>
							</view>
						</view> -->

						<!-- <block v-if="form.wx_cert_type =='CERTIFICATE_TYPE_2389'"> -->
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
						<!-- </block> -->
						<block v-if="form.wx_cert_type && form.wx_cert_type !='CERTIFICATE_TYPE_2389'">
							<view class="form-item">
								<view class="form-label"><text class="required">*</text>登记证书</view>
								<view class="form-value form-upload">
									<view class="imgbox">
										<view class="layui-imgbox" v-if="form.org_reg_cert_pic">
											<view class="layui-imgbox-close" @tap="removeimg" data-field="org_reg_cert_pic">
												<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
											</view>
											<view class="layui-imgbox-img">
												<image :src="form.org_reg_cert_pic" @tap="previewImage" :data-url="form.org_reg_cert_pic" mode="widthFix"></image>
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
												<image :src="form.org_letter_pic" @tap="previewImage" :data-url="form.org_letter_pic" mode="widthFix"></image>
											</view>
										</view>
										<view class="imgitem-pics" v-else>
											<view class="uploadbtn1" @tap="uploadimg" data-field="org_letter_pic" :style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}"></view>
										</view>
									</view>
								</view>
							</view>
						</block>

						<view class="form-item">
							<view class="form-label"><text class="required">*</text>法人身份证人像面</view>
							<view class="form-value form-upload">
								<view class="imgbox">
									<view class="layui-imgbox" v-if="form.legal_cert_front_pic">
										<view class="layui-imgbox-close" @tap="removeimg" data-field="legal_cert_front_pic">
											<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
										</view>
										<view class="layui-imgbox-img">
											<image :src="form.legal_cert_front_pic" @tap="previewImage" :data-url="form.legal_cert_front_pic" mode="widthFix"></image>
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
											<image :src="form.legal_cert_back_pic" @tap="previewImage"  :data-url="form.legal_cert_back_pic" mode="widthFix"></image>
										</view>
									</view>
									<view class="imgitem-pics" v-else>
										<view class="uploadbtn1" @tap="uploadimg" data-field="legal_cert_back_pic" :style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}"></view>
									</view>
								</view>
							</view>
						</view>
					</view>

					<!-- 支付宝实名 -->
					<view class="box">
						<view class="form-title">
							<view class="strip" :style="{background:t('color1')}"></view>
							<view class="title">支付宝实名认证</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人姓名</view>
							<view class="form-value">
								<input type="text" v-model="form.ali_name" placeholder="请填写联系人姓名" />
							</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人手机号</view>
							<view class="form-value">
								<input type="text" v-model="form.ali_mobile" placeholder="请填写联系人手机号" />
							</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>联系人身份证号码</view>
							<view class="form-value">
								<input type="text" v-model="form.ali_id_card_number" placeholder="请填写联系人身份证号码" />
							</view>
						</view>
						<view class="form-item">
							<view class="form-label"><text class="required">*</text>证书编号</view>
							<view class="form-value">
								<input type="text" v-model="form.license_code" placeholder="请填写证书编号" />
							</view>
						</view>

						<!-- <view class="form-item">
							<view class="form-label"><text class="required">*</text>证书类型</view>
							<view class="form-value">
								<picker :range="cert_type_list" range-key="label" @change="itemChange" data-field="ali_cert_type">
									<view class="form-select">
										<view class="select-txt">{{cert_type_list[ali_cert_type_key] ? cert_type_list[ali_cert_type_key].label : "请选择"}}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
								</picker>
							</view>
						</view -->

						<!-- <block v-if="form.ali_cert_type =='CERTIFICATE_TYPE_2389'"> -->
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
						<!-- </block> -->
					</view>
					<view style="display: none;">{{txt}}</view>	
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
				id: 0,
				bid:0,
				txt: 1,
				form: {
					ali_cert_type:'CERTIFICATE_TYPE_2389',
					wx_cert_type:'CERTIFICATE_TYPE_2389'
				},
				
				pay_scene_list:[],
				pay_scene_key:-1,
				mcc_select_list:[],

				wx_cert_type_key:-1,
				ali_cert_type_key:-1,
			}
		},
		onLoad: function(opt) {
			var that = this;
			that.opt = app.getopts(opt);
			that.id = that.opt.id || 0;
			that.bid = that.opt.bid || 0;
			that.getdata();
			that.initMccList();
		},
		methods: {
			getdata: function() {
				var that = this;
				that.loading = true;
				app.get('ApiBusinessHuifuJinjian/realNameAndBusiOpen', {
					id: that.id,
					bid: that.bid
				}, function(res) {
					that.loading = false;
					if(res.status ==0){
						app.error(res.msg);
						return;
					}
					if (res.status == 1) {
						that.pay_scene_list = res.data.pay_scene_list;
						that.form = res.data.info || {};
						
			
						// MCC 回显
						if (that.form.mcc_code && !that.form.mcc_text) {
							that.findMccText(that.form.mcc_code);
						}
						
						that.isload = true;
					}
				});
			},
			findMccText(code, list = null){
				let that = this;
				if(!list) list = that.mcc_select_list;
				for(let item of list){
					if(item.value == code){
						that.form.mcc_text = item.text;
						return true;
					}
					if(item.children && item.children.length){
						let find = that.findMccText(code, item.children);
						if(find) return true;
					}
				}
				return false;
			},
			initMccList: function() {
				var that = this;
				uni.request({
					url: app.globalData.pre_url + '/static/huifu_at_mcc.json',
					success: (res2) => { that.mcc_select_list = res2.data }
				});
			},
			itemChange: function(e) {
				var that = this;
				var field = e.currentTarget.dataset.field;
				var val = e.detail.value;
				if(field == 'pay_scene'){
					that.pay_scene_key = val;
					that.form.pay_scene = that.pay_scene_list[val].value;
				}
				if(field == 'wx_cert_type'){
					that.wx_cert_type_key = val;
					that.form.wx_cert_type = that.cert_type_list[val].value;
				}
				if(field == 'ali_cert_type'){
					that.ali_cert_type_key = val;
					that.form.ali_cert_type = that.cert_type_list[val].value;
				}
			},
			pickerChange(e){
				let val = e.detail.value;
				this.form.mcc_text = val.map(i=>i.text).join('/');
				this.form.mcc_code = val[2].value;
				this.txt = Math.random()
				
			},
			uploadimg(e) {
				var that = this;
				var field = e.currentTarget.dataset.field;
				app.chooseImage(function(urls) {
					that.form[field] = urls[0];
					that.uploadHuifuImg(field);
				}, 1,'huifu_entry');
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
			removeimg(e){
				var field = e.currentTarget.dataset.field;
				this.form[field] = '';
			},
			previewImage(e){
				uni.previewImage({ urls:[e.currentTarget.dataset.url] })
			},
			submit: function() {
				var that = this;
				that.form.pay_scene = 1;
				that.form.ali_cert_type ='CERTIFICATE_TYPE_2389';
				that.form.wx_cert_type = 'CERTIFICATE_TYPE_2389';
				let f = that.form;
				console.log(f,'============');
				// ========== 业务开通 校验 ==========
				if(!f.pay_scene) return app.error('请选择支付场景');
				if(!f.mcc_code) return app.error('请选择MCC类目');
				if(!f.fee_rate) return app.error('请填写费率');
			
				// ========== 微信实名 完整校验 ==========
				if(!f.wx_name) return app.error('请输入微信联系人姓名');
				if(!f.wx_mobile) return app.error('请输入微信联系人手机号');
				if(!f.wx_id_card_number) return app.error('请输入微信身份证号码');
				if(!f.wx_cert_type) return app.error('请选择微信证书类型');
			
				// 微信证书图片校验
				if(f.wx_cert_type == 'CERTIFICATE_TYPE_2389'){
					if(!f.license_pic) return app.error('请上传微信营业执照');
				}else{
					if(!f.org_reg_cert_pic) return app.error('请上传微信登记证书');
					if(!f.org_letter_pic) return app.error('请上传微信单位证明');
				}
				if(!f.legal_cert_front_pic) return app.error('请上传法人身份证正面');
				if(!f.legal_cert_back_pic) return app.error('请上传法人身份证反面');
			
				// ========== 支付宝实名 完整校验 ==========
				if(!f.ali_name) return app.error('请输入支付宝联系人姓名');
				if(!f.ali_mobile) return app.error('请输入支付宝联系人手机号');
				if(!f.ali_id_card_number) return app.error('请输入支付宝身份证号码');
				if(!f.ali_cert_type) return app.error('请选择支付宝证书类型');
				if(!f.license_code) return app.error('请输入支付宝证书编号');
			
				// 支付宝营业执照
				if(f.ali_cert_type == 'CERTIFICATE_TYPE_2389'){
					if(!f.cert_copy) return app.error('请上传支付宝营业执照');
				}
			
				// ========== 提交（固定 step=all 不用传type） ==========
				app.showLoading('提交中...');
				app.post("ApiBusinessHuifuJinjian/realNameAndBusiOpen", {
					form: f,    // 重点：必须包在 form 里
					id: that.id
				}, (res)=>{
					app.showLoading(false);
					if(res.status==1){
						app.success('提交成功');
						app.goback();
					}else{
						app.error(res.msg);
					}
				});
			},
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
	.form-opt{position:fixed;bottom:0;width:92%;left:4%;height:120rpx;display:flex;align-items:center;z-index: 100;}
	.btn{text-align:center;border-radius:50rpx;color:#fff;flex:1;height:84rpx;line-height:84rpx}
	.form-select{display:flex;align-items:center;justify-content:space-between}
	.select-txt{white-space:nowrap;text-overflow:ellipsis;overflow:hidden;max-width:550rpx}
	.down{width:24rpx;height:24rpx}
	.layui-imgbox{margin-right:16rpx;margin-bottom:10rpx;position:relative}
	.layui-imgbox-img{width:150rpx;height:150rpx;border:1rpx solid #d3d3d3;background:#f6f6f6}
	.layui-imgbox-img>image{max-width:100%;}
</style>