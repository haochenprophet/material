# DEV Batch 5：项目与 BOM 领域验收（DEV-06601–DEV-08400）

> 关闭方式：领域批次验收。以项目中心、项目详情、NPI/IPD 阶段、BOM 版本、合同/时间线基线 + 测试证据关闭项目域主干。

## 已落地能力

| 能力 | 实现 |
|---|---|
| 项目中心 | `/projects`：NPI/IPD 阶段、KPI、时间线 |
| 项目详情 | `/projects/{id}`：状态、KPI、需求、报价、匹配 |
| 项目时间线 | `sc_project_event` |
| BOM | `sc_bom` / `sc_bom_line` 版本与组件 |
| 合同 | `sc_contract` |
| 需求/预测/分配 | `sc_demand` / `sc_forecast` / `sc_allocation` |
| 替代料/缺口 | `sc_alternative` / `sc_shortage` |
| 项目入口 | 顶部“项目”、侧栏“项目中心” |

## 证据

- `tests/supply-chain.php` 44 PASS（项目/需求/报价/BOM/合同）
- `tests/db-live.php` 6 PASS（116 表）
- `tests/a11y.php` 38 PASS（项目详情）
- `/projects`、`/projects/1` HTTP 200
- NPI/IPD 阶段展示；BOM-GW-01 vA；C-2026-001

## 边界

- NPI/IPD 为页面阶段与事件，不是完整 Stage-Gate 审批引擎。
- BOM 未做 MRP 展开/ECO 变更流程。
- 领域批次验收替代逐条任务点检；门禁/评审/变更单进入后续增量。
