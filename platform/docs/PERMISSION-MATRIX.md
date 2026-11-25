# 权限矩阵（AUT-2205）

`PermissionMatrixEngine`：

- 角色直接权限；
- 多级继承；
- deny 覆盖；
- 未知角色默认拒绝；
- 角色×权限矩阵；
- 未覆盖权限审计；
- 继承循环拒绝；
- 空角色拒绝。

边界：纯规则矩阵；Router/仓储仍需逐路由接线与测试。

测试：`tests/permission-matrix.php` 14 PASS。
