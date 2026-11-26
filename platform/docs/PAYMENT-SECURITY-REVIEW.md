# 支付安全/清结算复核摘要

来源：后台模型支付安全审计 + 当前代码复核。  
结论：回调基础验签和金额不可变已补，但退款/分账/对账/放款仍未形成生产闭环。

## 已修复

- 回调 HMAC-SHA256 + ±300s 时间戳 + 金额/订单总额/币种校验；
- 未配置 `PAYMENT_CALLBACK_SECRET` 时 fail closed；
- 支付成功重复回调返回 duplicate；
- `payment.amount` 不可变，退款只累加 `refunded_amount`；
- 结算负净额不再被 `max(0)` 抹平；
- 结算状态流转受控（禁止 pending 直跳 paid）；
- `RefundEngine` 重复累加历史退款缺陷修复；
- 旧 `PaymentCallbackService` 更名为 `LegacyPaymentCallbackService`，避免与新 Webhook 类冲突。

## 仍未关闭（P0/P1）

1. 退款单表/双人复核/退款渠道回调；
2. 支付回调事件落库 `payment_callback(event_id UNIQUE)`、证书验签、IP 白名单、body 上限；
3. 迟到成功/失败、取消后到账的差错单与自动退款候选；
4. 结算冻结触发、同卖家同账期唯一、payout 幂等/审批/账户快照；
5. 渠道账单导入、T+1 对账落库、差异工单、未关闭差异阻断放款；
6. 分账计划/逆向分账、总账 `ledger_entry` 落库；
7. 余额/信用/分期/跨境、3DS、独立收银台、PCI/合规评估；
8. 生产 FPM/多机压测与多实例幂等验证。

## 合规边界

- 未接真实支付机构，不产生真实扣款/清算/到账；
- 平台归集后转付卖家的二清风险未解决；
- 不能宣称 PCI DSS/等保/SOC2/资金存管合规；
- 不能宣称 T+1 对账闭环或零资损。
