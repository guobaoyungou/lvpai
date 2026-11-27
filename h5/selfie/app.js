/* ============================================================
 * 猫头音AI · 自拍瞬间 H5 公共脚本（零构建静态实现，P1 MVP）
 * 克隆 h5/photo/app.js 范式；差异：
 *  - privacyKey 独立（selfie_privacy_v），版本号动态（storeInfo 返回，服务端强校验）
 *  - upload 走 ApiSelfie/upload（私有临时目录，返回 data.path）
 * 会话协议：与编译版 uniapp h5 共享 localStorage.session_id（裸字符串）
 * 接口协议：POST /index.php?s=/ApiXxx/method&aid=1&platform=h5&session_id=xx
 * 跳转支付：location.href = /h5/index.html#/pagesM/pay/pay?id=<payorderid>
 * ============================================================ */
(function () {
  'use strict';

  /* ---------- 全局配置 ---------- */
  var CFG = {
    aid: 1,
    platform: 'h5',
    privacyKey: 'selfie_privacy_v',   // 隐私协议版本存键（版本动态由 ApiSelfie/storeInfo 返回）
    sessionKey: 'session_id'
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
      mask.innerHTML = '<div class="ph-spin" style="width:38px;height:38px;border:3px solid #e5e7eb;border-top-color:#8b7bc7;border-radius:50%;animation:phrot .9s linear infinite;"></div><div style="margin-top:12px;color:#4b5563;font-size:14px;" id="_loading_txt"></div>';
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
   * @param method 形如 'ApiSelfie/storeInfo'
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
   * 上传自拍照（ApiSelfie/upload，multipart 字段名 file）
   * 与 photo 不同：走自拍专用临时私有目录，返回 res.data.path（站内路径）
   * @param file  File 对象
   * @param cb    function(res)
   */
  function upload(file, cb) {
    var fd = new FormData();
    fd.append('file', file, file.name);
    fetch(apiUrl('ApiSelfie/upload'), {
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
  function gotoPay(payorderid) {
    location.href = '/h5/index.html#/pagesM/pay/pay?id=' + payorderid;
  }
  /* 详情页带门店参数（返回时保店） */
  function gotoDetail(orderId, md) {
    location.href = 'detail.html?id=' + orderId + (md ? '&md=' + md : '');
  }

  /* ---------- 隐私协议（版本动态：与服务端 storeInfo 返回一致才视为已同意） ---------- */
  function privacyAgreed(version) {
    try { return localStorage.getItem(CFG.privacyKey) === version; } catch (e) { return false; }
  }
  function agreePrivacy(version) {
    try { localStorage.setItem(CFG.privacyKey, version); } catch (e) { }
  }

  /* ---------- 会话有效性探测（失败即视为未登录） ---------- */
  function looksLikeNeedLogin(res) {
    // 服务端协议：未登录返回 status=-1 + msg「请先登录」；部分老接口为 status=0
    return !!res && (res.status == -1 || (res.status == 0 && res.msg && /请先登录/.test(res.msg)));
  }

  window.SELFIE = {
    CFG: CFG,
    sid: function () { return SID; },
    saveSession: saveSession,
    $: $, $all: $all,
    toast: toast, loading: loading,
    money: money, moneyRaw: moneyRaw,
    api: api, upload: upload, gotoLogin: gotoLogin,
    gotoPay: gotoPay, gotoDetail: gotoDetail,
    privacyAgreed: privacyAgreed, agreePrivacy: agreePrivacy,
    looksLikeNeedLogin: looksLikeNeedLogin
  };
})();
