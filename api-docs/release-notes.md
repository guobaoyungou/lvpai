# 更新日志

> 记录规则：每个对外发布版本一条记录，**新版本在最上方**。变更分四类：<span class="chg chg-add">新增</span><span class="chg chg-mod">修改</span><span class="chg chg-dep">废弃</span><span class="chg chg-fix">修复</span>。接口变更须注明模块与影响面。

---

## v1.2　2026-11-13　（M1 认证补齐）

**范围**：认证与用户模块增强。对应实现 commit `d10f857c`。

| 类型 | 接口/能力 | 说明 |
|---|---|---|
| <span class="chg chg-add">新增</span> | `POST /auth/wxlogin` | 微信登录（小程序 jscode2session 含第三方平台模式 / 公众号网页授权双通道；openid→unionid 打通；未注册自动静默注册） |
| <span class="chg chg-add">新增</span> | `POST /auth/password/reset` | 忘记密码（短信验证码重置，重置后全端踢出） |
| <span class="chg chg-add">新增</span> | `PUT /user/profile` | 更新资料（nickname/headimg/sex/birthday 白名单；headimg 显式格式校验拦截 XSS） |
| <span class="chg chg-add">新增</span> | `PUT /user/password` | 修改密码（旧密码双算法校验 → bcrypt → 全端踢出） |
| <span class="chg chg-mod">修改</span> | `POST /auth/sms/send` | `scene` 参数新增取值 `reset`（忘记密码场景） |
| <span class="chg chg-fix">修复</span> | 鉴权机制 | 修复设计缺口：改密/重置后未过期的 access token 仍可用——引入**密码版本号（pv）**机制，改密后旧 access 立即失效（实测验证） |
| <span class="chg chg-add">新增</span> | 错误码 | `2006` 账号未设置过密码（引导走重置） |

---

## v1.1　2026-11-13　（M6 多商户域 + M1 核心）

**范围**：多商户体系与认证核心上线。对应实现 commit `fc16a7f0`。

| 类型 | 接口/能力 | 说明 |
|---|---|---|
| <span class="chg chg-add">新增</span> | `POST /business/register` | 商户入驻申请（＝会员认证成商户：ddwx_business 待审核 + 自动建商户端账号，零新表） |
| <span class="chg chg-add">新增</span> | `GET /business/apply/status` | 申请/商户状态查询（含驳回原因） |
| <span class="chg chg-add">新增</span> | `POST /business/login` | 商户登录（未过审 1104 拦截；business scope token 携带 bid） |
| <span class="chg chg-add">新增</span> | `GET /business/profile` | 商户资料读取（脱敏） |
| <span class="chg chg-add">新增</span> | `PUT /business/profile` | 商户资料自助更新（白名单字段） |
| <span class="chg chg-add">新增</span> | `GET /member/levels` | 可申请等级列表（条件/费用/进度） |
| <span class="chg chg-add">新增</span> | `POST /member/levelup` | 会员升级（免费直效复用存量置效 / 付费走 type=member_levelup 存量链路；需幂等键） |
| <span class="chg chg-add">新增</span> | `POST /auth/sms/send`、`/auth/register`、`/auth/login`、`/auth/token/refresh`、`/auth/logout` | 认证核心（bcrypt + 存量 md5 登录透明升级；轮换式 refresh） |
| <span class="chg chg-add">新增</span> | `GET /user/profile` | 个人信息（脱敏输出） |
| <span class="chg chg-add">新增</span> | 鉴权体系 | token 双 scope（member/business）隔离；错误码 `1203` |
| <span class="chg chg-fix">修复</span> | 存量缺陷 | `Payorder::member_levelup_pay()` 的 `$is_default` 未定义（cid=0 免费升级必炸）——`||` 求值顺序等价修复 |

---

## v1.0　2026-11-13　（M0 骨架）

**范围**：v1 网关基础设施上线。对应实现 commit `0afc9d5b`。

| 类型 | 接口/能力 | 说明 |
|---|---|---|
| <span class="chg chg-add">新增</span> | `GET /ping` | 健康检查（网关链路自检：租户绑定/限流/身份注入） |
| <span class="chg chg-add">新增</span> | 网关 | `/v1` 路由组（`apiv1_module` 开关灰度）、JWT HS256 签发与校验（alg 硬编码/exp 必填/hash_equals）、平台租户 .env 绑定（fail-closed）、IP 粗限流、CORS（*.eivie.cn） |
| <span class="chg chg-add">新增</span> | 规范 | 响应三段式 `code/message/data`、错误码体系、金额字符串两位小数、ISO8601 时间 |

---

## 规划中（未发布）

| 版本 | 内容 |
|---|---|
| v1.3（M2） | VIP 订阅套餐：`GET /vip/plans`、`GET /vip/status`、`POST /vip/subscribe`、`GET /vip/records`；photo 下单权益抵扣联动 |
| v1.4（M3） | 支付通用链：`POST /pay/orders`、`GET /pay/orders/:id`、`POST /refund/apply`、`GET /refund/records` |
| v1.5（M4） | 账单与发票：`GET /bills`、`GET /bills/summary`、`GET /bills/:id`、`POST /invoices`、`GET /invoices` |

> 变更记录格式说明：新增接口列出完整路径与一句话说明；修改接口注明**行为差异**（老客户端是否受影响）；废弃接口注明**下线版本**与替代方案。
