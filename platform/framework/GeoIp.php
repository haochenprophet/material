<?php
declare(strict_types=1);

/**
 * 轻量 IP 归属地解析：把当前请求 IP 变成 ISO-3166-1 alpha-2 国家代码。
 *
 * 数据来源（优先级从高到低，全部可配置，任一可用即可）：
 *   1. GEO_COUNTRY 环境变量 / $_SERVER['GEO_COUNTRY']
 *      —— 推荐：Nginx geoip2 模块 `fastcgi_param GEO_COUNTRY $geoip2_data_country_code;`
 *         或容器启动时注入，性能最好且客户端无法伪造；
 *   2. 可信 CDN 请求头（Cloudflare 的 CF-IPCountry 等）；
 *   3. PECL geoip 扩展；
 *   4. 本机 GeoLite2 数据库（装了 composer geoip2/geoip2 才生效）。
 *
 * 全部失败返回 null，语言回退到浏览器 Accept-Language。
 * 请求路径里不做任何外网 HTTP 查询。
 */
final class GeoIp
{
    public static function isPrivateIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return true;
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    public static function country(): ?string
    {
        $cfg = (array) (I18n::config()['geo'] ?? []);
        if (($cfg['enabled'] ?? false) !== true) {
            return null;
        }

        // 1) 环境变量 / FastCGI 参数
        $envKey = (string) ($cfg['env'] ?? 'GEO_COUNTRY');
        $value = getenv($envKey);
        if ($value === false || $value === '') {
            $value = $_SERVER[$envKey] ?? '';
        }
        $cc = self::normalizeCountry((string) $value);
        if ($cc !== null) {
            return $cc;
        }

        // 2) CDN 边缘国家头（仅影响界面语言，不参与鉴权）
        if (($cfg['trust_headers'] ?? false) === true) {
            foreach ((array) ($cfg['headers'] ?? []) as $header) {
                $cc = self::normalizeCountry((string) ($_SERVER[$header] ?? ''));
                if ($cc !== null) {
                    return $cc;
                }
            }
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip === '' || self::isPrivateIp($ip)) {
            return null;
        }

        // 3) PECL geoip
        if (function_exists('geoip_country_code_by_name')) {
            $code = @geoip_country_code_by_name($ip);
            if (is_string($code)) {
                $cc = self::normalizeCountry($code);
                if ($cc !== null) {
                    return $cc;
                }
            }
        }

        // 4) 本机 GeoLite2
        $mmdb = (string) ($cfg['mmdb'] ?? '');
        if ($mmdb !== '' && is_file($mmdb) && class_exists('\GeoIp2\Database\Reader')) {
            try {
                $reader = new \GeoIp2\Database\Reader($mmdb);
                return self::normalizeCountry((string) $reader->country($ip)->country->isoCode);
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * 收敛成两位大写国家代码；无效返回 null。
     * 兼容 "CN" / "cn" / "CHN" 等写法。
     */
    public static function normalizeCountry(string $value): ?string
    {
        $value = strtoupper(trim($value));
        if ($value === '' || $value === 'XX' || $value === 'T1' || $value === 'UNKNOWN') {
            return null;
        }
        if (preg_match('/^[A-Z]{2}$/', $value) === 1) {
            return $value;
        }
        $map = (array) (I18n::config()['country_alpha3'] ?? []);
        return isset($map[$value]) ? (string) $map[$value] : null;
    }

    public static function localeForCountry(string $country): ?string
    {
        $map = (array) (I18n::config()['country_locale'] ?? []);
        $locale = $map[strtoupper($country)] ?? null;
        return is_string($locale) && I18n::isSupported($locale) ? $locale : null;
    }
}
