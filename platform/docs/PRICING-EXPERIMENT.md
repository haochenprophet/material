# 定价实验（AUT-251）

`PricingExperimentEngine`：

- 多变体定价实验；
- 访客/转化/收入；
- 转化率、每访客收入（RPv）；
- 相对提升；
- 双比例 z 检验；
- 显著性判断；
- 非法数据拒绝。

边界：不接真实流量分配；实验上线需随机分流与样本量计划。

测试：`tests/pricing-experiment.php` 13 PASS。
