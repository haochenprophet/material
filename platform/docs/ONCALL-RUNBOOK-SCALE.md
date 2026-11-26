# 规模运维值班手册（Scale On-call Runbook）

- 适用范围：10 万买家/卖家/商家/企业 + 1000 万物料的规模化演进（Wave 0–5 能力）
- 只读原则：本手册所有命令均为只读或计划生成；**任何删除/回滚删除需人工确认**（`DATABASE-DELETE-POLICY.md`）
- 关联：[SCALE-DATA-ARCHITECTURE-100K-10M.md](SCALE-DATA-ARCHITECTURE-100K-10M.md)、[SCALE-10000-EXECUTION-LOG.md](SCALE-10000-EXECUTION-LOG.md)

## 1. 告警分级与响应

| 级别 | 来源 | 首个动作 | 升级条件 |
|---|---|---|---|
| critical | `CapacityAlertRules`：单分片 ≥1000 万行、磁盘 ≥88%、SLO 预算耗尽 | 检查分片/磁盘，冻结发布 | 15 分钟未缓解升级 DBA |
| warn | 单分片 ≥500 万行、磁盘 ≥75%、计划阻塞、索引延迟 ≥30s | 记录并观察 | 持续 1 小时升级 |
| info | 低优先级质量/去重候选 | 入待办 | — |

## 2. 常用只读命令

```powershell
php platform/bin/scale-plan-status.php              # 10,000 条计划进度
php platform/bin/scale-metrics.php --json           # 计划/分片/容量/SLO/告警
php platform/bin/check-cross-shard-sql.php          # 跨库 JOIN / XA 守卫
php platform/bin/query-audit.php                    # 查询审计（既有工具）
php platform/bin/db-status.php                      # 数据库状态
php platform/bin/verify.php                         # 全站自检（含慢查询规则巡检）
```

## 3. 告警处置手册

### 3.1 单分片行数告警（shard_rows_warn / critical）
1. `php platform/bin/scale-metrics.php` 确认实体与分片（enterprise/material/order）。
2. 核对 `ScaleShardMap` 分片数与 `MaterialCapacityPlanner` 容量口径。
3. critical：评审扩容（`ConsistentHashRing` 双写迁移），禁止原地改分片键。
4. 扩容迁移需人工确认 + 双写 + 回放 + 校验；`sc_shard_map` 记录新分片。

### 3.2 磁盘水位告警（disk_warn / critical）
1. 先看只读副本/归档：冷数据走 `archive_status=cold`（`sc_material_scale_meta`）。
2. 清理只能删归档副本，**生产表删除需人工确认**。
3. 扩容存储或迁移归档到对象存储。

### 3.3 搜索索引延迟 / 降级
1. `SearchDegradationPolicy::decide()` 决定模式：normal / cache_only / db_fallback / filters_only。
2. `cache_only`：TTL 30s；`db_fallback`：最多 20 条；`filters_only`：只允许筛选。
3. 恢复后确认 `SearchSyncService` 失败批次重放完成（失败不删索引文档）。

### 3.4 SLO 预算耗尽
1. `SloBudgetCalculator::assess()` 查看 burn rate；≥1.0 冻结发布，≥2.0 升级故障响应。
2. 禁止带病发布；恢复后重新评估。

### 3.5 恢复演练（RestoreDrillPlan）
1. 只在 `mats_platform_drill_* / rebuild_* / learning_*` 演练库恢复。
2. 校验 sha256 → 行数比对 → `CHECKSUM TABLE` → `verify.php`。
3. RPO ≤15 分钟、RTO ≤60 分钟；演练库清理需人工确认。

## 4. 值班检查清单（每日）

- [ ] `scale-plan-status.php` DONE 进度无回退
- [ ] `scale-metrics.php` alerts = none 或已登记
- [ ] 跨库 SQL 守卫 violations=0
- [ ] 搜索降级未处于 filters_only
- [ ] 备份成功且 <15 分钟（RPO）
- [ ] 计划队列无 >24h 的 BLOCKED

## 5. 禁止事项

- 禁止 `DROP/DELETE/TRUNCATE` 绕过人工确认；
- 禁止用 `SET FOREIGN_KEY_CHECKS=0` 批量删除；
- 禁止把生产库作为恢复演练目标；
- 禁止在 critical 告警未解除时发布。
