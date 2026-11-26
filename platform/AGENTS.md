# 项目规则

## 数据库删除必须人工确认

- 所有数据库删除操作默认需要**人工确认**，不得自动执行。
- 包括：`DELETE`、`TRUNCATE`、`DROP`、`ALTER TABLE ... DROP`、外键 `ON DELETE CASCADE` 引发的删除、数据清理/重置/种子脚本删除、批量 ORM 删除。
- 删除前必须提供：目标库表、WHERE 条件、影响行数、备份路径、SQL、回滚方案，并等待用户明确确认。
- 未确认时保持默认拒绝；禁止用“任务队列/自动化”绕过确认。
- 详情：`docs/DATABASE-DELETE-POLICY.md`。

# 团队启动

子 Agent 不得自动启动全团队；根 Agent 的启动协议见工作区根目录 AGENTS.md 与 docs/AGENT-TEAM-BOOT.md。
