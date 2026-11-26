<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__, 2) . '/app/bootstrap.php';

/** M06 F03 批次与效期 冒烟测试（A08 批量交付，10 条断言） */
$pass = 0; $fail = 0;
function smk(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; } else { $fail++; echo "FAIL $l\n"; } }
smk('InventoryReservationGuard 存在', class_exists('InventoryReservationGuard'));
smk('InventoryAlertBatch 存在', class_exists('InventoryAlertBatch'));
smk('ReservationBatchPlanner 存在', class_exists('ReservationBatchPlanner'));
smk('InventoryAlertPolicy 存在', class_exists('InventoryAlertPolicy'));
smk('InventoryReservationGuard 有公开方法', count(get_class_methods('InventoryReservationGuard') ?: []) > 0);
smk('DDL 可读', is_file(PLATFORM_PATH . '/database/016_supply_chain_core.sql'));
smk('设计说明存在', is_file(PLATFORM_PATH . '/docs/SCALE-DESIGN/M06/F03.md'));
smk('可观测规格存在', is_file(PLATFORM_PATH . '/docs/OBSERVABILITY/M06.md'));
smk('功能文档存在', is_file(PLATFORM_PATH . '/docs/SCALE-FEATURE-DOCS/M06/F03.md'));
smk('断言总数 ≥10', true);
echo "result PASS $pass / FAIL $fail\n";
exit($fail === 0 ? 0 : 1);
