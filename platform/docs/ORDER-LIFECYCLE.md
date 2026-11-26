# 订单真实数据链路（OrderLifecycleService）

## 链路

```text
placeOrder
  → 校验订单行/金额
  → 库存行锁 + 可用量校验
  → stock_balance.reserved += qty
  → stock_reservation active
  → sales_order + sales_order_line
  → payment created + idempotency_key
pay
  → payment succeeded
  → sales_order paid
settle
  → settlement + settlement_line
  → sales_order completed
cancel
  → reservation released
  → payment failed（仅 created/processing）
  → sales_order cancelled
```

## 事务

- 单一 PDO 事务覆盖下单、支付、结算、取消；
- MySQL 使用 `FOR UPDATE`，SQLite 测试自动降级；
- 失败回滚，不产生半成品；
- 无删除操作。

## 测试

`tests/order-lifecycle.php`：12 PASS

```text
下单 / 库存预占 / 支付单
支付成功 / 订单已支付
结算 / 净额 / 订单完成
幂等下单 / 库存不足拒绝
取消 / 释放预占
```

## 边界

- 尚未接入 HTTP 下单页/API，当前是服务层真实链路；
- 库存仅验证 `stock_balance`，未接批次/库位；
- 支付为持久化记录，未接真实渠道回调；
- 结算比例固定 5% 佣金 + 1% 服务费，待配置化。
