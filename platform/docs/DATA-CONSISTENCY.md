# 数据一致性校验（AUT-034）

## 只读检查项

| 检查 | 级别 |
|---|---|
| 库存 reserved > quantity / 负数 | critical |
| 库存流水孤儿 | critical |
| 订单 total != subtotal+tax+shipping-discount | critical |
| 订单超付/超退 | critical |
| 订单 paid_amount 与成功支付流水不一致 | warning |
| 结算 net != gross-commission-service-refund | critical |
| Outbox failed | warning |
| Outbox processing 超 10 分钟 | warning |
| Inbox processing 超 10 分钟 | warning |

## 命令

```powershell
php platform/bin/data-validate.php
```

- 只读，不修改数据。
- critical > 0 时退出码 1。
- 表缺失时该检查降级为 skipped warning，不阻塞。

## 现状

- 当前库：0 critical / 0 warning（订单/支付/结算为空，库存守恒）。
- 新增/后续订单后应纳入发布门禁。
