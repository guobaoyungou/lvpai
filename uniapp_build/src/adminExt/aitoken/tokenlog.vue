<template>
<view class="container">
    <block v-if="isload">
        <view v-if="datalist.length==0"><nodata></nodata></view>
        <view v-else>
            <view class="log-item" v-for="(item, idx) in datalist" :key="idx">
                <view class="log-left">
                    <view class="log-type">{{ typeText(item.type) }}</view>
                    <view class="log-time">{{ dateFormat(item.createtime, 'Y-m-d H:i') }}</view>
                    <view class="log-remark" v-if="item.remark">{{ item.remark }}</view>
                </view>
                <view class="log-right">
                    <view :class="item.tokens > 0 ? 'log-plus' : 'log-minus'">
                        {{ item.tokens > 0 ? '+' : '' }}{{ item.tokens }}
                    </view>
                    <view class="log-after">余额: {{ item.after }}</view>
                </view>
            </view>
        </view>
        <nomore v-if="nomore"></nomore>
    </block>
    <loading v-if="loading"></loading>
    <dp-tabbar :opt="opt"></dp-tabbar>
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
            datalist: [],
            pagenum: 1,
            nodata: false,
            nomore: false,
        };
    },
    onLoad: function(opt) {
        this.opt = app.getopts(opt);
        this.getdata();
    },
    onPullDownRefresh: function() {
        this.getdata();
    },
    onReachBottom: function() {
        if (!this.nodata && !this.nomore) {
            this.pagenum++;
            this.getdata(true);
        }
    },
    methods: {
        getdata: function(loadmore) {
            if (!loadmore) { this.pagenum = 1; this.datalist = []; }
            var that = this;
            that.nodata = false; that.nomore = false; that.loading = true;
            app.post('ApiAdminAiToken/tokenLog', {pagenum: that.pagenum}, function(res) {
                that.loading = false;
                var data = res.data || [];
                if (that.pagenum == 1) {
                    that.datalist = data;
                    if (data.length == 0) that.nodata = true;
                    that.loaded();
                } else {
                    if (data.length == 0) that.nomore = true;
                    else that.datalist = that.datalist.concat(data);
                }
            });
        },
        typeText: function(type) {
            var map = {
                'recharge': '购买套餐',
                'consume_name': '名称生成',
                'consume_sellpoint': '卖点生成',
                'consume_pic': '主图生成',
                'consume_pics': '图片组生成',
                'consume_video': '视频生成',
                'refund_pic': '主图退款',
                'refund_pics': '图片组退款',
                'refund_video': '视频退款'
            };
            return map[type] || type;
        }
    }
};
</script>

<style>
.container { padding: 0 15px; }
.log-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 15px 0;
    border-bottom: 1px solid #f0f0f0;
}
.log-left { flex: 1; }
.log-type { font-size: 15px; color: #333; }
.log-time { font-size: 12px; color: #999; margin-top: 4px; }
.log-remark { font-size: 12px; color: #999; margin-top: 2px; }
.log-right { text-align: right; }
.log-plus { font-size: 20px; font-weight: bold; color: #4caf50; }
.log-minus { font-size: 20px; font-weight: bold; color: #ff5722; }
.log-after { font-size: 12px; color: #999; margin-top: 4px; }
</style>
