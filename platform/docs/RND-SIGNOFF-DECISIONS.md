# 独立签核与三态决策：决策表（G2 前置）

> 依据：`team-signoff-design` / `team-g2-process` 只读审计（第 96 轮）+ 根 Agent 复核。
> 原则：先冻结契约再写代码；零 DDL 可先落地签核端点；破坏性行为变更需同步旧测试与发布说明。

## 1. 签核角色与权限

| 项 | 决策 |
|---|---|
| 角色 | qa / dqa / ca（必须属于当前阶段 `SIGN_OFF_REQUIREMENTS`） |
| 权限 | 端点复用 `rnd.manage`（暂不新增 RBAC 键）；qc/finance 暂无 R&D 页面访问，后续做“待我签核”专用队列再拆权限 |
| 签核人 | 固定取 `Auth::user()['account']`/`id`，不接受前端指定 |
| 独立性 | QA/DQA 签核账号 ≠ 决策账号；同一账号不得签多个必需角色 |
| 阶段门槛 | 仅 `gate_review` 状态可签核；RFI/RFQ 无签核要求 |

## 2. 存储与失效

| 项 | 决策 |
|---|---|
| 存储 | 复用 `sc_rnd_program_review` 的 `qa/dqa/ca_signoff` 布尔位 + 同事务写 `sc_rnd_program_event`（actor=账号，action=signoff_qa/dqa/ca） |
| 账号查询 | `signoffAccounts()` 取各角色最新有效 signoff 事件的 actor；决策只信 flag=1 的账号 |
| 重提失效 | `submitPhase → resetReview` 清 flags；重提后旧签核不复活，必须重签 |
| DDL | 零迁移；若未来要展示签核时间/哈希，另走 additive 137 |

## 3. 三态/终止映射

| 决策码 | 语义 | 落库/状态 | 备注 |
|---|---|---|---|
| go | 通过 | phase approved + 推进 | 现有 |
| hold / adjust | 挂起/有条件通过 | phase 保持 gate_review/in_progress | 不推进；note 必填（建议） |
| kill / terminate | 终止 | program cancelled/closed，禁止再提交 | 当前未实现，需改程序状态字段 |
| recycle | 返工重提 | phase 回 in_progress | 保留为 adjust 子类 |

## 4. 实施顺序

1. `/rnd/programs/signoff` 端点 + `recordSignoff()` + 决策路径改读库内签核 + `RndSignoffPolicy` 校验（零 DDL）。
2. 页面签核表单限定 `gate_review` 渲染；保留现有 5 表单/5 CSRF 计数（程序 1 不在 gate_review）。
3. 三态映射与 KILL 终止（需先改引擎/仓储/页面与旧测试）。
4. 审计原子性与哈希链事件（G4）。

## 5. 必须同步的旧契约

- 决策端点不再接受 POST `signoff_*`；旧脚本/文档需更新。
- 存量 `gate_review` 历史布尔签核无账号记录 → 上线后需重签。
- NPI HOLD/KILL/RECYCLE 当前落库 `rejected`；三态改造时同步别名/一致性检查与测试。
