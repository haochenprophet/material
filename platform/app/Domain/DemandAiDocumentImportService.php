<?php
declare(strict_types=1);

/**
 * AI 需求解析的文档入口：把磁盘上的需求文档（CSV/XLSX/DOCX/PDF/TXT）
 * 转成“AI 需求解析”草稿，供页面预览与批量发布复用。
 *
 * 只做读取与转换，不直接写需求库；写入仍走 DemandImportService::import()，
 * 以便复用批次、幂等与回滚能力。
 */
final class DemandAiDocumentImportService
{
    public function __construct(
        private readonly DemandCenterService $service,
        private readonly PDO $pdo,
    ) {
    }

    /** @return array<string,mixed> AI 草稿（含批量发布所需的 csv_b64） */
    public function fromPath(string $path, string $filename): array
    {
        $filename = trim($filename) !== '' ? trim($filename) : '需求文档';
        $csv = (new DemandDocumentReader())->toCsv($path, $filename);
        if (trim($csv) === '') {
            throw new RuntimeException('文档中没有可解析的需求行');
        }
        $parsed = (new DemandImportService($this->service, $this->pdo))->parse($csv);
        $draft = (new DemandAiParseService())->parseDocument($parsed, $filename);
        if ((array) ($draft['lines'] ?? []) === []) {
            $firstError = (string) (((array) ($draft['errors'] ?? []))[0] ?? '');
            throw new RuntimeException($firstError !== '' ? '文档解析失败：' . $firstError : '文档解析后没有有效需求行');
        }
        $draft['csv_b64'] = base64_encode($csv);
        $draft['headers'] = (array) ($parsed['headers'] ?? []);
        return $draft;
    }
}
