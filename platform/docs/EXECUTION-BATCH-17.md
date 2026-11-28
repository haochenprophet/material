# 最优执行方案 · 第十七批（2026-11-28）

## 本批目标

把“商品 → 订单 → 支付 → 结算”从单点创建推进到可操作闭环。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| OrderSettlementActionService | DONE | 复用 OrderLifecycleService 执行沙箱支付与结算 |
| 订单沙箱支付 | DONE | `POST /orders/{order_no}/pay`；仅 created/processing 支付单 |
| 订单生成结算 | DONE | `POST /orders/{order_no}/settle`；仅 paid 订单；生成 settlement + settlement_line |
| 状态联动 | DONE | 支付后 sales_order=paid；结算后 completed |
| 权限/CSRF | DONE | pay 需 quote.create；settle 需 settlement.approve |
| 审计 | DONE | `order.sandbox_pay` / `order.settle` |

## 验收

```text
commercial-order：10 PASS / 0 FAIL
```

覆盖：

- 创建订单；
- 创建支付单；
- 幂等；
- 无采购组织拒绝；
- 库存不足拒绝；
- 沙箱支付；
- 订单 paid；
- 结算生成；
- 订单 completed；
- 净额 212.44。

## 边界

- 仍不扣真实库存（CommercialOrderService 只做 listing 数量校验）；
- 支付是沙箱回执，不是真实渠道；
- 结算费率仍是固定 5% 佣金 + 1% 服务费，需接佣金规则；
- 无迁移；
- 下一步接佣金规则与订单库存。

## 下一批

- 佣金规则接入支付/结算；
- 订单库存预占（stock_balance/stock_reservation）；
- RFQ 授标 → 订单；
- 继续 1000 条清单。
