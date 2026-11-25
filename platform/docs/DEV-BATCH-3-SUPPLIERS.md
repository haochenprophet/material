# DEV Batch 3：卖家与供应商领域验收（DEV-03201–DEV-04600）

> 关闭方式：领域批次验收。以供应商档案/资质/交期/账期/评分基线 + 测试证据关闭供应商域主干。

## 已落地能力

| 能力 | 实现 |
|---|---|
| 供应商档案 | `sc_supplier`：编码、类型、负责人、评分、交期、账期 |
| 准入状态 | prospect / qualified / active / paused / blacklisted |
| 资质 | `sc_supplier_qualification`：ISO、证书号、有效期、状态 |
| 供应商页 | `/suppliers`：KPI、档案、资质、新建表单 |
| 商家中心 | `/merchant`：现有商家工作台 |
| 供应商报价 | `sc_quote` / 项目报价 |
| 交付/结算 | 订单、库存、合同模块承接 |

## 证据

- `tests/supplier-master.php` 8 PASS
- `tests/buyer-crm.php` 8 PASS
- `tests/supply-chain.php` 44 PASS
- `tests/db-live.php` 6 PASS（115 表）
- `/suppliers` HTTP 200
- `verify.php` / `release-check.php` 全绿

## 边界

- 准入审批为演示状态，不接真实资质 OCR/工商核验。
- 绩效评分是人工维护值，未接交付/质量自动评分。
- 领域批次验收替代逐条任务点检；细分审批/对账/绩效报表进入后续增量。
