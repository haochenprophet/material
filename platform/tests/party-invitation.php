<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 2：成员邀请 + KYC 服务 + 企业详情 360 区块 验收（内存 SQLite）。
 */
$pass = 0;
$fail = 0;
function pi_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '成员邀请/KYC 服务 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name TEXT, status TEXT DEFAULT "active")');
$pdo->exec('CREATE TABLE sc_party_invitation (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, invite_email TEXT, invite_role TEXT, token_hash TEXT UNIQUE, status TEXT DEFAULT "pending", invited_by INTEGER, accepted_user_id INTEGER, expires_at TEXT, accepted_at TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise_kyc (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER UNIQUE, status TEXT DEFAULT "none", legal_name TEXT, registration_no TEXT, tax_no TEXT, docs_json TEXT, submitted_at TEXT, reviewed_at TEXT, reviewer_id INTEGER, reject_reason TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_party_access_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, user_id INTEGER, action TEXT, allowed INTEGER, reason TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec("INSERT INTO sc_enterprise (code,name) VALUES ('E1','深圳智能终端')");
$pdo->exec("INSERT INTO sc_enterprise (code,name) VALUES ('E2','华东工业供应链')");

// ------------------------------------------------------------- 邀请
$repo = new PdoPartyInvitationRepository($pdo);
$inv = $repo->create(1, 'Buyer@Example.com', 'buyer', 9);
pi_check('邀请创建返回 token', strlen($inv['token']) === 48 && $inv['id'] > 0);
$row = $repo->findByToken($inv['token']);
pi_check('按 token 查回邀请', $row !== null && $row['invite_email'] === 'buyer@example.com' && $row['status'] === 'pending');
pi_check('库里只存 sha256', $row['token_hash'] === hash('sha256', $inv['token']) && $row['token_hash'] !== $inv['token']);
pi_check('邀请可用', $repo->isUsable($row));
$badEmail = false;
try { $repo->create(1, 'not-an-email'); } catch (InvalidArgumentException) { $badEmail = true; }
pi_check('非法邮箱拒绝', $badEmail);
$badRole = false;
try { $repo->create(1, 'a@b.com', 'root'); } catch (InvalidArgumentException) { $badRole = true; }
pi_check('非法邀请角色拒绝', $badRole);
$badTtl = false;
try { $repo->create(1, 'a@b.com', 'buyer', null, 0); } catch (InvalidArgumentException) { $badTtl = true; }
pi_check('非法有效期拒绝', $badTtl);
pi_check('待处理列表', count($repo->pendingOf(1)) === 1);

$accepted = $repo->accept($inv['token'], 101);
pi_check('接受邀请', $accepted['status'] === 'pending' && $repo->findByToken($inv['token'])['status'] === 'accepted');
$reuse = false;
try { $repo->accept($inv['token'], 102); } catch (DomainException) { $reuse = true; }
pi_check('重复使用拒绝', $reuse);
pi_check('已接受不可用', !$repo->isUsable($repo->findByToken($inv['token'])));

$inv2 = $repo->create(1, 'b@b.com', 'admin', 9);
pi_check('撤销邀请', $repo->revoke($inv2['id']) === true && $repo->findByToken($inv2['token'])['status'] === 'revoked');
pi_check('撤销后不可接受', (static function () use ($repo, $inv2): bool {
    try { $repo->accept($inv2['token'], 103); } catch (DomainException) { return true; } return false;
})());
pi_check('重复撤销返回 false', $repo->revoke($inv2['id']) === false);

$inv3 = $repo->create(1, 'c@b.com', 'viewer', 9, 1);
$pdo->exec("UPDATE sc_party_invitation SET expires_at = '2020-01-01 00:00:00' WHERE id = " . (int) $inv3['id']);
$expired = false;
try { $repo->accept($inv3['token'], 104); } catch (DomainException) { $expired = true; }
pi_check('过期接受拒绝', $expired && $repo->findByToken($inv3['token'])['status'] === 'expired');
$inv4 = $repo->create(2, 'd@b.com', 'buyer', 9, 1);
$pdo->exec("UPDATE sc_party_invitation SET expires_at = '2020-01-01 00:00:00' WHERE id = " . (int) $inv4['id']);
pi_check('过期清理只改状态', $repo->expireStale(2) === 1 && $repo->findByToken($inv4['token'])['status'] === 'expired');

// ------------------------------------------------------------- KYC 服务
$kyc = new EnterpriseKycService($pdo);
pi_check('初始 KYC none', $kyc->status(1)['status'] === 'none');
$submitted = $kyc->submit(1, 9, ['legal_name' => '深圳智能终端有限公司', 'registration_no' => '9144 0300-12345678X', 'docs' => ['license' => 'https://x/lic.pdf']]);
pi_check('提交实名材料', $submitted['status'] === 'submitted' && $submitted['registration_no'] === '9144030012345678X');
pi_check('重复提交拒绝', (static function () use ($kyc): bool {
    try { $kyc->submit(1, 9, ['legal_name' => 'x', 'registration_no' => '123456789012345']); } catch (DomainException) { return true; } return false;
})());
$badSubmit = false;
try { $kyc->submit(2, 9, ['legal_name' => '', 'registration_no' => 'bad']); } catch (InvalidArgumentException) { $badSubmit = true; }
pi_check('非法材料拒绝', $badSubmit);
$verified = $kyc->review(1, 77, true);
pi_check('审核通过 verified', $verified['status'] === 'verified' && (int) $verified['reviewer_id'] === 77);
pi_check('已验证可开卖家', $kyc->roleGate(1, 'seller')['allowed'] === true);
pi_check('审计记录可查', count($kyc->auditTrail(1)) >= 2);
$denied = array_values(array_filter($kyc->auditTrail(2), static fn (array $a): bool => (int) $a['allowed'] === 0));
pi_check('拒绝决策有审计', $denied !== []);
$rejectNoReason = false;
try { $kyc->review(2, 77, false, ''); } catch (DomainException|InvalidArgumentException) { $rejectNoReason = true; }
pi_check('未提交/无原因驳回拒绝', $rejectNoReason);
$kyc->submit(2, 9, ['legal_name' => '华东工业供应链有限公司', 'registration_no' => '9131000012345678Y']);
$rejected = $kyc->review(2, 77, false, '营业执照模糊');
pi_check('驳回带原因', $rejected['status'] === 'rejected' && $rejected['reject_reason'] === '营业执照模糊');
pi_check('驳回后可再提交', $kyc->status(2)['status'] === 'rejected' && EnterpriseKyc::canSubmit('rejected'));

// ------------------------------------------------------------- 企业详情 360 区块
$detailFile = PLATFORM_PATH . '/views/pages/enterprise-detail.php';
$detailCode = (string) file_get_contents($detailFile);
pi_check('详情页含企业 360 区块', str_contains($detailCode, '企业 360') && str_contains($detailCode, 'PdoEnterprise360Repository'));
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/enterprises/1';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_GET = [];
ob_start();
try {
    CuiRouter::dispatch();
    $html = (string) ob_get_clean();
    $ok = true;
} catch (Throwable) {
    ob_end_clean();
    $html = '';
    $ok = false;
}
pi_check('企业详情页渲染 200（无库空态）', $ok && strlen($html) > 3000 && str_contains($html, '企业'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
