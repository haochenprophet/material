<?php
declare(strict_types=1);

/**
 * 平台配置。所有路径/开关集中在这里，便于回溯。
 * 不读取 .env 之外的外部服务；首版为纯 UI 演示，不连数据库。
 */
return [
    'name'      => '格物致知',
    'short'     => 'MaterialGrid',
    'version'   => trim((string) file_get_contents(PLATFORM_PATH . '/VERSION')),
    'base_url'  => '', // 部署在域名根目录时留空；子目录部署填 /material/platform/public
    'debug'     => getenv('APP_DEBUG') === '1',
    'session'   => [
        'name'     => 'wuge_sid',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => getenv('SESSION_SECURE') === '1', // 生产 HTTPS 置 true
    ],
    'demo'      => getenv('DEMO_MODE') === '1',
];
