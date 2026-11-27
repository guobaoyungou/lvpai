# 用户 user

模块说明：会员个人资料。共 3 个接口，均需 **member token**。

---

## 个人信息

<p><span class="method m-get">GET</span><code>/v1/user/profile</code>　鉴权：member</p>

**响应示例**

```json
{"code":0,"message":"ok","data":{
  "mid":54030,"nickname":"艺为测试员","headimg":"","tel":"138****9999","sex":"男",
  "birthday":"1995-06-15","levelid":1,"level_name":"游客","money":"0.00","score":0,
  "created_at":"2026-11-13T11:27:05+08:00"}}
```

| 字段 | 类型 | 说明 |
|---|---|---|
| mid | int | 会员 ID |
| nickname / headimg / sex / birthday | string | 资料（sex：`男/女/0/1/2/空`） |
| tel | string | 脱敏手机号 |
| levelid / level_name | int / string | 当前会员等级 |
| money / score | string / int | 余额（元，两位小数字符串）/ 积分 |
| created_at | string | 注册时间 |

---

## 更新资料

<p><span class="method m-put">PUT</span><code>/v1/user/profile</code>　鉴权：member</p>

只传要改的字段（白名单外字段忽略）：

| 参数 | 类型 | 必填 | 校验 |
|---|---|---|---|
| nickname | string | ✗ | 1-30 字 |
| headimg | string | ✗ | 仅 `http(s)://` URL 或 `/` 开头站内路径（拦截 `javascript:` 等），≤255 |
| sex | string | ✗ | `男` / `女` / `0` / `1` / `2` / 空串 |
| birthday | string | ✗ | `YYYY-MM-DD` |

**成功**：`data: {"updated": <n>}`。手机号换绑为二期功能（走独立验证码流程）。

---

## 修改密码（全端踢出）

<p><span class="method m-put">PUT</span><code>/v1/user/password</code>　鉴权：member　限流：3次/分/会员</p>

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| old_password | string | ✓ | 原密码（md5/bcrypt 双算法兼容校验） |
| new_password | string | ✓ | ≥8 位含字母数字，且不得与原密码相同 |

**成功**：`data: {"kicked_sessions": <n>}`，message「密码修改成功，请使用新密码重新登录」。

> ⚠ 成功后**当前 token 立即失效**（含未过期 access，pv 机制）——客户端应清空本地凭证并跳转登录页，**勿尝试 refresh**。
> 存量从未设置过密码的账号返回 `2006`，请引导走[忘记密码](auth.md#忘记密码短信重置)。
