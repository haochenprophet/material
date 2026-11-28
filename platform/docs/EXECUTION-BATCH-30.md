# 最优执行方案 · 第三十批（2026-11-28）

## 本批目标

下单预占时自动建立 `stock_balance` 账本，避免订单有 reservation 但库存账本为空。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 自动建账 | DONE | 无 stock_balance 行时以下单前 listing.quantity 建账 |
| 预占更新 | DONE | 已存在行直接 reserved += qty |
| 并发兜底 | DONE | 插入冲突回退为 UPDATE |
| 支付/取消 | DONE | 已建账后支付扣 on_hand，取消回滚 reserved |

## 验收

```text
rfq-order：7 PASS / 0 FAIL
commercial-order：17 PASS
verify：1,138 PASS
release：READY
```

新增覆盖：

- `stock_balance` 自动建账，reserved=2。

## 边界

- on_hand 初始值来自 listing.quantity，不是独立盘点；
- 仓库/批次细分仍待接；
- 无迁移。

## 下一批

- 仓库/批次分配；
- 价格绩效；
- 继续 1000 条清单。
