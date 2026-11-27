# 全栈问题中心 · 代码/数据库/业务分析

## 实测口径

- PHP 文件：629（lint 0 失败）
- 静态 SQL：979 条，动态拼接：328 条
- 数据库对象：197
- code-audit：66 findings，critical/high/medium 0，low 29，accepted 37
- 问题中心表：sc_issue / sc_issue_5w2h / sc_issue_trace / note / event / link / watcher / todo
- 当前业务数据：6 个问题、7 条 Trace、1 条回复、20 条事件

## 业务域问题入口映射

| 业务域 | 问题来源 | 建议 issue_type | 当前入口 |
|---|---|---|---|
| 订单/售后/物流 | 延迟、缺货、退货、签收异常 | order / customer | 订单页反馈、售后 |
| 支付/结算/发票 | 回调失败、对账差异、开票异常 | order / dispute | 支付/结算页 |
| 库存/多仓 | 缺料、分配失败、库存差异 | bom / order | 库存/容量页 |
| 供应商/RFQ/合同 | 交期、报价、合同条款 | customer / bom | 供应商/询价页 |
| BOM/项目/质检 | 配单失败、项目阻塞、QC 不合格 | bom / quality | BOM/项目/QC |
| 企业/商家/KYC | 认证驳回、权限、结算主体 | customer / dispute | 企业/商家/KYC |
| 评论/消息/客服 | 内容投诉、会话升级、工单 | customer | 评论/消息/工单已接入 |
| 风控/信用/佣金 | 风险拦截、额度、佣金争议 | dispute / customer | 风控/信用页 |

## 结论

1. 问题中心已具备主干、5W2H、Trace、看板、报告、导出、双向跳转；
2. 缺口是业务模块统一 intake、路由/队列、SLA 暂停升级、参与方 ACL、附件、CSAT、批量/视图、指标预聚合；
3. 500 条代码方案与 100 条数据库方案按“先统一 intake 和 SLA/路由，再补协作与指标”的顺序推进。

## 已实施的第一批

- 091：`sc_issue_sla`、`sc_issue_csat`、`sc_issue_saved_view`（additive，本地开发库 2026-11-27；备份 `mats_backup_20261127_170009.sql`）。
- 统一业务入口：订单、项目、客服工单、评论、消息、质检、BOM、售后、结算、风控、库存。
- 默认路由：order_ops / quality / supply_chain / risk_control / enterprise_service / customer_service / escalation。
- SLA 暂停/恢复与 CSAT 数据层；问题详情/追踪工作台、Trace、5W2H、看板、报告、导出。
- 方案：[代码 500 条](ISSUE-CENTER-CODE-OPTIMIZATION-500.md) / [数据库 100 条](ISSUE-CENTER-DB-OPTIMIZATION-100.md)。