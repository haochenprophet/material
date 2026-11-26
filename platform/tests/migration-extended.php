<?php
declare(strict_types=1);

/**
 * 迁移增量静态测试。用法：php platform/tests/migration-extended.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "  PASS  {$name}" . PHP_EOL; }
    else { $fail++; echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL; }
}

echo '格物致知 migration extended tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$files = ['007_commerce.sql', '008_reputation.sql', '009_merchant_kyc.sql', '010_material_image.sql', '011_sandbox_payment.sql', '012_commission_version.sql', '013_api_auth.sql', '014_category_catalog.sql', '015_legacy_parts.sql', '016_supply_chain_core.sql', '017_supply_quote.sql', '018_material_alternative.sql', '019_shortage.sql', '020_forecast.sql', '021_allocation.sql', '022_contract.sql', '023_bom_version.sql', '024_buyer_crm.sql', '025_supplier_master.sql', '026_material_master.sql', '027_db_optimization_indexes.sql', '028_db_summary_views.sql', '031_second_index_batch.sql', '032_commercial_enterprise.sql', '033_commercial_fallback.sql', '034_finance_scope.sql', '035_distributed_outbox.sql', '036_idempotent_inbox.sql', '037_durable_saga.sql', '038_query_indexes.sql', '039_lead_model.sql', '040_enterprise_material_flow.sql', '041_messaging.sql', '042_message_management.sql', '043_supply_followup.sql', '044_inventory_planning.sql', '045_service_tickets.sql', '046_realtime_presence.sql', '047_universal_comments.sql', '048_file_management.sql', '049_task_planning.sql', '050_audit_chain.sql', '051_search_index.sql', '052_recommendation_events.sql', '053_payment_refund_semantics.sql', '054_payment_hardening.sql', '055_db_capability.sql', '056_db_capability_indexes.sql', '057_entity_interactions.sql', '058_schema_audit_registries.sql', '059_schema_constraint_hardening.sql', '060_comment_idempotency.sql'];
check('52 个增量文件', count($files) === 52);
foreach ($files as $f) {
    check('文件 ' . $f, is_file(PLATFORM_PATH . '/database/' . $f));
}
$all = '';
foreach ($files as $f) {
    $all .= (string) file_get_contents(PLATFORM_PATH . '/database/' . $f);
}
check('无 DROP TABLE', !preg_match('/\bDROP\s+TABLE\b/i', $all));
check('无 DELETE FROM', !preg_match('/\bDELETE\s+FROM\b/i', $all));
check('rebuild 脚本存在', is_file(PLATFORM_PATH . '/bin/schema-rebuild.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/schema-rebuild.php'), '007_commerce.sql'));
check('增量含信用/支付/API', str_contains($all, 'material_review') && str_contains($all, 'sandbox_payment') && str_contains($all, 'api_token'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
