# 系统 system

模块说明：网关自身的基础能力。共 1 个接口。

---

## 健康检查

<p><span class="method m-get">GET</span><code>/v1/ping</code>　鉴权：公开　限流：网关级</p>

可用性探针。无副作用、不查库，可作常驻监控。

**响应示例**

```json
{"code":0,"message":"ok","data":{"pong":1,"aid":1,"mid":0,"auth":"guest","time":"2026-11-13T07:02:30+08:00"}}
```

| 字段 | 类型 | 说明 |
|---|---|---|
| pong | int | 恒为 1 |
| aid | int | 平台租户 ID（网关 .env 绑定） |
| mid | int | 携带有效 token 时为会员 ID，否则 0 |
| auth | string | `authed`（已认证）/ `guest`（未认证） |
| time | string | 服务端时间（ISO8601） |

> 服务未启用（开关关闭）时本接口返回 404——它同时是「v1 服务是否开放」的判断依据。
