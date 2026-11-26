# 信用与账期（M05 信用与账期）

> 队列：Batch #21 · M05 信用与账期（仓储 / 服务 / 4 个 API）；Batch #22 扩展到 10 个 API + 页面
> API：`/api/v1/credit/accounts`（Batch #21 交付 4 个路由）
> 迁移：`database/080_credit_account.sql`（仅新增，幂等）
> 测试：`tests/batch21-credit-account.php`

## 1. 目标与边界

信用域承接「开户 → 授信额度 → 账期 → 逾期/冻结 → 还款 → 关闭」链路：

- 额度口径：`available = credit_limit − used_amount`；调额不得低于已用额度；
- 状态机 `active ↔ overdue / frozen → active`，`closed` 为终态；非法流转 `409 procurement_conflict`；
- 还款登记减少已用额度；逾期账户还清后自动恢复 `active`；
- 开户以 `account_no / dedupe_key` 幂等；列表/详情/汇总/账龄走仓储；
- 不删除信用账户与事件；仓储异常转换为 `procurement_unavailable(503)`，不泄漏 SQL。

## 2. 数据表

### `sc_trade_credit_account`

| 字段 | 说明 |
|---|---|
| `account_no` | 信用账户编号（`CR-YYYYMMDD-XXXXXX`），创建幂等键 |
| `buyer_id` / `buyer_name` / `org_name` | 买家与企业 |
| `credit_limit` / `used_amount` | 授信额度 / 已用额度（可用额度由两者计算） |
| `due_days` | 账期天数 0-365 |
| `status` | active / overdue / frozen / closed |
| `risk_level` / `score` | low/medium/high 与 300-950 信用分 |
| `dedupe_key` | 客户端幂等键（唯一） |
| `version` | 乐观锁版本 |
| `created_at` / `updated_at` / `opened_at` / `frozen_at` / `overdue_at` / `closed_at` / `last_repay_at` | 时间线 |

### `sc_trade_credit_event`

append-only：`event_type`（opened/adjusted/frozen/unfrozen/overdue/repaid/closed）、
`amount` / `from_status` / `to_status` / `message` / `actor` / `dedupe_key`（唯一幂等）/ `occurred_at`。

### 索引

- `uk_sc_trade_credit_account_no(account_no)`、`uk_sc_trade_credit_account_dedupe(dedupe_key)`；
- `idx_sc_trade_credit_account_cursor(id)`、`idx_sc_trade_credit_account_status_created(status, created_at)`、
  `idx_sc_trade_credit_account_buyer(buyer_id, status)`、`idx_sc_trade_credit_account_risk(risk_level, status, id)`。

## 3. API 契约（Batch #21 交付 4 个路由）

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/credit/accounts` | 列表：`status/risk_level/buyer_id/q/cursor/limit` |
| POST | `/api/v1/credit/accounts` | 幂等开户（新建 201 / 重复 200） |
| GET | `/api/v1/credit/accounts/summary` | 汇总 + KPI（授信/已用/可用/逾期） |
| GET | `/api/v1/credit/accounts/{account_no}` | 账户详情 + 事件 + 可用动作 |

Batch #22 继续交付：`/events`、`/adjust-limit`、`/freeze`、`/unfreeze`、`/repay` 与 `/api/v1/credit/aging`。

错误码：`invalid_request(422)`、`procurement_not_found(404)`、`procurement_conflict(409)`、
`procurement_unavailable(503)`、`route_not_found(404)`、`method_not_allowed(405)`、`AUTH_ERROR(401)`。

鉴权与限流由 `Api` 层 `ApiAuth + ApiRateLimiter` 统一处理（`API_REQUIRE_TOKEN=1` 时 Bearer Token + 每分钟限流）。

### 表未就绪降级

`061+` 迁移未执行、`sc_trade_credit_account` 不存在时，所有 GET 路由返回 **200 空数据**：
列表 `items=[]`、详情 `account=null`、汇总全 0 KPI、账龄空桶，**不返回 503**。

## 4. 仓储与服务约定

- 仓储非法参数抛 `InvalidArgumentException`（命中 / 未命中 / 非法参数均有单测）；
- 乐观锁 `version` 冲突转 `409 procurement_conflict`；
- keyset 游标（`CursorPaginator`）禁止深分页；`limit` 1-100；
- 领域服务不把 SQL 泄漏给页面：只抛出 `ProcurementException` 的 code/message/status；
- 事件 `dedupe_key` 幂等：重复追加返回既有事件，不产生重复行。

## 5. 安全与数据保留

- 仅新增表与行，不使用 `DELETE/TRUNCATE/DROP/ALTER ... DROP`，不建 `ON DELETE CASCADE`；
- 账户与事件保留 10 年（金融审计），任何清理需人工确认（见 `docs/DATABASE-DELETE-POLICY.md`）；
- 不写入任何密钥；外部发送 dry-run。
