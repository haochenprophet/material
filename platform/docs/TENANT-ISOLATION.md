# 租户隔离（AUT-2112）

`TenantIsolationEngine`：

- 租户/组织/企业/门店范围解析；
- 行级 `canAccess`；
- 批量过滤；
- 跨租户断言拒绝；
- 未知字段放行（由上层 scope 决定）；
- 缺租户/空 ID 处理。

边界：纯规则引擎；仓储层需在 SQL 中强制 `tenant_id/org_id/enterprise_id` 条件。

测试：`tests/tenant-isolation.php` 12 PASS。
