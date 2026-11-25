# 多智能体并行执行协议

## 原则

- 主智能体（lead）负责：拆任务、分文件、集成、验证、提交、队列回填。
- 子智能体只写分配到的独立文件，互不修改共享文件。
- 主/子智能体不互相等待；完成后通过通知汇总。
- 本地算力不足时，使用 DeepSeek 服务端路由执行子任务。

## 路由

```text
provider: deepseek-account
model: deepseek-flash
```

## 隔离规则

- 每个子智能体固定 3 个文件：实现类、测试、文档。
- 禁止修改：`Router.php`、`verify.php`、`release-check.php`、Backlog、Loop 文档、数据库迁移。
- 禁止数据库写/删；测试使用纯数组或 SQLite 内存。
- 主智能体集成时统一补 verify/release 门禁。

## 当前并行波次

| 子智能体 | 领域 | 文件前缀 |
|---|---|---|
| payment-dev | 支付对账 | PaymentReconciliation |
| logistics-dev | 物流轨迹 | ShipmentTracker |
| project-task-dev | 项目/任务 | ProjectTaskBoard |
| pricing-dev | 价格 | PricingEngine |
| warehouse-dev | 多仓分配 | WarehouseAllocator |
| credit-dev | 信用/账期 | CreditTermsEngine |
| aftersales-dev | 售后/RMA | AfterSalesService |
| finance-dev | 复式总账 | GeneralLedger |
| inventory-cost-dev | 库存计价 | InventoryValuation |
| invoice-tax-dev | 发票税务 | InvoiceTaxEngine |
| search-export-dev | 搜索索引导出 | EnterpriseSearchIndexer |

## 集成验收

1. `php -l` 全部新类。
2. 每个测试命令独立运行，PASS/FAIL 记录。
3. 主智能体加入 `verify.php` / `release-check.php`。
4. 全量 `verify.php` 与 `release-check.php` 必须 PASS/READY。
5. 回填 Backlog AUT 任务并追加日志。
