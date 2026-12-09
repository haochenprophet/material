# 阶段门治理差距审计（第 94 轮）

> 来源：只读子智能体 `team-gate-flow-v2` + 根 Agent 复核。目标：回答“阶段门能否挡责任”，而不仅是挡进度。
> 结论：当前门禁“能挡进度、不能挡责任”；版本化依据、独立签核、账号责任人、三态语义四项未落地。

## 1. P0 差距

| # | 差距 | 证据 | 风险 | 最小方案 |
|---|---|---|---|---|
| 1 | 签核可自证 | R&D 决策取 POST `signoff_*` 覆盖库内值；表单三复选框 | 同一人可勾 QA/DQA/CA 并批准，职责分离失效 | 决策路径不再接受 signover；独立 `signoff` 端点按角色写签核记录；QA/DQA 签核人≠决策人 |
| 2 | 决策依据无版本快照 | review 表覆盖式 UPDATE；阶段表只存 decision/reviewer/note | 无法回放“当时依据哪版清单/交付物/策略” | 决策时生成 basis（policy_version/readiness/blockers/交付物版本/签核记录），写审计事件 |
| 3 | 责任人非账号 | reviewer 可编辑文本；事件 actor 用文本 | 谁批准不可证明 | reviewer 取登录身份；事件写 `reviewer_user_id` |

## 2. P1 差距

- 三态未落地：R&D 仅 approved/rejected；NPI KILL 不终止程序，HOLD/RECYCLE 库内不可区分。
- S24 “检查表+必需角色签核”在 NPI 缺失：owner_role 仅展示，任何 `npi.manage` 可 verified。
- 禁止跳级能挡但非事务内强制：权威就绪度只在 Router 校验，repo 直调可绕过；NPI 三合一守卫在无映射/缺表时 fail-open。
- 决策与审计非原子：NPI 决策提交后单独追加审计，失败只 AppLog；R&D 决策不在哈希链。
- 文档/追踪口径：SOP 未定义签核角色矩阵/依据版本/账号；研究增量 DONE 易被误读为代码闭环（本审计单独登记 REQ-118）。

## 3. 后续顺序

- **G1（P0，迭代 96 部分落地）**：reviewer 取登录身份；R&D/NPI 决策审计写 `reviewer_user_id`、`reviewer_account` 与 `basis`；R&D 批准/驳回均带 readiness（ready/score/blockers/warnings），NPI 带 gate 快照（ready/score/blockers/warnings）。独立签核与“QA/DQA 签核人≠决策人”仍待 G2。
1. **G1 剩余**：独立 `signoff` 端点 + 角色绑定 + 签核独立性校验。
   - 迭代 97：`RndSignoffPolicy` 纯策略已落地（缺签/自签/一人多角色检测，复用引擎 `SIGN_OFF_REQUIREMENTS`，10 PASS）。
   - 迭代 98：零 DDL 端点 `/rnd/programs/signoff` + `recordSignoff/signoffAccounts` 已落地；决策前调用策略，仅信库内签核；页面仅在 gate_review 显示签核表单。repo 124 / integration 65 PASS。
   - 迭代 99：HTTP E2E 验证真实账号分签、自签/缺签拒绝、非法角色与 CSRF（signoff-e2e 6 PASS）。
   - 迭代 100：NPI 三态映射 `NpiDecisionPolicy` 接线：HOLD→paused、KILL→cancelled、RECYCLE→active、GO→active/推进；旧别名兼容，repo 92 PASS。
   - 迭代 103：G3 strict 模式接入 NPI GO 路径；无映射/无评估/空硬件/零特性/状态不可用时阻断并写 `npi_gate_blocked`；非 strict 分支不变；integration 66 PASS。
2. **G2（P1）**：三态语义（go/adjust/terminate）与 KILL 终止、HOLD 暂停。
3. **G3（P1）**：共享 GateGuard，repo 事务内重校验，fail-open→fail-closed/豁免。
4. **G4（P1）**：决策+审计同事务，R&D 决策进哈希链，周报对账。
5. **G5（P2）**：NPI required_roles 覆盖 EVT/DVT/PVT/MP 四门。

## 4. 验收

- 每项须有行为测试；涉及 DDL 只做 additive，删除需人工确认；同步 readiness/digest/manifest。
