<?php
declare(strict_types=1);

/**
 * 阶段门严格模式守卫（纯函数 + 环境开关）。
 *
 * 默认关闭以兼容旧库/演示；生产可通过 RND_GATE_STRICT=1 启用 fail-closed。
 * 本类只产出阻断码，不执行数据库操作；Router 负责把码转成拒绝/审计。
 */
final class RndGateGuard
{
    public const STRICT_ENV = 'RND_GATE_STRICT';

    public static function strictEnabled(): bool
    {
        $value = getenv(self::STRICT_ENV);
        return $value !== false && in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * NPI 三合一 + 映射完整性阻断码。
     *
     * @param array{
     *   mapped?: bool,
     *   mapping_duplicate?: bool,
     *   excellence_assessed?: bool,
     *   hardware_payload?: bool,
     *   concept_features?: int,
     *   blocked_by?: string,
     *   not_evaluated?: bool,
     *   excellence_blockers?: int,
     *   hardware_blockers?: int,
     *   concept_blockers?: int
     * } $state
     * @return array{ok: bool, blockers: list<string>}
     */
    public static function npiBlockers(array $state): array
    {
        $blockers = [];
        if (($state['not_evaluated'] ?? false) === true) {
            $blockers[] = 'gate_state_unavailable';
        }
        if (($state['mapped'] ?? false) !== true) {
            $blockers[] = 'rnd_mapping_missing';
        }
        if (($state['mapping_duplicate'] ?? false) === true) {
            $blockers[] = 'rnd_mapping_duplicate';
        }
        if (($state['excellence_assessed'] ?? false) !== true) {
            $blockers[] = 'excellence_assessment_missing';
        }
        if (($state['hardware_payload'] ?? false) !== true) {
            $blockers[] = 'hardware_payload_missing';
        }
        if ((int) ($state['concept_features'] ?? 0) < 1) {
            $blockers[] = 'concept_features_missing';
        }
        if ((int) ($state['excellence_blockers'] ?? 0) > 0) {
            $blockers[] = 'excellence_blockers';
        }
        if ((int) ($state['hardware_blockers'] ?? 0) > 0) {
            $blockers[] = 'hardware_blockers';
        }
        if ((int) ($state['concept_blockers'] ?? 0) > 0) {
            $blockers[] = 'concept_blockers';
        }
        return ['ok' => $blockers === [], 'blockers' => array_values(array_unique($blockers))];
    }

    /** @param list<string> $blockers */
    public static function message(array $blockers): string
    {
        return '严格门禁未通过：' . implode(',', $blockers);
    }
}
