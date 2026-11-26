<?php
declare(strict_types=1);

/**
 * 查询理解层（纯函数，不访问数据库）。
 *
 * 职责：
 * 1. 归一化：全角转半角、大小写折叠、控制字符/全角标点清洗、长度上限；
 * 2. 分词：CJK 连续串按 2-gram 切分 + 整串保留，ASCII 按型号分隔符再切；
 * 3. 生成 MySQL BOOLEAN MODE 检索式与 LIKE 兜底模式；
 * 4. 拼写候选（编辑距离）与摘要高亮。
 *
 * 被 SearchRankingEngine、PdoSearchRepository、PdoLegacyPartRepository 复用。
 */
final class SearchQueryParser
{
    public const MAX_LEN = 80;
    public const MAX_TOKENS = 24;
    public const MIN_MATCH_TOKEN = 2;

    /** 仅过滤语气/连接词，避免误伤料号与品类词。 */
    private const STOPWORDS = [
        '的', '了', '和', '与', '及', '或', '在', '是', '有', '我', '你', '他', '它', '这', '那',
        '请', '帮', '一个', '一下', '需要', '想要', '哪些', '什么', '怎么',
        'the', 'a', 'an', 'of', 'for', 'and', 'or', 'to', 'in', 'on', 'with', 'is', 'are',
    ];

    /** 单位、封装、品牌归一：查询与物料字段使用同一写法。 */
    private const ALIASES = [
        '欧姆' => 'ohm', '欧' => 'ohm', 'ω' => 'ohm', 'Ω' => 'ohm',
        '微法' => 'uf', 'μf' => 'uf', 'µf' => 'uf', 'uf' => 'uf',
        '纳法' => 'nf', '皮法' => 'pf', '毫亨' => 'mh', '毫欧' => 'mohm',
        '0603' => '1608', '0402' => '1005', '0805' => '2012', '1206' => '3216',
        'ti' => '德州仪器', '德州仪器' => 'ti',
        'murata' => '村田', '村田' => 'murata',
        'yageo' => '国巨', '国巨' => 'yageo',
    ];

    /**
     * @return array{raw:string,normalized:string,tokens:list<string>,cjk:list<string>,ascii:list<string>,phrases:list<string>,boolean:string,like:string,short:bool,empty:bool}
     */
    public function parse(string $raw): array
    {
        $raw = trim($raw);
        $normalized = $this->normalize($raw);
        $tokens = $this->tokens($normalized);
        $cjk = [];
        $ascii = [];
        foreach ($tokens as $token) {
            if (preg_match('/^[\x{4e00}-\x{9fff}]+$/u', $token) === 1) {
                $cjk[] = $token;
            } else {
                $ascii[] = $token;
            }
        }
        $short = true;
        foreach ($tokens as $token) {
            if (mb_strlen($token) >= self::MIN_MATCH_TOKEN) {
                $short = false;
                break;
            }
        }
        return [
            'raw' => $raw,
            'normalized' => $normalized,
            'tokens' => $tokens,
            'cjk' => array_values(array_unique($cjk)),
            'ascii' => array_values(array_unique($ascii)),
            'phrases' => $this->phrases($normalized),
            'boolean' => $this->booleanQuery($normalized),
            'like' => $this->likePattern($normalized),
            'short' => $short,
            'empty' => $normalized === '' || $tokens === [],
        ];
    }

    public function normalize(string $raw): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $raw) ?? '';
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        if (mb_strlen($text) > self::MAX_LEN) {
            $text = mb_substr($text, 0, self::MAX_LEN);
        }
        // 全角字母/数字/空格 → 半角；全角标点交给下面统一替换
        if (function_exists('mb_convert_kana')) {
            $converted = mb_convert_kana($text, 'as', 'UTF-8');
            if (is_string($converted) && $converted !== '') {
                $text = $converted;
            }
        }
        $text = mb_strtolower($text, 'UTF-8');
        $punct = ['，', '、', '；', '：', '（', '）', '【', '】', '《', '》', '“', '”', '‘', '’', '·', '～', '！', '？', '…'];
        $text = str_replace($punct, ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    /** @return list<string> */
    public function tokens(string $text): array
    {
        $text = $text === '' ? '' : mb_strtolower(trim($text), 'UTF-8');
        if ($text === '') {
            return [];
        }
        // 数字+单位：10Ω / 1uF / 10kΩ 拆成数字与单位，避免单位被正则丢弃。
        $text = str_replace(['μ', 'µ'], 'u', $text);
        $text = str_replace(['Ω', 'ω'], ' ohm ', $text);
        $text = preg_replace('/(?<=\d)(mohm|kohm|ohm|uf|nf|pf|mh)\b/u', ' $1 ', $text) ?? $text;
        $text = preg_replace('/(?<=\d)\s*(ohm|欧姆|欧)\b/u', ' ohm ', $text) ?? $text;
        $out = [];
        $seen = [];
        $add = static function (string $token) use (&$out, &$seen): void {
            $token = trim($token, " \t\n\r\0\x0B.,;:!?()[]{}<>\"'`");
            if ($token === '' || isset($seen[$token]) || count($out) >= self::MAX_TOKENS) {
                return;
            }
            $seen[$token] = true;
            $out[] = $token;
        };
        preg_match_all('/([\x{4e00}-\x{9fff}]+)|([a-z0-9][a-z0-9._\/-]*)/u', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $cjk = (string) ($m[1] ?? '');
            if ($cjk !== '') {
                $len = mb_strlen($cjk);
                if ($len === 1) {
                    $add($cjk);
                    continue;
                }
                if ($len <= 8) {
                    $add($cjk);
                }
                for ($i = 0; $i < $len - 1; $i++) {
                    $add(mb_substr($cjk, $i, 2));
                }
                continue;
            }
            $ascii = rtrim((string) ($m[2] ?? ''), '._/-');
            if ($ascii === '') {
                continue;
            }
            $add($ascii);
            // 型号 "te-170364-1" 同时保留分段，兼顾精确与模糊召回
            foreach (preg_split('/[-_\/.]+/', $ascii) ?: [] as $part) {
                if ($part !== '' && mb_strlen($part) >= 2) {
                    $add($part);
                }
            }
            $alnum = preg_replace('/[^a-z0-9]/', '', $ascii) ?? '';
            if ($alnum !== '' && $alnum !== $ascii && mb_strlen($alnum) >= 2) {
                $add($alnum);
            }
        }
        // 去掉停用词（仅短词，避免误杀）
        $out = array_values(array_filter($out, static function (string $token): bool {
            return !(in_array($token, self::STOPWORDS, true) && mb_strlen($token) <= 3);
        }));
        // 单位/封装/品牌别名扩展：扩展只增加召回候选，不改变精确词本身。
        $expanded = [];
        foreach ($out as $token) {
            $expanded[] = $token;
            if (count($expanded) >= self::MAX_TOKENS) { break; }
            $lower = mb_strtolower($token, 'UTF-8');
            $alias = self::ALIASES[$token] ?? self::ALIASES[$lower] ?? '';
            if ($alias !== '' && $alias !== $token) {
                $expanded[] = $alias;
            }
        }
        return array_slice(array_values(array_unique($expanded)), 0, self::MAX_TOKENS);
    }

    public function booleanQuery(string $text): string
    {
        $tokens = $this->tokens($text);
        if ($tokens === []) {
            return '';
        }
        $clean = [];
        foreach ($tokens as $token) {
            $safe = preg_replace('/[+\-><()~*"@\\\\]+/', ' ', $token) ?? '';
            $safe = trim($safe);
            if ($safe !== '') {
                $clean[] = $safe;
            }
        }
        return implode(' ', $clean);
    }

    public function likePattern(string $text): string
    {
        $text = $this->normalize($text);
        $text = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
        return '%' . $text . '%';
    }

    public function prefixPattern(string $text): string
    {
        $text = $this->normalize($text);
        $text = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
        return $text . '%';
    }

    /** @return list<string> */
    public function phrases(string $normalized): array
    {
        $matches = [];
        if (preg_match_all('/"([^"]{2,40})"/u', $normalized, $matches) < 1) {
            return [];
        }
        return array_slice(array_values(array_unique(array_map('trim', $matches[1]))), 0, 4);
    }

    /**
     * @param list<string> $vocabulary
     * @return list<string>
     */
    public function typoVariants(string $token, array $vocabulary, int $distance = 1): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9._\/-]*$/', $token) !== 1 || mb_strlen($token) < 4) {
            return [];
        }
        $out = [];
        $tokenLen = strlen($token);
        foreach ($vocabulary as $candidate) {
            $candidate = (string) $candidate;
            if ($candidate === '' || $candidate === $token || strlen($candidate) < 3) {
                continue;
            }
            if (abs(strlen($candidate) - $tokenLen) > $distance) {
                continue;
            }
            if (levenshtein($token, $candidate) <= $distance) {
                $out[] = $candidate;
                if (count($out) >= 3) {
                    break;
                }
            }
        }
        return $out;
    }

    /** @param list<string> $tokens */
    public function highlight(string $text, array $tokens, int $max = 160): string
    {
        $text = mb_substr($text, 0, max(20, $max));
        $escaped = CuiHtml::e($text);
        $terms = [];
        foreach ($tokens as $token) {
            if (mb_strlen($token) >= self::MIN_MATCH_TOKEN) {
                $terms[] = preg_quote(CuiHtml::e($token), '/');
            }
        }
        if ($terms === []) {
            return $escaped;
        }
        $pattern = '/' . implode('|', $terms) . '/iu';
        $replaced = preg_replace($pattern, '<mark>$0</mark>', $escaped);
        return is_string($replaced) ? $replaced : $escaped;
    }

    /** @param list<string> $tokens */
    public function snippet(string $body, array $tokens, int $length = 120): string
    {
        $body = trim(preg_replace('/\s+/u', ' ', $body) ?? $body);
        if ($body === '') {
            return '';
        }
        foreach ($tokens as $token) {
            if (mb_strlen($token) < self::MIN_MATCH_TOKEN) {
                continue;
            }
            $pos = mb_stripos($body, $token);
            if ($pos !== false && $pos > 0) {
                return '…' . mb_substr($body, max(0, $pos - 12), $length);
            }
            if ($pos === 0) {
                return mb_substr($body, 0, $length);
            }
        }
        return mb_substr($body, 0, $length);
    }
}
