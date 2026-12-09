<?php
declare(strict_types=1);

/** 需求物料行 CSV 导出（UTF-8 BOM，500+ 行可离线核对）。 */
final class DemandLineExportService
{
    /** @param array<int,array<string,mixed>> $lines */
    public function csv(array $lines): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) { throw new RuntimeException('导出缓冲区创建失败'); }
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['行号', '料号', '名称', '品牌', '封装', '参数', '数量', '单位', '目标单价', '到货日期', '备注'], ',', '"', '');
        foreach (array_values($lines) as $line) {
            fputcsv($stream, CsvSafe::row([
                (int) ($line['line_no'] ?? 0),
                (string) ($line['material_part'] ?? ''),
                (string) ($line['material_name'] ?? ''),
                (string) ($line['brand'] ?? ''),
                (string) ($line['package_type'] ?? ''),
                (string) ($line['params_text'] ?? ''),
                (float) ($line['quantity'] ?? 0),
                (string) ($line['unit'] ?? 'pcs'),
                (float) ($line['target_price'] ?? 0),
                (string) ($line['need_date'] ?? ''),
                (string) ($line['note'] ?? ''),
            ]), ',', '"', '');
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);
        return $csv;
    }
}
