# 研发产品卓越层 · 循环验证日志（截至 2026-12-08 02:19 CST）

> 用途：记录 1→5 循环每轮的验证证据，供 09:00 汇总与发布审计追溯；数字以每轮冻结后的实际命令输出为准。
> 基线：platform **v3.70.0**（`git-ai-test-v3.70.0`）；`verify` 1286 PASS / 0 FAIL / 0 WARN（最近一次 02:39 CST）。

## 1. 当前测试基线

| 测试 | 结果 |
|---|---|
| `rnd-excellence-domain.php` | PASS 162 / FAIL 0 |
| `rnd-excellence-repository.php` | PASS 81 / FAIL 0 |
| `rnd-excellence-pages.php` | PASS 78 / FAIL 0 |
| `rnd-excellence-contract.php` | PASS 61 / FAIL 0 |
| `rnd-excellence-integration.php` | PASS 62 / FAIL 0（含 SQLite 门禁/事件/哈希链） |
| `rnd-excellence-db-e2e.php` | PASS 7 / FAIL 0 |
| `rnd-excellence-release-readiness.php` | PASS 30 / FAIL 0 |
| R&D 回归 | 113 / 60 / 36 / 208 / 112 / 50 / 22 / 49 / 40 / 14 全 PASS |
| NPI 回归 | 144 / 92 / 72 / 38 全 PASS |
| i18n | UI 中文残留 0 / 业务 718（P3）/ 130 路由 |
| release-check | 仅既有 e2e 基线 7/10 FAIL（BLOCKED）；其余 PASS，无新增失败 |

## 2. 迭代验证记录

| 迭代 | 时间（CST） | 关键交付 | 验证证据 |
|---|---|---|---|
| 1 | 12-07 22:40 | 五透镜/24 PI 引擎、工作台、RBAC/i18n | domain 108 / pages 36 / contract 36 |
| 2 | 12-07 23:00 | 迁移 131 + 仓储 + 评估/组合持久化 | repo 42 / DB E2E 7 |
| 3 | 12-07 23:20 | 评审日历、R&D 卓越面板、阶段门 guard | integration 28 / pages 52 |
| 4 | 12-07 23:30 | 审计 P1：unassessed/等级/评审状态/WIP-Ship-评审门禁 | domain 128 |
| 5 | 12-07 23:40 | DRI 深度、NPI 卓越守卫 | domain 143 / repo 51 |
| 6 | 12-08 00:20 | 24 PI 机制化、评审 KPI、旧库升级 CLI | domain 162 / contract 46 |
| 7 | 12-08 00:45 | 审计事件表/页面、upsert 并发重试、运营手册 | repo 69 / pages 62 / integration 40 |
| 8 | 12-08 00:50 | 发布收口、CLI schema 对齐、QA/审计冻结 | pages 67 / contract 52 |
| 9 | 12-08 01:05 | 密级页面级控制、secret 写入守卫、V9-1 修复 | pages 76 / contract 61 / integration 51 |
| 10 | 12-08 01:12 | 部署健康检查脚本 | SQLite healthcheck 13/0 |
| 11 | 12-08 01:19 | 目标验收清单、NPI 重复映射 fail-closed | pages 78 / integration 55 |
| 12 | 12-08 01:24 | 密级能力化、健康检查映射治理 | contract 61 |
| 13 | 12-08 01:29 | 24 PI 实现追踪矩阵、升级 CLI 对齐 | 文档/契约回归 |
| 14 | 12-08 01:35 | R&D 创建 project_id 防重 | integration 59 |
| 15 | 12-08 01:45 | 增量审计 GO-WITH-RISKS（P0/P1=0）、文档收口 | 审计报告/矩阵 |
| 16 | 12-08 01:50 | 可选唯一索引 132、healthcheck 索引 WARN | 治理工具/回归 |
| 17 | 12-08 01:55 | healthcheck 关键索引校验 | SQLite 17/0 |
| 18 | 12-08 02:00 | 发布就绪包（身份/SHA/DBA步骤/回滚/签署） | 文档评审 |
| 19 | 12-08 02:05 | 发布就绪一致性门禁 | readiness 30 PASS |
| 20 | 12-08 02:14 | 事件 SHA-256 哈希链 + 篡改校验 | repo 81 / integration 62 |
| 21 | 12-08 02:18 | healthcheck JSON/secrecy/哈希长度一致性 | healthcheck SQLite 24/0 |
| 22 | 12-08 02:25 | 最终增量审计 + P2 修复（FOR UPDATE/链 FAIL/REQ-032） | readiness 30 / repo 81 |
| 23 | 12-08 02:30 | 最终审计复核（GO-WITH-RISKS，无 P0/P1） | 审计报告 241 行 |
| 24 | 12-08 02:35 | healthcheck `--json` 自动监控 | JSON SKIP/正常 |
| 25 | 12-08 02:39 | JSON 契约测试 | healthcheck-json 8 PASS |
| 26 | 12-08 02:46 | 发布说明（用户/部署/已知问题） | 文档评审 |
| 27 | 12-08 02:55 | 角色使用指南（rd/NPI/PMO） | 用户指南 |
| 28 | 12-08 03:01 | 产物 SHA-256 摘要 | verify 1283 |
| 29 | 12-08 03:04 | 摘要一致性测试 | artifact-digest 12 PASS |
| 30 | 12-08 03:10 | 代码冻结与验证策略 | verify 1285 |
| 31 | 12-08 03:13 | 冻结期回归 #1（9 测试 + verify） | 全 PASS，verify 1286/0/0 |
| 32 | 12-08 03:14 | 冻结期回归 #2（9 测试 + healthcheck + verify） | 全 PASS，verify 1286/0/0 |
| 33 | 12-08 03:17 | 冻结期完整 release-check #1 | 仅既有 e2e 基线 BLOCKED，无新增失败 |
| 34 | 12-08 03:18 | 冻结期回归 #3 + 变更审计 | 9 测试全 PASS；仅 manifest.json 差异；verify 1286/0/0 |

## 3. 复跑命令

```powershell
php material/platform/bin/verify.php
php material/platform/tests/rnd-excellence-domain.php
php material/platform/tests/rnd-excellence-repository.php
php material/platform/tests/rnd-excellence-pages.php
php material/platform/tests/rnd-excellence-contract.php
php material/platform/tests/rnd-excellence-integration.php
php material/platform/tests/rnd-excellence-db-e2e.php
php material/platform/tests/rnd-excellence-release-readiness.php
php material/platform/bin/release-check.php
php material/platform/bin/rnd-excellence-healthcheck.php
```

## 4. 变更控制

- 每轮新增/变更代码后：lint → 相关测试 → `git add platform` → `bin/snapshot.php` → `verify.php`；发布前再跑 `release-check.php`。
- 文档/版本变更后：`rnd-excellence-release-readiness.php` 必须 PASS（含 8 个关键文件 SHA 对账）。
- 09:00 循环停止时：复跑上述命令，按本日志汇总轮次，标记 goal 完成。

## 5. 已知边界（不阻塞发布）

1. 132 唯一索引需 DBA 清理历史重复后执行；
2. 事件哈希链 tamper-evident，无外部签名/时间戳，并发写可能分叉（低并发假设）；
3. 密级仅页面级脱敏，API/仓储/导出无行级隔离；
4. 5 条 manual PI 依赖季度人工评审纪要；
5. healthcheck 不校验列类型全量差异；MySQL 真库未执行（DBA 前置）。
| 100 | 12-08 14:45 | 上轮卡点分类展示（REQ-074）+ 集成窗口修正 | gate 31 PASS；release-check 仅 e2e；verify 1302 |
| 101 | 12-08 14:51 | 测试边界提取替代固定窗口（REQ-075） | NPI integration 39 PASS；release-check 仅 e2e；verify 1302 |
| 102 | 12-08 14:57 | 顺序锚点断言防静默通过（REQ-076） | gate 31 / NPI 39 / excellence 62 PASS；release-check 仅 e2e；verify 1302 |
| 103 | 12-08 15:03 | 发布清单完整性守卫（REQ-077） | manifest-audit 7 PASS；release-check 仅 e2e；verify 1303 |
| 104 | 12-08 15:09 | 财务快照一致性诊断（REQ-078） | pages 79 / pagedata 25 PASS；release-check 仅 e2e；verify 1303 |
| 105 | 12-08 15:15 | 交付物缺口 owner 建议（REQ-079） | pages 83 PASS；i18n UI 0；release-check 仅 e2e；verify 1303 |
| 106 | 12-08 15:21 | 概念证据动作清单（REQ-080） | pages 87 / pagedata 26 PASS；release-check 仅 e2e；verify 1303 |
| 107 | 12-08 15:26 | 硬件 payload 离线校验器（REQ-081） | validate 7 PASS；release-check 仅 e2e；verify 1305 |
| 108 | 12-08 15:32 | 财务快照离线校验器（REQ-082） | finance-validate 7 PASS；release-check 仅 e2e；verify 1307 |
| 109 | 12-08 15:38 | 校验器样例夹具 + 预发清单（REQ-083） | fixtures 8 PASS；release-check 仅 e2e；verify 1308 |
| 110 | 12-08 15:44 | NPI preflight JSON 端点（REQ-084） | gate 33 / NPI pages 72 PASS；hash 同步；release-check 仅 e2e；verify 1308 |
| 111 | 12-08 15:50 | 研究增量 v4（S17–S19/原则 12，REQ-085） | excellence-pages 85 PASS；release-check 仅 e2e；verify 1308 |
| 112 | 12-08 15:57 | 电池可更换结构化门禁（REQ-086） | hardware 39 / pages 88 PASS；hash 同步；release-check 仅 e2e；verify 1308 |
| 113 | 12-08 16:03 | 电池可更换可视化（表/预览/样例，REQ-087） | pages 89 / gate 34 / fixtures 9 PASS；release-check 仅 e2e；verify 1308 |
| 114 | 12-08 16:09 | 阶段证据逾期优先（REQ-088） | gate 35 PASS；release-check 仅 e2e；verify 1308 |
| 115 | 12-08 16:15 | 新能力入口可达性审计（REQ-089） | pages 91 PASS；release-check 仅 e2e；verify 1308 |
| 116 | 12-08 16:20 | 70 轮发布复核 v2（REQ-090） | pages 92 / requirement 90 PASS；release-check 仅 e2e；verify 1308 |
| 117 | 12-08 16:26 | 决策↔审计一致性诊断（REQ-091） | gate 41 PASS；release-check 仅 e2e；verify 1308 |
| 118 | 12-08 16:32 | 财务快照缺口诊断（REQ-092） | pages 94 / pagedata 28 PASS；release-check 仅 e2e；verify 1308 |
| 119 | 12-08 16:38 | 职能关注 Top5（REQ-093） | pages 97 PASS；release-check 仅 e2e；verify 1308 |
| 120 | 12-08 16:44 | 批准阶段证据完整性诊断（REQ-094） | gate 45 PASS；release-check 仅 e2e；verify 1308 |
| 121 | 12-08 16:50 | 预览纯函数独立单测 + 仓储实例去重（REQ-095） | unit 9 PASS；release-check 仅 e2e；verify 1309 |
| 122 | 12-08 16:56 | 周报财务数据质量章节（REQ-096） | weekly 23 PASS；release-check 仅 e2e；verify 1309 |
| 123 | 12-08 17:02 | PageData 纯函数独立单测（REQ-097） | unit 13 PASS；release-check 仅 e2e；verify 1310 |
| 124 | 12-08 17:10 | 统一预发校验入口 rnd-preflight（REQ-098） | preflight 7 PASS；首次环境中断后重跑，release-check 仅 e2e；verify 1312 |
| 125 | 12-08 17:16 | preflight all 双项模式（REQ-099） | preflight 9 PASS；release-check 仅 e2e；verify 1312 |
| 126 | 12-08 17:26 | preflight --human 单行汇总（REQ-100） | preflight 11 PASS；环境中断重跑，release-check 仅 e2e；verify 1312 |
| 127 | 12-08 17:34 | 3 只读子智能体审计 + P0/P1 修复/周报预发汇总（REQ-101/102） | 135 DDL、NPI go 守卫、审计最新序、电池日历、preflight 校验修复；verify 1312；release-check 仅 e2e |
| 128 | 12-08 17:56 | 2 个 UI/流程子智能体审计 + 硬件证据保留/UI 流程方案（REQ-103/104） | repo 86；UI P1×4/流程 P0×2 记录；verify 1312；release-check 仅 e2e |
| 129 | 12-08 18:08 | U1：gate_not_evaluated + 只读决策表单 + 复核（REQ-105） | gate 48 / matrix 100 / NPI 73 PASS；verify 1312；release-check 仅 e2e |
| 130 | 12-08 18:18 | 周报门禁证据缺口（REQ-106）+ 表单只读盘点 | weekly 26 PASS；gate 48 / NPI 73；verify 1312；release-check 仅 e2e |
| 131 | 12-08 18:26 | U1 收口：7 个写表单权限隐藏 + 运行态只读断言（REQ-107） | NPI pages 74 / R&D pages 51 PASS；verify 1312；release-check 仅 e2e |
| 132 | 12-08 18:36 | U2 前端：评估锁定/CSP 安全确认/空决策拒绝（REQ-108） | excellence 86 / NPI 76 / R&D 52 / integration 63；verify 1312；release-check 仅 e2e |
| 133 | 12-08 18:49 | U2 后端加固 + 项目管理审计（REQ-109/110） | excellence pages 89 / integration 63；PM 10 项 P1；verify 1312；release-check 仅 e2e |
| 134 | 12-08 19:00 | 程序计划日期接线（模板权重，REQ-111） | repo 118 PASS；verify 1312；release-check 仅 e2e |
| 135 | 12-08 19:03 | P1-A 收口：计划权重 + 引擎延期/健康正负控（REQ-111） | repo 120 PASS；verify 1312；release-check 仅 e2e |
| 136 | 12-08 19:16 | 计划日期页面 E2E + 健康度契约（REQ-112/113） | schedule-e2e 12 PASS；verify 1313；release-check 仅 e2e |
| 137 | 12-08 19:25 | 行业健康均值含真实 0 分（REQ-114） | schedule-e2e 14 PASS；verify 1313；release-check 仅 e2e |
| 138 | 12-08 19:34 | 任务中心项目关联（REQ-115） | task 16 / wiring 12 PASS；Router 哈希同步；release-check 仅 e2e；verify 1313 |
| 139 | 12-08 19:36 | 任务创建/更新 POST E2E（REQ-116） | post-e2e 6 PASS；verify 1314；release-check 仅 e2e |
| 140 | 12-08 19:49 | 研究增量 v5 S20–S24/原则 13–14（REQ-117） | pages 90 PASS；来源复核更正 S20 已被 2026/1770 取代；verify 1314 |
| 141 | 12-08 19:56 | 阶段门治理差距审计（REQ-118） | pages 91 / requirement 118 PASS；G1–G5 计划；verify 1314；release-check 仅 e2e |
| 142 | 12-08 20:04 | G1 部分：账号责任人 + 决策依据快照（REQ-119） | integration 64；Router 哈希同步；verify 1314；release-check 仅 e2e |
| 143 | 12-08 20:10 | 独立签核策略（REQ-120） | signoff-policy 10 PASS；verify 1315；release-check 仅 e2e |
| 144 | 12-08 20:22 | G2 零 DDL 独立签核端点+决策校验（REQ-121） | repo 124 / integration 65；Router 哈希同步；verify 1315；release-check 仅 e2e |
| 145 | 12-08 20:21 | 签核 HTTP E2E（REQ-122） | signoff-e2e 6 PASS；verify 1316；release-check 仅 e2e |
| 146 | 12-08 20:33 | NPI 三态决策映射（REQ-123） | policy 9 / repo 92；verify 1317；release-check 仅 e2e |
| 147 | 12-08 20:33 | 第 100 轮里程碑复盘（REQ-124） | verify 1317；release-check 实测仅 e2e 7/10；manifest 2367；REQ 124 |
| 148 | 12-08 20:43 | G3 严格门禁策略与开关（REQ-125） | gate-guard 11 PASS；verify 1318；release-check 仅 e2e；Router 接线待下一轮 |
| 149 | 12-08 20:42 | G3 策略补强：gate_state_unavailable/环境隔离（REQ-125） | gate-guard 20；release-check 清 RND_GATE_STRICT；verify 1318；仅 e2e |
| 150 | 12-08 20:53 | G3 Router 接线：strict NPI GO 阻断（REQ-125） | integration 66 / guard 20；verify 1318；release-check 仅 e2e |
| 151 | 12-08 21:03 | G3 strict 负向用例：无评估/空硬件（REQ-125） | integration 68；verify 1318；release-check 仅 e2e |
| 152 | 12-08 21:11 | G4 部分：审计失败可见告警（REQ-126） | integration 69；Router 哈希同步；verify 1318；release-check 仅 e2e |
| 153 | 12-08 21:20 | G4 拦截/成功审计失败均告警（REQ-126） | integration 69；verify 1318；release-check 仅 e2e |
| 154 | 12-08 21:12 | G4 NPI 决策+哈希审计同事务（REQ-127） | integration 70；appendEvent 布尔/通用错误；verify 1318；仅 e2e |
| 155 | 12-08 21:25 | G4 决策事务回调动态回滚测试（REQ-128） | NPI repo 94；verify 1318；release-check 仅 e2e |
| 156 | 12-08 21:23 | G4 R&D 决策+哈希审计同事务（REQ-129） | repo 126 / integration 71；verify 1318；仅 e2e |
| 157 | 12-08 21:31 | G4 strict 审计缺表回滚夹具（REQ-130） | NPI repo 95；verify 1318；release-check 仅 e2e |
| 158 | 12-08 21:39 | G4 strict 链头失败阻止写入 + R&D 缺表回滚（REQ-131） | R&D repo 127 / NPI 95；verify 1318；仅 e2e |
| 159 | 12-08 21:47 | G4 并发/链头评估稿 + strict SOP（REQ-132，仅文档） | 复核指出链头锁/双连接测试未实现、SOP 不可执行；verify 1318；仅 e2e |
| 160 | 12-08 21:59 | G4 哈希链链头行锁+双连接测试（REQ-133） | chain-head 5；verify 1319；release-check 仅 e2e；MySQL 实库待验证 |
| 161 | 12-08 22:07 | G4 链头一致性校验 + strict 预扫 CLI（REQ-134） | chain-head 7 / scan 4；verify 1320；仅 e2e |
| 162 | 12-08 22:17 | healthcheck 链头校验 + strict --status（REQ-135） | scan 5 / healthcheck-json 8；verify 1320；仅 e2e |
| 163 | 12-08 22:27 | strict 部署注入文档 + MySQL gated 测试（REQ-136） | verify 1321；mysql 测试 SKIP；release-check 仅 e2e |
| 164 | 12-08 22:37 | strict 预检 CLI + F3 决策草案（REQ-137/138） | preflight 5；verify 1322；release-check 仅 e2e |
| 165 | 12-08 22:47 | 签核状态可视化（REQ-139） | pages 53 / excellence-pages 100；verify 1322；仅 e2e |
| 166 | 12-08 23:01 | 任务中心逾期/到期/无负责人筛选（REQ-140） | task 19；verify 1322；release-check 仅 e2e |
| 167 | 12-08 23:11 | 我的/阻塞任务视图（REQ-141） | task-wiring 13；verify 1322；release-check 仅 e2e |
| 168 | 12-08 23:21 | 任务依赖详情列（REQ-142） | task 20 / wiring 14；verify 1322；仅 e2e |
| 169 | 12-08 23:31 | 研发程序逾期筛选（REQ-143） | pages 54 / excellence-pages 104；verify 1322；仅 e2e |
| 170 | 23:41 | 研发程序健康筛选（REQ-144） | pages 54 / excellence-pages 105；verify 1322；仅 e2e |
| 171 | 23:51 | 程序列表筛选计数口径提示（REQ-145） | pages 54 / excellence 106；verify 1322；仅 e2e |
| 172 | 00:01 | 筛选视图 KPI 全部按筛选集重算（REQ-146） | pages 54 / excellence 106；verify 1322；仅 e2e |
| 173 | 00:11 | 任务依赖未完成标记/tooltip（REQ-147） | wiring 15 / excellence 107；verify 1322；仅 e2e |
| 174 | 00:21 | MySQL 预发清单+复核修订（REQ-148） | 链头回填/135/SKIP≠PASS/回滚写窗口；verify 1322；仅 e2e |
| 175 | 00:31 | 链头初始化/回填 CLI（REQ-149） | head-init 5；verify 1323；release-check 仅 e2e |
| 176 | 00:41 | 移动端职能矩阵横向滚动（REQ-150） | pages 55 / excellence 110；verify 1323；仅 e2e |
| 177 | 00:51 | 决策失败保留评审意见（REQ-151） | pages 56 / integration 71；Router 哈希同步；verify 1323；仅 e2e |
| 178 | 01:01 | NPI 决策失败保留输入（REQ-152） | npi-pages 77 / excellence 112；verify 1323；仅 e2e |
| 179 | 01:11 | 研究增量 S25–S27/原则 15–16/审计 v6（REQ-153） | excellence 113；verify 1323；仅 e2e |
| 180 | 01:21 | 关键筛选/决策表单 aria-label（REQ-154） | wiring 16 / npi-pages 78；verify 1323；仅 e2e |
| 181 | 01:31 | 对外声明核算契约（REQ-155） | claim 9；verify 1324；仅 e2e；未接 DB |
| 182 | 01:41 | 声明只读接入硬件就绪（REQ-156） | hardware 42；engine 哈希同步；verify 1324；仅 e2e |
| 183 | 01:51 | 硬件表展示声明统计 v/i/s（REQ-157） | matrix-pages 100；verify 1324；仅 e2e |
| 184 | 02:01 | 筛选 label 关联控件（REQ-158） | wiring 17 / excellence 118；verify 1324；仅 e2e |
| 185 | 02:11 | 任务完成依赖守卫（REQ-159） | task 21 / wiring 18；Router 哈希同步；verify 1324；仅 e2e |
| 186 | 02:21 | 任务完成守卫下沉仓储事务（REQ-160） | task 23；verify 1324；仅 e2e |
| 187 | 02:31 | 硬件页声明证据聚合提示（REQ-161） | matrix-pages 100 / excellence 120；verify 1324；仅 e2e |
| 188 | 02:41 | 修复 strict 预检 SQLite fatal + e2e（REQ-162） | preflight-e2e 4；verify 1325；仅 e2e |
| 189 | 02:51 | strict 预扫 SQLite e2e（REQ-163） | scan-e2e 4；verify 1326；仅 e2e |
| 190 | 03:01 | 研发程序状态筛选（REQ-164） | pages 59 / excellence 123；verify 1326；仅 e2e |
| 191 | 03:11 | healthcheck SQLite e2e（REQ-165） | healthcheck-e2e 3；verify 1327；仅 e2e |
| 192 | 03:21 | 硬件页声明明细表（REQ-166） | excellence 125；verify 1327；仅 e2e |
| 193 | 03:31 | NPI 列表阶段筛选（REQ-167） | npi-pages 79 / excellence 126；i18n 残留修复；verify 1327；仅 e2e |
| 194 | 03:41 | NPI 筛选计数提示（REQ-168） | npi-pages 80 / excellence 127；verify 1327；仅 e2e |
| 195 | 04:06 | 修复 CLI 假通过/页面筛选缺陷（REQ-169） | chain-head 8 / cli-robust 2；verify 1328；仅 e2e |
| 196 | 04:16 | NPI 详情生命周期异常兜底（REQ-170） | npi-pages 81 / excellence 129；verify 1328；仅 e2e |
| 197 | 04:26 | 旧测试静默异常治理（REQ-171） | silent-regression 4；verify 1329；仅 e2e |
| 198 | 04:36 | 测试严格退出扫描工具（REQ-172） | strict-scan 4；verify 1330；仅 e2e |
| 199 | 04:46 | 批量严格扫描 31 测试（REQ-173） | 31 PASS / 0 FAIL；verify 1330；仅 e2e |
| 200 | 04:56 | 严格扫描 SKIP 判定 + 第二批（REQ-174） | 累计 114 测试 0 失败；verify 1330；仅 e2e |
| 201 | 05:06 | 第三批严格扫描（REQ-175） | 累计 131 测试 0 失败；verify 1330；仅 e2e |
| 202 | 05:16 | 第四批严格扫描/旧格式兼容（REQ-176） | 累计 157 测试 0 失败；verify 1330；仅 e2e |
| 203 | 05:26 | 第五批严格扫描/遗留缺陷登记（REQ-177） | 186 有效扫描；3 遗留；verify 1330；仅 e2e |
| 204 | 05:36 | 修复 app.js 全局 ready 未定义（REQ-178） | file-preview-browser 23 PASS；verify 1330；仅 e2e |
| 205 | 05:46 | 第六批严格扫描 34 测试（REQ-179） | 累计 220 有效扫描；verify 1330；仅 e2e |
| 206 | 05:56 | 第七批严格扫描 42 测试（REQ-180） | 累计 262 有效扫描；verify 1330；仅 e2e |
| 207 | 06:06 | 第八批严格扫描 22 测试（REQ-181） | 累计 284 有效扫描；verify 1330；仅 e2e |
| 208 | 06:16 | 全量严格扫描 348 测试（REQ-182） | 346 PASS / 2 环境依赖失败；verify 1330；仅 e2e |
| 209 | 06:26 | DB pending 预检报告（REQ-183） | db-pending 3；verify 1331；仅 e2e |
| 210 | 06:36 | MySQL 迁移分批计划 + pending 分组（REQ-184） | db-pending 4；verify 1331；仅 e2e |
| 211 | 06:46 | F3 实施方案/136 草案（REQ-185） | excellence 144；verify 1331；仅 e2e；未执行 DDL |
| 212 | 06:56 | 程序详情逾期天数提示（REQ-186） | pages 61 / excellence 145；verify 1331；仅 e2e |
| 213 | 07:06 | NPI 详情目标上市逾期提示（REQ-187） | npi-pages 82 / excellence 146；verify 1331；仅 e2e |
| 214 | 07:16 | NPI 列表逾期上市筛选（REQ-188） | npi-pages 83 / excellence 147；verify 1331；仅 e2e |
| 215 | 07:26 | NPI 列表逾期上市 KPI（REQ-189） | npi-pages 84 / excellence 148；verify 1331；仅 e2e |
| 216 | 07:36 | R&D 列表逾期 KPI（REQ-190） | pages 62 / excellence 149；verify 1331；仅 e2e |
| 217 | 07:46 | 任务依赖未完成禁用完成按钮（REQ-191） | task-wiring 20 / excellence 150；verify 1331；仅 e2e |
| 218 | 08:11 | 矩阵/周报 fail-closed 收紧（REQ-192） | matrix-authz 6 / pagedata 28 / authz 9；verify 1332；仅 e2e |
| 219 | 08:21 | 矩阵/周报财务与导出仅 admin（REQ-192 收紧） | matrix-authz 6 / matrix 100；verify 1332；仅 e2e |
| 220 | 08:31 | 程序列表/详情预算掩码（REQ-193） | pages 63 / excellence 152；verify 1332；仅 e2e |
| 221 | 08:41 | 研发财务只读页 / rnd.finance.view（REQ-194） | rnd-finance 8；verify 1333；仅 e2e |
| 222 | 08:51 | 研究增量 v7：S28–S29/原则 17–18（REQ-195） | excellence 154；verify 1333；仅 e2e |
| 223 | 09:01 | 硬件服务就绪 service_kit/电池耗时（REQ-196） | hardware 45 / matrix 101；verify 1333；仅 e2e |
| 224 | 09:11 | 服务四件套录入（REQ-197） | matrix 102 / excellence 156；verify 1333；仅 e2e |
| 225 | 09:21 | 研发财务 CSV 导出（REQ-198） | rnd-finance 10 / excellence 157；verify 1333；仅 e2e |
| 226 | 09:31 | 财务导出写 rnd_export 审计（REQ-199） | rnd-finance 11 / excellence 158；verify 1333；仅 e2e |
| 227 | 09:41 | CSV 公式注入防护（REQ-200） | rnd-finance 12 / excellence 159；verify 1333；仅 e2e |
| 228 | 09:51 | CsvSafe helper + 多导出覆盖（REQ-201） | csv-safe 8；verify 1334；仅 e2e |
| 229 | 10:01 | 导出服务接入 CsvSafe（REQ-202） | csv-safe 11 / excellence 161；verify 1334；仅 e2e |
| 230 | 10:11 | 180 轮阶段复盘（REQ-203） | excellence 162；verify 1334；仅 e2e；manifest 2405 |
| 231 | 10:21 | 统一导出审计 RndExportAudit（REQ-204） | export-audit 6；verify 1335；仅 e2e |
| 232 | 10:31 | 需求导出审计（REQ-205） | export-audit 7；verify 1335；仅 e2e |
| 233 | 10:41 | R&D 可见性策略类（REQ-206） | visibility 8；verify 1336；仅 e2e |
| 234 | 10:51 | 审计修复：raw 下载审计/需求 GET 导出/UI 移动与提交态（REQ-207..209） | verify 1338；仅 e2e |
| 235 | 11:01 | 财务/支付 JSON 对象级授权（REQ-210） | finance-object-authz 6；verify 1339；仅 e2e |
| 236 | 11:11 | R&D/NPI 列表 a11y 标签（REQ-211） | pages 64 / npi-pages 85；verify 1339；仅 e2e |
| 237 | 11:21 | 财务 CSV 接线 ExportGuard（REQ-212） | export-audit 11；verify 1339；仅 e2e |
| 238 | 11:31 | 矩阵/详情表单 label 包装（REQ-213） | label-a11y 3；verify 1340；仅 e2e |
| 239 | 11:41 | 标题层级/错误页 H1（REQ-214） | heading-a11y 4；verify 1341；仅 e2e |
| 240 | 11:51 | 导出守卫多端点接线（REQ-215） | export-audit 12；verify 1341；仅 e2e |
| 241 | 12:01 | 剩余矩阵/详情控件 aria-label（REQ-216） | label-a11y 5；verify 1341；仅 e2e |
| 242 | 12:11 | F3 own 成员关系基础（REQ-217） | program-access 8；verify 1342；仅 e2e；138 未执行 |
| 243 | 12:21 | 程序成员列表/添加（REQ-218） | program-access 10 / final-items 49；verify 1342；仅 e2e |
| 244 | 12:31 | NPI 就绪页筛选 a11y（REQ-219） | label-a11y 6；verify 1342；仅 e2e |
| 245 | 12:41 | R&D 迁移 SQL 安全扫描（REQ-220） | migration-safety 4；verify 1343；仅 e2e |
| 246 | 12:51 | 132 唯一索引前置检查（REQ-221） | unique-preflight 3；verify 1344；仅 e2e |
| 247 | 13:01 | 200 轮复盘/全量严格扫描（REQ-222） | 362 测试 360 PASS/2 环境；verify 1344；仅 e2e |
| 248 | 13:11 | 成员添加审计事件（REQ-223） | program-access 11；verify 1344；仅 e2e |
| 249 | 13:21 | 详情错误页 404 语义（REQ-224） | final-items 49；verify 1344；仅 e2e |
| 250 | 13:31 | 成员管理显式权限键（REQ-225） | program-access 12；verify 1344；仅 e2e |
| 251 | 13:41 | 第 200 轮复核（REQ-226） | excellence 184；verify 1344；仅 e2e；manifest 2421 |
| 252 | 13:51 | MySQL 窗口聚合预检（REQ-227） | window-report 4；verify 1345；仅 e2e |
| 253 | 14:01 | 成员添加输入校验（REQ-228） | program-access 14；verify 1345；仅 e2e |
| 254 | 14:11 | 研究增量 v8：S30–S31/原则 19–20（REQ-229） | excellence 187；verify 1345；仅 e2e |
| 255 | 14:21 | 维修评分证据字段（REQ-230） | hardware 47 / matrix 103；verify 1345；仅 e2e |
| 256 | 14:31 | 硬件表用户输入转义（REQ-231） | matrix 104；verify 1345；仅 e2e |
| 257 | 09:59 | 硬件保存合并未知字段（REQ-232） | matrix 105；verify 1345；仅 e2e |
| 258 | 10:09 | 周报服务/维修评分证据（REQ-233） | weekly-report 28 / excellence 191；verify 1345；仅 e2e |
| 259 | 10:19 | release READY 证据（REQ-234） | verify 1345；release-check READY exit 0；e2e 全 PASS |
| 260 | 10:19 | 窗口预检 DB 状态门禁（REQ-235） | window-report 5；verify 1345；release READY；DB 未配置 |
| 261 | 10:29 | 新增测试严格回归（REQ-236） | 17 PASS/0 FAIL；verify 1345；release READY |
| 262 | 10:39 | 服务/评分汇总提示（REQ-237） | matrix 106 / excellence 195；verify 1345；release READY |
| 263 | 10:49 | F3 状态只读报告（REQ-238） | f3-status 4；verify 1346；release READY |
| 264 | 10:59 | 财务导出用途表单（REQ-239） | rnd-finance 13 / excellence 197；verify 1346；release READY |
| 265 | 11:09 | R&D 程序 CSV 导出（REQ-240） | programs-export 5 / excellence 198；verify 1347；release READY |
| 266 | 10:38 | 程序导出用途 + 并发任务中心集成（REQ-241/242） | verify 1348；release READY（regression SKIP: 8091 未启动）；manifest 2430 |
| 267 | 10:48 | 第 215 轮发布证据/9 套 e2e（REQ-243） | 183 PASS/0 FAIL；verify 1348；release READY；regression SKIP |
| 268 | 10:58 | F3 签字记录状态（REQ-244） | f3-status 5；verify 1348；release READY（regression SKIP） |
| 269 | 11:08 | F3 签字记录/并发任务中心同步（REQ-244/245） | verify 1348；release READY（regression SKIP）；manifest 2432 |
| 270 | 11:15 | 发布证据自动化（REQ-246） | release-evidence 4；e2e 183 PASS；verify 1349；release READY |
| 271 | 11:27 | DB-backed 8091 live 证据（REQ-247） | e2e 17 PASS；regression 24 PASS/5 SKIP；verify 1349；release READY |
| 272 | 11:31 | R&D MySQL 迁移执行/链头初始化（REQ-248） | healthcheck 56 PASS/0 FAIL；preflight ok；e2e 17；release READY |
| 273 | 11:41 | 迁移后 live DB 冒烟（REQ-249） | 12 PASS 手动；verify 1350；e2e 17；release READY |
| 274 | 11:51 | F3 签字前成员门禁 + healthcheck 索引修复（REQ-251/252/253） | verify 1353；hc-mysql 3；e2e 17；release READY |
| 275 | 12:01 | 矩阵次级可见性/驾驶舱/金额单位（REQ-254/255） | matrix-authz 10；verify 1353；e2e 17；release READY |
| 276 | 12:11 | 127 R&D v1 迁移/live smoke 21（REQ-256） | R&D pending 0；全局 pending 6；verify 1353；release READY |
| 277 | 12:21 | 项目域财务掩码（REQ-257） | program-pages 66；verify 1353；e2e 17；release READY |
| 278 | 12:31 | DB auth rd/npi 映射（REQ-258） | auth-role 5；verify 1354；e2e 17；release READY |
| 279 | 12:41 | 矩阵次级泄漏回归夹具（REQ-259） | pagedata-db 34；verify 1354；e2e 17；release READY |
| 280 | 12:51 | 成员程序级授权/目标用户校验（REQ-260） | program-access 16；verify 1354；e2e 17；release READY |
| 281 | 13:01 | F3 own 逻辑集成（REQ-261） | f3-own 7；verify 1355；e2e 17；release READY |
| 282 | 13:11 | live gate SKIP=UNVERIFIED（REQ-262） | live-gate 4；DB 实测 health 62/strict/smoke 21/f3 PASS；verify 1356；release READY |
| 283 | 13:21 | 076/080 迁移收口（REQ-263） | pending=0；missing_table 40 另列；verify 1356；release READY |
| 284 | 13:31 | 扫描器停用词/窗口 ready（REQ-264） | missing 40→0；window ready=true；live-gate 五项 PASS；verify 1356；release READY |
| 285 | 13:41 | release-check 可选 live gate（REQ-265） | live-gate 5；verify 1356；e2e 17；release READY |
| 286 | 13:51 | 研究增量 v9（REQ-266） | 33 来源/22 原则；excellence 224；verify 1356；release READY |
| 287 | 14:01 | AI 设计证据字段（REQ-267） | hardware 49 / matrix 107；verify 1356；release READY |
| 288 | 14:11 | F3 own HTTP E2E（REQ-268） | f3-http 6 PASS；verify 1357；release READY |
| 289 | 14:21 | 周报 AI 证据（REQ-269） | weekly-report 29；verify 1357；release READY |
| 290 | 14:31 | 8091 R&D 页面 live smoke（REQ-270） | live-pages 8 PASS；verify 1358；release READY |
| 291 | 14:41 | 成员软撤销（REQ-271） | program-access 19；verify 1358；release READY |
| 292 | 14:51 | 财务 CSV purpose 服务端必填（REQ-272） | rnd-finance 15；verify 1358；release READY |
| 293 | 15:01 | MySQL F3 own HTTP（REQ-273） | mysql-f3 6 PASS；verify 1359；release READY |
| 294 | 15:11 | 导出 live smoke（REQ-274） | live-pages 13 PASS；verify 1359；release READY |
| 295 | 15:21 | 角色矩阵 live + 403 语义（REQ-275） | role-matrix 20 PASS；verify 1360；release READY |
| 296 | 15:31 | 新 live/F3 测试严格回归（REQ-276） | strict 7/7；verify 1360；release READY |
| 297 | 15:41 | 程序→矩阵跳转 + 245 轮滚动复盘（REQ-277/278） | program-pages 67 / excellence 235；verify 1360；release READY |
| 298 | 15:51 | live 页面扩展（REQ-279） | live-pages 18 PASS；verify 1360；release READY |
| 299 | 16:01 | 表格 caption + 发布环境/i18n 收口（REQ-280/281） | caption a11y；regression 25/4；i18n 0；verify 1360；release READY |
| 300 | 16:21 | F3 决策明细可读（REQ-282） | f3-status 6；regression 25/4；verify 1360；release READY |
| 301 | 16:41 | 249 轮 live 证据快照（REQ-283） | 页面18/角色20/live gate PASS；verify 1360；release READY |
| 302 | 17:01 | 250 轮里程碑/260 收尾计划（REQ-284） | verify 1360；e2e 17；regression 25/4；release READY |
| 303 | 17:31 | 交付物清单（REQ-285）/外部并发稳定 | verify 1360；e2e 17；regression 25/4；release READY；manifest 2466 |
| 304 | 17:51 | 260 收尾审计工具（REQ-286） | final-audit 4；verify 1361；e2e 17；release READY |
| 305 | 18:01 | 260 最终质量扫描（REQ-287） | 143 PASS；live gate PASS；verify 1361；release READY |
| 306 | 18:11 | 260 收尾前证据包（REQ-288） | e2e 183；live 18/20；final-audit 287；verify 1361；release READY |
| 307 | 18:21 | 256 冻结审计（REQ-289） | manifest 2472；req 289；verify 1361；e2e 17；release READY |
| 308 | 18:31 | 财务/程序表 caption a11y（REQ-290） | rnd-finance 16 / program-pages 69；verify 1361；release READY |