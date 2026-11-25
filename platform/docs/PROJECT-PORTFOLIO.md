# 项目组合（AUT-602–608）

`ProjectPortfolioEngine`：

- NPI/IPD 阶段门（必需交付物）；
- 挣值：PV/EV/AC、SPI/CPI、红/黄/绿健康；
- 风险评分：概率×影响、关键风险数、等级；
- 项目盈利：利润/毛利率/ROI/回收；
- 变更影响：自动批/上会；
- 非法参数拒绝。

边界：规则计算，不替代 PMO 决策；WBS/里程碑由任务系统承载。

测试：`tests/project-portfolio.php` 17 PASS。
