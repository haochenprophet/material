# 研发职能矩阵与协作规范（v2）

> 基线：platform v3.46.0 目标版本 · 契约：`docs/RND-ENTERPRISE-SYSTEM.md`（§1.3 职能、§3 引擎、§4 仓储）
> 唯一数据源：`app/Data/RndIndustryTemplates.php`（`DISCIPLINES`、`DISCIPLINE_LABELS`、`DISCIPLINE_ROLES`、`PHASE_DISCIPLINES`、`BASE_DELIVERABLES`、`INDUSTRY_DELIVERABLES`）
> 本文性质：研究 + 协作规范，供 16 职能负责人、PM、QA、DQA、CA 使用；只写文档，不改代码与共享文件，不执行数据库操作。
> 一致性：§3 的 16×9 矩阵与 `PHASE_DISCIPLINES` 逐格一致；参与强度由模板推导（`BASE_DELIVERABLES.required`），不是另行拍定。

## 1. 参与度口径

| 标记 | 定义 | RACI 近似对应 |
|---|---|---|
| 强 | 本阶段有 `required=true` 交付物，通常同时承担该阶段主责 | R/A（执行 + 负责） |
| 中 | 本阶段参与，交付物为非必，或承担关键支撑接口 | R/C（执行或咨询） |
| 弱 | 本阶段参与，但模板未列交付物，仅评审/知会 | C/I（咨询、知会） |
| — | `PHASE_DISCIPLINES[phase]` 不含该职能，引擎按 `na` 处理 | — |

- 推导规则：参与关系取 `PHASE_DISCIPLINES[phase]`；强度取该职能在该阶段 `BASE_DELIVERABLES` 中是否有 `required=true`。行业增量交付物只会把「中」升为「强」，不会新增参与关系（唯一例外见 §7）。
- 门禁硬约束：`gateReadiness` 要求本阶段每个参与职能状态为 `review`/`approved`（`na` 视为满足），所以「弱」格也必须显式处理并留评审证据，不能留空。
- 签核口径：见 §4；与契约 §3.2 门禁规则 4 一致。
- 两套口径分离：参与矩阵（交付物维度，§3）与门禁签核（§4）不是一回事；签核职能可以不出现在 `PHASE_DISCIPLINES`（如 MP、EOL 的 DQA 只有签核角色、无阶段交付物）。

## 2. 16 职能总览（职责 / 交付物 / 接口 / 失败模式）

| 职能 | 核心职责（模板口径） | 关键交付物（模板） | 上游 → 下游接口 | 常见失败模式 |
|---|---|---|---|---|
| ID 外观设计 | 产品形态、CMF、人机交互与外观签样 | 概念草图（RFI 非必）、设计计划（KO 非必）、EVT 外观模型与 CMF★、DVT 外观确认与 DFM★ | 市场/客户 + SA → ME/EE/Power 的形态与空间约束、供应链 CMF | 签样滞后拖累 DVT 冻结；CMF 与量产工艺不匹配；外观与人机/可维修性冲突 |
| ME 机构设计 | 结构设计、模具、装配与可靠性结构 | 结构方案报价（RFQ 非必）、EVT 结构图纸★、DVT 模具与结构验证★、PVT 结构工艺闭环★ | ID/EE/Power/SA → 模具厂、产线、QA | 模具 T1 超期；结构干涉；DFM 缺失导致量产装配不良 |
| Power 电源设计 | 电源架构、电池/充电、能效与安全 | 电源可行评估（RFI 非必）、电源报价（RFQ 非必）、EVT 电源方案与测试★、DVT 电源验证★ | EE/系统架构 + CA 安规 → Layout/ME/QA | 功耗/温升超预算；安规或电池认证返工；充电兼容性差 |
| EE 原理图设计 | 电子原理图、器件选型、信号完整性与平台适配 | 平台可行评估（RFI 非必）、电子方案报价★、EVT 原理图与 PCB 初版★、DVT 设计冻结★；笔记本 DVT 平台兼容★ | SA/平台厂商 → Layout/EC/BIOS/Driver/OS/FT | 平台 bring-up 失败；关键器件缺货/EOL；SI/PI 问题导致改板 |
| Layout PCB 设计 | PCB 布局布线、EMC、电源完整性与 DFM | RFQ 层数与叠层报价（非必）；EVT/DVT 无独立命名交付物，布局文件随 EE 冻结件交付（建议后续补独立交付物） | EE/ME → PCB 厂、EE 认证整改 | EMC 超标；层数/叠层成本失控；DFM/装配冲突；改板轮次多 |
| EC 嵌入式开发 | 嵌入式固件、EC 控制器、传感器与接口 | EVT 固件★、DVT 固件冻结★、PVT 量产固件★ | EE/SA → BIOS/OS/FT/Driver | 固件版本污染；接口变更未同步；量产固件与测试版本不一致 |
| BIOS 开发 | BIOS/UEFI、启动链、平台初始化与安全启动 | EVT BIOS★、DVT 冻结版本★、PVT 量产版本★ | EE/EC/平台 → OS/Driver/FT/QA | 启动链失败；安全启动/签核问题；平台微码不匹配 |
| Driver 驱动开发 | 外设驱动、OS 适配、兼容性矩阵 | EVT 驱动（非必）、DVT 兼容矩阵（非必）、PVT 量产驱动★ | EC/OS/外设厂商 → OS/QA/FT | 兼容矩阵不全；认证失败；驱动回归未闭环 |
| SA 系统分析 | 系统架构、需求分析、接口与功能安全 | 需求规格初稿★、BOM 框架★、架构与接口★、DVT 验收标准（非必）、汽车 KO 功能安全概念★ | 客户/PM → 全部工程职能 + QA | 需求不可追溯；接口定义歧义；功能安全/网络安全活动后补 |
| OS 系统镜像 | 系统镜像、preload、恢复分区与工厂烧录 | EVT 镜像（非必）、DVT 镜像与恢复方案★、PVT 量产镜像与烧录方案★ | Driver/BIOS/平台 → FT/QA/SRD | 烧录失败；preload/激活问题；恢复/OTA 不可用 |
| FT 产线测试工具 | 工厂产线测试工具、测试流程与自动化 | EVT 工具原型（非必）、DVT 工具★、PVT 正式版★、MVT 验收（非必） | EE/ME/OS/QA → 产线、QA、客服 | 测试覆盖率不足；误测/漏测；节拍不达标；治具未验收 |
| PM 项目管理 | 计划、风险、资源、跨职能协同与交付 | 意向书★、报价包★、立项与 RACI★、试产计划★、MVT 总结★、发布决议★、EOL 与 LTB★ | 客户/管理层 → 全职能 + 门禁 | 门禁造假（waiver 泛滥）；基线频繁变更；风险不闭环 |
| QA 品质测试 | 测试策略、可靠性、量产质量与质量报告 | 测试认证需求（RFI 非必）、品质目标与测试策略★、EVT/DVT/PVT 测试报告★、MVT 质量报告★、首批量产报告★ | 全部交付物/需求 → 门禁签核、DQA、产线 | 测试计划漏项；缺陷逃逸；可靠性不达标；量产良率失控 |
| DQA 设计品质 | 设计品质评审、品质门禁与签核 | KO 品质计划★、EVT 评审纪要★、DVT/PVT/MVT 评审与签核★ | 设计与 QA 数据 → 门禁签核、PM | 评审走过场；签核无证据；问题重复发生 |
| CA 认证 | 法规/安规/EMC/行业认证与证书归档 | RFI 初筛★、RFQ 认证路径★、DVT 预测试★、PVT 认证报告★、MVT 证书归档★、MP 清单与年审★ | EE/Power/ME/QA → 门禁、客服、市场 | 认证路径漏项；证书延误/过期；标准版本误用 |
| SRD 服务研发 | 可维修性、服务工具、备件与服务就绪 | RFI 服务需求（非必）、RFQ 服务成本（非必）、KO 服务策略★、PVT 培训与备件★、MVT 服务就绪★、EOL 服务终止★ | ME/EE/QA/PM → 服务、备件、渠道、QA 收尾 | 可维修性差；服务文档/备件未就绪；EOL 服务断档 |

## 3. 16×9 职能 × 阶段参与矩阵（与 `PHASE_DISCIPLINES` 一致）

| 职能 | RFI | RFQ | KO | EVT | DVT | PVT | MVT | MP | EOL |
|---|---|---|---|---|---|---|---|---|---|
| ID 外观设计 | 中 | — | 中 | 强 | 强 | — | — | — | — |
| ME 机构设计 | 弱 | 中 | 弱 | 强 | 强 | 强 | — | — | — |
| Power 电源设计 | 中 | 中 | 弱 | 强 | 强 | 弱 | — | — | — |
| EE 原理图设计 | 中 | 强 | 弱 | 强 | 强 | 中 | — | — | — |
| Layout PCB 设计 | — | 中 | 弱 | 弱 | 弱 | — | — | — | — |
| EC 嵌入式开发 | — | — | 弱 | 强 | 强 | 强 | — | — | — |
| BIOS 开发 | — | — | 弱 | 强 | 强 | 强 | — | — | — |
| Driver 驱动开发 | — | — | 弱 | 中 | 中 | 强 | — | — | — |
| SA 系统分析 | 强 | 强 | 强 | — | 中 | — | — | — | — |
| OS 系统镜像 | — | — | 弱 | 中 | 强 | 强 | — | — | — |
| FT 产线测试工具 | — | — | 弱 | 中 | 强 | 强 | 中 | — | — |
| PM 项目管理 | 强 | 强 | 强 | 弱 | 弱 | 强 | 强 | 强 | 强 |
| QA 品质测试 | 中 | — | 强 | 强 | 强 | 强 | 强 | 强 | 中 |
| DQA 设计品质 | — | — | 强 | 强 | 强 | 强 | 强 | — | — |
| CA 认证 | 强 | 强 | 弱 | — | 强 | 强 | 强 | 强 | — |
| SRD 服务研发 | 中 | 中 | 强 | — | — | 强 | 强 | 中 | 强 |

说明：参与但本阶段无模板交付物的职能（Layout 在 KO/EVT/DVT、PM 在 EVT/DVT、CA 在 KO、Power 在 PVT）仍须置为 `review`/`approved` 才能过门，建议以评审纪要、接口确认单或问题闭环作为证据。RFQ 阶段不含 QA，笔记本的测试与认证需求清单因此挂在 RFI（QA 非必，CA 初筛必过）。

## 4. 门禁签核 RACI（与引擎签核规则一致）

| 阶段 | R 交付责任 | A 门禁签核 | C 会签/咨询 | I 知会 |
|---|---|---|---|---|
| RFI | PM、SA | PM 评审（代替 DQA） | QA、CA、EE、Power | ID、SRD |
| RFQ | PM、SA、EE、CA | PM 评审（代替 DQA） | Power、ME、Layout、SRD | QA |
| KO | PM | DQA（PM 主持） | SA、QA、CA、SRD | 全部职能 |
| EVT | 各交付物 owner（ID/ME/EE/Power/EC/BIOS/QA/DQA） | QA + DQA | PM、Layout、FT、Driver、OS | CA、SRD |
| DVT | 各交付物 owner（含 CA 预测试） | QA + DQA | PM、CA、Layout | SA、SRD |
| PVT | PM、ME、EC、BIOS、Driver、OS、FT、QA、CA、SRD | QA + DQA | PM、CA、SRD | ID、SA |
| MVT | PM、QA、DQA、CA、SRD | QA + DQA | CA、SRD | FT |
| MP | PM、QA、CA | QA + DQA + CA | SRD | 全部职能 |
| EOL | PM、SRD | DQA | QA | 采购/服务/供应链 |

签核结果落在 `sc_rnd_program_review.qa_signoff/dqa_signoff/ca_signoff`；任一必需签核缺失，`gateReadiness` 不返回 ready。RFI/RFQ 不要求 DQA 签核，但 PM 评审也必须写入 review 记录。注意签核职能与参与矩阵分离：MP 要求 DQA 签核、EOL 要求 DQA 签核，但 DQA 不在 `PHASE_DISCIPLINES['mp']`/`['eol']` 中——门禁按签核规则判定，不按矩阵判定。

## 5. 职能 KPI 建议（可度量）

| 职能 | 建议 KPI | 度量口径 | 参考目标 | 数据来源 |
|---|---|---|---|---|
| ID | 外观签样一次通过率 | 一次通过签样的外观/CMF 版本 ÷ 提交总数 | ≥90% | `sc_rnd_deliverable`、`sc_issue` |
| ME | 模具 T1 一次通过率；结构问题平均闭环天数 | 一次通过 T1 的模具数 ÷ 开模数；问题关闭耗时均值 | ≥85%；≤10 天 | `sc_rnd_deliverable`、`sc_issue` |
| Power | 电源/能效测试一次通过率；功耗预算偏差 | 一次通过项 ÷ 送测项；实际功耗与预算偏差比例 | ≥90%；≤5% | `sc_rnd_deliverable`、CA/QA 报告 |
| EE | 首板点亮率；EVT→DVT 改板轮次 | 一次 bring-up 成功板数 ÷ 首版板数；改板次数 | ≥90%；≤1 次 | `sc_rnd_program_event`、QA 报告 |
| Layout | DRC 违规数；EMC 预测试一次通过率 | 冻结版 DRC 违规计数；一次通过项 ÷ 送测项 | 0 违规；≥85% | CA/QA 报告、`sc_issue`（模板无独立交付物，建议补） |
| EC | 固件缺陷密度；固件回滚率 | 每版本缺陷数；回滚版本 ÷ 发布版本 | ≤2 个/版本；≤5% | `sc_issue`、`sc_rnd_deliverable` |
| BIOS | 启动成功率；BIOS 缺陷平均关闭周期 | 启动成功样机 ÷ 测试样机；缺陷关闭耗时均值 | ≥99%；≤7 天 | QA 报告、`sc_issue` |
| Driver | 兼容矩阵覆盖率；驱动认证通过率 | 已测外设 ÷ 兼容清单；通过数 ÷ 送测数 | ≥95%；≥90% | `sc_rnd_deliverable`、`sc_issue` |
| SA | 需求追溯覆盖率；接口变更影响评估及时率 | 已关联需求 ÷ 总需求；按期评估数 ÷ 变更数 | 100%；100% | 模板交付物 + v1 需求/缺陷数据 |
| OS | 镜像一次烧录成功率；恢复/OTA 成功率 | 一次烧录成功台数 ÷ 试产台数；恢复成功次数 ÷ 尝试次数 | ≥99%；≥99% | FT 工具报告、QA 报告 |
| FT | 产线测试覆盖率；误测率；节拍达标率 | 覆盖工位 ÷ 要求工位；误判批次 ÷ 总批次；达标批次占比 | ≥98%；≤1%；≥95% | FT 工具报告、PVT 报告 |
| PM | 门禁准时率；里程碑偏差；风险闭环率；预算偏差 | 按期 approved 阶段 ÷ 计划阶段；实际与计划天差；闭环风险 ÷ 总数；预算偏差比例 | ≥90%；≤5 天；≥90%；≤10% | `sc_rnd_program`、`sc_rnd_program_phase/review` |
| QA | 缺陷逃逸率；可靠性一次通过率；量产 FPY | 客诉/量产发现缺陷 ÷ 总缺陷；一次通过项 ÷ 总项；首次通过良率 | ≤3%；≥90%；≥95% | `sc_issue`、QA 报告 |
| DQA | 评审问题发现率；签核及时率；问题重复率 | 评审发现问题数 ÷ 评审次数；按期签核 ÷ 应签核；重复问题 ÷ 总问题 | ≥3 项/次；≥95%；≤5% | `sc_rnd_program_review`、`sc_issue` |
| CA | 认证一次通过率；证书按期归档率；认证预算偏差 | 一次通过项目 ÷ 送测项目；按期归档证书 ÷ 应归档；预算偏差比例 | ≥85%；100%；≤10% | `sc_rnd_deliverable`（cert）、外部认证机构 |
| SRD | 可维修性；服务文档齐套率；备件就绪率 | 平均修复时间或拆机步骤；齐套文档 ÷ 要求；就绪备件 ÷ 清单 | ≤30 分钟或 ≤10 步；100%；≥95% | `sc_rnd_deliverable`、服务系统（平台外） |

参考目标可按行业、客户与项目类型调整，属建议值，不构成契约硬指标；行业增量可替换为更严格的客户指标（如汽车客户对 PPAP 一次通过、手机客户对入网周期）。

## 6. 跨职能交接约定

- 交付物是唯一交接凭证：`sc_rnd_deliverable` 状态到 `approved`/`released` 才算交接完成，口头/邮件确认不计入门禁。
- 版本可追溯：`version` + `file_ref` 记录来源文件；DVT 起冻结版本必须可回溯，变更走版本递增并写入 `sc_rnd_program_event`。
- 上游未 approved，下游不得声明完成：ID/SA/EE/Power 的输出是 ME/Layout/EC/BIOS/Driver/OS 的输入；跨职能返工要在问题单留痕。
- 跨职能问题一律开 `sc_issue` 并汇总进 `signals`；`open_blockers>0` 直接阻断门禁，问题闭环同时作为 DVT/PVT 的门禁证据。
- 行业增量交付物按模板指定职能承接（如手机 DVT 射频归 EE、汽车 DVT DFMEA 归 DQA），不得改挂其他职能规避门禁。

## 7. 模板一致性核验（本轮发现 1 项）

- 手机 PVT 的 SA 交付物「影像/显示效果评估报告」（`RndIndustryTemplates.php:261`，非必）与 `PHASE_DISCIPLINES['pvt']`（同文件 `:126`，不含 SA）不一致：该交付物可单独推进，但不会生成 `sc_rnd_program_discipline` 行，也不参与该阶段职能门禁；种入与门禁不会报错。
- 建议（文档层面，本轮不改代码）：二选一——把 SA 纳入 PVT 参与职能，或把该评估移到 DVT 由 SA 承接。
- 基础模板 9 阶段 0 不一致；26 项行业增量交付物中仅上述 1 项不一致，其余 25 项均落在对应阶段 `PHASE_DISCIPLINES` 内。

## 8. 维护约束

- 本文件与 `app/Data/RndIndustryTemplates.php` 强绑定：改 `DISCIPLINES`、`DISCIPLINE_ROLES`、`PHASE_DISCIPLINES`、交付物模板必须同步更新 §2、§3、§4 与 `docs/RND-INDUSTRY-LIFECYCLE.md`。
- 新增职能或调整参与关系时，先改模板，再改本文；页面与引擎不得另写职能映射。
- KPI 为管理建议，不写入契约，也不作为门禁判定条件；门禁只看交付物状态、职能状态、签核与 blocker。
- 本文不引用具体标准条款号；标准与法规来源见 `docs/RND-INDUSTRY-LIFECYCLE.md` §8。