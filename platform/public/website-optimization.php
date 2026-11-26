<?php
declare(strict_types=1);

/**
 * 网站优化中心（后台工具页，登录 + admin.view 才能访问）。
 * - 查看 50000 条方案矩阵与落点 Top3
 * - 粘贴一段 HTML 做只读审计，映射到落地方案
 * 不写数据库；审计结果不改变线上页面。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Auth::check()) {
    header('Location: ' . Cui::url('/login?next=' . rawurlencode('/website-optimization.php')));
    exit;
}
if (!Auth::can('admin.view')) {
    http_response_code(403);
    echo '仅管理员可访问网站优化中心';
    exit;
}

$surfaces = WebsiteOptimizationSurfaces::byCode();
$summary = WebsiteOptimization50000::summary();
$selected = (string) ($_GET['surface'] ?? 'home');
if (!isset($surfaces[$selected])) {
    $selected = 'home';
}
$auditResult = null;
$plans = null;
$htmlInput = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
        http_response_code(403);
        $error = 'CSRF 校验失败，请刷新后重试。';
    } else {
        $htmlInput = (string) ($_POST['html'] ?? '');
        $surface = (string) ($_POST['surface'] ?? 'home');
        if (!isset($surfaces[$surface])) {
            $surface = 'home';
        }
        $selected = $surface;
        if (strlen($htmlInput) > 524288) {
            $error = 'HTML 片段最多 512KB。';
        } elseif (trim($htmlInput) === '') {
            $error = '请粘贴需要审计的 HTML。';
        } else {
            try {
                $auditResult = (new WebsiteAuditEngine())->audit($htmlInput, [], $selected);
                $plans = WebsiteOptimization50000::planForAudit($selected, $auditResult);
            } catch (Throwable $e) {
                $error = '审计失败：' . $e->getMessage();
            }
        }
    }
}

$top = WebsiteOptimization50000::evaluateSurface($selected, [], 3);
CuiLayout::start(['title' => '网站优化中心', 'active' => 'admin', 'variant' => 'admin']);
echo CuiPageHeader::render([
    'title' => '网站优化中心',
    'subtitle' => '50000 条方案 · 100 个落点 × 50 个检查点 × 10 个动作',
]);
if ($error !== '') {
    echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>';
}
echo '<section class="service-panel"><div class="section-head"><h3>矩阵总览</h3><span>只读工具</span></div>';
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['total'] . '</b><span>方案总数</span></div>';
echo '<div class="kpi"><b>' . (int) $summary['surfaces'] . '</b><span>网站落点</span></div>';
echo '<div class="kpi"><b>' . (int) $summary['checks'] . '</b><span>检查点</span></div>';
echo '<div class="kpi"><b>' . (int) $summary['actions'] . '</b><span>动作模式</span></div></div>';
echo '<p class="hint">优先级：P0 ' . (int) ($summary['by_priority']['P0'] ?? 0) . ' / P1 ' . (int) ($summary['by_priority']['P1'] ?? 0) . ' / P2 ' . (int) ($summary['by_priority']['P2'] ?? 0) . '</p></section>';

echo '<section class="service-panel"><div class="section-head"><h3>落点 Top3</h3><span>' . CuiHtml::e($surfaces[$selected]['label']) . '</span></div>';
echo '<form method="get" class="cat-filter"><label for="surface">切换落点</label><select id="surface" name="surface" class="input">';
foreach ($surfaces as $code => $surface) {
    echo '<option value="' . CuiHtml::e($code) . '"' . ($code === $selected ? ' selected' : '') . '>' . CuiHtml::e($surface['label'] . '（' . $surface['route'] . '）') . '</option>';
}
echo '</select> <button class="btn" type="submit">切换</button></form>';
echo '<div class="table-wrap"><table class="table"><thead><tr><th>ID</th><th>检查</th><th>动作</th><th>方案</th><th>指标</th><th>优先级</th></tr></thead><tbody>';
foreach ($top as $rule) {
    echo '<tr><td>' . CuiHtml::e($rule['id']) . '</td><td>' . CuiHtml::e($rule['check_label']) . '</td><td>' . CuiHtml::e($rule['action_label']) . '</td><td>' . CuiHtml::e($rule['plan']) . '</td><td>' . CuiHtml::e($rule['metric']) . '</td><td>' . CuiHtml::e($rule['priority']) . '</td></tr>';
}
echo '</tbody></table></div></section>';

echo '<section class="service-panel"><div class="section-head"><h3>页面 HTML 审计</h3><span>只读，不修改页面</span></div>';
echo '<form method="post" action="' . Cui::url('/website-optimization.php') . '">' . Cui::csrfField();
echo '<input type="hidden" name="surface" value="' . CuiHtml::e($selected) . '">';
echo '<div class="filter-group"><label for="html">粘贴页面 HTML（512KB 内）</label><textarea id="html" name="html" class="input" rows="8" placeholder="<!doctype html>...">' . CuiHtml::e($htmlInput) . '</textarea></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '开始审计', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
if (is_array($auditResult)) {
    echo '<div class="alert ' . (($auditResult['score'] ?? 0) >= 0.8 ? 'alert-ok' : 'alert-warn') . '">审计得分：' . CuiHtml::e((string) $auditResult['score']) . '；自动检查 ' . (int) $auditResult['auto_count'] . ' 项，人工/实验 ' . (int) $auditResult['manual_count'] . ' 项；失败 ' . count($auditResult['failed']) . ' 项。</div>';
    echo '<div class="table-wrap"><table class="table"><thead><tr><th>检查</th><th>状态</th><th>明细</th><th>Top 方案</th></tr></thead><tbody>';
    foreach ($auditResult['checks'] as $code => $check) {
        $plan = $plans['plans'][$code][0] ?? null;
        echo '<tr><td>' . CuiHtml::e($code . ' ' . $check['label']) . '</td><td>' . CuiHtml::e((string) $check['status']) . '</td><td>' . CuiHtml::e((string) $check['detail']) . '</td><td>' . CuiHtml::e($plan !== null ? $plan['plan'] : '-') . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</section>';
CuiLayout::end();
