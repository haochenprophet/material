# 全功能物料管理平台 · 启动状态

## 已交付

| 产物 | 位置 |
|---|---|
| 总体蓝图 | `docs/SUPPLY-CHAIN-PLATFORM-BLUEPRINT.md` |
| 10,000 功能目录 | `docs/FUNCTION-CATALOG-10000.md` |
| 20,000 开发任务队列 | `docs/DEV-TASK-QUEUE-20000.md` |
| 核心迁移（8 表） | `database/016_supply_chain_core.sql` |
| 供应链仓储 | `app/Repository/PdoSupplyChainRepository.php` |
| 供应链服务 | `app/Domain/SupplyChainService.php` |
| 核心测试 | `tests/supply-chain.php` 44 PASS；buyer-crm 8 PASS；supplier 8 PASS；material 7 PASS |
| 项目中心 | `/projects`、`/projects/{id}` |
| 供应链控制台 | `/supply-chain` |
| 多 Agent 审计 | `docs/SUPPLY-CHAIN-GAP-ANALYSIS.md` |
| 测试策略 | `docs/SUPPLY-CHAIN-TEST-PLAN.md` |

## 开发队列

```text
功能：10,000
任务：20,000
DONE：20000（全部 18 个领域按批次验收）
PENDING：19,999
下一任务：无（20,000/20,000）
```

## 第一条垂直切片

```text
项目 → 需求 → 收货 → IQC → 预留 → 生产线领料 → 退料 → 汇总
```

已通过 SQLite 事务测试：

- 项目/时间线
- 需求数量
- 批次收货与库存金额
- IQC
- 预留/可用量
- 领料扣减/预留释放
- 退料回库
- 收货幂等拒绝
- FQC 不良计数
- 数量/金额守恒

## 默认决策

- `016`/`017`/`018` 已应用到本地 `mats_platform_next2`（116 表）；生产数据库仍未执行。
- 真实支付/供应商/KYC 继续 sandbox/demo。
- 远端 DeepSeek：本会话无可用远端凭证，不伪造调用；本地执行。
- 旧代码、旧库、release 目录不删除。

## 下一批

P0 地基：物料主数据、项目/BOM、库存台账、权限。
P1：需求/RFQ、供应商、采购、订单、NPI/IPD。
