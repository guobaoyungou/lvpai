# 接入示例

## 完整客户端时序（伪代码）

```javascript
// ── 凭证管理 ──────────────────────────────
const auth = {
  async login(tel, password) {
    const r = await post('/v1/auth/login', { tel, password });
    store.save(r.access_token, r.refresh_token);
    return r.user;
  },

  // 统一请求封装：自动带 token、401 自动刷新、429 退避
  async request(method, path, body, retry = 0) {
    const res = await fetch(BASE + path, {
      method,
      headers: {
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ' + store.access_token,
        // 跨域（www → api）时必须附带：
        'X-Requested-With': 'XMLHttpRequest',
        // 变更类接口必须附带（每次用户操作一个 UUID，重试复用）：
        // 'Idempotency-Key': uuid(),
      },
      body: body ? JSON.stringify(body) : undefined,
    });

    if (res.status === 429) {                       // 限流 → 指数退避
      if (retry >= 3) throw new Error('操作过于频繁，请稍后再试');
      await sleep(Math.pow(2, retry) * 1000);
      return this.request(method, path, body, retry + 1);
    }
    if (res.status === 401) {
      const { code } = await res.json();
      if (code === 1201 && !path.includes('token/refresh')) {
        const ok = await this.refresh();            // 1201 → 刷新后重试一次
        if (ok) return this.request(method, path, body);
      }
      store.clear(); location.href = '/login';      // 1202 / 刷新失败 → 登录页
      return;
    }
    return res.json();
  },

  async refresh() {
    try {
      const r = await post('/v1/auth/token/refresh', { refresh_token: store.refresh_token });
      store.save(r.access_token, r.refresh_token);  // 轮换：立即替换旧串
      return true;
    } catch (e) { return false; }
  },
};
```

## 场景串接示例

### 场景一：手机号用户首次接入

```bash
# 1. 发验证码 → 2. 注册（即登录）→ 3. 业务请求
curl -X POST https://api.eivie.cn/v1/auth/sms/send \
  -H 'Content-Type: application/json' -d '{"tel":"13800001234","scene":"register"}'

curl -X POST https://api.eivie.cn/v1/auth/register \
  -H 'Content-Type: application/json' \
  -d '{"tel":"13800001234","sms_code":"482913","password":"MyPwd1234"}'

curl https://api.eivie.cn/v1/user/profile -H "Authorization: Bearer $AT"
```

### 场景二：微信小程序静默登录

```javascript
// 小程序端
wx.login({
  success: async ({ code }) => {
    const r = await post('/v1/auth/wxlogin', {
      code, platform: 'wx',
      // 用户授权头像昵称后补传（可选）
      nickname: user.nickName, headimg: user.avatarUrl,
    });
    // r.user.mid —— 首次调用自动注册，之后用 PUT /user/profile 完善资料
  }
});
```

### 场景三：会员升级为商户（完整链路）

```bash
# 1. 会员登录 → 2. 提交入驻（待审核）→ 3. 查状态 → 4. 审核通过后商户登录
curl -X POST https://api.eivie.cn/v1/business/register \
  -H "Authorization: Bearer $MEMBER_AT" -H 'Content-Type: application/json' \
  -d '{"name":"示例商户","linkman":"张三","linktel":"13800001234",
       "address":"杭州市XX路1号","username":"shop001","password":"ShopPwd123"}'
# → {"code":0,"data":{"bid":114,"status":0,"status_text":"待审核"}}

curl https://api.eivie.cn/v1/business/apply/status -H "Authorization: Bearer $MEMBER_AT"
# 平台审核通过后（status=1）：

curl -X POST https://api.eivie.cn/v1/business/login \
  -H 'Content-Type: application/json' \
  -d '{"username":"shop001","password":"ShopPwd123"}'
# → business scope token（data.business.bid=114）
```

### 场景四：会员付费升级

```bash
curl -X POST https://api.eivie.cn/v1/member/levelup \
  -H "Authorization: Bearer $AT" -H 'Content-Type: application/json' \
  -H "Idempotency-Key: 550e8400-e29b-41d4-a716-446655440000" \
  -d '{"levelid":2}'
# → {"code":0,"data":{"payorderid":8821,"need_pay":1,"pay_url":"/pagesM/pay/pay?id=8821"}}
#   前端跳 pay_url 完成支付 → 回跳后 GET /v1/member/levels 确认 current=1
```
