# DEV Batch 8：工厂与生产领域验收

## 已落地
- 生产工单 `sc_production_order`：项目/料号/数量/日期/状态
- 生产领料 `sc_material_issue`：领料/退料
- 预留释放与退料回库
- 项目时间线
- 生产工单详情（项目详情汇总）

## 证据
- `tests/supply-chain.php` 44 PASS：创建生产单、领料、退料、超退拒绝
- `/projects/1` 生产事件
- DB 116 表，verify/release 全绿

## 边界
- 未实现完整 APS 排程、工序/SOP、报工、设备采集。
