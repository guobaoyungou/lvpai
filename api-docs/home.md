# api.eivie.cn v1 开放接口文档

> 艺为 AI 平台对外 REST API。本站由 [Docsify](https://docsify.js.org) 驱动，内容即 Markdown——修改方式见[文档维护指南](maintain.md)。

<span class="chg chg-mod">API v1</span> <span class="chg chg-add">接口 18 个</span> <span class="chg chg-fix">状态：随灰度开关启用</span>

## 快速导航

| 分区 | 内容 |
|---|---|
| [更新日志](release-notes.md) | 各版本变更记录（新增 / 修改 / 废弃） |
| [通用规范](guide/conventions.md) | 协议、地址、数据格式、幂等、跨域 |
| [认证与鉴权](guide/auth.md) | 双 Token、scope 隔离、存量桥接 |
| [接口目录](api/system.md) | 按模块组织的 18 个接口明细 |

## 一分钟接入

```bash
# 1) 登录换取双 token
curl -s -X POST https://api.eivie.cn/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"tel":"13800001234","password":"YourPwd123"}'
# → data.access_token（2h）/ data.refresh_token（30天，轮换式）

# 2) 携带 token 访问
curl -s https://api.eivie.cn/v1/user/profile \
  -H "Authorization: Bearer <access_token>"
```

完整客户端时序（401 刷新、429 退避、改密踢出处理）见[接入示例](guide/examples.md)。

## 模块一览

| 模块 | 接口数 | 说明 |
|---|---|---|
| [system](api/system.md) | 1 | 健康检查 |
| [auth](api/auth.md) | 7 | 短信 / 注册 / 登录 / 微信登录 / 忘记密码 / 刷新 / 登出 |
| [user](api/user.md) | 3 | 个人资料查询 / 更新 / 修改密码（全端踢出） |
| [member](api/member.md) | 2 | 会员等级列表 / 申请升级（免费直效 · 付费建单） |
| [business](api/business.md) | 5 | 商户入驻（＝会员认证成商户）/ 状态 / 商户登录 / 资料 |

## 服务状态与灰度说明

服务随平台开关 `apiv1_module` 启用（当前默认关闭，业务联调前请联系平台开启）。开启后全部接口即时生效，无需客户端变更。未开启时访问 `/v1/*` 返回 404。

## 相关文档

- 《api.eivie.cn服务化开发方案.md》（仓库根）——架构设计与实施实录
- 《api.eivie.cnAPI接口文档.md》（仓库根）——单文件版接口文档（本站的内容源）
