# 全球笔记本 NPI 数据模型（LAPTOP-NPI Data Model）

> 契约来源：`docs/LAPTOP-NPI-ARCHITECTURE.md` §3/§5；模板单源：`app/Data/LaptopNpiTemplates.php`。
> 迁移：`database/130_laptop_npi.sql` · 仓储：`app/Repository/PdoLaptopNpiRepository.php` · SQLite 测试：`tests/laptop-npi-repository.php`。
> 原则：只增表/只更新；无外键、无级联、无任何删除语句；迁移只含建表与索引。

## 1. 表结构（8 张，`CREATE TABLE IF NOT EXISTS`，InnoDB / utf8mb4 / utf8mb4_0900_ai_ci）

| 表 | 关键字段 | 唯一键 / 索引 |
|---|---|---|
| `sc_laptop_npi_template` | id PK；code；name；base_profile；lifecycle_model；config_json；is_system；status；created_at/updated_at | UNIQUE(code)；KEY(base_profile,status,id) |
| `sc_laptop_npi_program` | id PK；program_no；name；template_code；base_profile；company_type；product_line；product_type；customer；markets(JSON)；lifecycle_model；current_stage；status；pm_owner；start_date；target_launch；budget_cents；currency；demand_qty；project_id NULL；config_json；created_at/updated_at | UNIQUE(program_no)；KEY(base_profile,status,current_stage)；KEY(project_id) |
| `sc_laptop_npi_stage` | id PK；program_id；stage_code；seq；name；status；planned_start/planned_end/actual_start/actual_end DATE NULL；gate_decision；gate_reviewer；gate_note；decided_at；created_at/updated_at | UNIQUE(program_id,stage_code)；KEY(program_id,seq) |
| `sc_laptop_npi_check` | id PK；program_id；stage_code；workstream；check_code；name；description；is_required；status；owner_role；owner；evidence；due_date；verified_at；note；created_at/updated_at | UNIQUE(program_id,stage_code,check_code)；KEY(program_id,stage_code,workstream,status) |
| `sc_laptop_npi_task` | id PK；program_id；stage_code；workstream；task_code；title；description；owner_role；owner；priority；status；due_date；evidence；note；created_at/updated_at | UNIQUE(program_id,stage_code,task_code)；KEY(program_id,status,due_date) |
| `sc_laptop_npi_risk` | id PK；program_id；stage_code；workstream；kind；title；description；probability(1-5)；impact(1-5)；severity；status；owner；mitigation；due_date；linked_issue_id NULL；created_at/updated_at | KEY(program_id,severity,status)；KEY(program_id,stage_code,status) |
| `sc_laptop_npi_decision` | id PK；program_id；stage_code；decision；rationale；reviewer；evidence；decided_at；created_at（追加不可改） | KEY(program_id,stage_code,id)；KEY(program_id,decided_at) |
| `sc_laptop_npi_event` | id PK；program_id；entity_type；entity_id；action；actor；message；created_at | KEY(program_id,created_at,id) |

枚举：阶段状态 `not_started/in_progress/gate_review/approved/rejected`；门禁决策 `go/hold/kill/recycle`（`approved→go`、`rejected→hold`）；检查项 `not_started/in_progress/verified/waived`；任务 `todo/doing/blocked/done/cancelled`；任务优先级 `low/normal/high/critical`；风险 `kind=risk/issue/change`、`status=open/mitigating/closed`、`severity=low/medium/high/critical`。

## 2. 创建项目与模板种入

`createProgram()` 单事务写入：项目 1 条 → 阶段 N 条（首阶段 `in_progress`，其余 `not_started`；有 `start_date` 时按 `STAGES[].duration_days` 顺推 planned_start/planned_end）→ 检查项（`checksFor(profile,stage)`，`not_started`，due_date=阶段 planned_end）→ 任务（`tasksFor(profile,stage)`，`todo`，due_date=start_date+offset_days）→ created 事件。laptop 画像默认生命周期 `global_npi`。

| 画像 | 生命周期 | 阶段 | 检查项 | required | 任务 |
|---|---|---:|---:|---:|---:|
| generic-global / lenovo / asus / dell / hp | global_npi | 12 | 67 | 62 | 29 |
| apple | vertical_integration | 6 | 35 | 33 | 13 |
| intel / amd | platform_vendor | 5 | 29 | 27 | 11 |
| ibm | ipd | 6 | 38 | 36 | 15 |
| odm | apqp_odm | 5 | 31 | 31 | 12 |

单号 `LNP-Ymd-XXXXX`（5 位大写十六进制）；`project_id` 可空（关联 `sc_project`）；`markets` 存 JSON 数组（CN/US/EU/JP/KR/IN/BR/AU/GLOBAL 校验并去重）；`config_json` 固化画像严格度/工作流权重/生命周期标签。

## 3. 门禁与工作流状态持久化

- `submitStage`：仅项目当前阶段；`in_progress/not_started/rejected → gate_review`，写 actual_start、stage 事件。
- `decideStage`：要求阶段 `gate_review`；追加 `sc_laptop_npi_decision`（decision=go/hold/kill/recycle、rationale、reviewer、evidence、decided_at）；阶段 `approved`（go）或 `rejected`（其余），写 gate_decision/gate_reviewer/gate_note/decided_at；go 时推进 `current_stage` 到下一个未 approved 阶段并置 `in_progress`，末阶段为 `eol` 时项目 `status=closed`；决策事件 `entity_type=decision`。门禁就绪度由 `LaptopNpiEngine` 在 Router 先行校验，仓储只做持久化硬校验。
- `updateCheck`：`verified` 必须有 evidence（沿用旧值视为有效），`waived` 必须有 note；verified 写 `verified_at`，回退非终态清空。`updateTask` 按 todo→doing→blocked→done/cancelled 持久化。`createTask` 生成 `MAN-Ymd-XXXXX` 编号，校验阶段属于该生命周期、工作流/角色/优先级/日期合法。
- `createRisk`：probability×impact（1-5）推导 severity（乘积 ≥16 critical、≥9 high、≥4 medium，否则 low；可显式传 severity 覆盖）；`updateRisk` 持久化 status/mitigation/owner。所有写操作追加 `sc_laptop_npi_event`（entity_type=program/stage/check/task/risk/decision/template）。

## 4. 模板中心与汇总

- `templates()`：系统模板 = 10 个画像（由常量生成，含阶段/检查数/config），自定义模板来自 `sc_laptop_npi_template`（`is_system=0`）。`copyTemplate(baseProfile,name)` 生成 `tpl-custom-Ymd-XXXXX` 并写 template 事件（program_id=0）。
- `summary(?profile)`：programs/active/paused/closed、by_profile（10 画像）、by_stage（27 阶段码）、checks_total/verified/waived/open、tasks_total/open/overdue/blocked、risks_open/risks_critical、decisions_total、eol。逾期任务 = `due_date < 今天` 且未 done/cancelled。

## 5. MySQL ↔ SQLite 兼容与迁移应用

- 全预处理、无 MySQL 专有语法；日期/JSON 以字符串写入，BIGINT→INTEGER、TINYINT→INTEGER、DATETIME(3)→TEXT 在 SQLite 内联 schema 中镜像；`LIMIT ?` 以整数绑定。
- 迁移 130 只交付 SQL，**不连接 MySQL、不执行 DDL**；评审通过后由 DBA 按 `database/README.md` 流程执行（幂等、仅新增 8 张表）；未迁移库上 `createProgram` 会失败并整体回滚，不会产生脏数据。
