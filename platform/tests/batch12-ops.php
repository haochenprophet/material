<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #12：成员目录服务 + 物料导入运维服务 验收。 */
$pass = 0;
$fail = 0;
function b12(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch12 成员/导入运维 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE sc_party_role (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, role TEXT, status TEXT DEFAULT "pending", activated_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE(enterprise_id, role))');
$pdo->exec('CREATE TABLE sc_party_invitation (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, invite_email TEXT, invite_role TEXT, token_hash TEXT UNIQUE, status TEXT DEFAULT "pending", invited_by INTEGER, accepted_user_id INTEGER, expires_at TEXT, accepted_at TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_notification_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT, template TEXT, recipient TEXT, subject TEXT, body TEXT, payload_json TEXT, dedupe_key TEXT UNIQUE, status TEXT DEFAULT "pending", attempts INTEGER DEFAULT 0, last_error TEXT, next_attempt_at TEXT, sent_at TEXT, created_at TEXT, updated_at TEXT)');
$queue = new NotificationQueue($pdo);
$svc = new MemberDirectoryService(new PdoPartyInvitationRepository($pdo), new PdoPartyRepository($pdo), $queue);
$inv = $svc->invite(1, 'buyer@example.test', 'buyer', ['enterprise' => '深圳智能终端', 'inviter' => '张三', 'role' => 'buyer', 'ttl' => 72], 9);
b12('邀请成功并入通知', $inv['ok'] === true && $inv['notified'] === true);
b12('邀请通知落 outbox', $queue->stats()['pending'] >= 1);
$board = $svc->invitationBoard([['invite_role' => 'buyer', 'status' => 'pending', 'expires_at' => date('Y-m-d H:i:s', time() + 3600)]], time());
b12('邀请看板', $board['stats']['pending'] === 1 && count($board['expiring_soon']) === 1);
$act = $svc->activateRole(1, 'owner', 'seller', 'submitted');
b12('KYC 未过开卖家被拒', $act['activated'] === false && str_contains($act['reason'], 'kyc_gate'));
$act2 = $svc->activateRole(1, 'owner', 'seller', 'verified');
b12('KYC 通过开卖家', $act2['activated'] === true);
b12('成员目录规则 4 条', count(MemberDirectoryService::rules()) === 4);

$pdo2 = new PDO('sqlite::memory:');
$pdo2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo2->exec('CREATE TABLE sc_material_dedup_candidate (id INTEGER PRIMARY KEY AUTOINCREMENT, dedup_key TEXT, material_id INTEGER, matched_material_id INTEGER, score REAL, status TEXT DEFAULT "open", reviewed_by INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(dedup_key, material_id, matched_material_id))');
$pdo2->exec('CREATE TABLE sc_material_quality_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, rule_code TEXT, severity TEXT, detail TEXT, status TEXT DEFAULT "open", created_at TEXT, updated_at TEXT)');
$pdo2->exec('CREATE TABLE sc_material_import_batch (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_no TEXT UNIQUE, source TEXT, total_rows INTEGER DEFAULT 0, ok_rows INTEGER DEFAULT 0, failed_rows INTEGER DEFAULT 0, status TEXT DEFAULT "pending", report_path TEXT, started_at TEXT, finished_at TEXT, created_at TEXT)');
$ops = new MaterialImportOpsService(new PdoMaterialScaleRepository($pdo2));
$plan = $ops->plan(10_000_000, 5_000);
b12('导入计划 2000 批', $plan['batches'] === 2000);
$rows = [
    ['id' => 1, 'part_number' => 'RC-0603-10K', 'name' => '电阻', 'package' => '0603', 'uom' => 'PCS', 'brand' => 'Yageo'],
    ['id' => 2, 'part_number' => 'RC 0603 10K', 'name' => '电阻', 'package' => '0603', 'uom' => 'PCS', 'brand' => 'YAGEO'],
    ['id' => 3, 'part_number' => 'BAD', 'name' => '坏数据', 'package' => '', 'uom' => '', 'brand' => 'X'],
];
$qr = $ops->qualityReport($rows);
b12('质量报告', $qr['checked'] === 3 && $qr['issues'] >= 1);
$dd = $ops->dedupCandidates($rows);
b12('去重候选 1 对', $dd['candidates'] === 1);
b12('导入运维规则 4 条', count(MaterialImportOpsService::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
