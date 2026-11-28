<?php
declare(strict_types=1);

/**
 * 文件在线预览的纯逻辑：文本/CSV 解析、编码与截断判定。
 *
 * 安全约定：
 * - 只输出“文本”，HTML 一律由视图层转义，绝不把文件内容当 HTML 渲染；
 * - 含 NUL / 非法 UTF-8 的内容按二进制处理，不进编辑器；
 * - 预览与 CSV 行数/列数/字符数均有上限，避免大文件拖垮页面。
 */
final class FilePreview
{
    public const MAX_CHARS = 200000;
    public const MAX_CSV_ROWS = 200;
    public const MAX_CSV_COLS = 20;
    public const MAX_CELL_CHARS = 300;

    /**
     * 文本预览：合法 UTF-8 才返回 ok=true。
     *
     * @return array{ok:bool,reason:string,text:string,bytes:int,lines:int,truncated:bool,encoding:string}
     */
    public static function text(string $contents, int $maxBytes = FilePolicy::PREVIEW_MAX_BYTES, int $maxChars = self::MAX_CHARS): array
    {
        $bytes = strlen($contents);
        $truncated = false;
        if ($bytes > $maxBytes) {
            $contents = substr($contents, 0, $maxBytes);
            $truncated = true;
        }
        $contents = self::stripBom($contents);
        if (str_contains($contents, "\0")) {
            return self::failed('binary', $bytes);
        }
        if (!self::isUtf8($contents)) {
            $converted = self::toUtf8($contents);
            if ($converted === null) {
                return self::failed('encoding', $bytes);
            }
            $contents = $converted;
        }
        $lines = $contents === '' ? 0 : substr_count($contents, "\n") + 1;
        if (mb_strlen($contents) > $maxChars) {
            $contents = mb_substr($contents, 0, $maxChars);
            $truncated = true;
            $lines = substr_count($contents, "\n") + 1;
        }
        return [
            'ok' => true,
            'reason' => '',
            'text' => $contents,
            'bytes' => $bytes,
            'lines' => $lines,
            'truncated' => $truncated,
            'encoding' => 'UTF-8',
        ];
    }

    /**
     * CSV 预览：解析为二维数组（首行通常是表头，由视图决定）。
     *
     * @return array{rows:array<int,array<int,string>>,cols:int,truncated:bool,header:array<int,string>}
     */
    public static function csv(string $text, int $maxRows = self::MAX_CSV_ROWS, int $maxCols = self::MAX_CSV_COLS): array
    {
        $rows = [];
        $cols = 0;
        $truncated = false;
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return ['rows' => [], 'cols' => 0, 'truncated' => false, 'header' => []];
        }
        fwrite($fh, $text);
        rewind($fh);
        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if ($row === [null] || $row === []) {
                continue;
            }
            $cells = [];
            foreach ($row as $cell) {
                $cells[] = self::cell($cell);
            }
            $cols = max($cols, count($cells));
            if (count($rows) > $maxRows) {
                // 多读一行才能确定“确实被截断”，这里简单标记并停止。
                $truncated = true;
                break;
            }
            if (count($cells) > $maxCols) {
                $cells = array_slice($cells, 0, $maxCols);
                $truncated = true;
            }
            $rows[] = $cells;
        }
        fclose($fh);
        $header = $rows === [] ? [] : array_shift($rows);
        return ['rows' => $rows, 'cols' => $cols, 'truncated' => $truncated, 'header' => $header];
    }

    /** 版本号/哈希的短展示。 */
    public static function shortSha(string $sha256): string
    {
        return strlen($sha256) > 12 ? substr($sha256, 0, 12) . '…' : $sha256;
    }

    /** @return array{ok:bool,reason:string,text:string,bytes:int,lines:int,truncated:bool,encoding:string} */
    private static function failed(string $reason, int $bytes): array
    {
        return ['ok' => false, 'reason' => $reason, 'text' => '', 'bytes' => $bytes, 'lines' => 0, 'truncated' => false, 'encoding' => ''];
    }

    private static function cell(mixed $cell): string
    {
        $value = is_string($cell) ? $cell : ($cell === null ? '' : (string) $cell);
        return mb_strlen($value) > self::MAX_CELL_CHARS ? mb_substr($value, 0, self::MAX_CELL_CHARS) . '…' : $value;
    }

    private static function stripBom(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    private static function isUtf8(string $text): bool
    {
        return $text === '' || preg_match('//u', $text) === 1;
    }

    /** 常见编码兜底：GB18030（中文 CSV 常见），失败返回 null。 */
    private static function toUtf8(string $text): ?string
    {
        if (!function_exists('mb_convert_encoding')) {
            return null;
        }
        $converted = @mb_convert_encoding($text, 'UTF-8', 'GB18030');
        if (!is_string($converted) || $converted === '') {
            return null;
        }
        return preg_match('//u', $converted) === 1 ? $converted : null;
    }
}
