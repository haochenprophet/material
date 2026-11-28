# 最优执行方案 · 第四十六批（2026-11-28）

## 本批目标

给通知 outbox 增加运营可见性与失败重投入口。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 通知队列页 | DONE | `/admin/notifications` 水位 + 最近 50 条 |
| 失败重投 | DONE | POST `/admin/notifications/retry` → `retryFailed()` |
| 状态展示 | DONE | channel/template/recipient/status/attempts/last_error |
| 权限/CSRF | DONE | admin.view + CSRF |

## 验收

```text
/admin/notifications：200，有重投按钮
verify：1,138 PASS
release：READY
```

## 边界

- 页面不直接发信；
- 发送仍由 CLI worker 消费；
- 重投只把 failed 重置为 pending；
- 无迁移。

## 下一批

- 通知 worker 投递演练；
- 仓库/批次分配；
- 继续 1000 条清单。
