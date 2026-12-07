<?php
declare(strict_types=1);

/**
 * 研发管理页面数据装配。
 *
 * 数据库已配置且仓储可用时，从 `PdoRndRepository` 读取真实数据；
 * 否则回退到 `RndDemoData::snapshot()`，保证无库环境页面完整可演示。
 * 页面只依赖本类，不直接 new 仓储/演示数据，避免各页口径漂移。
 */
final class RndPageData
{
    /**
     * @return array{engine: RndDeliveryEngine, demo: bool, source: string}
     */
    public static function engine(): array
    {
        if (Database::configured()) {
            try {
                $repo = new PdoRndRepository(Database::pdo());
                $snapshot = self::fromRepository($repo);
                if (($snapshot['projects'] ?? []) !== []) {
                    return ['engine' => new RndDeliveryEngine($snapshot), 'demo' => false, 'source' => 'database'];
                }
                return ['engine' => new RndDeliveryEngine(RndDemoData::snapshot()), 'demo' => true, 'source' => 'demo_empty'];
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
            }
            // 数据库已配置但读取失败：回退演示数据，同时保留明确来源供页面提示与排障。
            return ['engine' => new RndDeliveryEngine(RndDemoData::snapshot()), 'demo' => true, 'source' => 'demo_error'];
        }
        return ['engine' => new RndDeliveryEngine(RndDemoData::snapshot()), 'demo' => true, 'source' => 'demo_not_configured'];
    }

    /**
     * @return array<string, list<array<string,mixed>>>
     */
    private static function fromRepository(PdoRndRepository $repo): array
    {
        $projects = $repo->projects();
        return [
            'projects' => $projects,
            'requirements' => $repo->requirements(),
            'defects' => $repo->defects(),
            'iterations' => $repo->iterations(),
            'releases' => $repo->releases(),
            'reviews' => self::collectReviews($repo, $projects),
            'events' => $repo->events(null, 50),
        ];
    }

    /**
     * @param list<array<string,mixed>> $projects
     * @return list<array<string,mixed>>
     */
    private static function collectReviews(PdoRndRepository $repo, array $projects): array
    {
        $out = [];
        foreach ($projects as $project) {
            $id = (int) ($project['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            foreach ($repo->gateReviews($id) as $review) {
                $out[] = $review;
            }
        }
        return $out;
    }

    /** 状态中文标签（页面展示用，与引擎常量对齐）。 */
    public static function requirementStatusLabel(string $status): string
    {
        return [
            'draft' => '草稿',
            'review' => '评审中',
            'approved' => '已批准',
            'in_dev' => '开发中',
            'verified' => '已验证',
            'released' => '已发布',
            'rejected' => '已拒绝',
        ][$status] ?? $status;
    }

    public static function defectStatusLabel(string $status): string
    {
        return [
            'open' => '待处理',
            'triage' => '分诊中',
            'fixing' => '修复中',
            'verifying' => '验证中',
            'closed' => '已关闭',
            'rejected' => '已驳回',
            'reopened' => '已重开',
        ][$status] ?? $status;
    }

    public static function severityLabel(string $severity): string
    {
        return [
            'blocker' => '阻断',
            'critical' => '严重',
            'major' => '一般',
            'minor' => '轻微',
        ][$severity] ?? $severity;
    }

    public static function priorityLabel(string $priority): string
    {
        return ['p0' => 'P0', 'p1' => 'P1', 'p2' => 'P2', 'p3' => 'P3'][$priority] ?? strtoupper($priority);
    }

    public static function statusKind(string $status): string
    {
        return match ($status) {
            'released', 'verified', 'closed', 'approved', 'active', 'done' => 'ok',
            'rejected', 'cancelled', 'blocked', 'risk' => 'warn',
            'in_dev', 'fixing', 'verifying', 'triage', 'review', 'testing' => 'info',
            default => '',
        };
    }
}
