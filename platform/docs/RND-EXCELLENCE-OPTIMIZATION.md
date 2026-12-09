# 研发管理系统优化方案（基于乔布斯理念）

> 理论依据：`docs/JOBS-PRINCIPLES-RND.md`（PI-01~PI-24）
> 现状基线：研发管理 v2.1（4 行业×9 阶段×16 职能、ODM Final Item）+ 全球笔记本 NPI v3.0（10 画像/5 生命周期/7 工作流）
> 目标：以“产品卓越”为第一性，把理念变成**可执行、可审计、可验证**的系统机制，而不是口号。

## 1. 理论框架：产品卓越五透镜

把 24 条理念收敛为五个可度量的组织能力，避免“理念清单”变成无法执行的愿望：

| 透镜 | 理念 | 核心问题 | 系统落点 |
|---|---|---|---|
| **Focus 专注** | PI-01/06/19/20/21 | 我们是否只做最重要的事？敢不敢说不/止损？ | 组合聚焦、Vision Brief、Kill/Defer、WIP 上限、战略下注 |
| **Craft 匠心** | PI-03/04/05/14/22 | 产品是否简洁、好用、经得起细节审视？ | 卓越评分卡、设计评审、质量红线、简洁性预算 |
| **Ownership 端到端** | PI-02/16/17 | 是否有人对完整体验负责？生态是否闭环？ | 端到端负责人、体验覆盖矩阵、Claim-Evidence |
| **Accountability 责任** | PI-07/08/09/10/11/18 | 每个决定/行动是否有唯一责任人？是否直接反馈？ | DRI 矩阵、无委员会门禁、评审日历、决策异议、保密 |
| **Ship 交付** | PI-12/13/15/23/24 | 是否用可运行证据说话？能否按时交付且不妥协？ | Demo 证据、Ship 门、延期取舍、复盘与学习 |

> 设计原则：**能力必须可计算、可阻断、可追溯**。任何理念如果不能在门禁/任务/指标中体现，就不进入 v1 实现，避免“文档自嗨”。

## 2. 现状审计（差距）

### 2.1 已有优势

- 研发 v2.1：阶段门、16 职能交付物、ODM Final Item 证据链、i18n、RBAC、审计留痕。
- NPI v3.0：10 公司画像、5 生命周期、7 工作流、67 检查项、任务/风险/决策、合规矩阵。
- 已有页面：`/rnd`、`/rnd/final-items`、`/laptop-npi` 等；已有测试/verify/release-check 门禁。

### 2.2 与 Jobs 理念的关键差距

| 差距 | 现状 | 优化方向 |
|---|---|---|
| 组合“只加不减” | 有项目/程序列表，无 kill/defer、无 WIP 上限、无拒绝理由 | Focus Portfolio：kill/defer 清单、WIP 上限、拒绝理由、战略下注 |
| 无产品愿景/使命 | 项目有名称/描述，缺 Vision Brief、北极星体验、使命陈述 | 愿景卡 + 门禁一致性校验 |
| 无 DRI/委员会风险 | 有 owner/PM，但无“唯一 DRI”强约束、无委员会风险提示 | DRI 矩阵、未指派阻断、委员会风险标记 |
| 无 demo 证据 | 交付物以文档/状态为主，缺可运行/样机/视频证据 | Demo 证据字段 + 评审必需 |
| 无设计/匠心评分 | 有 QA/DQA/认证，但无简洁/体验/工艺/集成评分卡 | 卓越评分卡（5 维 20 项） |
| 无高管评审节奏 | 有门禁评审，无固定产品评审日历/高管参与 | Review Cadence、评审记录、参与率 |
| 无“叙事-证据”一致性 | 无 claim 清单/上市声明校验 | Claim-Evidence 清单 |
| 保密/最小知悉 | 权限仅到角色，无项目密级 | 项目密级、访问边界、泄密风险 |
| 学习/复盘 | 有事件/决策日志，无结构化复盘 | Retro/知识库、跨项目复用 |
| 指标偏交付 | 现有 KPI 偏进度/质量，缺专注度/匠心/责任 | Excellence KPI：Focus/DRI/Demo/Craft/Ship |

## 3. 优化方案（Product Excellence Layer）

### 3.1 六个模块

#### M1 Focus Portfolio（专注组合）
- **Vision Brief**：每个项目一页：目标用户、痛点、北极星体验、不做什么、成功度量、使命陈述。
- **Kill/Defer 清单**：显式记录被砍/延后项目与理由、重提条件；资源再配置。
- **WIP 上限**：按公司画像/团队容量设置在研项目上限；超限阻断新项目进入。
- **战略下注**：高风险高回报项目单独标记，设置下注上限与阶段止损点。
- **拒绝理由**：需求/项目入口可记录“为什么不做”，防止反复讨论。

#### M2 DRI & Team（责任与团队）
- **DRI 矩阵**：每个项目/阶段/工作流/关键交付物必须有唯一 DRI；未指派视为门禁阻断。
- **委员会风险**：记录“决策是否由委员会做出/是否有匿名决策”，高风险提示。
- **团队健康**：核心角色、A 玩家覆盖、关键角色空缺、团队规模、跨职能整合度。
- **直接反馈**：评审记录支持异议字段与“未采纳理由”。

#### M3 Craft Scorecard（匠心评分卡）
5 维 20 项（0-5 分）：
1. **Simplicity 简洁**：功能/配置/端口/选项/文档/操作步骤。
2. **Design 设计**：流程、性能、可维修性、可理解性（design is how it works）。
3. **Integration 集成**：硬件/软件/服务/生态闭环。
4. **Quality 质量**：红线、可靠性、工艺、包装、供应商工艺。
5. **Experience 体验**：用户任务完成、情感、无障碍、支持成本。
- 评分 < 阈值（如 80/100）阻断阶段门；红线项一票否决。

#### M4 Demo & Review（演示与评审）
- **Demo 证据**：每个阶段门必填至少一项可体验证据（可运行原型/样机/视频/实测数据），文档不算。
- **评审日历**：每周/双周产品评审；高管参与；评审输出行动项+DRI+截止。
- **深潜评审**：关键细节（热/续航/拆机/包装）现场看实物/数据。
- **决策日志**：GO/HOLD/KILL、依据、异议、DRI、时间。

#### M5 Ship Discipline（交付纪律）
- **Ship 门**：里程碑承诺、可交付定义、延期取舍、质量红线、库存/服务/认证就绪。
- **Claim-Evidence**：上市声明逐条对应证据；无证据的 claim 阻断 GTM。
- **不妥协清单**：不可妥协项（安全/可靠性/体验红线）与可取舍项分离。
- **Real Artists Ship**：门禁通过后按计划交付；延期必须记录取舍与批准人。

#### M6 Secrecy & Learning（保密与学习）
- **密级**：公开/内部/机密/绝密；项目材料按密级授权。
- **最小知悉**：成员按需授权；外部/供应商边界。
- **复盘库**：项目结束/阶段复盘，沉淀设计模式、失败教训、可复用资产。
- **跨域学习**：支持跨项目/行业知识检索（connect the dots）。

### 3.2 指标（Excellence KPI）

| 指标 | 定义 | 目标 |
|---|---|---|
| Focus Index | 在研项目数 / WIP 上限；kill/defer 记录完整率 | ≤1.0；100% |
| DRI Coverage | 有唯一 DRI 的项目/检查/任务占比 | 100% |
| Demo Evidence Coverage | 有可体验证据的阶段门占比 | 100% |
| Craft Score | 5 维 20 项加权分 | ≥80，红线 0 |
| Review Cadence | 按计划完成的评审次数/计划次数 | ≥90% |
| Claim-Evidence Consistency | 有证据的上市 claim 占比 | 100% |
| Ship Adherence | 按承诺里程碑交付比例 | ≥85% |
| Learning Loop | 复盘完成率/知识复用次数 | 100%/持续增长 |

### 3.3 与现有系统融合

- 复用 `RndProgramEngine`/`RndProgramPageData`/NPI 数据，不重复建模。
- 新增 **Product Excellence 页面** `/rnd/excellence`：组合专注、DRI、卓越评分、demo/评审、ship/claim、保密/学习、指导。
- 后续迭代：持久化 `sc_rnd_excellence_assessment`（迁移 131）、与阶段门/检查项联动、API、导出、审计。
- 权限：`rnd.view` 可见，`rnd.manage` 可编辑；不改变既有 R&D/NPI 行为。

## 4. 开发方案（迭代计划，1→5 循环）

### 迭代 1（本轮）
1. 文档：理念萃取 + 优化方案 + 开发契约。
2. 领域：`RndExcellenceEngine`（纯数组、不可变、评分/阻断/指导/KPI）。
3. 数据：`RndExcellencePageData`（复用 R&D 演示/DB 快照 + 卓越配置）；暂不建表。
4. 页面：`/rnd/excellence`（五透镜 KPI、组合专注、DRI、评分卡、评审/demo、Ship/Claim、指导）。
5. 测试：domain ≥60、page ≥20；既有 R&D/NPI 回归。
6. 验证：lint、测试、verify、i18n/residual；登记 verify/release-check。

### 迭代 2
- 迁移 131 `sc_rnd_excellence_assessment` + 仓储 + 编辑表单（评分/DRI/vision/kill/demo）。
- 与阶段门联动：评分/ DRI/demo 缺失阻断门禁（配置开关）。

### 迭代 2（已完成 2026-12-07 23:05）
- 迁移 131（assessment/focus/review 三表）+ `PdoRndExcellenceRepository`；`RndExcellencePageData` 持久化合并 + 降级。
- `/rnd/excellence` 评估维护（Vision/Team/Craft/Demo/Ship/Review/secrecy/redlines/claims）与 Kill/Defer 表单；仅 `rnd.manage`。
- 测试：repository 42、DB E2E 7；i18n 0；回归 PASS。

### 迭代 3（已完成 2026-12-07 23:20）
- 评审日历维护（POST /rnd/excellence/review）+ 评审列表来源；R&D 程序详情卓越门禁面板。
- R&D 阶段门批准 Guard 增加卓越阻断（已有持久化评估 blockers 时拒绝）；SQLite E2E 验证。
- 独立 QA：pages 52/contract 36/integration 28；架构审计 GO-WITH-RISKS（4 P1 列入迭代4）。

### 迭代 4（已完成 2026-12-07 23:30）
- 引擎：等级规则修正（excellent 0/0；strong ≤1 blocker）；gateBlockers 聚合 unassessed/WIP/Ship/评审逾期；review status。
- 页面：持久化评估 only（未评估口径）、评审状态维护、详情未评估提示。
- Router：R&D decide 使用 gateBlockers + review-status 写入口；测试 domain 128/pages 52/integration 28。

### 迭代 5（已完成 2026-12-07 23:40）
- DRI 深度：131 增加 dri_json；引擎/仓储/页面/表单全链路；domain 143/repo 51。
- NPI 守卫：NPI decide 按 project_id 映射 R&D 卓越评估并阻断。
- 剩余：审计复核（P1 修复验证）、DRI 覆盖 KPI、孤儿校验/审计事件/密级、最终 RM。

### 迭代 6（已完成 2026-12-08 00:20）
- 24 PI 机制化：question/measure/auto/rule + `principleCoverage()`（covered/gap/manual，manual 不伪造）。
- 评审 KPI 改为日历口径；页面 PI 度量/覆盖徽标/覆盖率。
- 旧版 131 升级 CLI（幂等 ADD COLUMN）。
- 审计复审 GO-WITH-RISKS：P1 大部分 PASS；剩余 P2（事件/密级/孤儿/并发/审计日志）与手动 PI 人工评审流程。

### 迭代 7（已完成 2026-12-08 00:45）
- event 表 + 五类写操作审计事件 + 页面操作审计区（rnd.manage）。
- 运营手册（权限/日常/人工 PI/门禁/评级/部署/边界）；升级 CLI 建 event 表；NPI 映射确定性排序。
- 测试 repo 69；剩余：审计最终复核、密级访问控制（P2）、QA 事件用例扩展。

### 迭代 8（已完成 2026-12-08 00:50）
- 最终审计 GO-WITH-RISKS（P0/P1=0）：事件/24 PI/门禁/评审/NPI 守卫关闭；P2 为密级/孤儿/事件告警/N+1/schema 文档边界。
- QA 冻结：pages 67、contract 52、integration 46、repo 69；CLI event schema 对齐；评审事件真实 actor。
- 总览文档 `JOBS-RND-SYSTEM-SUMMARY.md`；发布前 DBA 迁移/冻结复跑/secret 人工复核。
### 迭代 9（已完成 2026-12-08 01:05）
- 密级可见性：工作台/详情页页面级脱敏；secret 写入仅 admin；V9-1 跨页泄漏修复。
- 事件失败降级增加 AppLog 告警。
- 测试 pages 76/contract 61/integration 51；剩余 P3（secret 守卫硬编码角色、event schema 漂移、DRI 标量宽松、NPI 映射唯一性）。
- 与 NPI 阶段门/工作流就绪融合；Claim-Evidence 与 GTM/上市门；保密等级访问控制。
- 复盘库/知识检索（复用 file/issue）。

### 迭代 4
- 独立 QA + 架构审计 + 修复；性能/权限/XSS/迁移安全。
- 真实 DB（SQLite E2E）与迁移脚本。

### 迭代 5
- 最终回归、文档、发布物、目标校验；汇总。

## 5. 验证逻辑

1. **领域不变量**：DRI 唯一/未指派阻断；评分范围 0-5；Craft<阈值阻断；红线一票否决；WIP 超限阻断；claim 无证据阻断；不可变/事件。
2. **数据一致性**：页面与引擎 KPI 对账；演示/DB 降级不 500。
3. **回归**：v1/v2/v2.1/v3 NPI 测试全 PASS；verify 0 FAIL；i18n UI 0；release-check 无新增失败（e2e 基线除外）。
4. **目标校验**：五透镜均有页面/字段/指标；每轮至少新增可验证能力；审计 P0/P1 关闭或有书面豁免。
