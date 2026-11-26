# 支付意图（M05 支付）

> 队列：Batch #20 · M05 订单 / 支付 / 结算分账
> 页面：`/buyer/payments`（需 `quote.create`）
> API：`/api/v1/payments/intents`（10 个路由）
> 迁移：`database/077_payment_intent.sql`（仅新增，幂等）
> 测试：`tests/batch20-payment.php`

## 1. 目标与边界

支付域承接「订单确认 → 支付意图 → 预授权 → 扣款 → 退款/取消」链路：

- created → authorized → captured → refunded，失败/取消为终态；
- 外部渠道通知一律 **dry-run**：不发起任何网络请求，只在详情 `notify_preview` 返回待发送内容；
- 每次流转写 authorized_at/captured_at/failed_at/refunded_at/cancelled_at 并追加 append-only 事件；
- 不删除支付单与事件；仓储异常转换为 `procurement_unavailable(503)`，不泄漏 SQL。

## 2. 数据表

### `sc_trade_payment`

| 字段 | 说明 |
|---|---|
| `payment_no` | 支付单号（`PAY-YYYYMMDD-XXXXXX`），创建幂等键 |
| `order_no` / `buyer_id` | 关联订单与买家 |
| `channel` | sandbox / wechat / alipay |
| `amount` / `currency` / `refunded_amount` | 金额与累计退款 |
| `status` | created / authorized / captured / failed / refunded / cancelled |
| `idempotency_key` | 客户端幂等键（唯一） |
| `external_ref` / `failure_reason` | 渠道流水与失败原因 |
| `version` | 乐观锁版本 |
| `created_at` / `updated_at` / `authorized_at` / `captured_at` / `failed_at` / `refunded_at` / `cancelled_at` | 时间线 |

### `sc_trade_payment_event`

append-only：`event_type`（created/authorized/captured/refunded/failed/cancelled）、
`from_status` / `to_status` / `message` / `actor` / `dedupe_key`（唯一幂等）/ `occurred_at`。

### 索引

- `uk_sc_trade_payment_no(payment_no)`、`uk_sc_trade_payment_idem(idempotency_key)`；
- `idx_sc_trade_payment_cursor(id)`、`idx_sc_trade_payment_buyer_status(buyer_id, status, id)`、
  `idx_sc_trade_payment_order(order_no)`、`idx_sc_trade_payment_status_created(status, created_at)`。

迁移只使用 `CREATE TABLE IF NOT EXISTS`：无 `DROP` / `TRUNCATE` / `DELETE` / `ON DELETE CASCADE`。

## 3. 状态机

| 当前 | 允许动作 → 目标 |
|---|---|
| created | authorize → authorized；fail → failed；cancel → cancelled |
| authorized | capture → captured；fail → failed |
| captured | refund → refunded（部分退款保持 captured，累计 refunded_amount） |
| failed / refunded / cancelled | 终态，无动作 |

非法流转 → `409 procurement_conflict`；未知支付单 → `404 procurement_not_found`；参数非法 → `422 invalid_request`。

## 4. API 契约

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/payments/intents` | 列表：`status` / `channel` / `order_no` / `buyer_id` / `cursor` / `limit` |
| POST | `/api/v1/payments/intents` | 幂等创建：新建 201，重复 200（`created=false`） |
| GET | `/api/v1/payments/intents/summary` | 汇总 + KPI |
| GET | `/api/v1/payments/intents/{payment_no}` | 详情 + 事件 + `notify_preview`（dry-run） |
| GET | `/api/v1/payments/intents/{payment_no}/events` | 事件时间线（游标分页） |
| POST | `/api/v1/payments/intents/{payment_no}/authorize` | 预授权 |
| POST | `/api/v1/payments/intents/{payment_no}/capture` | 扣款 |
| POST | `/api/v1/payments/intents/{payment_no}/refund` | 退款（可部分） |
| POST | `/api/v1/payments/intents/{payment_no}/cancel` | 取消 |
| POST | `/api/v1/payments/intents/{payment_no}/fail` | 标记失败 |

错误码：`invalid_request(422)` / `procurement_not_found(404)` / `procurement_conflict(409)` /
`procurement_unavailable(503)` / `route_not_found(404)` / `method_not_allowed(405)`。

**降级**：当 061+ 迁移未执行、`sc_trade_payment` 表不存在时，所有 GET 契约返回 **200 空数据**
（`items:[], count:0, summary:{...0}` + `notice`），不会返回 503；写接口仍为 503/4xx。

## 5. 页面与交互

- `/buyer/payments`：状态 Tab（7 档，`role=tablist`，←/→/Home/End）、渠道筛选、KPI 五项、列表与详情；
- 四态：ready / loading（骨架 + `aria-busy=true`）/ empty / error（可重试）；
- 详情：渠道、金额、累计退款、渠道流水、失败原因、事件时间线；动作按钮为真实 POST 表单（CSRF）；
- 页面顶部固定提示「外部渠道通知为 dry-run」；
- 无脚本时动作退化为普通表单提交；`app.js` 的 `initPayments()` 提供 Tab 键盘、加载更多、刷新 KPI、异步表单与 `n/p/r/Esc` 快捷键；
- 390px：表格转卡片、点击区 ≥44px、结果区预留 520px 高度避免布局抖动（`app-extra.css` 的 `pay-*` 规则）。

## 6. 安全与保留

- 只新增/更新，不删除；`retentionPolicy()` 声明 10 年保留，清理必须人工确认（`docs/DATABASE-DELETE-POLICY.md`）；
- 事件 `dedupe_key` 幂等；状态更新使用 `version` 乐观锁；
- 退款金额校验 0 < 退款 ≤ 支付金额；页面输出转义、表单 CSRF；
- 外部通知 dry-run（不发送），避免测试/演示环境触达真实渠道。
