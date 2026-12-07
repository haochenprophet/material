<?php
declare(strict_types=1);

/**
 * 全球笔记本电脑 NPI 平台 · 模板单源（公司画像 / 生命周期 / 阶段 / 工作流 / 检查项 / 任务 / 合规）。
 *
 * 说明：
 * - 画像基于公开资料与行业通用模式（docs/LAPTOP-NPI-INDUSTRY-RESEARCH.md），不复制任何公司内部机密流程；
 *   所有差异通过画像配置与生命周期模型表达，引擎/页面不硬编码单一公司。
 * - 本文件是唯一模板来源；数据库只存项目/阶段/检查项实例与自定义模板覆盖。
 * - 阶段 checks 以 canonical stage 定义，替代生命周期阶段（IPD/APQP/平台厂商/垂直整合）通过 canonical 映射复用。
 */
final class LaptopNpiTemplates
{
    /** 画像 */
    public const PROFILES = [
        'generic-global' => [
            'label' => '通用全球品牌（参考）',
            'company_type' => 'OEM/ODM',
            'region' => 'GLOBAL',
            'lifecycle_model' => 'global_npi',
            'gate_strictness' => 2,
            'markets' => ['CN', 'US', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.2, 'supply_chain' => 1.0, 'manufacturing' => 1.0, 'quality' => 1.0, 'compliance' => 1.0, 'commercial' => 1.0, 'service' => 1.0],
            'description' => '不绑定单一公司的全球适配基线：覆盖 RFI→RFQ→概念→计划→设计→EVT/DVT/PVT→MP→持续→EOL，七工作流齐全。',
            'evidence' => '行业通用 NPI/APQP/Stage-Gate 模式',
            'sops' => ['先用 RFQ 成本与 DFM 结论锁定可行性，再进入概念/计划门'],
        ],
        'lenovo' => [
            'label' => '联想（Lenovo）参考画像',
            'company_type' => 'OEM（全球品牌 + 自有/代工混合）',
            'region' => 'CN/GLOBAL',
            'lifecycle_model' => 'global_npi',
            'gate_strictness' => 3,
            'markets' => ['CN', 'US', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.0, 'supply_chain' => 1.1, 'manufacturing' => 1.1, 'quality' => 1.1, 'compliance' => 1.0, 'commercial' => 1.0, 'service' => 1.3],
            'description' => '公开资料显示其 NPI 覆盖制造就绪、工厂执行、质量、爬坡；服务部门有独立 NPI Readiness（备件/工具/文档/培训/伙伴）；IPD 概念/计划前期与上市后产品企划持续负责。',
            'evidence' => 'Lenovo Services NPI Readiness；Lenovo NPI Product Line Manager JD；IBM ThinkPad IPD 公开访谈',
            'sops' => ['服务 NPI 与制造 NPI 同权门禁', '概念/计划阶段提前 12-18 个月启动', '上市后产品企划继续承担供应/质量反馈'],
        ],
        'asus' => [
            'label' => '华硕（ASUS）参考画像',
            'company_type' => 'OEM（设计驱动 + 自有原型）',
            'region' => 'TW/GLOBAL',
            'lifecycle_model' => 'global_npi',
            'gate_strictness' => 2,
            'markets' => ['TW', 'CN', 'US', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.3, 'supply_chain' => 1.0, 'manufacturing' => 1.0, 'quality' => 1.0, 'compliance' => 1.0, 'commercial' => 1.0, 'service' => 1.0],
            'description' => '公开资料强调自有原型工程团队连接设计与制造、样机保密与快速验证；多产品线并行。',
            'evidence' => 'ASUS 官方 Prototype Engineer 博客',
            'sops' => ['原型/样机阶段独立门禁', '样机资产保密分级', '多产品线共享原型资源按优先级调度'],
        ],
        'dell' => [
            'label' => '戴尔（Dell）参考画像',
            'company_type' => 'OEM（全球 + 供应商 NPI）',
            'region' => 'US/GLOBAL',
            'lifecycle_model' => 'global_npi',
            'gate_strictness' => 3,
            'markets' => ['US', 'CN', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.0, 'supply_chain' => 1.3, 'manufacturing' => 1.2, 'quality' => 1.2, 'compliance' => 1.0, 'commercial' => 1.0, 'service' => 1.0],
            'description' => '公开 JD 明确 Supplier NPI management 与 phase gate review，供应商质量工程深度介入，确保平台 RTS。',
            'evidence' => 'Dell Principal Supplier Process Engineer JD',
            'sops' => ['供应商 NPI 就绪作为门禁工作流', '平台/机型/配置三层管理', 'RTS 里程碑与供应商质量闭环'],
        ],
        'hp' => [
            'label' => '惠普（HP）参考画像',
            'company_type' => 'OEM（标准化阶段评审 + 灵活模式）',
            'region' => 'US/GLOBAL',
            'lifecycle_model' => 'global_npi',
            'gate_strictness' => 2,
            'markets' => ['US', 'CN', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.0, 'supply_chain' => 1.1, 'manufacturing' => 1.0, 'quality' => 1.1, 'compliance' => 1.2, 'commercial' => 1.0, 'service' => 1.0],
            'description' => '公开研究显示 HP 长期使用标准化阶段评审，并针对新兴市场采用更灵活开发策略；多市场认证驱动。',
            'evidence' => 'Stage-Gate 研究（MacCormack 等，HP 案例）；HP 产品合规公开信息',
            'sops' => ['按成熟/新兴市场切换门禁严格度', '合规矩阵随销售市场自动生成', '消费/商用双产品线组合管理'],
        ],
        'apple' => [
            'label' => '苹果（Apple）垂直整合参考画像',
            'company_type' => '垂直整合（设计/硬件/软件/服务一体）',
            'region' => 'US/GLOBAL',
            'lifecycle_model' => 'vertical_integration',
            'gate_strictness' => 3,
            'markets' => ['US', 'CN', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.5, 'supply_chain' => 1.0, 'manufacturing' => 1.1, 'quality' => 1.3, 'compliance' => 1.1, 'commercial' => 1.0, 'service' => 1.1],
            'description' => '公开资料整理的原型→EVT→DVT→PVT→MP 链条；高度保密、设计与体验深度耦合。仅作为“垂直整合参考模板”，不代表 Apple 内部制度。',
            'evidence' => 'Apple 原型阶段公开整理（CPFM 00/01/03）',
            'sops' => ['原型/EVT/DVT/PVT/MP 分阶段验证', '保密分级与最小知悉', '关键器件与工艺联合开发'],
        ],
        'intel' => [
            'label' => '英特尔（Intel）平台厂商参考画像',
            'company_type' => '平台厂商（Reference Design / Enabling）',
            'region' => 'US/GLOBAL',
            'lifecycle_model' => 'platform_vendor',
            'gate_strictness' => 2,
            'markets' => ['US', 'CN', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.2, 'supply_chain' => 1.0, 'manufacturing' => 1.0, 'quality' => 1.1, 'compliance' => 1.2, 'commercial' => 1.0, 'service' => 1.0],
            'description' => '公开资料显示平台厂商通过参考设计、早期 enabling/validation 与 OEM 联合任务组降低平台问题；生态认证（如 Evo）与 OEM 采用是关键门。',
            'evidence' => 'Intel Newsroom AI PC OEM enabling；Intel 参考设计公开信息',
            'sops' => ['平台定义/参考设计先行', 'OEM early enabling 与联合问题库', '平台认证与 OEM 采用门'],
        ],
        'amd' => [
            'label' => '超威（AMD）平台厂商参考画像',
            'company_type' => '平台厂商（Reference Design / Advantage）',
            'region' => 'US/GLOBAL',
            'lifecycle_model' => 'platform_vendor',
            'gate_strictness' => 2,
            'markets' => ['US', 'CN', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.2, 'supply_chain' => 1.0, 'manufacturing' => 1.0, 'quality' => 1.1, 'compliance' => 1.1, 'commercial' => 1.0, 'service' => 1.0],
            'description' => '公开报道显示 AMD 与散热/结构伙伴推出 AI-Ready Laptop Reference Design 供 OEM 评估；参考设计/平台方案 → OEM 定制 → 验证 → 上市。',
            'evidence' => 'AMD 参考设计公开报道；AMD Advantage 生态公开信息',
            'sops' => ['参考设计版本与 OEM 采用审批', '平台性能/能效验证门', '生态认证（Advantage）可选'],
        ],
        'ibm' => [
            'label' => 'IBM（IPD 参考画像）',
            'company_type' => 'OEM（IPD / 企业级流程）',
            'region' => 'US/GLOBAL',
            'lifecycle_model' => 'ipd',
            'gate_strictness' => 3,
            'markets' => ['US', 'CN', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.1, 'supply_chain' => 1.0, 'manufacturing' => 1.0, 'quality' => 1.2, 'compliance' => 1.2, 'commercial' => 1.1, 'service' => 1.0],
            'description' => '公开访谈显示 IBM 采用 IPD：概念/计划前期、全球-区域企划协同、产品企划贯穿上市后供应/价格/质量；ThinkPad PC 业务已由 Lenovo 承接。',
            'evidence' => 'PC Watch 日本 IBM ThinkPad 产品企划访谈（IPD）',
            'sops' => ['概念/计划/开发/验证/上市/持续六阶段', '产品企划从摇篮到坟墓', '跨区域矩阵评审'],
        ],
        'odm' => [
            'label' => 'ODM/JDM 通用画像',
            'company_type' => 'ODM/JDM',
            'region' => 'CN/TW/GLOBAL',
            'lifecycle_model' => 'apqp_odm',
            'gate_strictness' => 2,
            'markets' => ['US', 'CN', 'EU', 'JP', 'KR', 'IN', 'BR', 'AU'],
            'workstream_weights' => ['product_design' => 1.0, 'supply_chain' => 1.2, 'manufacturing' => 1.3, 'quality' => 1.2, 'compliance' => 1.0, 'commercial' => 1.0, 'service' => 0.9],
            'description' => '公开 ODM NPI/APQP 模式：项目获取与移交→计划→过程设计→NPI 构建→爬坡量产；EVT/DVT/PVT 与 APQP 五阶段并行。',
            'evidence' => 'ODM NPI/APQP 公开时间线；AIAG APQP',
            'sops' => ['项目获取/移交门', 'PPAP 与 NPI Q-run', '爬坡与量产就绪评审'],
        ],
    ];

    /** 生命周期模型：name => stages（stage code 列表） */
    public const LIFECYCLE_MODELS = [
        'global_npi' => ['label' => '全球标准 NPI（12 阶段）', 'stages' => ['strategy', 'rfi', 'rfq', 'concept', 'plan', 'design', 'evt', 'dvt', 'pvt', 'mp', 'sustaining', 'eol']],
        'ipd' => ['label' => 'IPD 集成产品开发（6 阶段）', 'stages' => ['concept', 'plan', 'develop', 'verify', 'launch', 'sustain']],
        'apqp_odm' => ['label' => 'ODM / APQP（5 阶段）', 'stages' => ['acquisition', 'planning', 'process_design', 'npi_build', 'ramp']],
        'platform_vendor' => ['label' => '平台厂商（5 阶段）', 'stages' => ['platform_define', 'reference_design', 'enabling', 'validation', 'platform_launch']],
        'vertical_integration' => ['label' => '垂直整合（6 阶段）', 'stages' => ['prototype', 'evt', 'dvt', 'pvt', 'mp', 'sustaining']],
    ];

    /** 阶段定义（canonical 指向检查/任务模板的规范阶段） */
    public const STAGES = [
        'strategy' => ['label' => '战略与组合', 'en' => 'Strategy & Portfolio', 'canonical' => 'strategy', 'objective' => '确定产品线/平台/市场与投资边界', 'duration_days' => 30, 'outputs' => '产品线规划、平台选择、市场机会、投资决策'],
        'rfi' => ['label' => 'RFI 需求征询', 'en' => 'RFI', 'canonical' => 'rfi', 'objective' => '理解客户/市场需求与技术可行性', 'duration_days' => 21, 'outputs' => '需求清单、技术可行性、目标成本、合规目标'],
        'rfq' => ['label' => 'RFQ 报价', 'en' => 'RFQ & Quote', 'canonical' => 'rfq', 'objective' => '形成成本化 BOM、报价与制造可行性', 'duration_days' => 21, 'outputs' => '成本 BOM、报价、交期/MOQ、DFM 结论'],
        'concept' => ['label' => '概念', 'en' => 'Concept', 'canonical' => 'concept', 'objective' => 'ID/架构/商业案例/合规方案可行', 'duration_days' => 45, 'outputs' => 'ID/CMF、架构方案、商业案例、原型计划'],
        'plan' => ['label' => '计划', 'en' => 'Plan', 'canonical' => 'plan', 'objective' => '锁定项目计划、预算、供应链/NPI/质量/合规/服务计划', 'duration_days' => 30, 'outputs' => '项目计划、预算、采购策略、NPI 构建计划、质量/合规/服务计划'],
        'design' => ['label' => '设计/开发', 'en' => 'Design & Develop', 'canonical' => 'design', 'objective' => '完成 ME/EE/Power/Layout/EC/BIOS/Driver/OS 设计冻结与 EBOM', 'duration_days' => 90, 'outputs' => '设计冻结、EBOM、DFM/DFT 反馈、合规预扫'],
        'evt' => ['label' => 'EVT 工程验证', 'en' => 'EVT', 'canonical' => 'evt', 'objective' => '工程样机验证功能/热/电/稳定并关闭设计问题', 'duration_days' => 45, 'outputs' => 'EVT 样机、功能/热/EMC 预扫报告、问题闭环'],
        'dvt' => ['label' => 'DVT 设计验证', 'en' => 'DVT', 'canonical' => 'dvt', 'objective' => '接近量产样机完成可靠性/安规/合规/无线/电池等验证', 'duration_days' => 45, 'outputs' => 'DVT 样机、可靠性/认证报告、MBOM、服务文档'],
        'pvt' => ['label' => 'PVT 生产验证', 'en' => 'PVT', 'canonical' => 'pvt', 'objective' => '试产验证制造过程、治具、SOP、测试覆盖、良率', 'duration_days' => 30, 'outputs' => '试产报告、PPAP、良率/FPY、认证完成、服务就绪'],
        'mp' => ['label' => 'MP 量产/爬坡', 'en' => 'MP & Ramp', 'canonical' => 'mp', 'objective' => '量产爬坡、库存/交付、上市、服务上线', 'duration_days' => 60, 'outputs' => '爬坡计划、库存、GTM、认证 PASS、服务上线'],
        'sustaining' => ['label' => '持续期', 'en' => 'Sustaining', 'canonical' => 'sustaining', 'objective' => '质量/成本/供应/变更/客户反馈持续改进', 'duration_days' => 365, 'outputs' => '质量监控、降本、供应连续性、变更控制'],
        'eol' => ['label' => 'EOL 退市', 'en' => 'EOL', 'canonical' => 'eol', 'objective' => '最后采购、备件与服务期限、退市切换', 'duration_days' => 90, 'outputs' => 'LTS 采购、备件计划、EOL 通知、数据归档、服务终止'],
        'develop' => ['label' => '开发', 'en' => 'Develop', 'canonical' => 'design', 'objective' => 'IPD 开发阶段：设计/实现/集成', 'duration_days' => 90, 'outputs' => '设计基线、构建、集成'],
        'verify' => ['label' => '验证', 'en' => 'Verify', 'canonical' => 'dvt', 'objective' => 'IPD 验证阶段：系统验证与认证', 'duration_days' => 45, 'outputs' => '验证报告、认证'],
        'launch' => ['label' => '上市', 'en' => 'Launch', 'canonical' => 'mp', 'objective' => 'IPD 上市阶段：量产、发布、服务', 'duration_days' => 60, 'outputs' => '量产、上市、服务'],
        'sustain' => ['label' => '生命周期', 'en' => 'Lifecycle', 'canonical' => 'sustaining', 'objective' => 'IPD 生命周期管理', 'duration_days' => 365, 'outputs' => '生命周期管理'],
        'acquisition' => ['label' => '项目获取/移交', 'en' => 'Acquisition & Handover', 'canonical' => 'rfq', 'objective' => 'ODM 项目获取、RFQ、可行性、Gate 0', 'duration_days' => 7, 'outputs' => '可行性、RFQ、订单/移交'],
        'planning' => ['label' => '项目计划', 'en' => 'Project Planning', 'canonical' => 'plan', 'objective' => 'APQP 计划：BOM/AVL/流程/特殊特性/DFM', 'duration_days' => 7, 'outputs' => '生产路线、BOM/AVL、DFM'],
        'process_design' => ['label' => '过程设计', 'en' => 'Process Design', 'canonical' => 'pvt', 'objective' => '治具/参数/PFMEA/控制计划/SOP', 'duration_days' => 14, 'outputs' => 'PFMEA、控制计划、SOP、治具'],
        'npi_build' => ['label' => 'NPI 构建', 'en' => 'NPI Build', 'canonical' => 'pvt', 'objective' => 'FAI/MSA/数据/NPI Q-run/PPAP', 'duration_days' => 14, 'outputs' => 'FAI、PPAP、Q-run 报告'],
        'ramp' => ['label' => '爬坡量产', 'en' => 'Ramp & MP', 'canonical' => 'mp', 'objective' => '爬坡、问题关闭、量产就绪、持续改进', 'duration_days' => 60, 'outputs' => '爬坡计划、MP 就绪、效率/质量评审'],
        'platform_define' => ['label' => '平台定义', 'en' => 'Platform Define', 'canonical' => 'strategy', 'objective' => '平台路线/目标客户/规格定义', 'duration_days' => 45, 'outputs' => '平台路线、规格、目标 OEM'],
        'reference_design' => ['label' => '参考设计', 'en' => 'Reference Design', 'canonical' => 'design', 'objective' => 'CRB/参考设计/固件/驱动包', 'duration_days' => 90, 'outputs' => '参考设计、CRB、FW/Driver 包'],
        'enabling' => ['label' => 'OEM Enabling', 'en' => 'OEM Enabling', 'canonical' => 'evt', 'objective' => 'OEM 早期平台启用与问题闭环', 'duration_days' => 60, 'outputs' => 'enabling 计划、联合问题库'],
        'validation' => ['label' => '平台验证', 'en' => 'Platform Validation', 'canonical' => 'dvt', 'objective' => '平台级验证/认证/兼容性', 'duration_days' => 45, 'outputs' => '验证报告、认证'],
        'platform_launch' => ['label' => '平台发布', 'en' => 'Platform Launch', 'canonical' => 'mp', 'objective' => '平台发布/OEM 采用/生态认证', 'duration_days' => 30, 'outputs' => '发布、采用清单、认证'],
        'prototype' => ['label' => '原型', 'en' => 'Prototype', 'canonical' => 'design', 'objective' => '快速原型验证 ID/架构/体验', 'duration_days' => 30, 'outputs' => '原型、体验评估、设计冻结准备'],
    ];

    /** 工作流 */
    public const WORKSTREAMS = [
        'product_design' => ['label' => '产品研发', 'owner_role' => 'rd_lead', 'icon' => 'chip', 'description' => 'ID/ME/Power/EE/Layout/EC/BIOS/Driver/SA/OS/FT 设计、验证与冻结', 'kpi' => '设计冻结率、EVT/DVT/PVT 问题关闭率'],
        'supply_chain' => ['label' => '供应链', 'owner_role' => 'supply_lead', 'icon' => 'truck', 'description' => 'AVL、双源、长交期、分配、BOM 齐套、成本、产地/关税、供应商 PPAP', 'kpi' => 'BOM 齐套率、长交期风险、双源覆盖率、PPAP 通过率'],
        'manufacturing' => ['label' => '生产制造', 'owner_role' => 'mfg_lead', 'icon' => 'box', 'description' => 'DFM/DFT、治具/线体/产能、SOP、测试覆盖、Golden Line、良率、爬坡', 'kpi' => 'FPY、良率、产能达成、爬坡周期'],
        'quality' => ['label' => '质量', 'owner_role' => 'qa_lead', 'icon' => 'check', 'description' => '可靠性、AQL/ORT、DPPM、8D、追溯、客诉闭环', 'kpi' => 'DPPM、ORT 通过率、8D 关闭周期'],
        'compliance' => ['label' => '合规认证', 'owner_role' => 'ca_lead', 'icon' => 'file', 'description' => '安规/EMC/无线/能效/环保/平台认证/市场准入', 'kpi' => '认证完成率、缺证阻断数'],
        'commercial' => ['label' => '商务/GTM', 'owner_role' => 'commercial_lead', 'icon' => 'scan', 'description' => 'RFQ 成本、报价/毛利、预测、合同、渠道、上市', 'kpi' => '报价毛利、预测准确率、上市达成'],
        'service' => ['label' => '服务/售后', 'owner_role' => 'service_lead', 'icon' => 'settings', 'description' => '服务 NPI（备件/工具/文档/培训/伙伴）、保修、RMA/DOA、备件年限', 'kpi' => '服务就绪率、备件覆盖率、RMA 周转'],
    ];

    /** 角色 */
    public const ROLES = [
        'portfolio' => '组合/产品企划', 'pm' => '项目经理/PMO', 'rd_lead' => '研发负责人',
        'id' => 'ID 设计', 'me' => 'ME 机构', 'power' => 'Power 电源', 'ee' => 'EE 硬件', 'layout' => 'Layout PCB',
        'ec' => 'EC 嵌入式', 'bios' => 'BIOS', 'driver' => '驱动', 'sa' => 'SA 系统分析', 'os' => 'OS/软件',
        'ft' => 'FT 厂测', 'qa' => 'QA 品质', 'dqa' => 'DQA 设计品质', 'ca' => 'CA 认证',
        'supply_lead' => '供应链负责人', 'mfg_lead' => '制造/NPI 负责人', 'qa_lead' => '质量负责人',
        'ca_lead' => '合规负责人', 'commercial_lead' => '商务负责人', 'service_lead' => '服务负责人',
        'finance' => '财务', 'executive' => '高管/投资决策',
    ];

    /** 检查项：canonical stage => workstream => checks */
    public const CHECKS = [
        'strategy' => [
            'commercial' => [
                ['code' => 'STR-MKT', 'name' => '市场机会与组合定位', 'description' => '细分市场/竞品/价格带/销量与利润目标', 'required' => true, 'role' => 'portfolio', 'evidence' => '市场分析/组合规划'],
                ['code' => 'STR-BIZ', 'name' => '投资与商业论证', 'description' => '投资额、回收期、毛利模型、风险', 'required' => true, 'role' => 'finance', 'evidence' => '商业案例/财务模型'],
            ],
            'product_design' => [
                ['code' => 'STR-PLAT', 'name' => '平台/技术路线选择', 'description' => 'CPU/GPU 平台、参考设计、技术风险', 'required' => true, 'role' => 'rd_lead', 'evidence' => '平台选型报告'],
            ],
            'compliance' => [
                ['code' => 'STR-COMP', 'name' => '目标市场合规扫描', 'description' => '目标国家准入/认证/能效/环保初判', 'required' => true, 'role' => 'ca_lead', 'evidence' => '合规初判清单'],
            ],
            'supply_chain' => [
                ['code' => 'STR-SUP', 'name' => '供应基础与产能初判', 'description' => '关键器件供应、代工产能、长交期', 'required' => false, 'role' => 'supply_lead', 'evidence' => '供应风险初判'],
            ],
        ],
        'rfi' => [
            'product_design' => [
                ['code' => 'RFI-REQ', 'name' => '客户/市场需求包', 'description' => '使用场景、配置、性能/体验/可靠性要求', 'required' => true, 'role' => 'portfolio', 'evidence' => 'RFI 需求文档'],
                ['code' => 'RFI-FEAS', 'name' => '技术可行性', 'description' => '平台/架构/关键器件/热/结构可行性', 'required' => true, 'role' => 'rd_lead', 'evidence' => '可行性评估'],
            ],
            'commercial' => [
                ['code' => 'RFI-COST', 'name' => '目标成本与报价区间', 'description' => '成本模型、目标价、毛利边界', 'required' => true, 'role' => 'commercial_lead', 'evidence' => '目标成本表'],
            ],
            'compliance' => [
                ['code' => 'RFI-COMP', 'name' => '目标市场与认证要求', 'description' => '销售国家/认证/能效/无线', 'required' => true, 'role' => 'ca_lead', 'evidence' => '市场准入清单'],
            ],
            'supply_chain' => [
                ['code' => 'RFI-SUP', 'name' => '关键器件可获得性', 'description' => 'CPU/面板/内存/SSD/电池等供应与交期', 'required' => false, 'role' => 'supply_lead', 'evidence' => '供应评估'],
            ],
        ],
        'rfq' => [
            'supply_chain' => [
                ['code' => 'RFQ-BOM', 'name' => '成本化 BOM', 'description' => '关键器件/替代料/成本/产地', 'required' => true, 'role' => 'supply_lead', 'evidence' => 'Cost BOM'],
                ['code' => 'RFQ-AVL', 'name' => 'AVL 与双源策略', 'description' => '关键料 AVL、双源、长交期待确认', 'required' => true, 'role' => 'supply_lead', 'evidence' => 'AVL/双源清单'],
            ],
            'manufacturing' => [
                ['code' => 'RFQ-DFM', 'name' => 'DFM/DFT 可行性', 'description' => '工艺/测试/治具/产能初判', 'required' => true, 'role' => 'mfg_lead', 'evidence' => 'DFM 报告'],
            ],
            'commercial' => [
                ['code' => 'RFQ-QUOTE', 'name' => '报价与商务条款', 'description' => '报价、MOQ、交期、付款、Incoter', 'required' => true, 'role' => 'commercial_lead', 'evidence' => '报价单/合同草案'],
            ],
        ],
        'concept' => [
            'product_design' => [
                ['code' => 'CON-ID', 'name' => 'ID/CMF 概念', 'description' => '外观/材质/颜色/人机', 'required' => true, 'role' => 'id', 'evidence' => 'ID 渲染/CMF 规范'],
                ['code' => 'CON-ARCH', 'name' => '系统架构与平台采用', 'description' => '主板/散热/电池/结构/接口架构', 'required' => true, 'role' => 'rd_lead', 'evidence' => '架构方案'],
                ['code' => 'CON-PROTO', 'name' => '原型/样机计划', 'description' => '原型目标、数量、保密等级', 'required' => true, 'role' => 'rd_lead', 'evidence' => '原型计划'],
            ],
            'commercial' => [
                ['code' => 'CON-BIZ', 'name' => '商业案例更新', 'description' => '销量/价格/成本/毛利/投资回收', 'required' => true, 'role' => 'commercial_lead', 'evidence' => '商业案例 v2'],
            ],
            'compliance' => [
                ['code' => 'CON-COMP', 'name' => '合规方案', 'description' => '安规/EMC/无线/能效/环保方案', 'required' => true, 'role' => 'ca_lead', 'evidence' => '合规计划'],
            ],
            'manufacturing' => [
                ['code' => 'CON-MFG', 'name' => '可制造性概念评审', 'description' => '工艺路线/产能/自动化可行性', 'required' => false, 'role' => 'mfg_lead', 'evidence' => '制造概念评审'],
            ],
        ],
        'plan' => [
            'product_design' => [
                ['code' => 'PLN-PLAN', 'name' => '项目计划与 WBS', 'description' => '里程碑/资源/依赖/关键路径', 'required' => true, 'role' => 'pm', 'evidence' => '项目计划'],
                ['code' => 'PLN-RES', 'name' => '研发资源与能力', 'description' => '16 职能资源/外部合作/实验室', 'required' => true, 'role' => 'rd_lead', 'evidence' => '资源计划'],
            ],
            'commercial' => [
                ['code' => 'PLN-BUDGET', 'name' => '预算与成本目标', 'description' => '研发/模具/认证/试产预算', 'required' => true, 'role' => 'finance', 'evidence' => '预算表'],
            ],
            'supply_chain' => [
                ['code' => 'PLN-SUP', 'name' => '采购策略与长交期', 'description' => 'AVL/双源/长交期/分配/产地', 'required' => true, 'role' => 'supply_lead', 'evidence' => '采购策略'],
            ],
            'manufacturing' => [
                ['code' => 'PLN-NPI', 'name' => 'NPI 构建计划', 'description' => 'EVT/DVT/PVT 样机数/线体/治具/产能', 'required' => true, 'role' => 'mfg_lead', 'evidence' => 'NPI 计划'],
            ],
            'quality' => [
                ['code' => 'PLN-QA', 'name' => '质量与可靠性计划', 'description' => 'DVT/PVT 测试项、AQL、ORT、DPPM 目标', 'required' => true, 'role' => 'qa_lead', 'evidence' => '质量计划'],
            ],
            'compliance' => [
                ['code' => 'PLN-COMP', 'name' => '认证计划与预算', 'description' => '目标市场认证排期/样品/实验室', 'required' => true, 'role' => 'ca_lead', 'evidence' => '认证计划'],
            ],
            'service' => [
                ['code' => 'PLN-SVC', 'name' => '服务 NPI 计划', 'description' => '备件/工具/文档/培训/伙伴/保修', 'required' => true, 'role' => 'service_lead', 'evidence' => '服务计划'],
            ],
        ],
        'design' => [
            'product_design' => [
                ['code' => 'DSN-ME', 'name' => 'ME 设计冻结', 'description' => '结构/堆叠/散热/铰链/接口', 'required' => true, 'role' => 'me', 'evidence' => 'ME 3D/2D/DFM'],
                ['code' => 'DSN-EE', 'name' => 'EE/Power/Layout 冻结', 'description' => '原理图/PCB/电源/信号完整性', 'required' => true, 'role' => 'ee', 'evidence' => '原理图/PCB/仿真'],
                ['code' => 'DSN-FW', 'name' => 'EC/BIOS/Driver/OS 计划', 'description' => '固件/驱动/OS 镜像/APP 版本计划', 'required' => true, 'role' => 'ec', 'evidence' => 'FW/Driver/OS 计划'],
                ['code' => 'DSN-EBOM', 'name' => 'EBOM 与版本', 'description' => 'EBOM 冻结、替代料、版本', 'required' => true, 'role' => 'ee', 'evidence' => 'EBOM 版本'],
            ],
            'manufacturing' => [
                ['code' => 'DSN-DFM', 'name' => 'DFM/DFT 评审', 'description' => '可制造/可测试/可维修性反馈', 'required' => true, 'role' => 'mfg_lead', 'evidence' => 'DFM/DFT 报告'],
            ],
            'compliance' => [
                ['code' => 'DSN-PRE', 'name' => '合规预扫', 'description' => 'EMC/安规/无线预扫', 'required' => true, 'role' => 'ca_lead', 'evidence' => '预扫报告'],
            ],
        ],
        'evt' => [
            'manufacturing' => [
                ['code' => 'EVT-BUILD', 'name' => 'EVT 样机与线体', 'description' => '样机数量/线体/治具/作业', 'required' => true, 'role' => 'mfg_lead', 'evidence' => 'EVT 构建报告'],
                ['code' => 'EVT-DFM', 'name' => 'DFM 反馈闭环', 'description' => '装配/测试/治具问题关闭', 'required' => false, 'role' => 'mfg_lead', 'evidence' => 'DFM 问题闭环'],
            ],
            'quality' => [
                ['code' => 'EVT-FUNC', 'name' => '功能/热/电验证', 'description' => '功能、热、功耗、稳定性', 'required' => true, 'role' => 'qa_lead', 'evidence' => 'EVT 测试报告'],
                ['code' => 'EVT-ISSUE', 'name' => 'EVT 问题闭环', 'description' => '关键问题关闭/降级', 'required' => true, 'role' => 'rd_lead', 'evidence' => '问题清单'],
            ],
            'compliance' => [
                ['code' => 'EVT-EMC', 'name' => 'EMC/无线预扫', 'description' => '辐射/传导/无线性能', 'required' => true, 'role' => 'ca_lead', 'evidence' => '预扫报告'],
            ],
        ],
        'dvt' => [
            'quality' => [
                ['code' => 'DVT-REL', 'name' => '可靠性/安规/电池', 'description' => '跌落/ hinge/键盘/端口/电池/温升', 'required' => true, 'role' => 'dqa', 'evidence' => 'DVT 可靠性报告'],
                ['code' => 'DVT-SAFE', 'name' => '安规与认证测试', 'description' => 'IEC 62368/EMC/无线/能效', 'required' => true, 'role' => 'ca_lead', 'evidence' => '认证测试报告'],
            ],
            'compliance' => [
                ['code' => 'DVT-CERT', 'name' => '目标市场认证', 'description' => 'CCC/CE/FCC/SRRC/Energy Star 等', 'required' => true, 'role' => 'ca_lead', 'evidence' => '证书/报告'],
            ],
            'supply_chain' => [
                ['code' => 'DVT-MBOM', 'name' => 'MBOM 发布', 'description' => '制造 BOM/替代料/工艺', 'required' => true, 'role' => 'supply_lead', 'evidence' => 'MBOM'],
            ],
            'service' => [
                ['code' => 'DVT-SVC', 'name' => '服务文档与工具', 'description' => '维修手册/拆机/诊断工具', 'required' => true, 'role' => 'service_lead', 'evidence' => '服务文档'],
            ],
            'manufacturing' => [
                ['code' => 'DVT-BUILD', 'name' => 'DVT 样机与工艺准备', 'description' => '产线/治具/测试准备', 'required' => true, 'role' => 'mfg_lead', 'evidence' => 'DVT 构建报告'],
            ],
        ],
        'pvt' => [
            'manufacturing' => [
                ['code' => 'PVT-BUILD', 'name' => '试产与 Golden Line', 'description' => '试产批/线体/治具/SOP', 'required' => true, 'role' => 'mfg_lead', 'evidence' => 'PVT 报告'],
                ['code' => 'PVT-YIELD', 'name' => '良率/FPY 达标', 'description' => '测试覆盖/直通率/不良分析', 'required' => true, 'role' => 'mfg_lead', 'evidence' => '良率报告'],
            ],
            'quality' => [
                ['code' => 'PVT-QA', 'name' => 'PPAP/质量控制计划', 'description' => 'PPAP、控制计划、AQL、ORT', 'required' => true, 'role' => 'qa_lead', 'evidence' => 'PPAP/控制计划'],
            ],
            'compliance' => [
                ['code' => 'PVT-CERT', 'name' => '认证完成', 'description' => '认证 PASS/证书/报告', 'required' => true, 'role' => 'ca_lead', 'evidence' => '认证 PASS'],
            ],
            'service' => [
                ['code' => 'PVT-SVC', 'name' => '服务就绪', 'description' => '备件/工具/文档/培训/伙伴', 'required' => true, 'role' => 'service_lead', 'evidence' => '服务就绪清单'],
            ],
            'supply_chain' => [
                ['code' => 'PVT-SUP', 'name' => '物料齐套与产能', 'description' => '量产料齐套/产能/双源', 'required' => true, 'role' => 'supply_lead', 'evidence' => '齐套/产能报告'],
            ],
        ],
        'mp' => [
            'manufacturing' => [
                ['code' => 'MP-RAMP', 'name' => '爬坡计划与产能', 'description' => '爬坡曲线/线体/人力/交付', 'required' => true, 'role' => 'mfg_lead', 'evidence' => '爬坡计划'],
            ],
            'supply_chain' => [
                ['code' => 'MP-INV', 'name' => '库存与交付', 'description' => '成品/关键料库存/交付承诺', 'required' => true, 'role' => 'supply_lead', 'evidence' => '库存/交付计划'],
            ],
            'commercial' => [
                ['code' => 'MP-GTM', 'name' => 'GTM/渠道/价格', 'description' => '上市计划/渠道/价格/促销', 'required' => true, 'role' => 'commercial_lead', 'evidence' => 'GTM 计划'],
                ['code' => 'MP-COST', 'name' => '成本释放与毛利', 'description' => '成本 final/BOM 降本/毛利', 'required' => true, 'role' => 'finance', 'evidence' => '成本释放报告'],
            ],
            'service' => [
                ['code' => 'MP-SVC', 'name' => '服务上线', 'description' => '服务伙伴/备件/热线/保修', 'required' => true, 'role' => 'service_lead', 'evidence' => '服务上线确认'],
            ],
            'compliance' => [
                ['code' => 'MP-CERT', 'name' => '上市认证 PASS', 'description' => '目标市场全部认证完成', 'required' => true, 'role' => 'ca_lead', 'evidence' => '认证 PASS 清单'],
            ],
            'quality' => [
                ['code' => 'MP-QA', 'name' => '质量目标与追溯', 'description' => 'DPPM/FPY/追溯/客诉闭环', 'required' => true, 'role' => 'qa_lead', 'evidence' => '质量目标/追溯方案'],
            ],
        ],
        'sustaining' => [
            'quality' => [
                ['code' => 'SUS-QA', 'name' => '质量监控与 8D', 'description' => 'DPPM/客诉/8D/ORT', 'required' => true, 'role' => 'qa_lead', 'evidence' => '质量月报'],
                ['code' => 'SUS-ECN', 'name' => '变更控制（ECN）', 'description' => 'ECR/ECO/ECN 影响与批准', 'required' => true, 'role' => 'qa_lead', 'evidence' => 'ECN 记录'],
            ],
            'commercial' => [
                ['code' => 'SUS-COST', 'name' => '降本与价格维护', 'description' => '降本/价格/毛利', 'required' => false, 'role' => 'commercial_lead', 'evidence' => '降本报告'],
            ],
            'supply_chain' => [
                ['code' => 'SUS-SUP', 'name' => '供应连续性', 'description' => 'EOL 预警/替代料/分配', 'required' => true, 'role' => 'supply_lead', 'evidence' => '供应连续性报告'],
            ],
            'service' => [
                ['code' => 'SUS-SVC', 'name' => '现场质量与服务反馈', 'description' => 'RMA/DOA/备件/客户满意度', 'required' => true, 'role' => 'service_lead', 'evidence' => '服务月报'],
            ],
        ],
        'eol' => [
            'supply_chain' => [
                ['code' => 'EOL-LTS', 'name' => '最后采购（LTS）', 'description' => '关键料 LTS/库存/替代', 'required' => true, 'role' => 'supply_lead', 'evidence' => 'LTS 计划'],
            ],
            'service' => [
                ['code' => 'EOL-SPARE', 'name' => '备件与服务期限', 'description' => '备件库存/服务年限/公告', 'required' => true, 'role' => 'service_lead', 'evidence' => '备件计划'],
            ],
            'commercial' => [
                ['code' => 'EOL-GTM', 'name' => '退市通知与渠道', 'description' => '客户/渠道/合同通知', 'required' => true, 'role' => 'commercial_lead', 'evidence' => 'EOL 通知'],
            ],
            'product_design' => [
                ['code' => 'EOL-DATA', 'name' => '数据归档', 'description' => '设计/BOM/认证/测试数据归档', 'required' => true, 'role' => 'rd_lead', 'evidence' => '归档记录'],
            ],
        ],
    ];

    /** 任务模板：canonical stage => tasks */
    public const TASKS = [
        'strategy' => [
            ['code' => 'TSK-STR-1', 'title' => '市场与竞品分析', 'workstream' => 'commercial', 'role' => 'portfolio', 'priority' => 'high', 'offset_days' => 0],
            ['code' => 'TSK-STR-2', 'title' => '平台与技术路线评估', 'workstream' => 'product_design', 'role' => 'rd_lead', 'priority' => 'high', 'offset_days' => 7],
        ],
        'rfi' => [
            ['code' => 'TSK-RFI-1', 'title' => '客户需求包整理', 'workstream' => 'product_design', 'role' => 'portfolio', 'priority' => 'high', 'offset_days' => 0],
            ['code' => 'TSK-RFI-2', 'title' => '目标成本测算', 'workstream' => 'commercial', 'role' => 'commercial_lead', 'priority' => 'normal', 'offset_days' => 5],
            ['code' => 'TSK-RFI-3', 'title' => '关键器件可获得性评估', 'workstream' => 'supply_chain', 'role' => 'supply_lead', 'priority' => 'normal', 'offset_days' => 7],
        ],
        'rfq' => [
            ['code' => 'TSK-RFQ-1', 'title' => '成本化 BOM 与 AVL', 'workstream' => 'supply_chain', 'role' => 'supply_lead', 'priority' => 'high', 'offset_days' => 0],
            ['code' => 'TSK-RFQ-2', 'title' => 'DFM/DFT 预评审', 'workstream' => 'manufacturing', 'role' => 'mfg_lead', 'priority' => 'high', 'offset_days' => 3],
            ['code' => 'TSK-RFQ-3', 'title' => '报价与商务条款', 'workstream' => 'commercial', 'role' => 'commercial_lead', 'priority' => 'high', 'offset_days' => 7],
        ],
        'concept' => [
            ['code' => 'TSK-CON-1', 'title' => 'ID/CMF 方案', 'workstream' => 'product_design', 'role' => 'id', 'priority' => 'high', 'offset_days' => 0],
            ['code' => 'TSK-CON-2', 'title' => '系统架构与平台采用评审', 'workstream' => 'product_design', 'role' => 'rd_lead', 'priority' => 'high', 'offset_days' => 5],
            ['code' => 'TSK-CON-3', 'title' => '原型制作', 'workstream' => 'manufacturing', 'role' => 'mfg_lead', 'priority' => 'normal', 'offset_days' => 14],
        ],
        'plan' => [
            ['code' => 'TSK-PLN-1', 'title' => '项目计划与预算', 'workstream' => 'commercial', 'role' => 'pm', 'priority' => 'high', 'offset_days' => 0],
            ['code' => 'TSK-PLN-2', 'title' => 'NPI 构建计划', 'workstream' => 'manufacturing', 'role' => 'mfg_lead', 'priority' => 'high', 'offset_days' => 3],
            ['code' => 'TSK-PLN-3', 'title' => '认证与服务计划', 'workstream' => 'compliance', 'role' => 'ca_lead', 'priority' => 'normal', 'offset_days' => 5],
        ],
        'design' => [
            ['code' => 'TSK-DSN-1', 'title' => 'ME/EE/Power/Layout 设计冻结', 'workstream' => 'product_design', 'role' => 'rd_lead', 'priority' => 'critical', 'offset_days' => 0],
            ['code' => 'TSK-DSN-2', 'title' => 'EBOM 与 DFM 评审', 'workstream' => 'supply_chain', 'role' => 'ee', 'priority' => 'high', 'offset_days' => 10],
            ['code' => 'TSK-DSN-3', 'title' => '合规预扫', 'workstream' => 'compliance', 'role' => 'ca_lead', 'priority' => 'high', 'offset_days' => 15],
        ],
        'evt' => [
            ['code' => 'TSK-EVT-1', 'title' => 'EVT 样机验证', 'workstream' => 'quality', 'role' => 'qa_lead', 'priority' => 'critical', 'offset_days' => 0],
            ['code' => 'TSK-EVT-2', 'title' => 'EVT 问题关闭', 'workstream' => 'product_design', 'role' => 'rd_lead', 'priority' => 'high', 'offset_days' => 7],
        ],
        'dvt' => [
            ['code' => 'TSK-DVT-1', 'title' => 'DVT 可靠性/认证测试', 'workstream' => 'quality', 'role' => 'dqa', 'priority' => 'critical', 'offset_days' => 0],
            ['code' => 'TSK-DVT-2', 'title' => 'MBOM 与服务文档', 'workstream' => 'supply_chain', 'role' => 'supply_lead', 'priority' => 'high', 'offset_days' => 10],
        ],
        'pvt' => [
            ['code' => 'TSK-PVT-1', 'title' => '试产与良率提升', 'workstream' => 'manufacturing', 'role' => 'mfg_lead', 'priority' => 'critical', 'offset_days' => 0],
            ['code' => 'TSK-PVT-2', 'title' => 'PPAP 与服务就绪', 'workstream' => 'quality', 'role' => 'qa_lead', 'priority' => 'high', 'offset_days' => 7],
        ],
        'mp' => [
            ['code' => 'TSK-MP-1', 'title' => '爬坡与交付', 'workstream' => 'manufacturing', 'role' => 'mfg_lead', 'priority' => 'critical', 'offset_days' => 0],
            ['code' => 'TSK-MP-2', 'title' => '上市与渠道', 'workstream' => 'commercial', 'role' => 'commercial_lead', 'priority' => 'high', 'offset_days' => 0],
        ],
        'sustaining' => [
            ['code' => 'TSK-SUS-1', 'title' => '质量与客诉监控', 'workstream' => 'quality', 'role' => 'qa_lead', 'priority' => 'normal', 'offset_days' => 0],
            ['code' => 'TSK-SUS-2', 'title' => '供应连续性评估', 'workstream' => 'supply_chain', 'role' => 'supply_lead', 'priority' => 'normal', 'offset_days' => 30],
        ],
        'eol' => [
            ['code' => 'TSK-EOL-1', 'title' => 'LTS 与备件计划', 'workstream' => 'service', 'role' => 'service_lead', 'priority' => 'high', 'offset_days' => 0],
            ['code' => 'TSK-EOL-2', 'title' => '退市通知与数据归档', 'workstream' => 'commercial', 'role' => 'commercial_lead', 'priority' => 'normal', 'offset_days' => 15],
        ],
    ];

    /** 合规矩阵：市场 => 认证项 */
    public const COMPLIANCE = [
        'CN' => [
            ['code' => 'CCC', 'name' => '中国强制性产品认证', 'blocking' => true, 'category' => '安规/EMC'],
            ['code' => 'SRRC', 'name' => '无线电型号核准', 'blocking' => true, 'category' => '无线'],
            ['code' => 'CEC', 'name' => '中国能效标识', 'blocking' => true, 'category' => '能效'],
            ['code' => 'CEL', 'name' => '中国环境标志', 'blocking' => false, 'category' => '环保'],
        ],
        'US' => [
            ['code' => 'FCC', 'name' => 'FCC Part 15', 'blocking' => true, 'category' => 'EMC/无线'],
            ['code' => 'UL', 'name' => 'UL 62368-1', 'blocking' => true, 'category' => '安规'],
            ['code' => 'ENERGY-STAR', 'name' => 'Energy Star', 'blocking' => false, 'category' => '能效'],
            ['code' => 'EPEAT', 'name' => 'EPEAT', 'blocking' => false, 'category' => '环保'],
        ],
        'EU' => [
            ['code' => 'CE', 'name' => 'CE（EMC/LVD/RED）', 'blocking' => true, 'category' => '安规/EMC/无线'],
            ['code' => 'ROHS', 'name' => 'RoHS', 'blocking' => true, 'category' => '环保'],
            ['code' => 'REACH', 'name' => 'REACH', 'blocking' => true, 'category' => '环保'],
            ['code' => 'WEEE', 'name' => 'WEEE', 'blocking' => true, 'category' => '环保'],
            ['code' => 'ENERGY', 'name' => 'EU Energy Label', 'blocking' => true, 'category' => '能效'],
        ],
        'JP' => [
            ['code' => 'PSE', 'name' => 'PSE', 'blocking' => true, 'category' => '安规'],
            ['code' => 'VCCI', 'name' => 'VCCI', 'blocking' => true, 'category' => 'EMC'],
            ['code' => 'JATE', 'name' => 'JATE', 'blocking' => true, 'category' => '无线'],
        ],
        'KR' => [
            ['code' => 'KC', 'name' => 'KC 认证', 'blocking' => true, 'category' => '安规/EMC'],
            ['code' => 'MEPS', 'name' => '能效等级', 'blocking' => true, 'category' => '能效'],
        ],
        'IN' => [
            ['code' => 'BIS', 'name' => 'BIS', 'blocking' => true, 'category' => '安规'],
            ['code' => 'WPC', 'name' => 'WPC 无线', 'blocking' => true, 'category' => '无线'],
            ['code' => 'BEE', 'name' => 'BEE 能效', 'blocking' => false, 'category' => '能效'],
        ],
        'BR' => [
            ['code' => 'ANATEL', 'name' => 'ANATEL', 'blocking' => true, 'category' => '无线'],
            ['code' => 'INMETRO', 'name' => 'INMETRO', 'blocking' => true, 'category' => '安规'],
        ],
        'AU' => [
            ['code' => 'RCM', 'name' => 'RCM', 'blocking' => true, 'category' => '安规/EMC'],
            ['code' => 'MEPS-AU', 'name' => 'MEPS', 'blocking' => true, 'category' => '能效'],
        ],
    ];

    /** 平台认证（可选） */
    public const PLATFORM_CERTS = [
        ['code' => 'WHCP', 'name' => 'Microsoft Windows Hardware Compatibility', 'vendor' => 'Microsoft', 'blocking' => false],
        ['code' => 'INTEL-EVO', 'name' => 'Intel Evo', 'vendor' => 'Intel', 'blocking' => false],
        ['code' => 'AMD-ADVANTAGE', 'name' => 'AMD Advantage', 'vendor' => 'AMD', 'blocking' => false],
        ['code' => 'THUNDERBOLT', 'name' => 'Thunderbolt', 'vendor' => 'Intel', 'blocking' => false],
        ['code' => 'USB-IF', 'name' => 'USB-IF', 'vendor' => 'USB-IF', 'blocking' => false],
        ['code' => 'PCI-SIG', 'name' => 'PCI-SIG', 'vendor' => 'PCI-SIG', 'blocking' => false],
    ];

    /** @return array<string,mixed> */
    public static function profile(string $code): array
    {
        if (!isset(self::PROFILES[$code])) {
            throw new InvalidArgumentException('公司画像不存在: ' . $code);
        }
        return self::PROFILES[$code];
    }

    /** @return array<string,mixed> */
    public static function lifecycle(string $code): array
    {
        if (!isset(self::LIFECYCLE_MODELS[$code])) {
            throw new InvalidArgumentException('生命周期模型不存在: ' . $code);
        }
        return self::LIFECYCLE_MODELS[$code];
    }

    /** @return list<string> */
    public static function stagesForProfile(string $profileCode): array
    {
        return self::lifecycle(self::profile($profileCode)['lifecycle_model'])['stages'];
    }

    /** @return array<string,mixed> */
    public static function stage(string $stageCode): array
    {
        if (!isset(self::STAGES[$stageCode])) {
            throw new InvalidArgumentException('阶段不存在: ' . $stageCode);
        }
        return self::STAGES[$stageCode] + ['code' => $stageCode];
    }

    /** @return list<array<string,mixed>> */
    public static function checksFor(string $profileCode, string $stageCode): array
    {
        $canonical = self::STAGES[$stageCode]['canonical'] ?? null;
        if ($canonical === null || !isset(self::CHECKS[$canonical])) {
            return [];
        }
        $out = [];
        foreach (self::CHECKS[$canonical] as $workstream => $checks) {
            foreach ($checks as $check) {
                $out[] = $check + ['stage' => $stageCode, 'canonical_stage' => $canonical, 'workstream' => $workstream];
            }
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public static function tasksFor(string $profileCode, string $stageCode): array
    {
        $canonical = self::STAGES[$stageCode]['canonical'] ?? null;
        if ($canonical === null || !isset(self::TASKS[$canonical])) {
            return [];
        }
        return array_map(static fn (array $task): array => $task + ['stage' => $stageCode, 'canonical_stage' => $canonical], self::TASKS[$canonical]);
    }

    /** @return array<string,list<array<string,mixed>>> */
    public static function complianceForMarkets(array $markets): array
    {
        $out = [];
        foreach ($markets as $market) {
            $market = strtoupper(trim((string) $market));
            if (isset(self::COMPLIANCE[$market])) {
                $out[$market] = self::COMPLIANCE[$market];
            }
        }
        return $out;
    }

    /** @return array<string,string> */
    public static function profileOptions(): array
    {
        $out = [];
        foreach (self::PROFILES as $code => $profile) {
            $out[$code] = $profile['label'];
        }
        return $out;
    }

    /** @return array<string,string> */
    public static function lifecycleOptions(): array
    {
        $out = [];
        foreach (self::LIFECYCLE_MODELS as $code => $model) {
            $out[$code] = $model['label'];
        }
        return $out;
    }

    /** @return array<string,string> */
    public static function workstreamOptions(): array
    {
        $out = [];
        foreach (self::WORKSTREAMS as $code => $ws) {
            $out[$code] = $ws['label'];
        }
        return $out;
    }

    /** @return array<string,string> */
    public static function roleOptions(): array
    {
        return self::ROLES;
    }

    public static function profileFromTemplate(string $templateCode, ?string $baseProfile = null): string
    {
        $profile = $baseProfile ?? preg_replace('/^tpl[-_]?/', '', $templateCode);
        return isset(self::PROFILES[$profile]) ? $profile : 'generic-global';
    }

    public static function stageLabel(string $stageCode): string
    {
        return self::STAGES[$stageCode]['label'] ?? $stageCode;
    }

    public static function workstreamLabel(string $workstream): string
    {
        return self::WORKSTREAMS[$workstream]['label'] ?? $workstream;
    }

    public static function roleLabel(string $role): string
    {
        return self::ROLES[$role] ?? $role;
    }

    public static function allChecksForProfile(string $profileCode): array
    {
        $out = [];
        foreach (self::stagesForProfile($profileCode) as $stage) {
            foreach (self::checksFor($profileCode, $stage) as $check) {
                $out[] = $check;
            }
        }
        return $out;
    }
}
