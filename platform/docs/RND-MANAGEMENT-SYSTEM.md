# 研发管理系统（R&D Management System）

> 版本：v1.0（设计契约）· 目标基线：platform v3.45.0
> 定位：在格物致知平台内新增**研发交付管理**内部域，覆盖研发项目、需求、缺陷、迭代、发布、阶段门评审与研发度量。
> 约束：只做加法；不修改/删除既有 `sc_*` 业务表；不执行任何数据库删除；无 Composer 依赖；PHP 8.2+。

## 1. 背景与边界

平台已有 `ProjectTaskBoard`（项目/任务/里程碑/阶段门判断器，51 PASS）与 `TaskPlanner`、`PdoTaskRepository`，但缺少研发组织视角的**需求池、缺陷闭环、迭代节奏、发布就绪度与研发度量**。

本模块补齐这条纵向切片：

```text
研发项目立项
  → 需求评审（draft → review → approved → in_dev → verified → released）
  → 迭代排期（planned → active → closed）
  → 缺陷闭环（open → triage → fixing → verifying → closed）
  → 阶段门评审（concept / plan / development / validation / launch）
  → 发布就绪检查（release readiness + blockers）
  → 研发度量（velocity、throughput、defect density、WIP、健康度）
```

非目标（v1 明确不做）：

- 不做代码仓库/CI 集成、不做工时打卡、不做甘特图拖拽；
- 不做外部 PDM/PLM 同步；
- 不做数据库删除/归档（数据生命周期后续单独评审）；
- 不替换既有 `/projects`、`/tasks`，只新增 `/rnd` 域。

## 2. 角色与权限

| 角色 | 说明 | 权限 |
|---|---|---|
| `rd` | 研发经理/工程师 | `rnd.view`、`rnd.manage` |
| `admin` | 平台运营/管理员 | `*`（已有） |

- `Rbac::PERMISSIONS` 新增 `rd` 角色；`Auth::USERS` 新增演示账号 `rd@demo`（密码同 `demo123`，名称「周研发」）。
- 所有 `/rnd*` 路由使用 `permission => 'rnd.view'`；所有 POST 写操作要求登录 + CSRF + `rnd.manage`。
- 演示账号 `admin@demo`、`rd@demo` 均可访问。

## 3. 数据模型（migration `database/127_rnd_management.sql`）

全部 `CREATE TABLE IF NOT EXISTS`，`ENGINE=InnoDB`，`utf8mb4`，无外键级联删除、无 DELETE/TRUNCATE/DROP。

### 3.1 `sc_rnd_project`

| 字段 | 类型 | 说明 |
|---|---|---|
| id | BIGINT UNSIGNED PK AI | |
| project_no | VARCHAR(40) UNIQUE | `RDP-YYYYMMDD-XXXXX` |
| name | VARCHAR(160) | 项目名称 |
| project_type | VARCHAR(16) | `npi` / `ipd` / `platform` / `prestudy` |
| stage | VARCHAR(16) | `concept` / `plan` / `development` / `validation` / `launch` |
| status | VARCHAR(16) | `active` / `paused` / `closed` |
| owner | VARCHAR(80) | 项目负责人 |
| start_date | DATE NULL | |
| target_date | DATE NULL | |
| budget_cents | BIGINT UNSIGNED | 预算（分） |
| spent_cents | BIGINT UNSIGNED | 已用（分） |
| created_at / updated_at | DATETIME(3) | |

### 3.2 `sc_rnd_requirement`

`id`、`req_no` UNIQUE、`project_id`、`title`、`description`、`priority`（`p0`~`p3`）、`status`（`draft`/`review`/`approved`/`in_dev`/`verified`/`released`/`rejected`）、`owner`、`acceptance_criteria`、`estimate_points` DECIMAL(6,1)、`iteration_id` NULL、`release_id` NULL、`due_date` DATE NULL、`created_at`、`updated_at`；索引 `(project_id,status)`、`(release_id)`。

### 3.3 `sc_rnd_defect`

`id`、`defect_no` UNIQUE、`project_id`、`requirement_id` NULL、`title`、`description`、`severity`（`blocker`/`critical`/`major`/`minor`）、`status`（`open`/`triage`/`fixing`/`verifying`/`closed`/`rejected`）、`owner`、`found_in_release` VARCHAR(40)、`root_cause`、`resolved_in_release` NULL、`created_at`、`updated_at`；索引 `(project_id,status,severity)`。

### 3.4 `sc_rnd_iteration`

`id`、`iteration_no` UNIQUE、`project_id`、`name`、`goal`、`status`（`planned`/`active`/`closed`/`cancelled`）、`capacity_points` DECIMAL(6,1)、`planned_points` DECIMAL(6,1)、`start_date` DATE NULL、`end_date` DATE NULL、`created_at`、`updated_at`。

### 3.5 `sc_rnd_release`

`id`、`release_no` UNIQUE、`project_id`、`version` VARCHAR(40)、`name`、`status`（`draft`/`testing`/`approved`/`released`/`cancelled`）、`gate` VARCHAR(16)（对应阶段门）、`planned_date` DATE NULL、`released_at` DATETIME NULL、`notes`、`created_at`、`updated_at`。

### 3.6 `sc_rnd_gate_review`

`id`、`project_id`、`gate` VARCHAR(16)、`status`（`pending`/`approved`/`rejected`）、`reviewer`、`decision_note`、`decided_at` DATETIME NULL、`created_at`；UNIQUE `(project_id,gate)`。

### 3.7 `sc_rnd_event`

`id`、`project_id`、`entity_type`（`project`/`requirement`/`defect`/`iteration`/`release`/`gate`）、`entity_id`、`actor`、`action`、`message`、`created_at`；索引 `(project_id,id)`。

## 4. 领域引擎 `RndDeliveryEngine`（`app/Data/RndDeliveryEngine.php`）

纯数组、无 DB、无外部服务；不可变（`with*` 返回新实例）。构造输入：

```php
$engine = new RndDeliveryEngine([
    'projects'     => [...],
    'requirements' => [...],
    'defects'      => [...],
    'iterations'   => [...],
    'releases'     => [...],
    'reviews'      => [...], // 阶段门评审
    'events'       => [...], // 可选时间线
], '2026-12-07 10:00:00');
```

### 4.1 常量

- `STAGES = ['concept','plan','development','validation','launch']`；`STAGE_LABELS` 中文标签。
- `PROJECT_TYPES = ['npi','ipd','platform','prestudy']`；`PROJECT_STATUSES = ['active','paused','closed']`。
- `REQ_STATUSES`；`REQ_TRANSITIONS`（draft→review；review→approved/rejected；approved→in_dev/rejected；in_dev→verified；verified→released；rejected→review）。
- `DEFECT_STATUSES`；`DEFECT_TRANSITIONS`（open→triage/rejected；triage→fixing/rejected；fixing→verifying；verifying→closed/reopened；reopened→triage/fixing；closed→[]）。
- `ITERATION_TRANSITIONS`（planned→active/cancelled；active→closed；closed→[]；cancelled→[]）。
- `RELEASE_TRANSITIONS`（draft→testing/cancelled；testing→approved/cancelled；approved→released；released→[]；cancelled→[]）。
- `SEVERITIES = ['blocker','critical','major','minor']`；`PRIORITIES = ['p0','p1','p2','p3']`。

### 4.2 读取

| 方法 | 返回 |
|---|---|
| `project(string $id): array` | 项目（含 `stage_label`、`health`） |
| `projects(): array` | 全部项目 |
| `requirements(?string $projectId=null): array` | 需求列表（可按项目过滤） |
| `requirement(string $id): array` | 单条需求 |
| `defects(?string $projectId=null): array` | 缺陷列表 |
| `defect(string $id): array` | 单条缺陷 |
| `iterations(?string $projectId=null): array` | 迭代列表 |
| `releases(?string $projectId=null): array` | 发布列表 |
| `reviews(string $projectId): array` | 阶段门评审 |

找不到时抛 `InvalidArgumentException`（中文信息）。

### 4.3 状态迁移（不可变）

```php
withRequirementTransition(string $id, string $to, ?string $actor = null): self
withDefectTransition(string $id, string $to, ?string $actor = null): self
withIterationTransition(string $id, string $to): self
withReleaseTransition(string $id, string $to): self
```

非法迁移 / 未知状态抛 `InvalidArgumentException`；成功迁移自动补事件（`events` 末尾追加，`created_at` 用注入的 `$now`）。

### 4.4 就绪度与度量

```php
requirementReadiness(string $id): array
// ['ready'=>bool,'blockers'=>string[],'warnings'=>string[]]
// ready：需求状态为 verified/released；关联未关闭缺陷为 0。

iterationReport(string $id): array
// ['iteration'=>array,'committed'=>float,'completed'=>float,'remaining'=>float,
//  'open_requirements'=>int,'open_defects'=>int,'velocity'=>float,'can_close'=>bool,
//  'blockers'=>string[],'warnings'=>string[]]
// 说明：warnings 为附加键（如计划点 > 容量），不参与 can_close 判定。

releaseReadiness(string $id): array
// ['ready'=>bool,'score'=>int(0-100),'blockers'=>string[],'warnings'=>string[]]
// blockers：①发布内需求未 verified/released；②与发布关联（requirement_id 属于发布内需求，
//   或 found_in_release = 发布 version）的 blocker/critical 缺陷未关闭；③发布门评审未 approved。
// warnings：计划日期已过；无关联需求。无需求且门评审通过时 ready=true（仅 warning）。

gateReadiness(string $projectId, string $gate): array
// ['gate'=>string,'label'=>string,'status'=>'approved|rejected|pending|missing',
//  'ready'=>bool,'blockers'=>string[],'warnings'=>string[]]
// ready = 该门评审 approved 且项目内无未关闭 blocker 缺陷；评审 approved 但有 blocker 时 ready=false。

projectHealth(string $projectId): array
// ['score'=>int,'level'=>'healthy|watch|risk','reasons'=>string[]]

metrics(?string $projectId=null): array
// ['projects'=>int,'active_projects'=>int,'requirements'=>int,'released_requirements'=>int,
//  'open_defects'=>int,'blocker_defects'=>int,'critical_defects'=>int,
//  'wip'=>int,'velocity'=>float,'throughput'=>int,'defect_density'=>float,
//  'release_ready'=>int,'release_total'=>int,'overdue_requirements'=>int]

dashboard(): array
// ['metrics'=>array,'projects'=>list<health 摘要>,'risks'=>list<array{type,project_id,message,level}>,
//  'gates'=>list<array{project_id,gate,status,ready}>, 'recent_events'=>list<array>]

timeline(?string $projectId=null): array
// 事件倒序（按 created_at/id），最多 50 条
```

### 4.5 校验规则

- 项目类型/阶段/状态必须合法；`start_date`/`target_date` 为 `Y-m-d`，target 不得早于 start；预算/已用为非负整数。
- 需求优先级、状态合法；`estimate_points >= 0`；`req_no` 唯一。
- 缺陷严重级/状态合法；`defect_no` 唯一。
- 迭代容量/计划点非负；计划点不得超过容量时给出 warning（不阻断）。
- 发布版本非空；`release_no` 唯一。
- 重复 id / 引用不存在抛 `InvalidArgumentException`。

## 5. 仓储 `PdoRndRepository`（`app/Repository/PdoRndRepository.php`）

MySQL/SQLite 兼容（测试用 `sqlite::memory:`），全部预处理语句。方法：

```php
__construct(PDO $pdo)
createProject(array $input): int
projects(): array
findProject(int $id): ?array
createRequirement(array $input): int
requirements(?int $projectId = null, string $status = ''): array
transitionRequirement(int $id, string $to, ?int $actorUserId = null, string $note = ''): void
createDefect(array $input): int
defects(?int $projectId = null, string $status = ''): array
transitionDefect(int $id, string $to, ?int $actorUserId = null, string $note = ''): void
createIteration(array $input): int
iterations(?int $projectId = null): array
transitionIteration(int $id, string $to): void
createRelease(array $input): int
releases(?int $projectId = null): array
transitionRelease(int $id, string $to): void
reviewGate(int $projectId, string $gate, string $decision, string $reviewer, string $note = ''): int
gateReviews(int $projectId): array
events(?int $projectId = null, int $limit = 50): array
summary(): array
```

规则：

- 单号生成：`RDP-` / `REQ-` / `DEF-` / `ITR-` / `REL-` + `Ymd` + 5 位随机大写十六进制。
- 写操作先校验，再 INSERT/UPDATE；迁移非法抛 `InvalidArgumentException`；目标不存在抛 `RuntimeException`。
- 每次写操作追加 `sc_rnd_event`（entity_type/entity_id/action/message）。
- 所有列表按 `id DESC`，`LIMIT 300`。
- `summary()` 返回 11 个计数键（projects/active_projects/requirements/released_requirements/open_defects/blocker_defects/critical_defects/wip/release_total/release_ready/overdue_requirements），与 `metrics()` 同名键同口径；`metrics()` 另含 velocity/throughput/defect_density 3 个派生键。无项目时全 0。

## 6. 路由与页面

| 路由 | 页面 | 说明 |
|---|---|---|
| `/rnd` | `views/pages/rnd.php` | 研发驾驶舱：KPI、项目健康、阶段门、风险、事件 |
| `/rnd/projects` | `views/pages/rnd-projects.php` | 项目列表 + 立项表单（POST `/rnd/projects`） |
| `/rnd/projects/{id}` | `views/pages/rnd-project-detail.php` | 项目详情：阶段门、需求、缺陷、迭代、发布、时间线 |
| `/rnd/requirements` | `views/pages/rnd-requirements.php` | 需求池 + 新建（POST `/rnd/requirements`）+ 迁移（POST `/rnd/requirements/transition`） |
| `/rnd/defects` | `views/pages/rnd-defects.php` | 缺陷看板 + 新建（POST `/rnd/defects`）+ 迁移（POST `/rnd/defects/transition`） |
| `/rnd/iterations` | `views/pages/rnd-iterations.php` | 迭代列表 + 新建（POST `/rnd/iterations`）+ 迁移（POST `/rnd/iterations/transition`） |
| `/rnd/releases` | `views/pages/rnd-releases.php` | 发布就绪度 + 新建（POST `/rnd/releases`）+ 迁移（POST `/rnd/releases/transition`） |
| `/rnd/metrics` | `views/pages/rnd-metrics.php` | 研发度量：velocity、吞吐、缺陷密度、WIP、阶段漏斗 |

页面要求：

- 全部使用 `Cui*` 组件（`CuiPageHeader`、`CuiBreadcrumb`、`CuiTable`、`CuiBadge`、`CuiButton`、`CuiEmpty` 等），不新增前端框架。
- 数据库未配置时使用 `RndDemoData::snapshot()` 渲染完整演示数据；页面顶部提示“演示数据”。
- 写操作表单带 `Cui::csrfField()`、`Cui::url()`；错误/成功用 `Cui::flash()`。
- 深链：`/rnd/projects/{id}` 不存在时渲染 `CuiEmpty`。
- 所有页面加入 `RndTabs` 子导航（`views/components/rnd-tabs.php`），当前页 `aria-current="page"`。

## 7. 演示数据 `RndDemoData`（`app/Data/RndDemoData.php`）

`RndDemoData::snapshot(): array` 返回可直接喂给 `RndDeliveryEngine` 的数组：

- 3 个项目：`RDP-智能网关 NPI`（development）、`RDP-边缘计算平台 IPD`（plan）、`RDP-传感器预研`（concept）。
- 12 条需求（覆盖各状态/优先级）、10 条缺陷（含 blocker/critical/major/minor）、6 个迭代（2 closed / 2 active / 2 planned）、4 个发布（approved / testing / draft / draft）、8 条阶段门评审、若干事件。

页面/测试共用该演示数据，保证 UI 与引擎结果一致。

## 8. 验收

| 项 | 标准 | 实测（2026-12-07） |
|---|---|---|
| 领域测试 | `tests/rnd-domain.php` ≥ 25 PASS | **113 PASS / 0 FAIL**（含跨项目缺陷、当天到期边界） |
| 仓储测试 | `tests/rnd-repository.php` ≥ 12 PASS（SQLite 内存库） | **60 PASS / 0 FAIL**（含引用完整性） |
| 页面/路由测试 | `tests/rnd-pages.php` ≥ 8 PASS（演示数据渲染、导航、CSRF、空态） | **36 PASS / 0 FAIL**（含 source 横幅断言） |
| 全量自检 | `php material/platform/bin/verify.php` 0 FAIL | **1172 PASS / 0 FAIL / 0 WARN** |
| 发布检查 | `php material/platform/bin/release-check.php` 0 FAIL | 见 `storage/`/发布记录；既有 `e2e`、`load_test` 在无浏览器/无压测环境下 BLOCKED（基线同） |
| i18n | `bin/i18n-residual.php` UI 中文残留 = 0 | **0 条**（117 路由；新增正文短语已补 13 语种词条） |
| 版权/删除 | 无 DELETE/TRUNCATE/DROP/ALTER DROP；migration 仅 CREATE TABLE IF NOT EXISTS | 通过（迁移文件静态校验 destructive=0） |

**部署边界**：`database/127_rnd_management.sql` 已交付但**未在 MySQL 执行**（无迁移窗口/DBA 复核）；执行前需按 `database/README.md` 流程，仅建表、无数据变更。SQLite 集成冒烟（仓储→引擎→页面→POST）已通过。

**架构复核收口（2026-12-07）**：`RND-ARCHITECTURE-REVIEW.md` 结论 GO-WITH-RISKS；P1 已修复——①发布就绪度缺陷按同项目/发布内需求限定（跨项目同版本号不再误阻断）；②`RndPageData` 输出 `source=database|demo_empty|demo_error|demo_not_configured`，横幅按来源提示；③仓储写前校验迭代/发布/需求引用存在且同项目。P2 中「日期边界」已按自然日比较修复；其余 P2（事务、LIMIT 300、重复取数、Router 拆分）列入下迭代。

## 9. 文件清单

```text
app/Data/RndDeliveryEngine.php
app/Data/RndDemoData.php
app/Repository/PdoRndRepository.php
views/pages/rnd.php
views/pages/rnd-projects.php
views/pages/rnd-project-detail.php
views/pages/rnd-requirements.php
views/pages/rnd-defects.php
views/pages/rnd-iterations.php
views/pages/rnd-releases.php
views/pages/rnd-metrics.php
views/components/rnd-tabs.php
database/127_rnd_management.sql
tests/rnd-domain.php
tests/rnd-repository.php
tests/rnd-pages.php
docs/RND-MANAGEMENT-SYSTEM.md（本文）
docs/RND-DATA-MODEL.md
docs/RND-TEST-MATRIX.md
```

共享文件由 Lead 统一修改：`app/Router.php`、`app/Security/Rbac.php`、`app/Security/Auth.php`、`framework/CuiSidebar.php`、`VERSION`、`RELEASE`、`CHANGELOG.md`、`bin/verify.php`、`bin/run-domain-tests.php`、`manifest.json`。
