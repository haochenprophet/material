# 采购需求（M05 F01）

采购需求从录入到关闭的完整状态机与仓储/API/页面实现。对应批次 18 的
**50 条任务**（仓储 10 + 服务 10 + API 10 + 页面 10 + 交互 10）。

## 分层

| 层 | 类 / 文件 | 职责 |
|---|---|---|
| DDL | `database/072_purchase_requirement.sql` | `sc_purchase_requirement`（单头）+ `sc_purchase_requirement_event`（状态事件） |
| 仓储 | `app/Repository/PdoPurchaseRequirementRepository.php` | `req_no` / `dedupe_key` 双幂等创建、keyset 游标分页、乐观锁状态更新、幂等事件、汇总 |
| 领域 | `app/Domain/PurchaseRequirementService.php` | 状态机（7 态 10 条迁移）、结构化错误、事件留痕、KPI 与演示数据 |
| 异常 | `app/Domain/ProcurementException.php` | `code + message + status`，采购域三服务共用 |
| API | `app/Data/PurchaseRequirementApi.php` | 8 条 `/api/v1/procurement/requirements*` 路由 |
| 页面 | `views/pages/buyer-purchase-requirements.php` + `app/Data/PurchaseRequirementPageData.php` | `/buyer/requirements` 四态 + 详情 + 事件时间线 |
| 交互 | `public/assets/js/app.js`（`initPurchaseRequirements`） | 状态 Tab 键盘、`n` 聚焦新建、异步加载更多、表单异步提交与播报 |

## 表结构

`sc_purchase_requirement`：`req_no`（UNIQUE 幂等）、`dedupe_key`（可空 UNIQUE 客户端幂等）、
`buyer_id`、`title`、`category`、`qty`、`unit`、`target_price`、`currency`、`priority`、
`status`、`deadline`、`need_date`、`owner`、`note`、`version`（乐观锁）、
`created_at` / `updated_at` / `submitted_at` / `decided_at` / `closed_at`。

- 索引：`uk_sc_purchase_requirement_req_no`、`uk_sc_purchase_requirement_dedupe`、
  `idx_sc_purchase_requirement_cursor (id)`、`idx_sc_purchase_requirement_buyer_status (buyer_id,status,id)`、
  `idx_sc_purchase_requirement_status_deadline (status,deadline)`。
- 只新增行 / 更新状态：**没有任何 DELETE / TRUNCATE / DROP**；取消 = 状态变更，删除需人工确认
  （`docs/DATABASE-DELETE-POLICY.md`）。

`sc_purchase_requirement_event`：`req_no`、`event_type`、`from_status`、`to_status`、`message`、
`actor`、`dedupe_key`（UNIQUE 幂等）、`occurred_at`。

## 状态机

```text
draft ──submit──▶ submitted ──approve──▶ approved ──start_sourcing──▶ sourcing
  │                   │                      │                          │
  └──cancel──▶ cancelled ◀──cancel──────────┴─────────cancel──────────┘
                                                                  │
                                                        award ────▼
                                                            awarded ──close──▶ closed
                                                                  │
                                                             cancel ──▶ cancelled
```

- 合法迁移共 10 条（`PurchaseRequirementService::TRANSITIONS`）；
- 非法迁移返回 **409 `procurement_conflict`**；
- 终态 `closed` / `cancelled` 无可用动作，页面不渲染按钮；
- 每次迁移都写一条事件（`req_no + 目标状态 + version` 作为幂等键），重复提交不产生第二次变更。

## API 契约

| 方法 | 路径 | 说明 | 成功 |
|---|---|---|---|
| GET | `/api/v1/procurement/requirements` | 列表：`status`/`priority`/`buyer_id`/`q`/`cursor`/`limit` | 200 |
| POST | `/api/v1/procurement/requirements` | 幂等创建（`req_no` 或 `dedupe_key`） | 201 / 200 |
| GET | `/api/v1/procurement/requirements/summary` | 汇总 + KPI + 状态分布 | 200 |
| GET | `/api/v1/procurement/requirements/{req_no}` | 详情 + 事件 + 可用动作 | 200 |
| POST | `/api/v1/procurement/requirements/{req_no}/submit` | 提交审批 | 200 |
| POST | `/api/v1/procurement/requirements/{req_no}/approve` | 批准 | 200 |
| POST | `/api/v1/procurement/requirements/{req_no}/cancel` | 取消 | 200 |
| GET | `/api/v1/procurement/requirements/{req_no}/events` | 事件时间线（`cursor`/`limit`） | 200 |

统一响应 `{data, meta:{request_id,version,release}, error}`。

### 错误码

| code | HTTP | 触发 |
|---|---|---|
| `invalid_request` | 422 | 字段/游标/状态非法、数量 ≤ 0、币种非 3 位大写 |
| `procurement_not_found` | 404 | 需求编号不存在 |
| `procurement_conflict` | 409 | 非法状态流转（含并发乐观锁冲突） |
| `procurement_unavailable` | 503 | 仓储不可用 / 数据库未配置 |
| `route_not_found` | 404 | 未知子路径 |
| `method_not_allowed` | 405 | 方法不符 |

### 鉴权与限流

- 统一由 `Api` 层 `ApiAuth` 处理：`API_REQUIRE_TOKEN=1` 时校验 Bearer token 与 `read`/`write` scope，
  无 token 401、无 scope 403；
- 每个 token 每分钟固定窗口限流（`ApiRateLimiter`），超限 429 + `Retry-After: 60`；
- 页面与表单动作按会话 RBAC（`quote.create`）+ CSRF 保护，`POST` 后 `302` 跳回列表/详情。

## 页面与交互

- `/buyer/requirements`：KPI 四项 + 状态 Tab 八档 + 需求表 + 「加载更多」+ 详情/事件 + 新建表单；
- 四态：`ready` / `loading`（骨架屏 + `aria-busy`）/ `empty`（`CuiEmpty`）/ `error`（可重试）；
- 390px：表格转卡片（`data-label` 伪元素）、点击区 ≥ 44px、结果区预留 520px 防布局抖动；
- 键盘：`←/→` 切换状态、`Home/End` 首尾、`n` 聚焦新建表单、`Esc` 返回列表；
- 无脚本降级：「加载更多」显示真实链接，表单走原生 POST（服务端校验 + flash 提示）。

## 验收映射

| 验收点 | 证据 |
|---|---|
| 仓储幂等与游标分页 | `tests/batch18-purchase-requirement.php` 仓储段（幂等 / 命中 / 未命中 / 非法参数 / 两页不重叠） |
| 命中 / 未命中 / 非法参数 | 同上（`findRequirement` 命中与 null、游标非法、字段非法抛 `InvalidArgumentException`） |
| 领域服务无 SQL 泄漏 | `pr_no_sql_leak()` 断言：错误消息不含 `SQLSTATE`/`SELECT`/`PDOException`/表名 |
| 错误结构化 | `safe*` 返回 `{ok,data,error:{code,message,status}}` |
| 接口契约落文档 + 鉴权限流 | 本文档 + `api/openapi.json` + `ApiAuth`/`ApiRateLimiter` |
| 页面 200 / 语义 / 四态 | 页面段断言（h1 唯一、caption、scope、aria、骨架屏、空态、错误态） |
| 键盘 + 390px + 无抖动 | `layoutBudget()`（`ViewportBudget`）+ JS `initPurchaseRequirements` + CSS 媒体查询 |
