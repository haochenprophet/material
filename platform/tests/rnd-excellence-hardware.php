<?php
declare(strict_types=1);
/**
 * 笔电硬件 NPI 门禁纯函数测试（迭代2）。
 * 覆盖：6 gates、取舍表、原型轮次、热/电池、SKU 删除、可维修性、告警与确定性。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function hw_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}
$engine = new RndExcellenceEngine([], '2026-12-08 09:00:00');
$full = [
    'tradeoffs' => [[
        'decision' => '电池不可换', 'option_a' => '可换电池', 'option_b' => '一体电池',
        'cost_delta' => -12.5, 'impact' => '厚度 -1.2mm，续航 +2h', 'dropped' => '可换电池仓',
    ]],
    'prototype_rounds' => 3,
    'thermal' => ['validated' => true, 'max_surface_c' => 43.5],
    'battery' => ['validated' => true, 'wh' => 70, 'hours' => 12],
    'new_sku' => true,
    'sku_deletion' => '取消 13 英寸旧模具',
    'serviceability' => ['decision' => 'sealed', 'reason' => '一体成型优先，键盘/电池走返厂'],
];
$r = $engine->hardwareReadiness($full);
hw_check('完整输入 ready=true', $r['ready'] === true && $r['blockers'] === []);
hw_check('完整输入 6/6 gates', $r['complete'] === 6 && $r['total'] === 6);
hw_check('GATES 常量 6 项', count(RndExcellenceEngine::HARDWARE_GATES) === 6);
hw_check('空输入 ready=false 且 6 blockers', ($empty = $engine->hardwareReadiness([]))['ready'] === false && count($empty['blockers']) === 6);
hw_check('空输入 complete=0', $empty['complete'] === 0);
hw_check('取舍缺 option_b 阻断', !$engine->hardwareReadiness(array_merge($full, ['tradeoffs' => [[
    'decision' => 'x', 'option_a' => 'a', 'option_b' => '', 'impact' => 'i',
]]]))['ready']);
hw_check('原型 1 轮阻断', !$engine->hardwareReadiness(array_merge($full, ['prototype_rounds' => 1]))['ready']);
hw_check('原型 2 轮通过', $engine->hardwareReadiness(array_merge($full, ['prototype_rounds' => 2]))['ready']);
hw_check('热 46℃ 阻断', !$engine->hardwareReadiness(array_merge($full, ['thermal' => ['validated' => true, 'max_surface_c' => 46]]))['ready']);
hw_check('热未验证阻断', !$engine->hardwareReadiness(array_merge($full, ['thermal' => ['validated' => false, 'max_surface_c' => 43]]))['ready']);
hw_check('电池缺小时数阻断', !$engine->hardwareReadiness(array_merge($full, ['battery' => ['validated' => true, 'wh' => 70, 'hours' => 0]]))['ready']);
hw_check('新增 SKU 未删阻断', !$engine->hardwareReadiness(array_merge($full, ['sku_deletion' => '']))['ready']);
hw_check('未新增 SKU 无需删除', $engine->hardwareReadiness(array_merge($full, ['new_sku' => false, 'sku_deletion' => '']))['ready']);
hw_check('可维修性非法决策阻断', !$engine->hardwareReadiness(array_merge($full, ['serviceability' => ['decision' => 'unknown', 'reason' => 'x']]))['ready']);
hw_check('可维修性无理由阻断', !$engine->hardwareReadiness(array_merge($full, ['serviceability' => ['decision' => 'sealed', 'reason' => '']]))['ready']);
$warn = $engine->hardwareReadiness(array_merge($full, ['tradeoffs' => [[
    'decision' => 'd', 'option_a' => 'a', 'option_b' => 'b', 'impact' => 'i', 'dropped' => '',
]]]));
hw_check('取舍未记录被删项产生 warning', $warn['ready'] === true && count($warn['warnings']) === 1);
hw_check('hardwareGateBlockers 与 readiness 一致', $engine->hardwareGateBlockers([]) === $empty['blockers']);
hw_check('结果确定', $engine->hardwareReadiness($full) === $engine->hardwareReadiness($full));
$claimsFull = array_merge($full, ['claims' => [['claim' => '18h', 'source' => 'report.pdf', 'boundary' => 'office/150nit', 'verifier' => 'third_party']]]);
$claimsResult = $engine->hardwareReadiness($claimsFull);
hw_check('完整声明只读展示且不影响 ready', ($claimsResult['claim_verification']['verified'] ?? 0) === 1 && $claimsResult['ready'] === true);
$claimsSelf = $engine->hardwareReadiness(array_merge($full, ['claims' => [['claim' => '18h', 'source' => 'pr', 'boundary' => 'office', 'verifier' => 'vendor']]]));
hw_check('自述声明告警但不阻断', ($claimsSelf['claim_verification']['self_reported'] ?? 0) === 1
    && $claimsSelf['ready'] === true && in_array(true, array_map(static fn (string $w): bool => str_contains($w, '自述'), $claimsSelf['warnings']), true));
hw_check('非数组取舍行被忽略', $engine->hardwareReadiness(array_merge($full, ['tradeoffs' => ['bad', ['decision' => 'd', 'option_a' => 'a', 'option_b' => 'b', 'impact' => 'i']]]))['ready']);
hw_check('cost_delta 保留', $r['tradeoffs'][0]['cost_delta'] === -12.5);
hw_check('gate 结构含 key/label/status/detail', $r['gates'][0]['key'] === 'tradeoff_table' && isset($r['gates'][0]['label'], $r['gates'][0]['status'], $r['gates'][0]['detail']));
hw_check('空取舍表阻断', !$engine->hardwareReadiness(array_merge($full, ['tradeoffs' => []]))['ready']);
$sustainedFull = array_merge($full, [
    'sustained_load' => ['load_minutes' => 45, 'max_surface_c' => 43, 'battery_hours' => 6.5, 'throttled' => false],
    'repair_evidence' => ['disassembly_steps' => 8, 'key_parts_reachable' => true, 'tools' => ['PH0', 'spudger'], 'fasteners_standard' => true],
]);
hw_check('持续负载+可维修证据完整时 ready', $engine->hardwareReadiness($sustainedFull)['ready'] === true);
$sustainedThrottled = $sustainedFull;
$sustainedThrottled['sustained_load']['throttled'] = true;
$throttledResult = $engine->hardwareReadiness($sustainedThrottled);
hw_check('持续负载降频阻断', $throttledResult['ready'] === false && in_array('热验证未通过：持续负载需≥30 分钟、表面≤45℃ 且不降频（当前 45 分钟 / 43℃ / 降频）', $throttledResult['blockers'], true));
$repairMissingTools = $sustainedFull;
$repairMissingTools['repair_evidence']['tools'] = [];
$repairResult = $engine->hardwareReadiness($repairMissingTools);
hw_check('可维修证据缺工具阻断', $repairResult['ready'] === false && in_array('可维修性决策未通过：可维修证据需≥5 步、关键件可达、工具清单、标准紧固件', $repairResult['blockers'], true));
$batteryShort = $sustainedFull;
$batteryShort['sustained_load']['battery_hours'] = 4.0;
hw_check('持续负载续航不足阻断', $engine->hardwareReadiness($batteryShort)['ready'] === false);
$modular = $sustainedFull;
$modular['tradeoffs'] = [[
    'decision' => '模块化接口', 'option_a' => '模块化', 'option_b' => '焊接',
    'cost_delta' => 8, 'impact' => '厚度 +0.4mm，重量 +30g', 'dropped' => '一体成型',
    'modular' => true, 'thickness_delta_mm' => 0.4, 'weight_delta_g' => 30, 'connector_cycles' => 15000,
]];
hw_check('模块化结构账完整时 ready', $engine->hardwareReadiness($modular)['ready'] === true);
$modularMissing = $modular;
unset($modularMissing['tradeoffs'][0]['connector_cycles']);
$modularResult = $engine->hardwareReadiness($modularMissing);
hw_check('模块化缺连接器寿命阻断', $modularResult['ready'] === false && in_array('硬件取舍表未通过：缺少决策/A/B 方案/影响；模块化取舍需厚度/重量/连接器寿命（≥10000）', $modularResult['blockers'], true));
$serviceLife = array_merge($sustainedFull, [
    'spare_parts_years' => 7,
    'manual_available' => true,
    'key_modules_replaceable' => true,
    'regulatory_scope' => ['status' => 'applies', 'note' => 'EU ESPR 适用性法务确认'],
]);
hw_check('服务寿命/法规口径完整 ready', $engine->hardwareReadiness($serviceLife)['ready'] === true);
$shortParts = $serviceLife;
$shortParts['spare_parts_years'] = 3;
hw_check('备件年限不足阻断', $engine->hardwareReadiness($shortParts)['ready'] === false);
$noManual = $serviceLife;
$noManual['manual_available'] = false;
hw_check('维修手册缺失阻断', $engine->hardwareReadiness($noManual)['ready'] === false);
$badScope = $serviceLife;
$badScope['regulatory_scope'] = ['status' => 'applies', 'note' => ''];
hw_check('法规口径缺备注阻断', $engine->hardwareReadiness($badScope)['ready'] === false);
$batteryGood = array_merge($serviceLife, ['battery_replaceable_by_user' => true, 'battery_applies_date' => '2027-02-18', 'battery_exception_note' => '']);
hw_check('电池用户可更换完整 ready', $engine->hardwareReadiness($batteryGood)['ready'] === true);
$batteryNoException = array_merge($serviceLife, ['battery_replaceable_by_user' => false, 'battery_applies_date' => '2027-02-18', 'battery_exception_note' => '']);
hw_check('电池不可更换缺例外阻断', $engine->hardwareReadiness($batteryNoException)['ready'] === false);
$batteryException = array_merge($serviceLife, ['battery_replaceable_by_user' => false, 'battery_applies_date' => '2027-02-18', 'battery_exception_note' => 'legal exception confirmed']);
hw_check('电池不可更换有例外证据 ready', $engine->hardwareReadiness($batteryException)['ready'] === true);
$batteryBadDate = array_merge($serviceLife, ['battery_replaceable_by_user' => true, 'battery_applies_date' => '2027/02/18']);
hw_check('电池适用日格式非法阻断', $engine->hardwareReadiness($batteryBadDate)['ready'] === false);
$batteryImpossibleDate = array_merge($serviceLife, ['battery_replaceable_by_user' => true, 'battery_applies_date' => '2027-02-30']);
hw_check('电池适用日日历非法阻断', $engine->hardwareReadiness($batteryImpossibleDate)['ready'] === false);
hw_check('npiGateBlockers 未知名程序仍返回硬件阻断', count($engine->npiGateBlockers('missing', [])) === 6);
hw_check('npiGateBlockers 含取舍阻断文本', in_array('硬件取舍表未通过：缺少决策/A/B 方案/影响；模块化取舍需厚度/重量/连接器寿命（≥10000）', $engine->npiGateBlockers('missing', []), true));
hw_check('npiGateBlockers 完整输入无硬件阻断', $engine->npiGateBlockers('missing', $full) === []);

$serviceFull = $engine->serviceReadiness(['service_kit' => ['parts' => true, 'tools' => true, 'manual' => true, 'diagnostics' => true], 'battery_replace_time_min' => 25]);
hw_check('服务四件套就绪', $serviceFull['ready'] === true && $serviceFull['complete'] === 4 && $serviceFull['battery_replace_time_min'] === 25);
$serviceMissing = $engine->serviceReadiness(['service_kit' => ['parts' => true]]);
hw_check('服务四件套缺失不静默通过', $serviceMissing['ready'] === false && in_array('manual', $serviceMissing['missing'], true));
hw_check('服务就绪不改变硬件门禁', $engine->hardwareReadiness($full)['ready'] === true);
$repairMeta = $engine->repairEvidenceMeta(['repair_evidence_meta' => ['score' => 88, 'source' => 'iFixit', 'method' => '2026', 'guarantee_years' => 3, 'spare_part_price_index' => 1.2]]);
hw_check('维修评分证据规范化', $repairMeta['score'] === 88.0 && $repairMeta['guarantee_years'] === 3 && $repairMeta['spare_part_price_index'] === 1.2);
$repairClamp = $engine->repairEvidenceMeta(['repair_evidence_meta' => ['score' => 120, 'guarantee_years' => -2]]);
hw_check('维修评分边界钳制', $repairClamp['score'] === 100.0 && $repairClamp['guarantee_years'] === 0 && $repairClamp['source'] === '');
$aiMeta = $engine->aiDesignMeta(['ai_design' => ['assisted' => true, 'tool' => 'CAD-AI', 'reviewer' => 'Engineer A', 'evidence' => 'EV-9', 'iterations' => 4]]);
hw_check('AI 设计证据规范化', $aiMeta['assisted'] === true && $aiMeta['tool'] === 'CAD-AI' && $aiMeta['iterations'] === 4);
$aiDefault = $engine->aiDesignMeta([]);
hw_check('AI 设计缺省不启用', $aiDefault['assisted'] === false && $aiDefault['tool'] === '' && $aiDefault['iterations'] === 0);
echo PHP_EOL . 'rnd-excellence-hardware 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
