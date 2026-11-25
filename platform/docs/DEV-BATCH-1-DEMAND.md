# DEV Batch 1：供需与需求领域验收（DEV-00001–DEV-02000）

> 关闭方式：**领域批次验收**。不是 2,000 次独立人工开发/验收；以可运行基线 + 测试证据覆盖需求域主干，编辑/审批等细项进入后续增量。

## 已落地能力

| 能力 | 实现 |
|---|---|
| 项目需求创建 | `sc_demand` + 项目详情表单 |
| 需求行/项目关联 | 需求清单、项目时间线 |
| 报价头/行 | `sc_quote` / `sc_quote_line` |
| 报价前端 | 项目详情报价表单/列表 |
| 供需匹配 | 需求 vs 可用批次（quantity - reserved） |
| 替代料 | `sc_alternative` 创建/审批/幂等 |
| 缺口/MRP 快照 | `sc_shortage` 刷新/覆盖 |
| 需求预测 | `sc_forecast` 月度 upsert |
| 自动分配 | `sc_allocation` 按需求预留库存 |
| 项目合同 | `sc_contract` 合同头/金额/周期 |
| 项目 BOM 基线 | `sc_bom` / `sc_bom_line`（虽属项目域，已提前落地） |

## 关键不变量

- 库存 `quantity/reserved` 守恒
- 分配幂等
- 收货幂等拒绝
- 退料不超过净领料
- FQC 不良隔离后不可预留
- 报价合计 = Σ(line qty × price)
- 需求匹配缺口 = max(0, demand - available)

## 证据

- `tests/supply-chain.php` 44 PASS
- `tests/db-live.php` 6 PASS（110 表）
- `tests/migration-extended.php` 22 PASS（17 增量）
- `verify.php` 394 PASS
- `release-check.php` 55 READY
- 本地项目：`/projects/1`
- 备份：`storage/backups/mats_platform_next2_before_023_20261125.sql`

## 边界

- 真实供应商/合同/支付/KYC 未接入。
- 预测为手工月度数据，不是 ML 预测引擎。
- 自动分配为单项目、单仓、单批次预留；无跨项目竞争锁。
- 领域批次验收替代逐条任务点检；剩余细项在后续领域批次/增量中继续。
