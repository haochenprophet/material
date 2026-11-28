# 最优执行方案 · 第四批（2026-11-28）

## 本批目标

从“供应商档案列表”升级为可解释的供应商评分卡，同时拒绝用假质量/交期数据填充。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| UI-0661 供应商评分卡 | DONE | 新增 `SupplierScorecardService`；`/suppliers` 新增合规/档案分、等级、风险、证书临期/过期、数据完整度、建议动作 |
| 供应商数据诚实边界 | DONE | 质量/交期/价格维度未接入前显示 N/A；人工 `rating` 不参与绩效评分 |

## 评分口径

```text
合规分 = 100 - SupplierQualification::riskScore
档案分 = profileCompleteness
质量/交期/价格 = N/A（待接 inspection / followup / quote）
等级 A ≥85 / B ≥70 / C ≥55 / D
风险动作复用 SupplierRiskEngine::actions
```

## 验收

```text
supplier-scorecard：6 PASS / 0 FAIL
供应商页面渲染：200，无 500
```

## 边界

- 不新增迁移；
- 不把 `sc_supplier.rating` 当作质量绩效；
- 不展示不存在的检验/交付数据；
- 质量/交货接入是下一批 UI-0631/UI-0691 的前置。

## 下一批

- UI-0631 IQC 来料检验真实数据；
- UI-0691 质量分析；
- 对账异常 → 问题中心/结算异议；
- 供应商评分接入真实检验/交付后升级为绩效分。
