# 最优执行方案 · 第十八批（2026-11-28）

## 本批目标

把结算从固定 5% 佣金改为真实 `commission_rule` 解析，并保证重复结算幂等。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| CommissionSettlementService | DONE | 按订单/类目/日期解析 commission_rule，生成 settlement + settlement_line |
| 订单结算 | DONE | `OrderSettlementActionService` 改用新服务 |
| 幂等 | DONE | 同一订单已有 settlement_line 时返回已有结算，不重复生成 |
| 财务口径 | DONE | 佣金按规则 + 服务费 1%；规则含 min/max |
| 审计 | DONE | `order.settle` |

## 示例

```text
订单 226.00
rule default 2%，min 1，max 2000
佣金 4.52
服务费 2.26
净额 219.22
```

## 验收

```text
commercial-order：10 PASS / 0 FAIL
verify.php：   1,138 PASS / 0 FAIL
release-check：   READY
```

## 边界

- 卖家类型暂按 `company`；
- 类目从订单行 listing 推导；无类目时命中 default；
- 固定 1% 服务费仍未规则化；
- 无迁移；
- 下一批接库存预占与 RFQ 授标。

## 下一批

- 订单库存预占；
- RFQ 授标 → 订单；
- 发票 additive schema；
- 继续 1000 条清单。
