# 调用约定

## 基础信息

| 项 | 值 |
|---|---|
| Base URL | `https://api.eivie.cn/v1` |
| 协议 | 强制 HTTPS（TLS ≥ 1.2），HTTP 80 自动 301 |
| 请求格式 | `Content-Type: application/json; charset=utf-8` |
| 响应格式 | `{"code": 0, "message": "ok", "data": {...}}` |
| 字段命名 | snake_case |

## 数据格式约定

### 时间

响应一律 **ISO8601 带时区**：`2026-11-13T10:30:00+08:00`。请求入参中的日期（如 `birthday`）用 `YYYY-MM-DD`。

### 金额

**字符串两位小数（元）**：`"9.90"`。

> ⚠ 请勿将其转为 float 参与运算（精度丢失），应使用 decimal/字符串处理。

### 手机号

所有响应中的手机号均为脱敏形态 `138****9999`；完整号码仅在短信验证环节由服务端使用，任何接口不回显。

### 布尔/枚举

状态类字段用 `0/1` 小整数或明确枚举字符串，含义在各接口页标注。

## 响应结构

```json
// 成功：HTTP 200
{ "code": 0, "message": "ok", "data": { } }

// 失败：HTTP 4xx / 5xx（无 data 字段，message 可直接展示给用户）
{ "code": 1102, "message": "账号或密码错误" }
```

业务码全表见[错误码](errors.md)。

## 幂等（Idempotency-Key）

变更类接口（当前为 `POST /v1/member/levelup`，后续支付类接口同样适用）要求请求头：

```
Idempotency-Key: <每次用户操作生成的 UUID，重试时复用同一键>
```

- 600 秒内同会员 + 同键 → 返回首次处理结果（`message: "重复请求，返回原单"`）
- 同键但业务参数不同 → `409 / 1003`
- 缺失或超长（>64） → `400 / 1001`

## 跨域（CORS）

- 仅放行 `*.eivie.cn` 自有域名来源
- www 域页面跨域调用 api 域接口时，请为 POST 请求附加 `X-Requested-With: XMLHttpRequest` 请求头
- 预检（OPTIONS）由网关直通处理，客户端无需缓存

## 传输安全

禁止任何明文 HTTP 调用；证书校验失败时**不得**禁用验证。
