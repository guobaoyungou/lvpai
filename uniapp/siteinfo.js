// #ifdef H5
// H5 端：读取入口 html 注入的全局变量（uniacid 按商家 1~21，siteroot 同域），对齐原厂产物机制
var siteinfo = {
	uniacid: typeof uniacid !== 'undefined' ? uniacid : 1,
	siteroot: typeof siteroot !== 'undefined' ? siteroot : ('https://' + window.location.host)
};
// #endif
// #ifndef H5
// 小程序/APP 端：静态配置指向本站
var siteinfo = {"uniacid":"1","siteroot":"https://ai.eivie.cn"};
// #endif
module.exports = siteinfo;
