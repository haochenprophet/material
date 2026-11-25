# 数据库删除人工确认规则

## 1. 规则

**所有数据库删除操作都是需要人工确认动作。默认拒绝，未经确认不得执行。**

## 2. 适用范围

包括但不限于：

- `DELETE FROM ...`
- `TRUNCATE TABLE ...`
- `DROP TABLE / DATABASE / VIEW / EVENT / INDEX / USER`
- `ALTER TABLE ... DROP COLUMN / DROP INDEX / DROP FOREIGN KEY`
- 外键 `ON DELETE CASCADE` 引发的级联删除
- 数据清理、演示数据清理、种子重置、测试数据删除脚本
- ORM/Repository 的批量删除、按条件删除
- 通过 `mysql`、PHP、脚本、运维工具执行的上述语句

> 查询（SELECT）、备份、只读审计、导出不在此限制内，但导出文件若包含敏感数据需另行处理。

## 3. 执行前必须完成

1. **确认目标**：数据库名、表名、WHERE 条件、是否为生产库。
2. **评估影响**：预计删除行数、关联级联范围、是否影响在途交易。
3. **备份**：生成可恢复备份，记录路径与校验结果。
4. **展示**：向用户展示精确 SQL、影响范围、回滚方案。
5. **人工确认**：等待用户明确确认；未确认视为拒绝。
6. **执行**：仅执行确认范围，使用事务/条件限制；禁止扩大范围。
7. **复核**：执行后核对行数、关联数据、业务页面/测试；记录结果。

## 4. 禁止事项

- 禁止把“批量任务/自动化/队列”当作删除授权。
- 禁止用 `SET FOREIGN_KEY_CHECKS=0` 绕过约束删除。
- 禁止无 WHERE 的全表删除。
- 禁止在未备份、未确认的情况下执行 `TRUNCATE`/`DROP`。
- 禁止用备份文件覆盖或删除生产数据来“回滚”。

## 5. 工具

只读检查工具：

```powershell
php platform/bin/db-delete-guard.php --sql="DELETE FROM sc_project WHERE id=1"
php platform/bin/db-delete-guard.php --file=path/to/cleanup.sql
```

该工具**不执行 SQL**，只返回 `BLOCKED / REQUIRES_HUMAN_CONFIRMATION`；任何删除仍需用户确认。

## 6. 本次清理的说明

已执行的 `mats_platform_next2` 测试数据清理由用户明确要求，清理前已备份：

```text
platform/storage/backups/mats_platform_next2_before_test_data_cleanup_20261125.sql
```

该次清理不构成对未来删除的预先授权。
