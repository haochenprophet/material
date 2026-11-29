<?php
declare(strict_types=1);

/** 轻量 XLSX 读取：读取第一个工作表并转成 CSV 文本（不依赖 Composer）。 */
final class XlsxReader
{
    public function toCsv(string $path): string
    {
        if (!class_exists('ZipArchive')) { throw new RuntimeException('服务器未启用 zip 扩展，无法解析 XLSX'); }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) { throw new RuntimeException('无法打开 XLSX 文件'); }
        try {
            $shared = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if (is_string($sharedXml)) {
                $sx = simplexml_load_string($sharedXml);
                if ($sx !== false) {
                    foreach ($sx->xpath('//*[local-name()="si"]') ?: [] as $si) {
                        $text = '';
                        foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) { $text .= (string) $t; }
                        $shared[] = $text;
                    }
                }
            }
            $sheetPath = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) === 1) { $sheetPath = $name; break; }
            }
            if ($sheetPath === '') { throw new RuntimeException('XLSX 中没有工作表'); }
            $xml = simplexml_load_string((string) $zip->getFromName($sheetPath));
            if ($xml === false) { throw new RuntimeException('XLSX 工作表解析失败'); }
            $rows = $xml->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];
            $stream = fopen('php://temp', 'r+');
            if ($stream === false) { throw new RuntimeException('临时缓冲区创建失败'); }
            foreach ($rows as $row) {
                $values = [];
                foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    $index = $this->columnIndex($ref);
                    $type = (string) ($cell['t'] ?? '');
                    $value = '';
                    if ($type === 'inlineStr') {
                        foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $t) { $value .= (string) $t; }
                    } else {
                        $v = $cell->xpath('./*[local-name()="v"]');
                        $raw = isset($v[0]) ? (string) $v[0] : '';
                        $value = ($type === 's' && isset($shared[(int) $raw])) ? $shared[(int) $raw] : $raw;
                    }
                    $values[$index] = $value;
                }
                if ($values === []) { continue; }
                $max = max(array_keys($values));
                $line = [];
                for ($i = 0; $i <= $max; $i++) { $line[] = $values[$i] ?? ''; }
                fputcsv($stream, $line, ',', '"', '\\');
            }
            rewind($stream);
            $csv = (string) stream_get_contents($stream);
            fclose($stream);
            return $csv;
        } finally {
            $zip->close();
        }
    }

    private function columnIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
        $letters = $m[1] ?? 'A';
        $index = 0;
        foreach (str_split($letters) as $char) { $index = $index * 26 + (ord($char) - 64); }
        return max(0, $index - 1);
    }
}
