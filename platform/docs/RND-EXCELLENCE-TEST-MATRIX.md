# Jobs 卓越工作台 QA 矩阵与独立验收报告（迭代 1/3/6/7–20）

> 执行：test-architect（独立 QA，未改业务/共享代码）· 运行窗口 2026-12-07 22:38–2026-12-08 02:09 · PHP 8.4.3 · platform v3.71.1（RELEASE=git-ai-test-v3.71.1，迭代26）
> 契约：`docs/JOBS-PRINCIPLES-RND.md`、`RND-EXCELLENCE-OPTIMIZATION/DATA-MODEL/OPERATIONS.md`、`docs/JOBS-RND-ACCEPTANCE-CHECKLIST.md`、`docs/TRACEABILITY.md`
> 结论：**GO（迭代26，V9-1 已关闭）**。审计事件 SHA-256 哈希链独立验证通过（valid/首条创世/链式 prev/篡改定位 broken_id/恢复/缺表降级）；其余既有页面、密级、门禁、防重回归全 PASS；i18n UI 0；剩余均为 P3 风险记录。

## 1. 交付物与覆盖（本轮只写 QA 文件）

- `tests/rnd-excellence-integration.php`：**PASS 62 / FAIL 0**（要求 ≥62；新增 3 项：`verifyEventChain()` 全链校验、直接篡改中间事件 payload → broken_id 定位并恢复、缺 event 表 verify 不抛异常）。
- `docs/RND-EXCELLENCE-TEST-MATRIX.md`：本文件（≤120 行）。
- 既有覆盖（不回退）：页面/审计/密级/详情、引擎-页面 KPI、DRI 深度、评审 status、NPI/R&D 门禁、重复 project_id fail-closed、程序创建防重、SQLite 持久化与降级。

## 2. 分层测试矩阵（真实命令输出）

| # | 层次 | 命令 | 预期 | 实测结果 | 边界 |
|---|---|---|---|---|---|
| 1 | 语法 | `php -l`（integration） | 0 错误 | **PASS** | Repository/Router 静态解析 |
| 2 | 领域 | `tests/rnd-excellence-domain.php` | ≥108 | **PASS 162 / FAIL 0** | 评分/DRI/评审/门禁 |
| 3 | 仓储 | `tests/rnd-excellence-repository.php` | ≥40 | **PASS 81 / FAIL 0** | 事件哈希链/评估/评审/降级 |
| 4 | DB E2E | `tests/rnd-excellence-db-e2e.php` | 全 PASS | **PASS 7 / FAIL 0** | SQLite DB 模式 |
| 5 | 页面 QA | `tests/rnd-excellence-pages.php` | ≥78 | **PASS 78 / FAIL 0** | 验收清单/REQ/healthcheck/密级 |
| 6 | 契约 QA | `tests/rnd-excellence-contract.php` | ≥60 | **PASS 61 / FAIL 0** | 密级/详情/审计/KPI |
| 7 | 集成 QA | `tests/rnd-excellence-integration.php` | ≥62 | **PASS 62 / FAIL 0** | 哈希链/门禁/防重/持久化 |
| 8 | R&D 回归 | `rnd-program-pages` | PASS | **PASS 50 / FAIL 0** | 无回归 |
| 9 | i18n | `bin/i18n-residual.php` | UI 0 | **UI 0 / 业务 P3 718；130 路由，跳过 1；exit 0** | 无回退 |
| 10 | 全量/发布 | `verify` / `release-check` | 冻结后 | **本轮未跑（按任务由 Lead 复跑）** | RELEASE 已同步 v3.67.0 |

## 3. 迭代26 核对（审计事件哈希链）

- **链规则**：`row_hash = sha256(prev_hash|program_id|entity_type|entity_id|action|actor|payload_json|canonical created_at)`；首条 `prev_hash=64×0`，后续 `prev_hash` = 上一条 `row_hash`；131 event 表新增 `prev_hash/row_hash CHAR(64)`。
- **全链验证**：SQLite 真实写入后 `verifyEventChain()` → `valid=true / checked=11 / legacy_skipped=0 / broken_id=null`；11 条事件均为 64 位十六进制哈希，首条 prev=64×0，逐条 prev=上条 row_hash（独立直查 SQL 对账，非复用交付方断言）。
- **篡改定位**：直接 UPDATE 中间事件 `payload_json`（追加 `{"tamper":1}`）→ `valid=false` 且 `broken_id` 精确等于该行 id；恢复原 payload → `valid=true / broken_id=null`；证明链可发现事后篡改。
- **缺表降级**：独立 SQLite（仅 assessment/focus/review，无 event 表）→ 主操作正常、`events()` 空、`verifyEventChain()` 不抛异常并返回 `valid=true / checked=0 / legacy_skipped=0`。
- **legacy 兼容**：旧行 `row_hash=''` 视为 legacy 跳过并重置期望前序（`legacy_skipped` 供告警）；docs 声明哈希链为 tamper-evident、非外部签名。
- **运维联动**：healthcheck 文档声明校验 `verifyEventChain` 并输出链完整性；运营手册要求断裂为 FAIL、legacy 行为 WARN 人工核对；131/升级脚本均已带 hash 列。

## 4. 缺陷 / 收口项

| ID | 级别 | 状态 | 说明 | 建议 |
|---|---|---|---|---|
| V9-1 | P2 跨页密级泄漏 | 已关闭 | 详情面板按 assessmentSecrecy/canViewSecrecy 脱敏 | 保持守卫 |
| V9-2 | P3 | **已关闭** | 绝密写守卫已改 `Auth::can('rnd.excellence.secret')` | — |
| V8-1 | P3 | **已关闭** | 131/CLI event 列/类型/索引/哈希列已对齐 | — |
| V6-D1 | P3 | **已关闭** | repo/engine 已拒绝标量 int | — |
| V6-N1 | P3 | 运行时已缓解 | 程序创建防重 + NPI 重复映射 fail-closed；无 DB 唯一约束 | 数据治理 + 唯一索引/映射表 |
| V14-R1 | P3 TOCTOU | 打开 | 创建防重为「先 COUNT 后 INSERT」，并发可写入重复映射 | 唯一索引 + 事务/锁 + 并发测试 |
| V20-R1 | **P3 新增风险（链安全边界）** | 打开 | 哈希链仅 tamper-evident：无外部签名/时间戳锚点，具备 DB 写权限者可重算整链；并发写可能分叉（docs 低并发假设）；legacy 空哈希行被跳过 | 迭代21 评估外部锚点/签名、写锁/串行化、legacy 迁移；healthcheck 持续校验 |

> V11-M1（VERSION/RELEASE 不同步）已随 v3.67.0 同步关闭。

## 5. 未覆盖风险

- **R20-1 审计链边界（中）**：可发现篡改但不能阻止/证明“谁篡改”；无外部时间戳/签名；DB 管理员可重建一致链；并发写分叉未压测。
- **R20-2 数据治理（中）**：重复 project_id 仍无唯一约束（应用层防重 + fail-closed）；历史重复数据需 DBA 清理后才能加索引。
- **R20-3 MySQL 真库（中）**：哈希链/事务/密级/门禁仅 SQLite 验证；MySQL DATETIME(3) 规范化、并发与索引未实库确认。
- **R20-4 i18n/安全（低）**：UI 0 但正文未走 t()；XSS 仅静态；审计/页面 100 行与 repo 300 上限无分页未压测。

## 6. 运行快照（sha256 前 12 位 / mtime）

`integration BCF4CD13265C 02:08:45` · `PdoRndExcellenceRepository 6585E5B73481 02:05:51` · `131 E79B9C4BDCA4 02:05:27` · `healthcheck 474523A4D05B 02:07:47`。
最终以 Lead 冻结后 `verify`/`release-check` 复跑为准；集成测试使用唯一 SQLite + Reflection 共享 `Database::$pdo`，不并发运行，临时库已清理。
