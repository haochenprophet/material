# 自动化运行日志

## 入口

```powershell
php platform/bin/auto-validate.php            # verify + queue + legacy
php platform/bin/auto-validate.php --full     # + release-check
php platform/bin/queue-status.php --json      # 机器可读状态
```

日志写入：

```text
platform/storage/logs/automation-YYYYmmdd-His.log
```

## 最近验证

```text
verify: 371 PASS
release-check: 51 READY
legacy-parts: 13 PASS
queue: 50 items（DONE/PENDING/HUMAN）
```

## 慢查询

- `legacy-mysql-bench.php`：p95 12.26ms（25,267 行）
- 索引：`category_key/subcategory_key`、`part_number`、`part_type`
- 生产需开 slow query log 并复测。

## 失败归集

- PENDING 失败：记录到队列/日志，继续下一项
- 无法自动：`HUMAN`，汇总到 `HUMAN-INTERVENTION.md`
- 不伪造成功，不隐藏失败
