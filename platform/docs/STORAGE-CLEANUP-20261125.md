# Storage / Database 清理评估与执行（2026-11-25）

## 1. 执行结果

| 项目 | 清理前 | 清理后 |
|---|---:|---:|
| `platform/storage` 文件总量 | 约 514 MB | **239.45 MB** |
| 文件数量 | 约 11,800 | **11,341** |
| 平台测试库 | 3 个 | **0 个**（当前库/旧库保留） |
| C: 可用空间 | 6.85 GB | **7.05 GB** |

本次释放约 **299 MB**：

```text
文件删除：274.58 MB
数据库删除：24.67 MB
```

## 2. 逐项评估

| 项目 | 处理 | 原因 |
|---|---|---|
| `chrome-qa*` 8 个目录 | **删除，约 80.15 MB** | 浏览器自动化临时 profile/cache，可重建 |
| `migration-test-*` 196 个目录 | **删除，约 0.05 MB** | 迁移测试临时文件，可重跑生成 |
| `backups` 中 15 份旧迁移备份 | **删除，约 184.45 MB** | 逐步迁移备份，保留最新3份即可回滚 |
| `logs/reputation-server.log.err` | **删除，约 9.92 MB** | 旧服务日志；`error.log` 保留 |
| `uploads-test` | **删除，约 0.02 MB** | 测试上传文件 |
| `dev.sqlite` | **删除，12 KB** | 临时 SQLite 开发库 |
| `backups` 最新3份 | **保留，41.12 MB** | 当前清理/测试库/回滚基线 |
| `preview` 195 个 | **保留，32.81 MB** | 多篇文档引用这些截图 |
| `qa-tools` | **保留，149.56 MB** | QA 工具依赖，非业务数据；当前测试仍使用 |
| `hardware-learning-import.sql` | **保留，14.94 MB** | 一次性导入源，未确认可删 |
| `uploads` | **保留** | 业务上传文件 |
| `checkpoints` / `e2e` | **保留，约 0.74 MB** | 发布检查点/E2E 结果 |
| `mats_platform_next2` | **保留，21.33 MB / 119 对象** | 当前平台库 |
| `mats_platform_next` | **保留，1.84 MB** | 旧平台库，按保守策略不删 |

## 3. 已删除的测试数据库

删除前已备份：

```text
platform/storage/backups/platform_test_dbs_before_cleanup_20261125.sql
```

已 DROP：

```text
mats_platform_restore_20261125
mats_platform_rebuild_20261125
mats_platform_test_20261124
```

保留：

```text
mats_platform_next2   当前
mats_platform_next    旧库
mats                  旧库
materiel             旧库
其他业务库            未触碰
```

## 4. 保留的3份备份

```text
platform_test_dbs_before_cleanup_20261125.sql
mats_platform_next2_before_test_data_cleanup_20261125.sql
mats_platform_next2_before_031_20261125.sql
```

## 5. 清理后验证

- `tests/db-live.php`：6 PASS
- `tests/db-optimization.php`：24 PASS
- `tests/a11y.php`：38 PASS
- `tests/database-delete-policy.php`：11 PASS
- `verify.php`：412 PASS
- `release-check.php`：READY

## 6. 未继续删除的项目

- `qa-tools/node_modules` 149.56 MB：当前 QA 脚本依赖，删除会影响可重复验收。
- `preview` 32.81 MB：文档引用多，删除会造成文档截图失效。
- `hardware-learning-import.sql` 14.94 MB：导入源，需确认是否已有完整上游副本。
- 旧数据库 `mats_platform_next`、`mats`、`materiel`：按保守策略保留，未获明确授权不删。
