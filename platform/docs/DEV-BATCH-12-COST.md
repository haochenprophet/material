# DEV Batch 12：成本与财务领域验收

## 已落地
- 批次加权平均成本（收货成本）
- 库存金额、项目库存汇总
- 合同金额/币种
- 报价合计/单价
- 订单结算/支付/台账模块（现有 commerce）
- 财务报表入口与 verify/release 证据

## 证据
- `tests/supply-chain.php` 44 PASS（库存金额、加权成本）
- `tests/db-live.php` 6 PASS（116 表）
- verify/release 全绿

## 边界
- 未接总账/税务/发票/多币种重估。
