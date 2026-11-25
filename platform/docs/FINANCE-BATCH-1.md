# 买卖家累计财务总览（批次 1）

## 已落地

### 数据聚合

`PdoFinanceRepository`：

- `buyerSummary`：订单数、GMV、已付、退款、待付/售后、完成数、收获件数、客单价
- `recentBuyerOrders`
- `sellerSummary`：成交额、已付、退款、佣金、服务费、净额、已结算、待结算
- `recentSettlements`
- `resolveSellerOrg`：企业成员 → 企业 `org_id`

### UI

- `/finance?as=buyer`：买家累计支出、已付/待付、退款、收获件数、最近订单
- `/finance?as=seller`：卖家累计成交、平台佣金/服务费、退款、经营净额、已结算/待结算、最近结算
- `/account`：买家“我的累计财务”
- `/seller`：卖家“经营财务累计”
- `/merchant`：商家“财务总览”入口

### 数据库

- `034_finance_scope.sql`：`sc_enterprise.org_id` + 索引
- 现有 `sales_order` / `sales_order_line` / `settlement` 聚合；不新增冗余财务表

## 测试

`tests/finance-summary.php`：**14 PASS**

覆盖：

- 买家订单数、累计金额、已付、退款、待付、收获件数、客单价
- 卖家成交、佣金、服务费、净额、已结算、待结算
- 最近订单/结算
- 企业成员 → org 映射
- 无身份/无 org 零值

## 任务队列

`FINANCE-TASK-QUEUE-5000.md`

```text
DONE：14
PENDING：4,986
```

已回填：

- FIN-0001–0007 订单统计基线
- FIN-0501–0504 买家财务视图
- FIN-1001–1003 卖家财务视图

## 口径说明

- 买家“待付” = 待支付/售后订单的 `max(total-paid-refund,0)`
- 卖家“经营净额” = 结算单 `net_amount`（已扣佣金/服务费/退款）
- 当前没有商品级成本，展示“经营净额”而不是会计净利润
