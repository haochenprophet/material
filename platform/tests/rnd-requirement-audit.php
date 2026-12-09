<?php
declare(strict_types=1);
/**
 * 需求追踪契约：REQ-EXC 连续、DONE、无 TODO、反引号路径存在。
 */
$root = dirname(__DIR__);
$tracePath = $root . '/docs/TRACEABILITY.md';
$trace = is_file($tracePath) ? (string) file_get_contents($tracePath) : '';
$pass = 0;
$fail = 0;
function rat_check(string $label, bool $ok, string $detail = ''): void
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
rat_check('TRACEABILITY 存在', $trace !== '');
preg_match_all('/^\| (REQ-EXC-(\d{3})) \|(.*)$/m', $trace, $matches, PREG_SET_ORDER);
$rows = [];
foreach ($matches as $match) {
    $rows[(int) $match[2]] = $match[3];
}
rat_check('REQ-EXC-001..291 连续', count($rows) === 291 && array_keys($rows) === range(1, 291), (string) count($rows));
$missingDone = [];
$missingPath = [];
$todo = [];
$allowedPrefixes = ['docs/', 'tests/', 'bin/', 'app/', 'database/'];
foreach ($rows as $number => $row) {
    if (!str_contains($row, 'DONE')) {
        $missingDone[] = $number;
    }
    if (preg_match('/TODO|待定/i', $row) === 1) {
        $todo[] = $number;
    }
    if (preg_match_all('/`([^`]+)`/', $row, $tokens) !== false) {
        foreach ($tokens[1] as $token) {
            $token = trim($token);
            $isPath = false;
            foreach ($allowedPrefixes as $prefix) {
                if (str_starts_with($token, $prefix) && preg_match('/\.(md|php|sql)$/', $token) === 1) {
                    $isPath = true;
                    break;
                }
            }
            if ($isPath && !is_file($root . '/' . $token)) {
                $missingPath[] = $token;
            }
        }
    }
}
rat_check('全部 REQ 标记 DONE', $missingDone === [], implode(',', $missingDone));
rat_check('无 TODO/待定', $todo === [], implode(',', $todo));
rat_check('反引号路径存在', $missingPath === [], implode(',', array_unique($missingPath)));
rat_check('审计报告存在', is_file($root . '/docs/RND-REQUIREMENT-AUDIT-50.md'));
rat_check('验收清单/路线图/研究库存在', is_file($root . '/docs/JOBS-RND-ACCEPTANCE-CHECKLIST.md')
    && is_file($root . '/docs/RND-PROGRAM-ROADMAP.md') && is_file($root . '/docs/JOBS-LAPTOP-RND-RESEARCH.md'));

echo PHP_EOL . 'rnd-requirement-audit 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
