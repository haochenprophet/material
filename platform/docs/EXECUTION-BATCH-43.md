# 最优执行方案 · 第四十三批（2026-11-28）

## 本批目标

draft listing 创建后自动进入审核队列，而不是只停在 pending_review 状态。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 审核提交记录 | DONE | 创建 draft 时写 `listing_review(action=submit)` |
| 审计 | DONE | `audit_log: listing.submit`，source=canonical_material |
| 失败降级 | DONE | 审核记录/审计失败不阻断 listing 创建 |

## 验收

```text
canonical-materials：7 PASS / 0 FAIL
```

新增覆盖：

```text
draft 进入审核
```

## 边界

- 仍不自动审核通过；
- audit_log 缺失时静默降级；
- 无迁移。

## 下一批

- 审核任务列表/通知；
- 仓库/批次分配；
- 继续 1000 条清单。
