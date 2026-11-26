<?php
declare(strict_types=1);

/**
 * 合同领域服务（M05 合同）：创建 → 提交签署 → 签署 → 生效 → 完成/终止。
 *
 * - 状态机由 TRANSITIONS 声明，非法流转抛 ProcurementException::conflict（409）；
 * - 创建以 contract_no / dedupe_key 幂等，重复创建返回既有合同（created=false）；
 * - 列表/详情/事件/汇总全部走 PdoContractRepository，keyset 游标分页；
 * - 不删除数据：完成/终止只改状态并追加事件；
 * - 页面与 API 只看到结构化错误（code + message + status），仓储异常不会带 SQL 泄漏。
 */
final class ContractService
{
    public const STATUSES = ['draft', 'pending_sign', 'signed', 'active', 'completed', 'terminated', 'cancelled'];
    public const STATUS_LABELS = [
        'draft' => '草稿',
        'pending_sign' => '待签署',
        'signed' => '已签署',
        'active' => '生效中',
        'completed' => '已完成',
        'terminated' => '已终止',
        'cancelled' => '已取消',
    ];
    public const EVENT_TYPES = ['created', 'submitted', 'signed', 'activated', 'completed', 'terminated', 'cancelled'];
    public const ACTIONS = [
        'submit_sign' => ['target' => 'pending_sign', 'event' => 'submitted', 'label' => '提交签署'],
        'sign' => ['target' => 'signed', 'event' => 'signed', 'label' => '签署合同'],
        'activate' => ['target' => 'active', 'event' => 'activated', 'label' => '合同生效'],
        'complete' => ['target' => 'completed', 'event' => 'completed', 'label' => '完成合同'],
        'terminate' => ['target' => 'terminated', 'event' => 'terminated', 'label' => '终止合同'],
        'cancel' => ['target' => 'cancelled', 'event' => 'cancelled', 'label' => '取消合同'],
    ];
    public const TRANSITIONS = [
        'draft' => ['pending_sign', 'cancelled'],
        'pending_sign' => ['signed', 'cancelled'],
        'signed' => ['active', 'terminated'],
        'active' => ['completed', 'terminated'],
        'completed' => [],
        'terminated' => [],
        'cancelled' => [],
    ];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];
    public const FILTERS = ['all', 'draft', 'pending_sign', 'signed', 'active', 'completed', 'terminated', 'cancelled'];
    public const PAGE_SIZE = 20;

    public function __construct(private readonly ?PdoContractRepository $repository = null)
    {
    }

    /**
     * 创建合同（contract_no / dedupe_key 幂等）。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('合同仓储不可用');
        }
        $dedupe = trim((string) ($input['dedupe_key'] ?? ''));
        $contractNo = strtoupper(trim((string) ($input['contract_no'] ?? '')));
        if ($contractNo === '') {
            $seed = $dedupe !== '' ? $dedupe : ((string) ($input['title'] ?? '') . '|' . (string) ($input['amount'] ?? ''));
            $contractNo = 'CT-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $payload = [
            'contract_no' => $contractNo,
            'buyer_id' => (int) ($input['buyer_id'] ?? 0),
            'seller_code' => (string) ($input['seller_code'] ?? ''),
            'seller_name' => (string) ($input['seller_name'] ?? ''),
            'title' => (string) ($input['title'] ?? ''),
            'category' => (string) ($input['category'] ?? ''),
            'amount' => $input['amount'] ?? 0,
            'currency' => (string) ($input['currency'] ?? 'CNY'),
            'status' => 'draft',
            'source_type' => (string) ($input['source_type'] ?? 'manual'),
            'source_no' => (string) ($input['source_no'] ?? ''),
            'sign_mode' => (string) ($input['sign_mode'] ?? 'online'),
            'start_date' => $input['start_date'] ?? null,
            'end_date' => $input['end_date'] ?? null,
            'owner' => (string) ($input['owner'] ?? ''),
            'note' => (string) ($input['note'] ?? ''),
            'dedupe_key' => $dedupe !== '' ? $dedupe : null,
        ];
        try {
            $result = $this->repository->createContract($payload);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('合同写入失败');
        }
        $event = $result['created']
            ? $this->appendEvent($result['contract_no'], 'created', '', 'draft', '合同已创建', (string) ($input['actor'] ?? 'system'))
            : null;
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'contract' => $this->decorate($result['row']),
            'event' => $event,
            'available_actions' => self::availableActions($result['row']),
        ];
    }

    /** @param array<string,mixed> $input @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeCreate(array $input): array
    {
        try {
            return self::success($this->create($input));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('合同创建失败'));
        }
    }

    /**
     * 状态流转：submit_sign / sign / activate / complete / terminate / cancel。
     *
     * @return array<string,mixed>
     */
    public function transition(string $contractNo, string $action, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('合同仓储不可用');
        }
        $action = strtolower(trim($action));
        if (!isset(self::ACTIONS[$action])) {
            throw ProcurementException::invalid('未知操作：' . $action);
        }
        $current = $this->findOrFail($contractNo);
        $target = self::ACTIONS[$action]['target'];
        $from = (string) $current['status'];
        $allowed = self::TRANSITIONS[$from] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw ProcurementException::conflict('状态 ' . self::label($from) . ' 不允许执行「' . self::ACTIONS[$action]['label'] . '」');
        }
        $flags = [
            'from_status' => $from,
            'to_status' => $target,
            'signed' => $target === 'signed',
            'terminated' => $target === 'terminated',
        ];
        try {
            $updated = $this->repository->updateStatus($contractNo, $flags);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (ProcurementException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw str_contains($e->getMessage(), '冲突')
                ? ProcurementException::conflict($e->getMessage())
                : ProcurementException::unavailable('合同状态更新失败');
        }
        $event = $this->appendEvent(
            $contractNo,
            self::ACTIONS[$action]['event'],
            $from,
            $target,
            self::ACTIONS[$action]['label'] . '：' . self::label($from) . ' → ' . self::label($target),
            $actor,
            $contractNo . ':' . $target . ':' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $target,
            'contract' => $this->decorate($updated),
            'event' => $event,
            'available_actions' => self::availableActions($updated),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeTransition(string $contractNo, string $action, string $actor = 'system'): array
    {
        try {
            return self::success($this->transition($contractNo, $action, $actor));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('合同状态流转失败'));
        }
    }

    /**
     * 合同列表 + 汇总（游标分页，供页面/API 共用）。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoContractRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listContracts($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('合同列表不可用');
        }
        $items = [];
        foreach ($page['items'] as $row) {
            $items[] = $this->decorate($row);
        }
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => $page['next_cursor'],
            'has_more' => is_string($page['next_cursor']) && $page['next_cursor'] !== '',
            'limit' => $page['limit'],
            'cursor_applied' => $page['cursor_applied'],
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoContractRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('合同列表不可用'));
        }
    }

    /**
     * 合同详情 + 事件时间线。
     *
     * @return array<string,mixed>
     */
    public function detail(string $contractNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('合同仓储不可用');
        }
        $row = $this->findOrFail($contractNo);
        try {
            $events = $this->repository->listEvents($row['contract_no'], null, 20);
        } catch (Throwable) {
            $events = ['items' => [], 'next_cursor' => null, 'limit' => 20];
        }
        return [
            'contract' => $this->decorate($row),
            'events' => $events['items'],
            'event_count' => count($events['items']),
            'next_cursor' => $events['next_cursor'],
            'available_actions' => self::availableActions($row),
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $contractNo): array
    {
        try {
            return self::success($this->detail($contractNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('合同详情不可用'));
        }
    }

    /**
     * 合同事件时间线（游标分页）。
     *
     * @return array<string,mixed>
     */
    public function events(string $contractNo, ?string $cursor = null, int $limit = PdoContractRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return ['contract_no' => strtoupper(trim($contractNo)), 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => $limit, 'source' => 'demo'];
        }
        $row = $this->findOrFail($contractNo);
        try {
            $page = $this->repository->listEvents($row['contract_no'], $cursor, $limit);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('合同事件不可用');
        }
        return [
            'contract_no' => $row['contract_no'],
            'items' => $page['items'],
            'count' => count($page['items']),
            'next_cursor' => $page['next_cursor'],
            'has_more' => is_string($page['next_cursor']) && $page['next_cursor'] !== '',
            'limit' => $page['limit'],
            'cursor_applied' => $page['cursor_applied'],
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeEvents(string $contractNo, ?string $cursor = null, int $limit = PdoContractRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->events($contractNo, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('合同事件不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        if ($this->repository === null) {
            $demo = $this->demoList([], null, 20);
            return ['summary' => $demo['summary'], 'kpis' => $demo['kpis'], 'source' => 'demo', 'generated_at' => date('c')];
        }
        try {
            $summary = $this->repository->summary();
        } catch (Throwable) {
            throw ProcurementException::unavailable('合同汇总不可用');
        }
        return ['summary' => $summary, 'kpis' => self::kpis($summary), 'source' => 'repository', 'generated_at' => date('c')];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSummary(): array
    {
        try {
            return self::success($this->summary());
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('合同汇总不可用'));
        }
    }

    /**
     * 页面/JSON 共用的仪表盘：列表 + 汇总 + KPI。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function dashboard(array $filters = [], ?string $cursor = null, int $limit = self::PAGE_SIZE): array
    {
        return $this->list($filters, $cursor, $limit);
    }

    /**
     * 无数据库演示列表。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function demoList(array $filters = [], ?string $cursor = null, int $limit = self::PAGE_SIZE): array
    {
        $now = time();
        $rows = [
            $this->demoRow('CT-20261126-0001', '0603 电阻年度框架合同', '被动元件', 126000.0, 'active', 'seal', 'RFQ-20261126-0001', '深圳华芯电子', $now - 86400 * 3, '2026-12-01', '2027-11-30'),
            $this->demoRow('CT-20261126-0002', 'TE 连接器采购合同', '连接器', 86400.0, 'pending_sign', 'online', 'RFQ-20261126-0002', '东莞恒达元件', $now - 86400 * 2, '2026-12-05', '2027-06-30'),
            $this->demoRow('CT-20261125-0003', '铝板 6061 加工合同', '结构件', 34200.0, 'draft', 'online', '', '苏州精密制造', $now - 86400, '2026-12-10', '2027-03-31'),
            $this->demoRow('CT-20261120-0004', '0402 电容框架合同（已终止）', '被动元件', 28000.0, 'terminated', 'seal', 'RFQ-20261120-0004', '东莞恒达元件', $now - 86400 * 7, '2026-11-21', '2027-05-31'),
        ];
        $items = [];
        foreach ($rows as $row) {
            if ($row === null) {
                continue;
            }
            $status = (string) ($filters['status'] ?? '');
            if ($status !== '' && $status !== 'all' && $row['status'] !== $status) {
                continue;
            }
            $q = trim((string) ($filters['q'] ?? ''));
            if ($q !== '' && stripos($row['contract_no'] . $row['title'] . $row['seller_name'], $q) === false) {
                continue;
            }
            $items[] = $this->decorate($row);
        }
        $summary = self::summaryFromRows($rows);
        return [
            'items' => array_slice($items, 0, max(1, min(100, $limit))),
            'count' => count($items),
            'next_cursor' => null,
            'has_more' => false,
            'limit' => $limit,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'demo',
            'notice' => '演示数据：数据库未配置，展示样例合同',
            'generated_at' => date('c'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function decorate(array $row): array
    {
        $status = (string) ($row['status'] ?? 'draft');
        $amount = (float) ($row['amount'] ?? 0);
        $actions = self::availableActions($row);
        $row['status_label'] = self::label($status);
        $row['sign_mode_label'] = (string) ($row['sign_mode'] ?? 'online') === 'seal' ? '电子印章' : '在线签署';
        $row['amount_display'] = '¥' . number_format($amount, 2);
        $row['source_label'] = match ((string) ($row['source_type'] ?? 'manual')) {
            'rfq' => 'RFQ 授标',
            'requirement' => '采购需求',
            'order' => '订单转合同',
            default => '手工创建',
        };
        $row['detail_url'] = '/buyer/contracts?contract_no=' . rawurlencode((string) ($row['contract_no'] ?? ''));
        $row['available_actions'] = [];
        foreach ($actions as $action => $meta) {
            $row['available_actions'][$action] = $meta;
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,array{target:string,event:string,label:string}>
     */
    public static function availableActions(array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $out = [];
        $allowed = self::TRANSITIONS[$status] ?? [];
        foreach (self::ACTIONS as $action => $meta) {
            if (in_array($meta['target'], $allowed, true)) {
                $out[$action] = $meta;
            }
        }
        return $out;
    }

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    /** @return array<string,string> */
    public static function statusLabels(): array
    {
        return self::STATUS_LABELS;
    }

    /** @return array<string,array<int,string>> */
    public static function transitions(): array
    {
        return self::TRANSITIONS;
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '创建以 contract_no / dedupe_key 幂等：重复创建返回既有合同，不产生重复行',
            '状态机 draft → pending_sign → signed → active → completed，终止/取消为终态',
            '签署与终止写 signed_at / terminated_at，并追加 dedupe_key 幂等事件',
            '金额 >0 且 ≤1000 亿，币种 3 位大写；日期校验 YYYY-MM-DD 且结束不早于开始',
            '列表 keyset 游标 + status/sign_mode/buyer_id/关键词过滤，limit 1–100',
            '不删除合同与事件；保留策略 10 年，任何 DELETE 需人工确认',
        ];
    }

    /** @return array<string,int> */
    public static function errorCodes(): array
    {
        return self::ERROR_CODES;
    }

    /**
     * @param array<string,mixed> $summary
     * @return array<int,array{key:string,label:string,value:string,hint:string}>
     */
    public static function kpis(array $summary): array
    {
        $total = (int) ($summary['total'] ?? 0);
        $byStatus = (array) ($summary['by_status'] ?? []);
        return [
            ['key' => 'total', 'label' => '合同总数', 'value' => number_format($total), 'hint' => '全部状态'],
            ['key' => 'pending', 'label' => '待签署', 'value' => number_format((int) ($byStatus['pending_sign'] ?? 0)), 'hint' => '待对方签署'],
            ['key' => 'active', 'label' => '生效中', 'value' => number_format((int) ($byStatus['signed'] ?? 0) + (int) ($byStatus['active'] ?? 0)), 'hint' => '已签署/生效'],
            ['key' => 'amount', 'label' => '生效金额', 'value' => '¥' . number_format((float) ($summary['active_amount'] ?? 0), 2), 'hint' => '已签署+生效'],
            ['key' => 'terminated', 'label' => '已终止', 'value' => number_format((int) ($byStatus['terminated'] ?? 0)), 'hint' => '终止留痕'],
        ];
    }

    /** @return array<string,int> */
    public static function statusBreakdown(array $summary): array
    {
        $byStatus = (array) ($summary['by_status'] ?? []);
        $out = [];
        foreach (self::STATUSES as $status) {
            $out[$status] = (int) ($byStatus[$status] ?? 0);
        }
        return $out;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    private static function summaryFromRows(array $rows): array
    {
        $byStatus = array_fill_keys(self::STATUSES, 0);
        $byMode = ['online' => 0, 'seal' => 0];
        $amountTotal = 0.0;
        $activeAmount = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            $mode = (string) ($row['sign_mode'] ?? 'online');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status]++;
            }
            if (array_key_exists($mode, $byMode)) {
                $byMode[$mode]++;
            }
            $amount = (float) ($row['amount'] ?? 0);
            $amountTotal += $amount;
            if (in_array($status, ['signed', 'active'], true)) {
                $activeAmount += $amount;
            }
        }
        return [
            'total' => count($rows),
            'by_status' => $byStatus,
            'by_sign_mode' => $byMode,
            'amount_total' => round($amountTotal, 2),
            'active_amount' => round($activeAmount, 2),
        ];
    }

    /** @param array<string,mixed> $row */
    private function appendEvent(string $contractNo, string $type, string $from, string $to, string $message, string $actor, ?string $dedupeKey = null): array
    {
        if ($this->repository === null) {
            return ['created' => false, 'duplicate' => false, 'row' => []];
        }
        try {
            return $this->repository->appendEvent([
                'contract_no' => $contractNo,
                'event_type' => $type,
                'from_status' => $from,
                'to_status' => $to,
                'message' => $message,
                'actor' => $actor,
                'dedupe_key' => $dedupeKey,
            ]);
        } catch (Throwable) {
            return ['created' => false, 'duplicate' => false, 'row' => []];
        }
    }

    /** @return array<string,mixed> */
    private function findOrFail(string $contractNo): array
    {
        $normalized = strtoupper(trim($contractNo));
        if ($normalized === '') {
            throw ProcurementException::invalid('合同编号不能为空');
        }
        try {
            $row = $this->repository?->findContract($normalized);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('合同读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('合同不存在：' . $normalized);
        }
        return $row;
    }

    /**
     * @return array<string,mixed>
     */
    private function demoRow(string $contractNo, string $title, string $category, float $amount, string $status, string $signMode, string $sourceNo, string $sellerName, int $createdTs, string $startDate, string $endDate): array
    {
        return [
            'id' => abs(crc32($contractNo)) % 100000,
            'contract_no' => $contractNo,
            'buyer_id' => 7,
            'seller_code' => 'S' . (abs(crc32($sellerName)) % 9 + 1),
            'seller_name' => $sellerName,
            'title' => $title,
            'category' => $category,
            'amount' => $amount,
            'currency' => 'CNY',
            'status' => $status,
            'source_type' => $sourceNo === '' ? 'manual' : 'rfq',
            'source_no' => $sourceNo,
            'sign_mode' => $signMode,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'owner' => '李采购',
            'note' => '',
            'dedupe_key' => null,
            'version' => 2,
            'created_at' => date('Y-m-d H:i:s', $createdTs),
            'updated_at' => date('Y-m-d H:i:s', $createdTs + 3600),
            'signed_at' => in_array($status, ['signed', 'active', 'completed', 'terminated'], true) ? date('Y-m-d H:i:s', $createdTs + 7200) : null,
            'terminated_at' => $status === 'terminated' ? date('Y-m-d H:i:s', $createdTs + 86400) : null,
        ];
    }

    /** @param array<string,mixed> $data @return array{ok:bool,data:array<string,mixed>,error:null} */
    private static function success(array $data): array
    {
        return ['ok' => true, 'data' => $data, 'error' => null];
    }

    /** @return array{ok:bool,data:null,error:array<string,mixed>} */
    private static function failure(ProcurementException $e): array
    {
        return ['ok' => false, 'data' => null, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage(), 'status' => $e->status]];
    }
}
