<?php
declare(strict_types=1);

/**
 * 轻量 PDF 文本层提取（不依赖 Composer / 外部命令）。
 * 仅支持带文本层的 PDF；扫描件/复杂 CID 字体应转 Word/Excel 或走 OCR。
 */
final class DemandPdfTextExtractor
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const MIN_TEXT_CHARS = 4;

    public function text(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) { throw new RuntimeException('PDF 文件不可读'); }
        $raw = (string) file_get_contents($path);
        if (strlen($raw) > self::MAX_BYTES) { throw new RuntimeException('PDF 不能超过 ' . (int) (self::MAX_BYTES / 1024 / 1024) . 'MB'); }
        if (strncmp($raw, '%PDF', 4) !== 0) { throw new RuntimeException('不是有效的 PDF 文件'); }
        $text = '';
        $streams = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $matches) !== false) {
            $streams = $matches[1];
        }
        foreach ($streams as $stream) {
            $decoded = @gzuncompress($stream, self::MAX_BYTES * 2);
            if (!is_string($decoded)) { $decoded = @gzdecode($stream); }
            if (!is_string($decoded)) { $decoded = $stream; }
            if (strlen($decoded) > self::MAX_BYTES * 2) { continue; }
            $text .= $this->extractFromContent($decoded);
        }
        if (trim($text) === '') { $text = $this->extractFromContent($raw); }
        $text = trim((string) preg_replace('/[ \t]+/u', ' ', $text));
        $text = trim((string) preg_replace('/\s*\n\s*/u', "\n", $text));
        if (mb_strlen($text) < self::MIN_TEXT_CHARS) {
            throw new RuntimeException('PDF 未提取到文本层，请上传 Word/Excel 或转为文本后重试');
        }
        $length = max(1, mb_strlen($text));
        $meaningful = (int) preg_match_all('/[\p{L}\p{N}\p{P}\p{Zs}]/u', $text);
        $control = (int) preg_match_all('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFD}]/u', $text);
        if ($meaningful / $length < 0.7 || $control > max(0, (int) ($length * 0.05))) {
            throw new RuntimeException('PDF 文本层质量不足，可能是扫描件或编码字体，请使用 OCR 或转 Word/Excel');
        }
        return $text;
    }

    private function extractFromContent(string $content): string
    {
        $out = '';
        if (preg_match_all('/\((?:(?:\\\\.)|[^()])*\)\s*Tj/s', $content, $m) !== false) {
            foreach ($m[0] as $token) {
                if (preg_match('/^\((.*)\)\s*Tj/s', $token, $sm) === 1) { $out .= $this->decodeLiteral($sm[1]) . "\n"; }
            }
        }
        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $m) !== false) {
            foreach ($m[1] as $array) {
                if (preg_match_all('/\((?:(?:\\\\.)|[^()])*\)/s', $array, $parts) !== false) {
                    $line = '';
                    foreach ($parts[0] as $part) {
                        $literal = substr($part, 1, -1);
                        $line .= $this->decodeLiteral($literal);
                    }
                    if ($line !== '') { $out .= $line . "\n"; }
                }
            }
        }
        if (preg_match_all('/<([0-9A-Fa-f]{4,})>\s*Tj/s', $content, $m) !== false) {
            foreach ($m[1] as $hex) {
                $decoded = $this->decodeHex($hex);
                if ($decoded !== '') { $out .= $decoded . "\n"; }
            }
        }
        return $out;
    }

    private function decodeLiteral(string $value): string
    {
        $value = str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $value);
        $value = preg_replace_callback('/\\\\([nrtbf])/u', static fn (array $m): string => match ($m[1]) {
            'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0c", default => $m[1],
        }, $value) ?? $value;
        $value = preg_replace_callback('/\\\\([0-7]{1,3})/u', static fn (array $m): string => chr(octdec($m[1]) & 0xFF), $value) ?? $value;
        if (str_starts_with($value, "\xFE\xFF")) {
            $value = (string) mb_convert_encoding(substr($value, 2), 'UTF-8', 'UTF-16BE');
        }
        return $value;
    }

    private function decodeHex(string $hex): string
    {
        if (strlen($hex) % 2 !== 0) { $hex .= '0'; }
        $raw = hex2bin($hex);
        if (!is_string($raw) || $raw === '') { return ''; }
        if (str_starts_with($raw, "\xFE\xFF")) { return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE'); }
        return (string) mb_convert_encoding($raw, 'UTF-8', 'UTF-16BE');
    }
}
