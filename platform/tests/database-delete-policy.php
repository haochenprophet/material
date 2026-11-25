<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function del_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo '数据库删除人工确认规则 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$cases = [
    'DELETE 阻止' => ['DELETE FROM sc_project WHERE id=1', true],
    'TRUNCATE 阻止' => ['TRUNCATE TABLE sc_project', true],
    'DROP TABLE 阻止' => ['DROP TABLE sc_project', true],
    'ALTER DROP 阻止' => ['ALTER TABLE sc_project DROP COLUMN name', true],
    'ON DELETE CASCADE 阻止' => ['CREATE TABLE x (id INT, FOREIGN KEY (id) REFERENCES y(id) ON DELETE CASCADE)', true],
    'REPLACE INTO 阻止' => ["REPLACE INTO sc_project (id) VALUES (1)", true],
    'SELECT 允许' => ['SELECT * FROM sc_project WHERE id=1', false],
    '注释关键词不误报' => ["-- DELETE FROM x\nSELECT 1", false],
];
foreach ($cases as $label => [$sql, $blocked]) {
    $r = DatabaseDeleteGuard::inspect($sql);
    del_check($label, $r['blocked'] === $blocked && ($blocked ? $r['requires'] === 'HUMAN_CONFIRMATION' : $r['requires'] === 'NONE'));
}

$policy = PLATFORM_PATH . '/docs/DATABASE-DELETE-POLICY.md';
del_check('策略文档存在', is_file($policy));
del_check('策略含人工确认', is_file($policy) && str_contains((string) file_get_contents($policy), '人工确认'));
del_check('策略含备份要求', is_file($policy) && str_contains((string) file_get_contents($policy), '备份'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
