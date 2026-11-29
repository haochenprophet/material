<?php
declare(strict_types=1);

/**
 * AI 需求解析配置。
 * 默认 mock：本地规则，不联网，不保存任何密钥。
 * 上线：AI_MODE=live，并通过环境变量注入 endpoint/key/model。
 */
return [
    'mode' => getenv('AI_MODE') ?: 'mock',
    'live' => [
        'endpoint' => getenv('AI_ENDPOINT') ?: '',
        'api_key' => getenv('AI_API_KEY') ?: '',
        'model' => getenv('AI_MODEL') ?: '',
    ],
];
