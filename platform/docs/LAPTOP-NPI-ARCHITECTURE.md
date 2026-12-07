# 全球笔记本电脑 NPI 平台 · 架构与实现契约（v3.0）

> 基线：platform v3.47.0（研发管理 v2.1）。目标：新增独立模块「NPI 平台」，复用既有 UI/仓储/集成能力，不破坏既有页面。
> 相关：`LAPTOP-NPI-INDUSTRY-RESEARCH.md`、`LAPTOP-NPI-REQUIREMENTS.md`。

## 1. 模块边界

```text
material/platform/
  app/Data/LaptopNpiTemplates.php      模板单源：9 画像 / 生命周期 / 阶段 / 工作流 / 检查项 / 任务 / 合规
  app/Data/LaptopNpiEngine.php         纯领域引擎：阶段/门禁/就绪/任务/风险/决策/指导/KPI
  app/Data/LaptopNpiPageData.php       页面取数：DB 快照 / 演示快照
  app/Repository/PdoLaptopNpiRepository.php  7+1 表持久化、事务、事件
  database/130_laptop_npi.sql          仅 CREATE TABLE IF NOT EXISTS（8 表）
  views/pages/laptop-npi*.php          7 个页面
  views/components/laptop-npi-tabs.php 子导航
  tests/laptop-npi-{domain,repository,pages,integration}.php
  docs/LAPTOP-NPI-*.md
```

## 2. 模板契约 `LaptopNpiTemplates`

常量：

- `PROFILES`：code => 画像（generic/lenovo/asus/dell/hp/apple/intel/amd/ibm）
  - `label`, `company_type`, `region`, `lifecycle_model`, `description`, `evidence`, `gate_strictness`(1-3), `workstream_weights`, `markets`, `roles`, `sops`
- `LIFECYCLE_MODELS`：code => `[label, stages[]]`
  - `global_npi`：strategy, rfi, rfq, concept, plan, design, evt, dvt, pvt, mp, sustaining, eol（12）
  - `ipd`：concept, plan, develop, verify, launch, sustain（6）
  - `apqp_odm`：acquisition, planning, process_design, npi_build, ramp（5）
  - `platform_vendor`：platform_define, reference_design, enabling, validation, launch（5）
  - `vertical_integration`：prototype, evt, dvt, pvt, mp, sustaining（6）
- `STAGES`：stage_code => label/label_en/objective/phase_type/standard_duration_days/key_outputs
- `WORKSTREAMS`：code => label/owner_role/icon/description/kpi
  - product_design, supply_chain, manufacturing, quality, compliance, commercial, service
- `CHECKS`：stage_code => workstream => list of checks
  - `code`, `name`, `description`, `required`, `role`, `evidence`（实现字段名；`owner_role` 为设计稿旧名）
  - 每个 stage 至少覆盖 3 个工作流；global_npi 每阶段 4-7 项
- `TASKS`：stage_code => list of task templates（code,title,workstream,owner_role,priority,offset_days）
- `ROLES`：role_code => label
- `COMPLIANCE`：market => requirements[]（cert code/name/region/blocking）
- 方法：`profile($code)`, `lifecycle($code)`, `stagesFor($profileCode)`, `checksFor($profileCode, $stage)`, `taskTemplatesFor($stage)`, `complianceForMarkets(array)`, `profileOptions()`, `workstreamOptions()`, `gateStrictness($profile)`。

## 3. 数据模型（migration `130_laptop_npi.sql`）

1. `sc_laptop_npi_template`：id, code UNIQUE, name, base_profile, lifecycle_model, config_json, is_system, status, created_at, updated_at。
2. `sc_laptop_npi_program`：id, program_no, name, template_code, base_profile, company_type, product_line, product_type, customer, markets, lifecycle_model, current_stage, status, pm_owner, start_date, target_launch, budget_cents, currency, demand_qty, project_id NULL, config_json, created_at, updated_at。
3. `sc_laptop_npi_stage`：id, program_id, stage_code, seq, name, status, planned_start, planned_end, actual_start, actual_end, gate_decision, gate_reviewer, gate_note, decided_at, created_at, updated_at；UNIQUE(program_id, stage_code)。
4. `sc_laptop_npi_check`：id, program_id, stage_code, workstream, check_code, name, description, is_required, status, owner_role, owner, evidence, due_date, verified_at, note, created_at, updated_at；UNIQUE(program_id, stage_code, check_code)。
5. `sc_laptop_npi_task`：id, program_id, stage_code, workstream, task_code, title, description, owner_role, owner, priority, status, due_date, evidence, note, created_at, updated_at。
6. `sc_laptop_npi_risk`：id, program_id, stage_code, workstream, kind, title, description, probability, impact, severity, status, owner, mitigation, due_date, linked_issue_id NULL, created_at, updated_at。
7. `sc_laptop_npi_decision`：id, program_id, stage_code, decision, rationale, reviewer, evidence, decided_at, created_at；追加不可改。
8. `sc_laptop_npi_event`：id, program_id, entity_type, entity_id, action, actor, message, created_at。

索引：program(profile,status,current_stage)、stage(program,seq)、check(program,stage,workstream,status)、task(program,status,due)、risk(program,severity,status)、event(program,created_at)。

## 4. 引擎契约 `LaptopNpiEngine`

构造：`__construct(array $input, ?string $now = null)`；input keys：programs/stages/checks/tasks/risks/decisions/events。构造时校验引用、枚举、重复 id，非法抛 `InvalidArgumentException`（中文）。

只读：
- `program(string $id): array`；`programs(): array`
- `stages(string $programId): array`；`stage(string $programId, string $code): array`
- `checks(string $programId, ?string $stage = null, ?string $workstream = null): array`
- `tasks(...)`、`risks(...)`、`decisions(...)`、`timeline($programId)`
- `gateReadiness(string $programId, string $stageCode): array`
  - `{stage,label,ready,score,required,verified,waived,blockers[],warnings[],by_workstream[],decision_hint}`
  - ready：前序阶段 approved（首阶段除外）+ 必需检查项 verified/waived + 无 severity=critical 且 open 的风险 + 工作流阈值（profile gate_strictness）。
  - score = 100 - 10*blockers - 5*warnings，夹取 0..100。
- `workstreamReadiness(string $programId, ?string $stage = null): array`（7 条工作流各自 checks/tasks/risks/score）
- `guidance(string $programId): array`：next_actions/blockers/risks/overdue_tasks/compliance_gaps/recommended_decision/owner_focus
- `kpis(?string $profile = null): array`：programs/gates_ready/gates_blocked/checks_total/verified/tasks_open/overdue/risks/compliance_gaps/by_workstream/by_stage/by_profile
- `snapshot(): array`

不可变更新（clone + 事件，返回 self）：
- `withStageSubmit(programId, stage, actor = '系统')`：in_progress → gate_review
- `withGateDecision(programId, stage, decision, reviewer, note = '', evidence = '')`：only gate_review；approved 需 readiness ready（否则抛异常）；go=approved，hold/kill/recycle 映射 rejected 且记录 decision
- `withCheckStatus(programId, checkId, status, owner = '', evidence = '', note = '')`：合法状态；verified 需 evidence；waived 需 note
- `withTaskStatus(programId, taskId, status, owner = '', note = '')`
- `withRiskStatus(programId, riskId, status, mitigation = '', owner = '')`
- 事件 entity_type=stage/check/task/risk/decision。

门禁规则细节：
- 决策值：`go|approved`, `hold|rejected`, `kill|rejected`, `recycle|rejected`；统一存 decision(go/hold/kill/recycle) 与 stage.status。
- approved 后推进 current_stage 到下一阶段（eol 后 status=closed）。
- 驳回保持当前阶段；可重新提交。

## 5. 仓储契约 `PdoLaptopNpiRepository`

- `createProgram(array $data): int`：事务；解析模板（profile/lifecycle）；种入 stages（12/6/5）、checks（模板）、tasks（模板）；写事件。
- `programs(?string $profile = null): array`、`findProgram(int $id): array`
- `stages(int $programId): array`、`checks(int $programId, ?string $stage=null): array`、`tasks`、`risks`、`decisions`、`events`
- `submitStage(int $programId,string $stage,string $actor): void`
- `decideStage(int $programId,string $stage,string $decision,string $reviewer,string $note,string $evidence): void`（仓储层只持久化；就绪校验由 Router 调引擎，参照 v2.1）
- `updateCheck(int $programId,int $checkId,string $status,string $owner,string $evidence,string $note): void`
- `updateTask(...)`、`createTask(...)`、`updateRisk(...)`、`createRisk(...)`
- `summary(): array`
- `templates(): array`（系统+自定义模板，从常量+表）
- 所有写操作追加 event；无删除方法。

## 6. 页面与路由

GET（权限 npi.view，layout variant=admin）：
- `/laptop-npi` → `laptop-npi.php` · 组合驾驶舱（KPI/画像筛选/门禁队列/阶段漏斗/工作流就绪/风险/指导）
- `/laptop-npi/programs` → `laptop-npi-programs.php` · 项目列表 + 新建表单
- `/laptop-npi/programs/{id}` → `laptop-npi-program-detail.php` · 工作台
- `/laptop-npi/templates` → `laptop-npi-templates.php` · 公司画像/生命周期/门禁/合规/模板复制
- `/laptop-npi/readiness` → `laptop-npi-readiness.php` · 七工作流横向就绪
- `/laptop-npi/knowledge` → `laptop-npi-knowledge.php` · 调研结论/流程/最佳实践
- `/laptop-npi/integration` → `laptop-npi-integration.php` · 与既有系统集成

POST（登录+CSRF+npi.manage）：
- `/laptop-npi/programs` 创建
- `/laptop-npi/stage/submit`、`/laptop-npi/stage/decide`
- `/laptop-npi/check`、`/laptop-npi/task`、`/laptop-npi/risk`
- `/laptop-npi/templates/copy`（npi.admin）

子导航组件 `laptop-npi-tabs.php`：驾驶舱/项目/就绪总览/模板/知识/集成，aria-current。

新增 RBAC：`npi.view`、`npi.manage`、`npi.admin`；角色 `npi`（view+manage）与演示账号 `npi@demo/demo123`；admin 全权。侧栏新增分组「NPI 平台」；顶栏新增「NPI 平台」入口。

## 7. 页面取数 `LaptopNpiPageData`

- `engine(): array{engine,demo,source,profiles,summary}`：DB 优先，缺表/无库降级演示；演示 10 个项目覆盖 10 画像（含 odm）、多阶段、多风险、多任务。
- `demoSnapshot()`：确定性数据（固定 now 或 date 锚定），含 project 1..9；checks/tasks/risks/decisions 与状态自洽。
- `profileComparison()`、`complianceMatrix()`（实现提供的方法；页面按需组装知识内容，无 `knowledgeContent()` 方法）。
- 所有页面复用 `RndIntegrationService` 只读计数（可选）。

## 8. 测试与验收

- `tests/laptop-npi-domain.php` ≥120 PASS：模板 9 画像/12 阶段/7 工作流/每阶段检查项；门禁规则/决策/驳回重提/推进/不可变/事件/就绪/KPI/指导/构造校验。
- `tests/laptop-npi-repository.php` ≥70 PASS：SQLite 建表、createProgram 种入数量、门禁/检查/任务/风险事务、事件、summary、回填/幂等。
- `tests/laptop-npi-pages.php` ≥35 PASS：7 页面渲染、子导航、KPI、表单 CSRF、权限、空态、演示横幅。
- `tests/laptop-npi-integration.php` ≥15 PASS：只读集成、既有页回归、数据契约。
- verify/release-check 登记；i18n UI 残留 0；docs 完成。

## 9. 全局适配机制

1. 画像/模板数据驱动（新增公司只加常量/模板，不改引擎）。
2. `gate_strictness`：1 宽松（可带条件 GO）、2 标准、3 严格（全部证据+签核+零严重风险）。
3. 生命周期模型可换；自定义模板存 `sc_laptop_npi_template.config_json`。
4. 合规矩阵按目标市场求并集；缺 blocking 认证阻断 MP/上市。
5. 多语言键/短语、多币种字段、时间戳 UTC+显示时区（本迭代存字符串，页面显示原值）。
6. 权限点独立于既有 R&D；未来可映射到公司组织/租户。
