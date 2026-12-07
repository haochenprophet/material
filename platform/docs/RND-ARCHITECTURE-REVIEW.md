# 研发管理系统 v1 架构复核报告

> 审计人：arch-auditor（task-6，只读）· 审计快照：2026-12-07 11:29 CST（文件最后 mtime 11:28:40）；11:26-11:28 Lead 收口修复已复核，11:32 确认将重刷 manifest+最终 verify（§9）。
> 基线：platform v3.45.0（VERSION）；范围见 docs/RND-MANAGEMENT-SYSTEM.md 与 task-6。
> 方法：通读代码 + php -l + 3 个 rnd 测试 + i18n-residual + 静态/运行时只读取证（storage/rnd-audit-*.php）。
> 约束遵守：未改业务代码，未连接 MySQL，未执行任何 DDL/DML/删除。

## 0. 结论：**GO-WITH-RISKS → 修复复核后 GO（条件：manifest 重刷 + verify 0 FAIL）**

v1 纵向切片完整、可运行：20 个受审 PHP 全部 lint 通过；领域 113 PASS、仓储 60 PASS、页面/路由 36 PASS；
8 条 GET 全部 `rnd.view`、9 条 POST 全部“登录+CSRF+rnd.manage+演示写保护”；引擎纯数组且不可变；仓储全预处理；
127 迁移纯加法。未发现 P0（无鉴权绕过、无 SQL 注入、无 XSS 面、无破坏性迁移）。
初稿 3 个 P1（跨项目发布阻断、演示回退误报、引用完整性）+ 日期边界/actor 已由 Lead 收口修复并通过复核（§9）；剩余为 P2/P3。发布前唯一硬门槛：manifest 重刷（15 SHA 过期 + 新组件未登记）+ verify 0 FAIL。

## 1. 分层与内聚

- 页面→`RndPageData::engine()` 单入口：8 页均只调用一次（rnd.php:10、rnd-projects.php:11、
  rnd-project-detail.php:10、rnd-requirements.php:12、rnd-defects.php:12、rnd-iterations.php:12、
  rnd-releases.php:12、rnd-metrics.php:12）；无页面 new 仓储/直读 DB（`new PdoRndRepository` 仅 RndPageData.php:20）。
- 引擎纯数组：无 PDO/fopen/curl/rand；系统时间仅 `normalizeNow()` 缺省 `date()`（1628-1642）与
  `normalizeDateTime` 的 `strtotime`（1726-1744）；其余比较全用注入的 `$nowTs`（174）；异常全为
  `InvalidArgumentException`（静态 grep 全量）。
- 仓储全预处理：无用户数据拼接 SQL；动态位置仅内部常量表名/列名（PdoRndRepository.php:449、483）与固定
  WHERE 片段（159、209），参数全 `?`；`summary()` 聚合 SQL 静态（389-402）；LIMIT 用 `bindValue(PARAM_INT)`（362-379）。
- 越界取数：RndPageData.php:38-49 把仓储各 `LIMIT 300` 列表拼成引擎快照，页面再按需二次取数（见 P2-3/6）。

## 2. 鉴权与可达性（脚本实测 + 代码证据）

- GET：Router.php:123-130 共 8 条 `/rnd*` 路由，`permission` 全为 `rnd.view`（脚本 count=8 全通过）；
  路由层 3249-3271：未登录 302 `/login?next=`，已登录无权限 403+`CuiPage error`（实测 buyer GET /rnd → 403）。
- POST：分支 1251-1375；9 个 case（1281-1368，脚本 count=9）在统一 guard 之后：登录 1253-1256（302）、
  CSRF `hash_equals` 1257-1261（403）、`rnd.manage` 1262-1266；未知 action default 1367-1368 抛错+flash，
  不会 200 静默写入；分支位于 GET 路由循环（3249）之前，无其它 POST 分支（仅 /demands 前缀）截获。
- 演示写保护：1276-1278 未配置 DB 直接 `RuntimeException`；实测 rd 合法 CSRF POST → 302 +
  flash「研发数据写入需要配置数据库（当前为演示模式）」。
- 实测（storage/rnd-audit-auth.php）：guest GET /rnd→302 空体；buyer→403「没有权限」；rd→200；
  rd 无 CSRF POST→403；缺失项目 `/rnd/projects/999999`→200+CuiEmpty（非 404，见 P3）。
- `return` 参数：1267-1270 `Cui::safeInternalPath`+`/rnd` 前缀；实测 `//evil`、`https://`、反斜杠、CRLF 均回退 /rnd；
  `/rnd/../admin/x` 原样通过（同源路径，非开放重定向；P3 建议把前缀判断改为 `/rnd` 或 `/rnd/` 边界）。
- 角色：Rbac.php:15 `rd`=rnd.view+rnd.manage；Auth.php:19 `rd@demo`；tests/auth.php:62-63 期望角色 6，与实现一致；
  CuiLayout.php:122 已将 /rnd 标记 noindex,nofollow。

## 3. 可靠性 / 安全

- 不可变：with* 先 clone 再改数组（340-428，PHP 数组值语义）；实测迁移后原实例 R5 仍 draft、克隆为 review、
  原时间线 5→克隆 6、自动事件 actor/action 正确；非法迁移抛 `InvalidArgumentException`（实测 draft→released）。
- 就绪度：实测 REL1 ready=true/score=100，REL2/REL3 ready=false；R4 readiness=true；P1 开发门 approved 但
  blocker D1 未关闭→ready=false，符合契约第 4.4/4.5 节。缺陷范围已限定同项目（560-567）：实测 RELY(项目1,
  v9.9.9) 不再被项目2 的 DX 阻断（ready=true），REL1/2/3 结果不变。
- 日期边界（已修复）：planned/due/target 均按自然日 `23:59:59` 比较（580-583、697、708、806、1538）；
  实测 now=2026-12-07 10:00、due=2026-12-07 → overdue_requirements=0。
- XSS：8 页 `raw_echo_var=0`，动态值全部经 `CuiHtml::e`/Cui* 组件（CuiHtml.php:9-12，ENT_QUOTES|ENT_SUBSTITUTE）；
  rnd-tabs.php:33 对标签 `CuiHtml::e`，项目链接 `rawurlencode`。无自动化 XSS 回归用例（测试缺口，P3）。
- CSRF：9 个写表单全部 `Cui::csrfField()`（脚本合计 9），服务端 `hash_equals`；伪造/缺失实测 403。
- SQL 注入面：仓储零参数拼接；列表过滤走固定 SQL 片段+绑定参数；页面 GET 过滤值先过白名单（rnd-requirements.php:36-46）。
- 事件日志：7 类写路径均追加 `sc_rnd_event`（create*、applyTransition、reviewGate）；repo actor 缺省已统一为
  `'系统'`（633-636，与引擎 1644-1651 一致）；但 UPDATE/INSERT 与事件 INSERT 仍无事务（0 处 beginTransaction；
  430-461、463-474）→ 异常时审计事件可能缺失（P2-2）。

## 4. 数据与迁移

- 127 迁移：7 个 `CREATE TABLE IF NOT EXISTS`（4/24/47/68/86/104/118），脚本校验无
  DELETE/TRUNCATE/DROP/ALTER/FOREIGN KEY/ON DELETE；无外键级联、无删除，与契约第 3 节一致。
- MySQL 8.0 兼容：`DATETIME(3)`×14、`DECIMAL(6,1)`×3、`utf8mb4_0900_ai_ci`×7、`ENGINE=InnoDB`×7；
  平台 104 个建表 SQL 中 102 个使用同 collation，属平台既有约定，无额外 8.0-only 语法（无函数索引/CHECK）。
- SQLite 测试 schema 与 migration 漂移：7 表列集合逐一 SAME（13/15/14/12/12/8/8）；但索引/列类型未复制
  （SQLite 用 TEXT/REAL），migration DDL 无任何测试实际执行，MySQL 侧正确性只能靠部署暴露（P2 测试缺口）。
- 引用完整性（已收口）：迁移按契约无 FK；repo `assertReferenceInProject`（642-659）在 createRequirement（130-131）
  与 createDefect（182）写前校验引用存在且同项目；引擎加载仍严格校验（1208/1212、1263）→ 手工脏数据仍会触发
  整域回退，读侧容错/告警归属 P2-4。

## 5. 技术债与风险

- P1-2（已修复）：RndPageData.php:18-33 现输出 source=database|demo_empty|demo_error|demo_not_configured，
  新组件 views/components/rnd-demo-banner.php:10-18 按 source 显示「未配置 / 暂无数据 / 查询失败已回退」；
  8 页改为 require 该组件（rnd.php:103、projects:87、detail:69/251、requirements:118、defects:105、
  iterations:100、releases:105、metrics:155）。残余 P2：demo_error 仍回退演示数据（有提示+AppLog），
  Router 写保护只判 `Database::configured()`（1276-1278），degraded 时写入仍会尝试落库。
- P2-1 重复取数/计算：rnd.php:12-15 取 dashboard 后又 projects()/timeline()，且 156-171 重新算 gateReadiness
  （dashboard 932-944 已算）；metrics.php:18-21/94-111 重复 metrics+逐发布 readiness+dashboard；
  detail:149-153/157-161/170-193 重复 iterations/releases/gateReadiness/releaseReadiness（脚本 engine_calls=14）。
  引擎 `metrics()` 对每 release 调 releaseReadiness（836-840），dashboard 再叠加，页面级 O(P×Q×D)（演示数据无感）。
- P2-3 LIMIT 300 截断：repo 列表均 `LIMIT 300`（99/159/209/255/296/352），RndPageData:38-49 快照即页面
  metrics/dashboard 数据源；>300 行后 KPI/健康度失真、老项目深链不可达；`summary()`（386-417，全表计数）未被页面使用。
- P2-5 常量化重复：状态机常量 engine 20-111 与 repo 17-63 各一份、无一致性测试；页面另有状态标签 map
  （iterations/releases/detail/rnd 页内），漂移面大。
- P2-6 页面时间不确定：RndPageData:23/25/30/32 构造引擎未注入 now，页面 overdue/health/readiness 随系统时间变化，
  回归快照不可复现；建议 `engine(?string $now)`。
- P2-7 字段长度：repo `requireText` 不截断（519-526），列有 VARCHAR(160/200/40)（migration:7/28/90）；
  仅前端 maxlength 防护，超长 POST 在 MySQL strict 下会 PDOException。
- P2-8 i18n：13 个 locale、fallback en-US；RND 新增 98 条短语被复制进 11 个非 zh-CN 的 locale 短语文件
  （phrases/*.php:2900-2997，98/98 英文回退，含 zh-TW；phrases/extra/en-US.php:900-997）；
  `php bin/i18n-residual.php`：117 路由、UI 中文残留 0、业务/演示数据残留 274（P3）→ 可运行，但每页文案需同步
  12 份短语文件，维护成本线性增长，建议只在 locale 文件保留偏离项、缺省复用 en-US fallback。
- P2-9 Router 膨胀：Router.php 5741 行 / 317,735 字符单文件；RND 新增 8 路由（123-130）+125 行 POST switch
  （1251-1375）；建议抽 `RndController`/路由模块，保留统一 guard，避免后续域继续堆叠。
- P3（不阻断）：①门评审重复 id 未拒绝（engine 1303-1339，实测重复 GR1 被接受）；②reviewGate 无迁移约束且允许 pending
  （repo 312-344）；③深链不存在返回 200；④rd 走 admin variant 见无权限入口（CuiSidebar:120-129，已补 /rnd/metrics）；
  ⑤rnd-tabs 用 `\d+` 仅匹配数字 id（:11）；⑥snapshot()/summary()/findProject() 无 app 调用；⑦create* 允许任意初始 status。

## 6. 验证记录（PHP 8.4.3；以下命令退出码均为 0）

| 命令 | 结果 |
|---|---|
| `php -l` 20 个受审文件（含 rnd-demo-banner.php） | 0 failure |
| `php material/platform/tests/rnd-domain.php` | PASS 113 / FAIL 0（新增跨项目/自然日用例） |
| `php material/platform/tests/rnd-repository.php` | PASS 60 / FAIL 0（新增引用完整性用例） |
| `php material/platform/tests/rnd-pages.php` | PASS 36 / FAIL 0（新增 source/横幅用例） |
| `php material/platform/bin/i18n-residual.php` | UI 中文残留 0；业务/演示数据残留 274（P3 口径） |
| `php storage/rnd-audit-static.php` | 8 GET/9 POST/迁移安全/7 表 schema 对齐/转义抽查 |
| `php storage/rnd-audit-auth.php` | 302/403/200/CSRF/演示写保护/重定向防护实测 |
| `php storage/rnd-manifest-check.php` | 17 个 RND 目标：1 匹配、15 SHA 失配、1 未登记（发布前重刷） |

集成：VERSION=3.45.0；CHANGELOG 3.45.0 含 RND 条目；manifest 当前 mtime 11:19:40（已过期）；
verify.php:477-494 文件清单尚未含 `views/components/rnd-demo-banner.php`；run-domain-tests.php:9 注册 rnd-domain；
RND-DATA-MODEL.md 已存在。

## 7. 修复项（按优先级）

**P0（阻断发布）**：无。

**P1（已由 Lead 收口，本审计已复核）**
1. 发布就绪度同项目限定（engine 560-567；repo summary 400 对齐）→ 跨项目缺陷不再阻断，新增用例 PASS。
2. 演示数据来源可观测（RndPageData 18-33 + rnd-demo-banner.php）→ 横幅区分未配置/空库/查询失败。
3. 引用完整性（repo assertReferenceInProject 642-659；调用 130-131/182）→ 跨项目/不存在引用写前拒绝。
4. 日期自然日边界（engine 580-583/697/708/806/1538）→ 当天到期不计逾期。
5. **新增 P1（发布门禁，待 Lead 动作）**：manifest 过期（15 SHA 失配 + rnd-demo-banner 未登记）→ 重刷
   `php bin/snapshot.php`，并把新组件加入 verify.php 文件清单；随后 `verify.php`/`release-check.php` 0 FAIL。

**P2（下迭代前）**：1. 重复取数（§5 P2-1）；2. 写+事件事务（repo 430-474）；3. LIMIT 300 与 summary 未用
（repo 99/159/209/255/296、RndPageData 38-49、repo 386-417）；4. 读侧容错（引擎严格校验 + 无 FK）；
5. 状态常量化单源（engine 20-111 vs repo 17-63）；6. now 注入（RndPageData 23/25/30/32）；
7. 字段长度校验（repo 519-526 vs migration 7/28/90）；8. i18n 短语维护（phrases 2900-2997、extra 900-997）；
9. Router 拆分（Router 123-130/1251-1375）。

## 8. 局限与未覆盖

- 未连接 MySQL：`Database::configured()=false`，127 DDL 与 DB 页面路径未实跑；仓储覆盖仅 sqlite::memory:；
  `verify.php`/`release-check.php`/e2e 由 QA（task-5）与 Lead 执行，本报告不代替。
- 审计期间交付并行编辑（文件最后 mtime 11:28:40，快照 11:29）；若后续再改，行号可能漂移，结论以本快照为准。
- 未执行任何数据库删除/DDL/DML；临时脚本仅 storage/rnd-audit-{static,runtime,auth}.php、rnd-i18n-count.php、rnd-manifest-check.php。

## 9. Lead 收口状态（2026-12-07 11:32）

- Lead 已按本审计 P1/P2 修复：①releaseReadiness 限定同项目/发布内需求；②RndPageData 增加 source 并新增
  `views/components/rnd-demo-banner.php`；③PdoRndRepository 增加 assertReferenceInProject；④日期按自然日 23:59:59
  比较；另清理 D-1/D-2/D-4 注释与脚本卫生，侧栏补 `/rnd/metrics`（13 locale 文案齐全）。
- 本审计独立复核：lint 20/0、domain 113、repo 60、pages 36；跨项目 RELY ready=true；当天到期 overdue=0；
  引用完整性用例 PASS。遗留动作：Lead 重刷 manifest + 最终 verify/release-check（本报告出具时尚未执行）。
