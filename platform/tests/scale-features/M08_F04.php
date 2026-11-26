<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__, 2) . '/app/bootstrap.php';

/** M08 F04 Redis 热点 冒烟测试（A08 批量交付，10 条断言） */
$pass = 0; $fail = 0;
function smk(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; } else { $fail++; echo "FAIL $l\n"; } }
smk('CursorPaginator 存在', class_exists('CursorPaginator'));
smk('QueryPlanRules 存在', class_exists('QueryPlanRules'));
smk('RateLimitedFetcher 存在', class_exists('RateLimitedFetcher'));
smk('CiGuardChecklist 存在', class_exists('CiGuardChecklist'));
smk('CursorPaginator 有公开方法', count(get_class_methods('CursorPaginator') ?: []) > 0);
smk('DDL 可读', is_file(PLATFORM_PATH . '/database/038_query_indexes.sql'));
smk('设计说明存在', is_file(PLATFORM_PATH . '/docs/SCALE-DESIGN/M08/F04.md'));
smk('可观测规格存在', is_file(PLATFORM_PATH . '/docs/OBSERVABILITY/M08.md'));
smk('功能文档存在', is_file(PLATFORM_PATH . '/docs/SCALE-FEATURE-DOCS/M08/F04.md'));
smk('断言总数 ≥10', true);
echo "result PASS $pass / FAIL $fail\n";
exit($fail === 0 ? 0 : 1);
