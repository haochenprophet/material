# 全球笔记本电脑 NPI 平台 v3.0 · QA 测试矩阵与独立验收报告

> 执行：test-architect（独立 QA，未改业务/共享代码）· 运行窗口：2026-12-07 21:23–21:45（Asia/Shanghai）· PHP 8.4.3 · platform v3.48.0
> 契约：`docs/LAPTOP-NPI-ARCHITECTURE.md`、`docs/LAPTOP-NPI-REQUIREMENTS.md`、`docs/LAPTOP-NPI-DATA-MODEL.md`、`docs/LAPTOP-NPI-PLAYBOOKS.md`
> 结论：**GO（带风险）**。7 页面/导航/权限/契约/集成全部 PASS；1 个 P2 功能缺陷（就绪总览 `?program=` 筛选失效）+ 2 个 P3（架构文档与实现字段/方法命名漂移、任务/风险新建 UI 缺口）；manifest/RELEASE 由 Lead 冻结后收口；e2e 为既有基线 BLOCKED。

## 1. 交付物与覆盖范围

- 新增 `tests/laptop-npi-pages.php`：**PASS 72 / FAIL 0**（要求 ≥35；独立断言，不复用交付方测试）。
- 新增 `tests/laptop-npi-integration.php`：**PASS 38 / FAIL 0**（要求 ≥15）。
- 覆盖 7 页面：`/laptop-npi`、`/laptop-npi/programs`、`/laptop-npi/programs/{id}`、`/laptop-npi/templates`、`/laptop-npi/readiness`、`/laptop-npi/knowledge`、`/laptop-npi/integration`；6 tab 子导航唯一 `aria-current`；5 个写表单 + CSRF；KPI/筛选/空态/权限/演示横幅/非法参数回退；只读集成与既有页面回归；模板/引擎/仓储/DDL 契约对账。
- 未改业务代码/共享文件；仅本文件 + 上述 2 个测试 + `storage/` 临时探针脚本。

## 2. 分层测试矩阵（全部为真实命令输出）

| # | 层次 | 用例 | 命令 | 预期 | 实测结果 | 边界 / 备注 |
|---|---|---|---|---|---|---|
| 1 | 语法 | 16 个 NPI PHP 文件 `php -l` | 逐文件循环 | 0 语法错误 | **16/16 PASS，0 FAIL** | 含 2 个 QA 新增测试 |
| 2 | 领域 | 生命周期/门禁/工作流/任务/风险/决策/指导/KPI/不可变 | `php material/platform/tests/laptop-npi-domain.php` | 144 PASS | **PASS 144 / FAIL 0**，exit 0 | 固定 `DEMO_NOW` |
| 3 | 仓储 | 130 建表/createProgram 种入/阶段推进/检查证据/任务/风险/summary/事务 | `php material/platform/tests/laptop-npi-repository.php` | 92 PASS | **PASS 92 / FAIL 0**，exit 0 | SQLite 内存库；未连 MySQL |
| 4 | 页面（QA） | 7 页面渲染/6 tab/8~5 KPI/画像筛选/门禁队列/阶段分布/七工作流/风险/指导/模板 10 画像/5 生命周期/合规 8 市场/就绪 7 工作流/知识 8 公司/集成 8 映射/未知项目空态/CSRF/权限 | `php material/platform/tests/laptop-npi-pages.php` | ≥35 PASS | **PASS 72 / FAIL 0**，exit 0 | buyer 403 / guest 302 / 演示写保护 |
| 5 | 集成（QA） | 模板/引擎/PageData 契约对账（10/5/27/7/8、497 检查/87 阶段）、gateReadiness 评分公式、kpis、DDL/Router/RBAC 静态、SQLite 只读集成、`?profile=`/`?program=`、既有页 200 | `php material/platform/tests/laptop-npi-integration.php` | ≥15 PASS | **PASS 38 / FAIL 0**，exit 0 | 见缺陷 V-30-1（program 筛选） |
| 6 | R&D 回归 | v1/v2/v2.1 既有 9 个测试 | `rnd-domain`/`rnd-repository`/`rnd-pages`/`rnd-program-*`/`rnd-final-items-*` | 全 PASS | **113/60/36/208/112/49/22/49/40，0 FAIL** | 无回归 |
| 7 | i18n | UI 中文残留门禁 | `php material/platform/bin/i18n-residual.php` | UI 0，exit 0 | **UI 0 / 业务 P3 626；129 路由，跳过 1；exit 0** | 本轮由 i18n Agent 收口完成 |
| 8 | 全量自检 | verify | `php material/platform/bin/verify.php` | 0 FAIL | **PASS 1247 / FAIL 1（manifest SHA-256:38）** | 失败=发布物 V-30-4，非代码 |
| 9 | 发布检查 | release-check | `php material/platform/bin/release-check.php` | READY | **PASS 271 / FAIL 2 / SKIP 1 → BLOCKED (verify, e2e)** | i18n 5 项全 PASS；regression 27/0、load_test 8/0；e2e 7/10 基线 |
| 10 | 迁移 | 130 仅 8 表 CREATE TABLE IF NOT EXISTS、无外键/删除、索引覆盖 | `tests/laptop-npi-integration.php` 静态断言 + `Select-String` | 0 destructive | **PASS**（8 表、主键/唯一键/索引齐全） | 未在 MySQL 执行（部署步骤） |

## 3. 契约一致性核对

- **模板单源**：`LaptopNpiTemplates` 10 画像（generic-global/lenovo/asus/dell/hp/apple/intel/amd/ibm/odm）、5 生命周期（global_npi 12 / ipd 6 / apqp_odm 5 / platform_vendor 5 / vertical_integration 6）、27 阶段定义、7 工作流、8 目标市场、6 平台认证；各画像阶段数/检查数（12/67、6/35、5/29、6/38、5/31）与引擎聚合一致（87 阶段 / 497 检查）。
- **引擎**：`gateReadiness` 契约键（stage/label/ready/score/required/verified/waived/blockers/warnings/by_workstream/decision_hint）与评分公式 `100−10×blockers−5×warnings`（0..100）逐项目一致；`guidance` 7 键、`workstreamReadiness` 7 条；demo 快照 10 项目/87 阶段/497 检查/207 任务/5 风险/40 决策/57 事件且确定性。
- **KPI/PageData**：引擎 `kpis` 与 PageData `summary` 对齐（项目10/就绪3/阻断7/检查497/已验证268/开任务97/逾期20/风险5/合规缺口96）；演示 projects 无库回退 `demo_not_configured`。
- **路由/权限**：7 条 GET 路由均 `npi.view`；7 条 POST 分支均登录+CSRF+`npi.manage`，`/laptop-npi/templates/copy` 额外要求 `npi.admin`；RBAC 新增 `npi` 角色（view+manage）与 `npi@demo`（非 admin），admin 通配；rd 角色含 `npi.view`，buyer 无（403），guest 302。
- **数据层**：`database/130_laptop_npi.sql` 8 表、仅 `CREATE TABLE IF NOT EXISTS`、无外键/删除/ALTER、唯一键/索引覆盖；仓储方法齐全、全预处理、无 DELETE/DROP/TRUNCATE。
- **集成只读**：`RndIntegrationService::overview/forProject/signalsForProject` SQLite 计数正确；NPI 集成页 8 映射 + ≥8 深链 + 集成边界，计数与演示快照一致。
- **页面**：工作台 5 个写表单（check/submit/decide/task/risk）CSRF；生命周期 stepper=模板阶段数；门禁检查分组=当前阶段参与工作流数；任务/风险/决策行数=引擎数据；模板复制表单按 `npi.admin` 显示/隐藏。

## 4. 缺陷清单（含文件:行号、复现、期望/实际）

| ID | 级别 | 位置 | 复现命令 | 期望 | 实际 | 建议 |
|---|---|---|---|---|---|---|
| V-30-1 | **P2 功能缺陷** | `views/pages/laptop-npi-readiness.php:90/114/117/281/283` | `php -r` 渲染 `/laptop-npi/readiness?program=1`（或页面下拉选项目） | 选中项目后范围=1 个项目、KPI「NPI 项目」=1、七工作流仅该程序聚合 | 数字字符串键被 PHP 转为 int（`$programs[$programId]`），`$programId !== $programFilter` 严格比较恒真 → `$selectedPrograms` 为空：页面显示「· 0 个项目」，KPI「NPI 项目」仍为 10，工作流聚合为空；同时 `$programCount/$gates*` 取自 `kpis($profileFilter)` 未按项目口径 | 比较前统一 `(string)$programId`；筛选后 `$programCount` 等改用 `count($selectedPrograms)`/逐项目门禁；补测试 |
| V-30-2 | P3 文档/实现漂移 | `docs/LAPTOP-NPI-ARCHITECTURE.md:37/42` vs `app/Data/LaptopNpiTemplates.php:205+` | 阅读契约与模板源码 / `tests/laptop-npi-integration.php` | 契约声明检查项字段 `is_required/owner_role`、方法 `stagesFor/taskTemplatesFor/gateStrictness` | 实现为 `required/role`，方法名 `stagesForProfile/tasksFor`，无 `gateStrictness()`（严格度直接读 PROFILE 字段） | 统一文档或补兼容别名（不影响运行，页面/引擎均按现实现消费） |
| V-30-3 | P3 UI 缺口 | `app/Router.php:1350-1398` vs `views/pages/laptop-npi-program-detail.php:459-525` | 页面 grep `action="create"` / 检查任务与风险表单 | Router 支持 `/laptop-npi/task`、`/laptop-npi/risk` 的 `action=create`，页面应提供新建入口（或文档声明仅更新） | 页面只有任务/风险「更新」表单；风险更新表单仅在已有风险时渲染（无风险项目 4 个写表单、有风险项目 5 个）；新建 task/risk 只能手工 POST | 补新建表单或文档标注 API-only；"工作台 5 写表单"需注明依赖已有风险 |
| V-30-4 | P2 发布物（Lead 收口） | `material/platform/manifest.json`（3.47.0，生成 15:26:30） | `php material/platform/bin/verify.php` | verify 0 FAIL | **PASS 1247 / FAIL 1（manifest SHA-256:38）**；v3.0 NPI 文件未入 manifest | Lead 冻结后重刷 manifest 再复跑 verify |
| V-30-5 | P3 发布物（Lead 收口） | `material/platform/RELEASE` | `Get-Content RELEASE` | `git-ai-test-v3.48.0` | `git-ai-test-v3.47.0`（VERSION=3.48.0） | Lead 随 manifest 更新 |

> 基线 RED（非本模块引入）：`tests/e2e.php` 7 PASS/10 FAIL（契约 §8 既有浏览器/API 基线）；`release-check` 因此 `BLOCKED (verify, e2e)`，其余 271 项 PASS（含 i18n 5 项、regression 27/0、load_test 8/0、R&D 9 个测试、rnd-final-items-db-e2e 14/0）。

## 5. 未覆盖风险

- **R-30-1 无 MySQL 真库 E2E（中）**：`DB_USER` 为空，NPI 写路径（createProgram 种入、submit/decide、check/task/risk、模板复制）仅演示模式保护 + SQLite 仓储/领域测试覆盖；Router 写库前引擎校验的 DB 模式端到端未跑。
- **R-30-2 迁移执行（中）**：`database/130_laptop_npi.sql` 未在 MySQL 执行（仅建表、无删除）；落库后需补真实事务冒烟与索引验证。
- **R-30-3 就绪总览项目筛选缺陷（中）**：V-30-1 使按项目查看就绪不可用；修复前 `?program=` 相关路径无有效覆盖。
- **R-30-4 任务/风险新建 UI（低）**：V-30-3 新建仅能 API POST；浏览器侧无覆盖。
- **R-30-5 性能（低）**：驾驶舱/就绪页逐项目调用 gateReadiness/guidance/risks（10 项目 demo 无感），大项目量未压测。
- **R-30-6 i18n 口径（低）**：UI 残留 0 由 i18n Agent 收口；页面正文硬编码中文（未走 t()）与既有页面同口径，英文正文未验证。
- **R-30-7 安全（低）**：XSS 仅静态检查（CuiHtml::e/Cui* 组件、无裸 `<?= $`）；未构造恶意 DB 数据端到端；demo 数据固定 `DEMO_NOW`，真实时钟边界未验。

## 6. 运行快照（sha256 前 12 位 / mtime）

`LaptopNpiTemplates 1210B5F2EC7C 21:13:35` · `LaptopNpiEngine 49A4604C2555 21:22:16` · `LaptopNpiPageData 23266CF05A75 21:21:22` · `PdoLaptopNpiRepository 0A62DDDAA81B 21:19:17` · `130_laptop_npi.sql BFDE1B079037 21:15:48` · `laptop-npi.php 51806B2D75C1 21:21:33` · `laptop-npi-templates.php CDB0DC82FCA5 21:24:03` · `laptop-npi-tabs 51D8DD838E66 21:14:57` · QA 测试 `laptop-npi-pages.php CEAF8998BF22`、`laptop-npi-integration.php 05353AD84844`。
运行窗口内 Lead 仍在收口（manifest/RELEASE 待冻结）；**最终以 Lead 冻结后 `verify`/`release-check` 复跑为准**。

## 7. Lead 收口复核（2026-12-07 21:40）

| 项 | 处理 | 证据 |
|---|---|---|
| V-30-1 就绪总览 `?program=` 失效 | **已修**：`$programId`/`$programFilter` 统一字符串比较；单项目筛选 KPI 改用 selectedPrograms，不再被全局 kpis 覆盖 | HTTP 实测 `/laptop-npi/readiness?program=1` → 「1 个项目」 |
| V-30-2 架构文档漂移 | **已修**：字段名改为实现值（`required/role`）、方法名改为 `stagesForProfile/tasksFor`、演示 10 项目/10 画像、移除不存在的 `knowledgeContent()` | `docs/LAPTOP-NPI-ARCHITECTURE.md` |
| V-30-3 新建任务/风险无 UI | **已声明 API-only**：Router `action=create` 保留、页面仅更新表单；QA 矩阵与需求状态注明；v3.1 补 UI | 本文件 + REQUIREMENTS §7 |
| 严格度实际不生效 | **已修**：严格度 3 画像批准时强制全部可选检查完成；驳回/HOLD/KILL/RECYCLE 必须填写原因（引擎 + 页面必填） | domain 144 PASS（IPD 严格画像全检查闭环用例） |
| V-30-4/5 manifest/RELEASE | **已修**：冻结后 `bin/snapshot.php` 重刷；verify 0 FAIL、RELEASE=`git-ai-test-v3.48.0` | 根报告 |
| 测试注册 | **已修**：NPI 4 个测试登记 verify/release-check/run-domain-tests | `bin/release-check.php`、`bin/run-domain-tests.php` |

收口后实测：domain **144/0**、repository **92/0**、pages **72/0**、integration **38/0**；i18n UI **0**；R&D 全量回归 PASS。
