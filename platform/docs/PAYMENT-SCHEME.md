# 支付体系补齐方案（PAYMENT-SCHEME）

本方案结合两份后台模型推演（支付架构、支付安全/清结算审计）和当前代码基线整理。
原则：**先止血资损，再接渠道；技术方案不替代牌照/合规评审。**

## 1. 支付模式

| 模式 | 资金路径 | 适用 | 合规边界 |
|---|---|---|---|
| direct 直连 | 买家 → 卖家自己的渠道商户号 | 卖家已有商户号、平台轻资产 | 平台不碰资金；佣金另行向卖家收 |
| escrow 担保 | 买家 → 存管/持牌机构 → 卖家 | 平台统一收银、统一售后 | 平台归集再转付=二清；必须银行存管或持牌分账 |
| split 分账 | 渠道支付时拆给卖家/平台/物流/税 | 平台自营/寄售 | 用微信服务商分账/支付宝直付通/银联分账 |

技术字段建议：`trade_mode`、`channel`、`pay_method`、`channel_account_id`、`funds_status`。

## 2. 支付方式矩阵

| 方式 | channel / pay_method | 到账 | 退款 | 对账键 | 关键约束 |
|---|---|---|---|---|---|
| 支付宝 | alipay / qr,h5,app,mini | 即时，T+1 结算 | 原路 1–3 工作日，可部分 | trade_no | RSA2；企业实名；平台分账需直付通 |
| 微信 | wechat / jsapi,native,h5,mini | 即时，T+1 | 原路 1–5 工作日 | transaction_id | API v3 证书；服务商分账 |
| 银联 | unionpay / gateway,quickpass | 扣款实时，T+1 清算 | 原路 1–7 工作日 | 清算流水 | 收单签约、证书轮换 |
| 银行转账 | bank / transfer | T+0~T+1，以流水为准 | 原路退汇，人工 | 银行流水 | 收款认领、双人复核、AML |
| 线下汇款/承兑 | offline / remittance,acceptance_bill | 1–3 工作日/票据到期 | 线下审批+凭证 | 流水+票据 | 票据法、发票、AML |
| 余额 | internal / balance | 即时（平台负债） | 即时回余额 | 余额流水+日终试算 | 预付卡备案/存管风险 |
| 信用账期 | internal / credit | 无即时资金，形成应收 | 红冲应收/银行退回 | AR+回款核销 | 商业信用合同、授信风控 |
| 分期 | alipay|unionpay / installment | 机构垫付 | 按机构规则 | 分期账单+贴息 | 必须持牌机构合作 |
| 跨境 | alipay|unionpay / cross_border | T+1~T+3 结汇 | 原路 3–10 工作日 | 外币账单+汇率快照 | 跨境牌照、报关、外汇申报 |

推荐：中小买家支付宝/微信+余额；企业买家银行转账+信用账期；平台自营用分账；跨境走持牌机构。

## 3. 状态机

### 支付

```text
created → processing → succeeded
created/processing → failed
created/processing → closed
succeeded → partial_refunded → refunded
```

非法：succeeded→failed、failed/closed→succeeded 自动复活、refunded→*。
迟到成功：不改状态，进入 `payment_exception(late_success)`，人工决定退款/补单。

### 订单

```text
pending_payment → paid → allocating → shipped → received → completed
pending_payment → cancelled（释放预占）
paid → after_sales → refunded
```

`paid` 订单不再直接取消；取消必须先退款。部分退款只累加 `refund_amount`，不新增订单状态。

## 4. 核心数据

现有表 + 建议增量：

```text
payment:
  pay_method, scene, channel_account_id, external_order_no,
  refunded_amount, channel_fee, funds_status,
  failed_code, expire_at, closed_at, biz_date, settle_status,
  attempt_no, version

payment_callback: provider, event_id UNIQUE, raw_body, headers_json,
                  verify_status, process_status, biz_date

payment_exception: case_no, type, severity, status, payment_no, order_no, detail

refund: idempotency_key, channel_refund_no, refund_type, operator_id,
        approved_by, approved_at, settlement_id, biz_date

settlement: settle_cycle, currency, frozen_reason, approved_by/at, payout_id,
            UNIQUE(seller_org_id, period_start, period_end, settle_cycle)

settlement_adjustment: refund_offset/chargeback/carry_forward...

ledger_voucher + ledger_entry: event_key 唯一、借贷平衡、红冲

reconciliation_batch + reconciliation_item:
  差异分类 long/short/status_mismatch/duplicate/orphan/fee_mismatch
```

## 5. 回调安全

```text
验签（渠道 RSA/证书或 HMAC）
→ 时间戳 ±300s + nonce/event_id
→ 金额/币种/订单归属校验
→ payment_callback 原始报文落库（event_id 唯一）
→ 状态机 CAS
→ outbox 异步记账/通知
→ 200 duplicate / 5xx 让渠道重试
```

现有实现：

- `/api/v1/payments/callback`；
- HMAC-SHA256 + 时间戳 + 金额/订单总额/币种；
- 共享密钥 `PAYMENT_CALLBACK_SECRET`，未配置 fail closed；
- 重复成功回调返回 duplicate。

未完成：支付渠道证书验签、event_id 去重表、IP 白名单、body 上限、退款/分账回调。

## 6. 退款规则

- 前置：支付 `succeeded/partial_refunded`；
- 上限：`refund ≤ payment.amount - payment.refunded_amount` 且订单 paid/refund 双上限；
- 幂等：`refund_no` 唯一、`(payment_id,idempotency_key)` 唯一；
- **禁止 UPDATE payment.amount**；只累加 `refunded_amount`；
- 审批：≤500 主管；500–5000 业务负责人；>5000 财务+业务双签；
- 退款后：累加 order.refund_amount、冲减分账、红字凭证；已结算走下期调整/追偿；
- 渠道失败：原路 > 余额 > 线下，转余额/线下需审批。

当前已修复：退款不再改写支付原额；累计退款独立记录。
未完成：退款单表、双人复核、分账冲正、总账红字。

## 7. 结算/分账规则

- T+1 10:00 生成；按 seller_org 聚合；
- 状态：pending → frozen / approved → paid → reconciled；禁止 pending 直跳 paid；
- 冻结：新卖家/争议/缺票/对账差异；解冻双人审批；
- 负净额结转下期，不放负款；
- 分账计划一次生成、尾差归卖家、Σsplit=可分配额；
- 退款先冻结/逆向 split；
- payout 必须幂等键、收款账户快照、maker-checker、限额；
- 平台不得直接改余额转账。

当前已修复：结算负净额不再被 max(0) 抹平；状态流转受控。
未完成：结算唯一期间、冻结触发、payout、分账执行。

## 8. 对账

```text
T+1 渠道账单 + 内部 payment/refund/ledger
→ reconciliation_batch(唯一 channel,biz_date,bill_type)
→ reconciliation_item 分类 long/short/status/duplicate/orphan/fee
→ 差异挂账 + 工单 + 双人关闭
→ 未关闭差异阻断放款
```

未完成：渠道账单导入、日切 job、差异落库/工单。现有 `PaymentReconciliation` 仅内存。

## 9. 失败处理

| 场景 | 处置 |
|---|---|
| 渠道超时未知 | 保持 processing，查询任务退避，24h 未决差错单 |
| 重复回调 | event 幂等，200 duplicate |
| 重复扣款 | 对账识别，差错单，人工审批退款 |
| 取消后到账 | 不改订单，late_success 差错单，人工/自动退款候选 |
| 重复退款 | refund 幂等键 + 行锁 |
| 结算冻结 | 放款拒绝 |
| 对账不平 | 挂账 + 调整分录，不改原额 |
| 渠道宕机 | 路由 fallback / 降级线下 |

## 10. 分阶段落地

P0：金额不可变、退款语义、回调金额/订单/币种校验、支付状态守卫、取消仅待支付。
P1：回调事件落库、退款服务、结算审批/期间唯一、总账落库、对账落库、渠道 SPI。
P2：担保/余额/信用/分期/跨境、生产 FPM/多机压测、KMS/HSM、渗透测试。

## 11. 不能宣称

- 未接入真实支付宝/微信/银联/银行，不产生真实扣款/清算/到账；
- 未取得支付牌照/存管协议，二清风险未解决；
- 未通过 PCI DSS/QSA/等保/SOC2；
- 未实现 3DS、卡令牌化、独立收银台、拒付/争议；
- 未实现 T+1 渠道账单对账闭环；
- 所有 DDL 需备份、演练、人工确认后执行；禁止删除数据。
