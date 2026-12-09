# 研发治理周会 SOP v2（一页式）

> 适用：PMO、研发负责人（rd）、NPI 负责人、财务 BP。版本：platform v3.70.0。
> 目标：用一份只读周报 + 四联卡 + Next actions，把周会从“汇报进度”变成“处理阻断与取舍”。
> 数据边界：只读；不自动改状态、不删除数据；数据库删除仍需人工确认（见 `docs/DATABASE-DELETE-POLICY.md`）。

## 1. 会前 5 分钟

1. 打开 `/rnd` 驾驶舱：Function coverage / Hardware gates / Concept ready / Finance 四联卡。
2. 打开 `/rnd/disciplines`：确认 12 职能矩阵、重复录入提示、硬件失败门禁键。
3. 下载 `Weekly report (MD)`（`/rnd/disciplines/report`）或取 `JSON`（`/rnd/disciplines/report.json`）作为会议材料。

## 2. 会议 20 分钟议程

| 分钟 | 议题 | 看什么 | 产出 |
|---|---|---|---|
| 0–5 | 职能覆盖 | 覆盖率、缺口、重复项 | 本周关闭的职能缺口/去重负责人 |
| 5–10 | 笔电硬件 | 6 门禁、失败键、持续负载/可维修证据 | DVT/PVT 前必须补齐的证据 |
| 10–13 | 产品概念 | 概念分数、关键特性 validated、阻断 | 哪些特性必须验证/降级/放弃 |
| 13–17 | 财务 | status、alerts、最新快照趋势 | 超预算/毛利/承诺的处置（财务 BP 确认） |
| 17–20 | NPI 决策 | 最近 `npi_gate_decision/blocked` | 被拦原因、放行条件、复核人 |

## 3. Next actions 使用规则

- 周报的 `## Next actions (read-only)` 与驾驶舱列表是**建议**，不自动执行。
- 周报的 `## Finance actions (read-only)` 按 error→warning 排序，给出超预算/毛利/承诺处置建议；财务 BP 负责审批与 ERP 入账。
- 周报的 `## Finance data quality (read-only)` 汇总快照缺口（缺失/零预算/预测零/缺售价）与一致性告警（预算突变/预测骤降/实耗回退）；先修数据质量，再讨论指标。
- 周报的 `## Preflight summary (read-only)` 给出硬件阻断程序数、财务告警/缺口/一致性计数，与 `rnd-preflight.php --human` 口径保持一致。
- P1：职能缺口、概念阻断、硬件未 ready、财务 error alerts；本周必须指派负责人。
- P2：重复录入、覆盖率提升；可排入下周。
- 状态变更只能走受控表单（事项/特性），每次变更进入 SHA-256 审计哈希链；已 done/validated/dropped 为终态，不通过界面回退。

## 4. NPI 决策审计怎么看

- 成功：`npi_gate_decision`（decision/stage/三类阻断计数/R&D 映射）。
- 被拦：`npi_gate_blocked`（reason 截断 500 字）。
- 页面：NPI 项目详情 `Recent NPI gate decisions` 仅展示摘要，不展示敏感 reason 全文；完整审计由 PMO 按需查询事件表。

## 5. 134/135 升级与回滚复核

| 步骤 | 命令/文件 | 说明 |
|---|---|---|
| 备份 | DBA 备份目标库 | 上线前必须 |
| 134 表 | `database/134_rnd_function_matrix.sql` 或 `php platform/bin/rnd-function-matrix-upgrade.php` | 仅 CREATE，幂等 |
| 135 列 | `database/135_rnd_excellence_hardware.sql` 或 `bin/rnd-excellence-upgrade-dri.php` | 仅 ADD COLUMN，幂等 |
| 巡检 | `php platform/bin/rnd-excellence-healthcheck.php --json` | 表/列/索引/哈希链 |
| 回滚 | 切回上一发布标签 | 保留 134/135 表列；旧版本忽略新表/列 |
| 禁止 | DELETE/TRUNCATE/DROP | 必须人工确认 + 备份 + SQL/回滚方案 |

## 6. 证据链接

- 驾驶舱：`/rnd`
- 职能矩阵/硬件/概念/财务：`/rnd/disciplines`
- 周报 Markdown：`/rnd/disciplines/report`
- 周报 JSON：`/rnd/disciplines/report.json`
- NPI 项目详情：`/laptop-npi/programs/{id}`
- 运营手册：`docs/RND-EXCELLENCE-OPERATIONS.md`
- 验收清单：`docs/JOBS-RND-ACCEPTANCE-CHECKLIST.md`

## 7. 会议结论模板（复制到纪要）

```text
日期/参会：
1) 覆盖：__% / 缺口 __ 项 → 负责人 __
2) 硬件：ready __/__；失败键 __ → 证据补齐人 __
3) 概念：score __；blockers __ → 处置 __
4) 财务：status __；alerts __；趋势 up/down __ → 财务 BP __
5) NPI 决策：__ 条；被拦原因 __ → 复核人 __
6) 下周 P1：__（最多 5 条）
```
