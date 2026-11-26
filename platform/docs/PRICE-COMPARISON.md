# 比价与选择（M05 F03）

同一 RFQ 下多份供应商报价的横向比价、授标建议与快照留痕。对应批次 18 的
**3 条任务**（仓储 3）。

## 分层

| 层 | 类 / 文件 | 职责 |
|---|---|---|
| DDL | `database/074_price_comparison.sql` | `sc_price_comparison`（比价/授标快照，`comparison_key` 幂等） |
| 仓储 | `app/Repository/PdoPriceComparisonRepository.php` | 幂等 upsert、按 RFQ 取最近快照、keyset 游标、汇总 |
| 计算 | `app/Data/RfqEngine.php`（既有） | 综合得分、行级最优价、拆单单授选择、未中标原因 |
| 领域 | `app/Domain/PriceComparisonService.php` | 读 RFQ/报价 → 引擎计算 → 落快照 → 回写报价与 RFQ 状态 |
| API | `app/Data/RfqQuoteApi.php` | `/{rfq_no}/comparison`、`/{rfq_no}/award`、`/comparisons*` |

## 表结构

`sc_price_comparison`：`comparison_key`（UNIQUE，RFQ + 报价集指纹）、`rfq_no`、`award_mode`、
`status`（`computed` / `awarded` / `no_award`）、`eligible_count`、`quote_count`、
`best_supplier_code`、`lowest_total`、`awarded_total`、`savings_amount`、
`ranking_json`、`award_json`、`reasons_json`、`created_at`、`updated_at`。

- 索引：`uk_sc_price_comparison_key`、`idx_sc_price_comparison_cursor (id)`、
  `idx_sc_price_comparison_rfq (rfq_no,id)`、`idx_sc_price_comparison_mode (award_mode,id)`。
- 幂等：同一 RFQ + 同一报价集（供应商/报价号/税率/行级单价数量排序后哈希）重算时**覆盖同一行**
  （`created=false`），不产生重复快照；历史不删除（审计需要）。
- 无 DELETE / TRUNCATE / DROP，无 ON DELETE CASCADE。

## 计算口径（委托 RfqEngine）

| 字段 | 口径 |
|---|---|
| `eligible_count` | `valid=true` 的报价数 |
| `best_overall` | 综合得分（价格/交期/账期/质量加权）最高 |
| `lowest_total` / `highest_total` | 有效报价合计的最低 / 最高（未税口径） |
| `potential_vs_budget` | 预算（目标价 × 数量）− 最低合计 |
| `award_mode` | `auto`（引擎自选单授/拆单）/ `single` / `split` |
| `savings_vs_single` | 拆单相对单授的节省（授标时写入） |
| `quote_updates` | 引擎建议的报价结果状态（`accepted` / `rejected`），由服务回写 |

授标仅更新 `sc_rfq_quote.status`（accepted/rejected）与 `sc_rfq.status`（awarded），
**不删除任何数据**；未中标原因写入快照 `reasons_json` 与 `award_json.not_awarded`。

## 验收映射

| 验收点 | 证据 |
|---|---|
| 仓储幂等 | `tests/batch18-price-comparison.php`：同 key 两次 upsert → 同一 id、`created=false`、行数不变 |
| 游标分页 | 两页 id 不重叠、`next_cursor` 收敛、非法游标抛 `InvalidArgumentException` |
| 命中 / 未命中 | `find()` 命中与 `null`、`latestForRfq()` 命中与 `null` |
| 非法参数 | 空 key / 非法 RFQ 编号 / 非法 `award_mode` / 非法 status / 负数金额 / 非数组 ranking |
| 服务链路 | `compare()` → `snapshot.created=true`；重复 → `false`；`award()` 回写报价与 RFQ 状态 |
| 契约 | `api/openapi.json` 与 `RFQ-QUOTE.md` 中的 comparison/award 条目 |
