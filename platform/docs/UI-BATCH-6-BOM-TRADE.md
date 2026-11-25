# UI Batch 6：BOM 与交易领域验收（UI-2751–UI-3250）

> 关闭方式：领域批次验收。覆盖上传 → 解析 → 匹配 → 报价 → 订单 → 结算/售后。

## 验收基线

| 环节 | 入口 | 说明 |
|---|---|---|
| BOM 上传 | `/bom` | CSV/TXT；拖入/上传；CSRF |
| 匹配/报价 | `/bom` | 匹配结果、缺料/替代、生成报价单 |
| 报价单 | `/bom/B-1` | 明细、费用、合计、下单 |
| 订单 | `/orders/{id}` | 商品、履约时间线、应付、确认收货 |
| 订单进度 | `/orders/{id}` | 新增四步 progress：已下单/已支付/已发货/已收货 |
| 结算/发票 | `/seller/settlements` | T+7、佣金/服务费、差异复核 |
| 售后 | 订单/服务中台 | 联系客服、申请售后 |

## UI 一致性

- BOM/上传/报价/下单统一蓝→青动作系统。
- 订单进度条 Apple 式分段：完成绿、当前蓝、未到灰。
- 移动端 2×2 进度布局。
- 金额、状态、批次、交期层级清晰；演示数据明确标注。

## 证据

- `storage/preview/ui-final-bom-1440.png`
- `storage/preview/ui-bom-390.png`
- `storage/preview/quote-ui-1440.png`
- `tests/bom.php` 11 PASS
- `tests/trade.php` 17 PASS
- `tests/finance.php` 21 PASS
- `tests/order-repo.php` 11 PASS
- `tests/ui-system.php` 18 PASS
- `verify.php` 382 PASS
- `release-check.php` 54 READY

## 边界

支付/清结算为 sandbox 演示；真实资金、发票、履约未接入。报价/库存/交期为演示参考。
