<?php
declare(strict_types=1);

/**
 * 物料冷热归档与搜索文档服务：归档状态迁移（hot/warm/cold）+ 搜索文档生成（复用 SearchDocBuilder）。
 * 归档只改状态，不删除；文档只生成，不发送。
 */
final class MaterialArchiveService
{
    /** @var array<int,array{status:string,at:string}> */
    private array $states = [];

    public function archive(int $materialId, string $status = 'warm'): array
    {
        if ($materialId < 1) {
            throw new InvalidArgumentException('material_id 非法');
        }
        if (!in_array($status, ['hot', 'warm', 'cold'], true)) {
            throw new InvalidArgumentException('非法归档状态：' . $status);
        }
        $current = $this->states[$materialId]['status'] ?? 'hot';
        $order = ['hot' => 0, 'warm' => 1, 'cold' => 2];
        if ($order[$status] < $order[$current]) {
            throw new DomainException('归档只能降温不可升温：' . $current . ' → ' . $status);
        }
        $this->states[$materialId] = ['status' => $status, 'at' => date('c')];
        return ['material_id' => $materialId, 'status' => $status, 'changed' => $current !== $status];
    }

    public function statusOf(int $materialId): string
    {
        return $this->states[$materialId]['status'] ?? 'hot';
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,array{attr_code:string,value_text?:?string,value_num?:?float}> $attrs
     * @return array<string,mixed>
     */
    public function searchDoc(array $row, array $attrs = []): array
    {
        $doc = SearchDocBuilder::materialDoc($row, $attrs);
        $doc['archive_status'] = $this->statusOf((int) ($row['id'] ?? 0));
        $doc['hash'] = SearchDocBuilder::hash($doc);
        return $doc;
    }

    /** @return array{cold:int,warm:int,hot:int} */
    public function summary(): array
    {
        $out = ['hot' => 0, 'warm' => 0, 'cold' => 0];
        foreach ($this->states as $s) {
            $out[$s['status']]++;
        }
        return $out;
    }

    public static function rules(): array
    {
        return [
            '归档状态只能 hot→warm→cold 降温，禁止升温',
            '归档只改状态，不删除物料与索引文档',
            '搜索文档带 archive_status，便于冷数据降权',
            'cold 数据迁移到归档表/对象存储需人工确认',
        ];
    }
}
