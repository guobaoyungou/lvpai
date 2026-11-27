<template>
<view class="dp-aitpl" :class="{'dp-aitpl-scroll':params.style=='4'}" :style="{
        background:params.background,
        margin:(params.margin_y*2.2)+'rpx '+(params.margin_x*2.2)+'rpx 0',
        padding:(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx'
}">
        <template v-if="params.style!='5'">
                <view :class="'aitpl-item aitpl-item'+params.style" v-if="params.style" v-for="item in data" :key="item.id" :style="{borderRadius:(params.probgradius?params.probgradius*2.2:26)+'rpx'}" @click="goto" :data-url="item.hrefurl">
                        <view class="aitpl-pic">
                                <image :src="item.pic" :mode="params.style=='4'||params.style=='5'?'widthFix':'aspectFill'" class="item-image" :class="params.style=='1'?'pic-height1':(params.style=='2'?'pic-height2':(params.style=='3'?'pic-height3':'pic-height4'))" :style="{borderRadius:(params.picbgradius?params.picbgradius*2.2:0)+'rpx'}"></image>
                                <view class="aitpl-badge" v-if="item.media_type=='video'">视频</view>
                        </view>
                        <view class="aitpl-info" v-if="params.showname!='0' || params.showprice!='0'">
                                <view class="aitpl-name" v-if="params.showname!='0'">{{item.name}}</view>
                                <view class="aitpl-price" v-if="params.showprice!='0'">{{item.pricetxt}}</view>
                        </view>
                </view>
        </template>
        <view class="aitpl-waterfall" v-else>
                <view class="aitpl-col">
                        <view class="aitpl-item aitpl-item5" v-for="item in leftList" :key="item.id" :style="{borderRadius:(params.probgradius?params.probgradius*2.2:26)+'rpx'}" @click="goto" :data-url="item.hrefurl">
                                <view class="aitpl-pic">
                                        <image :src="item.pic" mode="widthFix" class="item-image" :style="{borderRadius:(params.picbgradius?params.picbgradius*2.2:0)+'rpx'}"></image>
                                        <view class="aitpl-badge" v-if="item.media_type=='video'">视频</view>
                                </view>
                                <view class="aitpl-info" v-if="params.showname!='0' || params.showprice!='0'">
                                        <view class="aitpl-name" v-if="params.showname!='0'">{{item.name}}</view>
                                        <view class="aitpl-price" v-if="params.showprice!='0'">{{item.pricetxt}}</view>
                                </view>
                        </view>
                </view>
                <view class="aitpl-col">
                        <view class="aitpl-item aitpl-item5" v-for="item in rightList" :key="item.id" :style="{borderRadius:(params.probgradius?params.probgradius*2.2:26)+'rpx'}" @click="goto" :data-url="item.hrefurl">
                                <view class="aitpl-pic">
                                        <image :src="item.pic" mode="widthFix" class="item-image" :style="{borderRadius:(params.picbgradius?params.picbgradius*2.2:0)+'rpx'}"></image>
                                        <view class="aitpl-badge" v-if="item.media_type=='video'">视频</view>
                                </view>
                                <view class="aitpl-info" v-if="params.showname!='0' || params.showprice!='0'">
                                        <view class="aitpl-name" v-if="params.showname!='0'">{{item.name}}</view>
                                        <view class="aitpl-price" v-if="params.showprice!='0'">{{item.pricetxt}}</view>
                                </view>
                        </view>
                </view>
        </view>
        <view class="aitpl-empty" v-if="!data || data.length==0">暂无AI模板</view>
</view>
</template>
<script>
        // AI照片模板组件（temp=aitpl）：数据由后端 AitplComponent 渲染输出
        // 点击卡片经全局 goto → url:: 外链协议打开 H5 模板详情页（/h5/photo/template.html?id=）
        // style: 1单排 2双排 3三排 4横排滑动 5瀑布流（双列奇偶分列，封面widthFix自适应高度）
        export default {
                props: {
                        params:{},
                        data:{}
                },
                computed: {
                        leftList(){
                                return (this.data || []).filter(function(it, i){ return i % 2 == 0; });
                        },
                        rightList(){
                                return (this.data || []).filter(function(it, i){ return i % 2 == 1; });
                        }
                }
        }
</script>
<style>
.dp-aitpl{width:100%;display:flex;flex-wrap:wrap;}
.dp-aitpl-scroll{flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;-webkit-overflow-scrolling:touch;}
.dp-aitpl .aitpl-item{background:#FFFFFF;overflow:hidden;margin-bottom:14rpx;box-shadow:0 3rpx 12rpx rgba(0,0,0,0.06);}
.dp-aitpl .aitpl-item1{width:100%;}
.dp-aitpl .aitpl-item2{width:49%;}
.dp-aitpl .aitpl-item2:nth-child(even){margin-left:2%;}
.dp-aitpl .aitpl-item3{width:32%;}
.dp-aitpl .aitpl-item3:not(:nth-child(3n)){margin-right:2%;}
.dp-aitpl-scroll .aitpl-item4{width:46%;flex:0 0 46%;margin-right:2%;margin-bottom:0;}
.dp-aitpl .aitpl-pic{position:relative;width:100%;}
.dp-aitpl .item-image{display:block;width:100%;}
.dp-aitpl .pic-height1{height:460rpx;}
.dp-aitpl .pic-height2{height:320rpx;}
.dp-aitpl .pic-height3{height:220rpx;}
.dp-aitpl .pic-height4{height:300rpx;}
.dp-aitpl .aitpl-badge{position:absolute;top:10rpx;right:10rpx;background:rgba(0,0,0,0.55);color:#FFFFFF;font-size:20rpx;line-height:34rpx;padding:0 12rpx;border-radius:18rpx;}
.dp-aitpl .aitpl-info{padding:12rpx 16rpx 16rpx;}
.dp-aitpl .aitpl-name{font-size:24rpx;color:#333333;line-height:34rpx;height:34rpx;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.dp-aitpl .aitpl-price{font-size:26rpx;color:#8B7BC7;font-weight:600;margin-top:6rpx;}
.dp-aitpl .aitpl-empty{width:100%;text-align:center;color:#999999;font-size:26rpx;line-height:120rpx;}
.dp-aitpl .aitpl-waterfall{width:100%;display:flex;}
.dp-aitpl .aitpl-col{width:49%;}
.dp-aitpl .aitpl-col:first-child{margin-right:2%;}
.dp-aitpl .aitpl-item5{width:100%;}
</style>
