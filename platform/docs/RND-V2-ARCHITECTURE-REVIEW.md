# 研发管理系统 v2 架构复核报告（企业级程序域）

> 审计人：arch-auditor（task-12，只读）· 最终快照 2026-12-07 12:38 CST（v2 文件最后 mtime 12:35:46；12:30-12:35 交付方补丁已复核：详情增职能表单/CSRF=4、i18n +3 短语、v1 页面微调）。
> 基线：platform v3.46.0（VERSION/CHANGELOG）；契约 docs/RND-ENTERPRISE-SYSTEM.md（203 行）、RND-INDUSTRY-LIFECYCLE.md（135）、RND-DISCIPLINE-MATRIX.md（124）。方法：通读代码 + php -l + 4 个 v2 测试 + v1 回归 + i18n-residual + storage/rnd-v2-audit-*.php 取证。
> 约束：未改业务代码；未连接数据库；未执行 DDL/DML/删除；仅写本报告与 storage 临时脚本。

## 0. 结论：**GO-WITH-RISKS**

v2 可运行且测试全绿：20 个受审 PHP lint 0 失败；v2 测试 143/82/49/22 PASS，v1 回归 113/60/36 PASS；4 行业×9 阶段×16 职能模板单源（engine 常量 === RndIndustryTemplates），16×9 交付物归位 0 违规；4 条新 GET 全 `rnd.view`、5 条新 POST 全部登录+CSRF+rnd.manage；128 迁移纯 CREATE TABLE IF NOT EXISTS；集成只读且既有系统 200 冒烟通过。**未发现 P0**（无鉴权绕过、无 SQL 注入/XSS 面、无破坏性迁移）。
但存在 3 个 P1：①服务端门禁决策不强制 gateReadiness（可跳过交付物/职能/签核直接批准）；②DB 模式程序 signals 恒 0 且 forProject 未接线（真实数据下门禁规则 5/健康度/集成面板失真）；③manifest 未刷新（v2 文件未登记、共享文件 SHA 过期），verify 的 manifest SHA-256 会 FAIL。修复/书面豁免后放行。

## 1. 分层与模板单源

- 模板单源：RndIndustryTemplates.php:19-35（4 行业/9 阶段/16 职能）、120-130（PHASE_DISCIPLINES）、143-298（72 通用+26 行业交付物）；RndProgramEngine.php:22-49 常量直接引用模板（静态 `engine_constants_reference_template=YES`）；仓储/页面数据均调 template()（PdoRndProgramRepository.php:450-479、RndProgramPageData.php:225-227），无第二份映射。
- 16×9 一致性：脚本扫描 4 行业×9 阶段全部交付物 discipline 均属于该阶段 PHASE_DISCIPLINES → violations=0；手机 SA「影像/显示效果评估报告」已按要求在 DVT（模板 :258；DVT 参与含 sa :125，PVT 不含 sa :126），复核通过。
- 引擎纯度：RndProgramEngine.php 无 PDO/fopen/curl/file_get_contents/rand（静态 0）；时间仅 normalizeNow() 缺省 date()（1531-1532）与 normalizeDateTime 归一（1676-1681），其余比较用注入 `$nowTs`（137）；异常统一中文 InvalidArgumentException。
- 页面取数：v1 `/rnd` 同时走 RndPageData::engine()（rnd.php:14-20）与 RndProgramPageData::engine()（rnd.php:23-39）；4 个 v2 页面只经 RndProgramPageData（静态 engine_entry 各 1 处真实调用）。
- 集成只读：RndIntegrationService.php 仅 COUNT/SELECT（写关键字=0），白名单 8 表（18-27）；实际列校验通过 sc_bom/sc_bom_line/sc_demand/sc_contract/sc_task(project_id,status)/sc_issue(state) 与既有 migration 一致；异常 catch→0+AppLog（102-112）。

## 2. 鉴权与可达性

- GET：Router.php:123-134 共 12 条 `/rnd*`，全部 `permission => 'rnd.view'`（脚本 12/12）；v2 新增 4 条 /rnd/programs、/rnd/programs/{id}、/rnd/disciplines、/rnd/integration（123-126、133-134）；路由层 3249-3271 未登录 302、无权限 403（rnd-v2-integration.php:196-203 实测 buyer 403/guest 302）。
- POST：Router.php:1255-1451 单分支覆盖 14 个 case（v1 9 + v2 5，脚本 count=5），统一 guard 登录 1257-1260（302）/CSRF hash_equals 1261-1265（403）/rnd.manage 1266-1270；未知 action 1443-1444；`return` 复用 safeInternalPath+`/rnd` 前缀（1271-1274，实测协议相对/绝对 URL/反斜杠/CRLF 均回退）。
- 演示写保护：1280-1282 未配置 DB 抛 RuntimeException；程序详情 4 个写表单均 CSRF（提交/决策 267-287、职能 311-326、交付物 346）；rnd-program-pages.php:180-181 断言 CSRF=4，:274-277 断言决策 POST 无 CSRF→403。
- 主菜单：CuiHeader.php:17 新增 nav.rnd（:49 对 active 前缀 rnd 高亮）；CuiSidebar.php:120-132 研发分组扩 10 项；nav.rnd/side.rnd_* 在 13 个 locale 均存在；子导航 rnd-program-tabs.php:9-43 按路径高亮。
- 角色：Rbac.php:15 rd=rnd.view+rnd.manage（v1 已有），v2 未扩大权限矩阵。

## 3. 领域正确性（阶段/门禁/签核/推进/健康）

- 9 阶段顺序：模板 :35 与 gateReadiness 前序规则（RndProgramEngine.php:416-426）一致；phases() 按 seq 排序（195-213）；demo 实测 seq=[1..9]；非法阶段/未知程序用例见 rnd-program-domain.php:359/367。
- 门禁五规则：前序 approved（416-426）、required 交付物 approved/released 且 waived→warning（428-441）、参与职能 review/approved/na（443-452）、签核（454-472）、signals open_blockers（474-478）；score=100-10b-5w（480），ready=blockers===[]（481-489）。SIGN_OFF_REQUIREMENTS（77-87）与契约一致（静态 `signoff_matches_contract=YES`）；demo 实测 P4 MP 缺 CA 阻断、P3 PVT EE in_progress+2 signals 阻断、P1 DVT 两个 required 交付物 review+DQA 缺失 70 分，规则生效。
- **P1-1 门禁决策绕过**：submit/decide 不调用 gateReadiness。engine withPhaseSubmit（952-1009）/withPhaseDecision（848-947）仅校验当前阶段/phase 状态 gate_review/程序未关闭；repo submitPhase（270-301）/decideGate（306-393）同样只校验 phase 状态；Router 1402-1418 原样透传 POST。实测 P4 MP readiness=false（缺 CA+1 blocker）仍 submit→decide approved；P1 DVT readiness=false 且零签核仍 approved（CLI 取证，见 §8）。
- 驳回重提：repo 驳回后 current_phase 不动（295-303 用例）、submit 重置 review pending（resetReview 481-493）；MP→EOL→closed 全流程用例 repo 310-319 PASS；非法提交/决策 engine/repo 均拒绝（runtime 实测 4 类均抛错）。
- **P2-1 日期边界回归**：phaseProgress 延期（380-381）、programHealth 过期（557、568-569）、dashboard（766）直接 `strtotime(date) < nowTs`，当天到期即算延期/逾期；实测 due=planned_end=today → delayed=true、health 85（-15）；v1 已修复的 23:59:59 自然日口径未复用。建议抽公共日期比较并补当日用例。
- 健康度/度量：programHealth（542-600）扣分与契约 §3.2 一致；metrics（607-673）键齐全（programs/active/by_industry/phase_distribution/gate_ready/gate_blocked/delayed/cert_pending/discipline_load/avg_health/eol）；dashboard（680-823）含 metrics/industries/phase_funnel/gate_queue/risks/recent_events；demo 实测 gate_ready=1/blocked=3、risks=6。
- 跨行业差异：汽车别名生效（INDUSTRY_PHASE_LABELS 64-71；实测「PVT/C 样」「DVT/B 样」）；product type 逐行业校验（templates 27-32、repo 56-63、engine 1133-1137）。

## 4. 数据层（128 迁移 / 仓储 / 事务 / SQL 安全）

- 128 迁移：6 张 `CREATE TABLE IF NOT EXISTS`（4/30/51/66/87/104），脚本校验 plain CREATE=0、DELETE/TRUNCATE/DROP/ALTER/FK/ON DELETE=0；utf8mb4_0900_ai_ci×6、DATETIME(3)×11、InnoDB×6，与平台既有 migration 一致（MySQL 8.0 兼容）。
- 仓储：34 处 prepare、无参数拼接/动态表名（脚本 0）；写路径只 touch sc_rnd_program* 六表；事务 helper（609-627）覆盖 createProgram（46-89：程序+9 阶段+phase×职能+交付物+9 review+事件，种子仅模板参与职能）、decideGate（306-393：review+phase+program+event）、updateDeliverable/updateDiscipline（223-264）；repo 事务回滚用例 PASS（rnd-program-repository.php 352+）。
- 一致性：测试 SQLite schema 与 128 迁移 6/6 表列集合 SAME（脚本比对）；索引/类型未复制，DDL 无测试实际执行（MySQL 侧仅部署暴露，P2 测试缺口）。
- 引用完整性（P2-4）：迁移按契约无 FK；createProgram 的 project_id 仅 optionalPositiveId（726-739）不做 sc_project 存在性校验，可建出指向不存在项目的程序 → 详情深链/forProject 为空；v1 的 assertReferenceInProject 模式未复用。
- 并发（P2-5）：decideGate 在事务外读 phase 状态（317-320）后进入事务更新，无 SELECT ... FOR UPDATE/二次校验；并发双决策可能后写覆盖、事件双写。建议事务内重读或条件更新。
- **P2-10 字段长度**：repo requireText（643-650）不截断，列有 VARCHAR(160/200/40)（128:7/71/77 等）；超长 POST 在 MySQL strict 下 PDOException（前端仅 maxlength）；SQL 注入面 0。

## 5. 集成（只读 / 程序↔项目 / 不侵入既有系统）

- 只读与真实 schema 对齐：RndIntegrationService.php:18-27 八表；overview 9 键（40-50）与 forProject 9 键（58-85）与契约一致；缺表/缺列 catch→0+AppLog（102-112）；v2 集成测试覆盖降级（rnd-v2-integration.php:81-105）。
- **P1-2 DB 模式 signals 恒 0**：RndProgramPageData.php:459-464 按 program 生成 signals 时 open_blockers=0/open_issues=0，未接 forProject 或 sc_issue/sc_task；而 demoSnapshot 显式给 blockers/issues（264-268）→ 真实数据下门禁规则 5、健康度 -15×blocker/-5(>10 issues)、dashboard open_blocker 风险永不触发，演示与生产口径不一致。
- **P2-6 集成面板口径**：程序详情「系统融合」卡片使用 overview 系统级计数（rnd-program-detail.php:362-386；PageData 482-495），卡片未标“系统级”；契约 §1.4/§5 要求程序详情展示 forProject 的 BOM/需求/合同/任务计数，`forProject` 在 app/views 0 引用；sc_issue 无 project_id（集成服务注释 :12、81-83），问题计数只能系统级，需 UI 明示。

## 6. 安全与测试缺口

- XSS：5 个 v2 页面 + 升级 rnd.php 静态 `raw_echo_var=0`，动态值均经 CuiHtml::e/Cui* 组件（CuiHtml.php:9-12 ENT_QUOTES）；矩阵/徽标/CuiButton attrs 均转义；href 统一 rawurlencode（rnd-programs.php:112、rnd.php:243/305）；无 XSS payload 用例（P2）。
- CSRF：v2 4 个写表单均 `Cui::csrfField()`（详情 267-287/311-326/346），服务端 hash_equals；v1 9 表单未受影响（回归 PASS）。
- 审计真实性（P2-7）：decide 的 reviewer 取 POST（Router 1413），signoff_qa/dqa/ca 仅看 checkbox（1408-1412），任意 rnd.manage 账号可代签 QA/DQA/CA、填写任意评审人；建议签核与角色/证据绑定，或至少分离操作者与签核人。
- 测试覆盖：domain 143（模板/门禁五规则/签核/驳回/推进/健康/度量/不可变，rnd-program-domain.php:294-580）、repo 82（种子/迁移/事务/事件/summary）、pages 49（渲染/矩阵/CSRF/导航/空态）、integration 22（集成计数/既有页面 200/v1 回归/鉴权）；**无“未就绪仍可 decide”反向用例、无 DB signals/项目关联用例、无当日到期用例** → P1-1/P1-2/P2-1 未被测试兜底。
- 既有系统保护：128 仅加法、集成只读、v1 测试 113/60/36 PASS、既有商业/物料页面 200 冒烟（rnd-v2-integration.php:121-129）。

## 7. 技术债 / i18n / 发布门禁

- P2-2 性能：RndProgramPageData::fromRepository 每程序 5 次查询（441-475）+ programs LIMIT 300（repo 104）→ 300 程序约 1,500 查询/页；rnd.php 同时建 v1+v2 引擎并重复 dashboard/programs/timeline，门禁队列再算 gateReadiness（rnd.php:23-39、218-255）；disciplines 页 16 职能 × 程序数 disciplineSummary（rnd-disciplines.php:51-85）；engine metrics/dashboard 每程序反复 gateReadiness/health/overdue（607-823）→ O(P²·D)，LIMIT300 截断同 v1 风险。
- P2-3 now 未注入：RndProgramPageData:39/46/54/63 均 `new RndProgramEngine(...)` 无 now；demoSnapshot 以 date('Y-m-d') 锚定（116）→ 页面随系统日期变化、回归快照不可复现（demo 测试只断言相对分布）。
- P2-8 i18n：13 locale、fallback en-US；v2 新增约 120 条 UI 短语写入 11 个非 en 短语文件（phrases/*.php 2998→3118 行）与 extra/en-US（998→1118 行），非中文语种抽查为英文回退（de-DE.php:3006+），zh-TW 亦然；i18n-residual：121 路由、UI 中文残留 0、业务/演示数据残留 397（P3）→ 门禁可过，但每页文案 ×12 维护成本线性，建议只保留偏离项、复用 fallback。
- P2-9 Router 膨胀：Router.php 5817 行（v1 5741 +76），v2 增加 4 路由（123-134）+5 case（1372-1442）；建议抽 RndProgramController 并复用统一 guard。
- **P1-3 发布门禁**：manifest.json mtime 11:33:15 早于 v2 交付（12:07-12:35），v2 文件在 manifest 全部缺失、Router/rnd.php/CuiHeader/CuiSidebar/i18n 等共享文件 SHA 不匹配（实测 in_manifest=NO / hash_match=False）→ verify.php 的 manifest SHA-256 会 FAIL。verify.php:499-516 已登记 v2 文件/测试/文档，run-domain-tests.php:10、release-check.php:312-314 已登记程序测试；只差 Lead 重刷 `php bin/snapshot.php` + 最终 verify/release-check（另 release-check 未登记 rnd-v2-integration，P3）。
- P3（不阻断）：①phase `locked` 从未使用（repo 种子仅 in_progress/not_started，459-465；rnd.php:440 文案“保持锁定”不准确）；②sc_rnd_program.health_score 仅种 0 且从不更新（128:14、repo 82）→ 死列；③文档漂移：DISCIPLINE-MATRIX §7（113-117）仍称手机 PVT SA 不一致并引用 :261/:126（现已移至模板 :258/DVT），INDUSTRY-LIFECYCLE:48 仍把影像评估列在 PVT；④rnd.php:378-380 同时渲染 v1+v2 两套导航（两个“驾驶舱”均高亮）；⑤新建表单产品形态跨行业混排（rnd-programs.php:144-152）→ 提交后才报错；⑥深链不存在返回 200 空态（rnd-program-pages.php:187-192）；⑦engine 52-87 与 repo 16-36 各一份状态枚举/标签；⑧`RndIntegrationService::ALLOWED_TABLES` 常量未被引用（18-27）；⑨demo/DB 形状差异：事件 id EV1 vs 自增、program_id string vs int（引擎 normalize 兼容）、health_score 演示计算/DB 0。

## 8. 验证记录（PHP 8.4.3；命令退出码均 0；未跑 verify，见 P1-3）

| 命令 | 结果 |
|---|---|
| `php -l` 20 个受审文件（v2 新增/升级/共享/v1 回归依赖） | 0 failure |
| `php tests/rnd-program-domain.php` | PASS 143 / FAIL 0 |
| `php tests/rnd-program-repository.php` | PASS 82 / FAIL 0（sqlite::memory:） |
| `php tests/rnd-program-pages.php` | PASS 49 / FAIL 0（含 CSRF=4 断言） |
| `php tests/rnd-v2-integration.php` | PASS 22 / FAIL 0 |
| v1 回归 `rnd-domain/rnd-repository/rnd-pages` | 113 / 60 / 36 PASS，0 FAIL |
| `php bin/i18n-residual.php` | 121 路由；UI 中文残留 0；业务/演示数据残留 397 |
| `php storage/rnd-v2-audit-static.php` | 模板归位 0 违规、12 GET/14 POST、迁移 6 表安全、schema 6/6、纯度 |
| `php storage/rnd-v2-audit-runtime.php` | 门禁规则/绕过实证/日期边界/不可变/矩阵 na=57（16×9） |
| `php storage/rnd-v2-audit-i18n-docs.php` | 短语 +120 行/文件、文档 §7 漂移、模板 phone SA 行 258 |

集成：VERSION=3.46.0；CHANGELOG v2 条目；verify.php:499-516 与 classes:914 登记 v2；run-domain-tests:10 注册；manifest 待重刷（P1-3）；临时脚本仅 storage/rnd-v2-audit-*.php。

## 9. 修复项（按优先级）

**P0**：无。

**P1（本迭代修复或书面豁免）**
1. 门禁决策强制（engine 848-1009、repo 270-393、Router 1402-1418）：decide 前必须 gateReadiness ready 或显式 override 标记+理由；校验 SIGN_OFF_REQUIREMENTS 必需签核（engine 77-87）；补“未就绪不可批准/必须 override”反向用例。
2. DB 数据链路（PageData 441-475、IntegrationService 58-85）：signals 接真实 open_blockers/open_issues（项目→BOM/任务/问题聚合），无项目/无 issue 关联时显式降级并在 UI 标注口径；程序详情系统融合面板改用 forProject（或明示“系统级”）。
3. 发布门禁（manifest.json + verify.php）：重刷 `php bin/snapshot.php`，确认 0 SHA 失配/缺失，再跑 verify/release-check 0 FAIL；评估把 rnd-v2-integration 纳入 release-check。

**P2（下迭代前）** 4. 日期自然日边界（engine 380-381/557/568-569/766）；5. 并发门禁（repo 317-320）；6. 集成面板项目级口径与 forProject 接线（detail 362-386、PageData 482-495）；7. 审计真实性（Router 1408-1413）；8. 性能（PageData 441-475、rnd.php 23-39、disciplines 51-85、engine 607-823、repo 104）；9. now 注入（PageData 39/46/54/63）；10. 字段长度（repo 643-650 vs 128:7/71/77）；11. i18n 短语维护（phrases +120×12）；12. Router 拆分（Router 123-134/1372-1442）；13. 测试缺口（未就绪决策/DB signals/项目关联/当日边界/XSS payload）。

**P3**：见 §7 末 ①-⑨。

## 10. Lead 收口（2026-12-07 12:45）

| 项 | 处理 | 证据 |
|---|---|---|
| P1-1 门禁决策强制 | 已修：`RndProgramEngine::withPhaseDecision` 在 approved 前调用 `gateReadiness(...signoffs)`，未就绪抛 `InvalidArgumentException`；`gateReadiness` 新增 `$signoffOverride` 支持本次提交签核；Router `/rnd/programs/decide` 在写库前再做一次就绪校验并返回阻断原因 | `RndProgramEngine` approved 分支；`Router` decide case；`rnd-program-domain` 新增「门禁未就绪时禁止批准」；SQLite E2E 验证未就绪批准被拒且 current_phase 不推进 |
| P1-2 DB signals/项目级融合 | 已修：`RndIntegrationService::signalsForProject()` 接 sc_issue 项目来源；`RndProgramPageData::fromRepository` 写入真实 signals；程序详情融合面板改用 `integrationForProject()`（项目级计数，缺列时兼容降级系统级） | 服务方法；PageData signals；`rnd-program-detail` 融合面板 |
| P1-3 发布门禁 | 已处理：`bin/snapshot.php` 重刷 manifest/RELEASE，`bin/verify.php` 0 FAIL；`rnd-v2-integration` 已纳入 release-check | 最终 verify/release-check 输出 |
| P2-4 日期自然日边界 | 已修：planned_end/due_date 按 23:59:59 比较 | `RndProgramEngine` 4 处 |
| P3 V-3 职能更新 UI | 已补：程序详情新增「职能状态更新」表单（POST `/rnd/programs/discipline`，CSRF） | `rnd-program-detail.php`；页面测试断言 4 个写表单 |

收口后实测：`rnd-program-domain` **144 PASS**、`rnd-program-repository` **82 PASS**、`rnd-program-pages` **49 PASS**、`rnd-v2-integration` **22 PASS**、`rndi18n` UI 残留 **0**；SQLite DB 模式 E2E **19 PASS**（含门禁强制）。
