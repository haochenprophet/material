<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

/** 真实库只读冒烟：R&D 表/链头/计数；无 DB 时 SKIP。 */
$pass = 0;
$fail = 0;
function rds_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
if (!Database::configured()) {
    echo 'SKIP: 数据库未配置' . PHP_EOL;
    exit(0);
}
try {
    $pdo = Database::pdo();
    $tables = ['sc_rnd_project', 'sc_rnd_requirement', 'sc_rnd_defect', 'sc_rnd_iteration', 'sc_rnd_release', 'sc_rnd_gate_review', 'sc_rnd_event', 'sc_rnd_program', 'sc_rnd_program_phase', 'sc_rnd_excellence_assessment', 'sc_rnd_excellence_event', 'sc_rnd_excellence_event_head', 'sc_rnd_function_item', 'sc_rnd_concept_feature', 'sc_rnd_finance_snapshot', 'sc_laptop_npi_program', 'sc_rnd_program_member'];
    foreach ($tables as $table) {
        try {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
            rds_check('表可读 ' . $table, true, 'rows=' . $count);
        } catch (Throwable $e) {
            rds_check('表可读 ' . $table, false, mb_substr($e->getMessage(), 0, 80));
        }
    }
    $head = (new PdoRndExcellenceRepository($pdo))->verifyChainHead();
    rds_check('审计链头可校验', ($head['available'] ?? false) === true && ($head['valid'] ?? false) === true, (string) ($head['error'] ?? ''));
    $programs = (int) $pdo->query('SELECT COUNT(*) FROM sc_rnd_program')->fetchColumn();
    rds_check('程序表计数可读', $programs >= 0, 'programs=' . $programs);
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $indexRows = $pdo->query('SHOW INDEX FROM sc_rnd_program')->fetchAll(PDO::FETCH_ASSOC);
        $uniqueProject = false;
        foreach ($indexRows as $indexRow) {
            if ((string) ($indexRow['Key_name'] ?? '') === 'uq_rnd_program_project_id' && (int) ($indexRow['Non_unique'] ?? 1) === 0) {
                $uniqueProject = true;
            }
        }
        rds_check('132 project_id 唯一索引', $uniqueProject);
        $memberColumns = [];
        foreach ($pdo->query('SHOW COLUMNS FROM sc_rnd_program_member') as $columnRow) {
            $memberColumns[] = (string) $columnRow['Field'];
        }
        rds_check('138 成员表列完整', in_array('program_id', $memberColumns, true)
            && in_array('user_id', $memberColumns, true) && in_array('member_role', $memberColumns, true));
    }
} catch (Throwable $e) {
    rds_check('数据库连接/查询', false, mb_substr($e->getMessage(), 0, 120));
}

echo PHP_EOL . 'rnd-live-db-smoke 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
