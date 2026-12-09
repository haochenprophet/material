# 决策与审计原子性设计（G4）

> 目标：回答“决策成功但哈希链审计丢失”的缺口；先做可回滚的最小切片。

## 1. 现状

- NPI 本地事件 `sc_laptop_npi_event` 已与阶段/程序更新在同一 `decideStage` 事务内。
- NPI 哈希链事件 `npi_gate_decision` 原先在决策提交后单独写；失败仅告警。
- R&D 本地事件在 `decideGate` 事务内；哈希链 `rnd_gate_decision` 在 Router 决策后单独写。

## 2. 本轮最小切片（已落地）

- `PdoLaptopNpiRepository::decideStage(..., ?callable $afterDecision)`：回调在**同一事务**内执行。
- Router NPI 传入回调写 `npi_gate_decision`，并传 `strict=RndGateGuard::strictEnabled()`。
- `PdoRndExcellenceRepository::appendEvent(..., bool $strict)`：strict 时抛异常；异常会让 `decideStage` 事务回滚，决策不落库。
- 非 strict（默认）仍降级：审计失败不阻断决策，保留兼容。

## 3. 剩余

- R&D 决策与哈希链尚未同事务（下一轮同法接线）。
- 哈希链链头并发锁仍需在事务内 `FOR UPDATE`/锁表；当前 strict 只保证“失败回滚”，不保证并发分叉。
- outbox/补偿重试未实现；strict 失败用户看到错误，需重试决策。

## 4. 验收

- strict=1 + 审计表缺失 → 决策回滚、无 decision 行；需独立 SQLite 夹具。
- 非 strict + 审计失败 → 决策保留、警告可见（现有）。
- 链一致性由 `RndGatePreview::decisionConsistencyFromRows` 继续校验。
- 迭代 108：`laptop-npi-repository` 已补“回调抛异常整事务回滚”“成功回调收到 decision_id”两条动态用例（repo 94 PASS）。
- 迭代 109：R&D `decideGate` 增加同事务回调，Router 在回调内写 `rnd_gate_decision`；repo 126 / integration 71 PASS。
- 迭代 110：第二 SQLite 连接缺 `sc_rnd_excellence_event` 表，strict 回调 append 失败→决策整事务回滚；repo 95 PASS。
- 迭代 111：`lastEventHash(strict)` 读取失败不再退化创世哈希而是抛错；R&D 缺表夹具回滚；R&D repo 127 PASS。
