<?php
declare(strict_types=1);

/** R&D 导出审计：统一写 rnd_export 事件；无库/失败只降级，不阻断导出。 */
final class RndExportAudit
{
    public static function log(string $format, int $rows = 0, string $scope = 'rnd'): bool
    {
        if (!Database::configured()) {
            return false;
        }
        try {
            (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                0,
                'export',
                0,
                'rnd_export',
                (string) (Auth::user()['name'] ?? ''),
                ['format' => mb_substr($format, 0, 16), 'rows' => max(0, $rows), 'scope' => mb_substr($scope, 0, 32)]
            );
            return true;
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return false;
        }
    }
}
