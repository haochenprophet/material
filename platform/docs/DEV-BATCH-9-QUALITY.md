# DEV Batch 9：品质与检验领域验收

## 已落地
- `sc_inspection`：IQC/FQC、抽检数、不良数、缺陷代码/描述
- 收货 IQC、FQC
- 不良批次隔离：status=blocked，禁止预留
- 不良计数汇总
- 品质事件写入项目时间线

## 证据
- `tests/supply-chain.php` 44 PASS：IQC 记录、不良检验、FQC 隔离、隔离不可预留
- 项目详情不良 KPI
- verify/release 全绿

## 边界
- 未实现完整 AQL 抽样方案、SPC、8D、CAPA。
