# 买卖双向 · 交易闭环 20 项任务闭环

> 目标：同时推动买家、卖家入驻；角色不固定为单一职能；以最快达成交易为核心，打通交易、追溯、物流、质检、关闭、售后。

| # | 任务 | 状态 | 交付 |
|---|---|---|---|
| 01 | 角色能力审计 | 完成 | 买家/卖家权限对照，发现固定职能限制 |
| 02 | 买家销售能力 | 完成 | `listing.create` / `listing.view` / `settlement.view` |
| 03 | 卖家采购能力 | 完成 | `quote.create` 等采购权限 |
| 04 | 买卖双向能力声明 | 完成 | `Rbac::tradeCapabilities()` |
| 05 | 买家页面“我要卖”入口 | 完成 | `/account`、`/buyer/orders` |
| 06 | 卖家工作台“我要买”入口 | 完成 | `/seller` → `/buyer/requirements` |
| 07 | 用户注册页面 | 完成 | `/register` |
| 08 | 注册账号落库 | 完成 | user + org + org_member + role |
| 09 | 演示模式注册登录回退 | 完成 | DB 账号可在 demo 模式登录 |
| 10 | 注册账号自动登录 | 完成 | 注册成功后进入平台 |
| 11 | 首页广告双 CTA | 完成 | 商家入驻 + 用户注册 |
| 12 | 广告按钮样式统一 | 完成 | 商家入驻下方同款用户注册 |
| 13 | 底部汇总框恢复 | 完成 | 保留原三组统计卡 |
| 14 | 交易闭环领域服务 | 完成 | `TradeClosedLoopService` |
| 15 | 六阶段订单面板 | 完成 | 订单详情展示六阶段 |
| 16 | 下一动作引擎 | 完成 | 支付/发货/收货/结算 |
| 17 | 物料/物流/质检/售后深链 | 完成 | trace、shipment、quality、after-sales |
| 18 | 数据库与索引审计 | 完成 | 核对现有订单、事件、物流、质检、追溯索引 |
| 19 | 测试与 i18n | 完成 | 单元、页面、a11y、perf、i18n |
| 20 | 全量回归与提交 | 完成 | verify + git commit |

## 业务流程

```text
注册 / 入驻
  → 买家或卖家发起需求
  → 报价 / 比价 / 下单
  → 支付
  → 物料追溯 / BOM / 来源
  → 发货 / 物流事件
  → 品质检验 / AQL
  → 收货 / 结算 / 关闭
  → 售后服务 / 复购
```

## 角色矩阵

```text
买家：可买 + 可卖
卖家：可卖 + 可买
企业 / 商家：按认证结果逐步开通
质检 / 财务 / 研发 / NPI / 管理员：按职能与权限矩阵协作
```

## 验证

```bash
php material/platform/tests/dual-role-register.php
php material/platform/tests/trade-closed-loop.php
php material/platform/tests/home-supply-ad.php
php material/platform/tests/a11y.php
php material/platform/tests/perf.php
php material/platform/bin/verify.php
```
