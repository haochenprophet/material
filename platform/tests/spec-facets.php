<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * 24 大类规格解析 / 分面索引 / 规格直达 的单元测试。
 * 覆盖：脏数据封装抽取、单位归一、分档计数、OR/AND 语义、零结果建议、查询解析。
 */
$pass = 0;
$fail = 0;
function sf_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
}

echo '规格分面 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 1. 解析器
echo '[1/5] 规格解析' . PHP_EOL;
$r = MaterialSpecParser::parse(['value' => '470KOHM', 'component_name' => 'THERMISTOR 470K OHM (0402) 5%', 'package' => 'SMD'], 'resistor');
sf_check('0402 封装抽取', $r['footprint'] === '0402', (string) $r['footprint']);
sf_check('阻值 470K → 470000Ω', abs((float) $r['resistance_ohm'] - 470000.0) < 0.01, (string) $r['resistance_ohm']);
sf_check('精度 5%', abs((float) $r['tolerance_pct'] - 5.0) < 0.01);

$c = MaterialSpecParser::parse(['value' => '33UF/25V', 'component_name' => 'CAP EL 33UF/25V 4.5*6.6 20%', 'package' => 'SMD'], 'capacitor');
sf_check('容值 33µF', abs((float) $c['capacitance_f'] - 33e-6) < 1e-12, (string) $c['capacitance_f']);
sf_check('耐压 25V', abs((float) $c['voltage_v'] - 25.0) < 0.01);
sf_check('容值不误判为 33V', abs((float) $c['voltage_v'] - 33.0) > 0.5);

$b = MaterialSpecParser::parse(['value' => '470Ohm/100Mhz', 'component_name' => 'FERRITE BEAD 470 OHM/175mA 25%', 'package' => 'SMD'], 'inductor');
sf_check('磁珠阻抗 470Ω', abs((float) $b['impedance_ohm'] - 470.0) < 0.01);
sf_check('磁珠频率 100MHz', abs((float) $b['impedance_freq_hz'] - 1e8) < 1.0);
sf_check('磁珠不把阻抗当阻值', $b['resistance_ohm'] === null);
sf_check('磁珠额定电流 175mA', abs((float) $b['current_a'] - 0.175) < 1e-6);

$p = MaterialSpecParser::parse(['value' => 'RS1G08XC5', 'component_name' => 'LOGIC RS1G08 SC70-5', 'package' => 'SMD'], 'ic');
sf_check('SC70-5 封装', $p['footprint'] === 'SC70-5', (string) $p['footprint']);
sf_check('SC70-5 引脚=5', (int) $p['pins'] === 5, (string) $p['pins']);

$m = MaterialSpecParser::parse(['value' => 'NT5TU32M16DG-BE', 'component_name' => 'DDR2 SDRAM 32M*16 1.8V BGA84', 'package' => 'SMD'], 'memory');
sf_check('BGA84 引脚=84', (int) $m['pins'] === 84, (string) $m['pins']);
sf_check('0R04 尺寸码不当引脚', MaterialSpecParser::pins('THERMISTOR 470K OHM (0402)', '0402') === null);

$cn = MaterialSpecParser::parse(['value' => 'HEADER_2X3P', 'component_name' => 'HEADER 2X3P 2.54 9.65H SMT', 'package' => 'SMD'], 'connector');
sf_check('2X3P → 6 Pin', (int) $cn['pins'] === 6, (string) $cn['pins']);
sf_check('间距 2.54mm', abs((float) $cn['pitch_mm'] - 2.54) < 0.001);
sf_check('4Pin 识别', (int) MaterialSpecParser::pins('TE 170364-1 连接器 4Pin 2.54mm 直插') === 4);

$t = MaterialSpecParser::parse(['component_name' => '工作温度 -40°C ~ +105°C'], 'ic');
sf_check('温区取上限 105℃', abs((float) $t['temp_max_c'] - 105.0) < 0.01, (string) $t['temp_max_c']);

$w = MaterialSpecParser::parse(['component_name' => 'RES 1/10W 1%'], 'resistor');
sf_check('分式功率 1/10W', abs((float) $w['power_w'] - 0.1) < 1e-9, (string) $w['power_w']);

sf_check('格式化 4700Ω → 4.7kΩ', MaterialSpecFormat::ohm(4700) === '4.7kΩ');
sf_check('格式化 1e-7F → 100nF', MaterialSpecFormat::farad(1e-7) === '100nF');
sf_check('格式化 0.25W → 1/4W', MaterialSpecFormat::watt(0.25) === '1/4W');
sf_check('格式化 1e-6H → 1µH', MaterialSpecFormat::henry(1e-6) === '1µH');

// -------------------------------------------------- 2. 24 大类 schema
echo PHP_EOL . '[2/5] 24 大类 facet schema' . PHP_EOL;
$categories = MaterialCategory::all();
sf_check('品类数量 24', count($categories) === 24, (string) count($categories));
$badFacet = [];
foreach (array_keys($categories) as $key) {
    $facets = MaterialFacetSchema::for((string) $key);
    if ($facets === []) {
        $badFacet[] = $key . '(empty)';
        continue;
    }
    foreach ($facets as $f) {
        if (!isset($f['key'], $f['label'], $f['metric'], $f['mode'])) {
            $badFacet[] = $key . '(shape)';
        }
        if ($f['mode'] === 'bucket') {
            $prevMax = null;
            foreach ((array) ($f['buckets'] ?? []) as $bucket) {
                $min = $bucket['min'] ?? null;
                if ($prevMax !== null && $min !== null && (float) $min < (float) $prevMax) {
                    $badFacet[] = $key . '.' . $f['key'] . '(order)';
                }
                $prevMax = $bucket['max'] ?? null;
            }
        }
    }
}
sf_check('每类 facet 结构完整且分档升序', $badFacet === [], implode(',', array_slice($badFacet, 0, 5)));

$engineer = MaterialFacetSchema::ordered('resistor', 'engineer');
$buyer = MaterialFacetSchema::ordered('resistor', 'buyer');
sf_check('工程师视角规格在前', ($engineer[0]['group'] ?? '') === 'spec');
sf_check('采购视角交易在前', ($buyer[0]['group'] ?? '') === 'commercial');
sf_check('视角切换不丢 facet', count($engineer) === count($buyer));

// -------------------------------------------------- 3. 分面计数
echo PHP_EOL . '[3/5] 分面计数与筛选' . PHP_EOL;
$rows = MaterialFacetSource::rows('resistor');
sf_check('样本可读', count($rows) > 0, (string) count($rows));
$meta = MaterialCategory::find('resistor');
$subs = is_array($meta['subs'] ?? null) ? $meta['subs'] : [];
$idx = MaterialFacetIndex::build($rows, 'resistor', [], 'engineer', $subs);
sf_check('未筛选全命中', $idx['matched'] === $idx['total'] && $idx['total'] === count($rows));

$resOpts = [];
foreach ($idx['groups'] as $g) {
    if ($g['key'] === 'resistance') {
        foreach ($g['options'] as $o) {
            $resOpts[$o['id']] = $o['count'];
        }
    }
}
sf_check('阻值分档有计数', $resOpts !== [] && array_sum($resOpts) > 0, json_encode($resOpts));

$pick = (string) array_key_first($resOpts);
$sel = ['resistance' => [$pick]];
$idx2 = MaterialFacetIndex::build($rows, 'resistor', $sel, 'engineer', $subs);
sf_check('单选后命中=该档计数', $idx2['matched'] === $resOpts[$pick], $idx2['matched'] . ' vs ' . $resOpts[$pick]);
$filtered = MaterialFacetIndex::filter($rows, 'resistor', $sel);
sf_check('filter 与 count 一致', count($filtered) === $resOpts[$pick]);
sf_check('本组计数不受本组选择影响', $resOpts === (function () use ($idx2): array {
    $out = [];
    foreach ($idx2['groups'] as $g) {
        if ($g['key'] === 'resistance') {
            foreach ($g['options'] as $o) {
                $out[$o['id']] = $o['count'];
            }
        }
    }
    return $out;
})());

// 跨组 AND：选一个阻值档 + 一个引脚/封装档，结果应 ≤ 单条件
$fpOpts = [];
foreach ($idx['groups'] as $g) {
    if ($g['key'] === 'footprint') {
        foreach ($g['options'] as $o) {
            $fpOpts[$o['id']] = $o['count'];
        }
    }
}
if ($fpOpts !== []) {
    $fpPick = (string) array_key_first($fpOpts);
    $andSel = ['resistance' => [$pick], 'footprint' => [$fpPick]];
    $idx3 = MaterialFacetIndex::build($rows, 'resistor', $andSel, 'engineer', $subs);
    sf_check('跨组 AND 收窄', $idx3['matched'] <= min($resOpts[$pick], $fpOpts[$fpPick]));
    $both = MaterialFacetIndex::filter($rows, 'resistor', $andSel);
    sf_check('AND 过滤结果一致', count($both) === $idx3['matched']);
}

// 零结果 + 建议
$zeroSel = ['resistance' => ['lt10'], 'tolerance' => ['t05'], 'footprint' => ['0402']];
$idxZero = MaterialFacetIndex::build($rows, 'resistor', $zeroSel, 'engineer', $subs);
if ($idxZero['matched'] === 0) {
    sf_check('零结果给出建议', is_array($idxZero['zero']) && ($idxZero['zero']['hint'] ?? '') !== '');
} else {
    sf_check('零结果用例仍可命中（跳过建议断言）', true);
}

// -------------------------------------------------- 4. 规格直达
echo PHP_EOL . '[4/5] 规格直达' . PHP_EOL;
$q1 = MaterialFacetIndex::fromQuery('0402 10k 1%', 'resistor');
sf_check('0402 → 封装', ($q1['selected']['footprint'] ?? []) === ['0402']);
sf_check('10k 落入 1k–10k 档', ($q1['selected']['resistance'] ?? []) === ['1k_10k'], json_encode($q1['selected']));
sf_check('1% → 精度档', ($q1['selected']['tolerance'] ?? []) === ['t1']);
sf_check('无未识别 token', $q1['unmatched'] === []);

$q2 = MaterialFacetIndex::fromQuery('25v 100nf sot-23', 'capacitor');
sf_check('25v → 耐压档', isset($q2['selected']['voltage']));
sf_check('100nf → 容值档', isset($q2['selected']['capacitance']));
sf_check('sot-23 识别为封装', ($q2['selected']['footprint'] ?? []) === ['SOT-23'], json_encode($q2['selected']));

$q3 = MaterialFacetIndex::fromQuery('乱码xyz', 'resistor');
sf_check('无法识别进 unmatched', $q3['unmatched'] !== [] && $q3['selected'] === []);

// -------------------------------------------------- 5. URL 与摘要
echo PHP_EOL . '[5/5] URL 与摘要' . PHP_EOL;
$qs = MaterialFacetSource::query(['resistance' => ['1k_10k'], 'footprint' => ['0402']]);
sf_check('URL 含 f 参数', str_contains($qs, 'f%5Bresistance%5D%5B0%5D=1k_10k'), $qs);
$toggled = MaterialFacetIndex::toggled(['resistance' => ['1k_10k']], 'resistance', '1k_10k');
sf_check('再点一次取消选择', $toggled === []);
$kept = MaterialFacetIndex::toggled(['resistance' => ['1k_10k']], 'footprint', '0402');
sf_check('不同组保留原选择', ($kept['resistance'] ?? []) === ['1k_10k'] && ($kept['footprint'] ?? []) === ['0402']);
sf_check('withoutGroup 移除整组', MaterialFacetIndex::withoutGroup(['resistance' => ['a'], 'footprint' => ['b']], 'resistance') === ['footprint' => ['b']]);

$chips = MaterialFacetIndex::keySpecs($rows[0], 'resistor', 4);
sf_check('卡片关键规格有值', $chips !== [] && isset($chips[0]['label'], $chips[0]['value']));
$panel = MaterialSpecPanel::build([
    'title' => 'TE 170364-1 连接器 4Pin 2.54mm 直插',
    'package' => '直插 · 4Pin · 2.54mm',
    'specs' => [['额定电流', '3A'], ['额定电压', '250V'], ['工作温度', '-40°C ~ +105°C'], ['RoHS', '符合']],
], '');
sf_check('详情页猜品类=连接器', $panel['category'] === 'connector', $panel['category']);
sf_check('详情页关键规格≥2', count($panel['strip']) >= 2, json_encode($panel['strip'], JSON_UNESCAPED_UNICODE));
sf_check('同类跳转指向品类页', ($panel['same'][0]['href'] ?? '') !== '' && str_starts_with((string) $panel['same'][0]['href'], '/category/'));
$labels = array_map(static fn (array $s): string => (string) $s['label'], $panel['strip']);
sf_check('连接器先看间距与 Pin 数', in_array('间距', $labels, true) && in_array('Pin 数', $labels, true), implode(',', $labels));

// -------------------------------------------------- 6. 交易维度（DB 行形状）
echo PHP_EOL . '[6/6] 交易维度分面（模拟库内行）' . PHP_EOL;
$dbRows = [
    ['listing_id' => 1, 'title' => 'RES 10K 0402 1%', 'name' => 'RES 10K 0402 1%', 'description' => '', 'part_number' => 'R-1',
     'subcategory_key' => 'chip_resistor', 'price' => 0.05, 'quantity' => 500, 'moq' => 10, 'lead_time_days' => 2,
     'item_condition' => 'surplus', 'grade' => 'A', 'warranty_days' => 30, 'store_name' => '甲商家', 'store_slug' => 'a', 'store_rating' => 4.8,
     'attrs' => ['value' => '10KOHM', 'package' => 'SMD']],
    ['listing_id' => 2, 'title' => 'RES 1K 0603 5%', 'name' => 'RES 1K 0603 5%', 'description' => '', 'part_number' => 'R-2',
     'subcategory_key' => 'chip_resistor', 'price' => 5.0, 'quantity' => 5000, 'moq' => 100, 'lead_time_days' => 10,
     'item_condition' => 'new', 'grade' => 'A', 'warranty_days' => 90, 'store_name' => '乙商家', 'store_slug' => 'b', 'store_rating' => 4.2,
     'attrs' => ['value' => '1KOHM', 'package' => 'SMD']],
    ['listing_id' => 3, 'title' => 'RES 470K 0805 10%', 'name' => 'RES 470K 0805 10%', 'description' => '', 'part_number' => 'R-3',
     'subcategory_key' => 'chip_resistor', 'price' => 500.0, 'quantity' => 20, 'moq' => 1, 'lead_time_days' => 20,
     'item_condition' => 'used', 'grade' => 'C', 'warranty_days' => 0, 'store_name' => '丙商家', 'store_slug' => 'c', 'store_rating' => 0.0,
     'attrs' => ['value' => '470KOHM', 'package' => 'DIP']],
];
$idxDb = MaterialFacetIndex::build($dbRows, 'resistor', [], 'buyer', $subs);
$priceOpts = [];
$condOpts = [];
$leadOpts = [];
foreach ($idxDb['groups'] as $g) {
    if ($g['key'] === 'price') {
        foreach ($g['options'] as $o) { $priceOpts[$o['id']] = $o['count']; }
    }
    if ($g['key'] === 'condition') {
        foreach ($g['options'] as $o) { $condOpts[$o['id']] = [$o['label'], $o['count']]; }
    }
    if ($g['key'] === 'lead') {
        foreach ($g['options'] as $o) { $leadOpts[$o['id']] = $o['count']; }
    }
}
sf_check('价格带分档计数', ($priceOpts['p1'] ?? 0) === 1 && ($priceOpts['p3'] ?? 0) === 1 && ($priceOpts['p5'] ?? 0) === 1, json_encode($priceOpts));
sf_check('交期分档计数', ($leadOpts['l3'] ?? 0) === 1 && ($leadOpts['l14'] ?? 0) === 1 && ($leadOpts['l30'] ?? 0) === 1, json_encode($leadOpts));
sf_check('成色中文化', ($condOpts['surplus'][0] ?? '') === '余料' && ($condOpts['new'][0] ?? '') === '全新', json_encode($condOpts, JSON_UNESCAPED_UNICODE));
sf_check('采购视角交易组在前', ($idxDb['groups'][0]['group'] ?? '') === 'commercial', (string) ($idxDb['groups'][0]['group'] ?? ''));
$idxPrice = MaterialFacetIndex::build($dbRows, 'resistor', ['price' => ['p3']], 'buyer', $subs);
sf_check('按价格带筛选命中 1 条', $idxPrice['matched'] === 1, (string) $idxPrice['matched']);
$idxCond = MaterialFacetIndex::build($dbRows, 'resistor', ['condition' => ['new']], 'quality', $subs);
sf_check('按成色筛选命中 1 条', $idxCond['matched'] === 1, (string) $idxCond['matched']);

// -------------------------------------------------- 7. 查询理解 / 策略 / 排序
echo PHP_EOL . '[7/7] 查询理解与训练策略' . PHP_EOL;
$num = static fn (string $t): array => SpecQueryParser::number($t) ?? [NAN, '?'];
sf_check('RKM 4k7 → 4700Ω', abs($num('4k7')[0] - 4700.0) < 1e-6, json_encode($num('4k7')));
sf_check('RKM 2R2 → 2.2Ω', abs($num('2R2')[0] - 2.2) < 1e-6, json_encode($num('2R2')));
sf_check('RKM 1n0 → 1nF', abs($num('1n0')[0] - 1e-9) < 1e-15, json_encode($num('1n0')));
sf_check('RKM 0r1 → 0.1Ω', abs($num('0r1')[0] - 0.1) < 1e-9, json_encode($num('0r1')));
sf_check('大小写区分 M/m', abs($num('2.5M')[0] - 2.5e6) < 1.0 && abs($num('2.5m')[0] - 2.5e-3) < 1e-9, json_encode([$num('2.5M'), $num('2.5m')]));
sf_check('容量 512mb → 512Mb', abs($num('512mb')[0] - 5.12e8) < 1.0, json_encode($num('512mb')));
sf_check('sot23 识别封装', MaterialSpecParser::footprint('sot23') === 'SOT-23');
$q4 = MaterialFacetIndex::fromQuery('4k7 0603', 'resistor');
sf_check('4k7 进入 1k–10k 档', ($q4['selected']['resistance'] ?? []) === ['1k_10k'], json_encode($q4['selected']));
sf_check('0603 进入封装档', ($q4['selected']['footprint'] ?? []) === ['0603']);
$q5 = MaterialFacetIndex::fromQuery('512mb bga84', 'memory');
sf_check('512mb 进入 256Mb–1Gb 档', ($q5['selected']['capacity'] ?? []) === ['256m_1g'], json_encode($q5['selected']));

sf_check('策略可读取', is_array(MaterialFacetPolicy::all()) && MaterialFacetPolicy::chips() >= 0);
sf_check('策略有 24 类顺序', count(MaterialFacetPolicy::specOrder('resistor')) > 0 && MaterialFacetPolicy::specOrder('connector') !== []);
sf_check('策略摘要含轮次', str_contains(MaterialFacetPolicy::summary(), '轮'), MaterialFacetPolicy::summary());
sf_check('排序模式合法', in_array(MaterialFacetPolicy::rank(), ['price', 'lead', 'persona'], true), MaterialFacetPolicy::rank());

$rankRows = [
    ['price' => 9.0, 'lead_time_days' => 9, 'grade' => 'C', 'item_condition' => 'used'],
    ['price' => 5.0, 'lead_time_days' => 2, 'grade' => 'A', 'item_condition' => 'new'],
    ['price' => 7.0, 'lead_time_days' => 5, 'grade' => 'B', 'item_condition' => 'surplus'],
];
$buyerRank = MaterialFacetRanker::sort($rankRows, 'persona', 'buyer');
sf_check('采购排序：交期优先', $buyerRank[0]['lead_time_days'] === 2, (string) $buyerRank[0]['lead_time_days']);
$qualityRank = MaterialFacetRanker::sort($rankRows, 'persona', 'quality');
sf_check('质检排序：A 级优先', $qualityRank[0]['grade'] === 'A', (string) $qualityRank[0]['grade']);
$engineerRank = MaterialFacetRanker::sort($rankRows, 'persona', 'engineer');
sf_check('工程师排序：A 级优先', $engineerRank[0]['grade'] === 'A');
$priceRank = MaterialFacetRanker::sort($rankRows, 'price');
sf_check('显式价格排序不受角色影响', $priceRank[0]['price'] === 5.0);
$learned = MaterialFacetPolicy::specOrder('resistor');
$idxPolicy = MaterialFacetIndex::build($rows, 'resistor', [], 'engineer', $subs);
sf_check('分面首组遵循学到的顺序', ($idxPolicy['groups'][0]['key'] ?? '') === ($learned[0] ?? ''), (string) ($idxPolicy['groups'][0]['key'] ?? ''));

echo PHP_EOL . '结果：' . $pass . ' 通过 / ' . $fail . ' 失败' . PHP_EOL;
exit($fail === 0 ? 0 : 1);
