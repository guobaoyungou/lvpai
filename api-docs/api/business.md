# 多商户 business

模块说明：多商户体系。业务模型：**先成为会员，再申请入驻商户**（商户注册＝会员认证成商户）→ 平台后台审核 → 审核通过后用商户端账号登录获得 business token。

共 5 个接口。

---

## 商户入驻申请（＝会员认证成商户）

<p><span class="method m-post">POST</span><code>/v1/business/register</code>　鉴权：member token　限流：3次/分</p>

| 参数 | 类型 | 必填 | 校验 |
|---|---|---|---|
| name | string | ✓ | 商户名称 |
| linkman | string | ✓ | 联系人姓名 |
| linktel | string | ✓ | 联系人手机号（11 位） |
| address | string | ✓ | 经营地址 |
| username | string | ✓ | 商户端登录账号：3-30 位字母/数字/下划线/中文，**全站唯一** |
| password | string | ✓ | 商户端密码：≥8 位含字母数字 |
| tel | string | ✗ | 客服电话 |
| cid | string | ✗ | 商户分类 ID（分类费率优先于平台默认） |
| logo / pics | string | ✗ | 门头照 / 相册图 |
| zhengming | string | ✗ | 资质证明图 |
| longitude / latitude | string | ✗ | 经纬度 |

**行为**：事务创建待审核商户（status=0，费率按 分类 → 平台默认 逐级取值）+ 商户端账号；结果由平台后台审核。

**成功**

```json
{"code":0,"message":"提交成功","data":{
  "bid":114,"status":0,"status_text":"待审核",
  "notice":"申请已提交，审核结果将以站内消息通知；审核通过后可用商户账号登录"}}
```

**典型错误**：`2003` 名下已有待审/已过商户、`2004` 账号名已存在、`1001`。

---

## 申请 / 商户状态查询

<p><span class="method m-get">GET</span><code>/v1/business/apply/status</code>　鉴权：member token</p>

**响应示例**

```json
{"code":0,"message":"ok","data":{
  "applied":1,"bid":114,"name":"验收测试商户","status":0,"status_text":"待审核",
  "reason":"","endtime":"","created_at":"2026-11-13T07:05:11+08:00"}}
```

| 字段 | 说明 |
|---|---|
| applied | 0 = 从未申请（此时仅返回此字段） |
| status / status_text | `0` 待审核 / `1` 已通过 / `2` 已驳回（看 reason）/ `3` 已停用 |
| reason | 驳回原因 |
| endtime | 商户资格到期时间 |

被驳回后可修改资料重新提交（再次调用入驻接口覆盖）。

---

## 商户登录

<p><span class="method m-post">POST</span><code>/v1/business/login</code>　鉴权：公开　限流：5次/分（账号+IP 双维度）</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| username | string | ✓ | 商户端账号 |
| password | string | ✓ | 商户端密码 |

**前置条件**：商户已审核通过（status=1），否则 `1104`（message 区分「尚未通过审核 / 已驳回+原因 / 状态异常」）。

**成功响应**（business token，注意 `data.business` 而非 `user`）

```json
{"code":0,"message":"ok","data":{
  "access_token":"eyJ...","token_type":"Bearer","expires_in":7200,
  "refresh_token":"...","refresh_expires_in":2592000,
  "business":{
    "bid":114,"name":"验收测试商户","logo":"","cid":"0","linkman":"测试联系人",
    "linktel":"138****9999","address":"杭州市验收路1号","status":1,"is_open":1,
    "start_hours":"09:00","end_hours":"21:00","feepercent":10,"money":"0.00",
    "endtime":"2027-11-13T07:07:52+08:00","created_at":"2026-11-13T07:05:11+08:00"}}}
```

> 商户 refresh 同为轮换式；商户状态变更（驳回/停用）后旧 refresh 不可续期（刷新时返回 1202）。

---

## 商户资料读取

<p><span class="method m-get">GET</span><code>/v1/business/profile</code>　鉴权：business token</p>

响应：`data` 为商户对象（字段同上方 `business`）。手机号脱敏、不含收款/结算配置。

---

## 商户资料自助更新

<p><span class="method m-put">PUT</span><code>/v1/business/profile</code>　鉴权：business token</p>

可改白名单字段（只传要改的）：

| 字段 | 校验 |
|---|---|
| logo / pics / desc / content | 品牌展示内容 |
| tel | 客服电话 `[\d\-]{5,20}` |
| weixin / address / longitude / latitude | 联系与位置 |
| start_hours / end_hours | 营业时间 `HH:MM` |
| is_open | `1` 营业 / `0` 打烊 |
| return_name / return_tel / return_address | 退货信息 |

**成功**：`data: {"updated": <n>}`。

> 店铺名称与费率不在白名单（改动需平台后台重审）。
