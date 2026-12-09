<?php
declare(strict_types=1);

/**
 * 订单领域服务（M05 订单）：创建 → 确认 → 支付 → 发货 → 完成，或取消。
 *
 * - 状态机由 TRANSITIONS 声明，非法流转抛 ProcurementException::conflict（409）；
 * - 创建以 order_no / dedupe_key 幂等，重复创建返回既有订单（created=false）；
 * - 列表/详情/事件/汇总全部走 PdoOrderLifecycleRepository，keyset 游标分页；
 * - 不删除数据：取消只改状态并追加事件；仓储异常不会带 SQL 泄漏。
 */
final class TradeOrderLifecycleService
{
    public const STATUSES = ['pending_confirm', 'confirmed', 'paid', 'shipped', 'completed', 'cancelled'];
    public const STATUS_LABELS = [
        'pending_confirm' => '待确认',
        'confirmed' => '已确认',
        'paid' => '已支付',
        'shipped' => '已发货',
        'completed' => '已完成',
        'cancelled' => '已取消',
    ];
    public const EVENT_TYPES = ['created', 'confirmed', 'paid', 'shipped', 'completed', 'cancelled'];
    public const ACTIONS = [
        'confirm' => ['target' => 'confirmed', 'event' => 'confirmed', 'label' => '确认订单', 'stamp' => 'confirmed'],
        'pay' => ['target' => 'paid', 'event' => 'paid', 'label' => '记录支付', 'stamp' => 'paid'],
        'ship' => ['target' => 'shipped', 'event' => 'shipped', 'label' => '发货', 'stamp' => 'shipped'],
        'complete' => ['target' => 'completed', 'event' => 'completed', 'label' => '完成订单', 'stamp' => 'completed'],
        'cancel' => ['target' => 'cancelled', 'event' => 'cancelled', 'label' => '取消订单', 'stamp' => 'cancelled'],
    ];
    public const TRANSITIONS = [
        'pending_confirm' => ['confirmed', 'cancelled'],
        'confirmed' => ['paid', 'cancelled'],
        'paid' => ['shipped'],
        'shipped' => ['completed'],
        'completed' => [],
        'cancelled' => [],
    ];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];
    public const FILTERS = ['all', 'pending_confirm', 'confirmed', 'paid', 'shipped', 'completed', 'cancelled'];
    public const PAGE_SIZE = 20;
    /** 订单进度（页面 Stepper 用） */
    public const PROGRESS = ['pending_confirm' => 1, 'confirmed' => 2, 'paid' => 3, 'shipped' => 4, 'completed' => 5];

    public function __construct(private readonly ?PdoOrderLifecycleRepository $repository = null)
    {
    }

    /**
     * 创建订单（order_no / dedupe_key 幂等）。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('订单仓储不可用');
        }
        $dedupe = trim((string) ($input['dedupe_key'] ?? ''));
        $orderNo = strtoupper(trim((string) ($input['order_no'] ?? '')));
        if ($orderNo === '') {
            $seed = $dedupe !== '' ? $dedupe : ((string) ($input['title'] ?? '') . '|' . (string) ($input['amount'] ?? ''));
            $orderNo = 'SO-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $payload = [
            'order_no' => $orderNo,
            'buyer_id' => (int) ($input['buyer_id'] ?? 0),
            'seller_code' => (string) ($input['seller_code'] ?? ''),
            'seller_name' => (string) ($input['seller_name'] ?? ''),
            'contract_no' => (string) ($input['contract_no'] ?? ''),
            'title' => (string) ($input['title'] ?? ''),
            'qty' => $input['qty'] ?? 0,
            'unit' => (string) ($input['unit'] ?? '件'),
            'unit_price' => $input['unit_price'] ?? 0,
            'amount' => $input['amount'] ?? 0,
            'currency' => (string) ($input['currency'] ?? 'CNY'),
            'status' => 'pending_confirm',
            'source_type' => (string) ($input['source_type'] ?? 'manual'),
            'source_no' => (string) ($input['source_no'] ?? ''),
            'note' => (string) ($input['note'] ?? ''),
            'dedupe_key' => $dedupe !== '' ? $dedupe : null,
        ];
        try {
            $result = $this->repository->createOrder($payload);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('订单写入失败');
        }
        $event = $result['created']
            ? $this->appendEvent($result['order_no'], 'created', '', 'pending_confirm', '订单已创建', (string) ($input['actor'] ?? 'system'))
            : null;
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'order' => $this->decorate($result['row']),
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
            return self::failure(ProcurementException::unavailable('订单创建失败'));
        }
    }

    /**
     * 状态流转：confirm / pay / ship / complete / cancel。
     *
     * @return array<string,mixed>
     */
    public function transition(string $orderNo, string $action, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('订单仓储不可用');
        }
        $action = strtolower(trim($action));
        if (!isset(self::ACTIONS[$action])) {
            throw ProcurementException::invalid('未知操作：' . $action);
        }
        $current = $this->findOrFail($orderNo);
        $target = self::ACTIONS[$action]['target'];
        $from = (string) $current['status'];
        $allowed = self::TRANSITIONS[$from] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw ProcurementException::conflict('状态 ' . self::label($from) . ' 不允许执行「' . self::ACTIONS[$action]['label'] . '」');
        }
        try {
            $updated = $this->repository->updateStatus($orderNo, [
                'from_status' => $from,
                'to_status' => $target,
                'stamp' => self::ACTIONS[$action]['stamp'],
            ]);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (ProcurementException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw str_contains($e->getMessage(), '冲突')
                ? ProcurementException::conflict($e->getMessage())
                : ProcurementException::unavailable('订单状态更新失败');
        }
        $event = $this->appendEvent(
            $orderNo,
            self::ACTIONS[$action]['event'],
            $from,
            $target,
            self::ACTIONS[$action]['label'] . '：' . self::label($from) . ' → ' . self::label($target),
            $actor,
            $orderNo . ':' . $target . ':' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $target,
            'order' => $this->decorate($updated),
            'event' => $event,
            'available_actions' => self::availableActions($updated),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeTransition(string $orderNo, string $action, string $actor = 'system'): array
    {
        try {
            return self::success($this->transition($orderNo, $action, $actor));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('订单状态流转失败'));
        }
    }

    /**
     * 订单列表 + 汇总（游标分页，供页面/API 共用）。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoOrderLifecycleRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listOrders($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('订单列表不可用');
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
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoOrderLifecycleRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('订单列表不可用'));
        }
    }

    /**
     * 订单详情 + 事件时间线。
     *
     * @return array<string,mixed>
     */
    public function detail(string $orderNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('订单仓储不可用');
        }
        $row = $this->findOrFail($orderNo);
        try {
            $events = $this->repository->listEvents($row['order_no'], null, 20);
        } catch (Throwable) {
            $events = ['items' => [], 'next_cursor' => null, 'limit' => 20];
        }
        return [
            'order' => $this->decorate($row),
            'events' => $events['items'],
            'event_count' => count($events['items']),
            'next_cursor' => $events['next_cursor'],
            'available_actions' => self::availableActions($row),
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $orderNo): array
    {
        try {
            return self::success($this->detail($orderNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('订单详情不可用'));
        }
    }

    /**
     * 订单事件时间线（游标分页）。
     *
     * @return array<string,mixed>
     */
    public function events(string $orderNo, ?string $cursor = null, int $limit = PdoOrderLifecycleRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return ['order_no' => strtoupper(trim($orderNo)), 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => $limit, 'source' => 'demo'];
        }
        $row = $this->findOrFail($orderNo);
        try {
            $page = $this->repository->listEvents($row['order_no'], $cursor, $limit);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('订单事件不可用');
        }
        return [
            'order_no' => $row['order_no'],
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
    public function safeEvents(string $orderNo, ?string $cursor = null, int $limit = PdoOrderLifecycleRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->events($orderNo, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('订单事件不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function summary(?int $buyerId = null): array
    {
        if ($this->repository === null) {
            $demo = $this->demoList([], null, 20);
            return ['summary' => $demo['summary'], 'kpis' => $demo['kpis'], 'source' => 'demo', 'generated_at' => date('c')];
        }
        try {
            $summary = $this->repository->summary($buyerId);
        } catch (Throwable) {
            throw ProcurementException::unavailable('订单汇总不可用');
        }
        return ['summary' => $summary, 'kpis' => self::kpis($summary), 'source' => 'repository', 'generated_at' => date('c')];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSummary(?int $buyerId = null): array
    {
        try {
            return self::success($this->summary($buyerId));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('订单汇总不可用'));
        }
    }

    /**
     * 页面/JSON 共用的仪表盘。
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
            $this->demoRow('SO-20261126-0001', '0603 电阻 100kΩ × 50000', '深圳华芯电子', 'CT-20261126-0001', 126000.0, 'paid', 50000.0, 0.012 * 50000 * 0.13 + 600.0, $now - 3600),
            $this->demoRow('SO-20261126-0002', 'TE 连接器 × 800', '东莞恒达元件', 'CT-20261126-0002', 5440.0, 'pending_confirm', 800.0, 5440.0, $now - 7200),
            $this->demoRow('SO-20261125-0003', '铝板 6061 × 1200', '苏州精密制造', '', 34200.0, 'completed', 1200.0, 34200.0, $now - 86400),
            $this->demoRow('SO-20261124-0004', '0402 电容 × 20000', '东莞恒达元件', '', 400.0, 'cancelled', 20000.0, 400.0, $now - 86400 * 2),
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
            if ($q !== '' && stripos($row['order_no'] . $row['title'] . $row['seller_name'] . $row['contract_no'], $q) === false) {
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
            'notice' => '演示数据：数据库未配置，展示样例订单',
            'generated_at' => date('c'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function decorate(array $row): array
    {
        $status = (string) ($row['status'] ?? 'pending_confirm');
        $amount = (float) ($row['amount'] ?? 0);
        $actions = self::availableActions($row);
        $row['status_label'] = self::label($status);
        $row['amount_display'] = '¥' . number_format($amount, 2);
        $row['progress_step'] = self::PROGRESS[$status] ?? 0;
        $row['progress_total'] = 5;
        $row['detail_url'] = '/buyer/orders?order_no=' . rawurlencode((string) ($row['order_no'] ?? ''));
        $row['available_actions'] = [];
        foreach ($actions as $action => $meta) {
            $row['available_actions'][$action] = $meta;
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,array{target:string,event:string,label:string,stamp:string}>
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
            '创建以 order_no / dedupe_key 幂等：重复创建返回既有订单，不产生重复行',
            '状态机 pending_confirm → confirmed → paid → shipped → completed，cancel 仅限确认前/已确认',
            '每次流转写 confirmed_at/paid_at/shipped_at/completed_at/cancelled_at 并追加幂等事件',
            '金额 >0，数量/单价非负；合同号（CT-…）可追溯到合同域，来源类型 manual/contract/rfq',
            '列表 keyset 游标 + status/buyer_id/contract_no/关键词过滤，limit 1–100',
            '不删除订单与事件；保留策略 7 年，任何 DELETE 需人工确认',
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
        $byStatus = (array) ($summary['by_status'] ?? []);
        return [
            ['key' => 'total', 'label' => '订单总数', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '全部状态'],
            ['key' => 'pending', 'label' => '待确认', 'value' => number_format((int) ($byStatus['pending_confirm'] ?? 0)), 'hint' => '待买家确认'],
            ['key' => 'paid', 'label' => '已支付金额', 'value' => '¥' . number_format((float) ($summary['paid_amount'] ?? 0), 2), 'hint' => '支付/发货/完成'],
            ['key' => 'open', 'label' => '未支付金额', 'value' => '¥' . number_format((float) ($summary['open_amount'] ?? 0), 2), 'hint' => '待确认+已确认'],
            ['key' => 'cancelled', 'label' => '已取消', 'value' => number_format((int) ($byStatus['cancelled'] ?? 0)), 'hint' => '取消留痕'],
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
        $amountTotal = 0.0;
        $paidAmount = 0.0;
        $openAmount = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status]++;
            }
            $amount = (float) ($row['amount'] ?? 0);
            $amountTotal += $amount;
            if (in_array($status, ['paid', 'shipped', 'completed'], true)) {
                $paidAmount += $amount;
            }
            if (in_array($status, ['pending_confirm', 'confirmed'], true)) {
                $openAmount += $amount;
            }
        }
        return [
            'total' => count($rows),
            'by_status' => $byStatus,
            'amount_total' => round($amountTotal, 2),
            'paid_amount' => round($paidAmount, 2),
            'open_amount' => round($openAmount, 2),
        ];
    }

    private function appendEvent(string $orderNo, string $type, string $from, string $to, string $message, string $actor, ?string $dedupeKey = null): array
    {
        if ($this->repository === null) {
            return ['created' => false, 'duplicate' => false, 'row' => []];
        }
        try {
            return $this->repository->appendEvent([
                'order_no' => $orderNo,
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
    private function findOrFail(string $orderNo): array
    {
        $normalized = strtoupper(trim($orderNo));
        if ($normalized === '') {
            throw ProcurementException::invalid('订单编号不能为空');
        }
        try {
            $row = $this->repository?->findOrder($normalized);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('订单读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('订单不存在：' . $normalized);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function demoRow(string $orderNo, string $title, string $sellerName, string $contractNo, float $amount, string $status, float $qty, float $unitPrice, int $createdTs): array
    {
        $stamps = [
            'confirmed_at' => in_array($status, ['confirmed', 'paid', 'shipped', 'completed'], true) ? date('Y-m-d H:i:s', $createdTs + 600) : null,
            'paid_at' => in_array($status, ['paid', 'shipped', 'completed'], true) ? date('Y-m-d H:i:s', $createdTs + 1200) : null,
            'shipped_at' => in_array($status, ['shipped', 'completed'], true) ? date('Y-m-d H:i:s', $createdTs + 1800) : null,
            'completed_at' => $status === 'completed' ? date('Y-m-d H:i:s', $createdTs + 2400) : null,
            'cancelled_at' => $status === 'cancelled' ? date('Y-m-d H:i:s', $createdTs + 3000) : null,
        ];
        return [
            'id' => abs(crc32($orderNo)) % 100000,
            'order_no' => $orderNo,
            'buyer_id' => 7,
            'seller_code' => 'S' . (abs(crc32($sellerName)) % 9 + 1),
            'seller_name' => $sellerName,
            'contract_no' => $contractNo,
            'title' => $title,
            'qty' => $qty,
            'unit' => '个',
            'unit_price' => round($unitPrice / max(1.0, $qty), 4),
            'amount' => $amount,
            'currency' => 'CNY',
            'status' => $status,
            'source_type' => $contractNo !== '' ? 'contract' : 'manual',
            'source_no' => $contractNo,
            'note' => '',
            'dedupe_key' => null,
            'version' => 2,
            'created_at' => date('Y-m-d H:i:s', $createdTs),
            'updated_at' => date('Y-m-d H:i:s', $createdTs + 3600),
        ] + $stamps;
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
