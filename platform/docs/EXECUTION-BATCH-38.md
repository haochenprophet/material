# 最优执行方案 · 第三十八批（2026-11-28）

## 本批目标

让 `/materials` 看到真实 `material` 表（199 条），不再只看到空的 `sc_material`。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 真实物料库 | DONE | `PdoCanonicalMaterialRepository` 只读查询 material |
| 页面区块 | DONE | `/materials` 新增「平台真实物料库」 |
| 汇总 | DONE | 总数/已上架/有规格书/缺规格书 |
| 商品入口 | DONE | 有 listing 时链接 `/p/{listing_id}` |
| 搜索 | DONE | 复用页面 `q` 过滤料号/名称 |

## 验收

```text
canonical-materials：3 PASS / 0 FAIL
/materials 页面：200，渲染 100 条真实物料
verify：1,138 PASS
release：READY
```

## 边界

- sc_material 表单仍保留；真实 material 只读；
- 数据上限 100 条/页；
- 规格书状态来自 material.datasheet_status，不等于文件中心关联；
- 无迁移。

## 下一批

- 统一 material/sc_material 写入口；
- 规格书覆盖率统计；
- 继续 1000 条清单。
