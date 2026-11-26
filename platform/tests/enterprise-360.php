<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 1：企业 360 / KYC / 成员权限 / 名录角色筛选 验收（内存 SQLite，不连真实库）。
 */
$pass = 0;
$fail = 0;
function e360_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '企业 360 / KYC tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, name TEXT, enterprise_type TEXT, status TEXT DEFAULT "pending", industry TEXT, region TEXT, scale TEXT, credit_level TEXT, employee_count INTEGER DEFAULT 0, public_summary TEXT, logo_path TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_party_role (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, role TEXT, status TEXT DEFAULT "pending", activated_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE(enterprise_id, role))');
$pdo->exec('CREATE TABLE sc_enterprise_kyc (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER UNIQUE, status TEXT DEFAULT "none", legal_name TEXT, registration_no TEXT, tax_no TEXT, docs_json TEXT, submitted_at TEXT, reviewed_at TEXT, reviewer_id INTEGER, reject_reason TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise_metric (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, metric_date TEXT, gmv REAL, order_count INTEGER, response_rate REAL, delivery_score REAL, quality_score REAL)');
$pdo->exec('CREATE TABLE sc_enterprise_member (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, user_id INTEGER, member_role TEXT, status TEXT, joined_at TEXT, created_at TEXT, UNIQUE(enterprise_id,user_id))');
$pdo->exec('CREATE TABLE sc_enterprise_profile (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER UNIQUE, legal_name TEXT, registration_no TEXT, tax_no TEXT, capital REAL, founded_year INTEGER, employee_count INTEGER, qualification_note TEXT, created_at TEXT, updated_at TEXT)');

$ins = $pdo->prepare('INSERT INTO sc_enterprise (code,name,enterprise_type,status,industry,region,scale,credit_level) VALUES (?,?,?,?,?,?,?,?)');
$ins->execute(['E1', '深圳智能终端', 'buyer', 'active', '电子', '深圳', 'medium', 'A']);
$ins->execute(['E2', '华东工业供应链', 'seller', 'active', '工业', '上海', 'large', 'B']);
$ins->execute(['E3', '待认证企业', 'both', 'active', '电子', '苏州', 'small', 'new']);

// ---------------------------------------------------------- 角色 + 指标 + 成员
$role = new PdoPartyRepository($pdo);
$role->openRole(1, 'buyer', 'active');
$role->openRole(2, 'seller', 'active');
$role->openRole(2, 'merchant', 'active');
$role->openRole(3, 'enterprise', 'active');
$repo = new PdoEnterpriseRepository($pdo);
$repo->upsertMetric(2, '2026-11-25', 88888.8, 88, 97.5, 4.7, 4.6);
$repo->addMember(2, 201, 'owner');

$r360 = new PdoEnterprise360Repository($pdo);
$s1 = $r360->summary(1);
e360_check('360 摘要存在', is_array($s1));
e360_check('360 角色列表', $s1['role_count'] === 1 && $s1['roles'][0]['role'] === 'buyer');
e360_check('360 主体字段', $s1['enterprise']['code'] === 'E1');
$s2 = $r360->summary(2);
e360_check('360 多角色 + 双角色', $s2['role_count'] === 2 && $s2['dual_role'] === false);
e360_check('360 最新指标', abs((float) $s2['latest_metric']['gmv'] - 88888.8) < 0.01);
e360_check('360 成员数', $s2['member_count'] === 1);
e360_check('360 不存在返回 null', $r360->summary(999) === null);

// ------------------------------------------------------------- 名录按角色筛选
$list = $r360->listByRole('seller', null, 10);
e360_check('按卖家角色列名录', count($list['items']) === 1 && $list['items'][0]['code'] === 'E2');
$buyers = $r360->listByRole('buyer', null, 10);
e360_check('按买家角色列名录', count($buyers['items']) === 1 && $buyers['items'][0]['code'] === 'E1');
$page = $r360->listByRole('merchant', null, 1);
e360_check('角色名录游标分页', count($page['items']) === 1 && $page['next_cursor'] === null);
$invalid = false;
try { $r360->listByRole('admin'); } catch (InvalidArgumentException) { $invalid = true; }
e360_check('非法角色拒绝', $invalid);
$cov = $r360->coverage();
e360_check('覆盖统计', $cov['active'] === 3 && $cov['role_counts']['seller'] === 1 && $cov['role_counts']['merchant'] === 1);

// ------------------------------------------------------------------ KYC 状态机
e360_check('KYC 初始可提交', EnterpriseKyc::canSubmit('none') && !EnterpriseKyc::canSubmit('submitted'));
e360_check('KYC 审核入口', EnterpriseKyc::canReview('submitted') && !EnterpriseKyc::canReview('verified'));
$bad = false;
try { EnterpriseKyc::assertSubmit('submitted'); } catch (DomainException) { $bad = true; }
e360_check('重复提交拒绝', $bad);
e360_check('卖家需 verified', EnterpriseKyc::roleAllowed('verified', 'seller') && !EnterpriseKyc::roleAllowed('submitted', 'seller'));
e360_check('买家 submitted 可用', EnterpriseKyc::roleAllowed('submitted', 'buyer') && !EnterpriseKyc::roleAllowed('none', 'buyer'));
$errors = EnterpriseKyc::validate(['legal_name' => '', 'registration_no' => 'abc']);
e360_check('KYC 校验错误码', in_array('legal_name_required', $errors, true) && in_array('registration_no_invalid', $errors, true));
$okData = EnterpriseKyc::validate(['legal_name' => '深圳智能终端有限公司', 'registration_no' => '9144 0300-12345678X', 'tax_no' => '9144030012345678X']);
e360_check('KYC 合法数据通过', $okData === []);
e360_check('注册号归一化', EnterpriseKyc::normalizeRegistrationNo('9144 0300-12345678x') === '9144030012345678X');

// ------------------------------------------------------------- 访问策略（成员角色）
e360_check('owner 可开通卖家（verified）', PartyAccessPolicy::canActivateRole('owner', 'verified', 'seller')['allowed'] === true);
e360_check('buyer 成员不可开通角色', PartyAccessPolicy::canActivateRole('buyer', 'verified', 'seller')['allowed'] === false);
e360_check('KYC 未过不可开卖家', PartyAccessPolicy::canActivateRole('admin', 'submitted', 'seller')['allowed'] === false);
e360_check('buyer 成员只能改买家档案', PartyAccessPolicy::canEditProfile('buyer', 'buyer')['allowed'] === true && PartyAccessPolicy::canEditProfile('buyer', 'seller')['allowed'] === false);
e360_check('viewer 只读', PartyAccessPolicy::canEditProfile('viewer', 'buyer')['allowed'] === false);
e360_check('仅管理员可邀请', PartyAccessPolicy::canInvite('admin')['allowed'] === true && PartyAccessPolicy::canInvite('seller')['allowed'] === false);
e360_check('审计仅管理员可看', PartyAccessPolicy::canViewAudit('owner') && !PartyAccessPolicy::canViewAudit('viewer'));
e360_check('策略规则 4 条', count(PartyAccessPolicy::rules()) === 4);

// --------------------------------------------------------- 页面：名录角色筛选入口
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/enterprises?role=seller';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_GET = ['role' => 'seller'];
ob_start();
try {
    CuiRouter::dispatch();
    $html = (string) ob_get_clean();
    $renderOk = true;
} catch (Throwable $e) {
    ob_end_clean();
    $html = '';
    $renderOk = false;
}
e360_check('名录页 role 参数渲染', $renderOk && strlen($html) > 5000);
e360_check('名录页含角色筛选 UI', str_contains($html, '卖家') && str_contains($html, 'role='));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
