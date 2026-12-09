<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rpa_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$repo = new PdoRndProgramRepository($pdo);
rpa_check('成员表缺失 fail-closed 空集合', $repo->memberProgramIdsForUser(7) === []);
$pdo->exec('CREATE TABLE sc_rnd_program_member (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, user_id INTEGER NOT NULL, member_role TEXT NOT NULL DEFAULT "member", created_at TEXT NOT NULL, UNIQUE(program_id,user_id))');
rpa_check('添加成员成功', $repo->addMember(101, 7) === true);
rpa_check('重复成员不抛异常', $repo->addMember(101, 7) === false);
rpa_check('按用户查程序 id', $repo->memberProgramIdsForUser(7) === [101]);
$members = $repo->members(101);
rpa_check('成员列表含角色/时间', count($members) === 1 && ($members[0]['member_role'] ?? '') === 'member' && ($members[0]['created_at'] ?? '') !== '');
rpa_check('软撤销成员不删行', $repo->revokeMember(101, 7) === true
    && $repo->memberProgramIdsForUser(7) === [] && $repo->members(101) === [] && $repo->memberExists(101, 7) === false);
rpa_check('撤销后可重新激活', $repo->addMember(101, 7, 'observer') === true
    && $repo->memberProgramIdsForUser(7) === [101]
    && ($repo->members(101)[0]['member_role'] ?? '') === 'observer');
rpa_check('Router 含成员添加动作', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "case '/rnd/programs/member'")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'addMember('));
rpa_check('成员添加写审计事件', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "'member_added'")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'PdoRndExcellenceRepository'));
rpa_check('成员管理显式权限键', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Security/Rbac.php'), "'rnd.member.manage'")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "Auth::can('rnd.member.manage')")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), "Auth::can('rnd.member.manage')"));
$routerSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
rpa_check('成员添加校验程序存在', str_contains($routerSrc, '程序不存在，禁止添加成员')
    && str_contains($routerSrc, 'findProgram($programId)'));
rpa_check('成员角色白名单', str_contains($routerSrc, "in_array(\$memberRole, ['member', 'observer'], true)"));
rpa_check('F3 pending 时成员管理锁', RndF3Signoff::signed() === false
    && str_contains($routerSrc, 'F3 可见性决策未全部签字')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), 'locked until all F3 visibility decisions are signed'));
rpa_check('成员程序级授权/目标用户校验', str_contains($routerSrc, '仅程序成员或管理员可管理成员')
    && str_contains($routerSrc, '目标用户不存在或已停用')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndProgramRepository.php'), 'function memberExists')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndProgramRepository.php'), 'function userIsActive'));
rpa_check('软撤销路由/审计/UI', str_contains($routerSrc, "case '/rnd/programs/member/revoke'")
    && str_contains($routerSrc, "'member_revoked'")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), '/rnd/programs/member/revoke'));
rpa_check('他人无成员', $repo->memberProgramIdsForUser(8) === []);
rpa_check('rd own 策略', RndVisibilityPolicy::financeScope('rd', true) === 'own'
    && RndVisibilityPolicy::canViewFinance('rd', true) === true);
$panel = (string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php');
rpa_check('矩阵面板传递 program_ids', str_contains($panel, "'program_ids' => \$fmVisibleProgramIds")
    && str_contains($panel, 'memberProgramIdsForUser'));
rpa_check('迁移 138 存在且 additive', is_file(PLATFORM_PATH . '/database/138_rnd_program_member.sql')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/database/138_rnd_program_member.sql'), 'CREATE TABLE IF NOT EXISTS')
    && preg_match('/\b(DELETE|DROP|TRUNCATE)\b/i', (string) file_get_contents(PLATFORM_PATH . '/database/138_rnd_program_member.sql')) !== 1);

echo PHP_EOL . 'rnd-program-access 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
