<?php
declare(strict_types=1);

/**
 * 复式记账 / 总账（General Ledger）领域类。
 *
 * 设计约束：
 * - 纯数组输入输出，不依赖 Composer、PDO 或全局状态；
 * - 只做账务规则校验、过账、余额汇总与基础报表，不产生数据库写入；
 * - 不是正式财务系统：不处理凭证审批、发票/税务、审计追踪、外币折算、合并报表；
 * - 金额按 precision（默认 2 位）四舍五入，平衡比较使用 1e-9 浮点保护；
 * - 错误以结构化数组返回（code/severity/message/field/line），不抛业务异常。
 *
 * 与 sales_order / payment / settlement 的映射边界见 docs/GENERAL-LEDGER.md。
 */
final class GeneralLedger
{
    public const TYPE_ASSET = 'asset';
    public const TYPE_LIABILITY = 'liability';
    public const TYPE_EQUITY = 'equity';
    public const TYPE_REVENUE = 'revenue';
    public const TYPE_EXPENSE = 'expense';

    public const NORMAL_DEBIT = 'debit';
    public const NORMAL_CREDIT = 'credit';

    public const AUX_CUSTOMER = 'customer';
    public const AUX_SUPPLIER = 'supplier';

    public const SEVERITY_ERROR = 'error';

    public const ERROR_ACCOUNT_UNKNOWN = 'ACCOUNT_UNKNOWN';
    public const ERROR_ENTRY_LINES_REQUIRED = 'ENTRY_LINES_REQUIRED';
    public const ERROR_ENTRY_LINES_INVALID = 'ENTRY_LINES_INVALID';
    public const ERROR_ENTRY_TOO_FEW_LINES = 'ENTRY_TOO_FEW_LINES';
    public const ERROR_ENTRY_PERIOD_INVALID = 'ENTRY_PERIOD_INVALID';
    public const ERROR_ENTRY_DATE_INVALID = 'ENTRY_DATE_INVALID';
    public const ERROR_ENTRY_PERIOD_DATE_MISMATCH = 'ENTRY_PERIOD_DATE_MISMATCH';
    public const ERROR_ENTRY_DATE_OR_PERIOD_REQUIRED = 'ENTRY_DATE_OR_PERIOD_REQUIRED';
    public const ERROR_ENTRY_DUPLICATE_ID = 'ENTRY_DUPLICATE_ID';
    public const ERROR_ENTRY_UNBALANCED = 'ENTRY_UNBALANCED';
    public const ERROR_ENTRY_INVALID = 'ENTRY_INVALID';
    public const ERROR_LINE_INVALID = 'LINE_INVALID';
    public const ERROR_LINE_ACCOUNT_REQUIRED = 'LINE_ACCOUNT_REQUIRED';
    public const ERROR_LINE_AMOUNT_INVALID = 'LINE_AMOUNT_INVALID';
    public const ERROR_LINE_AMOUNT_REQUIRED = 'LINE_AMOUNT_REQUIRED';
    public const ERROR_LINE_BOTH_SIDES = 'LINE_BOTH_SIDES';
    public const ERROR_LINE_ZERO_AMOUNT = 'LINE_ZERO_AMOUNT';
    public const ERROR_LINE_NEGATIVE_AMOUNT = 'LINE_NEGATIVE_AMOUNT';
    public const ERROR_LINE_AMOUNT_TOO_SMALL = 'LINE_AMOUNT_TOO_SMALL';
    public const ERROR_PARTY_REQUIRED = 'PARTY_REQUIRED';
    public const ERROR_PARTY_NOT_APPLICABLE = 'PARTY_NOT_APPLICABLE';
    public const ERROR_PARTY_TYPE_MISMATCH = 'PARTY_TYPE_MISMATCH';
    public const ERROR_PERIOD_INVALID = 'PERIOD_INVALID';
    public const ERROR_PERIOD_RANGE_INVALID = 'PERIOD_RANGE_INVALID';
    public const ERROR_PERIOD_CLOSED = 'PERIOD_CLOSED';
    public const ERROR_PERIOD_ALREADY_CLOSED = 'PERIOD_ALREADY_CLOSED';
    public const ERROR_CLOSE_PERIOD_ORDER = 'CLOSE_PERIOD_ORDER';
    public const ERROR_CLOSE_PENDING_ENTRIES = 'CLOSE_PENDING_ENTRIES';
    public const ERROR_CLOSE_TRIAL_BALANCE_UNBALANCED = 'CLOSE_TRIAL_BALANCE_UNBALANCED';
    public const ERROR_CLOSE_AUX_UNRECONCILED = 'CLOSE_AUX_UNRECONCILED';
    public const ERROR_AUX_TYPE_INVALID = 'AUX_TYPE_INVALID';

    /** 各科目类型的默认余额方向。允许科目表用 normal_balance 覆盖（备抵科目）。 */
    private const TYPE_NORMAL_BALANCE = [
        self::TYPE_ASSET => self::NORMAL_DEBIT,
        self::TYPE_LIABILITY => self::NORMAL_CREDIT,
        self::TYPE_EQUITY => self::NORMAL_CREDIT,
        self::TYPE_REVENUE => self::NORMAL_CREDIT,
        self::TYPE_EXPENSE => self::NORMAL_DEBIT,
    ];

    private const EPSILON = 1e-9;

    /** @var array<string, array{code:string,name:string,type:string,normal_balance:string,aux_type:?string}> */
    private array $accounts = [];

    /** @var list<array<string, mixed>> */
    private array $entries = [];

    /** @var array<string, true> */
    private array $entryIds = [];

    /** @var array<string, true> */
    private array $closedPeriods = [];

    private ?string $lastClosedPeriod = null;
    private int $autoSequence = 0;
    private int $postSequence = 0;
    private readonly int $precision;

    /**
     * @param array<int|string, array<string, mixed>> $accounts 科目表；传空数组使用内置科目表
     * @param array{precision?:int} $options
     */
    public function __construct(array $accounts = [], array $options = [])
    {
        $precision = $options['precision'] ?? 2;
        if (!is_int($precision) || $precision < 0 || $precision > 4) {
            throw new InvalidArgumentException('precision 必须是 0 到 4 的整数');
        }
        $this->precision = $precision;
        $this->accounts = $this->normalizeChart($accounts === [] ? self::defaultChart() : $accounts);
    }

    /**
     * 内置科目表（物料/交易平台最小可用口径）。
     *
     * @return list<array{code:string,name:string,type:string,aux_type?:string}>
     */
    public static function defaultChart(): array
    {
        return [
            ['code' => '1001', 'name' => '库存现金', 'type' => self::TYPE_ASSET],
            ['code' => '1002', 'name' => '银行存款', 'type' => self::TYPE_ASSET],
            ['code' => '1122', 'name' => '应收账款', 'type' => self::TYPE_ASSET, 'aux_type' => self::AUX_CUSTOMER],
            ['code' => '1221', 'name' => '其他应收款', 'type' => self::TYPE_ASSET],
            ['code' => '1403', 'name' => '原材料', 'type' => self::TYPE_ASSET],
            ['code' => '1405', 'name' => '库存商品', 'type' => self::TYPE_ASSET],
            ['code' => '1601', 'name' => '固定资产', 'type' => self::TYPE_ASSET],
            ['code' => '2202', 'name' => '应付账款', 'type' => self::TYPE_LIABILITY, 'aux_type' => self::AUX_SUPPLIER],
            ['code' => '2203', 'name' => '预收账款', 'type' => self::TYPE_LIABILITY, 'aux_type' => self::AUX_CUSTOMER],
            ['code' => '2211', 'name' => '应付职工薪酬', 'type' => self::TYPE_LIABILITY],
            ['code' => '2221', 'name' => '应交税费', 'type' => self::TYPE_LIABILITY],
            ['code' => '2241', 'name' => '其他应付款', 'type' => self::TYPE_LIABILITY],
            ['code' => '2501', 'name' => '长期借款', 'type' => self::TYPE_LIABILITY],
            ['code' => '4001', 'name' => '实收资本', 'type' => self::TYPE_EQUITY],
            ['code' => '4002', 'name' => '资本公积', 'type' => self::TYPE_EQUITY],
            ['code' => '4103', 'name' => '本年利润', 'type' => self::TYPE_EQUITY],
            ['code' => '4104', 'name' => '利润分配', 'type' => self::TYPE_EQUITY],
            ['code' => '6001', 'name' => '主营业务收入', 'type' => self::TYPE_REVENUE],
            ['code' => '6051', 'name' => '其他业务收入', 'type' => self::TYPE_REVENUE],
            ['code' => '6401', 'name' => '主营业务成本', 'type' => self::TYPE_EXPENSE],
            ['code' => '6403', 'name' => '税金及附加', 'type' => self::TYPE_EXPENSE],
            ['code' => '6601', 'name' => '销售费用', 'type' => self::TYPE_EXPENSE],
            ['code' => '6602', 'name' => '管理费用', 'type' => self::TYPE_EXPENSE],
            ['code' => '6603', 'name' => '财务费用', 'type' => self::TYPE_EXPENSE],
        ];
    }

    public function precision(): int
    {
        return $this->precision;
    }

    /** @return list<array{code:string,name:string,type:string,normal_balance:string,aux_type:?string}> */
    public function chart(): array
    {
        return array_values($this->accounts);
    }

    /** @return array{code:string,name:string,type:string,normal_balance:string,aux_type:?string}|null */
    public function account(string $code): ?array
    {
        return $this->accounts[trim($code)] ?? null;
    }

    public function entryCount(): int
    {
        return count($this->entries);
    }

    /**
     * 已过账分录（可按期间过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function postedEntries(?string $period = null): array
    {
        if ($period === null) {
            return $this->entries;
        }
        $out = [];
        foreach ($this->entries as $entry) {
            if ($entry['period'] === $period) {
                $out[] = $entry;
            }
        }

        return $out;
    }

    /**
     * 校验一张分录，不改动账套状态。
     *
     * @param array<string, mixed> $entry
     * @return array{
     *   ok:bool,
     *   entry:array<string, mixed>,
     *   totals:array{debit:float,credit:float,difference:float},
     *   errors:list<array{code:string,severity:string,message:string,field:?string,line:?int}>
     * }
     */
    public function validateEntry(array $entry): array
    {
        $errors = [];

        $id = $this->text($entry['id'] ?? $entry['entry_id'] ?? '');
        if ($id !== '' && isset($this->entryIds[$id])) {
            $errors[] = $this->error(
                self::ERROR_ENTRY_DUPLICATE_ID,
                sprintf('分录编号 %s 已过账，不能重复使用', $id),
                'id'
            );
        }

        $date = $this->text($entry['date'] ?? $entry['entry_date'] ?? '');
        $periodCandidate = $this->text($entry['period'] ?? $entry['accounting_period'] ?? '');
        $datePeriod = null;
        if ($date !== '') {
            $datePeriod = $this->periodOfDate($date);
            if ($datePeriod === null) {
                $errors[] = $this->error(
                    self::ERROR_ENTRY_DATE_INVALID,
                    sprintf('分录日期 %s 不是合法的 YYYY-MM-DD 日期', $date),
                    'date'
                );
            }
        }

        $period = '';
        if ($periodCandidate !== '') {
            if (!$this->isValidPeriod($periodCandidate)) {
                $errors[] = $this->error(
                    self::ERROR_ENTRY_PERIOD_INVALID,
                    sprintf('会计期间 %s 不是合法的 YYYY-MM', $periodCandidate),
                    'period'
                );
            } else {
                $period = $periodCandidate;
                if ($datePeriod !== null && $datePeriod !== $periodCandidate) {
                    $errors[] = $this->error(
                        self::ERROR_ENTRY_PERIOD_DATE_MISMATCH,
                        sprintf('分录日期 %s 属于期间 %s，与指定期间 %s 不一致', $date, $datePeriod, $periodCandidate),
                        'period'
                    );
                }
            }
        } elseif ($datePeriod !== null) {
            $period = $datePeriod;
        } elseif ($date === '') {
            $errors[] = $this->error(
                self::ERROR_ENTRY_DATE_OR_PERIOD_REQUIRED,
                '分录至少需要 date 或 period 之一',
                'period'
            );
        }

        if ($period !== '' && isset($this->closedPeriods[$period])) {
            $errors[] = $this->error(
                self::ERROR_PERIOD_CLOSED,
                sprintf('会计期间 %s 已关账，不能过账', $period),
                'period'
            );
        }

        $linesInput = $entry['lines'] ?? null;
        if (!is_array($linesInput)) {
            $errors[] = $this->error(self::ERROR_ENTRY_LINES_REQUIRED, '分录缺少 lines 数组', 'lines');
            $linesInput = [];
        } elseif (!array_is_list($linesInput)) {
            $errors[] = $this->error(self::ERROR_ENTRY_LINES_INVALID, 'lines 必须是 list 数组', 'lines');
            $linesInput = [];
        } elseif (count($linesInput) < 2) {
            $errors[] = $this->error(self::ERROR_ENTRY_TOO_FEW_LINES, '复式分录至少需要两条明细', 'lines');
        }

        $lines = [];
        $debitTotal = 0.0;
        $creditTotal = 0.0;
        foreach ($linesInput as $index => $rawLine) {
            $lineNo = (int) $index + 1;
            if (!is_array($rawLine)) {
                $errors[] = $this->error(self::ERROR_LINE_INVALID, '分录明细必须是数组', 'lines', $lineNo);
                continue;
            }
            $fieldPrefix = 'lines.' . $lineNo . '.';
            $code = $this->text($rawLine['account'] ?? $rawLine['account_code'] ?? '');
            $account = $code === '' ? null : ($this->accounts[$code] ?? null);
            if ($code === '') {
                $errors[] = $this->error(self::ERROR_LINE_ACCOUNT_REQUIRED, '明细缺少会计科目编码', $fieldPrefix . 'account', $lineNo);
            } elseif ($account === null) {
                $errors[] = $this->error(
                    self::ERROR_ACCOUNT_UNKNOWN,
                    sprintf('会计科目 %s 不在科目表中', $code),
                    $fieldPrefix . 'account',
                    $lineNo
                );
            }

            $hasDebit = array_key_exists('debit', $rawLine);
            $hasCredit = array_key_exists('credit', $rawLine);
            $amountInvalid = false;
            $rawDebit = 0.0;
            $rawCredit = 0.0;
            if ($hasDebit) {
                $parsed = $this->parseAmount($rawLine['debit']);
                if ($parsed === null) {
                    $amountInvalid = true;
                    $errors[] = $this->error(self::ERROR_LINE_AMOUNT_INVALID, 'debit 金额必须是有限数字', $fieldPrefix . 'debit', $lineNo);
                } else {
                    $rawDebit = $parsed;
                }
            }
            if ($hasCredit) {
                $parsed = $this->parseAmount($rawLine['credit']);
                if ($parsed === null) {
                    $amountInvalid = true;
                    $errors[] = $this->error(self::ERROR_LINE_AMOUNT_INVALID, 'credit 金额必须是有限数字', $fieldPrefix . 'credit', $lineNo);
                } else {
                    $rawCredit = $parsed;
                }
            }

            if ($rawDebit < 0.0 || $rawCredit < 0.0) {
                $errors[] = $this->error(self::ERROR_LINE_NEGATIVE_AMOUNT, '明细金额不能为负数', $fieldPrefix . 'amount', $lineNo);
                $rawDebit = max(0.0, $rawDebit);
                $rawCredit = max(0.0, $rawCredit);
            }

            $debit = $this->roundAmount($rawDebit);
            $credit = $this->roundAmount($rawCredit);
            if ($rawDebit > 0.0 && $debit <= 0.0) {
                $errors[] = $this->error(
                    self::ERROR_LINE_AMOUNT_TOO_SMALL,
                    sprintf('debit 金额 %s 小于最小精度', $this->formatAmount($rawDebit)),
                    $fieldPrefix . 'debit',
                    $lineNo
                );
            }
            if ($rawCredit > 0.0 && $credit <= 0.0) {
                $errors[] = $this->error(
                    self::ERROR_LINE_AMOUNT_TOO_SMALL,
                    sprintf('credit 金额 %s 小于最小精度', $this->formatAmount($rawCredit)),
                    $fieldPrefix . 'credit',
                    $lineNo
                );
            }

            if ($debit > 0.0 && $credit > 0.0) {
                $errors[] = $this->error(self::ERROR_LINE_BOTH_SIDES, '单条明细不能同时有借方和贷方金额', $fieldPrefix . 'amount', $lineNo);
            } elseif (!$amountInvalid && $debit === 0.0 && $credit === 0.0) {
                if (!$hasDebit && !$hasCredit) {
                    $errors[] = $this->error(self::ERROR_LINE_AMOUNT_REQUIRED, '明细需要 debit 或 credit', $fieldPrefix . 'amount', $lineNo);
                } else {
                    $errors[] = $this->error(self::ERROR_LINE_ZERO_AMOUNT, '明细金额不能为 0', $fieldPrefix . 'amount', $lineNo);
                }
            }

            $party = '';
            $auxType = $account['aux_type'] ?? null;
            if ($account !== null) {
                $party = $this->text($rawLine['party'] ?? $rawLine['party_id'] ?? '');
                if ($party === '' && $auxType === self::AUX_CUSTOMER) {
                    $party = $this->text($rawLine['customer_id'] ?? $rawLine['customer'] ?? '');
                }
                if ($party === '' && $auxType === self::AUX_SUPPLIER) {
                    $party = $this->text($rawLine['supplier_id'] ?? $rawLine['supplier'] ?? '');
                }
                $explicitPartyType = strtolower($this->text($rawLine['party_type'] ?? ''));
                if ($party === '') {
                    if ($auxType !== null) {
                        $errors[] = $this->error(
                            self::ERROR_PARTY_REQUIRED,
                            sprintf('科目 %s 需要%s辅助核算对象', $account['code'], $auxType === self::AUX_CUSTOMER ? '客户' : '供应商'),
                            $fieldPrefix . 'party',
                            $lineNo
                        );
                    }
                } elseif ($auxType === null) {
                    $errors[] = $this->error(
                        self::ERROR_PARTY_NOT_APPLICABLE,
                        sprintf('科目 %s 未启用辅助核算，不能指定 party', $account['code']),
                        $fieldPrefix . 'party',
                        $lineNo
                    );
                } elseif ($explicitPartyType !== '' && $explicitPartyType !== $auxType) {
                    $errors[] = $this->error(
                        self::ERROR_PARTY_TYPE_MISMATCH,
                        sprintf('party_type=%s 与科目 %s 的辅助核算类型 %s 不一致', $explicitPartyType, $account['code'], $auxType),
                        $fieldPrefix . 'party_type',
                        $lineNo
                    );
                }
            }

            $lines[] = [
                'account' => $code,
                'account_name' => $account['name'] ?? '',
                'type' => $account['type'] ?? '',
                'normal_balance' => $account['normal_balance'] ?? '',
                'aux_type' => $auxType,
                'party' => $party,
                'debit' => $debit,
                'credit' => $credit,
                'memo' => $this->text($rawLine['memo'] ?? $rawLine['description'] ?? ''),
            ];
            $debitTotal += $debit;
            $creditTotal += $credit;
        }

        $debitTotal = $this->roundAmount($debitTotal);
        $creditTotal = $this->roundAmount($creditTotal);
        $difference = $this->roundAmount($debitTotal - $creditTotal);
        if (!$this->nearlyZero($difference)) {
            $errors[] = $this->error(
                self::ERROR_ENTRY_UNBALANCED,
                sprintf('借贷不平衡：借方 %s，贷方 %s，差额 %s', $this->formatAmount($debitTotal), $this->formatAmount($creditTotal), $this->formatAmount($difference)),
                'lines'
            );
        }

        $normalized = [
            'id' => $id,
            'date' => $date !== '' ? $date : null,
            'period' => $period,
            'memo' => $this->text($entry['memo'] ?? $entry['description'] ?? ''),
            'ref' => $this->text($entry['ref'] ?? $entry['reference'] ?? $entry['source_ref'] ?? ''),
            'lines' => $lines,
            'debit' => $debitTotal,
            'credit' => $creditTotal,
        ];

        return [
            'ok' => $errors === [],
            'entry' => $normalized,
            'totals' => [
                'debit' => $debitTotal,
                'credit' => $creditTotal,
                'difference' => $difference,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * 过账：校验通过后写入账套；失败时不产生任何状态变更。
     *
     * @param array<string, mixed> $entry
     * @return array{
     *   ok:bool,
     *   posted:bool,
     *   entry:array<string, mixed>|null,
     *   errors:list<array<string, mixed>>
     * }
     */
    public function post(array $entry): array
    {
        $validation = $this->validateEntry($entry);
        if (!$validation['ok']) {
            return [
                'ok' => false,
                'posted' => false,
                'entry' => null,
                'errors' => $validation['errors'],
            ];
        }

        $normalized = $validation['entry'];
        if ($normalized['id'] === '') {
            $normalized['id'] = $this->nextEntryId();
        }
        $normalized['seq'] = ++$this->postSequence;
        $this->entries[] = $normalized;
        $this->entryIds[$normalized['id']] = true;

        return [
            'ok' => true,
            'posted' => true,
            'entry' => $normalized,
            'errors' => [],
        ];
    }

    /**
     * 批量过账：逐条校验，单条失败不阻塞其他合法分录。
     *
     * @param list<array<string, mixed>> $entries
     * @return array{
     *   ok:bool,
     *   posted:int,
     *   rejected:int,
     *   results:list<array<string, mixed>>,
     *   errors:list<array<string, mixed>>
     * }
     */
    public function postAll(array $entries): array
    {
        $results = [];
        $errors = [];
        $posted = 0;
        $rejected = 0;
        foreach (array_values($entries) as $index => $entry) {
            if (!is_array($entry)) {
                $result = [
                    'ok' => false,
                    'posted' => false,
                    'entry' => null,
                    'errors' => [$this->error(self::ERROR_ENTRY_INVALID, '分录必须是数组', 'entries.' . $index)],
                ];
            } else {
                $result = $this->post($entry);
            }
            $result['index'] = $index;
            if ($result['ok']) {
                $posted++;
            } else {
                $rejected++;
                foreach ($result['errors'] as $error) {
                    $error['entry_index'] = $index;
                    $errors[] = $error;
                }
            }
            $results[] = $result;
        }

        return [
            'ok' => $rejected === 0,
            'posted' => $posted,
            'rejected' => $rejected,
            'results' => $results,
            'errors' => $errors,
        ];
    }

    /**
     * 试算平衡表：截至某期间的累计发生额与期末余额。
     *
     * @return array<string, mixed>
     */
    public function trialBalance(?string $asOfPeriod = null): array
    {
        if ($asOfPeriod !== null && !$this->isValidPeriod($asOfPeriod)) {
            return [
                'ok' => false,
                'as_of' => $asOfPeriod,
                'rows' => [],
                'totals' => $this->emptyTrialTotals(false),
                'balanced' => false,
                'errors' => [$this->error(self::ERROR_PERIOD_INVALID, sprintf('会计期间 %s 不是合法的 YYYY-MM', $asOfPeriod), 'as_of')],
            ];
        }

        $stats = [];
        foreach ($this->entries as $entry) {
            if ($asOfPeriod !== null && $entry['period'] > $asOfPeriod) {
                continue;
            }
            foreach ($entry['lines'] as $line) {
                $code = $line['account'];
                if (!isset($stats[$code])) {
                    $stats[$code] = ['debit' => 0.0, 'credit' => 0.0];
                }
                $stats[$code]['debit'] += $line['debit'];
                $stats[$code]['credit'] += $line['credit'];
            }
        }
        ksort($stats, SORT_STRING);

        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $totalDebitBalance = 0.0;
        $totalCreditBalance = 0.0;
        foreach ($stats as $code => $stat) {
            $account = $this->accounts[$code] ?? null;
            if ($account === null) {
                continue;
            }
            $debit = $this->roundAmount($stat['debit']);
            $credit = $this->roundAmount($stat['credit']);
            $balance = $this->roundAmount($debit - $credit);
            $normalAmount = $this->naturalAmount($balance, $account['normal_balance']);
            $debitBalance = $this->roundAmount(max($balance, 0.0));
            $creditBalance = $this->roundAmount(max(-$balance, 0.0));
            $rows[] = [
                'code' => (string) $code,
                'name' => $account['name'],
                'type' => $account['type'],
                'normal_balance' => $account['normal_balance'],
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
                'normal_amount' => $normalAmount,
                'debit_balance' => $debitBalance,
                'credit_balance' => $creditBalance,
            ];
            $totalDebit += $debit;
            $totalCredit += $credit;
            $totalDebitBalance += $debitBalance;
            $totalCreditBalance += $creditBalance;
        }

        $totalDebit = $this->roundAmount($totalDebit);
        $totalCredit = $this->roundAmount($totalCredit);
        $totalDebitBalance = $this->roundAmount($totalDebitBalance);
        $totalCreditBalance = $this->roundAmount($totalCreditBalance);
        $difference = $this->roundAmount($totalDebit - $totalCredit);
        $balanced = $this->nearlyZero($difference)
            && $this->nearlyZero($this->roundAmount($totalDebitBalance - $totalCreditBalance));

        return [
            'ok' => true,
            'as_of' => $asOfPeriod,
            'rows' => $rows,
            'totals' => [
                'debit' => $totalDebit,
                'credit' => $totalCredit,
                'debit_balance' => $totalDebitBalance,
                'credit_balance' => $totalCreditBalance,
                'difference' => $difference,
                'balanced' => $balanced,
            ],
            'balanced' => $balanced,
            'errors' => [],
        ];
    }

    /**
     * 单个科目余额（可选按辅助核算对象过滤）。
     *
     * @return array<string, mixed>
     */
    public function accountBalance(string $code, ?string $asOfPeriod = null, ?string $party = null): array
    {
        $account = $this->account($code);
        if ($account === null) {
            return [
                'ok' => false,
                'account' => null,
                'as_of' => $asOfPeriod,
                'party' => $party,
                'debit' => 0.0,
                'credit' => 0.0,
                'balance' => 0.0,
                'normal_amount' => 0.0,
                'side' => null,
                'errors' => [$this->error(self::ERROR_ACCOUNT_UNKNOWN, sprintf('会计科目 %s 不在科目表中', trim($code)), 'code')],
            ];
        }
        if ($asOfPeriod !== null && !$this->isValidPeriod($asOfPeriod)) {
            return [
                'ok' => false,
                'account' => $account,
                'as_of' => $asOfPeriod,
                'party' => $party,
                'debit' => 0.0,
                'credit' => 0.0,
                'balance' => 0.0,
                'normal_amount' => 0.0,
                'side' => null,
                'errors' => [$this->error(self::ERROR_PERIOD_INVALID, sprintf('会计期间 %s 不是合法的 YYYY-MM', $asOfPeriod), 'as_of')],
            ];
        }

        $partyFilter = $party === null ? null : trim($party);
        if ($partyFilter === '') {
            $partyFilter = null;
        }
        if ($partyFilter !== null && $account['aux_type'] === null) {
            return [
                'ok' => false,
                'account' => $account,
                'as_of' => $asOfPeriod,
                'party' => $partyFilter,
                'debit' => 0.0,
                'credit' => 0.0,
                'balance' => 0.0,
                'normal_amount' => 0.0,
                'side' => null,
                'errors' => [$this->error(self::ERROR_PARTY_NOT_APPLICABLE, sprintf('科目 %s 未启用辅助核算，不能按 party 过滤', $account['code']), 'party')],
            ];
        }

        $debit = 0.0;
        $credit = 0.0;
        foreach ($this->entries as $entry) {
            if ($asOfPeriod !== null && $entry['period'] > $asOfPeriod) {
                continue;
            }
            foreach ($entry['lines'] as $line) {
                if ($line['account'] !== $account['code']) {
                    continue;
                }
                if ($partyFilter !== null && $line['party'] !== $partyFilter) {
                    continue;
                }
                $debit += $line['debit'];
                $credit += $line['credit'];
            }
        }

        $debit = $this->roundAmount($debit);
        $credit = $this->roundAmount($credit);
        $balance = $this->roundAmount($debit - $credit);

        return [
            'ok' => true,
            'account' => $account,
            'as_of' => $asOfPeriod,
            'party' => $partyFilter,
            'debit' => $debit,
            'credit' => $credit,
            'balance' => $balance,
            'normal_amount' => $this->naturalAmount($balance, $account['normal_balance']),
            'side' => $this->sideOf($balance),
            'errors' => [],
        ];
    }

    /**
     * 利润表：指定期间（含首尾）的收入、费用与净利润。
     *
     * @return array<string, mixed>
     */
    public function profitAndLoss(string $fromPeriod, ?string $toPeriod = null): array
    {
        $to = $toPeriod ?? $fromPeriod;
        $errors = [];
        if (!$this->isValidPeriod($fromPeriod)) {
            $errors[] = $this->error(self::ERROR_PERIOD_INVALID, sprintf('会计期间 %s 不是合法的 YYYY-MM', $fromPeriod), 'from');
        }
        if (!$this->isValidPeriod($to)) {
            $errors[] = $this->error(self::ERROR_PERIOD_INVALID, sprintf('会计期间 %s 不是合法的 YYYY-MM', $to), 'to');
        }
        if ($errors === [] && $fromPeriod > $to) {
            $errors[] = $this->error(self::ERROR_PERIOD_RANGE_INVALID, sprintf('起始期间 %s 晚于结束期间 %s', $fromPeriod, $to), 'from');
        }
        if ($errors !== []) {
            return [
                'ok' => false,
                'period' => $this->periodLabel($fromPeriod, $to),
                'from' => $fromPeriod,
                'to' => $to,
                'revenue' => [],
                'expenses' => [],
                'totals' => ['revenue' => 0.0, 'expense' => 0.0, 'net_income' => 0.0],
                'errors' => $errors,
            ];
        }

        $stats = [];
        foreach ($this->entries as $entry) {
            if ($entry['period'] < $fromPeriod || $entry['period'] > $to) {
                continue;
            }
            foreach ($entry['lines'] as $line) {
                if ($line['type'] !== self::TYPE_REVENUE && $line['type'] !== self::TYPE_EXPENSE) {
                    continue;
                }
                $code = $line['account'];
                if (!isset($stats[$code])) {
                    $stats[$code] = ['debit' => 0.0, 'credit' => 0.0];
                }
                $stats[$code]['debit'] += $line['debit'];
                $stats[$code]['credit'] += $line['credit'];
            }
        }
        ksort($stats, SORT_STRING);

        $revenue = [];
        $expenses = [];
        $revenueTotal = 0.0;
        $expenseTotal = 0.0;
        foreach ($stats as $code => $stat) {
            $account = $this->accounts[$code] ?? null;
            if ($account === null) {
                continue;
            }
            $debit = $this->roundAmount($stat['debit']);
            $credit = $this->roundAmount($stat['credit']);
            $balance = $this->roundAmount($debit - $credit);
            $amount = $this->naturalAmount($balance, $account['normal_balance']);
            $row = [
                'code' => (string) $code,
                'name' => $account['name'],
                'type' => $account['type'],
                'normal_balance' => $account['normal_balance'],
                'debit' => $debit,
                'credit' => $credit,
                'amount' => $amount,
            ];
            if ($account['type'] === self::TYPE_REVENUE) {
                $revenue[] = $row;
                $revenueTotal += $amount;
            } else {
                $expenses[] = $row;
                $expenseTotal += $amount;
            }
        }

        $revenueTotal = $this->roundAmount($revenueTotal);
        $expenseTotal = $this->roundAmount($expenseTotal);

        return [
            'ok' => true,
            'period' => $this->periodLabel($fromPeriod, $to),
            'from' => $fromPeriod,
            'to' => $to,
            'revenue' => $revenue,
            'expenses' => $expenses,
            'totals' => [
                'revenue' => $revenueTotal,
                'expense' => $expenseTotal,
                'net_income' => $this->roundAmount($revenueTotal - $expenseTotal),
            ],
            'errors' => [],
        ];
    }

    /**
     * 资产负债表：截至某期间的资产、负债、权益。
     *
     * 未结转损益以合成权益行（3999 本期未结转损益）计入，金额为账套累计
     * 收入减费用；若业务方已手工把损益结转到 4103/4104，则该行为 0。
     *
     * @return array<string, mixed>
     */
    public function balanceSheet(string $asOfPeriod): array
    {
        $errors = [];
        if (!$this->isValidPeriod($asOfPeriod)) {
            $errors[] = $this->error(self::ERROR_PERIOD_INVALID, sprintf('会计期间 %s 不是合法的 YYYY-MM', $asOfPeriod), 'as_of');
        }
        if ($errors !== []) {
            return [
                'ok' => false,
                'as_of' => $asOfPeriod,
                'assets' => [],
                'liabilities' => [],
                'equity' => [],
                'current_earnings' => 0.0,
                'totals' => [
                    'assets' => 0.0,
                    'liabilities' => 0.0,
                    'equity' => 0.0,
                    'liabilities_and_equity' => 0.0,
                    'difference' => 0.0,
                    'balanced' => false,
                ],
                'balanced' => false,
                'errors' => $errors,
            ];
        }

        $stats = [];
        $currentEarnings = 0.0;
        foreach ($this->entries as $entry) {
            if ($entry['period'] > $asOfPeriod) {
                continue;
            }
            foreach ($entry['lines'] as $line) {
                $type = $line['type'];
                if ($type === self::TYPE_ASSET || $type === self::TYPE_LIABILITY || $type === self::TYPE_EQUITY) {
                    $code = $line['account'];
                    if (!isset($stats[$code])) {
                        $stats[$code] = ['debit' => 0.0, 'credit' => 0.0];
                    }
                    $stats[$code]['debit'] += $line['debit'];
                    $stats[$code]['credit'] += $line['credit'];
                } elseif ($type === self::TYPE_REVENUE || $type === self::TYPE_EXPENSE) {
                    $lineBalance = $this->roundAmount($line['debit'] - $line['credit']);
                    $amount = $this->naturalAmount($lineBalance, $line['normal_balance']);
                    if ($type === self::TYPE_REVENUE) {
                        $currentEarnings += $amount;
                    } else {
                        $currentEarnings -= $amount;
                    }
                }
            }
        }
        ksort($stats, SORT_STRING);

        $assets = [];
        $liabilities = [];
        $equity = [];
        $assetTotal = 0.0;
        $liabilityTotal = 0.0;
        $equityTotal = 0.0;
        foreach ($stats as $code => $stat) {
            $account = $this->accounts[$code] ?? null;
            if ($account === null) {
                continue;
            }
            $debit = $this->roundAmount($stat['debit']);
            $credit = $this->roundAmount($stat['credit']);
            $balance = $this->roundAmount($debit - $credit);
            $amount = $this->naturalAmount($balance, $account['normal_balance']);
            $row = [
                'code' => (string) $code,
                'name' => $account['name'],
                'type' => $account['type'],
                'normal_balance' => $account['normal_balance'],
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
                'amount' => $amount,
                'synthetic' => false,
            ];
            if ($account['type'] === self::TYPE_ASSET) {
                $assets[] = $row;
                $assetTotal += $amount;
            } elseif ($account['type'] === self::TYPE_LIABILITY) {
                $liabilities[] = $row;
                $liabilityTotal += $amount;
            } else {
                $equity[] = $row;
                $equityTotal += $amount;
            }
        }

        $currentEarnings = $this->roundAmount($currentEarnings);
        $equity[] = [
            'code' => '3999',
            'name' => '本期未结转损益',
            'type' => self::TYPE_EQUITY,
            'normal_balance' => self::NORMAL_CREDIT,
            'debit' => 0.0,
            'credit' => 0.0,
            'balance' => 0.0,
            'amount' => $currentEarnings,
            'synthetic' => true,
        ];
        $equityTotal = $this->roundAmount($equityTotal + $currentEarnings);
        $assetTotal = $this->roundAmount($assetTotal);
        $liabilityTotal = $this->roundAmount($liabilityTotal);
        $liabilitiesAndEquity = $this->roundAmount($liabilityTotal + $equityTotal);
        $difference = $this->roundAmount($assetTotal - $liabilitiesAndEquity);
        $balanced = $this->nearlyZero($difference);

        return [
            'ok' => true,
            'as_of' => $asOfPeriod,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'current_earnings' => $currentEarnings,
            'totals' => [
                'assets' => $assetTotal,
                'liabilities' => $liabilityTotal,
                'equity' => $equityTotal,
                'liabilities_and_equity' => $liabilitiesAndEquity,
                'difference' => $difference,
                'balanced' => $balanced,
            ],
            'balanced' => $balanced,
            'errors' => [],
        ];
    }

    /**
     * 辅助核算余额：customer（按客户）或 supplier（按供应商）。
     *
     * 同时给出控制科目余额与辅助明细余额的勾稽结果。正常过账时辅助科目
     * 必须带 party，因此 difference 应为 0；unassigned 用于防御性核对。
     *
     * @return array<string, mixed>
     */
    public function auxiliaryBalances(string $auxType, ?string $asOfPeriod = null): array
    {
        return $this->auxiliaryReport($auxType, $asOfPeriod, null);
    }

    /** @return array<string, mixed> */
    public function accountsReceivable(?string $asOfPeriod = null): array
    {
        return $this->auxiliaryReport(self::AUX_CUSTOMER, $asOfPeriod, self::TYPE_ASSET);
    }

    /** @return array<string, mixed> */
    public function accountsPayable(?string $asOfPeriod = null): array
    {
        return $this->auxiliaryReport(self::AUX_SUPPLIER, $asOfPeriod, self::TYPE_LIABILITY);
    }

    public function isPeriodClosed(string $period): bool
    {
        return isset($this->closedPeriods[trim($period)]);
    }

    /** @return list<string> */
    public function closedPeriods(): array
    {
        $periods = array_keys($this->closedPeriods);
        sort($periods);

        return $periods;
    }

    /**
     * 期间关账：要求期间合法、未关账、按时间顺序，且无待过账分录、
     * 试算平衡、辅助核算勾稽一致。任何一项不满足即拒绝并返回结构化错误。
     *
     * @param array{pending_entries?:list<array<string, mixed>>,closed_at?:string,closed_by?:string} $options
     * @return array<string, mixed>
     */
    public function closePeriod(string $period, array $options = []): array
    {
        $period = trim($period);
        if (!$this->isValidPeriod($period)) {
            return [
                'ok' => false,
                'period' => $period,
                'closed' => false,
                'errors' => [$this->error(self::ERROR_PERIOD_INVALID, sprintf('会计期间 %s 不是合法的 YYYY-MM', $period), 'period')],
            ];
        }
        if (isset($this->closedPeriods[$period])) {
            return [
                'ok' => false,
                'period' => $period,
                'closed' => false,
                'errors' => [$this->error(self::ERROR_PERIOD_ALREADY_CLOSED, sprintf('会计期间 %s 已经关账', $period), 'period')],
            ];
        }
        if ($this->lastClosedPeriod !== null && $period < $this->lastClosedPeriod) {
            return [
                'ok' => false,
                'period' => $period,
                'closed' => false,
                'errors' => [$this->error(self::ERROR_CLOSE_PERIOD_ORDER, sprintf('已关账至 %s，不能再关闭更早的期间 %s', $this->lastClosedPeriod, $period), 'period')],
            ];
        }

        $errors = [];
        $pending = $options['pending_entries'] ?? [];
        if (!is_array($pending) || !array_is_list($pending)) {
            $errors[] = $this->error(self::ERROR_CLOSE_PENDING_ENTRIES, 'pending_entries 必须是 list 数组', 'pending_entries');
            $pending = [];
        }
        $hasPendingInRange = false;
        foreach ($pending as $index => $pendingEntry) {
            if (!is_array($pendingEntry)) {
                $hasPendingInRange = true;
                $errors[] = $this->error(self::ERROR_ENTRY_INVALID, '待过账分录必须是数组', 'pending_entries.' . $index);
                continue;
            }
            $check = $this->validateEntry($pendingEntry);
            $pendingPeriod = $check['entry']['period'];
            if ($pendingPeriod !== '' && $pendingPeriod > $period) {
                continue;
            }
            $hasPendingInRange = true;
            foreach ($check['errors'] as $checkError) {
                $checkError['entry_index'] = $index;
                $errors[] = $checkError;
            }
        }
        if ($hasPendingInRange) {
            $errors[] = $this->error(
                self::ERROR_CLOSE_PENDING_ENTRIES,
                sprintf('会计期间 %s 存在未过账或未平衡的分录，不能关账', $period),
                'pending_entries'
            );
        }

        $trialBalance = $this->trialBalance($period);
        if (!$trialBalance['ok'] || !$trialBalance['balanced']) {
            $errors[] = $this->error(
                self::ERROR_CLOSE_TRIAL_BALANCE_UNBALANCED,
                sprintf('会计期间 %s 试算不平衡，不能关账', $period),
                'trial_balance'
            );
        }

        foreach ([self::AUX_CUSTOMER, self::AUX_SUPPLIER] as $auxType) {
            $auxiliary = $this->auxiliaryBalances($auxType, $period);
            if (!$auxiliary['ok'] || !$auxiliary['reconciled']) {
                $errors[] = $this->error(
                    self::ERROR_CLOSE_AUX_UNRECONCILED,
                    sprintf('会计期间 %s 的 %s 辅助核算与控制科目未勾稽一致，不能关账', $period, $auxType),
                    'auxiliary'
                );
            }
        }

        if ($errors !== []) {
            return [
                'ok' => false,
                'period' => $period,
                'closed' => false,
                'errors' => $errors,
            ];
        }

        $this->closedPeriods[$period] = true;
        $this->lastClosedPeriod = $period;

        $profitAndLoss = $this->profitAndLoss($period);
        $balanceSheet = $this->balanceSheet($period);
        $closedAt = $options['closed_at'] ?? null;
        $closedBy = $options['closed_by'] ?? null;

        return [
            'ok' => true,
            'period' => $period,
            'closed' => true,
            'closed_at' => is_string($closedAt) && $closedAt !== '' ? $closedAt : null,
            'closed_by' => is_string($closedBy) && $closedBy !== '' ? $closedBy : null,
            'trial_balance' => [
                'debit' => $trialBalance['totals']['debit'],
                'credit' => $trialBalance['totals']['credit'],
                'balanced' => true,
            ],
            'profit_and_loss' => [
                'revenue' => $profitAndLoss['totals']['revenue'],
                'expense' => $profitAndLoss['totals']['expense'],
                'net_income' => $profitAndLoss['totals']['net_income'],
            ],
            'balance_sheet' => [
                'assets' => $balanceSheet['totals']['assets'],
                'liabilities' => $balanceSheet['totals']['liabilities'],
                'equity' => $balanceSheet['totals']['equity'],
                'balanced' => $balanceSheet['balanced'],
            ],
            'errors' => [],
        ];
    }

    /**
     * @param array<int|string, array<string, mixed>> $definitions
     * @return array<string, array{code:string,name:string,type:string,normal_balance:string,aux_type:?string}>
     */
    private function normalizeChart(array $definitions): array
    {
        $accounts = [];
        foreach ($definitions as $key => $definition) {
            if (!is_array($definition)) {
                throw new InvalidArgumentException(sprintf('科目表第 %s 项必须是数组', (string) $key));
            }
            $code = $this->text($definition['code'] ?? (is_string($key) ? $key : ''));
            if ($code === '') {
                throw new InvalidArgumentException('科目编码不能为空');
            }
            $name = $this->text($definition['name'] ?? $definition['title'] ?? '');
            if ($name === '') {
                throw new InvalidArgumentException(sprintf('科目 %s 缺少名称', $code));
            }
            $type = strtolower($this->text($definition['type'] ?? $definition['category'] ?? ''));
            if (!isset(self::TYPE_NORMAL_BALANCE[$type])) {
                throw new InvalidArgumentException(sprintf('科目 %s 的类型 %s 非法', $code, $type));
            }
            $normalBalance = strtolower($this->text($definition['normal_balance'] ?? self::TYPE_NORMAL_BALANCE[$type]));
            if ($normalBalance !== self::NORMAL_DEBIT && $normalBalance !== self::NORMAL_CREDIT) {
                throw new InvalidArgumentException(sprintf('科目 %s 的 normal_balance 必须是 debit 或 credit', $code));
            }
            $auxType = strtolower($this->text($definition['aux_type'] ?? $definition['aux'] ?? ''));
            if ($auxType === '') {
                $auxType = null;
            } elseif ($auxType !== self::AUX_CUSTOMER && $auxType !== self::AUX_SUPPLIER) {
                throw new InvalidArgumentException(sprintf('科目 %s 的 aux_type 必须是 customer / supplier / 空', $code));
            }
            if (isset($accounts[$code])) {
                throw new InvalidArgumentException(sprintf('科目编码 %s 重复', $code));
            }
            $accounts[$code] = [
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'normal_balance' => $normalBalance,
                'aux_type' => $auxType,
            ];
        }
        if ($accounts === []) {
            throw new InvalidArgumentException('科目表不能为空');
        }
        ksort($accounts, SORT_STRING);

        return $accounts;
    }

    /**
     * @return array<string, mixed>
     */
    private function auxiliaryReport(string $auxType, ?string $asOfPeriod, ?string $accountTypeFilter): array
    {
        if ($auxType !== self::AUX_CUSTOMER && $auxType !== self::AUX_SUPPLIER) {
            return [
                'ok' => false,
                'aux_type' => $auxType,
                'as_of' => $asOfPeriod,
                'rows' => [],
                'parties' => [],
                'accounts' => [],
                'unassigned' => ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0],
                'totals' => ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0],
                'control' => ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0],
                'difference' => 0.0,
                'reconciled' => false,
                'errors' => [$this->error(self::ERROR_AUX_TYPE_INVALID, sprintf('辅助核算类型 %s 非法，仅支持 customer / supplier', $auxType), 'aux_type')],
            ];
        }
        if ($asOfPeriod !== null && !$this->isValidPeriod($asOfPeriod)) {
            return [
                'ok' => false,
                'aux_type' => $auxType,
                'as_of' => $asOfPeriod,
                'rows' => [],
                'parties' => [],
                'accounts' => [],
                'unassigned' => ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0],
                'totals' => ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0],
                'control' => ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0],
                'difference' => 0.0,
                'reconciled' => false,
                'errors' => [$this->error(self::ERROR_PERIOD_INVALID, sprintf('会计期间 %s 不是合法的 YYYY-MM', $asOfPeriod), 'as_of')],
            ];
        }

        $accountStats = [];
        $accountParty = [];
        $partyStats = [];
        $partyAccounts = [];
        $unassigned = ['debit' => 0.0, 'credit' => 0.0];

        foreach ($this->entries as $entry) {
            if ($asOfPeriod !== null && $entry['period'] > $asOfPeriod) {
                continue;
            }
            foreach ($entry['lines'] as $line) {
                $account = $this->accounts[$line['account']] ?? null;
                if ($account === null || $account['aux_type'] !== $auxType) {
                    continue;
                }
                if ($accountTypeFilter !== null && $account['type'] !== $accountTypeFilter) {
                    continue;
                }
                $code = $account['code'];
                if (!isset($accountStats[$code])) {
                    $accountStats[$code] = ['debit' => 0.0, 'credit' => 0.0];
                }
                $accountStats[$code]['debit'] += $line['debit'];
                $accountStats[$code]['credit'] += $line['credit'];

                $party = $line['party'];
                if ($party === '') {
                    $unassigned['debit'] += $line['debit'];
                    $unassigned['credit'] += $line['credit'];
                    continue;
                }
                if (!isset($accountParty[$code])) {
                    $accountParty[$code] = [];
                }
                if (!isset($accountParty[$code][$party])) {
                    $accountParty[$code][$party] = ['debit' => 0.0, 'credit' => 0.0];
                }
                $accountParty[$code][$party]['debit'] += $line['debit'];
                $accountParty[$code][$party]['credit'] += $line['credit'];

                if (!isset($partyStats[$party])) {
                    $partyStats[$party] = ['debit' => 0.0, 'credit' => 0.0];
                }
                $partyStats[$party]['debit'] += $line['debit'];
                $partyStats[$party]['credit'] += $line['credit'];
                if (!isset($partyAccounts[$party])) {
                    $partyAccounts[$party] = [];
                }
                $partyAccounts[$party][$code] = true;
            }
        }

        ksort($accountStats, SORT_STRING);
        ksort($partyStats, SORT_STRING);

        $rows = [];
        $accounts = [];
        foreach ($accountStats as $code => $stat) {
            $account = $this->accounts[$code] ?? null;
            if ($account === null) {
                continue;
            }
            $debit = $this->roundAmount($stat['debit']);
            $credit = $this->roundAmount($stat['credit']);
            $balance = $this->roundAmount($debit - $credit);
            $parties = [];
            $partyBalance = 0.0;
            $accountParties = $accountParty[$code] ?? [];
            ksort($accountParties, SORT_STRING);
            foreach ($accountParties as $party => $partyStat) {
                $partyDebit = $this->roundAmount($partyStat['debit']);
                $partyCredit = $this->roundAmount($partyStat['credit']);
                $partySignedBalance = $this->roundAmount($partyDebit - $partyCredit);
                $partyBalance += $partySignedBalance;
                $parties[] = [
                    'party' => (string) $party,
                    'debit' => $partyDebit,
                    'credit' => $partyCredit,
                    'balance' => $partySignedBalance,
                    'side' => $this->sideOf($partySignedBalance),
                ];
                $rows[] = [
                    'account' => (string) $code,
                    'account_name' => $account['name'],
                    'party' => (string) $party,
                    'debit' => $partyDebit,
                    'credit' => $partyCredit,
                    'balance' => $partySignedBalance,
                    'side' => $this->sideOf($partySignedBalance),
                ];
            }
            $partyBalance = $this->roundAmount($partyBalance);
            $accountDifference = $this->roundAmount($balance - $partyBalance);
            $accounts[] = [
                'code' => (string) $code,
                'name' => $account['name'],
                'type' => $account['type'],
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
                'party_balance' => $partyBalance,
                'difference' => $accountDifference,
                'reconciled' => $this->nearlyZero($accountDifference),
                'parties' => $parties,
            ];
        }
        usort($rows, static function (array $a, array $b): int {
            return [$a['account'], $a['party']] <=> [$b['account'], $b['party']];
        });

        $parties = [];
        foreach ($partyStats as $party => $stat) {
            $debit = $this->roundAmount($stat['debit']);
            $credit = $this->roundAmount($stat['credit']);
            $balance = $this->roundAmount($debit - $credit);
            $codes = array_keys($partyAccounts[$party] ?? []);
            sort($codes, SORT_STRING);
            $parties[] = [
                'party' => (string) $party,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
                'side' => $this->sideOf($balance),
                'accounts' => array_map(static fn (int|string $code): string => (string) $code, $codes),
            ];
        }

        $controlDebit = 0.0;
        $controlCredit = 0.0;
        foreach ($accountStats as $stat) {
            $controlDebit += $stat['debit'];
            $controlCredit += $stat['credit'];
        }
        $controlDebit = $this->roundAmount($controlDebit);
        $controlCredit = $this->roundAmount($controlCredit);

        $partyDebit = 0.0;
        $partyCredit = 0.0;
        foreach ($partyStats as $stat) {
            $partyDebit += $stat['debit'];
            $partyCredit += $stat['credit'];
        }
        $partyDebit = $this->roundAmount($partyDebit);
        $partyCredit = $this->roundAmount($partyCredit);
        $unassignedDebit = $this->roundAmount($unassigned['debit']);
        $unassignedCredit = $this->roundAmount($unassigned['credit']);

        $controlBalance = $this->roundAmount($controlDebit - $controlCredit);
        $partyBalanceTotal = $this->roundAmount($partyDebit - $partyCredit);
        $difference = $this->roundAmount($controlBalance - $partyBalanceTotal);
        $reconciled = $this->nearlyZero($difference);

        return [
            'ok' => true,
            'aux_type' => $auxType,
            'as_of' => $asOfPeriod,
            'rows' => $rows,
            'parties' => $parties,
            'accounts' => $accounts,
            'unassigned' => [
                'debit' => $unassignedDebit,
                'credit' => $unassignedCredit,
                'balance' => $this->roundAmount($unassignedDebit - $unassignedCredit),
            ],
            'totals' => [
                'debit' => $partyDebit,
                'credit' => $partyCredit,
                'balance' => $partyBalanceTotal,
            ],
            'control' => [
                'debit' => $controlDebit,
                'credit' => $controlCredit,
                'balance' => $controlBalance,
            ],
            'difference' => $difference,
            'reconciled' => $reconciled,
            'errors' => [],
        ];
    }

    private function isValidPeriod(string $period): bool
    {
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $matches) !== 1) {
            return false;
        }
        $year = (int) $matches[1];

        return $year >= 1900 && $year <= 2999;
    }

    private function periodOfDate(string $date): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1) {
            return null;
        }
        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];
        if ($year < 1900 || $year > 2999 || !checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d', $year, $month);
    }

    private function periodLabel(string $from, string $to): string
    {
        return $from === $to ? $from : $from . '..' . $to;
    }

    private function nextEntryId(): string
    {
        do {
            $this->autoSequence++;
            $id = 'JE-' . str_pad((string) $this->autoSequence, 6, '0', STR_PAD_LEFT);
        } while (isset($this->entryIds[$id]));

        return $id;
    }

    private function naturalAmount(float $balance, string $normalBalance): float
    {
        return $this->roundAmount($normalBalance === self::NORMAL_DEBIT ? $balance : -$balance);
    }

    private function sideOf(float $balance): ?string
    {
        if ($balance > self::EPSILON) {
            return self::NORMAL_DEBIT;
        }
        if ($balance < -self::EPSILON) {
            return self::NORMAL_CREDIT;
        }

        return null;
    }

    private function roundAmount(float $value): float
    {
        $rounded = round($value, $this->precision);

        return $rounded === -0.0 ? 0.0 : $rounded;
    }

    private function nearlyZero(float $value): bool
    {
        return abs($value) < self::EPSILON;
    }

    private function formatAmount(float $value): string
    {
        return number_format($value, $this->precision, '.', '');
    }

    private function parseAmount(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            $amount = (float) $value;
        } elseif (is_string($value) && is_numeric(trim($value))) {
            $amount = (float) trim($value);
        } else {
            return null;
        }

        return is_finite($amount) ? $amount : null;
    }

    /** @return array{code:string,severity:string,message:string,field:?string,line:?int} */
    private function error(string $code, string $message, ?string $field = null, ?int $line = null): array
    {
        return [
            'code' => $code,
            'severity' => self::SEVERITY_ERROR,
            'message' => $message,
            'field' => $field,
            'line' => $line,
        ];
    }

    /** @return array{debit:float,credit:float,debit_balance:float,credit_balance:float,difference:float,balanced:bool} */
    private function emptyTrialTotals(bool $balanced): array
    {
        return [
            'debit' => 0.0,
            'credit' => 0.0,
            'debit_balance' => 0.0,
            'credit_balance' => 0.0,
            'difference' => 0.0,
            'balanced' => $balanced,
        ];
    }

    private function text(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return trim((string) $value);
        }

        return '';
    }
}
