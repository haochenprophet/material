# R&D 健康度契约（health_score）

> 决策（第 90 轮）：**`sc_rnd_program.health_score` 仅作创建时快照/预留列，不参与页面/API 展示；唯一权威口径是 `RndProgramEngine::programHealth()` 实时计算。**
> 理由：健康度依赖当前时间、交付物/阶段状态与外部 issue/task 信号，创建时写回必然立即失真；写回点分散会造成双口径漂移。

## 1. 证据

- 写入：`PdoRndProgramRepository::createProgram` 仅 INSERT 0；全仓无 `UPDATE ... health_score`。
- 读取：`RndProgramPageData`/页面使用引擎实时 `health`，不读 DB 列。
- 正向验证：DB 页面 E2E 在列=0 时仍显示健康分 <100（`tests/rnd-program-schedule-e2e.php`）。
- 仓储测试固定“列=0”（`tests/rnd-program-repository.php`）。

## 2. 非目标

- 不做“创建后重算写回”；不做定时写回。
- 不删除该列（DDL 删除需人工确认，且当前 additive 策略优先）。
- 不把该列作为 API/BI 权威值。

## 3. 未来如需持久化

应新增“显式快照作业 + `health_snapshot_at` 时间戳”，而非改创建写入语义；快照只作历史对比，不替代实时展示。

## 4. 已知风险与后续

1. `programs()/findProgram()` 是 `SELECT *`，原始 0 可能被新 API/导出误读；消费方应使用 `health`。
2. `views/pages/rnd.php` 行业均值过滤 `health_score > 0` 会把真实 0 分程序排除，与 KPI 口径不一致；**迭代 91 已修正为全部行参与平均**，并加页面静态守卫。
3. 需补静态守卫：生产代码字面 `health_score` 只允许出现在仓储 INSERT（避免泄漏/误用）。

## 5. 验收

- 文档 + 现有 repo/E2E 测试通过；后续修正均值口径时补页面测试。
