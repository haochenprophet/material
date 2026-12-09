# 交易闭环 · 角色与流程优化方案

## 目标

以最快达成交易为核心，打通：

```text
交易达成 → 物料追溯 → 物流追踪 → 品质检验 → 交易关闭 → 售后服务
```

## 角色能力（买卖双向）

角色不再固定为单一职能：

| 原角色 | 采购能力 | 销售能力 | 说明 |
|---|---|---|---|
| 买家 | 保留 | 新增 `listing.create` / `listing.view` / `settlement.view` | 买家可提报供货、开店、结算 |
| 卖家 | 新增 `quote.create` | 保留 | 卖家可发采购需求、比价、下单 |
| 管理员 | 全部 | 全部 | 平台运营 |

入口：

```text
买家中心 → 卖家工作台
卖家工作台 → 买家采购 / RFQ / 订单
```

权限仍由 `Rbac::can()` 统一判断，不新增角色或数据库表。

## 首页增长入口

搜索框下方供给广告条：

```text
120+ 源头工厂/机构
1,200+ 活跃买家
100% 货值 ≥5,000 元批次全检

[商家入驻] [用户注册]
```

用户注册页：

```text
/register
```

一次注册同时获得采购与销售能力；商家认证、KYC、交易权限按平台流程逐步开通。

## 订单详情交易闭环

订单详情页新增六阶段工作区：

| 阶段 | 数据来源 | 主要入口 |
|---|---|---|
| 交易达成 | `sc_trade_order` / `sales_order` | 订单确认、支付 |
| 物料追溯 | 订单物料 / Trace / BOM | `/trace?order_no=...` |
| 物流追踪 | `shipment` / `shipment_event` | `#shipment` |
| 品质检验 | 质检 / AQL / 规格验证 | `/quality/analytics?order_no=...` |
| 交易关闭 | 订单完成 / 结算 | 订单详情动作区 |
| 售后服务 | `sc_after_sales_case` | `/buyer/after-sales?order_no=...` |

阶段状态由 `TradeClosedLoopService` 统一计算：

```text
done / current / pending / closed
```

订单详情同时给出「下一动作」：

```text
待支付 → 完成支付
已支付 → 安排发货
已发货 → 确认收货
已收货 → 结算并关闭
```

## 全栈关系图

```mermaid
flowchart LR
  RFQ[需求 / RFQ] --> Q[报价比价]
  Q --> O[交易订单]
  O --> P[支付]
  P --> M[物料追溯 / BOM]
  M --> LOG[发货 / 物流]
  LOG --> QC[品质检验 / AQL]
  QC --> CLOSE[收货 / 结算 / 关闭]
  CLOSE --> AS[售后服务]
  AS --> RFQ

  O -.-> TE[sc_trade_order_event]
  O -.-> SE[sales_order / shipment / shipment_event]
  O -.-> TR[trace / BOM / 物料来源]
  O -.-> QI[quality inspection]
  O -.-> AC[sc_after_sales_case]
```

## 数据库与核心优化建议

- 以 `order_no` 作为跨模块关联键；
- `sc_trade_order` 负责 M05 生命周期状态机；
- `sales_order` / `shipment` 负责历史交易与物流；
- 保留 append-only 事件表，关闭/取消只改状态，不删除数据；
- 继续使用现有索引：
  - `sc_trade_order`：`uk_sc_trade_order_no`、`idx_sc_trade_order_buyer_status`
  - `sc_trade_order_event`：`idx_sc_trade_order_event_cursor(order_no,id)`
  - `sales_order`：`uk_order_no`、`idx_order_buyer_user_status`
  - `shipment`：`uk_shipment_no`、`idx_shipment_order(order_id)`
  - `shipment_event`：`idx_shipment_event_shipment(shipment_id,occurred_at)`
  - `sc_inspection`：`idx_sc_inspection_lot(lot_id,created_at)`、`idx_sc_inspection_result`
  - `material_provenance`：`uk_prov_trace(trace_code)`、`uk_prov_material`
- 后续可评估统一订单主键、将 `sc_trade_order` 作为唯一交易入口；本轮不执行任何删除或破坏性迁移。

## 验证

```bash
php material/platform/tests/dual-role-register.php
php material/platform/tests/trade-closed-loop.php
php material/platform/tests/home-supply-ad.php
php material/platform/bin/verify.php
```
