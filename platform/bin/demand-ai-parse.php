<?php
declare(strict_types=1);
/**
 * AI 需求解析 CLI。
 *   php platform/bin/demand-ai-parse.php --text="采购 TE 170364-1 连接器 5000 个"
 *   echo "..." | php platform/bin/demand-ai-parse.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$text = '';
foreach ($argv as $arg) { if (str_starts_with($arg, '--text=')) { $text = substr($arg, strlen('--text=')); } }
if ($text === '') { $text = trim((string) stream_get_contents(STDIN)); }
$result = (new DemandAiParseService())->parse($text);
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(($result['lines'] ?? []) === [] ? 1 : 0);
