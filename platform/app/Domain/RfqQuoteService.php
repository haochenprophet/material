<?php
declare(strict_types=1);

/**
 * RFQ 与报价领域服务（M05 F02）：建单 → 邀约 → 报价校验 → 截止 → 比价授标入口。
 *
 * 约束：
 * - 领域层不拼 SQL；持久化经 PdoRfqQuoteRepository，报价校验与比价复用 RfqEngine（纯数组领域引擎）；
 * - 仓储/引擎异常统一转 ProcurementException（invalid_request 422 / procurement_not_found 404 /
 *   procurement_conflict 409 / procurement_unavailable 503），页面只处理 code/message；
 * - 报价只改状态（accepted / rejected / withdrawn / expired），不物理删除；
 * - 比价与授标计算在 PriceComparisonService，本服务只提供引擎入参映射（toEngineRfq / toEngineQuote）。
 */
final class RfqQuoteService
{
    public const RFQ_STATUSES = ['draft', 'open', 'closed', 'awarded', 'cancelled'];
    public const RFQ_STATUS_LABELS = [
        'draft' => '草稿',
        'open' => '报价中',
        'closed' => '已截止',
        'awarded' => '已授标',
        'cancelled' => '已取消',
    ];
    public const QUOTE_STATUS_LABELS = [
        'draft' => '草稿',
        'submitted' => '已提交',
        'accepted' => '已中标',
        'rejected' => '未中标',
        'withdrawn' => '已撤回',
        'expired' => '已过期',
    ];
    public const MAX_QUOTES = 30;
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];

    public function __construct(
        private readonly ?PdoRfqQuoteRepository $repository = null,
        private readonly RfqEngine $engine = new RfqEngine()
    ) {
    }

    /**
     * 创建 RFQ（rfq_no / dedupe_key 幂等）：邀约供应商 ≥1 家直接进入 open，否则 draft。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function createRfq(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('RFQ 仓储不可用');
        }
        $dedupe = trim((string) ($input['dedupe_key'] ?? ''));
        $rfqNo = strtoupper(trim((string) ($input['rfq_no'] ?? '')));
        if ($rfqNo === '') {
            $seed = $dedupe !== '' ? $dedupe : ((string) ($input['title'] ?? '') . '|' . (string) ($input['requirement_no'] ?? ''));
            $rfqNo = 'RFQ-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $lines = is_array($input['lines'] ?? null) ? array_values($input['lines']) : [];
        $supplierCodes = [];
        foreach ((array) ($input['supplier_codes'] ?? []) as $code) {
            $code = strtoupper(trim((string) $code));
            if ($code !== '') {
                $supplierCodes[] = $code;
            }
        }
        $asOf = $this->asOf($input);
        $engineRfq = [];
        $invited = count($supplierCodes);
        try {
            $engineRfq = $this->engine->createRfq([
                'project_id' => (string) ($input['requirement_no'] ?? $rfqNo),
                'code' => $rfqNo,
                'title' => (string) ($input['title'] ?? ''),
                'buyer' => (string) ($input['buyer'] ?? 'buyer'),
                'currency' => (string) ($input['currency'] ?? 'CNY'),
                'deadline' => (string) ($input['deadline'] ?? date('Y-m-d', time() + 86400 * 7)),
                'lines' => $lines,
                'suppliers' => array_map(static fn (string $code): array => [
                    'supplier_code' => $code,
                    'name' => $code,
                    'status' => 'active',
                ], $supplierCodes),
            ], ['as_of' => $asOf]);
            $invited = (int) ($engineRfq['invited_count'] ?? $invited);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        }
        $status = $invited > 0 ? 'open' : 'draft';
        try {
            $result = $this->repository->createRfq([
                'rfq_no' => $rfqNo,
                'requirement_no' => (string) ($input['requirement_no'] ?? ''),
                'buyer_id' => (int) ($input['buyer_id'] ?? 0),
                'title' => (string) ($input['title'] ?? ''),
                'currency' => (string) ($input['currency'] ?? 'CNY'),
                'status' => $status,
                'deadline' => $input['deadline'] ?? null,
                'note' => (string) ($input['note'] ?? ''),
                'supplier_codes' => $supplierCodes,
                'lines' => $lines,
                'dedupe_key' => $dedupe !== '' ? $dedupe : null,
            ]);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('RFQ 写入失败');
        }
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'rfq' => $result['row'],
            'invited_count' => $invited,
            'engine' => [
                'status' => (string) ($engineRfq['status'] ?? $status),
                'invited_count' => (int) ($engineRfq['invited_count'] ?? $invited),
                'rejected_count' => (int) ($engineRfq['rejected_count'] ?? 0),
                'reasons' => (array) ($engineRfq['reasons'] ?? []),
            ],
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeCreateRfq(array $input): array
    {
        try {
            return self::success($this->createRfq($input));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('RFQ 创建失败'));
        }
    }

    /**
     * 提交报价：先由 RfqEngine 校验（资格/币种/MOQ/交期/税率/行覆盖/金额一致性），再落库。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function submitQuote(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('RFQ 仓储不可用');
        }
        $rfqNo = strtoupper(trim((string) ($input['rfq_no'] ?? '')));
        $rfq = $this->findOrFail($rfqNo);
        if (in_array((string) $rfq['status'], ['closed', 'awarded', 'cancelled'], true)) {
            throw ProcurementException::conflict('RFQ 已' . self::rfqLabel((string) $rfq['status']) . '，不再接收报价');
        }
        $lines = $this->repository->linesOf($rfqNo);
        if (count($lines) === 0) {
            throw ProcurementException::conflict('RFQ 没有需求行，无法接收报价');
        }
        $existing = $this->repository->listQuotes($rfqNo, [], null, self::MAX_QUOTES);
        if (count($existing['items']) >= self::MAX_QUOTES) {
            throw ProcurementException::conflict('单个 RFQ 最多 ' . self::MAX_QUOTES . ' 份报价');
        }
        $engineQuote = $this->normalizeQuoteLines($input, $lines);
        $supplierCodes = [(string) $engineQuote['supplier_code']];
        foreach ($existing['items'] as $stored) {
            $supplierCodes[] = (string) $stored['supplier_code'];
        }
        $engineRfq = self::toEngineRfq($rfq, $lines, $supplierCodes);
        $asOf = $this->asOf($input);
        try {
            $validation = $this->engine->validateQuote($engineRfq, $engineQuote, ['as_of' => $asOf]);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        }
        $quoteNo = strtoupper(trim((string) ($engineQuote['quote_code'] ?? '')));
        if ($quoteNo === '') {
            $quoteNo = 'Q-' . strtoupper(substr(hash('sha256', $rfqNo . '|' . (string) $engineQuote['supplier_code'] . '|' . $asOf), 0, 8));
        }
        // 落库存原始报价行（含数量/单价/交期/MOQ），并合并引擎算出的行金额，保证回读可比价
        $amountByLine = [];
        foreach ((array) ($validation['lines'] ?? []) as $validatedLine) {
            if (is_array($validatedLine)) {
                $amountByLine[(int) ($validatedLine['line_no'] ?? 0)] = (float) ($validatedLine['line_amount'] ?? 0);
            }
        }
        $storedLines = [];
        foreach ((array) $engineQuote['lines'] as $line) {
            $lineNo = (int) $line['line_no'];
            $storedLines[] = [
                'line_no' => $lineNo,
                'material_part' => (string) $line['material_part'],
                'unit_price' => (float) $line['unit_price'],
                'lead_days' => (int) $line['lead_days'],
                'moq' => (float) $line['moq'],
                'quantity' => (float) $line['quantity'],
                'line_amount' => $amountByLine[$lineNo] ?? round((float) $line['quantity'] * (float) $line['unit_price'], 4),
            ];
        }
        $dedupeKey = trim((string) ($input['dedupe_key'] ?? ''));
        try {
            $stored = $this->repository->addQuote([
                'quote_no' => $quoteNo,
                'rfq_no' => $rfqNo,
                'supplier_id' => (int) ($input['supplier_id'] ?? 0),
                'supplier_code' => (string) $engineQuote['supplier_code'],
                'supplier_name' => (string) ($engineQuote['supplier_name'] ?? $engineQuote['supplier_code']),
                'currency' => (string) $engineQuote['currency'],
                'status' => (string) ($input['status'] ?? 'submitted'),
                'tax_rate' => (float) ($engineQuote['tax_rate'] ?? 0),
                'payment_days' => (int) ($engineQuote['payment_days'] ?? 0),
                'lead_days_max' => (int) ($validation['lead_days_max'] ?? 0),
                'subtotal' => (float) ($validation['subtotal'] ?? 0),
                'total_amount' => (float) ($validation['total'] ?? 0),
                'valid_until' => $engineQuote['valid_until'] ?? null,
                'lines' => $storedLines,
                'reasons' => (array) ($validation['reasons'] ?? []),
                'valid' => (bool) ($validation['valid'] ?? false),
                'dedupe_key' => $dedupeKey !== '' ? $rfqNo . ':' . $dedupeKey : null,
            ]);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('报价写入失败');
        }
        $quotes = $this->repository->listQuotes($rfqNo, [], null, self::MAX_QUOTES);
        $rfqAfter = $this->repository->updateRfqStatus($rfqNo, [
            'status' => (string) $rfq['status'] === 'draft' ? 'open' : (string) $rfq['status'],
            'quote_count' => count($quotes['items']),
        ]);
        return [
            'created' => $stored['created'],
            'duplicate' => $stored['duplicate'],
            'quote' => $stored['row'],
            'validation' => [
                'valid' => (bool) ($validation['valid'] ?? false),
                'covers_all_lines' => (bool) ($validation['covers_all_lines'] ?? false),
                'subtotal' => (float) ($validation['subtotal'] ?? 0),
                'tax_amount' => (float) ($validation['tax_amount'] ?? 0),
                'total' => (float) ($validation['total'] ?? 0),
                'reasons' => (array) ($validation['reasons'] ?? []),
            ],
            'rfq' => $rfqAfter,
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSubmitQuote(array $input): array
    {
        try {
            return self::success($this->submitQuote($input));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('报价提交失败'));
        }
    }

    /**
     * 报价截止：越期报价单独标记（引擎 closeRfq），RFQ 状态置 closed。
     *
     * @return array<string,mixed>
     */
    public function closeRfq(string $rfqNo, ?string $asOf = null): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('RFQ 仓储不可用');
        }
        $rfq = $this->findOrFail($rfqNo);
        if ((string) $rfq['status'] === 'cancelled') {
            throw ProcurementException::conflict('RFQ 已取消，无法截止');
        }
        $lines = $this->repository->linesOf($rfq['rfq_no']);
        $quotes = $this->repository->listQuotes($rfq['rfq_no'], [], null, self::MAX_QUOTES);
        $supplierCodes = [];
        foreach ($quotes['items'] as $quote) {
            $supplierCodes[] = (string) $quote['supplier_code'];
        }
        $engineRfq = self::toEngineRfq($rfq, $lines, $supplierCodes);
        $engineQuotes = array_map([self::class, 'toEngineQuote'], $quotes['items']);
        $asOf = $asOf ?? date('Y-m-d');
        try {
            $engineResult = $this->engine->closeRfq($engineRfq, $engineQuotes, ['as_of' => $asOf]);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        }
        $updated = $this->repository->updateRfqStatus($rfq['rfq_no'], [
            'status' => (string) $rfq['status'] === 'awarded' ? 'awarded' : 'closed',
            'quote_count' => count($quotes['items']),
            'closed' => (string) $rfq['status'] !== 'awarded',
        ]);
        return [
            'rfq' => $updated,
            'closed_at' => (string) ($updated['closed_at'] ?? ''),
            'accepted_quote_codes' => (array) ($engineResult['accepted_quote_codes'] ?? []),
            'late_quote_codes' => (array) ($engineResult['late_quote_codes'] ?? []),
            'reasons' => (array) ($engineResult['reasons'] ?? []),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeCloseRfq(string $rfqNo, ?string $asOf = null): array
    {
        try {
            return self::success($this->closeRfq($rfqNo, $asOf));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('RFQ 截止失败'));
        }
    }

    /**
     * RFQ 列表 + 汇总。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoRfqQuoteRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listRfqs($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('RFQ 列表不可用');
        }
        $items = [];
        foreach ($page['items'] as $row) {
            $items[] = $this->decorateRfq($row);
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
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoRfqQuoteRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('RFQ 列表不可用'));
        }
    }

    /**
     * RFQ 详情：需求行 + 报价（含校验原因）+ 可比价标志。
     *
     * @return array<string,mixed>
     */
    public function detail(string $rfqNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('RFQ 仓储不可用');
        }
        $rfq = $this->findOrFail($rfqNo);
        $lines = $this->repository->linesOf($rfq['rfq_no']);
        $quotes = $this->repository->listQuotes($rfq['rfq_no'], [], null, self::MAX_QUOTES);
        $quoteRows = [];
        $validCount = 0;
        foreach ($quotes['items'] as $quote) {
            $row = self::toEngineQuote($quote);
            $row['subtotal_display'] = '¥' . number_format((float) $quote['subtotal'], 2);
            $row['total_display'] = '¥' . number_format((float) $quote['total_amount'], 2);
            $row['status_label'] = self::QUOTE_STATUS_LABELS[(string) $quote['status']] ?? (string) $quote['status'];
            $row['valid_label'] = (bool) $quote['valid'] ? '有效' : '无效';
            $quoteRows[] = $row;
            if ((bool) $quote['valid']) {
                $validCount++;
            }
        }
        return [
            'rfq' => $this->decorateRfq($rfq),
            'lines' => $lines,
            'line_count' => count($lines),
            'quotes' => $quoteRows,
            'quote_count' => count($quoteRows),
            'valid_quote_count' => $validCount,
            'compare_ready' => $validCount >= 1 && $lines !== [],
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $rfqNo): array
    {
        try {
            return self::success($this->detail($rfqNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('RFQ 详情不可用'));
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
            throw ProcurementException::unavailable('RFQ 汇总不可用');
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
            return self::failure(ProcurementException::unavailable('RFQ 汇总不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function dashboard(array $filters = [], ?string $cursor = null, int $limit = 20): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        return $this->list($filters, $cursor, $limit);
    }

    /** 无数据库演示数据。 */
    public function demoList(array $filters = [], ?string $cursor = null, int $limit = 20): array
    {
        $now = time();
        $rows = [
            $this->demoRfq('RFQ-20261126-0001', 'PR-20261126-0001', '0603 电阻年度框架询价', 'open', date('Y-m-d', $now + 86400 * 4), 3, 4),
            $this->demoRfq('RFQ-20261126-0002', 'PR-20261126-0002', 'TE 连接器 5-1734248-1', 'closed', date('Y-m-d', $now - 86400), 2, 3),
            $this->demoRfq('RFQ-20261125-0003', 'PR-20261125-0003', '铝板 6061-T6 加工件', 'awarded', date('Y-m-d', $now - 86400 * 3), 4, 5),
            $this->demoRfq('RFQ-20261124-0004', 'PR-20261124-0004', 'TVS 二极管 SMAJ5.0A', 'draft', date('Y-m-d', $now + 86400 * 10), 0, 1),
            $this->demoRfq('RFQ-20261120-0005', 'PR-20261120-0005', 'STM32G071CBT6 现货询价', 'open', date('Y-m-d', $now + 86400 * 2), 5, 6),
        ];
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status !== '' && in_array($status, self::RFQ_STATUSES, true)) {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['status'] === $status));
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => str_contains($r['title'], $q) || str_contains($r['rfq_no'], $q)));
        }
        $limit = max(1, min(PdoRfqQuoteRepository::MAX_LIMIT, $limit));
        $items = array_map(fn (array $row): array => $this->decorateRfq($row), array_slice($rows, 0, $limit));
        $summary = ['rfq_total' => count($rows), 'by_status' => array_fill_keys(self::RFQ_STATUSES, 0), 'quote_total' => 0, 'valid_quote_total' => 0, 'lowest_total' => 0.0];
        foreach ($rows as $row) {
            $summary['by_status'][$row['status']]++;
            $summary['quote_total'] += (int) $row['quote_count'];
            $summary['valid_quote_total'] += (int) $row['quote_count'];
        }
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => null,
            'has_more' => false,
            'limit' => $limit,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'demo',
            'notice' => '演示数据：数据库未配置，展示样例 RFQ',
            'generated_at' => date('c'),
        ];
    }

    /**
     * 仓储行 → RfqEngine RFQ 入参（纯函数，供比价/授标复用）。
     *
     * @param array<string,mixed> $rfq
     * @param array<int,array<string,mixed>> $lines
     * @param array<int,string> $supplierCodes 参与校验/比价的供应商（必须显式列出，否则引擎判为未邀请）
     * @return array<string,mixed>
     */
    public static function toEngineRfq(array $rfq, array $lines, array $supplierCodes = []): array
    {
        $engineLines = [];
        foreach ($lines as $line) {
            $engineLines[] = [
                'line_no' => (int) $line['line_no'],
                'material_part' => (string) $line['material_part'],
                'material_name' => (string) ($line['material_name'] ?? ''),
                'quantity' => (float) $line['quantity'],
                'unit' => (string) ($line['unit'] ?? 'pcs'),
                'target_price' => (float) ($line['target_price'] ?? 0),
                'need_date' => (string) ($line['need_date'] ?? '') !== '' ? (string) $line['need_date'] : null,
            ];
        }
        $suppliers = [];
        foreach (array_values(array_unique(array_filter(array_map('strtoupper', array_map('strval', $supplierCodes))))) as $code) {
            $suppliers[] = ['supplier_code' => $code, 'name' => $code, 'status' => 'active'];
        }
        return [
            'project_id' => (string) ($rfq['requirement_no'] ?? '') !== '' ? (string) $rfq['requirement_no'] : (string) ($rfq['rfq_no'] ?? 'RFQ'),
            'code' => (string) ($rfq['rfq_no'] ?? ''),
            'title' => (string) ($rfq['title'] ?? ''),
            'buyer' => (string) ($rfq['buyer'] ?? 'buyer'),
            'currency' => (string) ($rfq['currency'] ?? 'CNY'),
            'deadline' => (string) ($rfq['deadline'] ?? '') !== '' ? (string) $rfq['deadline'] : date('Y-m-d', time() + 86400 * 7),
            'lines' => $engineLines,
            'suppliers' => $suppliers,
        ];
    }

    /**
     * 仓储报价行 → RfqEngine 报价入参（纯函数）。
     *
     * @param array<string,mixed> $quote
     * @return array<string,mixed>
     */
    public static function toEngineQuote(array $quote): array
    {
        $lines = [];
        foreach ((array) ($quote['lines'] ?? []) as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lines[] = [
                'line_no' => (int) ($line['line_no'] ?? 0),
                'material_part' => (string) ($line['material_part'] ?? ''),
                'unit_price' => (float) ($line['unit_price'] ?? 0),
                'lead_days' => (int) ($line['lead_days'] ?? 0),
                'moq' => (float) ($line['moq'] ?? 1),
                'quantity' => (float) ($line['quantity'] ?? 0),
            ];
        }
        return [
            'quote_code' => (string) ($quote['quote_no'] ?? ''),
            'supplier_code' => (string) ($quote['supplier_code'] ?? ''),
            'supplier_name' => (string) ($quote['supplier_name'] ?? ''),
            'currency' => (string) ($quote['currency'] ?? 'CNY'),
            'status' => (string) ($quote['status'] ?? 'submitted'),
            'tax_rate' => (float) ($quote['tax_rate'] ?? 0),
            'payment_days' => (int) ($quote['payment_days'] ?? 0),
            'submitted_at' => (string) ($quote['submitted_at'] ?? date('Y-m-d')),
            'valid_until' => $quote['valid_until'] ?? null,
            'lines' => $lines,
        ];
    }

    /**
     * 报价行补全：缺 quantity 时按 RFQ 需求行数量补齐（保证覆盖校验可判定）。
     *
     * @param array<string,mixed> $input
     * @param array<int,array<string,mixed>> $rfqLines
     * @return array<string,mixed>
     */
    private function normalizeQuoteLines(array $input, array $rfqLines): array
    {
        $byLineNo = [];
        foreach ($rfqLines as $line) {
            $byLineNo[(int) $line['line_no']] = $line;
        }
        $lines = [];
        foreach ((array) ($input['lines'] ?? []) as $index => $line) {
            if (!is_array($line)) {
                throw ProcurementException::invalid('报价行必须是对象');
            }
            $lineNo = (int) ($line['line_no'] ?? ($index + 1));
            $source = $byLineNo[$lineNo] ?? null;
            $lines[] = [
                'line_no' => $lineNo,
                'material_part' => (string) ($line['material_part'] ?? ($source['material_part'] ?? '')),
                'unit_price' => $line['unit_price'] ?? 0,
                'lead_days' => (int) ($line['lead_days'] ?? 0),
                'moq' => (float) ($line['moq'] ?? 1),
                'quantity' => (float) ($line['quantity'] ?? ($source['quantity'] ?? 0)),
            ];
        }
        if ($lines === []) {
            throw ProcurementException::invalid('报价至少需要 1 行明细');
        }
        return [
            'quote_code' => strtoupper(trim((string) ($input['quote_no'] ?? ''))),
            'supplier_code' => strtoupper(trim((string) ($input['supplier_code'] ?? ''))),
            'supplier_name' => (string) ($input['supplier_name'] ?? ($input['supplier_code'] ?? '')),
            'currency' => strtoupper(trim((string) ($input['currency'] ?? 'CNY'))),
            'status' => strtolower(trim((string) ($input['status'] ?? 'submitted'))),
            'tax_rate' => (float) ($input['tax_rate'] ?? 0),
            'payment_days' => (int) ($input['payment_days'] ?? 0),
            'submitted_at' => (string) ($input['submitted_at'] ?? date('Y-m-d')),
            'valid_until' => $input['valid_until'] ?? null,
            'lines' => $lines,
        ];
    }

    /**
     * KPI：RFQ 总数 / 报价中 / 累计报价 / 有效报价。
     *
     * @param array<string,mixed> $summary
     * @return array<int,array{key:string,label:string,value:string,hint:string}>
     */
    public static function kpis(array $summary): array
    {
        $byStatus = (array) ($summary['by_status'] ?? []);
        return [
            ['key' => 'rfq_total', 'label' => 'RFQ 总数', 'value' => number_format((int) ($summary['rfq_total'] ?? 0)), 'hint' => '全部状态'],
            ['key' => 'open', 'label' => '报价中', 'value' => number_format((int) ($byStatus['open'] ?? 0)), 'hint' => '等待供应商报价'],
            ['key' => 'quotes', 'label' => '累计报价', 'value' => number_format((int) ($summary['quote_total'] ?? 0)), 'hint' => '含无效报价'],
            ['key' => 'valid', 'label' => '有效报价', 'value' => number_format((int) ($summary['valid_quote_total'] ?? 0)), 'hint' => '可参与比价'],
        ];
    }

    public static function rfqLabel(string $status): string
    {
        return self::RFQ_STATUS_LABELS[$status] ?? $status;
    }

    /** @return array<string,string> */
    public static function rfqStatusLabels(): array
    {
        return self::RFQ_STATUS_LABELS;
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            'RFQ 编号 RFQ-YYYYMMDD-XXXX 全局唯一；dedupe_key 幂等，重复创建返回同一单',
            '有邀约供应商 → open；无供应商 → draft；截止后 status=closed，不再接收报价',
            '报价先经 RfqEngine 校验：供应商资格 / 币种 / MOQ / 交期 / 税率 / 行覆盖 / 金额一致性',
            '无效报价仍落库（valid=false + reasons）供追溯，不参与比价与授标',
            '同一 RFQ 最多 ' . self::MAX_QUOTES . ' 份报价；报价作废只改状态不删除',
            '列表 keyset 游标 + status/q/requirement_no 过滤，limit 1–100',
        ];
    }

    /** @return array<string,int> */
    public static function errorCodes(): array
    {
        return self::ERROR_CODES;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorateRfq(array $row): array
    {
        $row['status_label'] = self::rfqLabel((string) $row['status']);
        $row['deadline_display'] = (string) ($row['deadline'] ?? '') !== '' ? (string) $row['deadline'] : '—';
        $row['detail_url'] = '/buyer/rfqs?rfq_no=' . rawurlencode((string) $row['rfq_no']);
        $row['quote_count_display'] = (int) $row['quote_count'] . ' 份';
        $row['overdue'] = !in_array((string) $row['status'], ['closed', 'awarded', 'cancelled'], true)
            && (string) ($row['deadline'] ?? '') !== ''
            && (string) $row['deadline'] < date('Y-m-d');
        return $row;
    }

    /** @return array<string,mixed> */
    private function findOrFail(string $rfqNo): array
    {
        try {
            $row = $this->repository?->findRfq($rfqNo);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('RFQ 读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('RFQ 不存在：' . strtoupper(trim($rfqNo)));
        }
        return $row;
    }

    private function asOf(array $input): string
    {
        $asOf = trim((string) ($input['as_of'] ?? ''));
        if ($asOf === '') {
            return date('Y-m-d');
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $asOf, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw ProcurementException::invalid('as_of 日期非法');
        }
        return $asOf;
    }

    /** @return array<string,mixed> */
    private function demoRfq(string $rfqNo, string $requirementNo, string $title, string $status, string $deadline, int $invited, int $quoteCount): array
    {
        $created = date('Y-m-d H:i:s', time() - $quoteCount * 3600);
        return [
            'id' => $quoteCount,
            'rfq_no' => $rfqNo,
            'requirement_no' => $requirementNo,
            'buyer_id' => 1,
            'title' => $title,
            'currency' => 'CNY',
            'status' => $status,
            'deadline' => $deadline,
            'invited_count' => $invited,
            'quote_count' => $quoteCount,
            'dedupe_key' => null,
            'note' => '',
            'created_at' => $created,
            'updated_at' => $created,
            'closed_at' => in_array($status, ['closed', 'awarded'], true) ? $created : null,
            'awarded_at' => $status === 'awarded' ? $created : null,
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
