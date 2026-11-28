# 最优执行方案 · 第二十五批（2026-11-28）

## 本批目标

让卖家订单页也能看到平台真实订单，而不是只有 `sc_seller_order_read` 读模型。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 卖家订单列表 | DONE | `PdoSalesOrderRepository::listForSeller()` |
| `/seller/orders` | DONE | 新增「平台订单」区块，按卖家 org 查询 sales_order |
| 订单详情入口 | DONE | 订单号跳 `/orders/{order_no}` |
| 未绑定企业 | DONE | 明确提示，不展示空表的假订单 |

## 验收

```text
commercial-order：16 PASS / 0 FAIL
seller/orders 页面：200，无 500
```

## 边界

- 保留原 `sc_seller_order_read` 读模型区域；
- 平台订单按 `seller_org_id` 归属；
- 不修改订单数据；
- 无迁移。

## 下一批

- 供应商/组织权威映射；
- 库存账本对齐；
- 继续 1000 条清单。
