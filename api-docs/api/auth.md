# 认证 auth

模块说明：会员账号生命周期。共 7 个接口，全部公开（无需 token）。

鉴权背景请先阅读 [认证与鉴权](../guide/auth.md)。

---

## 发送短信验证码

<p><span class="method m-post">POST</span><code>/v1/auth/sms/send</code>　鉴权：公开　限流：1次/分/手机号（超限封禁30分钟）</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| tel | string | ✓ | 11 位手机号（1 开头） |
| scene | string | ✓ | `register` 注册 / `login` 登录 / `reset` 重置密码 |

**行为**：验证码 6 位、5 分钟有效、错 5 次作废、一次性使用。register 场景要求手机号**未注册**；login/reset 场景要求**已注册**。

**成功**：`data: {"sent": 1}`

**典型错误**：`1101`（register 场景已注册）、`1102`（login/reset 场景未注册）、`1500`（短信通道异常，message 透传原因）

---

## 注册

<p><span class="method m-post">POST</span><code>/v1/auth/register</code>　鉴权：公开　限流：3次/分/IP</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| tel | string | ✓ | 手机号 |
| sms_code | string | ✓ | 验证码（scene=register） |
| password | string | ✓ | ≥8 位且含字母与数字；bcrypt 存储 |
| invite_code | string | ✗ | 邀请码（建立邀请关系） |

**成功**（注册即登录，直接颁发双 token）

```json
{"code":0,"message":"ok","data":{
  "access_token":"eyJ...","token_type":"Bearer","expires_in":7200,
  "refresh_token":"9f8e...","refresh_expires_in":2592000,
  "user":{"mid":54029,"nickname":"用户9999","headimg":"","tel":"138****9999",
          "levelid":1,"money":"0.00","score":0,"created_at":"2026-11-13T07:01:47+08:00"}}}
```

**典型错误**：`1002` 验证码错误、`1101` 已注册（含并发重复）。

---

## 登录（密码 / 验证码二选一）

<p><span class="method m-post">POST</span><code>/v1/auth/login</code>　鉴权：公开　限流：5次/分（账号+IP 双维度）</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| tel | string | ✓ | 手机号 |
| password | string | 二选一 | 密码登录；存量 md5 密码命中后自动升级 bcrypt（对调用方透明） |
| sms_code | string | 二选一 | 验证码登录（scene=login）；与 password 同传时以 password 为准 |

**成功**：同「注册」响应结构。**典型错误**：`1102`（统一文案防枚举）、`1103` 冻结、`1002` 验证码错误。

---

## 微信登录（未注册自动静默注册）

<p><span class="method m-post">POST</span><code>/v1/auth/wxlogin</code>　鉴权：公开　限流：3次/分/IP</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| code | string | ✓ | 小程序 `wx.login()` code 或公众号网页授权 code（`A-Za-z0-9_-=`，≤256） |
| platform | string | ✗ | `wx` 小程序（默认）/ `mp` 公众号 |
| nickname | string | ✗ | 授权昵称（首次注册写入，≤30 字） |
| headimg | string | ✗ | 授权头像 URL（首次注册写入，≤255） |

**行为**：

1. code 换 openid/unionid（小程序 `jscode2session` 含第三方平台模式；公众号网页授权）
2. openid 匹配会员 → 未命中用 unionid 打通并回填 openid
3. 仍未命中 → **自动注册**（昵称缺省「微信用户+随机号」，可经 `PUT /user/profile` 完善）
4. 颁发 member 双 token（响应同「注册」）

**典型错误**：`1002`（微信侧错误，message 透传如 `invalid code`）、`1500`（平台未配置小程序）、`1103` 冻结。

---

## 忘记密码（短信重置）

<p><span class="method m-post">POST</span><code>/v1/auth/password/reset</code>　鉴权：公开　限流：3次/分/账号</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| tel | string | ✓ | 已注册手机号 |
| sms_code | string | ✓ | 验证码（scene=reset） |
| new_password | string | ✓ | 新密码（强度规则同注册） |

**行为**：校验通过 → bcrypt 落库 → **提升密码版本 + 删除全部会员会话**（所有端的 access 立即失效、refresh 全部作废）。

**成功**：`data: {"done":1}`，message「密码重置成功，请使用新密码登录」。

---

## 刷新 Token（轮换式）

<p><span class="method m-post">POST</span><code>/v1/auth/token/refresh</code>　鉴权：公开　限流：5次/分/IP</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| refresh_token | string | ✓ | 当前持有的 refresh token |

**成功**：全新双 token（结构同登录响应的 token 部分，不含 user）。**旧 refresh 立即作废**——请用新串替换存储；旧串二次使用返回 `1202`。

---

## 登出

<p><span class="method m-post">POST</span><code>/v1/auth/logout</code>　鉴权：member token</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| refresh_token | string | 建议 | 不传则仅当前 access 拉黑（2h 内），refresh 仍可续期 |

**成功**：`data: {"done":1}`，幂等。
