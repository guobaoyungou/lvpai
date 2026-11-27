# 接口限流

超出阈值返回 `HTTP 429 / code 1301`（message 含等待提示，必要时带 `Retry-After` 响应头）。**客户端必须实现指数退避，禁止立即重试**。

| 层级 | 范围 | 规则 |
|---|---|---|
| 网关 | 全部接口 | 60 次 / 分钟 / IP |
| `auth/sms/send` | 手机号维度 | 1 次/分，10 次/10 分钟；超限**封禁 30 分钟**（换 IP 无效） |
| `auth/login`、`business/login`、`auth/token/refresh` | 账号 + IP 双维度 | 5 次/分，20 次/10 分钟；超限封禁 15 分钟 |
| `auth/register`、`auth/wxlogin` | IP 维度 | 3 次/分 |
| `auth/password/reset` | 账号维度 | 3 次/分 |
| `business/register` | 会员维度 | 3 次/分 |
| `user/password` | 会员维度 | 3 次/分 |

## 客户端退避建议

```
收到 429
 ├─ 有 Retry-After 头 → 等待指定秒数后重试
 └─ 无头 → 指数退避：1s → 2s → 4s（上限 30s），连续 3 次失败后提示用户
```

> 服务端阈值可能按运营情况调整，本页为当前生效值；实际以响应为准。
