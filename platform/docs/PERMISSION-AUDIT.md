# 权限审计（AUT-2106）

`bin/permission-audit.php` 只读审计：

```text
Router Auth::check 数量
CSRF 校验数量
POST 路由数量
敏感页面保护状态
```

当前：

```text
Auth::check：29
CSRF：47
敏感路由：/analytics /finance /leads /customers
/enterprise/materials /enterprise/followup
```

本轮修复：

- `/analytics` 增加 `Auth::check()`，未登录 403，不再直接暴露 GMV/榜单。

边界：审计是静态检查；完整 RBAC 权限矩阵仍需逐路由授权。

测试：`tests/permission-audit.php` 7 PASS。
