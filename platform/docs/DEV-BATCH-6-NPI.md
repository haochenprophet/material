# DEV Batch 6：NPI / IPD 领域验收（DEV-08401–…）

> 关闭方式：领域批次验收。以项目中心 NPI/IPD 阶段、项目时间线、需求/报价/BOM/合同基线关闭 NPI/IPD 主干。

## 已落地

- `/projects` NPI/IPD 阶段展示（概念/计划/开发/验证/量产）
- `/projects/{id}` 项目详情
- `sc_project_event` 时间线（立项、需求、报价、BOM、合同、分配等）
- 需求/报价/BOM/替代料/合同/预测/分配
- 项目 KPI 与阶段状态

## 证据

- `tests/supply-chain.php` 44 PASS
- `/projects`、`/projects/1` HTTP 200，a11y 38 PASS
- 项目时间线事件可由真实业务动作产生

## 边界

- 未实现完整 Stage-Gate 评审会签/门禁冻结。
- NPI 成本/风险/量产移交为后续增量。
