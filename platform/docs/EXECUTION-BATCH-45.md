# 最优执行方案 · 第四十五批（2026-11-28）

## 本批目标

审核通过/驳回后通知卖家，减少卖家反复查状态。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 审核通知模板 | DONE | `listing_reviewed` email/sms/inapp |
| 卖家邮箱解析 | DONE | listing.store.org_id → org_member → user.email |
| 入队 | DONE | NotificationQueue，去重键 listing-review:id:status |
| 失败降级 | DONE | 无 seller 邮箱/队列表缺失时不影响审核 |

## 验收

```text
listing-review：12 PASS / 0 FAIL
```

新增覆盖：

- 审核通知模板渲染。

## 边界

- 只入 outbox，不发真实邮件；
- worker 才能投递；
- 通知失败不阻断审核；
- 无迁移。

## 下一批

- 通知 worker 投递验证；
- 仓库/批次分配；
- 继续 1000 条清单。
