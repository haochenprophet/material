# 信用 / 账期 / AR 账龄系统（CreditTermsEngine）

> 领域引擎：`material/platform/app/Data/CreditTermsEngine.php`
> 测试：`material/platform/tests/credit-terms-engine.php`（**129 PASS / 0 FAIL**）
> 文档定位：把「客户信用额度 + 账期 + 未结应收 + 逾期 + 风险」解析成可展示、可审批、可审计的**结构化信用结论**。

## 1. 定位与硬边界

| 项 | 值 |
| --- | --- |
| 实现 | `material/platform/app/Data/CreditTermsEngine.php`（`final class CreditTermsEngine`） |
| 测试 | `material/platform/tests/credit-terms-engine.php`，命令：`php material/platform/tests/credit-terms-engine.php` |
| 运行环境 | PHP 8.4、`declare(strict_types=1)`、无 Composer 依赖 |
| 数据依赖 | **纯数组入参**；不访问 PDO/MySQL、不执行任何 SQL/DDL、不读写文件、不调用外部服务 |
| 配置方式 | 构造函数注入默认阈值；每次调用可用 `$options` 覆盖 |
| 幂等性 | 同一输入 + 同一 `as_of`，输出完全一致（无 `time()`/随机量参与） |

明确**不做**：

1. 不查询、不回写 `sales_order` / `settlement` / `ar_invoice` / `sc_enterprise_metric`；
2. 不生成订单、发票、结算单、收款单，不改变任何单据状态；
3. 不计算 GMV、佣金、税率、汇率，金额一律以调用方传入为准；
4. 不执行任何数据库删除（`DELETE` / `TRUNCATE` / `DROP` / `ALTER ... DROP`），本引擎与数据库写入无关；
5. 不自动冻结/解冻账户、不自动扣款；只输出**建议**（`credit_action`），由风控/财务人工审批后由其他系统执行；
6. 不多币种折算：默认 CNY，发票币种不一致只告警，按同币种直接汇总（见 §7.4）。

接入方式：调用方用只读查询/仓储把客户主数据、未结应收、企业指标转成数组 → 调 `assess()` → 把 `reasons` / `credit_action` 展示给业务或落审计表（落库由调用方负责）。

## 2. 商业语义

### 2.1 额度口径

| 概念 | 口径 | 说明 |
| --- | --- | --- |
| 信用额度 `limit` | 客户主数据的 `credit_limit` | 财务/风控维护；引擎只读。缺失按 0 处理并告警 |
| 未结应收 `ar_outstanding` | Σ 未结发票 `amount - paid_amount` | 只统计 open 发票；作废/核销不计 |
| 在途占用 `pending_exposure` | 已下单未开票金额 | 默认计入已用额度；`include_pending=false` 可关闭 |
| 已用额度 `used` | `ar_outstanding + pending_exposure` | 额度占用的唯一口径 |
| 可用额度 `available` | `max(0, limit - used)` | 展示口径；真实差额见 `raw_available`（可为负） |
| 超额 `over_limit` | `used > limit + tolerance` | 容差默认 0.01，吸收浮点/汇总误差 |
| 超额金额 `over_limit_amount` | `max(0, used - limit)` | 已超额时为正 |
| 使用率 `utilization` | `limit > 0 ? used/limit : (used > tolerance ? 1.0 : 0)` | 保留 4 位；额度为 0 时封顶 1.0，超额度用 `over_limit_amount` 表达 |
| 本次申请 `requested_amount` | 新赊销订单金额 | 用于计算 `projected_*` 与下单结论；缺省 0 表示只评估存量 |

### 2.2 账期口径

账期决定「发票什么时候到期」，直接影响账龄、逾期与风险，但**不改变额度占用**（额度只看未结金额）。

| 账期 | 规范代码 | 到期日基准 | 是否占用信用额度 |
| --- | --- | --- | --- |
| 预付 | `prepay` | 开票日（款到发货） | 否 |
| 货到付款 | `cod` | 交付日（缺省开票日） | 否 |
| 净 30 / 60 / 90 天 | `net_30` / `net_60` / `net_90` | 开票日 + N 天 | 是 |
| 月结（月末付款） | `monthly_0` | 开票月月末 | 是 |
| 月结 30 / 60 / 90 天 | `monthly_30` / `monthly_60` / `monthly_90` | 开票月月末 + N 天 | 是 |

别名（大小写、空格、连字符、下划线均可）：`net30` / `NET-30` / `n30`、`月结` / `月结30` / `EOM` / `month_end`、`预付` / `预付款` / `款到发货` / `prepaid`、`货到付款` / `到付` / `COD` / `cash_on_delivery`。

补充规则：

- `grace_days`：在计算出的到期日上再加宽限天数（0–3650）；
- 月结可用 `settlement_days` 覆盖结算天数（0–366）；
- 月结按「开票月最后一天」起算，不按开票日 + N 天；
- 未配置账期时使用 `default_terms`（默认 `net_30`），并输出 `TERMS_DEFAULTED`（info）留痕。

### 2.3 AR 账龄与逾期

- **账龄桶**按「逾期天数 `days_past_due`」分档，四档固定：

| 桶 | 逾期天数（含边界） | 含义 |
| --- | --- | --- |
| `0-30` | 0–30 | 未到期（0 天）与逾期 1–30 天 |
| `31-60` | 31–60 | 逾期 31–60 天 |
| `61-90` | 61–90 | 逾期 61–90 天 |
| `90+` | > 90 | 逾期 91 天及以上 |

- **未到期发票**（`due_date >= as_of`）的 `days_past_due = 0`，按上表落入 `0-30` 桶；同时单独给出 `not_due_amount`（未到期金额）与 `due_today_amount`（到期日当天金额），便于区分「未到期」和「逾期 1–30 天」。
- **逾期判定**：`due_date < as_of` 且 `outstanding > tolerance` 且未结（作废/核销除外）。**到期当天不算逾期**。
- 部分收款按净额计：`outstanding = amount - paid_amount`；全额收款后不计入 AR。
- 发票状态映射：

| 状态 | 处理 |
| --- | --- |
| `paid` / `settled` / `closed` | 已结清；若仍有余额则视为**账务漂移**，保留在 AR 并输出 `INVOICE_STATUS_DRIFT`（warning） |
| `void` / `cancelled` / `canceled` / `written_off` | 不进入 AR（`excluded_count`），不计入额度占用 |
| 其他（`open` / `partial` / 自定义） | 按未结应收处理 |

- 账龄输出同时给出 `total_outstanding`、`overdue_amount`、`overdue_count`、`max_days_past_due`、`weighted_avg_days_past_due`（按金额加权的逾期天数）、`oldest_due_date`、各桶 `amount/count/share`。

### 2.4 风险、冻结与解冻

风险等级由可解释因子累加（0–100），`credit_action` 由独立规则判定；两者都输出，供风控复核。详见 §5。冻结/解冻均为**建议**，不自动生效。

## 3. 输入契约

### 3.1 `customer`（客户主数据）

| 字段 | 必填 | 别名 | 说明 |
| --- | --- | --- | --- |
| `customer_id` | 否 | `customer_no` / `org_id` / `id` | 客户主体标识 |
| `name` | 否 | `customer_name` / `company_name` | 展示名称 |
| `credit_limit` | 否 | `credit_line` / `limit` / `quota` / `credit_amount` | 信用额度；缺失按 0 并告警，负数抛异常 |
| `status` | 否 | `credit_status` / `state` | 缺省 `active`；`frozen` / `blocked` / `suspended` / `credit_hold` / `hold` 视为冻结 |
| `frozen` | 否 | `credit_frozen` | 显式冻结标记，优先级高于 `status` |
| `terms` | 否 | `terms_code` / `payment_terms` / `credit_terms` | 客户默认账期 |
| `pending_order_amount` | 否 | `pending_exposure` / `open_order_amount` | 在途订单占用（负数抛异常） |
| `requested_amount` | 否 | `new_order_amount` / `order_amount` | 本次申请金额（也可用 options 覆盖） |
| `currency` | 否 | — | 缺省取 options.currency |
| `metrics` | 否 | — | `sc_enterprise_metric` 快照，仅作风险信号（见 §7.3） |

### 3.2 `invoices`（未结应收发票 / receivable 列表）

| 字段 | 必填 | 别名 | 说明 |
| --- | --- | --- | --- |
| `invoice_id` | 否 | `invoice_no` / `id` / `ar_no` | 发票号；告警与明细定位 |
| `customer_id` | 否 | `customer_no` / `org_id` / `buyer_org_id` | 归属客户 |
| `amount` | **是** | `invoice_amount` / `total` / `payable_amount` | 应收金额，非负 |
| `paid_amount` | 否 | `paid` / `settled_amount` / `received_amount` | 已收金额，非负；缺省 0 |
| `invoice_date` | 条件必填 | `issued_at` / `created_at` / `date` / `billed_at` | 无 `due_date` 时必填，用于按账期推导到期日 |
| `due_date` | 否 | `payment_due_date` / `due_at` | 显式到期日，优先于账期计算 |
| `terms` | 否 | `terms_code` / `payment_terms` / `credit_terms` | 发票级账期；缺省用客户账期/默认账期 |
| `status` | 否 | `invoice_status` | 缺省 `open`；映射见 §2.3 |
| `currency` | 否 | — | 与评估币种不一致时输出 warning |
| `delivery_date` | 否 | — | COD 到期日基准，缺省开票日 |
| `grace_days` / `settlement_days` | 否 | — | 发票级覆盖账期选项 |

非法输入（非数组、金额非数字/负数、日期非法、缺少金额、未知账期、缺少开票日且无到期日）一律抛 `InvalidArgumentException`；业务结论（超额、逾期、冻结建议）**不抛异常**，走结构化结果。

### 3.3 `options`（可覆盖默认阈值）

| 选项 | 默认 | 含义 |
| --- | --- | --- |
| `tolerance` | `0.01` | 金额比较容差（非负） |
| `scale` | `2` | 金额小数位（0–6） |
| `currency` | `CNY` | 评估币种（3–8 位字母） |
| `as_of` | `null`（今天） | 评估基准日 `YYYY-MM-DD` |
| `default_terms` | `net_30` | 缺省账期 |
| `terms` | — | 显式覆盖客户账期 |
| `requested_amount` | 0 | 本次申请金额 |
| `pending_exposure` | 客户字段 | 在途订单占用 |
| `include_pending` | `true` | 在途占用是否计入已用额度 |
| `watch_after_days` | `30` | 观察名单最长逾期阈值 |
| `freeze_after_days` | `90` | 严重逾期/冻结建议阈值 |
| `watch_utilization` | `0.80` | 观察名单使用率阈值 |
| `near_limit_utilization` | `0.90` | 下单审批线使用率 |
| `approval_over_ratio` | `0.10` | 预计超额可转审批的比例（相对额度） |
| `unfreeze_max_days` | `30` | 解冻允许的最长逾期 |
| `unfreeze_max_utilization` | `0.80` | 解冻允许的最高使用率 |
| `freeze_over_ratio` | `1.20` | 超额冻结建议的使用率阈值 |
| `concentration_ratio` | `0.10` | 90+ 天账龄集中度告警阈值 |
| `metrics` | 客户字段 | 企业指标快照 |
| `terms_options` | — | 透传给到期日计算的 `delivery_date` / `grace_days` / `settlement_days` |

比例类选项合法范围 0–1，天数类为非负整数，非法配置抛 `InvalidArgumentException`。

## 4. 输出结构

`assess(array $customer, array $invoices = [], array $options = []): array` 返回：

| 键 | 说明 |
| --- | --- |
| `as_of` | 评估基准日 |
| `currency` | 评估币种 |
| `customer` | `id/name/status/frozen/credit_limit/limit_missing/terms_code` |
| `terms` | 账期描述符（见 §2.2） |
| `credit` | 额度现状与下单决策（见 §4.1） |
| `aging` | AR 账龄分桶与逐票明细（见 §4.2） |
| `overdue` | 逾期汇总：`count/amount/max_days_past_due/oldest_due_date/has_overdue` |
| `risk` | `level/score/signals/metrics` |
| `credit_action` | `action/frozen_now/suggest_freeze/suggest_unfreeze/reasons` |
| `reasons` | 全量原因列表（已排序、去重） |
| `summary` | `ok/critical/warning/info` 计数 |

`summary.ok = critical == 0 && warning == 0`；`info` 不影响 `ok`。

### 4.1 `credit` 块

`terms_code`、`terms_credit_supported`、`limit`、`limit_missing`、`ar_outstanding`、`pending_exposure`、`used`、`available`、`raw_available`、`requested`、`projected_used`、`projected_available`、`utilization`、`projected_utilization`、`over_limit`、`over_limit_amount`、`projected_over_limit`、`projected_over_limit_amount`、`frozen`、`can_place_order`、`decision`、`reasons`。

### 4.2 `aging` 块

`as_of`、`currency`、`buckets`（四个固定桶，含 `amount/count/share`）、`total_outstanding`、`overdue_amount`、`overdue_count`、`not_due_amount`、`due_today_amount`、`open_count`、`closed_count`、`excluded_count`、`max_days_past_due`、`weighted_avg_days_past_due`、`oldest_due_date`、`invoices`、`reasons`、`summary`。

`invoices` 为逐票归一化结果：`invoice_id/customer_id/currency/amount/paid_amount/outstanding/invoice_date/due_date/terms_code/status/open/excluded/overdue/overpaid/status_mismatch/days_past_due/days_outstanding/bucket`，按到期日升序。

### 4.3 `reasons` 结构

```php
[
  'code' => 'CREDIT_OVER_LIMIT',        // 稳定原因码，可直接映射工单/告警
  'severity' => 'critical',              // critical | warning | info
  'scope' => 'credit',                   // terms | aging | credit | risk | metrics
  'invoice_id' => 'INV-2026-001',        // 发票级原因才有值，否则 null
  'amount' => 500.0,                     // 相关金额，可为 null
  'message' => '已用额度 ... 超过信用额度 ...',
]
```

排序固定为 `critical → warning → info`，同级别按 `scope`、`code` 稳定排序，完全重复的原因会去重。

## 5. 风控规则

### 5.1 下单决策矩阵（`credit.decision`）

按顺序匹配，先命中先返回：

| # | 条件 | 结论 | 原因码 |
| --- | --- | --- | --- |
| 1 | 客户已冻结 | `reject` | `CREDIT_ACCOUNT_FROZEN`（critical） |
| 2 | 账期不占用额度（预付/货到付款） | `allow` | `TERMS_NO_CREDIT`（info） |
| 3 | 当前已超额 | `reject` | `CREDIT_OVER_LIMIT`（critical） |
| 4 | 预计未超额且使用率 < 90% | `allow` | — |
| 5 | 预计未超额且使用率 ≥ 90% | `allow_with_approval` | `CREDIT_NEAR_LIMIT`（warning） |
| 6 | 预计超额，但超额 ≤ 额度 × 10% + 容差 | `allow_with_approval` | `CREDIT_ORDER_OVER_LIMIT_APPROVAL`（warning） |
| 7 | 其余预计超额 | `reject` | `CREDIT_ORDER_OVER_LIMIT`（critical） |

> 第 4/5 条的「使用率」指当前存量使用率（`utilization`）；`requested_amount=0` 时即只评估存量。`can_place_order = decision !== 'reject'`。

### 5.2 风险评分（`risk.score`，上限 100）

| 因子 | 条件 | 分值 |
| --- | --- | --- |
| 超额 | `over_limit` | +30 |
| 使用率 | ≥120% / ≥100% / ≥90% / ≥75% / ≥50% | +15 / +10 / +6 / +4 / +2（只取最高一档） |
| 最长逾期 | ≥90 / ≥60 / ≥30 / ≥1 天 | +35 / +25 / +15 / +5（只取最高一档） |
| 逾期占比 | ≥50% / ≥25% / >0 | +12 / +6 / +2（只取最高一档） |
| 账户冻结 | `frozen_now` | +8 |
| 状态漂移 | 存在「已结清状态但仍有余额」发票 | +3 |
| 企业指标弱 | 响应率 <70%、交付评分 <3.5、质量评分 <3.5（5 分制） | 每项 +4，合计最多 +8 |

等级：`score >= 65 → critical`，`>= 40 → high`，`>= 15 → medium`，否则 `low`。`signals` 逐项列出因子与权重，保证评分可解释。

### 5.3 冻结 / 解冻建议（`credit_action.action`）

| 当前状态 | 条件 | 建议 |
| --- | --- | --- |
| 未冻结 | 最长逾期 ≥ 90 天，或（超额且使用率 ≥ 120%），或（逾期占比 ≥ 50% 且最长逾期 ≥ 60 天） | `freeze_suggested`（原因 critical） |
| 未冻结 | 最长逾期 ≥ 30 天，或已超额，或使用率 ≥ 80% | `watch`（warning） |
| 已冻结 | 最长逾期 ≤ 30 天 且 未超额 且 使用率 ≤ 80% | `unfreeze_suggested`（warning） |
| 已冻结 | 不满足解冻条件 | `keep_frozen`（warning） |
| 其他 | — | `none` |

注意：`risk.level` 是评分结果，`credit_action.action` 是规则结果，两者独立；例如「超额 30%、无逾期」风险分为 high、动作为 `freeze_suggested`。

### 5.4 原因码总表

| 原因码 | 级别 | 触发 |
| --- | --- | --- |
| `CREDIT_LIMIT_MISSING` | warning | 客户未维护信用额度（按 0 处理） |
| `CREDIT_OVER_LIMIT` | critical | 已用额度超限 |
| `CREDIT_NEAR_LIMIT` | warning | 使用率达到审批线 |
| `CREDIT_ORDER_OVER_LIMIT_APPROVAL` | warning | 本次申请后预计超额，但在审批带内 |
| `CREDIT_ORDER_OVER_LIMIT` | critical | 本次申请后预计超额，超出审批带 |
| `CREDIT_ACCOUNT_FROZEN` | critical | 客户已冻结，禁止赊销下单 |
| `TERMS_NO_CREDIT` | info | 预付/货到付款不占用额度 |
| `TERMS_DEFAULTED` | info | 未配置账期，使用默认账期 |
| `AR_OVERDUE` | warning | 存在逾期（< 90 天） |
| `AR_SEVERE_OVERDUE` | critical | 最长逾期 ≥ 90 天 |
| `AR_AGING_CONCENTRATION` | warning | 90+ 天账龄占比 ≥ 10% |
| `INVOICE_OVERPAID` | warning | 收款超过应收金额 |
| `INVOICE_STATUS_DRIFT` | warning | 已结清状态仍有余额 |
| `INVOICE_CURRENCY_MISMATCH` | warning | 发票币种与评估币种不一致 |
| `INVOICE_DUE_BEFORE_ISSUE` | warning | 到期日早于开票日 |
| `CREDIT_FREEZE_SUGGESTED` | critical | 建议冻结 |
| `CREDIT_UNFREEZE_SUGGESTED` | warning | 建议解冻 |
| `CREDIT_KEEP_FROZEN` | warning | 保持冻结 |
| `CREDIT_WATCH` | warning | 列入观察 |
| `METRIC_WEAK` | warning | 企业指标偏弱（响应率/交付/质量） |

## 6. 分期 / 账期计划

`installmentPlan(array $plan): array` 把总额拆成若干期并计算到期日，**不生成收款单**。

### 6.1 入参

| 字段 | 必填 | 说明 |
| --- | --- | --- |
| `total` | 是 | 分期总额，> 0 |
| `installments` / `count` | 否 | 期数 1–60；与 `amounts`/`ratios` 同时提供时数量必须一致 |
| `amounts` | 否 | 显式每期金额，合计必须等于 `total` |
| `ratios` | 否 | 每期比例，合计必须为 1 |
| `first_due` | 条件必填 | 首期到期日；`due_dates` 缺省时必填 |
| `due_dates` | 否 | 显式到期日列表，数量必须等于期数 |
| `interval` | 否 | `monthly`（默认）或 `days` |
| `interval_days` | 否 | `days` 模式下的间隔天数（1–366） |

- 等额分期：`total / count` 按 scale 舍入为中间期金额，**尾差全部归入末期**（如 1000/3 → 333.33 / 333.33 / 333.34）；
- 比例分期：每期 `total × ratio` 舍入，末期吸收尾差；
- 按月推期：对月末做**夹取**（`2026-01-31` → `2026-02-28` → `2026-03-31`），不会出现 PHP `+1 month` 溢出到 3 月；
- 校验失败（总额 ≤ 0、期数越界、比例合计 ≠ 1、金额合计 ≠ total、到期日数量不符、未知 interval、缺 `first_due`）抛 `InvalidArgumentException`。

### 6.2 出参

`total`、`count`、`method`（`equal` / `explicit` / `ratio`）、`interval`、`interval_days`、`first_due`、`last_due`、`installments`（`seq/due_date/ratio/amount`）、`totals`（`amount/difference/matches_total`）、`reasons`。

## 7. 与主数据表的映射边界

> 引擎只接收数组；下列映射由调用方（只读仓储/查询）完成，**引擎不感知表名、不写库**。

### 7.1 `sales_order`

| 源字段 | 入参 | 边界说明 |
| --- | --- | --- |
| `sales_order.buyer_org_id` / `buyer_user_id` | `customer.customer_id` / `invoices[].customer_id` | 客户主体；无组织的散客按用户维度 |
| `sales_order.total` | `invoices[].amount` | **仅当订单已确认应收/已开票**才生成 AR；订单本身不直接作为账龄对象 |
| `sales_order.paid_amount` | `invoices[].paid_amount` | 未开票订单的预收不减少 AR，只影响在途占用 |
| `sales_order.created_at` | `invoices[].invoice_date` | 若使用实际开票时间，应以开票记录为准 |
| `sales_order.status` | `invoices[].status` | `cancelled` → 排除；`completed/shipped/received` → `open`（未收款仍挂账）；`paid` 语义由收款事实决定 |
| 未开票订单合计 | `customer.pending_order_amount` | 作为 `pending_exposure` 占用额度，**不计入账龄**；`include_pending=false` 可关闭 |

关键边界：`sales_order.total` 不等于 AR。已发货未开票、已开票未确认、赊销合同分期等场景，必须由调用方决定哪些金额进入 `invoices`。

### 7.2 `settlement`

| 源字段 | 是否进入引擎 | 边界说明 |
| --- | --- | --- |
| `settlement.seller_org_id` | 否 | 结算单是**平台 → 卖家**的应结，不是买家 AR |
| `settlement.gross_amount` / `commission` / `service_fee` | 否 | 佣金/服务费口径，与客户信用无关 |
| `settlement.net_amount` | **否** | **禁止**把结算净额计入客户 `ar_outstanding` 或 `used` |
| `settlement.status = paid` | **否** | 平台已把货款结给卖家，**不代表客户已还款**，不能抵扣客户欠款 |
| `settlement.refund_amount` | 否 | 卖家结算退款口径；客户侧退款应通过红冲应收（负向 receipt）体现，由调用方处理 |

只有「赊销场景下平台对客户形成的 `receivable` / `ar_invoice`」才允许进入 `invoices`；`settlement` 与客户 AR 是两个独立账本，混用会导致额度虚减/虚增。

### 7.3 `sc_enterprise_metric`

| 源字段 | 入参 | 边界说明 |
| --- | --- | --- |
| `metric_date` | `metrics.metric_date` | 只回显快照日期 |
| `gmv` / `order_count` | `metrics.gmv` / `metrics.order_count` | **只回显、不参与评分**；引擎不计算 GMV，也不据此推导额度 |
| `response_rate`（%） | `metrics.response_rate` | < 70 时 +4 分并输出 `METRIC_WEAK` |
| `delivery_score`（5 分制） | `metrics.delivery_score` | < 3.5 时 +4 分 |
| `quality_score`（5 分制） | `metrics.quality_score` | < 3.5 时 +4 分 |

边界：企业指标是**风险加项**（合计最多 +8 分），不是会计口径。信用额度必须来自财务/风控维护的客户主数据；引擎不写 `sc_enterprise_metric`，不据此自动提额/降额。

### 7.4 其他信用模块与通用边界

| 模块 | 关系 |
| --- | --- |
| `Domain/CreditScoring`（评价评分 0–100） | 商家/物料口碑评分，**不是**信用额度或账期；本引擎不读写 `credit_event`，两者可同时作为风控输入但互不覆盖 |
| `Domain/CreditHistory` | 信用分曲线展示，本引擎不消费 |
| `Repository/PdoCreditRepository` | 数据库访问层；本引擎不做 DB 访问，接入时由调用方把查询结果转数组 |
| `Domain/SettlementService` | 卖家结算状态机，与客户 AR 独立 |
| 币种 | 单一评估币种（默认 CNY）；发票币种不一致只输出 `INVOICE_CURRENCY_MISMATCH` warning，**不做汇率换算**，金额按同币种直接汇总 |

## 8. 测试与验证

运行：

```bash
php -l material/platform/app/Data/CreditTermsEngine.php
php -l material/platform/tests/credit-terms-engine.php
php material/platform/tests/credit-terms-engine.php
```

当前结果：**129 PASS / 0 FAIL**。覆盖：

1. **账期**：net 30/60/90、月结（月末/月末+30）、预付、货到付款、宽限期、别名、非法账期；
2. **额度**：额度/已用/可用、容差边界（0.005 / 0.02）、超额金额、负可用额度、在途占用、`include_pending`；
3. **下单决策**：allow、允许审批（10% 审批带边界 6 万/6.0001 万）、拒绝、冻结、预付不占额度、零额度/缺额度；
4. **账龄**：30/31/90/91 天桶边界、桶占比、加权平均账龄、未到期/到期当天、部分收款、已结清、作废、超收、状态漂移、币种不一致、到期早于开票、空 AR；
5. **逾期**：到期当天不算逾期、逾期 1 天、混合逾期明细、95 天严重逾期（critical）、45 天普通逾期（warning）；
6. **风险与动作**：低/中/高/critical 分级、评分 2/8/35/45/47/87 场景、冻结建议、观察、解冻建议、保持冻结、弱指标加项、90+ 集中度告警、原因排序；
7. **分期**：等额、尾差、显式金额、比例、显式到期日、月末夹取、按天间隔、7 类非法输入；
8. **结构/边界**：顶层字段、原因结构、日期格式、`summary` 一致性、幂等、`creditPosition`/`riskProfile` 口径一致、空客户空 AR、非法日期/负额度/非数组发票/缺金额/未知账期/非法容差。

## 9. 落地建议

1. **只读接入**：用仓储一次性取「客户主数据 + 未结发票 + 在途订单 + 企业指标快照」，转数组后调用 `assess()`；
2. **基准日固定**：批量任务务必显式传 `as_of`（如月末结账日），避免跨天结果漂移；
3. **决策留痕**：把 `credit.decision`、`risk.score`、`credit_action.action`、`reasons` 原样落审计表/工单，便于复核与追责；
4. **人工确认**：冻结/解冻建议、审批带订单必须走人工审批；引擎只建议，不执行；
5. **阈值治理**：`freeze_after_days`、`near_limit_utilization`、`approval_over_ratio` 等通过构造函数注入，按客户分层（战略客户/普通客户）配置不同阈值；
6. **数据库删除**：本引擎不写库、不删除数据；若后续把结论落库，清理脚本必须遵守 `material/platform/docs/DATABASE-DELETE-POLICY.md`（人工确认 + 备份 + 回滚方案）。

## 10. 版本

| 版本 | 变更 |
| --- | --- |
| v1 | 首版：额度/账期/账龄/逾期/风险/冻结建议/分期计划，129 条测试断言 |
