# R&D UI 与流程持续优化方案（第 82 轮）

> 来源：2 个只读子智能体（team-ui-auditor / team-process-auditor）审计 + 根 Agent 复核。
> 原则：每轮只做可验证的小步；P0/P1 才允许破坏性变更；数据库删除仍需人工确认。
> 关联：`RND-AGENT-AUDIT-81.md`、`RND-PROGRAM-ROADMAP.md`、`RND-GOVERNANCE-WEEKLY-SOP.md`。

## 1. UI 审计摘要（12 项）

| 优先级 | 问题 | 影响 | 方案 |
|---|---|---|---|
| P1 | 只读角色仍看到写表单（21/32 个 POST 表单未设界） | 白填后报错、信任受损 | 统一 `Auth::can('rnd.manage'/'npi.manage')` 包裹表单；无权限只显示说明 |
| P1 | 卓越评估保存表单内嵌程序下拉，可把 A 程序评估写入 B | 数据错位/覆盖 | 保存表单用隐藏 `program_id` 锁定载入程序；切换必须重载；后端比版本 |
| P1 | 门禁决策一键提交、NPI 决策默认 `go` | 误点即不可删决策 | 二次确认、默认“请选择”、危险动作分离 |
| P1 | 中文页内嵌整块英文组件 | 多语言割裂 | 中文源串 + 短语词典；CLI 命令移出业务页 |
| P2 | 移动端 `data-label` 中文、矩阵卡片化不可对比 | 手机英文/对比失效 | 翻译 data-label；矩阵用 `.static-table`/横向滚动 |
| P2 | 表单无 label/for/必填标识，未用 `CuiField` | 无障碍/错误率 | 改用 `CuiField`，补 `aria-*` 与必填星号 |
| P2 | 新建表单复用筛选条样式、字段密集 | 录入疲劳/误操作 | 独立表单布局 + 分组 |
| P2 | 校验失败不回填输入、权限失败踢回驾驶舱 | 重填成本 | old-input/字段级错误；权限失败回原页 |
| P2 | 引擎异常被吞显示“暂无数据” | 故障误判 | 降级告警与空态区分 |
| P2 | 移动端宽表强制卡片化 | 门禁矩阵不可用 | 保留横向滚动/sticky 首列 |
| P3 | `/rnd` 双套页签、v1 页无路进 v2 | 导航混乱 | 合并分组导航 |
| P3 | 英文枚举/`verified` 裸出、`role=status` | 术语/读屏 | 枚举 label 映射、`role=alert` |

## 2. 流程审计摘要（P0/P1）

| 优先级 | 问题 | 影响 | 方案 |
|---|---|---|---|
| P0 | “三合一门禁”实为“有证据才校验”，无映射/无评估/无 payload 直接放行 | 门禁失效 | 缺失证据即阻断，或显式 `gate_not_evaluated` 并禁止批准 |
| P0 | 批准事件同时记录阻断计数>0，验收/追踪失真 | 审计不可信 | 共享 gate policy 同时驱动拦截与计数；未执行门禁标 `not_evaluated` |
| P1 | R&D 与 NPI 两套批准链不同步 | 各用一半证据 | 抽共享 `GatePolicy`；两侧互相展示门禁状态 |
| P1 | 指标 false green（无 payload 0/0、财务累加掩盖超支） | 周会误判 | 分母改为全部在研程序；组合/per-program 双口径 |
| P1 | 角色权限错配（能决策不能补证据）、密级在矩阵侧缺失 | 责任链断/泄漏 | 新增 `rnd.finance`、拆分决策权、密级过滤 |
| P2 | 五处重复证据无映射表 | 重复录入/不同步 | 先建只读 stage↔phase、workstream↔function 映射 |
| P2 | 硬件保存覆盖式、隐式创建卓越评估、审计无历史 | 证据丢失 | 版本化/append-only 差异事件；拆分状态位 |
| P2 | 审计链覆盖不全、全局 LIMIT 后过滤 | 漏报 | 拒绝也写事件；SQL 下推 action/program |
| P2 | 周报缺 reviewer/blocked_by/reason/owner/due | 周会无法闭环 | 补字段 + 治理行动项持久化 |
| P2 | 矩阵终态不可重开、NPI check 无迁移表 | 误操作无纠正 | 受控 reopen + check 迁移表 |
| P2 | 交付物自由文本精确匹配 | 覆盖率失真 | 枚举下拉 + 后端校验 + 历史回填 |
| P3 | 文档/验收/追踪漂移 | 纸面通过 | 代码常量生成文档 + doc-vs-code 断言 |

## 3. 连续优化路线（每轮 1–2 项）

### UI 阶段
1. **U1（下轮）**：只读角色隐藏写表单（P1-1）——按页面逐个加 `Auth::can`，补页面测试。
2. **U2**：卓越评估程序锁定（P1-2）+ 门禁决策二次确认/默认空（P1-3）。
3. **U3**：中英文案收口（P1-4/P2-5），i18n 双向检查。
4. **U4**：`CuiField` 表单改造与移动端矩阵（P2-6/P2-10）。

### 流程阶段
1. **P1（下轮）**：`gate_not_evaluated` 只读诊断 + 周报/预览展示，不改变既有放行语义。
2. **P2**：把“缺失证据”纳入阻断（需产品确认），共享 gate policy。
3. **P3**：指标口径修正（分母/组合 vs per-program）。
4. **P4**：审计链原子性、事件查询下推、周会行动项。

## 4. 本轮已落地（第 83 轮）

- `gate_not_evaluated`：NPI 预览显式列出 `rnd_mapping` / `rnd_mapping_duplicate` / `excellence_assessment` / `hardware_payload` / `concept_features`，异常/降级路径追加 `audit_events`/`npi_stage_checks`/`excellence_engine`/`hardware_engine`/`concept_engine`；只读告警，**暂不改放行语义**。
- 只读角色隐藏决策表单：`/laptop-npi/programs/{id}` 的提交/决策、`/rnd/programs/{id}` 的批准/驳回按 `npi.manage`/`rnd.manage` 渲染。
- U1 收口（迭代 86）：NPI check/task/risk、R&D submit/discipline/deliverable/final-item 全部按权限隐藏；运行态断言 `rd@demo`（NPI）与 `npi@demo`（R&D）详情页 0 CSRF/0 写 action。
- U2（迭代 87）：卓越评估保存表单锁定已载入 `program_id`，切换需重新 Load；NPI/R&D 决策改为 CSP 安全 `data-confirm` 委托，NPI 决策默认空并后端拒绝空值。**注意**：程序/版本/密级仍是前端锁定，后端校验列入下一轮。
- U2 后端（迭代 88）：保存时校验 session+`loaded_program_id`、内容哈希 `loaded_version`、受限密级禁止覆盖；保存后 redirect 带 `program_id` 返回原程序。
- 测试：gate-preview 48、matrix-pages 100、NPI-pages 75、R&D-pages 52、excellence-pages 86。
- 周报新增 `gate_not_evaluated`：按程序列出缺失 `hardware_payload`/`concept_features`/`finance_snapshot`，Markdown 增加 `gate evidence | not evaluated` 行；weekly 26。

## 5. 验收

- 每项新增页面/流程行为必须有测试；verify 0 FAIL、release-check 无新增失败、i18n UI 0。
- 涉及 Router/引擎/仓储的改动同步 readiness/digest 哈希。
- 破坏性变更仅限 P0/P1，且数据库删除必须人工确认。
