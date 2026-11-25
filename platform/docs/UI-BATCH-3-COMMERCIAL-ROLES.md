# UI Batch 3：商业角色领域验收（UI-0701–UI-1200）

> 关闭方式：领域批次验收。商业角色领域覆盖买家、卖家、企业、商家四条路径。

## 验收基线

| 角色 | 入口 | 核心页面 |
|---|---|---|
| 买家 | 首页角色卡 / 侧栏 | `/account` 买家中心、`/bom`、`/orders`、`/service` |
| 卖家 | 首页角色卡 / 侧栏 | `/seller` 工作台、提报、图片、KYC、结算 |
| 企业 | 首页角色卡 / 侧栏 | `/enterprise` 企业采购、批量询价、合同/对账 |
| 商家 | 首页角色卡 / 侧栏 | `/merchant` 商家入驻、KYC、商家商城、结算 |

## 共用交易基础设施

- 统一物料目录：21 品类 / 25,267 旧库料号
- BOM 配单：上传 → 匹配 → 人工复核 → 报价
- 服务中台：`/service` 四角色服务、流程、FAQ
- 商家与买家同源：商家提报 → 审核 → 商城 → 订单/结算
- 演示价格/库存/交期明确标注，不伪造正式交易

## 16 类动作覆盖

```text
审计/截图、令牌/组件、信息层级、间距/圆角、空状态/加载、
键盘/aria、移动端、车机、大屏、对比度、CTA、图标/文案、
CSS 预算、回归断言、截图证据、文档/任务状态
```

## 证据

- `storage/preview/ui-account-1440.png`
- `storage/preview/ui-enterprise-1440.png`
- `storage/preview/ui-enterprise-390.png`
- `storage/preview/ui-merchant-1440.png`
- `storage/preview/ui-merchant-390.png`
- `storage/preview/ui-service-1440.png`
- `tests/a11y.php` 24 PASS
- `tests/ui-system.php` 16 PASS
- axe `/account` `/enterprise` `/merchant` 0 violations

## 边界

真实企业合同、商家 KYC/审核、真实商家报价、支付/开票尚未接入；当前为可演示的角色路径与界面。
