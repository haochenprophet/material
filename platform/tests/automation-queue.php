<?php
declare(strict_types=1);

/**
 * 自动化队列一致性测试。用法：php platform/tests/automation-queue.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "  PASS  {$name}" . PHP_EOL; }
    else { $fail++; echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL; }
}

echo '格物致知 automation queue tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$text = (string) file_get_contents(PLATFORM_PATH . '/docs/CONTINUATION-QUEUE.md');
preg_match_all('/^\|\s*(AUTO-\d{3})\s*\|[^|]*\|[^|]*\|\s*(DONE|PENDING|HUMAN|ACCEPTED|SKIP)\s*\|/m', $text, $m, PREG_SET_ORDER);
$counts = ['DONE' => 0, 'PENDING' => 0, 'HUMAN' => 0, 'ACCEPTED' => 0, 'SKIP' => 0];
$ids = [];
foreach ($m as $r) { $ids[] = $r[1]; $counts[$r[2]]++; }
check('50 条任务', count($m) === 50);
check('ID 唯一', count(array_unique($ids)) === 50);
check('状态合计 50', array_sum($counts) === 50);
check('DONE >= 30', $counts['DONE'] >= 30);
check('SKIP 在末尾', $counts['SKIP'] >= 1 && strpos($text, 'AUTO-049') > strpos($text, 'AUTO-040'));
check('无 HUMAN', $counts['HUMAN'] === 0);
check('队列状态脚本', is_file(PLATFORM_PATH . '/bin/queue-status.php'));
check('自动校验脚本', is_file(PLATFORM_PATH . '/bin/auto-validate.php'));
check('默认决策文档', is_file(PLATFORM_PATH . '/docs/AUTOMATION-DEFAULTS.md'));
check('人工清单', is_file(PLATFORM_PATH . '/docs/HUMAN-INTERVENTION.md'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
