# 全功能物料管理平台 · 总体蓝图

> 目标：从“物料交易站”升级为以物料为主线的 **供需—项目—研发—采购—仓储—生产—品质—成本—交付** 一体化平台。
> 功能目录：`FUNCTION-CATALOG-10000.md`；开发队列：`DEV-TASK-QUEUE-20000.md`。

## 1. 业务主线

```text
需求/商机
  → 供需匹配 / 询价 / 报价
  → 买家立项 / 项目 / NPI-IPD 阶段门
  → BOM / 替代料 / 工程物料 / 打样
  → MRP / 请购 / 采购 / 供应商交期
  → IQC / 入库 / 批次 / 库位 / 预留
  → 生产订单 / 排产 / 上料 / 下料 / 报工
  → IPQC / FQC / OQC / 不良 / 让步
  → 入库 / 发货 / 签收 / 对账 / 开票
  → 标准成本 / 实际成本 / 差异 / 项目核销
  → 售后 / 退换 / 追溯 / 复盘
```

物料主数据是唯一主线：项目、BOM、采购、库存、生产、品质、成本、时间线都引用同一物料/批次/供应商。

## 2. 领域模块

| 模块 | 核心对象 | 主要职责 |
|---|---|---|
| 供需与需求 | Demand、RFQ、Quote、Allocation | 需求归集、缺口、替代、分配、预测 |
| 买家与客户 | Buyer、Contact、Opportunity | 客户档案、商机、报价、信用、复购 |
| 卖家与供应商 | Supplier、Qualification、Scorecard | 准入、资质、报价、产能、交付、绩效 |
| 物料主数据 | Material、PartNumber、Brand、Package、Compliance | 料号、参数、替代、生命周期、质量 |
| 项目与 BOM | Project、BOM、BOMLine、ECO | 项目、版本、借用料、成本、变更 |
| NPI / IPD | Stage、Gate、Deliverable、Review | 概念/计划/开发/验证/发布/转产 |
| 工程与研发 | Sample、Validation、承认书、研发领料 | 打样、封样、验证、替代验证 |
| 工厂与生产 | ProductionOrder、Routing、Issue/Return、Report | 排产、上料/下料、报工、返工、完工 |
| 品质与检验 | Inspection、Defect、CAPA、Trace | IQC/IPQC/FQC/OQC、抽样、追溯、客诉 |
| 仓储与库存 | Warehouse、Lot、Stock、Reservation、Txn | 入库/出库/调拨/盘点/报废/周转 |
| 采购与供应链 | PR、PO、Delivery、MRP、Subcontract | 请购、采购、到货、补货、委外、物流 |
| 成本与财务 | StandardCost、ActualCost、Variance、Invoice | 成本、差异、费用、核销、预算、结算 |
| 订单与履约 | Order、Payment、Shipment、Return | 下单、付款、发货、签收、售后 |
| 时间线与协同 | Event、Milestone、Task、Risk、Doc | 项目周期、依赖、审批、提醒、复盘 |
| 数据/BI/运维 | Metric、Dashboard、Audit、Backup、Monitor | 指标、报表、质量、权限、告警 |
| 权限/安全/合规 | Role、Permission、Policy、AuditLog | 隔离、脱敏、签名、风控、合规 |
| 集成/API/多端 | API、Webhook、ERP/MES/WMS、Device | 导入导出、系统对接、桌面/手机/车机/大屏 |
| 服务与售后 | Ticket、SLA、Knowledge、Return | 工单、SLA、维修、客诉、满意度 |

## 3. NPI / IPD 时间线

### NPI（制造导入）

```text
概念 → 计划 → 开发 → 验证 → 试产 → 量产放行
```

每个阶段必须产出：物料清单、关键料风险、供应商可用性、验证报告、试产良率、量产放行审批。

### IPD（集成产品开发）

```text
Charter → Concept → Plan → Develop → Qualify → Launch → Lifecycle
```

每个 Gate 检查：

- 需求/市场/竞争
- 物料可获得性、交期、成本
- 质量/合规/认证
- 产能/工艺/测试
- 项目预算与风险

时间线事件统一写入 `sc_project_event`，关联项目、物料、批次、责任人、截止时间、状态；所有业务动作可回溯。

## 4. 数据模型（第一批）

| 表 | 作用 |
|---|---|
| `sc_project` | 项目/NPI/IPD 主表 |
| `sc_project_event` | 项目时间线事件 |
| `sc_demand` | 需求行（项目/物料/数量/交期） |
| `sc_inventory_lot` | 批次库存（数量/预留/成本/状态） |
| `sc_inventory_txn` | 库存流水（入/出/预留/释放/领料/退料） |
| `sc_inspection` | IQC/IPQC/FQC/OQC 检验 |
| `sc_production_order` | 生产订单 |
| `sc_material_issue` | 生产领料/退料 |

后续批次增加：供应商准入、采购单、BOM/ECO、MRP、成本、核销、KPI、审计。

设计原则：

- **追加式迁移**，不删除旧表/旧数据。
- 生产 MySQL、测试 SQLite；仓储层不依赖 MySQL JSON 函数。
- 核心数量变更用事务 + 行锁/乐观版本。
- 每条库存流水必须有来源单号与幂等键，防止重复扣减。
- 金额用 DECIMAL/整数分，禁止浮点累计。

## 5. 第一条垂直切片

```text
立项 → 需求 → 收料 → IQC → 入库 → 预留 → 生产领料 → 退料 → 完工
```

实现范围：

1. 迁移 `016_supply_chain_core.sql`（8 表）
2. 仓储 `PdoSupplyChainRepository`
3. 服务 `SupplyChainService`（项目/需求/收货/预留/领料/退料/检验）
4. 页面 `/projects`、`/supply-chain`（项目与物料驾驶舱）
5. 测试 `tests/supply-chain.php`（SQLite）
6. 基础证据：数量守恒、幂等、时间线、成本

## 6. 开发排程（20,000 任务）

| 阶段 | 优先级 | 范围 | 建议批次 |
|---|---|---|---|
| P0 | 地基 | 物料主数据、项目/BOM、库存台账、权限 | 第 1–4 批 |
| P1 | 交易链 | 需求/RFQ、供应商、采购、订单、NPI/IPD | 第 5–10 批 |
| P2 | 制造链 | 生产、品质、成本、核销、设备/上料 | 第 11–16 批 |
| P3 | 智能/多端 | BI、集成、多端、服务、性能 | 第 17–20 批 |

任务拆分：

```text
每个功能 = 后端/数据任务 + 前端/验收任务
P0/P1 先做领域与库存一致性，再开放 UI 写入
P2/P3 依赖 P0/P1 的物料、库存、项目主键
```

## 7. 多 Agent 分工

| Agent | 职责 | 写域 |
|---|---|---|
| lead | 架构、迁移、领域、集成、最终验收 | core |
| supply-auditor | 现有系统差距分析 | docs/gap |
| test-architect | 测试策略与验收矩阵 | docs/test |
| delivery-* | 按批次实现独立模块 | 分模块目录 |

约束：共享文件系统；任务写域不重叠；root 审阅最终 diff、跑测试、commit/tag。

## 8. 人工默认决策

- 生产环境：不触碰，先本地/预发。
- 真实支付/供应商/KYC：保持 sandbox/demo，标注边界。
- 数据：沿用 25,267 条 legacy_part 与演示报价。
- 远端 DeepSeek：无凭证时不伪造调用；本地执行，必要时再申请端点。
- 破坏性操作：不做；迁移只追加。

## 9. 完成定义

一条开发任务 DONE 必须同时具备：

1. 代码/迁移/页面落地
2. 测试通过（至少 SQLite/单元）
3. 权限/审计/异常路径
4. 文档/队列状态
5. 可回滚，不删除旧数据
