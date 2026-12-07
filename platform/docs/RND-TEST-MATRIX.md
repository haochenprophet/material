# 研发管理系统 v1 · 测试矩阵与独立 QA 报告

> 执行：test-architect（独立 QA，未改任何业务代码）· 运行窗口：2026-12-07 11:13–11:23（Asia/Shanghai）· PHP 8.4.3
> 契约：`docs/RND-MANAGEMENT-SYSTEM.md`（v1.0，基线 platform v3.45.0）
> 结论：**GO**。功能/权限/契约全部通过；2 个 P3 文档注释缺陷；1 项环境回归（migration 127 未应用 MySQL，非 RND 代码缺陷）；i18n 门禁存在口径盲区。

## 1. 证据口径

- 以下 PASS/FAIL 均来自本窗口真实命令输出，未跑的命令明确标注；新增文件版本见 §6 快照。
- QA 侧 `DB_USER` 未配置 → `Database::configured()=false`，页面走演示数据；QA 自身不连 MySQL、不执行任何 DDL/删除。
- 窗口内 Lead/其他 Agent 仍在改共享文件：`docs/RND-MANAGEMENT-SYSTEM.md` 于 11:22:13 更新后 manifest 复核 `bad=1`（仅该文档，RND 代码 0 失配）；**冻结后需 Lead 重刷 manifest 并做最终 verify**。
- 首次 verify（11:14）因 manifest 未随 v3.45.0 刷新而 `FAIL 1`（manifest SHA-256=37）；Lead 于 11:19:39 刷新 manifest 后终跑 **PASS 1172 / FAIL 0**。

## 2. 分层测试矩阵

| # | 层次 | 用例 | 命令 | 预期 | 实测结果 | 边界 / 备注 |
|---|---|---|---|---|---|---|
| 1 | 语法 | 16 个新增 PHP 文件 `php -l` | `php -l <file>`（循环 16 个） | 0 语法错误 | **16/16 PASS，0 FAIL** | 仅新增文件；全平台语法由 verify [3/7] 覆盖 |
| 2 | 领域 | 引擎读取/迁移/就绪度/健康度/度量/校验/不可变 | `php material/platform/tests/rnd-domain.php` | ≥25 PASS，exit 0 | **PASS 109 / FAIL 0**，exit 0 | 固定 now=2026-12-07 10:00:00；自定义夹具覆盖非法迁移 |
| 3 | 仓储 | 创建/列表/迁移/非法迁移/事件/upsert/summary | `php material/platform/tests/rnd-repository.php` | ≥12 PASS，exit 0 | **PASS 56 / FAIL 0**，exit 0 | `sqlite::memory:` + 内联 schema；未连 MySQL |
| 4 | 页面 | 8 页渲染/导航/CSRF/空态/演示保护 | `php material/platform/tests/rnd-pages.php` | ≥8 PASS，exit 0 | **PASS 34 / FAIL 0**，exit 0 | CLI 渲染；302 仅断言空响应 |
| 5 | 契约 | 常量/迁移表/签名/迁移 SQL/RBAC/路由/演示数据 | `php storage/qa-rnd-independent.php` | 全 PASS | **PASS 76 / FAIL 2**（2 项均为 P3 注释，见 D-1/D-2） | 独立断言，不复用交付方测试断言 |
| 6 | 领域行为 | REL1 就绪满分、REL2 30 分阻断、REL3 门阻断、迁移不可变、metrics 14 键、timeline≤50 | 同上（§5 段） | 与契约一致 | **全部 PASS** | 抽查而非穷举；穷举见 #2 |
| 7 | 路由烟测 | 8 条 /rnd GET 真实渲染 | `php material/platform/bin/verify.php` | 8 条 200 且无 404 | **8/8 PASS**（verify [5/7]） | admin@demo 登录；含 /rnd/projects/1 |
| 8 | 权限 | admin 8 页 200；rd 可读；buyer 403；guest 302；POST 无 CSRF 403；buyer 写入被拒；rd 写入被演示保护 | `php storage/qa-rnd-independent.php`（§6 段） | 200/200/403/302/403/拒绝/flash | **全部 PASS** | via `rd@demo`、`buyer@demo`；CLI 可读取真实 http_response_code |
| 9 | 静态安全 | 8 页含 RndTabs、只经 RndPageData、POST 表单均带 CSRF、无直接 new 仓储、无裸 `<?= $` | 同上（§6 静态段） | 0 违规 | **PASS** | XSS 转义依赖 `CuiHtml::e` + Cui* 组件 |
| 10 | i18n | UI 中文残留门禁 | `php material/platform/bin/i18n-residual.php` | 0 条 UI 残留，exit 0 | **UI 0 / 业务 274（P3）；117 路由，跳过 1；exit 0** | 见风险 R-4：门禁只覆盖 PhraseTranslator 管道 |
| 11 | i18n 补充 | en-US 侧栏研发键 7 个、en-US 渲染 /rnd | 独立脚本 §7 | 侧栏英文；正文无中文 | 侧栏 **PASS**；正文 **358 个 CJK 字（WARN）** | 页面正文硬编码中文，与既有 tasks/projects 同风格 |
| 12 | 回归 | 37 个领域测试模块 | `php material/platform/bin/run-domain-tests.php` | 全 PASS | **ran=37 failed=1**；rnd-domain **109 PASS**；`db-php-consistency` **11 PASS / 2 FAIL** | FAIL 原因见 D-3（环境/历史项，非 RND 逻辑） |
| 13 | 全量自检 | verify | `php material/platform/bin/verify.php` | 0 FAIL | **PASS 1172 / FAIL 0 / WARN 0**（11:21 终跑） | 依赖 manifest；首跑失败原因见 §1 |
| 14 | 发布物 | manifest 3.45.0 / 2216 文件 / RELEASE 一致性 | `php storage/qa-manifest-check.php` | 0 bad | 刷新后 **0 bad**；11:20 复核因 11:22 文档编辑变 **bad=1**（预计 Lead 重刷） | RELEASE=git-ai-test-v3.45.0，与 VERSION 一致 |
| 15 | 数据边界 | 127 未在 MySQL 执行；无 DELETE/TRUNCATE/DROP/ALTER；QA 未连 MySQL | `Select-String` + 独立脚本 §2 | 仅 CREATE TABLE IF NOT EXISTS | **PASS**（7 表、0 destructive） | 执行迁移属 DBA/Lead 流程，见 D-3 |

## 3. 契约一致性核对（逐项）

| 核对项 | 结论 | 证据 / 备注 |
|---|---|---|
| §4.1 常量 + 4 张迁移表 | 一致 | 9 组常量、4 张迁移表与文档严格相等；`DEFECT_TRANSITIONS` 额外含 `rejected=>[]`（终态，合理） |
| §4.2/4.3/4.4/§5 方法签名 | 一致 | 引擎 21 个公开方法、仓储 20 个方法，必需/总参数数逐一比对通过 |
| §3 迁移 SQL | 一致 | 7 张表、契约字段齐全、`gate_review` UNIQUE(project_id,gate)、event 索引 (project_id,id)、无外键/级联 |
| §2 权限 + §6 路由 | 一致 | `rd` 含 rnd.view/rnd.manage；admin 通配 `*`；8 GET 全 `permission=rnd.view`；9 条 POST 分支均登录+CSRF+`rnd.manage`；演示模式写保护生效 |
| §6 页面 | 一致 | 8 页均含 RndTabs/aria-current、Breadcrumb、演示数据提示；空项目深链渲染 CuiEmpty；迁移按钮表单于 POST 先经 csrf |
| §7 演示数据 | 一致 | 3 项目 / 12 需求 / 10 缺陷 / 6 迭代 / 4 发布 / 8 阶段门评审；仅注释偏差（D-1/D-2） |
| §4.4 就绪度口径 | **有 3 处文档需收口（非代码错误）** | ① `releaseReadiness` 文档字面"blocker/critical 缺陷未关闭"未限定范围，实现按发布关联缺陷判定（`RndDeliveryEngine.php:551-568`）；② `gateReadiness.ready` 文档未定义，实现=评审 approved 且无未关闭 blocker（`:629-648`，更严格）；③ `iterationReport` 多返回 `warnings`（超集，`:506-521`），`summary()` 为 11 计数键而 `metrics()` 14 键（`PdoRndRepository.php:401-413`），"对齐的计数键"表述含糊。建议更新文档而非改代码。 |

## 4. 未覆盖风险（按影响排序）

- **R-1 无真库端到端（中）**：DB 未配置，POST 创建/迁移成功路径未跑（仅验证 403/权限/演示保护）；SQLite 仓储测试不能替代 MySQL 真实写入。
- **R-2 MySQL 专用 SQL 未验证（中）**：`summary()` 的 NOT EXISTS 关联子查询仅 SQLite 跑过；127 落库后需补一次 MySQL CRUD+summary 冒烟。
- **R-3 环境回归未收口（中）**：见 D-3；db-php-consistency 全绿需 DBA 应用 127 + 处理 15 条历史 table_missing。
- **R-4 i18n 门禁盲区（低）**：RND 正文未走 `t()`，i18n-residual 的 0 条 UI 残留不代表页面已英文（en-US 实测 358 CJK）；与既有页面同口径，不违反 v1 契约。
- **R-5 XSS 端到端未验（低）**：仅静态检查转义；未构造恶意 DB 数据做注入测试。
- **R-6 回退提示语义（低）**：DB 已配置但查询失败（如 127 未执行）时 `RndPageData` 静默回退演示并提示"数据库未配置"（`RndPageData.php:16-29`），排障易误导；无该分支测试。
- **R-7 侧栏/子导航不一致（低）**：侧栏研发分组 6 项（无 `/rnd/metrics`），RndTabs 7 项（`CuiSidebar.php:120-128`）；metrics 仍可从 tabs 进入。
- **R-8 release-check 未运行**：不在本轮命令清单；契约 §8 已记录既有 e2e/load_test 基线 BLOCKED，以 Lead 最终发布检查为准。
- **R-9 N+1 与时间依赖**：`RndPageData` 按项目循环 `gateReviews`（`RndPageData.php:53-64`）未压测；页面引擎 now 取系统时间，定量断言仅在固定 now 的 rnd-domain 中成立。

## 5. 缺陷清单（含文件:行号、复现、期望/实际）

| ID | 级别 | 位置 | 复现命令 | 期望 | 实际 | 建议 |
|---|---|---|---|---|---|---|
| D-1 | P3 文档注释 | `app/Data/RndDemoData.php:10` | `php storage/qa-rnd-independent.php`（§4 FAIL 行） | 注释写 6 个迭代（与契约 §7 及数据一致） | 注释写"5 个迭代"，实际数据 6 | 仅改注释；owner=rnd-domain |
| D-2 | P3 文档注释 | `views/pages/rnd-project-detail.php:13,34` | 同上（§4 FAIL 行）；另访 `/rnd/projects/1` 正常 | 注释说明演示 ID 为 `1/2/3` | 注释称演示数据用 `P1/P2/P3`，实际为 `1/2/3` | 仅改注释 |
| D-3 | P2 环境/回归（非 RND 代码） | `app/Repository/PdoRndRepository.php` 等（20 条扫描项）；证据 `material/platform/storage/db-consistency/php-vs-db-mats_platform_next2.json`（11:21:55） | `php material/platform/bin/run-domain-tests.php` → `db-php-consistency` 11 PASS/2 FAIL；扫描 errors=41 | 0 FAIL（需 migration 127 应用后 RND 项消失） | 41 errors：26 pending_migration（**20 条 sc_rnd_\*，127 未应用 MySQL**；6 条历史 sc_trade_\*）+ 15 table_missing（13 条 i18n cache/locales 误报 + `seller_kyc`/`issue` 旧引用） | Lead/DBA 应用 127（仅建表），历史项另立修复；RND 代码无需改 |
| D-4 | P3 共享文件卫生 | `bin/run-domain-tests.php:51-52` | 阅读文件可见：循环内重复 `$out = ['db-php-consistency' => ...];`（顶部第 42 行已有同名映射） | 删除重复赋值 | 重复赋值存在（功能无影响，疑似合并残留） | Lead 清理 |

> 除上述 4 项外，权限、路由、CSRF、迁移 SQL、引擎状态机/就绪度/度量均未发现契约违背；verify 终跑 0 FAIL。

## 6. 运行快照（sha256 前 12 位，测试执行时版本）

`RndDeliveryEngine.php 6A15027EAD08` · `RndDemoData.php 4981FC5CF951` · `RndPageData.php FADB73E9FDC8` · `PdoRndRepository.php 19310EC79BD1` · `127_rnd_management.sql 3E40B1C0C4AE` · `tests/rnd-domain.php C9274A11DAE1` · `tests/rnd-repository.php D5DB9E3CB0D9` · `tests/rnd-pages.php 3896D8B78C81` · 8 页与 `rnd-tabs.php` 见 `views/pages/rnd*.php`（mtime 11:11–11:19）。
运行后 Lead 已将 `docs/RND-MANAGEMENT-SYSTEM.md` §8 更新为实测值；最终以文档冻结 + manifest 重刷 + `verify.php` 复跑为准。

## 7. Lead 收口记录（2026-12-07 11:30）

| 项 | 处理 | 证据 |
|---|---|---|
| D-1 演示数据注释 5→6 迭代 | 已修 | `app/Data/RndDemoData.php:10` |
| D-2 项目详情注释 P1/P2/P3→1/2/3 | 已修 | `views/pages/rnd-project-detail.php:13,34` |
| D-4 run-domain-tests 重复赋值 | 已清理 | `bin/run-domain-tests.php:51` |
| R-7 侧栏缺 metrics | 已补 `/rnd/metrics` 与 13 语种 `side.rnd_metrics` | `framework/CuiSidebar.php` |
| ARCH P1-1 跨项目缺陷误阻断 | 已修：缺陷需同项目且 `found_in_release` 命中，或关联发布内需求 | `RndDeliveryEngine::releaseReadiness`；`rnd-domain` +4 用例 |
| ARCH P1-2 演示回退误导 | 已修：`source=database/demo_empty/demo_error/demo_not_configured` + 统一横幅组件 | `RndPageData::engine()`、`views/components/rnd-demo-banner.php` |
| ARCH P1-3 引用完整性 | 已修：迭代/发布/需求引用必须存在且同项目 | `PdoRndRepository::assertReferenceInProject`；`rnd-repository` +4 用例 |
| ARCH P2-4 日期边界 | 已修：due/planned/target 按自然日 23:59:59 比较 | `RndDeliveryEngine`（5 处） |
| D-3 migration 127 未应用 MySQL | 保留为部署步骤（仅建表） | 见设计文档 §8 部署边界 |

收口后实测：`rnd-domain` **113 PASS**、`rnd-repository` **60 PASS**、`rnd-pages` **36 PASS**；`i18n-residual` UI **0**；`verify` 以最终 manifest 复跑结果为准。

## 8. v2 企业级程序域（研发管理系统 v2 · 独立 QA）

> 执行：test-architect · 运行窗口：2026-12-07 12:16–12:34（Asia/Shanghai）· PHP 8.4.3 · 契约 `docs/RND-ENTERPRISE-SYSTEM.md`
> 结论：**GO**（v2 功能/页面/权限/集成全绿）；发布物收口 2 项（manifest、RELEASE，Lead 负责）；release-check 的 verify/regression/e2e 为基线 RED（见 §8.4）。

### 8.1 范围与交付

- QA 新增 `tests/rnd-program-pages.php`、`tests/rnd-v2-integration.php`（独立断言，不复用交付方测试）；未改业务代码；Lead 已把两者注册进 `bin/verify.php:515-516`、`bin/release-check.php:314-315`。
- 覆盖：/rnd 升级、/rnd/programs、/rnd/programs/{id}、/rnd/disciplines、/rnd/integration；主菜单/子导航、16 职能、9 阶段、16×9 矩阵、门禁签核、CSRF、未知程序空态、行业筛选、演示横幅、集成计数、既有页面回归。

### 8.2 分层测试矩阵

| # | 层次 | 用例 | 命令 | 预期 | 实测结果 | 边界 / 备注 |
|---|---|---|---|---|---|---|
| 16 | 语法 | 16 个 v2 PHP 文件 `php -l` | `php -l <file>`（循环 16 个） | 0 语法错误 | **16/16 PASS，0 FAIL** | 含 2 个 QA 新增测试 |
| 17 | 领域 | 4 行业模板/9 阶段/16 职能/门禁/推进/健康/metrics/不可变 | `php material/platform/tests/rnd-program-domain.php` | ≥60 PASS，exit 0 | **PASS 143 / FAIL 0**，exit 0 | 固定 now；任务基线 139，实际 143 |
| 18 | 仓储 | createProgram 种入/事务/门禁/交付物/职能/summary | `php material/platform/tests/rnd-program-repository.php` | ≥25 PASS，exit 0 | **PASS 82 / FAIL 0**，exit 0 | `sqlite::memory:`；未连 MySQL |
| 19 | 页面（QA） | 4 新页 + /rnd 升级：主菜单/子导航/16 职能/9 阶段/16×9 矩阵/签核/CSRF/空态/筛选/权限 | `php material/platform/tests/rnd-program-pages.php` | ≥15 PASS，exit 0 | **PASS 49 / FAIL 0**，exit 0 | 含非法行业筛选、非数字/未知程序边界 |
| 20 | 集成（QA） | IntegrationService 9 键/计数/forProject/缺表降级 + 既有 6 页面 200 + 深链 + v1 回归 | `php material/platform/tests/rnd-v2-integration.php` | ≥8 PASS，exit 0 | **PASS 22 / FAIL 0**，exit 0 | SQLite 最小表；不连 MySQL |
| 21 | v1 回归 | v1 三个 R&D 测试 | `php tests/rnd-domain.php` 等 | 全 PASS | **113 / 60 / 36 PASS，0 FAIL** | v1 契约未回归 |
| 22 | i18n | UI 中文残留 + v2 键覆盖 | `php material/platform/bin/i18n-residual.php` | 0 UI，exit 0 | **UI 0 / 业务 P3 396；121 路由，跳过 1；exit 0** | nav.rnd/side.rnd_* 5 键 13/13 语种 |
| 23 | 全量自检 | verify | `php material/platform/bin/verify.php` | 0 FAIL | **PASS 1204 / FAIL 1**（manifest SHA-256:37），exit 1 | 失败=发布物 V-1，非 v2 代码 |
| 24 | 发布检查 | release-check（含 v2 两测试） | `php material/platform/bin/release-check.php` | READY | **PASS 268 / FAIL 3 / SKIP 1**；`BLOCKED (verify, regression, e2e)` | v2 7 个测试行全部 PASS；详情 §8.4 |
| 25 | 迁移 | 128 六表仅建表/UNIQUE/索引/无外键无删除 | `Select-String` 静态核对 | 0 destructive | **PASS**（6 表） | 未在 MySQL 执行（部署步骤） |

### 8.3 契约一致性核对

- 4 行业/9 阶段/16 职能均引用 `RndIndustryTemplates` 单一来源（页面/引擎无第二份）；矩阵 10 列（职能+9 阶段）、16 数据行、`na` 57 = 144 − Σ参与职能 87，与模板一致。
- 5 个 v2 页面均含 `rnd-program-tabs` 且 `aria-current` 唯一；`/rnd` 同时保留 v1 `rnd-tabs` 与 v2 程序 tabs；主菜单 `nav.rnd` 存在且当前高亮；子导航 4 项顺序正确。
- 权限：5 条 GET 均 `rnd.view`；5 条 POST 均登录+CSRF+`rnd.manage`；实测 admin 200 / rd 200 / buyer 403 / guest 302；无 CSRF POST 403；演示模式写保护（含 decide/create 均被数据库保护）。
- 集成：`overview()` 9 键计数/8 表白名单/缺表降级 0；`forProject()` 9 键；程序详情 6 个深链；集成页 8 模块；数据源单一（RndProgramPageData）。

### 8.4 缺陷 / 收口项（未改业务代码）

| ID | 级别 | 位置 | 复现 | 期望 | 实际 | 建议 |
|---|---|---|---|---|---|---|
| V-1 | P2 发布物 | `material/platform/manifest.json`（version 3.45.0，generated 11:33:15） | `php bin/verify.php`；`php storage/qa-manifest-check.php` | verify 0 FAIL | **PASS 1204 / FAIL 1（manifest SHA-256:37）**；v2 新文件未入 manifest | Lead 冻结后按项目流程重刷 manifest（`bin/snapshot.php`）再复跑 verify |
| V-2 | P3 发布物 | `material/platform/RELEASE` | `Get-Content RELEASE` | `git-ai-test-v3.46.0` | `git-ai-test-v3.45.0`（VERSION=3.46.0） | Lead 随 manifest 一并更新 RELEASE |
| V-3 | P3 UI 缺口 | `app/Router.php:1431` 与 5 个 v2 页面 | `POST /rnd/programs/discipline`（带 CSRF）实测 302+演示保护；页面源码 grep `action="/rnd/programs/discipline"` = 0 | 契约 §5 的职能更新 POST 有 UI 入口（或文档标注 API-only） | 路由/权限可用，但页面无表单，职能状态只能读不能从 UI 改 | 补职能更新表单或文档声明 API-only |

> 基线 RED（非本模块引入，已按契约 §8 注明）：release-check 的 `regression` 23 PASS/4 FAIL/2 SKIP（失败为 8095 DB 首页、8095 商城点评、8095 旧库 API、品类 API 24 类，均为既有 DB/旧库/服务端用例）；`e2e` 7 PASS/10 FAIL（API 报价/下单/结算/BOM 解析等，契约 §8 已记录既有 e2e 基线 BLOCKED）；`load_test` 8 PASS/0 FAIL。

### 8.5 未覆盖风险

- **R-v2-1 无真库 E2E（中）**：`DB_USER` 空，v2 写入成功路径与 128 真实 DDL 后行为未跑；SQLite 仓储 82 PASS 兜底。
- **R-v2-2 迁移执行（中）**：`database/128_rnd_enterprise.sql` 未在 MySQL 执行（仅建表、无删除）；落库后需补 createProgram/decideGate 真实事务冒烟。
- **R-v2-3 双引擎装配（低）**：`/rnd` 同时取 v1 `RndPageData` 与 v2 `RndProgramPageData`；DB 配置时双份查询，且 v2 每程序 5 次查询（N+1），未压测（`rnd.php:13,22`）。
- **R-v2-4 演示日期漂移（低）**：演示快照以 `date('Y-m-d')` 锚定当天（`RndProgramPageData.php:116`），门禁分数/延期随日期变化；页面测试只断言结构与标签，定量断言仅在 rnd-program-domain 固定 now 下成立。
- **R-v2-5 i18n 门禁盲区（低）**：v2 页面正文硬编码中文（en-US 渲染 `/rnd/programs` 实测 336 CJK），`i18n-residual` 的 0 UI 仅覆盖 PhraseTranslator 管道，与 v1 同口径。
- **R-v2-6 其它**：XSS 仅静态检查（未构造恶意 DB 数据）；`forProject()` 的 issue 计数为系统级（代码注释已说明，契约键名易误解）；V-3 对应 POST 分支无浏览器侧覆盖。

### 8.6 运行快照（sha256 前 12 位，12:20 前后版本）

`RndIndustryTemplates 798C75397EF6` · `RndProgramEngine 7C8248A4A8F1` · `RndProgramPageData 47D4FC4967A3` · `RndIntegrationService 1A172C17B66C` · `PdoRndProgramRepository 4A0CB1357A73` · `128_rnd_enterprise.sql 01CBB50711F9` · `rnd-program-detail 6A828A0D5DBB` · `rnd-program-pages 28B03B02E1A6` · `rnd-v2-integration ED40A4D5174D`。
注意：Lead 于 12:30:47 更新 `rnd-programs.php`/`rnd-program-detail.php`/`rnd-project-detail.php`（收口编辑）；QA 在 12:34 已复跑 7 个 rnd 测试全部 PASS。**最终 verify/release-check 以 Lead 冻结后 manifest+RELEASE 刷新后的复跑为准**。

## 9. v2.1 ODM Final Design Item（研发管理系统 v2.1 · 独立 QA）

> 执行：test-architect · 运行窗口：2026-12-07 15:04–15:2x（Asia/Shanghai）· PHP 8.4.3 · 契约 `docs/RND-NOTEBOOK-ODM.md`、`docs/RND-DATA-MODEL-ODM.md`
> 结论：**GO（功能）**。v2.1 Final Item 页面/集成/领域/仓储全部 PASS；剩余 3 项为发布收口（manifest、RELEASE、i18n 2 条残留，均 Lead 处理中），1 项 e2e 基线 BLOCKED。本任务未改业务代码。

### 9.1 交付与用例

- QA 新增 `tests/rnd-final-items-pages.php`（**PASS 49 / FAIL 0**，要求 ≥12）与 `tests/rnd-final-items-integration.php`（**PASS 40 / FAIL 0**，要求 ≥8），独立断言，不复用交付方测试；Lead 已把两者注册进 release-check（`rnd_final_items_pages`/`rnd_final_items_integration` 均 PASS）。
- 覆盖：`/rnd/final-items` 看板 KPI/四维筛选/清单表/门禁风险；`/rnd/programs/{id}` ODM 清单区（DVT/PVT/MP 分组 4/8/6、5 个写表单+CSRF、门禁阻断与签核）；未知程序空态；非法筛选回退；signals↔门禁联动；ODM↔BOM/FT/CA/sc_file 映射；既有页面 200 回归。

### 9.2 分层测试矩阵

| # | 层次 | 用例 | 命令 | 预期 | 实测结果 | 边界 / 备注 |
|---|---|---|---|---|---|---|
| 26 | 语法 | 14 个 v2.1 PHP 文件 `php -l` | `php -l <file>`（循环） | 0 语法错误 | **14/14 PASS** | 含 2 个 QA 新增测试 |
| 27 | 领域 | Final Item 状态机/证据/豁免/门禁叠加/摘要/度量/健康度/不可变 | `tests/rnd-program-domain.php` | 208 PASS（任务基线 207，Lead 更新后 208） | **PASS 208 / FAIL 0**，exit 0 | 固定 now；v2.1 后无回归 |
| 28 | 仓储 | 129 种入/更新/证据/摘要/事务 | `tests/rnd-program-repository.php` | 112 PASS | **PASS 112 / FAIL 0**，exit 0 | SQLite 内存库 |
| 29 | 页面（QA） | 看板 KPI/筛选/风险；详情清单区/5 表单+CSRF/门禁阻断/空态/权限 | `tests/rnd-final-items-pages.php` | ≥12 PASS | **PASS 49 / FAIL 0**，exit 0 | 含 `?program=` 深链、非法筛选、未知/非数字程序 |
| 30 | 集成（QA） | signalsForProject 计数/降级；signals↔门禁；模板 18=4/8/6；状态机证据；129/ODM 映射；回归 | `tests/rnd-final-items-integration.php` | ≥8 PASS | **PASS 40 / FAIL 0**，exit 0 | SQLite 最小表；不连 MySQL |
| 31 | v2 回归 | 程序页面/集成测试 | `rnd-program-pages` / `rnd-v2-integration` | 49 / 22 | **PASS 49 / 22，FAIL 0** | 无回归 |
| 32 | v1 回归 | v1 三项 | `rnd-domain` / `rnd-repository` / `rnd-pages` | 113/60/36 | **PASS，FAIL 0** | 无回归 |
| 33 | i18n | UI 残留门禁 | `bin/i18n-residual.php` | 0 条，exit 0 | **UI 2 条 / 业务 P3 428；122 路由，跳过 1；exit 1** | 新增 `全阶段未闭环 44`、`…来自程序门禁、缺陷、发布就绪度与阶段门检查` 未译；Lead 补翻译中，按任务口径不计 QA 缺陷 |
| 34 | 全量 | verify | `bin/verify.php` | 0 FAIL | **PASS 1212 / FAIL 1（manifest SHA-256:45）** | 失败=发布物 V-21-1，非代码 |
| 35 | 发布 | release-check | `bin/release-check.php` | READY | **PASS 269 / FAIL 3 / SKIP 1 → BLOCKED (verify, e2e, i18n_ui_residual)** | RND 9 个测试行全 PASS（含 208/112/49/22/49/40）；regression 27/0、load_test 8/0、i18n_ui_residual 4/1；e2e 7/10 基线 |
| 36 | 迁移 | 129 六类字段/UNIQUE/索引/无外键/无删除 | 集成测试静态断言 + `Select-String` | 0 destructive | **PASS**（1 表） | 未在 MySQL 执行（部署步骤） |

### 9.3 契约核对与 Lead 修复复验

- **模板**：laptop 18 条 = 4/8/6；phone 18、automotive 18、appliance 15；owner 映射（Thermal→ME、Part firmware→EE、Factory Test→FT、Certification→CA、Software BOM/APP→OS）与契约 §2.1 一致；全部 `is_block_gate=1`。
- **引擎**：`finalItemSummary` 9 键；`finalItemReadiness` = 100 − 10×blockers − 5×warnings；`gateReadiness` 对 dvt/pvt/mp 追加逐项阻断；状态机 `not_started→in_progress→ready→verified`、任意未终态可 waived、verified 需 evidence、waived 需 note；不可变 + `entity_type=final_item` 事件。**实测 metrics 双口径：`final_items_blocking=44`（全阶段）/`final_items_blocking_current=6`（当前阶段）；/rnd KPI 使用 6 并提示全阶段 44**。
- **Lead 修复复验**：① domain 回归已修（208/0）；② 深链已修：`/rnd/final-items` 同时接受 `program_id` 与 `program`，驾驶舱/集成页 `?program=1` 实测筛选 18 行（兼容测试通过）；③ Router `/rnd/programs/final-item` 写路径先 `RndProgramPageData::engine()` 校验 `source=database` 并调用 `withFinalItemStatus`，再落仓储 → 静态断言通过，HTTP 写路径不可绕过状态机/证据/豁免（引擎侧非法迁移/证据缺失/豁免缺失拒绝已实测）。
- **页面**：看板 KPI（69/24/35%/当前阶段阻断 6/未闭环 44/逾期 0）与演示数据一致；详情 5 写表单（submit/decide/discipline/deliverable/final-item）全 CSRF；程序 1 门禁 3/4 已认证 + Layout design 阻断；程序 3 signals “存在 2 个未关闭阻断问题” + waived 展示。

### 9.4 缺陷 / 收口项（未改代码）

| ID | 级别 | 位置 | 复现 | 期望 | 实际 | 建议 |
|---|---|---|---|---|---|---|
| V-21-1 | P2 发布物 | `material/platform/manifest.json` | `php bin/verify.php` | 0 FAIL | PASS 1212/FAIL 1（manifest SHA-256:45；15:24 复核 46，工作区仍在并发改动） | **已修**：Lead 冻结后 `bin/snapshot.php` 重刷 manifest/RELEASE，verify 0 FAIL |
| V-21-2 | P3 发布物 | `material/platform/RELEASE` | `Get-Content RELEASE` | `git-ai-test-v3.47.0` | `git-ai-test-v3.46.0`（VERSION=3.47.0） | **已修**：随 manifest 更新为 `git-ai-test-v3.47.0` |
| V-21-3 | P3 i18n 收口 | `views/pages/rnd.php:525,610` | `php bin/i18n-residual.php` | UI 残留 0，exit 0 | UI **2 条**，exit 1 | **已修**：拆分数字后补 13 语种词条（`全阶段未闭环`、`项 · 来自…`），复跑 UI 残留 0 |
| V-21-4 | 基线（非本模块） | `tests/e2e.php` | `php bin/release-check.php` | READY | e2e 7/10 FAIL（既有环境/浏览器基线，契约 §8 已注明） | 维持基线记录，不阻塞功能验收 |
| V-21-5 | P3 文档/可复现性 | `docs/RND-NOTEBOOK-ODM.md:135` | `Get-ChildItem tests/*.php` + `Select-String 'DB 模式' tests` | 声称的「SQLite DB 模式 E2E 14 PASS」应有可复跑测试文件并登记 release-check | 仓库 `tests/` 无对应文件 | **已修**：新增 `tests/rnd-final-items-db-e2e.php`（14 PASS）并登记 verify/release-check |

### 9.5 未覆盖风险

- **R-v2.1-1 无真库 E2E（中）**：`DB_USER` 空，Router final-item 的 DB 模式写入链路（含非法迁移拒绝后状态不变）仅静态+引擎单测证据；未在 MySQL 实库验证。
- **R-v2.1-2 迁移执行（中）**：`database/129_rnd_final_item.sql` 未执行 MySQL；落库后需补 createProgram 种入/updateFinalItem 事务冒烟。
- **R-v2.1-3 演示日期漂移（低）**：页面数据锚定 `date('Y-m-d')`，逾期/门禁分数随日期变化；测试仅断言结构与模板口径。
- **R-v2.1-4 性能（低）**：`/rnd`、程序详情按程序聚合 finalItems，未压测 N+1。
- **R-v2.1-5 i18n 盲区（低）**：v2.1 页面正文/子导航硬编码中文，i18n-residual 只覆盖 PhraseTranslator 管道。
- **R-v2.1-6 XSS（低）**：仅静态检查 `CuiHtml::e`/Cui* 组件，未构造恶意 DB 数据端到端。

### 9.6 运行快照

`RndProgramEngine 15:14:16` · `tests/rnd-program-domain.php 15:15:52`（Lead 修复后 208/0）· `rnd-final-items.php 15:15:44`（深链兼容）· `Router.php 15:14:49`（final-item 引擎校验）· QA 测试 `rnd-final-items-pages.php 15:17:31`（49 PASS）、`rnd-final-items-integration.php 15:17:38`（40 PASS）。
注：Lead 的 `RND-NOTEBOOK-ODM.md` §7 记录 QA 测试 46/36，为本轮新增断言前快照；最终以本文 49/40 为准。**最终发布收口（manifest/RELEASE/i18n）由 Lead 冻结后完成；本报告 verify/release-check 为 15:17–15:24 快照。**

### 8.7 Lead 收口复核（2026-12-07 12:45）

- **V-1/V-2 发布物**：已 `git add platform` + `bin/snapshot.php` 重刷 manifest/RELEASE，最终 verify 以刷新后为准（见根报告）。
- **V-3 职能更新 UI**：已补详情页「职能状态更新」表单（POST `/rnd/programs/discipline`，登录+CSRF+rnd.manage）；页面测试断言更新为 4 个写表单。
- **审计 P1 修复**：门禁批准改为服务端强制（引擎 + Router 双重校验，未就绪返回阻断原因）；DB signals 接 `sc_issue` 项目来源并写入引擎；程序详情融合面板改用项目级 `forProject`（缺列兼容降级）。
- **P2 日期边界**：`planned_end`/`due_date` 按自然日 23:59:59 比较。
- 收口后实测：domain **144**、repo **82**、pages **49**、v2 integration **22**、v1 domain/repo/pages **113/60/36**；i18n UI 残留 **0**；SQLite DB 模式 E2E **19 PASS**（门禁未就绪批准被拒、就绪后批准推进）。

### 9.7 Lead v2.1 收口复核（2026-12-07 15:30）

| 项 | 处理 | 实测 |
|---|---|---|
| Final Item 状态机 HTTP 强制 | Router 先引擎 `withFinalItemStatus` 再落库 | 非法跃迁/缺证据/终态回退拒绝且状态不变；合法链通过（E2E 14 PASS） |
| 健康度/KPI 口径 | 仅当前阶段阻断 + 全阶段逾期扣分；新增 `final_items_blocking_current`；KPI 用当前阶段 | domain **208/0**（新增 80 healthy/100 未来阶段/70 watch 断言） |
| 存量回填/129 依赖 | 新增 `backfillFinalItems()` + CLI；PageData 缺表降级 | repo **112/0**；E2E 回填幂等 PASS；文档补部署顺序 |
| 深链/可复现性 | `?program=` 兼容；新增 `tests/rnd-final-items-db-e2e.php` | QA pages **49/0**、integration **40/0**、DB E2E **14/0** |
| i18n 2 条 | 拆分数字后 13 语种补词条 | UI 残留 **0** |
| manifest/RELEASE | 冻结后重刷 | verify **0 FAIL**、RELEASE `git-ai-test-v3.47.0` |

最终 R&D 测试面：domain 208、program-repository 112、program-pages 49、v2 integration 22、final-items pages 49、final-items integration 40、final-items DB E2E 14、v1 113/60/36，全部 0 FAIL。
