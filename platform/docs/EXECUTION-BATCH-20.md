# 最优执行方案 · 第二十批（2026-11-28）

## 本批目标

补齐发票作废/红冲状态机，且不绕过税务规则。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| InvoiceActionService | DONE | 作废/红冲使用 `InvoiceTaxEngine` 校验 |
| 作废 | DONE | 仅 issued、同月/未认证；跨期拒绝并提示应红冲 |
| 红冲 | DONE | 支持部分/全额；累计红冲不超过原票金额 |
| 幂等/状态 | DONE | 已作废不能重复作废；已全额红冲不能再次红冲 |
| UI | DONE | 发票页「作废/红冲」表单；需 settlement.approve |
| 审计 | DONE | `invoice.action` |

## 验收

```text
invoice-action：5 PASS / 0 FAIL
发票页面：200
```

## 边界

- 不生成税控红字发票号；
- 不接税务系统；
- 作废同月判断基于 `issued_at`；无 issued_at 视为当月，仅用于本系统留痕；
- 无新增迁移。

## 下一批

- 订单库存预占；
- RFQ 授标 → 订单；
- 继续 1000 条清单。
