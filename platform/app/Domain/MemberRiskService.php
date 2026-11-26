<?php
declare(strict_types=1);

/**
 * 主体风险与冻结服务：风险等级、黑名单命中、冻结/解冻决策（只改状态，不删除）。
 */
final class MemberRiskService
{
    public const LEVELS = ['low', 'medium', 'high', 'blocked'];

    /** @var array<int,array{reason:string,level:string,at:string}> */
    private array $flags = [];

    public function addFlag(int $enterpriseId, string $reason, string $level = 'medium'): void
    {
        if ($enterpriseId < 1 || trim($reason) === '') {
            throw new InvalidArgumentException('风险标记参数非法');
        }
        if (!in_array($level, self::LEVELS, true)) {
            throw new InvalidArgumentException('非法风险等级：' . $level);
        }
        $this->flags[$enterpriseId][] = ['reason' => mb_substr($reason, 0, 200), 'level' => $level, 'at' => date('c')];
    }

    public function levelOf(int $enterpriseId): string
    {
        $level = 'low';
        foreach ($this->flags[$enterpriseId] ?? [] as $f) {
            $rank = ['low' => 0, 'medium' => 1, 'high' => 2, 'blocked' => 3];
            if ($rank[$f['level']] > $rank[$level]) {
                $level = $f['level'];
            }
        }
        return $level;
    }

    /** @return array{freeze:bool,reason:string,channels:array<int,string>} */
    public function freezeDecision(int $enterpriseId): array
    {
        $level = $this->levelOf($enterpriseId);
        $freeze = $level === 'blocked' || $level === 'high';
        return [
            'freeze' => $freeze,
            'reason' => 'risk_level:' . $level,
            'channels' => $freeze ? ['inapp', 'email'] : [],
        ];
    }

    /** @return array<int,array{reason:string,level:string,at:string}> */
    public function flags(int $enterpriseId): array
    {
        return $this->flags[$enterpriseId] ?? [];
    }

    public static function rules(): array
    {
        return [
            '风险等级 low<medium<high<blocked，取最高',
            'high/blocked 自动冻结角色开通并通知',
            '冻结只改状态，不删除主体/角色',
            '所有标记保留原因与时间，可审计',
        ];
    }
}
