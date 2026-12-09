<?php
declare(strict_types=1);
/**
 * 独立签核 HTTP E2E：真实账号分签、自签/缺签拒绝、非法角色、CSRF。
 */
putenv('AUTH_SOURCE=demo');
$dbFile = __DIR__ . '/../storage/tmp-rnd-signoff-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('DB_DSN=sqlite:' . $dbFile);
putenv('DB_USER=signofftest');
putenv('DB_PASS=signofftest');
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();

$pass = 0;
$fail = 0;
function rse2_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rse2_post(string $path, array $fields): array
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    $_POST = $fields;
    ob_start();
    http_response_code(200);
    $fatal = '';
    try { CuiRouter::dispatch(); } catch (Throwable $e) { $fatal = $e->getMessage(); }
    return ['html' => (string) ob_get_clean(), 'code' => http_response_code(), 'fatal' => $fatal];
}

$dbPdoProperty = null;
try {
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $src = (string) file_get_contents(PLATFORM_PATH . '/tests/rnd-program-repository.php');
    preg_match_all('/\$pdo->exec\("(CREATE TABLE.*?)"\);/s', $src, $m);
    foreach ($m[1] as $ddl) {
        if (!str_starts_with($ddl, 'CREATE TABLE sc_rnd_')) { continue; }
        $pdo->exec(preg_replace('/\{\$\w+\}/', '', $ddl));
    }
    $dbPdoProperty = new ReflectionProperty(Database::class, 'pdo');
    $dbPdoProperty->setAccessible(true);
    $dbPdoProperty->setValue(null, $pdo);
    $repo = new PdoRndProgramRepository($pdo);
    $makeProgram = static function () use ($repo, $pdo): int {
        $id = $repo->createProgram(['name' => 'Signoff E2E', 'industry' => 'laptop', 'product_type' => 'notebook', 'pm_owner' => 'PM']);
        $pdo->prepare("UPDATE sc_rnd_program_phase SET status='gate_review' WHERE program_id=? AND phase='dvt'")->execute([$id]);
        return $id;
    };

    $okProgram = $makeProgram();
    Auth::attempt('rd@demo', 'demo123');
    $qa = rse2_post('/rnd/programs/signoff', ['_csrf' => Cui::csrf(), 'program_id' => (string) $okProgram, 'phase' => 'dvt', 'role' => 'qa', 'return' => '/rnd/programs/' . $okProgram]);
    Auth::attempt('dbadmin@demo', 'demo123');
    $dqa = rse2_post('/rnd/programs/signoff', ['_csrf' => Cui::csrf(), 'program_id' => (string) $okProgram, 'phase' => 'dvt', 'role' => 'dqa', 'return' => '/rnd/programs/' . $okProgram]);
    $accounts = $repo->signoffAccounts($okProgram, 'dvt');
    rse2_check('真实账号分别签 QA/DQA', $qa['code'] === 302 && $dqa['code'] === 302
        && ($accounts['qa'] ?? '') === 'rd@demo' && ($accounts['dqa'] ?? '') === 'dbadmin@demo');

    Auth::attempt('admin@demo', 'demo123');
    rse2_post('/rnd/programs/decide', ['_csrf' => Cui::csrf(), 'program_id' => (string) $okProgram, 'phase' => 'dvt', 'decision' => 'approved', 'return' => '/rnd/programs/' . $okProgram]);
    $okFlash = (string) Cui::flash('rnd_error');
    rse2_check('独立签核通过策略、被后续门禁拦截', $okFlash !== '' && !str_contains($okFlash, '签核未通过'));

    $selfProgram = $makeProgram();
    foreach (['qa', 'dqa'] as $role) {
        rse2_post('/rnd/programs/signoff', ['_csrf' => Cui::csrf(), 'program_id' => (string) $selfProgram, 'phase' => 'dvt', 'role' => $role, 'return' => '/rnd/programs/' . $selfProgram]);
    }
    rse2_post('/rnd/programs/decide', ['_csrf' => Cui::csrf(), 'program_id' => (string) $selfProgram, 'phase' => 'dvt', 'decision' => 'approved', 'return' => '/rnd/programs/' . $selfProgram]);
    $selfFlash = (string) Cui::flash('rnd_error');
    rse2_check('同一账号签 QA+DQA 被策略拒绝', str_contains($selfFlash, '签核未通过') && str_contains($selfFlash, 'same_signer_multiple_roles'));

    $missingProgram = $makeProgram();
    rse2_post('/rnd/programs/signoff', ['_csrf' => Cui::csrf(), 'program_id' => (string) $missingProgram, 'phase' => 'dvt', 'role' => 'qa', 'return' => '/rnd/programs/' . $missingProgram]);
    rse2_post('/rnd/programs/decide', ['_csrf' => Cui::csrf(), 'program_id' => (string) $missingProgram, 'phase' => 'dvt', 'decision' => 'approved', 'return' => '/rnd/programs/' . $missingProgram]);
    $missingFlash = (string) Cui::flash('rnd_error');
    rse2_check('缺 DQA 被策略拒绝', str_contains($missingFlash, 'missing_signoff'));

    $invalid = rse2_post('/rnd/programs/signoff', ['_csrf' => Cui::csrf(), 'program_id' => (string) $missingProgram, 'phase' => 'dvt', 'role' => 'ca', 'return' => '/rnd/programs/' . $missingProgram]);
    rse2_check('该阶段不需要的角色拒绝', str_contains((string) Cui::flash('rnd_error'), '该阶段不需要此角色签核'));
    $noCsrf = rse2_post('/rnd/programs/signoff', ['program_id' => (string) $missingProgram, 'phase' => 'dvt', 'role' => 'qa']);
    rse2_check('签核缺 CSRF 403', $noCsrf['code'] === 403);
} finally {
    if ($dbPdoProperty instanceof ReflectionProperty) { $dbPdoProperty->setValue(null, null); }
    $pdo = null;
    gc_collect_cycles();
    @unlink($dbFile);
}
echo PHP_EOL . 'rnd-signoff-e2e 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);
