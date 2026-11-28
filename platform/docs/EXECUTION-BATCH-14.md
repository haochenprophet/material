# 最优执行方案 · 第十四批（2026-11-28）

## 本批目标

补齐文件关联的可撤销能力，避免错误关联只能靠数据库处理。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 文件关联撤销 | DONE | 文件预览页「关联对象」每行增加「撤销关联」；POST `/files/unlink` |
| 权限 | DONE | 仅文件所有者；CSRF；非所有者拒绝 |
| 软移除 | DONE | 调用 `PdoFileRepository::unlinkObject()`，只写 `unlinked_at`，不删除文件/对象 |
| 审计 | DONE | `file.unlink` 记录文件、对象类型/ID、移除条数 |

## 验收

```text
file-management：    80 PASS / 0 FAIL
file-management-e2e：111 PASS / 0 FAIL
```

## 边界

- 撤销关联不删除文件和业务对象；
- 管理员当前不代撤销，需所有者操作；
- 历史关联不自动清理；
- 无迁移。

## 下一批

- 质检规格书验真；
- 发票 additive schema；
- 供应商绩效接质量/交付；
- 继续 1000 条清单。
