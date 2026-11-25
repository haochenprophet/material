# 广告竞价（AUT-247）

`AdAuctionEngine`：

- eCPM = bid × quality；
- 按 eCPM 排名；
- 多广告位；
- 第二价格清算；
- 底价过滤；
- 屏蔽广告主/预算为零跳过；
- 空广告主/非法广告位拒绝。

边界：不接真实广告平台/计费，预算消耗与频控后续接入。

测试：`tests/ad-auction.php` 12 PASS。
