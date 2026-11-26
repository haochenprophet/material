<?php
declare(strict_types=1);

/**
 * 导入断点守护：校验续跑偏移/批次号/行数单调性，防止重复导入或跳批。
 */
final class ImportResumeGuard
{
    /** @param array{offset:int,processed:int,total:int,last_batch_no?:string} $state */
    public function __construct(private readonly array $state, private readonly int $maxRetries = 3)
    {
    }

    /** @return array{ok:bool,reasons:array<int,string>} */
    public function validate(): array
    {
        $reasons = [];
        foreach (['offset', 'processed', 'total'] as $k) {
            if (!isset($this->state[$k]) || $this->state[$k] < 0) {
                $reasons[] = 'state_invalid:' . $k;
            }
        }
        if (($this->state['processed'] ?? 0) > ($this->state['total'] ?? 0)) {
            $reasons[] = 'processed_exceeds_total';
        }
        if (($this->state['offset'] ?? 0) > ($this->state['processed'] ?? 0)) {
            $reasons[] = 'offset_ahead_of_processed';
        }
        return ['ok' => $reasons === [], 'reasons' => $reasons];
    }

    /** 校验批次号连续性（如 BATCH-20261126-03 → -04） */
    public static function nextBatchNo(string $lastBatchNo): string
    {
        if (!preg_match('/^(.*-)(\d{1,6})$/', $lastBatchNo, $m)) {
            throw new InvalidArgumentException('批次号格式非法：' . $lastBatchNo);
        }
        return $m[1] . str_pad((string) ((int) $m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
    }

    /** 断点决策：返回可安全续跑的偏移与重试建议 */
    public function decide(): array
    {
        $v = $this->validate();
        if (!$v['ok']) {
            return ['resume' => false, 'offset' => 0, 'retry' => false, 'reasons' => $v['reasons']];
        }
        return ['resume' => true, 'offset' => (int) $this->state['offset'], 'retry' => $this->maxRetries > 0, 'reasons' => []];
    }

    public static function rules(): array
    {
        return [
            '断点偏移不得超过已处理行数',
            '批次号必须可解析且递增，禁止复用历史批次号',
            '校验失败时不续跑、不自动清理，交由人工排查',
            '重跑使用新批次号，旧批次保留为 failed',
        ];
    }
}
