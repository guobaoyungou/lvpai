(global["webpackJsonp"]=global["webpackJsonp"]||[]).push([["components/dp-cover/dp-cover"],{"1e4c6":function(t,n,e){"use strict";var i=e("497c"),a=e.n(i);a.a},"29f6":function(t,n,e){"use strict";(function(t){Object.defineProperty(n,"__esModule",{value:!0}),n.default=void 0;var e={props:{params:{},data:{}},computed:{posLeft:function(){var t=this.params.left||0,n=2.2*(this.params.width||0)/7.5,e=100-n,i=Math.max(0,Math.min(t,e)),a=this.getSysInfo();if(a.windowWidth>750){var r=(a.windowWidth-750)/2,o=i/100*750,c=r+o;return c/a.windowWidth*100}return i},posTop:function(){var t=this.params.top||0,n=this.getSysInfo(),e=2.2*(this.params.height||0),i=n.windowWidth/n.windowHeight,a=e/7.5*i,r=100-a;return Math.max(0,Math.min(t,r))}},methods:{getSysInfo:function(){return this._sysInfo||(this._sysInfo=t.getSystemInfoSync()),this._sysInfo}}};n.default=e}).call(this,e("543d")["default"])},3666:function(t,n,e){"use strict";e.r(n);var i=e("29f6"),a=e.n(i);for(var r in i)"default"!==r&&function(t){e.d(n,t,(function(){return i[t]}))}(r);n["default"]=a.a},"497c":function(t,n,e){},"4fa2c":function(t,n,e){"use strict";e.r(n);var i=e("c4fc"),a=e("3666");for(var r in a)"default"!==r&&function(t){e.d(n,t,(function(){return a[t]}))}(r);e("1e4c6");var o,c=e("f0c5"),s=Object(c["a"])(a["default"],i["b"],i["c"],!1,null,null,null,!1,i["a"],o);n["default"]=s.exports},c4fc:function(t,n,e){"use strict";var i;e.d(n,"b",(function(){return a})),e.d(n,"c",(function(){return r})),e.d(n,"a",(function(){return i}));var a=function(){var t=this,n=t.$createElement;t._self._c},r=[]}}]);
;(global["webpackJsonp"] = global["webpackJsonp"] || []).push([
    'components/dp-cover/dp-cover-create-component',
    {
        'components/dp-cover/dp-cover-create-component':(function(module, exports, __webpack_require__){
            __webpack_require__('543d')['createComponent'](__webpack_require__("4fa2c"))
        })
    },
    [['components/dp-cover/dp-cover-create-component']]
]);
