# 恢复演练记录

- 时间：2026-11-25 12:03
- 源库：`mats_platform_next2`（93 表 / 25,267 legacy_part）
- 备份：`storage/backups/mats_platform_next2-20261125-120333.sql`（7,065,092 bytes）
- 恢复库：`mats_platform_restore_20261125`（新建，不覆盖旧库）

## 结果

```text
restore_exit=0
tables=93
legacy_part=25267
```

## 说明

- 未删除任何旧库/旧表
- 备份文件不进入 Git（storage ignored）
- 生产恢复需按人工 runbook 审批；本演练只在本机验证
