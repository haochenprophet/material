# RFQ 与报价（M05 F02）

询价单（RFQ）→ 供应商报价 → 报价截止 → 横向比价 / 授标的完整实现。
对应批次 18 的 **44 条任务**（仓储 7 + 服务 7 + API 10 + 页面 10 + 交互 10）。

## 分层

| 层 | 类 / 文件 | 职责 |
|---|---|---|
| DDL | `database/073_rfq_quote.sql` | `sc_rfq`（单头）+ `sc_rfq_line`（需求行）+ `sc_rfq_quote`（供应商报价） |
| 仓储 | `app/Repository/PdoRfqQuoteRepository.php` | `rfq_no`/`dedupe_key` 幂等建单、`(rfq_no,line_no)` 幂等需求行、`quote_no` 幂等报价、keyset 游标 |
| 引擎 | `app/Data/RfqEngine.php`（既有） | 报价校验（资格/币种/MOQ/交期/税率/行覆盖/金额一致性）、横向比价、授标 |
| 领域 | `app/Domain/RfqQuoteService.php` | 建单、报价校验落库、截止、引擎入参映射、结构化错误、演示数据 |
| API | `app/Data/RfqQuoteApi.php` | 13 条 `/api/v1/procurement/{rfqs,comparisons}*` 路由 |
| 页面 | `views/pages/buyer-rfq-quotes.php` + `app/Data/RfqQuotePageData.php` | `/buyer/rfqs` 四态 + 详情 + 报价表 + 比价排名 |
| 交互 | `public/assets/js/app.js`（`initRfqQuotes`） | 状态 Tab 键盘、`c` 比价、报价行示例追加、异步加载更多、异步提交 |

## 表结构

- `sc_rfq`：`rfq_no`（UNIQUE）、`requirement_no`、`buyer_id`、`title`、`currency`、`status`、
  `deadline`、`invited_count`、`quote_count`、`dedupe_key`（可空 UNIQUE）、`closed_at`、`awarded_at`。
- `sc_rfq_line`：`(rfq_no,line_no)` UNIQUE、`material_part`、`material_name`、`quantity`、`unit`、
  `target_price`、`need_date`。
- `sc_rfq_quote`：`quote_no`（UNIQUE）、`rfq_no`、`supplier_code`、`currency`、`status`、`tax_rate`、
  `payment_days`、`lead_days_max`、`subtotal`、`total_amount`、`lines_json`、`reasons_json`、`valid`。
- 索引：`idx_sc_rfq_cursor`、`idx_sc_rfq_buyer_status`、`idx_sc_rfq_quote_cursor (rfq_no,id)`、
  `idx_sc_rfq_quote_supplier`。
- 只新增/更新状态：报价作废走 `withdrawn` / `rejected` / `expired` 状态，**不物理删除**，无 CASCADE。

## 状态与校验

### RFQ 状态

```text
createRfq ──邀约 ≥1 家──▶ open ──close──▶ closed ──award──▶ awarded
     └──无邀约──▶ draft ──提交报价──▶ open            cancelled（终态）
```

- `closed` / `awarded` / `cancelled` 不再接收报价（**409**）；
- 单个 RFQ 最多 30 份报价（超出 409）；
- 报价截止后越期报价在 `close` 响应 `late_quote_codes` 中单独列出。

### 报价校验（RfqEngine）

`valid = reasons 中无 severity=error`。原因码包含：供应商资格/黑名单、币种不一致、
MOQ 不足、交期超限、税率异常、数量不足、行未覆盖、金额不一致等。
**无效报价仍落库**（`valid=0` + `reasons_json`）供追溯，但不参与比价与授标。

有效报价的小计/税额/合计由引擎计算：`subtotal = Σ(qty × unit_price)`，
`total = subtotal × (1 + tax_rate)`；落库前用 `lines_json` 保存原始行（数量/单价/交期/MOQ/行金额）。

## API 契约

| 方法 | 路径 | 说明 | 成功 |
|---|---|---|---|
| GET | `/api/v1/procurement/rfqs` | 列表：`status`/`q`/`requirement_no`/`cursor`/`limit` | 200 |
| POST | `/api/v1/procurement/rfqs` | 幂等建单（`rfq_no`/`dedupe_key`） | 201 / 200 |
| GET | `/api/v1/procurement/rfqs/summary` | 汇总与 KPI | 200 |
| GET | `/api/v1/procurement/rfqs/{rfq_no}` | 详情 + 需求行 + 报价与校验原因 | 200 |
| GET | `/api/v1/procurement/rfqs/{rfq_no}/quotes` | 报价列表 | 200 |
| POST | `/api/v1/procurement/rfqs/{rfq_no}/quotes` | 提交报价（引擎校验，幂等 `quote_no`） | 201 / 200 |
| POST | `/api/v1/procurement/rfqs/{rfq_no}/close` | 报价截止 | 200 |
| GET | `/api/v1/procurement/rfqs/{rfq_no}/comparison` | 横向比价并落快照 | 200 |
| POST | `/api/v1/procurement/rfqs/{rfq_no}/comparison` | 指定 `award_mode` 重算 | 200 |
| GET | `/api/v1/procurement/rfqs/{rfq_no}/comparison/latest` | 最近一次比价快照 | 200 |
| POST | `/api/v1/procurement/rfqs/{rfq_no}/award` | 授标并回写状态 | 200 |
| GET | `/api/v1/procurement/comparisons` | 比价快照列表（游标） | 200 |
| GET | `/api/v1/procurement/comparisons/summary` | 比价汇总 | 200 |

错误码与 `PURCHASE-REQUIREMENT.md` 一致（422/404/409/503/405），鉴权与限流由 `Api`
层 `ApiAuth` + `ApiRateLimiter` 统一处理。

## 页面与交互

- `/buyer/rfqs`：KPI 四项 + 状态 Tab 六档 + RFQ 表 + 详情（需求行/报价表/校验提示）+ 比价排名；
- 需求行 100 行/页，500+ 行 RFQ 保留 `rfq_no` 与 `line_page` 分页，不一次渲染整张超大表；
- 动作表单（真实 POST + CSRF）：创建 RFQ、提交报价、报价截止、比价、授标；
- 报价行录入格式：`行号|物料编码|单价|交期天|MOQ`（数量默认取需求行数量）或
  `行号|物料编码|数量|单价|交期天|MOQ`；
- 键盘：`←/→` 状态切换、`c` 触发比价、`n` 聚焦新建、`Esc` 返回列表；
- 390px：需求行/报价/排名表转卡片、点击区 ≥44px、结果区预留 560px；
- 无脚本：所有动作表单原生提交，服务端校验后用 flash 提示。

## 验收映射

| 验收点 | 证据 |
|---|---|
| 仓储幂等与游标分页 | `tests/batch18-rfq-quote.php` 仓储段 |
| 命中/未命中/非法参数 | 同上（`findRfq`/`findQuote` null、非法编号/状态/行号/单价） |
| 领域服务无 SQL 泄漏 | 错误消息断言不含 SQL 关键字与表名 |
| 接口契约 + 鉴权限流 | 本文档 + `api/openapi.json` + `ApiAuth` 单测（`tests/api-auth.php`） |
| 页面 200 / 语义 / 四态 / 390px / 键盘 | 测试页面段 + `RfqQuotePageData::layoutBudget()` + `initRfqQuotes` |
