<?php
declare(strict_types=1);

/**
 * 页面外壳。四套布局：app（买家/卖家/后台）、pda、auth、print（预留）。
 * 只输出 HTML 骨架，具体内容由页面 view 调用组件类生成。
 */
final class CuiLayout
{
    private static string $layout = 'app';
    private static string $variant = 'buyer';
    private static string $active = '';
    /** 正文翻译层的输出缓冲层级，0 表示未启用 */
    private static int $bufferLevel = 0;

    /**
     * @param array{title?:string, active?:string, variant?:string, layout?:string, description?:string} $o
     */
    public static function start(array $o = []): void
    {
        // 正文翻译层：非源语言时把整页 HTML 缓冲起来，输出前统一做短语替换。
        // 源语言（zh-CN）不启用，零开销。
        if (PhraseTranslator::enabled() && self::$bufferLevel === 0) {
            self::$bufferLevel = ob_get_level();
            ob_start([PhraseTranslator::class, 'filter']);
        }
        $title = (string) ($o['title'] ?? APP_NAME);
        $active = (string) ($o['active'] ?? '');
        $variant = (string) ($o['variant'] ?? 'buyer');
        $layout = (string) ($o['layout'] ?? 'app');
        $description = (string) ($o['description'] ?? t('layout.description'));
        $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        $robots = (string) ($o['robots'] ?? self::robotsForPath($path));
        $canonical = (string) ($o['canonical'] ?? Cui::absoluteUrl($path));

        self::$layout = $layout;
        self::$variant = $variant;
        self::$active = $active;

        $bodyClass = 'layout-' . $layout . ' variant-' . $variant;
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo '<!doctype html><html lang="' . CuiHtml::e(I18n::locale()) . '" dir="' . CuiHtml::e(I18n::dir()) . '"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';
        // 多语言 SEO：hreflang 互指 + x-default
        echo I18n::headLinks();
        echo '<meta name="theme-color" content="' . CuiHtml::e(CuiTheme::themeColor()) . '">';
        echo '<meta name="description" content="' . CuiHtml::e($description) . '">';
        echo '<link rel="canonical" href="' . CuiHtml::e($canonical) . '">';
        echo '<meta name="robots" content="' . CuiHtml::e($robots) . '">';
        echo '<meta property="og:type" content="website">';
        echo '<meta property="og:site_name" content="' . CuiHtml::e(APP_NAME) . '">';
        echo '<meta property="og:title" content="' . CuiHtml::e($title) . '">';
        echo '<meta property="og:description" content="' . CuiHtml::e($description) . '">';
        echo '<meta property="og:url" content="' . CuiHtml::e($canonical) . '">';        echo '<meta name="twitter:card" content="summary">';
        echo '<meta name="csrf-token" content="' . CuiHtml::e(Cui::csrf()) . '">';
        echo '<meta name="app-version" content="' . CuiHtml::e(APP_VERSION) . '">';
        echo '<meta name="release-id" content="' . CuiHtml::e(APP_RELEASE_ID) . '">';
        echo '<title>' . CuiHtml::e($title) . ' · ' . CuiHtml::e(APP_NAME) . '</title>';
        echo '<link rel="stylesheet" href="' . CuiHtml::e(Cui::asset('css/app.css')) . '">';
        echo '<link rel="stylesheet" href="' . CuiHtml::e(Cui::asset('css/app-extra.css')) . '">';
        echo '<link rel="stylesheet" href="' . CuiHtml::e(Cui::asset('css/role-avatar.css')) . '">';
        echo '<link rel="stylesheet" href="' . CuiHtml::e(Cui::asset('css/spec-facets.css')) . '">';
        echo '<link rel="stylesheet" href="' . CuiHtml::e(Cui::asset('css/i18n.css')) . '">';
        echo '<link rel="manifest" href="' . CuiHtml::e(Cui::url('/manifest.webmanifest')) . '">';
        echo '<link rel="icon" type="image/svg+xml" href="' . CuiHtml::e(Cui::asset('img/app-icon.svg')) . '">';
        echo '<link rel="apple-touch-icon" href="' . CuiHtml::e(Cui::asset('img/app-icon.svg')) . '">';
        echo '</head><body class="' . CuiHtml::e($bodyClass) . '" data-release="' . CuiHtml::e(APP_RELEASE_ID) . '" data-version="' . CuiHtml::e(APP_VERSION) . '">';
        echo CuiIcon::sprite();
        echo '<a class="skip-link" href="#main">' . te('layout.skip') . '</a>';

        if ($layout === 'app') {
            echo '<div class="app-shell">';
            echo CuiSidebar::render($active, $variant);
            echo '<div class="app-main-wrap">';
            echo CuiHeader::render((string) ($_GET['q'] ?? ''), $active);
            echo CuiCustomerContext::render($variant, $active);
            echo '<main id="main" class="app-main" tabindex="-1">';
        } elseif ($layout === 'pda') {
            echo CuiCustomerContext::render($variant, $active);
            echo '<main id="main" class="pda-main" tabindex="-1">';
        } else {
            echo '<main id="main" class="auth-main" tabindex="-1">';
        }
    }

    public static function end(): void
    {
        if (self::$layout === 'app') {
            echo '<footer class="app-footer">' . CuiHtml::e(APP_NAME) . ' · v' . CuiHtml::e(APP_VERSION) . ' · release ' . CuiHtml::e(APP_RELEASE_ID) . ' · <a href="' . Cui::url('/accessibility') . '">' . te('layout.accessibility') . '</a></footer>';
            echo '</main>';
            echo CuiBottomNav::render(self::$active, self::$variant);
            echo '</div></div>';
        } else {
            echo '</main>';
        }
        if (self::$layout === 'app') { echo IssueFeedbackFab::render(); }
        echo '<div id="toast" class="toast" role="status" aria-live="polite"></div>';
        echo I18n::jsPayload(['layout.skip', 'layout.language']);
        echo '<script src="' . CuiHtml::e(Cui::asset('js/app.js')) . '" defer></script>';
        echo '<script src="' . CuiHtml::e(Cui::asset('js/rich-editor.js')) . '" defer></script>';
        echo '<script src="' . CuiHtml::e(Cui::asset('js/trade.js')) . '" defer></script>';
        echo '<script src="' . CuiHtml::e(Cui::asset('js/commerce.js')) . '" defer></script>';
        echo '<script src="' . CuiHtml::e(Cui::asset('js/demand-chunk-upload.js')) . '" defer></script>';
        echo '<script src="' . CuiHtml::e(Cui::asset('js/pwa.js')) . '" defer></script>';
        echo '</body></html>';

        // 结束正文翻译缓冲：此时整页已生成，一次性翻译后输出。
        if (self::$bufferLevel > 0 && ob_get_level() > self::$bufferLevel) {
            ob_end_flush();
            self::$bufferLevel = 0;
        }
    }

    /** 公开页默认可索引；内部搜索和私有工作台不进入 Google 索引。 */
    public static function robotsForPath(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        if (preg_match('#^/search(?:/|$)#', $path) === 1) {
            return 'noindex,follow';
        }
        if (preg_match('#^/(admin|account|buyer|seller|orders|finance|messages|files|tasks|checkout|payment|login|register|settings|trace|inventory|supply-chain|customers|leads|analytics|support|suppliers|workbench|materials|scale|issues|rnd)(?:/|$)#', $path) === 1) {
            return 'noindex,nofollow';
        }
        if (preg_match('#^/enterprise/(materials|followup)(?:/|$)#', $path) === 1) {
            return 'noindex,nofollow';
        }
        return 'index,follow';
    }
}
