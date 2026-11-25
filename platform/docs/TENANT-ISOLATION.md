# 租户隔离（AUT-125）

`TenantGuard`：

- 绑定当前租户；
- `assert()` 同租户通过、跨租户拒绝；
- `scope()` 行级过滤；
- `guardSql()` 自动追加 `tenant_id = ?`；
- `withTenant()` 传递租户上下文；
- 未绑定/非法租户拒绝。

## 使用

```php
$g = new TenantGuard();
$g->bind($enterpriseId);
[$sql, $params] = $g->guardSql('SELECT * FROM orders WHERE status=?');
```

## 边界

- 应用层强制隔离；数据库行级安全（RLS）尚未启用。
- 所有仓储查询必须接入 guard；当前为基线组件。
- 不替代审计/权限策略。

测试：`tests/tenant-guard.php` 12 PASS。
