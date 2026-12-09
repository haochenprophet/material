<?php
declare(strict_types=1);

/**
 * 产品卓越工作台（Jobs 卓越迭代 5–9c）· 引擎/页面契约测试（QA 编写，独立断言）。
 *
 * 覆盖：五透镜/24 PI、评分规则、KPI、DRI 深度、评审 status、gateBlockers、131 四表/审计事件、密级映射/脱敏、V9-1 跨页密级回归。
 * 用法：php material/platform/tests/rnd-excellence-contract.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

ob_start();
$pass = 0;
$fail = 0;
function exc_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
/** @return array{html:string,code:int,fatal:string} */
function exc_render(string $path): array
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    $_POST = [];
    http_response_code(200);
    ob_start();
    $fatal = '';
    try { CuiRouter::dispatch(); } catch (Throwable $t) { $fatal = $t->getMessage(); }
    return ['html' => (string) ob_get_clean(), 'code' => http_response_code(), 'fatal' => $fatal];
}
function exc_kpi(string $html, string $label): string
{
    return preg_match('~<b>([^<]*)</b><span>' . preg_quote($label, '~') . '</span>~', $html, $m) === 1 ? $m[1] : '';
}
function exc_section(string $html, string $anchor, string $end = '</section>'): string
{
    $pos = strpos($html, $anchor);
    if ($pos === false) { return ''; }
    $stop = strpos($html, $end, $pos + strlen($anchor));
    return $stop === false ? substr($html, $pos) : substr($html, $pos, $stop - $pos);
}
function exc_rows(string $section): int { return max(0, substr_count($section, '<tr>') - 1); }
function exc_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (InvalidArgumentException) { return true; }
}

echo '产品卓越工作台 · 引擎/页面契约测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;
putenv('AUTH_SOURCE=demo');

// ---------------------------------------------------------------- 1. 模板/透镜/理念契约
$loaded = RndExcellencePageData::engine();
$engine = $loaded['engine'];
$programs = $engine->programs();
$kpis = $engine->kpis();
exc_check('PageData demo 回退（4 程序 / persisted=false / events 空键）',
    $loaded['source'] === 'demo_not_configured' && $loaded['persisted'] === false
    && count($programs) === 4 && array_key_exists('events', $loaded) && $loaded['events'] === []);
$lenses = $engine->lenses();
exc_check('五透镜顺序/标签/问题契约',
    array_column($lenses, 'code') === ['focus', 'craft', 'ownership', 'accountability', 'ship']
    && array_filter($lenses, static fn (array $l): bool => ($l['label'] ?? '') !== '' && ($l['question'] ?? '') !== '') === $lenses);
$principleCodes = array_column($engine->principles(), 'code');
$expectedCodes = [];
for ($i = 1; $i <= 24; $i++) { $expectedCodes[] = 'PI-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT); }
exc_check('24 条理念与五透镜映射（PI-01~24 各一次）',
    count($engine->principles()) === 24 && $principleCodes === $expectedCodes
    && (static function () use ($lenses): bool {
        $codes = [];
        foreach ($lenses as $lens) { $codes = array_merge($codes, (array) $lens['principles']); }
        $codes = array_values(array_unique($codes));
        sort($codes);
        $expected = [];
        for ($i = 1; $i <= 24; $i++) { $expected[] = 'PI-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT); }
        return $codes === $expected;
    })());
exc_check('阈值常量（90/75/60、Craft 80、维度 3、DRI 五维、密级四级）',
    RndExcellenceEngine::EXCELLENT_MIN === 90 && RndExcellenceEngine::STRONG_MIN === 75
    && RndExcellenceEngine::WATCH_MIN === 60 && RndExcellenceEngine::CRAFT_THRESHOLD === 80
    && RndExcellenceEngine::CRAFT_DIMENSION_MIN === 3
    && RndExcellenceEngine::DRI_SCOPES === ['stage', 'checks', 'tasks', 'risks', 'decisions']
    && RndExcellenceEngine::DRI_SCOPE_MAX_LENGTH === 120
    && RndExcellenceEngine::SECRECY_LEVELS === ['public', 'internal', 'confidential', 'secret']
    && RndExcellenceEngine::REVIEW_STATUSES === ['planned', 'done', 'late']);

// ---------------------------------------------------------------- 2. KPI / 评分规则
$expectedKpis = ['programs' => 4, 'active_programs' => 4, 'assessments' => 4, 'unassessed' => 0,
    'wip' => 4, 'wip_limit' => 3, 'dri_coverage' => 75, 'demo_coverage' => 75, 'craft_avg' => 73.0,
    'review_compliance' => 50, 'claim_consistency' => 57, 'claim_total' => 7, 'claim_verified' => 4,
    'ship_adherence' => 50, 'blockers' => 13, 'warnings' => 2];
$kpiBad = [];
foreach ($expectedKpis as $key => $value) { if (($kpis[$key] ?? null) !== $value) { $kpiBad[] = $key; } }
exc_check('KPI 口径（WIP/DRI/Demo/Craft/评审/Claim/Ship/阻断/警告）', $kpiBad === [], implode(',', $kpiBad));
exc_check('focus_index/WIP 规则（4/3=1.33，超限）',
    abs((float) $kpis['focus_index'] - round(4 / 3, 2)) < 0.001 && $kpis['wip_over_limit'] === true
    && $engine->focusPortfolio()['over_limit'] === true);
exc_check('PageData summary 与引擎 kpis 核心键一致',
    (int) $loaded['summary']['programs'] === 4 && (int) $loaded['summary']['wip'] === 4
    && (int) $loaded['summary']['dri_coverage'] === 75 && (int) $loaded['summary']['claim_consistency'] === 57);
$scoreExpect = ['1' => [100, 'excellent'], '2' => [80, 'strong'], '3' => [60, 'watch'], '4' => [20, 'risk']];
$scoreBad = [];
foreach ($programs as $program) {
    $pid = (string) $program['id'];
    $score = $engine->score($pid);
    [$want, $level] = $scoreExpect[$pid];
    $formula = max(0, min(100, 100 - 10 * count($score['blockers']) - 5 * count($score['warnings'])));
    if ($score['score'] !== $want || $score['level'] !== $level || $score['score'] !== $formula) { $scoreBad[] = $pid; }
}
exc_check('4 程序评分/等级与 100-10b-5w 公式', $scoreBad === [], implode(',', $scoreBad));
exc_check('评分卡透镜分 0-100/五键 + Craft 总分=round(五维×4)',
    (static function () use ($engine, $programs): bool {
        foreach ($programs as $program) {
            $pid = (string) $program['id'];
            $score = $engine->score($pid);
            if (array_keys($score['lenses']) !== RndExcellenceEngine::LENSES) { return false; }
            foreach ($score['lenses'] as $v) { if (!is_int($v) || $v < 0 || $v > 100) { return false; } }
            $a = $engine->assessment($pid);
            $sum = 0.0;
            foreach (RndExcellenceEngine::CRAFT_DIMENSIONS as $dim) { $sum += (float) $a['craft'][$dim]; }
            if ($score['craft_total'] !== (int) round($sum * 4)) { return false; }
        }
        return true;
    })());
exc_check('Craft/红线阻断语义（P3 红线、P4 维度<3）',
    (bool) array_filter($engine->score('3')['blockers'], static fn (string $m): bool => str_contains($m, '红线'))
    && (bool) array_filter($engine->score('4')['blockers'], static fn (string $m): bool => str_contains($m, 'Craft 维度低于')));
exc_check('Claim 缺证据/未验证逐条阻断（四程序对账）',
    (static function () use ($engine): bool {
        foreach (['1', '2', '3', '4'] as $pid) {
            $expected = 0;
            foreach ($engine->claims($pid) as $claim) {
                if (($claim['evidence'] ?? '') === '') { $expected++; }
                if (empty($claim['verified'])) { $expected++; }
            }
            $actual = 0;
            foreach ($engine->score($pid)['blockers'] as $msg) { if (str_starts_with($msg, 'Claim')) { $actual++; } }
            if ($expected !== $actual) { return false; }
        }
        return true;
    })());
exc_check('DRI/Vision/Demo 阻断（P4 缺 DRI/Vision/Demo，P1 无阻断）',
    (static function () use ($engine): bool {
        $p4 = implode('|', $engine->score('4')['blockers']);
        return str_contains($p4, 'DRI') && str_contains($p4, 'Vision Brief') && str_contains($p4, 'Demo')
            && $engine->score('1')['blockers'] === [];
    })());

// ---------------------------------------------------------------- 3. 组合专注 / DRI / Ship / Claim / guidance
$focus = $engine->focusPortfolio();
exc_check('Focus WIP 超限 blocker + 放宽后解除',
    $focus['over_limit'] === true && str_contains(implode('|', $focus['blockers']), 'WIP')
    && (static function (): bool {
        $s = RndExcellencePageData::demoSnapshot();
        $s['wip_limit'] = 10;
        $e = new RndExcellenceEngine($s, '2026-12-07 10:00:00');
        return $e->focusPortfolio()['over_limit'] === false && $e->focusPortfolio()['blockers'] === [];
    })());
exc_check('Kill 1/Defer 2/Vision 75%/缺理由 warning',
    count($focus['kill']) === 1 && count($focus['defer']) === 2 && $focus['vision_completeness'] === 75
    && (bool) array_filter($focus['warnings'], static fn (string $m): bool => str_contains($m, '未记录理由')));
$dri = $engine->driMatrix();
exc_check('DRI 矩阵 4 行/覆盖率 5 维/P2 委员会风险/P4 未指派',
    count($dri) === 4 && $kpis['dri_coverage'] === 75
    && (bool) array_filter($dri, static fn (array $r): bool => $r['program_id'] === '2' && $r['committee_risk'] === true)
    && (bool) array_filter($dri, static fn (array $r): bool => $r['program_id'] === '4' && $r['dri'] === '')
    && ($dri[0]['dri_scope_coverage'] ?? 0) === 5);
$ship = $engine->shipReadiness();
exc_check('Ship 4 行：P1 按期/P2 延期缺理由 warning/adherence 50%',
    count($ship) === 4 && $ship[0]['on_time'] === true && $ship[1]['on_time'] === false
    && (bool) array_filter($ship[1]['warnings'], static fn (string $m): bool => str_contains($m, '延期'))
    && $kpis['ship_adherence'] === 50);
exc_check('Claim 7 条/已证 4/一致性 57%', count($engine->claims()) === 7 && $kpis['claim_total'] === 7
    && $kpis['claim_verified'] === 4 && $kpis['claim_consistency'] === 57);
exc_check('评审日历 8 场/合规率 50%/status 三态集合',
    count($engine->reviewCalendar()) === 8 && $kpis['review_compliance'] === 50
    && (static function () use ($engine): bool {
        $statuses = [];
        foreach ($engine->reviewCalendar() as $r) { $statuses[(string) $r['status']] = true; }
        return array_diff(array_keys($statuses), RndExcellenceEngine::REVIEW_STATUSES) === [];
    })());
$decisions = [];
foreach ($programs as $program) { $decisions[(string) $program['id']] = $engine->guidance((string) $program['id'])['recommended_decision']; }
exc_check('guidance 决策 GO/HOLD/REDESIGN/REDESIGN + owner 未指派',
    $decisions === ['1' => 'go', '2' => 'hold', '3' => 'redesign', '4' => 'redesign']
    && $engine->guidance('4')['owner'] === '未指派'
    && array_keys($engine->guidance('1')) === ['program_id', 'program_no', 'score', 'level', 'unassessed',
        'top_gaps', 'next_actions', 'recommended_decision', 'owner', 'blockers', 'warnings']);

// ---------------------------------------------------------------- 4. 引擎-页面 KPI/区块对账
Auth::attempt('admin@demo', 'demo123');
$page = exc_render('/rnd/excellence');
$pageHtml = $page['html'];
$pageKpi = [
    'Focus 专注' => (string) (int) round((float) $kpis['focus_index'] * 100) . '%',
    'Craft 匠心' => (string) (int) round((float) $kpis['craft_avg']),
    'Ownership 端到端' => (string) (int) $kpis['demo_coverage'] . '%',
    'Accountability 责任' => (string) (int) $kpis['dri_coverage'] . '%',
    'Ship 交付' => (string) (int) $kpis['ship_adherence'] . '%',
];
$kpiPageBad = [];
foreach ($pageKpi as $label => $expected) { if (exc_kpi($pageHtml, $label) !== $expected) { $kpiPageBad[] = $label; } }
exc_check('页面五透镜 KPI 与 kpis 对账', $page['code'] === 200 && $kpiPageBad === [], implode(',', $kpiPageBad));
exc_check('页面 WIP/Kill/Defer/Vision 统计对账',
    exc_kpi($pageHtml, 'WIP 上限') === '3' && exc_kpi($pageHtml, '在研项目') === '4'
    && exc_kpi($pageHtml, 'Kill 记录') === '1' && exc_kpi($pageHtml, 'Defer 记录') === '2'
    && exc_kpi($pageHtml, 'Vision Brief 完整率') === '75%');
$rowCases = ['<h3>DRI 矩阵</h3>' => 4, '<h3>卓越评分卡</h3>' => 4, '<h3>Demo 证据</h3>' => 4,
    '<h3>Ship 交付纪律</h3>' => 4, '<h3>Claim-Evidence 一致性</h3>' => 7, '<h3>保密与学习</h3>' => 4,
    '<h3>组合专注 Focus Portfolio</h3>' => 3];
$rowBad = [];
foreach ($rowCases as $anchor => $expected) {
    if (exc_rows(exc_section($pageHtml, $anchor)) !== $expected) { $rowBad[] = $anchor; }
}
exc_check('页面区块行数与引擎数据对账（DRI/评分卡/Demo/Ship/Claim/保密/组合）', $rowBad === [], implode(',', $rowBad));
exc_check('页面 24 PI 唯一编码 + 五透镜分组',
    (static function (string $html): bool {
        preg_match_all('/PI-\d{2}/', $html, $m);
        $unique = array_values(array_unique($m[0]));
        sort($unique);
        return count($unique) === 24 && str_contains($html, '<h3>24 理念速览</h3>');
    })($pageHtml));

// ---------------------------------------------------------------- 5. 未评估 / 构造校验 / 确定性
$snapshot = RndExcellencePageData::demoSnapshot();
$snapshot['programs'][] = ['id' => '5', 'program_no' => 'RDP-X-5', 'name' => '未评估程序',
    'industry' => 'laptop', 'status' => 'active', 'current_phase' => 'dvt'];
$unassessed = new RndExcellenceEngine($snapshot, '2026-12-07 10:00:00');
$u = $unassessed->score('5');
exc_check('未评估程序 40/risk/unassessed blocker/kpis.unassessed=1',
    $u['unassessed'] === true && $u['score'] === 40 && $u['level'] === 'risk'
    && (bool) array_filter($u['blockers'], static fn (string $m): bool => str_contains($m, 'unassessed'))
    && $unassessed->kpis()['unassessed'] === 1);
$fresh = static fn (): array => RndExcellencePageData::demoSnapshot();
exc_check('构造校验：WIP/程序 id/编号/阶段/评估引用/重复/评分越界',
    exc_throws(static fn () => new RndExcellenceEngine(['wip_limit' => 0]))
    && exc_throws(static fn () => new RndExcellenceEngine(['wip_limit' => 'x']))
    && exc_throws(static fn () => new RndExcellenceEngine(['programs' => 'x']))
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $p = $s['programs'][0]; $p['program_no'] = 'RDP-DUP'; $s['programs'][] = $p;
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $p = $s['programs'][0]; $p['id'] = '9'; $s['programs'][] = $p;
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $s['programs'][0]['current_phase'] = 'concept';
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static fn () => new RndExcellenceEngine(['programs' => RndExcellencePageData::demoSnapshot()['programs'], 'assessments' => [['program_id' => '99']]]))
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $s['assessments'][] = $s['assessments'][0];
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $s['assessments'][0]['craft']['simplicity'] = 6;
        return new RndExcellenceEngine($s);
    }));
exc_check('构造校验：组合动作/评审/保密/Claim/事件/时间',
    exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $s['focus_items'][] = ['id' => 9, 'program_id' => '1', 'action' => 'bet'];
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $s['reviews'][] = ['id' => 9, 'program_id' => '1', 'review_type' => 'bogus', 'review_date' => '2026-12-01'];
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $s['assessments'][0]['secrecy'] = 'top';
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $s['claims'][] = ['id' => 'C9', 'program_id' => '1', 'claim' => ''];
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static function () use ($fresh): RndExcellenceEngine {
        $s = $fresh(); $s['events'][] = ['id' => 'E1', 'program_id' => '1', 'entity_type' => 'bogus'];
        return new RndExcellenceEngine($s);
    })
    && exc_throws(static fn () => new RndExcellenceEngine(['programs' => []], 'not-a-date')));
exc_check('运行期校验：未知程序 score/assessment/guidance/claims 抛异常',
    exc_throws(static fn () => $engine->score('99')) && exc_throws(static fn () => $engine->assessment('99'))
    && exc_throws(static fn () => $engine->guidance('99')) && exc_throws(static fn () => $engine->claims('99')));
exc_check('快照确定性（两次 demoSnapshot/引擎 kpis/scores 一致）',
    (static function (): bool {
        $a = RndExcellencePageData::demoSnapshot();
        $b = RndExcellencePageData::demoSnapshot();
        $ea = new RndExcellenceEngine($a, '2026-12-07 10:00:00');
        $eb = new RndExcellenceEngine($b, '2026-12-07 10:00:00');
        return $ea->kpis() === $eb->kpis() && $ea->snapshot()['scores'] === $eb->snapshot()['scores'];
    })());

// ---------------------------------------------------------------- 6. DRI 深度契约
$driFull = true;
foreach ($programs as $program) {
    $pid = (string) $program['id'];
    $coverage = RndExcellencePageData::driCoverage($engine->assessment($pid));
    $score = $engine->score($pid);
    $matrixRow = array_values(array_filter($engine->driMatrix(), static fn (array $r): bool => (string) $r['program_id'] === $pid))[0] ?? [];
    if (array_keys($engine->assessment($pid)['dri_scopes']) !== RndExcellenceEngine::DRI_SCOPES
        || $coverage !== ['covered' => 5, 'total' => 5, 'missing' => [], 'percent' => 100]
        || ($score['dri_scope_coverage'] ?? -1) !== 5 || ($matrixRow['dri_scope_coverage'] ?? -1) !== 5) { $driFull = false; }
}
exc_check('demo 4 程序 DRI 全覆盖 5/5（评估/评分/矩阵一致）', $driFull);
$single = RndExcellencePageData::demoSnapshot();
$single['programs'] = [$single['programs'][0]];
$single['assessments'] = [$single['assessments'][0]];
$single['focus_items'] = [];
$single['reviews'] = [];
$single['claims'] = [];
$single['events'] = [];
unset($single['assessments'][0]['dri_scopes']);
$legacy = new RndExcellenceEngine($single, '2026-12-07 10:00:00');
exc_check('旧评估无 dri_scopes：95 分 warning、gateBlockers 空',
    $legacy->score('1')['score'] === 95
    && (bool) array_filter($legacy->score('1')['warnings'], static fn (string $m): bool => str_contains($m, 'DRI 仅到程序级'))
    && $legacy->gateBlockers('1') === []);
$partial = $single;
$partial['assessments'][0]['dri_scopes'] = ['stage' => '陈工', 'checks' => '陈工', 'tasks' => '', 'risks' => '', 'decisions' => ''];
$partialEngine = new RndExcellenceEngine($partial, '2026-12-07 10:00:00');
$partialCoverage = RndExcellencePageData::driCoverage($partialEngine->assessment('1'));
exc_check('DRI 部分 2/5：blocker + gateBlockers 均含覆盖不完整',
    $partialCoverage['covered'] === 2 && $partialCoverage['percent'] === 40
    && (bool) array_filter($partialEngine->score('1')['blockers'], static fn (string $m): bool => str_contains($m, 'DRI 覆盖不完整'))
    && (bool) array_filter($partialEngine->gateBlockers('1'), static fn (string $m): bool => str_contains($m, 'DRI 覆盖不完整')));
$driThrows = static function (mixed $scopes): bool {
    try {
        $s = RndExcellencePageData::demoSnapshot();
        $s['assessments'][0]['dri_scopes'] = $scopes;
        new RndExcellenceEngine($s, '2026-12-07 10:00:00');
        return false;
    } catch (InvalidArgumentException) { return true; }
};
exc_check('dri_scopes 非法输入拒绝（非数组/数组值/超 120 字），未知键忽略',
    $driThrows('bad') && $driThrows(['stage' => ['x']]) && $driThrows(['stage' => str_repeat('长', 121)])
    && (static function (): bool {
        $s = RndExcellencePageData::demoSnapshot();
        $s['assessments'][0]['dri_scopes']['extra'] = 'X';
        return array_keys((new RndExcellenceEngine($s, '2026-12-07 10:00:00'))->assessment('1')['dri_scopes']) === RndExcellenceEngine::DRI_SCOPES;
    })());
exc_check('PageData driScopeDefinitions/driCoverage 公式',
    array_keys(RndExcellencePageData::driScopeDefinitions()) === RndExcellenceEngine::DRI_SCOPES
    && (RndExcellencePageData::driScopeDefinitions()['stage'] ?? '') === '阶段门'
    && RndExcellencePageData::driCoverage(['dri_scopes' => ['stage' => 'A', 'checks' => '', 'tasks' => 'B', 'risks' => '', 'decisions' => '']])
        === ['covered' => 2, 'total' => 5, 'missing' => ['检查项', '风险', '决策'], 'percent' => 40]);
exc_check('页面 DRI 深度对账（表单 5 输入/矩阵 5/5/评分卡 DRI 深度列）',
    str_contains($pageHtml, '<h3>DRI 深度（维护）</h3>')
    && (static function (string $html): bool {
        foreach (RndExcellenceEngine::DRI_SCOPES as $scope) { if (!str_contains($html, 'name="dri_' . $scope . '"')) { return false; } }
        return true;
    })($pageHtml) && str_contains($pageHtml, '<th scope="col">DRI 深度覆盖</th>')
    && substr_count($pageHtml, '5/5') >= 4 && str_contains($pageHtml, '<th scope="col">DRI 深度</th>'));
exc_check('评审 status KPI：done4/late1/planned3 + 页面状态维护选中=引擎',
    (static function () use ($engine): bool {
        $counts = [];
        foreach ($engine->reviewCalendar() as $r) { $counts[(string) $r['status']] = ($counts[(string) $r['status']] ?? 0) + 1; }
        ksort($counts);
        return $counts === ['done' => 4, 'late' => 1, 'planned' => 3];
    })()
    && (static function (string $html) use ($engine): bool {
        $source = [];
        foreach ($engine->reviewCalendar() as $r) { if (($r['source'] ?? '') === 'review') { $source[] = (string) $r['status']; } }
        preg_match_all('~name="status" aria-label="评审状态">(.*?)</select>~s', $html, $m);
        $selected = [];
        foreach ($m[1] as $options) { if (preg_match('~<option value="([a-z]+)" selected>~', $options, $mm) === 1) { $selected[] = $mm[1]; } }
        sort($source); sort($selected);
        return $selected === $source && str_contains($html, '状态维护');
    })($pageHtml));
exc_check('gateBlockers 聚合（P1 含 WIP 超限、未知程序空）',
    str_contains(implode('|', $engine->gateBlockers('1')), 'WIP 超限') && $engine->gateBlockers('404') === []);

// ---------------------------------------------------------------- 7. 131 四表 / 审计事件契约
$ddl131 = (string) file_get_contents(PLATFORM_PATH . '/database/131_rnd_excellence.sql');
preg_match_all('/CREATE TABLE IF NOT EXISTS\s+([a-z0-9_]+)/i', $ddl131, $tables131);
exc_check('131 四表对账 + event 列/双索引/无破坏',
    ($tables131[1] ?? []) === ['sc_rnd_excellence_assessment', 'sc_rnd_excellence_focus', 'sc_rnd_excellence_review', 'sc_rnd_excellence_event']
    && str_contains($ddl131, 'idx_rnd_excellence_event_program') && str_contains($ddl131, 'idx_rnd_excellence_event_action')
    && preg_match('/\b(FOREIGN\s+KEY|REFERENCES|ON\s+DELETE|DELETE|TRUNCATE|DROP|ALTER)\b/i', $ddl131) === 0);
$repoCode = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndExcellenceRepository.php');
$pageCode = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-excellence.php');
$actions = ['assessment_saved', 'focus_added', 'focus_archived', 'review_created', 'review_status_updated'];
$actionBad = [];
foreach ($actions as $action) { if (!str_contains($repoCode, "'" . $action . "'") || !str_contains($pageCode, "'" . $action . "'")) { $actionBad[] = $action; } }
exc_check('事件五类动作↔页面中文映射', $actionBad === [] && str_contains($pageCode, "'event' => '审计事件'"), implode(',', $actionBad));
exc_check('events() 契约（签名/limit 1–300/倒序/缺表降级返回空）',
    str_contains($repoCode, 'public function events(?int $programId = null, int $limit = 50): array')
    && str_contains($repoCode, '$limit = max(1, min(300, $limit));')
    && str_contains($repoCode, 'ORDER BY id DESC LIMIT ?')
    && str_contains($repoCode, 'catch (Throwable)'));
exc_check('事件同事务/payload 摘要无密钥/捕获降级',
    substr_count($repoCode, '$this->event(') >= 5
    && preg_match('/private function event\(int \$programId.*?catch \(Throwable(?:\s+\$\w+)?\).*?降级/s', $repoCode) === 1
    && !preg_match('/payload.*(password|token|secret|api_key)/i', $repoCode));
$upgradeScript = (string) file_get_contents(PLATFORM_PATH . '/bin/rnd-excellence-upgrade-dri.php');
exc_check('升级脚本幂等（ADD COLUMN dri_json + CREATE event，无删除）',
    str_contains($upgradeScript, 'ADD COLUMN dri_json')
    && str_contains($upgradeScript, 'CREATE TABLE IF NOT EXISTS sc_rnd_excellence_event')
    && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/i', $upgradeScript) === 0);

// ---------------------------------------------------------------- 8. 密级契约 + V9-1
$clearance = RndExcellencePageData::secrecyClearance();
exc_check('密级映射/标签/未知兜底/文档一致',
    $clearance === ['public' => 'rnd.view', 'internal' => 'rnd.view', 'confidential' => 'rnd.manage', 'secret' => 'rnd.excellence.secret']
    && RndExcellencePageData::secrecyLabel('public') === '公开' && RndExcellencePageData::secrecyLabel('secret') === '绝密'
    && RndExcellencePageData::secrecyLabel('') === '未知'
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-EXCELLENCE-DATA-MODEL.md'), 'public/internal/confidential/secret')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-EXCELLENCE-OPERATIONS.md'), 'rnd.excellence.secret'));
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$redact = RndExcellencePageData::redactAssessment($engine->assessment('1'), 'secret');
$npiMatrix = [RndExcellencePageData::canViewSecrecy('public'), RndExcellencePageData::canViewSecrecy('internal'),
    RndExcellencePageData::canViewSecrecy('confidential'), RndExcellencePageData::canViewSecrecy('secret')];
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdMatrix = [RndExcellencePageData::canViewSecrecy('public'), RndExcellencePageData::canViewSecrecy('internal'),
    RndExcellencePageData::canViewSecrecy('confidential'), RndExcellencePageData::canViewSecrecy('secret')];
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$adminMatrix = [RndExcellencePageData::canViewSecrecy('public'), RndExcellencePageData::canViewSecrecy('internal'),
    RndExcellencePageData::canViewSecrecy('confidential'), RndExcellencePageData::canViewSecrecy('secret')];
exc_check('redactAssessment 结构 + canViewSecrecy 角色矩阵',
    ($redact['restricted'] ?? false) === true && $redact['vision'] === [] && $redact['claims'] === []
    && $redact['dri_scopes'] === [] && ($redact['secrecy_label'] ?? '') === '绝密'
    && $npiMatrix === [true, true, false, false] && $rdMatrix === [true, true, true, false]
    && $adminMatrix === [true, true, true, true] && RndExcellencePageData::canViewSecrecy('unknown') === false);
exc_check('131 secrecy 列/repo 枚举/页面 4 级选项/写守卫文档',
    preg_match('/sc_rnd_excellence_assessment.*?secrecy VARCHAR\(16\) NOT NULL DEFAULT \'internal\'/s', $ddl131) === 1
    && str_contains($repoCode, "['public', 'internal', 'confidential', 'secret']")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-EXCELLENCE-OPERATIONS.md'), '写入侧同样按'));
$secrecyLabels = [RndExcellencePageData::assessmentSecrecy('1'), RndExcellencePageData::assessmentSecrecy('3'),
    RndExcellencePageData::assessmentSecrecy('2'), RndExcellencePageData::assessmentSecrecy('404')];
$adminView = [RndExcellencePageData::canViewProgramAssessment('1'), RndExcellencePageData::canViewProgramAssessment('3'),
    RndExcellencePageData::canViewProgramAssessment('2')];
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdView = [RndExcellencePageData::canViewProgramAssessment('1'), RndExcellencePageData::canViewProgramAssessment('3'),
    RndExcellencePageData::canViewProgramAssessment('2')];
$rdDetailP1 = exc_section(exc_render('/rnd/programs/1')['html'], '<h3>产品卓越门禁</h3>');
$rdDetailP3 = exc_section(exc_render('/rnd/programs/3')['html'], '<h3>产品卓越门禁</h3>');
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$npiView = [RndExcellencePageData::canViewProgramAssessment('1'), RndExcellencePageData::canViewProgramAssessment('3'),
    RndExcellencePageData::canViewProgramAssessment('2')];
$npiDetailP1 = exc_section(exc_render('/rnd/programs/1')['html'], '<h3>产品卓越门禁</h3>');
$npiDetailP2 = exc_section(exc_render('/rnd/programs/2')['html'], '<h3>产品卓越门禁</h3>');
exc_check('assessmentSecrecy/canViewProgramAssessment 矩阵（admin/rd/npi/未知）',
    $secrecyLabels === ['confidential', 'secret', 'internal', null]
    && $adminView === [true, true, true] && $rdView === [true, false, true]
    && $npiView === [false, false, true] && RndExcellencePageData::canViewProgramAssessment('404') === false);
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$adminDetailP1 = exc_section(exc_render('/rnd/programs/1')['html'], '<h3>产品卓越门禁</h3>');
$adminDetailP3 = exc_section(exc_render('/rnd/programs/3')['html'], '<h3>产品卓越门禁</h3>');
exc_check('详情面板与 PageData 对账（admin 100/60；rd P1 可见/P3 受限；npi P1 受限/P2=80）',
    str_contains($adminDetailP1, '总分 100 分') && str_contains($adminDetailP3, '总分 60 分')
    && str_contains($rdDetailP1, '总分 100 分') && str_contains($rdDetailP3, '密级受限（绝密）') && !str_contains($rdDetailP3, '总分')
    && str_contains($npiDetailP1, '密级受限（机密）') && !str_contains($npiDetailP1, '总分')
    && str_contains($npiDetailP2, '总分 80 分') && str_contains($npiDetailP2, 'badge-blue">优秀'));
$detailCode = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php');
exc_check('受限时详情不渲染 programScore（静态：secrecy→clearance 判定在前，受限分支无评分调用）',
    (static function (string $src): bool {
        $branchPos = strpos($src, 'if ($rndExcellenceRestricted) {');
        $elsePos = $branchPos === false ? false : strpos($src, '} else {', $branchPos);
        $restricted = ($branchPos === false || $elsePos === false) ? '' : substr($src, $branchPos, $elsePos - $branchPos);
        return strpos($src, 'RndExcellencePageData::assessmentSecrecy(') !== false
            && strpos($src, 'RndExcellencePageData::canViewSecrecy(') !== false
            && strpos($src, 'if (!$rndExcellenceRestricted') !== false
            && $restricted !== '' && !str_contains($restricted, 'programScore(')
            && str_contains($restricted, '密级受限（');
    })($detailCode));

// ---------------------------------------------------------------- 9. 页面级密级/审计/DRI/KPI 细分对账
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdPageHtml = exc_render('/rnd/excellence')['html'];
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$npiPageHtml = exc_render('/rnd/excellence')['html'];
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
exc_check('顶层密级提示 admin（四档）', str_contains($pageHtml, '当前账号（admin）可见密级：公开 / 内部 / 机密 / 绝密'));
exc_check('顶层密级提示 rd（三档）', str_contains($rdPageHtml, '当前账号（rd）可见密级：公开 / 内部 / 机密'));
exc_check('顶层密级提示 npi（两档）', str_contains($npiPageHtml, '当前账号（npi）可见密级：公开 / 内部'));
$adminScorecard = exc_section($pageHtml, '<h3>卓越评分卡</h3>');
$rdScorecard = exc_section($rdPageHtml, '<h3>卓越评分卡</h3>');
$npiScorecard = exc_section($npiPageHtml, '<h3>卓越评分卡</h3>');
exc_check('admin 评分卡 0 行受限（密级全见）', substr_count($adminScorecard, '密级受限') === 0);
exc_check('rd 评分卡 1 行受限（绝密）', substr_count($rdScorecard, '密级受限') === 1
    && str_contains($rdScorecard, '密级受限（绝密）'));
exc_check('npi 评分卡 2 行受限（机密+绝密）', substr_count($npiScorecard, '密级受限') === 2
    && str_contains($npiScorecard, '密级受限（机密）') && str_contains($npiScorecard, '密级受限（绝密）'));
exc_check('npi 页面无机密/绝密 claim/责任人泄漏（陈工/李工/整机续航/首年返修率=0）',
    !str_contains($npiPageHtml, '陈工') && !str_contains($npiPageHtml, '李工')
    && !str_contains($npiPageHtml, '整机续航 18 小时') && !str_contains($npiPageHtml, '首年返修率'));
exc_check('页面标签/排序 24 PI 五透镜标题齐全',
    (static function (string $html): bool {
        foreach (['Focus 专注', 'Craft 匠心', 'Ownership 端到端', 'Accountability 责任', 'Ship 交付'] as $h) {
            if (!str_contains($html, '<h3>' . $h . '</h3>')) { return false; }
        }
        return str_contains($html, '24 理念速览') && str_contains($html, '组合专注 Focus Portfolio')
            && str_contains($html, '操作审计') && str_contains($html, '指导面板');
    })($pageHtml));
exc_check('page 评分卡/DRI 矩阵行数与引擎一致（4/4）',
    exc_rows($adminScorecard) === 4 && exc_rows(exc_section($pageHtml, '<h3>DRI 矩阵</h3>')) === 4);
exc_check('page 阻断/警告提示与 kpis 一致（13/2）',
    str_contains($pageHtml, '阻断 ' . (int) $kpis['blockers'] . ' 项')
    && str_contains($pageHtml, '警告 ' . (int) $kpis['warnings'] . ' 项')
    && str_contains($pageHtml, '评估程序 4 个'));
exc_check('page DRI 深度覆盖列 4 行 5/5', substr_count(exc_section($pageHtml, '<h3>DRI 矩阵</h3>'), '5/5') === 4);
exc_check('page 评审状态维护表单 4 个/三态选项', substr_count($pageHtml, 'class="review-status-form"') === 4
    && str_contains($pageHtml, '<option value="planned"') && str_contains($pageHtml, '<option value="done"')
    && str_contains($pageHtml, '<option value="late"'));
exc_check('page 操作审计为空态且只读（demo events 空）',
    str_contains(exc_section($pageHtml, '<h3>操作审计</h3>'), '暂无审计事件'));
exc_check('page 审计动作映射/摘要截断静态',
    (static function () use ($pageCode): bool {
        foreach (['assessment_saved' => '评估保存', 'focus_added' => '组合专注新增', 'focus_archived' => '专注归档',
                     'review_created' => '评审创建', 'review_status_updated' => '评审状态更新'] as $a => $l) {
            if (!str_contains($pageCode, "'" . $a . "' => '" . $l . "'")) { return false; }
        }
        return str_contains($pageCode, 'mb_strlen($exAuditSummary') && str_contains($pageCode, '160');
    })());

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);
