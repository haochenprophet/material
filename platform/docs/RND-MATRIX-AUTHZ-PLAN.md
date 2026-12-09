# 研发矩阵授权边界方案（迭代 41 · 待产品决策）

> 状态：评估稿，不改现有行为。当前 `/rnd/disciplines` 仍由 `rnd.view` 只读、`rnd.manage` 写入。
> 目标：在不破坏既有研发流程的前提下，为 134 职能事项/概念、研发财务、硬件 payload 增加“按程序/密级可见”的可选边界。

## 1. 现状与风险

| 项 | 现状 | 风险 |
|---|---|---|
| 读取 | `rnd.view` 可看全部程序的事项/概念/财务/硬件摘要 | 跨项目信息暴露；财务金额可能超出授权范围 |
| 写入 | `rnd.manage` 可改任意程序事项状态/特性状态 | 误操作跨项目；无法审计“程序负责人”边界 |
| 密级 | 134 表无 `secrecy` 字段；仅卓越评估有 `secrecy` | 矩阵无法与卓越评估的密级策略对齐 |
| 导出 | 周报/JSON 需 `rnd.view`，导出全量组合 | 导出即传播，密级项目会随导出扩散 |

## 2. 方案选项

### A. 程序成员授权（最小）

- 新增 `sc_rnd_program_member(program_id,user_id,role,created_at)`（仅 CREATE）。
- 读取：`rnd.view` + 成员关系（或 admin/PMO 豁免）；写入：成员且 `rnd.manage`。
- 优点：不改业务表；缺点：无法表达“同级程序但不同密级”。

### B. 密级字段（对齐卓越）

- 迁移 136：`sc_rnd_function_item`/`sc_rnd_concept_feature`/`sc_rnd_finance_snapshot` 增加 `secrecy VARCHAR(16) NOT NULL DEFAULT 'internal'`（仅 ADD COLUMN）。
- 读取：按 `RndExcellencePageData::canViewSecrecy()` 规则过滤；写入：secret 需 `rnd.excellence.secret`。
- 优点：与既有密级体系统一；缺点：需历史数据回填策略（默认 internal，不破坏演示）。

### C. A+B（推荐，分阶段）

- 先 B（数据层密级 + 过滤），再 A（成员关系）做“同密级内再按项目隔离”。
- 页面/周报/导出统一走同一可见性过滤，避免“页面被限制、导出却全量”。

## 3. 最小实现切分（若批准）

1. 迁移 136（仅 CREATE/ADD COLUMN，客户端按 DATABASE-DELETE-POLICY 上线）。
2. 仓储增加 `secrecy` 读写与 `visiblePrograms(user)`；默认 internal，空权限仍按现有行为。
3. PageData/周报/JSON 统一过滤；无权限时仅显示“密级受限/无权”计数。
4. 测试：repository 密级写入、PageData 过滤、周报不泄密、无权限 403/空集。
5. 回滚：保留新列/表；旧版本忽略，不删数据。

## 4. 需要产品决策的问题

1. 财务金额是否默认仅 `rnd.manage`/财务 BP 可见？还是跟随项目密级？
2. “PMO/管理员豁免”是否包含导出？导出是否单独权限 `rnd.export`？
3. 历史 134 数据默认 `internal` 是否可接受，还是按程序来源回填？
4. 硬件 payload 含测试数据，是否与整机项目密级一致？

## 5. 本轮不做

- 不新增迁移、不改表、不改授权行为；仅评估 + 测试契约骨架，避免未经决策的破坏性变更。
- 数据库删除仍需人工确认；本方案不包含任何删除。
