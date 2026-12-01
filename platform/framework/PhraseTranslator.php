<?php
declare(strict_types=1);

/**
 * 正文翻译层（输出阶段翻译）。
 *
 * 为什么需要它：整站有 120 个 view、约 3700 条中文短语，逐条改成 t() 调用
 * 风险高、回归难控。这里在 HTML 输出阶段做"中文原文 → 译文"的最长匹配替换，
 * 一次接入即可覆盖全部页面正文，且：
 *
 *   - 不进入 <script>/<style>/<pre>/<code>/注释（避免破坏 JS 与代码样例）；
 *   - 文本节点整体替换，标签内只翻译 placeholder/title/aria-label/alt/content；
 *   - name/value/id/class/data-* 一律不动，避免把表单提交值翻掉；
 *   - 中文缺失时不启用（locale 等于源语言直接返回，零开销）；
 *   - 整段无中文时快速返回，不构建任何中间数组。
 *
 * 词典见 i18n/phrases/<locale>.php，抽取见 bin/i18n-extract.php。
 */
final class PhraseTranslator
{
    /** @var array<string,int> 调试：仍含中文的文本节点（源侧），用于补词条 */
    private static array $residuals = [];
    private static bool $debugResidual = false;
    /** 源语言页面不做任何处理。 */
    public static function enabled(): bool
    {
        return I18n::locale() !== I18n::sourceLocale();
    }

    /** 打开/关闭残留调试（仅开发与门禁脚本使用，生产恒为 false）。 */
    public static function debugResidual(bool $on = true): void
    {
        self::$debugResidual = $on;
        if ($on) {
            self::$residuals = [];
        }
    }

    /** @return array<string,int> 翻译后仍含中文的文本节点 => 次数 */
    public static function residuals(): array
    {
        return self::$residuals;
    }

    public static function resetResiduals(): void
    {
        self::$residuals = [];
    }
    /**
     * 精确取词条：用于 URL 参数、页面标签这类受控短文案。
     *
     * 与 filter() 不同，这里不做子串替换——避免把业务数据翻成"半中半英"
     * （见 i18n/README.md 的 G2 约定）；没收录时原样返回，源语言直接返回原文。
     */
    public static function exact(string $text): string
    {
        if ($text === '' || !self::enabled()) {
            return $text;
        }
        return I18n::phraseDict()[$text] ?? $text;
    }

    /** ob_start() 回调。 */
    public static function filter(string $html): string
    {
        if ($html === '' || !self::enabled()) {
            return $html;
        }
        // 快速路径：整页没有中文（例如纯数字报表）直接返回
        if (preg_match('/[\x{4e00}-\x{9fff}]/u', $html) !== 1) {
            return $html;
        }
        if (!mb_check_encoding($html, 'UTF-8')) {
            return $html;
        }
        $dict = I18n::phraseDict();
        if ($dict === []) {
            return $html;
        }

        // 受保护区块：脚本、样式、预格式、代码、注释
        $re = '~<(script|style|pre|code)\b[^>]*>.*?</\1>|<!--.*?-->~is';
        // 日/韩 UI 里大量汉字写法与中文相同；只保护侧栏/顶栏，正文与面包屑仍走英文回退。
        if (in_array(I18n::locale(), ['ja-JP', 'ko-KR'], true)) {
            $re = '~<(script|style|pre|code)\b[^>]*>.*?</\1>|<aside[^>]*class="[^"]*app-sidebar[^"]*"[^>]*>.*?</aside>|<header[^>]*class="[^"]*app-header[^"]*"[^>]*>.*?</header>|<nav[^>]*class="[^"]*bottom-nav[^"]*"[^>]*>.*?</nav>|<!--.*?-->~is';
        }
        if (preg_match_all($re, $html, $m, PREG_OFFSET_CAPTURE) === false || $m[0] === []) {
            return self::translateSegment($html, $dict);
        }

        $out = '';
        $offset = 0;
        foreach ($m[0] as $hit) {
            [$block, $pos] = $hit;
            $out .= self::translateSegment(substr($html, $offset, $pos - $offset), $dict);
            $out .= $block;
            $offset = $pos + strlen($block);
        }
        return $out . self::translateSegment(substr($html, $offset), $dict);
    }

    /**
     * 一段"标签 + 文本"的混合片段。
     *
     * @param array<string,string> $dict
     */
    private static function translateSegment(string $seg, array $dict): string
    {
        if ($seg === '') {
            return '';
        }
        // 始终按标签切开，保证“整句词条”不会被 <span>/<b> 等内联标签拆散。
        $parts = preg_split('~(<[^>]+>)~u', $seg, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return self::translateText($seg, $dict);
        }
        foreach ($parts as $i => $part) {
            $parts[$i] = ($i % 2 === 1)
                ? self::translateTag($part, $dict)
                : self::translateText($part, $dict);
        }
        return implode('', $parts);
    }

    /**
     * 文本节点翻译：完整词条优先，只有没有完整命中时才运行动态量词规则。
     *
     * 这是为了避免 "中文原句包含 24 小时" 被规则先改成 "24 hours"，
     * 导致整句词条永远无法命中，最后留下 "ShareLink仅All者..." 这类混合文本。
     *
     * @param array<string,string> $dict
     */
    private static function translateText(string $text, array $dict): string
    {
        // 日语假名 / 韩语谚文已经是目标语言，不能再拿中文短语表做子串替换。
        if (preg_match('/[\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u', $text) === 1) {
            return $text;
        }
        $core = trim($text);
        if ($core !== '' && isset($dict[$core])) {
            return self::applyGlue(str_replace($core, $dict[$core], $text));
        }
        // 模板会把 ≤、— 等字符输出成 HTML 实体；匹配前先还原，否则整句永远命中不了。
        if (str_contains($text, '&')) {
            $plain = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $plainCore = trim($plain);
            if ($plainCore !== '' && isset($dict[$plainCore])) {
                return self::applyGlue($dict[$plainCore]);
            }
        }
        // 先做完整短语替换，再对剩余的中文量词套规则；顺序不能反。
        $out = self::applyGlue(self::applyPatterns(strtr($text, $dict)));
        if (self::$debugResidual && preg_match('/[\x{4e00}-\x{9fff}]/u', $out) === 1) {
            // 记录「源文本 => 译文」，用于区分「确实没翻」与「只剩品牌名」。
            $source = trim($text);
            if ($source !== '') {
                self::$residuals[$source] = $out;
            }
        }
        return $out;
    }


    private const GLUE = [
        '/(?<=[A-Za-z0-9\)\]]) ?与 ?(?=[A-Za-z0-9\(\[])/u' => ' and ',
        '/(?<=[A-Za-z0-9\)\]]) ?及 ?(?=[A-Za-z0-9\(\[])/u' => ' and ',
        '/(?<=[A-Za-z0-9\)\]]) ?和 ?(?=[A-Za-z0-9\(\[])/u' => ' and ',
        '/(?<=[A-Za-z0-9\)\]]) ?或 ?(?=[A-Za-z0-9\(\[])/u' => ' or ',
    ];

    /**
     * 动态模板：只处理"数字 + 中文量词"的短片段。
     *
     * 先用一条合并正则快速排除 95% 的文本节点，命中后才执行有序规则，
     * 避免在 100 KB 的整页缓冲上做 20 多次全量 preg_replace。
     */
    private static function applyPatterns(string $text): string
    {
        if (preg_match('/\d+\s*(?:条|件|单|个|家|人|次|天|小时|分钟|个月|页|秒|折)/u', $text) !== 1) {
            return $text;
        }
        $rules = I18n::patternRules();
        if ($rules === []) {
            return $text;
        }
        $out = preg_replace(array_keys($rules), array_values($rules), $text);
        return $out ?? $text;
    }

    /**
     * 连词粘合 + 空白归一（在 strtr 之后执行）。
     *
     * 词条里大量"带前导/尾随空格的连接词"（如 '与' => ' and '），拼到已有空格的
     * 句子里会产生双空格、标点前空格。HTML 本身折叠空白，这里统一收干净，
     * 避免出现 "Total  12  records ," 这类脏输出。
     */
    private static function applyGlue(string $text): string
    {
        $out = $text;
        if (preg_match('/[与及和或]/u', $out) === 1) {
            $out = preg_replace(array_keys(self::GLUE), array_values(self::GLUE), $out) ?? $out;
        }
        if (str_contains($out, '  ') || preg_match('/ [,.;:!?)]/u', $out) === 1 || preg_match('/\( /u', $out) === 1) {
            $out = preg_replace('/ {2,}/u', ' ', $out) ?? $out;
            $out = preg_replace('/ +([,.;:!?])/u', '$1', $out) ?? $out;
            $out = preg_replace('/\(\s+/u', '(', $out) ?? $out;
            $out = preg_replace('/\s+\)/u', ')', $out) ?? $out;
        }
        return $out;
    }

    /**
     * 标签只翻译展示型属性；value/name/id/class/data-* 保持原样。
     *
     * @param array<string,string> $dict
     */
    private static function translateTag(string $tag, array $dict): string
    {
        $result = preg_replace_callback(
            '~\b(placeholder|title|aria-label|alt|content)="([^"]*)"~iu',
            static function (array $m) use ($dict): string {
                if (preg_match('/[\x{4e00}-\x{9fff}]/u', $m[2]) !== 1) {
                    return $m[0];
                }
                return $m[1] . '="' . self::translateText($m[2], $dict) . '"';
            },
            $tag
        );
        return $result ?? $tag;
    }

    /**
     * 统计一段 HTML 里剩余的中文字符数，供 bin/i18n-extract.php 做覆盖率验收。
     */
    public static function chineseCharCount(string $html): int
    {
        if (preg_match_all('/[\x{4e00}-\x{9fff}]/u', $html, $m) === false) {
            return 0;
        }
        return count($m[0]);
    }
}
