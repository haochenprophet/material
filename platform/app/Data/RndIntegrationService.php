<?php
declare(strict_types=1);

/**
 * 研发管理系统 v2 · 与既有商业/物料系统的只读集成聚合。
 *
 * 只读取、不写入既有业务表：sc_material / sc_bom / sc_bom_line / sc_demand /
 * sc_contract / sc_project / sc_task / sc_issue（固定白名单，全部预处理语句）。
 * 任一查询失败（表缺失、结构差异等）时该计数降级为 0 并写 AppLog warning，
 * 不向调用方抛异常，保证程序详情页在能力不齐的库上仍可渲染。
 *
 * 说明：sc_issue 现有结构无 project_id 关联列，问题计数按系统级口径返回
 *（与 overview() 一致），页面深链统一指向 /issues。
 */
final class RndIntegrationService
{
    /** @var list<string> 允许读取的既有业务表白名单 */
    private const ALLOWED_TABLES = [
        'sc_material',
        'sc_bom',
        'sc_bom_line',
        'sc_demand',
        'sc_contract',
        'sc_project',
        'sc_task',
        'sc_issue',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 系统级融合总览计数。
     *
     * @return array{materials:int,boms:int,demands:int,contracts:int,projects:int,tasks:int,tasks_open:int,issues:int,issues_open:int}
     */
    public function overview(): array
    {
        return [
            'materials' => $this->count('SELECT COUNT(*) FROM sc_material'),
            'boms' => $this->count('SELECT COUNT(*) FROM sc_bom'),
            'demands' => $this->count('SELECT COUNT(*) FROM sc_demand'),
            'contracts' => $this->count('SELECT COUNT(*) FROM sc_contract'),
            'projects' => $this->count('SELECT COUNT(*) FROM sc_project'),
            'tasks' => $this->count('SELECT COUNT(*) FROM sc_task'),
            'tasks_open' => $this->count('SELECT COUNT(*) FROM sc_task WHERE status NOT IN (?,?)', ['done', 'cancelled']),
            'issues' => $this->count('SELECT COUNT(*) FROM sc_issue'),
            'issues_open' => $this->count('SELECT COUNT(*) FROM sc_issue WHERE state=?', ['open']),
        ];
    }

    /**
     * 单个研发项目（sc_project）的融合明细计数。
     *
     * @return array{project:array<string,mixed>|null,bom_count:int,bom_line_count:int,demand_count:int,contract_count:int,task_open:int,task_total:int,issue_open:int,issue_total:int}
     */
    public function forProject(?int $projectId): array
    {
        $out = [
            'project' => null,
            'bom_count' => 0,
            'bom_line_count' => 0,
            'demand_count' => 0,
            'contract_count' => 0,
            'task_open' => 0,
            'task_total' => 0,
            'issue_open' => 0,
            'issue_total' => 0,
        ];
        if ($projectId === null || $projectId < 1) {
            return $out;
        }
        $out['project'] = $this->fetchProject($projectId);
        $out['bom_count'] = $this->count('SELECT COUNT(*) FROM sc_bom WHERE project_id=?', [$projectId]);
        $out['bom_line_count'] = $this->count('SELECT COUNT(*) FROM sc_bom_line l JOIN sc_bom b ON b.id=l.bom_id WHERE b.project_id=?', [$projectId]);
        $out['demand_count'] = $this->count('SELECT COUNT(*) FROM sc_demand WHERE project_id=?', [$projectId]);
        $out['contract_count'] = $this->count('SELECT COUNT(*) FROM sc_contract WHERE project_id=?', [$projectId]);
        $out['task_total'] = $this->count('SELECT COUNT(*) FROM sc_task WHERE project_id=?', [$projectId]);
        $out['task_open'] = $this->count("SELECT COUNT(*) FROM sc_task WHERE project_id=? AND status NOT IN ('done','cancelled')", [$projectId]);
        // sc_issue 无 project_id 列：优先按 source_ref_type/source_ref_id 关联项目；
        // 旧库缺少来源列时降级为系统级口径（保持旧版兼容）。
        try {
            $out['issue_total'] = $this->strictCount(
                "SELECT COUNT(*) FROM sc_issue WHERE source_ref_type='project' AND source_ref_id=?",
                [(string) $projectId]
            );
            $out['issue_open'] = $this->strictCount(
                "SELECT COUNT(*) FROM sc_issue WHERE state=? AND source_ref_type='project' AND source_ref_id=?",
                ['open', (string) $projectId]
            );
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            $out['issue_total'] = $this->count('SELECT COUNT(*) FROM sc_issue');
            $out['issue_open'] = $this->count('SELECT COUNT(*) FROM sc_issue WHERE state=?', ['open']);
        }
        return $out;
    }

    /**
     * 程序门禁/健康度所需的外部信号（项目维度的未关闭阻断问题与在办问题）。
     *
     * @return array{open_blockers:int,open_issues:int}
     */
    public function signalsForProject(?int $projectId): array
    {
        $out = ['open_blockers' => 0, 'open_issues' => 0];
        if ($projectId === null || $projectId < 1) {
            return $out;
        }
        $out['open_issues'] = $this->count(
            "SELECT COUNT(*) FROM sc_issue WHERE state=? AND source_ref_type='project' AND source_ref_id=?",
            ['open', (string) $projectId]
        );
        $out['open_blockers'] = $this->count(
            "SELECT COUNT(*) FROM sc_issue WHERE state=? AND source_ref_type='project' AND source_ref_id=?"
            . " AND (severity IN ('blocker','critical') OR priority IN ('blocker','critical','urgent'))",
            ['open', (string) $projectId]
        );
        return $out;
    }

    /** @return array<string,mixed>|null */
    private function fetchProject(int $projectId): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_project WHERE id=? LIMIT 1');
            $stmt->execute([$projectId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row === false ? null : $row;
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return null;
        }
    }

    /** @param array<int,mixed> $args */
    private function count(string $sql, array $args = []): int
    {
        try {
            return $this->strictCount($sql, $args);
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return 0;
        }
    }

    /** @param array<int,mixed> $args */
    private function strictCount(string $sql, array $args = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return (int) $stmt->fetchColumn();
    }
}
