# 乔布斯理念驱动的研发管理系统 · 总览（v3.77.0）

> 本文汇总 2026-12-07 22:30 → 2026-12-08 00:45 的迭代成果，供交接与发布评审使用。
> 循环任务截止 2026-12-08 09:00 Asia/Shanghai；截止后由 Lead 标记 goal 完成。

## 1. 目标与边界

- 目标：以 Jobs 产品哲学为理论框架，审计并优化现有 R&D v2.1 与全球笔记本 NPI v3.0，形成可执行的“产品卓越层”。
- 资料边界：工作区**未包含《乔布斯传》全文**；不使用盗版文本。理念提取基于公开一手资料（Stanford 2005 演讲、WWDC 1997/2005、Think Different、Lost Interview、D8 访谈、Apple 产品资料）并在 `docs/JOBS-PRINCIPLES-RND.md` 逐条标注来源。若提供全书/合法电子版，下一轮可补章节/页码引用。
- 24 条理念（PI-01..PI-24）映射五透镜：Focus / Craft / Ownership / Accountability / Ship；其中 19 条可自动判定覆盖，5 条（PI-09/15/20/23/24）明确标记 manual，需人工评审纪要，不伪造覆盖。

## 2. 系统架构

| 层 | 位置 | 说明 |
|---|---|---|
| 理念/方案 | `docs/JOBS-PRINCIPLES-RND.md`、`RND-EXCELLENCE-OPTIMIZATION.md` | 24 PI、五透镜、六模块、KPI、1→5 迭代计划 |
| 领域引擎 | `app/Data/RndExcellenceEngine.php` | 评分/等级、gateBlockers、评审日历、DRI、PI 覆盖、KPI |
| 页面数据 | `app/Data/RndExcellencePageData.php` | DB/演示双模式、持久化评估合并、programScore、events、PI coverage |
| 仓储 | `app/Repository/PdoRndExcellenceRepository.php` | assessment upsert、focus kill/defer 归档、review 状态、审计事件、summary |
| 迁移 | `database/131_rnd_excellence.sql` | 4 表：assessment / focus / review / event（仅 CREATE，无删除/外键） |
| 页面 | `/rnd/excellence`、`/rnd/programs/{id}` 卓越面板 | 五透镜 KPI、24 PI、组合、DRI、评分卡、评审、Ship/Claim、审计 |
| 写入口 | Router `/rnd/excellence/{assessment,focus,review,review-status}` | 仅 rnd.manage + CSRF + 演示写保护 |
| 门禁 | Router R&D `/rnd/programs/decide`、NPI `/laptop-npi/stage/decide` | approved 前 gateBlockers；NPI 经 project_id 映射 R&D 评估 |
| 运营 | `docs/RND-EXCELLENCE-OPERATIONS.md` | 权限、日常、人工 PI、门禁、评级、部署、审计 |
| 审计 | `docs/RND-EXCELLENCE-ARCHITECTURE-REVIEW.md` | 多轮架构审计与最终 GO/风险 |

## 3. 迭代记录（每轮均有代码/测试/审计增量）

| 迭代 | 交付 | 关键测试 |
|---|---|---|
| 1 | 五透镜/24 PI 引擎、工作台、RBAC/i18n | domain 108 / pages 36 / contract 36 |
| 2 | 迁移 131 + 仓储 + 评估/组合持久化与表单 | repository 42 / DB E2E 7 |
| 3 | 评审日历维护、R&D 卓越门禁面板、阶段门 guard | integration 28 / pages 52 |
| 4 | 审计 P1 修复：unassessed、等级、评审状态、WIP/Ship/评审门禁 | domain 128 |
| 5 | DRI 深度（dri_json 五范围）、NPI 卓越守卫 | domain 143 / repo 51 |
| 6 | 24 PI 机制化 + PI 覆盖率、评审 KPI、旧库升级 CLI | domain 162 / contract 46 |
| 7 | 审计事件表/页面、upsert 并发重试、运营手册 | repo 69 / pages 62 / integration 40 |
| 8 | 发布前收口：CLI schema 对齐、事件 actor、QA/审计冻结 | pages 67 / contract 52 / integration 46 |
| 9 | 密级页面级可见性、secret 写入守卫、V9-1 跨页泄漏修复 | pages 76 / contract 61 / integration 51 |
| 10 | 部署健康检查脚本（4 表/列只读校验） | SQLite healthcheck 13/0 |
| 11 | 目标验收清单 + NPI 重复映射 fail-closed | pages 78 / integration 62 |
| 12 | 密级能力化 + 健康检查映射治理预检 | contract 61 / healthcheck 扩展 |
| 13 | 24 PI 实现追踪矩阵 + 升级 CLI schema 对齐 | 文档/契约回归 |
| 14 | R&D 程序创建 project_id 防重前置 | integration（QA） |
| 15 | 增量审计复核（GO-WITH-RISKS，无 P0/P1）+ 文档收口 | verify 1278 / 全测试 PASS |
| 16 | 可选唯一索引迁移 + healthcheck 索引 WARN | 治理工具/回归 |
| 17 | healthcheck 关键索引校验（assessment/event） | SQLite 17/0、缺索引 WARN |
| 18 | 发布就绪包（身份/SHA/DBA步骤/回滚/签署） | 文档评审 |
| 19 | 发布就绪一致性门禁（VERSION/SHA/REQ 追踪） | readiness 30 PASS |
| 20 | 审计事件 SHA-256 哈希链 + 防篡改校验 | repo 81 / healthcheck 链校验 |
| 21 | 数据一致性检查（JSON/secrecy/哈希长度） | healthcheck SQLite 24/0 |
| 22 | 事件链 MySQL FOR UPDATE + healthcheck FAIL 收口 | repo 81 / readiness 32 |
| 23 | 最终增量审计 GO-WITH-RISKS（P0/P1=0） | 审计报告 |
| 24 | healthcheck `--json` 自动监控 | SKIP/正常 JSON |

## 4. 验证基线（v3.62.0 冻结前）

- `verify.php`：**PASS 1274 / FAIL 0 / WARN 0**（冻结后复跑）
- 卓越：domain 162、repository 81、pages 78、contract 61、integration 62、db-e2e 7
- R&D：domain 113、repository 60、pages 36、program 208/112/50/22、final items 49/40/14
- NPI：domain 144、repository 92、pages 72、integration 38
- i18n：UI 中文残留 0；`release-check`：仅既有 e2e 基线 7/10 FAIL（BLOCKED），无新增失败
- 发布物：`VERSION=3.62.0`、`RELEASE=git-ai-test-v3.62.0`、manifest 以 `bin/snapshot.php` 冻结为准

## 5. 关键规则

- 评级：`100 − 10×blockers − 5×warnings`；excellent 需 0 blocker/0 warning 且 ≥90；strong ≥75 且 ≤1 blocker；watch ≥60；risk <60。
- 未评估 = score 40/risk / unassessed；不生成默认评估。
- gateBlockers：未评估、评分 blocker、DRI 部分缺失、WIP 超限、未承诺 Ship、Ship 延期无理由、逾期评审。
- 写操作同事务写 `sc_rnd_excellence_event`（表缺失降级不阻断）；事件只追加，无删除接口。
- 数据删除一律人工确认（`docs/DATABASE-DELETE-POLICY.md`）；本模块代码无 DELETE/DROP/TRUNCATE。

## 6. 部署清单

1. 执行 `database/131_rnd_excellence.sql`（4 表，幂等）。
2. 旧库（已执行过早期 131）：`php platform/bin/rnd-excellence-upgrade-dri.php`（补 dri_json + event 表，可重复）。
3. 跑 `php platform/bin/verify.php`、`php platform/bin/release-check.php`、全部 `tests/rnd-excellence-*.php`。
4. 配置 `rnd.view`/`rnd.manage` 角色；演示账号 `rd@demo`/`demo123`。
5. 按运营手册培训 PMO：评估节奏、Kill/Defer、DRI 五范围、评审状态维护、门禁修复流程。

## 7. 已知风险（不阻塞发布，需责任人跟踪）

- P2：密级为**页面级**可见性（public/internal→rnd.view、confidential→rnd.manage、secret→admin）+ 写入侧 secret 仅 admin；非仓储级行隔离，secret 导出前仍需 PMO 人工复核。
- P2：仓储层直接调用仍可产生孤儿 program_id（HTTP 已校验存在性）；建议后续加约束/清理任务（删除需人工确认）。
- P2：PageData 重复加载 R&D 快照（N+1），程序量大时需请求级缓存。
- P2：审计事件失败静默降级（缺表兼容），无可观测告警；事件表只增不减，需归档策略。
- 5 条 manual PI 依赖人工评审纪要；DRI 五维等权未按业务画像加权。
- NPI 守卫仅在 project_id 可映射时生效；MySQL 真库迁移由 DBA 执行并验证。

## 8. 结论

- 产品卓越层已形成“理念 → 评分 → 门禁 → 审计 → 运营”的闭环，现有 R&D/NPI 全量回归通过，发布门禁仅剩既有 e2e 基线。
- 建议按“GO-WITH-RISKS”发布，按第 6 节部署、第 7 节跟踪 P2；09:00 循环截止后由 Lead 汇总并标记 goal 完成。
