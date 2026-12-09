# F3 授权/密级决策表（待人工确认）

> 状态：产品决策草案。**未执行任何 DDL/权限变更**；136 迁移仅规划。
> 关联：`RND-MATRIX-AUTHZ-PLAN.md`、`RND-GATE-GOVERNANCE-AUDIT-95.md`、REQ-EXC-105/106。

## 1. 四个必须回答的问题

| # | 问题 | 选项 | 建议 |
|---|---|---|---|
| 1 | 研发财务金额对哪些角色可见？ | A 全员 / B rd+finance+admin / C 仅 finance+admin | **B**（rd 看自己程序，finance 全量；buyer/seller/qc/npi 仅聚合） |
| 2 | 导出（CSV/周报）是否继承页面密级？ | A 不继承 / B 继承并二次校验 / C 禁止导出 | **B**（导出走同一 secrecy 过滤 + 审计） |
| 3 | 历史数据默认密级？ | A internal / B confidential / C 按程序继承 | **C**，无继承时 fallback `internal` |
| 4 | 硬件 payload 是否单独密级？ | A 跟随评估 / B 单独 `hardware_secrecy` / C 不限制 | **B**（硬件客户/供应商信息更敏感） |

## 2. 最小落地（136，additive）

```sql
ALTER TABLE sc_rnd_excellence_assessment ADD COLUMN hardware_secrecy VARCHAR(16) NOT NULL DEFAULT 'internal';
-- 可选：export_audit 表 / 现有事件表记录 export 动作，不新增删除
```

- 页面：`RndExcellencePageData`/`RndFunctionMatrixPageData` 统一 `canViewSecrecy()` 过滤。
- 导出：`Pdo...` 查询先过滤再序列化；写 `rnd_export` 审计事件。
- 周报：密级字段脱敏，不输出明细金额给无权限角色。
- 测试：buyer/seller/qc/npi 不得见金额/payload；finance/rd/admin 按表；导出与页面一致。

## 3. 兼容与风险

- 现有 `rnd.excellence.secret` 仅 admin，若按 B 放开需新增显式权限键，避免“给角色就泄密”。
- 136 未执行前，页面/导出必须继续 fail-closed（不显示未授权字段），不能依赖“以后补”。
- 需求追踪：本文件为 REQ-EXC-137（决策草案）；DDL/实现单独立项。

## 4. 验收（人工决策后）

1. 四问答案签字；
2. 136 预发执行 + 回滚脚本；
3. 权限矩阵测试（角色×字段）；
4. 导出/页面/周报三处一致性测试；
5. 审计事件可回放。
