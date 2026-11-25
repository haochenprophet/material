# 支付 / 退款 / 结算对账系统

> 领域服务：`PaymentReconciliation`（`material/platform/app/Data/PaymentReconciliation.php`）
> 测试：`material/platform/tests/payment-reconciliation.php`（42 条断言全部 PASS）
> 定位：只读、纯内存、可单测的**资金对账**领域逻辑，不接真实支付网关、不访问数据库。

## 1. 目标与边界

对账服务负责把三组资金事实放在一起核对：

1. **订单应付**：`sales_order.total`，即买家应该支付的金额；
2. **成功支付 / 成功退款**：`payment`、`refund` 中真正成功的资金流水；
3. **结算净额**：`settlement` / `settlement_line` 中卖家应结金额。

输出结构化差异（findings）和汇总（summary），供页面、工单、告警、`reconciliation` 表使用。

明确**不做**：

- 不调用微信/支付宝/银联等网关，不验签、不发起支付或退款；
- 不读写 MySQL/PDO，不执行任何 SQL、DDL、`DELETE`/`TRUNCATE`/`DROP`；
- 不计算佣金率、税率、分账比例，金额一律以输入为准；
- 不落库、不发消息、不生成放款指令；
- 不做多币种换算，默认同一币种（CNY）。

生产接入方式：调用方用只读查询或仓储把表数据转成数组，调用 `reconcile()`，再将 findings 落 `reconciliation` 表或工单/告警系统。

## 2. 商业语义

| 概念 | 口径 | 说明 |
|---|---|---|
| 订单应付 | `order.total` | 含税、运费、折扣后的最终应付；对账的基准 |
| 成功支付 | `payment.status ∈ {succeeded, refunded, partial_refunded}` 的金额合计 | 已退款订单仍保留原支付金额，因此继续计入 |
| 成功退款 | `refund.status = succeeded` 的金额合计 | `created` / `processing` / `failed` 不参与 |
| 结算毛额 | `settlement.gross_amount` | 订单/结算行对应的收入基数 |
| 结算净额 | `net_amount = gross_amount - commission - service_fee - refund_amount` | 同时用“订单应付 - 费用 - 实际退款”做跨域校验 |
| 应已收款订单 | `status ∈ {paid, allocating, shipped, received, completed, after_sales}` 或 `paid_amount > 容差` | `pending_payment` / `cancelled` 不要求已有支付 |

判定规则：

- 金额比较默认容差 `0.01`，即 `|差异| <= 0.01` 视为一致；比较时额外吸收 `1e-9` 浮点误差；
- 容差可注入构造函数，例如 `new PaymentReconciliation(0.001)`；
- 输出金额统一取绝对值并四舍五入到 4 位小数；
- `summary.ok = summary.critical === 0 && summary.warning === 0`。

严重级别语义：

- `critical`：可能导致资金损失或数据完整性错误，必须处理（订单缺失、支付缺失、重复支付、超付、超退、退款归属错误、结算净额错误）；
- `warning`：需要人工复核但未必形成资金损失（少付、冗余字段漂移、结算毛额/退款列与订单口径不一致）。

## 3. 输入

`reconcile(array $input)` 接受四个可选数组，均按“完整快照”传入；缺少某一组就按空集处理。

### 3.1 `orders`

| 字段 | 必填 | 别名 | 说明 |
|---|---|---|---|
| `order_id` | 是 | `order_no` / `id` | 订单号；支付/退款/结算按此关联 |
| `total` | 是 | `payable_amount` | 订单应付 |
| `paid_amount` | 否 | — | 订单冗余已付金额；提供时与成功支付合计比对 |
| `refund_amount` | 否 | — | 订单冗余已退金额；提供时与成功退款合计比对 |
| `status` | 否 | — | 订单状态；缺省按“不要求已收款”处理 |

### 3.2 `payments`

| 字段 | 必填 | 别名 | 说明 |
|---|---|---|---|
| `payment_id` | 建议 | `payment_no` / `id` | 支付单号；用于重复支付检测和退款归属 |
| `order_id` | 是 | `order_no` | 关联订单 |
| `amount` | 是 | — | 支付金额 |
| `status` | 否 | — | 缺省 `succeeded`；仅上述三种成功状态参与对账 |
| `external_id` | 否 | `transaction_id` | 支付机构流水号；重复即疑似重复支付 |
| `idempotency_key` | 否 | — | 幂等键；重复即疑似重复支付 |

### 3.3 `refunds`

| 字段 | 必填 | 别名 | 说明 |
|---|---|---|---|
| `refund_id` | 建议 | `refund_no` / `id` | 退款单号 |
| `order_id` | 是 | `order_no` | 关联订单 |
| `payment_id` | 建议 | `payment_no` | 原支付单；用于单笔超退和归属校验 |
| `amount` | 是 | — | 退款金额 |
| `status` | 否 | — | 缺省 `succeeded`；仅 `succeeded` 参与对账 |

### 3.4 `settlements`

| 字段 | 必填 | 别名 | 说明 |
|---|---|---|---|
| `settlement_id` | 建议 | `settlement_no` / `id` | 结算单/结算行标识 |
| `order_id` | 是 | `order_no` | 结算行对应订单 |
| `gross_amount` | 是 | `gross` | 结算毛额 |
| `commission` | 否 | — | 平台佣金 |
| `service_fee` | 否 | — | 服务费 |
| `refund_amount` | 否 | — | 结算口径的退款扣减 |
| `net_amount` | 是 | `net` | 结算净额 |
| `status` | 否 | — | `cancelled` 跳过；其余参与校验 |

金额字段接受 `int`、`float` 或数字字符串。`order_id` / `order_no` / `id` 会建立别名映射，因此支付引用 `order_no`、订单列表提供 `order_id` 也能正确关联。

输入示例：

```php
$input = [
    'orders' => [[
        'order_id' => 'SO-1001',
        'total' => 200.00,
        'paid_amount' => 200.00,
        'refund_amount' => 20.00,
        'status' => 'completed',
    ]],
    'payments' => [[
        'payment_id' => 'PAY-1',
        'order_id' => 'SO-1001',
        'amount' => 200.00,
        'status' => 'succeeded',
        'external_id' => 'TXN-1',
        'idempotency_key' => 'IDEM-1',
    ]],
    'refunds' => [[
        'refund_id' => 'REF-1',
        'payment_id' => 'PAY-1',
        'order_id' => 'SO-1001',
        'amount' => 20.00,
        'status' => 'succeeded',
    ]],
    'settlements' => [[
        'settlement_id' => 'ST-1',
        'order_id' => 'SO-1001',
        'gross_amount' => 200.00,
        'commission' => 20.00,
        'service_fee' => 6.00,
        'refund_amount' => 20.00,
        'net_amount' => 154.00,
        'status' => 'reconciled',
    ]],
];

$result = (new PaymentReconciliation())->reconcile($input);
// ['findings' => [], 'summary' => ['critical' => 0, 'warning' => 0, 'ok' => true]]
```

## 4. 输出

```php
[
    'findings' => [
        [
            'code' => 'OVERPAYMENT',
            'severity' => 'critical',
            'order_id' => 'SO-1001',
            'amount' => 20.0,
            'message' => '成功支付合计 120.0000 超过订单应付 100.0000，超付 20.0000',
        ],
    ],
    'summary' => ['critical' => 1, 'warning' => 0, 'ok' => false],
]
```

| 字段 | 类型 | 说明 |
|---|---|---|
| `code` | `string` | 差异码，见第 5 节 |
| `severity` | `string` | `critical` 或 `warning` |
| `order_id` | `?string` | 关涉订单；整条记录缺 `order_id` 时为 `null` |
| `amount` | `float` | 差异金额（绝对值，4 位小数）；不同差异码口径见下表 |
| `message` | `string` | 中文说明，含期望/实际/差异 |

排序：`critical` 在前，同级别按 `code`、`order_id` 升序。`summary` 统计的是 **findings 条数**，不是金额合计。

## 5. 差异码

| 差异码 | 级别 | 触发条件 | `amount` 口径 | 建议处置 |
|---|---|---|---|---|
| `ORDER_MISSING` | critical | 支付/退款/结算引用了订单列表中不存在的订单，或记录缺 `order_id` | 关联记录金额合计（结算取 `net_amount`） | 检查订单同步、外键和输入快照完整性 |
| `PAYMENT_MISSING` | critical | ① 应已收款订单没有任何成功支付；② 退款引用的支付单不存在或未成功 | ① 应付 - 已付；② 退款合计 | 核对网关回调、支付单落库和状态机 |
| `DUPLICATE_PAYMENT` | critical | 相同 `payment_id` / `external_id` / `idempotency_key` 被多笔成功支付复用 | 同订单：首笔之外的重复金额；跨订单：该订单涉及金额 | 核实是否重复扣款，必要时原路退回 |
| `OVERPAYMENT` | critical | 成功支付合计 > 应付 + 容差 | 超付部分 | 退款或调账，检查重复支付/金额回写 |
| `UNDERPAYMENT` | warning | 应已收款订单 0 < 成功支付合计 < 应付 - 容差 | 少付部分 | 确认是否部分付款、分期或线下补款 |
| `REFUND_OVERPAY` | critical | ① 订单成功退款合计 > 成功支付合计；② 单笔支付被退款超过其支付金额（订单整体未超退时检查） | 超额退款部分 | 阻断/追回超额退款，核对退款审批 |
| `REFUND_PAYMENT_MISMATCH` | critical | 退款的 `order_id` 与所引用支付单的 `order_id` 不一致 | 该支付单下退款合计 | 修正退款归属，核对退款单来源 |
| `ORDER_PAID_MISMATCH` | warning | 订单冗余 `paid_amount` 与成功支付合计不一致 | 绝对差异 | 回填/刷新订单冗余字段 |
| `ORDER_REFUND_MISMATCH` | warning | 订单冗余 `refund_amount` 与成功退款合计不一致 | 绝对差异 | 回填/刷新订单冗余字段 |
| `SETTLEMENT_NET_MISMATCH` | critical | 结算净额既不等于 `gross - commission - service_fee - refund_amount`，也不等于 `order.total - commission - service_fee - 实际退款` | 两种口径中较大的绝对差异 | 冻结结算/放款，重新出具结算单 |
| `SETTLEMENT_GROSS_MISMATCH` | warning | 结算 `gross_amount` 与订单应付不一致 | 绝对差异 | 确认结算口径、周期归属和部分结算 |
| `SETTLEMENT_REFUND_MISMATCH` | warning | 结算 `refund_amount` 与成功退款合计不一致 | 绝对差异 | 确认退款归属期间，避免重复扣减 |

> 同一订单可能同时命中多个差异码（例如超退常伴随退款列不一致），这是刻意的多角度校验；工单系统可按 `code` 去重或聚合。

## 6. 匹配流程

1. **归一化**：过滤非成功支付/退款和已取消结算，统一 ID/金额/状态，建立订单别名映射；
2. **订单缺失**：先检查支付、退款、结算引用的订单是否存在，按订单聚合一条 `ORDER_MISSING`；
3. **重复支付**：按 `payment_id`、`external_id`、`idempotency_key` 分组检测；同组同订单报“重复金额”，跨订单按订单分别报；
4. **按订单核对**：
   - 成功支付合计 vs 应付：超付 → `OVERPAYMENT`；应已收款但为 0 → `PAYMENT_MISSING`；部分支付 → `UNDERPAYMENT`；
   - 订单冗余 `paid_amount` / `refund_amount` vs 流水；
   - 退款合计 vs 支付合计：超退 → `REFUND_OVERPAY`；订单整体未超退时再按单笔支付检查超退；
   - 退款的支付单缺失或归属订单不一致；
5. **结算核对**：净额公式 + 订单应付口径、结算毛额、结算退款列；
6. **汇总**：按严重级别排序并生成 `summary`。

## 7. 与数据库表的映射

| 输入 | 来源表/字段 | 说明 |
|---|---|---|
| `orders.order_id` | `sales_order.order_no`（或 `id`） | 订单唯一标识 |
| `orders.total` | `sales_order.total` | 应付总额（含税/运费/折扣后） |
| `orders.paid_amount` | `sales_order.paid_amount` | 冗余已付，用于漂移检测 |
| `orders.refund_amount` | `sales_order.refund_amount` | 冗余已退，用于漂移检测 |
| `orders.status` | `sales_order.status` | 决定是否要求已收款 |
| `payments.payment_id` | `payment.payment_no`（或 `id`） | 支付单号 |
| `payments.order_id` | `payment.order_id` | 关联订单 |
| `payments.amount` | `payment.amount` | 支付金额 |
| `payments.status` | `payment.status` | `succeeded` / `refunded` / `partial_refunded` 计入 |
| `payments.external_id` | `payment.external_id` | 支付机构流水号 |
| `payments.idempotency_key` | `payment.idempotency_key` | 幂等键 |
| `refunds.refund_id` | `refund.refund_no`（或 `id`） | 退款单号 |
| `refunds.payment_id` | `refund.payment_id` | 原支付单 |
| `refunds.order_id` | `refund.order_id` | 关联订单 |
| `refunds.amount` | `refund.amount` | 退款金额 |
| `refunds.status` | `refund.status` | 仅 `succeeded` 计入 |
| `settlements.settlement_id` | `settlement.settlement_no` / `settlement_line.id` | 结算单/行标识 |
| `settlements.order_id` | `settlement_line.order_id` | 结算行关联订单 |
| `settlements.gross_amount` | `settlement_line.gross_amount`（或表头汇总） | 结算毛额 |
| `settlements.commission` | `settlement_line.commission` | 佣金 |
| `settlements.service_fee` | `settlement_line.service_fee` | 服务费 |
| `settlements.refund_amount` | `settlement_line.refund_amount` | 结算退款扣减 |
| `settlements.net_amount` | `settlement_line.net_amount` | 结算净额 |

注意事项：

- `settlement` 表头是“卖家 + 结算周期”，不直接带 `order_id`；订单级对账必须从 `settlement_line` 取数。**当前实现按“一条结算记录对应一个订单”处理**；若一个结算单包含多个订单行，调用方应先按订单聚合，或逐行传入（每一行视为一条 settlement）。
- 服务不写库。若需要留痕，由调用方将 findings 写入 `reconciliation`（`type='payment'`）或工单表；写库属于调用方事务，必须遵守 `docs/DATABASE-DELETE-POLICY.md`，本服务不会删除任何数据。
- 只读 SQL 示例（仅供调用方取数，服务不执行）：

```sql
SELECT o.order_no AS order_id, o.total, o.paid_amount, o.refund_amount, o.status
FROM sales_order o
WHERE o.status IN ('paid','allocating','shipped','received','completed','after_sales');

SELECT p.payment_no AS payment_id, p.order_id, p.amount, p.status,
       p.external_id, p.idempotency_key
FROM payment p
WHERE p.status IN ('succeeded','refunded','partial_refunded');
```

## 8. 测试与使用

```php
require 'material/platform/app/bootstrap.php';

$recon = new PaymentReconciliation();          // 容差 0.01
$result = $recon->reconcile($input);

if (!$result['summary']['ok']) {
    foreach ($result['findings'] as $finding) {
        // $finding['code'] / severity / order_id / amount / message
    }
}
```

运行测试：

```bash
php material/platform/tests/payment-reconciliation.php
```

预期输出结尾：

```text
结果：PASS 42 / FAIL 0
```

覆盖范围：

- 干净数据、空输入、默认容差、负容差拒绝；
- 0.005 浮点误差被吸收、差异恰为 0.01 视为匹配、收紧容差后识别超付；
- 超付、少付、支付缺失、待支付订单部分付款不误报、失败支付不计数；
- 重复外部流水号、重复支付单号、订单缺失；
- 退款超额（订单级、单笔支付级）、退款引用支付缺失、退款与支付归属不一致；
- 订单冗余 `paid_amount` / `refund_amount` 漂移；
- 结算净额公式错误、毛额不一致、退款列不一致、毛额/退款列互相抵消时净额不误报；
- 失败支付/退款与已取消结算不参与对账；
- findings 结构、排序、`list` 形态与 summary 计数一致性。

## 9. 生产边界与后续项

1. **不接真实网关**：本服务只消费已落库的成功支付/退款；回调验签、幂等、重放窗口见 `PAYMENT-CALLBACK.md`；
2. **沙箱演练**：页面与内存版分账/退款见 `PAYMENT-SANDBOX.md`，沙箱数据不能直接作为生产对账依据；
3. **记账**：复式记账与账户余额见 `FINANCE.md`；本服务不生成会计分录；
4. **重复支付启发式**：只有相同 `payment_id`、`external_id`、`idempotency_key` 才判重复；合法的分期/多次支付使用不同标识，不会被误判，但合计超过应付会触发 `OVERPAYMENT`；
5. **结算口径**：默认 settlement 一条记录对应一个订单；多订单结算单需先聚合，否则可能重复报 `SETTLEMENT_GROSS_MISMATCH`；
6. **容差**：默认 0.01 可吞掉 1 分钱以内的差异，这是有意的操作容差；若财务要求分毫必究，可注入更小容差并承担浮点噪声；
7. **币种/汇率/税**：未实现多币种和汇率折算，`total` 与流水必须同币种；
8. **不落库、不发通知**：findings 的持久化、工单、告警、审计和权限由调用方负责；
9. **不做删除**：无论数据差异多大，本服务都不会执行任何数据库删除；数据修复需走人工确认流程（见 `DATABASE-DELETE-POLICY.md`）。

## 10. 相关代码与文档

- 领域类：`../app/Data/PaymentReconciliation.php`
- 测试：`../tests/payment-reconciliation.php`
- 支付回调：`PAYMENT-CALLBACK.md`
- 沙箱支付：`PAYMENT-SANDBOX.md`
- 支付/复式记账：`FINANCE.md`
- 跨域一致性检查：`DATA-CONSISTENCY.md`
- 数据库删除政策：`DATABASE-DELETE-POLICY.md`
