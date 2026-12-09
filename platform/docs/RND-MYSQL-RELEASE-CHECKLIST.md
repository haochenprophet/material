# MySQL 预发发布检查清单（人工窗口）

> 适用范围：在预发 MySQL 执行 131/137 additive 迁移、验证 R&D 审计链/链头、跑 strict gated 测试。
> **禁止**：本清单不含任何 `DELETE/DROP/TRUNCATE`；任何删除必须走 `docs/DATABASE-DELETE-POLICY.md` 人工确认。
> 执行人：DBA + 发布负责人；时间窗口：低峰；回滚负责人：DBA。

## 1. 前置（全部满足才进入执行）

- [ ] 备份完成且**可恢复**：`mysqldump --single-transaction --quick --default-character-set=utf8mb4 ... > backup-<ts>.sql`，记录 SHA-256；在 scratch 库恢复一次并跑 `healthcheck`/4 表计数对比；
- [ ] 基线表存在：`sc_rnd_program`(128)、`sc_laptop_npi_program`(130)、`sc_rnd_function_item`(134)、`sc_rnd_excellence_assessment/event`(131)、`event_head`(137)；缺表先按发布顺序补齐；
- [ ] 变更单/窗口/回滚负责人明确；
- [ ] `RND_GATE_STRICT` 当前值已知：`php platform/bin/rnd-gate-strict-scan.php --status --json`；
- [ ] 代码版本与 manifest 一致（`verify.php` 0 FAIL）；
- [ ] 确认不会执行删除：本窗口只允许 `CREATE TABLE IF NOT EXISTS` 与 `ALTER TABLE ... ADD COLUMN`，无 `DELETE/DROP/TRUNCATE`。

## 2. 迁移（additive，cwd=`material/platform`）

```bash
cd material/platform
mysql ... < database/131_rnd_excellence.sql
php bin/rnd-excellence-upgrade-dri.php   # 旧库补 dri_json/hardware_json
mysql ... < database/135_rnd_excellence_hardware.sql
mysql ... < database/137_rnd_excellence_event_head.sql
```

- 131 已存在时幂等；135 为 ADD COLUMN；137 只新增链头表。
- **链头初始化（必须）**：137 后若旧事件已存在，首个新事件会从创世哈希起算导致断链。先只读核查，再初始化/回填：

```sql
SELECT COUNT(*) AS events FROM sc_rnd_excellence_event;
SELECT last_hash FROM sc_rnd_excellence_event_head;
INSERT INTO sc_rnd_excellence_event_head(chain_name,last_hash,updated_at)
SELECT 'rnd_excellence',
       COALESCE((SELECT row_hash FROM sc_rnd_excellence_event ORDER BY id DESC LIMIT 1), REPEAT('0',64)),
       NOW(3)
ON DUPLICATE KEY UPDATE last_hash=VALUES(last_hash), updated_at=VALUES(updated_at);
```

- 空表场景回填创世哈希；已有事件场景回填最后 `row_hash`。
- 推荐使用幂等 CLI 代替手写 SQL：`php bin/rnd-event-head-init.php --json`（只读）；确认后 `php bin/rnd-event-head-init.php --json --apply --yes`。
- 若任一失败：停止，不改代码/不删表，记录错误并按备份恢复（恢复涉及删除，须走删除策略人工确认）。

## 3. 只读验收

```bash
cd material/platform
php bin/rnd-excellence-healthcheck.php --json
php bin/rnd-strict-preflight.php --json
php bin/rnd-gate-strict-scan.php --json
php bin/db-pending-report.php --json
```

期望（必须区分 SKIP 与 PASS）：
- healthcheck `ok=true` 且 `skip!=true`，链头 PASS（迁移前 WARN 可接受）；
- strict preflight `ok=true`，`event_head.ok=true`；`blocked` 数量可解释；
- 若 healthcheck `skip=true` → 签收记 **UNVERIFIED**，不得当 PASS；
- 若链头不一致 → **停止**，不要开启 strict。

## 4. gated 并发测试（可选预发）

设置预发 DB 环境后：

```bash
cd material/platform
php tests/rnd-event-chain-head-mysql.php 2>&1 | tee gated.log
```

- 无 DB/非 MySQL/缺表 → SKIP；签收记 **UNVERIFIED**，不得当 PASS；
- 有表 → 日志必须含 `PASS 2 / FAIL 0` 且不含 `SKIP`；
- 记录前后 `SELECT COUNT(*) FROM sc_rnd_excellence_event` 不变（事务回滚）；
- 失败 → 停止并保留日志。

## 5. strict 开关（可选）

```bash
# FPM/systemd 注入见 RND-STRICT-DEPLOYMENT.md；不自动改配置
php platform/bin/rnd-gate-strict-scan.php --status --json
```

- 确认 worker 生效后再观察 `npi_gate_blocked`；
- 回滚：移除 env + reload，`--status` 确认 false。

## 6. 回滚

- 应用回滚：恢复上一版本代码/配置；
- **回滚写窗口**：回滚期间冻结 R&D 事件写入或确保新旧 worker 用同一版本；旧代码只锁末行、不推进 head，混跑会产生相同 `prev_hash`；
- 重开 strict 前必须重新回填链头并看到 healthcheck 链头 PASS；
- 137 链头表**不回滚删除**（保留审计）；如需删除，必须人工确认并记录；
- 131/137 新增表可保留，不影响旧代码（旧代码不读链头表时走降级）。

## 7. 签收

| 项 | 结果 | 执行人 | 时间 |
|---|---|---|---|
| 备份 SHA | | | |
| 131 | | | |
| 137 | | | |
| healthcheck | | | |
| preflight | | | |
| gated test | | | |
| strict 开关/回滚 | | | |

## 8. F3 阻塞

F3 四问（`RND-F3-AUTHZ-DECISIONS.md`）未签字前，**不执行 136**、不放开财务/硬件字段；本清单不包含 136。
