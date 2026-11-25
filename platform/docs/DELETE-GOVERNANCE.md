# 删除治理代码化（AUT-2212）

`bin/delete-guard.php` 只读扫描 `database/*.sql`：

- DELETE
- TRUNCATE
- DROP
- ALTER TABLE ... DROP
- ON DELETE CASCADE

输出：

```text
files_scanned / hits / hit_count
policy_exists
status=review_required|pass
requires_human_confirmation=true
notes=read-only; no mutation/delete
```

当前结果：

```text
扫描 57 文件
命中多条 CASCADE/DROP 历史迁移
不自动执行任何删除
```

测试：`tests/delete-guard.php` 8 PASS。
