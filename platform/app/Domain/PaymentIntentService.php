<?php
declare(strict_types=1);

/**
 * 支付意图领域服务（M05 支付）：创建 → 预授权 → 扣款 → 退款，或取消/失败。
 *
 * - 状态机由 TRANSITIONS 声明，非法流转抛 ProcurementException::conflict（409）；
 * - 创建以 payment_no / idempotency_key 幂等，重复创建返回既有支付单（created=false）；
 * - 外部渠道通知只做 dry-run（不发起真实请求），返回将发送的内容供审计；
 * - 列表/详情/事件/汇总全部走 PdoPaymentIntentRepository，keyset 游标分页；
 * - 不删除数据：退款/取消只改状态并追加事件；仓储异常不会带 SQL 泄漏。
 */
final class PaymentIntentService
{
    public const STATUSES = ['created', 'authorized', 'captured', 'failed', 'refunded', 'cancelled'];
    public const STATUS_LABELS = [
        'created' => '已创建',
        'authorized' => '已预授权',
        'captured' => '已扣款',
        'failed' => '支付失败',
        'refunded' => '已退款',
        'cancelled' => '已取消',
    ];
    public const CHANNEL_LABELS = [
        'sandbox' => '沙箱',
        'wechat' => '微信支付',
        'alipay' => '支付宝',
        'unionpay' => '银联全渠道',
    ];
    public const EVENT_TYPES = ['created', 'authorized', 'captured', 'refunded', 'failed', 'cancelled'];
    public const ACTIONS = [
        'authorize' => ['target' => 'authorized', 'event' => 'authorized', 'label' => '预授权', 'stamp' => 'authorized'],
        'capture' => ['target' => 'captured', 'event' => 'captured', 'label' => '扣款', 'stamp' => 'captured'],
        'refund' => ['target' => 'refunded', 'event' => 'refunded', 'label' => '退款', 'stamp' => 'refunded'],
        'cancel' => ['target' => 'cancelled', 'event' => 'cancelled', 'label' => '取消支付', 'stamp' => 'cancelled'],
        'fail' => ['target' => 'failed', 'event' => 'failed', 'label' => '标记失败', 'stamp' => 'failed'],
    ];
    public const TRANSITIONS = [
        'created' => ['authorized', 'failed', 'cancelled'],
        'authorized' => ['captured', 'failed'],
        'captured' => ['refunded'],
        'failed' => [],
        'refunded' => [],
        'cancelled' => [],
    ];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];
    public const FILTERS = ['all', 'created', 'authorized', 'captured', 'failed', 'refunded', 'cancelled'];
    public const PAGE_SIZE = 20;

    public function __construct(private readonly ?PdoPaymentIntentRepository $repository = null)
    {
    }

    /**
     * 创建支付意图（payment_no / idempotency_key 幂等）。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('支付仓储不可用');
        }
        $idem = trim((string) ($input['idempotency_key'] ?? ''));
        $paymentNo = strtoupper(trim((string) ($input['payment_no'] ?? '')));
        if ($paymentNo === '') {
            $seed = $idem !== '' ? $idem : ((string) ($input['order_no'] ?? '') . '|' . (string) ($input['amount'] ?? ''));
            $paymentNo = 'PAY-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $payload = [
            'payment_no' => $paymentNo,
            'order_no' => (string) ($input['order_no'] ?? ''),
            'buyer_id' => (int) ($input['buyer_id'] ?? 0),
            'channel' => (string) ($input['channel'] ?? 'sandbox'),
            'amount' => $input['amount'] ?? 0,
            'currency' => (string) ($input['currency'] ?? 'CNY'),
            'status' => 'created',
            'idempotency_key' => $idem !== '' ? $idem : null,
            'external_ref' => (string) ($input['external_ref'] ?? ''),
            'failure_reason' => '',
            'refunded_amount' => 0,
            'note' => (string) ($input['note'] ?? ''),
        ];
        try {
            $result = $this->repository->createPayment($payload);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('支付单写入失败');
        }
        $event = $result['created']
            ? $this->appendEvent($result['payment_no'], 'created', '', 'created', '支付单已创建', (string) ($input['actor'] ?? 'system'))
            : null;
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'payment' => $this->decorate($result['row']),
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
            return self::failure(ProcurementException::unavailable('支付单创建失败'));
        }
    }

    /**
     * 状态流转：authorize / capture / refund / cancel / fail。
     *
     * @param array{actor?:string,external_ref?:string,failure_reason?:string,refund_amount?:float} $context
     * @return array<string,mixed>
     */
    public function transition(string $paymentNo, string $action, array $context = []): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('支付仓储不可用');
        }
        $action = strtolower(trim($action));
        if (!isset(self::ACTIONS[$action])) {
            throw ProcurementException::invalid('未知操作：' . $action);
        }
        $current = $this->findOrFail($paymentNo);
        $target = self::ACTIONS[$action]['target'];
        $from = (string) $current['status'];
        $allowed = self::TRANSITIONS[$from] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw ProcurementException::conflict('状态 ' . self::label($from) . ' 不允许执行「' . self::ACTIONS[$action]['label'] . '」');
        }
        $change = [
            'from_status' => $from,
            'to_status' => $target,
            'stamp' => self::ACTIONS[$action]['stamp'],
            'external_ref' => (string) ($context['external_ref'] ?? ($current['external_ref'] ?? '')),
            'failure_reason' => $target === 'failed' ? (string) ($context['failure_reason'] ?? '渠道返回失败') : '',
        ];
        if ($action === 'refund') {
            $refund = (float) ($context['refund_amount'] ?? 0);
            if ($refund <= 0) {
                $refund = (float) $current['amount'] - (float) ($current['refunded_amount'] ?? 0);
            }
            $cumulative = (float) ($current['refunded_amount'] ?? 0) + $refund;
            if ($refund <= 0 || $cumulative > (float) $current['amount'] + 0.0001) {
                throw ProcurementException::invalid('退款金额必须在 0 与未退金额之间');
            }
            $change['refunded_amount'] = round($cumulative, 2);
            if ($cumulative < (float) $current['amount'] - 0.0001) {
                $change['to_status'] = 'captured';
                $target = 'captured';
            }
        }
        try {
            $updated = $this->repository->updateStatus($paymentNo, $change);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (ProcurementException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw str_contains($e->getMessage(), '冲突')
                ? ProcurementException::conflict($e->getMessage())
                : ProcurementException::unavailable('支付状态更新失败');
        }
        $event = $this->appendEvent(
            $paymentNo,
            self::ACTIONS[$action]['event'],
            $from,
            $target,
            self::ACTIONS[$action]['label'] . '：' . self::label($from) . ' → ' . self::label($target),
            (string) ($context['actor'] ?? 'system'),
            $paymentNo . ':' . $target . ':' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $target,
            'payment' => $this->decorate($updated),
            'event' => $event,
            'available_actions' => self::availableActions($updated),
        ];
    }

    /** @param array<string,mixed> $context @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeTransition(string $paymentNo, string $action, array $context = []): array
    {
        try {
            return self::success($this->transition($paymentNo, $action, $context));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('支付状态流转失败'));
        }
    }

    /**
     * 外部渠道通知（dry-run）：不发任何网络请求，仅返回将发送的内容与目标渠道。
     *
     * @return array{dry_run:bool,sent:bool,channel:string,payment_no:string,event:string,payload:array<string,mixed>,notice:string}
     */
    public function notify(string $paymentNo, string $event = 'paid'): array
    {
        $row = $this->findOrFail($paymentNo);
        $payload = [
            'event' => preg_replace('/[^a-z0-9_]/', '', strtolower($event)) ?: 'paid',
            'payment_no' => (string) $row['payment_no'],
            'status' => (string) $row['status'],
            'amount' => (float) $row['amount'],
            'currency' => (string) $row['currency'],
            'occurred_at' => date('c'),
        ];
        return [
            'dry_run' => true,
            'sent' => false,
            'channel' => (string) $row['channel'],
            'payment_no' => (string) $row['payment_no'],
            'event' => (string) $payload['event'],
            'payload' => $payload,
            'notice' => 'dry-run：未向外部渠道发送任何请求',
        ];
    }

    /**
     * 支付单列表 + 汇总（游标分页，供页面/API 共用）。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoPaymentIntentRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listPayments($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('支付列表不可用');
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
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoPaymentIntentRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('支付列表不可用'));
        }
    }

    /**
     * 支付单详情 + 事件时间线。
     *
     * @return array<string,mixed>
     */
    public function detail(string $paymentNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('支付仓储不可用');
        }
        $row = $this->findOrFail($paymentNo);
        try {
            $events = $this->repository->listEvents($row['payment_no'], null, 20);
        } catch (Throwable) {
            $events = ['items' => [], 'next_cursor' => null, 'limit' => 20];
        }
        return [
            'payment' => $this->decorate($row),
            'events' => $events['items'],
            'event_count' => count($events['items']),
            'next_cursor' => $events['next_cursor'],
            'available_actions' => self::availableActions($row),
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $paymentNo): array
    {
        try {
            return self::success($this->detail($paymentNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('支付详情不可用'));
        }
    }

    /**
     * 支付事件时间线（游标分页）。
     *
     * @return array<string,mixed>
     */
    public function events(string $paymentNo, ?string $cursor = null, int $limit = PdoPaymentIntentRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return ['payment_no' => strtoupper(trim($paymentNo)), 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => $limit, 'source' => 'demo'];
        }
        $row = $this->findOrFail($paymentNo);
        try {
            $page = $this->repository->listEvents($row['payment_no'], $cursor, $limit);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('支付事件不可用');
        }
        return [
            'payment_no' => $row['payment_no'],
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
    public function safeEvents(string $paymentNo, ?string $cursor = null, int $limit = PdoPaymentIntentRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->events($paymentNo, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('支付事件不可用'));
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
            throw ProcurementException::unavailable('支付汇总不可用');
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
            return self::failure(ProcurementException::unavailable('支付汇总不可用'));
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
            $this->demoRow('PAY-20261126-0001', 'SO-20261126-0001', 728.85, 'captured', 'sandbox', 'SBX-20261126-0001', 0.0, $now - 1800),
            $this->demoRow('PAY-20261126-0002', 'SO-20261126-0002', 5440.0, 'authorized', 'wechat', 'WX-20261126-0002', 0.0, $now - 3600),
            $this->demoRow('PAY-20261125-0003', 'SO-20261125-0003', 34200.0, 'refunded', 'alipay', 'ALI-20261125-0003', 34200.0, $now - 86400),
            $this->demoRow('PAY-20261124-0004', 'SO-20261124-0004', 400.0, 'failed', 'sandbox', '', 0.0, $now - 86400 * 2),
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
            $channel = (string) ($filters['channel'] ?? '');
            if ($channel !== '' && $row['channel'] !== $channel) {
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
            'notice' => '演示数据：数据库未配置，展示样例支付单',
            'generated_at' => date('c'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function decorate(array $row): array
    {
        $status = (string) ($row['status'] ?? 'created');
        $actions = self::availableActions($row);
        $row['status_label'] = self::label($status);
        $row['channel_label'] = self::CHANNEL_LABELS[(string) ($row['channel'] ?? 'sandbox')] ?? (string) ($row['channel'] ?? '');
        $row['amount_display'] = '¥' . number_format((float) ($row['amount'] ?? 0), 2);
        $row['refunded_display'] = '¥' . number_format((float) ($row['refunded_amount'] ?? 0), 2);
        $row['detail_url'] = '/buyer/payments?payment_no=' . rawurlencode((string) ($row['payment_no'] ?? ''));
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

    /** @return array<string,string> */
    public static function channelLabels(): array
    {
        return self::CHANNEL_LABELS;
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
            '创建以 payment_no / idempotency_key 幂等：重复创建返回既有支付单，不产生重复行',
            '状态机 created → authorized → captured → refunded，失败/取消为终态',
            '每次流转写 authorized_at/captured_at/failed_at/refunded_at/cancelled_at 并追加幂等事件',
            '退款金额 0<退款≤支付金额；部分退款仍保持 captured 并累计 refunded_amount',
            '外部渠道通知一律 dry-run：不发起任何网络请求，只返回待发送内容供审计',
            '不删除支付单与事件；保留策略 10 年（资金审计），任何 DELETE 需人工确认',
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
            ['key' => 'total', 'label' => '支付单总数', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '全部状态'],
            ['key' => 'captured', 'label' => '已扣款金额', 'value' => '¥' . number_format((float) ($summary['captured_amount'] ?? 0), 2), 'hint' => '扣款+已退款'],
            ['key' => 'refunded', 'label' => '退款金额', 'value' => '¥' . number_format((float) ($summary['refunded_amount'] ?? 0), 2), 'hint' => '累计退款'],
            ['key' => 'open', 'label' => '待完成金额', 'value' => '¥' . number_format((float) ($summary['open_amount'] ?? 0), 2), 'hint' => '已创建+预授权'],
            ['key' => 'failed', 'label' => '失败笔数', 'value' => number_format((int) ($byStatus['failed'] ?? 0)), 'hint' => '失败留痕'],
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
        $byChannel = array_fill_keys(PdoPaymentIntentRepository::CHANNELS, 0);
        $amountTotal = 0.0;
        $capturedAmount = 0.0;
        $refundedAmount = 0.0;
        $openAmount = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            $channel = (string) ($row['channel'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status]++;
            }
            if (array_key_exists($channel, $byChannel)) {
                $byChannel[$channel]++;
            }
            $amount = (float) ($row['amount'] ?? 0);
            $amountTotal += $amount;
            if (in_array($status, ['captured', 'refunded'], true)) {
                $capturedAmount += $amount;
            }
            $refundedAmount += (float) ($row['refunded_amount'] ?? 0);
            if (in_array($status, ['created', 'authorized'], true)) {
                $openAmount += $amount;
            }
        }
        return [
            'total' => count($rows),
            'by_status' => $byStatus,
            'by_channel' => $byChannel,
            'amount_total' => round($amountTotal, 2),
            'captured_amount' => round($capturedAmount, 2),
            'refunded_amount' => round($refundedAmount, 2),
            'open_amount' => round($openAmount, 2),
        ];
    }

    private function appendEvent(string $paymentNo, string $type, string $from, string $to, string $message, string $actor, ?string $dedupeKey = null): array
    {
        if ($this->repository === null) {
            return ['created' => false, 'duplicate' => false, 'row' => []];
        }
        try {
            return $this->repository->appendEvent([
                'payment_no' => $paymentNo,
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
    private function findOrFail(string $paymentNo): array
    {
        $normalized = strtoupper(trim($paymentNo));
        if ($normalized === '') {
            throw ProcurementException::invalid('支付单号不能为空');
        }
        try {
            $row = $this->repository?->findPayment($normalized);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('支付单读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('支付单不存在：' . $normalized);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function demoRow(string $paymentNo, string $orderNo, float $amount, string $status, string $channel, string $externalRef, float $refunded, int $createdTs): array
    {
        $stamps = [
            'authorized_at' => in_array($status, ['authorized', 'captured', 'refunded'], true) ? date('Y-m-d H:i:s', $createdTs + 300) : null,
            'captured_at' => in_array($status, ['captured', 'refunded'], true) ? date('Y-m-d H:i:s', $createdTs + 600) : null,
            'failed_at' => $status === 'failed' ? date('Y-m-d H:i:s', $createdTs + 300) : null,
            'refunded_at' => $status === 'refunded' ? date('Y-m-d H:i:s', $createdTs + 1200) : null,
            'cancelled_at' => $status === 'cancelled' ? date('Y-m-d H:i:s', $createdTs + 300) : null,
        ];
        return [
            'id' => abs(crc32($paymentNo)) % 100000,
            'payment_no' => $paymentNo,
            'order_no' => $orderNo,
            'buyer_id' => 7,
            'channel' => $channel,
            'amount' => $amount,
            'currency' => 'CNY',
            'status' => $status,
            'idempotency_key' => null,
            'external_ref' => $externalRef,
            'failure_reason' => $status === 'failed' ? '渠道返回余额不足（演示）' : '',
            'refunded_amount' => $refunded,
            'note' => '',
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
