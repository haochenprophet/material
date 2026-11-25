# 备份异地副本（AUT-2220）

`bin/backup-offsite.php`：

- 读取最新本地备份；
- 复制 `.sql` + `.json` 到 `BACKUP_OFFSITE_DIR` 或 `storage/backups/offsite`；
- 逐文件 SHA-256 校验；
- 生成 `offsite-manifest.json`；
- 不删除源备份。

本地结果：

```text
copied: sql + manifest
bytes: 7,232,817
sha256: 已校验
notes: local offsite copy; not a remote object store; no delete
```

边界：当前是本地目录副本，不是真正异地对象存储；生产需 S3/OSS + 跨区域复制。

测试：`tests/offsite-backup.php` 6 PASS。
