<?php
declare(strict_types=1);

/**
 * 物料类目/品牌与替代料服务：类目树、品牌归一、替代料链接（幂等，不删除）。
 */
final class MaterialCatalogService
{
    /** @var array<int,array{code:string,name:string,parent:?int}> */
    private array $categories = [];
    /** @var array<string,int> */
    private array $brands = [];
    /** @var array<string,array<int,int>> */
    private array $alternatives = [];

    public function addCategory(int $id, string $code, string $name, ?int $parentId = null): void
    {
        if ($id < 1 || trim($code) === '' || trim($name) === '') {
            throw new InvalidArgumentException('类目参数非法');
        }
        if ($parentId !== null && !isset($this->categories[$parentId])) {
            throw new InvalidArgumentException('父类目不存在：' . $parentId);
        }
        $this->categories[$id] = ['code' => strtoupper(trim($code)), 'name' => trim($name), 'parent' => $parentId];
    }

    /** @return array<int,array<string,mixed>> */
    public function path(int $id): array
    {
        $out = [];
        $cursor = $id;
        $guard = 0;
        while ($cursor !== null && isset($this->categories[$cursor]) && $guard < 20) {
            array_unshift($out, ['id' => $cursor] + $this->categories[$cursor]);
            $cursor = $this->categories[$cursor]['parent'];
            $guard++;
        }
        return $out;
    }

    public function addBrand(string $name): int
    {
        $key = mb_strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? $name);
        if ($key === '') {
            throw new InvalidArgumentException('品牌名不能为空');
        }
        return $this->brands[$key] ??= count($this->brands) + 1;
    }

    public function linkAlternative(int $materialId, int $alternativeId): bool
    {
        if ($materialId < 1 || $alternativeId < 1 || $materialId === $alternativeId) {
            throw new InvalidArgumentException('替代料参数非法');
        }
        $key = min($materialId, $alternativeId) . '-' . max($materialId, $alternativeId);
        if (isset($this->alternatives[$key])) {
            return false;
        }
        $this->alternatives[$key] = [$materialId, $alternativeId];
        return true;
    }

    /** @return array<int,array{0:int,1:int}> */
    public function alternativesOf(int $materialId): array
    {
        $out = [];
        foreach ($this->alternatives as [$a, $b]) {
            if ($a === $materialId) { $out[] = [$a, $b]; }
            if ($b === $materialId) { $out[] = [$b, $a]; }
        }
        return $out;
    }

    /** @return array{category_path:array<int,array<string,mixed>>,brand_id:?int,alternatives:int} */
    public function describe(int $materialId, int $categoryId, string $brand, ?int $alternativeId = null): array
    {
        if ($alternativeId !== null) {
            $this->linkAlternative($materialId, $alternativeId);
        }
        return ['category_path' => $this->path($categoryId), 'brand_id' => $this->addBrand($brand), 'alternatives' => count($this->alternativesOf($materialId))];
    }

    public static function rules(): array
    {
        return [
            '类目树父子校验，路径最多 20 层防环',
            '品牌按去空格小写归一，返回稳定 ID',
            '替代料双向关系去重，不删除历史',
            '类目/品牌是维表，物料只存 ID 引用',
        ];
    }
}
