# 故障演练（AUT-216）

## 命令

```powershell
php platform/bin/failure-drill.php
```

只读检查：

- PHP/版本
- 数据库连通与对象数
- Outbox failed 数量
- Inbox processing 数量
- 备份目录/最新备份年龄
- 磁盘可用空间

输出：

```text
ok / failed / warnings / checks
notes=read-only drill; no mutation/delete
```

## 演练建议

1. 每周运行一次；
2. 模拟备份缺失、outbox failed、磁盘不足；
3. 按 Runbook 恢复；
4. 演练记录进入运维日志；
5. 不执行破坏性命令。

测试：`tests/failure-drill.php` 8 PASS。
