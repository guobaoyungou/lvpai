# 认证与鉴权

## 双 Token 机制

登录 / 注册成功后颁发两个凭证：

| Token | 形态 | 默认有效期 | 用途 | 失效条件 |
|---|---|---|---|---|
| access_token | JWT HS256，请求头 `Authorization: Bearer <token>` | 7200 秒 | 每次业务请求携带 | 自然过期；登出（jti 拉黑）；**改密 / 重置密码后立即失效**（pv 密码版本机制） |
| refresh_token | 64 位 hex 随机串，JSON body 传递 | 2592000 秒（30 天） | 调 `/auth/token/refresh` 换新双 token | **轮换式**：每次刷新即作废旧串；登出；改密 / 重置（全端踢出） |

```json
{
  "access_token": "eyJhbGciOiJIUzI1NiIs...",
  "token_type": "Bearer",
  "expires_in": 7200,
  "refresh_token": "9f8e7d6c...",
  "refresh_expires_in": 2592000
}
```

## 身份类型（scope）

| scope | 获取方式 | 可调接口 |
|---|---|---|
| `member` 会员 | 手机号 / 微信 / 注册接口 | 用户、会员等级、商户入驻等会员接口 |
| `business` 商户 | `POST /v1/business/login` | 商户资料等商户接口 |

> ⚠ **scope 隔离**：会员 token 调商户接口、商户 token 调会员接口 → `403 / 1203`。两端凭证请分开存储，勿混用。

## JWT 声明（payload 可 base64 解码查看，无敏感信息）

| 声明 | 含义 |
|---|---|
| iss | 签发方 `api.eivie.cn` |
| sub | 会员 ID（mid） |
| aid | 租户 ID |
| scope | member / business |
| jti | token 唯一 ID（登出拉黑粒度） |
| iat / exp | 签发 / 过期时间戳 |
| pv | 密码版本号（改密/重置后提升，旧 token 立即失效） |
| bid | 商户 ID（仅 business scope） |

## 存量会话桥接（过渡期）

不带 Authorization 头时，v1 网关亦接受 URL 参数：

```
GET /v1/user/profile?session_id=<老H5会话串>
```

按 member 身份解析。**携带了 Authorization 头但校验失败时不再回退 session_id**（保证 401 语义明确）。新客户端请一律使用 Bearer token。

## 生命周期时序

```
登录 ──► 保存 access(2h) + refresh(30d)
  │
  ├─ 业务请求 401/1201 ──► /auth/token/refresh
  │      ├─ 成功 → 新双 token（旧 refresh 立即作废）→ 重试原请求
  │      └─ 401/1202 → 清凭证走登录页
  │
  ├─ 修改密码 / 忘记密码成功 → 本端与其他端全部失效（含未过期 access）→ 直接登录页
  │
  └─ 登出（建议携带 refresh_token）→ 当前 access 拉黑 + 该 refresh 作废
```

## 安全要点（对客户端）

1. refresh_token 等同 30 天长效凭证：加密存储、禁止写日志、禁止放 URL
2. 登录失败统一 1102 文案，UI 请勿区分「账号不存在 / 密码错误」（防枚举）
3. 密码规则：≥8 位且同时包含字母与数字（前后端双重校验）
