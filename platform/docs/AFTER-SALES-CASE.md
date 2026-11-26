# 售后工单（M05 售后）

> 队列：Batch #21 · M05 结算分账 / 售后 / 信用与账期
> API：`/api/v1/after-sales/cases`（10 个路由）
> 页面：`/buyer/after-sales`（需 `quote.create`）
> 迁移：`database/079_after_sales_case.sql`（仅新增，幂等）
> 测试：`tests/batch21-after-sales.php`

## 1. 目标与边界

售后域承接「买家发起售后 → 商家/平台受理 → 通过或拒绝 → 退款 → 关闭」链路：

- 状态机 `pending → reviewing → approved → refunded → closed`；`rejected` 与 `cancelled` 为旁路终态，可关闭；
- 退款金额必须大于 0 且不超过申请金额，否则 `422 invalid_request`；
- 每次流转写 `reviewed_at/approved_at/rejected_at/refunded_at/closed_at` 并追加幂等事件；
- 外部通知（商家通知/渠道通知）一律 **dry-run**：不发起网络请求，只在详情/动作响应中返回 `notify_preview`；
- 不删除售后工单与事件；仓储异常转换为 `procurement_unavailable(503)`，不泄漏 SQL。

## 2. 数据表

### `sc_after_sales_case`

| 字段 | 说明 |
|---|---|
| `case_no` | 售后工单编号（`AS-YYYYMMDD-XXXXXX`），创建幂等键 |
| `order_no` | 关联订单（`SO-` 前缀校验） |
| `buyer_id` / `seller_code` / `seller_name` | 买家与卖家 |
| `type` | return / refund / exchange / repair |
| `reason_code` / `reason` | 原因码与问题描述 |
| `status` | pending / reviewing / approved / rejected / refunded / closed / cancelled |
| `priority` | normal / high / urgent |
| `qty` / `amount` / `refund_amount` | 数量、申请金额、已退金额 |
| `dedupe_key` | 客户端幂等键（唯一） |
| `version` | 乐观锁版本 |
| `created_at` / `updated_at` / `reviewed_at` / `approved_at` / `rejected_at` / `refunded_at` / `closed_at` / `cancelled_at` | 时间线 |

### `sc_after_sales_case_event`

append-only：`event_type`（created/reviewed/approved/rejected/refunded/closed/cancelled）、
`from_status` / `to_status` / `message` / `actor` / `dedupe_key`（唯一幂等）/ `occurred_at`。

### 索引

- `uk_sc_after_sales_case_no(case_no)`、`uk_sc_after_sales_case_dedupe(dedupe_key)`；
- `idx_sc_after_sales_case_cursor(id)` 支撑 keyset 游标；
- `idx_sc_after_sales_case_status_created(status, created_at)`、`idx_sc_after_sales_case_seller_status(seller_code, status, id)`。

## 3. API 契约

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/after-sales/cases` | 列表：`status/type/priority/order_no/seller_code/q/cursor/limit` |
| POST | `/api/v1/after-sales/cases` | 幂等创建（新建 201 / 重复 200） |
| GET | `/api/v1/after-sales/cases/summary` | 汇总 + KPI |
| GET | `/api/v1/after-sales/cases/{case_no}` | 详情 + 事件 + dry-run 通知预览 |
| GET | `/api/v1/after-sales/cases/{case_no}/events` | 事件时间线（游标） |
| POST | `/api/v1/after-sales/cases/{case_no}/review` | 受理审核 |
| POST | `/api/v1/after-sales/cases/{case_no}/approve` | 审核通过 |
| POST | `/api/v1/after-sales/cases/{case_no}/reject` | 拒绝售后 |
| POST | `/api/v1/after-sales/cases/{case_no}/refund` | 确认退款（`refund_amount` 可部分） |
| POST | `/api/v1/after-sales/cases/{case_no}/close` | 关闭工单 |

错误码：`invalid_request(422)`、`procurement_not_found(404)`、`procurement_conflict(409)`、
`procurement_unavailable(503)`、`route_not_found(404)`、`method_not_allowed(405)`、`AUTH_ERROR(401)`。

鉴权与限流由 `Api` 层 `ApiAuth + ApiRateLimiter` 统一处理（`API_REQUIRE_TOKEN=1` 时 Bearer Token + 每分钟限流）。

### 表未就绪降级

`061+` 迁移未执行、`sc_after_sales_case` 不存在时，所有 GET 路由返回 **200 空数据**：
列表返回 `items=[]`，详情返回 `case=null + events=[]`，汇总返回全 0 KPI，**不返回 503**。

## 4. 页面与交互

- 路由 `/buyer/after-sales`，权限 `quote.create`；上方 KPI 五项、8 档状态 Tab（←/→/Home/End）、类型筛选与关键词搜索；
- 列表 keyset 游标分页，`加载更多` 无脚本退化为链接；
- 详情区展示类型/原因/金额/退款/事件时间线；动作表单真实 POST（CSRF），无脚本仍可用；
- 390px 表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动；
- 键盘：`n` 聚焦新建、`r` 受理、`a` 通过、`f` 退款、`Esc` 返回列表；
- JSON 端点：`/buyer/after-sales/rows.json`、`/buyer/after-sales/summary.json`；
- 表单端点：`/buyer/after-sales/create`、`/buyer/after-sales/action`（CSRF + 失败回显，不泄漏 SQL）。

## 5. 安全与数据保留

- 仅新增表与行，不使用 `DELETE/TRUNCATE/DROP/ALTER ... DROP`，不建 `ON DELETE CASCADE`；
- 工单与事件保留 5 年（消费者权益举证），任何清理需人工确认（见 `docs/DATABASE-DELETE-POLICY.md`）；
- 不写入任何密钥；外部发送 dry-run。
