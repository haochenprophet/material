# 问题中心 · 5W2H 内核与追踪闭环（2026-11-27）

> 在 086 统一问题主干（sc_issue / note / event / link / watcher / todo）之上，新增 5W2H 问题画像与闭环质量内核。代码与 additive DDL 已落地；**089 已在本地开发库应用（备份 `mats_backup_20261127_144036.sql`）**，生产环境仍需按备份 + 人工确认流程执行。

## 1. 5W2H 是驱动内核，不是表单装饰

| 维度 | 问题 | 数据字段 | 门禁作用 |
|---|---|---|---|
| What | 问题是什么（现象/错误码/与期望差距） | `what_issue` | 提报必填 |
| Why | 为什么发生 / 为什么重要 | `why_reason` | 分诊必填 |
| Who | 谁提报 / 谁受影响 / 谁负责 | `who_reporter` / `who_impact` / `who_owner` | 提报必填（受影响方） |
| When | 何时发生 / 何时发现 / 期望何时解决 | `when_occurred` / `when_detected` / `when_expect` | 提报必填（发生时间） |
| Where | 发生环节 / 对象类型 / 对象编号 | `where_scene` / `where_object_type` / `where_object_id` | 分诊必填（环节） |
| How | 如何复现 / 如何处理 / 如何验证 | `how_repro` / `how_action` / `how_verify` | 处理必填（复现） |
| How much | 影响范围 / 数量 / 金额 / 工时 | `how_much_scope` / `how_much_qty` / `how_much_amount` / `how_much_hours` | 分诊必填（范围） |

完整度 = 已填维度 / 7 × 100；闭环质量 = 根因 + 纠正措施 + 预防措施 + 验证通过，各 25 分。

## 2. 工作流与门禁

```text
提报(triage) → 分诊/分派(todo) → 处理中(in_progress) ⇄ 等待中(waiting)
                                        │
                                        ▼
                                  待验证(verifying)
                                        │  闭环门禁：7 维 + 根因 + 纠正 + 验证通过
                                        ▼
                                    已解决(done) → 重新打开(todo)
```

- 状态流转由 `PdoIssueRepository::transition()` 服务端校验；`done` 前检查 `Issue5W2H::closureGate()`。
- 资料不完整：普通提交被拒绝并提示缺失项；管理员可勾选「强制关闭」，写入 `closure_forced` 审计事件。
- `verifying` 为新增状态（`status_code` 为 VARCHAR，无需 ALTER）。
- 关闭 = 不删除：`state=closed`，时间线/评论/5W2H 全部保留；重开时验证结果重置为 `pending`。

## 3. 数据（database/089_issue_5w2h.sql，additive）

```sql
CREATE TABLE IF NOT EXISTS sc_issue_5w2h (
  issue_id BIGINT UNSIGNED PRIMARY KEY,           -- 1:1，与 sc_issue.id 对应
  -- What / Why / Who / When / Where / How / How much 字段（见上表）
  what_issue TEXT, why_reason TEXT, who_reporter VARCHAR(200), who_impact VARCHAR(500), who_owner VARCHAR(200),
  when_occurred DATETIME(3), when_detected DATETIME(3), when_expect DATETIME(3),
  where_scene VARCHAR(200), where_object_type VARCHAR(32), where_object_id VARCHAR(80),
  how_repro TEXT, how_action TEXT, how_verify TEXT,
  how_much_scope VARCHAR(500), how_much_qty DECIMAL(14,2), how_much_amount DECIMAL(14,2), how_much_hours DECIMAL(10,2),
  -- 闭环四要素
  root_cause TEXT, corrective_action TEXT, preventive_action TEXT,
  verify_result ENUM('pending','passed','failed') DEFAULT 'pending', verify_note VARCHAR(2000), closure_note VARCHAR(2000),
  closed_by BIGINT UNSIGNED, closed_at DATETIME(3),
  gate_stage VARCHAR(16) DEFAULT 'intake', completeness TINYINT UNSIGNED DEFAULT 0, closure_quality TINYINT UNSIGNED DEFAULT 0,
  analysis_json JSON, created_by BIGINT UNSIGNED, updated_by BIGINT UNSIGNED,
  created_at DATETIME(3), updated_at DATETIME(3),
  KEY idx_5w2h_stage (gate_stage, completeness), KEY idx_5w2h_closure (verify_result, closed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

不修改 `sc_issue` 主表；未应用 089 时仓库自动降级（`hasW5H2()` 探测），页面不报 500，保存/闭环返回明确提示。当前本地开发库已应用 089。

### 3.1 Trace 表（database/090_issue_trace.sql，additive）

`sc_issue_trace` 承载问题维度的可编辑追踪/行动计划，字段与页面 14 个数据列一一对应（页面额外有 1 个 ISS 链接列）：

```sql
CREATE TABLE IF NOT EXISTS sc_issue_trace (
  id BIGINT UNSIGNED PRIMARY KEY,
  issue_id BIGINT UNSIGNED NOT NULL,
  seq_no INT UNSIGNED NOT NULL,              -- NO.
  timeline_at DATETIME(3) NULL,              -- Timeline
  what_item VARCHAR(500) NOT NULL,           -- What Item
  item_type VARCHAR(32) DEFAULT 'action',    -- Type
  trace_ref VARCHAR(500) NULL,               -- Trace（证据/链接/单号）
  status VARCHAR(24) DEFAULT 'todo',         -- Status（void=作废软删除）
  who_leading VARCHAR(200) NULL,             -- Who Leading
  when_target DATETIME(3) NULL,              -- When Target
  stage VARCHAR(32) NULL,                    -- Stage
  trace_level VARCHAR(16) NULL,              -- Level P0-P3
  is_key TINYINT(1) DEFAULT 0,               -- Key
  why_do TEXT NULL,                          -- Why do this
  how_do TEXT NULL,                          -- How to do
  remark VARCHAR(1000) NULL,                 -- Remark
  voided_at DATETIME(3) NULL,                -- 作废时间（不物理删除）
  created_by/updated_by/created_at/updated_at,
  KEY idx_trace_issue (issue_id, voided_at, seq_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

未应用 090 时 Trace 页只读并提示；保存返回明确错误。当前本地开发库已于 2026-11-27 15:11 通过迁移器应用 090（仅新增表，ledger 已记录）。

## 4. 页面与路由

| 能力 | 路由 | 说明 |
|---|---|---|
| 提报问题 | `/issues/new` | 基本信息 + 5W2H 七维表单；标题预填时展示相似问题，防重复；提交后自动生成首条 Trace 并跳转 `/issues/{id}/trace` |
| 问题看板 | `/issues/board` | 状态列（含待验证）、WIP 计数、类型/角色/优先级/处理人/SLA/完整度筛选 |
| 全部问题一览 | `/issues/overview` | 问题维度总览：KPI + 筛选/排序 + 问题清单（ISS/标题/类型角色/状态/优先级/Trace 进度/阻塞/关键/5W2H/更新时间/操作）；点 ISS 进详情、点「打开追踪」进 Trace 表 |
| 问题追踪 | `/issues/trace` | 全局 Trace 页：下拉选择当前账号可见问题，直接编辑该问题的 15 列 Trace 表格（ISS + 14 数据列）；顶部 5 个 KPI 卡片可点击，按「全部/未完成/已完成/阻塞/关键项」独立筛选 Trace 列表，保存后保留筛选 |
| 问题报告 | `/issues/report` | 总量/SLA/5W2H 均分/闭环质量/未填数/重开；按类型、角色、渠道、优先级、状态拆解；创建趋势 |
| 导出问题 | `/issues/export` | CSV（UTF-8 BOM），43 列：主干 + 5W2H + 闭环四要素 + Trace 统计 |
| 追踪与闭环 | `/issues/{id}/track` | 5W2H 编辑、门禁状态、风险/SLA、验证登记、闭环四要素、时间线、重开 |
| 问题追踪（单问题） | `/issues/{id}/trace` | 可编辑 15 列表格：ISS/NO./Timeline/What Item/Type/Trace/Status/Who Leading/When Target/Stage/Level/Key/Why/How/Remark；每行 ISS 可点击进入问题详情并支持返回；支持加行、批量保存、作废软删除与恢复；KPI 卡片点击筛选同全局页 |
| 问题详情 | `/issues/{id}` | 新增 5W2H 摘要、追踪入口、问题追踪入口、强制关闭开关 |

菜单：
- 顶部主菜单（CuiHeader）：在「技术资源」之后新增「问题中心」，问题相关页面自动高亮；
- 侧栏（后台与数据）：问题中心 / 提报问题 / 问题看板 / 全部问题一览 / 问题追踪 / 问题报告；
- UI 增强：6 个问题页面共享 tabs（问题中心 / 提报 / 看板 / 报告 / 导出）、列表快捷筛选与 5W2H 进度条、详情页 5W2H 画像卡、闭环后 5W2H 只读留档。
- 提报入口统一：问题中心页不再内嵌「提交问题」表单，仅保留「提报问题」按钮/空态入口；所有提报字段（基础信息 + 5W2H + 影响与关联）统一在 `/issues/new`，提交后自动生成首条 Trace。
- KPI 动态筛选：问题中心 5 个 KPI 卡片（待处理/待分诊/SLA 超时/已闭环/问题总数）可点击；默认服务端链接 + JS fetch 增量替换主内容，不整页刷新；当前筛选卡片高亮（is-active / aria-current），加载中置灰，浏览器返回时刷新。
- 大屏自适应：`.app-main` 取消 1320px 固定上限，宽度随视口铺满（左右 padding 用 clamp 自适应，≥1920px 进一步加大留白），问题列表/看板/概览/追踪表获得更多横向展示面积。
- 工作台整合：问题详情内嵌「5W2H 画像 + 问题 Trace 摘要 + 时间线」，详情/追踪/Trace 三页共享二级导航（概览 / 5W2H 追踪 / 问题追踪 / 时间线锚点）；列表、看板、报告、导出共用同一 Trace 统计；`/issues/trace` 为全局入口，与单问题 Trace 页复用同一可编辑表格组件。
- Trace 列表筛选：顶部 KPI 卡片（Trace 行数/未完成/已完成/阻塞/关键项）点击即筛选；当前筛选高亮 + 行数提示 + 清除筛选；保存后通过 `trace_filter` / `return` 保持筛选状态。
- 问题追踪表：标题「问题追踪表」与「↑ 切换为正序 / ↓ 切换为倒序」「＋ 添加追踪项 / 保存追踪」同行、位于卡片右上；列表默认倒序（最新 id 在上）、NO. 也倒序编号（大号在上、小号在下）；点顺序按钮可整体切换正序（小号在上）/倒序；新增项在倒序时插入首行、正序时追加末行，NO. 自动接续；底部只保留软删除提示。
- 追踪表 UI v2：固定列宽 + 粘性 NO./ISS/表头，状态色左边框与斑马纹；输入框统一高度/焦点态，文本域自适应高度（data-autogrow）；Key 放大为可点击复选框；每格带 aria-label 与 tooltip；ISS 列可直达问题详情。
- 追踪表 UI v3：同行所有输入框**底边对齐**（td vertical-align:bottom，NO./ISS/Key 垂直居中）；What Item 文本框加宽加高（300px / 96px），Why/How 220px、Remark 200px；文本域自适应高度上限提升到 220px。
- 追踪表 UI v4：行内所有显示框（文本/日期/下拉/多行文本）统一 **96px 高度**（移动端 88px），垂直居中排列；多行文本固定高度内部滚动，行高与控件高度整齐一致。
- 追踪表 UI v5：单元格内容统一**左对齐 + 垂直居中**；单行控件文字垂直居中；多行文本短内容自动垂直居中、长内容从顶部显示并在框内滚动；NO. / Key 保持水平居中。
- 追踪表 UI v6：修复固定高度 textarea 无法真正垂直居中的问题（先临时解除高度约束测量真实内容高度，再按剩余空间动态设置上下 padding）；单行内容在 96px 框内真正居中，多行内容顶部对齐并内部滚动。
- 追踪表 UI v7：移除标题下方说明文字，改为「列设置」下拉；可勾选 12 个可选列（Timeline/Type/Trace/Status/Who/When/Stage/Level/Key/Why/How/Remark），桌面默认全显、窄屏默认精简；选择存入 localStorage，表格最小宽度按可见列重算，支持全选/恢复默认。
- 追踪表 UI v8：表格上方新增行级分类筛选条（类型 / 状态 / 阶段 / 层级 / 关键 / 负责人 / 全文搜索）；前端即时过滤行、显示"显示 X / Y 行"、无匹配空态、一键清除；编辑行内容时自动同步筛选属性。
- ISS 双向跳转：问题追踪表新增 **ISS 列**（第二列），每行显示 `ISS-xxxx ↗` 链接，带 `from=trace&return=<当前追踪 URL>` 进入问题详情；详情页顶部出现「← 返回追踪表」，返回后保留所选问题、筛选与正/倒序。
- 全部问题一览：独立菜单页（问题看板之后、问题追踪之前），由原追踪页概览表迁移并升级：8 个 KPI、状态/类型/角色/优先级/Trace/5W2H/排序筛选、逐行 Trace 进度条与阻塞/关键计数；详情链接带 `from=overview&return=`，详情页显示「← 返回全部问题一览」；追踪页不再重复大表，保留问题选择器与「全部问题一览」入口。
- 提报即入追踪：`create()` 成功后自动生成首条 Trace（What=标题、Trace=ISS 号、Why=5W2H Why/描述、When Target=SLA 截止、Stage=提报、Level 按优先级 P0–P3、Key=1、Remark=由问题提报自动生成），幂等；历史问题打开全局追踪/详情/追踪页时自动补建（`ensureTraceSeeds`）。
- Trace 反哺问题：保存 Trace 刷新 `sc_issue.updated_at`、写入 `trace_saved` 事件（新增/更新/作废计数），详情页展示 Trace 完成数/关键/阻塞/最近更新与「首条追踪项由提报自动生成」；列表/看板/报告/导出共用同一 Trace 统计。
- 提报页 v2：三分区卡片（问题事实 / 5W2H 画像 / 影响与关联）+ 右侧实时完整度与查重提示 + 底部粘性提交栏；标题/描述字数统计、分诊必填徽标、CSP nonce 内联脚本（无内联事件）。

## 5. 代码

- 领域内核：[Issue5W2H.php](<app/Domain/Issue5W2H.php>)：normalize / completeness / closureQuality / closureGate / stage / tracking / report / exportHeader / exportRow
- 仓库：[PdoIssueRepository.php](<app/Repository/PdoIssueRepository.php>)：w5h2 / save5W2H / setVerify / close5W2H / tracking / boardForUser / reportForUser / exportRows / similar / hasW5H2；traces / traceSummary / saveTraces / hasTrace
- 路由：[Router.php](<app/Router.php>)：5 个 GET 页面 + CSV + POST 动作（save_5w2h / save_trace / verify / close_5w2h / reopen / force）
- 视图：[issue-new.php](<views/pages/issue-new.php>)、[issue-board.php](<views/pages/issue-board.php>)、[issue-report.php](<views/pages/issue-report.php>)、[issue-track.php](<views/pages/issue-track.php>)、[issue-trace.php](<views/pages/issue-trace.php>)、[issue-trace-global.php](<views/pages/issue-trace-global.php>)
- 共享组件：[issue-tabs.php](<views/components/issue-tabs.php>)、[issue-subnav.php](<views/components/issue-subnav.php>)、[issue-trace-table.php](<views/components/issue-trace-table.php>)（单问题/全局 Trace 复用）
- 整合查询：`tracking()` 一次返回 issue/5W2H/stage/risk/notes/events/links/traces/trace_summary；`traceStatsMap()` 供列表、看板、报告、导出复用；`save5W2H()/setVerify()/saveTraces()` 统一刷新 `sc_issue.updated_at` 与事件时间线
- 测试：[issue-5w2h.php](<tests/issue-5w2h.php>)：10 PASS / 0 FAIL；[issue-trace.php](<tests/issue-trace.php>)：21 PASS / 0 FAIL；[issue-center-ui.php](<tests/issue-center-ui.php>)：53 PASS / 0 FAIL；原 [issue-management.php](<tests/issue-management.php>) 18 PASS / 0 FAIL（SQLite 无 5W2H 表时自动跳过门禁，保持旧行为）；a11y 80 PASS；verify.php 1118 PASS。
- 共享 UI：[issue-tabs.php](<views/components/issue-tabs.php>)（问题中心导航）；`public/assets/css/app-extra.css` 新增 tabs / 快捷筛选 / 进度条 / 只读态样式。
- 线上只读冒烟：`hasW5H2=yes`、列表/看板/报告/导出/相似问题均返回正常（未写入任何问题数据）。

## 6. 迁移状态与核对

本地开发库 `mats_platform_next2` 已于 2026-11-27 应用 `089_issue_5w2h.sql`：`sc_issue_5w2h` 已存在（35 列，0 行），应用前备份为 `mats_backup_20261127_144036.sql`。

`sc_migration_ledger` 尚未补登 089；生产环境执行前仍需按备份 + 人工确认流程操作（`CREATE TABLE IF NOT EXISTS`，不会删改数据）：

```powershell
# 0) 先备份（平台备份流程），确认目标库/表与影响范围：仅新增/确认 sc_issue_5w2h
# 1) 干跑
php material/platform/bin/db-migrations-apply.php --dry-run
# 2) 人工确认后执行
php material/platform/bin/db-migrations-apply.php
# 3) 校验
SHOW TABLES LIKE 'sc_issue_5w2h';
SELECT file, hash, applied_at FROM sc_migration_ledger WHERE file LIKE '089%';
```

禁止：未经确认直接在生产库执行 DDL；任何 DROP/DELETE/UPDATE 既有问题数据。

## 7. 一体化：追踪页 + 问题中心 UI + 后台数据库

```text
sc_issue（086）──┬── sc_issue_note / event / link / watcher / todo
                 ├── sc_issue_5w2h（089）  5W2H 画像 + 闭环四要素
                 └── sc_issue_trace（090） 可编辑 Trace 行动表
                          │
        PdoIssueRepository（统一读写 + 事件 + updated_at 刷新）
                          │
  ┌───────────────┬───────┴────────┬──────────────┐
  ▼               ▼                ▼              ▼
/issues 列表    详情工作台        看板/报告       CSV 导出
（5W2H+Trace）（概览/5W2H/Trace/时间线）（同源统计）（43 列）
```

- **同一套数据**：列表、看板、详情、追踪、Trace、报告、导出全部读 `sc_issue` 及其 089/090 侧表，无页面级临时数据；
- **同一条时间线**：`save5W2H` / `setVerify` / `saveTraces` 写 `sc_issue_event` 并刷新 `sc_issue.updated_at`，详情时间线可见；
- **同一套权限**：`issue.view` 查看；管理员 / 提报人 / 处理人 / `issue.create` 可编辑 5W2H 与 Trace；闭环后非管理员只读；
- **同一套导航**：顶部主菜单「问题中心」→ 问题 tabs（问题中心/提报/看板/问题追踪/报告/导出）→ 问题工作台二级导航（概览 / 5W2H 追踪 / 问题追踪 / 时间线）；
- **同一套指标**：5W2H 完整度、闭环质量、Trace 完成率/阻塞/关键项同时出现在列表徽标、详情摘要、报告 KPI 与 CSV。

## 8. 边界与后续

- 不删除任何旧工单/评论/消息/问题；重复单只做关闭 + 关联。
- SLA 仍沿用 086 的优先级/严重度取小值规则；暂停（等待客户/物流/质检）与升级阶梯为 P1。
- 保存视图、批量操作、对象 ACL、CSAT、预聚合指标为 P1/P2。
- 5W2H 完整度已进入列表、看板、报告、CSV 与详情页；后续可接入日报/周报与供应商评分。
