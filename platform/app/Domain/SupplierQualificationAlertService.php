<?php
declare(strict_types=1);

/** 供应商资质到期提醒：过期/30 天内到期，通知运营。 */
final class SupplierQualificationAlertService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function scan(bool $execute = true): array
    {
        $expired = []; $near = [];
        try {
            $rows = $this->pdo->query('SELECT supplier_id,qualification_type,valid_until FROM sc_supplier_qualification WHERE valid_until IS NOT NULL AND valid_until<>\'\'')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { $rows = []; }
        $now = time();
        foreach ($rows as $row) {
            $until = strtotime((string) $row['valid_until']);
            if ($until === false) { continue; }
            if ($until < $now) { $expired[] = $row; }
            elseif ($until < $now + 86400 * 30) { $near[] = $row; }
        }
        $notified = 0;
        if ($execute) {
            foreach (array_merge($expired, $near) as $row) {
                $supplierId = (int) ($row['supplier_id'] ?? 0);
                $type = (string) ($row['qualification_type'] ?? '资质');
                try {
                    (new PdoDemandNotificationRepository($this->pdo))->push(0, 'admin', '', 'supplier_qualification', '供应商资质到期提醒', '供应商 #' . $supplierId . ' 的 ' . $type . ' 有效期至 ' . (string) $row['valid_until'], '/suppliers', 'supplier:qualification:' . $supplierId . ':' . md5($type) . ':' . date('Ymd'));
                    $notified++;
                } catch (Throwable) {}
            }
        }
        return ['execute' => $execute, 'expired' => count($expired), 'near' => count($near), 'notified' => $notified];
    }
}
