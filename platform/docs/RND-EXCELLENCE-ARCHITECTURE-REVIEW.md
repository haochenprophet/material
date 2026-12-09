# Jobs 产品卓越模块（迭代1-3）架构复核报告

> 审计人：arch-auditor（task-36，只读）· 快照 2026-12-07 23:15 CST（业务代码最后 mtime：Router 23:10、PageData 23:09、
> detail 23:08、page 23:07；QA integration 23:13；manifest 23:01 未再冻结）。基线 platform v3.50.0（VERSION/RELEASE）。
> 方法：通读 JOBS-PRINCIPLES-RND / RND-EXCELLENCE-OPTIMIZATION / DATA-MODEL / TEST-MATRIX + 引擎/PageData/仓储/131/页面/
> Router/R&D 详情面板 + php -l + 全部 excellence/RND/NPI 回归测试 + i18n-residual + verify + storage/rnd-excellence-audit-{static,runtime}.php
> 只读取证。未改业务代码；未连接数据库；未执行 DDL/DML/删除。

## 0. 结论：**GO-WITH-RISKS**（无 P0）

卓越层骨架、持久化、页面与门禁面板已落地且测试全绿：24 PI/五透镜完整映射、131 迁移 3 表纯加法且与 SQLite 测试 schema 3/3
列一致、`rnd-excellence-*` 六个测试 PASS（domain 108 / contract 36 / pages 52 / repository 42 / db-e2e 7 / integration 28）、
R&D/NPI 回归 PASS、i18n UI 0、鉴权/CSRF/演示写保护/预处理与 XSS 转义面未发现缺口。但存在 4 个 P1：①卓越门禁未真正接入
R&D/NPI 且可绕过（未评估/异常 fail-open、WIP/评审/Ship 规则不进入 score/guard）；②24 PI/DRI 覆盖偏“口号化”（理念仅有
code/title/lens，DRI 仅程序级）；③评审维护闭环断裂（无 HTTP 状态更新入口、引擎忽略仓储 status）；④未评估默认占位与评分等级
口径失真（所有程序被当已评估、score 90 仍标“卓越”）。发布物（manifest/verify）尚未冻结，见 P2。

## 1. 24 PI / 五透镜 / DRI 覆盖（审计点 1）
- 结构完整：ENGINE `LENSES=5`、`PRINCIPLES=24`（engine:51-76）、`LENS_PRINCIPLES` 每个 PI 恰好映射一次（engine:138-144；静态
  focus5/craft5/ownership3/accountability6/ship5 =24）、CRAFT 5 维、Demo 6 类、密级 4 级、评审节奏 5 种；页面/引擎 KPI 五透镜齐全。
- **P1-2 “口号化”缺口**：`PRINCIPLES` 只有 `code/title/lens` 三个字段（engine:51-76），无 per-PI label/question/measure/
  evidence/门禁规则；`principles()` 的 `question` 是**透镜级问题**（engine:225-239，实测同透镜 5 个 PI 共用同一问题）。因此 24 PI
  是分类目录，而非 24 条可执行能力。明确无执行字段/规则的 PI：**PI-09（异议/未采纳）、PI-15（可持续节奏/风险透明）、
  PI-20（价值-财务双轨）、PI-23（复盘/学习）、PI-24（战略下注/上限）**；部分落地：PI-02（仅 DRI，无体验覆盖矩阵）、PI-08（仅
  程序级 DRI）、PI-10（评审记录但无节奏门禁）、PI-11（密级仅存储）、PI-12（仅程序级 demo 非每阶段）、PI-13（仅 warning 非
  Ship 门）、PI-16（仅 craft.integration）、PI-18（团队字段部分）。
- **P1-2 DRI 仅程序级**：driMatrix 每程序一行，字段仅 vision.dri/team/committee（engine:396-422，运行时 4 行）；PI-08/M2 要求
  “每个检查项/任务/风险/决策必须有唯一 DRI，未指派阻断”（JOBS:44、OPTIMIZATION:56）未实现；R&D/NPI 的 owner 未被卓越层校验。
- 五透镜评分**可解释**：score=100−10×blockers−5×warnings（engine:878），lens 分同公式按 lens 归类（engine:291-324）；Craft
  五维×4、阈值 80、单维 <3、红线一票阻断（engine:125-135、809-834）。但等级只按 score（engine:879-887），见 P1-4。
- 文档声称“24 条理念 code/title/lens/label/question 完整”（TEST-MATRIX:29）与实际字段不符（P2 文档口径）。

## 2. 领域规则正确性（审计点 3）
- 已实现硬规则：DRI 缺失 blocker（engine:794-797）、Vision 6 字段缺失 blocker（799-807）、Craft 阈值/维度/红线 blocker（809-834）、
  Demo type+ref 缺失 blocker（836-839）、Claim 缺证据/未验证 blocker（841-856）、委员会风险 warning（858-861）、延期无理由 warning
  （863-874）、Craft<80/红线/Claim 等；demo 4 程序得分 100/80/60/20，等级 excellent/strong/watch/risk，与 TEST-MATRIX 一致。
- **P1-4 评分/等级与阻断不一致**：等级只看 score，一个 blocker 时 score=90 仍为 `excellent`（运行时实测：仅缺 Vision 的
  “核心痛点” → score90/excellent/blockers=[Vision]）；`score` 排序把 1 个阻断当“卓越”。页面/DRI/详情会展示矛盾徽标，虽然
  Router 仍会因 blockers 非空拒绝批准。
- **P1-4 未评估默认占位**：PageData.fromRndPrograms 为**每个 R&D 程序**构造 defaultAssessment（PageData:426-438、526-548），
  DRI 默认取 pm_owner、mission 取程序名、ship.milestone 取 target_date；engine 因此把未持久化程序计为 assessed（kpis
  `assessments`=全部、`unassessed`=0、DRI coverage 可被 PM 填充）。DB 模式 Excellence 页用 engine 直接显示这些默认值；而
  programScore/详情面板对未持久化程序返回 []（PageData:171-190、detail:433-465）→ 页面“已评估/等级”与详情“暂无评估”口径矛盾。
- **WIP/Review/Ship 规则未进入 score/guard**：WIP 超限只在 focusPortfolio 生成组合 blocker（engine:343-345），evaluate/score 不含；
  运行时 WIP=4>3 时程序 #1 仍 score=100/blockers=0。`shipReadiness` 的“未承诺里程碑”blocker（engine:515-517）不在 evaluate；
  运行时无 ship milestone 仍 score=100/excellent，而 Ship 面板 ready=false。评审缺失/逾期/重复评审不产生 score blocker（KPI
  review_compliance=0 时 score 仍 100）；secrecy 不参与评分/权限。
- **P1-3 评审状态链路断裂**：repo 有 updateReviewStatus（repo:194-209，测试 42/28 覆盖），但 Router **无** `/rnd/excellence/review/
  status` case（Router:1685/1750/1763 仅 assessment/focus/review），页面无状态维护表单；PageData 映射 review 时未带 status
  （PageData:498-506），engine loadReviews 不读 status（engine:1180-1207），reviewCalendar 对持久化评审**固定 done/late=false**
  （engine:448-450）。运行时持久化 status=planned 的评审显示 done；页面状态徽标/KPI 无法反映 planned/done/late。
- **Ship/Claim**：Ship 里程碑缺失、延期取舍只 warning；Claim 缺证据/未验证 blocker（这是好的）；但 Ship 的“未承诺里程碑”未进
  evaluate/score（见 P1-4），M5“Ship 门”未闭环。
- **Focus kill/defer**：repo addFocusItem/archive（repo:118-150）记录理由与重提条件，页面表单必填；但“Kill”不改变程序状态/组合
  状态，仅记录动作；WIP 上限硬编码 3（PageData:515），未按画像/容量配置（OPTIMIZATION:51）。
- **guidance**：top_gaps/next_actions/recommended_decision（assess/hold/redesign/go/conditional_go）齐全（engine:597-654）；
  指导会把 WIP blocker 作为 portfolio action 展示，但不改变 score/guard。

## 3. 数据/迁移/仓储安全（审计点 2）
- 131 迁移安全：3 张 `CREATE TABLE IF NOT EXISTS`（assessment:4-22、focus:24-38、review:40-54），静态校验 plain CREATE=0、
  DELETE/TRUNCATE/DROP/ALTER/FK/ON DELETE=0；InnoDB/utf8mb4_0900_ai_ci；assessment UNIQUE(program_id)、review
  (program_id,scheduled_at,id)/(status,scheduled_at) 索引；SQLite 测试 schema 3/3 表列集合 SAME（14/10/10 列）。
- **P2 upsert 并发**：saveAssessment 事务内 SELECT→UPDATE/INSERT（repo:70-93），非原子 upsert；并发首次保存可能同时 INSERT，
  第二个请求命中 UNIQUE(program_id) 抛异常（无重试/无 ON DUPLICATE）；DATA-MODEL:19 称“幂等 upsert”不够准确。
- **P2 program_id 孤儿**：assessment/focus/review 均无 FK，saveAssessment/addFocus/addReview 只校验正整数（repo:61-63/127/176-179），
  不校验 sc_rnd_program 存在（无 RndProgramRepository 查询）；PageData 会过滤孤儿（PageData:440-458/473-483），但库内孤儿行
  永久残留，且 focus 无 program 时只靠 title（engine:1158）避免空名。
- **P2 JSON/大小**：vision 字段 1000、claim 500/evidence 300、reason TEXT 无上限、claims 数量无上限、JSON 整体无字节上限
  （repo:248-354）；超大 claims/redlines/reason 可超 TEXT/包大小，无截断提示。
- **P2 审计留痕缺失**：131 无 event 表，repo 无事件写入（静态 repo_has_event_method=NO）；engine 有 events 输入（engine:1246-1273）
  但 PageData events 恒为 []（PageData:516）→ assessment/focus/review 的修改只有 updated_by/created_by，无 append-only 审计链，
  与 M2“直接反馈/决策日志”、PI-09 及系统既有事件风格不一致。
- **P2 迁移依赖**：131 未应用时 Router 卓越写入抛错并 flash（Router:1448-1451 catch），R&D decide 守卫 catch 后 fail-open
  （Router:1610-1615）；DATA-MODEL:41 已声明降级不 500，但需 DBA 先执行 131。

## 4. 鉴权 / CSRF / 写保护（审计点 4）
- GET `/rnd/excellence` permission=`rnd.view`（Router:136）；页面写表单仅在 `Auth::can('rnd.manage')` 时渲染（page:44/48、
  369/469/640），POST 统一走 `/rnd/*` 分支：登录 302 / CSRF 403 / rnd.manage / 演示写保护（Router:1429-1451）。
- 实测：guest→302、buyer→403「没有权限」、npi（仅 rnd.view）→200 且 0 表单、rd→200 且 4 表单（3 POST，CSRF 3）、admin→200；
  登录态 POST 无 CSRF→403；带 CSRF 演示模式→302 +「研发数据写入需要配置数据库（当前为演示模式）」；页面 raw_echo_var=0；
  repo 全预处理、无 DELETE/DROP（测试/静态）。
- **P2 密级未执行访问控制**：secrecy 存于 assessment（engine:82/1090-1093），但页面/详情按 rnd.view 全量展示，未按
  public/internal/confidential/secret 过滤或授权；PI-11/M6“最小知悉”未落地。
- **P3** 模板复制权限、页面提示等与卓越无关；本模块未见越权/注入/XSS。

## 5. R&D / NPI 集成与门禁阻断（审计点 4/5）
- **P1-1 卓越门禁可绕过**：Router R&D decide 仅在 `PdoRndExcellenceRepository::assessment($programId) !== null` 时校验卓越
  （Router:1597-1599）；未提交评估的程序直接跳过 → 可正常批准。异常 catch 只记日志并继续（Router:1610-1615，迁移缺失即 fail-open）。
  实测/静态：WIP blocker、Ship 缺失里程碑、评审逾期均不在 score blockers，即使评估已持久化也可放行；NPI `/laptop-npi/stage/
  decide`（Router:1322-1336）**完全没有**卓越守卫，NPI 阶段门与卓越评分未融合（OPTIMIZATION:127-129 将 NPI 融合列为迭代3待执行）。
- **已生效部分**：评估存在且 blockers 非空时 Router 抛“产品卓越门禁未通过”，integration 28 PASS 含 DB 模式“持久化评估 blockers
  使批准被拒、阶段/程序状态不变”；但仅覆盖 blockers 型评估，不覆盖未评估/WIP/评审/Ship。
- 页面上 `/rnd/excellence` 与详情面板只读展示评分/blockers/五透镜（detail:433-465），与引擎对账；详情面板对未持久化程序
  显示“暂无评估”并链接工作台，而 Excellence 页仍按默认占位显示等级（P1-4）。
- 回归：R&D program domain 208 / repo 112 / pages 50，NPI domain 144 / pages 72 / integration 38 PASS；无既有页面 500。

## 6. 性能 / 文档一致性 / 发布门禁（审计点 5/6）
- **P2 N+1/重复加载**：PageData::engine 先走 RndProgramPageData::engine（R&D 每程序 6+ 查询，PageData:38），再读 excellence
  3 表（PageData:68-83）；页面 line13 一次、assessmentFor line60 再一次、reviewFormPrograms line641 再一次，详情 programScore
  再一次；Router R&D decide 同时加载 R&D engine + Excellence engine（后者再加载 R&D）。程序多时页面 P95 风险高，无缓存/批量接口。
- **P2 文档/测试矩阵过期**：OPTIMIZATION 有两个“### 迭代2”（:118-125），且“迭代3（待执行）”（:127-129）与已实现的评审/评估
  维护、详情面板不符；TEST-MATRIX 仍是“迭代1”且写“本轮不建表、页面只读”（:4/48），未覆盖 131/写表单/门禁，声称 verify/
  release-check 收口也未更新；DATA-MODEL:19 的 upsert 与实现（SELECT→UPDATE/INSERT）不完全一致；TEST-MATRIX:29 对 PRINCIPLES
  label/question 的描述超出实现（P2/P3）。
- **P2 发布物未冻结**：manifest 23:01 早于最后修改（PageData 23:09、page 23:07、detail 23:08、Router 23:10、pages test 23:11），
  静态 5 个 SHA 失配；`php bin/verify.php` = **PASS 1266 / FAIL 1（manifest SHA-256:17）**；新增
  `tests/rnd-excellence-integration.php`（28 PASS）未登记 verify/release-check/run-domain，manifest 也缺失；TEST-MATRIX 未更新
  → Lead 冻结/重刷后应归零（否则升级 P1）。i18n-residual = UI 0 / 业务 689 / exit 0（任务34 已收口）；VERSION/RELEASE=3.50.0 一致。

## 7. 验证记录（PHP 8.4.3；除 verify 预期发布物失败外均 0）

| 命令 | 结果 |
|---|---|
| `php -l` 7 个受审 PHP（engine/PageData/repo/page/detail/Router/Rbac） | 0 failure |
| rnd-excellence domain / contract / pages / repository / db-e2e / integration | PASS 108 / 36 / 52 / 42 / 7 / 28，FAIL 0 |
| R&D 回归 program-domain / repository / pages | 208 / 112 / 50 PASS |
| NPI 回归 domain / pages / integration | 144 / 72 / 38 PASS |
| `php bin/i18n-residual.php` | UI **0**、业务 689、exit 0 |
| `php bin/verify.php` | PASS 1266 / **FAIL 1**（manifest SHA-256:17） |
| manifest 核对 | 5 个 excellence 文件 SHA 失配；integration 测试未登记 |
| static/runtime 取证 | 24 PI/5 透镜、评分等级异常、WIP/Ship/Review 不入 score、评审 status 被固定 done、默认占位、131 安全 3/3 schema、鉴权/CSRF |

## 8. 修复项（按优先级）
**P0**：无。

**P1（本迭代修复或书面豁免）**
1. 卓越门禁接入（Router:1597-1615、engine:343-345/515-517、1322-1336）：未评估应明确阻断或白名单豁免；异常/缺表不得静默
   fail-open；把 WIP/评审逾期/Ship 里程碑纳入 score 或显式 R&D decide 校验；NPI 阶段门接入卓越评分（按迭代3计划）。
2. 24 PI/DRI 机制化（engine:51-76/225-239/396-422）：为缺失 PI-09/15/20/23/24 补字段/规则或书面降级“理念速览”；DRI 扩展
   到检查项/任务/风险/决策并做未指派阻断；页面逐条显示 PI 状态而非仅分类。
3. 评审维护闭环（repo:194-209、Router:1685/1750/1763、engine:448-450/1180-1207）：新增 review 状态更新入口/表单，PageData
   映射 status，engine 保留 planned/done/late 并据此计算 KPI/逾期，补页面/测试。
4. 未评估/评分口径（PageData:426-438/526-548、engine:878-887）：DB 模式区分“无持久化评估”和默认占位，Excellence 页与详情
   面板一致；score 等级需考虑 blockers（有 blocker 不得显示卓越/优秀），Ship/WIP/Review 状态纳入评分或明确分层指标。

**P2** 1. upsert 原子化（repo:70-93）与 131 未迁移预检；2. program_id 存在性校验/孤儿清理（repo:61/127/176）；3. JSON/claims
大小限制（repo:248-354）；4. append-only 审计事件（131 无 event、repo 无写事件、PageData:516 events 空）；5. 密级访问控制
（secrecy）；6. WIP 上限可配置（PageData:515 硬编码 3）；7. N+1/重复加载（PageData:38/60/641、detail:437）；8. 文档/测试矩阵
更新（OPTIMIZATION:118-129、TEST-MATRIX:4/48、DATA-MODEL:19）；9. 发布物：重刷 manifest、登记 integration 测试、verify 0 FAIL；
10. 测试补未评估 fail-open、WIP/Ship/Review 门禁、status 更新、评分等级边界、并发/孤儿/JSON/审计。

**P3**：PRINCIPLES 缺 per-PI label/question（TEST-MATRIX:29 口径）；OPTIMIZATION 重复“迭代2”章节；五透镜权重/基准可再解释；
page review status 徽标与 engine 状态枚举统一。

## 9. 局限

- 未连接数据库：DB 模式未评估/孤儿/upsert 并发/N+1 为静态推断；SQLite 覆盖来自 repository/db-e2e 测试。
- 未跑 release-check（e2e 基线，已知 BLOCKED）；verify 失败仅为 manifest 发布物，待 Lead 冻结重刷；未执行任何数据库操作。
- 审计期间并行编辑（QA integration 23:13、PageData/page/detail/Router 23:07-23:10）；快照 23:15，行号以本快照为准；仅写本报告与
  storage/rnd-excellence-audit-{static,runtime}.php 临时脚本。

## 10. 迭代6复审（2026-12-07 23:50，迭代4/5 P1 关闭验证）

> 只读复核 RndExcellenceEngine/PageData/Repository/131/Router/页面与测试；快照 23:50（Router 23:40、QA 测试 23:43-23:48、manifest 23:36）。
> 结论 **GO-WITH-RISKS，P0 无**；主 P1 已大部分关闭，遗留 2 个 P1（旧 131 升级、24 PI/DRI 机制化）。
| 上版 P1 | 复审结论 | 证据 |
|---|---|---|
| 未评估口径 | **PASS** | PageData 仅合并持久化评估（PageData:446-450）；engine unassessed（861-872）/gateBlockers unassessed（545-547）；R&D guard 用 gateBlockers（Router:1624-1641）；runtime 未评估 score40/risk、kpis assessments0/unassessed1 |
| 等级失真 | **PARTIAL** | excellent 0b/0w、strong≤1b（engine:984-999）；runtime 单 blocker=90/strong（不再是 excellent）；但 score/level 不含 gateBlockers：demo #1 100/excellent 同时 WIP 阻断、无 Ship=100/excellent、late review=100/excellent 仍被 gateBlockers 阻断 |
| 评审状态 | **PARTIAL** | 状态三态/日历/load（engine:94/458-528/1345-1358）、PageData 映射（505-524）、Router review-status（1819-1828）、页面表单（657-668）、gateBlockers 逾期（564-569）均 PASS；但 KPI review_compliance 仍只看 assessment.review（777-785；runtime late review 时 KPI=100） |
| WIP/Ship/review 聚合 | **PASS** | gateBlockers 聚合 unassessed/WIP/Ship/评审逾期（537-571）；R&D（1624-1641）与 NPI（1334-1362）批准均调用；runtime WIP4/3、缺 Ship、late review 均进入阻断；异常 catch 仍 fail-open 见 P2 |
| DRI 深度 | **PARTIAL** | 131 dri_json（16）、DRI_SCOPES/引擎（118-130/876-905）、repo 归一（372-393）、PageData/页面表单（543-583/575-578）齐；部分缺失→blocker、进 gateBlockers；但全空仅 warning 且 gateBlockers 为空（tests:405、runtime）、每范围仅 1 个字符串、无检查项/任务/风险/决策逐条 ID 关联 |
| NPI project_id 守卫 | **PASS** | NPI approved 经 project_id→sc_rnd_program→gateBlockers（Router:1334-1362）；无评估/无映射放行（任务43 口径）；局限：映射 SELECT LIMIT1 无 status 排序（1340-1342）、异常 catch fail-open（1357-1361） |
**Router 写入 PASS**：assessment/focus/review/review-status 四入口均走 /rnd/* 登录+CSRF+rnd.manage+demo 保护，assessment/focus/review 先 findProgram 防孤儿（Router:1711-1828）；runtime rd 8 表单/7 CSRF、review-status 与 DRI 字段齐全，npi 仅 view 无表单。
**遗留 P1**：24 PI 机制化未在迭代4/5处理——PRINCIPLES 仍仅 code/title/lens（engine:51-76/225-239），PI-09/15/20/23/24 无执行字段；DRI 全空不阻断（见上表），上版 P1-2 未完全关闭。
**新 P1（旧 131 已执行库的 dri_json 升级）**：131 仍仅 `CREATE TABLE IF NOT EXISTS`（dri_json:16，无 ALTER，静态 has_alter=NO）；repo saveAssessment 的 UPDATE/INSERT 已引用 dri_json（repo:81/92）；已执行旧版 131 的库读取靠 hydrate 回退（repo:442），但保存评估将 unknown column。DATA-MODEL:44 已披露“需 DBA 单独评审增量、本迭代不输出 ALTER”，但未交付 ALTER/迁移 132/启动预检 → 现有库写评估会失败，需发布前补迁移。
**P2 复核**：孤儿 **PARTIAL**（HTTP assessment/focus/review 均 findProgram：Router:1717/1788/1806；repo 直调仍无存在性校验）；审计 **FAIL**（无 event 表/写入，PageData events 恒空）；secrecy **FAIL**（仅存储/展示，无按密级访问控制）；KPI/N+1 **PARTIAL**（review KPI 不采纳持久化 status；PageData 仍 R&D N+1 + 页面多次 engine）；upsert 仍 SELECT→UPDATE/INSERT 非原子（repo:76-101）；WIP 上限仍硬编码 3（PageData:533）；NPI 映射 LIMIT1 无状态筛选；R&D/NPI guard catch Throwable 仍 fail-open。
**发布/测试**：manifest 23:36 早于 Router 23:40 与 QA 测试 23:43-23:48 → verify PASS1267/FAIL1（manifest SHA-256:5，随 QA/本报告编辑动态；Router + 3 个 excellence 测试 + 报告）；TEST-MATRIX 仍“迭代3”（23:17，未更新迭代4-6）；QA integration 23:48 处于 task43 编辑中，输出停在“Internal Server Error”且无汇总（exit0），不计 PASS，待其完成/冻结后复跑；i18n UI0/业务690；VERSION/RELEASE=3.53.0。
**验证**：lint 6/0；domain143/contract46/pages62/repository51/db-e2e7 PASS；R&D program-domain208/pages50、NPI 144/72/38 PASS；runtime：未评估/gateBlockers/等级/旧评估 DRI/评审状态/页面 guest302/buyer403/npi 无表单/rd 8 表单 7 CSRF（review-status+DRI 表单齐全），demo 写保护 302；verify 仅 manifest 失败。
**结论**：GO-WITH-RISKS；迭代4/5 已关闭未评估口径、评审状态链、WIP/Ship/review 聚合与 NPI project_id 守卫，**旧 131 升级**与**24 PI/DRI 机制化**仍为 P1，必须在发布前补 ALTER/迁移 132 并在报告中明确 24 PI 执行范围；等级/评审 KPI/审计/密级等 P2 可列入迭代7。

## 11. 迭代8最终审计（2026-12-08 00:44，v3.55.0 发布前）

> 只读复核 v3.55.0 迭代7-8：131 第4表/同事务事件/events/页面审计/缺表降级/并发重试、运营手册、升级 CLI、P2 复核、P1 关闭状态；
> 快照 00:44（manifest 00:36、QA 测试/矩阵 00:41-00:43、VERSION/RELEASE 3.55.0）。结论 **GO-WITH-RISKS，P0/P1=0**；P2 功能不阻塞，但发布门禁（DBA 迁移/冻结 verify）必须先完成。
**审计事件 PASS**：131 第4表 `sc_rnd_excellence_event`（131:57-69）；repo 五类写操作同事务写事件（saveAssessment:120、focus:168、archive:193、review:243、review-status:272），event():618-634，events():319-355 缺表降级；PageData events 键（PageData:50/58/88/133）；页面审计仅 rnd.manage（page:1046-1103）、动作中文映射/摘要/100 行上限；并发首写 UPSERT 重试（repo:95-118、isUniqueViolation:636-644）；repo69/integration46 覆盖事件与重试。
**24 PI / 等级 / 门禁**：PRINCIPLE_MEASURES 24 条（auto19/manual5，engine:161-186），principleCoverage:301；runtime demo 程序 1 覆盖 18 covered/1 gap/5 manual，manual 不伪造；review KPI 已改 reviewCalendar（engine:984-1001）；gateBlockers:744 聚合 unassessed/WIP/Ship/评审逾期，R&D/NPI 均调用；level:1210 excellent 0b/0w。残留：demo #1 score100/excellent 同时 gateBlockers=WIP，等级/评分卡不反映 gateBlockers（P2 展示一致性）。
**运营手册 / 升级 CLI**：OPERATIONS:v3.55、4 表、CLI、NPI id 倒序、secrecy 边界均准确；但 line16“每阶段提交一次评估”与 assessment UNIQUE(program_id)、无 stage_code（131:4-23）不符（P2 文档）；CLI:36-45 幂等 ADD dri_json + CREATE event，但 MySQL event schema 与 131:57-69 漂移（entity_id VARCHAR64/action64/entity_type32/actor64/payload NULL、索引仅(program_id,id)）且无自动化测试（P2 运维一致性）。
**既有 P1 关闭状态**：旧 131 升级 **PASS**（CLI，P2 schema 漂移）；24 PI 机制化 **PASS**；DRI 深度 **PASS（机制/字段；全空 warning 为 P3 已知边界）**；等级/gate **PARTIAL（P2 展示）**；评审状态 **PASS**；WIP/Ship/review **PASS**；NPI project_id 守卫 **PASS**；未评估口径 **PASS**；无开放 P1。
**P2 复核（均不阻塞代码发布）**：①事件写失败静默（repo:631-633，无告警/指标）；②review_created actor=系统（Router:1808-1815 未传 actor；repo:234 默认系统）；③孤儿 HTTP findProgram、repo 直调无校验；④secrecy 仅存储/展示、无行级访问（手册:54，PMO 人工复核）；⑤N+1/页面多次 engine、WIP 硬编码 3、NPI 映射只取最新（QA P3 观察）；⑥131 与 CLI 的 event/dri_json 类型/NULL/索引漂移；⑦DRI 五维等权且全空仅 warning（P3）；⑧trace 计数 REQ-EXC-014/016 仍写 pages62（当前 67，P3）。
**发布前检查清单**：131 四表仅 CREATE、无删除/ALTER/FK（static migration_tables=4/forbidden=0）；i18n UI0/业务717/exit0；测试 domain162/contract52/pages67/repo69/db-e2e7/integration46 全 PASS；REQ-EXC-001..017 共 17 行完整；QA 矩阵 v3.55（00:42）GO with risks；verify=PASS1270/FAIL1（manifest SHA-256:7，随报告/QA 编辑动态；QA 测试/矩阵晚于 00:36 manifest）；release-check 未复跑。
**发布前必须操作**：①DBA 备份后执行 131（新库）或 `bin/rnd-excellence-upgrade-dri.php`（旧库），核对 `dri_json` 与 event 表结构/索引，必要时按迁移对齐 CLI schema；②Lead 冻结 QA 测试/矩阵/本报告后重刷 manifest，重跑 `verify`/`release-check` 0 FAIL；③保持 i18n UI0 与全部测试 PASS；④secret 项目由 PMO 导出/分享前人工复核；⑤NPI project_id 唯一性数据治理。
**最终结论**：**GO-WITH-RISKS（条件 GO）**；无 P0/P1，P2 不阻塞功能发布但必须在上述发布门禁完成后放行；事件 schema 漂移、事件静默失败、review actor、手册“每阶段评估”四项建议在发布说明/迭代9修正。

## 12. 迭代15增量复核（2026-12-08 01:40，v3.62.0；含 15b 勘误）

> 只读复核 v3.62（含 15b 勘误）：密级能力化、健康检查、project_id 防重/TOCTOU、NPI fail-closed、四份文档一致性、P3 清单；快照 01:40
> （VERSION/RELEASE 3.62.0、manifest 01:31、verify 基线 PASS1274/0/0、i18n UI0/业务718）。**最终 GO-WITH-RISKS，P0/P1=0**；P3 不阻塞发布，但发布前须完成 DBA/文档/冻结操作。
| P3 | 现状 | 证据 |
|---|---|---|
| V6-D1 DRI 标量宽松 | **PASS（已关闭，15b 勘误）** | repo:491 `!is_string($raw) && $raw !== null` 抛错；engine:1492 同口径；runtime 实测 engine/repo 标量 int 均 REJECTED（InvalidArgumentException“必须为字符串”），合法字符串通过；TEST-MATRIX:44 状态仍滞后（P3 文档） |
| V6-N1 project_id 无唯一约束 | **PARTIAL** | NPI 重复映射 fail-closed（Router:1340-1344）+ 创建前 COUNT 防重（Router:1575-1582）；`sc_rnd_program.project_id` 只有 KEY 无 UNIQUE（128:27），仍无 DB 唯一约束 |
| V8-1 event 表与升级脚本 schema | **PASS** | 升级 CLI 已对齐 131：entity_type16/entity_id BIGINT/action40/actor80/payload NOT NULL、program(created,id)+action 双索引（CLI:41-45 vs 131:57-69）；SQLite 同构；健康检查不验索引/类型为新 P3 |
| V9-2 secret 守卫硬编码角色 | **PASS（已关闭）** | Router:1752 改 `Auth::can('rnd.excellence.secret')`；PageData secrecyClearance/canViewSecrecy/redact（610-699）；role runtime：admin secret=1，rd/npi=0；页面 rd/npi 出现“密级受限（绝密）”且无详情泄漏 |
| V11-M1 VERSION/RELEASE 失配 | **PASS（已关闭）** | VERSION=3.62.0，RELEASE=git-ai-test-v3.62.0；manifest 01:31 冻结；verify 基线 PASS1274/FAIL0/WARN0（追加本报告后 manifest 待重刷）（TEST-MATRIX:47 状态仍写“打开”，文档滞后） |
| V14-R1 创建防重 TOCTOU | **PARTIAL（残留）** | Router `/rnd/programs` 先 COUNT 再 createProgram（1575-1597），中间无 DB 唯一约束/锁；并发仍可双写重复 project_id；128:27 仅普通 KEY |
**密级能力化 PASS**：Rbac admin 为 `*`（Rbac:17）、rd/npi 无 secret 能力；PageData 页面级 clearance（610/623/649/675/697），工作台/详情按级别脱敏；Router 写入侧 secret 仅 admin（1752-1753）；页面级非行级隔离仍为已知边界（OPERATIONS:54）。
**健康检查 PARTIAL**：`bin/rnd-excellence-healthcheck.php` 检查 4 表、assessment.secrecy/dri_json、event 关键列（20-74），重复 project_id 输出 WARN（81-94），exit0（无 DB 时 SKIP，实测 SKIP/exit0）；15b 后 docblock 已改为“4 表/关键列/重复 project_id WARN”，不再声称索引检查（:6），文档与代码一致；残余 P3：仍不检查索引/列类型/event schema 差异，WARN 不影响 exit，需 DBA 真库核验。
**project_id / NPI fail-closed**：NPI decide 映射查询 `LIMIT 2`，>1 抛 RuntimeException 拒绝批准（Router:1338-1344）；RuntimeException 重新抛出，其他 Throwable 仍 AppLog 后 fail-open（1359-1363）→ 重复映射 PASS，DB 异常/缺表 fail-open 为 P3；创建防重为前置 COUNT，V14-R1 仍 PARTIAL。
**文档一致性 PARTIAL（主文档已修正，残余 P3）**：OPERATIONS 已为迭代15/v3.62（:1-3）、SUMMARY 已为 v3.62/verify1274/pages78/integration59（:46-53）、ACCEPTANCE 已含 V14-R1 且 V9-2/V8-1/V11-M1 标记关闭（:22）、healthcheck docblock 已对齐；但 JOBS-PRINCIPLES-TRACEABILITY 头仍 v3.61（:1），TEST-MATRIX P3 状态仍把 V9-2/V8-1/V6-D1/V11-M1 记“打开”且 RELEASE 写 v3.61（:3/42-47），TRACEABILITY REQ-EXC-019 计数仍 pages76/contract61/integration51（:154，当前 pages78/integration59）→ 残余文档滞后 P3，不阻塞代码。
**验证**：lint 8/0；excellence domain162/contract61/pages78/repo69/db-e2e7/integration59 全 PASS；`verify` 基线 PASS1274/0/0（追加本报告后 manifest SHA 待重刷）；i18n UI0/业务718；healthcheck SKIP、upgrade CLI 无 DB exit2（静态/幂等语义已审）；只读未连库。
**发布前必须操作**：①DBA 在真实库运行 `bin/rnd-excellence-healthcheck.php`（确认 4 表/关键列/重复 project_id WARN，并人工核对索引/列类型），执行 131 或旧库 `rnd-excellence-upgrade-dri.php`，清理历史重复后评估唯一索引/锁（V14-R1）；②冻结并修正残余文档（TEST-MATRIX P3 状态/RELEASE、JOBS-PRINCIPLES-TRACEABILITY 头、TRACEABILITY 计数），重刷 manifest 后重跑 `verify`/`release-check`（e2e 基线除外）；③secret 项目导出前 PMO 人工复核；NPI project_id 唯一性数据治理；④若不能补唯一约束，书面接受 V14-R1 TOCTOU P3（NPI 已有 fail-closed 兜底）。
**最终结论**：**GO-WITH-RISKS（无 P0/P1）**；15b 勘误后 V6-D1 已关闭（repo/engine 均拒绝标量 int），主文档头/计数与 healthcheck docblock 已修正；剩余 V6-N1、V14-R1、healthcheck 索引/类型能力、TEST-MATRIX/JOBS-TRACEABILITY/TRACEABILITY 残留文档滞后为 P3，不阻塞发布，但发布前必须完成上述 DBA/文档/冻结操作。

## 13. 迭代23最终增量审计（2026-12-08 02:25，v3.68.0）

> 只读复核 v3.68 迭代20/21：事件 SHA-256 哈希链（131/CLI/仓储/verifyEventChain/legacy/篡改/并发）、healthcheck 数据一致性、就绪测试与验证日志、P3 清单；快照 02:25
> （VERSION/RELEASE 3.68.0、manifest 02:19、verify 基线 PASS1278/FAIL0/WARN0（本报告追加后 manifest SHA-256:1 待重刷）、i18n UI0/业务718）。**最终 GO-WITH-RISKS，P0/P1=0**；P3/新 P2 不阻塞功能发布，但发布操作必须完成。
**哈希链主体 PASS**：131 事件表 `prev_hash/row_hash CHAR(64)`（131:64-65）；CLI 幂等补 hash 列（CLI:58-67），MySQL/SQLite 与迁移一致；repo event 计算 `row_hash=sha256(prev|program|type|id|action|actor|payload|created_at)`（repo:673-721），event() 与主操作同事务，legacy 空哈希语义（repo:382-390）、缺表降级、verifyEventChain 返回 checked/broken_id/legacy（repo:371-410）；repo81/integration62 覆盖全链、直接篡改 payload/row_hash → broken_id 定位、恢复、legacy、缺表；healthcheck 链校验与 hash 长度（healthcheck:133-147/214）。
| 哈希链项 | 结论 | 证据 |
|---|---|---|
| 131 列/CLI 升级 | **PASS** | 131:64-65；CLI:58-67；旧库 ADD COLUMN 幂等，V8-1 关闭 |
| event 写入/链计算 | **PASS** | repo:673-721；同事务；首条 prev=64×0；canonical created_at 统一秒级 |
| verifyEventChain/篡改 | **PASS** | repo:371-410；tamper payload/row_hash 均定位 broken_id；恢复通过；legacy 重置前序 |
| 并发写分叉 | **PARTIAL（V20-R1）** | event():673/lastEventHash:693 无 FOR UPDATE/锁/序列表，两个并发事务可读同一 prev 后 INSERT 分叉；无并发测试；TEST-MATRIX:47、VERIFICATION-LOG:72 以“低并发假设”记 P3 |
| 外部锚点/尾删 | **PARTIAL（已知边界）** | 无外部签名/时间戳；删除链尾不可检出；DB 管理员可重算整链；docs 声明 tamper-evident 非不可伪造 |
**healthcheck 数据一致性 PARTIAL**：新增 4 表/列/索引检查（healthcheck:89-128）、链校验（133-147）、assessment JSON 可解析（152-177）、secrecy 枚举（179-188）、event payload JSON（190-212）、hash 长度（213-222）、重复 project_id/唯一索引 WARN（224-264）；但 `verifyEventChain` 查询异常 catch 返回默认 `valid=true/checked=0`（repo:374-381），healthcheck 仅看 valid 会 PASS（checked=0 未判异常）→ 误报风险；JSON 只校验可解析、不校验数组结构，标量 JSON 可通过；WARN 不影响 exit。
**P3 清单**：V9-2 **PASS（能力化，matrix 状态滞后）**；V8-1 **PASS（CLI hash 列对齐，matrix 滞后）**；V6-N1 **PARTIAL**（创建防重 + NPI fail-closed，无 DB UNIQUE）；V14-R1 **PARTIAL**（COUNT→INSERT 无唯一/锁）；V20-R1 **PARTIAL（P3 边界：无外部锚点、并发分叉、尾删不可检）**；V6-D1 **PASS（历史已关闭）**。
**发布就绪/日志 PARTIAL**：`verify` 基线 PASS1278（追加本报告后 manifest 待重刷）、readiness test PASS30、SHA 表对账 PASS、VERSION/RELEASE=3.68；但 readiness test 只校验 **REQ-EXC-001..030**（tests/rnd-excellence-release-readiness.php:58-64），TRACEABILITY 已有 032（031/032 未被就绪测试覆盖）；RELEASE-READINESS 仍写 verify 1275、repo69，VERIFICATION-LOG 写 1277，当前 1278/81（计数不一致 P3）；RELEASE-READINESS 风险接受表未列 V20-R1 哈希链并发/无锚点（P2 风险登记缺失）；TEST-MATRIX 仍 V9-2/V8-1/V6-D1“打开”（P3 文档滞后）。
**新 P0/P1**：无。新 **P2**：①哈希链并发分叉未串行化/未压测，且 RELEASE-READINESS 风险表未登记 V20-R1；②就绪测试漏 REQ-EXC-031/032；③healthcheck 对 verifyEventChain 查询异常会误报 PASS（valid=true/checked=0），JSON 仅解析不校验结构。P3：V6-N1/V14-R1/V20-R1、文档计数/矩阵滞后、legacy/尾删/无外部锚点边界。
**发布前必须操作**：①DBA 备份后执行 131/旧库 CLI，真实库跑 healthcheck（4 表/列/索引、JSON/secrecy/hash 长度、链校验、重复 project_id），并对事件表 hash 链做一次全量 verify；②对并发事件写入加锁/串行化（或明确低并发限制并在 RELEASE-READINESS 登记 V20-R1），补并发分叉测试；③就绪测试扩展 REQ-EXC-001..032，修正 RELEASE-READINESS/VERIFICATION-LOG 的 verify/test 计数与 V20-R1 风险表；④healthcheck 把 verifyEventChain 异常/checked=0 视为 WARN/FAIL，JSON 增加数组结构校验；⑤冻结 manifest 后复跑 verify/release-check（e2e 基线除外）。
**验证**：lint 8/0；excellence domain162/contract61/pages78/repository81/db-e2e7/integration62/release-readiness30 全 PASS；`verify` PASS1278/0/0；i18n UI0/业务718；healthcheck 无库 SKIP；131 四表仅 CREATE、无删除/ALTER/FK；REQ-EXC 32 行完整。
**最终结论**：**GO-WITH-RISKS（无 P0/P1）**；v3.68 哈希链/篡改定位/legacy/healthcheck 主体与发布就绪主体通过；哈希链并发分叉、健康检查误报风险、REQ-EXC-031/032 就绪缺口与 release readiness 登记遗漏为 **新 P2**，V6-N1/V14-R1/V20-R1 及文档滞后为 P3，发布前按上述操作收口。

## 14. 迭代26 P2复核（2026-12-08 02:42，v3.70.0）

> 只读复核 P2 修复：repo MySQL `FOR UPDATE`/SQLite 并发边界、healthcheck 链异常/覆盖 FAIL + `--json`、readiness 32/风险表/矩阵/计数、P3 状态；快照 02:42
> （VERSION/RELEASE 3.70.0、manifest 02:35、verify 基线 PASS1279/0/0（追加本报告后 manifest SHA-256:1 待重刷）、i18n UI0/业务718）。**最终 GO-WITH-RISKS，P0/P1=0**；P2 未全闭环，发布前需收口。
| P2 修复项 | 结论 | 证据 |
|---|---|---|
| repo MySQL FOR UPDATE / SQLite 边界 | **PARTIAL** | lastEventHash:694-707 对 `driver==='mysql'` 追加 `FOR UPDATE`，SQLite 依赖写事务/库锁（注释 701-703）；但无 MySQL 真库/并发测试，SQLite 并发写仍可能 BUSY/事件丢失；TEST-MATRIX:47 仍写“并发写可能分叉（低并发假设）”，未反映 FOR UPDATE |
| healthcheck 链异常/覆盖 FAIL + --json | **PASS** | healthcheck:143-166 用 checked+legacy >= eventTotal，覆盖不全/链异常/断裂均 FAIL（158-166）；异常不再误报 PASS；--json 模式（12-24/294-310）与 `rnd-excellence-healthcheck-json` PASS8；实测 --json exit0/正常 SKIP exit0 |
| readiness REQ-EXC-001..032 | **PASS** | readiness test:51-57 循环1..32并校验 REQ-EXC-001..032（30 PASS）；TRACEABILITY 32 行齐；SHA 表对账 PASS |
| V20-R1 风险表 | **PARTIAL/未闭环** | RELEASE-READINESS 风险接受表（61-70）仍仅 V6-N1/V14/密级/healthcheck/manual/MySQL，**未列 V20-R1**（无外部签名/并发分叉/尾删边界）；TEST-MATRIX:47 仍为打开，发布说明缺该风险登记 |
| 矩阵 V9-2/V8-1/V6-D1 | **PASS（已关闭）** | TEST-MATRIX:42-44 均标“已关闭”；V9-2 capability、V8-1 hash 列对齐、V6-D1 repo/engine 拒绝标量均有代码/测试 |
| 计数一致性 | **PARTIAL** | RELEASE-READINESS:35 写 verify1278，当前 verify1279；RELEASE-READINESS:36 repo81/integration62 与当前一致；VERIFICATION-LOG:4 仍 v3.68/1278（当前3.70/1279）；TEST-MATRIX:3 v3.70 但结论仍“迭代20” |
**P3 现状**：V6-N1 PARTIAL（创建防重 + NPI fail-closed，无 DB UNIQUE）；V14-R1 PARTIAL（COUNT→INSERT 无唯一/锁）；V20-R1 PARTIAL（tamper-evident 无外部锚点、并发/尾删边界；FOR UPDATE 仅 MySQL 且未压测）；V9-2/V8-1/V6-D1 PASS（closed）。
**新 P0/P1**：无。**新 P2**：①V20-R1 未进入 RELEASE-READINESS 风险表，发布说明缺失；②MySQL FOR UPDATE/SQLite 并发行为无实测，未压测；③VERIFICATION-LOG/RELEASE-READINESS 版本/数量与当前 3.70/1279/81/62 不一致。
**发布前必须操作**：①DBA 备份后执行 131/132 或旧库 CLI；真实 MySQL 跑 healthcheck --json，并做双并发事件写入验证 FOR UPDATE 是否串行、SQLite BUSY 行为；②更新 RELEASE-READINESS 风险表加入 V20-R1（无外部锚点/并发分叉/尾删），并在 VERIFICATION-LOG/readiness 报告同步 v3.70/verify1279/repo81/integration62；③验证 readiness 32、SHA 表、V9-2/V8-1/V6-D1 关闭状态；④冻结 manifest 后复跑 verify/release-check（e2e 基线除外）；⑤secret 项目 PMO 复核、V14/V6-N1 数据治理。
**验证**：lint 4/0；excellence healthcheck-json8/readiness30/domain162/contract61/pages78/repository81/integration62/db-e2e7 全 PASS；`verify` 基线 PASS1279/0/0（追加本报告后 manifest SHA-256:1 待重刷）；i18n UI0/业务718；healthcheck 无库 SKIP（普通/--json 均 exit0）；VERSION/RELEASE 3.70。
**最终结论**：**GO-WITH-RISKS（无 P0/P1，条件 GO）**；healthcheck 链异常/覆盖/JSON、readiness 32、矩阵关闭状态已闭环；V20-R1 风险表/MySQL-SQLite 并发实测/文档计数仍未闭环，属 P2（发布前必须完成）；V6-N1/V14-R1/V20-R1 为 P3。若无法完成并发/风险表收口，应在发布说明明确接受 V20-R1 边界后再放行。
