# 最优执行方案 · 第三十九批（2026-11-28）

## 本批目标

在真实物料库中展示文件中心规格书覆盖率，连接材料主数据与文件系统。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 规格书覆盖 | DONE | `PdoCanonicalMaterialRepository::summary()` 统计 linked_datasheet/coverage |
| 页面 | DONE | `/materials` 标题显示「文件覆盖 x%」 |
| 安全降级 | DONE | 文件关联表缺失/异常时 coverage=0，不阻断物料页 |
| 数据诚实 | DONE | `material.datasheet_status` 与文件中心覆盖分开展示 |

## 验收

```text
canonical-materials：3 PASS / 0 FAIL
/materials 页面：200，真实物料 + 覆盖率
verify：1,138 PASS
release：READY
```

## 边界

- 覆盖只统计 `link_role=datasheet` 且 active 的 sc_file；
- 历史 `material_attachment` 不计入；
- 列表不逐行 JOIN 文件表，避免跨表 collation 问题；
- 无迁移。

## 下一批

- 历史规格书回填；
- 统一 material/sc_material 写入口；
- 继续 1000 条清单。
