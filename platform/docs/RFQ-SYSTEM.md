# 采购 RFQ / 询价 / 比价 / 授标系统（RfqEngine）

> 领域引擎：`material/platform/app/Data/RfqEngine.php`
> 测试：`material/platform/tests/rfq-engine.php`（**85 PASS / 0 FAIL**）
> 文档定位：把「项目需求 → RFQ → 邀请供应商 → 报价校验 → 横向比价 → 授标建议」解析成可展示、可审批、可审计的**结构化采购结论**。

## 1. 定位与硬边界

| 项 | 值 |
| --- | --- |
| 实现 | `material/platform/app/Data/RfqEngine.php`（`final class RfqEngine`） |
| 测试 | `material/platform/tests/rfq-engine.php`，命令：`php material/platform/tests/rfq-engine.php` |
| 运行环境 | PHP 8.4、`declare(strict_types=1)`、无 Composer 依赖 |
| 数据依赖 | **纯数组入参**；不访问 PDO/MySQL、不执行任何 SQL/DDL、不读写文件、不调用外部供应商系统 |
| 配置方式 | 构造函数注入默认阈值 / 评分权重；每次调用可用 `$options` 覆盖 |
| 幂等性 | 同一输入 + 同一 `as_of`，输出完全一致（RFQ/报价编号由 `sha256` 派生，无 `time()`/随机量参与） |
| 表依赖 | 只做**字段语义映射**，不读取也不写入 `sc_demand` / `sc_quote` / `sc_quote_line` |

明确**不做**：

1. 不查询、不回写 `sc_demand` / `sc_quote` / `sc_quote_line` / `sc_project` / `sc_project_event`；
2. 不生成请购单、采购订单（PO）、合同、收货单、发票、付款单，不改变任何单据的持久化状态；
3. 不计算汇率：币种不一致直接判为无效报价，**不做任何折算**；
4. 不执行任何数据库删除（`DELETE` / `TRUNCATE` / `DROP` / `ALTER ... DROP`），本引擎与数据库写入无关；
5. 不自动发函、不调用供应商门户、不维护供应商黑名单：只输出**建议**（`quote_updates` / `award`），由采购人工确认后由其他系统落库；
6. 不支持同一行需求的数量拆分（如 60% 给 A、40% 给 B）、不支持多轮议价：详见 §12。

接入方式：调用方用只读查询/仓储把 `sc_demand`、`sc_quote*`、供应商主数据转成数组 → 调 `createRfq()` / `inviteSuppliers()` / `closeRfq()` / `validateQuote()` / `compareQuotes()` / `award()` → 把 `reasons` / `award` / `quote_updates` 展示给采购或写入审计表（落库由调用方负责）。

## 2. 商业语义

### 2.1 流程节奏

```text
sc_demand(open)
   │  createRfq()            需求行 → RFQ 文档（draft）
   ▼
RFQ(draft) ── inviteSuppliers() ──▶ RFQ(open)
                                        │  供应商报价（外部系统写入 sc_quote / sc_quote_line）
                                        ▼
                              closeRfq() 报价截止（closed）
                                        │  按时 / 晚交报价分流
                                        ▼
                         validateQuote() 逐份校验（无效报价出局）
                                        │
                          compareQuotes() 横向比价（价格 / 交期 / 账期 / 综合得分）
                                        │
                                award() 授标建议（单授 / 拆单 / 部分 / 无法授标）
                                        ▼
                  调用方落库：sc_quote.status accepted / rejected，RFQ 状态 awarded
```

### 2.2 RFQ 状态机

| 状态 | 进入方式 | 说明 |
| --- | --- | --- |
| `draft` | `createRfq()` | 刚创建；无供应商或截止日已过时保持草稿 |
| `open` | `inviteSuppliers()` | 已发出邀请且截止日未过，可接收报价 |
| `closed` | `closeRfq()` | 报价截止；之后只做校验与比价，不再接收新报价 |
| `awarded` | 调用方落库（引擎不写） | 已授标；引擎 `award()` 输出建议，不改 RFQ 持久化状态 |
| `cancelled` | 调用方（引擎只读该状态） | 已取消；`closeRfq()` / `award()` 拒绝继续推进 |

状态别名：`sent` / `issued` / `sourcing` / `opened` / `quoted` 归一为 `open`；`ended` / `finished` 归一为 `closed`；`canceled` / `void` 归一为 `cancelled`。

### 2.3 报价生命周期

| 报价状态 | 引擎处理 |
| --- | --- |
| `submitted` / `quoted` / `received`（缺省按 `submitted`） | 正常参与校验与比价 |
| `draft` / `pending` | 可校验，但输出 `RFQ_QUOTE_DRAFT`（warning） |
| `withdrawn` / `rejected` / `expired` / `cancelled` / `void` | 无效（error），不参与比价 |

同一供应商多份报价：**保留提交时间最新的一份**（按 `submitted_at`，缺省按入参顺序后者优先），其余标记 `superseded=true` 并输出 `RFQ_QUOTE_DUPLICATE`（info），避免重复计分。

### 2.4 报价有效性口径

- `valid = true`：所有 `reasons` 中**没有** `severity=error`；
- `valid = false`：报价不参与排名与授标，但仍出现在比价明细中（`status=disqualified`），便于追溯；
- `covers_all_lines = true`：所有 RFQ 需求行都被报价覆盖；
- `full_coverage = true`：行覆盖 + 数量可满足全部需求（无 `RFQ_QTY_SHORT`）；
- 只有 `valid && !superseded && covers_all_lines` 的报价才可能被**单供应商授标**。

## 3. 与 sc_demand / sc_quote / sc_quote_line 的映射

> 本节只描述**字段语义**。引擎不建表、不迁移、不写入；映射由调用方的 Repository / Adapter 完成。

### 3.1 `sc_demand` → `rfq.lines[]`

| `sc_demand` 字段 | RFQ 行字段 | 说明 |
| --- | --- | --- |
| `id` | `demand_id` | 需求行主键，原样透传 |
| `project_id` | `rfq.project_id` | 同一 RFQ 下所有需求行应同项目，由调用方保证 |
| `material_part` | `lines[].material_part` | 报价行匹配键之一 |
| `material_name` | `lines[].material_name` | 展示用 |
| `quantity` | `lines[].quantity` | 必须 > 0，作为授标基准数量 |
| `need_date` | `lines[].need_date` | 交期校验基准（`as_of + lead_days` 不得晚于该日期） |
| `source` | — | 引擎不区分需求来源（project / forecast / manual） |
| `status` | — | `open→sourcing→quoted→covered→closed`；引擎只读，不回写 |
| `note` | `lines[].note` | 展示用 |

补充：

- 引擎的 `line_no` 是 **RFQ 内部行号**（默认 1 开始），不是 `sc_demand.id`；适配时建议建立 `line_no ↔ demand_id` 映射，报价行用 `line_no` 或 `material_part` 匹配；
- `target_price` 不是 `sc_demand` 字段。若采购维护目标价，可来自 `sc_demand` 扩展列 / 项目预算 / BOM 成本，缺省为 `null`（预算与节省金额相应输出 `null`）；
- 同一项目多条需求可以合并成一个 RFQ（按供应商/交期拆 RFQ 由调用方决定），引擎不做需求归集。

### 3.2 `sc_quote` → 报价模型

| `sc_quote` 字段 | 报价字段 | 引擎用途 |
| --- | --- | --- |
| `id` | — | 引擎内部只使用 `quote_code` 关联，不依赖自增 id |
| `code` | `quote_code` | 报价唯一标识；缺失时由 `sha256(位置 + 供应商)` 派生 |
| `project_id` | — | 由 RFQ 的 `project_id` 约束；引擎不重复校验 |
| `supplier_name` | `supplier_name` | 展示 |
| `supplier_code` | `supplier_code` | **受邀名单匹配键**、供应商去重键 |
| `status` | `status` | 见 §2.3；授标后由调用方写 `accepted` / `rejected` |
| `currency` | `currency` | 必须与 RFQ 币种一致 |
| `lead_days` | `lead_days` | 报价级默认交期，行级 `lead_days` 可覆盖 |
| `valid_until` | `valid_until` | 早于 `as_of` 判为过期 |
| `total_amount` | `total_amount` / `declared_total` | 声明的含税总额，与引擎重算值做一致性校验 |
| `notes` | — | 引擎不使用 |
| `created_at` / `updated_at` | — | 数据库维护；引擎用 `submitted_at` 判断晚交/新旧 |

`sc_quote` 没有税率 / 账期 / 质量分列。引擎支持 `tax_rate`、`payment_days`、`quality_score` 三个报价级字段，适配时取自：报价扩展列、供应商主档（`payment_days` / `quality_score`）、报价表单 JSON（`metadata`）；**不要求改表**。

### 3.3 `sc_quote_line` → 报价明细

| `sc_quote_line` 字段 | 报价行字段 | 说明 |
| --- | --- | --- |
| `quote_id` | — | 由报价头 `quote_code` 归属；引擎按报价对象聚合 |
| `demand_id` | `line_no`（建议映射） | 适配层把 `demand_id` 映射为 RFQ 行号；引擎也支持直接按 `material_part` 匹配 |
| `material_part` | `lines[].material_part` | 行匹配键 |
| `quantity` | `lines[].quantity` | 报价可供量；小于需求数量时按 `RFQ_QTY_SHORT` 处理 |
| `unit_price` | `lines[].unit_price` | 必须 > 0（否则抛契约异常） |
| `lead_days` | `lines[].lead_days` | 行级交期，覆盖报价头默认值 |
| `moq` | `lines[].moq` | 最小起订量；需求低于 MOQ 时拒绝或按策略上调 |
| `note` | — | 引擎不使用 |

### 3.4 引擎输出 → 落库建议（由调用方执行）

| 引擎输出 | 建议落点 |
| --- | --- |
| `quote_updates[].resulting_status` | `sc_quote.status`：`accepted` / `rejected` |
| `award.awards[].lines[]` | 生成采购订单行 / 比价结果明细（PO 表不在本引擎范围） |
| `award.totals` | 比价单 / 授标审批单的汇总金额 |
| `award.not_awarded[]` | 未中标原因（审计、供应商反馈） |
| `reasons` / `summary` | 采购审批意见、审计日志 |
| RFQ `status=draft/open/closed` | 内存文档；如需持久化，建议落 `sc_project_event`（引擎不写） |

## 4. 输入契约

### 4.1 `createRfq($input, $options)`

| 字段 | 必填 | 说明 |
| --- | --- | --- |
| `project_id` | **是** | 项目标识，缺失抛 `InvalidArgumentException` |
| `deadline` | **是** | 报价截止日 `YYYY-MM-DD`，缺失/非法抛异常；早于 `as_of` 只告警 |
| `lines` | **是** | 需求行数组，至少 1 行、`line_no` 不重复、`material_part` 非空、`quantity > 0` |
| `code` | 否 | RFQ 编号；缺省由项目 + 截止日 + 行摘要哈希派生 |
| `title` / `buyer` | 否 | 展示 |
| `currency` | 否 | 缺省取 `options.currency`（默认 `CNY`），3-8 位字母 |
| `suppliers` | 否 | 随单邀请供应商，内部调用 `inviteSuppliers()` |

单行字段：`line_no`、`demand_id`、`material_part`、`material_name`、`quantity`、`unit`、`target_price`、`need_date`、`note`。
`lines` 也支持「以物料编码为键的映射」，适配时更贴近业务表结构。

### 4.2 供应商 `suppliers[]`

| 字段 | 必填 | 说明 |
| --- | --- | --- |
| `supplier_code` | 是（或 `name`） | 受邀名单匹配键 |
| `name` | 否 | 展示 |
| `status` | 否 | 缺省 `active`；`blacklisted` / `blocked` / `suspended` / `inactive` / `disabled` / `rejected` / `frozen` / `hold` / `offboarded` / `terminated` 视为不合格 |
| `blacklisted` | 否 | 显式黑名单标记，优先级高于 `status` |
| `quality_score` | 否 | 0-100，供评分默认值参考 |
| `payment_days` | 否 | 账期天数参考 |

同一编码重复邀请 → `RFQ_SUPPLIER_DUPLICATE`（info，忽略重复）。

### 4.3 `validateQuote($rfq, $quote, $options)`

| 报价字段 | 必填 | 别名 / 说明 |
| --- | --- | --- |
| `quote_code` | 否 | `code` / `quote_no` / `id`；缺省派生 |
| `supplier_code` | 条件 | `supplier_no` / `supplier_id`；或 `supplier_name` |
| `supplier_name` | 否 | `name` / `supplier` |
| `currency` | **是** | `currency_code`；缺失/非法/与 RFQ 不一致 → error |
| `status` | 否 | 缺省 `submitted`；见 §2.3 |
| `tax_rate` | 否 | `vat_rate`；`0-1` 小数，也接受 `"13%"`；缺省用 `options.default_tax_rate`（默认 0.13）并留痕 |
| `payment_days` | 否 | `net_days` / `credit_days` / `payment_terms`；支持 `30`、`"net_60"`、`"prepay"` |
| `quality_score` | 否 | 0-100，缺省 80 |
| `moq` | 否 | 报价级 MOQ，行级可覆盖 |
| `lead_days` | 否 | 报价级默认交期 |
| `valid_until` | 否 | 早于 `as_of` → `RFQ_QUOTE_EXPIRED` |
| `submitted_at` | 否 | 晚于 RFQ `deadline` → `RFQ_QUOTE_LATE`（默认 error，可配 warning） |
| `tax_amount` | 否 | 声明税额；与重算值差异 > tolerance → mismatch |
| `total_amount` | 否 | `declared_total` / `total`；与重算总额差异 > tolerance → mismatch |
| `lines` | **是** | 报价明细，至少 1 行 |

明细字段：`line_no`、`material_part`、`quantity`、`unit_price`（**必填且 > 0**）、`lead_days`、`moq`。
匹配顺序：`line_no` → `material_part`；未知物料行 → `RFQ_LINE_UNKNOWN`（error）；同一 RFQ 行重复报价 → `RFQ_LINE_DUPLICATE`（error）。

### 4.4 `compareQuotes` / `award` 输入

`quotes` 为报价数组列表；`award($rfq, $quotes, $options)` 内部先执行一次完整比价，因此比价阶段的校验与排名同样适用于授标。

### 4.5 选项（构造器 + 每次调用可覆盖）

| 选项 | 默认 | 说明 |
| --- | --- | --- |
| `tolerance` | `0.01` | 金额比较容差 |
| `scale` | `2` | 金额小数位（0-6） |
| `currency` | `CNY` | 默认币种 |
| `as_of` | `null` | 评估基准日；缺省用 RFQ `as_of`，再缺省 `today` |
| `max_lead_days` | `365` | 允许的最大交期（0-3650） |
| `default_tax_rate` | `0.13` | 缺省税率 |
| `default_payment_days` | `0` | 缺省账期 |
| `quote_quality_default` | `80` | 缺省质量分 |
| `moq_policy` | `reject` | `reject` 拒绝 / `round_up` 上调到 MOQ |
| `strict_lead_time` | `true` | 交期晚于需求日是 error（false 则 warning） |
| `strict_totals` | `true` | 税额/总额不一致是 error（false 则 warning） |
| `require_invitation` | `true` | 报价必须来自受邀供应商 |
| `require_all_lines` | `true` | 报价必须覆盖全部 RFQ 行 |
| `reject_late` | `true` | 晚交报价为 error（false 则 warning） |
| `allow_partial_quantity` | `false` | 可供量不足时是否允许按可供量部分授标 |
| `max_suppliers` | `3` | 拆单最多供应商数（1-50） |
| `hard_supplier_cap` | `true` | 是否硬性限制拆单供应商数 |
| `min_split_savings` | `0.02` | auto 模式拆单相对单授的最低节省比例 |
| `award_mode` | `auto` | `auto` / `single` / `split` |
| `allow_partial_award` | `false` | 允许未能覆盖全部行时部分授标 |
| `allow_early_close` | `true` | 允许在截止日前提前关闭报价 |
| `weights` | price 0.55 / lead 0.20 / terms 0.15 / quality 0.10 | 评分权重，自动归一化 |

## 5. 报价校验规则

| 校验项 | 触发条件 | 原因码 | 默认级别 |
| --- | --- | --- | --- |
| 供应商标识 | 缺 `supplier_code` 且缺 `supplier_name` | `RFQ_SUPPLIER_MISSING` | error |
| 受邀资格 | 有邀请名单且供应商不在名单 | `RFQ_SUPPLIER_NOT_INVITED` | error |
| 供应商状态 | 状态停用 / 黑名单 | `RFQ_SUPPLIER_INACTIVE` / `RFQ_SUPPLIER_BLACKLISTED` | error |
| 报价状态 | withdrawn / rejected / expired / cancelled | `RFQ_QUOTE_STATUS_INVALID` | error |
| 草稿报价 | draft / pending | `RFQ_QUOTE_DRAFT` | warning |
| 币种 | 缺失 / 非法 / 与 RFQ 不一致 | `RFQ_CURRENCY_INVALID` / `RFQ_CURRENCY_MISMATCH` | error |
| 有效期 | `valid_until < as_of` | `RFQ_QUOTE_EXPIRED` | error |
| 晚交 | `submitted_at > deadline` | `RFQ_QUOTE_LATE` | error（可配） |
| 行完整性 | 缺 RFQ 行 | `RFQ_LINE_MISSING` | error（`require_all_lines=false` 时 warning） |
| 未知行 | 报价行在 RFQ 中不存在 | `RFQ_LINE_UNKNOWN` | error |
| 重复行 | 同一 RFQ 行多行报价 | `RFQ_LINE_DUPLICATE` | error |
| MOQ | 需求数量 < MOQ | `RFQ_MOQ_VIOLATION` | error |
| MOQ 上调 | `moq_policy=round_up` | `RFQ_MOQ_ROUNDED_UP` | warning |
| 交期非法 | 负数或 > `max_lead_days` | `RFQ_LEAD_TIME_INVALID` | error |
| 交期超限 | `as_of + lead_days > need_date` | `RFQ_LEAD_TIME_EXCEEDED` | error（可配 warning） |
| 税率非法 | 不在 0-1（且非 `"13%"` 形式） | `RFQ_TAX_RATE_INVALID` | error |
| 税率缺省 | 未提供 `tax_rate` | `RFQ_TAX_RATE_DEFAULTED` | info |
| 税额不一致 | 声明税额 vs 重算税额 | `RFQ_TAX_AMOUNT_MISMATCH` | error（可配 warning） |
| 总额不一致 | 声明总额 vs 重算总额 | `RFQ_TOTAL_MISMATCH` | error（可配 warning） |
| 数量不足 | 报价可供量 < 需求数量 | `RFQ_QTY_SHORT` | error（`allow_partial_quantity=true` 时 warning） |
| 账期非法 | 非数字 / 超出 0-3650 | `RFQ_PAYMENT_TERMS_INVALID` | error |
| 质量分非法 | 不在 0-100 | `RFQ_QUALITY_INVALID` | error |

金额口径：

- `line_amount = award_quantity × unit_price`（按 `scale` 四舍五入）；
- `award_quantity` 默认 = 需求数量；`moq_policy=round_up` 且需求 < MOQ 时 = MOQ；`allow_partial_quantity` 且可供量不足时 = 可供量；
- `subtotal = Σ line_amount`；`tax_amount = subtotal × tax_rate`；`total = subtotal + tax_amount`；
- 声明金额仅在**提供时**参与一致性校验，差异超过 `tolerance` 才报错，避免浮点误差误伤。

契约错误（直接抛 `InvalidArgumentException`）：缺 `project_id` / `deadline`、日期非法、`line_no` 重复、需求数量/单价非正数、报价行缺 `unit_price`、`moq` 为负、同一供应商报价字段类型错误等。

## 6. 横向比价算法

### 6.1 供应商级评分

在 `valid && !superseded` 的报价中：

| 维度 | 公式 | 说明 |
| --- | --- | --- |
| 价格分 `price_score` | `min(100, 最低评估总价 / 本报价评估总价 × 100)` | 评估总价 = 去税小计；优先在“覆盖全部行”的报价中取最低价 |
| 交期分 `lead_score` | `100 × (maxLead - lead) / (maxLead - minLead)` | 区间内归一，越快越高；区间为 0 时全员 100 |
| 账期分 `terms_score` | `100 × (days - minDays) / (maxDays - minDays)` | 区间内归一，账期越长越高；区间为 0 时全员 100 |
| 质量分 `quality_score` | 报价自带 0-100 | 缺省 80 |

`composite_score = Σ(权重 × 维度分) / Σ权重`，权重默认 `price 0.55 / lead_time 0.20 / payment_terms 0.15 / quality 0.10`，保留 2 位。

排名规则（确定性）：综合得分降序 → 评估总价升序 → 最大交期升序 → 供应商键升序。

### 6.2 行级评分

对每个 RFQ 行，在覆盖该行的有效报价中：

- `price_score = min(100, 该行最低行金额 / 本行行金额 × 100)`；
- 交期分、账期分同样在行内有效报价区间做 min-max 归一；
- 行得分按同一权重加权，输出 `line_score` 与行内排名。

行级输出 `best_price`（最低行金额）、`best_lead`（最短交期）、`best_score`（最高行得分）、`price_spread`（最高/最低/均价与价差率）。

### 6.3 输出结构

```php
$cmp = $engine->compareQuotes($rfq, $quotes, ['as_of' => '2026-11-25']);
$cmp['ranked'];              // ['S2','S1'] 综合排名
$cmp['best_overall'];        // 'S2'
$cmp['suppliers'][0];        // supplier_key / composite_score / price_score / lead_score / terms_score / rank / status ...
$cmp['lines'][0]['quotes'];  // 行内各供应商：unit_price / line_amount / lead_days / line_score / rank
$cmp['lines'][0]['best_price'];  // 行最优价
$cmp['savings'];             // budget_amount / lowest_total / highest_total / potential_vs_budget
```

`superseded` 报价保留在 `quotes` 中但 `eligible=false`，无效报价以 `status=disqualified` 出现在 `suppliers` 中并带 `reasons`。

## 7. 授标算法

### 7.1 单供应商授标（single）

1. 候选 = 有效 + 未覆盖 + `covers_all_lines=true`；
2. 按综合排名取第一位；
3. 全部 RFQ 行授给该供应商，行数量取 `award_quantity`（可能因 MOQ 上调而大于需求）；
4. 无候选时：`allow_partial_award=true` → partial；否则 `no_award`。

### 7.2 拆单授标（split，行级）

1. 按综合排名先选前 `max_suppliers` 家作为种子；
2. 若仍有 RFQ 行没有任何种子供应商能报价，按“能覆盖最多未覆盖行”补选供应商；达到上限且 `hard_supplier_cap=true` 时停止补选；
3. 每一行在已选供应商中按 **行得分** 最高者授标（并列时行金额低 → 交期短 → 供应商键升序）；
4. 无报价可覆盖的行进入 `uncovered_lines`；全部覆盖 → `status=awarded`，否则按 `allow_partial_award` 输出 `partial` 或 `no_award`。

拆单是**行级**的：同一行需求不会被拆成多个供应商数量。需要数量拆分时应拆成多个 RFQ 行或人工处理。

### 7.3 auto 模式

- 单授方案与拆单方案都可用时，计算 `节省 = 单授含税总额 - 拆单含税总额`、`节省比例 = 节省 / 单授总额`；
- `节省 > tolerance` 且 `节省比例 >= min_split_savings`（默认 2%）→ 拆单；否则单授并输出 `RFQ_SPLIT_NOT_WORTH`（info）；
- 只有拆单可覆盖、或只有单授可用时，直接采用可用方案；
- 都不能覆盖全部行时，按 `allow_partial_award` 决定 partial / no_award。

### 7.4 未中标原因

| 原因码 | 场景 |
| --- | --- |
| `RFQ_NOT_SELECTED_SCORE` | 单授模式下综合得分低于中标供应商 |
| `RFQ_NOT_SELECTED_LINES` | 拆单模式下未在任何行取得最高行得分 |
| `RFQ_NOT_SELECTED_CAP` | 本可在某行胜出，但受 `max_suppliers` 拆单上限限制未纳入 |
| `RFQ_NOT_SELECTED_DISQUALIFIED` | 报价未通过校验（同时回填具体校验错误码） |
| `RFQ_QUOTE_DUPLICATE` | 同供应商旧版本报价被最新版本替代 |

### 7.5 输出结构

```php
$award = $engine->award($rfq, $quotes, ['award_mode' => 'auto']);
$award['mode'];              // split / single / partial / none
$award['status'];            // awarded / partial / no_award
$award['awards'];            // 每家中标供应商：lines / subtotal / tax_amount / total / lead_days_max / composite_score
$award['line_awards'];       // 每行授标结果（line_no / supplier_code / unit_price / line_amount）
$award['uncovered_lines'];   // 未覆盖 RFQ 行
$award['totals'];            // subtotal / tax_amount / total / budget_amount / savings_vs_budget / savings_vs_single
$award['not_awarded'];       // supplier_code / status / reason_code / message / score
$award['quote_updates'];     // 建议写回的 sc_quote.status：accepted / rejected
```

## 8. 原因码总表

| 分组 | 原因码 |
| --- | --- |
| 文档 / 生命周期 | `RFQ_NO_LINES`、`RFQ_DEADLINE_PASSED`、`RFQ_NO_DEADLINE`、`RFQ_EARLY_CLOSE`、`RFQ_EARLY_CLOSE_LOCKED`、`RFQ_ALREADY_CLOSED`、`RFQ_CANCELLED`、`RFQ_NOT_CLOSED` |
| 供应商 | `RFQ_SUPPLIER_MISSING`、`RFQ_SUPPLIER_DUPLICATE`、`RFQ_SUPPLIER_INACTIVE`、`RFQ_SUPPLIER_BLACKLISTED`、`RFQ_SUPPLIER_NOT_INVITED` |
| 报价基础 | `RFQ_CURRENCY_INVALID`、`RFQ_CURRENCY_MISMATCH`、`RFQ_QUOTE_STATUS_INVALID`、`RFQ_QUOTE_DRAFT`、`RFQ_QUOTE_EXPIRED`、`RFQ_QUOTE_LATE`、`RFQ_QUOTE_DUPLICATE` |
| 明细 / 条款 | `RFQ_LINE_MISSING`、`RFQ_LINE_UNKNOWN`、`RFQ_LINE_DUPLICATE`、`RFQ_MOQ_VIOLATION`、`RFQ_MOQ_ROUNDED_UP`、`RFQ_LEAD_TIME_INVALID`、`RFQ_LEAD_TIME_EXCEEDED`、`RFQ_TAX_RATE_INVALID`、`RFQ_TAX_RATE_DEFAULTED`、`RFQ_TAX_AMOUNT_MISMATCH`、`RFQ_TOTAL_MISMATCH`、`RFQ_QTY_SHORT`、`RFQ_PAYMENT_TERMS_INVALID`、`RFQ_QUALITY_INVALID` |
| 比价 / 授标 | `RFQ_NO_ELIGIBLE_QUOTE`、`RFQ_SINGLE_SOURCE`、`RFQ_NO_COVERING_QUOTE`、`RFQ_AWARD_SINGLE`、`RFQ_AWARD_SPLIT`、`RFQ_AWARD_PARTIAL`、`RFQ_NO_AWARD`、`RFQ_SPLIT_NOT_WORTH`、`RFQ_SPLIT_FALLBACK`、`RFQ_NOT_SELECTED_SCORE`、`RFQ_NOT_SELECTED_LINES`、`RFQ_NOT_SELECTED_CAP`、`RFQ_NOT_SELECTED_DISQUALIFIED` |

每条 reason 结构：`code` / `severity`（error / warning / info）/ `field` / `message` / `amount` / `ref`（报价号）/ `line_no`。

## 9. 接入示例（伪代码）

```php
$engine = new RfqEngine(['currency' => 'CNY', 'award_mode' => 'auto']);

// 1. 项目需求 → RFQ（sc_demand 只读映射）
$rfq = $engine->createRfq([
    'project_id' => $projectId,
    'code' => $rfqCode,
    'deadline' => $deadline,
    'lines' => $demandRows,          // id→demand_id, material_part, quantity, need_date
    'suppliers' => $approvedSuppliers,
], ['as_of' => $today]);

// 2. 邀请（可再次追加）
$rfq = $engine->inviteSuppliers($rfq, $moreSuppliers);

// 3. 截止
$rfq = $engine->closeRfq($rfq, $quoteRows, ['as_of' => $today]);

// 4. 逐份校验（页面可显示每行明细与原因）
foreach ($quoteRows as $row) {
    $model = $engine->validateQuote($rfq, $row);
    // $model['valid'] / $model['reasons'] / $model['lines']
}

// 5. 比价 + 6. 授标建议
$comparison = $engine->compareQuotes($rfq, $quoteRows);
$award = $engine->award($rfq, $quoteRows);

// 7. 调用方落库（引擎不写库）：按 $award['quote_updates'] 更新 sc_quote.status
```

## 10. 测试覆盖（85 PASS / 0 FAIL）

命令：`php material/platform/tests/rfq-engine.php`

| 分组 | 数量 | 覆盖点 |
| --- | --- | --- |
| RFQ 创建 / 供应商邀请 | 13 | 编号、状态、行数、预算、邀请与拒绝、去重、黑名单、缺 project_id / deadline / 非法日期 / 行号重复异常 |
| 报价截止 | 6 | 按时/晚交分流、提前截止、禁止提前截止、重复截止幂等 |
| 报价校验 | 29 | 正常报价金额、未受邀、币种不符/缺失、MOQ 拒绝与上调、交期超限与宽松、非法税率/百分比/缺省税率、晚交、税额/总额不一致、宽松金额校验、容差、缺行严格与宽松、未知行、空明细、数量不足与允许部分数量、账期字符串、单价 0 异常 |
| 横向比价 | 11 | 有效数、综合排名与得分、行级最优价/最优得分、最低最高价、预算对比、单一来源、同供应商去重、无有效报价 |
| 授标 / 拆单 | 18 | auto 拆单、行级分配、拆单金额与节省、单授模式、未中标原因、rejected 建议、拆单上限、CAP 原因、拆单不划算回退、单一来源、无有效报价无法授标 |
| 部分授标边界 | 4 | partial 状态、未覆盖行、金额只计覆盖行、strict 下 no_award |
| 一站式 / 异常 | 4 | assess 结构、权重负数、非法 as_of |

## 11. 采购流程边界

| 环节 | 归属 | 说明 |
| --- | --- | --- |
| 需求提报 / 归集 | `sc_demand` + 调用方 | 引擎只接收已归集的需求行 |
| BOM 匹配 / 替代料 | `BomMatcher`（内存） | 不在 RFQ 引擎范围 |
| 供应商注册 / KYC / 黑名单维护 | `SupplierService` / `merchant_kyc` | 引擎只读 `supplier_code` / `status` |
| RFQ 询价 / 邀请 / 截止 / 校验 / 比价 / 授标建议 | **RfqEngine** | 纯内存，不落库 |
| 报价单持久化 / 状态回写 | 调用方 Repository | `sc_quote.status` accepted / rejected |
| 采购订单 / 合同 / 收货 / 质检 / 对账 / 付款 / 库存 | 下游采购与供应链模块 | 引擎不生成 PO，不写 `sales_order` / `settlement` / 库存 |
| 审批流 / 发函 / 供应商门户 | 调用方 / 外部系统 | 引擎不发送通知、不调用外部接口 |

与相邻引擎的边界：

- 价格口径可复用 `PricingEngine` 的成本/毛利结论，但 RFQ 引擎只比较供应商报价，不做客户定价；
- 账期只作为评分维度，不参与信用额度校验（信用相关见 `CreditTermsEngine`）；
- 授标结果进入采购订单后，订单/物流/结算分别由 `OrderService`、`ShipmentTracker`、`SettlementService` 负责。

## 12. 边界与未做事项

1. **数量拆分未实现**：拆单是行级（不同行给不同供应商）；同一行的 60/40 数量拆分需拆成多个需求行或人工处理；
2. **多轮议价未实现**：同一供应商以“提交时间最新”为准（latest-wins），不维护多轮回价历史；如需多轮，调用方先归档历史报价；
3. **不做汇率折算**：币种不一致直接无效；多币种比价需先在 RFQ 层统一币种；
4. **不做税种/关税/退税规则**：`tax_rate` 为调用方传入的单一行级税率，金额 = 去税小计 × 税率；
5. **不自动授标/不自动改状态**：`award()` 只输出 `quote_updates` 建议，落库与审批由调用方完成；
6. **不校验项目归属**：报价 `project_id` 与 RFQ 一致性由调用方保证；
7. **不处理供应商能力/产能/资质证书**：资格校验仅覆盖状态、黑名单、邀请名单；
8. **不持久化 RFQ 状态**：如需 RFQ 文档版本与状态机留存，建议调用方落 `sc_project_event`（引擎不写）；
9. **不执行数据库删除**：本引擎无任何写 SQL，也不触发 `ON DELETE CASCADE`；
10. **时间基准**：金额与评分只依赖入参 `as_of` / `deadline`，不使用系统时钟参与计算（未传 `as_of` 时取 `today` 仅作默认）。
