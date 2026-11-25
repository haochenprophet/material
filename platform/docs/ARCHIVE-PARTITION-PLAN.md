# 分区与归档计划（AUT-036）

## 当前策略

- 只读生成计划，不执行移动/删除。
- 所有 DELETE 仍必须人工确认。
- 大表优先按时间归档；新表可按 `created_at` 分区。

## 可归档表

| 表 | 时间列 | 建议 |
|---|---|---|
| sales_order | created_at | 按年/月归档 |
| payment | created_at | 与订单同期 |
| stock_txn | occurred_at | 按月 |
| sc_project_event | event_at | 按项目/月 |
| integration_outbox | created_at | published 后 7–30 天 |

## 命令

```powershell
php platform/bin/archive-plan.php 2025-01-01
```

输出包含：

```text
total_rows / eligible_rows
archive_table
archive_ddl
move_sql
delete_sql
requires_human_confirmation=true
executed=false
```

## 执行边界

1. 先建归档表；
2. 校验行数/checksum；
3. 人工确认后再 DELETE；
4. 保留回滚/恢复；
5. 分区变更需要在线 DDL/迁移窗口。
