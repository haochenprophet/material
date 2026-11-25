<?php
declare(strict_types=1);

/**
 * Supply-chain orchestration for the first vertical slice.
 * Project → demand → receive/IQC → reserve → production issue/return → summary.
 */
final class SupplyChainService
{
    public function __construct(private readonly PdoSupplyChainRepository $repo)
    {
    }

    public function openProject(string $code, string $name, string $type = 'npi', string $owner = 'pm', string $customer = ''): int
    {
        $code = trim($code);
        $name = trim($name);
        if ($code === '' || $name === '') { throw new InvalidArgumentException('项目编码/名称不能为空'); }
        if (!in_array($type, ['npi', 'ipd', 'trade', 'internal'], true)) { throw new InvalidArgumentException('非法项目类型'); }
        $id = $this->repo->createProject(['code' => $code, 'name' => $name, 'project_type' => $type, 'owner' => $owner, 'customer' => $customer]);
        $this->repo->addEvent($id, 'project_created', '创建项目 ' . $name, $owner, 'done', 'sc_project', (string) $id);
        return $id;
    }

    public function addDemand(int $projectId, string $part, string $name, float $qty, ?string $needDate = null): int
    {
        if ($qty <= 0) { throw new InvalidArgumentException('需求数量必须大于 0'); }
        return $this->repo->addDemand($projectId, trim($part), trim($name), $qty, $needDate);
    }

    /**
     * Receive goods, then record IQC pass/fail. Keeps receipt and inspection in separate records.
     */
    public function receiveAndInspect(int $projectId, string $part, string $name, string $warehouse, string $lotNo, float $qty, float $unitCost, string $idem, string $result = 'pass', string $inspector = 'IQC'): int
    {
        $lotId = $this->repo->receive($projectId, $part, $name, $warehouse, $lotNo, $qty, $unitCost, $idem);
        $this->repo->inspect($lotId, $projectId, 'IQC', $qty, $result, $inspector);
        return $lotId;
    }

    public function reserve(int $lotId, float $qty, string $idem, ?int $projectId = null): void
    {
        $this->repo->reserve($lotId, $qty, $idem, $projectId);
    }

    public function createProduction(int $projectId, string $code, string $part, float $qty, ?string $start = null, ?string $end = null): int
    {
        if ($qty <= 0) { throw new InvalidArgumentException('生产数量必须大于 0'); }
        return $this->repo->createProductionOrder($projectId, trim($code), trim($part), $qty, $start, $end);
    }

    public function issue(int $productionOrderId, int $lotId, float $qty, string $idem, ?string $operator = null): int
    {
        return $this->repo->issueToProduction($productionOrderId, $lotId, $qty, $idem, $operator);
    }

    public function returnMaterial(int $issueId, float $qty, string $idem, ?string $operator = null): void
    {
        $this->repo->returnFromProduction($issueId, $qty, $idem, $operator);
    }

    /** @return array<string,mixed> */
    public function projectDashboard(int $projectId): array
    {
        return [
            'summary' => $this->repo->projectSummary($projectId),
            'timeline' => $this->repo->timeline($projectId),
        ];
    }
}
