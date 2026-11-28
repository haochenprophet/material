<?php
declare(strict_types=1);

/**
 * 24 个大类的“规格关注点”建模。
 *
 * 依据：旧库 25,270 条样本的字段実态（package 只有 SMD/DIP，真实封装在名称里）
 * + 电子元器件通用选型知识 + B2B 交易变量（价格/交期/MOQ/成色/等级/商家）。
 *
 * 每个 facet 定义“谁关心（who）”与“怎么分档（buckets）”，
 * 供 MaterialFacetIndex 产出带计数的可点击筛选项，供页面按角色重排。
 */
final class MaterialFacetSchema
{
    /** 角色：同一批数据，不同职业先看不同维度 */
    public static function roles(): array
    {
        return [
            'engineer' => [
                'label' => '工程师视角',
                'short' => '工程师',
                'hint' => '先按电气规格与封装收窄，再看替代与生命周期',
                'order' => ['spec', 'env', 'commercial'],
            ],
            'buyer' => [
                'label' => '采购视角',
                'short' => '采购',
                'hint' => '先按价格带、交期、MOQ、成色锁供应商，再核规格',
                'order' => ['commercial', 'spec', 'env'],
            ],
            'quality' => [
                'label' => '质检视角',
                'short' => '质检',
                'hint' => '先看批次等级、成色、质保与认证，再看规格',
                'order' => ['quality', 'env', 'spec'],
            ],
        ];
    }

    /** 交易域通用 facet（所有品类共享） */
    public static function commercial(): array
    {
        return [
            [
                'key' => 'price', 'label' => '价格带', 'group' => 'commercial', 'metric' => 'price', 'mode' => 'bucket',
                'who' => ['buyer', 'boss'], 'order' => 10, 'unit' => '元',
                'buckets' => [
                    ['id' => 'p1', 'label' => '<¥0.1', 'min' => 0, 'max' => 0.1],
                    ['id' => 'p2', 'label' => '¥0.1–1', 'min' => 0.1, 'max' => 1],
                    ['id' => 'p3', 'label' => '¥1–10', 'min' => 1, 'max' => 10],
                    ['id' => 'p4', 'label' => '¥10–100', 'min' => 10, 'max' => 100],
                    ['id' => 'p5', 'label' => '¥100–1k', 'min' => 100, 'max' => 1000],
                    ['id' => 'p6', 'label' => '≥¥1k', 'min' => 1000, 'max' => null],
                ],
            ],
            [
                'key' => 'lead', 'label' => '交期', 'group' => 'commercial', 'metric' => 'lead_time_days', 'mode' => 'bucket',
                'who' => ['buyer', 'warehouse'], 'order' => 20, 'unit' => '天',
                'buckets' => [
                    ['id' => 'l3', 'label' => '≤3 天 现货', 'min' => 0, 'max' => 4],
                    ['id' => 'l7', 'label' => '4–7 天', 'min' => 4, 'max' => 8],
                    ['id' => 'l14', 'label' => '8–14 天', 'min' => 8, 'max' => 15],
                    ['id' => 'l30', 'label' => '>14 天', 'min' => 15, 'max' => null],
                ],
            ],
            [
                'key' => 'stock', 'label' => '可售库存', 'group' => 'commercial', 'metric' => 'quantity', 'mode' => 'bucket',
                'who' => ['buyer', 'warehouse'], 'order' => 30, 'unit' => '件',
                'buckets' => [
                    ['id' => 's1', 'label' => '<100', 'min' => 0, 'max' => 100],
                    ['id' => 's2', 'label' => '100–1k', 'min' => 100, 'max' => 1000],
                    ['id' => 's3', 'label' => '1k–10k', 'min' => 1000, 'max' => 10000],
                    ['id' => 's4', 'label' => '≥10k', 'min' => 10000, 'max' => null],
                ],
            ],
            [
                'key' => 'moq', 'label' => '起订量', 'group' => 'commercial', 'metric' => 'moq', 'mode' => 'bucket',
                'who' => ['buyer'], 'order' => 40, 'unit' => '件',
                'buckets' => [
                    ['id' => 'm1', 'label' => '1–9', 'min' => 0, 'max' => 10],
                    ['id' => 'm2', 'label' => '10–99', 'min' => 10, 'max' => 100],
                    ['id' => 'm3', 'label' => '100–999', 'min' => 100, 'max' => 1000],
                    ['id' => 'm4', 'label' => '≥1000', 'min' => 1000, 'max' => null],
                ],
            ],
            [
                'key' => 'condition', 'label' => '成色', 'group' => 'quality', 'metric' => 'item_condition', 'mode' => 'exact',
                'who' => ['buyer', 'quality'], 'order' => 50,
                'labels' => ['new' => '全新', 'surplus' => '余料', 'refurb' => '翻新', 'used' => '二手', 'scrap' => '报废'],
            ],
            [
                'key' => 'grade', 'label' => '批次等级', 'group' => 'quality', 'metric' => 'grade', 'mode' => 'exact',
                'who' => ['quality', 'buyer'], 'order' => 60,
                'labels' => ['A' => 'A 级', 'B' => 'B 级', 'C' => 'C 级', 'D' => 'D 级', 'NA' => '未评级'],
            ],
            [
                'key' => 'store', 'label' => '商家', 'group' => 'commercial', 'metric' => 'store_name', 'mode' => 'exact',
                'who' => ['buyer', 'seller'], 'order' => 70, 'limit' => 6,
            ],
        ];
    }

    /** @return array<int,array<string,mixed>> 品类专属（工程师优先顺序） */
    public static function for(string $categoryKey): array
    {
        return match ($categoryKey) {
            'resistor' => [
                self::b('resistance', '阻值', 'resistance_ohm', 'Ω', [
                    ['lt10', '<10Ω', null, 10], ['10_100', '10–100Ω', 10, 100], ['100_1k', '100Ω–1kΩ', 100, 1000],
                    ['1k_10k', '1k–10kΩ', 1000, 10000], ['10k_100k', '10k–100kΩ', 10000, 100000],
                    ['100k_1m', '100k–1MΩ', 100000, 1000000], ['gt1m', '≥1MΩ', 1000000, null],
                ], order: 100, who: ['engineer'], hint: '按 E24/E96 归一到 Ω 后按数量级分档'),
                self::b('tolerance', '精度', 'tolerance_pct', '%', self::tolBuckets(), order: 110, who: ['engineer'], hint: '精度直接决定价格与替代风险'),
                self::b('power', '额定功率', 'power_w', 'W', [
                    ['lt0125', '≤1/8W', null, 0.125], ['025', '1/4W', 0.125, 0.25], ['05', '1/2W', 0.25, 0.5], ['gt1', '≥1W', 0.5, null],
                ], order: 120, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 130, who: ['engineer', 'seller'], hint: '旧库仅 SMD/DIP，已从商品名抽取 0402/0603 等'),
                self::x('subcategory', '电阻类型', 'subcategory', order: 140, who: ['engineer', 'buyer']),
            ],
            'capacitor' => [
                self::b('capacitance', '容值', 'capacitance_f', 'F', [
                    ['lt100p', '<100pF', null, 1e-10], ['100p_1n', '100pF–1nF', 1e-10, 1e-9],
                    ['1n_100n', '1nF–100nF', 1e-9, 1e-7], ['100n_1u', '100nF–1µF', 1e-7, 1e-6],
                    ['1u_10u', '1–10µF', 1e-6, 1e-5], ['10u_100u', '10–100µF', 1e-5, 1e-4], ['gt100u', '≥100µF', 1e-4, null],
                ], order: 100, who: ['engineer'], hint: '容值按 SI 前缀归一到 F 后分档'),
                self::b('voltage', '耐压', 'voltage_v', 'V', self::voltageBuckets(), order: 110, who: ['engineer'], hint: '耐压需留 1.5–2 倍余量，是最常被筛的规格'),
                self::x('dielectric', '介质/类型', 'subcategory', order: 120, who: ['engineer'], hint: 'X5R/X7R/C0G、铝电解、钽电容的温度与 ESR 差异大'),
                self::b('tolerance', '精度', 'tolerance_pct', '%', self::tolBuckets(wide: true), order: 130, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 140, who: ['engineer', 'seller']),
            ],
            'inductor' => [
                self::b('inductance', '电感量', 'inductance_h', 'H', [
                    ['lt100n', '<100nH', null, 1e-7], ['100n_1u', '100nH–1µH', 1e-7, 1e-6],
                    ['1u_10u', '1–10µH', 1e-6, 1e-5], ['10u_100u', '10–100µH', 1e-5, 1e-4], ['gt100u', '≥100µH', 1e-4, null],
                ], order: 100, who: ['engineer']),
                self::b('impedance', '阻抗@100MHz', 'impedance_ohm', 'Ω', [
                    ['lt100', '<100Ω', null, 100], ['100_300', '100–300Ω', 100, 300],
                    ['300_600', '300–600Ω', 300, 600], ['600_1k', '600Ω–1kΩ', 600, 1000], ['gt1k', '≥1kΩ', 1000, null],
                ], order: 105, who: ['engineer'], hint: '磁珠选型的主参数，按 100MHz 阻抗分档'),
                self::b('current', '额定/饱和电流', 'current_a', 'A', self::currentBuckets(), order: 110, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 120, who: ['engineer']),
                self::x('subcategory', '类型', 'subcategory', order: 130, who: ['engineer', 'buyer']),
            ],
            'connector' => [
                self::b('pitch', '间距', 'pitch_mm', 'mm', [
                    ['05', '0.5mm', 0.499, 0.501], ['08', '0.8mm', 0.799, 0.801], ['10', '1.0mm', 0.999, 1.001],
                    ['125', '1.25mm', 1.249, 1.251], ['15', '1.5mm', 1.499, 1.501], ['20', '2.0mm', 1.999, 2.001],
                    ['254', '2.54mm', 2.539, 2.541], ['396', '3.96mm', 3.959, 3.961],
                ], order: 100, who: ['engineer'], hint: '间距错一点就插不上，连接器第一硬约束'),
                self::b('pins', 'Pin 数', 'pins', 'PIN', [
                    ['lt4', '≤4', null, 5], ['5_8', '5–8', 5, 9], ['9_16', '9–16', 9, 17],
                    ['17_32', '17–32', 17, 33], ['33_64', '33–64', 33, 65], ['gt64', '>64', 65, null],
                ], order: 110, who: ['engineer']),
                self::x('footprint', '封装/安装', 'footprint', order: 120, who: ['engineer']),
                self::x('mount', '贴装方式', 'mount', order: 125, who: ['engineer', 'warehouse']),
                self::x('subcategory', '连接器类型', 'subcategory', order: 130, who: ['engineer', 'buyer']),
            ],
            'discrete' => [
                self::x('subcategory', '器件类型', 'subcategory', order: 100, who: ['engineer'], hint: '二极管/TVS/MOS/IGBT 的选型逻辑完全不同'),
                self::b('voltage', '耐压', 'voltage_v', 'V', self::voltageBuckets(), order: 110, who: ['engineer']),
                self::b('current', '额定电流', 'current_a', 'A', self::currentBuckets(), order: 120, who: ['engineer']),
                self::b('rds', '导通电阻', 'rds_on_ohm', 'Ω', [
                    ['lt01', '<10mΩ', null, 0.01], ['01_05', '10–50mΩ', 0.01, 0.05],
                    ['05_2', '50–200mΩ', 0.05, 0.2], ['gt2', '≥200mΩ', 0.2, null],
                ], order: 125, who: ['engineer'], hint: 'MOSFET 损耗与温升主因'),
                self::x('footprint', '封装', 'footprint', order: 130, who: ['engineer']),
            ],
            'ic' => [
                self::x('subcategory', '功能分类', 'subcategory', order: 100, who: ['engineer'], hint: '先锁功能，再看通道/供电/接口'),
                self::x('footprint', '封装', 'footprint', order: 110, who: ['engineer']),
                self::b('pins', '引脚数', 'pins', 'PIN', [
                    ['lt8', '≤8', null, 9], ['9_16', '9–16', 9, 17], ['17_32', '17–32', 17, 33], ['gt32', '>32', 33, null],
                ], order: 115, who: ['engineer']),
                self::b('voltage', '供电电压', 'voltage_v', 'V', [
                    ['lt18', '≤1.8V', null, 1.8], ['18_33', '1.8–3.3V', 1.8, 3.3], ['33_5', '3.3–5V', 3.3, 5], ['gt5', '>5V', 5, null],
                ], order: 120, who: ['engineer']),
            ],
            'cpu' => [
                self::x('subcategory', '平台分类', 'subcategory', order: 100, who: ['engineer'], hint: '先确认平台代际与插槽，再看核心/主频'),
                self::b('pins', '引脚/触点', 'pins', 'PIN', [
                    ['lt500', '<500', null, 500], ['500_1000', '500–1000', 500, 1000], ['gt1000', '>1000', 1000, null],
                ], order: 110, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 120, who: ['engineer']),
                self::x('subcategory', '应用', 'subcategory', order: 130, who: ['buyer']),
            ],
            'chipset' => [
                self::x('subcategory', '类型', 'subcategory', order: 100, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 110, who: ['engineer']),
                self::b('voltage', '输入电压', 'voltage_v', 'V', [
                    ['lt5', '≤5V', null, 5], ['5_12', '5–12V', 5, 12], ['12_24', '12–24V', 12, 24], ['gt24', '>24V', 24, null],
                ], order: 120, who: ['engineer']),
            ],
            'memory' => [
                self::x('subcategory', '存储类型', 'subcategory', order: 100, who: ['engineer']),
                self::b('capacity', '容量', 'capacity', 'bit', [
                    ['lt1m', '<1Mb', null, 1e6], ['1_16m', '1–16Mb', 1e6, 1.6e7],
                    ['32_128m', '32–128Mb', 3.2e7, 1.28e8], ['256m_1g', '256Mb–1Gb', 2.56e8, 1.07e9], ['gt2g', '≥2Gb', 2.1e9, null],
                ], order: 110, who: ['engineer']),
                self::b('voltage', '电压', 'voltage_v', 'V', [
                    ['lt15', '≤1.5V', null, 1.5], ['15_18', '1.5–1.8V', 1.5, 1.8], ['18_25', '1.8–2.5V', 1.8, 2.5], ['33', '3.3V', 2.5, 3.6],
                ], order: 120, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 130, who: ['engineer']),
            ],
            'programmable' => [
                self::x('subcategory', '类型', 'subcategory', order: 100, who: ['engineer']),
                self::b('capacity', '容量/逻辑规模', 'capacity', 'bit', [
                    ['lt1m', '<1Mb', null, 1e6], ['1_16m', '1–16Mb', 1e6, 1.6e7], ['gt16m', '≥16Mb', 1.6e7, null],
                ], order: 110, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 120, who: ['engineer']),
                self::b('pins', 'I/O 规模', 'pins', 'PIN', [
                    ['lt32', '≤32', null, 33], ['33_100', '33–100', 33, 101], ['gt100', '>100', 101, null],
                ], order: 130, who: ['engineer']),
            ],
            'communication' => [
                self::x('subcategory', '制式', 'subcategory', order: 100, who: ['engineer'], hint: 'Wi-Fi/BLE/蜂窝/GNSS/NFC 先锁制式与频段'),
                self::b('frequency', '频段', 'frequency_hz', 'Hz', [
                    ['lt1g', '<1GHz', null, 1e9], ['1_6g', '1–6GHz', 1e9, 6e9], ['gt6g', '≥6GHz', 6e9, null],
                ], order: 110, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 120, who: ['engineer']),
                self::x('mount', '贴装方式', 'mount', order: 125, who: ['engineer']),
            ],
            'system' => [
                self::x('subcategory', '类型', 'subcategory', order: 100, who: ['engineer'], hint: '马达/蜂鸣器/风扇/电池/天线关注点差异大'),
                self::b('voltage', '工作电压', 'voltage_v', 'V', [
                    ['lt3', '≤3V', null, 3], ['3_5', '3–5V', 3, 5], ['5_12', '5–12V', 5, 12], ['gt12', '>12V', 12, null],
                ], order: 110, who: ['engineer']),
                self::b('current', '工作电流', 'current_a', 'A', self::currentBuckets(), order: 120, who: ['engineer']),
                self::x('footprint', '封装/尺寸', 'footprint', order: 130, who: ['engineer']),
            ],
            'mechanical' => [
                self::x('subcategory', '结构件类型', 'subcategory', order: 100, who: ['engineer', 'buyer']),
                self::b('pitch', '螺纹/规格', 'pitch_mm', 'mm', [
                    ['m2', 'M2', 1.999, 2.001], ['m25', 'M2.5', 2.499, 2.501], ['m3', 'M3', 2.999, 3.001], ['m4', 'M4', 3.999, 4.001],
                ], order: 110, who: ['engineer'], hint: '螺纹规格必须完全匹配，错一档装不上'),
                self::b('length', '长度', 'length_mm', 'mm', [
                    ['lt3', '<3mm', null, 3], ['3_6', '3–6mm', 3, 6], ['6_12', '6–12mm', 6, 12], ['gt12', '>12mm', 12, null],
                ], order: 120, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 130, who: ['warehouse']),
            ],
            'optoelectronics' => [
                self::x('subcategory', '类型', 'subcategory', order: 100, who: ['engineer'], hint: 'LED/光耦/光电传感/激光/显示驱动的选型参数完全不同'),
                self::b('voltage', '正向/隔离电压', 'voltage_v', 'V', self::voltageBuckets(), order: 110, who: ['engineer']),
                self::b('current', '正向电流', 'current_a', 'A', self::currentBuckets(), order: 120, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 130, who: ['engineer']),
            ],
            'mobile-parts' => [
                self::x('subcategory', '整机部位', 'subcategory', order: 100, who: ['engineer', 'buyer'], hint: '手机料先锁部位与整机代际，再看尺寸/接口'),
                self::x('footprint', '封装/尺寸', 'footprint', order: 110, who: ['engineer']),
                self::b('pins', 'Pin 数', 'pins', 'PIN', [
                    ['lt20', '≤20', null, 21], ['21_60', '21–60', 21, 61], ['gt60', '>60', 61, null],
                ], order: 120, who: ['engineer']),
                self::b('voltage', '电压', 'voltage_v', 'V', self::voltageBuckets(), order: 130, who: ['engineer']),
            ],
            'automotive' => [
                self::x('subcategory', '应用域', 'subcategory', order: 100, who: ['engineer', 'quality']),
                self::b('voltage', '耐压', 'voltage_v', 'V', self::voltageBuckets(), order: 110, who: ['engineer']),
                self::b('current', '电流', 'current_a', 'A', self::currentBuckets(), order: 120, who: ['engineer']),
                self::b('temp', '工作温度', 'temp_max_c', '℃', self::tempBuckets(), order: 130, who: ['engineer', 'quality'], hint: '车规需 -40~125℃ 起，AEC-Q 与温度等级是最常筛项'),
                self::x('footprint', '封装', 'footprint', order: 140, who: ['engineer']),
            ],
            'robotics' => [
                self::x('subcategory', '应用域', 'subcategory', order: 100, who: ['engineer']),
                self::b('voltage', '电压', 'voltage_v', 'V', self::voltageBuckets(), order: 110, who: ['engineer']),
                self::b('current', '电流', 'current_a', 'A', self::currentBuckets(), order: 120, who: ['engineer']),
                self::b('pins', '接口/引脚', 'pins', 'PIN', [
                    ['lt10', '≤10', null, 11], ['11_40', '11–40', 11, 41], ['gt40', '>40', 41, null],
                ], order: 130, who: ['engineer']),
            ],
            'home-appliances' => [
                self::x('subcategory', '应用域', 'subcategory', order: 100, who: ['engineer']),
                self::b('voltage', '电压', 'voltage_v', 'V', self::voltageBuckets(), order: 110, who: ['engineer']),
                self::b('current', '电流', 'current_a', 'A', self::currentBuckets(), order: 120, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 130, who: ['engineer']),
            ],
            'iot' => [
                self::x('subcategory', '连接方式', 'subcategory', order: 100, who: ['engineer']),
                self::b('frequency', '频段', 'frequency_hz', 'Hz', [
                    ['lt1g', '<1GHz', null, 1e9], ['1_6g', '1–6GHz', 1e9, 6e9], ['gt6g', '≥6GHz', 6e9, null],
                ], order: 110, who: ['engineer']),
                self::b('voltage', '供电', 'voltage_v', 'V', [
                    ['lt18', '≤1.8V', null, 1.8], ['18_33', '1.8–3.3V', 1.8, 3.3], ['gt33', '>3.3V', 3.3, null],
                ], order: 120, who: ['engineer'], hint: '低功耗场景先看供电与休眠电流'),
                self::x('footprint', '封装/模块尺寸', 'footprint', order: 130, who: ['engineer']),
            ],
            'power-battery' => [
                self::x('subcategory', '类型', 'subcategory', order: 100, who: ['engineer']),
                self::b('voltage', '电压', 'voltage_v', 'V', self::voltageBuckets(), order: 110, who: ['engineer']),
                self::b('current', '电流', 'current_a', 'A', self::currentBuckets(), order: 120, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 130, who: ['engineer']),
            ],
            'sensors' => [
                self::x('subcategory', '传感类型', 'subcategory', order: 100, who: ['engineer']),
                self::b('voltage', '供电', 'voltage_v', 'V', [
                    ['lt18', '≤1.8V', null, 1.8], ['18_33', '1.8–3.3V', 1.8, 3.3], ['gt33', '>3.3V', 3.3, null],
                ], order: 110, who: ['engineer']),
                self::x('footprint', '封装', 'footprint', order: 120, who: ['engineer']),
                self::b('pins', '引脚数', 'pins', 'PIN', [
                    ['lt6', '≤6', null, 7], ['7_16', '7–16', 7, 17], ['gt16', '>16', 17, null],
                ], order: 130, who: ['engineer']),
            ],
            'display-touch' => [
                self::x('subcategory', '显示类型', 'subcategory', order: 100, who: ['engineer']),
                self::b('size', '尺寸', 'size_inch', '英寸', [
                    ['lt1', '<1"', null, 1], ['1_2', '1–2"', 1, 2], ['2_4', '2–4"', 2, 4], ['4_7', '4–7"', 4, 7], ['gt7', '>7"', 7, null],
                ], order: 110, who: ['engineer'], hint: '结构尺寸与分辨率决定整机适配'),
                self::x('resolution', '分辨率', 'resolution', order: 120, who: ['engineer']),
                self::b('pins', '接口 Pin 数', 'pins', 'PIN', [
                    ['lt20', '≤20', null, 21], ['21_40', '21–40', 21, 41], ['gt40', '>40', 41, null],
                ], order: 130, who: ['engineer']),
            ],
            'rf-antenna' => [
                self::x('subcategory', '类型', 'subcategory', order: 100, who: ['engineer']),
                self::b('frequency', '频段', 'frequency_hz', 'Hz', [
                    ['lt1g', '<1GHz', null, 1e9], ['1_3g', '1–3GHz', 1e9, 3e9], ['3_6g', '3–6GHz', 3e9, 6e9], ['gt6g', '≥6GHz', 6e9, null],
                ], order: 110, who: ['engineer'], hint: '频段与阻抗 50Ω 是射频第一约束'),
                self::x('footprint', '封装', 'footprint', order: 120, who: ['engineer']),
            ],
            'cable-wire' => [
                self::x('subcategory', '线材类型', 'subcategory', order: 100, who: ['engineer']),
                self::b('awg', '线规 AWG', 'awg', 'AWG', [
                    ['a10_14', '10–14 AWG', 10, 15], ['a16_18', '16–18 AWG', 16, 19], ['a20_28', '20–28 AWG', 20, 29],
                ], order: 110, who: ['engineer'], hint: '线规决定载流与压降'),
                self::b('cores', '芯数', 'cores', '芯', [
                    ['c1', '单芯', 1, 2], ['c2_4', '2–4 芯', 2, 5], ['c5_8', '5–8 芯', 5, 9], ['gt8', '>8 芯', 9, null],
                ], order: 120, who: ['engineer']),
                self::b('length', '长度', 'length_mm', 'mm', [
                    ['lt100', '<100mm', null, 100], ['100_300', '100–300mm', 100, 300], ['gt300', '>300mm', 300, null],
                ], order: 130, who: ['engineer']),
            ],
            default => [
                self::x('subcategory', '子类', 'subcategory', order: 100, who: ['engineer', 'buyer']),
                self::x('footprint', '封装', 'footprint', order: 110, who: ['engineer']),
            ],
        };
    }

    /**
     * 详情页/首页要突出显示的“关键规格”顺序。
     * @return array<int,string>
     */
    public static function keySpecs(string $categoryKey): array
    {
        $keys = [];
        foreach (self::for($categoryKey) as $f) {
            $keys[] = (string) $f['key'];
            if (count($keys) >= 5) {
                break;
            }
        }
        return $keys;
    }

    /** @return array<int,array<string,mixed>> 品类 + 交易 + 质量 facet，已按角色重排 */
    public static function ordered(string $categoryKey, string $role = 'engineer'): array
    {
        $roles = self::roles();
        $order = $roles[$role]['order'] ?? $roles['engineer']['order'];
        $commercial = self::commercial();
        $groups = [
            'spec' => array_values(array_filter(self::for($categoryKey), static fn (array $f): bool => ($f['group'] ?? 'spec') === 'spec')),
            'commercial' => array_values(array_filter($commercial, static fn (array $f): bool => $f['group'] === 'commercial')),
            'quality' => array_values(array_filter($commercial, static fn (array $f): bool => $f['group'] === 'quality')),
        ];
        $out = [];
        $rank = 0;
        foreach ($order as $group) {
            foreach ($groups[$group] ?? [] as $f) {
                $f['_rank'] = $rank;
                $out[] = $f;
            }
            $rank++;
        }
        // 角色顺序里没列的组（如 quality）追加在末尾，保证任何视角都不丢维度
        foreach (['spec', 'commercial', 'quality'] as $group) {
            if (in_array($group, $order, true)) {
                continue;
            }
            foreach ($groups[$group] ?? [] as $f) {
                $f['_rank'] = $rank;
                $out[] = $f;
            }
            $rank++;
        }
        usort($out, static function (array $a, array $b): int {
            $ra = (int) ($a['_rank'] ?? 0);
            $rb = (int) ($b['_rank'] ?? 0);
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            return ((int) ($a['order'] ?? 0)) <=> ((int) ($b['order'] ?? 0));
        });
        return $out;
    }

    // ---------------------------------------------------------------- 构造器

    /** @param array<int,array{0:string,1:string,2:?float,3:?float}> $buckets */
    private static function b(string $key, string $label, string $metric, string $unit, array $buckets, int $order, array $who, string $hint = ''): array
    {
        $list = [];
        foreach ($buckets as $b) {
            $list[] = ['id' => $b[0], 'label' => $b[1], 'min' => $b[2], 'max' => $b[3]];
        }
        return [
            'key' => $key, 'label' => $label, 'group' => 'spec', 'metric' => $metric, 'mode' => 'bucket',
            'unit' => $unit, 'buckets' => $list, 'who' => $who, 'order' => $order, 'hint' => $hint,
        ];
    }

    private static function x(string $key, string $label, string $metric, int $order, array $who, string $hint = ''): array
    {
        return [
            'key' => $key, 'label' => $label, 'group' => 'spec', 'metric' => $metric, 'mode' => 'exact',
            'who' => $who, 'order' => $order, 'hint' => $hint, 'limit' => 8,
        ];
    }

    private static function tolBuckets(bool $wide = false): array
    {
        return [
            ['t05', '≤0.5%', null, 0.5], ['t1', '±1%', 0.5, 1.5], ['t2', '±2%', 1.5, 3],
            ['t5', '±5%', 3, 7], ['t10', '±10%', 7, 15], ['t20', '≥±20%', 15, null],
        ];
    }

    private static function voltageBuckets(): array
    {
        return [
            ['v16', '≤16V', null, 16], ['v25', '16–25V', 16, 25], ['v50', '25–50V', 25, 50],
            ['v100', '50–100V', 50, 100], ['v450', '100–450V', 100, 450], ['v600up', '≥450V', 450, null],
        ];
    }

    private static function currentBuckets(): array
    {
        return [
            ['a01', '<0.1A', null, 0.1], ['a1', '0.1–1A', 0.1, 1], ['a5', '1–5A', 1, 5],
            ['a20', '5–20A', 5, 20], ['a20up', '≥20A', 20, null],
        ];
    }

    private static function tempBuckets(): array
    {
        return [
            ['t85', '≤85℃', null, 86], ['t105', '85–105℃', 86, 106], ['t125', '105–125℃', 106, 126],
            ['t150', '125–150℃', 126, 151], ['t175', '≥150℃', 151, null],
        ];
    }
}
