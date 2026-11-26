# 数据库广义能力优化（50,000 任务）

## 任务账本

`sc_db_optimization_task`：

```text
DBG-000001 … DBG-050000
数据库 / 表 / 能力 / 使用面 / 优先级 / 状态 / 证据 JSON
```

生成维度：

```text
156 张基表 × 20 项能力 × 17 个使用面（截断到 50,000）
```

20 项能力：

```text
主键 / 引擎 / 字符集 / 时间列 / 租户列 / 软删除 / 外键 / CASCADE
宽表 / TEXT / JSON / 唯一键 / CHECK / 注释 / 行量 / 自增 / 命名
视图安全 / 分区 / 审计列
```

17 个使用面：

```text
create/read/update/delete/list/search/export/import/report
async/batch/security/tenant/audit/backup/recovery/aggregate
```

## 执行器

```powershell
php platform/bin/db-capability-seed.php --count=50000
php platform/bin/db-capability-worker.php --limit=50000
```

- 只读检查 `information_schema`；
- 不删除、不改表结构；
- 结果写 `status/finding_json`；
- `done` = 通过；`issue` = 有建议；`skipped` = 不适用。

## 新增能力读模型

- `v_order_lifecycle`：订单/支付/结算合并视图；
- `v_inventory_reservation_summary`：在手/预占/可用/活跃预占汇总。

## 新增索引

```text
payment(status, created_at)
refund(status, created_at)
payout(status, created_at)
payment_callback(process_status, received_at)
reconciliation_item(status, biz_date)
```

## 执行结果（2026-11-26）

```text
50,000 / 50,000 已检查
31,059 done
11,101 issue（按表去重后约 653 个表-能力单元）
```

结果分布与逐任务分发表：

- [DB-TASK-DISTRIBUTION.md](DB-TASK-DISTRIBUTION.md)
- `storage/db-task-distribution.csv`

## 边界

- 50,000 是**能力检查任务单元**，不是 50,000 个独立功能提交；
- 发现项会保留为 `issue`，不会自动做破坏性 DDL；
- 删除/删除索引/CASCADE/CASCADE 清理仍需人工确认；
- 外部数据库 dump（`E:\patent-sys\database` 等）只做只读盘点，不导入生产。

## 2026-11-26 11:20 覆盖补全与约束加固（已执行）

- **账本补全**：`php bin/db-capability-seed.php --missing` 补生成 4,060 个单元（8 张从未审计表 + `store` 缺口 + 新增表），worker 复检后 **54,060 / 54,060 已检查、0 pending、3,180 表-能力单元、11,628 issue 行**（含 3 张审计工具表不参与审计）；
- **执行器**：`php bin/db-schema-apply.php`（幂等；重复执行 applied=[]；变更与回滚 SQL 写入 `sc_db_schema_change`）；
- **实时报告**：`php bin/db-capability-report.php [--all|--markdown]`，直接扫描 live schema，按 (表,能力,发现) 去重，不按 17 个 surface 重复计数；
- **引擎升级**：`DatabaseCapabilityEngine` v2 —— 外键改判“悬空 `*_id` 列”、唯一键识别复合主键、CHECK 仅对金额/数量域要求、命名同时校验列名保留字；
- **已落地约束**：+31 CHECK（总 45）、+14 外键（总 174）、账本 `uk_task_natural`；
- 详细清单与未执行边界见 [DB-OPTIMIZATION-EXECUTION-2026-11-26.md](DB-OPTIMIZATION-EXECUTION-2026-11-26.md)。
