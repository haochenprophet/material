# 合同（M05 合同）

> 队列：Batch #19 · M05 比价与选择 / 合同 / 订单
> 页面：`/buyer/contracts`（需 `quote.create`）
> API：`/api/v1/contracts`（11 个路由）
> 迁移：`database/075_contract.sql`（仅新增，幂等）
> 测试：`tests/batch19-contract.php`（登记于 `bin/release-check.php`）

## 1. 目标与边界

合同域承接「比价授标 → 签约 → 生效 → 履约完成/终止」链路：

- 起草（draft）→ 提交签署（pending_sign）→ 签署（signed）→ 生效（active）→ 完成（completed）；
- 任意非终态可取消（cancelled），已签署/生效可终止（terminated）；
- 全程事件留痕（append-only），不删除任何合同与事件。

金额、签署方式、来源单号（RFQ/需求/订单）都可追溯；页面与 API 只读取领域服务返回的结构化结果，
仓储的 `PDOException` 会被转换成 `procurement_unavailable(503)`，不会把 SQL 泄漏到页面或 JSON。

## 2. 数据表

### `sc_trade_contract`

| 字段 | 说明 |
|---|---|
| `contract_no` | 合同编号（`CT-YYYYMMDD-XXXXXX`），创建幂等键 |
| `buyer_id` / `seller_code` / `seller_name` | 买卖双方 |
| `title` / `category` / `amount` / `currency` | 合同要素 |
| `status` | draft / pending_sign / signed / active / completed / terminated / cancelled |
| `source_type` / `source_no` | manual / rfq / requirement / order + 来源单号 |
| `sign_mode` | online / seal |
| `start_date` / `end_date` | 有效期 |
| `dedupe_key` | 客户端幂等键（唯一） |
| `version` | 乐观锁版本 |
| `created_at` / `updated_at` / `signed_at` / `terminated_at` | 时间线 |

### `sc_trade_contract_event`

历史事件 append-only：`event_type`（created/submitted/signed/activated/completed/terminated/cancelled）、
`from_status` / `to_status` / `message` / `actor` / `dedupe_key`（唯一，幂等）/ `occurred_at`。

### 索引

- `uk_sc_trade_contract_no(contract_no)`、`uk_sc_trade_contract_dedupe(dedupe_key)`；
- `idx_sc_trade_contract_cursor(id)`（keyset 游标）；
- `idx_sc_trade_contract_buyer_status(buyer_id, status, id)`、`idx_sc_trade_contract_status_end(status, end_date)`。

迁移只使用 `CREATE TABLE IF NOT EXISTS`：无 `DROP` / `TRUNCATE` / `DELETE` / `ON DELETE CASCADE`。

## 3. 状态机

| 当前 | 允许动作 → 目标 |
|---|---|
| draft | submit_sign → pending_sign；cancel → cancelled |
| pending_sign | sign → signed；cancel → cancelled |
| signed | activate → active；terminate → terminated |
| active | complete → completed；terminate → terminated |
| completed / terminated / cancelled | 终态，无动作 |

非法流转 → `409 procurement_conflict`；未知合同 → `404 procurement_not_found`；参数非法 → `422 invalid_request`。

## 4. API 契约

统一响应：`{"data": ..., "meta": {"request_id": ...}, "error": null | {code,message}}`；鉴权（Bearer Token）与限流由 `Api` 层统一处理。

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/contracts` | 列表：`status` / `sign_mode` / `buyer_id` / `q` / `cursor` / `limit` |
| POST | `/api/v1/contracts` | 幂等创建：新建 201，重复 200（`created=false`） |
| GET | `/api/v1/contracts/summary` | 汇总 + KPI |
| GET | `/api/v1/contracts/{contract_no}` | 详情 + 事件 |
| GET | `/api/v1/contracts/{contract_no}/events` | 事件时间线（游标分页） |
| POST | `/api/v1/contracts/{contract_no}/submit` | 提交签署 |
| POST | `/api/v1/contracts/{contract_no}/sign` | 签署 |
| POST | `/api/v1/contracts/{contract_no}/activate` | 生效 |
| POST | `/api/v1/contracts/{contract_no}/complete` | 完成 |
| POST | `/api/v1/contracts/{contract_no}/terminate` | 终止 |
| POST | `/api/v1/contracts/{contract_no}/cancel` | 取消 |

错误码：`invalid_request(422)` / `procurement_not_found(404)` / `procurement_conflict(409)` /
`procurement_unavailable(503)` / `route_not_found(404)` / `method_not_allowed(405)`。

**降级**：当 061+ 迁移未执行、`sc_trade_contract` 表不存在时，所有 GET 契约返回 **200 空数据**
（`items:[], count:0, summary:{...0}` + `notice`），不会返回 503；写接口仍为 503/4xx。

## 5. 页面与交互

- `/buyer/contracts`：状态 Tab（8 档，`role=tablist`，←/→/Home/End）、关键词搜索、KPI 五项、列表与详情；
- 四态：ready / loading（骨架 + `aria-busy=true`）/ empty / error（可重试）；
- 详情：金额、签署方式、来源、有效期、事件时间线；动作按钮为真实 POST 表单（CSRF）；
- 无脚本时所有动作退化为普通表单提交（POST → Redirect → GET + flash）；
- `app.js` 渐进增强：`initContracts()` 负责 Tab 键盘、加载更多、刷新 KPI、异步表单与 `n/s/Esc` 快捷键；
- 390px：表格转卡片、点击区 ≥44px、结果区预留 520px 高度避免布局抖动（`app-extra.css` 的 `ct-*` 规则）。

## 6. 安全与保留

- 只新增/更新，不删除；`retentionPolicy()` 声明 10 年保留，清理必须人工确认（`docs/DATABASE-DELETE-POLICY.md`）；
- 事件 `dedupe_key` 幂等；状态更新使用 `version` 乐观锁；
- 页面输出全部经 `CuiHtml::e()` 转义；表单 CSRF 使用 `Cui::csrfField()`。
