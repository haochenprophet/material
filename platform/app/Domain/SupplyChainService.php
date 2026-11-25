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

    /**
     * @param array<int, array{demand_id?:int|null,material_part:string,quantity:float,unit_price:float,lead_days?:int,moq?:float,note?:string}> $lines
     */
    public function createQuote(int $projectId, string $supplier, array $lines, ?string $validUntil = null, int $leadDays = 0): int
    {
        $supplier = trim($supplier);
        if ($supplier === '') { throw new InvalidArgumentException('供应商不能为空'); }
        if ($lines === []) { throw new InvalidArgumentException('报价至少需要一行'); }
        $code = 'Q-' . $projectId . '-' . date('YmdHis') . '-' . random_int(100, 999);
        $quoteId = $this->repo->createQuote($projectId, $code, $supplier, $validUntil, $leadDays);
        foreach ($lines as $line) {
            $part = trim((string) ($line['material_part'] ?? ''));
            $qty = (float) ($line['quantity'] ?? 0);
            $price = (float) ($line['unit_price'] ?? 0);
            if ($part === '' || $qty <= 0 || $price < 0) { throw new InvalidArgumentException('报价行物料/数量/单价非法'); }
            $this->repo->addQuoteLine($quoteId, isset($line['demand_id']) ? (int) $line['demand_id'] : null, $part, $qty, $price, (int) ($line['lead_days'] ?? $leadDays), (float) ($line['moq'] ?? 1), (string) ($line['note'] ?? ''));
        }
        return $quoteId;
    }

    public function proposeAlternative(int $projectId, string $primary, string $alternative, string $name = '', string $reason = ''): int
    {
        return $this->repo->addAlternative($projectId, $primary, $alternative, $name, $reason);
    }

    public function validateAlternative(int $id, string $status, string $validator = 'engineer'): void
    {
        $this->repo->approveAlternative($id, $status, $validator);
    }

    /** @return array{opened:int,covered:int} */
    public function refreshShortages(int $projectId): array
    {
        return $this->repo->refreshShortages($projectId);
    }

    public function forecast(int $projectId, string $part, string $period, float $qty, float $confidence = 60, string $source = 'manual'): int
    {
        return $this->repo->saveForecast($projectId, trim($part), $period, $qty, $confidence, $source);
    }

    /** @return array{allocations:int,quantity:float} */
    public function autoAllocate(int $projectId): array
    {
        return $this->repo->autoAllocate($projectId);
    }

    public function contract(int $projectId, string $contractNo, string $supplier, float $amount, ?string $start = null, ?string $end = null, ?string $terms = null): int
    {
        if (trim($contractNo) === '' || trim($supplier) === '') { throw new InvalidArgumentException('合同号/供应商不能为空'); }
        if ($amount < 0) { throw new InvalidArgumentException('合同金额不能为负'); }
        return $this->repo->saveContract($projectId, trim($contractNo), trim($supplier), $amount, $start, $end, $terms);
    }

    public function bom(int $projectId, string $code, string $version = 'A'): int
    {
        if (trim($code) === '') { throw new InvalidArgumentException('BOM 编码不能为空'); }
        return $this->repo->createBom($projectId, trim($code), trim($version) ?: 'A');
    }

    public function bomLine(int $bomId, string $component, string $name, float $qtyPer, string $unit = 'pcs', float $scrap = 0): int
    {
        if (trim($component) === '') { throw new InvalidArgumentException('BOM 物料不能为空'); }
        return $this->repo->addBomLine($bomId, trim($component), $name, $qtyPer, $unit, $scrap);
    }

    /** @return array<string,mixed> */
    public function projectDashboard(int $projectId): array
    {
        return [
            'summary' => $this->repo->projectSummary($projectId),
            'timeline' => $this->repo->timeline($projectId),
            'matches' => $this->repo->demandMatches($projectId),
        ];
    }
}
