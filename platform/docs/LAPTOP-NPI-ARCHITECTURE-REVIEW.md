# 全球笔记本电脑 NPI 平台 v3.0 架构复核报告

> 审计人：arch-auditor（task-25，只读）· 快照 2026-12-07 21:37 CST（业务代码最后 mtime 21:34:18；QA NPI 测试 21:28-21:29；
> i18n 21:33 收口 UI 0；manifest 21:36 冻结并 verify PASS）。基线 platform v3.48.0（VERSION/CHANGELOG）。方法：通读 6 份 LAPTOP-NPI 文档 + 模板/引擎/
> PageData/仓储/130 迁移/7 页面/Router/RBAC/菜单 + php -l + 全部 NPI/RND 测试 + i18n-residual + verify + storage/laptop-npi-audit-{static,runtime}.php
> 只读取证。未改业务代码；未连接数据库；未执行 DDL/DML/删除。

## 0. 结论：**GO-WITH-RISKS**

NPI 平台骨架完整可运行、测试全绿：15 个受审 PHP lint 0 失败；NPI domain 144 / repo 92 / pages 72 / integration 38 PASS；RND 回归
全 PASS；10 画像/5 生命周期/27 阶段定义/7 工作流/67 检查项/29 任务模板与 DATA-MODEL 计数一致；130 迁移 8 表纯加法且与 SQLite
测试 schema 8/8 列一致。**未发现 P0**：7 条 GET 全 npi.view、7 条 POST 统一 登录+CSRF+npi.manage、模板复制内层 npi.admin 无越权，
SQL 全预处理、XSS 转义面未见缺口、演示写保护有效、迁移无删除/外键。审计末发布门禁已通过：i18n UI 0、manifest 20 项 SHA
0 失配、`php bin/verify.php` PASS 1249/FAIL 0/WARN 0，release-check/run-domain 已登记 NPI 四测试（本报告未替 Lead 跑 release-check）。
但存在 4 个 P1：①门禁治理（签核/合规阻断/严格度阈值与条件 GO；驳回原因已由引擎在审计末修复）；②模板复制/自定义模板未生效、
生命周期选择被忽略；③集成 signals/sc_file 未接线；④需求验收的七工作流×阶段覆盖缺口 32 格、画像数文档 9 vs 实现 10。修复/豁免后再放行。

## 1. 需求覆盖（FR/NFR ↔ 实现）

- 规模实现：**10 画像**（generic/lenovo/asus/dell/hp/apple/intel/amd/ibm/odm，templates:16-132）、**5 生命周期**（global_npi 12/
  ipd 6/apqp_odm 5/platform_vendor 5/vertical_integration 6，templates:135-141）、27 阶段定义（含 canonical 映射）、7 工作流
  （templates:180+）、25 角色、8 市场、6 平台认证。逐画像检查/必需/任务计数与 DATA-MODEL §2 完全一致：generic 67/62/29、
  apple 35/33/13、intel/amd 29/27/11、ibm 38/36/15、odm 31/31/12（静态扫描）。
- **P1-4a 画像数文档冲突**：REQUIREMENTS:64/152 与 ARCHITECTURE:10/25 写 9 画像，DATA-MODEL:32/45、CHANGELOG:7 写 10（含 odm），
  实现 10；ARCHITECTURE:124 称“演示 9 个项目覆盖 9 画像”，实现 10 项目/10 画像（PageData:495-518）。任务/验收口径需统一。
- **P1-4b 七工作流每阶段覆盖未达标**：验收 #2（REQUIREMENTS:153）要求“七工作流在每个阶段至少 1 个检查项”，静态扫描 12 个
  canonical stage 共 **32 个 (stage×workstream) 空缺**（strategy/rfi 缺 manufacturing,quality,service；rfq 缺 product,quality,
  compliance,service；concept/design/evt/dvt/pvt/mp/sustaining/eol 各有 2-4 项缺失）。ARCHITECTURE:38 的“每 stage ≥3 工作流”
  较弱口径满足（12/12）；需求、架构、实现三者需统一（补检查项或修订验收）。
- 已实现：七工作流就绪/阶段/检查项/任务模板/风险/决策/指导/KPI/合规矩阵/知识库；demo 可完整浏览（NFR-2）。未实现或仅占位：
  任务-检查/风险/问题关联（FR-TASK-4，migration:96-117 task 无关联列）、变更 ECR/ECO/ECN 影响（FR-CHG-1/2，仅 risk.kind=change）、
  风险热力图（FR-RISK-2）、任务板独立视图（FR-TASK-3）、门禁日历/超期预警（FR-GATE-5）、导出/分享（FR-COCKPIT-5）、保密等级/
  租户隔离（FR-GLOBAL-3/4）、跨时区 UTC（GLOBAL:48）；FR-TASK-2 任务状态机见 §3。建议按 v3.0 范围书面豁免或列入 v3.1。

## 2. 数据模型与迁移安全

- 130 迁移：8 张 `CREATE TABLE IF NOT EXISTS`（template:4、program:20、stage:51、check:73、task:96、risk:119、decision:142、
  event:157）；静态校验 plain CREATE=0、DELETE/TRUNCATE/DROP/ALTER/FK/ON DELETE=0；InnoDB/utf8mb4_0900_ai_ci 全表齐；
  测试 SQLite schema 8/8 表列集合 SAME（template 10、program 23、stage 16、check 17、task 16、risk 17、decision 9、event 8）。
- 索引覆盖：program(profile,status,current_stage)/(project_id)/(updated_at)、stage UNIQUE(program,stage_code)、check UNIQUE(program,
  stage,check_code)+workstream、task UNIQUE(program,stage,task_code)、risk(program,severity,status)/(program,stage,status)、
  decision(program,stage,id)/(program,decided_at)、event(program,created_at,id)（130:16-167）。
- createProgram 单事务（repo:69-122，transaction:119）内写项目→N 阶段→检查→任务→事件；种子按模板生成，repo 测试 92 PASS
  （含 schema/事务/摘要/更新/幂等）；迁移 130 未应用时 createProgram 会失败整体回滚（DATA-MODEL:51 已声明），部署需先迁移，
  建议增加启动预检/明确错误（P2）。
- 枚举/类型：实现枚举比 DATA-MODEL:20 多 check.failed、risk.accepted、program.cancelled（engine:46-61、repo:19-26）；markets
  在迁移为 TEXT（130:30）而 DATA-MODEL:12/34 写 JSON；config_json/markets 均为字符串存取（P3 文档漂移，不影响安全）。

## 3. 领域正确性（门禁/决策/任务/风险/指导/KPI）

- 已实现的硬规则：前序 approved（engine:427-440）、必需检查 verified/waived（442-463）、critical 风险未关闭（465-471）、工作流阈值
  （473-526）、score=100-10b-5w/ready=blockers===[]（528-534）。demo 实测 gate ready=3/blocked=7，规则生效；with* 全部 clone+
  appendEvent（engine:936-1220），不可变/事件/构造校验通过 domain 144 用例。
- **P1-1 门禁治理三缺口（+ 审计末部分修复）**：
  1) **签核**：FR-GATE-3“批准需签核角色齐全”（REQUIREMENTS:77）未实现——migration decision 表仅 rationale/reviewer/evidence
     （130:142-154，无 signoff 字段），engine/页面无 signoff 概念，详情仅 reviewer/note/evidence（detail:429-435）；任何 npi.manage
     可直接批准。
  2) **严格度/条件 GO**：STRICTNESS_THRESHOLDS=70/80/90（engine:70、thresholdFor:1805-1809）现已进入规则 4：工作流分数低于阈值
     会追加 blocker（engine:506-514、域测试 671-713 覆盖 70/80/90），审计末另补了 strict3 批准时全部可选检查
     verified/waived（1009-1024）；但规则 2 仍强制 required 100%，阈值只增加 blocker/降分，无法产生 GLOBAL:12/PLAYBOOKS:146
     所称“≥70 条件 GO”，签核门（+ 签核）仍缺；fixture required 全满足时 strict1/strict3 均 ready=true score=95，缺必需项均
     blocked score=35。
  3) **合规阻断缺失**：FR-WS-5“缺 blocking 认证阻断”（REQUIREMENTS:87、GLOBAL:45、PLAYBOOKS:144），但 gateReadiness 无 compliance
     规则（engine:427-471），complianceGaps（engine:1743-1781）仅 guidance 文案（729）。实测 fixture markets=CN、无检查/风险时
     gate ready=true score=100，同时 guidance 列出 3 项 blocking 认证缺口 → 缺证不阻断。
  4) **驳回原因（已修复）**：审计末引擎要求 hold/kill/recycle 的 note 非空（engine:1025-1027），Router 经 engine 已生效（实测 hold
     无原因 REJECTED）；仍需收口 repo decideStage 直调/UI required（417-460、detail:435；P2）。
- 决策/推进：GO/HOLD/KILL/RECYCLE 四值 UI（detail:433）与 engine/repo 别名（engine:64-67、repo:29）齐；批准前 Router 先调引擎
  withGateDecision（Router:1320-1334）→ 未就绪禁止 GO 生效（实测 blocker 列表）；决策追加写（130:142-154）。**P2**：KILL 仅把阶段
  置 rejected，不终止/关闭项目（engine:1028-1090、repo:448-456），仅 EOL go 才 closed；withGateDecision/decideStage 未复核 stage
  是否为 current（engine:984-993、repo:429-432）；RECYCLE 无流程回退，仅允许重提。
- 任务/风险：withTaskStatus（1154-1194）/updateTask（510-526）无状态机，实测 todo→done 直接允许，FR-TASK-2（REQUIREMENTS:95）未满足；
  风险状态亦无迁移限制；severity=probability×impact 推导已实现（repo:876-889）；risk.linked_issue_id 仅存不读（130:134、engine:1577）。
- 指导/KPI：guidance（673-760）输出 next_actions/blockers/compliance_gaps/recommended_decision/owner_focus；kpis（767-877）demo
  checks_total=497、verified=268、tasks_open=97、overdue=20、risks=5、compliance_gaps=96、by_stage canonical 12。**P2 KPI 口径**：
  kpis.by_stage 用 canonical 12（773/843-845），repo summary.by_stage 用 27 阶段码（repo:339-341、DATA-MODEL:46）；compliance_gaps
  按“程序×市场认证”重复累计（857），96 条难解释；repo risks_open 仅 status='open'（repo:353-356）而 engine 把 mitigating 计 open
  （riskClosed:1816-1819）；未就绪低分 decision_hint=recycle（engine:530-534）而 PLAYBOOKS:142 建议 HOLD（P3）。

## 4. 鉴权与安全（实测）

- GET：Router:136-142 共 7 条 `/laptop-npi*` 全 `permission => 'npi.view'`；guest→302 空体、buyer→403「没有权限」、npi@demo→200。
- POST：Router:1263-1421 单分支覆盖 7 case（programs、stage/submit、stage/decide、check、task、risk、templates/copy）；统一 guard
  登录 1265-1268（302）/CSRF hash_equals 1269-1273（403）/npi.manage 1274-1278；未知 action default 1413-1414；演示写保护
  1284-1286；return safeInternalPath+`/laptop-npi` 前缀 1279-1282。实测 npi 登录态无 CSRF→403；带 CSRF 演示→302+「需要配置数据库」。
- **模板复制权限（重点核对）**：页面仅 npi.admin 展示复制表单（templates:237-249），Router 外层 npi.manage + case 内层 npi.admin
  （Router:1399-1402）→ npi 角色无法复制，**未发现越权**；不足：内层异常表现为 302+flash 而非 403、外层提示文案仍是 npi.manage
  （P3）。页面成功提示“模板已复制（可在项目创建时选择）”（Router:1411）与实际不可选不符（P1-2）。
- CSRF/XSS/注入：detail 源 5 个写表单均 CSRF（detail:392/423/429/476/513；当前 demo 状态渲染 4 个条件表单），programs/templates
  各 1；静态 raw_echo_var=0，非法筛选 `<script>` 被转义（runtime）；repo 全预处理、无动态表名/用户拼接，summary 过滤为固定片段；
  updateCheck/Task/Risk 均以 (program_id,id) 双条件限定（repo:467-526/552-568），跨程序不能改他项目记录。
- RBAC/Auth/菜单：Rbac:15 npi(view+manage)、:14 rd(+npi.view)、:16 admin(*)、:26 标签；Auth:20 npi@demo；CuiHeader:18 nav、
  CuiSidebar:134-142 6+1 项、tabs:33-51 6 tab 唯一 aria-current（运行时每页 active_tabs=1）。

## 5. 集成（BOM/物料/项目/任务/问题/合同/文件、signals）

- 集成页只读映射 sc_material/sc_bom/sc_project/sc_task/sc_issue/sc_contract/sc_file+服务域（integration:50-130），声明“不写既有
  业务表”“未关闭严重问题通过 signals 影响门禁就绪度”（integration:97/144）。
- **P1-3 集成承诺未接线**：NPI 引擎/PageData 无 signals 输入（仅 risk.linked_issue_id 字段：engine:1577、PageData:471），Router 门禁
  只用 NPI 自有 risks，RndIntegrationService 未被 NPI 门禁调用 → sc_issue 的 blocker/critical 问题不会阻断 NPI 阶段门，页面宣称不实。
  sc_file 同样只在映射表出现（integration:114/118），RndIntegrationService 白名单 8 表不含 sc_file（RndIntegrationService:18-27），
  无文件计数/深链聚合。**P2**：createProgram 的 project_id 仅存不校验 sc_project 存在（repo:998），program↔project 状态不联动。
- 只读性正确：集成页计数走 RndIntegrationService::overview（integration:18，catch 降级），未写既有表；NPI repo 只写 sc_laptop_npi_*。

## 6. 性能与可扩展（10 画像/全局适配）

- **P2 N+1/性能**：PageData fromRepository 每程序 6 次仓储查询（stages/checks/tasks/risks/decisions/events，PageData:102-131），
  programs LIMIT 300（repo:138）→ 300 程序约 1,800 查询/页；NPI decide/check 写操作各重建全量快照（Router:1327/1342）；详情页
  引擎调用 14 处，dashboard 每队列项目算 gateReadiness/guidance；engine kpis 每程序跑 gateReadiness+complianceGaps（840-857）
  → 不满足 NFR-1（100 项目/1000 任务 P95<2s），需压测与批量加载/分页。
- **P2 DB 时间不注入**：DB 路径 `new LaptopNpiEngine($snapshot)` 未传 now（PageData:34），overdue/guidance 用系统时间；demo 固定
  DEMO_NOW（PageData:17），DB 页面回归不可复现。
- **P2 扩展/全局适配**：画像/生命周期为 PHP 常量（templates:16/135），新增公司仍需改代码（NFR-8 未满足）；自定义模板
  config_json 复制后未参与 createProgram 的种子/严格度/阶段/检查（repo:82-87 只归一 template_code，69-122 仅按 profile 取模板；
  sc_laptop_npi_template 只在 templates()/copyTemplate 访问 245-316）。markets 面板仅 8 个勾选（programs:167/208），无 TW/GLOBAL，
  而 asus 默认 markets 含 TW（templates:47），repo 允许列表来自 COMPLIANCE+GLOBAL 不含 TW（repo:834-859）→ 未勾选 fallback 会抛
  “目标市场代码非法：TW”（P2）；programs 表单有 lifecycle_model（programs:195）但 Router createProgram 未传（Router:1293-1308，
  静态 createProgram_passes_lifecycle_model=NO）→ 选择被忽略（P2）。多币种仅字段/3 币种 UI，跨时区/UTC 未实现（GLOBAL:48）。

## 7. 发布门禁 / 文档一致性 / i18n

- **发布门禁（审计末已通过）**：i18n-residual = UI 0 / 业务 626 / 129 路由 / exit 0（21:33 收口）；manifest.json 21:36:00 刷新，
  130/模板/引擎/PageData/仓储/7 页面/tabs/Router/4 NPI 测试/VERSION 等 20 项 SHA-256 全部 MATCH（0 失配）；`php bin/verify.php`
  = PASS 1249 / FAIL 0 / WARN 0；release-check.php:319-322 与 run-domain-tests.php:11 已登记 NPI 四测试。release-check 本报告未跑
  （QA 注 e2e 基线），由 Lead 最终执行。剩余 P2：release-check 实跑/回归。
- 文档一致性（P2/P3）：画像数 9 vs 10（REQUIREMENTS:64/152、ARCHITECTURE:10/25 vs DATA-MODEL:32/45、CHANGELOG:7、实现 10）；
  ARCHITECTURE:124 演示 9 vs 实现 10；ARCHITECTURE:126 列 PageData `knowledgeContent()`，实现无此方法（静态反射仅 engine/
  profileComparison/complianceMatrix/demoSnapshot）；ARCHITECTURE:38 写 global_npi 每阶段 4-7 检查项、plan 实际 8；DATA-MODEL:20
  枚举缺 failed/accepted/cancelled；DATA-MODEL:12/34 markets JSON vs 迁移 TEXT；DATA-MODEL:46 summary.by_stage 27 vs engine
  canonical 12；REQUIREMENTS:153 七工作流×每阶段 vs ARCHITECTURE:38 ≥3 工作流；PLAYBOOKS:142-147 规则 1/4/5/6 与实现（合规阻断、
  阈值、签核）不一致（驳回原因已修复）。RESEARCH 8 家公司引用完整，PLAYBOOKS 阶段/检查指导可执行性好。

## 8. 验证记录（PHP 8.4.3；命令退出码均 0）

| 命令 | 结果 |
|---|---|
| `php -l` 15 个受审 PHP（templates/engine/PageData/repo/7 页面/tabs/Router/Rbac/Auth） | 0 failure |
| NPI domain / repository / pages / integration | PASS 144 / 92 / 72 / 38，FAIL 0 |
| RND 回归 v1 domain/repo/pages + program-domain/repo/pages/v2-integration | 113/60/36 + 208/112/49/22 PASS |
| RND final-items pages/integration | PASS 49 / 40 |
| `php bin/i18n-residual.php` | UI **0**、业务 626、129 路由、**exit 0**（21:33 收口） |
| `php bin/verify.php` | **PASS 1249 / FAIL 0 / WARN 0**，exit 0（含 manifest SHA-256） |
| manifest 内容核对 | 20/20 受检文件 SHA-256 MATCH，0 失配（21:36 冻结） |
| storage/laptop-npi-audit-static.php | 10/5/27/7/67-62-29、32 缺口、130 安全 8/8 列、7 GET/7 POST、模板/PageData/文档缺口 |
| storage/laptop-npi-audit-runtime.php | 严格度 fixture（required 满足时 strict1/3 等价）、hold 无原因被拒、todo→done、合规不阻断、7 页渲染/权限/CSRF/8 KPI |

集成：VERSION=3.48.0；CHANGELOG 3.48.0 记录 10 画像/5 生命周期/67 检查项；QA 测试 72/38 已落盘；verify PASS；
release-check/run-domain 已登记 NPI 四测试（release-check 未实跑，留待 Lead/QA 基线）。

## 9. 修复项（按优先级）

**P0**：无。

**P1（本迭代修复或书面豁免）**
1. 门禁治理（engine:414-534/973-1027、migration:142-154、detail:429-435）：实现签核角色/记录与条件 GO（或明确严格度只影响
   阻断/评分），blocking 认证进入 gateReadiness；驳回 note 已由引擎强制（1025-1027），repo 直调/UI required 收口见 P2。
2. 模板与项目创建（templates:16-132/135-141、repo:69-122/245-316、Router:1289-1308/1399-1412、programs:195）：createProgram 读取
   template_code 对应 config_json 覆盖阶段/检查/严格度/市场（或明确只支持系统模板并修正页面/成功提示）；Router 透传/校验
   lifecycle_model；模板中心复制后可在创建表单选择；页面提示与真实能力一致。
3. 集成接线（integration:50-144、engine:1577、PageData:471/102-131、RndIntegrationService:18-27）：NPI 门禁接入 sc_issue
   signals 与 sc_file 文件/证书计数（或明确降级口径并删改不实文案）；linked_issue_id 校验/读取。
4. 需求覆盖（REQUIREMENTS:64/152-153、ARCHITECTURE:10/25/38、templates CHECKS）：统一“9/10 画像”与“七工作流×每阶段”口径，
   补 32 个检查项空缺或修订验收；补齐/豁免 FR-TASK-4、FR-CHG、FR-RISK-2、FR-GATE-5、FR-COCKPIT-5、FR-GLOBAL-3/4。

**P2（下迭代前）** 1. KILL/RECYCLE 语义与 current_stage 复核（engine:984-1092、repo:417-461）；2. 任务状态机/关联、变更影响、
风险热力图、任务板；3. 保密/租户/时区/导出/分享；4. markets 面板与 asus TW fallback、project_id 存在性（programs:167/208、
repo:834-859/998）；5. N+1/LIMIT300/now 注入（PageData:34/102-131、repo:138）；6. KPI 口径（kpis.by_stage canonical vs repo 27、
compliance_gaps 重复累计、repo risks_open 只算 open、guidance/PLAYBOOKS 一致）；7. QA 补 signoff/合规/模板覆盖/任务状态机用例
（严格度 70/80/90 已由 domain:671-713 覆盖）；8. 模板复制 403 语义/页面可见性、npi.view-only 用户表单隐藏、repo decideStage/UI
驳回 note 旁路；9. release-check 实跑与 e2e 基线。

**P3**：文档计数/枚举/JSON/方法漂移（§7）；copyTemplate 权限状态码与提示；GLOBAL 市场无 COMPLIANCE 条目；demo 9/10 与
9/10 画像文案；canonical 标签在 variant 生命周期下展示一致性；release-check 未跑说明。

## 11. Lead 收口复核（2026-12-07 21:45）

| 项 | 处理 | 证据 |
|---|---|---|
| P1-1 门禁治理 | **部分修复**：驳回/HOLD/KILL/RECYCLE 强制填写原因；严格度 3 画像批准强制全部可选检查完成；签核角色矩阵、逐认证状态、条件 GO（≥70）仍为 v3.1（已在 REQUIREMENTS §7 标注 ⚠） | engine `withGateDecision`；domain 144 PASS |
| P1-2 模板/生命周期 | **部分修复**：Router `createProgram` 已透传 `lifecycle_model`（页面选择生效，仓储支持）；自定义模板 config_json 覆盖阶段/检查仍为 v3.1（当前按基础画像生成） | Router 创建分支；repo createProgram |
| P1-3 集成承诺 | **已修复**：引擎新增 `signals` 输入，项目关联 sc_issue 未关闭 blocker 计入门禁阻断；PageData DB 路径调用 `RndIntegrationService::signalsForProject` 注入门禁 | engine `loadSignals`/gateReadiness 3b；PageData fromRepository |
| P1-4 需求/文档 | **已修复**：画像 9→10、演示 10 项目/10 画像、模板字段/方法名对齐实现、七工作流覆盖口径改为全生命周期（每阶段全覆盖列为 v3.1） | ARCHITECTURE/REQUIREMENTS |
| P1 发布门禁 | **已修复**：manifest/RELEASE 重刷、NPI 4 测试登记 verify/release-check/run-domain、i18n UI 0 | verify 1249/0、release-check 复跑 |
| P2 | 保留：KILL 语义、任务状态机/关联、变更 ECN、保密/租户/时区/导出、markets TW、project_id 校验、N+1/now、KPI 口径统一；列入 v3.1 | §7/§8 |

结论：v3.0 **GO-WITH-RISKS**；核心研发/供应链/制造/商务/服务闭环与指导可用，剩余 P1 以书面豁免进入 v3.1。

## 12. 审计原始局限

- 未连接数据库：DB 路径（N+1、custom template、signals、时间口径）为静态推断；SQLite 覆盖仅 repo 测试；未跑 MySQL DDL/删除。
- 已跑 verify（PASS 1249/0/0）与 manifest 20/20 SHA 核对；release-check 未跑（e2e 基线由 QA/Lead 执行）；未执行任何数据库操作。
- 审计期间并行编辑（NPI 测试 21:28-21:35、i18n 21:33、引擎 21:34、manifest 21:36）；快照 21:37，行号以本快照为准；仅写本报告与 storage 临时脚本。
