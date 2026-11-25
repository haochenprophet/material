# 项目 / 任务系统（ProjectTaskBoard）

> 领域层新增（v1.32.0）。纯数组、无 Composer、无数据库、无外部服务。测试 **51 PASS**。

## 1. 定位与文件

| 项 | 路径 |
|---|---|
| 领域类 | `material/platform/app/Data/ProjectTaskBoard.php` |
| 测试 | `material/platform/tests/project-task-board.php` |
| 文档 | `material/platform/docs/PROJECT-TASK-SYSTEM.md` |

`ProjectTaskBoard` 是应用层可复用的项目/任务判断器：

- 输入、输出都是纯数组，不依赖 PDO，不读写 `sc_project` / `sc_project_event`；
- 实例不可变：`transition()` / `block()` / `unblock()` 返回新实例，原快照不变；
- 只负责“判断与投影”，不负责持久化、通知、审批和页面渲染。

运行测试：

```bash
php material/platform/tests/project-task-board.php
```

## 2. 对象模型

构造输入（四项均可选）：

```php
$board = new ProjectTaskBoard([
    'project'    => ['id' => 'P-1', 'name' => '智能网关 NPI', 'type' => 'npi'],
    'tasks'      => [/* 任务数组 */],
    'milestones' => [/* 里程碑数组 */],
    'gates'      => [/* 阶段门数组 */],
], 24); // 第二参数为 SLA 风险窗口（小时，默认 24，范围 1-720）
```

### 2.1 Project

| 字段 | 说明 |
|---|---|
| `id` | 项目 id，默认 `P-1` |
| `code` / `name` | 项目编码 / 名称 |
| `type` | `npi` / `ipd` / `trade` / `internal`，默认 `npi` |
| `owner` | 项目负责人 |
| `current_stage` | NPI/IPD 五阶段之一，默认 `concept`；兼容别名 `stage` |
| `start_date` / `target_date` | 项目起止时间（可空） |

时间统一规范化成 `Y-m-d H:i:s`，只用于展示/比较，不写库。

### 2.2 Task（任务）

| 字段 | 说明 |
|---|---|
| `id` | 必填，非空且全看板唯一（字符串或整数） |
| `title` | 任务标题，默认等于 id |
| `status` | `todo` / `doing` / `blocked` / `done`，默认 `todo` |
| `owner` | 负责人 |
| `priority` | `p0`~`p3`，也接受 `0`~`3`，默认 `p2`；`p0` 最高 |
| `depends_on` | 依赖任务 id 列表；引用必须存在 |
| `parent_id` | WBS 父任务 id，可空；引用必须存在 |
| `due_at` | SLA 截止时间，可空 |
| `stage` | 任务所属 NPI/IPD 阶段，可空；非空时必须为五阶段之一 |
| `blocked_reason` | 显式阻塞原因 |
| `created_at` / `started_at` / `closed_at` | 展示型时间；`transition()` 会自动补 `started_at`/`closed_at` |

任务拆解只表达“结构归属”（WBS 父子），父任务状态 **不会** 由子任务自动汇总，避免与业务审批口径混淆。

### 2.3 Milestone（里程碑）

| 字段 | 说明 |
|---|---|
| `id` / `name` | 唯一 id / 名称 |
| `stage` | 可选，五阶段之一 |
| `due_at` | 截止时间，用于判断里程碑逾期 |
| `required_tasks` | 验收任务 id 列表 |

`complete` 是派生值：`required_tasks` 非空，且全部任务存在、状态为 `done`、依赖闭包全部完成；不配置任务视为未达成。

### 2.4 Gate（NPI/IPD 阶段门）

| 字段 | 说明 |
|---|---|
| `id` / `name` | 唯一 id / 名称 |
| `stage` | **必填**，五阶段之一 |
| `required_tasks` | 门禁必需任务 id 列表 |
| `required_milestones` | 门禁必需里程碑 id 列表 |

与依赖不同，gate / milestone 的任务引用允许“缺失”：这是配置漂移，不阻断构造，而是在 readiness 结果里报 `missing_tasks` 并阻止 gate 放行。

### 2.5 构造校验

- 任务/里程碑/gate id 非空且唯一；
- `status`、`priority`、`stage`、项目类型必须在枚举内；
- 任务依赖引用必须存在，禁止自依赖，**禁止循环依赖**（DFS 检测，抛 `InvalidArgumentException`）；
- `parent_id` 引用必须存在，禁止父子循环；
- gate 必须配置阶段；
- 时间字段必须可解析。

## 3. 状态机

```
todo   → doing | blocked
doing  → done  | blocked | todo
blocked→ todo  | doing
done   → （终态）
```

| 规则 | 行为 |
|---|---|
| 进入 `doing` / `done` | 直接依赖必须全部 `done`，否则 `DomainException` |
| 显式阻塞 | `block($id, $reason)`：`todo`/`doing` → `blocked`，写入原因 |
| 依赖阻塞 | `isBlocked()`：状态为 `blocked`，**或** 存在未完成依赖；`done` 永不视为阻塞 |
| 解锁 | `unblock($id)`：仅 `blocked` 且依赖全部完成时 → `todo`，清空原因；否则拒绝 |
| 流转 | `transition($id, $to, $at = null)` 返回新看板；非法流转/终态回退抛 `DomainException` |
| 查询 | `ProjectTaskBoard::nextStatuses($from)`、`::canTransition($from, $to)` |

示例：

```php
$board2 = $board->transition('T2', 'done', '2026-11-25 10:00:00');
$board3 = $board->block('T6', '等待供应商报价');
$board4 = $board3->unblock('T6');
```

## 4. NPI / IPD Stage-Gate 规则

内部五阶段：

| 编码 | 标签 |
|---|---|
| `concept` | 概念 |
| `plan` | 计划 |
| `development` | 开发 |
| `validation` | 验证 |
| `launch` | 量产 |

`gateReadiness($gateId, $now)` 的 `ready` / `passed` 为 `true`，当且仅当：

1. gate 至少配置了一个 `required_tasks` 或 `required_milestones`（空配置 = 未就绪）；
2. 所有 `required_tasks` 都存在；
3. 所有必需任务当前状态均为 `done`；
4. 每个必需任务的 **依赖闭包** 全部 `done`（防止“任务已勾完成、依赖还没做”的脏数据）；
5. 所有 `required_milestones` 都存在且 `complete`。

任一条件不满足，`ready=false`，并输出：

| 输出 | 含义 |
|---|---|
| `missing_tasks` | gate 要求但在看板中不存在的任务 |
| `incomplete_tasks` | 存在但未完成的任务 |
| `unmet_dependencies` | `task id => 未完成的依赖闭包 id` |
| `unmet_milestones` | 缺失或未达成的里程碑及其原因 |
| `reasons` | 可直接展示的中文原因列表 |

`stageGates($now)` 按阶段顺序输出全部门禁；`nextGate($now)` 返回第一个未就绪 gate（全部就绪返回 `null`）。`health()` 也会给出 `next_gate`。

> 边界：本类只做“就绪度判断”，不做 Stage-Gate 评审会签、审批流、门禁冻结。`docs/DEV-BATCH-6-NPI.md` 中的审批边界仍然成立。

## 5. SLA / 逾期

- 以任务的 `due_at` 作为 SLA 截止时间；
- `isOverdue($id, $now)`：未完成且 `now > due_at`；已完成任务永不逾期；
- `slaState()`：`done` / `no_sla` / `overdue` / `at_risk`（未逾期但剩余 ≤ `slaRiskHours`，默认 24h）/ `on_track`；
- `overdueTasks()`：输出 `overdue_hours`，按逾期时长倒序；
- `slaSummary()`：按状态计数，并给出 `overdue_ids` / `at_risk_ids`。

`now` 可显式传入（测试/回放），不传则取当前时间。

## 6. 健康度、阻塞链、下一步

### 健康度

```text
progress = done / total × 100（空项目为 0）
score    = clamp(progress - 逾期数×10 - 有效阻塞数×5, 0, 100)
status   = score >= 80 ? green : (score >= 50 ? amber : red)
```

`blocked` 是显式 `blocked` 状态计数；`blocked_effective` 是“显式阻塞 + 依赖未完成”的有效阻塞数。健康度还输出阶段门快照、`next_gate` 和中文原因。

### 阻塞链

`blockingChain($id)` 返回从最底层未完成依赖到目标任务的路径，例如：

```text
T4 依赖 T3，T3 依赖 T2，T2 依赖的 T1 已完成
=> blockingChain('T4') = [['T2', 'T3', 'T4']]
```

已就绪或无依赖任务返回空链；显式阻塞（即使无依赖）通过 `blockingChains()` 输出 `explicit=true` 与 `blocked_reason`。

### 下一步可执行任务

`nextExecutableTasks()` 只取 `status=todo` 且直接依赖全部 `done` 的任务，按：

1. 优先级 `p0` → `p3`；
2. `due_at` 升序（无截止排最后）；
3. 载入顺序

排序输出，并附带 `overdue`、`sla_state`、`priority_weight`，可直接用于首页“今日待办”。

### 聚合输出

`snapshot($now)` 一次返回：

```text
project / health / gates / milestones / blocking_chains
next_executable_tasks / overdue_tasks / sla
```

## 7. 与现有 project / sc_project_event 的映射边界

现有项目域载体见 `database/016_supply_chain_core.sql` 与 `docs/DEV-BATCH-5-PROJECTS.md`。

| ProjectTaskBoard | 现有载体 | 映射说明 |
|---|---|---|
| `project.id` / `code` / `name` / `owner` / `type` | `sc_project.id` / `code` / `name` / `owner` / `project_type` | 直接映射 |
| `project.current_stage` | `sc_project.stage` | 见下方阶段值边界 |
| `project.start_date` / `target_date` | `sc_project.start_date` / `target_date` | 直接映射 |
| `task` | 无对应任务表 | `sc_project_event` 是时间线/审计事件，**不是任务** |
| `task.status` | 无等价语义 | `sc_project_event.status`（`pending/done/blocked`）是事件状态，不能当任务状态 |
| `gate.stage` | `sc_project.stage` + `/projects` 阶段条 | gate 是判断规则，不落表 |
| `milestone` | 无对应表 | 不能把 `sc_project_event` 事件行直接当里程碑 |
| 依赖 / 阻塞 / WBS / SLA / 优先级 | 无法由 `sc_project_event` 表达 | 事件表没有依赖、截止时间、负责人优先级等字段 |

边界细则：

1. **只读边界**：本类不执行任何 SELECT/INSERT/UPDATE/DELETE，不引入 PDO，不写 `sc_project` / `sc_project_event`，也不触发外键级联。落库必须由未来 Repository/Service 在独立批次完成。
2. **阶段值边界**：本类严格校验五阶段；现有 `sc_project.stage` 是 `VARCHAR(64)`，历史/演示数据可能是其他值。接入时必须由适配层先映射或过滤，不能把未映射值直接传入。
3. **页面阶段映射**：`/projects` 当前展示 4 步（概念 / 计划 / 开发 / 量产）。建议映射：`concept`→概念，`plan`→计划，`development` + `validation`→开发（打样/验证），`launch`→量产；不得为了页面四步而放宽领域五阶段。
4. **事件边界**：`sc_project_event` 是追加式时间线与审计，不是任务状态机。不要把“事件 done”推导成“任务 done”；反过来，本类也不自动写时间线。未来接入时可由上层在流转后追加审计事件（如 `task_transitioned`，把 `from/to/actor` 放 `payload`），但这属于持久化层，不是本类职责。
5. **状态语义边界**：事件 `status=blocked` 表示一个时间线事件被阻塞，任务 `blocked` 表示可解锁的工作项阻塞；两者名称重叠但语义不同，禁止混用。
6. **审批边界**：本类不做评审会签、审批人/角色、门禁冻结；`gateReadiness` 可作为审批前的前置校验，但不能替代审批记录。
7. **变更边界**：本次只新增 3 个文件，不改 Router / verify / release / backlog，不改迁移，不执行数据库删除；未来新增任务/里程碑表须另走迁移与删除确认流程（见 `docs/DATABASE-DELETE-POLICY.md`）。

## 8. 测试覆盖（51 PASS）

```bash
$ php material/platform/tests/project-task-board.php
...
结果：PASS 51 / FAIL 0
```

覆盖分组：

- 对象与拆解：项目快照、任务载入、任务查询、WBS 父子/树结构；
- 依赖与阻塞：依赖阻塞判定、阻塞原因、阻塞链、阻塞任务不可开始、下一步可执行、优先级排序；
- 解锁：依赖完成即解锁、显式阻塞/解锁、依赖未完成不可解锁、解锁不污染原快照；
- 状态机：合法流转、完成时间写入、终态不可回退、非法状态值；
- 校验：循环依赖拒绝、自依赖拒绝、缺失依赖拒绝、父子循环拒绝、id 重复、非法优先级；
- SLA：逾期判定、逾期任务列表与时长、SLA 状态、SLA 汇总；
- 门禁：gate 通过/未通过、未完成依赖阻止 gate、已完成任务仍受依赖闭包约束、缺失任务阻止 gate、未配置 gate 拒绝、阶段排序与 nextGate、任务完成后 gate 放行；
- 健康度：计数、阻塞/逾期、红灯、原因、绿灯、空项目；
- 汇总：阻塞链输出、快照结构/内容、状态机查询。

## 9. 未做 / 后续

- 不持久化、不接数据库、不接外部服务，也不做权限校验和通知；
- 无工时估算、关键路径、日历/节假日；SLA 只按固定 `due_at` 与简单风险窗口判断；
- 无重复任务、批量导入、自定义优先级；
- WBS 仅结构归属，不做父任务状态/进度汇总；
- 审批流、会签、门禁冻结、审计事件落库留待后续增量。
