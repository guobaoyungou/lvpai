require('../../common/vendor.js');(global["webpackJsonp"]=global["webpackJsonp"]||[]).push([["activity/luntan/components/goods-viewer"],{"076e2":function(t,e,n){"use strict";n.r(e);var r=n("a430"),u=n.n(r);for(var o in r)"default"!==o&&function(t){n.d(e,t,(function(){return r[t]}))}(o);e["default"]=u.a},"0b74":function(t,e,n){"use strict";var r=n("bb03"),u=n.n(r);u.a},3537:function(t,e,n){"use strict";var r;n.d(e,"b",(function(){return u})),n.d(e,"c",(function(){return o})),n.d(e,"a",(function(){return r}));var u=function(){var t=this,e=t.$createElement;t._self._c},o=[]},"4c05":function(t,e,n){"use strict";n.r(e);var r=n("3537"),u=n("076e2");for(var o in u)"default"!==o&&function(t){n.d(e,t,(function(){return u[t]}))}(o);n("0b74");var a,i=n("f0c5"),c=Object(i["a"])(u["default"],r["b"],r["c"],!1,null,null,null,!1,r["a"],a);e["default"]=c.exports},a430:function(t,e,n){"use strict";Object.defineProperty(e,"__esModule",{value:!0}),e.default=void 0;var r=getApp(),u={props:{postId:{type:[Number,String],required:!0},pronum:0,product:{type:Object,required:!0}},data:function(){return{pre_url:r.globalData.pre_url,pickerOpen:!1,goodsList:[]}},methods:{loadGoodsList:function(){var t=this;r.post("ApiLuntan/getprolist",{id:this.postId},(function(e){if(1!=e.status)return r.alert(e.msg);t.goodsList=e.list,t.pickerOpen=!0}))},gotoUrl:function(t){if(t.currentTarget.dataset.disabled)return r.alert("商品已下架，看看其他的吧");r.goto(t.currentTarget.dataset.url,t.currentTarget.dataset.opentype)},closePicker:function(){this.pickerOpen=!1}}};e.default=u},bb03:function(t,e,n){}}]);
;(global["webpackJsonp"] = global["webpackJsonp"] || []).push([
    'activity/luntan/components/goods-viewer-create-component',
    {
        'activity/luntan/components/goods-viewer-create-component':(function(module, exports, __webpack_require__){
            __webpack_require__('543d')['createComponent'](__webpack_require__("4c05"))
        })
    },
    [['activity/luntan/components/goods-viewer-create-component']]
]);
