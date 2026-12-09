<?php
declare(strict_types=1);
/**
 * 134 升级脚本/健康检查静态契约（不连数据库）。
 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function fmu_check(string $label, bool $ok, string $detail = ''): void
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
$upgrade = (string) file_get_contents($root . '/bin/rnd-function-matrix-upgrade.php');
$migration = (string) file_get_contents($root . '/database/134_rnd_function_matrix.sql');
$health = (string) file_get_contents($root . '/bin/rnd-excellence-healthcheck.php');
fmu_check('升级脚本含 3 表 CREATE（双驱动）', substr_count($upgrade, 'CREATE TABLE IF NOT EXISTS') >= 3);
fmu_check('升级脚本 SQLite/MySQL 双驱动', str_contains($upgrade, "=== 'sqlite'") && str_contains($upgrade, 'ENGINE=InnoDB'));
fmu_check('升级脚本无删除语句', preg_match('/\b(DELETE|TRUNCATE|DROP|ALTER\s+TABLE\s+.*DROP)\b/i', preg_replace('/^--.*$/m', '', $upgrade)) === 0);
fmu_check('迁移含 3 表且无删除', substr_count($migration, 'CREATE TABLE IF NOT EXISTS') === 3 && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/i', preg_replace('/^--.*$/m', '', $migration)) === 0);
fmu_check('健康检查含 134 表检查', str_contains($health, 'sc_rnd_function_item') && str_contains($health, 'sc_rnd_concept_feature') && str_contains($health, 'sc_rnd_finance_snapshot'));
fmu_check('健康检查含 134 索引检查', str_contains($health, 'function_item(program,function,status)') && str_contains($health, 'finance_snapshot(program,created,id)'));
fmu_check('健康检查 134 全缺 WARN', str_contains($health, '134 职能矩阵表未创建'));
fmu_check('升级脚本可重复执行（IF NOT EXISTS）', substr_count($upgrade, 'CREATE INDEX IF NOT EXISTS') >= 5);
fmu_check('升级脚本使用 Database::pdo', str_contains($upgrade, 'Database::pdo()') && str_contains($upgrade, 'Database::configured()'));
$hardwareMigration = (string) file_get_contents($root . '/database/135_rnd_excellence_hardware.sql');
fmu_check('135 迁移含 hardware_json ADD COLUMN（TEXT 表达式默认）', str_contains($hardwareMigration, 'ADD COLUMN hardware_json TEXT NOT NULL DEFAULT (\'\')'));
$hardwareCli = (string) file_get_contents($root . '/bin/rnd-excellence-upgrade-dri.php');
fmu_check('升级脚本幂等补 hardware_json（TEXT 表达式默认）', str_contains($hardwareCli, 'hardware_json') && str_contains($hardwareCli, "DEFAULT ('')"));

echo PHP_EOL . 'rnd-function-matrix-upgrade 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
