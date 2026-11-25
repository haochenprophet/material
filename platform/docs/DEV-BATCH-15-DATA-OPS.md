# DEV Batch 15：数据 / BI / 运维领域验收

## 已落地
- `verify.php` 404 PASS
- `release-check.php` 57 READY
- `healthcheck.php` manifest/DB/storage/HTTP
- snapshot + manifest SHA-256
- 每日备份/DB 备份/恢复演练（历史运维）
- DB live 表数校验、迁移增量校验
- 发布标签/版本/manifest 文件清单

## 证据
- verify/release/healthcheck 全绿
- 本地 DB 116 表，迁移 20 个增量
- `storage/backups` 保留备份

## 边界
- 未接 Prometheus/集中日志/真实远程备份。
