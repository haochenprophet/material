# 最优执行方案 · 第十九批（2026-11-28）

## 本批目标

把订单支付后的开票从只读总览升级为真实 blue output invoice。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 098 发票字段 | DONE | 增加 direction/kind/original_invoice_id/settlement_id/currency/red_reason/red_amount |
| InvoiceIssueService | DONE | 已支付/已完成订单生成 invoice；税额按含税口径反算 |
| 幂等 | DONE | 同一订单已开票返回已有发票，不重复 |
| 开票入口 | DONE | `/finance/invoices` 选择已支付/完成订单，填写抬头/税号/税率 |
| 审计 | DONE | `invoice.issue` |

## 迁移

```text
database/098_invoice_hardening.sql
备份：storage/backups/mats_backup_20261128_180028.json
仅 ADD COLUMN，无删除
```

## 验收

```text
invoice-issue：5 PASS / 0 FAIL
发票页面：200，有开票表单
verify：1,138 PASS
release：READY
```

## 边界

- 只开 blue output；红冲/作废/进项暂未开放；
- 不接税控系统，不生成税控发票号；
- 税额按 `amount × rate / (100+rate)` 反算；
- 需要已支付/已完成订单；
- 下一批接红冲与发票状态机。

## 下一批

- 发票红冲/作废状态机；
- 库存预占；
- RFQ 授标 → 订单；
- 继续 1000 条清单。
