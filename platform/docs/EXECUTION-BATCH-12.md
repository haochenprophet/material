# 最优执行方案 · 第十二批（2026-11-28）

## 本批目标

把 AQL 抽样建议持久化到质检记录，完成 IQC 从“建议”到“留痕”的闭环。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 097 质量字段迁移 | DONE | `sc_inspection` 增加 `sample_size / defect_qty / aql / inspection_level / disposition`，仅追加 |
| AQL 持久化 | DONE | 新 `PdoQualityInspectionRepository::attachMetrics()`；写入后 QC 详情显示样本量/AQL/不良数/处置 |
| 录入校验 | DONE | 不良数不得超过样本量；AQL 0–10；处置只能 accept/concession/reject |
| 审计 | DONE | `quality.inspection.create` 记录样本量/不良数/AQL |

## 迁移

```text
database/097_quality_aql_fields.sql
备份：storage/backups/mats_backup_20261128_155319.json
```

无删除、无 DROP、无 TRUNCATE。

## 验收

```text
quality-inspection-persist：6 PASS / 0 FAIL
quality-page：             8 PASS / 0 FAIL
quality 页面渲染：         200，无 500
```

## 边界

- AQL 仍为内控简化表，不是认证结论；
- 迁移已应用到本地开发库；
- 实际抽样字段由 IQC 录入时写入；
- 下一批接规格书验真/照片/供应商绩效。

## 下一批

- 质检规格书 SHA/版本验真；
- 质检照片；
- 供应商绩效接质量/交期；
- 继续按 1000 条清单推进。
