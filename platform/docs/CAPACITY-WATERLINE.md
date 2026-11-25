# 容量水位（AUT-217）

命令：

```powershell
php platform/bin/capacity-report.php
```

只读检查：

- 磁盘使用率（85% warn / 95% critical）
- 数据库大小与表数量
- MySQL 最大连接数
- Top 5 大表
- 估算行数
- PHP 内存限制与峰值

当前快照：

```text
磁盘：87.3% warn
数据库：约 21MB
PHP 内存：128M warn
critical：0
```

不执行任何写入/删除。测试：`tests/capacity-report.php` 8 PASS。
