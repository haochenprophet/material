# CSRF 全量审计（AUT-2108）

`bin/csrf-audit.php` 只读扫描 Router POST 路由：

- POST 路由数；
- 已校验 CSRF 数；
- 缺失路由；
- `/api/` JSON 接口豁免（Bearer/登录态，不走表单 CSRF）。

当前：

```text
POST routes：24
CSRF guarded：24
missing：[]
status：pass
```

测试：`tests/csrf-audit.php` 7 PASS。

边界：JSON API 需独立 Origin/CSRF 策略；审计为静态扫描。
