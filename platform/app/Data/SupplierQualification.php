<?php
declare(strict_types=1);

/**
 * 供应商准入 / 资格领域模型（纯数组，不访问数据库，不依赖 Composer）。
 *
 * 职责：
 * 1. 供应商档案与 KYC 资料完整性；
 * 2. 资质证书有效期、到期预警与缺失项；
 * 3. KYC / 审核评分与风险等级；
 * 4. 准入通过、条件通过、拒绝，以及暂停 / 恢复 / 黑名单；
 * 5. 输出结构化结论，便于页面、报表或仓储层直接消费。
 *
 * 数据库字段映射与风控边界见 docs/SUPPLIER-QUALIFICATION.md。
 */
final class SupplierQualification
{
    /** 与 sc_supplier.status 的枚举保持一致。 */
    public const STATUSES = ['prospect', 'qualified', 'active', 'paused', 'blacklisted'];

    /** 准入结论：通过 / 条件通过 / 拒绝。 */
    public const DECISIONS = ['approved', 'conditional', 'rejected'];

    /** 风险等级：低 / 中 / 高 / 严重。 */
    public const RISK_LEVELS = ['low', 'medium', 'high', 'critical'];

    /** 与 sc_supplier.supplier_type 的枚举保持一致。 */
    public const SUPPLIER_TYPES = ['manufacturer', 'distributor', 'broker', 'service'];

    /** 供应商档案准入必填字段（对应 sc_supplier）。 */
    public const PROFILE_REQUIRED = ['code', 'name', 'supplier_type', 'owner', 'email', 'phone'];

    /** KYC / 商家认证必填字段（对应 merchant_kyc）。 */
    public const KYC_REQUIRED = [
        'legal_name',
        'license_no',
        'tax_no',
        'legal_person',
        'contact_name',
        'contact_phone',
        'agreement_version',
        'agreement_signed_at',
    ];

    /** 默认证书到期预警天数。 */
    public const DEFAULT_WARNING_DAYS = 30;

    /** 默认 KYC 评分合格线。 */
    public const DEFAULT_MIN_KYC_SCORE = 60;

    private const PROFILE_LABELS = [
        'code' => '供应商编码',
        'name' => '供应商名称',
        'supplier_type' => '供应商类型',
        'owner' => '负责人',
        'email' => '邮箱',
        'phone' => '电话',
    ];

    private const KYC_LABELS = [
        'legal_name' => '企业名称',
        'license_no' => '统一社会信用代码/执照号',
        'tax_no' => '税号',
        'legal_person' => '法人',
        'contact_name' => '联系人',
        'contact_phone' => '联系电话',
        'agreement_version' => '协议版本',
        'agreement_signed_at' => '协议签署时间',
        'documents' => 'KYC 材料',
    ];

    private const CERT_LABELS = [
        'valid' => '有效',
        'expiring' => '即将到期',
        'expired' => '已过期',
        'rejected' => '已驳回',
        'pending' => '待审核',
        'invalid' => '日期无效',
        'missing' => '缺少有效期',
    ];

    /**
     * 供应商生命周期状态机。拒绝不是 sc_supplier 的状态，
     * 因此拒绝时保持原状态并输出拒绝结论，见文档说明。
     */
    private const TRANSITIONS = [
        'prospect' => ['qualified', 'blacklisted'],
        'qualified' => ['active', 'paused', 'blacklisted'],
        'active' => ['paused', 'blacklisted'],
        'paused' => ['active', 'qualified', 'blacklisted'],
        'blacklisted' => [],
    ];

    /**
     * 档案完整性。
     *
     * @return array{total:int,filled:int,missing:array<int,string>,missing_labels:array<int,string>,score:int,complete:bool}
     */
    public function profileCompleteness(array $supplier, array $required = self::PROFILE_REQUIRED): array
    {
        [$filled, $missing] = $this->checkFields($supplier, $required);
        $total = count($required);

        return [
            'total' => $total,
            'filled' => count($filled),
            'missing' => $missing,
            'missing_labels' => array_map(fn (string $field): string => $this->profileLabel($field), $missing),
            'score' => $total === 0 ? 100 : (int) round(count($filled) / $total * 100),
            'complete' => $missing === [],
        ];
    }

    /**
     * KYC / 商家认证资料完整性。
     *
     * @return array{total:int,filled:int,missing:array<int,string>,missing_labels:array<int,string>,score:int,complete:bool}
     */
    public function kycCompleteness(array $kyc, array $required = self::KYC_REQUIRED): array
    {
        [$filled, $missing] = $this->checkFields($kyc, $required);
        $total = count($required);

        return [
            'total' => $total,
            'filled' => count($filled),
            'missing' => $missing,
            'missing_labels' => array_map(fn (string $field): string => $this->kycLabel($field), $missing),
            'score' => $total === 0 ? 100 : (int) round(count($filled) / $total * 100),
            'complete' => $missing === [],
        ];
    }

    /**
     * KYC / 审核评分：身份 30 + 联系 15 + 材料 20 + 保证金 15 + 协议 20，满分 100。
     *
     * @return array{score:int,components:array<string,int>,missing:array<int,string>,documents:int,deposit:float,min_deposit:float,deposit_ok:bool,status:string}
     */
    public function kycScore(array $kyc, array $options = []): array
    {
        $required = $this->kycRequired($options);
        $completeness = $this->kycCompleteness($kyc, $required);
        $documents = $this->documentCount($kyc['documents'] ?? null);
        $minDeposit = max(0.0, $this->float($options['min_deposit'] ?? 0));
        $deposit = max(0.0, $this->float($kyc['deposit_amount'] ?? 0));

        $components = [
            'identity' => $this->percentFilled($kyc, ['legal_name', 'license_no', 'tax_no', 'legal_person']),
            'contact' => $this->percentFilled($kyc, ['contact_name', 'contact_phone']),
            'documents' => $documents > 0 ? 100 : 0,
            'deposit' => $minDeposit <= 0.0
                ? 100
                : (int) round(min(1.0, $deposit / $minDeposit) * 100),
            'agreement' => $this->percentFilled($kyc, ['agreement_version', 'agreement_signed_at']),
        ];
        $weights = ['identity' => 30, 'contact' => 15, 'documents' => 20, 'deposit' => 15, 'agreement' => 20];

        $score = 0;
        foreach ($weights as $key => $weight) {
            $score += $components[$key] * $weight / 100;
        }

        return [
            'score' => max(0, min(100, (int) round($score))),
            'components' => $components,
            'missing' => $completeness['missing'],
            'documents' => $documents,
            'deposit' => $deposit,
            'min_deposit' => $minDeposit,
            'deposit_ok' => $minDeposit <= 0.0 || $deposit >= $minDeposit,
            'status' => strtolower(trim((string) ($kyc['status'] ?? 'pending'))),
        ];
    }

    /**
     * 单项资质证书状态。
     *
     * 返回 status：
     * valid / expiring / expired / rejected / pending / invalid / missing。
     * days_left 为相对 today 的自然日差；过期时为负数。
     *
     * @return array{qualification_type:string,certificate_no:string,valid_until:string,normalized_valid_until:?string,status:string,status_label:string,days_left:?int,blocking:bool,alert:string}
     */
    public function certificateStatus(
        array $certificate,
        ?string $today = null,
        int $warningDays = self::DEFAULT_WARNING_DAYS
    ): array {
        $today = $this->normaliseToday($today);
        $warningDays = max(0, $warningDays);

        $type = trim((string) ($certificate['qualification_type'] ?? $certificate['type'] ?? ''));
        $number = trim((string) ($certificate['certificate_no'] ?? ''));
        $rawValidUntil = trim((string) ($certificate['valid_until'] ?? ''));
        $declared = strtolower(trim((string) ($certificate['status'] ?? 'valid')));
        $validUntil = $this->parseDate($rawValidUntil);
        $daysLeft = $validUntil === null ? null : $this->daysBetween($today, $validUntil);

        $status = 'valid';
        $blocking = false;

        if ($declared === 'rejected') {
            $status = 'rejected';
            $blocking = true;
        } elseif ($declared === 'expired') {
            $status = 'expired';
            $blocking = true;
        } elseif ($validUntil === null) {
            $status = $rawValidUntil === '' ? 'missing' : 'invalid';
            $blocking = true;
        } elseif ($daysLeft !== null && $daysLeft < 0) {
            $status = 'expired';
            $blocking = true;
        } elseif ($declared === 'pending') {
            $status = 'pending';
            $blocking = true;
        } elseif ($daysLeft !== null && $daysLeft <= $warningDays) {
            $status = 'expiring';
        }

        $subject = $type !== '' ? $type : '资质';
        if ($number !== '') {
            $subject .= '（' . $number . '）';
        }
        $alert = match ($status) {
            'valid' => $subject . '有效，有效期至 ' . (string) $validUntil,
            'expiring' => $subject . '将于 ' . (int) $daysLeft . ' 天后到期（' . (string) $validUntil . '）',
            'expired' => $daysLeft !== null && $daysLeft < 0
                ? $subject . '已于 ' . abs($daysLeft) . ' 天前过期（' . (string) $validUntil . '）'
                : $subject . '已过期',
            'rejected' => $subject . '已被驳回',
            'pending' => $subject . '待审核',
            'invalid' => $subject . '有效期格式无效：' . $rawValidUntil,
            'missing' => $subject . '缺少有效期',
            default => $subject . '状态未知',
        };

        return [
            'qualification_type' => $type,
            'certificate_no' => $number,
            'valid_until' => $rawValidUntil,
            'normalized_valid_until' => $validUntil,
            'status' => $status,
            'status_label' => self::CERT_LABELS[$status] ?? $status,
            'days_left' => $daysLeft,
            'blocking' => $blocking,
            'alert' => $alert,
        ];
    }

    /**
     * 证书到期预警：按 expired / expiring 分类输出。
     *
     * @return array{today:string,warning_days:int,expired:array<int,array<string,mixed>>,expiring:array<int,array<string,mixed>>,alerts:array<int,array<string,mixed>>}
     */
    public function expiryAlerts(
        array $qualifications,
        ?string $today = null,
        int $warningDays = self::DEFAULT_WARNING_DAYS
    ): array {
        $today = $this->normaliseToday($today);
        $warningDays = max(0, $warningDays);
        $expired = [];
        $expiring = [];

        foreach ($qualifications as $qualification) {
            if (!is_array($qualification)) {
                continue;
            }
            $certificate = $this->certificateStatus($qualification, $today, $warningDays);
            if ($certificate['status'] === 'expired') {
                $expired[] = $certificate;
            } elseif ($certificate['status'] === 'expiring') {
                $expiring[] = $certificate;
            }
        }

        return [
            'today' => $today,
            'warning_days' => $warningDays,
            'expired' => $expired,
            'expiring' => $expiring,
            'alerts' => array_merge($expired, $expiring),
        ];
    }

    /**
     * 综合风险评分，0 最低、100 最高。
     *
     * @return array{score:int,level:string,reasons:array<int,array{code:string,points:int,message:string}>}
     */
    public function riskScore(array $supplier, array $kyc = [], array $qualifications = [], array $options = []): array
    {
        $today = $this->normaliseToday(isset($options['today']) ? (string) $options['today'] : null);
        $warningDays = max(0, (int) ($options['warning_days'] ?? self::DEFAULT_WARNING_DAYS));
        $minKycScore = $this->clampInt((int) ($options['min_kyc_score'] ?? self::DEFAULT_MIN_KYC_SCORE), 0, 100);
        $minDeposit = max(0.0, $this->float($options['min_deposit'] ?? 0));
        $requiredTypes = $this->requiredQualificationTypes($options);
        $requiredProfile = $this->profileRequired($options);
        $requiredKyc = $this->kycRequired($options);

        $points = 0;
        $reasons = [];
        $add = static function (int $value, string $code, string $message) use (&$points, &$reasons): void {
            if ($value <= 0) {
                return;
            }
            $points += $value;
            $reasons[] = ['code' => $code, 'points' => $value, 'message' => $message];
        };

        if ($this->isBlacklisted($supplier)) {
            $add(100, 'blacklisted', '供应商处于黑名单');
        }
        if ($this->status($supplier) === 'paused' && empty($options['allow_paused'])) {
            $add(25, 'paused', '供应商处于暂停状态');
        }

        $kycStatus = strtolower(trim((string) ($kyc['status'] ?? 'pending')));
        if ($kyc !== [] && in_array($kycStatus, ['rejected', 'expired'], true)) {
            $add(60, 'kyc_status', 'KYC 状态为 ' . $kycStatus);
        }

        $profile = $this->profileCompleteness($supplier, $requiredProfile);
        if ($profile['missing'] !== []) {
            $add(min(32, count($profile['missing']) * 8), 'profile_missing', '供应商档案缺少 ' . count($profile['missing']) . ' 项');
        }

        $kycCompleteness = $this->kycCompleteness($kyc, $requiredKyc);
        if ($kycCompleteness['missing'] !== []) {
            $add(min(32, count($kycCompleteness['missing']) * 6), 'kyc_missing', 'KYC 缺少 ' . count($kycCompleteness['missing']) . ' 项');
        }

        $score = $this->kycScore($kyc, ['min_deposit' => $minDeposit, 'required_kyc' => $requiredKyc]);
        if ($score['score'] < $minKycScore) {
            $add(max(1, min(30, (int) ceil(($minKycScore - $score['score']) / 2))), 'kyc_score', 'KYC 评分 ' . $score['score'] . ' 低于阈值 ' . $minKycScore);
        }
        if ($score['documents'] === 0) {
            $add(10, 'documents_missing', '未上传 KYC 材料');
        }
        if (!$score['deposit_ok']) {
            $add(10, 'deposit_low', '保证金低于要求');
        }

        $qualificationsReview = $this->qualificationAssessment($qualifications, $requiredTypes, $today, $warningDays);
        $blockingPoints = 0;
        foreach ($qualificationsReview['blocking'] as $certificate) {
            $blockingPoints += $certificate['status'] === 'expired' ? 55 : 50;
        }
        if ($blockingPoints > 0) {
            $add(min(80, $blockingPoints), 'qualification_blocking', count($qualificationsReview['blocking']) . ' 项资质不可用');
        }
        if ($qualificationsReview['missingRequired'] !== []) {
            $add(min(70, count($qualificationsReview['missingRequired']) * 50), 'qualification_missing', '缺少必选资质 ' . count($qualificationsReview['missingRequired']) . ' 项');
        }
        if ($qualificationsReview['expiring'] !== []) {
            $add(min(30, count($qualificationsReview['expiring']) * 15), 'qualification_expiring', count($qualificationsReview['expiring']) . ' 项资质临近到期');
        }
        if ($qualificationsReview['nonBlocking'] !== []) {
            $add(min(20, count($qualificationsReview['nonBlocking']) * 10), 'qualification_other', '存在非必选资质异常');
        }

        if (array_key_exists('rating', $supplier) && $supplier['rating'] !== null && $supplier['rating'] !== '') {
            $rating = $this->float($supplier['rating']);
            if ($rating < 2.0) {
                $add(30, 'rating_critical', '供应商评分低于 2.0');
            } elseif ($rating < 3.0) {
                $add(15, 'rating_low', '供应商评分低于 3.0');
            } elseif ($rating < 4.0) {
                $add(5, 'rating_medium', '供应商评分低于 4.0');
            }
        }

        $points = max(0, min(100, $points));

        return [
            'score' => $points,
            'level' => $this->riskLevel($points),
            'reasons' => $reasons,
        ];
    }

    /**
     * 主入口：评估供应商准入，输出结构化结论。
     *
     * options：
     * - today / warning_days / min_kyc_score / min_deposit
     * - required_profile / required_kyc / required_qualifications
     * - allow_paused（恢复场景）/ manual_review
     *
     * @return array<string,mixed>
     */
    public function evaluate(array $supplier, array $kyc = [], array $qualifications = [], array $options = []): array
    {
        $today = $this->normaliseToday(isset($options['today']) ? (string) $options['today'] : null);
        $warningDays = max(0, (int) ($options['warning_days'] ?? self::DEFAULT_WARNING_DAYS));
        $minKycScore = $this->clampInt((int) ($options['min_kyc_score'] ?? self::DEFAULT_MIN_KYC_SCORE), 0, 100);
        $minDeposit = max(0.0, $this->float($options['min_deposit'] ?? 0));
        $requiredTypes = $this->requiredQualificationTypes($options);
        $requiredProfile = $this->profileRequired($options);
        $requiredKyc = $this->kycRequired($options);

        $profile = $this->profileCompleteness($supplier, $requiredProfile);
        $kycCompleteness = $this->kycCompleteness($kyc, $requiredKyc);
        $kycScore = $this->kycScore($kyc, ['min_deposit' => $minDeposit, 'required_kyc' => $requiredKyc]);
        $qualificationsReview = $this->qualificationAssessment($qualifications, $requiredTypes, $today, $warningDays);

        $missing = [];
        foreach ($profile['missing'] as $field) {
            $missing[] = ['category' => 'profile', 'field' => $field, 'label' => $this->profileLabel($field), 'blocking' => true];
        }
        foreach ($kycCompleteness['missing'] as $field) {
            $missing[] = ['category' => 'kyc', 'field' => $field, 'label' => $this->kycLabel($field), 'blocking' => true];
        }
        if ($kycScore['documents'] === 0) {
            $missing[] = ['category' => 'kyc', 'field' => 'documents', 'label' => 'KYC 材料', 'blocking' => true];
        }
        foreach ($qualificationsReview['missingRequired'] as $type) {
            $missing[] = ['category' => 'qualification', 'field' => $type, 'label' => $type, 'blocking' => true];
        }

        $blockers = [];
        $conditions = [];
        $warnings = [];

        $status = $this->status($supplier);
        $blacklisted = $this->isBlacklisted($supplier);
        if ($blacklisted) {
            $blockers[] = ['code' => 'blacklisted', 'message' => '供应商处于黑名单'];
        }
        if ($status === 'paused' && empty($options['allow_paused'])) {
            $blockers[] = ['code' => 'supplier_paused', 'message' => '供应商已暂停，需先恢复'];
        }
        if (!$profile['complete']) {
            $blockers[] = ['code' => 'profile_incomplete', 'message' => '供应商档案缺少：' . implode('、', $profile['missing_labels'])];
        }
        if ($kyc === []) {
            $blockers[] = ['code' => 'kyc_missing', 'message' => '未提交 KYC 资料'];
        } elseif (!$kycCompleteness['complete']) {
            $blockers[] = ['code' => 'kyc_incomplete', 'message' => 'KYC 资料缺少：' . implode('、', $kycCompleteness['missing_labels'])];
        }

        $kycStatus = strtolower(trim((string) ($kyc['status'] ?? 'pending')));
        if ($kyc !== [] && in_array($kycStatus, ['rejected', 'expired'], true)) {
            $blockers[] = ['code' => 'kyc_status', 'message' => 'KYC 状态为 ' . $kycStatus];
        }
        if ($kycScore['documents'] === 0) {
            $blockers[] = ['code' => 'kyc_documents_missing', 'message' => '未上传 KYC 材料'];
        }
        foreach ($qualificationsReview['blocking'] as $certificate) {
            $blockers[] = ['code' => 'qualification_' . $certificate['status'], 'message' => $certificate['alert']];
        }
        foreach ($qualificationsReview['missingRequired'] as $type) {
            $blockers[] = ['code' => 'qualification_missing', 'message' => '缺少必选资质：' . $type];
        }

        foreach ($qualificationsReview['expiring'] as $certificate) {
            $conditions[] = ['code' => 'qualification_expiring', 'message' => $certificate['alert']];
        }
        foreach ($qualificationsReview['nonBlocking'] as $certificate) {
            $conditions[] = ['code' => 'qualification_issue', 'message' => $certificate['alert']];
        }
        if ($kyc !== [] && $kycCompleteness['complete'] && $kycStatus === 'pending') {
            $conditions[] = ['code' => 'kyc_pending', 'message' => 'KYC 资料完整，等待审核'];
        }
        if (!$kycScore['deposit_ok']) {
            $conditions[] = ['code' => 'deposit_low', 'message' => '保证金不足：' . $kycScore['deposit'] . ' < ' . $kycScore['min_deposit']];
        }
        if ($kyc !== [] && $kycCompleteness['complete'] && $kycScore['score'] < $minKycScore) {
            $conditions[] = ['code' => 'kyc_score_low', 'message' => 'KYC 评分 ' . $kycScore['score'] . ' 低于阈值 ' . $minKycScore];
        }
        if (array_key_exists('rating', $supplier)) {
            $rating = $this->float($supplier['rating']);
            if ($rating < 3.0) {
                $conditions[] = ['code' => 'rating_low', 'message' => '供应商评分低于 3.0'];
            }
        }
        if (!in_array(strtolower(trim((string) ($supplier['supplier_type'] ?? ''))), self::SUPPLIER_TYPES, true)) {
            $warnings[] = '供应商类型缺失或未知，按未知类型记录';
        }
        $email = trim((string) ($supplier['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $warnings[] = '邮箱格式无效';
        }
        if (!empty($options['manual_review'])) {
            $conditions[] = ['code' => 'manual_review', 'message' => '需要人工复核'];
        }

        $risk = $this->riskScore($supplier, $kyc, $qualifications, $options);
        if ($blockers !== [] && $risk['score'] < 46) {
            $risk['reasons'][] = ['code' => 'admission_blocked', 'points' => 46 - $risk['score'], 'message' => '存在准入阻断项'];
            $risk['score'] = 46;
            $risk['level'] = $this->riskLevel(46);
        } elseif ($blockers === [] && $conditions !== [] && $risk['score'] < 21) {
            $risk['reasons'][] = ['code' => 'admission_conditional', 'points' => 21 - $risk['score'], 'message' => '存在条件放行项'];
            $risk['score'] = 21;
            $risk['level'] = $this->riskLevel(21);
        }
        if ($blockers === [] && $conditions === [] && in_array($risk['level'], ['high', 'critical'], true)) {
            $conditions[] = ['code' => 'risk_high', 'message' => '综合风险等级偏高'];
        }

        if ($blockers !== []) {
            $decision = 'rejected';
        } elseif ($conditions !== []) {
            $decision = 'conditional';
        } else {
            $decision = 'approved';
        }

        $nextStatus = $decision === 'rejected' ? $status : 'qualified';
        $expiredCertificates = array_values(array_filter(
            $qualificationsReview['certificates'],
            static fn (array $certificate): bool => $certificate['status'] === 'expired'
        ));
        $expiryAlerts = [
            'today' => $today,
            'warning_days' => $warningDays,
            'expired' => $expiredCertificates,
            'expiring' => $qualificationsReview['expiring'],
            'alerts' => array_merge($expiredCertificates, $qualificationsReview['expiring']),
        ];

        $summary = match ($decision) {
            'approved' => '准入通过：资料完整，KYC 评分 ' . $kycScore['score'] . '，风险' . $this->riskLabel($risk['level']) . '。',
            'conditional' => '条件通过：' . count($conditions) . ' 项条件待满足，风险' . $this->riskLabel($risk['level']) . '。',
            default => '准入拒绝：' . count($blockers) . ' 项阻断，' . count($missing) . ' 项缺失，风险' . $this->riskLabel($risk['level']) . '。',
        };

        return [
            'decision' => $decision,
            'eligible' => $decision !== 'rejected',
            'next_status' => $nextStatus,
            'status' => $status,
            'blacklisted' => $blacklisted,
            'profile' => $profile,
            'kyc_completeness' => $kycCompleteness,
            'kyc_score' => $kycScore['score'],
            'kyc_components' => $kycScore['components'],
            'certificates' => $qualificationsReview['certificates'],
            'expiry_alerts' => $expiryAlerts,
            'missing' => $missing,
            'blockers' => $blockers,
            'conditions' => $conditions,
            'warnings' => $warnings,
            'risk_score' => $risk['score'],
            'risk_level' => $risk['level'],
            'risk_reasons' => $risk['reasons'],
            'required_qualifications' => $requiredTypes,
            'today' => $today,
            'summary' => $summary,
        ];
    }

    /** 风险阈值：<=20 低，<=45 中，<=70 高，>70 严重。 */
    public function riskLevel(int $score): string
    {
        $score = $this->clampInt($score, 0, 100);

        return match (true) {
            $score <= 20 => 'low',
            $score <= 45 => 'medium',
            $score <= 70 => 'high',
            default => 'critical',
        };
    }

    /** 状态流转是否允许。 */
    public function canTransition(string $from, string $to): bool
    {
        $from = strtolower(trim($from));
        $to = strtolower(trim($to));

        return in_array($from, self::STATUSES, true)
            && in_array($to, self::STATUSES, true)
            && in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * 执行状态流转（只计算，不写数据库）。
     *
     * @return array{allowed:bool,changed:bool,from:string,to:string,reason:string}
     */
    public function transition(string $from, string $to, array $context = []): array
    {
        $from = strtolower(trim($from));
        $to = strtolower(trim($to));

        if (!in_array($from, self::STATUSES, true)) {
            return ['allowed' => false, 'changed' => false, 'from' => $from, 'to' => $to, 'reason' => '未知的起始状态：' . $from];
        }
        if (!in_array($to, self::STATUSES, true)) {
            return ['allowed' => false, 'changed' => false, 'from' => $from, 'to' => $to, 'reason' => '未知的目标状态：' . $to];
        }
        if ($from === $to) {
            return ['allowed' => true, 'changed' => false, 'from' => $from, 'to' => $to, 'reason' => '状态未变化'];
        }
        if (!in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            return ['allowed' => false, 'changed' => false, 'from' => $from, 'to' => $to, 'reason' => '不允许从 ' . $from . ' 流转到 ' . $to];
        }
        if ($to === 'active' && array_key_exists('eligible', $context) && $context['eligible'] === false) {
            return ['allowed' => false, 'changed' => false, 'from' => $from, 'to' => $to, 'reason' => '准入评估未通过，不能恢复为 active'];
        }

        return ['allowed' => true, 'changed' => true, 'from' => $from, 'to' => $to, 'reason' => ''];
    }

    /**
     * 暂停供应商。
     *
     * @return array<string,mixed>
     */
    public function suspend(array $supplier, string $reason, ?string $today = null): array
    {
        $from = $this->status($supplier);
        $move = $this->transition($from, 'paused');
        $move['status'] = $move['allowed'] ? 'paused' : $from;
        $move['reason'] = $move['allowed'] ? '暂停原因：' . trim($reason) : $move['reason'];
        $move['note'] = trim($reason);
        $move['at'] = $this->normaliseToday($today);

        return $move;
    }

    /**
     * 拉黑供应商。黑名单不可自动恢复，只能人工复核。
     *
     * @return array<string,mixed>
     */
    public function blacklist(array $supplier, string $reason, ?string $today = null): array
    {
        $from = $this->status($supplier);
        $at = $this->normaliseToday($today);
        if ($from === 'blacklisted') {
            return [
                'allowed' => true,
                'changed' => false,
                'from' => $from,
                'to' => 'blacklisted',
                'status' => 'blacklisted',
                'reason' => '已在黑名单中，无需重复操作',
                'note' => trim($reason),
                'at' => $at,
            ];
        }

        $move = $this->transition($from, 'blacklisted');
        $move['status'] = $move['allowed'] ? 'blacklisted' : $from;
        $move['reason'] = $move['allowed'] ? '已加入黑名单：' . trim($reason) : $move['reason'];
        $move['note'] = trim($reason);
        $move['at'] = $at;

        return $move;
    }

    /**
     * 恢复暂停中的供应商：先按准入标准重新评估，通过才允许 active。
     *
     * @return array<string,mixed>
     */
    public function resume(array $supplier, array $kyc = [], array $qualifications = [], array $options = []): array
    {
        $from = $this->status($supplier);
        if ($from !== 'paused') {
            return [
                'allowed' => false,
                'changed' => false,
                'from' => $from,
                'to' => 'active',
                'status' => $from,
                'reason' => '只有暂停中的供应商可以恢复',
                'assessment' => null,
            ];
        }

        $options['allow_paused'] = true;
        $assessment = $this->evaluate($supplier, $kyc, $qualifications, $options);
        if ($assessment['decision'] !== 'approved') {
            return [
                'allowed' => false,
                'changed' => false,
                'from' => 'paused',
                'to' => 'active',
                'status' => 'paused',
                'decision' => $assessment['decision'],
                'reason' => '恢复前评估未通过：' . $this->blockerSummary($assessment),
                'assessment' => $assessment,
            ];
        }

        $move = $this->transition('paused', 'active', ['eligible' => true]);
        $move['status'] = $move['allowed'] ? 'active' : 'paused';
        $move['decision'] = 'approved';
        $move['reason'] = $move['allowed'] ? '已恢复为 active' : $move['reason'];
        $move['assessment'] = $assessment;
        $move['at'] = $this->normaliseToday(isset($options['today']) ? (string) $options['today'] : null);

        return $move;
    }

    /**
     * @return array{0:array<int,string>,1:array<int,string>} [filled, missing]
     */
    private function checkFields(array $data, array $required): array
    {
        $filled = [];
        $missing = [];
        foreach ($required as $field) {
            if ($this->isFilled($data[$field] ?? null)) {
                $filled[] = $field;
            } else {
                $missing[] = $field;
            }
        }

        return [$filled, $missing];
    }

    private function isFilled(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }
        if (is_string($value)) {
            return trim($value) !== '';
        }
        if (is_array($value)) {
            return $value !== [];
        }
        if (is_bool($value)) {
            return $value;
        }

        return true;
    }

    /** @param array<int,string> $fields */
    private function percentFilled(array $data, array $fields): int
    {
        if ($fields === []) {
            return 100;
        }
        $filled = 0;
        foreach ($fields as $field) {
            if ($this->isFilled($data[$field] ?? null)) {
                $filled++;
            }
        }

        return (int) round($filled / count($fields) * 100);
    }

    private function documentCount(mixed $documents): int
    {
        if (is_string($documents)) {
            $documents = trim($documents);
            if ($documents === '') {
                return 0;
            }
            $decoded = json_decode($documents, true);
            if (is_array($decoded)) {
                return count($decoded);
            }

            return 1;
        }
        if (is_array($documents)) {
            return count($documents);
        }

        return 0;
    }

    /**
     * 资质汇总：按必选类型判断阻断、到期预警和非必选问题。
     *
     * @return array{certificates:array<int,array<string,mixed>>,blocking:array<int,array<string,mixed>>,nonBlocking:array<int,array<string,mixed>>,expiring:array<int,array<string,mixed>>,missingRequired:array<int,string>}
     */
    private function qualificationAssessment(
        array $qualifications,
        array $requiredTypes,
        string $today,
        int $warningDays
    ): array {
        $requiredLookup = array_map(
            static fn (string $type): string => strtolower($type),
            $requiredTypes
        );
        $certificates = [];
        $issues = [];
        $expiring = [];
        $seen = [];

        foreach ($qualifications as $qualification) {
            if (!is_array($qualification)) {
                continue;
            }
            $certificate = $this->certificateStatus($qualification, $today, $warningDays);
            $type = strtolower($certificate['qualification_type']);
            if ($type !== '') {
                $seen[$type] = true;
            }
            $required = $requiredLookup === [] || in_array($type, $requiredLookup, true);
            $certificate['required'] = $required;
            $certificates[] = $certificate;

            if ($certificate['status'] === 'expiring') {
                $expiring[] = $certificate;
            }
            if (in_array($certificate['status'], ['expired', 'rejected', 'pending', 'invalid', 'missing'], true)) {
                $issues[] = $certificate;
            }
        }

        $missingRequired = [];
        foreach ($requiredTypes as $type) {
            if (!isset($seen[strtolower($type)])) {
                $missingRequired[] = $type;
            }
        }

        $blocking = [];
        $nonBlocking = [];
        foreach ($issues as $issue) {
            if ($issue['required']) {
                $blocking[] = $issue;
            } else {
                $nonBlocking[] = $issue;
            }
        }

        return [
            'certificates' => $certificates,
            'blocking' => $blocking,
            'nonBlocking' => $nonBlocking,
            'expiring' => $expiring,
            'missingRequired' => $missingRequired,
        ];
    }

    private function status(array $supplier): string
    {
        $status = strtolower(trim((string) ($supplier['status'] ?? 'prospect')));

        return in_array($status, self::STATUSES, true) ? $status : 'prospect';
    }

    private function isBlacklisted(array $supplier): bool
    {
        if ($this->status($supplier) === 'blacklisted') {
            return true;
        }
        $flag = $supplier['blacklisted'] ?? $supplier['is_blacklisted'] ?? false;
        if (is_bool($flag)) {
            return $flag;
        }
        if (is_int($flag) || is_float($flag)) {
            return (int) $flag === 1;
        }

        return in_array(strtolower(trim((string) $flag)), ['1', 'true', 'yes', 'y'], true);
    }

    /** @return array<int,string> */
    private function profileRequired(array $options): array
    {
        return $this->fieldList($options['required_profile'] ?? self::PROFILE_REQUIRED);
    }

    /** @return array<int,string> */
    private function kycRequired(array $options): array
    {
        return $this->fieldList($options['required_kyc'] ?? self::KYC_REQUIRED);
    }

    /**
     * @return array<int,string>
     */
    private function fieldList(mixed $fields): array
    {
        if (!is_array($fields)) {
            $fields = [$fields];
        }
        $list = [];
        foreach ($fields as $field) {
            if (!is_scalar($field)) {
                continue;
            }
            $field = strtolower(trim((string) $field));
            if ($field !== '') {
                $list[] = $field;
            }
        }

        return array_values(array_unique($list));
    }

    /** @return array<int,string> 保留原始大小写用于展示，比较时统一小写。 */
    private function requiredQualificationTypes(array $options): array
    {
        $raw = $options['required_qualifications'] ?? [];
        if (!is_array($raw)) {
            $raw = [$raw];
        }
        $types = [];
        foreach ($raw as $type) {
            if (!is_scalar($type)) {
                continue;
            }
            $type = trim((string) $type);
            if ($type !== '') {
                $types[] = $type;
            }
        }

        return array_values(array_unique($types));
    }

    private function normaliseToday(?string $today): string
    {
        $parsed = $this->parseDate($today);
        if ($parsed !== null) {
            return $parsed;
        }

        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d');
    }

    private function parseDate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $matches) !== 1) {
            return null;
        }
        $date = $matches[1] . '-' . $matches[2] . '-' . $matches[3];
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();
        if ($parsed === false) {
            return null;
        }
        if ($errors !== false && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
            return null;
        }

        return $parsed->format('Y-m-d');
    }

    private function daysBetween(string $from, string $to): int
    {
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($from . ' 00:00:00', $utc);
        $end = new DateTimeImmutable($to . ' 00:00:00', $utc);

        return (int) $start->diff($end)->format('%r%a');
    }

    private function float(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return 0.0;
    }

    private function clampInt(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }

    private function profileLabel(string $field): string
    {
        return self::PROFILE_LABELS[$field] ?? $field;
    }

    private function kycLabel(string $field): string
    {
        return self::KYC_LABELS[$field] ?? $field;
    }

    private function riskLabel(string $level): string
    {
        return match ($level) {
            'low' => '低',
            'medium' => '中',
            'high' => '高',
            'critical' => '严重',
            default => $level,
        };
    }

    private function blockerSummary(array $assessment): string
    {
        $messages = [];
        foreach ($assessment['blockers'] ?? [] as $blocker) {
            if (is_array($blocker) && isset($blocker['message'])) {
                $messages[] = (string) $blocker['message'];
            }
        }
        if ($messages === []) {
            return '存在待满足条件';
        }

        return implode('；', array_slice($messages, 0, 3));
    }
}

