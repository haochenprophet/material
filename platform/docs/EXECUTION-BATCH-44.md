# 最优执行方案 · 第四十四批（2026-11-28）

## 本批目标

在运营审核队列中把待审 listing 关联回真实物料库。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| pending 返回 material_id | DONE | `PdoListingReview::pending()` |
| 审核页物料链接 | DONE | MPN 可点击 `/materials?q=料号` |
| 列名 | DONE | 「MPN / 物料」 |

## 验收

```text
listing-review：11 PASS / 0 FAIL
/admin/listings 页面：200
verify：1,138 PASS
release：READY
```

## 边界

- 只读链回物料库，不修改审核动作；
- 审核仍只改 listing.status；
- 无迁移。

## 下一批

- 审核任务通知；
- 仓库/批次分配；
- 继续 1000 条清单。
