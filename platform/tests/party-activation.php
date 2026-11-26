<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 3：邀请→角色开通编排（KYC 门槛 + 访问策略 + 审计）验收（内存 SQLite）。
 */
$pass = 0;
$fail = 0;
function pa_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '角色开通编排 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name TEXT, status TEXT DEFAULT "active")');
$pdo->exec('CREATE TABLE sc_party_role (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, role TEXT, status TEXT DEFAULT "pending", activated_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE(enterprise_id, role))');
$pdo->exec('CREATE TABLE sc_party_invitation (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, invite_email TEXT, invite_role TEXT, token_hash TEXT UNIQUE, status TEXT DEFAULT "pending", invited_by INTEGER, accepted_user_id INTEGER, expires_at TEXT, accepted_at TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise_kyc (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER UNIQUE, status TEXT DEFAULT "none", legal_name TEXT, registration_no TEXT, tax_no TEXT, docs_json TEXT, submitted_at TEXT, reviewed_at TEXT, reviewer_id INTEGER, reject_reason TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_party_access_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, user_id INTEGER, action TEXT, allowed INTEGER, reason TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec("INSERT INTO sc_enterprise (code,name) VALUES ('E1','深圳智能终端')");
$pdo->exec("INSERT INTO sc_enterprise (code,name) VALUES ('E2','华东工业供应链')");

$invitations = new PdoPartyInvitationRepository($pdo);
$parties = new PdoPartyRepository($pdo);
$kyc = new EnterpriseKycService($pdo);
$svc = new PartyRoleActivationService($pdo, $invitations, $parties, $kyc);

// -------------------------------------------------- 成员角色映射
pa_check('buyer 邀请→buyer 角色', $svc->partyRoleFor('buyer') === 'buyer');
pa_check('seller 邀请→seller 角色', $svc->partyRoleFor('seller') === 'seller');
pa_check('admin/owner 邀请→enterprise 角色', $svc->partyRoleFor('admin') === 'enterprise' && $svc->partyRoleFor('owner') === 'enterprise');
$badRole = false;
try { $svc->partyRoleFor('root'); } catch (InvalidArgumentException) { $badRole = true; }
pa_check('非法成员角色拒绝', $badRole);

// -------------------------------------------------- KYC submitted：可开 buyer，不可开 seller
$kyc->submit(1, 9, ['legal_name' => '深圳智能终端有限公司', 'registration_no' => '9144030012345678X']);
$invBuyer = $invitations->create(1, 'buyer@x.com', 'buyer', 9);
$r1 = $svc->activateFromInvitation($invBuyer['token'], 501);
pa_check('KYC submitted 下 buyer 可开通', $r1['activated'] === true && $r1['party_role'] === 'buyer');
pa_check('角色已 active', $parties->statusOf(1, 'buyer') === 'active');
$invSeller = $invitations->create(2, 'seller@x.com', 'seller', 9);
$r2 = $svc->activateFromInvitation($invSeller['token'], 502);
pa_check('KYC none 下 seller 被拦', $r2['activated'] === false && $r2['reason'] === 'kyc_gate_none');
pa_check('被拦不落角色', $parties->statusOf(2, 'seller') === null);

// -------------------------------------------------- KYC 通过后可开 seller
$kyc->submit(2, 9, ['legal_name' => '华东工业供应链有限公司', 'registration_no' => '9131000012345678Y']);
$kyc->review(2, 77, true);
$invSeller2 = $invitations->create(2, 'seller2@x.com', 'seller', 9);
$r3 = $svc->activateFromInvitation($invSeller2['token'], 503);
pa_check('KYC verified 后 seller 可开通', $r3['activated'] === true && $r3['party_role'] === 'seller');
pa_check('邀请已消费', $invitations->findByToken($invSeller2['token'])['status'] === 'accepted');
$reuse = false;
try { $svc->activateFromInvitation($invSeller2['token'], 504); } catch (DomainException) { $reuse = true; }
pa_check('邀请重复使用拒绝', $reuse);

// -------------------------------------------------- 管理员直接开通（访问策略）
$byOwner = $svc->activateByMember(1, 'owner', 'merchant', 9);
pa_check('KYC 未过 owner 开商家被拒', $byOwner['activated'] === false && str_contains($byOwner['reason'], 'kyc_gate'));
$byBuyerMember = $svc->activateByMember(1, 'buyer', 'buyer', 9);
pa_check('普通成员不能开通角色', $byBuyerMember['activated'] === false && $byBuyerMember['reason'] === 'member_role_not_manager');
$kyc->review(1, 77, true);
$okOwner = $svc->activateByMember(1, 'owner', 'merchant', 9);
pa_check('KYC 通过 owner 可开商家', $okOwner['activated'] === true && $parties->statusOf(1, 'merchant') === 'active');

// -------------------------------------------------- 审计与队列
$stats = $svc->kycStats();
pa_check('KYC 统计', $stats['verified'] === 2 && $stats['submitted'] === 0);
$queue = $svc->kycQueue(10);
pa_check('待审队列为空', $queue === []);
$pdo->exec("INSERT INTO sc_enterprise (code,name) VALUES ('E3','待认证企业')");
$kyc->submit(3, 9, ['legal_name' => '待认证企业有限公司', 'registration_no' => '9144030012345678Z']);
pa_check('再次提交后进入队列', count($svc->kycQueue(10)) === 1);
$auditDenied = 0;
foreach ($pdo->query('SELECT allowed FROM sc_party_access_audit') as $row) {
    if ((int) $row['allowed'] === 0) { $auditDenied++; }
}
pa_check('拒绝决策均已审计', $auditDenied >= 3);
$auditOk = (int) $pdo->query('SELECT COUNT(*) FROM sc_party_access_audit WHERE allowed = 1')->fetchColumn();
pa_check('成功决策均已审计', $auditOk >= 3);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
