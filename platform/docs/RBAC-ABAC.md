# RBAC + ABAC（AUT-124）

`AccessControl`：

- 角色—权限 RBAC；
- 属性策略 ABAC：同企业、owner、冻结等条件；
- 显式 deny 优先；
- 存在匹配资源策略时，未命中 allow 即拒绝（策略即约束）；
- 支持通配 action/resource；
- 无数据库依赖。

## 示例

```php
$a->grant('seller', ['order.read', 'order.write']);
$a->addPolicy('same-enterprise', 'order.read', 'order',
  fn($s, $r) => ($s['enterprise_id'] ?? 0) === ($r['enterprise_id'] ?? -1));
```

## 边界

- 当前为应用层策略，未接 OPA/Cedar。
- 需与 Auth 会话、enterprise_id 绑定使用。
- 生产应把策略持久化/版本化。

测试：`tests/access-control.php` 11 PASS。
