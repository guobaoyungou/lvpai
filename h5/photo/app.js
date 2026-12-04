/* ============================================================
 * AI 照相馆 · H5 公共脚本（零构建静态实现，P1 MVP）
 * 品牌文案/LOGO 由 ApiBrand 运行时下发，页面只保留中性兜底文字
 * 会话协议：与编译版 uniapp h5 共享 localStorage.session_id（裸字符串）
 * 接口协议：POST /index.php?s=/ApiXxx/method&aid=1&platform=h5&session_id=xx
 * 上传协议：POST ApiImageupload/uploadImg（multipart 字段名 file）
 * 跳转支付：location.href = /h5/index.html#/pagesM/pay/pay?id=<payorderid>
 * ============================================================ */
(function () {
  'use strict';

  /* ---------- 全局配置 ---------- */
  var CFG = {
    aid: 1,
    platform: 'h5',
    privacyVersion: '2026-11-12-v1',   // 隐私协议版本（与 privacy.html 保持同步，升版即重新弹窗）
    privacyKey: 'photo_privacy_v',
    sessionKey: 'session_id',
    brandKey: 'aigc_brand_v1'         // 品牌信息本地缓存（photo/selfie 共用，接口未到先用缓存避免首屏空白）
  };

  var SID = '';
  try { SID = localStorage.getItem(CFG.sessionKey) || ''; } catch (e) { SID = ''; }

  function saveSession(sid) {
    SID = sid || '';
    try { localStorage.setItem(CFG.sessionKey, SID); } catch (e) { }
  }

  /* ---------- 基础工具 ---------- */
  function $(sel) { return document.querySelector(sel); }
  function $all(sel) { return Array.prototype.slice.call(document.querySelectorAll(sel)); }

  /* 轻提示 */
  var toastTimer = null;
  function toast(msg, ms) {
    var box = $('#_toast');
    if (!box) {
      box = document.createElement('div');
      box.id = '_toast';
      box.style.cssText = 'position:fixed;left:50%;bottom:22%;transform:translateX(-50%);background:rgba(0,0,0,.75);color:#fff;padding:10px 22px;border-radius:22px;font-size:14px;z-index:9999;max-width:80vw;text-align:center;pointer-events:none;transition:opacity .2s;';
      document.body.appendChild(box);
    }
    box.textContent = msg;
    box.style.opacity = '1';
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { box.style.opacity = '0'; }, ms || 2200);
  }

  /* 简易 loading 遮罩 */
  function loading(on, text) {
    var mask = $('#_loading');
    if (!on) { if (mask) mask.style.display = 'none'; return; }
    if (!mask) {
      mask = document.createElement('div');
      mask.id = '_loading';
      mask.style.cssText = 'position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(255,255,255,.7);z-index:9998;display:flex;align-items:center;justify-content:center;flex-direction:column;';
      mask.innerHTML = '<div class="ph-spin" style="width:38px;height:38px;border:3px solid #e5e7eb;border-top-color:#4f46e5;border-radius:50%;animation:phrot .9s linear infinite;"></div><div style="margin-top:12px;color:#4b5563;font-size:14px;" id="_loading_txt"></div>';
      document.body.appendChild(mask);
      var st = document.createElement('style');
      st.textContent = '@keyframes phrot{to{transform:rotate(360deg)}}';
      document.head.appendChild(st);
    }
    mask.style.display = 'flex';
    $('#_loading_txt').textContent = text || '加载中…';
  }

  /* 金额格式化 */
  function money(v) {
    var n = parseFloat(v || 0);
    return n > 0 ? '¥' + n.toFixed(2) : '免费';
  }
  function moneyRaw(v) {
    return '¥' + parseFloat(v || 0).toFixed(2);
  }

  /* ---------- API 封装 ---------- */
  function apiUrl(method) {
    var url = '/index.php?s=/' + method + '&aid=' + CFG.aid + '&platform=' + CFG.platform;
    if (SID) url += '&session_id=' + encodeURIComponent(SID);
    return url;
  }

  /**
   * 调用 C 端接口
   * @param method 形如 'ApiPhoto/templates'
   * @param params POST 表单参数对象
   * @param cb    function(res) res 为服务端 JSON
   */
  function api(method, params, cb) {
    var body = [];
    params = params || {};
    Object.keys(params).forEach(function (k) {
      if (params[k] !== undefined && params[k] !== null) {
        body.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k]));
      }
    });
    fetch(apiUrl(method), {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.join('&'),
      credentials: 'same-origin'
    }).then(function (r) { return r.json(); })
      .then(function (res) { cb && cb(res); })
      .catch(function () { cb && cb({ status: 0, msg: '网络异常，请稍后重试' }); });
  }

  /**
   * 上传图片（ApiImageupload/uploadImg，multipart 字段名 file）
   * @param file  File 对象
   * @param cb    function(res) 成功时 res.url 为图片地址
   */
  function upload(file, cb) {
    var fd = new FormData();
    fd.append('file', file, file.name);
    fetch(apiUrl('ApiImageupload/uploadImg'), {
      method: 'POST',
      body: fd,
      credentials: 'same-origin'
    }).then(function (r) { return r.json(); })
      .then(function (res) { cb && cb(res); })
      .catch(function () { cb && cb({ status: 0, msg: '上传失败，请检查网络' }); });
  }

  /* ---------- 跳转 ---------- */
  /* 唤起编译版 app 统一登录页（hash 路由，登录表单/校验/接口均为平台既有实现） */
  function gotoLogin(backUrl) {
    var back = backUrl || (location.origin + location.pathname);
    location.href = '/h5/index.html#/pagesM/index/login?frompage=' + encodeURIComponent(back);
  }
  /* 唤起编译版 app 支付页（hash 路由） */
  function gotoPay(payorderid, backUrl) {
    var url = '/h5/index.html#/pagesM/pay/pay?id=' + payorderid;
    if (backUrl) url += '&tourl=' + encodeURIComponent(backUrl);
    location.href = url;
  }
  /* 支付后的静态页需经 uniapp webView 承载，不能直接作为 reLaunch 路由 */
  function themeOrderUrl(batchId, fromPay) {
    var url = location.origin + '/h5/photo/theme-order.html?batch=' + encodeURIComponent(batchId);
    if (fromPay) url += '&from=pay';
    return url;
  }
  function gotoThemePay(payorderid, batchId) {
    var target = '/pages/index/webView?url=' + encodeURIComponent(themeOrderUrl(batchId, true));
    gotoPay(payorderid, target);
  }
  function gotoDetail(orderId) {
    location.href = 'detail.html?id=' + orderId;
  }

  /* ---------- 隐私协议 ---------- */
  function privacyAgreed() {
    try { return localStorage.getItem(CFG.privacyKey) === CFG.privacyVersion; } catch (e) { return false; }
  }
  function agreePrivacy() {
    try { localStorage.setItem(CFG.privacyKey, CFG.privacyVersion); } catch (e) { }
  }

  /* ---------- 会话有效性探测（失败即视为未登录） ---------- */
  function looksLikeNeedLogin(res) {
    // 服务端协议：未登录返回 status=-1 + msg「请先登录」；部分老接口为 status=0
    return !!res && (res.status == -1 || (res.status == 0 && res.msg && /请先登录/.test(res.msg)));
  }

  /**
   * 登录态探测：ApiPhoto/orders 带 requireLogin，轻量可靠
   * @param cb function(loggedIn) 登录有效为 true，无 session/会话过期为 false
   */
  function checkLogin(cb) {
    if (!SID) { cb && cb(false); return; }
    api('ApiPhoto/orders', { page: 1 }, function (res) {
      cb && cb(!looksLikeNeedLogin(res));
    });
  }

  /* ---------- 品牌信息（后台 - 系统 - 系统设置：商家名称 / 商家 LOGO） ----------
   * 静态页无法服务端渲染，统一由 ApiBrand 运行时下发；
   * 接口未回/失败时用页面自带的中性兜底文字，不出现空白与品牌残留。
   */
  var brand = null;
  var titleLabel = null;   // 页面标题前缀（如「模板详情」），品牌到位后重放

  function readBrandCache() {
    try {
      var raw = localStorage.getItem(CFG.brandKey);
      if (!raw) return null;
      var o = JSON.parse(raw);
      return (o && o.name) ? o : null;
    } catch (e) { return null; }
  }

  /** 商家名称；未取到配置时返回调用方传入的兜底文案 */
  function brandName(fallback) {
    if (!brand) brand = readBrandCache();
    if (brand && brand.name) return brand.name;
    if (fallback) return fallback;
    return (brand && brand.default_name) || 'AI创作平台';
  }

  /** 商家 LOGO；无配置返回 ''（由调用方隐藏占位或用默认图） */
  function brandLogo(fallback) {
    if (!brand) brand = readBrandCache();
    if (brand && brand.logo) return brand.logo;
    return fallback || '';
  }

  /** 统一设置标题：「页面名 · 品牌名」；品牌未取到时只显页面名，不拼空后缀 */
  function setTitle(label) {
    if (label !== undefined && label !== null) titleLabel = label;
    if (titleLabel === null) return;
    var name = (brand && brand.name) ? brand.name : '';
    document.title = name ? titleLabel + ' · ' + name : titleLabel;
  }

  /** 图片加载失败：隐藏自身，只剩图片的容器一并隐藏，避免布局错位 */
  function hideBrokenLogo(img) {
    img.onerror = null;
    var def = img.getAttribute('data-brand-logo-fallback');
    if (def && img.src !== def) { img.src = def; return; }
    img.style.display = 'none';
    var box = img.parentNode;
    if (box && box.children.length === 1) box.style.display = 'none';
  }

  /** 把页面里的 [data-brand] 文本、[data-brand-logo] 图片换为当前品牌 */
  function applyBrand() {
    $all('[data-brand]').forEach(function (el) {
      el.textContent = brandName(el.textContent);
    });
    $all('[data-brand-logo]').forEach(function (img) {
      var logo = brandLogo(img.getAttribute('src'));
      if (img.src !== logo) {
        img.onerror = function () { hideBrokenLogo(img); };
        img.src = logo;
      }
    });
    setTitle();
  }

  /**
   * 加载品牌信息（免登录接口，不依赖 AI 引擎是否可用）
   * @param cb function(name) 回调当前商家名称，调用方无需自己判空
   */
  function loadBrand(cb) {
    applyBrand();
    api('ApiBrand/index', {}, function (res) {
      if (res && res.status == 1 && res.data && res.data.name) {
        brand = res.data;
        try { localStorage.setItem(CFG.brandKey, JSON.stringify(brand)); } catch (e) { }
        applyBrand();
      }
      cb && cb(brandName());
    });
  }

  window.PHOTO = {
    CFG: CFG,
    sid: function () { return SID; },
    saveSession: saveSession,
    $: $, $all: $all,
    toast: toast, loading: loading,
    money: money, moneyRaw: moneyRaw,
    api: api, upload: upload, gotoLogin: gotoLogin,
    gotoPay: gotoPay, gotoThemePay: gotoThemePay, themeOrderUrl: themeOrderUrl, gotoDetail: gotoDetail,
    privacyAgreed: privacyAgreed, agreePrivacy: agreePrivacy,
    looksLikeNeedLogin: looksLikeNeedLogin, checkLogin: checkLogin,
    brandName: brandName, brandLogo: brandLogo, setTitle: setTitle,
    applyBrand: applyBrand, loadBrand: loadBrand
  };

  /* 页面自动挂品牌：静态页无需各自手写调用，body 已解析即可替换 */
  function bootBrand() {
    if (titleLabel === null && document.title) titleLabel = document.title; // 页面中性标题即标题前缀
    loadBrand();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootBrand);
  } else {
    bootBrand();
  }
})();
