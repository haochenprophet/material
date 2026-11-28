# 最优执行方案 · 第二十八批（2026-11-28）

## 本批目标

把质检记录关联到供应商，并让供应商评分卡的“质量”维度使用真实检验数据。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 101 检验供应商字段 | DONE | `sc_inspection.supplier_id` + 索引 |
| IQC 关联供应商 | DONE | 质量分析录入表单新增供应商选择；写入 supplier_id |
| 质检详情 | DONE | 批次信息显示供应商名称 |
| 供应商质量分 | DONE | `PdoSupplierScorecardRepository::qualityStats()` 聚合合格率 |
| 评分卡质量维度 | DONE | 有检验样本时 quality=合格率；无样本 N/A |

## 迁移

```text
database/101_inspection_supplier.sql
备份：storage/backups/mats_backup_20261128_183550.json
仅 ADD COLUMN + INDEX，无删除
```

## 验收

```text
quality-page：                8 PASS
quality-inspection-persist：  7 PASS
supplier-scorecard：          7 PASS
verify.php：               1,138 PASS
release：                    READY
```

## 边界

- 质量分只统计已关联 supplier_id 的 sc_inspection；
- 样本为 0 时 quality=N/A；
- 交期/价格仍待接入；
- 供应商/检验历史不回填。

## 下一批

- 交期绩效；
- 仓库/批次分配；
- 继续 1000 条清单。
