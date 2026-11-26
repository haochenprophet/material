<?php
declare(strict_types=1);

/**
 * 交付与报表服务：容量报表、SLO 看板、告警留痕、发布门禁组合。
 */
final class DeliveryReportService
{
    public function __construct(private readonly AlertSink $sink = new AlertSink())
    {
    }

    public function capacityReport(array $plan, array $services = []): array
    {
        return CapacityReportBuilder::build($plan, $services);
    }

    /** 发布门禁：SLO + 搜索质量 + 查询趋势 + 容量告警 */
    public function releaseGate(array $sloServices, array $searchQuality, array $auditTrend, array $alerts): array
    {
        return SloReleaseGate::decide(['slo_services' => $sloServices, 'search_quality' => $searchQuality, 'audit_trend' => $auditTrend, 'alerts' => $alerts]);
    }

    /** 告警落盘并返回最近记录（只追加） */
    public function recordAlerts(array $alerts, int $windowSeconds = 300): array
    {
        $written = $this->sink->write($alerts, $windowSeconds);
        return ['write' => $written, 'tail' => $this->sink->tail(5)];
    }

    /** 月度归档（同月覆盖当月文件，不删历史） */
    public function archive(array $report): array
    {
        return (new CapacityReportArchive())->archive($report);
    }

    public static function rules(): array
    {
        return [
            '报表与门禁只读，不触发发布',
            '告警只追加、去重窗口内不重复',
            '归档同月覆盖、历史不删',
            '门禁阻断原因必须进入发布记录',
        ];
    }
}
