# 最优执行方案 · 第七批（2026-11-28）

## 本批目标

让订单详情里的“查看结算计划”真正落到该订单，而不是全量列表。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 结算按订单号筛选 | DONE | `/finance/settlements?order_no=SO-...` 由 `SettlementPageData` 解析并传给 `SettlementPlanService`/仓储 |
| 筛选状态保留 | DONE | `filterUrl` 保留 `order_no` 与关键词 `q`，Tab/分页不丢筛选 |
| 页面入口 | DONE | 结算页新增“订单号 SO-...”输入框 |

## 验收

```text
batch21-settlement-page：69 PASS / 0 FAIL
a11y：                    92 PASS / 0 FAIL
finance-trace：            7 PASS / 0 FAIL
```

## 边界

- 只读筛选，不修改结算数据；
- 非法订单号回退为无筛选；
- 订单详情 → 结算链接现在可定位单笔订单的结算计划（若存在）。

## 下一批

- 支付页同样增加 order_no 筛选；
- 发票税务 schema additive 后再开写；
- 质检写入（AQL/处置/审批）；
- 继续 1000 条清单。
