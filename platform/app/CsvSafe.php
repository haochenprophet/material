<?php
declare(strict_types=1);

/** CSV 安全输出：阻止公式注入（= + - @ 以及制表符/回车开头），数字保持原样。 */
final class CsvSafe
{
    public static function cell(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $text = (string) $value;
        if ($text === '' || is_numeric($text)) {
            return $text;
        }
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'" . $text : $text;
    }

    /** @param array<int|string,mixed> $row @return array<int,string> */
    public static function row(array $row): array
    {
        $safe = [];
        foreach ($row as $value) {
            $safe[] = self::cell($value);
        }
        return $safe;
    }
}
