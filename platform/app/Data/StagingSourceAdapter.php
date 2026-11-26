<?php
declare(strict_types=1);

/**
 * staging 源适配器：从 CSV/JSONL 文件分页读取待导入物料行（只读文件，不连库）。
 * 正式导入前先用它跑演练；路径必须在 storage/staging/ 下，防止读到任意文件。
 */
final class StagingSourceAdapter
{
    private string $path;

    public function __construct(string $path, private readonly int $limit = 5000)
    {
        $real = realpath($path);
        $base = realpath((defined('STORAGE_PATH') ? STORAGE_PATH : sys_get_temp_dir()) . '/staging');
        if ($real === false || $base === false || !str_starts_with($real, $base)) {
            throw new InvalidArgumentException('staging 文件必须位于 storage/staging/ 下');
        }
        if (!is_file($real)) {
            throw new InvalidArgumentException('staging 文件不存在');
        }
        $this->path = $real;
    }

    /**
     * @return array<int,array<string,string>>
     */
    public function read(int $offset = 0, int $limit = 0): array
    {
        $limit = $limit > 0 ? min($limit, $this->limit) : $this->limit;
        $rows = [];
        if (str_ends_with(strtolower($this->path), '.jsonl')) {
            $lines = file($this->path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach (array_slice($lines, $offset, $limit) as $line) {
                $d = json_decode($line, true);
                if (is_array($d)) {
                    $rows[] = array_map('strval', $d);
                }
            }
            return $rows;
        }
        $fp = fopen($this->path, 'rb');
        if ($fp === false) {
            throw new RuntimeException('无法读取 staging 文件');
        }
        $header = fgetcsv($fp, 0, ',', '"', '') ?: [];
        $i = 0;
        $taken = 0;
        while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
            $i++;
            if ($i <= $offset) {
                continue;
            }
            $rows[] = array_combine($header, array_pad($r, count($header), '')) ?: [];
            $taken++;
            if ($taken >= $limit) {
                break;
            }
        }
        fclose($fp);
        return $rows;
    }

    public function path(): string
    {
        return $this->path;
    }

    public static function rules(): array
    {
        return [
            '只读 staging 文件，不写库',
            '路径白名单：storage/staging/',
            '支持 CSV（表头）与 JSONL（每行对象）',
            '单次读取上限 5000 行，分页读取',
        ];
    }
}
