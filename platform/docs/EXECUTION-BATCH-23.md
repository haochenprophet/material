# 最优执行方案 · 第二十三批（2026-11-28）

## 本批目标

下单时真实预占 listing 库存，取消时恢复，避免超卖。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| listing 库存预占 | DONE | `PdoSalesOrderRepository` 新增 `reserveListing`，在同一事务扣减 listing.quantity |
| stock_reservation | DONE | 写入 `stock_reservation`（ref_type=order, status=active） |
| 超卖校验 | DONE | `UPDATE ... WHERE quantity>=?`，失败整单回滚 |
| 取消恢复 | DONE | 取消订单后按订单行恢复 listing.quantity；释放 reservation |
| 幂等 | DONE | 重复下单命中 idempotency，不再扣库存 |

## 验收

```text
commercial-order：15 PASS / 0 FAIL
```

新增覆盖：

- listing 库存预占；
- stock_reservation 落库；
- 取消后恢复；
- 超卖拒绝。

## 边界

- 不写 `stock_balance`；
- 预占依据 listing.quantity；
- 已支付/完成订单不自动释放；
- 无迁移。

## 下一批

- RFQ 授标 → 订单；
- 库存与仓库/批次账本对齐；
- 继续 1000 条清单。
