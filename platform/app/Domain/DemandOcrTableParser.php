<?php
declare(strict_types=1);

/**
 * OCR 表格文本 -> 需求 CSV。
 * 只处理形态明确的表格行；无法识别时返回 null，由上层走通用文本解析。
 * 不写数据库。
 */
final class DemandOcrTableParser
{
    private const PART_RE = '/^[A-Za-z0-9][A-Za-z0-9._\/#-]{1,60}$/';

    public function toCsv(string $text, string $filename = ''): ?string
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $rows = [];
        $header = [];
        $title = mb_substr(pathinfo($filename, PATHINFO_FILENAME), 0, 120);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            $cells = $this->cells($line);
            if ($cells === []) { continue; }
            $joined = mb_strtolower(implode(' ', $cells));
            if (preg_match('/\b(part|料号|型号|mpn)\b.*\b(qty|数量|quantity)\b/u', $joined) === 1
                || preg_match('/\b(料号|型号)\b.*\b(数量|单价)\b/u', $joined) === 1) {
                $header = $cells;
                continue;
            }
            $partIndex = $this->partIndex($cells);
            if ($partIndex === null) { continue; }
            $part = $cells[$partIndex];
            $qty = null;
            $price = null;
            $brand = '';
            foreach ($cells as $i => $cell) {
                if ($i === $partIndex) { continue; }
                $num = str_replace([',', '，'], '', $cell);
                if (is_numeric($num)) {
                    $value = (float) $num;
                    if ($qty === null && $value > 0 && $value == floor($value)) { $qty = $value; continue; }
                    if ($price === null && $value > 0) { $price = $value; }
                } elseif ($brand === '' && preg_match('/^[A-Za-z][A-Za-z0-9.&+-]{1,30}$/', $cell) === 1) {
                    $brand = $cell;
                }
            }
            if ($qty === null || $qty <= 0) { continue; }
            $rows[] = [$title !== '' ? $title : 'OCR需求', $part, '', $qty, 'pcs', $price ?? 0, '', $brand];
            if (count($rows) >= 2000) { break; }
        }
        if ($rows === []) { return null; }
        $fp = fopen('php://temp', 'r+');
        if ($fp === false) { return null; }
        fputcsv($fp, ['需求标题', '料号', '物料名称', '数量', '单位', '目标单价', '到货日期', '备注'], ',', '"', '');
        foreach ($rows as $row) { fputcsv($fp, CsvSafe::row($row), ',', '"', ''); }
        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);
        return $csv;
    }

    /** @return array<int,string> */
    private function cells(string $line): array
    {
        if (str_contains($line, "\t")) {
            $parts = explode("\t", $line);
        } elseif (str_contains($line, '|')) {
            $parts = explode('|', $line);
        } else {
            $parts = preg_split('/\s{2,}/u', $line) ?: [];
        }
        $out = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part !== '') { $out[] = $part; }
        }
        return count($out) >= 2 ? $out : [];
    }

    /** @param array<int,string> $cells */
    private function partIndex(array $cells): ?int
    {
        foreach ($cells as $i => $cell) {
            $cell = trim($cell);
            if (preg_match(self::PART_RE, $cell) === 1 && preg_match('/[A-Za-z]/', $cell) === 1 && preg_match('/^\d+$/', $cell) !== 1) { return $i; }
        }
        return null;
    }
}
