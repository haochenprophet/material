# 最优执行方案 · 第二十七批（2026-11-28）

## 本批目标

让库存预占与支付消耗落到 `stock_balance` 账本，而不仅是 listing 数量。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 预占账本 | DONE | 下单时 `stock_balance.reserved += qty`（行存在时） |
| 支付消耗 | DONE | 支付成功后 `on_hand -= qty`、`reserved -= qty`；reservation=consumed |
| 取消释放 | DONE | 取消时 reservation=released，reserved 回滚 |
| 幂等 | DONE | 重复下单/支付不重复记账 |

## 验收

```text
commercial-order：17 PASS / 0 FAIL
verify.php：   1,138 PASS / 0 FAIL
release-check：   READY
```

新增覆盖：

- 支付消耗库存（on_hand 10→8，reserved 2→0）。

## 边界

- 只有存在 `stock_balance` 行时才记账；
- listing 数量仍是展示/超卖校验来源；
- 仓库/批次级分配仍待接；
- 无迁移。

## 下一批

- 仓库/批次分配；
- 供应商绩效；
- 继续 1000 条清单。
