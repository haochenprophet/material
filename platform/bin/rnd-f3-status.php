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
$signoff = RndF3Signoff::state();
$decisions = RndF3Signoff::decisions();
$result = [
    'ok' => true,
    'db_configured' => $dbConfigured,
    'members_table_ready' => $membersReady,
    'member_rows' => $memberRows,
    'error' => $error,
    'f3_signed' => $signoff['invalid'] === false && $signoff['pending'] === 0 && $signoff['approved'] > 0,
    'f3_signoff' => $signoff,
    'decisions' => $decisions,
    'fail_closed' => RndVisibilityPolicy::financeScope('rd', false) === RndVisibilityPolicy::SCOPE_NONE,
    'policy' => $policy,
];
if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'db_configured=' . ($dbConfigured ? '1' : '0') . ' members_table=' . ($membersReady ? '1' : '0')
        . ' members=' . $memberRows . ' f3_signed=' . ($result['f3_signed'] ? '1' : '0')
        . ' approved=' . $signoff['approved'] . ' pending=' . $signoff['pending'] . PHP_EOL;
    foreach ($policy as $role => $scope) {
        echo '  ' . $role . ': ' . $scope . PHP_EOL;
    }
    foreach ($decisions as $decision) {
        echo '  decision ' . $decision['id'] . ': ' . strtoupper($decision['status']) . ' — ' . $decision['question'] . PHP_EOL;
    }
}
exit(0);
