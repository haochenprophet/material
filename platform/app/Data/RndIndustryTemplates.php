<?php
declare(strict_types=1);

/**
 * 企业级研发管理系统 · 行业与职能模板（纯常量/纯数组，无 IO）。
 *
 * 覆盖四大行业：笔记本电脑 / 手机 / 汽车电子 / 家用电器；
 * 覆盖全生命周期：RFI → RFQ → KO → EVT → DVT → PVT → MVT → MP → EOL；
 * 覆盖 16 个研发职能：ID/ME/Power/EE/Layout/EC/BIOS/Driver/SA/OS/FT/PM/QA/DQA/CA/SRD。
 *
 * 用途：
 *   - RndProgramEngine：阶段门/职能矩阵/交付物就绪度判断；
 *   - PdoRndProgramRepository：创建程序时按模板批量种入阶段、职能、交付物；
 *   - 页面：展示行业/阶段/职能中文标签与默认交付物。
 */
final class RndIndustryTemplates
{
    /** @var array<string,string> 行业代码 => 中文名 */
    public const INDUSTRIES = [
        'laptop' => '笔记本电脑',
        'phone' => '手机',
        'automotive' => '汽车电子',
        'appliance' => '家用电器',
    ];

    /** @var array<string,list<string>> 行业 => 产品形态 */
    public const PRODUCT_TYPES = [
        'laptop' => ['notebook', 'ultrabook', 'gaming_notebook', 'chromebook', '2in1'],
        'phone' => ['smartphone', 'foldable', 'feature_phone'],
        'automotive' => ['adas_controller', 'infotainment', 'bms', 'telematics', 'sensor_module'],
        'appliance' => ['air_conditioner', 'refrigerator', 'washing_machine', 'kitchen_appliance', 'small_appliance'],
    ];

    /** @var list<string> 九个研发阶段（顺序即门禁顺序） */
    public const PHASES = ['rfi', 'rfq', 'ko', 'evt', 'dvt', 'pvt', 'mvt', 'mp', 'eol'];
    /** 9 阶段计划基线偏移（天，末值=总工期）；用于新建程序按模板权重分摊计划日期。 */
    public const PHASE_PLAN_OFFSETS = [0, 18, 40, 70, 105, 145, 185, 230, 300, 420];

    /** @var array<string,string> */
    public const PHASE_LABELS = [
        'rfi' => 'RFI 需求意向',
        'rfq' => 'RFQ 询价报价',
        'ko' => 'KO 立项',
        'evt' => 'EVT 工程验证',
        'dvt' => 'DVT 设计验证',
        'pvt' => 'PVT 生产验证',
        'mvt' => 'MVT 量产验证',
        'mp' => 'MP 量产',
        'eol' => 'EOL 生命周期终止',
    ];

    /** @var array<string,string> */
    public const PHASE_OBJECTIVES = [
        'rfi' => '收集客户/市场需求，形成产品机会与初步可行性',
        'rfq' => '形成报价包、成本模型与认证路径，支撑商务决策',
        'ko' => '立项决策、资源承诺、RACI 与里程碑基线',
        'evt' => '工程原型开发与跨职能工程验证',
        'dvt' => '设计冻结、设计验证与认证预测试',
        'pvt' => '试产、产线工具与工艺验证',
        'mvt' => '小批量市场验证、品质与认证收口',
        'mp' => '量产爬坡、发布与首批质量确认',
        'eol' => '停产、最后采购、服务与资料归档',
    ];

    /** @var array<string,array<string,string>> 行业对阶段名称的本地化（如汽车行业 A/B/C 样） */
    public const INDUSTRY_PHASE_LABELS = [
        'automotive' => [
            'evt' => 'EVT/A 样',
            'dvt' => 'DVT/B 样',
            'pvt' => 'PVT/C 样',
            'mvt' => 'MVT 小批量',
        ],
    ];

    /** @var list<string> 16 个研发职能（顺序固定） */
    public const DISCIPLINES = [
        'id', 'me', 'power', 'ee', 'layout', 'ec', 'bios', 'driver',
        'sa', 'os', 'ft', 'pm', 'qa', 'dqa', 'ca', 'srd',
    ];

    /** @var array<string,string> */
    public const DISCIPLINE_LABELS = [
        'id' => 'ID 外观设计',
        'me' => 'ME 机构设计',
        'power' => 'Power 电源设计',
        'ee' => 'EE 原理图设计',
        'layout' => 'Layout PCB 设计',
        'ec' => 'EC 嵌入式开发',
        'bios' => 'BIOS 开发',
        'driver' => 'Driver 驱动开发',
        'sa' => 'SA 系统分析',
        'os' => 'OS 系统镜像',
        'ft' => 'FT 产线测试工具',
        'pm' => 'PM 项目管理',
        'qa' => 'QA 品质测试',
        'dqa' => 'DQA 设计品质',
        'ca' => 'CA 认证',
        'srd' => 'SRD 服务研发',
    ];

    /** @var array<string,string> 职能职责（用于职能矩阵/看板） */
    public const DISCIPLINE_ROLES = [
        'id' => '产品形态、CMF、人机交互与外观签样',
        'me' => '结构设计、模具、装配与可靠性结构',
        'power' => '电源架构、电池/充电、能效与安全',
        'ee' => '电子原理图、器件选型、信号完整性与平台适配',
        'layout' => 'PCB 布局布线、EMC、电源完整性与 DFM',
        'ec' => '嵌入式固件、EC 控制器、传感器与接口',
        'bios' => 'BIOS/UEFI、启动链、平台初始化与安全启动',
        'driver' => '外设驱动、OS 适配、兼容性矩阵',
        'sa' => '系统架构、需求分析、接口与功能安全',
        'os' => '系统镜像、preload、恢复分区与工厂烧录',
        'ft' => '工厂产线测试工具、测试流程与自动化',
        'pm' => '计划、风险、资源、跨职能协同与交付',
        'qa' => '测试策略、可靠性、量产质量与质量报告',
        'dqa' => '设计品质评审、品质门禁与签核',
        'ca' => '法规/安规/EMC/行业认证与证书归档',
        'srd' => '可维修性、服务工具、备件与服务就绪',
    ];

    /** @var array<string,list<string>> 阶段 -> 参与的研发职能 */
    public const PHASE_DISCIPLINES = [
        'rfi' => ['pm', 'sa', 'id', 'ee', 'power', 'me', 'qa', 'ca', 'srd'],
        'rfq' => ['pm', 'sa', 'ee', 'power', 'me', 'layout', 'ca', 'srd'],
        'ko' => ['id', 'me', 'power', 'ee', 'layout', 'ec', 'bios', 'driver', 'sa', 'os', 'ft', 'pm', 'qa', 'dqa', 'ca', 'srd'],
        'evt' => ['id', 'me', 'power', 'ee', 'layout', 'ec', 'bios', 'driver', 'os', 'ft', 'pm', 'qa', 'dqa'],
        'dvt' => ['id', 'me', 'power', 'ee', 'layout', 'ec', 'bios', 'driver', 'sa', 'os', 'ft', 'pm', 'qa', 'dqa', 'ca'],
        'pvt' => ['pm', 'me', 'power', 'ee', 'ec', 'bios', 'driver', 'os', 'ft', 'qa', 'dqa', 'ca', 'srd'],
        'mvt' => ['pm', 'qa', 'dqa', 'ca', 'ft', 'srd'],
        'mp' => ['pm', 'qa', 'ca', 'srd'],
        'eol' => ['pm', 'qa', 'srd'],
    ];

    /** @var array<string,string> 交付物类型 */
    public const DELIVERABLE_TYPES = [
        'doc' => '文档',
        'cad' => '图纸/模型',
        'test' => '测试报告',
        'cert' => '认证证书',
        'tool' => '工具/脚本',
        'image' => '镜像/固件',
    ];

    /** @var array<string,list<array{discipline:string,name:string,type:string,required:bool}>> 通用模板 */
    private const BASE_DELIVERABLES = [
        'rfi' => [
            ['discipline' => 'pm', 'name' => '项目意向书与商业机会评估', 'type' => 'doc', 'required' => true],
            ['discipline' => 'sa', 'name' => '产品需求规格书初稿', 'type' => 'doc', 'required' => true],
            ['discipline' => 'id', 'name' => '概念草图与形态提案', 'type' => 'doc', 'required' => false],
            ['discipline' => 'ee', 'name' => '电子平台可行性评估', 'type' => 'doc', 'required' => false],
            ['discipline' => 'power', 'name' => '电源方案可行性评估', 'type' => 'doc', 'required' => false],
            ['discipline' => 'qa', 'name' => '测试与认证需求清单', 'type' => 'doc', 'required' => false],
            ['discipline' => 'ca', 'name' => '法规与认证初筛清单', 'type' => 'doc', 'required' => true],
            ['discipline' => 'srd', 'name' => '服务与可维修性初步需求', 'type' => 'doc', 'required' => false],
        ],
        'rfq' => [
            ['discipline' => 'pm', 'name' => 'RFQ 报价包与成本模型', 'type' => 'doc', 'required' => true],
            ['discipline' => 'sa', 'name' => 'BOM 框架与关键器件清单', 'type' => 'doc', 'required' => true],
            ['discipline' => 'ee', 'name' => '电子方案报价与工艺可行性', 'type' => 'doc', 'required' => true],
            ['discipline' => 'power', 'name' => '电源方案报价与能效评估', 'type' => 'doc', 'required' => false],
            ['discipline' => 'me', 'name' => '结构方案报价与模具周期', 'type' => 'doc', 'required' => false],
            ['discipline' => 'layout', 'name' => 'PCB 层数与叠层报价方案', 'type' => 'doc', 'required' => false],
            ['discipline' => 'ca', 'name' => '认证路径、周期与预算', 'type' => 'doc', 'required' => true],
            ['discipline' => 'srd', 'name' => '服务成本与备件报价输入', 'type' => 'doc', 'required' => false],
        ],
        'ko' => [
            ['discipline' => 'pm', 'name' => '立项报告与项目计划', 'type' => 'doc', 'required' => true],
            ['discipline' => 'pm', 'name' => 'RACI 与里程碑基线', 'type' => 'doc', 'required' => true],
            ['discipline' => 'sa', 'name' => '系统架构与接口定义', 'type' => 'doc', 'required' => true],
            ['discipline' => 'qa', 'name' => '品质目标与测试策略', 'type' => 'doc', 'required' => true],
            ['discipline' => 'dqa', 'name' => '设计品质计划', 'type' => 'doc', 'required' => true],
            ['discipline' => 'srd', 'name' => '服务策略与可维修性目标', 'type' => 'doc', 'required' => true],
            ['discipline' => 'id', 'name' => 'ID 设计计划与 CMF 方向', 'type' => 'doc', 'required' => false],
        ],
        'evt' => [
            ['discipline' => 'id', 'name' => 'EVT 外观模型与 CMF 方案', 'type' => 'doc', 'required' => true],
            ['discipline' => 'me', 'name' => 'EVT 结构件图纸与装配说明', 'type' => 'cad', 'required' => true],
            ['discipline' => 'ee', 'name' => 'EVT 原理图与 PCB 初版', 'type' => 'cad', 'required' => true],
            ['discipline' => 'power', 'name' => 'EVT 电源方案与测试记录', 'type' => 'doc', 'required' => true],
            ['discipline' => 'ec', 'name' => 'EC 固件 EVT 版本', 'type' => 'image', 'required' => true],
            ['discipline' => 'bios', 'name' => 'BIOS EVT 版本', 'type' => 'image', 'required' => true],
            ['discipline' => 'driver', 'name' => '驱动 EVT 版本', 'type' => 'image', 'required' => false],
            ['discipline' => 'os', 'name' => 'OS 镜像 EVT 版本', 'type' => 'image', 'required' => false],
            ['discipline' => 'ft', 'name' => 'FT 测试工具原型', 'type' => 'tool', 'required' => false],
            ['discipline' => 'qa', 'name' => 'EVT 测试报告', 'type' => 'test', 'required' => true],
            ['discipline' => 'dqa', 'name' => 'EVT 设计评审纪要', 'type' => 'doc', 'required' => true],
        ],
        'dvt' => [
            ['discipline' => 'id', 'name' => 'DVT 外观确认与 DFM 评审', 'type' => 'doc', 'required' => true],
            ['discipline' => 'me', 'name' => 'DVT 模具与结构验证报告', 'type' => 'cad', 'required' => true],
            ['discipline' => 'ee', 'name' => 'DVT 原理图与 PCB 设计冻结', 'type' => 'cad', 'required' => true],
            ['discipline' => 'power', 'name' => '电源 DVT 验证报告', 'type' => 'test', 'required' => true],
            ['discipline' => 'ec', 'name' => 'EC/固件设计冻结版本', 'type' => 'image', 'required' => true],
            ['discipline' => 'bios', 'name' => 'BIOS 设计冻结版本', 'type' => 'image', 'required' => true],
            ['discipline' => 'driver', 'name' => '驱动兼容性矩阵', 'type' => 'doc', 'required' => false],
            ['discipline' => 'sa', 'name' => '系统验收标准', 'type' => 'doc', 'required' => false],
            ['discipline' => 'os', 'name' => 'OS 镜像 DVT 版本与恢复方案', 'type' => 'image', 'required' => true],
            ['discipline' => 'ft', 'name' => 'FT 工具 DVT 版本', 'type' => 'tool', 'required' => true],
            ['discipline' => 'qa', 'name' => 'DVT 测试报告', 'type' => 'test', 'required' => true],
            ['discipline' => 'dqa', 'name' => 'DVT 设计品质评审', 'type' => 'doc', 'required' => true],
            ['discipline' => 'ca', 'name' => '认证预测试报告', 'type' => 'test', 'required' => true],
        ],
        'pvt' => [
            ['discipline' => 'pm', 'name' => '试产计划与产能爬坡计划', 'type' => 'doc', 'required' => true],
            ['discipline' => 'me', 'name' => 'PVT 结构工艺问题闭环', 'type' => 'doc', 'required' => true],
            ['discipline' => 'ee', 'name' => 'PVT 电子工艺问题闭环', 'type' => 'doc', 'required' => false],
            ['discipline' => 'ec', 'name' => '量产固件版本', 'type' => 'image', 'required' => true],
            ['discipline' => 'bios', 'name' => '量产 BIOS 版本', 'type' => 'image', 'required' => true],
            ['discipline' => 'driver', 'name' => '量产驱动版本', 'type' => 'image', 'required' => true],
            ['discipline' => 'os', 'name' => '量产 OS 镜像与烧录方案', 'type' => 'image', 'required' => true],
            ['discipline' => 'ft', 'name' => '产线测试工具正式版', 'type' => 'tool', 'required' => true],
            ['discipline' => 'qa', 'name' => 'PVT 测试报告与良率分析', 'type' => 'test', 'required' => true],
            ['discipline' => 'dqa', 'name' => 'PVT 品质签核', 'type' => 'doc', 'required' => true],
            ['discipline' => 'ca', 'name' => '认证测试报告', 'type' => 'test', 'required' => true],
            ['discipline' => 'srd', 'name' => '服务培训与备件计划', 'type' => 'doc', 'required' => true],
        ],
        'mvt' => [
            ['discipline' => 'pm', 'name' => 'MVT 总结与量产评审报告', 'type' => 'doc', 'required' => true],
            ['discipline' => 'qa', 'name' => 'MVT 质量报告与现场问题闭环', 'type' => 'test', 'required' => true],
            ['discipline' => 'dqa', 'name' => 'MVT 品质签核', 'type' => 'doc', 'required' => true],
            ['discipline' => 'ca', 'name' => '认证证书与合规归档', 'type' => 'cert', 'required' => true],
            ['discipline' => 'ft', 'name' => '产线测试工具验收报告', 'type' => 'tool', 'required' => false],
            ['discipline' => 'srd', 'name' => '服务就绪确认', 'type' => 'doc', 'required' => true],
        ],
        'mp' => [
            ['discipline' => 'pm', 'name' => 'MP 发布决议与量产基线', 'type' => 'doc', 'required' => true],
            ['discipline' => 'qa', 'name' => '首批量产质量报告', 'type' => 'test', 'required' => true],
            ['discipline' => 'ca', 'name' => '认证清单归档与年审计划', 'type' => 'cert', 'required' => true],
            ['discipline' => 'srd', 'name' => '服务发布与备件就绪', 'type' => 'doc', 'required' => false],
        ],
        'eol' => [
            ['discipline' => 'pm', 'name' => 'EOL 计划与最后采购（LTB）决策', 'type' => 'doc', 'required' => true],
            ['discipline' => 'srd', 'name' => '服务终止与备件保障计划', 'type' => 'doc', 'required' => true],
            ['discipline' => 'qa', 'name' => '库存与质量收尾报告', 'type' => 'doc', 'required' => false],
        ],
    ];

    /** @var array<string,array<string,list<array{discipline:string,name:string,type:string,required:bool}>>> 行业增量模板 */
    private const INDUSTRY_DELIVERABLES = [
        'laptop' => [
            'dvt' => [
                ['discipline' => 'ee', 'name' => 'CPU/芯片组平台兼容性验证报告', 'type' => 'test', 'required' => true],
                ['discipline' => 'power', 'name' => '电池与充电安全测试报告', 'type' => 'test', 'required' => true],
                ['discipline' => 'me', 'name' => '键盘/触控板手感与寿命验证', 'type' => 'test', 'required' => false],
                ['discipline' => 'ca', 'name' => '能源之星/EPEAT 认证计划', 'type' => 'doc', 'required' => true],
            ],
            'pvt' => [
                ['discipline' => 'ft', 'name' => '产线自动化测试脚本与治具验收', 'type' => 'tool', 'required' => true],
                ['discipline' => 'qa', 'name' => '整机跌落/振动/散热测试报告', 'type' => 'test', 'required' => true],
            ],
            'mp' => [
                ['discipline' => 'ca', 'name' => '能效标签与合规归档', 'type' => 'cert', 'required' => true],
            ],
        ],
        'phone' => [
            'dvt' => [
                ['discipline' => 'ee', 'name' => '天线与射频测试报告', 'type' => 'test', 'required' => true],
                ['discipline' => 'qa', 'name' => '跌落/防水/盐雾测试报告', 'type' => 'test', 'required' => true],
                ['discipline' => 'ca', 'name' => '3C/SRRC 认证预测试', 'type' => 'test', 'required' => true],
                ['discipline' => 'sa', 'name' => '影像/显示效果评估报告', 'type' => 'doc', 'required' => false],
            ],
            'pvt' => [
                ['discipline' => 'ft', 'name' => 'MMI 产测工具与校准方案', 'type' => 'tool', 'required' => true],
            ],
            'mp' => [
                ['discipline' => 'ca', 'name' => '入网许可与 3C 证书', 'type' => 'cert', 'required' => true],
            ],
        ],
        'automotive' => [
            'ko' => [
                ['discipline' => 'sa', 'name' => '功能安全概念（ISO 26262）', 'type' => 'doc', 'required' => true],
                ['discipline' => 'pm', 'name' => 'APQP 项目计划', 'type' => 'doc', 'required' => true],
            ],
            'dvt' => [
                ['discipline' => 'qa', 'name' => 'EMC/环境可靠性测试报告', 'type' => 'test', 'required' => true],
                ['discipline' => 'dqa', 'name' => 'DFMEA/PFMEA 评审记录', 'type' => 'doc', 'required' => true],
                ['discipline' => 'ca', 'name' => 'IATF16949/PPAP 计划', 'type' => 'doc', 'required' => true],
            ],
            'pvt' => [
                ['discipline' => 'qa', 'name' => 'PPAP/PSW 提交包', 'type' => 'doc', 'required' => true],
                ['discipline' => 'ft', 'name' => 'EOL 下线测试规范', 'type' => 'tool', 'required' => true],
            ],
            'mp' => [
                ['discipline' => 'ca', 'name' => '整车厂 PPAP 批准', 'type' => 'cert', 'required' => true],
            ],
        ],
        'appliance' => [
            'dvt' => [
                ['discipline' => 'ca', 'name' => '安规/能效认证预测试', 'type' => 'test', 'required' => true],
                ['discipline' => 'qa', 'name' => '噪音/寿命测试报告', 'type' => 'test', 'required' => true],
            ],
            'pvt' => [
                ['discipline' => 'me', 'name' => '包装运输测试报告', 'type' => 'test', 'required' => true],
                ['discipline' => 'ft', 'name' => '产线安规测试工装验收', 'type' => 'tool', 'required' => true],
            ],
            'mp' => [
                ['discipline' => 'ca', 'name' => '能效标识与 3C 证书', 'type' => 'cert', 'required' => true],
            ],
        ],
    ];

    /** @var array<string,string> Final Design Item 类型（对齐笔记本 ODM DVT/PVT/MP 清单） */
    public const FINAL_ITEM_TYPES = [
        'design' => '设计冻结',
        'policy' => '策略',
        'firmware' => '固件',
        'driver' => '驱动',
        'os' => '系统镜像',
        'app' => '应用软件',
        'bom' => 'BOM',
        'ft' => '工厂测试',
        'cert' => '认证',
    ];

    /** @var list<string> Final Design Item 覆盖的阶段 */
    public const FINAL_ITEM_STAGES = ['dvt', 'pvt', 'mp'];

    /**
     * 笔记本电脑 ODM Final Design Item 清单（源自 DVT-PVT-MP-Final-Design-Item.xlsx，18 条）。
     *
     * 字段：stage / no / name / type / owner_discipline / artifact / goal / is_block_gate。
     * owner_discipline 映射到 16 研发职能（Thermal 归口 ME，PART/硬件固件归口 EE，APP/软件归口 OS）。
     */
    public const FINAL_ITEMS_LAPTOP = [
        ['stage' => 'dvt', 'no' => 1, 'name' => 'ME design', 'type' => 'design', 'owner_discipline' => 'me', 'artifact' => 'ME ABCD design', 'goal' => '确保机构设计完整正确', 'is_block_gate' => true],
        ['stage' => 'dvt', 'no' => 2, 'name' => 'Power design', 'type' => 'design', 'owner_discipline' => 'power', 'artifact' => 'Power design', 'goal' => '确保 Power 设计正确完整', 'is_block_gate' => true],
        ['stage' => 'dvt', 'no' => 3, 'name' => 'EE design', 'type' => 'design', 'owner_discipline' => 'ee', 'artifact' => 'Hardware design', 'goal' => '推动硬件设计 final，确保硬件 BOM 与 PCBA 完整正确', 'is_block_gate' => true],
        ['stage' => 'dvt', 'no' => 4, 'name' => 'Layout design', 'type' => 'design', 'owner_discipline' => 'layout', 'artifact' => 'Layout check list', 'goal' => '确保 PCB 正确', 'is_block_gate' => true],
        ['stage' => 'pvt', 'no' => 5, 'name' => 'Power policy', 'type' => 'policy', 'owner_discipline' => 'power', 'artifact' => 'Power policy check list', 'goal' => 'Final Power policy + Final EC/BIOS power policy，确保 MP 阶段 Power policy 正常', 'is_block_gate' => true],
        ['stage' => 'pvt', 'no' => 6, 'name' => 'Thermal policy', 'type' => 'policy', 'owner_discipline' => 'me', 'artifact' => 'Thermal policy check list', 'goal' => 'Thermal policy 需求 + Final EC/BIOS thermal policy，确保 MP 阶段 Thermal policy 正常', 'is_block_gate' => true],
        ['stage' => 'pvt', 'no' => 7, 'name' => 'Part firmware', 'type' => 'firmware', 'owner_discipline' => 'ee', 'artifact' => 'PD / retimer / SSD / camera / touch-pad / panel', 'goal' => 'Key-part firmware final，避免 MP 阶段 key-part firmware bug', 'is_block_gate' => true],
        ['stage' => 'pvt', 'no' => 8, 'name' => 'EC firmware', 'type' => 'firmware', 'owner_discipline' => 'ec', 'artifact' => 'EC function check list', 'goal' => 'MP EC final，确保无 end user 可感知的 EC function 问题', 'is_block_gate' => true],
        ['stage' => 'pvt', 'no' => 9, 'name' => 'BIOS firmware', 'type' => 'firmware', 'owner_discipline' => 'bios', 'artifact' => 'BIOS function check list', 'goal' => 'MP BIOS final，确保无 end user 可感知的 BIOS function 问题', 'is_block_gate' => true],
        ['stage' => 'pvt', 'no' => 10, 'name' => 'Driver list', 'type' => 'driver', 'owner_discipline' => 'driver', 'artifact' => 'Driver list', 'goal' => 'MP Driver list final，确保无 end user 可感知的 Driver 问题', 'is_block_gate' => true],
        ['stage' => 'pvt', 'no' => 11, 'name' => 'OS image', 'type' => 'os', 'owner_discipline' => 'os', 'artifact' => 'Windows Image version', 'goal' => 'MP OS Image final，确保无 end user 可感知的系统问题', 'is_block_gate' => true],
        ['stage' => 'pvt', 'no' => 12, 'name' => 'APP list & version', 'type' => 'app', 'owner_discipline' => 'os', 'artifact' => 'Software list', 'goal' => 'MP 软件/APP 版本 final，确保无 end user 可感知的 APP 问题', 'is_block_gate' => true],
        ['stage' => 'mp', 'no' => 13, 'name' => 'ME BOM', 'type' => 'bom', 'owner_discipline' => 'me', 'artifact' => 'Final ME BOM List', 'goal' => '机构 MP BOM final，确保工厂 BOM 完整正确', 'is_block_gate' => true],
        ['stage' => 'mp', 'no' => 14, 'name' => 'Hardware BOM', 'type' => 'bom', 'owner_discipline' => 'ee', 'artifact' => 'Final Hardware BOM list', 'goal' => '硬件 MP BOM final，确保工厂 BOM 完整正确', 'is_block_gate' => true],
        ['stage' => 'mp', 'no' => 15, 'name' => 'Software BOM', 'type' => 'bom', 'owner_discipline' => 'os', 'artifact' => 'Final Software BOM list', 'goal' => '软件 MP BOM final，确保工厂 BOM 完整正确', 'is_block_gate' => true],
        ['stage' => 'mp', 'no' => 16, 'name' => 'Package BOM', 'type' => 'bom', 'owner_discipline' => 'me', 'artifact' => 'Package BOM List', 'goal' => '包材 MP BOM final，确保工厂 BOM 完整正确', 'is_block_gate' => true],
        ['stage' => 'mp', 'no' => 17, 'name' => 'Factory Test', 'type' => 'ft', 'owner_discipline' => 'ft', 'artifact' => 'Factory Test Item List', 'goal' => '厂测 MP final，测项与测试流程完整正确', 'is_block_gate' => true],
        ['stage' => 'mp', 'no' => 18, 'name' => 'Certification', 'type' => 'cert', 'owner_discipline' => 'ca', 'artifact' => 'Certification CA', 'goal' => '上市认证 PASS', 'is_block_gate' => true],
    ];

    /** @var array<string,list<array<string,mixed>>> 其他行业 Final Design Item 模板 */
    public const FINAL_ITEMS = [
        'laptop' => self::FINAL_ITEMS_LAPTOP,
        'phone' => [
            ['stage' => 'dvt', 'no' => 1, 'name' => 'ID/CMF design', 'type' => 'design', 'owner_discipline' => 'id', 'artifact' => 'ID rendering / CMF spec', 'goal' => 'ID 与 CMF 冻结，外观签样', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 2, 'name' => 'ME design', 'type' => 'design', 'owner_discipline' => 'me', 'artifact' => 'ME design package', 'goal' => '机构设计完整正确，堆叠冻结', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 3, 'name' => 'EE design', 'type' => 'design', 'owner_discipline' => 'ee', 'artifact' => 'RF / baseband design', 'goal' => '射频与基带设计冻结，天线方案确认', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 4, 'name' => 'Power design', 'type' => 'design', 'owner_discipline' => 'power', 'artifact' => 'Charger / battery design', 'goal' => '充电与电池方案冻结，温升/安全达标', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 5, 'name' => 'Layout design', 'type' => 'design', 'owner_discipline' => 'layout', 'artifact' => 'PCB layout + checklist', 'goal' => 'PCB 布局布线正确、可制造', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 6, 'name' => 'Power policy', 'type' => 'policy', 'owner_discipline' => 'power', 'artifact' => 'Power policy checklist', 'goal' => 'MP power policy final，续航/温升稳定', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 7, 'name' => 'Thermal policy', 'type' => 'policy', 'owner_discipline' => 'me', 'artifact' => 'Thermal policy checklist', 'goal' => 'MP thermal policy final，无降频/过热问题', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 8, 'name' => 'Part firmware', 'type' => 'firmware', 'owner_discipline' => 'ee', 'artifact' => 'Camera / display / touch / fingerprint firmware', 'goal' => '关键器件固件 final', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 9, 'name' => 'EC/bootloader firmware', 'type' => 'firmware', 'owner_discipline' => 'ec', 'artifact' => 'EC / bootloader function checklist', 'goal' => 'EC/bootloader final，无用户可感知问题', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 10, 'name' => 'Driver list', 'type' => 'driver', 'owner_discipline' => 'driver', 'artifact' => 'Driver list', 'goal' => '驱动清单 final，兼容性闭环', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 11, 'name' => 'OS image', 'type' => 'os', 'owner_discipline' => 'os', 'artifact' => 'OS image version', 'goal' => 'OS 镜像 final，preload 与恢复方案确认', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 12, 'name' => 'APP list & version', 'type' => 'app', 'owner_discipline' => 'os', 'artifact' => 'Software list', 'goal' => '预装 APP 清单 final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 13, 'name' => 'ME BOM', 'type' => 'bom', 'owner_discipline' => 'me', 'artifact' => 'Final ME BOM', 'goal' => '机构 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 14, 'name' => 'Hardware BOM', 'type' => 'bom', 'owner_discipline' => 'ee', 'artifact' => 'Final hardware BOM', 'goal' => '硬件 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 15, 'name' => 'Software BOM', 'type' => 'bom', 'owner_discipline' => 'os', 'artifact' => 'Final software BOM', 'goal' => '软件 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 16, 'name' => 'Package BOM', 'type' => 'bom', 'owner_discipline' => 'me', 'artifact' => 'Package BOM', 'goal' => '包材 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 17, 'name' => 'Factory Test', 'type' => 'ft', 'owner_discipline' => 'ft', 'artifact' => 'Factory test item list', 'goal' => '产测工具与测项 final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 18, 'name' => 'Certification', 'type' => 'cert', 'owner_discipline' => 'ca', 'artifact' => '3C / SRRC / CTA certificates', 'goal' => '入网与 3C 认证 PASS', 'is_block_gate' => true],
        ],
        'automotive' => [
            ['stage' => 'dvt', 'no' => 1, 'name' => 'ME design', 'type' => 'design', 'owner_discipline' => 'me', 'artifact' => 'ME design package', 'goal' => '结构/密封/振动设计冻结', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 2, 'name' => 'Power design', 'type' => 'design', 'owner_discipline' => 'power', 'artifact' => 'Power design', 'goal' => '电源设计满足车规宽压与瞬态要求', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 3, 'name' => 'EE design', 'type' => 'design', 'owner_discipline' => 'ee', 'artifact' => 'Hardware design', 'goal' => '电子设计冻结，BOM/PCBA 正确', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 4, 'name' => 'Layout design', 'type' => 'design', 'owner_discipline' => 'layout', 'artifact' => 'PCB layout + EMC checklist', 'goal' => 'PCB 与 EMC 设计冻结', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 5, 'name' => 'Functional safety', 'type' => 'design', 'owner_discipline' => 'sa', 'artifact' => 'DFMEA / safety concept', 'goal' => 'ISO 26262 功能安全设计评审通过', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 6, 'name' => 'Power policy', 'type' => 'policy', 'owner_discipline' => 'power', 'artifact' => 'Power policy checklist', 'goal' => '车规电源策略 final', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 7, 'name' => 'Thermal policy', 'type' => 'policy', 'owner_discipline' => 'me', 'artifact' => 'Thermal policy checklist', 'goal' => '热管理策略 final，环境试验通过', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 8, 'name' => 'Part firmware', 'type' => 'firmware', 'owner_discipline' => 'ee', 'artifact' => 'Sensor / transceiver firmware', 'goal' => '关键器件固件 final', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 9, 'name' => 'EC firmware', 'type' => 'firmware', 'owner_discipline' => 'ec', 'artifact' => 'EC function checklist', 'goal' => 'EC 固件 final，满足车规诊断要求', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 10, 'name' => 'Driver list', 'type' => 'driver', 'owner_discipline' => 'driver', 'artifact' => 'Driver list', 'goal' => '驱动清单 final，兼容性闭环', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 11, 'name' => 'OS image', 'type' => 'os', 'owner_discipline' => 'os', 'artifact' => 'OS image version', 'goal' => '系统镜像 final，启动与恢复验证通过', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 12, 'name' => 'APP list & version', 'type' => 'app', 'owner_discipline' => 'os', 'artifact' => 'Software list', 'goal' => '车载应用清单 final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 13, 'name' => 'ME BOM', 'type' => 'bom', 'owner_discipline' => 'me', 'artifact' => 'Final ME BOM', 'goal' => '机构 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 14, 'name' => 'Hardware BOM', 'type' => 'bom', 'owner_discipline' => 'ee', 'artifact' => 'Final hardware BOM', 'goal' => '硬件 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 15, 'name' => 'Software BOM', 'type' => 'bom', 'owner_discipline' => 'os', 'artifact' => 'Final software BOM', 'goal' => '软件 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 16, 'name' => 'Package BOM', 'type' => 'bom', 'owner_discipline' => 'me', 'artifact' => 'Package BOM', 'goal' => '包装 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 17, 'name' => 'Factory Test', 'type' => 'ft', 'owner_discipline' => 'ft', 'artifact' => 'EOL test spec', 'goal' => '下线测试规范 final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 18, 'name' => 'Certification', 'type' => 'cert', 'owner_discipline' => 'ca', 'artifact' => 'PPAP / PSW / EMC report', 'goal' => 'PPAP 批准与认证 PASS', 'is_block_gate' => true],
        ],
        'appliance' => [
            ['stage' => 'dvt', 'no' => 1, 'name' => 'ME design', 'type' => 'design', 'owner_discipline' => 'me', 'artifact' => 'ME design package', 'goal' => '结构/模具设计冻结', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 2, 'name' => 'Power design', 'type' => 'design', 'owner_discipline' => 'power', 'artifact' => 'Power design', 'goal' => '电源与电机驱动设计冻结', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 3, 'name' => 'EE design', 'type' => 'design', 'owner_discipline' => 'ee', 'artifact' => 'Hardware design', 'goal' => '电子设计冻结，BOM/PCBA 正确', 'is_block_gate' => true],
            ['stage' => 'dvt', 'no' => 4, 'name' => 'Layout design', 'type' => 'design', 'owner_discipline' => 'layout', 'artifact' => 'PCB layout + checklist', 'goal' => 'PCB 设计冻结，安规间距达标', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 5, 'name' => 'Power policy', 'type' => 'policy', 'owner_discipline' => 'power', 'artifact' => 'Power policy checklist', 'goal' => '能效/功率策略 final', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 6, 'name' => 'Thermal policy', 'type' => 'policy', 'owner_discipline' => 'me', 'artifact' => 'Thermal policy checklist', 'goal' => '热管理策略 final，温升达标', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 7, 'name' => 'Part firmware', 'type' => 'firmware', 'owner_discipline' => 'ee', 'artifact' => 'Key component firmware', 'goal' => '关键器件固件 final', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 8, 'name' => 'EC firmware', 'type' => 'firmware', 'owner_discipline' => 'ec', 'artifact' => 'EC function checklist', 'goal' => 'EC 固件 final', 'is_block_gate' => true],
            ['stage' => 'pvt', 'no' => 9, 'name' => 'APP list & version', 'type' => 'app', 'owner_discipline' => 'os', 'artifact' => 'APP / cloud software list', 'goal' => 'APP 与云端版本 final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 10, 'name' => 'ME BOM', 'type' => 'bom', 'owner_discipline' => 'me', 'artifact' => 'Final ME BOM', 'goal' => '机构 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 11, 'name' => 'Hardware BOM', 'type' => 'bom', 'owner_discipline' => 'ee', 'artifact' => 'Final hardware BOM', 'goal' => '硬件 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 12, 'name' => 'Software BOM', 'type' => 'bom', 'owner_discipline' => 'os', 'artifact' => 'Final software BOM', 'goal' => '软件 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 13, 'name' => 'Package BOM', 'type' => 'bom', 'owner_discipline' => 'me', 'artifact' => 'Package BOM', 'goal' => '包装 BOM final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 14, 'name' => 'Factory Test', 'type' => 'ft', 'owner_discipline' => 'ft', 'artifact' => 'Factory test item list', 'goal' => '产线安规/功能测试 final', 'is_block_gate' => true],
            ['stage' => 'mp', 'no' => 15, 'name' => 'Certification', 'type' => 'cert', 'owner_discipline' => 'ca', 'artifact' => 'Safety / energy label certificates', 'goal' => '安规与能效认证 PASS', 'is_block_gate' => true],
        ],
    ];

    public static function hasIndustry(string $industry): bool
    {
        return isset(self::INDUSTRIES[$industry]);
    }

    public static function hasPhase(string $phase): bool
    {
        return in_array($phase, self::PHASES, true);
    }

    public static function hasDiscipline(string $discipline): bool
    {
        return in_array($discipline, self::DISCIPLINES, true);
    }

    public static function industryLabel(string $industry): string
    {
        return self::INDUSTRIES[$industry] ?? $industry;
    }

    /**
     * 行业 Final Design Item 清单（笔记本 18 条；其他行业为等价模板）。
     *
     * @return list<array<string,mixed>>
     */
    public static function finalItemsFor(string $industry): array
    {
        if (!self::hasIndustry($industry)) {
            throw new InvalidArgumentException('行业非法: ' . $industry);
        }
        return self::FINAL_ITEMS[$industry] ?? [];
    }

    public static function finalItemTypeLabel(string $type): string
    {
        return self::FINAL_ITEM_TYPES[$type] ?? $type;
    }

    /** @return array<string,string> */
    public static function finalItemTypeOptions(): array
    {
        return self::FINAL_ITEM_TYPES;
    }

    public static function phaseLabel(string $phase, ?string $industry = null): string
    {
        if ($industry !== null && isset(self::INDUSTRY_PHASE_LABELS[$industry][$phase])) {
            return self::INDUSTRY_PHASE_LABELS[$industry][$phase];
        }
        return self::PHASE_LABELS[$phase] ?? $phase;
    }

    public static function disciplineLabel(string $discipline): string
    {
        return self::DISCIPLINE_LABELS[$discipline] ?? $discipline;
    }

    public static function disciplineRole(string $discipline): string
    {
        return self::DISCIPLINE_ROLES[$discipline] ?? '';
    }

    public static function phaseIndex(string $phase): int
    {
        $index = array_search($phase, self::PHASES, true);
        return $index === false ? -1 : (int) $index;
    }

    /** @return list<string> */
    public static function phasesFor(string $industry): array
    {
        return self::hasIndustry($industry) ? self::PHASES : [];
    }

    /** @return list<string> */
    public static function disciplinesFor(string $phase): array
    {
        return self::PHASE_DISCIPLINES[$phase] ?? [];
    }

    /**
     * 行业模板：阶段 + 阶段参与职能 + 该阶段交付物（通用 + 行业增量）。
     *
     * @return array{
     *   industry:string,
     *   phases:list<array{phase:string,label:string,objective:string,disciplines:list<string>}>,
     *   deliverables:array<string,list<array{discipline:string,name:string,type:string,required:bool}>>
     * }
     */
    public static function template(string $industry): array
    {
        if (!self::hasIndustry($industry)) {
            throw new InvalidArgumentException('行业非法: ' . $industry);
        }
        $phases = [];
        foreach (self::PHASES as $phase) {
            $phases[] = [
                'phase' => $phase,
                'label' => self::phaseLabel($phase, $industry),
                'objective' => self::PHASE_OBJECTIVES[$phase],
                'disciplines' => self::disciplinesFor($phase),
            ];
        }
        $deliverables = [];
        foreach (self::PHASES as $phase) {
            $list = self::BASE_DELIVERABLES[$phase];
            foreach (self::INDUSTRY_DELIVERABLES[$industry][$phase] ?? [] as $extra) {
                $list[] = $extra;
            }
            $deliverables[$phase] = $list;
        }
        return ['industry' => $industry, 'phases' => $phases, 'deliverables' => $deliverables];
    }

    /**
     * @return list<array{discipline:string,name:string,type:string,required:bool}>
     */
    public static function deliverablesFor(string $industry, string $phase): array
    {
        return self::template($industry)['deliverables'][$phase] ?? [];
    }

    /** @return array<string,string> */
    public static function industryOptions(): array
    {
        return self::INDUSTRIES;
    }
}
