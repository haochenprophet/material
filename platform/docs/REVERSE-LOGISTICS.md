# 退换货物流（AUT-405）

`ReverseLogisticsEngine`：

- 退货单创建；
- 30 天退货窗口；
- 已签收校验；
- 买家/卖家运费承担；
- 验收结果：良品入库、破损报废、错货拒收、少件索赔；
- 可退款判定；
- 非法原因/数量/验收拒绝。

边界：不接真实逆向面单；退款由 RefundEngine、售后由 AfterSalesService 处理。

测试：`tests/reverse-logistics.php` 15 PASS。
