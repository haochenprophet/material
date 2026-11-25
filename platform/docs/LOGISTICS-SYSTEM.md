# 物流运单 / 轨迹 / SLA 系统

> 领域类：`app/Data/ShipmentTracker.php`
> 测试：`tests/shipment-tracker.php`（命令 `php material/platform/tests/shipment-tracker.php`）
> 版本：v1.32.0 起（PHI 单文件、无 Composer、无框架依赖）

## 1. 范围与边界

本模块负责**运单状态机、轨迹事件、SLA 判定、异常停留检测、多承运商档案**，
全部在内存中完成，输入输出均为 PHP 数组。

明确**不做**：

- 不接真实承运商，不调用任何外部 API（无 HTTP 客户端、无 SDK、无密钥）；
- 不写数据库、不建表、不执行任何删除（含 `DELETE` / `TRUNCATE` / `DROP`）；
- 不修改订单、库存、仓库、售后状态，只保存 `order_id` / `warehouse_id` / `return_of` 引用；
- 不负责支付、退款、理赔、运费计算。

## 2. 快速开始

```php
$tracker = new ShipmentTracker(); // 全局类，bootstrap 自动加载 app/Data/*.php

$tracker->createShipment([
    'tracking_no'  => 'SF1234567890',
    'carrier'      => 'SF',              // 必须已注册
    'order_id'     => 'SO-1001',         // 外部引用，只读
    'warehouse_id' => 'WH-SH-01',
    'created_at'   => '2026-11-20 09:00:00',
    'service_level'=> 'standard',
]);

$tracker->appendEvent('SF1234567890', [
    'status'      => 'picked_up',
    'occurred_at' => '2026-11-20 10:00:00',
    'location'    => '上海仓',
    'source'      => 'warehouse',
]);

$timeline = $tracker->timeline('SF1234567890'); // 结构化时间线
$sla      = $tracker->sla('SF1234567890');      // 结构化 SLA 结果
$report   = $tracker->report('SF1234567890');   // shipment + timeline + sla
```

构造函数可注入固定时钟与阈值，便于测试与回放：

```php
$tracker = new ShipmentTracker(
    static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-25 12:00:00'),
    ['dwell_hours' => 24, 'exception_dwell_hours' => 12, 'risk_ratio' => 0.2]
);
```

## 3. 领域模型

### 3.1 运单（Shipment）

| 字段 | 说明 |
|---|---|
| `tracking_no` | 运单号，**全局唯一**（跨承运商也不允许重复），6–40 位字母/数字/连字符 |
| `carrier` / `carrier_name` | 承运商代码 / 名称（来自注册表） |
| `direction` | `forward` 正向；`return` 退回 |
| `return_of` | 退回运单必须引用已存在的**正向**运单号 |
| `status` | 状态机当前状态，只能通过 `appendEvent()` 变更 |
| `service_level` | `standard` / `same_day` / `next_day` / `express`（可在承运商档案覆盖） |
| `sla_hours` | 本单承诺小时数（默认取承运商或服务等级） |
| `created_at` / `promised_at` | 创建时间 / 承诺送达时间（可显式传入） |
| `delivered_at` | 签收时间，未签收为 `null` |
| `order_id` / `warehouse_id` / `reference` | 外部引用，仅保存不修改 |
| `recipient` / `items` / `weight_kg` | 收件信息、明细、重量（只读载荷） |

`promised_at` 规则：显式传入时**必须晚于** `created_at`；否则按
`created_at + sla_hours` 自动生成。

### 3.2 轨迹事件（Event）

| 字段 | 说明 |
|---|---|
| `status` | 目标状态，必填 |
| `occurred_at` | 发生时间，默认当前时间；必须 ≥ 上一条事件，且不能超过当前时间 5 分钟以上 |
| `location` | 扫描地点 |
| `description` | 描述，默认取状态中文标签 |
| `source` | `carrier` / `warehouse` / `system` / `manual` / `adapter` |
| `reason_code` | **exception / returned / lost 必填** |
| `operator` | 操作人（可选） |
| `carrier` | 默认取运单承运商；显式传入时**必须一致** |
| `payload` | 原始报文映射（数组），用于审计，不参与状态判定 |

首条 `created` 事件在创建运单时自动写入，`seq` 从 1 开始单调递增。

### 3.3 承运商档案（Carrier Profile）

```php
$tracker->registerCarrier('TESTX', [
    'name' => '测试承运商',
    'sla_hours' => 24,
    'service_levels' => ['same_day' => 8], // 覆盖默认服务等级小时数
]);
```

内置承运商（标准服务小时数）：

| 代码 | 名称 | sla_hours |
|---|---|---|
| SF | 顺丰速运 | 48 |
| JD | 京东物流 | 48 |
| ZTO | 中通快递 | 72 |
| YTO | 圆通速递 | 72 |
| YUNDA | 韵达快递 | 72 |
| STO | 申通快递 | 72 |
| EMS | 中国邮政EMS | 96 |
| DBY | 德邦快递 | 96 |

未注册承运商创建运单会被拒绝；`carrierStats()` 输出各承运商货量、准时率、超时敞口。

## 4. 状态机

```text
created ──▶ picked_up ──▶ in_transit ──▶ out_for_delivery ──▶ delivered（终态）
   │            │              │                 │
   │            │              ├──▶ returned ◀───┤（终态）
   │            │              │
   │            └──▶ exception ◀┘
   │                    │
   │                    ├──▶ in_transit（恢复运输）
   │                    ├──▶ returned（终态）
   │                    └──▶ lost（终态）
   └──▶ cancelled（终态）
```

允许的跳转（`ShipmentTracker::allowedTransitions()`）：

| 当前状态 | 允许的下一状态 |
|---|---|
| `created` | `picked_up`、`exception`、`cancelled` |
| `picked_up` | `in_transit`、`returned`、`exception` |
| `in_transit` | `out_for_delivery`、`returned`、`exception` |
| `out_for_delivery` | `delivered`、`returned`、`exception` |
| `exception` | `in_transit`、`returned`、`lost` |
| `delivered` / `returned` / `cancelled` / `lost` | 无（终态） |

规则：

1. **跳级一律拒绝**，例如 `created → delivered`、`in_transit → delivered` 抛 `DomainException`；
2. 终态不允许再追加任何轨迹；
3. `in_transit`、`exception` 允许同状态重复事件（多次中转扫描 / 异常处理更新）；
   其他状态重复会被视为非法跳转；
4. 完全相同的事件（状态、时间、地点、描述均一致）视为重复推送，抛 `DomainException`。

## 5. SLA 口径

### 5.1 承诺时间

- 显式 `promised_at` 优先；否则 `created_at + sla_hours`；
- `sla_hours` 来源优先级：显式传入 > 承运商服务等级覆盖 > `SERVICE_LEVELS` 默认 > 承运商标准 SLA；
- 时区统一 `Asia/Shanghai`，时间输出 ISO 8601（如 `2026-11-22T09:00:00+08:00`）。

### 5.2 判定（`sla_status`）

| 情形 | `sla_status` | `on_time` | `is_overdue` | `basis` |
|---|---|---|---|---|
| 已签收且实际 ≤ 承诺 | `met` | `true` | `false` | `actual` |
| 已签收但实际 > 承诺 | `breached` | `false` | `true` | `actual` |
| 未签收且当前时间 > 承诺 | `breached` | `null` | `true` | `projected` |
| 未签收，进入承诺窗口最后 `risk_ratio`（默认 20%） | `at_risk` | `null` | `false` | `projected` |
| 未签收，仍在窗口前段 | `on_track` | `null` | `false` | `projected` |
| `returned` / `cancelled` / `lost` | `closed` | `null` | `false` | `none` |

口径说明：

- **准时率分母只含 `delivered`**；退回、取消、丢失不计入准时率，也不判超时；
- `delay_minutes`：已签收为实际超出分钟数；未签收超时为“当前时间已超出承诺”的**预计**延迟
  （`projected_delay = true`）；两者均未超时为 0；
- `remaining_minutes`：承诺时间 − 评估时间，可为负数；
- `estimated_delivery_at`：
  - 已签收 = 实际签收时间；
  - 未签收 = `max(当前时间, 最后一条轨迹时间) + sla_hours × 剩余里程比例`；
  - 剩余比例：`created 1.0 / picked_up 0.85 / in_transit 0.5 / out_for_delivery 0.15 / exception 0.6`；
  - 退回/取消/丢失为 `null`；
- 评估时点可显式传入（回放历史），默认取注入时钟。

## 6. 异常停留口径

`anomalies()` 输出四类（阈值可配置）：

| 类型 | 触发条件 | 严重级别 |
|---|---|---|
| `exception_dwell` | 相邻事件间停留在 `exception` 超过 `exception_dwell_hours`（默认 12h） | critical |
| `exception_open` | 当前仍为 `exception`，且停留超过 `exception_dwell_hours` | critical |
| `same_status_dwell` | 相邻事件同状态（如两次 `in_transit` 扫描）间隔超过 `dwell_hours`（默认 24h） | warning |
| `no_scan` | 未终态且距最后一条轨迹超过 `dwell_hours` | warning |

每条异常包含 `from_at` / `to_at` / `hours` / `threshold_hours` / `location` / `message`。
SLA 结果内嵌 `anomaly_count` 与 `anomalies`，可与时间线一起输出给运营看板。

## 7. 与订单 / 仓库 / 退换货的边界

| 上下文 | 本模块职责 | 不负责 |
|---|---|---|
| 订单 | 保存 `order_id` 引用；签收后供订单域查询 | 修改订单状态、金额、支付 |
| 仓库 | 接收 `source=warehouse` 的揽收/交接扫描；保存 `warehouse_id` | 库存扣减、库位分配、出库单 |
| 退换货（售后） | 接收 `returned` 轨迹；退回运单以 `direction=return` + `return_of` 新建，正向运单保持原状态 | 审批退货、判定责任、退款、理赔 |
| 财务 | 提供交付时间与 SLA 结果（只读） | 结算入账、运费对账、开票 |
| 集成 | 未来由适配器把承运商报文映射成本模块事件 | 直接调用外部 API、验签、重试（由适配器/Outbox 负责） |

关键约束：

- **正向运单签收后不可回写为退回**；退货物流是**新的反向运单**，通过 `return_of` 关联，
  这样正向签收事实与售后逆向流程互不污染；
- 仓库扫描只作为轨迹事件来源，不改变运单归属；
- 订单/售后状态变更由各自领域服务负责，本模块只输出事实与 SLA 判定。

## 8. 多承运商与未来适配器

当前多承运商仅体现为**注册表 + 档案（SLA、服务等级）**，运单创建与事件追加都走同一状态机，
不区分承运商专有状态。真实接入时的建议分层：

```text
CarrierAdapter（未来，不落地在本类）
├─ fetchTracking(trackingNo): array        拉取轨迹（轮询/定时）
├─ parseWebhook(rawBody, headers): array   验签 + 解析为标准事件
├─ pushShipment(shipment): array           下单/预约取件
├─ cancelShipment(trackingNo): bool        取消
└─ capabilities(): array                   支持的服务等级/退回/保价等
          │
          ▼ 标准化事件（本类输入）
ShipmentTracker::appendEvent($trackingNo, [
    'status' => 'in_transit',
    'occurred_at' => '2026-11-21T08:00:00+08:00',
    'location' => '杭州转运中心',
    'source' => 'adapter',
    'payload' => $rawPayload,   // 保留原始报文供审计
])
```

适配器接入原则：

- **幂等**：Webhook 重复推送依赖本类的重复事件检测 + 外部事件 ID 去重（建议 Outbox/Inbox 模式）；
- **重试与熔断**：复用平台 `CircuitBreaker` / `OutboxRepository`，不在领域类内做网络重试；
- **验签**：在适配器层完成，签名失败的事件禁止进入领域层；
- **字段映射**：承运商专有状态码 → 本类 9 个标准状态；未知状态映射为 `exception` 并带 `reason_code`；
- **只读原则**：适配器不回写订单/售后表。

## 9. 持久化说明（可选 SQLite）

本类默认**纯内存**。`exportState()` / `importState()` 提供纯数组快照，
调用方可自行落到 SQLite / 文件 / 队列：

```php
$state = $tracker->exportState();   // ['carriers' => ..., 'shipments' => ..., 'events' => ...]
$tracker2 = new ShipmentTracker();
$tracker2->importState($state);
```

- 本类**不建表、不执行 DDL/DML**，也不包含任何删除逻辑；
- 若未来落库，建议表：`shipment`、`shipment_event`（`tracking_no + seq` 唯一）、`shipment_carrier`；
- 清理/归档等删除动作必须遵循 `docs/DATABASE-DELETE-POLICY.md`（人工确认 + 备份 + 回滚）。

## 10. 输出结构

`timeline()`：

```text
{
  tracking_no, carrier, carrier_name, direction, status, status_label,
  event_count, first_at, last_at,
  events: [
    { seq, status, occurred_at, location, description, source, operator,
      reason_code, carrier, payload, label, elapsed_hours_from_prev }
  ]
}
```

`sla()`：

```text
{
  tracking_no, carrier, carrier_name, direction, status, status_label,
  order_id, warehouse_id, service_level, sla_hours,
  created_at, promised_at, last_event_at, evaluated_at,
  delivered_at, estimated_delivery_at, basis,
  sla_status, on_time, is_overdue, delay_minutes, projected_delay,
  remaining_minutes, sla_window_minutes, anomaly_count, anomalies[]
}
```

`report()` = `{ shipment, timeline, sla }`；`carrierStats()` 按承运商汇总
`total / open / delivered / on_time / late / closed_other / at_risk / overdue_open /
avg_delivery_hours / on_time_rate`。

## 11. 测试与验收

```bash
php -l material/platform/app/Data/ShipmentTracker.php
php -l material/platform/tests/shipment-tracker.php
php material/platform/tests/shipment-tracker.php
```

覆盖：正常全链路、异常恢复与超时签收、退回/取消终态、非法跳转、时间倒流、
运单号唯一性、未注册承运商、服务等级、退回引用校验、SLA 准时/超时/预计送达/
风险窗口、四类异常停留、多承运商汇总、纯数组快照迁移。当前 **PASS 43 / FAIL 0**。

## 12. 已知限制与后续

- 未接真实承运商与地图/轨迹 API，`estimated_delivery_at` 为按 SLA 比例推算的估算值；
- 未实现多段运输（干线+末端）与多包裹拆合单，`tracking_no` 与运单一对一；
- 未存储签收凭证（签名/照片），可由事件 `payload` 携带并在未来扩展；
- 异常停留阈值为固定配置，未来可按承运商/线路分别配置；
- 准时率当前按单量计算，未来可增加按金额、按客户等级的加权口径。
