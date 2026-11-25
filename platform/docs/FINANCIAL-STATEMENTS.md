# 财务报表（AUT-502/504/505/507）

`FinancialStatementsEngine`：

- 应收账龄（current / 1–30 / 31–60 / 61–90 / 90+）；
- 利润表：毛利、EBT、税、净利、毛利率；
- 现金流：经营/投资/筹资/净额；
- 试算平衡：借方=贷方；
- 预算差异：金额/比例/超支；
- 非法数据拒绝。

边界：规则计算，不替代总账/税务；发票与税务由 InvoiceTaxEngine 处理。

测试：`tests/financial-statements.php` 16 PASS。
