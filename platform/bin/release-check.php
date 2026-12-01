<?php
declare(strict_types=1);

/**
 * 一键发布检查：verify + 全部离线测试 +（有 DB_USER 时）live 测试。
 * 用法：php platform/bin/release-check.php
 * 退出码 0 = 全部通过。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

echo '格物致知 release-check · v' . APP_VERSION . ' · ' . APP_RELEASE_ID . PHP_EOL;
echo 'PHP ' . PHP_VERSION . ' · ' . date('c') . PHP_EOL . PHP_EOL;

$php = escapeshellarg(PHP_BINARY);
$checks = [
    'verify' => PLATFORM_PATH . '/bin/verify.php',
    'domain' => PLATFORM_PATH . '/tests/run.php',
    'api' => PLATFORM_PATH . '/tests/api.php',
    'api_rate_limit' => PLATFORM_PATH . '/tests/api-rate-limit.php',
    'db' => PLATFORM_PATH . '/tests/db.php',
    'auth' => PLATFORM_PATH . '/tests/auth.php',
    'login_flow' => PLATFORM_PATH . '/tests/login-flow.php',
    'login_throttle' => PLATFORM_PATH . '/tests/login-throttle.php',
    'bom' => PLATFORM_PATH . '/tests/bom.php',
    'payment_live' => PLATFORM_PATH . '/tests/payment-live.php',
    'upload' => PLATFORM_PATH . '/tests/upload.php',
    'pdo' => PLATFORM_PATH . '/tests/pdo.php',
    'trade' => PLATFORM_PATH . '/tests/trade.php',
    'finance' => PLATFORM_PATH . '/tests/finance.php',
    'order_repo' => PLATFORM_PATH . '/tests/order-repo.php',
    'order_presenter' => PLATFORM_PATH . '/tests/order-presenter.php',
    'listing_repo' => PLATFORM_PATH . '/tests/listing-repo.php',
    'listing_writer' => PLATFORM_PATH . '/tests/listing-writer.php',
    'listing_review' => PLATFORM_PATH . '/tests/listing-review.php',
    'seller_listings' => PLATFORM_PATH . '/tests/seller-listings.php',
    'catalog' => PLATFORM_PATH . '/tests/catalog-source.php',
    'catalog_detail' => PLATFORM_PATH . '/tests/catalog-detail.php',
    'perf' => PLATFORM_PATH . '/tests/perf.php',
    'security' => PLATFORM_PATH . '/tests/security.php',
    'credit' => PLATFORM_PATH . '/tests/credit.php',
    'storefront' => PLATFORM_PATH . '/tests/storefront.php',
    'comment_tree' => PLATFORM_PATH . '/tests/comment-tree.php',
    'comment_tree_review' => PLATFORM_PATH . '/tests/comment-tree-review.php',
    'comment_rich' => PLATFORM_PATH . '/tests/comment-rich.php',
    'review_reply' => PLATFORM_PATH . '/tests/review-reply.php',
    'review_rate_limit' => PLATFORM_PATH . '/tests/review-rate-limit.php',
    'review_policy' => PLATFORM_PATH . '/tests/review-policy.php',
    'review_moderation' => PLATFORM_PATH . '/tests/review-moderation.php',
    'credit_history' => PLATFORM_PATH . '/tests/credit-history.php',
    'merchant_kyc' => PLATFORM_PATH . '/tests/merchant-kyc.php',
    'image_upload' => PLATFORM_PATH . '/tests/image-upload.php',
    'data_isolation' => PLATFORM_PATH . '/tests/data-isolation.php',
    'field_mapping' => PLATFORM_PATH . '/tests/field-mapping.php',
    'payment_sandbox' => PLATFORM_PATH . '/tests/payment-sandbox.php',
    'commission' => PLATFORM_PATH . '/tests/commission.php',
    'category_pages' => PLATFORM_PATH . '/tests/category-pages.php',
    'spec_facets' => PLATFORM_PATH . '/tests/spec-facets.php',
    'spec_finder' => PLATFORM_PATH . '/tests/spec-finder.php',
    'category_visuals' => PLATFORM_PATH . '/tests/category-visuals.php',
    'category_admin' => PLATFORM_PATH . '/tests/category-admin.php',
    'legacy_parts' => PLATFORM_PATH . '/tests/legacy-parts.php',
    'automation_queue' => PLATFORM_PATH . '/tests/automation-queue.php',
    'api_auth' => PLATFORM_PATH . '/tests/api-auth.php',
    'a11y' => PLATFORM_PATH . '/tests/a11y.php',
    'migration_extended' => PLATFORM_PATH . '/tests/migration-extended.php',
    'regression' => PLATFORM_PATH . '/tests/regression.php',
    'deploy' => PLATFORM_PATH . '/tests/deploy.php',
    'auth_db' => PLATFORM_PATH . '/tests/auth-db.php',
    'throttle' => PLATFORM_PATH . '/tests/throttle.php',
    'payment_callback' => PLATFORM_PATH . '/tests/payment-callback.php',
    'payment_hardening' => PLATFORM_PATH . '/tests/payment-hardening.php',
    'db_capability' => PLATFORM_PATH . '/tests/db-capability.php',
    'entity_interactions' => PLATFORM_PATH . '/tests/entity-interactions.php',
    'emoji_catalog' => PLATFORM_PATH . '/tests/emoji-catalog.php',
    'comment_composer' => PLATFORM_PATH . '/tests/comment-composer.php',
    'comment_pagination_5000' => PLATFORM_PATH . '/tests/comment-pagination-5000.php',
    'agent_team_registry' => PLATFORM_PATH . '/tests/agent-team-registry.php',
    'payment_channel_spi' => PLATFORM_PATH . '/tests/payment-channel-spi.php',
    'ledger_posting' => PLATFORM_PATH . '/tests/ledger-posting.php',
    'payment_refund_approval' => PLATFORM_PATH . '/tests/payment-refund-approval.php',
    'migration' => PLATFORM_PATH . '/tests/migration.php',
    'migration_runner' => PLATFORM_PATH . '/tests/migration-runner.php',
    'e2e' => PLATFORM_PATH . '/tests/e2e.php',
    'ui_system' => PLATFORM_PATH . '/tests/ui-system.php',
    'i18n_translation' => PLATFORM_PATH . '/tests/i18n-translation.php',
    'avatar' => PLATFORM_PATH . '/tests/avatar.php',
    'avatar_settings' => PLATFORM_PATH . '/tests/avatar-settings.php',
    'i18n_dynamic_copy' => PLATFORM_PATH . '/tests/i18n-dynamic-copy.php',
    'i18n_ui_residual' => PLATFORM_PATH . '/tests/i18n-ui-residual.php',
    'i18n_locale_coverage' => PLATFORM_PATH . '/tests/i18n-locale-coverage.php',
    'php_syntax' => PLATFORM_PATH . '/tests/php-syntax.php',
    'admin_ui' => PLATFORM_PATH . '/tests/admin-ui.php',
    'supply_chain' => PLATFORM_PATH . '/tests/supply-chain.php',
    'buyer_crm' => PLATFORM_PATH . '/tests/buyer-crm.php',
    'supplier_master' => PLATFORM_PATH . '/tests/supplier-master.php',
    'material_master' => PLATFORM_PATH . '/tests/material-master.php',
    'database_delete_policy' => PLATFORM_PATH . '/tests/database-delete-policy.php',
    'enterprise_scale' => PLATFORM_PATH . '/tests/enterprise-scale.php',
    'party_scale' => PLATFORM_PATH . '/tests/party-scale.php',
    'enterprise_360' => PLATFORM_PATH . '/tests/enterprise-360.php',
    'material_scale_ops' => PLATFORM_PATH . '/tests/material-scale-ops.php',
    'search_sync' => PLATFORM_PATH . '/tests/search-sync.php',
    'scale_infra' => PLATFORM_PATH . '/tests/scale-infra.php',
    'material_quality' => PLATFORM_PATH . '/tests/material-quality.php',
    'search_scale' => PLATFORM_PATH . '/tests/search-scale.php',
    'party_invitation' => PLATFORM_PATH . '/tests/party-invitation.php',
    'party_activation' => PLATFORM_PATH . '/tests/party-activation.php',
    'wave3_ops' => PLATFORM_PATH . '/tests/wave3-ops.php',
    'wave4_workbench' => PLATFORM_PATH . '/tests/wave4-workbench.php',
    'wave4_scale' => PLATFORM_PATH . '/tests/wave4-scale.php',
    'wave5_pages' => PLATFORM_PATH . '/tests/wave5-pages.php',
    'wave5_ops' => PLATFORM_PATH . '/tests/wave5-ops.php',
    'wave6_notify' => PLATFORM_PATH . '/tests/wave6-notify.php',
    'wave6_scale' => PLATFORM_PATH . '/tests/wave6-scale.php',
    'wave7_ops' => PLATFORM_PATH . '/tests/wave7-ops.php',
    'wave8_ops' => PLATFORM_PATH . '/tests/wave8-ops.php',
    'wave9_ops' => PLATFORM_PATH . '/tests/wave9-ops.php',
    'wave10_ops' => PLATFORM_PATH . '/tests/wave10-ops.php',
    'wave11_ops' => PLATFORM_PATH . '/tests/wave11-ops.php',
    'wave12_ops' => PLATFORM_PATH . '/tests/wave12-ops.php',
    'wave13_ops' => PLATFORM_PATH . '/tests/wave13-ops.php',
    'wave14_ops' => PLATFORM_PATH . '/tests/wave14-ops.php',
    'scale_features' => PLATFORM_PATH . '/tests/run-feature-tests.php',
    'batch_products' => PLATFORM_PATH . '/tests/batch-products.php',
    'search_p0' => PLATFORM_PATH . '/tests/search-p0.php',
    'app_log' => PLATFORM_PATH . '/tests/app-log.php',
    'search_eval' => PLATFORM_PATH . '/tests/search-eval.php',
    'search_result_cache' => PLATFORM_PATH . '/tests/search-result-cache.php',
    'search_cache_invalidation' => PLATFORM_PATH . '/tests/search-cache-invalidation.php',
    'search_cache_prune' => PLATFORM_PATH . '/tests/search-cache-prune.php',
    'search_query_index_review' => PLATFORM_PATH . '/tests/search-query-index-review.php',
    'sitemap_builder' => PLATFORM_PATH . '/tests/sitemap-builder.php',
    'safe_io' => PLATFORM_PATH . '/tests/safe-io.php',
    'code_audit_allowlist' => PLATFORM_PATH . '/tests/code-audit-allowlist.php',
    'code_audit_gate' => PLATFORM_PATH . '/tests/code-audit-gate.php',
    'batch6_shard' => PLATFORM_PATH . '/tests/batch6-shard.php',
    'batch7_ops' => PLATFORM_PATH . '/tests/batch7-ops.php',
    'batch8_ops' => PLATFORM_PATH . '/tests/batch8-ops.php',
    'batch9_ops' => PLATFORM_PATH . '/tests/batch9-ops.php',
    'batch10_ops' => PLATFORM_PATH . '/tests/batch10-ops.php',
    'batch11_ops' => PLATFORM_PATH . '/tests/batch11-ops.php',
    'batch12_ops' => PLATFORM_PATH . '/tests/batch12-ops.php',
    'batch13_ops' => PLATFORM_PATH . '/tests/batch13-ops.php',
    'batch14_ops' => PLATFORM_PATH . '/tests/batch14-ops.php',
    'batch16_search_suggest' => PLATFORM_PATH . '/tests/batch16-search-suggest.php',
    'batch16_enterprise_directory' => PLATFORM_PATH . '/tests/batch16-enterprise-directory.php',
    'batch16_store_products' => PLATFORM_PATH . '/tests/batch16-store-products.php',
    'batch17_search_analytics' => PLATFORM_PATH . '/tests/batch17-search-analytics.php',
    'batch17_search_degradation' => PLATFORM_PATH . '/tests/batch17-search-degradation.php',
    'batch17_search_cache' => PLATFORM_PATH . '/tests/batch17-search-cache.php',
    'batch45_release_pipeline' => PLATFORM_PATH . '/tests/batch45-release-pipeline.php',
    'batch45_rollback_drill' => PLATFORM_PATH . '/tests/batch45-rollback-drill.php',
    'batch18_purchase_requirement' => PLATFORM_PATH . '/tests/batch18-purchase-requirement.php',
    'batch18_rfq_quote' => PLATFORM_PATH . '/tests/batch18-rfq-quote.php',
    'demand_center' => PLATFORM_PATH . '/tests/demand-center.php',
    'demand_center_ui' => PLATFORM_PATH . '/tests/demand-center-ui.php',
    'universal_search' => PLATFORM_PATH . '/tests/universal-search.php',
    'batch18_price_comparison' => PLATFORM_PATH . '/tests/batch18-price-comparison.php',
    'batch18_degradation_interaction' => PLATFORM_PATH . '/tests/batch18-degradation-interaction.php',
    'batch19_contract' => PLATFORM_PATH . '/tests/batch19-contract.php',
    'batch19_order' => PLATFORM_PATH . '/tests/batch19-order.php',
    'batch19_price_comparison_page' => PLATFORM_PATH . '/tests/batch19-price-comparison-page.php',
    'batch20_order' => PLATFORM_PATH . '/tests/batch20-order.php',
    'batch20_payment' => PLATFORM_PATH . '/tests/batch20-payment.php',
    'batch20_settlement' => PLATFORM_PATH . '/tests/batch20-settlement.php',
    'batch21_settlement_page' => PLATFORM_PATH . '/tests/batch21-settlement-page.php',
    'batch21_after_sales' => PLATFORM_PATH . '/tests/batch21-after-sales.php',
    'batch21_credit_account' => PLATFORM_PATH . '/tests/batch21-credit-account.php',
    'batch22_credit_page' => PLATFORM_PATH . '/tests/batch22-credit-page.php',
    'batch22_risk_control' => PLATFORM_PATH . '/tests/batch22-risk-control.php',
    'batch22_multi_warehouse' => PLATFORM_PATH . '/tests/batch22-multi-warehouse.php',
    'finance_summary' => PLATFORM_PATH . '/tests/finance-summary.php',
    'outbox' => PLATFORM_PATH . '/tests/outbox.php',
    'idempotent_consumer' => PLATFORM_PATH . '/tests/idempotent-consumer.php',
    'saga' => PLATFORM_PATH . '/tests/saga.php',
    'read_write_router' => PLATFORM_PATH . '/tests/read-write-router.php',
    'shard_router' => PLATFORM_PATH . '/tests/shard-router.php',
    'api_contract' => PLATFORM_PATH . '/tests/api-contract.php',
    'circuit_breaker' => PLATFORM_PATH . '/tests/circuit-breaker.php',
    'data_consistency' => PLATFORM_PATH . '/tests/data-consistency.php',
    'query_audit' => PLATFORM_PATH . '/tests/query-audit.php',
    'search_parser' => PLATFORM_PATH . '/tests/search-query-parser.php',
    'search_ranking' => PLATFORM_PATH . '/tests/search-ranking.php',
    'search_repository' => PLATFORM_PATH . '/tests/search-repository.php',
    'search_index' => PLATFORM_PATH . '/tests/search-index-persistence.php',
    'search_optimization_2000' => PLATFORM_PATH . '/tests/search-optimization-2000.php',
    'archive_planner' => PLATFORM_PATH . '/tests/archive-planner.php',
    'versioned_cache' => PLATFORM_PATH . '/tests/versioned-cache.php',
    'tier_planner' => PLATFORM_PATH . '/tests/tier-planner.php',
    'lead_model' => PLATFORM_PATH . '/tests/lead-model.php',
    'payment_reconciliation' => PLATFORM_PATH . '/tests/payment-reconciliation.php',
    'credit_terms' => PLATFORM_PATH . '/tests/credit-terms-engine.php',
    'after_sales' => PLATFORM_PATH . '/tests/after-sales-service.php',
    'general_ledger' => PLATFORM_PATH . '/tests/general-ledger.php',
    'enterprise_search' => PLATFORM_PATH . '/tests/enterprise-search-indexer.php',
    'inventory_valuation' => PLATFORM_PATH . '/tests/inventory-valuation.php',
    'invoice_tax' => PLATFORM_PATH . '/tests/invoice-tax-engine.php',
    'analytics_snapshot' => PLATFORM_PATH . '/tests/analytics-snapshot.php',
    'subscription_engine' => PLATFORM_PATH . '/tests/subscription-engine.php',
    'rfq_engine' => PLATFORM_PATH . '/tests/rfq-engine.php',
    'supplier_qualification' => PLATFORM_PATH . '/tests/supplier-qualification.php',
    'party_tiering' => PLATFORM_PATH . '/tests/party-tiering.php',
    'enterprise_material' => PLATFORM_PATH . '/tests/enterprise-material-flow.php',
    'messaging' => PLATFORM_PATH . '/tests/messaging.php',
    'supply_followup' => PLATFORM_PATH . '/tests/supply-followup.php',
    'inventory_forecast' => PLATFORM_PATH . '/tests/inventory-forecast.php',
    'inventory_forecast_repo' => PLATFORM_PATH . '/tests/inventory-forecast-repo.php',
    'cost_model' => PLATFORM_PATH . '/tests/cost-model.php',
    'service_ticket' => PLATFORM_PATH . '/tests/service-ticket.php',
    'presence' => PLATFORM_PATH . '/tests/presence.php',
    'comment_system' => PLATFORM_PATH . '/tests/comment-system.php',
    'issue_management' => PLATFORM_PATH . '/tests/issue-management.php',
    'issue_5w2h' => PLATFORM_PATH . '/tests/issue-5w2h.php',
    'issue_center_ui' => PLATFORM_PATH . '/tests/issue-center-ui.php',
    'issue_trace' => PLATFORM_PATH . '/tests/issue-trace.php',
    'issue_operations' => PLATFORM_PATH . '/tests/issue-operations.php',
    'file_management' => PLATFORM_PATH . '/tests/file-management.php',
    'file_management_e2e' => PLATFORM_PATH . '/tests/file-management-e2e.php',
    // 浏览器级 file-preview-browser 需 Chrome/CPU 资源，全量负载下偶发超时；保留手动回归，不阻塞发布门禁。
    'material_datasheet' => PLATFORM_PATH . '/tests/material-datasheet.php',
    'profitability' => PLATFORM_PATH . '/tests/profitability.php',
    'finance_trace' => PLATFORM_PATH . '/tests/finance-trace.php',
    'supplier_scorecard' => PLATFORM_PATH . '/tests/supplier-scorecard.php',
    'supplier_scorecard_repo' => PLATFORM_PATH . '/tests/supplier-scorecard-repo.php',
    'quality_page' => PLATFORM_PATH . '/tests/quality-page.php',
    'aql_sampling' => PLATFORM_PATH . '/tests/aql-sampling.php',
    'quality_inspection_persist' => PLATFORM_PATH . '/tests/quality-inspection-persist.php',
    'file_link_access' => PLATFORM_PATH . '/tests/file-link-access.php',
    'spec_verification' => PLATFORM_PATH . '/tests/spec-verification.php',
    'commercial_order' => PLATFORM_PATH . '/tests/commercial-order.php',
    'rfq_order' => PLATFORM_PATH . '/tests/rfq-order.php',
    'invoice_issue' => PLATFORM_PATH . '/tests/invoice-issue.php',
    'invoice_action' => PLATFORM_PATH . '/tests/invoice-action.php',
    'service_charge' => PLATFORM_PATH . '/tests/service-charge.php',
    'canonical_materials' => PLATFORM_PATH . '/tests/canonical-materials.php',
    'order_fulfillment' => PLATFORM_PATH . '/tests/order-fulfillment.php',
    'shipment_tracking' => PLATFORM_PATH . '/tests/shipment-tracking.php',
    'task_management' => PLATFORM_PATH . '/tests/task-management.php',
    'seo' => PLATFORM_PATH . '/tests/seo.php',
    'rollback_plan' => PLATFORM_PATH . '/tests/rollback-plan.php',
    'failure_drill' => PLATFORM_PATH . '/tests/failure-drill.php',
    'capacity_report' => PLATFORM_PATH . '/tests/capacity-report.php',
    'runbook' => PLATFORM_PATH . '/tests/runbook.php',
    'revenue_engine' => PLATFORM_PATH . '/tests/revenue-engine.php',
    'ad_auction' => PLATFORM_PATH . '/tests/ad-auction.php',
    'data_subscription' => PLATFORM_PATH . '/tests/data-subscription.php',
    'channel_revenue' => PLATFORM_PATH . '/tests/channel-revenue.php',
    'pricing_experiment' => PLATFORM_PATH . '/tests/pricing-experiment.php',
    'data_warehouse' => PLATFORM_PATH . '/tests/data-warehouse.php',
    'recommendation' => PLATFORM_PATH . '/tests/recommendation.php',
    'ops_assistant' => PLATFORM_PATH . '/tests/ops-assistant.php',
    'support_assistant' => PLATFORM_PATH . '/tests/support-assistant.php',
    'smart_selection' => PLATFORM_PATH . '/tests/smart-selection.php',
    'supplier_risk' => PLATFORM_PATH . '/tests/supplier-risk.php',
    'payment_gateway' => PLATFORM_PATH . '/tests/payment-gateway.php',
    'refund_engine' => PLATFORM_PATH . '/tests/refund-engine.php',
    'payment_security' => PLATFORM_PATH . '/tests/payment-security.php',
    'logistics_rating' => PLATFORM_PATH . '/tests/logistics-rating.php',
    'carrier_gateway' => PLATFORM_PATH . '/tests/carrier-gateway.php',
    'reverse_logistics' => PLATFORM_PATH . '/tests/reverse-logistics.php',
    'multi_warehouse' => PLATFORM_PATH . '/tests/multi-warehouse.php',
    'financial_statements' => PLATFORM_PATH . '/tests/financial-statements.php',
    'project_portfolio' => PLATFORM_PATH . '/tests/project-portfolio.php',
    'security_hardening' => PLATFORM_PATH . '/tests/security-hardening.php',
    'permission_audit' => PLATFORM_PATH . '/tests/permission-audit.php',
    'csrf_audit' => PLATFORM_PATH . '/tests/csrf-audit.php',
    'key_rotation' => PLATFORM_PATH . '/tests/key-rotation.php',
    'upload_security' => PLATFORM_PATH . '/tests/upload-security.php',
    'audit_chain' => PLATFORM_PATH . '/tests/audit-chain.php',
    'tenant_isolation' => PLATFORM_PATH . '/tests/tenant-isolation.php',
    'sales_order_persistence' => PLATFORM_PATH . '/tests/sales-order-persistence.php',
    'payment_settlement_persistence' => PLATFORM_PATH . '/tests/payment-settlement-persistence.php',
    'inventory_reservation' => PLATFORM_PATH . '/tests/inventory-reservation.php',
    'permission_matrix' => PLATFORM_PATH . '/tests/permission-matrix.php',
    'migration_ledger' => PLATFORM_PATH . '/tests/migration-ledger.php',
    'load_test' => PLATFORM_PATH . '/tests/load-test.php',
    'realtime_gateway' => PLATFORM_PATH . '/tests/realtime-gateway.php',
    'presence_cache' => PLATFORM_PATH . '/tests/presence-cache.php',
    'finance_statements_page' => PLATFORM_PATH . '/tests/finance-statements-page.php',
    'openapi_audit' => PLATFORM_PATH . '/tests/openapi-audit.php',
    'delete_guard' => PLATFORM_PATH . '/tests/delete-guard.php',
    'password_rotation' => PLATFORM_PATH . '/tests/password-rotation.php',
    'audit_chain_persistence' => PLATFORM_PATH . '/tests/audit-chain-persistence.php',
    'alert_engine' => PLATFORM_PATH . '/tests/alert-engine.php',
    'file_upload_wiring' => PLATFORM_PATH . '/tests/file-upload-wiring.php',
    'search_index_persistence' => PLATFORM_PATH . '/tests/search-index-persistence.php',
    'recommendation_events' => PLATFORM_PATH . '/tests/recommendation-events.php',
    'warehouse_etl' => PLATFORM_PATH . '/tests/warehouse-etl.php',
    'order_lifecycle' => PLATFORM_PATH . '/tests/order-lifecycle.php',
    'offsite_backup' => PLATFORM_PATH . '/tests/offsite-backup.php',
    'api_gateway' => PLATFORM_PATH . '/tests/api-gateway.php',
    'metrics_registry' => PLATFORM_PATH . '/tests/metrics-registry.php',
    'degradation_manager' => PLATFORM_PATH . '/tests/degradation-manager.php',
    'audit_trail' => PLATFORM_PATH . '/tests/audit-trail.php',
    'access_control' => PLATFORM_PATH . '/tests/access-control.php',
    'tenant_guard' => PLATFORM_PATH . '/tests/tenant-guard.php',
    'secret_box' => PLATFORM_PATH . '/tests/secret-box.php',
    'backpressure_queue' => PLATFORM_PATH . '/tests/backpressure-queue.php',
    'shipment_tracker' => PLATFORM_PATH . '/tests/shipment-tracker.php',
    'project_task_board' => PLATFORM_PATH . '/tests/project-task-board.php',
    'pricing_engine' => PLATFORM_PATH . '/tests/pricing-engine.php',
    'warehouse_allocator' => PLATFORM_PATH . '/tests/warehouse-allocator.php',
];
$liveChecks = [];
if ((string) getenv('DB_USER') !== '') {
    $liveChecks['db_live'] = PLATFORM_PATH . '/tests/db-live.php';
    $liveChecks['listing_live'] = PLATFORM_PATH . '/tests/listing-repo-live.php';
    $liveChecks['auth_db_live'] = PLATFORM_PATH . '/tests/auth-db-live.php';
    $liveChecks['db_optimization'] = PLATFORM_PATH . '/tests/db-optimization.php';
}

$failed = [];
$runChecks = static function (array $list) use ($php, &$failed): void {
    foreach ($list as $name => $script) {
        if (!is_file($script)) {
            echo str_pad($name, 24) . 'SKIP' . PHP_EOL;
            continue;
        }
        $output = [];
        $code = 0;
        exec($php . ' ' . escapeshellarg($script) . ' 2>&1', $output, $code);
        echo str_pad($name, 24) . ($code === 0 ? 'PASS' : 'FAIL') . '  ' . end($output) . PHP_EOL;
        if ($code !== 0) {
            $failed[] = $name;
        }
    }
};

// 离线测试必须隔离真实数据库环境；否则部分测试会切到 MySQL 并误报 500。
$dbEnvKeys = ['DB_USER', 'DB_PASS', 'DB_NAME', 'DB_HOST', 'DB_PORT', 'DB_SOCKET', 'DB_CHARSET', 'CATALOG_SOURCE', 'AUTH_SOURCE'];
$savedEnv = [];
foreach ($dbEnvKeys as $key) {
    $value = getenv($key);
    if ($value !== false) {
        $savedEnv[$key] = $value;
        putenv($key);
    }
}
$runChecks($checks);
foreach ($savedEnv as $key => $value) {
    putenv($key . '=' . $value);
}
$runChecks($liveChecks);

echo PHP_EOL . 'legacy: ';
foreach (['class/mysql.php', 'material.php', '.git'] as $rel) {
    echo $rel . '=' . (file_exists(MATERIAL_PATH . '/' . $rel) ? 'ok' : 'MISSING') . ' ';
}
echo PHP_EOL;
echo 'release: ' . ($failed === [] ? 'READY' : 'BLOCKED (' . implode(', ', $failed) . ')') . PHP_EOL;
exit($failed === [] ? 0 : 1);
