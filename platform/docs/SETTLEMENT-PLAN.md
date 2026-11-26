# 结算分账（M05 结算分账）

> 队列：Batch #20 · M05 订单 / 支付 / 结算分账
> API：`/api/v1/settlements/plans`（4 个路由）
> 迁移：`database/078_settlement_plan.sql`（仅新增，幂等）
> 测试：`tests/batch20-settlement.php`

## 1. 目标与边界

结算分账域承接「订单履约完成 → 结算计划 → 复核 → 放款」链路：

- 金额公式：`seller_net = gross_amount − commission_amount − qc_amount − logistics_amount − refund_amount`，
  净额为负直接 422 拒绝；
- 状态机 draft → pending_review → approved → released，取消为终态；
- 每次流转写 submitted_at/approved_at/released_at/cancelled_at 并追加幂等事件；
- 不删除结算计划与事件；仓储异常转换为 `procurement_unavailable(503)`，不泄漏 SQL。

## 2. 数据表

### `sc_trade_settlement`

| 字段 | 说明 |
|---|---|
| `plan_no` | 结算计划编号（`STL-YYYYMMDD-XXXXXX`），创建幂等键 |
| `order_no` / `seller_code` / `seller_name` | 关联订单与卖家 |
| `gross_amount` / `commission_amount` / `qc_amount` / `logistics_amount` / `refund_amount` / `seller_net` | 金额口径 |
| `currency` | 币种（3 位大写） |
| `status` | draft / pending_review / approved / released / cancelled |
| `cycle` | T+1 / T+7 / T+30 |
| `dedupe_key` | 客户端幂等键（唯一） |
| `version` | 乐观锁版本 |
| `created_at` / `updated_at` / `submitted_at` / `approved_at` / `released_at` / `cancelled_at` | 时间线 |

### `sc_trade_settlement_event`

append-only：`event_type`（created/submitted/approved/released/cancelled）、
`from_status` / `to_status` / `message` / `actor` / `dedupe_key`（唯一幂等）/ `occurred_at`。

### 索引

- `uk_sc_trade_settlement_no(plan_no)`、`uk_sc_trade_settlement_dedupe(dedupe_key)`；
- `idx_sc_trade_settlement_cursor(id)`、`idx_sc_trade_settlement_seller_status(seller_code, status, id)`、
  `idx_sc_trade_settlement_order(order_no)`、`idx_sc_trade_settlement_status_created(status, created_at)`。

迁移只使用 `CREATE TABLE IF NOT EXISTS`：无 `DROP` / `TRUNCATE` / `DELETE` / `ON DELETE CASCADE`。

## 3. 状态机

| 当前 | 允许动作 → 目标 |
|---|---|
| draft | submit → pending_review；cancel → cancelled |
| pending_review | approve → approved；cancel → cancelled |
| approved | release → released |
| released / cancelled | 终态，无动作 |

非法流转 → `409 procurement_conflict`；未知计划 → `404 procurement_not_found`；参数非法 → `422 invalid_request`。

## 4. API 契约

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/settlements/plans` | 列表：`status` / `cycle` / `order_no` / `seller_code` / `q` / `cursor` / `limit` |
| POST | `/api/v1/settlements/plans` | 幂等创建：新建 201，重复 200（`created=false`） |
| GET | `/api/v1/settlements/plans/summary` | 汇总 + KPI |
| GET | `/api/v1/settlements/plans/{plan_no}` | 详情 + 事件 |

错误码：`invalid_request(422)` / `procurement_not_found(404)` / `procurement_conflict(409)` /
`procurement_unavailable(503)` / `route_not_found(404)` / `method_not_allowed(405)`。

**降级**：当 061+ 迁移未执行、`sc_trade_settlement` 表不存在时，所有 GET 契约返回 **200 空数据**
（`items:[], count:0, summary:{...0}` + `notice`），不会返回 503；写接口仍为 503/4xx。

## 5. 服务层能力

`SettlementPlanService` 提供：

- `create()/safeCreate()`：幂等创建（plan_no / dedupe_key），默认佣金率 5%（可用 `commission_amount` 覆盖）；
- `transition()/safeTransition()`：submit / approve / release / cancel，非法流转结构化 409；
- `list()/detail()/events()/summary()` 及对应 `safe*()`：查询与结构化错误；
- `demoList()`：无数据库时的只读样例，页面/API 演示模式复用。

## 6. 安全与保留

- 只新增/更新，不删除；`retentionPolicy()` 声明 10 年保留，清理必须人工确认（`docs/DATABASE-DELETE-POLICY.md`）；
- 事件 `dedupe_key` 幂等；状态更新使用 `version` 乐观锁；
- 金额范围与净额非负校验；页面/API 输出结构化错误，不泄漏 SQL。
