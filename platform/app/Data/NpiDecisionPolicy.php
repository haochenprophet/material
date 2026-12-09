<?php
declare(strict_types=1);

/**
 * NPI 门禁决策三态映射（纯函数）。
 *
 * 目标：把 go/hold/kill/recycle 映射到阶段状态、项目状态与是否推进，
 * 同时保留 approved/rejected 旧别名；未知值拒绝。
 */
final class NpiDecisionPolicy
{
    /** @var array<string, string> */
    public const ALIASES = ['approved' => 'go', 'rejected' => 'hold', 'terminate' => 'kill', 'adjust' => 'hold'];

    /**
     * @return array{decision: string, stage_status: string, program_status: string, advance: bool}
     */
    public static function resolve(string $decision): array
    {
        $decision = strtolower(trim($decision));
        $decision = self::ALIASES[$decision] ?? $decision;
        return match ($decision) {
            'go' => ['decision' => 'go', 'stage_status' => 'approved', 'program_status' => 'active', 'advance' => true],
            'hold' => ['decision' => 'hold', 'stage_status' => 'rejected', 'program_status' => 'paused', 'advance' => false],
            'kill' => ['decision' => 'kill', 'stage_status' => 'rejected', 'program_status' => 'cancelled', 'advance' => false],
            'recycle' => ['decision' => 'recycle', 'stage_status' => 'rejected', 'program_status' => 'active', 'advance' => false],
            default => throw new InvalidArgumentException('门禁决策非法：' . $decision),
        };
    }

    /** @return list<string> */
    public static function canonicalValues(): array
    {
        return ['go', 'hold', 'kill', 'recycle'];
    }
}
