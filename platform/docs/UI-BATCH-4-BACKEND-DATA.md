# UI Batch 4：后台与数据领域验收（UI-1201–UI-1700）

> 关闭方式：领域批次验收。覆盖订单服务、审核、信用、KYC、沙箱支付、佣金、品类质量、运维/版本。

## 验收基线

| 模块 | 入口 |
|---|---|
| 运营总览/订单 | `/admin/orders` + `admin-tabs` |
| 提报审核 | `/admin/listings` |
| 信用/商家 | `/admin/credits` |
| 商家 KYC | `/admin/kyc` |
| 沙箱支付 | `/admin/payments` |
| 佣金规则 | `/admin/commission` |
| 品类管理/质量 | `/admin/categories`、`/admin/category-quality` |
| 运维/版本 | `/trace`、`/api/v1/health` |
| 数据层 | 93 表；25,267 legacy_part；MySQL/SQLite 测试 |

## 后台 UI

- Apple 式分段模块 tabs；选中态 Blue；可横向滚动。
- KPI、筛选、订单表、异常提示。
- 移动端后台保留查看/审批；侧栏四组「后台与数据」集中入口。

## 证据

- `tests/admin-ui.php` 5 PASS
- `tests/ui-system.php` 17 PASS
- `tests/a11y.php` 24 PASS
- `verify.php` 382 PASS
- `release-check.php` 54 READY
- 截图：`storage/preview/apple-sidebar2-1440.png`（后台分组入口）

## 边界

真实 KYC/支付/生产数据库/监控平台未接入；当前为演示后台与沙箱流程。不伪造真实审核或资金结果。
