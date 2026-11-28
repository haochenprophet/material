# 最优执行方案 · 第二十九批（2026-11-28）

## 本批目标

把供应商交期绩效接入真实跟单数据，补齐评分卡第 4 个维度。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| deliveryStats | DONE | `PdoSupplierScorecardRepository` 聚合 `sc_followup_case` due_at/last_event_at |
| 交期分 | DONE | 准时率进入 SupplierScorecardService 的 delivery 维度 |
| 供应商页 | DONE | 评分卡使用真实质量 + 交期；数据完整度可到 4/5 |
| 样本为 0 | DONE | delivery=N/A |

## 口径

```text
on_time = last_event_at <= due_at
delivery = on_time / total
total=0 → N/A
```

## 验收

```text
supplier-scorecard：      8 PASS
supplier-scorecard-repo： 3 PASS
verify.php：           1,138 PASS
release：               READY
```

## 边界

- 只用已有跟单时间戳，不伪造实际交付；
- 未接合同的承诺/实际时间；
- 价格维度仍未接入；
- 无迁移。

## 下一批

- 价格绩效；
- 仓库/批次分配；
- 继续 1000 条清单。
