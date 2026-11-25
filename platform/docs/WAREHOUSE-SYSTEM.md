# 多仓库存分配系统（Warehouse Allocation）

> 版本：v1.0 · 2026-11-25
> 代码：`app/Data/WarehouseAllocator.php` · 测试：`tests/warehouse-allocator.php`
> 本文件只描述**领域规划层**：只生成计划，不连接数据库、不执行库存变更。

## 1. 范围与边界

| 项 | 约定 |
| --- | --- |
| 职责 | 多仓 / 多批次库存的分配规划：分配明细、缺口、仓间调拨建议、预留映射行、守恒校验 |
| 输入 | 纯数组（需求、批次库存、仓库元数据），无 Composer、无 ORM、无 PDO |
| 输出 | 纯数组计划（`dry_run = true`、`executed = false`），可 JSON 序列化、可审计 |
| 数据库 | **不访问**；不执行 SELECT / INSERT / UPDATE / DELETE；不持有连接 |
| 变更 | 不修改真实库存；落库由上层在**单个事务**内完成（见第 7 节） |
| 本批改动 | 仅新增 3 个文件：领域类、测试、本文档；未改 Router / verify / release / backlog，未改数据库结构 |
| 与既有实现 | `PdoSupplyChainRepository::autoAllocate()` 是"单仓按 id 顺序"的简单预留；本类为可插拔的规划层，接入调用方属于后续独立任务 |

## 2. 输入契约

### 2.1 需求 `demands`

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `id` | int > 0 | 是 | 对应 `sc_demand.id`，计划内唯一 |
| `project_id` | int ≥ 0 | 否 | 对应 `sc_allocation.project_id`，缺省 `0`（落库前须补齐） |
| `material_part` | string | 是 | 物料编码，去空格后**精确匹配**批次 |
| `quantity` | number > 0 | 是 | 需求数量，四舍五入 4 位小数 |
| `warehouse` | string | 否 | 目标仓；给定后**目标仓优先**，不足才跨仓 |
| `need_date` | date | 否 | 需求日期；分配按它升序排队（空值排最后） |
| `allow_partial` | bool | 否 | 覆盖构造参数 `allow_partial`；`false` 表示整单满足，否则回退 |

### 2.2 批次库存 `lots`

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `id` | int > 0 | 是 | 对应 `sc_inventory_lot.id`，计划内唯一 |
| `material_part` | string | 是 | 物料编码 |
| `warehouse` | string | 否 | 仓库编码，缺省 `DEFAULT` |
| `lot_no` | string | 否 | 批次号，缺省 `NA` |
| `quantity` | number ≥ 0 | 否 | 账面数量，缺省 `0` |
| `reserved` | number ≥ 0 | 否 | 已预留数量，缺省 `0`；可用量 = `quantity - reserved` |
| `status` | enum | 否 | `available`（默认）/ `quarantine` / `blocked` / `scrapped`，**仅 `available` 参与分配** |
| `expiry_date` | date | 否 | 有效期；早于"今天"视为过期并跳过 |
| `received_at` / `created_at` | datetime | 否 | 收货时间；缺省回退 `created_at`，用于 FIFO 次序 |
| `unit_cost` | number ≥ 0 | 否 | 单位成本，用于输出金额，缺省 `0` |
| `project_id` | int | 否 | 原样透传，**不参与隔离过滤**（多项目共用仓时由调用方先过滤） |

### 2.3 仓库元数据 `warehouses`

```php
[
    'WH-SZ' => [
        'priority' => 1,                 // 越小越优先
        'distance_km' => 10,             // 距离（公里）
        'enabled' => true,               // 停用仓不参与分配
        'transfer_cost_per_unit' => 0.5, // 调拨成本估算（元/件）
        'transfer_flat_fee' => 20,       // 调拨固定成本（元/次）
    ],
]
```

未配置元数据的仓库按 `priority=100 / distance_km=0 / enabled=true` 处理，并在 `warnings` 中提示。

### 2.4 构造参数

```php
new WarehouseAllocator([
    'strategy' => 'fifo',        // fifo | priority | available
    'now' => '2026-11-25 12:00:00', // 过期判断与锁定截止时间的基准
    'lock' => true,              // 生成 reserved 锁定计划；false 时只出 planned 计划
    'lock_ttl_seconds' => 900,   // 预留锁定时长
    'allow_partial' => true,     // 默认允许部分满足
]);
```

非法参数（未知策略、负 TTL、非法时间）直接抛 `InvalidArgumentException`。

## 3. 输出契约

顶层结构：

| 键 | 说明 |
| --- | --- |
| `strategy` / `generated_at` | 策略与计划基准时间 |
| `dry_run` / `executed` / `requires_db_transaction` | 固定 `true / false / true`，声明"只出计划" |
| `lock` | `enabled`、`ttl_seconds`、`reserved_until` |
| `input` | 输入行数统计 |
| `allocations` | 分配明细（每条 = 需求 × 批次） |
| `demands` | 每条需求的满足结果 |
| `shortages` | 缺口行与回退建议 |
| `transfers` | 仓间调拨建议（按 from→to 聚合） |
| `lots` | 每个输入批次的用量与跳过原因 |
| `totals` | 请求量 / 分配量 / 缺口量等汇总 |
| `conservation` | 守恒与不超卖校验结果 |
| `warnings` | 数据告警（未配置仓、`reserved > quantity`、目标仓停用等） |

关键行字段：

- `allocations[]`：`seq`、`project_id`、`demand_id`、`material_part`、`lot_id`、`warehouse`、`lot_no`、`quantity`、`unit_cost`、`amount`、`expiry_date`、`warehouse_priority`、`distance_km`、`target_warehouse`、`source`（`target` / `cross_warehouse` / `strategy`）、`status`（`reserved` / `planned`）、`locked`、`reserved_until`、`idempotency_key`（`ALLOC-{demand_id}-{lot_id}`）。
- `demands[]`：`requested`、`allocated`、`shortage`、`status`（`fulfilled` / `partial` / `shortage`）、`partial_blocked`、`allocation_count`。
- `shortages[]`：`requested`、`allocated`、`shortage`、`reason`（`insufficient_available_stock` / `partial_not_allowed`）、`fallbacks[]`（`quality_release` / `procurement` / `transfer_in` / `relax_partial_policy`）。
- `transfers[]`：`from_warehouse`、`to_warehouse`、`quantity`、`distance_km`、`estimated_cost`、`demand_ids`、`lot_ids`、`allocation_seqs`、`reason`、`executed=false`。
- `lots[]`：`available_before`、`allocated`、`available_after`、`expired`、`used`、`skipped_reason`（`expired` / `status:*` / `warehouse_disabled` / `no_available` / `not_needed` / `other_material_part`）。

## 4. 分配算法

### 4.1 候选批次过滤

对每条需求，只保留同时满足下列条件的批次：

1. `material_part` 与需求精确一致；
2. `status === 'available'`（隔离 / 冻结 / 报废不参与）；
3. 未过期：`expiry_date >= 今天`（无有效期视为不过期）；
4. 仓库 `enabled !== false`；
5. 当前剩余可用量 `available > 0`（已扣除前面需求占用）。

### 4.2 需求排队

需求按 `need_date` 升序处理（空值排最后，同日期按输入顺序）。
**先到期的需求先占用库存**，后续需求只能使用剩余量，从机制上避免互相超卖。

### 4.3 批次排序策略（同需求内）

先按"是否目标仓"分组：目标仓批次永远排在其它仓之前；组内再按策略排序。

| 策略 | 主排序 | 次排序（依次） |
| --- | --- | --- |
| `fifo`（默认） | 有效期升序（先到期先出，无有效期排后） | 收货时间升序 → 仓库优先级 → 距离 → 批次 id |
| `priority` | 仓库优先级升序 | 距离升序 → 有效期 → 收货时间 → 批次 id |
| `available` | 当前可用量降序（优先清整批、减少拆行） | 仓库优先级 → 距离 → 有效期 → 收货时间 → 批次 id |

### 4.4 贪心扣减与跨仓拆分

```text
remaining = demand.quantity
for lot in sorted(candidates):
    take = round(min(remaining, lot.remaining_available), 4)
    if take <= 0: continue
    remaining = round(remaining - take, 4)
    record allocation(demand, lot, take)
    lot.remaining_available -= take
shortage = remaining
```

- 每个批次在整张计划内**累计分配量不超过其可用量**；
- 目标仓不足时自动继续取其它仓，同一需求可拆成多条分配明细，并根据来源仓 ≠ 目标仓生成 `transfers` 建议；
- 调拨成本估算：`quantity × transfer_cost_per_unit + transfer_flat_fee`。

### 4.5 缺料回退

- 默认 `allow_partial = true`：能分多少分多少，缺口 = 未满足量，需求状态为 `partial` / `shortage`。
- 需求级 `allow_partial = false`：若整单无法满足，则**不占用任何批次**（`partial_blocked = true`），缺口 = 整单量，`reason = partial_not_allowed`，避免"半单预留"占用其他需求库存。
- 缺口同时给出回退建议：
  - `quality_release`：同物料处于 `quarantine` / `blocked` 的批次可检验放行后回补；
  - `procurement`：缺口转采购 / 询价 / 调整交期；
  - `transfer_in`：由其他仓补货到目标仓；
  - `relax_partial_policy`：仅整单拒单场景，建议放宽 `allow_partial`。

### 4.6 锁定预留

`lock = true`（默认）时，分配行输出：

- `status = reserved`、`locked = true`；
- `reserved_until = now + lock_ttl_seconds`；
- 幂等键 `ALLOC-{demand_id}-{lot_id}`，同一需求与批次只出现一次，重试计划稳定可比对；
- 输入批次的 `reserved` 已计入可用量扣减，计划本身**不再二次扣减**，只输出"待应用"的预留增量。

`lock = false` 时输出 `planned`，只用于报价 / 模拟，不生成落库映射行。

### 4.7 数量精度与守恒

- 所有数量按 `DECIMAL(18,4)` 语义四舍五入 4 位小数，比较时使用 1e-6 容差；
- `conservation.checks` 输出 6 项布尔校验：

| 校验 | 含义 |
| --- | --- |
| `demand_balance` | `Σallocated + Σshortage == Σrequested` |
| `per_demand_balance` | 每条需求 `allocated + shortage == requested` |
| `no_oversell` | 每个批次 `allocated <= available_before` |
| `per_lot_balance` | `available_before - allocated == available_after` |
| `no_negative_stock` | `available_after >= 0` |
| `unique_idempotency` | 分配行幂等键无重复 |

`conservation.balanced` 为以上全部通过。任何一项为 `false` 时，计划不得落库。

## 5. 批次策略小结

| 主题 | 规则 |
| --- | --- |
| 批次 / 有效期 FIFO | 默认 `fifo`：先到期先出（FEFO），有效期相同时按收货时间、批次 id 排序 |
| 过期批次 | `expiry_date < now 的日期` 直接跳过，`lots[].skipped_reason = expired`，不抵扣缺口 |
| 状态 | 仅 `available` 可用；隔离 / 冻结 / 报废跳过，并在缺口回退中给出 `quality_release` 建议 |
| 已预留 | 可用量 = `quantity - reserved`，预留部分不被重复分配 |
| 锁定预留 | 计划输出 `reserved` + TTL + 幂等键；不改变真实 `reserved` 字段 |
| 跨仓拆分 | 需求可跨多个仓库 / 多个批次，逐仓给出调拨建议 |
| 缺料回退 | 部分满足或整单拒绝（`allow_partial=false`），附回退建议 |
| 不超卖 | 批次级、需求级、总量级三重守恒校验 |
| 幂等 | 计划可重复生成；落库以 `idempotency_key` 唯一约束去重 |

## 6. 与数据库模型映射

### 6.1 输入 ← `sc_inventory_lot` / `sc_demand`

| 输入 | 来源列 | 备注 |
| --- | --- | --- |
| `lots[].id` | `sc_inventory_lot.id` | |
| `lots[].material_part` | `sc_inventory_lot.material_part` | |
| `lots[].warehouse` | `sc_inventory_lot.warehouse` | |
| `lots[].lot_no` | `sc_inventory_lot.lot_no` | |
| `lots[].quantity` / `reserved` | 同名列 | 可用量 = 差值 |
| `lots[].unit_cost` | `sc_inventory_lot.unit_cost` | 输出金额，不参与分配排序 |
| `lots[].status` | `sc_inventory_lot.status` | |
| `lots[].received_at` | `created_at`（回退） | 当前表无独立收货时间列 |
| `lots[].expiry_date` | **当前表无此列** | 批次有效期需新增列（如 `expiry_date DATE NULL`）或由外部批次主数据提供；未提供时退化为按 `created_at` 的 FIFO |
| `demands[].id` | `sc_demand.id` | |
| `demands[].material_part` / `quantity` / `need_date` | 同名列 | |
| `demands[].project_id` | `sc_demand.project_id` | 透传到分配行 |

> 有效期数据缺口：`database/016_supply_chain_core.sql` 的 `sc_inventory_lot` 目前没有 `expiry_date`。
> 本批**不改表结构**，调用方可以先从批次主数据 / 外部系统传入；若要表内持久化，需另行评审并新增迁移（不在本批范围）。

### 6.2 输出 → `sc_allocation`（`allocationRows()`）

| 计划字段 | `sc_allocation` 列 |
| --- | --- |
| `project_id` | `project_id` |
| `demand_id` | `demand_id` |
| `lot_id` | `lot_id` |
| `quantity` | `quantity` |
| — | `status = 'reserved'` |
| `idempotency_key` | `idempotency_key`（唯一键 `uk_sc_alloc_idem`） |

```sql
INSERT INTO sc_allocation
  (project_id, demand_id, lot_id, quantity, status, idempotency_key)
VALUES
  (:project_id, :demand_id, :lot_id, :quantity, 'reserved', :idempotency_key);
```

### 6.3 输出 → `sc_inventory_txn`（`reserveTxnRows()`）

| 计划字段 | `sc_inventory_txn` 列 |
| --- | --- |
| `lot_id` | `lot_id` |
| `project_id` | `project_id` |
| — | `txn_type = 'reserve'` |
| `quantity` | `quantity` |
| — | `ref_type = 'allocation'` |
| `demand_id` | `ref_id` |
| `txn-{分配幂等键}` | `idempotency_key`（唯一键 `uk_sc_txn_idem`） |

### 6.4 输出 → `sc_inventory_lot` 预留增量（`lotReserveRows()`）

按批次聚合的 `reserved_delta`，附带安全守卫 SQL：

```sql
UPDATE sc_inventory_lot
   SET reserved = reserved + :delta
 WHERE id = :lot_id
   AND status = 'available'
   AND quantity - reserved >= :delta;
```

影响行数必须为 1；为 0 说明库存快照已变化，必须回滚并重新规划。

### 6.5 缺口 / 调拨建议

- 缺口行字段与 `sc_shortage`（`database/019_shortage.sql`）对齐：`project_id`、`demand_id`、`material_part`、`gap_qty ← shortage`、`source`（建议 `allocation` 或沿用 `mrp`）。
  本类**不写** `sc_shortage`，是否落库由调用方决定。
- 调拨建议只存在于计划中；当前数据库没有调拨单表，真正的仓间调拨需要另行建模（调拨单 / 出入库流水），不在本类范围。

## 7. 事务边界

规划与落库严格分离：

1. **规划阶段（本类）**：基于只读快照生成计划，可重复、可审计、无副作用。
2. **落库阶段（调用方，单个事务）**：

```text
BEGIN;
  -- 1) 锁定批次行：按 lot_id 升序，避免与其他分配事务死锁
  SELECT id, quantity, reserved, status
    FROM sc_inventory_lot
   WHERE id IN (:lot_ids)
   ORDER BY id ASC
   FOR UPDATE;

  -- 2) 逐批校验并更新（守卫条件防止并发超卖）
  UPDATE sc_inventory_lot
     SET reserved = reserved + :delta
   WHERE id = :lot_id AND status = 'available' AND quantity - reserved >= :delta;
  -- 影响行数 != 1 → ROLLBACK，重新 plan

  -- 3) 写分配明细（幂等键唯一约束去重；键冲突视为已应用）
  INSERT INTO sc_allocation (...) VALUES (...);

  -- 4) 写预留流水
  INSERT INTO sc_inventory_txn (...) VALUES (...);

  -- 5) 可选：项目事件 / outbox，与库存变更同事务提交
COMMIT;
```

边界规则：

- **一个需求的全部库存变更必须在同一事务内**，不允许"先扣一半、再扣一半"分事务提交；
- 事务内只做行锁 + 短写，不做远程调用 / 文件 IO，控制事务时长；
- 任何一步失败（守卫失败、唯一键异常、行数不符）→ 整个事务回滚，然后重新生成计划；
- 幂等键 `ALLOC-{demand}-{lot}` / `txn-{key}` 保证重试不会重复预留；
- 释放 / 取消预留走状态变更（`sc_allocation.status = released` + 回减 `reserved`），**不物理删除**；数据库删除仍须按 `docs/DATABASE-DELETE-POLICY.md` 人工确认，本类不产生任何删除动作；
- 调拨建议的执行（调出仓扣减、调入仓增加、在途）属于另一组单据和事务，本类只给建议，不执行。

## 8. 使用示例

```php
$allocator = new WarehouseAllocator([
    'strategy' => 'fifo',
    'now' => '2026-11-25 12:00:00',
]);

$plan = $allocator->plan(
    [
        ['id' => 11, 'project_id' => 7, 'material_part' => 'TE-170364-1', 'quantity' => 150, 'warehouse' => 'WH-SZ'],
    ],
    [
        ['id' => 101, 'material_part' => 'TE-170364-1', 'warehouse' => 'WH-SZ', 'lot_no' => 'SZ-01',
         'quantity' => 60, 'reserved' => 0, 'expiry_date' => '2027-01-31', 'received_at' => '2026-03-01'],
        ['id' => 102, 'material_part' => 'TE-170364-1', 'warehouse' => 'WH-GZ', 'lot_no' => 'GZ-01',
         'quantity' => 100, 'reserved' => 0, 'expiry_date' => '2026-12-31', 'received_at' => '2026-05-01'],
    ],
    [
        'WH-SZ' => ['priority' => 1, 'distance_km' => 10,  'transfer_cost_per_unit' => 0.5, 'transfer_flat_fee' => 20],
        'WH-GZ' => ['priority' => 2, 'distance_km' => 120, 'transfer_cost_per_unit' => 0.5, 'transfer_flat_fee' => 20],
    ]
);

// 结果要点：
// allocations: 60 @ WH-SZ（target）+ 90 @ WH-GZ（cross_warehouse）
// transfers:   WH-GZ → WH-SZ 90 件，距离 120km，估算成本 65 元
// shortage:    0；conservation.balanced = true
// executed:    false（仅计划）

$allocationRows = $allocator->allocationRows($plan); // sc_allocation 待插入行
$txnRows        = $allocator->reserveTxnRows($plan); // sc_inventory_txn reserve 行
$lotRows        = $allocator->lotReserveRows($plan); // sc_inventory_lot 预留增量 + 守卫 SQL
// 以上均为"待应用"数据；由调用方按第 7 节事务边界落库。
```

## 9. 测试与验收

```bash
php -l material/platform/app/Data/WarehouseAllocator.php
php -l material/platform/tests/warehouse-allocator.php
php material/platform/tests/warehouse-allocator.php
```

当前结果：**57 PASS / 0 FAIL**（`error_reporting=E_ALL` 下无告警），覆盖：

| 场景 | 验证点 |
| --- | --- |
| 单仓 | 分配数量、锁定预留、整单满足、无调拨、守恒、只出计划 |
| 多仓拆分 | 目标仓优先、跨仓补足、调拨建议与成本、无缺口 |
| 批次 FIFO | 有效期先到期先出、同策略拆到次早批次、收货时间 FIFO |
| 过期跳过 | 过期批次不分配、标记 `expired`、不抵扣缺口 |
| 缺料回退 | 跨仓回退、缺口计算、调拨建议、`procurement` 建议、部分满足守恒 |
| 状态过滤 | 隔离批次跳过、不抵扣缺口 |
| 优先级 / 距离 | 仓库优先级排序、同优先级按距离排序 |
| 可用量优先 | 先取大批次、不足再取小批次 |
| 不超卖 | 预留占用后的余量分配、缺口 8、批次账实一致 |
| 超量拒绝 | 整单不满足时不部分占用、缺口为整单量、放宽策略建议、仍守恒 |
| 输入校验 | 未知策略、重复批次 id、非正需求、负库存、非法状态、缺物料编码 |
| 需求竞争 | 按 `need_date` 排序、先到期先满足、总量守恒 |
| 落库映射 | 锁定 TTL、幂等键、`sc_allocation` / `sc_inventory_txn` / `sc_inventory_lot` 映射与守卫 SQL |
| 只读边界 | 领域类源码不含数据库调用、计划不执行库存变更 |

## 10. 已知限制与后续

1. **有效期字段缺口**：`sc_inventory_lot` 无 `expiry_date` 列，需外部传入或后续迁移补列（本批不改表）。
2. **不做项目隔离**：`project_id` 只透传，项目专属库存的过滤由调用方在输入侧完成。
3. **不处理在途 / 采购单 / 预测**：输入只有现有可用库存；在途、MRP 计划量、安全库存需要上游合并后再传入。
4. **无单位换算**：同一物料默认单位一致；多单位场景需调用方换算为基本单位。
5. **调拨成本为估算**：按仓库配置的单价 + 固定费计算，不是实际运费。
6. **未接入 Router / API / UI**：本批只交付领域类 + 测试 + 文档；页面、API、定时任务接入为后续独立变更。
7. **性能**：每条需求对批次排序为 `O(L log L)`；超大仓库（数万批次）建议在输入侧按 `material_part` 预分组。
8. **无数据库删除**：本类不产生删除动作；任何数据清理按 `docs/DATABASE-DELETE-POLICY.md` 走人工确认流程。

## 11. 变更记录

| 日期 | 版本 | 内容 |
| --- | --- | --- |
| 2026-11-25 | v1.0 | 新增 `WarehouseAllocator` 领域类、57 PASS 测试、本文档；无数据库结构变更、无删除操作 |
