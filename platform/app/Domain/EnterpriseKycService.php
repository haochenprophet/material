<?php
declare(strict_types=1);

/**
 * KYC 服务：提交/审核企业实名材料，并把每次决策写入 sc_party_access_audit。
 * 只做状态机与账本，不做文件上传（材料 JSON 由调用方传 URL）。
 */
final class EnterpriseKycService
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** 当前 KYC 行，不存在返回 none 态默认值 */
    public function status(int $enterpriseId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM sc_enterprise_kyc WHERE enterprise_id = ? LIMIT 1');
        $st->execute([$enterpriseId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $row;
        }
        return ['enterprise_id' => $enterpriseId, 'status' => 'none', 'legal_name' => null, 'registration_no' => null, 'tax_no' => null];
    }

    /**
     * 提交实名材料：字段校验 → 状态迁移 → 审计。
     * @param array{legal_name?:string,registration_no?:string,tax_no?:string,docs?:array} $data
     */
    public function submit(int $enterpriseId, int $actorUserId, array $data): array
    {
        if ($enterpriseId < 1) {
            throw new InvalidArgumentException('enterprise_id 必须为正整数');
        }
        $existing = $this->status($enterpriseId);
        EnterpriseKyc::assertSubmit((string) ($existing['status'] ?? 'none'));
        $errors = EnterpriseKyc::validate($data);
        if ($errors !== []) {
            $this->audit($enterpriseId, $actorUserId, 'kyc.submit', false, 'validation:' . implode(',', $errors));
            throw new InvalidArgumentException('KYC 材料校验失败：' . implode(',', $errors));
        }
        $now = date('Y-m-d H:i:s');
        $legal = trim((string) $data['legal_name']);
        $reg = EnterpriseKyc::normalizeRegistrationNo((string) $data['registration_no']);
        $tax = isset($data['tax_no']) ? EnterpriseKyc::normalizeRegistrationNo((string) $data['tax_no']) : null;
        $docs = json_encode((array) ($data['docs'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        if (empty($existing['id'])) {
            $st = $this->pdo->prepare('INSERT INTO sc_enterprise_kyc (enterprise_id, status, legal_name, registration_no, tax_no, docs_json, submitted_at) VALUES (?,?,?,?,?,?,?)');
            $st->execute([$enterpriseId, 'submitted', $legal, $reg, $tax, $docs, $now]);
        } else {
            $st = $this->pdo->prepare('UPDATE sc_enterprise_kyc SET status=\'submitted\', legal_name=?, registration_no=?, tax_no=?, docs_json=?, submitted_at=?, reviewed_at=NULL, reviewer_id=NULL, reject_reason=NULL WHERE enterprise_id=?');
            $st->execute([$legal, $reg, $tax, $docs, $now, $enterpriseId]);
        }
        $this->audit($enterpriseId, $actorUserId, 'kyc.submit', true, 'submitted');
        return $this->status($enterpriseId);
    }

    /** 审核：approve=true → verified；false → rejected + 原因 */
    public function review(int $enterpriseId, int $reviewerId, bool $approve, string $reason = ''): array
    {
        $current = $this->status($enterpriseId);
        if ((string) ($current['status'] ?? '') === 'none') {
            throw new DomainException('企业未提交实名材料');
        }
        EnterpriseKyc::assertReview((string) $current['status']);
        if (!$approve && trim($reason) === '') {
            throw new InvalidArgumentException('驳回必须填写原因');
        }
        $status = $approve ? 'verified' : 'rejected';
        $st = $this->pdo->prepare('UPDATE sc_enterprise_kyc SET status=?, reviewed_at=?, reviewer_id=?, reject_reason=? WHERE enterprise_id=?');
        $st->execute([$status, date('Y-m-d H:i:s'), $reviewerId, $approve ? null : mb_substr($reason, 0, 500), $enterpriseId]);
        $this->audit($enterpriseId, $reviewerId, 'kyc.review.' . $status, true, $approve ? 'approved' : 'rejected');
        return $this->status($enterpriseId);
    }

    /** @return array<int,array<string,mixed>> */
    public function auditTrail(int $enterpriseId, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $st = $this->pdo->prepare('SELECT id, action, allowed, reason, user_id, created_at FROM sc_party_access_audit WHERE enterprise_id = ? ORDER BY id DESC LIMIT ' . $limit);
        $st->execute([$enterpriseId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** 角色开通前置检查（供 PartyAccessPolicy 调用方使用） */
    public function roleGate(int $enterpriseId, string $targetRole): array
    {
        $kyc = (string) $this->status($enterpriseId)['status'];
        return ['kyc_status' => $kyc, 'allowed' => EnterpriseKyc::roleAllowed($kyc, $targetRole)];
    }

    private function audit(int $enterpriseId, int $userId, string $action, bool $allowed, string $reason): void
    {
        try {
            $st = $this->pdo->prepare('INSERT INTO sc_party_access_audit (enterprise_id, user_id, action, allowed, reason) VALUES (?,?,?,?,?)');
            $st->execute([$enterpriseId, $userId > 0 ? $userId : null, $action, $allowed ? 1 : 0, mb_substr($reason, 0, 255)]);
        } catch (Throwable) {
            // 审计表缺失时不影响主流程（可由巡检补齐）
        }
    }
}
