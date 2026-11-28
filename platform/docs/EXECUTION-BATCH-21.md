# 最优执行方案 · 第二十一批（2026-11-28）

## 本批目标

补齐订单取消动作，让商业闭环不只“前进”，也能安全回滚未支付订单。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 订单取消 | DONE | 待支付订单可取消；`POST /orders/{order_no}/cancel` |
| 状态联动 | DONE | `sales_order=cancelled`；`payment=created/processing → failed` |
| 权限/CSRF | DONE | 需 `quote.create` + CSRF |
| 审计 | DONE | `order.cancel` |
| 库存回滚 | DONE | 复用 `OrderLifecycleService::cancel` 释放 active stock_reservation（若有） |

## 验收

```text
commercial-order：12 PASS / 0 FAIL
```

覆盖新增：

- 待支付订单取消；
- 订单状态 cancelled；
- 支付单 failed。

## 边界

- 仅待支付可取消；
- 已支付订单应走退款/售后，不允许直接取消；
- 无库存预占时取消不写 stock 表；
- 无迁移。

## 下一批

- 订单库存预占；
- RFQ 授标 → 订单；
- 继续 1000 条清单。
