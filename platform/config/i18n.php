<?php
declare(strict_types=1);

/**
 * 多语言配置。
 *
 * 新增语言只需两步：
 *   1. 复制 i18n/locales/en-US.php 为 i18n/locales/xx-XX.php 并翻译；
 *   2. 在下面 locales 数组里登记。
 * 不需要改路由、模板或任何组件。
 *
 * 约定：
 *   - default 是源语言（界面文案的原始语言），fallback 是缺词时的兜底语言。
 *   - 非中文语种缺词时回落到 en-US 而不是 zh-CN，避免"日文导航 + 中文正文"的
 *     混合体验。
 */
return [
    'default'  => 'zh-CN',
    'fallback' => 'en-US',

    'param'      => 'lang',
    'cookie'     => 'gwz_lang',
    'cookie_ttl' => 31536000,
    'cache_dir'  => dirname(__DIR__) . '/i18n/cache',

    'hreflang' => true,

    /**
     * Accept-Language / 旧链接里的语言别名 → 受支持语种。
     * 中文按书写系统区分：zh-Hant / zh-HK / zh-MO 走繁體，zh-Hans / zh-SG 走简体。
     */
    'aliases' => [
        'zh-Hant' => 'zh-TW', 'zh-TW' => 'zh-TW', 'zh-HK' => 'zh-TW', 'zh-MO' => 'zh-TW',
        'zh-Hans' => 'zh-CN', 'zh-CN' => 'zh-CN', 'zh-SG' => 'zh-CN',
    ],

    'locales' => [
        'zh-CN' => ['native' => '简体中文', 'english' => 'Chinese (Simplified)', 'dir' => 'ltr', 'currency' => 'CNY'],
        'zh-TW' => ['native' => '繁體中文', 'english' => 'Chinese (Traditional)', 'dir' => 'ltr', 'currency' => 'TWD'],
        'en-US' => ['native' => 'English',  'english' => 'English',                'dir' => 'ltr', 'currency' => 'USD'],
        'ja-JP' => ['native' => '日本語',    'english' => 'Japanese',               'dir' => 'ltr', 'currency' => 'JPY'],
        'ko-KR' => ['native' => '한국어',    'english' => 'Korean',                 'dir' => 'ltr', 'currency' => 'KRW'],
        'de-DE' => ['native' => 'Deutsch',  'english' => 'German',                 'dir' => 'ltr', 'currency' => 'EUR'],
        'fr-FR' => ['native' => 'Français', 'english' => 'French',                 'dir' => 'ltr', 'currency' => 'EUR'],
        'es-ES' => ['native' => 'Español',  'english' => 'Spanish',                'dir' => 'ltr', 'currency' => 'EUR'],
        'pt-BR' => ['native' => 'Português','english' => 'Portuguese (Brazil)',    'dir' => 'ltr', 'currency' => 'BRL'],
        'ru-RU' => ['native' => 'Русский',  'english' => 'Russian',                'dir' => 'ltr', 'currency' => 'RUB'],
        'ar-SA' => ['native' => 'العربية',  'english' => 'Arabic',                 'dir' => 'rtl', 'currency' => 'SAR'],
        'it-IT' => ['native' => 'Italiano', 'english' => 'Italian',                'dir' => 'ltr', 'currency' => 'EUR'],
        'hi-IN' => ['native' => 'हिन्दी',    'english' => 'Hindi',                  'dir' => 'ltr', 'currency' => 'INR'],
    ],

    /**
     * IP 归属地解析。
     *
     * 生产部署任选其一：
     *   a) Nginx geoip2：fastcgi_param GEO_COUNTRY $geoip2_data_country_code;
     *   b) CDN 边缘国家头（Cloudflare 的 CF-IPCountry 默认支持）；
     *   c) 本机 GeoLite2（装 composer geoip2/geoip2 后填 mmdb 路径）。
     * 全部不可用时自动降级到浏览器 Accept-Language，不会报错。
     */
    'geo' => [
        'enabled'       => true,
        'env'           => 'GEO_COUNTRY',
        'trust_headers' => true,
        'headers'       => ['HTTP_CF_IPCOUNTRY', 'HTTP_X_GEOIP_COUNTRY', 'HTTP_X_COUNTRY_CODE'],
        'mmdb'          => '',
    ],

    /** 国家/地区（ISO alpha-2）→ 语言。 */
    'country_locale' => [
        'CN' => 'zh-CN', 'TW' => 'zh-TW', 'HK' => 'zh-TW', 'MO' => 'zh-TW',

        'US' => 'en-US', 'GB' => 'en-US', 'AU' => 'en-US', 'CA' => 'en-US', 'NZ' => 'en-US',
        'IE' => 'en-US', 'SG' => 'en-US', 'PH' => 'en-US', 'MY' => 'en-US', 'ZA' => 'en-US',
        'NG' => 'en-US', 'KE' => 'en-US', 'GH' => 'en-US', 'PK' => 'en-US', 'BD' => 'en-US',
        'LK' => 'en-US', 'MT' => 'en-US', 'CY' => 'en-US', 'MU' => 'en-US',

        'JP' => 'ja-JP', 'KR' => 'ko-KR',

        'DE' => 'de-DE', 'AT' => 'de-DE', 'CH' => 'de-DE', 'LI' => 'de-DE',

        'FR' => 'fr-FR', 'BE' => 'fr-FR', 'LU' => 'fr-FR', 'MC' => 'fr-FR', 'SN' => 'fr-FR',
        'CI' => 'fr-FR', 'CM' => 'fr-FR', 'ML' => 'fr-FR', 'BF' => 'fr-FR', 'NE' => 'fr-FR',
        'TG' => 'fr-FR', 'BJ' => 'fr-FR', 'GA' => 'fr-FR', 'CG' => 'fr-FR', 'CD' => 'fr-FR',

        'ES' => 'es-ES', 'MX' => 'es-ES', 'AR' => 'es-ES', 'CL' => 'es-ES', 'CO' => 'es-ES',
        'PE' => 'es-ES', 'VE' => 'es-ES', 'UY' => 'es-ES', 'PY' => 'es-ES', 'BO' => 'es-ES',
        'EC' => 'es-ES', 'GT' => 'es-ES', 'CR' => 'es-ES', 'PA' => 'es-ES', 'DO' => 'es-ES',
        'HN' => 'es-ES', 'SV' => 'es-ES', 'NI' => 'es-ES', 'PR' => 'es-ES', 'CU' => 'es-ES',

        'BR' => 'pt-BR', 'PT' => 'pt-BR', 'AO' => 'pt-BR', 'MZ' => 'pt-BR', 'CV' => 'pt-BR',

        'RU' => 'ru-RU', 'BY' => 'ru-RU', 'KZ' => 'ru-RU', 'KG' => 'ru-RU', 'UZ' => 'ru-RU',
        'TJ' => 'ru-RU', 'AM' => 'ru-RU', 'AZ' => 'ru-RU', 'MD' => 'ru-RU', 'UA' => 'ru-RU',

        'SA' => 'ar-SA', 'AE' => 'ar-SA', 'EG' => 'ar-SA', 'DZ' => 'ar-SA', 'MA' => 'ar-SA',
        'TN' => 'ar-SA', 'LY' => 'ar-SA', 'JO' => 'ar-SA', 'LB' => 'ar-SA', 'KW' => 'ar-SA',
        'QA' => 'ar-SA', 'BH' => 'ar-SA', 'OM' => 'ar-SA', 'YE' => 'ar-SA', 'IQ' => 'ar-SA',
        'SD' => 'ar-SA', 'SY' => 'ar-SA', 'PS' => 'ar-SA',

        'IT' => 'it-IT', 'SM' => 'it-IT', 'VA' => 'it-IT',
        'IN' => 'hi-IN', 'NP' => 'hi-IN',
    ],

    /** ISO alpha-3 → alpha-2（部分 CDN/数据库返回三位代码）。 */
    'country_alpha3' => [
        'CHN' => 'CN', 'TWN' => 'TW', 'HKG' => 'HK', 'MAC' => 'MO',
        'USA' => 'US', 'GBR' => 'GB', 'AUS' => 'AU', 'CAN' => 'CA', 'NZL' => 'NZ',
        'SGP' => 'SG', 'JPN' => 'JP', 'KOR' => 'KR',
        'DEU' => 'DE', 'AUT' => 'AT', 'CHE' => 'CH',
        'FRA' => 'FR', 'BEL' => 'BE', 'LUX' => 'LU',
        'ESP' => 'ES', 'MEX' => 'MX', 'ARG' => 'AR', 'BRA' => 'BR', 'PRT' => 'PT',
        'RUS' => 'RU', 'UKR' => 'UA', 'KAZ' => 'KZ',
        'SAU' => 'SA', 'ARE' => 'AE', 'EGY' => 'EG',
        'ITA' => 'IT', 'IND' => 'IN',
    ],
];
