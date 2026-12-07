# 研发行业生命周期与门禁规范（v2）

> 基线：platform v3.46.0 目标版本 · 契约：`docs/RND-ENTERPRISE-SYSTEM.md`（§1 范围、§3 领域引擎）
> 模板实现（唯一口径）：`app/Data/RndIndustryTemplates.php`（`PHASES`、`PHASE_OBJECTIVES`、`PHASE_DISCIPLINES`、`BASE_DELIVERABLES`、`INDUSTRY_DELIVERABLES`、`INDUSTRY_PHASE_LABELS`）
> 本文性质：研究 + 实施规范，供产品、研发、QA、实施、售前使用；只写文档，不改代码与共享文件，不执行数据库操作。
> 标注约定：★ = 模板中 `required=true` 的交付物；未标 ★ 为非必须项。行业别名是管理约定（仅汽车 A/B/C 样为代码内置），不改变九阶段门禁顺序。方法论与法规来源统一列于 §8。

## 1. 统一门禁骨架（所有行业共用）

九阶段顺序即门禁顺序：`RFI → RFQ → KO → EVT → DVT → PVT → MVT → MP → EOL`。骨架参考 Stage-Gate 的「阶段—门禁—交付物」结构，并用 IPD 的跨职能并行原则组织协作（来源见 §8）。任何行业不得跳阶段推进；例外只能以交付物 `waived` 显式留痕并计入 warning。

| 判定项 | 规则（`RndProgramEngine::gateReadiness`） | 不满足后果 |
|---|---|---|
| 前序阶段 | 上一阶段必须 `approved`（RFI 除外） | blocker，无法提交/通过 |
| 必需交付物 | 本阶段 `is_required=1` 的交付物须为 `approved`/`released`；`waived` 计 warning | blocker / warning |
| 参与职能 | `PHASE_DISCIPLINES` 中本阶段每个职能须为 `review`/`approved`，`na` 视为满足 | blocker |
| 签核 | EVT/DVT：QA+DQA；PVT/MVT：QA+DQA；MP：QA+DQA+CA；KO/EOL：至少 DQA；RFI/RFQ：PM 评审代替 DQA | 无法 approved |
| 系统信号 | `signals[program_id].open_blockers > 0` | blocker |

评分与推进：`score = max(0, 100 − 10 × blocker 数 − 5 × warning 数)`，`ready = blockers === []`；签核写入 `sc_rnd_program_review` 的 `qa_signoff/dqa_signoff/ca_signoff`，决定后同步 `sc_rnd_program_phase` 与 `sc_rnd_program_event`。`rejected` 可重新提交，但不移动 `current_phase`。

## 2. 笔记本电脑：九阶段门禁表

| 阶段 | 目标与基线 | 关键输入 | 关键输出（模板交付物） | 跨职能协作 | 门禁 | 常见风险 |
|---|---|---|---|---|---|---|
| RFI 需求意向 | 识别机会并形成可报价的产品定义 | 客户 RFI/招标书、市场与竞品情报、平台路线图、目标成本 | PM 项目意向书与商业机会评估★；SA 产品需求规格初稿★；CA 法规与认证初筛★；ID 概念草图、EE 平台可行、Power 电源可行、QA 测试认证需求、SRD 服务需求（非必） | PM/SA 主责；ID 出概念；EE/Power 评估平台与电源；CA 扫出口认证；QA 定可测性；SRD 提可维修性 | PM 评审 | 需求含糊导致后期改定义；平台选型失误；出口认证（FCC/CE/ErP）漏项；缺目标成本 |
| RFQ 询价报价 | 形成可承诺的报价包、成本模型与认证路径 | RFI 门禁结论、关键器件与模具初询、认证周期与费用 | PM RFQ 报价包与成本模型★；SA BOM 框架与关键器件★；EE 电子方案报价★；CA 认证路径/周期/预算★；Power 能效评估、ME 模具周期、Layout 叠层、SRD 服务成本（非必） | PM 牵头组价；SA/EE/CA 联合成本；ME/Layout 报周期；SRD 报服务成本；QA 不在本阶段参与职能内 | PM 评审 | 报价漏认证/模具/测试费；成本无 buffer；交期承诺不可达；BOM 框架不可扩展 |
| KO 立项 | 立项决策、资源承诺、RACI 与里程碑基线 | RFQ 报价结论、资源与产能、认证预算、目标成本 | PM 立项报告与项目计划★、RACI 与里程碑基线★；SA 系统架构与接口★；QA 品质目标与测试策略★；DQA 设计品质计划★；SRD 服务策略与可维修目标★；ID 设计计划与 CMF 方向（非必） | 16 职能全部参与；PM 主持，DQA 设品质门，CA 锁定认证预算；工程职能做资源承诺 | DQA 签核 | 资源未锁定；成本/进度基线乐观；认证型号未定；RACI 职责重叠 |
| EVT 工程验证 | 工程原型开发与跨职能工程验证，尽早暴露设计问题 | KO 基线、系统架构与接口、平台样品、测试样机要求 | ID 外观模型与 CMF★；ME 结构件图纸与装配★；EE 原理图与 PCB 初版★；Power 电源方案与测试★；EC 固件★；BIOS★；QA EVT 测试报告★；DQA 设计评审纪要★；Driver/OS 镜像/FT 工具原型（非必） | EE/Layout 联调；EC/BIOS/Driver/OS 做平台 bring-up；ME 结构试装；FT 工具原型；QA 测试；DQA 组织评审；PM 协调改板 | QA+DQA 签核 | 平台 bring-up 失败；散热/功耗超预算；结构干涉；首版改板；测试计划漏项 |
| DVT 设计验证 | 设计冻结、设计验证与认证预测试 | EVT 问题闭环、认证预测试样机、冻结候选版本 | EE/EC/BIOS 设计冻结★；ME 模具与结构验证★；Power DVT 验证★；OS 镜像与恢复★；FT 工具 DVT★；QA DVT 报告★；DQA 设计品质评审★；CA 认证预测试★；ID 外观确认与 DFM★；Driver 兼容矩阵/SA 验收标准（非必）；笔记本增量：CPU/芯片组兼容★、电池与充电安全★、键盘/触控板寿命（非必）、能源之星/EPEAT 计划★ | CA 主导预测试与整改；EE/Power/Layout 解 EMC 与能效；ME 解模具 T1；DQA 组织设计评审；SRD 不参与本阶段 | QA+DQA 签核 | 认证预测试不通过（EMC/能效）；模具 T1 超期；设计冻结拖延；关键器件 EOL/缺货；DVT 遗留问题带入 PVT |
| PVT 生产验证 | 试产与产线工艺/治具验证，收敛良率 | DVT 冻结版本、产线/治具、物料齐套、认证测试进展 | PM 试产与产能爬坡计划★；ME 结构工艺问题闭环★；EC/BIOS/Driver/OS 量产版本★；FT 产线测试工具正式版★；QA PVT 报告与良率★；DQA PVT 品质签核★；CA 认证测试报告★；SRD 服务培训与备件★；EE 电子工艺闭环（非必）；笔记本增量：产线自动化测试脚本与治具验收★、整机跌落/振动/散热★ | ME/EE/FT 联合解工艺；OS 烧录与密钥；QA 良率；CA 跑认证；PM 物料齐套 | QA+DQA 签核 | 良率不达标；治具节拍/误测；烧录与密钥问题；认证失败；物料不齐；变更未冻结 |
| MVT 量产验证 | 小批量市场验证，认证与服务收口 | PVT 良率与认证进展、备件与服务准备 | PM MVT 总结与量产评审★；QA 质量报告与现场问题闭环★；DQA MVT 品质签核★；CA 认证证书与合规归档★；SRD 服务就绪★；FT 工具验收（非必） | PM/QA 主导；CA 收口证书；SRD 服务；渠道与客户反馈回灌（平台外） | QA+DQA 签核 | 早发质量问题；证书未齐；备件/服务未就绪；反馈触发改设计 |
| MP 量产 | 量产爬坡、发布与首批质量确认 | MVT 结论、量产基线、认证证书 | PM MP 发布决议与量产基线★；QA 首批量产质量报告★；CA 认证清单归档与年审计划★；能效标签与合规归档★（行业增量）；SRD 服务发布（非必） | PM 主持发布；QA 首批质量；CA 合规；SRD 服务上线；供应链（平台外） | QA+DQA+CA 签核 | 爬坡良率；认证年审/标签错版；缺料；成本超目标 |
| EOL 生命周期终止 | 停产、最后采购（LTB）与服务收尾 | 销售与库存、器件 EOL 通知、服务承诺 | PM EOL 计划与 LTB 决策★；SRD 服务终止与备件保障★；QA 库存与质量收尾（非必） | PM/SRD 主导；QA 盘点库存；采购/供应链（平台外） | 至少 DQA 签核 | 备件断供违约；服务期限；证书/资料归档缺失；库存报废 |

笔记本的行业增量交付物集中在 DVT/PVT/MP（见 `INDUSTRY_DELIVERABLES.laptop`）：平台兼容、电池充电安全、能效/环保标签、产线与散热验证；其余阶段复用通用模板。笔记本需重点关注的验证项：CPU/芯片组平台兼容、电池与充电安全、键盘/触控板寿命、整机跌落/振动/散热、Wi-Fi/蓝牙/USB 接口认证、出货地能效与环保要求（Energy Star/EPEAT 或当地等效要求）。

## 3. 手机：同骨架差异

**阶段别名（管理约定，非代码内置）**：RFI=产品概念/机会评估；RFQ=ODM 报价与资源评估；KO=项目启动（Kick-off）；EVT=工程验证样机（EVT1/EVT2）；DVT=设计验证样机；PVT=试产（PVT1/PVT2）；MVT=上市前小批量与运营商准入验证；MP=量产（SOP）；EOL=退市。

**法规与认证**：3C（CCC，目录内产品）、电信设备进网许可（CTA）、无线电发射设备型号核准（SRRC，含蜂窝/Wi-Fi/蓝牙）；电池与充电安全（GB 31241 等）、RoHS/REACH；出口叠加 CE（含 RED/EMC）、FCC、BIS 等。蜂窝一致性常用 GCF/PTCRB，无线与接口生态看 Wi-Fi Alliance、Bluetooth SIG、USB-IF、WPC（来源见 §8）。

**关键验证项**：天线与射频 OTA（TRP/TIS）、SAR/HAC、跌落/防水（IP 等级）/盐雾、影像与显示效果、电池循环与快充温升、热管理与功耗、通话与音频、老化与兼容性、MMI 产测与校准。

**行业特殊门禁（模板增量，DVT/PVT/MP）**：
- DVT 必过：天线与射频测试★、跌落/防水/盐雾★、3C/SRRC 认证预测试★；未通过不得冻结。
- PVT 必过：MMI 产测工具与校准方案★；影像/显示效果评估为非必项。
- MP 必过：入网许可与 3C 证书★；证书未取得不得转 MP。
- 运营商入库/入网测试可作为 MVT 的外部增补门禁；射频器件、天线或软件变更须重新评估认证影响。

## 4. 汽车电子：同骨架差异

**阶段别名（代码内置 `INDUSTRY_PHASE_LABELS`）**：EVT=EVT/A 样；DVT=DVT/B 样；PVT=PVT/C 样；MVT=MVT 小批量；MP=SOP 量产。管理约定补充：KO=定点后项目启动（Nomination→Kick-off）；EOL=停产/LTB。

**法规与认证**：IATF 16949 质量体系、APQP/PPAP 客户开发与批准流程、ISO 26262 功能安全、ISO/SAE 21434 网络安全、UN R155/R156（出口整车）、AEC-Q100（IC）/AEC-Q200（被动件）、EMC（CISPR 25 等）、环境可靠性（ISO 16750 等）、Automotive SPICE 软件过程，另加主机厂 CSR（客户特殊要求）。

**关键验证项**：DV/PV 台架与整车验证、EMC、环境可靠性（温/湿/振动/盐雾）、功能安全（安全目标与 ASIL、安全分析）、TARA 与网络安全、软件过程评估、下线（EOL）测试。

**行业特殊门禁（模板增量，KO/DVT/PVT/MP）**：
- KO 增补：功能安全概念（ISO 26262）★、APQP 项目计划★——功能安全与网络安全活动不得留到后期补。
- DVT 增补：EMC/环境可靠性测试★、DFMEA/PFMEA 评审★、IATF16949/PPAP 计划★；B 样应完成 DV。
- PVT 增补：PPAP/PSW 提交包★、EOL 下线测试规范★；C 样应完成 PV。
- MP 增补：整车厂 PPAP 批准★；PSW 未批准不得 SOP。量产变更走 PCN 并重新 PPAP；客户过程审核（如 VDA 6.3）与门禁并行。

## 5. 家用电器：同骨架差异

**阶段别名（管理约定，非代码内置）**：EVT=手板/功能样机；DVT=T1 模具样机/设计验证；PVT=小批试产；MVT=试销/量产验证；MP=量产；EOL=退市。

**法规与认证**：3C（CCC，目录内家电）、中国能效标识（上市前备案）、安规 GB 4706 系列（对应 IEC 60335）、EMC GB 4343 系列、噪音限值、RoHS/REACH；出口叠加 CE（LVD/EMC/ErP 能效标签）、美国 UL/ETL 与 DOE 能效；涉水产品另看水效标识（来源见 §8）。

**关键验证项**：安规（耐压、泄漏电流、接地、温升）、能效与性能、噪音与振动、寿命与可靠性（开关/电机/阀）、包装运输跌落、环境（湿热/盐雾）、食品接触材料（厨电）。

**行业特殊门禁（模板增量，DVT/PVT/MP）**：
- DVT 增补：安规/能效认证预测试★、噪音/寿命测试★；安全整改项未关闭不得冻结。
- PVT 增补：包装运输测试★、产线安规测试工装验收★。
- MP 增补：能效标识与 3C 证书★；能效等级/铭牌变更须重新备案。
- 家电换型频繁，模具与包装变更须评估对 3C 与能效备案的影响。

## 6. 四行业差异总表

| 维度 | 笔记本 | 手机 | 汽车电子 | 家用电器 |
|---|---|---|---|---|
| 阶段别名 | 无行业别名，沿用九阶段 | EVT1/EVT2、试产等实践叫法 | 代码内置 A/B/C 样，MP=SOP | 手板、T1 模具等实践叫法 |
| 核心法规/认证 | 3C、CE/FCC、能效与环保标签 | 3C、CTA 入网、SRRC、CE/FCC | IATF 16949、APQP/PPAP、ISO 26262、ISO/SAE 21434、UN R155/R156 | 3C、能效/水效标识、GB 4706 安规 |
| 关键验证 | 平台兼容、电池充电安全、跌落振动散热 | 射频天线、SAR、跌落防水盐雾 | DV/PV、EMC、环境可靠性、功能安全、网络安全 | 安规、能效、噪音寿命、包装运输 |
| 增量交付物集中阶段 | DVT/PVT/MP | DVT/PVT/MP | KO/DVT/PVT/MP | DVT/PVT/MP |
| 最易失守的门禁 | 认证预测试与试产良率 | 入网许可与 3C 证书 | PPAP/PSW 与功能安全证据 | 能效备案与安规整改 |

## 7. 与平台既有能力的衔接点

| 平台能力 | 实现与入口 | 生命周期用法 | 读写口径 |
|---|---|---|---|
| 项目 `sc_project` | `program.project_id` 关联；`RndIntegrationService::forProject()`；程序详情深链 | RFQ 报价与 KO 立项对齐项目；EVT 起按项目汇总任务与问题 | 只读 |
| BOM `sc_bom`/`sc_bom_line` | `forProject(): bom_count/bom_line_count` | RFQ BOM 框架、DVT 冻结 BOM、PVT 量产 BOM 三层对照 | 只读 |
| 物料需求 `sc_demand` | `overview()/forProject(): demand_count` | 长周期件、试产物料、EOL 的 LTB 物料需求 | 只读 |
| 合同 `sc_contract` | `contract_count` | RFQ 报价/试产/量产订单与 PPAP 交付节点 | 只读 |
| 任务 `sc_task` | `task_open/task_total` | 阶段任务与门禁待办；程序详情展示未闭任务 | 只读 |
| 问题 `sc_issue` | `issue_open/issue_total`；`signals.open_issues` | 问题影响健康度与门禁 blocker；问题闭环是 DVT/PVT 门禁证据 | 只读 |
| 研发 v1 域 | 保留 `/rnd` 页面与 v1 数据模型 | 程序内需求/缺陷可回链 v1 实体，v1 发布与 v2 MP 门禁口径对齐 | 只读，不改变 v1 |
| 研发 v2 程序域 | `sc_rnd_program*` 六表；`/rnd/programs/{id}` | 九阶段、16×9 矩阵、交付物、评审签核、事件时间线 | 写需 `rnd.manage` |

集成服务是只读聚合，查询异常返回 0 并记 AppLog warning，不抛出，因此集成表缺失不会让门禁 500；门禁依赖的 `signals`（`open_blockers`/`open_issues`）由上层传入，问题单与任务单是其主要来源。深链由程序详情页提供。

## 8. 公开方法论与法规来源

以下只列名称与官方入口，不引用具体条款号；版本以官方最新发布为准，认证目录与要求以官方查询结果为准。Energy Star/EPEAT 属自愿性或采购要求，是否强制取决于客户与目标市场。

| 方法论/标准/法规 | 来源机构与官方入口 | 本文引用点 |
|---|---|---|
| IPD 集成产品开发 | PTC（[入口](https://www.ptc.com/cn/solutions/product-engineering/integrated-product-engineering-and-development)），行业实践框架，无单一标准组织 | 跨职能并行、KO 资源承诺、DVT 冻结 |
| Stage-Gate® | Stage-Gate International（[入口](https://www.stage-gate.com/)） | 阶段—门禁—交付物结构、门禁评分思想 |
| APQP/PPAP | AIAG（[入口](https://www.aiag.org/)） | 汽车电子 APQP 计划、PPAP/PSW 提交 |
| IATF 16949 | IATF Global Oversight（[入口](https://www.iatfglobaloversight.org/)） | 汽车电子质量体系与审核证据 |
| ISO 26262 | ISO（[入口](https://www.iso.org/standard/68383.html)） | 功能安全概念与安全活动 |
| ISO/SAE 21434 | ISO（[入口](https://www.iso.org/standard/70918.html)） | 网络安全工程与 TARA |
| UN R155/R156 | UNECE WP.29（[入口](https://unece.org/transport/vehicle-regulations)） | 出口整车网络安全与软件升级合规 |
| AEC-Q100/Q200 | Automotive Electronics Council（[入口](http://aecouncil.com/Documents/AECDocuments.html)） | 汽车电子器件可靠性准入 |
| Automotive SPICE | VDA QMC（[入口](https://www.automotivespice.com/)） | 汽车电子软件过程能力 |
| CCC（3C） | 国家认监委 CNCA（[入口](https://www.cnca.gov.cn/)） | 手机/笔记本/家电中国市场准入 |
| 电信设备进网许可（CTA） | 工信部（[入口](https://www.tenaa.com.cn/)） | 手机入网证 |
| 无线电发射设备型号核准（SRRC） | 国家无线电监测中心（[入口](https://www.srrc.org.cn/)） | 手机/笔记本无线准入 |
| 中国能效标识 | 中国标准化研究院/能效标识管理中心（[入口](https://www.energylabel.com.cn/)） | 家电等产品能效备案 |
| Energy Star | 美国 EPA/DOE（[入口](https://www.energystar.gov/)） | 笔记本能效与环保标识 |
| EPEAT | Global Electronics Council（[入口](https://www.epeat.net/)） | 笔记本环保等级与采购准入 |
| IEC 62368-1 / GB 4943.1 | IEC（[入口](https://webstore.iec.ch/)）、国家标准全文公开系统（[入口](https://openstd.samr.gov.cn/)） | 笔记本/手机安规 |
| IEC 60335-1 / GB 4706 系列 | IEC（[入口](https://webstore.iec.ch/)）、国家标准全文公开系统（[入口](https://openstd.samr.gov.cn/)） | 家电安规 |
| Wi-Fi Alliance / Bluetooth SIG / USB-IF / WPC | 各联盟官网（[Wi-Fi](https://www.wi-fi.org/)、[蓝牙](https://www.bluetooth.com/)、[USB](https://www.usb.org/)、[WPC](https://www.wirelesspowerconsortium.com/)） | 手机/笔记本无线与接口认证 |

## 9. 维护约束

- 本文件与 `app/Data/RndIndustryTemplates.php` 强绑定：改 `PHASES`、`PHASE_OBJECTIVES`、`PHASE_DISCIPLINES`、`BASE_DELIVERABLES`、`INDUSTRY_DELIVERABLES` 必须同步更新本文与 `docs/RND-DISCIPLINE-MATRIX.md`。
- 新增行业时先扩模板常量（`INDUSTRIES`/`PRODUCT_TYPES`/`INDUSTRY_DELIVERABLES`），再补本文一节与 §6 总表；不得在页面或引擎另写一份映射。
- 行业别名只用于展示与项目管理：除汽车 A/B/C 样已内置 `INDUSTRY_PHASE_LABELS` 外，其他别名不进入代码；不得据此调整门禁顺序。
- 本文不承诺模板中不存在的交付物为必过项；如需新增必过项，先改模板再改文档，避免文档与实现口径分叉。
