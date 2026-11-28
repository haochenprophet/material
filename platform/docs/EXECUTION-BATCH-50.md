# 最优执行方案 · 第五十批（2026-11-28）

## 本批目标

开放承运商物流轨迹 webhook，带 HMAC 签名，不引入未认证写入口。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| HMAC 校验 | DONE | `LogisticsWebhookVerifier`，`X-Logistics-Signature: sha256=...` |
| 常量时间比较 | DONE | hash_equals |
| 未配置拒绝 | DONE | 无 `LOGISTICS_WEBHOOK_SECRET` → 503 |
| 非法签名 | DONE | 401 |
| 轨迹写入 | DONE | 复用 ShipmentTrackingService(source=carrier) |
| 审计 | DONE | `logistics.webhook` |

## 接口

```text
POST /webhooks/logistics
X-Logistics-Signature: sha256=<hmac>
Body: {"order_no":"SO-...","status":"in_transit","note":"..."}
```

## 配置

```text
LOGISTICS_WEBHOOK_SECRET=<随机长串>
```

未配置时端点拒绝服务，不会裸写轨迹。

## 验收

```text
shipment-tracking：5 PASS / 0 FAIL
未配置端点：503 webhook_not_configured
verify：1,138 PASS
release：READY
```

## 边界

- 无时间戳/nonce 防重放（下一批）；
- 轨迹仍 append-only；
- 不接真实承运商协议；
- 无迁移。

## 下一批

- 时间戳/nonce 防重放；
- 仓库/批次分配；
- 继续 1000 条清单。
