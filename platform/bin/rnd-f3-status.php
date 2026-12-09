<?php
declare(strict_types=1);
/** 只读：F3 当前可见性/成员表状态，供签字前核对。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv ?? [], true);
$dbConfigured = Database::configured();
$membersReady = false;
$memberRows = 0;
$error = null;
if ($dbConfigured) {
    try {
        $statement = Database::pdo()->query('SELECT COUNT(*) FROM sc_rnd_program_member');
        $membersReady = true;
        $memberRows = (int) ($statement === false ? 0 : $statement->fetchColumn());
    } catch (Throwable $e) {
        $error = mb_substr($e->getMessage(), 0, 160);
    }
}
$policy = [
    'admin' => RndVisibilityPolicy::financeScope('admin'),
    'finance' => RndVisibilityPolicy::financeScope('finance'),
    'rd_with_membership' => RndVisibilityPolicy::financeScope('rd', true),
    'rd_without_membership' => RndVisibilityPolicy::financeScope('rd', false),
    'npi' => RndVisibilityPolicy::financeScope('npi'),
];
$result = [
    'ok' => true,
    'db_configured' => $dbConfigured,
    'members_table_ready' => $membersReady,
    'member_rows' => $memberRows,
    'error' => $error,
    'f3_signed' => false,
    'fail_closed' => RndVisibilityPolicy::financeScope('rd', false) === RndVisibilityPolicy::SCOPE_NONE,
    'policy' => $policy,
];
if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'db_configured=' . ($dbConfigured ? '1' : '0') . ' members_table=' . ($membersReady ? '1' : '0')
        . ' members=' . $memberRows . ' f3_signed=0' . PHP_EOL;
    foreach ($policy as $role => $scope) {
        echo '  ' . $role . ': ' . $scope . PHP_EOL;
    }
}
exit(0);
