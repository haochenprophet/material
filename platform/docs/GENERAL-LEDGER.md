# 总账 / 复式记账（General Ledger）

> 领域类：`material/platform/app/Data/GeneralLedger.php`
> 测试：`material/platform/tests/general-ledger.php`（**65 PASS / 0 FAIL**）
> 运行：`php material/platform/tests/general-ledger.php`
> 依赖：PHP 8.4、`declare(strict_types=1)`、无 Composer、无 PDO、无数据库访问。

## 1. 定位与硬边界

`GeneralLedger` 是**纯内存、纯数组**的复式记账/总账领域服务，用来验证账务规则、
生成基础报表和演示 AR/AP 辅助核算。它**不是正式财务系统**，不能替代任何法定账簿、
ERP 财务模块或代账/审计系统。

本类明确不负责：

- 凭证审批、制单/审核/记账/结账的岗位分离与电子签名；
- 发票、税控、进项/销项认证、税务申报；
- 审计追踪（谁在何时改了哪张凭证）、防篡改与归档；
- 外币折算、多币种重估、合并报表、分部报告；
- 存货计价（先进先出/加权平均）、折旧、摊销、减值、预计负债；
- 银行对账、支付网关回调、退款审批、结算放款；
- 数据库持久化、并发控制、幂等键落库；
- 自动结转损益、自动生成关账分录、反关账；
- 权责发生制/收付实现制的自动判断——确认时点由调用方按会计政策决定。

正式财务系统仍是法定账套的**唯一权威来源**；本类的输出只应用于测试、测算、
报表原型和业务系统内的辅助校验，不能用于报税、审计或对外披露。

## 2. 会计口径

### 2.1 会计主体与账套

- 一个 `new GeneralLedger(...)` 实例 = **一个会计主体、一个账套、一种记账本位币**。
- 类内没有 `company_id` / `org_id` / 币种维度；平台、卖家、买家如各自建账，
  应分别实例化，不要把多个主体的分录混在同一实例。
- 默认只处理人民币金额；没有汇率字段，跨币种数据必须由调用方先折算。

### 2.2 会计期间

- 格式固定为 `YYYY-MM`（如 `2026-11`）；日期可选 `YYYY-MM-DD`。
- 分录必须提供 `period` 或 `date` 之一；两者同时提供时必须落在同一月份。
- 试算平衡表、资产负债表按“截至某期间”的**累计**口径取数；
  利润表按 `from .. to` 的**期间**口径取数。
- 关账后该期间禁止再入账；关账按时间顺序进行，不支持关闭更早的期间，
  当前版本也不提供反关账 API。

### 2.3 借贷与金额

- 复式记账：每张分录至少两条明细，借方合计必须等于贷方合计。
- 单条明细只能记借方或贷方之一，金额必须为正；负数、零、同时借贷都会被拒绝。
- 金额默认保留 **2 位小数**（可用构造参数 `precision` 设为 0–4），
  每条明细先四舍五入，再汇总、比较平衡；小于最小精度的金额会被拒绝。
- 平衡比较使用 `1e-9` 浮点保护，避免 `0.1 + 0.2` 类误差误报。
- 没有“容差内自动调平”：不平就是不平，不会自动补一笔尾差分录。

### 2.4 科目与余额方向

科目类型只有五类；默认余额方向如下，科目表可用 `normal_balance` 覆盖
（用于备抵科目等特殊场景）：

| 类型 | 含义 | 默认余额方向 | 报表归属 |
|---|---|---|---|
| `asset` | 资产 | 借 | 资产负债表·资产 |
| `liability` | 负债 | 贷 | 资产负债表·负债 |
| `equity` | 权益 | 贷 | 资产负债表·权益 |
| `revenue` | 收入 | 贷 | 利润表·收入 |
| `expense` | 费用 | 借 | 利润表·费用 |

余额口径：

- 科目**有符号余额** = 借方累计 − 贷方累计（借正贷负）；
- `normal_amount`（正常方向余额）= 按科目正常余额方向取正，
  例如应付账款贷方 500 时 `balance = -500`、`normal_amount = 500`；
- 试算平衡表同时给出发额、借/贷方余额和正常方向金额；
- 辅助核算（AR/AP）的 `balance` 同样采用“借正贷负”的有符号口径，
  用 `side`（`debit` / `credit`）表达方向。

### 2.5 利润表与资产负债表口径

- 收入、费用**不自动结转**到本年利润。资产负债表在权益部分增加一行合成科目
  `3999 本期未结转损益`，金额为账套**累计**“收入 − 费用”；
  若业务方已手工把损益结转到 `4103 本年利润` / `4104 利润分配`，
  该合成行自然为 0，不会重复计算。
- 资产负债表恒等式：`资产 = 负债 + 权益`（权益含 `3999`）。
- 报表只列出有发生额的科目；零发生额科目不出现在行项目中。
- 资产负债表中的“本期未结转损益”是**账套累计**口径，不是单月口径；
  按月手工结转后该行会归零。

### 2.6 AR / AP 辅助核算

- 科目表通过 `aux_type` 声明辅助核算类型：`customer` 或 `supplier`；
  应收/预收默认按客户，应付默认按供应商。
- 辅助科目每条明细必须带 `party`（也接受 `party_id` / `customer_id` /
  `supplier_id`）；非辅助科目带 `party` 会被拒绝，避免辅助账错挂。
- 辅助报表同时给出：按科目、按辅助对象、按明细行的余额，以及
  **控制科目余额 vs 辅助明细余额**的勾稽差 `difference`。
  正常过账时 `difference` 必须为 0；`unassigned` 仅作防御性核对保留。
- 本类不做账龄分析、坏账准备、信用额度、核销、对账单和客户合并。

## 3. 内置科目表

`GeneralLedger::defaultChart()` 提供最小可用科目表；也可以传入自定义科目表。
编码沿用中国企业会计科目习惯，但仅作示例，不做法定科目强制。

| 编码 | 名称 | 类型 | 辅助核算 |
|---|---|---|---|
| 1001 | 库存现金 | asset | — |
| 1002 | 银行存款 | asset | — |
| 1122 | 应收账款 | asset | customer |
| 1221 | 其他应收款 | asset | — |
| 1403 | 原材料 | asset | — |
| 1405 | 库存商品 | asset | — |
| 1601 | 固定资产 | asset | — |
| 2202 | 应付账款 | liability | supplier |
| 2203 | 预收账款 | liability | customer |
| 2211 | 应付职工薪酬 | liability | — |
| 2221 | 应交税费 | liability | — |
| 2241 | 其他应付款 | liability | — |
| 2501 | 长期借款 | liability | — |
| 4001 | 实收资本 | equity | — |
| 4002 | 资本公积 | equity | — |
| 4103 | 本年利润 | equity | — |
| 4104 | 利润分配 | equity | — |
| 6001 | 主营业务收入 | revenue | — |
| 6051 | 其他业务收入 | revenue | — |
| 6401 | 主营业务成本 | expense | — |
| 6403 | 税金及附加 | expense | — |
| 6601 | 销售费用 | expense | — |
| 6602 | 管理费用 | expense | — |
| 6603 | 财务费用 | expense | — |

自定义科目表要求：`code` 唯一且非空、`name` 非空、`type` 属于五类、
`normal_balance` 为 `debit` 或 `credit`、`aux_type` 为 `customer` /
`supplier` / 空。非法科目表在构造函数直接抛 `InvalidArgumentException`
（属于程序编码错误，不进入结构化错误流）。

## 4. 使用方式与数据结构

### 4.1 构造

```php
$ledger = new GeneralLedger();                    // 内置科目表，2 位小数
$ledger = new GeneralLedger($chart, ['precision' => 4]); // 自定义科目表
```

### 4.2 分录输入

```php
$entry = [
    'id'     => 'JE-202611-001',     // 可选；省略时自动生成 JE-000001
    'period' => '2026-11',           // 或提供 date；两者一致
    'date'   => '2026-11-15',        // 可选
    'ref'    => 'sales_order:SO-1001',
    'memo'   => '赊销确认收入',
    'lines'  => [
        ['account' => '1122', 'debit' => 1130.00, 'party' => 'buyer_org:1001', 'memo' => '应收'],
        ['account' => '6001', 'credit' => 1000.00, 'memo' => '收入'],
        ['account' => '2221', 'credit' => 130.00, 'memo' => '销项税'],
    ],
];
```

- `id` 是**账套内唯一**的分录号；重复会被拒绝。类**不**根据 `ref` 自动去重，
  业务侧仍须用支付/退款/结算的幂等键保证只生成一次分录。
- `party` 是任意非空字符串键，类内不校验客户/供应商是否存在、是否属于本主体；
  建议使用 `buyer_org:<id>` / `seller_org:<id>` / `CUST-*` 等稳定外部键。
- 明细字段支持别名：`account_code`、`party_id`、`customer_id`、`supplier_id`、
  `description`，便于从 ORM/JSON 直接映射。

### 4.3 主要方法

| 方法 | 作用 | 返回 |
|---|---|---|
| `validateEntry(array $entry)` | 只校验、不改状态 | `ok`、规范化分录、借贷合计、结构化错误 |
| `post(array $entry)` | 校验并过账，失败不落账 | `ok` / `posted` / `entry` / `errors` |
| `postAll(array $entries)` | 批量过账，单条失败不阻塞其他条 | `posted`、`rejected`、逐条结果、汇总错误 |
| `trialBalance(?string $asOf)` | 截至期间的试算平衡表 | 行、借方/贷方发生额、余额、`balanced` |
| `accountBalance($code, ?$asOf, ?$party)` | 单科目余额，可按辅助对象过滤 | 借/贷/有符号余额/正常方向余额/方向 |
| `profitAndLoss($from, ?$to)` | 利润表 | 收入行、费用行、收入/费用/净利润 |
| `balanceSheet($asOf)` | 资产负债表 | 资产/负债/权益行、`3999` 合成行、恒等式校验 |
| `auxiliaryBalances($type, ?$asOf)` | 客户/供应商辅助核算 | 按科目/按对象/按行、控制数、勾稽差 |
| `accountsReceivable(?$asOf)` | 客户辅助中的资产科目 | 同上，仅资产类 |
| `accountsPayable(?$asOf)` | 供应商辅助中的负债科目 | 同上，仅负债类 |
| `closePeriod($period, $options)` | 期间关账 | 关账汇总（试算/P&L/BS）或结构化错误 |
| `isPeriodClosed($period)` / `closedPeriods()` | 查询关账状态 | bool / 期间列表 |
| `chart()` / `account($code)` / `entryCount()` / `postedEntries(?$period)` | 科目表与账套查询 | 数组 |

### 4.4 结构化错误

所有业务错误统一为：

```php
[
    'code'     => 'ENTRY_UNBALANCED',
    'severity' => 'error',
    'message'  => '借贷不平衡：借方 100.00，贷方 90.00，差额 10.00',
    'field'    => 'lines',
    'line'     => null,          // 明细级错误为 1 基行号
]
```

常用错误码：

| 错误码 | 触发条件 |
|---|---|
| `ACCOUNT_UNKNOWN` | 科目不在科目表 |
| `ENTRY_TOO_FEW_LINES` | 少于两条明细 |
| `ENTRY_UNBALANCED` | 借贷合计不等 |
| `ENTRY_DUPLICATE_ID` | 分录号已过账 |
| `ENTRY_PERIOD_INVALID` / `ENTRY_DATE_INVALID` | 期间/日期格式非法 |
| `ENTRY_PERIOD_DATE_MISMATCH` | 日期与期间不在同月 |
| `LINE_BOTH_SIDES` / `LINE_ZERO_AMOUNT` / `LINE_NEGATIVE_AMOUNT` | 明细金额非法 |
| `LINE_AMOUNT_TOO_SMALL` | 金额小于最小精度 |
| `PARTY_REQUIRED` / `PARTY_NOT_APPLICABLE` / `PARTY_TYPE_MISMATCH` | 辅助核算对象缺失或错挂 |
| `PERIOD_CLOSED` | 向已关账期间过账 |
| `PERIOD_ALREADY_CLOSED` | 重复关账 |
| `CLOSE_PERIOD_ORDER` | 倒序关账 |
| `CLOSE_PENDING_ENTRIES` | 关账时存在未过账/未平衡的待过账分录 |
| `CLOSE_TRIAL_BALANCE_UNBALANCED` | 关账前试算不平衡 |
| `CLOSE_AUX_UNRECONCILED` | 关账前 AR/AP 辅助账与控制科目未勾稽 |
| `PERIOD_INVALID` / `PERIOD_RANGE_INVALID` | 报表面向非法期间/倒置区间 |
| `AUX_TYPE_INVALID` | 辅助核算类型非法 |

`validateEntry`、`post`、`postAll`、报表和关账都返回 `errors` 数组；
错误使用 `severity = error`，当前没有 warning 级别（所有错误都会阻止入账或关账）。

### 4.5 关账规则

`closePeriod($period, $options)` 在以下任一条件成立时拒绝，且**不改变账套状态**：

1. 期间格式非法；
2. 该期间已关账；
3. 早于最近已关账期间（倒序关账）；
4. `pending_entries` 中存在归属该期间或更早期间的待过账分录
   （包括合法但尚未 `post` 的分录，以及未平衡/非法的草稿分录）；
5. 截至该期间的试算平衡表不平衡；
6. 截至该期间的客户/供应商辅助账与控制科目勾稽不一致。

成功时返回该期间的试算平衡、利润表和资产负债表摘要，并锁定该期间。
`pending_entries` 是可选参数：调用方可在关账前把待审草稿交给本类校验，
但本类不会替调用方过账；必须先 `post` 或作废。

## 5. 与 `sales_order` / `payment` / `settlement` 的映射边界

### 5.1 总原则：单向投影，不反向写库

本类**不读取数据库**，也不写回业务表。映射由调用方在应用层完成：

```text
业务表（唯一事实来源） → 会计政策/科目映射 → 分录数组 → GeneralLedger
                                      ↓
                              报表 / 勾稽 / 关账
```

- 类内的 `ref` 只用于展示和人工追溯，**不建立外键**；
- 类不校验 `sales_order` / `payment` / `settlement` 的状态机；
  调用方必须只对“已发生且应入账”的状态生成分录；
- 类不读取 `sales_order_line` 的存货成本、不计算毛利、不做存货结转；
- 类不替代 `PaymentReconciliation`：支付/退款/结算的资金级对账仍由
  `material/platform/app/Data/PaymentReconciliation.php` 完成；
  总账核对的是“分录层面的借贷平衡与辅助账勾稽”，两者互补。

### 5.2 参考映射（按会计主体选择，不是自动集成）

以下分录仅作**字段到科目**的参考。平台自营（总额法）、平台撮合（净额法）、
卖家自建账的确认口径不同，调用方必须先确定会计主体和收入确认政策。

| 业务事件 | 建议分录 | 关键字段/边界 |
|---|---|---|
| 赊销确认收入（权责发生制） | 借 `1122 应收账款`；贷 `6001 主营业务收入`、`2221 应交税费` | `sales_order.total` / `tax`；`party = buyer_org:<buyer_org_id>`；只对已确认收入的状态生成 |
| 收到成功支付 | 借 `1002 银行存款`；贷 `1122 应收账款` | `payment.status = succeeded`；`ref = payment:<payment_no>`；只映射成功态，退款另做 |
| 成功退款 | 借 `1122 应收账款`（或冲收入 `6001`）；贷 `1002 银行存款` | `refund.status = succeeded`；不要对 `payment` 的 `refunded/partial_refunded` 重复确认退款 |
| 采购入库形成应付 | 借 `1403 原材料` / `1405 库存商品`；贷 `2202 应付账款` | `party = seller_org:<seller_org_id>`；进项税可按自身政策拆 `2221` |
| 支付供应商 | 借 `2202 应付账款`；贷 `1002 银行存款` | 与采购入库金额、期间匹配；`payout` 可映射到此处 |
| 平台撮合收取买家款（代收） | 借 `1002 银行存款`；贷 `2202 应付账款—卖家` / `2241 其他应付款` | 净额法下**不得**把 GMV 全额确认平台收入 |
| 确认平台佣金/服务费 | 借 `2202 应付账款—卖家` / `2241 其他应付款`；贷 `6001 主营业务收入`、`2221 应交税费` | `settlement.commission`、`service_fee`；按平台会计政策确认 |
| 结算净额转应付卖家 | 借 `2202 应付账款—卖家`；贷 `2241 其他应付款—待放款`（或直接冲减代收款） | `settlement.net_amount = gross - commission - service_fee - refund_amount`；`pending/frozen/cancelled` 不入账 |
| 卖家放款 | 借 `2241 其他应付款—待放款` / `2202 应付账款`；贷 `1002 银行存款` | `payout.status = paid`；退款扣减不得与退款分录重复 |
| 结转销售成本（如自营） | 借 `6401 主营业务成本`；贷 `1405 库存商品` | 成本来自存货核算，不在本类计算；`sales_order_line` 只提供数量/商品维度 |

### 5.3 字段映射表

| 业务表字段 | 总账字段 | 说明 |
|---|---|---|
| `sales_order.order_no` | `entry.ref` / 建议 `entry.id` 前缀 | 追溯键，不建外键；建议 `sales_order:<order_no>` |
| `sales_order.total` | 应收/收入/税额拆分基数 | `total` 含税、运费、折扣后金额；拆分必须借贷平衡 |
| `sales_order.buyer_org_id` | `line.party`（`aux_type=customer`） | 建议 `buyer_org:<id>`；类不校验组织是否存在 |
| `sales_order.seller_org_id` | `line.party`（`aux_type=supplier`） | 建议 `seller_org:<id>`；供应商辅助核算 |
| `payment.payment_no` | `entry.ref` / `entry.id` 建议键 | `ref = payment:<payment_no>`；用 `idempotency_key` 在应用层去重 |
| `payment.status` | 是否生成分录 | 只在 `succeeded` 时确认收款；`refunded/partial_refunded` 不重复确认原收款 |
| `payment.amount` | 借方银行/贷方应收 | 与订单 `total`、退款金额联动核对 |
| `refund.refund_no` / `status` / `amount` | 退款分录 | 只对 `succeeded` 生成；与 `payment` 原流水关联，避免超退 |
| `settlement.settlement_no` | `entry.ref` | `settlement:<settlement_no>` |
| `settlement.gross_amount` | 结算毛额 | 净额法下不是平台收入；仅用于计算和核对 |
| `settlement.commission` / `service_fee` | 平台收入 | 只有这两项（按政策）进入平台收入 |
| `settlement.refund_amount` | 结算扣减 | 与 `refund` 表成功退款合计核对，避免重复扣减 |
| `settlement.net_amount` | 应付卖家/待放款 | 必须满足 `gross - commission - service_fee - refund_amount` |
| `settlement.status` | 是否入账 | `pending/frozen/cancelled` 不入账；`approved/paid/reconciled` 按政策选择时点 |
| `payout.status` / `amount` | 卖家放款 | 只对 `paid` 生成付款分录；本类不读取 `payout` |
| `payment_split.account_type` | 科目映射依据 | `seller` / `platform_commission` / `platform_service` / `logistics` / `tax`；类不直接消费 split |

### 5.4 明确不自动做的映射

- 不根据 `sales_order.status` 自动判断收入确认时点（发货/签收/验收/开票）；
- 不自动把 `payment_split` 转成多条分录；
- 不自动按 `settlement_line` 逐订单生成分录；
- 不自动生成红冲/反冲分录、不自动处理跨期调整；
- 不自动核对总账与 `PaymentReconciliation` 的资金级 findings；
- 不自动做汇兑损益、税额重算、佣金分成比例计算。

## 6. 测试

```bash
php material/platform/tests/general-ledger.php
```

当前结果：**PASS 65 / FAIL 0**（PHP 8.4.3）。

覆盖范围：

- 科目表五类、AR/AP 辅助属性；
- 借贷平衡、单条/零/负/超精度金额、未知科目、重复分录号；
- 日期-期间一致性、客户辅助对象缺失、非辅助科目错挂 party；
- 金额四舍五入后过账、自动分录号、批量过账（部分成功/部分拒绝）；
- 试算平衡、科目余额、期间过滤、跨期累计；
- 利润表（单期/区间/倒置区间/非法期间）；
- 资产负债表恒等式、`3999 本期未结转损益`；
- AR/AP 按客户/供应商汇总与勾稽；
- 关账成功、未平衡待过账拒绝、未过账合法分录拒绝、已关账期间拒绝入账、
  重复关账、倒序关账；
- 空账套、非法辅助类型、非法期间、未知科目余额、批量错误 `entry_index`。

测试断言使用 PHP 原生断言函数（`gl_check`），不依赖 PHPUnit，也不访问数据库。

## 7. 相关文档

- 支付/退款/结算资金级对账：`material/platform/docs/PAYMENT-SYSTEM.md`
- 旧版内存记账规则（`LedgerService`，仅借贷平衡）：`material/platform/docs/FINANCE.md`
- 财务汇总只读口径：`material/platform/docs/FINANCE-BATCH-1.md`
- 数据库删除人工确认：`material/platform/docs/DATABASE-DELETE-POLICY.md`

## 8. 不可替代正式财务系统（结论）

`GeneralLedger` 是业务系统内的**账务规则内核与报表原型**，可以保证：

1. 每张分录借贷平衡；
2. 试算平衡表借贷合计相等；
3. 资产 = 负债 + 权益（含未结转损益）；
4. AR/AP 辅助账与控制科目可勾稽；
5. 关账前拒绝未平衡、未过账和辅助账不一致的数据。

但它不能保证法定合规、审计可追溯、税务正确和数据持久化。生产环境的正式账套、
发票与税务申报、审计底稿、资金对账、权限与审批流，必须由具备资质的正式财务
系统/代账系统承担，并与本类输出做定期人工复核。任何对外报表、纳税申报或审计
用途，都不得直接以本类输出为唯一依据。
