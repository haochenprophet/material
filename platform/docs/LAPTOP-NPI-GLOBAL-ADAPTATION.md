# 全球适配指南（Global Adaptation Guide）

> 目标：同一套 NPI 平台适配不同国家/公司/业务模式，不靠改代码。
> 依据：`LAPTOP-NPI-INDUSTRY-RESEARCH.md`、`LAPTOP-NPI-REQUIREMENTS.md`、`LAPTOP-NPI-ARCHITECTURE.md`。

## 1. 适配维度

| 维度 | 可选值 | 配置位置 |
|---|---|---|
| 公司类型 | OEM / ODM / JDM / IDH / 平台厂商 / 垂直整合 / 混合 | 画像 `company_type` |
| 生命周期 | global_npi / ipd / apqp_odm / platform_vendor / vertical_integration | 画像 `lifecycle_model` |
| 门禁严格度 | 1 宽松（≥70 可条件 GO）/ 2 标准（≥80）/ 3 严格（≥90 + 签核） | 画像 `gate_strictness` |
| 工作流权重 | 七工作流 0.9–1.5 | 画像 `workstream_weights` |
| 目标市场 | CN/US/EU/JP/KR/IN/BR/AU | 项目 `markets` |
| 合规 | 市场→认证矩阵；平台认证可选 | 模板 `COMPLIANCE`/`PLATFORM_CERTS` |
| 角色/RACI | 画像角色映射；项目 owner | `ROLES` + 项目字段 |
| 币种/预算 | CNY/USD/EUR/JPY/… | 项目 `currency`/`budget_cents` |
| 语言/时区 | 13 语种 UI；日期/时区按显示层 | i18n + 项目字段 |
| 组织 | 公司/区域/产品线；权限点 npi.view/manage/admin | RBAC |

## 2. 公司类型适配建议

### OEM（品牌）
- 重点：产品企划/组合、研发、供应链、制造、质量、合规、商务、服务全链路。
- 门禁：MP 前必须认证 PASS + 服务就绪 + 库存/交付。
- 推荐画像：generic-global / lenovo / asus / dell / hp；严格度 2–3。

### ODM/JDM
- 重点：RFQ/报价、DFM、NPI 构建、PPAP、良率、爬坡；客户需求变更管理。
- 门禁：APQP 五阶段 + EVT/DVT/PVT 并行；PPAP 是 PVT/MP 关键证据。
- 推荐画像：odm；严格度 2。

### 平台厂商（Intel/AMD）
- 重点：平台定义、参考设计/CRB、OEM enabling、平台验证、生态认证、OEM 采用。
- 门禁：参考设计发布、enabling 问题闭环、认证、OEM 采用清单。
- 推荐画像：intel / amd。

### 垂直整合（Apple 参考）
- 重点：原型→EVT→DVT→PVT→MP；设计/体验/保密；关键器件联合开发。
- 门禁：原型评审、设计冻结、体验验证、量产验证；保密分级。
- 推荐画像：apple。

## 3. 区域/合规适配

1. 项目选择目标市场 → 系统生成市场认证并集；blocking 认证缺失阻断 DVT/MP。
2. 安规/EMC/无线/能效/环保分市场配置；平台认证（WHCP/Evo/Advantage）可选。
3. 多语言：UI 键 13 语种；业务短语通过 PhraseTranslator，残留门禁 0。
4. 多币种：金额存最小货币单位；页面按项目币种显示；报表可按币种汇总（后续汇率模块）。
5. 数据/隐私：保密等级（公开/内部/机密/绝密）；供应商/ODM 只读边界；审计留痕。

## 4. 公司自定义模板

1. 在「模板中心」选择基础画像 → 复制模板（`sc_laptop_npi_template`，config_json）。
2. 覆盖：阶段增删、检查项必需/可选、角色、门禁严格度、市场/合规、币种/语言。
3. 项目创建时选择模板；项目锁定模板版本（config_json 快照），后续模板升级不影响在研。
4. 新增公司不建议改代码：新增画像常量 + 模板配置即可。

## 5. 规模化与治理

- 小品牌（<1k/年）：严格度 1–2，检查项可精简，重点 RFQ/DFM/认证/服务。
- 区域 ODM（1k–5k）：严格度 2，APQP + PPAP，供应链/制造权重高。
- 全球品牌（>10k）：严格度 3，七工作流全量，服务 NPI 与合规矩阵必选。
- 平台厂商：参考设计/Enabling 双轨，OEM 采用与生态认证。
- 治理：阶段门决策留痕、风险登记、变更控制、审计导出；跨时区评审记录 UTC+本地时间。

## 6. 落地步骤（企业）

1. 选择/复制画像模板；配置组织/角色/权限。
2. 导入产品线/平台/市场/合规要求。
3. 创建试点项目（1–2 个），跑通概念→EVT→DVT→PVT→MP。
4. 接入既有 PLM/ERP/MES/QMS/CRM（只读/深链/API）。
5. 建立门禁会议节奏与决策规则。
6. 用 KPI（周期、门禁通过率、问题关闭、认证、FPY、DPPM、服务就绪）持续改进。
