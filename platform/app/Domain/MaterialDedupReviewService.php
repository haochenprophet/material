<?php
declare(strict_types=1);

/**
 * 去重复核服务：候选对 → 人工复核（merged/dismissed），只改状态、不删除物料。
 * 合并动作由人工确认后的迁移流程执行；本服务只记录决策与审计备注。
 */
final class MaterialDedupReviewService
{
    public function __construct(private readonly PdoMaterialScaleRepository $repo)
    {
    }

    /**
     * 生成候选并落库（幂等：同键同对只记一次）。
     * @param array<int,array{id:int,part_number:string,brand?:string,package?:string}> $rows
     * @return array{created:int,skipped:int}
     */
    public function ingest(array $rows): array
    {
        $created = 0;
        $skipped = 0;
        foreach (MaterialDedupKey::candidates($rows) as $c) {
            $created += $this->repo->recordDedupCandidate($c['key'], $c['material_id'], $c['matched_material_id'], 100.0) ? 1 : 0;
            $skipped += $this->repo->recordDedupCandidate($c['key'], $c['material_id'], $c['matched_material_id'], 100.0) ? 0 : 1;
        }
        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * 复核：merged（确认同物，待人工合并）/ dismissed（误报）。
     * @return array{ok:bool,reason:string}
     */
    public function review(int $candidateId, string $decision, string $note = ''): array
    {
        if (!in_array($decision, ['merged', 'dismissed'], true)) {
            throw new InvalidArgumentException('复核结论只能是 merged/dismissed');
        }
        if ($decision === 'merged' && trim($note) === '') {
            return ['ok' => false, 'reason' => 'merge_note_required'];
        }
        $ok = $this->repo->decideDedupCandidate($candidateId, $decision, $note);
        return ['ok' => $ok, 'reason' => $ok ? 'ok' : 'candidate_not_found_or_decided'];
    }

    /** @return array<int,array<string,mixed>> */
    public function pending(int $limit = 50): array
    {
        return $this->repo->openDedupCandidates($limit);
    }

    public static function rules(): array
    {
        return [
            '去重只生成候选与复核结论，绝不自动合并或删除物料',
            'merged 必须写备注（依据），便于审计',
            '合并执行需人工确认，并走物料迁移/停用流程',
            '同键同对只记录一次，复核后不再重复出现',
        ];
    }
}
