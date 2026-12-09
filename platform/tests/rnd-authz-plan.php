<?php
declare(strict_types=1);
/**
 * 研发矩阵授权方案契约（只验证“评估稿存在且不越权改行为”）。
 */
$pass = 0;
$fail = 0;
function rap_check(string $label, bool $ok, string $detail = ''): void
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
$root = dirname(__DIR__);
$docPath = $root . '/docs/RND-MATRIX-AUTHZ-PLAN.md';
$doc = is_file($docPath) ? (string) file_get_contents($docPath) : '';
rap_check('方案文档存在', $doc !== '');
rap_check('包含现状与风险', str_contains($doc, '现状与风险') && str_contains($doc, 'rnd.view'));
rap_check('包含 A/B/C 选项', str_contains($doc, 'A. 程序成员授权') && str_contains($doc, 'B. 密级字段') && str_contains($doc, 'C. A+B'));
rap_check('包含最小实现切分', str_contains($doc, '最小实现切分') && str_contains($doc, '迁移 136'));
rap_check('包含产品决策问题', str_contains($doc, '需要产品决策的问题') && str_contains($doc, 'rnd.export'));
rap_check('明确本轮不改行为', str_contains($doc, '本轮不做') && str_contains($doc, '不改授权行为'));
rap_check('无删除操作语句', preg_match('/DELETE\s+FROM|DROP\s+(TABLE|DATABASE)|TRUNCATE\s+TABLE/i', $doc) !== 1);
$router = (string) file_get_contents($root . '/app/Router.php');
$pageData = (string) file_get_contents($root . '/app/Data/RndFunctionMatrixPageData.php');
rap_check('现有授权仍为 rnd.view/rnd.manage', str_contains($router, "permission' => 'rnd.view'") && str_contains($router, "Auth::can('rnd.manage')"));
rap_check('PageData 密级过滤为显式 opt-in', str_contains($pageData, 'enforce_secrecy')
    && str_contains($pageData, 'RndExcellencePageData::canViewSecrecy'));

echo PHP_EOL . 'rnd-authz-plan 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
