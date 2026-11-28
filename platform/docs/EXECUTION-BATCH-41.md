# 最优执行方案 · 第四十一批（2026-11-28）

## 本批目标

把真实物料库与卖家上架流程打通，避免复制料号/名称。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 物料预填 | DONE | `/seller/listings/new?part_number=...&title=...` 预填 MPN/标题 |
| 真实物料库上架入口 | DONE | `/materials` 每行「上架」跳提报表单 |
| 无回归 | DONE | 无 query 时仍使用原演示默认值 |

## 验收

```text
/seller/listings/new?part_number=MPN-X&title=Test：200，预填生效
seller-listings：7 PASS
verify：1,138 PASS
release：READY
```

## 边界

- 仅 UI 预填，不自动创建 listing；
- 仍需卖家提交完整价格/库存；
- 无迁移。

## 下一批

- 创建物料时同步 draft listing；
- 仓库/批次分配；
- 继续 1000 条清单。
