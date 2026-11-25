# 支付/结算持久化（AUT-2203）

`PdoPaymentSettlementRepository`：

- 支付单创建与幂等键；
- 支付成功回执；
- 部分/全额退款；
- 结算单与结算行事务写入；
- 毛额/佣金/服务费/退款/净额；
- 结算状态流转；
- 非法渠道/金额/空结算/不存在拒绝。

边界：不接真实渠道；对账与账本由 ReconciliationService/GeneralLedger 负责。

测试：`tests/payment-settlement-persistence.php` 15 PASS。
