# 最优执行方案 · 第三十四批（2026-11-28）

## 本批目标

把质检/履约服务从“模型假设”变成独立可记账的服务收入。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 102 服务收入表 | DONE | `sc_service_charge`：charge_no/order/type/amount/cost/status |
| ServiceChargeService | DONE | 类型/金额/成本校验；质检/履约/仓储/物流 |
| 服务收入页 | DONE | `/admin/service-charges` 新增服务单与列表 |
| 盈利驾驶舱 | DONE | 服务收入 KPI 读取 sc_service_charge |
| 审计 | DONE | `service_charge.create` |

## 迁移

```text
database/102_service_charges.sql
备份：storage/backups/mats_backup_20261128_185910.json
仅新建表，无删除
```

## 验收

```text
service-charge：4 PASS / 0 FAIL
页面：200，无 500
```

## 边界

- 服务单不修改订单金额；
- 不作为税控发票；
- 成本为直接成本；
- 不自动从 IQC 生成账单（下一批）；
- 下一批接自动生成/履约账单。

## 下一批

- IQC/履约自动生成服务单；
- 仓库/批次分配；
- 继续 1000 条清单。
