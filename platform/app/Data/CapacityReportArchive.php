<?php
declare(strict_types=1);

/**
 * 容量报表归档：按月写入 storage/reports/archive/ 与索引文件；只追加，不删除历史。
 */
final class CapacityReportArchive
{
    public function __construct(private readonly string $baseDir = '')
    {
    }

    private function base(): string
    {
        $dir = $this->baseDir !== '' ? $this->baseDir : (defined('STORAGE_PATH') ? STORAGE_PATH . '/reports' : sys_get_temp_dir() . '/reports');
        $archive = rtrim($dir, '/\\') . '/archive';
        if (!is_dir($archive) && !@mkdir($archive, 0777, true) && !is_dir($archive)) {
            throw new RuntimeException('无法创建归档目录：' . $archive);
        }
        return $archive;
    }

    /**
     * @return array{path:string,index:string,month:string,overwritten:bool}
     */
    public function archive(array $report): array
    {
        $month = date('Y-m', strtotime((string) ($report['generated_at'] ?? date('c'))) ?: time());
        $archive = $this->base();
        $path = $archive . '/' . $month . '.json';
        $overwritten = is_file($path);
        file_put_contents($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        $index = $archive . '/index.json';
        $entries = [];
        if (is_file($index)) {
            $decoded = json_decode((string) file_get_contents($index), true);
            $entries = is_array($decoded) && is_array($decoded['months'] ?? null) ? $decoded['months'] : [];
        }
        $entries[$month] = ['file' => $month . '.json', 'health' => (string) ($report['health'] ?? 'unknown'), 'archived_at' => date('c')];
        ksort($entries);
        file_put_contents($index, json_encode(['months' => $entries], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
        return ['path' => $path, 'index' => $index, 'month' => $month, 'overwritten' => $overwritten];
    }

    /** @return array<int,string> 已归档月份 */
    public function months(): array
    {
        $index = $this->base() . '/index.json';
        if (!is_file($index)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($index), true);
        return is_array($decoded) && is_array($decoded['months'] ?? null) ? array_keys($decoded['months']) : [];
    }

    public static function rules(): array
    {
        return [
            '按月归档，同月重跑覆盖当月文件（保留最新）',
            '历史月不自动删除，清理需人工确认',
            '索引文件只追加月份条目',
            '归档内容与报表构建器输出一致',
        ];
    }
}
