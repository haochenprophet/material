<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function qi_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Quality inspection persistence tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_inspection (id INTEGER PRIMARY KEY AUTOINCREMENT, lot_id INTEGER, project_id INTEGER, supplier_id INTEGER, inspection_type TEXT, quantity REAL, result TEXT, inspector TEXT, defect_code TEXT, notes TEXT, sample_size INTEGER, defect_qty INTEGER, aql REAL, inspection_level TEXT, disposition TEXT, spec_verified_status TEXT, spec_file_key TEXT, spec_revision INTEGER, spec_verified_by INTEGER, spec_verified_at TEXT, created_at TEXT)');
$pdo->exec("INSERT INTO sc_inspection (lot_id,project_id,inspection_type,quantity,result,inspector) VALUES (1,1,'IQC',10,'pass','王工')");
$repo = new PdoQualityInspectionRepository($pdo);
qi_check('写入 AQL 字段', $repo->attachMetrics(1, 13, 1, 1.0, 'II', 'accept'));
$row = $pdo->query('SELECT sample_size,defect_qty,aql,inspection_level,disposition FROM sc_inspection WHERE id=1')->fetch(PDO::FETCH_ASSOC);
qi_check('回读一致', (int) $row['sample_size'] === 13 && (int) $row['defect_qty'] === 1 && (float) $row['aql'] === 1.0 && $row['disposition'] === 'accept');
qi_check('关联供应商', $repo->attachSupplier(1, 7) && (int) $pdo->query('SELECT supplier_id FROM sc_inspection WHERE id=1')->fetchColumn() === 7);
qi_check('规格书验真落库', $repo->attachSpecVerification(1, 'verified', 'sha-key', 3, 9) && (string) $pdo->query('SELECT spec_verified_status FROM sc_inspection WHERE id=1')->fetchColumn() === 'verified' && (int) $pdo->query('SELECT spec_revision FROM sc_inspection WHERE id=1')->fetchColumn() === 3);
$bad = false; try { $repo->attachMetrics(1, 10, 11, 1.0, 'II', 'reject'); } catch (Throwable) { $bad = true; }
qi_check('不良数超样本拒绝', $bad);
$bad = false; try { $repo->attachMetrics(1, 10, 0, 20, 'II', 'accept'); } catch (Throwable) { $bad = true; }
qi_check('AQL 越界拒绝', $bad);
$bad = false; try { $repo->attachMetrics(1, 10, 0, 1.0, 'II', 'unknown'); } catch (Throwable) { $bad = true; }
qi_check('处置非法拒绝', $bad);
qi_check('不存在的记录返回 false', $repo->attachMetrics(999, 10, 0, 1.0, 'II', 'accept') === false);
qi_check('同值更新幂等', $repo->attachMetrics(1, 13, 1, 1.0, 'II', 'accept') === true && $repo->attachSupplier(1, 7) === true && $repo->attachSpecVerification(1, 'verified', 'sha-key', 3, 9) === true);
qi_check('不存在记录关联返回 false', $repo->attachSupplier(999, 7) === false && $repo->attachSpecVerification(999, 'verified', 'k', 1) === false);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
