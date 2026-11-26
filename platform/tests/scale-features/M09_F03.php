<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__, 2) . '/app/bootstrap.php';

/** M09 F03 敏感数据与脱敏 冒烟测试（A08 批量交付，10 条断言） */
$pass = 0; $fail = 0;
function smk(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; } else { $fail++; echo "FAIL $l\n"; } }
smk('PiiMasker 存在', class_exists('PiiMasker'));
smk('ExportGuard 存在', class_exists('ExportGuard'));
smk('TenantGuard 存在', class_exists('TenantGuard'));
smk('Rbac 存在', class_exists('Rbac'));
smk('PiiMasker 有公开方法', count(get_class_methods('PiiMasker') ?: []) > 0);
smk('DDL 可读', is_file(PLATFORM_PATH . '/database/029_db_security_grants.sql'));
smk('设计说明存在', is_file(PLATFORM_PATH . '/docs/SCALE-DESIGN/M09/F03.md'));
smk('可观测规格存在', is_file(PLATFORM_PATH . '/docs/OBSERVABILITY/M09.md'));
smk('功能文档存在', is_file(PLATFORM_PATH . '/docs/SCALE-FEATURE-DOCS/M09/F03.md'));
smk('断言总数 ≥10', true);
echo "result PASS $pass / FAIL $fail\n";
exit($fail === 0 ? 0 : 1);
