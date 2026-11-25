# DEV Batch 11：采购与供应链领域验收

## 已落地
- 供应商准入/资质/评分 `sc_supplier*`
- 报价头/行 `sc_quote*`
- 项目合同 `sc_contract`
- 需求预测 `sc_forecast`
- 供需匹配/替代料/缺口 `sc_*`
- 自动分配 `sc_allocation`
- 采购依赖项目/报价/合同链路

## 证据
- `tests/supplier-master.php` 8 PASS
- `tests/supply-chain.php` 44 PASS（报价/合同/预测/分配/缺口）
- `/suppliers`、`/projects/1` HTTP 200
- verify/release 全绿

## 边界
- 未实现采购申请->询价->比价->PO->收货->对账完整单据流。
