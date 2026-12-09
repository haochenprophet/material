# 门禁严格模式（G3）：RND_GATE_STRICT

> 目的：在不破坏旧库/演示的前提下，为生产提供 fail-closed 开关。
> 状态：策略类、环境隔离与 Router NPI GO 接线已落地；strict 默认关闭，非 strict 行为不变。

## 1. 开关

- 环境变量：`RND_GATE_STRICT=1`（或 true/yes/on）。
- 默认关闭：保持现有“有证据才校验”的兼容行为。

## 2. 阻断码（`RndGateGuard::npiBlockers`）

| 码 | 条件 |
|---|---|
| rnd_mapping_missing | NPI 未映射 R&D 程序 |
| gate_state_unavailable | 状态构建失败/引擎不可用（不得静默放行） |
| rnd_mapping_duplicate | 重复映射 |
| excellence_assessment_missing | 无卓越评估 |
| hardware_payload_missing | 硬件 payload 为空 |
| concept_features_missing | 概念特性为 0 |
| excellence_blockers / hardware_blockers / concept_blockers | 三类阻断计数 >0 |

## 3. 上线策略

0. **适用范围**：严格模式针对需要 R&D 映射的笔电 NPI 程序；无映射的 ODM/平台厂商程序需先定义豁免名单，否则不要全局开启。

1. 先只读诊断（`gate_not_evaluated`）跑一周，确认历史数据缺口；
2. 预发设置 `RND_GATE_STRICT=1`，跑 NPI/R&D 决策负向用例；
3. 生产切换前补“豁免/例外”白名单与审计事件；
4. 回滚：删除环境变量即恢复旧行为（无数据变更）。

## 5. strict 审计失败重试 SOP

1. 用户在决策页看到通用错误/警告后，**先刷新详情页确认阶段/决策未变**（strict 回滚 = 无 decision 行）。
2. 运维检索 `审计事件写入失败` / `审计链头读取失败` 日志，确认是否缺表、锁超时或迁移未执行。
3. 修复（执行 131/升级脚本、检查 DB 锁）后，由原决策人重新提交；**不要重复点击**直到确认上一次未落库。
4. 若阶段已 approved 但无审计事件：按 `RND-AUDIT-ATOMICITY-DESIGN.md` 的人工补录流程处理，并记录工单。
5. 回滚：FPM/systemd 移除 `RND_GATE_STRICT` 并 reload；已产生的 `npi_gate_blocked` 事件不可撤销，需在审计中注明。
6. 监控：`verifyEventChain()` 定时任务失败、strict 审计错误日志连续出现即告警。

## 7. 上线阻塞（复核结论，未解决）
以下条件未满足前，**不得按本文 SOP 在生产开启 strict**：

1. `RND_GATE_STRICT` 未写入 deploy/FPM/systemd 配置，无生效值核验命令。
2. 无程序级豁免/例外名单，ODM/平台厂商无映射程序会被一并阻断。
3. 无批量预扫 CLI（列出将被阻断的 NPI 程序）。
   - 迭代 114 已补：`php platform/bin/rnd-gate-strict-scan.php --json`（只读）。
   - 迭代 115 已补：`--status` 输出当前 worker/CLI 的有效 strict 值与 env；healthcheck 增链头校验。
4. 无 strict 审计失败计数器/告警接线；`verifyEventChain` 未接入定时任务。
5. 无审计补录 CLI/UI；“人工补录流程”尚未实现。
6. `RND-EXCELLENCE-OPERATIONS.md` 仍写“审计失败不改变决策结果”，与 strict 回滚矛盾，需改版。

## 6. 风险

- 存量数据无映射/无评估会导致批准被阻断，需运营预案。
- fail-closed 后仍需 G4 审计原子性，避免“拒绝但无审计”。
