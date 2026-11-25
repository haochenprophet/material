# 履约 / 售后 / RMA 系统（After-Sales Service）

> 领域类：`app/Data/AfterSalesService.php`
> 测试：`tests/after-sales-service.php`（命令 `php material/platform/tests/after-sales-service.php`）
> 本文档：`docs/AFTER-SALES-SYSTEM.md`
> 版本：v1.0 · 2026-11-25（纯领域层，无 Composer、无数据库、无框架依赖）

## 1. 范围与边界

本模块负责**售后申请资格校验、RMA 状态机、退款金额测算、换货/补发库存影响建议、SLA 与超时判定**，
全部在内存中完成，输入输出均为 PHP 数组。

明确**不做**：

| 项 | 约定 |
| --- | --- |
| 数据库 | **不访问**；不执行 SELECT / INSERT / UPDATE / DELETE / DDL；不持有 PDO / 连接 |
| 共享文件 | 未改 Router / verify / release / backlog，未改 `StateMachine`、订单、支付、结算、库存代码 |
| 订单 | 只读订单快照（`sales_order` + `sales_order_line`），不修改订单状态与金额 |
| 退款 | 只输出退款金额与建议，不调用支付网关、不创建退款单、不写 `refund` 表 |
| 结算 | 只输出应冲减金额，不修改 `settlement` / `settlement_line` |
| 库存 | 只输出入库 / 出库 / 隔离 / 报废建议（`executed=false`），不更新 `sc_inventory_lot`、不写 `sc_inventory_txn` |
| 删除 | 本类不含任何删除逻辑；数据清理必须遵循 `docs/DATABASE-DELETE-POLICY.md`（人工确认 + 备份 + 回滚） |
| 本批交付 | 仅新增 3 个文件：领域类、测试、本文档；未建表、未改数据库结构 |

## 2. 快速开始

```php
$service = new AfterSalesService(['now' => '2026-11-25 12:00:00']); // 注入固定时钟便于测试/回放

$result = $service->submit([
    'order' => [
        'order_id'    => 'SO-1001',
        'status'      => 'completed',
        'buyer_id'    => 'BUY-01',
        'seller_id'   => 'SELL-01',
        'delivered_at'=> '2026-11-20 10:00:00',
        'paid_amount' => 562.00,
        'shipping'    => 12.00,
        'warehouse_id'=> 'WH-SH-01',
        'items' => [
            ['sku' => 'MAT-A', 'name' => '物料A', 'quantity' => 3, 'unit_price' => 100.00],
        ],
    ],
    'type'        => 'return',                 // return / exchange / repair / refund
    'items'       => [['sku' => 'MAT-A', 'quantity' => 2]],
    'reason_code' => 'no_longer_needed',
    'note'        => '买错型号',
]);

if ($result['accepted']) {
    $rmaNo = $result['rma_no'];               // RMA-20261125-0001
    $service->approve($rmaNo);
    $service->receive($rmaNo);                // 默认按申请数量全量收货
    $service->inspect($rmaNo, ['result' => 'failed', 'disposition' => 'quarantine', 'fault' => 'merchant']);
    $service->resolve($rmaNo, ['resolution' => 'refund']);
    $service->close($rmaNo);

    $report = $service->report($rmaNo);       // rma + quote + inventory_advice + sla
    $sla    = $service->sla($rmaNo);
    $advice = $service->inventoryAdvice($rmaNo, $inventorySnapshot);
} else {
    // 拒绝原因结构化输出，可直接回显给前端
    foreach ($result['rejections'] as $rejection) {
        echo $rejection['code'] . ': ' . $rejection['message'] . PHP_EOL;
    }
}
```

## 3. 输入契约

### 3.1 订单快照 `order`

订单快照由调用方从 `sales_order` + `sales_order_line`（必要时关联 `shipment.delivered_at`）拼装，
本类只读，不反查数据库。

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `order_id` / `order_no` | string | 是 | 对应 `sales_order.order_no`，售后单外部引用 |
| `status` | string | 是（缺失会判为不合格） | 订单当前状态，按类型白名单判定 |
| `items` | list | 是 | 订单明细，每行 `sku/material_part`、`quantity`、`unit_price/price`；sku 不允许重复 |
| `delivered_at` | datetime | 否 | 实际签收时间，**优先作为时间窗与折旧基准**；`sales_order` 无该列，建议取 `shipment.delivered_at` |
| `completed_at` | datetime | 否 | 订单完成时间，`delivered_at` 缺失时作为回退基准 |
| `paid_at` | datetime | 否 | 支付时间，仅退款场景的常见回退基准 |
| `created_at` | datetime | 否 | 下单时间，最后回退 |
| `paid_amount` | number ≥ 0 | 否 | 实付金额；提供后退款金额不超过实付 |
| `shipping` | number ≥ 0 | 否 | 实付运费；开启 `deduct_shipping` 且买家责任时可扣减 |
| `currency` | string | 否 | 默认 `CNY`，必须是 3 位字母 |
| `buyer_id` / `seller_id` | string | 否 | 只透传 |
| `warehouse_id` | string | 否 | 默认收货仓，缺省 `DEFAULT` |

结构非法（缺 `order_id`、`items` 为空、sku 重复、数量非正整数、单价缺失/为负）抛 `InvalidArgumentException`；
**语义不合格**（状态不允许、超时间窗、数量超限）返回 `accepted=false` + 结构化 `rejections`。

### 3.2 售后申请 `submit(array $data)`

| 字段 | 必填 | 说明 |
| --- | --- | --- |
| `order` | 是 | 3.1 的订单快照 |
| `type` | 是 | `return` 退货 / `exchange` 换货（含补发） / `repair` 维修 / `refund` 仅退款 |
| `items` | 是 | `[{sku, quantity}]`；重复 sku 会自动合并数量 |
| `reason_code` | 否 | 原因码，默认 `other`；见 4.4 |
| `rma_no` | 否 | 外部指定售后单号；缺省自动生成 `RMA-YYYYMMDD-NNNN`，重复抛 `DomainException` |
| `reship` | 否 | `true` 时为补发模式，仅 `exchange` 允许；不要求买家寄回 |
| `requested_at` | 否 | 申请时间，默认注入时钟；不能晚于当前时间 5 分钟以上 |
| `actor` / `note` | 否 | 操作人与备注，写入历史 |

### 3.3 构造参数

```php
new AfterSalesService([
    'now'                      => '2026-11-25 12:00:00', // string|DateTimeInterface，缺省取当前时间
    'restocking_fee_rate'      => 0.10,  // 重新上架费率，0–1，默认 10%
    'depreciation_rate_per_day'=> 0.005, // 日均折旧率，0–1，默认 0.5%/天
    'depreciation_max_rate'    => 0.30,  // 折旧封顶率，0–1，默认 30%
    'deduct_shipping'          => false, // 买家责任时是否扣运费
    'risk_ratio'               => 0.2,   // SLA 风险窗比例，0.01–0.9
    'windows'                  => ['return' => 7, 'exchange' => 15, 'repair' => 30, 'refund' => 7],
    'order_statuses'           => ['return' => ['received', 'completed', 'after_sales']],
    'sla_hours'                => ['requested' => 24, 'approved' => 168],
    'buyer_fault_reasons'      => ['no_longer_needed', 'size_mismatch'],
]);
```

非法配置（费率越界、未知类型/状态、时间窗 ≤ 0、风险比例越界）在构造时直接抛 `InvalidArgumentException`。

### 3.4 流转参数 `transition/approve/reject/receive/inspect/resolve/close`

| 字段 | 适用状态 | 说明 |
| --- | --- | --- |
| `at` | 全部 | 流转时间，默认注入时钟；不能早于当前状态进入时间，不能晚于当前时间 5 分钟以上 |
| `actor` / `note` | 全部 | 操作人 / 备注，写入历史 |
| `reason_code` | `rejected`；`inspected → closed` | 拒绝原因必填；质检后直接关闭也必填 |
| `received_items` | `received` | `[{sku, quantity}]`；缺省视为全量收货，数量不得超过申请量 |
| `result` | `inspected` | `passed` / `failed` / `partial`，默认 `passed` |
| `disposition` | `inspected` | `restock` / `quarantine` / `scrap` / `repair`；缺省：维修→`repair`，通过→`restock`，否则→`quarantine` |
| `fault` | `inspected` | `merchant` / `buyer` / `unknown`，覆盖金额计算中的责任判断 |
| `inspector` / `operator` | `inspected` / `received` | 质检员 / 收货员 |
| `resolution` | `resolved` | 见 5.3 |

### 3.5 库存快照 `inventoryAdvice($rmaNo, array $inventory, array $options)`

两种写法：

```php
// A. 明细行（推荐，含仓库）
[['sku' => 'MAT-A', 'warehouse_id' => 'WH-SH-01', 'quantity' => 5], ...]
// B. 简写（sku => 数量，仓库按 DEFAULT 处理）
['MAT-A' => 5]
```

`$options` 支持 `warehouse_id`（覆盖目标仓）与 `disposition`（覆盖质检处置，便于"假设分析"）。

## 4. 资格校验

`submit()` 内部调用 `evaluateNormalized()`；也可以直接调用纯函数 `evaluate($order, $request, $at = null)`
只校验、不创建售后单。返回值包含 `eligible`、`checks`、`rejections`、`window`、`items`。

### 4.1 订单状态白名单（可配置）

| 类型 | 默认可申请状态 |
| --- | --- |
| `return` 退货 | `received` / `completed` / `after_sales` |
| `exchange` 换货 | `received` / `completed` / `after_sales` |
| `repair` 维修 | `received` / `completed` / `after_sales` |
| `refund` 仅退款 | `paid` / `allocating` / `shipped` / `received` / `completed` / `after_sales` |

`pending_payment` / `cancelled` / `refunded` 默认全部不可申请；退货、换货、维修必须在收货后发起。

### 4.2 时间窗

- 起算基准优先级：`delivered_at` → `completed_at` → `paid_at` → `created_at`；
- 截止时间 = 基准 + 类型窗口天数；`remaining_seconds < 0` 视为过期（正好到期不拒绝）；
- 默认窗口：退货 7 天、换货 15 天、维修 30 天、仅退款 7 天；
- 所有时间统一 `Asia/Shanghai`，输出 ISO 8601（如 `2026-11-27T10:00:00+08:00`）；
- 无法取得任何时间基准时拒绝（`WINDOW_BASIS_MISSING`），不做默认放行。

### 4.3 数量与额度

- 申请数量必须是正整数；
- 单 sku 申请量 ≤ 订单购买量（`QUANTITY_EXCEEDS_PURCHASED`）；
- 单 sku 申请量 ≤ 购买量 − 已占用额度（`QUANTITY_EXCEEDS_REMAINING`）；
- **已占用额度**：同 `order_id` + sku 下，状态不是 `rejected`、也不是"未审批即关闭"的历史售后单数量之和；
  被拒绝或未审批关闭会释放额度，已审批关闭仍占用（商品已退/已换，不能再次申请）；
- 重复 sku 行先合并再校验，任一行不合法都会出现在 `rejections` 中；
- 空明细拒绝（`ITEMS_REQUIRED`），非订单物料拒绝（`ITEM_NOT_IN_ORDER`）。

### 4.4 原因码与责任归属

| 原因码 | 标签 | 默认责任 |
| --- | --- | --- |
| `defective` | 质量问题 | 商家 |
| `damaged` | 运输破损 | 商家 |
| `wrong_item` | 错发/漏发 | 商家 |
| `not_as_described` | 与描述不符 | 商家 |
| `missing_parts` | 缺件 | 商家 |
| `no_longer_needed` | 不想要了 | **买家**（折旧 + 上架费） |
| `size_mismatch` | 规格不符 | **买家**（折旧 + 上架费） |
| `other` | 其他 | 待人工判定（不默认收费） |

可通过 `buyer_fault_reasons` 覆盖买家责任集合；质检 `fault=merchant|buyer` 可在解决时覆盖。

### 4.5 结构化拒绝原因码

| 检查 | 代码 | 含义 |
| --- | --- | --- |
| `order_status` | `ORDER_STATUS_NOT_ELIGIBLE` | 订单状态不允许该类型售后 |
| `return_window` | `WINDOW_BASIS_MISSING` | 缺少时间基准 |
| `return_window` | `RETURN_WINDOW_EXPIRED` | 超出时间窗 |
| `items` | `ITEMS_REQUIRED` | 明细为空 |
| `items` | `ITEM_SKU_REQUIRED` | 明细缺少 sku |
| `items` | `ITEM_QUANTITY_INVALID` | 数量非正整数 |
| `items` | `ITEM_NOT_IN_ORDER` | 物料不在订单内 |
| `items` | `QUANTITY_EXCEEDS_PURCHASED` | 超过购买量 |
| `items` | `QUANTITY_EXCEEDS_REMAINING` | 超过剩余可售后数量 |

拒绝结果不会创建售后单、不占用额度，返回：

```text
{
  accepted: false, rma: null, quote: null,
  rejections: [{ code, check, sku?, message, detail }],
  checks: [{ check, ok, code, message, detail }],
  evaluation: {...}, evaluated_at
}
```

## 5. RMA 状态机

### 5.1 图与跳转表

```text
requested ──▶ approved ──▶ received ──▶ inspected ──▶ resolved ──▶ closed（终态）
    │                                       │
    └──▶ rejected ──▶ closed                └──▶ closed（质检后直接关闭，需 reason_code）
```

| 当前状态 | 允许的下一状态 |
| --- | --- |
| `requested` | `approved`、`rejected` |
| `approved` | `received` |
| `rejected` | `closed` |
| `received` | `inspected` |
| `inspected` | `resolved`、`closed` |
| `resolved` | `closed` |
| `closed` | 无（终态） |

规则：

1. 所有状态只能通过 `transition()` / 语义化方法变更，**禁止直接改 `status`**；
2. 跳级（`requested → received`）、回退、终态后再流转一律抛 `DomainException`；
3. `requested → rejected` 必须提供 `reason_code`，否则抛 `InvalidArgumentException`；
4. `approved → received` 默认全量收货，也可传部分 `received_items`（数量不超过申请量）；
5. `inspected → closed` 表示质检后不支持售后（如非质量问题），必须给出关闭原因；
6. 流转时间必须单调递增，且不能晚于注入时钟 5 分钟以上。

### 5.2 各状态语义

| 状态 | 语义 | 关键落库字段（建议） |
| --- | --- | --- |
| `requested` | 买家已提交，等待审核 | `requested_at`、申请明细 |
| `approved` | 商家/平台同意，等待逆向收货 | `approved_at`、审批人 |
| `rejected` | 审核拒绝，等待关闭 | `rejected_at`、`rejection_reason` |
| `received` | 逆向商品已签收 | `received_at`、收货明细 |
| `inspected` | 质检完成，得到处置与责任 | `inspected_at`、`inspection_result`、`disposition`、`fault` |
| `resolved` | 已确定解决方式（退款/换货/维修） | `resolved_at`、`resolution`、退款测算快照 |
| `closed` | 流程终止（终态） | `closed_at`、关闭原因、SLA 考核结果 |

### 5.3 解决方式

| 类型 | 允许 `resolution` |
| --- | --- |
| `return` 退货 | `refund` |
| `refund` 仅退款 | `refund` |
| `exchange` 换货 | `replacement` |
| `repair` 维修 | `repaired`、`refund`（无法维修时转退款） |

`resolution=refund` 时自动计算并内嵌退款测算（`rma.refund`、`rma.refund_amount`）。

## 6. 退款金额 / 折旧 / 重新上架费

### 6.1 公式（内部按"分"取整，输出两位小数）

```text
gross          = Σ(unit_price × quantity)
depreciation   = gross × min(depreciation_max_rate, depreciation_rate_per_day × 持有天数)
                 仅“需寄回 + 买家责任”时计提；持有天数 = requested_at − delivered_at
restocking     = gross × restocking_fee_rate
                 仅“需寄回 + 买家责任”时计提
shipping       = 运费扣减（deduct_shipping=true 且买家责任时，取订单 shipping_paid）
net            = max(0, gross − depreciation − restocking − shipping)
refund         = net（仅 return / refund 类型产生现金退款；exchange / repair 为 0）
refund         = min(refund, paid_amount)   // 提供 paid_amount 时
```

- 质量问题 / 运输破损 / 错发 / 描述不符 / 缺件：默认全额退款，不收折旧与上架费；
- “不想要了 / 规格不符”：默认买家责任，按持有天数折旧并收上架费；
- 仅退款（不寄回）：不计折旧、不计上架费，但可扣运费；
- 换货 / 维修：`refund_amount=0`，但 `gross_amount`、费用明细仍输出，便于补偿场景复用；
- 金额下限 0，四舍五入到分；退款不超过实付。

### 6.2 默认参数与示例

| 参数 | 默认值 |
| --- | --- |
| `restocking_fee_rate` | 0.10 |
| `depreciation_rate_per_day` | 0.005 |
| `depreciation_max_rate` | 0.30 |
| `deduct_shipping` | false |

| 场景 | gross | 折旧 | 上架费 | refund |
| --- | --- | --- | --- | --- |
| 质量问题（100 元 / 1 件） | 100.00 | 0.00 | 0.00 | 100.00 |
| 买家责任，持有 15 天 | 100.00 | 7.50 | 10.00 | 82.50 |
| 买家责任，持有 147 天（封顶 30%） | 100.00 | 30.00 | 10.00 | 60.00 |
| 3 × 19.99，持有 10 天 | 59.97 | 3.00 | 6.00 | 50.97 |
| 实付 80，应退 100 | 100.00 | 0.00 | 0.00 | 80.00（封顶） |
| 仅退款，买家责任 | 100.00 | 0.00 | 0.00 | 100.00 |

`quote()` 为纯函数；`refundQuote($rmaNo)` 基于已存在售后单，并自动采用质检责任覆盖。

## 7. 换货 / 补发与库存影响

`inventoryAdvice()` 只输出**建议**：顶层 `dry_run=true`、`executed=false`，
每条 movement 也带 `suggested=true`、`executed=false`、`requires_inventory_service=true`。

### 7.1 动作来源

| 售后类型 | 逆向入库 | 正向出库 |
| --- | --- | --- |
| `return` 退货 | 按质检处置入库（上架/隔离/报废） | 无 |
| `refund` 仅退款 | 无（不寄回） | 无 |
| `exchange` 换货 | 寄回时按处置入库 | 换货出库 |
| `exchange + reship` 补发 | 无 | 补发出库 |
| `repair` 维修 | 维修入库 | 维修完成后返库（resolved 后） |

质检处置 → 库存去向：`restock → available`、`quarantine → quarantine`、
`scrap → scrap_review`、`repair → repair_queue`、未质检 → `quarantine`（待质检）。

### 7.2 库存校验与建议

提供库存快照时，按 sku 汇总可用量并检查换货/补发出库：

| 情形 | 输出 |
| --- | --- |
| 总可用量 ≥ 需求、目标仓充足 | 无缺口、无调拨 |
| 总可用量 ≥ 需求、目标仓不足 | `transfer_suggestions[]` 仓间调拨建议 |
| 总可用量 < 需求 | `shortages[]` 缺口 + `CREATE_PURCHASE_ORDER` 建议 |
| 未提供库存快照 | `INVENTORY_CHECK_REQUIRED`，执行前由库存域校验 |

建议代码：`RESTOCK_RETURN`、`QUARANTINE_RETURN`、`SCRAP_REVIEW`、`REPAIR_INTAKE`、
`INSPECTION_REQUIRED`、`CREATE_REPLACEMENT_SHIPMENT`、`CREATE_RESHIP_SHIPMENT`、
`CREATE_WAREHOUSE_TRANSFER`、`CREATE_PURCHASE_ORDER`、`REPAIR_COMPLETED_RETURN`、
`NO_INVENTORY_MOVEMENT`、`INVENTORY_CHECK_REQUIRED`、`EXECUTE_IN_INVENTORY_TRANSACTION`。

## 8. SLA 与超时

### 8.1 阶段时限（可配置）

| 状态 | 默认 SLA | 含义 |
| --- | --- | --- |
| `requested` | 24h | 受理 / 审核 |
| `approved` | 168h（7 天） | 等待逆向收货 |
| `received` | 48h | 质检 |
| `inspected` | 24h | 给出解决方案 |
| `resolved` | 72h | 关闭归档 |
| `rejected` | 24h | 关闭归档 |

进入状态时记录 `entered_at` 与 `due_at = entered_at + sla_hours`；每次流转会封存上一阶段
`exited_at / within_sla`，形成 `sla_history`。

### 8.2 判定口径

| 情形 | `sla_status` | `is_overdue` | 说明 |
| --- | --- | --- | --- |
| 未关闭，剩余时间 > 风险窗 | `on_track` | false | 正常 |
| 未关闭，剩余时间 ≤ SLA × `risk_ratio` | `at_risk` | false | 默认风险窗 20% |
| 未关闭，当前时间 > `due_at` | `breached` | true | `overdue_minutes/delay_minutes` 为超时分钟 |
| 已关闭，所有阶段均按期退出 | `met` | false | `on_time=true` |
| 已关闭，任一阶段逾期退出 | `breached` | false | `on_time=false`、`delay_minutes` 取最大阶段延迟、`breached_stages[]` 列出 |

- `overdue()` 只列**未关闭**的超时售后单；
- `slaStats()` 汇总 total / active / closed / on_track / at_risk / breached / met / overdue / by_type；
- `sla($rmaNo, $now)` 可传评估时点，用于历史回放与未来推演。

## 9. 输出结构

`submit()`：

```text
{
  accepted, rma_no, rma, quote, inventory,
  rejections[], checks[], evaluation, evaluated_at
}
```

`rma` 快照：

```text
{
  rma_no, type, type_label, mode, status, status_label,
  order_id, order_status, buyer_id, seller_id, warehouse_id,
  reason_code, reason_label, buyer_fault, requires_return, reship,
  requested_at, delivered_at, paid_at, completed_at, paid_amount, shipping_paid,
  currency, items[{sku,name,quantity,unit_price,line_amount}],
  quantity_total, gross_amount,
  decision, resolution, resolution_label, rejection, inspection, receipt, refund, quote,
  approved_at, rejected_at, received_at, inspected_at, resolved_at, closed_at,
  closed_within_sla, closed_sla_due_at, status_entered_at, created_at, updated_at,
  window, checks[], sla, sla_history[], history[], meta
}
```

`quote()` / `rma.refund`：

```text
{
  type, type_label, reason_code, reason_label, buyer_fault, requires_return, currency,
  gross_amount, depreciation_days, depreciation_rate, depreciation_amount,
  restocking_fee_rate, restocking_fee, shipping_paid, shipping_deduction,
  net_amount, refund_amount, refund_applicable, refund_capped_by_paid, paid_amount,
  computed_at, lines[], policy
}
```

`sla()`：

```text
{
  rma_no, type, type_label, status, status_label, stage, stage_label,
  evaluated_at, stage_entered_at, due_at, sla_hours,
  remaining_minutes, overdue_minutes, delay_minutes, is_overdue,
  sla_status, on_time, closed_at, closed_within_sla, risk_ratio,
  risk_window_minutes?, breached_stages[], history[]
}
```

`inventoryAdvice()`：

```text
{
  rma_no, type, type_label, status, status_label, mode, action,
  requires_return, warehouse_id, disposition, disposition_label,
  dry_run, executed, requires_inventory_service,
  movements[{kind,purpose,sku,quantity,warehouse_id,stock_target?,reason,suggested,executed}],
  shortages[], transfer_suggestions[], recommendations[], inventory_rows_used, generated_at
}
```

`report()` = `{ rma, quote, inventory_advice, sla, history, sla_history }`；
`exportState()` / `importState()` 提供纯数组快照（`version`、`rmas`、`sequences`）。

## 10. 与订单 / 退款 / 结算 / 库存的映射

### 10.1 输入 ← `sales_order` / `sales_order_line` / `shipment`

| 本类字段 | 来源 |
| --- | --- |
| `order.order_id` | `sales_order.order_no`（或 `id`，由调用方约定） |
| `order.status` | `sales_order.status` |
| `order.paid_amount` | `sales_order.paid_amount` |
| `order.shipping` | `sales_order.shipping` |
| `order.buyer_id` / `seller_id` | `sales_order.buyer_user_id` / `seller_org_id` |
| `order.items[].sku` | `sales_order_line.material_id`（或 `material_part`） |
| `order.items[].quantity` | `sales_order_line.qty` |
| `order.items[].unit_price` | `sales_order_line.unit_price` |
| `order.delivered_at` | `shipment.delivered_at`（取该订单最新已签收发货单；`sales_order` 本身无此列） |
| `order.completed_at` | `sales_order.completed_at` |
| `order.paid_at` | `sales_order.paid_at` |

> 注意：`sales_order` 只有 `completed_at`，没有 `delivered_at`；时间窗与折旧应以物流签收时间为准，
> 由调用方关联 `shipment` 后传入，缺失时才回退 `completed_at`。

### 10.2 RMA 自身持久化（建议新增，**本批未建表**）

当前数据库没有售后 / RMA 表。接入落库时建议：

| 建议表 | 关键列 | 说明 |
| --- | --- | --- |
| `after_sales_request` | `id`、`rma_no`（唯一）、`order_id`、`buyer_org_id`、`seller_org_id`、`type`、`reason_code`、`status`、`requires_return`、`reship`、`quantity_total`、`gross_amount`、`refund_amount`、`requested_at`…`closed_at`、`sla_due_at`、`sla_status`、`idempotency_key`（唯一） | 售后单主表 |
| `after_sales_item` | `request_id`、`order_line_id`、`sku`、`quantity`、`unit_price`、`line_amount`、`disposition` | 售后明细与质检处置 |
| `after_sales_event` | `request_id`、`seq`、`from_status`、`to_status`、`at`、`actor`、`note`、`reason_code`、`sla_due_at` | 审计时间线（对应 `history` / `sla_history`） |

### 10.3 与现有 `StateMachine` 的关系

`app/Domain/StateMachine.php` 中已有 `after_sales`：`created → approved → returning → received → refunded / closed`。
本类状态机更细（`requested / approved / rejected / received / inspected / resolved / closed`），映射如下：

| 本类状态 | 现有 StateMachine | 说明 |
| --- | --- | --- |
| `requested` | `created` | 同义 |
| `approved` | `approved` | 同义 |
| `rejected` | `rejected` | 现有 `rejected → closed` |
| `received` | `returning` / `received` | 逆向物流中 → 已收货 |
| `inspected` | —（需扩展） | 质检结论是售后核心节点，当前枚举缺失 |
| `resolved` | `refunded` / `closed` | 按解决方式映射 |
| `closed` | `closed` | 终态 |

> 本批**不修改**共享的 `StateMachine`。接入时二选一：
> 1. 在适配层做状态映射，由订单域继续用现有状态机；
> 2. 后续独立迁移扩展 `after_sales` 枚举（需评审 + 迁移脚本，不在本批范围）。
> 禁止绕过状态机直接 UPDATE 订单/售后状态。

### 10.4 退款 ← 本类 `rma.refund` → `refund`

| 本类字段 | `refund` 列 / 说明 |
| --- | --- |
| `rma_no` | `refund_no` 建议派生 `RF-{rma_no}`（需满足 VARCHAR(32)） |
| `order_id` | `refund.order_id` |
| — | `refund.payment_id`：由支付域按订单成功支付单确定，本类不知道 |
| `refund_amount` | `refund.amount` |
| `reason_code` + `reason_label` + `note` | `refund.reason` |
| — | `refund.status`：由支付域从 `created → processing → succeeded/failed` |
| `resolved_at` | `refund.created_at` 参考；`refunded_at` 以支付回调成功时间为准 |

关键约束：

- 本类只计算**应退金额**，不创建退款单、不调用网关；
- 只有 `resolution=refund` 且售后单进入 `resolved` 后才允许发起退款；
- 一个 RMA 对应多笔支付时，具体退款分配（原路退回/分账回退）由支付域决定；
- 没有 `payment_id` 就无法落 `refund`，接入方必须先解析成功支付单。

### 10.5 订单 ← 本类状态与金额 → `sales_order` / `sales_order_line`

| 触发 | 建议动作（调用方执行） |
| --- | --- |
| RMA `approved` | 订单状态置 `after_sales`（经 `StateMachine::assertCan('order', ..., 'after_sales')`） |
| RMA `rejected` / `closed` 且未退款 | 若订单无其他进行中售后单，恢复为 `completed` |
| 退款成功 | `sales_order.refund_amount += refund_amount`；订单终态由订单域决定 |
| 全额退货 | 对应 `sales_order_line.status=refunded`（该枚举存在）；部分退货保持原状态或按业务约定 |
| 换货 / 补发 | 订单金额不变，只产生新的履约/出库单据 |

注意：状态与金额更新必须由订单域完成，并且与售后状态变更在同一事务或通过 Outbox 最终一致。
当前 `sales_order.status` 枚举（`pending_payment / paid / allocating / shipped / received / completed /
cancelled / after_sales`）**没有 `refunded`**，只有 `StateMachine` 的 order 状态机里有；
如需"已退款"终态，必须先做枚举迁移（本批不改表），否则订单可停在 `after_sales`/`completed` 等待后续处理。

### 10.6 结算 ← 本类退款金额 → `settlement` / `settlement_line`

| 本类字段 | `settlement_line` 列 |
| --- | --- |
| `refund_amount` | `refund_amount`（累加） |
| — | `gross_amount` 不变；`net_amount = gross_amount - commission - service_fee - refund_amount` |
| `rma_no` | 建议写入结算明细备注或独立的 `settlement_refund_ref`，便于追溯 |

- 未结算（`settlement.status=pending`）时：直接冲减当期；
- 已冻结/已审批（`frozen` / `approved`）时：先解冻或走调整单，由财务域决定；
- 已打款（`paid` / `reconciled`）时：不能改历史结算，应在下一期做负向调整；
- 本类只输出金额，不直接写 `settlement`。

### 10.7 库存 ← 本类建议 → `sc_inventory_lot` / `sc_inventory_txn`

建议映射（与 `docs/WAREHOUSE-SYSTEM.md` 的库存事务口径一致）：

| movement | `sc_inventory_txn.txn_type` | `ref_type` / `ref_id` | 库存变化 |
| --- | --- | --- | --- |
| 逆向收货 | `return` | `after_sales` / `rma_no` | 目标仓 +数量；`restock` 批次 `available`，`quarantine` 批次 `quarantine` |
| 换货 / 补发出库 | `issue` | `after_sales` / `rma_no` | 从 `available` 批次 −数量 |
| 维修入库 | `return` | `after_sales` / `rma_no` | 进入 `repair_queue`（可映射为隔离批次） |
| 维修完成返库 | `issue` | `after_sales` / `rma_no` | 返修件出库 |
| 报废 | 不删行 | — | 批次 `status='scrapped'` + `scrap` 流水；**禁止 DELETE** |

- `sc_inventory_txn.idempotency_key` 建议 `RMA-{rma_no}-{purpose}-{sku}`，保证重复调用不重复入库/出库；
- 库存数量 `DECIMAL(18,4)`，本类建议数量为整数，落库前按库存域精度处理；
- 本类不选择批次、不分配仓库明细，实际批次/仓库由库存域按 FEFO/可用量决定。

## 11. 事务边界

领域类与落库严格分离。**每个域的写操作各自一个短事务**，跨域通过事务性 Outbox + Saga 推进，
禁止在同一个数据库事务里同时写订单、退款、结算、库存，更禁止在事务里调用支付网关。

### 11.1 事务 A：提交售后申请（订单域 / 售后域）

```text
BEGIN;
  -- 1) 防并发超额：锁定订单行（按 order_line_id 升序）
  SELECT id, qty FROM sales_order_line WHERE order_id = :order_id ORDER BY id FOR UPDATE;

  -- 2) 统计进行中的售后占用量，与实际落库数量比对（本类的额度规则在内存中已校验）
  SELECT COALESCE(SUM(i.quantity), 0)
    FROM after_sales_item i
    JOIN after_sales_request r ON r.id = i.request_id
   WHERE r.order_id = :order_id
     AND i.sku = :sku
     AND r.status <> 'rejected'
     AND NOT (r.status = 'closed' AND r.approved_at IS NULL);

  -- 3) 写售后单 + 明细 + 事件
  INSERT INTO after_sales_request (... status='requested', idempotency_key=:idem ...)
    ON DUPLICATE KEY UPDATE id = id;  -- 幂等键冲突视为已提交
  INSERT INTO after_sales_item (...);
  INSERT INTO after_sales_event (...);

  -- 4) 可选：订单状态改 after_sales（若业务要求申请即进入售后中）
  UPDATE sales_order SET status='after_sales' WHERE id=:order_id AND status IN (...);

  -- 5) 同事务写 Outbox（供库存/通知/看板消费）
  INSERT INTO outbox (... event_type='after_sales.requested', payload=...);
COMMIT;
```

### 11.2 事务 B：审核 / 收货 / 质检 / 解决（售后域，单事务）

```text
BEGIN;
  SELECT * FROM after_sales_request WHERE rma_no = :rma_no FOR UPDATE;
  -- 校验当前状态与目标状态（等价本类状态机），乐观锁 version = :expected_version
  INSERT INTO after_sales_event (... from_status, to_status, at, actor, note, sla_due_at ...);
  UPDATE after_sales_request
     SET status = :to, updated_at = NOW(3), version = version + 1,
         approved_at = ..., received_at = ..., inspected_at = ...,
         resolution = ..., refund_amount = ..., sla_due_at = ...
   WHERE id = :id AND version = :expected_version;
  -- 影响行数必须为 1，否则 ROLLBACK 并重试
  INSERT INTO outbox (... event_type='after_sales.approved' / 'after_sales.resolved' ...);
COMMIT;
```

- **本类不生成 SQL**，以上仅为落库口径；
- 状态机校验必须在事务内以行锁 + `version` 乐观锁完成，不能只依赖读快照；
- 事件表与主表同事务，保证审计不可篡改。

### 11.3 事务 C：退款单创建（支付 / 财务域）

```text
BEGIN;
  -- 1) 锁订单与售后单
  SELECT id, paid_amount, refund_amount FROM sales_order WHERE id = :order_id FOR UPDATE;
  SELECT id, status, refund_amount FROM after_sales_request WHERE id = :request_id FOR UPDATE;
  -- 前置：request.status = 'resolved' 且 resolution='refund'，退款金额 > 0

  -- 2) 防超退：累计成功退款 + 本次金额 <= 实付
  SELECT COALESCE(SUM(amount), 0) FROM refund WHERE order_id=:order_id AND status='succeeded';
  -- 不满足则 ROLLBACK，拒绝创建

  -- 3) 创建退款单（状态 created，等待网关）
  INSERT INTO refund (refund_no, payment_id, order_id, amount, reason, status)
  VALUES (:refund_no, :payment_id, :order_id, :amount, :reason, 'created');

  -- 4) 同事务写 Outbox，异步调用支付网关 / 对账
  INSERT INTO outbox (... event_type='refund.created', payload=...);
COMMIT;
```

- **支付网关调用在事务之外**，由消费者/回调推进 `processing → succeeded/failed`；
- `sales_order.refund_amount` 在**退款成功回调**事务中累加，而不是创建时；
- 一个退款单对应一个 `payment_id`；多支付单需拆分多笔退款。

### 11.4 事务 D：退款成功回写（支付回调，支付 + 订单同事务）

```text
BEGIN;
  UPDATE refund SET status='succeeded', refunded_at=NOW(3)
   WHERE refund_no=:refund_no AND status IN ('created','processing');
  -- 影响行数 0：重复回调，幂等返回
  UPDATE sales_order
     SET refund_amount = refund_amount + :amount
   WHERE id = :order_id;
  -- 订单状态是否置终态由订单域决定；sales_order.status 枚举当前没有 'refunded'（本批不改表）
  INSERT INTO outbox (... event_type='refund.succeeded' ...);
COMMIT;
```

### 11.5 事务 E：库存入库 / 出库（库存域）

```text
BEGIN;
  -- 1) 按 lot_id 升序锁批次，避免死锁
  SELECT id, quantity, reserved, status FROM sc_inventory_lot
   WHERE id IN (:lot_ids) ORDER BY id ASC FOR UPDATE;

  -- 2) 入库：return 流水 + 批次增加（restock 置 available；quarantine 置隔离）
  UPDATE sc_inventory_lot
     SET quantity = quantity + :qty, status = :target_status
   WHERE id = :lot_id AND status IN ('available','quarantine');

  -- 3) 出库：守卫条件防超发
  UPDATE sc_inventory_lot
     SET quantity = quantity - :qty
   WHERE id = :lot_id AND status = 'available' AND quantity - reserved >= :qty;
  -- 影响行数 != 1 → ROLLBACK，重新分配批次

  -- 4) 写流水（幂等键唯一）
  INSERT INTO sc_inventory_txn
    (lot_id, txn_type, quantity, ref_type, ref_id, idempotency_key, note)
  VALUES
    (:lot_id, :txn_type, :qty, 'after_sales', :rma_no, :idem, :note);
COMMIT;
```

- 逆向收货与换货出库**必须分别成事务**（到货时间不同），不能"收货即出库"一次提交；
- 报废只更新批次状态 + `scrap` 流水，**不执行 DELETE**；
- 库存动作由库存域执行，本类仅输出 `movements / shortages / transfer_suggestions`。

### 11.6 事务 F：结算冲减（结算域）

```text
BEGIN;
  SELECT * FROM settlement WHERE seller_org_id=:seller AND period_end >= :refunded_at FOR UPDATE;
  -- 只允许处理 pending / frozen：frozen 需先解冻或走调整
  UPDATE settlement_line
     SET refund_amount = refund_amount + :refund_amount,
         net_amount = gross_amount - commission - service_fee - (refund_amount + :refund_amount)
   WHERE settlement_id = :settlement_id AND order_id = :order_id;
  INSERT INTO outbox (... event_type='settlement.refund_applied' ...);
COMMIT;
```

- 已 `paid` / `reconciled` 的历史结算不能回写，需在下一期生成负向调整；
- 结算与退款成功事件最终一致，允许短暂延迟，但不能长期缺失。

### 11.7 跨域编排与幂等

```text
after_sales.resolved(refund)
        │ Outbox
        ▼
支付域：创建退款单 → 网关 → 回调成功
        │ Outbox
        ├──▶ 订单域：sales_order.refund_amount += amount
        ├──▶ 结算域：settlement_line.refund_amount += amount
        └──▶ 通知/看板：售后完成
```

- 所有消费者按 `event_id` / 幂等键去重（Inbox 模式）；
- 失败重试 + 死信 + 告警；本类不参与重试；
- 任何一步失败都不回滚已成功的退款（资金事实不可逆），而是补偿/对账；
- 库存入库/出库与售后状态之间通过事件驱动，不共享数据库事务。

## 12. 使用示例

### 12.1 退货全链路

```php
$service = new AfterSalesService();

$submitted = $service->submit([
    'order' => $orderSnapshot,          // 从订单域读取
    'type'  => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 2]],
    'reason_code' => 'no_longer_needed',
]);
$rmaNo = $submitted['rma_no'];

$service->approve($rmaNo, ['actor' => 'seller-01']);
$service->receive($rmaNo, ['received_items' => [['sku' => 'MAT-A', 'quantity' => 2]]]);
$service->inspect($rmaNo, ['result' => 'passed', 'disposition' => 'restock', 'fault' => 'buyer']);
$resolved = $service->resolve($rmaNo, ['resolution' => 'refund']);
$service->close($rmaNo);

echo $resolved['refund_amount'];         // 应退金额（已扣折旧/上架费）
echo $service->sla($rmaNo)['sla_status'];
```

### 12.2 换货 + 库存缺口

```php
$submitted = $service->submit([
    'order' => $orderSnapshot,
    'type'  => 'exchange',
    'items' => [['sku' => 'MAT-A', 'quantity' => 2]],
    'reason_code' => 'damaged',
]);
$service->approve($submitted['rma_no']);
$service->receive($submitted['rma_no']);
$service->inspect($submitted['rma_no'], ['result' => 'failed', 'disposition' => 'quarantine']);
$service->resolve($submitted['rma_no'], ['resolution' => 'replacement']);

$advice = $service->inventoryAdvice($submitted['rma_no'], [
    ['sku' => 'MAT-A', 'warehouse_id' => 'WH-SH-01', 'quantity' => 1],
]);
// shortages: [MAT-A 缺口 1] + CREATE_PURCHASE_ORDER
// 由库存域决定采购 / 调拨 / 拆单，本类不执行
```

### 12.3 SLA 巡检

```php
$service->overdue();                 // 当前未关闭且已超时的售后单
$service->slaStats();                // 总量 / 活跃 / 关闭 / 超时 / 按类型
$service->sla($rmaNo, '2026-11-26 12:00:00'); // 历史/未来时点回放
```

### 12.4 纯数组快照迁移

```php
$state = $service->exportState();
$restored = new AfterSalesService();
$restored->importState($state);
```

## 13. 测试与验收

```bash
php -l material/platform/app/Data/AfterSalesService.php
php -l material/platform/tests/after-sales-service.php
php material/platform/tests/after-sales-service.php
```

当前结果：**84 PASS / 0 FAIL**（`php -l` 无语法错误、无告警），覆盖：

| 场景 | 验证点 |
| --- | --- |
| 状态机契约 | 4 类售后、7 个状态顺序、终态、允许跳转、按类型限定解决方式 |
| 资格校验 | 时间窗（类型差异、基准回退、缺少基准）、订单状态白名单、仅退款未收货、数量/购买量/剩余额度、重复 sku 合并、空明细 |
| 状态流转 | 全链路、跳级拒绝、终态后流转拒绝、拒绝原因必填、非法解决方式/状态/质检处置、收货数量越界、时间倒流/未来时间 |
| 金额计算 | 质量问题全额、买家责任折旧+上架费、折旧封顶、实付封顶、分位四舍五入、运费扣减、下限 0、换货不退款、仅退款不折旧 |
| 库存建议 | 换货逆向入库+正向出库、调拨建议、缺口与采购建议、隔离处置、补发无入库、仅退款无动作、`executed=false` |
| SLA | on_track / at_risk / breached、逾期分钟、overdue 列表、关闭 met/breached、未来时点回放、slaStats |
| 边界 | 缺订单/类型、时间格式非法、未来申请、重复单号、单号格式、快照导入导出与编号延续、报告结构 |
| 只读边界 | 领域类源码不含 PDO / prepare / query / exec / beginTransaction / curl_ |

## 14. 已知限制与后续

1. **无售后表**：本批不建 `after_sales_request` / `after_sales_item` / `after_sales_event`，落库需后续迁移；
2. **未扩展 `StateMachine`**：本类状态比现有 `after_sales` 枚举细，接入需适配层映射或独立扩展（禁止绕过状态机）；
3. **退款分配未建模**：一个订单多笔支付、分账退款的具体分配由支付域负责，本类只算总额；
4. **结算时序未固化**：未结算/冻结/已打款的不同冲减策略由财务域按第 10.6 节执行；
5. **折旧为线性近似**：仅按持有天数计，未按品类、成色、使用强度差异化，后续可加品类矩阵；
6. **数量额度按整单快照校验**：并发提交时依赖落库事务的行锁 + 唯一键，本类内存校验不能替代数据库约束；
7. **SLA 为状态级阈值**：未区分商家等级 / 大客户 / 节假日，后续可把 `sla_hours` 做成多档配置；
8. **未接入 Router / API / UI / 定时任务**：本批只交付领域类 + 测试 + 文档；
9. **无数据库删除**：本类不产生删除动作；任何清理按 `docs/DATABASE-DELETE-POLICY.md` 人工确认。

## 15. 变更记录

| 日期 | 版本 | 内容 |
| --- | --- | --- |
| 2026-11-25 | v1.0 | 新增 `AfterSalesService` 领域类、84 PASS 测试、本文档；未改 Router / verify / release / backlog，未建表、未执行 SQL、无删除操作 |
