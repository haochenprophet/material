# DEV Batch 10：仓储与库存领域验收

## 已落地
- 批次库存 `sc_inventory_lot`：仓库/批次/数量/预留/成本/状态
- 库存流水 `sc_inventory_txn`：收货/预留/领料/退料/分配
- 收货入库、FQC 隔离
- 可用量 = quantity - reserved
- 加权平均成本、库存金额
- 自动分配预留

## 证据
- `tests/supply-chain.php` 44 PASS：收货、库存金额、预留、领料、退料、守恒
- `/supply-chain` 供应链台账页
- DB 116 表，verify/release 全绿

## 边界
- 未实现多仓调拨、盘点、库位、条码。
