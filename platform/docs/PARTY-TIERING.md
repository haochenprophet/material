# 买家/卖家分层与权益（AUT-070）

- 规则版本：`party-tiering/v1`
- 领域类：`material/platform/app/Data/PartyTiering.php`
- 测试：`material/platform/tests/party-tiering.php`（27 PASS / 0 FAIL）
- 范围：**纯数组输入输出、无 Composer、不访问数据库、不写任何表**；只输出可解释的分层/权益/审计结果，由调用方决定落库与生效时机。
- 不做：不改 `Router`、`verify`、`release`、backlog；不执行任何数据库删除。

## 1. 等级定义

综合分 0–100，按分数线降级；`S` 最高、`D` 最低。

| 等级 | 定位 | 最低综合分 | 升级保护期 | 佣金折扣 | 流量权重 | 服务费减免 | 账期（天） |
|---|---|---|---|---|---|---|---|
| S | 战略 | 90 | 90 天 | 20% | 1.50 | 100% | 60 |
| A | 核心 | 75 | 60 天 | 15% | 1.30 | 50% | 45 |
| B | 成长 | 60 | 30 天 | 10% | 1.15 | 25% | 30 |
| C | 观察 | 45 | 15 天 | 5% | 1.05 | 0% | 15 |
| D | 风险 | 0 | 0 天 | 0% | 1.00 | 0% | 0 |

- `levels()` 按最低分降序返回完整定义；`level('A')` 返回单级视图。
- 等级只由综合分与下述规则决定，不直接复用 `sc_enterprise.credit_level`（后者是 `new/A/B/C/D` 的信用评级，语义不同）。

## 2. 评分模型（RFM + 交易额 + 订单数 + 信用分）

### 输入 `metrics`

| 字段 | 含义 | 缺省 |
|---|---|---|
| `recency_days` | 距最近一次交易/活跃天数 | 180（窗口上限，即 RPN=0 分） |
| `frequency_90d` | 近 90 天订单频次 | 0 |
| `monetary_180d` | 近 180 天交易额（GMV） | 0 |
| `order_count` | 累计订单数 | 0 |
| `credit_score` | 信用分 0–100 | 缺失按中性 50 计并写入原因 |
| `refund_rate` | 退款率 0–1（仅风险判定） | 不参与评分 |
| `dispute_count` | 争议数（仅风险判定） | 不参与评分 |

### 维度归一化（各 0–100）

| 维度 | 公式 |
|---|---|
| R `recency` | `clamp(100 - recency_days / 180 * 100, 0, 100)` |
| F `frequency` | `clamp(frequency_90d / 20 * 100, 0, 100)` |
| M `monetary` | `clamp(monetary_180d / 1,000,000 * 100, 0, 100)` |
| O `orders` | `clamp(order_count / 500 * 100, 0, 100)` |
| C `credit` | `clamp(credit_score, 0, 100)` |

### 角色权重

| 维度 | 买家 buyer | 卖家 seller | both（均值） |
|---|---|---|---|
| R | 0.25 | 0.15 | 0.20 |
| F | 0.15 | 0.20 | 0.175 |
| M | 0.20 | 0.25 | 0.225 |
| O | 0.10 | 0.15 | 0.125 |
| C | 0.30 | 0.25 | 0.275 |
| 合计 | 1.00 | 1.00 | 1.00 |

`综合分 = round(Σ 维度分 × 权重, 2)`。同一组指标下买家/卖家可能落在不同等级（示例：R94.44/F50/M50/O20/C80 → 买家 67.11 分 B 级，卖家 59.67 分 C 级）。

负值指标按 0 计并在 `reasons` 说明；`credit_score` 缺失按 `neutral_credit=50` 计。

## 3. 升级 / 降级 / 保护期

| 场景 | 规则 |
|---|---|
| 首次分层 | `current_tier` 为空 → `initial`，直接采用候选等级；若触发风险指标则直接定 D |
| 升级 | 候选等级 rank > 当前 rank，且 `综合分 ≥ 候选等级最低分 + 3`（升级缓冲），否则维持原级 |
| 降级 | 候选等级 rank < 当前 rank，且 `综合分 < 当前等级最低分 - 5`（降级缓冲），否则维持原级，避免边界抖动 |
| 保护期 | 升级后按新等级 `protection_days` 保护（S 90 / A 60 / B 30 / C 15 天）；保护期内禁止降级，输出 `protected=true` 与剩余天数 |
| 保护期起算 | 调用方传入 `last_upgrade_at`；`assess()/apply()` 返回 `next_context.last_upgrade_at` 供下次传入 |
| 风险强制降级 | 信用分 < 40、退款率 ≥ 25%、争议数 ≥ 3 任一命中：当前非 D 时直接降至 D，`forced=true`，**跳过保护期**；已在 D 则维持并记录风险原因 |
| 维持 | 同等级区间或缓冲未突破 → `hold`，不写变更审计 |

边界示例：分数 75（候选 A）在当前 C 时因升级缓冲未满维持 C；分数 78 升至 A。当前 B 时分数 55 维持 B、54 降至 C。

## 4. 权益计算

`benefits(string $tier, array $quote = [], string $role = 'seller')`，`quote` 可选：

| 字段 | 默认 | 含义 |
|---|---|---|
| `gross` | 1000 | 计费基数 |
| `base_commission_rate` | 0.10 | 基础佣金率 |
| `base_service_fee_rate` | 0.02 | 基础服务费率 |
| `base_credit_term_days` | 0 | 基础账期 |

| 权益 | 公式 |
|---|---|
| 佣金 | `effective_rate = base × (1 - 佣金折扣)`；`amount_after = gross × effective_rate`，`saving = amount_before - amount_after` |
| 流量 | `weight` 直接取等级配置，`exposure_boost_pct = (weight - 1) × 100` |
| 服务费 | `effective_rate = base × (1 - 服务费减免)`；节省额同上 |
| 账期 | `days = max(base_credit_term_days, 等级账期)`；`extension_days = days - base` |
| 总节省 | `fee_saving_total = 佣金节省 + 服务费节省` |

示例：S 级、gross=1000、基础佣金 10%、基础服务费 2% → 佣金 8%（省 20）、服务费 0（省 20）、流量 1.5 倍、账期 60 天、总节省 40。

## 5. 输出与审计

`assess()` 返回（`apply()` 额外写审计）：

| 字段 | 说明 |
|---|---|
| `party_id` / `role` | 主体与角色 |
| `score` / `components` / `weights` | 综合分与可解释维度 |
| `candidate_tier` | 纯分数线候选等级 |
| `previous_tier` / `tier` | 变更前/最终等级（key/label/rank/min_score/protection_days） |
| `direction` | `initial` / `upgrade` / `downgrade` / `hold` |
| `forced` / `protected` | 是否风险强制、是否被保护期阻断降级 |
| `protection` | `active`、`until`、`days_left`、`days` |
| `benefits` | 佣金/流量/服务费/账期结构化权益 |
| `reasons` | 结构化原因文本列表 |
| `next_context` | 下次调用应回传的 `current_tier` / `last_upgrade_at` / `protection_until` |
| `evaluated_at` / `rule_version` | 评估时间与规则版本 |

审计记录（内存数组，`apply()` 仅在 `initial/upgrade/downgrade` 时写入，`hold` 不写）：

`id`、`at`、`party_id`、`role`、`from_tier`、`to_tier`、`direction`、`score`、`candidate_tier`、`forced`、`protected`、`reasons`、`rule_version`。

读取：`auditLog()`、`lastAudit()`；测试可用 `resetAudit()` 清空内存记录。生产落库（如 `party_tier_event`）由仓储层负责，本类不写库。

## 6. 与 sc_enterprise / commission / settlement 的映射边界

### 6.1 `sc_enterprise`（企业主数据）

- 现状字段（`database/032_commercial_enterprise.sql`）：`enterprise_type`（buyer/seller/both）、`scale`、`credit_level`（new/A/B/C/D）、`status`、`employee_count` 等。
- **只读映射**：`enterprise_type` → 本类 `role`（both 使用买家/卖家权重均值）；`credit_level` 不能直接当 `credit_score`（评级 vs 分数），需要外部评分表换算后作为 `credit_score` 输入；`scale`/`employee_count` 仅作分层参考，不直接决定等级。
- **本类不写 `sc_enterprise`，也不把分层结果回写该表**。分层是独立快照/事件；若后续落库，建议新增 `party_tier_snapshot`（当前等级、分数、权益快照）与 `party_tier_event`（审计），由 Repository 层写入，**本任务不建表、不改 schema**。
- 主体标识用字符串 `party_id` 传递（可对应 `sc_enterprise.id`/`code`），本类不查询企业是否存在。

### 6.2 `commission`（佣金规则/计算）

- 现状：`commission_rule`（类目 + 卖家类型 + 生效日期，`rule_key`+`version`）→ `PdoCommissionRuleRepository` 解析 → `CommissionCalculator::calculate()` 计算。
- **边界**：本类只输出 `commission.discount` / `commission.effective_rate` / `saving`，作为佣金规则解析后的**费率输入**（或在规则层按 `party_tier` 叠加折扣）；**不写 `commission_rule`、不新增规则版本、不替代 `CommissionCalculator` 的 min/max fee 与金额计算**。
- 最终订单佣金仍以 `CommissionCalculator`/结算流程为准；本类结果是“应享折扣”，不是应收金额凭证。

### 6.3 `settlement`（结算/账期）

- 现状：`SettlementService::fromOrder()` 复用 `Pricing::consignment()`，生成结算单（pending）并状态流转；佣金、质检、物流、退款在结算侧计算。
- **边界**：本类输出 `service_fee.effective_rate`、`credit_term.days`、`fee_saving_total`，供结算/信用账期服务作为**参数**使用；**不创建 `settlement`/`settlement_line` 行、不改变结算状态、不记账、不发起放款**。
- 账期只给“可享天数”，实际授信、风控、逾期与 AR 账龄由 `CreditTermsEngine`/结算服务负责；两者冲突时以结算/风控服务为准。
- 调用顺序建议：读取 `sc_enterprise` → 汇总指标 → `assess()/apply()` → 持久化快照与审计 → 把 `benefits` 作为报价/结算参数传给佣金与结算服务。幂等键建议 `party_id + evaluated_at + rule_version`。

### 6.4 数据所有权

| 数据 | 唯一来源 | 本类是否写 |
|---|---|---|
| 企业主数据/信用评级 | `sc_enterprise` | 否（只读输入映射） |
| 分层等级/分数/权益快照 | 本类输出，仓储层落库 | 否（纯内存输出） |
| 佣金规则与金额 | `commission_rule` + `CommissionCalculator` | 否 |
| 结算单/账期/资金 | `SettlementService` + 信用账期服务 | 否 |
| 分层变更审计 | 本类内存 `auditLog()`，生产由仓储落库 | 否（不落库） |

## 7. 测试

```bash
php material/platform/tests/party-tiering.php
```

覆盖 27 条：等级定义/分数线边界、买卖家权重差异、首次分层、升级缓冲（75 维持 / 78 升级）、降级缓冲（56、55 维持 / 54 降级）、保护期阻断与到期、风险强制降 D 跳过保护期、S/A/D 权益（佣金/流量/服务费/账期）、信用分缺失兜底、审计（initial/upgrade/hold）、非法角色/等级/信用分/日期/费率拒绝。

## 8. 限制与回滚

- 规则为领域默认值，可经构造函数 `$config` 覆盖（等级、权重、缓冲、目标值、风险阈值）；生产调参需财务/运营复核。
- 不处理多币种、税费、活动叠加、跨主体合并；这些属于佣金/结算/财务域。
- 本任务只新增三个文件，零数据库变更；回滚只需删除：
  - `material/platform/app/Data/PartyTiering.php`
  - `material/platform/tests/party-tiering.php`
  - `material/platform/docs/PARTY-TIERING.md`
