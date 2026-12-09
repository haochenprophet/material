# F3 授权/密级实施方案（136 草案，未执行）

> 前置：`RND-F3-AUTHZ-DECISIONS.md` 四问需人工签字。**本文件不执行 DDL/不改权限**。
> 目的：把“方案”细化到可实施的文件、测试、回滚与验收，避免 F3 变成新的越权面。

## 1. 提案（待确认）

| # | 决策 | 建议值 |
|---|---|---|
| 1 | 财务金额可见 | rd 看自己程序、finance/admin 全量；buyer/seller/qc/npi 仅聚合 |
| 2 | 导出继承密级 | 继承 + 二次校验 + 审计事件 |
| 3 | 历史默认密级 | 继承程序；无继承 fallback `internal` |
| 4 | 硬件 payload 密级 | 新增 `hardware_secrecy` 独立字段 |

## 2. 136 迁移草案（仅文档，不放入 database/）

```sql
-- additive only; execute after F3 signoff
ALTER TABLE sc_rnd_excellence_assessment
  ADD COLUMN hardware_secrecy VARCHAR(16) NOT NULL DEFAULT 'internal';
-- optional: export audit as event rows, no new table required
-- INSERT INTO sc_rnd_excellence_event (... action='rnd_export' ...)
```

不建删除、不改旧列；回滚只需应用回滚，新增列保留。

## 3. 代码改动清单（未实施）

| 文件 | 改动 |
|---|---|
| `app/Security/Rbac.php` | 新增显式权限键（如 `rnd.finance.view`、`rnd.export`、`rnd.hardware.secret`）；禁止直接给 finance 全开 |
| `app/Data/RndFunctionMatrixPageData.php` | 财务行按角色/可见性过滤；导出前统一 `canView` |
| `app/Data/RndExcellencePageData.php` | 硬件 payload 按 `hardware_secrecy` 过滤；历史统计脱敏 |
| `app/Data/RndProgramPageData.php` | 周报财务/硬件摘要过滤 |
| `app/Router.php` | 导出端点增加权限+密级校验，写 `rnd_export` 事件 |
| `views/pages/rnd*.php` | 隐藏未授权字段；不输出可推断金额的明细 |

## 4. 验收矩阵

| 角色 | 页面金额 | 导出金额 | 硬件 payload | 周报 |
|---|---|---|---|---|
| buyer/seller/qc/npi | 聚合 | 拒绝 | 拒绝 | 脱敏 |
| rd | 自己程序 | 自己程序 | 自己程序 | 自己程序 |
| finance | 全量 | 按密级 | 拒绝 | 按密级 |
| admin | 全量 | 全量 | 全量 | 全量 |

配套测试（接入时新增）：

1. 角色×字段矩阵；
2. 页面/导出/周报三处一致；
3. 导出写审计事件；
4. 密级提升后旧缓存/周报不泄漏；
5. 越权请求 403/空数据而非 500。

## 5. 风险与停止条件

- 未签字前不执行 136；
- 若权限键仍复用 `rnd.excellence.secret`（仅 admin），不得以“已有权限”放行；
- 导出必须先过滤再序列化，禁止“先全量生成再裁剪”。

## 6. 验收

- 人工签字 + 136 预发执行 + 回滚演练；
- `verify`/`release-check` 无新增失败；
- 验收矩阵测试全 PASS。

## 7. 签字前核对命令

```bash
php bin/rnd-f3-status.php --json
php bin/rnd-program-access.php --json   # 若存在对应 CLI
```

`rnd-f3-status` 输出：DB 是否配置、138 成员表是否就绪/行数、admin/finance/rd/npi 当前策略、是否 fail-closed。
