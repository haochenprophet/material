# 多仓库存（M06 多仓库存）

> 队列：Batch #22 · M06 多仓库存
> API：`/api/v1/inventory`（4 个路由）
> 迁移：`database/082_multi_warehouse_inventory.sql`（仅新增，幂等）
> 测试：`tests/batch22-multi-warehouse.php`

## 1. 目标与边界

多仓库存承接「多仓余额 → 汇总 → 跨仓分配（预留）」链路：

- 可用量 `available = on_hand − reserved`；
- 分配顺序：指定仓库优先 → 可用量降序，逐仓预留直到满足需求；
- 库存不足时先**补偿释放**已预留部分，再返回 `409 procurement_conflict`，绝不留半占用；
- 每次预留写 append-only 库存流水（`type=reserve`），`dedupe_key` 幂等；
- 余额更新使用 `version` 乐观锁；流水 `txn_no` 唯一；不删除任何库存数据。

## 2. 数据表

### `sc_multi_warehouse_balance`

| 字段 | 说明 |
|---|---|
| `warehouse_code` / `warehouse_name` | 仓库编码（`WH-` 前缀）与名称 |
| `sku` | 物料编码/SKU |
| `on_hand` / `reserved` / `safety_stock` | 在库 / 已预留 / 安全库存 |
| `version` | 乐观锁版本 |
| 唯一键 | `uk_sc_multi_warehouse_balance(warehouse_code, sku)` |

### `sc_multi_warehouse_txn`

append-only：`txn_no`（唯一）、`warehouse_code`、`sku`、`type`（in/out/reserve/release/transfer）、
`qty`、`note`、`dedupe_key`（唯一幂等）、`created_at`。

### 索引

- `idx_sc_multi_warehouse_balance_cursor(id)` 支撑 keyset 游标；
- `idx_sc_multi_warehouse_balance_sku(sku, id)`、`...(warehouse_code, id)`；
- `idx_sc_multi_warehouse_txn_cursor(id)`、`...(warehouse_code, sku, id)`、`...(type, id)`。

## 3. API 契约（4 个路由）

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/inventory/warehouses` | 仓库列表（有余额的仓） |
| GET | `/api/v1/inventory/balances` | 多仓余额列表：`warehouse_code/sku/q/cursor/limit` |
| GET | `/api/v1/inventory/summary` | 汇总：仓数 / SKU 数 / 在库 / 预留 / 可用合计 + 按仓分布 |
| POST | `/api/v1/inventory/allocate` | 跨仓分配（预留）；`sku` + `qty[+preferred_warehouses]` |

错误码：`invalid_request(422)`、`procurement_not_found(404)`、`procurement_conflict(409)`、
`procurement_unavailable(503)`、`route_not_found(404)`、`method_not_allowed(405)`、`AUTH_ERROR(401)`。
分配成功返回 `lines`（逐仓明细）与 `txn`（库存流水）。

鉴权与限流由 `Api` 层 `ApiAuth + ApiRateLimiter` 统一处理。

### 表未就绪降级

`061+` 迁移未执行、`sc_multi_warehouse_balance` 不存在时，所有 GET 路由返回 **200 空数据**
（`items=[]`、汇总全 0、`notice`），**不返回 503**；分配接口写库失败返回结构化 503/4xx。

## 4. 算法与补偿

```text
candidates = balances[sku] 且 available > 0
sort: preferred_warehouses 顺序优先 → available 降序
for each: take = min(remaining, available); reserve(take); append line
if remaining > 0: for each reserved line: release(take); throw 409（库存不足）
```

- 预留使用 `UPDATE ... SET reserved=reserved+? WHERE id=? AND version=?` 乐观锁；
- 补偿使用 `release` 反向更新（只改 reserved，不删除行）；
- 流水写入失败不回滚预留（预留是有效业务事实），响应中 `txn=null` 便于审计。

## 5. 安全与数据保留

- 仅新增表与行，不使用 `DELETE/TRUNCATE/DROP/ALTER ... DROP`，不建 `ON DELETE CASCADE`；
- 库存余额与流水保留 3 年（审计），任何清理需人工确认（见 `docs/DATABASE-DELETE-POLICY.md`）；
- 不写入任何密钥；外部发送 dry-run。
