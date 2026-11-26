# Agent Team Registry

保存时间：2026-11-26T14:08:41+08:00 Asia/Shanghai

## 自动加载策略

根 Agent 在新开发任务开始时执行：

```text
php material/platform/bin/agent-team-boot.php --validate
php material/platform/bin/agent-team-boot.php --plan
```

按 `launch_policy.waves` 分批 spawn；子 Agent 不得再次 spawn 整个团队。

## 花名册

| Agent | 领域 | 状态 | 胶囊 |
|---|---|---|---|
| `market-research` | 电子物料市场与竞品调研 | inactive | `material/platform/docs/agents/market-research.md` |
| `compliance-research` | 平台合规与交易结构调研 | inactive | `material/platform/docs/agents/compliance-research.md` |
| `supply-auditor` | 供应链缺口审计 | inactive | `material/platform/docs/agents/supply-auditor.md` |
| `test-architect` | 供应链测试规划 | inactive | `material/platform/docs/agents/test-architect.md` |
| `payment-dev` | 支付系统支付/对账模块 | inactive | `material/platform/docs/agents/payment-dev.md` |
| `logistics-dev` | 物流轨迹与 SLA 模块 | inactive | `material/platform/docs/agents/logistics-dev.md` |
| `project-task-dev` | 项目与任务管理系统模块 | inactive | `material/platform/docs/agents/project-task-dev.md` |
| `pricing-dev` | 价格管理系统模块 | running | `material/platform/docs/agents/pricing-dev.md` |
| `warehouse-dev` | 分布式仓库分配模块 | inactive | `material/platform/docs/agents/warehouse-dev.md` |
| `credit-dev` | 信用账期与 AR 账龄引擎 | inactive | `material/platform/docs/agents/credit-dev.md` |
| `aftersales-dev` | 履约售后 RMA 引擎 | inactive | `material/platform/docs/agents/aftersales-dev.md` |
| `finance-dev` | 复式总账与财务报表引擎 | inactive | `material/platform/docs/agents/finance-dev.md` |
| `inventory-cost-dev` | 库存计价 FIFO/加权平均 | inactive | `material/platform/docs/agents/inventory-cost-dev.md` |
| `invoice-tax-dev` | 发票税务引擎 | inactive | `material/platform/docs/agents/invoice-tax-dev.md` |
| `search-export-dev` | 企业搜索索引导出器 | inactive | `material/platform/docs/agents/search-export-dev.md` |
| `rfq-dev` | 采购 RFQ 询价引擎 | inactive | `material/platform/docs/agents/rfq-dev.md` |
| `tiering-dev` | 买卖家分层权益引擎 | inactive | `material/platform/docs/agents/tiering-dev.md` |
| `supplier-dev` | 供应商准入资格引擎 | inactive | `material/platform/docs/agents/supplier-dev.md` |
| `buyer-seller-research` | 买家卖家服务市场调研 | inactive | `material/platform/docs/agents/buyer-seller-research.md` |
| `merchant-enterprise-research` | 商家企业服务市场调研 | inactive | `material/platform/docs/agents/merchant-enterprise-research.md` |
| `arch-auditor` | 代码架构全面审计 | inactive | `material/platform/docs/agents/arch-auditor.md` |
| `db-auditor` | 数据库结构全面审计 | inactive | `material/platform/docs/agents/db-auditor.md` |
| `biz-auditor` | 商业模型全面审计 | inactive | `material/platform/docs/agents/biz-auditor.md` |
| `payment-architect` | 支付体系方案推演 | inactive | `material/platform/docs/agents/payment-architect.md` |
| `payment-security` | 支付安全与对账审计 | inactive | `material/platform/docs/agents/payment-security.md` |
| `db-schema-agent` | Schema/约束域 Agent | inactive | `material/platform/docs/agents/db-schema-agent.md` |
| `db-query-agent` | 查询/索引/搜索 Agent | inactive | `material/platform/docs/agents/db-query-agent.md` |
| `db-external-agent` | 外部数据库目录/集成 Agent | inactive | `material/platform/docs/agents/db-external-agent.md` |
| `db-lifecycle-agent` | 数据生命周期/租户安全 Agent | inactive | `material/platform/docs/agents/db-lifecycle-agent.md` |
| `douyin-research` | 抖音互动与网站优化研究 Agent | inactive | `material/platform/docs/agents/douyin-research.md` |
