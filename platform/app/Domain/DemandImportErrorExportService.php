<?php
declare(strict_types=1);

/** 需求导入错误行导出（CSV，带 BOM，便于 Excel 打开）。 */
final class DemandImportErrorExportService
{
    /** @param array<int,string> $errors */
    public function csv(array $errors): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) { throw new RuntimeException('导出缓冲区创建失败'); }
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['序号', '错误内容'], ',', '"', '');
        foreach (array_values($errors) as $index => $error) {
            fputcsv($stream, CsvSafe::row([$index + 1, (string) $error]), ',', '"', '');
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);
        return $csv;
    }
}
