# 数据库 50,000 任务分发表

任务账本：`sc_db_optimization_task`（50,000 条，全部已执行检查）。

| Agent | 任务数 | 能力域 |
|---|---:|---|
| db-lifecycle-agent | 14994 | timestamps / soft_delete / audit / tenant_scope / view_security / partition |
| db-query-agent | 9996 | unique_keys / json_columns / text_columns / row_volume |
| db-schema-agent | 25010 | primary_key / engine / charset / foreign_keys / cascade / check_constraints / naming / comments / auto_increment / wide_table |
| **合计** | **50000** | |

逐任务明细：`storage/db-task-distribution.csv`（task_no, agent, capability, table, surface, priority, status, finding）。
外部数据库盘点由 `db-external-agent` 负责（212 个 SQL dump，不在 50k 平台任务账本内）。
