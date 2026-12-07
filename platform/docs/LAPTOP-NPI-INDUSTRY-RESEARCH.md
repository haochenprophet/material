# 全球笔记本电脑研发流程与任务体系调研（Lenovo / ASUS / Dell / HP / Apple / Intel / AMD / IBM）

> 版本：2026-12-07 · 目的：为“全球笔记本电脑 NPI 管理平台”提供可追溯的行业依据。
> 方法：公开资料（官网、招聘 JD、公开访谈、行业标准/咨询文章、ODM 公开流程）+ 行业通用 NPI/APQP/IPD 知识。
> 重要声明：各公司内部流程属商业机密，本报告只陈述**公开可验证的信息**与**行业公开模式**，不虚构企业机密；平台以“可配置模板”承载差异，不声称复制任何公司内部制度。

## 1. 调研方法

1. 公开企业证据：招聘 JD 对 NPI/phase gate/制造就绪度的职责描述、官方技术博客、公开访谈、服务 NPI 文档。
2. 公开流程框架：Stage-Gate、IPD（Integrated Product Development）、APQP（AIAG 五大阶段与门）、NPI/EVT/DVT/PVT/MP、ODM/JDM/OEM 商业模型。
3. 公开标准与认证：IEC 62368-1、FCC/CE/CCC/SRRC、Energy Star、EPEAT、RoHS/REACH/WEEE、Wi-Fi/BT/USB-IF/PCI-SIG/Thunderbolt、Microsoft WHCP、Intel Evo、AMD Advantage 等。
4. 交叉验证：同一模式至少两个来源，或与通用行业框架一致时才写入模板。

## 2. 八家公司公开证据与流程画像

### 2.1 Lenovo（联想）

- **公开证据**：
  - Lenovo 服务部门公开的 *NPI Readiness* 流程（PR-07301）：面向 Services 的新产品导入就绪流程，覆盖备件、工具、技术文档、培训、服务伙伴 enablement，目标是让 Services 与 Lenovo Partners 能服务新产品。
  - Lenovo 招聘 JD 明确 NPI 领导职责：制造就绪、工厂执行、质量与量产爬坡；产品线端到端生命周期（导入、爬坡、稳态、优化、切换）。
  - IBM ThinkPad 时期公开访谈显示 IPD 流程：概念（Concept）与计划（Plan）两大前期阶段，企划通常早于上市 12–18 个月；全球与区域产品企划团队协同；上市后仍由产品企划承担供应/价格/质量反馈窗口。
- **流程画像**：全球化产品企划 + IPD 概念/计划门 + 研发 NPI（EVT/DVT/PVT/MP）+ 制造就绪（工厂、质量、爬坡）+ **服务 NPI 就绪**（备件/工具/文档/培训/伙伴）+ 上市后生命周期管理。
- **平台适配要点**：公司级产品组合与区域企划；服务就绪作为独立门禁工作流；全球/区域双循环审批；ODM/自有工厂混合制造模式。

### 2.2 ASUS（华硕）

- **公开证据**：ASUS 官方技术博客介绍**自有原型工程团队**（prototype engineer），连接设计与制造：快速制作原型验证设计可行性，内部原型团队保证保密性与设计-制造无缝协作；招聘与产品线公开信息显示其设计中心（Design Center）与多产品线并行 NPI。
- **流程画像**：ID/设计驱动 + 自有原型验证 + 多产品线并行 + 设计到制造桥接；强调快速迭代、样机保密、设计可行性。
- **平台适配要点**：ID/CMF 与原型阶段独立门禁；样机/原型资产与保密等级；多产品线资源共享与优先级；设计变更快速评审。

### 2.3 Dell（戴尔）

- **公开证据**：Dell 供应商质量/工艺工程招聘 JD 明确：**Supplier NPI management and phase gate review**，解决 NPI 问题确保平台 RTS（Ready To Ship）按时；供应商质量、设计开发与持续改进。
- **流程画像**：供应商 NPI + 阶段门评审（phase gate）+ 平台 RTS；供应商质量工程深度介入；以平台（platform）为单位管理研发与供应链；全球制造/ODM 协同。
- **平台适配要点**：供应商 NPI 就绪度作为门禁工作流；平台/机型/配置三层结构；RTS 里程碑；供应商质量（PPAP/APQP）与双源策略。

### 2.4 HP（惠普）

- **公开证据**：Stage-Gate 研究文献指出 HP 长期使用标准化阶段评审（phase-review）流程；2001 年后针对新兴市场引入更灵活的产品开发策略（MacCormack 等，HP 案例）。HP 产品页公开多市场认证（CE、Energy Star、EPEAT 等）。
- **流程画像**：标准化阶段门 + 成熟市场/新兴市场双模式；产品组合与区域合规驱动；消费/商用双产品线；代工与自有制造混合。
- **平台适配要点**：阶段门“严格度”可按产品/市场配置；合规矩阵按销售市场自动生成；组合管理支持多品牌/多区域。

### 2.5 Apple（苹果）

- **公开证据**：公开知识库整理 Apple 原型阶段：Prototype → EVT（Engineering Validation Test）→ DVT（Development Validation Test）→ PVT（Production Validation Test）→ MP（Mainline Production），并给出 CPFM 阶段编号（CPFM 00/01/03）。
- **流程画像**：高度垂直整合与保密；设计（工业设计/硬件/软件/系统）深度耦合；原型→EVT→DVT→PVT→MP 的硬件验证链；关键器件与工艺共同开发；上市前极严格的可靠性与体验验证。
- **平台适配要点**：垂直整合模式模板；设计冻结与体验验证门；保密分级与最小知悉；关键器件联合开发工作流；不把 Apple 内部制度写成公开事实，只提供“垂直整合参考模板”。

### 2.6 Intel（英特尔）

- **公开证据**：Intel 官方文章描述与 OEM 伙伴的早期 enabling/validation：联合任务组、硬件/软件工程师共同解决平台问题，早期验证使后续机型关键问题下降 96%；Intel 提供参考设计/平台方案与 AI PC 生态计划。
- **流程画像**：平台/参考设计先行；OEM 早期 enabling（PDK/CRB/固件/驱动）；平台验证与问题闭环；生态认证（Evo 等）；与 OEM 联合发布。
- **平台适配要点**：平台厂商模式（reference design → OEM adoption）；早期 enabling 门禁与联合问题库；平台合规/认证（Evo/WHCP）；设计采用平台组件的依赖管理。

### 2.7 AMD（超威）

- **公开证据**：公开报道显示 AMD 与散热/结构伙伴推出 **AI-Ready Laptop Reference Design**，供 OEM/伙伴评估；AMD 长期提供移动平台参考设计与 Advantage 生态。
- **流程画像**：参考设计/平台方案 → OEM 定制 → 验证与上市；与 Intel 类似但生态/认证不同；强调性能/能效与伙伴协同。
- **平台适配要点**：平台厂商模板可参数化 CPU/GPU 平台、参考设计版本、认证计划；支持 AMD Advantage/Intel Evo 作为可选合规项。

### 2.8 IBM（国际商业机器）

- **公开证据**：PC Watch 对日本 IBM ThinkPad 产品企划的公开访谈：IBM 产品开发采用 **IPD（Integrated Product Development）**；前期分 Concept（概念）与 Plan（计划）阶段；企划平均早于上市 1–1.5 年；全球/区域企划协同；上市后产品企划继续负责供应、价格、质量反馈；ThinkPad 已由 Lenovo 承接（2005）。
- **流程画像**：IPD 概念/计划/开发/验证/上市阶段门；产品企划（Product Planning/PM）贯穿全生命周期；跨区域矩阵组织；以客户/市场数据驱动决策。
- **平台适配要点**：IPD 生命周期模型；产品企划角色与“从摇篮到坟墓”职责；概念/计划门与商业论证；历史 PC 业务可作为“IPD 参考模板”，不声称 IBM 当前笔记本业务。

## 3. 跨公司综合：笔记本 NPI 的共性过程

### 3.1 生命周期（端到端）

1. **战略与组合**（Portfolio/Strategy）：市场细分、产品线规划、平台选择、销量/利润目标。
2. **机会与需求**（RFI/RFQ/Quote）：客户需求、RFI 应答、RFQ 报价、成本/BOM 估算、MOQ/交期、商务条款。
3. **概念**（Concept）：ID/CMF、产品定义、平台架构、可行性、商业案例、合规初判。
4. **计划**（Plan）：项目计划、预算、资源、供应链策略、NPI 构建计划、风险计划、质量目标。
5. **设计/开发**（Design/Develop）：ME/EE/Power/Layout/EC/BIOS/Driver/OS/APP 设计冻结、EBOM、DFM/DFT、原型。
6. **EVT**（Engineering Validation Test）：工程样机功能/热/电/稳定性验证，暴露并关闭设计问题。
7. **DVT**（Design Validation Test）：接近量产的样机做可靠性、安规、合规、无线、跌落/ hinge/键盘/端口、电池等验证。
8. **PVT**（Production Validation Test）：试产验证制造过程：治具、线平衡、SOP、测试覆盖、良率、PPAP。
9. **MP/Ramp**（Mass Production/Ramp）：量产爬坡、产能/良率/库存/交付、上市。
10. **Sustaining**（持续期）：质量/成本/供应/变更（ECO/ECN）、客户反馈、服务。
11. **EOL**（退市）：最后采购、备件、服务期限、停产切换。

### 3.2 门禁（Stage-Gate / Phase Gate / TR）

- 门禁输入：交付物、证据、就绪度评分、风险、财务/合规结论。
- 决策：GO / HOLD / KILL / RECYCLE（或 Conditional GO）；决策记录与签核。
- 跨公司共性：EVT/DVT/PVT 是硬件验证门；APQP 五阶段是制造门；IPD TR1–TR6 是开发门；服务/供应链/商务各有 readiness gate。
- 门禁不应只看“文档是否提交”，还要看证据、跨职能就绪度与风险。

### 3.3 工作流（Workstreams）

研发设计、供应链/采购、制造/工艺、质量、认证合规、商务/GTM、服务/售后、财务/成本。每个工作流在每个阶段都有 owner、交付物、就绪标准与 KPI。

### 3.4 任务系统与过程工具（公开通用）

- **PLM**：BOM（EBOM/MBOM/SBOM）、ECR/ECO/ECN、图档/版本、物料主数据。
- **ERP**：采购、库存、成本、生产订单。
- **MES**：工单、工序、治具、测试、追溯（条码/Data Matrix）、良率。
- **QMS**：IQC/IPQC/OQA、AQL、CPK、8D、FMEA、PPAP、SPC、RMA。
- **CRM/服务**：客户需求、报价、订单、保修、备件、服务工单。
- **项目/任务**：阶段计划、WBS、依赖、里程碑、风险、问题、变更、决策日志。
- **协作**：跨区域/跨组织评审、供应商门户、ODM 协同。

### 3.5 供应链与制造关键就绪项

- 供应商：AVL、双源、长交期、分配（allocation）、PPAP/APQP、供应商质量、产地/关税。
- BOM：EBOM→MBOM→SBOM 转换、替代料、版本冻结、成本 BOM。
- 制造：DFM/DFT、治具/夹具、线体/产能、SOP/作业指导、测试覆盖、Golden Line、良率/FPY、爬坡计划。
- 质量：可靠性计划、AQL、ORT、DPPM、客诉闭环、追溯。
- 合规：安规、EMC、无线、能效、环保、Windows/平台认证、市场准入。

### 3.6 商务与服务

- 商务：RFQ 成本、报价、毛利、销量预测、渠道/大客户、合同、上市（GTM）、价格/促销。
- 服务：服务 NPI（备件 BOM、维修工具、技术文档、培训、服务伙伴）、保修政策、RMA/DOA、备件供应年限、现场质量反馈。

## 4. 平台必须支持的“全球适配”维度

1. **公司类型**：OEM、ODM、JDM、IDH、平台厂商（Intel/AMD）、品牌+代工混合、垂直整合（Apple 参考）。
2. **产品类型**：消费/商用/教育/游戏/工作站/轻薄/二合一/信创等。
3. **生命周期模型**：标准 NPI、IPD、APQP 五阶段、平台厂商参考设计、垂直整合；可增删阶段与门。
4. **市场与合规**：按销售国家/地区自动生成认证清单与准入条件。
5. **组织与角色**：全球/区域矩阵、跨时区评审、RACI、签核链、代理/供应商角色。
6. **财务**：多币种、税率/关税、成本模型、汇率、预算。
7. **语言/日历**：多语言 UI、时区、假期、日期格式。
8. **数据主权/安全**：保密分级、最小知悉、审计留痕、供应商隔离。
9. **系统集成**：PLM/ERP/MES/QMS/CRM/ITSM API 与只读聚合；本平台当前以只读集成 + 领域数据为主。
10. **规模**：从年出货几百台的小品牌到千万台全球品牌；模板/流程严格度可配置。

## 5. 对平台的启示（需求要点）

- 不能只做“研发项目看板”；必须覆盖 **研发、供应链、制造、质量、合规、商务、服务** 七条工作流，并在每个阶段门汇总就绪度。
- 必须以 **公司画像 + 流程模板 + 可配置门禁** 适配不同公司，而非硬编码单一流程。
- 必须提供 **指导能力**：每个阶段/工作流/门禁给出下一步、阻断项、证据要求、推荐决策、最佳实践与风险提示。
- 必须支持 **任务/风险/变更/决策** 四条过程主线，并与 BOM/物料/项目/问题系统融合。
- 必须保留 **全球合规矩阵** 与 **服务 NPI**，否则无法指导供应链、制造、业务和客服。

## 6. 参考来源

- Lenovo Services NPI Readiness：https://www.scribd.com/document/959445655/PR-07301-Services-NPI-Readiness-Rev06-2024
- Lenovo NPI Product Line Manager JD：https://jobs.lenovo.com/en_US/careers/JobDetail/NPI-Product-Line-Manager-Data-Center-Hardware/75102
- ASUS 原型工程师官方博客：https://press.asus.com/blog/asus-prototype-engineer-journey-a-gan/
- Dell Supplier NPI/phase gate JD：https://jobs.anitab.org/companies/dell-technologies-2/jobs/101517244-principal-supplier-process-engineer
- HP Stage-Gate 案例（Bob Cooper）：http://www.bobcooper.ca/images/files/articles/3/1-Creating-Bold-Innovation-in-Mature-Markets.pdf
- Apple 原型阶段公开整理：https://github.com/HappyMac3920/apple-knowledge/blob/main/_docs/Prototypes.md
- Intel AI PC OEM enabling：https://download.intel.com/newsroom/archive/2025/en-us-2024-10-16-how-intel-helps-top-pc-makers-deliver-worldclass-ai-pcs.pdf
- AMD 参考设计报道：https://www.tradeshownews.com/news/home/20260106524023/en/Ventiva-Showcases-AMD-Powered-AI-Ready-Laptop-Reference-Design-at-CES
- IBM/ThinkPad IPD 访谈：https://pc.watch.impress.co.jp/docs/2002/1128/tp18.htm
- ODM NPI 时间线与 APQP 五阶段：https://www.liyuelec.com/News-detail-id-100.html
- NPI 阶段定义（EVT/DVT/PVT）：https://embeddedartistry.com/fieldmanual-terms-tags/npi-process/
- Stage-Gate 综述：http://www.bobcooper.ca/images/files/articles/3/Long_Way_Baby_-_Collecting_Coopers_Articles-merged(1).pdf
- IPD/TR 门（华为实践公开文章）：https://www.niuhrd.com/articles/IPD-liucheng-kaifa-jieduan-xiangjie-260722
