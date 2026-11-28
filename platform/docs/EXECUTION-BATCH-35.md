# 最优执行方案 · 第三十五批（2026-11-28）

## 本批目标

IQC 检验完成后自动生成质检服务收入，避免服务收入只靠手工录入。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| IQC 自动服务单 | DONE | 质检创建后自动写 `sc_service_charge` quality |
| 幂等 | DONE | `source_ref=inspection:{id}`，同一检验只记一次 |
| 标准 | DONE | QUALITY_FEE=80 / QUALITY_COST=50（内控标准） |
| 审计 | DONE | `service_charge.auto` |
| 失败不阻断 | DONE | 服务单失败不影响质检记录 |

## 验收

```text
service-charge：5 PASS / 0 FAIL
verify：1,138 PASS
release：READY
```

新增覆盖：

- IQC 自动服务单幂等；
- 服务汇总 160/100/60。

## 边界

- 80/50 为内控标准，不是实际结算；
- 同一检验不可重复记服务费；
- 不自动开票；
- 无迁移。

## 下一批

- 履约自动服务单；
- 仓库/批次分配；
- 继续 1000 条清单。
