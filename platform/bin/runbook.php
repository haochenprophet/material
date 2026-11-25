<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$scenarios = [
    'service_down' => ['title' => '服务不可用', 'commands' => ['php platform/bin/failure-drill.php', 'php platform/bin/verify.php']],
    'db_down' => ['title' => '数据库连接失败', 'commands' => ['php platform/tests/db-live.php', 'php platform/bin/data-validate.php']],
    'disk_full' => ['title' => '磁盘不足', 'commands' => ['php platform/bin/capacity-report.php']],
    'outbox_failed' => ['title' => 'Outbox 失败', 'commands' => ['php platform/bin/failure-drill.php']],
    'rollback' => ['title' => '回滚', 'commands' => ['php platform/bin/rollback-plan.php']],
];
$name = (string) ($argv[1] ?? 'list');
if ($name === 'list') {
    echo json_encode(array_map(static fn(array $s): string => $s['title'], $scenarios), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}
if (!isset($scenarios[$name])) { fwrite(STDERR, "unknown scenario\n"); exit(2); }
echo json_encode(['scenario' => $name, 'title' => $scenarios[$name]['title'], 'commands' => $scenarios[$name]['commands'], 'notes' => '只读/人工确认；不自动删除数据'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
