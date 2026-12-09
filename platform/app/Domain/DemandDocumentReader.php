<?php
declare(strict_types=1);

/**
 * 需求文档读取：把 Excel/CSV/Word/TXT 需求文档转换成需求导入 CSV。
 * - XLSX：读取首个工作表
 * - DOCX：优先读取最大表格；无表格时提取正文交 AI 需求解析
 * - TXT：正文按行分块交 AI 需求解析
 * - PDF：当前明确拒绝，避免不可靠的二进制猜测
 * 仅做文档到结构化行的转换，不直接写需求库。
 */
final class DemandDocumentReader
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const AI_CHUNK_LINES = 30;
    private const TEXT_EXTENSIONS = ['txt', 'text', 'md'];

    private const HEADER_ALIASES = [
        'title' => ['title', '需求标题', '标题', '需求名称', 'group', '分组'],
        'material_part' => ['material_part', '料号', '物料编码', '型号', 'mpn', 'part_number'],
        'material_name' => ['material_name', '物料名称', '名称', '品名'],
        'brand' => ['brand', '品牌', '厂家', '制造商'],
        'package_type' => ['package_type', '封装', '封装形式'],
        'params_text' => ['params_text', 'params', '参数', '规格参数', '关键参数'],
        'quantity' => ['quantity', '数量', 'qty'],
        'unit' => ['unit', '单位'],
        'target_price' => ['target_price', '目标单价', '单价', '价格'],
        'need_date' => ['need_date', '到货日期', '需求日期', '交期'],
        'category' => ['category', '物料类别', '品类'],
        'deadline' => ['deadline', '报价截止日', '截止日期'],
        'spec' => ['spec', '技术规格', '规格', '规格要求'],
        'quality' => ['quality', '品质要求', '品质与交付要求'],
        'note' => ['note', '备注'],
    ];

    /** @return string CSV text */
    public function toCsv(string $path, string $filename): string
    {
        if (!is_file($path) || !is_readable($path)) { throw new RuntimeException('上传文件不可读'); }
        $size = (int) filesize($path);
        if ($size <= 0) { throw new RuntimeException('上传文件为空'); }
        if ($size > self::MAX_BYTES) { throw new RuntimeException('需求文档不能超过 ' . (int) (self::MAX_BYTES / 1024 / 1024) . 'MB'); }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext === 'xlsx') { return (new XlsxReader())->toCsv($path); }
        if ($ext === 'csv') { return $this->normalizeCsvText((string) file_get_contents($path)); }
        if ($ext === 'docx') { return $this->docx($path, $filename); }
        if (in_array($ext, self::TEXT_EXTENSIONS, true)) { return $this->textToCsv((string) file_get_contents($path), $filename); }
        if ($ext === 'pdf') {
            try {
                return $this->textToCsv((new DemandPdfTextExtractor())->text($path), $filename);
            } catch (RuntimeException $e) {
                $ocr = new DemandOcrService();
                if (!$ocr->enabled()) {
                    throw new RuntimeException($e->getMessage() . '；如需扫描件 OCR，请先配置 DEMAND_OCR_CMD / DEMAND_PDFTOPPM_BIN');
                }
                $ocrText = $ocr->textFromPdf($path);
                $ocrCsv = (new DemandOcrTableParser())->toCsv($ocrText, $filename);
                return $ocrCsv ?? $this->textToCsv($ocrText, $filename);
            }
        }
        throw new RuntimeException('不支持的需求文档格式：' . ($ext !== '' ? $ext : '未知'));
    }

    private function normalizeCsvText(string $csv): string
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        if (trim($csv) === '') { throw new RuntimeException('需求文件为空'); }
        return $csv;
    }

    private function docx(string $path, string $filename): string
    {
        if (!class_exists('ZipArchive')) { throw new RuntimeException('服务器未启用 zip 扩展，无法解析 DOCX'); }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) { throw new RuntimeException('无法打开 DOCX 文件'); }
        try {
            $stat = $zip->statName('word/document.xml');
            if (is_array($stat) && (int) ($stat['size'] ?? 0) > self::MAX_BYTES * 3) { throw new RuntimeException('DOCX 正文过大'); }
            $xml = $zip->getFromName('word/document.xml');
            if (!is_string($xml) || $xml === '') { throw new RuntimeException('DOCX 中没有正文'); }
            if (strlen($xml) > self::MAX_BYTES * 3) { throw new RuntimeException('DOCX 正文过大'); }
            $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
            if ($doc === false) { throw new RuntimeException('DOCX 正文解析失败'); }
            $tables = $doc->xpath('//*[local-name()="tbl"]') ?: [];
            $best = [];
            foreach ($tables as $table) {
                $rows = [];
                foreach ($table->xpath('.//*[local-name()="tr"]') ?: [] as $tr) {
                    $cells = [];
                    foreach ($tr->xpath('./*[local-name()="tc"]') ?: [] as $tc) {
                        $text = '';
                        foreach ($tc->xpath('.//*[local-name()="t"]') ?: [] as $t) { $text .= (string) $t; }
                        $cells[] = trim((string) preg_replace('/\s+/u', ' ', $text));
                    }
                    if ($cells !== []) { $rows[] = $cells; }
                }
                if (count($rows) > count($best)) { $best = $rows; }
            }
            if ($best !== []) { return $this->tableToCsv($best, $filename); }
            $text = '';
            foreach ($doc->xpath('//*[local-name()="p"]') ?: [] as $p) {
                $line = '';
                foreach ($p->xpath('.//*[local-name()="t"]') ?: [] as $t) { $line .= (string) $t; }
                $line = trim($line);
                if ($line !== '') { $text .= $line . "\n"; }
            }
            return $this->textToCsv($text, $filename);
        } finally {
            $zip->close();
        }
    }

    /** @param array<int,array<int,string>> $rows */
    private function tableToCsv(array $rows, string $filename): string
    {
        $rows = array_values(array_filter($rows, static fn (array $row): bool => array_filter($row, static fn (string $v): bool => trim($v) !== []) !== []));
        if ($rows === []) { throw new RuntimeException('DOCX 表格为空'); }
        $header = array_map(static fn (string $v): string => strtolower(trim($v)), $rows[0]);
        $known = false;
        foreach ($header as $cell) {
            if (in_array($cell, self::HEADER_ALIASES['material_part'], true) || in_array($cell, self::HEADER_ALIASES['quantity'], true)) { $known = true; break; }
        }
        $title = mb_substr(pathinfo($filename, PATHINFO_FILENAME), 0, 120) ?: '文档需求';
        $outRows = [];
        if ($known) {
            $titleIndex = false;
            foreach (self::HEADER_ALIASES['title'] as $alias) {
                $idx = array_search($alias, $header, true);
                if ($idx !== false) { $titleIndex = (int) $idx; break; }
            }
            if ($titleIndex === false) {
                $outRows[] = array_merge(['需求标题'], $rows[0]);
                foreach (array_slice($rows, 1) as $row) { $outRows[] = array_merge([$title], $row); }
            } else {
                $outRows = $rows;
            }
        } else {
            $outRows[] = ['需求标题', '料号', '物料名称', '数量', '单位', '目标单价', '到货日期', '备注'];
            foreach ($rows as $row) {
                $outRows[] = [
                    $title, $row[0] ?? '', $row[1] ?? '', $row[2] ?? '', $row[3] ?? 'pcs',
                    $row[4] ?? 0, $row[5] ?? '', $row[6] ?? '',
                ];
            }
        }
        return $this->writeCsv($outRows);
    }

    private function textToCsv(string $text, string $filename): string
    {
        $lines = preg_split('/\r\n|\r|\n|；|;/u', $text) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), static fn (string $line): bool => $line !== ''));
        if ($lines === []) { throw new RuntimeException('文档中没有可解析的需求行'); }
        if (count($lines) > 2000) { throw new RuntimeException('文档需求行超过 2000，请拆分后上传'); }
        $docTitle = '';
        if (count($lines) > 1 && preg_match('/\d/u', $lines[0]) !== 1 && preg_match('/\d/u', $lines[1]) === 1) {
            $docTitle = array_shift($lines);
        }
        if ($lines === []) { throw new RuntimeException('文档中没有可解析的需求行'); }
        $title = $docTitle !== '' ? mb_substr($docTitle, 0, 120) : (mb_substr(pathinfo($filename, PATHINFO_FILENAME), 0, 120) ?: '文档需求');
        $parsed = [];
        $warnings = [];
        $chunks = array_chunk($lines, self::AI_CHUNK_LINES);
        $structured = $this->structuredRows($lines, $title);
        if ($structured !== null) { return $structured; }
        $service = new DemandAiParseService();
        foreach ($chunks as $index => $chunk) {
            $result = $service->parse(implode("\n", $chunk));
            if ($index === 0 && $docTitle === '' && trim((string) ($result['title'] ?? '')) !== '') { $title = mb_substr((string) $result['title'], 0, 120); }
            if (($result['warnings'] ?? []) !== []) { $warnings = array_merge($warnings, (array) $result['warnings']); }
            foreach ((array) ($result['lines'] ?? []) as $line) {
                if (!is_array($line)) { continue; }
                $part = trim((string) ($line['material_part'] ?? ''));
                if ($part === '') { continue; }
                $parsed[] = [
                    $title, $part, trim((string) ($line['material_name'] ?? '')),
                    (float) ($line['quantity'] ?? 0), trim((string) ($line['unit'] ?? 'pcs')) ?: 'pcs',
                    (float) ($line['target_price'] ?? 0), (string) ($line['need_date'] ?? ''), '',
                ];
            }
        }
        if ($parsed === []) { throw new RuntimeException('文档解析后没有有效需求行' . ($warnings !== [] ? '：' . implode('；', array_slice($warnings, 0, 3)) : '')); }
        $rows = array_merge([['需求标题', '料号', '物料名称', '数量', '单位', '目标单价', '到货日期', '备注']], $parsed);
        return $this->writeCsv($rows);
    }

    /** @param array<int,string> $lines */
    private function structuredRows(array $lines, string $title): ?string
    {
        $rows = [];
        foreach ($lines as $line) {
            if (preg_match('/^(?<part>[A-Za-z0-9][A-Za-z0-9._\/-]{2,60})\s+(?:qty|quantity)\s*[:=]?\s*(?<qty>[0-9][0-9,.]*)\s*(?<unit>pcs|PCS|个|只|片|颗|米|卷|套|件)?\s+(?:price|target\s*price)\s*[:=]?\s*(?<price>[0-9]+(?:\.[0-9]+)?)/iu', trim($line), $m) !== 1) { return null; }
            $rows[] = [$title, $m['part'], '', (float) str_replace(',', '', $m['qty']), $m['unit'] ?: 'pcs', (float) $m['price'], '', ''];
        }
        if ($rows === []) { return null; }
        return $this->writeCsv(array_merge([['需求标题', '料号', '物料名称', '数量', '单位', '目标单价', '到货日期', '备注']], $rows));
    }

    /** @param array<int,array<int,mixed>> $rows */
    private function writeCsv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) { throw new RuntimeException('临时缓冲区创建失败'); }
        foreach ($rows as $row) { fputcsv($stream, CsvSafe::row($row), ',', '"', ''); }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);
        return $csv;
    }
}
