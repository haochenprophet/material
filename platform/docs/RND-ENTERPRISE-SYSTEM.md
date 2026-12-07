# 企业级研发管理系统 v2（RND Enterprise）· 设计契约

> 基线：platform v3.46.0（本轮目标版本）· 前置：v1 `docs/RND-MANAGEMENT-SYSTEM.md`（项目/需求/缺陷/迭代/发布/度量）
> 目标：在 v1 之上补齐**行业化全生命周期**与**跨职能研发矩阵**，并与现有商业模型/分布式物料系统融合。
> 约束：只做加法；无 Composer；PHP 8.2+；数据库仅 `CREATE TABLE IF NOT EXISTS`；禁止任何数据库删除。

## 0. v2.1 增量：ODM Final Design Item（2026-12-07）

基于 `material/docs/notebook/DVT-PVT-MP-Final-Design-Item.xlsx` 的 18 条笔记本 ODM 阶段退出清单，v2.1 新增：

- `sc_rnd_final_item`（migration 129）：阶段/条目/类型/归口职能/artifacts/验收目标/状态/负责人/证据/有效期；
- `RndProgramEngine` Final Item 状态机与门禁强制：DVT/PVT/MP 阶段门追加清单阻断；
- 页面：`/rnd/final-items` 全局看板；程序详情「ODM Final Design Item」区；驾驶舱 KPI；集成页映射；
- 文档：`docs/RND-NOTEBOOK-ODM.md`（学习/映射）、`docs/RND-DATA-MODEL-ODM.md`（数据模型）。
- 存量回填：`bin/backfill-rnd-final-items.php`（幂等，仅 INSERT）；部署顺序为 127/128/129 → 代码 → 回填。
- 门禁强化：批准 DVT/PVT/MP 阶段门时，除原有交付物/职能/签核/外部信号外，还必须全部 Final Item verified/waived；HTTP 写路径经引擎状态机校验，verified 需证据、waived 需豁免说明。

详见 `docs/RND-NOTEBOOK-ODM.md`。

## 1. 范围

### 1.1 行业（`RndIndustryTemplates::INDUSTRIES`）

| code | 行业 | 产品形态 |
|---|---|---|
| `laptop` | 笔记本电脑 | notebook / ultrabook / gaming_notebook / chromebook / 2in1 |
| `phone` | 手机 | smartphone / foldable / feature_phone |
| `automotive` | 汽车电子 | adas_controller / infotainment / bms / telematics / sensor_module |
| `appliance` | 家用电器 | air_conditioner / refrigerator / washing_machine / kitchen_appliance / small_appliance |

### 1.2 生命周期（9 阶段，顺序即门禁）

`RFI → RFQ → KO → EVT → DVT → PVT → MVT → MP → EOL`

笔记本重点覆盖该九阶段；手机/汽车电子/家电复用同一门禁骨架，通过行业增量交付物与阶段别名（如汽车 A/B/C 样）差异化。

### 1.3 研发职能（16 个）

`ID/ME/Power/EE/Layout/EC/BIOS/Driver/SA/OS/FT/PM/QA/DQA/CA/SRD`——标签、职责、阶段参与、默认交付物统一由 `app/Data/RndIndustryTemplates.php` 提供，禁止在页面/引擎内另写一份。

### 1.4 与现有系统融合

- 程序 ↔ `sc_project`（物料/供应链项目）通过 `program.project_id` 关联；
- 程序详情展示：BOM/物料需求/合同/任务/问题单/需求的实时计数与深链；
- 新增 `app/Data/RndIntegrationService.php` 只读聚合现有表，不修改既有数据；
- 保留 v1 `/rnd` 全部页面与数据模型，v2 只新增程序域。

## 2. 数据模型（migration `database/128_rnd_enterprise.sql`）

六张表，全部 `CREATE TABLE IF NOT EXISTS`，InnoDB/utf8mb4，无外键/无级联/无删除：

| 表 | 关键字段 |
|---|---|
| `sc_rnd_program` | id PK；program_no UNIQUE；name；industry；product_type；customer；pm_owner；status（active/paused/closed）；current_phase；health_score；start_date/target_date；budget_cents/spent_cents；project_id NULL（关联 sc_project）；description；created_at/updated_at |
| `sc_rnd_program_phase` | id PK；program_id；phase；seq；status（locked/not_started/in_progress/gate_review/approved/rejected）；planned_start/planned_end/actual_start/actual_end；gate_decision/gate_reviewer/gate_note/decided_at；created_at/updated_at；UNIQUE(program_id,phase) |
| `sc_rnd_program_discipline` | id PK；program_id；phase；discipline；status（na/not_started/in_progress/review/approved）；owner；progress；note；updated_at；UNIQUE(program_id,phase,discipline) |
| `sc_rnd_deliverable` | id PK；program_id；phase；discipline；name；doc_type（doc/cad/test/cert/tool/image）；is_required TINYINT；status（draft/review/approved/released/waived）；owner；due_date；version；file_ref；note；created_at/updated_at；KEY(program_id,phase,discipline) |
| `sc_rnd_program_review` | id PK；program_id；phase；status（pending/approved/rejected）；reviewer；qa_signoff/dqa_signoff/ca_signoff TINYINT；decision_note；decided_at；created_at；UNIQUE(program_id,phase) |
| `sc_rnd_program_event` | id PK；program_id；entity_type；entity_id；actor；action；message；created_at；KEY(program_id,id) |

创建程序时由仓储按 `RndIndustryTemplates::template($industry)` 种入：9 条 phase、phase×职能条目（仅模板参与职能）、交付物（含 required 标记，status=draft）、9 条 review（pending，可延迟创建）、1 条 created 事件。

## 3. 领域引擎 `RndProgramEngine`（`app/Data/RndProgramEngine.php`）

纯数组、无 IO、不可变（`with*` 返回新实例并追加事件）。构造：

```php
$engine = new RndProgramEngine([
  'programs' => [...], 'phases' => [...], 'disciplines' => [...],
  'deliverables' => [...], 'reviews' => [...], 'events' => [...],
  'signals' => ['1' => ['open_blockers' => 0, 'open_issues' => 2, 'linked_project_id' => 1]],
], '2026-12-07 10:00:00');
```

### 3.1 读取

- `program(string $id): array`（含 industry_label/current_phase_label/health）
- `programs(?string $industry = null): array`
- `phases(string $programId): array`（按 seq）
- `phase(string $programId, string $phase): array`
- `disciplines(string $programId, ?string $phase = null): array`
- `matrix(string $programId): array`（`discipline => [phase => status]`，16 行 × 9 阶段）
- `deliverables(string $programId, ?string $phase = null, ?string $discipline = null): array`
- `deliverable(string $programId, string $deliverableId): array`
- `timeline(?string $programId = null): array`（created_at DESC, id DESC, ≤50）

### 3.2 判定

- `phaseProgress(string $programId): array` → `['current'=>string,'approved'=>list<string>,'pending'=>list<string>,'percent'=>int,'delayed'=>bool]`
- `gateReadiness(string $programId, string $phase): array` → `['phase','label','ready'=>bool,'score'=>int,'blockers'=>[],'warnings'=>[],'signoffs'=>['qa'=>bool,'dqa'=>bool,'ca'=>bool]]`
- `disciplineSummary(string $programId, string $discipline): array` → `['active'=>int,'approved'=>int,'pending'=>int,'deliverables'=>int,'coverage'=>int]`
- `programHealth(string $programId): array` → `['score'=>int,'level'=>'healthy|watch|risk','reasons'=>[]]`
- `metrics(?string $industry = null): array` → programs/active/by_industry[4]/phase_distribution[9]/gate_ready/gate_blocked/delayed/cert_pending/discipline_load/avg_health/eol
- `dashboard(): array` → metrics + industry breakdown + phase funnel + gate queue + risks + recent_events
- `snapshot(): array`

**门禁规则（gateReadiness）**：

1. 上一阶段必须 approved（rfi 除外）；
2. 本阶段 `is_required=1` 的交付物必须 `approved/released`；`waived` 计入 warning；
3. 本阶段参与的每个职能（`RndIndustryTemplates::PHASE_DISCIPLINES`）状态必须为 `review/approved`（`na` 视为满足）；
4. 签核：EVT/DVT/QA+DQA；PVT/MVT 需 QA+DQA；MP 需 QA+DQA+CA；其余阶段至少 DQA（rfi/rfq 用 PM 评审代替）；
5. `signals[program_id].open_blockers > 0` → blocker；
6. score = max(0, 100 - 10×blocker 数 - 5×warning 数)；`ready = blockers === []`。

**推进规则（withPhaseDecision）**：

- `decision=approved`：写 review approved + phase approved + 程序 current_phase 移到下一个未 approved 阶段；MP approved 后 current_phase=MP；EOL approved 后程序 status=closed。
- `decision=rejected`：phase 状态 rejected（可重新 submit），不移动 current_phase。
- `submit`：phase 状态 gate_review（只允许当前阶段）。

**健康度扣分**：required 交付物逾期 -5/项；阶段计划结束日已过且未 approved -10/阶段；open_blocker -15/个；open_issues>10 -5；无 PM 负责人 -10。

### 3.3 不可变更新

- `withPhaseDecision(string $programId, string $phase, string $decision, array $signoffs, string $reviewer, string $note = ''): self`
- `withPhaseSubmit(string $programId, string $phase, string $actor = '系统'): self`
- `withDeliverableStatus(string $programId, string $deliverableId, string $status, ?string $actor = null): self`
- `withDisciplineStatus(string $programId, string $phase, string $discipline, string $status, ?string $owner = null): self`

非法阶段/职能/状态/迁移一律抛 `InvalidArgumentException`（中文）。

## 4. 仓储与集成

### 4.1 `PdoRndProgramRepository`

MySQL/SQLite 兼容、全预处理：

```php
__construct(PDO $pdo)
createProgram(array $input): int          // 按模板种入 phases/disciplines/deliverables，事务
programs(?string $industry = null): array
findProgram(int $id): ?array
phases(int $programId): array
findPhase(int $programId, string $phase): ?array
disciplines(int $programId, ?string $phase = null): array
deliverables(int $programId, ?string $phase = null, ?string $discipline = null): array
findDeliverable(int $programId, int $deliverableId): ?array
updateDeliverable(int $programId, int $deliverableId, string $status, ?string $owner = null, string $note = ''): void
updateDiscipline(int $programId, string $phase, string $discipline, string $status, ?string $owner = null): void
reviews(int $programId): array
decideGate(int $programId, string $phase, string $decision, array $signoffs, string $reviewer, string $note = ''): void  // 事务：review+phase+program+event
submitPhase(int $programId, string $phase, string $actor = '系统'): void
events(int $programId, int $limit = 50): array
summary(?string $industry = null): array
```

### 4.2 `RndIntegrationService`（`app/Data/RndIntegrationService.php`）

只读聚合，表名固定白名单：

```php
__construct(PDO $pdo)
overview(): array
// ['materials'=>int,'boms'=>int,'demands'=>int,'contracts'=>int,'projects'=>int,'tasks'=>int,'tasks_open'=>int,'issues'=>int,'issues_open'=>int]
forProject(?int $projectId): array
// ['project'=>?array,'bom_count','bom_line_count','demand_count','contract_count','task_open','task_total','issue_open','issue_total']
```

表映射：`sc_material`、`sc_bom`、`sc_bom_line`、`sc_demand`、`sc_contract`、`sc_project`、`sc_task`、`sc_issue`；查询异常时返回 0 并 AppLog warning，不抛出。

## 5. 路由与页面

| 路由 | 页面 | 说明 |
|---|---|---|
| `/rnd` | `rnd.php`（升级） | v2 驾驶舱：行业组合、阶段漏斗、门禁队列、风险、v1 指标 |
| `/rnd/programs` | `rnd-programs.php` | 程序列表 + 新建（行业/产品形态/客户/PM/日期/关联项目） |
| `/rnd/programs/{id}` | `rnd-program-detail.php` | 程序驾驶舱：9 阶段步进、门禁就绪度与签核、16×9 职能矩阵、阶段交付物、系统融合面板、时间线 |
| `/rnd/disciplines` | `rnd-disciplines.php` | 16 职能看板：职责、参与程序、待办交付物 |
| `/rnd/integration` | `rnd-integration.php` | 与现有商业模型/物料系统融合总览 |

全部 `permission => 'rnd.view'`，写入走 `rnd.manage`。主菜单新增 `nav.rnd`（`/rnd`，active=rnd），侧栏研发分组新增 程序/职能矩阵/系统集成。

POST（统一登录 + CSRF + rnd.manage）：

- `/rnd/programs`：`industry,name,product_type,customer,pm_owner,start_date,target_date,budget_cents,project_id`
- `/rnd/programs/submit`：`program_id,phase`
- `/rnd/programs/decide`：`program_id,phase,decision,reviewer,note,signoff_qa,signoff_dqa,signoff_ca`
- `/rnd/programs/deliverable`：`program_id,deliverable_id,status,owner`
- `/rnd/programs/discipline`：`program_id,phase,discipline,status,owner`

## 6. 测试与验收

| 测试 | 最低要求 | 实测（2026-12-07 收口） |
|---|---|---|
| `tests/rnd-program-domain.php` | ≥ 60 PASS：模板 4 行业、16 职能、9 阶段；门禁规则/签核/推进/回退/健康度/metrics/dashboard/不可变 | **144 PASS / 0 FAIL** |
| `tests/rnd-program-repository.php` | ≥ 25 PASS：SQLite 建表、createProgram 种入数量、交付物/职能/门禁事务、events、summary | **82 PASS / 0 FAIL** |
| `tests/rnd-program-pages.php` | ≥ 15 PASS：4 页面渲染、主菜单入口、矩阵、CSRF、空态、演示数据 | **49 PASS / 0 FAIL** |
| `tests/rnd-v2-integration.php` | ≥ 8 PASS：RndIntegrationService 计数、既有页面 200、程序详情深链、v1 回归不受影响 | **22 PASS / 0 FAIL** |
| i18n | `i18n-residual` UI 中文残留 0；新增 UI 键 13 语种齐备 | UI 残留 **0**；121 路由 |
| 回归 | `verify.php` 0 FAIL；`release-check.php` 无新增失败；既有商业模型/物料测试全 PASS | verify **0 FAIL**；regression 29 PASS/0 FAIL；R&D 7 项测试全 PASS |

**门禁强制（收口加固）**：`withPhaseDecision(approved)` 现在先校验 `gateReadiness`（含本次提交签核覆盖），未就绪抛 `InvalidArgumentException`；Router `/rnd/programs/decide` 写库前再次校验并返回阻断原因。SQLite DB 模式 E2E 覆盖「未就绪批准被拒、就绪后批准推进」。

## 7. 文件清单（新增）

```text
app/Data/RndIndustryTemplates.php      （已完成，Lead 维护）
app/Data/RndProgramEngine.php
app/Data/RndProgramPageData.php        （页面取数 + 演示数据）
app/Data/RndIntegrationService.php
app/Repository/PdoRndProgramRepository.php
database/128_rnd_enterprise.sql
views/pages/rnd-programs.php
views/pages/rnd-program-detail.php
views/pages/rnd-disciplines.php
views/pages/rnd-integration.php
views/components/rnd-program-tabs.php
tests/rnd-program-domain.php
tests/rnd-program-repository.php
tests/rnd-program-pages.php
tests/rnd-v2-integration.php
docs/RND-ENTERPRISE-SYSTEM.md（本文）
docs/RND-INDUSTRY-LIFECYCLE.md
docs/RND-DISCIPLINE-MATRIX.md
```

共享文件由 Lead 修改：`app/Router.php`、`framework/CuiHeader.php`、`framework/CuiSidebar.php`、`VERSION`、`CHANGELOG.md`、`bin/verify.php`、`bin/release-check.php`、`i18n/locales/*`、`i18n/phrases/*`、`manifest.json`、`RELEASE`。
