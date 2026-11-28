# 最优执行方案 · 第四十二批（2026-11-28）

## 本批目标

创建真实物料时可直接生成待审核 draft listing，减少复制录入。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| createDraftListing | DONE | 为已有 material 创建 pending_review listing |
| 表单 | DONE | 增加店铺/仓库/价格/数量；价格>0 时自动建 draft |
| 规则 | DONE | 物料/店铺存在、价格/数量>0 |
| 失败降级 | DONE | 物料创建成功但 listing 失败时明确提示，不丢物料 |
| 审计 | DONE | `material.canonical.create` 带 listing_id |

## 验收

```text
canonical-materials：6 PASS / 0 FAIL
/materials 页面：200
```

## 边界

- draft listing 为 pending_review，不直接上架；
- 不自动过审；
- 无迁移。

## 下一批

- draft 转审核任务；
- 仓库/批次分配；
- 继续 1000 条清单。
