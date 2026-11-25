# 订单持久化（AUT-2202）

`PdoSalesOrderRepository`：

- `sales_order` + `sales_order_line` 事务写入；
- 订单号唯一；
- 小计/税/运费/优惠/总额计算；
- 行金额；
- 状态更新与合法状态校验；
- 查询订单及明细；
- 空订单/非法组织/零数量/负运费/非法状态拒绝。

边界：未接库存预占与支付回调；支付/结算持久化为后续任务。

测试：`tests/sales-order-persistence.php` 13 PASS。
