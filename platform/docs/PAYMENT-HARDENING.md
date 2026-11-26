# 支付硬化落地（AUT 后续）

## 数据库

`054_payment_hardening.sql`：

```text
payment_callback       回调原始事件（provider+event_id 唯一）
reconciliation_item    对账差异（long/short/status/duplicate/orphan/fee）
ledger_voucher         凭证头（event_key 唯一）
refund                 idempotency_key/operator/approver/approved_at/external_refund_id/refund_type/settlement_id
payout                 payout_no/idempotency_key/operator/approved_by/bank_file
payment_split          reversed_amount
```

支付表新增：

```text
payment.refunded_amount  退款累计（支付原额不可变）
payment.version          乐观锁
```

## 代码

| 能力 | 类 | 测试 |
|---|---|---|
| 回调事件落库/幂等 | `PdoPaymentCallbackRepository` | payment-callback 9 PASS |
| 退款申请/双人审批/执行/分账冲正 | `PaymentRefundService` | payment-refund-approval 13 PASS |
| 总账凭证/借贷平衡/冲正 | `PdoLedgerRepository` | ledger-posting 11 PASS |
| 放款申请/审批/支付 | `PayoutService` | payment-hardening 14 PASS |
| 对账差异落库/关闭 | `PdoReconciliationRepository` | payment-hardening 14 PASS |
| 渠道 SPI/沙箱 HMAC/RSA 基座 | `PaymentChannelSpi` / `SandboxPaymentChannel` | payment-channel-spi 11 PASS |
| 回调验签/金额/币种/订单 | `PaymentWebhookService` | payment-callback 9 PASS |

## 约束

- 退款禁止改 `payment.amount`；
- 申请人不能自审；
- 退款/放款全部要求审批人不同；
- 总账借贷必须平衡；
- 回调事件 `(provider,event_id)` 唯一；
- 无删除操作。

## 未完成

- 真实渠道证书/私钥接入（当前 sandbox HMAC + RSA 验签基座；RSA 测试环境不可用则跳过）；
- 渠道账单导入与 T+1 对账 job；
- 结算冻结联动、payout 银行文件、分账执行器；
- 余额/信用/分期/跨境。
