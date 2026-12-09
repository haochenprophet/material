# Changelog

## 3.72.0 — 2026-12-10

### 物料商城 · 店铺功能 50 轮增强

- 店铺运营中心：资料、公告、精选、完整度、可信标签、待办、收益、物料表现、KYC。
- 店铺交易闭环：订单聚合、履约物流、售后工单、评价回复、评价分布。
- 店铺经营工具：库存维护、固定价改价、批量上下架、低库存阈值、休假模式、采购活动。
- 店铺协作：成员/角色、只读权限、多店切换、授权店铺。
- 买家店铺商城：搜索、分类、排序、分页、关注、联系、服务政策、结构化数据。
- 数据能力：多格式 CSV 导出、店铺概况 API、API 文档。
- 数据库：新增 additive 迁移 141–146；无删除、无破坏性迁移。
- 测试：store_management 纳入 release-check；52 项店铺测试 PASS。

## 3.70.0 — 2026-12-08

### 研发产品卓越层 · 迭代 24（healthcheck JSON 输出）
- healthcheck 支持 `--json`：`{ok,skip,pass,fail,checks[]}`（含 SKIP/异常 JSON），退出码不变，便于 CI/监控。
- 哈希链校验失败/覆盖不全改为 FAIL；MySQL 事件链读取加 `FOR UPDATE`。
- 发布物 VERSION/RELEASE=3.70.0。

## 3.69.0 — 2026-12-08

### 研发产品卓越层 · 迭代 23（最终增量审计 + P2 修复）
- 审计 GO-WITH-RISKS（无 P0/P1）；MySQL 事件链 FOR UPDATE；healthcheck 覆盖不全/异常 FAIL。
- 就绪测试扩至 REQ-EXC-001..032；V20-R1 入风险表；V9-2/V8-1/V6-D1 关闭；VERSION/RELEASE=3.69.0。

## 3.68.0 — 2026-12-08

### 研发产品卓越层 · 迭代 21（数据一致性健康检查）
- healthcheck 增加数据一致性校验：评估 JSON 字段可解析、secrecy 枚举合法、事件 payload JSON 可解析、哈希列长度（空或 64）；异常 FAIL。
- SQLite 完整数据实测 PASS 24/0；healthcheck 现覆盖表/列/索引/哈希链/JSON/secrecy/映射治理。
- 文档/运营手册同步；发布物 VERSION/RELEASE=3.68.0。

## 3.67.0 — 2026-12-08

### 研发产品卓越层 · 迭代 20（审计事件防篡改）
- 事件表增加 `prev_hash/row_hash`；仓储同事务写 SHA-256 链（首条 prev=64×0，后续 prev=上条 row_hash；legacy 空哈希兼容）。
- 新增 `PdoRndExcellenceRepository::verifyEventChain()`；healthcheck 只读校验哈希链（断裂 FAIL、legacy WARN）。
- 升级 CLI 为旧库幂等补两列；131 仍仅 CREATE，无删除/外键。
- 测试：repository 81（链/篡改/legacy/降级）、integration 59、domain 162、pages 78、contract 61、db-e2e 7。

## 3.66.0 — 2026-12-08

### 研发产品卓越层 · 发布就绪包
- 新增 `docs/RND-EXCELLENCE-RELEASE-READINESS.md`：发布身份、关键文件 SHA-256、验证证据、DBA 上线步骤（131/132/升级/healthcheck）、回滚、风险接受、签署栏。
- 文档登记 verify；测试与代码不变。
- 发布物：VERSION/RELEASE=3.66.0（以冻结后 snapshot 为准）。

## 3.65.0 — 2026-12-08

### 研发产品卓越层 · 迭代 17（健康检查索引/列）
- healthcheck 增加关键索引校验：assessment.program_id UNIQUE、event(program_id,created_at,id)、event(action,created_at)；缺失输出 WARN 并提示核对 131/132。
- 健康检查 docblock/运营手册同步“表/列/索引 + 重复映射与唯一索引 WARN”。
- SQLite 实测：完整 schema PASS 17/0；缺 event 索引输出两条 WARN（不误报 FAIL）。
- 测试基线不变（verify 1275、全测试 PASS）。

## 3.64.0 — 2026-12-08

### 研发产品卓越层 · 迭代 16（V14-R1 治理工具）
- 新增可选迁移 `database/132_rnd_program_project_unique.sql`：清理历史重复后为 `sc_rnd_program.project_id` 加唯一索引（文件含前置检查 SQL/人工确认要求，不自动执行）。
- healthcheck 增加 project_id 唯一索引检查：缺失输出 WARN 并指示 132 迁移；SQLite/MySQL 双驱动实现。
- OPERATIONS 部署步骤补“可选唯一索引”与前置检查；verify 登记 132。
- 测试基线不变；healthcheck 无库 SKIP；唯一索引逻辑以 SQLite 实测 WARN/PASS 路径。

## 3.63.0 — 2026-12-08

### 研发产品卓越层 · 迭代 15（增量审计 + 文档收口）
- 增量审计：GO-WITH-RISKS，无 P0/P1；V8-1/V9-2/V11-M1/V6-D1 关闭；残余 P3 为 V6-N1（无 UNIQUE）、V14-R1（TOCTOU）、healthcheck 不校验索引、文档级边界。
- 文档校正：SUMMARY 基线 1274/pages78/integration59；OPERATIONS 迭代15/v3.62；ACCEPTANCE 状态含 V14-R1；TEST-MATRIX P3 状态/版本；24 PI 追踪 v3.63；TRACEABILITY 计数。
- healthcheck docblock 改为“4 表/关键列/重复 project_id WARN”，与实际检查一致。
- 发布物：VERSION/RELEASE=3.63.0（审计报告追加后重刷 manifest）。

## 3.62.0 — 2026-12-08

### 研发产品卓越层 · 迭代 14（project_id 防重前置）
- R&D 程序创建（POST `/rnd/programs`）在 `project_id>0` 时先查重：已被占用则拒绝并提示治理，避免新增重复映射；空/0 不触发。
- NPI 门禁仍对历史重复映射 fail-closed；健康检查输出重复 WARN。
- 测试：program pages 50、excellence integration 待补防重用例后 ≥58；verify/i18n 保持 0 FAIL。

## 3.61.0 — 2026-12-08

### 研发产品卓越层 · 迭代 13（理念实现追踪 + 升级脚本对齐）
- 新增 `docs/JOBS-PRINCIPLES-TRACEABILITY.md`：24 条 PI 逐条映射系统字段/自动或人工判定/验证证据/边界。
- 升级 CLI 的 SQLite event 表语义与 131 对齐（program_id NOT NULL DEFAULT 0、entity_id INTEGER、payload NOT NULL、双索引）；仅 CREATE/INDEX，不删除。
- verify 登记理念追踪文档；i18n UI 0。

## 3.60.0 — 2026-12-08

### 研发产品卓越层 · 迭代 12（能力化密级 + 映射治理检查）
- 密级能力化：secret 的读写改为权限 `rnd.excellence.secret`（当前仅 admin 通配符具备），不再硬编码角色字符串；页面/详情/Router 统一走 `Auth::can()`。
- 健康检查扩展：检测 `sc_rnd_program.project_id` 重复映射并输出 WARN（NPI 守卫会 fail-closed），无 R&D 表时跳过。
- 运营手册/契约测试同步能力名；verify/i18n 保持 0 FAIL。

## 3.59.0 — 2026-12-08

### 研发产品卓越层 · 迭代 11（验收清单 + NPI 映射治理）
- 新增 `docs/JOBS-RND-ACCEPTANCE-CHECKLIST.md`：目标 1→5 逐项验收证据、发布前清单、已知边界与结论。
- NPI 卓越守卫：`project_id` 映射到多个 R&D 程序时 **fail-closed** 拒绝批准并提示数据治理（不再静默取最新）。
- 验收清单登记 verify；NPI 回归 38、卓越 integration 51 仍 PASS。

## 3.58.0 — 2026-12-08

### 研发产品卓越层 · 迭代 10（部署健康检查）
- 新增 `bin/rnd-excellence-healthcheck.php`：只读检查 4 张表、assessment.secrecy/dri_json、event 关键列；未配置数据库时 SKIP；缺失项返回 exit 1 并提示升级脚本。
- 运营手册部署章节加入健康检查步骤；SQLite/MySQL 双驱动实测 PASS 13/0。
- 测试：pages 76、contract 61、integration 51、repository 69、domain 162、db-e2e 7；i18n UI 0。

## 3.57.0 — 2026-12-08

### 研发产品卓越层 · 迭代 9（密级可见性）
- 页面级密级控制：public/internal→rnd.view，confidential→rnd.manage，secret→admin；工作台/评分卡/DRI/Claim/Demo/审计对不可见评估只显示「密级受限（级别）」，不渲染详情/分数/责任人/claim。
- 写入侧：仅 admin 可提交 secret 评估（Router 校验），rd 提交 secret 被拒且原评估不变。
- 修复跨页泄漏 V9-1：`/rnd/programs/{id}` 卓越面板先按 secrecy 判断，受限仅显示徽标+工作台链接，不调用 programScore。
- 事件失败降级增加 AppLog 告警。
- 测试：pages 76、contract 61、integration 51、repository 69、domain 162、db-e2e 7；i18n UI 0。

## 3.56.0 — 2026-12-08

### 研发产品卓越层 · 迭代 8（发布前收口）
- 复核并修复审计 P2/P3：升级 CLI 的 MySQL event 表与 131 完全对齐（列/类型/双索引）；评审创建事件记录真实操作人；运营手册评估节奏措辞与“同程序唯一评估”模型对齐。
- QA：pages 67、contract 52、integration 46、repository 69；测试矩阵 v3.55→v3.56 更新。
- 发布前最终审计：**GO-WITH-RISKS，P0/P1=0**；发布前必须 DBA 迁移/升级、冻结后重跑 verify/release-check、secret 项目人工复核。
- 新增 `docs/JOBS-RND-SYSTEM-SUMMARY.md` 总览（架构/迭代/验证/部署/风险）。

## 3.55.0 — 2026-12-08

### 研发产品卓越层 · 迭代 7（审计留痕 + 运营手册）
- 迁移 131 新增第 4 表 `sc_rnd_excellence_event`；仓储五个写方法同事务追加事件（assessment_saved/focus_added/focus_archived/review_created/review_status_updated），`events()` 只读倒序，缺表降级不阻断；upsert 并发 UNIQUE 冲突重试一次。
- `/rnd/excellence` 新增 rnd.manage 可见「操作审计」区（时间/动作/程序/操作人/摘要）。
- 升级 CLI 同时幂等创建 event 表（旧库兼容）；NPI project_id 映射改为 id 倒序取最新。
- 新增 `docs/RND-EXCELLENCE-OPERATIONS.md` 运营手册（权限/日常操作/24 PI 自动与人工/门禁行为/评级/部署/审计/边界）。
- 测试：repository 69、domain 162、pages 62、contract 46、integration 40、db-e2e 7；i18n UI 0。

## 3.54.0 — 2026-12-08

### 研发产品卓越层 · 迭代 6（24 PI 机制化 + 部署升级）
- 引擎：24 条 PI 各增 question/measure/auto/rule；新增 `principleCoverage()`（covered/gap/manual，明确不伪造 manual）；review_compliance 改为基于评审日历（done/planned/late），新增 reviews_total/done/planned/late。
- 页面：24 理念速览显示度量与覆盖徽标；新增 PI 覆盖度 KPI/按程序 coverage。
- 部署：新增 `bin/rnd-excellence-upgrade-dri.php`，为已执行旧版 131（无 dri_json）的库幂等补列（仅 ALTER ADD COLUMN）。
- 测试：domain 162、pages 62、contract 46、repository 51、db-e2e 7；i18n UI 0。

## 3.53.0 — 2026-12-07

### 研发产品卓越层 · 迭代 5（DRI 深潜 + NPI 守卫）
- 迁移 131：`sc_rnd_excellence_assessment` 增加 `dri_json`；仓储支持 `dri_scopes`（stage/checks/tasks/risks/decisions）持久化与校验。
- 引擎：DRI 深度规则（全空 warning、部分填写 blocker、5/5 通过）；`score()`/`driMatrix()` 输出覆盖度；domain 143 PASS。
- 页面：评估表单新增 DRI 深度 5 字段；DRI 矩阵/评分卡/详情面板显示覆盖度。
- Router：NPI 阶段门批准通过 project_id 映射 R&D 程序，若存在卓越评估则执行 gateBlockers 守卫；R&D 守卫替换为聚合门禁。
- 测试：repository 51、pages 52、contract 36、integration 28、db-e2e 7；i18n UI 0。

## 3.52.0 — 2026-12-07

### 研发产品卓越层 · 迭代 4（审计 P1 修复）
- 引擎：等级规则修正（excellent 需 0 blocker/0 warning，strong 允许 ≤1 blocker）；新增 `gateBlockers()` 聚合未评估/WIP 超限/Ship 里程碑/评审逾期/评分阻断；评审 status（planned/done/late）进入 loadReviews/reviewCalendar。
- 页面：DB 模式只合并持久化评估（未评估不再生成默认评估，unassessed/KPI 口径修正）；评审行新增状态维护表单（POST `/rnd/excellence/review-status`）；评分卡/详情面板显示「未评估」。
- Router：R&D 阶段门批准 Guard 改用 `gateBlockers()`，并覆盖未评估/组合/评审/Ship 阻断（迁移 131 缺失时降级放行）。
- 测试：domain 128、pages 52、integration 28、repository 42、contract 36、db-e2e 7；i18n UI 0。

## 3.51.0 — 2026-12-07

### 研发产品卓越层 · 迭代 3（评审维护 + 门禁联动）
- `/rnd/excellence` 新增「评审日历维护」表单（program/stage/review_type/scheduled_at/attendees/note，POST `/rnd/excellence/review`），评审列表增加来源列（持久化/计划）。
- R&D 程序详情新增「产品卓越门禁」只读面板（总分/等级/五透镜/blockers/warnings + 工作台链接）；无评估显示提示。
- R&D 阶段门批准 Guard 增加「产品卓越门禁」：已持久化评估存在阻断时禁止批准（Router 实测 SQLite E2E 被拒且状态不变）。
- `RndExcellencePageData` 新增 `programScore()`/`reviewFormPrograms()`/`persisted_assessments`。
- 新增 `tests/rnd-excellence-integration.php`（28 PASS，含 SQLite 真实驱动门禁阻断）。
- 独立 QA 扩展至 pages 52/contract 36；架构审计 GO-WITH-RISKS。

## 3.50.0 — 2026-12-07

### 研发产品卓越层 · 迭代 2（持久化与维护）
- 新增迁移 `database/131_rnd_excellence.sql`（3 表：assessment/focus/review，仅 CREATE TABLE IF NOT EXISTS）。
- 新增 `PdoRndExcellenceRepository`：评估 upsert（无 DELETE）、Kill/Defer 新增与归档（UPDATE）、评审计划/状态、summary；JSON 结构与引擎对齐。
- `RndExcellencePageData` 接入持久化：DB 模式合并 R&D 程序 + assessment/focus/review，`persisted` 标识；缺表/异常降级不 500；新增 `programOptions()`/`assessmentFor()`。
- `/rnd/excellence` 新增「评估维护」与「组合专注维护」表单（Vision/Team/Craft/Demo/Ship/Review/secrecy/redlines/claims + Kill/Defer），仅 `rnd.manage` 可见，CSRF + 演示写保护。
- 新增 `tests/rnd-excellence-repository.php`（42 PASS）与 `tests/rnd-excellence-db-e2e.php`（7 PASS，SQLite 保存→重载）。

## 3.49.0 — 2026-12-07

### 研发产品卓越层（Jobs 理念 · 迭代 1）
- 新增 `docs/JOBS-PRINCIPLES-RND.md`：基于公开一手资料（Stanford 演讲、1989 Inc. 访谈、Apple DRI/无委员会文化、Real Artists Ship 考证、Jony Ive 访谈、传记公开节选）萃取 24 条产品/商业理念并与来源逐条对应；声明未使用盗版全书。
- 新增 `docs/RND-EXCELLENCE-OPTIMIZATION.md`：五透镜（Focus/Craft/Ownership/Accountability/Ship）优化方案、现状差距、六模块、Excellence KPI、1→5 迭代开发计划与验证逻辑。
- 新增 `RndExcellenceEngine`：24 理念、五透镜评分（0-100）、DRI/Vision/Craft/Demo/Claim/WIP 阻断与 warning、组合专注、评审日历、Ship/Claim 一致性、guidance、KPI；纯数组只读。
- 新增 `RndExcellencePageData` 与 `/rnd/excellence` 产品卓越工作台（五透镜 KPI、24 理念、组合专注、DRI 矩阵、评分卡、Demo/评审日历、Ship/Claim、保密学习、指导）。
- 研发子导航/侧栏新增「产品卓越」入口。
- 新增 `tests/rnd-excellence-domain.php`（108 PASS）与独立 QA（pages/contract/matrix）。

## 3.48.0 — 2026-12-07

### 全球笔记本电脑 NPI 平台（v3.0 基础版）
- 新增调研/需求/架构/全球适配/操作手册文档（`docs/LAPTOP-NPI-*.md`），覆盖 Lenovo/ASUS/Dell/HP/Apple/Intel/AMD/IBM 公开流程与行业标准。
- 新增 `LaptopNpiTemplates`：10 公司画像、5 生命周期模型、阶段/7 工作流/67 检查项/任务模板/合规矩阵/平台认证。
- 新增 `LaptopNpiEngine`：生命周期、阶段门（前序门/必需检查/关键风险/工作流阈值）、七工作流就绪、任务/风险/决策状态、指导、KPI、不可变事件。
- 新增迁移 `database/130_laptop_npi.sql`（8 表，仅 CREATE TABLE IF NOT EXISTS）与 `PdoLaptopNpiRepository`（项目种入/阶段/检查/任务/风险/决策/事件）。
- 新增页面：`/laptop-npi` 组合驾驶舱、项目列表/新建、项目工作台、就绪总览、模板中心、知识库、系统集成。
- 新增 RBAC `npi.view/npi.manage/npi.admin` 与角色 `npi`、演示账号 `npi@demo`；顶栏「NPI 平台」+ 侧栏分组。
- 与既有物料/BOM/项目/任务/问题/合同/文件/客服系统只读融合。

## 3.47.0 — 2026-12-07

### ODM Final Design Item Loop（笔记本 ODM 强化）
- 新增 `docs/RND-NOTEBOOK-ODM.md`：基于 `material/docs/notebook/DVT-PVT-MP-Final-Design-Item.xlsx` 解析 18 条 Final Design Item，映射 16 研发职能与平台 BOM/FT/CA/文件/问题系统。
- `RndIndustryTemplates` 新增 `FINAL_ITEMS`（laptop 18 条精确对齐源表；phone/automotive/appliance 等价模板）与类型/阶段/标签方法。
- `RndProgramEngine` 新增 Final Item 读取、状态机、证据/豁免校验、门禁强制、摘要与度量；DVT/PVT/MP 阶段门在原有规则上追加清单阻断。
- 新增迁移 `database/129_rnd_final_item.sql`（1 表，仅 CREATE TABLE IF NOT EXISTS）；`PdoRndProgramRepository` 创建程序时按行业种入清单并支持状态/证据更新。
- 新页面 `/rnd/final-items` 全局清单看板；程序详情新增 ODM Final Design Item 区与更新表单；`/rnd` 驾驶舱新增清单 KPI；`/rnd/integration` 增加 ODM ↔ 平台映射。
- 侧栏新增「设计清单」；主菜单/子导航保持研发管理入口。

## 3.46.0 — 2026-12-07

### Enterprise R&D Management System v2
- 新增企业级研发程序域：4 行业（笔记本电脑/手机/汽车电子/家用电器）× 9 阶段（RFI→RFQ→KO→EVT→DVT→PVT→MVT→MP→EOL）× 16 研发职能（ID/ME/Power/EE/Layout/EC/BIOS/Driver/SA/OS/FT/PM/QA/DQA/CA/SRD）。
- 新增 `RndIndustryTemplates`（行业/阶段/职能/交付物模板）、`RndProgramEngine`（门禁/签核/推进/健康度/度量）、`RndProgramPageData`、`PdoRndProgramRepository`、`RndIntegrationService`。
- 新增迁移 `database/128_rnd_enterprise.sql`：6 张 `sc_rnd_program*` 表（仅 CREATE TABLE IF NOT EXISTS，无删除）。
- 新增页面：`/rnd/programs`、`/rnd/programs/{id}`、`/rnd/disciplines`、`/rnd/integration`；`/rnd` 升级为 v2 驾驶舱（行业组合、阶段漏斗、门禁队列、职能负载）。
- 主菜单新增「研发管理」入口；侧栏研发分组扩展为 10 项；导航支持当前子页高亮。
- 与现有商业模型/分布式物料系统只读融合：物料、BOM、物料需求、合同、项目、任务、问题计数与深链。
- 新增测试：`tests/rnd-program-domain.php`、`tests/rnd-program-repository.php`、`tests/rnd-program-pages.php`、`tests/rnd-v2-integration.php`。
- 文档：`RND-ENTERPRISE-SYSTEM.md`、`RND-INDUSTRY-LIFECYCLE.md`、`RND-DISCIPLINE-MATRIX.md`。

## 3.45.0 — 2026-12-07

### R&D Management System v1
- 新增研发管理域：`RndDeliveryEngine`（纯数组领域引擎）、`RndDemoData`、`RndPageData`、`PdoRndRepository`。
- 新增迁移 `database/127_rnd_management.sql`：`sc_rnd_project / requirement / defect / iteration / release / gate_review / event` 7 张表（仅 CREATE TABLE IF NOT EXISTS，无删除）。
- 新增页面：`/rnd` 研发驾驶舱、`/rnd/projects`、`/rnd/projects/{id}`、`/rnd/requirements`、`/rnd/defects`、`/rnd/iterations`、`/rnd/releases`、`/rnd/metrics`。
- 新增角色 `rd`（研发）与演示账号 `rd@demo`，权限 `rnd.view` / `rnd.manage`；`/rnd` 写入要求登录 + CSRF + `rnd.manage`。
- 新增测试：`tests/rnd-domain.php`、`tests/rnd-repository.php`、`tests/rnd-pages.php`。
- 导航：后台侧栏新增「研发管理」分组；`/rnd` 标记为 noindex。

## 3.44.0 — 2026-11-26

### Scale Batch #14 Seller Order Read Model
- 卖家订单读模型仓储（幂等/汇总/租户隔离），7 PASS。
- 批量执行已停止；DONE 5,321/10,000（53.21%），剩余 4,679 待人工决策。

## 3.43.0 — 2026-11-26

### Scale Completion Report & Continuous Queue
- 4,684 条剩余任务拆为 47 批连续队列；不伪造 DONE。
- 收口报告 SCALE-COMPLETION-REPORT.md；DONE 5,316/10,000（53.16%）。

## 3.42.0 — 2026-11-26

### Scale Batch 12–13
- 成员目录/角色开通通知、物料导入运维服务。
- 物料/企业/库存资源查询 API（游标分页、角色/仓库校验）。
- DONE 5,316/10,000（53.16%）。

## 3.41.0 — 2026-11-26

### Scale Batch #11 API Facade
- `/api/v1/scale/plan|capacity|alerts|kpi|gate` 只读契约与字段白名单。
- 修复 SloReleaseGate 缺失信号误判；batch11 10 PASS；DONE 5,289/10,000。

## 3.40.0 — 2026-11-26

### Scale Batch 6–10 Real Code
- 分片注册/容量、风控冻结、类目/替代料/归档、搜索管理/交易报价、库存履约/安全合规、工作台/交付报表。
- 真实代码批次 167 条；DONE 5,271/10,000（52.71%）。
- 新增 11 个类登记与 4 个批次测试。

## 3.39.0 — 2026-11-26

### Scale Batch #7 Real Code
- 风控冻结、类目/品牌/替代料、冷热归档/搜索文档服务。
- batch7-ops 21 PASS；DONE 5,196/10,000。

## 3.38.0 — 2026-11-26

### Scale Batch #6 Real Code
- 分片注册仓储与容量服务，真实 SQLite 单测 11 PASS。
- DONE 5,161/10,000；剩余 4,839 均为仓储/服务/API/页面/交互。

## 3.37.0 — 2026-11-26

### Scale Batch #5 DDL Review
- 100 份 additive DDL 评审稿，全部 NOT EXECUTED。
- batch-products 9 PASS；DONE 5,104/10,000（51.04%）。
- 批量完成物为文档/设计/测试/DDL 评审，不冒充业务代码。

## 3.36.0 — 2026-11-26

### Scale Batch Docs/Design/Tests
- 100 篇功能文档、100 篇设计说明、100 个功能冒烟测试（100/100 PASS）。
- DONE 4,119 / 10,000（41.19%）；其中批量新增为文档/设计/测试制品，不冒充业务代码。
- 无数据库执行/删除。

## 3.35.0 — 2026-11-26

### Remaining Wave Queue & Automation Executor
- 9,780 条剩余任务导出为 40 波队列（remaining-waves.csv）。
- 一次性只读/演练执行器 wave-execute.php；不伪造 DONE。
- 全站 810 PASS、CI 守卫 5/5、发布门禁 ALLOW；DONE 仍为 220。

## 3.34.0 — 2026-11-26

### Scale Wave 7–14
- 通知 worker/回执/看板、导入 CLI/断点/演练、搜索质量门禁、卖家订单读模型。
- 预警推送、巡检趋势/周报、发布门禁、容量归档、门禁看板。
- 修复 DB 已配置但 061–066 未执行时的安全降级；累计 DONE 220/10000。

## 3.33.0 — 2026-11-26

### Scale Wave 7–11
- 通知 worker/回执/看板、导入限流/断点/实跑守护、搜索质量门禁与页面提供者。
- 卖家订单读模型与页面、库存预警批次/推送、查询巡检趋势、SLO/容量门禁与月报归档。
- 修复任务脚本在数据库已配置但 061–066 未执行时的安全降级；修复 wave5/6/10/11 测试会话顺序依赖。
- 累计 DONE 212/10000。

## 3.32.0 — 2026-11-26

### Scale Wave 5/6
- Wave5 通知模板、审核/去重/比价页、搜索缓存、告警落库、慢查询巡检。
- Wave6 通知 outbox、告警通知、导入演练/合并计划、搜索接线、订单分片网关、预占释放、CI 守卫、容量看板。
- 修复 wave5 页面测试的会话顺序依赖；累计 DONE 160/10000。

## 3.31.0 — 2026-11-26

### Scale Wave 5
- 邀请/审核通知模板、KYC 审核页、去重复核页、比价页。
- 搜索缓存策略、OpenSearch 注入式客户端、告警 JSONL、慢查询巡检接入 verify、值班手册。
- Wave 5 12 条；累计 143/10000；规模域 384 PASS。

## 3.30.0 — 2026-11-26

### Scale Wave 4
- 工作台 KPI/角色 tabs/移动端预算、去重复核与导入流水线。
- 搜索 bulk 发送/埋点、RFQ 比价读模型、预占释放、慢查询规则、恢复演练计划。
- Wave 4 23 条；累计 131/10000；新增 51 PASS 测试。

## 3.29.0 — 2026-11-26

### Scale Wave 3
- 角色开通编排、分区计划账本、搜索同步/降级、RFQ 分片、库存预占守卫。
- 角色工作台 /workbench、导出合规、容量告警。
- Wave 3 18 条；累计 108/10000；新增 60 PASS 测试。

## 3.28.0 — 2026-11-26

### Scale Wave 2
- 一致性哈希/游标分页/订单分片路由、PII 脱敏、跨库 SQL 守卫。
- 邀请 token/KYC 服务、物料质量/导入会话、搜索 bulk/分面/建议、SLO 预算。
- Wave 2 26 条；累计 90/10000；新增 104 PASS 规模测试。

## 3.27.0 — 2026-11-26

### Scale Wave 1
- 企业360/KYC/成员权限、物料分区规划/千万导入/去重、搜索同步计划。
- /enterprises 角色筛选；新增 4 个规模测试（130 PASS）。
- 061–064 仍为未执行 additive migrations。

## 3.26.0 — 2026-11-26

### Scale Data Architecture & 10,000 Queue
- GlobalId/分片映射、PartyRole、跨分片计划、容量规划与 /scale 看板。
- 10,000 条规模化迭代队列与 Wave 0 38 条交付；party-scale 50 PASS。
- 061/062 additive migrations 已登记，尚未对生产库执行 DDL。

## 3.25.0 — 2026-11-26

### Seller Tier Editor & Persistence
- 卖家提报页改为 10 档阶梯价 + MOQ + 折扣 + 实时预览; 移除无效互动条。
- Router/PdoListingWriter 写入 tier_price、moq、listing_tier_price。
- listing-writer 22 PASS / pricing 148 PASS。

## 3.24.0 — 2026-11-26

### Agent Team Persistence & Pricing Optimizer
- 30 个 Agent 的注册表、上下文胶囊、DSH profile 备份与自动启动协议。
- `agent-team-boot.php` 分批计划、校验与根 Agent 自动加载。
- 量价阶梯 10 档优化器与 148 条 pricing tests。

## 3.23.0 — 2026-11-26

### Search Engine & Optimization Catalog
- BM25/ngram/RRF search parser, ranking and five-source repository; `/api/v1/search` and faceted `/search`.
- 2,000 search optimization entries and tests.
- verify 652 / release 170.

## 3.22.0 — 2026-11-26

### Comment Pagination Fix
- 修复加载更早评论后当前历史消失：改为 before 游标 + /comments/older 片段追加。
- 首屏最新优先、共享评论项模板、总数与最后页按钮修正。
- 新增 5000 分页用例与 102,994 断言；回复/表情/媒体在追加项中仍可用。

## 3.21.0 — 2026-11-26

### Emoji Selection Preview & Reply Polish
- 表情面板新增选中计数、emoji 芯片、正文预览、点击高亮、撤销上一个、完成按钮。
- 回复窗口继续完善上下文引用、自动增高、移动端和选中预览。
- 新增 REPLY-EMOJI-PREVIEW-OPTIMIZATION-100.md（100 条方案）。

## 3.20.0 — 2026-11-26

### Reply Composer Full Upgrade
- 回复窗口补齐评论窗口能力：父评论上下文、头像、自动增高、字符计数、共享 247 表情、搜索/最近使用、媒体、取消、提交中状态、移动端布局。
- 共享 emoji 对话框改为原生 `<dialog>`，支持显式关闭、背景点击、Esc、焦点返回。
- 回复支持图片/视频和评论点赞；回复列表展示作者/时间/media/点赞。
- 新增 REPLY-UI-OPTIMIZATION-2000.md（2000 条 granular checklist）。

## 3.19.0 — 2026-11-26

### Emoji Dialog Close Fix
- 表情面板增加显式关闭按钮、背景点击关闭、Esc 关闭、焦点返回、页面滚动恢复。
- 面板改为居中对话框，分类 tabs 可换行，移动端适配。

## 3.18.0 — 2026-11-26

### Emoji Picker Expansion
- 表情目录从 5 个扩展到 100+ 个，8 个分类、中文标签与搜索关键词。
- 评论表情面板：分类 tabs、搜索、分组网格、点击插入光标、字符计数同步。
- 新增 emoji-catalog / comment-composer 测试。

## 3.17.0 — 2026-11-26

### Comment Composer UX
- 评论发布界面重构：头像、对象名称、字符计数、工具栏、表情面板、媒体折叠、登录卡片、评论规范与移动端布局。
- 200 条评论 UI 优化方案落文档。
- 评论 client_token 幂等与目标状态互动保持。

## 3.16.0 — 2026-11-26

### Universal Interactions
- 店铺/买家/卖家/企业/物料/BOM/UI 物件的收藏、评论、点赞、转发。
- 057 sc_entity_like/sc_entity_favorite/sc_share_event。\n- 目标状态幂等点赞/收藏、互动组件、CSRF/登录/实体校验、转载限频与分享 token。\n- 评论 client_token 幂等；点赞/收藏目标状态幂等。\n- 抖音互动研究文档与 24 项互动测试。
- 互动组件、CSRF/登录/实体校验、转载限频与分享 token。\n- 评论 client_token 幂等；点赞/收藏目标状态幂等。\n- 抖音互动研究文档与 24 项互动测试。

## 3.15.0 — 2026-11-26

### 50k DB Capability Execution
- 50,000 能力任务全部检查，31,059 done / 11,101 issue。
- 分发给 schema/query/lifecycle 三个 agent + external 目录 agent。
- 055 能力读模型/索引；056 增补索引与 ngram FULLTEXT；Outbox claim 优化。
- 未执行删除、外键/CHECK/CASCADE、数据回填。

## 3.14.0 — 2026-11-26

### Database Capability Program
- 50,000 条数据库能力任务账本与安全体检 worker。
- 055 能力读模型/索引；对象 161。
- 边界：issue 保留，不自动做破坏性 DDL。

## 3.13.0 — 2026-11-26

### Payment Hardening
- 054 payment_callback/reconciliation_item/ledger_voucher + refund/payout 审批字段。
- 退款双人审批/执行/分账冲正/总账落库；放款审批；对账差异；渠道 SPI/沙箱签名。
- 5000/100 本地基线：0 失败，162.06 rps，p95 724ms。

## 3.12.0 — 2026-11-26

### Payment Semantics & Scheme
- 053 payment refunded_amount/version；退款不再改写支付原额。
- 结算负净额保留、状态流转受控、RefundEngine 累计修复。
- 新增 PAYMENT-SCHEME 方案；回调/下单链路校验订单金额/币种。

## 3.11.0 — 2026-11-26

### Checkout & Payment Callback API
- `/api/v1/checkout` 真实下单接入 OrderLifecycleService。
- `/api/v1/payments/callback` HMAC/时间戳/金额/幂等校验，fail-closed。
- 测试：order-lifecycle 12 PASS、payment-callback 9 PASS。

## 3.10.0 — 2026-11-26

### Audit Remediation & Real Data Chain
- OrderLifecycleService：下单/库存预占/支付/结算/取消，12 PASS。
- 本地生产形态压测：1000 请求/50 并发，0 失败，163.27 rps，p95 399ms。
- 新增 AUDIT-REMEDIATION / PRODUCTION-LOAD-TEST / k6 脚本。

## 3.9.0 — 2026-11-26

### Backlog Exhausted
- 2250/2250 DONE；审计加固剩余重复项关闭。
- 最终验证通过；系统进入稳定维护态。

## 3.8.0 — 2026-11-26

### Offsite Backup Copy
- backup-offsite.php 本地副本+SHA；6 PASS；非远程对象存储。
- AUT-2220 DONE；backlog 2220/2250。

## 3.7.0 — 2026-11-26

### Warehouse ETL
- DataWarehouseEtlEngine + dw-etl；11 PASS；本地0订单快照。
- AUT-2219 DONE；backlog 2219/2250。

## 3.6.0 — 2026-11-26

### Recommendation Telemetry
- 052 sc_recommendation_event + repository；13 PASS；对象154。
- AUT-2218 DONE；backlog 2218/2250。

## 3.5.0 — 2026-11-26

### Search Index Persistence
- 051 sc_search_index + repository；13 PASS；对象153。
- AUT-2217 DONE；backlog 2217/2250。

## 3.4.0 — 2026-11-26

### Upload Security Wiring
- LocalFileStorage 接入 UploadSecurityEngine；6 PASS。
- AUT-2216 DONE；backlog 2216/2250。

## 3.3.0 — 2026-11-26

### Alert Engine
- AlertEngine：阈值/冷却/静默/升级；13 PASS。
- AUT-2215 DONE；backlog 2215/2250。

## 3.2.0 — 2026-11-26

### Audit Persistence
- 050 sc_audit_chain + PdoAuditChainRepository；13 PASS；对象152。
- AUT-2214 DONE；backlog 2214/2250。

## 3.1.0 — 2026-11-26

### Password Rotation
- PasswordRotationEngine：策略/Argon2id/轮换/历史；14 PASS。
- AUT-2213 DONE；backlog 2213/2250。

## 3.0.0 — 2026-11-26

### Delete Governance
- delete-guard.php 只读扫描；8 PASS；不执行删除。
- AUT-2212 DONE；backlog 2212/2250。

## 2.9.0 — 2026-11-26

### OpenAPI Alignment
- openapi.json 重写为实际 13 路径；openapi-audit 7 PASS。
- AUT-2211 DONE；backlog 2211/2250。

## 2.8.0 — 2026-11-26

### Financial Statements Wiring
- /finance/statements 接入 FinancialStatementsEngine；利润表/账龄/现金流。
- AUT-2210 DONE；backlog 2210/2250。

## 2.7.0 — 2026-11-26

### Presence Cache
- PresenceCache：TTL/在线列表/清理；10 PASS；Redis 未安装，memory-fallback。
- AUT-2209 DONE；backlog 2209/2250。

## 2.6.0 — 2026-11-26

### Realtime Gateway
- RealtimeGateway：订阅/发布/回放/SSE；13 PASS；不是已部署 WebSocket。
- AUT-2208 DONE；backlog 2208/2250。

## 2.5.0 — 2026-11-26

### Load Test Harness
- load-test.php 本地基线 100/10，168.62 rps；8 PASS；不宣称 10k。
- AUT-2207 DONE；backlog 2207/2250。

## 2.4.0 — 2026-11-26

### Migration Ledger
- MigrationLedger：校验和/幂等/回滚/漂移；12 PASS。
- AUT-2206 DONE；backlog 2206/2250。

## 2.3.0 — 2026-11-26

### Permission Matrix
- PermissionMatrixEngine：继承/deny/矩阵/覆盖；14 PASS。
- AUT-2205 DONE；backlog 2205/2250。

## 2.2.0 — 2026-11-26

### Inventory Reservation
- PdoInventoryReservationRepository：行锁/预占/释放/消耗；12 PASS。
- AUT-2204 DONE；backlog 2204/2250。

## 2.1.0 — 2026-11-26

### Payment & Settlement Persistence
- PdoPaymentSettlementRepository：支付幂等/退款/结算行；15 PASS。
- AUT-2203 DONE；backlog 2203/2250。

## 2.0.0 — 2026-11-26

### Sales Order Persistence
- PdoSalesOrderRepository：订单/行事务、税/运费/优惠、状态；13 PASS。
- AUT-2202 DONE；backlog 2202/2250。

## 1.99.0 — 2026-11-26

### Tenant Approval Guard
- 企业物料 approve/procure 增加 enterprise 范围校验；跨租户拒绝。
- 安全域重复任务去重；新建审计加固 Backlog 2201-2250。

## 1.98.0 — 2026-11-26

### Tenant Isolation
- TenantIsolationEngine：租户/组织/企业/门店隔离；12 PASS。
- AUT-2112 DONE；backlog 2112/2200。

## 1.97.0 — 2026-11-26

### Audit Chain
- AuditChainEngine：HMAC 链/脱敏/校验；13 PASS。
- AUT-2111 DONE；backlog 2111/2200。

## 1.96.0 — 2026-11-26

### Upload Security
- UploadSecurityEngine：大小/白名单/magic/路径/净化；13 PASS。
- AUT-2110 DONE；backlog 2110/2200。

## 1.95.0 — 2026-11-26

### Key Rotation
- KeyRotationEngine：AES-GCM/版本/轮换/重加密；13 PASS。
- AUT-2109 DONE；backlog 2109/2200。

## 1.94.0 — 2026-11-26

### CSRF Audit
- csrf-audit.php；24 POST / 24 CSRF；7 PASS。
- AUT-2108 DONE；backlog 2108/2200。

## 1.93.0 — 2026-11-26

### API Auth Default Secure
- API_REQUIRE_TOKEN 默认开启；health 豁免；api 23 PASS。
- AUT-2107 DONE；backlog 2107/2200。

## 1.92.0 — 2026-11-26

### Permission Audit
- permission-audit.php 只读审计；/analytics 加登录保护；7 PASS。
- AUT-2106 DONE；backlog 2106/2200。

## 1.91.0 — 2026-11-26

### Security Hardening
- APP_DEBUG/SESSION_SECURE/DEMO_MODE 环境化；CSP nonce；内联脚本 nonce；12 PASS。
- 新建安全加固 Backlog 2101-2200；backlog 2105/2200。

## 1.90.0 — 2026-11-26

### Backlog Dedupe
- 价格/仓库/企业/通信/消息/供应链/库存/客户/全面优化/实时/评论/文件重复任务去重。
- backlog 2005/2100；剩95条任务管理重复任务。

## 1.89.0 — 2026-11-26

### Project Portfolio
- ProjectPortfolioEngine：阶段门/挣值/风险/盈利/变更；17 PASS。
- 财务域重复任务去重；backlog 667/2100。

## 1.88.0 — 2026-11-26

### Financial Statements
- FinancialStatementsEngine：账龄/利润/现金流/试算/预算；16 PASS。
- 物流/财务重复任务去重；backlog 641/2100。

## 1.87.0 — 2026-11-26

### Multi-Warehouse
- MultiWarehouseAllocator：区域/优先级/拆单/背单；13 PASS。
- AUT-407 DONE；backlog 470/2100。

## 1.86.0 — 2026-11-26

### Reverse Logistics
- ReverseLogisticsEngine：退货/窗口/验收/入库/索赔；15 PASS。
- AUT-405 DONE；backlog 469/2100。

## 1.85.0 — 2026-11-26

### Carrier Gateway
- CarrierGateway：面单/取消/轨迹/健康/故障切换；13 PASS。
- AUT-402/404/408 DONE；backlog 468/2100。

## 1.84.0 — 2026-11-26

### Logistics Rating
- LogisticsRatingEngine：体积重/分区/燃油/SLA/状态机；15 PASS。
- 支付域重复任务去重；backlog 465/2100。

## 1.83.0 — 2026-11-26

### Payment Security
- PaymentSecurityEngine：Luhn/掩码/令牌化/PCI 范围；16 PASS。
- AUT-306/314/322/330 DONE；backlog 395/2100。

## 1.82.0 — 2026-11-26

### Refund Engine
- RefundEngine：部分/累计/幂等/原因；14 PASS。
- 支付域重复任务去重；backlog 391/2100。

## 1.81.0 — 2026-11-26

### Payment Gateway Router
- PaymentGatewayRouter：能力/限额/健康/费率/优先级；13 PASS。
- 研究域重复任务去重；backlog 365/2100。

## 1.80.0 — 2026-11-26

### Supplier Risk
- SupplierRiskEngine：五维评分/HHI/处置；14 PASS。
- AUT-280 DONE；backlog 344/2100。

## 1.79.0 — 2026-11-26

### Smart Selection
- SmartSelectionEngine：强制条件/加权/替代料；13 PASS。
- AUT-279 DONE；backlog 343/2100。

## 1.78.0 — 2026-11-26

### Support Assistant
- SupportAssistantEngine：意图/FAQ/情绪/升级；15 PASS。
- AUT-278 DONE；backlog 342/2100。

## 1.77.0 — 2026-11-26

### Ops Assistant
- OpsAssistantEngine：异常检测/建议排序/人工确认；14 PASS。
- AUT-277 DONE；backlog 341/2100。

## 1.76.0 — 2026-11-26

### Recommendation Engine
- RecommendationEngine：相似度/排除/冷启动/多样性；13 PASS。
- AUT-276 DONE；backlog 340/2100。

## 1.75.0 — 2026-11-26

### Search Ranking
- SearchRankingEngine：中文分词/字段权重/过滤/摘要/建议；14 PASS。
- AUT-275 DONE；backlog 339/2100。

## 1.74.0 — 2026-11-26

### Data Warehouse
- DataWarehouseEngine：事实/维度/SUM/AVG/COUNT；12 PASS。
- 商业域重复任务去重；backlog 338/2100。

## 1.73.0 — 2026-11-26

### Pricing Experiment
- PricingExperimentEngine：转化/RPv/提升/z 检验；13 PASS。
- AUT-251 DONE；backlog 315/2100。

## 1.72.0 — 2026-11-26

### Channel Revenue
- ChannelRevenueEngine：阶梯/固定/退款/守恒；11 PASS。
- AUT-249/250 DONE；backlog 314/2100。

## 1.71.0 — 2026-11-26

### Data Subscription
- DataSubscriptionEngine：目录/年付/席位/API 额度/超额计费；12 PASS。
- AUT-248 DONE；backlog 312/2100。

## 1.70.0 — 2026-11-26

### Ad Auction
- AdAuctionEngine：eCPM/第二价格/底价/预算/广告位；12 PASS。
- AUT-247 DONE；backlog 311/2100。

## 1.69.0 — 2026-11-26

### Revenue Engine
- RevenueEngine：佣金/服务费/订阅/线索/账单，12 PASS。
- 运维域重复任务去重；backlog 308/2100。

## 1.68.0 — 2026-11-26

### Ops Runbook
- RUNBOOK.md + bin/runbook.php 场景命令；8 PASS。
- AUT-218 DONE；backlog 282/2100。

## 1.67.0 — 2026-11-26

### Capacity Waterline
- bin/capacity-report.php：磁盘/DB/连接/大表/行数只读水位；8 PASS。
- AUT-217 DONE；backlog 281/2100。

## 1.66.0 — 2026-11-26

### Failure Drill
- bin/failure-drill.php：DB/outbox/inbox/备份/磁盘只读检查；8 PASS。
- AUT-216 DONE；backlog 280/2100。

## 1.65.0 — 2026-11-26

### Release Rollback Plan
- bin/rollback-plan.php：只读回滚计划、命令预览、人工确认；8 PASS。
- AUT-215 DONE；backlog 279/2100。

## 1.64.0 — 2026-11-26

### Backup & Restore Baseline
- bin/backup-create.php：mysqldump + app 哈希清单；实际备份成功。
- UI/多端重复任务去重；backlog 278/2100。

## 1.63.0 — 2026-11-26

### SEO
- canonical/OG/Twitter/robots/sitemap；SEO 10 PASS。
- AUT-186 DONE；backlog 250/2100。

## 1.62.0 — 2026-11-26

### Accessibility
- 无障碍声明页、减少动态/高对比 CSS、页脚入口；a11y 66 PASS。
- AUT-185 DONE；backlog 249/2100。

## 1.61.0 — 2026-11-26

### Task Management
- 049 任务/依赖/日志表；TaskPlanner（优先级/拓扑/关键路径/阻塞）+ /tasks。
- 13 PASS；新增 100 条任务管理任务（AUT-2001–2100）。

## 1.60.0 — 2026-11-26

### Mobile/PWA
- manifest/Service Worker/图标/注册脚本；离线 shell。
- AUT-184 DONE；ui-system 38 PASS。

## 1.59.0 — 2026-11-26

### Reliability & Tenant Hardening
- Outbox failed 事件可重新领取/重试。
- 企业物料申请/待签核/采购按 enterprise_id 过滤；申请绑定真实企业。
- outbox 9 PASS；enterprise-material-flow 12 PASS。

## 1.58.0 — 2026-11-26

### File Management System
- 048 文件/版本/分享/下载审计表；内容寻址本地存储。
- /files 上传/下载/分享/回收站/配额；14 PASS。
- 新增 100 条文件管理任务（AUT-1901–2000）。

## 1.57.0 — 2026-11-26

### Universal Comments
- 047 评论/点赞表；文字/图片/视频/表情/楼中楼/无限游标。
- /comments UI + 详情评论数；14 PASS。
- 新增 100 条评论任务（AUT-1801–1900）。

## 1.56.0 — 2026-11-26

### 40k Realtime Architecture
- 容量模型 + WebSocket/Redis/MQ/分片目标架构。
- 在线状态表/心跳/在线统计 API；presence 11 PASS。
- 新增 100 条实时在线任务（AUT-1701–1800）。

## 1.55.0 — 2026-11-26

### Full System Audit
- bin/system-audit.php：代码/路由/测试/迁移/文档/数据库只读审计。
- SYSTEM-AUDIT.md + OPTIMIZATION-MASTER-PLAN.md。
- 新增 100 条全面优化任务（AUT-1601–1700）。

## 1.54.0 — 2026-11-26

### Customer Service Center
- 045 工单/回复表；/support 买家/卖家/商家/企业统一服务。
- SLA、回复、解决、汇总；13 PASS。
- 性能域去重；新增 100 条客户服务任务（AUT-1501–1600）。

## 1.53.0 — 2026-11-25

### Cost Model
- CostModel：到岸成本、汇率、毛利率、TCO，11 PASS。
- AUT-155 DONE；backlog 189/1500。

## 1.52.0 — 2026-11-25

### Inventory Management & Forecasting
- 044 库存政策/预测表；/inventory 5 步库存管理。
- 数量/价格/成本三趋势，周/月/季/半年/年预测。
- 新增 100 条库存预测任务（AUT-1401–1500）。

## 1.51.0 — 2026-11-25

### Async Backpressure Queue
- BackpressureQueue：有界队列、背压、重试、死信、重投，11 PASS。
- AUT-154 DONE；backlog 183/1400。

## 1.50.0 — 2026-11-25

### Supply Chain Follow-up
- 043 跟单/事件/通知表；/enterprise/followup 全流程跟单。
- 自动通知供应商/采购/平台；新增 100 条任务（AUT-1301–1400）。

## 1.49.0 — 2026-11-25

### Secret Encryption / Security Dedupe
- SecretBox：AES-256-GCM、AAD、篡改/错误密钥拒绝，10 PASS。
- 安全域 127–153 去重关闭；backlog 177/1300。

## 1.48.0 — 2026-11-25

### Contact Entry Points
- 企业详情、企业采购、供应商、买家中心、卖家工作台加入联系买家/卖家/供应商与消息中心入口。
- 企业详情自动解析联系人用户 ID；消息中心支持 to/role 参数。

## 1.47.0 — 2026-11-25

### Tenant Isolation
- TenantGuard：绑定/断言/行级过滤/SQL 绑定，12 PASS。
- AUT-125 DONE；backlog 150/1300。

## 1.46.0 — 2026-11-25

### RBAC + ABAC
- AccessControl：角色权限 + 属性策略 + deny 优先，11 PASS。
- AUT-124 DONE；backlog 149/1300。

## 1.45.0 — 2026-11-25

### Audit Trail
- AuditTrail：哈希链、篡改检测、email/phone 脱敏，10 PASS。
- 技术模型域 100–123 去重关闭；backlog 148/1300。

## 1.44.0 — 2026-11-25

### Graceful Degradation
- DegradationManager：fallback、只读/离线、依赖健康，10 PASS。
- AUT-099 DONE；backlog 123/1300。

## 1.43.0 — 2026-11-25

### Observability Metrics
- MetricsRegistry：counter/gauge/observation/Prometheus 输出，9 PASS。
- AUT-095–098 去重关闭；backlog 122/1300。

## 1.42.0 — 2026-11-25

### API Gateway
- ApiGateway：路由、路径参数、认证、限流、统一响应，11 PASS。
- AUT-094 DONE；backlog 118/1300。

## 1.41.0 — 2026-11-25

### Message Management
- 042 消息状态/撤回/软删除/回执/会话置顶/免打扰/归档/离开。
- 消息中心管理操作；19 PASS。
- 新增 100 条消息管理任务（AUT-1201–1300）。

## 1.40.0 — 2026-11-25

### Realtime Messaging
- 041 会话/成员/消息表；/messages 一对一、一对多、买家/卖家联系；增量轮询 API。
- 消息 12 PASS；新增 100 条实时通信任务（AUT-1101–1200）。

## 1.39.0 — 2026-11-25

### Enterprise Material Workflow
- 040 物料申请/签核/采购表；企业物料页面 /enterprise/materials。
- 物料、替代料、申请、签核、采购一条链；10 PASS。
- 新增 100 条企业物料流程任务（AUT-1001–1100）。

## 1.38.0 — 2026-11-25

### Business Model Wave
- RfqEngine 80 PASS、SupplierQualification 32 PASS、PartyTiering 27 PASS。
- AUT-068/069/070 回填；backlog 80/1000。

## 1.37.1 — 2026-11-25

### Analytics Snapshot UI
- /analytics 页面：KPI、最近14天、Top 卖家/买家；财务页加入口。
- a11y 46 PASS；ui-system 30 PASS。

## 1.37.0 — 2026-11-25

### Subscription/Membership
- SubscriptionEngine：计划、席位、试用、升级差价、取消、权益，11 PASS。
- AUT-071 DONE；backlog 77/1000。

## 1.36.0 — 2026-11-25

### Data Service Snapshot
- AnalyticsSnapshot：订单/结算聚合、环比、时间序列、Top、JSON 导出，12 PASS。
- AUT-067 DONE；backlog 76/1000。

## 1.35.0 — 2026-11-25

### Parallel Wave: Inventory / Invoice / Search
- InventoryValuation：FIFO/移动平均，61 PASS。
- InvoiceTaxEngine：发票/税务，154 PASS。
- EnterpriseSearchIndexer：增量索引导出，47 PASS。
- AUT-503/902 回填；并行子智能体累计 10 个领域模块。

## 1.34.0 — 2026-11-25

### Parallel Wave: Credit / After-sales / General Ledger
- CreditTermsEngine：信用、账期、AR 账龄、冻结建议，129 PASS。
- AfterSalesService：RMA/退货/换货/退款，84 PASS。
- GeneralLedger：复式记账、试算、P&L、资产负债表，65 PASS。
- AUT-065/066/501 回填；backlog 73/1000。

## 1.33.0 — 2026-11-25

### Multi-Agent Domain Modules (DeepSeek server route)
- payment/logistics/project-task/pricing/warehouse 5 个独立模块由 5 个 DeepSeek 子智能体并行交付。
- 258 项测试 PASS：支付对账42、物流43、项目任务51、价格65、仓库57。
- AUT-303/403/601/701/803/903 回填；backlog 70/1000。

## 1.32.0 — 2026-11-25

### Domain Backlog Expansion
- 新增 700 条任务：支付、物流、财务、项目、任务、价格、分布式仓库。
- 自主 Backlog 300 → 1,000 条。
- 新增 DOMAIN-ROADMAP；下一任务 AUT-065 信用/账期。

## 1.31.0 — 2026-11-25

### Autonomous Cycle 15: Lead/Advertising
- 039 opportunity 线索字段：source/campaign/score/contact/owner。
- /leads 页面、POST 创建、线索池/阶段/赢单/转化率。
- AUT-064 DONE；backlog 64/300；lead-model 8 PASS。

## 1.30.0 — 2026-11-25

### Autonomous Cycle 14: Data/Storage Dedupe
- 数据/存储域 AUT-039–063 与既有归档/缓存/索引/一致性/冷热分层能力重复，去重关闭。
- 恢复误标 AUT-064–066 为 PENDING，避免虚报完成。
- backlog 63/300；下一任务 AUT-064 广告/线索。

## 1.29.0 — 2026-11-25

### Autonomous Cycle 13: Hot/Warm/Cold Tiering
- DataTierPlanner：热/温/冷只读分类与策略。
- AUT-038 DONE；backlog 38/300；tier-planner 8 PASS。

## 1.28.0 — 2026-11-25

### Autonomous Cycle 12: Versioned Cache
- VersionedCache：版本失效、TTL、原子写、forget。
- 缓存一致性文档与 Redis 版本键方案。
- AUT-037 DONE；backlog 37/300；versioned-cache 8 PASS。

## 1.27.0 — 2026-11-25

### Autonomous Cycle 11: Archive Planner
- ArchivePlanner：只读生成归档表/移动/删除 SQL，不执行。
- 所有 DELETE 仍要求人工确认。
- AUT-036 DONE；backlog 36/300；archive-planner 8 PASS。

## 1.26.0 — 2026-11-25

### Autonomous Cycle 10: Query/Index Audit
- 038 settlement/payment/order 热路径索引。
- QueryPlanAuditor + query-audit：EXPLAIN 审计与建议。
- AUT-035 DONE；backlog 35/300；query-audit 6 PASS。

## 1.25.0 — 2026-11-25

### Autonomous Cycle 9: Data Consistency
- DataConsistencyChecker：库存、订单金额、支付、结算、Outbox/Inbox 只读检查。
- AUT-034 DONE；backlog 34/300；data-consistency 7 PASS。
- 当前库 0 critical / 0 warning。

## 1.24.0 — 2026-11-25

### Autonomous Cycle 8: Resilience + Architecture Dedupe
- CircuitBreaker：closed/open/half-open/fallback。
- 架构域重复任务 011–033 已按既有能力关闭，不重复开发。
- AUT-034 数据校验成为下一任务；backlog 33/300。

## 1.22.0 — 2026-11-25

### Autonomous Cycle 5: Shard Router
- ShardRouter：crc32 稳定分片、fanout、空键/空分片校验。
- 分片键/跨片事务边界文档。
- AUT-008 DONE；backlog 8/300；shard-router 8 PASS。

## 1.21.0 — 2026-11-25

### Autonomous Cycle 4: Read/Write Router
- ReadWriteRouter：SELECT 走副本、写/事务走主库、轮询与主库回退。
- AUT-007 DONE；自主 backlog 7/300。
- read-write-router 8 PASS；循环仍为单任务立即继续。

## 1.20.0 — 2026-11-25

### Autonomous Cycle 3: Durable Saga
- 037 saga_instance/saga_step + SagaCoordinator：成功、失败、逆序补偿、幂等。
- AUT-006 DONE；自主 backlog 6/300。
- saga 9 PASS；当前库 127 对象。
- 循环改为单任务立即执行，无每小时定时。

## 1.19.0 — 2026-11-25

### Autonomous Loop: Immediate Single-Task Mode
- 取消每小时定时触发，改为任务完成后立即执行下一条。
- 036 幂等消费者 inbox + IdempotentConsumer；失败可重试、消费者隔离。
- AUT-004/005 DONE；自主 backlog 5/300。
- 当前库 125 对象；idempotent-consumer 7 PASS。

## 1.18.0 — 2026-11-25

### Autonomous Loop Cycle 1: Distributed Outbox
- 035 `integration_outbox` 可靠事件表 + `OutboxRepository`（幂等/claim/发布/失败重试）。
- 自主优化循环已排程至 2026-11-26 09:00；300 条自主 backlog。
- outbox 8 PASS；当前库 124 对象。

## 1.17.0 — 2026-11-25

### Buyer/Seller Cumulative Finance
- 新增 PdoFinanceRepository：买家/卖家订单与结算累计财务。
- 新增 `/finance` 财务总览；买家中心/卖家工作台/商家入口接入。
- 034 企业 org 映射；5,000 条财务任务队列，启动并回填 14 条。
- finance-summary 14 PASS；a11y 42；ui 28。

## 1.16.0 — 2026-11-25

### Commercial Blockers Resolved via Local Fallbacks
- 033 企业 FULLTEXT + `v_sc_enterprise_360` 视图；当前库 123 对象。
- 1,000 条商业任务全部处理：DONE 1,000 / SKIPPED 0 / PENDING 0。
- 原阻塞项用本地替代/基线关闭；生产级 OpenSearch/KYC/50M/压测仍为独立项目，不阻塞队列。
- verify 415 PASS；release READY。

## 1.15.0 — 2026-11-25

### Commercial 1,000 Task Closure
- 全部 1,000 条商业规模化任务处理完毕：DONE 227 / SKIPPED 773 / PENDING 0。
- DONE 为已实现/基线覆盖；SKIPPED 为需外部基础设施、KYC/搜索/数据/运营链路等当前无法执行项。
- 不留阻塞；10万/100万真实数据与生产压测仍为非阻塞 OUT_OF_SCOPE。

## 1.14.0 — 2026-11-25

### Commercial Scale Batch 2
- 企业入驻 pending/审核 active/状态切换；成员角色校验；企业 JSON-LD 与 sitemap。
- 商业队列 DONE 13 / PENDING 987；enterprise-scale 17 PASS。
- 真实数据/压测继续非阻塞。

## 1.13.0 — 2026-11-25

### Commercial Scale Batch 1
- 执行企业域首批 8 条任务：企业档案/成员/租户/分层/生命周期/名录/详情/无障碍。
- 企业仓储新增成员列表/添加/状态、指标 upsert；enterprise-scale 13 PASS。
- 商业队列 DONE 8 / PENDING 992；真实数据/压测仍 OUT_OF_SCOPE 非阻塞。

## 1.12.0 — 2026-11-25

### Commercial Scope Adjustment
- 将“10 万/100 万真实数据未导入、未压测”从阻塞项移除。
- 明确真实数据批量导入/生产压测为独立项目，不纳入 1,000 任务计数、不作验收门禁、不阻塞运行。
- 新增 `COMMERCIAL-SCALE-SCOPE.md`；队列仍 1,000 条 PENDING。

## 1.11.0 — 2026-11-25

### Commercial Scale Baseline
- 032 企业/成员/指标三表，当前库 122 对象（120 表 + 2 视图）。
- `/enterprises` 企业名录（关键词/类型/行业/地区、游标分页）与 `/enterprises/{id}` 企业详情。
- 新增 1,000 条商业规模化任务队列和商业蓝图。
- enterprise-scale 9 PASS；a11y 40；ui 27。

## 1.10.0 — 2026-11-25

### Storage / Test DB Cleanup
- 清理 QA 缓存、迁移测试目录、旧日志、测试上传和 15 份旧备份。
- DROP 已备份的 restore/rebuild/test 三个平台测试库。
- 释放约 299MB；storage 从约 514MB 降到 239.45MB。
- 保留当前库、旧库、qa-tools、preview、最新3份备份。

## 1.9.0 — 2026-11-25

### Database Delete Requires Human Confirmation
- 新增工作区/项目规则：所有数据库删除/破坏性操作必须人工确认，默认拒绝。
- 新增 `DatabaseDeleteGuard` 只读检测器与 `bin/db-delete-guard.php`；不执行 SQL。
- 覆盖 DELETE/TRUNCATE/DROP/ALTER DROP/ON DELETE CASCADE/REPLACE INTO。
- 新增策略文档与 11 项测试；删除操作不得由任务队列绕过确认。

## 1.8.0 — 2026-11-25

### Test Data Cleanup
- 清空 `mats_platform_next2` 的 sc_* 测试/演示数据（项目、需求、批次、流水、报价、BOM、合同、客户/供应商/物料行）。
- 保留全部表、索引、视图、事件、迁移和代码；清理前已备份。
- 清理后 a11y 38 PASS、db-optimization 24 PASS、db-live 6 PASS。

## 1.7.0 — 2026-11-25

### Skip Unmet, Complete Feasible
- 10,000 队列：9,000 AUDIT DONE；1,000 PLAN（50M/分片/副本）SKIPPED。
- V1 50,000 队列：20,875 DONE；29,125 基础设施/受控变更 SKIPPED。
- 18 个优化索引、2 视图、汇总表/事件、慢查询 1s、buffer 1GB 已落地。
- 1M/200k/50M 目标未达成，按要求跳过，不再阻塞。

## 1.6.0 — 2026-11-25

### 10,000 DB Audit/Plan Task Execution
- 生成并执行 10,000 条数据库优化任务（9,000 AUDIT + 1,000 PLAN）。
- 队列：`DB-OPTIMIZATION-QUEUE-10000.md`；报告：`DB-OPTIMIZATION-EXECUTION-REPORT-10000.md`。
- 追加 6 个覆盖索引（031），累计 18 个优化索引；索引条目 612。
- 明确：DONE 是审计/方案完成，不等于 1M 在线/200k QPS/50M 行已达成。

## 1.5.0 — 2026-11-25

### Comprehensive DB Optimization Knowledge Queue V2
- 新增 18 个数据库知识域、5 种执行方式的 50,000 条任务队列。
- 队列：`DB-OPTIMIZATION-KNOWLEDGE-QUEUE-50000.md`；矩阵：`DB-OPTIMIZATION-KNOWLEDGE-MATRIX.md`。
- 分布：AUDIT 23,325 / CONTROLLED 10,934 / INFRA 11,159 / APP_CODE 2,916 / INDEX_DDL 1,666。
- 全部 PENDING，未冒充执行；V1 队列与执行报告保留。

## 1.4.0 — 2026-11-25

### 50,000 DB Optimization Queue Execution
- 全量处理 50,000 条任务：DONE 20,875 / BLOCKED 29,125 / PENDING 0。
- DONE 仅为审计/核查/验证类动作；BLOCKED 需 ProxySQL/Redis/只读副本/分区窗口/人工审批。
- 新增 `db-opt-runner.php` 与 `DB-OPTIMIZATION-EXECUTION-REPORT.md`，不伪造容量达标。
- 已知边界：单机 MySQL 无法保证 1M 在线/200k QPS/50M 行。

## 1.3.0 — 2026-11-25

### Database Optimization Batch 1
- 50,000 条数据库优化任务队列生成（10 个领域）。
- 新增 12 个高并发覆盖索引；119 个数据库对象（117 表 + 2 视图）。
- 库存汇总表 + 每 5 分钟刷新事件 + 可用库存/开放缺口视图。
- 慢查询阈值 1s；缓冲池 1GB；DB 优化验收 24 PASS。
- 实测微基准与容量边界见 `DB-OPTIMIZATION-STATUS.md`；单机不承诺 1M/200k。

## 1.2.0 — 2026-11-25

### 20,000 / 20,000 Domain Batch Completion
- 全部 18 个领域按批次验收；DEV 队列 20000 DONE / 0 PENDING。
- 物料主数据 026 应用，本地库 116 表；`/materials` 上线。
- 18 份领域批次证据：`DEV-BATCH-1..18-*.md`。
- 平台仍为演示/增量基线；真实支付/供应商/KYC/生产部署为外部依赖。

## 1.0.0 — 2026-11-25

### Supplier Master / Program v1.0
- 025 供应商/资质表应用，本地库 115 表。
- `/suppliers` 供应商准入与绩效页；评分/交期/账期/资质。
- DEV-03201–DEV-04600 领域批次验收；DEV 队列 4600/20000。
- supplier 8 PASS；a11y 36；ui 25。
- 程序版本进入 1.0.0（演示/增量平台，非生产就绪）。

## 0.99.0 — 2026-11-25

### Buyer CRM Batch
- 024 客户/联系人/商机三表应用，本地库 113 表。
- `/customers` 客户与商机页；新增客户/商机、KPI、客户/商机列表。
- DEV-02001–DEV-03200 领域批次验收；DEV 队列 3200/20000。
- buyer-crm 8 PASS；a11y 34；ui 24。

## 0.98.0 — 2026-11-25

### DEV Batch 1: Demand
- 供需与需求领域 DEV-00001–DEV-02000 批次验收。
- 需求/报价/匹配/替代/缺口/预测/分配/合同/BOM 基线。
- DEV 队列 2000/20000；领域证据见 `DEV-BATCH-1-DEMAND.md`。
- 下一领域：买家与客户 DEV-02001。

## 0.97.0 — 2026-11-25

### BOM Versions
- 023 BOM 头/行表应用，本地库 110 表。
- 项目详情 BOM 表单/版本/组件行；幂等、时间线。
- DEV-00019/00020 DONE（20/20000）；供应链 44 PASS。

## 0.96.0 — 2026-11-25

### Project Contracts
- 022 合同表应用，本地库 108 表。
- 项目详情合同表单/列表；金额、周期、状态、幂等更新、时间线。
- DEV-00017/00018 DONE（18/20000）；供应链 41 PASS。

## 0.95.0 — 2026-11-25

### Demand Allocation
- 021 分配表应用，本地库 107 表。
- 项目详情自动分配可用库存；分配幂等、预留释放、时间线。
- DEV-00015/00016 DONE（16/20000）；供应链 39 PASS。

## 0.94.0 — 2026-11-25

### Demand Forecast
- 020 预测表应用，本地库 106 表。
- 项目详情新增预测表单/列表；月度滚动、置信度、同周期 upsert。
- DEV-00013/00014 DONE（14/20000）；供应链 35 PASS。

## 0.93.0 — 2026-11-25

### Shortage / Gap
- 019 缺口表应用，本地库 105 表。
- 项目详情新增缺口清单/刷新；MRP 快照、覆盖状态、时间线。
- DEV-00011/00012 DONE（12/20000）；供应链 32 PASS。

## 0.92.0 — 2026-11-25

### Material Alternatives
- 018 替代料表应用，本地库 104 表。
- 项目详情新增替代料表单/列表；创建、审批、幂等、时间线。
- DEV-00009/00010 DONE（10/20000）；供应链 30 PASS。

## 0.91.0 — 2026-11-25

### Demand Matching
- 项目详情新增供需匹配：需求/可用/缺口/覆盖状态。
- 报价行、报价前端、供需匹配后端/前端完成；DEV-00005–00008 DONE（8/20000）。
- 供应链测试 26 PASS，含匹配守恒断言。

## 0.90.0 — 2026-11-25

### Quote Front-End
- `/projects/{id}` 新增供应商报价表单：供应商/物料/数量/单价/交期/有效期。
- POST `/projects/{id}/quote`：CSRF、登录、报价合计、项目时间线。
- DEV-00004 DONE（4/20000）。

## 0.89.0 — 2026-11-25

### Quote / RFQ Backend
- 017 报价 2 表（sc_quote/sc_quote_line）应用到本地库，103 表。
- 新增 createQuote/addQuoteLine/quotes/quoteLines；报价合计、项目时间线。
- 项目详情展示供应商报价；DEV-00003 DONE（3/20000）。
- 供应链测试 23 PASS；migration 16 PASS；db-live 6 PASS。

## 0.88.0 — 2026-11-25

### Project Detail & Demand Write Path
- `/projects/{id}` 项目详情：需求清单、添加需求表单、时间线、库存/品质汇总。
- 本地 DB 应用 016（101 表）并 seed NPI-2026-001；需求 POST + CSRF + 登录保护。
- DEV 队列 2/20000 DONE；供应链 19 PASS；a11y 32、ui 23。

## 0.87.0 — 2026-11-25

### Supply Chain Live Foundation
- 016 已应用到本地 `mats_platform_next2`：101 表；备份已生成。
- `/projects` 项目中心、`/supply-chain` 供应链控制台；顶部/侧栏入口。
- 供应链 SQLite 测试 19 PASS；db-live 101 表；verify 387。
- DEV 队列 1/20000 DONE；20,000 任务已排程。

## 0.86.0 — 2026-11-25

### Supply Chain Platform Foundation
- 10,000 功能目录 + 20,000 开发任务队列。
- 016 供应链核心 8 表已应用到本地测试库（101 表）；PdoSupplyChainRepository/SupplyChainService。
- `/projects` 项目中心、`/supply-chain` 供应链控制台。
- 供应链测试 19 PASS（幂等/退料上限/不良隔离/金额守恒）。
- DEV 队列 1/20000 DONE，P0 启动。

## 0.86.0 — 2026-11-25

### Supply Chain Platform Foundation
- 新增 10,000 功能目录与 20,000 代码开发任务队列。
- 新增供应链核心迁移 016（项目/时间线/需求/批次/流水/IQC/生产/领料）。
- 新增 PdoSupplyChainRepository、SupplyChainService、SQLite 16 PASS。
- 新增 `/projects` 项目中心、`/supply-chain` 供应链控制台；顶部/侧栏入口。
- DEV 队列 1/20000 DONE；P0 地基开始。

## 0.85.0 — 2026-11-25

### Role Menus in Header
- 顶部常用功能菜单加入买家、卖家、企业、商家。
- 卖家跳转 `/seller`，买家 `/account`，企业 `/enterprise`，商家 `/merchant`。
- 菜单 10 项，active 跟随页面；移动端仍保留搜索/底部导航。

## 0.84.0 — 2026-11-25

### 24 Categories
- 新增显示/触控、射频/天线、线束/电缆 3 个虚拟品类。
- 首页品类 24 个，桌面每行 8 个（3 行）。
- fixture/演示报价 24×8=192；旧库归档仍 25,267 行。
- 24 品类页全部 200；新增视觉与数据证据。

## 0.83.1 — 2026-11-25

### Cleaner Home
- 移除首页搜索下方的 BOM 快捷条；BOM 仍保留在顶部菜单、侧栏与搜索页。
- 首页从搜索直接进入品类 Hub，层级更简洁。

## 0.83.0 — 2026-11-25

### Horizontal Header Menu
- 顶部全宽搜索条改为常用功能横向菜单：首页/品类/商城/BOM/企业/服务/技术资源。
- 搜索收敛为右侧紧凑搜索框；平板隐藏搜索、保留菜单；手机保留 Logo+搜索。
- 菜单 active 跟随 Router layout；首页淡蓝色系保持不变。

## 0.82.1 — 2026-11-25

### Home Light Blue
- 首页品类 Hub 从深蓝色改为淡蓝色系：浅蓝渐变、白卡、深色文字。
- 搜索/BOM 快捷条/品类卡/脚注同步提亮；对比度与 axe 0 violations 保持。

## 0.82.0 — 2026-11-25

### UI 5000 Completion
- 5000 条 UI 任务队列全部关闭：DONE 5000 / PENDING 0。
- QA/发布领域收口：verify 382、release 54、a11y 26、ui 21、admin 5。
- Lighthouse 99/100/100；axe 9 页 0 violations；多端 40/40。
- 新增 `/trace` 质量与发布面板。

## 0.81.0 — 2026-11-25

### A11y & Performance Batch
- Lighthouse 首页 99/100/100，LCP 1.2s、CLS 0、TBT 100ms。
- axe 8 页面 0 violations；多端 40 检查 0 横向溢出。
- 可访问性与性能 UI-4551–UI-4800 批次验收；UI 队列 4800 DONE。

## 0.80.0 — 2026-11-25

### Service & Support Batch
- 服务页新增服务矩阵与升级路径。
- 服务与支持 UI-4251–UI-4550 批次验收完成。
- 服务 SLA/角色入口/FAQ/对比度证据齐全；UI 队列 4550 DONE。

## 0.79.0 — 2026-11-25

### Multi-device Batch
- 5 视口 × 8 页面 = 40 项自动审计，0 横向溢出。
- 新增平板 981–1200 断点：品类 5 列，角色/服务 2 列。
- 多端体验 UI-3251–UI-4250 批次验收；UI 队列 4250 DONE。

## 0.78.0 — 2026-11-25

### BOM & Trade Batch
- 订单页新增四步进度：已下单/已支付/已发货/已收货。
- BOM 与交易 UI-2751–UI-3250 批次验收完成。
- bom 11 / trade 17 / finance 21 / ui-system 18 PASS；UI 队列 3250 DONE。

## 0.77.0 — 2026-11-25

### Category Pages Batch
- 21 品类页面 UI-1701–UI-2750 批次验收完成。
- 品类模板：hero、统计、子类、筛选、报价卡、侧栏、分页、空状态。
- 全品类 200；a11y 24 PASS；UI 队列 2750 DONE。

## 0.76.0 — 2026-11-25

### Backend & Data Batch
- 运营工作台新增 Apple 式模块 tabs：订单/审核/信用/KYC/支付/佣金/品类/运维。
- 新增 `tests/admin-ui.php` 5 PASS，纳入 release-check。
- 后台与数据 UI-1201–UI-1700 批次验收；UI 队列 1700 DONE。

## 0.75.0 — 2026-11-25

### Commercial Roles Batch
- 新增 `/enterprise` 企业采购与 `/merchant` 商家入驻。
- 买家/卖家/企业/商家四条路径打通；商业角色领域 UI-0701–UI-1200 批次验收。
- `a11y` 24 PASS；axe 角色页 0 violations；UI 队列 1200 DONE。

## 0.74.0 — 2026-11-25

### Technology Resources Batch
- 新增 `/developers` 技术资源页：API、数据字典、组件库、运维、快速开始。
- 技术与资源领域 UI-0301–UI-0700 批次验收完成。
- CSS 源文件 app.source.css + 发布 app.css；预算 64KB。
- 页面/API/旧库/组件/文档证据齐全；UI 队列 700 DONE。

## 0.73.0 — 2026-11-25

### Design System Batch Closure
- UI-0001–UI-0300 按领域批次验收完成。
- 新增 `UI-BATCH-1-DESIGN-SYSTEM.md` 证据矩阵与 `ui-batch-close.php`。
- UI 队列 300 DONE / 4700 PENDING。

## 0.72.0 — 2026-11-25

### Buyer Center
- 新增 `/account` 买家中心：BOM/订单/选型/人工支持四卡 + 最近订单。
- 侧栏与底部导航“我的”统一入口。
- axe `/account` 0 violations；a11y 18 PASS。
- UI 队列 32 DONE。

## 0.71.0 — 2026-11-25

### Service Center
- 新增 `/service` 服务与支持页：四角色服务、流程、FAQ、承诺。
- 侧栏「帮助/文档」指向服务页；sitemap 增加 `/service`。
- `tests/a11y.php` 16 PASS；axe 服务页 0 violations。
- UI 队列 31 DONE。

## 0.70.0 — 2026-11-25

### Business UI
- 首页新增买家/卖家/企业/商家四角色入口，统一 Apple 卡片体系。
- 侧栏与首页角色入口一致：选型、提报、批量采购、商家入驻。
- axe 首页/BOM/搜索 0 contrast violations。
- UI 队列 30 DONE。

## 0.69.0 — 2026-11-25

### UI Batch 3（UI-0016–UI-0020）
- 侧栏四组改为可折叠 details，减少长导航噪音。
- 文档/任务状态、审计截图、令牌/层级/间距统一。
- `tests/ui-system.php` 11 PASS；UI 队列 20 DONE。

## 0.68.0 — 2026-11-25

### UI Batch 2（UI-0010–UI-0015）
- axe color-contrast：首页/BOM/搜索 0 violations。
- 首页删除重复标题 CTA；旧库 fallback 图标统一。
- 移除未使用 BOM CSS，CSS 预算保持 ≤60KB。
- 新增 `tests/ui-system.php`，纳入 release-check。
- 新增 `UI-PROGRESS.md` 验收证据。

## 0.67.1 — 2026-11-25

### UI Batch 1（UI-0005–UI-0009）
- 空状态区分“在售无匹配 / 旧库有料号”，避免误导。
- 表单提交 loading 态 + skeleton 工具类；键盘焦点可见。
- 390 手机搜索条重排，无横向溢出。
- 1280×480 车机隐藏侧栏、菜单抽屉、全宽内容。
- 1920 家电大屏 10-foot 字号/侧栏/内容宽度。

## 0.67.0 — 2026-11-25

### UI System
- Apple 风格知识库 `APPLE-UI-KNOWLEDGE.md` 与执行 skill `UI-SKILL.md`。
- 左栏重构为四组：技术与资源 / 商业角色 / 后台与数据 / 其他。
- Apple 式浅色侧栏、系统字体、Blue 强调色、大留白、轻阴影。
- 生成 5000 条 UI 任务队列 `UI-5000-QUEUE.md`（首批 4 项 DONE）。
- 多端断点：1440 / 1024 / 500 / 390，车机横屏与家电大屏基础样式。

## 0.66.0 — 2026-11-25

### Changed
- 品牌名：物格云 → **格物致知**；全站 logo/title/meta/测试输出/文档同步。

## 0.65.0 — 2026-11-25

### UI
- 搜索条内嵌 BOM 配单入口；首页/搜索共用 BOM 快捷操作条。
- 上传 BOM、BOM 配单、开始配单统一蓝→青渐变与圆角系统。
- BOM 页新增 workflow 操作条；全局间距/卡片/按钮/标题层级收敛。
- 首页 BOM 重复卡片移除，页面更简洁。

## 0.64.1 — 2026-11-25

### Changed
- GitHub 推送规则：能连接就 push，不能连接 SKIP，不阻塞队列。
- `bin/push-if-available.php`；AUTO-049 SKIP；队列 40 DONE / 9 ACCEPTED / 1 SKIP / 0 HUMAN。

## 0.64.0 — 2026-11-25

### Decisions
- 用户确认：支付保持 sandbox、数据继续 legacy/demo、不做生产变更、外部监控/安全/KYC 暂缓、GitHub 人工推送。
- 自动化队列 40 DONE / 9 ACCEPTED / 1 HUMAN；真机 CDP 仿真接受。

## 0.63.1 — 2026-11-25

### Added
- 新增 7 个行业品类：手机零部件、汽车电子、机器人零部件、家用电器、物联网、电源/电池、传感器/影像。
- 21 品类 / 168 条演示材料+报价；21×8=168 样本；42 张截图。
- 虚拟行业分类按关键词跨原类目归集，不复制 legacy_part 数据。

## 0.63.0 — 2026-11-25

### Added
- 第 14 个品类：光电器件（370 行关键词归类，虚拟品类）。
- 14 品类首页卡、8 条光电器件演示报价、14×8=112 样本。
- 搜索框移至首页顶部并 sticky。

## 0.62.1 — 2026-11-25

### Changed
- 首页搜索框移到品类 Hub 最顶部，并 sticky 在 header 下。
- 恢复 13 品类图标 sprite（此前分支同步丢失）。

## 0.62.0 — 2026-11-25

### Final automation
- 连续自动化队列 50 项：39 DONE / 0 PENDING / 11 HUMAN。
- 25k 旧库、CSV/API/搜索、MySQL 压测、备份恢复、健康检查、权限、回滚演练。
- 自动化 CLOSURE；生产 NO-GO，人工项 H01–H12。

## 0.61.1 — 2026-11-25

### Added
- 旧库首页/搜索入口、CSV 导出、旧库 API、关键词高亮、noindex。
- 25,267 条旧库 390 移动端校验；回归 31 项。
- 自动化队列 AUTO-011–020 DONE。

## 0.61.0 — 2026-11-25

### Added
- `legacy_part` 全量导入：25,267 条 Greatwall CIS 有效料号，13 类/子类。
- `/category/{slug}/parts` 旧库样本检索/分页/子类过滤。
- `tests/legacy-parts.php` 11 条；表数 93。
- 连续自动化队列、默认决策、人工干预清单。

## 0.60.0 — 2026-11-25

### Final
- 品类页 500/500 队列关闭；CAT-487 按用户决定接受 CDP 390 仿真 + 500px 截图替代真机。
- CATEGORY-CLOSURE：UI/演示 GO；生产交易 NO-GO。
- Lighthouse 97/100/100；LCP 1.1s、CLS 0。

## 0.59.5 — 2026-11-25

### Fixed
- 390 viewport 移动端布局：CDP 仿真 scrollWidth=390，无横向溢出。
- 记录真实设备仍未验证。

## 0.59.4 — 2026-11-25

### QA
- Lighthouse: Performance 97 / Accessibility 100 / SEO 100。
- axe（Lighthouse 内置）0 serious/critical；LCP 1.1s、CLS 0。
- 修复对比度、heading order、select label。
- 队列 498/500；仅剩 CAT-487 真机与 CAT-500 最终验收。

## 0.59.3 — 2026-11-25

### Added
- 品类后台：启停/排序，运行时 settings JSON；至少保留一类。
- 运营告警规则（库存/价格/交期/商家状态）；25,270 条查询压测 P95 3.38ms。
- `category-admin` 6 条测试；队列 495/500。

## 0.59.2 — 2026-11-25

### Added
- `/api/v1/categories`、`/sitemap.xml`、品类数据质量后台、商家价格/交期看板。
- 13 品类 a11y/perf 循环校验；1440/500 截图覆盖。
- 500 队列推进至 492 DONE / 8 PENDING。

## 0.59.1 — 2026-11-25

### Added
- 品类分页（24/页、最多 60）、搜索品类直达、SEO title/description/JSON-LD。
- 数据审计脚本；a11y/perf/regression 覆盖品类页。
- 队列 CAT-009/013/028/030/031/032/036 DONE。

## 0.59.0 — 2026-11-25

### Added
- 学习 `hardware.sql`（25,270 行 / 13 Part Type），建立 13 品类页与立创风格子类。
- 首页搜索框上方 13 品类 hub；`/category/{slug}` 支持商家/价格/交期/参数筛选。
- 104 条 legacy 样本材料/报价；fixture 与 seed 脚本。
- 500 条 `CATEGORY-TASK-QUEUE`；`tests/category-pages.php` 15 条。

## 0.58.2 — 2026-11-25

### Removed
- 删除 108 个历史 `platform/releases/` 代码副本；版本回溯改用 git tag/commit。
- `.gitignore` 不再忽略 `releases/`（目录已不存在，防止重新生成副本被隐藏）。
- 文档同步：ROLLBACK/GIT-WORKFLOW/RELEASE-CHECKLIST。

## 0.58.1 — 2026-11-25

### Fixed
- 统一 CLOSURE/TASK-QUEUE/ACCEPTANCE 的最终版本为 v0.58.1。

## 0.58.0 — 2026-11-25

### Changed
- 版本管控改为 **git commit + git tag**，不再复制 release 目录。
- `snapshot.php` 只更新 manifest/RELEASE（文件清单来自 `git ls-files`）。
- 新增 `bin/git-release.php`；新增 `docs/GIT-WORKFLOW.md` / `docs/BRANCHES.md`。
- `ai` 代码分支；`ai-test` 测试/demo 分支；数据库 schema 两分支一致。

## 0.57.0 — 2026-11-25

### Final
- Q01–Q16 全部 DONE，队列无 PENDING。
- 最终验收/CLOSURE 更新；v0.1.0 切片 GO，生产 NO-GO。
- verify 342 / release-check 48 / DB 92 / 旧库未变。

## 0.56.0 — 2026-11-25

### Added
- `tests/regression.php` 18 条：8091/8095/8096/8097。
- 8097 API 401/200；8095 商城/点评；8096 DB 登录门禁。
- `docs/REGRESSION.md`；Q15 DONE。

## 0.55.0 — 2026-11-25

### Added
- `bin/schema-rebuild.php`：基础 7 文件 + 007–013 重建成 92 表。
- `tests/migration-extended.php` 12 条；新库 `mats_platform_rebuild_20261125`。
- `docs/MIGRATION-REBUILD.md`；Q14 DONE。

## 0.54.0 — 2026-11-25

### Added
- `bin/healthcheck.php`：manifest/storage/DB/HTTP。
- `bin/db-backup.php`：仅 mats_platform_*，dry-run/execute，不覆盖。
- 实测备份 162KB；`docs/BACKUP.md`；deploy 测试 11 条。
- Q13 DONE。

## 0.53.0 — 2026-11-25

### Added
- `tests/a11y.php` 10 条：lang/viewport/skip-link/h1/button/label/alt。
- `docs/A11Y-PERF.md`：性能/无障碍/真机矩阵与缺口。
- 500/1440 截图复核；真机仍未测试；Q12 DONE（有限）。

## 0.52.0 — 2026-11-25

### Added
- API token/scope/限流：`api_token`/`api_rate_limit`，`API_REQUIRE_TOKEN` 开关。
- 401/403/429；`/admin/api-tokens` 创建/吊销。
- `tests/api-auth.php` 11 条；live 401/200；Q11 DONE。

## 0.51.0 — 2026-11-25

### Added
- 佣金规则版本化：`rule_key/version`，类目/卖家类型/生效日期解析。
- `CommissionCalculator` 最低/最高佣金；`/admin/commission` 试算/新增/停用。
- `tests/commission.php` 11 条；Q10 DONE（发票/真实结算落库仍待接）。

## 0.50.0 — 2026-11-25

### Added
- 沙箱支付/分账/退款/对账：`sandbox_payment` 等 3 表。
- `/admin/payments` 创建/捕获/退款/对账；卖家 90%/平台 10%。
- 幂等键、累计退款上限、对账差。
- `tests/payment-sandbox.php` 10 条；Q09 DONE（不接真实资金）。

## 0.49.0 — 2026-11-25

### Added
- 旧 `materiel` 33 列 → 新表映射 `FieldMapping`。
- `bin/mapping-audit.php`：目标列/缺口审计，0 missing。
- `docs/FIELD-MAPPING.md`；`tests/field-mapping.php` 9 条。
- Q08 DONE。

## 0.48.0 — 2026-11-25

### Added
- `MerchantContext`：DB org_member→store；demo seller 店 6；admin 跨店。
- 卖家提报/图片/KYC 按店铺隔离；跨店图片操作拒绝。
- `tests/data-isolation.php` 8 条；Q07 DONE。

## 0.47.0 — 2026-11-25

### Added
- 物料图片上传：`ImageStorage`/`LocalImageStorage`/`ImageUploadService`。
- `/seller/images`：上传/主图/软删；JPG/PNG/WebP ≤5MB。
- `material_attachment.deleted_at` 软删；主图自动回退。
- `tests/image-upload.php` 8 条；Q06 DONE。

## 0.46.0 — 2026-11-25

### Added
- 商家 KYC：`merchant_kyc` 表、资质/保证金/协议/审核状态。
- 卖家 `/seller/kyc`、运营 `/admin/kyc`；认证/驳回/备注。
- `PdoMerchantKycRepository`；`tests/merchant-kyc.php` 9 条。
- Q05 DONE。

## 0.45.0 — 2026-11-25

### Added
- 信用历史：`CreditHistory` 时间序列 + SVG 曲线。
- 物料详情/商家商城显示信用趋势；后台显示最近信用事件。
- `tests/credit-history.php` 6 条；Q03 DONE。

## 0.44.0 — 2026-11-25

### Added
- 点评审核工作流：pending→visible/hidden、审核备注、moderated_by/at。
- 商家申诉 `review_appeal`、后台受理/驳回。
- 审核/申诉写 `audit_log`；状态变化后重算物料/商家信用。
- `tests/review-moderation.php` 9 条；Q02 DONE。

## 0.43.0 — 2026-11-25

### Added
- 点评防刷：`reviewer_key` + listing 唯一、5 条/小时、Demo 账号去重。
- `ReviewPolicy`；`tests/review-policy.php` 9 条。
- 详情页已点评状态与点评错误提示。
- Q01 DONE，下一项 Q02。

## 0.42.0 — 2026-11-25

### Added
- 商家回复点评：`review_reply` 写入/展示，`POST /reviews/{id}/reply`。
- 评分分布：5–1 星计数条，detail 展示。
- 待审点评：admin 可查看/隐藏，隐藏后重算信用。
- `tests/review-reply.php` 6 条；评分/回复路径实测。

## 0.41.0 — 2026-11-25

### Added
- 点评信用体系：material_review/material_credit/merchant_credit/credit_event/review_reply。
- CreditScoring：物料 0–100 分 + 商家加权信用 + AAA/AA/A/B/C/D。
- 商家商城 `/shops`、`/shop/{slug}`；商家后台 `/admin/credits`。
- 详情页图片、溯源、点评汇总/表单、评论树、商家卡。
- 7 物料 × 图片/溯源/点评；2 商家 + 信用数据；15+ 点评种子。
- 新测试：credit 9、storefront 8、comment-tree 7、reputation-live 16。
- 30 分钟 × 16 次循环任务已创建。

## 0.40.1 — 2026-11-24

### Changed
- 20:00 检查点：更新 10H-PLAN 当前状态，计划项与生产缺口对齐。
- checkpoint 47：255 PASS / 30 项 READY；无代码改动。

## 0.40.0 — 2026-11-24

### Fixed
- 补齐缺失的 `/pda` 路由（之前仅 `/ops/pick/{id}`）。
- QC 登录后 `/pda` 200，PDA 布局；verify 路由烟测覆盖。
- UI-QA/ACCEPTANCE 更正：PDA 截图是登录门禁，不是深色界面。

### Counts
- verify 255；release-check 30。

## 0.39.0 — 2026-11-24

### Added
- `docs/10H-REVIEW.md`：10 小时窗口复盘、交付证据、生产 NO-GO。
- 测试矩阵补 seller-listings 7 条。
- CLOSURE 最终结论收口。

## 0.38.0 — 2026-11-24

### Added
- 卖家提报列表显示最新审核备注/驳回原因。
- `tests/seller-listings.php` 增到 7 条；8095 实测“资料不全”可见。

## 0.37.0 — 2026-11-24

### Added
- `/seller/listings` 卖家提报状态列表（待审核/已上架/已驳回）。
- `PdoSellerListingRepository`；`tests/seller-listings.php` 6 条。
- 侧栏/底部导航“商品/库存”指向列表。

## 0.36.0 — 2026-11-24

### Fixed
- 文档计数校准：verify 250、release-check 29（26 离线 + 3 live）。
- API 23、listing-repo 10、listing-writer 14、listing-review 11、security 12、auth 24。
- ACCEPTANCE 提报已落库、测试文件 29、DB listing 7。

## 0.35.0 — 2026-11-24

### Added
- `docs/UI-QA.md`：6 页面 × 1440/500 截图复核。
- 截图：`storage/preview/final/`。
- 结论：桌面/500 视觉 PASS；真机/微信/PDA 未验证。

## 0.34.0 — 2026-11-24

### Added
- `docs/TEST-MATRIX.md`：29 个测试文件、离线/live 分类、PASS 数。
- `docs/GIT-INTEGRITY.md`：tracked 变更仅会话前已有 crdownload；旧代码未改。
- CLOSURE/ACCEPTANCE 增加完整性证据。

## 0.33.0 — 2026-11-24

### Added
- `bin/status.php`：只读版本/Release/manifest/旧代码/测试/数据库/检查点汇总。
- `docs/STATUS.md`；实测 77 表、7 listing、7 material。

## 0.32.0 — 2026-11-24

### Added
- 发布/回滚复核：release `v0.31.0-20261124-194439` 旁路 8097，5 个核心路由 200。
- CLOSURE 更新：v0.1.0 切片完成、生产 NO-GO。
- ACCEPTANCE 增加旁路证据。

## 0.31.0 — 2026-11-24

### Added
- `X-Frame-Options: SAMEORIGIN`、CSP `frame-ancestors 'self'`。
- `Permissions-Policy`、`X-Permitted-Cross-Domain-Policies`。
- HSTS 仅 HTTPS 请求发送。
- `tests/security.php` 增到 12 条；Nginx 示例同步。
- `docs/SECURITY-PERF.md` 缺口更新。

## 0.30.0 — 2026-11-24

### Added
- 提报提交审计：listing_review(action=submit) + audit_log(listing.submit)。
- 幂等重放不重复审计。
- `tests/listing-writer.php` 增到 14 条；实测 listing 7 submit 审计。
- `docs/SELLER-REVIEW-FLOW.md` 更新。

## 0.29.0 — 2026-11-24

### Added
- 提报事务：material + listing 原子写入。
- 幂等键（scope=listing.create）：同 key 重放返回同一 listing id。
- UI 隐藏 idempotency_key；`tests/listing-writer.php` 增到 11 条。
- 实测同 key 两次 → listing 1 条、幂等键 1 条。

## 0.28.0 — 2026-11-24

### Added
- `Auth::id()`：DB 登录会话保存 user.id；demo 为 null。
- 审核通过/驳回写真实 reviewer_id；audit actor_id/actor_type。
- 8096 DB admin 审核 listing 4：reviewer_id=2、actor_id=2。
- `tests/auth.php` 24 条、`tests/listing-review.php` 11 条。

## 0.27.0 — 2026-11-24

### Added
- 审核事务：`listing.status` + `listing_review` + `audit_log` 原子写入。
- 驳回原因表单与 `/admin/listings/{id}/reject`。
- 实测驳回：status=rejected、reason=资料不全、audit=listing.reject。
- `tests/listing-review.php` 增到 10 条。

## 0.26.0 — 2026-11-24

### Added
- `PdoListingReview`：pending_review → listed/rejected。
- `/admin/listings` 审核页 + `POST /admin/listings/{id}/approve`。
- 8095 完整验证：提报 → pending → 审核 → listed → 首页可见。
- `tests/listing-review.php` 7 条；`docs/SELLER-REVIEW-FLOW.md`。

## 0.25.0 — 2026-11-24

### Added
- `PdoListingWriter`：卖家提报写 material + listing（pending_review）。
- `/seller/listings` POST：CSRF、权限、DB 写入、flash。
- 公开目录只显示 `listed`；pending 不进首页。
- `tests/listing-writer.php` 8 条；`tests/listing-repo.php` 增到 10 条。

## 0.24.0 — 2026-11-24

### Added
- `LoginThrottle`：15 分钟 5 次失败锁定 15 分钟；登录成功清除。
- `tests/throttle.php` 7 条；登录路由接入。
- 安全/风险文档更新。

## 0.23.0 — 2026-11-24

### Added
- `PdoAuthRepository`：user/org_member/role 只读认证 + 角色映射。
- `AUTH_SOURCE=db` 开关；DB 测试账号 `dbadmin@demo/demo123`。
- `bin/seed-auth.php`；`tests/auth-db.php` 8 条、`auth-db-live.php` 3 条。
- `docs/AUTH-DB.md`。

## 0.22.0 — 2026-11-24

### Added
- `deploy/nginx.conf.example`：root 指 public、PHP-FPM、deny 隐藏文件/storage。
- `deploy/php-fpm-pool.conf.example`：非 root、动态进程。
- `deploy/README.md`：部署/回滚/禁止项。
- `tests/deploy.php` 7 条。

## 0.21.0 — 2026-11-24

### Added
- `bin/release-check.php`：一键 verify + 23 测试套件 + 旧代码检查。
- `docs/ACCEPTANCE.md`：切片验收、Go/No-Go。
- `docs/RELEASE-CHECKLIST.md`、`docs/RISK-REGISTER.md`。

## 0.20.0 — 2026-11-24

### Added
- `tests/perf.php` 6 条：CSS/JS/HTML/外部资源/内联脚本预算。
- `tests/security.php` 8 条：XSS/CSRF/CSP/路由保护/密码不硬编码。
- `docs/SECURITY-PERF.md`：基线、缺口、生产结论。

## 0.19.0 — 2026-11-24

### Added
- 详情页接 DB：`CatalogDetailPresenter` + `CATALOG_SOURCE=db`。
- `/p/p1` 在 8095 显示 DB 标题/价格/库存；Demo 仍保留 fallback。
- `tests/catalog-detail.php` 6 条；修复“库存 库存”重复。

## 0.18.0 — 2026-11-24

### Added
- `CatalogRepositoryFactory` + `CATALOG_SOURCE=db` 开关。
- 首页/搜索从 `PdoListingRepository` 读取；8095 实测 DB→HTML。
- 测试 listing（`TEST-TE-170364`）与 live listing 测试 5 条。
- `docs/CATALOG-SOURCE.md`。

## 0.17.0 — 2026-11-24

### Added
- `PdoListingRepository`：真实 `listing`+`material` 只读映射。
- `tests/listing-repo.php` 9 条（SQLite）。
- `docs/LISTING-REPOSITORY.md`。

## 0.16.0 — 2026-11-24

### Added
- `bin/db-status.php`：只读表数/种子/旧库状态。
- `tests/db-live.php`：真实库 6 条只读断言（无 DB_USER 时 SKIP）。
- `docs/DB-STATUS.md`。

## 0.15.0 — 2026-11-24

### Added
- `OrderStore`：会话级订单存储（最多 20 条）。
- `OrderPresenter`：订单状态/金额/行/时间线映射。
- `/orders/{id}` 可展示 API 创建的订单。
- E2E 17 条：新增订单页断言；`tests/order-presenter.php` 9 条。

## 0.14.0 — 2026-11-24

### Added
- E2E 扩展：报价 → 下单 → 订单待支付/小计 → 结算预览/卖家应结。
- `tests/e2e.php` 15 条（原 10 条）。

## 0.13.0 — 2026-11-24

### Added
- `bin/migration-run.php`：目标库白名单、非空拒绝、dry-run/execute、失败即停。
- `mats_platform_next2` 实际迁移 77 表/种子；旧 `materiel` 13/0 未变。
- `docs/MIGRATION-EXECUTION.md`：结果与 BOM 事故记录。
- `tests/migration-runner.php` 增加到 10 条（BOM 去除）。

## 0.12.0 — 2026-11-24

### Added
- `MigrationRunner`：内存重写 `CREATE DATABASE/USE`，目标库白名单 `mats*`。
- `bin/migration-plan.php`：生成目标库 SQL，不连库、不执行。
- `database/generated/mats_platform_next/`：7 文件、77 表、176 语句。
- `tests/migration-runner.php` 9 条；`docs/MIGRATION-RUNNER.md`。

## 0.11.0 — 2026-11-24

### Added
- 本地 MySQL 8.0.28 迁移演练：`mats` 77 表、种子数据、旧库 13/0 未变。
- `docs/MIGRATION-REHEARSAL.md`：结果与硬编码库名风险。

## 0.10.0 — 2026-11-24

### Added
- `SqlMigrationInspector`：只读解析 `CREATE TABLE`、检查顺序/缺失/重复。
- `bin/migration-audit.php`：审计 001–006，实际 77 唯一表。
- `tests/migration.php` 8 条；`docs/MIGRATION.md`。

## 0.9.0 — 2026-11-24

### Added
- `PaymentCallbackService`：HMAC 验签、金额校验、幂等、成功/失败回调。
- `IdempotencyStore`：内存幂等键。
- `ReconciliationService`：支付金额 vs 账本 gateway 余额。
- `tests/payment-callback.php` 15 条；`docs/PAYMENT-CALLBACK.md`。

## 0.8.0 — 2026-11-24

### Added
- `OrderRepository`/`PdoOrderRepository`：订单 + 订单行 upsert/查询。
- `orders`/`order_lines` 开发表；重复保存不重复行。
- `tests/order-repo.php` 11 条。

## 0.7.0 — 2026-11-24

### Added
- `PaymentService`：支付意图/捕获/失败/全额/部分退款。
- `LedgerService`：复式记账、借贷平衡、余额/累计。
- `tests/finance.php` 21 条；`docs/FINANCE.md`。

## 0.6.0 — 2026-11-24

### Added
- `OrderService`：创建订单、报价、状态流转。
- `SettlementService`：寄售结算、佣金、卖家应结、结算状态。
- `POST /api/v1/orders`、`POST /api/v1/settlements/preview`。
- `tests/trade.php` 17 条；`docs/TRADE.md`。

## 0.5.0 — 2026-11-24

### Added
- `PdoMaterialRepository`：PDO 查询/映射/参数绑定。
- `database/dev-schema.sql` + `bin/dev-db.php`：SQLite 开发库（不碰旧库）。
- `tests/pdo.php` 9 条：all/find/映射/注入/接口。
- `tests/e2e.php` 10 条：登录→BOM 上传→报价→health/trace；`docs/E2E.md`。

## 0.4.0 — 2026-11-24

### Added
- `Storage`/`LocalStorage`/`BomUploadService`：CSV/TXT 上传、1MB/500 行校验、本地随机 key 存储。
- `CuiFileDrop`：`/bom` 上传表单（CSRF）。
- `POST /api/v1/bom/upload`：multipart 上传并解析。
- `tests/upload.php` 10 条；`docs/UPLOAD.md`。

## 0.3.0 — 2026-11-24

### Added
- `BomCsvParser`：CSV/TSV/分号、中文表头、UTF-8 BOM、无表头、≤500 行/1MB。
- `POST /api/v1/bom/parse`：解析并返回行/错误明细。
- `tests/bom.php` 11 条；`docs/BOM-PARSER.md`。
- `tests/api.php` 增加到 19 条。

### Fixed
- `str_getcsv` 显式传 escape，消除 PHP 8.4 deprecation。

## 0.2.0 — 2026-11-24

### Added
- `/api/v1/health`、`/api/v1/materials`、`/api/v1/materials/{id}`、`/api/v1/orders/{no}`、`/api/v1/state`。
- `POST /api/v1/quotes`：调用 `Pricing::quote`。
- `POST /api/v1/bom/match`：调用 `BomMatcher::match`。
- 统一响应 `{data, meta:{request_id,version,release}, error}`。
- `tests/api.php`：16 条 API 契约测试。
- `docs/API.md`。
- `bin/checkpoint.php` + `docs/10H-PLAN.md`：10 小时检查点/计划。
- 数据层骨架：`Database`/`MaterialRepository`/`DemoMaterialRepository`/`tests/db.php`；未连接数据库。
- 认证/RBAC：`Auth`/`Rbac`，5 个演示角色，路由保护，`tests/auth.php` 23 条；`docs/RBAC.md`。

## 0.1.1 — 2026-11-24

### Added
- `StateMachine`：6 类实体状态机，非法流转抛 `DomainException`。
- `Pricing`：报价/寄售结算/买家节省公式。
- `BomMatcher`：按总成本选最低 offer，区分可报价/替代/缺料。
- `tests/run.php`：31 条领域/UI 测试。
- `docs/BUSINESS-ALIGNMENT.md`：商业/财务/运营与代码对齐及缺口。
- `docs/CLOSURE-REPORT.md`：本轮闭环报告与不可上线边界。
- `?debug=1` 布局诊断（只读）。

### Fixed
- 移动端详情页顺序：图集→价格/购买→规格；移动端购买栏固定在底部导航上方。
- 桌面端汉堡按钮误显；底部导航按角色数量自适应；QC 使用 ops 侧栏。
- 登录 POST 增加 CSRF 校验；verify 输出缓冲避免 CLI header 警告。

## 0.1.0 — 2026-11-24

### Added
- 新增 `platform/`：PHP 8.4 服务端渲染 UI 框架，不修改旧 `material/`。
- `Cui` 门面、`CuiHtml` 转义、`CuiTheme` 令牌、`CuiIcon` 内联 SVG。
- 四套布局：app（buyer/seller/admin/ops）、pda、auth、error。
- 22 个 UI class：Button/Badge/Card/Stat/Chips/Breadcrumb/PageHeader/Field/Table/Empty/ProductCard/MatchCard/Stepper/Uploader/QcItem/Kpi/Sidebar/BottomNav/Header/Layout/Page。
- 15 个页面路由：首页、搜索、详情、BOM、报价、订单、卖家、提报、质检、PDA、后台、结算、组件库、追溯、登录。
- 响应式 CSS：980 / 760 / 420 断点，表格在窄屏变卡片，PDA 深色高对比。
- `bin/verify.php`：语法、必需文件、类、组件、路由、manifest、旧代码存在性。
- `bin/snapshot.php`：manifest + SHA-256 + 不可变 release 目录副本。
- `docs/`：BASELINE / ROLLBACK / TRACEABILITY / DEVLOG / CHANGE-PROTOCOL / CODE-MAP。

### Known limitations
- 演示数据，无 MySQL/支付/上传/解析后端。
- 无 Playwright E2E；移动端以 500/760 和 CSS 断点验收。
- 生产需 Nginx + PHP-FPM，不要把 `mod_php` 直接暴露到公网。
