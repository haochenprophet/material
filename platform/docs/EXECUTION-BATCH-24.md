# 最优执行方案 · 第二十四批（2026-11-28）

## 本批目标

打通 RFQ 授标 → 订单，让采购授标不再停在状态变更。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| RfqOrderService | DONE | 按中标行找可售 listing/店铺，按卖家分组生成订单 |
| 授标转换 | DONE | `/buyer/rfqs/award`、`/buyer/comparisons/award` 授标后尝试转单 |
| 幂等 | DONE | 订单号由 rfq_no+seller_org 派生，重复授标不重复下单 |
| 库存预占 | DONE | 复用 listing 预占与 stock_reservation |
| 支付单 | DONE | 每个订单生成 payment(created) |
| 失败不阻断授标 | DONE | 转单失败只追加提示，授标结果仍保留 |

## 映射规则

```text
中标行 → sc_rfq_line.material_part → material.part_number
→ 可售 listing（quantity 足够）
→ store.org_id 作为卖家 org
→ 按 seller_org 分组生成订单
```

税率优先取报价 `sc_rfq_quote.tax_rate`，缺失回退 13%。

## 验收

```text
rfq-order：5 PASS / 0 FAIL
```

覆盖：

- 授标生成订单；
- 订单落库；
- listing 预占；
- 重复授标不重复下单；
- 未授标不转换。

## 边界

- 中标行若找不到可售 listing，转单失败但授标保留；
- 多卖家拆单，每个卖家一个订单；
- 不使用 supplier_code 直接映射组织（当前无权威映射）；
- 无迁移。

## 下一批

- 供应商/组织映射表；
- 库存与仓库/批次账本对齐；
- 继续 1000 条清单。
