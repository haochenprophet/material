# 信用与账期（M05 信用与账期）

> 队列：Batch #21（仓储 / 服务 / 4 API）· Batch #22（扩展到 10 API + 页面 + 交互）
> API：`/api/v1/credit`（10 个路由）
> 页面：`/finance/credit`（需 `settlement.view`）
> 迁移：`database/080_credit_account.sql`（仅新增，幂等）
> 测试：`tests/batch21-credit-account.php`、`tests/batch22-credit-page.php`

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

## 3. API 契约（10 个路由）

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/credit/accounts` | 列表：`status/risk_level/buyer_id/q/cursor/limit` |
| POST | `/api/v1/credit/accounts` | 幂等开户（新建 201 / 重复 200） |
| GET | `/api/v1/credit/accounts/summary` | 汇总 + KPI（授信/已用/可用/逾期） |
| GET | `/api/v1/credit/accounts/{account_no}` | 账户详情 + 事件 + 可用动作 |
| GET | `/api/v1/credit/accounts/{account_no}/events` | 事件时间线（游标分页） |
| POST | `/api/v1/credit/accounts/{account_no}/adjust-limit` | 调整授信额度（不得低于已用） |
| POST | `/api/v1/credit/accounts/{account_no}/freeze` | 冻结账户 |
| POST | `/api/v1/credit/accounts/{account_no}/unfreeze` | 解除冻结 |
| POST | `/api/v1/credit/accounts/{account_no}/repay` | 登记还款（`amount` 必填） |
| GET | `/api/v1/credit/aging` | 账龄分析（0-30/31-60/61-90/90+ 分桶） |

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

## 5. 页面与交互（Batch #22）

- 路由 `/finance/credit`，权限 `settlement.view`（finance / admin）；
- KPI 五项、5 档状态 Tab（←/→/Home/End）、风险等级筛选与关键词搜索；
- 账龄分析区块：0-30 / 31-60 / 61-90 / 90+ 分桶账户数与已用额度；
- 列表 keyset 游标分页，`加载更多` 无脚本退化为链接；
- 详情区展示额度/账期/风险/信用分/事件时间线；动作表单（冻结/解冻/还款/关闭）与调额表单真实 POST（CSRF）；
- 390px 表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动；
- 键盘：`f` 冻结、`u` 解冻、`r` 还款、`l` 聚焦调额、`Esc` 返回列表；
- JSON 端点：`/finance/credit/rows.json`、`/summary.json`；
- 表单端点：`/finance/credit/create`、`/action`、`/adjust-limit`（CSRF + 失败回显，不泄漏 SQL）。

## 6. 安全与数据保留

- 仅新增表与行，不使用 `DELETE/TRUNCATE/DROP/ALTER ... DROP`，不建 `ON DELETE CASCADE`；
- 账户与事件保留 10 年（金融审计），任何清理需人工确认（见 `docs/DATABASE-DELETE-POLICY.md`）；
- 不写入任何密钥；外部发送 dry-run。
