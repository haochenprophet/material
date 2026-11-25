# 支付网关路由（AUT-301）

`PaymentGatewayRouter`：

- 支付方式能力匹配；
- 金额上下限；
- 网关健康状态；
- 费率/固定费；
- 优先级 + 手续费排序；
- 主网关选择；
- 无可用网关拒绝。

边界：只做路由决策，不接真实支付宝/微信/银行；支付回调/对账已有 PaymentCallbackService/ReconciliationService。

测试：`tests/payment-gateway.php` 13 PASS。
