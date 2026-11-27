<template>
	<view class="body">
		<block v-if="isload">
		<!-- 填写资料 -->
		<view class="header" :style="{background:'linear-gradient(180deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0) 100%)'}"></view>
		<view class="container">
			<form @submit="formSubmit">
				<!-- 基础信息 -->
				<view class="box">
					<view class="form-title">
						<view class="strip" :style="{background:t('color1')}"></view>
						<view class="title">基础信息</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>绑定{{t('会员')}}</view>
						<view class="form-value">
							<input type="text" name="mid"  v-model="form.mid" :placeholder="'绑定'+t('会员')" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">请输入推荐的{{t('会员')}}ID</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>商户类目</view>
						<view  class="form-value clist flex-y-center flex-bt"  @tap="changeClistDialog">
							<text v-if="cids.length>0">{{cnames}}</text><text v-else style="color:#888">请选择</text><image :src="pre_url+'/static/img/arrowright.png'" style="width:30rpx;height:30rpx"/>
						</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>抽成费率</view>
						<view class="form-value">
							<input type="text" name="mid" @tap="feepercentDialog"  v-model="feepercent_name" placeholder="请选择抽成费率"  placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">平台收取的佣金比例，如设置10%，平台抽成10%，商户得90%</view>
					</view>
					
					<view class="form-item">
						<view class="form-label">选择行业</view>
						<view class="form-value">
							<uni-data-picker   :localdata="mcc_select_list"   placeholder="请选择行业" popup-title="请选择行业" @change="pickerChange" @click.stop="isdisabled" >
								<view class="form-select">
									<view class="select-txt">{{!form.mcc_text? "请选择行业": form.mcc_text}}</view>
									<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
								</view>
							</uni-data-picker>

						</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>公司类型</view>
						<view class="form-value">
							<picker :range="ent_type_select_list" @change="itemChange" data-field="ent_type"  :disabled="isdisabled">
								<view class="form-select">
									<view class="select-txt">{{ent_type_select_list[ent_type_key] ? ent_type_select_list[ent_type_key] : "请选择"}}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
							</picker>
						</view>
					</view>
					
					
				</view>
				<!-- END 基础信息 -->
				
				<!-- 主体资料 -->
				<view class="box">
					<view class="form-title">
						<view class="strip" :style="{background:t('color1')}"></view>
						<view class="title">主体资料</view>
					</view>
					
					<view class="form-item">
						<view class="form-label">经营类型</view>
						<view class="form-value">
							<picker :range="busi_type_list" @change="itemChange" data-field="busi_type" :disabled="isdisabled">
								<view class="form-select">
									<view class="select-txt">{{busi_type_list[busi_type_key] ? busi_type_list[busi_type_key] : "请选择"}}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
							</picker>
						</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>场景类型</view>
						<view class="form-value">
							<picker :range="scene_type_list" @change="sceneTypeChange"  range-key="text" data-field="scene_type" :disabled="isdisabled"> 
								<view class="form-select">
									<view class="select-txt">{{scene_type_list[scene_type_key] ? scene_type_list[scene_type_key].text : "请选择"}}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
							</picker>
						</view>
						
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>营业执照</view>
						<view class="form-value form-upload">
							<view class="imgbox">
								<view class="layui-imgbox" v-if="form.license_pic">
									<view class="layui-imgbox-close" @tap="removeimg" data-field="license_pic" v-if="!isdisabled">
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
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>商户名称</view>
						<view class="form-value">
							<input type="text" name="reg_name" v-model="form.reg_name" placeholder="请填写商户名称" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">个体工商户的营业执照如没有名称，名称为“*”或空，则商户名称应填 “个体户XXX”（XXX为营业执照上经营者姓名），如“个体户张三”</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>商户简称</view>
						<view class="form-value">
							<input type="text" name="short_name" v-model="form.short_name" placeholder="请填写商户简称" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">展示在消费账单上</view>
					</view>
					<!-- <view class="form-item">
						<view class="form-label"><text class="required">*</text>小票名称</view>
						<view class="form-value">
							<input type="text" name="receipt_name" v-model="form.receipt_name" placeholder="请填写小票名称" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">小票名称展示在POS小票上</view>
					</view> -->
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>统一信用代码</view>
						<view class="form-value">
							<input type="text" name="license_code" v-model="form.license_code" placeholder="请填写统一信用代码" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">公司类型为业主委员会，输入业主委员会备案证明上负责人的身份证号码；</view>
					</view>
		
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>注册地区</view>
						<view class="form-value">
							<uni-data-picker class="" :localdata="regiondata"  popup-title="请选择注册地区" @change="cityChange2($event,'reg_area')" :placeholder="'注册地区'"  >
								<view class="form-select">
									<view class="select-txt">{{form.reg_area_name?form.reg_area_name:'请选择注册地区'}}</view>
									<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
								</view>
							</uni-data-picker>
						</view>
					</view> 
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>注册详细地址</view>
						<view class="form-value">
							<input type="text" name="reg_detail" v-model="form.reg_detail" placeholder="请填写注册详细地址" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">例如：上海市徐汇区XX路XX号；</view>
					</view>
					
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>店铺地址</view>
						<view class="form-value">
							<input type="text" @tap="locationSelect" placeholder="请选择店铺地址" name="business_address" v-model="form.business_address"></input>
						</view>
						<view class="form-tips">店铺的营业地址；</view>
					</view>
					
				</view>	
				<!-- END 主体资料 -->
				
				<!-- 法人身份证件 -->
				<view class="box">
					<view class="form-title">
						<view class="strip" :style="{background:t('color1')}"></view>
						<view class="title">法人身份证件</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>身份证件人像面照片</view>
						<view class="form-value form-upload">
							<view class="imgbox">
								<view class="layui-imgbox" v-if="form.legal_cert_front_pic">
									<view class="layui-imgbox-close" @tap="removeimg" data-field="legal_cert_front_pic"  v-if="!isdisabled">
										<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
									</view>
									<view class="layui-imgbox-img">
										<image :src="form.legal_cert_front_pic" @tap="previewImage" :data-url="form.legal_cert_front_pic" mode="widthFix"></image>
									</view>
								</view>
								<view class="imgitem-pics" v-else>
									<view class="uploadbtn1" @tap="uploadimg" data-field="legal_cert_front_pic"
										:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
									</view>
								</view>
							</view>
						</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>身份证件国徽面照片</view>
						<view class="form-value form-upload">
							<view class="imgbox">
								<view class="layui-imgbox" v-if="form.legal_cert_back_pic">
									<view class="layui-imgbox-close" @tap="removeimg" data-field="legal_cert_back_pic" v-if="!isdisabled">
										<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
									</view>
									<view class="layui-imgbox-img">
										<image :src="form.legal_cert_back_pic" @tap="previewImage" :data-url="form.legal_cert_back_pic" mode="widthFix"></image>
									</view>
								</view>
								<view class="imgitem-pics" v-else>
									<view class="uploadbtn1" @tap="uploadimg" data-field="legal_cert_back_pic"
										:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
									</view>
								</view>
							</view>
						</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>身份证姓名</view>
						<view class="form-value">
							<input type="text" name="legal_name" v-model="form.legal_name" placeholder="请填写身份证姓名" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>身份证号码</view>
						<view class="form-value">
							<input type="text" name="legal_cert_no" v-model="form.legal_cert_no" placeholder="请填写身份证号码" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
					</view>
				
					<!-- <view class="form-item">
						<view class="form-label"><text class="required">*</text>身份证有效日期</view>
						<view class="form-value">
							<view :class="form.card_period_begin?'':'placeholder'" class="picker-range">
								<picker mode="date" name="card_period_begin" @change="itemChange" data-field="card_period_begin">
									{{form.card_period_begin?form.card_period_begin:'请选择身份证有效日期'}}
								</picker>
							</view>
						</view>
					</view> -->
					<!-- <view class="form-item">
						<view class="form-label"><text class="required">*</text>身份证失效日期</view>
						<view class="form-value" style="margin-bottom: 20rpx;">
							<radio-group @change="itemChange" data-field="card_period_end_cq">
								<label class="checkbox-lebel">
									<radio value="0" style="transform: scale(0.8);" :checked="!form.card_period_end_cq || form.card_period_end_cq == 0" />
									<text>非长期</text>
								</label>
								<label class="checkbox-lebel">
									<radio value="1" style="transform: scale(0.8);" :checked="form.card_period_end_cq == 1" />
									<text>长期</text>
								</label>
							</radio-group>
						</view>
						<view class="form-value" v-if="!form.card_period_end_cq || form.card_period_end_cq == 0">
							<view :class="form.card_period_end?'':'placeholder'" class="picker-range">
								<picker mode="date" name="card_period_end" @change="itemChange" data-field="card_period_end">
									{{form.card_period_end?form.card_period_end:'请选择日期'}}
								</picker>
							</view>
						</view>
					</view> -->
					<view class="form-item">
						<view class="form-label">管理员姓名</view>
						<view class="form-value">
							<input type="text" name="contact_name" v-model="form.contact_name" placeholder="请填写管理员姓名" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips"></view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>管理员手机号</view>
						<view class="form-value">
							<input type="text" name="mobile_phone" v-model="form.contact_mobile_no" placeholder="请填写管理员手机号" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips"></view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>管理员电子邮箱</view>
						<view class="form-value">
							<input type="text" name="contact_email" v-model="form.contact_email" placeholder="请填写管理员电子邮箱" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips"></view>
					</view>
				</view>
				<!-- END 法人身份证件 -->
				
				<!-- 经营信息 -->
				<view class="box">
					<view class="form-title">
						<view class="strip" :style="{background:t('color1')}"></view>
						<view class="title">经营信息</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>管理员账号</view>
						<view class="form-value">
							<input type="text" name="login_name" v-model="form.login_name" placeholder="请填写管理员账号" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">用于汇付商户平台和系统商户后台登录。全局唯一。支持英文、数字、下划线，区分大小写 </view>
					</view>
					<view class="form-item" v-if="disabled==0">
						<view class="form-label"><text class="required">*</text>管理员密码</view>
						<view class="form-value">
							<input type="text" name="login_pwd" v-model="form.login_pwd" placeholder="请填写管理员密码" placeholder-class="placeholder" >
						</view>
						<view class="form-tips">用于登录系统商户后台，非汇付商户</view>
					</view>
					<!-- <view class="form-item">
						<view class="form-label"><text class="required">*</text>门店名称</view>
						<view class="form-value">
							<input type="text" name="biz_store_name" v-model="form.biz_store_name" placeholder="请填写门店名称" placeholder-class="placeholder">
						</view>
					</view> -->
					<!-- <view class="form-item">
						<view class="form-label"><text class="required">*</text>门店省市</view>
						<view class="form-value">
							<uni-data-picker class="" :localdata="citylist" popup-title="请选择门店省市" @change="cityChange($event,'biz_address_code')" :placeholder="'门店省市'">
								<view class="form-select">
									<view class="select-txt">{{form.biz_address_code_name?form.biz_address_code_name:'请选择门店省市'}}</view>
									<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
								</view>
							</uni-data-picker>
						</view>
					</view> -->
				<!-- 	<view class="form-item">
						<view class="form-label"><text class="required">*</text>门店详细地址</view>
						<view class="form-value">
							<input type="text" name="biz_store_address" v-model="form.biz_store_address" placeholder="请填写门店详细地址" placeholder-class="placeholder">
						</view -->
					<!-- </view> -->
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>店铺门头照</view>
						<view class="form-value form-upload">
							<view class="imgbox">
								<view class="layui-imgbox" v-if="form.store_header_pic">
									<view class="layui-imgbox-close" @tap="removeimg" data-field="store_header_pic" v-if="!isdisabled">
										<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
									</view>
									<view class="layui-imgbox-img">
										<image :src="form.store_header_pic" @tap="previewImage" :data-url="form.store_header_pic" mode="widthFix"></image>
									</view>
								</view>
								<view class="imgitem-pics" v-else>
									<view class="uploadbtn1" @tap="uploadimg" data-field="store_header_pic"
										:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
									</view>
								</view>
							</view>
						</view>
						<view class="form-tips">门店场所：提交门店门口照片，要求招牌清晰可见</view>
						<view class="form-tips">小微商户流动经营/便民服务：提交经营/服务现场照片</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>店铺内景/工作区域照</view>
						<view class="form-value form-upload">
							<view class="imgbox">
								<view class="layui-imgbox" v-if="form.store_indoor_pic">
									<view class="layui-imgbox-close" @tap="removeimg" data-field="store_indoor_pic" v-if="!isdisabled">
										<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
									</view>
									<view class="layui-imgbox-img">
										<image :src="form.store_indoor_pic" @tap="previewImage" :data-url="form.store_indoor_pic" mode="widthFix"></image>
									</view>
								</view>
								<view class="imgitem-pics" v-else>
									<view class="uploadbtn1" @tap="uploadimg" data-field="store_indoor_pic"
										:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
									</view>
								</view>
							</view>
						</view>
						<view class="form-tips">门店场所：提交店铺内景照片</view>
						<view class="form-tips">小微商户流动经营/便民服务：可提交另一张经营/服务现场照片</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>店铺收银台/公司前台照</view>
						<view class="form-value form-upload">
							<view class="imgbox">
								<view class="layui-imgbox" v-if="form.store_cashier_desk_pic">
									<view class="layui-imgbox-close" @tap="removeimg" data-field="store_cashier_desk_pic" v-if="!isdisabled">
										<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
									</view>
									<view class="layui-imgbox-img">
										<image :src="form.store_cashier_desk_pic" @tap="previewImage" :data-url="form.store_cashier_desk_pic" mode="widthFix"></image>
									</view>
								</view>
								<view class="imgitem-pics" v-else>
									<view class="uploadbtn1" @tap="uploadimg" data-field="store_cashier_desk_pic"
										:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
									</view>
								</view>
							</view>
						</view>
						
					</view>
				</view>
				<!-- END 经营信息 -->
				
				<!-- 银行信息 -->
				<view class="box">
					<view class="form-title">
						<view class="strip" :style="{background:t('color1')}"></view>
						<view class="title">银行信息</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>账户类型</view>
						<view class="form-value" style="margin-bottom: 20rpx;">
							<radio-group @change="itemChange" data-field="card_type">
								<label class="checkbox-lebel" >
									<radio value="0" style="transform: scale(0.8);" :checked="form.card_type == 0  "  :disabled="isdisabled"/>
									<text>对公账户</text>
								</label>
								<label class="checkbox-lebel" >
									<radio value="1" style="transform: scale(0.8);" :checked="form.card_type == 1" :disabled="isdisabled"/>
									<text>对私法人账户</text>
								</label>
								<label class="checkbox-lebel">
									<radio value="2" style="transform: scale(0.8);" :checked="form.card_type == 2" :disabled="isdisabled"/>
									<text>对私非法人账户</text>
								</label>
							</radio-group>
						</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>银行账户名</view>
						<view class="form-value">
							<input type="text" name="card_name" v-model="form.card_name" placeholder="请填写银行账户名" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
						<view class="form-tips">对公账户：填写企业名称；对私法人账户：填写法人姓名；对私非法人账户：填写非法人姓名，示例值：上海汇付支付有限公司</view>
					</view>
					<block v-if="form.card_type == 2 || form.card_type == 1">
						<view class="form-item" >
							<view class="form-label"><text class="required">*</text>银行卡卡号面</view>
							<view class="form-value form-upload">
								<view class="imgbox">
									<view class="layui-imgbox" v-if="form.settle_card_front_pic">
										<view class="layui-imgbox-close" @tap="removeimg" data-field="settle_card_front_pic" v-if="!isdisabled">
											<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
										</view>
										<view class="layui-imgbox-img">
											<image :src="form.settle_card_front_pic" @tap="previewImage" :data-url="form.settle_card_front_pic" mode="widthFix"></image>
										</view>
									</view>
									<view class="imgitem-pics" v-else>
										<view class="uploadbtn1" @tap="uploadimg" data-field="settle_card_front_pic"
											:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
										</view>
									</view>
								</view>
							</view>
						</view>
					</block>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>银行账号</view>
						<view class="form-value">
							<input type="text" name="card_no" v-model="form.card_no" placeholder="请填写银行账号" placeholder-class="placeholder" :disabled="isdisabled">
						</view>
					</view>
					<view class="form-item">
						<view class="form-label"><text class="required">*</text>开户地址</view>
						<view class="form-value">
							<uni-data-picker class="" :localdata="citylist" popup-title="请选择开户地址" @change="cityChange($event,'card_code')" :placeholder="'开户地址'" :readonly="isdisabled">
								<view class="form-select">
									<view class="select-txt">{{form.card_code_name?form.card_code_name:'请选择开户地址'}}</view>
									<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
								</view>
							</uni-data-picker>
						</view>
					</view>
					<!-- <view class="form-item">
						<view class="form-label"><text class="required">*</text>开户银行</view>
						<view class="form-value">
							<picker :range="bankList" @change="itemChange" data-field="account_bank">
								<view class="form-select">
									<view class="select-txt">{{ bankList[form['account_bank_index']] ? bankList[form['account_bank_index']] : '请选择开户银行' }}</view>
										<image class="down" :src="pre_url+'/static/img/arrowdown.png'"></image>
									</view>
							</picker>
						</view>
					</view> -->
					
					
					
					<!-- 对私银行卡必填 -->
					<block v-if="form.card_type == 2 || form.card_type == 1">
						<view class="form-item" >
							<view class="form-label"><text class="required">*</text>持卡人身份证人像面</view>
							<view class="form-value form-upload">
								<view class="imgbox">
									<view class="layui-imgbox" v-if="form.settle_cert_front_pic">
										<view class="layui-imgbox-close" @tap="removeimg" data-field="settle_cert_front_pic"  v-if="!isdisabled">
											<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
										</view>
										<view class="layui-imgbox-img">
											<image :src="form.settle_cert_front_pic" @tap="previewImage" :data-url="form.settle_cert_front_pic" mode="widthFix"></image>
										</view>
									</view>
									<view class="imgitem-pics" v-else>
										<view class="uploadbtn1" @tap="uploadimg" data-field="settle_cert_front_pic"
											:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
										</view>
									</view>
								</view>
							</view>
						</view>
						<view class="form-item" >
							<view class="form-label"><text class="required">*</text>持卡人身份证国徽面</view>
							<view class="form-value form-upload">
								<view class="imgbox">
									<view class="layui-imgbox" v-if="form.settle_cert_back_pic">
										<view class="layui-imgbox-close" @tap="removeimg" data-field="settle_cert_back_pic" v-if="!isdisabled">
											<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
										</view>
										<view class="layui-imgbox-img">
											<image :src="form.settle_cert_back_pic" @tap="previewImage" :data-url="form.settle_cert_back_pic" mode="widthFix"></image>
										</view>
									</view>
									<view class="imgitem-pics" v-else>
										<view class="uploadbtn1" @tap="uploadimg" data-field="settle_cert_back_pic"
											:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
										</view>
									</view>
								</view>
							</view>
						</view>
						
						<view class="form-item" >
							<view class="form-label"><text class="required">*</text>持卡人证件号码</view>
							<view class="form-value">
								<input type="text" name="cert_no" v-model="form.cert_no" placeholder="请填写持卡人证件号码" placeholder-class="placeholder">
							</view>			
						</view>
						
					</block>
					<block  v-if="form.card_type == 2 ">
						<view class="form-item" >
							<view class="form-label flex-bt">
								<view><text class="required">*</text>授权委托书</view>	
								<view class="flex">
									<view class="shouquanmuban" @tap.stop="saveimage(pre_url+'/static/img/tjbusiness/shouquanshu.png')" >下载模板</view>
									<view class="shouquanmuban" @tap="previewImage" :data-url="pre_url+'/static/img/tjbusiness/shouquanshu_shili.png'">演示模板</view>
								</view>
							</view>
							<view class="form-value form-upload">
								<view class="imgbox">
									<view class="layui-imgbox" v-if="form.auth_entrust_pic">
										<view class="layui-imgbox-close" @tap="removeimg" data-field="auth_entrust_pic"  v-if="!isdisabled">
											<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
										</view>
										<view class="layui-imgbox-img">
											<image :src="form.auth_entrust_pic" @tap="previewImage" :data-url="form.auth_entrust_pic" mode="widthFix"></image>
										</view>
									</view>
									<view class="imgitem-pics" v-else>
										<view class="uploadbtn1" @tap="uploadimg" data-field="auth_entrust_pic"
											:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
										</view>
									</view>
								</view>
							</view>
						</view>
					</block>
					<block v-if="form.card_type == 0">
						<view class="form-item" style="position: relative;">
							<view class="form-label"><text class="required">*</text>联行号</view>
							<block v-if="isdisabled==0">
								<view class="form-value flex-xy-center">
									<input type="text" name="branch_code" v-model="form.branch_text" placeholder="请输入支行名称进行检索" placeholder-class="placeholder"  @confirm="bankBranchSearch()">
									<view class="branch-btn" @tap="bankBranchSearch()">查询</view>
								</view>
								<view class="branchlist" v-if="branchIsSearch">
									<view class="branchitem" v-for="(item,index) in branchlist" @tap="chooseBranch(index)"><text style="font-weight: bold;margin-right: 5px;">{{item.code}}</text>  | {{item.name}} </view>
								</view>
							</block>
							<block v-else>
								<view class="form-value">
									<input type="text" name="reg_name" :value="form.branch_text" placeholder-class="placeholder" disabled="true">
								</view>
							</block>
						</view>
						<view class="form-item" >
							<view class="form-label">开户许可证</view>
							<view class="form-value form-upload">
								<view class="imgbox">
									<view class="layui-imgbox" v-if="form.reg_acct_pic">
										<view class="layui-imgbox-close" @tap="removeimg" data-field="reg_acct_pic" v-if="!isdisabled">
											<image style="display:block" :src="pre_url+'/static/img/ico-del.png'"></image>
										</view>
										<view class="layui-imgbox-img">
											<image :src="form.reg_acct_pic" @tap="previewImage" :data-url="form.reg_acct_pic" mode="widthFix"></image>
										</view>
									</view>
									<view class="imgitem-pics" v-else>
										<view class="uploadbtn1" @tap="uploadimg" data-field="reg_acct_pic"
											:style="{background:'url('+pre_url+'/static/img/shaitu_icon.png) no-repeat 44rpx',backgroundSize:'60rpx 60rpx',backgroundColor:'#F3F3F3'}">
										</view>
									</view>
								</view>
							</view>
							<view class="form-tips">企业商户需要，结算账号为对公账户时必填</view>
						</view>
					</block>
					
					<!-- 对私银行卡必填 -->
				</view>
				<view :style="sysset.xieyi_show?'height: 100rpx;':''"></view>
				<block v-if="sysset.xieyi_show==1">
					<view class="flex-y-center xieyi" >
						<checkbox-group @change="isagreeChange"><label class="flex-y-center"><checkbox value="1" :checked="isagree"></checkbox>阅读并同意</label></checkbox-group>
						<text style="color:#666" @tap="showxieyiFun">《{{sysset.xieyi_title}}》</text>
					</view>
				</block>
				
				<!-- END 银行信息 -->
				<view style="display: none;">{{txt}}</view>
				<view class="form-opt" v-if="!isdisabled">
					<button class="btn" :style="{background:t('color1')}" @tap="submit">确认无误，提交审核</button>
				</view>
			</form>
		</view>
		<!-- END 填写资料 -->
		
		<view class="popup__container" v-if="feepercentShow">
			<view class="popup__overlay" @tap.stop="feepercentDialog"></view>
			<view class="popup__modal">
				<view class="popup__title">
					<text class="popup__title-text">请选择抽成费率</text>
					<image :src="pre_url+'/static/img/close.png'" class="popup__close" style="width:36rpx;height:36rpx" @tap.stop="changeGlistDialog"/>
				</view>
				<view class="popup__content">
					<block v-for="(item, index) in feepercent_list" :key="index">
						<view class="clist-item" @tap="feepercentChange" :data-key="index">
							<view class="flex1">{{item}}%</view>
							<view class="radio" :style="item == form.feepercent ? 'background:'+t('color1')+';border:0' : ''"><image class="radio-img" :src="pre_url+'/static/img/checkd.png'"/></view>
						</view>
					</block>
				</view>
			</view>
		</view>
		<view class="popup__container" v-if="clistshow">
			<view class="popup__overlay" @tap.stop="changeClistDialog"></view>
			<view class="popup__modal">
				<view class="popup__title">
					<text class="popup__title-text">请选择商户类目</text>
					<image :src="pre_url+'/static/img/close.png'" class="popup__close" style="width:36rpx;height:36rpx" @tap.stop="changeClistDialog"/>
				</view>
				<view class="popup__content">
					<block v-for="(item, index) in clist" :key="item.id">
						<view class="clist-item" @tap="cidsChange" :data-id="item.id">
							<view class="flex1">{{item.name}}</view>
							<view class="radio" :style="inArray(item.id,cids) ? 'background:'+t('color1')+';border:0' : ''"><image class="radio-img" :src="pre_url+'/static/img/checkd.png'"/></view>
						</view>
					</block>

					<view style="height: 120rpx;"></view>
					<button class="btn" :style="{background:t('color1')}" style="position: absolute;bottom: 40rpx;width: 80%;left: 10%;" @tap.stop="changeClistDialog">确定</button>
				</view>
			</view>
		</view>
		<view v-if="showxieyi" class="xieyibox">
			<view class="xieyibox-content">
				<view style="overflow:scroll;height:100%;">
					<parse :content="sysset.xieyi_content" @navigate="navigate"></parse>
				</view>
				<view style="position:absolute;z-index:9999;bottom:10px;left:7%;margin:0 auto;text-align:center; width: 30%;height: 60rpx; line-height: 60rpx; color: #fff; border-radius: 8rpx;background: #bdbdbd;"   @tap="hidexieyi">取消</view>
				<view style="position:absolute;z-index:9999;bottom:10px;right:7%;margin:0 auto;text-align:center; width: 50%;height: 60rpx; line-height: 60rpx; color: #fff; border-radius: 8rpx;" :style="{background:'linear-gradient(90deg,'+t('color1')+' 0%,rgba('+t('color1rgb')+',0.8) 100%)'}"  @tap="hidedescClick">已阅读并同意</view>
			</view>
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
				detail: {},
				txt: 1,
				arealist: [],
				area: [],
				citylist: [],
				regiondata:[],//省市区全的
				city: [],
				canSubmit: true,
				modal_keyword: '',
				modal_type: '',
				isShowModal: false,
				form: {},
		
				ent_type_list:[],//公司类型，
				ent_type_select_list:[],
				ent_type_key:-1,//公司类型key
				
				
				mcc_list:[],//行业，带code
				mcc_select_list:[],//行业一维
				mcc_key:-1,//行业key
		
				
				busi_type_list:['请选择','实体','虚拟'],//经营类型
				busi_type_key:-1,
				
				scene_type_list:[]	,//经营类型，
				scene_type_key:-1,
				bid:0,
				is_edit:0,
				id:0,
				
				branchIsSearch:false,
				branchlist:[],
				isdisabled:false,
				feepercentShow:false,//抽成费率选择
				feepercent_list:['5','10','15','20','25','30'],//费率列表
				feepercent_name:'',
				clist:[],
				clistshow:false,
				cids:[],
				cateArr:[],
				cnames:'',
				sysset:[],
				showxieyi: false,
				isagree: false,
			}
		},
		onLoad: function(opt) {
			var that = this;
			var opt = app.getopts(opt);
			that.opt = opt;
			that.subject = that.opt.subject || 0
			if(this.opt.bid){
				this.bid = this.opt.bid
			}	
			if(this.opt.id){
				this.id = this.opt.id
			}
			if(this.opt.is_edit){
				this.is_edit = this.opt.is_edit;
			}
			if(this.opt.isdisabled){
				this.isdisabled = true
			}
			that.initAreaList();
			
			that.getdata();
			that.initMccList();
		},
		onPullDownRefresh: function() {
			this.getdata();
		},
		methods: {
			getdata: function() {
				var that = this;
				var id = that.opt.id;
				that.loading = true;
				app.get('ApiBusinessHuifuJinjian/applyInfo', {id:that.id}, function(res) {
					that.loading = false;
					if(res.status ==0){
						app.error(res.msg);
						return;
					}
					if (res.status == 1) {
						let data = res.data;
						that.qualification = data.qualification;
						that.mcc_list = data.mcc_list;
			
						that.ent_type_select_list = data.ent_type_select_list;
						that.ent_type_list = data.ent_type_list;
						that.scene_type_list = data.scene_type_list;
						that.bankList = data.bankList;
						that.regiondata = data.area_list;
						that.clist = data.clist;
						that.sysset = res.sysset;
						that.cateArr = data.cateArr;
						if( data.detail.id ){
							that.cids = data.detail.cid;
						}
					
						that.getcnames();
						if(!app.isEmpty(data.detail)){
							
							if(that.is_edit ==0 && ( data.detail.audit_status == 'P' || data.detail.audit_status == 'Y' || data.detail.audit_status == 'F')){
								return app.goto('result?id='+data.detail.id)
							}
							console.log(that.is_edit,'=======');
							that.form = data.detail;
							if(that.form.id){
								let ent_type = that.ent_type_list.find(item => item.id == that.form.ent_type);
								if (ent_type) {
									that.ent_type_key = that.ent_type_select_list.indexOf(ent_type.name);
								}
								// 2. 经营类型 自动回显
								that.busi_type_key = parseInt(that.form.busi_type);
								// 3. 场景类型 自动回显（你现在要的！）
								let sceneItem = that.scene_type_list.find(item => item.value == that.form.scene_type);
								if (sceneItem) {
									that.scene_type_key = that.scene_type_list.indexOf(sceneItem);
								}
							
								if(that.form.feepercent > 0){
									that.feepercent_name = that.form.feepercent+'%'
								}
							
							}
						}else{
							
						}
					
						that.initAreaList();
						that.loaded();
					} else {
						app.alert(res.msg);
					}
					uni.setNavigationBarTitle({
						title:'汇付商户进件'
					});
				});
			},
			changeClistDialog:function(){
				this.clistshow = !this.clistshow
			},
			cidsChange:function(e){
				var clist = this.clist;
				var cids = this.cids;
				var cid = e.currentTarget.dataset.id;
				var newcids = [];
				var ischecked = false;
				for(var i in cids){
					if(cids[i] != cid){
						newcids.push(cids[i]);
					}else{
						ischecked = true;
					}
				}
				if(ischecked==false){
					if(newcids.length >= 5){
						app.error('最多只能选择五个分类');return;
					}
					newcids.push(cid);
				}
				this.cids = newcids;
				this.getcnames();
			},
			getcnames:function(){
				var cateArr = this.cateArr;
				var cids = this.cids;
				var cnames = [];
				console.log(cateArr,'cateArr');
				console.log(cids,'cids');
				for(var i in cids){
					cnames.push(cateArr[cids[i]]);
				}
				this.cnames = cnames.join(',');
				console.log(this.cnames,'this.cnames');
			},
			initMccList: function(e) {
				var that = this;
				uni.request({
					url: app.globalData.pre_url + '/static/huifu_mcc.json',
					data: {},
					method: 'GET',
					header: {
						'content-type': 'application/json'
					},
					success: function(res2) {
						that.mcc_select_list = res2.data
					},
				});
			
			},
			pickerChange(e){
				var that = this;
				var value = e.detail.value;
				this.mcc_list = value;
				var mcc_text = value[0].text+'/'+value[1].text+'/'+value[2].text;
				this.form.mcc_text = mcc_text
				this.form.mcc = value[2].value;
					that.txt = Math.random()
			},
			brankChange(e){
				let arr = e.detail.value
				this.brank_text = arr.map(i => i.text).join(' ')
				this.form.branch_code = arr[2].value // 最终得到联行号
				console.log(this.form.branch_code,'this.form.branch_code');
			},
			//场景类型
			sceneTypeChange(e){
				 var index = e.detail.value;
					// var field = e.currentTarget.dataset.field
				this.scene_type_key = index;
				 const selected = this.scene_type_list[index];
				 this.form.scene_type = selected.value;
				 	that.txt = Math.random()
				 console.log(this.form,'form,');
			},
			itemChange: function(e) {
				var that = this;
				var field = e.currentTarget.dataset.field
				var value = e.detail.value;
			
				//选择公司类型
				if(field == 'ent_type'){
					that.ent_type_key = value;
					console.log(that.ent_type_key,'that.ent_type_key');
					let enttype = that.ent_type_list[value];
					that.form[field] = enttype.id;
					console.log(that.form);
					that.txt = Math.random()
					return;
				}
				if(field == 'busi_type'){
					that.busi_type_key = value;
			
					that.form[field] = value;
					console.log(that.form,'form');
					that.txt = Math.random()
					return;
				}
				
				// if(field == 'account_bank'){
				// 	that.form.account_bank_index = value;
				// 	that.form.account_bank = that.bankList[value];
				// 	that.txt = Math.random()
				// 	return;
				// }
				if(field == 'card_type'){
					that.form.card_type = value;
					console.log(that.form.card_type,'that.form.card_type');
					if(value ==1){//对私法人使用前面上传的 法人证件信息
						console.log(that.form);
						that.form.settle_cert_back_pic = that.form.legal_cert_back_pic;
						that.form.settle_cert_front_pic = that.form.legal_cert_front_pic;
						that.form.settle_cert_front_pic_code = that.form.legal_cert_front_pic_code;
						that.form.settle_cert_back_pic_code = that.form.legal_cert_back_pic_code;
						that.form.cert_no = that.form.legal_cert_no;
						console.log(that.form,'that.form');
					}
					that.txt = Math.random()
					return;
				}
				
				that.form[field] = value;
				that.txt = Math.random()
			},
			uploadimg: function(e) {
				var that = this;
				var field = e.currentTarget.dataset.field
				var pernum = parseInt(e.currentTarget.dataset.pernum);
				if (!pernum) pernum = 1;
				var pics = [];
				if (pernum > 1) {
					if (!that.form[field]) {
						that.form[field] = [];
						that.txt = Math.random()
					}
				}
				app.chooseImage(function(urls) {
					for (var i = 0; i < urls.length; i++) {
						if (pernum == 1) {
							that.form[field] = urls[i];
						} else {
							that.form[field].push(urls[i]);
						}
						var toImageRecognition = ['license_pic','legal_cert_back_pic','legal_cert_front_pic','settle_cert_front_pic','settle_card_front_pic'];
						//图片识别
						if(toImageRecognition.indexOf(field) !== -1){
							console.log('===============');
							that.imageRecognition(field);
						}
						that.uploadHuifuImg(field);
						
						that.txt = Math.random()
					}
				}, pernum,'huifu_entry');
			},
			//图片识别
			imageRecognition:function(field){
				var that = this;
				let img = that.form[field];
				app.post("ApiBusinessHuifuJinjian/imageRecognition", {img:img,type:field}, function(res) {
					if(res.status == 1){
						let data = res.data;
						if(field == 'license_pic'){
							console.log(data,'====================');
							that.form.reg_name = data.reg_name;
							that.form.license_code = data.license_code;
							that.form.license_validity_type = data.license_validity_type;//证照有效期类型
							that.form.license_begin_date = data.license_begin_date;//证照有效期开始日期
							that.form.license_end_date = data.license_end_date;//证照有效期截止日期
							that.form.found_date = data.found_date;//成立时间
							that.form.reg_capital = data.reg_capital;
							that.form.reg_detail = data.reg_detail;
							console.log(that.form,'=---------------------');
							that.form.province = data.province;
							that.form.city = data.city;
							that.form.district = data.district;
							that.form.location = data.location;
						}
						
						if(field == 'legal_cert_front_pic'){
							that.form.legal_name = data.legal_name;		
							that.form.contact_name = data.legal_name;
							
							that.form.legal_cert_no = data.legal_cert_no;
							that.form.legal_addr = data.legal_addr;	
						}
						
						if(field == 'legal_cert_back_pic'){
							that.form.legal_cert_begin_date = data.legal_cert_begin_date;
							that.form.legal_cert_end_date = data.legal_cert_end_date;
							that.form.legal_cert_validity_type = data.legal_cert_validity_type;	
						}
						if(field == 'settle_cert_front_pic'){
							that.form.cert_no = data.cert_no;
							if(that.form.card_type ==1 || that.form.card_type ==2){
								that.form.card_name = data.card_name;
							}
						}
						if(field == 'settle_card_front_pic'){
							that.form.card_no = data.card_no;
						}
						that.txt = Math.random()
					}
				});
			},
			uploadHuifuImg(field){
				var that = this;
				let img = that.form[field];
				app.post("ApiBusinessHuifuJinjian/uploatPicture", {pic_url:img,type:field}, function(res) {
					if(res.status == 1){
						let data = res.data;
						that.form[field+'_code'] = data[field+'_code'];
						console.log(that.form);
						that.txt = Math.random()
					}else{
						app.error(res.msg);
					}
				});
			},
			removeimg:function(e){
				var that = this;
				var field= e.currentTarget.dataset.field;
				that.form[field] = '';
				that.txt = Math.random();
			},
			initAreaList: function(e) {
				var that = this;
				uni.request({
					url: app.globalData.pre_url + '/static/area_wechat.json',
					data: {},
					method: 'GET',
					header: {
						'content-type': 'application/json'
					},
					success: function(res2) {
						
						var newlist = [];
						var areaData = res2.data
						for(let i in areaData){
							let item1 = areaData[i]
							let children = item1.sub_list //市
							let newchildren = [];
							for(let j in children){
								let item2 = children[j]
								item2.children = []; //去掉三级-县的数据
								newchildren.push(item2)
							}
							item1.children = newchildren
							newlist.push(item1)
						}
						
						that.citylist = newlist
					},
				});
			
			},
			cityChange: function(e,field) {
				var that = this;
				var arr = e.detail.value;
				var city = [];
				for (let i in arr) {
					city.push(arr[i].text)
				}
				console.log(arr,'----');
				that.form[field + '_name'] = city.join('/');
				that.form[field] = arr[1].value;
				console.log(that.form,'form');
				that.txt = Math.random()
			},
			cityChange2: function(e,field) {
				var that = this;
				var arr = e.detail.value;
				that.form.reg_prov_id = arr[0].value;
				that.form.reg_area_id = arr[1].value;
				that.form.reg_district_id = arr[2].value;
				that.form.reg_area_name= arr[0].text+'/'+arr[1].text+'/'+arr[2].text
				that.txt = Math.random()
			},
			bankBranchSearch:function(){
				var that = this;
				that.loading  = true;
				that.branchIsSearch = false;
				app.post('ApiBusinessHuifuJinjian/bankBranchSearch',{name:that.form.branch_text},function(res){
					that.branchIsSearch = true;
					that.loading = false
					that.branchlist = res.datalist;
				});
			},
			chooseBranch:function(index){
				var item = this.branchlist[index];
				this.form.branch_code = item.code;
				this.form.branch_text = item.name;
				this.branchIsSearch = false;
				this.branch_name = '';
			},
			locationSelect: function () {
			  var that = this;
			  uni.chooseLocation({
			    success: function (res) {
					console.log(res);
			      that.form.business_address = res.address+res.name;
			      that.form.latitude = res.latitude;
			      that.form.longitude = res.longitude;
				  console.log(that.form);
				  that.txt = Math.random()
			    }
			  });
			},
			feepercentDialog(){
				this.feepercentShow = !this.feepercentShow
			},
			feepercentChange:function(e){
				var list = this.feepercent_list;
				var key = e.currentTarget.dataset.key;
				console.log();
				var feepercent = list[key];
				this.form.feepercent = feepercent;
				this.feepercent_name = feepercent+'%'
				this.feepercentShow = !this.feepercentShow
			},
			saveimage:function(pic){
				var that = this;
				if(app.globalData.platform == 'mp' || app.globalData.platform == 'h5'){
					const a = document.createElement('a')
					  a.href = pic
					  a.download = 'image_' + new Date().getTime() + '.png'
					  document.body.appendChild(a)
					  a.click()
					  document.body.removeChild(a)
					  return;
				}
				app.showLoading('图片保存中');
				uni.downloadFile({
					url: pic,
					success (res) {
						console.log(res,'=====');
						if (res.statusCode === 200) {
							uni.saveImageToPhotosAlbum({
								filePath: res.tempFilePath,
								success:function () {
									app.success('保存成功');
								},
								fail:function(){
									app.showLoading(false);
									app.error('保存失败');
								}
							})
						}
					},
					fail:function(){
						app.showLoading(false);
						app.error('下载失败');
					}
				});
			},
			showxieyiFun: function () {
			  this.showxieyi = true;
			},
			hidexieyi: function () {
			  this.showxieyi = false;
			},
			hidedescClick:function(){
				this.showxieyi = false;
				this.isagree = 1;
			},
			isagreeChange(){
				this.isagree = !this.isagree;
			},
//===========================			
			
			submit: function(e) {
				var that = this;
				var form = that.form;
				var formType = that.formType;
				// if(!form.mcc){
				// 	return app.error('请选择行业');
				// }
				if(!form.ent_type){
					return app.error('请选择公司类型');
				}
				// if(!form.busi_type){
				// 	return app.error('请选择经营类型');
				// }
				if(!form.scene_type){
					return app.error('请选择场景类型');
				}
				if(!form.license_pic){
					return app.error('请上传营业执照')
				}
				if(!form.reg_name){
					return app.error('请填写商户名称')
				}
				if(!form.short_name){
					return app.error('请填写商户简称')
				}
				// if(!form.receipt_name){
				// 	return app.error('请填写小票名称')
				// }
				if(!form.license_code){
					return app.error('请填写统一信用代码')
				}
				
				
				if(!form.legal_cert_front_pic){
					return app.error('请上传法人身份证人像面')
				}
				if(!form.legal_cert_back_pic){
					return app.error('请上传法人身份证国徽面')
				}
				if(!form.legal_name){
					return app.error('请填写法人姓名')
				}
				if(!form.legal_cert_no){
					return app.error('请填写法人证件号码')
				}
				if(!form.contact_mobile_no){
					return app.error('请填写管理员手机号')
				}
				if(!app.isPhone(form.contact_mobile_no) ){
					return app.error('请填写正确的管理员手机号');
				}
				if(!form.contact_email){
					return app.error('请填写管理员电子邮箱')
				}
			
				if(!form.login_name){
					return app.error('请填写管理员账号，全局唯一')
				}
				
				if(!form.store_header_pic){
					return app.error('请上传店铺门头照')
				}
				if(!form.store_indoor_pic){
					return app.error('请上传店铺内景/工作区域照')
				}
				if(!form.store_cashier_desk_pic){
					return app.error('请上传店铺收银台/公司前台照')
				}
				//银行判断
				if(!form.card_type){
					return app.error('请选择银行账户类型')
				}
				if(!form.card_name){
					return app.error('请填写银行账户名')
				}
				if(!form.card_no){
					return app.error('请填写银行账号')
				}
				if(!form.card_code_name){
					return app.error('请选择银行开户地址')
				}
				if(form.card_type ==1 || form.card_type == 2 ){
					if(!form.cert_no){
						return app.error('请填写持卡人证件号码')
					}
					if(!form.settle_card_front_pic){
						return app.error('请上传银行卡卡号面')
					}
					if(!form.settle_cert_back_pic){
						return app.error('请上传持卡人身份证国徽面')
					}
					if(!form.settle_cert_front_pic){
						return app.error('请上传持卡人身份证人像面')
					}
				}
				if(form.card_type ==0){
					if(!form.reg_acct_pic){
						return app.error('请上传	开户许可证')
					}
				}
				if (that.sysset.xieyi_show && !that.isagree) {
				  that.showxieyi = true;
				  return false;
				}
				 form.cid = that.cids.join(',');
				 console.log(form,'formformformform');
				that.canSubmit = false;
				app.showLoading('提交中');
				app.post("ApiBusinessHuifuJinjian/apply", form, function(data) {
					app.showLoading(false);
					if (data.status == 1) {
							app.success(data.msg)
							setTimeout(function(){
								app.goto('tjbusinesslist','redirect');
							},1000)
					} else {
						that.canSubmit = true;
						app.error(data.msg);
					}
				});
				
			},
			
		}
	}
</script>
<style>
	page{position:relative;width:100%;height:100%}
	checkbox{transform: scale(0.6);}
	.flex-sb{display:flex;justify-content:space-between;align-items:center}
	.header{height:200rpx;position:absolute;top:0;width:100%;padding-top:70rpx;text-align:center;font-weight:bold;font-size:32rpx}
	.container{position:absolute;width:100%;top:100rpx;border-radius:16rpx;padding-bottom:100rpx}
	.box{background:#FFFFFF;border-radius:24rpx;padding:20rpx;width:92%;margin:0 4% 20rpx 4%}
	.content{line-height:40rpx;font-size:24rpx}
	.placeholder{font-size:24rpx;color:#BBBBBB}
	.form-item{margin-bottom:30rpx}
	.form-title{display:flex;font-size:32rpx;font-weight:bold;width:100%; border-bottom: 1px #f5f5f5 solid; height:88rpx; line-height:88rpx; overflow: hidden;}
	.form-title .strip{margin: 24rpx 10rpx;padding: 5rpx;}
	.form-label{height:70rpx;line-height:70rpx;margin-bottom:10rpx}
	.form-value{flex:1}
	.uploadbtn1{width:150rpx;height:150rpx}
	.picker-range{border:1rpx solid #F0F0F0;height:60rpx;line-height:60rpx;border-radius:6rpx;padding:0 10rpx}
	.imgbox{display:flex;align-items:center;flex-wrap:wrap}
	.imgbox .imgitem-pics{width:150rpx;height:150rpx;margin:8rpx;background:#F0F0F0;overflow: hidden;}
	.imgbox .imgitem-pics image{width:100%;height:100%}
	.form-value .form-select,.form-value input,.form-value .picker{font-size:24rpx;border-radius:8rpx;height:70rpx;line-height:70rpx;border:1rpx solid #f0f0f0;padding:0 10rpx;flex:1}
	.form-label .required{color:#ff2400;vertical-align: middle;margin-right: 5rpx;}
	.form-value .checkbox-lebel{margin-right: 35rpx;}
	.form-tips{font-size:24rpx;flex-shrink:0;color:#999;margin-top:15rpx}
	.form-opt{position:fixed;bottom:0;width:92%;left:4%;background:#F6F6F6;height:120rpx;display:flex;align-items:center;justify-content:space-between;font-size:24rpx;color:#333;z-index:10}
	.btn{text-align:center;border-radius:50rpx;color:#FFFFFF;flex:1;height:84rpx;line-height:84rpx}
	.form-select{display:flex;align-items:center;justify-content:space-between;overflow:hidden}
	.select-txt{white-space:nowrap;text-overflow:ellipsis;overflow:hidden;max-width:550rpx}
	.down{width:24rpx;height:24rpx;flex-shrink:0}
	.grey{color:#666}
	.layui-imgbox{margin-right:16rpx;margin-bottom:10rpx;font-size:24rpx;position: relative;}
	.layui-imgbox-img{display: block;width:150rpx;height:150rpx;padding:2px;border: #d3d3d3 1px solid;background-color: #f6f6f6;overflow:hidden}
	.layui-imgbox-img>image{max-width:100%;}
	.layui-imgbox-repeat{position: absolute;display: block;width:32rpx;height:32rpx;line-height:28rpx;right: 2px;bottom:2px;color:#999;font-size:30rpx;background:#fff}
	.branch-btn{line-height: 30px;padding: 2px 10px;font-size: 12px;border: 1px solid #e5e5e5;border-radius: 4px;margin:0 5px;}
	.branchlist{osition: absolute;
    top: 78px;
    width: 98%;
    left: 0;
    border: 1px solid #e5e5e5;
    background: #ffffff;
    z-index: 99;
    padding: 10px;
    background: #f9f9f9;
    max-height: 350rpx;
    overflow-y: scroll;
    font-size: 24rpx;
	}
	.branchitem{padding:7px 0;color: #222;cursor: pointer;}
	.clist-item{display:flex;border-bottom: 1px solid #f5f5f5;padding:20rpx 30rpx;}
	.radio{flex-shrink:0;width: 32rpx;height: 32rpx;background: #FFFFFF;border: 2rpx solid #BFBFBF;border-radius: 50%;margin-right:30rpx}
	.radio .radio-img{width:100%;height:100%;display:block}
	
	.form-label .shouquanmuban{font-size: 24rpx;color: royalblue;padding: 0 30rpx}
	.clist{font-size: 24rpx;
    border-radius: 8rpx;
    height: 70rpx;
    line-height: 70rpx;
    border: 1rpx solid #f0f0f0;
    padding: 0 10rpx;
    flex: 1;}
	.xieyi{margin-left:20rpx;color:#999;position:fixed;bottom:120rpx;width: 100%;background-color:#f6f6f6 ;z-index: 10;padding: 20rpx 0 10rpx 20rpx}
	.xieyibox{width:100%;height:100%;position:fixed;top:0;left:0;z-index:99;background:rgba(0,0,0,0.7)}
	.xieyibox-content{width:90%;margin:0 auto;height:80%;margin-top:20%;background:#fff;color:#333;padding:5px 10px 50px 10px;position:relative;border-radius:2px}
	
</style>