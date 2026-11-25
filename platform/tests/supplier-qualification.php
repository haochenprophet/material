<?php
declare(strict_types=1);

/**
 * 供应商准入 / 资格领域测试（纯数组，不访问数据库）。
 * 用法：php material/platform/tests/supplier-qualification.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function sq_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
}

function sq_codes(array $items): array
{
    return array_map(static fn (array $item): string => (string) ($item['code'] ?? ''), $items);
}

echo '格物致知 supplier qualification tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$sq = new SupplierQualification();
$today = '2026-11-25';

$supplier = [
    'code' => 'SUP-001',
    'name' => '华强北工控优选',
    'supplier_type' => 'distributor',
    'owner' => 'buyer01',
    'email' => 'supplier@example.com',
    'phone' => '13800000000',
    'status' => 'prospect',
    'rating' => 4.6,
    'lead_days' => 7,
    'credit_days' => 30,
];
$kyc = [
    'legal_name' => '深圳市华强北工控有限公司',
    'license_no' => '91440300MA5XXXXX0A',
    'tax_no' => '91440300MA5XXXXX0A',
    'legal_person' => '张三',
    'contact_name' => '李四',
    'contact_phone' => '13900000000',
    'documents' => ['license' => ['file' => 'license.pdf', 'uploaded' => true]],
    'deposit_amount' => 5000,
    'agreement_version' => 'v2026.1',
    'agreement_signed_at' => '2026-10-01 10:00:00',
    'status' => 'verified',
];
$validCertificate = [
    'supplier_id' => 1,
    'qualification_type' => 'ISO9001',
    'certificate_no' => 'CERT-ISO-001',
    'valid_until' => '2027-12-31',
    'status' => 'valid',
];
$expiringCertificate = array_replace($validCertificate, ['valid_until' => '2026-12-10']);
$expiredCertificate = array_replace($validCertificate, ['valid_until' => '2026-06-30']);
$options = [
    'today' => $today,
    'required_qualifications' => ['ISO9001'],
    'min_deposit' => 5000,
];

// 1. 档案完整性
$profile = $sq->profileCompleteness($supplier);
sq_check('完整档案 100 分且无缺失', $profile['complete'] && $profile['score'] === 100 && $profile['missing'] === []);
$partialProfile = $sq->profileCompleteness(['code' => 'SUP-002', 'name' => '资料缺失供应商']);
sq_check(
    '缺失档案字段被识别',
    !$partialProfile['complete']
        && $partialProfile['score'] === 33
        && count($partialProfile['missing']) === 4
        && in_array('owner', $partialProfile['missing'], true)
        && in_array('负责人', $partialProfile['missing_labels'], true)
);

// 2. KYC 评分与缺失
$kycScore = $sq->kycScore($kyc, ['min_deposit' => 5000]);
sq_check('完整 KYC 评分 100', $kycScore['score'] === 100 && $kycScore['components']['identity'] === 100 && $kycScore['deposit_ok']);
$partialKyc = $kyc;
unset($partialKyc['tax_no']);
$partialKycCompleteness = $sq->kycCompleteness($partialKyc);
sq_check(
    'KYC 缺失字段被识别',
    !$partialKycCompleteness['complete']
        && $partialKycCompleteness['score'] < 100
        && in_array('tax_no', $partialKycCompleteness['missing'], true)
);

// 3. 证书有效期与边界
$validStatus = $sq->certificateStatus($validCertificate, $today);
sq_check('有效证书判定', $validStatus['status'] === 'valid' && is_int($validStatus['days_left']) && $validStatus['days_left'] > 30);
$expiringStatus = $sq->certificateStatus(array_replace($validCertificate, ['valid_until' => '2026-12-25']), $today);
sq_check('30 天边界触发预警', $expiringStatus['status'] === 'expiring' && $expiringStatus['days_left'] === 30);
$valid31Status = $sq->certificateStatus(array_replace($validCertificate, ['valid_until' => '2026-12-26']), $today);
sq_check('31 天仍为有效', $valid31Status['status'] === 'valid' && $valid31Status['days_left'] === 31);
$expiredStatus = $sq->certificateStatus(array_replace($validCertificate, ['valid_until' => '2026-11-24']), $today);
sq_check(
    '过期证书判定',
    $expiredStatus['status'] === 'expired'
        && $expiredStatus['days_left'] === -1
        && $expiredStatus['blocking'] === true
);
$invalidStatus = $sq->certificateStatus(array_replace($validCertificate, ['valid_until' => '2026-02-30']), $today);
sq_check('非法日期判定为 invalid', $invalidStatus['status'] === 'invalid' && $invalidStatus['blocking'] === true && $invalidStatus['days_left'] === null);

$alerts = $sq->expiryAlerts([$validCertificate, $expiringCertificate, $expiredCertificate], $today);
sq_check(
    '到期预警按过期/临近分类',
    count($alerts['expiring']) === 1
        && count($alerts['expired']) === 1
        && count($alerts['alerts']) === 2
);

// 4. 准入结论
$approved = $sq->evaluate($supplier, $kyc, [$validCertificate], $options);
sq_check(
    '准入通过并给出 qualified 建议',
    $approved['decision'] === 'approved'
        && $approved['eligible'] === true
        && $approved['next_status'] === 'qualified'
);
sq_check(
    '通过结论无缺失且低风险',
    $approved['missing'] === []
        && $approved['risk_level'] === 'low'
        && $approved['risk_score'] === 0
        && $approved['kyc_score'] === 100
);

$expiredEval = $sq->evaluate($supplier, $kyc, [$expiredCertificate], ['today' => $today]);
sq_check(
    '证书过期拒绝准入并带过期预警',
    $expiredEval['decision'] === 'rejected'
        && in_array('qualification_expired', sq_codes($expiredEval['blockers']), true)
        && $expiredEval['expiry_alerts']['expired'] !== []
);
sq_check(
    '过期证书风险等级偏高',
    in_array($expiredEval['risk_level'], ['high', 'critical'], true) && $expiredEval['risk_score'] >= 46
);

$missingQualification = $sq->evaluate($supplier, $kyc, [], $options);
sq_check(
    '必选资质缺失拒绝并列入缺失项',
    $missingQualification['decision'] === 'rejected'
        && in_array('ISO9001', array_column($missingQualification['missing'], 'field'), true)
        && in_array('qualification_missing', sq_codes($missingQualification['blockers']), true)
);

$expiringEval = $sq->evaluate($supplier, $kyc, [$expiringCertificate], $options);
sq_check(
    '临近到期转条件通过',
    $expiringEval['decision'] === 'conditional'
        && in_array('qualification_expiring', sq_codes($expiringEval['conditions']), true)
        && $expiringEval['next_status'] === 'qualified'
);

// 5. 黑名单与风险
$blacklisted = $sq->evaluate(array_replace($supplier, ['status' => 'blacklisted', 'blacklisted' => true]), $kyc, [$validCertificate], $options);
sq_check(
    '黑名单直接拒绝',
    $blacklisted['decision'] === 'rejected'
        && $blacklisted['blacklisted'] === true
        && in_array('blacklisted', sq_codes($blacklisted['blockers']), true)
);
sq_check('黑名单风险严重', $blacklisted['risk_level'] === 'critical' && $blacklisted['risk_score'] === 100);

// 6. 条件通过分支
$pendingKyc = $sq->evaluate($supplier, array_replace($kyc, ['status' => 'pending']), [$validCertificate], $options);
sq_check(
    'KYC 待审转条件通过',
    $pendingKyc['decision'] === 'conditional'
        && in_array('kyc_pending', sq_codes($pendingKyc['conditions']), true)
        && $pendingKyc['risk_level'] === 'medium'
);

$lowDeposit = $sq->evaluate($supplier, array_replace($kyc, ['deposit_amount' => 0]), [$validCertificate], $options);
sq_check(
    '保证金不足转条件通过',
    $lowDeposit['decision'] === 'conditional'
        && in_array('deposit_low', sq_codes($lowDeposit['conditions']), true)
);

$rating30 = $sq->evaluate(array_replace($supplier, ['rating' => 3.0]), $kyc, [$validCertificate], $options);
$rating29 = $sq->evaluate(array_replace($supplier, ['rating' => 2.9]), $kyc, [$validCertificate], $options);
sq_check('评分 3.0 边界通过', $rating30['decision'] === 'approved');
sq_check(
    '评分低于 3.0 转条件通过',
    $rating29['decision'] === 'conditional'
        && in_array('rating_low', sq_codes($rating29['conditions']), true)
);

$incomplete = $sq->evaluate(['code' => 'SUP-003', 'name' => '缺档案供应商'], $kyc, [$validCertificate], $options);
sq_check(
    '档案不完整拒绝并列出缺失',
    $incomplete['decision'] === 'rejected'
        && in_array('profile_incomplete', sq_codes($incomplete['blockers']), true)
        && in_array('owner', array_column($incomplete['missing'], 'field'), true)
);

// 7. 暂停 / 恢复 / 状态机
$pausedEval = $sq->evaluate(array_replace($supplier, ['status' => 'paused']), $kyc, [$validCertificate], $options);
sq_check(
    '暂停状态拒绝准入',
    $pausedEval['decision'] === 'rejected' && in_array('supplier_paused', sq_codes($pausedEval['blockers']), true)
);

$suspend = $sq->suspend(array_replace($supplier, ['status' => 'active']), '质量事故复核', $today);
sq_check('active 可暂停为 paused', $suspend['allowed'] === true && $suspend['changed'] === true && $suspend['status'] === 'paused');
$suspendProspect = $sq->suspend(array_replace($supplier, ['status' => 'prospect']), '测试', $today);
sq_check('prospect 不可直接暂停', $suspendProspect['allowed'] === false && $suspendProspect['status'] === 'prospect');

$resume = $sq->resume(array_replace($supplier, ['status' => 'paused']), $kyc, [$validCertificate], $options);
sq_check(
    '暂停后复审通过恢复 active',
    $resume['allowed'] === true
        && $resume['status'] === 'active'
        && $resume['assessment']['decision'] === 'approved'
);
$resumeExpired = $sq->resume(array_replace($supplier, ['status' => 'paused']), $kyc, [$expiredCertificate], $options);
sq_check(
    '过期证书阻止恢复',
    $resumeExpired['allowed'] === false
        && $resumeExpired['status'] === 'paused'
        && $resumeExpired['assessment']['decision'] === 'rejected'
);

sq_check(
    '状态机拒绝非法流转',
    $sq->canTransition('prospect', 'active') === false
        && $sq->canTransition('blacklisted', 'active') === false
        && $sq->canTransition('active', 'paused') === true
        && $sq->canTransition('paused', 'active') === true
);

// 8. 拉黑动作与空输入边界
$blacklistMove = $sq->blacklist(array_replace($supplier, ['status' => 'active']), '重大质量事故', $today);
$blacklistAgain = $sq->blacklist(['status' => 'blacklisted'], '重复拉黑', $today);
sq_check(
    '拉黑动作生效且幂等',
    $blacklistMove['allowed'] === true
        && $blacklistMove['status'] === 'blacklisted'
        && $blacklistAgain['allowed'] === true
        && $blacklistAgain['changed'] === false
        && $sq->canTransition('blacklisted', 'active') === false
);

$empty = $sq->evaluate([], [], []);
sq_check(
    '空输入拒绝并输出缺失项',
    $empty['decision'] === 'rejected'
        && $empty['eligible'] === false
        && count($empty['missing']) >= 10
        && $empty['risk_level'] === 'critical'
);

$cleanRisk = $sq->riskScore($supplier, $kyc, [$validCertificate], $options);
sq_check('完整资料风险评分为低', $cleanRisk['score'] === 0 && $cleanRisk['level'] === 'low');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
