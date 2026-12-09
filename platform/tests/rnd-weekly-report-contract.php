<?php
declare(strict_types=1);
/**
 * PMO 周报契约测试（只读、静态 + 纯函数）。
 * 覆盖：路由/权限/Content-Type/Content-Disposition、Markdown 结构、JSON 数据键、无中文 UI 残留。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function wrc_check(string $label, bool $ok, string $detail = ''): void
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
$router = (string) file_get_contents(dirname(__DIR__) . '/app/Router.php');
$md = RndFunctionMatrixPageData::weeklyMarkdown();
$json = RndFunctionMatrixPageData::weeklyReport();

wrc_check('Markdown 路由存在', str_contains($router, "if (\$path === '/rnd/disciplines/report'"));
wrc_check('JSON 路由存在', str_contains($router, "if (\$path === '/rnd/disciplines/report.json'"));
wrc_check('两个路由均要求登录+rnd.view', substr_count($router, "if (!Auth::can('rnd.view'))") >= 2
    && str_contains($router, "header('Location: ' . Cui::url('/login?next=/rnd/disciplines/report')"));
wrc_check('Markdown Content-Type', str_contains($router, 'text/markdown; charset=UTF-8'));
wrc_check('Markdown 下载文件名', str_contains($router, 'Content-Disposition: attachment; filename="rnd-weekly-'));
wrc_check('JSON Content-Type + no-store', str_contains($router, 'application/json; charset=UTF-8') && str_contains($router, "Cache-Control: no-store"));
wrc_check('JSON 未授权 401', str_contains($router, 'http_response_code(401)') && str_contains($router, "'error' => 'unauthorized'"));
wrc_check('JSON 包含 data.weeklyReport', str_contains($router, "'data' => RndFunctionMatrixPageData::weeklyReport(['finance'"));

wrc_check('Markdown 以标题开头', str_starts_with($md, '# R&D Weekly Report'));
foreach (['## Function matrix', '## Concept readiness', '## Finance', '## Laptop hardware gates', '## Next actions (read-only)', '## Finance actions (read-only)', '## Finance data quality (read-only)', '## Preflight summary (read-only)', '## NPI gate decisions (latest 5)'] as $section) {
    wrc_check('Markdown 含 ' . $section, str_contains($md, $section));
}
wrc_check('Markdown 无中文（UI 残留 0）', preg_match('/[\x{4e00}-\x{9fff}]/u', $md) !== 1);
$keys = ['generated_at', 'source', 'functions', 'items', 'done', 'coverage', 'blocked_items', 'gaps', 'concept_score', 'concept_label', 'concept_ready', 'concept_blockers', 'features_validated', 'features_total', 'finance_status', 'finance_budget', 'finance_spent', 'finance_forecast', 'finance_over_budget', 'hardware_total', 'hardware_ready', 'hardware_failed_keys', 'hardware_service_ready', 'repair_score_avg', 'hardware_ai_assisted', 'hardware_ai_reviewed', 'finance_trend_up', 'finance_trend_down', 'next_actions', 'finance_actions', 'finance_gaps', 'finance_consistency_warnings', 'preflight', 'gate_not_evaluated', 'npi_decisions'];
$missing = array_values(array_diff($keys, array_keys($json)));
wrc_check('JSON 数据键完整', $missing === [], implode(',', $missing));
wrc_check('JSON 数值类型稳定', is_int($json['functions']) && is_int($json['items']) && is_bool($json['concept_ready']) && is_bool($json['finance_over_budget']));
wrc_check('新增治理字段类型稳定', is_array($json['hardware_failed_keys']) && is_array($json['next_actions']) && is_array($json['npi_decisions']) && is_int($json['finance_trend_up']) && is_int($json['finance_trend_down']));
wrc_check('服务/维修评分证据字段', is_int($json['hardware_service_ready'])
    && ($json['repair_score_avg'] === null || is_float($json['repair_score_avg'])));
wrc_check('AI 证据字段类型/范围', is_int($json['hardware_ai_assisted']) && is_int($json['hardware_ai_reviewed'])
    && $json['hardware_ai_reviewed'] <= $json['hardware_ai_assisted']);
wrc_check('Markdown 含服务就绪/评分证据行', str_contains($md, 'Service-ready payloads:') && str_contains($md, 'Repair score avg (evidence only):')
    && str_contains($md, 'AI-assisted hardware payloads:'));
wrc_check('财务建议字段类型稳定', is_array($json['finance_actions']) && ($json['finance_actions'] === [] || (is_array($json['finance_actions'][0]) && isset($json['finance_actions'][0]['action'], $json['finance_actions'][0]['severity']))));
wrc_check('财务数据质量字段类型稳定', is_array($json['finance_gaps']) && is_array($json['finance_consistency_warnings']));
wrc_check('preflight 汇总字段类型稳定', is_array($json['preflight']) && isset($json['preflight']['hardware_total'], $json['preflight']['finance_alerts']));
wrc_check('gate_not_evaluated 汇总字段类型稳定', array_key_exists('gate_not_evaluated', $json) && is_array($json['gate_not_evaluated']) && is_int($json['preflight']['gate_not_evaluated']));

echo PHP_EOL . 'rnd-weekly-report-contract 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
