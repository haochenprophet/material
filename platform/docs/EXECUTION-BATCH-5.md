# 最优执行方案 · 第五批（2026-11-28）

## 本批目标

把质检从演示页升级为真实 `sc_inspection` 只读视图，并增加质量分析入口。

## 已落地

| 条目 | 路由 | 状态 | 说明 |
|---|---|---|---|
| UI-0631 IQC 来料检验 | `/qc/{id}` | DONE | 读取 `sc_inspection` + 批次 + 项目；无记录空态；不再展示假报告 |
| UI-0691 质量分析 | `/quality/analytics` | DONE | 合格率、不合格、让步、缺陷码 Top 10、批次状态；样本为 0 显示 N/A |

## 数据口径

```text
合格率 = pass / total，total=0 时为 N/A
缺陷码来自 sc_inspection.defect_code
批次状态来自 sc_inventory_lot.status
未接入：AQL/抽样方案、照片、规格书验真、SPC/8D/CAPA
```

## 验收

```text
quality-page：  6 PASS / 0 FAIL
verify.php：1,137 PASS / 0 FAIL
release：      READY
```

## 边界

- 只读，无写入、无迁移、无删除；
- 无真实检验记录时不展示演示质检报告；
- 质检详情页保留问题中心入口；
- 下一批可接 AQL/照片/规格书验真与供应商质量分。

## 下一批

- 对账异常 → 问题中心/结算异议；
- 质检写入（AQL/处置/审批）与审计；
- 质量数据回填到供应商绩效评分；
- 继续按 1000 条清单推进。
