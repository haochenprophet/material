# MySQL 25k 旧库导入 Runbook（预发/人工执行）

## 目标

将 `hardware.sql` 的 25,270 行 Greatwall CIS 导入 `legacy_part`，供 `/category/{slug}/parts` 使用。

## 前置

- MySQL 8.x，目标库已完成 015 迁移
- 源库 `hardware_learning` 已导入 `hardware.sql`
- `DB_USER/DB_PASS/DB_NAME` 只通过环境变量提供
- 目标库**不是** `materiel`，不覆盖旧库

## 步骤

```powershell
$env:DB_USER='...'; $env:DB_PASS='...'
$env:DB_NAME='mats_platform_next2'
$env:HARDWARE_DB='hardware_learning'

# 1. 迁移
mysql ... mats_platform_next2 < platform/database/015_legacy_parts.sql

# 2. 导入（幂等）
php platform/bin/import-legacy-parts.php

# 3. 校验
php platform/bin/legacy-mysql-bench.php
php platform/bin/healthcheck.php
php platform/tests/legacy-parts.php
```

预期：

```text
legacy_part: 25267
13 categories
tables: 93
```

## 回滚

- 只导入新表，不删除旧表；失败可保留现场
- 不 `DROP` 生产表；需要重跑时使用 `ON DUPLICATE KEY UPDATE`
- 数据库备份先执行 `bin/db-backup.php --execute`

## 边界

- 生产导入需人工审批、窗口、备份和复核
- 3 行缺料号/名称的记录不导入
