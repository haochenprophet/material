# 订单真实数据链路（OrderLifecycleService）

## 链路

```text
placeOrder
  → 校验订单行/金额
  → 库存行锁 + 可用量校验
  → stock_balance.reserved += qty
  → stock_reservation active
  → sales_order + sales_order_line
  → payment created + idempotency_key
pay
  → payment succeeded
  → sales_order paid
settle
  → settlement + settlement_line
  → sales_order completed
cancel
  → reservation released
  → payment failed（仅 created/processing）
  → sales_order cancelled
```

## 事务

- 单一 PDO 事务覆盖下单、支付、结算、取消；
- MySQL 使用 `FOR UPDATE`，SQLite 测试自动降级；
- 失败回滚，不产生半成品；
- 无删除操作。

## 测试

`tests/order-lifecycle.php`：12 PASS

```text
下单 / 库存预占 / 支付单
支付成功 / 订单已支付
结算 / 净额 / 订单完成
幂等下单 / 库存不足拒绝
取消 / 释放预占
```

## 边界

- 尚未接入 HTTP 下单页/API，当前是服务层真实链路；
- 库存仅验证 `stock_balance`，未接批次/库位；
- 支付为持久化记录，未接真实渠道回调；
- 结算比例固定 5% 佣金 + 1% 服务费，待配置化。

---

# 订单生命周期（M05 订单）

> 队列：Batch #19 / #20 · M05 比价与选择 / 合同 / 订单
> 页面：`/buyer/orders`（需 `quote.create`；Batch #20 交付）
> API：`/api/v1/trade/orders`（10 个路由）
> 迁移：`database/076_order_lifecycle.sql`（仅新增，幂等）
> 测试：`tests/batch19-order.php`、`tests/batch20-order.php`

## 1. 目标与边界

订单域承接「合同/授标 → 下单一确认 → 支付 → 发货 → 完成」链路：

- 创建（pending_confirm）→ 确认（confirmed）→ 支付（paid）→ 发货（shipped）→ 完成（completed）；
- 确认前/已确认可取消（cancelled）；已支付后只允许继续履约，不允许直接取消；
- 每次流转写对应时间戳并追加 append-only 事件；不删除订单与事件。

仓储异常一律转换为 `procurement_unavailable(503)`，不向页面/JSON 泄漏 SQL。

## 2. 数据表

### `sc_trade_order`

| 字段 | 说明 |
|---|---|
| `order_no` | 订单编号（`SO-YYYYMMDD-XXXXXX`），创建幂等键 |
| `buyer_id` / `seller_code` / `seller_name` | 买卖双方 |
| `contract_no` | 关联合同编号（可为空） |
| `title` / `qty` / `unit` / `unit_price` / `amount` / `currency` | 订单要素 |
| `status` | pending_confirm / confirmed / paid / shipped / completed / cancelled |
| `source_type` / `source_no` | manual / contract / rfq + 来源单号 |
| `dedupe_key` | 客户端幂等键（唯一） |
| `version` | 乐观锁版本 |
| `created_at` / `updated_at` / `confirmed_at` / `paid_at` / `shipped_at` / `completed_at` / `cancelled_at` | 时间线 |

### `sc_trade_order_event`

append-only：`event_type`（created/confirmed/paid/shipped/completed/cancelled）、
`from_status` / `to_status` / `message` / `actor` / `dedupe_key`（唯一幂等）/ `occurred_at`。

### 索引

- `uk_sc_trade_order_no(order_no)`、`uk_sc_trade_order_dedupe(dedupe_key)`；
- `idx_sc_trade_order_cursor(id)`、`idx_sc_trade_order_buyer_status(buyer_id, status, id)`、
  `idx_sc_trade_order_contract(contract_no)`、`idx_sc_trade_order_status_created(status, created_at)`。

迁移只使用 `CREATE TABLE IF NOT EXISTS`：无 `DROP` / `TRUNCATE` / `DELETE` / `ON DELETE CASCADE`。

## 3. 状态机

| 当前 | 允许动作 → 目标 |
|---|---|
| pending_confirm | confirm → confirmed；cancel → cancelled |
| confirmed | pay → paid；cancel → cancelled |
| paid | ship → shipped |
| shipped | complete → completed |
| completed / cancelled | 终态，无动作 |

非法流转 → `409 procurement_conflict`；未知订单 → `404 procurement_not_found`；参数非法 → `422 invalid_request`。

## 4. API 契约

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/trade/orders` | 列表：`status` / `contract_no` / `buyer_id` / `q` / `cursor` / `limit` |
| POST | `/api/v1/trade/orders` | 幂等创建：新建 201，重复 200（`created=false`） |
| GET | `/api/v1/trade/orders/summary` | 汇总 + KPI |
| GET | `/api/v1/trade/orders/{order_no}` | 详情 + 事件 |
| GET | `/api/v1/trade/orders/{order_no}/events` | 事件时间线（游标分页） |
| POST | `/api/v1/trade/orders/{order_no}/confirm` | 确认订单 |
| POST | `/api/v1/trade/orders/{order_no}/pay` | 记录支付 |
| POST | `/api/v1/trade/orders/{order_no}/ship` | 发货 |
| POST | `/api/v1/trade/orders/{order_no}/complete` | 完成 |
| POST | `/api/v1/trade/orders/{order_no}/cancel` | 取消 |

错误码：`invalid_request(422)` / `procurement_not_found(404)` / `procurement_conflict(409)` /
`procurement_unavailable(503)` / `route_not_found(404)` / `method_not_allowed(405)`。

**降级**：当 061+ 迁移未执行、`sc_trade_order` 表不存在时，所有 GET 契约返回 **200 空数据**
（`items:[], count:0, summary:{...0}` + `notice`），不会返回 503；写接口仍为 503/4xx。

## 5. 页面与交互（Batch #20）

- `/buyer/orders`：状态 Tab（7 档，`role=tablist`，←/→/Home/End）、关键词搜索、KPI 五项、列表与详情；
- 四态：ready / loading（骨架 + `aria-busy=true`）/ empty / error（可重试）；
- 详情：订单要素、合同来源、状态进度（Stepper）、事件时间线；动作按钮为真实 POST 表单（CSRF）；
- 无脚本时动作退化为普通表单提交；`app.js` 的 `initOrders()` 提供 Tab 键盘、加载更多、刷新 KPI、异步表单；
- 390px：表格转卡片、点击区 ≥44px、结果区预留 520px 高度避免布局抖动。

## 6. 安全与保留

- 只新增/更新，不删除；`retentionPolicy()` 声明 7 年保留，清理必须人工确认；
- 事件 `dedupe_key` 幂等；状态更新使用 `version` 乐观锁；
- 金额/数量做有限范围校验；页面输出转义、表单 CSRF。
