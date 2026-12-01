<?php
declare(strict_types=1);

/**
 * 多语言运行时。
 *
 * 语言决策顺序（越靠前优先级越高）：
 *   1. ?lang=xx            用户/外部链接显式指定，并写入 Cookie
 *   2. Cookie             用户点过切换器后的选择，长期记住
 *   3. 登录用户注册国家      $_SESSION['auth_user']['country']（或 user_country / USER_COUNTRY）
 *   4. IP 归属地            GeoIp::country() → config country_locale
 *   5. Accept-Language     浏览器首选语言
 *   6. default             默认语言
 *
 * 设计要点：
 *   - 零依赖：词典是普通 PHP 数组，OPcache 直接复用；不引入 composer/intl 硬依赖；
 *   - 低开销：每请求一次 include（构建期预合并），查找是一次数组下标；
 *   - 安全回退：缺词回落到 fallback，绝不把裸键名输出给终端用户；
 *   - 无脚本依赖：切换器用 <details> + 普通链接，禁用 JS 仍可用。
 *
 * @see config/i18n.php
 * @see framework/i18n-helpers.php
 * @see framework/GeoIp.php
 */
final class I18n
{
    private const ROOT = __DIR__ . '/../i18n';

    /** @var array<string,mixed>|null */
    private static ?array $config = null;

    private static string $locale = '';
    private static string $source = 'default';
    private static bool $booted = false;
    private static ?array $dict = null;
    private static ?array $own = null;
    /** @var array<string,array<string,string>> */
    private static array $files = [];
    /** @var array<string,array<string,string>> 正文短语词典，按语种缓存 */
    private static array $phraseFiles = [];
    /** @var array<string,string>|null 当前语言合并后的短语表 */
    private static ?array $phraseDict = null;
    /** @var array<string,string>|null 动态模板规则 */
    private static ?array $patternRules = null;
    private static ?string $cleanUrl = null;

    // ---------------------------------------------------------------- 配置

    /** @return array<string,mixed> */
    public static function config(): array
    {
        if (self::$config === null) {
            /** @var array<string,mixed> $cfg */
            $cfg = require dirname(__DIR__) . '/config/i18n.php';
            self::$config = $cfg;
        }
        return self::$config;
    }

    /** @return array<string,array<string,string>> */
    public static function locales(): array
    {
        return (array) self::config()['locales'];
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::locales());
    }

    public static function isSupported(string $code): bool
    {
        return isset(self::locales()[$code]);
    }

    public static function nativeName(string $code): string
    {
        return (string) (self::locales()[$code]['native'] ?? $code);
    }

    public static function englishName(string $code): string
    {
        return (string) (self::locales()[$code]['english'] ?? $code);
    }

    // ---------------------------------------------------------------- 启动

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        self::$locale = self::detect();
        self::applyHeaders();
    }

    /** 本次请求的语言是由哪一环决定的，便于排障（X-Lang-Source）。 */
    public static function source(): string
    {
        return self::$source;
    }

    private static function detect(): string
    {
        $cfg = self::config();

        // 1. 显式参数
        $asked = self::normalize((string) ($_GET[$cfg['param']] ?? ''));
        if ($asked !== '') {
            self::$source = 'param';
            return $asked;
        }

        // 2. 用户此前的手动选择
        $asked = self::normalize((string) ($_COOKIE[$cfg['cookie']] ?? ''));
        if ($asked !== '') {
            self::$source = 'cookie';
            return $asked;
        }

        // 3. 登录用户注册的国家/地区
        $userCountry = self::userCountry();
        if ($userCountry !== null) {
            $locale = GeoIp::localeForCountry($userCountry);
            if ($locale !== null) {
                self::$source = 'user';
                return $locale;
            }
        }

        // 4. IP 归属地
        if ((bool) ($cfg['geo']['enabled'] ?? false)) {
            $country = GeoIp::country();
            if ($country !== null) {
                $locale = GeoIp::localeForCountry($country);
                if ($locale !== null) {
                    self::$source = 'geo';
                    return $locale;
                }
            }
        }

        // 5. 浏览器语言
        $header = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
        if ($header !== '') {
            $asked = self::fromAcceptLanguage($header);
            if ($asked !== '') {
                self::$source = 'accept';
                return $asked;
            }
        }

        // 6. 默认
        self::$source = 'default';
        $default = (string) $cfg['default'];
        return self::isSupported($default) ? $default : 'en-US';
    }

    /**
     * 登录用户注册国家。Auth 目前是演示实现，这里同时兼容三种写法，
     * 生产接入 users 表后只需登录时把 country 写进会话即可，无需改这里。
     */
    private static function userCountry(): ?string
    {
        $candidates = [
            $_SESSION['auth_user']['country'] ?? '',
            $_SESSION['auth_user']['region'] ?? '',
            $_SESSION['user_country'] ?? '',
            defined('USER_COUNTRY') ? (string) constant('USER_COUNTRY') : '',
        ];
        foreach ($candidates as $value) {
            $cc = GeoIp::normalizeCountry((string) $value);
            if ($cc !== null) {
                return $cc;
            }
        }
        return null;
    }

    public static function normalize(string $tag): string
    {
        $tag = trim($tag);
        if ($tag === '' || strlen($tag) > 16) {
            return '';
        }
        if (($p = strpos($tag, ';')) !== false) {
            $tag = substr($tag, 0, $p);
        }
        $tag = str_replace('_', '-', $tag);

        foreach (self::locales() as $code => $meta) {
            if (strcasecmp($code, $tag) === 0) {
                return $code;
            }
        }
        // 别名：zh-Hant / zh-HK / zh-MO → zh-TW；zh-Hans / zh-SG → zh-CN。
        // 必须在「按语言前缀匹配」之前，否则 zh-HK 会命中排在更前的 zh-CN。
        foreach ((array) (self::config()['aliases'] ?? []) as $alias => $target) {
            $alias = (string) $alias;
            $target = (string) $target;
            if ($alias === '' || !self::isSupported($target)) {
                continue;
            }
            if (strcasecmp($alias, $tag) === 0 || str_starts_with(strtolower($tag), strtolower($alias) . '-')) {
                return $target;
            }
        }
        $lang = strtolower((string) strtok($tag, '-'));
        if ($lang === '') {
            return '';
        }
        foreach (self::locales() as $code => $meta) {
            if (strtolower((string) strtok($code, '-')) === $lang) {
                return $code;
            }
        }
        return '';
    }

    private static function fromAcceptLanguage(string $header): string
    {
        $best = '';
        $score = -1.0;
        foreach (explode(',', $header) as $part) {
            $bits = explode(';', trim($part));
            $tag = trim($bits[0]);
            if ($tag === '' || $tag === '*') {
                continue;
            }
            $q = 1.0;
            if (isset($bits[1]) && preg_match('/q\s*=\s*([0-9.]+)/i', $bits[1], $m) === 1) {
                $q = (float) $m[1];
            }
            if ($q <= $score) {
                continue;
            }
            $hit = self::normalize($tag);
            if ($hit !== '') {
                $best = $hit;
                $score = $q;
            }
        }
        return $best;
    }

    private static function applyHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        $cfg = self::config();

        // 只有用户显式选择才写 Cookie：地域/资料自动切换不落地，
        // 这样用户出差或资料更新后语言能自动跟随。
        if (self::$source === 'param') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
            setcookie((string) $cfg['cookie'], self::$locale, [
                'expires'  => time() + (int) $cfg['cookie_ttl'],
                'path'     => '/',
                'secure'   => $https,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        header('Content-Language: ' . self::$locale);
        header('Vary: Accept-Language, Cookie', false);
        if (defined('APP_DEBUG') && APP_DEBUG) {
            header('X-Lang-Source: ' . self::$source);
        }
    }

    // ---------------------------------------------------------------- 词典

    public static function locale(): string
    {
        if (!self::$booted) {
            self::boot();
        }
        return self::$locale;
    }

    /** @return array<string,string> */
    public static function dict(): array
    {
        if (self::$dict === null) {
            $compiled = self::compiledPath(self::locale());
            if ($compiled !== null && is_file($compiled)) {
                /** @var array<string,string>|false $merged */
                $merged = include $compiled;
                if (is_array($merged) && $merged !== []) {
                    return self::$dict = $merged;
                }
            }
            self::$dict = self::own() + self::load((string) self::config()['fallback']);
        }
        return self::$dict;
    }

    /** @return array<string,string> */
    private static function own(): array
    {
        if (self::$own === null) {
            self::$own = self::load(self::locale());
        }
        return self::$own;
    }

    /** @return array<string,string> */
    private static function load(string $code): array
    {
        if (isset(self::$files[$code])) {
            return self::$files[$code];
        }
        $code = self::isSupported($code) ? $code : (string) self::config()['fallback'];
        /** @var array<string,string> $data */
        $data = self::uiDict($code);
        return self::$files[$code] = $data;
    }

    /**
     * 读取某语种的 UI 词典（基础文件 + locales/extra 增量补词）。
     * 增量文件只放新增/覆盖键，避免每次补翻译都重写整份词典。
     *
     * @return array<string,string>
     */
    public static function uiDict(string $code): array
    {
        $file = self::ROOT . '/locales/' . $code . '.php';
        $data = is_file($file) ? include $file : [];
        if (!is_array($data)) {
            $data = [];
        }
        $extra = self::ROOT . '/locales/extra/' . $code . '.php';
        if (is_file($extra)) {
            $patch = include $extra;
            if (is_array($patch)) {
                $data = $patch + $data;
            }
        }
        /** @var array<string,string> $data */
        return $data;
    }

    private static function compiledPath(string $code): ?string
    {
        $dir = (string) (self::config()['cache_dir'] ?? '');
        return $dir === '' ? null : rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $code . '.php';
    }

    /**
     * @param array<string,string|int|float> $args
     */
    public static function t(string $key, array $args = []): string
    {
        $text = self::dict()[$key] ?? $key;
        if ($args === []) {
            return $text;
        }
        $map = [];
        foreach ($args as $name => $value) {
            $map['{' . $name . '}'] = (string) $value;
        }
        return strtr($text, $map);
    }

    /**
     * @param array<string,string|int|float> $args
     */
    public static function e(string $key, array $args = []): string
    {
        return CuiHtml::e(self::t($key, $args));
    }

    public static function has(string $key): bool
    {
        return isset(self::dict()[$key]);
    }

    // ------------------------------------------------------------ 语言切换

    public static function dir(): string
    {
        return (string) (self::locales()[self::locale()]['dir'] ?? 'ltr');
    }

    public static function isRtl(): bool
    {
        return self::dir() === 'rtl';
    }

    /** 当前页绝对地址（去掉 lang 参数）。 */
    public static function cleanUrl(): string
    {
        if (self::$cleanUrl !== null) {
            return self::$cleanUrl;
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $query = [];
        $raw = (string) (parse_url($uri, PHP_URL_QUERY) ?: '');
        $param = (string) self::config()['param'];
        if ($raw !== '') {
            foreach (explode('&', $raw) as $pair) {
                if ($pair === '') {
                    continue;
                }
                $name = urldecode((string) strtok($pair, '='));
                if ($name === $param) {
                    continue;
                }
                // 不把外站地址/协议相对地址带进 hreflang 与切换链接：
                // 既避免回显攻击者构造的 return=，也避免生成指向站外的多语言链接。
                $value = urldecode((string) substr($pair, strlen($name) + 1));
                if (preg_match('~^(?:[a-z][a-z0-9+.\-]*:)?//~i', trim($value)) === 1) {
                    continue;
                }
                if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                    continue;
                }
                $query[] = $pair;
            }
        }
        $url = $path . ($query === [] ? '' : '?' . implode('&', $query));
        return self::$cleanUrl = Cui::absoluteUrl($url);
    }

    public static function urlFor(string $code): string
    {
        $base = self::cleanUrl();
        $sep = str_contains($base, '?') ? '&' : '?';
        return $base . $sep . (string) self::config()['param'] . '=' . rawurlencode($code);
    }

    /**
     * 顶部语言菜单：<details> 原生下拉，无内联脚本，禁用 JS 仍可用。
     */
    public static function switcher(string $class = 'lang-switch'): string
    {
        $current = self::locale();
        $html = '<details class="' . CuiHtml::e($class) . '">';
        $html .= '<summary class="lang-current" title="' . self::e('aria.language') . '" aria-label="' . self::e('aria.language') . '">';
        $html .= '<span class="lang-code">' . CuiHtml::e(strtoupper((string) strtok($current, '-'))) . '</span>';
        $html .= '<span class="lang-name">' . CuiHtml::e(self::nativeName($current)) . '</span>';
        $html .= '</summary><div class="lang-menu" role="menu">';
        foreach (self::locales() as $code => $meta) {
            $active = $code === $current;
            $html .= '<a role="menuitem" href="' . CuiHtml::e(self::urlFor($code)) . '" hreflang="' . CuiHtml::e($code)
                . '" lang="' . CuiHtml::e($code) . '"' . ($active ? ' class="active" aria-current="true"' : '') . '>'
                . '<span class="lang-code">' . CuiHtml::e(strtoupper((string) strtok($code, '-'))) . '</span>'
                . '<span class="lang-label">' . CuiHtml::e((string) $meta['native']) . '</span>'
                . '<span class="lang-en">' . CuiHtml::e((string) $meta['english']) . '</span></a>';
        }
        return $html . '</div></details>';
    }

    /**
     * 侧边栏/移动端菜单用的语言区块（与顶部菜单同一份数据）。
     */
    public static function menuSection(): string
    {
        $current = self::locale();
        $html = '<details class="side-lang" open><summary class="side-group-title">'
            . self::e('layout.language') . '</summary>';
        foreach (self::locales() as $code => $meta) {
            $active = $code === $current;
            $html .= '<a class="side-item' . ($active ? ' active' : '') . '" href="' . CuiHtml::e(self::urlFor($code))
                . '" hreflang="' . CuiHtml::e($code) . '" lang="' . CuiHtml::e($code) . '"'
                . ($active ? ' aria-current="true"' : '') . '>'
                . Cui::icon('scan') . '<span>' . CuiHtml::e((string) $meta['native']) . '</span></a>';
        }
        return $html . '</details>';
    }

    /** hreflang 互指 + x-default。 */
    public static function headLinks(): string
    {
        if (!(bool) (self::config()['hreflang'] ?? false)) {
            return '';
        }
        $out = '';
        foreach (self::codes() as $code) {
            $out .= '<link rel="alternate" hreflang="' . CuiHtml::e($code) . '" href="' . CuiHtml::e(self::urlFor($code)) . '">';
        }
        return $out . '<link rel="alternate" hreflang="x-default" href="' . CuiHtml::e(self::cleanUrl()) . '">';
    }

    /**
     * 注入前端可用的语言元数据（带 CSP nonce）。
     *
     * @param list<string> $keys
     */
    public static function jsPayload(array $keys = []): string
    {
        $payload = ['locale' => self::locale(), 'dir' => self::dir(), 'source' => self::$source, 't' => []];
        foreach ($keys as $key) {
            $payload['t'][$key] = self::t($key);
        }
        return '<script nonce="' . CuiHtml::e(Cui::cspNonce()) . '">window.__I18N='
            . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
    }

    // ---------------------------------------------------------- 正文短语词典

    /** 源语言（正文原文的语言，通常是 zh-CN）。 */
    public static function sourceLocale(): string
    {
        return (string) (self::config()['default'] ?? 'zh-CN');
    }

    /**
     * 读取某个语种的正文短语词典（中文原文 => 译文）。
     *
     * @return array<string,string>
     */
    public static function loadPhrases(string $locale): array
    {
        if (isset(self::$phraseFiles[$locale])) {
            return self::$phraseFiles[$locale];
        }
        $file = self::ROOT . '/phrases/' . $locale . '.php';
        $data = is_file($file) ? include $file : [];
        if (!is_array($data)) {
            $data = [];
        }
        $extraFile = self::ROOT . '/phrases/extra/' . $locale . '.php';
        if (is_file($extraFile)) {
            $extra = include $extraFile;
            if (is_array($extra)) { $data = $extra + $data; }
        }
        /** @var array<string,string> $data */
        return self::$phraseFiles[$locale] = $data;
    }

    /**
     * 当前语言的正文短语表：本语言 + 回退语言合并（本语言优先），
     * 构建期可预合并到 i18n/cache/phrases.<locale>.php。
     *
     * @return array<string,string>
     */
    public static function phraseDict(): array
    {
        if (self::$phraseDict !== null) {
            return self::$phraseDict;
        }
        $locale = self::locale();
        if (($compiled = self::compiledPath('phrases.' . $locale)) !== null && is_file($compiled)) {
            /** @var array<string,string>|false $merged */
            $merged = include $compiled;
            if (is_array($merged) && $merged !== []) {
                return self::$phraseDict = $merged;
            }
        }
        $own = self::loadPhrases($locale);
        $fallback = self::loadPhrases((string) self::config()['fallback']);
        return self::$phraseDict = $own + $fallback;
    }

    /**
     * 当前语言的动态文案规则（有序正则），用于"共 12 条""3 个工作日"这类
     * 数字插值。只有存在 `phrases/patterns.<locale>.php` 才启用；
     * 不回退英文规则——否则已翻译成日/德等语言的量词会被英文模板再次改写
     * （例如日文「0 件」被 en 的 `\d+ 件` 规则改成 "0 items"）。
     *
     * @return array<string,string>
     */
    public static function patternRules(): array
    {
        if (self::$patternRules !== null) {
            return self::$patternRules;
        }
        $locale = self::locale();
        $file = self::ROOT . '/phrases/patterns.' . $locale . '.php';
        $data = is_file($file) ? include $file : [];
        if (!is_array($data)) {
            $data = [];
        }
        /** @var array<string,string> $data */
        return self::$patternRules = $data;
    }

    // ---------------------------------------------------------------- 格式

    public static function number(float|int $value, int $decimals = 0): string
    {
        if (class_exists('NumberFormatter')) {
            static $cache = [];
            $key = self::locale() . ':' . $decimals;
            $cache[$key] ??= new NumberFormatter(self::locale(), NumberFormatter::DECIMAL);
            $out = $cache[$key]->format($value);
            if ($out !== false) {
                return $out;
            }
        }
        return number_format($value, $decimals, '.', ',');
    }

    public static function money(float|int|string $value): string
    {
        $amount = is_numeric($value) ? (float) $value : 0.0;
        $currency = (string) (self::locales()[self::locale()]['currency'] ?? 'CNY');
        if (class_exists('NumberFormatter')) {
            static $cache = [];
            $cache[$currency] ??= new NumberFormatter(self::locale(), NumberFormatter::CURRENCY);
            $out = $cache[$currency]->formatCurrency($amount, $currency);
            if ($out !== false) {
                return $out;
            }
        }
        return $currency . ' ' . number_format($amount, 2, '.', ',');
    }

    /** CLI/测试用。 */
    public static function reset(?string $locale = null): void
    {
        self::$dict = null;
        self::$own = null;
        self::$files = [];
        self::$phraseFiles = [];
        self::$phraseDict = null;
        self::$patternRules = null;
        self::$cleanUrl = null;
        if ($locale === null) {
            self::$booted = false;
            self::$source = 'default';
        } else {
            self::$booted = true;
            self::$locale = $locale;
        }
    }
}
