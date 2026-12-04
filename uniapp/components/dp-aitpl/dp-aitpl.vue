<template>
<view class="dp-aitpl" :class="{'dp-aitpl-scroll':params.style=='4'}" :style="{
        background:params.background,
        margin:(params.margin_y*2.2)+'rpx '+(params.margin_x*2.2)+'rpx 0',
        padding:(params.padding_y*2.2)+'rpx '+(params.padding_x*2.2)+'rpx'
}">
        <!--筛选条：仅主题模板开启筛选功能且有可选项时显示（选项由后端按组件数据范围聚合输出）-->
        <view class="aitpl-filters" v-if="filterRows.length > 0">
                <view class="aitpl-frow" v-for="row in filterRows" :key="row.key">
                        <text class="aitpl-flabel">{{row.name}}</text>
                        <scroll-view class="aitpl-fopts" scroll-x="true">
                                <view class="aitpl-fopt" :class="{'on':isPicked(row.key, filterAllVal(row.key))}" @click="pickFilter(row.key, filterAllVal(row.key))">全部</view>
                                <view class="aitpl-fopt" :class="{'on':isPicked(row.key, it.id)}" v-for="it in row.list" :key="it.id" @click="pickFilter(row.key, it.id)">{{it.name}}</view>
                        </scroll-view>
                </view>
        </view>
        <template v-if="params.style!='5'">
                <view :class="'aitpl-item aitpl-item'+params.style" v-if="params.style" v-for="item in dataList" :key="item.id" :style="{borderRadius:(params.probgradius?params.probgradius*2.2:26)+'rpx'}" @click="goto" :data-url="item.hrefurl">
                        <view class="aitpl-pic">
                                <image :src="item.pic" :mode="params.style=='4'||params.style=='5'?'widthFix':'aspectFill'" class="item-image" :class="params.style=='1'?'pic-height1':(params.style=='2'?'pic-height2':(params.style=='3'?'pic-height3':'pic-height4'))" :style="{borderRadius:(params.picbgradius?params.picbgradius*2.2:0)+'rpx'}"></image>
                                <view class="aitpl-badge" v-if="item.media_type=='video' && params.showvideo!='0'">视频</view>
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
                                        <view class="aitpl-badge" v-if="item.media_type=='video' && params.showvideo!='0'">视频</view>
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
                                        <view class="aitpl-badge" v-if="item.media_type=='video' && params.showvideo!='0'">视频</view>
                                </view>
                                <view class="aitpl-info" v-if="params.showname!='0' || params.showprice!='0'">
                                        <view class="aitpl-name" v-if="params.showname!='0'">{{item.name}}</view>
                                        <view class="aitpl-price" v-if="params.showprice!='0'">{{item.pricetxt}}</view>
                                </view>
                        </view>
                </view>
        </view>
        <view class="aitpl-empty" v-if="!dataList || dataList.length==0">{{filteredEmpty ? '该筛选条件下暂无AI模板' : '暂无AI模板'}}</view>
</view>
</template>
<script>
        // AI照片模板组件（temp=aitpl）：首屏数据由后端 AitplComponent 渲染输出
        // 点击卡片经全局 goto → url:: 外链协议打开 H5 模板详情页（/h5/photo/template.html?id=）
        // style: 1单排 2双排 3三排 4横排滑动 5瀑布流（双列奇偶分列，封面widthFix自适应高度）
        // showvideo: 视频类型模板封面右上角「视频」角标开关（'0'隐藏）
        // 分页：params.pagination=='1' 且自动跟随模式时监听页面 onReachBottom，增量拉取
        // ApiDesigner/getAitplList（后端每页20条，proshownum 为总量上限），消费模式与
        // product-item.mixin.js 一致（同一个页面仅支持一个组件分页加载）
        // 筛选功能（仅主题模板）：params.filteron=='1' 开启，filtercate/filtergroup/filtertag/filterlocation/filtermedia 控制维度；
        // 维度呈现顺序取 params.filterorder（数组/CSV串，缺省默认序），行名称取 params.filterlabels（空=默认名）；
        // 可选项 filteropts 由后端按组件数据范围聚合随组件输出（dp.vue 分发 :filteropts）；
        // 选中后若存在分页通道（自动跟随+开启分页）走 ApiDesigner/getAitplList 服务端过滤
        // （filter_cate/filter_group/filter_tag/filter_location/filter_media 随 params 透传），
        // 否则按条目 _cate_ids/_gids/_tag_id/_loc_city/_media_type 本地过滤
        const app = getApp();
        export default {
                props: {
                        params:{},
                        data:{},
                        filteropts:{
                                default: function(){ return {}; }
                        }
                },
                data() {
                        return {
                                dataList: this.data || [],
                                sourceData: this.data || [],
                                page: 1,
                                hasMore: true,
                                isLoading: false,
                                canReachBottom: true,
                                fCate: 0,       //分类选中：0=全部，>0=photo_category.id
                                fGroup: 'all',  //分组选中：'all'=全部，'0'=无分组，其它=shop_group.id
                                fTag: 0,        //标签选中：0=全部，>0=photo_tag.id
                                fLocation: 'all', //地点选中：'all'=全部，其它=主题「模板地点」城市名
                                fMedia: 'all',  //媒体类型选中：'all'=全部，其它=photo/video/music
                                filtering: false
                        }
                },
                mounted() {
                        if (this.params && this.params.pagination == '1' && this.params.aitplfrom == '1') {
                                uni.$on('onReachBottom', () => {
                                        this.loadMore();
                                });
                        }
                },
                watch: {
                        data(newData) {
                                this.sourceData = newData || [];
                                this.dataList = newData || [];
                                this.page = 1;
                                this.hasMore = true;
                                this.fCate = 0;
                                this.fGroup = 'all';
                                this.fTag = 0;
                                this.fLocation = 'all';
                                this.fMedia = 'all';
                        }
                },
                destroyed() {
                        uni.$off('onReachBottom');
                },
                computed: {
                        leftList(){
                                return (this.dataList || []).filter(function(it, i){ return i % 2 == 0; });
                        },
                        rightList(){
                                return (this.dataList || []).filter(function(it, i){ return i % 2 == 1; });
                        },
                        //筛选条渲染行：开启筛选+主题模板+对应维度有可选项（classify.vue 等复用处未传 filteropts 不渲染）；
                        //行序按管理员配置的 filterorder，行名称取 filterlabels 自定义值（空=默认名）
                        filterRows(){
                                if (!this.params || this.params.filteron != '1' || this.params.aitpltype != 'theme') return [];
                                var opts = this.filteropts || {};
                                var p = this.params;
                                var defNames = {cate:'分类', group:'分组', tag:'适合', location:'地点', media:'媒体'};
                                var labels = p.filterlabels;
                                if (typeof labels == 'string' && labels) { try { labels = JSON.parse(labels); } catch(e) { labels = {}; } }
                                if (!labels || typeof labels != 'object') labels = {};
                                //维度顺序：兼容数组/CSV串，去重去非法后补全缺省维度
                                var order = p.filterorder;
                                if (typeof order == 'string' && order) order = order.split(',');
                                if (!order || Object.prototype.toString.call(order) !== '[object Array]') order = [];
                                var defOrder = ['cate','group','tag','location','media'];
                                var seq = [];
                                for (var i = 0; i < order.length; i++) { if (defOrder.indexOf(order[i]) >= 0 && seq.indexOf(order[i]) < 0) seq.push(order[i]); }
                                for (var j = 0; j < defOrder.length; j++) { if (seq.indexOf(defOrder[j]) < 0) seq.push(defOrder[j]); }
                                var enabled = {cate:p.filtercate, group:p.filtergroup, tag:p.filtertag, location:p.filterlocation, media:p.filtermedia};
                                var rows = [];
                                for (var k = 0; k < seq.length; k++) {
                                        var dim = seq[k];
                                        if (enabled[dim] != '0' && opts[dim] && opts[dim].length > 0) {
                                                var nm = labels[dim];
                                                rows.push({key:dim, name:(typeof nm == 'string' && nm !== '') ? nm : defNames[dim], list:opts[dim]});
                                        }
                                }
                                return rows;
                        },
                        //是否处于筛选态（空态文案区分用）
                        filteredEmpty(){
                                return this.fCate > 0 || this.fGroup !== 'all' || this.fTag > 0 || this.fLocation !== 'all' || this.fMedia !== 'all';
                        }
                },
                methods: {
                        filterAllVal(key) {
                                return (key == 'group' || key == 'location' || key == 'media') ? 'all' : 0;
                        },
                        isPicked(key, val) {
                                var v = key == 'cate' ? this.fCate : (key == 'group' ? this.fGroup : (key == 'location' ? this.fLocation : (key == 'media' ? this.fMedia : this.fTag)));
                                return String(v) == String(val);
                        },
                        pickFilter(key, val) {
                                if (key == 'cate') this.fCate = parseInt(val) || 0;
                                else if (key == 'group') this.fGroup = String(val);
                                else if (key == 'location') this.fLocation = String(val);
                                else if (key == 'media') this.fMedia = String(val);
                                else this.fTag = parseInt(val) || 0;
                                this.applyFilter();
                        },
                        //筛选生效：有分页通道走服务端过滤，否则本地过滤
                        applyFilter() {
                                var that = this;
                                this.page = 1;
                                this.hasMore = true;
                                if (this.params && this.params.pagination == '1' && this.params.aitplfrom == '1') {
                                        if (this.filtering) return;
                                        this.filtering = true;
                                        app.post('ApiDesigner/getAitplList', {params: this.buildReqParams(), page: 1}, function(res) {
                                                that.filtering = false;
                                                if (res.status == 1) {
                                                        that.dataList = res.data || [];
                                                        that.hasMore = res.data && res.data.length > 0;
                                                }
                                        });
                                } else {
                                        this.dataList = (this.sourceData || []).filter(function(it) {
                                                if (that.fCate > 0) {
                                                        var cs = it._cate_ids || [];
                                                        if (cs.indexOf(that.fCate) < 0) return false;
                                                }
                                                if (that.fGroup !== 'all') {
                                                        var gs = it._gids || [];
                                                        if (String(that.fGroup) === '0') {
                                                                if (gs.length > 0) return false;
                                                        } else if (gs.indexOf(parseInt(that.fGroup)) < 0) {
                                                                return false;
                                                        }
                                                }
                                                if (that.fTag > 0 && parseInt(it._tag_id || 0) != that.fTag) return false;
                                                if (that.fLocation !== 'all' && String(it._loc_city || '') !== that.fLocation) return false;
                                                if (that.fMedia !== 'all' && String(it._media_type || 'photo') !== that.fMedia) return false;
                                                return true;
                                        });
                                }
                        },
                        //分页请求参数：组件 params 合并当前筛选选中态（后端 formatAutomaticData 消费）
                        buildReqParams() {
                                var p = {};
                                for (var k in this.params) p[k] = this.params[k];
                                p.filter_cate = this.fCate;
                                p.filter_group = this.fGroup;
                                p.filter_tag = this.fTag;
                                p.filter_location = this.fLocation;
                                p.filter_media = this.fMedia;
                                return p;
                        },
                        loadMore() {
                                if (!this.hasMore || this.isLoading || !this.canReachBottom) return;
                                if (!this.params || this.params.pagination != '1' || this.params.aitplfrom != '1') return;
                                this.isLoading = true;
                                this.canReachBottom = false;
                                var that = this;
                                app.post('ApiDesigner/getAitplList', {params: this.buildReqParams(), page: this.page + 1}, function(res) {
                                        that.isLoading = false;
                                        if (res.status == 1) {
                                                that.dataList = that.dataList.concat(res.data || []);
                                                that.page++;
                                                that.hasMore = res.data && res.data.length > 0;
                                        }
                                        setTimeout(function() {
                                                that.canReachBottom = true;
                                        }, 200);
                                });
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
.dp-aitpl .aitpl-filters{width:100%;margin-bottom:10rpx;}
.dp-aitpl .aitpl-frow{display:flex;align-items:center;margin-bottom:12rpx;}
.dp-aitpl .aitpl-flabel{flex:0 0 auto;font-size:24rpx;color:#666666;margin-right:14rpx;}
.dp-aitpl .aitpl-fopts{flex:1;white-space:nowrap;}
.dp-aitpl .aitpl-fopt{display:inline-block;padding:8rpx 26rpx;margin-right:14rpx;font-size:24rpx;color:#333333;background:#F5F3FA;border-radius:30rpx;line-height:36rpx;}
.dp-aitpl .aitpl-fopt.on{background:#8B7BC7;color:#FFFFFF;}
</style>
