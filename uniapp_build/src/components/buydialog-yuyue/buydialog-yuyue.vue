<template>
<view>
	<view v-if="isload">
		<view class="buydialog-mask" @tap="close"></view>
		<view class="buydialog" :class="menuindex>-1?'tabbarbot':''">
			<view class="close" @tap="close">
				<image :src="pre_url+'/static/img/close.png'" class="image"/>
			</view>
			<view class="title">
				<image :src="nowguige.pic || product.pic" class="img" @tap="previewImage" :data-url="nowguige.pic || product.pic"/>
				<view class="price" :style="{color:t('color1')}">￥{{nowguige.sell_price}} <text v-if="nowguige.market_price > nowguige.sell_price" class="t2">￥{{nowguige.market_price}}</text></view>
				<view class="choosename">已选规格: {{nowguige.name}}</view>
			</view>
			<view v-if="nowguige.balance_price" style="width:94%;margin:10rpx 3%;font-size:24rpx;" :style="{color:t('color1')}">首付款金额：{{nowguige.advance_price}}元，尾款金额：{{nowguige.balance_price}}元</view>
			<view style="max-height:50vh;overflow:scroll">
				<view v-for="(item, index) in guigedata" :key="index" class="guigelist flex-col">
					<view class="name">{{item.title}}</view>
					<view class="item flex flex-y-center">
						<block v-for="(item2, index2) in item.items" :key="index2">
							<view :data-itemk="item.k" :data-idx="item2.k" :class="'item2 ' + (ggselected[item.k]==item2.k ? 'on':'')" @tap="ggchange">{{item2.title}}</view>
						</block>
					</view>
				</view>
			</view>
            <text class="date-title">服务时间</text>
            <view class="date-tab">
                <view v-for="(item, index) in datelist" :key="index" :class="'item ' + (dateIndex == index ? 'on' : '')" @tap="switchDateTab" :data-index="index" >
                    <view class="datetext">{{item.weeks}}</view>
                    <view class="datetext2">{{item.date}}</view>
                    <view class="after"  :style="{background:t('color1')}"></view>
                </view>
            </view>
            <view class="flex daydate">
                <view v-for="(item,index2) in timeList" :key="index2" :class="'date ' + ((timeindex==index2 && item.status==1) ? 'on' : '') + (item.status==0 ?'hui' : '') "  @tap="switchDateTab" :data-index2="index2" :data-status="item.status" :data-time="item.timeint"> {{item.time}}</view>						
            </view>
			<view class="buynum flex flex-y-center">
				<view class="flex1">{{yuyue_numtext?yuyue_numtext:'购买数量'}}：</view>
				<view class="addnum">
					<view class="minus"><image class="img" :src="pre_url+'/static/img/cart-minus.png'" @tap="gwcminus"/></view>
					<input class="input" type="number" :value="gwcnum" @input="gwcinput" @blur='gwcinputblur'></input>
					<view class="plus"><image class="img" :src="pre_url+'/static/img/cart-plus.png'" @tap="gwcplus"/></view>
				</view>
			</view>
			<view class="op">
					<button class="tobuy" :style="{backgroundColor:t('color1')}" @tap="addtobuy" v-if="isfuwu" >确 定</button>
					<button class="tobuy" :style="{backgroundColor:t('color1')}" @tap="tobuy" v-else >确 定</button>
			</view>
		</view>
	</view>
	<loading v-if="loading"></loading>
</view>
</template>
<script>
	var app = getApp();
	export default {
		data() {
			return {
				ks:'',
				product:{},
				guigelist:{},
				guigedata:{},
				ggselected:{},
				nowguige:{},
				gwcnum:1,
				isload:false,
				loading:false,
				canaddcart:true,
				yuyue_numtext:'',
				pre_url: app.globalData.pre_url,
                datelist: [],
                dateIndex: -1,
                timeList: [],
                timeindex: -1,
                yydate: ''
			}
		},
		props: {
			btntype:{default:0},
			menuindex:{default:-1},
			controller:{default:'ApiYuyue'},
			needaddcart:{default:true},
			proid:{},
			isfuwu:false
		},
		mounted:function(){
			this.getdata();
		},
		methods:{
			getdata:function(){
				var that = this;
				that.loading = true;
				app.post(this.controller+'/getproductdetail',{id:that.proid},function(res){
					that.loading = false;
					that.product = res.product;
					that.gwcnum = res.product.minbuynum?res.product.minbuynum:1
					that.guigelist = res.guigelist;
					that.guigedata = res.guigedata
                    that.datelist = res.datelist
                    that.reloadTimeList(0);
					that.yuyue_numtext = res.set.yuyue_numtext
					var guigedata = res.guigedata;
					var ggselected = [];
					for (var i = 0; i < guigedata.length; i++) {
						ggselected.push(0);
					}
					that.ks = ggselected.join(','); 
					that.nowguige = that.guigelist[that.ks];
					that.ggselected = ggselected
					that.isload = true;
					if(that.product.freighttype==3 || that.product.freighttype==4){ //虚拟商品不能加入购物车
						that.canaddcart = false;
					}
				});
			},
			close:function(){
				this.$emit('close');
			},
			//选择规格
			ggchange: function (e){
				var idx = e.currentTarget.dataset.idx;
				var itemk = e.currentTarget.dataset.itemk;
				var ggselected = this.ggselected;
				ggselected[itemk] = idx;
				var ks = ggselected.join(',');
				this.ggselected = ggselected;
				this.ks = ks;
				this.nowguige = this.guigelist[this.ks];
			},
			tobuy: function (e) {
				var that = this;
				var ks = that.ks;
				var proid = that.product.id;
				var ggid = that.guigelist[ks].id;
				var num = that.gwcnum;
				if (num < 1) num = 1;
                if(!ggid || ggid==undefined){
                    return app.alert('请选择规格');
                    return;
                }
                if (this.yydate == '') {
                    return app.alert('请选择服务时间');
                }
                app.setCache('yydate',this.yydate);
				this.$emit('close');
                var prodata = proid + ',' + ggid + ',' + num;
                app.goto('/yuyue/yuyue/buy?prodata=' + prodata+'&yydate=' + this.yydate);
			},
			addtobuy: function (e) {
				var that = this;
				var ks = that.ks;
				var proid = that.product.id;
				var ggid = that.guigelist[ks].id;
				var num = that.gwcnum;
				if (num < 1) num = 1;
				var prodata = proid + ',' + ggid + ',' + num;
				var prodata = proid + ',' + ggid + ',' + num;
				if(!ggid || ggid==undefined){ app.error('请选择服务'); return;}
				app.goto('/activity/yuyue/buy?prodata=' + prodata);
			},
			//加入购物车操作
			addcart: function () {
				var that = this;
				var ks = that.ks;
				var num = that.gwcnum;
				var proid = that.product.id;
				var ggid = that.guigelist[ks].id;
				var stock = that.guigelist[ks].stock;
				if (num < 1) num = 1;
				if (stock < num) {
					app.error('库存不足');
					return;
				}
				if(this.needaddcart){
					app.post(this.controller+'/addcart', {proid: proid,ggid: ggid,num: num}, function (res) {
						if (res.status == 1) {
							app.success('添加成功');
						} else {
							app.error(res.msg);
						}
					});
				}
				this.$emit('addcart',{proid: proid,ggid: ggid,num: num});
				this.$emit('close');
			},
			//加
			gwcplus: function (e) {
				var gwcnum = this.gwcnum + 1;
				var ks = this.ks;
				this.gwcnum = this.gwcnum + 1;
			},
			//减
			gwcminus: function (e) {
				var gwcnum = this.gwcnum - 1;
				var ks = this.ks;
				if(this.product.minbuynum > 0) {
					if (gwcnum < this.product.minbuynum) {
						app.error('该服务最少购买' + this.product.minbuynum + '份');
						return;
					}
				}
					
				if (gwcnum <= 0) {
					return;
				}
				this.gwcnum = this.gwcnum - 1;
			},
			//输入
			gwcinput: function (e) {
				console.log(e)
				var ks = this.ks;
				var gwcnum = parseInt(e.detail.value);
				if (gwcnum < 1) return 1;
				
				//if (gwcnum > this.guigelist[ks].stock) {
				//	return this.guigelist[ks].stock > 0 ? this.guigelist[ks].stock : 1;
				//}
				console.log(gwcnum);
				this.gwcnum = gwcnum;
			},
			// 输入失去焦点 起售数量判断
			gwcinputblur(e){
				var ks = this.ks;
				var gwcnum = parseInt(e.detail.value);
				if (gwcnum < 1) return 1;
				if(this.product.minbuynum > 0) {
					if (gwcnum < this.product.minbuynum) {
						app.error('该服务最少购买' + this.product.minbuynum + '份');
						return this.product.minbuynum;
					}
				}
				this.gwcnum = gwcnum;
			},
            reloadTimeList(index) {
                this.dateIndex = index;
                const days = this.datelist[index].year+this.datelist[index].date
                this.loading = true
                app.get('ApiYuyue/isgetTime', { 
                    date: days,
                    proid: this.proid, 
                    key:this.datelist[index].key, 
                    timeMode:this.datelist[index].timeMode,
                }, (res) => {
                  this.loading = false;
                  this.timeList = res.data;
                })
            },
            switchDateTab(e) {
              var index = parseInt(e.currentTarget.dataset.index);
              this.reloadTimeList(index)
            },
            switchDateTab: function (e) {
              var index2 = parseInt(e.currentTarget.dataset.index2);
              this.timeindex = index2;
              var timeint = e.currentTarget.dataset.time
              var status = e.currentTarget.dataset.status
              if(status==0){
                    app.error('此时间不可选择');return;	
              }
              const yytime= this.timeList[index2].time
              if(!this.days || this.days=='请选择服务时间') {
                  this.days = this.datelist[0].year + this.datelist[0].date 
              }
              this.yydate = this.days + ' ' + yytime;
            }
		}
	}
</script>
<style>
.buydialog .close{ position: absolute; top: 0; right: 0;padding:20rpx;z-index:12}
.buydialog .close .image{ width: 30rpx; height:30rpx; }
.buydialog .title{ width: 94%;position: relative; margin: 0 3%; padding:20rpx 0px; border-bottom:0; height: 190rpx;}
.buydialog .title .img{ width: 160rpx; height: 160rpx; position: absolute; top: 20rpx; border-radius: 10rpx; border: 0 #e5e5e5 solid;background-color: #fff}
.buydialog .title .price{ padding-left:180rpx;width:100%;font-size: 36rpx;height:70rpx; color: #FC4343;overflow: hidden;}
.buydialog .title .price .t1{ font-size:26rpx}
.buydialog .title .price .t2{ font-size:26rpx;text-decoration:line-through;color:#aaa}
.buydialog .title .choosename{ padding-left:180rpx;width: 100%;font-size: 24rpx;height: 42rpx;line-height:42rpx;color:#888888}
.buydialog .title .stock{ padding-left:180rpx;width: 100%;font-size: 24rpx;height: 42rpx;line-height:42rpx;color:#888888}

.buydialog .guigelist{ width: 94%; position: relative; margin: 0 3%; padding:0px 0px 10px 0px; border-bottom: 0; }
.buydialog .guigelist .name{ height:70rpx; line-height: 70rpx;}
.buydialog .guigelist .item{ font-size: 30rpx;color: #333;flex-wrap:wrap}
.buydialog .guigelist .item2{display: flex;align-items: center;min-height:40rpx;height:auto;margin-bottom:4px;border:0; border-radius:4rpx; padding:10rpx 40rpx;color:#666666; margin-right: 10rpx; font-size:26rpx;background:#F4F4F4;}
.buydialog .guigelist .on{color:#FC4343;background:rgba(252,67,67,0.1);font-weight:bold}
.buydialog .buynum{ width: 94%; position: relative; margin: 0 3%; padding:10px 0px 10px 0px; }
.buydialog .addnum {font-size: 30rpx;color: #666;width:auto;display:flex;align-items:center}
.buydialog .addnum .plus {width:48rpx;height:36rpx;background:#F6F8F7;display:flex;align-items:center;justify-content:center}
.buydialog .addnum .minus {width:48rpx;height:36rpx;background:#F6F8F7;display:flex;align-items:center;justify-content:center}
.buydialog .addnum .img{width:24rpx;height:24rpx}
.buydialog .addnum .input{flex:1;width:70rpx;border:0;text-align:center;color:#2B2B2B;font-size:24rpx}

.buydialog .op{width:90%;margin:20rpx 5%;border-radius:36rpx;overflow:hidden;display:flex;margin-top:100rpx;}
.buydialog .addcart{flex:1;height:72rpx; line-height: 72rpx; color: #fff; border-radius: 0px; border: none;font-size:28rpx;font-weight:bold}
.buydialog .tobuy{flex:1;height: 72rpx; line-height: 72rpx; color: #fff; border-radius: 0px; border: none;font-size:28rpx;font-weight:bold}
.buydialog .nostock{flex:1;height: 72rpx; line-height: 72rpx; background:#aaa; color: #fff; border-radius: 0px; border: none;}

.date-title {padding-left: 20rpx;margin-bottom: 20rpx;}
.date-tab{display:flex;width:auto;min-width:100%;overflow-x: scroll;}
.date-tab .item{width:auto;font-size:28rpx;font-weight:bold;text-align: center; color:#999999;overflow: hidden;flex-shrink:0;flex-grow: 1; display: flex; flex-direction: column; justify-content: center; align-items: center; width: 20%;}
.date-tab .item .datetext{ line-height: 60rpx; height:60rpx;}
.date-tab .item .datetext2{ line-height: 60rpx; height:60rpx;font-size: 22rpx;}
.date-tab .on{color:#222222;}
.date-tab .after{display:none;margin-left:-10rpx;bottom:5rpx;height:6rpx;border-radius:1.5px;width:70rpx}
.date-tab .on .after{display:block}
/* 外层容器（日期+时间整体布局） */
.order-tab1-date {
  width: 100%;
  padding: 30rpx; /* 左右留出间距 */
}
.date-tab-date .f2 {
	width:32rpx;
	height:32rpx;
}
/* 每一行（日期/时间） */
.date-tab-date {
  display: flex;
  justify-content: space-between; /* 左右两端对齐 */
  align-items: center;
  padding: 25rpx 0; /* 上下间距 */
  border-bottom: 1rpx solid #f5f5f5; /* 底部浅色分割线 */
}
.daydate{ padding:20rpx; flex-wrap: wrap; overflow-y: scroll; height:400rpx;}
.daydate .date{width: 20%;text-align: center;line-height: 60rpx;height: 60rpx; margin-top: 30rpx;}
.daydate .on{ background:red; color:#fff;}
.daydate .hui{ border:1px solid #f0f0f0; background:#f0f0f0;border-radius: 5rpx;}
</style>