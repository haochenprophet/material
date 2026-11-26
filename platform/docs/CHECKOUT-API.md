# 真实下单 API（/api/v1/checkout）

## 请求

```json
{
  "buyer_org_id": 1,
  "buyer_user_id": 2,
  "seller_org_id": 3,
  "warehouse_id": 1,
  "channel": "wechat",
  "idempotency_key": "checkout-1",
  "lines": [
    {"material_id": 1, "qty": 10, "unit_price": 100, "tax_rate": 13}
  ]
}
```

## 行为

- 真实写 `sales_order` / `sales_order_line`；
- 写 `stock_balance.reserved`、`stock_reservation`；
- 写 `payment` created + 幂等键；
- 返回 `order_no` / `payment_no` / `reservations`。

## 鉴权

- 默认 Bearer Token（`API_REQUIRE_TOKEN` 默认开启）；
- `idempotency_key` 重复时返回 duplicate。

## 边界

- 未接真实支付渠道；
- 支付回调使用 `/api/v1/payments/callback`；
- 未提供前端下单页，当前为 API 链路。
