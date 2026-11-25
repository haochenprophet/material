# 数据订阅（AUT-248）

`DataSubscriptionEngine`：

- 数据产品目录（价格指数、供应商 360 等）；
- 月付/年付（年付 8 折）；
- 席位；
- API 调用额度；
- 超额按千次计费；
- 多产品报价；
- 未知产品/非法周期拒绝。

边界：不接真实 API 计量；额度/账单需计量服务落库。

测试：`tests/data-subscription.php` 12 PASS。
