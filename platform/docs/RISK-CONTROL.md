# 交易风控（M05/M06 交易风控）

> 队列：Batch #22 · M05 交易风控 / M06 多仓库存
> API：`/api/v1/risk`（10 个路由）
> 页面：`/admin/risk-control`（需 `admin.view`）
> 迁移：`database/081_trade_risk.sql`（仅新增，幂等）
> 测试：`tests/batch22-risk-control.php`

## 1. 目标与边界

交易风控承接「交易评估 → 人工复核 → 放行/拦截 → 关闭」链路：

- 风险分 = 基础分 10 + 命中规则权重之和（封顶 100）；
- 决策：`allow`（<40）/ `review`（40-69）/ `block`（≥70）；风险等级 low/medium/high 同步派生；
- 默认规则：大额（≥5 万，权重 30）、特大额（≥20 万，权重 55）、API/线下渠道（10）、特大额 API（10）；
- 状态机 `open → reviewing → released / blocked → closed`；评估结果 allow 直接 `released`、block 直接 `blocked`；
- 规则只可启停、不删除；评估以 `event_no / dedupe_key` 幂等；
- 拦截时外部黑名单通知一律 **dry-run**；仓储异常转换为 `procurement_unavailable(503)`，不泄漏 SQL。

## 2. 数据表

### `sc_trade_risk_event`

| 字段 | 说明 |
|---|---|
| `event_no` | 风控事件编号（`RK-YYYYMMDD-XXXXXX`），创建幂等键 |
| `order_no` / `buyer_id` / `buyer_name` / `channel` | 交易上下文（web/app/api/offline） |
| `amount` | 交易金额 |
| `score` / `risk_level` / `decision` | 风险分 0-100、等级、决策 allow/review/block |
| `status` | open / reviewing / released / blocked / closed |
| `rule_hits` | 命中的规则键（逗号分隔） |
| `reason` | 原因摘要 |
| `dedupe_key` | 客户端幂等键（唯一） |
| `version` | 乐观锁版本 |
| `created_at` / `updated_at` / `reviewed_at` / `released_at` / `blocked_at` / `closed_at` | 时间线 |

### `sc_trade_risk_rule`

规则键唯一：`rule_key` / `name` / `threshold` / `weight` / `status`（active/disabled）/ `description`；
空表时服务回退 `TradeRiskService::defaultRules()`，页面与 API 标注 `source=default`。

### 索引

- `uk_sc_trade_risk_event_no(event_no)`、`uk_sc_trade_risk_event_dedupe(dedupe_key)`；
- `idx_sc_trade_risk_event_cursor(id)`、`...(status, created_at)`、`...(decision, id)`、`...(order_no)`；
- `uk_sc_trade_risk_rule_key(rule_key)`、`idx_sc_trade_risk_rule_status(status, id)`。

## 3. API 契约（10 个路由）

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/risk/events` | 事件列表：`status/decision/risk_level/q/cursor/limit` |
| POST | `/api/v1/risk/evaluate` | 幂等评估（新建 201 / 重复 200） |
| GET | `/api/v1/risk/events/summary` | 汇总 + KPI（拦截金额 / 复核金额） |
| GET | `/api/v1/risk/events/{event_no}` | 详情 + 命中规则 + dry-run 预览 |
| GET | `/api/v1/risk/rules` | 规则列表（含启停状态） |
| POST | `/api/v1/risk/rules/{rule_key}/toggle` | 启用/停用规则（不删除） |
| POST | `/api/v1/risk/events/{event_no}/review` | 进入复核 |
| POST | `/api/v1/risk/events/{event_no}/release` | 放行 |
| POST | `/api/v1/risk/events/{event_no}/block` | 拦截（通知 dry-run） |
| POST | `/api/v1/risk/events/{event_no}/close` | 关闭事件 |

错误码：`invalid_request(422)`、`procurement_not_found(404)`、`procurement_conflict(409)`、
`procurement_unavailable(503)`、`route_not_found(404)`、`method_not_allowed(405)`、`AUTH_ERROR(401)`。

鉴权与限流由 `Api` 层 `ApiAuth + ApiRateLimiter` 统一处理（`API_REQUIRE_TOKEN=1` 时 Bearer Token + 每分钟限流）。

### 表未就绪降级

`061+` 迁移未执行、`sc_trade_risk_event` 不存在时，所有 GET 路由返回 **200 空数据**：
列表 `items=[]`、详情 `event=null`、汇总全 0 KPI、规则回退默认规则，**不返回 503**。

## 4. 页面与交互

- 路由 `/admin/risk-control`，权限 `admin.view`；
- 规则面板（启停按钮真实 POST）、KPI 五项、6 档状态 Tab（←/→/Home/End）、决策筛选与关键词搜索；
- 列表 keyset 游标分页，`加载更多` 无脚本退化为链接；
- 详情区展示风险分/命中规则/原因/事件与动作表单（复核/放行/拦截/关闭，真实 POST + CSRF）；
- 390px 表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动；
- 键盘：`v` 复核、`a` 放行、`b` 拦截、`Esc` 返回列表；
- JSON 端点：`/admin/risk-control/rows.json`、`/summary.json`、`/rules.json`；
- 表单端点：`/admin/risk-control/evaluate`、`/action`、`/rule`（CSRF + 失败回显，不泄漏 SQL）。

## 5. 安全与数据保留

- 仅新增表与行，不使用 `DELETE/TRUNCATE/DROP/ALTER ... DROP`，不建 `ON DELETE CASCADE`；
- 风控事件与规则保留 5 年（审计与申诉），任何清理需人工确认（见 `docs/DATABASE-DELETE-POLICY.md`）；
- 不写入任何密钥；外部黑名单通知 dry-run。
