# 研发产品卓越层 · 目标验收清单（v3.70.0）

> 对应循环目标 1→5：理念 → 理论/审计 → 方案 → 开发/验证 → 目标校验。
> 本清单是发布评审与 09:00 汇总的证据索引；所有数字以冻结后 `verify`/`release-check` 复跑为准。

## 1. 理念：乔布斯传与公开一手资料

| 验收点 | 证据 | 状态 |
|---|---|---|
| 24 条可执行理念（PI-01..24） | `docs/JOBS-PRINCIPLES-RND.md` | DONE |
| 每条有公开来源/引文说明 | 同文件来源列（Stanford 2005、WWDC 1997/2005、Think Different、Lost Interview、D8、Apple 资料） | DONE |
| 全书页码/章节引用 | 工作区无合法全文，明确声明不伪造；提供合法全书后补章节引用 | 已知边界 |
| 五透镜映射 | `RndExcellenceEngine::LENSES` / `LENS_PRINCIPLES`（24 条各映射一次） | DONE |
| 自动/人工边界 | 19 条自动 + 5 条 manual（PI-09/15/20/23/24），manual 不伪造覆盖 | DONE |

## 2. 理论框架与现状审计

| 验收点 | 证据 | 状态 |
|---|---|---|
| R&D v2.1 + 笔记本 NPI v3.0 现状审计 | `docs/RND-EXCELLENCE-OPTIMIZATION.md` 差距审计章节 | DONE |
| 架构审计（多轮） | `docs/RND-EXCELLENCE-ARCHITECTURE-REVIEW.md`（迭代1-8；最终 GO-WITH-RISKS，P0/P1=0） | DONE |
| 本次迭代新发现缺陷闭环 | V9-1 跨页密级泄漏已修；V9-2/V8-1/V11-M1 已关闭；V6-D1 已关闭；V6-N1/V14-R1 为 P3（132 可选迁移+healthcheck 治理工具已备） | DONE/登记 |

## 3. 优化方案（可执行）

| 验收点 | 证据 | 状态 |
|---|---|---|
| 五透镜六模块方案 | `docs/RND-EXCELLENCE-OPTIMIZATION.md` | DONE |
| 24 PI 度量与覆盖 | `RndExcellenceEngine::PRINCIPLE_MEASURES` / `principleCoverage()`；逐条追踪 `docs/JOBS-PRINCIPLES-TRACEABILITY.md` | DONE |
| 1→10 迭代执行记录 | 同文件迭代 1-10；CHANGELOG/DEVLOG | DONE |
| 运营手册 | `docs/RND-EXCELLENCE-OPERATIONS.md`（权限/日常/人工 PI/门禁/评级/部署/审计） | DONE |

## 4. 开发实现与逻辑验证

| 验收点 | 证据 | 状态 |
|---|---|---|
| 领域引擎 | `RndExcellenceEngine`：score/level/gateBlockers/reviewCalendar/DRI/PI coverage/KPI | DONE |
| 持久化 | 131 四表 + `PdoRndExcellenceRepository`（upsert/归档/评审状态/事件/并发重试） | DONE |
| 页面与表单 | `/rnd/excellence`、`/rnd/programs/{id}` 面板；评估/专注/评审/状态维护；密级脱敏 | DONE |
| 门禁联动 | R&D decide 与 NPI decide（project_id 映射、重复映射 fail-closed）；SQLite E2E | DONE |
| 审计留痕 | `sc_rnd_excellence_event` + 操作审计区；事件失败 AppLog 告警 | DONE |
| 部署工具 | `131`、升级 CLI、健康检查脚本；运营手册步骤 | DONE |
| 密级 | 页面级 public/internal/confidential/secret 矩阵 + secret 写入仅 admin；V9-1 关闭 | DONE（页面级） |
| 测试基线 | domain 162 / repository 69 / pages 78 / contract 61 / integration 62 / db-e2e 7；R&D/NPI 回归全 PASS | DONE |
| i18n | UI 残留 0；12 语言短语兜底 | DONE |
| 回归门禁 | verify 0 FAIL（冻结后复跑）；release-check 仅既有 e2e 基线 BLOCKED | DONE |

## 5. 目标校验（全球最优研发管理系统）

| 指标 | 验收 |
|---|---|
| 0 FAIL | `php platform/bin/verify.php` → PASS（冻结后复跑） |
| 全部测试 PASS | 上表 6 组卓越测试 + R&D/NPI 全量；无 FAIL |
| release-check 无新增失败 | 仅既有 e2e 7/10 基线，其他全 PASS |
| 需求追踪完整 | `docs/TRACEABILITY.md` REQ-EXC-001..020 |
| 部署可执行 | 迁移/升级 CLI/健康检查/运营手册；DBA 执行与 MySQL 真库验证为上线前置条件 |
| 已知边界 | 密级页面级非行级；manual PI 依赖人工纪要；NPI 映射需唯一；MySQL 真库未执行 |

## 6. 发布前必须执行

1. DBA 备份后执行 `database/131_rnd_excellence.sql`（新库）或 `bin/rnd-excellence-upgrade-dri.php`（旧库）；
2. `php platform/bin/rnd-excellence-healthcheck.php` 全部 PASS；
3. 冻结后重刷 `snapshot.php`，复跑 `verify.php` / `release-check.php`；
4. secret 项目导出前 PMO 人工复核；NPI project_id 唯一性数据治理；
5. 按运营手册培训 PMO/R&D/NPI 负责人。

## 6.5 1000 轮目标新增验收（迭代 1–14）

| 验收项 | 证据 | 结论 |
|---|---|---|
| 笔电公开资料研究 | `docs/JOBS-LAPTOP-RND-RESEARCH.md`（S1–S8） | PASS |
| 笔电硬件 6 门禁 | `hardwareReadiness` / `135` / payload 表单 / 面板 | PASS |
| RD 职能矩阵事项 | 12 职能 + `134` + 仓储/表单/事件 | PASS |
| 研发财务 | 预算/实耗/预测/毛利/burn + append-only 快照 | PASS |
| 产品概念聚合 | 9 职能 + 关键特性 + ready/blockers | PASS |
| NPI 三合一门禁 | `npiGateBlockers`（卓越+概念+硬件） | PASS |
| 需求追踪 | REQ-EXC-034..040 | PASS |
| PMO 周报 | Markdown/JSON 导出 + 权限/契约测试 | PASS |

## 7. 结论

- 目标 1→5 已形成证据闭环；系统达到可发布状态（GO-WITH-RISKS，无 P0/P1）。
- 09:00 循环停止时由 Lead 汇总各轮次、复核本清单并标记 goal complete。
