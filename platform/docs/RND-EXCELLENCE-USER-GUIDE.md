# 研发产品卓越层 · 角色使用指南

> 版本：platform v3.70.0；入口：`/rnd/excellence`（工作台）、`/rnd/programs/{id}`（程序详情）、`/laptop-npi`（NPI）。  
> 前置：已执行 131/旧库升级 CLI，healthcheck FAIL=0；角色权限由管理员分配。

## 1. 研发负责人（rd）· 每周 15 分钟

### 1.1 打开工作台先看三件事

1. **五透镜 KPI**：Focus/Craft/Ownership/Accountability/Ship 哪一透镜掉分；
2. **阻断项（gate blockers）**：未评估、分数 blocker、DRI 不完整、WIP 超限、缺 Ship 里程碑、Ship 延迟无原因、评审逾期；
3. **组合评分卡**：哪些程序 excellent/strong/watch/risk。

### 1.2 填写/更新评估

1. 进入 `/rnd/excellence` → “评估”表单；
2. 选择程序，填写 24 PI 的 19 个自动项证据与 5 个 manual 项（季度评审纪要为证据）；
3. 选择保密等级：`public` / `internal` / `confidential` / `secret`；
   - `secret` 仅管理员可提交；其他人提交会被拒绝；
4. 保存后看分数与等级；分数 = `100 − 10×blockers − 5×warnings`，未评估按 40 分 risk。

### 1.3 设置专注与 WIP

1. “专注”表单新增专注项，写明目标、负责人、截止日；
2. 保持 `进行中专注项 ≤ WIP 上限`，超限会阻断阶段门；
3. 完成后归档（只允许归档，不删除历史）。

### 1.4 DRI 与评审

1. DRI 五维：产品方向、技术架构、交付节奏、质量、商业结果；每维指定唯一负责人；
2. 评审日历：计划评审日期、状态 `planned/done/late`；逾期未完成会阻断；
3. 每次评审写结论与下一步，不伪造“已评审”。

### 1.5 Ship 与阶段门

1. 为程序设置 Ship 里程碑日期；
2. 若延期，必须填写原因，否则阻断；
3. 申请 R&D 阶段批准时，系统自动跑卓越门禁；不通过会拒绝并提示具体阻断项。

## 2. NPI 负责人 · 阶段批准前

1. 打开 NPI 阶段决策页；
2. 系统按 `project_id` 映射 R&D 程序：
   - 无映射：按无评估/risk 处理；
   - **多个映射：fail-closed，禁止批准**，先治理唯一性；
3. 门禁不通过时，不要绕过：回到 `/rnd/excellence` 补齐评估/专注/评审/Ship；
4. 批准记录与卓越门禁结果同事务留痕（审计事件）。

## 3. PMO · 季度与月度

| 频率 | 动作 |
|---|---|
| 季度 | 组织 5 条 manual PI 评审，形成纪要并在评估中引用；抽样核对自动项证据 |
| 月度 | 检查评审逾期、Ship 延期原因、WIP 超限；推动治理而非改分 |
| 发布前 | 复核 `secret` 项目导出/分享；确认 healthcheck WARN 已登记 |
| 审计 | 工作台“操作审计”查看事件；发现异常跑 healthcheck 链校验（断裂=FAIL） |

## 4. 管理员 · 权限与密级

- `rnd.view`：查看工作台/程序卓越面板（受限密级只见徽章）；
- `rnd.manage`：评估/专注/评审/状态写入；
- `rnd.excellence.secret`：仅管理员通配，用于绝密评估；
- 不允许通过角色硬编码绕过能力；新增权限走能力配置。

## 5. 常见阻断与处理

| 提示 | 处理 |
|---|---|
| 未评估 | 先提交评估；无评估按 40 分 risk |
| DRI 不完整 | 五维补齐唯一负责人 |
| WIP 超限 | 归档已完成专注项或调整优先级 |
| 缺 Ship 里程碑 | 设置日期；延期必须写原因 |
| 评审逾期 | 完成评审并更新 `done`；说明延期 |
| NPI 映射多个 R&D 程序 | DBA/研发治理 `project_id` 唯一性后再批准 |
| secret 提交被拒 | 仅管理员可提交；联系管理员或改密级 |

## 6. 部署/运维速查

```powershell
php platform/bin/rnd-excellence-healthcheck.php --json   # CI 可读；FAIL=0
php platform/bin/rnd-excellence-upgrade-dri.php          # 旧库幂等补列
php platform/bin/verify.php                              # 期望 1286/0/0
php platform/bin/release-check.php                       # 仅既有 e2e 基线 BLOCKED
```

> 详细：`RND-EXCELLENCE-OPERATIONS.md`、`RND-EXCELLENCE-RELEASE-NOTES.md`、`RND-EXCELLENCE-FINAL-REPORT.md`。
