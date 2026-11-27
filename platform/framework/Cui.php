<?php
declare(strict_types=1);

/**
 * 全局 UI 门面：URL、资源版本、图标、CSRF、金额格式。
 * 页面/组件只调用这里，不直接拼路径。
 */
final class Cui
{
    public static function version(): string
    {
        return APP_VERSION;
    }

    public static function release(): string
    {
        return APP_RELEASE_ID;
    }

    public static function url(string $path = '/'): string
    {
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $path = '/' . ltrim($path, '/');
        return APP_BASE_URL . $path;
    }

    /** 绝对 URL，用于 canonical / OG / JSON-LD / sitemap。 */
    public static function absoluteUrl(string $path = '/'): string
    {
        $url = self::url($path);
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        // Host 头只能作为严格校验后的 URL 主机，防止 Host header 注入 canonical/sitemap/JSON-LD。
        if ($host === '' || preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/', $host) !== 1) {
            return $url;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
        return ($https ? 'https://' : 'http://') . $host . $url;
    }

    /** 仅允许站内绝对路径，拒绝协议相对、反斜杠、控制字符与 CRLF。 */
    public static function safeInternalPath(string $path, string $fallback = '/'): string
    {
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
            return $fallback;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return $fallback;
        }
        return $path;
    }

    public static function asset(string $path): string
    {
        $rel = ltrim($path, '/');
        $version = APP_VERSION;
        $file = PLATFORM_PATH . '/public/assets/' . $rel;
        if (is_file($file)) {
            $mtime = filemtime($file);
            if ($mtime !== false) { $version .= '.' . $mtime; }
        }
        return self::url('/assets/' . $rel) . '?v=' . rawurlencode($version);
    }

    public static function icon(string $name, string $class = 'ic'): string
    {
        return CuiIcon::render($name, $class);
    }

    public static function csrf(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf'];
    }

    public static function cspNonce(): string
    {
        return defined('CSP_NONCE') ? (string) CSP_NONCE : '';
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . CuiHtml::e(self::csrf()) . '">';
    }

    public static function money(float|int|string $amount, string $unit = ''): string
    {
        $value = is_numeric($amount) ? (float) $amount : 0.0;
        $formatted = number_format($value, $value >= 100 ? 0 : 2);
        return '¥' . $formatted . ($unit !== '' ? ' <small>/' . CuiHtml::e($unit) . '</small>' : '');
    }

    public static function initials(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '?';
        }
        return mb_substr($name, 0, 1);
    }

    public static function isActive(string $active, string $key): bool
    {
        return $active === $key;
    }

    public static function flash(string $key, ?string $message = null): ?string
    {
        if ($message !== null) {
            $_SESSION['_flash'][$key] = $message;
            return null;
        }
        $value = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return is_string($value) ? $value : null;
    }

    public static function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
