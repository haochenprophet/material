# 索引与查询计划审计（AUT-035）

## 新增索引（038）

```text
settlement(seller_org_id,status,period_start)
payment(status,paid_at)
sales_order(status,created_at)
```

## 审计工具

```powershell
php platform/bin/query-audit.php
```

覆盖：

- 卖家订单
- 买家待付
- 结算单
- Outbox 待投递
- 企业名录

输出：

```text
type / key / rows / Extra / suggestion
```

## 当前结果

- 卖家订单命中 `idx_order_seller`
- 买家订单命中 `idx_order_buyer_user_status`
- 结算命中 `idx_settlement_seller_period`
- Outbox / 企业名录命中索引
- 未发现 filesort/全表扫描建议

## 边界

- 表为空/小数据时 EXPLAIN 仅作开发参考，不代表 50M 行计划。
- 不自动删除旧索引；只做只读审计。
