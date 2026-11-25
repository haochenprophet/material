# 迁移幂等账本（AUT-2206）

`MigrationLedger`：

- `schema_migrations` 版本表；
- SHA-256 校验和；
- 已应用幂等跳过；
- 校验和漂移拒绝；
- 事务执行与失败回滚；
- 失败不记账；
- 增量迁移；
- 空版本/SQL 拒绝。

边界：不替代现有 MigrationRunner；迁移文件仍禁止 DROP/删除，生产需备份与人工确认。

测试：`tests/migration-ledger.php` 12 PASS。
