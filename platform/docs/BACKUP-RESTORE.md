# 备份与恢复（AUT-214）

## 创建备份

```powershell
$env:DB_USER='patent'; $env:DB_PASS='***'; $env:DB_NAME='mats_platform_next2'
php platform/bin/backup-create.php
```

输出：

```text
storage/backups/mats_backup_<timestamp>.sql
storage/backups/mats_backup_<timestamp>.json
storage/backups/latest.txt
```

- `mysqldump --single-transaction --routines --events`
- 生成数据库 SHA-256、大小
- 生成 `app/` 文件哈希清单
- 备份过程只读，不删除任何数据

## 恢复

恢复会覆盖数据库，属于破坏性操作：

1. 先展示目标库、备份文件、大小、SHA-256；
2. 人工确认；
3. 在隔离库演练恢复；
4. 再切换生产；
5. 不在未确认时执行 `mysql < backup.sql` 或任何 DROP/TRUNCATE。

## 边界

- 当前备份落本机；生产需对象存储/异地副本。
- 未加密；敏感数据备份需 SecretBox/KMS 加密。
- 恢复不自动执行。
