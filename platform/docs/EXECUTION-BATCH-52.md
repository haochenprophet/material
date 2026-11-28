# 最优执行方案 · 第五十二批（2026-11-28）

## 本批目标

把物流 webhook 签名从「只签 body」升级为「签 timestamp + nonce + body」，防止头部替换。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| signV2 | DONE | HMAC(secret, ts + "." + nonce + "." + body) |
| verifyV2 | DONE | 常量时间比较 |
| 路由优先 v2 | DONE | 有 `X-Logistics-Signature-V2` 时用 v2 |
| v1 兼容 | DONE | 无 v2 时仍走 body 签名 |
| 防重放 | DONE | 保留 timestamp/nonce 校验 |

## 请求头

```text
X-Logistics-Signature-V2: sha256=...
X-Logistics-Timestamp: <unix>
X-Logistics-Nonce: <unique>
```

## 验收

```text
shipment-tracking：9 PASS / 0 FAIL
verify：1,138 PASS
release：READY
```

新增覆盖：

- v2 签名覆盖 timestamp/nonce；
- nonce 不一致拒绝。

## 边界

- v1 仍可用；
- 未强制 v2（下一批可配置强制）；
- 无迁移。

## 下一批

- 可配置强制 v2；
- 仓库/批次分配；
- 继续 1000 条清单。
