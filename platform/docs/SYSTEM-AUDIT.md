# 全系统审计快照

生成时间：2026-11-25T22:01:58+08:00

## 代码

| 项 | 数量 |
|---|---:|
| PHP 文件（app） | 117 |
| 类 | 114 |
| 页面 | 51 |
| 路由 | 52 |
| 测试 | 104 |
| 迁移 | 53 |
| 文档 | 168 |
| TODO/FIXME | 4 |

## 数据库

```text
对象：141（表 138 / 视图 3）
索引：498
```

## 路由缺页面

无

## 最大文件

| 文件 | 字节 |
|---|---:|
| RfqEngine.php | 123860 |
| InvoiceTaxEngine.php | 104823 |
| AfterSalesService.php | 94516 |
| CreditTermsEngine.php | 77275 |
| Router.php | 74383 |
| GeneralLedger.php | 60551 |
| InventoryValuation.php | 57730 |
| ProjectTaskBoard.php | 40940 |
| SupplierQualification.php | 39646 |
| EnterpriseSearchIndexer.php | 39357 |

## 说明

- 本报告由 `platform/bin/system-audit.php` 只读生成。
- 路由统计来自 Router 的 view 映射；不含 API/动态路由。
- 数据库查询只读 information_schema，不修改数据。
