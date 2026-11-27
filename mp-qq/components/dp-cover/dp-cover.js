(global["webpackJsonp"]=global["webpackJsonp"]||[]).push([["components/dp-cover/dp-cover"],{"1e4c6":function(t,n,e){"use strict";var a=e("497c"),i=e.n(a);i.a},"29f6":function(t,n,e){"use strict";(function(t){Object.defineProperty(n,"__esModule",{value:!0}),n.default=void 0;var e={props:{params:{},data:{}},computed:{posLeft:function(){var t=this.params.left||0,n=2.2*(this.params.width||0)/7.5,e=100-n,a=Math.max(0,Math.min(t,e)),i=this.getSysInfo();if(i.windowWidth>750){var r=(i.windowWidth-750)/2,o=a/100*750,c=r+o;return c/i.windowWidth*100}return a},posTop:function(){var t=this.params.top||0,n=this.getSysInfo(),e=2.2*(this.params.height||0),a=n.windowWidth/n.windowHeight,i=e/7.5*a,r=100-i;return Math.max(0,Math.min(t,r))}},methods:{getSysInfo:function(){return this._sysInfo||(this._sysInfo=t.getSystemInfoSync()),this._sysInfo}}};n.default=e}).call(this,e("a821")["default"])},3666:function(t,n,e){"use strict";e.r(n);var a=e("29f6"),i=e.n(a);for(var r in a)"default"!==r&&function(t){e.d(n,t,(function(){return a[t]}))}(r);n["default"]=i.a},"497c":function(t,n,e){},"4fa2c":function(t,n,e){"use strict";e.r(n);var a=e("c4fc"),i=e("3666");for(var r in i)"default"!==r&&function(t){e.d(n,t,(function(){return i[t]}))}(r);e("1e4c6");var o,c=e("f0c5"),s=Object(c["a"])(i["default"],a["b"],a["c"],!1,null,null,null,!1,a["a"],o);n["default"]=s.exports},c4fc:function(t,n,e){"use strict";var a;e.d(n,"b",(function(){return i})),e.d(n,"c",(function(){return r})),e.d(n,"a",(function(){return a}));var i=function(){var t=this,n=t.$createElement;t._self._c},r=[]}}]);
;(global["webpackJsonp"] = global["webpackJsonp"] || []).push([
    'components/dp-cover/dp-cover-create-component',
    {
        'components/dp-cover/dp-cover-create-component':(function(module, exports, __webpack_require__){
            __webpack_require__('a821')['createComponent'](__webpack_require__("4fa2c"))
        })
    },
    [['components/dp-cover/dp-cover-create-component']]
]);
