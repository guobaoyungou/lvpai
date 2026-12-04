<template>
<view :style="{position: 'relative',marginTop:params.margin_y*2.2 + 'rpx'}">
	<!-- 此页面有两种风格样式选择，大部分内容需要修改两次，请注意 -->
	<view v-if="params.style==1" :style="'background: linear-gradient(180deg, '+t('color1')+' 0%, rgba('+t('color1rgb')+',0) 100%);'">
		<view class="dp-userinfo" :style="{background:'url('+params.bgimg+') no-repeat',backgroundSize:'cover',margin:0+'rpx '+(params.margin_x*2.2)+'rpx',padding:(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx '+'0rpx'}">
			<view class="banner" :style="{marginTop:usercenterNavigationCustom == 0 ? '120rpx':NavigationCustomTop + 10 +'px'}">
				<view class='info'>
					<view class="f1">
						<view class="flex-y-center">
							<image :src="data.userinfo.headimg" background-size="cover" class="headimg" @tap="gotoSet"/>
							<view v-if="params.realnameVerifyShow == 1" @tap="goto" data-url="/pagesExt/my/setrealname">
								<text class="tag-gray" v-if="data.userinfo.realname_status != 1">未实名</text>
								<text class="tag-renzheng" v-if="data.userinfo.realname_status == 1">实名认证</text>
							</view>
							<view v-if="data.userinfo && data.userinfo.lock_mendian">
								<text class="tag-gray">所属{{t('门店')}}：{{data.userinfo.lock_mendian}}</text>
							</view>
						</view>
						<view class="flex-y-center" :style="{flexWrap: (data.userinfo.tag_name && params.tagshow==1) ? 'wrap' : 'nowrap'}">
							<view class="nickname" @tap="gotoSet">{{data.userinfo.nickname}}</view>
							<text v-if="params.midshow=='1' && data.userinfo.id > 0" style="font-size:26rpx;padding-left:10rpx">(ID:{{data.userinfo.id}})</text>
							<view class="user-level" @tap="openLevelup" data-levelid="" v-if="params.levelshow==1">
								<image class="level-img" :src="data.userlevel.icon" v-if="data.userlevel.icon"/>
								<view class="level-name">{{data.userlevel.name}}</view>
							</view>
							<view class="user-level" v-for="(item, index) in data.userlevelList" :key="index" @tap="openLevelup" :data-levelid="item.id" v-if="params.levelshow==1">
								<image class="level-img" :src='item.icon' v-if="item.icon"/>
								<view class="level-name">{{item.name}}</view>
							</view>
							<view class="user-level" v-for="(item, index) in data.userinfo.tag_name" v-if="data.userinfo.tag_name && params.tagshow==1">
								<text class="level-name" style="padding: 0 20rpx;">{{item}}</text>
							</view>
							<view class="usermid" style="margin-left:10rpx;font-size:24rpx;color:#999" v-if="data.userlevel.can_agent > 0 && data.sysset.reg_invite_code!='0' && data.sysset.reg_invite_code_type==1 && data.userinfo.id > 0">邀请码：<text user-select="true" selectable="true">{{data.userinfo.yqcode}}</text></view>
						</view>
						<view class="flex" v-if="data.userinfo && data.userinfo.show_commission_max">
							<text class="tag-renzheng">{{t('佣金上限')}}:{{data.userinfo.remain_commission_max}}</text>
						</view>
						<view class="flex" v-if="data.userinfo.fuwu_name && params.fuwushow==1">
							<text class="tag-renzheng">{{t('服务中心')}}:{{data.userinfo.fuwu_name}}</text>
						</view>
					</view>
					<block v-if="platform=='wx'">
						<view class="usercard" v-if="params.cardshow==1 && data.userinfo.card_code" @tap="opencard" :data-card_id="data.userinfo.card_id" :data-card_code="data.userinfo.card_code"><image class="img" :src="pre_url+'/static/img/ico-card2.png'"/><text class="txt">会员卡</text></view>
						<view class="usercard" v-if="params.cardshow==1 && !data.userinfo.card_code" @tap="addmembercard" :data-card_id="data.card_id"><image class="img" :src="pre_url+'/static/img/ico-card2.png'"/><text class="txt">会员卡</text></view>
					</block>
					<block v-if="platform=='mp'">
						<view class="usercard" v-if="params.cardshow==1 && data.userinfo.card_code" @tap="opencard" :data-card_id="data.userinfo.card_id" :data-card_code="data.userinfo.card_code"><image class="img" :src="pre_url+'/static/img/ico-card2.png'"/><text class="txt">会员卡</text></view>
						<view class="usercard" v-if="params.cardshow==1 && !data.userinfo.card_code" @tap="goto" :data-url="data.card_returl"><image class="img" :src="pre_url+'/static/img/ico-card2.png'"/><text class="txt">会员卡</text></view>
					</block>
				</view>
				<view ref="custom_field1" :class="tabFlex?'custom_field_flex':'custom_field'">
					<view v-for="item in data.userinfo.moneyList" :key="item.key" class='item' :data-url='item.url' @tap='goto'>
						<text class='t2'>{{item.value}}</text>
						<text class="t1">{{item.name}}</text>
					</view>
				</view>
				<view class="custom_field" v-if="data.userinfo.othermoney_status==1">
					<view v-for="item in data.userinfo.otherMoneyList" :key="item.key" class='item-style2' :data-url='item.url' @tap='goto' style="margin-right:0">
						<text class='t2'>{{item.value}}</text>
						<text class="t1">{{item.name}}</text>
					</view>
				</view>
				<block v-if="data.parent_show">
					<view class="parent" v-if="data.parent" :style="'background: rgba('+t('color1rgb')+',10%);'">
							<view class="f1">
								<image class="parentimg" :src="data.parent.headimg"></image>
								<view class="parentimg-tag" :style="'background: rgba('+t('color1rgb')+',100%);'">{{t('推荐人')}}</view>
							</view>
							<view class="f2 flex1">
								<view class="nick">{{data.parent.nickname}}</view>
								<view class="nick" v-if="data.parent && data.parent.weixin" @tap="copy" :data-text="data.parent.weixin">微信号：{{data.parent.weixin}}<image :src="pre_url+'/static/img/copy.png'" class="copyicon"></image></view>
							</view>
							<view class="f3" v-if="data.parent && data.parent.tel" @tap="goto" :data-url="'tel::'+data.parent.tel"><image :src="pre_url+'/static/img/tel2.png'" class="handle-img"></image></view>
					</view>
					<view class="parent" v-else :style="'background: rgba('+t('color1rgb')+',10%);'">
						<image class="f1 parentimg" :src="data.sysset.logo"/>
						<view class="f2 flex1">
							<view class="nick">{{data.sysset.name}}</view>
							<view class="nick">{{data.sysset.tel}}</view>
						</view>
						<view class="f3" @tap="goto" :data-url="'tel::'+data.sysset.tel"><image :src="pre_url+'/static/img/tel2.png'" class="handle-img"></image></view>
					</view>
				</block>
				<!-- 绑定手机号 提示-->
				<block v-if="data.userinfo.binding_tel">
					<view class="binding-tel flex-y-center flex-bt" :style="'background: rgba('+t('color1rgb')+',10%);'">
						<view :style="{color:t('color1')}">为了更好的服务，请绑定手机号</view>
						<view class="binding-btn" :style="'background: rgba('+t('color1rgb')+',100%);'" @tap="goto" :data-url="'/pagesExt/my/settel'">去绑定</view>
					</view>
				</block>
				<!-- 绑定手机号 提示 end -->
			</view>
			<block v-if="params.seticonsize && params.seticonsize>0">
					<view class="userset usersetl" @tap="goto" data-url="/pagesA/my/memberCode" v-if="params.membercodeshow=='1' && data.userinfo.id" 
					:style="{right:usercenterNavigationCustom == 0 ? params.seticonsize*2.2*2.8+'rpx' : (Number(navigationMenu.width) + Number(params.seticonsize) + Number(params.seticonsize)+10) +'px',top: navigationMenu.top + 'px'}">
							<image :src="pre_url+'/static/img/qrcode.png'" class="img" :style="'width:'+params.seticonsize*2.2+'rpx'"/>
					</view>
					<view class="userset" @tap="goto" data-url="/pagesExt/my/set" v-if="params.seticonshow!=='0' && data.userinfo.id"
					:style="{right:usercenterNavigationCustom == 0 ? params.seticonsize*2.2+'rpx' : (Number(navigationMenu.width) + Number(params.seticonsize)) +'px',top: navigationMenu.top + 'px'}">
							<image :src="params.seticon?params.seticon:pre_url+'/static/img/set.png'" class="img" :style="'width:'+params.seticonsize*2.2+'rpx;height:'+params.seticonsize*2.2+'rpx'"/>
					</view>
			</block>
			<block v-else>
			    <view class="userset" v-if="params.seticonshow!=='0' && data.userinfo.id" @tap="goto" data-url="/pagesExt/my/set">
			        <image :src="params.seticon?params.seticon:pre_url+'/static/img/set.png'" class="img"/>
			    </view>
			</block>
		</view>
	</view>
	
	<view v-if="params.style==2" :style="'background: linear-gradient(45deg,'+t('color1')+' 0%, rgba('+t('color1rgb')+',0.8) 100%);'" style="width:100%;position: absolute;top: 0">
		<view class="dp-userinfo2" :style="{background:'url('+params.bgimg+') no-repeat',backgroundSize:'cover',margin:(0*2.2)+'rpx '+(params.margin_x*2.2)+'rpx',padding:(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx',height:data.userinfo.othermoney_status == 1?'600rpx':'490rpx'}"></view>
	</view>
	<view class="dp-userinfo2" v-if="params.style==2" :style="{margin:(0*2.2)+'rpx '+(params.margin_x*2.2)+'rpx',padding:(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx',height:'auto'}">
		<view class="info">
			<image class="headimg" :src="data.userinfo.headimg" @tap="gotoSet"/>
			<view class="nickname">
				<view class="nick" @tap="gotoSet">{{data.userinfo.nickname}}</view>
				<view v-if="params.realnameVerifyShow == 1" @tap="goto" data-url="/pagesExt/my/setrealname">
					<text class="tag-gray" v-if="data.userinfo.realname_status != 1">未实名</text>
					<text class="tag-renzheng" v-if="data.userinfo.realname_status == 1">实名认证</text>
				</view>
				<view v-if="data.userinfo && data.userinfo.lock_mendian">
					<text class="tag-gray">所属{{t('门店')}}：{{data.userinfo.lock_mendian}}</text>
				</view>
				<view :style="{display: 'flex',flexWrap: (data.userinfo.tag_name && params.tagshow==1) ? 'wrap' : 'nowrap'}" v-if="params.levelshow==1 || (data.userinfo.tag_name && params.tagshow==1)">
					<block v-if="params.levelshow==1">
						<view class="user-level" @tap="openLevelup" data-levelid="">
							<image class="level-img" :src='data.userlevel.icon' v-if="data.userlevel.icon"/>
							<view class="level-name">{{data.userlevel.name}}</view>
						</view>
						<view class="user-level" v-for="(item, index) in data.userlevelList" :key="index" @tap="openLevelup" :data-levelid="item.id">
							<image class="level-img" :src='item.icon' v-if="item.icon"/>
							<view class="level-name">{{item.name}}</view>
						</view>
					</block>
					<view class="user-level" v-for="(item, index) in data.userinfo.tag_name" v-if="data.userinfo.tag_name && params.tagshow==1">
						<view class="level-name">{{item}}</view>
					</view>
				</view>
		
				<view class="usermid" v-if="params.midshow=='1' && data.userinfo.id > 0">会员ID：<text user-select="true" selectable="true">{{data.userinfo.id}}</text></view>
				<view class="usermid" v-if="data.userlevel.can_agent > 0 && data.sysset.reg_invite_code!='0' && data.sysset.reg_invite_code_type==1 && data.userinfo.id > 0">邀请码：<text user-select="true" selectable="true">{{data.userinfo.yqcode}}</text></view>
				<view class="flex" v-if="data.userinfo && data.userinfo.show_commission_max">
					<text class="tag-renzheng">{{t('佣金上限')}}：{{data.userinfo.remain_commission_max}}</text>
				</view>
				<view class="flex" v-if="data.userinfo.fuwu_name && params.fuwushow==1">
					<text class="tag-renzheng">{{t('服务中心')}}：{{data.userinfo.fuwu_name}}</text>
				</view>
			</view>
      <image class="level-img" v-if="data.userinfo.tag_pic" style="width:100rpx;height: 40rpx;margin-top: 15rpx" :src='data.userinfo.tag_pic'/>
			<view class="ktnum" v-if="params.ktnumshow=='1'" style="display: flex; position: absolute; right: 30rpx; top:30%;color:#ffff; " >开团次数：<text style="font-size: 24rpx;line-height: 40rpx;" >{{data.userinfo.ktnum}}</text></view>
		</view>
    <view class="custom_field" style="margin-top:2rpx;padding:0;padding-left:168rpx;font-size: 24rpx;color:rgba(255,255,255,0.8)" v-if="data.userinfo.agentarea">{{data.userinfo.agentarea}}</view>
		<view class="custom_field">
			<view v-for="item in data.userinfo.moneyList" :key="item.key" class='item-style2' :data-url='item.url' @tap='goto'>
				<text class='t2'>{{item.value}}</text>
				<text class="t1">{{item.name}}</text>
			</view>
		</view>
		<view class="custom_field" v-if="data.userinfo.othermoney_status==1">
			<view v-for="item in data.userinfo.otherMoneyList" :key="item.key" class='item-style2' :data-url='item.url' @tap='goto' style="margin-right:0">
				<text class='t2'>{{item.value}}</text>
				<text class="t1">{{item.name}}</text>
			</view>
		</view>
		<block v-if="params.seticonsize && params.seticonsize>0 ">
				<view class="userset usersetl"
				 @tap="goto" data-url="/pagesA/my/memberCode" v-if="params.membercodeshow=='1' && data.userinfo.id" :style="'right:'+params.seticonsize*2.2*2.8+'rpx;top:' + NavigationCustomTop + 'px'">
						<image :src="pre_url+'/static/img/qrcode.png'" class="img" :style="'width:'+params.seticonsize*2.2+'rpx;height:'+params.seticonsize*2.2+'rpx'"/>
				</view>
				<view class="userset" @tap="goto" data-url="/pagesExt/my/set" v-if="params.seticonshow!=='0' && data.userinfo.id" :style="'right:'+params.seticonsize*2.2+'rpx;top:' + NavigationCustomTop + 'px'">
						<image :src="params.seticon?params.seticon:pre_url+'/static/img/set.png'" class="img" :style="'width:'+params.seticonsize*2.2+'rpx;height:'+params.seticonsize*2.2+'rpx'"/>
				</view>
		</block>
		<block v-else>
				<view class="userset" @tap="goto" data-url="/pagesExt/my/set" v-if="params.seticonshow!=='0' && data.userinfo.id">
						<image :src="params.seticon?params.seticon:pre_url+'/static/img/set.png'" class="img"/>
				</view>
		</block>
	        
		<block v-if="platform=='wx'">
			<view class="usercard" :style="{top:usercenterNavigationCustom == 0 ? '140rpx':NavigationCustomTop + 28 +'px'}" v-if="params.cardshow==1 && data.userinfo.card_code" @tap="opencard" :data-card_id="data.userinfo.card_id" :data-card_code="data.userinfo.card_code"><image class="img" :src="pre_url+'/static/img/ico-card2.png'"/><text class="txt">会员卡</text></view>
			<view class="usercard" :style="{top:usercenterNavigationCustom == 0 ? '140rpx':NavigationCustomTop + 28 +'px'}" v-if="params.cardshow==1 && !data.userinfo.card_code" @tap="addmembercard" :data-card_id="data.card_id"><image class="img" :src="pre_url+'/static/img/ico-card2.png'"/><text class="txt">会员卡</text></view>
		</block>
		<block v-if="platform=='mp'">
			<view class="usercard" v-if="params.cardshow==1 && data.userinfo.card_code" @tap="opencard" :data-card_id="data.userinfo.card_id" :data-card_code="data.userinfo.card_code"><image class="img" :src="pre_url+'/static/img/ico-card2.png'"/><text class="txt">会员卡</text></view>
			<view class="usercard" v-if="params.cardshow==1 && !data.userinfo.card_code" @tap="goto" :data-url="data.card_returl"><image class="img" :src="pre_url+'/static/img/ico-card2.png'"/><text class="txt">会员卡</text></view>
		</block>
	</view>
	<view class="dp-userinfo-order" v-if="params.style==2 && data.parent_show" :style="{'margin':(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx'}">
		<view class="parent" v-if="data.parent">
				<view class="f1">
					<image class="parentimg" :src="data.parent.headimg"></image>
					<view class="parentimg-tag" :style="'background: rgba('+t('color1rgb')+',100%);'">{{t('推荐人')}}</view>
				</view>
				<view class="f2 flex1">
					<view class="nick">{{data.parent.nickname}}</view>
					<view class="nick" v-if="data.parent && data.parent.weixin" @tap="copy" :data-text="data.parent.weixin">微信号：{{data.parent.weixin}}<image :src="pre_url+'/static/img/copy.png'" class="copyicon"></image></view>
				</view>
				<view class="f3" v-if="data.parent && data.parent.tel" @tap="goto" :data-url="'tel::'+data.parent.tel"><image :src="pre_url+'/static/img/tel2.png'" class="handle-img"></image></view>
		</view>
		<view class="parent" v-else>
			<image class="f1 parentimg" :src="data.sysset.logo"/>
			<view class="f2 flex1">
				<view class="nick">{{data.sysset.name}}</view>
				<view class="nick">{{data.sysset.tel}}</view>
			</view>
			<view class="f3" @tap="goto" :data-url="'tel::'+data.sysset.tel"><image :src="pre_url+'/static/img/tel2.png'" class="handle-img"></image></view>
		</view>
	</view>
	<!-- 绑定手机号 提示 -->
	<view class="dp-userinfo-order" v-if="params.style==2 && data.userinfo.binding_tel " :style="{'margin':(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx'}">
		<view class="binding-tel flex-y-center flex-bt"  style="padding: 20rpx 0;">
			<view :style="{color:t('color1')}">为了更好的服务，请绑定手机号</view>
			<view class="binding-btn" :style="'background: rgba('+t('color1rgb')+',100%);'" @tap="goto" :data-url="'/pagesExt/my/settel'">去绑定</view>
		</view>
	</view>
	<!-- 绑定手机号 提示 end -->
	
	<view class="dp-userinfo-order" :style="{'margin':((params.padding_y*2.2) || 20)+'rpx '+(params.padding_x*2.2)+'rpx','marginTop':((params.style==2 && !data.parent_show && data.userinfo.othermoney_status !=1) ? '20rpx':((params.padding_y*2.2) || 20)+'rpx ')}" v-if="params.ordershow==1 && (!params.showtype || params.showtype == 0)">
		<view class="head">
			<text class="f1">我的订单</text>
			<view class="f2" @tap="goto" data-url="/pagesExt/order/orderlist"><text>查看全部订单</text><image :src="pre_url+'/static/img/arrowright.png'" class="image"/></view>
		</view>
		<view class="content">
			<!-- 我的作品（AI照相馆）：iconfont 无作品类图标，用 image 形式与自定义订单区图标规格对齐；tab=mine 深链直达 H5「我的作品」分段 -->
			<view class="item" @tap="goto" :data-url="'url::' + pre_url + '/h5/photo/index.html?tab=mine'">
				<view class="image-view"><image :src="pre_url+'/static/imgsrc/wozuopin.png'"></image></view>
				<text class="t3">我的作品</text>
			</view>
			<block v-for="(item,index) in myOrderList" :key="index">
				<view class="item" @tap="goto" :data-url="index === 4 ? '/pagesExt/order/refundlist' : `/pagesExt/order/orderlist?st=${index}`">
					<text :class="[`iconfont`,item.iconType]" :style="{color:t('color1')}"></text>
					<view class="t2" v-if="data.orderinfo[`count${index}`] > 0">{{data.orderinfo[`count${index}`]}}</view>
					<text class="t3">{{item.title}}</text>
				</view>
			</block>
      <view class="item" v-if="data.orderinfo.transfer_order_parent_check" @tap="goto" data-url="/pagesC/transferorderparent/orderlist">
        <text class="iconfont icondaifahuo" :style="{color:t('color1')}"></text>
        <view class="t2" v-if="data.orderinfo.count5>0">{{data.orderinfo.count5}}</view>
        <text class="t3">审核订单</text>
      </view>
		</view>
	</view>
	<!-- 会员码 -->
	<view class="dp-userinfo-order member-barcode-box" v-if="params.memberbarcodeshow && params.memberbarcodeshow == 1 && data.userinfo.member_barcode_img" :style="{'margin':(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx'}">
		<view class="member-barcode-title" :style="{color:t('color1')}">{{t('会员')}}码付款</view>
		<image :src="data.userinfo.member_barcode_img" class="member-barcode-img" mode="heightFix"></image>
		<view class="member-barcode-text">{{data.userinfo.member_code}}</view>
	</view>
	<!-- end 会员码 -->
	<view class="dp-userinfo-order" :style="{'margin':((params.padding_y*2.2) || 20)+'rpx '+(params.padding_x*2.2)+'rpx','marginTop':((params.style==2 && !data.parent_show && data.userinfo.othermoney_status !=1) ? '20rpx':((params.padding_y*2.2) || 20)+'rpx ')}"
	v-if="params.ordershow==1 && params.showtype == 1">
		<view class="head">
			<text class="f1">{{params.ordertitle}}</text>
			<view class="f2" @tap="goto" data-url="/pagesExt/order/orderlist"><text>查看全部订单</text><image :src="pre_url+'/static/img/arrowright.png'" class="image"/></view>
		</view>
		<view class="content">
			 <view class="item" v-for="(item,index) in params.orderData" @click="optionJump(item.type)" v-if="item.show != 0">
					<view class="image-view">
						<image :src="item.imgurl"></image>
					</view>
					<view class="t2" v-if="item.num>0">{{item.num}}</view>
					<text class="t3">{{item.text}}</text>
			 </view>
		</view>
	</view>
	
	<view class="dp-userinfo-order" :style="{'margin':(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx','marginTop':(params.padding_y == 0 || params.padding_y > 10 ? '20rpx':(params.padding_y*2.2)+'rpx')}" v-if="params.scoreshopordershow==1">
		<view class="head">
			<text class="f1">{{t('积分')}}兑换订单</text>
			<view class="f2" @tap="goto" data-url="/activity/scoreshop/orderlist"><text>查看全部订单</text><image :src="pre_url+'/static/img/arrowright.png'" class="image"/></view>
		</view>
		<view class="content">
			<block v-for="(item,index) in exchangeOrderList" :key="index">
				<view class="item" @tap="goto" :data-url="`/activity/scoreshop/orderlist?st=${index}`">
					<text :class="[`iconfont`,item.iconType]" :style="{color:t('color1')}"></text>
					<view class="t2" v-if="data.scoreshoporder[`count${index}`] > 0">{{data.scoreshoporder[`count${index}`]}}</view>
					<text class="t3">{{item.title}}</text>
				</view>
			</block>
			 <view class="item" @tap="goto" data-url="/activity/scoreshop/orderlist?st=10" v-if="params.scoreshowrefund == 1">
					<text class="iconfont icontuikuandingdan" :style="{color:t('color1')}"></text>
					<view class="t2" v-if="data.scoreshoporder.count4>0">{{data.scoreshoporder.count4}}</view>
					<text class="t3">退款/售后</text>
			 </view>
		</view>
	</view>

	<view class="task_list" :style="{'margin':(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx;'+ (params.padding_y == 0 || params.padding_y > 10 ? 'margin-top:20rpx':'')}" v-if="platform=='wx' && data.sysset.task_banner" @click="totaskbanner">
		<view class="item" @tap="goto" data-url="moneylog">
			<view class="f1"><image :src="pre_url+'/static/img/task_banner.png'"></image></view>
			<view class="f2">广告任务</view>
			<text class="f3">余量{{sy_count !=''?sy_count:data.sysset.sy_count}}次</text>
			<image :src="pre_url+'/static/img/arrowright.png'" class="f4"></image>
		</view>
	</view>
	<loading v-if="loading"></loading>
</view>
</template>
<script>
	let videoAd = null;
	var app = getApp();
	export default {
		data(){
			return {
				textset:app.globalData.textset,
				platform:app.globalData.platform,
				pre_url:app.globalData.pre_url,
				task_banner:false,
				loading: false,
				choujiang_id:0,
				sy_count:'',
				videoAd:'',
				tabFlex:false,
				custom_field:false,
				NavigationCustomTop:'20',
				usercenterNavigationCustom:0,
				navigationMenu:{},
				myOrderList:[
					{title:'待付款',iconType:'icondaifukuan'},
					{title:'待发货',iconType:'icondaifahuo'},
					{title:'待收货',iconType:'icondaishouhuo'},
					{title:'已完成',iconType:'iconyiwancheng'},
					{title:'退款/售后',iconType:'icondaifahuo'}
				],
				exchangeOrderList:[
					{title:'待付款',iconType:'icondaifukuan'},
					{title:'待发货',iconType:'icondaifahuo'},
					{title:'待收货',iconType:'icondaishouhuo'},
					{title:'已完成',iconType:'iconyiwancheng'},
				]
			}
		},
		props: {
			params:{},
			data:{}
		},
		mounted() {
			// #ifdef MP-WEIXIN
			this.usercenterNavigationCustom = app.globalData.usercenterNavigationCustom;
			if(app.globalData.usercenterNavigationCustom != 0){
				this.navigationMenu = wx.getMenuButtonBoundingClientRect();
				this.NavigationCustomTop = this.navigationMenu.height + this.navigationMenu.top;
			}
			// #endif
			// #ifndef H5
			let arr = [];
			if(this.params.moneyshow == 1) arr.push(true);
			if(this.params.commissionshow == 1 && this.data.userlevel && this.data.userlevel.can_agent>0) arr.push(true);
			if(this.params.scoreshow == 1) arr.push(true);
			if(this.params.bscoreshow == 1) arr.push(true);
			if(this.params.couponshow == 1) arr.push(true);
			if(this.params.fuchimoneyshow == 1) arr.push(true);
			if(this.data.userinfo.gongxian >= 0) arr.push(true);
			if(this.params.bonuspoolshow == 1) arr.push(true);
			if(this.params.xiaofeishow == 1) arr.push(true);
			if(this.params.overdraftmoneyshow == 1) arr.push(true);
			if(this.params.formshow == 1) arr.push(true);
			if(this.params.fhcopiesshow == 1) arr.push(true);
			if(arr.length < 4){
				this.tabFlex = false
			}else{
				this.tabFlex = true
			}
			// #endif
			// #ifdef H5
			if(this.params.style == 1){
				const tabNum = this.$refs.custom_field1.$children.length;
				if(tabNum<4){
					this.tabFlex = false
				}else{
					this.tabFlex = true
				}
			}
			// #endif
		},
		methods:{
			optionJump(type){
				let url = '';
				switch (type){
					case 'daifukuan':
					url = '/pagesExt/order/orderlist?st=0'
					break;
					case 'daifahuo':
					url = '/pagesExt/order/orderlist?st=1'
					break;
					case 'daishouhuo':
					url = '/pagesExt/order/orderlist?st=2'
					break;
					case 'wancheng':
					url = '/pagesExt/order/orderlist?st=3'
					break;
					case 'tuikuan':
					url = '/pagesExt/order/refundlist'
					break;
					case 'myworks':
					url = 'url::' + this.pre_url + '/h5/photo/index.html?tab=mine'
					break;
				}
				app.goto(url)
			},
			openLevelup:function(e){
				var levelid = e.currentTarget.dataset.levelid
				if(parseInt(this.params.levelclick) !== 0){
					app.goto('/pagesD/my/levelinfo?id='+levelid)
				}
			},
			opencard:function(e){
				var cardId = e.currentTarget.dataset.card_id
				var code = e.currentTarget.dataset.card_code
				if(app.globalData.platform == 'mp') {
					var jweixin = require('jweixin-module');
					jweixin.openCard({
						cardList: [{
							cardId: cardId,
							code: code
						}],
						success:function(res) { }
					})
				} else {
					wx.openCard({
						cardList: [{
							cardId: cardId,
							code: code
						}],
						success:function(res) { }
					})
				}
				
			},
			//领取微信会员卡
			addmembercard:function(e){
				var cardId = e.currentTarget.dataset.card_id
				app.post('ApiCoupon/getmembercardparam',{card_id:cardId},function(res){
					if(res.status==0){
						app.alert(res.msg);
						return;
					}
					wx.navigateToMiniProgram({
						appId: 'wxeb490c6f9b154ef9', // 固定为此appid，不可改动
						extraData: res.extraData, // 包括encrypt_card_id outer_str biz三个字段，须从step3中获得的链接中获取参数
						success: function() {},
						fail: function() {},
						complete: function() {}
					})
				})
			},
			weixinlogin:function(){
				var that = this;
				if(that.data.userinfo.nickname != '登录/注册' || that.data.userinfo.id != 0) return; // 判断当前登录状态
				if(app.globalData.platform == 'wx' || app.globalData.platform == 'mp'){
					app.showLoading();
					app.authlogin(function(res){
						if (res.status == 1) {
							app.showLoading(false);
							app.success(res.msg);
							var pages = getCurrentPages(); //获取加载的页面
							var currentPage = pages[pages.length - 1]; //获取当前页面的对象
							currentPage.$vm.getdata();
						} else {
							app.showLoading(false);
              that.gotoLogin();return;//后台有设置的强制事件，插件无法处理，直接跳转登录页面
							//app.error(res.msg);
						}
					});
				}else{
          that.gotoLogin();return;//后台有设置的强制事件，插件无法处理，直接跳转登录页面
        }
			},
			gotoLogin:function(){
				var that = this;
				if(that.data.userinfo.nickname != '登录/注册' || that.data.userinfo.id != 0) return; // 判断当前登录状态
				app.goto('/pagesM/index/login');
			},
      //点击头像/昵称打开个人设置
      gotoSet:function(){
        var that = this;
        if(that.data.userinfo.nickname != '登录/注册' || that.data.userinfo.id != 0) {// 判断当前登录状态
          if(parseInt(that.params.openSelfSet) == 1){
            app.goto('/pagesExt/my/set');
          }
        }else {
          that.gotoLogin();return;
        }
      },
			
			totaskbanner(){
				var that = this;
				//if(!that.videoAd){
				//	that.getdata();
				//}
				app.post('ApiTaskBanner/getStatus', {}, function(data) {
					if(data.status ==1){
						if (app.globalData.platform == 'wx' && that.data.sysset.rewardedvideoad && wx.createRewardedVideoAd) {
							app.showLoading();
							if(!app.globalData.rewardedVideoAd[that.data.sysset.rewardedvideoad]){
								app.globalData.rewardedVideoAd[that.data.sysset.rewardedvideoad] = wx.createRewardedVideoAd({ adUnitId: that.data.sysset.rewardedvideoad});
							}
							var rewardedVideoAd = app.globalData.rewardedVideoAd[that.data.sysset.rewardedvideoad];
							rewardedVideoAd.load().then(() => {app.showLoading(false);rewardedVideoAd.show();}).catch(err => { app.alert('加载失败');});
							rewardedVideoAd.onError((err) => {
								app.showLoading(false);
								//app.alert(err.errMsg);
								console.log('onError event emit', err)
								rewardedVideoAd.offLoad()
								rewardedVideoAd.offClose();
							});
							rewardedVideoAd.onClose(res => {
								app.globalData.rewardedVideoAd[that.data.sysset.rewardedvideoad] = null;
								if (res && res.isEnded) {
									that.toAddRecord();
								} else {
									console.log('播放中途退出，不下发奖励');
								}
								rewardedVideoAd.offLoad()
								rewardedVideoAd.offClose();
							});
						}else{
							return;
						}
					}else if(data.status ==233){
						that.choujiang_id = data.choujiang_id;
						app.confirm('您可以进行抽奖活动，是否继续?', function () {
							that.loading = true;
							app.post('ApiTaskBanner/setChoujiangStatus', {}, function (data) {
								that.loading = false;
								app.goto('/activity/xydzp/index?id='+that.choujiang_id);
							});
						})
					}else{
						app.error(data.msg);
						return;
					}
				})
			},
			toAddRecord(){
				var that = this;
				that.loading = true;
				app.post('ApiTaskBanner/addRecord', {}, function(data) {
					that.loading = false;
					var pages = getCurrentPages(); //获取加载的页面
					var currentPage = pages[pages.length - 1]; //获取当前页面的对象
					currentPage.$vm.getdata();
					if(data.status ==233){	
						that.sy_count = data.sy_count;
						that.choujiang_id = data.choujiang_id;
						app.confirm('您可以进行抽奖活动，是否继续?', function () {
							that.loading = true;
							app.post('ApiTaskBanner/setChoujiangStatus', {}, function (data) {
								that.loading = false;
								app.goto('/activity/xydzp/index?id='+that.choujiang_id);
							});
						})
					}else if(data.status ==1){
						that.sy_count = data.sy_count;
						app.success(data.msg);
					}else{
						app.error(data.msg);
						return;
					}
					
				});
				
			},
		}
	}
</script>
<style>
.dp-userinfo{position:relative;overflow: hidden;}
.dp-userinfo .banner{width:100%;margin-top:120rpx;border-radius:16rpx;background:#fff;padding:0 20rpx 10rpx;color:#333;position:relative;}
.dp-userinfo .banner .info{display:flex;align-items:flex-end}
.dp-userinfo .banner .info .f1{display:flex;flex-direction:column;}
.dp-userinfo .banner .headimg{ margin-top:-60rpx;width:148rpx;height:148rpx;border-radius:50%;margin-right:20rpx;border:3px solid #eee;}
.dp-userinfo .banner .info{margin-left:20rpx;display:flex;flex:auto;}
.dp-userinfo .banner .info .nickname{ min-width:140rpx;text-align:center;height:80rpx;line-height:80rpx;font-size:34rpx;font-weight:bold;max-width: 300rpx;overflow: hidden;white-space: nowrap;}
.dp-userinfo .banner .getbtn{ width:120rpx;height:44rpx;padding:0 3px;line-height:44rpx;font-size: 24rpx;background: #09BB07;color:#fff;position: absolute;top:76rpx;left:10rpx;}
.dp-userinfo .banner .user-level{margin-left:5px;color:#b48b36;background-color:#ffefd4;margin-top:2px;width:auto;height:36rpx;border-radius:18rpx;display: flex;align-items: center;}
.dp-userinfo .banner .user-level .level-img{width:32rpx;height:32rpx;margin-right:3px;border-radius:50%;margin: 0rpx 10rpx;}
.dp-userinfo .banner .user-level .level-name{font-size:24rpx;max-width: 200rpx;white-space: nowrap;padding-right: 10rpx;}
.dp-userinfo .banner .user-level image{border-radius:50%;}
.dp-userinfo .banner .usercard{position:absolute;right:32rpx;top:28rpx;width:160rpx;height:60rpx;text-align:center;border:1px solid #FFB2B2;border-radius:8rpx;color:#FC4343;font-size:24rpx;font-weight:bold;display:flex;align-items:center;justify-content:center}
.dp-userinfo .banner .usercard .img{width:30rpx;height:30rpx;margin-right:8rpx;padding-bottom:4rpx}

.dp-userinfo .custom_field{display:flex;width:100%;align-items:center;padding:16rpx 8rpx;background:#fff;}
.dp-userinfo .custom_field .item{flex:1;display:flex;flex-direction:column;justify-content:center;align-items:center;}
.dp-userinfo .custom_field_flex{display:flex;width:100%;align-items:center;padding:16rpx 8rpx;background:#fff;flex-wrap: wrap;}
.dp-userinfo .custom_field_flex .item{flex:1; display:flex;flex-direction:column;justify-content:center;text-align:center;width: auto;margin-bottom: 10rpx;margin-right: 10rpx;}

.dp-userinfo .item .t1{color:#666;font-size:26rpx;align-items:center;min-width: 140rpx;text-align: center;}
.dp-userinfo .item .t2{color:#111;font-weight:bold;font-size:36rpx;align-items:center;min-width: 140rpx;text-align: center;}

.dp-userinfo .userset{width:54rpx;height:54rpx;padding:10rpx;position:absolute;top:40rpx;right:30rpx}
.dp-userinfo .userset .img{width:100%;height:100%}

.dp-userinfo2{height:490rpx;display:flex;flex-direction:column;position:relative}
.dp-userinfo2 .info{display:flex;margin-top:60rpx;margin-left:40rpx}
.dp-userinfo2 .info .headimg{width:108rpx;height:108rpx;background:#fff;border:3rpx solid rgba(255,255,255,0.7);border-radius:50%}
.dp-userinfo2 .info .nickname{margin-left:20rpx;display:flex;flex-direction:column;justify-content:center}
.dp-userinfo2 .info .nickname .nick{font-size:36rpx;font-weight:bold;color:#fff;height:60rpx;line-height:60rpx;max-width:400rpx;overflow:hidden;margin-right:10rpx}
.dp-userinfo2 .info .nickname .desc{font-size:24rpx;color:rgba(255,255,255,0.6);height:40rpx;line-height:40rpx}
.dp-userinfo2 .info .nickname .user-level{color:rgba(255,255,255,0.6);margin-top:2px;width:auto;height:36rpx;border-radius:18rpx;padding:0 20rpx;display:flex;align-items:center}
.dp-userinfo2 .info .nickname .user-level .level-img{width:32rpx;height:32rpx;margin-right:3px;margin-left:-14rpx;border-radius:50%;}
.dp-userinfo2 .info .nickname .user-level .level-name{font-size:24rpx;}
.dp-userinfo2 .info .nickname .usermid{color:rgba(255,255,255,0.8);font-size:24rpx;}

.dp-userinfo2 .custom_field{display:flex;width:100%;align-items:center;padding:16rpx 8rpx;margin-top:20rpx;overflow-x: scroll;}
.dp-userinfo2 .custom_field .item-style2{display:flex;flex-direction:column;justify-content:center;align-items:center;flex:1;margin-right: 10rpx;}
.dp-userinfo2 .custom_field .item-style2 .t1{color:rgba(255,255,255,0.6);font-size:24rpx;margin-top:10rpx;min-width: 140rpx;text-align: center;}
.dp-userinfo2 .custom_field .item-style2 .t2{color:#FFFFFF;font-weight:bold;font-size:32rpx;}

.dp-userinfo2 .usercard{width:154rpx;height:54rpx;background:#fff;border-radius: 27rpx 0 0 27rpx;display:flex;align-items:center;padding-left:20rpx;position:absolute;top:140rpx;right:0}
.dp-userinfo2 .usercard .img{width:32rpx;height:32rpx;margin-right:6rpx}
.dp-userinfo2 .usercard .txt{color:#F4504C;font-size:24rpx;font-weight:bold}
.dp-userinfo2 .userset{width:54rpx;height:54rpx;padding:10rpx;position:absolute;top:40rpx;right:30rpx}
.dp-userinfo2 .userset .img{width:100%;height:100%}

.dp-userinfo-order{background:#fff;padding:0 20rpx;border-radius:16rpx;position: relative;}
.dp-userinfo-order .head{ display:flex;align-items:center;width:100%;padding:16rpx 0;}
.dp-userinfo-order .head .f1{flex:auto;font-size:30rpx;padding-left:16rpx;font-weight:bold;color:#333}
.dp-userinfo-order .head .f2{ display:flex;align-items:center;color:#999;width:auto;padding:10rpx 0;text-align:right;justify-content:flex-end}
.dp-userinfo-order .head .f2 .image{ width:30rpx;height:30rpx;}
.dp-userinfo-order .head .t3{ width:40rpx; height:40rpx;}
.dp-userinfo-order .content{ display:flex;width:100%;padding:0 0 10rpx 0;align-items:center;font-size:24rpx}
.dp-userinfo-order .content .item{padding:10rpx 0;flex:1;display:flex;flex-direction:column;align-items:center;position:relative}
.dp-userinfo-order .content .item .image{ width:50rpx;height:50rpx}
.dp-userinfo-order .content .item .iconfont{font-size:60rpx}
.dp-userinfo-order .content .item .t3{ padding-top:3px}
.dp-userinfo-order .content .item .t2{display:flex;align-items:center;justify-content:center;background: red;color: #fff;border-radius:50%;padding: 0 10rpx;position: absolute;top: 0px;right:20rpx;width:35rpx;height:35rpx;text-align:center;}

.dp-userinfo-order .content .item .image-view{width: 60rpx;height: 60rpx;}
.dp-userinfo-order .content .item .image-view image{width: 60rpx;height: 60rpx;}

.parent {padding:20rpx;border-radius:16rpx;justify-content: center;display:flex;align-items:center;font-size:24rpx; margin-bottom: 10rpx;}
.parent .parentimg{ width: 100rpx; height:100rpx; border-radius: 50%; z-index: 10;}
.parent .parentimg-tag { color: #fff; text-align: center; margin-top: -20rpx; z-index: 11; border-radius: 12rpx; padding: 2rpx 4rpx; position: relative; bottom: 2rpx;}
.parent .copyicon {width: 26rpx; height: 26rpx; margin-left: 8rpx; position: relative; top: 4rpx;}
.parent .f1 { position: relative;}
.parent .f2 { padding: 0 30rpx;}
.parent .handle-img {width: 60rpx; height: 60rpx;}
.parent .btn-box { padding: 20rpx 0;}
.parent button { padding: 0 40rpx; color: #fff; border-radius:20rpx; line-height: 60rpx;}

.tag-renzheng{color:#eeda65;background:#3a3a3a;border-radius: 8rpx;padding: 4rpx 8rpx;margin: 0 4rpx;font-size: 22rpx;}
.tag-gray{color:#fff;background:#999;border-radius: 8rpx;padding: 4rpx 8rpx;margin: 0 4rpx;font-size: 22rpx;}

.task_list{ background: #fff;padding:0 20rpx;font-size:30rpx;border-radius:16rpx;position: relative;}
.task_list .item{ height:100rpx;display:flex;align-items:center;border-bottom:1px solid #eee}
.task_list .item:last-child{border-bottom:0;}
.task_list .f1{width:50rpx;height:50rpx;line-height:50rpx;display:flex;align-items:center}
.task_list .f1 image{ width:44rpx;height:44rpx;}
.task_list .f1 span{ width:40rpx;height:40rpx;font-size:40rpx}
.task_list .f2{color:#222}
.task_list .f3{ color: #666;text-align:right;flex:1}
.task_list .f4{ width: 40rpx; height: 40rpx;}

.task_list .title-text{color: #fff;font-size: 30rpx;font-weight: 500;}
.task_list .item .icon-view{width: 55rpx;height: 55rpx;margin-right: 15rpx;}
.task_list .item .icon-view image{width: 100%;height: 100%;}
.task_list .data-num-view{flex: 1;justify-content: flex-end;text-align: right;}
.task_list .data-num-view .top-num-text{color: #fff;font-size: 30rpx;font-weight: 500;}
.task_list .data-num-view .bot-num-text{color: #ecdd36;font-size: 24rpx;}
.task_list .jiantou-icon{width: 45rpx; height: 45rpx;}
.member-barcode-box {text-align: center;padding: 20rpx;}
.member-barcode-img {height: 120rpx;max-width: 100%;margin:20rpx 0}

.binding-tel{width: 100%;border-radius: 20rpx;height: 80rpx;background-color: #fff;padding: 20rpx 20rpx;margin-bottom: 10rpx;}
.binding-tel .binding-btn{width: 100rpx;height: 50rpx;line-height: 50rpx; text-align: center;color: #fff;border-radius: 10rpx;font-size: 24rpx;}
</style>