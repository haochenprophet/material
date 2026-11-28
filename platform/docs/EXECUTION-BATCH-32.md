# 最优执行方案 · 第三十二批（2026-11-28）

## 本批目标

让盈利驾驶舱从“估算佣金”升级为实际结算/发票数据。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 实际佣金 | DONE | 聚合 settlement.commission |
| 实际服务费 | DONE | 聚合 settlement.service_fee |
| 已结净额 | DONE | 聚合 settlement.net_amount |
| 已开票 | DONE | 聚合 invoice.amount（issued/red） |
| 实际 take rate | DONE | 实际佣金 / GMV |
| 页面 | DONE | `/admin/profitability` 增加实际数据 KPI 行 |

## 验收

```text
profitability：11 PASS / 0 FAIL
verify：1,138 PASS
release：READY
```

新增覆盖：

- 实际佣金 200、服务费 50、净结算 9750；
- take rate 2%；
- 已开票 10000。

## 边界

- 实际佣金来自 settlement，不是订单快照；
- 服务收入仅结算服务费，不含质检/履约独立账单；
- 无真实数据时为 0 基线，不伪造；
- 无迁移。

## 下一批

- 质检/履约独立账单；
- 仓库/批次分配；
- 继续 1000 条清单。
