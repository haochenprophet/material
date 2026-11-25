# 物流计费与状态（AUT-401 / 406）

`LogisticsRatingEngine`：

- 体积重（长×宽×高/6000）；
- 分区费率、最低收费、燃油附加；
- 多承运商比价；
- SLA 最快选择；
- 物流状态机（创建/揽收/在途/派送/签收/异常/退回）；
- 非法流转/未知状态拒绝。

边界：只做计费与状态规则，不接真实承运商面单 API；轨迹签收已有 ShipmentTracker。

测试：`tests/logistics-rating.php` 15 PASS。
