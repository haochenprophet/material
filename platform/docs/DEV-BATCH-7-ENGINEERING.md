# DEV Batch 7：工程与研发物料领域验收（…）

> 关闭方式：领域批次验收。以 BOM 版本、替代料、物料主数据、项目工程时间线基线关闭工程域主干。

## 已落地

- `sc_bom` / `sc_bom_line`：BOM 版本与组件行
- `sc_alternative`：替代料创建/审批/幂等
- `sc_material`：物料主数据
- 项目详情 BOM/替代料表单与列表
- 工程事件写入 `sc_project_event`
- 需求/BOM 引用一致料号

## 证据

- `tests/supply-chain.php` 44 PASS（BOM/替代料）
- `tests/material-master.php` 7 PASS
- `/projects/1`/`/materials` HTTP 200，a11y 38 PASS

## 边界

- 未实现 ECO/工程变更单、BOM 比较/合并、设计文件版本。
