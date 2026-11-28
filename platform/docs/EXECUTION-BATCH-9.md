# 最优执行方案 · 第九批（2026-11-28）

## 本批目标

让财务报表不仅能看利润表，还能看到交易闭环对账差异。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| UI-0467 财务报表对账 | DONE | `/finance/statements` 增加「交易闭环对账」：critical/warning、订单样本、差异表、跳转对账中心 |
| 只读口径 | DONE | 使用 `PaymentReconciliation`；空库 0 基线，不伪造收入 |

## 验收

```text
finance-statements-page：7 PASS / 0 FAIL
render：200，无 500
```

## 边界

- 报表仍读 `sales_order` / `settlement` 历史口径；
- 新链路 `sc_trade_*` 表在当前开发库尚未建立，未强行混用；
- 无真实交易时为零值；
- 不修改任何资金数据。

## 下一批

- 发票 additive schema；
- 质检写入（AQL/处置/审批）；
- 供应商绩效接检验/交付；
- 继续 1000 条清单。
