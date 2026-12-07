# 研发管理系统 v2.1 架构复核报告（ODM Final Item 闭环）

> 审计人：arch-auditor（task-18，只读）· 最终快照 2026-12-07 15:12 CST（业务代码最后 mtime 15:02:57；QA Final Item 测试
> 15:08-15:09 落盘并已注册 verify/release-check；manifest 仍为 14:41:31）。基线 platform v3.47.0（VERSION/CHANGELOG）。
> 方法：通读代码 + php -l + 全部 rnd/v2.1 测试 + i18n-residual + storage/rnd-v21-audit-{static,runtime,auth}.php 只读取证。
> 约束：未改业务代码；未连接数据库；未执行 DDL/DML/删除；仅写本报告与 storage 临时脚本。

## 0. 结论：**GO-WITH-RISKS**

v2.1 闭环可运行、测试全绿：13 个受审 PHP lint 0 失败；Final Item 新增测试 46+36 PASS，既有 domain 207 / repo 112 / pages 49 /
integration 22 / v1 113/60/36 PASS；laptop 18 条（DVT4/PVT8/MP6）种子、16 职能映射、129 迁移安全、DVT/PVT/MP 门禁叠加与
verified/waived 证据规则均验证通过。**未发现 P0**（无鉴权绕过、无 SQL 注入/XSS 面、无破坏性迁移）。但存在 4 个 P1：
①Final Item 状态机仅在引擎实现，HTTP 写路径经仓储可跳过/回退终态；②健康度与驾驶舱“门禁阻断”KPI 采用全阶段口径（新建程序即
10 分 risk、demo avg_health 30 vs v2 85、阻断 44 vs 当前阶段 6）且文案误标当前阶段；③129 无存量程序回填、createProgram 强依赖
129（未迁移库创建程序失败/页面回退 demo）；④manifest 未刷新（129/新页面缺失、共享文件 SHA 过期），verify 的 manifest SHA 会 FAIL。

## 1. 数据模型与迁移（安全、种子、模板）

- 129 迁移：1 张 `CREATE TABLE IF NOT EXISTS`（129:4-28），脚本校验 plain CREATE=0、DELETE/TRUNCATE/DROP/ALTER/FK/ON DELETE=0；
  InnoDB/utf8mb4_0900_ai_ci、19 列、UNIQUE(program_id,stage,item_no) + (stage,status) + (owner_discipline,status) 覆盖契约（25-27）；
  测试 SQLite schema 同为 19 列（tests/rnd-program-repository.php:127-147，静态脚本原始 23 行含 4 行索引声明）。
- laptop 种子：模板 FINAL_ITEMS_LAPTOP 恰 18 条、stage 4/8/6（templates:322-340；静态 `laptop_18_4_8_6=YES`）；其余行业 phone 18
  （5/7/6）、automotive 18（5/7/6）、appliance 15（4/5/6）；owner_discipline 全部 ∈16 职能、stage ∈{dvt,pvt,mp}、item_no 唯一、
  is_block_gate 全 1（静态 0 违规）；类型/证据映射齐全（FINAL_ITEM_TYPES:301-311、repo EVIDENCE_TYPE_BY_ITEM_TYPE:35-45）。
- 种子写入：createProgram（repo:71）同一事务（repo:809）内 seedProgram（622）执行 Final Item INSERT（630、652-660），
  repo 测试“种入 18 条/DVT4-PVT8-MP6/NO.1-18/证据类型映射” 112 PASS；事务回滚用例 PASS。
- **P1-3 存量/依赖风险**：129 只有建表、无任何数据回填（脚本 migration_has_data_backfill=NO；repo 无 backfill/seed 方法），
  v2 已建程序不会自动拥有 Final Item → 其 DVT/PVT/MP 门禁叠加规则静默失效、`/rnd/final-items` 无清单、详情页甚至提示
  “本行业模板暂无 Final Design Item”（detail:515-516，误导）。反向依赖：未应用 129 时 seed 的 INSERT(630) 在事务内抛错 →
  createProgram 整单回滚且用户只见通用错误；PageData 的 `$repo->finalItems()`（PageData:735）抛错 → engine() catch(:48) 回退
  demo_error → 全部 /rnd 页面显示演示数据，Router 审批因 source!=database 被拒（Router:1414-1416）。需 backfill CLI + 迁移预检/
  功能开关 + 明确错误提示。

## 2. 领域正确性（状态机/证据/豁免/门禁/评分/健康度）

- Final Item 状态机（引擎）：FINAL_ITEM_TRANSITIONS（engine:113-119）not_started→in_progress→ready→verified，任意未终态可 waived，
  verified/waived 终态；withFinalItemStatus（engine:1446-1501）证据/豁免强校验、事件、不可变。实测非法跨状态/缺证据/缺豁免说明/
  回退 verified 均 InvalidArgumentException；合法链与 waived warning（score 25）正常；原实例不变（runtime §D）。
- 门禁叠加：engine gateReadiness 对 dvt/pvt/mp 追加 Final Item 阻断（engine:694-709，waived 计 warning、-10/-5 计分:711）；
  withPhaseDecision 批准前强制 gateReadiness（engine:1222-1228）；Router 亦在 decide 前校验 engine+DB source（Router:1403-1437）。
  实测：program1 DVT 门禁 70 分且 blocker 含 Final Item「Layout design」；program2 EVT 可正常批准；未闭环批准被拒并列出 blockers。
- **P1-1 状态机写路径不一致/可绕过**：engine 状态机仅被测试/引擎调用，Router final-item 直接调 repo `updateFinalItem`
  （Router:1462-1475；静态 `updateFinalItem_via_engine=NO`），而 repo 只校验状态枚举/证据/豁免，不做迁移合法性（repo:330-361；
  `repo_state_machine=NO`）；详情页状态下拉暴露全部 5 态（detail:572-576），正常 UI 即可 verified→in_progress 或
  not_started→verified（带证据）。delivery repo 测试反而断言“回退非终态清除 verified_at”（tests/rnd-program-repository.php:361-365），
  与 engine 终态（domain 测试:1345-1346 断言回退拒绝）及文档“verified/waived 为终态”（RND-DATA-MODEL-ODM:38）自相矛盾；
  QA integration 仅断言引擎层终态（rnd-final-items-integration.php:193）。需把状态机策略下沉为共享 policy 并在 repo/HTTP 执行。
- **P1-2 健康度/阻断 KPI 口径（全阶段 vs 当前阶段）**：programHealth 对“全部未到阶段”的 is_block_gate 未终态项每项 -5
  （engine:825-847），runtime 实测 demo avg_health=30（v2 为 85）、新建立项程序健康 10/risk（18 条 not_started）、程序 1/2/3
  健康 25/0/20；metrics.final_items_blocking 全阶段统计（engine:914-940）。`/rnd` KPI“门禁阻断”取全阶段 44（rnd.php:524），
  而同节标题称“统计 DVT/PVT/MP 当前阶段”（rnd.php:560），当前阶段实际仅 6（runtime §F）→ 指标不可信。`/rnd/final-items`
  看板自身口径正确（当前阶段阻断/未闭环全部阶段分列，final-items:103-108），应统一：健康度仅计当前/已到达阶段与逾期项，
  驾驶舱 KPI 标注全阶段或改用当前阶段口径。
- 驳回重提/推进/MP→EOL：domain 用例 1312-1322 覆盖“未闭环禁止批准、可驳回、闭环后推进”，repo 112 PASS；未发现回归。
- 摘要/度量：finalItemSummary（engine:413-483）键与 repo（368+）对齐；完成率=verified/total（忽略 waived，P3）；度量
  final_items_* 六键（914-965）与 dashboard final_items 概览（1141-1168）一致；dashboard 风险按当前阶段阻断 + 全阶段逾期（1107-1134）。

## 3. 鉴权与安全（实测）

- GET：Router:135 `/rnd/final-items` permission=rnd.view；全部 /rnd GET 13 条全 rnd.view（静态 13/13）。实测 guest→302 空体、
  buyer→403「没有权限」、rd→200（storage/rnd-v21-audit-auth.php）。
- POST：/rnd/* 单分支（Router:1256-1283）统一 登录 302 / CSRF hash_equals 403 / rnd.manage / 演示写保护；
  final-item case 1462-1475；POST 总数 15（v2.1 +1）。实测 final-item 无 CSRF→403；带 CSRF 演示模式→302+「需要配置数据库」；
  buyer 被权限拒绝（QA pages 351）。
- CSRF/XSS：详情页 5 个写表单（submit/decide/discipline/deliverable/final-item）均 CSRF（detail:555-581；QA pages:255-257 断言 5）；
  Final Items 看板只读、筛选四参数白名单（final-items:28-43），静态 raw_echo=0、全部 CuiHtml::e；注入/转义面未发现缺口。
- SQL 注入：repo Final Item 查询/更新全预处理（296-310、349-351），无参数拼接/动态表名；看板 GET 过滤白名单；无越权写他人程序
  （updateFinalItem 以 program_id+item_id 双条件，repo:350 / fetchFinalItem:318）。
- 筛选回退：非法 stage/status/discipline 安全回退；实测 `stage=evt` 不选中、无致命错误。

## 4. 集成（BOM/FT/CA/文件/问题 signals）

- signals：RndIntegrationService::signalsForProject（IntegrationService:105-121）按 sc_issue.source_ref_type='project' 统计
  open_issues/open_blockers；PageData fromRepository 注入 signals（PageData:740-744），修复 v2 的“DB signals 恒 0”；QA integration
  测试 72-107 验证计数/隔离/缺表降级。门禁叠加后 engine 阻断项含“存在 N 个未关闭阻断问题”（runtime §C/§E）。
- 程序↔项目：详情系统融合改用 integrationForProject（detail:586；PageData:763-776），BOM/需求/合同/任务/问题按 project_id 取数
  （v2 P2 已修）；物料主数据仍系统级（detail:606，可接受但需标注）。
- **P2-1 证据映射仅文档**：integration 页 ODM 映射表（168-224）声明 BOM→sc_bom、FT→厂测、Cert→CA、固件/驱动/OS/APP→sc_file、
  issue→signals，但 repo updateFinalItem 只要求 evidence 非空（repo:338-344），不校验 evidence_type/跨系统一致性；集成服务
  未读取 sc_file（IntegrationService 8 表白名单 18-27），页面“四类 BOM final 才允许 verified”（integration:173）无代码约束。
- P3：sc_issue 若未使用 source_ref_type='project' 约定，signals 静默为 0（signalsForProject catch→0，149-153）；ALLOWED_TABLES
  常量仍未引用（18-27）。

## 5. 技术债 / 测试 / i18n / 发布门禁

- P2-2 性能：PageData fromRepository 每程序 6 次仓储查询（phases/disciplines/deliverables/reviews/finalItems/events，
  PageData:730-737）+ signalsForProject 2 次 issue 计数（742）≈8 查询/程序，programs LIMIT300；`/rnd` 驾驶舱再扫描最多 30 个
  程序逐条 finalItems（rnd.php:156-166）；detail/final-items 页重复建引擎，属既有 N+1 放大。
- P2-3 时间不注入：pageResult 构造引擎未传 now（PageData:71-81），demoSnapshot 以 date('Y-m-d') 锚定 → 健康度/逾期/延迟随系统
  日期变化，回归不可复现；建议 engine(?now) 统一。
- P2-4 测试缺口：QA Final Item 测试 46+36 已覆盖看板/详情/CSRF/映射/信号/迁移静态，但无“HTTP 非法状态回退/跳过”用例（demo 模式
  在 DB 前被拦）、无 129 缺失/存量回填用例、无健康度/KPI 口径用例（关键词 health=0）；delivery repo 测试 361-365 反而固化回退。
- P2-5 i18n：13 locale、fallback en-US；v2.1 新增约 36 条 UI 短语写入 11 个非 en 短语文件（phrases 3118→3154 行）与 extra/en-US
  （1118→1154 行），非中文抽查为英文回退（de-DE.php:3118+）；子导航标签“Final Items”为硬编码英文（rnd-program-tabs.php:34），
  i18n-residual：122 路由、UI 中文残留 0、业务/演示数据残留 428（P3）——门禁可过，但非英文语种显示英文回退。
- P2-6 Router 膨胀：Router.php 5851 行（v2 5817 +34），v2.1 +1 GET +1 POST；建议抽 RndProgramController 与共享 gate/final-item policy。
- **P1-4 发布门禁**：manifest.json mtime 14:41:31 早于 v2.1 交付（14:55-15:09）：`129_rnd_final_item.sql`、`views/pages/rnd-final-items.php`
  在 manifest 中 MISSING，RndProgramEngine/RndIndustryTemplates/PdoRndProgramRepository/Router SHA 不匹配 → verify.php 的
  manifest SHA-256 会 FAIL。verify.php 已登记 129/新页/新测试/路由（508/513/521-522/1057），release-check.php 已登记 316-317；
  只差 Lead 重刷 `php bin/snapshot.php` + 最终 verify/release-check（本次未跑 verify 以免与 manifest 过期冲突）。
- P3：①文档 phone 分布写 5/6/7，模板实为 5/7/6（RND-DATA-MODEL-ODM:36）；②PageData summarizeFinalItems 的 by_stage/by_discipline
  为计数、engine 为嵌套结构（PageData:639-687 vs engine:413-483，doc:61 却称“完全对齐”）；③完成率忽略 waived（engine:481、
  final-items:105）→ 有豁免时永远 <100%；④`final_items_overdue` 实际不可达：种子 due_date 恒 null（repo:654-658）、updateFinalItem
  无 due_date 参数（repo:330）、详情表单无截止输入（detail:577-579），逾期 KPI 恒 0（文档 data-model:61 承诺逾期）；
  ⑤旧程序详情空清单文案误报（detail:516，见 P1-3）；⑥rnd.php final KPI 在旧引擎兜底口径不同（rnd.php:195-200）；
  ⑦`finalItemSummary` overdue 23:59:59 口径 engine/repo 一致，PageData 用字符串 <today 等价（P3 备注）。

## 6. 验证记录（PHP 8.4.3；命令退出码均 0；未跑 verify，见 P1-4）

| 命令 | 结果 |
|---|---|
| `php -l` 13 个受审 PHP（v2.1 新增/修改/共享） | 0 failure |
| `php tests/rnd-final-items-pages.php` | PASS 46 / FAIL 0 |
| `php tests/rnd-final-items-integration.php` | PASS 36 / FAIL 0 |
| `php tests/rnd-program-domain.php` | PASS 207 / FAIL 0（含 Final Item 门禁/状态机/摘要） |
| `php tests/rnd-program-repository.php` | PASS 112 / FAIL 0（含种子/129/更新/摘要，含 361-365 回退断言） |
| `php tests/rnd-program-pages.php` / `rnd-v2-integration.php` | 49 / 22 PASS |
| v1 回归 `rnd-domain/rnd-repository/rnd-pages` | 113 / 60 / 36 PASS |
| `php bin/i18n-residual.php` | 122 路由；UI 中文残留 0；业务/演示数据残留 428 |
| `php storage/rnd-v21-audit-static.php` | 模板 18/4-8-6、129 安全/列对齐、13 GET/15 POST+guard、状态机路径、manifest |
| `php storage/rnd-v21-audit-runtime.php` | 门禁叠加/状态机/决策强制/健康度 30/新建 10/KPI 44 vs 6/摘要 |
| `php storage/rnd-v21-audit-auth.php` | guest 302、buyer 403、rd 200、CSRF 403、演示写保护、筛选回退 |

集成：VERSION=3.47.0；CHANGELOG 3.47.0 ODM 条目；verify.php 文件/路由/测试与 release-check 已登记；manifest 待重刷（P1-4）。

## 7. 修复项（按优先级）

**P0**：无。

**P1（本迭代修复或书面豁免）**
1. Final Item 状态机统一（engine:113-119/1446-1501、repo:330-361、Router:1462-1475、UI detail:572-576）：HTTP/仓储必须执行
   与引擎一致的状态机（共享 policy 或 repo 内校验），禁止终态回退/跳级；修正 repo 测试 361-365 与文档 38-40 矛盾；
   补“HTTP 非法迁移被拒”用例。
2. 健康度/KPI 口径（engine:825-847/914-965、rnd.php:524/560）：健康度仅对当前/已到达阶段阻断项与逾期项扣分（或按阶段
   权重），驾驶舱“门禁阻断”改为当前阶段口径或明确标注全阶段；补健康度/KPI 口径用例。
3. 129 存量回填与依赖（migration:1-28、repo:652-660/630、PageData:735/48、Router:1414-1416）：提供 backfill CLI/迁移脚本；
   启动/创建前检测 sc_rnd_final_item 是否存在并给出可操作错误；旧程序空清单文案修正；评估 feature flag/降级。
4. 发布门禁（manifest.json + verify.php）：重刷 `php bin/snapshot.php`，确认 129/新页/共享文件 0 SHA 失配、0 缺失，
   再跑 verify/release-check 0 FAIL。

**P2（下迭代前）** 1. 证据↔BOM/FT/CA/sc_file 映射校验（repo:338-344、integration:168-224）；2. 审计真实性（owner/evidence/
reviewer 自由文本、签核复选框无角色绑定：detail:577-579、Router:1407-1432）；3. repo decideGate/updateFinalItem 直调无引擎校验与
Router 预检在事务外的竞态（repo:478-506、Router:1417-1427）；4. 深链参数 `program=` vs `program_id` 不一致（rnd.php:217、
integration:274、final-items:28）；5. N+1/性能（PageData:710-756、rnd.php:156-166、LIMIT300）；6. now 注入（PageData:71-81）；
7. 测试缺口（HTTP 状态机/129 缺失回填/健康度 KPI）；8. i18n 英文回退与“Final Items”硬编码（tabs:34）；9. Router 5851 行拆分
（Router 全量、final-item:1462-1475）；10. `final_items_overdue` 不可达（repo:654-658/330、detail:577-579）。

**P3**：见 §5 末 ①-⑦。

## 8. Lead 收口（2026-12-07 15:22）

| 项 | 处理 | 证据 |
|---|---|---|
| P1-1 状态机统一 | 已修：Router `/rnd/programs/final-item` 写库前调用 `RndProgramEngine::withFinalItemStatus`，统一校验迁移/证据/豁免；合法链 in_progress→ready→verified 通过，非法跃迁/缺证据/终态回退被拒且状态不变 | `Router` final-item case；E2E 14 PASS 含 4 条状态机用例 |
| P1-2 健康度/KPI 口径 | 已修：健康度仅对当前阶段 Final Item 阻断 + 全阶段逾期扣分；新增 `final_items_blocking_current`，`/rnd` KPI 改当前阶段口径并标注全阶段未闭环 | `RndProgramEngine` health/metrics/dashboard；`rnd.php` KPI；domain 208 PASS |
| P1-3 存量回填/依赖 | 已修：新增 `bin/backfill-rnd-final-items.php` + `backfillFinalItems()`（幂等、仅 INSERT、事务）；129 缺表时 PageData `finalItems` 降级为空清单不 500；文档补充部署顺序/回填说明 | CLI/仓储/PageData；repo 112 PASS；E2E 回填幂等 |
| P1-4 发布门禁 | 已处理：129/新页/测试/CLI 已登记 verify/release-check，最终重刷 manifest/RELEASE 后复跑 verify 0 FAIL | 最终 verify/release-check 输出 |
| P2-4 深链参数 | 已修：`/rnd/final-items` 同时接受 `program_id` 与 `program` | `rnd-final-items.php` filter；E2E 深链 PASS |

收口后实测：domain **208**、repo **112**、pages **49**、v2 integration **22**、v2.1 QA pages **46**、integration **36**、v1 113/60/36；i18n UI 残留 0；SQLite E2E **14 PASS**。P2 其余项（审计真实性、N+1、i18n 英文回退、Router 拆分、overdue 可维护性）保留为下迭代技术债。
