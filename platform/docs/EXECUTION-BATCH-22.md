# 最优执行方案 · 第二十二批（2026-11-28）

## 本批目标

让商品详情创建的订单出现在买家订单列表，而不是只在订单详情可见。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 买家订单列表 | DONE | `/buyer/orders` 增加「平台订单」区块，读取 `sales_order` |
| 归属解析 | DONE | 按 `buyer_user_id` + `org_member.org_id` 查询 |
| 订单入口 | DONE | 订单号链接到 `/orders/{order_no}` |
| 数据源 | DONE | 真实 `sales_order`；空列表不显示 |

## 验收

```text
commercial-order：13 PASS / 0 FAIL
买家订单页：200，无 500
```

## 边界

- 保留原有 M05 `TradeOrderLifecycleService` 区域，不强行替换；
- 无订单时不显示平台订单卡片；
- 不写库、无迁移。

## 下一批

- 订单库存预占；
- RFQ 授标 → 订单；
- 继续 1000 条清单。
