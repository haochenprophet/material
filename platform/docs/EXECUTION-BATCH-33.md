# 最优执行方案 · 第三十三批（2026-11-28）

## 本批目标

让 `/buyer/payments` 看到商品/订单链路生成的 `payment` 记录，而不是只看 M05 支付意图。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 平台支付列表 | DONE | `PdoSalesOrderRepository::listPaymentsForBuyer()` |
| 页面区块 | DONE | `/buyer/payments` 新增「平台支付单」 |
| 订单联动 | DONE | 支付单号/订单号/渠道/金额/状态；订单号跳订单详情 |
| 归属 | DONE | buyer_user_id 或 buyer_org_id |

## 验收

```text
commercial-order：18 PASS
buyer/payments 页面：200，无 500
```

## 边界

- 保留原 M05 支付意图区域；
- 平台支付单来自 `payment` 表；
- 不修改支付状态；
- 无迁移。

## 下一批

- 质检/履约服务账单；
- 仓库/批次分配；
- 继续 1000 条清单。
