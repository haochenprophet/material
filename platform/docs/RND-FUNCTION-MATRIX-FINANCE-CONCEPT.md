# 研发职能矩阵 × 财务 × 产品概念聚合（迭代 3）

> 目标来源（1000 轮目标第 2 轮）：融合研发相关财务管理、RD 职能矩阵每个职能的工作事项管理、全部职能成功聚合成最终产品理念/功能开发。
> 范围：纯函数引擎 + 测试 + 数据模型方案；本轮不做破坏性变更。

## 1. 12 个 RD 职能

产品定义、硬件架构、结构机构、散热、电池续航、软件系统、固件/EC、供应链、质量、制造工艺、研发财务、项目管理。

每个职能声明 3 项核心交付物，工作事项必须能映射到交付物才算覆盖。

## 2. 工作事项模型

```json
{"function":"thermal","title":"热设计评审","status":"done","critical":true,"deliverable":"热仿真","owner":"张工","evidence":"报告URL/ID"}
```

- 状态：`planned / in_progress / done / blocked / cancelled`；
- 关键事项未完成 → 职能缺口；
- 完成且交付物匹配 → 覆盖率上升；
- 无事项/关键阻断/交付物缺口 → 缺口清单。

## 3. 研发财务模型

输入：`budget / committed / spent / forecast / unit_cost / price / volume`。

输出：
- `burn_rate=spent/budget`；`variance=budget−forecast`；
- `over_budget=forecast>budget` → **risk + blocker**；
- burn>80% → **watch + warning**；单台毛利<0 → warning；
- `unit_margin=price−unit_cost`、`margin_pct`、`program_margin`。

## 4. 最终产品概念聚合

概念特性：`name/function/status(defined|validated|blocked|dropped)/critical/evidence`。

聚合规则：
1. 关键特性未 `validated` 或无证据 → blocker；
2. 9 个概念必需职能（产品/硬件/结构/散热/电池/软件/质量/制造/财务）任一“无工作事项” → blocker；
3. 财务超预算 → blocker；
4. 其他职能缺口/阻断特性 → warning；
5. 分数 `100 − 15×关键缺口 − 8×缺失职能 − 5×阻断特性 − 财务扣分`，clamp 0–100；
6. `ready` 仅当 blocker 为空；`all_functions_aggregated` 仅当无缺失职能且无关键特性缺口。

## 5. 本轮实现（迭代 3–5）
- 新增 `app/Data/RndFunctionMatrixEngine.php`：
  - `FUNCTIONS`/`ITEM_STATUSES`/`FEATURE_STATUSES`/`CONCEPT_FUNCTIONS`；
  - `functionMatrix()`、`financeSummary()`、`conceptReadiness()`、`dashboard()`；
- 新增 `database/134_rnd_function_matrix.sql`：3 张表（仅 CREATE）；
- 新增 `app/Repository/PdoRndFunctionMatrixRepository.php`：事项/特性/财务快照读写、`engineInput()`；
- 测试：`rnd-function-matrix` **26 PASS**、`rnd-function-matrix-repository` **27 PASS**；
- 既有 `RndExcellenceEngine` 硬件门禁保留，互不覆盖。

## 6. 后续（迭代 4+）

1. 迁移 134：`sc_rnd_function_item`、`sc_rnd_concept_feature`、`sc_rnd_finance_snapshot`（仅 CREATE）；
2. 仓储/事件哈希链/页面工作台（RD 职能矩阵、财务卡、概念就绪）；
3. 与 NPI 阶段门禁、R&D 卓越门禁聚合；
4. 权限/密级/导出；财务口径由财务 BP 确认。

## 7. 非目标

- 不替代财务总账/ERP；
- 不做自动投资决策；
- 不删除历史数据；财务快照只追加。

## 8. 迭代 25：财务预警（REQ-EXC-044）

`financeSummary` 在保留 `warnings`/`blockers` 的同时输出分级 `alerts`：

| code | severity | 触发 |
|---|---|---|
| forecast_over_budget | error | 有预算且预测>预算 |
| actual_over_budget | error | 有预算且实耗>预算 |
| burn_rate_high | warning | 实耗/预算>80% |
| forecast_near_budget | warning | 预测>预算 90% 且未超 |
| missing_budget | warning | 无预算但已有实耗 |
| margin_negative | warning | 单台毛利<0 |
| margin_thin | warning | 0≤毛利率<5% |
| committed_over_budget | warning | 承诺>预算 |

页面以 `Finance alerts:` 列表展示，`data-severity` 可做配色；财务 BP 只解释阈值，不替代总账/ERP。

## 9. 迭代 29：只读下一步行动（REQ-EXC-048）

`RndFunctionMatrixPageData::nextActionsFromData()` 从矩阵缺口、概念阻断、硬件未 ready payload、财务 error alerts、重复录入、覆盖率生成 **Top 5** 行动（P1/P2），页面只展示链接，不自动执行、不删除任何数据。

## 10. 迭代 30：事项状态流转（REQ-EXC-049）

- 迁移规则：`planned→in_progress/done/blocked/cancelled`；`in_progress→done/blocked/cancelled`；`blocked→in_progress/cancelled`；`done`/`cancelled` 为终态。
- 更新采用 `WHERE id=? AND status=?` 防并发覆盖；同状态/终态回退拒绝。
- 每次成功变更写 `item_status_changed` 审计事件（from/to/title/function）；页面展示最近 10 条。
- 不删除任何事项；完成/取消后如需重开，应由 PMO 走新事项或后续受控流程。

## 11. 迭代 31：概念特性状态流转（REQ-EXC-050）

- 迁移：`defined→validated/blocked/dropped`；`blocked→defined/validated/dropped`；`validated`/`dropped` 终态。
- `UPDATE ... WHERE id=? AND status=?` 乐观锁；每次成功变更写 `feature_status_changed`（feature_id/from/to/name/function）。
- 页面提供特性下拉 + 目标状态表单与最近 10 条变更；不删除历史特性。

## 12. 迭代 32：财务快照趋势（REQ-EXC-051）

- `financeHistory(program_id, limit)`：append-only 历史，最新在前。
- `financeTrendFromHistory()`：最新−最旧计算预算/实耗/预测 Δ，方向 `up/down/stable`；空历史 `points=0`。
- 页面 `Finance snapshot trend` 按程序展示快照数、Δ 与方向；提示“Delta = latest − oldest”。
- 不做预测建模、不写回财务系统；仅展示已保存快照的机械差分。

## 13. 迭代 43：变更影响只读预览（REQ-EXC-062）

- `RndFunctionMatrixEngine::impactOfChange(kind,id,toStatus)`：模拟事项/特性状态变化，返回 from/to/allowed/changed 与 score/coverage/blockers/validated 前后及差值。
- 非法迁移返回 `allowed=false`；未知 id/类型抛 `InvalidArgumentException`；不写数据库。
- `/rnd/disciplines` 的 `Impact preview (read-only)` 表单可预览；明确“只模拟、不写状态、不删数据”。

## 14. 迭代 44：状态审计记录预期影响（REQ-EXC-063）

受控状态变更（item/feature）在写 `item_status_changed` / `feature_status_changed` 时，额外写入 `impact_allowed` 与 `impact_delta`（score/coverage/blockers/validated 差值）。审计因此能回答“当时预期影响是什么”，但仍不自动回滚、不删除历史。

页面“最近变更”表展示 Score Δ / Coverage Δ，PMO 无需查询 JSON；影响为 0 时显示 0（旧事件无 delta 字段按 0 处理）。

财务建议排序：`financeActionItems(alerts)` 将 error 排在 warning 前，最多 5 条，码→英文处置建议（未知码回退“Review with finance BP”）；页面明确建议不替代财务 BP 审批/ERP 入账。

财务一致性诊断（迭代 59）：`financeConsistency(history)` 对最新 vs 最旧快照做只读 WARN：预算变动>50%（budget_jump）、预测<旧值70%（forecast_drop）、实耗回退（spent_regression）；趋势表 `Diagnostics` 列展示 `ok` 或告警码，不阻断保存、不修改历史。

交付物缺口 owner 建议（迭代 60）：`ownerSuggestionsFromItems()` 按职能统计已完成交付物与关键阻断，复用该职能现有 owner 的众数给出“建议负责人”只读提示；不写回 owner 字段。空数据时仍列出 12 职能缺口，便于 PMO 检查矩阵完整性。

概念证据动作（迭代 61）：`featureActionsFromFeatures()` 对未验证/缺证据/阻断特性生成只读建议：关键缺证据→`provide_evidence_or_drop`（error）、普通缺证据→`add_evidence`、validated 缺证据→`add_evidence_to_validate`、blocked→`unblock_or_drop`；不自动改状态。

财务离线校验器（迭代 63）：`php platform/bin/rnd-finance-validate.php [--json] finance.json` 支持单快照或 `{"history":[...]}`，复用 `financeSummary`/`financeConsistency`/`financeTrendFromHistory`；退出码 0=无阻断且一致性 ok，1=有阻断/WARN，2=参数或结构错误；不连库、不写文件。

财务快照缺口诊断（迭代 73）：`financeGapDiagnosticsFromRows()` 对已知程序检查：无快照→`missing_snapshot`、零预算有实耗→`zero_budget_with_spend`、有预算预测为 0→`forecast_zero`、有成本无售价→`missing_price`；页面只读表展示，不创建/修改快照。

职能关注 Top5（迭代 74）：`functionFocusFromItems()` 计分 `缺口×2 + 关键阻断×4 + owner缺失×1`，排序取 Top5；只读，帮助 PMO 决定先处理哪些职能。
