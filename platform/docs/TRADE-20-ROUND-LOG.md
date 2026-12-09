# 买卖双向 · 交易闭环 20 轮开发日志

> 目标：让买家可卖、卖家可买，围绕最快成交统一注册、入驻、交易、追溯、物流、质检、关闭与售后。

## 轮次记录

| 轮次 | 工作 | 状态 |
|---|---|---|
| R1 | 角色权限审计：发现买家/卖家固定职能限制 | 完成 |
| R2 | 买家增加销售权限（提报、上架、结算） | 完成 |
| R3 | 卖家增加采购权限（需求、报价、采购单） | 完成 |
| R4 | 增加 `Rbac::tradeCapabilities()` 买卖双向声明 | 完成 |
| R5 | 买家中心、买家订单增加「我要卖」 | 完成 |
| R6 | 卖家工作台增加「我要买」 | 完成 |
| R7 | `/register` 用户注册页 | 完成 |
| R8 | 注册落库 user/org/org_member/role | 完成 |
| R9 | 注册后自动登录 | 完成 |
| R10 | 演示模式数据库账号登录回退 | 完成 |
| R11 | 首页广告条双 CTA | 完成 |
| R12 | 用户注册与商家入驻同款、上下排列 | 完成 |
| R13 | 恢复首页底部原汇总框 | 完成 |
| R14 | 订单详情六阶段闭环面板 | 完成 |
| R15 | `TradeClosedLoopService` 阶段/下一动作 | 完成 |
| R16 | 物料追溯、物流、质检、售后深链 | 完成 |
| R17 | 统一交易闭环页面 `/trade/closed-loop` | 完成 |
| R18 | `TradeJourneyService` 兼容 M05 / 商城订单 | 完成 |
| R19 | 订单、物流、质检、追溯索引审计 | 完成 |
| R20 | 测试、i18n、HTTP 验证、提交 | 完成 |

## 全栈结构

```text
注册/入驻
  → 角色能力（买卖双向）
  → 报价/订单
  → 支付
  → 物料追溯 / BOM
  → 物流追踪
  → 品质检验
  → 交易关闭
  → 售后服务
```

## 关键文件

```text
app/Security/Rbac.php
app/Security/Auth.php
app/Domain/TradeClosedLoopService.php
app/Domain/TradeJourneyService.php
views/pages/register.php
views/pages/order.php
views/pages/trade-closed-loop.php
database/076_order_lifecycle.sql
database/079_after_sales_case.sql
database/103_shipment_events.sql
```

## 数据库原则

- 不删除、不截断、不重建业务表；
- 以 `order_no` 串联订单、物流、售后、追溯；
- 统一读取 `sc_trade_order` 与 `sales_order`，不强行破坏旧数据；
- 保留 append-only 事件表；
- 本轮无破坏性迁移。
