# 最优执行方案 · 第二批（2026-11-28）

## 本批目标

继续按 ROI 修复交易/财务主链断点，不再补演示页面：

```text
订单详情 → 支付/结算/合同/问题链路
卖家工作台 → 替代 /seller 演示提报表单
对账中心 → PaymentReconciliation 真实只读结果
发票税务 → invoice 表只读总览
```

## 已落地

| 条目 | 路由 | 状态 | 说明 |
|---|---|---|---|
| UI-0437 订单链路 | `/orders/{id}` | DONE | 真实 `sales_order` 聚合支付/退款/结算；无真实订单明确标注演示，不混用 |
| UI-0101 卖家工作台 | `/seller` | DONE | 真实待审核/驳回/上架、最近提报、待结算；提报表单保留在 `/seller/listings/new` |
| UI-0531 对账中心 | `/finance/reconciliation` | DONE | 订单、支付、退款、结算行输入 `PaymentReconciliation`；展示 critical/warning |
| UI-0561 发票税务 | `/finance/invoices` | DONE | 只读 `invoice` 汇总与列表；不伪造开票动作 |
| 财务只读聚合 | `FinanceTracePageData` | DONE | 表缺失时降级空态，不抛 500 |

## 关键实现

- `FinanceTracePageData`：订单 trace、对账输入、发票汇总；
- `PaymentReconciliation`：真实差异引擎，容差 0.01；
- 订单页：真实数据存在时展示资金链路；否则显示演示提示；
- `/seller` 不再渲染提报表单；
- 对账/发票走 `settlement.approve` 权限，侧栏新增入口；
- 全程只读，无 DB 删除、无新迁移。

## 验收

```text
finance-trace：      7 PASS
a11y：              92 PASS
verify.php：      1,137 PASS
release-check：      READY
```

## 下一批

1. `UI-0101` 的待办/驳回原因下钻到具体 listing；
2. `UI-0437` 的支付/结算详情页真实查询参数过滤；
3. 对账异常 → 问题中心/结算异议工单；
4. 发票 schema additive 迁移（direction/kind/red 字段）后再开写操作；
5. 按 1000 条清单继续。
