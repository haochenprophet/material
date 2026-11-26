<?php
declare(strict_types=1);

/**
 * 比价与选择领域服务（M05 F03）：横向比价 → 授标建议 → 快照留痕 → 报价状态回写。
 *
 * 约束：
 * - 计算全部委托 RfqEngine（纯数组、无 IO）；本服务只负责读取仓储、组织入参、落快照与状态；
 * - 快照 comparison_key = RFQ + 报价集指纹：同一报价集重算只覆盖快照（created=false），不产生重复行；
 * - 授标只更新报价状态（accepted / rejected）与 RFQ 状态（awarded），绝不删除数据；
 * - 异常统一转 ProcurementException，页面/API 只看到 code/message，看不到 SQL。
 */
final class PriceComparisonService
{
    public const DEFAULT_AWARD_MODE = 'auto';
    public const AWARD_MODES = ['auto', 'single', 'split', 'partial'];
    public const SNAPSHOT_STATUSES = ['computed', 'awarded', 'no_award'];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];

    public function __construct(
        private readonly ?PdoRfqQuoteRepository $rfqRepository = null,
        private readonly ?PdoPriceComparisonRepository $comparisonRepository = null,
        private readonly RfqEngine $engine = new RfqEngine()
    ) {
    }

    /**
     * 横向比价：返回引擎比较结果 + 落库快照信息。
     *
     * @param array<string,mixed> $options ['as_of'=>string,'award_mode'=>string]
     * @return array<string,mixed>
     */
    public function compare(string $rfqNo, array $options = []): array
    {
        $context = $this->loadContext($rfqNo, $options);
        try {
            $comparison = $this->engine->compareQuotes(
                $context['engine_rfq'],
                $context['engine_quotes'],
                ['as_of' => $context['as_of']]
            );
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        }
        $mode = $this->awardMode($options);
        $key = self::comparisonKey((string) $context['rfq']['rfq_no'], $context['engine_quotes']);
        $snapshot = $this->persist($key, $context, [
            'award_mode' => $mode,
            'status' => 'computed',
            'eligible_count' => (int) ($comparison['eligible_count'] ?? 0),
            'quote_count' => (int) ($comparison['quote_count'] ?? 0),
            'best_supplier_code' => (string) ($comparison['best_overall'] ?? ''),
            'lowest_total' => (float) ($comparison['savings']['lowest_total'] ?? 0),
            'awarded_total' => 0.0,
            'savings_amount' => (float) ($comparison['savings']['potential_vs_budget'] ?? 0),
            'ranking' => $this->rankingRows($comparison),
            'award' => [],
            'reasons' => (array) ($comparison['reasons'] ?? []),
        ]);
        return [
            'rfq_no' => (string) $context['rfq']['rfq_no'],
            'comparison_key' => $key,
            'snapshot' => $snapshot,
            'comparison' => $comparison,
            'ranking' => $this->rankingRows($comparison),
            'summary' => [
                'eligible_count' => (int) ($comparison['eligible_count'] ?? 0),
                'quote_count' => (int) ($comparison['quote_count'] ?? 0),
                'best_overall' => (string) ($comparison['best_overall'] ?? ''),
                'lowest_total' => (float) ($comparison['savings']['lowest_total'] ?? 0),
                'highest_total' => (float) ($comparison['savings']['highest_total'] ?? 0),
                'potential_vs_budget' => (float) ($comparison['savings']['potential_vs_budget'] ?? 0),
                'award_ready' => (int) ($comparison['eligible_count'] ?? 0) > 0,
            ],
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeCompare(string $rfqNo, array $options = []): array
    {
        try {
            return self::success($this->compare($rfqNo, $options));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('比价计算失败'));
        }
    }

    /**
     * 授标：单授 / 拆单 / 部分授标，回写报价与 RFQ 状态，并更新快照为 awarded / no_award。
     *
     * @param array<string,mixed> $options ['award_mode'=>auto|single|split,'as_of'=>string,'actor'=>string]
     * @return array<string,mixed>
     */
    public function award(string $rfqNo, array $options = []): array
    {
        $context = $this->loadContext($rfqNo, $options);
        $mode = $this->awardMode($options);
        $engineOptions = ['as_of' => $context['as_of']];
        if ($mode !== 'auto') {
            $engineOptions['award_mode'] = $mode;
        }
        try {
            $award = $this->engine->award($context['engine_rfq'], $context['engine_quotes'], $engineOptions);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        }
        $awarded = (bool) ($award['awarded'] ?? false);
        $quoteUpdates = (array) ($award['quote_updates'] ?? []);
        $applied = [];
        if ($this->rfqRepository !== null) {
            foreach ($quoteUpdates as $update) {
                $quoteNo = strtoupper(trim((string) ($update['quote_code'] ?? '')));
                $status = strtolower(trim((string) ($update['resulting_status'] ?? '')));
                if ($quoteNo === '' || !in_array($status, ['accepted', 'rejected'], true)) {
                    continue;
                }
                try {
                    $this->rfqRepository->updateQuoteStatus($quoteNo, $status);
                    $applied[] = ['quote_no' => $quoteNo, 'status' => $status];
                } catch (Throwable) {
                    // 单条报价状态回写失败不阻断整体授标，但记录在结果里
                    $applied[] = ['quote_no' => $quoteNo, 'status' => 'failed'];
                }
            }
            if ($awarded) {
                $rfq = $context['rfq'];
                try {
                    $this->rfqRepository->updateRfqStatus((string) $rfq['rfq_no'], [
                        'status' => 'awarded',
                        'quote_count' => (int) $context['quote_count'],
                        'awarded' => true,
                    ]);
                } catch (Throwable) {
                    throw ProcurementException::unavailable('RFQ 授标状态回写失败');
                }
            }
        }
        $key = self::comparisonKey((string) $context['rfq']['rfq_no'], $context['engine_quotes']);
        $snapshot = $this->persist($key, $context, [
            'award_mode' => (string) ($award['mode'] ?? $mode),
            'status' => $awarded ? 'awarded' : 'no_award',
            'eligible_count' => (int) ($context['engine_quotes'] === [] ? 0 : count((array) ($context['comparisonHints']['eligible'] ?? []))),
            'quote_count' => (int) $context['quote_count'],
            'best_supplier_code' => (string) ($award['awards'][0]['supplier_code'] ?? ''),
            'lowest_total' => (float) ($award['totals']['single_best_total'] ?? 0),
            'awarded_total' => (float) ($award['totals']['total'] ?? 0),
            'savings_amount' => (float) ($award['totals']['savings_vs_single'] ?? 0),
            'ranking' => (array) ($award['awards'] ?? []),
            'award' => $award,
            'reasons' => (array) ($award['reasons'] ?? []),
        ]);
        return [
            'rfq_no' => (string) $context['rfq']['rfq_no'],
            'comparison_key' => $key,
            'snapshot' => $snapshot,
            'award' => $award,
            'awarded' => $awarded,
            'mode' => (string) ($award['mode'] ?? $mode),
            'line_awards' => (array) ($award['line_awards'] ?? []),
            'not_awarded' => (array) ($award['not_awarded'] ?? []),
            'quote_updates' => $applied,
            'totals' => (array) ($award['totals'] ?? []),
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeAward(string $rfqNo, array $options = []): array
    {
        try {
            return self::success($this->award($rfqNo, $options));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('授标计算失败'));
        }
    }

    /**
     * 比价快照列表。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoPriceComparisonRepository::DEFAULT_LIMIT): array
    {
        if ($this->comparisonRepository === null) {
            return $this->demoList($limit);
        }
        try {
            $page = $this->comparisonRepository->listComparisons($filters, $cursor, $limit);
            $summary = $this->comparisonRepository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('比价快照列表不可用');
        }
        return [
            'items' => $page['items'],
            'count' => count($page['items']),
            'next_cursor' => $page['next_cursor'],
            'has_more' => is_string($page['next_cursor']) && $page['next_cursor'] !== '',
            'limit' => $page['limit'],
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoPriceComparisonRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('比价快照列表不可用'));
        }
    }

    /**
     * 某 RFQ 最近一次比价快照（命中/未命中都返回结构）。
     *
     * @return array<string,mixed>
     */
    public function latest(string $rfqNo): array
    {
        if ($this->comparisonRepository === null) {
            return ['rfq_no' => strtoupper(trim($rfqNo)), 'snapshot' => null, 'found' => false, 'source' => 'demo'];
        }
        try {
            $row = $this->comparisonRepository->latestForRfq($rfqNo);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('比价快照读取失败');
        }
        return ['rfq_no' => strtoupper(trim($rfqNo)), 'snapshot' => $row, 'found' => $row !== null, 'source' => 'repository'];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeLatest(string $rfqNo): array
    {
        try {
            return self::success($this->latest($rfqNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('比价快照读取失败'));
        }
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        if ($this->comparisonRepository === null) {
            $demo = $this->demoList(20);
            return ['summary' => $demo['summary'], 'kpis' => $demo['kpis'], 'source' => 'demo', 'generated_at' => date('c')];
        }
        try {
            $summary = $this->comparisonRepository->summary();
        } catch (Throwable) {
            throw ProcurementException::unavailable('比价汇总不可用');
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
            return self::failure(ProcurementException::unavailable('比价汇总不可用'));
        }
    }

    /**
     * 报价集指纹：同一 RFQ + 同一批报价（按供应商+报价号+合计排序）得到同一 comparison_key。
     *
     * @param array<int,array<string,mixed>> $engineQuotes
     */
    public static function comparisonKey(string $rfqNo, array $engineQuotes): string
    {
        $parts = [];
        foreach ($engineQuotes as $quote) {
            $lines = [];
            foreach ((array) ($quote['lines'] ?? []) as $line) {
                if (is_array($line)) {
                    $lines[] = (int) ($line['line_no'] ?? 0) . ':' . number_format((float) ($line['unit_price'] ?? 0), 4, '.', '')
                        . ':' . number_format((float) ($line['quantity'] ?? 0), 4, '.', '');
                }
            }
            sort($lines);
            $parts[] = (string) ($quote['supplier_code'] ?? '') . '|' . (string) ($quote['quote_code'] ?? '') . '|'
                . number_format((float) ($quote['tax_rate'] ?? 0), 4, '.', '') . '|' . implode(',', $lines);
        }
        sort($parts);
        $fingerprint = substr(hash('sha256', strtoupper($rfqNo) . '||' . implode(';', $parts)), 0, 12);
        return 'CMP-' . strtoupper(trim($rfqNo)) . '-' . $fingerprint;
    }

    /**
     * KPI：比价次数 / 已授标 / 平均有效报价 / 累计节省。
     *
     * @param array<string,mixed> $summary
     * @return array<int,array{key:string,label:string,value:string,hint:string}>
     */
    public static function kpis(array $summary): array
    {
        return [
            ['key' => 'total', 'label' => '比价次数', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '快照数'],
            ['key' => 'awarded', 'label' => '已授标', 'value' => number_format((int) ($summary['awarded'] ?? 0)), 'hint' => '含拆单'],
            ['key' => 'eligible', 'label' => '平均有效报价', 'value' => number_format((float) ($summary['avg_eligible'] ?? 0), 2), 'hint' => '每单'],
            ['key' => 'savings', 'label' => '累计节省', 'value' => '¥' . number_format((float) ($summary['savings_total'] ?? 0), 2), 'hint' => '相对单授'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            'comparison_key = RFQ + 报价集指纹：同一报价集重算只覆盖快照，不产生重复行',
            '比价与授标全部由 RfqEngine 计算（纯数组、无 IO），服务只做映射与落库',
            '授标只回写报价状态（accepted/rejected）与 RFQ 状态，不删除任何数据',
            '无效报价保留在快照 reasons 中供追溯，但不参与排名与授标',
            '快照列表 keyset 游标 + rfq_no/award_mode/status 过滤，limit 1–100',
        ];
    }

    /** @return array<string,int> */
    public static function errorCodes(): array
    {
        return self::ERROR_CODES;
    }

    /**
     * 读取 RFQ / 行 / 报价并构造引擎入参。
     *
     * @param array<string,mixed> $options
     * @return array{rfq:array<string,mixed>,lines:array<int,array<string,mixed>>,engine_rfq:array<string,mixed>,engine_quotes:array<int,array<string,mixed>>,quote_count:int,as_of:string,comparisonHints:array<string,mixed>}
     */
    private function loadContext(string $rfqNo, array $options): array
    {
        if ($this->rfqRepository === null) {
            throw ProcurementException::unavailable('RFQ 仓储不可用');
        }
        $rfq = $this->findRfqOrFail($rfqNo);
        if ((string) $rfq['status'] === 'cancelled') {
            throw ProcurementException::conflict('RFQ 已取消，无法比价');
        }
        $lines = $this->rfqRepository->linesOf($rfq['rfq_no']);
        if ($lines === []) {
            throw ProcurementException::conflict('RFQ 没有需求行，无法比价');
        }
        $quotes = $this->rfqRepository->listQuotes($rfq['rfq_no'], [], null, RfqQuoteService::MAX_QUOTES);
        if ($quotes['items'] === []) {
            throw ProcurementException::conflict('RFQ 暂无报价，无法比价');
        }
        $engineQuotes = [];
        $supplierCodes = [];
        $eligible = [];
        foreach ($quotes['items'] as $quote) {
            $engineQuotes[] = RfqQuoteService::toEngineQuote($quote);
            $supplierCodes[] = (string) $quote['supplier_code'];
            if ((bool) $quote['valid']) {
                $eligible[] = (string) $quote['quote_no'];
            }
        }
        $asOf = trim((string) ($options['as_of'] ?? ''));
        if ($asOf === '') {
            $asOf = date('Y-m-d');
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $asOf, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw ProcurementException::invalid('as_of 日期非法');
        }
        return [
            'rfq' => $rfq,
            'lines' => $lines,
            'engine_rfq' => RfqQuoteService::toEngineRfq($rfq, $lines, $supplierCodes),
            'engine_quotes' => $engineQuotes,
            'quote_count' => count($engineQuotes),
            'as_of' => $asOf,
            'comparisonHints' => ['eligible' => $eligible],
        ];
    }

    /** @return array<string,mixed> */
    private function findRfqOrFail(string $rfqNo): array
    {
        try {
            $rfq = $this->rfqRepository?->findRfq($rfqNo);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('RFQ 读取失败');
        }
        if ($rfq === null) {
            throw ProcurementException::notFound('RFQ 不存在：' . strtoupper(trim($rfqNo)));
        }
        return $rfq;
    }

    /**
     * @param array<string,mixed> $context
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function persist(string $key, array $context, array $payload): array
    {
        if ($this->comparisonRepository === null) {
            return ['id' => 0, 'comparison_key' => $key, 'created' => false, 'persisted' => false, 'row' => $payload];
        }
        try {
            $result = $this->comparisonRepository->upsert([
                'comparison_key' => $key,
                'rfq_no' => (string) $context['rfq']['rfq_no'],
                'award_mode' => (string) ($payload['award_mode'] ?? self::DEFAULT_AWARD_MODE),
                'status' => (string) ($payload['status'] ?? 'computed'),
                'eligible_count' => (int) ($payload['eligible_count'] ?? 0),
                'quote_count' => (int) ($payload['quote_count'] ?? 0),
                'best_supplier_code' => (string) ($payload['best_supplier_code'] ?? ''),
                'lowest_total' => (float) ($payload['lowest_total'] ?? 0),
                'awarded_total' => (float) ($payload['awarded_total'] ?? 0),
                'savings_amount' => (float) ($payload['savings_amount'] ?? 0),
                'ranking' => (array) ($payload['ranking'] ?? []),
                'award' => (array) ($payload['award'] ?? []),
                'reasons' => (array) ($payload['reasons'] ?? []),
            ]);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('比价快照写入失败');
        }
        return ['id' => $result['id'], 'comparison_key' => $result['comparison_key'], 'created' => $result['created'], 'persisted' => true, 'row' => $result['row']];
    }

    /**
     * @param array<string,mixed> $comparison
     * @return array<int,array<string,mixed>>
     */
    private function rankingRows(array $comparison): array
    {
        $rows = [];
        foreach ((array) ($comparison['suppliers'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = [
                'supplier_code' => (string) ($row['supplier_code'] ?? ''),
                'supplier_name' => (string) ($row['supplier_name'] ?? ''),
                'rank' => (int) ($row['rank'] ?? 0),
                'composite_score' => round((float) ($row['composite_score'] ?? 0), 2),
                'price_score' => round((float) ($row['price_score'] ?? 0), 2),
                'lead_time_score' => round((float) ($row['lead_time_score'] ?? 0), 2),
                'total' => round((float) ($row['total'] ?? 0), 2),
                'lead_days_max' => (int) ($row['lead_days_max'] ?? 0),
                'payment_days' => (int) ($row['payment_days'] ?? 0),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $a['rank'] <=> $b['rank'] ?: strcmp($a['supplier_code'], $b['supplier_code']));
        return $rows;
    }

    private function awardMode(array $options): string
    {
        $mode = strtolower(trim((string) ($options['award_mode'] ?? self::DEFAULT_AWARD_MODE)));
        if (!in_array($mode, self::AWARD_MODES, true)) {
            throw ProcurementException::invalid('授标模式非法：' . $mode);
        }
        return $mode;
    }

    /** @return array<string,mixed> 演示快照（无数据库时的只读样例） */
    public function demoList(int $limit = 20): array
    {
        $now = time();
        $items = [
            $this->demoSnapshot('CMP-RFQ-20261125-0003-a1b2c3d4e5f6', 'RFQ-20261125-0003', 'awarded', 'split', 4, 5, 'S2', 2938.0, 565.0, $now - 7200),
            $this->demoSnapshot('CMP-RFQ-20261126-0002-b2c3d4e5f6a1', 'RFQ-20261126-0002', 'computed', 'auto', 2, 3, 'S1', 3480.0, 120.0, $now - 3600),
        ];
        $summary = ['total' => count($items), 'awarded' => 1, 'no_award' => 0, 'avg_eligible' => 3.0, 'savings_total' => 685.0, 'by_mode' => ['auto' => 1, 'single' => 0, 'split' => 1, 'partial' => 0, 'none' => 0]];
        return [
            'items' => array_slice($items, 0, max(1, min(100, $limit))),
            'count' => count($items),
            'next_cursor' => null,
            'has_more' => false,
            'limit' => $limit,
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'demo',
            'notice' => '演示数据：数据库未配置，展示样例比价快照',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    private function demoSnapshot(string $key, string $rfqNo, string $status, string $mode, int $eligible, int $quotes, string $best, float $awardedTotal, float $savings, int $ts): array
    {
        return [
            'id' => abs(crc32($key)) % 100000,
            'comparison_key' => $key,
            'rfq_no' => $rfqNo,
            'award_mode' => $mode,
            'status' => $status,
            'eligible_count' => $eligible,
            'quote_count' => $quotes,
            'best_supplier_code' => $best,
            'lowest_total' => $awardedTotal - $savings,
            'awarded_total' => $awardedTotal,
            'savings_amount' => $savings,
            'ranking' => [],
            'award' => [],
            'reasons' => [],
            'created_at' => date('Y-m-d H:i:s', $ts),
            'updated_at' => date('Y-m-d H:i:s', $ts),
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
