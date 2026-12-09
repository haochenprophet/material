# Jobs 研发卓越 · 数据模型（RND Excellence Data Model）

> 契约来源：`docs/RND-EXCELLENCE-OPTIMIZATION.md`（M1~M6 / 迭代2）、`docs/JOBS-PRINCIPLES-RND.md`（PI-01~24）。
> 迁移：`database/131_rnd_excellence.sql` · 仓储：`app/Repository/PdoRndExcellenceRepository.php` · 测试：`tests/rnd-excellence-repository.php`。
> 原则：只增表/只更新；无外键、无级联、无任何删除语句；专注动作只归档（`status=archived`），不删除。

## 1. 表结构（4 张，`CREATE TABLE IF NOT EXISTS`，InnoDB / utf8mb4 / utf8mb4_0900_ai_ci）

| 表 | 字段 | 唯一键 / 索引 |
|---|---|---|
| `sc_rnd_excellence_assessment` | id PK；program_id；vision_json；team_json；craft_json；demo_json；ship_json；review_json；secrecy；redlines_json；claims_json；dri_json；updated_by；created_at/updated_at | UNIQUE(program_id)；KEY(updated_at,id) |
| `sc_rnd_excellence_focus` | id PK；program_id NULL；action(kill/defer)；title；reason；revisit_condition；status(active/archived)；created_by；created_at/updated_at | KEY(action,status,id)；KEY(program_id,status) |
| `sc_rnd_excellence_review` | id PK；program_id；stage_code；review_type(product_review/gate_review/deep_dive)；status(planned/done/late)；scheduled_at；attendees_json；note；created_at/updated_at | KEY(program_id,scheduled_at,id)；KEY(status,scheduled_at) |
| `sc_rnd_excellence_event` | id PK；program_id；entity_type；entity_id；action；actor；payload_json；prev_hash；row_hash；created_at（追加不可改） | KEY(program_id,created_at,id)；KEY(action,created_at) |

JSON 字段统一 TEXT 存储（PHP `json_encode(JSON_UNESCAPED_UNICODE)`），读取时解码为数组；兼容 MySQL 8 与 SQLite。

## 2. 评估（每程序唯一，upsert）

- `saveAssessment(programId, data, actor)`：先 `SELECT` 再 `UPDATE`/`INSERT`，**不删除**；重复保存幂等，`updated_by` 记录最后编辑人。
- 评估结构与 `RndExcellenceEngine` 输入严格一致：
  - `vision{user,pain,north_star,not_doing,mission,success_metric,dri}`（缺省空串，门禁由引擎判定阻断）；
  - `team{size,a_players,key_roles[],committee_risk}`；
  - `craft{simplicity,design,integration,quality,experience}` 每维 0-5（越界/非数字拒绝）；
  - `demo{evidence_type,evidence_ref,reviewed_at,executives[]}`（证据类型枚举：prototype/sample/video/data/live_demo/pilot）；
  - `ship{milestone_committed,milestone_actual,delay_reason,tradeoffs[]}`；
  - `review{cadence,last_review,next_review,attendees[]}`（节奏枚举：weekly/biweekly/monthly/quarterly/ad_hoc）；
  - `secrecy`（public/internal/confidential/secret，默认 internal）；`redlines[]`；
  - `claims[]`：每项 `{id?, claim, evidence, verified}`，`claim` 必填，缺省 id 生成 `ACL-<programId>-<n>`；
  - `dri_scopes{stage, checks, tasks, risks, decisions}`（迭代5 DRI 深度）：程序级 DRI 之外逐层下沉的唯一责任人，缺省五键全空串；每字段 ≤120 字（超长拒绝），未知键忽略，读取时始终补齐五键。
- `assessments()` 返回解码后的数组（vision/team/craft/demo/ship/review/redlines/claims/dri_scopes 均为数组）；`assessment(id)` 不存在返回 null。
- 日期字段接受 `Y-m-d` 或 `Y-m-d H:i:s`，非法日期拒绝；`scheduled_at` 统一归一为 `Y-m-d H:i:s`。

## 3. 组合专注与评审

- `focusItems(?status)`：按状态筛选（active/archived，非法状态拒绝），按 id 倒序；`addFocusItem` 要求 action(kill/defer)/title/reason 非空，`program_id` 可空、`revisit_condition` 可空，创建即 `active`；`archiveFocusItem(id)` 只 `UPDATE status=archived`（重复归档幂等），行仍可查询 → 无删除。
- `reviews(?programId)`：按 `scheduled_at` 倒序；`addReview` 要求 program_id 与 scheduled_at，`attendees` 支持数组/逗号串并写 attendees_json；`updateReviewStatus(id, status)` 支持 planned/done/late，非法状态拒绝。
- `summary()`：`assessments / focus / focus_active / focus_archived / focus_kill / focus_defer / reviews / reviews_planned / reviews_done / reviews_late`。

## 4. 审计事件（迭代7）

- 五类写操作与主操作**同一事务**写 `sc_rnd_excellence_event`（追加不可改、无删除）：`saveAssessment→assessment_saved`、`addFocusItem→focus_added`、`archiveFocusItem→focus_archived`、`addReview→review_created`、`updateReviewStatus→review_status_updated`。
- `payload_json` 只存摘要（program_id/action/status/标题/数量/前后状态等），**不含密钥**；`events(?programId, limit=50)` 按 `id` 倒序读取并解码 `payload`，按 program 过滤。
- 向后兼容：旧库未建 event 表时，事件写入异常被静默降级（主操作照常提交），`events()` 返回空数组；不会 500。
- 防篡改（迭代20）：每次写入计算 `row_hash=sha256(prev_hash|program_id|entity_type|entity_id|action|actor|payload_json|created_at)`，`prev_hash` 取上一条 `row_hash`（首条 64 个 0）；`verifyEventChain()` 全量重算，断链返回 broken_id。legacy 空哈希旧行跳过并重置链，`legacy_skipped` 用于告警；当前无外部签名/行锁，低并发假设下为 tamper-evident。
- upsert 并发：首写 `INSERT` 命中 `UNIQUE(program_id)` 时视为并发竞争，重试一次 `UPDATE` 后继续写事件。

## 5. 集成与迁移应用

- Router：`POST /rnd/excellence/assessment` → `saveAssessment`；`POST /rnd/excellence/focus` → `addFocusItem`（登录+CSRF+`rnd.manage`）。
- 页面：`RndExcellencePageData` DB 模式读取 `assessments()/focusItems('active')/reviews()` 合并进引擎快照；表缺失或异常时降级默认评估，不 500。
- 迁移 131 只交付 SQL，**不连接 MySQL、不执行 DDL**；评审通过后由 DBA 按 `database/README.md` 流程执行（幂等、仅新增 4 张表）。未迁移库上卓越写入会失败并回滚，不影响既有 R&D/NPI 页面。
- DRI 深度列 `dri_json` 于迭代5 追加进 131 的 `CREATE TABLE IF NOT EXISTS`；若目标库已执行旧版 131，该列不会自动补建。部署时运行 `php platform/bin/rnd-excellence-upgrade-dri.php`：脚本先检查列是否存在，缺失时执行一次列补齐（`ADD COLUMN dri_json`，可空；不删除/不改数据、可重复运行）；**同一脚本迭代7 起同时幂等创建 `sc_rnd_excellence_event` 事件表**（旧库升级无需重复执行 131）。仅在确认目标库后再执行。
