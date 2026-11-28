# 最优执行方案 · 第五十一批（2026-11-28）

## 本批目标

给物流 webhook 增加时间窗 + nonce 防重放。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 104 nonce 表 | DONE | `webhook_nonce(provider,nonce)` 唯一 |
| 时间窗 | DONE | 头 `X-Logistics-Timestamp`，±300s |
| nonce 校验 | DONE | 头 `X-Logistics-Nonce`，重放 409 |
| append-only | DONE | 不删除 nonce 记录 |
| 审计 | DONE | 记录 nonce 前缀 |

## 请求头

```text
X-Logistics-Signature: sha256=...
X-Logistics-Timestamp: <unix>
X-Logistics-Nonce: <unique>
```

## 迁移

```text
database/104_webhook_nonce.sql
备份：storage/backups/mats_backup_20261128_201314.json
对象数 207 → 208
```

## 验收

```text
shipment-tracking：8 PASS / 0 FAIL
db：208
verify：1,138 PASS
release：READY
```

## 边界

- 签名不覆盖时间戳/nonce（靠 nonce 防重放）；
- nonce 记录不自动清理（append-only）；
- 无时间同步服务；
- 下一批考虑签名覆盖 timestamp+nonce。

## 下一批

- 签名 v2 覆盖 timestamp/nonce；
- 仓库/批次分配；
- 继续 1000 条清单。
