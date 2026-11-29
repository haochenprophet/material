<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 5：通知模板 / KYC 审核页数据 / 去重复核页数据 / 比价页数据 / 三个后台与比价页面验收。
 */
$pass = 0;
$fail = 0;
function w5p_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave5 页面 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 通知模板
$mail = NotificationTemplate::render('party_invitation', 'email', [
    'inviter' => '张三', 'enterprise' => '深圳智能终端', 'role' => 'buyer', 'link' => 'https://x.test/i/abc', 'ttl' => 72,
]);
w5p_check('邮件模板渲染', $mail['ok'] === true && str_contains($mail['text'], '深圳智能终端') && str_contains($mail['text'], '72'));
$sms = NotificationTemplate::render('party_invitation', 'sms', [
    'inviter' => '张三', 'enterprise' => '深圳智能终端', 'role' => 'buyer', 'link' => 'https://x.test/i/abc', 'ttl' => 72,
]);
w5p_check('短信模板 ≤200 字', $sms['ok'] === true && mb_strlen($sms['text']) <= 200);
$missing = NotificationTemplate::render('party_invitation', 'email', ['inviter' => '张三']);
w5p_check('缺变量拒绝发送', $missing['ok'] === false && in_array('enterprise', $missing['missing'], true));
$reject = NotificationTemplate::render('kyc_rejected', 'inapp', ['enterprise' => 'E1', 'reason' => "执照模糊\n请重传"]);
w5p_check('驳回模板 sanitize', $reject['ok'] === true && !str_contains($reject['text'], "\n"));
$badTpl = false;
try { NotificationTemplate::render('nope', 'email'); } catch (InvalidArgumentException) { $badTpl = true; }
w5p_check('未知模板拒绝', $badTpl);
w5p_check('模板清单含告警', NotificationTemplate::templates() === ['party_invitation', 'kyc_verified', 'kyc_rejected', 'scale_alert', 'issue_assigned', 'issue_updated', 'listing_reviewed', 'demand_notice']);

// -------------------------------------------------- KYC 审核页数据
$kycRows = [
    ['enterprise_id' => 1, 'status' => 'submitted', 'legal_name' => 'A公司', 'registration_no' => '9144030012345678X', 'submitted_at' => '2026-11-26 10:00'],
    ['enterprise_id' => 2, 'status' => 'verified', 'legal_name' => 'B公司', 'registration_no' => '9131000012345678Y', 'submitted_at' => '2026-11-25 09:00'],
    ['enterprise_id' => 3, 'status' => 'rejected', 'legal_name' => 'C公司', 'registration_no' => '123', 'submitted_at' => '2026-11-24 08:00', 'reject_reason' => '模糊'],
];
$kyd = KycReviewPageData::build($kycRows, 1, 2);
w5p_check('KYC 统计', $kyd['stats']['submitted'] === 1 && $kyd['stats']['verified'] === 1 && $kyd['stats']['rejected'] === 1);
w5p_check('KYC 分页', count($kyd['items']) === 2 && $kyd['next_page'] === 2);
w5p_check('KYC 注册号脱敏', str_contains($kyd['items'][0]['registration_no'], '*') && !str_contains($kyd['items'][0]['registration_no'], '12345678X'));
w5p_check('KYC 空态', KycReviewPageData::build([])['empty'] === true);

// -------------------------------------------------- 去重复核页数据
$dedupRows = [
    ['id' => 1, 'dedup_key' => str_repeat('a', 64), 'material_id' => 101, 'matched_material_id' => 102, 'score' => 100, 'status' => 'open'],
    ['id' => 2, 'dedup_key' => str_repeat('b', 64), 'material_id' => 101, 'matched_material_id' => 103, 'score' => 100, 'status' => 'open'],
    ['id' => 3, 'dedup_key' => str_repeat('c', 64), 'material_id' => 201, 'matched_material_id' => 202, 'score' => 100, 'status' => 'merged'],
];
$dd = DedupReviewPageData::build($dedupRows, 1, 1);
w5p_check('去重统计', $dd['stats']['open'] === 2 && $dd['stats']['merged'] === 1);
w5p_check('去重只列 open + 分页', count($dd['items']) === 1 && $dd['next_page'] === 2);
w5p_check('去重键截断', strlen($dd['items'][0]['dedup_key']) === 12);
w5p_check('去重边界 3 条', count(DedupReviewPageData::boundaries()) === 3);

// -------------------------------------------------- 比价页数据
$readModel = RfqQuoteReadModel::build(
    [['rfq_id' => 1, 'buyer_id' => 9, 'title' => '连接器'], ['rfq_id' => 2, 'buyer_id' => 9, 'title' => '电阻']],
    [['rfq_id' => 1, 'quote_id' => 1, 'supplier_id' => 21, 'price' => 3.2, 'qty' => 100, 'updated_at' => '2026-11-26 10:00']]
);
$qc = QuoteComparisonPageData::build($readModel);
w5p_check('比价统计', $qc['stats']['total'] === 2 && $qc['stats']['quoted'] === 1 && $qc['stats']['pending'] === 1);
w5p_check('最优价展示', $qc['items'][0]['best_price_text'] === '¥3.20' && $qc['items'][1]['status'] === 'pending');
w5p_check('空态提示', QuoteComparisonPageData::build([])['notice'] !== '');

// -------------------------------------------------- 页面渲染
// Use a session fixture instead of Auth::attempt: attempt may emit a redirect and
// makes this suite order-dependent when run inside release-check after other tests.
$_SESSION['auth_user'] = ['id' => 1, 'account' => 'admin@demo', 'name' => 'Admin', 'role' => 'admin'];
$pages = [
    '/admin/kyc-review' => '企业实名审核',
    '/admin/dedup' => '物料去重复核',
    '/quotes/compare' => '询价比价',
];
foreach ($pages as $path => $needle) {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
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
    w5p_check('页面 ' . $path, $ok && strlen($html) > 3000 && str_contains($html, $needle));
}
Auth::logout();
unset($_SESSION['auth_user']);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
