# 最优执行方案 · 第四十批（2026-11-28）

## 本批目标

给真实 `material` 表增加创建入口，避免只能通过旧 `sc_material` 表单写空表。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 真实物料创建 | DONE | `PdoCanonicalMaterialRepository::create()` |
| 页面表单 | DONE | `/materials` 新增「新增真实物料」 |
| 路由 | DONE | POST `/materials/canonical/create` |
| 权限/CSRF | DONE | listing.create + CSRF |
| 唯一性 | DONE | 同料号拒绝 |
| 审计 | DONE | `material.canonical.create` |

## 字段

```text
part_number / name / category_key / lifecycle_status / description
uuid / code 自动生成
uom_id=1、created_by=当前用户
```

## 验收

```text
canonical-materials：5 PASS / 0 FAIL
/materials 页面：200，有创建表单
verify：1,138 PASS
release：READY
```

## 边界

- 只创建 material，不自动创建 listing；
- sc_material 旧表单保留，后续合并；
- 不接品牌/品类关联校验；
- 无迁移。

## 下一批

- 创建物料时同步 listing；
- 合并旧 sc_material 入口；
- 继续 1000 条清单。
