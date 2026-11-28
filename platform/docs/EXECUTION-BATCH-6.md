# 最优执行方案 · 第六批（2026-11-28）

## 本批目标

- UI-0161 卖家结算从演示数据切到真实 `settlement`；
- 对账异常提供问题中心入口。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| UI-0161 卖家结算 | DONE | `/seller/settlements` 读取 `settlement`（按 seller_org_id）；无记录/未绑定企业显示空态，不再展示 ¥36,200 演示金额 |
| 对账异常处理 | DONE | `/finance/reconciliation` 每条 finding 提供“提问题”入口，带订单号进入问题中心 |

## 数据口径

```text
待结算 = 未 paid 的 net_amount
已放款 = paid 的 net_amount
佣金/服务费 = commission + service_fee
退款抵扣 = refund_amount
数据源 = settlement
```

## 验收

```text
a11y：                  92 PASS
batch21-settlement：    69 PASS
finance-trace：          7 PASS
verify.php：        1,138 PASS
release：              READY
```

## 边界

- 只读，不写 settlement；
- `seller_code` 权威映射仍未解决，当前用 `seller_org_id`；
- 无记录不显示演示金额；
- 对账 finding 的问题入口只是工单，不自动改资金数据。

## 下一批

- 结算/支付详情页真实 order_no 过滤；
- 发票 additive schema 后再做开票/红冲；
- 质检写入（AQL/处置/审批）；
- 供应商绩效接入检验/交付数据。
