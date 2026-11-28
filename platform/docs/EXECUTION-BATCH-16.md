# 最优执行方案 · 第十六批（2026-11-28）

## 本批目标

打通“商品 → 订单 → 支付单”最小商业闭环，不再是纯演示按钮。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| CommercialOrderService | DONE | 按 listing 创建 `sales_order` + `sales_order_line` + `payment(created)` |
| 商品详情立即下单 | DONE | `/p/{id}` 增加「立即下单」；CSRF、幂等键、库存校验 |
| 订单创建路由 | DONE | POST `/buyer/orders/create`；`quote.create` 权限 |
| 采购组织校验 | DONE | 无 org/enterprise 归属时拒绝并提示，不伪造买家 |
| 幂等 | DONE | 同一 idempotency_key 不重复下单/支付 |
| 审计 | DONE | `commerce.order.create` |

## 商业链路

```text
listing → sales_order(pending_payment) → payment(created)
→ 订单详情显示真实订单/支付单
```

不直接标记支付成功；支付/结算仍需真实动作推进。

## 验收

```text
commercial-order：6 PASS / 0 FAIL
catalog-detail： 8 PASS / 0 FAIL
a11y：          92 PASS / 0 FAIL
商品详情渲染：   200，含立即下单
```

## 边界

- 不依赖 stock_balance，不自动扣库存；
- 支付单状态 created，不伪造 captured；
- 无采购组织时明确拒绝；
- 无迁移；
- 下一步把订单 → 支付成功 → 结算串起来。

## 下一批

- 订单支付动作（sandbox）与订单状态联动；
- 结算生成/对账；
- RFQ 授标 → 订单；
- 继续 1000 条清单。
