# 全系统审计快照

生成时间：2026-11-26T21:05:52+08:00

## 代码

| 项 | 数量 |
|---|---:|
| PHP 文件（app） | 362 |
| 类 | 358 |
| 页面 | 79 |
| 路由 | 80 |
| 测试 | 341 |
| 迁移 | 191 |
| 文档 | 533 |
| TODO/FIXME | 6 |

## 数据库

```text
对象：167（表 162 / 视图 5）
索引：618
```

## 路由缺页面

无

## 最大文件

| 文件 | 字节 |
|---|---:|
| Router.php | 205594 |
| RfqEngine.php | 123860 |
| InvoiceTaxEngine.php | 104823 |
| AfterSalesService.php | 94516 |
| AlgorithmOptimization2000.php | 82405 |
| PricingEngine.php | 82086 |
| CreditTermsEngine.php | 77275 |
| GeneralLedger.php | 60551 |
| InventoryValuation.php | 57730 |
| Api.php | 53564 |

## 说明

- 本报告由 `platform/bin/system-audit.php` 只读生成。
- 路由统计来自 Router 的 view 映射；不含 API/动态路由。
- 数据库查询只读 information_schema，不修改数据。
