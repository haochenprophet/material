# 库存计价（Inventory Valuation）

> 版本：v1.0 · 2026-11-25
> 代码：`app/Data/InventoryValuation.php` · 测试：`tests/inventory-valuation.php`
> 本文件只描述**领域计价层**：只计算成本，不连接数据库、不执行 SQL、不改变真实库存与成本。

## 1. 范围与边界

| 项 | 约定 |
| --- | --- |
| 职责 | 库存成本计算：FIFO / 移动加权平均两种计价方法，覆盖入库、出库（COGS）、退货入库、采购退货出库、仓间调拨 |
| 输入 | 纯数组（期初批次 + 按过账顺序排列的库存交易），无 Composer、无 ORM、无数据库连接 |
| 输出 | 纯数组（`read_only = true`、`executed = false`），包含成本明细、期末库存金额、单位成本、物料汇总、调拨成本、守恒校验 |
| 数据库 | **不访问**；不执行 SELECT / INSERT / UPDATE / DELETE；不持有连接 |
| 变更 | 不修改真实库存与成本；落库由上层在**单个事务**内完成（见第 8 节） |
| 本批改动 | 仅新增 3 个文件：领域类、测试、本文档；未改 Router / verify / release / backlog，未改数据库结构 |
| 与既有实现 | `sc_inventory_lot.unit_cost` / `sc_inventory_txn` 仍是库存事实源；本类是成本计算层，接入调用方属于后续独立任务 |
| 删除 | 本类不产生任何删除动作；任何数据清理按 `docs/DATABASE-DELETE-POLICY.md` 走人工确认流程 |

## 2. 计价口径

### 2.1 通用口径

| 项 | 约定 |
| --- | --- |
| 计价范围（scope） | `material_part + warehouse`。同物料不同仓库分别维护成本层 / 移动平均，互不串价 |
| 数量精度 | 4 位小数（对齐 `DECIMAL(18,4)`），所有输出数量四舍五入 4 位 |
| 金额精度 | 2 位小数；期末库存金额、COGS、调拨成本均按分输出 |
| 单位成本精度 | 4 位小数（对齐 `sc_inventory_lot.unit_cost`） |
| 过账顺序 | 交易数组的**输入顺序即过账顺序**；FIFO 层按"进入账套的先后"消耗 |
| 期初层排序 | 期初批次按 `received_at` 升序（空值最后），再按输入顺序；后续入库按过账顺序追加 |
| 内部精度 | 内部金额使用浮点原值累计，仅在输出时四舍五入；守恒校验使用 1e-6 容差，避免累计舍入误报 |
| 幂等 | 同一输入重复调用结果一致；不依赖外部时间（`now` 只用于 `generated_at`） |

### 2.2 FIFO（先进先出）

- 每个「入库 / 退货入库 / 调拨入库」形成一条**成本层**：`{lot_id, lot_no, quantity, unit_cost, source}`；
- 出库从最早的成本层开始逐层扣减，可跨层；
- 单笔出库成本：

```text
quantity = 出库数量
COGS     = Σ(本次从第 i 层扣减数量 × 第 i 层单位成本)
unit_cost = COGS ÷ quantity
期末金额  = Σ(各层剩余数量 × 各层单位成本)
```

- 成本层数量按 FIFO 扣减，同时保留**批次追溯**（即使移动平均法也维护物理批次余量，便于映射 `sc_inventory_lot`）；
- 出库明细 `cost_layers[]` 逐层给出批次、数量、单位成本与金额。

### 2.3 移动加权平均（moving weighted average）

- 按 scope（物料 + 仓库）维护 `quantity` 与 `inventory_value`；
- 每次入库后自动更新平均单价：

```text
avg_unit_cost = (期初金额 + 累计入库金额 + 退货入库金额 + 调拨入库金额)
              ÷ (期初数量 + 同口径累计入库数量)
出库成本 = 出库数量 × 出库前平均单价
期末金额 = 期末数量 × 期末平均单价
```

- 出库时按"出库前"的移动平均单价计价；出库后金额与数量同步扣减；
- 期末数量为 0 时强制金额归 0，避免浮点残值；
- 出库明细 `cost_basis = moving_average`，`cost_layers[]` 仍按物理批次拆分数量，但单价统一为平均单价（附 `layer_unit_cost` 保留原批次成本供追溯）。

### 2.4 各类业务成本口径

| 交易类型 `type` | 方向 | 成本口径 | 计入 COGS | 说明 |
| --- | --- | --- | --- | --- |
| `receive` 入库 | 入 | 交易显式 `unit_cost`（缺省 0，并产生告警） | 否 | 新增成本层；数量 / 金额同时增加 |
| `issue` 出库 | 出 | FIFO 层成本或移动平均单价 | **是** | 领料 / 销售出库；`cogs` 只累计此类 |
| `return` 退货入库 | 入 | 显式 `unit_cost`，或 `ref_txn_id` 引用此前出库的**单位成本** | 否 | 销售退货 / 退料入库；新增成本层；按原出库成本回冲，避免利润被退货扭曲 |
| `return_out` 采购退货出库 | 出 | FIFO 层成本或移动平均单价 | 否 | 退给供应商，减少库存金额；单独记 `return_out_value`，不混入主营业务成本 |
| `transfer_out` 调拨出库 | 出 | FIFO 层成本或移动平均单价 | 否 | 调出仓按成本扣减，成本随货结转 |
| `transfer_in` 调拨入库 | 入 | 必须等于对应 `transfer_out` 的结转单位成本 | 否 | 调入仓按同一成本入账；不允许凭空新增价值 |

补充规则：

- 退货入库必须能确定成本：`unit_cost` 或 `ref_txn_id` 至少提供一个；引用交易必须是**此前已处理**的 `issue` / `return_out`，且物料一致；
- 挂账调拨必须成对出现：`transfer_out` 在前、`transfer_in` 在后，`transfer_id` 相同、数量一致、出入仓库不同；任何一侧缺失或数量不一致直接拒绝；
- 调拨只搬运价值，不产生损益：`transfer_out_value == transfer_in_value`，总库存价值不变；
- 出库/调拨/采购退货不接受调用方传入 `unit_cost`，成本必须由计价方法确定，避免人工改价绕过成本层。

### 2.5 批次不足 / 负库存拒绝

| 场景 | 行为 |
| --- | --- |
| 出库数量 > 当前可用数量（FIFO 层合计 / 移动平均数量） | 抛 `InventoryValuationException`，消息包含"批次库存不足"、需要数量与可用数量 |
| 期初 / 任意批次数量为负 | 抛 `InvalidArgumentException`（输入非法） |
| 交易数量 ≤ 0 | 抛 `InvalidArgumentException` |
| 出库后金额为负（内部一致性被破坏） | 抛 `InventoryValuationException`，整体拒绝，不返回部分结果 |
| 调拨入库先于出库、重复调拨单号、数量不一致 | 抛 `InventoryValuationException` |
| 退货无成本依据 / 引用交易不存在或物料不一致 | 抛 `InventoryValuationException` |
| 未知计价方法、未知交易类型、重复交易 id、缺物料编码、非法时间 | 抛 `InvalidArgumentException` |

计价函数是**全有或全无**：任何一笔被拒绝，整段计算抛异常，不返回"部分计价"结果。

### 2.6 成本守恒

输出 `conservation.checks`（全部通过时 `balanced = true`）：

| 校验 | 含义 |
| --- | --- |
| `qty_balance` | `期初 + 入库 + 退货入库 + 调拨入库 = 出库 + 采购退货 + 调拨出库 + 期末` |
| `value_balance` | 同口径金额守恒：`期初金额 + 流入金额 = COGS + 采购退货金额 + 调拨出库金额 + 期末金额` |
| `per_scope_balance` | 每个「物料 + 仓库」scope 的数量分别守恒 |
| `per_scope_value_balance` | 每个 scope 的金额分别守恒 |
| `no_negative_stock` | 所有 scope 期末数量 ≥ 0 |
| `no_negative_value` | 所有 scope 期末金额 ≥ 0 |
| `layers_qty_reconcile` | 成本层剩余数量合计 = 期末数量 |
| `fifo_layer_value_reconcile` | FIFO 下成本层金额合计 = 期末金额（移动平均法固定为 true） |
| `transfer_paired` | 所有调拨单号均有出有入 |
| `transfer_value_balance` | 调拨出库金额合计 = 调拨入库金额合计 |
| `cogs_non_negative` | COGS 非负 |

任何一项为 `false` 时，结果不得落库。

## 3. 输入契约

### 3.1 期初 / 已有批次 `lots`

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `id` | int > 0 | 是 | 对应 `sc_inventory_lot.id`，本次输入内唯一 |
| `material_part` | string | 是 | 物料编码 |
| `warehouse` | string | 否 | 仓库编码，缺省 `DEFAULT` |
| `lot_no` | string | 否 | 批次号，缺省 `NA`；与 `material_part + warehouse` 组合必须唯一 |
| `quantity` | number ≥ 0 | 否 | 账面数量，缺省 `0` |
| `unit_cost` | number ≥ 0 | 否 | 批次单位成本，缺省 `0`；FIFO 作为成本层单价，移动平均作为期初金额来源 |
| `received_at` / `created_at` | datetime | 否 | 只用于 FIFO 层排序，缺省排在最后 |
| `status` | enum | 否 | `available`（默认）/ `quarantine` / `blocked` / `scrapped`；**计价不按状态过滤**，非 `available` 时输出告警 |

### 3.2 库存交易 `transactions`（按过账顺序）

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `id` | int > 0 | 是 | 对应 `sc_inventory_txn.id`，本次输入内唯一 |
| `type` | enum | 是 | `receive` / `issue` / `return` / `return_out` / `transfer_out` / `transfer_in` |
| `material_part` | string | 是 | 物料编码 |
| `warehouse` | string | 否 | 仓库编码，缺省 `DEFAULT` |
| `quantity` | number > 0 | 是 | 交易数量（正数；方向由 `type` 决定） |
| `unit_cost` | number ≥ 0 | 条件 | `receive` / `return` 用于入账成本；`transfer_in` 可填且必须与出库成本一致；出库类交易禁止传 |
| `lot_id` | int > 0 | 否 | 入库 / 退货入库 / 调拨入库生成的批次 id（对应 `sc_inventory_lot.id`）；出库类交易禁止传 |
| `lot_no` | string | 否 | 批次号；缺省用 `lot_id` 或 `TXN-{id}` 作为层标签 |
| `transfer_id` | string | 调拨必填 | 调拨单号；同一次调拨的出库 / 入库共用 |
| `ref_txn_id` | int > 0 | 条件 | 仅 `return` 可用：引用此前出库交易，取其单位成本 |
| `ref_type` / `ref_id` | string | 否 | 原样透传到落库映射行（缺省按类型生成） |
| `project_id` | int ≥ 0 | 否 | 透传到映射行；缺省 `null` |
| `occurred_at` / `created_at` | datetime | 否 | 原样回显到明细与批次层 |
| `note` | string | 否 | 保留字段，不参与计价 |

### 3.3 构造参数

```php
new InventoryValuation([
    'method' => 'fifo',              // fifo | moving_average
    'now'    => '2026-11-25 12:00:00' // 只用于 generated_at
]);
```

未知 `method`、非法 `now` 直接抛 `InvalidArgumentException`。

## 4. 输出契约

### 4.1 顶层结构

| 键 | 说明 |
| --- | --- |
| `method` / `generated_at` | 计价方法与生成时间 |
| `read_only` / `executed` / `requires_db_transaction` | 固定 `true / false / true`，声明只出结果 |
| `input` | 输入批次与交易行数 |
| `opening` | 期初数量 / 金额 / 单位成本 |
| `details[]` | 逐笔成本明细（见 4.2） |
| `materials[]` | 按物料汇总（见 4.3） |
| `lots[]` | 期末批次 / 成本层余额（见 4.4） |
| `transfers[]` | 调拨成本明细（见 4.5） |
| `totals` | 全局汇总（见 4.6） |
| `conservation` | `balanced` + 11 项守恒校验 |
| `warnings[]` | 数据告警（0 成本入库、非 available 期初批次等） |

### 4.2 成本明细 `details[]`

| 字段 | 说明 |
| --- | --- |
| `seq` / `txn_id` / `type` / `direction` | 处理序号、交易 id、类型、`in` / `out` |
| `material_part` / `warehouse` | 维度 |
| `quantity` | 交易数量（4 位） |
| `unit_cost` | 入账单位成本：入库为给定 / 引用成本，出库为 FIFO 加权或移动平均单价 |
| `amount` | 本笔金额（分）：入库为金额增加，出库为成本 |
| `cost_basis` | `given` / `referenced_issue` / `fifo_layer` / `moving_average` / `transfer_pair` |
| `lot_id` / `lot_no` | 入库类交易生成的批次；出库类为 `null`（批次拆分在 `cost_layers`） |
| `transfer_id` / `ref_txn_id` | 调拨单号 / 退货引用的出库交易 |
| `ref_type` / `ref_id` / `project_id` / `occurred_at` | 透传字段 |
| `qty_before` / `qty_after` | epoch 前后该 scope 数量 |
| `value_before` / `value_after` | 交易前后该 scope 金额 |
| `unit_cost_after` | 交易后该 scope 的单位成本 |
| `cost_layers[]` | 出库成本拆分：`lot_id`、`lot_no`、`source`、`quantity`、`unit_cost`（本次计价单价）、`layer_unit_cost`（批次原成本）、`amount` |

### 4.3 物料汇总 `materials[]`

`material_part`、`opening_qty`、`opening_value`、`opening_unit_cost`、`received_qty/value`、`issued_qty`、`cogs`、`returned_qty/value`、`return_out_qty/value`、`transfer_in_qty/value`、`transfer_out_qty/value`、`ending_qty`、`ending_value`、`ending_unit_cost`。

### 4.4 期末批次 `lots[]`

每条 = 一个期末成本层（FIFO）或其期末余额（移动平均）：

`lot_id`、`material_part`、`warehouse`、`lot_no`、`quantity`、`unit_cost`（FIFO 为层成本，移动平均为期末均价）、`layer_unit_cost`（批次原成本，移动平均时保留追溯）、`value`、`source`（`opening` / `receive` / `return` / `transfer_in`）、`received_at`、`method`。

### 4.5 调拨 `transfers[]`

`transfer_id`、`material_part`、`from_warehouse`、`to_warehouse`、`quantity`、`unit_cost`、`value`、`out_txn_id`、`in_txn_id`、`paired`、`value_moved`。调拨成本 = 随货结转的库存金额，不含运费 / 手续费（运费应另行走费用，不进入存货成本）。

### 4.6 汇总 `totals`

`opening_qty/value`、`received_qty/value`、`issued_qty`、`cogs`、`returned_qty/value`、`return_out_qty/value`、`transfer_in_qty/value`、`transfer_out_qty/value`、`transfer_qty`、`transfer_value`、`ending_qty`、`ending_value`、`ending_unit_cost`、`txn_count`、`material_count`、`lot_count`。

其中 `transfer_qty / transfer_value` 取调拨出库侧口径；`cogs` 只累计 `issue`。

## 5. 算法流程

```text
1. 校验期初批次、交易行（类型、数量、成本、调拨单号、退货成本依据）
2. 建 scope = material_part + warehouse：
   - 期初数量 / 金额 / 成本层（按 received_at 排序）
3. 按输入顺序逐笔处理：
   a. receive / return：
      确定单位成本（return 引用原出库或显式给定）
      新增成本层；数量、金额、in 累计增加
   b. transfer_in：
      找到同 transfer_id 的调拨出库，校验数量 / 物料 / 仓库
      按结转单位成本新增成本层
   c. issue / return_out / transfer_out：
      校验可用数量（不足直接拒绝）
      按 FIFO 层或移动平均单价计算成本
      扣减批次数量（FIFO 物理批次）与 scope 数量 / 金额
      issue 计入 COGS；return_out 计入采购退货；transfer_out 登记调拨对
      issue / return_out 记录单位成本，供后续 return 引用
4. 校验所有调拨成对
5. 汇总：期末批次余额、物料汇总、调拨明细、totals
6. 成本守恒校验，输出 balanced 与 checks
```

## 6. 与 `sc_inventory_lot` / `sc_inventory_txn` 的映射

### 6.1 输入 ← 数据表

| 输入 | `sc_inventory_lot` 列 | 备注 |
| --- | --- | --- |
| `lots[].id` | `id` | |
| `lots[].material_part` | `material_part` | |
| `lots[].warehouse` | `warehouse` | |
| `lots[].lot_no` | `lot_no` | 唯一键 `uk_sc_lot (material_part, warehouse, lot_no)` |
| `lots[].quantity` | `quantity` | |
| `lots[].unit_cost` | `unit_cost` | |
| `lots[].received_at` | `created_at`（回退） | 当前表无独立收货时间列 |
| `lots[].status` | `status` | 计价不过滤状态，只告警 |

| 输入 | `sc_inventory_txn` 列 | 备注 |
| --- | --- | --- |
| `transactions[].id` | `id` | |
| `transactions[].type` | `txn_type` | 映射见 6.3 |
| `transactions[].quantity` | `quantity` | 均为正数，方向由类型决定 |
| `transactions[].lot_id` | `lot_id` | 入库类交易；调拨 / 出库见 6.3 |
| `transactions[].ref_type` / `ref_id` | `ref_type` / `ref_id` | 透传，缺省按类型生成 |
| `transactions[].project_id` | `project_id` | 透传 |
| 由 `id` 生成 | `idempotency_key` | 大写 `VAL-` 前缀，见 6.3 |

### 6.2 输出 → `sc_inventory_lot`（`lotRows()`）

按批次聚合期末余额，可直接生成 UPDATE 参数：

| 结果字段 | `sc_inventory_lot` 列 |
| --- | --- |
| `lot_id` | `id`（为空表示调用方需先插入批次拿 id） |
| `material_part` | `material_part` |
| `warehouse` | `warehouse` |
| `lot_no` | `lot_no` |
| `quantity` | `quantity` |
| `unit_cost` | `unit_cost`（FIFO 为层成本，移动平均为期末均价；同一批次多层时按金额 / 数量加权） |
| `value` | 由 `quantity × unit_cost` 推导，供对账，不落库 |

安全守卫（由调用方在事务内执行，本类不执行）：

```sql
UPDATE sc_inventory_lot
   SET quantity = :quantity, unit_cost = :unit_cost
 WHERE id = :lot_id
   AND quantity = :expected_quantity;   -- 影响行数必须为 1
```

影响行数为 0 说明库存快照已变化，必须回滚并重新计价。

### 6.3 输出 → `sc_inventory_txn`（`txnRows()`）

出库交易按成本层 / 物理批次拆成多行，保证每条库存流水对应一个批次与一个成本单价：

| 结果字段 | `sc_inventory_txn` 列 |
| --- | --- |
| `lot_id` | `lot_id`（NOT NULL；为空时调用方须先创建批次并回填） |
| `project_id` | `project_id` |
| `txn_type` | `txn_type` |
| `quantity` | `quantity` |
| `ref_type` / `ref_id` | `ref_type` / `ref_id` |
| `idempotency_key` | `idempotency_key`（唯一键 `uk_sc_txn_idem`） |
| `unit_cost` / `amount` / `cost_basis` | **待补列**的成本快照字段，当前表无此列（见 6.4） |
| `source_txn_id` / `validated_by` / `applied` | 审计辅助字段，不落库 |

交易类型映射：

| 本类 `type` | `sc_inventory_txn.txn_type` | `ref_type` 缺省 |
| --- | --- | --- |
| `receive` | `receive` | `inventory` |
| `issue` | `issue` | `issue` |
| `return` | `return` | `sales_return` |
| `return_out` | `issue` | `purchase_return` |
| `transfer_out` | `issue` | `transfer` |
| `transfer_in` | `receive` | `transfer` |

幂等键规则：

- 入库 / 退货入库 / 调拨入库：`VAL-{txn_id}`；
- 出库类按成本层拆分：`VAL-{txn_id}-{layer_index}`（index 从 0 开始，稳定可重试）。

### 6.4 结构缺口（本批不改表）

1. `sc_inventory_lot` 无 `expiry_date`：有效期 FIFO（FEFO）需要外部批次主数据或后续迁移；
2. `sc_inventory_txn.txn_type` 枚举无 `transfer`：调拨两腿暂映射为 `issue` / `receive` + `ref_type='transfer'`，待后续迁移新增类型；
3. `sc_inventory_txn` 无 `unit_cost` / `amount` 成本快照：本类 `txnRows()` 已给出字段，落库前需补列（否则事后无法还原每笔流水的成本）；
4. FIFO 成本层目前在内存中重建，数据库只存批次当前 `unit_cost`；历史层成本需要依赖 `sc_inventory_txn` + 成本快照才能审计复算；
5. 调拨单当前没有独立单据表；调拨建议 / 成本只在计价结果中，落库需另行建模（调拨单 + 出入库流水）。

以上缺口均属于**后续独立变更**，本批只新增 3 个文件，不动数据库、不动共享文件。

## 7. 财务不可替代性

库存计价层不能被财务总账 / 财务报表替代，原因如下：

1. **财务只有金额，没有数量与批次。** `GeneralLedger` / `LedgerService` 记录的是科目、借贷金额、期间与辅助核算，无法回答"哪一批、哪个仓、多少件、按什么单位成本出账"。库存计价的最小单位是"批次 × 成本层"，这是凭证金额的上游依据，不是凭证本身。
2. **COGS 与期末存货必须由数量 × 单价推出。** FIFO 的 COGS 取决于出库时实际消耗的成本层；移动平均取决于每次入库后的加权单价。财务系统若只拿到汇总金额，无法还原层序、无法解释成本差异，也无法做批次级成本追溯。
3. **退货回冲需要引用原出库成本。** 本类用 `ref_txn_id` 引用原出库的 `unit_cost`，避免退货按当前价回冲造成的利润波动。财务凭证没有"原出库流水"粒度，无法独立完成这一计算。
4. **调拨是仓库维度的价值搬运。** 调拨不改变总账科目与总金额，但必须把成本从调出仓的批次层搬到调入仓。财务总账没有仓库 / 批次维度，无法跟踪这类"金额不变、成本层转移"的内部结转。
5. **采购退货与主营业务成本必须分开。** `return_out` 冲减库存金额但不进入 COGS；两者混同会直接扭曲毛利。该区分由业务单据类型决定，财务系统无法从金额反推。
6. **拒绝逻辑属于库存台账，不属于财务。** 批次不足、负库存、调拨对不平必须在库存过账时拦截，保证"账实一致"；财务系统不掌握实时可用量，不能替代这类业务校验。
7. **审计追溯链是 `sc_inventory_txn → 批次/成本层 → 计价结果`。** 总账凭证无法提供批次级证据；本类输出的 `details[]` / `lots[]` / `transfers[]` 正是这条链的计算结果。
8. **分工边界：** 本类负责"算成本"（COGS、期末库存金额、单位成本、调拨成本、守恒校验）；`GeneralLedger` 负责"记账与报表"（1405 库存商品、6401 主营业务成本、试算平衡、资产负债表）；`LedgerService` 负责轻量台账。三者互为上下游，**不可互相替代**：没有计价层，总账只能拿到无法解释的汇总数；没有总账，计价层也不构成财务报告。

## 8. 事务边界与落库顺序

计价与落库严格分离：

1. **计价阶段（本类）**：基于只读快照计算，可重复、可审计、无副作用。
2. **落库阶段（调用方，单个事务）**：

```text
BEGIN;
  -- 1) 锁定批次行（按 lot_id 升序，避免死锁）
  SELECT id, quantity, reserved, unit_cost
    FROM sc_inventory_lot
   WHERE id IN (:lot_ids)
   ORDER BY id ASC
   FOR UPDATE;

  -- 2) 用 lotRows() 的 quantity / unit_cost 更新批次余额，带守卫条件
  UPDATE sc_inventory_lot
     SET quantity = :quantity, unit_cost = :unit_cost
   WHERE id = :lot_id AND quantity = :expected_quantity;
  -- 影响行数 != 1 → ROLLBACK，重新计价

  -- 3) 用 txnRows() 写库存流水（幂等键唯一约束去重；冲突视为已应用）
  INSERT INTO sc_inventory_txn (...)
  VALUES (...);

  -- 4) 可选：成本快照 / outbox / 项目事件，与本事务同提交
COMMIT;
```

边界规则：

- 一次计价结果的全部库存变更必须在**同一事务**内提交，不允许分批落库；
- 事务内只做行锁 + 短写，不做远程调用 / 文件 IO；
- 守卫失败、唯一键异常、行数不符 → 整体回滚并重新计价；
- 幂等键 `VAL-{txn_id}` / `VAL-{txn_id}-{layer}` 保证重试不重复记账；
- 释放 / 冲销走反向流水或状态变更，**不物理删除**；任何数据库删除仍须按 `docs/DATABASE-DELETE-POLICY.md` 人工确认，本类不产生删除动作。

## 9. 使用示例

```php
$valuation = new InventoryValuation([
    'method' => 'fifo',
    'now' => '2026-11-25 12:00:00',
]);

$result = $valuation->value(
    [
        ['id' => 101, 'material_part' => 'TE-170364-1', 'warehouse' => 'WH-SZ',
         'lot_no' => 'L-0101', 'quantity' => 100, 'unit_cost' => 10.00,
         'received_at' => '2026-01-01'],
    ],
    [
        ['id' => 1001, 'type' => 'receive', 'material_part' => 'TE-170364-1',
         'warehouse' => 'WH-SZ', 'lot_id' => 102, 'lot_no' => 'L-0102',
         'quantity' => 100, 'unit_cost' => 12.00],
        ['id' => 1002, 'type' => 'issue', 'material_part' => 'TE-170364-1',
         'warehouse' => 'WH-SZ', 'quantity' => 150],
    ]
);

// 结果要点：
// cogs = 100×10 + 50×12 = 1600
// ending_qty = 50，ending_value = 600，ending_unit_cost = 12
// details[1].cost_layers = 2 层（lot 101 / 102）
// conservation.balanced = true

$lotRows = $valuation->lotRows($result); // sc_inventory_lot 期末余额待更新行
$txnRows = $valuation->txnRows($result); // sc_inventory_txn 待插入流水行（出库按层拆行）
// 以上均为"待应用"数据，由调用方按第 8 节事务边界落库。
```

## 10. 测试与验收

```bash
php -l material/platform/app/Data/InventoryValuation.php
php -l material/platform/tests/inventory-valuation.php
php material/platform/tests/inventory-valuation.php
```

当前结果：**61 PASS / 0 FAIL**。覆盖：

| 场景 | 验证点 |
| --- | --- |
| FIFO 基础 | 期初 / 入库金额、跨成本层出库 COGS、出库单位成本、成本层拆分、期末金额与单位成本、守恒、物料汇总、只读标记 |
| FIFO 退货入库 | 引用原出库成本、退货金额、退货后再次出库成本、期末与守恒 |
| FIFO 采购退货 | 按 FIFO 成本出账、不计入 COGS、期末与守恒 |
| 移动加权平均 | 两次入库后的均价、COGS、期末数量 / 金额 / 单位成本、守恒 |
| 平均法退货 | 引用出库成本、退货金额、退货后均价保持、再出库成本、期末与守恒 |
| 调拨成本 | 出库成本、调拨对聚合（from/to/数量/单价/金额）、出入金额守恒、总库存价值不变、批次映射两个仓库 |
| 边界 | 全部出库后为 0、FIFO / 平均法批次不足拒绝、负库存期初拒绝 |
| 输入拒绝 | 未知方法、非法 now、负成本、非正数量、重复交易 id、未知类型、缺物料、退货缺成本依据、出库传 unit_cost、调拨缺行 / 数量不一致 |
| 空账套 | 汇总为 0、守恒、无明细、无告警 |
| 落库映射 | 出库按成本层拆流水、`sc_inventory_lot` 余额 = 期末金额、幂等键唯一、`applied = false` |
| 两种策略对比 | 同数据 FIFO COGS = 700 vs 平均法 COGS = 900，期末数量一致，均守恒 |
| 只读边界 | 领域类源码无数据库调用；调拨映射为 issue / receive 两腿；结果不执行落库 |

## 11. 已知限制与后续

1. **成本层未单独落表**：FIFO 成本层在内存重建，数据库只有批次当前 `unit_cost`；审计复算需要 `sc_inventory_txn` 成本快照（待补列）。
2. **调拨类型未进枚举**：`transfer_out` / `transfer_in` 映射为 `issue` / `receive` + `ref_type='transfer'`，后续应新增单据类型或独立调拨单表。
3. **有效期 / FEFO 未纳入**：`sc_inventory_lot` 无 `expiry_date`，本类 FIFO 只按过账顺序与期初 `received_at`；FEFO 需外部批次有效期数据后扩展。
4. **不处理盘点盈亏 / 报废 / 跌价准备**：当前交易类型聚焦入库、出库、退货、调拨；盘盈盘亏、报废、存货跌价准备属于后续计价场景。
5. **不支持多币种 / 汇率重估**：单位成本与金额按单一币种计算。
6. **调拨成本不含运费**：调拨成本 = 随货结转的库存金额；运费 / 手续费应在费用侧单独核算，不进入存货成本。
7. **未接入 Router / API / UI / 定时任务**：本批只交付领域类 + 测试 + 文档；页面、API、后台任务接入属于后续独立变更。
8. **性能**：FIFO 出库按层扫描，复杂度与消耗层数线性相关；单物料层数极大时建议先按 `material_part` 分组并定期合并同价层。
9. **无数据库删除**：本类不产生删除动作；任何数据清理按 `docs/DATABASE-DELETE-POLICY.md` 走人工确认流程。

## 12. 变更记录

| 日期 | 版本 | 内容 |
| --- | --- | --- |
| 2026-11-25 | v1.0 | 新增 `InventoryValuation` 领域类、61 PASS 测试、本文档；无数据库结构变更、无删除操作、未改 Router / verify / release / backlog |
