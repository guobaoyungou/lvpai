# AI 照相馆：优惠券接入 + 失败兜底（2026-12-07）

分支 `feature/photo-coupon`｜站点 `/home/www/ai.eivie.cn`｜基线 `67f1ad3f`（tag `baseline-20261207`）

## 一、为什么做这两件事

翻 `ddwx_photo_order` 发现试运行期 27 笔退款**全部是系统自动失败退款**，不是用户主动退：

| 失败原因 | 单数 | 时间窗 | 结论 |
|---|---|---|---|
| OT_BALANCE: AI点数余额不足 | 14 | 12-02 16:16–16:54（38 分钟） | 引擎侧点数耗尽，已修复 |
| SpecCrop：未知规格 | 9 | 12-04 10:50–11:05 | 引擎 SPECS 表缺规格，包已更新 |
| 成品保存失败 | 3 | 分散 | 存储瞬时故障 |
| 引擎响应异常(HTTP 404) | 1 | — | 工作流配置漂移 |

同时 `retry_count` 全为 0，说明 `status()` 里"60s 未派发补发 / 90s 引擎对账"的补偿实际从未生效。真正缺的不是"再试一次"，而是两点：

1. **引擎不可用时照常接单收款** → 收完再退，体验极差；
2. **失败了没有二次入口** → 用户只能自己回首页重来。

因此本期范围定为：优惠券 + 失败兜底（引擎预检 + 再来一单），**不做"免费重试"**——失败已自动全额退款，免费重跑等于白送一次生成成本。

## 二、优惠券：为什么不复用商城券表

`ddwx_coupon` 有 31 张在用，字段含 `type`（代金/折扣）、`fwtype`（1类目/2商品/≥3全场）、`productids`、`fwscene`。核查 `app/custom/OrderCustom.php`、`ApiOrder.php`、`ShopOrder.php`：

- 三处**完全不校验 `fwscene`**（grep 命中 0）；
- `fwtype >= 3` 一律按"全场通用"处理。

也就是说没有任何安全的 `fwtype` 值能让商城券只作用于照相馆——一旦复用，照相馆券会被商城订单消费掉。**结论：独立建表，零侵入商城券引擎。**

代价：后台券管理要单独做。当前用 `install/photo_coupon_cli.php` 命令行闭环（创建/发放/停用/列表），与项目既有 `install/*` 脚本风格一致。

## 三、数据模型

```sql
ddwx_photo_coupon           -- 券模板
  id aid bid name
  type                       -- 1 代金券 / 2 折扣券
  money                      -- 代金券面额
  discount                   -- 折扣券：0.80 = 8 折
  minprice maxprice          -- 门槛 / 折扣券最高抵扣额
  tpl_ids                    -- 适用模板 id 逗号分隔，空 = 全部
  starttime endtime stock getnum perlimit status sort createtime

ddwx_photo_coupon_record    -- 发到会员手上的券
  id aid mid couponid couponname type money discount minprice maxprice tpl_ids
  starttime endtime
  status                     -- 0 未使用 / 1 已使用
  orderid usetime createtime
```

`ddwx_photo_order` 新增两列：`coupon_record_id int`、`coupon_money decimal(10,2)`。

## 四、接口与规则

| 接口 | 作用 |
|---|---|
| `ApiPhoto/couponList`（需登录）POST `template_id` | 返回该模板下当前会员**可用**券列表，按抵扣额倒序，含 `deduct` 预览值 |
| `ApiPhoto/createOrder` 新增 `coupon_record_id` | 下单时抵扣 |
| `ApiPhoto/reorder`（需登录）POST `order_id` | 「同款再做一张」，返回 `jump`（如 `theme.html?id=437&template=659`） |

金额规则：

- **抵扣基数是模板价，不含回执/邮寄等附加费**，券不抵附加费；
- 门槛 `minprice` 按模板价判断；
- 折扣券抵扣额 = `模板价 × (1 - discount)`，若 `maxprice > 0` 则封顶；
- 任何券的抵扣额不超过模板价；
- 仅支持**单模板金额单**（多模板合单会分摊歧义），点数单/免费单不参与；
- 券后 0 元：直接 `markPaidAndTrigger` 进入生成，不生成支付单。

前后端一致性：`theme.html` 只在单选 + 金额模式下调 `couponList`，按模板 id 缓存（`_couponForTpl`），换模板自动重查。

## 五、并发与资金安全（关键）

1. **校验前置**：所有券校验（归属、状态、有效期、门槛、模板范围）在建单**之前**完成，避免校验失败却已留下待支付脏单。
2. **核销乐观锁**：`where status=0` 更新，影响行数 0 视为被别人抢用 → 删除刚建的本单（此时还没有支付单，直接物理删除），返回"优惠券已被使用"。
3. **改价一致**：`photo_order.price` 同步改为券后价，`payorder.money` 也按券后总额生成，二者不会出现"支付单金额与原价不符"的资损。
4. **锁券超时释放**：下单即锁券，`ApiAuto::photoOrderAutoCheck` 第 4 步每 20 分钟扫一次——`status=0` 且创建超 30 分钟、支付单未支付 → 退券（`status=1→0, orderid=0`）、订单恢复原价、支付单金额同步恢复。避免用户下单不付款把券永久占死。
5. **退款回滚**：`completePhotoRefund` 里把券退回未使用，用户退款后券可再用。

## 六、失败兜底

**① 引擎可用性 fail-fast**（`NodeToolClient::engineHealthy($aid, $ttl=60)`）

基于 `pingStudio` 探测，结果写缓存 60s，等价一个轻量熔断。`createOrder` 在建单前调用，不可用则直接返回：

```json
{"status":0,"code":"engine_busy","msg":"AI 生成服务正在维护，请稍后再试（本次未扣费）"}
```

用户不会被扣钱，也不会产生退款单。

**② 再来一单**（`ApiPhoto/reorder` + `detail.html` 按钮 `btn-again-fail`）

失败单详情页出现「同款再做一张」，读原单的 `template_id/theme_id` 生成跳转链接回主题页，**正常计费**（不是免费重跑）。

## 七、验证记录（2026-12-07）

抵扣算法单测（反射直调 `_photoCouponDiscount`，10 用例全过）：

| 场景 | 期望 | 结果 |
|---|---|---|
| 满5减3 / 订单7元 | 抵 3.00 | PASS |
| 满5减3 / 订单4元 | 不可用 | PASS |
| 5元券 / 订单3元 | 抵 3.00（不超价） | PASS |
| 8折封顶1 / 订单10元 | 抵 1.00 | PASS |
| 8折无封顶 / 订单10元 | 抵 2.00 | PASS |
| 8折 / 订单0.70元 | 抵 0.14 | PASS |
| 限659券 / 用于657 | 不可用 | PASS |
| 折扣值 1.2 | 不可用 | PASS |
| 面额 0 | 不可用 | PASS |
| 免费模板 price=0 | 不可用 | PASS |

端到端（真实 HTTP + 真实登录态，测试会员与单据验证后已删除）：

- `couponList` → `deduct=0.50` ✅
- `createOrder`（模板 659，价 0.70，用满 0.5 减 0.5）→ 订单改价 **0.20**、`coupon_record_id` 落库、券 `status=1` 且 `orderid` 绑定、`payorder.money=0.20` ✅
- 同券二次下单 → 被拒「优惠券不存在或已使用」，且**无脏单** ✅

页面/接口烟测：`theme.html?id=437`、`detail.html`、`index.html`、`ApiPhoto/themes`、`ApiPhoto/couponList` 全部 200。

自测数据已全部清理（会员 4 个、订单 2 张、支付单 2 张、券记录若干）。

## 八、运营入口

```bash
cd /home/www/ai.eivie.cn

# 建券：满1元减1元，限 659/657 两个模板，每人限领1张
php install/photo_coupon_cli.php create --name=新客立减1元 --type=1 --money=1 \
  --minprice=1 --tpl_ids=659,657 --start=2026-12-08 --end=2026-12-31 --stock=1000 --perlimit=1

# 发券
php install/photo_coupon_cli.php issue --coupon=1 --mid=123 --num=1
php install/photo_coupon_cli.php issue --coupon=1 --all --num=1

# 停发（已发出的仍按各自有效期可用）
php install/photo_coupon_cli.php disable --coupon=1
```

## 九、遗留与建议

- **后台券管理界面未做**：如果运营要自助建券/看核销报表，需要补一个后台模块（`PhotoCoupon` 控制器 + 列表页），可复用现有 `install` 脚本里的字段口径。
- **多模板合单不支持用券**：当前直接拒绝。若确定要做，需要设计按比例分摊 + 部分退款时的券回滚比例，复杂度高。
- **熔断阈值**：现在是"ping 不通即熔断"。若后续出现"引擎活着但批量失败"，建议升级为按近 10 分钟失败率熔断（数据已有：`photo_order.error_msg` + `finish_time`）。
- **引擎余额预检**：12-02 那次是点数耗尽。可在 `engineHealthy` 里顺带查引擎账户余额，低于阈值提前告警而不是等失败。