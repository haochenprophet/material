# ODM Final Design Item 数据模型（RND Data Model · ODM）

> 契约来源：`docs/RND-NOTEBOOK-ODM.md` §3/§4；模板来源：`RndIndustryTemplates::FINAL_ITEMS`。
> 迁移：`database/129_rnd_final_item.sql` · 仓储：`PdoRndProgramRepository` · SQLite 测试：`tests/rnd-program-repository.php`。
> 原则：只增表/只更新；无外键、无级联、无任何删除语句；迁移只含建表与索引。

## 1. 表结构 `sc_rnd_final_item`（1 张，`CREATE TABLE IF NOT EXISTS`，InnoDB/utf8mb4）

| 字段 | 类型 | 约束/说明 |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK AI |
| `program_id` | BIGINT UNSIGNED | 所属 `sc_rnd_program` |
| `stage` | VARCHAR(16) | `dvt` / `pvt` / `mp`（DVT/PVT/MP 阶段退出清单） |
| `item_no` | INT | 源表 NO.，程序内唯一 |
| `name` | VARCHAR(160) | ME design / Factory Test 等 |
| `item_type` | VARCHAR(16) | design/policy/firmware/driver/os/app/bom/ft/cert |
| `owner_discipline` | VARCHAR(16) | 16 研发职能代码（me/power/ee/layout/ec/bios/driver/os/ft/ca 等） |
| `artifact` | VARCHAR(300) | information 列：图档/文件/版本/BOM 清单 |
| `goal` | VARCHAR(500) | Remark 验收目标 |
| `is_block_gate` | TINYINT(1) | 是否门禁阻断项，默认 1；模板当前全部为 1 |
| `status` | VARCHAR(16) | not_started / in_progress / ready / verified / waived |
| `owner` | VARCHAR(80) | 具体负责人（区别于职能） |
| `evidence_ref` | VARCHAR(300) | 证据：文件 key/版本/BOM 号/测试报告/证书 |
| `evidence_type` | VARCHAR(32) | file/version/bom/report/cert，按条目类型推导 |
| `due_date` | DATE NULL | 计划完成日 |
| `verified_at` | DATETIME(3) NULL | verified 时间；回退非终态时清空 |
| `note` | VARCHAR(500) | 备注/豁免说明（waived 必填） |
| `created_at` / `updated_at` | DATETIME(3) | 仓储写入 |

索引：`UNIQUE(program_id,stage,item_no)`、`KEY(stage,status)`、`KEY(owner_discipline,status)`。
事件：所有更新写 `sc_rnd_program_event`，`entity_type='final_item'`，`entity_id=item id`，`action=目标状态`，`message` 中文。

## 2. 种入与生命周期

- `createProgram()` 在同一事务内按 `RndIndustryTemplates::finalItemsFor($industry)` 种入 Final Item：
  laptop 18 条（DVT 4 / PVT 8 / MP 6）、phone 18（5/6/7）、automotive 18（5/7/6）、appliance 15（4/5/6）；
  初始 `status=not_started`、`owner=''`、无证据、`is_block_gate` 取模板值。事务失败整体回滚（程序/阶段/职能/交付物/评审/Final Item 均不留残留）。
- 状态机（`RndProgramEngine::withFinalItemStatus` 负责跃迁合法性）：`not_started → in_progress → ready → verified`；任意未终态可 `waived`；`verified`/`waived` 为终态。
- 仓储硬校验（`updateFinalItem`）：状态必须合法；`verified` 必须有 `evidence_ref`；`waived` 必须有 `note`；目标不存在抛 RuntimeException；参数非法抛 InvalidArgumentException（中文）。空参数视为保留旧值，不会误清空已有证据/备注。
- `verified_at`：置为 verified 时写入当前时间；同一记录回退为非终态时清空，避免“已验证时间”脏数据。
- 生命周期不提供删除/归档；条目只做状态推进与证据登记，删除需遵循 `docs/DATABASE-DELETE-POLICY.md` 人工确认流程（本模块不实现）。

## 3. 与 BOM / FT / CA 的映射

| Final Item 类型 | 平台对应 | evidence_ref 约定 |
|---|---|---|
| `bom`（ME/Hardware/Software/Package BOM） | `sc_bom` / `sc_bom_line`（经程序 `project_id` 关联 `sc_project`） | BOM 版本号/编号，页面深链 `/bom` |
| `ft`（Factory Test） | FT 职能交付物 / 产线工具 | 测项清单版本/工具版本，深链 `/tasks`、`/issues` |
| `cert`（Certification） | CA 认证交付物 | 证书编号/报告号，深链 `/rnd/programs/{id}` |
| `firmware` / `driver` / `os` / `app` | `sc_file` 文件与版本、发布域 | 版本号或文件 key |
| `design` / `policy` | 图档/Checklist 文件 | 文件 key/版本 |
| 门禁阻断 | 未关闭 blocker issue 仍由 `signals.open_blockers` 阻断阶段门 | 不写入既有问题表 |

- 门禁：DVT/PVT/MP 阶段门的 `is_block_gate=1` 且非 `verified/waived` 的条目逐项阻断；`waived` 计入 warning（规则由引擎 `finalItemReadiness`/`gateReadiness` 实现）。
- 页面：程序详情「ODM Final Design Item」分区、`/rnd/final-items` 全局看板、驾驶舱 Final Item KPI；更新入口 POST `/rnd/programs/final-item`（program_id/item_id/status/owner/evidence/note）。

## 4. MySQL ↔ SQLite 兼容与迁移应用

- 仓储全预处理、无 MySQL 专有语法；SQLite 测试内联 129 schema（`UNIQUE(program_id,stage,item_no)` 一致），BIGINT→INTEGER、DATETIME(3)→TEXT、TINYINT→INTEGER。
- `finalItems()` 按 `id ASC`（即种入顺序 = DVT→PVT→MP）返回；可按 `stage` 过滤（`evt` 等非 ODM 阶段返回空数组，未知阶段抛 InvalidArgumentException）。
- `finalItemSummary()` 返回 `total/verified/open/waived/blocking/overdue/by_stage/by_discipline/completion`，与 `RndProgramEngine::finalItemSummary` 完全对齐（by_stage 含 blocking，by_discipline 覆盖 16 职能）；`open=total-verified-waived`，`completion=round(verified/total*100)`，`overdue` 按 `due_date 23:59:59 < now` 且未终态统计。
- 迁移 129 只交付 SQL，不连接 MySQL、不执行 DDL；评审通过后由迁移账号按 `database/README.md` 流程执行（`CREATE TABLE IF NOT EXISTS`，幂等，仅新增 1 张表）。
- 存量程序回填：迁移后运行 `php platform/bin/backfill-rnd-final-items.php`（幂等、仅 INSERT、事务；已有清单的程序跳过）。未回填的存量程序门禁不叠加 Final Item 阻断，且看板缺清单。
- 部署顺序：先应用 127/128/129，再部署本版本代码（`createProgram` 在 129 缺表时会事务回滚并报错）。
