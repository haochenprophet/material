<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function mat_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '格物致知 material master tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material (id INTEGER PRIMARY KEY AUTOINCREMENT, part_no TEXT UNIQUE NOT NULL, name TEXT NOT NULL, category TEXT, brand TEXT, unit TEXT DEFAULT \'pcs\', specs TEXT, lifecycle TEXT DEFAULT \'active\', moq REAL DEFAULT 1, reference_price REAL DEFAULT 0, image_path TEXT, status TEXT DEFAULT \'published\', created_at TEXT, updated_at TEXT)');

$repo = new PdoMaterialMasterRepository($pdo);
$service = new MaterialMasterService($repo);
$id = $service->upsert('TE-170364-1', '4Pin 连接器', '连接器', 'TE', 'pcs', '2.54mm', 'active', 100, 2.5);
$same = $service->upsert('TE-170364-1', '4Pin 连接器（升级）', '连接器', 'TE', 'pcs', '2.54mm', 'active', 200, 2.8);
mat_check('物料创建', $id > 0);
mat_check('料号幂等', $same === $id && count($repo->materials()) === 1);
mat_check('物料更新', (string) $repo->find('TE-170364-1')['name'] === '4Pin 连接器（升级）' && abs((float) $repo->find('TE-170364-1')['reference_price'] - 2.8) < 0.0001);
$service->upsert('STM32F103C8T6', 'MCU LQFP48', 'MCU', 'ST', 'pcs', '', 'nrnd', 1, 18.5);
$summary = $repo->summary();
mat_check('物料汇总', $summary['total'] === 2 && $summary['active'] === 1 && $summary['nrnd'] === 1);
mat_check('搜索', count($repo->materials('STM32')) === 1);
mat_check('搜索通配符不放大', count($repo->materials('%')) === 0);
$bad = false;
try { $service->upsert('', '空料号'); } catch (InvalidArgumentException) { $bad = true; }
mat_check('空料号拒绝', $bad);
$badLife = false;
try { $service->upsert('BAD-1', '非法生命周期', '', '', 'pcs', '', 'unknown'); } catch (InvalidArgumentException) { $badLife = true; }
mat_check('生命周期拒绝', $badLife);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
