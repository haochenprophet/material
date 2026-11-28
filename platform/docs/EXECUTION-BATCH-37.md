# 最优执行方案 · 第三十七批（2026-11-28）

## 本批目标

质量分析增加按供应商的质量分布，连接 IQC 与供应商。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 供应商质量分布 | DONE | `QualityPageData::summary()['by_supplier']` |
| 页面 | DONE | `/quality/analytics` 新增供应商检验数/合格/不合格/合格率 |
| 空态 | DONE | 无 supplier_id 记录显示提示 |
| 数据 | DONE | 只聚合真实 sc_inspection |

## 验收

```text
quality-page：8 PASS / 0 FAIL
页面：200，无 500
```

## 边界

- 未关联 supplier_id 的记录归入「未关联供应商」；
- 不修改检验记录；
- 无迁移。

## 下一批

- 供应商/工序质量趋势；
- 仓库/批次分配；
- 继续 1000 条清单。
