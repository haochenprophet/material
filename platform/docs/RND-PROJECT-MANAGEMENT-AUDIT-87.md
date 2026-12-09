# 项目管理 × 研发/NPI 融合审计（第 87 轮）

> 来源：只读子智能体 `team-pm-auditor`（未改文件/未连库/未跑发布长任务）+ 根 Agent 复核。
> 结论：当前是“四套实体、三条数据库链、两套门禁”的并列格局；任务板/依赖/计划日期等能力大量已写但未接线。

## 1. 关键发现（P1）

| # | 问题 | 证据 | 影响 | 建议 |
|---|---|---|---|---|
| 1 | 新建 R&D 程序不写计划日期/截止日 | `PdoRndProgramRepository` 阶段/交付物/Final Item 的 planned/due 均 null | 延期/逾期/健康度在生产库恒 0，演示与真实口径分裂 | 由程序 start/target + 模板生成计划；补维护入口与 DB 用例 |
| 2 | 项目任务板整体不可达，任务无项目关联 | `ProjectTaskBoard` 仅测试引用；`/tasks` 创建硬编码 `project_id=null` | WBS/依赖/关键路径成死代码；项目级任务汇总恒 0 | 接 `/projects/{id}` 或任务视图；补项目选择器/依赖 |
| 3 | R&D 与 NPI 批准链互不校验 | NPI GO 不查 R&D 阶段门；R&D 批准不查 NPI | 同一项目两侧结论可相反 | 抽共享 GatePolicy + 阶段映射；双向展示/阻断 |
| 4 | 跨系统映射靠手填数字、无存在性/唯一约束；未映射 fail-open | 表单自由数字；132 唯一索引需 DBA；预览仅 warning | 错填/漏填不可发现，门禁可能失真 | 项目选择器 + 后端校验 + 唯一索引；未映射显式阻断/确认 |
| 5 | 职能口径四套并存，DVT 证据三处重复 | 16 职能 / 12 事项 / 7 工作流；交付物/检查项/Final Item 各一份 | 无法统一汇总责任/覆盖率 | 建 canonical 映射，证据对象互相引用 |
| 6 | NPI 任务/风险有 API 无 UI，风险不种子 | create 分支存在但无表单；seed 不种 risk | 风险 KPI/门禁空转 | 补新增表单或删除无用分支并说明 |
| 7 | 责任人/签核无身份绑定，可自签自批 | owner 自由文本；QA/DQA/CA 复选框来自 POST | 无法分派/提醒；职责分离失效 | owner 绑用户；签核按角色独立 |
| 8 | Final Item 无截止、证据仅自由文本 | update 无 due；verified 只要求非空 | 逾期 KPI 恒 0；“证据齐套”不可核验 | due + 证据类型/引用强校验 |
| 9 | 任务/检查项/交付物只有表格，无看板/甘特 | 详情页表格；仅问题中心有看板 | 跨程序优先级/逾期不可见 | 阶段×责任人泳道看板；计划甘特 |
| 10 | 导航/权限错配，三个“NPI 项目”实体 | 双套 tabs 无互链；`/tasks` 需 `order.view`，rd/npi 无 | 用户不知在哪立项，跳转 403 | 明确项目/程序/NPI 三层；统一权限点 |

## 2. 本轮已落地（承接）

- 评估保存后端加固：程序锁定、内容版本、受限密级/硬件写保护、redirect 保留程序。
- 只读 `gate_not_evaluated` 与周报证据缺口。
- 只读角色隐藏 7 个写表单；NPI 决策默认空 + CSP 安全确认。
- **P1-A（迭代 89）**：`createProgram/seedProgram` 按 start/target（缺省 today/+180 天）用模板权重 offsets 生成 9 阶段 `planned_start/end`、交付物与 Final Item `due_date`；repo 120 PASS。
- **P1-A 页面 E2E（迭代 90）**：backdated 程序在 `/rnd` 显示延期=1、平均健康分=0，`/rnd/final-items` 逾期=18；fresh 程序负控延期=0、健康=100、逾期=0；`rnd-program-schedule-e2e` 12 PASS。
- **健康度契约（迭代 90）**：`RND-HEALTH-SCORE-CONTRACT.md` 明确 DB 列仅快照、页面实时计算为唯一口径。
- **P1-B 任务接线（迭代 92）**：`/tasks` 支持 `project_id` 过滤/创建透传/项目列、`task.view` 权限、RND/NPI 任务卡带项目深链；task 16 / wiring 12 PASS。
- **P1-B POST E2E（迭代 93）**：有效项目落库、未知项目拒绝且不落库、更新任务不受 project 参数影响、缺 CSRF 拒绝；`task-post-e2e` 6 PASS。

## 3. 后续优先级

1. **P1-A**：R&D 程序计划日期/交付物 due/Final Item due 接线（先只读生成与维护，不改门禁）。
2. **P1-B**：任务板接线 + `/tasks` 项目选择器 + 依赖/逾期筛选；修 `/tasks` 权限。
3. **P1-C**：共享 GatePolicy，两批准链互相校验；未映射显式 `gate_not_evaluated`。
4. **P2**：canonical 职能/工作流映射；owner 用户绑定；Final Item 证据类型。
5. **P3**：看板/甘特、导航合并、文档纠偏。

## 4. 验收

- 每项必须有测试；涉及 PageData/Router/仓储同步 readiness/digest 哈希；数据库仍只做 additive，删除需人工确认。
