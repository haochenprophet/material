# 数据服务：分析快照（AUT-067）

## 能力

`AnalyticsSnapshot`：

- 订单/结算聚合：订单数、GMV、已付、退款、待付、件数、客单价、完成率、买家/卖家数；
- 结算：净额、已结算、待结算；
- 环比增长；
- 按日/月时间序列；
- Top 买家/卖家；
- JSON 导出。

## 口径

```text
GMV = Σ order.total
已付 = Σ order.paid_amount
退款 = Σ order.refund_amount
待付 = max(GMV - 已付 - 退款, 0)
客单价 = GMV / 订单数
完成率 = completed / 订单数
```

## 命令

```powershell
php platform/bin/analytics-snapshot.php
```

输出当前库最近 5,000 订单/结算的 JSON 快照。当前库订单为空时返回零态摘要。

## 边界

- 只读纯数组，不访问数据库。
- 不是正式 BI/数仓；用于看板、导出、API 快照。
- 金额两位小数，比例四位小数。

测试：`tests/analytics-snapshot.php` 12 PASS。
