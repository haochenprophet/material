# 笔记本电脑 ODM 研发过程与 Final Design Item 强化学习

> 来源：`material/docs/notebook/DVT-PVT-MP-Final-Design-Item.xlsx`（1 个工作表 Final-Item，18 条）
> 目的：把 ODM 阶段退出清单从「线下 Excel」变成研发管理系统的一等数据模型，并与 16 职能、BOM/物料、文件、认证、厂测融合。
> 基线：platform v3.47.0 · 研发管理 v2（4 行业 × 9 阶段 × 16 职能）

## 1. 源表解析

表头：`NO. / stage / final-item / type / owner / information（图档/文件/版本/BOM） / Remark`

| 阶段 | 条目数 | 内容 | 退出含义 |
|---|---:|---|---|
| DVT | 4 | ME design、Power design、EE design、Layout design | 设计冻结：机构/电源/硬件/PCB 设计完整正确，硬件 BOM 与 PCBA 定版 |
| PVT | 8 | Power policy、Thermal policy、Part firmware、EC firmware、BIOS firmware、Driver list、OS image、APP list & version | 量产前软件/策略收口：策略、固件、驱动、系统镜像、APP 全部 final，无 end user 可感知问题 |
| MP | 6 | ME BOM、Hardware BOM、Software BOM、Package BOM、Factory Test、Certification | 量产放行：四类 BOM final、厂测测项/流程 final、上市认证 PASS |

关键特征：

1. **阶段退出证据清单**，不是任务列表：每条有 owner（职能）、information（图档/文件/版本/BOM）、Remark（验收目标）。
2. **owner 是职能不是人**：ME/POWER/EE/Layout/Thermal/PART/EC/BIOS/Driver/OS/software/Package/FT/Cert。
3. **清单即门禁**：DVT/PVT/MP 阶段的 final item 未全部 verified，阶段门不应通过。
4. **跨系统证据**：BOM 类条目对应供应链 BOM，FT 对应产线工具，Cert 对应认证，固件/驱动/OS 对应文件/版本。

## 2. 映射到研发管理系统

### 2.1 条目 → 16 研发职能

| Final Item | 归口职能 | 说明 |
|---|---|---|
| ME design / ME BOM / Package BOM / Thermal policy | ME | Thermal 归口 ME |
| Power design / Power policy | Power | |
| EE design / Hardware BOM / Part firmware | EE | key-part firmware 由 EE 牵头 |
| Layout design | Layout | |
| EC firmware | EC | |
| BIOS firmware | BIOS | |
| Driver list | Driver | |
| OS image / APP list / Software BOM | OS | software/APP 归口 OS |
| Factory Test | FT | 产线测试工具 |
| Certification | CA | 认证 |

### 2.2 条目 → 阶段门

- DVT 门：4 条 DVT final item 必须 `verified`；
- PVT 门：8 条 PVT final item 必须 `verified`；
- MP 门：6 条 MP final item 必须 `verified`（认证/ BOM/厂测全部闭环）。
- 条目 `verified` 必须填写 evidence（文件/版本/BOM 编号）；`waived` 必须有豁免说明并计入 warning。
- 门禁就绪度在原有「交付物 + 职能状态 + 签核 + 外部阻断」基础上追加 Final Item 阻断项。

### 2.3 条目 → 平台既有系统

| 条目类型 | 平台对应 | 融合方式 |
|---|---|---|
| BOM（ME/Hardware/Software/Package） | `sc_bom` / `sc_bom_line`（程序关联 `sc_project`） | 详情页展示 BOM 份数/行数深链；evidence 记录 BOM 版本号 |
| Factory Test | FT 职能交付物 / 产线工具 | 关联程序 FT 交付物与问题单 |
| Certification | CA 认证交付物 | 关联认证证书/报告证据 |
| Firmware/Driver/OS/APP | `sc_file` 文件与版本、发布域 | evidence_ref 记录版本号/文件 key |
| 问题闭环 | `sc_issue`（项目来源） | 未关闭 blocker issue 仍通过 signals 阻断门禁 |

## 3. 数据模型（migration `129_rnd_final_item.sql`）

`sc_rnd_final_item`：

| 字段 | 类型 | 说明 |
|---|---|---|
| id | BIGINT UNSIGNED PK AI | |
| program_id | BIGINT UNSIGNED | 程序 |
| stage | VARCHAR(16) | dvt / pvt / mp |
| item_no | INT | 源表 NO. |
| name | VARCHAR(160) | ME design 等 |
| item_type | VARCHAR(16) | design/policy/firmware/driver/os/app/bom/ft/cert |
| owner_discipline | VARCHAR(16) | 16 职能代码 |
| artifact | VARCHAR(300) | information 列（图档/文件/版本/BOM） |
| goal | VARCHAR(500) | Remark 验收目标 |
| is_block_gate | TINYINT | 是否门禁阻断项（默认 1） |
| status | VARCHAR(16) | not_started / in_progress / ready / verified / waived |
| owner | VARCHAR(80) | 具体负责人 |
| evidence_ref | VARCHAR(300) | 证据：文件 key/版本/BOM 号/测试报告 |
| evidence_type | VARCHAR(32) | file/version/bom/report/cert |
| due_date | DATE NULL | |
| verified_at | DATETIME(3) NULL | |
| note | VARCHAR(500) | 备注/豁免说明 |
| created_at / updated_at | DATETIME(3) | |

索引：UNIQUE(program_id,stage,item_no)、KEY(stage,status)、KEY(owner_discipline,status)。

创建程序（laptop/phone/automotive/appliance）时按 `RndIndustryTemplates::finalItemsFor($industry)` 种入对应阶段条目；laptop 精确 18 条。

## 4. 引擎扩展 `RndProgramEngine`

输入新增 `final_items`。新增方法：

- `finalItems(string $programId, ?string $stage = null): array`
- `finalItem(string $programId, string $itemId): array`
- `finalItemSummary(string $programId, ?string $stage = null): array` → total/verified/open/waived/by_stage/by_discipline/completion
- `finalItemReadiness(string $programId, string $stage): array` → ready/required/verified/open/blockers/warnings/score
- `withFinalItemStatus(string $programId, string $itemId, string $status, ?string $owner = null, string $evidence = '', string $note = ''): self`

状态机：`not_started → in_progress → ready → verified`；任意未终态可 `waived`；`verified` 必须 evidence 非空；`waived` 必须 note 非空。

门禁：dvt/pvt/mp 的 `gateReadiness` 追加 final item 阻断项（`is_block_gate=1` 且非 verified/waived）；waived 计 warning；每项阻断 -10 分。

度量：metrics/dashboard 增加 final_items_total/verified/open、overdue、blocking；当前阶段未闭环 final item 进入风险清单；健康度对逾期/阻断项扣分。

## 5. 页面与路由

- `/rnd/final-items`：全局 Final Design Item 看板（按程序/阶段/状态/职能筛选，KPI，阶段门风险）。
- `/rnd/programs/{id}`：新增「ODM Final Design Item」区，DVT/PVT/MP 分组表 + 状态/证据更新表单。
- `/rnd/programs/{id}` 门禁面板：展示 final item 阻断项。
- `/rnd` 驾驶舱：新增 Final Item 完成率/阻断 KPI；`/rnd/integration` 增加 ODM 清单与 BOM/FT/CA 映射说明。
- POST `/rnd/programs/final-item`：program_id/item_id/status/owner/evidence/note（登录+CSRF+rnd.manage）。
- 子导航新增「Final Items」入口；侧栏新增「设计清单」。

## 6. 验收

| 项 | 标准 |
|---|---|
| 模板 | laptop Final Item 恰 18 条，stage 4/8/6，类型/owner 映射正确；其他行业 ≥15 条 |
| 领域 | final item 状态机/evidence 校验/门禁阻断/摘要/度量；既有 144 用例不回归 |
| 仓储 | 129 迁移 6 类校验；createProgram 按行业种入；更新/摘要 SQLite 测试 |
| 页面 | `/rnd/final-items`、程序详情清单区、更新表单 CSRF、空态、权限 |
| 集成 | BOM/FT/CA 映射说明与深链；既有页面回归 |
| 总门禁 | verify 0 FAIL；全部 R&D 测试 PASS；release-check 无新增失败 |

## 7. 实测结果（2026-12-07 15:20 收口）

| 测试 | 实测 |
|---|---:|
| `rnd-program-domain` | **208 PASS / 0 FAIL**（含 Final Item 状态机/证据/门禁/度量/健康度当前阶段口径） |
| `rnd-program-repository` | **112 PASS / 0 FAIL**（含种入/更新/证据/摘要/事务/回填幂等） |
| `rnd-program-pages` | **49 PASS / 0 FAIL**（程序详情 5 个写表单） |
| `rnd-v2-integration` | **22 PASS / 0 FAIL** |
| `rnd-final-items-pages`（v2.1 QA） | **49 PASS / 0 FAIL** |
| `rnd-final-items-integration`（v2.1 QA） | **40 PASS / 0 FAIL** |
| v1 R&D（domain/repo/pages） | **113 / 60 / 36 PASS** |
| SQLite DB 模式 E2E（`tests/rnd-final-items-db-e2e.php`） | **14 PASS / 0 FAIL**（种入 4/8/6、看板/详情、非法跃迁/缺证据/终态回退被拒、深链、回填幂等） |
| i18n | UI 残留 **0**（122 路由） |

**收口修复（审计 P1）**：HTTP 写路径经引擎 `withFinalItemStatus` 校验状态机/证据/豁免；健康度只对当前阶段阻断 + 全阶段逾期扣分；新增 `final_items_blocking_current` 并统一 KPI 口径；新增 `bin/backfill-rnd-final-items.php` 存量回填；129 缺表时 PageData 降级不 500；`?program=` 深链兼容。
