# 研发产品卓越层 · 运营手册（迭代 24）

> 适用版本：platform v3.72.0（迁移 131/134/135 + 1000 轮目标迭代 1–13）。读者：研发负责人（rd）、NPI 负责人、PMO、DBA。
> 本手册说明“系统怎么用”，不替代 `RND-EXCELLENCE-OPTIMIZATION.md`（方案）与 `RND-EXCELLENCE-ARCHITECTURE-REVIEW.md`（审计）。

## 1. 入口与权限

- `/rnd/excellence`：产品卓越工作台（R&D 顶部标签 + 侧边栏 `研发 → 产品卓越`）。
- 查看：`rnd.view`（rd/npi/admin）；维护：`rnd.manage`（rd/admin）；NPI 门禁：`npi.manage`。
- 演示账号：`rd@demo` / `npi@demo` / `admin@demo`，密码 `demo123`；演示模式写保护。
- 审计事件、密级字段只在数据库模式持久化；缺表时页面降级，不 500。

## 2. 日常操作顺序

1. **组合专注**（Kill/Defer）：每季度对全部在研程序做一次组合评审，每个 Kill/Defer 必填 reason 与 revisit_condition；归档只 UPDATE，不删除。
2. **评估维护**：每个在研 R&D 程序在阶段门评审前更新评估（同一程序唯一评估，更新覆盖旧值）；阶段门批准前必须有评估。评估表当前不含 stage_code，阶段信息以 R&D 程序当前阶段为准。
3. **DRI 深度**：评估时填写 stage/checks/tasks/risks/decisions 五个唯一责任人；五项全空 → 警告，部分缺失 → 阻断（gateBlockers 生效）。
4. **评审日历**：创建 design/demo/gate/exec 评审（映射到仓储 product_review/gate_review/deep_dive）；会后把状态更新为 done/late，逾期未更新计入评审 KPI。
5. **演示/发布**：Demo 必须有证据类型+引用；Ship 必须承诺里程碑；Claim 必须逐条有证据且验证。
6. **审计**：写操作自动写 `sc_rnd_excellence_event`（含 SHA-256 哈希链），工作台“操作审计”区可查（时间/动作/程序/操作人/摘要）；healthcheck 校验链完整性，断裂为 FAIL。

## 3. 24 PI 的自动与人工部分

- **自动判定（19 条）**：PI-01～08、10～14、16～19、21、22，由评估字段/组合/评审数据自动给出 covered/gap。
- **人工评审（5 条）**：PI-09 异议记录、PI-15 风险透明、PI-20 价值双轨、PI-23 复盘学习、PI-24 战略下注。系统标 `manual`，**不伪造覆盖**。
- 人工评审要求：每季度“产品卓越委员会”会议纪要中逐条记录证据（决议编号、链接、责任人、下次复核日期），由 PMO 归档；`principleCoverage` 的 manual 状态在纪要归档后由人工确认，当前不做系统自动勾选。
- PI 覆盖 KPI：`covered/(covered+gap)` 为自动覆盖率；manual 单独计数，不与自动覆盖混算。

## 4. 门禁行为（重要）

- R&D 阶段门批准（`/rnd/programs/decide`，approved）：先校验阶段门就绪，再执行 `gateBlockers()`：
  - 未提交评估、评分 blockers、DRI 部分缺失、WIP 超上限、未承诺 Ship 里程碑、Ship 延期无理由、评审逾期 → **拒绝批准**。
  - 迁移 131 未应用/查询异常 → 记录 warning 并放行既有 R&D 门禁（部署前必须确认 131 已执行）。
- NPI 阶段门批准（`/laptop-npi/stage/decide`，approved）：NPI 程序 `project_id` 映射到 R&D 程序后，若该 R&D 程序存在持久化评估，执行同一 `gateBlockers()`；无映射/无评估放行。
- 映射规则：`sc_laptop_npi_program.project_id = sc_rnd_program.project_id`，取最新 R&D 程序（id 倒序）；同 project_id 多程序属于数据治理问题：创建时会拒绝重复映射、NPI 门禁会 fail-closed、健康检查输出 WARN，需 DBA 清理历史重复后再建唯一约束。
- 被拒时页面显示具体 blockers；修复评估/DRI/Ship/评审后重试，阶段状态不变。

## 5. 评级口径

- `score = 100 − 10×blockers − 5×warnings`；等级：excellent（score≥90 且 0 blocker 且 0 warning）、strong（≥75 且 ≤1 blocker）、watch（≥60）、risk（<60）。
- 未评估程序 score=40/risk，且 `unassessed=true`；不生成“默认评估”，避免“默认卓越”。
- 完整五透镜分数、DRI 覆盖度、PI 覆盖度以页面展示为准。

## 6. 部署与升级

1. 执行 `database/131_rnd_excellence.sql`（仅 CREATE TABLE IF NOT EXISTS，4 表：assessment/focus/review/event）。
2. 已执行过旧版 131（无 `dri_json`/event/hardware_json 列）：运行 `php platform/bin/rnd-excellence-upgrade-dri.php`（只 ADD COLUMN/CREATE TABLE，不删除、可重复）。
3. 职能矩阵/财务/概念（可选能力）：执行 `database/134_rnd_function_matrix.sql`（3 表，仅 CREATE）或运行 `php platform/bin/rnd-function-matrix-upgrade.php`（双驱动幂等）。
4. 笔电硬件门禁：执行 `database/135_rnd_excellence_hardware.sql`（仅 ADD COLUMN `hardware_json`）或运行升级 CLI（幂等）。
5. 验证：`php platform/bin/rnd-excellence-healthcheck.php [--json]`（131/134 表/关键列/索引、重复 project_id 与唯一索引 WARN、哈希链；缺失时 exit 1）、`php platform/bin/verify.php`、`php platform/bin/release-check.php`。
6. 预发只读校验（可选，离线、不连库）：
   - 统一入口：`php platform/bin/rnd-preflight.php hardware --json docs/fixtures/hardware-payload.example.json` 或 `... finance --json docs/fixtures/finance-history.example.json`（期望 exit 0）
   - 一次跑两项：`php platform/bin/rnd-preflight.php all --json docs/fixtures/hardware-payload.example.json docs/fixtures/finance-history.example.json`（合并 JSON，exit 0）
   - 单行汇总：加 `--human`（例：`preflight all: PASS | hardware 6/6 blockers=0 | finance healthy alerts=1 consistency=0`），适合 CI 日志。
   - 也可分别调用 `php platform/bin/rnd-hardware-validate.php ...` / `php platform/bin/rnd-finance-validate.php ...`
   - 退出码 1=有阻断/WARN，2=结构错误；只读、不写文件。
6. 可选（V14-R1）：DBA 按 `docs/DATABASE-DELETE-POLICY.md` 清理历史重复 `project_id` 后，执行 `database/132_rnd_program_project_unique.sql` 增加唯一索引；执行前 `SELECT project_id,COUNT(*) ... HAVING c>1` 必须返回 0 行。
7. 回滚：本模块无删除逻辑；如需回退应用版本，保留 131/134/135 数据即可，旧页面忽略新表/列。

## 7. 审计与应急
- 审计轨迹只追加；发现错误写入：不得删除事件行，通过新事件修正并在评审纪要说明。哈希链可发现事后篡改/断链（healthcheck `verifyEventChain`）；legacy 空哈希行会 WARN，需人工核对升级前记录。事件 payload 写入前按敏感键（password/token/secret/api_key/authorization/cookie/csrf/credential）替换 `[redacted]`，长文本截断，序列化超过 8000 字节转 `{truncated:true}`；页面只展示摘要。
- 密级（public/internal/confidential/secret）：页面级可见性已实现——public/internal 需 `rnd.view`，confidential 需 `rnd.manage`，secret 需权限 `rnd.excellence.secret`（当前仅 admin 通配符具备）；超出范围只显示「密级受限」徽标，不渲染详情/分数/责任人/claim。写入侧同样按 `rnd.excellence.secret` 校验（仅 admin）。仍非仓储级/行级隔离：具备写权限的账号直接构造 SQL/API 绕过不在本模块防护范围，secret 项目导出/分享前仍需 PMO 人工复核。
- 数据删除（含归档）一律按 `docs/DATABASE-DELETE-POLICY.md` 人工确认；本模块代码不含 DELETE/DROP/TRUNCATE。
- NPI 决策审计：阶段门成功记录 `npi_gate_decision`（decision/stage/三类阻断数/R&D 程序映射），被门禁拦截记录 `npi_gate_blocked`（reason 截断 500 字）；审计写入失败不改变决策结果。
- 周会用法见 `docs/RND-GOVERNANCE-WEEKLY-SOP.md`（一页式：四联卡 + 周报 + Next actions + NPI 决策审计 + 134/135 回滚复核）。
- 重复录入：`/rnd/disciplines` 对同程序+职能+标题的事项/特性给出只读重复提示；不自动删除或合并，由负责人通过后续状态变更治理。

## 8. 已知边界（与审计一致）

- 5 条 manual PI 依赖人工纪要；DRI 五维等权，未按业务画像加权；NPI 守卫只在 project_id 可映射时生效；审计事件为哈希链 tamper-evident，但无外部签名/时间戳服务，且并发写可能分叉（低并发假设）；MySQL 真库需 DBA 执行迁移并验证。
