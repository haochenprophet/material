<?php
declare(strict_types=1);

/** 质检失败提醒：最近 24 小时不合格/让步接收，通知运营。 */
final class QualityFailureAlertService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function scan(bool $execute = true): array
    {
        $rows = [];
        try {
            $stmt = $this->pdo->prepare("SELECT id,result,defect_code,quantity,created_at FROM sc_inspection WHERE result IN ('fail','concession') AND created_at>=? ORDER BY id DESC LIMIT 50");
            $stmt->execute([date('Y-m-d H:i:s', time() - 86400)]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {}
        $notified = false;
        if ($execute && $rows !== []) {
            try {
                (new PdoDemandNotificationRepository($this->pdo))->push(0, 'admin', '', 'quality_failure', '质检异常 ' . count($rows) . ' 条', '最近 24 小时不合格/让步接收 ' . count($rows) . ' 条，请查看质量分析。', '/quality/analytics', 'quality:failure:' . date('Ymd'));
                $notified = true;
            } catch (Throwable) {}
        }
        return ['execute' => $execute, 'count' => count($rows), 'notified' => $notified, 'items' => array_slice($rows, 0, 10)];
    }
}
