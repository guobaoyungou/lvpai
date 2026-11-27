# 会员等级 member

模块说明：会员等级体系（等级申请条件与费用由平台配置）。共 2 个接口，均需 **member token**。

---

## 可申请等级列表

<p><span class="method m-get">GET</span><code>/v1/member/levels</code>　鉴权：member</p>

**响应示例**

```json
{"code":0,"message":"ok","data":{
  "list":[{
    "levelid":1,"name":"游客","icon":"https://.../level_1.png","current":1,
    "can_apply":1,"need_check":0,"pay_money":"0.00",
    "condition":"无附加条件","condition_met":1,
    "explain":"1、享受消费送积分..."}],
  "order_money":"0.00","recharge_money":"0.00"}}
```

| 字段 | 类型 | 说明 |
|---|---|---|
| levelid / name / icon | — | 等级标识、名称、图标 |
| current | int | 是否当前等级 |
| can_apply | int | 是否开放申请 |
| need_check | int | 免费升级后是否仍需平台人工审核 |
| pay_money | string | 付费升级费用；`"0.00"` = 免费条件型 |
| condition / condition_met | string / int | 申请条件文案（含当前进度） / 是否已满足 |
| explain | string | 等级权益说明（富文本） |
| order_money / recharge_money | string | 累计已完结订单额 / 累计充值额（条件判定依据） |

---

## 申请升级

<p><span class="method m-post">POST</span><code>/v1/member/levelup</code>　鉴权：member　幂等：需 <code>Idempotency-Key</code> 头</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| levelid | int | ✓ | 目标等级（来自等级列表） |

**行为分支**

- **免费条件型**（pay_money=0.00 且条件满足）：立即提交——`need_check=0` 当场生效；`need_check=1` 进入人工审核
- **付费型**：创建升级订单返回支付参数，支付与置效走平台既有链路（`pay_url` 为通用收银页，H5/小程序均可跳转）

**成功 · 免费型**

```json
{"code":0,"message":"升级成功","data":{"orderid":1145,"ordernum":"L26111307270118255","need_pay":0,"done":1}}
```

**成功 · 付费型**

```json
{"code":0,"message":"提交成功，请完成支付","data":{
  "orderid":1146,"ordernum":"L261113081500111","payorderid":8821,
  "pay_money":"99.00","need_pay":1,"pay_url":"/pagesM/pay/pay?id=8821"}}
```

| 字段 | 说明 |
|---|---|
| orderid / ordernum | 升级订单 ID / 单号 |
| need_pay | 0 免费型 / 1 付费型 |
| payorderid | 统一支付单 ID（付费型） |
| pay_url | 收银页路径（付费型），拼 Base 域名跳转 |
| reward_msg | 升级奖励提示（有则返回，免费型） |
| need_check / notice | 需人工审核时返回 |

**典型错误**：`2001` 等级不可申请、`2002` 已是当前等级、`2005` 不满足条件（message 含差距）、`1001` 未带幂等键、`1003` 幂等键冲突。
